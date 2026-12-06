<?php
/**
 * Static live channel: the data a cached participant page needs, as files, not as PHP.
 *
 * Why this file exists (measured 2026-12-05 on wp2leads.com, campaign 27):
 *
 * - The registration and grid pages were served from the page cache with the date, the time,
 *   the timezone and the countdown of the moment they were WRITTEN. The response said
 *   `Date: 21:10:18`, the countdown inside said `21:03:16`: 442 seconds behind, and that gap
 *   only grows with the cache TTL. A moved webinar never reached a visitor at all.
 * - The existing repair paths cost one WordPress start per visitor: `webinarignition_get_wig_dates`
 *   for the grid and `webinarignition_get_tz_time_date` for the registration page. At 1,000
 *   visitors that is 1,000 boots for data that changed once.
 *
 * What is built here:
 *
 * 1. One immutable JSON per campaign, written on save: `uploads/wi-live/<token>/<id>-<hash>.json`.
 *    It carries the start and end instant, the late cutoff, the replay window, the state timeline,
 *    the guest CTA per state, and the date and time already formatted for every UTC offset a
 *    visitor can sit on (15-minute steps, -12:00 to +14:00). No `now` is stored: the server time
 *    comes from the `Date` header of the manifest response, so a file can never be "old".
 * 2. A small manifest `manifest.json` with the current hash per campaign. It is fetched with a
 *    unique query string, so no CDN and no page cache can answer it with an old copy.
 * 3. A REST fallback under the same token for hosts that refuse to serve files from uploads.
 *    It answers the same bytes with `no-cache` (manifest) or `immutable` (data).
 * 4. A random token in the path. Nothing is enumerable, and no participant data is written:
 *    the guest CTA carries the public registration URL, never a lead hash.
 *
 * The page itself never asks PHP again: the browser reads two static files. That is the whole
 * point, and it is why the write happens on save (through `wi_fresh_bumped`, the one hook every
 * campaign write already fires) and never on a page view.
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// ─────────────────────────────────────────────────────────────────────────────
// 1. Token, directory, URL
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_token' ) ) {
	/**
	 * The random path segment that makes the channel unguessable.
	 *
	 * Created once and kept. A missing token is created lazily, so an existing site needs no
	 * activation step; a site that never renders a WI page never writes one.
	 *
	 * @return string 32 lowercase hex characters, or '' when it cannot be stored.
	 */
	function wi_live_channel_token() {
		static $memo = null;
		if ( is_string( $memo ) ) {
			return $memo;
		}
		$token = (string) get_option( 'wi_live_channel_token', '' );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			// 128 random bits. Not md5(microtime): the path is the only thing protecting the
			// files, so it has to be unguessable, not merely unusual.
			$token = function_exists( 'random_bytes' )
				? bin2hex( random_bytes( 16 ) )
				: substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 32 );
			// add_option(), never update_option(): a second request that races this one must not
			// overwrite a token a page already printed.
			add_option( 'wi_live_channel_token', $token, '', false );
			$token = (string) get_option( 'wi_live_channel_token', $token );
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
				$memo = '';
				return $memo;
			}
		}
		$memo = $token;
		return $memo;
	}
}

if ( ! function_exists( 'wi_live_channel_paths' ) ) {
	/**
	 * Directory and URL of the channel, both ending without a slash.
	 *
	 * @return array{dir:string,url:string}|null Null when uploads is not writable/readable.
	 */
	function wi_live_channel_paths() {
		static $memo = null;
		if ( is_array( $memo ) || false === $memo ) {
			return is_array( $memo ) ? $memo : null;
		}
		$token = wi_live_channel_token();
		if ( '' === $token ) {
			$memo = false;
			return null;
		}
		$uploads = wp_upload_dir( null, false );
		if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			$memo = false;
			return null;
		}
		$memo = array(
			'dir' => untrailingslashit( $uploads['basedir'] ) . '/wi-live/' . $token,
			'url' => untrailingslashit( $uploads['baseurl'] ) . '/wi-live/' . $token,
		);
		return $memo;
	}
}

if ( ! function_exists( 'wi_live_channel_ensure_dir' ) ) {
	/**
	 * Make the channel directory exist, with an index.html so no host lists it.
	 *
	 * @return string Directory path, '' on failure.
	 */
	function wi_live_channel_ensure_dir() {
		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return '';
		}
		$dir = $paths['dir'];
		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return '';
			}
		}
		$index = $dir . '/index.html';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return is_writable( $dir ) ? $dir : '';
	}
}

if ( ! function_exists( 'wi_live_channel_rest_url' ) ) {
	/**
	 * REST fallback base, without trailing slash.
	 *
	 * @return string
	 */
	function wi_live_channel_rest_url() {
		$token = wi_live_channel_token();
		if ( '' === $token ) {
			return '';
		}
		return untrailingslashit( rest_url( 'wi/v1/live/' . $token ) );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 2. The payload
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_offsets' ) ) {
	/**
	 * The UTC offsets the payload carries, in minutes east of UTC.
	 *
	 * 15-minute steps cover every real zone (Nepal +05:45, Chatham +12:45, Eucla +08:45).
	 * -12:00 to +14:00 is the complete range of civil time in use.
	 *
	 * @return int[]
	 */
	function wi_live_channel_offsets() {
		$out = array();
		for ( $min = -720; $min <= 840; $min += 15 ) {
			$out[] = $min;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_live_channel_offset_zone' ) ) {
	/**
	 * A DateTimeZone for a fixed offset, e.g. +02:00, -05:30, +00:00.
	 *
	 * @param int $minutes East of UTC.
	 * @return DateTimeZone
	 */
	function wi_live_channel_offset_zone( $minutes ) {
		$minutes = (int) $minutes;
		$sign    = $minutes < 0 ? '-' : '+';
		$abs     = abs( $minutes );
		$name    = sprintf( '%s%02d:%02d', $sign, intdiv( $abs, 60 ), $abs % 60 );
		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}
}

if ( ! function_exists( 'wi_live_channel_campaign' ) ) {
	/**
	 * Read a campaign row the same way the render paths do, without a locale switch.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return object|null
	 */
	function wi_live_channel_campaign( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return null;
		}
		if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $data ) ) {
				return $data;
			}
		}
		$data = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_array( $data ) ) {
			$data = json_decode( (string) wp_json_encode( $data ), false );
		}
		return is_object( $data ) ? $data : null;
	}
}

