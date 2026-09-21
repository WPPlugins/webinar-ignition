<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// ! TODO: Use if function_not_exists for functions of this file.


function webinarignition_wi_normalize_slot_time( $time ) {
	if ( empty( $time ) || 'no' === $time ) {
		return '';
	}
	if ( class_exists( 'WiEventSchedule' ) ) {
		return WiEventSchedule::normalize_time_string( $time );
	}
	return trim( (string) $time );
}

function webinarignition_wi_flatten_time_slots( $slots ) {
	$flat = array();
	foreach ( (array) $slots as $slot ) {
		if ( is_array( $slot ) ) {
			foreach ( webinarignition_wi_flatten_time_slots( $slot ) as $inner ) {
				if ( '' !== $inner ) {
					$flat[] = $inner;
				}
			}
		} else {
			$norm = webinarignition_wi_normalize_slot_time( $slot );
			if ( '' !== $norm ) {
				$flat[] = $norm;
			}
		}
	}
	return array_values( array_unique( $flat ) );
}

function webinarignition_wi_push_weekday_slot( array &$time_slots, $weekday_full, $time_value ) {
	if ( is_array( $time_value ) ) {
		foreach ( webinarignition_wi_flatten_time_slots( $time_value ) as $norm ) {
			$time_slots[ $weekday_full ][] = $norm;
		}
		return;
	}
	$norm = webinarignition_wi_normalize_slot_time( $time_value );
	if ( '' !== $norm ) {
		$time_slots[ $weekday_full ][] = $norm;
	}
}

function webinarignition_get_full_weekday( $short ) {
	$long_array = array(
		'mon' => 'monday',
		'tue' => 'tuesday',
		'wed' => 'wednesday',
		'thu' => 'thursday',
		'fri' => 'friday',
		'sat' => 'saturday',
		'sun' => 'sunday',
	);
	return $long_array[ $short ];
}

function webinarignition_get_full_weekday_num( $num ) {
	$long_array = array(
		'1' => 'monday',
		'2' => 'tuesday',
		'3' => 'wednesday',
		'4' => 'thursday',
		'5' => 'friday',
		'6' => 'saturday',
		'7' => 'sunday',
	);
	return $long_array[ $num ];
}

function webinarignition_get_wp_locale_date_strings( $dates, $date_format ) {

	if ( ! is_array( $dates ) ) {
		return $dates;
	}

	foreach ( $dates as $date => $label ) {

		if ( 'instant_access' === $date ) {
			continue;
		}
		$dateFromFormat = DateTime::createFromFormat( 'Y-m-d', $date );
		$dates[ $date ] = date_i18n( $date_format, $dateFromFormat->getTimestamp() );
	}

	return $dates;
}

add_action( 'wp_ajax_nopriv_webinarignition_auto_lp_get_dates', 'webinarignition_auto_lp_get_dates_callback' );
add_action( 'wp_ajax_webinarignition_auto_lp_get_dates', 'webinarignition_auto_lp_get_dates_callback' );
add_action( 'wp_ajax_dismiss_old_webinars_notification', 'webinarignition_dismiss_old_webinars_notification_callback' );

function webinarignition_dismiss_old_webinars_notification_callback() {
	// E-033: writes a site option. Had neither a rights check nor a one-time key.
	webinarignition_ajax_require_manage();

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	/**
	 * Update the value of wi_has_old_webinars
	 * so user will not see the notification again.
	 */
	update_option( 'wi_has_old_webinars', 'msg_dismissed' );
	wp_send_json( array( 'code' => 'success' ) );
	die();
}

