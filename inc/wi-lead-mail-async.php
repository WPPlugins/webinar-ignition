<?php
/**
 * WI — Async registration mail defer (A237 P3).
 *
 * Defers signup + admin notification mail via Action Scheduler.
 * `webinarignition_lead_added` stays synchronous in callback.php for webhooks.
 *
 * @package WebinarIgnition
 * @since   4.12.172
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_lead_mail_async_should_defer' ) ) {

	/**
	 * Whether signup/admin mail should queue on Action Scheduler.
	 *
	 * @return bool
	 */
	function wi_lead_mail_async_should_defer() {
		if ( apply_filters( 'wi_disable_lead_mail_async', false ) ) {
			return false;
		}
		return function_exists( 'as_enqueue_async_action' );
	}
}

if ( ! function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {

	/**
	 * Load schedule_email_live_fn.php when AS runs outside reminder cron.
	 *
	 * @return bool
	 */
	function wi_lead_mail_ensure_send_stack_loaded() {
		if ( function_exists( 'webinarignition_cron_email' ) ) {
			return true;
		}
		if ( ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return false;
		}
		$path = WEBINARIGNITION_PATH . 'inc/schedule_email_live_fn.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
		return function_exists( 'webinarignition_cron_email' );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_signup' ) ) {

	/**
	 * Queue signup mail for the next AS tick.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 * @return bool True when queued.
	 */
	function wi_lead_mail_async_schedule_signup( $type, $lead_id, $webinar_id ) {
		if ( ! wi_lead_mail_async_should_defer() ) {
			return false;
		}
		$type = sanitize_key( (string) $type );
		if ( ! in_array( $type, array( 'live', 'evergreen' ), true ) ) {
			return false;
		}
		// #A1041 Draft mail pause: do not queue signup mail for non-allowlisted recipients.
		if ( function_exists( 'wi_campaign_mail_is_paused_for_lead' ) && wi_campaign_mail_is_paused_for_lead( (int) $webinar_id, (int) $lead_id, 'evergreen' === $type ) ) {
			return false;
		}
		as_enqueue_async_action(
			'wi_send_signup_mail',
			array( $type, (int) $lead_id, (int) $webinar_id ),
			'wi-lead-mail'
		);
		wi_lead_mail_async_run_queue_after_enqueue();
		return true;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_admin_notice' ) ) {

	/**
	 * Queue admin registration notice mail.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 * @return bool True when queued.
	 */
	function wi_lead_mail_async_schedule_admin_notice( $type, $lead_id, $webinar_id ) {
		if ( ! wi_lead_mail_async_should_defer() ) {
			return false;
		}
		$type = sanitize_key( (string) $type );
		if ( ! in_array( $type, array( 'live', 'evergreen' ), true ) ) {
			return false;
		}
		as_enqueue_async_action(
			'wi_send_admin_registration_notice',
			array( $type, (int) $lead_id, (int) $webinar_id ),
			'wi-lead-mail'
		);
		wi_lead_mail_async_run_queue_after_enqueue();
		return true;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_eg_slot_queued_transient_key' ) ) {

	/**
	 * Transient key while an EG slot mail is queued on AS.
	 *
	 * @param int $lead_id  Lead ID.
	 * @param int $slot_num Slot 1-5.
	 * @return string
	 */
	function wi_lead_mail_async_eg_slot_queued_transient_key( $lead_id, $slot_num ) {
		return 'wi_eg_slot_queued_' . (int) $lead_id . '_' . (int) $slot_num;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_eg_slot_is_pending' ) ) {

	/**
	 * Whether an EG notification slot is queued on Action Scheduler.
	 *
	 * @param int $slot_num   Slot 1-5.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 * @return bool
	 */
	function wi_lead_mail_async_eg_slot_is_pending( $slot_num, $lead_id, $webinar_id ) {
		$slot_num   = (int) $slot_num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $slot_num < 1 || $slot_num > 5 || $lead_id < 1 || $webinar_id < 1 ) {
			return false;
		}
		$args = array( $slot_num, $lead_id, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_send_eg_notif_slot', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		return (bool) get_transient( wi_lead_mail_async_eg_slot_queued_transient_key( $lead_id, $slot_num ) );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_eg_slot' ) ) {

	/**
	 * Queue one evergreen notification slot on Action Scheduler (FIFO wi-lead-mail group).
	 *
	 * @param int $slot_num   Slot 1-5.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 * @return bool True when queued.
	 */
	function wi_lead_mail_async_schedule_eg_slot( $slot_num, $lead_id, $webinar_id ) {
		if ( ! wi_lead_mail_async_should_defer() ) {
			return false;
		}
		$slot_num   = (int) $slot_num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $slot_num < 1 || $slot_num > 5 || $lead_id < 1 || $webinar_id < 1 ) {
			return false;
		}
		// #A1041 Draft mail pause: do not queue evergreen slot mail for non-allowlisted recipients.
		if ( function_exists( 'wi_campaign_mail_is_paused_for_lead' ) && wi_campaign_mail_is_paused_for_lead( $webinar_id, $lead_id, true ) ) {
			return false;
		}
		$args = array( $slot_num, $lead_id, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_send_eg_notif_slot', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		as_enqueue_async_action(
			'wi_send_eg_notif_slot',
			$args,
			'wi-lead-mail'
		);
		set_transient( wi_lead_mail_async_eg_slot_queued_transient_key( $lead_id, $slot_num ), 1, 15 * MINUTE_IN_SECONDS );
		wi_lead_mail_async_run_queue_after_enqueue();
		return true;
	}
}


if ( ! function_exists( 'wi_lead_mail_async_dispatch_eg_slot' ) ) {

	/**
	 * Queue EG slot mail on AS, or send synchronously when AS unavailable.
	 *
	 * @param int $slot_num   Slot 1-5.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 * @return bool
	 */
	function wi_lead_mail_async_dispatch_eg_slot( $slot_num, $lead_id, $webinar_id ) {
		if ( function_exists( 'wi_lead_mail_async_schedule_eg_slot' ) && wi_lead_mail_async_schedule_eg_slot( $slot_num, $lead_id, $webinar_id ) ) {
			return true;
		}
		if ( function_exists( 'wi_mail_notif_send_eg_slot' ) ) {
			return (bool) wi_mail_notif_send_eg_slot( $slot_num, $lead_id, $webinar_id );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_live_notif_queued_transient_key' ) ) {

	/**
	 * Transient key while a live notification is queued on AS.
	 *
	 * @param int $lead_id Lead ID.
	 * @param int $num     Notification number.
	 * @return string
	 */
	function wi_lead_mail_async_live_notif_queued_transient_key( $lead_id, $num ) {
		return 'wi_live_notif_queued_' . (int) $lead_id . '_' . (int) $num;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_live_notif_is_pending' ) ) {

	/**
	 * Whether a live notification is queued on Action Scheduler.
	 *
	 * @param int $num        Notification number.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 * @return bool
	 */
	function wi_lead_mail_async_live_notif_is_pending( $num, $lead_id, $webinar_id ) {
		$num        = (int) $num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $num < 1 || $lead_id < 1 || $webinar_id < 1 ) {
			return false;
		}
		$args = array( $num, $lead_id, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_send_live_notif', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		return (bool) get_transient( wi_lead_mail_async_live_notif_queued_transient_key( $lead_id, $num ) );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_live_notif' ) ) {

	/**
	 * Queue one live notification mail on Action Scheduler.
	 *
	 * @param int $num        Notification number.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 * @return bool True when queued.
	 */
	function wi_lead_mail_async_schedule_live_notif( $num, $lead_id, $webinar_id ) {
		if ( ! wi_lead_mail_async_should_defer() ) {
			return false;
		}
		$num        = (int) $num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $num < 1 || $lead_id < 1 || $webinar_id < 1 ) {
			return false;
		}
		// #A1041 Draft mail pause: do not queue live notifications for non-allowlisted recipients.
		if ( function_exists( 'wi_campaign_mail_is_paused_for_lead' ) && wi_campaign_mail_is_paused_for_lead( $webinar_id, $lead_id, false ) ) {
			return false;
		}
		$args = array( $num, $lead_id, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_send_live_notif', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		as_enqueue_async_action(
			'wi_send_live_notif',
			$args,
			'wi-lead-mail'
		);
		set_transient( wi_lead_mail_async_live_notif_queued_transient_key( $lead_id, $num ), 1, 15 * MINUTE_IN_SECONDS );
		return true;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_live_notif_finalize_defer_key' ) ) {

	/**
	 * Transient key for finalize defer attempts (per campaign + slot).
	 *
	 * @param int $webinar_id Campaign ID.
	 * @param int $num        Notification number.
	 * @return string
	 */
	function wi_lead_mail_async_live_notif_finalize_defer_key( $webinar_id, $num ) {
		return 'wi_lnf_def_' . absint( $webinar_id ) . '_' . absint( $num );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_finalize_defer_get' ) ) {

	/**
	 * Read the finalize defer attempt count.
	 *
	 * Stored as an option, not a transient: with a persistent object cache a
	 * transient never reaches wp_options, so any cache flush reset this counter
	 * to 0. The caller only reaches the finalize block (which marks the slot
	 * done and releases the send claim) once the count passes its ceiling, so a
	 * reset counter meant the job rescheduled itself indefinitely and the slot
	 * was never finalized. Measured on staging: 29 -> wp_cache_flush() -> 0,
	 * with a plain option surviving the same flush as the control. Same reason
	 * as #A1441 above.
	 *
	 * The stored timestamp reproduces the old 20-minute TTL exactly, so a run
	 * that stalls for longer still starts over as before.
	 *
	 * @param string $defer_key Key from wi_lead_mail_async_live_notif_finalize_defer_key().
	 * @return int
	 */
	function wi_lead_mail_async_finalize_defer_get( $defer_key ) {
		if ( '' === $defer_key ) {
			return 0;
		}
		$row = get_option( $defer_key, false );
		if ( ! is_array( $row ) || ! isset( $row['n'], $row['t'] ) ) {
			// Pre-update runs may still hold the count in the old transient.
			return (int) get_transient( $defer_key );
		}
		if ( ( time() - (int) $row['t'] ) > 20 * MINUTE_IN_SECONDS ) {
			wi_lead_mail_async_finalize_defer_clear( $defer_key );
			return 0;
		}
		return (int) $row['n'];
	}
}

if ( ! function_exists( 'wi_lead_mail_async_finalize_defer_set' ) ) {

	/**
	 * Store the finalize defer attempt count.
	 *
	 * @param string $defer_key Key from wi_lead_mail_async_live_notif_finalize_defer_key().
	 * @param int    $attempt   New attempt count.
	 * @return void
	 */
	function wi_lead_mail_async_finalize_defer_set( $defer_key, $attempt ) {
		if ( '' === $defer_key ) {
			return;
		}
		$row = array(
			'n' => (int) $attempt,
			't' => time(),
		);
		if ( false === add_option( $defer_key, $row, '', 'no' ) ) {
			update_option( $defer_key, $row, false );
		}
		delete_transient( $defer_key );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_finalize_defer_clear' ) ) {

	/**
	 * Drop the finalize defer attempt count (both stores).
	 *
	 * @param string $defer_key Key from wi_lead_mail_async_live_notif_finalize_defer_key().
	 * @return void
	 */
	function wi_lead_mail_async_finalize_defer_clear( $defer_key ) {
		if ( '' === $defer_key ) {
			return;
		}
		delete_option( $defer_key );
		delete_transient( $defer_key );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_count_pending_live_notif' ) ) {

	/**
	 * Count pending/in-progress per-lead live notification AS jobs for one slot.
	 *
	 * @param int $webinar_id Campaign ID.
	 * @param int $num        Notification number.
	 * @return int
	 */
	function wi_lead_mail_async_count_pending_live_notif( $webinar_id, $num ) {
		global $wpdb;
		$webinar_id = (int) $webinar_id;
		$num        = (int) $num;
		if ( $webinar_id < 1 || $num < 1 ) {
			return 0;
		}
		$table = $wpdb->prefix . 'actionscheduler_actions';
		$args_prefix = '[' . $num . ',%';
		$args_suffix = ',' . $webinar_id . ']';
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE hook = 'wi_send_live_notif' AND status IN ('pending','in-progress') AND args LIKE %s AND args LIKE %s",
				$wpdb->esc_like( $args_prefix ) . '%',
				'%' . $wpdb->esc_like( $args_suffix )
			)
		);
	}
}

if ( ! function_exists( 'wi_lead_mail_async_reschedule_live_notif_finalize' ) ) {

	/**
	 * Defer slot finalization until per-lead sends finish.
	 *
	 * @param int $num        Notification number.
	 * @param int $webinar_id Campaign ID.
	 * @param int $delay_sec  Seconds until retry.
	 * @return bool
	 */
	function wi_lead_mail_async_reschedule_live_notif_finalize( $num, $webinar_id, $delay_sec = 15 ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return false;
		}
		$num        = (int) $num;
		$webinar_id = (int) $webinar_id;
		$delay_sec  = max( 5, (int) $delay_sec );
		if ( $num < 1 || $webinar_id < 1 ) {
			return false;
		}
		$args = array( $num, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_live_notif_finalize', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		as_schedule_single_action(
			time() + $delay_sec,
			'wi_live_notif_finalize',
			$args,
			'wi-lead-mail'
		);
		return true;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_live_notif_finalize' ) ) {

	/**
	 * Queue live notification slot finalization after per-lead AS jobs.
	 *
	 * @param int $num        Notification number.
	 * @param int $webinar_id Campaign ID.
	 * @return bool
	 */
	function wi_lead_mail_async_schedule_live_notif_finalize( $num, $webinar_id ) {
		if ( ! wi_lead_mail_async_should_defer() ) {
			return false;
		}
		$num        = (int) $num;
		$webinar_id = (int) $webinar_id;
		if ( $num < 1 || $webinar_id < 1 ) {
			return false;
		}
		$args = array( $num, $webinar_id );
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_live_notif_finalize', $args, 'wi-lead-mail' ) ) {
			return true;
		}
		$delay_sec = (int) apply_filters( 'wi_live_notif_finalize_delay_sec', 45, $webinar_id, $num );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action(
				time() + max( 15, $delay_sec ),
				'wi_live_notif_finalize',
				$args,
				'wi-lead-mail'
			);
			return true;
		}
		as_enqueue_async_action(
			'wi_live_notif_finalize',
			$args,
			'wi-lead-mail'
		);
		return true;
	}
}

if ( ! function_exists( 'webinarignition_queue_live_notif_as' ) ) {

	/**
	 * Cron trigger: enqueue all live notification mails on AS (FIFO wi-lead-mail).
	 *
	 * @param int    $app_id       Campaign ID.
	 * @param int    $num          Notification number.
	 * @param object $webinar_data Campaign data.
	 * @return bool
	 */
	function webinarignition_queue_live_notif_as( $app_id, $num, $webinar_data ) {
		$app_id = (int) $app_id;
		$num    = (int) $num;
		if ( $app_id < 1 || $num < 1 || ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( ! wi_lead_mail_async_should_defer() && function_exists( 'webinarignition_send_email' ) ) {
			return webinarignition_send_email( $app_id, $num, $webinar_data );
		}
		if ( function_exists( 'wi_mail_try_claim_live_notif' ) && ! wi_mail_try_claim_live_notif( $app_id, $num ) ) {
			return false;
		}
		if ( function_exists( 'wi_mail_wave_begin_live' ) && ( 1 === $num || 2 === $num ) ) {
			$wave_key = ( 1 === $num ) ? 'day_before' : 'hour_before';
			wi_mail_wave_begin_live( $app_id, $wave_key, $num );
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$table} WHERE app_id = %d ORDER BY ID ASC", $app_id ) );
		if ( empty( $ids ) ) {
			if ( function_exists( 'wi_mail_release_live_notif_claim' ) ) {
				wi_mail_release_live_notif_claim( $app_id, $num );
			}
			return false;
		}
		$queued = 0;
		$wi_queue_fp = function_exists( 'wi_mail_live_notif_fingerprint' ) ? wi_mail_live_notif_fingerprint( $webinar_data, $num ) : '';
		foreach ( $ids as $lead_id ) {
			if ( '' !== $wi_queue_fp && function_exists( 'wi_mail_lead_live_was_sent' ) && wi_mail_lead_live_was_sent( $app_id, (int) $lead_id, 'notif_' . $num, $wi_queue_fp ) ) {
				continue;
			}
			if ( function_exists( 'wi_lead_mail_async_schedule_live_notif' ) && wi_lead_mail_async_schedule_live_notif( $num, (int) $lead_id, $app_id ) ) {
				$queued++;
			}
		}
		if ( $queued > 0 && function_exists( 'wi_lead_mail_async_schedule_live_notif_finalize' ) ) {
			wi_lead_mail_async_schedule_live_notif_finalize( $num, $app_id );
		}
		if ( $queued > 0 ) {
			wi_lead_mail_async_run_queue_after_enqueue();
			return true;
		}
		if ( function_exists( 'wi_mail_release_live_notif_claim' ) ) {
			wi_mail_release_live_notif_claim( $app_id, $num );
		}
		return false;
	}
}

	if ( ! function_exists( 'wi_lead_mail_log_signup_lead_missing' ) ) {
		/**
		 * Record a confirmation mail that was dropped because the lead lookup came back empty.
		 *
		 * Without this the registration succeeds, no confirmation goes out and nothing says so.
		 * Mirrors the existing notice in wi_lead_mail_send_admin_registration_notice().
		 *
		 * @param int        $webinar_id Campaign ID.
		 * @param string|int $lead_ref   Lead ID or lead hash the lookup was given.
		 * @param string     $scope      live|eg — selects the matching log channel.
		 */
		function wi_lead_mail_log_signup_lead_missing( $webinar_id, $lead_ref, $scope ) {
			if ( ! class_exists( 'WebinarIgnition_Logs' ) ) {
				return;
			}
			$wi_log_const = ( 'eg' === $scope ) ? WebinarIgnition_Logs::AUTO_EMAIL : WebinarIgnition_Logs::LIVE_EMAIL;
			WebinarIgnition_Logs::add(
				sprintf(
					/* translators: %s: lead id or lead hash used for the lookup. */
					__( 'Confirmation email skipped: lead %s was not found for this campaign.', 'webinar-ignition' ),
					sanitize_text_field( (string) $lead_ref )
				),
				(int) $webinar_id,
				$wi_log_const
			);
		}
	}

	function wi_lead_mail_send_live_signup( $out, $webinar_id ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		$leadInfo = webinarignition_get_lead_info( $out, $webinar_data, false );
		if ( empty( $leadInfo ) ) {
			wi_lead_mail_log_signup_lead_missing( $webinar_id, $out, 'live' );
			return;
		}
		// #A1041 Draft mail pause: only deliver the confirmation to allowlisted recipients.
		if ( function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, isset( $leadInfo->email ) ? $leadInfo->email : '' ) ) {
			return;
		}
		if ( isset( $webinar_data->email_signup ) && 'off' === $webinar_data->email_signup ) {
			return;
		}
		$wi_reg_fp = function_exists( 'wi_mail_live_schedule_fingerprint' ) ? wi_mail_live_schedule_fingerprint( $webinar_data ) : '';
		if ( '' !== $wi_reg_fp && function_exists( 'wi_mail_lead_live_was_sent' ) && wi_mail_lead_live_was_sent( (int) $webinar_id, (int) $leadInfo->ID, 'registration', $wi_reg_fp ) ) {
			return;
		}
		// #B1-R2: short (5-min) window — the reuse branch re-arms the permanent mark above so a
		// later same-email re-registration re-fires; this window stops a rapid double-submit from
		// sending the confirmation twice in the gap between re-arm and re-mark.
		if ( function_exists( 'wi_mail_lead_live_short_is_blocked' ) && wi_mail_lead_live_short_is_blocked( (int) $webinar_id, (int) $leadInfo->ID, 'registration' ) ) {
			return;
		}
		$time_format = $webinar_data->time_format;
		$hash_ID = $leadInfo->hash_ID;
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$applang = $webinar_data->webinar_lang;
			switch_to_locale( $applang );
			WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
		}
		$is_lead_protected          = wi_is_lead_id_protected();
		if ( $is_lead_protected ) {
				$ics_lid = $hash_ID;
		} else {
				$ics_lid = $out;
		}
		$wi_calendar_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		$googleCalendarURL = add_query_arg(
						array(
								'googlecalendar' => '1', // This line ensures '=' is included
								'lid'             => $ics_lid,
						),
						$wi_calendar_base_url
				);

		ob_start();
		?>
		<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="<?php echo esc_url_raw( $googleCalendarURL ); ?>" class="small button wiButton wiButton-info wiButton-block" target="_blank">
				<i class="icon-google-plus"></i>
				<?php
				webinarignition_display(
						$webinar_data->ty_calendar_google,
						__( 'Add to Google Calendar', 'webinar-ignition' )
				);
				?>
		</a>
		<?php
		$localized_date = webinarignition_get_localized_date( $webinar_data);
		$converted_time = '';
		$localized_date  = is_string( $localized_date ) ? $localized_date : '';
		if ( class_exists( 'WiEventSchedule' ) ) {
			$wi_live_parts = WiEventSchedule::participant_event_context( $webinar_data, $leadInfo, null, $time_format );
			$converted_time = isset( $wi_live_parts['time'] ) ? (string) $wi_live_parts['time'] : '';
			$localized_date  = isset( $wi_live_parts['date'] ) && '' !== (string) $wi_live_parts['date'] ? (string) $wi_live_parts['date'] : $localized_date;
		}
		if ( '' === $converted_time ) {
			$webinar_email_timezone = class_exists( 'WiCalendarExport' )
				? WiCalendarExport::resolve_lead_tz( $leadInfo )
				: ( ! empty( $leadInfo->lead_timezone ) ? $leadInfo->lead_timezone : ( ! empty( $leadInfo->lead_browser_and_os ) ? $leadInfo->lead_browser_and_os : $webinar_data->webinar_timezone ) );
			if ( class_exists( 'WiEventSchedule' ) ) {
				$webinar_email_timezone = WiEventSchedule::normalize_tz( $webinar_email_timezone );
			}
			$converted_time = webinarignition_get_time_tz( $webinar_data->webinar_start_time, $time_format, $webinar_email_timezone, false, true );
		}
		$wi_calendar_url = ob_get_clean();
		$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );
		$duration_txt     = esc_html( function_exists( 'wi_mail_duration_display' ) ? wi_mail_duration_display( $webinar_duration ) : webinarignition_format_participant_duration_display( $webinar_duration ) );
		$wi_date_duration_tz = function_exists( 'wi_mail_date_duration_tz_block' ) ? wi_mail_date_duration_tz_block( $leadInfo, $webinar_data, $duration_txt ) : ( ' · ' . $duration_txt );
		$wi_signup_subject_date = trim( wp_strip_all_tags( $localized_date . ' ' . $converted_time ) );
		$wi_signup_preview_date = trim( wp_strip_all_tags( $localized_date . ' ' . $converted_time . wp_strip_all_tags( $wi_date_duration_tz ) ) );
		// Additive datetime tags (2026-09-15): {DATE_ONLY}/{TIME}/{TZ}/{CALENDAR} in subject and
		// preview draw from the same pieces as {DATE} so the values always match.
		$wi_signup_datetime_ctx = array(
			'date'     => $localized_date,
			'time'     => $converted_time,
			'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, $leadInfo ) : '',
			'calendar' => $wi_calendar_url,
		);
		$wi_field_subject_args  = array( 'date_plain' => $wi_signup_subject_date, 'datetime_ctx' => $wi_signup_datetime_ctx );
		$wi_field_preview_args  = array( 'date_plain' => $wi_signup_preview_date, 'datetime_ctx' => $wi_signup_datetime_ctx );

		if ( ! empty( $webinar_data->templates_version ) || ( ! empty( $webinar_data->use_new_email_signup_template ) && ( 'yes' === $webinar_data->use_new_email_signup_template ) ) ) {
				// use new templates
				$webinar_data->emailheading     = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_heading, $wi_field_preview_args );
				$webinar_data->emailpreview     = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_preview, $wi_field_preview_args );
				$webinar_data->bodyContent      = $webinar_data->email_signup_body;
				$webinar_data->footerContent    = ( property_exists( $webinar_data, 'show_or_hide_local_email_signup_footer' ) && 'show' === $webinar_data->show_or_hide_local_email_signup_footer ) ? $webinar_data->local_email_signup_footer : '';

				$email      = new WI_Emails();
				$emailBody  = $email->webinarignition_build_email( $webinar_data );
		} else {
				// This is an old webinar, created before this version
				$emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
				$emailBody = $emailHead;
				$emailBody .= $webinar_data->email_signup_body;
				$emailBody .= '</html>';
		}
		$emailBody = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $localized_date . ' ' . $converted_time . $wi_date_duration_tz, $wi_calendar_url, $leadInfo, $webinar_data ), $emailBody );
		// Additive datetime tags (2026-09-15) in the signup body; {DATE} above stays byte-identical.
		$emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_signup_datetime_ctx );
		$send_mail = true;
		// Format current datetime
		$wi_live_timezone = ! empty( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : wp_timezone_string();
		if ( class_exists( 'WiEventSchedule' ) ) {
				$wi_live_timezone = WiEventSchedule::normalize_tz( $wi_live_timezone );
		}
		if ( '' === $wi_live_timezone ) {
				$wi_live_timezone = 'UTC';
		}
		$current_datetime = new DateTime('now', new DateTimeZone($wi_live_timezone));
		$webinar_datetime = null;
		$webinar_ts       = false;
		if ( class_exists( 'WiEventSchedule' ) ) {
				$wi_dt_cb = WiEventSchedule::from_campaign_live( $webinar_data );
				if ( $wi_dt_cb ) {
						$webinar_ts = (int) $wi_dt_cb->format( 'U' );
				}
		}
		if ( false === $webinar_ts ) {
				$webinar_datetime = DateTime::createFromFormat(
						'm-d-Y h:i A',
						$webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time,
						new DateTimeZone($wi_live_timezone)
				);
				if ( ! $webinar_datetime ) {
						$webinar_datetime = DateTime::createFromFormat(
								'm-d-Y H:i',
								$webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time,
								new DateTimeZone($wi_live_timezone)
						);
				}
				if ( $webinar_datetime instanceof DateTimeInterface ) {
						$webinar_ts = (int) $webinar_datetime->format( 'U' );
				}
		}

		// Add Unsubscribe Text
		$unsubscribe_text = '<p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px;">
		<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe next webinar', 'webinar-ignition' ) . '</a> | 
		<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe all these webinars', 'webinar-ignition' ) . '</a>
		</p>';

		$webinarignition_unsubscribe_links										= absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );

		// Check if the setting value is 1
		if (1 === absint($webinarignition_unsubscribe_links)) {
				$emailBody .= $unsubscribe_text;
		}		
		
		$emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $emailBody );
		$email_signup_sbj = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_sbj, $wi_field_subject_args );
		
		$event_data = [
				'id'				  		=> $ics_lid,
				'webdata'       => $webinar_data,
		];
		$ics_file = generate_ics_file($event_data);


		$unsubscribe_next_header_url = '{SUBLINK}&unsubnextwebinar=true';
		$unsubscribe_all_header_url = '{SUBLINK}&unsuballwebinar=true';
		$unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $unsubscribe_next_header_url );
		$unsubscribe_all_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $unsubscribe_all_header_url );

		$headers = wi_mail_default_headers( array(
		'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
		'List-Unsubscribe: <' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>',
) );

		$attachments = [$ics_file];


