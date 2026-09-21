<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 */
	$_wi_part_locale = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang;
	switch_to_locale( $_wi_part_locale );
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_load_participant_textdomain( $_wi_part_locale );
	}

	$lp_webinar_host_block = isset($webinar_data->lp_webinar_host_block) ? $webinar_data->lp_webinar_host_block : '';
	$prefix                = 'hostInfoBlock-';
	$uid                   = wp_unique_id( $prefix );
	// Same source of truth as the room header: own photo, else a Gravatar that is
	// known to exist, else no photo box at all — never a stock portrait.
	$host_image            = function_exists( 'webinarignition_get_host_image_url' ) ? webinarignition_get_host_image_url( $webinar_data, true ) : '';
	// An empty intro used to print the guidance written FOR THE HOST onto the public page
	// ("Share a short intro about yourself ... Your name"). A visitor reads that as an unfinished
	// site, right where trust has to start. Nothing half-finished goes out: with no intro the block
	// is dropped. Exception: a photo the host uploaded himself stays — he chose it deliberately,
	// and it is a trust signal of its own. The guidance itself stays where it belongs, in tab3.
	$host_info             = isset( $webinar_data->lp_host_info ) ? $webinar_data->lp_host_info : '';
	$has_host_info         = '' !== trim( wp_strip_all_tags( (string) $host_info ) );
	$has_own_photo         = ! empty( $webinar_data->lp_host_image );

	// "Dein Angebot in einem Satz" — a separate block right below the host box. Rendered only
	// when the host actually wrote something; empty stays invisible.
	$offer_description     = isset( $webinar_data->lp_offer_description ) ? (string) $webinar_data->lp_offer_description : '';
	$has_offer_description = '' !== trim( wp_strip_all_tags( $offer_description ) );

if ( 'hide' !== $lp_webinar_host_block && ( $has_host_info || $has_own_photo ) ) {
	?>
	<div class="hostInfoBlock <?php echo esc_attr( $uid ); ?><?php echo '' === $host_image ? ' hostInfoBlock--no-photo' : ''; ?>">
		<?php if ( '' !== $host_image ) { ?>
		<div class="hostInfoPhoto">
			<img src="<?php echo esc_url( $host_image ); ?>" alt="" loading="lazy" decoding="async"/>
		</div>
		<?php } ?>

		<?php if ( $has_host_info ) { ?>
		<div class="hostInfoCopy">
			<?php
			webinarignition_display( $host_info, '' );
			?>
		</div>
		<?php } ?>
	</div>
	<?php
}//end if

if ( $has_offer_description ) {
	?>
	<div class="wi-offer-description">
		<?php echo nl2br( esc_html( $offer_description ) ); ?>
	</div>
	<?php
}//end if

restore_previous_locale();