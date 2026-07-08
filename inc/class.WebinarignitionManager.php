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

	public static function webinarignition_is_webinarignition() {
		global $post;

		if ( empty( $post ) ) {
			return false;
		}

		if ( ! empty( $_GET['webinar'] ) ) { // Maybe shortcode page
			$webinar_id = urlencode( $_GET['webinar'] );
			$is_webinar_id_protected = self::webinarignition_is_webinar_id_protected( $webinar_id );

			if ( ! empty( $is_webinar_id_protected ) ) {
				$webinar_id = $is_webinar_id_protected;
			}
			$webinar_data = self::webinarignition_get_webinar_data( $webinar_id );

			if (
				! empty( $webinar_data )
				&& WebinarignitionPowerupsShortcodes::webinarignition_is_enabled( $webinar_data )
			) {
				return $webinar_data;
			}
		} else { // Maybe wi page
			$webinar_id = absint( get_post_meta( $post->ID, 'webinarignitionx_meta_box_select', true ) ); // Check if webinar page

			if ( empty( $webinar_id ) ) {
				return false;
			}

			$is_webinar_id_protected = self::webinarignition_is_webinar_id_protected( $webinar_id );

			if ( ! empty( $is_webinar_id_protected ) ) {
				$webinar_id = $is_webinar_id_protected;
			}

			// Return Option Object:
			$webinar_data = self::webinarignition_get_webinar_data( $webinar_id );

			if ( ! empty( $webinar_data ) ) {
				return $webinar_data;
			}
		}//end if

		return false;
	}

	public static function webinarignition_get_webinar_data( $id ) {

		if ( defined( 'WI_WEBINAR_DATA_POST' ) && WI_WEBINAR_DATA_POST ) {
			return self::webinarignition_get_webinar_post_data( $id );
		}

		$webinar_data = get_option( 'webinarignition_campaign_' . $id );
		
		// Safety check: If webinar_data is false, log and return false
		if ( ! $webinar_data ) {
			return false;
		}
		
		$id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );

		if ( ! empty( $id_to_hash[ $id ] ) && $id_to_hash[ $id ] && $webinar_data && is_object( $webinar_data ) ) {
			$webinar_data->hash_id = $id_to_hash[ $id ];
		}
		$webinar_data = self::webinarignition_trimObject($webinar_data);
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
		return $webinar_data;
	}

	private static function webinarignition_apply_field_defaults( $webinar_data ) {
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
			error_log( 'Request failed: ' . $response_room->get_error_message() );
			return false;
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
		global $wpdb;
		$table = "{$wpdb->prefix}webinarignition";
		$webinar_post_id = $wpdb->get_var( $wpdb->prepare( "SELECT postID FROM {$table} W WHERE W.ID=%d", array( $webinar_id ) ) );
		return absint( $webinar_post_id );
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

	private static function webinarignition_locale_variants( $locale ) {
		$locale   = trim( (string) $locale );
		$variants = array();
		if ( '' !== $locale ) {
			$variants[] = $locale;
		}
		if ( preg_match( '/^([a-z]{2,3})[-_]/i', $locale, $m ) ) {
			$lang = strtolower( $m[1] );
			if ( ! in_array( $lang, $variants, true ) ) {
				$variants[] = $lang;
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
	 * Force webinar-ignition textdomain locale for the active admin dashboard screen.
	 *
	 * @param object $webinar_data Campaign option object.
	 */
	public static function webinarignition_arm_admin_dashboard_locale( $webinar_data ) {
		if ( ! is_admin() || ! is_object( $webinar_data ) ) {
			return;
		}
		$effective = self::webinarignition_get_admin_webinar_locale( $webinar_data );
		if ( '' === $effective ) {
			self::$wi_forced_admin_dashboard_locale = '';
			return;
		}
		self::$wi_forced_admin_dashboard_locale = $effective;
		self::webinarignition_set_locale( $webinar_data );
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
			foreach ( self::webinarignition_mofile_paths_for_locale_slug( $san, $text_domain ) as $mo_file ) {
				if ( is_readable( $mo_file ) ) {
					return $mo_file;
				}
			}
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
		if ( is_object( $webinar_data ) ) {
			$locale = is_admin()
				? self::webinarignition_get_admin_webinar_locale( $webinar_data )
				: self::webinarignition_get_webinar_locale( $webinar_data );
			if ( '' !== $locale ) {
				return $locale;
			}
		}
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
	 * Set locale based on webinar
	 *
	 * @param obj $webinar_data The webinar data.
	 */
	public static function webinarignition_set_locale( $webinar_data ) {
		$text_domain = 'webinar-ignition';

		if ( is_singular( 'page' ) && ! is_admin() && is_object( $webinar_data ) ) {
			$page_id = (int) get_queried_object_id();
			if ( $page_id < 1 ) {
				$page_id = (int) get_the_ID();
			}
			if ( $page_id > 0 ) {
				$linked_id = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
				if ( $linked_id < 1 ) {
					$linked_id = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
				}
				if ( $linked_id > 0 && isset( $webinar_data->id ) && (int) $webinar_data->id !== $linked_id ) {
					return;
				}
			}
		}

		$effective = is_admin()
			? self::webinarignition_get_admin_webinar_locale( $webinar_data )
			: self::webinarignition_get_webinar_locale( $webinar_data );
		if ( '' === $effective ) {
			self::$wi_participant_html_locale = '';
			return;
		}

		$current_locale = function_exists( 'get_locale' ) ? get_locale() : self::webinarignition_get_current_locale();
		$switched       = false;
		if ( $current_locale !== $effective && function_exists( 'switch_to_locale' ) ) {
			$switched = (bool) switch_to_locale( $effective );
			if ( $switched ) {
				++self::$wi_locale_switch_depth;
			}
		}

		self::$wi_participant_html_locale = $effective;

		$mo_file = self::webinarignition_get_mofile_for_locale( $effective, $text_domain );
		if ( '' !== $mo_file ) {
			unload_textdomain( $text_domain, true );
			load_textdomain( $text_domain, $mo_file );
			if ( function_exists( 'load_plugin_textdomain' ) && ( ( is_admin() && '' !== self::$wi_forced_admin_dashboard_locale ) || ( ! is_admin() && '' !== self::$wi_participant_html_locale ) || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && '' !== self::$wi_participant_html_locale ) ) ) {
				load_plugin_textdomain( $text_domain, false, dirname( plugin_basename( WEBINARIGNITION_PLUGIN_FILE ) ) . '/languages' );
			}
		}
	}

	/**
	 * Restore webinar locale if changed previously
	 *
	 * @param obj $webinar_data The webinar data.
	 */
	public static function webinarignition_restore_locale( $webinar_data ) {
		self::$wi_forced_admin_dashboard_locale = '';
		if ( self::$wi_locale_switch_depth > 0 && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
			--self::$wi_locale_switch_depth;
		}

		$text_domain = 'webinar-ignition';
		$mo_file     = self::webinarignition_get_mofile_for_locale( self::webinarignition_get_current_locale(), $text_domain );
		if ( '' !== $mo_file ) {
			unload_textdomain( $text_domain, true );
			load_textdomain( $text_domain, $mo_file );
		}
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
		if ( ! empty( $applang ) ) {
			$resolved = self::webinarignition_resolve_participant_locale( $applang );
			if ( '' !== $resolved && function_exists( 'switch_to_locale' ) ) {
				switch_to_locale( $resolved );
			}
			$mo_file = self::webinarignition_get_mofile_for_locale( $applang );
			if ( '' !== $mo_file ) {
				unload_textdomain( 'webinar-ignition', true );
				load_textdomain( 'webinar-ignition', $mo_file );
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
			! empty( $webinar_data->auto_action_time ) && (
				! empty( $webinar_data->auto_action_copy )
				|| ( ! empty( $webinar_data->auto_action_btn_copy ) && ! empty( $webinar_data->auto_action_url ) )
			)
		) {
			$webinar_main_auto_action = array(
				'is_main' => true,
				'auto_action_time' => $webinar_data->auto_action_time,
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
		// Modern Room canonical base: prefer the shared resolver (custom_webinar_page -> registration
		// permalink -> campaign post) so master switch, mail, calendar, and preview links never diverge
		// from the room the participant actually sees. Falls through to legacy lookup only if empty.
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
			if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'id' ) && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
				$resolved = wi_get_default_registration_page_id_for_campaign( (int) $webinar_data->id );
				if ( $resolved > 0 ) {
					return self::wi_ensure_absolute_email_url( get_the_permalink( $resolved ) );
				}
			}

			$fallback = is_object( $webinar_data ) && property_exists( $webinar_data, 'id' )
				? self::webinarignition_get_webinar_post_id( $webinar_data->id )
				: 0;
			if ( ! empty( $fallback ) ) {
				return self::wi_ensure_absolute_email_url( get_the_permalink( $fallback ) );
			}

			if ( is_array( $page_id ) && ! empty( $page_id ) ) {
				$first = (int) reset( $page_id );
				if ( $first > 0 ) {
					return self::wi_ensure_absolute_email_url( get_the_permalink( $first ) );
				}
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
		if ( isset( $_GET['lid'] ) ) {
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
	 * Override html lang/dir on participant surfaces after webinarignition_set_locale().
	 *
	 * @param string $output Default language_attributes() output.
	 * @return string
	 */
	public static function webinarignition_filter_participant_language_attributes( $output ) {
		$locale = self::$wi_participant_html_locale;
		if ( '' === $locale ) {
			return $output;
		}
		$lang = self::webinarignition_get_participant_html_lang_attr( $locale );
		$dir  = self::webinarignition_locale_is_rtl( $locale ) ? ' dir="rtl"' : '';
		return 'lang="' . esc_attr( $lang ) . '"' . $dir;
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
		if ( ! empty( $_GET['webinar'] ) ) {
			$webinar_id = sanitize_text_field( wp_unslash( $_GET['webinar'] ) );
			$protected  = self::webinarignition_is_webinar_id_protected( $webinar_id );
			if ( ! empty( $protected ) ) {
				return (int) $protected;
			}
			if ( is_numeric( $webinar_id ) ) {
				return (int) $webinar_id;
			}
		}
		$post_id = (int) get_the_ID();
		if ( $post_id < 1 ) {
			$post_id = (int) get_queried_object_id();
		}
		if ( $post_id > 0 ) {
			$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
			if ( $campaign_id < 1 ) {
				$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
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
	 * Set campaign locale before theme outputs html lang/dir (block themes + GB reg pages).
	 */
	public static function webinarignition_prime_participant_html_locale_early() {
		$webinar_id = self::wi_resolve_campaign_id_for_front_request();
		if ( $webinar_id < 1 ) {
			return;
		}
		$webinar_data = self::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
		}
		if ( ! empty( $webinar_data ) && is_object( $webinar_data ) ) {
			self::webinarignition_set_locale( $webinar_data );
		}
	}

	/**
	 * Block themes may hardcode html lang; sync lang/dir on documentElement early in head.
	 */
	public static function webinarignition_participant_html_lang_dir_early_print() {
		$locale = self::$wi_participant_html_locale;
		if ( '' === $locale ) {
		 return;
		}
		$lang = self::webinarignition_get_participant_html_lang_attr( $locale );
		$dir  = self::webinarignition_locale_is_rtl( $locale ) ? 'rtl' : 'ltr';
		echo '<script>document.documentElement.setAttribute("lang",' . wp_json_encode( $lang ) . ');document.documentElement.setAttribute("dir",' . wp_json_encode( $dir ) . ');</script>' . "\n";
	}

	/**
	 * Prefer campaign locale over site / Accept-Language on participant pages.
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
}
add_filter( 'language_attributes', array( 'WebinarignitionManager', 'webinarignition_filter_participant_language_attributes' ), 20 );
add_filter( 'determine_locale', array( 'WebinarignitionManager', 'webinarignition_filter_determine_locale_for_participant' ), 999 );
add_filter( 'load_translation_file', array( 'WebinarignitionManager', 'webinarignition_filter_admin_dashboard_translation_file' ), 999, 3 );
add_action( 'template_redirect', array( 'WebinarignitionManager', 'webinarignition_prime_participant_html_locale_early' ), 100 );
add_action( 'wp_head', array( 'WebinarignitionManager', 'webinarignition_participant_html_lang_dir_early_print' ), 0 );
add_action( 'shutdown', array( 'WebinarignitionManager', 'webinarignition_clear_participant_html_locale' ), 9999 );
