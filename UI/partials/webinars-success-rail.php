<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Tobias 2026-11-15 (§11y 1): dieselbe Quelle wie Menue und Leiste.
$wi_rail_state         = function_exists( 'wi_agent_site_connection_state' ) ? (string) wi_agent_site_connection_state() : '';
$is_pending_activation = ( 'pending' === $wi_rail_state ) || webinarignition_fs()->is_pending_activation();
$is_registered         = function_exists( 'wi_agent_site_is_fully_connected' )
		? wi_agent_site_is_fully_connected()
		: ( webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed() );
$pending_dismissed     = function_exists( 'wi_optin_pending_ui_is_dismissed' ) && wi_optin_pending_ui_is_dismissed();
$show_optin_block      = wp_validate_boolean( $is_pending_activation ) || ! $is_registered;
if ( $show_optin_block && function_exists( 'wi_optin_should_show_primary_ask' ) && ! wi_optin_should_show_primary_ask() ) {
	$show_optin_block = false;
}
// Second-chance overlay (wi-optin-overlay.php): when the modal shows on this request, the
// inline card / pending banner is suppressed here so the host never sees card AND overlay.
if ( $show_optin_block && function_exists( 'wi_optin_overlay_active' ) && wi_optin_overlay_active() ) {
	$show_optin_block = false;
}
if ( $show_optin_block && function_exists( 'wi_optin_momentum_consume_recovery' ) ) {
	wi_optin_momentum_consume_recovery();
}
// Compact under video: only when pending was dismissed (reopen), not a second connect CTA.
$show_compact_optin = ! $is_registered && $is_pending_activation && $pending_dismissed;
if ( $show_compact_optin && function_exists( 'wi_optin_should_show_primary_ask' ) && ! wi_optin_should_show_primary_ask() ) {
	$show_compact_optin = false;
}
$wi_optin_needs_capture = function_exists( 'wi_optin_needs_capture' ) && wi_optin_needs_capture();


$wi_fs               = webinarignition_fs();
$wi_trial_utilized   = method_exists( $wi_fs, 'is_trial_utilized' ) && $wi_fs->is_trial_utilized();
$wi_is_paying        = method_exists( $wi_fs, 'is_paying' ) && $wi_fs->is_paying();
$wi_is_on_trial      = method_exists( $wi_fs, 'is_trial' ) && $wi_fs->is_trial();
// Plus upgrade/trial: Freemius pricing page with plan preselected (checkout iframe rejects stale pricing_id).
$wi_plus_checkout_base = array(
	'billing_cycle' => 'annual',
	'currency'      => 'auto',
	'checkout'      => false,
);
$wi_plus_trial_url    = function_exists( 'wi_freemius_checkout_url_for_plan_slug' )
	? wi_freemius_checkout_url_for_plan_slug( 'ultimate_powerup_tier3a', array_merge( $wi_plus_checkout_base, array( 'trial' => true ) ) )
	: admin_url( 'admin.php?page=webinarignition-dashboard-pricing&trial=true&currency=auto' );
$wi_plus_upgrade_url  = function_exists( 'wi_freemius_checkout_url_for_plan_slug' )
	? wi_freemius_checkout_url_for_plan_slug( 'ultimate_powerup_tier3a', array_merge( $wi_plus_checkout_base, array( 'trial' => false ) ) )
	: admin_url( 'admin.php?page=webinarignition-dashboard-pricing&currency=auto' );
