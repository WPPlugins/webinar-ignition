<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class WebinarignitionManager {

	/**
	 * Counts successful switch_to_locale() calls from webinarignition_set_locale() for paired restore_previous_locale().
	 *
	 * @var int
	 */
	private static $wi_locale_switch_depth = 0;

	/**
	 * Active wp-admin webinar dashboard locale (page=webinarignition-dashboard&id=…).
	 *
	 * @var string
	 */
	private static $wi_forced_admin_dashboard_locale = '';

	/**
	 * Campaign locale for participant HTML lang/dir while rendering LP/TY surfaces.
	 *
	 * @var string
	 */
	private static $wi_participant_html_locale = '';

	/**
	 * One frame per webinarignition_set_locale(), newest last. Each frame remembers what
	 * $wi_participant_html_locale held before that call and which scope pushed it, so a
	 * restore_locale() can only take back its own frame.
	 *
	 * @var array
	 */
	private static $wi_participant_html_locale_stack = array();

	/**
	 * Locale of the page itself, set once on template_redirect and never taken back.
	 *
	 * @var string
	 */
	private static $wi_participant_page_locale = '';

	/**
	 * Foreign-block MO load guard (#ZWEITER-BLOCK-ERBT): while set, the load_translation_file
	 * filter lets the block's own MO through instead of forcing the armed page locale back.
	 *
	 * @var bool
	 */
	private static $wi_block_locale_file_allow = false;

	/**
	 * Locales the WordPress core catalog was forced to, so it can be unwound in order.
	 *
	 * @var array
	 */
	private static $wi_core_locale_stack = array();

	/**
	 * Locale the WordPress core catalog currently holds, '' when untouched by us.
	 *
	 * @var string
	 */
	private static $wi_core_locale_active = '';

	/**
	 * Restore callback of the admin-bar user-locale scope, or null while no such scope is open.
	 *
	 * @var callable|null
	 */
	private static $wi_admin_bar_locale_restore = null;

	/**
	 * #TEMPO-LADELAST 13: per-request cache for webinarignition_get_webinar_data(), keyed by
	 * campaign id. This method has ~36 call sites and re-ran the full trim/defaults/legacy-field
	 * pipeline on the same already-fetched option every time. Cleared by
	 * webinarignition_flush_webinar_data_cache() whenever the matching campaign option is written,
	 * so a save-then-read within the same request still sees fresh data.
	 *
	 * @var array<int,mixed>
	 */
	private static $wi_webinar_data_cache = array();

	/**
	 * Campaign locales queued during this request whose WP core language pack should be
	 * installed on shutdown (THEMA-wi-wp-standard-sprache, Tobias 2026-09-07).
	 *
	 * @var array<string,bool>
	 */
	private static $wi_wp_lang_pack_queue = array();

	public static function webinarignition_is_webinarignition() {
		global $post;

		if ( empty( $post ) ) {
			return false;
		}

		$webinar_id = 0;
		if ( function_exists( 'wi_request_explicit_campaign_id_from_query' ) ) {
			$webinar_id = (int) wi_request_explicit_campaign_id_from_query();
		}
		if ( $webinar_id < 1 && ! empty( $_GET['webinar'] ) && ! ( function_exists( 'wi_request_webinar_query_is_room_mode_flag' ) && wi_request_webinar_query_is_room_mode_flag() ) ) {
			// Shortcode / hash id in ?webinar= (not the live-room flag webinar=1).
			$webinar_id             = urlencode( $_GET['webinar'] );
			$is_webinar_id_protected = self::webinarignition_is_webinar_id_protected( $webinar_id );
			if ( ! empty( $is_webinar_id_protected ) ) {
				$webinar_id = $is_webinar_id_protected;
			}
		}
		if ( $webinar_id < 1 ) {
			$webinar_id = absint( get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) );
			if ( $webinar_id < 1 ) {
				$webinar_id = absint( get_post_meta( $post->ID, 'webinarignitionx_meta_box_select', true ) );
			}
		}
		if ( empty( $webinar_id ) ) {
			return false;
		}
		$is_webinar_id_protected = self::webinarignition_is_webinar_id_protected( $webinar_id );
		if ( ! empty( $is_webinar_id_protected ) ) {
			$webinar_id = $is_webinar_id_protected;
		}
		$webinar_data = self::webinarignition_get_webinar_data( $webinar_id );
		if ( ! empty( $webinar_data ) ) {
			if ( ! empty( $_GET['webinar'] ) && ! ( function_exists( 'wi_request_webinar_query_is_room_mode_flag' ) && wi_request_webinar_query_is_room_mode_flag() ) ) {
				if ( WebinarignitionPowerupsShortcodes::webinarignition_is_enabled( $webinar_data ) ) {
					return $webinar_data;
				}
				return false;
			}
			return $webinar_data;
		}

		return false;
	}

	public static function webinarignition_get_webinar_data( $id ) {

		if ( defined( 'WI_WEBINAR_DATA_POST' ) && WI_WEBINAR_DATA_POST ) {
			return self::webinarignition_get_webinar_post_data( $id );
		}

		$wi_cache_key = (string) $id;
		if ( array_key_exists( $wi_cache_key, self::$wi_webinar_data_cache ) ) {
			return self::$wi_webinar_data_cache[ $wi_cache_key ];
		}

		$webinar_data = get_option( 'webinarignition_campaign_' . $id );
		
		// Safety check: If webinar_data is false, log and return false
		if ( ! $webinar_data ) {
			self::$wi_webinar_data_cache[ $wi_cache_key ] = false;
			return false;
		}
		
		$id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );

		if ( ! empty( $id_to_hash[ $id ] ) && $id_to_hash[ $id ] && $webinar_data && is_object( $webinar_data ) ) {
			$webinar_data->hash_id = $id_to_hash[ $id ];
		}
		$webinar_data = self::webinarignition_trimObject($webinar_data);
		// #A1450: a legacy campaign option can be stored as a serialized ARRAY (measured on the
		// demo: webinarignition_campaign_15 was the only one of 16 rows as `a:497:{…}`). Every
		// reader below guards on is_object(), so an array silently skipped every normalization —
		// and webinarignition_apply_field_defaults() returned it unchanged before its own
		// array_to_object() at the end. The frontend then fatalled on
		// `$webinar->ar_fields_order = …` in inc/assets/class-frontend-scripts.php (500 on every
		// page of that campaign). Normalize once, here, at the single read entry point.
		if ( is_array( $webinar_data ) && function_exists( 'webinarignition_array_to_object' ) ) {
			$webinar_data = webinarignition_array_to_object( $webinar_data );
		}
		if ( is_object( $webinar_data ) && function_exists( 'wi_normalize_webinar_room_template' ) ) {
			$webinar_data = wi_normalize_webinar_room_template( $webinar_data );
		} elseif ( is_object( $webinar_data ) && ( ! isset( $webinar_data->webinar_template ) || '' === trim( (string) $webinar_data->webinar_template ) ) ) {
			$webinar_data->webinar_template = 'modern';
		}
		// Self-heal legacy date/time fields from canonical GMT if they are empty.
		if ( is_object( $webinar_data ) && class_exists( 'WiEventSchedule' ) ) {
			$webinar_data = WiEventSchedule::ensure_legacy_fields( $webinar_data, $id );
		}
		if ( is_object( $webinar_data ) && function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
			if ( isset( $webinar_data->live_ctas ) ) {
				$webinar_data->live_ctas = wi_webinarignition_normalize_live_ctas( $webinar_data->live_ctas );
			}
			if ( function_exists( 'wi_webinarignition_ensure_live_cta_defaults' ) ) {
				wi_webinarignition_ensure_live_cta_defaults( $webinar_data );
			}
		}
		if ( is_admin() && is_object( $webinar_data ) && function_exists( 'wi_mail_notif_maybe_repair_ai_live_offsets' ) ) {
			$webinar_data = wi_mail_notif_maybe_repair_ai_live_offsets( $webinar_data, (int) $id );
		}
		$webinar_data = self::webinarignition_apply_field_defaults( $webinar_data );
		if ( is_admin() && is_object( $webinar_data ) && (int) $id > 0 ) {
			$webinar_data = self::webinarignition_normalize_admin_settings_language( $webinar_data, (int) $id );
		}
		self::$wi_webinar_data_cache[ $wi_cache_key ] = $webinar_data;
		return $webinar_data;
	}

	/**
	 * Flush the webinarignition_get_webinar_data() cache. Hooked to updated_option/added_option/
	 * deleted_option so a write to webinarignition_campaign_{id} within the same request is
	 * reflected on the next read instead of serving a stale cached object.
	 *
	 * @param string $option_name Option name from the triggering hook.
	 * @return void
	 */
	public static function webinarignition_flush_webinar_data_cache( $option_name ) {
		$option_name = (string) $option_name;
		if ( 0 !== strpos( $option_name, 'webinarignition_campaign_' ) ) {
			return;
		}
		$id = substr( $option_name, strlen( 'webinarignition_campaign_' ) );
		unset( self::$wi_webinar_data_cache[ $id ] );
	}

	private static function webinarignition_apply_field_defaults( $webinar_data ) {
		// #A1450: an array must not fall through unchanged — the early return below used to hand
		// the raw array back before the array_to_object() at the end of this method, which is how
		// a legacy array campaign reached the frontend and fatalled there. Convert first, then the
		// is_object() guard means "nothing to default" (false/empty), never "wrong shape".
		if ( is_array( $webinar_data ) && function_exists( 'webinarignition_array_to_object' ) ) {
			$webinar_data = webinarignition_array_to_object( $webinar_data );
		}
		if ( ! is_object( $webinar_data ) ) {
			return $webinar_data;
		}

		$wi_field_defaults = array();
		foreach ( array_merge( self::webinarignition_get_live_webinar_index_keys(), self::webinarignition_get_auto_webinar_index_keys() ) as $wi_def_key => $wi_def_val ) {
			if ( is_string( $wi_def_key ) ) {
				$wi_field_defaults[ $wi_def_key ] = $wi_def_val;
			} else {
				$wi_field_defaults[ $wi_def_val ] = '';
			}
		}

		$wi_field_defaults = array_merge(
			$wi_field_defaults,
			array(
				'webinar_lang'                  => get_locale(),
				'lp_optin_lname'                => '',
				'lp_optin_phone'                => '',
				'lp_optin_salutation'           => '',
				'lp_optin_reason'               => '',
				'lp_optin_privacy_policy'       => '',
				'lp_optin_terms_and_conditions' => '',
				'lp_optin_mailing_list'         => '',
				'ar_fields_order'               => array(),
				'ar_required_fields'            => array(),
				'ar_new_row_fields'             => array(),
				'tycd_years'                    => '0',
				'tycd_months'                   => '0',
				'tycd_weeks'                    => '0',
				'tycd_days'                     => '0',
				'tycd_progress'                 => '0',
				'cd_months'                     => '0',
				'cd_weeks'                      => '0',
				'cd_days'                       => '0',
				'cd_hours'                      => '0',
				'cd_minutes'                    => '0',
				'cd_seconds'                    => '0',
				'webinar_permalink'             => '',
			)
		);
		for ( $wi_custom_index = 1; $wi_custom_index <= 18; $wi_custom_index++ ) {
			$wi_field_defaults[ 'lp_optin_custom_' . $wi_custom_index ]        = '';
			$wi_field_defaults[ 'lp_optin_custom_select_' . $wi_custom_index ] = '';
		}
		$wi_field_defaults['latecomer_registration_copy'] = '';

		$webinar_data = wp_parse_args( $webinar_data, $wi_field_defaults );
		foreach ( $wi_field_defaults as $wi_def_key => $wi_def_val ) {
			if ( array_key_exists( $wi_def_key, $webinar_data ) && null === $webinar_data[ $wi_def_key ] ) {
				$webinar_data[ $wi_def_key ] = $wi_def_val;
			}
		}

		return webinarignition_array_to_object( $webinar_data );
	}
		public static function wi_ics_offset( int $seconds ): string {
			$sign = $seconds < 0 ? '-' : '+';
			$abs  = abs( $seconds );
			return sprintf( '%s%02d%02d', $sign, (int) floor( $abs / 3600 ), (int) floor( ( $abs % 3600 ) / 60 ) );
		}

		public static function wi_ics_byday( int $ts ): string {
			static $names = [ 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' ];
			$dow         = (int) gmdate( 'w', $ts );
			$day         = (int) gmdate( 'j', $ts );
			$days_in_mon = (int) gmdate( 't', $ts );
			return ( $day > $days_in_mon - 7 )
				? '-1' . $names[ $dow ]
				: ( (int) ceil( $day / 7 ) ) . $names[ $dow ];
		}

		public static function wi_ics_escape( string $str ): string {
			$str = str_replace( '\\', '\\\\', $str );
			$str = str_replace( ';',  '\\;',  $str );
			$str = str_replace( ',',  '\\,',  $str );
			$str = str_replace( "\n", '\\n',  $str );
			return $str;
		}

		public static function wi_ics_vtimezone( string $tzid, DateTime $event_date ): string {
			try {
				$tz = new DateTimeZone( $tzid );
			} catch ( Exception $e ) {
				$tz   = new DateTimeZone( 'UTC' );
				$tzid = 'UTC';
			}
			$year       = (int) $event_date->format( 'Y' );
			$range_from = mktime( 0, 0, 0, 1, 1, $year - 1 );
			$range_to   = mktime( 23, 59, 59, 12, 31, $year + 1 );
			$all = $tz->getTransitions( $range_from, $range_to );
			if ( ! is_array( $all ) ) { $all = []; }
			usort( $all, fn( $a, $b ) => $a['ts'] <=> $b['ts'] );
			$year_start = mktime( 0, 0, 0, 1, 1, $year );
			$year_end   = mktime( 23, 59, 59, 12, 31, $year );
			$dst_trans = $std_trans = $dst_prev = $std_prev = null;
			foreach ( $all as $i => $t ) {
				if ( $t['ts'] < $year_start || $t['ts'] > $year_end ) continue;
				$prev = $all[ $i - 1 ] ?? null;
				if ( $t['isdst'] && $dst_trans === null )       { $dst_trans = $t; $dst_prev = $prev; }
				elseif ( ! $t['isdst'] && $std_trans === null ) { $std_trans = $t; $std_prev = $prev; }
			}
			$out = "BEGIN:VTIMEZONE\r\nTZID:{$tzid}\r\nX-LIC-LOCATION:{$tzid}\r\n";
			if ( $dst_trans === null && $std_trans === null ) {
				$off =self::wi_ics_offset( $tz->getOffset( $event_date ) );
				$out .= "BEGIN:STANDARD\r\nDTSTART:19700101T000000\r\nTZOFFSETFROM:{$off}\r\nTZOFFSETTO:{$off}\r\nEND:STANDARD\r\n";
			} else {
				if ( $dst_trans !== null ) {
					$prev_off = $dst_prev ? $dst_prev['offset'] : ( $std_trans ? $std_trans['offset'] : $dst_trans['offset'] - 3600 );
					$local_ts = $dst_trans['ts'] + $prev_off;
					$abbr     = preg_replace( '/[^A-Za-z0-9+\-]/', '', $dst_trans['abbr'] ?? 'DST' );
					$out .= "BEGIN:DAYLIGHT\r\nDTSTART:" . gmdate( 'Ymd\THis', $local_ts ) . "\r\n"
						. "TZOFFSETFROM:" . self::wi_ics_offset( $prev_off ) . "\r\nTZOFFSETTO:" . self::wi_ics_offset( $dst_trans['offset'] ) . "\r\n"
						. "TZNAME:{$abbr}\r\nRRULE:FREQ=YEARLY;BYMONTH=" . (int) gmdate( 'n', $local_ts ) . ";BYDAY=" . self::	wi_ics_byday( $local_ts ) . "\r\nEND:DAYLIGHT\r\n";
				}
				if ( $std_trans !== null ) {
					$prev_off = $std_prev ? $std_prev['offset'] : ( $dst_trans ? $dst_trans['offset'] : $std_trans['offset'] + 3600 );
					$local_ts = $std_trans['ts'] + $prev_off;
					$abbr     = preg_replace( '/[^A-Za-z0-9+\-]/', '', $std_trans['abbr'] ?? 'STD' );
					$out .= "BEGIN:STANDARD\r\nDTSTART:" . gmdate( 'Ymd\THis', $local_ts ) . "\r\n"
						. "TZOFFSETFROM:" . self::wi_ics_offset( $prev_off ) . "\r\nTZOFFSETTO:" . self::wi_ics_offset( $std_trans['offset'] ) . "\r\n"
						. "TZNAME:{$abbr}\r\nRRULE:FREQ=YEARLY;BYMONTH=" . (int) gmdate( 'n', $local_ts ) . ";BYDAY=" . self::wi_ics_byday( $local_ts ) . "\r\nEND:STANDARD\r\n";
				}
			}
			$out .= "END:VTIMEZONE\r\n";
			return $out;
		}
		public static function wi_normalize_tzid( string $raw ): string {
        // Try as-is first (covers IANA names AND already-valid offsets like "+05:00")
        try {
            new DateTimeZone( $raw );
            return $raw;
        } catch ( Exception $e ) {
            // Not valid — treat as bare numeric offset
        }
        // Ensure sign prefix
        if ( ! in_array( $raw[0] ?? '', [ '-', '+' ], true ) ) {
            $raw = '+' . $raw;
        }
        $sign   = $raw[0];
        $digits = str_pad( str_replace( '0', '', substr( $raw, 1 ) ), 4, '0', STR_PAD_BOTH );
        $tzid   = $sign . substr( $digits, 0, 2 ) . ':' . substr( $digits, 2, 2 ); // e.g. "-05:00"
        try {
            new DateTimeZone( $tzid );
            return $tzid;
        } catch ( Exception $e ) {
            return 'UTC';
        }
    }

	/**
	 * Parse evergreen lead slot datetime for ICS (DB may store seconds or 1-digit hour).
	 *
	 * @param string $datetime_string Stored value e.g. date_picked_and_live.
	 * @param string $tzid            Normalized timezone (IANA or offset).
	 * @return DateTime|null
	 */
	public static function wi_ics_parse_datetime_string( $datetime_string, $tzid ) {
		$datetime_string = trim( (string) $datetime_string );
		if ( '' === $datetime_string ) {
			return null;
		}
		try {
			$tz = new DateTimeZone( $tzid );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d G:i:s', 'Y-m-d G:i' ) as $fmt ) {
			$d = DateTime::createFromFormat( $fmt, $datetime_string, $tz );
			if ( $d instanceof DateTime ) {
				return $d;
			}
		}
		try {
			return new DateTime( $datetime_string, $tz );
		} catch ( Exception $e ) {
			return null;
		}
	}
	
	public static function generate_100ms_room_codes( $bearer_token, $room_id ) {
		if ( empty( $room_id ) || empty( $bearer_token ) ) {
			return false;
		}

		// Check if the room already exists
		$url = 'https://api.100ms.live/v2/room-codes/room/' . $room_id;
		
		$response_room = wp_remote_post($url, array(
			'method'    => 'POST',
			'headers'   => array(
				'Authorization' => 'Bearer ' . $bearer_token,
				'Content-Type'  => 'application/json',
			),
			'timeout'   => 60
			));
		if ( is_wp_error( $response_room ) ) {
			error_log( 'WebinarIgnition: 100ms room request failed: ' . $response_room->get_error_message() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return false;
		}
		// A stale self-signed token must not lock the host out while a valid manual
		// token exists — retry once with it (mirrors remote_get_100ms).
		$code = (int) wp_remote_retrieve_response_code( $response_room );
		if ( in_array( $code, array( 401, 403 ), true )
			&& function_exists( 'wi_100ms_should_fallback_to_manual_token' )
			&& wi_100ms_should_fallback_to_manual_token( $bearer_token ) ) {
			$manual        = function_exists( 'wi_100ms_get_stored_manual_token' ) ? wi_100ms_get_stored_manual_token() : '';
			if ( '' !== $manual ) {
				$response_room = wp_remote_post($url, array(
					'method'    => 'POST',
					'headers'   => array(
						'Authorization' => 'Bearer ' . $manual,
						'Content-Type'  => 'application/json',
					),
					'timeout'   => 60
				));
				if ( is_wp_error( $response_room ) ) {
					return false;
				}
			}
		}
		$response_body = json_decode( wp_remote_retrieve_body( $response_room ), true );
		return is_array( $response_body ) ? $response_body : false;
	}

	/**
	 * 100ms management token developer dashboard (new token).
	 *
	 * @return string
	 */
	public static function get_100ms_developer_dashboard_url() {
		return 'https://dashboard.100ms.live/developer';
	}

	/**
	 * GET helper for 100ms management API.
	 *
	 * @param string $url          Full API URL.
	 * @param string $bearer_token Management token.
	 * @param int    $timeout      Request timeout seconds.
	 * @return array|WP_Error Body array on success, WP_Error on failure.
	 */
	public static function remote_get_100ms( $url, $bearer_token, $timeout = 20 ) {
		if ( empty( $bearer_token ) || empty( $url ) ) {
			return new WP_Error( 'request_failed', __( 'Request failed', 'webinar-ignition' ) );
		}

		$response = wp_remote_get(
			$url,
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $bearer_token,
					'Content-Type'  => 'application/json',
				),
				'timeout' => (int) $timeout,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'request_failed', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( in_array( $code, array( 401, 403 ), true ) ) {
			// A stale self-signed token (app secret rotated/revoked) must not lock the host
			// out while a valid manual management token exists — retry once with it.
			if ( function_exists( 'wi_100ms_should_fallback_to_manual_token' ) && wi_100ms_should_fallback_to_manual_token( $bearer_token ) ) {
				$manual      = function_exists( 'wi_100ms_get_stored_manual_token' ) ? wi_100ms_get_stored_manual_token() : '';
				if ( '' !== $manual ) {
					$response2 = wp_remote_get(
						$url,
						array(
							'headers' => array(
								'Authorization' => 'Bearer ' . $manual,
								'Content-Type'  => 'application/json',
							),
							'timeout' => (int) $timeout,
						)
					);
					if ( ! is_wp_error( $response2 ) ) {
						$code2 = (int) wp_remote_retrieve_response_code( $response2 );
						$body2 = json_decode( wp_remote_retrieve_body( $response2 ), true );
						if ( $code2 >= 200 && $code2 < 300 ) {
							return is_array( $body2 ) ? $body2 : array();
						}
					}
				}
			}
			return new WP_Error(
				'token_expired',
				__( 'Token expired. Generate a new management token and paste it above.', 'webinar-ignition' ),
				array(
					'status'        => $code,
					'developer_url' => self::get_100ms_developer_dashboard_url(),
				)
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'request_failed',
				__( 'Request failed', 'webinar-ignition' ),
				array( 'status' => $code )
			);
		}

		return is_array( $body ) ? $body : array();
	}

	/**
	 * List 100ms templates (management API).
	 *
	 * Only called on demand (admin clicks "Load templates" button). The
	 * persistent option wi_100ms_templates_cache (updated by the AJAX
	 * handler) feeds the dropdown on regular dashboard loads, so the admin
	 * dashboard never hits the 100ms API just to render the settings tab.
	 *
	 * @param string $bearer_token Management token.
	 * @return array|WP_Error List of template rows or WP_Error.
	 */
	public static function get_100ms_templates( $bearer_token ) {
		$all_templates = array();
		$base_url      = 'https://api.100ms.live/v2/templates';
		$limit         = 50;
		$start         = '';

		do {
			$url = $base_url . '?limit=' . $limit;
			if ( ! empty( $start ) ) {
				$url .= '&start=' . rawurlencode( (string) $start );
			}

			$body = self::remote_get_100ms( $url, $bearer_token, 20 );
			if ( is_wp_error( $body ) ) {
				return $body;
			}

			if ( empty( $body['data'] ) || ! is_array( $body['data'] ) ) {
				break;
			}

			$all_templates = array_merge( $all_templates, $body['data'] );
			$start         = isset( $body['last'] ) ? $body['last'] : null;
		} while ( $start );

		return $all_templates;
	}

	/**
	 * Fetch one 100ms template including roles.
	 *
	 * @param string $bearer_token Management token.
	 * @param string $template_id  Template ID.
	 * @return array|WP_Error Template body or WP_Error.
	 */
	public static function get_100ms_template( $bearer_token, $template_id ) {
		$template_id = trim( (string) $template_id );
		if ( '' === $template_id ) {
			return new WP_Error( 'request_failed', __( 'Missing template ID', 'webinar-ignition' ) );
		}

		$url = 'https://api.100ms.live/v2/templates/' . rawurlencode( $template_id );
		return self::remote_get_100ms( $url, $bearer_token, 20 );
	}

	public static function webinarignition_trimObject($input) {
		// Check if input is an array
		if (is_array($input)) {
			$trimmedArray = [];
			// Loop through the array preserving the keys
			foreach ($input as $key => $value) {
				// F2 (Tobias 2026-09-13): long paragraph copy must not be flattened by the generic
				// whitespace collapse below — a multi-paragraph description came back on one line
				// on every read, even when the stored option held the blank lines.
				if (in_array((string) $key, self::webinarignition_multiline_keys(), true) && is_string($value)) {
					$trimmedArray[$key] = self::webinarignition_normalize_multiline($value);
					continue;
				}
				// Skip keys that start with 'lp_optin_custom_select_' or 'webinar_tabs'
				if (strpos($key, 'lp_optin_custom_select_') === 0 || strpos($key, ' webinar_tabs') === 0) {
					$trimmedArray[$key] = $value;
				} else {
					$trimmedArray[$key] = self::webinarignition_trimObject($value);
				}
			}
			return $trimmedArray;
		} 
		// Check if input is an object
		elseif (is_object($input)) {
			foreach ($input as $key => $value) {
				// F2 (Tobias 2026-09-13): same paragraph guard as the array branch above.
				if (in_array((string) $key, self::webinarignition_multiline_keys(), true) && is_string($value)) {
					$input->$key = self::webinarignition_normalize_multiline($value);
					continue;
				}
				// Skip properties that start with 'lp_optin_custom_select_' or 'webinar_tabs'
				if (strpos($key, 'lp_optin_custom_select_') !== 0 || strpos($key, ' webinar_tabs') === 0) {
					$input->$key = self::webinarignition_trimObject($value);
				}
			}
			return $input;
		} 
		// If input is a string, simply trim it
		elseif (is_string($input)) {
			return trim(preg_replace('/\s+/', ' ', $input));
		}
		
		// Return the input if it's not an array, object, or string
		return $input;
	}

	/**
	 * Campaign fields that carry REAL paragraphs and must keep their line breaks on read (F2).
	 *
	 * The generic trim above runs `preg_replace('/\s+/', ' ', …)` on EVERY string. That is right
	 * for names, ids, colours and single-line copy, but it silently flattens a multi-part
	 * registration description: measured 13.09.2026, `webinar_desc` came back with 0 line breaks
	 * although the option held `\n\n`. Keep this list in sync with
	 * WI_Capability_Kernel::journey_copy_multiline_keys() (both are consulted on one round-trip).
	 *
	 * @return string[]
	 */
	private static function webinarignition_multiline_keys() {
		return array('webinar_desc');
	}

	/**
	 * Normalize a paragraph-carrying text field: keep `\n`, cap at one blank line, trim lines.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	private static function webinarignition_normalize_multiline($value) {
		$value = str_replace(array("\r\n", "\r"), "\n", (string) $value);
		$value = preg_replace('/[ \t]+/', ' ', $value);
		$value = preg_replace('/ *\n */', "\n", $value);
		$value = preg_replace('/\n{3,}/', "\n\n", $value);
		return trim($value);
	}
	
	/**
	 * Helper function to check if a string is serialized.
	 */
	private static function webinarignition_isSerialized($string) {
		if (!is_string($string)) {
			return false;
		}
		
		$data = @unserialize($string);
		return $data !== false || $string === 'b:0;';
	}

	public static function webinarignition_get_webinar_post_data( $campaign_id ) {
		$webinar_data = array();
		$index_keys   = array();

		$webinar    = self::webinarignition_get_webinar_record_by_id( $campaign_id, 'object' );
		$webinar_id = get_option( 'wi_webinar_post_id_' . $campaign_id );

		if ( 'new' === $webinar->camtype ) {
			$index_keys = self::webinarignition_get_live_webinar_index_keys();
		} else {
			$index_keys = self::webinarignition_get_auto_webinar_index_keys();
		}

		foreach ( $index_keys as $index_key ) {
			$meta_key = 'wi_' . $index_key;
			$webinar_data[ $index_key ] = get_post_meta( $webinar_id, $meta_key, true );
		}

		$id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );

		if ( ! empty( $id_to_hash[ $campaign_id ] ) ) {
			$webinar_data['hash_id'] = $id_to_hash[ $campaign_id ];
		}

		return self::webinarignition_apply_field_defaults( webinarignition_array_to_object( $webinar_data ) );
	}

	public static function webinarignition_get_webinar_post_id( $webinar_id ) {
		static $cache = array();
		$webinar_id   = absint( $webinar_id );
		if ( isset( $cache[ $webinar_id ] ) ) {
			return $cache[ $webinar_id ];
		}
		global $wpdb;
		$table = "{$wpdb->prefix}webinarignition";
		// Measured 2026-11-09: the webinar list asked this 977 times per page load (3.5 per row),
		// every time with its own query on the same small table.
		$webinar_post_id = $wpdb->get_var( $wpdb->prepare( "SELECT postID FROM {$table} W WHERE W.ID=%d", array( $webinar_id ) ) );
		$cache[ $webinar_id ] = absint( $webinar_post_id );
		return $cache[ $webinar_id ];
	}

	public static function webinarignition_get_webinar_record_by_id( $webinar_id, $type = 'a_array' ) {
		global $wpdb;
		$table = "{$wpdb->prefix}webinarignition";

		if ( 'object' === $type ) {
			$webinar = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} W WHERE W.ID=%d", array( $webinar_id ) ) );
		} else {
			$webinar = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} W WHERE W.ID=%d", array( $webinar_id ) ), ARRAY_A );
		}

		return $webinar;
	}

	/**
	 * Get currently set locale
	 *
	 * @return string
	 */
	public static function webinarignition_get_current_locale() {
		return function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
	}

	/**
	 * Resolve WP locale string for a campaign (webinar UI language).
	 *
	 * @param object $webinar_data Campaign option object.
	 * @return string Locale like de_DE, or empty string if none.
	 */
	private static function webinarignition_sanitize_locale_string( $locale ) {
		$locale = trim( (string) $locale );
		if ( '' === $locale ) {
			return '';
		}
		if ( function_exists( 'sanitize_locale_name' ) ) {
			$san = call_user_func( 'sanitize_locale_name', $locale );
			return is_string( $san ) && '' !== $san ? $san : $locale;
		}

		return sanitize_text_field( $locale );
	}

	/**
	 * Most widespread shipped locale per base language, for regional fallback.
	 *
	 * Regional locales such as en_ZA, de_CH, pt_AO or es_CL have no translation of
	 * their own. The bare language slug (de, es, pt) has none either, because the
	 * shipped files are named with the full locale. Without this step the campaign
	 * ends up with no translation at all and the UI shows half English.
	 *
	 * Public since 2026-08-05: the agent hand-off receives bare language slugs ("de", "es") from
	 * the public planning page, and sanitize_agent_language_arg() in the capability kernel has to
	 * turn them into a locale WI actually ships a file for. Same map, one place — a second copy in
	 * the kernel would drift the moment a locale is added here.
	 *
	 * @param string $lang Base language slug like de, es, pt.
	 * @return array Candidate locales, most widespread first.
	 */
	public static function webinarignition_locale_regional_fallbacks( $lang ) {
		$primary = array(
			'en' => array( 'en_GB', 'en_US' ),
			'de' => array( 'de_DE' ),
			'es' => array( 'es_ES', 'es_MX' ),
			'pt' => array( 'pt_PT', 'pt_BR' ),
			'fr' => array( 'fr_FR' ),
			'it' => array( 'it_IT' ),
			'nl' => array( 'nl_NL' ),
			'pl' => array( 'pl_PL' ),
			'ru' => array( 'ru_RU' ),
			'tr' => array( 'tr_TR' ),
			'zh' => array( 'zh_CN' ),
			'bg' => array( 'bg_BG' ),
			'hi' => array( 'hi_IN' ),
			'hu' => array( 'hu_HU' ),
			'id' => array( 'id_ID' ),
			'nb' => array( 'nb_NO' ),
			'ro' => array( 'ro_RO' ),
		);

		return isset( $primary[ $lang ] ) ? $primary[ $lang ] : array();
	}

	/**
	 * Die EINE Normalisierung: jeder Sprachwert, der in webinar_lang landet, wird locale-förmig.
	 *
	 * Warum es das braucht (live gemessen 2026-10-03): eine Kampagne mit webinar_lang='en' hat
	 * keinen Katalog — switch_to_locale('en') ist false, das Umschalten scheitert still, und die
	 * Teilnehmer-Seite mischt englische Template-Texte mit deutschen Kampagnen-Texten. WordPress
	 * kennt keinen Locale 'en', nur 'en_US'. Ein blosser Slug taugt an keiner Stelle als Locale.
	 *
	 * Zwei Regeln, eine Quelle:
	 *  1. 'en' → 'en_US' (nicht 'en_GB'!): en_US ist die Quellsprache jeder Zeichenkette und der
	 *     eine immer vorhandene Kern-Katalog — derselbe Sprachstand, kein Regionalwechsel. Bewusst
	 *     VOR der Map, deren 'en'-Eintrag en_GB zuerst nennt. Der Agenten-Pfad
	 *     (agent_language_arg_with_region()) delegiert seit 2026-10-03 hierher, damit auch dort
	 *     aus 'en' kein 'en_GB' wird.
	 *  2. Blosser Slug → seine Landesfassung aus der EINEN Map
	 *     (webinarignition_locale_regional_fallbacks(): de→de_DE, fr→fr_FR, es→es_ES …).
	 *     Sprachen, die WI als blosser Slug ausliefert (ja, el, hr, uk, ur …), haben dort keinen
	 *     Eintrag und bleiben unverändert. Ebenso unangetastet: jede bestehende Locale
	 *     (de_DE, de_DE_formal, es_MX …) — sie trägt bereits '_' und wird nie angefasst.
	 *
	 * Kein .mo-Probe hier: die Normalisierung darf nicht davon abhängen, ob eine Übersetzungsdatei
	 * gerade lokal liegt (sonst würde 'de' in einer Installation ohne Datei zu 'de' und der
	 * Schalter fiele wieder aus — genau der Fehler, den diese Reparatur behebt).
	 *
	 * @param string $lang Sprachwert (blosser Slug oder Locale).
	 * @return string Locale-förmiger Wert, oder '' wenn nichts kam.
	 */
	public static function webinarignition_normalize_language_slug( $lang ) {
		$lang = trim( (string) $lang );
		if ( '' === $lang ) {
			return '';
		}
		$lang = str_replace( '-', '_', $lang );
		if ( false !== strpos( $lang, '_' ) ) {
			// Schon eine Locale (de_DE, es_MX, de_DE_formal, en_GB) — unverändert.
			return $lang;
		}
		if ( 'en' === strtolower( $lang ) ) {
			return 'en_US';
		}
		$fallbacks = self::webinarignition_locale_regional_fallbacks( strtolower( $lang ) );
		if ( ! empty( $fallbacks[0] ) && is_string( $fallbacks[0] ) ) {
			return (string) $fallbacks[0];
		}

		return $lang;
	}

	/**
	 * The locale chain used for translation fallback: exact, base language, most widespread variant.
	 *
	 * Public so other WI code can reuse the one chain instead of inventing a second one. E-001 needs
	 * it for WordPress core's timezone names (continents-cities-<locale>.mo), which are installed per
	 * WP language and are missing for regional locales even when the base language is right there —
	 * measured on staging: de_CH has none, de_DE does.
	 *
	 * @param string $locale Locale like de_CH.
	 * @return string[] Candidates, closest first.
	 */
	public static function webinarignition_locale_variant_chain( $locale ) {
		return self::webinarignition_locale_variants( $locale );
	}

	private static function webinarignition_locale_variants( $locale ) {
		$locale   = trim( (string) $locale );
		$variants = array();
		if ( '' !== $locale ) {
			$variants[] = $locale;
		}

		// Blosser Sprach-Slug ohne Region ('en', 'de') bekommt hier seine EINE Locale-Fassung
		// (en→en_US, de→de_DE …). Ohne diesen Schritt stünde 'en' allein in der Kette, fände
		// keinen Katalog und switch_to_locale() fiele still aus — die Teilnehmer-Seite mischte
		// Sprachen. Bestehende Locales bleiben unverändert (der Normalisierer fasst nichts mit
		// '_' an), also ändert sich an de_DE, de_CH, es_MX … nichts.
		$normalized = self::webinarignition_normalize_language_slug( $locale );
		if ( '' !== $normalized && ! in_array( $normalized, $variants, true ) ) {
			$variants[] = $normalized;
		}

		if ( preg_match( '/^([a-z]{2,3})[-_]/i', $locale, $m ) ) {
			$lang = strtolower( $m[1] );
			if ( ! in_array( $lang, $variants, true ) ) {
				$variants[] = $lang;
			}
			// en_US is the source language of every string, so it never falls back.
			if ( 'en_US' !== $locale ) {
				foreach ( self::webinarignition_locale_regional_fallbacks( $lang ) as $regional ) {
					if ( ! in_array( $regional, $variants, true ) ) {
						$variants[] = $regional;
					}
				}
			}
		}

		return $variants;
	}

	private static function webinarignition_mofile_paths_for_locale_slug( $locale, $text_domain ) {
		return array(
			WP_CONTENT_DIR . '/languages/loco/plugins/' . $text_domain . '-' . $locale . '.mo',
			WEBINARIGNITION_PATH . 'languages/loco/' . $text_domain . '-' . $locale . '.mo',
			WEBINARIGNITION_PATH . 'languages/' . $text_domain . '-' . $locale . '.mo',
			WP_CONTENT_DIR . '/languages/plugins/' . $text_domain . '-' . $locale . '.mo',
		);
	}

	/**
	 * The same list, without the wordpress.org language-pack location.
	 *
	 * The last entry of webinarignition_mofile_paths_for_locale_slug() is the wp.org package
	 * folder. Because WebinarIgnition and the free wp.org plugin share the text domain
	 * `webinar-ignition`, WordPress installs a GlotPress package there under the same file name;
	 * it is older and smaller than the plugin's own catalog (measured live 2026-10-05:
	 * 1318 vs 6236 entries, missing every newer participant-label context string such as
	 * `user_journey\4Webinar Starts In:`). That folder must never win over the relay catalog.
	 * The first three (Loco-managed, then the plugin's own) stay ahead of the relay because they
	 * carry the one thing the relay cannot: wording the host edited himself.
	 *
	 * @param string $locale      Sanitized locale slug.
	 * @param string $text_domain Text domain.
	 * @return string[]
	 */
	private static function webinarignition_mofile_owned_paths_for_locale_slug( $locale, $text_domain ) {
		$paths = self::webinarignition_mofile_paths_for_locale_slug( $locale, $text_domain );
		array_pop( $paths ); // Drop the wp.org language-pack location.
		return $paths;
	}

	/**
	 * Report whether a chosen language is served by a different, translated one.
	 *
	 * Lets the UI say so out loud instead of leaving the host wondering why the
	 * interface speaks a language he did not pick.
	 *
	 * @param string $locale Chosen locale, e.g. en_ZA.
	 * @return array requested, effective, is_fallback, has_translation.
	 */
	public static function webinarignition_locale_fallback_info( $locale ) {
		$requested = self::webinarignition_sanitize_locale_string( $locale );
		$effective = self::webinarignition_resolve_participant_locale( $locale );
		$found     = false;
		if ( '' !== $effective ) {
			foreach ( self::webinarignition_mofile_paths_for_locale_slug( $effective, 'webinar-ignition' ) as $mo_file ) {
				if ( is_readable( $mo_file ) ) {
					$found = true;
					break;
				}
			}
		}

		return array(
			'requested'       => $requested,
			'effective'       => $effective,
			'is_fallback'     => ( '' !== $requested && $effective !== $requested ),
			'has_translation' => $found,
		);
	}

	/**
	 * Human sentence for a language fallback, or empty string when none applies.
	 *
	 * @param string $locale       Chosen locale.
	 * @param array  $translations Optional preloaded wp_get_available_translations().
	 * @return string Translated notice for the host.
	 */
	public static function webinarignition_locale_fallback_notice( $locale, $translations = array() ) {
		$info = self::webinarignition_locale_fallback_info( $locale );
		// E-002, second half: a language WI ships NOTHING for was the one case that got no sentence
		// at all. Measured on staging: all 26 shipped translations are complete (4570 of 4571 POT
		// entries, the one gap being the header, which is not a string), and every regional locale
		// from the brief lands correctly — en_ZA on en_GB, de_CH on de_DE, pt_AO on pt_PT, es_CL on
		// es_ES. But sv_SE resolved to sv_SE, found no file, and said nothing: the host picks
		// Swedish, reads English, and is told why by nobody. English is the last stop by design
		// (wi-loco-all), so the honest thing is to name it. English itself needs no notice — it is
		// the source language of every string.
		if ( empty( $info['has_translation'] ) ) {
			$requested = isset( $info['requested'] ) ? (string) $info['requested'] : '';
			if ( '' === $requested || 0 === strpos( strtolower( $requested ), 'en' ) ) {
				return '';
			}

			return sprintf(
				/* translators: %1$s: language the host chose, named twice. */
				__( 'There is no translation for %1$s yet, so the interface is shown in English. Dates and times still follow %1$s.', 'webinar-ignition' ),
				self::webinarignition_locale_display_name( $requested, $translations )
			);
		}
		if ( empty( $info['is_fallback'] ) ) {
			return '';
		}

		return sprintf(
			/* translators: 1: language the host chose, 2: language actually used. */
			__( 'There is no complete translation for %1$s, so %2$s is used for the interface. Dates and times still follow %1$s.', 'webinar-ignition' ),
			self::webinarignition_locale_display_name( $info['requested'], $translations ),
			self::webinarignition_locale_display_name( $info['effective'], $translations )
		);
	}

	/**
	 * Native language name for a locale, falling back to the raw code.
	 *
	 * @param string $locale       Locale code.
	 * @param array  $translations Optional preloaded wp_get_available_translations().
	 * @return string
	 */
	public static function webinarignition_locale_display_name( $locale, $translations = array() ) {
		$locale = self::webinarignition_sanitize_locale_string( $locale );
		if ( '' === $locale ) {
			return '';
		}
		if ( 'en_US' === $locale ) {
			return __( 'English', 'webinar-ignition' );
		}
		if ( ! empty( $translations[ $locale ]['native_name'] ) ) {
			return (string) $translations[ $locale ]['native_name'];
		}
		// Offline table first (inc/wi-locale-names.php): the same names, no request. The API below
		// stays as the last resort for a code the table does not know, and only in wp-admin — a
		// participant page never waits on api.wordpress.org (measured 2026-11-02: 13 grid items
		// x 2 attempts x 3 s DNS timeout = 90 s, HTTP 000).
		if ( function_exists( 'wi_locale_native_name' ) ) {
			$native = wi_locale_native_name( $locale );
			if ( '' !== $native ) {
				return $native;
			}
		}
		if ( is_admin() ) {
			if ( ! function_exists( 'wp_get_available_translations' ) && file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
				require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			}
			if ( function_exists( 'wp_get_available_translations' ) ) {
				$translations = wp_get_available_translations();
				if ( ! empty( $translations[ $locale ]['native_name'] ) ) {
					return (string) $translations[ $locale ]['native_name'];
				}
			}
		}

		return $locale;
	}

	public static function webinarignition_resolve_participant_locale( $locale ) {
		foreach ( self::webinarignition_locale_variants( $locale ) as $variant ) {
			$san = self::webinarignition_sanitize_locale_string( $variant );
			if ( '' === $san ) {
				continue;
			}
			foreach ( self::webinarignition_mofile_paths_for_locale_slug( $san, 'webinar-ignition' ) as $mo_file ) {
				if ( is_readable( $mo_file ) ) {
					return $san;
				}
			}
		}

		// Keine Übersetzungsdatei gefunden: trotzdem locale-förmig zurückgeben. Ein blosser Slug
		// wie 'en' ist keine Locale und lässt switch_to_locale() ausfallen — 'en_US' ist die
		// Quellsprache und immer vorhanden ('en_US' hat bewusst keine eigene .mo). Bestehende
		// Locales (de_DE, es_MX …) bleiben unverändert.
		$normalized = self::webinarignition_normalize_language_slug( $locale );
		if ( '' !== $normalized ) {
			return self::webinarignition_sanitize_locale_string( $normalized );
		}

		return self::webinarignition_sanitize_locale_string( $locale );
	}

	public static function webinarignition_get_webinar_locale( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}
		$candidate = '';
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$candidate = (string) $webinar_data->webinar_lang;
		} elseif ( ! empty( $webinar_data->settings_language ) ) {
			$candidate = (string) $webinar_data->settings_language;
		}
		if ( 'yes' === $candidate && ! empty( $webinar_data->webinar_lang ) ) {
			$candidate = (string) $webinar_data->webinar_lang;
		}
		$candidate = trim( $candidate );
		if ( '' === $candidate ) {
			return '';
		}

		return self::webinarignition_resolve_participant_locale( $candidate );
	}

	/**
	 * Die Kampagnen-Sprache auf einer Teilnehmer-Fläche durchsetzen (Tobias 2026-09-29).
	 *
	 * Regel: Die Sprache der Teilnehmer-Flächen (Registrierung, Danke-Seite, Live-Raum, Replay,
	 * Countdown) und der Mails ist die Sprache der KAMPAGNE (webinar_lang) — niemals die Sprache
	 * der WordPress-Seite, auf der sie liegt. Ein englisches Webinar auf einer deutschen Seite
	 * bleibt englisch, ein deutsches auf einer englischen Seite deutsch.
	 *
	 * Warum es diesen Helfer gibt: die Flächen-Renderer verlassen sich darauf, dass ihr Aufrufer
	 * die Sprache schon gesetzt hat (webinarignition_template_include() Zeile ~3981 sowie der
	 * Standalone-Room-Pfad). Zwei Wege rufen die Danke-Seite aber VOR bzw. AUSSERHALB dieses
	 * Arms auf (template_include:3637 für ?confirmed&lid über wi_router_try_handle_confirmed_ty,
	 * und die Layout-Builder-Zweige 3682/3713) — dort lief die TY-Seite in der Seitensprache.
	 * Gemessen am Code, nicht geraten: in inc/wi-frontend-functions.php liegen 3682/3713 vor der
	 * Zeile 3981, und inc/lp/class-wi-router-gb.php:135 sowie class-wi-router-hc.php:58 rufen die
	 * TY-Fläche ohne eigenen Locale-Arm.
	 *
	 * Absichtlich idempotent und ohne Besitz-Anmaßung:
	 *  - keine Kampagnen-Sprache → '' , es wird NICHTS gesetzt (die Seitensprache bleibt; nie raten)
	 *  - es ist bereits eine Teilnehmer-Locale gesetzt (Aufrufer, Block-Scope, Host-Werkzeug) →
	 *    sie bleibt unangetastet. Kein Überschreiben mitten im Render, kein zweiter Frame.
	 *  - schon dieselbe Sprache → kein zweiter switch, kein zweites MO-Laden.
	 *
	 * Der Frame bleibt danach stehen (kein restore): eine Seiten-Fläche will die Kampagnen-Sprache
	 * für den Rest ihres Renders — dieselbe Lesart wie der bestehende Arm in
	 * webinarignition_template_include(); Flächen, die ihn selbst paaren, rufen weiterhin
	 * webinarignition_restore_locale().
	 *
	 * @param object $webinar_data Campaign option object.
	 * @return string Nach dem Aufruf aktive Teilnehmer-Locale, oder '' wenn keine gesetzt wurde.
	 */
	public static function webinarignition_arm_participant_campaign_locale( $webinar_data ) {
		if ( '' !== self::$wi_participant_html_locale ) {
			// Ein anderer Rahmen besitzt die Sprache gerade (Seiten-Arm, Block-Scope,
			// Host-Werkzeug) — er bleibt Herr im eigenen Haus, und diese Prüfung steht bewusst
			// zuerst: im Normalfall ist die Seite schon gearmt, dann kostet der Aufruf nichts.
			return self::$wi_participant_html_locale;
		}

		$campaign_locale = self::webinarignition_get_webinar_locale( $webinar_data );
		if ( '' === $campaign_locale ) {
			// Keine Kampagnen-Sprache = keine Aussage: die Seitensprache bleibt (nie raten).
			return '';
		}

		self::webinarignition_set_locale( $webinar_data );
		return self::$wi_participant_html_locale;
	}

	/**
	 * Country for the registration phone field, derived from the webinar's participant
	 * language (webinar_lang, fallback settings_language — same precedence as
	 * webinarignition_get_webinar_locale). Feeds intl-tel-input's data-wi-country
	 * fallback (inc/lp/js/frontend.js): when the ipinfo lookup fails, the phone field
	 * starts on this country instead of the neutral globe. A country is only returned
	 * when the stored language names one — never a guess. The value changes only the
	 * UI's start country, never the server-side wi_normalize_phone_e164().
	 *
	 * @param object $webinar_data Campaign option object.
	 * @return string Two-letter lowercase country code, or '' when not derivable.
	 */
	public static function webinarignition_get_webinar_phone_country( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}

		$locale = '';
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$locale = (string) $webinar_data->webinar_lang;
		} elseif ( ! empty( $webinar_data->settings_language ) ) {
			$locale = (string) $webinar_data->settings_language;
		}
		// settings_language legacy markers ('yes'/'no') carry no locale of their own and
		// very old webinar_lang data may hold 'yes' too — none of them name a country.
		if ( 'yes' === $locale || 'no' === $locale ) {
			return '';
		}

		return self::webinarignition_locale_phone_country_from( $locale );
	}

	/**
	 * Map one stored locale value to an ISO-3166-1 alpha-2 country (lowercase) for the
	 * phone-field default. Only unambiguous values map; everything else returns '' so the
	 * UI keeps the neutral globe state instead of guessing a country.
	 *
	 * Locale values that really occur in webinar_lang / settings_language:
	 *  1. "lang_REGION" / "lang-REGION" (WP-style locale) — the region token IS the
	 *     audience's country/territory: de_DE→de, en_US→us, en_GB→gb, es_MX→mx,
	 *     pt_BR→br, fr_CA→ca, de_CH→ch, nb_NO→no, zh_CN→cn, de_DE_formal→de (the
	 *     _formal suffix sits behind the region and is ignored).
	 *  2. Bare language slug — mapped to the region of the plugin's single shipped
	 *     regional variant, via webinarignition_locale_regional_fallbacks() (one source,
	 *     no second map to drift): de→de (de_DE), fr→fr (fr_FR), it→it, nl→nl, pl→pl,
	 *     ru→ru, tr→tr, zh→cn (zh_CN), bg→bg, hi→in, hu→hu, id→id, nb→no, ro→ro.
	 *     Ships WI a second region for one of these later (e.g. fr_CA), the bare slug
	 *     becomes ambiguous and automatically maps to '' again.
	 *  3. Deliberately NO country (a guess, so the field stays neutral): bare 'en'
	 *     (WI ships en_GB and en_US, audience global), bare 'es' (es_ES/es_MX), bare
	 *     'pt' (pt_PT/pt_BR), and the bare-slug-only translations without any region
	 *     (af, el, hr, ja, uk, ur, ...).
	 *
	 * @param string $locale Raw stored locale value.
	 * @return string Two-letter lowercase country code, or '' when not derivable.
	 */
	public static function webinarignition_locale_phone_country_from( $locale ) {
		$locale = trim( (string) $locale );
		if ( '' === $locale || 'yes' === $locale || 'no' === $locale ) {
			return '';
		}

		$country = '';

		// WP-style locale with region: de_DE, en_US, nb_NO, de_DE_formal, ...
		if ( preg_match( '/^[a-z]{2,3}[_-]([a-z]{2})(?:[_-]|$)/i', $locale, $region_m ) ) {
			$country = strtolower( $region_m[1] );
		} else {
			// Bare language slug: only languages with exactly ONE shipped regional variant
			// are unambiguous in the plugin context (see docblock rule 2).
			$lang = strtolower( $locale );
			if ( 1 === preg_match( '/^[a-z]{2,3}$/', $lang ) ) {
				$fallbacks = self::webinarignition_locale_regional_fallbacks( $lang );
				if ( 1 === count( $fallbacks )
					&& preg_match( '/_([a-z]{2})$/i', (string) $fallbacks[0], $region_m ) ) {
					$country = strtolower( $region_m[1] );
				}
			}
		}

		// Extensibility: a host/theme may pin or correct the country per raw locale. The
		// boundary contract stays: '' or a well-formed two-letter code, never anything else.
		$country = apply_filters( 'wi_webinar_lang_phone_country', $country, $locale );

		return ( is_string( $country ) && 1 === preg_match( '/^[a-z]{2}$/', $country ) ) ? $country : '';
	}

	/**
	 * Resolve wp-admin webinar dashboard UI locale (per-campaign settings language).
	 *
	 * @param object $webinar_data Campaign option object.
	 * @return string Locale like es_ES, or empty string if none.
	 */
	public static function webinarignition_get_admin_webinar_locale( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}

		$settings_language = isset( $webinar_data->settings_language ) ? trim( (string) $webinar_data->settings_language ) : '';

		if ( 'no' === $settings_language ) {
			return self::webinarignition_resolve_participant_locale( self::webinarignition_get_current_locale() );
		}

		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$webinar_lang = trim( (string) $webinar_data->webinar_lang );
			if ( '' !== $webinar_lang && 'yes' !== $webinar_lang ) {
				return self::webinarignition_resolve_participant_locale( $webinar_lang );
			}
		}

		if ( 'yes' === $settings_language && ! empty( $webinar_data->webinar_lang ) ) {
			return self::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang );
		}

		if ( '' !== $settings_language && 'yes' !== $settings_language && 'no' !== $settings_language ) {
			return self::webinarignition_resolve_participant_locale( $settings_language );
		}

		return self::webinarignition_get_webinar_locale( $webinar_data );
	}

	/**
	 * Persist settings_language as a locale code aligned with webinar_lang (legacy no skipped).
	 *
	 * @param string $settings_language Raw POST value (yes/no/locale).
	 * @param string $webinar_lang      Resolved webinar language.
	 * @return string Locale code to store.
	 */
	public static function webinarignition_resolve_settings_language_for_save( $settings_language, $webinar_lang ) {
		$settings_language = trim( (string) $settings_language );
		$webinar_lang      = trim( (string) $webinar_lang );

		if ( 'no' === $settings_language ) {
			return self::webinarignition_resolve_participant_locale( self::webinarignition_get_current_locale() );
		}

		if ( '' === $settings_language || 'yes' === $settings_language ) {
			if ( '' !== $webinar_lang ) {
				return self::webinarignition_resolve_participant_locale( $webinar_lang );
			}
			return self::webinarignition_resolve_participant_locale( self::webinarignition_get_current_locale() );
		}

		return self::webinarignition_resolve_participant_locale( $settings_language );
	}

	/**
	 * One-time self-heal: legacy yes/empty/mismatch → resolved webinar_lang (skip explicit no).
	 *
	 * @param object $webinar_data Campaign option object.
	 * @param int    $id           Campaign ID.
	 * @return object
	 */
	private static function webinarignition_normalize_admin_settings_language( $webinar_data, $id ) {
		$settings_language = isset( $webinar_data->settings_language ) ? trim( (string) $webinar_data->settings_language ) : '';
		$webinar_lang      = ! empty( $webinar_data->webinar_lang ) ? trim( (string) $webinar_data->webinar_lang ) : '';

		if ( 'no' === $settings_language || '' === $webinar_lang ) {
			return $webinar_data;
		}

		$resolved_lang = self::webinarignition_resolve_participant_locale( $webinar_lang );
		$needs_save    = false;

		if ( in_array( $settings_language, array( 'yes', '' ), true ) ) {
			if ( $settings_language !== $resolved_lang ) {
				$webinar_data->settings_language = $resolved_lang;
				$needs_save                      = true;
			}
		} else {
			$resolved_settings = self::webinarignition_resolve_participant_locale( $settings_language );
			if ( $resolved_settings !== $resolved_lang ) {
				$webinar_data->settings_language = $resolved_lang;
				$needs_save                      = true;
			}
		}

		if ( $needs_save ) {
			update_option( 'webinarignition_campaign_' . (int) $id, $webinar_data, false );
		}

		return $webinar_data;
	}

	/**
	 * No-op: the wp-admin UI (webinar settings, dashboard, editor, preflight) follows the WP
	 * standard USER locale, not the campaign language (THEMA-wi-wp-standard-sprache, Tobias).
	 *
	 * This used to force the whole admin screen into the campaign's "settings language"
	 * (webinarignition_get_admin_webinar_locale) — that coercion is the "eins zu viel" that is
	 * removed. The campaign language still governs participant surfaces and mails, which render
	 * through webinarignition_set_locale() on their own (email-body previews etc.).
	 *
	 * The signature stays for compatibility: existing callers (UI/index.php, wi-admin-functions.php,
	 * class-admin-scripts.php, wi-preflight-check.php) arm here and restore in their own function.
	 * A restore_locale() without a matching frame is a no-op under the ownership rule (P-A), so
	 * their paired restore stays harmless.
	 *
	 * @param object $webinar_data Campaign option object (unused).
	 */
	public static function webinarignition_arm_admin_dashboard_locale( $webinar_data ) {
		self::$wi_forced_admin_dashboard_locale = '';
	}

	/**
	 * @return string
	 */
	public static function webinarignition_get_forced_admin_dashboard_locale() {
		return self::$wi_forced_admin_dashboard_locale;
	}

	/**
	 * @param string $locale   Locale candidate.
	 * @param string $domain   Text domain.
	 * @return string
	 */
	public static function webinarignition_filter_admin_dashboard_plugin_locale( $locale, $domain ) {
		if ( 'webinar-ignition' !== $domain ) {
			return $locale;
		}
		if ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) {
			return self::$wi_forced_admin_dashboard_locale;
		}
		if ( '' !== self::$wi_participant_html_locale ) {
			return self::$wi_participant_html_locale;
		}
		return $locale;
	}

	/**
	 * Force webinar-ignition MO path while admin dashboard locale is armed (WP 6.5+ JIT + Loco).
	 *
	 * @param string|false $file   MO file path.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale slug.
	 * @return string|false
	 */
	public static function webinarignition_filter_admin_dashboard_translation_file( $file, $domain, $locale ) {
		if ( 'webinar-ignition' !== $domain ) {
			return $file;
		}
		if ( self::$wi_block_locale_file_allow ) {
			// #ZWEITER-BLOCK-ERBT: a foreign block loads its own MO while the page locale stays armed.
			return $file;
		}
		$forced = '';
		if ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) {
			$forced = self::$wi_forced_admin_dashboard_locale;
		} elseif ( '' !== self::$wi_participant_html_locale ) {
			$forced = self::$wi_participant_html_locale;
		}
		if ( '' === $forced ) {
			return $file;
		}
		$mo_file = self::webinarignition_get_mofile_for_locale( $forced, $domain );
		if ( '' !== $mo_file ) {
			return $mo_file;
		}
		return $file;
	}

	public static function webinarignition_get_mofile_for_locale( $locale, $text_domain = 'webinar-ignition' ) {
		foreach ( self::webinarignition_locale_variants( $locale ) as $variant ) {
			$san = self::webinarignition_sanitize_locale_string( $variant );
			if ( '' === $san ) {
				continue;
			}
			// A HOST-OWNED or PLUGIN-OWNED file always wins, because it is the one thing the
			// relay catalog cannot express: a translation the host edited himself (Loco) or a
			// .mo the plugin itself ships. Those are the first three locations only.
			foreach ( self::webinarignition_mofile_owned_paths_for_locale_slug( $san, $text_domain ) as $mo_file ) {
				if ( is_readable( $mo_file ) ) {
					return $mo_file;
				}
			}
			// Language on-demand (A, 2026-09-19): .mo is no longer shipped. Fetch the first
			// matching variant once from the relay and return the cached path, so participant
			// pages, room and mails keep their campaign language instead of falling back.
			//
			// The relay catalog is AUTHORITATIVE over a wordpress.org language pack (Tobias
			// 2026-10-05, Michael): wp-content/languages/plugins/<domain>-<locale>.mo is a
			// GlotPress package for the FREE plugin's slug — it is both older and smaller than
			// the plugin's own catalog (measured live 2026-10-05: 1318 vs 6236 entries, without
			// the participant-label context strings). Because our domain is the same slug, that
			// stale package used to win the lookup and the thank-you page fell back to English
			// although the campaign language was German. Asking the relay FIRST closes that hole
			// without touching a host's own Loco translation above.
			if ( function_exists( 'wi_l10n_ensure' ) ) {
				$relay_mo = wi_l10n_ensure( $text_domain, $san );
				if ( '' !== $relay_mo && is_readable( $relay_mo ) ) {
					return $relay_mo;
				}
			}
			// Relay unreachable or no catalogue for this locale. Do NOT fall back to a
			// WordPress-managed pack: wp-content/languages/plugins/<domain>-<locale>.mo is a
			// wordpress.org package for the same slug, it is older and smaller than our catalogue
			// (measured live 2026-10-05: 1318 vs 6236 entries) and it leaves the page half
			// translated, which is worse than English (Tobias 2026-11-02: "100 Prozent oder
			// Englisch, nie ein fremder Rest"). The three host- and plugin-owned locations were
			// already checked at the top of this loop, so nothing the host wrote himself is lost.
			// Returning '' keeps the English source strings; the next request retries in 30 s.
			if ( function_exists( 'wi_l10n_mark_waiting' ) ) {
				wi_l10n_mark_waiting( $text_domain, $san );
			}
		}

		return '';
	}

	/**
	 * Load the participant translation for a campaign language, without ever destroying the one already loaded.
	 *
	 * E-118: 36 call sites built the MO path by hand —
	 * unload_textdomain( 'webinar-ignition' ) followed by
	 * load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $lang . '.mo' ).
	 * For a regional locale that file does not exist (hr_HR, de_AT, de_CH, es_CL), and for a language
	 * WI ships nothing for (cs_CZ) there is no file at all. Because the unload ran BEFORE the failing
	 * load, the translation that was correctly in place a moment earlier was gone too, and the
	 * participant read English although we do ship his language.
	 *
	 * That is why the unload belongs INSIDE the guard: nothing is touched unless a readable MO file
	 * was actually resolved. Falling back to English is a legitimate result; wiping a loaded
	 * translation on the way there is not.
	 *
	 * This helper does not switch the locale — switch_to_locale()/restore_previous_locale() stay
	 * where the caller had them.
	 *
	 * The unload MUST stay unreloadable (no second argument). Since WP 6.5 the WP_Translation_Controller
	 * keeps a LIST of files per (locale, text domain) and locate_translation() answers with the one that
	 * was loaded FIRST. unload_textdomain( $domain, true ) skips the controller's own unload, so the
	 * earlier file stays in that list and keeps winning. Measured on staging: campaign hr_HR rendered,
	 * then campaign en_GB in the same request still read "Dodaj u Google kalendar". One cron tick walks
	 * every campaign (schedule_notifications.php), so the second host's participant would receive a mail
	 * in the first host's language. The plain unload empties the list, which is what the hand-built call
	 * sites did before E-118 and what keeps "last one wins" intact.
	 *
	 * @param string $lang        Campaign language, e.g. de_AT or the bare slug de.
	 * @param string $text_domain Text domain to load.
	 * @return string Effective locale actually loaded, or '' when nothing was loaded.
	 */
	public static function webinarignition_load_participant_textdomain( $lang, $text_domain = 'webinar-ignition' ) {
		$locale = self::webinarignition_resolve_participant_locale( (string) $lang );
		$mo     = self::webinarignition_get_mofile_for_locale( $locale, $text_domain );
		if ( '' !== $mo && is_readable( $mo ) ) {
			unload_textdomain( $text_domain );
			load_textdomain( $text_domain, $mo );
			return $locale;
		}

		// No catalog for this language: the SOURCE strings are the answer (Grundsatz 6, Tobias
		// 2026-11-08: "100 % oder Englisch, nie ein fremder Rest"). That only works if no other
		// language is still loaded — before this, the previous block's or the page arm's catalog
		// stayed in memory and answered for this one. Measured on page 6519: the en_US block
		// printed the German "Pflichtfelder ausfüllen *" while everything around it was English.
		//
		// $reloadable = true, so the just-in-time loader can still take over for the locale that
		// is active now; a plain unload would block that for the rest of the request.
		if ( '' !== $locale ) {
			unload_textdomain( $text_domain, true );
		}

		return '';
	}

	/**
	 * Resolve locale for core time-unit strings (human_time_diff uses determine_locale + default domain).
	 *
	 * @param object|null $webinar_data Optional campaign object.
	 * @return string
	 */
	private static function webinarignition_resolve_human_time_diff_locale( $webinar_data = null ) {
		if ( is_object( $webinar_data ) && ! is_admin() ) {
			// Front end: "X days ago" inside a participant surface follows the campaign language.
			$locale = self::webinarignition_get_webinar_locale( $webinar_data );
			if ( '' !== $locale ) {
				return $locale;
			}
		}
		// Admin (WP-Standard, THEMA-wi-wp-standard-sprache): "X days ago" in admin reports and
		// the preflight UI follows the USER locale — no campaign-language coercion.
		if ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) {
			return self::$wi_forced_admin_dashboard_locale;
		}
		if ( '' !== self::$wi_participant_html_locale ) {
			return self::$wi_participant_html_locale;
		}
		return '';
	}

	/**
	 * human_time_diff aligned with webinar/admin/participant locale (core "days"/"seconds" units).
	 *
	 * @param int         $from         Unix timestamp.
	 * @param int         $to           Unix timestamp; 0 = now.
	 * @param object|null $webinar_data Optional campaign object.
	 * @return string
	 */
	public static function webinarignition_human_time_diff( $from, $to = 0, $webinar_data = null ) {
		$from = absint( $from );
		$to   = $to < 1 ? time() : absint( $to );
		$locale = self::webinarignition_resolve_human_time_diff_locale( $webinar_data );
		if ( '' === $locale ) {
			return human_time_diff( $from, $to );
		}
		$lock_locale = function () use ( $locale ) {
			return $locale;
		};
		add_filter( 'determine_locale', $lock_locale, 99999 );
		if ( function_exists( 'load_default_textdomain' ) ) {
			load_default_textdomain( $locale );
		}
		$diff = human_time_diff( $from, $to );
		remove_filter( 'determine_locale', $lock_locale, 99999 );
		return $diff;
	}

	/**
	 * Load the WordPress core catalog for a locale after switch_to_locale() declined.
	 *
	 * switch_to_locale() returns false as soon as a determine_locale filter already reports
	 * the target locale — which our own participant filter does. WordPress then skips the
	 * load, so $wp_locale keeps the previous month and weekday names. Loading the core
	 * catalog is not enough on its own: $wp_locale is an already built object and has to be
	 * rebuilt to pick the names up.
	 *
	 * @param string $locale Target locale, e.g. de_DE.
	 * @return bool True when the core catalog was switched and can be unwound.
	 */
	public static function webinarignition_push_core_locale( $locale ) {
		$locale = (string) $locale;
		if ( '' === $locale || ! function_exists( 'load_default_textdomain' ) || ! class_exists( 'WP_Locale' ) ) {
			return false;
		}

		$previous = '' !== self::$wi_core_locale_active
			? self::$wi_core_locale_active
			: ( function_exists( 'get_locale' ) ? get_locale() : '' );
		if ( $previous === $locale ) {
			return false;
		}

		if ( ! load_default_textdomain( $locale ) ) {
			// 13 of our 26 languages have no WordPress core package. load_default_textdomain()
			// unloads before it tries, so put the previous catalog back instead of leaving
			// the request with less than it had.
			load_default_textdomain( $previous );
			$GLOBALS['wp_locale'] = new WP_Locale();
			return false;
		}

		self::$wi_core_locale_stack[] = $previous;
		self::$wi_core_locale_active  = $locale;
		$GLOBALS['wp_locale']         = new WP_Locale();

		return true;
	}

	/**
	 * Put the WordPress core catalog back the way webinarignition_push_core_locale() found it.
	 *
	 * @return bool True when a catalog was unwound.
	 */
	public static function webinarignition_pop_core_locale() {
		if ( empty( self::$wi_core_locale_stack ) || ! function_exists( 'load_default_textdomain' ) || ! class_exists( 'WP_Locale' ) ) {
			return false;
		}

		$previous = (string) array_pop( self::$wi_core_locale_stack );
		// A failed load still unloads first, so English source strings take over — which is
		// exactly right when going back to a locale without a core package (en_US has none).
		load_default_textdomain( $previous );
		self::$wi_core_locale_active = $previous;
		$GLOBALS['wp_locale']        = new WP_Locale();

		return true;
	}

	/**
	 * Identity of the scope that is calling set_locale()/restore_locale().
	 *
	 * The record of how the *calling* function was entered stays the same for that whole call, so
	 * a set_locale() and the restore_locale() that belongs to it produce the same key, while a
	 * different function — or a partial included from somewhere else — produces a different one.
	 * That is what lets restore_locale() find its own stack frame instead of a stranger's.
	 *
	 * @return string
	 */
	private static function wi_locale_scope_key() {
		// 0 = this helper, 1 = set_locale()/restore_locale(), 2 = the scope that called it.
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 3 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- scope identity, not debug output.
		if ( isset( $trace[2] ) ) {
			$class = isset( $trace[2]['class'] ) ? $trace[2]['class'] : '';
			$func  = isset( $trace[2]['function'] ) ? $trace[2]['function'] : '';
			$file  = isset( $trace[2]['file'] ) ? $trace[2]['file'] : '';
			$line  = isset( $trace[2]['line'] ) ? (int) $trace[2]['line'] : 0;
			return $class . '::' . $func . '@' . $file . ':' . $line;
		}
		return 'global@' . ( isset( $trace[1]['file'] ) ? $trace[1]['file'] : '' );
	}

	/**
	 * Set locale based on webinar
	 *
	 * @param obj    $webinar_data The webinar data.
	 * @param string $scope_key    Optional owner of the stack frame. Helpers that call this on
	 *                             behalf of their own caller (webinarignition_arm_admin_dashboard_locale())
	 *                             pass their caller's key, so that caller's restore_locale() pairs up.
	 */
	public static function webinarignition_set_locale( $webinar_data, $scope_key = null ) {
		$text_domain = 'webinar-ignition';

		// Every call pushes exactly one frame — also the early return below. A frame that
		// changed nothing makes its own restore_locale() a no-op; without it that restore would
		// take the frame of a stranger and hand back a language nobody asked for. 'switched'
		// records whether THIS frame made a native switch, so restore_locale() can unwind only
		// its own (P-A: nur der eigene Frame nimmt zurück — THEMA-wi-locale-globalprinzip.md).
		$frame = array(
			'previous' => self::$wi_participant_html_locale,
			'scope'    => null === $scope_key ? self::wi_locale_scope_key() : (string) $scope_key,
			'switched' => false,
		);

		$effective = is_admin()
			? self::webinarignition_get_admin_webinar_locale( $webinar_data )
			: self::webinarignition_get_webinar_locale( $webinar_data );

		// The frame remembers what was active, so the matching webinarignition_restore_locale()
		// can put it back. Without it the campaign that just finished keeps answering
		// determine_locale() for everything rendered before the next campaign starts — a loop
		// over campaigns (mail run, grid) then writes one host's language into another host's gap.
		if ( '' === $effective ) {
			self::$wi_participant_html_locale_stack[] = $frame;
			self::$wi_participant_html_locale        = '';
			return;
		}

		// Every surface renders in the language of ITS campaign. A block, grid card or reg form
		// of a campaign that is not the one the page is linked to ("foreign") used to only load
		// its own MO and never switch the request locale — its strings then fell back to the page
		// language (measured: evergreen reg form on a page linked to de_DE rendered German; grid
		// cards on a linked page spoke the page language). The paired restore_locale() in the
		// same scope brings the page language back after the surface, so switching here is safe
		// and each surface keeps its own language. See THEMA-wi-locale-globalprinzip.md.
		$current_locale = function_exists( 'get_locale' ) ? get_locale() : self::webinarignition_get_current_locale();
		if ( $current_locale !== $effective && function_exists( 'switch_to_locale' ) ) {
			$frame['switched'] = (bool) switch_to_locale( $effective );
			if ( ! $frame['switched'] ) {
				// WordPress kennt die Wunsch-Locale nicht (kein Sprachpaket installiert — der
				// Grund, warum switch_to_locale('en') false war). Statt still zu scheitern die
				// Landesfassung probieren: die GELADENE Übersetzung ($effective) bleibt dieselbe,
				// es ändert sich nur das native Locale (Kern-Texte, determine_locale()). Der
				// Teilnehmer-Ablauf spricht damit weiter die Kampagnen-Sprache.
				foreach ( self::webinarignition_locale_variant_chain( $effective ) as $candidate ) {
					if ( '' === $candidate || $candidate === $effective || $candidate === $current_locale ) {
						continue;
					}
					if ( switch_to_locale( $candidate ) ) {
						$frame['switched'] = true;
						break;
					}
				}
			}
			// No core-catalog fallback here on purpose. 41 places call set_locale() but only 29
			// call restore_locale() — a surface whose render is not paired leaves its frame on
			// top and the page language armed, which is what a participant page wants. Forcing
			// the core catalog here would never be unwound and would repaint the whole page
			// (theme, search, comments) in the campaign language. Callers that need month and
			// weekday names pair the two helpers themselves — see ty-ticket-date.php.
		}

		self::$wi_participant_html_locale_stack[] = $frame;
		self::$wi_participant_html_locale        = $effective;

		// webinarignition_load_participant_textdomain() unloads the plain way (no second argument),
		// so the WP_Translation_Controller list is emptied before the load and the block currently
		// being rendered is the one that answers — "last one wins" for the second campaign block.
		if ( '' !== self::webinarignition_load_participant_textdomain( $effective, $text_domain ) && function_exists( 'load_plugin_textdomain' ) && ( ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) || ( ! is_admin() && '' !== self::$wi_participant_html_locale ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && '' !== self::$wi_participant_html_locale ) ) ) {
			load_plugin_textdomain( $text_domain, false, dirname( plugin_basename( WEBINARIGNITION_PLUGIN_FILE ) ) . '/languages' );
		}
	}

	/**
	 * Restore webinar locale if changed previously
	 *
	 * @param obj $webinar_data The webinar data.
	 */
	public static function webinarignition_restore_locale( $webinar_data ) {
		self::$wi_forced_admin_dashboard_locale = '';

		// Whoever pushes, pops — and only its own frame. Setters that never restore (the optin
		// section free branch, the page primer) leave their frame on top; it opened inside this
		// scope, so it goes away with this scope, but its remembered value is never handed back.
		$own_index = -1;
		$own_scope = self::wi_locale_scope_key();
		for ( $i = count( self::$wi_participant_html_locale_stack ) - 1; $i >= 0; $i-- ) {
			if ( isset( self::$wi_participant_html_locale_stack[ $i ]['scope'] ) && $own_scope === self::$wi_participant_html_locale_stack[ $i ]['scope'] ) {
				$own_index = $i;
				break;
			}
		}

		if ( $own_index < 0 ) {
			// No frame of this scope: nothing of ours was set, so nothing is taken back. In
			// particular the armed $wi_participant_html_locale is LEFT ALONE — a straggler
			// restore without a matching set (evergreen date partial custom-dates.php, builder
			// sweep) must not overwrite the locale a surrounding surface render has armed, and
			// must not pop a native switch it never made (measured C-1/C-2: evergreen form fell
			// back to the page language because such a straggler restore clobbered the arm).
			return;
		}

		$own_frame = self::$wi_participant_html_locale_stack[ $own_index ];
		array_splice( self::$wi_participant_html_locale_stack, $own_index );

		$previous_html_locale = isset( $own_frame['previous'] ) ? (string) $own_frame['previous'] : '';
		// Put back the value that was active when the matching set_locale() ran. '' means
		// nothing of ours was armed then; whatever armed the page (page prime) keeps holding,
		// so a surface restore never drops a linked page below its own language.
		self::$wi_participant_html_locale = $previous_html_locale;

		// Ownership (P-A): only unwind the native switch THIS frame itself made. No global
		// depth sweep — popping because some other scope happened to switch is what made a
		// second surface speak the first surface's language or pop the wrong native level.
		if ( ! empty( $own_frame['switched'] ) && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		// Deliberately no webinarignition_pop_core_locale() here: restore_locale() is called in
		// places that never called set_locale(), so popping here would steal the entry of whoever
		// pushed. Whoever pushes, pops.

		$text_domain = 'webinar-ignition';
		$mo_file     = self::webinarignition_get_mofile_for_locale( self::webinarignition_get_current_locale(), $text_domain );
		if ( '' !== $mo_file ) {
			// Unreloadable on purpose — see webinarignition_set_locale() above.
			unload_textdomain( $text_domain );
			load_textdomain( $text_domain, $mo_file );
		}
	}

	/**
	 * Enter the campaign locale for the duration of one [wi_webinar_block] render.
	 *
	 * Per-block locale isolation (THEMA-wi-mehrere-reg-formulare-sprache, Weg A): every block
	 * must render its strings in the language of ITS campaign — no matter how many other blocks
	 * share the page or which campaign the page itself is linked to. WordPress resolves
	 * translations by determine_locale(), so a genuine switch is required: a temporary MO load
	 * alone is overwritten by the next just-in-time load, which the armed participant filter
	 * (load_translation_file) then rewrites back to the page locale. Measured on staging: a page
	 * linked to a de_DE campaign rendered its en_GB/fr_FR second and third blocks in German.
	 *
	 * Deliberately separate from set_locale()/restore_locale() and the scope-keyed stack: this is
	 * the block path's own switch, opened and closed here, so mail, grid and admin flows keep
	 * their existing behaviour. The render also arms $wi_participant_html_locale to the block
	 * locale (the determine_locale / load_translation_file filters read it) and the returned
	 * callback restores the previous value, so the page around the block keeps its own language.
	 *
	 * @param object $webinar_data Campaign data object.
	 * @return callable|null Restore callback, or null when no locale change was needed.
	 */
	public static function webinarignition_enter_block_locale( $webinar_data ) {
		$text_domain  = 'webinar-ignition';
		$block_locale = self::webinarignition_get_webinar_locale( $webinar_data );
		if ( '' === $block_locale ) {
			return null;
		}

		$previous_participant_locale = self::$wi_participant_html_locale;
		$did_switch                  = false;
		// Compare against the filtered current locale: switch_to_locale() itself compares
		// determine_locale(), which our filter above already returns as the armed participant
		// locale — so this check is exactly the one switch_to_locale() will make.
		$current_locale = self::webinarignition_get_current_locale();
		if ( $current_locale !== $block_locale && function_exists( 'switch_to_locale' ) ) {
			$did_switch = (bool) switch_to_locale( $block_locale );
		}

		self::$wi_participant_html_locale = $block_locale;

		// The block renders under its own bypass so every just-in-time load inside this block
		// passes the block MO through instead of being rewritten to the armed page locale.
		self::$wi_block_locale_file_allow = true;
		self::webinarignition_load_participant_textdomain( $block_locale, $text_domain );
		self::$wi_block_locale_file_allow = false;


		return function () use ( $previous_participant_locale, $did_switch, $text_domain ) {
			self::$wi_participant_html_locale = $previous_participant_locale;
			if ( $did_switch && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
			// End in exactly the state the block found, through the same loader that opened it.
			// With a previous locale its catalog comes back; without one (no page arm) nothing
			// stays loaded, so the page around the block answers in the request's own language
			// and never inherits the block's (Grundsatz 6, page 6519 measured 2026-11-08).
			self::webinarignition_load_participant_textdomain( (string) $previous_participant_locale, $text_domain );
			if ( '' === (string) $previous_participant_locale ) {
				unload_textdomain( $text_domain, true );
			}
		};
	}

	/**
	 * Enter an explicit locale for the duration of one host-only block on a participant page.
	 *
	 * Sibling of webinarignition_enter_block_locale(), but for a locale that is NOT the campaign's:
	 * the webinar room renders in the campaign language (armed via set_locale()), while the host
	 * tools inside it must speak the WP user locale (THEMA-wi-wp-standard-sprache, §35). Same
	 * mechanics as the block helper: the armed participant locale is the value the
	 * determine_locale()/load_translation_file filters hand out, so it has to be pointed at the
	 * host locale for the block — a plain switch_to_locale() alone is overruled by those filters.
	 *
	 * Returns a restore callback (or null when nothing changes, i.e. the locale is already active),
	 * so the caller decides when the host block ends and the participant language resumes.
	 *
	 * @param string $locale Target locale, e.g. get_user_locale().
	 * @return callable|null Restore callback, or null when no locale change was needed.
	 */
	public static function webinarignition_enter_locale( $locale ) {
		$text_domain = 'webinar-ignition';
		$locale      = self::webinarignition_resolve_participant_locale( (string) $locale );
		if ( '' === $locale ) {
			return null;
		}

		$current_locale = self::webinarignition_get_current_locale();
		if ( $current_locale === $locale ) {
			return null;
		}

		$previous_participant_locale = self::$wi_participant_html_locale;
		$did_switch                  = false;
		if ( function_exists( 'switch_to_locale' ) ) {
			$did_switch = (bool) switch_to_locale( $locale );
		}

		self::$wi_participant_html_locale = $locale;

		// Same bypass as the block helper: every just-in-time load inside this scope passes the
		// host MO through instead of being rewritten to the armed page (campaign) locale.
		self::$wi_block_locale_file_allow = true;
		self::webinarignition_load_participant_textdomain( $locale, $text_domain );
		self::$wi_block_locale_file_allow = false;

		return function () use ( $previous_participant_locale, $did_switch, $text_domain ) {
			self::$wi_participant_html_locale = $previous_participant_locale;
			if ( $did_switch && function_exists( 'restore_previous_locale' ) ) {
				restore_previous_locale();
			}
			$mo_file = self::webinarignition_get_mofile_for_locale( $previous_participant_locale, $text_domain );
			if ( '' !== $previous_participant_locale && '' !== $mo_file && is_readable( $mo_file ) ) {
				unload_textdomain( $text_domain );
				load_textdomain( $text_domain, $mo_file );
			}
		};
	}

	/**
	 * Pass webinar hash_ID and get numeric ID
	 *
	 * @param int $id The webinar id.
	 *
	 * @return false|mixed
	 */
	public static function webinarignition_is_webinar_id_protected( $id ) {
		$hash_to_id = get_option( 'webinarignition_map_campaign_hash_to_id', array() );

		if ( ! empty( $hash_to_id[ $id ] ) ) {
			return $hash_to_id[ $id ];
		}

		return false;
	}

	public static function webinarignition_is_webinar_public( $webinar_data ) {
		// Encoded webinar id (`hash_id`) is always required in URLs — the `protected_webinar_id` toggle was removed.
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return true;
		}

		return false;
	}

	public static function webinarignition_maybe_redirect_to_custom_page( $webinar_data, $lid, $page ) {
		$custom_id = false;

		if ( 'countdown' === $page ) {
			if ( ! empty( $webinar_data->custom_countdown_page ) && ! empty( get_post( $webinar_data->custom_countdown_page ) ) ) {
				$custom_id = $webinar_data->custom_countdown_page;
			}
		} elseif ( 'webinar' === $page ) {
			if ( ! empty( $webinar_data->custom_webinar_page ) && ! empty( get_post( $webinar_data->custom_webinar_page ) ) ) {
				$custom_id = $webinar_data->custom_webinar_page;
			}
		} elseif ( 'closed' === $page ) {
			if ( ! empty( $webinar_data->custom_closed_page ) && ! empty( get_post( $webinar_data->custom_closed_page ) ) ) {
				$custom_id = $webinar_data->custom_closed_page;
			}
		} elseif ( 'replay' === $page ) {
			if ( ! empty( $webinar_data->custom_replay_page ) && ! empty( get_post( $webinar_data->custom_replay_page ) ) ) {
				$custom_id = $webinar_data->custom_replay_page;
			}
		} elseif ( 'thankyou' === $page ) {
			if ( ! empty( $webinar_data->custom_thankyou_page ) && ! empty( get_post( $webinar_data->custom_thankyou_page ) ) ) {
				if(!array_key_exists('googlecalendarA', $_GET) && !array_key_exists('googlecalendar', $_GET) && !array_key_exists('icsA', $_GET) && !array_key_exists('ics', $_GET)){
					$custom_id = $webinar_data->custom_thankyou_page;
				}
			}
		}//end if

		if ( ! empty( $custom_id ) ) {
			$webinar_url = get_permalink( $custom_id );
			if ( $webinar_url ) {

				$webinar_url = add_query_arg( array( 'lid' => $lid ), $webinar_url );

				wp_safe_redirect( $webinar_url );
			}
		}
	}

	/**
	 * Get translated field label or placeholder text for WebinarIgnition fields.
	 *
	 * @param string $field_name The field key (e.g., 'optEmail', 'optPhone', 'optName', 'optLName').
	 * @param string $applang    (Optional) Locale/language code (e.g., 'de_DE', 'fr_FR').
	 * @param bool   $placeholder (Optional) Pass true to get translated placeholder text.
	 *                            If false (default), returns the translated field label.
	 *
	 * Example:
	 * webinarignition_ar_field_translated_name( 'optEmail', 'de_DE' );        // returns "Email" in German
	 * webinarignition_ar_field_translated_name( 'optEmail', 'de_DE', true ); // returns "Enter your email" in German
	 *
	 * @return string Translated label or placeholder text for the requested field.
	 */

	public static function webinarignition_ar_field_translated_name( $field_name, $applang = '', $placeholder = false ) {
		// Since WP 6.5 the translation controller keys every loaded file by the CURRENT locale, so
		// the campaign locale has to be the current one while the four strings below are read.
		// The old code got there with switch_to_locale(), which fails silently for the 13 of our
		// 26 languages WordPress ships no core package for — en_GB, fr_FR, nl_NL, pl_PL and pt_BR
		// then wrote the host's own language into the campaign ("Vorname eingeben" on an English
		// registration page). Locking determine_locale() instead is the same trick
		// webinarignition_human_time_diff() uses and needs no core package: measured on staging
		// against all 26 shipped catalogues, 0 of 52 wrong.
		//
		// Once our own catalogue for that locale is loaded, the four strings are fixed for the rest
		// of the request, so one lookup per locale and form is enough. That matters: a CSV import
		// calls this 18 times per row (callback.php 3457-3524, 3756-3768) and the registration form
		// 9 times per view — measured 80 ms per row without the cache, 0.22 ms with it, against
		// 1.9 ms for the old code.
		//
		// The condition is load-bearing: ONLY a lookup that really loaded its own catalogue may be
		// remembered. When no catalogue is loaded — an en_US campaign (the default when the host
		// picks no language, and English is the source language, so we ship no file for it) or a
		// language we do not ship — the four strings come from whatever the previous caller left
		// behind. Remembering that would turn one wrong row of a CSV import into every wrong row.
		static $cache = array();

		$target_locale = '' !== (string) $applang ? self::webinarignition_resolve_participant_locale( $applang ) : '';
		$cache_key     = $target_locale . '|' . ( $placeholder ? '1' : '0' );
		if ( '' !== $target_locale && isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ][ $field_name ];
		}

		$restore_locale = '';
		$lock_locale    = null;
		$loaded_locale  = '';
		if ( '' !== $target_locale ) {
			$current_locale = self::webinarignition_get_current_locale();
			// Already the current language — touching the catalogue would only cost a file read.
			if ( $target_locale !== $current_locale ) {
				$restore_locale = $current_locale;
				$lock_locale    = function () use ( $target_locale ) {
					return $target_locale;
				};
				add_filter( 'determine_locale', $lock_locale, 99999 );
				$loaded_locale = self::webinarignition_load_participant_textdomain( $applang );
			}
		}

		if($placeholder){
			$ar_field_array = array(
				'optEmail' => __( 'Enter email', 'webinar-ignition' ),
				'optPhone' => __( 'Enter phone number', 'webinar-ignition' ),
				'optName'  => __( 'Enter first name', 'webinar-ignition' ),
				'optLName' => __( 'Enter last name', 'webinar-ignition' ),
			);
		}else{
			$ar_field_array = array(
				'optEmail' => __( 'Email', 'webinar-ignition' ),
				'optPhone' => __( 'Phone Number', 'webinar-ignition' ),
				'optName'  => __( 'First Name', 'webinar-ignition' ),
				'optLName' => __( 'Last Name', 'webinar-ignition' ),
			);	
		}
		
		// Put the caller's language back. The old code restored nothing, so every call left the
		// campaign catalogue loaded for whatever ran next — a cron tick walks all campaigns, and
		// after a call for hr the German host UI went on reading Croatian (measured on staging).
		//
		// Reload only, NEVER unload when the previous locale has no catalogue of ours. During
		// campaign creation switch_to_locale() in callback2.php:1068 can fail while its
		// load_textdomain() right below succeeds — the campaign language is then loaded under the
		// site locale, and an unload here would drop it. Everything written after the opt-in
		// labels (Q&A notification subject and body, the thank-you page title) would land in the
		// host's language instead of the campaign's: measured, a French campaign got a page named
		// "Thank You" instead of "Merci".
		if ( null !== $lock_locale ) {
			remove_filter( 'determine_locale', $lock_locale, 99999 );
		}
		if ( '' !== $restore_locale ) {
			self::webinarignition_load_participant_textdomain( $restore_locale );
		}
		if ( $loaded_locale === $target_locale && '' !== $loaded_locale ) {
			$cache[ $cache_key ] = $ar_field_array;
		}

		return $ar_field_array[$field_name];
	}

	public static function webinarignition_get_live_webinar_index_keys() {
		$dataArray = array(
			'id',
			'webinar_lang',
			'settings_language',
			'webinar_desc',
			'webinar_host',
			'webinar_date',
			'webinar_start_time',
			'webinar_end_time',
			'time_format',
			'webinar_timezone',
			'lp_metashare_title',
			'lp_metashare_desc',
			'lp_main_headline',
			'lp_webinar_subheadline',
			'cd_headline',
			'email_signup_sbj',
			'email_signup_body',
			'email_notiff_date_1',
			'email_notiff_time_1',
			'email_notiff_status_1',
			'email_notiff_fail_reason_1',
			'email_notiff_sbj_1',
			'email_notiff_body_1',
			'email_notiff_date_2',
			'email_notiff_time_2',
			'email_notiff_status_2',
			'email_notiff_fail_reason_2',
			'email_notiff_sbj_2',
			'email_signup_heading',
			'email_signup_preview',
			'email_notiff_1_heading',
			'email_notiff_1_preview',
			'email_notiff_2_heading',
			'email_notiff_2_preview',
			'email_notiff_3_heading',
			'email_notiff_3_preview',
			'email_notiff_4_heading',
			'email_notiff_4_preview',
			'email_notiff_5_heading',
			'email_notiff_5_preview',
			'email_notiff_body_2',
			'email_notiff_date_3',
			'email_notiff_time_3',
			'email_notiff_status_3',
			'email_notiff_fail_reason_3',
			'email_notiff_sbj_3',
			'email_notiff_body_3',
			'email_notiff_date_4',
			'email_notiff_time_4',
			'email_notiff_status_4',
			'email_notiff_fail_reason_4',
			'email_notiff_sbj_4',
			'email_notiff_body_4',
			'email_notiff_date_5',
			'email_notiff_time_5',
			'email_notiff_status_5',
			'email_notiff_fail_reason_5',
			'email_notiff_sbj_5',
			'email_notiff_body_5',
			'email_twilio_date',
			'email_twilio_time',
			'email_twilio_status',
			'email_twilio',
			'twilio_msg',
			'lp_banner_bg_style',
			'webinar_banner_bg_style',
			'ar_fields_order',
			'ar_required_fields',
			'ar_name',
			'ar_email',
			'lp_optin_name',
			'lp_optin_email',
			'ar_hidden',
			'fb_id',
			'fb_secret',
			'ty_share_image',
			'ar_url',
			'ar_method',
			'lp_background_color',
			'lp_background_image',
			'lp_cta_bg_color',
			'lp_cta_type',
			'lp_cta_video_url',
			'lp_cta_video_code',
			'lp_sales_headline',
			'lp_sales_headline_color',
			'lp_sales_copy',
			'lp_optin_headline',
			'lp_webinar_host_block',
			'lp_host_image',
			'webinar_host_wp_user_id',
			'webinar_created_by_user_id',
			'lp_host_info',
			'paid_status',
			'ar_code',
			'lp_fb_button',
			'ar_custom_date_format',
			'lp_optin_button',
			'lp_optin_btn_color',
			'lp_optin_spam',
			'lp_optin_closed',
			'custom_ty_url_state',
			'ty_ticket_headline',
			'ty_ticket_subheadline',
			'ty_cta_bg_color',
			'ty_cta_type',
			'ty_cta_html',
			'ty_webinar_headline',
			'ty_webinar_subheadline',
			'ty_webinar_url',
			'ty_share_toggle',
			'ty_step2_headline',
			'ty_fb_share',
			'ty_tw_share',
			'ty_share_intro',
			'ty_share_reveal',
			'webinar_switch',
			'total_cd',
			'cd_button_show',
			'cd_button_copy',
			'cd_button_color',
			'cd_button',
			'cd_button_url',
			'cd_headline2',
			'cd_months',
			'cd_weeks',
			'cd_days',
			'cd_hours',
			'cd_minutes',
			'cd_seconds',
			'webinar_info_block',
			'webinar_info_block_title',
			'webinar_info_block_host',
			'webinar_info_block_eventtitle',
			'webinar_info_block_desc',
			'webinar_live_video',
			'webinar_live_bgcolor',
			'webinar_banner_bg_color',
			'webinar_banner_bg_repeater',
			'webinar_banner_image',
			'webinar_background_color',
			'webinar_background_image',
			'webinar_qa_title',
			'webinar_qa',
			'webinar_qa_name_placeholder',
			'webinar_qa_email_placeholder',
			'webinar_qa_desc_placeholder',
			'webinar_qa_button',
			'webinar_qa_button_color',
			'webinar_qa_thankyou',
			'webinar_qa_custom',
			'webinar_speaker',
			'webinar_speaker_color',
			'social_share_links',
			'webinar_invite',
			'webinar_invite_color',
			'webinar_fb_share',
			'webinar_tw_share',
			'webinar_ld_share',
			'webinar_callin',
			'webinar_callin_copy',
			'webinar_callin_color',
			'webinar_callin_number',
			'webinar_callin_color2',
			'webinar_live',
			'webinar_live_color',
			'webinar_giveaway_toggle',
			'webinar_giveaway_title',
			'webinar_giveaway',
			'lp_banner_bg_color',
			'lp_banner_bg_repeater',
			'lp_banner_image',
			'lp_cta_image',
			'paid_headline',
			'paid_button_type',
			'paid_button_custom',
			'payment_form',
			'paypal_paid_btn_copy',
			'paid_btn_color',
			'stripe_secret_key',
			'stripe_publishable_key',
			'stripe_charge',
			'stripe_charge_description',
			'stripe_paid_btn_copy',
			'paid_pay_url',
			'lp_fb_copy',
			'lp_fb_or',
			'lp_optin_btn_image',
			'lp_optin_btn',
			'lp_optin_btn_short',
			'custom_ty_url',
			'ty_cta_video_url',
			'ty_cta_video_code',
			'ty_cta_image',
			'ty_werbinar_custom_url',
			'ty_ticket_webinar_option',
			'ty_ticket_webinar',
			'ty_webinar_option_custom_title',
			'ty_ticket_host_option',
			'ty_ticket_host',
			'ty_webinar_option_custom_host',
			'ty_ticket_date_option',
			'ty_ticket_date',
			'ty_webinar_option_custom_date',
			'ty_ticket_time_option',
			'ty_ticket_time',
			'ty_webinar_option_custom_time',
			'tycd_countdown',
			'tycd_progress',
			'tycd_years',
			'tycd_months',
			'tycd_weeks',
			'tycd_days',
			'ty_add_to_calendar_option',
			'ty_calendar_headline',
			'ty_calendar_html',
			'ty_calendar_google',
			'ty_calendar_ical',
			'skip_ty_page',
			'txt_area',
			'txt_headline',
			'txt_placeholder',
			'txt_btn',
			'txt_reveal',
			'replay_video',
			'replay_optional',
			'replay_cd_date',
			'replay_cd_time',
			'replay_cd_headline',
			'replay_timed_style',
			'replay_order_copy',
			'replay_order_url',
			'replay_order_html',
			'replay_order_time',
			'replay_closed',
			'footer_copy',
			'footer_branding'                => 'hide',
			'gdpr_field_visibility',
			'custom_lp_js',
			'custom_lp_css',
			'meta_site_title_ty',
			'meta_desc_ty',
			'custom_ty_js',
			'custom_ty_css',
			'meta_site_title_webinar',
			'meta_desc_webinar',
			'custom_webinar_js',
			'custom_webinar_css',
			'meta_site_title_replay',
			'meta_desc_replay',
			'custom_replay_js',
			'custom_replay_css',
			'footer_code',
			'footer_code_ty',
			'live_stats',
			'wp_head_footer',
			'asset_guard_allowed_plugins',
			'email_signup',
			'email_notiff_1',
			'email_notiff_2',
			'email_notiff_3',
			'email_notiff_4',
			'email_notiff_5',
			'twilio_id',
			'twilio_token',
			'twilio_number',
			'webinar_live_overlay',
			'replay_order_color',
			'air_toggle',
			'protected_webinar_id',
			'protected_lead_id',
			'protected_webinar_redirection',
			'limit_lead_visit',
			'limit_lead_timer',
			'webinar_status',
			'cta_position',
			'cta_alignment',
			'console_q_notifications',
			'qstn_notification_email_sbj',
			'enable_first_question_notification',
			'enable_after_webinar_question_notification',
			'first_question_notification_sent',
			'after_webinar_question_notification_sent',
			'qstn_notification_email_body',
			'templates_version',
			'date_format',
			'time_format',
			'settings_language',
			'display_tz',

		);

		return $dataArray;
	}

	public static function webinarignition_get_auto_webinar_index_keys() {
		$dataArray = array(
			'id',
			'webinar_lang',
			'settings_language',
			'webinar_desc',
			'webinar_host',
			'webinar_date',
			'lp_metashare_title',
			'lp_metashare_desc',
			'lp_main_headline',
			'cd_headline',
			'email_signup_sbj',
			'email_signup_body',
			'email_notiff_sbj_1',
			'email_notiff_body_1',
			'email_notiff_sbj_2',
			'email_signup_heading',
			'email_signup_preview',
			'email_notiff_1_heading',
			'email_notiff_1_preview',
			'email_notiff_2_heading',
			'email_notiff_2_preview',
			'email_notiff_3_heading',
			'email_notiff_3_preview',
			'email_notiff_4_heading',
			'email_notiff_4_preview',
			'email_notiff_5_heading',
			'email_notiff_5_preview',
			'email_notiff_body_2',
			'email_notiff_sbj_3',
			'email_notiff_body_3',
			'email_notiff_sbj_4',
			'email_notiff_body_4',
			'email_notiff_sbj_5',
			'email_notiff_body_5',
			'twilio_msg',
			'email_twilio',
			'lp_banner_bg_style',
			'webinar_banner_bg_style',
			'auto_saturday',
			'auto_sunday',
			'auto_thursday',
			'auto_monday',
			'auto_friday',
			'auto_tuesday',
			'auto_wednesday',
			'auto_time_1',
			'auto_time_2',
			'auto_time_3',
			'auto_video_length',
			'auto_translate_local',
			'ar_fields_order',
			'ar_required_fields',
			'ar_name',
			'ar_email',
			'lp_optin_name',
			'lp_optin_email',
			'lp_schedule_type',
			'auto_today',
			'auto_day_offset',
			'auto_day_limit',
			'auto_blacklisted_dates',
			'auto_timezone_type',
			'lp_background_color',
			'lp_background_image',
			'ty_share_image',
			'lp_cta_bg_color',
			'lp_cta_type',
			'lp_cta_video_url',
			'lp_cta_video_code',
			'lp_sales_headline',
			'lp_sales_headline_color',
			'lp_sales_copy',
			'lp_optin_headline',
			'lp_webinar_host_block',
			'lp_host_image',
			'webinar_host_wp_user_id',
			'webinar_created_by_user_id',
			'lp_host_info',
			'paid_status',
			'ar_code',
			'ar_custom_date_format',
			'lp_optin_button',
			'lp_optin_btn_color',
			'lp_optin_spam',
			'lp_optin_closed',
			'custom_ty_url_state',
			'ty_ticket_headline',
			'ty_ticket_subheadline',
			'ty_cta_bg_color',
			'ty_cta_type',
			'ty_cta_html',
			'ty_webinar_headline',
			'ty_webinar_subheadline',
			'ty_webinar_url',
			'ty_share_toggle',
			'ty_step2_headline',
			'ty_fb_share',
			'ty_tw_share',
			'ty_share_intro',
			'ty_share_reveal',
			'webinar_switch',
			'total_cd',
			'cd_button_show',
			'cd_button_copy',
			'cd_button_color',
			'cd_button',
			'cd_button_url',
			'cd_headline2',
			'cd_months',
			'cd_weeks',
			'cd_days',
			'cd_hours',
			'cd_minutes',
			'cd_seconds',
			'webinar_info_block',
			'webinar_info_block_title',
			'webinar_info_block_host',
			'webinar_info_block_eventtitle',
			'webinar_info_block_desc',
			'webinar_live_video',
			'webinar_live_overlay',
			'webinar_live_bgcolor',
			'webinar_banner_bg_color',
			'webinar_banner_bg_repeater',
			'webinar_banner_image',
			'webinar_background_color',
			'webinar_background_image',
			'webinar_qa_title',
			'webinar_qa',
			'webinar_qa_name_placeholder',
			'webinar_qa_email_placeholder',
			'webinar_qa_desc_placeholder',
			'webinar_qa_button',
			'webinar_qa_button_color',
			'webinar_qa_thankyou',
			'webinar_qa_custom',
			'webinar_speaker',
			'webinar_speaker_color',
			'social_share_links',
			'webinar_invite',
			'webinar_invite_color',
			'webinar_fb_share',
			'webinar_tw_share',
			'webinar_ld_share',
			'webinar_callin',
			'webinar_callin_copy',
			'webinar_callin_color',
			'webinar_callin_number',
			'webinar_callin_color2',
			'webinar_live',
			'webinar_live_color',
			'webinar_giveaway_toggle',
			'webinar_giveaway_title',
			'webinar_giveaway',
			'lp_banner_bg_color',
			'lp_banner_bg_repeater',
			'lp_banner_image',
			'lp_cta_image',
			'paid_headline',
			'paid_button_type',
			'paid_button_custom',
			'payment_form',
			'paid_btn_copy',
			'paid_btn_color',
			'stripe_secret_key',
			'stripe_publishable_key',
			'stripe_charge',
			'stripe_charge_description',
			'paid_pay_url',
			'lp_fb_copy',
			'lp_fb_or',
			'lp_optin_btn_image',
			'lp_optin_btn',
			'lp_optin_btn_short',
			'custom_ty_url',
			'ty_cta_video_url',
			'ty_cta_video_code',
			'ty_cta_image',
			'ty_werbinar_custom_url',
			'ty_ticket_webinar_option',
			'ty_ticket_webinar',
			'ty_webinar_option_custom_title',
			'ty_ticket_host_option',
			'ty_ticket_host',
			'ty_webinar_option_custom_host',
			'ty_ticket_date_option',
			'ty_ticket_date',
			'ty_webinar_option_custom_date',
			'ty_ticket_time_option',
			'ty_ticket_time',
			'ty_webinar_option_custom_time',
			'tycd_countdown',
			'tycd_progress',
			'tycd_years',
			'tycd_months',
			'tycd_weeks',
			'tycd_days',
			'ty_add_to_calendar_option',
			'ty_calendar_headline',
			'ty_calendar_html',
			'ty_calendar_google',
			'ty_calendar_ical',
			'skip_ty_page',
			'txt_area',
			'skip_instant_acces_confirm_page',
			'txt_headline',
			'txt_placeholder',
			'txt_btn',
			'txt_reveal',
			'replay_video',
			'replay_optional',
			'replay_cd_date',
			'replay_cd_time',
			'replay_cd_headline',
			'replay_timed_style',
			'replay_order_copy',
			'replay_order_url',
			'replay_order_html',
			'replay_order_time',
			'replay_closed',
			'footer_copy',
			'footer_branding',
			'gdpr_field_visibility',
			'custom_lp_js',
			'custom_lp_css',
			'meta_site_title_ty',
			'meta_desc_ty',
			'custom_ty_js',
			'custom_ty_css',
			'meta_site_title_webinar',
			'meta_desc_webinar',
			'custom_webinar_js',
			'custom_webinar_css',
			'meta_site_title_replay',
			'meta_desc_replay',
			'custom_replay_js',
			'custom_replay_css',
			'footer_code',
			'footer_code_ty',
			'live_stats',
			'wp_head_footer',
			'asset_guard_allowed_plugins',
			'email_signup',
			'email_notiff_1',
			'email_notiff_2',
			'email_notiff_3',
			'email_notiff_4',
			'email_notiff_5',
			'twilio_id',
			'twilio_token',
			'twilio_number',
			'webinar_source_toggle',
			'webinar_video_type_toggle',
			'webinar_youtube_url',
			'webinar_youtube_gdpr',
			'webinar_youtube_resume_on_reload',
			'auto_video_url',
			'auto_video_load',
			'webinar_show_videojs_controls',
			'webinar_iframe_source',
			'auto_action',
			'auto_action_time',
			'auto_action_max_width',
			'auto_action_transparency',
			'auto_action_copy',
			'auto_action_btn_copy',
			'auto_action_url',
			'replay_order_color',
			'auto_redirect',
			'auto_redirect_url',
			'auto_redirect_delay',
			'auto_timezone_custom',
			'auto_time_fixed',
			'auto_timezone_fixed',
			'delayed_day_offset',
			'auto_time_delayed',
			'delayed_timezone_type',
			'auto_timezone_user_specific_name',
			'auto_timezone_delayed',
			'delayed_blacklisted_dates',
			'auto_translate_instant',
			'auto_translate_headline1',
			'auto_translate_subheadline1',
			'auto_translate_headline2',
			'auto_translate_subheadline2',
			'lp_webinar_subheadline',
			'fb_id',
			'fb_secret',
			'auto_video_url2',
			'auto_date_fixed',
			'auto_replay',
			'protected_webinar_id',
			'protected_lead_id',
			'protected_webinar_redirection',
			'limit_lead_visit',
			'limit_lead_timer',
			'webinar_status',
			'cta_position',
			'cta_alignment',
			'console_q_notifications',
			'qstn_notification_email_sbj',
			'enable_first_question_notification',
			'enable_after_webinar_question_notification',
			'first_question_notification_sent',
			'after_webinar_question_notification_sent',
			'qstn_notification_email_body',
			'templates_version',
			'date_format',
			'time_format',
			'auto_weekdays_1',
			'auto_weekdays_2',
			'auto_weekdays_3',
			'display_tz',

		);
		return $dataArray;
	}

	public static function webinarignition_clean_webinar_hash() {
		$hash_to_id = get_option( 'webinarignition_map_campaign_hash_to_id', array() );
		$id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );

		global $wpdb;
		$getVersion    = 'webinarignition';
		$table_db_name = $wpdb->prefix . $getVersion;
		$webinars = $wpdb->get_results( "SELECT * FROM `$table_db_name`", ARRAY_A );

		$hash_to_id_new = array();
		$id_to_hash_new = array();

		foreach ( $webinars as $webinar ) {
			$ID_new = $webinar['ID'];

			if ( ! empty( $id_to_hash[ $ID_new ] ) ) {
				$hash_new = $id_to_hash[ $ID_new ];

				$hash_to_id_new[ $hash_new ] = $ID_new;
				$id_to_hash_new[ $ID_new ] = $hash_new;
			}
		}

		update_option( 'webinarignition_map_campaign_hash_to_id', $hash_to_id_new );
		update_option( 'webinarignition_map_campaign_id_to_hash', $id_to_hash_new );
	}

	public static function webinarignition_get_host_presenters_url( $id ) {

		$webinar_data = get_option( 'webinarignition_campaign_' . $id );

		// Safety check: If webinar_data is false or not an object, return empty string
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return '';
		}

		if ( empty( $webinar_data->host_presenters_url ) ) {

			$host_presenters_url = sha1( serialize( $webinar_data ) . time() . 'host_presenters_url' );
			$webinar_data->host_presenters_url = $host_presenters_url;

			update_option( 'webinarignition_campaign_' . $id, $webinar_data );

			return $webinar_data->host_presenters_url;
		}

		return isset( $webinar_data->host_presenters_url ) ? $webinar_data->host_presenters_url : '';
	}

	public static function webinarignition_get_support_stuff_url( $id ) {
		$webinar_data = get_option( 'webinarignition_campaign_' . $id );

		// Safety check: If webinar_data is false or not an object, return a default URL
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return sha1( 'default_support_stuff_url_' . $id . time() );
		}

		if ( empty( $webinar_data->support_stuff_url ) ) {
			$support_stuff_url = sha1( serialize( $webinar_data ) . time() . 'support_stuff_url' );
			$webinar_data->support_stuff_url = $support_stuff_url;

			update_option( 'webinarignition_campaign_' . $id, $webinar_data );
		}

		return $webinar_data->support_stuff_url;
	}

	/**
	 * DEPRECATED WILL REMOVE
	 *
	 * @param obj    $webinar_data The webinar data.
	 * @param int    $lead_id The lead id.
	 * @param string $email_body The webinar email body.
	 * @param string $additional_params Additional parameters to add in email body.
	 * @param array  $args The arguments.
	 *
	 * @return string|string[]
	 */
	public static function webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, $email_body, $additional_params = '', $args = array() ) {
		return WebinarignitionEmailManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, $email_body, $additional_params, $args );
	}

	public static function webinarignition_replace_email_field_placeholders( $webinar_data, $lead_id, $field_text, $args = array() ) {
		return WebinarignitionEmailManager::webinarignition_replace_email_field_placeholders( $webinar_data, $lead_id, $field_text, $args );
	}

	public static function webinarignition_get_webinar_page_template( $webinar_data ) {
		return 'modern';
	}

	public static function webinarignition_get_webinar_cta_by_position( $webinar_data ) {
		$webinar_type = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';

		if ( 'evergreen' !== $webinar_type ) {
			return false;
		}

		$is_time = 'time' === $webinar_data->auto_action;
		// "Always Show CTA" (auto_action != time) means the CTA is permanent and needs no time.
		$wi_cta_always_show = ! $is_time;

		$return_data = array(
			'is_time' => 'time' === $webinar_data->auto_action,
			'outer' => array(),
			'overlay' => array(),
		);


		$additional_autoactions = array();

		if ( $is_time && WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) ) {
			if ( ! empty( $webinar_data->additional_autoactions ) ) {
				$additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
			}
		}

		$cta_position_default = 'outer';
		$cta_alignment_default = 'Center';

		if (
			( ! empty( $webinar_data->auto_action_time ) || $wi_cta_always_show ) && (
				! empty( $webinar_data->auto_action_copy )
				|| ( ! empty( $webinar_data->auto_action_btn_copy ) && ! empty( $webinar_data->auto_action_url ) )
			)
		) {
			// Permanent CTA without an explicit time starts at the beginning of the webinar.
			$wi_main_auto_action_time = ! empty( $webinar_data->auto_action_time ) ? $webinar_data->auto_action_time : '0:00';
			$webinar_main_auto_action = array(
				'is_main' => true,
				'auto_action_time' => $wi_main_auto_action_time,
				'auto_action_time_end' => !empty($webinar_data->auto_action_time_end) ? $webinar_data->auto_action_time_end : '',
				'auto_action_copy' => !empty($webinar_data->auto_action_copy) ? $webinar_data->auto_action_copy : '',
				'replay_order_color' => !empty($webinar_data->replay_order_color) ? $webinar_data->replay_order_color : '#6BBA40',
				'auto_action_max_width' => !empty($webinar_data->auto_action_max_width) ? $webinar_data->auto_action_max_width : '',
				'auto_action_transparency' => !empty($webinar_data->auto_action_transparency) ? $webinar_data->auto_action_transparency : '0',
			);

			if ( ! empty( $webinar_data->auto_action_btn_copy ) ) {
				$webinar_main_auto_action['auto_action_title'] = $webinar_data->auto_action_btn_copy;

				if ( ! empty( $webinar_data->auto_action_url ) ) {
					$webinar_main_auto_action['auto_action_btn_copy'] = $webinar_data->auto_action_btn_copy;
					$webinar_main_auto_action['auto_action_url'] = $webinar_data->auto_action_url;
				}
			}
			

			if ( ! empty( $webinar_data->cta_position ) ) {
				$cta_position_default = $webinar_data->cta_position;
			}
			
			if ( ! empty( $webinar_data->cta_alignment ) ) {
				$webinar_main_auto_action['cta_alignment'] = $webinar_data->cta_alignment;
				// $additional_autoactions[0] = $webinar_main_auto_action;
			}

			if(is_array($additional_autoactions) && !empty($additional_autoactions)) {
				$additional_autoactions = array_merge([$webinar_main_auto_action], $additional_autoactions);
			} else {
				$additional_autoactions[] = $webinar_main_auto_action;
			}
		}//end if

		// Host-preview only (2026-09-29): the WooCommerce EXAMPLE CTA is appended to the list
		// the renderer is about to draw — only inside a host preview, only while the host has no
		// offer of his own, and only on a copy that dies with this request (never stored). See
		// inc/wi-woo-cta-example.php.
		if ( function_exists( 'wi_woo_cta_example_append_evergreen' ) ) {
			$additional_autoactions = wi_woo_cta_example_append_evergreen( $additional_autoactions, $webinar_data );
		}

		ksort( $additional_autoactions );



		foreach ( $additional_autoactions as $index => $additional_autoaction ) {
			$cta_position = $cta_position_default;

			if ( ! empty( $additional_autoaction['cta_position'] ) ) {
				$cta_position = $additional_autoaction['cta_position'];
			}

			$return_data[ $cta_position ][ $index ] = $additional_autoaction;
		}		
		return $return_data;
	}

	/**
	 * @param int    $app_id The webinar id.
	 * @param array  $data The data.
	 * @param string $host_presenters_url The host presenters url.
	 * @param string $support_stuff_url The support stuff url.
	 *
	 * @return false
	 */
	public static function webinarignition_register_support( $app_id, $data, $host_presenters_url = '', $support_stuff_url = '' ) {
		if ( empty( $host_presenters_url ) && empty( $support_stuff_url ) ) {
			return false;
		}

		$webinar_data = get_option( 'webinarignition_campaign_' . $app_id );
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return false;
		}

		$host_presenters_url = trim( (string) $host_presenters_url );
		$support_stuff_url   = trim( (string) $support_stuff_url );

		if ( ! empty( $host_presenters_url ) && ! empty( $support_stuff_url ) ) {
			return false;
		}

		if ( ! empty( $host_presenters_url ) ) {
			if ( empty( $webinar_data->host_presenters_url ) || ! hash_equals( (string) $webinar_data->host_presenters_url, $host_presenters_url ) ) {
				return false;
			}
		} elseif ( empty( $webinar_data->support_stuff_url ) || ! hash_equals( (string) $webinar_data->support_stuff_url, $support_stuff_url ) ) {
			return false;
		}

		if ( ! empty( $host_presenters_url ) ) {
			$enabled = 'enable_multiple_hosts';
			$count = 'host_member_count';
			$prefix = 'host_member_';
			$meta_prefix = '_wi_host_';
			$role = 'webinarignition_host';
		} else {
			$enabled = 'enable_support';
			$count = 'support_staff_count';
			$prefix = 'member_';
			$meta_prefix = '_wi_support_';
			$role = 'webinarignition_support';
		}

		if ( isset( $webinar_data->{$enabled} ) && ( 'yes' === $webinar_data->{$enabled} ) ) {
			$exists = false;

			if ( ! empty( $webinar_data->{$count} ) ) {
				for ( $x = 1; $x <= $webinar_data->{$count}; $x++ ) {
					$email_str       = $prefix . 'email_' . $x;

					if ( property_exists( $webinar_data, $email_str ) && $webinar_data->{$email_str} === $data['email'] ) {
						$exists = true;
						break;
					}
				}
			}

			if ( ! $exists ) {
				$x = $webinar_data->{$count};
				++$x;
				$webinar_data->{$count} = $x;

				foreach ( $data as $field => $value ) {
					$webinar_data->{$prefix . $field . '_' . $x} = $value;
				}

				update_option( 'webinarignition_campaign_' . $app_id, $webinar_data );
			}

			$member = get_user_by( 'email', $data['email'] );

			if ( empty( $member ) ) {
				$member_email           = $data['email'];
				$member_first_name      = $data['first_name'];
				$member_last_name       = $data['last_name'];

				$password       = wp_generate_password( absint( 15 ), true, false );
				$display_name   = trim( $member_first_name . ' ' . $member_last_name );

				$user_id        = wp_insert_user( array(
					'user_login'    => $member_email,
					'user_email'    => sanitize_email( $member_email ),
					'user_pass'     => $password,
					'display_name'  => $display_name,
					'first_name'    => $member_first_name,
					'last_name'     => $member_last_name,
					'role'          => $role,
				) );
			} else {
				$user_id = $member->ID;
			}

			$_wi_support_token = get_user_meta( $user_id, $meta_prefix . 'token', true );
			$_wi_support_status = get_user_meta( $user_id, $meta_prefix . 'status', true );

			if ( empty( $_wi_support_token ) ) {
				$_wi_support_token = md5( $user_id . time() . uniqid( '', true ) );
				update_user_meta( $user_id, $meta_prefix . 'token', $_wi_support_token );
			}

			if ( empty( $_wi_support_status ) ) {
				update_user_meta( $user_id, $meta_prefix . 'status', 'pending' );
			}

			$_app_id_support_token = get_user_meta( $user_id, $meta_prefix . 'token_' . $app_id, true );
			$_app_id_support_status = get_user_meta( $user_id, $meta_prefix . 'status_' . $app_id, true );

			if ( empty( $_app_id_support_token ) ) {
				$_app_id_support_token = md5( $app_id . $user_id . time() . uniqid( '', true ) );
				update_user_meta( $user_id, $meta_prefix . 'token_' . $app_id, $_app_id_support_token );
			}

			if ( empty( $_app_id_support_status ) ) {
				update_user_meta( $user_id, $meta_prefix . 'status_' . $app_id, 'pending' );
			}

			return $_wi_support_token;

			// TODO: The below lines of codes should be removed but check before.

			if ( ! empty( $host_presenters_url ) ) {
				return $_app_id_support_token;
			} else {
				return $_wi_support_token;
			}
		} else {
			return false;
		}//end if
	}

	public static function webinarignition_generate_support_token( $user_id, $app_id, $meta_prefix, $status = 'pending' ) {
		$_wi_support_token = get_user_meta( $user_id, $meta_prefix . 'token', true );
		$_wi_support_status = get_user_meta( $user_id, $meta_prefix . 'status', true );
		$_app_id_support_token = get_user_meta( $user_id, $meta_prefix . 'token_' . $app_id, true );
		$_app_id_support_status = get_user_meta( $user_id, $meta_prefix . 'status_' . $app_id, true );

		if ( empty( $_wi_support_token ) ) {
			$_wi_support_token = md5( $user_id . time() . uniqid( '', true ) );
			update_user_meta( $user_id, $meta_prefix . 'token', $_wi_support_token );
		}

		if ( empty( $_wi_support_status ) || $status !== $_wi_support_status ) {
			update_user_meta( $user_id, $meta_prefix . 'status', $status );
		}

		if ( empty( $_app_id_support_token ) ) {
			$_app_id_support_token = md5( $app_id . $user_id . time() . uniqid( '', true ) );
			update_user_meta( $user_id, $meta_prefix . 'token_' . $app_id, $_app_id_support_token );
		}

		if ( empty( $_app_id_support_status ) || $status !== $_app_id_support_status ) {
			update_user_meta( $user_id, $meta_prefix . 'status_' . $app_id, $status );
		}
	}

	public static function webinarignition_is_support_enabled( $webinar_data, $type = 'support' ) {
		if ( ! WebinarignitionPowerups::webinarignition_is_multiple_support_enabled( $webinar_data ) ) {
			return false;
		}

		if ( 'support' === $type ) {
			return ! empty( $webinar_data->enable_support )
					&& 'yes' === $webinar_data->enable_support
					&& ! empty( $webinar_data->console_q_notifications )
					&& 'yes' === $webinar_data->console_q_notifications;
		} elseif ( 'host' === $type ) {
			return ! empty( $webinar_data->enable_multiple_hosts )
					&& 'yes' === $webinar_data->enable_multiple_hosts;
		}

		return false;
	}

	public static function webinarignition_extra_user_profile_fields( $user ) {
		// ! TODO: This function is useless remove this but carefully.
		return;
		$id = $user->ID;

		$host_token = esc_attr( get_the_author_meta( '_wi_host_token', $user->ID ) );
		$support_token = esc_attr( get_the_author_meta( '_wi_support_token', $user->ID ) );

		if ( empty( $host_token ) && empty( $support_token ) ) {
			return;
		}
		?>
			<h3><?php esc_html_e( 'Webinarignition Profile', 'webinar-ignition' ); ?></h3>

		<table class="form-table">

		</table>
		<?php
	}

	public static function webinarignition_is_auto_webinar( $webinar_data ) {
		return ( isset( $webinar_data->webinar_date ) && strtolower( $webinar_data->webinar_date ) === 'auto' );
	}

	public static function webinarignition_is_paid_webinar( $webinar_data ) {
		$paid_status = isset( $webinar_data->paid_status ) ? strtolower( trim( $webinar_data->paid_status ) ) : null;
		$paid_code   = isset( $webinar_data->paid_code ) ? trim( $webinar_data->paid_code ) : null;
		if ( isset( $webinar_data->paid_status ) ) {

			return ( 'paid' === $paid_status && ! empty( $paid_code ) );
		}
	}

	public static function webinarignition_get_paid_webinar_type( $webinar_data ) {
		$paid_type = isset( $webinar_data->paid_button_type ) ? strtolower( trim( $webinar_data->paid_button_type ) ) : null;

		if ( empty( $paid_type ) ) {
			$paid_type = false;
		}

		return $paid_type;
	}

	public static function webinarignition_get_webinar_page_id( $webinar_data, $page_type ) {
		$page_id = 0;

		if ( 'webinar' === $page_type ) {
			$page_id = isset( $webinar_data->custom_webinar_page ) ? absint( $webinar_data->custom_webinar_page ) : 0;
		} elseif ( 'registration' === $page_type ) {
			$page_id = isset( $webinar_data->custom_registration_page ) ? (array) $webinar_data->custom_registration_page : 0;
		} elseif ( 'countdown' === $page_type ) {
			$page_id = isset( $webinar_data->custom_countdown_page ) ? absint( $webinar_data->custom_countdown_page ) : 0;
		} elseif ( 'closed' === $page_type ) {
			$page_id = isset( $webinar_data->custom_closed_page ) ? absint( $webinar_data->custom_closed_page ) : 0;
			// #A1470: a closed page a guest cannot open must not win here. WP hands out the `?page_id=N`
			// form for a draft/private page, and webinarignition_template_redirect_cb() redirects a lead
			// straight onto it once webinar_switch is 'closed' or the time is over — a 404 instead of the
			// ended page. Same gate registration already applies in webinarignition_get_permalink().
			// Return 0 rather than falling through: the empty-slot fallback at the bottom would hand back
			// the campaign page, and webinarignition_display_closed_page() then redirects that page onto
			// itself (measured on campaign 283, ERR_TOO_MANY_REDIRECTS). 0 means "no usable closed page",
			// which is exactly the state in which WI renders its own closed page (inc/lp/closed.php).
			if ( $page_id > 0 && function_exists( 'wi_room_base_url_for_page_id' )
				&& '' === wi_room_base_url_for_page_id( $page_id ) ) {
				return 0;
			}
		} elseif ( 'replay' === $page_type ) {
			$page_id = isset( $webinar_data->custom_replay_page ) ? absint( $webinar_data->custom_replay_page ) : 0;
		} elseif ( 'thank_you' === $page_type || 'thankyou' === $page_type ) {
				if ( ! array_key_exists( 'googlecalendarA', $_GET ) && ! array_key_exists( 'googlecalendar', $_GET ) && ! array_key_exists( 'icsA', $_GET ) && ! array_key_exists( 'ics', $_GET ) ) {
					$page_id = isset( $webinar_data->custom_thankyou_page ) ? absint( $webinar_data->custom_thankyou_page ) : 0;
				}
				if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) && function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_data->id ) && function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
					$_wi_resolved_ty = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
					if ( $_wi_resolved_ty > 0 ) {
						$page_id = $_wi_resolved_ty;
					}
				}
		}

		if ( is_array( $page_id ) ) {
			return $page_id;
		}

		if ( ( empty( $page_id ) || ( get_post_type( $page_id ) === false ) ) && ($webinar_data) ) {
			$page_id    = is_object($webinar_data) && property_exists($webinar_data, 'id') ? self::webinarignition_get_webinar_post_id( $webinar_data->id ) : 0;
		}

		return $page_id;
	}

	public static function wi_ensure_absolute_email_url( $url ) {
		if ( empty( $url ) || false === $url ) {
			return home_url( '/' );
		}
		$url = (string) $url;
		if ( str_starts_with( $url, '?' ) ) {
			return home_url( '/' ) . $url;
		}
		if ( str_starts_with( $url, '/' ) && ! str_starts_with( $url, '//' ) ) {
			return home_url( $url );
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		return home_url( '/' . ltrim( $url, '/' ) );
	}

	public static function webinarignition_get_permalink( $webinar_data, $page_type ) {
		// Modern Room canonical base: prefer the shared resolver so master switch, mail, calendar, and
		// preview links never diverge from the room the participant actually sees. Falls through to the
		// legacy lookup only when the resolver returns empty.
		// Candidate order inside wi_resolve_webinar_room_base_url() (verified 2026-08-04 against the
		// running staging site, not read off): attached default registration page -> $data->postID ->
		// campaign post -> custom_registration_page entries -> custom_webinar_page LAST, as the final
		// rescue. This comment used to claim the reverse (custom_webinar_page first); it never matched
		// the code and sent readers looking in the wrong place.
		if ( 'webinar' === $page_type && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			$room_base_url = wi_resolve_webinar_room_base_url( $webinar_data );
			if ( '' !== (string) $room_base_url ) {
				return $room_base_url;
			}
		}
		$page_id = self::webinarignition_get_webinar_page_id( $webinar_data, $page_type );

		if ( 'registration' === $page_type ) {
			// Prefer default_registration_page when set (e.g. GB page), even if it is not listed in
			// custom_registration_page (shortcode picker). Legacy code replaced the default with the first
			// shortcode page when the two lists diverged — see wi_get_default_registration_page_id_for_campaign().
			// #A1401: skip a candidate a guest cannot open (draft/private/trashed). WP hands out the
			// `?page_id=N` form for those, which answers 404 for participants while the host still sees it.
			// #A1401: skip a candidate a guest cannot open. Plus the role: the fallbacks below never
			// asked what the page is, and they are reached exactly when stage 1 refused a thank-you
			// page — so the guard closed the door and the code climbed through the window. Only a
			// proven thankyou/closed page is skipped; "unknown" and "room" still qualify.
			$wi_reg_reachable = static function ( $candidate_id ) {
				if ( function_exists( 'wi_page_role_blocks_registration_use' )
					&& wi_page_role_blocks_registration_use( $candidate_id ) ) {
					return false;
				}
				return function_exists( 'wi_room_base_url_for_page_id' )
					? '' !== wi_room_base_url_for_page_id( $candidate_id )
					: (int) $candidate_id > 0;
			};

			if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'id' ) && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
				$resolved = wi_get_default_registration_page_id_for_campaign( (int) $webinar_data->id );
				if ( $resolved > 0 && $wi_reg_reachable( $resolved ) ) {
					return self::wi_ensure_absolute_email_url( get_the_permalink( $resolved ) );
				}
			}

			$fallback = is_object( $webinar_data ) && property_exists( $webinar_data, 'id' )
				? self::webinarignition_get_webinar_post_id( $webinar_data->id )
				: 0;
			if ( ! empty( $fallback ) && $wi_reg_reachable( $fallback ) ) {
				return self::wi_ensure_absolute_email_url( get_the_permalink( $fallback ) );
			}

			if ( is_array( $page_id ) && ! empty( $page_id ) ) {
				foreach ( $page_id as $wi_reg_candidate ) {
					$wi_reg_candidate = (int) $wi_reg_candidate;
					if ( $wi_reg_candidate > 0 && $wi_reg_reachable( $wi_reg_candidate ) ) {
						return self::wi_ensure_absolute_email_url( get_the_permalink( $wi_reg_candidate ) );
					}
				}
			}

			// Nothing reachable: keep the historic result rather than dropping the link entirely —
			// but not when that last resort is itself a thank-you or ended page. Handing one out
			// here would undo every guard above, since this line runs precisely when they all said no.
			if ( ! empty( $fallback )
				&& ! ( function_exists( 'wi_page_role_blocks_registration_use' )
					&& wi_page_role_blocks_registration_use( $fallback ) ) ) {
				return self::wi_ensure_absolute_email_url( get_the_permalink( $fallback ) );
			}
		}

		// #A1470: no usable closed page (none linked, or the linked one is a draft a guest cannot open —
		// see the gate in webinarignition_get_webinar_page_id()). get_the_permalink( 0 ) would hand out
		// the site's front page here, so use the campaign's own reachable base page instead. Same
		// candidate walk the room already uses, so the participant stays inside this campaign.
		if ( empty( $page_id ) && 'closed' === $page_type && is_object( $webinar_data )
			&& function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
			$wi_closed_base = (string) wi_resolve_webinar_room_base_url( $webinar_data );
			if ( '' !== $wi_closed_base ) {
				return $wi_closed_base;
			}
		}

		// HC-only legacy fallback: GB room base is registration URL (wi_resolve), never thank-you.
		if ( empty( $page_id ) && 'webinar' === $page_type && is_object( $webinar_data ) ) {
			$wi_gb_skip_ty_room = ! empty( $webinar_data->id ) && function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_data->id );
			if ( ! $wi_gb_skip_ty_room ) {
				$ty_page_id = self::webinarignition_get_webinar_page_id( $webinar_data, 'thank_you' );
				if ( ! empty( $ty_page_id ) && is_numeric( $ty_page_id ) && (int) $ty_page_id > 0 ) {
					return self::wi_ensure_absolute_email_url( get_the_permalink( (int) $ty_page_id ) );
				}
			}
		}

		return self::wi_ensure_absolute_email_url( get_the_permalink( $page_id ) );
	}

	public static function webinarignition_get_user_from_wc_order_id() {

		$user_email = isset($_GET['sremail']) && !empty($_GET['sremail']) ? trim(sanitize_text_field($_GET['sremail'])) : null;

		$order_id = self::webinarignition_url_has_valid_wc_order_id();
		$user = null;

		if (!empty($order_id)) { // Consider it as paid webinar redirect
			$order = wc_get_order($order_id); // ! TODO: check if woocommerce is installed before using this function.
			$order_user_id = $order->get_user_id();

			if ($order->has_shipping_address()) {
				$user_first_name = $order->get_shipping_first_name();
				$user_last_name  = $order->get_shipping_last_name();
			} else {
				$user_first_name = $order->get_billing_first_name();
				$user_last_name  = $order->get_billing_last_name();
			}

			$user_full_name  = "{$user_first_name} {$user_last_name}";
			if (empty($user_email)) {
				$user_email = $order->get_billing_email();
			}

			$user = json_decode(wp_json_encode(array(
				'ID' => $order_user_id,
				'display_name' => "{$user_full_name}",
				'first_name' => "{$user_first_name}",
				'last_name'  => "{$user_last_name}",
				'user_email' => "{$user_email}",
			))); // TODO: Check why it's doing json encode decode same line and improve if possible.

		}//end if

		return $user;
	}

	public static function webinarignition_url_has_valid_paid_code( $webinar_data ) {
		// ! TODO: Use nonce verification if possible.
		$webinar_paid_code = trim( $webinar_data->paid_code );

		return ( ! empty( $webinar_paid_code ) && isset( $_GET[ $webinar_paid_code ] ) );
	}

	public static function webinarignition_url_is_confirmed_set() {
		// ! TODO: Use nonce verification if possible.
		return isset( $_GET['confirmed'] );
	}

	public static function webinarignition_url_has_valid_lead_id() {
		// ?lid[]=a reaches trim() as an array, which is a TypeError under PHP 8: the participant
		// surface answered 500 instead of the page. A lead id is always a plain value, so anything
		// else is treated like a missing lid. Measured 2026-08-14 on staging.
		if ( isset( $_GET['lid'] ) && is_scalar( $_GET['lid'] ) ) {
			$lead_id = trim( $_GET['lid'] );
			if ( ! empty( $lead_id ) ) {
				return $lead_id;
			}
		}

		return false;
	}

	/**
	 * Check if page/post is in preview mode for any third-party page builder
	 *
	 * @return bool
	 */
	private static function webinarignition_is_builder_preview() {

		global $post;

		if ( empty( $post ) || ! isset( $post->ID ) ) {
			return false;
		}

		$has_editor_access = current_user_can( 'edit_published_pages' );

		/*
		 * One list for every builder (2026-11-11). The registry knows Divi, Beaver, WPBakery,
		 * Bricks, Oxygen, Breakdance, Thrive, Elementor and OptimizePress; the explicit checks
		 * below stay as fallback for older builder versions.
		 */
		if ( $has_editor_access && function_exists( 'webinarignition_get_builder_editor_context' ) ) {
			$wi_builder_ctx = webinarignition_get_builder_editor_context();
			if ( is_array( $wi_builder_ctx ) && ! empty( $wi_builder_ctx['is_editor'] ) ) {
				return true;
			}
		}

		// Elementor
		if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->preview->is_preview_mode( $post->ID ) && $has_editor_access ) {
			return true;
		}

		// OptimizePress
		if ( class_exists( 'OPBuilder\Providers\BuilderBootstrap' ) && $has_editor_access ) { // Check if OptimizePress3 is active and user has editor access

			if ( class_exists( 'OPBuilder\Providers\BuilderBootstrap' ) && $has_editor_access ) { // Check if OptimizePress3 is active and user has editor access
				if ( function_exists( 'op3_is_admin' ) && function_exists( 'is_op3_page' ) ) {
					if ( is_op3_page( $post->ID ) && ( op3_is_admin() || is_preview() ) ) {
						return true;
					}
				}
			}
		}

		// Fusion/Avada
		$is_avada_builder_preview = ( function_exists( 'fusion_is_preview_frame' ) && fusion_is_preview_frame() ) || ( function_exists( 'fusion_is_builder_frame' ) && fusion_is_builder_frame() );
		if ( $is_avada_builder_preview ) {
			return true;
		}

		// Divi Frontend Builder (?et_fb=1) — prevents WI from redirecting away while Divi is editing.
		if ( $has_editor_access && isset( $_GET['et_fb'] ) ) {
			return true;
		}
		if ( $has_editor_access && function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
			return true;
		}

		return false;
	}

	public static function webinarignition_url_is_preview_page() {
		$preview_auto_thankyou = sanitize_text_field( filter_input( INPUT_GET, 'preview_auto_thankyou' ) );
		$preview_webinar       = sanitize_text_field( filter_input( INPUT_GET, 'preview-webinar' ) );
		$preview_replay        = sanitize_text_field( filter_input( INPUT_GET, 'preview-replay' ) );
		$preview_countdown     = sanitize_text_field( filter_input( INPUT_GET, 'preview-countdown' ) );
		// Dashboard TY/reg links: ?preview=true (not WP core post preview).
		$wi_preview_flag = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
		// Placeholder from email merge tags; must use raw lid — absint( '[lead_id]' ) is always 0.
		$lead_id_raw = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
		$is_dashboard_lid_placeholder = ( '[lead_id]' === $lead_id_raw );

		// Check if current user has editor access for this particular post/page
		$has_editor_access = current_user_can( 'manage_options' )
			|| current_user_can( 'edit_published_pages' )
			|| current_user_can( 'administrator' );

		// WI Host/Support/Admin roles often lack WP's generic page caps but must still open dashboard preview links.
		if ( ! $has_editor_access && is_user_logged_in() ) {
			$user  = wp_get_current_user();
			$roles = is_array( $user->roles ) ? $user->roles : array();
			if ( array_intersect( array( 'webinarignition_host', 'webinarignition_support', 'webinarignition_admin' ), $roles ) ) {
				$has_editor_access = true;
			}
		}

		$wi_inner_ok = (
			is_preview()
			|| self::webinarignition_is_builder_preview()
			|| ! empty( $preview_auto_thankyou )
			|| ! empty( $preview_webinar )
			|| ! empty( $preview_replay )
			|| ! empty( $preview_countdown )
			|| $wi_preview_flag
			|| $is_dashboard_lid_placeholder
		);

		// Dashboard TY merge link: ?thankyou&preview=true&lid=[lead_id] — some customer roles can edit content
		// but do not have edit_published_pages (e.g. custom roles). Keep narrow: TY markers + logged in + edit_posts.
		if (
			! $has_editor_access
			&& $wi_inner_ok
			&& is_user_logged_in()
			&& current_user_can( 'edit_posts' )
			&& isset( $_GET['thankyou'] )
			&& $wi_preview_flag
			&& $is_dashboard_lid_placeholder
		) {
			$has_editor_access = true;
		}

		return ( $has_editor_access && $wi_inner_ok );
	}

	public static function webinarignition_url_has_valid_wc_order_id() {
		// ! TODO: Use nonce verification if possible.
		if ( isset( $_GET['order'] ) ) {
			$order_id = absint( $_GET['order'] );
			if ( ! empty( $order_id ) && class_exists( 'WooCommerce' ) ) {
				$order = wc_get_order( $order_id );

				if ( ! empty( $order ) ) {
					return $order_id;
				}
			}
		} elseif ( isset( $_GET['order_id'] ) ) {
			$order_id = absint( $_GET['order_id'] );
			if ( ! empty( $order_id ) && class_exists( 'WooCommerce' ) ) {
				$order = wc_get_order( $order_id );

				if ( ! empty( $order ) ) {
					return $order_id;
				}
			}
		}elseif ( isset( $_GET['order_key'] ) ) {

			$order_key =  $_GET['order_key'] ;

			if ( ! empty( $order_key ) && class_exists( 'WooCommerce' ) ) {

				global $wpdb;
				$table_name = $wpdb->prefix . 'wc_order_operational_data';

				$order_id = $wpdb->get_var( $wpdb->prepare(
					"SELECT order_id FROM $table_name WHERE order_key = %s",
					$order_key
				) );
				if ( $order_id ) {
				$order = wc_get_order( $order_id );
				}

				if ( ! empty( $order ) ) {
					return $order_id;
				}
			}
		}

		return false;
	}

	public static function webinarignition_url_is_calendar_page() {
		// Do not gate on global $post — it can be unset during early routing (e.g. email client opens
		// TY URL with ?googlecalendar=1); without this, users land on TY HTML instead of google.php redirect.
		$googlecalendarA = sanitize_text_field( filter_input( INPUT_GET, 'googlecalendarA' ) );
		$icsA            = sanitize_text_field( filter_input( INPUT_GET, 'icsA' ) );
		$googlecalendar  = sanitize_text_field( filter_input( INPUT_GET, 'googlecalendar' ) );
		$ics             = sanitize_text_field( filter_input( INPUT_GET, 'ics' ) );

		return (
			! empty( $googlecalendarA ) ||
			! empty( $icsA ) ||
			! empty( $googlecalendar ) ||
			! empty( $ics )
		);
	}

	/**
	 * Return auto redirect URL only when enabled and has valid URL, false otherwise
	 *
	 * @param obj $webinar_data The webinar data.
	 */
	public static function webinarignition_get_auto_redirect_url( $webinar_data ) {

		if (
			isset( $webinar_data->auto_redirect ) &&
			'redirect' === $webinar_data->auto_redirect &&
			isset( $webinar_data->auto_redirect_url ) &&
			wp_http_validate_url( $webinar_data->auto_redirect_url, FILTER_VALIDATE_URL )
		) {
			return $webinar_data->auto_redirect_url;
		}

		return false;
	}

	public static function webinarignition_get_webinarignition_email_verification_template() { 
		// Always generate the new template
		ob_start();
		?>
		<table border="0" cellpadding="0" cellspacing="0" width="100%">
			<tr>
				<td bgcolor="#ffffff" align="center" style="padding: 10px 20px 10px 20px;">
					<table border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px;">
						<!-- Main Content -->
						<tr>
							<td bgcolor="#ffffff" style="padding: 30px 30px 30px 30px;">
								<table border="0" cellpadding="0" cellspacing="0" width="100%">
									<tr>
										<td align="center">
											<h2 style="color: #333333; font-family: "Segoe UI", "Arial", sans-serif; font-size: 28px; font-weight: 600; margin: 0; padding: 0;">
												<?php esc_html_e( 'Verify Your Email Address', 'webinar-ignition' ); ?>
											</h2>
										</td>
									</tr>
									<tr>
										<td align="center" style="padding: 0 0 20px 0;">
											<p style="color: #666666; font-family: "Segoe UI", "Arial", sans-serif; font-size: 16px; line-height: 24px; margin: 0; padding: 0;">
												<?php esc_html_e( 'Thank you for signing up! To complete your registration, please use the verification code below:', 'webinar-ignition' ); ?>
											</p>
										</td>
									</tr>
									 
									<!-- Verification Code Box -->
									<tr>
										<td align="center" style="padding: 0px 0 30px 0;">
											<table border="0" cellpadding="0" cellspacing="0">
												<tr>
													<td align="center" bgcolor="#f8f9fa" style="border: 2px dashed #dee2e6; border-radius: 12px; padding: 30px 40px;">
														<div style="background: #ffffff; border-radius: 8px; padding: 20px 30px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
															<p style="color: #6c757d; font-family: "Segoe UI", "Arial", sans-serif; font-size: 14px; font-weight: 600; margin: 0 0 10px 0; padding: 0; text-transform: uppercase; letter-spacing: 1px;">
																<?php esc_html_e( 'Your Verification Code', 'webinar-ignition' ); ?>
															</p>
															<h1 style="color: #e44d1b; font-family: "Courier New", monospace; font-size: 36px; font-weight: 700; letter-spacing: 8px; margin: 0; padding: 0; text-decoration: none;">
																{VERIFICATION_CODE}
															</h1>
														</div>
													</td>
												</tr>
											</table>
										</td>
									</tr>
									 
									<!-- Instructions -->
									<tr>
										<td align="center">
											<p style="color: #666666; font-family: "Segoe UI", "Arial", sans-serif; font-size: 14px; line-height: 20px; margin: 0; padding: 0;">
												<?php esc_html_e( 'Enter this code to complete registration.', 'webinar-ignition' ); ?>
											</p>
										</td>
									</tr>
								</table>
							</td>
						</tr>
						
						<!-- Footer -->
						<tr>
							<td bgcolor="#f8f9fa" style="padding: 10px 30px 10px 30px;">
								<table border="0" cellpadding="0" cellspacing="0" width="100%">
									<tr>
										<td align="center">
											<p style="color: #6c757d; font-family: "Segoe UI", "Arial", sans-serif; font-size: 12px; line-height: 18px; margin: 0; padding: 0;">
												<?php esc_html_e( 'If you didn\'t request this verification, please ignore this email.', 'webinar-ignition' ); ?>
											</p>
										</td>
									</tr>
									<tr>
										<td align="center" style="padding: 0;">
											<p style="color: #6c757d; font-family: "Segoe UI", "Arial", sans-serif; font-size: 12px; margin: 0; padding: 0;">
												<?php 
												echo do_shortcode('[webinarignition_footer]');
												?>
											</p>
										</td>
									</tr>
								</table>
							</td>
						</tr>
					</table>
				</td>
			</tr>
		</table>
		<?php
		return ob_get_clean();
	}

	/**
	 * Whether a WI campaign locale uses right-to-left script.
	 *
	 * @param string $locale WP locale string.
	 * @return bool
	 */
	public static function webinarignition_locale_is_rtl( $locale ) {
		$locale = trim( (string) $locale );
		if ( '' === $locale ) {
			return false;
		}
		$rtl_locales = array( 'ar', 'ary', 'azb', 'ckb', 'fa_IR', 'he_IL', 'ps', 'ug_CN', 'ur' );
		if ( in_array( $locale, $rtl_locales, true ) ) {
			return true;
		}
		$primary = strtok( $locale, '_' );
		if ( in_array( $primary, array( 'ar', 'he', 'fa', 'ur', 'ps', 'ug', 'ckb', 'azb' ), true ) ) {
			return true;
		}
		if ( function_exists( 'is_rtl' ) && self::webinarignition_get_current_locale() === $locale ) {
			return (bool) is_rtl();
		}
		return false;
	}

	/**
	 * W3C lang attribute from a WP locale string.
	 *
	 * @param string $locale WP locale string.
	 * @return string
	 */
	public static function webinarignition_get_participant_html_lang_attr( $locale ) {
		$locale = trim( (string) $locale );
		if ( '' === $locale ) {
			return '';
		}
		if ( function_exists( 'sanitize_locale_name' ) ) {
			$san = sanitize_locale_name( $locale );
			if ( is_string( $san ) && '' !== $san ) {
				$locale = $san;
			}
		}
		$parts = explode( '_', $locale );
		if ( count( $parts ) > 1 ) {
			return strtolower( $parts[0] ) . '-' . strtoupper( $parts[1] );
		}
		return strtolower( $locale );
	}

	/**
	 * Resolve campaign id on participant front-end requests (reg/TY/shortcode pages).
	 *
	 * @return int
	 */
	public static function wi_resolve_campaign_id_for_front_request() {
		if ( is_admin() ) {
			return 0;
		}
		if ( function_exists( 'wi_request_explicit_campaign_id_from_query' ) ) {
			$explicit = (int) wi_request_explicit_campaign_id_from_query();
			if ( $explicit > 0 ) {
				return $explicit;
			}
		}
		if ( ! empty( $_GET['webinar'] ) ) {
			$webinar_id = sanitize_text_field( wp_unslash( $_GET['webinar'] ) );
			$protected  = self::webinarignition_is_webinar_id_protected( $webinar_id );
			if ( ! empty( $protected ) ) {
				return (int) $protected;
			}
			// webinar=1 with live/preview is a room flag, not campaign id 1.
			if ( ! ( function_exists( 'wi_request_webinar_query_is_room_mode_flag' ) && wi_request_webinar_query_is_room_mode_flag() )
				&& is_numeric( $webinar_id ) ) {
				return (int) $webinar_id;
			}
		}
		$post_id = (int) get_the_ID();
		if ( $post_id < 1 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( $post_id > 0 ) {
			$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
			if ( $campaign_id < 1 ) {
				$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
			}
			if ( $campaign_id > 0 ) {
				return $campaign_id;
			}
		}
		$query_id = (int) get_query_var( 'wi_webinar_id' );
		if ( $query_id > 0 ) {
			return $query_id;
		}
		return 0;
	}

	/**
	 * WP-Standard document chrome (THEMA-wi-wp-standard-sprache, Tobias): logged-in user = user
	 * locale, anonymous = site locale. `<html lang>`, theme and admin bar follow WordPress, NOT the
	 * campaign language.
	 *
	 * This previously resolved the request's campaign (page meta / ?webinar / query var) and forced
	 * the WHOLE document — theme chrome included — into the campaign language via an unpaired
	 * set_locale(). That is what made multi-language block pages print `<html lang="es-ES">` while a
	 * de_DE user was logged in, and what leaked a later block's campaign language into the chrome.
	 *
	 * The campaign language still governs WI surfaces (blocks, grid cards, forms, funnel content);
	 * those arm it transiently themselves (enter_block_locale / set_locale) and restore afterwards.
	 * We only make the document itself follow the WP standard: natively switch to the logged-in
	 * user's locale on the front end. We deliberately do NOT arm $wi_participant_html_locale here —
	 * that variable is the campaign/surface locale read by the surface filters and must stay empty
	 * while chrome renders. The native switch makes WP core + theme translations resolve in the
	 * user/site locale, and `<html lang>/dir` follow automatically via determine_locale().
	 */
	public static function webinarignition_prime_participant_html_locale_early() {
		if ( is_admin() || ! is_user_logged_in() || ! function_exists( 'get_user_locale' ) || ! function_exists( 'switch_to_locale' ) ) {
			return;
		}
		$user_locale = (string) get_user_locale();
		if ( '' === $user_locale || $user_locale === get_locale() ) {
			return;
		}
		switch_to_locale( $user_locale );
	}

	/**
	 * Render the visible admin bar in the logged-in user's locale on WI participant pages.
	 *
	 * The campaign arm (webinarignition_set_locale) stays active for the whole request on a page
	 * linked to a campaign, so determine_locale() hands the campaign language to everything that
	 * renders after the participant surface — including WordPress' own admin bar in wp_footer.
	 * The admin bar is chrome, not participant content: it follows the WP standard (logged-in
	 * user locale), exactly like the host tools inside the room already do through
	 * webinarignition_enter_locale() (THEMA-wi-wp-standard-sprache, §35).
	 *
	 * Deliberately narrow: only logged-in users, only while the participant arm is active, and
	 * only for the duration of the admin bar build + render. The paired restore on
	 * wp_after_admin_bar_render() puts the campaign language back, so the rest of the footer and
	 * every participant string stay untouched. Guests and non-WI requests never enter this scope.
	 *
	 * Uses webinarignition_get_chrome_locale() — the profile language or the raw site locale, NOT
	 * get_user_locale(), which falls back to the armed campaign language for a profile on
	 * "Site Default" (the most common case, see that helper).
	 *
	 * @param WP_Admin_Bar|null $wp_admin_bar Admin bar instance (unused).
	 * @return void
	 */
	public static function webinarignition_admin_bar_enter_user_locale( $wp_admin_bar = null ) {
		if ( is_admin() || ! is_user_logged_in() || '' === self::$wi_participant_html_locale ) {
			return;
		}
		$chrome_locale = self::webinarignition_get_chrome_locale();
		if ( '' === $chrome_locale ) {
			return;
		}
		self::$wi_admin_bar_locale_restore = self::webinarignition_enter_locale( $chrome_locale );
	}

	/**
	 * Put the participant (campaign) locale back after the admin bar has rendered.
	 *
	 * Mirrors webinarignition_admin_bar_enter_user_locale(); a no-op when no scope was opened.
	 *
	 * @return void
	 */
	public static function webinarignition_admin_bar_restore_locale() {
		if ( is_callable( self::$wi_admin_bar_locale_restore ) ) {
			call_user_func( self::$wi_admin_bar_locale_restore );
		}
		self::$wi_admin_bar_locale_restore = null;
	}

	/**
	 * `<html lang>` follows the logged-in user on WI participant pages (chrome, WP standard).
	 *
	 * get_bloginfo('language') resolves through determine_locale(), so while the campaign arm is
	 * active it prints the campaign tag into the document — even though that tag (and the visible
	 * admin bar) is chrome, not participant content. The participant surfaces keep the campaign
	 * language through their own MO load and the determine_locale filter; only this one attribute
	 * is corrected. Anonymous requests are untouched (site locale), and nothing outside a WI
	 * participant request (arm empty) is affected.
	 *
	 * @param string $output  Space-separated language attributes.
	 * @param string $doctype Doctype: 'html' or 'xhtml'.
	 * @return string
	 */
	public static function webinarignition_filter_language_attributes_for_user_locale( $output, $doctype = 'html' ) {
		// The language_attributes filter also runs in WordPress' very early failure path: a DB
		// outage calls dead_db() -> wp_die(), which renders the error page in wp-settings.php
		// BEFORE wp-includes/pluggable.php is loaded (the plugin that loses the DB is included
		// during the plugin loop; pluggable.php comes after it). The pluggable functions used
		// here are undefined then, so calling them fatals and turns the readable "database error"
		// page into a white screen. Bail out untouched when the WP runtime is not ready yet.
		if ( ! function_exists( 'is_admin' ) || ! function_exists( 'is_user_logged_in' ) ) {
			return $output;
		}
		if ( is_admin() || ! is_user_logged_in() || '' === self::$wi_participant_html_locale ) {
			return $output;
		}
		$output = (string) $output;
		if ( false === strpos( $output, 'lang="' ) ) {
			return $output;
		}
		$tag = str_replace( '_', '-', self::webinarignition_get_chrome_locale() );
		if ( '' === $tag ) {
			return $output;
		}
		// Only the plain lang attribute is replaced (limit 1); a following xml:lang stays as is.
		return preg_replace( '/\blang="[^"]*"/', 'lang="' . esc_attr( $tag ) . '"', $output, 1 );
	}

	/**
	 * WP-standard chrome locale on a WI page: the logged-in user's PROFILE language, otherwise the
	 * raw site locale — never the campaign language.
	 *
	 * Deliberately independent of the campaign arm: participant content follows the campaign
	 * language, while the document chrome (admin bar, `<html lang>`) follows WordPress — user
	 * locale when logged in, site locale for guests (THEMA-wi-wp-standard-sprache, §35/§15).
	 *
	 * The profile value is read straight from user meta. get_user_locale() cannot be used here:
	 * since WP 6.x it ends in `$user->locale ?: get_locale()`, and once switch_to_locale() armed
	 * the campaign, get_locale() IS the campaign language. A profile on "Site Default" (empty meta,
	 * the most common case) would then hand the campaign language back as if it were the user's —
	 * the very leak this chrome fix exists to remove. get_option('WPLANG') is read directly for the
	 * same reason: it is the unswitched site default ('en_US' when unset).
	 *
	 * @return string Locale like de_DE, never empty.
	 */
	public static function webinarignition_get_chrome_locale() {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() && function_exists( 'get_user_meta' ) && function_exists( 'get_current_user_id' ) ) {
			$user_id = (int) get_current_user_id();
			if ( $user_id > 0 ) {
				$profile_locale = trim( (string) get_user_meta( $user_id, 'locale', true ) );
				// 'site-default' is the profile dropdown's value for "Site Default"; both it and
				// an empty value mean "no explicit user language".
				if ( '' !== $profile_locale && 0 !== strcasecmp( $profile_locale, 'site-default' ) ) {
					return $profile_locale;
				}
			}
		}
		$site_locale = function_exists( 'get_option' ) ? trim( (string) get_option( 'WPLANG' ) ) : '';
		return '' !== $site_locale ? $site_locale : 'en_US';
	}

	/**
	 * `<html lang="…">` for the participant document chrome (user / site locale, not campaign).
	 *
	 * The standalone participant templates (lp/webinar-modern.php for room/replay,
	 * thankyou_cp.php, auto-register.php, single_lead_notice_page.php) printed a hardcoded
	 * `lang="en"`, so a campaign arm could never be corrected there and a non-English install
	 * always claimed to be English. They echo this helper instead; the participant content itself
	 * is untouched and every WI surface keeps its campaign language.
	 *
	 * @return string e.g. `lang="de-DE"`.
	 */
	public static function webinarignition_get_chrome_language_attributes() {
		return 'lang="' . esc_attr( str_replace( '_', '-', self::webinarignition_get_chrome_locale() ) ) . '"';
	}

	/**
	 * Prefer the active campaign surface locale over site / user locale while a WI surface renders.
	 *
	 * Kept from the locale-global-principle work: while a block / grid card / form is rendering it
	 * arms $wi_participant_html_locale to ITS campaign language and this filter hands it out, so
	 * the surface's WI strings (and core strings inside the surface) resolve in that language.
	 * Outside any surface the variable is empty (the old whole-page campaign prime is gone) and the
	 * request keeps the WP-standard locale — logged-in user on the front end, site otherwise.
	 *
	 * @param string $locale Default locale.
	 * @return string
	 */
	public static function webinarignition_filter_determine_locale_for_participant( $locale ) {
		if ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) {
			return self::$wi_forced_admin_dashboard_locale;
		}
		if ( '' !== self::$wi_participant_html_locale ) {
			return self::$wi_participant_html_locale;
		}
		return $locale;
	}

	/**
	 * Clear participant html locale at end of request.
	 */
	public static function webinarignition_clear_participant_html_locale() {
		self::$wi_participant_html_locale = '';
	}

	/**
	 * Map a campaign language to a concrete, installable WordPress core locale (fr -> fr_FR,
	 * es -> es_ES, de_CH stays regional when a pack exists, else falls back to the primary).
	 * English (en/en_US) and unsupported values return '' — WordPress has no core catalog to
	 * install for English; WI strings are source English.
	 *
	 * @param string $lang Raw stored campaign language (webinar_lang / settings_language).
	 * @return string Installable WP locale, or '' when nothing to install.
	 */
	public static function webinarignition_resolve_installable_wp_locale( $lang ) {
		$lang   = trim( (string) $lang );
		if ( '' === $lang ) {
			return '';
		}
		$locale = self::webinarignition_resolve_participant_locale( $lang );
		if ( '' === $locale || 'en' === strtolower( substr( $locale, 0, 2 ) ) ) {
			return '';
		}
		if ( ! function_exists( 'get_available_languages' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		}
		$installed = function_exists( 'get_available_languages' ) ? get_available_languages() : array();
		if ( in_array( $locale, $installed, true ) ) {
			return $locale;
		}
		if ( ! function_exists( 'wp_get_available_translations' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		}
		$translations = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();
		if ( isset( $translations[ $locale ] ) ) {
			return $locale;
		}
		// Bare slug (fr/es/de/…): map to the first primary WP locale of that language.
		$short = strtolower( (string) preg_replace( '/[_-].*$/', '', $locale ) );
		if ( '' !== $short ) {
			foreach ( array_keys( $translations ) as $wp_locale ) {
				if ( 0 === strpos( strtolower( (string) $wp_locale ), $short . '_' ) ) {
					return (string) $wp_locale;
				}
			}
		}
		return '';
	}

	/**
	 * Install the WP core language pack for a campaign language when it is missing — the manual
	 * create flow already does this via webinarignition_ajax_get_date_in_chosen_language
	 * (inc/callback.php), the KI/AI create path and existing campaigns did not. Core month and
	 * weekday names (date_i18n/wp_date) only localize once that pack is on the server, so a
	 * French webinar on a German-only install rendered English months ("15. September 2026").
	 *
	 * Tobias 2026-09-07: NOT limited to languages WI translates itself — the create UI offers
	 * both (languages WI ships AND languages only WordPress has). Any campaign language whose
	 * WP core pack exists gets it, because the goal is the correct date/time format. The locale
	 * is resolved via wp_get_available_translations(), so only real, installable WP locales are
	 * ever downloaded.
	 *
	 * Idempotent + rate-limited: skips installed/site locales and remembers failed attempts for
	 * 6h so saves cannot hammer wp.org.
	 *
	 * @param string $lang Raw campaign language.
	 * @return string Installable locale attempted/installed, or ''.
	 */
	public static function webinarignition_ensure_campaign_wp_language_pack( $lang ) {
		if ( ! function_exists( 'get_locale' ) || ! function_exists( 'get_transient' ) ) {
			return '';
		}
		$locale = self::webinarignition_resolve_installable_wp_locale( $lang );
		if ( '' === $locale || 'en_US' === $locale || $locale === get_locale() ) {
			return $locale;
		}
		if ( ! function_exists( 'get_available_languages' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		}
		$installed = function_exists( 'get_available_languages' ) ? get_available_languages() : array();
		if ( in_array( $locale, $installed, true ) ) {
			return $locale;
		}
		$transient_key = 'wi_wp_lang_pack_' . strtolower( (string) str_replace( array( '-', ' ' ), '_', $locale ) );
		if ( get_transient( $transient_key ) ) {
			return $locale;
		}
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( ! function_exists( 'wp_download_language_pack' ) ) {
			return $locale;
		}
		$result = wp_download_language_pack( $locale );
		if ( ! is_wp_error( $result ) && ! empty( $result ) ) {
			return $locale;
		}
		set_transient( $transient_key, 1, 6 * HOUR_IN_SECONDS );
		return $locale;
	}

	/**
	 * Queue a campaign's language for a deferred WP pack install when its option is saved.
	 * Covers manual saves AND AI/KI webinar creation (both write webinarignition_campaign_{id}).
	 *
	 * @param string $option_name Option name from updated_option/added_option.
	 * @return void
	 */
	public static function webinarignition_maybe_queue_campaign_wp_language_pack( $option_name ) {
		$option_name = (string) $option_name;
		if ( 0 !== strpos( $option_name, 'webinarignition_campaign_' ) ) {
			return;
		}
		$webinar_data = get_option( $option_name );
		if ( ! is_object( $webinar_data ) ) {
			return;
		}
		$lang = '';
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$lang = trim( (string) $webinar_data->webinar_lang );
		} elseif ( ! empty( $webinar_data->settings_language ) ) {
			$lang = trim( (string) $webinar_data->settings_language );
		}
		if ( '' === $lang ) {
			return;
		}
		$locale = self::webinarignition_resolve_installable_wp_locale( $lang );
		if ( '' === $locale || 'en_US' === $locale || $locale === get_locale() ) {
			return;
		}
		self::$wi_wp_lang_pack_queue[ $locale ] = true;
	}

	/**
	 * Install every WP core language pack queued during this request (runs on shutdown so the
	 * campaign save / AI creation response is not slowed by the download).
	 *
	 * @return void
	 */
	public static function webinarignition_process_queued_wp_language_packs() {
		foreach ( array_keys( self::$wi_wp_lang_pack_queue ) as $locale ) {
			self::webinarignition_ensure_campaign_wp_language_pack( $locale );
		}
		self::$wi_wp_lang_pack_queue = array();
	}

	/**
	 * Backfill (Tobias 2026-09-07): install the WP core language pack for every EXISTING
	 * campaign whose language is missing its pack, so already-published webinars get correct
	 * month/weekday names too. Runs at most once an hour and installs up to two packs per run —
	 * bounded work per request, self-completes over a few runs.
	 *
	 * @return void
	 */
	public static function webinarignition_backfill_campaign_wp_language_packs() {
		if ( ! function_exists( 'get_transient' ) || ! function_exists( 'wp_doing_cron' ) ) {
			return;
		}
		if ( get_option( 'wi_wp_lang_pack_backfill_done_v2' ) ) {
			return;
		}
		// Only run where a download is welcome: admin pages, cron, or an explicit manage_options user.
		$wi_is_admin_ctx = ( is_admin() && current_user_can( 'manage_options' ) ) || wp_doing_cron();
		if ( ! $wi_is_admin_ctx ) {
			return;
		}
		if ( get_transient( 'wi_wp_lang_pack_backfill_hour' ) ) {
			return;
		}
		set_transient( 'wi_wp_lang_pack_backfill_hour', 1, HOUR_IN_SECONDS );

		$remaining = get_option( 'wi_wp_lang_pack_backfill_queue_v2', false );
		if ( false === $remaining ) {
			global $wpdb;
			$names = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					'webinarignition_campaign_%'
				)
			);
			$langs = array();
			foreach ( (array) $names as $name ) {
				$data = get_option( $name );
				if ( ! is_object( $data ) ) {
					continue;
				}
				$lang = '';
				if ( ! empty( $data->webinar_lang ) ) {
					$lang = trim( (string) $data->webinar_lang );
				} elseif ( ! empty( $data->settings_language ) ) {
					$lang = trim( (string) $data->settings_language );
				}
				if ( '' === $lang ) {
					continue;
				}
				$locale = self::webinarignition_resolve_installable_wp_locale( $lang );
				if ( '' !== $locale && 'en_US' !== $locale ) {
					$langs[ $locale ] = true;
				}
			}
			$remaining = array_keys( $langs );
		}
		$remaining = array_values( (array) $remaining );

		if ( empty( $remaining ) ) {
			delete_option( 'wi_wp_lang_pack_backfill_queue_v2' );
			update_option( 'wi_wp_lang_pack_backfill_done_v2', 1, false );
			return;
		}

		$done_now = array_splice( $remaining, 0, 2 );
		foreach ( $done_now as $locale ) {
			self::webinarignition_ensure_campaign_wp_language_pack( $locale );
		}
		if ( empty( $remaining ) ) {
			delete_option( 'wi_wp_lang_pack_backfill_queue_v2' );
			update_option( 'wi_wp_lang_pack_backfill_done_v2', 1, false );
		} else {
			update_option( 'wi_wp_lang_pack_backfill_queue_v2', $remaining, false );
		}
	}
}
add_filter( 'determine_locale', array( 'WebinarignitionManager', 'webinarignition_filter_determine_locale_for_participant' ), 999 );
add_filter( 'load_translation_file', array( 'WebinarignitionManager', 'webinarignition_filter_admin_dashboard_translation_file' ), 999, 3 );
add_action( 'template_redirect', array( 'WebinarignitionManager', 'webinarignition_prime_participant_html_locale_early' ), 100 );
// WP chrome on WI participant pages (THEMA-wi-wp-standard-sprache, §35): the visible admin bar
// and <html lang> follow the logged-in user locale, while the participant content keeps the
// campaign language. The admin bar scope opens before core builds its nodes and closes right
// after the bar rendered, so nothing else in the footer is affected.
add_action( 'admin_bar_menu', array( 'WebinarignitionManager', 'webinarignition_admin_bar_enter_user_locale' ), PHP_INT_MIN );
add_action( 'wp_after_admin_bar_render', array( 'WebinarignitionManager', 'webinarignition_admin_bar_restore_locale' ), PHP_INT_MAX );
add_filter( 'language_attributes', array( 'WebinarignitionManager', 'webinarignition_filter_language_attributes_for_user_locale' ), 999, 2 );
add_action( 'shutdown', array( 'WebinarignitionManager', 'webinarignition_clear_participant_html_locale' ), 9999 );
add_action( 'updated_option', array( 'WebinarignitionManager', 'webinarignition_flush_webinar_data_cache' ) );
add_action( 'added_option', array( 'WebinarignitionManager', 'webinarignition_flush_webinar_data_cache' ) );
add_action( 'deleted_option', array( 'WebinarignitionManager', 'webinarignition_flush_webinar_data_cache' ) );
// WP core language packs for campaign languages (dates/months, THEMA-wi-wp-standard-sprache):
// queue on every campaign save (manual + AI/KI creation), install on shutdown, plus a bounded
// hourly backfill for campaigns that already exist without their pack.
add_action( 'updated_option', array( 'WebinarignitionManager', 'webinarignition_maybe_queue_campaign_wp_language_pack' ) );
add_action( 'added_option', array( 'WebinarignitionManager', 'webinarignition_maybe_queue_campaign_wp_language_pack' ) );
add_action( 'shutdown', array( 'WebinarignitionManager', 'webinarignition_process_queued_wp_language_packs' ), 5 );
add_action( 'init', array( 'WebinarignitionManager', 'webinarignition_backfill_campaign_wp_language_packs' ), 20 );
