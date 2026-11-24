<?php
/**
 * WI — Asynchronous lead processing (Action Scheduler callbacks).
 *
 * Bundles two async paths on the `webinarignition_lead_added` hook:
 *   1. AR Server-Mode POST (A246) — when lead_transfer_mode === 'server'
 *      Submits the lead to the configured AR-URL via wp_remote_post on the
 *      next AS tick (no synchronous blocking of the redirect to TY).
 *      After 5 consecutive AS failures the webinar auto-falls back to
 *      iframe-mode (lead_transfer_mode='iframe', ar_fallback_activated=1).
 *   2. Mail-Async defer (A237 P3) lives in inc/wi-lead-mail-async.php
 *      (signup + admin notice via Action Scheduler; webhooks stay sync).
 *
 * @package WebinarIgnition
 * @since   4.12.132
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_lead_async_stamp_last_send' ) ) {

	/**
	 * A256 — Stamp ar_last_lead_sent_at on every lead_added event.
	 *
	 * Covers both server-mode and iframe-mode as a best-effort "last
	 * transferred lead" timestamp. Rendered in Tab 3 next to the Lead
	 * Transfer Mode dropdown via human_time_diff().
	 *
	 * Hooked at priority 5 (before mail + AS-schedule listeners on 10/20)
	 * so the stamp persists even if a later listener fatals.
	 *
	 * @param int   $webinar_id    Webinar ID.
	 * @param int   $lead_id       Lead ID (unused but kept for hook signature).
	 * @param array $lead_metadata Optional metadata (unused).
	 */
	function wi_lead_async_stamp_last_send( $webinar_id, $lead_id, $lead_metadata = array() ) {
		unset( $lead_id, $lead_metadata );
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return;
		}
		update_option( 'wi_ar_last_lead_sent_at_' . $webinar_id, time(), false );
	}
}

if ( ! function_exists( 'wi_get_ar_last_lead_sent_at' ) ) {

	/**
	 * Last lead_added stamp for Tab 3 (lightweight option, legacy campaign field fallback).
	 *
	 * @param int         $webinar_id   Webinar ID.
	 * @param object|null $webinar_data Optional campaign object for legacy fallback.
	 * @return int Unix timestamp or 0.
	 */
	function wi_get_ar_last_lead_sent_at( $webinar_id, $webinar_data = null ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return 0;
		}
		$stamp = (int) get_option( 'wi_ar_last_lead_sent_at_' . $webinar_id, 0 );
		if ( $stamp > 0 ) {
			return $stamp;
		}
		if ( is_object( $webinar_data ) && isset( $webinar_data->ar_last_lead_sent_at ) ) {
			return (int) $webinar_data->ar_last_lead_sent_at;
		}
		return 0;
	}
}
add_action( 'webinarignition_lead_added', 'wi_lead_async_stamp_last_send', 5, 3 );

if ( ! function_exists( 'wi_lead_async_build_lead_snapshot' ) ) {

	/**
	 * A259 — Extract name/email/phone from lead_added hook metadata for AS serialization.
	 *
	 * @param mixed $lead_metadata Object from webinarignition_get_lead_info or array.
	 * @return array{name:string,email:string,phone:string}
	 */
	function wi_lead_async_build_lead_snapshot( $lead_metadata ) {
		$name  = '';
		$email = '';
		$phone = '';
		if ( is_object( $lead_metadata ) ) {
			$name  = isset( $lead_metadata->name ) ? trim( (string) $lead_metadata->name ) : '';
			$email = isset( $lead_metadata->email ) ? trim( (string) $lead_metadata->email ) : '';
			$phone = isset( $lead_metadata->phone ) ? trim( (string) $lead_metadata->phone ) : '';
		} elseif ( is_array( $lead_metadata ) ) {
			$name  = isset( $lead_metadata['name'] ) ? trim( (string) $lead_metadata['name'] ) : '';
			$email = isset( $lead_metadata['email'] ) ? trim( (string) $lead_metadata['email'] ) : '';
			$phone = isset( $lead_metadata['phone'] ) ? trim( (string) $lead_metadata['phone'] ) : '';
		}
		return array(
			'name'  => $name,
			'email' => $email,
			'phone' => $phone,
		);
	}
}

