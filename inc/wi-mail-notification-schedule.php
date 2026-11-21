<?php
/**
 * Flexible notification offsets + admin UI helpers (Stage 2).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wi_mail_notif_slot_key( $num ) {
	$map = array( 1 => 'daybefore', 2 => 'hourbefore', 3 => 'live', 4 => 'hourafter', 5 => 'dayafter' );
	return isset( $map[ (int) $num ] ) ? $map[ (int) $num ] : '';
}

function wi_mail_notif_offset_defaults() {
	return array(
		1 => array( 'value' => 1, 'unit' => 'day', 'dir' => 'before', 'enabled' => 'on' ),
		2 => array( 'value' => 1, 'unit' => 'hour', 'dir' => 'before', 'enabled' => 'on' ),
		3 => array( 'value' => 0, 'unit' => 'hour', 'dir' => 'before', 'enabled' => 'on' ),
		4 => array( 'value' => 1, 'unit' => 'hour', 'dir' => 'after', 'enabled' => 'off' ),
		5 => array( 'value' => 1, 'unit' => 'day', 'dir' => 'after', 'enabled' => 'off' ),
	);
}

/**
 * Whether the campaign really has a replay recording source.
 *
 * LIVE: only `replay_video` counts — a live stream source (100ms/embed/YouTube) is NOT a
 * replay, and without a recording the room can only show the closed/end page.
 * EVERGREEN/Auto: the room plays whichever recording source is set (iframe, MP4, YouTube),
 * so every one of them counts.
 *
 * Deliberately self-contained: wi_room_replay_has_video() is only loaded on frontend
 * requests, so this must not depend on it (it runs in admin and cron too).
 *
 * @param object|null $webinar_data Campaign option object.
 * @return bool
 */
function wi_mail_notif_campaign_has_replay_video( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}

	$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );

	if ( $is_auto ) {
		// The room renders exactly the source the toggle selects (see
		// inc/lp/partials/webinar_page/webinar-video.php): youtube → webinar_youtube_url,
		// iframe → webinar_iframe_source, default → auto_video_url / auto_video_url2.
		$toggle = isset( $webinar_data->webinar_source_toggle ) ? strtolower( trim( (string) $webinar_data->webinar_source_toggle ) ) : 'default';
		if ( 'youtube' === $toggle ) {
			$fields = array( 'webinar_youtube_url' );
		} elseif ( 'iframe' === $toggle ) {
			$fields = array( 'webinar_iframe_source' );
		} else {
			$fields = array( 'auto_video_url', 'auto_video_url2' );
		}
		foreach ( $fields as $key ) {
			if ( isset( $webinar_data->$key ) && '' !== trim( (string) $webinar_data->$key ) ) {
				return true;
			}
		}
		return false;
	}

	$replay = isset( $webinar_data->replay_video ) ? trim( (string) $webinar_data->replay_video ) : '';
	return '' !== $replay;
}

/**
 * Whether a reminder slot sends AFTER the webinar (its room link would need a replay).
 *
 * @param object   $webinar_data Campaign.
 * @param int      $num          Slot 1-5.
 * @param int|null $send_ts      Unix send time (default: now).
 * @return bool
 */
function wi_mail_notif_slot_sends_after_live( $webinar_data, $num, $send_ts = 0 ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		$off = function_exists( 'wi_mail_notif_get_offset' ) ? wi_mail_notif_get_offset( $webinar_data, $num ) : array( 'dir' => 'before' );
		return ( isset( $off['dir'] ) && 'after' === $off['dir'] );
	}
	$end = 0;
	if ( function_exists( 'wi_auto_close_live_end_unix' ) ) {
		$end = (int) wi_auto_close_live_end_unix( $webinar_data );
	}
	if ( $end < 1 && class_exists( 'WiEventSchedule' ) ) {
		$start = WiEventSchedule::from_campaign_live( $webinar_data );
		if ( $start ) {
			$dur = isset( $webinar_data->webinar_start_duration ) ? max( 1, (int) $webinar_data->webinar_start_duration ) : 60;
			$end = $start->getTimestamp() + ( $dur * 60 );
		}
	}
	if ( $end < 1 ) {
		return false;
	}
	$now = $send_ts > 0 ? (int) $send_ts : time();
	return $now >= $end;
}

/**
 * Whether a slot's stored body actually uses the webinar room link.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot 1-5.
 * @return bool
 */
function wi_mail_notif_slot_body_uses_room_link( $webinar_data, $num ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$num  = (int) $num;
	$body = isset( $webinar_data->{"email_notiff_body_{$num}"} ) ? (string) $webinar_data->{"email_notiff_body_{$num}"} : '';
	if ( '' === $body ) {
		return false;
	}
	if ( false !== strpos( $body, '{WEBINARURL}' ) ) {
		return true;
	}
	return (bool) preg_match( '/\{LINK(?::[^}]*)?\}/', $body );
}

/**
 * True when a reminder would send participants to the room after the webinar while the room is
 * not in a usable state. Such a mail must not go out.
 *
 * @param object   $webinar_data Campaign.
 * @param int      $num          Slot 1-5.
 * @param int|null $send_ts      Unix send time (default: now).
 * @return bool
 */
function wi_mail_notif_room_link_without_replay( $webinar_data, $num, $send_ts = 0 ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	if ( ! wi_mail_notif_slot_body_uses_room_link( $webinar_data, $num ) ) {
		return false;
	}
	if ( ! wi_mail_notif_slot_sends_after_live( $webinar_data, $num, $send_ts ) ) {
		return false;
	}

	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		// Evergreen: the room plays the recording per lead; without a source it cannot.
		return ! wi_mail_notif_campaign_has_replay_video( $webinar_data );
	}

	// Live: a room that is currently live/countdown/replay serves a working link. Once the
	// webinar has ended the room is closed (or empty) — the link would land on the
	// closed/end page, so the mail must not go out. A recording alone is not enough; the
	// room has to be switched to replay first (the save path does that when a source appears).
	$switch = isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
	if ( in_array( $switch, array( 'live', 'countdown', 'replay' ), true ) ) {
		return false;
	}
	return true;
}

/**
 * Apply after-live reminder toggle rules when saving a campaign (edit path only).
 *
 * Rules (from plan after-live_reminder_toggles):
 * - Create:                  4/5 stay 'off' (set in create dataArray, not here).
 * - Video removed:           4/5 forced 'off'.
 * - Video added first time:  4/5 auto 'on'.
 * - Date / other changes:    no touch — keep admin's choice from POST / old data.
 *
 * @param object      $object        New campaign object being saved.
 * @param object|null $old_data      Previous campaign data (before save).
 * @return object
 */
function wi_mail_notif_apply_after_live_toggle_rules( $object, $old_data ) {
	if ( ! is_object( $object ) ) {
		return $object;
	}

	$had_replay = is_object( $old_data ) && wi_mail_notif_campaign_has_replay_video( $old_data );
	$has_replay = wi_mail_notif_campaign_has_replay_video( $object );

	// #A1130: reminders #4/#5 configured as pre-live reminders (dir=before, e.g. the AI
	// "5 mails before" frame) are not replay reminders — the replay-video auto-toggle
	// must not flip their on/off state.
	$slot4_is_before = isset( $object->email_notiff_offset_dir_4 ) && 'before' === $object->email_notiff_offset_dir_4;
	$slot5_is_before = isset( $object->email_notiff_offset_dir_5 ) && 'before' === $object->email_notiff_offset_dir_5;

	if ( $had_replay && ! $has_replay ) {
		if ( ! $slot4_is_before ) {
			$object->email_notiff_4 = 'off';
		}
		if ( ! $slot5_is_before ) {
			$object->email_notiff_5 = 'off';
		}
	} elseif ( ! $had_replay && $has_replay ) {
		if ( ! $slot4_is_before ) {
			$object->email_notiff_4 = 'on';
		}
		if ( ! $slot5_is_before ) {
			$object->email_notiff_5 = 'on';
		}
	}
	// Transition unchanged (both true or both false): preserve POST/old toggle.

	// Global rule (Tobias 2026-09-12): every slot that sends AFTER the webinar and links the
	// room needs a replay source. Without one it stays off — the room can only show the
	// closed/end page, and a replay-wanting recipient must never land there.
	if ( ! $has_replay ) {
		for ( $num = 1; $num <= 5; $num++ ) {
			$key = "email_notiff_{$num}";
			if ( ! isset( $object->$key ) ) {
				continue;
			}
			$off = function_exists( 'wi_mail_notif_get_offset' ) ? wi_mail_notif_get_offset( $object, $num ) : array( 'dir' => 'before' );
			$dir = isset( $off['dir'] ) ? (string) $off['dir'] : '';
			if ( 'after' === $dir && function_exists( 'wi_mail_notif_slot_body_uses_room_link' ) && wi_mail_notif_slot_body_uses_room_link( $object, $num ) ) {
				$object->$key = 'off';
			}
		}
	}

	return $object;
}

/**
 * Whether reminder #3 is effectively scheduled AT the live start (offset value 0, or
 * legacy dir='at'). Only then should the adaptive early-send window (#A1130) apply —
 * a #3 slot deliberately scheduled e.g. 1 hour before live should fire on schedule like
 * any other slot, not up to 15 minutes early.
 *
 * @param object $webinar_data Campaign.
 * @return bool
 */
function wi_mail_notif_slot3_is_at_live( $webinar_data ) {
	$off = wi_mail_notif_get_offset( $webinar_data, 3 );
	return 'at' === $off['dir'] || 0 === (int) $off['value'];
}

function wi_mail_notif_get_offset( $webinar_data, $num ) {
	$defaults = wi_mail_notif_offset_defaults();
	$num      = (int) $num;
	$base     = isset( $defaults[ $num ] ) ? $defaults[ $num ] : $defaults[2];
	$value = isset( $webinar_data->{"email_notiff_offset_value_{$num}"} ) ? (int) $webinar_data->{"email_notiff_offset_value_{$num}"} : (int) $base['value'];
	$unit  = isset( $webinar_data->{"email_notiff_offset_unit_{$num}"} ) ? sanitize_key( (string) $webinar_data->{"email_notiff_offset_unit_{$num}"} ) : $base['unit'];
	$dir   = isset( $webinar_data->{"email_notiff_offset_dir_{$num}"} ) ? sanitize_key( (string) $webinar_data->{"email_notiff_offset_dir_{$num}"} ) : $base['dir'];
	$enabled = isset( $webinar_data->{"email_notiff_enabled_{$num}"} ) ? sanitize_key( (string) $webinar_data->{"email_notiff_enabled_{$num}"} ) : $base['enabled'];
	if ( ! in_array( $unit, array( 'min', 'hour', 'day' ), true ) ) { $unit = $base['unit']; }
	if ( ! in_array( $dir, array( 'before', 'after', 'at' ), true ) ) { $dir = $base['dir']; }
	if ( ! in_array( $enabled, array( 'on', 'off' ), true ) ) { $enabled = $base['enabled']; }
	return array( 'value' => max( 0, $value ), 'unit' => $unit, 'dir' => $dir, 'enabled' => $enabled );
}

function wi_mail_notif_get_offset_for_ui( $webinar_data, $num ) {
	$off = wi_mail_notif_get_offset( $webinar_data, $num );
	$num = (int) $num;
	if ( 3 === $num && 'at' === $off['dir'] ) {
		return array( 'value' => 0, 'unit' => 'min', 'dir' => 'before', 'enabled' => $off['enabled'] );
	}
	if ( 'at' === $off['dir'] ) {
		$off['dir'] = 'before'; $off['value'] = 0; $off['unit'] = 'min';
	}
	return $off;
}

function wi_mail_notif_get_schedule_mode( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) || $num < 1 || $num > 5 ) { return 'offset'; }
	$key = "email_notiff_schedule_mode_{$num}";
	if ( isset( $webinar_data->$key ) ) {
		$mode = sanitize_key( (string) $webinar_data->$key );
		if ( in_array( $mode, array( 'offset', 'manual' ), true ) ) { return $mode; }
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) { return 'offset'; }
	if ( ! class_exists( 'WiEventSchedule' ) || empty( $webinar_data->webinar_date ) || empty( $webinar_data->webinar_start_time ) ) { return 'offset'; }
	$duration = isset( $webinar_data->webinar_start_duration ) ? (int) $webinar_data->webinar_start_duration : 60;
	$iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
	$dt_live = WiEventSchedule::parse_local( $webinar_data->webinar_date, $webinar_data->webinar_start_time, $iana );
	if ( ! $dt_live instanceof DateTimeImmutable ) { return 'offset'; }
	$dtz = WiEventSchedule::make_dtz( $iana );
	return wi_mail_notif_slot_is_manual( $webinar_data, $num, $dt_live, $duration, $dtz ) ? 'manual' : 'offset';
}

function wi_mail_notif_is_manual_mode( $webinar_data, $num ) {
	return 'manual' === wi_mail_notif_get_schedule_mode( $webinar_data, $num );
}

function wi_mail_notif_accordion_meta( $webinar_data, $num ) {
	$num = (int) $num;
	$suffix = wi_mail_notif_accordion_title_suffix( $webinar_data, $num );
	/* translators: %1$d: reminder number, %2$s: reminder suffix */
	$title  = sprintf( __( 'Reminder #%1$d: %2$s', 'webinar-ignition' ), $num, $suffix );
	if ( wi_mail_notif_is_manual_mode( $webinar_data, $num ) ) {
		$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
		$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
		$subtitle = ( $date && $time ) ? trim( $date . ' ' . $time ) : __( 'Custom date and time', 'webinar-ignition' );
	} else {
		/* translators: %s: trigger label */
		$subtitle = sprintf( __( 'Relative to live start: %s', 'webinar-ignition' ), wi_mail_notif_trigger_label( $webinar_data, $num ) );
	}
	// #E-017 (2026-07-29): use the one shared read-truth (see wi_mail_notif_slot_is_enabled()
	// above) instead of this function's own raw 'off' compare — that raw compare only matches
	// what LIVE campaigns do; on EVERGREEN an empty slot never sends, so the accordion was
	// showing "enabled" (open, active-looking) for reminders that will never go out.
	$disabled = function_exists( 'wi_mail_notif_slot_is_enabled' )
		? ! wi_mail_notif_slot_is_enabled( $webinar_data, $num )
		: ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} );
	// #E-022 (2026-07-30): #4/#5 are the only slots this house ever turns off on its own
	// (no replay video yet — see wi_mail_notif_apply_after_live_toggle_rules()). A host
	// should see WHY, not just find a collapsed toggle with no explanation.
	if ( $disabled && in_array( $num, array( 4, 5 ), true ) && ! wi_mail_notif_campaign_has_replay_video( $webinar_data ) ) {
		$subtitle = trim( $subtitle ) . ' — ' . __( 'off because no replay video is set yet. Add one on the Video tab to turn this on automatically.', 'webinar-ignition' );
	}
	return array( 'title' => $title, 'subtitle' => $subtitle, 'disabled' => $disabled );
}

function wi_mail_notif_sync_offset_mode_dates( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) ) { return $webinar_data; }
	if ( ! class_exists( 'WiEventSchedule' ) || empty( $webinar_data->webinar_date ) || empty( $webinar_data->webinar_start_time ) ) { return $webinar_data; }
	$duration = isset( $webinar_data->webinar_start_duration ) ? (int) $webinar_data->webinar_start_duration : 60;
	$iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
	$dt_live = WiEventSchedule::parse_local( $webinar_data->webinar_date, $webinar_data->webinar_start_time, $iana );
	if ( ! $dt_live instanceof DateTimeImmutable ) { return $webinar_data; }
	$dtz = WiEventSchedule::make_dtz( $iana );
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( 'offset' !== wi_mail_notif_get_schedule_mode( $webinar_data, $num ) ) { continue; }
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'off' === $webinar_data->{"email_notiff_{$num}"} ) { continue; }
		$dt = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data )->setTimezone( $dtz );
		$webinar_data->{"email_notiff_date_{$num}"} = $dt->format( 'm-d-Y' );
		$webinar_data->{"email_notiff_time_{$num}"} = $dt->format( 'H:i' );
	}
	return $webinar_data;
}

function wi_mail_notif_sanitize_offset_post( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) { return $webinar_data; }
	for ( $num = 1; $num <= 5; $num++ ) {
		$vk = "email_notiff_offset_value_{$num}"; $uk = "email_notiff_offset_unit_{$num}";
		$dk = "email_notiff_offset_dir_{$num}"; $mk = "email_notiff_schedule_mode_{$num}";
		if ( isset( $webinar_data->$vk ) ) { $webinar_data->$vk = max( 0, (int) $webinar_data->$vk ); }
		if ( isset( $webinar_data->$uk ) ) {
			$u = sanitize_key( (string) $webinar_data->$uk );
			$webinar_data->$uk = in_array( $u, array( 'min', 'hour', 'day' ), true ) ? $u : 'hour';
		}
		if ( isset( $webinar_data->$dk ) ) {
			$d = sanitize_key( (string) $webinar_data->$dk );
			$webinar_data->$dk = in_array( $d, array( 'before', 'after' ), true ) ? $d : 'before';
		}
		if ( isset( $webinar_data->$mk ) ) {
			$m = sanitize_key( (string) $webinar_data->$mk );
			$webinar_data->$mk = in_array( $m, array( 'offset', 'manual' ), true ) ? $m : 'offset';
		}
	}
	return $webinar_data;
}

