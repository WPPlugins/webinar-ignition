<?php
/**
 * Mail-Tester.com Manager JSON API (send + poll score).
 *
 * @see https://mail-tester.com/manager/api-documentation.html
 * Inbox: {username}-{clientID}-{timestamp}@{inbox_domain} — username only, no API key.
 * Poll: https://www.mail-tester.com/{username}-{clientID}-{timestamp}?format=json
 * Filters: wi_mail_tester_client_id, wi_mail_tester_client_id_max_length, wi_mail_tester_inbox_domain
 * Poll rate: min 10s between JSON requests per slug; ~20-30 API calls/hour per Manager account.
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WI_MAIL_TESTER_USERNAME_OPTION = 'wi_mail_tester_username';
const WI_MAIL_TESTER_RESULT_PREFIX   = 'wi_mail_tester_result_';
const WI_MAIL_TESTER_PENDING_PREFIX  = 'wi_mt_pending_';

/**
 * Per-site scope: one spam score + limits per WordPress site (hostname).
 *
 * @return string
 */
function wi_mail_tester_scope_key() {
	$host = (string) wp_parse_url( get_site_url(), PHP_URL_HOST );
	$host = preg_replace( '/[^a-z0-9.\-]/', '', strtolower( $host ) );
	return '' !== $host ? $host : 'global';
}

/**
 * Stable per-site client ID for Mail-Tester token (alphanumeric, no dots).
 * Long hostnames are shortened deterministically so tokens stay mail-safe.
 *
 * @return string Max 24 chars [a-z0-9] by default.
 */
function wi_mail_tester_client_id() {
	$host = strtolower( (string) wp_parse_url( get_site_url(), PHP_URL_HOST ) );
	$slug = preg_replace( '/[^a-z0-9]/', '', $host );
	if ( '' === $slug ) {
		$slug = 'global';
	}

	$max = max( 8, (int) apply_filters( 'wi_mail_tester_client_id_max_length', 24 ) );
	if ( strlen( $slug ) > $max ) {
		$hash_len = min( 8, max( 4, $max - 8 ) );
		$slug     = substr( $slug, 0, $max - $hash_len ) . substr( md5( $host ), 0, $hash_len );
	}

	return (string) apply_filters( 'wi_mail_tester_client_id', $slug, $host );
}

/**
 * Effective From after wp_mail_from / wp_mail_from_name (SMTP plugins may override).
 *
 * @return array{email:string,name:string}
 */
function wi_mail_tester_resolve_effective_from() {
	if ( function_exists( 'wi_mail_resolve_effective_from' ) ) {
		$from = wi_mail_resolve_effective_from();
		return array(
			'email' => $from['email'],
			'name'  => $from['name'],
		);
	}
	$email = sanitize_email( apply_filters( 'wp_mail_from', get_option( 'admin_email' ) ) );
	$name  = sanitize_text_field( apply_filters( 'wp_mail_from_name', get_bloginfo( 'name' ) ) );
	if ( '' === $email ) {
		$email = sanitize_email( get_option( 'admin_email' ) );
	}
	return array(
		'email' => $email,
		'name'  => $name,
	);
}

/**
 * From identity stored in WI Email Templates settings.
 *
 * @return array{email:string,name:string,reply_to:string}
 */
function wi_mail_tester_wi_settings_from() {
	if ( function_exists( 'wi_mail_get_from_email' ) && function_exists( 'wi_mail_get_from_name' ) && function_exists( 'wi_mail_get_reply_to' ) ) {
		return array(
			'email'    => wi_mail_get_from_email(),
			'name'     => sanitize_text_field( wi_mail_get_from_name() ),
			'reply_to' => wi_mail_get_reply_to(),
		);
	}
	return array(
		'email'    => sanitize_email( (string) get_option( 'webinarignition_email_templates_from_email', get_option( 'admin_email' ) ) ),
		'name'     => sanitize_text_field( (string) get_option( 'webinarignition_email_templates_from_name', get_bloginfo( 'name' ) ) ),
		'reply_to' => sanitize_email( (string) get_option( 'webinarignition_email_templates_reply_to', '' ) ),
	);
}

/**
 * From name/email as built for participant emails (same as wi_mail_default_headers).
 *
 * @return array{email:string,name:string,reply_to:string}
 */
function wi_mail_tester_resolve_wi_headers_from() {
	$name  = '';
	$email = '';
	$reply = sanitize_email( (string) get_option( 'webinarignition_email_templates_reply_to', '' ) );

	if ( function_exists( 'wi_mail_default_headers' ) ) {
		$headers = wi_mail_default_headers();
		if ( is_array( $headers ) ) {
			foreach ( $headers as $header ) {
				$header = (string) $header;
				if ( 0 !== stripos( $header, 'From:' ) ) {
					continue;
				}
				$from_line = trim( substr( $header, 5 ) );
				if ( preg_match( '/^(.+?)\s*<([^>]+)>$/s', $from_line, $matches ) ) {
					$name  = sanitize_text_field( trim( $matches[1], " \t\"'" ) );
					$email = sanitize_email( $matches[2] );
				} else {
					$email = sanitize_email( $from_line );
				}
				break;
			}
		}
	}

	if ( '' === $email || '' === $name ) {
		$wi = wi_mail_tester_wi_settings_from();
		if ( '' === $email ) {
			$email = $wi['email'];
		}
		if ( '' === $name ) {
			$name = $wi['name'];
		}
		if ( '' === $reply ) {
			$reply = $wi['reply_to'];
		}
	}

	return array(
		'email'    => $email,
		'name'     => $name,
		'reply_to' => $reply,
	);
}

/**
 * Whether SureMail forces From name/email (reads connection settings when available).
 *
 * @return array{force_email:bool,force_name:bool}
 */
