<?php
/**
 * Build progress for a webinar that is still being built (2026-10-25).
 *
 * Why this file exists: a full build was measured at 2.1 seconds on a fast site, and the
 * same build took 46 seconds on a host whose PHP workers are cold and whose cache purges
 * per page. Nothing in our own code explains the difference, so the answer is not a faster
 * build but an EARLIER answer: the campaign is created in the request, everything that
 * writes pages runs afterwards, and the host sees a card that says which step is running.
 *
 * The division is deliberate:
 *
 *   fast part   (same request)  campaign row, main page, campaign option, queue entry
 *   background  (cron or poll)  registration layouts 1 to 3, thank-you page, room step
 *
 * Four rules this file keeps:
 *
 * 1. **Idempotent.** A second run never creates a second page: every step first looks for
 *    the page it would create (registration pages carry `webinarignition_registration_page_number`,
 *    the thank-you page is found by `webinarignition_create_thank_you_page()` itself) and
 *    reuses what is there. The state option says which step is done, and the work says
 *    whether it really is.
 *
 * 2. **The last step verifies, and takes itself back when the pages got lost.** The page
 *    steps are independent (they only insert pages), so they start as soon as the campaign row
 *    exists. The LAST step patches the page ids into the campaign option, and that option is
 *    also written by the creating request after it returns. Whichever write lands last wins, so
 *    the patch READS BACK what it wrote: if the ids are gone, the step runs again instead of
 *    reporting a finished build. A shutdown flag was tried first for this and dropped on
 *    25.10.: on QA it never arrived (the flag stayed false for a minute), and a build that
 *    waits for a signal it cannot get is a stalled build. The read-back needs no signal.
 *
 * 3. **Honest.** The remaining time is computed from the progress actually made, never
 *    assumed. Before two steps are done there is no usable sample, so the card says
 *    "Dauer noch offen" instead of a number. A build that stops moving says so and names the
 *    dashboard link.
 *
 * 4. **Self-driving.** If cron cannot run (DISABLE_WP_CRON, loopback blocked), every status
 *    read builds exactly one more step. Progress therefore never depends on a scheduler that
 *    the host's hosting may have switched off.
 *
 * The labels and the card are German on purpose: the person reading them during a build is
 * the host, and the assignment for this feature is written in German. They are plain strings,
 * not __() calls, because the source wording is German and wrapping it would put German into
 * a translation catalogue whose source language is English.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How many steps a build has. One place, because the card, the worker and the state agree. */
function wi_build_total_steps() {
	return 7;
}

/**
 * The seven labels the host reads, in order.
 *
 * Step 1 is the text phase and belongs to the CONNECTOR, not to this file: the texts are
 * written before the campaign exists, so there is no campaign id to hang a state on. The
 * connector draws that step from its own knowledge (it started the call and waits for it),
 * and the very first state this file writes already says "step 1 done". That keeps ONE list
 * of labels for both sides: the host never sees the numbering jump.
 *
 * @return array<int,string>
 */
function wi_build_step_labels() {
	return array(
		1 => 'Texte schreiben',
		2 => 'Kampagne angelegt',
		3 => 'Registrierung 1 von 3',
		4 => 'Registrierung 2 von 3',
		5 => 'Registrierung 3 von 3',
		6 => 'Danke-Seite',
		7 => 'Raum',
	);
}

/**
 * Option name of one campaign's build state.
 *
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_build_state_key( $campaign_id ) {
	return 'wi_build_state_' . absint( $campaign_id );
}

/**
 * Option name of one campaign's queued build job.
 *
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_build_queue_key( $campaign_id ) {
	return 'wi_build_queue_' . absint( $campaign_id );
}

/**
 * Read the state of one build.
 *
 * @param int $campaign_id Campaign id.
 * @return array Empty array when this campaign has no build state.
 */
function wi_build_state_get( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array();
	}
	$raw = get_option( wi_build_state_key( $campaign_id ), array() );
	if ( ! is_array( $raw ) || empty( $raw ) ) {
		return array();
	}
	return wp_parse_args(
		$raw,
		array(
			'kampagne'        => $campaign_id,
			'schritt'         => 0,
			'schritte_gesamt' => wi_build_total_steps(),
			'etikett'         => '',
			'fertig'          => false,
			'gestartet'       => 0,
			'aktualisiert'    => 0,
			'links'           => array(),
			'fehler'          => '',
		)
	);
}

/**
 * Write a state record.
 *
 * Not autoloaded: a state option is read only when somebody asks about a build, and loading
 * one on every page view of the site would be waste.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $state       State record.
 * @return bool
 */
function wi_build_state_write( $campaign_id, $state ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $state ) ) {
		return false;
	}
	$state['kampagne']        = $campaign_id;
	$state['schritte_gesamt'] = wi_build_total_steps();
	$state['aktualisiert']    = time();
	if ( empty( $state['gestartet'] ) ) {
		$state['gestartet'] = time();
	}
	update_option( wi_build_state_key( $campaign_id ), $state, false );
	wp_cache_delete( wi_build_state_key( $campaign_id ), 'options' );
	return true;
}

/**
 * Mark one step as done.
 *
 * @param int    $campaign_id Campaign id.
 * @param int    $step        Step number that is now finished.
 * @param string $note        Optional short note for the log (not shown to the host).
 * @return bool
 */
