<?php
/**
 * WP-CLI: run/read the existing WebinarIgnition mail checks (quality + speed).
 *
 * This wraps the two test mails the admin already has in Preflight / the Setup
 * Checklist — the Mail-Tester quality (spam score) check in
 * inc/wi-mail-tester-api.php and the send-speed benchmark in
 * inc/wi-preflight-check.php — plus the always-on basic sendability health from
 * inc/wi-mail-health.php. No second mail path is created here; every action below
 * calls the same functions the admin UI buttons already call.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * wp wi mail-check status|run — operator-facing read/trigger for the mail checks.
 */
class WI_CLI_Mail_Check_Command {

	/**
	 * Show the stored mail sendability, spam score, and speed results (no new send).
	 *
	 * ## OPTIONS
	 *
	 * [--webinar_id=<id>]
	 * : Campaign id for the spam-score row. Defaults to the most recently created campaign.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=1 wi mail-check status
	 *     wp --user=1 wi mail-check status --webinar_id=233
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function status( $args, $assoc_args ) {
		$this->require_admin_context();
		$webinar_id = isset( $assoc_args['webinar_id'] ) ? absint( $assoc_args['webinar_id'] ) : $this->resolve_default_webinar_id();
		$this->print_report( $webinar_id );
	}

	/**
	 * Trigger whichever check is missing or stale, wait for the result, then report in plain language.
	 *
	 * ## OPTIONS
	 *
	 * [--webinar_id=<id>]
	 * : Campaign id used to build the sample quality-test email. Defaults to the most recently created campaign.
	 *
	 * [--type=<type>]
	 * : quality (spam score) | speed (send rate) | both. Default: both.
	 *
	 * [--max_age_hours=<hours>]
	 * : Treat an existing result younger than this as current and skip re-sending. Default: 24.
	 *
	 * [--wait_seconds=<seconds>]
	 * : Max time to poll for the quality (spam) test result before giving up. Default: 90.
	 *
	 * [--force]
	 * : Re-run and re-send even if a recent result already exists.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=1 wi mail-check run --webinar_id=233
	 *     wp --user=1 wi mail-check run --type=speed
	 *     wp --user=1 wi mail-check run --force
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 */
	public function run( $args, $assoc_args ) {
		$this->require_admin_context();

		$webinar_id   = isset( $assoc_args['webinar_id'] ) ? absint( $assoc_args['webinar_id'] ) : $this->resolve_default_webinar_id();
		$type         = isset( $assoc_args['type'] ) ? sanitize_key( $assoc_args['type'] ) : 'both';
		$max_age      = isset( $assoc_args['max_age_hours'] ) ? max( 0, (int) $assoc_args['max_age_hours'] ) : 24;
		$wait_seconds = isset( $assoc_args['wait_seconds'] ) ? max( 10, (int) $assoc_args['wait_seconds'] ) : 90;
		$force        = ! empty( $assoc_args['force'] );

		if ( in_array( $type, array( 'speed', 'both' ), true ) ) {
			$this->run_speed( $max_age, $force );
		}

		if ( in_array( $type, array( 'quality', 'both' ), true ) ) {
			if ( $webinar_id < 1 ) {
				\WP_CLI::warning( 'Quality test skipped — no campaign found. Pass --webinar_id=<id>.' );
			} else {
				$this->run_quality( $webinar_id, $max_age, $force, $wait_seconds );
			}
		}

		\WP_CLI::log( '' );
		$this->print_report( $webinar_id );
	}

