<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Second-chance opt-in modal (Option C). Included from inc/wi-optin-overlay.php on the
// admin footer; the guard wi_optin_overlay_active() has already run. The modal hosts the
// existing opt-in building block (UI/opt-in/optin-popup-section-link.php) in overlay mode:
// pending hosts see the pending banner, registered-without-tracking hosts the reoptin card,
// everyone else a primary card with an always-visible, pre-filled, editable email field that
// posts through the existing admin_post_wi_optin_email_capture handler.

$wi_optin_overlay_mode = true;

// Close target depends on the host state: pending hosts dismiss the pending banner,
// all others run the momentum-only skip (wi_optin_overlay_close_url in inc/wi-optin-overlay.php).
$wi_overlay_dismiss_url = function_exists( 'wi_optin_overlay_close_url' )
	? wi_optin_overlay_close_url()
	: admin_url( 'admin.php?page=webinarignition-dashboard' );

$wi_overlay_close_label = _x( 'Not right now', 'admin_marketing', 'webinar-ignition' );
?>
<div class="wi-optin-overlay" id="wi-optin-overlay" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( __( 'Opt-in 4 success', 'webinar-ignition' ) ); ?>">
	<div class="wi-optin-overlay__backdrop" data-wi-optin-overlay-close></div>
	<div class="wi-optin-overlay__panel" role="document">
		<a class="wi-optin-overlay__x" href="<?php echo esc_url( $wi_overlay_dismiss_url ); ?>" data-wi-optin-overlay-close>
			<span aria-hidden="true">&times;</span><span class="screen-reader-text"><?php echo esc_html( $wi_overlay_close_label ); ?></span>
		</a>
		<div class="wi-optin-overlay__card">
			<?php
			$wi_optin_overlay_partial = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'UI/opt-in/optin-popup-section-link.php' : '';
			if ( $wi_optin_overlay_partial && is_readable( $wi_optin_overlay_partial ) ) {
				include $wi_optin_overlay_partial;
			}
			?>
		</div>
		<p class="wi-optin-overlay__later">
			<a href="<?php echo esc_url( $wi_overlay_dismiss_url ); ?>"><?php echo esc_html( $wi_overlay_close_label ); ?></a>
		</p>
	</div>
	<script>
	(function () {
		var root = document.getElementById( 'wi-optin-overlay' );
		if ( ! root ) {
			return;
		}
		var dismissUrl = null;
		var later = root.querySelector( '.wi-optin-overlay__later a' );
		if ( later ) {
			dismissUrl = later.getAttribute( 'href' );
		}
		function dismiss() {
			/* Closing without connecting is today's dismiss action (pending dismiss +
			 * momentum skip, nonce-guarded); navigate to it so the state really flips. */
			if ( dismissUrl ) {
				window.location.href = dismissUrl;
			}
		}
		root.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( t && t.closest && t.closest( '[data-wi-optin-overlay-close]' ) ) {
				return; /* Real anchor to the nonce'd dismiss URL; let the default run. */
			}
			if ( t && t.closest && t.closest( '.wi-optin-overlay__backdrop' ) ) {
				e.preventDefault();
				dismiss();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			var open = document.getElementById( 'wi-optin-overlay' );
			if ( 27 === ( e.keyCode || e.which ) && open ) {
				dismiss();
			}
		} );
	})();
	</script>
</div>
