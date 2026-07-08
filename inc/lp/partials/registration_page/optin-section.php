<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
/**
 * @var $webinar_data
 * @var $assets
 * @var $paid_check
 */
if ( isset( $webinar_data->webinar_status ) && 'draft' === $webinar_data->webinar_status && !current_user_can( 'edit_posts' ) ) {
    $webinar_status = 'redirect';
} else {
    $webinar_status = 'not_redirect';
}
$page_id = get_the_ID();
echo '<input class="wi_webinar_status" type="hidden" id="wi_webinar_status" value="' . esc_attr( $webinar_status ) . '">';
if ( class_exists( 'NextendSocialLogin' ) ) {
    $webinarignition_registration_shortcode = get_option( 'webinarignition_registration_shortcode', '[nextend_social_login]' );
} else {
    $webinarignition_registration_shortcode = get_option( 'webinarignition_registration_shortcode', '' );
}
$wi_render_admin_draft_notice = function () use($webinar_data) {
    if ( !isset( $webinar_data->webinar_status ) || 'draft' !== $webinar_data->webinar_status || !current_user_can( 'manage_options' ) ) {
        return;
    }
    $wi_draft_settings_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_data->id ) );
    ?>
	<div class="wi-webinar-admin-draft-notice" style="display:flex;align-items:center;gap:10px;margin:0 0 16px;padding:10px 12px;border:1px solid #c2410c;border-radius:8px;background:#fff7ed;color:#7c2d12;font-size:14px;line-height:1.4;">
		<a href="<?php 
    echo esc_url( $wi_draft_settings_url );
    ?>" target="_blank" rel="noopener noreferrer" style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50%;background:#7c2d12;color:#fff;text-decoration:none;flex:0 0 28px;" title="<?php 
    echo esc_attr__( 'Webinar settings', 'webinar-ignition' );
    ?>" aria-label="<?php 
    echo esc_attr__( 'Webinar settings', 'webinar-ignition' );
    ?>"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1Z"/></svg></a>
		<div><strong><?php 
    esc_html_e( 'This Webinar Is Unpublished. Publish It To Show', 'webinar-ignition' );
    ?></strong><br><a href="<?php 
    echo esc_url( $wi_draft_settings_url );
    ?>" target="_blank" rel="noopener noreferrer" style="color:#7c2d12;font-weight:700;text-decoration:underline;"><?php 
    esc_html_e( 'Webinar settings', 'webinar-ignition' );
    ?></a></div>
	</div>
	<?php 
};
?>
		<!-- EVENT DATE -->
		<?php 
webinarignition_get_lp_event_dates( $webinar_data, true );
?>
		<!-- EVENT DATE - Finish -->
		<?php 
