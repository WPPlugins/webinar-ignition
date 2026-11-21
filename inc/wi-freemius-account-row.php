<?php
/**
 * Die Konto-Zeile: Name, E-Mail und Rechnung auf der Konto-Seite (B4, 16.11.2026).
 *
 * Warum wir das selbst bauen: die Konto-Seite ist die von Freemius
 * (`admin.php?page=webinarignition-dashboard-account`), und das SDK baut seine Tabelle selbst.
 * Unter Whitelabel verwirft es die Zeilen Name, E-Mail und User-ID und den Kasten
 * "Billing & Invoices" (`vendor/freemius/templates/account.php:384` und `:99`). Das ist keine
 * Vermutung, sondern am 16.11. auf dem Cloudways-Staging gemessen:
 * `$fs->is_whitelabeled()` = true, die Lizenz traegt `is_whitelabeled` = true.
 *
 * Whitelabel setzt eine Entwickler-Lizenz. Eine normale Kunden-Lizenz tut es nicht; auf
 * `/funnel2` (frei, bestaetigt) meldet `is_whitelabeled()` false und das SDK baut die Zeilen.
 * Ohne Whitelabel haengen wir deshalb nichts dazu, sonst stuende alles zweimal da.
 *
 * Der Host braucht Name, Adresse und Rechnung auch dann. Fehlt eine Angabe, steht der Grund
 * da, nie eine leere Zelle (OPTIN-1: eine Anzeige, eine Wahrheit).
 *
 * Die Lizenz ist `is_free_localhost` = true, deshalb greift der Weg auch auf einer lokalen
 * Installation.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_freemius_account_payments' ) ) {
	/**
	 * Die Rechnungen des angemeldeten Freemius-Nutzers als Kennung und Datum, eine Stunde
	 * zwischengespeichert.
	 *
	 * `_fetch_payments()` ist der Weg, den das SDK in seinem eigenen Template nimmt
	 * (`templates/account/payments.php:48`). Ohne Zwischenspeicher fragt jede Ansicht der
	 * Konto-Seite die Freemius-API.
	 *
	 * Zwischengespeichert werden NUR Kennung und Datum, nie die fertige Adresse: die traegt
	 * eine Signatur mit `auth_date` (`_get_invoice_api_url()`, Freemius-API) und ist damit
	 * zeitgebunden. Eine Stunde alte Adresse waere ein toter Link. Die Adresse entsteht
	 * deshalb bei jedem Zeichnen neu.
	 *
	 * @param object $fs Freemius-Instanz.
	 * @return array Liste aus array( 'id' => int, 'created' => string ), leer wenn keine da
	 *               sind oder die API schweigt.
	 */
	function wi_freemius_account_payments( $fs ) {
		if ( ! is_object( $fs ) || ! method_exists( $fs, '_fetch_payments' ) ) {
			return array();
		}

		$user = method_exists( $fs, 'get_user' ) ? $fs->get_user() : null;
		// Ohne Nutzerkennung gibt es keinen Schluessel, der zwei Konten trennt. Dann wird
		// nicht zwischengespeichert, statt eine leere Antwort fuer alle zu merken.
		$user_id = is_object( $user ) && isset( $user->id ) ? (int) $user->id : 0;
		$key     = $user_id > 0 ? 'wi_fs_payments_' . $user_id : '';

		if ( '' !== $key ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$rows     = array();
		$payments = $fs->_fetch_payments();
		if ( is_array( $payments ) ) {
			foreach ( $payments as $payment ) {
				if ( ! is_object( $payment ) || ! isset( $payment->id ) ) {
					continue;
				}
				$rows[] = array(
					'id'      => (int) $payment->id,
					'created' => isset( $payment->created ) ? (string) $payment->created : '',
				);
			}
		}

		if ( '' !== $key ) {
			set_transient( $key, $rows, HOUR_IN_SECONDS );
		}

		return $rows;
	}
}

if ( ! function_exists( 'wi_freemius_account_name' ) ) {
	/**
	 * Vor- und Nachname aus der Freemius-Antwort. Die Felder heissen `first` und `last`,
	 * nicht `first_name` und `last_name` (am 16.11. an der Antwort gelesen).
	 *
	 * @param object $user Freemius-Nutzer.
	 * @return string Name, leer wenn keiner gespeichert ist.
	 */
	function wi_freemius_account_name( $user ) {
		if ( ! is_object( $user ) ) {
			return '';
		}

		$first = isset( $user->first ) ? (string) $user->first : '';
		$last  = isset( $user->last ) ? (string) $user->last : '';

		return trim( $first . ' ' . $last );
	}
}