function wi_mail_tester_suremail_force_from_flags() {
	$flags = array(
		'force_email' => false,
		'force_name'  => false,
	);
	if ( ! function_exists( 'wi_mail_read_delivery_connection_identity_suremail' ) ) {
		return $flags;
	}
	$identity = wi_mail_read_delivery_connection_identity_suremail();
	if ( ! is_array( $identity ) ) {
		return $flags;
	}
	$flags['force_email'] = ! empty( $identity['forced_email'] );
	$flags['force_name']  = ! empty( $identity['forced_name'] );
	return $flags;
}


/** Bundled Manager username (base64). Fresh install works without wp-config. Override: WI_MAIL_TESTER_USERNAME */
if ( ! defined( 'WI_MAIL_TESTER_USERNAME_B64' ) ) {
	define( 'WI_MAIL_TESTER_USERNAME_B64', 'c2FsZXN3b25kZXI=' );
}

/**
 * Decode bundled Mail-Tester Manager username from plugin constant.
 *
 * @return string Sanitized username or empty.
 */
function wi_mail_tester_decode_bundled_username() {
	if ( ! defined( 'WI_MAIL_TESTER_USERNAME_B64' ) || '' === (string) WI_MAIL_TESTER_USERNAME_B64 ) {
		return '';
	}
	$decoded = base64_decode( (string) WI_MAIL_TESTER_USERNAME_B64, true );
	if ( ! is_string( $decoded ) || '' === trim( $decoded ) ) {
		return '';
	}
	return sanitize_key( trim( $decoded ) );
}

/**
 * Central Mail-Tester Manager username — not exposed in admin UI.
 *
 * @return string Sanitized username slug.
 */
function wi_mail_tester_get_username() {
	if ( defined( 'WI_MAIL_TESTER_USERNAME' ) && WI_MAIL_TESTER_USERNAME ) {
		return sanitize_key( (string) WI_MAIL_TESTER_USERNAME );
	}
	$username = wi_mail_tester_decode_bundled_username();
	return sanitize_key( (string) apply_filters( 'wi_mail_tester_username', $username ) );
}

/**
 * Per-webinar cooldown before another paid Mail-Tester run (seconds).
 *
 * @param int $webinar_id Campaign ID.
 * @return int
 */

/**
 * Fingerprint of sender email + delivery plugin (from name excluded).
 *
 * @return string
 */
function wi_mail_tester_smtp_signature() {
	$email = '';
	$reply = sanitize_email( (string) get_option( 'webinarignition_email_templates_reply_to', '' ) );
	if ( function_exists( 'wi_mail_resolve_effective_from' ) ) {
		$from  = wi_mail_resolve_effective_from();
		$email = isset( $from['email'] ) ? (string) $from['email'] : '';
	} else {
		$from  = wi_mail_tester_resolve_effective_from();
		$email = isset( $from['email'] ) ? (string) $from['email'] : '';
	}
	unset( $reply );
	return md5( strtolower( $email ) );
}

/**
 * Whether a stored spam score is stale due to sender email / reply / plugin change.
 *
 * @param array<string,mixed>|null $stored Stored Mail-Tester result.
 * @return bool
 */
function wi_mail_tester_stored_sender_stale( $stored ) {
	if ( ! is_array( $stored ) ) {
		return false;
	}
	$current_sig = wi_mail_tester_smtp_signature();
	if ( '' === $current_sig ) {
		return false;
	}
	if ( ! empty( $stored['smtp_signature_email'] ) ) {
		return (string) $stored['smtp_signature_email'] !== $current_sig;
	}
	$stored_sig = ! empty( $stored['smtp_signature'] ) ? (string) $stored['smtp_signature'] : '';
	if ( '' === $stored_sig ) {
		return false;
	}
	if ( $stored_sig === $current_sig ) {
		return false;
	}
	// Legacy scores hashed with from name — keep valid until from email changes (hook clears storage).
	return false;
}

function wi_mail_tester_burst_state( $webinar_id ) {
	$wid = absint( $webinar_id );
	$key = 'wi_mail_tester_burst_' . wi_mail_tester_scope_key();
	$state = get_option( $key, array() );
	if ( ! is_array( $state ) ) {
		$state = array();
	}
	$sig = wi_mail_tester_smtp_signature();
	if ( empty( $state['signature'] ) || $state['signature'] !== $sig ) {
		$state = array(
			'signature'   => $sig,
			'bad_streak'  => 0,
			'burst_used'  => 0,
			'burst_reset' => time(),
		);
		update_option( $key, $state, false );
	}
	return $state;
}

function wi_mail_tester_reset_burst_all() {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'wi_mail_tester_burst_%'" );
}

function wi_mail_tester_record_completed_test( $webinar_id, $score ) {
	$wid   = absint( $webinar_id );
	$key   = 'wi_mail_tester_burst_' . wi_mail_tester_scope_key();
	$state = wi_mail_tester_burst_state( $wid );
	$score = (float) $score;
	if ( $score < 8.0 ) {
		$state['bad_streak'] = isset( $state['bad_streak'] ) ? (int) $state['bad_streak'] + 1 : 1;
		$state['burst_used'] = isset( $state['burst_used'] ) ? (int) $state['burst_used'] + 1 : 1;
	} else {
		$state['bad_streak'] = 0;
		$state['burst_used'] = 0;
	}
	$state['last_score']    = $score;
	$state['last_measured'] = time();
	$state['signature']     = wi_mail_tester_smtp_signature();
	update_option( $key, $state, false );
}

/**
 * Score-independent daily test counter (shared/global). Resets at UTC midnight.
 *
 * @return string Option key for today.
 */
