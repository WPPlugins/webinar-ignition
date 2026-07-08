<?php
/**
 * WI Evergreen Notification Dispatch — AS/WP-Cron chunked wave sender.
 *
 * Queues and processes evergreen notification waves in 200-lead chunks.
 * Works with Action Scheduler when available; falls back to WP-Cron.
 *
 * Hooks registered here:
 *  wi_notif_eg_dispatch_chunk  — process one chunk of an EG wave
 *  wi_notif_eg_smtp_probe      — run SMTP preflight probe
 *
 * @package WebinarIgnition
 * @since   4.12.70
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** AS group for EG notification jobs. */
if ( ! defined( 'WI_NOTIF_EG_GROUP' ) ) {
	define( 'WI_NOTIF_EG_GROUP', 'webinar-ignition-notif' );
}

// ─── Wave Scheduling ─────────────────────────────────────────────────────────

/**
 * Schedule a single EG dispatch chunk via AS or WP-Cron.
 *
 * @param string $hook  WordPress action hook.
 * @param array  $args  Action arguments.
 * @param int    $when  Unix timestamp (when to run).
 */
function wi_notif_eg_schedule( $hook, $args, $when ) {
	$when = max( time() + 2, (int) $when );

	if ( function_exists( 'as_schedule_single_action' ) ) {
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, WI_NOTIF_EG_GROUP ) ) {
			return;
		}
		as_schedule_single_action( $when, $hook, $args, WI_NOTIF_EG_GROUP );
		return;
	}

	// WP-Cron fallback.
	wp_schedule_single_event( $when, $hook, array( $args ) );
}

/**
 * Queue the first chunk of an EG notification wave for a slot.
 *
 * Call this instead of processing immediately when lead count > threshold.
 *
 * @param int $app_id   Campaign ID.
 * @param int $slot_num Slot number 1-5.
 * @return bool False when already queued or lock not acquired.
 */
function wi_notif_eg_start_wave( $app_id, $slot_num ) {
	$app_id   = absint( $app_id );
	$slot_num = absint( $slot_num );

	$lock_key = 'wi_notif_eg_wave_' . $app_id . '_' . $slot_num;
	if ( get_transient( $lock_key ) ) {
		return false;
	}
	set_transient( $lock_key, 1, 2 * HOUR_IN_SECONDS );

	wi_notif_eg_schedule(
		'wi_notif_eg_dispatch_chunk',
		array(
			'app_id'   => $app_id,
			'slot_num' => $slot_num,
			'last_id'  => 0,
		),
		time() + 5
	);

	return true;
}

/**
 * Return the number of leads due for a given slot right now.
 *
 * Uses the same WHERE conditions as schedule_email_auto.php so the result is
 * directly comparable to what the cron loop would process.
 *
 * @param int $app_id   Campaign ID.
 * @param int $slot_num Slot number 1-5.
 * @return int
 */
function wi_notif_eg_count_due_leads( $app_id, $slot_num ) {
	$app_id   = absint( $app_id );
	$slot_num = absint( $slot_num );

	if ( $app_id < 1 || $slot_num < 1 || $slot_num > 5 ) {
		return 0;
	}

	if ( function_exists( 'wi_notif_registry_slot' ) ) {
		$slot = wi_notif_registry_slot( $slot_num );
	} else {
		$slots = array(
			1 => array( 'eg_date_col' => 'date_1_day_before',    'eg_check_col' => 'date_1_day_before_check'    ),
			2 => array( 'eg_date_col' => 'date_1_hour_before',   'eg_check_col' => 'date_1_hour_before_check'   ),
			3 => array( 'eg_date_col' => 'date_picked_and_live', 'eg_check_col' => 'date_picked_and_live_check' ),
			4 => array( 'eg_date_col' => 'date_after_live',      'eg_check_col' => 'date_after_live_check'      ),
			5 => array( 'eg_date_col' => 'date_1_day_after',     'eg_check_col' => 'date_1_day_after_check'     ),
		);
		$slot = $slots[ $slot_num ] ?? null;
	}

	if ( ! $slot ) {
		return 0;
	}

	global $wpdb;
	$table     = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$date_col  = $slot['eg_date_col'];
	$check_col = $slot['eg_check_col'];
	$early_s   = ( 3 === $slot_num ) ? 300 : 0;
	$cutoff    = gmdate( 'Y-m-d H:i', time() + $early_s );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$count = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			WHERE app_id       = %s
			  AND {$check_col} = ''
			  AND {$date_col}  <= %s
			  AND {$date_col}  != ''
			  AND lead_status NOT IN ('complete','attending','watched')",
			$app_id,
			$cutoff
		)
	);

	return $count;
}

