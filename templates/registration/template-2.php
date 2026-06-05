<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"align":"full","style":{"border":{"radius":"0px","width":"0px","style":"none"},"dimensions":{"minHeight":"100vh"},"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignfull" style="border-style:none;border-width:0px;border-radius:0px;min-height:100vh;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:paragraph {"align":"center","className":"is-style-text-display","style":{"typography":{"fontSize":"3.5rem"}}} -->
<p class="has-text-align-center is-style-text-display" style="font-size:3.5rem"><strong><?php echo esc_html__('Marketing & Sales with Webinars:', 'webinar-ignition'); ?><br><?php echo esc_html__('Simple & effective with AI &; Psychology', 'webinar-ignition'); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"textAlign":"center","level":3} -->
<h3 class="wp-block-heading has-text-align-center"><?php echo esc_html__('Your shortcut to a profitable marketing and sales system.', 'webinar-ignition'); ?><br><?php echo esc_html__('Without stress. Without guesswork. Without cheap sales tactics.', 'webinar-ignition'); ?></h3>
<!-- /wp:heading -->

<!-- wp:columns {"className":"wi-register-page-wrapper","style":{"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"},"blockGap":{"top":"0","left":"var:preset|spacing|30"}},"border":{"color":"#f2f2f2","width":"1px","radius":"15px"}},"backgroundColor":"accent-2"} -->
<div class="wp-block-columns wi-register-page-wrapper has-border-color has-accent-2-background-color has-background" style="border-color:#f2f2f2;border-width:1px;border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:column {"verticalAlignment":"center","width":"30%","className":"wi_col_reg_optin_section","style":{"spacing":{"padding":{"right":"var:preset|spacing|40","left":"var:preset|spacing|40"}}}} -->
<div class="wp-block-column is-vertically-aligned-center wi_col_reg_optin_section" style="padding-right:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40);flex-basis:30%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" background_color="transparent" readonly="false"]
<!-- /wp:shortcode --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"70%"} -->
<div class="wp-block-column" style="flex-basis:70%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="https://videos.files.wordpress.com/QeeElWu3/woocommerce-sales-midwebinar-live-in-the-webinar-conversion-masterclass-optimized.mp4" border="false"]
<!-- /wp:shortcode -->

<!-- wp:columns {"className":"wi_reg_desc_wrap wi_no_stack_columns","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"},"padding":{"right":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns wi_reg_desc_wrap wi_no_stack_columns" style="padding-right:var(--wp--preset--spacing--20);padding-left:var(--wp--preset--spacing--20)"></div>
<!-- /wp:columns --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"className":"wi_reg_desc_wrap wi_no_stack_columns wi-register-page-wrapper","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|20"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"accent-2"} -->
<div class="wp-block-columns wi_reg_desc_wrap wi_no_stack_columns wi-register-page-wrapper has-accent-2-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:column {"verticalAlignment":"top","width":"7%","layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:7%"><!-- wp:image {"id":109,"sizeSlug":"full","linkDestination":"none","className":"wi_reg_optin_profile_img","style":{"border":{"radius":"50px"}}} -->
<figure class="wp-block-image size-full has-custom-border wi_reg_optin_profile_img"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/user.jpg' ); ?>" alt="" class="wp-image-109" style="border-radius:50px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"93%","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|40","top":"0"}}}} -->
<div class="wp-block-column is-vertically-aligned-center" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--40);flex-basis:93%"><!-- wp:heading {"className":"is-style-default","style":{"spacing":{"padding":{"top":"0px","bottom":"0px","left":"0px","right":"0px"}}},"backgroundColor":"accent-2","fontSize":"large"} -->
<h2 class="wp-block-heading is-style-default has-accent-2-background-color has-background has-large-font-size" style="padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><?php echo esc_html__('John Doe', 'webinar-ignition'); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html__('Lorem ipsum dolor sit amet', 'webinar-ignition'); ?></strong>, <?php echo esc_html__('consectetur adipiscing elit', 'webinar-ignition'); ?>. <?php echo esc_html__('Sed do eiusmod tempor incididunt ut labore et dolore magna aliqua', 'webinar-ignition'); ?>. <?php echo esc_html__('Ut enim ad minim veniam', 'webinar-ignition'); ?>, <?php echo esc_html__('quis nostrud exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat', 'webinar-ignition'); ?>. <strong><?php echo esc_html__('Duis aute irure dolor', 'webinar-ignition'); ?></strong> <?php echo esc_html__('in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur', 'webinar-ignition'); ?>. </p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:paragraph -->
<p></p>
<!-- /wp:paragraph -->