if($send_mail){
				// #B1-R2: open the short window before the send so a concurrent double-submit is
				// blocked; closed again below if the send actually fails (so a retry can go out).
				if ( function_exists( 'wi_mail_lead_live_short_mark' ) ) {
					wi_mail_lead_live_short_mark( (int) $webinar_id, (int) $leadInfo->ID, 'registration' );
				}
				try {
						if ( ! wi_mail_wp_send_tracked( (int) $leadInfo->ID, 'live', 'registration', $leadInfo->email, $email_signup_sbj, $emailBody, $headers, $attachments, $leadInfo ) ) {
								if ( function_exists( 'wi_mail_lead_live_short_clear' ) ) {
									wi_mail_lead_live_short_clear( (int) $webinar_id, (int) $leadInfo->ID, 'registration' );
								}
								WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$leadInfo->email}", WebinarIgnition_Logs::LIVE_EMAIL );
						} else {
								if ( '' !== $wi_reg_fp && function_exists( 'wi_mail_lead_live_mark_sent' ) ) {
									wi_mail_lead_live_mark_sent( (int) $webinar_id, (int) $leadInfo->ID, 'registration', $wi_reg_fp );
								}
								WebinarIgnition_Logs::add( __( 'Registration email has been sent.', 'webinar-ignition' ), $webinar_id, WebinarIgnition_Logs::LIVE_EMAIL );
						}
				} catch ( Exception $e ) {
						if ( function_exists( 'wi_mail_lead_live_short_clear' ) ) {
							wi_mail_lead_live_short_clear( (int) $webinar_id, (int) $leadInfo->ID, 'registration' );
						}
						WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$leadInfo->email}", WebinarIgnition_Logs::LIVE_EMAIL );
				}
		}

		if ( ! empty( $webinar_data->webinar_lang ) ) {
			restore_previous_locale();
		}
	}

	function wi_lead_mail_send_evergreen_signup( $out, $webinar_id ) {
		global $wpdb;
		// The signup path runs outside the reminder cron, so schedule_email_live_fn.php (home of
		// wi_mail_eg_instant_dateless()) was never loaded here — function_exists() was false and a
		// campaign carrying {DATE} in subject/heading/preview shipped it literally. Load the stack
		// first (same as wi_lead_mail_async_run_eg_notif_slot).
		if ( function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {
			wi_lead_mail_ensure_send_stack_loaded();
		}
		$table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';

		$wi_eg_signup_sent_key = 'wi_eg_signup_sent_' . (int) $out;
		if ( get_transient( $wi_eg_signup_sent_key ) ) {
			return;
		}

		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		$leadInfo = webinarignition_get_lead_info( $out, $webinar_data, false );
		if ( empty( $leadInfo ) ) {
			wi_lead_mail_log_signup_lead_missing( $webinar_id, $out, 'eg' );
			return;
		}
		// #A1041 Draft mail pause: only deliver the confirmation to allowlisted recipients.
		if ( function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, isset( $leadInfo->email ) ? $leadInfo->email : '' ) ) {
			return;
		}
		// #A1441: the transient above was the ONLY thing standing between this registrant and a
		// second confirmation. With a persistent object cache a transient lives only in that cache,
		// so any flush — plugin update, purge, deploy — dropped the mark and the same mail went out
		// again. Measured on staging with the send intercepted: first call 1 mail, second call still
		// 1 (the transient held), one wp_cache_flush() in between and the third call produced a
		// SECOND identical mail to the same address. The live confirmation has had a durable,
		// option-backed mark for exactly this reason; evergreen never got one. Same storage, own
		// mail key, and the fingerprint is the slot the registrant picked — pick a new slot and the
		// fresh confirmation still goes out, which is the one case where a second mail is correct.
		$wi_eg_reg_fp = 'eg|' . (string) ( ! empty( $leadInfo->date_picked_and_live_gmt )
			? $leadInfo->date_picked_and_live_gmt
			: ( isset( $leadInfo->date_picked_and_live ) ? $leadInfo->date_picked_and_live : '' ) );
		if ( function_exists( 'wi_mail_lead_live_was_sent' )
			&& wi_mail_lead_live_was_sent( (int) $webinar_id, (int) $leadInfo->ID, 'registration_eg', $wi_eg_reg_fp )
		) {
			return;
		}
		$instant = $leadInfo->trk8;
		// B2 (2026-09-11): instant-access leads now receive the confirmation too. The live slot
		// mail ("we are live", slot #3) is a separate mail, not a replacement for email_signup —
		// the old skip below suppressed the confirmation completely (Tobias 2026-09-11). $instant
		// is still needed for the {DATE} handling further down.
		$time_format = $webinar_data->time_format;
		$date_format = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : 'l, F j, Y';
		$wi_eg_timezone = ! empty( $leadInfo->lead_timezone ) ? (string) $leadInfo->lead_timezone : wp_timezone_string();
		if ( class_exists( 'WiEventSchedule' ) ) {
				$wi_eg_timezone = WiEventSchedule::normalize_tz( $wi_eg_timezone );
		}
		if ( '' === $wi_eg_timezone ) {
				$wi_eg_timezone = 'UTC';
		}
		$hash_ID = $leadInfo->hash_ID;
		if ( ! empty( $webinar_data->webinar_lang ) ) {
			$applang = $webinar_data->webinar_lang;
			switch_to_locale( $applang );
			WebinarignitionManager::webinarignition_load_participant_textdomain( $applang );
		}

		$is_lead_protected          = wi_is_lead_id_protected();

		$send_signup_user_notification  = isset( $webinar_data->email_signup ) && 'off' !== $webinar_data->email_signup;

		/*
		|-------------------------------------------------------------------------------------------
		|  EMAIL SENDING`
		|-------------------------------------------------------------------------------------------
		*/

		// Send sign-up email to user
		if ( ! $send_signup_user_notification  ) {
				WebinarIgnition_Logs::add( __( 'Not sending user sign-up email', 'webinar-ignition' ), $webinar_id, WebinarIgnition_Logs::AUTO_EMAIL );
		} else {
				WebinarIgnition_Logs::add( __( 'Sending user sign-up email', 'webinar-ignition' ), $webinar_id, WebinarIgnition_Logs::AUTO_EMAIL );

				if ( ! isset( $webinar_data->webinar_permalink ) ) {
						$webinar_data->webinar_permalink = WebinarignitionManager::wi_ensure_absolute_email_url(
								WebinarignitionManager::webinarignition_get_permalink( $webinar_id, 'webinar' )
						);
				}
				if ( $is_lead_protected ) {
						$ics_lid = $hash_ID;
				} else {
						$ics_lid = $out;
				}
				$translated_date = '';
				$storedDateTime = isset( $leadInfo->date_picked_and_live ) ? (string) $leadInfo->date_picked_and_live : ''; // e.g. "2025-11-06 14:30"
				$dateTime = '' !== $storedDateTime ? DateTime::createFromFormat('Y-m-d H:i', $storedDateTime) : false;

				if ($dateTime) {
						$date = $dateTime->format('Y-m-d'); // Extracted date part
						$time = $dateTime->format('H:i');   // Extracted time part
				}
				if ( isset( $date ) && ! empty( $date ) ) {
						$translated_date = webinarignition_get_translated_date( sanitize_text_field( $date ), 'Y-m-d', $date_format );
				}
				// Instant access (trk8=yes) has no upcoming date, but it does name the day the
				// registrant walks into right now. Fill {DATE} with that localized weekday
				// ("Am Dienstag um 18:00", "on Tuesday") instead of emptying it — an empty slot
				// made a host template read "Am um 18:00" (#U1, 2026-09-11).
				$wi_eg_instant_label = ( 'yes' === $instant && function_exists( 'wi_mail_eg_instant_weekday' ) )
					? wi_mail_eg_instant_weekday( $webinar_data, $leadInfo )
					: '';
				$wi_eg_subject_date = ( 'yes' === $instant )
					? $wi_eg_instant_label
					: trim( wp_strip_all_tags( $translated_date . ' ' . ( isset( $time ) ? webinarignition_get_time_tz( $time, $time_format, $wi_eg_timezone, false, true ) : '' ) ) );
				$wi_eg_preview_date = $wi_eg_subject_date;
				if ( 'yes' !== $instant ) {
						$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );
						$duration_txt     = esc_html( function_exists( 'wi_mail_duration_display' ) ? wi_mail_duration_display( $webinar_duration ) : webinarignition_format_participant_duration_display( $webinar_duration ) );
						$wi_date_duration_tz = function_exists( 'wi_mail_date_duration_tz_block' ) ? wi_mail_date_duration_tz_block( $leadInfo, $webinar_data, $duration_txt ) : ( ' · ' . $duration_txt );
						$wi_eg_preview_date = trim( wp_strip_all_tags( $translated_date . ' ' . ( isset( $time ) ? webinarignition_get_time_tz( $time, $time_format, $wi_eg_timezone, false, true ) : '' ) . wp_strip_all_tags( $wi_date_duration_tz ) ) );
				}
				// Additive datetime tags (2026-09-15): same pieces as {DATE}; for instant access the
				// "date" is the localized weekday, there is no time to announce.
				$wi_eg_datetime_ctx = array(
					'date'     => ( 'yes' === $instant ) ? $wi_eg_instant_label : $translated_date,
					'time'     => ( 'yes' === $instant || ! isset( $time ) ) ? '' : webinarignition_get_time_tz( $time, $time_format, $wi_eg_timezone, false, true ),
					'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $webinar_data, $leadInfo ) : '',
					'calendar' => function_exists( 'wi_mail_calendar_anchor' ) ? wi_mail_calendar_anchor( $webinar_data, $ics_lid ) : '',
				);
				$wi_eg_field_subject_args = array( 'date_plain' => $wi_eg_subject_date, 'datetime_ctx' => $wi_eg_datetime_ctx );
				$wi_eg_field_preview_args = array( 'date_plain' => $wi_eg_preview_date, 'datetime_ctx' => $wi_eg_datetime_ctx );

				if ( ! empty( $webinar_data->templates_version ) || ( isset( $webinar_data->use_new_email_signup_template ) && 'yes' === $webinar_data->use_new_email_signup_template ) ) {
						// Use new templates
						$webinar_data->emailheading     = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_heading, $wi_eg_field_preview_args );
						$webinar_data->emailpreview     = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_preview, $wi_eg_field_preview_args );
						// Instant access: the date slot above is the localized weekday, so a {DATE}
						// left in heading/preview must carry it too (canonical date lines still drop).
						if ( 'yes' === $instant && function_exists( 'wi_mail_eg_instant_dateless' ) ) {
								$webinar_data->emailheading = wi_mail_eg_instant_dateless( $webinar_data->emailheading, $wi_eg_instant_label );
								$webinar_data->emailpreview = wi_mail_eg_instant_dateless( $webinar_data->emailpreview, $wi_eg_instant_label );
						} elseif ( 'yes' === $instant ) {
								// Fallback when the send stack could not be loaded: {DATE} must not reach
								// the participant literally.
								$webinar_data->emailheading = str_replace( '{DATE}', $wi_eg_instant_label, $webinar_data->emailheading );
								$webinar_data->emailpreview = str_replace( '{DATE}', $wi_eg_instant_label, $webinar_data->emailpreview );
						}
						$webinar_data->bodyContent      = $webinar_data->email_signup_body;
						$webinar_data->footerContent    = ( property_exists( $webinar_data, 'show_or_hide_local_email_signup_footer' ) && 'show' === $webinar_data->show_or_hide_local_email_signup_footer ) ? $webinar_data->local_email_signup_footer : '';

						$email      = new WI_Emails();
						$emailBody  = $email->webinarignition_build_email( $webinar_data );
				} else {
						$emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
						$emailBody = $emailHead;
						$emailBody .= $webinar_data->email_signup_body;
				}

				$wi_calendar_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
				$googleCalendarURL = add_query_arg(
										array(
												'googlecalendarA' => '1', // This line ensures '=' is included
												'lid'             => $ics_lid,
										),
								$wi_calendar_base_url
								);
				ob_start();

				?>
				<a style="color: rgba(102, 102, 102, 1); text-decoration: underline" href="<?php echo esc_url_raw( $googleCalendarURL ); ?>" class="small button wiButton wiButton-info wiButton-block" target="_blank">
						<i class="icon-google-plus"></i>
						<?php
						webinarignition_display(
								$webinar_data->ty_calendar_google,
								__( 'Add to Google Calendar', 'webinar-ignition' )
						);
						?>
				</a>
				<?php
				$wi_calendar_url = ob_get_clean();
				$send_mail = true;

				// Replace
				if ( 'yes' === $instant ) {
						// Instant access: there is no upcoming date to announce, but the localized
						// weekday does belong in {DATE} — "Am {DATE} um 18:00" must read
						// "Am Dienstag um 18:00". Canonical date lines are still dropped.
						if ( function_exists( 'wi_mail_eg_instant_dateless' ) ) {
								$emailBody = wi_mail_eg_instant_dateless( $emailBody, $wi_eg_instant_label );
						} else {
								$emailBody = str_replace( '{DATE}', $wi_eg_instant_label, $emailBody );
						}
						// Additive datetime tags (2026-09-15) on the instant body; {DATE} above stays as-is.
						$emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_eg_datetime_ctx );
				} else {
						$timeonly = true;
						if ( ! isset( $webinar_duration ) ) {
							$webinar_duration = function_exists( 'wi_participant_campaign_duration_minutes' ) ? wi_participant_campaign_duration_minutes( $webinar_data ) : ( isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60 );
						}
						if ( ! isset( $duration_txt ) ) {
							$duration_txt = esc_html( function_exists( 'wi_mail_duration_display' ) ? wi_mail_duration_display( $webinar_duration ) : webinarignition_format_participant_duration_display( $webinar_duration ) );
						}
						if ( ! isset( $wi_date_duration_tz ) ) {
							$wi_date_duration_tz = function_exists( 'wi_mail_date_duration_tz_block' ) ? wi_mail_date_duration_tz_block( $leadInfo, $webinar_data, $duration_txt ) : ( ' · ' . $duration_txt );
						}
						$emailBody = str_replace( '{DATE}', wi_mail_date_calendar_html_block( $translated_date . ' ' . webinarignition_get_time_tz( $time, $time_format, $wi_eg_timezone, false, $timeonly ) . $wi_date_duration_tz, $wi_calendar_url, $leadInfo, $webinar_data ), $emailBody );
						// Additive datetime tags (2026-09-15) in the evergreen notif body; {DATE} stays byte-identical.
						$emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_eg_datetime_ctx );
						// Format current datetime
						$current_datetime = new DateTime('now', new DateTimeZone($wi_eg_timezone));
						$webinar_datetime = DateTime::createFromFormat(
								'd-Y-m H:i',
								$date . ' ' . $time,
								new DateTimeZone($wi_eg_timezone)
						);
						if(!$webinar_datetime){
								$webinar_datetime = DateTime::createFromFormat(
										'Y-d-m H:i',
										$date . ' ' . $time,
										new DateTimeZone($wi_eg_timezone)
								);
						}
						if ( $webinar_datetime instanceof DateTimeInterface ) {
								$diff_in_seconds = $webinar_datetime->getTimestamp() - $current_datetime->getTimestamp();
								$wi_sandbox_active = function_exists( 'wi_webinar_sandbox_is_active' ) && wi_webinar_sandbox_is_active( $webinar_data );

								if ( $diff_in_seconds <= 300 && $diff_in_seconds > 0 && ! $wi_sandbox_active ) {
										$send_mail = false;
								}
						}
				}
				
				
				$unsubscribe_next_header_url = '{SUBLINK}&unsubnextwebinar=true';
				$unsubscribe_all_header_url = '{SUBLINK}&unsuballwebinar=true';
				$unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $unsubscribe_next_header_url );
				$unsubscribe_all_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $unsubscribe_all_header_url );

				$headers = wi_mail_default_headers( array(
				'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
				'List-Unsubscribe: <' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>',
) );

