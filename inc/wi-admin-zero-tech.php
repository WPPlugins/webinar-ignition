<?php
/**
 * Admin zero-tech UX — setup checklist, advanced mode, body class.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current admin user wants advanced technical UI visible.
 *
 * @param int $user_id User ID (0 = current).
 * @return bool
 */
function wi_admin_advanced_mode_enabled( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return false;
	}
	return 'yes' === get_user_meta( $user_id, 'wi_admin_advanced_mode', true );
}

/**
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function wi_admin_body_class_advanced_mode( $classes ) {
	if ( wi_admin_advanced_mode_enabled() ) {
		$classes .= ' wi-admin-advanced-mode-on';
	} else {
		$classes .= ' wi-admin-advanced-mode-off';
	}
	return $classes;
}
add_filter( 'admin_body_class', 'wi_admin_body_class_advanced_mode' );

/**
 * Creation timestamp for setup checklist eligibility (dashboard row or DB).
 *
 * @param int         $webinar_id Webinar ID.
 * @param object|null $data       Dashboard row object.
 * @return int Unix timestamp or 0 if unknown.
 */
function wi_setup_checklist_get_created_timestamp( $webinar_id, $data = null ) {
	$webinar_id  = absint( $webinar_id );
	$created_str = '';

	if ( is_object( $data ) && ! empty( $data->created ) ) {
		$created_str = (string) $data->created;
	}

	if ( '' === $created_str && $webinar_id > 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition';
		$row   = $wpdb->get_var( $wpdb->prepare( "SELECT created FROM {$table} WHERE ID = %d", $webinar_id ) );
		if ( is_string( $row ) && '' !== $row ) {
			$created_str = $row;
		}
	}

	if ( '' === $created_str ) {
		return 0;
	}

	$ts = strtotime( $created_str );
	return $ts ? (int) $ts : 0;
}

/**
 * Whether the Tab1 setup checklist should appear (new / recent webinars only).
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar data object.
 * @param object|null $data         Dashboard row object.
 * @return bool
 */
function wi_setup_checklist_should_show( $webinar_id, $webinar_data = null, $data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return false;
	}

	$max_days = (int) apply_filters( 'wi_setup_checklist_max_age_days', 14 );
	if ( $max_days <= 0 ) {
		return true;
	}

	$created_ts = wi_setup_checklist_get_created_timestamp( $webinar_id, $data );
	$last_saved = wi_campaign_get_admin_saved_timestamp( $webinar_id );
	$eligible_ts = max( $created_ts, $last_saved );
	if ( $eligible_ts <= 0 ) {
		return false;
	}

	$cutoff = time() - ( $max_days * DAY_IN_SECONDS );
	return $eligible_ts >= $cutoff;
}

/**
 * @param int $webinar_id Webinar ID.
 * @return int Unix timestamp of last campaign option save (0 if unknown).
 */
function wi_campaign_get_admin_saved_timestamp( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return 0;
	}
	return (int) get_option( 'wi_campaign_admin_saved_at_' . $webinar_id, 0 );
}

/**
 * @param int $webinar_id Webinar ID.
 */
function wi_campaign_touch_admin_saved_at( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return;
	}
	update_option( 'wi_campaign_admin_saved_at_' . $webinar_id, time(), false );
}

/**
 * Dashboard URL that opens Tab1 and scrolls to the setup checklist (page-builder return path).
 *
 * @param int    $webinar_id Webinar ID.
 * @param string $setup_step Optional checklist step id (e.g. registration).
 * @return string
 */
function wi_dashboard_setup_checklist_url( $webinar_id, $setup_step = 'registration' ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return admin_url( 'admin.php?page=webinarignition-dashboard' );
	}
	$args = array(
		'page'               => 'webinarignition-dashboard',
		'id'                 => $webinar_id,
		'wi_tab'             => 'tab1',
		'wi_setup_checklist' => '1',
	);
	$setup_step = sanitize_key( (string) $setup_step );
	if ( '' !== $setup_step ) {
		$args['wi_setup_step'] = $setup_step;
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * @param int $webinar_id Webinar ID.
 * @return array<string, bool>
 */
function wi_setup_checklist_get_manual_done( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return array();
	}
	$stored = get_option( 'wi_setup_checklist_manual_' . $webinar_id, array() );
	return is_array( $stored ) ? array_map( 'wp_validate_boolean', $stored ) : array();
}

/**
 * Checklist step IDs (single source).
 *
 * @return string[]
 */
function wi_setup_checklist_step_ids() {
	return array(
		'registration',
		'thankyou',
		'video',
		'emails',
		'lead_transfer',
		'preflight',
		'participant_journey',
	);
}

/**
 * Optional sub-step keys (manual checkboxes, not counted in required progress).
 *
 * @return string[]
 */
function wi_setup_checklist_sub_step_ids() {
	return array(
		'participant_journey_working',
		'lead_transfer_webhook',
		'lead_transfer_html',
		'lead_transfer_admin',
	);
}

/**
 * Step ids allowed for manual save (main + sub).
 *
 * @return string[]
 */
function wi_setup_checklist_allowed_manual_step_ids() {
	return array_merge( wi_setup_checklist_step_ids(), wi_setup_checklist_sub_step_ids() );
}

/**
 * Whether any site webhook is active.
 *
 * @return bool
 */
function wi_setup_checklist_has_active_webhooks() {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_webhooks';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE is_active = 1" ) > 0;
}

/**
 * Whether HTML/AR subscription URL is configured on the campaign.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_has_html_subscription( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$ar_url = isset( $webinar_data->ar_url ) ? trim( (string) $webinar_data->ar_url ) : '';
	return '' !== $ar_url;
}

/**
 * Whether admin registration notification email is enabled.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_has_admin_notification( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$show = isset( $webinar_data->get_registration_notices_state ) && 'show' === (string) $webinar_data->get_registration_notices_state;
	if ( ! $show ) {
		return false;
	}
	return wi_registration_notice_can_send( $webinar_data );
}

/**
 * Sub-checkboxes after incognito test (transfer paths configured on this site/campaign).
 *
 * @param object|null $webinar_data Campaign object.
 * @return array<int, array{id:string,label:string,group:string}>
 */
