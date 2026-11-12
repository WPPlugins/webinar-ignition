<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WiEventSchedule — single-source-of-truth kernel for all date/time/timezone
 * handling in WebinarIgnition.
 *
 * Design principles:
 *  - Always work with DateTimeImmutable + explicit IANA timezone objects.
 *    Never use strtotime() or gmdate() alone where a timezone matters.
 *  - Persist a canonical UTC moment ("webinar_event_start_gmt") next to the
 *    legacy fields (webinar_date, webinar_start_time) so old code keeps working.
 *  - All display goes through wp_date(), which honours WP site-timezone and i18n.
 *  - DST is handled automatically because PHP DateTimeZone knows DST rules for
 *    IANA identifiers (e.g. "Europe/Berlin"). Fixed numeric offsets like "-5"
 *    are migrated to real IANA IDs before any arithmetic.
 */
class WiEventSchedule {

	/**
	 * Why the last prepare_live_event() refused its input.
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * The reason prepare_live_event() returned null, for logs and messages.
	 *
	 * @return string Empty when the last call succeeded.
	 */
	public static function last_error() {
		return self::$last_error;
	}

	// ─── Timezone normalisation ───────────────────────────────────────────

	/**
	 * Convert any timezone value to a valid PHP/IANA string.
	 *
	 * Accepts:
	 *  - IANA identifiers  ("Europe/Berlin", "America/New_York")
	 *  - Legacy WI numeric offsets ("-5", "+1", "+530")
	 *  - UTC+H shorthand ("UTC+2")
	 *
	 * Falls back to wp_timezone_string() if nothing matches.
	 *
	 * @param string $tz Raw value stored in webinar_timezone.
	 * @return string Valid IANA timezone identifier.
	 */
	public static function normalize_tz( $tz ) {
		$tz = trim( (string) $tz );
		if ( '' === $tz ) {
			$tz = function_exists( 'wp_timezone_string' ) ? trim( (string) wp_timezone_string() ) : 'UTC';
		}
		// WP site timezone UI labels like "(UTC+0)" are not valid PHP identifiers.
		if ( preg_match( '/^\((.+)\)$/', $tz, $wi_tz_wrap ) ) {
			$tz = trim( (string) $wi_tz_wrap[1] );
		}
		// UTC / UTC+0 / UTC+00 / UTC+0:00 / "UTC +0" → canonical UTC (PHP rejects bare UTC+0 on some builds).
		if ( '' === $tz || 0 === strcasecmp( $tz, 'UTC' ) || preg_match( '/^UTC\s*[+-]\s*0{1,2}(?::0{1,2})?$/i', $tz ) ) {
			return 'UTC';
		}

		static $wi_iana_identifiers = null;
		if ( null === $wi_iana_identifiers ) {
			$wi_iana_identifiers = timezone_identifiers_list();
		}

		// Already a valid IANA identifier — return immediately.
		if ( in_array( $tz, $wi_iana_identifiers, true ) ) {
			return $tz;
		}

		// Legacy WI numeric offset stored as integer-string, e.g. "-5", "+530".
		// Convert via the existing lookup table and re-check.
		if ( preg_match( '/^[+-]?\d+(\.\d+)?$/', $tz ) ) {
			$converted = webinarignition_convert_utc_to_tzid( $tz );
			if ( $converted !== $tz && in_array( $converted, $wi_iana_identifiers, true ) ) {
				return $converted;
			}
		}

		// "UTC+2" / "UTC-5:30" style — PHP accepts these directly.
		if ( preg_match( '/^UTC[+-]\d/', $tz ) ) {
			try {
				new DateTimeZone( $tz );
				return $tz;
			} catch ( Throwable $e ) {
				// fall through
			}
		}

		// "+HH:MM" offset without IANA — only return the UTC±… form when PHP really accepts it.
		if ( preg_match( '/^([+-])(\d{2}):(\d{2})$/', $tz, $matches ) ) {
			if ( 0 === (int) $matches[2] && 0 === (int) $matches[3] ) {
				return 'UTC';
			}
			$wi_utc_style = 'UTC' . $matches[1] . (int) $matches[2] . ( (int) $matches[3] ? ':' . $matches[3] : '' );
			try {
				new DateTimeZone( $wi_utc_style );
				return $wi_utc_style;
			} catch ( Throwable $e ) {
				// PHP 8 rejects "UTC+2"; the raw "+02:00" offset is valid and carries the same offset.
				return $tz;
			}
		}

		$alias = self::timezone_alias( $tz );
		if ( null !== $alias ) {
			return $alias;
		}

		$fallback = function_exists( 'wp_timezone_string' ) ? trim( (string) wp_timezone_string() ) : 'UTC';
		if ( preg_match( '/^\((.+)\)$/', $fallback, $wi_fb_wrap ) ) {
			$fallback = trim( (string) $wi_fb_wrap[1] );
		}
		if ( '' === $fallback || 0 === strcasecmp( $fallback, 'UTC' ) || preg_match( '/^UTC\s*[+-]\s*0{1,2}(?::0{1,2})?$/i', $fallback ) ) {
			return 'UTC';
		}
		if ( in_array( $fallback, $wi_iana_identifiers, true ) ) {
			return $fallback;
		}
		try {
			new DateTimeZone( $fallback );
			return $fallback;
		} catch ( Throwable $e ) {
			return 'UTC';
		}
	}

	/**
	 * Return a validated DateTimeZone for the given raw value.
	 *
	 * @param string $tz Raw timezone.
	 * @return DateTimeZone
	 */

	/**
	 * Legacy city / label → IANA before falling back to site timezone.
	 *
	 * @param string $tz Raw stored value.
	 * @return string|null IANA id or null.
	 */
	public static function timezone_alias( string $tz ): ?string {
		$key = strtolower( trim( $tz ) );
		$aliases = [
			'berlin'             => 'Europe/Berlin',
			'london'             => 'Europe/London',
			'paris'              => 'Europe/Paris',
			'amsterdam'          => 'Europe/Amsterdam',
			'new york'           => 'America/New_York',
			'los angeles'        => 'America/Los_Angeles',
			'chicago'            => 'America/Chicago',
			'sydney'             => 'Australia/Sydney',
			'tokyo'              => 'Asia/Tokyo',
			'dubai'              => 'Asia/Dubai',
			'india'              => 'Asia/Kolkata',
			'mumbai'             => 'Asia/Kolkata',
			'central european'   => 'Europe/Berlin',
		];
		return isset( $aliases[ $key ] ) ? $aliases[ $key ] : null;
	}

	public static function make_dtz( $tz ) {
		$normalized = self::normalize_tz( $tz );
		try {
			return new DateTimeZone( $normalized );
		} catch ( Throwable $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}

	// ─── Parsing ─────────────────────────────────────────────────────────

	/**
	 * Parse a local date + time string + timezone into a DateTimeImmutable.
	 *
	 * @param string $date  "m-d-Y" or "Y-m-d" calendar date.
	 * @param string $time  "H:i", "H:i:s", "h:i A", "h:i a" or similar.
	 * @param string $tz    Raw timezone string (IANA or legacy offset).
	 * @return DateTimeImmutable|null  null on unrecoverable parse failure.
	 */
	public static function parse_local( $date, $time, $tz ) {
		$dtz  = self::make_dtz( $tz );
		// Strip localised time suffixes like " Uhr" (German) before parsing.
		$time = trim( preg_replace( '/\s+Uhr\s*$/i', '', trim( $time ) ) );

		$date_formats = array( 'm-d-Y', 'Y-m-d', 'd-m-Y', 'm/d/Y' );
		$time_formats = array( 'H:i', 'g:i A', 'g:i a', 'H:i:s', 'g:i:s A', 'g:i:s a' );

		foreach ( $date_formats as $dfmt ) {
			foreach ( $time_formats as $tfmt ) {
				$dt = DateTimeImmutable::createFromFormat(
					$dfmt . ' ' . $tfmt,
					$date . ' ' . $time,
					$dtz
				);
				if ( $dt instanceof DateTimeImmutable ) {
					return $dt;
				}
			}
		}

		// Hard fallback: strtotime in the target timezone.
		$ts = strtotime( $date . ' ' . $time );
		if ( false !== $ts ) {
			return ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $dtz );
		}

		return null;
	}

	/**
	 * Normalise a time-only string to "H:i" — for evergreen slot times.
	 *
	 * @param string $time Raw time string.
	 * @return string "H:i" or empty string.
	 */
	public static function normalize_time_string( $time ) {
		if ( empty( $time ) || 'no' === $time ) {
			return '';
		}
		$formats = array( 'H:i', 'g:i A', 'g:i a', 'H:i:s', 'g:i:s A', 'g:i:s a' );
		foreach ( $formats as $fmt ) {
			$dt = DateTimeImmutable::createFromFormat( $fmt, trim( $time ) );
			if ( $dt instanceof DateTimeImmutable ) {
				return $dt->format( 'H:i' );
			}
		}
		$ts = strtotime( $time );
		return false !== $ts ? gmdate( 'H:i', $ts ) : '';
	}