if ( ! function_exists( 'wi_live_channel_register_url' ) ) {
	/**
	 * Public registration URL for a campaign, or '' when there is none.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return string
	 */
	function wi_live_channel_register_url( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}
		if ( function_exists( 'wi_participant_grid_register_url' ) ) {
			$url = (string) wi_participant_grid_register_url( $webinar_data );
			if ( '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'wi_url_registration' ) ) {
			$url = (string) wi_url_registration( $webinar_data );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return ! empty( $webinar_data->webinar_permalink ) ? (string) $webinar_data->webinar_permalink : '';
	}
}

if ( ! function_exists( 'wi_live_channel_state_timeline' ) ) {
	/**
	 * The campaign's states as moments, never as "now".
	 *
	 * Mirrors wi_campaign_state() exactly, but replaces its `time()` with a list of transition
	 * instants, so a browser can pick the right state from a file that never changes:
	 *
	 * - the host switch is the base (countdown, live, replay, closed);
	 * - "too late" only replaces "countdown", and only after the late cutoff;
	 * - a replay without a video, or after its closing date, is "closed".
	 *
	 * @param object $webinar_data Campaign row.
	 * @param int    $cutoff       Late cutoff, 0 for none.
	 * @param int    $replay_end   Replay close, 0 for none.
	 * @return array<int,array{at:int,state:string}>
	 */
	function wi_live_channel_state_timeline( $webinar_data, $cutoff, $replay_end ) {
		$switch = isset( $webinar_data->webinar_switch ) ? trim( (string) $webinar_data->webinar_switch ) : '';
		$base   = in_array( $switch, array( 'live', 'replay', 'closed', 'countdown' ), true ) ? $switch : 'countdown';

		if ( 'replay' === $base ) {
			$has_replay = function_exists( 'wi_campaign_has_replay' ) ? (bool) wi_campaign_has_replay( $webinar_data ) : true;
			if ( ! $has_replay ) {
				$base = 'closed';
			}
		}

		$states = array( array( 'at' => 0, 'state' => $base ) );

		if ( 'countdown' === $base && (int) $cutoff > 0 ) {
			$states[] = array( 'at' => (int) $cutoff, 'state' => 'too_late' );
		}
		if ( 'replay' === $base && (int) $replay_end > 0 ) {
			$states[] = array( 'at' => (int) $replay_end, 'state' => 'closed' );
		}

		return $states;
	}
}

if ( ! function_exists( 'wi_live_channel_guest_cta' ) ) {
	/**
	 * The guest button per state, as the grid card prints it.
	 *
	 * Registered participants are never in this file: their page carries `?lid` and is
	 * `private, no-store`, so it is rendered fresh every time and needs no patching.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return array<string,array{label:string,url:string,variant:string}>
	 */
	function wi_live_channel_guest_cta( $webinar_data ) {
		$url = wi_live_channel_register_url( $webinar_data );

		$register = array(
			'label'   => __( 'Register', 'webinar-ignition' ),
			'url'     => $url,
			'variant' => '',
		);
		$live     = array(
			'label'   => _x( 'Join now', 'grid card button, webinar is live', 'webinar-ignition' ),
			'url'     => $url,
			'variant' => 'live',
		);
		$replay   = array(
			'label'   => _x( 'Watch replay', 'grid card button, webinar replay is online', 'webinar-ignition' ),
			'url'     => $url,
			'variant' => 'replay',
		);
		$closed   = array(
			'label'   => '',
			'url'     => '',
			'variant' => 'closed',
		);

		return array(
			'countdown' => $register,
			'evergreen' => $register,
			'live'      => $live,
			'replay'    => $replay,
			'too_late'  => $closed,
			'closed'    => $closed,
		);
	}
}

if ( ! function_exists( 'wi_live_channel_switch_locale' ) ) {
	/**
	 * Put the campaign's participant language in place. Returns true when it was switched.
	 *
	 * The button texts and the date rows belong to the campaign, not to the site: a German
	 * campaign on an English site must not carry "Register" in its file. Called from the hash
	 * and from the payload, so both always see the same words, otherwise the hash of the file
	 * would differ from the hash a page was rendered with.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return bool True when the caller must restore.
	 */
	function wi_live_channel_switch_locale( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->webinar_lang ) || ! function_exists( 'switch_to_locale' ) ) {
			return false;
		}
		$locale = class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_resolve_participant_locale' ) )
			? (string) WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang )
			: (string) $webinar_data->webinar_lang;
		if ( '' === $locale ) {
			return false;
		}
		if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_load_participant_textdomain' ) ) ) {
			WebinarignitionManager::webinarignition_load_participant_textdomain( $locale );
		}
		if ( get_locale() === $locale ) {
			return false;
		}
		return (bool) switch_to_locale( $locale );
	}
}

if ( ! function_exists( 'wi_live_channel_core' ) ) {
	/**
	 * Everything about a campaign that a cached page may need to correct, without the offset map.
	 *
	 * Pure: no `time()`, no locale side effect that is not restored, no write. The hash of this
	 * array is the version a page was rendered with.
	 *
	 * @param object $webinar_data Campaign row.
	 * @return array
	 */
	function wi_live_channel_core( $webinar_data ) {
		$id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		if ( $id < 1 ) {
			return array();
		}

		$is_auto = function_exists( 'webinarignition_is_auto' ) ? (bool) webinarignition_is_auto( $webinar_data ) : ( 'AUTO' === (string) ( $webinar_data->webinar_date ?? '' ) );

		$start = 0;
		if ( class_exists( 'WiEventSchedule' ) ) {
			if ( $is_auto ) {
				$fixed = WiEventSchedule::parse_fixed_evergreen_submit( $webinar_data );
				if ( $fixed instanceof DateTimeImmutable ) {
					$start = (int) $fixed->getTimestamp();
				}
			} else {
				$dt = WiEventSchedule::from_campaign_live( $webinar_data );
				if ( $dt instanceof DateTimeImmutable ) {
					$start = (int) $dt->getTimestamp();
				}
			}
		}

		$duration = 60;
		if ( function_exists( 'wi_participant_campaign_duration_minutes' ) ) {
			$duration = max( 1, (int) wi_participant_campaign_duration_minutes( $webinar_data ) );
		} elseif ( ! empty( $webinar_data->webinar_start_duration ) ) {
			$duration = max( 1, (int) $webinar_data->webinar_start_duration );
		}

		$cutoff     = ( ! $is_auto && function_exists( 'wi_campaign_late_cutoff' ) ) ? (int) wi_campaign_late_cutoff( $webinar_data, null ) : 0;
		$replay_end = ( ! $is_auto && function_exists( 'wi_campaign_replay_window_end' ) ) ? (int) wi_campaign_replay_window_end( $webinar_data ) : 0;

		$locale = 'en_US';
		if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_resolve_participant_locale' ) ) && ! empty( $webinar_data->webinar_lang ) ) {
			$locale = (string) WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang );
		} elseif ( ! empty( $webinar_data->webinar_lang ) ) {
			$locale = (string) $webinar_data->webinar_lang;
		}

		$date_format = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' ) : (string) get_option( 'date_format', 'F j, Y' );
		$time_format = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'time' ) : (string) get_option( 'time_format', 'H:i' );

		$duration_text = '';
		if ( function_exists( 'webinarignition_format_participant_duration_display' ) ) {
			$duration_text = (string) webinarignition_format_participant_duration_display( $duration );
		}

		$timezone = class_exists( 'WiEventSchedule' )
			? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' )
			: (string) ( $webinar_data->webinar_timezone ?? 'UTC' );

		// The button texts are participant text: they belong to the campaign's language, not to
		// the site's. Switched here so the hash and the payload always agree.
		$switched = wi_live_channel_switch_locale( $webinar_data );
		try {
			return array(
				'v'          => 1,
				'id'         => $id,
				'kind'       => $is_auto ? 'evergreen' : 'live',
				'status'     => isset( $webinar_data->webinar_status ) ? (string) $webinar_data->webinar_status : '',
				'start'      => $start,
				'end'        => $start > 0 ? $start + ( $duration * MINUTE_IN_SECONDS ) : 0,
				'duration'   => $duration,
				'duration_text' => $duration_text,
				'cutoff'     => $cutoff,
				'replay_end' => $replay_end,
				'tz'         => $timezone,
				'locale'     => $locale,
				'date_format' => (string) $date_format,
				'time_format' => (string) $time_format,
				'states'     => $is_auto ? array( array( 'at' => 0, 'state' => 'evergreen' ) ) : wi_live_channel_state_timeline( $webinar_data, $cutoff, $replay_end ),
				'cta'        => array( 'guest' => wi_live_channel_guest_cta( $webinar_data ) ),
			);
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}
}