function wi_setup_checklist_lead_transfer_verify_sub_steps( $webinar_data ) {
	$subs = array();
	if ( wi_setup_checklist_has_active_webhooks() ) {
		$subs[] = array(
			'id'    => 'lead_transfer_webhook',
			'label' => __( 'Webhook: lead received after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	if ( wi_setup_checklist_has_html_subscription( $webinar_data ) ) {
		$subs[] = array(
			'id'    => 'lead_transfer_html',
			'label' => __( 'HTML subscription: lead transferred after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	if ( wi_setup_checklist_has_admin_notification( $webinar_data ) ) {
		$subs[] = array(
			'id'    => 'lead_transfer_admin',
			'label' => __( 'Admin notification: email received after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	return $subs;
}

/**
 * Sub-checkboxes for participant journey (incognito test + transfer verify).
 *
 * @param object|null $webinar_data Campaign object.
 * @return array<int, array{id:string,label:string,group:string}>
 */
function wi_setup_checklist_participant_journey_sub_steps( $webinar_data ) {
	$subs = array(
		array(
			'id'    => 'participant_journey_working',
			'label' => __( 'User journey working', 'webinar-ignition' ),
			'group' => 'required-sub',
		),
	);
	return array_merge( $subs, wi_setup_checklist_lead_transfer_verify_sub_steps( $webinar_data ) );
}

/**
 * Step group: required (progress bar) vs optional.
 *
 * @param string $step_id Step key.
 * @return string required|optional
 */
function wi_setup_checklist_step_group( $step_id ) {
	$optional = array( 'lead_transfer' );
	return in_array( $step_id, $optional, true ) ? 'optional' : 'required';
}

/**
 * Whether campaign has a real video/live source (not starter placeholder only).
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_video_is_set( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$starter_urls = array(
		'https://demo.webinarignition.com/wp-content/uploads/wi-15-demo-woo-3-optim.mp4',
	);
	$integration = isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '';
	$embed       = isset( $webinar_data->webinar_live_video ) ? trim( (string) $webinar_data->webinar_live_video ) : '';
	$youtube     = isset( $webinar_data->webinar_youtube_url ) ? trim( (string) $webinar_data->webinar_youtube_url ) : '';
	$iframe      = isset( $webinar_data->webinar_iframe_source ) ? trim( (string) $webinar_data->webinar_iframe_source ) : '';
	$auto_url    = isset( $webinar_data->auto_video_url ) ? trim( (string) $webinar_data->auto_video_url ) : '';
	$auto_url2   = isset( $webinar_data->auto_video_url2 ) ? trim( (string) $webinar_data->auto_video_url2 ) : '';
	$hms_tmpl    = isset( $webinar_data->hunderedms_template ) ? trim( (string) $webinar_data->hunderedms_template ) : '';
	$hms_sub     = isset( $webinar_data->hundered_ms_template_subdomain ) ? trim( (string) $webinar_data->hundered_ms_template_subdomain ) : '';
	$hms_room    = isset( $webinar_data->hunderedms_template_room_id ) ? trim( (string) $webinar_data->hunderedms_template_room_id ) : '';

	if ( '' !== $embed || '' !== $youtube || '' !== $iframe ) {
		return true;
	}
	if ( '' !== $auto_url && ! in_array( $auto_url, $starter_urls, true ) ) {
		return true;
	}
	if ( '' !== $auto_url2 && ! in_array( $auto_url2, $starter_urls, true ) ) {
		return true;
	}
	if ( '100_ms_integration' === $integration || '' !== $hms_tmpl || '' !== $hms_sub || '' !== $hms_room ) {
		return true;
	}
	if ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
		return true;
	}
	return false;
}

/**
 * Human-readable auto-detect result for the video checklist step.
 *
 * @param object|null $webinar_data Campaign object.
 * @return string Empty when video is not set.
 */
function wi_setup_checklist_video_auto_detect_label( $webinar_data ) {
	if ( ! wi_setup_checklist_video_is_set( $webinar_data ) ) {
		return '';
	}

	$starter_urls = array(
		'https://demo.webinarignition.com/wp-content/uploads/wi-15-demo-woo-3-optim.mp4',
	);
	$auto_url    = isset( $webinar_data->auto_video_url ) ? trim( (string) $webinar_data->auto_video_url ) : '';
	$auto_url2   = isset( $webinar_data->auto_video_url2 ) ? trim( (string) $webinar_data->auto_video_url2 ) : '';
	$has_real_auto = ( '' !== $auto_url && ! in_array( $auto_url, $starter_urls, true ) )
		|| ( '' !== $auto_url2 && ! in_array( $auto_url2, $starter_urls, true ) );

	$use_global = function_exists( 'wi_streaming_use_global_100ms' ) && wi_streaming_use_global_100ms( $webinar_data );
	$scope      = $use_global
		? __( 'global settings', 'webinar-ignition' )
		: __( 'individual settings', 'webinar-ignition' );

	$live_type = '';
	if ( function_exists( 'wi_infer_current_webinar_streaming_type' ) ) {
		$live_type = wi_infer_current_webinar_streaming_type( $webinar_data );
	} elseif ( function_exists( 'wi_get_effective_video_integration_for_display' ) ) {
		$live_type = wi_get_effective_video_integration_for_display( $webinar_data );
	} else {
		$live_type = isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '';
		if ( 'video_sdk' === $live_type ) {
			$live_type = '100_ms_integration';
		}
	}

	if ( '' === $live_type && $use_global && function_exists( 'wi_get_global_streaming_profile' ) ) {
		$global_profile = wi_get_global_streaming_profile();
		$live_type      = isset( $global_profile['video_integration'] ) ? (string) $global_profile['video_integration'] : '';
	}

	if ( '' === $live_type && function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
		$live_type = '100_ms_integration';
	}

	if ( '' === $live_type && $has_real_auto ) {
		return sprintf(
			/* translators: %s: individual settings */
			__( 'Recording from %s', 'webinar-ignition' ),
			__( 'individual settings', 'webinar-ignition' )
		);
	}

	$video_type = '';
	if ( $use_global && function_exists( 'wi_get_global_streaming_profile' ) ) {
		$global_profile = wi_get_global_streaming_profile();
		$video_type     = isset( $global_profile['webinar_video_type_toggle'] ) ? (string) $global_profile['webinar_video_type_toggle'] : '';
	} elseif ( function_exists( 'wi_resolve_webinar_video_type_toggle_for_display' ) ) {
		$video_type = wi_resolve_webinar_video_type_toggle_for_display( $webinar_data );
	} else {
		$video_type = isset( $webinar_data->webinar_video_type_toggle ) ? (string) $webinar_data->webinar_video_type_toggle : '';
	}

	if ( '100_ms_integration' === $live_type ) {
		return sprintf(
			/* translators: %s: global settings or individual settings */
			__( '100ms from %s', 'webinar-ignition' ),
			$scope
		);
	}

	if ( 'embeded_video' === $live_type ) {
		if ( 'youtube' === $video_type ) {
			return sprintf(
				/* translators: %s: global settings or individual settings */
				__( 'YT from %s', 'webinar-ignition' ),
				$scope
			);
		}
		return sprintf(
			/* translators: %s: global settings or individual settings */
			__( 'Embedded video from %s', 'webinar-ignition' ),
			$scope
		);
	}

	if ( $has_real_auto ) {
		return sprintf(
			/* translators: %s: individual settings */
			__( 'Recording from %s', 'webinar-ignition' ),
			__( 'individual settings', 'webinar-ignition' )
		);
	}

	return __( 'Detected automatically', 'webinar-ignition' );
}



/**
 * Whether the campaign is published (not draft).
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_webinar_is_published( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$status = isset( $webinar_data->webinar_status ) ? (string) $webinar_data->webinar_status : 'published';
	return 'draft' !== $status;
}

/**
 * Checklist label for participant journey (reflects publish state).
 *
 * @param object|null $webinar_data Campaign object.
 * @return string
 */
function wi_setup_checklist_participant_journey_label( $webinar_data ) {
	if ( wi_setup_checklist_webinar_is_published( $webinar_data ) ) {
		return __( 'Published webinar and Participant journey tested in incognito', 'webinar-ignition' );
	}
	return __( 'Publish webinar and Participant journey tested in incognito', 'webinar-ignition' );
}

/**
 * Headline when required setup steps are complete.
 *
 * @return string
 */
function wi_setup_checklist_complete_success_message() {
	return __( 'Share your webinar live and get first leads', 'webinar-ignition' );
}


/**
 * Preflight score threshold for setup checklist (strictly over this value).
 *
 * @return int
 */
function wi_setup_checklist_preflight_threshold() {
	return 90;
}

/**
 * Last known preflight score for a webinar (from history).
 *
 * @param int $webinar_id Webinar ID.
 * @return int|null Score 0–100, or null if never checked.
 */
function wi_setup_checklist_preflight_score( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return null;
	}
	$history = get_option( 'wi_preflight_history', array() );
	if ( ! is_array( $history ) || empty( $history ) ) {
		return null;
	}
	for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
		if ( ! isset( $history[ $i ]['webinar_id'], $history[ $i ]['score'] ) ) {
			continue;
		}
		if ( absint( $history[ $i ]['webinar_id'] ) === $webinar_id ) {
			return (int) $history[ $i ]['score'];
		}
	}
	return null;
}

/**
 * Whether preflight checklist step is auto-done.
 *
 * @param int $webinar_id Webinar ID.
 * @return bool
 */
function wi_setup_checklist_preflight_is_done( $webinar_id ) {
	if ( ! function_exists( 'wi_preflight_enabled' ) || ! wi_preflight_enabled() ) {
		return false;
	}
	$score = wi_setup_checklist_preflight_score( $webinar_id );
	return null !== $score && $score > wi_setup_checklist_preflight_threshold();
}

/**
 * Preflight auto-state for checklist JS (over|under).
 *
 * @param int      $webinar_id Webinar ID.
 * @param int|null $score      Optional score override.
 * @return string over|under
 */
function wi_setup_checklist_preflight_auto_state( $webinar_id, $score = null ) {
	if ( null === $score ) {
		$score = wi_setup_checklist_preflight_score( $webinar_id );
	}
	return ( null !== $score && (int) $score > wi_setup_checklist_preflight_threshold() ) ? 'over' : 'under';
}

/**
 * Sync preflight checklist manual done with score (check/uncheck once per state change).
 *
 * @param int      $webinar_id Webinar ID.
 * @param int|null $score      Optional score override.
 */
function wi_setup_checklist_sync_preflight_manual( $webinar_id, $score = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! function_exists( 'wi_preflight_enabled' ) || ! wi_preflight_enabled() ) {
		return;
	}
	if ( null === $score ) {
		$score = wi_setup_checklist_preflight_score( $webinar_id );
	}
	$should_done = null !== $score && (int) $score > wi_setup_checklist_preflight_threshold();
	$manual      = wi_setup_checklist_get_manual_done( $webinar_id );
	$current     = ! empty( $manual['preflight'] );
	if ( $should_done === $current ) {
		return;
	}
	wi_setup_checklist_set_manual_done( $webinar_id, 'preflight', $should_done );
}

/**
 * Dynamic hint HTML for preflight checklist step.
 *
 * @param int $webinar_id Webinar ID.
 * @return string
 */
function wi_setup_checklist_preflight_hint_html( $webinar_id ) {
	$score       = wi_setup_checklist_preflight_score( $webinar_id );
	$threshold   = wi_setup_checklist_preflight_threshold();
	$pct_display = null === $score ? '—' : ( (string) $score . '%' );
	$pct_span    = '<span id="wi-setup-preflight-pct" data-wi-preflight-threshold="' . esc_attr( (string) $threshold ) . '">' . esc_html( $pct_display ) . '</span>';
	return sprintf(
		/* translators: 1: preflight threshold (e.g. 90%), 2: current preflight percentage (may include HTML span). */
		_x( 'Get Preflight above %1$s so mail and reminders are ready — right now it is %2$s.', 'admin_marketing', 'webinar-ignition' ),
		'90%',
		$pct_span
	);
}

/**
 * Auto-detected done state for a checklist step.
 *
 * @param string      $step_id      Step key.
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_item_auto_done( $step_id, $webinar_data ) {
	if ( 'video' === $step_id ) {
		return wi_setup_checklist_video_is_set( $webinar_data );
	}
	if ( 'lead_transfer' === $step_id && function_exists( 'wi_lead_transfer_is_webhooks_only_optimal' ) ) {
		return wi_lead_transfer_is_webhooks_only_optimal( $webinar_data );
	}
	if ( 'preflight' === $step_id ) {
		$wid = is_object( $webinar_data ) && ! empty( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		return wi_setup_checklist_preflight_is_done( $wid );
	}
	return false;
}

/**
 * Effective done: manual checkbox OR auto-detect.
 *
 * @param string      $step_id      Step key.
 * @param array       $manual_done  Stored manual flags.
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_item_is_done( $step_id, $manual_done, $webinar_data ) {
	if ( ! empty( $manual_done[ $step_id ] ) ) {
		return true;
	}
	return wi_setup_checklist_item_auto_done( $step_id, $webinar_data );
}

/**
 * Progress counts for required vs all items.
 *
 * @param array<int, array<string, mixed>> $items Checklist items.
 * @return array{required_done:int,required_total:int,required_pct:int,all_done:int,all_total:int}
 */
function wi_setup_checklist_progress_counts( $items, $manual_done = array() ) {
	$required_done  = 0;
	$required_total = 0;
	$all_done       = 0;
	$all_total      = count( $items );
	$manual_done    = is_array( $manual_done ) ? $manual_done : array();
	foreach ( $items as $item ) {
		$step_id = isset( $item['id'] ) ? $item['id'] : '';
		$group   = isset( $item['group'] ) ? $item['group'] : wi_setup_checklist_step_group( $step_id );
		$manual  = ! empty( $manual_done[ $step_id ] );
		if ( 'required' === $group ) {
			++$required_total;
			if ( $manual ) {
				++$required_done;
			}
		}
		if ( $manual ) {
			++$all_done;
		}
	}
	$required_pct = $required_total > 0 ? (int) round( ( $required_done / $required_total ) * 100 ) : 0;
	return array(
		'required_done'  => $required_done,
		'required_total' => $required_total,
		'required_pct'   => $required_pct,
		'all_done'       => $all_done,
		'all_total'      => $all_total,
	);
}

/**
 * Compact setup progress label for webinar list rows.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object.
 * @param object|null $data         Dashboard row object.
 * @return array{label:string,complete:bool}|null Null when checklist hidden for this webinar.
 */
function wi_setup_checklist_list_badge( $webinar_id, $webinar_data, $data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! is_object( $webinar_data ) ) {
		return null;
	}
	$should_show = wi_setup_checklist_should_show( $webinar_id, $webinar_data, $data );
	$items       = wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data, ! $should_show );
	if ( empty( $items ) ) {
		return null;
	}
	$manual_done = wi_setup_checklist_get_manual_done( $webinar_id );
	$progress    = wi_setup_checklist_progress_counts( $items, $manual_done );
	if ( $progress['required_total'] <= 0 ) {
		return null;
	}
	if ( $progress['required_done'] >= $progress['required_total'] ) {
		return array(
			'label'    => __( 'Share more', 'webinar-ignition' ),
			'complete' => true,
		);
	}
	if ( ! $should_show ) {
		return null;
	}
	return array(
		'label'    => sprintf(
			'%d/%d',
			(int) $progress['required_done'],
			(int) $progress['required_total']
		),
		'complete' => false,
	);
}

/**
 * Whether checklist body is collapsed for this user/webinar.
 *
 * @param int $webinar_id Webinar ID.
 * @param int $user_id    User ID (0 = current).
 * @return bool
 */
function wi_setup_checklist_is_collapsed( $webinar_id, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || $webinar_id <= 0 ) {
		return false;
	}
	return 'yes' === get_user_meta( $user_id, 'wi_setup_checklist_collapsed_' . absint( $webinar_id ), true );
}

/**
 * @param int  $webinar_id Webinar ID.
 * @param bool $collapsed  Collapsed state.
 * @param int  $user_id    User ID (0 = current).
 */
function wi_setup_checklist_set_collapsed( $webinar_id, $collapsed, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || $webinar_id <= 0 ) {
		return;
	}
	update_user_meta( $user_id, 'wi_setup_checklist_collapsed_' . absint( $webinar_id ), $collapsed ? 'yes' : 'no' );
}

