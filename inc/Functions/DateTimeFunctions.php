<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Try to move all date and time related functions into this file, then see how they can be improved.

if ( ! function_exists( 'wi_lead_date_picked_and_live_string' ) ) {
	/**
	 * Safe read of evergreen lead slot datetime (preview stubs may omit the field).
	 *
	 * @param object|null $lead Lead row.
	 * @return string
	 */
	function wi_lead_date_picked_and_live_string( $lead ) {
		if ( ! is_object( $lead ) || ! isset( $lead->date_picked_and_live ) ) {
			return '';
		}
		return trim( (string) $lead->date_picked_and_live );
	}
}

/*
 *  Translate month name if possible else just return english month
 *  @param $date string mm-dd-yyyy e.g. 12-25-2016
 *  @param $results wp options (object)
 *  */
function webinarignition_translate_date( $date, $results ) {
	$split_date = explode( '-', (string) $date );
	$d = isset( $split_date[1] ) ? $split_date[1] : '';
	$m = isset( $split_date[0] ) ? $split_date[0] : '';
	$y = isset( $split_date[2] ) ? $split_date[2] : '';

	$translated_months = explode( ',', is_object( $results ) && isset( $results->auto_translate_months ) ? (string) $results->auto_translate_months : '' );
	$month_index       = (int) $m - 1;
	if ( ! empty( $translated_months[ $month_index ] ) ) {
		$translated_month = trim( $translated_months[ $month_index ] );
		return "{$d} {$translated_month}, {$y}";
	} else {
		return gmdate( 'j M, Y', strtotime( "{$y}-{$m}-{$d}" ) );
	}
}
/**
 * @param object $webinar
 * @param string $timeString e.g. 16:20
 * @return string $time;
 */
function webinarignition_auto_custom_time( $webinar_data, $timeString ) {

	$tz = '';

	// Only display timezone abbreviation for fixed timezone.
	if ( isset( $webinar_data->auto_timezone_type ) && $webinar_data->auto_timezone_type === 'fixed' ) {
		$tz = isset( $webinar_data->auto_timezone_custom ) ? $webinar_data->auto_timezone_custom : '';
	}

	if ( ! empty( $webinar_data->time_format ) && ( $webinar_data->time_format == '12hour' || $webinar_data->time_format == '24hour' ) ) { // old formats
		$webinar_data->time_format = get_option( 'time_format', 'H:i' );
	}

	$time_format = isset( $webinar_data->time_format ) ? $webinar_data->time_format : '';

	return webinarignition_format_time( $timeString, $time_format, $tz );
}

// Attempt to create a function that can be used
// for formatting all time values in this plugin.
/**
 * webinarignition_format_time
 *
 * @param (object) $webinar
 * @param (object) $lead only required for evergreen
 * @return (string)
 */
function webinarignition_display_time( $webinar, $lead = null ) {
	if ( ! $webinar || ! is_object( $webinar ) ) {
		return '';
	}

	$append_tz = false;

	if ( class_exists( 'WiEventSchedule' ) ) {
		if ( ! empty( $lead ) ) {
			return WiEventSchedule::format_time_for_lead( $webinar, $lead );
		}
		if ( webinarignition_is_auto( $webinar ) ) {
			if ( property_exists( $webinar, 'lp_schedule_type' ) && 'fixed' === $webinar->lp_schedule_type ) {
				return WiEventSchedule::get_fixed_evergreen_time_formatted( $webinar );
			}
			return '';
		}

		return WiEventSchedule::get_live_time_formatted( $webinar, null, false );
	}

	// Legacy fallback (no kernel).
	if ( webinarignition_is_auto( $webinar ) ) {
		if ( property_exists( $webinar, 'lp_schedule_type' ) && 'fixed' === $webinar->lp_schedule_type ) {
			$timestamp = strtotime( isset( $webinar->auto_time_fixed_submit ) ? (string) $webinar->auto_time_fixed_submit : '' );
			return date_i18n( isset( $webinar->time_format ) ? $webinar->time_format : '', $timestamp );
		}
		if ( empty( $lead ) ) {
			return '';
		}
		$wi_picked_live = wi_lead_date_picked_and_live_string( $lead );
		if ( '' === $wi_picked_live ) {
			return '';
		}
		$timeString = explode( ' ', $wi_picked_live );
		$timeString = isset( $timeString[1] ) ? $timeString[1] : '';
	} else {
		$timeString = gmdate( 'H:i', strtotime( isset( $webinar->webinar_start_time ) ? (string) $webinar->webinar_start_time : '' ) );
	}

	if ( ! empty( $webinar->time_format ) && ( '12hour' === $webinar->time_format || '24hour' === $webinar->time_format ) ) {
		$webinar->time_format = get_option( 'time_format', 'H:i' );
	}

	$time_format = isset( $webinar->time_format ) ? $webinar->time_format : '';
	return webinarignition_format_time( $timeString, $time_format );
}

