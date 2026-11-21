<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/wi-email-theme-colors.php';
}

if ( ! function_exists( 'wi_mail_plain_mail_text' ) ) {

	/**
	 * Plain-text mail field (subject, preview) — decode stored HTML entities.
	 *
	 * @param string $text Raw field text.
	 * @return string
	 */
	function wi_mail_plain_mail_text( $text ) {
		$text = wp_strip_all_tags( (string) $text );
		$text = str_replace( array( '&#038;', '&#38;' ), '&', $text );
		$prev = '';
		while ( $prev !== $text ) {
			$prev = $text;
			$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return trim( $text );
	}
}

if ( ! function_exists( 'wi_email_url_has_query_key' ) ) {
	/**
	 * True when $url query string already contains $key (empty value ok).
	 *
	 * @param string $url URL.
	 * @param string $key Query key.
	 * @return bool
	 */
	function wi_email_url_has_query_key( $url, $key ) {
		$key = (string) $key;
		if ( '' === $key || '' === (string) $url ) {
			return false;
		}
		$query = wp_parse_url( (string) $url, PHP_URL_QUERY );
		if ( ! is_string( $query ) || '' === $query ) {
			return false;
		}
		$args = array();
		wp_parse_str( $query, $args );
		return array_key_exists( $key, $args );
	}
}

if ( ! function_exists( 'wi_email_resolve_ics_join_url' ) ) {
	/**
	 * ICS LOCATION/URL: never '#' — Calendar export join, else live join, else home.
	 *
	 * @param object $webinar_data Campaign object.
	 * @param string $lead_id      Lead id/hash.
	 * @return string Absolute https URL.
	 */
	function wi_email_resolve_ics_join_url( $webinar_data, $lead_id ) {
		$url = '';
		if ( class_exists( 'WiCalendarExport' ) ) {
			$url = (string) WiCalendarExport::resolve_join_url( $webinar_data, (string) $lead_id );
		}
		if ( '' === $url || '#' === $url ) {
			if ( function_exists( 'wi_ensure_participant_url_builders_loaded' ) ) {
				wi_ensure_participant_url_builders_loaded();
			}
			if ( function_exists( 'wi_url_live_join' ) ) {
				$url = (string) wi_url_live_join( $webinar_data, (string) $lead_id, 'live' );
			} elseif ( function_exists( 'wi_ty_build_live_join_url' ) ) {
				$url = (string) wi_ty_build_live_join_url( $webinar_data, (string) $lead_id, 'live' );
			}
		}
		if ( '' === $url || '#' === $url ) {
			$url = home_url( '/' );
		}
		return $url;
	}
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
		// #Name-Fallback (Release-Blocker 2026-09-18): a standard registration form captures ONE
		// full name (`full_name`), not separate first/last fields. The AI generator emits
		// {FIRSTNAME} in the copy (and the placeholder list offers it), so the token stayed
		// literal in the delivered mail ("Hi {FIRSTNAME},"). Derive first/last from the full name
		// when the dedicated fields are absent and ALWAYS replace, so a participant never sees a
		// raw placeholder — for the mail body, subject and preview (all route through here).
		$wi_full_name_raw = '';
		if ( isset( $lead_meta_data['full_name']['value'] ) && '' !== trim( (string) $lead_meta_data['full_name']['value'] ) ) {
			$wi_full_name_raw = (string) $lead_meta_data['full_name']['value'];
		} elseif ( '' !== trim( (string) $name ) ) {
			$wi_full_name_raw = (string) $name;
		}
		$wi_name_parts = preg_split( '/\s+/u', trim( $wi_full_name_raw ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $wi_name_parts ) ) {
			// preg_split() returns false on invalid UTF-8; never let that reach count() (fatal on PHP 8).
			$wi_name_parts = array();
		}
		$wi_first_name = ( isset( $lead_meta_data['optName']['value'] ) && '' !== trim( (string) $lead_meta_data['optName']['value'] ) )
			? (string) $lead_meta_data['optName']['value']
			: ( ! empty( $wi_name_parts ) ? (string) $wi_name_parts[0] : '' );
		$wi_last_name = ( isset( $lead_meta_data['optLName']['value'] ) && '' !== trim( (string) $lead_meta_data['optLName']['value'] ) )
			? (string) $lead_meta_data['optLName']['value']
			: ( count( $wi_name_parts ) > 1 ? (string) $wi_name_parts[ count( $wi_name_parts ) - 1 ] : '' );
		$email_body = str_replace( '{FIRSTNAME}', $wi_first_name, $email_body );
		$email_body = str_replace( '{LASTNAME}', $wi_last_name, $email_body );
		// Handle optCustom_1 to optCustom_18
		for ($i = 1; $i <= 18; $i++) {
			$meta_key = 'optCustom_' . $i;
			$placeholder = '{CUSTOM' . $i . '}';

			if (isset($lead_meta_data[$meta_key]['value'])) {
				$value = $lead_meta_data[$meta_key]['value'];
				$email_body = str_replace($placeholder, $value, $email_body);
				// Legacy-Alias (Tobias 2026-09-15): the old dropdown emitted '{Custom Field1}'
				// (no space before the digit) while the label read "Custom Field 1". Stored mails
				// show that literal token, so both alias forms are replaced with the same value.
				// Pure receive-alias: never offered in the dropdown, never shown to the AI.
				$email_body = str_replace( '{Custom Field' . $i . '}', $value, $email_body );
				$email_body = str_replace( '{Custom Field ' . $i . '}', $value, $email_body );
			}
		}
		$email_body = str_replace( '{LEAD_NAME}', $name, $email_body );
		$email_body = str_replace( '{NAME}', $name, $email_body );
		$email_body = str_replace( '{TITLE}', wi_mail_plain_mail_text( $webinar_data->webinarURLName2 ), $email_body );
		$email_body = str_replace( '{HOST}', $webinar_data->webinar_host, $email_body );
		$email_body = str_replace( '{YEAR}', gmdate( 'Y' ), $email_body );
		$email_body = str_replace( '{EMAIL}', ! empty( $lead->email ) ? $lead->email : '', $email_body );

		$base_permalink = WebinarignitionManager::wi_ensure_absolute_email_url( $webinar_data->webinar_permalink );
		if ( $base_permalink === home_url( '/' ) && is_object( $webinar_data ) ) {
			$base_permalink = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		}
		if ( function_exists( 'wi_ensure_participant_url_builders_loaded' ) ) {
			wi_ensure_participant_url_builders_loaded();
		}

		// Join URL for {LINK} / {WEBINARURL} — never leave empty when lid is known (AS/admin-ajax belt).
		// Nach dem Webinar zeigt der Link in die Aufzeichnung, nicht in den Live-Raum (Tobias
		// 2026-11-14). Gemessen an Michaels Seite: die Aufzeichnungs-Mail ging 19:55 raus, fuenf
		// Minuten VOR dem Start, und ihr Button trug wi_state=live, also den Live-Raum. Der Slot
		// sagt, ob diese Mail nach dem Ende rausgeht; nur dann traegt der Link replay.
		$wi_join_state = 'live';
		if ( ! empty( $args['slot_num'] ) && function_exists( 'wi_mail_notif_body_join_state' ) ) {
			$wi_join_state = wi_mail_notif_body_join_state( $webinar_data, (int) $args['slot_num'] );
		}
		$join_url = '';
		if ( ! empty( $lead_id_url ) && function_exists( 'wi_url_live_join' ) ) {
			$join_url = (string) wi_url_live_join( $webinar_data, $lead_id_url, $wi_join_state );
		}
		if ( '' === $join_url && ! empty( $lead_id_url ) ) {
			if ( function_exists( 'wi_build_room_query_args' ) ) {
				$join_url = add_query_arg(
					wi_build_room_query_args( (int) $webinar_data->id, $wi_join_state, $lead_id_url, false ),
					$base_permalink
				);
			} else {
				$join_url = add_query_arg(
					array(
						'wi_id'     => (int) $webinar_data->id,
						'wi_state'  => $wi_join_state,
						'lid'       => $lead_id_url,
					),
					$base_permalink
				);
			}
		}
		if ( '' === $join_url ) {
			$join_url = $base_permalink;
		}

		// Thank-you / {SUBLINK} only — do not overwrite join CTA with TY.
		$webinar_landing_page = '';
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
			if ( '' === (string) $webinar_landing_page ) {
				$webinar_landing_page = $base_permalink;
			}
			$webinar_landing_page = add_query_arg( 'confirmed', '', $webinar_landing_page );
			$webinar_landing_page = add_query_arg( 'lid', $lead_id_url, $webinar_landing_page );
		}
		if ( '' === (string) $webinar_landing_page ) {
			$webinar_landing_page = $join_url;
		}

		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && ! empty( $webinar_data->paid_code ) ) {
			$paid_raw  = (string) $webinar_data->paid_code;
			$paid_hash = md5( $paid_raw );
			// Join: wi_ty_build_live_join_url already adds md5(paid_code). Never also append raw.
			if ( ! wi_email_url_has_query_key( $join_url, $paid_hash ) && ! wi_email_url_has_query_key( $join_url, $paid_raw ) ) {
				$join_url = add_query_arg( $paid_hash, '', $join_url );
			}
			// TY / {SUBLINK}: Manager gate checks raw paid_code in $_GET.
			if ( ! wi_email_url_has_query_key( $webinar_landing_page, $paid_raw ) && ! wi_email_url_has_query_key( $webinar_landing_page, $paid_hash ) ) {
				$webinar_landing_page = add_query_arg( $paid_raw, '', $webinar_landing_page );
			}
		}

		if ( ! empty( $additional_params ) ) {
			if ( is_string( $additional_params ) ) {
				if ( false !== strpos( $additional_params, '=' ) ) {
					$parsed_params = array();
					wp_parse_str( $additional_params, $parsed_params );
					if ( ! empty( $parsed_params ) ) {
						$join_url             = add_query_arg( $parsed_params, $join_url );
						$webinar_landing_page = add_query_arg( $parsed_params, $webinar_landing_page );
					}
				} else {
					// Paid-code flag: empty value, key is the hash.
					$join_url             = add_query_arg( $additional_params, '', $join_url );
					$webinar_landing_page = add_query_arg( $additional_params, '', $webinar_landing_page );
				}
			} elseif ( is_array( $additional_params ) ) {
				$join_url             = add_query_arg( $additional_params, $join_url );
				$webinar_landing_page = add_query_arg( $additional_params, $webinar_landing_page );
			}
		}
		$webinar_landing_link = $webinar_landing_page;
		// Always escape for HTML href="{WEBINARURL}" (roundcube/clients break on raw &).
		$_wi_url_for_body = empty( $args['is_sms'] ) ? esc_url( $join_url ) : $join_url;
		$email_body = str_replace( '{WEBINARURL}', $_wi_url_for_body, $email_body );
		$email_body = str_replace( '{WEBINARDESC}', $webinar_data->webinar_desc, $email_body );

		$email_body = wi_email_replace_link_placeholders_in_body( $email_body, $join_url, empty( $args['is_sms'] ) );
		$email_body = str_replace( '{SUBLINK}', $webinar_landing_link, $email_body );

		// Additive datetime tags (2026-09-15): {DATE_ONLY}, {TIME}, {TZ}, {CALENDAR} for body/SMS
		// contexts that go through this replacer without their own {DATE} step (SMS, mail tester).
		// {DATE} itself is never replaced here — the sending paths do that themselves.
		if ( isset( $args['datetime_ctx'] ) && is_array( $args['datetime_ctx'] ) && function_exists( 'wi_mail_apply_datetime_tags' ) ) {
			$dt_ctx = $args['datetime_ctx'];
			if ( ! empty( $args['is_sms'] ) ) {
				// SMS/TXT (Pruefer 2026-09-15): {CALENDAR:Label} muss die nackte URL liefern,
				// nie einen HTML-Anker — Markup gehoert nicht in einen TXT-Body.
				$dt_ctx['plain'] = true;
			}
			$email_body = wi_mail_apply_datetime_tags( $email_body, $dt_ctx );
		}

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
		// Additive datetime tags (2026-09-15): {DATE_ONLY}, {TIME}, {TZ}, {CALENDAR} — {DATE} itself
		// was already handled above and is never touched here. Caller supplies the pieces via
		// 'datetime_ctx' (date/time/tz/calendar), so values always match the site's own {DATE}.
		if ( isset( $args['datetime_ctx'] ) && is_array( $args['datetime_ctx'] ) && function_exists( 'wi_mail_apply_datetime_tags' ) ) {
			$field_text = wi_mail_apply_datetime_tags( $field_text, $args['datetime_ctx'] );
		}
		$additional_params = isset( $args['additional_params'] ) ? $args['additional_params'] : '';
		$field_text        = self::webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, $field_text, $additional_params, $args );
		return wi_mail_plain_mail_text( $field_text );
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
		$paid_raw  = (string) $webinar_data->paid_code;
		$paid_hash = md5( $paid_raw );
		if ( ! wi_email_url_has_query_key( $webinar_landing_page, $paid_raw ) && ! wi_email_url_has_query_key( $webinar_landing_page, $paid_hash ) ) {
			$webinar_landing_page = add_query_arg( $paid_raw, '', $webinar_landing_page );
		}
	}
	return $webinar_landing_page;
}
/**
 * Path of the calendar file that gets attached to a participant mail.
 *
 * This used to be one fixed "event.ics" per uploads month folder, so the join URL of the
 * LAST person who registered that month — which carries their personal lead hash — could be
 * fetched by anyone at a guessable address. Measured on Cloudways staging 2026-07-31: nine
 * such files, from 2025-09 to 2026-07, every one of them HTTP 200 with a real `lid=` inside.
 *
 * The ".htaccess Deny from all" trick used in inc/wi-request-trace.php is no help here: nginx
 * and IIS ignore it (verified on the same server, the trace log answered 200 despite it), and
 * uploads has to stay readable anyway. So the name itself carries the protection — salted with
 * AUTH_SALT via wp_hash(), therefore not reproducible from the outside. Directory listing is
 * already off (403). The file is only ever used as a wp_mail attachment, never linked, so no
 * participant-visible behaviour changes.
 *
 * Second effect, on purpose: one file per lead instead of one shared file means two people
 * registering in the same second can no longer overwrite each other's attachment.
 *
 * @param string|int $lead_id Lead the calendar entry belongs to.
 * @return string Absolute path inside the current uploads folder.
 */
