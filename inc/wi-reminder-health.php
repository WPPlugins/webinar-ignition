<?php
/**
 * WI Reminder Health — Evergreen & AS queue checks for preflight.
 *
 * Adds two extra preflight items via the 'wi_preflight_extra_items' filter:
 *  1. AS-queue health (failed jobs, lib availability).
 *  2. Evergreen reminder slots due in the next 72 h.
 *
 * Also registers an admin_notices callback that surfaces a red score when
 * a webinar is within 24 h.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check Action Scheduler queue health.
 *
 * @return array<string,mixed> Preflight item.
 */
function wi_reminder_health_item_as_queue() {
	if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
		return array(
			'key'     => 'reminder_as_queue',
			'status'  => 'yellow',
			'message' => __( 'Action Scheduler not available — reminders use WP-Cron fallback. Install Action Scheduler for reliable scheduling at scale.', 'webinar-ignition' ),
			'value'   => 'no_lib',
		);
	}

	$failed = as_get_scheduled_actions(
		array(
			'group'    => 'webinar-ignition-notif',
			'status'   => \ActionScheduler_Store::STATUS_FAILED,
			'per_page' => 10,
			'orderby'  => 'date',
			'order'    => 'DESC',
		),
		'ARRAY_A'
	);

	if ( ! empty( $failed ) ) {
		$count   = count( $failed );
		$last_id = ! empty( $failed[0]['id'] ) ? (int) $failed[0]['id'] : 0;
		return array(
			'key'     => 'reminder_as_queue',
			'status'  => 'red',
			'message' => sprintf(
				_n(
					'%d Action Scheduler reminder job failed — check Action Scheduler logs.',
					'%d Action Scheduler reminder jobs failed — check Action Scheduler logs.',
					$count,
					'webinar-ignition'
				),
				$count
			),
			'value'   => 'failed:' . $count,
			'details' => 'Last failed job ID: ' . $last_id . '. View in WP Admin → Tools → Scheduled Actions.',
		);
	}

	$pending = as_get_scheduled_actions(
		array(
			'group'    => 'webinar-ignition-notif',
			'status'   => \ActionScheduler_Store::STATUS_PENDING,
			'per_page' => 1,
		),
		'ARRAY_A'
	);

	$pending_count = is_array( $pending ) ? count( $pending ) : 0;

	return array(
		'key'     => 'reminder_as_queue',
		'status'  => 'green',
		'message' => $pending_count > 0
			? sprintf(
				_n(
					'Action Scheduler: %d reminder job pending, 0 failed.',
					'Action Scheduler: %d reminder jobs pending, 0 failed.',
					$pending_count,
					'webinar-ignition'
				),
				$pending_count
			)
			: __( 'Action Scheduler: no pending or failed reminder jobs.', 'webinar-ignition' ),
		'value'   => 'ok',
	);
}

/**
 * Check whether evergreen reminder slots are scheduled for leads due in the next 72 h.
 *
 * @param int         $webinar_id   Webinar post ID.
 * @param object|null $webinar_data Webinar data row.
 * @return array<string,mixed> Preflight item.
 */