function webinarignition_format_time_tz( $timeString, $time_format, $tz = null, $tz_name = null ) {
	if ( in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
		$time_format = get_option( 'time_format', 'H:i' );
	}
	if ( empty( $timeString ) ) {
		return '';
	}
	$ts = strtotime( gmdate( 'Y-m-d' ) . ' ' . trim( (string) $timeString ) . ' UTC' );
	if ( false === $ts ) {
		return '';
	}
	$time = wp_date( $time_format, $ts, new DateTimeZone( 'UTC' ) );
	$time .= ' ';
	if ( ! empty( $tz ) ) {
		$time .= ' ' . $tz_name . ' (' . webinarignition_utc_to_abrc( $tz ) . ' )';
	}
	return $time;
}
function webinarignition_format_time( $timeString, $time_format, $tz = null, $tz_name = null ) {
	if ( in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
		$time_format = get_option( 'time_format', 'H:i' );
	}
	if ( empty( $timeString ) ) {
		return '';
	}
	$ts = strtotime( gmdate( 'Y-m-d' ) . ' ' . trim( (string) $timeString ) . ' UTC' );
	if ( false === $ts ) {
		return '';
	}
	$time = wp_date( $time_format, $ts, new DateTimeZone( 'UTC' ) );
	$time .= ' ';
	if ( ! empty( $tz ) ) {
		$abbr = WiDateHelpers::webinarignition_get_tz_abbr_from_name( $tz );
		if ( ! empty( $abbr ) ) {
			$time .= $abbr;
		}
	}
	return trim( $time );
}


/**
 * webinarignition_format_time
 *
 * @param (object) $webinar
 * @param (object) $lead only required for evergreen
 * @return (string)
 */
function webinarignition_display_date( $webinar, $lead = null ) {

	if ( class_exists( 'WiEventSchedule' ) && ! empty( $lead ) ) {
		return WiEventSchedule::format_date_for_lead( $webinar, $lead );
	}

	$date_format = ! empty( $webinar->date_format ) ? $webinar->date_format : ( ( webinarignition_is_auto( $webinar ) ) ? 'l, F j, Y' : get_option( 'date_format' ) );

	if ( webinarignition_is_auto( $webinar ) ) {

		if ( empty( $lead ) ) {
			return '';
		}

		$wi_picked_live = wi_lead_date_picked_and_live_string( $lead );
		if ( '' === $wi_picked_live ) {
			return '';
		}
		$dateTimeString = explode( ' ', $wi_picked_live );

	} else {
		$dateTimeString = array( '' );
	}

	$dateString = is_array( $dateTimeString ) && isset( $dateTimeString[0] ) ? $dateTimeString[0] : '';
	$date = gmdate( $date_format, strtotime( $dateString ) );

	return $date;
}

function webinarignition_event_month( $webinar, $lead = null ) {

	if ( webinarignition_is_auto( $webinar ) ) {

		if ( empty( $lead ) ) {
			return '';
		}

		$wi_picked_live = wi_lead_date_picked_and_live_string( $lead );
		if ( '' === $wi_picked_live ) {
			return '';
		}
		$dateTimeString = explode( ' ', $wi_picked_live );

	} else {
		$dateTimeString = array( '' );
	}

	$dt0 = is_array( $dateTimeString ) && isset( $dateTimeString[0] ) ? $dateTimeString[0] : '';
	return gmdate( 'M', strtotime( $dt0 ) );
}

function webinarignition_event_day( $webinar, $lead = null ) {

	if ( webinarignition_is_auto( $webinar ) ) {

		if ( empty( $lead ) ) {
			return '';
		}

		$wi_picked_live = wi_lead_date_picked_and_live_string( $lead );
		if ( '' === $wi_picked_live ) {
			return '';
		}
		$dateTimeString = explode( ' ', $wi_picked_live );

	} else {
		$dateTimeString = array( '' );
	}

	$dt0 = is_array( $dateTimeString ) && isset( $dateTimeString[0] ) ? $dateTimeString[0] : '';
	return gmdate( 'd', strtotime( $dt0 ) );
}

function webinarignition_get_tzOffset( $tzString ) {
	if ( empty( $tzString ) ) {
		$tzString = 'Pacific/Samoa'; // Todo why Somoa utc +13 ??
	}
	if (preg_match('/UTC([+-]\d+(\.\d+)?)/', $tzString, $matches)) {
        // Convert offset to valid "+HH:MM" format
        $offset = floatval($matches[1]);
        $hours = floor($offset);
        $minutes = ($offset - $hours) * 60;
        $tzString = sprintf('%+03d:%02d', $hours, abs($minutes));
    } else {

        // Assume the input is already a valid timezone identifier
        $tzString = $tzString;
    }
	$tz = new DateTimeZone( $tzString );
	$dateTime = new DateTime( 'now', $tz );
	$offset = $tz->getOffset( $dateTime ) / 3600;

	return ( $offset < 0 ? '' : '+' ) . $offset;
}



/**
@param (string) $tzName
@return (string)
 */