if ( ! function_exists( 'wi_freemius_account_row' ) ) {
	/**
	 * Baut die Zeilen. Getrennt vom Zeichnen, damit die Abnahme sie ohne HTML pruefen kann.
	 *
	 * @param object $fs Freemius-Instanz.
	 * @return array Liste aus array( 'label' => …, 'value' => …, 'links' => array( … ) ), leer wenn
	 *               das SDK die Zeilen selbst baut.
	 */
	function wi_freemius_account_row( $fs ) {
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_whitelabeled' ) ) {
			return array();
		}

		// Ohne Whitelabel stehen Name, E-Mail und "Billing & Invoices" schon da.
		if ( ! $fs->is_whitelabeled() ) {
			return array();
		}

		$user = method_exists( $fs, 'get_user' ) ? $fs->get_user() : null;

		$name = wi_freemius_account_name( $user );
		$rows = array(
			array(
				'label'  => __( 'Name', 'webinar-ignition' ),
				'value'  => $name,
				'reason' => '' !== $name ? '' : __( 'Freemius has no name on this account yet.', 'webinar-ignition' ),
				'links'  => array(),
			),
		);

		$email = is_object( $user ) && isset( $user->email ) ? (string) $user->email : '';
		$has   = '' !== $email && is_email( $email );
		$rows[] = array(
			'label'  => __( 'Email', 'webinar-ignition' ),
			'value'  => $has ? $email : '',
			'reason' => $has ? '' : __( 'Freemius has no confirmed email address on this account yet.', 'webinar-ignition' ),
			'links'  => array(),
		);

		$links = array();
		foreach ( wi_freemius_account_payments( $fs ) as $payment ) {
			if ( ! is_array( $payment ) || ! isset( $payment['id'] ) ) {
				continue;
			}
			$url = method_exists( $fs, '_get_invoice_api_url' ) ? $fs->_get_invoice_api_url( $payment['id'] ) : '';
			if ( '' === $url ) {
				continue;
			}
			$created = '' !== $payment['created'] ? strtotime( $payment['created'] ) : false;
			$links[] = array(
				'url'   => $url,
				'label' => false !== $created
					? date_i18n( get_option( 'date_format' ), $created )
					: (string) $payment['id'],
			);
		}

		$rows[] = array(
			'label'  => __( 'Invoice', 'webinar-ignition' ),
			'value'  => '',
			'reason' => array() === $links
				? __( 'No invoice yet. The first one comes with your first purchase.', 'webinar-ignition' )
				: '',
			'links'  => $links,
		);

		return $rows;
	}
}

if ( ! function_exists( 'wi_freemius_account_row_render' ) ) {
	/**
	 * Haengt die Zeile an die Konto-Seite. Der Haken kommt vom SDK selbst
	 * (`vendor/freemius/templates/account.php:881`, Name `fs_after_account_details_<slug>`).
	 *
	 * @param object $fs Freemius-Instanz, vom SDK uebergeben.
	 */
	function wi_freemius_account_row_render( $fs = null ) {
		if ( ! is_object( $fs ) ) {
			$fs = webinarignition_fs();
		}

		$rows = wi_freemius_account_row( $fs );
		if ( array() === $rows ) {
			return;
		}

		echo '<div class="postbox">';
		echo '<h3><span class="dashicons dashicons-id"></span> ' . esc_html__( 'Your account', 'webinar-ignition' ) . '</h3>';
		echo '<div class="inside">';
		echo '<table class="fs-key-value-table wi-account-row" cellspacing="0">';

		foreach ( $rows as $row ) {
			echo '<tr>';
			echo '<th>' . esc_html( $row['label'] ) . '</th>';
			echo '<td>';

			if ( array() !== $row['links'] ) {
				$parts = array();
				foreach ( $row['links'] as $link ) {
					$parts[] = sprintf(
						'<a href="%s" target="_blank" rel="noopener">%s</a>',
						esc_url( $link['url'] ),
						esc_html( $link['label'] )
					);
				}
				echo wp_kses_post( implode( ' &middot; ', $parts ) );
			} elseif ( '' !== (string) $row['value'] ) {
				echo esc_html( (string) $row['value'] );
			} elseif ( isset( $row['reason'] ) ) {
				echo '<span class="wi-account-row__reason">' . esc_html( (string) $row['reason'] ) . '</span>';
			}

			echo '</td>';
			echo '</tr>';
		}

		echo '</table>';
		echo '</div>';
		echo '</div>';
	}
}

add_action( 'fs_after_account_details_webinar-ignition', 'wi_freemius_account_row_render', 10, 1 );