function wi_mail_tester_daycount_key() {
	return 'wi_mail_tester_daycount_' . wi_mail_tester_scope_key() . '_' . gmdate( 'Ymd' );
}

/**
 * Tests already run today (global).
 *
 * @return int
 */
function wi_mail_tester_daily_used() {
	return (int) get_option( wi_mail_tester_daycount_key(), 0 );
}

/**
 * Daily test cap (3/day shared). Filterable.
 *
 * @return int
 */
function wi_mail_tester_daily_limit() {
	return max( 1, (int) apply_filters( 'wi_mail_tester_daily_limit', 3 ) );
}

/**
 * Increment today's counter (called once per completed test).
 */
function wi_mail_tester_increment_daily_used() {
	$key = wi_mail_tester_daycount_key();
	update_option( $key, wi_mail_tester_daily_used() + 1, false );
}

function wi_mail_tester_attempts_remaining( $webinar_id ) {
	$wid    = absint( $webinar_id );
	$state  = wi_mail_tester_burst_state( $wid );
	$stored = get_option( WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key(), array() );
	$used = isset( $state['burst_used'] ) ? (int) $state['burst_used'] : 0;
	if ( current_user_can( 'manage_options' ) ) {
		return max( 0, 3 - $used );
	}
	$score = ( is_array( $stored ) && isset( $stored['score'] ) ) ? (float) $stored['score'] : 10.0;
	if ( $score >= 8.0 && ( ! isset( $state['bad_streak'] ) || (int) $state['bad_streak'] < 1 ) ) {
		return 0;
	}
	return max( 0, 3 - $used );
}

function wi_mail_tester_cooldown_seconds( $webinar_id ) {
	$wid = absint( $webinar_id );
	$stored = get_option( WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key(), array() );
	$score  = ( is_array( $stored ) && isset( $stored['score'] ) ) ? (float) $stored['score'] : null;
	$remaining = wi_mail_tester_attempts_remaining( $wid );
	// Admins iterating on fixes: short burst gap while attempts remain, regardless of score.
	if ( $remaining > 0 && ( current_user_can( 'manage_options' ) || ( null !== $score && $score < 8.0 ) ) ) {
		return max( 5 * MINUTE_IN_SECONDS, (int) apply_filters( 'wi_mail_tester_burst_cooldown_seconds', 15 * MINUTE_IN_SECONDS, $wid ) );
	}
	return max( HOUR_IN_SECONDS, (int) apply_filters( 'wi_mail_tester_cooldown_seconds', DAY_IN_SECONDS, $wid ) );
}

/**
 * @param int $webinar_id Campaign ID.
 * @return true|WP_Error
 */
function wi_mail_tester_check_rate_limit( $webinar_id ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return new WP_Error( 'wi_mt_invalid', __( 'Invalid webinar.', 'webinar-ignition' ) );
	}
	$stored = get_option( WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key(), array() );
	if ( is_array( $stored ) && ! empty( $stored['measured_at'] ) && ( ! isset( $stored['valid_score'] ) || false !== $stored['valid_score'] ) ) {
		$elapsed  = time() - (int) $stored['measured_at'];
		$cooldown = wi_mail_tester_cooldown_seconds( $wid );
		if ( $elapsed < $cooldown ) {
			$wait = $cooldown - $elapsed;
			$webinar_data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wid ) : null;
			return new WP_Error(
				'wi_mt_rate_limit',
				sprintf(
					/* translators: %s: human-readable wait time */
					__( 'Spam score was checked recently. Try again in %s.', 'webinar-ignition' ),
					WebinarignitionManager::webinarignition_human_time_diff( time(), time() + $wait, $webinar_data )
				)
			);
		}
	}
	if ( ! current_user_can( 'manage_options' ) && wi_mail_tester_daily_used() >= wi_mail_tester_daily_limit() ) {
		return new WP_Error(
			'wi_mt_daily_limit',
			sprintf(
				/* translators: %d: daily limit */
				__( 'Daily spam score limit reached (%d per day). Please try again tomorrow.', 'webinar-ignition' ),
				wi_mail_tester_daily_limit()
			)
		);
	}
	$pending = get_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );
	if ( is_array( $pending ) && ! empty( $pending['sent_at'] ) && ( time() - (int) $pending['sent_at'] ) < 10 * MINUTE_IN_SECONDS ) {
		return new WP_Error( 'wi_mt_in_progress', __( 'A spam score check is already running.', 'webinar-ignition' ) );
	}
	return true;
}

/**
 * Test token per Mail-Tester docs: username-whateveryouwant (no API key).
 *
 * @param string $username Manager username.
 * @param string $slug     Unique test slug (alphanumeric + hyphen).
 * @return string
 */
function wi_mail_tester_test_token( $username, $slug ) {
	$username = sanitize_key( (string) $username );
	$slug     = preg_replace( '/[^a-z0-9\-]/', '', strtolower( (string) $slug ) );
	$token    = $username . '-' . $slug;
	return (string) apply_filters( 'wi_mail_tester_test_token', $token, $username, $slug );
}

/**
 * @param string $username Manager username.
 * @param string $slug     Unique test slug (alphanumeric + hyphen).
 * @return string
 */
function wi_mail_tester_inbox_domain() {
	return (string) apply_filters( 'wi_mail_tester_inbox_domain', 'mail-tester.com' );
}

function wi_mail_tester_inbox_address( $username, $slug ) {
	return wi_mail_tester_test_token( $username, $slug ) . '@' . wi_mail_tester_inbox_domain();
}

/**
 * @param string $username Manager username.
 * @param string $slug     Test slug.
 * @return string
 */
function wi_mail_tester_result_url( $username, $slug ) {
	return 'https://www.mail-tester.com/' . wi_mail_tester_test_token( $username, $slug ) . '?format=json';
}

