<?php
/**
 * WI — AR connection-test AJAX endpoint (server-side latency probe).
 *
 * Used by the "Save & Test AR Integration" button to measure real-world latency
 * of a server-to-AR POST in parallel with the existing iframe-based browser test.
 * Returns latency, HTTP status, response classification, and a recommendation.
 *
 * Test payload uses the prefix "srv-" on the email local-part so admins can
 * distinguish server-mode test entries from iframe-mode test entries in their AR list.
 *
 * @package WebinarIgnition
 * @since   4.12.132
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_ar_get_esp_host_from_url' ) ) {

	/**
	 * Extract AR provider host from URL (site-level ESP memory key).
	 *
	 * @param string $url AR form action URL.
	 * @return string
	 */
	function wi_ar_get_esp_host_from_url( $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		return $host ? strtolower( (string) $host ) : '';
	}
}

if ( ! function_exists( 'wi_ar_get_esp_site_prefs' ) ) {

	/**
	 * Site-wide ESP host preferences (mode per provider host).
	 *
	 * @return array<string, array{mode:string, verified_at:int}>
	 */
	function wi_ar_get_esp_site_prefs() {
		$prefs = get_option( 'wi_ar_esp_site_prefs', array() );
		return is_array( $prefs ) ? $prefs : array();
	}
}

if ( ! function_exists( 'wi_ar_get_esp_site_pref' ) ) {

	/**
	 * Known mode preference for an AR URL host on this site.
	 *
	 * @param string $url AR form action URL.
	 * @return array|null
	 */
	function wi_ar_get_esp_site_pref( $url ) {
		$host = wi_ar_get_esp_host_from_url( $url );
		if ( '' === $host ) {
			return null;
		}
		$prefs = wi_ar_get_esp_site_prefs();
		return isset( $prefs[ $host ] ) && is_array( $prefs[ $host ] ) ? $prefs[ $host ] : null;
	}
}

if ( ! function_exists( 'wi_ar_set_esp_site_pref' ) ) {

	/**
	 * Remember verified lead-transfer mode for an AR provider host on this site.
	 *
	 * @param string $url  AR form action URL.
	 * @param string $mode server|iframe.
	 */
	function wi_ar_set_esp_site_pref( $url, $mode ) {
		$host = wi_ar_get_esp_host_from_url( $url );
		if ( '' === $host || ! in_array( $mode, array( 'server', 'iframe' ), true ) ) {
			return;
		}
		$prefs         = wi_ar_get_esp_site_prefs();
		$prefs[ $host ] = array(
			'mode'        => $mode,
			'verified_at' => time(),
		);
		update_option( 'wi_ar_esp_site_prefs', $prefs, false );
	}
}

if ( ! function_exists( 'wi_ar_extract_response_text_snippet' ) ) {

	/**
	 * Plain-text snippet from AR HTTP body for admin hints.
	 *
	 * @param string $body Raw response body.
	 * @param int    $max  Max chars.
	 * @return string
	 */
	function wi_ar_extract_response_text_snippet( $body, $max = 400 ) {
		$body = (string) $body;
		if ( preg_match_all( '/class=["\']feedback error["\'][^>]*>([\s\S]*?)<\/div>/i', $body, $errs ) ) {
			foreach ( $errs[1] as $err_html ) {
				$text = trim( wp_strip_all_tags( $err_html ) );
				if ( '' !== $text ) {
					return substr( $text, 0, $max );
				}
			}
		}
		$text = preg_replace( '/<script[^>]*>[\s\S]*?<\/script>/i', '', $body );
		$text = preg_replace( '/<style[^>]*>[\s\S]*?<\/style>/i', '', $text );
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $text ) ) );
		return substr( $text, 0, $max );
	}
}

if ( ! function_exists( 'wi_ar_get_response_location' ) ) {

	/**
	 * Read Location header from wp_remote_* headers.
	 *
	 * @param array|object $headers Response headers.
	 * @return string
	 */
	function wi_ar_get_response_location( $headers ) {
		if ( is_object( $headers ) && is_callable( array( $headers, 'offsetGet' ) ) ) {
			$loc = $headers->offsetGet( 'location' );
			if ( ! empty( $loc ) ) {
				return (string) $loc;
			}
		}
		if ( is_array( $headers ) ) {
			foreach ( $headers as $key => $value ) {
				if ( 'location' === strtolower( (string) $key ) ) {
					return (string) $value;
				}
			}
		}
		return '';
	}
}