$wi_show_plus_trial  = ! $wi_trial_utilized && ! $wi_is_on_trial && ! $wi_is_paying;
$wi_show_plus_upgrade = $wi_trial_utilized && ! $wi_is_on_trial && ! $wi_is_paying;
?>
<div class="wi-webinars-success-rail" role="complementary" aria-label="<?php esc_attr_e( 'WebinarIgnition onboarding and resources', 'webinar-ignition' ); ?>">
	<div class="wi-webinars-success-rail__cols">
	<div class="webinar_dashboard_box_design wi_licence_box wi-webinars-success-rail__trial">
		<?php
		if ( $show_optin_block ) {
			require WEBINARIGNITION_PATH . 'UI/opt-in/optin-popup-section-link.php';
		}
		?>
		<?php if ( $wi_show_plus_trial ) : ?>
		<div class="wi-success-promo-card">
			<h3 class="wi-success-promo-card__title"><?php esc_html_e( 'Start your Plus trial', 'webinar-ignition' ); ?></h3>
			<p class="wi-success-promo-card__text">
				<?php esc_html_e( 'Thirty days of Plus, with free setup, training, and consulting included.', 'webinar-ignition' ); ?>
			</p>
			<p class="wi-success-promo-card__actions">
				<a class="wi-success-promo-btn wi-success-promo-btn--primary" href="<?php echo esc_url( $wi_plus_trial_url ); ?>">
					<?php esc_html_e( 'Start 30-day Plus trial', 'webinar-ignition' ); ?>
				</a>
				<a class="wi-success-promo-btn wi-success-promo-btn--ghost" href="https://webinarignition.com/meet-us/#unlimited-plus-license" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Free setup &amp; training', 'webinar-ignition' ); ?>
				</a>
			</p>
		</div>
		<?php elseif ( $wi_show_plus_upgrade ) : ?>
		<div class="wi-success-promo-card">
			<h3 class="wi-success-promo-card__title"><?php esc_html_e( 'Upgrade to Plus', 'webinar-ignition' ); ?></h3>
			<p class="wi-success-promo-card__text">
				<?php esc_html_e( 'Get Plus features with free setup, training, and consulting included.', 'webinar-ignition' ); ?>
			</p>
			<p class="wi-success-promo-card__actions">
				<a class="wi-success-promo-btn wi-success-promo-btn--primary" href="<?php echo esc_url( $wi_plus_upgrade_url ); ?>">
					<?php esc_html_e( 'Upgrade to Plus', 'webinar-ignition' ); ?>
				</a>
				<a class="wi-success-promo-btn wi-success-promo-btn--ghost" href="https://webinarignition.com/meet-us/#unlimited-plus-license" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Free setup &amp; training', 'webinar-ignition' ); ?>
				</a>
			</p>
		</div>
		<?php endif; ?>
		<?php if ( $show_compact_optin ) : ?>
			<div class="wi-optin-compact" id="opt-in-box-compact">
				<p class="wi-optin-compact__eyebrow"><?php esc_html_e( 'While you get started', 'webinar-ignition' ); ?></p>
				<h4 class="wi-optin-compact__title"><?php esc_html_e( 'Connect site', 'webinar-ignition' ); ?></h4>
				<p class="wi-optin-compact__text">
					<?php esc_html_e( 'Connect so tips and live help match your setup. Product activity only, no participant data.', 'webinar-ignition' ); ?>
				</p>
				<p class="wi-optin-compact__actions">
					<a class="wi-success-promo-btn wi-success-promo-btn--primary" href="<?php echo esc_url( function_exists( 'wi_optin_pending_ui_reopen_url' ) ? wi_optin_pending_ui_reopen_url() : admin_url( 'admin.php?page=webinarignition-dashboard#opt-in-box' ) ); ?>">
						<?php esc_html_e( 'Show confirmation again', 'webinar-ignition' ); ?>
					</a>
				</p>
			</div>
		<?php endif; ?>
	</div>
	</div>
	<p class="wi-webinars-success-rail__live-links">
		<?php esc_html_e( 'See a webinar live or watch the on-demand demo:', 'webinar-ignition' ); ?>
		<a href="https://webinarignition.com/the-webinar-driving-school/" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Thursday (English)', 'webinar-ignition' ); ?>
		</a>
		<a href="https://webinar.campfiremarketing.de/webinar-fahrschule/" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Thursday (German)', 'webinar-ignition' ); ?>
		</a>
		<a href="https://demo.webinarignition.com/" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'On-demand demo', 'webinar-ignition' ); ?>
		</a>
	</p>
	<button type="button" class="wi-webinars-success-rail__peek" aria-expanded="false">
		<?php esc_html_e( 'Show more', 'webinar-ignition' ); ?>
	</button>
	<script>
	(function () {
		var rail = document.currentScript && document.currentScript.parentElement;
		if ( ! rail || ! rail.classList.contains( 'wi-webinars-success-rail' ) ) {
			rail = document.querySelector( '.wi-webinars-success-rail' );
		}
		if ( ! rail ) {
			return;
		}
		var btn = rail.querySelector( '.wi-webinars-success-rail__peek' );
		var labelMore = <?php echo wp_json_encode( __( 'Show more', 'webinar-ignition' ) ); ?>;
		var labelLess = <?php echo wp_json_encode( __( 'Show less', 'webinar-ignition' ) ); ?>;
		var pinned = false;
		var dwellMs = 600;
		var moveTolerance = 8;
		var hoverTimer = null;
		var suppressed = false;
		var lastX = 0;
		var lastY = 0;
		function setOpen( open ) {
			rail.classList.toggle( 'is-expanded', !! open );
			if ( btn ) {
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				btn.textContent = open ? labelLess : labelMore;
			}
		}
		function clearDwell() {
			if ( hoverTimer ) {
				window.clearTimeout( hoverTimer );
				hoverTimer = null;
			}
		}
		function restartDwell() {
			clearDwell();
			if ( suppressed || rail.classList.contains( 'is-hover-open' ) ) {
				return;
			}
			hoverTimer = window.setTimeout( function () {
				hoverTimer = null;
				rail.classList.add( 'is-hover-open' );
			}, dwellMs );
		}
		/* Hover expand waits for the pointer to rest: moving across the rail on the
		 * way to the webinar list must not open it. JS pin (button) opens instantly. */
		setOpen( false );
		if ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				pinned = ! pinned;
				setOpen( pinned );
				clearDwell();
				if ( ! pinned ) {
					/* Collapse on demand and stay collapsed until the pointer leaves. */
					suppressed = true;
					rail.classList.remove( 'is-hover-open' );
				}
			} );
		}
		/* Touch devices never hover-expand (CSS media query); guard the timer too,
		 * because tapping fires a synthetic mouseenter in many browsers. */
		if ( ! window.matchMedia || ! window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			return;
		}
		rail.addEventListener( 'mouseenter', function ( e ) {
			suppressed = false;
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		rail.addEventListener( 'mousemove', function ( e ) {
			if ( Math.abs( e.clientX - lastX ) < moveTolerance && Math.abs( e.clientY - lastY ) < moveTolerance ) {
				return;
			}
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		rail.addEventListener( 'wheel', function () {
			restartDwell();
		}, { passive: true } );
		rail.addEventListener( 'mouseleave', function () {
			clearDwell();
			suppressed = false;
			rail.classList.remove( 'is-hover-open' );
		} );
	})();
	</script>
</div>
