<?php
/**
 * KI-Trichter — die Kachel (P12b).
 *
 * Gemessener Trichter vom 28.08.2026: 87 Texte → 30 Übergaben → 8 angekommen.
 * Der entscheidende Schritt danach — wurde daraus wirklich ein Webinar? — stand
 * nirgends. Seit P11 wird er aufgezeichnet (`webinar_built`), und hier ist er zu
 * sehen.
 *
 * Zwei Dinge, die diese Kachel anders macht als eine übliche Statistik:
 *
 *   1. TESTS SIND AUSGEBLENDET. Tobias' eigene Läufe tragen seit 2.8.55 `actor`
 *      (owner statt customer). Ohne diese Trennung misst man sich selbst und
 *      hält den eigenen Betrieb für Nachfrage.
 *   2. SIE ZEIGT AUCH, WAS SCHIEFLIEF. Wie viele Texte Standardtext geblieben
 *      sind und wie oft etwas abgeschnitten wurde — die Zahlen aus der
 *      Bau-Quittung (P1b/P7). Ein Trichter, der nur Erfolge zählt, verschweigt
 *      genau das, woran man arbeiten müsste.
 *
 * Liest ausschliesslich lokal (die Bau-Quittungen dieser Installation). Kein
 * Aufruf nach draussen beim Öffnen des Dashboards — eine Kachel, die eine
 * Netzwerkanfrage auslöst, macht jedes wp-admin langsamer.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Die Kachel anmelden.
 *
 * @return void
 */
function wi_ai_funnel_dashboard_register() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_add_dashboard_widget(
		'wi_ai_funnel_dashboard',
		_x( 'AI funnel — what the assistant built', 'admin_ui', 'webinar-ignition' ),
		'wi_ai_funnel_dashboard_render',
		null,
		null,
		'side',
		'default'
	);
}
add_action( 'wp_dashboard_setup', 'wi_ai_funnel_dashboard_register' );

/**
 * Die Zahlen für ein Zeitfenster zusammenrechnen.
 *
 * @param int $days Tage rückwärts; 0 = alles.
 * @return array{builds:int,seconds_median:float,degradings:int,truncated:int,standard:int,written:int,thin:int}
 */
function wi_ai_funnel_dashboard_numbers( $days = 30 ) {
	$out = array(
		'builds'         => 0,
		'seconds_median' => 0.0,
		'degradings'     => 0,
		'truncated'      => 0,
		'standard'       => 0,
		'written'        => 0,
		'thin'           => 0,
	);

	if ( ! function_exists( 'wi_build_receipts_recent' ) ) {
		return $out;
	}

	$receipts = wi_build_receipts_recent( 50 );
	if ( empty( $receipts ) ) {
		return $out;
	}

	$cutoff  = ( $days > 0 ) ? ( time() - ( $days * DAY_IN_SECONDS ) ) : 0;
	$seconds = array();

	foreach ( $receipts as $r ) {
		if ( ! is_array( $r ) || empty( $r['opened_gmt'] ) ) {
			continue;
		}
		if ( $cutoff > 0 && strtotime( $r['opened_gmt'] . ' UTC' ) < $cutoff ) {
			continue;
		}
		// Eigene Tests raus — dieselbe Trennung wie im Lernbuch (P12a).
		if ( isset( $r['context']['actor'] ) && 'owner' === (string) $r['context']['actor'] ) {
			continue;
		}

		$out['builds']++;
		if ( isset( $r['seconds'] ) ) {
			$seconds[] = (float) $r['seconds'];
		}
		$out['degradings'] += isset( $r['degradings_n'] ) ? (int) $r['degradings_n'] : 0;
		$out['truncated']  += isset( $r['truncated'] ) ? (int) $r['truncated'] : 0;

		if ( ! empty( $r['origins'] ) && is_array( $r['origins'] ) ) {
			$out['standard'] += isset( $r['origins']['template'] ) ? (int) $r['origins']['template'] : 0;
			$out['written']  += ( isset( $r['origins']['written'] ) ? (int) $r['origins']['written'] : 0 )
				+ ( isset( $r['origins']['source'] ) ? (int) $r['origins']['source'] : 0 );
		}
		if ( ! empty( $r['mirror']['verdict']['thin'] ) ) {
			$out['thin']++;
		}
	}

	if ( ! empty( $seconds ) ) {
		sort( $seconds );
		$mid                   = (int) floor( count( $seconds ) / 2 );
		$out['seconds_median'] = ( 0 === count( $seconds ) % 2 )
			? round( ( $seconds[ $mid - 1 ] + $seconds[ $mid ] ) / 2, 1 )
			: round( $seconds[ $mid ], 1 );
	}

	return $out;
}