$watch_type = 'live';
				$additional_email_query_params = array(
					'event'    => 'OI3shBXlqsw',
					'wi_state' => $watch_type,
				);
				if ( ! empty( $webinar_data->id ) ) {
					$additional_email_query_params['wi_id'] = absint( $webinar_data->id );
				}
				
				$event_data = [
						'id'				  		=> $ics_lid,
						'webdata'       => $webinar_data,
						'leadinfo'				=> (array) $leadInfo
				];
				$ics_file = generate_icsA_file($event_data);
				
				// Add Unsubscribe Text
				$unsubscribe_text = '<p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px;">
																<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe next webinar', 'webinar-ignition' ) . '</a> | 
																<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe all these webinars', 'webinar-ignition' ) . '</a>
														</p>';

				$webinarignition_unsubscribe_links										= absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );

				// Check if the setting value is 1
				if (1 === absint($webinarignition_unsubscribe_links)) {
						$emailBody .= $unsubscribe_text;
				}
				
				$emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $out, $emailBody, $additional_email_query_params );
				$wi_eg_field_subject_args['additional_params'] = $additional_email_query_params;
				$email_signup_sbj = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $webinar_data, $out, $webinar_data->email_signup_sbj, $wi_eg_field_subject_args );
				// Instant access: the subject's date slot above is the localized weekday, so a
				// {DATE} left in the subject must carry it too.
				if ( 'yes' === $instant && function_exists( 'wi_mail_eg_instant_dateless' ) ) {
						$email_signup_sbj = wi_mail_eg_instant_dateless( $email_signup_sbj, $wi_eg_instant_label );
				} elseif ( 'yes' === $instant ) {
						// Fallback when the send stack could not be loaded: never ship a literal {DATE}.
						$email_signup_sbj = str_replace( '{DATE}', $wi_eg_instant_label, $email_signup_sbj );
				}
				$attachments = [$ics_file];
				if($send_mail){
						try {
								if ( ! wi_mail_wp_send_tracked( (int) $leadInfo->ID, 'evergreen', 'registration', $leadInfo->email, $email_signup_sbj, $emailBody, $headers, $attachments, $leadInfo ) ) {
										WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$leadInfo->lemail}", $webinar_id, WebinarIgnition_Logs::AUTO_EMAIL );
								} else {
										WebinarIgnition_Logs::add( __( 'Registration email has been sent.', 'webinar-ignition' ), $webinar_id, WebinarIgnition_Logs::AUTO_EMAIL );
								set_transient( $wi_eg_signup_sent_key, 1, 15 * MINUTE_IN_SECONDS );
								// #A1441: the durable half of the same mark — survives a cache flush.
								if ( function_exists( 'wi_mail_lead_live_mark_sent' ) ) {
									wi_mail_lead_live_mark_sent( (int) $webinar_id, (int) $leadInfo->ID, 'registration_eg', $wi_eg_reg_fp );
								}
								}
						} catch ( Exception $e ) {
								WebinarIgnition_Logs::add( __( 'Registration email could not be sent to', 'webinar-ignition' ) . " {$leadInfo->lemail}", $webinar_id, WebinarIgnition_Logs::AUTO_EMAIL );
						}
				}
				
		} //end if

		if ( ! empty( $webinar_data->webinar_lang ) ) {
			restore_previous_locale();
		}
	}