/**
 * Whether the lead count for a slot justifies queuing a Wave instead of inline send.
 *
 * Default threshold: 200 leads. Override via filter wi_eg_bulk_mail_stagger_threshold.
 * Mirrors the live-webinar threshold at filter wi_live_bulk_mail_stagger_threshold (default 80).
 *
 * @param int $app_id   Campaign ID.
 * @param int $slot_num Slot number 1-5.
 * @param int $count    Lead count from wi_notif_eg_count_due_leads() (pass-through to avoid double-query).
 * @return bool
 */
function wi_notif_eg_should_queue_wave( $app_id, $slot_num, $count ) {
	$threshold = (int) apply_filters( 'wi_eg_bulk_mail_stagger_threshold', 200, absint( $app_id ), absint( $slot_num ) );
	return ( (int) $count >= $threshold );
}

// ─── Chunk Processor ─────────────────────────────────────────────────────────

/**
 * Process one 200-lead chunk of an EG notification wave.
 *
 * Queues the next chunk if there are more leads to process.
 *
 * @param array<string,mixed>|int $args Action args (app_id, slot_num, last_id).
 */
function wi_notif_eg_dispatch_chunk_handler( $args ) {
	if ( ! is_array( $args ) ) {
		$args = array();
	}

	$app_id   = absint( $args['app_id']   ?? 0 );
	$slot_num = absint( $args['slot_num'] ?? 0 );
	$last_id  = absint( $args['last_id']  ?? 0 );

	if ( $app_id < 1 || $slot_num < 1 || $slot_num > 5 ) {
		return;
	}

	// Get slot definition from registry (fallback to hard-coded).
	if ( function_exists( 'wi_notif_registry_slot' ) ) {
		$slot = wi_notif_registry_slot( $slot_num );
	} else {
		$slots = array(
			1 => array( 'eg_date_col' => 'date_1_day_before',    'eg_check_col' => 'date_1_day_before_check'    ),
			2 => array( 'eg_date_col' => 'date_1_hour_before',   'eg_check_col' => 'date_1_hour_before_check'   ),
			3 => array( 'eg_date_col' => 'date_picked_and_live', 'eg_check_col' => 'date_picked_and_live_check' ),
			4 => array( 'eg_date_col' => 'date_after_live',      'eg_check_col' => 'date_after_live_check'      ),
			5 => array( 'eg_date_col' => 'date_1_day_after',     'eg_check_col' => 'date_1_day_after_check'     ),
		);
		$slot = $slots[ $slot_num ] ?? null;
	}

	if ( ! $slot ) {
		return;
	}

	global $wpdb;
	$table     = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$date_col  = $slot['eg_date_col'];
	$check_col = $slot['eg_check_col'];
	$early_s   = ( 3 === $slot_num ) ? 300 : 0;
	$cutoff    = gmdate( 'Y-m-d H:i', time() + $early_s );
	$tz_option = get_option( 'timezone_string', 'UTC' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$leads = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, name, email, phone, lead_status, lead_timezone, date_picked_and_live,
			        {$date_col}, {$check_col}
			FROM {$table}
			WHERE app_id       = %s
			  AND {$check_col} = ''
			  AND {$date_col}  <= %s
			  AND {$date_col}  != ''
			  AND lead_status NOT IN ('complete','attending','watched')
			  AND ID > %d
			ORDER BY ID ASC
			LIMIT 200",
			$app_id,
			$cutoff,
			$last_id
		),
		OBJECT
	);

	if ( empty( $leads ) ) {
		// Wave complete — release lock.
		delete_transient( 'wi_notif_eg_wave_' . $app_id . '_' . $slot_num );
		return;
	}

	$max_id = $last_id;
	foreach ( $leads as $lead ) {
		$max_id = max( $max_id, (int) $lead->ID );

		// Validate lead timezone.
		$tz_raw = empty( $lead->lead_timezone ) ? $tz_option : (string) $lead->lead_timezone;
		if ( function_exists( 'wi_notif_validate_lead_tz' ) ) {
			$tz_raw = wi_notif_validate_lead_tz( $tz_raw );
		}
		try {
			$dtz = new DateTimeZone( $tz_raw );
		} catch ( Exception $e ) {
			$dtz = new DateTimeZone( 'UTC' );
		}

		// Check slot is still due in lead TZ.
		$lead_now = ( new DateTimeImmutable( 'now', $dtz ) )->getTimestamp();
		$slot_val = $lead->{$date_col} ?? '';
		if ( '' === trim( $slot_val ) ) {
			continue;
		}
		$slot_ts = null;
		foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
			$dt = DateTimeImmutable::createFromFormat( $fmt, trim( $slot_val ), $dtz );
			if ( $dt instanceof DateTimeImmutable ) {
				$slot_ts = $dt->getTimestamp();
				break;
			}
		}
		if ( null === $slot_ts ) {
			continue;
		}
		$live_ts = null;
		$live_val = $lead->date_picked_and_live ?? '';
		if ( '' !== trim( (string) $live_val ) ) {
			foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $fmt ) {
				$dt_live = DateTimeImmutable::createFromFormat( $fmt, trim( (string) $live_val ), $dtz );
				if ( $dt_live instanceof DateTimeImmutable ) {
					$live_ts = $dt_live->getTimestamp();
					break;
				}
			}
		}
		if ( $lead_now < $slot_ts - $early_s ) {
			continue;
		}
		if ( in_array( (string) ( $lead->{$check_col} ?? '' ), array( 'sent', 'skipped' ), true ) ) {
			continue;
		}
		if ( ! get_option( 'webinarignition_lead_confirmed_' . $lead->ID ) ) {
			continue;
		}

		if ( function_exists( 'wi_lead_mail_async_eg_slot_is_pending' ) && wi_lead_mail_async_eg_slot_is_pending( $slot_num, (int) $lead->ID, (int) $app_id ) ) {
			continue;
		}

		if ( function_exists( 'wi_lead_mail_async_dispatch_eg_slot' ) ) {
			wi_lead_mail_async_dispatch_eg_slot( $slot_num, (int) $lead->ID, (int) $app_id );
		} elseif ( class_exists( 'WebinarIgnition_Logs' ) && function_exists( 'webinarignition_prettifyNotificationTitle' ) ) {
			WebinarIgnition_Logs::add(
				webinarignition_prettifyNotificationTitle( $slot_num ) . " ({$slot_val}) " .
				__( 'queued for', 'webinar-ignition' ) . " {$lead->name} ({$lead->email})",
				$app_id,
				WebinarIgnition_Logs::AUTO_EMAIL
			);
		}
	}

	// Queue next chunk.
	wi_notif_eg_schedule(
		'wi_notif_eg_dispatch_chunk',
		array(
			'app_id'   => $app_id,
			'slot_num' => $slot_num,
			'last_id'  => $max_id,
		),
		time() + wi_notif_eg_chunk_gap( $slot_num )
	);
}
add_action( 'wi_notif_eg_dispatch_chunk', 'wi_notif_eg_dispatch_chunk_handler' );

