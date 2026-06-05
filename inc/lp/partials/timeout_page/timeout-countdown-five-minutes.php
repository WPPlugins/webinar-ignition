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
// Host / editor preview for 100ms (tighter than generic edit_posts — avoids showing the orb to unrelated authors).
$wi_admin_watch = function_exists( 'wi_user_can_100ms_autostart_live_preview' ) && wi_user_can_100ms_autostart_live_preview( $webinar_data );
$watch_quota_global = 'live' === $webinar_type && $wi_hms_room;
$wi_upgrade_url = ( function_exists( 'wi_premium_live_admin_watch_upgrade_url' ) ? (string) wi_premium_live_admin_watch_upgrade_url() : '' );
$wi_needs_upgrade_style = function_exists( 'wi_premium_live_admin_watch_countdown_needs_upgrade_style' ) && wi_premium_live_admin_watch_countdown_needs_upgrade_style();
$wi_campaign_id = ( isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0 );
$wi_auto_close_nonce = wp_create_nonce( 'wi_live_watch_auto_close' );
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
            // Live: admin/host-only orb for 100ms watch-limit preview (not anonymous attendees).
            $show_timer = $wi_hms_room && $lead_id_for !== '' && $c_rem <= 0 && $watch_time < $watch_limit && $wi_admin_watch;
        } else {
            $time_limit = max( 0, $watch_limit - $watch_time );
        }
    }
}
$status_name = ( is_object( $statusCheck ) && isset( $statusCheck->name ) ? (string) $statusCheck->name : '' );
$wi_live_tick = false;
if ( webinarignition_fs()->is__premium_only() && $watch_limit > 0 && 'live' === $webinar_type && '' !== $lead_id_for ) {
    $c_rem = ( function_exists( 'wi_live_watch_lead_cooldown_remaining_seconds' ) ? (int) wi_live_watch_lead_cooldown_remaining_seconds( $lead_id_for, $watch_quota_global ) : 0 );
    $wi_live_tick = $c_rem <= 0 && $watch_time < $watch_limit && ($wi_hms_room || $wi_admin_watch);
}
$wi_auto_close_on_zero = (bool) ($show_timer && 'live' === $webinar_type && $wi_hms_room && $wi_campaign_id > 0 && webinarignition_fs()->is__premium_only());
$wi_localize_common = array(
    'time_limit'          => (int) $time_limit,
    'is_preview'          => $is_preview,
    'user_can_edit'       => current_user_can( 'edit_posts' ),
    'webinar_live_video'  => isset( $webinar_data->webinar_live_video ),
    'webinar_type'        => $webinar_type,
    'show_timer'          => $show_timer,
    'status_name'         => $status_name,
    'watch_limit'         => (int) $watch_limit,
    'watch_time_used'     => (int) $watch_time,
    'lead_id'             => $lead_id_for,
    'ajax_url'            => admin_url( 'admin-ajax.php' ),
    'heartbeat_nonce'     => wp_create_nonce( 'wi_live_watch_heartbeat' ),
    'finalize_nonce'      => wp_create_nonce( 'wi_live_watch_finalize' ),
    'live_watch_tick'     => (bool) $wi_live_tick,
    'watch_quota_global'  => (bool) $watch_quota_global,
    'active_plugins'      => apply_filters( 'active_plugins', get_option( 'active_plugins' ) ),
    'upgrade_url'         => $wi_upgrade_url,
    'needs_upgrade_style' => (bool) $wi_needs_upgrade_style,
    'webinar_campaign_id' => (int) $wi_campaign_id,
    'auto_close_nonce'    => $wi_auto_close_nonce,
    'auto_close_on_zero'  => $wi_auto_close_on_zero,
);
wp_localize_script( 'webinarignition-frontend-countdown', 'wi_data', array_merge( $wi_localize_common, array(
    'time_limit'          => 0,
    'show_timer'          => false,
    'watch_limit'         => 0,
    'watch_time_used'     => 0,
    'lead_id'             => '',
    'heartbeat_nonce'     => '',
    'finalize_nonce'      => '',
    'live_watch_tick'     => false,
    'watch_quota_global'  => false,
    'upgrade_url'         => '',
    'needs_upgrade_style' => false,
    'webinar_campaign_id' => 0,
    'auto_close_nonce'    => '',
    'auto_close_on_zero'  => false,
) ) );
$wi_cd_wrap_class = 'wi-live-admin-watch-wrap';
if ( $wi_needs_upgrade_style ) {
    $wi_cd_wrap_class .= ' wi-live-admin-watch-wrap--upgrade';
}
$wi_upgrade_href = ( '' !== $wi_upgrade_url ? $wi_upgrade_url : '#' );
?>
<style type="text/css">
#wi_live_admin_watch_root {
	position: absolute;
	left: 0;
	top: 0;
	z-index: 9999999;
	text-align: center;
}
#wi_live_admin_watch_root .wi-live-admin-watch-upgrade-caption {
	margin: 6px 0 0;
	font-size: 13px;
	line-height: 1.2;
	max-width: 140px;
}
#wi_live_admin_watch_root .wi-live-admin-watch-upgrade-caption a {
	color: #fff;
	text-decoration: underline;
	font-weight: 600;
}
#wi_live_admin_watch_root.wi-live-admin-watch-wrap--upgrade .base-timer {
	background: rgba(160, 0, 0, 0.78);
}
#wi_count_down_5_mint {
	position: relative;
	left: auto;
	top: auto;
	z-index: 1;
	display: inline-block;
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
#wi_live_admin_watch_cd_link {
	display: inline-block;
	text-decoration: none;
	color: inherit;
}
</style>
<div id="wi_live_admin_watch_root" class="<?php 
echo esc_attr( $wi_cd_wrap_class );
?>" style="display:none;">
	<a id="wi_live_admin_watch_cd_link" href="<?php 
echo esc_url( $wi_upgrade_href );
?>" target="_blank" rel="noopener noreferrer">
		<div id="wi_count_down_5_mint" style="display:none;"></div>
	</a>
	<?php 
if ( $wi_needs_upgrade_style ) {
    ?>
		<p class="wi-live-admin-watch-upgrade-caption" id="wi_live_admin_watch_upgrade_caption_par">
			<a href="<?php 
    echo esc_url( $wi_upgrade_href );
    ?>" target="_blank" rel="noopener noreferrer"><?php 
    echo esc_html__( 'Upgrade here', 'webinar-ignition' );
    ?></a>
		</p>
	<?php 
}
?>
</div>
