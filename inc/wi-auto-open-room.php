<?php
/**
 * Server-side auto-open webinar room (live campaigns, grace window only).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_ty_auto_open_enabled' ) ) {
	/**
	 * @param object $webinar_data Campaign option object.
	 * @return bool
	 */
	function wi_ty_auto_open_enabled( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return false;
		}
		if ( isset( $webinar_data->wi_on_time_auto_open_room ) ) {
			return (bool) (int) $webinar_data->wi_on_time_auto_open_room;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_ty_grace_phase' ) ) {
	/**
	 * @param object      $webinar_data Campaign object.
	 * @param string|null $lead_id      Optional lead for evergreen (unused on live).
	 * @return string before|grace|after
	 */
	function wi_ty_grace_phase( $webinar_data, $lead_id = '' ) {
		if ( ! is_object( $webinar_data ) || ! class_exists( 'WiEventSchedule' ) ) {
			return 'after';
		}
		$lead = null;
		if ( '' !== (string) $lead_id && function_exists( 'webinarignition_get_lead_info' ) ) {
			$lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
		}
		$anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, $lead );
		if ( ! is_array( $anchor ) || empty( $anchor['target'] ) ) {
			return 'after';
		}
		$start = (int) $anchor['target'];
		$now   = time();
		$grace = 15 * MINUTE_IN_SECONDS;
		if ( $now < $start ) {
			return 'before';
		}
		if ( $now < $start + $grace ) {
			return 'grace';
		}
		return 'after';
	}
}

if ( ! function_exists( 'wi_maybe_auto_open_webinar_room' ) ) {
	/**
	 * Atomically flip master switch to live during grace when auto-open is enabled.
	 *
	 * @param int    $webinar_id Campaign id.
	 * @param string $source     wp_cron|rest|inline.
	 * @return array{success:bool,opened:bool,current?:string}
	 */
	function wi_maybe_auto_open_webinar_room( $webinar_id, $source = 'wp_cron' ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id <= 0 ) {
			return array( 'success' => false, 'opened' => false );
		}
		$option_key = 'webinarignition_campaign_' . $webinar_id;
		$webinar_data = get_option( $option_key );
		if ( ! is_object( $webinar_data ) ) {
			return array( 'success' => false, 'opened' => false );
		}
		if ( ! wi_ty_auto_open_enabled( $webinar_data ) ) {
			return array( 'success' => true, 'opened' => false, 'current' => isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '' );
		}
		if ( 'grace' !== wi_ty_grace_phase( $webinar_data, '' ) ) {
			return array( 'success' => true, 'opened' => false, 'current' => isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '' );
		}
		$switch = isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
		if ( 'live' === $switch ) {
			return array( 'success' => true, 'opened' => false, 'current' => 'live' );
		}
		if ( 'countdown' !== $switch && '' !== $switch ) {
			return array( 'success' => true, 'opened' => false, 'current' => $switch );
		}
		$mutex = 'wi_auto_open_mutex_' . $webinar_id;
		if ( false === add_option( $mutex, (string) time(), '', 'no' ) ) {
			$webinar_data = get_option( $option_key );
			$switch       = is_object( $webinar_data ) && isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
			return array( 'success' => true, 'opened' => ( 'live' === $switch ), 'current' => $switch );
		}
		$webinar_data = get_option( $option_key );
				$sw_now = is_object( $webinar_data ) ? (string) ( $webinar_data->webinar_switch ?? '' ) : '';
		if ( 'countdown' !== $sw_now && '' !== $sw_now ) {
			delete_option( $mutex );
			$cur = is_object( $webinar_data ) && isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
			return array( 'success' => true, 'opened' => ( 'live' === $cur ), 'current' => $cur );
		}
		$old_switch = $sw_now;
		$webinar_data->webinar_switch = 'live';
		update_option( $option_key, $webinar_data );
		update_option( 'webinarignition_auto_opened_' . $webinar_id, time(), false );
		update_option( 'webinarignition_auto_opened_source_' . $webinar_id, sanitize_key( $source ), false );
		set_transient( 'wi_auto_live_opened_' . $webinar_id, 1, 30 * MINUTE_IN_SECONDS );
		if ( 'live' !== $old_switch && function_exists( 'wi_usage_insights_on_live_started' ) ) {
			wi_usage_insights_on_live_started( $webinar_id, $old_switch );
		}
		if ( function_exists( 'wi_node_push_master_switch_signal' ) ) {
			wi_node_push_master_switch_signal( $webinar_id, 'live' );
		}
		delete_option( $mutex );
		return array( 'success' => true, 'opened' => true, 'current' => 'live' );
	}
}

if ( ! function_exists( 'wi_auto_open_due_index' ) ) {
	/**
	 * @return array<int,int> campaign_id => start_unix
	 */
	function wi_auto_open_due_index() {
		$index = get_option( 'wi_auto_open_due_index', array() );
		if ( ! is_array( $index ) ) {
			return array();
		}
		$clean = array();
		foreach ( $index as $campaign_id => $target ) {
			$campaign_id = absint( $campaign_id );
			$target      = (int) $target;
			if ( $campaign_id > 0 && $target > 0 ) {
				$clean[ $campaign_id ] = $target;
			}
		}
		return $clean;
	}
}

