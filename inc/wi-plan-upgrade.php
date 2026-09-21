<?php
/**
 * Der Weg von einer Grenze zum Kauf — und wieder zurück.
 *
 * Bisher sprang jede Upgrade-Stelle auf einen fest eingetragenen Plan, ließ den Gastgeber
 * nach dem Kauf irgendwo im Dashboard stehen, und niemand konnte hinterher sagen, welche
 * Grenze ihn eigentlich überzeugt hat. Drei Dinge fehlten, alle drei stecken hier:
 *
 *   1. Der PASSENDE Plan. Wer auf Essential den Registranten-Export will, braucht Unlimited
 *      — Plus anzubieten heißt, ihn für das zu bezahlen zu lassen, wofür er gar nicht kam.
 *      Welcher Plan es kann, steht in der Tabelle; hier wird nur der günstigste genommen.
 *   2. Der RÜCKWEG. Er wollte etwas Bestimmtes tun. Nach dem Kauf soll er dort weitermachen,
 *      nicht suchen.
 *   3. Die HERKUNFT. Jeder Klick notiert, an welcher Wand er stand. Danach ist ablesbar,
 *      welche Grenze verkauft — und welche nur ärgert.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Free und Premium bringen diese Datei beide mit, darum der Wächter. Er darf aber nicht an
// einer Funktion dieser Datei hängen: PHP bindet die Funktionsnamen schon beim Kompilieren,
// also ist function_exists( 'wi_plan_upgrade_url' ) bereits beim allerersten Laden wahr. Die
// Datei stieg dann genau hier aus, und die drei Konstanten und beide add_action() darunter
// blieben für immer ungetan. Übrig blieben Funktionen, die ihre eigenen Konstanten nicht mehr
// finden — als „Undefined constant WI_PLAN_UPGRADE_ACTION" mitten in der Live-Konsole. Der
// Wächter hängt jetzt an einer Konstante: die gibt es erst, wenn die Datei wirklich lief.
if ( defined( 'WI_PLAN_UPGRADE_ACTION' ) ) {
	return;
}

const WI_PLAN_UPGRADE_ACTION = 'wi_plan_upgrade';
const WI_PLAN_UPGRADE_STATS  = 'wi_plan_upgrade_clicks';
const WI_PLAN_UPGRADE_META   = 'wi_plan_upgrade_return';

/**
 * Der Link, den eine Grenze anbietet.
 *
 * @param string $feature    Spalte der Plan-Tabelle, z. B. 'export_leads'.
 * @param string $return_url Wohin es nach dem Kauf weitergehen soll. Leer = aktuelle Seite.
 * @return string Leer, wenn kein Plan dieses Merkmal verkauft.
 */
function wi_plan_upgrade_url( $feature, $return_url = '' ) {
	$feature = sanitize_key( (string) $feature );
	if ( '' === $feature || '' === wi_plan_upgrade_target( $feature ) ) {
		return '';
	}
	if ( '' === $return_url && isset( $_SERVER['REQUEST_URI'] ) ) {
		$return_url = admin_url( ltrim( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), '/' ) );
		if ( false !== strpos( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), '/wp-admin/' ) ) {
			$return_url = home_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}
	}
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => WI_PLAN_UPGRADE_ACTION,
				'for'    => $feature,
				'return' => rawurlencode( $return_url ),
			),
			admin_url( 'admin-post.php' )
		),
		WI_PLAN_UPGRADE_ACTION
	);
}

/**
 * Wie oft wurde an welcher Wand geklickt.
 *
 * Bewusst eine schlichte Zählung in einer Option: kein Fremddienst, keine Besucherdaten,
 * nur die Frage „welche Grenze bringt jemanden zum Kaufen".
 *
 * @return array<string,array{count:int,last:int,plan:string}>
 */
function wi_plan_upgrade_stats() {
	$raw = get_option( WI_PLAN_UPGRADE_STATS, array() );
	return is_array( $raw ) ? $raw : array();
}

