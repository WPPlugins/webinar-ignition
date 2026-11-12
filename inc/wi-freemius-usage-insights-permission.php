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
	if ( ! function_exists( 'webinarignition_fs' ) || ! class_exists( 'FS_Permission_Manager' ) ) {
		return true;
	}

	return FS_Permission_Manager::instance( webinarignition_fs() )->is_permission_allowed(
		FS_Permission_Manager::PERMISSION_NEWSLETTER,
		true
	);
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
	$permission['default'] = $pm->is_permission_allowed( FS_Permission_Manager::PERMISSION_NEWSLETTER, true );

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
