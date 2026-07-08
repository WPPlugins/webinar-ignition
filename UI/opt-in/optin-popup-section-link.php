<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
$is_pending_activation =  webinarignition_fs()->is_pending_activation();
$is_registered = webinarignition_fs()->is_registered() && webinarignition_fs()->is_tracking_allowed();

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
<?php if (! $is_pending_activation &&  ! $is_registered) : ?>
	<div class="webinar_dashboard_box_design">

		<div class="opt-in-popup" id="opt-in-box">
			<div class=" popup-btn-opt-in wi-optin-wrap">


				<div class="wi-content-wrap">
					<img src="<?php echo esc_url(WEBINARIGNITION_URL . 'images/optin.png'); ?>" />

					<div class="wi-desc-wrap">
						<h4><?php esc_attr_e('Opt-in 4 success', 'webinar-ignition'); ?></h4>


						<?php
						$current_user_id = get_current_user_id();
						$user_data       = get_userdata($current_user_id);
						$profile_email   = $user_data->user_email;

						$profile_email_link = is_array( $wi_fs_reoptin_ajax )
							? '<a href="#" class="wi-fs-reoptin-trigger">' . esc_attr( $profile_email ) . '</a>'
							: '<a href="' . esc_url( $reconnect_url ) . '">' . esc_attr( $profile_email ) . '</a>';
						$change_mail_link = '<a href="' . esc_url(admin_url('profile.php')) . '">' . esc_attr__('Change Mail', 'webinar-ignition') . '</a>'; ?>
						<p>
							<?php
							echo sprintf(
								/* translators: %1$s: Profile email link, %2$s: Change email link */
								esc_html__('Subscribe now and be the first to find out about our latest offers and features. Usage insights help us support you while you build — product activity only, no participant data. You will be opted in with %1$s or %2$s.', 'webinar-ignition'),
								wp_kses_post($profile_email_link),
								wp_kses_post($change_mail_link)
							);
							?>
						</p>


					<?php if ( is_array( $wi_fs_reoptin_ajax ) ) : ?>
						<div class="wi-btn-wrap">
							<button type="button" class="wi-fs-reoptin-trigger" style="cursor:pointer;text-decoration:none;color:white;background:inherit;border:0;font:inherit;padding:0;width:100%;text-align:center;">
								<?php esc_html_e( 'Next: Subscribe', 'webinar-ignition' ); ?>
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
								<?php esc_html_e( 'Next: Subscribe', 'webinar-ignition' ); ?>
							</a>
						</div>
					<?php endif; ?>


					</div>
				</div>



			</div>
		</div>
	</div>
<?php endif; ?>

<?php if ($is_pending_activation && wp_validate_boolean($is_pending_activation)) : ?>
	<?php
		$current_dash_user = wp_get_current_user();
		$admin_email_raw  = ($current_dash_user instanceof WP_User) ? $current_dash_user->user_email : null;
		$wi_fs_resend_message = function_exists( 'wi_freemius_resend_confirmation_message' ) ? wi_freemius_resend_confirmation_message( $admin_email_raw ) : '';
		?>
		<div class="webinar_dashboard_box_design">

			<div class="opt-in-popup" id="opt-in-box">
				<a class="btn popup-btn-opt-in wi_non_clickable wi-confirmation-msg red-notification">
					<span class="dashicons dashicons-arrow-right-alt"></span>


					<?php
					$admin_email = esc_html($admin_email_raw);

					$message = sprintf(
						/* translators: %s: Admin email address */
						__('Thanks! You should receive a confirmation email for <b>WebinarIgnition</b> to your mailbox at %s. Please make sure you click the button in that email to complete the opt-in.', 'webinar-ignition'),
						$admin_email
					);

					echo wp_kses_post($message);
					?>
				</a>

				<?php if ( ! empty( $wi_fs_resend_message ) ) : ?>
					<p class="wi-fs-resend-message" style="margin:10px 0 0;">
						<?php echo wp_kses_post( $wi_fs_resend_message ); ?>
					</p>
				<?php endif; ?>

				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" style="margin:10px 0 0;">
					<input type="hidden" name="action" value="wi_freemius_resend_confirmation">
					<?php wp_nonce_field( 'wi_freemius_resend_confirmation' ); ?>
					<button type="submit" class="btn btn-orange popup-btn-opt-in wi-i-confirmed" style="border:0;cursor:pointer;">
						<?php esc_html_e( 'Resend confirmation email', 'webinar-ignition' ); ?>
					</button>
				</form>

				<p class="btn btn-orange popup-btn-opt-in wi-i-confirmed">
					<a href="<?php echo esc_attr(add_query_arg('i_confirmed', 'true', admin_url('admin.php?page=webinarignition-dashboard'))); ?>">
						<!-- work77 -->
						<?php esc_attr_e('Skip Confirmation', 'webinar-ignition'); ?>
					</a>
				</p>
			</div>
		</div>

	<?php if (get_option('wi_optin_confirmed', false) === true && get_option('wi_support_confirmed', false) === false) : ?>
		<div class="webinar_dashboard_box_design">
			<div class="opt-in-popup" id="opt-in-box">
				<a class="btn popup-btn-opt-in wi_non_clickable wi-confirmation-msg wi-blue-bg">
					<span class="dashicons dashicons-arrow-right-alt"></span>
					<?php esc_attr_e('Please add Support@webinarignition.com to your whitelist and address book so the success tutorials will reach you safely.', 'webinar-ignition'); ?>
				</a>

				<p class="btn btn-orange popup-btn-opt-in wi-i-confirmed">
					<a href="<?php echo esc_attr(add_query_arg('wi_support_confirmed', 'true', admin_url('admin.php?page=webinarignition-dashboard'))); ?>">
						<!-- work77 -->
						<?php esc_attr_e('Done', 'webinar-ignition'); ?>
					</a>
				</p>
			</div>
		</div>
	<?php endif; ?>

<?php endif; ?>