<?php
/**
 * WebinarIgnition — die Shop-Lupe (Bruecke, Anzeigehaelfte): "Steht der Shop, den ich besitze?"
 *
 * Warum eine eigene Datei: `inc/wi-bridge.php` (Transport) und `inc/wi-bridge-shop.php`
 * (Shop-Seite) sind der Geldpfad — sie werden nur mit Pruefer angefasst. Die ANZEIGE gehoert
 * nicht dorthin. Diese Datei liest ausschliesslich und schreibt nichts:
 *
 *   - `wi_bridge_shop_box()`  uebersetzt die Antwort von `wi_bridge_shop_box_read()` in fuenf
 *     Zustaende mit einem Satz, den ein Gastgeber lesen kann.
 *   - `wi_bridge_shop_box_line()` ist genau EINE Zeile fuer die Konsole — deine Version, die
 *     Version des Shops, passt / passt nicht, plus Shop-Adresse und Pruefzeitpunkt.
 *
 * Der Grund fuer die Zeile (Tobias 14.10.2026, gemessen): "du musst in der console auch die
 * version checken, vom shop und vom wi auf der seite das muss passen. damit beste automation und
 * uebergabe." — und gemessen am lebenden Paar: das Panel sagte "Connected", waehrend die beiden
 * Seiten VERSCHIEDENE Geheimnisse trugen; der Fehler (`bad_signature`) kam erst, als ein Gutschein
 * scheiterte. "Connected" hiess nur "hier ist ein Geheimnis gesetzt" (`wi_bridge_is_connected()`).
 *
 * Die fuenf Zustaende behaupten absichtlich nirgends "alles gut", was nicht gemessen ist:
 *
 *   not_configured  keine Shop-Adresse eingetragen — nichts zu pruefen
 *   unreachable     der Shop antwortet nicht (oder die Antwort ist nicht gueltig signiert)
 *   mismatch        der Shop antwortet, aber die beiden Geheimnisse passen nicht zusammen
 *   version         die Verbindung steht; nur die Versionen driften (fits/older/newer/unknown)
 *   ready           Verbindung steht UND die Versionen passen
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_bridge_shop_box' ) ) {
	/**
	 * The five-state read of the shop, for the console.
	 *
	 * @param bool $fresh Skip the cache (a host clicked "check now").
	 * @return array{state:string,tone:string,sentence:string,advice:string,mine:string,theirs:string,origin:string,checked_at:int}
	 */
	function wi_bridge_shop_box( $fresh = false ) {
		$mine = function_exists( 'wi_bridge_site_version' ) ? (string) wi_bridge_site_version() : '';

		if ( ! function_exists( 'wi_bridge_shop_box_read' ) ) {
			return array( 'state' => 'unreachable', 'tone' => 'is-bad', 'sentence' => __( 'The bridge is not part of this build — no shop check is possible.', 'webinar-ignition' ), 'advice' => '', 'mine' => $mine, 'theirs' => '', 'origin' => '', 'checked_at' => 0 );
		}

		$box    = wi_bridge_shop_box_read( $fresh ? 1 : 300 );
		$origin = isset( $box['origin'] ) ? (string) $box['origin'] : '';
		$theirs = isset( $box['shop_version'] ) ? (string) $box['shop_version'] : '';
		$reason = isset( $box['reason'] ) ? (string) $box['reason'] : '';

		$out = array(
			'state'      => 'unreachable',
			'tone'       => 'is-bad',
			'sentence'   => '',
			'advice'     => '',
			'mine'       => $mine,
			'theirs'     => $theirs,
			'origin'     => $origin,
			'checked_at' => isset( $box['checked_at'] ) ? (int) $box['checked_at'] : 0,
		);

		if ( 'no_shop_configured' === $reason ) {
			$out['state']    = 'not_configured';
			$out['tone']     = 'is-info';
			$out['sentence'] = __( 'No shop address is stored yet — nothing to check.', 'webinar-ignition' );
			$out['advice']   = __( 'Enter your shop address (WooCommerce on this site, a shop on another site, or an external provider).', 'webinar-ignition' );
			return $out;
		}

		// A signature error is the one case that must NAME itself: this is what the host saw as
		// "the voucher could not be created (bad_signature)" while the panel said Connected.
		if ( in_array( $reason, array( 'bad_signature', 'stale' ), true ) ) {
			$out['state']    = 'mismatch';
			$out['tone']     = 'is-bad';
			$out['sentence'] = __( 'The shop answered, but the two sides do not share the same secret — the shop cannot vouch for this site.', 'webinar-ignition' );
			$out['advice']   = __( 'Re-connect the shop (the pairing installs the same secret on both sides), or copy the shared secret into both wp-config.php files.', 'webinar-ignition' );
			return $out;
		}

		if ( empty( $box['ok'] ) ) {
			$out['state']    = 'unreachable';
			$out['tone']     = 'is-bad';
			$out['sentence'] = sprintf(
				/* translators: %s: short technical reason. */
				__( 'The shop did not answer the check (%s).', 'webinar-ignition' ),
				'' !== $reason ? $reason : 'unreachable'
			);
			$out['advice'] = __( 'Check the shop address — a voucher can only be created when the shop answers.', 'webinar-ignition' );
			return $out;
		}

		$fit = function_exists( 'wi_bridge_version_fit' )
			? wi_bridge_version_fit( $mine, $theirs )
			: array( 'state' => 'unknown', 'advice' => '' );

		if ( 'fits' === $fit['state'] ) {
			$out['state']    = 'ready';
			$out['tone']     = 'is-good';
			$out['sentence'] = sprintf(
				/* translators: 1: shop origin, 2: version on both sides. */
				__( 'Connected and proven: %1$s answered the signed check — both sides run version %2$s.', 'webinar-ignition' ),
				'' !== $origin ? $origin : __( 'your shop', 'webinar-ignition' ),
				$theirs
			);
			$out['advice'] = '';
			return $out;
		}

		$out['state']    = 'version';
		$out['tone']     = 'is-info';
		$out['sentence'] = sprintf(
			/* translators: 1: shop origin, 2: own version, 3: shop version. */
			__( 'Connected: %1$s answered the signed check. Your version %2$s · shop %3$s.', 'webinar-ignition' ),
			'' !== $origin ? $origin : __( 'your shop', 'webinar-ignition' ),
			'' !== $mine ? $mine : '?',
			'' !== $theirs ? $theirs : __( 'not reported', 'webinar-ignition' )
		);
		$out['advice'] = isset( $fit['advice'] ) ? (string) $fit['advice'] : '';
		return $out;
	}
}