if ( ! function_exists( 'wi_live_channel_hash' ) ) {
	/**
	 * Short version stamp of a campaign's visible schedule.
	 *
	 * Twelve hex characters: long enough that a collision is not a practical worry, short enough
	 * for a filename. It changes on every field a participant can see.
	 *
	 * @param int|object $campaign Campaign id or row.
	 * @return string '' when the campaign cannot be read.
	 */
	function wi_live_channel_hash( $campaign ) {
		static $memo = array();
		$campaign_id = is_object( $campaign ) ? ( isset( $campaign->id ) ? absint( $campaign->id ) : 0 ) : absint( $campaign );
		if ( $campaign_id < 1 ) {
			return '';
		}
		$data = is_object( $campaign ) ? $campaign : wi_live_channel_campaign( $campaign_id );
		if ( ! is_object( $data ) ) {
			return '';
		}
		$core = wi_live_channel_core( $data );
		if ( empty( $core ) ) {
			return '';
		}

		// Only deterministic facts go into the hash: the schedule, the state timeline and the
		// button targets. Never a translated string: a CLI run and a web request load the
		// participant textdomain differently, so "60 Min." and "60 min" produced two hashes for
		// the same webinar (measured 2026-12-05 on the test site), and a page could then never
		// match its own file.
		$signature = array();
		foreach ( array( 'v', 'id', 'kind', 'status', 'start', 'end', 'duration', 'cutoff', 'replay_end', 'tz', 'locale', 'date_format', 'time_format', 'states' ) as $field ) {
			$signature[ $field ] = isset( $core[ $field ] ) ? $core[ $field ] : null;
		}
		$signature['cta'] = array();
		if ( ! empty( $core['cta']['guest'] ) && is_array( $core['cta']['guest'] ) ) {
			foreach ( $core['cta']['guest'] as $state_key => $button ) {
				$signature['cta'][ $state_key ] = isset( $button['url'] ) ? (string) $button['url'] : '';
			}
		}

		$json = (string) wp_json_encode( $signature );
		$key  = md5( $json );
		if ( isset( $memo[ $campaign_id ] ) && $memo[ $campaign_id ][0] === $key ) {
			return $memo[ $campaign_id ][1];
		}
		$hash = substr( sha1( $json ), 0, 12 );
		$memo[ $campaign_id ] = array( $key, $hash );
		return $hash;
	}
}

if ( ! function_exists( 'wi_live_channel_dates' ) ) {
	/**
	 * Date and time for every UTC offset at the event instant, in the campaign's own language.
	 *
	 * Pre-formatted strings, not patterns: a browser would need `Intl` and the locale data to
	 * produce "Do., 10. Dezember 2026", and `Intl` timezone data is exactly what old browsers
	 * lack. Here PHP does it once, at save time, and the browser only picks a row.
	 *
	 * @param array $core Result of wi_live_channel_core().
	 * @return array<string,array{d:string,t:string}>
	 */
	function wi_live_channel_dates( $core ) {
		$start = isset( $core['start'] ) ? (int) $core['start'] : 0;
		if ( $start < 1 || 'live' !== ( $core['kind'] ?? '' ) ) {
			return array();
		}
		$date_format = (string) ( $core['date_format'] ?? get_option( 'date_format', 'F j, Y' ) );
		$time_format = (string) ( $core['time_format'] ?? get_option( 'time_format', 'H:i' ) );
		$webinar     = wi_live_channel_campaign( (int) $core['id'] );

		$build = function () use ( $start, $date_format, $time_format ) {
			$out = array();
			foreach ( wi_live_channel_offsets() as $minutes ) {
				$zone = wi_live_channel_offset_zone( $minutes );
				$out[ (string) $minutes ] = array(
					'd' => (string) wp_date( $date_format, $start, $zone ),
					't' => (string) wp_date( $time_format, $start, $zone ),
				);
			}
			return $out;
		};

		// The month and weekday names come from the campaign's language, so the locale has to be
		// active while the 105 rows are formatted. Switched here, restored in finally: the caller
		// is a save request that keeps running afterwards.
		$switched = false;
		if ( is_object( $webinar ) && ! empty( $webinar->webinar_lang ) && function_exists( 'switch_to_locale' ) ) {
			$locale = class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_resolve_participant_locale' ) )
				? (string) WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar->webinar_lang )
				: (string) $webinar->webinar_lang;
			if ( '' !== $locale && get_locale() !== $locale ) {
				$switched = (bool) switch_to_locale( $locale );
			}
			if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_load_participant_textdomain' ) ) ) {
				WebinarignitionManager::webinarignition_load_participant_textdomain( $locale );
			}
		}
		try {
			return $build();
		} finally {
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}
}

