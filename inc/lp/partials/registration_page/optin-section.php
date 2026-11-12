<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 * @var $assets
 * @var $paid_check
 */
if ( isset( $webinar_data->webinar_status ) && ( 'draft' === $webinar_data->webinar_status ) && ( ! current_user_can( 'edit_posts' ) )){
	$webinar_status = 'redirect';
}else{
	$webinar_status = 'not_redirect';
}
$page_id = get_the_ID();
echo '<input class="wi_webinar_status" type="hidden" id="wi_webinar_status" value="' . esc_attr( $webinar_status ) . '">';
if(class_exists('NextendSocialLogin')) {
	$webinarignition_registration_shortcode		  	= get_option( 'webinarignition_registration_shortcode', '[nextend_social_login]' );
}else{
	$webinarignition_registration_shortcode		  	= get_option( 'webinarignition_registration_shortcode', '' );
}
$wi_render_admin_draft_notice = function() use ( $webinar_data ) {
	if ( ! isset( $webinar_data->webinar_status ) || ( 'draft' !== $webinar_data->webinar_status ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$wi_draft_settings_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_data->id ) );
	// #A2158 Two lines, not five. The reader of this notice is signed in and holds
	// manage_options, so his own address is the one that matters; naming the site admin_email
	// as well sent him off to test as somebody else.
	$wi_current_user = wp_get_current_user();
	$wi_notice_email = ( $wi_current_user && ! empty( $wi_current_user->user_email ) ) ? (string) $wi_current_user->user_email : '';
	if ( '' === $wi_notice_email ) {
		$wi_admin_email  = get_option( 'admin_email' );
		$wi_notice_email = ( is_string( $wi_admin_email ) && is_email( $wi_admin_email ) ) ? trim( $wi_admin_email ) : '';
	}
	?>
	<div class="wi-webinar-admin-draft-notice" style="display:flex;align-items:center;gap:10px;margin:0 0 16px;padding:10px 12px;border:1px solid #c2410c;border-radius:8px;background:#fff7ed;color:#7c2d12;font-size:14px;line-height:1.4;">
		<a href="<?php echo esc_url( $wi_draft_settings_url ); ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#7c2d12;color:#fff;text-decoration:none;flex:0 0 28px;" title="<?php echo esc_attr__( 'Webinar settings', 'webinar-ignition' ); ?>" aria-label="<?php echo esc_attr__( 'Webinar settings', 'webinar-ignition' ); ?>"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg></a>
		<div>
			<strong><?php esc_html_e( 'This webinar is unpublished. Publish to allow public registration.', 'webinar-ignition' ); ?></strong><br>
			<?php if ( '' !== $wi_notice_email ) : ?>
				<?php echo esc_html( sprintf( /* translators: %s: admin email */ __( 'Mail to participants is paused while you work, so nobody is sent into a closed webinar. Only your own address still receives everything: %s', 'webinar-ignition' ), $wi_notice_email ) ); ?>
			<?php else : ?>
				<?php esc_html_e( 'Mail to participants is paused while you work, so nobody is sent into a closed webinar. Admins of this site still receive everything.', 'webinar-ignition' ); ?>
			<?php endif; ?>
		</div>
	</div>
	<?php
};
if(webinarignition_fs()->is__premium_only()){
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();

	if ( ! empty( $is_webinar_available['available'] ) || ! wi_plan_is_essential() ) {
		?>
		<!-- EVENT DATE -->
		<?php webinarignition_get_lp_event_dates( $webinar_data, true ); 
		?>
		<!-- EVENT DATE - Finish -->
		<?php
		WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		$wi_reg_state_notice = function_exists( 'wi_campaign_state_for_notice' ) ? wi_campaign_state_for_notice( $webinar_data ) : '';
		if ( '' !== $wi_reg_state_notice ) {
			// #Status (Tobias 2026-11-12): seat gone (closed, or the late lockout has
			// passed). Same notice as the other renderer of this page.
			if ( function_exists( 'wi_campaign_state_notice_html' ) ) {
				echo wi_campaign_state_notice_html( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper.
					$wi_reg_state_notice,
					( isset( $webinar_data->lp_optin_closed ) ? (string) $webinar_data->lp_optin_closed : '' )
				);
			}
		} elseif ( wi_draft_is_visitor_view( $webinar_data ) ) {
			?>

			<?php wi_render_draft_visitor_notice( $webinar_data ); ?>

		<?php } else { ?>
			
			<?php if ( isset($webinar_data->paid_status) && 'paid' === $webinar_data->paid_status ) :
				$order_id = WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && 
				WebinarignitionManager::webinarignition_get_paid_webinar_type( $webinar_data ) === 'woocommerce' && 
				WebinarignitionManager::webinarignition_url_has_valid_wc_order_id();
				if ( $order_id ) {
					$paid_check = true;
				}
				?>
			
					<?php
					// Stripe is no longer a separate block: it lives INSIDE the one registration form
					// (see optin-form-generate.php) so it uses the same fields, the same validation and
					// the same look as a free registration. Only the external-provider buttons (PayPal,
					// WooCommerce, custom "other" URL) keep this standalone block. The host headline
					// stays the heading above the form for every provider.
					$wi_paid_is_stripe = function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data );
					?>
					<?php if ( $wi_paid_is_stripe ) : ?>
						<div class="paidHeadlineBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
							<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . ' <br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
						</div>
					<?php else : ?>
					
					<!-- PAID WEBINAR AREA -->
					<div class="paidWebinarBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
						<div>
							<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . ' <br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
							<p class="payment-errors" style="color: #EE3B3B; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
							<p class="payment-success" style="color: #659D32; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
						</div>
	
						<?php if ( ! webinarignition_usingPaypalPaymentOption( $webinar_data ) && 'woocommerce' !== $webinar_data->paid_button_type && $webinar_data->payment_form ) : ?>
							<?php echo esc_html( $webinar_data->payment_form ); ?>
						<?php endif; ?>
	
						<?php
	
						if ( 'custom' !== $webinar_data->paid_button_type ) {
							if ( webinarignition_usingPaypalPaymentOption( $webinar_data ) ) {
								$wi_paymentUrl = $webinar_data->paid_pay_url;
							} elseif ( in_array( $webinar_data->paid_button_type, array( 'woocommerce', 'other' ), true ) ) {
								$wi_paymentUrl = isset( $webinar_data->paid_pay_url ) ? $webinar_data->paid_pay_url : '';
							} else {
								$wi_paymentUrl = '';
							}
							?>
							<div class="button-container" style=" display: flex; text-align: center; margin-top: 20px;">
								<a href="<?php webinarignition_display( $wi_paymentUrl, '#' ); ?>" class="large button wp-block-button__link" id="order_button"
									style="background-color:
									<?php
									webinarignition_display(
										$webinar_data->paid_btn_color,
										''
									);
									?>
									; border: 1px solid rgba(0, 0, 0, 0.5) !important;">
									<?php
									webinarignition_display(
										( 'stripe' === $webinar_data->paid_button_type ) ? $webinar_data->stripe_paid_btn_copy : $webinar_data->paypal_paid_btn_copy,
										_x( 'Complete checkout to join', 'user_journey', 'webinar-ignition' )
									);
									?>
								</a>
							</div>
							<?php
						} else {
							echo do_shortcode( $webinar_data->paid_button_custom );
						}//end if
						?>
					</div>
					
					<?php endif; ?>
			
			<?php endif; ?>
			<?php if ( ! empty( $is_webinar_available ) && isset( $is_webinar_available['available'] ) || ! wi_plan_is_essential()  ) : ?>
				<?php 
					$wi_render_admin_draft_notice();
					webinarignition_generate_optin_form( $webinar_data, true ); ?>
	
				<div class="arintegration" style="display:none;">
					<?php if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/ar_form.php' ) ) { include WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; } ?>
				</div>
			<?php else : ?>
				<div class="optinHeadline wiOptinHeadline">
					<span class="optinHeadline1 wiOptinHeadline1"><?php echo esc_html_x( 'This webinar is full, please contact the host.', 'user_journey', 'webinar-ignition' ); ?></span>
				</div>
			<?php endif; ?>
			<?php
		}//end if
		WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
	} else {
		?>
		<div class="optinHeadline wiOptinHeadline">
			<span class="optinHeadline1 wiOptinHeadline1"><?php echo esc_html_x( 'This webinar is full, please contact the host.', 'user_journey', 'webinar-ignition' ); ?></span>
		</div>
		<?php
	}//end if
		}else{
		?>
		<!-- EVENT DATE -->
		<?php webinarignition_get_lp_event_dates( $webinar_data, true ); 
		?>
		<!-- EVENT DATE - Finish -->
		<?php
		WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		$wi_reg_state_notice = function_exists( 'wi_campaign_state_for_notice' ) ? wi_campaign_state_for_notice( $webinar_data ) : '';
		if ( '' !== $wi_reg_state_notice ) {
			// #Status (Tobias 2026-11-12): seat gone (closed, or the late lockout has
			// passed). Same notice as the other renderer of this page.
			if ( function_exists( 'wi_campaign_state_notice_html' ) ) {
				echo wi_campaign_state_notice_html( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the helper.
					$wi_reg_state_notice,
					( isset( $webinar_data->lp_optin_closed ) ? (string) $webinar_data->lp_optin_closed : '' )
				);
			}
		} elseif ( wi_draft_is_visitor_view( $webinar_data ) ) {
			?>

			<?php wi_render_draft_visitor_notice( $webinar_data ); ?>

		<?php } else { ?>
			
			<?php if ( isset($webinar_data->paid_status) && 'paid' === $webinar_data->paid_status ) :
				$order_id = WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && 
				WebinarignitionManager::webinarignition_get_paid_webinar_type( $webinar_data ) === 'woocommerce' && 
				WebinarignitionManager::webinarignition_url_has_valid_wc_order_id();
				if ( $order_id ) {
					$paid_check = true;
				}
				?>
			
					<?php
					// Stripe lives INSIDE the one registration form now (see optin-form-generate.php);
					// only external providers keep this standalone block. Headline stays for all.
					$wi_paid_is_stripe = function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data );
					?>
					<?php if ( $wi_paid_is_stripe ) : ?>
						<div class="paidHeadlineBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
							<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . ' <br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
						</div>
					<?php else : ?>
					
					<!-- PAID WEBINAR AREA -->
					<div class="paidWebinarBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
						<div>
							<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . ' <br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
							<p class="payment-errors" style="color: #EE3B3B; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
							<p class="payment-success" style="color: #659D32; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
						</div>
	
						<?php if ( ! webinarignition_usingPaypalPaymentOption( $webinar_data ) && 'woocommerce' !== $webinar_data->paid_button_type && $webinar_data->payment_form ) : ?>
							<?php echo esc_html( $webinar_data->payment_form ); ?>
						<?php endif; ?>
	
						<?php
	
						if ( 'custom' !== $webinar_data->paid_button_type ) {
							if ( webinarignition_usingPaypalPaymentOption( $webinar_data ) ) {
								$wi_paymentUrl = $webinar_data->paid_pay_url;
							} elseif ( in_array( $webinar_data->paid_button_type, array( 'woocommerce', 'other' ), true ) ) {
								$wi_paymentUrl = isset( $webinar_data->paid_pay_url ) ? $webinar_data->paid_pay_url : '';
							} else {
								$wi_paymentUrl = '';
							}
							?>
							<div class="button-container" style=" display: flex; text-align: center; margin-top: 20px;">
								<a href="<?php webinarignition_display( $wi_paymentUrl, '#' ); ?>" class="large button" id="order_button"
									style="background-color:
									<?php
									webinarignition_display(
										$webinar_data->paid_btn_color,
										'#5DA423'
									);
									?>
									; border: 1px solid rgba(0, 0, 0, 0.5) !important;">
									<?php
									webinarignition_display(
										( 'stripe' === $webinar_data->paid_button_type ) ? $webinar_data->stripe_paid_btn_copy : $webinar_data->paypal_paid_btn_copy,
										_x( 'Complete checkout to join', 'user_journey', 'webinar-ignition' )
									);
									?>
								</a>
							</div>
							<?php
						} else {
							echo do_shortcode( $webinar_data->paid_button_custom );
						}//end if
						?>
					</div>
					
					<?php endif; ?>
			
			<?php endif; 
				$wi_render_admin_draft_notice();
				webinarignition_generate_optin_form( $webinar_data, true ); ?>
	
				<div class="arintegration" style="display:none;">
					<?php if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/ar_form.php' ) ) { include WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; } ?>
				</div>
			<?php
		}//end if
		// WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
}

