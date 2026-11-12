<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 * @var $assets
 * @var $paid_check
 * @var $loginUrl
 * @var $user - Who is user
 */
?>

<?php
// #A1415 (One World): the OTHER renderer of this same surface (optin-section.php) tells the host
// that a draft webinar takes no registrations and that mail goes only to the admin address. This
// renderer never did. Measured on staging: on a draft campaign the logged-in host got a complete,
// working opt-in form here while every logged-out visitor got "This Webinar Is Unpublished" and no
// form at all — two different truths on one page, and 30 of the 60 newest campaigns are drafts.
// Host-only (manage_options), additive, same strings as there, so no new translation work.
if (
	isset( $webinar_data->webinar_status ) && 'draft' === $webinar_data->webinar_status
	&& current_user_can( 'manage_options' )
	&& empty( $GLOBALS['wi_reg_draft_notice_done'][ absint( $webinar_data->id ) ] )
) {
	$GLOBALS['wi_reg_draft_notice_done'][ absint( $webinar_data->id ) ] = true;
	$wi_draft_settings_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_data->id ) );
	// #A2158 Same two lines as the other renderer: the reader is signed in, so name his address.
	$wi_draft_user        = wp_get_current_user();
	$wi_draft_admin_email = ( $wi_draft_user && ! empty( $wi_draft_user->user_email ) ) ? (string) $wi_draft_user->user_email : '';
	if ( '' === $wi_draft_admin_email ) {
		$wi_draft_site_email  = get_option( 'admin_email' );
		$wi_draft_admin_email = ( is_string( $wi_draft_site_email ) && is_email( $wi_draft_site_email ) ) ? trim( $wi_draft_site_email ) : '';
	}
	?>
	<div class="wi-webinar-admin-draft-notice" style="margin:0 0 16px;padding:10px 12px;border:1px solid #c2410c;border-radius:8px;background:#fff7ed;color:#7c2d12;font-size:14px;line-height:1.4;">
		<strong><?php esc_html_e( 'This webinar is unpublished. Publish to allow public registration.', 'webinar-ignition' ); ?></strong><br>
		<?php if ( '' !== $wi_draft_admin_email ) : ?>
			<?php echo esc_html( sprintf( /* translators: %s: admin email */ __( 'Mail to participants is paused while you work, so nobody is sent into a closed webinar. Only your own address still receives everything: %s', 'webinar-ignition' ), $wi_draft_admin_email ) ); ?><br>
		<?php else : ?>
			<?php esc_html_e( 'Mail to participants is paused while you work, so nobody is sent into a closed webinar. Admins of this site still receive everything.', 'webinar-ignition' ); ?><br>
		<?php endif; ?>
		<a href="<?php echo esc_url( $wi_draft_settings_url ); ?>" target="_blank" rel="noopener noreferrer" style="color:#7c2d12;font-weight:700;text-decoration:underline;"><?php esc_html_e( 'Webinar settings', 'webinar-ignition' ); ?></a>
	</div>
	<?php
}

if(webinarignition_fs()->is__premium_only()){
	$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();

	if ( ! empty( $is_webinar_available['available'] ) || ! wi_plan_is_essential() ) {
		$wi_reg_state_notice = function_exists( 'wi_campaign_state_for_notice' ) ? wi_campaign_state_for_notice( $webinar_data ) : '';
		if ( '' !== $wi_reg_state_notice ) {
			// #Status (Tobias 2026-11-12): the seat is gone, either because the host
			// closed the campaign or because the late lockout has passed. One short
			// line, the host note if he wrote one, and the visible way to the next
			// dates with a ten second counter.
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
			
			<?php if ( 'paid' === $webinar_data->paid_status ) : ?>
			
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
					<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . '<br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
				</div>
			<?php else : ?>
			
			<!-- PAID WEBINAR AREA -->
			<div class="paidWebinarBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
				<div>
					<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . '<br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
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
					<a href="<?php webinarignition_display( $wi_paymentUrl, '#' ); ?>" class="large button" id="order_button"
						style=" width:100%; background-color:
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
					<?php
				} else {
					echo do_shortcode( $webinar_data->paid_button_custom );
				}//end if
				?>
			</div>
			
			<?php endif; ?>
	
			<?php endif; 
	
			if ( ! empty( $is_webinar_available['available'] ) || ! wi_plan_is_essential() ) { ?>
				<!-- OPTIN FORM -->
				<?php webinarignition_generate_optin_form( $webinar_data, true ); ?>
	
				<div class="arintegration" style="display:none;">
					<?php if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/ar_form.php' ) ) { include WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; } ?>
				</div>
	
				<?php
			} else {
				?>
				<div class="optinHeadline wiOptinHeadline">
					<span class="optinHeadline1 wiOptinHeadline1"><?php echo esc_html_x( 'This webinar is full, please contact the host.', 'user_journey', 'webinar-ignition' ); ?></span>
				</div>
				<?php
			}
		}//end if
	} else {
		?>
		<div class="optinHeadline wiOptinHeadline">
			<span class="optinHeadline1 wiOptinHeadline1"><?php echo esc_html_x( 'This webinar is full, please contact the host.', 'user_journey', 'webinar-ignition' ); ?></span>
		</div>
		<?php
	}//end if
}else{
		$wi_reg_state_notice = function_exists( 'wi_campaign_state_for_notice' ) ? wi_campaign_state_for_notice( $webinar_data ) : '';
		if ( '' !== $wi_reg_state_notice ) {
			// #Status (Tobias 2026-11-12): the seat is gone, either because the host
			// closed the campaign or because the late lockout has passed. One short
			// line, the host note if he wrote one, and the visible way to the next
			// dates with a ten second counter.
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
			
			<?php if ( 'paid' === $webinar_data->paid_status ) : ?>
			
			<?php $wi_paid_is_stripe = function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data ); ?>
			<?php if ( $wi_paid_is_stripe ) : ?>
				<div class="paidHeadlineBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
					<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . '<br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
				</div>
			<?php else : ?>
			
			<!-- PAID WEBINAR AREA -->
			<div class="paidWebinarBlock" <?php echo 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'"; ?>>
				<div>
					<?php webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . '<br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' ); ?>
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
					<a href="<?php webinarignition_display( $wi_paymentUrl, '#' ); ?>" class="large button" id="order_button"
						style=" width:100%; background-color:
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
					<?php
				} else {
					echo do_shortcode( $webinar_data->paid_button_custom );
				}//end if
				?>
			</div>
			
			<?php endif; ?>
			
			<?php endif; ?>
				<!-- OPTIN FORM -->
				<?php webinarignition_generate_optin_form( $webinar_data, true ); ?>
	
				<div class="arintegration" style="display:none;">
					<?php if ( file_exists( WEBINARIGNITION_PATH . 'inc/lp/ar_form.php' ) ) { include WEBINARIGNITION_PATH . 'inc/lp/ar_form.php'; } ?>
				</div>
	
				<?php
			
		}//end if	
}

