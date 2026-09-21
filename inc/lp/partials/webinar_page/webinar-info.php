<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * @var $webinarId
 * @var $webinar_data
 */

$prefix = 'webinarInfo-';
$uid = wp_unique_id( $prefix );
?>

<div id="<?php echo esc_attr( $uid ); ?>" class="webinarInfo webinarInfo-<?php echo esc_attr( $webinarId ); ?>">
	<div class="webinarTopBar">
		<?php echo wi_fa3_icon( 'exclamation-sign' ); ?>
		<?php webinarignition_display( $webinar_data->webinar_info_block_title, _x( 'About this session', 'user_journey', 'webinar-ignition' ) ); ?>
	</div>

	<div class="webinarInner">
		<div class="webinarTitleBar"><?php echo wi_fa3_icon( 'microphone' ); ?>
			<?php webinarignition_display( $webinar_data->webinar_info_block_host, _x( 'Your host', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarInfoCopy">
			<?php webinarignition_display( $webinar_data->webinar_host, _x( 'Your host name', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarTitleBar webinarTitleBarAdded"><?php echo wi_fa3_icon( 'info' ); ?>
			<?php webinarignition_display( $webinar_data->webinar_info_block_desc, _x( 'What you will take away', 'user_journey', 'webinar-ignition' ) ); ?>
		</div>
		<div class="webinarInfoCopy">
			<?php
			// F2 (Tobias 2026-09-13): the description may carry real paragraphs now. On its own
			// webinarignition_display() prints the raw string, where HTML collapses the blank
			// lines and the block reads as one wall of text. wpautop() turns them into <p>
			// paragraphs. A value with no line break (the single-paragraph default) is passed
			// through unchanged, and legacy block markup is left alone.
			$wi_desc_raw  = isset( $webinar_data->webinar_desc ) ? (string) $webinar_data->webinar_desc : '';
			$wi_desc_html = ( false !== strpos( $wi_desc_raw, "\n" )
				&& false === strpos( $wi_desc_raw, '<p' )
				&& false === strpos( $wi_desc_raw, '<br' ) )
				? wpautop( $wi_desc_raw )
				: $wi_desc_raw;
			webinarignition_display( $wi_desc_html, _x( 'A live session with your host. Practical, interactive, and easy to join from your browser.', 'user_journey', 'webinar-ignition' ) );
			?>
		</div>
		<?php
		// "Dein Angebot in einem Satz" — own line below the description, only when the host
		// actually wrote something.
		$wi_offer_description = isset( $webinar_data->lp_offer_description ) ? (string) $webinar_data->lp_offer_description : '';
		if ( '' !== trim( wp_strip_all_tags( $wi_offer_description ) ) ) {
			?>
			<div class="webinarInfoCopy wi-offer-description">
				<?php echo nl2br( esc_html( $wi_offer_description ) ); ?>
			</div>
			<?php
		}
		?>
	</div>
</div>
