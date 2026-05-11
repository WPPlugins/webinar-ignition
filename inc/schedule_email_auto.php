<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! isset( $campaignID ) ) {
	require_once 'schedule_notifications.php';
} else {
	// Get ALL Leads
	global $wpdb;
	$table_db_name          = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$results                = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_db_name WHERE app_id = %s", $campaignID ), OBJECT );
	$timezone_string_option = get_option( 'timezone_string' );

	if ( ! empty( $results ) ) {
		foreach ( $results as $result ) {


			// LOOP START ##################
			// GET DATE -------------------
			// A046: "now" + schedule comparisons in the lead's timezone (IANA-normalized). Removes strtotime(server-TZ) + gmdate(UTC wall) drift.

			$tz_raw = empty( $result->lead_timezone ) ? (string) $timezone_string_option : (string) $result->lead_timezone;
			if ( class_exists( 'WiEventSchedule' ) ) {
				$tz_raw = WiEventSchedule::normalize_tz( $tz_raw );
			}
			try {
				$wi_lead_dtz = new DateTimeZone( $tz_raw );
			} catch ( Exception $e ) {
				error_log( 'Invalid timezone string: ' . $tz_raw ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$wi_lead_dtz = new DateTimeZone( 'UTC' );
			}

			$wi_now_lead = new DateTimeImmutable( 'now', $wi_lead_dtz );
			$time        = $wi_now_lead->getTimestamp();

			$wi_parse_lead_schedule_ts = static function ( $s, DateTimeZone $dtz ) {
				$s = trim( (string) $s );
				if ( '' === $s ) {
					return null;
				}
				foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
					$dt = DateTimeImmutable::createFromFormat( $fmt, $s, $dtz );
					if ( $dt instanceof DateTimeImmutable ) {
						$errs = DateTimeImmutable::getLastErrors();
						if ( false === $errs || ( empty( $errs['warning_count'] ) && empty( $errs['error_count'] ) ) ) {
							return $dt->getTimestamp();
						}
					}
				}
				return strtotime( $s );
			};

			// Check If Lead is Complete - Ignore
			if ( in_array( $result->lead_status, array( 'complete', 'attending', 'watched' ), true ) ) { //phpcs:ignore
				// IGNORE - done sequence
			} else {
				// ####################################
				//
				// Check 1 Day After
				//
				// ####################################
				$ts_1_day_after = $wi_parse_lead_schedule_ts( $result->date_1_day_after ?? '', $wi_lead_dtz );
				if ( 'sent' !== $result->date_1_day_after_check && null !== $ts_1_day_after && ( $time - $ts_1_day_after >= 0 ) ) {
					// Send Out Email
					// echo "<br><br><b>EMAIL :: 1 DAY AFTER :: ". $result->email ."</b>";
					if ( get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
						WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( 5 ) . " ({$result->date_1_day_after}) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_EMAIL );
						webinarignition_cron_email( $campaignID, $result->ID, 5, $result->name, $result->email, $result->date_picked_and_live, $result->lead_timezone );
						// Update In DB
						$wpdb->query(
							$wpdb->prepare(
								"UPDATE $table_db_name SET
								date_1_day_after_check = %s,
								date_after_live_check = %s,
								date_picked_and_live_check = %s,
								date_1_day_before_check = %s,
								date_1_hour_before_check = %s,
								lead_status = %s
								WHERE id = %d",
								'sent',
								$result->date_after_live_check,
								$result->date_picked_and_live_check,
								$result->date_1_day_before_check,
								$result->date_1_hour_before_check,
								'pending',
								$result->ID
							)
						);
					}
					continue;
				}

				// ####################################
				//
				// Check After Live Is Over
				//
				// ####################################
				$ts_after_live = $wi_parse_lead_schedule_ts( $result->date_after_live ?? '', $wi_lead_dtz );
				if ( 'sent' !== $result->date_after_live_check && null !== $ts_after_live && ( $time - $ts_after_live >= 0 ) ) {
					// Send Out Email
					// echo "<br><br><b>EMAIL :: 1 HOUR AFTER :: ". $result->email ."</b>";
					if ( get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
						WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( 4 ) . " ({$result->date_after_live}) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_EMAIL );
						webinarignition_cron_email( $campaignID, $result->ID, 4, $result->name, $result->email, $result->date_picked_and_live, $result->lead_timezone );
						// Update In DB
						$wpdb->query(
							$wpdb->prepare(
								"UPDATE $table_db_name SET
								date_after_live_check = %s,
								date_picked_and_live_check = %s,
								date_1_day_before_check = %s,
								date_1_hour_before_check = %s
								WHERE id = %d",
								'sent',
								$result->date_picked_and_live_check,
								$result->date_1_day_before_check,
								$result->date_1_hour_before_check,
								$result->ID
							)
						);
					}

					continue;
				}

				// ####################################
				//
				// Check LIVE Webinar
				//
				// ####################################
				$ts_picked_live = $wi_parse_lead_schedule_ts( $result->date_picked_and_live ?? '', $wi_lead_dtz );
				if ( 'sent' !== $result->date_picked_and_live_check && null !== $ts_picked_live && $time >= $ts_picked_live - 300 ) {
					// Send Out Email
					// echo "<br><br><b>EMAIL :: EVENT LIVE :: ". $result->email ."</b>";
					if ( get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
						WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( 3 ) . " ({$result->date_picked_and_live}) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_EMAIL );
						webinarignition_cron_email( $campaignID, $result->ID, 3, $result->name, $result->email, $result->date_picked_and_live, $result->lead_timezone );
						// Update In DB
						$wpdb->query(
							$wpdb->prepare(
								"UPDATE $table_db_name SET
								date_picked_and_live_check = %s,
								date_1_day_before_check = %s,
								date_1_hour_before_check = %s
								WHERE id = %d",
								'sent',
								$result->date_1_day_before_check,
								$result->date_1_hour_before_check,
								$result->ID
							)
						);
					}

					continue;
				}

				// ####################################
				//
				// Check 1 Hour Before
				//
				// ####################################

				$ts_1_hour_before = $wi_parse_lead_schedule_ts( $result->date_1_hour_before ?? '', $wi_lead_dtz );
				if ( 'sent' !== $result->date_1_hour_before_check && null !== $ts_1_hour_before && ( $time - $ts_1_hour_before >= 0 ) ) {
					// Send Out Email
					// echo "<br><br><b>EMAIL :: 1 HOUR BEFORE :: ". $result->email ."</b>";
					if ( get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
						WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( 2 ) . " ({$result->date_1_hour_before}) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_EMAIL );

						webinarignition_cron_email( $campaignID, $result->ID, 2, $result->name, $result->email, $result->date_picked_and_live, $result->lead_timezone );

						if ( ! empty( $result->phone ) ) {
							WebinarIgnition_Logs::add( "TXT notification ({$result->date_1_hour_before}) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->phone}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_SMS );
							webinarignition_send_txt_auto( $campaignID, $result->phone, $result->ID );
						}

						// Update In DB
						$wpdb->query(
							$wpdb->prepare(
								"UPDATE $table_db_name SET
								date_1_hour_before_check = %s,
								date_1_day_before_check = %s
								WHERE id = %d",
								'sent',
								$result->date_1_day_before_check,
								$result->ID
							)
						);

					}

					continue;
				}

				// start if loop
				// ####################################
				//
				// Check 1 Day Before
				//
				// ####################################

				$ts_1_day_before = $wi_parse_lead_schedule_ts( $result->date_1_day_before ?? '', $wi_lead_dtz );
				if ( 'sent' !== $result->date_1_day_before_check && null !== $ts_1_day_before && ( $time - $ts_1_day_before >= 0 ) && isset( $result->date_picked_and_live ) ) {

					// Input date string
					$input_date = trim( $result->date_picked_and_live ); // Trim any extra spaces or newlines

					$date_picked = null;
					foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
						$candidate = DateTimeImmutable::createFromFormat( $fmt, $input_date, $wi_lead_dtz );
						if ( $candidate instanceof DateTimeImmutable ) {
							$errs = DateTimeImmutable::getLastErrors();
							if ( false === $errs || ( empty( $errs['warning_count'] ) && empty( $errs['error_count'] ) ) ) {
								$date_picked = $candidate;
								break;
							}
						}
					}
					if ( ! $date_picked ) {
						continue;
					}

					// Format the date as 'm-d-Y'
					$date_picked_formatted = $date_picked->format( 'm-d-Y' );

					$today_start       = $wi_now_lead->setTime( 0, 0 );
					$today_formatted   = $today_start->format( 'm-d-Y' );

					if ( $today_formatted !== $date_picked_formatted ) { // don't send tomorrow-reminders on the day.
						if ( get_option( 'webinarignition_lead_confirmed_' . $result->ID ) ) {
							WebinarIgnition_Logs::add( webinarignition_prettifyNotificationTitle( 1 ) . " ({$result->date_1_day_before }) " . __( 'triggered for', 'webinar-ignition' ) . " {$result->name} ({$result->email}) - " . __( 'chosen starting date:', 'webinar-ignition' ) . " {$result->date_picked_and_live}", $campaignID, WebinarIgnition_Logs::AUTO_EMAIL );
							webinarignition_cron_email( $campaignID, $result->ID, 1, $result->name, $result->email, $result->date_picked_and_live, $result->lead_timezone );
							// Update In DB
							$wpdb->query(
								$wpdb->prepare(
									"UPDATE $table_db_name SET date_1_day_before_check = %s WHERE id = %d",
									'sent',
									$result->ID
								)
							);
						}

					}

					continue;
				}
				// end if loop
			} //end if
		} //end foreach
	} //end if
}//end if