/**
 * @param string $feature Spalte der Plan-Tabelle.
 * @param string $plan    Ziel-Plan.
 * @return void
 */
function wi_plan_upgrade_record( $feature, $plan ) {
	$stats = wi_plan_upgrade_stats();
	if ( ! isset( $stats[ $feature ] ) || ! is_array( $stats[ $feature ] ) ) {
		$stats[ $feature ] = array( 'count' => 0, 'last' => 0, 'plan' => '' );
	}
	$stats[ $feature ]['count'] = (int) $stats[ $feature ]['count'] + 1;
	$stats[ $feature ]['last']  = time();
	$stats[ $feature ]['plan']  = (string) $plan;
	update_option( WI_PLAN_UPGRADE_STATS, $stats, false );
}

add_action(
	'admin_post_' . WI_PLAN_UPGRADE_ACTION,
	static function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'webinar-ignition' ), 403 );
		}
		check_admin_referer( WI_PLAN_UPGRADE_ACTION );

		$feature = isset( $_GET['for'] ) ? sanitize_key( wp_unslash( $_GET['for'] ) ) : '';
		$plan    = $feature ? wi_plan_upgrade_target( $feature ) : '';
		if ( '' === $plan ) {
			wp_safe_redirect( admin_url() );
			exit;
		}

		wi_plan_upgrade_record( $feature, $plan );

		// Den Rückweg merken — er gehört zum Menschen, nicht zur URL, damit er einen Umweg
		// über Freemius und zurück übersteht.
		$return = isset( $_GET['return'] ) ? esc_url_raw( rawurldecode( (string) wp_unslash( $_GET['return'] ) ) ) : '';
		if ( '' !== $return ) {
			update_user_meta(
				get_current_user_id(),
				WI_PLAN_UPGRADE_META,
				array( 'feature' => $feature, 'url' => $return, 'at' => time() )
			);
		}

		$url = '';
		if ( function_exists( 'wi_freemius_checkout_url_for_plan_slug' ) ) {
			$url = (string) wi_freemius_checkout_url_for_plan_slug(
				$plan,
				array( 'billing_cycle' => 'annual' )
			);
		}
		if ( '' === $url && function_exists( 'webinarignition_fs' ) && method_exists( webinarignition_fs(), 'checkout_url' ) ) {
			$url = (string) webinarignition_fs()->checkout_url();
		}
		if ( '' === $url ) {
			$url = defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ? WEBINARIGNITION_UPGRADE_LINK : admin_url();
		}
		wp_redirect( $url );
		exit;
	}
);

/**
 * Nach dem Kauf: zurück zu der Stelle, für die er gekauft hat.
 *
 * Erst wenn das Merkmal wirklich frei ist — sonst schickt der Hinweis ihn an dieselbe Wand
 * zurück, an der er gerade stand.
 */
add_action(
	'admin_notices',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'wi_plan_can' ) ) {
			return;
		}
		$back = get_user_meta( get_current_user_id(), WI_PLAN_UPGRADE_META, true );
		if ( ! is_array( $back ) || empty( $back['url'] ) || empty( $back['feature'] ) ) {
			return;
		}
		// Nach einer Woche ist der Moment vorbei; dann lieber nichts sagen.
		if ( time() - (int) $back['at'] > WEEK_IN_SECONDS ) {
			delete_user_meta( get_current_user_id(), WI_PLAN_UPGRADE_META );
			return;
		}
		if ( ! wi_plan_can( $back['feature'] ) ) {
			return;
		}
		delete_user_meta( get_current_user_id(), WI_PLAN_UPGRADE_META );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html_x( 'Your licence is active — the feature you came for is unlocked.', 'admin_marketing', 'webinar-ignition' ),
			esc_url( $back['url'] ),
			esc_html_x( 'Take me back there', 'admin_marketing', 'webinar-ignition' )
		);
	}
);
