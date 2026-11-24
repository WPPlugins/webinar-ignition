<?php
/**
 * Freemius optional permission row for WebinarIgnition usage insights (newsletter permission).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Freemius newsletter permission (usage insights) is allowed.
 *
 * @return bool
 */
function wi_usage_insights_newsletter_allowed() {
	if ( ! class_exists( 'FS_Permission_Manager' ) ) {
		// Ohne die Klasse gibt es keine gespeicherte Entscheidung; ohne Entscheidung gilt NEIN.
		return false;
	}

	return wi_freemius_permission_given( FS_Permission_Manager::PERMISSION_NEWSLETTER );
}

/**
 * Whether a Freemius permission counts as GIVEN: stored AND true.
 *
 * §5.10, Schritt 36 (Tobias 2026-11-23): "Gegeben" heisst gespeichert und wahr, nicht der
 * SDK-Standard. Gemessen am 20.11. auf dem lokalen Platz: das zweite Argument von
 * is_permission_allowed() ist NICHT die Vorgabe. Die Methode reicht es nur durch, wenn die
 * Berechtigung unbekannt ist; bei einer bekannten liest sie den Speicher und ohne Eintrag den
 * festen SDK-Wert `true`
 * (vendor/freemius/includes/managers/class-fs-permission-manager.php:481-512 und :588-598).
 * Ein `false` an dieser Stelle aendert also nichts. Was zaehlt, ist die Frage, ob der Host
 * ueberhaupt etwas gespeichert hat: ohne Eintrag gilt NEIN, mit gespeichertem `true` bleibt es
 * `true`. Eine Stelle fragt das SDK, zwei Namen lesen sie.
 *
 * @param string $permission Eine der FS_Permission_Manager::PERMISSION_*-Konstanten.
 * @return bool
 */
function wi_freemius_permission_given( $permission ) {
	if ( ! function_exists( 'webinarignition_fs' ) || ! class_exists( 'FS_Permission_Manager' ) ) {
		// Ohne Freemius gibt es keine gespeicherte Entscheidung. Ohne Entscheidung gilt NEIN.
		return false;
	}

	$pm = FS_Permission_Manager::instance( webinarignition_fs() );

	if ( ! method_exists( $pm, 'is_permission_set' ) ) {
		// Ohne diese Methode laesst sich "nichts gespeichert" nicht von "gespeichert: nein"
		// unterscheiden, weil is_permission_allowed() ohne Eintrag fest `true` liest. Bei
		// dieser Wahl gilt die Vorgabe NEIN. Freemius laedt die hoechste SDK-Fassung
		// (vendor/freemius/start.php), die mitgelieferte hat die Methode.
		return false;
	}

	if ( ! $pm->is_permission_set( $permission ) ) {
		return false;
	}

	// Zweites Argument: nur fuer eine unbekannte Berechtigung, kein Vorgabewert.
	return $pm->is_permission_allowed( $permission, false );
}

/**
 * Register Freemius newsletter permission copy + optional toggle behavior.
 */
function wi_freemius_usage_insights_register_permission_filters() {
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return;
	}

	$fs = webinarignition_fs();

	// Tobias 2026-11-09: der Block sagt positiv, was er gibt. Der Haken meint WebinarIgnition
	// selbst (Hilfe, Produkt-Updates, Angebote rund ums Webinar), nie andere Produkte. Er ist
	// kein Tor fuer die Nutzungssignale, die haengen am Dienst und haben ihren eigenen
	// Ausschalter auf dieser Seite.
	$fs->add_filter(
		'permission_newsletter_label',
		function () {
			return esc_html__( 'Help, updates and offers for WebinarIgnition, plus usage signals from this site so the help fits your webinar.', 'webinar-ignition' );
		}
	);

	$fs->add_filter(
		'permission_newsletter_desc',
		function () {
			return esc_html__( 'Product updates and help when a step is stuck; usage signals from your checklist, never participant or lead data.', 'webinar-ignition' );
		}
	);

	$fs->add_filter(
		'permission_newsletter_tooltip',
		function () {
			return esc_html__( 'One click in any email unsubscribes you, and there you choose whether you want product updates only or offers too. The usage signals stop with your local switch on this page.', 'webinar-ignition' );
		}
	);

	$fs->add_filter(
		'permission_list',
		function ( $permissions ) {
			foreach ( $permissions as $index => $permission ) {
				if ( isset( $permission['id'] ) && FS_Permission_Manager::PERMISSION_NEWSLETTER === $permission['id'] ) {
					$permissions[ $index ]['optional'] = true;
				}
			}

			return $permissions;
		}
	);
}

/**
 * Inject usage insights permission row into Freemius opt-out modal (optional section).
 */
function wi_freemius_usage_insights_inject_opt_out_row() {
	if ( ! function_exists( 'webinarignition_fs' ) || ! class_exists( 'FS_Permission_Manager' ) ) {
		return;
	}

	$fs = webinarignition_fs();
	$pm = FS_Permission_Manager::instance( $fs );

	$permission = $pm->get_newsletter_permission();
	$permission['optional'] = true;
	// 20.11.2026 (Tobias): dieselbe Quelle wie das Tor, sonst zeigt der Opt-out-Kasten einen
	// Haken, den niemand gesetzt hat. Ein `false` als zweites Argument von
	// is_permission_allowed() hilft hier naemlich nicht: die Methode gibt es nur bei einer
	// unbekannten Berechtigung zurueck und liest sonst den Speicher, ohne Eintrag `true`
	// (vendor/freemius/includes/managers/class-fs-permission-manager.php:481-486, :588-598).
	// Gegenpruefung 20.11.2026: der Haken stand deshalb auf AN, waehrend das Tor NEIN sagte.
	$permission['default'] = wi_usage_insights_newsletter_allowed();

	ob_start();
	$pm->render_permission( $permission );
	$row_html = ob_get_clean();

	if ( '' === $row_html ) {
		return;
	}

	$plugin_id = (int) $fs->get_id();
	?>
	<div id="wi-fs-usage-insights-permission-template" style="display:none;"><?php echo $row_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
	<script>
	(function ($) {
		$(function () {
			var pluginId = <?php echo (int) $plugin_id; ?>;
			var $modal = $('#fs_opt_out_' + pluginId);
			if (!$modal.length) {
				return;
			}
			var $optionalList = $modal.find('.fs-optional-permissions ul');
			var $template = $('#wi-fs-usage-insights-permission-template li');
			if (!$optionalList.length || !$template.length || $optionalList.find('#fs_permission_newsletter').length) {
				return;
			}
			$optionalList.append($template.clone());
		});
	})(jQuery);
	</script>
	<?php
}

add_action( 'webinarignition_fs_loaded', 'wi_freemius_usage_insights_register_permission_filters' );
add_action( 'init', 'wi_freemius_usage_insights_register_permission_filters', 25 );
add_action( 'admin_footer-plugins.php', 'wi_freemius_usage_insights_inject_opt_out_row' );