WebinarignitionManager::webinarignition_set_locale( $webinar_data );
if ( !empty( $webinar_data->webinar_switch ) && 'closed' === $webinar_data->webinar_switch ) {
    ?>
				<p class="registration-closed-message">
					<?php 
    echo ( $webinar_data->lp_optin_closed ? esc_html( $webinar_data->lp_optin_closed ) : esc_html_x( 'Registration is closed right now — contact the host if you need help.', 'user_journey', 'webinar-ignition' ) );
    ?>
				</p>
			<?php 
} elseif ( isset( $webinar_data->webinar_status ) && 'draft' === $webinar_data->webinar_status && !current_user_can( 'edit_posts' ) ) {
    ?>
			
			<p class="wi-webinar-unpublished" data-url-redirect="<?php 
    echo esc_url( get_home_url() );
    ?>"><span style="font-weight:bold;"><?php 
    esc_html_e( 'This Webinar Is Unpublished. Publish It To Show', 'webinar-ignition' );
    ?></span><span class="wi-unpublished-msg-space" aria-hidden="true">&nbsp;</span><span><a target="_blank" href="https://webinarignition.tawk.help/article/this-webinar-is-unpublished-what-to-do-when-your-registration-form-wont-show"><?php 
    esc_html_e( 'Read More...', 'webinar-ignition' );
    ?></a></span></p>
			
			<!-- JS Copied wi-101 to webianrignition-auto-register.js -->
			
			
		<?php 
} else {
    ?>
			
			<?php 
    if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status ) {
        $order_id = WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && WebinarignitionManager::webinarignition_get_paid_webinar_type( $webinar_data ) === 'woocommerce' && WebinarignitionManager::webinarignition_url_has_valid_wc_order_id();
        if ( $order_id ) {
            $paid_check = true;
        }
        ?>
			
					<!-- PAID WEBINAR AREA -->
					<div class="paidWebinarBlock" <?php 
        echo ( 'no' === $paid_check ? "style='display:block;'" : "style='display:none;'" );
        ?>>
						<div>
							<?php 
        webinarignition_display( $webinar_data->paid_headline, "<h5 style='text-align: center;'>" . esc_html_x( 'Reserve your spot', 'user_journey', 'webinar-ignition' ) . ' <br>' . esc_html_x( 'Secure checkout to join live', 'user_journey', 'webinar-ignition' ) . '</h5>' );
        ?>
							<p class="payment-errors" style="color: #EE3B3B; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
							<p class="payment-success" style="color: #659D32; padding: 1em 1em 0 1em; font-size: .9em; text-align:center; display:none;"></p>
						</div>
	
						<?php 
        if ( webinarignition_usingStripePaymentOption( $webinar_data ) ) {
            ?>
							<form action="" method="POST" id="stripepayment">
								<span class="payment­errors"></span>
								<div class="form-row">
									<label>
										<span><?php 
            esc_html_e( 'Card Number', 'webinar-ignition' );
            ?></span>
										<input type="text" size="20" data-stripe="number" name="stripe_number">
									</label>
								</div>
								<div class="form-row">
									<label>
										<span style="display:block;" ><?php 
            esc_html_e( 'Expiration (MM/YY)', 'webinar-ignition' );
            ?></span>
										<div class="expiryDataWrapper" style="display:flex;justify-content: flex-start; align-items: center;gap:10px;width:106%;">
											<input style="width:44.5%; display:inline;margin:0;" type="text" maxlength="2" data­stripe="exp_month" name="stripe_exp_month">
											<div> / </div>
											<input style="width:44.5%; display:inline;margin:0;" type="text" maxlength="2" data­stripe="exp_year" name="stripe_exp_year">
										</div>
									</label>
								</div>
								<div class="form-row">
									<label>
										<span>CVC</span>
										<input type="text" size="4" data­stripe="cvc" name="stripe_cvc">
									</label>
								</div>
								<div class="form-row">
									<label>
										<span><?php 
            esc_html_e( 'Your Email Address', 'webinar-ignition' );
            ?></span>
										<input type="text" size="4" data­stripe="email" name="stripe_receipt_email">
									</label>
								</div>
							</form>
						<?php 
        } elseif ( !webinarignition_usingStripePaymentOption( $webinar_data ) && !webinarignition_usingPaypalPaymentOption( $webinar_data ) && 'woocommerce' !== $webinar_data->paid_button_type && $webinar_data->payment_form ) {
            ?>
							<?php 
            echo esc_html( $webinar_data->payment_form );
            ?>
						<?php 
        }
        ?>
	
						<?php 
        if ( webinarignition_usingStripePaymentOption( $webinar_data ) ) {
            ?>
							<div class="ccCards">
								<img src="<?php 
            echo esc_url( $assets . 'images/powered-by-stripe.png' );
            ?>" style="width: 165px;height: auto;float: left;">
								<div>
									<i class="icon-lock" style="margin-right: 10px;"></i> 
									<?php 
            esc_html_e( 'Secure Credit Card Processing', 'webinar-ignition' );
            ?>
								</div>
							</div>
						<?php 
        }
        ?>
	
						<?php 
        if ( 'custom' !== $webinar_data->paid_button_type ) {
            if ( webinarignition_usingStripePaymentOption( $webinar_data ) ) {
                $wi_paymentUrl = '';
            } elseif ( webinarignition_usingPaypalPaymentOption( $webinar_data ) ) {
                $wi_paymentUrl = $webinar_data->paid_pay_url;
            } elseif ( in_array( $webinar_data->paid_button_type, array('woocommerce', 'other'), true ) ) {
                $wi_paymentUrl = ( isset( $webinar_data->paid_pay_url ) ? $webinar_data->paid_pay_url : '' );
            } else {
                $wi_paymentUrl = '';
            }
            ?>
							<div class="button-container" style=" display: flex; text-align: center; margin-top: 20px;">
								<a href="<?php 
            webinarignition_display( $wi_paymentUrl, '#' );
            ?>" class="large button" id="order_button"
									style="background-color:
									<?php 
            webinarignition_display( $webinar_data->paid_btn_color, '#5DA423' );
            ?>
									; border: 1px solid rgba(0, 0, 0, 0.5) !important;">
									<?php 
            webinarignition_display( ( 'stripe' === $webinar_data->paid_button_type ? $webinar_data->stripe_paid_btn_copy : $webinar_data->paypal_paid_btn_copy ), _x( 'Complete checkout to join', 'user_journey', 'webinar-ignition' ) );
            ?>
								</a>
							</div>
							<?php 
        } else {
            echo do_shortcode( $webinar_data->paid_button_custom );
        }
        //end if
        ?>
					</div>
			
			<?php 
    }
    $wi_render_admin_draft_notice();
    webinarignition_generate_optin_form( $webinar_data, true );
    ?>
	
				<div class="arintegration" style="display:none;">
					<?php 
    include WEBINARIGNITION_PATH . 'inc/lp/ar_form.php';
    ?>
				</div>
			<?php 
}
//end if
// WebinarignitionManager::webinarignition_restore_locale( $webinar_data );