function wi_build_state_advance( $campaign_id, $step, $note = '' ) {
	$state = wi_build_state_get( $campaign_id );
	if ( empty( $state ) ) {
		return false;
	}
	$labels = wi_build_step_labels();
	$step   = max( 0, min( wi_build_total_steps(), absint( $step ) ) );
	// Never move backwards: two workers (cron and a status poll) may finish the same step.
	if ( $step <= (int) $state['schritt'] && ! empty( $state['schritt'] ) ) {
		return true;
	}
	$state['schritt'] = $step;
	$state['etikett'] = isset( $labels[ $step ] ) ? $labels[ $step ] : '';
	if ( '' !== $note ) {
		$state['notiz'] = (string) $note;
	}
	$state['fertig'] = ( $step >= wi_build_total_steps() );
	if ( $state['fertig'] ) {
		$state['links'] = wi_build_links( $campaign_id );
	} elseif ( empty( $state['links'] ) ) {
		$state['links'] = wi_build_links( $campaign_id );
	}
	return wi_build_state_write( $campaign_id, $state );
}

/**
 * Finish a build and remember its links.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $links       Optional link map; read from the campaign when empty.
 * @return bool
 */
function wi_build_state_finish( $campaign_id, $links = array() ) {
	$state = wi_build_state_get( $campaign_id );
	if ( empty( $state ) ) {
		return false;
	}
	$state['schritt'] = wi_build_total_steps();
	$labels           = wi_build_step_labels();
	$state['etikett'] = $labels[ wi_build_total_steps() ];
	$state['fertig']  = true;
	$state['fehler']  = '';
	$state['links']   = ! empty( $links ) ? $links : wi_build_links( $campaign_id );
	return wi_build_state_write( $campaign_id, $state );
}

/**
 * Record that the build stopped. The host sees this in the card, with the dashboard link.
 *
 * @param int    $campaign_id Campaign id.
 * @param string $message     Plain sentence, German, no dash characters.
 * @return bool
 */
function wi_build_state_fail( $campaign_id, $message ) {
	$state = wi_build_state_get( $campaign_id );
	if ( empty( $state ) ) {
		return false;
	}
	$state['fehler'] = (string) $message;
	$state['links']  = wi_build_links( $campaign_id );
	return wi_build_state_write( $campaign_id, $state );
}

/**
 * Does the campaign behind a build state still exist?
 *
 * A deleted campaign must not keep reporting a finished build: a client that asks again
 * would be handed "fertig" plus links to pages that are gone.
 *
 * @param int $campaign_id Campaign id.
 * @return bool
 */
function wi_build_campaign_exists( $campaign_id ) {
	global $wpdb;
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$table = $wpdb->prefix . 'webinarignition';
	// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.QuotedDynamicPlaceholderGeneration
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE id = %d", $campaign_id ) );
}

/**
 * The newest campaign that has a build state.
 *
 * Used when a client asks about progress without naming a campaign (the connector after a
 * restart, or a client that was never told the id). Two rules, both from a real mistake on QA
 * on 25.10.: states whose campaign is gone are skipped, and a FINISHED state only counts when
 * there is no unfinished one. Otherwise an old, finished webinar answered a question about the
 * build that is running right now.
 *
 * @return int Campaign id, 0 when there is none.
 */
function wi_build_latest_campaign_id() {
	global $wpdb;
	$names = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 8",
			$wpdb->esc_like( 'wi_build_state_' ) . '%'
		)
	);
	$finished = 0;
	foreach ( (array) $names as $name ) {
		if ( ! is_string( $name ) || '' === $name ) {
			continue;
		}
		$campaign_id = absint( substr( $name, strlen( 'wi_build_state_' ) ) );
		if ( $campaign_id < 1 || ! wi_build_campaign_exists( $campaign_id ) ) {
			continue;
		}
		$state = wi_build_state_get( $campaign_id );
		if ( empty( $state['fertig'] ) ) {
			return $campaign_id;
		}
		if ( 0 === $finished ) {
			$finished = $campaign_id;
		}
	}
	return $finished;
}

/**
 * The three links of a campaign, from the same readers the create result uses.
 *
 * A value that cannot be read stays empty and is never invented.
 *
 * @param int $campaign_id Campaign id.
 * @return array{registrierung:string,raum:string,dashboard:string}
 */
function wi_build_links( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$out         = array(
		'registrierung' => '',
		'raum'          => '',
		'dashboard'     => '',
	);
	if ( $campaign_id < 1 ) {
		return $out;
	}
	$out['dashboard'] = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id );

	$webinar = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
		: null;

	$page_id = 0;
	if ( is_object( $webinar ) && ! empty( $webinar->default_registration_page ) ) {
		$page_id = (int) $webinar->default_registration_page;
	}
	if ( $page_id < 1 ) {
		$ids = wi_build_registration_page_ids( $campaign_id );
		if ( ! empty( $ids ) ) {
			$page_id = (int) end( $ids );
		}
	}
	if ( $page_id > 0 ) {
		$out['registrierung'] = (string) get_permalink( $page_id );
	}
	if ( '' === $out['registrierung'] && is_object( $webinar ) && ! empty( $webinar->webinar_permalink ) ) {
		$out['registrierung'] = (string) $webinar->webinar_permalink;
	}
	if ( is_object( $webinar ) && function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ) {
		$out['raum'] = (string) wi_webinar_admin_dashboard_preview_url( $webinar, $campaign_id );
	}
	return $out;
}

/**
 * Which registration layouts already exist for this campaign.
 *
 * This is the idempotency of steps 3 to 5: the pages carry their number, so a second run
 * finds them instead of creating a second set.
 *
 * @param int $campaign_id Campaign id.
 * @return array<int,int> Layout number (1..3) => page id.
 */
function wi_build_registration_page_ids( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$out         = array();
	if ( $campaign_id < 1 ) {
		return $out;
	}
	$post_ids = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page'         => 12,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'   => 'webinarignitionx_webinar_id',
					'value' => (string) $campaign_id,
				),
				array(
					'key'     => 'webinarignition_registration_page_number',
					'compare' => 'EXISTS',
				),
			),
		)
	);
	foreach ( $post_ids as $post_id ) {
		$index = (int) get_post_meta( (int) $post_id, 'webinarignition_registration_page_number', true );
		if ( $index >= 1 && $index <= 3 && ! isset( $out[ $index ] ) ) {
			$out[ $index ] = (int) $post_id;
		}
	}
	ksort( $out );
	return $out;
}

