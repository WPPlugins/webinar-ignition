<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
}

class WebinarignitionEmailManager {

	public static function webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, $email_body, $additional_params = '', $args = array() ) {
		WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
		$lead_id_url = ! empty( $lead ) ? $lead->hash_ID : '';
		$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm', webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );

			if ( ! empty( $lead_meta['meta_value'] ) ) {
				$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
				$lead_meta_data = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );
			}else{
				$lead_meta_data = array();
			}
			
		if ( ! empty( $webinar_data->footer_branding ) && 'show' === $webinar_data->footer_branding ) {
			$email_body = str_replace( '{AFFILIATE}', $webinar_data->footer_branding_url, $email_body );
		}

		$name = ! empty( $lead->name ) ? $lead->name : '';
			if(in_array('full_name', array_keys($lead_meta_data))) {
				$email_body = str_replace( '{FULLNAME}', $lead_meta_data['full_name']['value'], $email_body );
			} else {
				$email_body = str_replace( '{FULLNAME}', $name, $email_body );
			}
		if(in_array('optReason', array_keys($lead_meta_data))) {
			$email_body = str_replace( '{REASON}', $lead_meta_data['optReason']['value'], $email_body );
		}
		if(in_array('optSalutation', array_keys($lead_meta_data))) {
			$email_body = str_replace( '{SALUTATION}', $lead_meta_data['optSalutation']['value'], $email_body );
		}
		if(in_array('optPhone', array_keys($lead_meta_data))) {
			$email_body = str_replace( '{PHONENUM}', $lead_meta_data['optPhone']['value'], $email_body );
		}
		if(in_array('optName', array_keys($lead_meta_data))) {
			$email_body = str_replace( '{FIRSTNAME}', $lead_meta_data['optName']['value'], $email_body );
		}
		if(in_array('optLName', array_keys($lead_meta_data))) {
			$email_body = str_replace( '{LASTNAME}', $lead_meta_data['optLName']['value'], $email_body );
		}
		// Handle optCustom_1 to optCustom_18
		for ($i = 1; $i <= 18; $i++) {
			$meta_key = 'optCustom_' . $i;
			$placeholder = '{CUSTOM' . $i . '}';

			if (isset($lead_meta_data[$meta_key]['value'])) {
				$email_body = str_replace($placeholder, $lead_meta_data[$meta_key]['value'], $email_body);
			}
		}
		$email_body = str_replace( '{LEAD_NAME}', $name, $email_body );
		$email_body = str_replace( '{NAME}', $name, $email_body );
		$email_body = str_replace( '{TITLE}', $webinar_data->webinarURLName2, $email_body );
		$email_body = str_replace( '{HOST}', $webinar_data->webinar_host, $email_body );
		$email_body = str_replace( '{YEAR}', gmdate( 'Y' ), $email_body );
		$email_body = str_replace( '{EMAIL}', ! empty( $lead->email ) ? $lead->email : '', $email_body );

		$base_permalink = WebinarignitionManager::wi_ensure_absolute_email_url( $webinar_data->webinar_permalink );
		if ( $base_permalink === home_url( '/' ) && is_object( $webinar_data ) ) {
			$base_permalink = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		}
		$default_webinar_link  = $base_permalink . ( strstr( $base_permalink, '?' ) ? '&' : '?' );
		$default_webinar_link .= "live=1&webinar&lid={$lead_id_url}";
		$webinar_landing_page  = $default_webinar_link;

		// Thank-you / {SUBLINK}: custom_thankyou_page (GB TY), not registration/custom webinar slug.
		if ( ! empty( $lead_id_url ) && function_exists( 'wi_url_thankyou_confirmed' ) ) {
			$ty_confirmed_url = wi_url_thankyou_confirmed( $webinar_data, $lead_id_url );
			if ( '' !== (string) $ty_confirmed_url ) {
				$webinar_landing_page = $ty_confirmed_url;
			}
		} elseif ( ! empty( $lead_id_url ) && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
			$webinar_landing_page = webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id_url );
		} elseif ( ! empty( $lead_id_url ) ) {
			$webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_data->id );
			if ( isset( $webinar_data->custom_webinar_page ) && ! empty( $webinar_data->custom_webinar_page ) ) {
				$webinar_post_id = absint( $webinar_data->custom_webinar_page );
			}
			if ( ! empty( $webinar_post_id ) ) {
				$webinar_post_status = get_post_status( $webinar_post_id );
				if ( wp_validate_boolean( $webinar_post_status ) ) {
					$webinar_landing_page = WebinarignitionManager::wi_ensure_absolute_email_url( get_the_permalink( $webinar_post_id ) );
				}
			}
			$webinar_landing_page = add_query_arg( 'confirmed', '', $webinar_landing_page );
			$webinar_landing_page = add_query_arg( 'lid', $lead_id_url, $webinar_landing_page );
		} else {
			$webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_data->id );
			if ( isset( $webinar_data->custom_webinar_page ) && ! empty( $webinar_data->custom_webinar_page ) ) {
				$webinar_post_id = absint( $webinar_data->custom_webinar_page );
			}
			if ( ! empty( $webinar_post_id ) ) {
				$webinar_post_status = get_post_status( $webinar_post_id );
				if ( wp_validate_boolean( $webinar_post_status ) ) {
					$webinar_landing_page = WebinarignitionManager::wi_ensure_absolute_email_url( get_the_permalink( $webinar_post_id ) );
				}
			}
		}

		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) ) {
			$webinar_landing_page = add_query_arg( $webinar_data->paid_code, '', $webinar_landing_page );
		}

		if ( ! empty( $additional_params ) ) {
			$webinar_landing_page = add_query_arg( $additional_params, '', $webinar_landing_page );
		}
		if ( false === strpos( (string) $webinar_landing_page, 'webinar' ) ) {
			$webinar_landing_page .= '&webinar';
		}
		$webinar_landing_link = $webinar_landing_page;
		$email_body = str_replace( '{WEBINARURL}', $webinar_landing_page, $email_body );
		$email_body = str_replace( '{WEBINARDESC}', $webinar_data->webinar_desc, $email_body );

		$email_body = wi_email_replace_link_placeholders_in_body( $email_body, $webinar_landing_link, empty( $args['is_sms'] ) );
		$email_body = str_replace( '{SUBLINK}', $webinar_landing_link, $email_body );

		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );

		return $email_body;
	}

	/**
	 * Replace placeholders in plain email fields (subject, heading, preview).
	 *
	 * @param object $webinar_data Campaign data.
	 * @param int    $lead_id      Lead ID.
	 * @param string $field_text   Field content.
	 * @param array  $args         Optional. date_plain, additional_params.
	 * @return string
	 */
	public static function webinarignition_replace_email_field_placeholders( $webinar_data, $lead_id, $field_text, $args = array() ) {
		if ( ! is_string( $field_text ) || '' === $field_text ) {
			return (string) $field_text;
		}
		if ( ! is_array( $args ) ) {
			$args = array();
		}
		$date_plain = isset( $args['date_plain'] ) ? (string) $args['date_plain'] : '';
		if ( '' !== $date_plain ) {
			$field_text = str_replace( '{DATE}', $date_plain, $field_text );
		}
		$additional_params = isset( $args['additional_params'] ) ? $args['additional_params'] : '';
		$field_text        = self::webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, $field_text, $additional_params, $args );
		return trim( wp_strip_all_tags( $field_text ) );
	}

	public static function webinarignition_get_email_head() {
		ob_start();
		?><!DOCTYPE html>
		<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width">
			<meta http-equiv="X-UA-Compatible" content="IE=edge">
			<meta name="x-apple-disable-message-reformatting">
			<style>

				html,
				body {
					margin: 0 auto !important;
					padding: 0 !important;
					height: 100% !important;
					width: 100% !important;
					background: #f1f1f1;
				}

				* {
					-ms-text-size-adjust: 100%;
					-webkit-text-size-adjust: 100%;
				}

				/* What it does: Centers email on Android 4.4 */
				div[style*="margin: 16px 0"] {
					margin: 0 !important;
				}

				table,
				td {
					mso-table-lspace: 0pt !important;
					mso-table-rspace: 0pt !important;
				}


				table {
					border-spacing: 0 !important;
					border-collapse: collapse !important;
					table-layout: fixed !important;
					margin: 0 auto !important;
				}


				img {
					-ms-interpolation-mode:bicubic;
				}


				a {
					text-decoration: none;
				}

				*[x-apple-data-detectors],  /* iOS */
				.unstyle-auto-detected-links *,
				.aBn {
					border-bottom: 0 !important;
					cursor: default !important;
					color: inherit !important;
					text-decoration: none !important;
					font-size: inherit !important;
					font-family: inherit !important;
					font-weight: inherit !important;
					line-height: inherit !important;
				}

				.a6S {
					display: none !important;
					opacity: 0.01 !important;
				}

				.im {
					color: inherit !important;
				}

				img.g-img + div {
					display: none !important;
				}

				/* iPhone 4, 4S, 5, 5S, 5C, and 5SE */
				@media only screen and (min-device-width: 320px) and (max-device-width: 374px) {
					u ~ div .email-container {
						min-width: 320px !important;
					}
				}
				/* iPhone 6, 6S, 7, 8, and X */
				@media only screen and (min-device-width: 375px) and (max-device-width: 413px) {
					u ~ div .email-container {
						min-width: 375px !important;
					}
				}
				/* iPhone 6+, 7+, and 8+ */
				@media only screen and (min-device-width: 414px) {
					u ~ div .email-container {
						min-width: 414px !important;
					}
				}

				.bg_white{
					background: #ffffff;
				}
				.bg_light{
					background: #fafafa;
				}
				.bg_black{
					background: #000000;
				}
				.bg_dark{
					background: rgba(0,0,0,.8);
				}
				.email-section{
					padding:2.5em;
				}

				h1,h2,h3,h4,h5,h6{
					font-family: "Nunito Sans", sans-serif;
					color: #000000;
					margin-top: 0;
				}
				a{
					color: #f5564e;
				}
			</style>
		</head>
		<?php
		return ob_get_clean();
	}
}