/**
 * Live demo links for 100% share block (Thursday EN, Wednesday DE).
 *
 * @return array<int, array{label:string,url:string}>
 */
function wi_setup_checklist_live_demo_links() {
	return array(
		array(
			'label' => __( 'Thursday (English)', 'webinar-ignition' ),
			'url'   => 'https://webinarignition.com/the-webinar-driving-school/',
		),
		array(
			'label' => __( 'Wednesday (German)', 'webinar-ignition' ),
			'url'   => 'https://webinar.campfiremarketing.de/webinar-fahrschule/',
		),
	);
}

/**
 * Hint copy with inline live-webinar links.
 *
 * @return string Safe HTML.
 */
function wi_setup_checklist_live_webinars_hint_html() {
	$links = wi_setup_checklist_live_demo_links();
	if ( count( $links ) < 2 ) {
		return esc_html_x( 'Ask questions, get solutions and ideas — join our live webinars anytime.', 'admin_marketing', 'webinar-ignition' );
	}
	$en_link = '<a href="' . esc_url( $links[0]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[0]['label'] ) . '</a>';
	$de_link = '<a href="' . esc_url( $links[1]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[1]['label'] ) . '</a>';
	$html    = sprintf(
		/* translators: 1: Thursday English link, 2: Wednesday German link */
		_x( 'Ask questions, get solutions and ideas — join our live webinars anytime: %1$s, %2$s.', 'admin_marketing', 'webinar-ignition' ),
		$en_link,
		$de_link
	);
	return wp_kses(
		$html,
		array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	);
}

/**
 * 100% share block — live webinar links (no separate Experience heading).
 *
 * @return string Safe HTML.
 */
function wi_setup_checklist_complete_live_hint_html() {
	$links = wi_setup_checklist_live_demo_links();
	if ( count( $links ) < 2 ) {
		return esc_html_x( 'Share your webinar live and get first leads. — join our live webinars anytime.', 'admin_marketing', 'webinar-ignition' );
	}
	$en_link = '<a href="' . esc_url( $links[0]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[0]['label'] ) . '</a>';
	$de_link = '<a href="' . esc_url( $links[1]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[1]['label'] ) . '</a>';
	$html    = sprintf(
		/* translators: 1: Thursday English link, 2: Wednesday German link */
		_x( 'Share your webinar live and get first leads. — join our live webinars anytime: %1$s, %2$s.', 'admin_marketing', 'webinar-ignition' ),
		$en_link,
		$de_link
	);
	return wp_kses(
		$html,
		array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	);
}

