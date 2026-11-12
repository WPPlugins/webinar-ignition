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
	// WP-Standard (THEMA-wi-wp-standard-sprache): host console UI follows the USER locale.
	if ( is_user_logged_in() && function_exists( 'get_user_locale' ) ) {
		$wi_console_ui_locale = (string) get_user_locale();
		if ( '' !== $wi_console_ui_locale ) {
			switch_to_locale( $wi_console_ui_locale );
			if ( class_exists( 'WebinarignitionManager' ) ) {
				WebinarignitionManager::webinarignition_load_participant_textdomain( $wi_console_ui_locale );
			}
		}
	}
?>
<!-- DASHBOARD AREA -->
<div id="dashboardTab" class="consoleTabs">

	<div class="statsDashbord">

		<div class="statsTitle statsTitle-Dassh">

			<div class="statsTitleIcon">
				<?php echo wi_fa3_icon( 'cogs', array( 'em' => '28px', 'attrs' => array( 'style' => 'display:block;' ) ) ); ?>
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

			<?php
			// Der Webinar-Titel-Chip (frueher .statsTitleEvent) sitzt jetzt im
			// Console-Kopf neben dem Logo (index.php) — siehe Tobias 2026-10-07,
			// damit er auf JEDEM Reiter sichtbar ist, nicht nur im Dashboard.
			?>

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
					<li><a href="#" class="webinarStatus <?php echo ( 'countdown' === $webinar_data->webinar_switch || empty( $webinar_data->webinar_switch ) ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="countdown"><?php echo wi_fa3_icon( 'time' ); ?>    <?php esc_html_e( 'Countdown', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'live' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="live"><?php echo wi_fa3_icon( 'microphone' ); ?>   <?php esc_html_e( 'Live', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'replay' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?><?php echo ! $wi_replay_has_embed ? ' wi-master-replay-disabled' : ''; ?>"
					data-wi-webinar-switch="replay" <?php echo ! $wi_replay_has_embed ? ' aria-disabled="true" tabindex="-1" title="' . esc_attr( $wi_replay_needs_data ) . '"' : ''; ?>><?php echo wi_fa3_icon( 'refresh' ); ?>   <?php esc_html_e( 'Replay', 'webinar-ignition' ); ?></a></li>
					<li><a href="#" class="webinarStatus <?php echo ( 'closed' === $webinar_data->webinar_switch ) ? 'webinarStatusSelected' : ''; ?>" data-wi-webinar-switch="closed"><?php echo wi_fa3_icon( 'lock' ); ?>      <?php esc_html_e( 'Closed', 'webinar-ignition' ); ?></a></li>   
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
					<?php
					// #LIVEMAX (2026-11-07): the tile used to show the leads whose lead_status was
					// still 'attending'. That status lives ~30 seconds, so the number dropped while the
					// registrant list kept growing (measured: tile 54, list 62). It now reads the same
					// presence count the room, the socket and the REST endpoint use, and remembers the
					// highest value the campaign ever reached.
					$wi_online_id  = isset( $webinar_id ) ? absint( $webinar_id ) : 0;
					if ( $wi_online_id < 1 && isset( $webinar_data->id ) ) {
						$wi_online_id = absint( $webinar_data->id );
					}
					$wi_online_now = 0;
					$wi_online_max = 0;
					// Evergreen keeps its hidden tile exactly as before: no count, no option.
					if ( $wi_online_id > 0 && ! webinarignition_is_auto( $webinar_data ) && function_exists( 'wi_get_webinar_users_online_count' ) ) {
						$wi_online_now = (int) wi_get_webinar_users_online_count( $wi_online_id );
						$wi_online_max = (int) get_option( 'wi_online_max_' . $wi_online_id, 0 );
						// One write per new record, never on a normal page load.
						if ( $wi_online_now > $wi_online_max ) {
							$wi_online_max = $wi_online_now;
							update_option( 'wi_online_max_' . $wi_online_id, $wi_online_now, false );
						}
					}
					?>
					<div class="dash-stat-number" id="usersOnlineCount"><?php echo esc_html( $wi_online_now ); ?><?php if ( $wi_online_max > 0 ) : ?><span class="wi-online-max"><?php
						/* translators: %d: highest number of live viewers this campaign ever had. */
						echo esc_html( sprintf( __( ' (max %d)', 'webinar-ignition' ), $wi_online_max ) );
					?></span><?php endif; ?></div>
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
					// Meeting button (Tobias 2026-11-08): the host's own room link wins; with no
					// link (or the old help-article default) the button opens the built-in chat
					// with the prepared question. One source: inc/wi-meeting-help.php.
					if ( function_exists( 'wi_meeting_help_url' ) ) {
						$go_to_dash_url      = wi_meeting_help_url( $webinar_data );
						$go_to_dash_btn_text = wi_meeting_help_text( $webinar_data );
					} else {
						$go_to_dash_url      = 'https://webinarignition.tawk.help/article/integrated-meeting-and-streaming-solution';
						$go_to_dash_btn_text = __( 'Built in: meetings and streaming', 'webinar-ignition' );
					}
					?>
					<div class="dash-stat-label" style="padding-bottom: 20px">
							<a
								id="youtube-live-button"
								href="<?php echo esc_url( $go_to_dash_url ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $go_to_dash_btn_text ); ?>
							</a>

					</div>
				</div>

				<br clear="left"/>

			</div>

			<?php
			// #statistik-ki (Tobias 2026-09-14): Auswertung fuer DIESES Webinar — Verlaufsgraph +
			// Funnel-Zahlen + ehrliche Wege zu den Teilnehmern. Teilnehmer werden hier NIE inline
			// gezeigt (weder free noch paid), nur verlinkt; der CSV-Export bleibt im Reiter
			// "Manage Registrants" und damit hinter dem bestehenden Lizenz-Wall. In der freien
			// Version zeigt die Kachel statt des Links einen Upgrade-Hinweis.
			if ( function_exists( 'wi_funnel_counts' ) ) :
				$wi_cid  = isset( $webinar_id ) ? absint( $webinar_id ) : 0;
				$wi_fc   = $wi_cid > 0 ? wi_funnel_counts( $wi_cid ) : array();
				$wi_incomplete = ( $wi_cid > 0 && function_exists( 'wi_funnel_reg_unique_incomplete' ) )
					? wi_funnel_reg_unique_incomplete( $wi_cid, (int) ( isset( $wi_fc['registered'] ) ? $wi_fc['registered'] : 0 ) )
					: false;
				$wi_can_export = function_exists( 'wi_license_can_export_leads' ) ? wi_license_can_export_leads() : false;
				$wi_upgrade    = function_exists( 'wi_license_export_upgrade_url' ) ? wi_license_export_upgrade_url() : '';
				$wi_funnel_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wi_cid );
				$wi_unique_txt = $wi_incomplete
					? '≥ ' . number_format_i18n( (int) ( isset( $wi_fc['reg_unique'] ) ? $wi_fc['reg_unique'] : 0 ) )
					: number_format_i18n( (int) ( isset( $wi_fc['reg_unique'] ) ? $wi_fc['reg_unique'] : 0 ) );
				?>
			<style>
			.wi-console-insight{margin:18px 0 4px;padding:16px 18px;background:#fff;border:1px solid #e2e5ea;border-radius:8px}
			.wi-console-insight__title{margin:0 0 2px;font-size:16px}
			.wi-console-insight__sub{margin:0 0 12px;color:#667085;font-size:12px}
			.wi-console-insight__kpis{display:flex;flex-wrap:wrap;gap:18px;margin:0 0 14px;padding:0;list-style:none}
			.wi-console-insight__kpis li{display:flex;flex-direction:column;min-width:90px}
			.wi-console-insight__num{font-size:22px;font-weight:700;line-height:1.1;color:#0f172a}
			.wi-console-insight__label{font-size:11px;color:#667085}
			.wi-console-insight__graph{margin:0 0 12px}
			.wi-console-insight__graph-label{margin:0 0 4px;font-size:12px;color:#667085}
			.wi-console-insight__empty,.wi-console-insight__locked{color:#667085;font-size:12px}
			/* Keep the chart's own ratio (2026-11-07): width follows the card, height follows the
			   ratio, so text and strokes are never squashed. Capped at the drawing's natural
			   560 px so a wide card does not blow the labels up. */
			.wi-console-insight__svg{display:flex;justify-content:center}
			.wi-console-insight__svg svg{display:block;width:100%;height:auto;max-width:560px}
			.wi-console-insight__actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
			.wi-agent-ask{color:#0f766e;text-decoration:underline;font-weight:600;cursor:pointer}
			.wi-agent-ask:hover,.wi-agent-ask:focus{color:#115e59}
			</style>
			<div class="wi-console-insight">
				<h3 class="wi-console-insight__title"><?php esc_html_e( 'How is this webinar doing?', 'webinar-ignition' ); ?></h3>
				<p class="wi-console-insight__sub"><?php
				esc_html_e( 'Only this webinar.', 'webinar-ignition' );
				echo ' ';
				if ( function_exists( 'wi_agent_ask_link' ) ) {
					echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
						__( 'Analyse this webinar\'s funnel and tell me which step loses the most people — and what I should change first.', 'webinar-ignition' ),
						$wi_cid,
						__( 'Ask the assistant which step to improve — it reads these numbers.', 'webinar-ignition' )
					);
				} else {
					esc_html_e( 'Ask the assistant which step to improve — it reads these numbers.', 'webinar-ignition' );
				}
				?></p>

				<ul class="wi-console-insight__kpis">
					<li><span class="wi-console-insight__num"><?php echo esc_html( $wi_unique_txt ); ?></span><span class="wi-console-insight__label"><?php esc_html_e( 'Unique visitors', 'webinar-ignition' ); ?></span></li>
					<li><span class="wi-console-insight__num"><?php echo esc_html( number_format_i18n( (int) ( isset( $wi_fc['registered'] ) ? $wi_fc['registered'] : 0 ) ) ); ?></span><span class="wi-console-insight__label"><?php esc_html_e( 'Registered', 'webinar-ignition' ); ?></span></li>
					<li><span class="wi-console-insight__num"><?php echo esc_html( number_format_i18n( (int) ( isset( $wi_fc['live'] ) ? $wi_fc['live'] : 0 ) ) ); ?></span><span class="wi-console-insight__label"><?php esc_html_e( 'Attended live', 'webinar-ignition' ); ?></span></li>
					<li><span class="wi-console-insight__num"><?php echo esc_html( number_format_i18n( (int) ( isset( $wi_fc['purchased'] ) ? $wi_fc['purchased'] : 0 ) ) ); ?></span><span class="wi-console-insight__label"><?php esc_html_e( 'Purchased', 'webinar-ignition' ); ?></span></li>
				</ul>

				<?php
				if ( $wi_cid > 0 && function_exists( 'wi_funnel_resolve_range' ) && function_exists( 'wi_funnel_site_series' ) && function_exists( 'wi_funnel_dashboard_svg' ) ) :
					$wi_range = wi_funnel_resolve_range( '30' );
					$wi_pack  = wi_funnel_site_series( $wi_range['from'], $wi_range['to'], array( 'registered' ), 0, $wi_cid );
					$wi_vals  = ( is_array( $wi_pack ) && isset( $wi_pack['series']['registered'] ) ) ? $wi_pack['series']['registered'] : array();
					$wi_sum   = is_array( $wi_vals ) ? array_sum( $wi_vals ) : 0;
					?>
				<div class="wi-console-insight__graph">
					<p class="wi-console-insight__graph-label"><?php esc_html_e( 'Registrations · last 30 days', 'webinar-ignition' ); ?></p>
					<?php if ( $wi_sum < 1 ) : ?>
						<p class="wi-console-insight__empty"><?php esc_html_e( 'No registrations in the last 30 days yet.', 'webinar-ignition' ); ?></p>
					<?php else : ?>
						<div class="wi-console-insight__svg"><?php echo wi_funnel_dashboard_svg( $wi_pack['days'], $wi_vals ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>
				</div>
				<?php endif; ?>

				<div class="wi-console-insight__actions">
					<a class="button small secondary lc-btn" href="<?php echo esc_url( $wi_funnel_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open full funnel', 'webinar-ignition' ); ?></a>
					<?php if ( $wi_can_export ) : ?>
						<a class="dashTopBTN button small lc-btn" tabID="leadTab" href="#"><?php esc_html_e( 'View registrants', 'webinar-ignition' ); ?></a>
					<?php else : ?>
						<span class="wi-console-insight__locked">
							<?php esc_html_e( 'The registrant list is part of the paid plan.', 'webinar-ignition' ); ?>
							<?php if ( '' !== $wi_upgrade ) : ?>
								<a href="<?php echo esc_url( $wi_upgrade ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See plans', 'webinar-ignition' ); ?></a>
							<?php endif; ?>
						</span>
					<?php endif; ?>
				</div>
			</div>
			<?php
			if ( function_exists( 'wi_agent_ask_bootstrap' ) ) {
				wi_agent_ask_bootstrap();
			}
			?>
			<?php endif; ?>

		</div>
	</div>

</div>

<?php if ( ! webinarignition_is_auto( $webinar_data ) ) { ?>	
<?php }//end if 
restore_previous_locale();
?>