	/**
	 * Mail checks read/send on behalf of the logged-in admin (recipient, capability gate).
	 * WP-CLI has no session by default — require --user=<administrator>.
	 */
	private function require_admin_context() {
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && $user->exists() && current_user_can( 'manage_options' ) ) {
			return;
		}
		\WP_CLI::error( 'Run as an administrator: wp --user=<admin-login-or-id> wi mail-check ... (mail checks are gated behind manage_options, same as the wp-admin buttons).' );
	}

	/**
	 * @return int Most recently created campaign id, or 0 when none exist.
	 */
	private function resolve_default_webinar_id() {
		global $wpdb;
		$id = $wpdb->get_var( "SELECT ID FROM {$wpdb->prefix}webinarignition ORDER BY ID DESC LIMIT 1" );
		return absint( $id );
	}

	/**
	 * Speed benchmark — same function the Preflight "Refresh" button calls.
	 *
	 * @param int  $max_age_hours Skip resend when the stored result is younger than this.
	 * @param bool $force         Resend regardless of age.
	 */
	private function run_speed( $max_age_hours, $force ) {
		if ( ! function_exists( 'wi_preflight_estimate_email_rate' ) ) {
			\WP_CLI::warning( 'Speed test unavailable on this build.' );
			return;
		}

		if ( ! $force && function_exists( 'wi_preflight_mail_benchmark_measured' ) && wi_preflight_mail_benchmark_measured() ) {
			$bench = get_option( 'wi_preflight_mail_benchmark', array() );
			$age_h = ( is_array( $bench ) && ! empty( $bench['measured_at'] ) ) ? ( time() - (int) $bench['measured_at'] ) / HOUR_IN_SECONDS : PHP_INT_MAX;
			if ( $age_h <= $max_age_hours ) {
				\WP_CLI::log( sprintf( 'Speed test: already have a result from %.1fh ago — skipping (use --force to resend).', $age_h ) );
				return;
			}
		}

		\WP_CLI::log( 'Speed test: sending one benchmark email…' );
		$rate = wi_preflight_estimate_email_rate( true );
		if ( $rate > 0 ) {
			\WP_CLI::success( sprintf( 'Speed test sent — %.1f emails/sec measured.', $rate ) );
		} else {
			\WP_CLI::warning( 'Speed test sent but sending failed (or was too fast to time) — see mail sendability below.' );
		}
	}

	/**
	 * Mail-Tester quality (spam score) test — same function the Preflight "Check spam score" button calls.
	 *
	 * @param int  $webinar_id    Campaign id for the sample email.
	 * @param int  $max_age_hours Skip resend when the stored result is younger than this.
	 * @param bool $force         Resend regardless of age.
	 * @param int  $wait_seconds  Max seconds to poll for a result.
	 */
	private function run_quality( $webinar_id, $max_age_hours, $force, $wait_seconds ) {
		if ( ! function_exists( 'wi_mail_tester_start_test' ) || ! function_exists( 'wi_mail_tester_poll_result' ) ) {
			\WP_CLI::warning( 'Quality (spam score) test unavailable on this build.' );
			return;
		}

		$stored = function_exists( 'wi_mail_tester_get_stored_result' ) ? wi_mail_tester_get_stored_result( $webinar_id ) : null;
		if ( ! $force && is_array( $stored ) && ! empty( $stored['measured_at'] ) && array_key_exists( 'score', $stored ) ) {
			$age_h = ( time() - (int) $stored['measured_at'] ) / HOUR_IN_SECONDS;
			if ( $age_h <= $max_age_hours ) {
				\WP_CLI::log( sprintf( 'Quality test: already have a score (%.1f/10) from %.1fh ago — skipping (use --force to resend).', (float) $stored['score'], $age_h ) );
				return;
			}
		}

		\WP_CLI::log( 'Quality test: sending sample email to Mail-Tester…' );
		$start = wi_mail_tester_start_test( $webinar_id );
		if ( is_wp_error( $start ) ) {
			\WP_CLI::warning( 'Quality test could not start: ' . $start->get_error_message() );
			return;
		}

		$deadline = time() + $wait_seconds;
		while ( time() < $deadline ) {
			sleep( 12 );
			$result = wi_mail_tester_poll_result( $webinar_id );
			if ( is_wp_error( $result ) ) {
				\WP_CLI::warning( 'Quality test poll failed: ' . $result->get_error_message() );
				return;
			}
			if ( ! is_array( $result ) || ! isset( $result['status'] ) ) {
				continue;
			}
			if ( 'complete' === $result['status'] ) {
				\WP_CLI::success( sprintf( 'Quality test complete — score %.1f/10.', (float) $result['score'] ) );
				return;
			}
			if ( 'unavailable' === $result['status'] ) {
				\WP_CLI::warning( 'Quality test finished without a usable score — try again later.' );
				return;
			}
		}
		\WP_CLI::warning( sprintf( 'Quality test still processing after %ds — run "wp wi mail-check status" again in a minute.', $wait_seconds ) );
	}

	/**
	 * Plain-language report: what a host would actually want to know, followed by the numbers.
	 *
	 * @param int $webinar_id Campaign id for the spam-score row.
	 */
	private function print_report( $webinar_id ) {
		\WP_CLI::log( '--- WebinarIgnition mail check ---' );

		if ( function_exists( 'wi_mail_health_resolve' ) ) {
			$health = wi_mail_health_resolve();
			$status = isset( $health['status'] ) ? (string) $health['status'] : 'unknown';
			$text   = isset( $health['text'] ) ? wp_strip_all_tags( (string) $health['text'] ) : '';
			\WP_CLI::log( sprintf( 'Sending (basic):  [%s] %s', strtoupper( $status ), $text ) );
		}

		if ( function_exists( 'wi_mail_tester_get_stored_result' ) ) {
			$stored = wi_mail_tester_get_stored_result( $webinar_id );
			if ( is_array( $stored ) && array_key_exists( 'score', $stored ) ) {
				$score = (float) $stored['score'];
				$age   = ! empty( $stored['measured_at'] ) ? ( time() - (int) $stored['measured_at'] ) / HOUR_IN_SECONDS : null;
				$verdict = $score >= 8.0 ? 'reliably lands in the inbox' : ( $score >= 5.0 ? 'has some deliverability risk' : 'is likely landing in spam' );
				\WP_CLI::log(
					sprintf(
						'Quality (spam):    Mail %s%s — spam score %.1f/10.',
						$verdict,
						null !== $age ? sprintf( ', last checked %.1fh ago', $age ) : '',
						$score
					)
				);
			} else {
				\WP_CLI::log( 'Quality (spam):    not checked yet — run "wp wi mail-check run --type=quality".' );
			}
		}

		if ( function_exists( 'wi_preflight_mail_benchmark_measured' ) ) {
			$bench = get_option( 'wi_preflight_mail_benchmark', array() );
			if ( is_array( $bench ) && ! empty( $bench['measured_at'] ) ) {
				$age  = ( time() - (int) $bench['measured_at'] ) / HOUR_IN_SECONDS;
				$rate = isset( $bench['rate'] ) ? (float) $bench['rate'] : 0.0;
				if ( $rate > 0 ) {
					\WP_CLI::log( sprintf( 'Speed:             %.1f emails/sec, measured %.1fh ago.', $rate, $age ) );
				} else {
					\WP_CLI::log( sprintf( 'Speed:             last attempt (%.1fh ago) failed to send.', $age ) );
				}
			} else {
				\WP_CLI::log( 'Speed:             not measured yet — run "wp wi mail-check run --type=speed".' );
			}
		}
	}
}

\WP_CLI::add_command( 'wi mail-check', 'WI_CLI_Mail_Check_Command' );