if ( ! function_exists( 'wi_ar_classify_server_response' ) ) {

	/**
	 * Generic server POST response classifier (no provider hardcoding).
	 *
	 * @param int    $status HTTP status code.
	 * @param string $body   Response body.
	 * @param array  $headers Response headers.
	 * @return array{classify:string, recommend:string, reason:string}
	 */
	function wi_ar_classify_server_response( $status, $body, $headers = array(), $location = '' ) {
		$status = (int) $status;
		$body   = (string) $body;
		if ( '' === (string) $location ) {
			$location = wi_ar_get_response_location( $headers );
		}
		$location = (string) $location;

		if ( $status >= 300 && $status < 400 && '' !== $location ) {
			if ( preg_match( '/form-sorry|emailinvalid|invalid|error|failed|sorry\.htm/i', $location ) ) {
				return array(
					'classify'  => 'iframe_recommended',
					'recommend' => 'iframe',
					'reason'    => 'redirect_error',
				);
			}
			if ( preg_match( '/\/consents\/|double.?opt|confirm/i', $location ) ) {
				return array(
					'classify'  => 'iframe_recommended',
					'recommend' => 'iframe',
					'reason'    => 'redirect_consent',
				);
			}
			if ( preg_match( '/success|thank|subscribed|danke|confirmed/i', $location ) ) {
				return array(
					'classify'  => 'server_ok',
					'recommend' => 'server',
					'reason'    => 'redirect_success',
				);
			}
			return array(
				'classify'  => 'inconclusive',
				'recommend' => 'iframe',
				'reason'    => 'redirect_unknown',
			);
		}

		if ( 404 === $status && preg_match( '/page not found|not available right now/i', $body ) ) {
			return array(
				'classify'  => 'probe_failed',
				'recommend' => 'iframe',
				'reason'    => 'url_not_found',
			);
		}

		if ( preg_match( '/thank\s*you|subscribed|successfully|almost finished|confirm your/i', $body )
			&& ! preg_match( '/feedback error|errors below/i', $body ) ) {
			return array(
				'classify'  => 'server_ok',
				'recommend' => 'server',
				'reason'    => 'success_text',
			);
		}

		if ( preg_match( '/^\s*[\{\[]/', ltrim( $body ) )
			&& preg_match( '/"(status|state|success)"\s*:\s*("(success|subscribed|completed)"|true)/i', $body ) ) {
			return array(
				'classify'  => 'server_ok',
				'recommend' => 'server',
				'reason'    => 'json_success',
			);
		}

		if ( preg_match( '/sib-form-message-panel/i', $body )
			&& preg_match( '/konnte nicht gespeichert|could not be saved|error-message/i', $body ) ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'brevo_error_panel',
			);
		}

		if ( false !== stripos( $body, 'sib-form' ) && preg_match( '/<form[\s>]/i', $body ) && strlen( $body ) > 4000 ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'brevo_form_returned',
			);
		}

		if ( false !== stripos( $body, 'formkit-form' ) && preg_match( '/<form[\s>]/i', $body ) && strlen( $body ) > 2000 ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'convertkit_form_returned',
			);
		}

		if ( preg_match( '/af-form-wrapper|af-form/i', $body ) && preg_match( '/<form[\s>]/i', $body ) && strlen( $body ) > 3000 ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'aweber_form_returned',
			);
		}

		if ( false !== stripos( $body, 'recaptcha' ) || false !== stripos( $body, 'bmak' ) ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'anti_bot',
			);
		}

		if ( preg_match( '/class=["\']feedback error["\']/i', $body ) || false !== stripos( $body, 'errors below' ) ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'form_errors',
			);
		}

		if ( 200 === $status && strlen( $body ) > 8000 && preg_match( '/<form[\s>]/i', $body ) ) {
			return array(
				'classify'  => 'iframe_recommended',
				'recommend' => 'iframe',
				'reason'    => 'form_returned',
			);
		}

		if ( $status >= 200 && $status < 300 && strlen( $body ) < 500 && ! preg_match( '/<form[\s>]/i', $body ) ) {
			return array(
				'classify'  => 'server_ok',
				'recommend' => 'server',
				'reason'    => 'short_ok_body',
			);
		}

		return array(
			'classify'  => 'inconclusive',
			'recommend' => 'iframe',
			'reason'    => 'unknown',
		);
	}
}

