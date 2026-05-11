<?php

/**
 * Live / evergreen watch UI (circle timer for live; script data for tracking).
 *
 * @package WebinarIgnition
 *
 * @var object $webinar_data
 * @var object $statusCheck License row for localize metadata.
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
wp_enqueue_script( 'webinarignition-frontend-countdown' );
$webinar_type = ( webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );
$watch_limit = 0;
$watch_time = 0;
$time_limit = 0;
$show_timer = false;
$lead_id_for = '';
$wi_hms_room = function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data );
$watch_quota_global = 'live' === $webinar_type && $wi_hms_room;
if ( webinarignition_fs()->is__premium_only() && function_exists( 'wi_live_watch_limit_effective_seconds' ) ) {
    $watch_limit = (int) wi_live_watch_limit_effective_seconds();
    if ( isset( $_GET['lid'] ) ) {
        $lead_id_for = sanitize_key( (string) wp_unslash( $_GET['lid'] ) );
        if ( function_exists( 'wi_live_watch_lead_counter_reset_if_new_day' ) ) {
            wi_live_watch_lead_counter_reset_if_new_day( $lead_id_for, $watch_quota_global );
        }
        $watch_time = ( function_exists( 'wi_live_watch_get_used_seconds' ) ? (int) wi_live_watch_get_used_seconds( $lead_id_for, $watch_quota_global ) : (int) get_option( 'wi_lead_watch_time_' . $lead_id_for, 0 ) );
    }
    if ( $watch_limit > 0 && $lead_id_for !== '' && function_exists( 'wi_live_watch_lead_touch_page_session' ) ) {
        wi_live_watch_lead_touch_page_session( $lead_id_for, $watch_quota_global );
    }
    if ( $watch_limit > 0 ) {
        $c_rem = ( $lead_id_for !== '' && function_exists( 'wi_live_watch_lead_cooldown_remaining_seconds' ) ? (int) wi_live_watch_lead_cooldown_remaining_seconds( $lead_id_for, $watch_quota_global ) : 0 );
        if ( 'live' === $webinar_type ) {
            $time_limit = max( 0, $watch_limit - $watch_time );
            // Live: show orb for preview testers and for editors (remaining seconds from server, survives reload).
            $show_timer = $lead_id_for !== '' && $c_rem <= 0 && $watch_time < $watch_limit && ($is_preview || current_user_can( 'edit_posts' ));
        } else {
            $time_limit = max( 0, $watch_limit - $watch_time );
        }
    }
}
$status_name = ( is_object( $statusCheck ) && isset( $statusCheck->name ) ? (string) $statusCheck->name : '' );
$wi_live_tick = false;
if ( webinarignition_fs()->is__premium_only() && $watch_limit > 0 && 'live' === $webinar_type && '' !== $lead_id_for ) {
    $c_rem = ( function_exists( 'wi_live_watch_lead_cooldown_remaining_seconds' ) ? (int) wi_live_watch_lead_cooldown_remaining_seconds( $lead_id_for, $watch_quota_global ) : 0 );
    $wi_live_tick = $c_rem <= 0 && $watch_time < $watch_limit && ($is_preview || $wi_hms_room || current_user_can( 'edit_posts' ));
}
wp_localize_script( 'webinarignition-frontend-countdown', 'wi_data', array(
    'time_limit'         => 0,
    'show_timer'         => false,
    'webinar_type'       => $webinar_type,
    'is_preview'         => $is_preview,
    'user_can_edit'      => current_user_can( 'edit_posts' ),
    'webinar_live_video' => isset( $webinar_data->webinar_live_video ),
    'status_name'        => $status_name,
    'watch_limit'        => 0,
    'watch_time_used'    => 0,
    'lead_id'            => '',
    'ajax_url'           => admin_url( 'admin-ajax.php' ),
    'heartbeat_nonce'    => '',
    'finalize_nonce'     => '',
    'live_watch_tick'    => false,
    'watch_quota_global' => false,
    'active_plugins'     => apply_filters( 'active_plugins', get_option( 'active_plugins' ) ),
) );
?>
<style type="text/css">
#wi_count_down_5_mint {
    position: absolute;
    left: 0;
    top: 0;
    z-index: 9999999;
}

.base-timer {
    position: relative;
    width: 100px;
    height: 100px;
    background: rgba(0, 0, 0, 0.5);
    border-radius: 100px;
}

.base-timer__svg {
    transform: scaleX(-1);
}

.base-timer__circle {
    fill: none;
    stroke: none;
}

.base-timer__path-elapsed {
    stroke-width: 7px;
    stroke: grey;
}

.base-timer__path-remaining {
    stroke-width: 7px;
    stroke-linecap: round;
    transform: rotate(90deg);
    transform-origin: center;
    transition: 1s linear all;
    fill-rule: nonzero;
    stroke: currentColor;
}

.base-timer__path-remaining.green {
    color: rgb(65, 184, 131);
}

.base-timer__path-remaining.orange {
    color: orange;
}

.base-timer__path-remaining.red {
    color: red;
}

.base-timer__label {
    position: absolute;
    width: 100px;
    height: 100px;
    top: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: white;
}
</style>
<div id="wi_count_down_5_mint" style="display:none;"></div>
