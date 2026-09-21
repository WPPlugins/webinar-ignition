<?php
/**
 * P102 Funnel P2: ITM transfer-only bridge.
 *
 * WI owns attendance/funnel facts. When WP2Leads ITM (or similar) is present, we expose a
 * stable payload via filters/actions — no parallel ITM tracking stack inside WI.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Build ITM-parity attendance payload for one lead.
 *
 * @param int $lead_id    Lead ID.
 * @param int $webinar_id Campaign ID.
 * @return array<string,mixed>
 */
function wi_funnel_itm_payload_for_lead( $lead_id, $webinar_id ) {
	$lead_id    = absint( $lead_id );
	$webinar_id = absint( $webinar_id );
	$out        = array(
		'lead_id'     => $lead_id,
		'webinar_id'  => $webinar_id,
		'joined'      => 0,
		'exited'      => 0,
		'half_viewed' => 0,
		'cta_seen'    => 0,
		'online_secs' => 0,
		'source'      => 'webinarignition',
	);
	if ( ! $lead_id || ! $webinar_id || ! class_exists( 'WebinarignitionLeadsManager' ) ) {
		return $out;
	}
	$camtype = 'live';
	$wdata   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ) {
		$camtype = 'evergreen';
	}
	foreach ( array( 'joined', 'exited', 'half_viewed', 'cta_seen', 'online_secs' ) as $k ) {
		if ( method_exists( 'WebinarignitionLeadsManager', 'webinarignition_get_lead_meta' ) ) {
			$val = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'wi_funnel_' . $k, $camtype );
			if ( null !== $val && '' !== $val ) {
				$out[ $k ] = is_numeric( $val ) ? ( 0 + $val ) : $val;
			}
		}
	}
	/**
	 * Filter: allow ITM / WP2Leads to enrich before sync.
	 *
	 * @param array $out        Payload.
	 * @param int   $lead_id    Lead ID.
	 * @param int   $webinar_id Campaign ID.
	 */
	return apply_filters( 'wi_funnel_itm_payload', $out, $lead_id, $webinar_id );
}

/**
 * When WI records an ITM-parity flag, push to ITM if the class exists (transfer only).
 *
 * @param int    $lead_id    Lead ID.
 * @param int    $webinar_id Campaign ID.
 * @param string $key        Flag.
 * @param mixed  $value      Value.
 * @return void
 */
function wi_funnel_itm_forward_transfer( $lead_id, $webinar_id, $key, $value ) {
	$payload = wi_funnel_itm_payload_for_lead( $lead_id, $webinar_id );
	$payload['last_key']   = sanitize_key( $key );
	$payload['last_value'] = $value;

	/**
	 * Action for ITM / integrations to consume WI-owned attendance facts.
	 *
	 * @param array $payload Full parity payload.
	 */
	do_action( 'wi_funnel_itm_sync', $payload );

	// Soft bridge: if ITM maps this webinar, stash latest payload for their cron/reader.
	$map = get_option( 'wp2leads_itm_webinarignition_webinar_to_map', array() );
	if ( is_array( $map ) && ! empty( $map[ $webinar_id ] ) ) {
		$store = get_option( 'wi_funnel_itm_outbox', array() );
		if ( ! is_array( $store ) ) {
			$store = array();
		}
		$store[ $webinar_id . ':' . $lead_id ] = $payload;
		// Cap outbox size.
		if ( count( $store ) > 500 ) {
			$store = array_slice( $store, -400, null, true );
		}
		update_option( 'wi_funnel_itm_outbox', $store, false );
	}
}
add_action( 'wi_funnel_itm_transfer', 'wi_funnel_itm_forward_transfer', 10, 4 );

/**
 * REST/export helper for ITM: read outbox entries (transfer only).
 *
 * @return array
 */
function wi_funnel_itm_outbox_get() {
	$store = get_option( 'wi_funnel_itm_outbox', array() );
	return is_array( $store ) ? $store : array();
}