if ( ! function_exists( 'wi_ar_connection_test_admin_message' ) ) {

	/**
	 * Human-readable message after server probe + classification.
	 *
	 * @param int    $status HTTP status.
	 * @param int    $latency_ms Latency.
	 * @param array  $classify Classification array.
	 * @return string
	 */
	function wi_ar_connection_test_admin_message( $status, $latency_ms, $classify ) {
		$reason = isset( $classify['reason'] ) ? (string) $classify['reason'] : '';
		$kind   = isset( $classify['classify'] ) ? (string) $classify['classify'] : 'inconclusive';

		if ( 'server_ok' === $kind ) {
			return sprintf(
				/* translators: 1: latency ms, 2: HTTP status */
				__( 'HTTP %2$d in %1$dms. Server POST looks OK. Did the test contact appear in your list? If yes, also run the iframe test as a fallback.', 'webinar-ignition' ),
				(int) $latency_ms,
				(int) $status
			);
		}
		if ( 'iframe_recommended' === $kind ) {
			$hint = __( 'Response looks like a form page, not a subscription.', 'webinar-ignition' );
			if ( 'redirect_error' === $reason ) {
				$hint = __( 'Provider redirected to an error page. Check field mapping or use iframe mode.', 'webinar-ignition' );
			} elseif ( 'redirect_consent' === $reason ) {
				$hint = __( 'Provider requires a browser consent step, iframe mode recommended.', 'webinar-ignition' );
			} elseif ( 'anti_bot' === $reason ) {
				$hint = __( 'Provider returned anti-bot checks (browser submit likely required).', 'webinar-ignition' );
			} elseif ( 'form_returned' === $reason ) {
				$hint = __( 'HTTP 200 but the signup form was returned. Iframe mode is usually required.', 'webinar-ignition' );
			} elseif ( 'form_errors' === $reason ) {
				$hint = __( 'Provider returned form errors. Confirm in your list or use iframe mode.', 'webinar-ignition' );
			}
			return sprintf(
				/* translators: 1: latency ms, 2: HTTP status, 3: hint */
				__( 'HTTP %2$d in %1$dms. %3$s Check your list, then confirm below.', 'webinar-ignition' ),
				(int) $latency_ms,
				(int) $status,
				$hint
			);
		}
		return sprintf(
			/* translators: 1: latency ms, 2: HTTP status */
			__( 'HTTP %2$d in %1$dms. Inconclusive. Did the test contact appear in your list?', 'webinar-ignition' ),
			(int) $latency_ms,
			(int) $status
		);
	}
}