/**
 * The thank-you page of a campaign, read through the same resolver the create path uses.
 *
 * The fallback query is our own: `get_webinar_thank_you_pages()` lives in UI/ui-com2.php and is
 * therefore NOT loaded in cron, REST or the MCP door. In the background build that made this
 * function return 0 for a page that had just been created, and the campaign ended without a
 * thank-you page (seen on QA on 25.10.).
 *
 * @param int $campaign_id Campaign id.
 * @return int Page id, 0 when there is none.
 */
function wi_build_existing_thank_you_page_id( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return 0;
	}
	if ( function_exists( 'wi_get_campaign_default_gb_thankyou_page_id' ) ) {
		$existing = (int) wi_get_campaign_default_gb_thankyou_page_id( $campaign_id );
		if ( $existing > 0 && 'page' === get_post_type( $existing ) ) {
			return $existing;
		}
	}
	// Eigene Abfrage statt UI-Funktion: dieselben zwei Meta-Schluessel, die
	// webinarignition_create_thank_you_page() setzt.
	$found = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page'         => 1,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'meta_query'             => array(
				'relation' => 'AND',
				array(
					'key'   => 'webinarignitionx_webinar_id',
					'value' => (string) $campaign_id,
				),
				array(
					'key'   => 'webinarignition_thank_you_page',
					'value' => 'yes',
				),
			),
		)
	);
	if ( ! empty( $found ) ) {
		return (int) $found[0];
	}
	if ( function_exists( 'get_webinar_thank_you_pages' ) ) {
		$pages = get_webinar_thank_you_pages( $campaign_id );
		if ( ! empty( $pages ) && is_array( $pages ) ) {
			$first = $pages[0];
			if ( is_object( $first ) && isset( $first->ID ) ) {
				return (int) $first->ID;
			}
		}
	}
	return 0;
}

/**
 * Does the campaign still carry the pages this build wrote?
 *
 * The creating request writes the same option after it returns, and so does every later
 * settings change. Whichever write lands last wins. A build that reported "finished" while the
 * campaign has no pages would send the host to a registration page that does not exist, so the
 * status checks this and re-opens the last step instead.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $state       Build state (carries `seiten`, the page ids this build wrote).
 * @return bool True when nothing is missing (or nothing was expected).
 */
function wi_build_campaign_pages_ok( $campaign_id, $state ) {
	$expected = isset( $state['seiten'] ) && is_array( $state['seiten'] )
		? array_filter( array_map( 'intval', $state['seiten'] ) )
		: array();
	$webinar = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_webinar_data( absint( $campaign_id ) )
		: null;
	if ( ! is_object( $webinar ) ) {
		return false;
	}
	$current = isset( $webinar->custom_registration_page ) && is_array( $webinar->custom_registration_page )
		? array_map( 'intval', $webinar->custom_registration_page )
		: array();
	// Ein page_builder-Bau schreibt keine eigenen Registrierungsseiten: dann ist hier nichts
	// zu vergleichen, die Danke-Seite unten aber schon.
	foreach ( $expected as $page_id ) {
		if ( ! in_array( (int) $page_id, $current, true ) ) {
			return false;
		}
	}

	// Eine Danke-Seite, die es gibt, aber nicht auf der Kampagne steht, ist ein halber Bau:
	// der Teilnehmer bekommt nach der Anmeldung nichts. Auch das wird nachgetragen.
	$ty_found = wi_build_existing_thank_you_page_id( $campaign_id );
	if ( $ty_found > 0 ) {
		$ty_linked = isset( $webinar->custom_thankyou_page ) ? (int) $webinar->custom_thankyou_page : 0;
		if ( $ty_linked !== $ty_found ) {
			return false;
		}
	}
	return true;
}

/**
 * The card the host reads. Plain text on purpose: every chat draws it, and the status words
 * are real words so a screen reader says them.
 *
 * Shape:
 *
 *   Webinar wird gebaut      ca. noch 25 Sekunden
 *   [##########----------] 50 %
 *
 *   fertig   Kampagne angelegt
 *   laeuft   Registrierung 2 von 3
 *   offen    Registrierung 3 von 3
 *
 * @param array $state State record.
 * @return string
 */
function wi_build_card( $state ) {
	$total  = wi_build_total_steps();
	$done   = isset( $state['schritt'] ) ? max( 0, min( $total, (int) $state['schritt'] ) ) : 0;
	$fertig = ! empty( $state['fertig'] );

	$percent = (int) round( 100 * $done / $total );
	$filled  = (int) round( 20 * $done / $total );
	$bar     = str_repeat( '#', $filled ) . str_repeat( '-', 20 - $filled );

	$left  = $fertig ? 'Webinar ist fertig' : 'Webinar wird gebaut';
	$right = $fertig ? 'fertig' : wi_build_card_eta( $state, $done );

	$lines   = array();
	$lines[] = str_pad( $left, 25 ) . $right;
	$lines[] = '[' . $bar . '] ' . $percent . ' %';
	$lines[] = '';

	$labels  = wi_build_step_labels();
	$current = $fertig ? 0 : $done + 1;
	foreach ( $labels as $index => $label ) {
		if ( $index <= $done ) {
			$status = 'fertig';
		} elseif ( $index === $current ) {
			$status = 'laeuft';
		} else {
			$status = 'offen';
		}
		$lines[] = str_pad( $status, 9 ) . $label;
	}

	$links = isset( $state['links'] ) && is_array( $state['links'] ) ? $state['links'] : array();
	$dash  = isset( $links['dashboard'] ) ? (string) $links['dashboard'] : '';

	if ( ! empty( $state['fehler'] ) ) {
		$lines[] = '';
		$lines[] = 'Der Bau ist stehen geblieben: ' . (string) $state['fehler'];
		if ( '' !== $dash ) {
			$lines[] = 'Weiter im Dashboard: ' . $dash;
		}
	} else {
		$still = isset( $state['aktualisiert'] ) ? time() - (int) $state['aktualisiert'] : 0;
		if ( ! $fertig && $still >= 60 ) {
			$lines[] = '';
			$lines[] = sprintf( 'Der Bau kommt seit %d Sekunden nicht weiter.', (int) $still );
			if ( '' !== $dash ) {
				$lines[] = 'Weiter im Dashboard: ' . $dash;
			}
		}
	}

	return implode( "\n", $lines );
}