function generate_webinar_url($webinar_id = null, $lead_id = null, $additional_params = array()) {
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		return '';
	}
	if ( ! empty( $lead_id ) && function_exists( 'wi_url_thankyou_confirmed' ) ) {
		$webinar_landing_page = wi_url_thankyou_confirmed( $webinar_data, (string) $lead_id );
	} elseif ( ! empty( $lead_id ) && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
		$webinar_landing_page = webinarignition_get_thankyou_confirmed_url( $webinar_data, (string) $lead_id );
	} else {
		$webinar_landing_page = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' )
			: '';
	}
	if ( '' === (string) $webinar_landing_page ) {
		return '';
	}
	if ( ! empty( $additional_params ) && is_array( $additional_params ) ) {
		$webinar_landing_page = add_query_arg( $additional_params, $webinar_landing_page );
	}
	if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && ! empty( $webinar_data->paid_code ) ) {
		$webinar_landing_page = add_query_arg( $webinar_data->paid_code, '', $webinar_landing_page );
	}
	if ( false === strpos( (string) $webinar_landing_page, 'webinar' ) ) {
		$webinar_landing_page .= '&webinar';
	}
	return $webinar_landing_page;
}
function generate_ics_file( $event_data ) {

        $lead_id      = $event_data['id'];
        $webinar_data = $event_data['webdata'];
        $results      = $webinar_data;
        $lead         = isset( $event_data['leadinfo'] ) ? (object) $event_data['leadinfo'] : (object) [];

        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition';
        $webinar_id    = WiCalendarExport::campaign_id_from_webinar( $results );
        $data = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ),
            OBJECT
        );

        $webinar_title = sanitize_text_field( $results->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
        $desc          = wp_strip_all_tags( $results->webinar_desc     ?: _x( 'What you will take away from this live session.', 'user_journey', 'webinar-ignition' ) );

        $url = class_exists( 'WiCalendarExport' )
            ? WiCalendarExport::resolve_join_url( $results, (string) $lead_id )
            : '#';

        [ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $results, $lead );
        $meta = WiCalendarExport::build_event_meta( $results, $lead, $start_utc, $end_utc, $url );
        $wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead );

        $upload_dir = wp_upload_dir();
        $file_path  = $upload_dir['path'] . '/event.ics';
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        return $file_path;
    }

    // ─────────────────────────────────────────────────────────
    // generate_renotification_ics_file — uses event_data webdate/webtime
    // ─────────────────────────────────────────────────────────
    function generate_renotification_ics_file( $event_data ) {

        $lead_id      = $event_data['id'];
        $webinar_data = $event_data['webdata'];
        $results      = $webinar_data;

        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition';
        $webinar_id    = WiCalendarExport::campaign_id_from_webinar( $results );
        $data = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ),
            OBJECT
        );

        $webinar_title = sanitize_text_field( $results->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
        $desc          = wp_strip_all_tags( $results->webinar_desc     ?: _x( 'What you will take away from this live session.', 'user_journey', 'webinar-ignition' ) );

        $url = class_exists( 'WiCalendarExport' )
            ? WiCalendarExport::resolve_join_url( $results, (string) $lead_id )
            : '#';

        // Renotification: webdate/webtime provided in event_data — parse in webinar timezone.
        $duration  = ( property_exists( $results, 'webinar_start_duration' ) && isset( $results->webinar_start_duration ) )
            ? (int) $results->webinar_start_duration : 60;
        $tzid_raw  = WebinarignitionManager::wi_normalize_tzid( $results->webinar_timezone );
        $tz_obj    = new DateTimeZone( $tzid_raw );
        $start_utc = null;
        if ( class_exists( 'WiEventSchedule' ) && ! empty( $event_data['webdate'] ) && ! empty( $event_data['webtime'] ) ) {
            $dt_local = WiEventSchedule::parse_local( $event_data['webdate'], $event_data['webtime'], $tzid_raw );
            if ( $dt_local instanceof DateTimeImmutable ) {
                $start_utc = $dt_local->setTimezone( new DateTimeZone( 'UTC' ) );
            }
        }
        if ( ! $start_utc instanceof DateTimeImmutable ) {
            $date = DateTime::createFromFormat( 'm-d-Y h:i A', $event_data['webdate'] . ' ' . $event_data['webtime'], $tz_obj );
            if ( ! $date instanceof DateTime ) {
                $date = DateTime::createFromFormat( 'm-d-Y H:i', $event_data['webdate'] . ' ' . $event_data['webtime'], $tz_obj );
            }
            if ( ! $date instanceof DateTime ) {
                return false;
            }
            $start_utc = DateTimeImmutable::createFromMutable( $date )->setTimezone( new DateTimeZone( 'UTC' ) );
        }
        $end_utc = $start_utc->modify( '+' . $duration . ' minutes' );
        $lead_tz_obj = (object) [ 'id' => $lead_id, 'lead_id' => $lead_id ];
        $meta    = WiCalendarExport::build_event_meta( $results, $lead_tz_obj, $start_utc, $end_utc, $url );
        $wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead_tz_obj );

        $upload_dir = wp_upload_dir();
        $file_path  = $upload_dir['path'] . '/event.ics';
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        return $file_path;
    }

    // generate_icsA_file — uses lead's date_picked_and_live
    // ─────────────────────────────────────────────────────────
    function generate_icsA_file( $event_data ) {

        $lead_id      = $event_data['id'];
        $webinar_data = $event_data['webdata'];
        $leadinfo     = $event_data['leadinfo'];
        $results      = $webinar_data;
        $lead_row     = (object) $leadinfo;

        if ( empty( $leadinfo['date_picked_and_live'] ) ) {
            return false;
        }

        $webinar_title = sanitize_text_field( $results->webinarURLName2 ?: __( 'Webinar Title', 'webinar-ignition' ) );
        $desc          = wp_strip_all_tags( $results->webinar_desc     ?: _x( 'What you will take away from this live session.', 'user_journey', 'webinar-ignition' ) );

        $url = class_exists( 'WiCalendarExport' )
            ? WiCalendarExport::resolve_join_url( $results, (string) $lead_id )
            : '#';

        // Build UTC range via WiCalendarExport (lead_timezone from lead row).
        $range = WiCalendarExport::evergreen_slot_range_utc( $results, $lead_row );
        if ( ! $range ) {
            return false;
        }
        [ $start_utc, $end_utc ] = $range;
        $meta = WiCalendarExport::build_event_meta( $results, $lead_row, $start_utc, $end_utc, $url );
        $wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead_row );

        $upload_dir = wp_upload_dir();
        $file_path  = $upload_dir['path'] . '/event.ics';
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        return $file_path;
    }

