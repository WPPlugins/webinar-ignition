<?php
/**
 * WiCalendarExport — builds RFC 5545-compliant ICS and Google Calendar URLs.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WiCalendarExport {


	public static function resolve_request_lid( $webinar, $lead = null, $webinar_id = 0 ): string {
		$lid = '';
		if ( isset( $_GET['lid'] ) ) {
			$_wi_raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
			// Hash-gate: a personal calendar link carries a 40-hex hash. A bare numeric ?lid must
			// not be echoed into a generated join URL / event UID as a stranger's identity.
			$_wi_raw_denied = function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $_wi_raw );
			if ( '' !== $_wi_raw && 0 !== strcasecmp( $_wi_raw, '[lead_id]' ) && ! $_wi_raw_denied ) {
				$lid = $_wi_raw;
			}
		}
		if ( '' === $lid && is_object( $lead ) && ! empty( $lead->hash_ID ) ) {
			$lid = (string) $lead->hash_ID;
		}
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id < 1 ) {
			$webinar_id = self::campaign_id_from_webinar( $webinar );
		}
		if ( '' === $lid && $webinar_id > 0 && ! empty( $_COOKIE[ 'we-trk-' . $webinar_id ] ) ) {
			$lid = sanitize_text_field( wp_unslash( (string) $_COOKIE[ 'we-trk-' . $webinar_id ] ) );
		}
		if ( '' === $lid && $webinar_id > 0 && function_exists( 'wi_webinar_cookie_get_participant' ) ) {
			$_wi_part = wi_webinar_cookie_get_participant( $webinar_id );
			if ( is_object( $_wi_part ) && ! empty( $_wi_part->ID ) ) {
				$lid = (string) $_wi_part->ID;
			}
		}
		return $lid;
	}

	public static function calendar_export_abort_without_lid(): void {
		status_header( 403 );
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo esc_html__( 'Please complete registration first, then use Add to calendar from your confirmation page.', 'webinar-ignition' );
		exit;
	}

	/**
	 * TY calendar button URL (Google / ICS handler on webinar base URL).
	 *
	 * @param object      $webinar Webinar/campaign object.
	 * @param string      $service 'google' or 'ics'.
	 * @param object|null $lead    Lead row when available.
	 * @return array{url:string,lid:string,missing:bool}
	 */
	public static function build_ty_calendar_button_link( $webinar, $service, $lead = null ): array {
		$campaign_id = self::campaign_id_from_webinar( $webinar );
		$lid         = self::resolve_request_lid( $webinar, $lead, $campaign_id );
		$missing     = ( '' === $lid );

		if ( $missing || ! class_exists( 'WebinarignitionManager' ) ) {
			return array(
				'url'     => '#',
				'lid'     => $lid,
				'missing' => $missing,
			);
		}

		$service = ( 'ics' === $service ) ? 'ics' : 'google';
		$calendar_webinar = $webinar;
		if ( '' !== $lid && function_exists( 'wi_lead_lookup_campaign_by_lid' ) ) {
			static $wi_lid_campaign_cache = array();
			if ( ! array_key_exists( $lid, $wi_lid_campaign_cache ) ) {
				$wi_lid_campaign_cache[ $lid ] = wi_lead_lookup_campaign_by_lid( $lid );
			}
			$wi_lid_campaign = $wi_lid_campaign_cache[ $lid ];
			if ( is_object( $wi_lid_campaign ) ) {
				if ( is_object( $wi_lid_campaign->webinar_data ) ) {
					$calendar_webinar = $wi_lid_campaign->webinar_data;
				}
			}
		}
		$key = ( 'google' === $service ) ? 'googlecalendar' : 'ics';

		$base_url = WebinarignitionManager::webinarignition_get_permalink( $calendar_webinar, 'webinar' );
		$cal_args = array(
			$key  => '1',
			'lid' => $lid,
		);
		// #A1207: funnel calendar_added resolver + join routing need campaign id on export URLs.
		if ( $campaign_id > 0 ) {
			$cal_args['wi_id'] = (int) $campaign_id;
		}
		$url = add_query_arg( $cal_args, $base_url );

		return array(
			'url'     => $url,
			'lid'     => $lid,
			'missing' => false,
		);
	}

	public static function build_uid( DateTimeImmutable $start_utc, $lead_id, $campaign_id ): string {
		$lead_part = '0';
		if ( is_numeric( $lead_id ) && (int) $lead_id > 0 ) {
			$lead_part = (string) (int) $lead_id;
		} elseif ( null !== $lead_id && '' !== trim( (string) $lead_id ) ) {
			$lead_part = preg_replace( '/[^a-zA-Z0-9]/', '', (string) $lead_id );
			if ( '' === $lead_part ) {
				$lead_part = '0';
			}
		}
		$campaign_id = is_numeric( $campaign_id ) ? (int) $campaign_id : 0;
		return $start_utc->getTimestamp() . '-' . $lead_part . '-' . $campaign_id . '@wi';
	}

	public static function campaign_id_from_webinar( $webinar ): int {
		if ( ! is_object( $webinar ) ) {
			return 0;
		}
		if ( ! empty( $webinar->id ) ) {
			return (int) $webinar->id;
		}
		if ( ! empty( $webinar->wi_webinar_id ) ) {
			return (int) $webinar->wi_webinar_id;
		}
		if ( ! empty( $webinar->wi_webinar_id_resend_mail ) ) {
			return (int) $webinar->wi_webinar_id_resend_mail;
		}
		return 0;
	}

	public static function resolve_lead_tz( $lead ): string {
		if ( is_array( $lead ) ) {
			$lead = (object) $lead;
		}
		$lead_tz = isset( $lead->lead_timezone ) ? trim( (string) $lead->lead_timezone ) : '';
		if ( '' !== $lead_tz && self::is_valid_timezone_candidate( $lead_tz ) ) {
			return WiEventSchedule::normalize_tz( $lead_tz );
		}
		$gdpr_tz = '';
		if ( isset( $lead->gdpr_data ) && preg_match( '/(?:^|;)\s*tz=([^;]+)/i', (string) $lead->gdpr_data, $wi_gdpr_tz_match ) ) {
			$gdpr_tz = rawurldecode( trim( (string) $wi_gdpr_tz_match[1] ) );
		}
		if ( '' !== $gdpr_tz && self::is_valid_timezone_candidate( $gdpr_tz ) ) {
			return WiEventSchedule::normalize_tz( $gdpr_tz );
		}
		$browser_field = isset( $lead->lead_browser_and_os ) ? trim( (string) $lead->lead_browser_and_os ) : '';
		if ( '' !== $browser_field && self::is_valid_timezone_candidate( $browser_field ) ) {
			return WiEventSchedule::normalize_tz( $browser_field );
		}
		return 'UTC';
	}

	public static function is_valid_timezone_candidate( string $raw ): bool {
		$raw = trim( $raw );
		if ( '' === $raw || strlen( $raw ) > 64 ) {
			return false;
		}
		if ( preg_match( '/\b(mozilla|windows nt|linux|macintosh|chrome|safari|applewebkit|android)\b/i', $raw ) ) {
			return false;
		}
		if ( in_array( $raw, timezone_identifiers_list(), true ) ) {
			return true;
		}
		if ( preg_match( '/^[+-]?\d+(\.\d+)?$/', $raw ) ) {
			return true;
		}
		if ( preg_match( '/^UTC[+-]\d/', $raw ) ) {
			return true;
		}
		if ( preg_match( '/^([+-])(\d{2}):(\d{2})$/', $raw ) ) {
			return true;
		}
		if ( null !== WiEventSchedule::timezone_alias( $raw ) ) {
			return true;
		}
		try {
			new DateTimeZone( $raw );
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	public static function resolve_host_name( $webinar ): string {
		if ( ! is_object( $webinar ) ) {
			return '';
		}
		$host = isset( $webinar->webinar_host ) ? trim( (string) $webinar->webinar_host ) : '';
		if ( '' !== $host ) {
			return $host;
		}
		for ( $i = 1; $i <= 5; $i++ ) {
			$fn_key = 'host_member_first_name_' . $i;
			$ln_key = 'host_member_last_name_' . $i;
			if ( ! empty( $webinar->$fn_key ) ) {
				$fn = trim( (string) $webinar->$fn_key );
				$ln = isset( $webinar->$ln_key ) ? trim( (string) $webinar->$ln_key ) : '';
				return trim( $fn . ' ' . $ln );
			}
		}
		return '';
	}

	public static function format_description( $webinar, string $title, string $desc_plain ): string {
		$parts = array();

		$title = trim( $title );
		if ( '' !== $title ) {
			$parts[] = $title;
		}

		$host_name = self::resolve_host_name( $webinar );
		if ( '' !== $host_name ) {
			$parts[] = sprintf(
				/* translators: %s: host name */
				__( 'Hosted by %s', 'webinar-ignition' ),
				$host_name
			);
		}

		$desc_plain = trim( wp_strip_all_tags( $desc_plain ) );
		if ( '' !== $desc_plain ) {
			$parts[] = wp_trim_words( $desc_plain, 50, '…' );
		}

		return implode( "\n\n", $parts );
	}


	public static function resolve_join_url( $webinar, $lead_id = '' ): string {
		if ( ! is_object( $webinar ) ) {
			return '#';
		}
		$lead_id = is_string( $lead_id ) ? trim( $lead_id ) : trim( (string) $lead_id );
		if ( '' !== $lead_id && function_exists( 'wi_url_thankyou_confirmed' ) ) {
			$resolved = wi_url_thankyou_confirmed( $webinar, $lead_id );
			if ( '' !== $resolved ) {
				$resolved = esc_url_raw( $resolved );
				return $resolved;
			}
		}
		if ( function_exists( 'webinarignition_get_thankyou_confirmed_url' ) && '' !== $lead_id ) {
			$resolved = webinarignition_get_thankyou_confirmed_url( $webinar, $lead_id );
			if ( '' !== (string) $resolved ) {
				return esc_url_raw( $resolved );
			}
		}
		if ( isset( $webinar->ty_webinar_url ) && 'custom' === $webinar->ty_webinar_url && ! empty( $webinar->ty_werbinar_custom_url ) ) {
			$custom_base = esc_url_raw( (string) $webinar->ty_werbinar_custom_url );
			if ( '' === $lead_id ) {
				return $custom_base;
			}
			$cid  = self::campaign_id_from_webinar( $webinar );
			$args = array();
			if ( $cid > 0 ) {
				$args['wi_id'] = (int) $cid;
			}
			$args['confirmed'] = '';
			$args['lid']       = $lead_id;
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$args['webinar'] = '1';
			return esc_url_raw( add_query_arg( $args, $custom_base ) );
		}
		$live_base = '';
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$live_base = WebinarignitionManager::webinarignition_get_permalink( $webinar, 'webinar' );
		}
		if ( empty( $live_base ) && ! empty( $webinar->webinar_permalink ) ) {
			$live_base = (string) $webinar->webinar_permalink;
		}
		if ( empty( $live_base ) ) {
			return '#';
		}
		if ( '' === $lead_id ) {
			return esc_url_raw( $live_base );
		}
		$cid  = self::campaign_id_from_webinar( $webinar );
		$args = array();
		if ( $cid > 0 ) {
			$args['wi_id'] = (int) $cid;
		}
		$args['confirmed'] = '';
		$args['lid']       = $lead_id;
		// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
		$args['webinar'] = '1';
		return esc_url_raw( add_query_arg( $args, $live_base ) );
	}

	public static function build_event_meta( $webinar, $lead, DateTimeImmutable $start_utc, DateTimeImmutable $end_utc, string $join_url = '' ): array {
		$lead_obj = null;
		if ( is_array( $lead ) ) {
			$lead_obj = (object) $lead;
		} elseif ( is_object( $lead ) ) {
			$lead_obj = $lead;
		}
		$lead_id = '';
		if ( $lead_obj && ! empty( $lead_obj->lead_id ) ) {
			$lead_id = (string) $lead_obj->lead_id;
		} elseif ( $lead_obj && ! empty( $lead_obj->hash_ID ) ) {
			$lead_id = (string) $lead_obj->hash_ID;
		} elseif ( $lead_obj && isset( $lead_obj->id ) ) {
			$lead_id = (string) $lead_obj->id;
		}
		if ( '' === $lead_id && isset( $_GET['lid'] ) ) {
			$_wi_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
			if ( '' !== $_wi_lid && 0 !== strcasecmp( $_wi_lid, '[lead_id]' ) ) {
				$lead_id = $_wi_lid;
				}
		}
		$campaign_id = self::campaign_id_from_webinar( $webinar );
		$title       = sanitize_text_field(
			is_object( $webinar ) && ! empty( $webinar->webinarURLName2 )
				? $webinar->webinarURLName2
				: __( 'Webinar Title', 'webinar-ignition' )
		);
		$desc_plain = wp_strip_all_tags(
			is_object( $webinar ) && ! empty( $webinar->webinar_desc )
				? $webinar->webinar_desc
				: _x( 'What you will take away from this live session.', 'user_journey', 'webinar-ignition' )
		);
		$description  = self::format_description( $webinar, $title, $desc_plain );
		if ( class_exists( 'WiEventSchedule' ) && $lead_obj ) {
			$wi_sched = WiEventSchedule::format_datetime_parts_for_lead( $webinar, $lead_obj );
			if ( ! empty( $wi_sched['date'] ) && ! empty( $wi_sched['time'] ) ) {
				$description .= "\n\n" . sprintf(
					/* translators: %1$s: date, %2$s: time, %3$s: timezone */
					__( 'Scheduled: %1$s at %2$s (%3$s)', 'webinar-ignition' ),
					$wi_sched['date'],
					$wi_sched['time'],
					$wi_sched['iana']
				);
			}
		}
		$location_url = '' !== $join_url ? esc_url_raw( $join_url ) : self::resolve_join_url( $webinar, $lead_id );
		if ( '' !== $location_url && '#' !== $location_url ) {
			$description .= "\n\n" . __( 'Join webinar', 'webinar-ignition' ) . "\n" . $location_url;
		}
		$uid          = self::build_uid( $start_utc, $lead_id, $campaign_id );
		$organizer_cn = self::resolve_host_name( $webinar );
		$organizer_mailto = function_exists( 'wi_mail_get_from_email' )
			? sanitize_email( wi_mail_get_from_email() )
			: sanitize_email( (string) get_option( 'webinarignition_email_templates_from_email', get_option( 'admin_email' ) ) );
		return [
			'title'            => $title,
			'description'      => $description,
			'location_url'     => $location_url,
			'uid'              => $uid,
			'organizer_cn'     => $organizer_cn,
			'organizer_mailto' => $organizer_mailto,
		];
	}

	public static function is_ty_calendar_disabled(): bool {
		$lid_raw = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
		// Placeholder lid from dashboard preview: no personal calendar link yet.
		if ( '[lead_id]' === $lid_raw ) {
			return true;
		}
		// #A1207: logged-in host/tester with a real (or host-preview) lid may exercise calendar mid-journey.
		$lid_usable = ( '' !== trim( $lid_raw ) && '[lead_id]' !== $lid_raw );
		if ( $lid_usable && is_user_logged_in() && ( current_user_can( 'edit_posts' ) || current_user_can( 'manage_options' ) ) ) {
			return false;
		}
		if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
			return true;
		}
		if (
			isset( $_GET['preview'] )
			&& wp_validate_boolean( wp_unslash( $_GET['preview'] ) )
			&& current_user_can( 'edit_posts' )
			&& ! $lid_usable
		) {
			return true;
		}
		return false;
	}

	public static function ty_calendar_ui_mode(): string {
		$mode = apply_filters( 'wi_ty_calendar_ui_mode', 'smart' );
		return ( 'legacy' === $mode ) ? 'legacy' : 'smart';
	}

	public static function calendar_expectation_line(): string {
		return __( 'For calendar reminders, use the download option. Google only adds the event time.', 'webinar-ignition' );
	}

	public static function calendar_preview_hint(): string {
		return __( "Register in incognito browser window to add to calendar.\nButtons also work in an incognito browser.", 'webinar-ignition' );
	}

	public static function live_range_utc( $webinar, $lead ): array {
		$duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar ) : ( ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 ) ? (int) $webinar->webinar_start_duration : 60 );
		if ( class_exists( 'WiEventSchedule' ) && ! empty( $lead ) ) {
			$wi_ts = WiEventSchedule::participant_event_ts( $webinar, $lead );
			if ( $wi_ts ) {
				$start_utc = ( new DateTimeImmutable( '@' . (int) $wi_ts ) )->setTimezone( new DateTimeZone( 'UTC' ) );
				$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
				return [ $start_utc, $end_utc ];
			}
		}
		$start_dt = WiEventSchedule::from_campaign_live( $webinar );
		if ( ! $start_dt instanceof DateTimeImmutable ) {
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
		$duration  = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar ) : ( ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 ) ? (int) $webinar->webinar_start_duration : 60 );
		$start_utc = DateTimeImmutable::createFromMutable( $date )->setTimezone( new DateTimeZone( 'UTC' ) );
		$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
		return [ $start_utc, $end_utc ];
	}

	public static function evergreen_fixed_range_utc( $webinar ): ?array {
		if ( ! class_exists( 'WiEventSchedule' ) ) {
			return null;
		}
		$dt = WiEventSchedule::parse_fixed_evergreen_submit( $webinar );
		if ( ! $dt instanceof DateTimeImmutable ) {
			return null;
		}
		$duration  = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar ) : ( ( isset( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 ) ? (int) $webinar->webinar_start_duration : 60 );
		$start_utc = $dt->setTimezone( new DateTimeZone( 'UTC' ) );
		$end_utc   = $start_utc->modify( '+' . $duration . ' minutes' );
		return [ $start_utc, $end_utc ];
	}

	public static function google_url(
		string $title,
		string $desc,
		string $location,
		DateTimeImmutable $start_utc,
		DateTimeImmutable $end_utc,
		string $tzid = ''
	): string {
		// text/details/location embed #, & and newlines — add_query_arg does not encode values
		// (WP build_query urlencode=false). Unencoded # truncates the URL as a fragment; raw &
		// in the join URL inside details splits Google query params (empty Ort/Beschreibung).
		$args = array(
			'action' => 'TEMPLATE',
			'trp'    => 'false',
		);
		$tz_param = self::ics_tzid_param( $tzid );
		if ( '' !== $tz_param ) {
			$tz_obj      = new DateTimeZone( $tz_param );
			$start_local = $start_utc->setTimezone( $tz_obj );
			$end_local   = $end_utc->setTimezone( $tz_obj );
			$local_fmt   = 'Ymd\THis';
			$args['dates'] = $start_local->format( $local_fmt ) . '/' . $end_local->format( $local_fmt );
			$args['ctz']   = $tz_param;
		} else {
			$fmt           = 'Ymd\THis\Z';
			$args['dates'] = $start_utc->format( $fmt ) . '/' . $end_utc->format( $fmt );
		}
		$base = add_query_arg( $args, 'https://calendar.google.com/calendar/render' );
		return $base
			. '&text=' . rawurlencode( $title )
			. '&details=' . rawurlencode( $desc )
			. '&location=' . rawurlencode( $location );
	}

	public static function google_url_from_meta( array $meta, DateTimeImmutable $start_utc, DateTimeImmutable $end_utc, string $tzid = '' ): string {
		if ( '' === $tzid && ! empty( $meta['tzid'] ) ) {
			$tzid = (string) $meta['tzid'];
		}
		return self::google_url(
			$meta['title'],
			$meta['description'],
			$meta['location_url'],
			$start_utc,
			$end_utc,
			$tzid
		);
	}

	/**
	 * Redirect to a Google Calendar TEMPLATE URL without wp_sanitize_redirect wiping %0A.
	 * Host must already be calendar.google.com. Percent-encoded newlines are required for
	 * details= line breaks (same structure as ICS DESCRIPTION); they are not raw CR/LF.
	 *
	 * @param string $google_url Absolute https://calendar.google.com/... URL.
	 * @return void
	 */
	public static function redirect_to_google_calendar( string $google_url ): void {
		if ( 'calendar.google.com' !== wp_parse_url( $google_url, PHP_URL_HOST ) ) {
			status_header( 400 );
			exit;
		}
		// Defense: reject literal CR/LF (header injection). Encoded %0A/%0D stay intact.
		if ( preg_match( '/[\r\n]/', $google_url ) ) {
			status_header( 400 );
			exit;
		}
		nocache_headers();
		header( 'Location: ' . $google_url, true, 302 );
		exit;
	}


	public static function ics_tzid_for_lead( $webinar, $lead = null ): string {
		if ( class_exists( 'WiEventSchedule' ) ) {
			return WiEventSchedule::display_tz_for_lead( $webinar, $lead )->getName();
		}
		if ( ! empty( $lead ) ) {
			$resolved = self::resolve_lead_tz( $lead );
			if ( '' !== $resolved ) {
				return class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $resolved ) : $resolved;
			}
		}
		if ( is_object( $webinar ) && ! empty( $webinar->webinar_timezone ) ) {
			$raw = (string) $webinar->webinar_timezone;
			return class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( $raw ) : $raw;
		}
		return 'UTC';
	}

	private static function ics_tzid_param( string $tzid ): string {
		$tzid = trim( $tzid );
		if ( '' === $tzid || ! self::is_valid_timezone_candidate( $tzid ) ) {
			return '';
		}
		if ( class_exists( 'WiEventSchedule' ) ) {
			$tzid = WiEventSchedule::normalize_tz( $tzid );
		}
		try {
			return ( new DateTimeZone( $tzid ) )->getName();
		} catch ( Exception $e ) {
			return '';
		}
	}

	public static function ics_string(
		string $title,
		string $desc,
		string $url,
		DateTimeImmutable $start_utc,
		DateTimeImmutable $end_utc,
		string $uid,
		string $organizer_cn = '',
		string $organizer_mailto = '',
		string $tzid = ''
	): string {
		$fmt        = 'Ymd\THis\Z';
		$dtstamp    = gmdate( 'Ymd\THis\Z' );
		$tz_param   = self::ics_tzid_param( $tzid );
		$dtstart_line = 'DTSTART:' . $start_utc->format( $fmt );
		$dtend_line   = 'DTEND:' . $end_utc->format( $fmt );
		$tz_block     = '';
		if ( '' !== $tz_param ) {
			$tz_obj      = new DateTimeZone( $tz_param );
			$start_local = $start_utc->setTimezone( $tz_obj );
			$end_local   = $end_utc->setTimezone( $tz_obj );
			$local_fmt   = 'Ymd\THis';
			$dtstart_line = 'DTSTART;TZID=' . $tz_param . ':' . $start_local->format( $local_fmt );
			$dtend_line   = 'DTEND;TZID=' . $tz_param . ':' . $end_local->format( $local_fmt );
			if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'wi_ics_vtimezone' ) ) {
				$tz_block = WebinarignitionManager::wi_ics_vtimezone( $tz_param, DateTime::createFromImmutable( $start_local ) );
			}
		}
		$esc_title  = self::ics_escape( $title );
		$esc_desc   = self::ics_escape( $desc );
		$esc_loc    = self::ics_escape( $url );
		$esc_url    = esc_url_raw( $url );
		$alarm_desc = self::ics_escape( $title );

		$lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//WebinarIgnition//NONSGML v1.0//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
		];
		if ( '' !== $tz_param ) {
			$lines[] = 'X-WR-TIMEZONE:' . $tz_param;
		}
		if ( '' !== $tz_block ) {
			$tz_lines = array_filter( preg_split( '/\r\n|\n/', trim( $tz_block ) ) );
			$lines    = array_merge( $lines, $tz_lines );
		}
		$lines[] = 'BEGIN:VEVENT';
		$lines[] = $dtstart_line;
		$lines[] = $dtend_line;
		$lines[] = 'UID:' . self::ics_escape_uid( $uid );
		$lines[] = 'DTSTAMP:' . $dtstamp;
		$lines[] = 'SEQUENCE:0';
		$lines[] = 'STATUS:CONFIRMED';
		$lines[] = 'TRANSP:OPAQUE';
		$lines[] = 'SUMMARY:' . $esc_title;

		if ( '' !== $organizer_cn && '' !== $organizer_mailto && is_email( $organizer_mailto ) ) {
			$lines[] = 'ORGANIZER;CN=' . self::ics_escape( $organizer_cn ) . ':mailto:' . $organizer_mailto;
		}

		foreach ( self::ics_fold( 'DESCRIPTION:' . $esc_desc ) as $folded_line ) {
			$lines[] = $folded_line;
		}
		foreach ( self::ics_fold( 'LOCATION:' . $esc_loc ) as $folded_line ) {
			$lines[] = $folded_line;
		}
		$lines[] = 'URL;VALUE=URI:' . $esc_url;
		$lines   = array_merge( $lines, self::valarm_lines( '-PT1H', $alarm_desc ) );
		$lines   = array_merge( $lines, self::valarm_lines( '-PT15M', $alarm_desc ) );
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", $lines ) . "\r\n";
	}

	public static function ics_string_from_meta( array $meta, DateTimeImmutable $start_utc, DateTimeImmutable $end_utc, string $tzid = '' ): string {
		if ( '' === $tzid && ! empty( $meta['tzid'] ) ) {
			$tzid = (string) $meta['tzid'];
		}
		return self::ics_string(
			$meta['title'],
			$meta['description'],
			$meta['location_url'],
			$start_utc,
			$end_utc,
			$meta['uid'],
			isset( $meta['organizer_cn'] ) ? (string) $meta['organizer_cn'] : '',
			isset( $meta['organizer_mailto'] ) ? (string) $meta['organizer_mailto'] : '',
			$tzid
		);
	}

	private static function valarm_lines( string $trigger, string $description ): array {
		return [
			'BEGIN:VALARM',
			'TRIGGER:' . $trigger,
			'ACTION:DISPLAY',
			'DESCRIPTION:' . $description,
			'END:VALARM',
		];
	}

	private static function ics_escape_uid( string $uid ): string {
		return preg_replace( '/[^a-zA-Z0-9@._\-]/', '', $uid );
	}

	private static function ics_escape( string $str ): string {
		$str = str_replace( '\\', '\\\\', $str );
		$str = str_replace( ';', '\\;', $str );
		$str = str_replace( ',', '\\,', $str );
		$str = str_replace( "\n", '\\n', $str );
		return $str;
	}

	private static function ics_fold( string $line ): array {
		if ( strlen( $line ) <= 75 ) {
			return [ $line ];
		}
		$result = [];
		$offset = 0;
		$len    = strlen( $line );
		$first  = true;
		while ( $offset < $len ) {
			$max_bytes = $first ? 75 : 74;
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