/**
 * The honest remaining time of the running build.
 *
 * No number is invented: the estimate only appears when at least two steps are finished,
 * because the first step (the campaign) takes a fraction of what a page write takes and
 * would produce a "0 seconds left" that is a lie. The value is rounded to five seconds so it
 * never claims precision it does not have.
 *
 * @param array $state State record.
 * @param int   $done  Steps finished so far.
 * @return string
 */
function wi_build_card_eta( $state, $done ) {
	$total = wi_build_total_steps();
	if ( $done < 2 ) {
		return 'Dauer noch offen';
	}
	$start   = isset( $state['gestartet'] ) ? (int) $state['gestartet'] : 0;
	$updated = isset( $state['aktualisiert'] ) ? (int) $state['aktualisiert'] : 0;
	if ( $start < 1 || $updated <= $start ) {
		return 'Dauer noch offen';
	}
	$per_step = ( $updated - $start ) / max( 1, $done );
	$rest     = (int) round( ( $total - $done ) * $per_step );
	$rest     = max( 3, (int) ( round( $rest / 5 ) * 5 ) );
	/* translators: %d: number of seconds */
	return sprintf( 'ca. noch %d Sekunden', $rest );
}

/**
 * Everything a status read needs, in one shape.
 *
 * @param int $campaign_id Campaign id, 0 for the newest build.
 * @return array
 */
function wi_build_status_payload( $campaign_id = 0 ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		$campaign_id = wi_build_latest_campaign_id();
	}
	$state = wi_build_state_get( $campaign_id );
	// A state without its campaign is not a build: the webinar was deleted.
	if ( ! empty( $state ) && ! wi_build_campaign_exists( $campaign_id ) ) {
		$state = array();
	}
	if ( empty( $state ) ) {
		return array(
			'ok'              => true,
			'gefunden'        => false,
			'kampagne'        => 0,
			'fertig'          => false,
			'laeuft'          => false,
			'karte'           => '',
			'schritte'        => array_values( wi_build_step_labels() ),
			'links'           => array(),
			'naechster_schritt' => 'Es laeuft gerade kein Bau. Sag dem Gastgeber, dass kein Bau offen ist, und baue nur auf seine ausdrueckliche Ansage neu.',
		);
	}
	$fertig = ! empty( $state['fertig'] );

	// Selbstheilung (2026-10-25): steht "fertig", aber die Kampagne traegt die Seiten nicht
	// mehr, wird der letzte Schritt wieder aufgemacht, statt einen leeren Bau zu melden.
	if ( $fertig && ! wi_build_campaign_pages_ok( $campaign_id, $state ) ) {
		$state['fertig']  = false;
		$state['fehler']  = '';
		$state['schritt'] = wi_build_total_steps() - 1;
		$state['etikett'] = 'Raum';
		$state['notiz']   = 'seiten_nachzutragen';
		wi_build_state_write( $campaign_id, $state );
		wi_build_schedule( $campaign_id, 1 );
		$fertig = false;
	}

	return array(
		'ok'                => true,
		'gefunden'          => true,
		'kampagne'          => $campaign_id,
		'fertig'            => $fertig,
		'laeuft'            => ! $fertig && empty( $state['fehler'] ),
		'schritt'           => (int) $state['schritt'],
		'schritte_gesamt'   => wi_build_total_steps(),
		'etikett'           => (string) $state['etikett'],
		'fehler'            => (string) $state['fehler'],
		'karte'             => wi_build_card( $state ),
		'schritte'          => array_values( wi_build_step_labels() ),
		'links'             => $state['links'],
		'naechster_schritt' => $fertig
			? 'Fertig. Zeig die Karte und die Links, dann frage, ob noch etwas geaendert werden soll.'
			: 'Zeig die Karte. Ruf dieses Werkzeug in etwa 10 Sekunden erneut auf, bis fertig true ist. Baue nichts zweimal.',
	);
}

/**
 * Run one more step when nobody else is driving the build.
 *
 * Called from the status ability, so a site whose cron is switched off still finishes: the
 * client polls, and every poll builds one step. Cheap when there is nothing to do.
 *
 * @param int $campaign_id Campaign id.
 * @return int Steps built by this call.
 */
function wi_build_self_drive( $campaign_id ) {
	$state = wi_build_state_get( $campaign_id );
	if ( empty( $state ) || ! empty( $state['fertig'] ) || ! empty( $state['fehler'] ) ) {
		return 0;
	}
	// A step was just written by someone else (cron, or the previous poll).
	if ( time() - (int) $state['aktualisiert'] < 2 ) {
		return 0;
	}
	return wi_build_run( $campaign_id, 1 );
}

/**
 * The user who should appear as the author of the pages this build writes.
 *
 * Read from the campaign (its creator), with the main page's author as the fallback. 0 when
 * neither says anything, and then nothing is switched.
 *
 * @param int $campaign_id Campaign id.
 * @return int User id.
 */