function webinarignition_get_timezone_offset_by_name( $tzName ) {
	if ( empty( $tzName ) ) {
		// return '' if tz is empty otherwise new \DateTimeZone will error
		return '';
	}
	if ( preg_match( '/UTC([+-]\d+(\.\d+)?)/', $tzName, $matches ) ) {
		// Convert offset to valid "+HH:MM" format
		$offset = floatval( $matches[1] );
		$hours = floor( $offset );
		$minutes = ( $offset - $hours ) * 60;
		$tzName = sprintf( '%+03d:%02d', $hours, abs( $minutes ) );
	} else {
		$tzName = $tzName;
	}
	$tz = new \DateTime( 'now', new \DateTimeZone( $tzName ) );
	$tz_offset = $tz->format( 'P' );
	$offset_parts = explode( ':', $tz_offset );
	$offset = $offset_parts[0];
	if ( ( strlen( $offset ) === 3 ) && $offset[1] === '0' ) {
		$offset = str_replace( '0', '', $offset_parts[0] );
	}
	return $offset;
}

// get max time for evergreen custom schedule
function webinarignition_get_cs_max_time( $webinar_data ) {

	if ( ! empty( $webinar_data->time_format ) && ( $webinar_data->time_format == '12hour' || $webinar_data->time_format == '24hour' ) ) { // old formats
		$webinar_data->time_format = get_option( 'time_format', 'H:i' );
	}

	if (
			isset( $webinar_data->auto_time_1 ) ||
			isset( $webinar_data->auto_time_2 ) ||
			isset( $webinar_data->auto_time_3 ) ||
			isset( $webinar_data->multiple__auto_time )
	) {

		$cs_times_h24 = array();
		foreach ( array( 'auto_time_1', 'auto_time_2', 'auto_time_3' ) as $wi_slot_key ) {
			if ( ! isset( $webinar_data->{$wi_slot_key} ) || 'no' === $webinar_data->{$wi_slot_key} ) {
				continue;
			}
			$wi_norm = class_exists( 'WiEventSchedule' )
				? WiEventSchedule::normalize_time_string( $webinar_data->{$wi_slot_key} )
				: trim( (string) $webinar_data->{$wi_slot_key} );
			if ( '' !== $wi_norm ) {
				$cs_times_h24[] = $wi_norm;
			}
		}

		$is_multiple_auto_time_enabled = WebinarignitionPowerups::webinarignition_is_multiple_auto_time_enabled( $webinar_data );

		if ( $is_multiple_auto_time_enabled && ! empty( $webinar_data->multiple__auto_time ) ) {
			foreach ( $webinar_data->multiple__auto_time as $index => $item ) {
				if ( 'no' === $item || '' === $item ) {
					continue;
				}
				$wi_norm = class_exists( 'WiEventSchedule' )
					? WiEventSchedule::normalize_time_string( $item )
					: trim( (string) $item );
				if ( '' !== $wi_norm ) {
					$cs_times_h24[] = $wi_norm;
				}
			}
		}

		if ( ! empty( $cs_times_h24 ) ) {
			rsort( $cs_times_h24 );
			return $cs_times_h24[0];
		}

		return 0;
	}//end if

	return 0;
}

function webinarignition_format_date_for_ar_service( $format, $timestamp ) {
	$formattedDate = '';
	switch ( $format ) {
		case 'MM-DD-YYYY':
			$formattedDate = gmdate( 'm-d-Y', $timestamp );
			break;
		case 'DD-MM-YYYY':
			$formattedDate = gmdate( 'd-m-Y', $timestamp );
			break;
		case 'YYYY-MM-DD':
			$formattedDate = gmdate( 'Y-m-d', $timestamp );
			break;
		default:
			$formattedDate = gmdate( 'm-d-Y', $timestamp );
			break;
	}
	return $formattedDate;
}

function webinarignition_make_delayed_date( $webinar ) {
	// Delegates to kernel for DST-correct, immutable calculation.
	// Returns a DateTimeImmutable; callers expecting mutable DateTime use format() on it.
	return WiEventSchedule::make_delayed_date( $webinar );
}

function webinarignition_tz_list() {
	$zones_array = array();
	$timestamp = time();

	foreach ( timezone_identifiers_list() as $key => $zone ) {
		$zones_array[ $key ]['zone'] = $zone;
		$zones_array[ $key ]['diff_from_GMT'] = webinarignition_get_time_tz( $timestamp, null, $zone, true );
	}
	return $zones_array;
}

