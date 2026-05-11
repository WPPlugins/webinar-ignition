<?php

/**
 * @var $is_host
 * @var $is_support
 * @var $webinar_id
 * @var $webinar_data
 * @var $post
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
	switch_to_locale( $webinar_data->webinar_lang );
	unload_textdomain( 'webinar-ignition' );
	load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );
?>
<!-- DASHBOARD AREA -->
<div id="dashboardTab" class="consoleTabs">

	<div class="statsDashbord">

		<div class="statsTitle statsTitle-Dassh">

			<div class="statsTitleIcon">
				<i class="icon-cogs icon-2x"></i>
			</div>

			<div class="statsTitleCopy">
				<?php
				if ( webinarignition_is_auto( $webinar_data ) ) {
					echo '<h2>' . esc_html__( 'Auto Webinar Console Dashboard', 'webinar-ignition' ) . '</h2>';
				} else {
					?>
					<h2><?php esc_html_e( 'Live Console Dashboard', 'webinar-ignition' ); ?></h2>
				<?php } ?>
				<p><?php esc_html_e( 'Overview of your webinar campaign...', 'webinar-ignition' ); ?></p>
			</div>

			<div class="statsTitleEvent">
				<span class="infoLabel"><?php esc_html_e( 'Webinar Title', 'webinar-ignition' ); ?>:</span>
				<span class="infoLabelInner"><?php echo esc_attr( ! empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : $data->appname ); ?></span>
			</div>

			<br clear="all"/>

		</div>

	</div>

	<div class="innerOuterContainer">

		<div class="innerContainer">
			
		<?php
		if ( ( current_user_can( 'manage_options' ) ) && ( ! webinarignition_is_auto( $webinar_data ) ) ) {
			$wi_replay_has_embed  = isset( $webinar_data->replay_video ) && '' !== trim( (string) $webinar_data->replay_video );
			$wi_replay_needs_data = __( 'Needs a recording added in replay-tab', 'webinar-ignition' );
			?>
			<div class="dash-wrapper-left">
				<div id="wi-master-switch-confirm" class="wi-master-switch-confirm" role="status" aria-live="polite"></div>
				<ul class="webinarStatus">
					<li><a href="#" class="webinarStatus <?php echo ( 'countdown' === $webinar_data->webinar_switch || empty( $webinar_data->webinar_switch ) ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="countdown"><i class="icon-time"></i>    <?php esc_html_e( 'Countdown', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'live' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="live"><i class="icon-microphone"></i>   <?php esc_html_e( 'Live', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'replay' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?><?php echo ! $wi_replay_has_embed ? ' wi-master-replay-disabled' : ''; ?>"
					data-wi-webinar-switch="replay" <?php echo ! $wi_replay_has_embed ? ' aria-disabled="true" tabindex="-1" title="' . esc_attr( $wi_replay_needs_data ) . '"' : ''; ?>><i class="icon-refresh"></i>   <?php esc_html_e( 'Replay', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'closed' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="closed"><i class="icon-lock"></i>      <?php esc_html_e( 'Closed', 'webinar-ignition' ); ?></a></li>   
				</ul>
				<input type="hidden" name="webinar_switch" id="webinar_switch" value="<?php echo esc_attr( (string) $webinar_data->webinar_switch ); ?>">
			</div>         
			
		<?php } ?>    

			<div class="dash-wrapper-left">

				<div class="dash-stat-block dash-block-1" 
				<?php
				if ( webinarignition_is_auto( $webinar_data ) ) {
					echo 'style="display:none;"';  }
				?>
				>
					<div class="dash-stat-number" id="usersOnlineCount"><?php echo esc_html( $attendingCount ); ?></div>
					<div class="dash-stat-label"><?php esc_html_e( 'Live Viewers On Webinar', 'webinar-ignition' ); ?></div>
				</div>

				<div class="dash-stat-block dash-block-2">
					<div class="dash-stat-number"><?php echo esc_html( $totalLeads ); ?></div>
					<div class="dash-stat-label"><?php esc_html_e( 'Total Registrants', 'webinar-ignition' ); ?></div>
				</div>

				<div class="dash-stat-block dash-block-5">
					<div class="dash-stat-number"><?php echo esc_html( $totalOrders ); ?></div>
					<div class="dash-stat-label"><?php esc_html_e( 'Total Orders', 'webinar-ignition' ); ?></div>
				</div>

				<div class="dash-stat-block dash-block-3">
					<div class="dash-stat-number" id="dashTotalQ"><?php echo esc_html( $totalQuestions ); ?></div>
					<div class="dash-stat-label"><?php esc_html_e( 'Total Questions', 'webinar-ignition' ); ?></div>
				</div>

				<div class="dash-stat-block dash-block-4" 
				<?php
				if ( webinarignition_is_auto( $webinar_data ) ) {
					echo 'style="display:none;"';
				}
				?>
				>
					<div class="dash-stat-number" id="dashTotalActiveQ"><?php echo esc_html( $totalQuestionsActive ); ?></div>
					<div class="dash-stat-label"><?php esc_html_e( 'Total Active Questions', 'webinar-ignition' ); ?></div>
				</div>

				<div class="dash-stat-block dash-block-6" 
				<?php
				if ( webinarignition_is_auto( $webinar_data ) || $is_host ) {
					echo 'style="display:none;"'; }
				?>
				>
					<?php
					$go_to_dash_url      = 'https://webinarignition.tawk.help/article/integrated-meeting-and-streaming-solution';
					$go_to_dash_btn_text = __( 'Use the build in meeting and streaming solution', 'webinar-ignition' );

					if ( ! empty( $webinar_data->live_dash_url ) ) {
						$go_to_dash_url = $webinar_data->live_dash_url;
					}

					if ( ! empty( $webinar_data->live_dash_btn_text ) ) {
						$go_to_dash_btn_text = $webinar_data->live_dash_btn_text;
					}
					?>
					<div class="dash-stat-label" style="padding-bottom: 20px">
							<a
								id="youtube-live-button"
								href="<?php echo esc_url( $go_to_dash_url ); ?>" target="_blank">
								<i class="fa-video"></i>
								<?php echo esc_html( $go_to_dash_btn_text ); ?>
							</a>

					</div>
				</div>

				<br clear="left"/>

			</div>

		</div>
	</div>

</div>

<?php if ( ! webinarignition_is_auto( $webinar_data ) ) { ?>	
<?php }//end if 
restore_previous_locale();
?>