/**
 * Public Mail-Tester result page (HTML report).
 *
 * @param string $username Manager username.
 * @param string $slug     Test slug.
 * @return string
 */
function wi_mail_tester_result_view_url( $username, $slug ) {
	return 'https://www.mail-tester.com/' . wi_mail_tester_test_token( $username, $slug );
}

/**
 * @param array<string,mixed> $stored Stored result option.
 * @return string
 */
function wi_mail_tester_stored_view_url( $stored ) {
	if ( ! is_array( $stored ) ) {
		return '';
	}
	if ( ! empty( $stored['view_url'] ) ) {
		return esc_url_raw( (string) $stored['view_url'] );
	}
	if ( ! empty( $stored['slug'] ) ) {
		return wi_mail_tester_result_view_url( wi_mail_tester_get_username(), (string) $stored['slug'] );
	}
	return '';
}

/**
 * @param int $webinar_id Campaign ID.
 * @return string Unique slug for one test run.
 */
function wi_mail_tester_generate_slug( $webinar_id ) {
	return wi_mail_tester_client_id() . '-' . (string) time();
}

/**
 * @param int $webinar_id Campaign ID.
 * @return array<string,mixed>|null
 */
function wi_mail_tester_get_stored_result( $webinar_id ) {
	$raw = get_option( WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key(), array() );
	if ( ! is_array( $raw ) || empty( $raw ) ) {
		$raw = get_option( WI_MAIL_TESTER_RESULT_PREFIX . 'global', array() );
	}
	if ( ! is_array( $raw ) || empty( $raw ) ) {
		$raw = get_option( WI_MAIL_TESTER_RESULT_PREFIX . absint( $webinar_id ), array() );
	}
	return wi_mail_tester_normalize_stored_result( is_array( $raw ) ? $raw : null );
}

/**
 * @param int                  $webinar_id Campaign ID.
 * @param array<string,mixed>  $result     Result payload.
 */
function wi_mail_tester_store_result( $webinar_id, $result ) {
	$key      = WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key();
	$existing = get_option( $key, array() );
	if ( is_array( $existing ) && array_key_exists( 'score', $existing ) && ! array_key_exists( 'score', $result ) ) {
		$result['score']      = (float) $existing['score'];
		$result['row_status'] = ! empty( $existing['row_status'] ) ? $existing['row_status'] : ( function_exists( 'wi_mail_tester_score_status' ) ? wi_mail_tester_score_status( (float) $existing['score'] ) : 'green' );
		if ( empty( $result['view_url'] ) && ! empty( $existing['view_url'] ) ) {
			$result['view_url'] = $existing['view_url'];
		}
	}
	if ( function_exists( 'wi_mail_tester_smtp_signature' ) ) {
		$result['smtp_signature']       = wi_mail_tester_smtp_signature();
		$result['smtp_signature_email'] = wi_mail_tester_smtp_signature();
	}
	$result['stored_at'] = time();
	update_option( $key, $result, false );
}

/**
 * Map Mail-Tester score (0–10) to preflight row status.
 *
 * @param float $score Score out of 10.
 * @return string green|yellow|red
 */
function wi_mail_tester_score_status( $score ) {
	$score = (float) $score;
	if ( $score >= 8.0 ) {
		return 'green';
	}
	if ( $score >= 5.0 ) {
		return 'yellow';
	}
	return 'red';
}

/**
 * Extract final spam score (0–10) from Mail-Tester JSON (displayedMark, not raw mark).
 *
 * @param array<string,mixed> $data API payload.
 * @return float|null
 */
function wi_mail_tester_parse_score_from_api( $data ) {
	if ( ! is_array( $data ) ) {
		return null;
	}
	$from_display = null;
	foreach ( array( 'displayedMark', 'commentedMark' ) as $key ) {
		if ( empty( $data[ $key ] ) ) {
			continue;
		}
		$text = wp_strip_all_tags( (string) $data[ $key ] );
		if ( preg_match( '/(\d+(?:\.\d+)?)\s*\/\s*10/', $text, $m ) ) {
			$from_display = (float) $m[1];
			break;
		}
	}
	$from_comments = null;
	if ( ! empty( $data['comments'] ) && is_array( $data['comments'] ) ) {
		$sum = 0.0;
		$has = false;
		foreach ( $data['comments'] as $row ) {
			if ( is_array( $row ) && isset( $row['mark'] ) && is_numeric( $row['mark'] ) ) {
				$sum += (float) $row['mark'];
				$has = true;
			}
		}
		if ( $has ) {
			$from_comments = max( 0.0, min( 10.0, 10.0 + $sum ) );
		}
	}
	if ( null !== $from_display && null !== $from_comments && abs( $from_display - $from_comments ) > 1.0 ) {
		return $from_display;
	}
	if ( null !== $from_display ) {
		return $from_display;
	}
	if ( null !== $from_comments ) {
		return $from_comments;
	}
	if ( isset( $data['score'] ) && is_numeric( $data['score'] ) ) {
		$s = (float) $data['score'];
		if ( $s >= 0 && $s <= 10 ) {
			return $s;
		}
	}
	if ( isset( $data['mark'] ) && is_numeric( $data['mark'] ) ) {
		$s = (float) $data['mark'];
		if ( $s >= 0 && $s <= 10 ) {
			return $s;
		}
	}
	return null;
}

/**
 * Mail-Tester sometimes returns score 0 with an account/config message — not a real spam rating.
 *
 * @param float              $score   Parsed score.
 * @param string             $comment API title/comment.
 * @param array<string,mixed> $data   Raw API payload.
 * @return bool
 */