if ( ! function_exists( 'wi_ajax_test_ar_connection' ) ) {

	/**
	 * AJAX: POST a synthetic lead to the configured AR-URL and report latency + status.
	 *
	 * Expected POST params:
	 *   - _wpnonce: nonce 'wi_test_ar_connection'
	 *   - webinar_id: int
	 *
	 * Returns JSON: { ok, http_status, latency_ms, recommend, classify, body_snippet, message, esp_host, site_pref }
	 */
	function wi_ajax_test_ar_connection() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'wi_test_ar_connection', '_wpnonce' );

		$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;

		$result = wi_ar_test_connection( $webinar_id );

		if ( ! empty( $result['__error'] ) ) {
			wp_send_json_error( array( 'message' => $result['__error'] ), $result['__status'] );
		}

		unset( $result['__error'], $result['__status'] );
		wp_send_json_success( $result );
	}

	/**
	 * POST a synthetic lead to the campaign's autoresponder URL and report HTTP status + latency.
	 *
	 * Shared by the wp-admin "Test connection" button (wi_ajax_test_ar_connection) and the capability
	 * kernel tool wi_test_autoresponder. Returns the full probe result; on a validation failure it
	 * carries the synthetic keys __error / __status so the AJAX wrapper turns them into a JSON error.
	 *
	 * @param int $webinar_id Campaign id.
	 * @return array<string,mixed>
	 */
	function wi_ar_test_connection( $webinar_id ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id <= 0 ) {
			return array( '__error' => 'invalid webinar_id', '__status' => 400 );
		}

		$webinar = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar ) || empty( $webinar->ar_url ) ) {
			return array( '__error' => 'no AR-URL configured', '__status' => 200 );
		}

		$ar_url   = (string) $webinar->ar_url;
		$esp_host = wi_ar_get_esp_host_from_url( $ar_url );
		$site_pref = wi_ar_get_esp_site_pref( $ar_url );

		$today_mmddyyyy = gmdate( 'mdY' );
		$email_local    = 'srv-0710-' . $today_mmddyyyy;
		$email_domain   = 'webinarignition.test';
		$site_host      = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( $site_host ) {
			$email_domain = (string) $site_host;
		}
		$lead_core = array(
			'name'  => 'WI Server Test',
			'email' => $email_local . '@' . $email_domain,
			'phone' => '',
		);
		if ( function_exists( 'wi_lead_async_build_ar_payload' ) ) {
			$payload = wi_lead_async_build_ar_payload( $lead_core, $webinar );
		} else {
			$payload = array(
				'first_name' => $lead_core['name'],
				'email'      => $lead_core['email'],
			);
		}
		$payload = apply_filters( 'wi_ar_connection_test_payload', $payload, $webinar );

		$start    = microtime( true );
		// #AS (2026-11-23): the test probe follows the same rule as the real send: no loopback,
		// no private target, unless the host opened the door with `wi_ar_url_allow_private`.
		$wi_ar_test_args = array(
			'timeout'     => 8,
			'redirection' => 0,
			'blocking'    => true,
			'user-agent'  => 'WebinarIgnition/' . ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '0' ) . ' AR-Probe',
			'body'        => $payload,
		);
		$wi_ar_test_private = (bool) apply_filters( 'wi_ar_url_allow_private', false, $ar_url );
		$response = $wi_ar_test_private
			? wp_remote_post( $ar_url, $wi_ar_test_args )
			: wp_safe_remote_post( $ar_url, $wi_ar_test_args );
		$latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$err_code = $response->get_error_code();
			$err_msg  = $response->get_error_message();
			$webinar->ar_test_last_run    = time();
			$webinar->ar_test_last_result = 'error: ' . $err_code;
			$webinar->server_test_ok      = 'fail';
			$webinar->server_test_message = 'error: ' . substr( (string) $err_msg, 0, 200 );
			update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );
			return array(
				'ok'           => false,
				'http_status'  => 0,
				'latency_ms'   => $latency_ms,
				'recommend'    => 'iframe',
				'classify'     => 'probe_failed',
				'class_reason' => $err_code,
				'body_snippet' => substr( (string) $err_msg, 0, 250 ),
				'esp_host'     => $esp_host,
				'site_pref'    => $site_pref,
				'needs_confirm'=> false,
				'message'      => __( 'Server probe failed, iframe mode recommended.', 'webinar-ignition' ),
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$body    = (string) wp_remote_retrieve_body( $response );
		$headers  = wp_remote_retrieve_headers( $response );
		$location = wp_remote_retrieve_header( $response, 'location' );

		$classify   = wi_ar_classify_server_response( $status, $body, $headers, $location );
		$recommend  = isset( $classify['recommend'] ) ? (string) $classify['recommend'] : 'iframe';
		$class_kind = isset( $classify['classify'] ) ? (string) $classify['classify'] : 'inconclusive';
		$text_snip  = wi_ar_extract_response_text_snippet( $body );
		$snippet    = '' !== $text_snip ? $text_snip : substr( $body, 0, 250 );
		$probe_ok   = ( $status >= 200 && $status < 500 );
		$message    = wi_ar_connection_test_admin_message( $status, $latency_ms, $classify );

		$webinar->ar_test_last_run    = time();
		$webinar->ar_test_last_result = 'status=' . $status . ' latency=' . $latency_ms . 'ms classify=' . $class_kind . ' recommend=' . $recommend;
		$webinar->server_test_ok      = $probe_ok ? 'pending' : 'fail';
		$webinar->server_test_message = sprintf( 'HTTP %d in %dms (%s)', $status, $latency_ms, $class_kind );

		update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );

		return array(
			'ok'            => $probe_ok,
			'http_status'   => $status,
			'latency_ms'    => $latency_ms,
			'recommend'     => $recommend,
			'classify'      => $class_kind,
			'class_reason'  => isset( $classify['reason'] ) ? (string) $classify['reason'] : '',
			'body_snippet'  => $snippet,
			'redirect_location' => $location ? substr( (string) $location, 0, 200 ) : '',
			'esp_host'      => $esp_host,
			'site_pref'     => $site_pref,
			'needs_confirm' => $probe_ok,
			'message'       => $message,
		);
	}
}
add_action( 'wp_ajax_wi_test_ar_connection', 'wi_ajax_test_ar_connection' );