function wi_build_builder_user_id( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return 0;
	}
	$webinar = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
		: null;
	if ( is_object( $webinar ) && ! empty( $webinar->webinar_created_by_user_id ) ) {
		return absint( $webinar->webinar_created_by_user_id );
	}
	$post_id = (int) get_option( 'wi_webinar_post_id_' . $campaign_id, 0 );
	if ( $post_id > 0 ) {
		return absint( get_post_field( 'post_author', $post_id ) );
	}
	return 0;
}

/**
 * Take the build lock.
 *
 * `add_option` fails when the name already exists, which is the atomic part: two requests
 * (cron and a poll) cannot both believe they may write pages. A lock older than two minutes
 * is a leftover from a request that died and is taken over.
 *
 * @param int $campaign_id Campaign id.
 * @return bool
 */
function wi_build_lock( $campaign_id ) {
	$key   = 'wi_build_lock_' . absint( $campaign_id );
	$held  = (int) get_option( $key, 0 );
	$now   = time();
	if ( $held > 0 ) {
		if ( ( $now - $held ) < 120 ) {
			return false;
		}
		delete_option( $key );
	}
	return (bool) add_option( $key, $now, '', false );
}

/**
 * Release the build lock.
 *
 * @param int $campaign_id Campaign id.
 * @return void
 */
function wi_build_unlock( $campaign_id ) {
	delete_option( 'wi_build_lock_' . absint( $campaign_id ) );
}

/**
 * Queue a build: store the job, write the state, schedule the worker.
 *
 * Called by wi_ai_create_webinar_from_json() at the end of its fast part.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $payload     Everything the background needs (json, clone, title, langs, names).
 * @return bool
 */
function wi_build_queue_start( $campaign_id, $payload ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! is_array( $payload ) || empty( $payload['json'] ) ) {
		return false;
	}
	$payload['kampagne']    = $campaign_id;
	$payload['eingereiht']  = time();
	update_option( wi_build_queue_key( $campaign_id ), $payload, false );
	wp_cache_delete( wi_build_queue_key( $campaign_id ), 'options' );

	$labels = wi_build_step_labels();
	wi_build_state_write(
		$campaign_id,
		array(
			'kampagne'        => $campaign_id,
			'schritt'         => 2,
			'schritte_gesamt' => wi_build_total_steps(),
			'etikett'         => $labels[2],
			'fertig'          => false,
			'gestartet'       => time(),
			'aktualisiert'    => time(),
			'links'           => wi_build_links( $campaign_id ),
			'fehler'          => '',
		)
	);

	wi_build_schedule( $campaign_id, 1 );
	return true;
}

/**
 * Read a queued job.
 *
 * @param int $campaign_id Campaign id.
 * @return array
 */
function wi_build_queue_load( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return array();
	}
	$job = get_option( wi_build_queue_key( $campaign_id ), array() );
	return is_array( $job ) ? $job : array();
}

/**
 * Schedule the background worker.
 *
 * @param int $campaign_id Campaign id.
 * @param int $delay       Seconds from now.
 * @return bool True when a run is scheduled (already scheduled counts as true).
 */
function wi_build_schedule( $campaign_id, $delay = 1 ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return false;
	}
	$hook = 'wi_build_run_rest';
	if ( wp_next_scheduled( $hook, array( $campaign_id ) ) ) {
		return true;
	}
	return (bool) wp_schedule_single_event( time() + max( 0, (int) $delay ), $hook, array( $campaign_id ) );
}

/**
 * The cron callback. Builds as much as fits into its own budget.
 *
 * @param int $campaign_id Campaign id.
 * @return void
 */
function wi_build_cron_run( $campaign_id ) {
	wi_build_run( $campaign_id, wi_build_total_steps(), 25 );
}
add_action( 'wi_build_run_rest', 'wi_build_cron_run', 10, 1 );

/**
 * Build up to $max_steps of one campaign, under the lock.
 *
 * @param int $campaign_id Campaign id.
 * @param int $max_steps   How many steps this call may build.
 * @param int $budget      Optional seconds after which no new step is started.
 * @return int Steps built.
 */
function wi_build_run( $campaign_id, $max_steps = 1, $budget = 0 ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return 0;
	}
	$state = wi_build_state_get( $campaign_id );
	if ( empty( $state ) || ! empty( $state['fertig'] ) ) {
		return 0;
	}
	// Kein Warten auf die anlegende Anfrage: die Registrierungsseiten und die Danke-Seite
	// schreiben nichts in die Kampagnen-Option und koennen sofort entstehen. Der letzte Schritt
	// prueft nach dem Schreiben nach (siehe wi_build_step_finish()).
	if ( ! wi_build_lock( $campaign_id ) ) {
		return 0;
	}

	// The page builders use get_current_user_id() as post_author and some of them check what
	// the current user may do. Cron runs with no user at all, so the campaign's own creator is
	// put in place for the duration of the background steps and restored afterwards.
	$wi_previous_user = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;
	$wi_builder_user  = wi_build_builder_user_id( $campaign_id );
	if ( $wi_builder_user > 0 ) {
		wp_set_current_user( $wi_builder_user );
	}

	$max_steps = max( 1, min( wi_build_total_steps(), (int) $max_steps ) );
	$stop_at   = $budget > 0 ? microtime( true ) + (float) $budget : 0;
	$built     = 0;

	for ( $n = 0; $n < $max_steps; $n++ ) {
		$state = wi_build_state_get( $campaign_id );
		if ( empty( $state ) || ! empty( $state['fertig'] ) || ! empty( $state['fehler'] ) ) {
			break;
		}
		$next = (int) $state['schritt'] + 1;
		if ( $next > wi_build_total_steps() ) {
			break;
		}
		$result = wi_build_run_step( $campaign_id, $next );
		if ( ! empty( $result['wartet'] ) ) {
			// Der letzte Schritt wartet noch auf das Ende der anlegenden Anfrage. Kein Fehler,
			// kein Schritt gezaehlt: der naechste Lauf macht weiter.
			break;
		}
		if ( empty( $result['ok'] ) ) {
			wi_build_state_fail( $campaign_id, isset( $result['fehler'] ) ? $result['fehler'] : 'Der Schritt konnte nicht abgeschlossen werden.' );
			break;
		}
		$built++;
		if ( $stop_at > 0 && microtime( true ) > $stop_at ) {
			break;
		}
	}

	wi_build_unlock( $campaign_id );

	if ( $wi_builder_user > 0 ) {
		wp_set_current_user( $wi_previous_user );
	}

	$state = wi_build_state_get( $campaign_id );
	if ( ! empty( $state ) && empty( $state['fertig'] ) && empty( $state['fehler'] ) ) {
		wi_build_schedule( $campaign_id, 1 );
	}
	return $built;
}

