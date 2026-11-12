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
// #ZENTRIERT (2026-09-30, Grossplan §5): Der äußere Block war `alignfull` mit layout "default".
// Ein voller Block ist ein Kind des zentrierten Page-Templates (post-content) und fällt dort aus
// dessen Spalte heraus: gemessen bei 2560 px Fenster - Karte 2520 px breit, Video 1360 px, Kanten 20/20.
// `alignwide` legt den ganzen Anmelde-Inhalt in den zentrierten Rahmen des Templates (1340 px, genau
// wie template-3): gemessen bei 2560 px Fenster - Karte 1300 px mittig, je 630 px Rand.
// #FORMULARBREITE (Tobias 2026-11-08): Die Formularspalte stand auf 30 %. Auf einer Seite
// ohne Video in derselben Zeile ergab das gemessen (Pruefseite, Vorlage 1, ohne Video-Block):
// 1280 px Fenster Spalte 365 px, Formular 305 px; 1920 px Fenster 413 / 353. Mit 60/40 wie in
// Vorlage 3: 1280 px Fenster 467 / 407, 1920 px Fenster 531 / 471. Steht ein Video in derselben
// Zeile, greift ohnehin die Regel #A097b (44 % !important in webinar-modern.css), dort aendert
// sich nichts. Die Beschreibung behaelt die Mehrheit.
?>
<!-- wp:group {"align":"wide","style":{"border":{"radius":"0px","width":"0px","style":"none"},"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}}},"layout":{"type":"default"}} -->
<div class="wp-block-group alignwide" style="border-style:none;border-width:0px;border-radius:0px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:columns {"className":"wi-register-page-wrapper","style":{"spacing":{"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30","top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"},"blockGap":{"top":"0","left":"var:preset|spacing|30"}},"border":{"color":"#f2f2f2","width":"1px","radius":"15px"}},"backgroundColor":"wi-surface"} -->
<div class="wp-block-columns wi-register-page-wrapper has-border-color has-wi-surface-background-color has-background" style="border-color:#f2f2f2;border-width:1px;border-radius:15px;padding-top:var(--wp--preset--spacing--30);padding-right:var(--wp--preset--spacing--30);padding-bottom:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:column {"width":"60%"} -->
<div class="wp-block-column" style="flex-basis:60%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="" border="false"]
<!-- /wp:shortcode -->

<!-- wp:columns {"className":"wi_reg_desc_wrap wi_no_stack_columns","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|20","left":"var:preset|spacing|20"},"padding":{"right":"var:preset|spacing|20","left":"var:preset|spacing|20"}}}} -->
<div class="wp-block-columns wi_reg_desc_wrap wi_no_stack_columns" style="padding-right:var(--wp--preset--spacing--20);padding-left:var(--wp--preset--spacing--20)"><!-- wp:column {"verticalAlignment":"top","width":"7%","layout":{"type":"default"}} -->
<div class="wp-block-column is-vertically-aligned-top" style="flex-basis:7%"><?php if ( $wi_tpl_host_img ) : ?><!-- wp:image {"id":30,"sizeSlug":"full","linkDestination":"none","className":"wi_reg_optin_profile_img","style":{"border":{"radius":"50px"}}} -->
<figure class="wp-block-image size-full has-custom-border wi_reg_optin_profile_img"><img src="<?php echo esc_url( $wi_tpl_host_img ); ?>" alt="" class="wp-image-30" style="border-radius:50px"/></figure>
<!-- /wp:image --><?php endif; ?></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"93%","style":{"spacing":{"padding":{"bottom":"var:preset|spacing|40","top":"0"}}}} -->
<div class="wp-block-column is-vertically-aligned-center" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--40);flex-basis:93%"><!-- wp:heading {"level":2} -->
<h2 class="wp-block-heading"><?php echo esc_html_x( 'Join us for a live, interactive session', 'user_journey', 'webinar-ignition' ); ?></h2>
<!-- /wp:heading -->

<!-- wp:paragraph {"fontSize":"medium"} -->
<p class="has-medium-font-size"><?php echo esc_html_x( 'Live and interactive. Register below for your personal link and a reminder before we start.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:column -->

<!-- wp:column {"verticalAlignment":"center","width":"40%","className":"wi_col_reg_optin_section","style":{"spacing":{"padding":{"right":"var:preset|spacing|40","left":"var:preset|spacing|40"}}}} -->
<div class="wp-block-column is-vertically-aligned-center wi_col_reg_optin_section" style="padding-right:var(--wp--preset--spacing--40);padding-left:var(--wp--preset--spacing--40);flex-basis:40%"><!-- wp:shortcode -->
[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" background_color="transparent" contrast_color="inherit" readonly="false"]
<!-- /wp:shortcode -->

<!-- wp:paragraph {"align":"center","className":"wi-reg-privacy-note","fontSize":"small"} -->
<p class="has-text-align-center wi-reg-privacy-note has-small-font-size"><?php echo esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' ); ?></p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:paragraph -->
<p></p>
<!-- /wp:paragraph -->