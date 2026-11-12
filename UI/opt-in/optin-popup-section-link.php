<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
$is_pending_activation =  webinarignition_fs()->is_pending_activation();
$is_registered = webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed();
$show_pending_banner = function_exists( 'wi_optin_pending_ui_should_show_banner' )
	? wi_optin_pending_ui_should_show_banner()
	: ( $is_pending_activation && wp_validate_boolean( $is_pending_activation ) );
$pending_dismissed = function_exists( 'wi_optin_pending_ui_is_dismissed' ) && wi_optin_pending_ui_is_dismissed();
// Overlay mode (optin-dashboard-overlay.php): the same card, presented in the second-chance
// modal. Registered-but-tracking-off hosts keep their reoptin card (no capture semantics).
$wi_optin_overlay_mode = ! empty( $wi_optin_overlay_mode );
$wi_fs_raw_registered  = method_exists( webinarignition_fs(), 'is_registered' ) && webinarignition_fs()->is_registered();
// Large opt-in card: not pending (or pending already dismissed uses compact rail instead).
$show_optin_card = ! $is_pending_activation && ! $is_registered;
if ( ! isset( $wi_optin_needs_capture ) ) {
	$wi_optin_needs_capture = function_exists( 'wi_optin_needs_capture' ) && wi_optin_needs_capture();
}
$wi_optin_capture_message = function_exists( 'wi_optin_email_capture_message' ) ? wi_optin_email_capture_message() : '';

// Freemius re-opt-in: three states.
$wi_fs_reoptin_ajax = null;