function webinarignition_get_time_tz( $time, $time_format, $timezone, $zoneonly = false, $timeonly = false ) {
	$current_timezone = date_default_timezone_get();
	

	if ( empty( $time_format ) ) {
		$time_format = get_option( 'time_format', 'H:i' );
	}

	// Guard legacy shorthand formats.
	if ( in_array( $time_format, array( '12hour', '24hour' ), true ) ) {
		$time_format = get_option( 'time_format', 'H:i' );
	}

	// Resolve IANA timezone.
	$webinarTZ = class_exists( 'WiEventSchedule' )
		? WiEventSchedule::normalize_tz( $timezone )
		: webinarignition_convert_utc_to_tzid( $timezone );

	$timezone_fn = ( ! empty( $webinarTZ ) && in_array( $webinarTZ, timezone_identifiers_list(), true ) )
		? new DateTimeZone( $webinarTZ )
		: new DateTimeZone( 'UTC' );

	// Parse time string IN the target timezone so "18:00" in America/New_York
	// becomes the correct UTC timestamp and wp_date() formats it back as "6:00 pm".
	$date_str = gmdate( 'Y-m-d' ) . ' ' . $time;
	try {
		$dt_obj = new DateTime( $date_str, $timezone_fn );
		$ts_local = $dt_obj->getTimestamp();
	} catch ( Exception $e ) {
		$ts_local = false;
	}
	$formatted_time_str = ( false !== $ts_local )
		? wp_date( $time_format, $ts_local, $timezone_fn )
		: ( ! empty( $time ) ? $time : '' );

	// UTC offset label for $zoneonly mode.
	$date_now   = new DateTime( 'now', $timezone_fn );
	$utcOffset  = $timezone_fn->getOffset( $date_now );
	$hours      = intdiv( $utcOffset, 3600 );
	$minutes    = abs( $utcOffset % 3600 / 60 );
	$formattedOffset = $minutes > 0
		? sprintf( '%+d%02d', $hours, $minutes )
		: sprintf( '%+d', $hours );
	$webinarTZ_n = webinarignition_utc_to_abrc( $formattedOffset );

	if ( $timeonly ) {
		$formatted_time = $formatted_time_str;
	} else {
		$formatted_time = ( $zoneonly ? '' : $formatted_time_str . ' ' )
			. ( $webinarTZ . ' (' . $webinarTZ_n . ')' );
	}

	return $formatted_time;
}


function webinarignition_create_tz_select_list( $selected_zone, $locale = null ) {
	static $mo_loaded = false, $locale_loaded = null;

	$continents = array( 'Africa', 'America', 'Antarctica', 'Arctic', 'Asia', 'Atlantic', 'Australia', 'Europe', 'Indian', 'Pacific' );

	// Load translations for continents and cities.
	if ( ! $mo_loaded || $locale !== $locale_loaded ) {
		$locale_loaded = $locale ? $locale : get_locale();
		// E-001: WordPress ships these names per installed language, so a regional locale often has
		// none even when its base language is right there on the same install — measured on staging,
		// continents-cities-de_CH.mo is missing while continents-cities-de_DE.mo exists, and a
		// Swiss-German host therefore read "Adak — America" on an otherwise German screen. Walk the
		// same fallback chain the webinar language already uses (E-002) instead of giving up on the
		// exact match. Only the visible names change; the option values stay the IANA identifiers.
		$mofile = WP_LANG_DIR . '/continents-cities-' . $locale_loaded . '.mo';
		if ( ! is_readable( $mofile ) && method_exists( 'WebinarignitionManager', 'webinarignition_locale_variant_chain' ) ) {
			foreach ( WebinarignitionManager::webinarignition_locale_variant_chain( $locale_loaded ) as $wi_tz_variant ) {
				$wi_tz_candidate = WP_LANG_DIR . '/continents-cities-' . $wi_tz_variant . '.mo';
				if ( is_readable( $wi_tz_candidate ) ) {
					$mofile = $wi_tz_candidate;
					break;
				}
			}
		}
		unload_textdomain( 'continents-cities' );
		load_textdomain( 'continents-cities', $mofile );
		$mo_loaded = true;
	}

	$zonen = array();
	foreach ( timezone_identifiers_list() as $zone ) {
		$zone = explode( '/', $zone );
		if ( ! in_array( $zone[0], $continents, true ) ) {
			continue;
		}

		// This determines what gets set and translated - we don't translate Etc/* strings here, they are done later.
		$exists    = array(
			0 => ( isset( $zone[0] ) && $zone[0] ),
			1 => ( isset( $zone[1] ) && $zone[1] ),
			2 => ( isset( $zone[2] ) && $zone[2] ),
		);
		$exists[3] = ( $exists[0] && 'Etc' !== $zone[0] );
		$exists[4] = ( $exists[1] && $exists[3] );
		$exists[5] = ( $exists[2] && $exists[3] );

		// phpcs:disable WordPress.WP.I18n.LowLevelTranslationFunction,WordPress.WP.I18n.NonSingularStringLiteralText
		// Translate against the 'continents-cities' textdomain the .mo file above was loaded into
		// (WP core's own domain for this data) — 'webinar-ignition' has no matching strings, so
		// translate() was silently falling back to the untranslated English identifier.
		$zonen[] = array(
			'continent'   => ( $exists[0] ? $zone[0] : '' ),
			'city'        => ( $exists[1] ? $zone[1] : '' ),
			'subcity'     => ( $exists[2] ? $zone[2] : '' ),
			't_continent' => ( $exists[3] ? translate( str_replace( '_', ' ', $zone[0] ), 'continents-cities' ) : '' ),
			't_city'      => ( $exists[4] ? translate( str_replace( '_', ' ', $zone[1] ), 'continents-cities' ) : '' ),
			't_subcity'   => ( $exists[5] ? translate( str_replace( '_', ' ', $zone[2] ), 'continents-cities' ) : '' ),
		);
		// phpcs:enable
	}//end foreach
	usort( $zonen, '_wp_timezone_choice_usort_callback' );

	$structure = array();

	if ( empty( $selected_zone ) ) {
		$structure[] = '<option selected="selected" value="">' . __( '-- Select Timezone --', 'webinar-ignition' ) . '</option>';
	}

	foreach ( $zonen as $key => $zone ) {
		// Build value in an array to join later.
		$value = array( $zone['continent'] );

		if ( empty( $zone['city'] ) ) {
			// It's at the continent level (generally won't happen).
			$display = $zone['t_continent'];
		} else {
			// It's inside a continent group.

			// Continent optgroup.
			if ( ! isset( $zonen[ $key - 1 ] ) || $zonen[ $key - 1 ]['continent'] !== $zone['continent'] ) {
				$label       = $zone['t_continent'];
				$structure[] = '<optgroup label="' . esc_attr( $label ) . '">';
			}

			// Add the city to the value.
			$value[] = $zone['city'];

			$display = $zone['t_city'];
			if ( ! empty( $zone['subcity'] ) ) {
				// Add the subcity to the value.
				$value[]  = $zone['subcity'];
				$display .= ' - ' . $zone['t_subcity'];
			}
		}//end if

		// Build the value.
		$value    = implode( '/', $value );
		$selected = '';
		if ( $value === $selected_zone ) {
			$selected = 'selected="selected" ';
		}
		$structure[] = '<option ' . $selected . 'value="' . esc_attr( $value ) . '">' . esc_html( $display ) . '</option>';

		// Close continent optgroup.
		if ( ! empty( $zone['city'] ) && ( ! isset( $zonen[ $key + 1 ] ) || ( isset( $zonen[ $key + 1 ] ) && $zonen[ $key + 1 ]['continent'] !== $zone['continent'] ) ) ) {
			$structure[] = '</optgroup>';
		}
	}//end foreach

		return implode( "\n", $structure );
}