if ( ! function_exists( 'wi_live_channel_payload' ) ) {
	/**
	 * The complete file body for one campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array Empty when the campaign cannot be read.
	 */
	function wi_live_channel_payload( $campaign_id ) {
		$data = wi_live_channel_campaign( $campaign_id );
		if ( ! is_object( $data ) ) {
			return array();
		}
		$core = wi_live_channel_core( $data );
		if ( empty( $core ) ) {
			return array();
		}
		$core['hash'] = wi_live_channel_hash( $data );
		$core['dt']   = wi_live_channel_dates( $core );
		$core['built'] = time();
		return $core;
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 3. Writing (save time only)
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_write_file' ) ) {
	/**
	 * Write one file atomically: unique temp file in the same directory, then rename.
	 *
	 * A rename inside one filesystem is atomic, so a reader sees either the old file or the new
	 * one, never half of either. `chmod` before the rename so the web server can read it.
	 *
	 * @param string $path Absolute path.
	 * @param string $body File contents.
	 * @return bool
	 */
	function wi_live_channel_write_file( $path, $body ) {
		$tmp = $path . '.tmp' . wp_generate_password( 8, false, false );
		$ok  = @file_put_contents( $tmp, $body, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === $ok ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false;
		}
		@chmod( $tmp, 0644 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_live_channel_read_manifest' ) ) {
	/**
	 * The manifest as stored, or an empty skeleton.
	 *
	 * @param string $dir Channel directory.
	 * @return array
	 */
	function wi_live_channel_read_manifest( $dir ) {
		$empty = array( 'v' => 1, 'built' => 0, 'campaigns' => array(), 'grids' => array() );
		$path  = $dir . '/manifest.json';
		if ( ! is_readable( $path ) ) {
			return $empty;
		}
		$raw = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			return $empty;
		}
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || ! isset( $data['campaigns'] ) || ! is_array( $data['campaigns'] ) ) {
			return $empty;
		}
		// Manifests written before the grid fragment existed carry no `grids` key.
		if ( ! isset( $data['grids'] ) || ! is_array( $data['grids'] ) ) {
			$data['grids'] = array();
		}
		return $data;
	}
}

if ( ! function_exists( 'wi_live_channel_write' ) ) {
	/**
	 * Write the data file and refresh the manifest entry for one campaign.
	 *
	 * Called on every campaign write, never on a page view. Old data files of the same campaign
	 * are removed afterwards: a browser that still asks for an old hash gets a 404, then reads
	 * the manifest, which names the current file. That is the intended path, not a fault.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string The hash that is now current, '' on failure.
	 */
	function wi_live_channel_write( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return '';
		}
		// The manager caches the campaign object per request, and this hook runs inside
		// update_option(): without the flush, the file is written from the state BEFORE the save.
		// Measured 2026-12-05 on the test site: a moved date produced the old hash in the file.
		if ( class_exists( 'WebinarignitionManager' ) && is_callable( array( 'WebinarignitionManager', 'webinarignition_flush_webinar_data_cache' ) ) ) {
			WebinarignitionManager::webinarignition_flush_webinar_data_cache( 'webinarignition_campaign_' . $campaign_id );
		}
		$data = wi_live_channel_campaign( $campaign_id );
		if ( ! is_object( $data ) ) {
			return '';
		}
		// Drafts and private campaigns are not published, so they get no public file at all.
		// A campaign without the field is an old row, not a draft: it keeps its file. Both
		// spellings are accepted, because rows written by older flows say "publish" while the
		// current code writes "published", and neither is a draft.
		$status = isset( $data->webinar_status ) ? strtolower( trim( (string) $data->webinar_status ) ) : '';
		if ( '' !== $status && ! in_array( $status, array( 'publish', 'published' ), true ) ) {
			wi_live_channel_delete( $campaign_id );
			return '';
		}
		$dir = wi_live_channel_ensure_dir();
		if ( '' === $dir ) {
			return '';
		}

		$payload = wi_live_channel_payload( $campaign_id );
		if ( empty( $payload ) || empty( $payload['hash'] ) ) {
			return '';
		}
		$hash = (string) $payload['hash'];
		$file = $campaign_id . '-' . $hash . '.json';

		$lock = @fopen( $dir . '/.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $lock ) {
			@flock( $lock, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		// The data file is immutable and named by its own hash. If it is already there, the
		// payload is the same payload: write the manifest entry only. An import that saves the
		// same campaign ten times therefore writes one file, not ten.
		$body = (string) wp_json_encode( $payload );
		if ( ! file_exists( $dir . '/' . $file ) ) {
			if ( ! wi_live_channel_write_file( $dir . '/' . $file, $body ) ) {
				if ( $lock ) {
					@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
				return '';
			}
		}

		$manifest = wi_live_channel_read_manifest( $dir );
		$manifest['v']                        = 1;
		$manifest['campaigns'][ (string) $campaign_id ] = array(
			'h' => $hash,
			'f' => $file,
		);
		wi_live_channel_manifest_save( $dir, $manifest );

		// Remove this campaign's older files, never another campaign's. A browser that read
		// the manifest a moment ago may still ask for the previous file, so it lives a few
		// minutes longer; the daily cleanup removes it afterwards.
		$stale = glob( $dir . '/' . $campaign_id . '-*.json' );
		if ( is_array( $stale ) ) {
			foreach ( $stale as $old ) {
				if ( basename( $old ) === $file ) {
					continue;
				}
				if ( time() - (int) @filemtime( $old ) < 10 * MINUTE_IN_SECONDS ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		if ( $lock ) {
			@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		/**
		 * Fires after a campaign's live data file was written.
		 *
		 * @param int    $campaign_id Campaign id.
		 * @param string $hash        Current hash.
		 */
		do_action( 'wi_live_channel_written', $campaign_id, $hash );

		return $hash;
	}
}

if ( ! function_exists( 'wi_live_channel_delete' ) ) {
	/**
	 * Remove a campaign's files and its manifest entry.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return void
	 */
	function wi_live_channel_delete( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$paths       = wi_live_channel_paths();
		if ( $campaign_id < 1 || ! is_array( $paths ) || ! is_dir( $paths['dir'] ) ) {
			return;
		}
		$dir  = $paths['dir'];
		$lock = @fopen( $dir . '/.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $lock ) {
			@flock( $lock, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$files = glob( $dir . '/' . $campaign_id . '-*.json' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		$manifest = wi_live_channel_read_manifest( $dir );
		if ( isset( $manifest['campaigns'][ (string) $campaign_id ] ) ) {
			unset( $manifest['campaigns'][ (string) $campaign_id ] );
			wi_live_channel_manifest_save( $dir, $manifest );
		}

		if ( $lock ) {
			@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 3b. The grid fragment: cards added or removed after the page was cached
//
// The data file patches a card that is already on the page. It cannot add a card that did
// not exist when the page was cached, and it cannot remove one whose campaign was deleted.
// This fragment is the card stack as the guest sees it, written on save, compared in the
// browser by its id list and swapped only when that list differs.
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_manifest_save' ) ) {
	/**
	 * Write the manifest, with a fresh build stamp.
	 *
	 * @param string $dir      Channel directory.
	 * @param array  $manifest Manifest data.
	 * @return bool
	 */
	function wi_live_channel_manifest_save( $dir, $manifest ) {
		$manifest['built'] = time();
		return wi_live_channel_write_file( $dir . '/manifest.json', (string) wp_json_encode( $manifest ) );
	}
}

if ( ! function_exists( 'wi_live_channel_grid_pages' ) ) {
	/**
	 * Pages that show a webinar grid.
	 *
	 * @return int[]
	 */
	function wi_live_channel_grid_pages() {
		if ( ! function_exists( 'wi_grid_shortcode_page_ids' ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', (array) wi_grid_shortcode_page_ids() ) ) ) );
	}
}

if ( ! function_exists( 'wi_live_channel_grid_atts_for_post' ) ) {
	/**
	 * Every `[wi_grid ...]` on a page, as shortcode attributes, in render order.
	 *
	 * The shortcode text is read from the post content and from the builder fields, because
	 * Elementor, Oxygen, Bricks and Beaver keep the page in meta. Builder data stores the
	 * shortcode inside JSON, where its quotes are escaped, so the backslashes are removed
	 * before the attributes are parsed.
	 *
	 * @param int $post_id Page id.
	 * @return array<int,array<string,mixed>>
	 */
	function wi_live_channel_grid_atts_for_post( $post_id ) {
		$post = get_post( absint( $post_id ) );
		if ( ! is_object( $post ) ) {
			return array();
		}
		$texts = array( (string) $post->post_content );
		if ( function_exists( 'wi_grid_shortcode_meta_keys' ) ) {
			foreach ( wi_grid_shortcode_meta_keys() as $key ) {
				$value = get_post_meta( $post->ID, $key, true );
				if ( is_string( $value ) && '' !== $value ) {
					$texts[] = $value;
				} elseif ( is_array( $value ) ) {
					$texts[] = (string) wp_json_encode( $value );
				}
			}
		}

		$list = array();
		foreach ( $texts as $text ) {
			if ( '' === $text || false === strpos( $text, 'wi_grid' ) ) {
				continue;
			}
			$text = str_replace( array( '\\"', '\\/' ), array( '"', '/' ), $text );
			if ( ! preg_match_all( '/\[wi_grid\b([^\]]*)\]/i', $text, $matches ) ) {
				continue;
			}
			foreach ( $matches[1] as $raw ) {
				$atts   = shortcode_parse_atts( trim( (string) $raw ) );
				$list[] = is_array( $atts ) ? $atts : array();
			}
		}

		// The plugin's own overview page is rendered by a page template, not by a shortcode
		// (vendor/webinarignitiongrid/wi-grid-page-template.php). It shows every campaign.
		if ( empty( $list ) && (int) get_option( 'wi_grid_page_id', 0 ) === (int) $post->ID ) {
			$list[] = array();
		}

		return $list;
	}
}

if ( ! function_exists( 'wi_live_channel_grid_build' ) ) {
	/**
	 * The guest card stack of every grid on a page.
	 *
	 * Rendered as a guest on purpose. A save request runs as the host, and the participant
	 * cookie would otherwise mark cards as "You're Registered!" and put ended campaigns back
	 * in as dimmed previews, which is exactly what a visitor must not get.
	 *
	 * @param int $post_id Page id.
	 * @return array<int,array{instance:int,cards:array,empty:string}>
	 */
	function wi_live_channel_grid_build( $post_id ) {
		if ( ! class_exists( 'WI_GRID' ) || ! method_exists( 'WI_GRID', 'wi_grid_card_list' ) ) {
			return array();
		}
		$atts_list = wi_live_channel_grid_atts_for_post( $post_id );
		if ( empty( $atts_list ) ) {
			return array();
		}

		$empty_text = function_exists( 'wi_campaign_text_no_dates' )
			? (string) wi_campaign_text_no_dates()
			: __( 'No dates are online right now.', 'webinar-ignition' );

		$previous_user = get_current_user_id();
		$filter_added  = false;
		if ( $previous_user ) {
			wp_set_current_user( 0 );
		}
		if ( ! has_filter( 'webinarignition_grid_participant_identity', '__return_null' ) ) {
			add_filter( 'webinarignition_grid_participant_identity', '__return_null', 99 );
			$filter_added = true;
		}

		$grids = array();
		try {
			$index = 0;
			foreach ( $atts_list as $atts ) {
				$index++;
				$grids[] = array(
					'instance' => $index,
					'cards'    => WI_GRID::wi_grid_card_list( $atts ),
					'empty'    => $empty_text,
				);
			}
		} finally {
			if ( $filter_added ) {
				remove_filter( 'webinarignition_grid_participant_identity', '__return_null', 99 );
			}
			if ( $previous_user ) {
				wp_set_current_user( $previous_user );
			}
		}

		return $grids;
	}
}

if ( ! function_exists( 'wi_live_channel_write_grid' ) ) {
	/**
	 * Write one page's card fragment and its manifest entry.
	 *
	 * The manifest carries the card id list per instance, so the browser can answer the
	 * normal case (nothing changed) from the manifest alone and never download the markup.
	 *
	 * @param int $post_id Page id.
	 * @return string Current hash, '' when the page has no grid or cannot be read.
	 */
	function wi_live_channel_write_grid( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return '';
		}
		$post = get_post( $post_id );
		$is_page = is_object( $post ) && 'page' === $post->post_type
			&& in_array( (string) $post->post_status, array( 'publish', 'private' ), true );
		if ( ! $is_page ) {
			wi_live_channel_delete_grid( $post_id );
			return '';
		}
		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return '';
		}
		$dir = wi_live_channel_ensure_dir();
		if ( '' === $dir ) {
			return '';
		}

		$grids = wi_live_channel_grid_build( $post_id );
		if ( empty( $grids ) ) {
			wi_live_channel_delete_grid( $post_id );
			return '';
		}

		$signature = (string) wp_json_encode( $grids );
		if ( '' === $signature ) {
			return '';
		}
		$hash = substr( sha1( $signature ), 0, 12 );
		$file = 'grid-' . $post_id . '-' . $hash . '.json';
		$body = (string) wp_json_encode(
			array(
				'v'     => 1,
				'page'  => $post_id,
				'hash'  => $hash,
				'grids' => $grids,
				'built' => time(),
			)
		);

		$ids = array();
		foreach ( $grids as $grid ) {
			$row = array();
			foreach ( (array) $grid['cards'] as $card ) {
				$row[] = (int) $card['id'];
			}
			$ids[] = $row;
		}

		$lock = @fopen( $dir . '/.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $lock ) {
			@flock( $lock, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		if ( ! file_exists( $dir . '/' . $file ) && ! wi_live_channel_write_file( $dir . '/' . $file, $body ) ) {
			if ( $lock ) {
				@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			return '';
		}

		$manifest = wi_live_channel_read_manifest( $dir );
		$manifest['grids'][ (string) $post_id ] = array(
			'h' => $hash,
			'f' => $file,
			'c' => $ids,
		);
		wi_live_channel_manifest_save( $dir, $manifest );

		$stale = glob( $dir . '/grid-' . $post_id . '-*.json' );
		if ( is_array( $stale ) ) {
			foreach ( $stale as $old ) {
				if ( basename( $old ) === $file ) {
					continue;
				}
				// Same grace as the campaign files: a reader may still hold the previous
				// manifest, and the daily cleanup removes the file after that.
				if ( time() - (int) @filemtime( $old ) < 10 * MINUTE_IN_SECONDS ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					continue;
				}
				@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		if ( $lock ) {
			@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		/**
		 * Fires after a grid page's card fragment was written.
		 *
		 * @param int    $post_id Page id.
		 * @param string $hash    Current hash.
		 */
		do_action( 'wi_live_channel_grid_written', $post_id, $hash );

		return $hash;
	}
}

if ( ! function_exists( 'wi_live_channel_delete_grid' ) ) {
	/**
	 * Remove a page's card fragment and its manifest entry.
	 *
	 * @param int $post_id Page id.
	 * @return void
	 */
	function wi_live_channel_delete_grid( $post_id ) {
		$post_id = absint( $post_id );
		$paths   = wi_live_channel_paths();
		if ( $post_id < 1 || ! is_array( $paths ) || ! is_dir( $paths['dir'] ) ) {
			return;
		}
		$dir  = $paths['dir'];
		$lock = @fopen( $dir . '/.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $lock ) {
			@flock( $lock, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$files = glob( $dir . '/grid-' . $post_id . '-*.json' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		$manifest = wi_live_channel_read_manifest( $dir );
		if ( isset( $manifest['grids'][ (string) $post_id ] ) ) {
			unset( $manifest['grids'][ (string) $post_id ] );
			wi_live_channel_manifest_save( $dir, $manifest );
		}

		if ( $lock ) {
			@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
	}
}

if ( ! function_exists( 'wi_live_channel_grid_ensure' ) ) {
	/**
	 * Write a page's fragment when it is missing, without waiting for the next save.
	 *
	 * A site that updates has no fragment. The first render of a grid page writes it, so the
	 * page that is cached afterwards already knows how to add and remove cards.
	 *
	 * @param int $post_id Page id.
	 * @return void
	 */
	function wi_live_channel_grid_ensure( $post_id ) {
		static $done = array();
		$post_id = absint( $post_id );
		if ( $post_id < 1 || isset( $done[ $post_id ] ) ) {
			return;
		}
		$done[ $post_id ] = true;

		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return;
		}
		$manifest = wi_live_channel_read_manifest( $paths['dir'] );
		if ( isset( $manifest['grids'][ (string) $post_id ] ) ) {
			return;
		}
		wi_live_channel_write_grid( $post_id );
	}
}

if ( ! function_exists( 'wi_live_channel_grid_dirty' ) ) {
	/**
	 * Pages whose fragment must be rewritten before the request ends.
	 *
	 * @return array<int,bool> By reference, so the shutdown hook sees what the save hook marked.
	 */
	function &wi_live_channel_grid_dirty() {
		static $dirty = array();
		return $dirty;
	}
}

if ( ! function_exists( 'wi_live_channel_write_dirty_grids' ) ) {
	/**
	 * Rewrite every marked page once, at the end of the request.
	 *
	 * A campaign import saves many campaigns in one request. Rendering the grid after each of
	 * them would cost one full card render per save; this costs one per page.
	 *
	 * @return void
	 */
	function wi_live_channel_write_dirty_grids() {
		$dirty = &wi_live_channel_grid_dirty();
		foreach ( array_keys( $dirty ) as $page_id ) {
			wi_live_channel_write_grid( (int) $page_id );
		}
		$dirty = array();
	}
}

if ( ! function_exists( 'wi_live_channel_on_campaign_saved' ) ) {
	/**
	 * A campaign changed: bring every grid page in step.
	 *
	 * The first save in a request writes immediately, so a single edit has no gap. Further
	 * saves in the same request only mark the pages, and shutdown writes them once.
	 *
	 * @return void
	 */
	function wi_live_channel_on_campaign_saved() {
		static $wrote = false;
		$pages = wi_live_channel_grid_pages();
		if ( empty( $pages ) ) {
			return;
		}
		if ( ! $wrote ) {
			$wrote = true;
			foreach ( $pages as $page_id ) {
				wi_live_channel_write_grid( $page_id );
			}
			return;
		}
		$dirty = &wi_live_channel_grid_dirty();
		foreach ( $pages as $page_id ) {
			$dirty[ $page_id ] = true;
		}
		if ( false === has_action( 'shutdown', 'wi_live_channel_write_dirty_grids' ) ) {
			add_action( 'shutdown', 'wi_live_channel_write_dirty_grids', 20 );
		}
	}
}

if ( ! function_exists( 'wi_live_channel_on_page_saved' ) ) {
	/**
	 * A page was saved: write its fragment, or drop it when the grid is gone.
	 *
	 * @param int     $post_id Page id.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	function wi_live_channel_on_page_saved( $post_id, $post = null ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! is_object( $post ) ) {
			$post = get_post( $post_id );
		}
		if ( ! is_object( $post ) || 'page' !== $post->post_type ) {
			return;
		}
		if ( ! in_array( (string) $post->post_status, array( 'publish', 'private' ), true ) ) {
			wi_live_channel_delete_grid( $post_id );
			return;
		}
		$has_grid = function_exists( 'wi_grid_index_page' ) ? wi_grid_index_page( $post_id, $post ) : false;
		if ( $has_grid ) {
			wi_live_channel_write_grid( $post_id );
			return;
		}
		wi_live_channel_delete_grid( $post_id );
	}
}
add_action( 'save_post', 'wi_live_channel_on_page_saved', 30, 2 );

if ( ! function_exists( 'wi_live_channel_on_page_deleted' ) ) {
	/**
	 * A deleted page leaves no fragment behind.
	 *
	 * @param int $post_id Page id.
	 * @return void
	 */
	function wi_live_channel_on_page_deleted( $post_id ) {
		wi_live_channel_delete_grid( $post_id );
	}
}
add_action( 'deleted_post', 'wi_live_channel_on_page_deleted', 30, 1 );


if ( ! function_exists( 'wi_live_channel_on_bumped' ) ) {
	/**
	 * A campaign changed: rewrite its file.
	 *
	 * `wi_fresh_bumped` is fired by wi_fresh_bump() after every confirmed campaign write
	 * (webinar_saved, save_post on a campaign page, updated_option on the campaign option).
	 * One hook, so no write path can forget the file.
	 *
	 * @param int      $campaign_id Campaign id.
	 * @param string[] $surfaces    Surfaces whose generation went up (unused).
	 * @param string   $reason      Short reason word (unused).
	 * @return void
	 */
	function wi_live_channel_on_bumped( $campaign_id, $surfaces = array(), $reason = '' ) {
		wi_live_channel_write( absint( $campaign_id ) );
		// A grid page shows this campaign as a card, so its card stack may have changed too.
		wi_live_channel_on_campaign_saved();
	}
}
add_action( 'wi_fresh_bumped', 'wi_live_channel_on_bumped', 10, 3 );

if ( ! function_exists( 'wi_live_channel_on_option_deleted' ) ) {
	/**
	 * A campaign option was deleted: its files go with it.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	function wi_live_channel_on_option_deleted( $option ) {
		if ( ! is_string( $option ) || ! preg_match( '/^webinarignition_campaign_(\d+)$/', $option, $m ) ) {
			return;
		}
		wi_live_channel_delete( (int) $m[1] );
		// Its card must leave the cached grid as well.
		wi_live_channel_on_campaign_saved();
	}
}
add_action( 'deleted_option', 'wi_live_channel_on_option_deleted', 20, 1 );

// ─────────────────────────────────────────────────────────────────────────────
// 5. Lifecycle: cleanup and uninstall
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_cleanup' ) ) {
	/**
	 * Remove what a save cannot remove: orphaned files, temp files, deleted campaigns.
	 *
	 * A campaign that is deleted through wp-cli, an importer or a direct option delete never
	 * fires our hook. Without this, its data file and its manifest entry stay forever, and a
	 * visitor could still read a campaign the host has removed.
	 *
	 * @return array{removed:int,kept:int}
	 */
	function wi_live_channel_cleanup() {
		$result = array( 'removed' => 0, 'kept' => 0 );
		$paths  = wi_live_channel_paths();
		if ( ! is_array( $paths ) || ! is_dir( $paths['dir'] ) ) {
			return $result;
		}
		$dir  = $paths['dir'];
		$lock = @fopen( $dir . '/.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged
		if ( $lock ) {
			@flock( $lock, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		$manifest = wi_live_channel_read_manifest( $dir );
		$changed  = false;

		// 1. Campaigns that are gone or no longer published.
		foreach ( array_keys( $manifest['campaigns'] ) as $id_key ) {
			$campaign = wi_live_channel_campaign( (int) $id_key );
			$status   = ( is_object( $campaign ) && isset( $campaign->webinar_status ) ) ? strtolower( trim( (string) $campaign->webinar_status ) ) : '';
			$public   = is_object( $campaign ) && ( '' === $status || in_array( $status, array( 'publish', 'published' ), true ) );
			if ( $public ) {
				$result['kept']++;
				continue;
			}
			$files = glob( $dir . '/' . absint( $id_key ) . '-*.json' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$result['removed']++;
				}
			}
			unset( $manifest['campaigns'][ (string) $id_key ] );
			$changed = true;
		}

		// 1b. Grid pages that are gone, unpublished, or no longer show a grid.
		foreach ( array_keys( $manifest['grids'] ) as $page_key ) {
			$page   = get_post( (int) $page_key );
			$public = is_object( $page ) && 'page' === $page->post_type
				&& in_array( (string) $page->post_status, array( 'publish', 'private' ), true );
			$has_grid = $public && function_exists( 'wi_grid_index_page' ) ? wi_grid_index_page( (int) $page_key, $page ) : $public;
			if ( $public && $has_grid ) {
				$result['kept']++;
				continue;
			}
			$files = glob( $dir . '/grid-' . absint( $page_key ) . '-*.json' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$result['removed']++;
				}
			}
			unset( $manifest['grids'][ (string) $page_key ] );
			$changed = true;
		}

		// 2. Files no manifest entry points at (a crash between the two writes).
		$files = glob( $dir . '/*.json' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				$name = basename( $file );
				if ( 'manifest.json' === $name ) {
					continue;
				}
				if ( preg_match( '/^grid-(\d+)-[a-f0-9]{12}\.json$/', $name, $mg ) ) {
					$entry = isset( $manifest['grids'][ $mg[1] ] ) ? $manifest['grids'][ $mg[1] ] : null;
					if ( ! $entry || ( $entry['f'] ?? '' ) !== $name ) {
						// A file written minutes ago may still be the one a reader holds in its
						// previous manifest. Only remove what is really old.
						if ( time() - (int) @filemtime( $file ) < HOUR_IN_SECONDS ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
							continue;
						}
						@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						$result['removed']++;
					}
					continue;
				}
				if ( ! preg_match( '/^(\d+)-[a-f0-9]{12}\.json$/', $name, $m ) ) {
					continue;
				}
				$entry = isset( $manifest['campaigns'][ $m[1] ] ) ? $manifest['campaigns'][ $m[1] ] : null;
				if ( ! $entry || ( $entry['f'] ?? '' ) !== $name ) {
					if ( time() - (int) @filemtime( $file ) < HOUR_IN_SECONDS ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						continue;
					}
					@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$result['removed']++;
				}
			}
		}

		// 3. Temp files from an interrupted write, older than an hour.
		$temps = glob( $dir . '/*.tmp*' );
		if ( is_array( $temps ) ) {
			foreach ( $temps as $temp ) {
				$age = time() - (int) @filemtime( $temp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( $age > HOUR_IN_SECONDS ) {
					@unlink( $temp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$result['removed']++;
				}
			}
		}

		if ( $changed ) {
			wi_live_channel_manifest_save( $dir, $manifest );
		}

		if ( $lock ) {
			@flock( $lock, LOCK_UN ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@fclose( $lock ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		update_option( 'wi_live_channel_cleanup_at', time(), false );
		return $result;
	}
}

if ( ! function_exists( 'wi_live_channel_schedule_cleanup' ) ) {
	/**
	 * Make sure the daily cleanup is scheduled.
	 *
	 * @return void
	 */
	function wi_live_channel_schedule_cleanup() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( 'wi_live_channel_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wi_live_channel_cleanup' );
		}
	}
}
add_action( 'init', 'wi_live_channel_schedule_cleanup', 20 );
add_action( 'wi_live_channel_cleanup', 'wi_live_channel_cleanup' );

if ( ! function_exists( 'wi_live_channel_uninstall' ) ) {
	/**
	 * Uninstall: remove the token, the index and the channel directory.
	 *
	 * Only this feature's own data. The plugin has no uninstall routine of its own, and this
	 * must not become one that silently deletes campaigns.
	 *
	 * @return void
	 */
	function wi_live_channel_uninstall() {
		$paths = wi_live_channel_paths();
		if ( is_array( $paths ) && is_dir( $paths['dir'] ) ) {
			$files = glob( $paths['dir'] . '/*' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( is_file( $file ) ) {
						@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					}
				}
			}
			// The lock file starts with a dot, so glob('*') never sees it and rmdir fails on a
			// non-empty directory. Remove it by name.
			@unlink( $paths['dir'] . '/.lock' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@rmdir( $paths['dir'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		delete_option( 'wi_live_channel_token' );
		delete_option( 'wi_live_channel_cleanup_at' );
		delete_option( 'wi_grid_shortcode_pages' );
	}
}
register_uninstall_hook( __FILE__, 'wi_live_channel_uninstall' );

// ─────────────────────────────────────────────────────────────────────────────
// 6. REST fallback (same bytes, for hosts that do not serve uploads)
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_register_rest' ) ) {
	/**
	 * Register the fallback route: /wp-json/wi/v1/live/<token>/<file>.
	 *
	 * @return void
	 */
	function wi_live_channel_register_rest() {
		register_rest_route(
			'wi/v1',
			'/live/(?P<token>[a-f0-9]{32})/(?P<file>[A-Za-z0-9._-]+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => 'wi_live_channel_serve_rest',
				'args'                => array(
					'token' => array( 'required' => true ),
					'file'  => array( 'required' => true ),
				),
			)
		);
	}
}
add_action( 'rest_api_init', 'wi_live_channel_register_rest' );

if ( ! function_exists( 'wi_live_channel_serve_rest' ) ) {
	/**
	 * Serve one channel file, or 404.
	 *
	 * The token must match the stored one, and the filename must be either `manifest.json`,
	 * `<id>-<12 hex>.json` for a published campaign, or `grid-<id>-<12 hex>.json` for a
	 * published page. Nothing else is readable, so the route cannot be used to walk the
	 * uploads directory.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	function wi_live_channel_serve_rest( $request ) {
		$token = (string) $request->get_param( 'token' );
		$file  = (string) $request->get_param( 'file' );

		$stored = wi_live_channel_token();
		if ( '' === $stored || ! hash_equals( $stored, $token ) ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		$is_manifest = ( 'manifest.json' === $file );
		$is_campaign = false;
		$is_grid     = false;
		if ( ! $is_manifest ) {
			if ( preg_match( '/^(\d+)-[a-f0-9]{12}\.json$/', $file, $m ) ) {
				$is_campaign = true;
			} elseif ( preg_match( '/^grid-(\d+)-[a-f0-9]{12}\.json$/', $file, $grid_match ) ) {
				$is_grid = true;
			} else {
				return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
			}
		}

		if ( $is_campaign ) {
			$campaign = wi_live_channel_campaign( (int) $m[1] );
			$status   = ( is_object( $campaign ) && isset( $campaign->webinar_status ) ) ? strtolower( trim( (string) $campaign->webinar_status ) ) : '';
			if ( ! is_object( $campaign ) || ( '' !== $status && ! in_array( $status, array( 'publish', 'published' ), true ) ) ) {
				return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
			}
		}

		if ( $is_grid ) {
			$grid_page = get_post( (int) $grid_match[1] );
			if ( ! is_object( $grid_page ) || 'page' !== $grid_page->post_type
				|| ! in_array( (string) $grid_page->post_status, array( 'publish', 'private' ), true ) ) {
				return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
			}
		}

		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		$path = $paths['dir'] . '/' . $file;
		if ( ! is_readable( $path ) ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		$raw = @file_get_contents( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
		}

		// The manifest is the one file that must never be reused; the data file never changes.
		if ( ! headers_sent() ) {
			header( $is_manifest ? 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' : 'Cache-Control: public, max-age=31536000, immutable' );
			// Some proxies drop `Date`. This header carries the same instant for the clock sync.
			header( 'X-WI-Server-Time: ' . time() );
		}

		return new WP_REST_Response( $data, 200 );
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 7. Assets and the inline config
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_register_assets' ) ) {
	/**
	 * Register the browser side once, early enough that other scripts can depend on it.
	 *
	 * @return void
	 */
	function wi_live_channel_register_assets() {
		if ( wp_script_is( 'wi_live_channel_js', 'registered' ) ) {
			return;
		}
		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return;
		}
		wp_register_script(
			'wi_live_channel_js',
			WEBINARIGNITION_URL . 'inc/lp/js/wi-live-channel.js',
			array(),
			function_exists( 'wi_asset_version' ) ? wi_asset_version( 'inc/lp/js/wi-live-channel.js' ) : WEBINARIGNITION_VERSION,
			true
		);
		wp_localize_script(
			'wi_live_channel_js',
			'wiLiveChannelConfig',
			array(
				'token' => wi_live_channel_token(),
				'base'  => $paths['url'] . '/',
				'rest'  => wi_live_channel_rest_url() . '/',
				// Only a fallback: the real server time comes from the manifest's Date header.
				'now'   => time(),
				// The page whose grid fragment may need to add or remove a card.
				'page'  => is_singular() ? (int) get_queried_object_id() : 0,
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_live_channel_register_assets', 1 );

if ( ! function_exists( 'wi_live_channel_enqueue' ) ) {
	/**
	 * Load the browser side on a page that shows a schedule.
	 *
	 * @return void
	 */
	function wi_live_channel_enqueue() {
		wi_live_channel_register_assets();
		if ( wp_script_is( 'wi_live_channel_js', 'registered' ) ) {
			wp_enqueue_script( 'wi_live_channel_js' );
		}
	}
}

if ( ! function_exists( 'wi_live_channel_ensure_written' ) ) {
	/**
	 * Make sure a campaign's data file exists, without waiting for the next save.
	 *
	 * A site that updates the plugin has no file yet: the write hook only runs on save, and a
	 * host may not touch a webinar for weeks. The first render of a page that shows the campaign
	 * writes it, so the channel works from the first visitor on. It is a stat per campaign per
	 * request until the file exists, and a cached page never renders at all.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $hash        Known hash, or '' to compute it.
	 * @return void
	 */
	function wi_live_channel_ensure_written( $campaign_id, $hash = '' ) {
		static $done = array();
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || isset( $done[ $campaign_id ] ) ) {
			return;
		}
		$done[ $campaign_id ] = true;

		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			return;
		}
		if ( '' === $hash ) {
			$hash = wi_live_channel_hash( $campaign_id );
		}
		if ( '' === $hash ) {
			return;
		}
		if ( file_exists( $paths['dir'] . '/' . $campaign_id . '-' . $hash . '.json' ) ) {
			return;
		}
		wi_live_channel_write( $campaign_id );
	}
}

if ( ! function_exists( 'wi_live_channel_attrs' ) ) {
	/**
	 * The attributes a campaign root needs so the browser can find and patch it.
	 *
	 * Returns '' when the channel cannot be built, and the page then simply keeps its
	 * server-rendered values (the old, correct-at-render-time behaviour).
	 *
	 * @param int|object $campaign Campaign id or row.
	 * @return string Escaped attribute fragment, leading space included.
	 */
	function wi_live_channel_attrs( $campaign ) {
		$campaign_id = is_object( $campaign ) ? ( isset( $campaign->id ) ? absint( $campaign->id ) : 0 ) : absint( $campaign );
		$hash        = wi_live_channel_hash( $campaign );
		if ( $campaign_id < 1 || '' === $hash ) {
			return '';
		}
		wi_live_channel_ensure_written( $campaign_id, $hash );
		wi_live_channel_enqueue();
		return ' data-wi-live-campaign="' . esc_attr( (string) $campaign_id ) . '"'
			. ' data-wi-live-hash="' . esc_attr( $hash ) . '"';
	}
}

// ─────────────────────────────────────────────────────────────────────────────
// 8. Reachability, for the preflight row
// ─────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_live_channel_probe' ) ) {
	/**
	 * Is the manifest reachable over HTTP, and does it answer with a Date header?
	 *
	 * Measured in wp-admin, cached for an hour: the answer changes when a host changes its
	 * uploads policy, not between two page loads. A 200 with a `Date` header is the proof that
	 * the static channel works; anything else means the REST fallback is the one in use.
	 *
	 * @param bool $force Ignore the cached answer.
	 * @return array{static:bool,rest:bool,date_header:bool,status:int,checked:int}
	 */
	function wi_live_channel_probe( $force = false ) {
		$cached = get_transient( 'wi_live_channel_probe' );
		if ( ! $force && is_array( $cached ) ) {
			return $cached;
		}

		$result = array(
			'static'      => false,
			'rest'        => false,
			'date_header' => false,
			'loopback'    => false,
			'status'      => 0,
			'checked'     => time(),
		);

		$paths = wi_live_channel_paths();
		if ( ! is_array( $paths ) ) {
			set_transient( 'wi_live_channel_probe', $result, HOUR_IN_SECONDS );
			return $result;
		}

		// A fair probe needs the file to exist. An empty manifest is written once, so the row
		// measures the host's uploads policy, not whether the host has saved a webinar yet.
		if ( ! file_exists( $paths['dir'] . '/manifest.json' ) ) {
			wi_live_channel_ensure_dir();
			wi_live_channel_write_file( $paths['dir'] . '/manifest.json', (string) wp_json_encode( array( 'v' => 1, 'built' => time(), 'campaigns' => array() ) ) );
		}

		$url      = $paths['url'] . '/manifest.json?_wi_probe=' . time();
		$response = wp_remote_get( $url, array( 'timeout' => 5, 'redirection' => 2 ) );
		if ( is_wp_error( $response ) ) {
			// A host that blocks requests to its own address cannot be measured from here. That
			// is not the same as "broken", and the row must not say so.
			$result['loopback'] = true;
		} else {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = (string) wp_remote_retrieve_body( $response );
			$json = json_decode( $body, true );
			$result['status'] = $code;
			$result['static'] = ( 200 === $code && is_array( $json ) && isset( $json['campaigns'] ) );
			$result['date_header'] = '' !== (string) wp_remote_retrieve_header( $response, 'date' );

			// Cloudflare and other gateways answer a request from the server itself with a
			// browser challenge (403, 429, 503, "Just a moment"). That is not the host refusing
			// to serve files: it is a check that cannot see past the gate. Measured
			// 2026-12-05 on test.saleswonder.biz: 403 with a challenge page for both URLs,
			// while a real browser read the same file without any problem.
			if ( ! $result['static'] && ! is_array( $json ) ) {
				$is_challenge = in_array( $code, array( 403, 429, 503 ), true )
					|| false !== stripos( $body, 'just a moment' )
					|| false !== stripos( $body, 'cf-browser-verification' );
				if ( $is_challenge ) {
					$result['loopback'] = true;
				}
			}
		}

		if ( ! $result['static'] && '' !== wi_live_channel_rest_url() ) {
			$rest = wp_remote_get( wi_live_channel_rest_url() . '/manifest.json', array( 'timeout' => 5 ) );
			if ( ! is_wp_error( $rest ) ) {
				$code = (int) wp_remote_retrieve_response_code( $rest );
				$json = json_decode( (string) wp_remote_retrieve_body( $rest ), true );
				$result['rest'] = ( 200 === $code && is_array( $json ) && isset( $json['campaigns'] ) );
			}
		}

		set_transient( 'wi_live_channel_probe', $result, HOUR_IN_SECONDS );
		return $result;
	}
}

if ( ! function_exists( 'wi_live_channel_state' ) ) {
	/**
	 * Everything this feature says about a campaign, for a diagnostic or a measuring script.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array
	 */
	function wi_live_channel_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$paths       = wi_live_channel_paths();
		$hash        = wi_live_channel_hash( $campaign_id );
		$file        = ( $hash ? $campaign_id . '-' . $hash . '.json' : '' );
		return array(
			'campaign' => $campaign_id,
			'token'    => wi_live_channel_token(),
			'hash'     => $hash,
			'dir'      => is_array( $paths ) ? $paths['dir'] : '',
			'url'      => is_array( $paths ) ? $paths['url'] : '',
			'file'     => $file,
			'written'  => ( $file && is_array( $paths ) ) ? file_exists( $paths['dir'] . '/' . $file ) : false,
		);
	}
}