function wi_mail_tester_response_is_non_score( $score, $comment, $data = array() ) {
	$comment_l = strtolower( (string) $comment );
	$needles   = array(
		'private key',
		'configured your account',
		'no mail',
		'not found',
		'did not receive',
		'please make sure',
	);
	foreach ( $needles as $needle ) {
		if ( '' !== $comment_l && false !== strpos( $comment_l, $needle ) ) {
			return true;
		}
	}
	if ( is_array( $data ) && isset( $data['status'] ) && false === $data['status'] ) {
		return true;
	}
	if ( 0.0 === (float) $score && '' !== $comment_l && ! preg_match( '/good|almost perfect|well done|not bad/i', $comment_l ) ) {
		return true;
	}
	return false;
}

/**
 * @param array<string,mixed>|null $stored Stored option payload.
 * @return array<string,mixed>|null
 */

/**
 * Last spam score to show in preflight until a new valid test replaces it.
 *
 * @param array<string,mixed>|null $stored Stored option payload.
 * @return float|null
 */
function wi_mail_tester_stored_display_score( $stored ) {
	if ( ! is_array( $stored ) || ! array_key_exists( 'score', $stored ) ) {
		return null;
	}
	return (float) $stored['score'];
}

function wi_mail_tester_normalize_stored_result( $stored ) {
	if ( ! is_array( $stored ) ) {
		return null;
	}
	if ( isset( $stored['valid_score'] ) && false === $stored['valid_score'] ) {
		return $stored;
	}
	if ( ! array_key_exists( 'score', $stored ) ) {
		return $stored;
	}
	$comment = isset( $stored['comment'] ) ? (string) $stored['comment'] : '';
	if ( wi_mail_tester_response_is_non_score( (float) $stored['score'], $comment ) ) {
		$stored['valid_score'] = false;
		$stored['row_status']  = 'yellow';
	}
	return $stored;
}

/**
 * Which saved email of a campaign a sample build should render (#A1303).
 *
 * @param string $which confirmation|reminder_1..reminder_5.
 * @return array{heading:string,preview:string,body:string,subject:string}
 */
function wi_mail_tester_sample_email_fields( $which ) {
	$which = strtolower( trim( (string) $which ) );
	if ( 'confirmation' === $which || 'signup' === $which ) {
		return array(
			'heading' => 'email_signup_heading',
			'preview' => 'email_signup_preview',
			'body'    => 'email_signup_body',
			'subject' => 'email_signup_sbj',
		);
	}
	$slot = 1;
	if ( preg_match( '/([1-5])/', $which, $m ) ) {
		$slot = (int) $m[1];
	}
	return array(
		'heading' => 'email_notiff_' . $slot . '_heading',
		'preview' => 'email_notiff_' . $slot . '_preview',
		'body'    => 'email_notiff_body_' . $slot,
		'subject' => 'email_notiff_sbj_' . $slot,
	);
}

/**
 * Build HTML body/subject for spam test using webinar notification #1 (fallback signup).
 *
 * @param int    $webinar_id Campaign ID.
 * @param string $which      Which saved email to render (default reminder_1 — the spam-test sample).
 * @return array{subject:string,body:string,headers:string[]}|WP_Error
 */