if ( ! function_exists( 'wi_lead_mail_async_run_signup_mail' ) ) {

	/**
	 * AS callback: send deferred signup mail.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 */
	function wi_lead_mail_async_run_signup_mail( $type, $lead_id, $webinar_id ) {
		$type = sanitize_key( (string) $type );
		// Both signup mails build on helpers from schedule_email_live_fn.php; make sure the stack
		// is present when AS runs the job without a prior reminder cron pass.
		if ( function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {
			wi_lead_mail_ensure_send_stack_loaded();
		}
		if ( 'live' === $type ) {
			wi_lead_mail_send_live_signup( $lead_id, $webinar_id );
			return;
		}
		if ( 'evergreen' === $type ) {
			wi_lead_mail_send_evergreen_signup( $lead_id, $webinar_id );
		}
	}
}
if ( ! function_exists( 'wi_lead_mail_async_run_eg_notif_slot' ) ) {

	/**
	 * AS callback: send one deferred evergreen notification slot.
	 *
	 * @param int $slot_num   Slot 1-5.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 */
	function wi_lead_mail_async_run_eg_notif_slot( $slot_num, $lead_id, $webinar_id ) {
		$slot_num   = (int) $slot_num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {
			wi_lead_mail_ensure_send_stack_loaded();
		}
		if ( function_exists( 'wi_mail_notif_send_eg_slot' ) ) {
			wi_mail_notif_send_eg_slot( $slot_num, $lead_id, $webinar_id );
		}
		delete_transient( wi_lead_mail_async_eg_slot_queued_transient_key( $lead_id, $slot_num ) );
	}
}
add_action( 'wi_send_eg_notif_slot', 'wi_lead_mail_async_run_eg_notif_slot', 10, 3 );
if ( ! function_exists( 'wi_lead_mail_async_run_live_notif' ) ) {

	/**
	 * AS callback: send one live notification to a single lead.
	 *
	 * @param int $num        Notification number.
	 * @param int $lead_id    Lead ID.
	 * @param int $webinar_id Campaign ID.
	 */
	function wi_lead_mail_async_run_live_notif( $num, $lead_id, $webinar_id ) {
		$num        = (int) $num;
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $lead_id < 1 || $webinar_id < 1 || $num < 1 ) {
			return;
		}
		if ( function_exists( 'wi_mail_send_live_notif_single' ) ) {
			wi_mail_send_live_notif_single( $num, $lead_id, $webinar_id );
		}
		delete_transient( wi_lead_mail_async_live_notif_queued_transient_key( $lead_id, $num ) );
	}
}
add_action( 'wi_send_live_notif', 'wi_lead_mail_async_run_live_notif', 10, 3 );