if ( ! function_exists( 'wi_lead_async_utm_columns' ) ) {

	/**
	 * A1UTM — Read the five UTM columns from a lead row (live or evergreen) for the
	 * combined ar_utm field in the server-mode AR POST.
	 *
	 * @param object $webinar Campaign object.
	 * @param int    $lead_id Lead ID.
	 * @return array<string,string> Column => value (only non-empty).
	 */
	function wi_lead_async_utm_columns( $webinar, $lead_id ) {
		$lead_id = (int) $lead_id;
		$out     = array();
		if ( $lead_id <= 0 || ! is_object( $webinar ) ) {
			return $out;
		}
		global $wpdb;
		$is_auto     = function_exists( 'webinarignition_is_auto' ) ? webinarignition_is_auto( $webinar ) : false;
		$leads_table = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT utm_source, utm_medium, utm_campaign, utm_term, utm_content FROM `{$leads_table}` WHERE ID = %d", $lead_id ),
			ARRAY_A
		);
		if ( empty( $row ) ) {
			return $out;
		}
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $utm_key ) {
			if ( isset( $row[ $utm_key ] ) && '' !== trim( (string) $row[ $utm_key ] ) ) {
				$out[ $utm_key ] = trim( (string) $row[ $utm_key ] );
			}
		}
		return $out;
	}
}