/**
 * Die Kachel zeichnen.
 *
 * @return void
 */
function wi_ai_funnel_dashboard_render() {
	$windows = array(
		7   => _x( '7 days', 'admin_ui', 'webinar-ignition' ),
		30  => _x( '30 days', 'admin_ui', 'webinar-ignition' ),
		90  => _x( '90 days', 'admin_ui', 'webinar-ignition' ),
		0   => _x( 'All time', 'admin_ui', 'webinar-ignition' ),
	);

	$any = false;
	echo '<table class="widefat striped" style="border:0">';
	echo '<thead><tr>';
	echo '<th style="padding-left:0"></th>';
	echo '<th style="text-align:right">' . esc_html_x( 'Built', 'admin_ui', 'webinar-ignition' ) . '</th>';
	echo '<th style="text-align:right">' . esc_html_x( 'Median', 'admin_ui', 'webinar-ignition' ) . '</th>';
	echo '<th style="text-align:right">' . esc_html_x( 'Standard texts', 'admin_ui', 'webinar-ignition' ) . '</th>';
	echo '</tr></thead><tbody>';

	foreach ( $windows as $days => $label ) {
		$n = wi_ai_funnel_dashboard_numbers( $days );
		if ( $n['builds'] > 0 ) {
			$any = true;
		}
		$total_texts = $n['standard'] + $n['written'];
		echo '<tr>';
		echo '<td style="padding-left:0">' . esc_html( $label ) . '</td>';
		echo '<td style="text-align:right"><strong>' . esc_html( number_format_i18n( $n['builds'] ) ) . '</strong></td>';
		echo '<td style="text-align:right">' . esc_html( $n['seconds_median'] > 0 ? number_format_i18n( $n['seconds_median'], 1 ) . ' s' : '—' ) . '</td>';
		echo '<td style="text-align:right">' . esc_html( $total_texts > 0 ? $n['standard'] . ' / ' . $total_texts : '—' ) . '</td>';
		echo '</tr>';
	}
	echo '</tbody></table>';

	if ( ! $any ) {
		echo '<p class="description">' . esc_html_x(
			'No builds recorded yet. The moment the assistant builds a webinar here, this fills up — how long it took, and how much of it is your wording rather than ours.',
			'admin_marketing',
			'webinar-ignition'
		) . '</p>';
		return;
	}

	// Was schieflief — die Zahlen, die eine uebliche Statistik weglaesst.
	$n = wi_ai_funnel_dashboard_numbers( 30 );
	$notes = array();

	if ( $n['degradings'] > 0 ) {
		$notes[] = sprintf(
			/* translators: %d: how many parts fell back to a standard text in the last 30 days. */
			_x( '%d part(s) fell back to a standard text.', 'admin_ui', 'webinar-ignition' ),
			$n['degradings']
		);
	}
	if ( $n['truncated'] > 0 ) {
		$notes[] = sprintf(
			/* translators: %d: how many answers were cut off. */
			_x( '%d answer(s) were cut off and written again.', 'admin_ui', 'webinar-ignition' ),
			$n['truncated']
		);
	}
	if ( $n['thin'] > 0 ) {
		$notes[] = sprintf(
			/* translators: %d: how many builds started with almost no material. */
			_x( '%d build(s) started with very little material — that is where standard wording comes from.', 'admin_marketing', 'webinar-ignition' ),
			$n['thin']
		);
	}

	if ( ! empty( $notes ) ) {
		echo '<p class="description" style="margin-top:8px">' . esc_html_x( 'Last 30 days:', 'admin_ui', 'webinar-ignition' ) . ' ' . esc_html( implode( ' ', $notes ) ) . '</p>';
	} else {
		echo '<p class="description" style="margin-top:8px">' . esc_html_x( 'Last 30 days: nothing fell back, nothing was cut off.', 'admin_ui', 'webinar-ignition' ) . '</p>';
	}

	echo '<p class="description" style="margin-top:4px;opacity:.75">' . esc_html_x( 'Your own test runs are not counted here.', 'admin_ui', 'webinar-ignition' ) . '</p>';
}