if ( ! function_exists( 'wi_lead_mail_async_run_live_notif_finalize' ) ) {

	/**
	 * AS callback: finalize live notification slot after all per-lead jobs.
	 *
	 * @param int $num        Notification number.
	 * @param int $webinar_id Campaign ID.
	 */
	function wi_lead_mail_async_run_live_notif_finalize( $num, $webinar_id ) {
		$num        = (int) $num;
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id < 1 || $num < 1 ) {
			return;
		}
		$pending = function_exists( 'wi_lead_mail_async_count_pending_live_notif' )
			? wi_lead_mail_async_count_pending_live_notif( $webinar_id, $num )
			: 0;
		$defer_key = function_exists( 'wi_lead_mail_async_live_notif_finalize_defer_key' )
			? wi_lead_mail_async_live_notif_finalize_defer_key( $webinar_id, $num )
			: '';
		$attempt   = wi_lead_mail_async_finalize_defer_get( $defer_key );
		$max_retry = (int) apply_filters( 'wi_live_notif_finalize_max_defer', 30, $webinar_id, $num );
		$tally_key = function_exists( 'wi_mail_notif_tally_option_key' ) ? wi_mail_notif_tally_option_key( $webinar_id, $num ) : '';
		$tally_row = '' !== $tally_key ? get_option( $tally_key, array() ) : array();
		$sent_ok   = is_array( $tally_row ) && isset( $tally_row['sent_ok'] ) ? (int) $tally_row['sent_ok'] : 0;
		if ( $pending > 0 && $attempt < $max_retry ) {
			wi_lead_mail_async_finalize_defer_set( $defer_key, $attempt + 1 );
			if ( function_exists( 'wi_lead_mail_async_reschedule_live_notif_finalize' ) ) {
				wi_lead_mail_async_reschedule_live_notif_finalize( $num, $webinar_id, 15 );
			}
			return;
		}
		if ( 0 === $sent_ok && $attempt < 3 ) {
			wi_lead_mail_async_finalize_defer_set( $defer_key, $attempt + 1 );
			if ( function_exists( 'wi_lead_mail_async_reschedule_live_notif_finalize' ) ) {
				wi_lead_mail_async_reschedule_live_notif_finalize( $num, $webinar_id, 10 );
			}
			return;
		}
		wi_lead_mail_async_finalize_defer_clear( $defer_key );
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( function_exists( 'wi_mail_wave_end_live' ) && ( 1 === $num || 2 === $num ) ) {
			wi_mail_wave_end_live();
		}
		if ( function_exists( 'wi_mail_finalize_notification_slot' ) && is_object( $webinar_data ) ) {
			wi_mail_finalize_notification_slot( $webinar_id, $num, $webinar_data );
		}
		if ( function_exists( 'wi_mail_release_live_notif_claim' ) ) {
			wi_mail_release_live_notif_claim( $webinar_id, $num );
		}
	}
}
add_action( 'wi_live_notif_finalize', 'wi_lead_mail_async_run_live_notif_finalize', 10, 2 );