/**
 * Run exactly one step of a build.
 *
 * @param int $campaign_id Campaign id.
 * @param int $step        Step number (3 to 7; steps 1 and 2 belong to the creating request).
 * @return array{ok:bool,fehler?:string}
 */
function wi_build_run_step( $campaign_id, $step ) {
	$campaign_id = absint( $campaign_id );
	$step        = absint( $step );
	if ( $campaign_id < 1 || $step < 3 || $step > wi_build_total_steps() ) {
		return array( 'ok' => false, 'fehler' => 'Dieser Schritt ist unbekannt.' );
	}
	$job = wi_build_queue_load( $campaign_id );
	// Die Seitenschritte brauchen den Auftrag (dort steht das Kampagnen-JSON). Der LETZTE
	// Schritt nicht: er traegt nur ein, was schon auf der Seite steht, und laeuft deshalb auch
	// dann, wenn der Auftrag fehlt (z. B. nach einem aufgeraeumten Options-Speicher).
	if ( empty( $job ) && $step < wi_build_total_steps() ) {
		return array( 'ok' => false, 'fehler' => 'Der Auftrag zum Weiterbauen fehlt.' );
	}

	if ( $step >= 3 && $step <= 5 ) {
		return wi_build_step_registration_page( $campaign_id, $step - 2, $job );
	}
	if ( 6 === $step ) {
		return wi_build_step_thank_you_page( $campaign_id, $job );
	}
	return wi_build_step_finish( $campaign_id, $job );
}

/**
 * Steps 3 to 5: one registration layout, content merged the same way the synchronous
 * build merges it. Existing layout is reused, never duplicated.
 *
 * @param int   $campaign_id Campaign id.
 * @param int   $index       Layout number 1..3.
 * @param array $job         Queued job.
 * @return array{ok:bool,fehler?:string}
 */
function wi_build_step_registration_page( $campaign_id, $index, $job ) {
	$index = (int) $index;
	if ( $index < 1 || $index > 3 ) {
		return array( 'ok' => false, 'fehler' => 'Diese Registrierungsseite gibt es nicht.' );
	}
	$existing = wi_build_registration_page_ids( $campaign_id );
	$page_id  = isset( $existing[ $index ] ) ? (int) $existing[ $index ] : 0;

	if ( $page_id < 1 ) {
		if ( ! function_exists( 'webinarignition_create_registration_pages' ) ) {
			return array( 'ok' => false, 'fehler' => 'Die Seitenfunktion ist nicht geladen.' );
		}
		$created = webinarignition_create_registration_pages(
			$campaign_id,
			isset( $job['applang'] ) ? (string) $job['applang'] : '',
			isset( $job['template_names'] ) && is_array( $job['template_names'] ) ? $job['template_names'] : array(),
			$index
		);
		$created = function_exists( 'wi_sanitize_created_post_ids' )
			? wi_sanitize_created_post_ids( (array) $created )
			: array_filter( array_map( 'absint', (array) $created ) );
		$page_id = ! empty( $created ) ? (int) reset( $created ) : 0;
		if ( $page_id < 1 ) {
			return array( 'ok' => false, 'fehler' => sprintf( 'Die Registrierungsseite %d liess sich nicht anlegen.', $index ) );
		}
	}

	// The themed content travels with the job and is merged per page, exactly like the
	// synchronous path does it for all three at once.
	if ( function_exists( 'wi_ai_merge_registration_page_content' ) ) {
		$webinar      = webinarignition_array_to_object( isset( $job['json'] ) && is_array( $job['json'] ) ? $job['json'] : array() );
		$slots        = array();
		$template_key = 'template_' . $index;
		if ( isset( $webinar->custom_registration_pages ) ) {
			$slots = $webinar->custom_registration_pages;
			if ( is_object( $slots ) ) {
				$slots = json_decode( wp_json_encode( $slots ), true );
			}
		}
		if ( is_array( $slots ) && isset( $slots[ $template_key ] ) && is_array( $slots[ $template_key ] ) ) {
			wi_ai_merge_registration_page_content(
				$campaign_id,
				$page_id,
				$index,
				$slots[ $template_key ],
				$webinar
			);
		}
	}

	wi_build_state_advance( $campaign_id, $index + 2 );
	return array( 'ok' => true );
}

/**
 * Step 6: the thank-you page.
 *
 * `webinarignition_create_thank_you_page()` already returns an existing page instead of
 * making a second one, so the step is idempotent by itself.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $job         Queued job.
 * @return array{ok:bool,fehler?:string}
 */