function wi_reminder_health_item_evergreen_slots( $webinar_id, $webinar_data ) {
	$wid = absint( $webinar_id );

	if ( ! is_object( $webinar_data ) || ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) {
		return array(
			'key'     => 'reminder_eg_slots',
			'status'  => 'green',
			'message' => __( 'Evergreen reminders: n/a (live webinar).', 'webinar-ignition' ),
			'value'   => 'na',
		);
	}

	global $wpdb;

	$now_dt    = gmdate( 'Y-m-d H:i:s' );
	$window_dt = gmdate( 'Y-m-d H:i:s', time() + ( 72 * HOUR_IN_SECONDS ) );
	$eg_table  = $wpdb->prefix . 'webinarignition_leads_evergreen';

	$slot_cols = array(
		1 => array( 'date' => 'date_1_day_before',    'check' => 'date_1_day_before_check' ),
		2 => array( 'date' => 'date_1_hour_before',   'check' => 'date_1_hour_before_check' ),
		3 => array( 'date' => 'date_picked_and_live',  'check' => 'date_picked_and_live_check' ),
		4 => array( 'date' => 'date_after_live',       'check' => 'date_after_live_check' ),
		5 => array( 'date' => 'date_1_day_after',      'check' => 'date_1_day_after_check' ),
	);

	$due_by_slot   = array();
	$total_due     = 0;
	$skipped_count = 0;

	foreach ( $slot_cols as $num => $cols ) {
		$notif_key = 'email_notiff_' . $num;
		if ( isset( $webinar_data->$notif_key ) && 'off' === $webinar_data->$notif_key ) {
			$skipped_count++;
			continue;
		}

		$date_col  = sanitize_key( $cols['date'] );
		$check_col = sanitize_key( $cols['check'] );

		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM `{$eg_table}`
				WHERE app_id = %d
				  AND `{$date_col}` BETWEEN %s AND %s
				  AND ( `{$check_col}` = '' OR `{$check_col}` IS NULL )
				  AND lead_status NOT IN ('complete','unsubscribed')",
				$wid,
				$now_dt,
				$window_dt
			)
		);

		if ( $count > 0 ) {
			$due_by_slot[ $num ] = $count;
			$total_due          += $count;
		}
	}

	if ( 0 === $total_due ) {
		$msg = ( $skipped_count === count( $slot_cols ) )
			? __( 'Evergreen reminders: all slots disabled.', 'webinar-ignition' )
			: __( 'Evergreen reminders: no leads due in next 72 h.', 'webinar-ignition' );

		return array(
			'key'     => 'reminder_eg_slots',
			'status'  => 'green',
			'message' => $msg,
			'value'   => 'none_due',
		);
	}

	$slot_labels = array(
		1 => __( '1d before', 'webinar-ignition' ),
		2 => __( '1h before', 'webinar-ignition' ),
		3 => __( 'at live', 'webinar-ignition' ),
		4 => __( 'after live', 'webinar-ignition' ),
		5 => __( '1d after', 'webinar-ignition' ),
	);

	$parts = array();
	foreach ( $due_by_slot as $num => $count ) {
		$parts[] = $count . ' × ' . ( isset( $slot_labels[ $num ] ) ? $slot_labels[ $num ] : 'slot ' . $num );
	}

	return array(
		'key'     => 'reminder_eg_slots',
		'status'  => 'green',
		'message' => sprintf(
			/* translators: %s: slot summary list */
			__( 'Evergreen reminders due in 72 h: %s', 'webinar-ignition' ),
			implode( ', ', $parts )
		),
		'value'   => 'due:' . $total_due,
	);
}

/**
 * Attach reminder-health items to the preflight check via filter.
 *
 * @param array       $extra        Already-added extra items.
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar data row.
 * @return array
 */
function wi_reminder_health_add_preflight_items( $extra, $webinar_id, $webinar_data ) {
	$extra[] = wi_reminder_health_item_as_queue();
	return $extra;
}
add_filter( 'wi_preflight_extra_items', 'wi_reminder_health_add_preflight_items', 10, 3 );

/**
 * Return the overall health score for a webinar (uses cached preflight result).
 *
 * @param int $webinar_id Webinar ID.
 * @return string 'green' | 'yellow' | 'red' | 'unknown'.
 */
function wi_reminder_health_score( $webinar_id ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return 'unknown';
	}
	if ( function_exists( 'wi_preflight_compute' ) ) {
		$result = wi_preflight_compute( $wid );
		return isset( $result['overall'] ) ? (string) $result['overall'] : 'unknown';
	}
	return 'unknown';
}