function wi_ics_attachment_path( $lead_id ) {
	$upload_dir = wp_upload_dir();
	$token      = substr( wp_hash( 'wi-ics-' . (string) $lead_id ), 0, 20 );

	return $upload_dir['path'] . '/wi-event-' . $token . '.ics';
}
/**
 * Remember a calendar attachment so it can be removed again at the end of the request.
 *
 * Before the per-lead name above, every registration overwrote the same event.ics, so the
 * uploads folder never grew. One file per lead removes that accident of bookkeeping: nothing
 * in the plugin ever deleted these files, so every registration would leave one behind for
 * good — a participant's personal join URL, lid included, sitting at rest in uploads forever.
 *
 * Deleting it right after the mail is safe because the file exists only to be handed to
 * wp_mail() in the very same function that wrote it (four call sites: schedule_email_live_fn,
 * wi-lead-mail-async twice, callback.php). PHPMailer reads and encodes an attachment while
 * wp_mail() runs, long before shutdown. Doing it on 'shutdown' rather than after the send
 * also covers the paths where the mail is never attempted at all — blocked recipient domain,
 * unsubscribed lead, signup mail switched off — which would otherwise orphan the file.
 *
 * @param string $file_path Absolute path returned by wi_ics_attachment_path().
 * @return void
 */
