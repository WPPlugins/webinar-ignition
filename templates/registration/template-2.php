<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// #A-tpl-host-img: never bake a stranger's stock photo into a fresh registration page.
// Use the host's own photo, then Gravatar, then nothing — same fallback as the live room header.
// Verified only: this markup is saved once, so an unverified Gravatar would leave a broken
// image in the page forever.
$wi_tpl_host_img = ( isset( $webinar_data ) && function_exists( 'webinarignition_get_host_image_url' ) )
	? webinarignition_get_host_image_url( $webinar_data, true )
	: '';
// #J9 (Tobias A): the old placeholder line ("Share a short intro about yourself…") was a build
// instruction that became real page content for every visitor. It is gone; the paragraph now
// renders the host's OWN intro (lp_host_info) when one exists, and nothing otherwise.
$wi_tpl_host_info = ( isset( $webinar_data ) && ! empty( $webinar_data->lp_host_info ) )
	? (string) $webinar_data->lp_host_info
	: '';
// #ZENTRIERT (2026-09-30, Grossplan §5): derselbe Grund wie in template-1.php — der äußere Block war
// `alignfull` mit layout "default" und fiel damit aus dem zentrierten Rahmen des Page-Templates
// heraus (gemessen bei 2560 px Fenster: Karte 2520 px, Video 1360 px, Kanten 20/20). `alignwide`
// legt den Inhalt in den zentrierten 1340-px-Rahmen (gemessen: Karte 1300 px, je 630 px Rand).
?>
<!-- wp:group {"align":"wide","style":{"border":{"radius":"0px","width":"0px","style":"none"},"dimensions":{"minHeight":"100vh"},"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="border-style:none;border-width:0px;border-radius:0px;min-height:100vh;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:paragraph {"align":"center","className":"is-style-text-display","style":{"typography":{"fontSize":"3.5rem"}}} -->
<p class="has-text-align-center is-style-text-display" style="font-size:3.5rem"><strong><?php echo esc_html_x( 'Your live session starts here', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:heading {"textAlign":"center","level":3} -->
<h3 class="wp-block-heading has-text-align-center"><?php echo esc_html_x( 'Register once: we send your link and a reminder so you can show up relaxed.', 'user_journey', 'webinar-ignition' ); ?></h3>
<!-- /wp:heading -->

<!-- wp:columns {"className":"wi-register-page-wrapper","style":{"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"},"blockGap":{"top":"0","left":"var:preset|spacing|30"}},"border":{"color":"#f2f2f2","width":"1px","radius":"15px"}},"backgroundColor":"wi-surface-alt"} -->
<div class="wp-block-columns wi-register-page-wrapper has-border-color has-wi-surface-alt-background-color has-background" style="border-color:#f2f2f2;border-width:1px;border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:column {"verticalAlignment":"center","width":"40%","className":"wi_col_reg_optin_section","style":{"spacing":{"padding":{"right":"var:preset|spacing|40","left":"var:preset|spacing|40"}}}} -->
<div class="wp-block-column is-vertically-aligned-center wi_col_reg_optin_section" style="padding-right:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40);flex-basis:40%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" background_color="transparent" contrast_color="inherit" readonly="false"]
<!-- /wp:shortcode -->

<!-- wp:paragraph {"align":"center","className":"wi-reg-privacy-note","fontSize":"small"} -->
<p class="has-text-align-center wi-reg-privacy-note has-small-font-size"><?php echo esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"60%"} -->
<div class="wp-block-column" style="flex-basis:60%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="" border="false"]
<!-- /wp:shortcode -->

<!-- wp:columns {"className":"wi_reg_desc_wrap wi_no_stack_columns","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"},"padding":{"right":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns wi_reg_desc_wrap wi_no_stack_columns" style="padding-right:var(--wp--preset--spacing--20);padding-left:var(--wp--preset--spacing--20)"></div>
<!-- /wp:columns --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"className":"wi_reg_desc_wrap wi_no_stack_columns wi-register-page-wrapper","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|20"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface-alt"} -->
<div class="wp-block-columns wi_reg_desc_wrap wi_no_stack_columns wi-register-page-wrapper has-wi-surface-alt-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:column {"verticalAlignment":"top","width":"7%","layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:7%"><?php if ( $wi_tpl_host_img ) : ?><!-- wp:image {"id":109,"sizeSlug":"full","linkDestination":"none","className":"wi_reg_optin_profile_img","style":{"border":{"radius":"50px"}}} -->
<figure class="wp-block-image size-full has-custom-border wi_reg_optin_profile_img"><img src="<?php echo esc_url( $wi_tpl_host_img ); ?>" alt="" class="wp-image-109" style="border-radius:50px"/></figure>
<!-- /wp:image --><?php endif; ?></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"93%","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|40","top":"0"}}}} -->
<div class="wp-block-column is-vertically-aligned-center" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--40);flex-basis:93%"><!-- wp:heading {"className":"is-style-default","style":{"spacing":{"padding":{"top":"0px","bottom":"0px","left":"0px","right":"0px"}}},"backgroundColor":"wi-surface-alt","fontSize":"large"} -->
<h2 class="wp-block-heading is-style-default has-wi-surface-alt-background-color has-background has-large-font-size" style="padding-top:0px;padding-right:0px;padding-bottom:0px;padding-left:0px"><?php echo esc_html_x( 'Your host', 'user_journey', 'webinar-ignition' ); ?></h2>
<!-- /wp:heading -->
<?php if ( ! empty( $wi_tpl_host_info ) ) : ?><!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html( $wi_tpl_host_info ); ?></p>
<!-- /wp:paragraph --><?php endif; ?></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:paragraph -->
<p></p>
<!-- /wp:paragraph -->