function webinarignition_get_locale_month( $webinar_data, $lead = null ) {
	global $wp_locale;

	$webinar_date_ts = webinarignition_get_webinar_date_ts( $webinar_data, $lead );

	return $wp_locale->get_month( wp_date( 'm', $webinar_date_ts ) );
}

function webinarignition_get_live_date_day( $webinar_data, $lead = null ) {

	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return null;
	}

	if ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {
		if ( $lead && ! empty( $lead->date_picked_and_live ) ) {
			$autoDate_info    = explode( ' ', (string) $lead->date_picked_and_live );
			$webinarDateArray = explode( '-', $autoDate_info[0] );
			return isset( $webinarDateArray[2] ) ? $webinarDateArray[2] : null;
		}
		return null;
	}

	if ( class_exists( 'WiEventSchedule' ) ) {
		$dt = WiEventSchedule::from_campaign_live( $webinar_data );
		if ( $dt ) {
			$iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
			return $dt->setTimezone( new DateTimeZone( $iana ) )->format( 'j' );
		}
	}

	$webinarDateArray = explode( '-', isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '' );
	return isset( $webinarDateArray[1] ) ? $webinarDateArray[1] : null;
}

function webinarignition_get_localized_date( $webinar_data, $lead = null ) {
	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return null;
	}

	$date_format = class_exists( 'WiEventSchedule' )
		? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' )
		: ( ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format' ) );

	if ( class_exists( 'WiEventSchedule' ) ) {
		if ( webinarignition_is_auto( $webinar_data ) ) {
			if ( $lead && is_object( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
				$formatted = WiEventSchedule::get_evergreen_slot_formatted( $webinar_data, $lead, $date_format );
				return '' !== $formatted ? $formatted : null;
			}
			if ( property_exists( $webinar_data, 'lp_schedule_type' ) && 'fixed' === $webinar_data->lp_schedule_type ) {
				$formatted = WiEventSchedule::get_fixed_evergreen_date_formatted( $webinar_data, $date_format );
				return '' !== $formatted ? $formatted : null;
			}
			return null;
		}

		if ( $lead && ( is_array( $lead ) || is_object( $lead ) ) ) {
			$dt = WiEventSchedule::from_campaign_live( $webinar_data );
			if ( ! $dt ) {
				return null;
			}
			$lead_tz = class_exists( 'WiCalendarExport' )
				? WiCalendarExport::resolve_lead_tz( $lead )
				: ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC' );
			$iana    = WiEventSchedule::normalize_tz( $lead_tz );
			$formatted = WiEventSchedule::format_for_display( $dt->getTimestamp(), $date_format, new DateTimeZone( $iana ) );
			return '' !== $formatted ? $formatted : null;
		}

		$formatted = WiEventSchedule::get_live_date_formatted( $webinar_data, $date_format );
		return '' !== $formatted ? $formatted : null;
	}

	// Legacy fallback (no kernel).
	global $wp_locale;
	if ( $lead && ( webinarignition_is_auto( $webinar_data ) ) ) {
		$wi_picked_live = wi_lead_date_picked_and_live_string( $lead );
		if ( '' === $wi_picked_live ) {
			return null;
		}
		$autoDate_info     = explode( ' ', $wi_picked_live );
		$webinarDateObject = DateTime::createFromFormat( 'Y-m-d', $autoDate_info[0], new DateTimeZone( 'UTC' ) );
	} elseif ( property_exists( $webinar_data, 'lp_schedule_type' ) && 'fixed' === $webinar_data->lp_schedule_type ) {
		$ds = isset( $webinar_data->auto_date_fixed_submit ) ? trim( (string) $webinar_data->auto_date_fixed_submit ) : '';
		if ( '' === $ds && isset( $webinar_data->auto_date_fixed ) ) {
			$ds = trim( (string) $webinar_data->auto_date_fixed );
		}
		$webinarDateObject = DateTime::createFromFormat( 'Y-m-d', $ds, new DateTimeZone( 'UTC' ) );
		if ( false === $webinarDateObject ) {
			$webinarDateObject = DateTime::createFromFormat( 'm-d-Y', $ds, new DateTimeZone( 'UTC' ) );
		}
	} else {
		if ( property_exists( $webinar_data, 'webinar_date' ) ) {
			// Live: die Zeitzone des Teilnehmers. lead_browser_and_os ist die ERKANNTE
			// Browserzone, lead_timezone die GEWÄHLTE (bei manuell in der Konsole eingetragenen
			// Registranten die einzige). Ist die erkannte leer und eine Zone eingetragen, gilt
			// diese; ohne jede Zone bleibt es beim bisherigen Weg (Kampagnen-Datum). Die
			// eingetragene Zone wird vorher geprüft (wi_lead_participant_tz_iana_from_field).
			$wi_localized_lead_tz = '';
			if ( is_array( $lead ) ) {
				$wi_localized_lead_tz = isset( $lead['lead_browser_and_os'] ) ? trim( (string) $lead['lead_browser_and_os'] ) : '';
				if ( '' === $wi_localized_lead_tz && ! empty( $lead['lead_timezone'] ) ) {
					$wi_localized_fallback_tz = trim( (string) $lead['lead_timezone'] );
					if ( function_exists( 'wi_lead_participant_tz_iana_from_field' ) ) {
						// Nur eine brauchbare Zone übernehmen: ein Rohwert, den PHP nicht kennt,
						// würde unten in new DateTimeZone() eine Exception werfen. Kommt leer
						// zurück, bleibt es beim bisherigen Weg (Kampagnen-Datum).
						$wi_localized_lead_tz = (string) wi_lead_participant_tz_iana_from_field( $wi_localized_fallback_tz );
					} else {
						$wi_localized_lead_tz = $wi_localized_fallback_tz;
					}
				}
			}
			if ( '' !== $wi_localized_lead_tz ) {
				$email_lead_timezone = $wi_localized_lead_tz;
				$webinarDateObject   = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
				if ( false === $webinarDateObject ) {
					$webinarDateObject = DateTime::createFromFormat( 'm-d-Y H:i', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
				}
				$webinarDateObject->setTimezone( new DateTimeZone( $email_lead_timezone ) );
				$webinarDateObject = $webinarDateObject->format( 'm-d-Y' );
				$webinarDateObject = DateTime::createFromFormat( 'm-d-Y', $webinarDateObject, new DateTimeZone( 'UTC' ) );
			} else {
				$webinarDateObject = DateTime::createFromFormat( 'm-d-Y', $webinar_data->webinar_date, new DateTimeZone( 'UTC' ) );
			}
		}
	}

	if ( isset( $webinarDateObject ) && is_object( $webinarDateObject ) ) {
		$webinarTimestamp = $webinarDateObject->getTimestamp();
		return date_i18n( $date_format, $webinarTimestamp );
	}

	return null;
}

function webinarignition_get_live_date( $webinar_data, $lead = null ) {
	// Check if webinar_data is valid.
	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return __( 'N/A', 'webinar-ignition' );
	}

	$date_format = ! empty( $webinar_data->date_format )
		? $webinar_data->date_format
		: ( ( webinarignition_is_auto( $webinar_data ) ) ? 'l, F j, Y' : get_option( 'date_format', 'l, F j, Y' ) );

	if ( $lead && webinarignition_is_auto( $webinar_data ) ) {
		// Evergreen — date comes from lead's picked slot.
		return WiEventSchedule::get_evergreen_slot_formatted( $webinar_data, $lead, $date_format );
	}

	// Live webinar — use kernel (reads webinar_event_start_gmt or falls back to legacy fields).
	$formatted = WiEventSchedule::get_live_date_formatted( $webinar_data, $date_format );
	return $formatted !== '' ? $formatted : null;
}


/**
 * Get the fully translated date, given the date_string, its format, and the required format of returned string.
 */
function webinarignition_get_translated_date( $date_string, $date_format, $webinar_date_format = '' ) {

    // Set default format if none provided
    $webinar_date_format = ! empty( $webinar_date_format ) 
        ? $webinar_date_format 
        : get_option( 'date_format', 'l, F j, Y' );

    // Convert date string to timestamp
    if (!empty($date_string)) {
        // Create a DateTime object with the given date string and format
        $date_obj = DateTime::createFromFormat($date_format, $date_string);

        if ($date_obj === false) {
            // If the date format doesn't match, log the error and return empty
            error_log('WebinarIgnition: invalid date format "' . $date_format . '" for "' . $date_string . '"'); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        // Convert DateTime object to a timestamp
        $timestamp = $date_obj->getTimestamp();
    } else {
        $timestamp = false;
    }

    if ($timestamp === false) {
        return '';
    }

    // Get formatted date using WordPress localization
    $translated_date = wp_date( $webinar_date_format, $timestamp, new DateTimeZone( 'UTC' ) );

    return $translated_date !== false ? $translated_date : '';
}


function webinarignition_get_localized_time( $time, $webinar_data = null ) {
	// A046: Prefer reading from the canonical webinar_event_start_gmt when we have
	// the full campaign object — this avoids strtotime("H:i") server-TZ drift.
	if ( $webinar_data && is_object( $webinar_data ) && class_exists( 'WiEventSchedule' ) ) {
		return WiEventSchedule::format_admin_time( $webinar_data );
	}

	// Fallback for legacy callers that pass only a raw time string without a campaign.
	if ( empty( $time ) ) {
		return '';
	}
	$time_format = get_option( 'time_format', 'H:i' );
	$ts = strtotime( gmdate( 'Y-m-d' ) . ' ' . $time );
	if ( false === $ts ) {
		return '';
	}
	return wp_date( $time_format, $ts );
}


function webinarignition_get_localized_week_day( $webinar_data, $lead = null ) {
	global $wp_locale;

	$webinar_date_ts = webinarignition_get_webinar_date_ts( $webinar_data, $lead );

	return $wp_locale->get_weekday( wp_date( 'w', $webinar_date_ts ) );
}

/**
 * Convert webinar date into timestamp, based on webinar type and its respective date format
 *
 * @param $webinar_data
 * @param null         $lead
 *
 * @return string
 */
function webinarignition_get_webinar_date_ts( $webinar_data, $lead = null ) {
	$datetime = webinarignition_get_webinar_datetime( $webinar_data, $lead );

	return strtotime( $datetime );
}

function webinarignition_get_webinar_datetime( $webinar_data, $lead = null ) {
	if ( empty( $lead ) ) {
		return '';
	}

	if ( $lead && isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {
		if ( isset( $lead->date_picked_and_live ) && ! empty( $lead->date_picked_and_live ) ) {
			// Return the stored local datetime string as-is; callers convert to ts via strtotime.
			return $lead->date_picked_and_live;
		}
		return '';
	}

	if ( ! empty( $webinar_data->webinar_date ) ) {
		$dt = WiEventSchedule::from_campaign_live( $webinar_data );
		if ( $dt instanceof DateTimeImmutable ) {
			// Return in UTC mysql format so all callers that do strtotime() get a consistent value.
			return WiEventSchedule::to_mysql_utc( $dt );
		}
	}

	return current_time( 'mysql' );
}

// ####################################
//
// Convert UTC To TZID (Olson Time)
//
// ####################################
function webinarignition_convert_utc_to_tzid( $utc ) {
	switch ( $utc ) {
		case '-11':
			return 'US/Samoa';
		case '-10':
			return 'HST';
		case '-930':
			return 'Pacific/Marquesas';
		case '-9':
			return 'America/Adak';
		case '-8':
			return 'America/Anchorage';
		case '-7':
			return 'MST';
		case '-6':
			return 'US/Mountain';
		case '-5':
			return 'EST';
		case '-430':
			return 'America/Caracas';
		case '-4':
			return 'America/New_York';
		case '-3':
			return 'Canada/Atlantic';
		case '-2':
			return 'Atlantic/South_Georgia';
		case '-1':
			return 'Atlantic/Cape_Verde';
		case '0':
			return 'GMT';
		case '+1':
			return 'Europe/London';
		case '+2':
			return 'CET';
		case '+3':
			return 'EET';
		case '+4':
			return 'Asia/Dubai';
		case '+5':
			return 'Indian/Maldives';
		case '+530':
			return 'Asia/Calcutta';
		case '+545':
			return 'Asia/Katmandu';
		case '+6':
			return 'Asia/Dacca';
		case '+630':
			return 'Indian/Cocos';
		case '+7':
			return 'Asia/Bangkok';
		case '+8':
			return 'Hongkong';
		case '+9':
			return 'Japan';
		case '+930':
			return 'Australia/Adelaide';
		case '+10':
			return 'Australia/Melbourne';
		case '+11':
			return 'Asia/Sakhalin';
		case '+12':
			return 'NZ';
		default:
			return $utc;
	}//end switch
}


function webinarignition_convert_wp_to_js_date_format( $webinar_id ) {

	if ( ! empty( $webinar_id ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		$date_format  = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : ( ( webinarignition_is_auto( $webinar_data ) ) ? 'l, F j, Y' : get_option( 'date_format' ) );
	} else {
		$current_locale             = determine_locale();
		$date_format                = __( 'F j, Y', 'webinar-ignition' );
	}

				// Single pass: every source character is translated once, so no rule can re-read
				// text an earlier rule wrote (see the php_to_js variant above). The "/D/" rule was
				// missing here, so the German create default "D, j. F Y" rendered its weekday as a
				// day-of-month ("14, 14. September 2026") in the admin preview — same bug class as
				// the registration dropdown. D -> ddd now, matching the php_to_js sibling.
				$token_map = array(
					'l' => 'dddd',
					'F' => 'mmmm',
					'Y' => 'yyyy',
					'j' => 'd',
					'D' => 'ddd',
				);

				return preg_replace_callback(
					'/\\\\([de])|(d)(\s)|([lFYjD])/',
					function ( $match ) use ( $token_map ) {
						if ( ! empty( $match[1] ) ) {
							return ( 'd' === $match[1] ) ? '!d' : 'e';
						}
						if ( ! empty( $match[2] ) ) {
							return 'dd ';
						}
						return $token_map[ $match[4] ];
					},
					$date_format
				);
}

function webinarignition_convert_php_to_js_date_format( $date_format ) {

				// Single pass: every source character is translated once, so no rule can re-read
				// text an earlier rule wrote. The old chained preg_replace let the "l" -> "dddd"
				// output be picked up again by the "d\s" -> "dd " rule, which produced one
				// day-letter too many ("l F" came out as "ddddd mmmm"). Escapes stay as before:
				// "\d" -> "!d", "\e" -> "e".
				$token_map = array(
					'l' => 'dddd',
					'F' => 'mmmm',
					'Y' => 'yyyy',
					'j' => 'd',
					'D' => 'ddd',
				);

				return preg_replace_callback(
					'/\\\\([de])|(d)(\s)|([lFYjD])/',
					function ( $match ) use ( $token_map ) {
						if ( ! empty( $match[1] ) ) {
							return ( 'd' === $match[1] ) ? '!d' : 'e';
						}
						if ( ! empty( $match[2] ) ) {
							return 'dd ';
						}
						return $token_map[ $match[4] ];
					},
					$date_format
				);
}

function webinarignition_convert_wp_to_js_time_format( $wp_time_format = '' ) {

	if ( empty( $wp_time_format ) ) {
		$wp_time_format = get_option( 'time_format' );
		if ( empty( $wp_time_format ) ) {
			$wp_time_format = 'g:i a'; // Use default time format if missing in settings
		}
	}

	$patterns = array();
	$patterns[] = '/\\\h/';
	$patterns[] = '/h/'; // Hour, 12-hour, with leading zeros    01–12
	$patterns[] = '/g/'; // Hour, 12-hour, without leading zeros 1–12
	$patterns[] = '/H/'; // Hour, 24-hour, with leading zeros    00-23
	$patterns[] = '/G/'; // Hour, 24-hour, without leading zeros 0-23
	$patterns[] = '/!hh/';

	$replacements = array();
	$replacements[] = '!h';
	$replacements[] = 'hh'; // Hour in 12-hour format with a leading zero    01 – 12
	$replacements[] = 'h'; // Hour in 12-hour format 1 – 12
	$replacements[] = 'HH'; // Hour in 24-hour format with a leading zero    00 – 23
	$replacements[] = 'H'; // Hour in 24-hour format 0 – 23
	$replacements[] = '!h';

	return preg_replace( $patterns, $replacements, $wp_time_format );
}

/**
 * Get webinar timezone depending on webinar type and timezone type i.e. fixed or user specific
 *
 * @param $webinar_data
 * @param null         $lead
 *
 * @return mixed|string
 */
function webinarignition_get_webinar_timezone( $webinar_data, $user_js_detected_timezone, $lead = null ) {
	// Live / one-time events: wall clock + stored GMT are defined in the campaign timezone — not the lead's browser TZ.
	if ( ! empty( $webinar_data ) && function_exists( 'webinarignition_is_auto' ) && ! webinarignition_is_auto( $webinar_data ) ) {
		if ( ! empty( $webinar_data->webinar_timezone ) && class_exists( 'WiEventSchedule' ) ) {
			return WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone );
		}
		return wp_timezone_string();
	}

	// Evergreen: delegate to kernel for proper IANA normalisation (fixed vs user-specific slot).
	return WiEventSchedule::evergreen_effective_tz( $webinar_data, $user_js_detected_timezone, $lead );
}