	// ─── Storage helpers ──────────────────────────────────────────────────

	/**
	 * Format a DateTimeImmutable as a MySQL UTC string ("Y-m-d H:i:s" in UTC).
	 *
	 * @param DateTimeImmutable $dt
	 * @return string
	 */
	public static function to_mysql_utc( DateTimeImmutable $dt ) {
		return $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Reject obviously corrupted instants (bad migrations / truncated years in GMT strings).
	 *
	 * @param DateTimeImmutable $dt
	 * @return bool
	 */
	private static function wi_event_schedule_is_sane_live_instant( DateTimeImmutable $dt ) {
		$y = (int) $dt->format( 'Y' );
		return $y >= 1970 && $y <= 2100;
	}

	/**
	 * Legacy webinar_date must include a full 4-digit year token (m-d-Y or Y-m-d).
	 *
	 * @param string $date Raw webinar_date.
	 * @return bool
	 */
	private static function wi_event_schedule_legacy_date_has_full_year_token( $date ) {
		$date = trim( (string) $date );
		if ( '' === $date || 'AUTO' === $date ) {
			return false;
		}
		if ( preg_match( '/^\d{1,2}-\d{1,2}-\d{4}$/', $date ) ) {
			return true;
		}
		if ( preg_match( '/^\d{4}-\d{1,2}-\d{1,2}$/', $date ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Build a DateTimeImmutable from a campaign object's canonical UTC field,
	 * or fall back to the legacy webinar_date + webinar_start_time + webinar_timezone.
	 *
	 * @param object $webinar Campaign data object.
	 * @return DateTimeImmutable|null
	 */
	public static function from_campaign_live( $webinar ) {
		if ( ! empty( $webinar->webinar_event_start_gmt ) ) {
			try {
				$dt = new DateTimeImmutable( $webinar->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) );
				if ( self::wi_event_schedule_is_sane_live_instant( $dt ) ) {
					return $dt;
				}
			} catch ( Exception $e ) {
				// fall through to legacy
			}
		}

		if (
			! empty( $webinar->webinar_date ) &&
			'AUTO' !== $webinar->webinar_date &&
			! empty( $webinar->webinar_start_time ) &&
			self::wi_event_schedule_legacy_date_has_full_year_token( $webinar->webinar_date )
		) {
			$tz = isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '';
			return self::parse_local( $webinar->webinar_date, $webinar->webinar_start_time, $tz );
		}

		return null;
	}

	/**
	 * What a live schedule is missing, so every write path can say it in its own words.
	 *
	 * ONE RULE AT ALL WRITE SITES (Tobias 2026-11-07): a live campaign is never written
	 * without a date and a start time. This is the inspection half of that rule; the
	 * writing half is prepare_live_event(), which refuses the same input instead of
	 * handing back an empty schedule.
	 *
	 * The timezone is deliberately not part of it: normalize_tz() always resolves a
	 * usable zone (an empty field means the site timezone), so a missing zone can never
	 * be the reason a campaign is unsavable.
	 *
	 * @param string $date Calendar date, "m-d-Y" or "Y-m-d".
	 * @param string $time Clock time, "H:i", "h:i A" or similar.
	 * @return string[] 'date', 'time' — empty when both are readable.
	 */
	public static function live_event_gaps( $date, $time ) {
		$date = trim( (string) $date );
		$time = trim( (string) $time );
		$gaps = array();

		if ( '' === $date || 'AUTO' === strtoupper( $date ) ) {
			$gaps[] = 'date';
		}
		if ( '' === $time ) {
			$gaps[] = 'time';
		}
		if ( ! empty( $gaps ) ) {
			return $gaps;
		}

		// Both present: judge them with the SAME reader prepare_live_event() uses, never with a
		// narrower one. parse_local() strips a localised suffix ("19:30 Uhr") and falls back to
		// strtotime() for spellings like "December 18, 2026"; a format it can read must never be
		// called missing here, or a complete term would be refused by every write path.
		if ( null !== self::parse_local( $date, $time, '' ) ) {
			return array();
		}

		// Unreadable as a pair. Say which half, by pairing each with a known-good partner.
		if ( null === self::parse_local( $date, '12:00', '' ) ) {
			$gaps[] = 'date';
		}
		if ( null === self::parse_local( '01-01-2030', $time, '' ) ) {
			$gaps[] = 'time';
		}
		if ( empty( $gaps ) ) {
			// Neither half alone is wrong, only the combination: report the day, the one a host
			// can read and correct.
			$gaps[] = 'date';
		}

		return $gaps;
	}

	/**
	 * The single write-path for live webinar events.
	 *
	 * Accepts raw POST values, normalises everything, returns an array that
	 * can be merged into the campaign object before update_option().
	 *
	 * Returns null when the date or the time cannot be read. It used to hand the
	 * empty input back as if it were a schedule, which is how a live campaign got
	 * saved without a term and its registration page rendered no date at all
	 * (measured on staging 2026-11-07, campaign 99571). A caller that gets null
	 * must refuse the write and tell the reason — never write the empty result.
	 *
	 * @param string $date     "m-d-Y" calendar date (from POST/webinar_date_submit).
	 * @param string $time     Time string (from POST/webinar_start_time_submit).
	 * @param string $tz       Raw timezone string (from POST/webinar_timezone).
	 * @param int    $duration Duration in minutes.
	 * @return array|null {
	 *     string $webinar_event_start_gmt  "Y-m-d H:i:s" UTC.
	 *     string $webinar_date             "m-d-Y" legacy field.
	 *     string $webinar_start_time       "H:i" normalised.
	 *     string $webinar_timezone         IANA string.
	 *     array  $notification_times       DST-correct reminder schedule.
	 * }
	 */
	public static function prepare_live_event( $date, $time, $tz, $duration = 60 ) {
		self::$last_error = '';

		$iana    = self::normalize_tz( $tz );
		$dtz     = self::make_dtz( $iana );
		$dt_live = self::parse_local( $date, $time, $iana );

		if ( null === $dt_live ) {
			$gaps             = self::live_event_gaps( $date, $time );
			self::$last_error = sprintf(
				'Live schedule unreadable (missing: %1$s): date "%2$s", time "%3$s", timezone "%4$s".',
				empty( $gaps ) ? 'unknown' : implode( ', ', $gaps ),
				trim( (string) $date ),
				trim( (string) $time ),
				$iana
			);
			/**
			 * A write path refused to build a live schedule.
			 *
			 * @param string $date  Date as submitted.
			 * @param string $time  Time as submitted.
			 * @param string $tz    Timezone as submitted.
			 * @param string $error Reason from last_error().
			 */
			do_action( 'wi_live_event_schedule_rejected', $date, $time, $tz, self::$last_error );
			return null;
		}

		$gmt         = self::to_mysql_utc( $dt_live );
		$dt_local    = $dt_live->setTimezone( $dtz );
		$legacy_date = $dt_local->format( 'm-d-Y' );
		$legacy_time = $dt_local->format( 'H:i' );

		$duration = (int) $duration;
		if ( $duration <= 0 ) {
			$duration = 60;
		}

		$notification_times = self::build_notification_times( $dt_live, $duration, $dtz );

		return array(
			'webinar_event_start_gmt' => $gmt,
			'webinar_date'            => $legacy_date,
			'webinar_start_time'      => $legacy_time,
			'webinar_timezone'        => $iana,
			'notification_times'      => $notification_times,
		);
	}

	// ─── Notification / reminder schedule ────────────────────────────────

	/**
	 * Build DST-correct reminder timestamps in the webinar timezone.
	 *
	 * The old webinarignition_live_notification_times() used UTC for all
	 * arithmetic, which made the computed times wrong whenever the webinar's
	 * timezone observes DST (e.g. subtracting "1 day" that crosses a clock
	 * change produced a 23h or 25h gap instead of 24h).
	 *
	 * All shifts are performed as DateTimeImmutable::modify() in the webinar's
	 * own timezone so PHP handles the DST edge cases correctly.
	 *
	 * @param DateTimeImmutable $dt_live  Live event start.
	 * @param int               $duration Minutes.
	 * @param DateTimeZone      $dtz      Webinar timezone.
	 * @return array Keyed: 'live','daybefore','hourbefore','hourafter','dayafter'.
	 *               Each: ['date'=>'m-d-Y', 'time'=>'H:i', 'gmt'=>'Y-m-d H:i:s'].
	 */
	public static function build_notification_times( DateTimeImmutable $dt_live, $duration, DateTimeZone $dtz, $webinar_data = null ) {
		$local = $dt_live->setTimezone( $dtz );
		$duration = max( 1, (int) $duration );

		if ( $webinar_data && function_exists( 'wi_mail_notif_slot_datetime' ) ) {
			$keys = array( 1 => 'daybefore', 2 => 'hourbefore', 3 => 'live', 4 => 'hourafter', 5 => 'dayafter' );
			$result = array();
			foreach ( $keys as $num => $key ) {
				$dt = wi_mail_notif_slot_datetime( $dt_live, (int) $num, $duration, $webinar_data )->setTimezone( $dtz );
				$result[ $key ] = array(
					'date' => $dt->format( 'm-d-Y' ),
					'time' => $dt->format( 'H:i' ),
					'gmt'  => self::to_mysql_utc( $dt ),
				);
			}
			return $result;
		}

		$slots = array(
			'live'       => $local,
			'daybefore'  => $local->modify( '-1 day' ),
			'hourbefore' => $local->modify( '-1 hour' ),
			'hourafter'  => $local->modify( '+' . ( $duration + 60 ) . ' minutes' ),
			'dayafter'   => $local->modify( '+1 day' ),
		);

		$result = array();
		foreach ( $slots as $key => $dt ) {
			$result[ $key ] = array(
				'date' => $dt->format( 'm-d-Y' ),
				'time' => $dt->format( 'H:i' ),
				'gmt'  => self::to_mysql_utc( $dt ),
			);
		}

		return $result;
	}

	// ─── Display helpers ─────────────────────────────────────────────────

	/**
	 * Format a UTC timestamp or MySQL UTC string for human display using
	 * wp_date() so WordPress locale/i18n is respected.
	 *
	 * @param int|string      $utc_ts     Unix timestamp or "Y-m-d H:i:s" UTC string.
	 * @param string          $format     PHP date format string.
	 * @param DateTimeZone    $display_tz Target display timezone; null = site TZ.
	 * @return string
	 */
	public static function format_for_display( $utc_ts, $format, ?DateTimeZone $display_tz = null ) {
		if ( is_string( $utc_ts ) && ! is_numeric( $utc_ts ) ) {
			$utc_ts = strtotime( $utc_ts . ' UTC' );
		}
		if ( ! $utc_ts ) {
			return '';
		}
		if ( null === $display_tz ) {
			$display_tz = wp_timezone();
		}
		return wp_date( $format, (int) $utc_ts, $display_tz );
	}

	/**
	 * Formatted date string for a live webinar — with DST and i18n.
	 *
	 * @param object      $webinar     Campaign data object.
	 * @param string|null $date_format PHP format; null = webinar or site default.
	 * @return string
	 */
	public static function get_live_date_formatted( $webinar, $date_format = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}
		if ( empty( $date_format ) ) {
			$date_format = self::wi_resolve_display_format( $webinar, 'date' );
		}

		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return '';
		}

		$iana = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		return self::with_webinar_locale(
			$webinar,
			function () use ( $dt, $date_format, $iana ) {
				return self::format_for_display( $dt->getTimestamp(), $date_format, new DateTimeZone( $iana ) );
			}
		);
	}

	/**
	 * Formatted time string for a live webinar — with DST and i18n.
	 *
	 * @param object      $webinar     Campaign data object.
	 * @param string|null $time_format PHP format; null = webinar or site default.
	 * @param bool        $append_tz   Append DST-aware abbreviation (e.g. CEST).
	 * @return string
	 */
	public static function get_live_time_formatted( $webinar, $time_format = null, $append_tz = false ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}
		if ( empty( $time_format ) ) {
			$time_format = self::wi_resolve_display_format( $webinar, 'time' );
		}

		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return '';
		}

