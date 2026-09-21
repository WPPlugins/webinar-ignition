<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

$footer_copy         = get_option( 'webinarignition_footer_text' );
$footer_copy         = str_replace( '{site_title}', get_bloginfo( 'name' ), $footer_copy );
$footer_copy         = str_replace( '{year}', gmdate( 'Y' ), $footer_copy );
$footer_copy         = str_replace( '{site_description}', get_bloginfo( 'description' ), $footer_copy );
$legal_links         = wi_get_legal_footer_links();
$privacy_policy      = $legal_links['privacy_policy'];
$footer_copy         = str_replace( '{privacy_policy}', $privacy_policy, $footer_copy );
$imprint_page_link   = $legal_links['imprint'];
$footer_copy         = str_replace( '{imprint}', $imprint_page_link, $footer_copy );
if ( function_exists( 'wi_force_footer_links_new_tab' ) ) {
	$footer_copy       = wi_force_footer_links_new_tab( is_string( $footer_copy ) ? $footer_copy : '' );
	$privacy_policy    = wi_force_footer_links_new_tab( $privacy_policy );
	$imprint_page_link = wi_force_footer_links_new_tab( $imprint_page_link );
}
?>
<!-- BOTTOM AREA -->
<div class="bottomArea">
	<div class="wiContainer container">

		<div style="display:flex !important;flex-wrap:nowrap;align-items:baseline;justify-content:center;gap:.45em;white-space:nowrap;overflow-x:auto;">

		<div><?php
		echo ! empty( $footer_copy ) ? wp_kses_post( $footer_copy ) : wp_kses_post( $privacy_policy ) . ' | ' . wp_kses_post( $imprint_page_link ) .' | © Copyright ' .  esc_attr( gmdate( 'Y' ) ) .' '. wp_kses_post( get_bloginfo( 'name' ) );
		?></div>

		<?php if ( get_option( 'webinarignition_show_footer_branding' ) ) { ?>
				<div class="wi-footer-branding" style="text-transform:capitalize;"><span aria-hidden="true">&middot;</span> <a href="<?php echo esc_url( get_option( 'webinarignition_affiliate_link' ) ); ?>"  target="_blank" rel="noopener noreferrer"><b><?php echo esc_html( Webinar_Ignition_Helper::webinarignition_translated_branding_copy( get_option( 'webinarignition_branding_copy' ) ) ); ?></b></a></div>
		<?php } ?>

		</div>

	</div>
</div>