/**
 * Gap between chunks in seconds.
 *
 * Burst slots (slot 3 = live start) use a shorter gap.
 *
 * @param int $slot_num Slot number 1-5.
 * @return int
 */
function wi_notif_eg_chunk_gap( $slot_num ) {
	$burst = ( 3 === (int) $slot_num );
	$default = $burst ? 10 : 30;
	return (int) apply_filters( 'wi_notif_eg_chunk_gap', $default, (int) $slot_num );
}

// ─── SMTP Preflight ──────────────────────────────────────────────────────────

/**
 * Run a lightweight SMTP preflight probe (3 test mails to admin).
 *
 * Stores the result in a site-global option. Only fires when a wave is
 * upcoming AND the profile is stale (age > threshold based on proximity).
 *
 * @param int $app_id Campaign ID (used for context only).
 * @return array{status:string, ms_per_mail:int, provider:string, ts:int}
 */
function wi_notif_smtp_probe( $app_id = 0 ) {
	$profile = get_option( 'wi_notif_smtp_profile', array() );

	// Provider fingerprint: detect changes since last probe.
	$fingerprint = wi_notif_smtp_fingerprint();
	if ( ! empty( $profile['fingerprint'] ) && $profile['fingerprint'] !== $fingerprint ) {
		// SMTP config changed — invalidate.
		$profile = array();
	}

	$age_s = isset( $profile['ts'] ) ? ( time() - (int) $profile['ts'] ) : PHP_INT_MAX;

	// Determine if re-probe is needed based on age.
	$needs_probe = ( $age_s > 7 * DAY_IN_SECONDS );
	if ( $needs_probe ) {
		$result = wi_notif_smtp_run_probe( $app_id );
		$result['fingerprint'] = $fingerprint;
		update_option( 'wi_notif_smtp_profile', $result, false );
		return $result;
	}

	return $profile;
}

