<?php
/**
 * Übernommene Kampagnen (#Import-Handover, Tobias 2026-10-29).
 *
 * Warum: Nach einem Import blieb die alte Kampagne in der Liste wie eine ganz normale stehen. Der
 * Gastgeber hat wochenlang an der alten weitergearbeitet und nicht gemerkt, dass Teilnehmer und
 * Links längst über die neue laufen (gemessen auf webinarignition.com: 10 -> 77).
 *
 * Diese Datei macht daraus einen sichtbaren Zustand: "übernommen", mit Namen des Nachfolgers, und
 * sie ist die EINE Stelle, die entscheidet, ob so eine Kampagne wieder veröffentlicht werden darf.
 * Sie verändert nichts von selbst und löscht nichts.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_campaign_handover' ) ) {
	/**
	 * Ist diese Kampagne übernommen, und von wem?
	 *
	 * @param int $campaign_id Kampagnen-ID.
	 * @return array{successor_id:int,successor_title:string,successor_url:string,successor_leads:int}
	 */
	function wi_campaign_handover( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'successor_id'    => 0,
			'successor_title' => '',
			'successor_url'   => '',
			'successor_leads' => 0,
		);
		if ( $campaign_id < 1 || ! function_exists( 'wi_hc_import_successor' ) ) {
			return $out;
		}
		$successor = (int) wi_hc_import_successor( $campaign_id );
		if ( $successor < 1 ) {
			return $out;
		}
		$out['successor_id']  = $successor;
		$out['successor_url'] = add_query_arg(
			array(
				'page' => 'webinarignition-dashboard',
				'id'   => $successor,
			),
			admin_url( 'admin.php' )
		);
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $successor );
			if ( is_object( $data ) && ! empty( $data->webinarURLName2 ) ) {
				$out['successor_title'] = (string) $data->webinarURLName2;
			}
		}
		global $wpdb;
		$out['successor_leads'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}webinarignition_leads WHERE app_id = %d", $successor ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $out;
	}
}

if ( ! function_exists( 'wi_campaign_may_publish' ) ) {
	/**
	 * Darf diese Kampagne veröffentlicht werden?
	 *
	 * Eine übernommene Kampagne bleibt erreichbar (die Abmeldelinks schon verschickter Mails müssen
	 * rendern), aber sie soll nicht wieder als laufendes Webinar auftreten. Veröffentlichen geht
	 * deshalb nur mit ausdrücklicher Bestätigung des Gastgebers.
	 *
	 * @param int  $campaign_id Kampagnen-ID.
	 * @param bool $confirmed   Der Gastgeber hat "Trotzdem veröffentlichen" gesetzt.
	 * @return array{ok:bool,message:string,successor_id:int}
	 */
	function wi_campaign_may_publish( $campaign_id, $confirmed = false ) {
		$handover = wi_campaign_handover( $campaign_id );
		if ( $handover['successor_id'] < 1 ) {
			return array(
				'ok'           => true,
				'message'      => '',
				'successor_id' => 0,
			);
		}
		if ( $confirmed ) {
			return array(
				'ok'           => true,
				'message'      => '',
				'successor_id' => (int) $handover['successor_id'],
			);
		}
		return array(
			'ok'           => false,
			'successor_id' => (int) $handover['successor_id'],
			'message'      => sprintf(
				/* translators: 1: successor campaign id, 2: successor title */
				__( 'This campaign was imported into #%1$s (%2$s). Participants, links and emails run through that campaign; this one stays reachable so unsubscribe links keep working, but it does not publish again. To publish it anyway, tick "Publish anyway" and save again.', 'webinar-ignition' ),
				(int) $handover['successor_id'],
				'' !== $handover['successor_title'] ? $handover['successor_title'] : __( 'the new campaign', 'webinar-ignition' )
			),
		);
	}
}