function wi_mail_tester_build_webinar_sample_email( $webinar_id, $which = 'reminder_1' ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return new WP_Error( 'wi_mt_no_webinar', __( 'Invalid webinar.', 'webinar-ignition' ) );
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
	if ( ! is_object( $webinar_data ) ) {
		return new WP_Error( 'wi_mt_no_webinar', __( 'Webinar not found.', 'webinar-ignition' ) );
	}

	$f       = wi_mail_tester_sample_email_fields( $which );
	$subject = __( 'WebinarIgnition Spam Score Test', 'webinar-ignition' );
	$body    = '';

	if ( ! empty( $webinar_data->templates_version ) || ( ! empty( $webinar_data->use_new_email_signup_template ) && 'yes' === $webinar_data->use_new_email_signup_template ) ) {
		$webinar_data->emailheading  = property_exists( $webinar_data, $f['heading'] ) ? $webinar_data->{$f['heading']} : __( 'Webinar reminder', 'webinar-ignition' );
		$webinar_data->emailpreview  = property_exists( $webinar_data, $f['preview'] ) ? $webinar_data->{$f['preview']} : '';
		$webinar_data->bodyContent   = property_exists( $webinar_data, $f['body'] ) ? $webinar_data->{$f['body']} : $webinar_data->email_signup_body;
		$webinar_data->footerContent = '';
		if ( class_exists( 'WI_Emails' ) ) {
			$email = new WI_Emails();
			$body  = $email->webinarignition_build_email( $webinar_data );
		}
		$subject = property_exists( $webinar_data, $f['subject'] ) ? (string) $webinar_data->{$f['subject']} : $subject;
	} elseif ( class_exists( 'WebinarignitionEmailManager' ) ) {
		$body  = WebinarignitionEmailManager::webinarignition_get_email_head();
		$body .= property_exists( $webinar_data, $f['body'] ) ? $webinar_data->{$f['body']} : $webinar_data->email_signup_body;
		$body .= '</html>';
		$subject = property_exists( $webinar_data, $f['subject'] ) ? (string) $webinar_data->{$f['subject']} : $subject;
	}

	if ( '' === $body ) {
		$body = '<p>' . esc_html__( 'WebinarIgnition Mail-Tester sample message.', 'webinar-ignition' ) . '</p>';
	}

	$wi_mt_time_format = ! empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' );
	$wi_mt_date        = (string) webinarignition_get_localized_date( $webinar_data );
	$wi_mt_time        = (string) webinarignition_get_time_tz( $webinar_data->webinar_start_time, $wi_mt_time_format, $webinar_data->webinar_timezone, false, true );
	$wi_mt_date_plain  = trim( wp_strip_all_tags( $wi_mt_date . ' ' . $wi_mt_time ) );
	// Additive datetime tags (2026-09-15): mail tester preview renders the new tags too.
	$wi_mt_cal_base = method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) : '';
	$wi_mt_calendar = ( '' !== (string) $wi_mt_cal_base ) ? add_query_arg( array( 'googlecalendar' => '1', 'lid' => '' ), $wi_mt_cal_base ) : '';
	$wi_mt_ctx      = array(
		'date'     => $wi_mt_date,
		'time'     => $wi_mt_time,
		'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, null ) : '',
		'calendar' => $wi_mt_calendar,
	);
	$subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, 0, $subject, array( 'date_plain' => $wi_mt_date_plain, 'datetime_ctx' => $wi_mt_ctx ) );
	$body    = str_replace( '{FIRSTNAME}', 'Mail', $body );
	$body    = str_replace( '{LEAD_NAME}', 'Tester', $body );

	// #A2159 The sample has no lead, so only the subject was ever filled in: the body still
	// carried {WEBINARURL}, {DATE}, {TITLE} and the rest verbatim. Mail-Tester scored the raw
	// tag as a broken link ("Url not formatted properly", -0.5) and the host who sent himself
	// a test read an email no registrant would ever get.
	// The join link points at this campaign's room preview, so clicking it in the test lands
	// the signed-in host in the actual room instead of on a link that only works with a lead id.
	// {DATE} is filled in by each sending path, not by the body replacement below. The sample
	// shows the plain date line; the real mail adds the calendar buttons underneath it.
	$wi_mt_stand_in = array(
		'{DATE}'         => $wi_mt_date_plain,
		'{DATE_ONLY}'    => $wi_mt_ctx['date'],
		'{TIME}'         => $wi_mt_ctx['time'],
		'{TZ}'           => $wi_mt_ctx['tz'],
		'{CALENDAR}'     => $wi_mt_ctx['calendar'],
		'{NAME}'         => 'Mail Tester',
		'{FULLNAME}'     => 'Mail Tester',
		'{LASTNAME}'     => 'Tester',
		'{EMAIL}'        => 'tester@example.com',
	);
	$body = str_replace( array_keys( $wi_mt_stand_in ), array_values( $wi_mt_stand_in ), $body );

	$wi_mt_preview_url = function_exists( 'wi_webinar_admin_dashboard_preview_url' )
		? (string) wi_webinar_admin_dashboard_preview_url( $webinar_data )
		: '';
	if ( '' !== $wi_mt_preview_url ) {
		$body = str_replace( '{WEBINARURL}', esc_url( $wi_mt_preview_url ), $body );
		if ( function_exists( 'wi_email_replace_link_placeholders_in_body' ) ) {
			$body = wi_email_replace_link_placeholders_in_body( $body, $wi_mt_preview_url, true );
		}
	}
	if ( class_exists( 'WebinarignitionEmailManager' ) ) {
		$body = WebinarignitionEmailManager::webinarignition_replace_email_body_placeholders( $webinar_data, 0, $body );
	}

	$headers = function_exists( 'wi_mail_default_headers' )
		? wi_mail_default_headers()
		: array( 'Content-Type: text/html; charset=UTF-8' );
	if ( ! is_array( $headers ) ) {
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	}

	return array(
		'subject' => $subject,
		'body'    => $body,
		'headers' => $headers,
	);
}


/**
 * Whether a Mail-Tester poll is still within the pending window.
 *
 * @param array<string,mixed>|false $pending Pending transient payload.
 * @return bool
 */
function wi_mail_tester_poll_pending_active( $pending ) {
	if ( ! is_array( $pending ) || empty( $pending['sent_at'] ) ) {
		return false;
	}
	return ( time() - (int) $pending['sent_at'] ) < 10 * MINUTE_IN_SECONDS;
}

/**
 * Standard pending poll response for AJAX.
 *
 * @param string $message Optional status message.
 * @return array<string,mixed>
 */
function wi_mail_tester_poll_pending_response( $message = '' ) {
	if ( '' === $message ) {
		$message = __( 'Still processing…', 'webinar-ignition' );
	}
	return array(
		'status'  => 'pending',
		'message' => $message,
	);
}

/**
 * During an active pending test, treat transient HTTP/JSON errors as pending.
 *
 * @param array<string,mixed>|false $pending Pending transient payload.
 * @param array<string,mixed>|WP_Error $result Poll result or error.
 * @return array<string,mixed>|WP_Error
 */
function wi_mail_tester_transient_poll_error_as_pending( $pending, $result ) {
	if ( ! wi_mail_tester_poll_pending_active( $pending ) ) {
		return $result;
	}
	if ( is_wp_error( $result ) ) {
		$code = $result->get_error_code();
		if ( in_array( $code, array( 'wi_mt_http', 'wi_mt_json', 'http_request_failed' ), true ) ) {
			return wi_mail_tester_poll_pending_response( $result->get_error_message() );
		}
	}
	return $result;
}

/**
 * Persist last external Mail-Tester JSON poll time on the pending transient.
 *
 * @param array<string,mixed>|false $pending Pending transient payload.
 * @return void
 */
function wi_mail_tester_mark_poll_at( $pending ) {
	if ( ! is_array( $pending ) ) {
		return;
	}
	$pending['last_poll_at'] = time();
	set_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key(), $pending, 15 * MINUTE_IN_SECONDS );
}

/**
 * Persist pending transient for poll window.
 *
 * @param array<string,mixed> $pending Pending payload.
 */
function wi_mail_tester_pending_save( $pending ) {
	set_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key(), $pending, 15 * MINUTE_IN_SECONDS );
}