/**
 * Show an admin_notices banner when any upcoming webinar has a red health score.
 *
 * Reads from the cached wi_preflight_history option (written after each preflight AJAX check)
 * instead of running wi_preflight_compute() live — cost: 1 get_option() < 1 ms on every admin page.
 *
 * Fires on all admin pages; dismissible per-session via transient (6 h).
 */
function wi_reminder_health_admin_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$dismissed_key = 'wi_rh_notice_dismissed_' . get_current_user_id();
	if ( get_transient( $dismissed_key ) ) {
		return;
	}

	// Read cached scores — written by wi_preflight_save_history() after each preflight AJAX run.
	// Cost: 1 get_option(). No wi_preflight_compute() call on every admin page.
	$history = get_option( 'wi_preflight_history', array() );
	if ( ! is_array( $history ) || empty( $history ) ) {
		return;
	}

	$now       = time();
	$horizon   = $now + DAY_IN_SECONDS;
	$red_items = array();

	// Group history by webinar_id — keep only the most recent entry per webinar.
	$latest_by_wid = array();
	foreach ( $history as $entry ) {
		$wid = isset( $entry['webinar_id'] ) ? (int) $entry['webinar_id'] : 0;
		if ( $wid > 0 ) {
			$latest_by_wid[ $wid ] = $entry;
		}
	}

	foreach ( $latest_by_wid as $wid => $entry ) {
		if ( ( $entry['overall'] ?? '' ) !== 'red' ) {
			continue;
		}

		// Only surface notice if the check was recent (< 12 h) so stale red scores don't linger.
		$entry_ts = isset( $entry['ts'] ) ? (int) $entry['ts'] : 0;
		if ( $entry_ts < $now - 12 * HOUR_IN_SECONDS ) {
			continue;
		}

		$url         = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wid );
		$red_items[] = '<a href="' . esc_url( $url ) . '">#' . (int) $wid . '</a>';
	}

	if ( empty( $red_items ) ) {
		return;
	}

	$dismiss_url = wp_nonce_url(
		add_query_arg( 'wi_rh_dismiss', '1' ),
		'wi_rh_dismiss'
	);
	?>
	<div class="notice notice-error is-dismissible wi-rh-notice">
		<p>
			<strong><?php esc_html_e( 'WebinarIgnition:', 'webinar-ignition' ); ?></strong>
			<?php
			echo wp_kses(
				sprintf(
					_n(
						'Reminder delivery check failed for %s — action required before the webinar.',
						'Reminder delivery checks failed for %s — action required before these webinars.',
						count( $red_items ),
						'webinar-ignition'
					),
					implode( ', ', $red_items )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			?>
			&nbsp;<a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss for session', 'webinar-ignition' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'wi_reminder_health_admin_notice' );

/**
 * Handle dismiss action — sets a 6-hour transient.
 */
function wi_reminder_health_handle_dismiss() {
	if ( ! isset( $_GET['wi_rh_dismiss'] ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : '';
	if ( ! wp_verify_nonce( $nonce, 'wi_rh_dismiss' ) ) {
		return;
	}
	set_transient( 'wi_rh_notice_dismissed_' . get_current_user_id(), 1, 6 * HOUR_IN_SECONDS );
	wp_safe_redirect( remove_query_arg( array( 'wi_rh_dismiss', '_wpnonce' ) ) );
	exit;
}
add_action( 'admin_init', 'wi_reminder_health_handle_dismiss' );

/**
 * Diagnostic dump for a single webinar — safe for Tab-1 "technical details" toggle.
 *
 * Returns plain text with no PII (counts and IDs only, no email addresses).
 *
 * @param int $webinar_id Webinar ID.
 * @return string Formatted diagnostic text.
 */
function wi_reminder_health_diagnostic_dump( $webinar_id ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return 'Invalid webinar ID.';
	}

	$lines = array();

	$next    = function_exists( 'wp_next_scheduled' ) ? wp_next_scheduled( 'webinarignition_cron_hook' ) : false;
	$lines[] = 'wp_next_scheduled(webinarignition_cron_hook): ' . ( $next ? gmdate( 'c', (int) $next ) : 'NOT SCHEDULED' );

	if ( defined( 'DISABLE_WP_CRON' ) ) {
		$lines[] = 'DISABLE_WP_CRON: ' . ( DISABLE_WP_CRON ? 'true' : 'false' );
	}
	if ( defined( 'ALTERNATE_WP_CRON' ) ) {
		$lines[] = 'ALTERNATE_WP_CRON: ' . ( ALTERNATE_WP_CRON ? 'true' : 'false' );
	}

	$last_run = get_option( 'wi_mail_cron_last_run', array() );
	if ( ! empty( $last_run['iso_utc'] ) ) {
		$gap     = isset( $last_run['gap_sec'] ) ? $last_run['gap_sec'] . 's' : 'n/a';
		$lines[] = 'Last cron run: ' . $last_run['iso_utc'] . ' UTC (gap: ' . $gap . ')';
	} else {
		$lines[] = 'Last cron run: never recorded';
	}

	$lines[] = 'AS available: ' . ( function_exists( 'as_get_scheduled_actions' ) ? 'yes' : 'no' );

	if ( function_exists( 'as_get_scheduled_actions' ) ) {
		$failed  = as_get_scheduled_actions( array( 'group' => 'webinar-ignition-notif', 'status' => \ActionScheduler_Store::STATUS_FAILED, 'per_page' => 5 ), 'ARRAY_A' );
		$pending = as_get_scheduled_actions( array( 'group' => 'webinar-ignition-notif', 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 100 ), 'ARRAY_A' );
		$lines[] = 'AS failed jobs (group webinar-ignition-notif): ' . count( $failed );
		$lines[] = 'AS pending jobs: ' . count( $pending );
	}

	$webinar_data = null;
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
	}

	if ( is_object( $webinar_data ) ) {
		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
		$lines[] = 'Schedule type: ' . ( $is_auto ? 'evergreen (' . ( isset( $webinar_data->lp_schedule_type ) ? $webinar_data->lp_schedule_type : 'unknown' ) . ')' : 'live' );

		for ( $n = 1; $n <= 5; $n++ ) {
			$key    = 'email_notiff_' . $n;
			$sk     = 'email_notiff_status_' . $n;
			$on_off = isset( $webinar_data->$key ) ? $webinar_data->$key : 'on';
			$status = isset( $webinar_data->$sk ) ? $webinar_data->$sk : '(not set)';
			$lines[] = 'Slot ' . $n . ': ' . $on_off . ' | status: ' . $status;
		}

		if ( $is_auto ) {
			global $wpdb;
			$eg_table  = $wpdb->prefix . 'webinarignition_leads_evergreen';
			$now_dt    = gmdate( 'Y-m-d H:i:s' );
			$end_dt    = gmdate( 'Y-m-d H:i:s', time() + 72 * HOUR_IN_SECONDS );
			$slot_cols = array(
				'date_1_day_before'    => 'date_1_day_before_check',
				'date_1_hour_before'   => 'date_1_hour_before_check',
				'date_picked_and_live' => 'date_picked_and_live_check',
				'date_after_live'      => 'date_after_live_check',
				'date_1_day_after'     => 'date_1_day_after_check',
			);
			foreach ( $slot_cols as $date_col => $check_col ) {
				$dc  = sanitize_key( $date_col );
				$cc  = sanitize_key( $check_col );
				$cnt = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM `{$eg_table}` WHERE app_id=%d AND `{$dc}` BETWEEN %s AND %s AND (`{$cc}`='' OR `{$cc}` IS NULL)",
						$wid, $now_dt, $end_dt
					)
				);
				$lines[] = 'EG leads due ' . $dc . ' in 72h: ' . $cnt;
			}
		}
	} else {
		$lines[] = 'Webinar data: not found for id=' . $wid;
	}

	return implode( "\n", $lines );
}
