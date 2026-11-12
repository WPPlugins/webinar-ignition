<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_webinar_sandbox_smoke_hosts' ) ) {
	/**
	 * Approved Tobias smoke-test hosts only — never customer production.
	 *
	 * @return string[]
	 */
	function wi_webinar_sandbox_smoke_hosts() {
		$hosts = array(
			'wordpress-1301098-5039235.cloudwaysapps.com',
			'staging-9959-tobiasbconrad.wpcomstaging.com',
			'test-wi-on-asp.premiumasp.net',
			'litespeed-lightnode.webinarignition.com',
			'wi-on-apache.byethost7.com',
			'localhost',
			'127.0.0.1',
		);

		if ( defined( 'WI_WEBINAR_SANDBOX_ALLOWED_HOSTS' ) ) {
			$extra = WI_WEBINAR_SANDBOX_ALLOWED_HOSTS;
			$extra = is_array( $extra ) ? $extra : explode( ',', (string) $extra );
			$hosts = array_merge( $hosts, $extra );
		}

		$env_hosts = getenv( 'WI_WEBINAR_SANDBOX_ALLOWED_HOSTS' );
		if ( false !== $env_hosts && '' !== trim( (string) $env_hosts ) ) {
			$hosts = array_merge( $hosts, explode( ',', (string) $env_hosts ) );
		}

		return array_values( array_unique( array_filter( array_map( 'strtolower', array_map( 'trim', $hosts ) ) ) ) );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_is_smoke_site' ) ) {
	function wi_webinar_sandbox_is_smoke_site() {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';
		$is_smoke_host = in_array( $host, wi_webinar_sandbox_smoke_hosts(), true );

		return (bool) apply_filters( 'wi_webinar_sandbox_is_smoke_site', $is_smoke_host, $host );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_is_active' ) ) {
	/**
	 * @param object|null $webinar_data Campaign option object.
	 * @return bool
	 */
	function wi_webinar_sandbox_is_active( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		return ! empty( $webinar_data->wi_timing_sandbox ) && (int) $webinar_data->wi_timing_sandbox === 1;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_offset_defaults' ) ) {
	/**
	 * Smoke-host QA offsets — MAIL-6MIN (see wi-smoke-test-webinar-timing.mdc).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	function wi_webinar_sandbox_offset_defaults() {
		return array(
			1 => array( 'value' => 2, 'unit' => 'min', 'dir' => 'before', 'enabled' => 'on' ),
			2 => array( 'value' => 1, 'unit' => 'min', 'dir' => 'before', 'enabled' => 'on' ),
			3 => array( 'value' => 0, 'unit' => 'min', 'dir' => 'before', 'enabled' => 'on' ),
			4 => array( 'value' => 1, 'unit' => 'min', 'dir' => 'after', 'enabled' => 'on' ),
			5 => array( 'value' => 1, 'unit' => 'day', 'dir' => 'after', 'enabled' => 'on' ),
		);
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_live_lead_minutes' ) ) {
	/**
	 * @return int Minutes from now until sandbox live start.
	 */
	function wi_webinar_sandbox_live_lead_minutes() {
		$lead = 30;
		if ( defined( 'WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES' ) ) {
			$lead = (int) WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES;
		} else {
			$env = getenv( 'WI_WEBINAR_SANDBOX_LIVE_LEAD_MINUTES' );
			if ( false !== $env && '' !== trim( (string) $env ) ) {
				$lead = (int) $env;
			}
		}
		return max( 3, (int) apply_filters( 'wi_webinar_sandbox_live_lead_minutes', $lead ) );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_live_duration_minutes' ) ) {
	/**
	 * Smoke live session length — slots 4/5 anchor to live end (start + duration).
	 *
	 * @return int Minutes (default 1 for MAIL-6MIN chain; override via env for MAIL-35MIN extended).
	 */
	function wi_webinar_sandbox_live_duration_minutes() {
		$dur = 1;
		if ( defined( 'WI_WEBINAR_SANDBOX_LIVE_DURATION_MINUTES' ) ) {
			$dur = (int) WI_WEBINAR_SANDBOX_LIVE_DURATION_MINUTES;
		} else {
			$env = getenv( 'WI_WEBINAR_SANDBOX_LIVE_DURATION_MINUTES' );
			if ( false !== $env && '' !== trim( (string) $env ) ) {
				$dur = (int) $env;
			}
		}
		return max( 1, (int) apply_filters( 'wi_webinar_sandbox_live_duration_minutes', $dur ) );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_action_url_args' ) ) {
	/**
	 * @param int    $campaign_id Campaign ID.
	 * @param string $action_key  wi_sandbox_arm|wi_sandbox_disarm.
	 * @return array<string,string|int>
	 */
	function wi_webinar_sandbox_action_url_args( $campaign_id, $action_key ) {
		$args = array(
			$action_key => '1',
			'id'        => absint( $campaign_id ),
			'page'      => 'webinarignition-dashboard',
			'wi_editor' => '1',
			'wi_tab'    => 'tab8',
		);
		if ( ! empty( $_GET['wi_section'] ) ) {
			$section = sanitize_key( wp_unslash( $_GET['wi_section'] ) );
			if ( '' !== $section ) {
				$args['wi_section'] = $section;
			}
		}
		return $args;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_arm_url' ) ) {
	function wi_webinar_sandbox_arm_url( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$url         = add_query_arg(
			wi_webinar_sandbox_action_url_args( $campaign_id, 'wi_sandbox_arm' ),
			admin_url( 'admin.php' )
		);
		return wp_nonce_url( $url, 'wi_sandbox_arm_' . $campaign_id );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_disarm_url' ) ) {
	function wi_webinar_sandbox_disarm_url( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$url         = add_query_arg(
			wi_webinar_sandbox_action_url_args( $campaign_id, 'wi_sandbox_disarm' ),
			admin_url( 'admin.php' )
		);
		return wp_nonce_url( $url, 'wi_sandbox_disarm_' . $campaign_id );
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_apply_short_offsets' ) ) {
	/**
	 * @param object $webinar_data Campaign.
	 * @return object
	 */
	function wi_webinar_sandbox_apply_short_offsets( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return $webinar_data;
		}
		$defs = wi_webinar_sandbox_offset_defaults();
		for ( $num = 1; $num <= 5; $num++ ) {
			$def = isset( $defs[ $num ] ) ? $defs[ $num ] : $defs[2];
			$webinar_data->{"email_notiff_{$num}"}              = $def['enabled'];
			$webinar_data->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar_data->{"email_notiff_offset_value_{$num}"}  = (int) $def['value'];
			$webinar_data->{"email_notiff_offset_unit_{$num}"}   = $def['unit'];
			$webinar_data->{"email_notiff_offset_dir_{$num}"}    = $def['dir'];
			if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
				$webinar_data = wi_mail_notif_requeue_for_resend( $webinar_data, $num );
			} else {
				$webinar_data->{"email_notiff_status_{$num}"}     = 'queued';
				$webinar_data->{"email_notiff_sent_at_{$num}"}    = 0;
				$webinar_data->{"email_notiff_sent_count_{$num}"} = 0;
				$webinar_data->{"email_notiff_last_error_{$num}"} = '';
			}
		}
		return $webinar_data;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_restore_production_offsets' ) ) {
	/**
	 * Restore standard reminder offsets after smoke sandbox (1 day / 1 hour / after-live defaults).
	 *
	 * @param object $webinar_data Campaign.
	 * @return object
	 */
	function wi_webinar_sandbox_restore_production_offsets( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || ! function_exists( 'wi_mail_notif_offset_defaults' ) ) {
			return $webinar_data;
		}
		$defs = wi_mail_notif_offset_defaults();
		for ( $num = 1; $num <= 5; $num++ ) {
			$def = isset( $defs[ $num ] ) ? $defs[ $num ] : $defs[2];
			$webinar_data->{"email_notiff_{$num}"}               = $def['enabled'];
			$webinar_data->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar_data->{"email_notiff_offset_value_{$num}"}    = (int) $def['value'];
			$webinar_data->{"email_notiff_offset_unit_{$num}"}     = $def['unit'];
			$webinar_data->{"email_notiff_offset_dir_{$num}"}      = $def['dir'];
			if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
				$webinar_data = wi_mail_notif_requeue_for_resend( $webinar_data, $num );
			} else {
				$webinar_data->{"email_notiff_status_{$num}"}     = 'queued';
				$webinar_data->{"email_notiff_sent_at_{$num}"}    = 0;
				$webinar_data->{"email_notiff_sent_count_{$num}"} = 0;
				$webinar_data->{"email_notiff_last_error_{$num}"} = '';
			}
		}
		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar_data = wi_mail_notif_sync_offset_mode_dates( $webinar_data );
		}
		if ( function_exists( 'wi_mail_notif_apply_after_live_toggle_rules' ) ) {
			$webinar_data = wi_mail_notif_apply_after_live_toggle_rules( $webinar_data, $webinar_data );
		}
		return $webinar_data;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_arm_campaign' ) ) {
	/**
	 * Arm a live fixed-date campaign for fast cron-only reminder QA (~30 min window).
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return true|WP_Error
	 */
	function wi_webinar_sandbox_arm_campaign( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return new WP_Error( 'wi_sandbox_invalid', __( 'Invalid campaign.', 'webinar-ignition' ) );
		}
		if ( ! wi_webinar_sandbox_is_smoke_site() ) {
			return new WP_Error( 'wi_sandbox_host', __( 'Timing sandbox is only available on approved test sites.', 'webinar-ignition' ) );
		}
		$webinar_data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		if ( ! is_object( $webinar_data ) ) {
			return new WP_Error( 'wi_sandbox_missing', __( 'Campaign not found.', 'webinar-ignition' ) );
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return new WP_Error( 'wi_sandbox_evergreen', __( 'Timing sandbox applies to live fixed-date webinars only.', 'webinar-ignition' ) );
		}
		if ( ! class_exists( 'WiEventSchedule' ) ) {
			return new WP_Error( 'wi_sandbox_kernel', __( 'Event schedule helper is unavailable.', 'webinar-ignition' ) );
		}

		$tz_name  = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
		$dtz      = WiEventSchedule::make_dtz( $tz_name );
		$lead_min = wi_webinar_sandbox_live_lead_minutes();
		$dur_min  = wi_webinar_sandbox_live_duration_minutes();
		// MAIL-6MIN: need >=4 min live lead so Reg is ~2 min before Slot1 (T-2m).
		if ( 1 === (int) $dur_min ) {
			$lead_min = max( 4, (int) $lead_min );
		}
		$dt_live  = ( new DateTimeImmutable( 'now', $dtz ) )->modify( '+' . $lead_min . ' minutes' );

		for ( $num = 1; $num <= 5; $num++ ) {
			if ( function_exists( 'wi_mail_release_live_notif_claim' ) ) {
				wi_mail_release_live_notif_claim( $campaign_id, $num );
			}
			if ( function_exists( 'wi_mail_notif_tally_option_key' ) ) {
				delete_option( wi_mail_notif_tally_option_key( $campaign_id, $num ) );
			}
			if ( function_exists( 'wi_lead_mail_async_live_notif_finalize_defer_key' )
				&& function_exists( 'wi_lead_mail_async_finalize_defer_clear' )
			) {
				wi_lead_mail_async_finalize_defer_clear( wi_lead_mail_async_live_notif_finalize_defer_key( $campaign_id, $num ) );
			}
		}
		global $wpdb;
		// #A1451: escape before LIKE — an unescaped '_' is a single-character wildcard, so arming
		// the sandbox on campaign 1 also cleared the "already sent" marks of campaigns 12 and up.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'wi_lms_' . absint( $campaign_id ) . '_' ) . '%'
			)
		);

		$wi_event = WiEventSchedule::prepare_live_event(
			$dt_live->format( 'm-d-Y' ),
			$dt_live->format( 'H:i' ),
			$tz_name,
			$dur_min
		);
		// prepare_live_event() returns null when it cannot read the input (2026-11-07). The
		// values here are generated, so this cannot fire — but arming must never write a
		// campaign from a missing schedule.
		if ( ! is_array( $wi_event ) ) {
			return new WP_Error( 'wi_sandbox_schedule', __( 'Could not build the sandbox schedule.', 'webinar-ignition' ) );
		}

		$webinar_data->webinar_start_duration  = $dur_min;
		$webinar_data->webinar_date            = $wi_event['webinar_date'];
		$webinar_data->webinar_start_time      = $wi_event['webinar_start_time'];
		$webinar_data->webinar_event_start_gmt = $wi_event['webinar_event_start_gmt'];
		$webinar_data->webinar_timezone        = $wi_event['webinar_timezone'];
		$webinar_data->wi_timing_sandbox         = 1;
		$webinar_data->wi_timing_sandbox_armed_gmt = gmdate( 'Y-m-d H:i:s' );

		if ( ! wi_mail_notif_campaign_has_replay_video( $webinar_data ) ) {
			// QA needs a replay source the new guard recognises: on a LIVE campaign only
			// replay_video counts, so fake that (a YouTube URL is a live stream, not a replay).
			$webinar_data->replay_video = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
		}

		$webinar_data = wi_webinar_sandbox_apply_short_offsets( $webinar_data );
		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar_data = wi_mail_notif_sync_offset_mode_dates( $webinar_data );
		}
		if ( function_exists( 'wi_mail_notif_apply_after_live_toggle_rules' ) ) {
			$webinar_data = wi_mail_notif_apply_after_live_toggle_rules( $webinar_data, $webinar_data );
		}

		$webinar_data->wi_mail_renotify_pending = 'no';
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );

		if ( function_exists( 'wi_mail_notif_push_admin_notice' ) ) {
			wi_mail_notif_push_admin_notice(
				$campaign_id,
				sprintf(
					/* translators: 1: minutes until live, 2: live session length in minutes. */
					__( 'Timing sandbox armed: live in %1$d minutes, %2$d-minute session, five reminders on short offsets (cron path). Tab 8 times match delivery.', 'webinar-ignition' ),
					$lead_min,
					$dur_min
				)
			);
		}

		return true;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_disarm_campaign' ) ) {
	/**
	 * @param int $campaign_id Campaign ID.
	 * @return true|WP_Error
	 */
	function wi_webinar_sandbox_disarm_campaign( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$webinar_data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		if ( ! is_object( $webinar_data ) ) {
			return new WP_Error( 'wi_sandbox_missing', __( 'Campaign not found.', 'webinar-ignition' ) );
		}
		$webinar_data->wi_timing_sandbox = 0;
		unset( $webinar_data->wi_timing_sandbox_armed_gmt );
		$webinar_data = wi_webinar_sandbox_restore_production_offsets( $webinar_data );
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		return true;
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_handle_actions' ) ) {
	function wi_webinar_sandbox_handle_actions() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! wi_webinar_sandbox_is_smoke_site() ) {
			return;
		}

		if ( ! empty( $_GET['wi_sandbox_arm'] ) && ! empty( $_GET['id'] ) ) {
			$campaign_id = absint( wp_unslash( $_GET['id'] ) );
			check_admin_referer( 'wi_sandbox_arm_' . $campaign_id );
			$result = wi_webinar_sandbox_arm_campaign( $campaign_id );
			if ( is_wp_error( $result ) ) {
				set_transient( 'wi_webinar_sandbox_flash_' . get_current_user_id(), $result->get_error_message(), 60 );
			} else {
				set_transient( 'wi_webinar_sandbox_flash_' . get_current_user_id(), __( 'Timing sandbox armed.', 'webinar-ignition' ), 60 );
			}
		}

		if ( ! empty( $_GET['wi_sandbox_disarm'] ) && ! empty( $_GET['id'] ) ) {
			$campaign_id = absint( wp_unslash( $_GET['id'] ) );
			check_admin_referer( 'wi_sandbox_disarm_' . $campaign_id );
			wi_webinar_sandbox_disarm_campaign( $campaign_id );
			set_transient( 'wi_webinar_sandbox_flash_' . get_current_user_id(), __( 'Timing sandbox flag cleared.', 'webinar-ignition' ), 60 );
		}

		if ( ! empty( $_GET['wi_sandbox_arm'] ) || ! empty( $_GET['wi_sandbox_disarm'] ) ) {
			$redirect = remove_query_arg( array( 'wi_sandbox_arm', 'wi_sandbox_disarm', '_wpnonce' ) );
			if ( ! is_string( $redirect ) || '' === $redirect ) {
				$redirect = admin_url( 'admin.php?page=webinarignition-dashboard' );
			}
			if ( false === strpos( $redirect, 'wi_editor=1' ) ) {
				$redirect = add_query_arg( 'wi_editor', '1', $redirect );
			}
			if ( false === strpos( $redirect, 'wi_tab=' ) ) {
				$redirect = add_query_arg( 'wi_tab', 'tab8', $redirect );
			}
			wp_safe_redirect( $redirect ? $redirect : admin_url( 'admin.php?page=webinarignition-dashboard' ) );
			exit;
		}
	}
	add_action( 'admin_init', 'wi_webinar_sandbox_handle_actions' );
}

