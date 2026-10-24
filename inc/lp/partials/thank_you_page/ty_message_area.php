<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
switch_to_locale( $webinar_data->webinar_lang );
WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
/**
 * @var $webinar_data
 * @var $assets
 */
?>
<?php
$ty_CTA_BG = '#212121';
if ( isset( $webinar_data->ty_cta_bg_color ) && ! empty( $webinar_data->ty_cta_bg_color ) ) {
	$ty_CTA_BG = $webinar_data->ty_cta_bg_color;
}

global $webinarignition_shortcode_params;
$webinarignition_shortcode_params = (array) $webinarignition_shortcode_params;


$shortcode_params = isset( $webinarignition_shortcode_params[ absint( $webinar_data->id ) ] ) ? $webinarignition_shortcode_params[ absint( $webinar_data->id ) ] : null;
$video_source     = ! empty( $webinar_data->ty_cta_video_url ) ? esc_url( $webinar_data->ty_cta_video_url ) : ( ! empty( $shortcode_params['custom_video_url'] ) ? ( $shortcode_params['custom_video_url'] ) : '' );
/*
 * Fallback: CTA video is often configured only on Registration Page (tab3: lp_cta_*).
 * Thank You (tab4: ty_cta_*) stays default html/empty — then TY showed text only. Reuse LP .mp4 when TY has no URL and TY is not explicitly "image".
 */
if (
	'' === $video_source
	&& 'image' !== (string) ( $webinar_data->ty_cta_type ?? '' )
	&& isset( $webinar_data->lp_cta_type, $webinar_data->lp_cta_video_url )
	// `video_and_animation` (Tobias 2026-09-30) carries a video on the registration page too, so
	// the thank-you page reuses it exactly like the `video` type. Name: wi_cta_type_is_video_and_animation().
	&& ( 'video' === (string) $webinar_data->lp_cta_type
		|| ( function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $webinar_data->lp_cta_type ) ) )
	&& '' !== trim( (string) $webinar_data->lp_cta_video_url )
) {
	$video_source = esc_url( $webinar_data->lp_cta_video_url );
}
$wi_ty_video_mode = ( 'video' === $webinar_data->ty_cta_type || ! empty( $video_source ) );

/*
 * Saved TY copy sometimes has a bare headline before <p> (no <h3>). Block themes may then apply
 * heading gradient / -webkit-text-fill on h* only — plain text can render invisible.
 */
$wi_ty_cta_html_message = isset( $webinar_data->ty_cta_html ) ? (string) $webinar_data->ty_cta_html : '';
$wi_ty_cta_html_message = preg_replace( '/^\xEF\xBB\xBF/', '', $wi_ty_cta_html_message );
if ( '' !== trim( $wi_ty_cta_html_message ) && ! preg_match( '/<\s*h[1-6]\b/i', $wi_ty_cta_html_message ) ) {
	$wi_ty_cta_html_message = preg_replace_callback(
		'/^\s*([^<]+?)(\s*<p\b)/iu',
		static function ( array $m ) {
			return '<h3>' . trim( $m[1] ) . '</h3>' . $m[2];
		},
		$wi_ty_cta_html_message,
		1
	);
}

$wi_fse_native_cta = ( function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets() )
	|| ( function_exists( 'webinarignition_use_fse_theme_for_registration_shortcode_output' ) && webinarignition_use_fse_theme_for_registration_shortcode_output() );
$wi_ty_vid_btn_class = $wi_fse_native_cta
	? 'button addedArrow wiButton wiButton-block wiButton-lg wi-fse-primary-cta wp-block-button__link'
	: 'button addedArrow wiButton wiButton-primary wiButton-block wiButton-lg';