if ( ! function_exists( 'wi_bridge_shop_box_line' ) ) {
	/**
	 * The ONE line the console prints: your version · shop version · fits or not, plus address.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array{tone:string,html:string,text:string,state:string}
	 */
	function wi_bridge_shop_box_line( $fresh = false ) {
		$box     = wi_bridge_shop_box( $fresh );
		$mine    = '' !== $box['mine'] ? $box['mine'] : '?';
		$theirs  = '' !== $box['theirs'] ? $box['theirs'] : __( 'not reported', 'webinar-ignition' );
		$address = '' !== $box['origin'] ? $box['origin'] : __( 'shop address unknown', 'webinar-ignition' );

		$fit_label = array(
			'ready'          => __( 'fits', 'webinar-ignition' ),
			'version'        => __( 'check the versions', 'webinar-ignition' ),
			'mismatch'       => __( 'does not fit', 'webinar-ignition' ),
			'unreachable'    => __( 'no answer', 'webinar-ignition' ),
			'not_configured' => __( 'no shop stored', 'webinar-ignition' ),
		);
		$label = isset( $fit_label[ $box['state'] ] ) ? $fit_label[ $box['state'] ] : $box['state'];

		$text = sprintf(
			/* translators: 1: own version, 2: shop version, 3: fits/not, 4: shop address. */
			__( 'Your version %1$s · Shop %2$s · %3$s — %4$s', 'webinar-ignition' ),
			$mine,
			$theirs,
			$label,
			$address
		);

		$checked = '';
		if ( ! empty( $box['checked_at'] ) ) {
			$checked = sprintf(
				/* translators: %s: date and time of the last check. */
				__( 'Checked %s.', 'webinar-ignition' ),
				date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $box['checked_at'] )
			);
		}

		$html = '<span class="wi-bridge-box-text">' . esc_html( $text ) . '</span>';
		if ( '' !== (string) $box['sentence'] ) {
			$html .= '<span class="wi-bridge-box-sentence"> ' . esc_html( (string) $box['sentence'] ) . '</span>';
		}
		if ( '' !== (string) $box['advice'] ) {
			$html .= '<span class="wi-bridge-box-advice"> ' . esc_html( (string) $box['advice'] ) . '</span>';
		}
		if ( '' !== $checked ) {
			$html .= '<span class="wi-bridge-box-checked"> ' . esc_html( $checked ) . '</span>';
		}

		return array(
			'tone'  => (string) $box['tone'],
			'html'  => $html,
			'text'  => $text . ( '' !== (string) $box['advice'] ? ' ' . (string) $box['advice'] : '' ),
			'state' => (string) $box['state'],
		);
	}
}
