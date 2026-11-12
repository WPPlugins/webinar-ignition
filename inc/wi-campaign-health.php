<?php
/**
 * Heuristics for "legacy / broken" webinar campaigns (missing options, empty live timezone, etc.).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Assess whether a campaign should be listed as legacy/broken on the dashboard.
 * Conservative: only flags cases that commonly cause fatals or empty dashboards.
 *
 * @param int         $campaign_id  DB primary key / campaign id.
 * @param object|bool $webinar_data webinarignition_get_webinar_data() result.
 * @return array{ broken: bool, reasons: string[] }
 */
function wi_campaign_health_assess( $campaign_id, $webinar_data ) {
	$campaign_id = (int) $campaign_id;
	$reasons      = array();

	if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
		return array(
			'broken'  => true,
			'reasons' => array(
				__( 'No campaign settings object (missing or unreadable saved data).', 'webinar-ignition' ),
			),
		);
	}

	$wd = isset( $webinar_data->webinar_date ) ? trim( (string) $webinar_data->webinar_date ) : '';
	if ( '' === $wd ) {
		$reasons[] = __( 'Missing webinar date / type field.', 'webinar-ignition' );
	}

	$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( ! $is_auto && 'AUTO' !== $wd ) {
		$tz = isset( $webinar_data->webinar_timezone ) ? trim( (string) $webinar_data->webinar_timezone ) : '';
		if ( '' === $tz ) {
			$reasons[] = __( 'Scheduled webinar has no timezone (legacy installs often hit PHP errors).', 'webinar-ignition' );
		} else {
			try {
				new DateTimeZone( $tz );
			} catch ( Exception $e ) {
				$reasons[] = __( 'Webinar timezone is not a valid PHP timezone identifier.', 'webinar-ignition' );
			}
		}
	}

	// Published (or unset status treated as live in UI) but no event title — empty dashboard "Webinar Title" often goes with corrupt/legacy saves.
	$wi_pub_status = isset( $webinar_data->webinar_status ) ? trim( (string) $webinar_data->webinar_status ) : '';
	$wi_is_draft   = ( 'draft' === $wi_pub_status );
	if ( ! $wi_is_draft ) {
		$wi_title = isset( $webinar_data->webinarURLName2 ) ? trim( (string) $webinar_data->webinarURLName2 ) : '';
		if ( '' === $wi_title ) {
			$reasons[] = __( 'Published campaign has no webinar title (Webinar Title field is empty).', 'webinar-ignition' );
		}
	}

	// #Seiten-Pruefer (Tobias 2026-10-29): a campaign that an import took over must not keep selling
	// as if it were the current one. Cheap check on purpose (one option read, no page scan), so this
	// runs on every dashboard list; the deep page/link list lives in wi_campaign_pages_audit().
	if ( ! $wi_is_draft && function_exists( 'wi_hc_import_successor' ) ) {
		$wi_successor = (int) wi_hc_import_successor( $campaign_id );
		if ( $wi_successor > 0 ) {
			$reasons[] = sprintf(
				/* translators: %d = successor campaign id. */
				__( 'This campaign was taken over by campaign #%d but is still published: its pages, mails and form can still reach participants. Check the pages it still shows (page audit) or set it to draft.', 'webinar-ignition' ),
				$wi_successor
			);
		}
	}

	return array(
		'broken'  => ! empty( $reasons ),
		'reasons' => $reasons,
	);
}