function wi_mail_notif_render_eg_offset_controls( $app_id, $num, $webinar_data ) {
	$num = (int) $num;
	$off = wi_mail_notif_get_offset_for_ui( $webinar_data, $num );
	?>
	<div class="wi-mail-notif-offset-block wi-mail-notif-offset-block-<?php echo esc_attr( (string) $num ); ?>" data-wi-slot="<?php echo esc_attr( (string) $num ); ?>">
		<?php
		webinarignition_display_field(
			$app_id,
			(string) $off['value'],
			/* translators: How long before or after the live start this email is sent (a number). */
			esc_html__( 'Offset amount', 'webinar-ignition' ),
			'email_notiff_offset_value_' . $num,
			esc_html__( 'How long before or after the participant\'s chosen start time this reminder should go out.', 'webinar-ignition' ),
			'0'
		);
		webinarignition_display_option(
			$app_id,
			$off['unit'],
			/* translators: The time unit of the offset: minutes, hours or days. */
			esc_html__( 'Offset unit', 'webinar-ignition' ),
			'email_notiff_offset_unit_' . $num,
			'',
			esc_html__( 'Minutes', 'webinar-ignition' ) . ' [min], ' . esc_html__( 'Hours', 'webinar-ignition' ) . ' [hour], ' . esc_html__( 'Days', 'webinar-ignition' ) . ' [day]'
		);
		webinarignition_display_option(
			$app_id,
			$off['dir'],
			/* translators: Whether the email is sent before or after the live start. */
			esc_html__( 'Offset direction', 'webinar-ignition' ),
			'email_notiff_offset_dir_' . $num,
			'',
			esc_html__( 'Before live', 'webinar-ignition' ) . ' [before], ' . esc_html__( 'After live', 'webinar-ignition' ) . ' [after]'
		);
		?>
	</div>
	<?php
}

function wi_mail_notif_render_schedule_controls( $app_id, $num, $webinar_data ) {
	$num = (int) $num;
	$mode = wi_mail_notif_get_schedule_mode( $webinar_data, $num );
	$off = wi_mail_notif_get_offset_for_ui( $webinar_data, $num );
	$offset_style = ( 'manual' === $mode ) ? 'display:none;' : '';
	?>
	<div class="editSection wi-mail-notif-schedule-mode" data-wi-slot="<?php echo esc_attr( (string) $num ); ?>">
		<?php webinarignition_display_option( $app_id, $mode, esc_html__( 'Schedule by', 'webinar-ignition' ), 'email_notiff_schedule_mode_' . $num, esc_html__( 'Relative to the live webinar start, or a fixed date and time.', 'webinar-ignition' ), esc_html__( 'Offset from live start', 'webinar-ignition' ) . ' [offset], ' . esc_html__( 'Custom date & time', 'webinar-ignition' ) . ' [manual]' ); ?>
	</div>
	<div class="wi-mail-notif-offset-block wi-mail-notif-offset-block-<?php echo esc_attr( (string) $num ); ?>" data-wi-slot="<?php echo esc_attr( (string) $num ); ?>" style="<?php echo esc_attr( $offset_style ); ?>">
		<?php
		webinarignition_display_field( $app_id, (string) $off['value'], esc_html__( 'Offset amount', 'webinar-ignition' ), 'email_notiff_offset_value_' . $num, esc_html__( 'How long before or after the live start this reminder should go out.', 'webinar-ignition' ), '0' );
		webinarignition_display_option( $app_id, $off['unit'], esc_html__( 'Offset unit', 'webinar-ignition' ), 'email_notiff_offset_unit_' . $num, '', esc_html__( 'Minutes', 'webinar-ignition' ) . ' [min], ' . esc_html__( 'Hours', 'webinar-ignition' ) . ' [hour], ' . esc_html__( 'Days', 'webinar-ignition' ) . ' [day]' );
		webinarignition_display_option( $app_id, $off['dir'], esc_html__( 'Offset direction', 'webinar-ignition' ), 'email_notiff_offset_dir_' . $num, '', esc_html__( 'Before live', 'webinar-ignition' ) . ' [before], ' . esc_html__( 'After live', 'webinar-ignition' ) . ' [after]' );
		?>
	</div>
	<?php
}

function wi_mail_notif_render_tab8_slot_schedule_section( $app_id, $num, $webinar_data, $webinar_date_format ) {
	$num = (int) $num;
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		wi_mail_notif_render_eg_offset_controls( $app_id, $num, $webinar_data );
		return;
	}
	$mode = wi_mail_notif_get_schedule_mode( $webinar_data, $num );
	$manual_style = ( 'manual' === $mode ) ? '' : 'display:none;';
	wi_mail_notif_render_schedule_controls( $app_id, $num, $webinar_data );
	?>
	<div class="wi-mail-notif-manual-block wi-mail-notif-manual-block-<?php echo esc_attr( (string) $num ); ?>" data-wi-slot="<?php echo esc_attr( (string) $num ); ?>" style="<?php echo esc_attr( $manual_style ); ?>">
		<?php
		webinarignition_display_date_picker( $app_id, $webinar_data->{"email_notiff_date_{$num}"}, 'm-d-Y', esc_html__( 'Scheduled Date', 'webinar-ignition' ), 'email_notiff_date_' . $num, esc_html__( 'This is the date on which this email is sent out.', 'webinar-ignition' ), esc_html__( 'Scheduled Date...', 'webinar-ignition' ), $webinar_date_format );
		webinarignition_display_time_picker( $app_id, $webinar_data->{"email_notiff_time_{$num}"}, esc_html__( 'Scheduled Time', 'webinar-ignition' ), 'email_notiff_time_' . $num, esc_html__( 'Time this email is sent on the date above.', 'webinar-ignition' ), '', $webinar_data );
		webinarignition_display_option( $app_id, isset( $webinar_data->{"email_notiff_status_{$num}"} ) && '' !== $webinar_data->{"email_notiff_status_{$num}"} ? $webinar_data->{"email_notiff_status_{$num}"} : 'queued', esc_html__( 'Status Of Email', 'webinar-ignition' ), 'email_notiff_status_' . $num, esc_html__( 'Set to Queued and save to send or resend when the scheduled reminder time is reached (including after the webinar, e.g. replay).', 'webinar-ignition' ), esc_html__( 'Queued', 'webinar-ignition' ) . ' [queued], ' . esc_html__( 'Sent', 'webinar-ignition' ) . ' [sent], ' . esc_html__( 'Failed', 'webinar-ignition' ) . ' [failed]' );
		?>
	</div>
	<?php
	wi_mail_notif_render_slot_admin_meta( $app_id, $num, $webinar_data );
}

/**
 * Campaign webinar duration in minutes (evergreen MP4 length or live duration).
 *
 * @param object|null $webinar_data Campaign data.
 * @return int
 */
function wi_mail_notif_campaign_duration_minutes( $webinar_data ) {
	$duration = 60;
	if ( is_object( $webinar_data ) ) {
		if ( isset( $webinar_data->auto_video_length ) && (int) $webinar_data->auto_video_length > 0 ) {
			$duration = (int) $webinar_data->auto_video_length;
		} elseif ( isset( $webinar_data->webinar_start_duration ) && (int) $webinar_data->webinar_start_duration > 0 ) {
			$duration = (int) $webinar_data->webinar_start_duration;
		}
	}
	return max( 1, $duration );
}

if ( ! function_exists( 'wi_mail_notif_slot_is_enabled' ) ) {
	/**
	 * One read truth for "will reminder slot N actually go out?" (#E-013, 2026-07-29).
	 *
	 * The flag 'email_notiff_N' carries THREE states, because tab8.php only ever writes 'on'
	 * or 'off' for a slot the host touched and leaves the rest empty, while the agent's
	 * capability kernel (apply_reminder_slots) always writes both explicitly. Empty then means
	 * the OPPOSITE thing depending on campaign type, and both senders were measured on staging:
	 *
	 *  - LIVE: the cron gates on isset() && != 'off' (schedule_email_live.php:112/133), so an
	 *    EMPTY slot SENDS. Proof on campaigns 90/95/106/136 — the empty slots carry status
	 *    'failed' (the cron reached them), the 'off' slots still sit untouched on 'queued'.
	 *  - EVERGREEN: sending is decided per lead at registration and requires exactly 'on'
	 *    (wi_mail_notif_eg_lead_check_columns_at_registration marks anything else 'skipped',
	 *    wi_mail_notif_eg_immediate_sync_slot skips it) — so an EMPTY slot NEVER sends.
	 *
	 * Every reader that wants to tell a host how many reminders are live must ask this, not
	 * invent its own comparison: reading a field more strictly than the code that acts on it is
	 * exactly what #E-008 and #E-010 were. This reports what the sender WILL DO; it deliberately
	 * does not look at email_notiff_status_N (already sent / failed) or at whether a body was
	 * written — "is it enabled" and "is it still due" are different questions.
	 *
	 * Raw compare on purpose (no trim): both senders compare the raw stored value, so ' off '
	 * counts as enabled for a live campaign there, and this must not disagree with them.
	 *
	 * @param object|null $webinar_data Campaign data object.
	 * @param int         $num          Slot number 1-5.
	 * @param bool|null   $is_evergreen Optional override; derived from webinar_date when null.
	 * @return bool True when this slot will actually be sent.
	 */
	function wi_mail_notif_slot_is_enabled( $webinar_data, $num, $is_evergreen = null ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$num = (int) $num;
		if ( $num < 1 || $num > 5 ) {
			return false;
		}
		$key = 'email_notiff_' . $num;
		if ( ! isset( $webinar_data->$key ) ) {
			return false;
		}
		$value = (string) $webinar_data->$key;
		if ( null === $is_evergreen ) {
			$date         = isset( $webinar_data->webinar_date ) ? strtoupper( trim( (string) $webinar_data->webinar_date ) ) : '';
			$is_evergreen = ( 'AUTO' === $date );
		}
		return $is_evergreen ? ( 'on' === $value ) : ( 'off' !== $value );
	}
}

if ( ! function_exists( 'wi_mail_notif_enabled_slot_count' ) ) {
	/**
	 * How many reminder slots will actually go out (#E-013). Companion to
	 * wi_mail_notif_slot_is_enabled() — see there for why empty means different things per type.
	 *
	 * @param object|null $webinar_data Campaign data object.
	 * @param bool|null   $is_evergreen Optional override; derived from webinar_date when null.
	 * @return int 0-5.
	 */
	function wi_mail_notif_enabled_slot_count( $webinar_data, $is_evergreen = null ) {
		$count = 0;
		for ( $num = 1; $num <= 5; $num++ ) {
			if ( wi_mail_notif_slot_is_enabled( $webinar_data, $num, $is_evergreen ) ) {
				$count++;
			}
		}
		return $count;
	}
}

/**
 * Whether an evergreen lead's live start is immediate (within grace window).
 *
 * @param DateTimeImmutable $dt_live   Live start in lead TZ.
 * @param int               $grace_min Minutes into the future treated as immediate.
 * @param string|null       $tz_name   Optional IANA TZ override.
 * @return bool
 */
function wi_mail_notif_is_immediate_start( DateTimeImmutable $dt_live, $grace_min = 5, $tz_name = null ) {
	$grace_min = max( 0, (int) $grace_min );
	try {
		if ( null !== $tz_name && '' !== trim( (string) $tz_name ) ) {
			$tz_raw = function_exists( 'wi_notif_validate_lead_tz' ) ? wi_notif_validate_lead_tz( $tz_name ) : trim( (string) $tz_name );
			$tz     = new DateTimeZone( $tz_raw );
		} else {
			$tz = $dt_live->getTimezone();
		}
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( 'UTC' );
	}
	$now       = new DateTimeImmutable( 'now', $tz );
	$threshold = $now->modify( '+' . $grace_min . ' minutes' );
	return $dt_live <= $threshold;
}

/**
 * Evergreen lead check columns at registration (skip impossible / disabled slots).
 *
 * @param DateTimeImmutable $dt_live      Live start anchor in lead TZ.
 * @param object|null       $webinar_data Campaign data.
 * @param int|null          $now_ts       Unix now (default: now in lead TZ).
 * @return array<string,string>
 */
function wi_mail_notif_eg_lead_check_columns_at_registration( DateTimeImmutable $dt_live, $webinar_data = null, $now_ts = null ) {
	$cols = array(
		'date_1_day_before_check'    => '',
		'date_1_hour_before_check'   => '',
		'date_picked_and_live_check' => '',
		'date_after_live_check'      => '',
		'date_1_day_after_check'     => '',
	);
	if ( ! is_object( $webinar_data ) ) {
		return $cols;
	}
	$duration = wi_mail_notif_campaign_duration_minutes( $webinar_data );
	$live_ts  = $dt_live->getTimestamp();
	if ( null === $now_ts ) {
		$now_ts = ( new DateTimeImmutable( 'now', $dt_live->getTimezone() ) )->getTimestamp();
	} else {
		$now_ts = (int) $now_ts;
	}
	for ( $num = 1; $num <= 5; $num++ ) {
		$check_col = function_exists( 'wi_notif_registry_eg_check_col' ) ? wi_notif_registry_eg_check_col( $num ) : '';
		if ( '' === $check_col || ! isset( $cols[ $check_col ] ) ) {
			continue;
		}
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'on' !== $webinar_data->{"email_notiff_{$num}"} ) {
			$cols[ $check_col ] = 'skipped';
			continue;
		}
		$slot_dt  = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data );
		$slot_ts  = $slot_dt->getTimestamp();
		$lead_sec = abs( $live_ts - $slot_ts );
		$tier     = wi_mail_notif_grace_for_lead( $lead_sec );
		$grace    = max( 60, (int) $tier['grace_sec'] );
		if ( $now_ts > ( $slot_ts + $grace ) ) {
			$cols[ $check_col ] = 'skipped';
		}
	}
	return $cols;
}

/**
 * Evergreen check-column values for immediate-start leads (delegates to registration skip helper).
 *
 * @param DateTimeImmutable $dt_live      Live start anchor.
 * @param object|null       $webinar_data Campaign data.
 * @return array<string,string>|null Null when not immediate.
 */
function wi_mail_notif_eg_immediate_check_columns( DateTimeImmutable $dt_live, $webinar_data = null ) {
	$tz_name = $dt_live->getTimezone()->getName();
	if ( ! wi_mail_notif_is_immediate_start( $dt_live, 5, $tz_name ) ) {
		return null;
	}
	return wi_mail_notif_eg_lead_check_columns_at_registration( $dt_live, $webinar_data );
}

/**
 * Evergreen slot to send synchronously on immediate registration (dir=at, else slot 3, else first on).
 *
 * @param object|null $webinar_data Campaign data.
 * @return int Slot 1-5, or 0 when none enabled.
 */
function wi_mail_notif_eg_immediate_sync_slot( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return 0;
	}
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'on' !== $webinar_data->{"email_notiff_{$num}"} ) {
			continue;
		}
		$off = wi_mail_notif_get_offset( $webinar_data, $num );
		if ( 'at' === $off['dir'] || ( 3 === $num && 0 === (int) $off['value'] ) ) {
			return $num;
		}
	}
	if ( isset( $webinar_data->email_notiff_3 ) && 'on' === $webinar_data->email_notiff_3 ) {
		return 3;
	}
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'on' === $webinar_data->{"email_notiff_{$num}"} ) {
			return $num;
		}
	}
	return 0;
}

/**
 * Send one evergreen notification slot and mark its check column sent.
 *
 * @param int $slot_num   Slot 1-5.
 * @param int $lead_id    Evergreen lead ID.
 * @param int $webinar_id Campaign ID.
 * @return bool
 */