function wi_build_step_thank_you_page( $campaign_id, $job ) {
	$existing = wi_build_existing_thank_you_page_id( $campaign_id );
	if ( $existing > 0 ) {
		wi_build_state_advance( $campaign_id, 6 );
		return array( 'ok' => true );
	}
	if ( ! function_exists( 'webinarignition_create_thank_you_page' ) ) {
		return array( 'ok' => false, 'fehler' => 'Die Seitenfunktion ist nicht geladen.' );
	}
	$maintitle = isset( $job['maintitle'] ) ? (string) $job['maintitle'] : '';
	// Die Sprache steht zu diesem Zeitpunkt schon auf der Kampagne (der schnelle Teil hat sie
	// geschrieben); der Auftrag ist nur der Rueckfall.
	$lang = '';
	$webinar = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
		: null;
	if ( is_object( $webinar ) && ! empty( $webinar->webinar_lang ) ) {
		$lang = (string) $webinar->webinar_lang;
	}
	if ( '' === $lang && isset( $job['applang'] ) ) {
		$lang = (string) $job['applang'];
	}
	$title = '' !== $maintitle
		? sprintf(
			/* translators: %s: webinar title */
			__( '%s Thank You', 'webinar-ignition' ),
			$maintitle
		)
		: null;

	$page_id = wi_created_post_id( webinarignition_create_thank_you_page( $campaign_id, $lang, $title ) );
	if ( $page_id < 1 ) {
		return array( 'ok' => false, 'fehler' => 'Die Danke-Seite liess sich nicht anlegen.' );
	}
	wi_build_state_advance( $campaign_id, 6 );
	return array( 'ok' => true );
}

/**
 * Step 6: the room step. Writes the pages into the campaign and finishes the build.
 *
 * The campaign object is read FRESH and only the fields this step owns are changed, because
 * the creating request (and the agent around it) may have written settings into the same
 * option after the fast part. Overwriting the whole object from the queued JSON would throw
 * those away.
 *
 * @param int   $campaign_id Campaign id.
 * @param array $job         Queued job.
 * @return array{ok:bool,fehler?:string}
 */
function wi_build_step_finish( $campaign_id, $job ) {
	$webinar = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
		: null;
	if ( ! is_object( $webinar ) ) {
		$webinar = webinarignition_array_to_object( isset( $job['json'] ) && is_array( $job['json'] ) ? $job['json'] : array() );
	}

	$pages = wi_build_registration_page_ids( $campaign_id );
	$all   = array();
	foreach ( array( 1, 2, 3 ) as $index ) {
		if ( ! empty( $pages[ $index ] ) ) {
			$all[] = (int) $pages[ $index ];
		}
	}
	$ty_page_id = wi_build_existing_thank_you_page_id( $campaign_id );

	$default_registration_page_id = 0;
	if ( ! empty( $all ) ) {
		$default_registration_page_id = function_exists( 'wi_pick_last_campaign_registration_page_id' )
			? (int) wi_pick_last_campaign_registration_page_id( $all, $campaign_id )
			: (int) end( $all );
	}

	$expected = array();
	if ( $default_registration_page_id > 0 ) {
		$webinar->default_registration_page = (string) $default_registration_page_id;
		$expected['default_registration_page'] = (string) $default_registration_page_id;
	}
	if ( ! empty( $all ) ) {
		$webinar->custom_registration_page  = $all;
		$expected['custom_registration_page'] = array_map( 'strval', $all );
	}
	if ( $ty_page_id > 0 ) {
		$webinar->custom_thankyou_page        = (string) $ty_page_id;
		$expected['custom_thankyou_page']     = (string) $ty_page_id;
	}

	// The page ids and the content they ended up with, read back from the pages themselves.
	if ( isset( $webinar->custom_registration_pages ) && ! empty( $all ) ) {
		$slots = $webinar->custom_registration_pages;
		if ( is_object( $slots ) ) {
			$slots = json_decode( wp_json_encode( $slots ), true );
		}
		if ( is_array( $slots ) && ! empty( $slots ) ) {
			foreach ( array( 1, 2, 3 ) as $index ) {
				$slot = 'template_' . $index;
				if ( empty( $pages[ $index ] ) || ! isset( $slots[ $slot ] ) || ! is_array( $slots[ $slot ] ) ) {
					continue;
				}
				$content = (string) get_post_field( 'post_content', (int) $pages[ $index ], 'raw' );
				$slots[ $slot ]['page_id'] = (int) $pages[ $index ];
				$slots[ $slot ]['content'] = wp_json_encode( $content );
			}
			$webinar->custom_registration_pages = webinarignition_array_to_object( $slots );
		}
	}

	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar );
	wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );

	if ( function_exists( 'wi_campaign_dataset_present' ) && ! wi_campaign_dataset_present( $campaign_id ) ) {
		return array( 'ok' => false, 'fehler' => 'Die Kampagne liess sich nicht speichern.' );
	}
	// Nachlesen statt annehmen (2026-10-25): die anlegende Anfrage schreibt dieselbe Option
	// nach dem Anlegen noch einmal. Landet ihre Fassung nach unserer, sind die Seiten wieder
	// ausgetragen. Dann laeuft dieser Schritt noch einmal, statt einen fertigen Bau zu melden,
	// in dem keine Seite haengt. Nach drei Versuchen ist es ein echter Fehler.
	if ( ! empty( $expected ) && function_exists( 'wi_campaign_dataset_matches' ) && ! wi_campaign_dataset_matches( $campaign_id, $expected ) ) {
		$state             = wi_build_state_get( $campaign_id );
		$state['versuche'] = (int) ( isset( $state['versuche'] ) ? $state['versuche'] : 0 ) + 1;
		if ( $state['versuche'] >= 3 ) {
			return array( 'ok' => false, 'fehler' => 'Die Seiten stehen nicht auf der Kampagne.' );
		}
		wi_build_state_write( $campaign_id, $state );
		return array( 'ok' => true, 'wartet' => true );
	}

	if ( function_exists( 'wi_apply_campaign_page_mode' ) && function_exists( 'wi_page_mode_from_import_object' ) ) {
		$page_output_path = isset( $job['page_output_path'] ) ? (string) $job['page_output_path'] : 'standard';
		$import_mode      = ( 'page_builder' === $page_output_path ) ? 'gb_sc_custom' : wi_page_mode_from_import_object( $webinar );
		$linked           = array();
		if ( 'page_builder' !== $page_output_path ) {
			$linked = array_map( 'intval', $all );
		}
		if ( $ty_page_id > 0 ) {
			$linked[] = (int) $ty_page_id;
		}
		wi_apply_campaign_page_mode( $campaign_id, $import_mode, $linked );
	}
	if ( function_exists( 'wi_auto_classify_registration_pages' ) ) {
		wi_auto_classify_registration_pages( $campaign_id );
	}

	// Was dieser Bau eingetragen hat, bleibt im Zustand stehen: damit ein spaeterer Blick
	// merkt, wenn eine andere Schreiboperation die Seiten wieder ausgetragen hat (siehe
	// wi_build_campaign_pages_ok()).
	$state              = wi_build_state_get( $campaign_id );
	$state['seiten']    = array_map( 'intval', $all );
	$state['danke_seite'] = (int) $ty_page_id;
	$state['versuche']  = 0;
	wi_build_state_write( $campaign_id, $state );

	wi_build_state_finish( $campaign_id );

	// Der grosse Auftrag (das Kampagnen-JSON) wird nicht mehr gebraucht, der letzte Schritt
	// aber schon: er muss wiederholbar bleiben, ohne die Option mit dem JSON zu fuellen.
	update_option(
		wi_build_queue_key( $campaign_id ),
		array(
			'kampagne'         => $campaign_id,
			'page_output_path' => isset( $job['page_output_path'] ) ? (string) $job['page_output_path'] : 'standard',
			'abgeschlossen'    => time(),
		),
		false
	);
	return array( 'ok' => true );
}