function wi_compute_evergreen_registration_dates( $webinar_data, $tz ) {
	if ( ! is_object( $webinar_data ) ) {
		return array(
			'dates'         => array(),
			'times_by_date' => array(),
			'tz'            => '',
		);
	}

	$date_format = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y';

	$day_toggle = array(
		'monday'    => $webinar_data->auto_monday,
		'tuesday'   => $webinar_data->auto_tuesday,
		'wednesday' => $webinar_data->auto_wednesday,
		'thursday'  => $webinar_data->auto_thursday,
		'friday'    => $webinar_data->auto_friday,
		'saturday'  => $webinar_data->auto_saturday,
		'sunday'    => $webinar_data->auto_sunday,
	);

	$blacklisted_dates  = array_map( 'trim', explode( ',', (string) $webinar_data->auto_blacklisted_dates ) );
	$webinar_timezone   = webinarignition_get_webinar_timezone( $webinar_data, $tz );
	$display_timezone   = $webinar_timezone;
	$convert_fixed_labels = false;
	if ( isset( $webinar_data->auto_timezone_type ) && 'fixed' === (string) $webinar_data->auto_timezone_type && ! empty( $tz ) && class_exists( 'WiEventSchedule' ) ) {
		$display_timezone = WiEventSchedule::normalize_tz( $tz );
		$convert_fixed_labels = $display_timezone !== $webinar_timezone;
	}
	$weekday_time_slots = webinarignition_get_time_slots_by_weekdays( $webinar_data );
	$one_day_interval   = DateInterval::createfromdatestring( '+1 day' );
	$datetime_now       = new DateTime( 'now', new DateTimeZone( $webinar_timezone ) );
	$weekday_now        = strtolower( $datetime_now->format( 'l' ) );

	if ( ! empty( $weekday_time_slots[ $weekday_now ] ) ) {
		$today_time_slots_desc_order = webinarignition_wi_flatten_time_slots( $weekday_time_slots[ $weekday_now ] );
		webinar_ignition_sort_datetime_desc( $today_time_slots_desc_order );

		$wi_latest_slot = ! empty( $today_time_slots_desc_order[0] ) ? $today_time_slots_desc_order[0] : '';
		$datetime_compare = DateTime::createFromFormat(
			'Y-m-d H:i',
			$datetime_now->format( 'Y-m-d' ) . ' ' . $wi_latest_slot,
			new DateTimeZone( $webinar_timezone )
		);
		if ( ! $datetime_compare ) {
			$datetime_compare = new DateTime( $datetime_now->format( 'Y-m-d' ) . ' ' . $wi_latest_slot, new DateTimeZone( $webinar_timezone ) );
		}

		$datetime_now->setTimezone( new DateTimeZone( 'UTC' ) );
		$datetime_compare->setTimezone( new DateTimeZone( 'UTC' ) );

		$skip_today = $datetime_now->getTimestamp() > $datetime_compare->getTimestamp();

		if ( $skip_today ) {
			$datetime_now->add( $one_day_interval );
		}

		$datetime_now->setTimezone( new DateTimeZone( $webinar_timezone ) );
	}//end if

	$number_of_days       = ! empty( $webinar_data->auto_day_limit ) && is_numeric( $webinar_data->auto_day_limit ) ? $webinar_data->auto_day_limit : 7;
	$number_of_days_delay = ! empty( $webinar_data->auto_day_offset ) && is_numeric( $webinar_data->auto_day_offset ) ? $webinar_data->auto_day_offset : 0;
	if ( ! empty( $number_of_days_delay ) ) {
		$datetime_now->add( DateInterval::createfromdatestring( "+$number_of_days_delay day" ) );
	}

	$datetimeObjects = array();
	$dates           = array();
	$times           = array();
	$time_labels     = array();
	$date_labels     = array();

	while ( $number_of_days > count( $datetimeObjects ) ) {//phpcs:ignore

		$_current_date_weekday_full = strtolower( $datetime_now->format( 'l' ) );
		$skip_day                   = in_array( $datetime_now->format( 'Y-m-d' ), $blacklisted_dates, true ) || 'yes' !== trim( $day_toggle[ $_current_date_weekday_full ] );

		if ( $skip_day ) {
			$datetime_now->add( $one_day_interval );
			continue;
		}

		$datetimeObjects[] = clone $datetime_now;
		$datetime_now->add( $one_day_interval );
	}

	if ( 'yes' === trim( $webinar_data->auto_today ) ) {
		$instant_text = empty( $webinar_data->auto_translate_instant ) ? __( 'Instant Access', 'webinar-ignition' ) : $webinar_data->auto_translate_instant;
		$dates        = array( 'instant_access' => $instant_text );
	}

	if ( ! empty( $datetimeObjects ) ) {
		foreach ( $datetimeObjects as $datetimeObject ) {
			$dates[ $datetimeObject->format( 'Y-m-d' ) ] = $datetimeObject->format( $date_format );
		}
	}

	foreach ( $dates as $mysql_date_string => $date_format_string ) {

		if ( 'instant_access' === $mysql_date_string ) {
			continue;
		}

		$_current_date_weekday_full = strtolower( gmdate( 'l', strtotime( $mysql_date_string ) ) );

		if ( isset( $weekday_time_slots[ $_current_date_weekday_full ] ) && ! empty( $weekday_time_slots[ $_current_date_weekday_full ] ) ) {
			$times[ $mysql_date_string ] = webinarignition_wi_flatten_time_slots( $weekday_time_slots[ $_current_date_weekday_full ] );
			if ( $convert_fixed_labels ) {
				foreach ( $times[ $mysql_date_string ] as $wi_slot_index => $wi_slot_time ) {
					$wi_slot_dt = DateTime::createFromFormat( 'Y-m-d H:i', $mysql_date_string . ' ' . $wi_slot_time, new DateTimeZone( $webinar_timezone ) );
					if ( ! $wi_slot_dt ) {
						$wi_slot_dt = new DateTime( $mysql_date_string . ' ' . $wi_slot_time, new DateTimeZone( $webinar_timezone ) );
					}
					$wi_slot_dt->setTimezone( new DateTimeZone( $display_timezone ) );
					$time_labels[ $mysql_date_string ][ $wi_slot_time ] = $wi_slot_dt->format( 'H:i' );
					$date_labels[ $mysql_date_string ][ $wi_slot_time ] = function_exists( 'wp_date' )
						? wp_date( $date_format, $wi_slot_dt->getTimestamp(), new DateTimeZone( $display_timezone ) )
						: $wi_slot_dt->format( $date_format );
					if ( 0 === $wi_slot_index ) {
						$dates[ $mysql_date_string ] = $date_labels[ $mysql_date_string ][ $wi_slot_time ];
					}
				}
			}
		} else {
			unset( $dates[ $mysql_date_string ] );
		}
	}

	$times = array_map( 'array_unique', $times );

	return array(
		'dates'               => $convert_fixed_labels ? $dates : webinarignition_get_wp_locale_date_strings( $dates, $date_format ),
		'times_by_date'       => $times,
		'time_labels_by_date' => $time_labels,
		'date_labels_by_date' => $date_labels,
		'tz'                  => $webinar_timezone,
	);
}