function wi_mail_notif_send_eg_slot( $slot_num, $lead_id, $webinar_id ) {
	$slot_num   = (int) $slot_num;
	$lead_id    = (int) $lead_id;
	$webinar_id = (int) $webinar_id;
	if ( $slot_num < 1 || $slot_num > 5 || $lead_id < 1 || $webinar_id < 1 ) {
		return false;
	}
	global $wpdb;
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	$lead         = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
	if ( empty( $lead ) ) {
		return false;
	}
	// #A1041 Draft mail pause: hold non-allowlisted recipients without marking the slot sent (resumes on Publish).
	if ( function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) && wi_campaign_mail_is_paused_for_recipient( $webinar_data, isset( $lead->email ) ? $lead->email : '' ) ) {
		return true;
	}
	$check_col = function_exists( 'wi_notif_registry_eg_check_col' ) ? wi_notif_registry_eg_check_col( $slot_num ) : '';
	if ( '' === $check_col ) {
		return false;
	}
	$chk = isset( $lead->$check_col ) ? (string) $lead->$check_col : '';
	if ( in_array( $chk, array( 'sent', 'skipped' ), true ) ) {
		// #M3 (2026-09-08): an instant-access lead's live slot is marked 'skipped' at
		// registration whenever its configured offset time already passed for an instant
		// start (e.g. slot #3 configured "1 hour before live"). For instant access that
		// live slot IS the immediate welcome mail — it must go out now, never dropped.
		// Only slot #3 counts: the dateless instant mail goes out for slot #3 alone in
		// schedule_email_live_fn.php (slots 1/2 are hard-blocked for instant leads), and
		// wi_mail_notif_eg_immediate_sync_slot() can otherwise return 1/2 — a skipped
		// slot 1/2 must stay skipped, never marked 'sent' without a mail going out.
		$wi_eg_is_instant_live_send = false;
		if ( 'skipped' === $chk && isset( $lead->trk8 ) && 'yes' === (string) $lead->trk8 ) {
			$wi_eg_sync_slot = function_exists( 'wi_mail_notif_eg_immediate_sync_slot' )
				? (int) wi_mail_notif_eg_immediate_sync_slot( $webinar_data )
				: 0;
			$wi_eg_is_instant_live_send = ( 3 === $wi_eg_sync_slot && 3 === (int) $slot_num );
		}
		if ( ! $wi_eg_is_instant_live_send ) {
			return true;
		}
	}
	$date_col = function_exists( 'wi_notif_registry_eg_date_col' ) ? wi_notif_registry_eg_date_col( $slot_num ) : '';
	$date_val = ( $date_col && isset( $lead->$date_col ) ) ? (string) $lead->$date_col : (string) $lead->date_picked_and_live;
	if ( function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {
		wi_lead_mail_ensure_send_stack_loaded();
	} elseif ( ! function_exists( 'webinarignition_cron_email' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
		$wi_cron_fn = WEBINARIGNITION_PATH . 'inc/schedule_email_live_fn.php';
		if ( is_readable( $wi_cron_fn ) ) {
			require_once $wi_cron_fn;
		}
	}
	if ( ! function_exists( 'webinarignition_cron_email' ) ) {
		return false;
	}
	webinarignition_cron_email(
		$webinar_id,
		$lead_id,
		$slot_num,
		$lead->name,
		$lead->email,
		$date_val,
		$lead->lead_timezone
	);
	if ( 2 === $slot_num && ! empty( $lead->phone ) && function_exists( 'webinarignition_send_txt_auto' ) ) {
		webinarignition_send_txt_auto( $webinar_id, $lead->phone, $lead_id );
	}
	$table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$update_data = array( $check_col => 'sent' );
	if ( 5 === $slot_num ) {
		$update_data['lead_status'] = 'pending';
	}
	$wpdb->update(
		$table,
		$update_data,
		array( 'ID' => $lead_id ),
		5 === $slot_num ? array( '%s', '%s' ) : array( '%s' ),
		array( '%d' )
	);
	return true;
}

/**
 * Send one live notification slot mail to a single lead (AS per-lead path).
 *
 * @param int $num        Notification number 1-5.
 * @param int $lead_id    Lead ID.
 * @param int $webinar_id Campaign ID.
 * @return bool
 */
function wi_mail_send_live_notif_single( $num, $lead_id, $webinar_id ) {
	$num        = (int) $num;
	$lead_id    = (int) $lead_id;
	$webinar_id = (int) $webinar_id;
	if ( $num < 1 || $num > 5 || $lead_id < 1 || $webinar_id < 1 ) {
		return false;
	}
	if ( function_exists( 'wi_lead_mail_ensure_send_stack_loaded' ) ) {
		wi_lead_mail_ensure_send_stack_loaded();
	} elseif ( ! function_exists( 'webinarignition_send_email' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
		$wi_live_fn = WEBINARIGNITION_PATH . 'inc/schedule_email_live_fn.php';
		if ( is_readable( $wi_live_fn ) ) {
			require_once $wi_live_fn;
		}
	}
	if ( ! function_exists( 'webinarignition_send_email' ) ) {
		return false;
	}
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
		return false;
	}
	if ( function_exists( 'wi_mail_notif_room_link_without_replay' ) && wi_mail_notif_room_link_without_replay( $webinar_data, $num ) ) {
		return false;
	}
	$wi_single_fp = function_exists( 'wi_mail_live_notif_fingerprint' ) ? wi_mail_live_notif_fingerprint( $webinar_data, $num ) : '';
	if ( '' !== $wi_single_fp && function_exists( 'wi_mail_lead_live_was_sent' ) && wi_mail_lead_live_was_sent( $webinar_id, $lead_id, 'notif_' . $num, $wi_single_fp ) ) {
		return false;
	}
	webinarignition_send_email( $webinar_id, $num, $webinar_data, 0, true, $lead_id );
	return true;
}

function wi_mail_notif_slot_datetime
( $dt_live, $num, $duration = 60, $webinar_data = null ) {
	$num = (int) $num;
	$duration = max( 1, (int) $duration );
	$off = $webinar_data ? wi_mail_notif_get_offset( $webinar_data, $num ) : wi_mail_notif_offset_defaults()[ $num ];
	if ( 'at' === $off['dir'] || ( 3 === $num && 0 === (int) $off['value'] ) ) {
		return $dt_live;
	}
	$anchor = $dt_live;
	if ( 'after' === $off['dir'] ) {
		$anchor = $dt_live->modify( '+' . $duration . ' minutes' );
	}
	if ( 0 === (int) $off['value'] ) {
		return $anchor;
	}
	$sign = ( 'after' === $off['dir'] ) ? '+' : '-';
	if ( 4 === $num && null === $webinar_data ) {
		return $anchor->modify( '+' . 60 . ' minutes' );
	}
	switch ( $off['unit'] ) {
		case 'min': $modify = "{$sign}{$off['value']} minutes"; break;
		case 'day': $modify = "{$sign}{$off['value']} days"; break;
		default: $modify = "{$sign}{$off['value']} hours"; break;
	}
	return $anchor->modify( $modify );
}


/**
 * Build evergreen lead date_* column values from a live-start anchor and campaign offsets.
 *
 * @param DateTimeImmutable $dt_live      Participant live start in lead TZ.
 * @param object            $webinar_data Campaign data.
 * @param string            $fmt          MySQL-style format.
 * @return array<string,string>
 */
function wi_mail_notif_eg_build_lead_date_columns( DateTimeImmutable $dt_live, $webinar_data, $fmt = 'Y-m-d H:i' ) {
	$duration = wi_mail_notif_campaign_duration_minutes( $webinar_data );
	$out = array( 'date_picked_and_live' => $dt_live->format( $fmt ) );
	if ( function_exists( 'wi_notif_registry_build_reminder_dts' ) ) {
		$dts = wi_notif_registry_build_reminder_dts( $dt_live, $duration, $webinar_data );
	} else {
		$dts = array(
			1 => $dt_live->modify( '-1 day' ),
			2 => $dt_live->modify( '-1 hour' ),
			3 => $dt_live,
			4 => $dt_live->modify( '+' . ( $duration + 60 ) . ' minutes' ),
			5 => $dt_live->modify( '+1 day' ),
		);
	}
	$gmt_tz = new DateTimeZone( 'UTC' );
	for ( $num = 1; $num <= 5; $num++ ) {
		$col = function_exists( 'wi_notif_registry_eg_date_col' ) ? wi_notif_registry_eg_date_col( $num ) : '';
		if ( '' === $col || ! isset( $dts[ $num ] ) || ! ( $dts[ $num ] instanceof DateTimeImmutable ) ) {
			continue;
		}
		$out[ $col ] = $dts[ $num ]->format( $fmt );
		$out[ $col . '_gmt' ] = $dts[ $num ]->setTimezone( $gmt_tz )->format( 'Y-m-d H:i' );
	}
	return $out;
}

/**
 * Recalculate pending evergreen lead reminder dates after offset changes (B2).
 *
 * @param int    $campaign_id  Campaign ID.
 * @param object $webinar_data Campaign data object.
 * @return int Number of leads updated.
 */
function wi_mail_notif_eg_recalc_pending_leads( $campaign_id, $webinar_data ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_object( $webinar_data ) ) {
		return 0;
	}
	if ( ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) {
		return 0;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$fmt   = 'Y-m-d H:i';
	$updated = 0;
	$last_id = 0;
	while ( true ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, lead_timezone, date_picked_and_live,
				        date_1_day_before_check, date_1_hour_before_check, date_picked_and_live_check,
				        date_after_live_check, date_1_day_after_check
				 FROM {$table}
				 WHERE app_id = %d AND ID > %d
				 ORDER BY ID ASC
				 LIMIT 200",
				$campaign_id,
				$last_id
			),
			OBJECT
		);
		if ( empty( $rows ) ) {
			break;
		}
		foreach ( $rows as $row ) {
			$last_id = (int) $row->ID;
			$anchor  = trim( (string) $row->date_picked_and_live );
			if ( '' === $anchor ) {
				continue;
			}
			$tz_raw = ! empty( $row->lead_timezone ) ? (string) $row->lead_timezone : wp_timezone_string();
			if ( function_exists( 'wi_notif_validate_lead_tz' ) ) {
				$tz_raw = wi_notif_validate_lead_tz( $tz_raw );
			} elseif ( class_exists( 'WiEventSchedule' ) ) {
				$tz_raw = WiEventSchedule::normalize_tz( $tz_raw );
			}
			try {
				$dtz = new DateTimeZone( $tz_raw );
			} catch ( Exception $e ) {
				$dtz = new DateTimeZone( 'UTC' );
			}
			$dt_live = null;
			if ( function_exists( 'wi_notif_dst_safe_create' ) ) {
				$dt_live = wi_notif_dst_safe_create( $anchor, $dtz->getName() );
			}
			if ( ! ( $dt_live instanceof DateTimeImmutable ) ) {
				foreach ( array( 'Y-m-d H:i', 'Y-m-d H:i:s' ) as $dfmt ) {
					$candidate = DateTimeImmutable::createFromFormat( $dfmt, $anchor, $dtz );
					if ( $candidate instanceof DateTimeImmutable ) {
						$dt_live = $candidate;
						break;
					}
				}
			}
			if ( ! ( $dt_live instanceof DateTimeImmutable ) ) {
				continue;
			}
			$cols = wi_mail_notif_eg_build_lead_date_columns( $dt_live, $webinar_data, $fmt );
			$set_parts  = array();
			$set_values = array();
			$check_map  = array(
				'date_1_day_before'    => 'date_1_day_before_check',
				'date_1_hour_before'   => 'date_1_hour_before_check',
				'date_picked_and_live' => 'date_picked_and_live_check',
				'date_after_live'      => 'date_after_live_check',
				'date_1_day_after'     => 'date_1_day_after_check',
			);
			foreach ( $check_map as $date_col => $check_col ) {
				if ( ! isset( $cols[ $date_col ] ) ) {
					continue;
				}
				$chk = isset( $row->$check_col ) ? (string) $row->$check_col : '';
				if ( in_array( $chk, array( 'sent', 'skipped' ), true ) ) {
					continue;
				}
				$set_parts[]  = "`{$date_col}` = %s";
				$set_values[] = $cols[ $date_col ];
			}
			if ( empty( $set_parts ) ) {
				continue;
			}
			$set_values[] = $last_id;
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- SET columns from allowlisted $check_map keys only.
				$wpdb->prepare(
					"UPDATE {$table} SET " . implode( ', ', $set_parts ) . ' WHERE ID = %d',
					...$set_values
				)
			);
			$updated++;
		}
	}
	return $updated;
}

/**
 * Count evergreen leads due for a reminder slot within the next N hours.
 *
 * @param int         $webinar_id   Campaign ID.
 * @param object|null $webinar_data Campaign data.
 * @param int         $slot_num     Slot 1-5.
 * @param int         $hours        Lookahead window.
 * @return int
 */
