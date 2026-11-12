<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// #A-tpl-host-img: never bake a stranger's stock photo into a fresh registration page.
// Use the host's own photo, then Gravatar, then nothing — same fallback as the live room header.
// Verified only: this markup is saved once, so an unverified Gravatar would leave a broken
// image in the page forever. 400px fills the host column edge to edge (measured ~374px at a
// 1440 viewport, capped by max-width:100%) and stays under 170 KB — 600px would be 330 KB.
$wi_tpl_host_img = ( isset( $webinar_data ) && function_exists( 'webinarignition_get_host_image_url' ) )
	? webinarignition_get_host_image_url( $webinar_data, true, 400 )
	: '';
// #J9 (Tobias A): the old placeholder line ("Share a short bio: who you are…") was a build
// instruction that became real page content for every visitor. It is gone; the paragraph now
// renders the host's OWN intro (lp_host_info) when one exists, and nothing otherwise.
$wi_tpl_host_info = ( isset( $webinar_data ) && ! empty( $webinar_data->lp_host_info ) )
	? (string) $webinar_data->lp_host_info
	: '';
?>
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><!-- wp:columns {"align":"wide"} -->
<div class="wp-block-columns alignwide"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"center","className":"wi-font-bold wi-reg-hero-title","fontSize":"x-large"} -->
<p class="has-text-align-center wi-font-bold wi-reg-hero-title has-x-large-font-size" id="jump"><strong><?php echo esc_html_x( 'What you will take away from this live session', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center"><?php echo esc_html_x( 'Register once. We send your personal link and a reminder so you can join relaxed.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><!-- wp:columns {"align":"wide","style":{"border":{"radius":"15px"},"spacing":{"padding":{"top":"0","bottom":"0","left":"var:preset|spacing|60","right":"var:preset|spacing|60"},"blockGap":{"left":"var:preset|spacing|60"}}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:0;padding-right:var(--wp--preset--spacing--60);padding-bottom:0;padding-left:var(--wp--preset--spacing--60)"><!-- wp:column {"verticalAlignment":"top","width":"60%","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"0","right":"0"}}}} -->
<div class="wp-block-column is-vertically-aligned-top" style="padding-top:var(--wp--preset--spacing--50);padding-right:0;padding-bottom:var(--wp--preset--spacing--50);padding-left:0;flex-basis:60%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="" border="false"]
<!-- /wp:shortcode --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"40%","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"0","right":"0"}}}} -->
<div class="wp-block-column is-vertically-aligned-center signup" style="padding-top:var(--wp--preset--spacing--50);padding-right:0;padding-bottom:var(--wp--preset--spacing--50);padding-left:0;flex-basis:40%" id="signup"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" background_color="transparent" contrast_color="inherit" readonly="false"]
<!-- /wp:shortcode -->

<!-- wp:paragraph {"align":"center","className":"wi-reg-privacy-note","fontSize":"small"} -->
<p class="has-text-align-center wi-reg-privacy-note has-small-font-size"><?php echo esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70)"><!-- wp:columns {"align":"full","style":{"spacing":{"blockGap":{"left":"var:preset|spacing|30"},"padding":{"right":"0","left":"0"}}}} -->
<div class="wp-block-columns alignfull" style="padding-right:0;padding-left:0"><!-- wp:column {"width":"66.66%","className":"wi-sm-pb-50","style":{"spacing":{"padding":{"right":"var:preset|spacing|60","left":"var:preset|spacing|60","top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}},"border":{"width":"0px","style":"none","radius":"20px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-style:none;border-width:0px;border-radius:20px;padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60);flex-basis:66.66%"><!-- wp:image {"id":263,"sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/temp3-fisrt.png' ); ?>" alt="" class="wp-image-263"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"level":1,"className":"wi-font-bold wi-sm-font-20","style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}},"textColor":"wi-heading"} -->
<h1 class="wp-block-heading wi-font-bold wi-sm-font-20 has-wi-heading-color has-text-color has-link-color"><?php echo esc_html_x( 'About this session', 'user_journey', 'webinar-ignition' ); ?></h1>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'A live session with your host. Practical, interactive, and designed so you know exactly when and how to join. Register below and we will send your personal link plus a friendly reminder before we start.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}},"textColor":"contrast","fontSize":"medium"} -->
<p class="has-contrast-color has-text-color has-link-color has-medium-font-size"><strong><?php echo esc_html_x( 'What you will take away', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><?php echo esc_html_x( 'Clear steps to join on the day (browser, no extra app)', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><?php echo esc_html_x( 'The main ideas from this session, explained in plain language', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><?php echo esc_html_x( 'Space for your questions during the live session', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.33%","className":"wi-sm-pb-50","style":{"spacing":{"padding":{"right":"var:preset|spacing|40","left":"var:preset|spacing|40","bottom":"var:preset|spacing|30","top":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--40);flex-basis:33.33%"><?php if ( $wi_tpl_host_img ) : ?><!-- wp:image {"sizeSlug":"large","linkDestination":"none","style":{"spacing":{"margin":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}}} -->
<figure class="wp-block-image size-large has-custom-border" style="margin-top:var(--wp--preset--spacing--30);margin-bottom:var(--wp--preset--spacing--30)"><img src="<?php echo esc_url( $wi_tpl_host_img ); ?>" alt="" style="border-radius:15px"/></figure>
<!-- /wp:image --><?php endif; ?>

<!-- wp:paragraph {"style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}},"textColor":"contrast","fontSize":"large"} -->
<p class="has-contrast-color has-text-color has-link-color has-large-font-size"><?php echo esc_html_x( 'Your host', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"></div>
<!-- /wp:group -->

<!-- wp:paragraph {"className":"wi-font-bold","fontSize":"x-large"} -->
<p class="wi-font-bold has-x-large-font-size"><strong><?php echo esc_html_x( 'Your host name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"spacing":{"margin":{"top":"0","bottom":"0","left":"0","right":"0"}}},"fontSize":"small"} -->
<p class="has-small-font-size" style="margin-top:0;margin-right:0;margin-bottom:0;margin-left:0"><?php echo esc_html_x( 'Add your title here', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'This session includes', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><?php echo esc_html_x( 'Live session with your host', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><?php echo esc_html_x( 'Reminder before we go live', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><?php echo esc_html_x( 'Join from computer, tablet, or phone', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><?php echo esc_html_x( 'Replay access when your host enables it', 'user_journey', 'webinar-ignition' ); ?></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
 <!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"0","bottom":"0"},"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"},"blockGap":"0"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70);padding-top:0;padding-bottom:0"><!-- wp:columns {"align":"wide","style":{"spacing":{"padding":{"right":"var:preset|spacing|60","left":"var:preset|spacing|60","top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60)"><!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:image {"id":207,"sizeSlug":"large","linkDestination":"none","style":{"border":{"radius":"18px"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<figure class="wp-block-image size-large has-custom-border" style="margin-top:0;margin-bottom:0"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/temp3-third.webp' ); ?>" alt="" class="wp-image-207" style="border-radius:18px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:paragraph {"className":"wi-font-bold","style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}},"textColor":"contrast","fontSize":"xx-large"} -->
<p class="wi-font-bold has-contrast-color has-text-color has-link-color has-xx-large-font-size"><?php echo esc_html_x( 'Your host name', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<?php if ( ! empty( $wi_tpl_host_info ) ) : ?><!-- wp:paragraph -->
<p><?php echo esc_html( $wi_tpl_host_info ); ?></p>
<!-- /wp:paragraph --><?php endif; ?>

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:paragraph {"className":"is-style-default","fontSize":"xx-large"} -->
<p class="is-style-default has-xx-large-font-size"><strong><?php echo esc_html_x( 'Live', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Interactive session with your host', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"spacing":{"margin":{"top":"0","bottom":"0","left":"0","right":"0"}}}} -->
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:paragraph {"className":"is-style-default","fontSize":"xx-large"} -->
<p class="is-style-default has-xx-large-font-size"><strong><?php echo esc_html_x( 'Simple', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Join from your browser, no app install', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--40);margin-bottom:var(--wp--preset--spacing--40)"><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#signup"><?php echo esc_html_x('Reserve my spot', 'user_journey', 'webinar-ignition'); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"0","bottom":"0"},"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"},"blockGap":"0"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70);padding-top:0;padding-bottom:0"><!-- wp:columns {"align":"wide","style":{"spacing":{"padding":{"right":"var:preset|spacing|60","left":"var:preset|spacing|60","top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60)"><!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:paragraph {"className":"wi-font-bold","style":{"elements":{"link":{"color":{"text":"var:preset|color|contrast"}}}},"textColor":"contrast","fontSize":"xx-large"} -->
<p class="wi-font-bold has-contrast-color has-text-color has-link-color has-xx-large-font-size"><?php echo esc_html_x( 'Your host name', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<?php if ( ! empty( $wi_tpl_host_info ) ) : ?><!-- wp:paragraph -->
<p><?php echo esc_html( $wi_tpl_host_info ); ?></p>
<!-- /wp:paragraph --><?php endif; ?>

<!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:paragraph {"className":"is-style-default","fontSize":"xx-large"} -->
<p class="is-style-default has-xx-large-font-size"><strong><?php echo esc_html_x( 'Live', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Interactive session with your host', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"style":{"spacing":{"margin":{"top":"0","bottom":"0","left":"0","right":"0"}}}} -->
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:paragraph {"className":"is-style-default","fontSize":"xx-large"} -->
<p class="is-style-default has-xx-large-font-size"><strong><?php echo esc_html_x( 'Simple', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Join from your browser, no app install', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--40);margin-bottom:var(--wp--preset--spacing--40)"><!-- wp:buttons -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#signup"><?php echo esc_html_x('Reserve my spot', 'user_journey', 'webinar-ignition'); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"50%"} -->
<div class="wp-block-column" style="flex-basis:50%"><!-- wp:image {"id":207,"sizeSlug":"large","linkDestination":"none","style":{"border":{"radius":"18px"},"spacing":{"margin":{"top":"0","bottom":"0"}}}} -->
<figure class="wp-block-image size-large has-custom-border" style="margin-top:0;margin-bottom:0"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/temp3-third.webp' ); ?>" alt="" class="wp-image-207" style="border-radius:18px"/></figure>
<!-- /wp:image --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"full","style":{"spacing":{"padding":{"top":"0","bottom":"0"},"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"},"blockGap":"0"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70);padding-top:0;padding-bottom:0"><!-- wp:paragraph {"align":"center","className":"wi-font-bold","style":{"spacing":{"margin":{"right":"0","left":"0","top":"0","bottom":"0"}}},"fontSize":"xx-large"} -->
<p class="has-text-align-center wi-font-bold has-xx-large-font-size" style="margin-top:0;margin-right:0;margin-bottom:0;margin-left:0"><strong><?php echo esc_html_x( 'What to expect when you register', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center","style":{"spacing":{"margin":{"top":"var:preset|spacing|20","bottom":"var:preset|spacing|60"}}},"fontSize":"small"} -->
<p class="has-text-align-center has-small-font-size" style="margin-top:var(--wp--preset--spacing--20);margin-bottom:var(--wp--preset--spacing--60)"><strong><?php echo esc_html_x( 'A quick, friendly sign-up. Then your personal link and reminders so you can join relaxed.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:columns {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|50"},"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|60","right":"var:preset|spacing|60"}},"border":{"radius":{"topLeft":"15px","topRight":"15px"}}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide has-wi-surface-background-color has-background" style="border-top-left-radius:15px;border-top-right-radius:15px;margin-top:var(--wp--preset--spacing--50);padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--60)"><!-- wp:column {"width":"33.34%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.34%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com -->
  <path 
    fill="currentColor"
    d="M512 32c0 113.6-84.6 207.5-194.2 222c-7.1-53.4-30.6-101.6-65.3-139.3C290.8 46.3 364 0 448 0l32 0c17.7 0 32 14.3 32 32zM0 96C0 78.3 14.3 64 32 64l32 0c123.7 0 224 100.3 224 224l0 32 0 160c0 17.7-14.3 32-32 32s-32-14.3-32-32l0-160C100.3 320 0 219.7 0 96z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Your personal join link by email', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.34%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.34%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M128 32C92.7 32 64 60.7 64 96l0 256 64 0 0-256 384 0 0 256 64 0 0-256c0-35.3-28.7-64-64-64L128 32zM19.2 384C8.6 384 0 392.6 0 403.2C0 445.6 34.4 480 76.8 480l486.4 0c42.4 0 76.8-34.4 76.8-76.8c0-10.6-8.6-19.2-19.2-19.2L19.2 384z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'A reminder before we go live', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.33%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.33%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M96 128a128 128 0 1 1 256 0A128 128 0 1 1 96 128zM0 482.3C0 383.8 79.8 304 178.3 304l91.4 0C368.2 304 448 383.8 448 482.3c0 16.4-13.3 29.7-29.7 29.7L29.7 512C13.3 512 0 498.7 0 482.3zM504 312l0-64-64 0c-13.3 0-24-10.7-24-24s10.7-24 24-24l64 0 0-64c0-13.3 10.7-24 24-24s24 10.7 24 24l0 64 64 0c13.3 0 24 10.7 24 24s-10.7 24-24 24l-64 0 0 64c0 13.3-10.7 24-24 24s-24-10.7-24-24z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Add the session to your calendar in one click', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|50"},"padding":{"top":"var:preset|spacing|40","bottom":"var:preset|spacing|40","left":"var:preset|spacing|60","right":"var:preset|spacing|60"}},"border":{"radius":{"bottomLeft":"15px","bottomRight":"15px"}}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide has-wi-surface-background-color has-background" style="border-bottom-left-radius:15px;border-bottom-right-radius:15px;margin-bottom:var(--wp--preset--spacing--50);padding-top:var(--wp--preset--spacing--40);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--60)"><!-- wp:column {"width":"33.34%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.34%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M48 64C21.5 64 0 85.5 0 112c0 15.1 7.1 29.3 19.2 38.4L236.8 313.6c11.4 8.5 27 8.5 38.4 0L492.8 150.4c12.1-9.1 19.2-23.3 19.2-38.4c0-26.5-21.5-48-48-48L48 64zM0 176L0 384c0 35.3 28.7 64 64 64l384 0c35.3 0 64-28.7 64-64l0-208L294.4 339.2c-22.8 17.1-54 17.1-76.8 0L0 176z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Optional SMS reminder if your host enables it', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.34%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.34%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 384 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M0 32l34.9 395.8L191.5 480l157.6-52.2L384 32H0zm308.2 127.9H124.4l4.1 49.4h175.6l-13.6 148.4-97.9 27v.3h-1.1l-98.7-27.3-6-75.8h47.7L138 320l53.5 14.5 53.7-14.5 6-62.2H84.3L71.5 112.2h241.1l-4.4 47.7z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Join from any device in your browser', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33.33%","className":"wi-sm-pb-50"} -->
<div class="wp-block-column wi-sm-pb-50" style="flex-basis:33.33%"><!-- wp:columns {"isStackedOnMobile":false,"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns is-not-stacked-on-mobile"><!-- wp:column {"width":"20%","className":"wi-max-w-50px","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted"} -->
<div class="wp-block-column wi-max-w-50px has-wi-ink-muted-color has-text-color has-link-color" style="flex-basis:20%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M164.9 24.6c-7.7-18.6-28-28.5-47.4-23.2l-88 24C12.1 30.2 0 46 0 64C0 311.4 200.6 512 448 512c18 0 33.8-12.1 38.6-29.5l24-88c5.3-19.4-4.6-39.7-23.2-47.4l-96-40c-16.3-6.8-35.2-2.1-46.3 11.6L304.7 368C234.3 334.7 177.3 277.7 144 207.3L193.3 167c13.7-11.2 18.4-30 11.6-46.3l-40-96z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p><?php echo esc_html_x( 'Name and email. Only what we need to send your link', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70)"><!-- wp:paragraph {"align":"center","className":"wi-font-bold","fontSize":"x-large"} -->
<p class="has-text-align-center wi-font-bold has-x-large-font-size"><strong><?php echo esc_html_x( 'What past attendees say', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted","fontSize":"small"} -->
<p class="has-text-align-center has-wi-ink-muted-color has-text-color has-link-color has-small-font-size"><strong><?php echo esc_html_x( 'Replace these examples with real quotes from your audience.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|30","left":"var:preset|spacing|30"}}}} -->
<div class="wp-block-columns alignwide"><!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":255,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-255" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":256,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-256" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":257,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-257" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|30","left":"var:preset|spacing|30"}}}} -->
<div class="wp-block-columns alignwide"><!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":258,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-258" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":259,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-259" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"className":"wi-shadow wi-sm-pb-50","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|40","right":"var:preset|spacing|40"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-column wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--40)"><!-- wp:image {"id":260,"width":"60px","sizeSlug":"full","linkDestination":"none"} -->
<figure class="wp-block-image size-full is-resized"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'templates/template_assets/star-1.png' ); ?>" alt="" class="wp-image-260" style="width:60px"/></figure>
<!-- /wp:image -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Clear, practical, and easy to follow. I knew exactly when to join and had my link ready.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"large"} -->
<p class="has-large-font-size"><strong><?php echo esc_html_x( 'Participant name', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide" style="margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70)"><!-- wp:paragraph {"align":"center","className":"wi-font-bold","fontSize":"xx-large"} -->
<p class="has-text-align-center wi-font-bold has-xx-large-font-size"><?php echo esc_html__('Frequently Asked Questions', 'webinar-ignition'); ?></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center","className":"wi-font-bold","style":{"elements":{"link":{"color":{"text":"var:preset|color|wi-ink-muted"}}}},"textColor":"wi-ink-muted","fontSize":"small"} -->
<p class="has-text-align-center wi-font-bold has-wi-ink-muted-color has-text-color has-link-color has-small-font-size"><strong><?php echo esc_html_x( 'Short answers about joining this live session.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:columns {"align":"wide","className":"wi-shadow  wi-sm-pb-50","style":{"spacing":{"blockGap":{"top":"0","left":"0"},"padding":{"right":"var:preset|spacing|50","left":"var:preset|spacing|50","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--50)"><!-- wp:column {"style":{"spacing":{"blockGap":"0"}}} -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"left","className":"wi-font-bold","fontSize":"large"} -->
<p class="has-text-align-left wi-font-bold has-large-font-size"><strong><?php echo esc_html_x( 'How do I join the live session?', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html_x( 'After you register, we email your personal link. Open it in a recent browser on computer, tablet, or phone when the session starts.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","className":"wi-shadow   wi-sm-pb-50","style":{"spacing":{"blockGap":{"top":"0","left":"0"},"padding":{"right":"var:preset|spacing|50","left":"var:preset|spacing|50","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--50)"><!-- wp:column {"style":{"spacing":{"blockGap":"0"}}} -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"left","className":"wi-font-bold","fontSize":"large"} -->
<p class="has-text-align-left wi-font-bold has-large-font-size"><strong><?php echo esc_html_x( 'Will I get a reminder?', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html_x( 'Yes. We send a friendly email (and SMS if your host enables it) before we go live so you can join on time.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","className":"wi-shadow   wi-sm-pb-50","style":{"spacing":{"blockGap":{"top":"0","left":"0"},"padding":{"right":"var:preset|spacing|50","left":"var:preset|spacing|50","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--50)"><!-- wp:column {"style":{"spacing":{"blockGap":"0"}}} -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"left","className":"wi-font-bold","fontSize":"large"} -->
<p class="has-text-align-left wi-font-bold has-large-font-size"><strong><?php echo esc_html_x( 'Can I watch on my phone?', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html_x( 'Yes. Desktop or tablet gives you the best experience. Phone works in a pinch if you have a stable connection and headphones.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","className":"wi-shadow   wi-sm-pb-50","style":{"spacing":{"blockGap":{"top":"0","left":"0"},"padding":{"right":"var:preset|spacing|50","left":"var:preset|spacing|50","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--50)"><!-- wp:column {"style":{"spacing":{"blockGap":"0"}}} -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"left","className":"wi-font-bold","fontSize":"large"} -->
<p class="has-text-align-left wi-font-bold has-large-font-size"><strong><?php echo esc_html_x( 'Is there a replay?', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html_x( 'If your host offers a replay, we will email you when it is ready. Check your confirmation message for details.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:columns {"align":"wide","className":"wi-shadow   wi-sm-pb-50","style":{"spacing":{"blockGap":{"top":"0","left":"0"},"padding":{"right":"var:preset|spacing|50","left":"var:preset|spacing|50","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"border":{"radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns alignwide wi-shadow wi-sm-pb-50 has-wi-surface-background-color has-background" style="border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--50)"><!-- wp:column {"style":{"spacing":{"blockGap":"0"}}} -->
<div class="wp-block-column"><!-- wp:paragraph {"align":"left","className":"wi-font-bold","fontSize":"large"} -->
<p class="has-text-align-left wi-font-bold has-large-font-size"><strong><?php echo esc_html_x( 'How do I join the live session?', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><strong><?php echo esc_html_x( 'After you register, we email your personal link. Open it in a recent browser on computer, tablet, or phone when the session starts.', 'user_journey', 'webinar-ignition' ); ?></strong></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"wi-sm-pb-50 is-style-section-5","style":{"spacing":{"margin":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"},"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60","left":"var:preset|spacing|50","right":"var:preset|spacing|50"}},"border":{"radius":"20px"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide wi-sm-pb-50 is-style-section-5" style="border-radius:20px;margin-top:var(--wp--preset--spacing--70);margin-bottom:var(--wp--preset--spacing--70);padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--50)"><!-- wp:columns {"verticalAlignment":"center","className":"wi-m-auto wi-max-w-50px"} -->
<div class="wp-block-columns are-vertically-aligned-center wi-m-auto wi-max-w-50px"><!-- wp:column {"verticalAlignment":"center","width":"10%","className":"wi-m-auto"} -->
<div class="wp-block-column is-vertically-aligned-center wi-m-auto" style="flex-basis:10%"><!-- wp:html -->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512">
  <!--!Font Awesome Free 6.7.2 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.-->
  <path fill="currentColor" d="M164.9 24.6c-7.7-18.6-28-28.5-47.4-23.2l-88 24C12.1 30.2 0 46 0 64C0 311.4 200.6 512 448 512c18 0 33.8-12.1 38.6-29.5l24-88c5.3-19.4-4.6-39.7-23.2-47.4l-96-40c-16.3-6.8-35.2-2.1-46.3 11.6L304.7 368C234.3 334.7 177.3 277.7 144 207.3L193.3 167c13.7-11.2 18.4-30 11.6-46.3l-40-96z"/>
</svg>
<!-- /wp:html --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:paragraph {"align":"center","className":"wi-font-bold","fontSize":"x-large"} -->
<p class="has-text-align-center wi-font-bold has-x-large-font-size"><?php echo esc_html_x( 'Ready to join?', 'user_journey', 'webinar-ignition' ); ?> <a href="#jump"><?php echo esc_html_x( 'Reserve my spot', 'user_journey', 'webinar-ignition' ); ?></a></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center"><?php echo esc_html_x( 'Your spot is free until capacity is reached. Register below and we will send your personal link.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#signup"><?php echo esc_html_x( 'Reserve my spot', 'user_journey', 'webinar-ignition' ); ?></a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->