/**
 * @param int    $webinar_id Webinar ID.
 * @param string $step_id    Step key.
 * @param bool   $done       Checked state.
 */
function wi_setup_checklist_set_manual_done( $webinar_id, $step_id, $done ) {
	$webinar_id = absint( $webinar_id );
	$step_id    = sanitize_key( $step_id );
	if ( $webinar_id <= 0 || '' === $step_id ) {
		return;
	}
	$allowed = wi_setup_checklist_allowed_manual_step_ids();
	if ( ! in_array( $step_id, $allowed, true ) ) {
		return;
	}
	$stored              = wi_setup_checklist_get_manual_done( $webinar_id );
	$stored[ $step_id ]  = (bool) $done;
	update_option( 'wi_setup_checklist_manual_' . $webinar_id, $stored, false );

	if ( $done ) {
		$is_complete = false;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			if ( is_object( $webinar_data ) ) {
				$items    = wi_setup_checklist_get_items( $webinar_id, $webinar_data, null, true );
				$manual   = wi_setup_checklist_get_manual_done( $webinar_id );
				$progress = wi_setup_checklist_progress_counts( $items, $manual );
				$is_complete = $progress['required_total'] > 0 && $progress['required_done'] >= $progress['required_total'];
			}
		}
		do_action( 'wi_usage_insights_checklist_changed', $webinar_id, $step_id, true, $is_complete );
	}
}

/**
 * WI registration pages linked to a campaign (Template 1–3 + custom / page-builder).
 *
 * @param int $webinar_id Webinar ID.
 * @return WP_Post[]
 */
function wi_get_campaign_registration_page_posts( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return array();
	}
	$pages = array();
	$seen  = array();

	$template_pages = array();
	if ( function_exists( 'get_webinar_registration_pages' ) ) {
		$template_pages = get_webinar_registration_pages( $webinar_id );
	}
	if ( empty( $template_pages ) ) {
		$template_pages = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => -1,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $webinar_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => 'webinarignition_registration_page_number',
						'compare' => 'EXISTS',
					),
				),
				'orderby'        => 'meta_value_num',
				'meta_key'       => 'webinarignition_registration_page_number',
				'order'          => 'ASC',
			)
		);
	}
	foreach ( (array) $template_pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( isset( $seen[ $pid ] ) ) {
			continue;
		}
		$pages[]       = $page;
		$seen[ $pid ] = true;
	}

	$custom_ids = array();
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
			$custom_ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
		}
	}
	foreach ( $custom_ids as $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || isset( $seen[ $page_id ] ) ) {
			continue;
		}
		$page = get_post( $page_id );
		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			$pages[]            = $page;
			$seen[ $page_id ] = true;
		}
	}

	$linked_pages = get_posts(
		array(
			'post_type'      => 'page',
			'posts_per_page' => -1,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'meta_query'     => array(
				array(
					'key'   => 'webinarignitionx_webinar_id',
					'value' => $webinar_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	foreach ( (array) $linked_pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( isset( $seen[ $pid ] ) ) {
			continue;
		}
		if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_thank_you_page', true ) ) {
			continue;
		}
		if ( (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true ) > 0 ) {
			continue;
		}
		$pages[]       = $page;
		$seen[ $pid ] = true;
	}

	return $pages;
}

/**
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @return int[]
 */
function wi_get_registration_template_page_ids( $webinar_id, $webinar_data = null ) {
	$pages = wi_get_campaign_registration_page_posts( $webinar_id );
	$ids   = array();
	foreach ( $pages as $page ) {
		if ( $page instanceof WP_Post ) {
			$ids[] = (int) $page->ID;
		}
	}
	return array_values( array_filter( array_unique( $ids ) ) );
}

/**
 * Active WI template registration pages for a campaign.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @return int[]
 */
function wi_get_registration_template_active_ids( $webinar_id, $webinar_data = null ) {
	$webinar_id   = absint( $webinar_id );
	$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
	if ( empty( $template_ids ) ) {
		return array();
	}
	$selected = array();
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
		$selected = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
	}
	$active = array_values( array_intersect( $template_ids, $selected ) );
	if ( ! empty( $active ) ) {
		return $active;
	}
	foreach ( wi_get_campaign_registration_page_posts( $webinar_id ) as $page ) {
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			$active[] = (int) $page->ID;
		}
	}
	$active = array_values( array_intersect( $template_ids, $active ) );
	if ( ! empty( $active ) ) {
		return $active;
	}
	return array( (int) end( $template_ids ) );
}


/**
 * Admin UI: resolve default registration page ID (checklist + sidebar share one source).
 *
 * @param int         $webinar_id       Webinar ID.
 * @param object|null $webinar_data     Campaign object.
 * @param int[]|null  $allowed_page_ids Optional allowlist (e.g. custom_registration_page selection).
 * @return int Post ID or 0.
 */
function wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data = null, $allowed_page_ids = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return 0;
	}
	if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	}
	if ( ! is_object( $webinar_data ) ) {
		return 0;
	}

	$saved = 0;
	if ( isset( $webinar_data->default_registration_page ) ) {
		$saved = absint( $webinar_data->default_registration_page );
		if ( $saved > 0 && 'page' !== get_post_type( $saved ) ) {
			$saved = 0;
		}
	} elseif ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
		$saved = (int) wi_get_default_registration_page_id_for_campaign( $webinar_id );
	} else {
		$saved = 0;
	}

	if ( null === $allowed_page_ids ) {
		$allowed_page_ids = array();
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			$allowed_page_ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
		}
		if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
			$allowed_page_ids = wi_campaign_filter_registration_selection_page_ids( $allowed_page_ids );
		}
		$template_active = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
		if ( ! empty( $template_active ) ) {
			if ( ! empty( $allowed_page_ids ) ) {
				$template_ids          = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
				$non_template_allowed = array_values( array_diff( $allowed_page_ids, $template_ids ) );
				$intersect = array_values( array_intersect( $allowed_page_ids, $template_active ) );
				$allowed_page_ids = ! empty( $intersect ) ? $intersect : $template_active;
				$allowed_page_ids = array_values( array_unique( array_merge( $allowed_page_ids, $non_template_allowed ) ) );
			} else {
				$allowed_page_ids = $template_active;
			}
		}
	} else {
		$allowed_page_ids = array_values( array_filter( array_map( 'absint', (array) $allowed_page_ids ) ) );
	}

	if ( $saved > 0 && ! empty( $allowed_page_ids ) && ! in_array( $saved, $allowed_page_ids, true ) ) {
		$saved = 0;
	}

	if ( $saved > 0 ) {
		return $saved;
	}

	if ( ! empty( $allowed_page_ids ) ) {
		if ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ) {
			return wi_pick_last_campaign_registration_page_id( $allowed_page_ids, $webinar_id );
		}
		return (int) end( $allowed_page_ids );
	}

	return 0;
}

/**
 * Publish checked templates; draft unchecked; set default fallback + custom_registration_page merge.
 *
 * @param int    $webinar_id       Webinar ID.
 * @param int[]  $active_ids       Template page IDs to keep live.
 * @param int    $default_page_id  Default fallback page ID.
 * @param object $webinar_data     Campaign object (mutated).
 * @return object
 */
function wi_sync_registration_templates_selection( $webinar_id, $active_ids, $default_page_id, $webinar_data ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}
	$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
	if ( empty( $template_ids ) ) {
		return $webinar_data;
	}
	$existing = isset( $webinar_data->custom_registration_page )
		? array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) )
		: array();
	$non_template = array_values( array_diff( $existing, $template_ids ) );
	if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
		$non_template = wi_campaign_filter_registration_selection_page_ids( $non_template );
	}
	$active_ids = array_values( array_intersect( array_map( 'absint', (array) $active_ids ), $template_ids ) );
	if ( empty( $active_ids ) ) {
		$active_ids = array( (int) end( $template_ids ) );
	}
	$default_page_id = absint( $default_page_id );
	if ( $default_page_id <= 0 || ( ! in_array( $default_page_id, $active_ids, true ) && ! in_array( $default_page_id, $non_template, true ) ) ) {
		$saved_default = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
		$default_page_id = ( $saved_default > 0 && ( in_array( $saved_default, $active_ids, true ) || in_array( $saved_default, $non_template, true ) ) ) ? $saved_default : ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ? wi_pick_last_campaign_registration_page_id( $active_ids, $webinar_id ) : (int) end( $active_ids ) );
	}
	foreach ( $template_ids as $page_id ) {
		$new_status = in_array( $page_id, $active_ids, true ) ? 'publish' : 'draft';
		if ( get_post_status( $page_id ) !== $new_status ) {
			wp_update_post(
				array(
					'ID'          => $page_id,
					'post_status' => $new_status,
				)
			);
		}
	}
	$webinar_data->custom_registration_page  = array_values( array_unique( array_merge( $non_template, $active_ids ) ) );
	$webinar_data->default_registration_page = (string) $default_page_id;
	return $webinar_data;
}