// 1. Anonymous / skipped → _reconnect + nonce (connect_again).
// 2. Fully disconnected → plain activation URL (connect overlay).
// 3. Opted-out (registered, tracking off) → same AJAX as Plugins page (toggle_permission_tracking).
//    Freemius only registers that AJAX handler when the HTTP referer resolves to plugins.php
//    (see Freemius::get_current_page()), so we POST with _wp_http_referer = plugins.php.
if ( webinarignition_fs()->is_anonymous() ) {
	$reconnect_url = webinarignition_fs()->get_activation_url( array(
		'nonce'     => wp_create_nonce( webinarignition_fs()->get_unique_affix() . '_reconnect' ),
		'fs_action' => ( webinarignition_fs()->get_unique_affix() . '_reconnect' ),
	) );
} elseif ( webinarignition_fs()->is_registered() && class_exists( 'FS_Permission_Manager' ) ) {
	$reconnect_url = '#';
	$fs              = webinarignition_fs();
	$perm_manager    = FS_Permission_Manager::instance( $fs );
	$permissions_csv = implode( ',', $perm_manager->get_site_tracking_permission_names() );
	$ajax_rel        = admin_url( 'admin-ajax.php', 'relative' );
	$ajax_rel       .= ( false === strpos( $ajax_rel, '?' ) ) ? '?' : '&';
	$ajax_rel       .= ( function_exists( 'fs_is_network_admin' ) && fs_is_network_admin() ? '_fs_network_admin' : '_fs_blog_admin' ) . '=true';
	$wi_fs_reoptin_ajax = array(
		'ajaxUrl'   => $ajax_rel,
		'action'    => $fs->get_ajax_action( 'toggle_permission_tracking' ),
		'security'  => $fs->get_ajax_security( 'toggle_permission_tracking' ),
		'moduleId'  => (string) $fs->get_id(),
		'permissions' => $permissions_csv,
		'referrer'  => admin_url( 'plugins.php' ),
		'redirect'  => admin_url( 'admin.php?page=webinarignition-dashboard' ),
	);
} elseif ( webinarignition_fs()->is_registered() ) {
	$reconnect_url = admin_url( 'plugins.php' );
} else {
	$reconnect_url = webinarignition_fs()->get_activation_url();
}
?>
<?php if ( $show_optin_card ) : ?>
	<div class="webinar_dashboard_box_design wi-optin-success-card">

		<div class="opt-in-popup" id="opt-in-box">
			<div class=" popup-btn-opt-in wi-optin-wrap">


				<div class="wi-content-wrap">
					<span class="wi-optin-success-icon" aria-hidden="true"><span class="dashicons dashicons-admin-users"></span></span>

					<div class="wi-desc-wrap">
						<h4><?php esc_html_e( 'Connect site', 'webinar-ignition' ); ?></h4>


						<?php
						$current_user_id = get_current_user_id();
						$user_data       = get_userdata($current_user_id);
						$profile_email   = $user_data->user_email;

						$profile_email_link = is_array( $wi_fs_reoptin_ajax )
							? '<a href="#" class="wi-fs-reoptin-trigger">' . esc_html( $profile_email ) . '</a>'
							: '<a href="' . esc_url( $reconnect_url ) . '">' . esc_html( $profile_email ) . '</a>';
						$change_mail_link = '<a href="' . esc_url(admin_url('profile.php')) . '">' . esc_html__( 'Change Mail', 'webinar-ignition' ) . '</a>'; ?>
						<?php if ( ! empty( $wi_optin_capture_message ) ) : ?>
							<p class="wi-optin-capture-status" role="status"><?php echo esc_html( $wi_optin_capture_message ); ?></p>
						<?php endif; ?>
						<?php if ( $wi_optin_overlay_mode && $show_optin_card && ! $wi_fs_raw_registered ) : ?>
						<p class="wi-optin-success-lead">
							<?php esc_html_e( 'Turn visitors into customers faster, with AI help that shows up when you need it.', 'webinar-ignition' ); ?>
						</p>
						<ul class="wi-optin-success-bullets">
							<li><?php esc_html_e( 'Finished webinar in minutes, not weeks', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Tech runs in the background while you persuade and sell', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Weekly live help whenever you get stuck', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Security and feature updates before the big day', 'webinar-ignition' ); ?></li>
						</ul>
						<p class="wi-optin-success-trust">
							<?php esc_html_e( 'Your confirmation and updates go to this email. Change it here if that inbox is wrong.', 'webinar-ignition' ); ?>
						</p>
						<form class="wi-optin-capture-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="wi_optin_email_capture" />
							<?php wp_nonce_field( 'wi_optin_email_capture' ); ?>
							<label class="screen-reader-text" for="wi_optin_capture_email"><?php esc_html_e( 'Email', 'webinar-ignition' ); ?></label>
							<input
								type="email"
								name="wi_optin_capture_email"
								id="wi_optin_capture_email"
								class="wi-optin-capture-input"
								value="<?php echo esc_attr( (string) $profile_email ); ?>"
								required
								autocomplete="email"
								placeholder="<?php echo esc_attr__( 'you@company.com', 'webinar-ignition' ); ?>"
								/>
								<div class="wi-btn-wrap">
								<button type="submit" class="wi-optin-capture-submit">
									<?php esc_html_e( 'Yes, connect me', 'webinar-ignition' ); ?>
								</button>
							</div>
						</form>
						<p class="wi-optin-overlay-trust">
							<?php esc_html_x( 'Usage insights = product activity only, no participant data. Leave anytime.', 'admin_marketing', 'webinar-ignition' ); ?>
						</p>
						<?php elseif ( ! empty( $wi_optin_needs_capture ) ) : ?>
						<p class="wi-optin-success-lead">
							<?php esc_html_e( 'Use an email you can open', 'webinar-ignition' ); ?>
						</p>
						<p class="wi-optin-success-trust">
							<?php esc_html_e( 'This site uses a temporary address. Enter the email where you want setup tips and updates. Product activity only, never participant data. Leave anytime.', 'webinar-ignition' ); ?>
						</p>
						<form class="wi-optin-capture-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="wi_optin_email_capture" />
							<?php wp_nonce_field( 'wi_optin_email_capture' ); ?>
							<label class="screen-reader-text" for="wi_optin_capture_email"><?php esc_html_e( 'Email', 'webinar-ignition' ); ?></label>
							<input
								type="email"
								name="wi_optin_capture_email"
								id="wi_optin_capture_email"
								class="wi-optin-capture-input"
								required
								autocomplete="email"
								placeholder="<?php echo esc_attr__( 'you@company.com', 'webinar-ignition' ); ?>"
							/>
							<div class="wi-btn-wrap">
								<button type="submit" class="wi-optin-capture-submit">
									<?php esc_html_e( 'Yes, connect me', 'webinar-ignition' ); ?>
								</button>
							</div>
						</form>
						<?php else : ?>
						<p class="wi-optin-success-lead">
							<?php esc_html_e( 'Turn visitors into customers faster, with AI help that shows up when you need it.', 'webinar-ignition' ); ?>
						</p>
						<ul class="wi-optin-success-bullets">
							<li><?php esc_html_e( 'Finished webinar in minutes, not weeks', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Tech runs in the background while you persuade and sell', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Weekly live help whenever you get stuck', 'webinar-ignition' ); ?></li>
							<li><?php esc_html_e( 'Security and feature updates before the big day', 'webinar-ignition' ); ?></li>
						</ul>
						<p class="wi-optin-success-trust">
							<?php
							echo wp_kses_post(
								sprintf(
									/* translators: %1$s: Profile email link, %2$s: Change email link */
									__( 'Usage insights = product activity only, no participant data. Leave anytime. You will be opted in with %1$s or %2$s.', 'webinar-ignition' ),
									$profile_email_link,
									$change_mail_link
								)
							);
							?>
						</p>


					<?php if ( is_array( $wi_fs_reoptin_ajax ) ) : ?>
						<div class="wi-btn-wrap">
							<button type="button" class="wi-fs-reoptin-trigger" style="cursor:pointer;text-decoration:none;color:white;background:inherit;border:0;font:inherit;padding:0;width:100%;text-align:center;">
								<?php esc_html_e( 'Yes, connect me', 'webinar-ignition' ); ?>
							</button>
						</div>
						<script>
						(function () {
							var cfg = <?php echo wp_json_encode( $wi_fs_reoptin_ajax ); ?>;
							function run() {
								var root = document.getElementById( 'opt-in-box' );
								if ( ! root || ! cfg ) {
									return;
								}
								var busy = false;
								function post() {
									if ( busy ) {
										return;
									}
									busy = true;
									var body = new URLSearchParams();
									body.set( 'action', cfg.action );
									body.set( 'security', cfg.security );
									body.set( 'module_id', cfg.moduleId );
									body.set( '_wp_http_referer', cfg.referrer );
									body.set( 'permissions', cfg.permissions );
									body.set( 'is_enabled', 'true' );
									fetch( cfg.ajaxUrl, {
										method: 'POST',
										headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
										body: body.toString(),
										credentials: 'same-origin'
									} )
										.then( function ( r ) { return r.json(); } )
										.then( function ( data ) {
											if ( data && data.success ) {
												window.location.href = cfg.redirect;
											} else {
												busy = false;
												var msg = ( data && data.data ) ? String( data.data ) : '<?php echo esc_js( __( 'Could not update opt-in. Try Plugins → WebinarIgnition → Opt In.', 'webinar-ignition' ) ); ?>';
												window.alert( msg );
											}
										} )
										.catch( function () {
											busy = false;
											window.alert( '<?php echo esc_js( __( 'Network error. Please try again.', 'webinar-ignition' ) ); ?>' );
										} );
								}
								root.addEventListener( 'click', function ( e ) {
									if ( e.target.closest( '.wi-fs-reoptin-trigger' ) ) {
										e.preventDefault();
										post();
									}
								} );
							}
							if ( document.readyState === 'loading' ) {
								document.addEventListener( 'DOMContentLoaded', run );
							} else {
								run();
							}
						})();
						</script>
					<?php else : ?>
						<div class="wi-btn-wrap">
							<a href="<?php echo esc_url( $reconnect_url ); ?>" style="text-decoration: none; color: white;">
								<?php esc_html_e( 'Yes, connect me', 'webinar-ignition' ); ?>
							</a>
						</div>
					<?php endif; ?>
						<?php endif; ?>


					</div>
				</div>



			</div>
		</div>
	</div>
<?php endif; ?>

<?php if ( $show_pending_banner ) : ?>
	<?php
		$current_dash_user = wp_get_current_user();
		// Die Adresse, an die Freemius wirklich geschickt hat (Tobias 2026-11-12): nach dem
		// Eintragen ueber die Karte ist das nicht die Profiladresse.
		$admin_email_raw  = function_exists( 'wi_optin_confirmation_email' )
			? wi_optin_confirmation_email()
			: ( ( $current_dash_user instanceof WP_User ) ? $current_dash_user->user_email : null );
		$wi_fs_resend_message = function_exists( 'wi_freemius_resend_confirmation_message' ) ? wi_freemius_resend_confirmation_message( $admin_email_raw ) : '';
		$dismiss_url = function_exists( 'wi_optin_pending_ui_dismiss_url' )
			? wi_optin_pending_ui_dismiss_url()
			: add_query_arg( 'i_confirmed', 'true', admin_url( 'admin.php?page=webinarignition-dashboard' ) );
		?>
		<div class="webinar_dashboard_box_design wi-optin-pending-card">

			<div class="opt-in-popup" id="opt-in-box">
				<div class="wi-optin-pending-hero">
					<div class="wi-optin-pending-hero__head">
						<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
						<h4 class="wi-optin-pending-hero__title"><?php esc_html_e( 'Almost there: unlock your success path', 'webinar-ignition' ); ?></h4>
					</div>
					<p class="wi-optin-pending-hero__lead">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: %s: Admin email address */
								__( 'We sent a short confirmation to <strong>%s</strong>.', 'webinar-ignition' ),
								esc_html( (string) $admin_email_raw )
							)
						);
						?>
					</p>
					<p class="wi-optin-pending-hero__lead">
						<?php esc_html_e( 'One click in that email connects setup tips, live help, and updates to your webinars.', 'webinar-ignition' ); ?>
					</p>
					<p class="wi-optin-pending-hero__fine">
						<?php esc_html_e( 'Product activity only, never participant data.', 'webinar-ignition' ); ?>
					</p>
				</div>

				<div class="wi-optin-pending-body">
				<?php if ( ! empty( $wi_fs_resend_message ) ) : ?>
					<p class="wi-fs-resend-message" role="status">
						<?php echo wp_kses_post( $wi_fs_resend_message ); ?>
					</p>
				<?php endif; ?>

				<form class="wi-optin-pending-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
					<input type="hidden" name="action" value="wi_freemius_resend_confirmation">
					<?php wp_nonce_field( 'wi_freemius_resend_confirmation' ); ?>
					<label class="wi-optin-pending-label" for="wi_fs_resend_email">
						<?php esc_html_e( 'Confirmation goes to this email — change it here if that inbox does not work', 'webinar-ignition' ); ?>
					</label>
					<input type="email" name="wi_fs_resend_email" id="wi_fs_resend_email" class="wi-optin-pending-input" value="<?php echo esc_attr( (string) $admin_email_raw ); ?>" required autocomplete="email" />
					<p class="wi-optin-pending-hint">
						<?php esc_html_e( 'Entering a different address also updates the WordPress admin email for this site, so your account stays correctly connected.', 'webinar-ignition' ); ?>
					</p>
					<button type="submit" class="btn btn-orange popup-btn-opt-in wi-i-confirmed wi-optin-pending-submit">
						<?php esc_html_e( 'Resend confirmation email', 'webinar-ignition' ); ?>
					</button>
				</form>
				</div>

				<p class="wi-optin-pending-ps">
					<?php
					echo wp_kses_post(
						sprintf(
							/* translators: %s: WebinarIgnition member login link */
							__( 'PS: If you need your license, use the %s.', 'webinar-ignition' ),
							'<a href="https://webinarignition.com/members/#!/login" target="_blank" rel="noopener noreferrer">' . esc_html__( 'WebinarIgnition member login', 'webinar-ignition' ) . '</a>'
						)
					);
					?>
				</p>

				<?php if ( ! $wi_optin_overlay_mode ) : ?>
				<p class="wi-optin-pending-later">
					<a href="<?php echo esc_url( $dismiss_url ); ?>">
						<?php esc_html_e( "I'll confirm later", 'webinar-ignition' ); ?>
					</a>
				</p>
				<?php endif; ?>
			</div>
		</div>

	<?php if (get_option('wi_optin_confirmed', false) === true && get_option('wi_support_confirmed', false) === false) : ?>
		<div class="webinar_dashboard_box_design">
			<div class="opt-in-popup" id="opt-in-box-support">
				<a class="btn popup-btn-opt-in wi_non_clickable wi-confirmation-msg wi-blue-bg">
					<span class="dashicons dashicons-arrow-right-alt"></span>
					<?php esc_attr_e('Please add Support@webinarignition.com to your whitelist and address book so the success tutorials will reach you safely.', 'webinar-ignition'); ?>
				</a>

				<p class="btn btn-orange popup-btn-opt-in wi-i-confirmed">
					<a href="<?php echo esc_url(add_query_arg('wi_support_confirmed', 'true', admin_url('admin.php?page=webinarignition-dashboard'))); ?>">
						<?php esc_attr_e('Done', 'webinar-ignition'); ?>
					</a>
				</p>
			</div>
		</div>
	<?php endif; ?>

<?php endif; ?>