/**
 * Build stored + AJAX result array for a measured spam score.
 *
 * @param int    $wid          Webinar ID.
 * @param float  $score        Parsed score.
 * @param string $slug         Mail-Tester slug.
 * @param string $username     Mail-Tester username.
 * @param int    $tested_from  Webinar ID the test was started from.
 * @return array<string,mixed>
 */
function wi_mail_tester_build_complete_result( $wid, $score, $slug, $username, $tested_from, $comment = '' ) {
	$result = array(
		'status'              => 'complete',
		'valid_score'         => true,
		'score'               => $score,
		'max_score'           => 10,
		'row_status'          => wi_mail_tester_score_status( $score ),
		'measured_at'         => time(),
		'slug'                => $slug,
		'view_url'            => wi_mail_tester_result_view_url( $username, $slug ),
		'tested_from_webinar' => $tested_from,
	);
	if ( '' !== $comment ) {
		$result['comment'] = $comment;
	}
	return $result;
}

/**
 * AJAX poll response for complete (first valid score is final).
 *
 * @param array<string,mixed> $result Result payload.
 * @return array<string,mixed>
 */
function wi_mail_tester_complete_poll_response( $result ) {
	$out = $result;
	$out['stabilizing'] = false;
	$out['final']       = true;
	return $out;
}

/**
 * Store score, optionally keep pending for stabilization re-polls; finalize stats once.
 *
 * @param int                   $wid         Webinar ID.
 * @param float                 $score       Parsed score.
 * @param string                $slug        Mail-Tester slug.
 * @param string                $username    Mail-Tester username.
 * @param array<string,mixed>|false $pending Pending transient.
 * @return array<string,mixed>
 */
function wi_mail_tester_handle_complete_score( $wid, $score, $slug, $username, $pending, $comment = '' ) {
	$tested_from = ( is_array( $pending ) && ! empty( $pending['webinar_id'] ) ) ? absint( $pending['webinar_id'] ) : $wid;
	$result      = wi_mail_tester_build_complete_result( $wid, $score, $slug, $username, $tested_from, $comment );

	$stored = wi_mail_tester_get_stored_result( $wid );
	if ( is_array( $stored ) && isset( $stored['score'] ) && is_numeric( $stored['score'] ) ) {
		$stored_sig  = ! empty( $stored['smtp_signature'] ) ? $stored['smtp_signature'] : '';
		$current_sig = function_exists( 'wi_mail_tester_smtp_signature' ) ? wi_mail_tester_smtp_signature() : '';
		$same_sig    = ( '' !== $current_sig && $stored_sig === $current_sig );
		$prev        = (float) $stored['score'];
		if ( $same_sig && $score < $prev ) {
			$score  = $prev;
			$result = wi_mail_tester_build_complete_result( $wid, $score, $slug, $username, $tested_from, $comment );
		}
	}

	wi_mail_tester_store_result( $wid, $result );
	wi_mail_tester_record_completed_test( $wid, $score );
	wi_mail_tester_increment_daily_used();
	delete_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );

	$used = (int) get_option( 'wi_mail_tester_tests_used_count', 0 );
	update_option( 'wi_mail_tester_tests_used_count', $used + 1, false );

	return wi_mail_tester_complete_poll_response( $result );
}

/**
 * Send sample webinar mail to Mail-Tester inbox and store pending poll state.
 *
 * @param int $webinar_id Campaign ID.
 * @return array<string,mixed>|WP_Error
 */
function wi_mail_tester_start_test( $webinar_id ) {
	$username = wi_mail_tester_get_username();
	if ( '' === $username ) {
		return new WP_Error( 'wi_mt_no_username', __( 'Spam score service is temporarily unavailable.', 'webinar-ignition' ) );
	}

	$rate = wi_mail_tester_check_rate_limit( $webinar_id );
	if ( is_wp_error( $rate ) ) {
		return $rate;
	}

	if ( function_exists( 'wi_mail_health_resolve' ) ) {
		$health = wi_mail_health_resolve();
		if ( empty( $health['status'] ) || 'green' !== $health['status'] ) {
			return new WP_Error(
				'wi_mt_mail_not_ready',
				__( 'Please verify email sending first (green) before running a spam test. Otherwise the test email may never arrive.', 'webinar-ignition' )
			);
		}
	}

	$slug  = wi_mail_tester_generate_slug( $webinar_id );
	$to    = wi_mail_tester_inbox_address( $username, $slug );
	$built = wi_mail_tester_build_webinar_sample_email( $webinar_id );
	if ( is_wp_error( $built ) ) {
		return $built;
	}

	$sent = wp_mail( $to, $built['subject'], $built['body'], $built['headers'] );
	if ( ! $sent ) {
		return new WP_Error( 'wi_mt_send_failed', __( 'Could not send test email to Mail-Tester.', 'webinar-ignition' ) );
	}

	$pending = array(
		'username'   => $username,
		'slug'       => $slug,
		'sent_at'    => time(),
		'url'        => wi_mail_tester_result_url( $username, $slug ),
		'webinar_id' => absint( $webinar_id ),
	);
	set_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key(), $pending, 15 * MINUTE_IN_SECONDS );

	return array(
		'status'  => 'pending',
		'slug'    => $slug,
		'message' => __( 'Checking spam score…', 'webinar-ignition' ),
	);
}

/**
 * Poll Mail-Tester JSON API for a pending or completed test.
 *
 * @param int         $webinar_id Campaign ID.
 * @param string|null $slug       Optional slug (uses pending transient if empty).
 * @return array<string,mixed>|WP_Error
 */