/**
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object.
 * @return int Registration page post ID.
 */
function wi_setup_checklist_registration_page_id( $webinar_id, $webinar_data, $data = null ) {
	if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
		$pid = wi_get_default_registration_page_id_for_campaign( (int) $webinar_id );
		if ( $pid > 0 ) {
			return $pid;
		}
	}
	if ( is_object( $data ) && ! empty( $data->postID ) ) {
		return (int) $data->postID;
	}
	if ( class_exists( 'WebinarignitionManager' ) ) {
		return (int) WebinarignitionManager::webinarignition_get_webinar_post_id( (int) $webinar_id );
	}
	return 0;
}

/**
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object.
 * @return int Thank-you page post ID (0 if legacy-only).
 */
function wi_setup_checklist_thankyou_page_id( $webinar_data, $data = null ) {
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_thankyou_page ) ) {
		$pid = absint( $webinar_data->custom_thankyou_page );
		if ( $pid > 0 && get_post( $pid ) ) {
			return $pid;
		}
	}
	return 0;
}

/**
 * Setup checklist steps — manual done only (default content does not auto-complete).
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object (postID, etc.).
 * @return array<int, array<string, mixed>>
 */
function wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data = null, $ignore_age = false ) {
	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id || ! is_object( $webinar_data ) ) {
		return array();
	}
	if ( ! $ignore_age && ! wi_setup_checklist_should_show( $webinar_id, $webinar_data, $data ) ) {
		return array();
	}

	$manual_done = wi_setup_checklist_get_manual_done( $webinar_id );
	$base_admin  = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $webinar_id );

	$reg_pages    = wi_get_campaign_registration_page_posts( $webinar_id );
	$reg_active    = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
	$reg_default   = wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data );
	$reg_rows = array();
	foreach ( $reg_pages as $reg_page ) {
		if ( ! ( $reg_page instanceof WP_Post ) ) {
			continue;
		}
		$page_number = (int) get_post_meta( $reg_page->ID, 'webinarignition_registration_page_number', true );
		if ( $page_number <= 0 ) {
			$page_number = count( $reg_rows ) + 1;
		}
		$reg_rows[] = array(
			'id'         => (int) $reg_page->ID,
			'number'     => $page_number,
			'title'      => get_the_title( $reg_page->ID ),
			'status'     => $reg_page->post_status,
			'edit_url'   => get_edit_post_link( $reg_page->ID, 'raw' ),
			'view_url'   => get_permalink( $reg_page->ID ),
			'is_default' => ( (int) $reg_page->ID === (int) $reg_default ),
			'is_active'  => in_array( (int) $reg_page->ID, $reg_active, true ),
		);
	}
	$reg_page_id = $reg_default;
	$reg_edit    = $reg_page_id > 0 ? get_edit_post_link( $reg_page_id, 'raw' ) : '';
	$reg_view    = $reg_page_id > 0 ? get_permalink( $reg_page_id ) : '';

	$ty_page_id = wi_setup_checklist_thankyou_page_id( $webinar_data, $data );
	$ty_edit    = $ty_page_id > 0 ? get_edit_post_link( $ty_page_id, 'raw' ) : '';
	$ty_view    = $ty_page_id > 0 ? get_permalink( $ty_page_id ) : '';
	if ( '' === $ty_view && is_object( $data ) && ! empty( $data->postID ) && function_exists( 'wi_admin_safe_preview_url' ) ) {
		$ty_view = wi_admin_safe_preview_url( (int) $data->postID, array( 'thankyou' => '', 'lid' => '[lead_id]', 'preview' => 'true' ) );
	}

	$ty_actions = array(
		array(
			'label'   => __( 'Thank-you settings', 'webinar-ignition' ),
			'url'     => $base_admin . '&wi_tab=tab4',
			'tab'     => 'tab4',
			'section' => 'we_edit_ty_video',
		),
	);
	if ( '' !== $ty_edit ) {
		$ty_actions[] = array(
			'label'    => __( 'Edit', 'webinar-ignition' ),
			'url'      => $ty_edit,
			'external' => true,
		);
	}
	if ( '' !== $ty_view ) {
		$ty_actions[] = array(
			'label'    => __( 'Preview', 'webinar-ignition' ),
			'url'      => $ty_view,
			'external' => true,
		);
	}

	$reg_actions = array(
		array(
			'label'   => __( 'Registration settings', 'webinar-ignition' ),
			'url'     => $base_admin . '&wi_tab=tab1',
			'tab'     => 'tab1',
			'scroll'  => '#wi-reg-pages-panel',
		),
	);
	if ( '' !== $reg_edit ) {
		$reg_actions[] = array(
			'label'    => __( 'Edit', 'webinar-ignition' ),
			'url'      => $reg_edit,
			'external' => true,
		);
	}
	if ( '' !== $reg_view ) {
		$reg_actions[] = array(
			'label'    => __( 'Preview', 'webinar-ignition' ),
			'url'      => $reg_view,
			'external' => true,
		);
	}

	$items = array(
		array(
			'id'          => 'registration',
			'label'       => __( 'Registration pages reviewed', 'webinar-ignition' ),
			'hint'        => _x( 'Pick which registration pages stay live and one fallback for broken links — a quick check saves confusion on launch day.', 'admin_marketing', 'webinar-ignition' ),
			'group'       => 'required',
			'done'        => ! empty( $manual_done['registration'] ),
			'auto_done'   => wi_setup_checklist_item_auto_done( 'registration', $webinar_data ),
			'tab'         => 'tab1',
			'url'         => $base_admin . '&wi_tab=tab1',
			'scroll'      => '#wi-reg-pages-panel',
			'edit_url'    => $reg_edit,
			'view_url'    => $reg_view,
			'edit_label'  => __( 'Edit page', 'webinar-ignition' ),
			'actions'     => $reg_actions,
			'reg_pages'    => $reg_rows,
			'reg_active'   => $reg_active,
			'reg_default'  => $reg_default,
		),
		array(
			'id'      => 'thankyou',
			'label'   => __( 'Thank-you page reviewed', 'webinar-ignition' ),
			'hint'    => _x( 'Open your thank-you page once as if you had just signed up — you will see whether the message and links feel clear and welcoming.', 'admin_marketing', 'webinar-ignition' ),
			'group'   => 'required',
			'done'    => ! empty( $manual_done['thankyou'] ),
			'auto_done' => wi_setup_checklist_item_auto_done( 'thankyou', $webinar_data ),
			'actions' => $ty_actions,
		),
		array(
			'id'        => 'video',
			'label'     => __( 'Video or live room set up', 'webinar-ignition' ),
			'hint'      => _x( 'Upload your recording or connect your live stream — placeholders do not count; your participants need real content to trust you.', 'admin_marketing', 'webinar-ignition' ),
			'group'     => 'required',
			'done'            => ! empty( $manual_done['video'] ),
			'auto_done'       => wi_setup_checklist_item_auto_done( 'video', $webinar_data ),
			'auto_done_label' => wi_setup_checklist_video_auto_detect_label( $webinar_data ),
			'tab'             => 'tab2',
			'url'       => $base_admin . '&wi_tab=tab2',
			'section'   => 'we_edit_webinar_video',
			'edit_url'  => '',
			'view_url'  => '',
			'edit_label'=> '',
			'cta'       => __( 'Add video', 'webinar-ignition' ),
		),
		array(
			'id'        => 'emails',
			'label'     => __( 'Reminder emails reviewed', 'webinar-ignition' ),
			'hint'      => _x( 'Skim each reminder email — a few personal words make them feel trustworthy before the first real sign-ups arrive.', 'admin_marketing', 'webinar-ignition' ),
			'group'     => 'required',
			'done'      => ! empty( $manual_done['emails'] ),
			'auto_done' => wi_setup_checklist_item_auto_done( 'emails', $webinar_data ),
			'tab'       => 'tab8',
			'url'       => $base_admin . '&wi_tab=tab8',
			'section'   => 'we_edit_email_signup',
			'edit_url'  => '',
			'view_url'  => '',
			'edit_label'=> '',
			'cta'       => __( 'Review emails', 'webinar-ignition' ),
		),
		array(
			'id'                   => 'lead_transfer',
			'label'                => __( 'Lead transfer setup and reviewed (optional)', 'webinar-ignition' ),
			'hint'                 => _x( 'Set up webhooks or HTML subscription first (buttons below). Webhooks-only is smoothest — leave the AR redirect empty so participants never wait on a slow redirect.', 'admin_marketing', 'webinar-ignition' ),
			'group'                => 'optional',
			'done'                 => ! empty( $manual_done['lead_transfer'] ),
			'auto_done'            => wi_setup_checklist_item_auto_done( 'lead_transfer', $webinar_data ),
			'lead_transfer_optimal'=> function_exists( 'wi_lead_transfer_is_webhooks_only_optimal' ) && wi_lead_transfer_is_webhooks_only_optimal( $webinar_data ),
			'actions'              => array(
				array(
					'label'    => __( 'Webhooks', 'webinar-ignition' ),
					'url'      => admin_url( 'admin.php?page=webinarignition_settings&tab=webhooks' ),
					'external' => true,
				),
				array(
					'label'   => __( 'HTML subscription code', 'webinar-ignition' ),
					'url'     => $base_admin . '&wi_tab=tab3',
					'tab'     => 'tab3',
					'section' => 'we_edit_lp_ar',
					'scroll'  => '#ar_code',
				),
			),
		),
	);
	if ( function_exists( 'wi_preflight_enabled' ) && wi_preflight_enabled() ) {
		$items[] = array(
			'id'              => 'preflight',
			'label'           => __( 'Preflight', 'webinar-ignition' ),
			'hint_html'       => wi_setup_checklist_preflight_hint_html( $webinar_id ),
			'group'           => 'required',
			'done'            => ! empty( $manual_done['preflight'] ),
			'auto_done'       => wi_setup_checklist_preflight_is_done( $webinar_id ),
			'auto_done_label' => __( 'Preflight above 90%', 'webinar-ignition' ),
			'url'             => '#wi-preflight-widget',
			'cta'             => __( 'Preflight', 'webinar-ignition' ),
			'scroll'          => '#wi-preflight-widget',
		);
	}
	$items[] = array(
			'id'          => 'participant_journey',
			'label'       => wi_setup_checklist_participant_journey_label( $webinar_data ),
			'hint'        => _x( 'After lead transfer: open a private window, sign up with a test email, and walk sign-up → thank-you (and the join link if live). Five minutes now saves stress on launch day.', 'admin_marketing', 'webinar-ignition' ),
			'hint_tip'    => __( 'Right-click the button and select “Open link in private window”.', 'webinar-ignition' ),
			'group'       => 'required',
			'done'        => ! empty( $manual_done['participant_journey'] ),
			'auto_done'   => wi_setup_checklist_item_auto_done( 'participant_journey', $webinar_data ),
			'sub_heading' => __( 'After incognito test — confirm:', 'webinar-ignition' ),
			'sub_steps'   => wi_setup_checklist_participant_journey_sub_steps( $webinar_data ),
			'tab'         => '',
			'url'         => $reg_view,
			'edit_url'    => '',
			'view_url'    => $reg_view,
			'edit_label'  => '',
			'cta'         => __( 'Open registration page', 'webinar-ignition' ),
			'external'    => true,
		);
	return $items;
}