if ( ! function_exists( 'wi_lead_async_parse_ar_hidden' ) ) {

	/**
	 * A260 — Parse stored ar_hidden HTML into POST body pairs.
	 *
	 * @param string $html Concatenated hidden input tags.
	 * @return array<string,string>
	 */
	function wi_lead_async_parse_ar_hidden( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return array();
		}

		$out = array();
		if ( ! preg_match_all( '/<input\b[^>]*>/i', $html, $matches ) ) {
			return $out;
		}

		foreach ( $matches[0] as $tag ) {
			if ( preg_match( '/\btype=(["\']?)([^"\'\s>]+)\1/i', $tag, $type_match ) ) {
				if ( 'hidden' !== strtolower( $type_match[2] ) ) {
					continue;
				}
			}

			$name = '';
			if ( preg_match( '/\bname=(["\'])([^"\']+)\1/i', $tag, $name_match ) ) {
				$name = $name_match[2];
			} elseif ( preg_match( '/\bname=([^\s>]+)/i', $tag, $name_match ) ) {
				$name = $name_match[1];
			}

			if ( '' === $name || ! preg_match( '/^[A-Za-z0-9_\-\[\]]+$/', $name ) ) {
				continue;
			}

			$value = '';
			if ( preg_match( '/\bvalue=(["\'])([^"\']*)\1/i', $tag, $value_match ) ) {
				$value = $value_match[2];
			} elseif ( preg_match( '/\bvalue=([^\s>]+)/i', $tag, $value_match ) ) {
				$value = $value_match[1];
			}

			if ( count( $out ) >= 20 ) {
				break;
			}

			$out[ $name ] = sanitize_text_field( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_lead_async_build_ar_payload' ) ) {

	/**
	 * A259 — Build AR POST body using configured field names (iframe parity for core fields).
	 *
	 * @param array  $lead_core name, email, phone.
	 * @param object $webinar   Campaign object.
	 * @param array  $lead_utm  Optional five lead UTM columns (utm_source/medium/campaign/term/content).
	 * @return array
	 */
	function wi_lead_async_build_ar_payload( $lead_core, $webinar, $lead_utm = array() ) {
		$name  = isset( $lead_core['name'] ) ? trim( (string) $lead_core['name'] ) : '';
		$email = isset( $lead_core['email'] ) ? trim( (string) $lead_core['email'] ) : '';
		$phone = isset( $lead_core['phone'] ) ? trim( (string) $lead_core['phone'] ) : '';

		$first_name = $name;
		$last_name  = '';
		if ( false !== strpos( $name, ' ' ) ) {
			$parts = explode( ' ', $name, 2 );
			$first_name = isset( $parts[0] ) ? trim( (string) $parts[0] ) : $name;
			$last_name  = isset( $parts[1] ) ? trim( (string) $parts[1] ) : '';
		}

		$payload = array();
		if ( is_object( $webinar ) && ! empty( $webinar->ar_name ) ) {
			$payload[ (string) $webinar->ar_name ] = $first_name;
		}
		if ( is_object( $webinar ) && ! empty( $webinar->ar_lname ) ) {
			$payload[ (string) $webinar->ar_lname ] = $last_name;
		}
		if ( is_object( $webinar ) && ! empty( $webinar->ar_email ) ) {
			$payload[ (string) $webinar->ar_email ] = $email;
		}
		if ( is_object( $webinar ) && ! empty( $webinar->ar_phone ) && '' !== $phone ) {
			$payload[ (string) $webinar->ar_phone ] = $phone;
		}
		if ( is_object( $webinar ) && ! empty( $webinar->ar_utm ) && ! empty( $lead_utm ) && function_exists( 'wi_lead_utm_combined_query' ) ) {
			$wi_utm_combined = wi_lead_utm_combined_query( $lead_utm );
			if ( '' !== $wi_utm_combined ) {
				$payload[ (string) $webinar->ar_utm ] = $wi_utm_combined;
			}
		}

		if ( empty( $payload ) ) {
			$payload = array(
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'email'      => $email,
				'phone'      => $phone,
			);
		}

		$hidden_fields = array();
		if ( is_object( $webinar ) && ! empty( $webinar->ar_hidden ) ) {
			$hidden_fields = wi_lead_async_parse_ar_hidden( $webinar->ar_hidden );
		}
		if ( ! empty( $hidden_fields ) ) {
			$payload = array_merge( $hidden_fields, $payload );
		}

		return apply_filters( 'wi_ar_server_post_payload', $payload, $lead_core, $webinar );
	}
}

if ( ! function_exists( 'wi_lead_async_schedule_ar_post' ) ) {

	/**
	 * On lead_added: if webinar uses server-mode + has AR-URL, schedule AS job.
	 *
	 * @param int   $webinar_id   Webinar ID.
	 * @param int   $lead_id      Newly created lead ID.
	 * @param array $lead_metadata Optional lead metadata (unused here, kept for hook compat).
	 */
	function wi_lead_async_schedule_ar_post( $webinar_id, $lead_id, $lead_metadata = array() ) {
		$webinar_id = (int) $webinar_id;
		$lead_id    = (int) $lead_id;
		if ( $webinar_id <= 0 || $lead_id <= 0 ) {
			return;
		}
		$webinar = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$mode = isset( $webinar->lead_transfer_mode ) ? (string) $webinar->lead_transfer_mode : 'iframe';
		if ( 'server' !== $mode ) {
			return; // iframe-mode handled by existing AR form on the frontend.
		}
		if ( empty( $webinar->ar_url ) ) {
			return;
		}
		$lead_snapshot = wi_lead_async_build_lead_snapshot( $lead_metadata );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time(), 'wi_ar_server_post', array( $lead_id, $webinar_id, $lead_snapshot ), 'wi-lead-async' );
		} else {
			// AS not available — fall back to immediate synchronous attempt.
			wi_lead_async_run_ar_post( $lead_id, $webinar_id, $lead_snapshot );
		}
	}
}
add_action( 'webinarignition_lead_added', 'wi_lead_async_schedule_ar_post', 20, 3 );