if ( ! function_exists( 'wi_auto_open_save_due_index' ) ) {
	/**
	 * @param array<int,int> $index campaign_id => start_unix
	 */
	function wi_auto_open_save_due_index( $index ) {
		$clean = array();
		foreach ( (array) $index as $campaign_id => $target ) {
			$campaign_id = absint( $campaign_id );
			$target      = (int) $target;
			if ( $campaign_id > 0 && $target > 0 ) {
				$clean[ $campaign_id ] = $target;
			}
		}
		if ( empty( $clean ) ) {
			delete_option( 'wi_auto_open_due_index' );
			return;
		}
		update_option( 'wi_auto_open_due_index', $clean, false );
	}
}

if ( ! function_exists( 'wi_auto_open_set_due_index_for_campaign' ) ) {
	/**
	 * @param int $webinar_id Campaign id.
	 * @param int $target     Start unix timestamp.
	 */
	function wi_auto_open_set_due_index_for_campaign( $webinar_id, $target ) {
		$webinar_id = absint( $webinar_id );
		$target     = (int) $target;
		if ( $webinar_id <= 0 || $target <= 0 ) {
			return;
		}
		$index = wi_auto_open_due_index();
		if ( time() < $target + ( 15 * MINUTE_IN_SECONDS ) ) {
			$index[ $webinar_id ] = $target;
		} else {
			unset( $index[ $webinar_id ] );
		}
		wi_auto_open_save_due_index( $index );
	}
}

if ( ! function_exists( 'wi_auto_open_forget_due_index_campaign' ) ) {
	/**
	 * @param int $webinar_id Campaign id.
	 */
	function wi_auto_open_forget_due_index_campaign( $webinar_id ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id <= 0 ) {
			return;
		}
		$index = wi_auto_open_due_index();
		if ( ! isset( $index[ $webinar_id ] ) ) {
			return;
		}
		unset( $index[ $webinar_id ] );
		wi_auto_open_save_due_index( $index );
	}
}

if ( ! function_exists( 'wi_schedule_auto_open_cron_for_campaign' ) ) {
	/**
	 * Schedule single WP-Cron fallback at start+15s.
	 *
	 * @param int $webinar_id Campaign id.
	 */
	function wi_schedule_auto_open_cron_for_campaign( $webinar_id ) {
		$webinar_id = absint( $webinar_id );
		wp_clear_scheduled_hook( 'wi_auto_open_room_cron', array( $webinar_id ) );
		if ( $webinar_id <= 0 ) {
			return;
		}
		$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar_data ) || ! wi_ty_auto_open_enabled( $webinar_data ) ) {
			wi_auto_open_forget_due_index_campaign( $webinar_id );
			return;
		}
		if ( ! class_exists( 'WiEventSchedule' ) ) {
			wi_auto_open_forget_due_index_campaign( $webinar_id );
			return;
		}
		$anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, null );
		if ( ! is_array( $anchor ) || empty( $anchor['target'] ) ) {
			wi_auto_open_forget_due_index_campaign( $webinar_id );
			return;
		}
		wi_auto_open_set_due_index_for_campaign( $webinar_id, (int) $anchor['target'] );
		$when = (int) $anchor['target'] + 15;
		if ( $when > time() ) {
			wp_schedule_single_event( $when, 'wi_auto_open_room_cron', array( $webinar_id ) );
		}
	}
}