/**
 * Render setup checklist panel for Tab1.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar data.
 * @param object|null $data         Dashboard data.
 */
function wi_render_setup_checklist_item( $item, $webinar_id, $manual_done ) {
	$wi_item_class = 'wi-setup-checklist__item';
	if ( ! empty( $manual_done[ $item['id'] ] ) ) {
		$wi_item_class .= ' is-done';
	}
	$group = isset( $item['group'] ) ? $item['group'] : wi_setup_checklist_step_group( $item['id'] );
	$wi_item_class .= ' wi-setup-checklist__item--' . sanitize_html_class( $group );
	if ( ! empty( $item['auto_done'] ) && empty( $manual_done[ $item['id'] ] ) ) {
		$wi_item_class .= ' is-auto-done';
	}
	if ( 'registration' === $item['id'] && ! empty( $item['reg_pages'] ) ) {
		$wi_item_class .= ' wi-setup-checklist__item--registration';
	}
	$wi_setup_preflight_auto_state = '';
	if ( 'preflight' === $item['id'] ) {
		$wi_setup_preflight_auto_state = wi_setup_checklist_preflight_auto_state( $webinar_id );
	}
	?>
	<li class="<?php echo esc_attr( $wi_item_class ); ?>" data-wi-setup-step="<?php echo esc_attr( $item['id'] ); ?>" data-wi-setup-group="<?php echo esc_attr( $group ); ?>"<?php echo '' !== $wi_setup_preflight_auto_state ? ' data-wi-preflight-auto-state="' . esc_attr( $wi_setup_preflight_auto_state ) . '"' : ''; ?>>
		<?php
		$wi_preflight_cb_disabled = ( 'preflight' === $item['id'] && empty( $manual_done['preflight'] ) && ! wi_setup_checklist_preflight_is_done( $webinar_id ) );
		?>
		<label class="wi-setup-checklist__check">
			<input type="checkbox" class="wi-setup-checklist__checkbox" data-wi-setup-step="<?php echo esc_attr( $item['id'] ); ?>" data-wi-setup-group="<?php echo esc_attr( $group ); ?>" <?php checked( ! empty( $manual_done[ $item['id'] ] ) ); ?> <?php disabled( $wi_preflight_cb_disabled ); ?> />
			<span class="screen-reader-text"><?php echo esc_html( $item['label'] ); ?></span>
		</label>
		<span class="wi-setup-checklist__body">
			<span class="wi-setup-checklist__label"><?php echo esc_html( $item['label'] ); ?></span>
			<?php if ( ! empty( $item['hint_html'] ) ) : ?>
			<span class="wi-setup-checklist__hint"><?php echo wp_kses_post( $item['hint_html'] ); ?></span>
			<?php elseif ( ! empty( $item['hint'] ) ) : ?>
			<span class="wi-setup-checklist__hint"><?php echo esc_html( $item['hint'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $item['hint_tip'] ) ) : ?>
				<span class="wi-setup-checklist__tip"><?php echo esc_html( $item['hint_tip'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $item['auto_done'] ) && empty( $manual_done[ $item['id'] ] ) ) : ?>
				<?php
				$wi_auto_done_label = ! empty( $item['auto_done_label'] )
					? (string) $item['auto_done_label']
					: __( 'Detected automatically', 'webinar-ignition' );
				?>
				<span class="wi-setup-checklist__badge wi-setup-checklist__badge--auto"><?php echo esc_html( $wi_auto_done_label ); ?></span>
			<?php endif; ?>
			<?php if ( 'lead_transfer' === $item['id'] && ! empty( $item['lead_transfer_optimal'] ) ) : ?>
				<span class="wi-setup-checklist__badge wi-setup-checklist__badge--ok"><?php esc_html_e( 'Webhooks only — no redirect delay', 'webinar-ignition' ); ?></span>
			<?php endif; ?>
		</span>
		<span class="wi-setup-checklist__actions">
			<?php
			$wi_checklist_actions = array();
			if ( ! empty( $item['actions'] ) && is_array( $item['actions'] ) ) {
				$wi_checklist_actions = $item['actions'];
			} elseif ( ! empty( $item['url'] ) && ! empty( $item['cta'] ) ) {
				$wi_checklist_actions[] = array(
					'label'    => $item['cta'],
					'url'      => $item['url'],
					'tab'      => isset( $item['tab'] ) ? $item['tab'] : '',
					'section'  => isset( $item['section'] ) ? $item['section'] : '',
					'scroll'   => isset( $item['scroll'] ) ? $item['scroll'] : '',
					'external' => ! empty( $item['external'] ),
				);
			}
			foreach ( $wi_checklist_actions as $wi_checklist_action ) :
				if ( empty( $wi_checklist_action['label'] ) || empty( $wi_checklist_action['url'] ) ) {
					continue;
				}
				?>
				<a class="button button-small wi-setup-checklist__cta" href="<?php echo esc_url( $wi_checklist_action['url'] ); ?>"<?php echo ! empty( $wi_checklist_action['tab'] ) ? ' data-wi-setup-tab="' . esc_attr( $wi_checklist_action['tab'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['section'] ) ? ' data-wi-setup-section="' . esc_attr( $wi_checklist_action['section'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['scroll'] ) ? ' data-wi-setup-scroll="' . esc_attr( $wi_checklist_action['scroll'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $wi_checklist_action['label'] ); ?></a>
				<?php
			endforeach;
			?>
		</span>
		<?php if ( 'registration' === $item['id'] && ! empty( $item['reg_pages'] ) && is_array( $item['reg_pages'] ) ) : ?>
			<?php
			$wi_reg_mode_nonce = wp_create_nonce( 'wi_registration_pages_mode_' . $webinar_id );
			$wi_reg_default    = ! empty( $item['reg_default'] ) ? (int) $item['reg_default'] : 0;
			?>
			<div class="wi-reg-pages-panel" id="wi-reg-pages-panel" data-webinar-id="<?php echo esc_attr( (string) $webinar_id ); ?>" data-nonce="<?php echo esc_attr( $wi_reg_mode_nonce ); ?>">
				<p class="wi-reg-pages-panel__lead"><?php esc_html_e( 'Active = page is live. Default = fallback when a link is wrong or expired.', 'webinar-ignition' ); ?></p>
				<ul class="wi-reg-pages-panel__list">
					<?php foreach ( $item['reg_pages'] as $wi_reg_page ) : ?>
						<li class="wi-reg-pages-panel__row<?php echo ! empty( $wi_reg_page['is_active'] ) ? ' is-active' : ' is-draft'; ?><?php echo (int) $wi_reg_page['id'] === (int) $wi_reg_default ? ' is-default' : ''; ?>" data-page-id="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>">
							<span class="wi-reg-pages-panel__active">
								<label>
									<input type="checkbox" name="wi_registration_templates_active[]" class="wi-reg-pages-panel__active-cb elem" value="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>" <?php checked( ! empty( $wi_reg_page['is_active'] ) ); ?> />
									<?php esc_html_e( 'Active', 'webinar-ignition' ); ?>
								</label>
							</span>
							<?php
							$wi_reg_title_raw = ! empty( $wi_reg_page['title'] ) ? (string) $wi_reg_page['title'] : '';
							if ( '' === $wi_reg_title_raw ) {
								$wi_reg_title_raw = sprintf( __( 'Template %d', 'webinar-ignition' ), (int) $wi_reg_page['number'] );
							}
							?>
							<span class="wi-reg-pages-panel__title">
								<span class="wi-reg-page-title-clip" title="<?php echo esc_attr( $wi_reg_title_raw ); ?>">
									<strong class="wi-reg-page-title-text"><?php echo esc_html( $wi_reg_title_raw ); ?></strong>
								</span>
								<span class="wi-reg-page-template-num"><?php echo esc_html( sprintf( __( 'Template %d', 'webinar-ignition' ), (int) $wi_reg_page['number'] ) ); ?></span>
								<span class="wi-reg-pages-panel__status"><?php echo ! empty( $wi_reg_page['is_active'] ) ? esc_html__( 'Live', 'webinar-ignition' ) : esc_html__( 'Draft', 'webinar-ignition' ); ?></span>
							</span>
							<span class="wi-reg-pages-panel__pick">
								<label>
									<input type="radio" name="wi_registration_template_default" class="wi-reg-pages-panel__default-pick wi-reg-default-input elem" value="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>" <?php checked( (int) $wi_reg_page['id'], $wi_reg_default ); ?> <?php disabled( empty( $wi_reg_page['is_active'] ) ); ?> />
									<?php esc_html_e( 'Default fallback', 'webinar-ignition' ); ?>
								</label>
							</span>
							<span class="wi-reg-pages-panel__actions">
								<?php if ( ! empty( $wi_reg_page['edit_url'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $wi_reg_page['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $wi_reg_page['view_url'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $wi_reg_page['view_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Preview', 'webinar-ignition' ); ?></a>
								<?php endif; ?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="wi-reg-pages-panel__note" aria-live="polite"></p>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $item['sub_steps'] ) && is_array( $item['sub_steps'] ) ) : ?>
			<div class="wi-setup-checklist__subs">
			<?php if ( ! empty( $item['sub_heading'] ) ) : ?>
				<p class="wi-setup-checklist__sub-heading"><?php echo esc_html( $item['sub_heading'] ); ?></p>
			<?php endif; ?>
			<ul class="wi-setup-checklist__sublist">
				<?php foreach ( $item['sub_steps'] as $wi_sub_step ) : ?>
					<?php
					$wi_sub_id = isset( $wi_sub_step['id'] ) ? (string) $wi_sub_step['id'] : '';
					if ( '' === $wi_sub_id ) {
						continue;
					}
					$wi_sub_group = isset( $wi_sub_step['group'] ) ? (string) $wi_sub_step['group'] : 'optional-sub';
					?>
					<li class="wi-setup-checklist__subitem<?php echo ! empty( $manual_done[ $wi_sub_id ] ) ? ' is-done' : ''; ?>">
						<label class="wi-setup-checklist__subcheck">
							<input type="checkbox" class="wi-setup-checklist__checkbox wi-setup-checklist__checkbox--sub" data-wi-setup-step="<?php echo esc_attr( $wi_sub_id ); ?>" data-wi-setup-group="<?php echo esc_attr( $wi_sub_group ); ?>" data-wi-setup-sub="1" <?php checked( ! empty( $manual_done[ $wi_sub_id ] ) ); ?> />
							<span><?php echo esc_html( $wi_sub_step['label'] ); ?></span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			</div>
		<?php endif; ?>
	</li>
	<?php
}

function wi_render_setup_checklist( $webinar_id, $webinar_data, $data = null ) {
	$webinar_id = absint( $webinar_id );
	$items      = wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data );
	if ( empty( $items ) ) {
		return;
	}

	wi_setup_checklist_sync_preflight_manual( $webinar_id );
	$manual_done    = wi_setup_checklist_get_manual_done( $webinar_id );
	$progress       = wi_setup_checklist_progress_counts( $items, $manual_done );
	$required_done  = $progress['required_done'];
	$required_total = $progress['required_total'];
	$required_pct   = $progress['required_pct'];
	$is_complete    = $required_total > 0 && $required_done >= $required_total;

	if ( $is_complete && ! wi_setup_checklist_is_collapsed( $webinar_id ) ) {
		wi_setup_checklist_set_collapsed( $webinar_id, true );
	}

	$is_collapsed = wi_setup_checklist_is_collapsed( $webinar_id );
	$reg_page_id  = wi_setup_checklist_registration_page_id( $webinar_id, $webinar_data, $data );
	$reg_share_url = $reg_page_id > 0 ? get_permalink( $reg_page_id ) : '';
	$nonce        = wp_create_nonce( 'wi_setup_checklist_' . $webinar_id );
	$collapse_nonce = wp_create_nonce( 'wi_setup_checklist_collapse_' . $webinar_id );
	?>
	<div class="wi-setup-checklist wi-admin-simple<?php echo $is_complete ? ' is-complete' : ''; ?><?php echo $is_collapsed ? ' is-collapsed' : ''; ?>" id="wi-setup-checklist" data-webinar-id="<?php echo esc_attr( (string) $webinar_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-collapse-nonce="<?php echo esc_attr( $collapse_nonce ); ?>" data-required-total="<?php echo esc_attr( (string) $required_total ); ?>" data-reg-url="<?php echo esc_attr( $reg_share_url ); ?>" data-complete-message="<?php echo esc_attr( wi_setup_checklist_complete_success_message() ); ?>">
		<div class="wi-setup-checklist__head">
			<button type="button" class="wi-setup-checklist__toggle button-link" aria-expanded="<?php echo $is_collapsed ? 'false' : 'true'; ?>" aria-controls="wi-setup-checklist-body">
				<strong><?php esc_html_e( 'Your setup steps', 'webinar-ignition' ); ?></strong>
			</button>
			<span class="wi-setup-checklist__progress"><?php
			echo esc_html(
				$is_complete
					? wi_setup_checklist_complete_success_message()
					: sprintf( __( '%1$d of %2$d done', 'webinar-ignition' ), $required_done, $required_total )
			);
			?></span>
		</div>
		<div class="wi-setup-checklist__bar" role="progressbar" aria-valuenow="<?php echo esc_attr( (string) $required_done ); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $required_total ); ?>" aria-label="<?php esc_attr_e( 'Setup progress', 'webinar-ignition' ); ?>">
			<span class="wi-setup-checklist__bar-fill" style="width: <?php echo esc_attr( (string) $required_pct ); ?>%;"></span>
		</div>
		<div class="wi-setup-checklist__body-wrap" id="wi-setup-checklist-body">
			<p class="wi-setup-checklist__intro"><?php esc_html_e( 'Review each step yourself — we only mark done when you confirm. Starter content is a draft, not ready to share yet.', 'webinar-ignition' ); ?></p>
			<ol class="wi-setup-checklist__list">
				<?php
				foreach ( $items as $item ) :
					wi_render_setup_checklist_item( $item, $webinar_id, $manual_done );
				endforeach;
				?>
			</ol>
			<div class="wi-setup-checklist__spread-tease"<?php echo $is_complete ? ' hidden' : ''; ?>>
				<p class="wi-setup-checklist__spread-tease-lead"><?php echo esc_html_x( 'Option to spread your webinar when you reach 100%.', 'admin_marketing', 'webinar-ignition' ); ?></p>
				<h4 class="wi-setup-checklist__spread-title"><?php esc_html_e( 'Experience WebinarIgnition live', 'webinar-ignition' ); ?></h4>
				<p class="wi-setup-checklist__spread-tease-hint"><?php echo wp_kses_post( wi_setup_checklist_live_webinars_hint_html() ); ?></p>
			</div>
		</div>
		<div class="wi-setup-checklist__spread-complete"<?php echo $is_complete ? '' : ' hidden'; ?>>
			<p class="wi-setup-checklist__spread-success"><?php echo esc_html( wi_setup_checklist_complete_success_message() ); ?></p>
			<h4 class="wi-setup-checklist__spread-title"><?php esc_html_e( 'Share your registration link', 'webinar-ignition' ); ?></h4>
			<p class="wi-setup-checklist__spread-hint"><?php echo esc_html_x( 'Share it on social media, in your email marketing, from your mail program, or link it on your website.', 'admin_marketing', 'webinar-ignition' ); ?></p>
			<?php if ( '' !== $reg_share_url ) : ?>
				<div class="wi-setup-checklist__spread-url-row">
					<input type="text" class="wi-setup-checklist__spread-url regular-text" readonly value="<?php echo esc_attr( $reg_share_url ); ?>" />
					<button type="button" class="button wi-setup-checklist__spread-copy"><?php esc_html_e( 'Copy link', 'webinar-ignition' ); ?></button>
				</div>
			<?php endif; ?>
			<p class="wi-setup-checklist__spread-hint wi-setup-checklist__spread-hint--links wi-setup-checklist__spread-hint--complete-live"><?php echo wp_kses_post( wi_setup_checklist_complete_live_hint_html() ); ?></p>
		</div>
	</div>
	<?php
}

/**
 * AJAX: save manual checklist checkbox.
 */
function wi_setup_checklist_ajax_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$step_id    = isset( $_POST['step_id'] ) ? sanitize_key( wp_unslash( $_POST['step_id'] ) ) : '';
	$done       = isset( $_POST['done'] ) ? wp_validate_boolean( wp_unslash( $_POST['done'] ) ) : false;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	if ( $webinar_id <= 0 || '' === $step_id || ! wp_verify_nonce( $nonce, 'wi_setup_checklist_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( ! wi_setup_checklist_should_show( $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( 'preflight' === $step_id && $done && ! wi_setup_checklist_preflight_is_done( $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Preflight must be above 90% before you can mark this step done.', 'webinar-ignition' ) ), 400 );
	}

	wi_setup_checklist_set_manual_done( $webinar_id, $step_id, $done );

	$manual       = wi_setup_checklist_get_manual_done( $webinar_id );
	$webinar_data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	$items        = ( is_object( $webinar_data ) ) ? wi_setup_checklist_get_items( $webinar_id, $webinar_data ) : array();
	$progress     = wi_setup_checklist_progress_counts( $items, $manual );
	$required_done  = $progress['required_done'];
	$required_total = $progress['required_total'];
	$required_pct   = $progress['required_pct'];
	$is_complete    = $required_total > 0 && $required_done >= $required_total;

	if ( $is_complete ) {
		wi_setup_checklist_set_collapsed( $webinar_id, true );
	}

	wp_send_json_success(
		array(
			'done'           => (bool) $done,
			'progress'       => $is_complete
				? wi_setup_checklist_complete_success_message()
				: sprintf(
					/* translators: 1: completed steps, 2: total steps */
					__( '%1$d of %2$d done', 'webinar-ignition' ),
					$required_done,
					$required_total
				),
			'done_count'     => $required_done,
			'total'          => $required_total,
			'progress_pct'   => $required_pct,
			'is_complete'    => $is_complete,
			'auto_collapse'  => $is_complete,
		)
	);
}
add_action( 'wp_ajax_wi_setup_checklist_save', 'wi_setup_checklist_ajax_save' );

/**
 * AJAX: toggle checklist collapsed state.
 */
function wi_setup_checklist_ajax_collapse() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$collapsed  = isset( $_POST['collapsed'] ) ? wp_validate_boolean( wp_unslash( $_POST['collapsed'] ) ) : false;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_setup_checklist_collapse_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	wi_setup_checklist_set_collapsed( $webinar_id, $collapsed );

	wp_send_json_success( array( 'collapsed' => $collapsed ) );
}
add_action( 'wp_ajax_wi_setup_checklist_collapse', 'wi_setup_checklist_ajax_collapse' );

