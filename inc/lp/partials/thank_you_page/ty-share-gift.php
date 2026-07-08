<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 * @var $data
 * @var $leadId
 */

if ( ! empty( $webinar_data->ty_share_toggle ) && 'none' !== $webinar_data->ty_share_toggle ) {
	?>
	<div class="cpUnderHeadline wiOptinHeadline1">
		<?php webinarignition_display( $webinar_data->ty_step2_headline, esc_html_x( 'Optional: share and unlock a bonus', 'user_journey', 'webinar-ignition' ) ); ?>
	</div>

	<div class="cpUnderCopy">
		<div class="cpCopyArea">
			<!-- SHARE BLOCK -->
			<div class="shareBlock wi-block--sharing">
				<?php
				if ( 'off' !== $webinar_data->ty_fb_share ) {
					?>
					<!-- <div class="socialShare">
						<div class="fb-like" data-href="<?php //echo esc_url( get_permalink( $data->postID ) ); ?>"
							data-send="false"
							data-layout="box_count" data-width="48" data-show-faces="false"
							data-font="arial"></div>
					</div> -->
					<div class="socialDivider"></div>
					<?php
				}

				if ( 'off' !== $webinar_data->ty_tw_share ) {
					?>
					<div class="socialShare">
						<a href="https://twitter.com/share" class="twitter-share-button"
							data-url="<?php echo esc_url( get_permalink( $data->postID ) ); ?>" data-lang="en"
							data-related="anywhereTheJavascriptAPI" data-count="vertical"><?php esc_html_e( 'Tweet', 'webinar-ignition' ); ?></a>
					</div>
					<div class="socialDivider"></div>
					<?php
				}
				?>
				<br clear="left"/>
			</div>

			<!-- SHARE REWARD - UNLOCK -->
			<div class="shareReward">
				<div class="sharePRE wiOptinHeadline2">
					<?php
					webinarignition_display(
						$webinar_data->ty_share_intro,
						_x( '<h4>Know someone who would enjoy this?</h4><p>Share the session — when your host set up a bonus, you will see it here after sharing.</p>', 'user_journey', 'webinar-ignition' )
					);
					?>
				</div>
				<div class="shareREVEAL" style="display: none;">
					<?php
					webinarignition_display(
						$webinar_data->ty_share_reveal,
						_x( '<h4>Thank you for sharing</h4><p>Here is your bonus from your host. Enjoy — and we will see you at the session.</p>', 'user_journey', 'webinar-ignition' )
					);
					?>
				</div>
			</div>
		</div>

		<br clear="all"/>

	</div>

	<div id="fb-root"></div>
	<?php
	require_once WEBINARIGNITION_PATH . 'inc/lp/partials/thank_you_page/ty_share_js.php';
}//end if
?>