?>
<style>
	/*
	 * Dark CTA color belongs behind the player only — not the whole column (global .ctaArea.video uses #212121).
	 * Otherwise “Looking forward…” sits on black and disappears on many FSE style variations.
	 */
	.ctaArea.video {
		background-color: transparent !important;
	}
	.ctaArea.video #wi_ctaVideo {
		background-color: <?php echo esc_attr( $ty_CTA_BG ); ?>;
		border-radius: 4px;
		overflow: hidden;
	}
	.ctaArea.video .wi_ty_cta_message_below {
		background: transparent none !important;
		background-color: transparent !important;
		box-shadow: none !important;
		color: var(--wi-fse-heading-text, var(--wi-fse-body-text, var(--wp--preset--color--contrast, #1d2327))) !important;
		-webkit-text-fill-color: var(--wi-fse-heading-text, var(--wi-fse-body-text, var(--wp--preset--color--contrast, #1d2327))) !important;
		padding: 0.65rem 0.75rem 0.5rem;
		margin-top: 0.65rem;
		border-radius: 0;
		text-align: center;
	}
	.ctaArea.video .wi_ty_cta_message_below h3,
	.ctaArea.video .wi_ty_cta_message_below p,
	.ctaArea.video .wi_ty_cta_message_below * {
		color: inherit !important;
		-webkit-text-fill-color: inherit !important;
	}
	.ctaArea.video .wi_ty_cta_message_below a {
		color: inherit !important;
		text-decoration: underline;
		text-underline-offset: 0.15em;
	}
	<?php if ( 'transparent' === $ty_CTA_BG ) : ?>
		.ctaArea {
			border: none;
		}
		.ctaArea.video {
			padding: 0;
		}
		.ctaArea.video #wi_ctaVideo {
			background-color: transparent;
		}
	<?php endif; ?>
</style>
<div class="ctaArea<?php echo $wi_ty_video_mode ? ' video' : ''; ?>" <?php 
// echo 'html' === $webinar_data->ty_cta_type ? ' style="background-color:#FFF;"' : ''; ?> 
style="text-align: center;">
	<?php
	if (
		( has_shortcode( (string) ( $webinar_data->ty_cta_video_code ?? '' ), 'video' )
			|| has_shortcode( (string) ( $webinar_data->lp_cta_video_code ?? '' ), 'video' ) )
		&& empty( $GLOBALS['content_width'] )
	) {
		$GLOBALS['content_width'] = 1225;// see /wp-includes/media.php::wp_video_shortcode();
	}
	if ( 'video' === $webinar_data->ty_cta_type || ! empty( $video_source ) ) {
		if ( ! empty( $video_source ) ) {
			$is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
			wp_enqueue_script( 'wi-cta-video-native', WEBINARIGNITION_URL . 'assets/wi-cta-video-native.js', array(), wi_asset_version( 'assets/wi-cta-video-native.js' ), true );
			?>
			<style>
				#wi_ctaVideo {
					position:relative;
					width: 100%;
				}

				#wi_ctaVideoPlayer {
					width:100%;
					height:100%;
				}

				/* Center on true box width (translations / padding); fixed 124px + -62px margin fights transform from webinar-modern.css */
				#wi_ctaVideo > .wi_videoPlayerUnmute {
					position: absolute;
					min-width: 124px;
					width: auto;
					max-width: 90%;
					top: 50%;
					left: 50%;
					transform: translate(-50%, -50%);
					margin: 0;
					z-index: 9999;
					display: none;
					padding: 0.75rem 1.25rem;
					min-height: 44px;
					box-sizing: border-box;
					line-height: 1.25;
					height: auto;
				}

				#wi_ctaVideo > .wi_videoPlayerMute {
					background: no-repeat;
					border: none;
					width: 10%;
					padding:0 2% 1% 2%;
					position: absolute;
					bottom: 0;
					display: none;
					-webkit-box-shadow: none;
					box-shadow: none;
					-webkit-transition: none;
					-moz-transition: none;
					transition: none;
					z-index: 9999;
					cursor: pointer;
				}

				#wi_ctaVideo > .wi_videoPlayerReplay {
					position: absolute;
					min-width: 140px;
					width: auto;
					max-width: 90%;
					top: 50%;
					left: 50%;
					transform: translate(-50%, -50%);
					margin: 0;
					z-index: 9999;
					display: none;
					padding: 0.75rem 1.25rem;
					min-height: 44px;
					box-sizing: border-box;
				}
				<?php if ( $wi_fse_native_cta ) : ?>
				/* FSE / theme storefront: avoid theme --primary on text (red link color on buttons); match reg CTA fill + white label */
				#wi_ctaVideo > button.wi_videoPlayerUnmute.wi-fse-primary-cta.wiButton.addedArrow,
				#wi_ctaVideo > button.wi_videoPlayerReplay.wi-fse-primary-cta.wiButton.addedArrow {
					--wi-fse-p: var(--wi-fse-cta-fill, var(--wi-fse-accent, #6bba40));
					--wi-fse-c: var(--wi-fse-cta-text, #ffffff);
					background: var(--wi-fse-p) url("<?php echo esc_url( WEBINARIGNITION_URL . 'inc/lp/images/arrows2.png' ); ?>") no-repeat right center / auto 100% !important;
					color: var(--wi-fse-c) !important;
					text-shadow: none !important;
					border: none !important;
					box-shadow: none !important;
					filter: none !important;
				}
				<?php endif; ?>
			</style>

			<div id="wi_ctaVideo">
				<button type="button" class="<?php echo esc_attr( $wi_ty_vid_btn_class ); ?> wi_videoPlayerUnmute"><?php echo esc_html( apply_filters( 'wi_cta_video_unmute_text', _x('Audio On', 'user_journey', 'webinar-ignition') ) ); ?></button>
				<button type="button" class="<?php echo esc_attr( $wi_ty_vid_btn_class ); ?> wi_videoPlayerReplay" style="display:none;"><?php echo esc_html( _x('Play again', 'user_journey', 'webinar-ignition') ); ?></button>
				<button class="wi_videoPlayerMute"><img src="<?php echo esc_url( $assets . 'images/mute.svg' ); ?>" data-no-lazy="1" class="skip-lazy no-lazy" loading="eager" alt="" /></button>
				<video id="wi_ctaVideoPlayer" class="wi_videoPlayer skip-lazy no-lazy" autoplay muted playsinline preload="auto" disablePictureInPicture oncontextmenu="return false;" data-wi-cta-url="<?php echo esc_url( $video_source ); ?>" data-no-lazy="1" loading="eager" src="<?php echo esc_url( $video_source ); ?>" type="video/mp4"></video>
			</div>
			<?php
		} else {
			$wi_ty_embed = ! empty( $webinar_data->ty_cta_video_code ) ? (string) $webinar_data->ty_cta_video_code : '';
			if (
				'' === trim( $wi_ty_embed )
				&& 'image' !== (string) ( $webinar_data->ty_cta_type ?? '' )
				&& isset( $webinar_data->lp_cta_type, $webinar_data->lp_cta_video_code )
				// Same reuse for the combined type as for `video` (Tobias 2026-09-30).
				&& ( 'video' === (string) $webinar_data->lp_cta_type
					|| ( function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $webinar_data->lp_cta_type ) ) )
				&& '' !== trim( (string) $webinar_data->lp_cta_video_code )
			) {
				$wi_ty_embed = (string) $webinar_data->lp_cta_video_code;
			}
			if ( function_exists( 'webinarignition_print_cta_embed_html' ) ) {
				webinarignition_print_cta_embed_html(
					do_shortcode( $wi_ty_embed ),
					$assets . 'images/novideo.png'
				);
			} else {
				webinarignition_display(
					do_shortcode( $wi_ty_embed ),
					'<img src="' . $assets . 'images/novideo.png" />'
				);
			}
		}//end if
		?>
		<div class="wi_ty_cta_message_below">
			<?php
			webinarignition_display(
				$wi_ty_cta_html_message,
				_x('<h3>Looking Forward To Seeing You</h3><p>An email is being sent to you with all the information.</p>', 'user_journey', 'webinar-ignition')
			);
			?>
		</div>
		<?php
	} elseif ( 'html' === $webinar_data->ty_cta_type || $webinar_data->ty_cta_type == '' ) {
		webinarignition_display(
			$wi_ty_cta_html_message,
			_x('<h3>Looking Forward To Seeing You</h3><p>An email is being sent to you with all the information.</p>', 'user_journey', 'webinar-ignition')
		);
	} elseif ( 'image' === $webinar_data->ty_cta_type ) {
		echo "<img src='";
		webinarignition_display( $webinar_data->ty_cta_image, $assets . 'images/noctaimage.png' );
		echo "' height='215' width='287' />";
	}//end if
	?>
</div>