if ( ! function_exists( 'wi_auto_open_campaign_ids' ) ) {
	/**
	 * @return int[]
	 */
	function wi_auto_open_campaign_ids() {
		global $wpdb;
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", 'webinarignition_campaign_%' ) );
		if ( empty( $rows ) ) {
			return array();
		}
		$ids = array();
		foreach ( $rows as $option_name ) {
			if ( preg_match( '/^webinarignition_campaign_(\d+)$/', (string) $option_name, $m ) ) {
				$ids[] = (int) $m[1];
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}
}

add_action( 'wi_auto_open_room_cron', function ( $webinar_id ) {
	wi_maybe_auto_open_webinar_room( (int) $webinar_id, 'wp_cron' );
}, 10, 1 );

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wi/v1',
			'/auto-open-room',
			array(
				'methods'             => 'POST',
				'callback'            => function ( WP_REST_Request $request ) {
					$webinar_id = absint( $request->get_param( 'webinar_id' ) );
					$token      = (string) $request->get_header( 'X-WI-Auto-Open-Token' );
					$expected   = function_exists( 'wi_node_get_api_key' ) ? wi_node_get_api_key() : '';
					if ( '' === $expected || ! hash_equals( $expected, $token ) ) {
						return new WP_REST_Response( array( 'success' => false, 'error' => 'forbidden' ), 403 );
					}
					$result = wi_maybe_auto_open_webinar_room( $webinar_id, 'rest' );
					return new WP_REST_Response( $result, 200 );
				},
				'permission_callback' => '__return_true',
			)
		);
	}
);

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		if ( empty( $_GET['confirmed'] ) && empty( $_GET['thankyou'] ) ) {
			return;
		}
		global $post;
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$webinar_id = (int) get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
		if ( $webinar_id <= 0 ) {
			$webinar_id = (int) get_post_meta( $post->ID, 'webinarignition_webinar_id', true );
		}
		if ( $webinar_id <= 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			$webinar_id = wi_ty_resolve_campaign_id_for_post( (int) $post->ID );
		}
		if ( $webinar_id <= 0 ) {
			return;
		}
		$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar_data ) || ! wi_ty_auto_open_enabled( $webinar_data ) ) {
			return;
		}
		if ( 'grace' !== wi_ty_grace_phase( $webinar_data, isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '' ) ) {
			return;
		}
		$scheduled = wp_next_scheduled( 'wi_auto_open_room_cron', array( $webinar_id ) );
		if ( $scheduled && $scheduled <= time() ) {
			wi_maybe_auto_open_webinar_room( $webinar_id, 'inline' );
			wp_unschedule_event( $scheduled, 'wi_auto_open_room_cron', array( $webinar_id ) );
			return;
		}
		if ( 'countdown' === (string) ( $webinar_data->webinar_switch ?? '' ) || '' === (string) ( $webinar_data->webinar_switch ?? '' ) ) {
			wi_maybe_auto_open_webinar_room( $webinar_id, 'inline' );
		}
	},
	25
);

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		if ( ! function_exists( 'wi_request_live_webinar_query_flags_active' ) || ! wi_request_live_webinar_query_flags_active() ) {
			return;
		}
		if ( ! function_exists( 'wi_current_user_can_live_host_controls' ) || ! wi_current_user_can_live_host_controls() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( $post_id <= 0 ) {
			return;
		}
		$webinar_id = (int) get_query_var( 'webinar_id' );
		if ( $webinar_id <= 0 ) {
			$webinar_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		}
		if ( $webinar_id <= 0 ) {
			$webinar_id = (int) get_post_meta( $post_id, 'webinarignition_webinar_id', true );
		}
		if ( $webinar_id <= 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
			$webinar_id = wi_ty_resolve_campaign_id_for_post( $post_id );
		}
		if ( $webinar_id <= 0 ) {
			return;
		}
		$webinar_data = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( ! is_object( $webinar_data ) || ! wi_ty_auto_open_enabled( $webinar_data ) ) {
			return;
		}
		if ( 'countdown' !== (string) ( $webinar_data->webinar_switch ?? '' ) && '' !== (string) ( $webinar_data->webinar_switch ?? '' ) ) {
			return;
		}
		wi_maybe_auto_open_webinar_room( $webinar_id, 'host_preview' );
	},
	24
);

add_action(
	'updated_option',
	function ( $option, $old_value, $value ) {
		if ( 0 !== strpos( (string) $option, 'webinarignition_campaign_' ) ) {
			return;
		}
		$webinar_id = absint( str_replace( 'webinarignition_campaign_', '', (string) $option ) );
		if ( $webinar_id > 0 ) {
			wi_schedule_auto_open_cron_for_campaign( $webinar_id );
		}
	},
	10,
	3
);

add_action(
	'init',
	function () {
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			update_option( 'webinarignition_wp_cron_last_run', time(), false );
		}
	},
	5
);

add_action(
	'init',
	function () {
		if ( ! defined( 'WEBINARIGNITION_VERSION' ) ) {
			return;
		}
		$version = (string) WEBINARIGNITION_VERSION;
		if ( $version === (string) get_option( 'wi_auto_open_armed_version', '' ) ) {
			return;
		}
		foreach ( wi_auto_open_campaign_ids() as $webinar_id ) {
			wi_schedule_auto_open_cron_for_campaign( $webinar_id );
		}
		update_option( 'wi_auto_open_armed_version', $version, false );
	},
	20
);

add_action(
	'init',
	function () {
		if ( get_transient( 'wi_auto_open_selfheal_tick' ) ) {
			return;
		}
		set_transient( 'wi_auto_open_selfheal_tick', 1, MINUTE_IN_SECONDS );
		$index = wi_auto_open_due_index();
		if ( empty( $index ) ) {
			return;
		}
		$now     = time();
		$changed = false;
		foreach ( $index as $webinar_id => $target ) {
			$webinar_id = absint( $webinar_id );
			$target     = (int) $target;
			if ( $webinar_id <= 0 || $target <= 0 || $now >= $target + ( 15 * MINUTE_IN_SECONDS ) ) {
				unset( $index[ $webinar_id ] );
				$changed = true;
				continue;
			}
			if ( $now < $target ) {
				continue;
			}
			$result = wi_maybe_auto_open_webinar_room( $webinar_id, 'selfheal' );
			if ( ! empty( $result['opened'] ) || ( isset( $result['current'] ) && 'countdown' !== (string) $result['current'] && '' !== (string) $result['current'] ) ) {
				unset( $index[ $webinar_id ] );
				$changed = true;
			}
		}
		if ( $changed ) {
			wi_auto_open_save_due_index( $index );
		}
	},
	21
);