add_action( 'wi_send_signup_mail', 'wi_lead_mail_async_run_signup_mail', 10, 3 );

if ( ! function_exists( 'wi_lead_mail_send_admin_registration_notice' ) ) {

	/**
	 * Send admin new-registration notice (rebuilt from lead row + meta).
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 */
	function wi_lead_mail_send_admin_registration_notice( $type, $lead_id, $webinar_id ) {
		$type       = sanitize_key( (string) $type );
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $lead_id <= 0 || $webinar_id <= 0 ) {
			return;
		}
		// #A1441: wi_lead_mail_admin_notice_already_sent() existed and was never called by anyone —
		// the mark was written after every successful send (see below) and never read, so the guard
		// did nothing at all. Measured on staging with the send intercepted: calling this twice
		// produced two identical "new registration" mails to the host, no cache flush needed. Both
		// entry points reach this function directly (the dispatcher when nothing is deferred, and
		// the Action Scheduler callback), so a retried job simply mails the host again. Reading the
		// mark here is the whole fix; it is stored as an option so a cache flush cannot reopen the
		// window either. The key carries live/evergreen because a campaign that was switched
		// between the two has a lead of that ID in both tables.
		$wi_adm_key = 'admin_notice_' . ( 'evergreen' === $type ? 'eg' : 'live' );
		if ( function_exists( 'wi_mail_lead_live_was_sent' )
			&& wi_mail_lead_live_was_sent( $webinar_id, $lead_id, $wi_adm_key, '1' )
		) {
			return;
		}
		// #B1-R2: short (5-min) window — the reuse branch re-arms the permanent mark above so a
		// later same-email re-registration re-fires the notice; this window stops a rapid
		// double-submit from mailing the host twice in the gap.
		if ( function_exists( 'wi_mail_lead_live_short_is_blocked' ) && wi_mail_lead_live_short_is_blocked( $webinar_id, $lead_id, $wi_adm_key ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			if ( class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add( 'Admin registration notice skipped: campaign not found.', $webinar_id, WebinarIgnition_Logs::LIVE_EMAIL );
			}
			return;
		}
		$notice_recipients = wi_registration_notice_recipients_string( $webinar_data, true );
		if ( ! wi_registration_notice_can_send( $webinar_data ) || '' === $notice_recipients ) {
			if ( class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add( 'Admin registration notice skipped: disabled or invalid notification email.', $webinar_id, WebinarIgnition_Logs::LIVE_EMAIL );
			}
			return;
		}
		// #A1041 Draft mail pause: restrict admin notice recipients to the allowlist while in Draft.
		if ( function_exists( 'wi_draft_mail_filter_recipients_string' ) ) {
			$notice_recipients = wi_draft_mail_filter_recipients_string( $webinar_data, $notice_recipients );
			if ( '' === $notice_recipients ) {
				if ( class_exists( 'WebinarIgnition_Logs' ) ) {
					WebinarIgnition_Logs::add( 'Admin registration notice paused: campaign is unpublished (Draft).', $webinar_id, WebinarIgnition_Logs::LIVE_EMAIL );
				}
				return;
			}
		}
		$is_auto = WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data );
		$leadInfo = webinarignition_get_lead_info( $lead_id, $webinar_data, $is_auto );
		if ( empty( $leadInfo ) ) {
			if ( class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add( 'Admin registration notice skipped: lead not found.', $webinar_id, WebinarIgnition_Logs::LIVE_EMAIL );
			}
			return;
		}
		$hash_ID = isset( $leadInfo->hash_ID ) ? $leadInfo->hash_ID : '';
		$lead_meta = array();
		$meta_key = 'wiRegForm';
		$meta_type = $is_auto ? 'evergreen' : 'live';
		$raw_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, $meta_key, $meta_type );
		if ( empty( $raw_meta ) ) {
			$raw_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wiRegForm_' . $webinar_id, $meta_type );
		}
		if ( ! empty( $raw_meta['meta_value'] ) ) {
			$decoded = maybe_unserialize( $raw_meta['meta_value'] );
			if ( is_array( $decoded ) ) {
				$lead_meta = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $decoded );
			}
		}
		$attendee_name = isset( $leadInfo->name ) ? (string) $leadInfo->name : '';
		$unsubscribe_next_header_url = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, '{SUBLINK}&unsubnextwebinar=true' );
		$unsubscribe_all_header_url  = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $webinar_data, $lead_id, '{SUBLINK}&unsuballwebinar=true' );
		$headers = wi_mail_default_headers();
		if ( 'live' === $type ) {
			$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
			$headers[] = 'List-Unsubscribe: <' . $unsubscribe_next_header_url . '>, <' . $unsubscribe_all_header_url . '>';
		}
		$subj      = __( 'New Registration For', 'webinar-ignition' ) . ' ' . $webinar_data->webinarURLName2 . ' ' . __( 'By', 'webinar-ignition' ) . ' ' . $attendee_name;
		$emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
		$emailBody = $emailHead;
		$emailBody .= '<body>';
		$emailBody .= '<p>' . esc_html( $attendee_name ) . ' ' . esc_html__( 'has just registered for your webinar', 'webinar-ignition' ) . ' ' . esc_html( $webinar_data->webinarURLName2 ) . '</p>';
		if ( ! empty( $lead_meta ) ) {
			foreach ( $lead_meta as $lead_field_key => $lead_field_data ) {
				if ( ! is_array( $lead_field_data ) ) {
					continue;
				}
				if ( 'optName' === $lead_field_key && isset( $lead_field_data['value'] ) && '#firstlast#' === $lead_field_data['value'] ) {
					continue;
				}
				if ( isset( $lead_field_data['label'] ) && 'wi_webinar_ty_url' === $lead_field_data['label'] ) {
					$ty_value = isset( $lead_field_data['value'] ) ? (string) $lead_field_data['value'] : '';
					// #A1466: this glued '?live&webinar&lid=' onto the stored value by hand. That value is the
					// thank-you URL and it always arrives with a query already (…/slug/?confirmed or ?thankyou —
					// optin-form-generate.php appends it), so the hand-made '?' produced a second one:
					// …/?thankyou?live&webinar&lid=… . PHP then parses the first parameter as the nonsense key
					// "thankyou?live", losing BOTH flags, and the host who clicks his own "new registration"
					// notice lands on the registration form (measured on staging, campaign 8: webinarContent=0,
					// optinBTN=9). The appended flags say "live room", so the link is built by the canonical
					// join builder — the same one {WEBINARURL} uses — which resolves the room base and lets
					// add_query_arg() pick the separator. The stored thank-you URL stays as the fallback for the
					// rare case the builder cannot resolve a room (no lead hash, no public room page).
					$join_url = function_exists( 'wi_url_live_join' )
						? (string) wi_url_live_join( $webinar_data, (string) $hash_ID, 'live' )
						: '';
					if ( '' === $join_url && '' !== $ty_value ) {
						$join_url = add_query_arg(
							array(
								'live'    => '1',
								'webinar' => '1',
								'lid'     => $hash_ID,
							),
							$ty_value
						);
					}
					$emailBody .= '<br><br>' . esc_html( $lead_field_data['label'] ) . ': ' . esc_html( $join_url );
				} else {
					$label = isset( $lead_field_data['label'] ) ? (string) $lead_field_data['label'] : (string) $lead_field_key;
					$value = isset( $lead_field_data['value'] ) ? (string) $lead_field_data['value'] : '';
					$emailBody .= '<br><br>' . esc_html( $label ) . ': ' . esc_html( $value );
				}
			}
		} else {
			if ( '' !== $attendee_name ) {
				$emailBody .= '<br><br>' . esc_html__( 'Name', 'webinar-ignition' ) . ': ' . esc_html( $attendee_name );
			}
			if ( ! empty( $leadInfo->email ) ) {
				$emailBody .= '<br><br>' . esc_html__( 'Email', 'webinar-ignition' ) . ': ' . esc_html( (string) $leadInfo->email );
			}
			if ( ! empty( $leadInfo->phone ) && 'undefined' !== (string) $leadInfo->phone ) {
				$emailBody .= '<br><br>' . esc_html__( 'Phone', 'webinar-ignition' ) . ': ' . esc_html( (string) $leadInfo->phone );
			}
		}
		$emailBody .= '</body></html>';
		// #B1-R2: open the short window before the send so a concurrent double-submit is blocked;
		// closed again below if the send actually fails (so a retry can go out).
		if ( function_exists( 'wi_mail_lead_live_short_mark' ) ) {
			wi_mail_lead_live_short_mark( $webinar_id, $lead_id, $wi_adm_key );
		}
		try {
			$sent = wp_mail( $notice_recipients, $subj, $emailBody, $headers );
			if ( $sent ) {
				set_transient( wi_lead_mail_admin_notice_sent_transient_key( $webinar_id, $lead_id ), 1, 10 * MINUTE_IN_SECONDS );
				// #A1441: the durable half — this is the mark the guard at the top reads.
				if ( function_exists( 'wi_mail_lead_live_mark_sent' ) ) {
					wi_mail_lead_live_mark_sent( $webinar_id, $lead_id, $wi_adm_key, '1' );
				}
			} else {
				if ( function_exists( 'wi_mail_lead_live_short_clear' ) ) {
					wi_mail_lead_live_short_clear( $webinar_id, $lead_id, $wi_adm_key );
				}
			}
		} catch ( Exception $e ) {
			if ( function_exists( 'wi_mail_lead_live_short_clear' ) ) {
				wi_mail_lead_live_short_clear( $webinar_id, $lead_id, $wi_adm_key );
			}
			if ( function_exists( 'error_log' ) ) {
				error_log( 'WebinarIgnition: admin signup notification mail failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}
}


if ( ! function_exists( 'wi_lead_mail_async_run_queue_once' ) ) {

	/**
	 * Run one Action Scheduler batch (best-effort, same request).
	 *
	 * @return void
	 */
	function wi_lead_mail_async_run_queue_once() {
		// Action Scheduler only registers its table names on 'init' (action_scheduler_init).
		// Called before that — e.g. from the shutdown heartbeat after an early fatal — the
		// runner builds SQL against empty table names and fatals ("UPDATE t1 JOIN ( SELECT
		// action_id from  WHERE …"). Skip until AS is ready; the next normal request runs it.
		if ( ! did_action( 'action_scheduler_init' ) ) {
			return;
		}
		if ( class_exists( 'ActionScheduler' ) && is_callable( array( ActionScheduler::runner(), 'run' ) ) ) {
			ActionScheduler::runner()->run();
			return;
		}
		if ( class_exists( 'ActionScheduler_QueueRunner' ) && is_callable( array( ActionScheduler_QueueRunner::instance(), 'run' ) ) ) {
			ActionScheduler_QueueRunner::instance()->run();
		}
	}
}

if ( ! function_exists( 'wi_lead_mail_async_real_mail_hooks' ) ) {

	/**
	 * Action Scheduler hooks in the wi-lead-mail group that really send a mail.
	 *
	 * wi_live_notif_finalize and wi_lead_mail_queue_health share the group but send
	 * nothing, so a failure there must never read as "a registration mail failed".
	 *
	 * @return array<int,string>
	 */
	function wi_lead_mail_async_real_mail_hooks() {
		return array(
			'wi_send_signup_mail',
			'wi_send_admin_registration_notice',
			'wi_send_eg_notif_slot',
			'wi_send_live_notif',
		);
	}
}

if ( ! function_exists( 'wi_lead_mail_async_failed_last_ts' ) ) {

	/**
	 * Newest last-attempt timestamp (UTC) out of the given failed action IDs.
	 *
	 * @param array<int,int|string> $action_ids Failed action IDs.
	 * @return int Unix timestamp, 0 when unknown.
	 */
	function wi_lead_mail_async_failed_last_ts( $action_ids ) {
		if ( empty( $action_ids ) || ! class_exists( 'ActionScheduler' ) ) {
			return 0;
		}
		$latest = 0;
		foreach ( $action_ids as $action_id ) {
			try {
				$date = ActionScheduler::store()->get_date( (int) $action_id );
			} catch ( Exception $e ) {
				continue;
			}
			if ( ! is_a( $date, 'DateTime' ) ) {
				continue;
			}
			$ts = (int) $date->getTimestamp();
			if ( $ts > $latest ) {
				$latest = $ts;
			}
		}
		return $latest;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_failed_stats' ) ) {

	/**
	 * Failed-job stats for one Action Scheduler group, counting real mail hooks only.
	 *
	 * Two separate caps: 'failed_capped' belongs to the recent window,
	 * 'failed_all_time_capped' to the all-time total. Mixing them would put a "+"
	 * on a window count that is exact.
	 *
	 * @param string            $group       Action Scheduler group slug.
	 * @param array<int,string> $hooks       Hooks that really send a mail.
	 * @param int               $window_days Recent window in days.
	 * @return array<string,int|bool>
	 */
	function wi_lead_mail_async_failed_stats( $group, $hooks, $window_days = 7 ) {
		$window_days = max( 1, (int) $window_days );
		$stats       = array(
			'failed'                 => 0,
			'failed_all_time'        => 0,
			'failed_capped'          => false,
			'failed_all_time_capped' => false,
			'failed_last_ts'         => 0,
			'window_days'            => $window_days,
		);
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( 'ActionScheduler_Store' ) ) {
			return $stats;
		}
		$cutoff_gmt = gmdate( 'Y-m-d H:i:s', time() - ( $window_days * DAY_IN_SECONDS ) );
		$newest_ids = array();
		foreach ( (array) $hooks as $mail_hook ) {
			$failed_all = as_get_scheduled_actions(
				array(
					'group'    => $group,
					'hook'     => $mail_hook,
					'status'   => ActionScheduler_Store::STATUS_FAILED,
					'per_page' => 25,
					'orderby'  => 'modified',
					'order'    => 'DESC',
				),
				'ids'
			);
			$failed_all = is_array( $failed_all ) ? $failed_all : array();
			if ( empty( $failed_all ) ) {
				continue;
			}
			if ( count( $failed_all ) >= 25 ) {
				$stats['failed_all_time_capped'] = true;
			}
			$stats['failed_all_time'] += count( $failed_all );
			$newest_ids[]              = (int) reset( $failed_all );

			// last_attempt_gmt is when the job really failed, not when it was scheduled.
			$failed_recent = as_get_scheduled_actions(
				array(
					'group'            => $group,
					'hook'             => $mail_hook,
					'status'           => ActionScheduler_Store::STATUS_FAILED,
					'per_page'         => 25,
					'modified'         => $cutoff_gmt,
					'modified_compare' => '>=',
				),
				'ids'
			);
			$failed_recent = is_array( $failed_recent ) ? $failed_recent : array();
			if ( count( $failed_recent ) >= 25 ) {
				$stats['failed_capped'] = true;
			}
			$stats['failed'] += count( $failed_recent );
		}
		$stats['failed_last_ts'] = wi_lead_mail_async_failed_last_ts( $newest_ids );
		return $stats;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_health_status' ) ) {

	/**
	 * Current WI mail queue status for admin diagnostics.
	 *
	 * Failures are counted per real mail hook and split into a recent window and
	 * an all-time total, so one old incident cannot keep the row red forever.
	 *
	 * @return array<string,int|string|bool>
	 */
	function wi_lead_mail_async_health_status() {
		$status = array(
			'ts'      => time(),
			'pending' => 0,
			'group'   => 'wi-lead-mail',
		);
		if ( function_exists( 'as_get_scheduled_actions' ) && class_exists( 'ActionScheduler_Store' ) ) {
			$pending = as_get_scheduled_actions(
				array(
					'group'    => 'wi-lead-mail',
					'status'   => ActionScheduler_Store::STATUS_PENDING,
					'per_page' => 25,
				),
				'ids'
			);
			$status['pending'] = is_array( $pending ) ? count( $pending ) : 0;
		}
		return array_merge( $status, wi_lead_mail_async_failed_stats( 'wi-lead-mail', wi_lead_mail_async_real_mail_hooks() ) );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_record_health_status' ) ) {

	/**
	 * Store the current WI mail queue status for admin/preflight surfaces.
	 *
	 * @return array<string,int|string>
	 */
	function wi_lead_mail_async_record_health_status() {
		$status = wi_lead_mail_async_health_status();
		update_option( 'wi_lead_mail_async_health_status', $status, false );
		return $status;
	}
}

if ( ! function_exists( 'wi_lead_mail_async_schedule_health_action' ) ) {

	/**
	 * Schedule a recurring queue-health action, WooCommerce-style.
	 *
	 * @return void
	 */
	function wi_lead_mail_async_schedule_health_action() {
		if ( ! wi_lead_mail_async_should_defer() || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( 'wi_lead_mail_queue_health', array(), 'wi-lead-mail' ) ) {
			return;
		}
		as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, 5 * MINUTE_IN_SECONDS, 'wi_lead_mail_queue_health', array(), 'wi-lead-mail' );
	}
}
add_action( 'action_scheduler_init', 'wi_lead_mail_async_schedule_health_action' );

if ( ! function_exists( 'wi_lead_mail_async_run_health_action' ) ) {

	/**
	 * Recurring health action: record status and nudge the AS runner once.
	 *
	 * @return void
	 */
	function wi_lead_mail_async_run_health_action() {
		$status = wi_lead_mail_async_record_health_status();
		if ( ! empty( $status['pending'] ) ) {
			wi_lead_mail_async_run_queue_after_enqueue();
		}
	}
}
add_action( 'wi_lead_mail_queue_health', 'wi_lead_mail_async_run_health_action' );

if ( ! function_exists( 'wi_lead_mail_async_run_queue_after_enqueue' ) ) {

	/**
	 * Drain one AS batch after WI queued mail when host loopback/cron is unreliable.
	 *
	 * @return void
	 */
	function wi_lead_mail_async_run_queue_after_enqueue() {
		static $ran = false;

		if ( $ran || ! apply_filters( 'wi_lead_mail_async_run_queue_after_enqueue', true ) ) {
			return;
		}
		// Never block the participant's own registration response: draining the whole AS
		// queue here can take several seconds (SMTP handshake, other pending jobs) and was
		// measured to add ~10s to the live webinarignition_add_lead AJAX call, delaying the
		// browser redirect to the confirmation/live page. Action Scheduler already dispatches
		// its own non-blocking async runner on enqueue, so mail still goes out promptly; this
		// synchronous drain remains for other (non participant-facing) callers below.
		if ( wp_doing_ajax() && isset( $_POST['action'] ) ) {
			$doing_action = sanitize_key( wp_unslash( $_POST['action'] ) );
			if ( in_array( $doing_action, array( 'webinarignition_add_lead', 'webinarignition_add_lead_auto' ), true ) ) {
				return;
			}
		}
		if ( get_transient( 'wi_lead_mail_async_queue_drain_lock' ) ) {
			return;
		}
		$ran = true;
		set_transient( 'wi_lead_mail_async_queue_drain_lock', 1, MINUTE_IN_SECONDS );
		wi_lead_mail_async_run_queue_once();
		wi_lead_mail_async_record_health_status();
	}
}

if ( ! function_exists( 'wi_lead_mail_admin_notice_is_pending' ) ) {

	/**
	 * Whether an admin registration notice AS job is still pending.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 * @return bool
	 */
	function wi_lead_mail_admin_notice_is_pending( $type, $lead_id, $webinar_id ) {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return false;
		}
		$pending = as_get_scheduled_actions(
			array(
				'hook'   => 'wi_send_admin_registration_notice',
				'status' => 'pending',
				'args'   => array( sanitize_key( (string) $type ), (int) $lead_id, (int) $webinar_id ),
				'group'  => 'wi-lead-mail',
			),
			'ids'
		);
		return ! empty( $pending );
	}
}

if ( ! function_exists( 'wi_lead_mail_admin_notice_sent_transient_key' ) ) {

	/**
	 * Transient key after admin registration notice was sent for a lead.
	 *
	 * @param int $webinar_id Webinar ID.
	 * @param int $lead_id    Lead ID.
	 * @return string
	 */
	function wi_lead_mail_admin_notice_sent_transient_key( $webinar_id, $lead_id ) {
		return 'wi_admin_notice_sent_' . (int) $webinar_id . '_' . (int) $lead_id;
	}
}

if ( ! function_exists( 'wi_lead_mail_admin_notice_already_sent' ) ) {

	/**
	 * Whether admin registration notice was already sent for this lead (short TTL).
	 *
	 * @param int $webinar_id Webinar ID.
	 * @param int $lead_id    Lead ID.
	 * @return bool
	 */
	function wi_lead_mail_admin_notice_already_sent( $webinar_id, $lead_id ) {
		return (bool) get_transient( wi_lead_mail_admin_notice_sent_transient_key( $webinar_id, $lead_id ) );
	}
}

if ( ! function_exists( 'wi_lead_mail_dispatch_admin_registration_notice' ) ) {

	/**
	 * Queue admin registration notice on AS, flush queue, sync fallback if still pending.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 */
	function wi_lead_mail_dispatch_admin_registration_notice( $type, $lead_id, $webinar_id ) {
		$type       = sanitize_key( (string) $type );
		$lead_id    = (int) $lead_id;
		$webinar_id = (int) $webinar_id;
		if ( $lead_id <= 0 || $webinar_id <= 0 || ! in_array( $type, array( 'live', 'evergreen' ), true ) ) {
			return;
		}
		if ( ! wi_lead_mail_async_should_defer() ) {
			wi_lead_mail_send_admin_registration_notice( $type, $lead_id, $webinar_id );
			return;
		}
		if ( wi_lead_mail_async_schedule_admin_notice( $type, $lead_id, $webinar_id ) ) {
			return;
		}
		wi_lead_mail_send_admin_registration_notice( $type, $lead_id, $webinar_id );
	}
}

if ( ! function_exists( 'wi_lead_mail_async_run_admin_notice' ) ) {

	/**
	 * AS callback: send deferred admin registration notice.
	 *
	 * @param string $type       live|evergreen.
	 * @param int    $lead_id    Lead ID.
	 * @param int    $webinar_id Webinar ID.
	 */
	function wi_lead_mail_async_run_admin_notice( $type, $lead_id, $webinar_id ) {
		wi_lead_mail_send_admin_registration_notice( $type, $lead_id, $webinar_id );
	}
}
add_action( 'wi_send_admin_registration_notice', 'wi_lead_mail_async_run_admin_notice', 10, 3 );

if ( ! function_exists( 'wi_mail_heartbeat_due' ) ) {

	/**
	 * Whether the WI notification cron or AS mail queue has due work right now.
	 *
	 * Cheap pre-check before the heartbeat takes the per-interval lock and runs.
	 *
	 * @param int $now Current UNIX time.
	 * @return bool
	 */
	function wi_mail_heartbeat_due( $now ) {
		if ( function_exists( 'wp_next_scheduled' ) ) {
			$next = wp_next_scheduled( 'webinarignition_cron_hook' );
			if ( $next && $next <= $now ) {
				return true;
			}
		}
		if ( function_exists( 'as_get_scheduled_actions' ) && function_exists( 'as_get_datetime_object' ) && class_exists( 'ActionScheduler_Store' ) ) {
			$due = as_get_scheduled_actions(
				array(
					'group'        => 'wi-lead-mail',
					'status'       => ActionScheduler_Store::STATUS_PENDING,
					'date'         => as_get_datetime_object( $now ),
					'date_compare' => '<=',
					'per_page'     => 1,
				),
				'ids'
			);
			if ( ! empty( $due ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_mail_heartbeat_request_allowed' ) ) {

	/**
	 * Whether THIS request may carry the traffic heartbeat (background mail work).
	 *
	 * Tobias 2026-11-10: a request someone is waiting on must never pay for background work.
	 * A real page view is the place for the fallback. admin-ajax and REST are not: the QA poll,
	 * the editor and the live console are exactly where a host notices a slow answer, and AJAX is
	 * the bulk of all PHP requests on a busy install (measured on QA: 11.354 admin-ajax calls in
	 * one hour, and one admin-ajax round trip costs 1,4 to 2,7 s of bootstrap alone before any
	 * handler runs).
	 *
	 * Safety net: an install whose only traffic is AJAX still gets the work, but no more often
	 * than once per wi_mail_heartbeat_ajax_idle_sec (default 15 minutes). A site with real page
	 * views keeps running every minute, from the page views.
	 *
	 * @param string $context page|ajax|rest. Empty: detect from the current request.
	 * @return bool
	 */
	function wi_mail_heartbeat_request_allowed( $context = '' ) {
		if ( '' === $context ) {
			if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
				$context = 'ajax';
			} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				$context = 'rest';
			} else {
				$context = 'page';
			}
		}
		if ( ! in_array( $context, array( 'ajax', 'rest' ), true ) ) {
			return true;
		}

		$last = get_option( 'wi_mail_cron_last_run', array() );
		$ts   = ( is_array( $last ) && ! empty( $last['ts'] ) ) ? (int) $last['ts'] : 0;
		$idle = ( $ts > 0 ) ? max( 0, time() - $ts ) : PHP_INT_MAX;
		$max  = max( 60, (int) apply_filters( 'wi_mail_heartbeat_ajax_idle_sec', 900 ) );

		return (bool) apply_filters( 'wi_mail_heartbeat_request_allowed', ( $idle >= $max ), $context, $idle );
	}
}

if ( ! function_exists( 'wi_mail_traffic_heartbeat' ) ) {

	/**
	 * Server-agnostic mail heartbeat: drive the WI notification cron + AS mail queue
	 * from inbound traffic when the host has no system cron / blocked loopback.
	 *
	 * WooCommerce/WP-standard pattern: run due work in-process, throttled and bounded.
	 * No-op on hosts where a real cron already keeps the queue empty (e.g. Cloudways).
	 *
	 * @return void
	 */
	function wi_mail_traffic_heartbeat() {
		if ( ! apply_filters( 'wi_mail_heartbeat_enabled', true ) ) {
			return;
		}
		if ( function_exists( 'wi_mail_heartbeat_request_allowed' ) && ! wi_mail_heartbeat_request_allowed() ) {
			return;
		}
		if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}
		if ( function_exists( 'wi_mail_pulse_finish_response_early' ) ) {
			wi_mail_pulse_finish_response_early();
		}
		if ( function_exists( 'wi_mail_pulse_run' ) ) {
			wi_mail_pulse_run( 'traffic' );
		}
	}
}
// Runs on 'shutdown', not 'template_redirect'/'admin_init': admin_init also fires for every
// admin-ajax.php call, including a public registration submit — a visitor should never wait on
// a full reminder-cron round just because the host has no server cron yet. 'shutdown' runs after
// WordPress has already produced the response (and after fastcgi_finish_request() when the host
// supports it, see wi_mail_pulse_finish_response_early() in wi-mail-pulse.php), so the same
// traffic-driven fallback keeps working without costing the visitor any wait time.
add_action( 'shutdown', 'wi_mail_traffic_heartbeat', 5 );