if ( ! function_exists( 'wi_webinar_sandbox_admin_flash_notice' ) ) {
	function wi_webinar_sandbox_admin_flash_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! wi_webinar_sandbox_is_smoke_site() ) {
			return;
		}
		$key = 'wi_webinar_sandbox_flash_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( ! is_string( $msg ) || '' === $msg ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}
	add_action( 'admin_notices', 'wi_webinar_sandbox_admin_flash_notice' );
}

if ( ! function_exists( 'wi_webinar_sandbox_render_tab8_panel' ) ) {
	/**
	 * @param object $webinar_data Campaign.
	 * @param int    $campaign_id Campaign ID.
	 */
	function wi_webinar_sandbox_render_tab8_panel( $webinar_data, $campaign_id ) {
		if ( ! wi_webinar_sandbox_is_smoke_site() || ! is_object( $webinar_data ) ) {
			return;
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return;
		}

		$campaign_id = absint( $campaign_id );
		$active      = wi_webinar_sandbox_is_active( $webinar_data );
		$lead_min    = wi_webinar_sandbox_live_lead_minutes();
		$dur_min     = wi_webinar_sandbox_live_duration_minutes();
		?>
		<div class="notice notice-info inline" style="margin: 12px 0 18px; padding: 12px 14px;">
			<p style="margin: 0 0 8px;">
				<strong><?php esc_html_e( 'Webinar timing sandbox (test sites only)', 'webinar-ignition' ); ?></strong>
			</p>
			<?php if ( $active ) : ?>
				<p style="margin: 0 0 8px;">
					<?php
					printf(
						/* translators: 1: minutes until live, 2: live session length. */
						esc_html__( 'Active: live in about %1$d minutes, %2$d-minute session. Smoke offsets 2m / 1m / at live / 1m after end / 1d (MAIL-6MIN). Tab 8 times match delivery.', 'webinar-ignition' ),
						(int) $lead_min,
						(int) $dur_min
					);
					?>
				</p>
				<a href="<?php echo esc_url( wi_webinar_sandbox_disarm_url( $campaign_id ) ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Restore standard timing (1 day / 1 hour)', 'webinar-ignition' ); ?>
				</a>
			<?php else : ?>
				<p style="margin: 0 0 8px;">
					<?php
					printf(
						/* translators: 1: minutes until live, 2: live session length. */
						esc_html__( 'Arm for smoke matrix: live in ~%1$d min, %2$d-min session, offsets 2m / 1m / at live / 1m+1d after end (MAIL-6MIN). Full reminder chain ~6 min. Cron only.', 'webinar-ignition' ),
						(int) $lead_min,
						(int) $dur_min
					);
					?>
				</p>
				<a href="<?php echo esc_url( wi_webinar_sandbox_arm_url( $campaign_id ) ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Arm timing sandbox (~6 min MAIL-6MIN)', 'webinar-ignition' ); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}
}

if ( ! function_exists( 'wi_webinar_sandbox_mail_dispatch_grace_sec' ) ) {
	/**
	 * Widen reminder send window on smoke hosts (slow shared cron, slot 4 Replay).
	 *
	 * @param int    $grace_sec     Seconds after scheduled send time.
	 * @param int    $campaign_id   Campaign ID.
	 * @param int    $num           Slot 1-5.
	 * @param object $webinar_data  Campaign.
	 * @param int    $lead_sec      abs(live_ts - notif_ts).
	 * @return int
	 */
	function wi_webinar_sandbox_mail_dispatch_grace_sec( $grace_sec, $campaign_id, $num, $webinar_data, $lead_sec ) {
		unset( $campaign_id, $num, $lead_sec );
		if ( ! wi_webinar_sandbox_is_smoke_site() || ! wi_webinar_sandbox_is_active( $webinar_data ) ) {
			return $grace_sec;
		}
		$floor = 20 * MINUTE_IN_SECONDS;
		return max( (int) $grace_sec, $floor );
	}
}
add_filter( 'wi_mail_notif_dispatch_grace_sec', 'wi_webinar_sandbox_mail_dispatch_grace_sec', 10, 5 );