function wi_ics_attachment_cleanup_after_request( $file_path ) {
	if ( ! is_string( $file_path ) || '' === $file_path ) {
		return;
	}

	if ( ! has_action( 'shutdown', 'wi_ics_attachment_cleanup_run' ) ) {
		add_action( 'shutdown', 'wi_ics_attachment_cleanup_run', 99 );
	}

	wi_ics_attachment_cleanup_registry( $file_path );
}
/**
 * Holder for the attachment paths written during this request.
 *
 * @param string|null $add Path to remember, or null to read the list.
 * @return array List of absolute paths.
 */
function wi_ics_attachment_cleanup_registry( $add = null ) {
	static $paths = array();

	if ( null !== $add ) {
		$paths[ $add ] = true;
	}

	return array_keys( $paths );
}
/**
 * Delete the calendar attachments this request wrote.
 *
 * The name pattern is checked again here so this can never remove anything but a file the
 * helper above created.
 *
 * @return void
 */
function wi_ics_attachment_cleanup_run() {
	foreach ( wi_ics_attachment_cleanup_registry() as $path ) {
		if ( preg_match( '#/wi-event-[0-9a-f]{20}\.ics$#', $path ) && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
function generate_ics_file( $event_data ) {
        if ( ! class_exists( 'WiCalendarExport' ) ) {
            return false;
        }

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

        $url = wi_email_resolve_ics_join_url( $results, (string) $lead_id );

        [ $start_utc, $end_utc ] = WiCalendarExport::live_range_utc( $results, $lead );
        $meta = WiCalendarExport::build_event_meta( $results, $lead, $start_utc, $end_utc, $url );
        $wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead );

        $file_path  = wi_ics_attachment_path( $lead_id );
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        wi_ics_attachment_cleanup_after_request( $file_path );
        return $file_path;
    }

    // ─────────────────────────────────────────────────────────
    // generate_renotification_ics_file — uses event_data webdate/webtime
    // ─────────────────────────────────────────────────────────
    function generate_renotification_ics_file( $event_data ) {
        if ( ! class_exists( 'WiCalendarExport' ) ) {
            return false;
        }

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

        $url = wi_email_resolve_ics_join_url( $results, (string) $lead_id );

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

        $file_path  = wi_ics_attachment_path( $lead_id );
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        wi_ics_attachment_cleanup_after_request( $file_path );
        return $file_path;
    }

    // generate_icsA_file — uses lead's date_picked_and_live
    // ─────────────────────────────────────────────────────────
    function generate_icsA_file( $event_data ) {
        if ( ! class_exists( 'WiCalendarExport' ) ) {
            return false;
        }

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

        $url = wi_email_resolve_ics_join_url( $results, (string) $lead_id );

        // Build UTC range via WiCalendarExport (lead_timezone from lead row).
        $range = WiCalendarExport::evergreen_slot_range_utc( $results, $lead_row );
        if ( ! $range ) {
            return false;
        }
        [ $start_utc, $end_utc ] = $range;
        $meta = WiCalendarExport::build_event_meta( $results, $lead_row, $start_utc, $end_utc, $url );
        $wi_ics_tzid = WiCalendarExport::ics_tzid_for_lead( $results, $lead_row );

        $file_path  = wi_ics_attachment_path( $lead_id );
        file_put_contents( $file_path, WiCalendarExport::ics_string_from_meta( $meta, $start_utc, $end_utc, $wi_ics_tzid ) );
        wi_ics_attachment_cleanup_after_request( $file_path );
        return $file_path;
    }