function wi_mail_notif_eg_count_due_leads( $webinar_id, $webinar_data, $slot_num, $hours = 72 ) {
	$wid = absint( $webinar_id );
	$slot_num = (int) $slot_num;
	if ( $wid < 1 || $slot_num < 1 || $slot_num > 5 ) {
		return 0;
	}
	if ( ! is_object( $webinar_data ) || ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) {
		return 0;
	}
	if ( isset( $webinar_data->{"email_notiff_{$slot_num}"} ) && 'off' === $webinar_data->{"email_notiff_{$slot_num}"} ) {
		return 0;
	}
	$date_col = function_exists( 'wi_notif_registry_eg_date_col' ) ? wi_notif_registry_eg_date_col( $slot_num ) : '';
	$check_col = function_exists( 'wi_notif_registry_eg_check_col' ) ? wi_notif_registry_eg_check_col( $slot_num ) : '';
	if ( '' === $date_col || '' === $check_col ) {
		return 0;
	}
	global $wpdb;
	$eg_table  = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$early_s   = ( 3 === $slot_num ) ? 300 : 0;
	$cutoff_ts = time() + ( max( 1, (int) $hours ) * HOUR_IN_SECONDS ) + $early_s;
	$cutoff_dt = gmdate( 'Y-m-d H:i', $cutoff_ts );
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$eg_table}`
			 WHERE app_id = %d
			   AND `{$date_col}` != ''
			   AND `{$date_col}` <= %s
			   AND ( `{$check_col}` = '' OR `{$check_col}` IS NULL )
			   AND ( lead_status IS NULL OR lead_status = '' OR lead_status NOT IN ('complete','watched') )",
			$wid,
			$cutoff_dt
		)
	);
}

/**
 * Whether a live reminder slot intersects the preflight lookahead window.
 *
 * @param object|null $webinar_data Campaign data.
 * @param int         $slot_num     Slot 1-5.
 * @param int         $hours        Lookahead window.
 * @return bool
 */
function wi_mail_notif_live_slot_in_lookahead( $webinar_data, $slot_num, $hours = 72 ) {
	$slot_num = (int) $slot_num;
	if ( ! is_object( $webinar_data ) || $slot_num < 1 || $slot_num > 5 ) {
		return false;
	}
	if ( ! function_exists( 'wi_mail_notif_dispatch_params' ) ) {
		return false;
	}
	$params = wi_mail_notif_dispatch_params( $webinar_data, $slot_num );
	if ( null === $params ) {
		return false;
	}
	$now_ts     = time();
	$horizon_ts = $now_ts + ( max( 1, (int) $hours ) * HOUR_IN_SECONDS );
	return ( (int) $params['send_from_ts'] <= $horizon_ts ) && ( (int) $params['window_until_ts'] >= $now_ts );
}

/**
 * Count live-webinar leads due for a reminder slot within the next N hours.
 *
 * Live campaigns send the same slot to all registrants when the campaign-level
 * send window is active — unlike evergreen per-lead date columns.
 *
 * @param int         $webinar_id   Campaign ID.
 * @param object|null $webinar_data Campaign data.
 * @param int         $slot_num     Slot 1-5.
 * @param int         $hours        Lookahead window.
 * @return int
 */
function wi_mail_notif_live_count_due_leads( $webinar_id, $webinar_data, $slot_num, $hours = 72 ) {
	$wid = absint( $webinar_id );
	$slot_num = (int) $slot_num;
	if ( $wid < 1 || $slot_num < 1 || $slot_num > 5 ) {
		return 0;
	}
	if ( ! is_object( $webinar_data ) || ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) ) {
		return 0;
	}
	if ( isset( $webinar_data->{"email_notiff_{$slot_num}"} ) && 'off' === $webinar_data->{"email_notiff_{$slot_num}"} ) {
		return 0;
	}
	$status = isset( $webinar_data->{"email_notiff_status_{$slot_num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$slot_num}"} : 'queued';
	if ( wi_mail_notif_is_terminal_status( $status ) ) {
		return 0;
	}
	if ( ! wi_mail_notif_live_slot_in_lookahead( $webinar_data, $slot_num, $hours ) ) {
		return 0;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads';
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE app_id = %d",
			$wid
		)
	);
}

function wi_mail_notif_seed_defaults( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) { return $webinar_data; }
	foreach ( wi_mail_notif_offset_defaults() as $num => $def ) {
		if ( ! isset( $webinar_data->{"email_notiff_offset_value_{$num}"} ) ) { $webinar_data->{"email_notiff_offset_value_{$num}"} = (int) $def['value']; }
		if ( ! isset( $webinar_data->{"email_notiff_offset_unit_{$num}"} ) ) { $webinar_data->{"email_notiff_offset_unit_{$num}"} = $def['unit']; }
		if ( ! isset( $webinar_data->{"email_notiff_offset_dir_{$num}"} ) ) { $webinar_data->{"email_notiff_offset_dir_{$num}"} = $def['dir']; }
		if ( ! isset( $webinar_data->{"email_notiff_enabled_{$num}"} ) ) { $webinar_data->{"email_notiff_enabled_{$num}"} = $def['enabled']; }
		if ( in_array( (int) $num, array( 4, 5 ), true ) && 'off' === $def['enabled'] && ! isset( $webinar_data->{"email_notiff_{$num}"} ) ) { $webinar_data->{"email_notiff_{$num}"} = 'off'; }
	}
	return $webinar_data;
}

/**
 * Force live reminders to offset mode (relative to live start), not fixed custom date/time.
 *
 * @param object $webinar_data      Campaign.
 * @param bool   $overwrite_offsets When true, reset offset fields to canonical defaults.
 * @return object
 */
function wi_mail_notif_force_live_offset_scheduling( $webinar_data, $overwrite_offsets = false ) {
	if ( ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return $webinar_data;
	}
	if ( $overwrite_offsets ) {
		foreach ( wi_mail_notif_offset_defaults() as $num => $def ) {
			$webinar_data->{"email_notiff_offset_value_{$num}"} = (int) $def['value'];
			$webinar_data->{"email_notiff_offset_unit_{$num}"}  = $def['unit'];
			$webinar_data->{"email_notiff_offset_dir_{$num}"}   = $def['dir'];
			if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) ) {
				$webinar_data->{"email_notiff_{$num}"} = $def['enabled'];
			}
		}
	} else {
		$webinar_data = wi_mail_notif_seed_defaults( $webinar_data );
	}
	for ( $num = 1; $num <= 5; $num++ ) {
		$webinar_data->{"email_notiff_schedule_mode_{$num}"} = 'offset';
	}
	return wi_mail_notif_sync_offset_mode_dates( $webinar_data );
}

/**
 * Whether a live campaign was created by the AI generator (incl. legacy imports without webinar_created_by).
 *
 * @param object   $webinar_data Campaign.
 * @param int|null $campaign_id  Optional DB row id.
 * @return bool
 */
function wi_mail_notif_is_ai_live_campaign( $webinar_data, $campaign_id = null ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$campaign_id = null !== $campaign_id ? absint( $campaign_id ) : ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0 );
	// #A1133 P0: request memo (was N× SELECT camtype via get_webinar_data).
	static $cache = array();
	if ( $campaign_id > 0 && array_key_exists( $campaign_id, $cache ) ) {
		return (bool) $cache[ $campaign_id ];
	}
	$result = false;
	if ( isset( $webinar_data->webinar_created_by ) && 'ai' === sanitize_key( (string) $webinar_data->webinar_created_by ) ) {
		$result = true;
	} else {
		$camtype = isset( $webinar_data->camtype ) ? sanitize_key( (string) $webinar_data->camtype ) : '';
		if ( '' === $camtype && $campaign_id > 0 ) {
			static $camtype_cache = array();
			if ( array_key_exists( $campaign_id, $camtype_cache ) ) {
				$camtype = $camtype_cache[ $campaign_id ];
			} else {
				global $wpdb;
				$table   = $wpdb->prefix . 'webinarignition';
				$camtype = (string) $wpdb->get_var( $wpdb->prepare( "SELECT camtype FROM {$table} WHERE id = %d", $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$camtype = sanitize_key( $camtype );
				$camtype_cache[ $campaign_id ] = $camtype;
			}
		}
		if ( 'ailive' === $camtype ) {
			$result = true;
		} elseif ( ! empty( $webinar_data->custom_registration_pages ) ) {
			$wi_ai_legacy_pages = wp_json_encode( $webinar_data->custom_registration_pages );
			if ( is_string( $wi_ai_legacy_pages )
				&& false !== strpos( $wi_ai_legacy_pages, 'template_3' )
				&& false !== strpos( $wi_ai_legacy_pages, 'picsum.photos' )
				&& false !== strpos( $wi_ai_legacy_pages, 'wi_webinar_block' ) ) {
				$result = true;
			}
		}
	}
	if ( $campaign_id > 0 ) {
		$cache[ $campaign_id ] = $result;
	}
	return $result;
}

/**
 * One-time repair: AI-created live webinars should use offset scheduling, not fixed dates from import JSON.
 *
 * @param object $webinar_data Campaign.
 * @param int    $campaign_id  Campaign ID.
 * @return object
 */
function wi_mail_notif_maybe_repair_ai_live_offsets( $webinar_data, $campaign_id = 0 ) {
	if ( ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return $webinar_data;
	}
	$campaign_id = $campaign_id > 0 ? (int) $campaign_id : ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0 );
	// #A1133 P0: cheap migrated flag before expensive is_ai_live (camtype) check.
	if ( ! empty( $webinar_data->wi_mail_notif_ai_offset_migrated ) ) {
		return $webinar_data;
	}
	if ( ! wi_mail_notif_is_ai_live_campaign( $webinar_data, $campaign_id ) ) {
		return $webinar_data;
	}
	$needs_repair = false;
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( wi_mail_notif_is_manual_mode( $webinar_data, $num ) ) {
			$needs_repair = true;
			break;
		}
	}
	if ( ! $needs_repair ) {
		$webinar_data->wi_mail_notif_ai_offset_migrated = 1;
		return $webinar_data;
	}
	$webinar_data = wi_mail_notif_force_live_offset_scheduling( $webinar_data, true );
	$webinar_data->wi_mail_notif_ai_offset_migrated = 1;
	if ( $campaign_id > 0 && is_admin() ) {
		update_option( 'webinarignition_campaign_' . (int) $campaign_id, $webinar_data );
	}
	return $webinar_data;
}

function wi_mail_notif_trigger_is_future( $webinar_data, $num ) {
	if ( ! is_object( $webinar_data ) ) { return false; }
	$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	if ( '' === $date || '' === $time ) { return false; }
	$tz = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : wp_timezone_string();
	$dt = WiEventSchedule::parse_local( $date, $time, $tz );
	return ( $dt instanceof DateTimeImmutable ) && $dt->getTimestamp() > time();
}

function wi_mail_notif_sync_dates_from_offsets( $webinar_data, DateTimeImmutable $dt_live, $duration, DateTimeZone $dtz ) {
	if ( ! is_object( $webinar_data ) ) { return $webinar_data; }
	for ( $num = 1; $num <= 5; $num++ ) {
		$dt = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data )->setTimezone( $dtz );
		$webinar_data->{"email_notiff_date_{$num}"} = $dt->format( 'm-d-Y' );
		$webinar_data->{"email_notiff_time_{$num}"} = $dt->format( 'H:i' );
	}
	return $webinar_data;
}

function wi_mail_notif_trigger_label( $webinar_data, $num ) {
	$off = wi_mail_notif_get_offset( $webinar_data, $num );
	if ( 'at' === $off['dir'] || 0 === (int) $off['value'] ) { return __( 'at live start', 'webinar-ignition' ); }
	$unit_l = array( 'min' => _n( 'minute', 'minutes', $off['value'], 'webinar-ignition' ), 'hour' => _n( 'hour', 'hours', $off['value'], 'webinar-ignition' ), 'day' => _n( 'day', 'days', $off['value'], 'webinar-ignition' ) );
	$unit = isset( $unit_l[ $off['unit'] ] ) ? $unit_l[ $off['unit'] ] : $unit_l['hour'];
	$dir  = ( 'before' === $off['dir'] ) ? __( 'before', 'webinar-ignition' ) : __( 'after', 'webinar-ignition' );
	/* translators: %1$d: offset value, %2$s: time unit, %3$s: before/after live */
	return sprintf( __( '%1$d %2$s %3$s live', 'webinar-ignition' ), $off['value'], $unit, $dir );
}


/**
 * Grace window (seconds after scheduled send time) from distance between reminder and live start.
 *
 * @param int $lead_sec abs(live_ts - notif_ts) — works for before-live and after-live slots.
 * @return array{ grace_sec: int, tier: string }
 */
function wi_mail_notif_grace_for_lead( $lead_sec ) {
	$lead_sec = max( 0, (int) $lead_sec );
	if ( $lead_sec >= DAY_IN_SECONDS ) {
		return array( 'grace_sec' => 45 * MINUTE_IN_SECONDS, 'tier' => '45m' );
	}
	if ( $lead_sec >= HOUR_IN_SECONDS ) {
		return array( 'grace_sec' => 45 * MINUTE_IN_SECONDS, 'tier' => '45m' );
	}
	if ( $lead_sec >= 30 * MINUTE_IN_SECONDS ) {
		return array( 'grace_sec' => 10 * MINUTE_IN_SECONDS, 'tier' => '10m' );
	}
	return array( 'grace_sec' => 5 * MINUTE_IN_SECONDS, 'tier' => '5m' );
}

/**
 * Reminder offset length in seconds (for grace tier — same rules as slots 1–3).
 *
 * @param array<string,mixed> $off Offset from wi_mail_notif_get_offset().
 * @return int
 */
function wi_mail_notif_offset_to_seconds( $off ) {
	if ( ! is_array( $off ) ) {
		return 0;
	}
	$value = max( 0, (int) $off['value'] );
	if ( 0 === $value ) {
		return 0;
	}
	$unit = isset( $off['unit'] ) ? sanitize_key( (string) $off['unit'] ) : 'hour';
	switch ( $unit ) {
		case 'min':
			return $value * MINUTE_IN_SECONDS;
		case 'day':
			return $value * DAY_IN_SECONDS;
		default:
			return $value * HOUR_IN_SECONDS;
	}
}

/**
 * Canonical dispatch parameters for a reminder slot (cron, skip, admin UI).
 *
 * Filters: wi_mail_notif_dispatch_grace_sec, wi_mail_notif_early_start_sec.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot 1-5.
 * @return array<string,mixed>|null null when slot has no schedule.
 */
function wi_mail_notif_dispatch_params( $webinar_data, $num ) {
	if ( ! is_object( $webinar_data ) ) {
		return null;
	}
	$num      = (int) $num;
	$notif_ts = wi_mail_notif_slot_notif_ts( $webinar_data, $num );
	if ( null === $notif_ts ) {
		return null;
	}
	$live_ts  = wi_mail_notif_live_start_ts( $webinar_data );
	$lead_sec = ( null !== $live_ts && null !== $notif_ts ) ? abs( (int) $live_ts - (int) $notif_ts ) : 0;
	$off      = wi_mail_notif_get_offset( $webinar_data, $num );
	$grace_lead_sec = max( (int) $lead_sec, wi_mail_notif_offset_to_seconds( $off ) );
	$tier     = wi_mail_notif_grace_for_lead( $grace_lead_sec );
	$grace_sec = (int) $tier['grace_sec'];
	$early_sec = 5 * MINUTE_IN_SECONDS;
	$campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	// Die Live-Mail geht nie vor dem Start raus (Tobias 2026-11-14). Gemessen an Michaels
	// Webinar vom 10.11.: Start 20:00, Versand 19:50, also zehn Minuten vorher, und der Text
	// sagte "Wir sind live". Das Fenster darf fuer diesen Slot nicht vor dem Start beginnen.
	// Fuer alle anderen Slots bleibt die Vorlaufzeit, damit ein paarmal verpasster Cron-Lauf
	// die Mail nicht sofort kostet.
	$is_live_slot = ( 3 === $num && wi_mail_notif_slot3_is_at_live( $webinar_data ) ) || 'at' === $off['dir'] || 0 === (int) $off['value'];
	$grace_sec = (int) apply_filters( 'wi_mail_notif_dispatch_grace_sec', $grace_sec, $campaign_id, $num, $webinar_data, $lead_sec );
	$early_sec = (int) apply_filters( 'wi_mail_notif_early_start_sec', $early_sec, $campaign_id, $num, $webinar_data, $lead_sec );
	if ( $is_live_slot ) {
		$early_sec = 0;
		// Ohne Vorlauf oeffnet das Fenster erst zum Start. Fuenf Minuten danach waere zu
		// knapp: Michaels Server hat am 10.11. den Lauf um 21:00 um 45 Minuten verpasst und
		// die Mail war weg. Die Live-Mail hat deshalb dasselbe 45-Minuten-Fenster wie eine
		// Mail mit einer Stunde Vorlauf. Das Ende des Webinars beendet sie ohnehin.
		$grace_sec = max( $grace_sec, 45 * MINUTE_IN_SECONDS );
	}
	$send_from_ts = (int) $notif_ts - max( 0, $early_sec );
	if ( $is_live_slot && null !== $live_ts ) {
		$send_from_ts = max( $send_from_ts, (int) $live_ts );
	}
	return array(
		'notif_ts'   => (int) $notif_ts,
		'live_ts'    => $live_ts,
		'lead_sec'   => (int) $lead_sec,
		'grace_sec'  => max( 60, $grace_sec ),
		'early_sec'  => max( 0, $early_sec ),
		'tier'       => (string) $tier['tier'],
		'send_from_ts' => (int) $send_from_ts,
		'window_until_ts' => (int) $notif_ts + max( 60, $grace_sec ),
	);
}

/**
 * Welchen Zustand der Raum-Link in einer Mail traegt.
 *
 * EINE Entscheidung fuer alle Mail-Wege (Tobias 2026-11-14). Gemessen an Michaels Seite: die
 * Aufzeichnungs-Mail ging 19:55 raus, fuenf Minuten vor dem Start, und ihr Button trug
 * wi_state=live. Der Slot entscheidet, nicht der Zufall: eine Mail, die nach dem Ende rausgeht,
 * fuehrt in die Aufzeichnung.
 *
 * @param object   $webinar_data Campaign.
 * @param int      $slot_num     Erinnerungs-Slot 1-5, 0 fuer Nicht-Erinnerungen.
 * @param int|null $now_ts       Unix now (Vorgabe: jetzt).
 * @return string 'live' oder 'replay'.
 */
function wi_mail_notif_body_join_state( $webinar_data, $slot_num, $now_ts = null ) {
	$slot_num = (int) $slot_num;
	if ( $slot_num < 1 || ! function_exists( 'wi_mail_notif_slot_sends_after_live' ) ) {
		return 'live';
	}
	$now_ts = null !== $now_ts ? (int) $now_ts : time();
	return wi_mail_notif_slot_sends_after_live( $webinar_data, $slot_num, $now_ts ) ? 'replay' : 'live';
}

/**
 * Live start and end of a campaign in unix time.
 *
 * EINE Quelle fuer beide (Tobias 2026-11-14): Start kommt aus demselben Leser wie die
 * Anzeige (WiEventSchedule::from_campaign_live), das Ende aus Start plus Laufzeit, mit
 * derselben Vorgabe von 60 Minuten wie prepare_live_event(). Ein zweites Ende irgendwo
 * anders waere eine zweite Wahrheit.
 *
 * @param object $webinar_data Campaign.
 * @return array{0: int, 1: int} Start, Ende (0,0 wenn unbekannt).
 */
function wi_mail_notif_live_window( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
		return array( 0, 0 );
	}
	$start = WiEventSchedule::from_campaign_live( $webinar_data );
	if ( ! ( $start instanceof DateTimeImmutable ) ) {
		return array( 0, 0 );
	}
	$duration = isset( $webinar_data->webinar_start_duration ) ? absint( $webinar_data->webinar_start_duration ) : 0;
	if ( $duration < 1 ) {
		$duration = 60;
	}
	$start_ts = (int) $start->getTimestamp();
	return array( $start_ts, $start_ts + ( $duration * 60 ) );
}

/**
 * Warum eine manuell gesetzte Zeit fuer diesen Slot nicht aufgehen kann.
 *
 * Rueckgabe ist ein Code, kein Satz: der Aufrufer entscheidet, wie er es dem Host sagt.
 * '' heisst, die Zeit passt zum Slot.
 *
 * Gemessen an Michaels Kampagne 4: Slot 4 stand auf 12:00 am Webinartag, waehrend der Slot
 * "eine Stunde nach dem Webinar" heisst. Die Anzeige sagte 12:00, der Versand rechnete 21:00,
 * und die Mail ging nie raus ("Versandfenster abgelaufen bis 21:45"). Zwei Wahrheiten fuer
 * eine Zeit. Deshalb wird so eine Eingabe gar nicht erst angenommen.
 *
 * @param object      $webinar_data Campaign.
 * @param int         $num          Slot 1-5.
 * @param string|null $date         Datum (m-d-Y), null = gespeicherter Wert.
 * @param string|null $time         Uhrzeit (H:i), null = gespeicherter Wert.
 * @return string '' | unreadable | after_before_end | at_not_at_start | before_after_start
 */
function wi_mail_notif_slot_time_problem( $webinar_data, $num, $date = null, $time = null ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
		return '';
	}
	$num = (int) $num;
	if ( null === $date ) {
		$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	}
	if ( null === $time ) {
		$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	}
	if ( '' === trim( (string) $date ) || '' === trim( (string) $time ) ) {
		return '';
	}
	list( $start_ts, $end_ts ) = wi_mail_notif_live_window( $webinar_data );
	if ( $start_ts < 1 || $end_ts < 1 ) {
		return '';
	}
	$iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
	$dt   = WiEventSchedule::parse_local( $date, $time, $iana );
	if ( ! ( $dt instanceof DateTimeImmutable ) ) {
		return 'unreadable';
	}
	$ts  = (int) $dt->getTimestamp();
	$off = wi_mail_notif_get_offset( $webinar_data, $num );
	if ( 'after' === $off['dir'] && (int) $off['value'] > 0 ) {
		return $ts < $end_ts ? 'after_before_end' : '';
	}
	if ( 'at' === $off['dir'] || 0 === (int) $off['value'] ) {
		// "Zum Start" heisst zum Start, nicht acht Stunden vorher.
		return abs( $ts - $start_ts ) > 60 ? 'at_not_at_start' : '';
	}
	return $ts >= $start_ts ? 'before_after_start' : '';
}

/**
 * Eine unmoegliche manuelle Zeit wird nicht gespeichert.
 *
 * Der Slot faellt auf seinen Offset zurueck (die Zeit, die seine Beschreibung ohnehin nennt)
 * und Datum wie Uhrzeit werden aus diesem Offset neu geschrieben. Damit sagen Anzeige und
 * Versand wieder dasselbe.
 *
 * @param object $webinar_data Campaign.
 * @return array{0: object, 1: array<int,string>} Campaign und Code je abgelehntem Slot.
 */
function wi_mail_notif_reject_impossible_manual_slots( $webinar_data ) {
	$rejected = array();
	if ( ! is_object( $webinar_data ) ) {
		return array( $webinar_data, $rejected );
	}
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return array( $webinar_data, $rejected );
	}
	if ( ! class_exists( 'WiEventSchedule' ) ) {
		return array( $webinar_data, $rejected );
	}
	$dt_live = WiEventSchedule::from_campaign_live( $webinar_data );
	if ( ! ( $dt_live instanceof DateTimeImmutable ) ) {
		return array( $webinar_data, $rejected );
	}
	$duration = isset( $webinar_data->webinar_start_duration ) ? absint( $webinar_data->webinar_start_duration ) : 0;
	if ( $duration < 1 ) {
		$duration = 60;
	}
	$iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
	$dtz  = WiEventSchedule::make_dtz( $iana );

	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
			continue;
		}
		if ( 'manual' !== wi_mail_notif_get_schedule_mode( $webinar_data, $num ) ) {
			continue;
		}
		$problem = wi_mail_notif_slot_time_problem( $webinar_data, $num );
		if ( '' === $problem ) {
			continue;
		}
		$webinar_data->{"email_notiff_schedule_mode_{$num}"} = 'offset';
		$dt_slot = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data )->setTimezone( $dtz );
		$webinar_data->{"email_notiff_date_{$num}"} = $dt_slot->format( 'm-d-Y' );
		$webinar_data->{"email_notiff_time_{$num}"} = $dt_slot->format( 'H:i' );
		$rejected[ $num ] = $problem;
	}
	return array( $webinar_data, $rejected );
}

/**
 * Sagt dem Host, welche manuelle Zeit nicht angenommen wurde und welche jetzt gilt.
 *
 * @param object               $webinar_data Campaign (nach der Korrektur).
 * @param array<int,string>    $rejected     Codes aus wi_mail_notif_reject_impossible_manual_slots().
 * @return void
 */
function wi_mail_notif_notice_impossible_slots( $webinar_data, $rejected ) {
	if ( ! is_object( $webinar_data ) || empty( $rejected ) ) {
		return;
	}
	$campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	if ( $campaign_id < 1 ) {
		return;
	}
	foreach ( $rejected as $num => $code ) {
		$kept = trim(
			( isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '' )
			. ' ' .
			( isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '' )
		);
		switch ( $code ) {
			case 'after_before_end':
				$msg = 'Reminder %1$d goes out after the webinar, so it cannot go before the end. That time was not saved. It stays at %2$s.';
				break;
			case 'at_not_at_start':
				$msg = 'Reminder %1$d is the live mail. It goes out when the webinar starts. That time was not saved. It stays at %2$s.';
				break;
			case 'before_after_start':
				$msg = 'Reminder %1$d goes out before the webinar, so it cannot go after the start. That time was not saved. It stays at %2$s.';
				break;
			default:
				$msg = 'Reminder %1$d: that time could not be read. The time was not saved. It stays at %2$s.';
				break;
		}
		wi_mail_notif_push_admin_notice(
			$campaign_id,
			array(
				'msg'  => $msg,
				'args' => array( (int) $num, $kept ),
			)
		);
	}
}

/**
 * @param object   $webinar_data Campaign.
 * @param int      $num          Slot.
 * @param int|null $now_ts       Unix now (default time()).
 * @return bool
 */
function wi_mail_notif_slot_is_past_grace( $webinar_data, $num, $now_ts = null ) {
	$params = wi_mail_notif_dispatch_params( $webinar_data, $num );
	if ( null === $params ) {
		return false;
	}
	$now_ts = null !== $now_ts ? (int) $now_ts : time();
	return $now_ts > (int) $params['window_until_ts'];
}

/**
 * Whether cron may send now (slots 1,2,4,5 — slot 3 uses live adaptive offset in caller).
 *
 * @param object   $webinar_data Campaign.
 * @param int      $num          Slot.
 * @param int|null $now_ts       Unix now.
 * @return bool
 */
function wi_mail_notif_should_dispatch_now( $webinar_data, $num, $now_ts = null ) {
	$params = wi_mail_notif_dispatch_params( $webinar_data, $num );
	if ( null === $params ) {
		return false;
	}
	$now_ts = null !== $now_ts ? (int) $now_ts : time();
	if ( $now_ts >= (int) $params['send_from_ts'] && $now_ts <= (int) $params['window_until_ts'] ) {
		return true;
	}
	return false;
}

/**
 * Default accordion suffix labels when offset matches factory defaults.
 *
 * @param int $num Slot 1-5.
 * @return string
 */
function wi_mail_notif_accordion_default_suffix( $num ) {
	$map = array(
		1 => __( 'Day Before', 'webinar-ignition' ),
		2 => __( 'Hour Before', 'webinar-ignition' ),
		3 => __( 'Live Event', 'webinar-ignition' ),
		4 => __( 'Hour After', 'webinar-ignition' ),
		5 => __( 'Day After', 'webinar-ignition' ),
	);
	return isset( $map[ (int) $num ] ) ? $map[ (int) $num ] : '';
}

/**
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return bool
 */
function wi_mail_notif_offset_matches_default( $webinar_data, $num ) {
	$defaults = wi_mail_notif_offset_defaults();
	$num      = (int) $num;
	if ( ! isset( $defaults[ $num ] ) ) {
		return false;
	}
	$def = $defaults[ $num ];
	$off = wi_mail_notif_get_offset( $webinar_data, $num );
	return (int) $off['value'] === (int) $def['value']
		&& (string) $off['unit'] === (string) $def['unit']
		&& (string) $off['dir'] === (string) $def['dir'];
}

/**
 * Human label for custom schedule relative to live start.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return string
 */
function wi_mail_notif_duration_parts_label( $sec ) {
	$sec   = max( 0, (int) $sec );
	$days  = (int) floor( $sec / DAY_IN_SECONDS );
	$sec  -= $days * DAY_IN_SECONDS;
	$hours = (int) floor( $sec / HOUR_IN_SECONDS );
	$sec  -= $hours * HOUR_IN_SECONDS;
	$mins  = (int) floor( $sec / MINUTE_IN_SECONDS );
	if ( 0 === $days && 0 === $hours && 0 === $mins && $sec > 0 ) {
		$mins = 1;
	}
	$parts = array();
	if ( $days > 0 ) {
		$parts[] = sprintf( '%d %s', $days, _n( 'day', 'days', $days, 'webinar-ignition' ) );
	}
	if ( $hours > 0 ) {
		$parts[] = sprintf( '%d %s', $hours, _n( 'hour', 'hours', $hours, 'webinar-ignition' ) );
	}
	if ( $mins > 0 ) {
		$parts[] = sprintf( '%d %s', $mins, _n( 'minute', 'minutes', $mins, 'webinar-ignition' ) );
	}
	return implode( ' ', $parts );
}

function wi_mail_notif_relative_live_label_from_delta( $notif_ts, $live_ts ) {
	$notif_ts = (int) $notif_ts;
	$live_ts  = (int) $live_ts;
	$delta    = $live_ts - $notif_ts;
	if ( abs( $delta ) <= 60 ) {
		return __( 'at live start', 'webinar-ignition' );
	}
	if ( $delta > 0 ) {
		$sec = $delta;
		$dir = __( 'before', 'webinar-ignition' );
	} else {
		$sec = abs( $delta );
		$dir = __( 'after', 'webinar-ignition' );
	}
	$parts = wi_mail_notif_duration_parts_label( $sec );
	if ( '' === $parts ) {
		return __( 'at live start', 'webinar-ignition' );
	}
	/* translators: %1$s: offset value and unit, %2$s: before/after live */
	return sprintf( __( '%1$s %2$s live', 'webinar-ignition' ), $parts, $dir );
}

function wi_mail_notif_custom_before_webinar_label( $webinar_data, $num ) {
	$notif_ts = wi_mail_notif_slot_notif_ts( $webinar_data, $num );
	$live_ts  = wi_mail_notif_live_start_ts( $webinar_data );
	if ( null === $notif_ts || null === $live_ts ) {
		return __( 'custom date and time', 'webinar-ignition' );
	}
	return wi_mail_notif_relative_live_label_from_delta( $notif_ts, $live_ts );
}

/**
 * Accordion title suffix (dynamic or default).
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return string
 */
function wi_mail_notif_accordion_title_suffix( $webinar_data, $num ) {
	if ( wi_mail_notif_is_manual_mode( $webinar_data, $num ) ) {
		return wi_mail_notif_custom_before_webinar_label( $webinar_data, $num );
	}
	return wi_mail_notif_trigger_label( $webinar_data, $num );
}

/**
 * Terminal slot statuses (legacy skipped included for read compat).
 *
 * @return string[]
 */
function wi_mail_notif_terminal_statuses() {
	return array( 'sent', 'failed', 'skipped' );
}

/**
 * @param string $status Stored status.
 * @return bool
 */
function wi_mail_notif_is_terminal_status( $status ) {
	return in_array( (string) $status, wi_mail_notif_terminal_statuses(), true );
}

/**
 * @param string $status Stored status.
 * @return string queued|sent|failed
 */
function wi_mail_notif_normalize_stored_status( $status ) {
	$status = (string) $status;
	return ( 'skipped' === $status ) ? 'failed' : $status;
}

/**
 * @param int $num Slot 1-5.
 * @return string
 */
function wi_mail_notif_fail_reason_key( $num ) {
	return 'email_notiff_fail_reason_' . absint( $num );
}

/**
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return string skipped|error|''
 */
function wi_mail_notif_resolve_fail_reason( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) ) {
		return '';
	}
	$key = wi_mail_notif_fail_reason_key( $num );
	if ( isset( $webinar_data->$key ) && '' !== (string) $webinar_data->$key ) {
		return sanitize_key( (string) $webinar_data->$key );
	}
	$raw = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : '';
	if ( 'skipped' === $raw ) {
		return 'skipped';
	}
	if ( 'failed' === $raw ) {
		$err = isset( $webinar_data->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar_data->{"email_notiff_last_error_{$num}"} : '';
		return ( '' !== $err ) ? 'error' : 'skipped';
	}
	return '';
}

/**
 * @param string $reason skipped|error.
 * @return string
 */
function wi_mail_notif_fail_reason_label( $reason ) {
	$map = array(
		'skipped' => __( 'send window passed', 'webinar-ignition' ),
		'error'   => __( 'delivery error', 'webinar-ignition' ),
	);
	return isset( $map[ $reason ] ) ? $map[ $reason ] : (string) $reason;
}

/**
 * @param int $campaign_id Campaign ID.
 * @param int $num         Slot.
 * @return int
 */
function wi_mail_notif_slot_tally_sent_ok( $campaign_id, $num ) {
	if ( ! function_exists( 'wi_mail_notif_tally_option_key' ) ) {
		return 0;
	}
	$row = get_option( wi_mail_notif_tally_option_key( absint( $campaign_id ), absint( $num ) ), array() );
	return ( is_array( $row ) && isset( $row['sent_ok'] ) ) ? (int) $row['sent_ok'] : 0;
}

/**
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return bool
 */
function wi_mail_notif_slot_fingerprint_matches_sent( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) || ! function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
		return false;
	}
	$sent_fp = isset( $webinar_data->{"email_notiff_sent_fingerprint_{$num}"} ) ? (string) $webinar_data->{"email_notiff_sent_fingerprint_{$num}"} : '';
	if ( '' === $sent_fp ) {
		return false;
	}
	$current_fp = wi_mail_live_notif_fingerprint( $webinar_data, $num );
	return '' !== $current_fp && $sent_fp === $current_fp;
}

/**
 * Slots 1 bis 5, fuer die mindestens ein Lead dieses Webinars einen Beweis hat.
 *
 * Eine Abfrage fuer alle Slots zusammen, statt einem get_option() je Lead: der Beweis liegt in
 * wi_lms_<campaign>_<lead>_notif_<num> (siehe wi_mail_lead_live_sent_option_key()), sein Wert ist
 * der Fingerabdruck des Slots (wi_mail_live_notif_fingerprint()). Deshalb reicht ein Praefix
 * wi_lms_<campaign>_% zusammen mit den Fingerabdruecken aller Slots in IN(). Welcher Slot eine
 * Zeile gesetzt hat, steht im Namensende _notif_<num>.
 *
 * Die Abfrage gruppiert auf diesem Namensende und liefert je Slot hoechstens eine Zeile. So
 * schneidet das LIMIT nie einen Beweis ab: eine volle Welle Slot 1 kann die Zeile von Slot 5
 * nicht verdraengen, auch wenn sie im Namensvergleich hinter tausenden Zeilen liegt.
 *
 * @param int    $campaign_id  Campaign ID.
 * @param object $webinar_data Campaign.
 * @return array Slot => true, nur fuer Slots mit mindestens einem Beweis.
 */
function wi_mail_notif_slots_with_proof( $campaign_id, $webinar_data ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_object( $webinar_data ) || ! function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
		return array();
	}
	$fingerprints = array();
	for ( $slot = 1; $slot <= 5; $slot++ ) {
		$fp = (string) wi_mail_live_notif_fingerprint( $webinar_data, $slot );
		// Ohne Fingerabdruck kann dieser Slot keinen Beweis haben, er faellt aus der Abfrage.
		if ( '' !== $fp ) {
			$fingerprints[ $slot ] = $fp;
		}
	}
	if ( empty( $fingerprints ) ) {
		return array();
	}

	// Zwischenspeicher je Request: gleiche Kampagne und gleiche Fingerabdruecke fragen nur einmal.
	// Ein anderer Fahrplan im selben Request ergibt einen anderen Schluessel und fragt neu.
	static $cache = array();
	$cache_key = $campaign_id . ':' . md5( implode( "\n", $fingerprints ) );
	if ( array_key_exists( $cache_key, $cache ) ) {
		return $cache[ $cache_key ];
	}

	/**
	 * Wie viele Gruppen hoechstens gelesen werden.
	 *
	 * Die Abfrage liefert je Mail-Schluessel hoechstens eine Zeile (GROUP BY auf dem Namensende),
	 * es gibt also hoechstens fuenf Gruppen. Der Filter begrenzt seit dem Umbau auf eine Abfrage
	 * diese Gruppen (LIMIT), nicht mehr die Zahl der geprueften Leads und nicht die Zahl der
	 * Beweis-Zeilen, damit kein Beweis abgeschnitten wird. Die dritte Angabe ist die Slot-Nummer
	 * und hier 0, weil die Abfrage alle Slots zugleich prueft.
	 *
	 * @param int $limit       Gruppen, Standard 50.
	 * @param int $campaign_id Campaign ID.
	 * @param int $num         Slot, hier 0 fuer alle Slots.
	 */
	$limit = max( 1, (int) apply_filters( 'wi_mail_notif_lead_delivery_probe_limit', 50, $campaign_id, 0 ) );

	global $wpdb;
	$like         = $wpdb->esc_like( 'wi_lms_' . $campaign_id . '_' ) . '%';
	// Nur Beweis-Optionen kommen in die Gruppen: gruppiert wird ueber die letzte Ziffer des
	// Namens, gelesen wird der Slot aus MIN( option_name ). Ohne diese Bedingung zoege ein
	// anderer Mail-Schluessel mit derselben Endziffer die Gruppe an sich, und MIN waere kein
	// notif-Name mehr.
	$notif_like   = '%' . $wpdb->esc_like( '_notif_' ) . '%';
	$placeholders = implode( ', ', array_fill( 0, count( $fingerprints ), '%s' ) );
	$args         = array_merge( array( $like, $notif_like ), array_values( $fingerprints ), array( $limit ) );
	// $wpdb->options is core's options table and $placeholders is a %s list of the same length as
	// $fingerprints; like, notif_like and limit travel as placeholders.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$names        = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT MIN( option_name ) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name LIKE %s AND option_value IN ( {$placeholders} ) GROUP BY SUBSTRING_INDEX( option_name, '_', -1 ) ORDER BY 1 ASC LIMIT %d",
			$args
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

	$slots = array();
	foreach ( (array) $names as $name ) {
		if ( preg_match( '/_notif_([1-5])$/', (string) $name, $match ) ) {
			$slots[ (int) $match[1] ] = true;
		}
	}
	ksort( $slots );
	$cache[ $cache_key ] = $slots;
	return $slots;
}

/**
 * Ob irgendein Lead dieses Webinars den Slot mit genau diesem Fingerabdruck als gesendet markiert hat.
 *
 * Die Beweise stehen als wi_lms_<campaign>_<lead>_notif_<num> in der Options-Tabelle und werden
 * fuer alle Slots in einer Abfrage gelesen (wi_mail_notif_slots_with_proof()), also ohne
 * get_option() je Lead.
 *
 * @param int    $campaign_id  Campaign ID.
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return bool
 */
function wi_mail_notif_any_lead_sent_slot( $campaign_id, $webinar_data, $num ) {
	$campaign_id = absint( $campaign_id );
	$num         = (int) $num;
	if ( $campaign_id < 1 || $num < 1 || $num > 5 || ! is_object( $webinar_data ) ) {
		return false;
	}
	// wi_mail_lead_live_was_sent() liegt in derselben Datei wie der Fingerabdruck, die Pruefung
	// bleibt woertlich stehen, damit die Vorbedingungen dieser Funktion unveraendert sind.
	if ( ! function_exists( 'wi_mail_live_notif_fingerprint' ) || ! function_exists( 'wi_mail_lead_live_was_sent' ) ) {
		return false;
	}
	if ( ! function_exists( 'wi_mail_notif_slots_with_proof' ) ) {
		return false;
	}
	$slots = wi_mail_notif_slots_with_proof( $campaign_id, $webinar_data );
	return isset( $slots[ $num ] );
}

/**
 * Persist sent slot metadata when per-lead delivery proof exists but campaign counters were lost.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return object
 */
function wi_mail_notif_heal_slot_delivery_records( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) || $num < 1 || $num > 5 ) {
		return $webinar_data;
	}
	if ( isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) && (int) $webinar_data->{"email_notiff_sent_count_{$num}"} > 0 ) {
		return $webinar_data;
	}
	$campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	$has_proof   = wi_mail_notif_slot_fingerprint_matches_sent( $webinar_data, $num )
		|| ( $campaign_id > 0 && wi_mail_notif_any_lead_sent_slot( $campaign_id, $webinar_data, $num ) );
	if ( ! $has_proof ) {
		return $webinar_data;
	}
	$tally_ok = $campaign_id > 0 ? wi_mail_notif_slot_tally_sent_ok( $campaign_id, $num ) : 0;
	// #A1463: never invent a recipient count. The old max( 1, $tally_ok ) reported "1 recipient"
	// for waves that really served dozens (measured on staging: campaign 92 slot 1 = 38 per-lead
	// delivery marks, stored count 1). Count real proof instead; 0 stays 0 and the admin line
	// says the count was not recorded rather than showing a number nobody sent.
	$proof_cnt = ( $campaign_id > 0 && function_exists( 'wi_mail_lead_live_sent_count' ) && function_exists( 'wi_mail_live_notif_fingerprint' ) )
		? wi_mail_lead_live_sent_count( $campaign_id, $num, wi_mail_live_notif_fingerprint( $webinar_data, $num ) )
		: 0;
	$webinar_data->{"email_notiff_status_{$num}"}   = 'sent';
	$webinar_data->{"email_notiff_sent_count_{$num}"} = max( $tally_ok, $proof_cnt );
	$sent_at = isset( $webinar_data->{"email_notiff_sent_at_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_at_{$num}"} : 0;
	if ( $sent_at < 1 ) {
		$webinar_data->{"email_notiff_sent_at_{$num}"} = time();
	}
	if ( function_exists( 'wi_mail_notif_fail_reason_key' ) ) {
		$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = '';
	}
	$webinar_data->{"email_notiff_last_error_{$num}"} = '';
	if ( function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
		$webinar_data->{"email_notiff_sent_fingerprint_{$num}"} = wi_mail_live_notif_fingerprint( $webinar_data, $num );
	}
	if ( $campaign_id > 0 ) {
		update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
	}
	return $webinar_data;
}

/**
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return bool
 */
function wi_mail_notif_slot_has_delivery( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	if ( isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) && (int) $webinar_data->{"email_notiff_sent_count_{$num}"} > 0 ) {
		return true;
	}
	$campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	if ( $campaign_id > 0 && wi_mail_notif_slot_tally_sent_ok( $campaign_id, $num ) > 0 ) {
		return true;
	}
	if ( wi_mail_notif_slot_fingerprint_matches_sent( $webinar_data, $num ) ) {
		return true;
	}
	return $campaign_id > 0 && wi_mail_notif_any_lead_sent_slot( $campaign_id, $webinar_data, $num );
}

/**
 * @param object $webinar_data Campaign (by ref semantics via return).
 * @param int    $num          Slot.
 * @param string $reason       skipped|error.
 * @param string $detail       Optional admin detail.
 * @return object
 */
function wi_mail_notif_set_slot_failed( $webinar_data, $num, $reason, $detail = '' ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) || $num < 1 || $num > 5 ) {
		return $webinar_data;
	}
	if ( wi_mail_notif_slot_has_delivery( $webinar_data, $num ) ) {
		return $webinar_data;
	}
	$webinar_data->{"email_notiff_status_{$num}"} = 'failed';
	$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = sanitize_key( (string) $reason );
	if ( '' !== $detail ) {
		$webinar_data->{"email_notiff_last_error_{$num}"} = (string) $detail;
	}
	return $webinar_data;
}

/**
 * Registrants of a live campaign (the denominator behind "sent 5 of 7").
 *
 * #A1463: one COUNT per campaign per request. Without it the delivery line names only the
 * served recipients, and a host who sees "Sent: 5 recipients" while 7 people registered has
 * no way to tell a healthy wave from a broken one — that missing number caused the false
 * "WI sends no reminders" report on campaign 10.
 *
 * @param int $campaign_id Campaign ID.
 * @return int
 */
function wi_mail_notif_live_registrant_count( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return 0;
	}
	static $cache = array();
	if ( ! array_key_exists( $campaign_id, $cache ) ) {
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		$cache[ $campaign_id ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE app_id = %d", $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $cache[ $campaign_id ];
}

/**
 * Registrants that provably arrived after slot N's wave had finished.
 *
 * #A1463: the leads table has no reliable registration time — `created` is written as
 * gmdate( 'F j, Y' ), a date without hours (measured on staging: 435 of 468 rows carry a
 * date-only text). So the gap is explained from lead IDs, not from clock values: every lead
 * whose ID is higher than the highest ID that existed when the wave finished did not exist
 * yet while that reminder went out. Waves that ran before this snapshot was recorded cannot
 * be explained at all — those return -1, and the caller then shows the bare count instead of
 * guessing a reason.
 *
 * @param int    $campaign_id  Campaign ID.
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot 1-5.
 * @return int Count, or -1 when this wave left no snapshot.
 */
function wi_mail_notif_late_registrant_count( $campaign_id, $webinar_data, $num ) {
	$campaign_id = absint( $campaign_id );
	$num         = (int) $num;
	if ( $campaign_id < 1 || $num < 1 || $num > 5 || ! is_object( $webinar_data ) ) {
		return -1;
	}
	$key_max = "email_notiff_eligible_max_id_{$num}";
	$max_id  = isset( $webinar_data->$key_max ) ? (int) $webinar_data->$key_max : 0;
	if ( $max_id < 1 ) {
		return -1;
	}
	static $cache = array();
	$cache_key = $campaign_id . ':' . $max_id;
	if ( ! array_key_exists( $cache_key, $cache ) ) {
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		$cache[ $cache_key ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE app_id = %d AND ID > %d", $campaign_id, $max_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $cache[ $cache_key ];
}

/**
 * Registrants WI will never write to again because their address bounced.
 *
 * #A1463: fallback explanation for waves that ran before the send loop started counting its
 * own deliberate omissions. It covers the one exclusion that is a column and therefore still
 * readable afterwards; unsubscribes and the draft hold live in options and cannot be
 * reconstructed for a past wave, which is why an old wave is never judged, only described.
 *
 * @param int $campaign_id Campaign ID.
 * @return int
 */
function wi_mail_notif_bounced_registrant_count( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return 0;
	}
	static $cache = array();
	if ( ! array_key_exists( $campaign_id, $cache ) ) {
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_leads';
		$cache[ $campaign_id ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE app_id = %d AND email_bounced = 1", $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
	return $cache[ $campaign_id ];
}

/**
 * Admin delivery status lines (Tab 8 + Readiness) from dispatch_params.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return array<string,mixed>
 */
function wi_mail_notif_admin_delivery_status( $webinar_data, $num ) {
	$num    = (int) $num;
	$raw_status = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : 'queued';
	$status = wi_mail_notif_normalize_stored_status( $raw_status );
	$sent_cnt = isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_count_{$num}"} : 0;
	$sent_at  = isset( $webinar_data->{"email_notiff_sent_at_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_at_{$num}"} : 0;
	$last_err = isset( $webinar_data->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar_data->{"email_notiff_last_error_{$num}"} : '';
	$campaign_id  = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	$is_evergreen = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	$has_delivery = wi_mail_notif_slot_has_delivery( $webinar_data, $num );
	if ( $has_delivery ) {
		$status = 'sent';
		if ( 0 === $sent_cnt && $campaign_id > 0 ) {
			$sent_cnt = wi_mail_notif_slot_tally_sent_ok( $campaign_id, $num );
		}
	}
	// #A1463: a stored count of 0 or 1 is what the old heal path left behind; per-lead delivery
	// marks are proof and may be far higher. Only ever replace it with a larger proven number.
	if ( 'sent' === $status && ! $is_evergreen && $campaign_id > 0 && $sent_cnt <= 1
		&& function_exists( 'wi_mail_lead_live_sent_count' ) && function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
		$proof_cnt = wi_mail_lead_live_sent_count( $campaign_id, $num, wi_mail_live_notif_fingerprint( $webinar_data, $num ) );
		if ( $proof_cnt > $sent_cnt ) {
			$sent_cnt = $proof_cnt;
		}
	}
	$params   = wi_mail_notif_dispatch_params( $webinar_data, $num );
	$iana     = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : wp_timezone_string();
	try {
		$dtz = new DateTimeZone( $iana );
	} catch ( Exception $e ) {
		$dtz = new DateTimeZone( 'UTC' );
	}
	$mode_label = wi_mail_notif_is_manual_mode( $webinar_data, $num )
		? __( 'custom date', 'webinar-ignition' )
		: __( 'offset', 'webinar-ignition' );
	$lines = array();
	$phase = 'waiting';
	$now_ts = time();
	if ( null === $params ) {
		return array(
			'phase'      => 'unknown',
			'status'     => $status,
			'mode_label' => $mode_label,
			/* translators: %s: status */
			'lines'      => array( sprintf( __( 'Status: %s', 'webinar-ignition' ), ucfirst( $status ) ) ),
		);
	}
	$fmt_sched = wp_date( 'M j, Y H:i', (int) $params['notif_ts'], $dtz );
	$fmt_from  = wp_date( 'M j, Y H:i', (int) $params['send_from_ts'], $dtz );
	$gap_message = '';
	if ( 'sent' === $status && $sent_cnt > 0 ) {
		$phase = 'sent';
		$total = ( ! $is_evergreen && $campaign_id > 0 ) ? wi_mail_notif_live_registrant_count( $campaign_id ) : 0;
		if ( $total >= $sent_cnt && $total > 0 ) {
			$lines[] = sprintf(
				/* translators: 1: recipients served, 2: registrants of this campaign, 3: scheduled date and time. */
				__( 'Status: Sent: %1$d of %2$d registrants (scheduled %3$s)', 'webinar-ignition' ),
				$sent_cnt,
				$total,
				$fmt_sched
			);
			// Account for the gap before judging it. Three reasons are provable, in this order:
			// people who arrived after the wave, people the wave left out on purpose, and reminder
			// #3 stopping at live start. Only what is left over after all three is a real loss.
			// A gap may only be judged when this wave was actually counted. On the standard
			// per-recipient Action Scheduler road nothing counts, so an uncounted wave is described
			// and left alone — "we did not watch" and "nobody was left out" must never look alike.
			$gap      = $total - $sent_cnt;
			$late     = wi_mail_notif_late_registrant_count( $campaign_id, $webinar_data, $num );
			$measured = ! empty( $webinar_data->{"email_notiff_skipped_measured_{$num}"} );
			$judged   = ( $late >= 0 ) && $measured;
			$skipped  = $judged && isset( $webinar_data->{"email_notiff_skipped_count_{$num}"} )
				? max( 0, (int) $webinar_data->{"email_notiff_skipped_count_{$num}"} )
				: 0;
			$stopped  = $measured && ! empty( $webinar_data->{"email_notiff_stopped_at_live_{$num}"} );
			if ( $gap > 0 && ! $judged ) {
				// Uncounted wave: describe what is still readable (bounced addresses), never red.
				$skipped = wi_mail_notif_bounced_registrant_count( $campaign_id );
			}
			$rest = $gap;
			if ( $rest > 0 && $late > 0 ) {
				$explained = min( $rest, $late );
				$rest     -= $explained;
				$lines[] = sprintf(
					/* translators: %d: registrants who signed up after this reminder was sent. */
					_n(
						'%d registrant signed up after this reminder went out.',
						'%d registrants signed up after this reminder went out.',
						$explained,
						'webinar-ignition'
					),
					$explained
				);
			}
			if ( $rest > 0 && $skipped > 0 ) {
				$explained = min( $rest, $skipped );
				$rest     -= $explained;
				$lines[] = sprintf(
					/* translators: %d: registrants WI did not email on purpose. */
					_n(
						'%d registrant was not emailed (bounced, unsubscribed or paused).',
						'%d registrants were not emailed (bounced, unsubscribed or paused).',
						$explained,
						'webinar-ignition'
					),
					$explained
				);
			}
			if ( $rest > 0 && $stopped ) {
				$rest = 0;
				$lines[] = __( 'The remaining registrants were not emailed because the webinar had already started.', 'webinar-ignition' );
			}
			if ( $rest > 0 && $judged ) {
				$phase       = 'gap';
				$gap_message = sprintf(
					/* translators: %d: registrants without a delivery record for this reminder. */
					_n(
						'%d registrant has no delivery record for this reminder.',
						'%d registrants have no delivery record for this reminder.',
						$rest,
						'webinar-ignition'
					),
					$rest
				);
				$lines[] = $gap_message;
			}
		} else {
			/* translators: %1$d: recipient count, %2$s: scheduled time */
			$lines[] = sprintf( __( 'Status: Sent: %1$d recipients (scheduled %2$s)', 'webinar-ignition' ), $sent_cnt, $fmt_sched );
		}
		if ( $sent_at > 0 ) {
			/* translators: %s: time since delivery */
			$lines[] = sprintf( __( 'Delivered %s ago', 'webinar-ignition' ), WebinarignitionManager::webinarignition_human_time_diff( $sent_at, $now_ts, $webinar_data ) );
		}
	} elseif ( 'sent' === $status && 0 === $sent_cnt && $has_delivery ) {
		// #A1463: delivery is proven, only the head count was never written. Saying "Sent (0)" and
		// asking the host to requeue would send the whole wave a second time.
		$phase = 'sent';
		$lines[] = sprintf(
			/* translators: %s: scheduled date and time. */
			__( 'Status: Sent, recipient count not recorded (scheduled %s)', 'webinar-ignition' ),
			$fmt_sched
		);
	} elseif ( 'sent' === $status && 0 === $sent_cnt ) {
		$phase = 'warn';
		$lines[] = __( 'Status: Sent (0): no delivery recorded; set to Queued to retry', 'webinar-ignition' );
	} elseif ( 'failed' === $status ) {
		$phase = 'failed';
		$reason = wi_mail_notif_resolve_fail_reason( $webinar_data, $num );
		$reason_txt = wi_mail_notif_fail_reason_label( $reason );
		if ( 'error' === $reason && '' !== $last_err ) {
			/* translators: %1$s: reason, %2$s: last error */
			$lines[] = sprintf( __( 'Status: Not sent, %1$s: %2$s', 'webinar-ignition' ), $reason_txt, $last_err );
		} else {
			/* translators: %s: reason */
			$lines[] = sprintf( __( 'Status: Not sent, %s', 'webinar-ignition' ), $reason_txt );
		}
	} elseif ( wi_mail_notif_slot_is_past_grace( $webinar_data, $num, $now_ts ) ) {
		$phase = 'failed';
		$lines[] = __( 'Status: Not sent. Send window passed (no delivery recorded)', 'webinar-ignition' );
	} elseif ( $now_ts < (int) $params['send_from_ts'] ) {
		$phase = 'waiting';
		/* translators: %s: scheduled send time */
		$lines[] = sprintf( __( 'Status: Queued: not sent yet (sends from %s)', 'webinar-ignition' ), $fmt_from );
	} else {
		$phase = 'ready';
		$lines[] = __( 'Status: Queued: sending on next cron run (about every 5 minutes)', 'webinar-ignition' );
	}
	if ( 'queued' === $status || 'waiting' === $phase || 'ready' === $phase ) {
		/* translators: %s: scheduled time */
		$lines[] = sprintf( __( 'Scheduled: %s', 'webinar-ignition' ), $fmt_sched );
	}
	return array(
		'phase'       => $phase,
		'status'      => $status,
		'mode_label'  => $mode_label,
		'tier'        => $params['tier'],
		'lines'       => $lines,
		'gap_message' => $gap_message,
	);
}

function wi_mail_notif_requeue_for_resend( $webinar_data, $num ) {
	if ( ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}
	$num = (int) $num;
	if ( $num < 1 || $num > 5 ) {
		return $webinar_data;
	}
	$webinar_data->{"email_notiff_status_{$num}"}       = 'queued';
	$webinar_data->{"email_notiff_sent_at_{$num}"}      = 0;
	$webinar_data->{"email_notiff_sent_count_{$num}"}   = 0;
	$webinar_data->{"email_notiff_last_error_{$num}"}   = '';
	$webinar_data->{"email_notiff_sent_fingerprint_{$num}"} = '';
	$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = '';
	// #A1463: the snapshot belongs to the wave that is being thrown away. Left standing, a lead
	// count from the old schedule would explain away a gap in the new one.
	$webinar_data->{"email_notiff_eligible_max_id_{$num}"}  = 0;
	$webinar_data->{"email_notiff_skipped_count_{$num}"}    = 0;
	$webinar_data->{"email_notiff_stopped_at_live_{$num}"}  = 0;
	$webinar_data->{"email_notiff_skipped_measured_{$num}"} = 0;
	return $webinar_data;
}


/**
 * Mark slots skipped only when send window expired (tiered grace). Slots 1-5.
 *
 * @param object $webinar_data Campaign data.
 * @return object
 */
function wi_mail_notif_apply_impossible_skips( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) ) {
		return $webinar_data;
	}
	$now_ts = time();
	$campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
			continue;
		}
		$webinar_data = wi_mail_notif_heal_slot_delivery_records( $webinar_data, $num );
		if ( $campaign_id > 0 && wi_mail_notif_slot_tally_sent_ok( $campaign_id, $num ) > 0 && function_exists( 'wi_mail_finalize_notification_slot' ) ) {
			$webinar_data = wi_mail_finalize_notification_slot( $campaign_id, $num, $webinar_data );
			continue;
		}
		if ( wi_mail_notif_slot_has_delivery( $webinar_data, $num ) ) {
			continue;
		}
		$status   = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : 'queued';
		$sent_cnt = isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_count_{$num}"} : 0;
		if ( 'sent' === $status && 0 === $sent_cnt ) {
			$webinar_data->{"email_notiff_status_{$num}"}     = 'queued';
			$webinar_data->{"email_notiff_last_error_{$num}"} = '';
			$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = '';
			$status = 'queued';
		}
		if ( wi_mail_notif_is_terminal_status( $status ) ) {
			if ( 'skipped' === $status ) {
				$detail = isset( $webinar_data->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar_data->{"email_notiff_last_error_{$num}"} : '';
				$webinar_data = wi_mail_notif_set_slot_failed( $webinar_data, $num, 'skipped', $detail );
			}
			continue;
		}
		if ( ! wi_mail_notif_slot_is_past_grace( $webinar_data, $num, $now_ts ) ) {
			continue;
		}
		$params = wi_mail_notif_dispatch_params( $webinar_data, $num );
		$iana   = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : 'UTC';
		try {
			$dtz = new DateTimeZone( $iana );
		} catch ( Exception $e ) {
			$dtz = new DateTimeZone( 'UTC' );
		}
		$until = null !== $params ? wp_date( 'M j, Y H:i', (int) $params['window_until_ts'], $dtz ) : '';
		$tier  = null !== $params ? $params['tier'] : '';
		$detail = sprintf(
			/* translators: 1: window end datetime, 2: tier e.g. 5m. */
			__( 'Send window expired (until %1$s, %2$s tier).', 'webinar-ignition' ),
			$until,
			$tier
		);
		$webinar_data = wi_mail_notif_set_slot_failed( $webinar_data, $num, 'skipped', $detail );
	}
	return $webinar_data;
}

function wi_mail_notif_render_slot_admin_meta( $app_id, $num, $webinar_data ) {
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
		return;
	}
	$num = (int) $num;
	$status   = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : 'queued';
	$sent_at  = isset( $webinar_data->{"email_notiff_sent_at_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_at_{$num}"} : 0;
	$sent_cnt = isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_count_{$num}"} : 0;
	$last_err = isset( $webinar_data->{"email_notiff_last_error_{$num}"} ) ? (string) $webinar_data->{"email_notiff_last_error_{$num}"} : '';
	$sched_date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	$sched_time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	?>
	<div class="editSection wi-mail-notif-delivery-row">
		<div class="inputTitle">
			<div class="inputTitleCopy"><?php /* translators: Email delivery — whether this reminder email was sent. Not a goods delivery. */ esc_html_e( 'Delivery', 'webinar-ignition' ); ?></div>
			<div class="inputTitleHelp"><?php esc_html_e( 'Last send status for this reminder.', 'webinar-ignition' ); ?></div>
		</div>
		<div class="inputSection">
			<div class="wi-mail-notif-meta-panel">
				<p class="wi-mail-notif-send-preview" data-wi-slot-preview="<?php echo esc_attr( (string) $num ); ?>">
					<strong><?php esc_html_e( 'Sends around', 'webinar-ignition' ); ?>:</strong>
					<span class="wi-mail-notif-send-preview-value"><?php
					if ( $sched_date && $sched_time ) { echo esc_html( $sched_date . ' ' . $sched_time ); }
					else { echo esc_html( wi_mail_notif_trigger_label( $webinar_data, $num ) ); }
					?></span>
				</p>
				<div class="wi-mail-notif-meta-body wi-mail-notif-delivery-status" data-wi-slot-delivery="<?php echo esc_attr( (string) $num ); ?>">
					<?php
					$wi_delivery = wi_mail_notif_admin_delivery_status( $webinar_data, $num );
					foreach ( $wi_delivery['lines'] as $wi_line ) {
						echo '<p class="wi-mail-notif-delivery-line">' . esc_html( $wi_line ) . '</p>';
					}
					?>
				</div>
				<p class="wi-mail-notif-meta-hint">
					<?php
					esc_html_e( 'Sends from 5 minutes before the scheduled time. Send window after scheduled time: 45 minutes if the reminder is 1+ day from live (before or after), 10 minutes if 30–60 minutes from live, 5 minutes if 30 minutes or less from live. WP cron runs about every 5 minutes.', 'webinar-ignition' );
					if ( ! empty( $wi_delivery['tier'] ) ) {
						echo ' ';
						printf(
							/* translators: %s: tier label e.g. 5m. */
							esc_html__( 'This reminder: %s window.', 'webinar-ignition' ),
							esc_html( $wi_delivery['tier'] )
						);
					}
					?>
				</p>
			</div>
		</div>
		<br clear="left">
	</div>
	<?php
}

/**
 * Mark name: event was rescheduled; admin may send re-notification (Tab 1 banner).
 *
 * #A1451: held in a durable mark, not a transient. This flag is the ONLY gate for the banner
 * (see wi_mail_notif_renotify_ui_lead_count()); with a persistent object cache a single flush
 * inside the 7-day window made the banner disappear, and the host was never again offered the
 * chance to tell his registrants that the event time had moved.
 *
 * @param int $campaign_id Campaign ID.
 * @return string
 */
function wi_mail_notif_renotify_pending_transient_key( $campaign_id ) {
	return 'wi_mail_notif_renotify_pending_' . absint( $campaign_id );
}

/**
 * Run callback with webinar locale (Tab 1 renotify UI + admin notices).
 *
 * @param int      $campaign_id Campaign ID.
 * @param callable $callback    Callable returning any value.
 * @return mixed
 */
function wi_mail_notif_with_webinar_locale( $campaign_id, callable $callback ) {
	$campaign_id = absint( $campaign_id );
	$webinar     = null;
	$switched    = false;
	if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
		$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! empty( $webinar ) ) {
			WebinarignitionManager::webinarignition_set_locale( $webinar );
			$switched = true;
		}
	}
	$result = call_user_func( $callback );
	if ( $switched && ! empty( $webinar ) ) {
		WebinarignitionManager::webinarignition_restore_locale( $webinar );
	}
	return $result;
}

/**
 * Tab 1 re-notification banner copy in webinar language.
 *
 * @param int $campaign_id Campaign ID.
 * @param int $lead_count  Eligible registrant count.
 * @return array{renotify_message:string,renotify_button:string}
 */
function wi_mail_notif_get_renotify_banner_strings( $campaign_id, $lead_count ) {
	$lead_count = (int) $lead_count;
	$build      = static function () use ( $lead_count ) {
		return array(
			'renotify_message' => __( 'Event time changed. Reminders are not yet re-sent.', 'webinar-ignition' ),
			'renotify_button'  => sprintf(
				/* translators: %d: registrant count. */
				__( 'Send re-notification to %d registrants now', 'webinar-ignition' ),
				$lead_count
			),
		);
	};
	return wi_mail_notif_with_webinar_locale( $campaign_id, $build );
}

/**
 * Translate stored admin notice (English msgid) for display.
 *
 * @param string|array<string,mixed> $notice Stored notice.
 * @return string
 */
function wi_mail_notif_translate_stored_admin_notice( $notice ) {
	if ( is_string( $notice ) ) {
		return $notice;
	}
	if ( ! is_array( $notice ) || empty( $notice['msg'] ) ) {
		return '';
	}
	if ( isset( $notice['n_plural'], $notice['count'] ) ) {
		return sprintf(
			_n(
				(string) $notice['msg'],
				(string) $notice['n_plural'],
				(int) $notice['count'],
				'webinar-ignition'
			),
			(int) $notice['count']
		);
	}
	if ( ! empty( $notice['args'] ) && is_array( $notice['args'] ) ) {
		return vsprintf( __( (string) $notice['msg'], 'webinar-ignition' ), $notice['args'] );
	}
	return __( (string) $notice['msg'], 'webinar-ignition' );
}

/**
 * Admin notices after schedule sync / re-notification (shown once).
 *
 * @param int $campaign_id Campaign ID.
 * @return array<int,string>
 */
function wi_mail_notif_pop_admin_notices( $campaign_id ) {
	$key   = 'wi_mail_notif_admin_notices_' . absint( $campaign_id );
	$notes = get_transient( $key );
	delete_transient( $key );
	if ( ! is_array( $notes ) ) {
		return array();
	}
	return wi_mail_notif_with_webinar_locale(
		$campaign_id,
		static function () use ( $notes ) {
			$translated = array();
			foreach ( $notes as $entry ) {
				$line = wi_mail_notif_translate_stored_admin_notice( $entry );
				if ( '' !== $line ) {
					$translated[] = $line;
				}
			}
			return $translated;
		}
	);
}

/**
 * @param int                $campaign_id Campaign ID.
 * @param string|array       $notice      English msgid, or array with msg + args / n_plural + count.
 */
function wi_mail_notif_push_admin_notice( $campaign_id, $notice ) {
	if ( is_string( $notice ) ) {
		$notice = array( 'msg' => trim( $notice ) );
	}
	if ( ! is_array( $notice ) || empty( $notice['msg'] ) ) {
		return;
	}
	$key   = 'wi_mail_notif_admin_notices_' . absint( $campaign_id );
	$notes = get_transient( $key );
	if ( ! is_array( $notes ) ) {
		$notes = array();
	}
	$notes[] = $notice;
	set_transient( $key, $notes, DAY_IN_SECONDS );
}

/**
 * Unix timestamp for a slot scheduled date/time in webinar TZ.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot 1–5.
 * @return int|null
 */
/**
 * DateTimeImmutable for a slot's stored date/time in webinar TZ (canonical kernel).
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot 1–5.
 * @return DateTimeImmutable|null
 */
function wi_mail_notif_slot_notif_dt( $webinar_data, $num ) {
	if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
		return null;
	}
	$num  = (int) $num;
	$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	if ( '' === $date || '' === $time ) {
		return null;
	}
	$tz = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
	return WiEventSchedule::parse_local( $date, $time, $tz );
}

function wi_mail_notif_slot_notif_ts( $webinar_data, $num ) {
	$dt = wi_mail_notif_slot_notif_dt( $webinar_data, $num );
	if ( $dt instanceof DateTimeImmutable ) {
		$notif_ts = $dt->getTimestamp();
		return $notif_ts;
	}
	// Fallback for sites without WiEventSchedule (should not occur in premium builds).
	if ( ! is_object( $webinar_data ) ) {
		return null;
	}
	$num  = (int) $num;
	$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	if ( '' === $date || '' === $time ) {
		return null;
	}
	$built = function_exists( 'webinarignition_build_time' ) ? webinarignition_build_time( $date, $time ) : '';
	if ( '' === $built ) {
		return null;
	}
	$ts = strtotime( $built );
	return false === $ts ? null : (int) $ts;
}

/**
 * Slot scheduled time differs from offset expectation → treat as manual.
 *
 * @param object              $webinar_data Campaign.
 * @param int                 $num          Slot.
 * @param DateTimeImmutable   $dt_live      Live start local.
 * @param int                 $duration     Minutes.
 * @param DateTimeZone        $dtz          Webinar TZ.
 * @return bool
 */
function wi_mail_notif_slot_is_manual( $webinar_data, $num, DateTimeImmutable $dt_live, $duration, DateTimeZone $dtz ) {
	$expected_ts = wi_mail_notif_slot_notif_ts_from_offset( $webinar_data, $num, $dt_live, $duration, $dtz );
	$actual_ts   = wi_mail_notif_slot_notif_ts( $webinar_data, $num );
	if ( null === $expected_ts || null === $actual_ts ) {
		return false;
	}
	return abs( $actual_ts - $expected_ts ) > 60;
}

/**
 * @param object            $webinar_data Campaign.
 * @param int               $num          Slot.
 * @param DateTimeImmutable $dt_live      Live start.
 * @param int               $duration     Duration.
 * @param DateTimeZone      $dtz          TZ.
 * @return int|null
 */
function wi_mail_notif_slot_notif_ts_from_offset( $webinar_data, $num, DateTimeImmutable $dt_live, $duration, DateTimeZone $dtz ) {
	$dt = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data )->setTimezone( $dtz );
	return $dt->getTimestamp();
}

/**
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return int|null Live start unix (UTC).
 */
function wi_mail_notif_live_start_ts( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || empty( $webinar_data->webinar_event_start_gmt ) ) {
		return null;
	}
	try {
		return ( new DateTimeImmutable( $webinar_data->webinar_event_start_gmt, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	} catch ( Exception $e ) {
		return null;
	}
}

/**
 * Whether lead may receive re-notification (not unsubscribed + not bounced).
 *
 * Host date-change renotify includes all campaign registrants (CSV / field import /
 * console / normal / one-click). Do not require webinarignition_lead_confirmed_*:
 * imported leads are host-trusted and often never set that option. DOI for initial
 * signup emails stays on the registration confirmation path, not here.
 *
 * @param object|array $lead        Lead row.
 * @param int          $campaign_id Campaign ID.
 * @return bool
 */
function wi_mail_notif_lead_eligible_for_renotify( $lead, $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$row         = is_object( $lead ) ? $lead : (object) $lead;
	$lead_id     = isset( $row->ID ) ? (int) $row->ID : 0;
	$email       = isset( $row->email ) ? (string) $row->email : '';

	if ( $lead_id < 1 || '' === $email ) {
		return false;
	}

	if ( function_exists( 'wi_mail_should_send_to_lead' ) && ! wi_mail_should_send_to_lead( $row ) ) {
		return false;
	}

	$is_unsubscribed_to_all = get_option( 'lead_data_restricted_mails' . $email, false );
	$webinar_restricted     = get_option( 'webinar_data_restricted_mails' . $campaign_id, array() );
	if ( ! is_array( $webinar_restricted ) ) {
		$webinar_restricted = array();
	}
	if ( $is_unsubscribed_to_all || in_array( $email, $webinar_restricted, true ) ) {
		return false;
	}

	return (bool) apply_filters( 'wi_mail_notif_lead_eligible_for_renotify', true, $row, $campaign_id );
}

/**
 * @param int $campaign_id Campaign ID.
 * @return int
 */
function wi_mail_notif_count_renotify_leads( $campaign_id ) {
	return count( wi_mail_notif_get_renotify_leads( $campaign_id ) );
}

/**
 * Eligible renotify lead count for Tab 1 banner (0 hides banner and clears stale transient).
 *
 * @param int $campaign_id Campaign ID.
 * @return int
 */
function wi_mail_notif_renotify_ui_lead_count( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! wi_durable_mark_get( wi_mail_notif_renotify_pending_transient_key( $campaign_id ) ) ) {
		return 0;
	}
	$count = wi_mail_notif_count_renotify_leads( $campaign_id );
	if ( $count < 1 ) {
		wi_durable_mark_delete( wi_mail_notif_renotify_pending_transient_key( $campaign_id ) );
		return 0;
	}
	return $count;
}

/**
 * Post-save AJAX UI payload for Tab 1 re-notification banner + admin notices.
 *
 * @param int $campaign_id Campaign ID.
 * @return array<string,mixed>
 */
function wi_mail_notif_build_ajax_post_save_ui( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$payload     = array(
		'campaign_id'         => $campaign_id,
		'renotify_pending'    => false,
		'renotify_lead_count' => 0,
		'renotify_message'    => '',
		'renotify_button'     => '',
		'admin_notices'       => array(),
	);

	if ( $campaign_id < 1 ) {
		return $payload;
	}

	$lead_count = wi_mail_notif_renotify_ui_lead_count( $campaign_id );
	if ( $lead_count > 0 ) {
		$payload['renotify_pending']    = true;
		$payload['renotify_lead_count'] = (int) $lead_count;
		$renotify_strings               = wi_mail_notif_get_renotify_banner_strings( $campaign_id, (int) $lead_count );
		$payload['renotify_message']    = $renotify_strings['renotify_message'];
		$payload['renotify_button']     = $renotify_strings['renotify_button'];
	}

	if ( function_exists( 'wi_mail_notif_pop_admin_notices' ) ) {
		$payload['admin_notices'] = wi_mail_notif_pop_admin_notices( $campaign_id );
	}

	return $payload;
}

/**
 * @param int $campaign_id Campaign ID.
 * @return array<int,object>
 */
function wi_mail_notif_get_renotify_leads( $campaign_id ) {
	global $wpdb;
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array();
	}
	$table = $wpdb->prefix . 'webinarignition_leads';
	$rows  = $wpdb->get_results(
		$wpdb->prepare( "SELECT * FROM {$table} WHERE app_id = %d ORDER BY ID ASC", $campaign_id ),
		OBJECT
	);
	if ( ! is_array( $rows ) ) {
		return array();
	}
	$out = array();
	foreach ( $rows as $row ) {
		if ( wi_mail_notif_lead_eligible_for_renotify( $row, $campaign_id ) ) {
			$out[] = $row;
		}
	}
	return $out;
}

/**
 * A1: Reschedule notification date/time fields when event or TZ changes (no mail, no re-queue).
 *
 * @param object      $object    Campaign object being saved.
 * @param object|null $old_data  Previous campaign data.
 * @return object
 */
function wi_mail_notif_on_event_schedule_sync( $object, $old_data = null ) {
	if ( ! is_object( $object ) || ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $object ) ) ) {
		return $object;
	}

	$duration = isset( $object->webinar_start_duration ) ? (int) $object->webinar_start_duration : 60;
	$iana     = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $object->webinar_timezone ) ? $object->webinar_timezone : '' ) : wp_timezone_string();
	$dtz      = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::make_dtz( $iana ) : new DateTimeZone( 'UTC' );
	$dt_live  = null;
	if ( class_exists( 'WiEventSchedule' ) && ! empty( $object->webinar_date ) && ! empty( $object->webinar_start_time ) ) {
		$dt_live = WiEventSchedule::parse_local( $object->webinar_date, $object->webinar_start_time, $iana );
	}
	if ( ! $dt_live instanceof DateTimeImmutable ) {
		return $object;
	}

	$live_start_ts = wi_mail_notif_live_start_ts( $object );
	$now_ts        = time();
	$written       = 0;

	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $object->{"email_notiff_{$num}"} ) || 'off' === $object->{"email_notiff_{$num}"} ) {
			continue;
		}

		$is_manual = ( 'manual' === wi_mail_notif_get_schedule_mode( $object, $num ) );
		$notif_ts  = wi_mail_notif_slot_notif_ts( $object, $num );

		if ( $is_manual && null !== $notif_ts && $notif_ts >= $now_ts ) {
			if ( null !== $live_start_ts && $notif_ts > $live_start_ts ) {
				wi_mail_notif_push_admin_notice(
					isset( $object->id ) ? (int) $object->id : 0,
					array(
						'msg'  => 'Reminder slot %d is scheduled after the live start.',
						'args' => array( $num ),
					)
				);
			}
			continue;
		}

		$dt_slot = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $object )->setTimezone( $dtz );
		$object->{"email_notiff_date_{$num}"} = $dt_slot->format( 'm-d-Y' );
		$object->{"email_notiff_time_{$num}"} = $dt_slot->format( 'H:i' );
		$written++;
	}

	if ( function_exists( 'wi_mail_notif_apply_impossible_skips' ) ) {
		$object = wi_mail_notif_apply_impossible_skips( $object );
	}

	$campaign_id = isset( $object->id ) ? absint( $object->id ) : 0;
	if ( $campaign_id > 0 ) {
		if ( wi_mail_notif_count_renotify_leads( $campaign_id ) > 0 ) {
			wi_durable_mark_set( wi_mail_notif_renotify_pending_transient_key( $campaign_id ), 1, 7 * DAY_IN_SECONDS );
		}
		if ( $written > 0 ) {
			wi_mail_notif_push_admin_notice(
				$campaign_id,
				'Reminder schedule updated for the new event time.'
			);
		}
	}

	return $object;
}

/**
 * Mark past slot skipped for re-notification wave.
 *
 * @param object $webinar_data Campaign.
 * @param int    $num          Slot.
 * @return object
 */
function wi_mail_notif_mark_slot_skipped_past( $webinar_data, $num ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) || $num < 1 || $num > 5 ) {
		return $webinar_data;
	}
	if ( wi_mail_notif_slot_has_delivery( $webinar_data, $num ) ) {
		return $webinar_data;
	}
	$params = wi_mail_notif_dispatch_params( $webinar_data, $num );
	$iana   = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : 'UTC';
	try {
		$dtz = new DateTimeZone( $iana );
	} catch ( Exception $e ) {
		$dtz = new DateTimeZone( 'UTC' );
	}
	$until = ( null !== $params && isset( $params['window_until_ts'] ) ) ? wp_date( 'M j, Y H:i', (int) $params['window_until_ts'], $dtz ) : '';
	$tier  = ( null !== $params && isset( $params['tier'] ) ) ? $params['tier'] : '';
	$detail = sprintf(
		/* translators: %1$s: window end, %2$s: tier */
		__( 'Scheduled time already in the past (window until %1$s, %2$s tier).', 'webinar-ignition' ),
		$until,
		$tier
	);
	return wi_mail_notif_set_slot_failed( $webinar_data, $num, 'skipped', $detail );
}


/**
 * Legacy detector — same-day day-before skip removed (offsets + registration time govern skips).
 *
 * @param object $webinar_data Campaign.
 * @return bool Always false (kept for backward compat).
 */
function wi_mail_notif_is_same_day_day_before_skip( $webinar_data ) {
	return false;
}

/**
 * Store Readiness hint after re-notification (same-day day-before skip).
 *
 * @param int                  $campaign_id Campaign ID.
 * @param array<string, mixed> $result      wi_mail_notif_on_event_renotification result.
 */
function wi_mail_notif_store_renotify_readiness_note( $campaign_id, $result ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $result ) ) {
		return;
	}
	$queued   = (int) ( $result['confirmations_queued'] ?? 0 ) > 0
		|| (int) ( $result['slots_requeued'] ?? 0 ) > 0
		|| (int) ( $result['slots_skipped_past'] ?? 0 ) > 0;
	if ( ! $queued ) {
		return;
	}
	update_option(
		'wi_mail_renotify_readiness_note_' . $campaign_id,
		array(
			'ts'                      => time(),
			'confirmations_queued'    => (int) ( $result['confirmations_queued'] ?? 0 ),
			'slots_requeued'          => (int) ( $result['slots_requeued'] ?? 0 ),
		),
		false
	);
}

/**
 * A2: Re-queue future reminder slots + batch confirmation resend.
 *
 * @param int $campaign_id Campaign ID.
 * @return array<string,int|string>
 */
function wi_mail_notif_on_event_renotification( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$result      = array(
		'confirmations_queued'        => 0,
		'slots_requeued'                => 0,
		'slots_skipped_past'            => 0,
		'day_before_skipped_same_day' => false,
		'confirmation_skipped'          => false,
	);

	if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return $result;
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	if ( ! is_object( $webinar_data ) || ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) ) {
		return $result;
	}

	// A060-P0: sync offset dates first so requeue sees current schedule, not stale 2025 dates.
	if ( function_exists( 'wi_mail_notif_on_event_schedule_sync' ) ) {
		$webinar_data = wi_mail_notif_on_event_schedule_sync( $webinar_data, null );
	}
	if ( function_exists( 'wi_mail_notif_apply_impossible_skips' ) ) {
		$webinar_data = wi_mail_notif_apply_impossible_skips( $webinar_data );
	}
	// #ATT30: re-notification resets attendance — leads must re-qualify with 30s engaged.
	global $wpdb;
	$wpdb->query( $wpdb->prepare(
		"UPDATE {$wpdb->prefix}webinarignition_leads SET event='No', lead_status=NULL WHERE app_id=%d",
		$campaign_id
	) );
	wp_cache_flush();
	$now_ts = time();
	for ( $num = 1; $num <= 5; $num++ ) {
		if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
			continue;
		}
		$status = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : 'queued';
		$sent_cnt = isset( $webinar_data->{"email_notiff_sent_count_{$num}"} ) ? (int) $webinar_data->{"email_notiff_sent_count_{$num}"} : 0;
		$current_fp = function_exists( 'wi_mail_live_notif_fingerprint' ) ? wi_mail_live_notif_fingerprint( $webinar_data, $num ) : '';
		$sent_fp = isset( $webinar_data->{"email_notiff_sent_fingerprint_{$num}"} ) ? (string) $webinar_data->{"email_notiff_sent_fingerprint_{$num}"} : '';
		if ( $sent_cnt > 0 && '' !== $current_fp && $current_fp === $sent_fp ) {
			continue;
		}
		if ( wi_mail_notif_is_terminal_status( $status ) ) {
			if ( 'sent' !== $status || ( '' !== $sent_fp && $current_fp === $sent_fp ) ) {
				continue;
			}
		}
		if ( function_exists( 'wi_mail_send_claim_option_key' ) && get_option( wi_mail_send_claim_option_key( 'live', $campaign_id, 0, $num ) ) ) {
			if ( function_exists( 'wi_mail_notif_push_admin_notice' ) ) {
				wi_mail_notif_push_admin_notice(
					$campaign_id,
					'Reminder requeue skipped: send wave still in progress.'
				);
			}
			continue;
		}
		if ( wi_mail_notif_slot_is_past_grace( $webinar_data, $num, $now_ts ) ) {
			$webinar_data = wi_mail_notif_mark_slot_skipped_past( $webinar_data, $num );
			$result['slots_skipped_past']++;
			continue;
		}
		if ( function_exists( 'wi_mail_notif_requeue_for_resend' ) ) {
			$webinar_data = wi_mail_notif_requeue_for_resend( $webinar_data, $num );
			$result['slots_requeued']++;
		}
	}

	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );

	$send_confirmation = isset( $webinar_data->email_signup ) && 'off' !== $webinar_data->email_signup;
	if ( ! $send_confirmation ) {
		$result['confirmation_skipped'] = true;
		wi_mail_notif_push_admin_notice(
			$campaign_id,
			'Confirmation email is disabled in Tab 6 — only reminders requeued.'
		);
	} else {
		$leads = wi_mail_notif_get_renotify_leads( $campaign_id );
		$limit = 50;
		$batch = array_slice( $leads, 0, $limit );
		$wi_reg_fp = function_exists( 'wi_mail_live_schedule_fingerprint' ) ? wi_mail_live_schedule_fingerprint( $webinar_data ) : '';
		foreach ( $batch as $lead ) {
			$lead_id = isset( $lead->ID ) ? (int) $lead->ID : 0;
			if ( $lead_id < 1 || ! has_action( 'webinarignition_live_lead_added_email' ) ) {
				continue;
			}
			if ( '' !== $wi_reg_fp && function_exists( 'wi_mail_lead_live_was_sent' ) && wi_mail_lead_live_was_sent( $campaign_id, $lead_id, 'registration', $wi_reg_fp ) ) {
				continue;
			}
			do_action( 'webinarignition_live_lead_added_email', $lead_id, $campaign_id );
			$result['confirmations_queued']++;
		}
		$remaining = array_slice( $leads, $limit );
		if ( ! empty( $remaining ) && function_exists( 'wi_mail_batch_schedule' ) ) {
			$lead_ids = array_map(
				static function ( $row ) {
					return isset( $row->ID ) ? (int) $row->ID : 0;
				},
				$remaining
			);
			$lead_ids = array_values( array_filter( $lead_ids ) );
			update_option( 'wi_renotify_confirm_queue_' . $campaign_id, $lead_ids, false );
			wi_mail_batch_schedule(
				'wi_mail_renotify_confirmation_batch',
				array( 'app_id' => $campaign_id, 'last_id' => 0 ),
				time() + 5
			);
			$result['confirmations_queued'] += count( $lead_ids );
		}
	}

	if ( $result['slots_skipped_past'] > 0 ) {
		wi_mail_notif_push_admin_notice(
			$campaign_id,
			array(
				'msg'      => '%d reminder slot skipped (scheduled time already in the past).',
				'n_plural' => '%d reminder slots skipped (scheduled time already in the past).',
				'count'    => (int) $result['slots_skipped_past'],
			)
		);
	}

	if ( function_exists( 'wi_mail_notif_store_renotify_readiness_note' ) ) {
		wi_mail_notif_store_renotify_readiness_note( $campaign_id, $result );
	}

	wi_durable_mark_delete( wi_mail_notif_renotify_pending_transient_key( $campaign_id ) );

	// Funnel "since last move": a renotify marks a new show, so open a fresh window (idempotent).
	if ( function_exists( 'wi_funnel_open_show_window' ) ) {
		wi_funnel_open_show_window( $campaign_id );
	}

	return $result;
}

/**
 * Cron self-heal: fix drift on offset + queued slots only.
 *
 * @param object       $webinar_data Campaign.
 * @param int          $campaign_id  ID.
 * @param int          $num          Slot.
 * @param int|null     $notif_ts     Current ts.
 * @param DateTimeZone $wi_dtz       TZ.
 * @return array{0:object,1:int|null,2:bool} Updated data, ts, changed flag.
 */
function wi_mail_notif_cron_self_heal_slot( $webinar_data, $campaign_id, $num, $notif_ts, DateTimeZone $wi_dtz ) {
	$changed = false;
	if ( ! is_object( $webinar_data ) ) {
		return array( $webinar_data, $notif_ts, false );
	}
	$num = (int) $num;
	if ( $num < 1 || $num > 5 ) {
		return array( $webinar_data, $notif_ts, false );
	}
	if ( ! isset( $webinar_data->{"email_notiff_{$num}"} ) || 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
		return array( $webinar_data, $notif_ts, false );
	}
	$status = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : '';
	if ( 'queued' !== $status ) {
		return array( $webinar_data, $notif_ts, false );
	}

	$iana    = class_exists( 'WiEventSchedule' ) ? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) : 'UTC';
	$dt_live = class_exists( 'WiEventSchedule' ) && ! empty( $webinar_data->webinar_date ) && ! empty( $webinar_data->webinar_start_time )
		? WiEventSchedule::parse_local( $webinar_data->webinar_date, $webinar_data->webinar_start_time, $iana )
		: null;
	if ( ! $dt_live instanceof DateTimeImmutable ) {
		return array( $webinar_data, $notif_ts, false );
	}

	$duration = isset( $webinar_data->webinar_start_duration ) ? (int) $webinar_data->webinar_start_duration : 60;
	if ( wi_mail_notif_slot_is_manual( $webinar_data, $num, $dt_live, $duration, $wi_dtz ) ) {
		return array( $webinar_data, $notif_ts, false );
	}

	$expected_ts = wi_mail_notif_slot_notif_ts_from_offset( $webinar_data, $num, $dt_live, $duration, $wi_dtz );
	if ( null === $expected_ts || null === $notif_ts ) {
		return array( $webinar_data, $notif_ts, false );
	}
	if ( abs( $expected_ts - (int) $notif_ts ) <= 60 ) {
		return array( $webinar_data, $notif_ts, false );
	}

	$dt_slot = wi_mail_notif_slot_datetime( $dt_live, $num, $duration, $webinar_data )->setTimezone( $wi_dtz );
	$webinar_data->{"email_notiff_date_{$num}"} = $dt_slot->format( 'm-d-Y' );
	$webinar_data->{"email_notiff_time_{$num}"} = $dt_slot->format( 'H:i' );
	$changed = true;
	return array( $webinar_data, $expected_ts, $changed );
}

/**
 * AJAX: send re-notification after event reschedule (Tab 1 two-step button).
 */
function wi_mail_ajax_event_renotification() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Forbidden.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
	if ( $campaign_id < 1 ) {
		wp_send_json_error( array( 'message' => __( 'Invalid campaign.', 'webinar-ignition' ) ), 400 );
	}

	$count = wi_mail_notif_count_renotify_leads( $campaign_id );
	if ( $count < 1 ) {
		wi_durable_mark_delete( wi_mail_notif_renotify_pending_transient_key( $campaign_id ) );
		wp_send_json_error( array( 'message' => __( 'No registrants to re-notify.', 'webinar-ignition' ) ), 400 );
	}
	$result = wi_mail_notif_on_event_renotification( $campaign_id );

	$notice = array(
		'msg'  => 'Re-notification started: %1$d confirmations queued, %2$d reminder slots requeued, %3$d slots skipped (past).',
		'args' => array(
			(int) $result['confirmations_queued'],
			(int) $result['slots_requeued'],
			(int) $result['slots_skipped_past'],
		),
	);
	wi_mail_notif_push_admin_notice( $campaign_id, $notice );

	$message = wi_mail_notif_with_webinar_locale(
		$campaign_id,
		static function () use ( $notice ) {
			return wi_mail_notif_translate_stored_admin_notice( $notice );
		}
	);

	wp_send_json_success(
		array(
			'message' => $message,
			'count'   => $count,
			'result'  => $result,
		)
	);
}
add_action( 'wp_ajax_wi_mail_event_renotification', 'wi_mail_ajax_event_renotification' );

/**
 * Batch handler: remaining confirmation emails after first 50.
 *
 * @param array<string,mixed>|int $args Args.
 */
function wi_mail_renotify_confirmation_batch_handler( $args ) {
	if ( ! is_array( $args ) ) {
		return;
	}
	$app_id  = isset( $args['app_id'] ) ? absint( $args['app_id'] ) : 0;
	$last_id = isset( $args['last_id'] ) ? absint( $args['last_id'] ) : 0;
	if ( $app_id < 1 ) {
		return;
	}
	$queue = get_option( 'wi_renotify_confirm_queue_' . $app_id, array() );
	if ( ! is_array( $queue ) || empty( $queue ) ) {
		if ( function_exists( 'wi_mail_batch_release_lock' ) ) {
			wi_mail_batch_release_lock( $app_id, 'renotify_confirm' );
		}
		return;
	}
	$sent   = 0;
	$max    = 50;
	$remain = array();
	foreach ( $queue as $lead_id ) {
		$lead_id = (int) $lead_id;
		if ( $lead_id <= $last_id ) {
			continue;
		}
		if ( $sent >= $max ) {
			$remain[] = $lead_id;
			continue;
		}
		do_action( 'webinarignition_live_lead_added_email', $lead_id, $app_id );
		$last_id = $lead_id;
		$sent++;
	}
	if ( ! empty( $remain ) ) {
		update_option( 'wi_renotify_confirm_queue_' . $app_id, $remain, false );
		if ( function_exists( 'wi_mail_batch_schedule' ) ) {
			wi_mail_batch_schedule(
				'wi_mail_renotify_confirmation_batch',
				array( 'app_id' => $app_id, 'last_id' => $last_id ),
				time() + ( function_exists( 'wi_mail_batch_gap_seconds' ) ? wi_mail_batch_gap_seconds() : 30 )
			);
		}
	} else {
		delete_option( 'wi_renotify_confirm_queue_' . $app_id );
		if ( function_exists( 'wi_mail_batch_release_lock' ) ) {
			wi_mail_batch_release_lock( $app_id, 'renotify_confirm' );
		}
	}
}
add_action( 'wi_mail_renotify_confirmation_batch', 'wi_mail_renotify_confirmation_batch_handler', 10, 1 );