/**
 * Build a hash fingerprint of the active SMTP configuration.
 *
 * Detects: active plugins, SureMail/WPMS settings updated_at, PHPMailer host.
 *
 * @return string MD5 hash.
 */
function wi_notif_smtp_fingerprint() {
	$parts = array();

	// Active SMTP-relevant plugins.
	$smtp_plugins = array( 'suremail', 'wp-mail-smtp', 'fluent-smtp', 'sendgrid' );
	if ( function_exists( 'get_plugins' ) ) {
		foreach ( get_plugins() as $path => $plugin ) {
			foreach ( $smtp_plugins as $slug ) {
				if ( false !== stripos( $path, $slug ) ) {
					$parts[] = $path . '_' . $plugin['Version'];
				}
			}
		}
	}

	// SureMail config hash (if active).
	$suremail = get_option( 'suremails_connections', array() );
	if ( $suremail ) {
		$parts[] = 'suremail_' . md5( serialize( $suremail ) );
	}

	// WP Mail SMTP config.
	$wpms = get_option( 'wp_mail_smtp', array() );
	if ( $wpms ) {
		$parts[] = 'wpms_' . md5( serialize( $wpms ) );
	}

	return md5( implode( '|', $parts ) );
}

/**
 * Actually send 3 probe mails and measure avg time.
 *
 * @param int $app_id Campaign ID (for log context).
 * @return array{status:string, ms_per_mail:int, provider:string, ts:int}
 */
function wi_notif_smtp_run_probe( $app_id = 0 ) {
	$recipient = function_exists( 'wi_preflight_benchmark_recipient_email' )
		? wi_preflight_benchmark_recipient_email()
		: (string) get_option( 'admin_email', '' );
	$recipient = sanitize_email( $recipient );
	if ( '' === $recipient ) {
		return array( 'status' => 'error', 'ms_per_mail' => 0, 'provider' => 'unknown', 'ts' => time() );
	}

	$provider    = wi_notif_detect_smtp_provider();
	$times       = array();
	$probe_count = 3;

	for ( $i = 0; $i < $probe_count; $i++ ) {
		$t_start = microtime( true );
		$sent    = wp_mail(
			$recipient,
			'[WI Preflight] SMTP Speed Test ' . ( $i + 1 ) . '/' . $probe_count,
			'This is an automated SMTP speed probe from WebinarIgnition. Please ignore.',
			function_exists( 'wi_mail_default_headers' ) ? wi_mail_default_headers() : array( 'Content-Type: text/plain; charset=UTF-8' )
		);
		$t_end = microtime( true );
		if ( $sent ) {
			$times[] = (int) round( ( $t_end - $t_start ) * 1000 );
		}
		if ( $i < $probe_count - 1 ) {
			usleep( 200000 ); // 200ms between probes
		}
	}

	$avg_ms = ! empty( $times ) ? (int) round( array_sum( $times ) / count( $times ) ) : 0;
	$status = ( count( $times ) === $probe_count ) ? 'ok' : ( empty( $times ) ? 'error' : 'partial' );

	return array(
		'status'      => $status,
		'ms_per_mail' => $avg_ms,
		'provider'    => $provider,
		'ts'          => time(),
	);
}

/**
 * Detect the active SMTP provider by checking known plugins and settings.
 *
 * @return string Provider slug (suremail|ses|sendgrid|wpms|fluent|native).
 */
function wi_notif_detect_smtp_provider() {
	if ( defined( 'SUREMAIL_VERSION' ) || class_exists( 'SureMail\\Plugin' ) ) {
		return 'suremail';
	}
	$wpms = get_option( 'wp_mail_smtp', array() );
	if ( ! empty( $wpms['mail']['mailer'] ) ) {
		$mailer = (string) $wpms['mail']['mailer'];
		if ( 'amazonses' === $mailer ) {
			return 'ses';
		}
		if ( 'sendgrid' === $mailer ) {
			return 'sendgrid';
		}
		return 'wpms_' . $mailer;
	}
	$fluent = get_option( 'fluentmail-settings', array() );
	if ( ! empty( $fluent['connections'] ) ) {
		return 'fluent';
	}
	return 'native';
}

add_action( 'wi_notif_eg_smtp_probe', 'wi_notif_smtp_probe' );