/**
 * The status ability: read the state, let the build advance one step, answer with the card.
 *
 * @param mixed $input Ability input.
 * @return array
 */
function wi_build_status_ability_run( $input ) {
	$campaign_id = 0;
	if ( is_array( $input ) && isset( $input['campaign_id'] ) ) {
		$campaign_id = absint( $input['campaign_id'] );
	}
	if ( $campaign_id < 1 ) {
		$campaign_id = wi_build_latest_campaign_id();
	}
	if ( $campaign_id > 0 ) {
		wi_build_self_drive( $campaign_id );
	}
	$payload = wi_build_status_payload( $campaign_id );
	$payload['ok'] = true;
	return $payload;
}

/**
 * Register the status ability on the site's own MCP door.
 *
 * Deliberately not a kernel tool: the build that reports progress is the one this connector
 * defers, and only that one carries a state record. The Mini and the wp-admin wizard build
 * synchronously and are finished when they answer, so a kernel-wide tool would be a promise
 * with nothing behind it for them. Should the Mini later build in the background as well,
 * this belongs in the kernel.
 *
 * @return void
 */
function wi_build_register_status_ability() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	$description = 'Reads how far the background build of a webinar has come: one card with a bar, a percentage, '
		. 'the step that is running right now and the honest remaining time, plus the registration and room links once '
		. 'it is finished. Read-only, it changes nothing. Call it about every 10 seconds and show the card to the host '
		. 'until `fertig` is true, so they see it moving. Never write or invent texts yourself and never start a second '
		. 'build: the build is already running on their site.';

	wp_register_ability(
		'webinarignition/get-build-status',
		array(
			'label'               => 'Read build progress',
			'description'         => function_exists( 'wi_mcp_server_trim_description' )
				? wi_mcp_server_trim_description( $description )
				: $description,
			'category'            => 'webinars',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'campaign_id' => array(
						'type'        => 'integer',
						'description' => 'The webinar (campaign) id. Leave it out when you asked before and the last build is meant.',
					),
				),
				'additionalProperties' => false,
			),
			'output_schema'       => array( 'type' => 'object' ),
			'execute_callback'    => 'wi_build_status_ability_run',
			// Dieselbe Rechtepruefung wie jede andere Faehigkeit dieser Seite; der Rueckfall
			// greift nur, wenn inc/wi-abilities.php nicht geladen ist.
			'permission_callback' => function () {
				if ( function_exists( 'wi_abilities_permission_callback' ) ) {
					return wi_abilities_permission_callback();
				}
				return current_user_can( 'manage_options' );
			},
			'meta'                => array(
				'public'       => true,
				'show_in_rest' => true,
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'wi_build_register_status_ability' );

/**
 * Throw away the build record of a campaign (queue, state, lock, scheduled run).
 *
 * Used when a create rolls back: what it queued belongs to a campaign that no longer exists.
 * Also used when a campaign is deleted.
 *
 * @param int $campaign_id Campaign id.
 * @return void
 */
function wi_build_discard( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}
	delete_option( wi_build_queue_key( $campaign_id ) );
	delete_option( wi_build_state_key( $campaign_id ) );
	delete_option( 'wi_build_lock_' . $campaign_id );
	wp_clear_scheduled_hook( 'wi_build_run_rest', array( $campaign_id ) );
}

/**
 * Is the deferred build available on this site?
 *
 * The kernel asks this before it decides to answer early; a site without this file keeps
 * the old, fully synchronous behaviour.
 *
 * @return bool
 */
function wi_build_defer_supported() {
	return function_exists( 'wi_build_queue_start' ) && function_exists( 'wi_ai_create_webinar_from_json' );
}
