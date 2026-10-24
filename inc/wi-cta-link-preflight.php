<?php
/**
 * WI — Pre-flight: the offer links in a webinar must still work (#link-check, part 4).
 *
 * Tobias 2026-09-29: "Wir brauchen das als Pre-Flight-Check: die CTA-Links prüfen, ob der Endpunkt
 * da ist und ob er iframeable ist. Denn die Gefahr ist, dass er nicht mehr verkaufen kann — und ein
 * Evergreen, wo niemand hinguckt, hat dann kein Verkaufsangebot mehr."
 *
 * That is the whole reason this row exists: an evergreen webinar is opened by nobody, so a dead or
 * un-framable offer link is discovered by the PARTICIPANT — at the moment he wants to buy. The
 * pre-flight is the only place where a host (or his dashboard) looks without a participant being
 * there. So the row names the DOMAIN and the reason, and never invents a state: the check itself
 * lives in inc/wi-cta-link-checks.php (one result per domain, cached).
 *
 * It costs points, too (Tobias 2026-09-29: "Ja, soll Punkte kosten"): a dead or un-framable offer
 * link subtracts ONE readiness step, the same weight a failed core blocker carries — see
 * wi_preflight_readiness_sales_path_passes() in inc/wi-preflight-check.php. A sales failure that
 * nobody sees must not look like a hint.
 *
 * Wired through the documented extension point ('wi_preflight_extra_items', see
 * inc/wi-reminder-health.php and inc/wi-preflight-hosting-capacity.php) so nothing in the existing
 * pre-flight has to move. A campaign WITHOUT an offer link gets NO row — no offer is not a fault,
 * and a green row for every unfinished draft would only be noise.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_cta_link_preflight_item' ) ) {
	/**
	 * Preflight row: every offer domain of this campaign, checked.
	 *
	 * Status:
	 *  - red    an offer link does not answer / answers with a server error — participants cannot buy
	 *  - yellow an offer link refuses framing — the offer still appears as a button (nothing removed)
	 *  - green  every offer domain answered and may be framed
	 *
	 * Each row also carries 'link_state' ('dead'|'noframe'|'unchecked'|'ok'), the machine-readable
	 * worst finding. wi_preflight_readiness_sales_path_passes() in inc/wi-preflight-check.php reads
	 * exactly that key to subtract ONE readiness step for a dead or un-framable offer link — a dead
	 * evergreen offer is a sales failure nobody would notice otherwise. One key, one weight.
	 *
	 * @param int         $webinar_id   Campaign id.
	 * @param object|null $webinar_data Campaign.
	 * @return array<string,mixed> Empty array when this campaign offers nothing (no noise).
	 */
	function wi_cta_link_preflight_item( $webinar_id, $webinar_data ) {
		$wid = absint( $webinar_id );
		if ( $wid < 1 || ! function_exists( 'wi_cta_link_campaign_urls' ) || ! function_exists( 'wi_cta_link_check_record' ) ) {
			return array();
		}

		$urls = wi_cta_link_campaign_urls( $webinar_data );
		if ( empty( $urls ) ) {
			return array();
		}

		$records = array();
		foreach ( $urls as $url ) {
			$record = wi_cta_link_check_record(
				$url,
				array(
					'campaign_id' => $wid,
					'source'      => 'preflight',
				)
			);
			if ( ! empty( $record['service'] ) ) {
				$records[] = $record;
			}
		}
		if ( empty( $records ) ) {
			return array();
		}

		$dead    = array();
		$unframed = array();
		$unframed_measured = array();
		$unchecked = array();
		foreach ( $records as $record ) {
			$result = isset( $record['result'] ) ? (string) $record['result'] : '';
			if ( 'dead' === $result || 'error' === $result ) {
				$dead[] = $record;
			} elseif ( 'no_frame' === $result ) {
				// Two kinds of 'no' with two different causes (Prüfer-Fund 2026-10-02): the
				// address itself forbids the frame, or a MEASURED table entry blocks the purchase
				// in a frame (elopage's session cookie). Same status, but the host must read the
				// real reason — so they are grouped separately for the sentence below.
				if ( isset( $record['embeddable_source'] ) && 'provider_table' === $record['embeddable_source'] ) {
					$unframed_measured[] = $record;
				} else {
					$unframed[] = $record;
				}
			} elseif ( 'unchecked' === $result ) {
				$unchecked[] = $record;
			}
		}

		$details = array();
		foreach ( $records as $record ) {
			$bits = array(
				(string) $record['service'],
				strtoupper( (string) $record['result'] ),
				(string) $record['alive_reason'],
			);
			if ( '' !== (string) $record['embeddable_reason'] ) {
				$bits[] = (string) $record['embeddable_reason'];
			}
			$bits[] = function_exists( 'wi_cta_link_checked_at_label' ) ? wi_cta_link_checked_at_label( $record ) : '';
			$details[] = trim( implode( ' — ', array_filter( $bits ) ) );
		}

		$item = array(
			'key'     => 'cta_links',
			'value'   => count( $records ),
			'details' => implode( "\n", $details ),
		);

		// Machine-readable state of the WORST finding, so the readiness score (wi_preflight_score())
		// can weigh this row without reading its sentences. Exactly one value per campaign — one
		// row, one weight, never one deduction per domain:
		//  - 'dead'      an offer link does not answer / answers with a server error → sells nothing
		//  - 'noframe'   an offer link answers but refuses framing → the offer appears, one click more
		//  - 'unchecked' the check could not be made from this server → NOT a proven fault
		//  - 'ok'        every offer domain answered and may be framed
		if ( ! empty( $dead ) ) {
			$item['link_state'] = 'dead';
		} elseif ( ! empty( $unframed ) || ! empty( $unframed_measured ) ) {
			$item['link_state'] = 'noframe';
		} elseif ( ! empty( $unchecked ) ) {
			$item['link_state'] = 'unchecked';
		} else {
			$item['link_state'] = 'ok';
		}

		if ( ! empty( $dead ) ) {
			$names = array();
			foreach ( $dead as $record ) {
				$names[] = sprintf(
					/* translators: 1: domain, 2: what the check measured */
					__( '%1$s (%2$s)', 'webinar-ignition' ),
					(string) $record['service'],
					(string) $record['alive_reason']
				);
			}
			$item['status']  = 'red';
			$item['message'] = sprintf(
				/* translators: %s: list of domain + reason */
				_n( 'The offer link does not work: %s — participants cannot buy. Nobody notices in an evergreen webinar, because nobody is there. Replace the link or fix the page.', 'These offer links do not work: %s — participants cannot buy. Nobody notices in an evergreen webinar, because nobody is there. Replace the links or fix the pages.', count( $dead ), 'webinar-ignition' ),
				implode( ', ', $names )
			);
		} elseif ( ! empty( $unframed ) || ! empty( $unframed_measured ) ) {
			$messages = array();
			if ( ! empty( $unframed ) ) {
				$names = array();
				foreach ( $unframed as $record ) {
					$names[] = (string) $record['service'];
				}
				$messages[] = sprintf(
					/* translators: %s: comma separated list of domains */
					_n( 'The offer on %s answers, but the page refuses to be shown inside the webinar. The offer still appears as a button that opens it in a new tab — nothing is lost, one click more.', 'The offer domains %s answer, but the pages refuse to be shown inside the webinar. The offers still appear as buttons that open them in a new tab — nothing is lost, one click more.', count( $unframed ), 'webinar-ignition' ),
					implode( ', ', $names )
				);
			}
			if ( ! empty( $unframed_measured ) ) {
				$names = array();
				foreach ( $unframed_measured as $record ) {
					$names[] = (string) $record['service'];
				}
				// The measured cause (elopage session cookie): the page itself would render, the
				// PURCHASE cannot be completed in a frame. Naming that keeps the sentence true.
				$messages[] = sprintf(
					/* translators: %s: comma separated list of domains */
					_n( 'The offer on %s answers, but the purchase cannot be completed inside the webinar (the provider\'s session cookie does not survive the frame). The offer still appears as a button that opens it in a new tab — nothing is lost, one click more.', 'The offer domains %s answer, but the purchase cannot be completed inside the webinar (the providers\' session cookies do not survive the frame). The offers still appear as buttons that open them in a new tab — nothing is lost, one click more.', count( $unframed_measured ), 'webinar-ignition' ),
					implode( ', ', $names )
				);
			}
			$item['status']  = 'yellow';
			$item['message'] = implode( ' ', $messages );
		} elseif ( ! empty( $unchecked ) ) {
			$names = array();
			foreach ( $unchecked as $record ) {
				$names[] = (string) $record['service'];
			}
			$item['status']  = 'yellow';
			$item['message'] = sprintf(
				/* translators: %s: comma separated list of domains */
				_n( 'The offer link %s could not be checked from this server. That is not proof of a fault — but an evergreen webinar has nobody who would notice, so open it once yourself.', 'The offer links %s could not be checked from this server. That is not proof of a fault — but an evergreen webinar has nobody who would notice, so open them once yourself.', count( $unchecked ), 'webinar-ignition' ),
				implode( ', ', $names )
			);
		} else {
			$names = array();
			foreach ( $records as $record ) {
				$names[] = (string) $record['service'];
			}
			$item['status']  = 'green';
			$item['message'] = sprintf(
				/* translators: %s: comma separated list of domains */
				_n( 'The offer link answers: %s.', 'The offer links answer: %s.', count( $records ), 'webinar-ignition' ),
				implode( ', ', $names )
			);
		}

		$item['action_url']   = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wid );
		$item['action_label'] = __( 'Open the webinar console', 'webinar-ignition' );

		return $item;
	}
}

if ( ! function_exists( 'wi_cta_link_preflight_add_item' ) ) {
	/**
	 * Hand the row to the pre-flight (documented extension point).
	 *
	 * @param array       $items        Existing extra items.
	 * @param int         $webinar_id   Campaign id.
	 * @param object|null $webinar_data Campaign.
	 * @return array
	 */
	function wi_cta_link_preflight_add_item( $items, $webinar_id, $webinar_data ) {
		$items = is_array( $items ) ? $items : array();
		$item  = wi_cta_link_preflight_item( $webinar_id, $webinar_data );
		if ( ! empty( $item ) ) {
			$items[] = $item;
		}
		return $items;
	}
}
add_filter( 'wi_preflight_extra_items', 'wi_cta_link_preflight_add_item', 10, 3 );