function wi_evergreen_schedule_config_for_client( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return array();
	}

	$weekday_keys = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
	$weekdays     = array();
	foreach ( $weekday_keys as $day ) {
		$prop             = 'auto_' . $day;
		$weekdays[ $day ] = isset( $webinar_data->{$prop} ) ? (string) $webinar_data->{$prop} : 'no';
	}

	$blacklisted = array();
	if ( ! empty( $webinar_data->auto_blacklisted_dates ) ) {
		$blacklisted = array_values(
			array_filter(
				array_map( 'trim', explode( ',', (string) $webinar_data->auto_blacklisted_dates ) )
			)
		);
	}

	$locale      = ! empty( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : get_locale();
	$date_format = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y';
	$instant_on  = ( 'yes' === trim( (string) $webinar_data->auto_today ) );
	$instant_lbl = $instant_on
		? ( empty( $webinar_data->auto_translate_instant ) ? __( 'Instant Access', 'webinar-ignition' ) : $webinar_data->auto_translate_instant )
		: '';

	$tz_mode  = ( isset( $webinar_data->auto_timezone_type ) && 'fixed' === $webinar_data->auto_timezone_type ) ? 'fixed' : 'user';
	$fixed_tz = isset( $webinar_data->auto_timezone_custom ) ? (string) $webinar_data->auto_timezone_custom : '';

	return array(
		'v'               => 1,
		'webinarId'       => isset( $webinar_data->id ) ? (int) $webinar_data->id : 0,
		'dateFormat'      => $date_format,
		'instantAccess'   => array(
			'enabled' => $instant_on,
			'label'   => $instant_lbl,
		),
		'dayLimit'        => ! empty( $webinar_data->auto_day_limit ) && is_numeric( $webinar_data->auto_day_limit ) ? (int) $webinar_data->auto_day_limit : 7,
		'dayOffset'       => ! empty( $webinar_data->auto_day_offset ) && is_numeric( $webinar_data->auto_day_offset ) ? (int) $webinar_data->auto_day_offset : 0,
		'blacklistedDates' => $blacklisted,
		'weekdays'        => $weekdays,
		'timeSlots'       => webinarignition_get_time_slots_by_weekdays( $webinar_data ),
		'timezoneMode'    => $tz_mode,
		'fixedTimezone'   => $fixed_tz,
		'locale'          => str_replace( '_', '-', $locale ),
		'labels'          => array(
			'noScheduled' => __( 'No dates available', 'webinar-ignition' ),
			'loading'     => __( 'Loading Available Dates', 'webinar-ignition' ),
		),
	);
}

function wi_evergreen_schedule_config_script_tag( $webinar_data ) {
	$config = wi_evergreen_schedule_config_for_client( $webinar_data );
	if ( empty( $config['webinarId'] ) ) {
		return '';
	}

	$id = (int) $config['webinarId'];

	return '<script type="application/json" id="wi-eg-schedule-' . esc_attr( (string) $id ) . '" class="wi-eg-schedule-config">' . wp_json_encode( $config ) . '</script>';
}