if ( ! function_exists( 'wi_lead_async_run_ar_post' ) ) {

	/**
	 * AS callback: POST the lead to AR-URL. Counts failures and triggers iframe fallback.
	 *
	 * @param int        $lead_id       Lead ID.
	 * @param int        $webinar_id    Webinar ID.
	 * @param array|null $lead_snapshot Optional name/email/phone from lead_added hook.
	 */
	function wi_lead_async_run_ar_post( $lead_id, $webinar_id, $lead_snapshot = array() ) {
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $lead_id <= 0 || $webinar_id <= 0 ) {
			return;
		}
		$webinar = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar ) || empty( $webinar->ar_url ) ) {
			return;
		}

		if ( ! is_array( $lead_snapshot ) ) {
			$lead_snapshot = array();
		}

		$name  = isset( $lead_snapshot['name'] ) ? trim( (string) $lead_snapshot['name'] ) : '';
		$email = isset( $lead_snapshot['email'] ) ? trim( (string) $lead_snapshot['email'] ) : '';
		$phone = isset( $lead_snapshot['phone'] ) ? trim( (string) $lead_snapshot['phone'] ) : '';

		global $wpdb;
		$is_auto     = function_exists( 'webinarignition_is_auto' ) ? webinarignition_is_auto( $webinar ) : false;
		$leads_table = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );

		// Fallback: DB read with correct columns + table (live vs evergreen).
		if ( '' === $email && '' === $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$lead = $wpdb->get_row(
				$wpdb->prepare( "SELECT name, email, phone FROM `{$leads_table}` WHERE ID = %d", $lead_id ),
				ARRAY_A
			);
			if ( ! empty( $lead ) ) {
				$name  = isset( $lead['name'] ) ? trim( (string) $lead['name'] ) : '';
				$email = isset( $lead['email'] ) ? trim( (string) $lead['email'] ) : '';
				$phone = isset( $lead['phone'] ) ? trim( (string) $lead['phone'] ) : '';
			}
		}

		// Skip empty payload — no pointless POST to AR endpoint.
		if ( '' === $email && '' === $name ) {
			return;
		}

		$lead_core = array(
			'name'  => $name,
			'email' => $email,
			'phone' => $phone,
		);
		// #A1UTM: read the five UTM columns from the fresh lead row so the combined ar_utm
		// field can be built server-side for the AR POST (same source as the stored lead).
		$lead_utm = array();
		if ( ! empty( $webinar->ar_utm ) ) {
			$lead_utm = wi_lead_async_utm_columns( $webinar, $lead_id );
		}
		$payload = wi_lead_async_build_ar_payload( $lead_core, $webinar, $lead_utm );

		// #AS (2026-11-23): `wp_safe_remote_post` refuses loopback and private targets, so a URL
		// that slipped past an older save cannot pull leads into the host's own network. A host
		// whose autoresponder really lives inside that network opens the door with the same filter
		// the save uses: add_filter( 'wi_ar_url_allow_private', '__return_true' );
		$wi_ar_allow_private = (bool) apply_filters( 'wi_ar_url_allow_private', false, (string) $webinar->ar_url );
		$wi_ar_post_args     = array(
			'timeout'     => 10,
			'redirection' => 3,
			'blocking'    => true,
			'user-agent'  => 'WebinarIgnition/' . ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '0' ) . ' AR-Server',
			'body'        => $payload,
		);

		$response = $wi_ar_allow_private
			? wp_remote_post( (string) $webinar->ar_url, $wi_ar_post_args )
			: wp_safe_remote_post( (string) $webinar->ar_url, $wi_ar_post_args );

		$failed = false;
		if ( is_wp_error( $response ) ) {
			$failed = true;
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			if ( $status < 200 || $status >= 400 ) {
				$failed = true;
			}
		}

		if ( $failed ) {
			$fails = isset( $webinar->ar_server_consecutive_fails ) ? (int) $webinar->ar_server_consecutive_fails : 0;
			$fails++;
			$webinar->ar_server_consecutive_fails = $fails;

			if ( $fails >= 5 ) {
				// Auto-fallback to iframe-mode for this webinar.
				$webinar->lead_transfer_mode    = 'iframe';
				$webinar->ar_fallback_activated = 1;
				$webinar->ar_fallback_at        = time();
				$webinar->ar_server_consecutive_fails = 0;
				update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );
				return;
			}

			update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );

			// Reschedule with exponential backoff (1m, 5m, 15m, 30m, 60m).
			$delays = array( 60, 300, 900, 1800, 3600 );
			$delay  = isset( $delays[ $fails - 1 ] ) ? $delays[ $fails - 1 ] : 3600;
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + $delay, 'wi_ar_server_post', array( $lead_id, $webinar_id, $lead_core ), 'wi-lead-async' );
			}
			return;
		}

		// Success — reset failure counter, mark lead delivered.
		if ( ! empty( $webinar->ar_server_consecutive_fails ) ) {
			$webinar->ar_server_consecutive_fails = 0;
			update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );
		}
		// Mark in lead table if column exists (best-effort, no schema change required).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$leads_table,
			array( 'ar_delivered' => 1 ),
			array( 'id' => $lead_id ),
			array( '%d' ),
			array( '%d' )
		);
	}
}
add_action( 'wi_ar_server_post', 'wi_lead_async_run_ar_post', 10, 3 );