if ( ! function_exists( 'wi_ajax_save_lead_transfer_mode' ) ) {

	/**
	 * AJAX: save lead_transfer_mode (and optionally clear the fallback flag) on the webinar object.
	 *
	 * Expected POST params:
	 *   - _wpnonce: nonce 'wi_save_lead_transfer_mode'
	 *   - webinar_id: int
	 *   - mode: 'server' | 'iframe'
	 *   - iframe_test_result: success|fail (optional)
	 *   - server_test_result: success|fail (optional)
	 */
	function wi_ajax_save_lead_transfer_mode() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( 'wi_save_lead_transfer_mode', '_wpnonce' );

		$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
		$mode_raw   = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$has_mode   = in_array( $mode_raw, array( 'server', 'iframe' ), true );
		$mode       = $has_mode ? $mode_raw : '';
		$iframe_result = isset( $_POST['iframe_test_result'] ) ? sanitize_key( wp_unslash( $_POST['iframe_test_result'] ) ) : '';
		$iframe_result = in_array( $iframe_result, array( 'success', 'fail' ), true ) ? $iframe_result : '';
		$server_result = isset( $_POST['server_test_result'] ) ? sanitize_key( wp_unslash( $_POST['server_test_result'] ) ) : '';
		$server_result = in_array( $server_result, array( 'success', 'fail' ), true ) ? $server_result : '';

		if ( $webinar_id <= 0 ) {
			wp_send_json_error( array( 'message' => 'invalid webinar_id' ), 400 );
		}

		$webinar = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar ) ) {
			wp_send_json_error( array( 'message' => 'webinar not found' ), 404 );
		}

		if ( '' !== $server_result ) {
			if ( 'success' === $server_result ) {
				$webinar->lead_transfer_mode = 'server';
				$webinar->ar_fallback_activated = 0;
				$webinar->server_test_ok = '1';
				$webinar->server_test_message = __( 'Confirmed by you: contact reached your list.', 'webinar-ignition' );
			} else {
				$webinar->lead_transfer_mode = 'iframe';
				$webinar->server_test_ok = 'fail';
				$webinar->server_test_message = __( 'Marked failed by you. Use iframe mode.', 'webinar-ignition' );
			}
			$webinar->server_test_confirmed_at = time();
			if ( ! empty( $webinar->ar_url ) ) {
				wi_ar_set_esp_site_pref( (string) $webinar->ar_url, (string) $webinar->lead_transfer_mode );
			}
		} elseif ( $has_mode ) {
			$webinar->lead_transfer_mode = $mode;
			if ( 'server' === $mode ) {
				$webinar->ar_fallback_activated = 0;
			}
		}

		if ( '' !== $iframe_result ) {
			$webinar->iframe_test_ok           = ( 'success' === $iframe_result ) ? '1' : 'fail';
			$webinar->iframe_test_confirmed_at = time();
			if ( ! empty( $webinar->ar_url ) && 'success' === $iframe_result ) {
				wi_ar_set_esp_site_pref( (string) $webinar->ar_url, 'iframe' );
				// B — The host confirmed the iframe test delivered to the list: stamp the
				// "Last send" so Tab 3 immediately shows the date/time a lead went out,
				// instead of "never" (the ?artest iframe probe bypasses wp_webinarignition_leads
				// so the webinarignition_lead_added stamp would never fire for it).
				if ( function_exists( 'wi_lead_async_stamp_last_send' ) ) {
					wi_lead_async_stamp_last_send( $webinar_id, 0, array() );
				}
			}
		}

		update_option( 'webinarignition_campaign_' . $webinar_id, $webinar );

		wp_send_json_success(
			array(
				'mode'          => $has_mode ? $mode : ( isset( $webinar->lead_transfer_mode ) ? (string) $webinar->lead_transfer_mode : '' ),
				'iframe_result' => $iframe_result,
				'server_result' => $server_result,
				'message'       => $has_mode
					? sprintf( 'Saved lead transfer mode: %s.', $mode )
					: ( '' !== $server_result
						? sprintf( 'Server test recorded: %s.', $server_result )
						: ( '' !== $iframe_result ? sprintf( 'Iframe test recorded: %s.', $iframe_result ) : 'No change.' ) ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_save_lead_transfer_mode', 'wi_ajax_save_lead_transfer_mode' );