		$iana      = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		$formatted = self::format_for_display( $dt->getTimestamp(), $time_format, new DateTimeZone( $iana ) );

		if ( $append_tz ) {
			$abbr      = WiDateHelpers::webinarignition_get_tz_abbr_from_name( $iana );
			$formatted = trim( $formatted ) . ' ' . $abbr;
		}

		return $formatted;
	}

	// ─── Evergreen helpers ────────────────────────────────────────────────

	/**
	 * Resolve the effective IANA timezone for an evergreen webinar slot.
	 *
	 * @param object      $webinar
	 * @param string|null $user_tz_detected JS-detected IANA string.
	 * @param object|null $lead             Lead row.
	 * @return string IANA timezone.
	 */
	public static function evergreen_effective_tz( $webinar, $user_tz_detected = null, $lead = null ) {
		$type = isset( $webinar->auto_timezone_type ) ? $webinar->auto_timezone_type : 'user_specific';

		if ( 'fixed' === $type && ! empty( $webinar->auto_timezone_custom ) ) {
			return self::normalize_tz( $webinar->auto_timezone_custom );
		}
		if ( ! empty( $user_tz_detected ) ) {
			return self::normalize_tz( $user_tz_detected );
		}
		if ( ! empty( $lead ) && ! empty( $lead->lead_timezone ) ) {
			return self::normalize_tz( $lead->lead_timezone );
		}

		return wp_timezone_string();
	}

	/**
	 * Parse a date_picked_and_live string with an explicit timezone.
	 *
	 * @param string $date_picked_and_live "Y-m-d H:i:s" from lead meta.
	 * @param string $tz                   IANA timezone.
	 * @return DateTimeImmutable|null
	 */
	public static function parse_evergreen_slot( $date_picked_and_live, $tz ) {
		if ( empty( $date_picked_and_live ) ) {
			return null;
		}
		$dtz = self::make_dtz( $tz );
		$dt  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date_picked_and_live, $dtz );
		if ( ! $dt instanceof DateTimeImmutable ) {
			$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date_picked_and_live, $dtz );
		}
		return $dt instanceof DateTimeImmutable ? $dt : null;
	}

	/**
	 * Format an evergreen lead's picked slot for participant display.
	 *
	 * @param object      $webinar
	 * @param object|null $lead
	 * @param string|null $format  PHP date format.
	 * @return string
	 */
	public static function get_evergreen_slot_formatted( $webinar, $lead, $format = null ) {
		if ( empty( $lead ) || empty( $lead->date_picked_and_live ) ) {
			return '';
		}
		if ( empty( $format ) ) {
			$format = self::wi_resolve_display_format( $webinar, 'date' );
		}
		$tz = self::evergreen_effective_tz( $webinar, null, $lead );
		$dt = self::parse_evergreen_slot( $lead->date_picked_and_live, $tz );
		if ( null === $dt ) {
			return '';
		}
		return self::with_webinar_locale(
			$webinar,
			function () use ( $dt, $format, $tz ) {
				return self::format_for_display( $dt->getTimestamp(), $format, new DateTimeZone( $tz ) );
			}
		);
	}

	/**
	 * Formatted time for an evergreen lead's picked slot (wp_date / lead-effective TZ).
	 *
	 * @param object      $webinar      Campaign data object.
	 * @param object|null $lead         Lead row.
	 * @param string|null $time_format  PHP time format; null = webinar or site default.
	 * @param bool        $append_tz    Append DST-aware abbreviation for the effective TZ.
	 * @return string
	 */
	public static function get_evergreen_time_formatted( $webinar, $lead, $time_format = null, $append_tz = false ) {
		if ( empty( $lead ) || empty( $lead->date_picked_and_live ) ) {
			return '';
		}
		if ( empty( $time_format ) ) {
			$time_format = self::wi_resolve_display_format( $webinar, 'time' );
		}
		$tz = self::evergreen_effective_tz( $webinar, null, $lead );
		$dt = self::parse_evergreen_slot( $lead->date_picked_and_live, $tz );
		if ( null === $dt ) {
			return '';
		}
		$dtz       = new DateTimeZone( $tz );
		$formatted = self::format_for_display( $dt->getTimestamp(), $time_format, $dtz );
		if ( $append_tz ) {
			$abbr      = WiDateHelpers::webinarignition_get_tz_abbr_from_name( $tz );
			$formatted = trim( $formatted ) . ' ' . $abbr;
		}
		return $formatted;
	}

	/**
	 * Parse fixed-schedule evergreen wall clock (Tab6 fixed slot).
	 *
	 * @param object $webinar Campaign data object.
	 * @return DateTimeImmutable|null
	 */
	public static function parse_fixed_evergreen_submit( $webinar ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return null;
		}
		// HTML5 + callback2: prefer canonical auto_date_fixed / auto_time_fixed; legacy *_submit still supported.
		$ds = isset( $webinar->auto_date_fixed_submit ) ? trim( (string) $webinar->auto_date_fixed_submit ) : '';
		if ( '' === $ds && isset( $webinar->auto_date_fixed ) ) {
			$ds = trim( (string) $webinar->auto_date_fixed );
		}
		$ts = isset( $webinar->auto_time_fixed_submit ) ? trim( (string) $webinar->auto_time_fixed_submit ) : '';
		if ( '' === $ts && isset( $webinar->auto_time_fixed ) ) {
			$ts = trim( (string) $webinar->auto_time_fixed );
		}
		if ( '' === $ds || '' === $ts ) {
			return null;
		}
		$tz_raw = isset( $webinar->auto_timezone_fixed ) ? (string) $webinar->auto_timezone_fixed : 'UTC';
		$iana   = self::normalize_tz( $tz_raw );
		$dt     = self::parse_local( $ds, $ts, $iana );
		if ( $dt instanceof DateTimeImmutable ) {
			return $dt;
		}
		$ds_submit = isset( $webinar->auto_date_fixed_submit ) ? trim( (string) $webinar->auto_date_fixed_submit ) : '';
		$ts_submit = isset( $webinar->auto_time_fixed_submit ) ? trim( (string) $webinar->auto_time_fixed_submit ) : '';
		if ( '' === $ds_submit || '' === $ts_submit ) {
			return null;
		}
		$dtz = self::make_dtz( $iana );
		$try = DateTimeImmutable::createFromFormat( 'm-d-Y h:i A', $ds_submit . ' ' . $ts_submit, $dtz );
		if ( $try instanceof DateTimeImmutable ) {
			return $try;
		}
		$try = DateTimeImmutable::createFromFormat( 'm-d-Y H:i', $ds_submit . ' ' . $ts_submit, $dtz );
		if ( $try instanceof DateTimeImmutable ) {
			return $try;
		}
		return null;
	}

	/**
	 * Fixed evergreen: formatted date string (same format pipeline as live Tab1).
	 *
	 * @param object      $webinar     Campaign data object.
	 * @param string|null $date_format PHP format; null = webinar or site default.
	 * @return string
	 */
	public static function get_fixed_evergreen_date_formatted( $webinar, $date_format = null ) {
		$dt = self::parse_fixed_evergreen_submit( $webinar );
		if ( null === $dt ) {
			return '';
		}
		if ( empty( $date_format ) ) {
			$date_format = self::wi_resolve_display_format( $webinar, 'date' );
		}
		$tz_raw = isset( $webinar->auto_timezone_fixed ) ? (string) $webinar->auto_timezone_fixed : 'UTC';
		$iana   = self::normalize_tz( $tz_raw );
		return self::with_webinar_locale(
			$webinar,
			function () use ( $dt, $date_format, $iana ) {
				return self::format_for_display( $dt->getTimestamp(), $date_format, new DateTimeZone( $iana ) );
			}
		);
	}

	/**
	 * Fixed evergreen: formatted time string.
	 *
	 * @param object      $webinar     Campaign data object.
	 * @param string|null $time_format PHP format; null = webinar or site default.
	 * @return string
	 */
	public static function get_fixed_evergreen_time_formatted( $webinar, $time_format = null ) {
		$dt = self::parse_fixed_evergreen_submit( $webinar );
		if ( null === $dt ) {
			return '';
		}
		if ( empty( $time_format ) || in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
			$time_format = self::wi_resolve_display_format( $webinar, 'time' );
		}
		$tz_raw = isset( $webinar->auto_timezone_fixed ) ? (string) $webinar->auto_timezone_fixed : 'UTC';
		$iana   = self::normalize_tz( $tz_raw );
		return self::format_for_display( $dt->getTimestamp(), $time_format, new DateTimeZone( $iana ) );
	}

	/**
	 * Thin public aliases for participant surfaces (Tab1 parity).
	 *
	 * @param object            $webinar       Campaign data object.
	 * @param string|null       $date_format   PHP date format.
	 * @param string|null       $time_format   PHP time format.
	 * @param bool              $append_tz     For time: append TZ abbreviation.
	 * @param DateTimeZone|null $tz_override   Optional display TZ for combined datetime.
	 * @return string
	 */
	public static function format_public_live_date( $webinar, $date_format = null ) {
		return self::get_live_date_formatted( $webinar, $date_format );
	}

	public static function format_public_live_time( $webinar, $time_format = null, $append_tz = false ) {
		return self::get_live_time_formatted( $webinar, $time_format, $append_tz );
	}

	public static function format_public_live_datetime( $webinar, ?DateTimeZone $tz_override = null, $date_format = null, $time_format = null ) {
		return self::format_display_datetime( $webinar, $tz_override, $date_format, $time_format );
	}

	// ─── Display helpers (A046) ──────────────────────────────────────────

	/**
	 * Resolve the canonical date_format string from Tab6 POST data.
	 *
	 * Tab6 stores three overlapping fields (date_format, date_format_custom,
	 * date_format_custom_new) plus a Day-Toggle (display_day / day_string).
	 * This method picks the right value, optionally prepends the day prefix,
	 * and returns a single authoritative format string for both date_format
	 * and all legacy aliases so they stay in sync.
	 *
	 * @param array $post  Raw $_POST (after sanitize_text_field callers).
	 * @return array{date_format: string, time_format: string}
	 */
	public static function resolve_admin_format( array $post ) {
		// A305: locale for locale-correct empty-format fallback (webinar language,
		// not settings_language which may carry 'yes'/'no' in some create flows).
		$wi_admin_locale = '';
		foreach ( array( 'webinar_lang', 'applang', 'settings_language' ) as $wi_lc_key ) {
			if ( ! empty( $post[ $wi_lc_key ] ) && preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', (string) $post[ $wi_lc_key ] ) ) {
				$wi_admin_locale = (string) $post[ $wi_lc_key ];
				break;
			}
		}
		// --- Date format ---
		// A066: __WI_CUSTOM__ sentinel means the custom text field governs; any other value is a preset.
		// Priority: if sentinel -> date_format_custom text; if preset radio -> preset value; fallbacks follow.
		$wi_custom_sentinel = '__WI_CUSTOM__';
		$choice             = isset( $post['date_format_custom_new'] ) ? trim( (string) $post['date_format_custom_new'] ) : '';

		$date_fmt = '';
		if ( $wi_custom_sentinel === $choice || 'custom' === strtolower( $choice ) ) {
			// Custom text field governs.
			$date_fmt = isset( $post['date_format_custom'] ) ? trim( (string) $post['date_format_custom'] ) : '';
		} elseif ( '' !== $choice ) {
			// A named preset was selected -- use it directly; stale date_format_custom is ignored.
			$date_fmt = $choice;
		} elseif ( ! empty( $post['date_format_custom'] ) ) {
			// Legacy path: no new radio, fall back to custom text.
			$date_fmt = trim( (string) $post['date_format_custom'] );
		} elseif ( ! empty( $post['date_format'] ) ) {
			$date_fmt = trim( (string) $post['date_format'] );
		}

		if ( '' === $date_fmt ) {
			$date_fmt = self::wi_locale_default_format( 'date', $wi_admin_locale );
		}

		// Remove duplicate leading weekday tokens (legacy saves with repeated prefixes).
		$date_fmt = preg_replace( '/^(\s*[lD]\s*,\s*){2,}/', '$1', $date_fmt );

		// Legacy: wi_show_day checkbox (create wizard / old saves without sentinel).
		// Prepend only when format does not already start with a weekday token.
		if ( ! preg_match( '/^\s*[lD]\s*,/', $date_fmt ) ) {
			$wi_show = isset( $post['wi_show_day'] ) ? (string) $post['wi_show_day'] : '';
			if ( '1' === $wi_show || 'on' === strtolower( $wi_show ) ) {
				$ds       = ( isset( $post['day_string'] ) && 'l' === $post['day_string'] ) ? 'l' : 'D';
				$date_fmt = $ds . ', ' . preg_replace( '/^\s*[lD]\s*,\s*/', '', $date_fmt );
			}
		}

		// Legacy display_day field (Tab1 live-bus, old saves).
		$display_day = isset( $post['display_day'] ) ? (string) $post['display_day'] : '';
		if ( '' !== $display_day && ! preg_match( '/^\s*[lD]\s*,/', $date_fmt ) ) {
			if ( in_array( $display_day, array( 'short', 'D', '1' ), true ) ) {
				$date_fmt = 'D, ' . preg_replace( '/^\s*[lD]\s*,\s*/', '', $date_fmt );
			} elseif ( in_array( $display_day, array( 'long', 'l', '2' ), true ) ) {
				$date_fmt = 'l, ' . preg_replace( '/^\s*[lD]\s*,\s*/', '', $date_fmt );
			}
		}

		// --- Time format ---
		// Priority: selected Radio > custom text > saved time_format > WP default.
		$time_fmt = '';

		if ( ! empty( $post['time_format'] ) ) {
			$time_fmt = $post['time_format'];
		} elseif ( ! empty( $post['time_format_custom'] ) ) {
			$time_fmt = $post['time_format_custom'];
		}

		// Normalise legacy shorthand values that used to be stored.
		if ( in_array( $time_fmt, array( '12hour', '24hour' ), true ) ) {
			$time_fmt = '';
		}

		if ( empty( $time_fmt ) ) {
			$time_fmt = self::wi_locale_default_format( 'time', $wi_admin_locale );
		}

		return array(
			'date_format' => $date_fmt,
			'time_format' => $time_fmt,
		);
	}

	/**
	 * Return the webinar event time formatted for Tab1 admin caption display.
	 *
	 * Uses webinar_event_start_gmt (or legacy fallback) and formats in the
	 * webinar's own timezone according to the campaign's time_format setting.
	 *
	 * @param object      $webinar     Campaign data object.
	 * @param string|null $time_format PHP time format; null = webinar setting or WP default.
	 * @return string  Formatted time, e.g. "2:30 PM" or "14:30".
	 */
	public static function format_admin_time( $webinar, $time_format = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}

		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return '';
		}

		if ( empty( $time_format ) ) {
			$time_format = ! empty( $webinar->time_format ) ? $webinar->time_format : '';
		}
		if ( empty( $time_format ) || in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
			$time_format = get_option( 'time_format', 'H:i' );
		}

		$iana = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		return self::format_for_display( $dt->getTimestamp(), $time_format, new DateTimeZone( $iana ) );
	}

	/**
	 * Return the webinar event time in 24-hour "H:i" for <input type="time">.
	 *
	 * @param object $webinar Campaign data object.
	 * @return string "H:i", e.g. "14:30". Empty string if no event time.
	 */
	public static function format_admin_time_24h( $webinar ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}

		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return '';
		}

		$iana = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		return self::format_for_display( $dt->getTimestamp(), 'H:i', new DateTimeZone( $iana ) );
	}

	/**
	 * Return the webinar event formatted as a full date-time string.
	 *
	 * Used by TY page, Email, and Tab6 preview. All three use the same source.
	 *
	 * @param object            $webinar      Campaign data object.
	 * @param DateTimeZone|null $tz           Display timezone; null = webinar TZ.
	 * @param string|null       $date_format  PHP date format; null = webinar setting or WP default.
	 * @param string|null       $time_format  PHP time format; null = webinar setting or WP default.
	 * @return string  e.g. "Donnerstag, 4. Juni 2026 14:30".
	 */
	public static function format_display_datetime( $webinar, ?DateTimeZone $tz = null, ?string $date_format = null, ?string $time_format = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}

		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return '';
		}

		$iana = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		if ( null === $tz ) {
			$tz = new DateTimeZone( $iana );
		}

		// Resolve date format (Tab6 canonical > legacy alias > WP default).
		if ( empty( $date_format ) ) {
			$date_format = ! empty( $webinar->date_format )
				? $webinar->date_format
				: ( ! empty( $webinar->date_format_custom_new )
					? $webinar->date_format_custom_new
					: ( ! empty( $webinar->date_format_custom )
						? $webinar->date_format_custom
						: get_option( 'date_format', 'F j, Y' ) ) );
		}

		// Resolve time format.
		if ( empty( $time_format ) ) {
			$time_format = ! empty( $webinar->time_format ) ? $webinar->time_format : '';
		}
		if ( empty( $time_format ) || in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
			$time_format = get_option( 'time_format', 'H:i' );
		}

		$ts   = $dt->getTimestamp();
		$date = self::format_for_display( $ts, $date_format, $tz );
		$time = self::format_for_display( $ts, $time_format, $tz );

		return trim( $date . ' ' . $time );
	}

	/**
	 * Build the data array consumed by the frontend countdown JS.
	 *
	 * Replaces the ad-hoc gmdate(strtotime(...)) block in wi-frontend-functions.php.
	 * The parts feed the webinarData ex* keys the TY countdown used to consume
	 * (legacy jquery-countdown UTCDate: local broken-down parts plus a tzOffset
	 * in minutes relative to UTC).
	 *
	 * @param object $webinar Campaign data object (live webinar).
	 * @return array{exYear:int,exMonth:int,exDay:int,exHr:int,exMin:int,tzOffset:int}|null
	 *         Null when no valid event start can be determined.
	 */
	public static function to_countdown_parts( $webinar ) {
		$dt = self::from_campaign_live( $webinar );
		if ( null === $dt ) {
			return null;
		}

		$iana  = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		$dtz   = new DateTimeZone( $iana );
		$local = $dt->setTimezone( $dtz );

		// tzOffset: minutes offset from UTC (same convention the legacy countdown used).
		$tz_offset = (int) round( $dtz->getOffset( $local ) / 60 );

		return array(
			'exYear'   => (int) $local->format( 'Y' ),
			'exMonth'  => (int) $local->format( 'n' ),
			'exDay'    => (int) $local->format( 'j' ),
			'exHr'     => (int) $local->format( 'G' ),
			'exMin'    => (int) $local->format( 'i' ),
			'tzOffset' => $tz_offset,
		);
	}

	/**
	 * Thank-you countdown anchor: canonical UTC start + server "now" unix for client clock sync.
	 *
	 * Live webinars use from_campaign_live; evergreen uses the same instant resolution as
	 * to_countdown_parts_evergreen().
	 *
	 * @param object      $webinar Campaign object.
	 * @param object|null $lead    Lead row for evergreen; ignored for live.
	 * @return array{target:int,server:int}|null  Unix seconds UTC, or null if start unknown.
	 */
	public static function ty_countdown_anchor_unix( $webinar, $lead = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return null;
		}
		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar );
		$dt      = null;
		if ( $is_auto ) {
			if ( empty( $lead ) || ! is_object( $lead ) ) {
				return null;
			}
			$iana = self::evergreen_effective_tz( $webinar, null, $lead );
			$dtz  = self::make_dtz( $iana );
			if ( ! empty( $lead->date_picked_and_live ) ) {
				$dt = self::parse_evergreen_slot( (string) $lead->date_picked_and_live, $iana );
			}
			if ( ! $dt instanceof DateTimeImmutable && isset( $webinar->lp_schedule_type ) && 'fixed' === $webinar->lp_schedule_type ) {
				$date_submit = isset( $webinar->auto_date_fixed_submit ) ? (string) $webinar->auto_date_fixed_submit : '';
				$time_submit = isset( $webinar->auto_time_fixed_submit ) ? (string) $webinar->auto_time_fixed_submit : '';
				if ( $date_submit !== '' && $time_submit !== '' ) {
					$dt = DateTimeImmutable::createFromFormat( 'm-d-Y h:i A', $date_submit . ' ' . $time_submit, $dtz );
					if ( ! $dt instanceof DateTimeImmutable ) {
						$dt = DateTimeImmutable::createFromFormat( 'm-d-Y H:i', $date_submit . ' ' . $time_submit, $dtz );
					}
				}
			}
			if ( ! $dt instanceof DateTimeImmutable && isset( $webinar->lp_schedule_type ) && 'delayed' === $webinar->lp_schedule_type ) {
				$dt = self::evergreen_authoritative_slot_for_lead( $webinar, $iana );
			}
		} else {
			$dt = self::from_campaign_live( $webinar );
		}
		if ( ! $dt instanceof DateTimeImmutable ) {
			return null;
		}
		return array(
			'target' => (int) $dt->getTimestamp(),
			'server' => (int) time(),
		);
	}

	/**
	 * Countdown parts for evergreen thank-you: per-lead slot in effective TZ.
	 * Matches shapes of to_countdown_parts() for the webinarData ex* keys.
	 *
	 * @param object      $webinar Campaign object.
	 * @param object      $lead    Lead row (date_picked_and_live, lead_timezone).
	 * @return array{exYear:int,exMonth:int,exDay:int,exHr:int,exMin:int,tzOffset:int}|null
	 */
	public static function to_countdown_parts_evergreen( $webinar, $lead ) {
		if ( ! $webinar || ! is_object( $webinar ) || ! $lead || ! is_object( $lead ) ) {
			return null;
		}
		$iana = self::evergreen_effective_tz( $webinar, null, $lead );
		$dtz  = self::make_dtz( $iana );
		$dt   = null;
		if ( ! empty( $lead->date_picked_and_live ) ) {
			$dt = self::parse_evergreen_slot( (string) $lead->date_picked_and_live, $iana );
		}
		if ( ! $dt instanceof DateTimeImmutable && isset( $webinar->lp_schedule_type ) && 'fixed' === $webinar->lp_schedule_type ) {
			$date_submit = isset( $webinar->auto_date_fixed_submit ) ? (string) $webinar->auto_date_fixed_submit : '';
			$time_submit = isset( $webinar->auto_time_fixed_submit ) ? (string) $webinar->auto_time_fixed_submit : '';
			if ( $date_submit !== '' && $time_submit !== '' ) {
				$dt = DateTimeImmutable::createFromFormat( 'm-d-Y h:i A', $date_submit . ' ' . $time_submit, $dtz );
				if ( ! $dt instanceof DateTimeImmutable ) {
					$dt = DateTimeImmutable::createFromFormat( 'm-d-Y H:i', $date_submit . ' ' . $time_submit, $dtz );
				}
			}
		}
		if ( ! $dt instanceof DateTimeImmutable && isset( $webinar->lp_schedule_type ) && 'delayed' === $webinar->lp_schedule_type ) {
			$dt = self::evergreen_authoritative_slot_for_lead( $webinar, $iana );
		}
		if ( ! $dt instanceof DateTimeImmutable ) {
			return null;
		}
		$tz_offset = (int) round( $dtz->getOffset( $dt ) / 60 );
		return array(
			'exYear'   => (int) $dt->format( 'Y' ),
			'exMonth'  => (int) $dt->format( 'n' ),
			'exDay'    => (int) $dt->format( 'j' ),
			'exHr'     => (int) $dt->format( 'G' ),
			'exMin'    => (int) $dt->format( 'i' ),
			'tzOffset' => $tz_offset,
		);
	}

	/**
	 * Locale-correct default date/time format string (A305 — central fallback).
	 *
	 * Mirrors the Tab6 preset logic: WordPress core's own translation of the
	 * "F j, Y" / "g:i a" msgids in the target locale yields the regionally
	 * correct, properly escaped format (es: "j \d\e F \d\e Y", de: "j. F Y",
	 * 24h "H:i" where the locale uses it). Every display + save path funnels its
	 * empty-format fallback through here so a webinar whose own format is still
	 * empty never drops back to the bare (often English) site option.
	 *
	 * @param string $type   'date' or 'time'.
	 * @param string $locale Target locale e.g. 'es_ES'. Empty / non-locale = site option.
	 * @return string PHP date format string (never empty).
	 */
	public static function wi_locale_default_format( string $type, string $locale = '' ): string {
		$is_time = ( 'time' === $type );
		$msgid   = $is_time ? 'g:i a' : 'F j, Y';
		$site    = $is_time ? get_option( 'time_format', 'H:i' ) : get_option( 'date_format', 'F j, Y' );
		$hard    = $is_time ? 'H:i' : 'F j, Y';

		// Only switch when it looks like a real locale (es, es_ES). Some flows
		// store 'yes'/'no' in settings_language — those must never switch locale.
		if ( '' === $locale || ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $locale ) || ! function_exists( 'switch_to_locale' ) ) {
			$fmt = '' !== (string) $site ? (string) $site : $hard;
			// B4 (2026-07-27): this early return skipped the short-weekday prefix below,
			// so English/no-locale campaigns showed a bare date ("November 15, 2025")
			// while locale-switched campaigns showed "D, ..." — inconsistent per Tobias.
			if ( ! $is_time && '' !== $fmt && ! preg_match( '/^\s*[lD]\b/', $fmt ) ) {
				$fmt = 'D, ' . $fmt;
			}
			return $fmt;
		}

		$switched = switch_to_locale( $locale );
		// Read unconditionally — switch_to_locale() returns false when the locale
		// is already active, but the core translations are loaded either way.
		$fmt = $is_time ? __( 'g:i a', 'default' ) : __( 'F j, Y', 'default' ); // 'default' (core) domain — locale-aware date format.
		if ( $switched ) {
			restore_previous_locale();
		}
		if ( '' === (string) $fmt ) {
			$fmt = '' !== (string) $site ? (string) $site : $hard;
		}
		if ( 'en' !== strtolower( substr( $locale, 0, 2 ) ) ) {
			if ( ! $is_time && in_array( (string) $fmt, array( 'F j, Y', 'l F j, Y' ), true ) ) {
				$fmt = 'j F Y';
			} elseif ( $is_time && 'g:i a' === (string) $fmt ) {
				$fmt = 'H:i';
			}
		}

		// #A1281: the SHORT weekday belongs in the default date — for live and evergreen,
		// hand-built and AI-built alike. Tobias: "Ich kann persönlich mit dem dritten
		// Achten nix anfangen, aber mit Donnerstag um neun Uhr. Es gibt unterschiedliche
		// Leute, die unterschiedlich denken." A weekday turns an abstract number into a
		// point in the reader's own week, which is what decides whether they show up.
		// Only prepend when the format does not already start with a weekday token.
		if ( ! $is_time && '' !== (string) $fmt && ! preg_match( '/^\s*[lD]\b/', (string) $fmt ) ) {
			$fmt = 'D, ' . $fmt;
		}

		return (string) $fmt;
	}

	/**
	 * Resolve participant-facing date or time format from webinar settings.
	 *
	 * @param object $webinar Campaign data object.
	 * @param string $type    'date' or 'time'.
	 * @return string PHP date format string.
	 */
	public static function wi_resolve_display_format( $webinar, string $type ): string {
		$locale = '';
		if ( $webinar && is_object( $webinar ) ) {
			if ( ! empty( $webinar->webinar_lang ) ) {
				$locale = (string) $webinar->webinar_lang;
			} elseif ( ! empty( $webinar->settings_language ) ) {
				$locale = (string) $webinar->settings_language;
			}
		}

		// #A1281: the format the host CHOSE wins. This used to jump straight to the locale
		// default, so a campaign saved as "D, j. F Y" showed the weekday on the settings
		// screen but not on the registration page or in the grid — the setting looked
		// broken because display never read it. Tobias: "Das muss eben so sein wie bei
		// den Einstellungen."
		if ( $webinar && is_object( $webinar ) ) {
			$stored_key = ( 'time' === $type ) ? 'time_format' : 'date_format';
			$stored     = isset( $webinar->$stored_key ) ? trim( (string) $webinar->$stored_key ) : '';
			if ( '' !== $stored ) {
				return $stored;
			}
		}

		return self::wi_locale_default_format( $type, $locale );
	}

	/**
	 * Overwrite stored date/time format fields from webinar locale (WordPress core default for that language).
	 * Used on AI import so JSON cannot inject display formats.
	 *
	 * @param object $webinar Campaign data object.
	 * @return object
	 */
	public static function wi_sync_stored_formats_from_locale( $webinar ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return $webinar;
		}
		$locale = '';
		if ( ! empty( $webinar->webinar_lang ) ) {
			$locale = (string) $webinar->webinar_lang;
		} elseif ( ! empty( $webinar->settings_language ) ) {
			$locale = (string) $webinar->settings_language;
		}
		$date_fmt = self::wi_locale_default_format( 'date', $locale );
		$time_fmt = self::wi_locale_default_format( 'time', $locale );
		$webinar->date_format            = $date_fmt;
		$webinar->date_format_custom     = $date_fmt;
		$webinar->date_format_custom_new = $date_fmt;
		$webinar->time_format            = $time_fmt;
		$webinar->time_format_custom     = $time_fmt;
		return $webinar;
	}

	/**
	 * Switch to webinar language for wp_date/date_i18n, run callback, restore locale.
	 *
	 * @param object   $webinar Campaign data object.
	 * @param callable $cb      Callback returning formatted string.
	 * @return string
	 */
	public static function with_webinar_locale( $webinar, callable $cb ): string {
		$switched = false;
		$locale   = '';
		if ( $webinar && is_object( $webinar ) && ! empty( $webinar->webinar_lang ) ) {
			$locale = class_exists( 'WebinarignitionManager' )
				? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar->webinar_lang )
				: (string) $webinar->webinar_lang;
			if ( function_exists( 'switch_to_locale' ) && get_locale() !== $locale ) {
				$switched = (bool) switch_to_locale( $locale );
			}
			// One cron tick walks every campaign, so this runs repeatedly in the same request.
			// The helper unloads reloadable-free (otherwise the first campaign's file keeps
			// winning inside WP_Translation_Controller) and only touches the catalogue when a
			// readable MO was resolved.
			if ( class_exists( 'WebinarignitionManager' ) ) {
				WebinarignitionManager::webinarignition_load_participant_textdomain( $locale );
			}
		}
		$result = (string) call_user_func( $cb );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $result;
	}

	/**
	 * Resolve display DateTimeZone for a lead (live campaign instant).
	 *
	 * @param object      $webinar Campaign data object.
	 * @param object|null $lead    Lead row.
	 * @return DateTimeZone
	 */
	public static function display_tz_for_lead( $webinar, $lead = null ): DateTimeZone {
		$iana = '';
		if ( ! empty( $lead ) ) {
			$candidates = array();
			if ( isset( $lead->lead_timezone ) ) {
				$candidates[] = (string) $lead->lead_timezone;
			}
			if ( isset( $lead->gdpr_data ) && preg_match( '/(?:^|;)\s*tz=([^;]+)/i', (string) $lead->gdpr_data, $wi_gdpr_tz_match ) ) {
				$candidates[] = rawurldecode( trim( (string) $wi_gdpr_tz_match[1] ) );
			}
			if ( isset( $lead->lead_browser_and_os ) ) {
				$candidates[] = (string) $lead->lead_browser_and_os;
			}
			foreach ( $candidates as $candidate ) {
				$candidate = trim( (string) $candidate );
				if ( '' === $candidate ) {
					continue;
				}
				if ( class_exists( 'WiCalendarExport' ) && ! WiCalendarExport::is_valid_timezone_candidate( $candidate ) ) {
					continue;
				}
				$iana = self::normalize_tz( $candidate );
				break;
			}
		}
		if ( '' === $iana ) {
			$iana = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		}
		return self::make_dtz( $iana );
	}

	/**
	 * Unix timestamp for participant display (live or evergreen slot).
	 *
	 * @param object      $webinar Campaign data object.
	 * @param object|null $lead    Lead row.
	 * @return int|null
	 */
	public static function participant_event_ts( $webinar, $lead = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return null;
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) ) {
			if ( ! empty( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
				$tz = self::evergreen_effective_tz( $webinar, null, $lead );
				$dt = self::parse_evergreen_slot( $lead->date_picked_and_live, $tz );
				return $dt instanceof DateTimeImmutable ? $dt->getTimestamp() : null;
			}
			$schedule = isset( $webinar->lp_schedule_type ) ? (string) $webinar->lp_schedule_type : '';
			if ( in_array( $schedule, array( 'fixed', 'delayed' ), true ) && ! empty( $lead ) && ! empty( $lead->lead_timezone ) ) {
				$slot = self::evergreen_authoritative_slot_for_lead( $webinar, $lead->lead_timezone );
				return $slot instanceof DateTimeImmutable ? $slot->getTimestamp() : null;
			}
		}
		$dt = self::from_campaign_live( $webinar );
		return $dt instanceof DateTimeImmutable ? $dt->getTimestamp() : null;
	}

	/**
	 * Formatted date for participant (lead TZ + webinar format).
	 *
	 * @param object      $webinar Campaign data object.
	 * @param object|null $lead    Lead row.
	 * @return string
	 */
	public static function format_date_for_lead( $webinar, $lead = null ) {
		return self::with_webinar_locale( $webinar, function () use ( $webinar, $lead ) {
			$ts = self::participant_event_ts( $webinar, $lead );
			if ( ! $ts ) {
				return '';
			}
			$fmt = self::wi_resolve_display_format( $webinar, 'date' );
			$tz  = self::display_tz_for_lead( $webinar, $lead );
			return self::format_for_display( $ts, $fmt, $tz );
		} );
	}

	/**
	 * Formatted time for participant (lead TZ + webinar format).
	 *
	 * @param object      $webinar Campaign data object.
	 * @param object|null $lead    Lead row.
	 * @return string
	 */
	public static function format_time_for_lead( $webinar, $lead = null ) {
		return self::with_webinar_locale( $webinar, function () use ( $webinar, $lead ) {
			$ts = self::participant_event_ts( $webinar, $lead );
			if ( ! $ts ) {
				return '';
			}
			$fmt = self::wi_resolve_display_format( $webinar, 'time' );
			$tz  = self::display_tz_for_lead( $webinar, $lead );
			return self::format_for_display( $ts, $fmt, $tz );
		} );
	}

	/**
	 * Date, time, and IANA timezone for participant display.
	 *
	 * @param object      $webinar Campaign data object.
	 * @param object|null $lead    Lead row.
	 * @return array{date:string,time:string,iana:string}
	 */
	public static function format_datetime_parts_for_lead( $webinar, $lead = null ): array {
		$context = self::participant_event_context( $webinar, $lead );
		return array(
			'date' => $context['date'],
			'time' => $context['time'],
			'iana' => $context['iana'],
		);
	}

	/**
	 * Admin previews show the webinar wall clock; real participant views show the lead timezone.
	 *
	 * @return bool
	 */
	public static function is_preview_display_context(): bool {
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return true;
		}
		$lid = '';
		if ( isset( $_GET['lid'] ) ) {
			$lid = trim( rawurldecode( sanitize_text_field( wp_unslash( $_GET['lid'] ) ) ) );
		}
		if ( '11111' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return true;
		}
		$page = function_exists( 'get_query_var' ) ? (string) get_query_var( 'webinarignition_page' ) : '';
		return in_array( $page, array( 'preview_auto_thankyou', 'preview-replay' ), true );
	}

	/**
	 * Webinar timezone used for display when no real participant choice should apply.
	 *
	 * @param object $webinar Campaign data object.
	 * @return DateTimeZone
	 */
	public static function webinar_display_tz( $webinar ): DateTimeZone {
		$tz = '';
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) ) {
			foreach ( array( 'auto_timezone_custom', 'auto_timezone_fixed', 'auto_timezone_delayed', 'webinar_timezone' ) as $field ) {
				if ( isset( $webinar->$field ) && '' !== trim( (string) $webinar->$field ) ) {
					$tz = (string) $webinar->$field;
					break;
				}
			}
		} elseif ( isset( $webinar->webinar_timezone ) ) {
			$tz = (string) $webinar->webinar_timezone;
		}
		return self::make_dtz( $tz );
	}

	/**
	 * Whether two timezones really show a different clock time at a given moment.
	 *
	 * Same UTC offset under another name (VPN exit America/New_York while sitting in
	 * America/Panama) is no difference the participant can see, so it must not trigger a
	 * timezone hint. Compared at the event moment, not "now", so DST is respected.
	 *
	 * @param string   $tz_a First timezone (IANA or legacy).
	 * @param string   $tz_b Second timezone (IANA or legacy).
	 * @param int|null $ts   Moment to compare at; null = now.
	 * @return bool True when the offsets really differ.
	 */
	public static function tz_offsets_differ( $tz_a, $tz_b, $ts = null ) {
		$name_a = self::normalize_tz( $tz_a );
		$name_b = self::normalize_tz( $tz_b );
		if ( $name_a === $name_b ) {
			return false;
		}
		try {
			$moment = new DateTime( '@' . (int) ( null === $ts ? time() : $ts ) );
			return self::make_dtz( $name_a )->getOffset( $moment ) !== self::make_dtz( $name_b )->getOffset( $moment );
		} catch ( Throwable $e ) {
			return true;
		}
	}

	/**
	 * Shared event display context for preview and participant surfaces.
	 *
	 * @param object      $webinar      Campaign data object.
	 * @param object|null $lead         Lead row.
	 * @param bool|null   $is_preview   True = admin preview / webinar time. False = participant / lead time.
	 * @param string|null $date_format  PHP date format; null = webinar setting or WP default.
	 * @param string|null $time_format  PHP time format; null = webinar setting or WP default.
	 * @return array{ts:int|null,date:string,time:string,datetime:string,iana:string,webinar_iana:string,tz_differs:bool,is_preview:bool}
	 */
	public static function event_display_context( $webinar, $lead = null, $is_preview = null, $date_format = null, $time_format = null ): array {
		if ( null === $is_preview ) {
			$is_preview = self::is_preview_display_context();
		}
		$display_tz   = $is_preview ? self::webinar_display_tz( $webinar ) : self::display_tz_for_lead( $webinar, $lead );
		$display_iana = $display_tz->getName();
		$webinar_iana = self::webinar_display_tz( $webinar )->getName();
		$ts           = self::participant_event_ts( $webinar, $is_preview ? null : $lead );

		if ( empty( $date_format ) ) {
			$date_format = self::wi_resolve_display_format( $webinar, 'date' );
		}
		if ( empty( $time_format ) ) {
			$time_format = self::wi_resolve_display_format( $webinar, 'time' );
		}

		$date = $ts ? self::format_for_display( $ts, $date_format, $display_tz ) : '';
		$time = $ts ? self::format_for_display( $ts, $time_format, $display_tz ) : '';

		return array(
			'ts'           => $ts,
			'date'         => $date,
			'time'         => $time,
			'datetime'     => trim( $date . ' ' . $time ),
			'iana'         => $display_iana,
			'webinar_iana' => $webinar_iana,
			'tz_differs'   => ( ! $is_preview && self::tz_offsets_differ( $display_iana, $webinar_iana, $ts ) ),
			'is_preview'   => (bool) $is_preview,
		);
	}

	/**
	 * Shared participant event context for TY, mail, and calendar surfaces.
	 *
	 * @param object      $webinar      Campaign data object.
	 * @param object|null $lead         Lead row.
	 * @param string|null $date_format  PHP date format; null = webinar setting or WP default.
	 * @param string|null $time_format  PHP time format; null = webinar setting or WP default.
	 * @return array{ts:int|null,date:string,time:string,datetime:string,iana:string,webinar_iana:string,tz_differs:bool,is_preview:bool}
	 */
	public static function participant_event_context( $webinar, $lead = null, $date_format = null, $time_format = null ): array {
		return self::event_display_context( $webinar, $lead, false, $date_format, $time_format );
	}

	/**
	 * Formatted participant date/time for TY and mail.
	 *
	 * @param object      $webinar      Campaign data object.
	 * @param object|null $lead         Lead row.
	 * @param string|null $date_format  PHP date format; null = webinar setting or WP default.
	 * @param string|null $time_format  PHP time format; null = webinar setting or WP default.
	 * @return string
	 */
	public static function format_datetime_for_lead( $webinar, $lead = null, $date_format = null, $time_format = null ) {
		$context = self::participant_event_context( $webinar, $lead, $date_format, $time_format );
		return $context['datetime'];
	}

	/**
	 * Format the webinar event date/time for a specific lead's timezone.
	 *
	 * Used to replace the {DATE} placeholder in reminder emails.
	 * Falls back to webinar timezone if lead TZ is invalid.
	 *
	 * @param object      $webinar      Campaign data object.
	 * @param string|null $lead_tz      IANA or legacy TZ from lead row; null = webinar TZ.
	 * @param string|null $date_format  PHP date format; null = webinar setting or WP default.
	 * @param string|null $time_format  PHP time format; null = webinar setting or WP default.
	 * @return string  Formatted date+time string in the lead's local time.
	 */
	public static function format_for_lead_tz( $webinar, $lead_tz = null, $date_format = null, $time_format = null ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return '';
		}

		$iana_display = ! empty( $lead_tz )
			? self::normalize_tz( $lead_tz )
			: self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );

		$tz = new DateTimeZone( $iana_display );
		return self::format_display_datetime( $webinar, $tz, $date_format, $time_format );
	}

	// ─── Delayed evergreen ───────────────────────────────────────────────

	/**
	 * Calculate the start DateTimeImmutable for a delayed evergreen webinar.
	 *
	 * DST-correct replacement for the mutable webinarignition_make_delayed_date().
	 *
	 * @param object $webinar Campaign data.
	 * @return DateTimeImmutable
	 */
	public static function make_delayed_date( $webinar ) {
		$offset = abs( (int) $webinar->delayed_day_offset );
		if ( $offset < 1 ) {
			$offset = 1;
		}

		$tz_str = (
			isset( $webinar->delayed_timezone_type ) &&
			'user_specific' !== $webinar->delayed_timezone_type &&
			! empty( $webinar->auto_timezone_delayed )
		)
			? self::normalize_tz( $webinar->auto_timezone_delayed )
			: wp_timezone_string();

		$dtz = self::make_dtz( $tz_str );
		$dt  = ( new DateTimeImmutable( 'now', $dtz ) )->modify( '+' . $offset . ' days' );

		if ( ! empty( $webinar->delayed_blacklisted_dates ) ) {
			$blacklist = array_map( 'trim', explode( ',', $webinar->delayed_blacklisted_dates ) );
			$guard     = 0;
			while ( in_array( $dt->format( 'Y-m-d' ), $blacklist, true ) ) {
				$dt = $dt->modify( '+1 day' );
				if ( ++$guard > 365 ) {
					break;
				}
			}
		}

		return $dt;
	}

	/**
	 * Authoritative evergreen slot at registration (fixed / delayed) in lead wall-clock TZ.
	 *
	 * @param object $webinar  Campaign data.
	 * @param string $lead_tz  Lead IANA timezone (normalized).
	 * @return DateTimeImmutable|null
	 */
	public static function evergreen_authoritative_slot_for_lead( $webinar, $lead_tz ) {
		if ( ! $webinar || ! is_object( $webinar ) ) {
			return null;
		}
		$schedule = isset( $webinar->lp_schedule_type ) ? (string) $webinar->lp_schedule_type : '';
		$lead_iana = self::normalize_tz( $lead_tz );

		if ( 'delayed' === $schedule ) {
			$wi_for_delayed = clone $webinar;
			if ( isset( $webinar->delayed_timezone_type ) && 'user_specific' === $webinar->delayed_timezone_type ) {
				$wi_for_delayed->delayed_timezone_type = 'fixed';
				$wi_for_delayed->auto_timezone_delayed  = $lead_iana;
			}
			$delayed_dt = self::make_delayed_date( $wi_for_delayed );
			$time_str   = self::normalize_time_string( isset( $webinar->auto_time_delayed ) ? $webinar->auto_time_delayed : '' );
			if ( '' === $time_str ) {
				return null;
			}
			$slot_tz = $lead_iana;
			if ( isset( $webinar->delayed_timezone_type ) && 'user_specific' !== $webinar->delayed_timezone_type && ! empty( $webinar->auto_timezone_delayed ) ) {
				$slot_tz = self::normalize_tz( $webinar->auto_timezone_delayed );
			}
			$date_part = $delayed_dt->setTimezone( self::make_dtz( $slot_tz ) )->format( 'Y-m-d' );
			$parsed    = self::parse_local( $date_part, $time_str, $slot_tz );
			return $parsed instanceof DateTimeImmutable ? $parsed : null;
		}

		if ( 'fixed' === $schedule ) {
			$fixed_dt = self::parse_fixed_evergreen_submit( $webinar );
			if ( ! $fixed_dt instanceof DateTimeImmutable ) {
				return null;
			}
			return $fixed_dt->setTimezone( self::make_dtz( $lead_iana ) );
		}

		return null;
	}

	// ─── Self-healing: ensure legacy fields from canonical GMT ────────────

	/**
	 * Repair empty legacy date/time fields from the canonical UTC timestamp.
	 *
	 * Called from WebinarignitionManager::webinarignition_get_webinar_data()
	 * after loading. If webinar_event_start_gmt exists but webinar_date or
	 * webinar_start_time are empty/inconsistent, recompute them from GMT +
	 * timezone and persist back to the campaign option.
	 *
	 * @param object $webinar Campaign data object (by reference — mutated in place).
	 * @param int    $id      Campaign ID (for update_option).
	 * @return object The (possibly repaired) campaign object.
	 */
	public static function ensure_legacy_fields( $webinar, $id ) {
		if ( ! is_object( $webinar ) ) {
			return $webinar;
		}

		if ( isset( $webinar->webinar_date ) && 'AUTO' === $webinar->webinar_date ) {
			return $webinar;
		}

		if ( empty( $webinar->webinar_event_start_gmt ) ) {
			return $webinar;
		}

		$needs_repair = false;

		$date_empty = empty( $webinar->webinar_date )
			|| ! self::wi_event_schedule_legacy_date_has_full_year_token( $webinar->webinar_date );
		$time_empty = empty( $webinar->webinar_start_time );

		if ( ! $date_empty && ! $time_empty ) {
			return $webinar;
		}

		try {
			$dt_utc = new DateTimeImmutable( $webinar->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) );
			if ( ! self::wi_event_schedule_is_sane_live_instant( $dt_utc ) ) {
				return $webinar;
			}
		} catch ( Exception $e ) {
			return $webinar;
		}

		$iana     = self::normalize_tz( isset( $webinar->webinar_timezone ) ? $webinar->webinar_timezone : '' );
		$dtz      = self::make_dtz( $iana );
		$dt_local = $dt_utc->setTimezone( $dtz );

		if ( $date_empty ) {
			$webinar->webinar_date = $dt_local->format( 'm-d-Y' );
			$needs_repair = true;
		}

		if ( $time_empty ) {
			$webinar->webinar_start_time = $dt_local->format( 'H:i' );
			$needs_repair = true;
		}

		if ( $needs_repair && $id ) {
			update_option( 'webinarignition_campaign_' . $id, $webinar );
		}

		return $webinar;
	}

	/**
	 * Return the current date-time formatted in a given timezone.
	 *
	 * Used by the admin "Reference time" display so the host sees the live
	 * local time in the event timezone, formatted with the webinar's own
	 * date + time format (hours and minutes, no seconds).
	 *
	 * @param string $tz_string   IANA timezone identifier (e.g. "America/Panama").
	 * @param string $date_format PHP date format; empty = WP default.
	 * @param string $time_format PHP time format; empty = WP default.
	 * @return string e.g. "11.5.2026, 5:37 Uhr" or "May 11, 2026, 5:37 AM".
	 */
	public static function format_current_time_in_tz( $tz_string = '', $date_format = '', $time_format = '' ) {
		$tz = self::make_dtz( $tz_string );

		if ( empty( $date_format ) ) {
			$date_format = get_option( 'date_format', 'F j, Y' );
		}
		if ( empty( $time_format ) ) {
			$time_format = get_option( 'time_format', 'H:i' );
		}

		$now  = time();
		$date = self::format_for_display( $now, $date_format, $tz );
		$time = self::format_for_display( $now, $time_format, $tz );

		return $date . ', ' . $time;
	}

}

if ( ! function_exists( 'wi_event_display_is_preview' ) ) {
	function wi_event_display_is_preview() {
		return class_exists( 'WiEventSchedule' ) && WiEventSchedule::is_preview_display_context();
	}
}