function webinarignition_auto_lp_get_dates_callback() {
	check_ajax_referer( 'webinarignition_ajax_nonce', 'security', false );

	$tz = sanitize_text_field( $_POST['tz'] );
	$ID = sanitize_text_field( $_POST['id'] );

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );

	if ( ! empty( $webinar_data->webinar_lang ) ) {
		switch_to_locale( $webinar_data->webinar_lang );
		WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
	}

	$response_data = wi_compute_evergreen_registration_dates( $webinar_data, $tz );

	restore_previous_locale();

	wp_send_json( $response_data );
}

function webinarignition_get_time_slots_by_weekdays( $webinar_data ) {
	$time_slots                    = array();
	$is_multiple_auto_time_enabled = WebinarignitionPowerups::webinarignition_is_multiple_auto_time_enabled( $webinar_data );

	if ( $is_multiple_auto_time_enabled ) {
		for ( $number = 1; $number <= 3; $number++ ) {
			$weekday_attribute      = "auto_weekdays_{$number}";
			$time_weekdays          = isset( $webinar_data->{$weekday_attribute} ) && ! empty( $webinar_data->{$weekday_attribute} ) ? $webinar_data->{$weekday_attribute} : array();
			$weekday_time_attribute = "auto_time_{$number}";
			$time_weekday_times     = isset( $webinar_data->{$weekday_time_attribute} ) && ! empty( $webinar_data->{$weekday_time_attribute} ) ? $webinar_data->{$weekday_time_attribute} : array();

			if ( ! empty( $time_weekdays ) && ! empty( $time_weekday_times ) ) {
				foreach ( $time_weekdays as $weekday_short ) {
					$weekday_full = strtolower( gmdate( 'l', strtotime( $weekday_short ) ) );

					if ( 'yes' !== trim( $webinar_data->{"auto_$weekday_full"} ) ) {
						continue;
					}//end if

					webinarignition_wi_push_weekday_slot( $time_slots, $weekday_full, $time_weekday_times );
				}
			}
		}

		$weekday_attribute           = 'multiple__auto_weekdays';
		$weekday_time_attribute      = 'multiple__auto_time';
		$multiple_time_weekdays      = isset( $webinar_data->{$weekday_attribute} ) && ! empty( $webinar_data->{$weekday_attribute} ) ? $webinar_data->{$weekday_attribute} : array();
		$multiple_time_weekday_times = isset( $webinar_data->{$weekday_time_attribute} ) && ! empty( $webinar_data->{$weekday_time_attribute} ) ? $webinar_data->{$weekday_time_attribute} : array();

		foreach ( $multiple_time_weekdays as $time_weekday_index => $time_weekdays ) {
			$time_weekday_times = isset( $multiple_time_weekday_times[ $time_weekday_index ] ) && ! empty( $multiple_time_weekday_times[ $time_weekday_index ] ) ? $multiple_time_weekday_times[ $time_weekday_index ] : array();
			if ( ! empty( $time_weekdays ) && ! empty( $time_weekday_times ) ) {
				foreach ( $time_weekdays as $weekday_short ) {
					$weekday_full = strtolower( gmdate( 'l', strtotime( $weekday_short ) ) );
					if ( 'yes' !== trim( $webinar_data->{"auto_$weekday_full"} ) ) {
						continue;
					}//end if

					webinarignition_wi_push_weekday_slot( $time_slots, $weekday_full, $time_weekday_times );
				}
			}
		}
	} else {

		// Loop over each weekday
		for ( $weekday_number = 1; $weekday_number <= 7; $weekday_number++ ) {
			$weekday_full = strtolower( gmdate( 'l', strtotime( "Sunday +{$weekday_number} days" ) ) );

			if ( 'yes' !== $webinar_data->{"auto_$weekday_full"} ) {
				continue;
			}//end if

			for ( $number = 1; $number <= 3; $number++ ) {
				$weekday_time_attribute = "auto_time_{$number}";

				if ( 'no' !== $webinar_data->{$weekday_time_attribute} ) {
					webinarignition_wi_push_weekday_slot( $time_slots, $weekday_full, $webinar_data->{$weekday_time_attribute} );
				}
			}
		}
	}//end if

	return $time_slots;
}

function webinar_ignition_sort_datetime_desc( array &$datetimes ) {
	usort(
		$datetimes,
		function ( $time1, $time2 ) {
			$t1 = webinarignition_wi_normalize_slot_time( $time1 );
			$t2 = webinarignition_wi_normalize_slot_time( $time2 );
			if ( $t1 < $t2 ) {
				return 1;
			} elseif ( $t1 > $t2 ) {
				return -1;
			}
			return 0;
		}
	);
}