function wi_mail_tester_poll_result( $webinar_id, $slug = null ) {
	$wid      = absint( $webinar_id );
	$pending  = get_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );
	$username = wi_mail_tester_get_username();

	if ( is_array( $pending ) && ! empty( $pending['username'] ) ) {
		$username = sanitize_key( (string) $pending['username'] );
	}
	$slug = (string) $slug;
	if ( '' === $slug && is_array( $pending ) && ! empty( $pending['slug'] ) ) {
		$slug = (string) $pending['slug'];
	}
	if ( '' === $username || '' === $slug ) {
		return new WP_Error( 'wi_mt_no_pending', __( 'No Mail-Tester test in progress.', 'webinar-ignition' ) );
	}

	$last_poll_at = ( is_array( $pending ) && ! empty( $pending['last_poll_at'] ) ) ? (int) $pending['last_poll_at'] : 0;
	$min_gap   = max( 1, (int) apply_filters( 'wi_mail_tester_min_poll_gap_seconds', 12 ) );
	if ( $last_poll_at > 0 && ( time() - $last_poll_at ) < $min_gap ) {
		return wi_mail_tester_poll_pending_response(
			__( 'Waiting before the next Mail-Tester check…', 'webinar-ignition' )
		);
	}

	$url      = wi_mail_tester_result_url( $username, $slug );
	$response = wp_remote_get(
		$url,
		array(
			'timeout' => 20,
			'headers' => array( 'Accept' => 'application/json' ),
		)
	);

	wi_mail_tester_mark_poll_at( $pending );
	$pending = get_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );

	if ( is_wp_error( $response ) ) {
		return wi_mail_tester_transient_poll_error_as_pending( $pending, $response );
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$body = wp_remote_retrieve_body( $response );
	if ( $code < 200 || $code >= 300 || '' === $body ) {
		$http_err = new WP_Error( 'wi_mt_http', __( 'Mail-Tester API request failed.', 'webinar-ignition' ), array( 'status' => $code ) );
		return wi_mail_tester_transient_poll_error_as_pending( $pending, $http_err );
	}

	$data = json_decode( $body, true );
	if ( ! is_array( $data ) ) {
		$json_err = new WP_Error( 'wi_mt_json', __( 'Invalid JSON from Mail-Tester.', 'webinar-ignition' ) );
		return wi_mail_tester_transient_poll_error_as_pending( $pending, $json_err );
	}

	if ( isset( $data['status'] ) && false === $data['status'] ) {
		$title = isset( $data['title'] ) ? wp_strip_all_tags( (string) $data['title'] ) : '';
		if ( '' === $title || preg_match( '/wait|process|not found|no mail/i', $title ) ) {
			return array(
				'status'  => 'pending',
				'message' => $title ? $title : __( 'Still processing…', 'webinar-ignition' ),
			);
		}
		return new WP_Error( 'wi_mt_failed', $title ? $title : __( 'Mail-Tester returned an error.', 'webinar-ignition' ) );
	}

	$score = wi_mail_tester_parse_score_from_api( $data );

	if ( null === $score ) {
		return array(
			'status'  => 'pending',
			'message' => __( 'Score not ready yet. Try again in a few seconds.', 'webinar-ignition' ),
		);
	}

	$comment = '';
	if ( ! empty( $data['title'] ) ) {
		$comment = wp_strip_all_tags( (string) $data['title'] );
	}

	if ( wi_mail_tester_response_is_non_score( $score, $comment, $data ) ) {
		$result = array(
			'status'      => 'unavailable',
			'valid_score' => false,
			'row_status'  => 'yellow',
			'measured_at' => time(),
		);
		wi_mail_tester_store_result( $wid, $result );
		delete_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );
		return array(
			'status'      => 'unavailable',
			'valid_score' => false,
			'row_status'  => 'yellow',
			'message'     => __( 'Spam score could not be measured. Please try again later.', 'webinar-ignition' ),
		);
	}

	return wi_mail_tester_handle_complete_score( $wid, $score, $slug, $username, $pending, $comment );
}

/**
 * Clear Mail-Tester score, pending state, and burst cooldown when from email or Reply-To changes.
 * Daily test counter (MT 3/day cap) is intentionally preserved.
 *
 * @param mixed $old_value Old option value.
 * @param mixed $new_value New option value.
 * @return void
 */
function wi_mail_tester_clear_stored_results() {
	delete_option( WI_MAIL_TESTER_RESULT_PREFIX . wi_mail_tester_scope_key() );
	delete_transient( WI_MAIL_TESTER_PENDING_PREFIX . wi_mail_tester_scope_key() );
	delete_option( 'wi_mail_tester_burst_' . wi_mail_tester_scope_key() );
	if ( function_exists( 'wi_mail_health_purge_preflight_cache' ) ) {
		wi_mail_health_purge_preflight_cache();
	}
}

add_action( 'wi_mail_effective_from_drift', 'wi_mail_tester_clear_stored_results' );

/**
 * AJAX: start Mail-Tester spam score test for a webinar.
 */
function wi_ajax_preflight_spam_score_start() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar_id' ), 400 );
	}

	$result = wi_mail_tester_start_test( $webinar_id );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_preflight_spam_score_start', 'wi_ajax_preflight_spam_score_start' );

/**
 * AJAX: poll Mail-Tester for spam score result.
 */
function wi_ajax_preflight_spam_score_poll() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
	$slug       = isset( $_POST['slug'] ) ? sanitize_key( wp_unslash( $_POST['slug'] ) ) : '';
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar_id' ), 400 );
	}

	$result = wi_mail_tester_poll_result( $webinar_id, $slug ? $slug : null );
	if ( is_wp_error( $result ) ) {
		wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
	}

	if ( is_array( $result ) ) {
		unset( $result['slug'] );
	}

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_preflight_spam_score_poll', 'wi_ajax_preflight_spam_score_poll' );