/**
 * AJAX: registration pages usage mode (all vs single + draft others).
 */
function wi_registration_pages_usage_ajax_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$default_id = isset( $_POST['default_page_id'] ) ? absint( $_POST['default_page_id'] ) : 0;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	$active_raw = isset( $_POST['active_page_ids'] ) ? wp_unslash( $_POST['active_page_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_registration_pages_mode_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$active_ids = array_values( array_filter( array_map( 'absint', (array) $active_raw ) ) );

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
	if ( empty( $template_ids ) ) {
		if ( $default_id > 0 ) {
			$allowed = array();
			if ( ! empty( $webinar_data->custom_registration_page ) ) {
				$allowed = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
			}
			if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
				$allowed = wi_campaign_filter_registration_selection_page_ids( $allowed );
			}
			if ( empty( $allowed ) || in_array( $default_id, $allowed, true ) ) {
				$webinar_data->default_registration_page = (string) $default_id;
			}
		}
	} else {
		if ( empty( $active_ids ) ) {
			$active_ids = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
		}
		$webinar_data = wi_sync_registration_templates_selection( $webinar_id, $active_ids, $default_id, $webinar_data );
	}
	update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
	wi_campaign_touch_admin_saved_at( $webinar_id );

	$active_after  = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
	$default_after = wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data );
	$share_url     = $default_after > 0 ? get_permalink( $default_after ) : '';
	$pages         = wi_get_campaign_registration_page_posts( $webinar_id );
	$rows          = array();
	foreach ( $pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$page_number = (int) get_post_meta( $page->ID, 'webinarignition_registration_page_number', true );
		$is_active   = in_array( (int) $page->ID, $active_after, true );
		$rows[]      = array(
			'id'         => (int) $page->ID,
			'number'     => $page_number > 0 ? $page_number : count( $rows ) + 1,
			'is_active'  => $is_active,
			'is_default' => ( (int) $page->ID === $default_after ),
			'status'     => $is_active ? 'live' : 'draft',
		);
	}

	wp_send_json_success(
		array(
			'default'   => $default_after,
			'share_url' => $share_url ? $share_url : '',
			'active'    => $active_after,
			'pages'     => $rows,
		)
	);
}
add_action( 'wp_ajax_wi_registration_pages_usage_save', 'wi_registration_pages_usage_ajax_save' );
