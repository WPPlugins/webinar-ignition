<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// Safety check: Ensure webinar_data is a valid object
if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
	$webinar_data = (object) array(
		'webinar_start_duration' => 60,
		// Add other default properties as needed
	);
}

$webinar_duration = ($webinar_data && property_exists($webinar_data, 'webinar_start_duration') && isset($webinar_data->webinar_start_duration)) ? $webinar_data->webinar_start_duration : 60 ;
?>

<div class="tabber wi-tab-one" id="tab1">

	<?php if ( function_exists( 'wi_ar_webhook_test_notice_html' ) ) { wi_ar_webhook_test_notice_html( $webinar_data ); } ?>

	<div class="titleBar">
		<div class="titleBarText">
			<h2><?php esc_html_e('Overview: your webinar at a glance', 'webinar-ignition'); ?></h2>

			<?php
			$wi_show_setup_checklist = function_exists( 'wi_setup_checklist_should_show' )
				&& ! empty( $webinar_data->id )
				&& wi_setup_checklist_should_show( (int) $webinar_data->id, $webinar_data, isset( $data ) ? $data : null );
			?>
			<p><?php echo $wi_show_setup_checklist ? esc_html__( 'Finish the steps below, then share your registration link. Use the host panel during the live event.', 'webinar-ignition' ) : esc_html__( 'Share your registration link and use the host panel during the live event.', 'webinar-ignition' ); ?></p>
		</div>

		<div class="launchConsole">
			<a href="<?php echo esc_url( wi_get_console_url( $webinar_data ) ); ?>" target="_blank"><i
					class="icon-external-link-sign"></i> <?php esc_html_e('Open host panel', 'webinar-ignition'); ?></a>
		</div>

		<br clear="all" />
	</div>

	<!-- NEW AREA TOP -->

	<div class="weDashLeft wi-webinar-detail-left">

		<?php
		// Evergreen Check
		if (webinarignition_is_auto( $webinar_data )) {
			// Evergreen
		} else {
		$wi_replay_has_embed  = isset( $webinar_data->replay_video ) && '' !== trim( (string) $webinar_data->replay_video );
		$wi_replay_needs_data = __( 'Needs a recording added in replay-tab', 'webinar-ignition' );
		?>

			<div class="weDashWebinarTitle wi-dash-webinar-title">

				<div class="dashWebinarTitleIcon"><i class="icon-play-sign icon-3x"></i></div>

				<div class="dashWebinarTitleCopy">
					<h2 style="color:#3c2f26 !important;"><?php esc_html_e('Webinar status:', 'webinar-ignition'); ?></h2>

					<p><?php esc_html_e('Switch between countdown, live, replay, or closed. Saves instantly.', 'webinar-ignition'); ?></p>
				</div>

				<br clear="left" />

			</div>

			<div class="weDashWebinarInner wi-master-switch-host">
				<div id="wi-master-switch-confirm" class="wi-master-switch-confirm" role="status" aria-live="polite"></div>
				<?php
				if ( function_exists( 'wi_live_watch_limit_render_admin_tab_notice_if_needed' ) && ! empty( $webinar_data->id ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper returns escaped HTML.
					echo wi_live_watch_limit_render_admin_tab_notice_if_needed( (int) $webinar_data->id, $webinar_data );
				}
				?>
				<div class="webinarURLArea">
					<div class="webinarURLAreaStatus">
						<ul class="webinarStatusGroup">
							<li><a href="#" class="webinarStatus webinarStatusFirst 
							<?php
								if ($webinar_data->webinar_switch == 'countdown' || $webinar_data->webinar_switch == '') {
								echo 'webinarStatusSelected';
								}
							?>" data-wi-webinar-switch="countdown"><i class="icon-time"></i> <?php esc_html_e('Countdown', 'webinar-ignition'); ?></a></li>
							<li><a href="#" class="webinarStatus 
							<?php
								if ($webinar_data->webinar_switch == 'live') {
									echo 'webinarStatusSelected';
									}
							?>" data-wi-webinar-switch="live"><i class="icon-microphone"></i> <?php esc_html_e('Live', 'webinar-ignition'); ?></a></li>
							<li><a href="#" class="webinarStatus 
							<?php
								if ( $webinar_data->webinar_switch === 'replay' ) {
									echo 'webinarStatusSelected';
									}
								if ( ! $wi_replay_has_embed ) {
									echo ' wi-master-replay-disabled';
									}
							?>"
							data-wi-webinar-switch="replay"
							<?php
							if ( ! $wi_replay_has_embed ) {
								echo ' aria-disabled="true" tabindex="-1" title="' . esc_attr( $wi_replay_needs_data ) . '"';
							}
							?>
							><i class="icon-refresh"></i> <?php esc_html_e( 'Replay', 'webinar-ignition' ); ?></a></li>
							<li><a href="#" class="webinarStatus webinarStatusEnd 
							<?php
								if ($webinar_data->webinar_switch == 'closed') {
									echo 'webinarStatusSelected';
									}
							?>" data-wi-webinar-switch="closed"><i class="icon-lock"></i> <?php esc_html_e('Closed', 'webinar-ignition'); ?></a></li>
							<br clear="left" />
						</ul>
		
			<?php if ( ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) : ?>
			<?php
				$wi_auto_open_val   = isset( $webinar_data->wi_on_time_auto_open_room ) ? (int) $webinar_data->wi_on_time_auto_open_room : 1;
				$wi_auto_opened_at  = (int) get_option( 'webinarignition_auto_opened_' . (int) $webinar_data->id, 0 );
				$wi_auto_opened_src = (string) get_option( 'webinarignition_auto_opened_source_' . (int) $webinar_data->id, '' );
				// Render auto-opened time in the webinar's own timezone so it matches the Event-Zeit caption.
				$wi_auto_opened_iana = class_exists( 'WiEventSchedule' )
					? WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' )
					: '';
				$wi_auto_opened_dtz  = null;
				if ( $wi_auto_opened_iana ) {
					try {
						$wi_auto_opened_dtz = new DateTimeZone( $wi_auto_opened_iana );
					} catch ( Exception $e ) {
						$wi_auto_opened_dtz = null;
					}
				}
				$wi_auto_open_show = $wi_auto_opened_at > 0;
				if ( $wi_auto_open_show && class_exists( 'WiEventSchedule' ) ) {
					$wi_auto_open_anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, null );
					if ( is_array( $wi_auto_open_anchor ) && ! empty( $wi_auto_open_anchor['target'] ) ) {
						$wi_auto_open_start = (int) $wi_auto_open_anchor['target'];
						$wi_auto_open_grace = 15 * MINUTE_IN_SECONDS;
						if ( $wi_auto_opened_at < $wi_auto_open_start || $wi_auto_opened_at > $wi_auto_open_start + $wi_auto_open_grace ) {
							$wi_auto_open_show = false;
						}
					}
				}
				$wi_auto_opened_fmt = trim( get_option( 'date_format', 'j. M Y' ) . ' ' . get_option( 'time_format', 'H:i' ) );
			?>
			<div class="wi-auto-open-room-setting" style="margin:12px 0 8px;">
				<label>
					<input type="checkbox" name="wi_on_time_auto_open_room" value="1" <?php checked( 1, $wi_auto_open_val ); ?> />
					<?php esc_html_e( 'Open the webinar room automatically at start time', 'webinar-ignition' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'If you forget, we can switch to live for you during the first 15 minutes after start.', 'webinar-ignition' ); ?></p>
				<?php if ( $wi_auto_open_show ) : ?>
					<p class="description" style="color:#0a7;"><em><?php echo esc_html( sprintf( /* translators: %1$s: opened timestamp, %2$s: source */ __( 'Auto-geöffnet %1$s (%2$s)', 'webinar-ignition' ), wp_date( $wi_auto_opened_fmt, $wi_auto_opened_at, $wi_auto_opened_dtz ), $wi_auto_opened_src ? $wi_auto_opened_src : 'system' ) ); ?></em></p>
				<?php endif; ?>
			</div>
			<?php endif; ?>
				<input type="hidden" name="webinar_switch" id="webinar_switch"
							value="<?php echo esc_attr( (string) $webinar_data->webinar_switch ); ?>">
					</div>
				</div>
			</div>
		<?php
		} //end if
		?>

		<?php
		// #A1205: Campaign funnel above setup checklist / Pre-Flight (collapse + hover in partial).
		$wi_funnel_campaign_id = ! empty( $webinar_data->id )
			? (int) $webinar_data->id
			: ( isset( $data->ID ) ? (int) $data->ID : ( isset( $ID ) ? (int) $ID : 0 ) );
		$wi_funnel_compact     = false;
		require WEBINARIGNITION_PATH . 'UI/partials/wi-funnel-chart.php';
		// P116 #A1211c: Hot-but-blind insight card beside the funnel.
		if ( function_exists( 'wi_hot_blind_render_card' ) ) {
			wi_hot_blind_render_card( $wi_funnel_campaign_id );
		}
		?>

	<?php if ( function_exists( 'wi_render_setup_checklist' ) && ! empty( $webinar_data->id ) ) { wi_render_setup_checklist( (int) $webinar_data->id, $webinar_data, isset( $data ) ? $data : null ); } ?>

		<?php if ( function_exists( 'wi_preflight_enabled' ) && wi_preflight_enabled() && ! empty( $webinar_data->id ) ) : ?>
	<div class="wi-preflight-tacho" id="wi-preflight-widget" style="margin:12px 0 18px;padding:16px 20px;background:#f8f9fa;border:1px solid #e2e4e7;border-radius:8px;display:flex;align-items:center;gap:16px;">
		<div class="wi-preflight-gauge" id="wi-preflight-gauge" style="width:64px;height:64px;position:relative;flex-shrink:0;">
			<svg viewBox="0 0 36 36" style="width:100%;height:100%;transform:rotate(-90deg);">
				<circle cx="18" cy="18" r="15.5" fill="none" stroke="#e9ecef" stroke-width="3"></circle>
				<circle id="wi-preflight-arc" cx="18" cy="18" r="15.5" fill="none" stroke="#adb5bd" stroke-width="3" stroke-dasharray="0 97.4" stroke-linecap="round"></circle>
			</svg>
			<span id="wi-preflight-score" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#495057;">—</span>
		</div>
		<div class="wi-preflight-info" style="flex:1;min-width:0;">
			<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
				<strong style="font-size:14px;"><?php esc_html_e( 'Ready to go live?', 'webinar-ignition' ); ?></strong>
				<span id="wi-preflight-badge" style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#e9ecef;color:#495057;"><?php esc_html_e( 'Loading...', 'webinar-ignition' ); ?></span>
			</div>
			<div id="wi-preflight-items" style="font-size:14px;color:#1d2327;line-height:1.6;"></div>
			<?php
			// Browser-Zeile direkt unter der Pruefliste (Tobias 2026-11-10): drei Dinge, die der
			// Gastgeber live braucht, gibt es nur in Chrome und Edge. Der Host soll es hier
			// erfahren, nicht vor 12 Teilnehmern.
			if ( function_exists( 'wi_browser_hint_render' ) ) {
				wi_browser_hint_render( 'preflight', (int) $webinar_data->id );
			}
			?>
			<div id="wi-preflight-mail-steps-notice" style="display:none;margin-top:8px;padding:8px 12px;font-size:13px;line-height:1.55;background:#edf8f0;border:1px solid #68de7c;border-radius:4px;color:#1d2327;"></div>
			<div class="wi-preflight-actions" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px 20px;margin-top:8px;width:100%;align-items:start;">
				<div class="wi-preflight-actions__col wi-preflight-actions__col--spam">
					<button type="button" id="wi-preflight-spam-score" class="button button-small" style="font-size:11px;">
						<?php esc_html_e( 'Email quality check', 'webinar-ignition' ); ?>
					</button>
					<div id="wi-preflight-spam-status" style="margin-top:6px;font-size:11px;color:#495057;display:none;"></div>
					<div id="wi-preflight-spam-credits" class="wi-admin-advanced" style="margin-top:4px;font-size:11px;color:#868e96;line-height:1.45;"><?php esc_html_e( 'Optional. The spam score is shared across all webinars (one sending address). Good scores: about one check per day. Below 8/10 you get up to 3 follow-up tests (15 min apart). Changing From/Reply-To resets the burst.', 'webinar-ignition' ); ?></div>
				</div>
				<div class="wi-preflight-actions__col wi-preflight-actions__col--check">
					<button type="button" id="wi-preflight-refresh" class="button button-small" style="font-size:11px;" disabled>
						<?php esc_html_e( 'Email speed check', 'webinar-ignition' ); ?>
					</button>
					<div id="wi-preflight-last-checked" style="margin-top:6px;font-size:11px;color:#495057;line-height:1.45;"></div>
					<div class="wi-admin-advanced" style="margin-top:4px;font-size:11px;color:#868e96;line-height:1.45;"><?php esc_html_e( 'Check re-runs all checks and sends one test email to measure mail speed again.', 'webinar-ignition' ); ?></div>
				</div>
			</div>
		</div>
	</div>
	<script>
	(function(){
		var wid = <?php echo (int) $webinar_data->id; ?>;
		var nonce = '<?php echo esc_js( wp_create_nonce( "webinarignition_ajax_nonce" ) ); ?>';
		var ajaxUrl = typeof webinarignition_ajax !== 'undefined' ? webinarignition_ajax.ajaxurl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php');
		var statusColors = { green: '#28a745', yellow: '#ffc107', red: '#dc3545', gray: '#868e96' };
		var statusLabels = { green: '<?php echo esc_js( __( 'Ready', 'webinar-ignition' ) ); ?>', yellow: '<?php echo esc_js( __( 'Check Recommended', 'webinar-ignition' ) ); ?>', red: '<?php echo esc_js( __( 'Action Required', 'webinar-ignition' ) ); ?>', gray: '<?php echo esc_js( __( 'Checking…', 'webinar-ignition' ) ); ?>' };
		var wiPreflightMailConfirmSecs = 60;
			var wiMailTestLastError = '';
		var wiPreflightLastMailPending = 0;
			var wiPreflightKeepMailOpen = false;
		var wiPreflightMailSendabilityGreen = false;
		var wiPreflightAfterMailConfirm = false;
		var wiPreflightLastSpamViewUrl = '';
		var wiPreflightHasRun = false;
		var wiPreflightI18n = {
			pollFailed: '<?php echo esc_js( __( 'Poll failed', 'webinar-ignition' ) ); ?>',
			waitingMailTester: '<?php echo esc_js( __( 'Waiting for Mail-Tester…', 'webinar-ignition' ) ); ?>',
			spamNotAvailable: '<?php echo esc_js( __( 'Spam score not available', 'webinar-ignition' ) ); ?>',
			spamScoreLabel: '<?php echo esc_js( __( 'Spam score:', 'webinar-ignition' ) ); ?>',
			noScoreYet: '<?php echo esc_js( __( 'No score yet', 'webinar-ignition' ) ); ?>',
			networkError: '<?php echo esc_js( __( 'Timeout: mail delivery took too long. Try again in a few minutes.', 'webinar-ignition' ) ); ?>',
			sendingMailTester: '<?php echo esc_js( __( 'Sending test email to Mail-Tester…', 'webinar-ignition' ) ); ?>',
			couldNotStartTest: '<?php echo esc_js( __( 'Could not start test', 'webinar-ignition' ) ); ?>',
			checkingIn: '<?php echo esc_js( __( 'Checking Mail-Tester in', 'webinar-ignition' ) ); ?>',
			mailTestSend: '<?php echo esc_js( __( 'Test mail sending', 'webinar-ignition' ) ); ?>',
			mailTestTitle: '<?php echo esc_js( __( 'Checks if this server can successfully send emails.', 'webinar-ignition' ) ); ?>',
			mailTestSending: '<?php echo esc_js( __( 'Sending test email…', 'webinar-ignition' ) ); ?>',
			mailTestSentTo: '<?php echo esc_js( /* translators: %s: recipient email */ __( 'Email sent to %s', 'webinar-ignition' ) ); ?>',
			mailTestReceived: '<?php echo esc_js( __( 'I received the email', 'webinar-ignition' ) ); ?>',
			mailTestConfirming: '<?php echo esc_js( __( 'Saving…', 'webinar-ignition' ) ); ?>',
			mailTestFailed: '<?php echo esc_js( __( 'Could not send the test email.', 'webinar-ignition' ) ); ?>',
			mailTestConfirmWithin: '<?php echo esc_js( /* translators: %s: time window */ __( 'Confirm within %s', 'webinar-ignition' ) ); ?>',
			mailTestConfirmTimeout: '<?php echo esc_js( __( 'Time\'s up. Did you receive the test mail? Click "I received it" to confirm.', 'webinar-ignition' ) ); ?>',
			openLiveReport: '<?php echo esc_js( __( 'Open live report', 'webinar-ignition' ) ); ?>',
			verifyMailFirst: '<?php echo esc_js( __( 'Please verify email sending first (green) before running a spam test.', 'webinar-ignition' ) ); ?>',
			spamPollTimeout: '<?php echo esc_js( __( 'No score yet. Mail-Tester is still processing. Open the live report or try again in a minute.', 'webinar-ignition' ) ); ?>',
			mailStepsIntro: '<?php echo esc_js( __( 'Mail setup requires three steps.', 'webinar-ignition' ) ); ?>',
			mailStepsSendDone: '<?php echo esc_js( __( 'Step 1: Test mail sending: done.', 'webinar-ignition' ) ); ?>',
			mailStepsQualityNext: '<?php echo esc_js( __( 'Step 2: Email quality check: run the check below.', 'webinar-ignition' ) ); ?>',
			mailStepsSpeedNext: '<?php echo esc_js( __( 'Step 3: Email speed check: run the check below.', 'webinar-ignition' ) ); ?>',
			cronVerify: '<?php echo esc_js( __( 'Check server cron', 'webinar-ignition' ) ); ?>',
			cronVerifyActive: '<?php echo esc_js( __( 'Checking server cron…', 'webinar-ignition' ) ); ?>',
			cronVerifyFailed: '<?php echo esc_js( __( 'Could not start server cron check.', 'webinar-ignition' ) ); ?>',
			cronEnableWi: '<?php echo esc_js( __( 'Enable WI 1-min cron', 'webinar-ignition' ) ); ?>',
			cronHostSetup: '<?php echo esc_js( __( 'Host cron setup', 'webinar-ignition' ) ); ?>',
			cronDriverLabel: '<?php echo esc_js( __( 'Use for WI mail timing', 'webinar-ignition' ) ); ?>'
		};
		function wiPreflightStatusIcon(status) {
			var map = { green: 'dashicons-yes-alt', yellow: 'dashicons-warning', red: 'dashicons-dismiss', gray: 'dashicons-clock' };
			var cls = map[status] || map.gray;
			return '<span class="wi-preflight-status-icon dashicons ' + cls + '" aria-hidden="true"></span>';
		}
		function wiPreflightSetLineStatusIcon(el, status) {
			if (!el) { return; }
			var icon = el.querySelector('.wi-preflight-status-icon');
			if (icon) {
				icon.classList.remove('dashicons-yes-alt', 'dashicons-warning', 'dashicons-dismiss', 'dashicons-clock');
				var map = { green: 'dashicons-yes-alt', yellow: 'dashicons-warning', red: 'dashicons-dismiss', gray: 'dashicons-clock' };
				icon.classList.add(map[status] || map.gray);
				return;
			}
			var slot = el.querySelector('.wi-preflight-item-line__icon');
			if (slot) { slot.innerHTML = wiPreflightStatusIcon(status); }
		}
		var wiPreflightCronVerifyTimer = null;
		var wiPreflightBounceVerifyTimer = null;
		var wiPreflightCronVerifyTickTimer = null;
		var wiPreflightCronVerifyStartedAt = 0;
		var wiPreflightCronVerifyMaxSec = 360;
		var wiPreflightCronDetailsOpen = false;
		var wiPreflightKeepCronSettingsOpen = false;
		var wiPreflightSavedOpen = { groups: {}, itemDetails: {} };

		function wiPreflightCaptureOpenState() {
			var box = document.getElementById('wi-preflight-items');
			if (!box) { return; }
			box.querySelectorAll('details.wi-preflight-group[data-wi-group-id]').forEach(function(el) {
				wiPreflightSavedOpen.groups[el.getAttribute('data-wi-group-id')] = el.open;
			});
			box.querySelectorAll('details[data-wi-detail-key]').forEach(function(el) {
				wiPreflightSavedOpen.itemDetails[el.getAttribute('data-wi-detail-key')] = el.open;
			});
		}

		function wiPreflightKeepSettingsOpen(groupId) {
			groupId = groupId || 'mail_system';
			wiPreflightKeepMailOpen = true;
			wiPreflightKeepCronSettingsOpen = true;
			wiPreflightCronDetailsOpen = true;
			wiPreflightSavedOpen.groups[groupId] = true;
			if (groupId === 'mail_system') {
				wiPreflightSavedOpen.itemDetails.mail_server_cron = true;
			}
		}

		function wiPreflightCronKeepSettingsOpen() {
			wiPreflightKeepSettingsOpen('mail_system');
		}


		function wiMailTestResumeCountdown() {
			if (!wiPreflightLastMailPending || wiPreflightLastMailPending <= 0) return;
			var wraps = document.querySelectorAll('.wi-mailtest-wrap');
			if (!wraps.length) return;
			var wrap = wraps[0];
			var confirmBtn = wrap.querySelector('.wi-mailtest-confirm');
			var statusEl = wrap.querySelector('.wi-mailtest-status');
			if (confirmBtn) confirmBtn.style.display = '';
			wiMailTestCountdown(wiPreflightLastMailPending, statusEl, function(){ runCheck(false); });
		}


		function wiSetupChecklistApplyPreflightSave(done) {
			var box = document.getElementById('wi-setup-checklist');
			if (!box) {
				return;
			}
			var webinarId = box.getAttribute('data-webinar-id');
			var nonce = box.getAttribute('data-nonce');
			var ajaxUrl = typeof webinarignition_ajax !== 'undefined' ? webinarignition_ajax.ajaxurl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php');
			if (!webinarId || !nonce || typeof jQuery === 'undefined') {
				return;
			}
			jQuery.post(ajaxUrl, {
				action: 'wi_setup_checklist_save',
				webinar_id: webinarId,
				step_id: 'preflight',
				done: done ? 1 : 0,
				nonce: nonce
			}).done(function (resp) {
				if (typeof window.wiSetupChecklistSyncFromDom === 'function') {
					window.wiSetupChecklistSyncFromDom();
				}
			});
		}
		function wiSetupChecklistApplyPreflightDom(row, isOver) {
			var cb = row.querySelector('.wi-setup-checklist__checkbox');
			if (cb) {
				window.wiPreflightAutoSyncing = true;
				cb.checked = isOver;
				cb.disabled = !isOver;
				window.wiPreflightAutoSyncing = false;
			}
			row.classList.remove('is-auto-done');
			row.classList.toggle('is-done', isOver);
			var body = row.querySelector('.wi-setup-checklist__body');
			var autoBadge = body ? body.querySelector('.wi-setup-checklist__badge--auto') : null;
			if (autoBadge) {
				autoBadge.parentNode.removeChild(autoBadge);
			}
		}
		function wiSetupChecklistSyncPreflightScore(score) {
			if (typeof score !== 'number' || isNaN(score)) {
				return;
			}
			var pctEl = document.getElementById('wi-setup-preflight-pct');
			var threshold = 90;
			if (pctEl) {
				pctEl.textContent = score + '%';
				var th = parseInt(pctEl.getAttribute('data-wi-preflight-threshold'), 10);
				if (!isNaN(th)) { threshold = th; }
			}
			var row = document.querySelector('[data-wi-setup-step="preflight"]');
			if (!row) {
				return;
			}
			var isOver = score > threshold;
			var newState = isOver ? 'over' : 'under';
			var lastState = row.getAttribute('data-wi-preflight-auto-state') || '';
			wiSetupChecklistApplyPreflightDom(row, isOver);
			if (newState === lastState) {
				if (typeof window.wiSetupChecklistSyncFromDom === 'function') {
					window.wiSetupChecklistSyncFromDom();
				}
				return;
			}
			row.setAttribute('data-wi-preflight-auto-state', newState);
			wiSetupChecklistApplyPreflightSave(isOver);
			if (typeof window.wiSetupChecklistSyncFromDom === 'function') {
				window.wiSetupChecklistSyncFromDom();
			}
		}

		function runCheck(force) {
			wiPreflightCaptureOpenState();
			var btn = document.getElementById('wi-preflight-refresh');
			if (btn) btn.disabled = true;

			var fd = new FormData();
			fd.append('action', 'wi_preflight_check');
			fd.append('security', nonce);
			fd.append('webinar_id', wid);
			if (force) fd.append('force', '1');

			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
				if (!resp.success) return;
					var d = resp.data;
					if (typeof d.mail_test_confirm_seconds === 'number') {
						wiPreflightMailConfirmSecs = d.mail_test_confirm_seconds;
					}
					if (typeof d.mail_test_pending_seconds === 'number') {
						wiPreflightLastMailPending = d.mail_test_pending_seconds;
					}
					// Update gauge
					var arc = document.getElementById('wi-preflight-arc');
					var scoreEl = document.getElementById('wi-preflight-score');
					var badge = document.getElementById('wi-preflight-badge');
					var dash = (d.score / 100) * 97.4;
					if (arc) { arc.style.strokeDasharray = dash + ' 97.4'; arc.style.stroke = statusColors[d.overall] || '#adb5bd'; }
					if (scoreEl) { scoreEl.textContent = d.score + '%'; scoreEl.style.color = statusColors[d.overall] || '#495057'; }
					if (badge) { badge.textContent = statusLabels[d.overall] || d.overall; badge.style.background = statusColors[d.overall] || '#e9ecef'; badge.style.color = d.overall === 'yellow' ? '#856404' : '#fff'; }
					if (typeof d.score === 'number') { wiSetupChecklistSyncPreflightScore(d.score); }
					// Items
					function wiPreflightEsc(s){
						return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
							return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
						});
					}
										function wiPreflightGroupSummaryHtml(g) {
							var parts = [];
							if (g.redCount > 0) { parts.push(g.redCount + wiPreflightStatusIcon('red')); }
							if (g.yellowCount > 0) { parts.push(g.yellowCount + wiPreflightStatusIcon('yellow')); }
							parts.push(String(g.items.length));
							return wiPreflightEsc(g.label) + ' (' + parts.join('|') + ')';
						}
										function wiPreflightRenderGrouped(items) {
						var groups = {};
						(items || []).forEach(function(item) {
							var gid = item.group || 'mail_system';
							if (!groups[gid]) {
								groups[gid] = { label: item.group_label || gid, order: item.group_order || 99, items: [], redCount: 0, yellowCount: 0 };
							}
							if (item.status === 'red') { groups[gid].redCount++; }
							else if (item.status === 'yellow') { groups[gid].yellowCount++; }
							groups[gid].items.push(item);
						});
						Object.keys(groups).forEach(function(gid) {
							groups[gid].collapsed = groups[gid].redCount === 0;
							if (wiPreflightSavedOpen.groups[gid]) { groups[gid].collapsed = false; }
							if (wiPreflightKeepMailOpen && gid === 'mail_system') { groups[gid].collapsed = false; }
							if (wiPreflightKeepCronSettingsOpen && gid === 'mail_system') { groups[gid].collapsed = false; }
						});
						var sorted = Object.keys(groups).sort(function(a, b) { return (groups[a].order || 99) - (groups[b].order || 99); });
						var html = '';
						sorted.forEach(function(gid) {
							var g = groups[gid];
							html += '<details class="wi-preflight-group" data-wi-group-id="' + wiPreflightEsc(gid) + '" style="margin:0 0 10px;"' + (g.collapsed ? '' : ' open') + '>';
							html += '<summary style="cursor:pointer;font-weight:600;font-size:14px;color:#343a40;">' + wiPreflightGroupSummaryHtml(g) + '</summary>';
							html += '<div style="display:block;margin-top:6px;padding-left:4px;">';
							g.items.forEach(function(item) {
								var body = item.message_html || wiPreflightEsc(item.message);
								if (item.key === 'mail_server_cron' && item.cron_verify_active) {
									var hintHtml = '';
									if (item.message_html) {
										var hintIdx = item.message_html.indexOf('<span class="wi-preflight-info-tip"');
										if (hintIdx !== -1) { hintHtml = item.message_html.substring(hintIdx); }
									}
									body = '<span class="wi-cron-verify-status">' + wiPreflightEsc(item.message) + '</span>' + hintHtml;
								}
								if (item.key === 'spam_score' && item.message_html) {
									body = item.message_html;
								} else if (item.key === 'spam_score' && item.view_url && item.tested_label) {
									body = wiPreflightEsc(item.score_label || item.message.split(' — ')[0] || '') + ' — <a href="' + wiPreflightEsc(item.view_url) + '" target="_blank" rel="noopener noreferrer">' + wiPreflightEsc(item.tested_label) + '</a>';
								}
								var _lineStyle = 'margin-bottom:6px;font-size:14px;line-height:1.6;' + (item.grayed ? 'opacity:0.5;' : '');
								var line = '<div class="wi-preflight-item-line" style="' + _lineStyle + '"><span class="wi-preflight-item-line__icon">' + wiPreflightStatusIcon(item.status) + '</span><span class="wi-preflight-item-line__body">' + body;
								if (item.action_url) {
									var _lbl = item.action_label || item.action || '<?php echo esc_js( __( 'Open', 'webinar-ignition' ) ); ?>';
									line += ' <a href="' + wiPreflightEsc(item.action_url) + '" target="_blank" rel="noopener noreferrer">' + wiPreflightEsc(_lbl) + '</a>';
								}
								if (item.action_url_2) {
									var _lbl2 = item.action_label_2 || '<?php echo esc_js( __( 'More info', 'webinar-ignition' ) ); ?>';
									line += ' | <a href="' + wiPreflightEsc(item.action_url_2) + '" target="_blank" rel="noopener noreferrer">' + wiPreflightEsc(_lbl2) + '</a>';
								}
								if (item.mail_test) {
									line += '<div class="wi-mailtest-wrap" style="margin:6px 0 0;">';
									line += '<button type="button" class="button button-small wi-mailtest-send" title="' + wiPreflightEsc(wiPreflightI18n.mailTestTitle) + '" style="font-size:11px;">' + wiPreflightEsc(wiPreflightI18n.mailTestSend) + '</button>';
									line += '<button type="button" class="button button-small wi-mailtest-confirm" style="font-size:11px;margin-left:6px;display:none;">' + wiPreflightEsc(wiPreflightI18n.mailTestReceived) + '</button>';
									line += '<div class="wi-mailtest-sent-to" style="display:none;margin-top:6px;font-size:11px;font-weight:600;color:#1d2327;"></div>';
									line += '<div class="wi-mailtest-status" style="margin-top:4px;font-size:11px;color:#495057;"></div>';
									line += '</div>';
								}
								if (item.cron_verify) {
									var _cvDisabled = item.cron_verify_active ? ' disabled' : '';
									line += ' <button type="button" class="button button-small wi-cron-verify"' + _cvDisabled + ' style="font-size:11px;margin-left:6px;">' + wiPreflightEsc(item.cron_verify_active ? wiPreflightI18n.cronVerifyActive : wiPreflightI18n.cronVerify) + '</button>';
								}
								if (item.cron_enable_wi) {
									line += ' <button type="button" class="button button-small wi-cron-enable-wi" style="font-size:11px;margin-left:6px;">' + wiPreflightEsc(wiPreflightI18n.cronEnableWi) + '</button>';
								}
								if (item.cron_triggers && item.cron_triggers.length) {
									line += '<div class="wi-cron-triggers" style="margin:6px 0 0 22px;font-size:11px;line-height:1.55;color:#495057;">';
									item.cron_triggers.forEach(function(tr) {
										line += '<div class="wi-preflight-item-line wi-preflight-item-line--sub" style="margin-bottom:2px;"><span class="wi-preflight-item-line__icon">' + wiPreflightStatusIcon(tr.status || 'green') + '</span><span class="wi-preflight-item-line__body"><strong>' + wiPreflightEsc(tr.label) + ':</strong> ' + wiPreflightEsc(tr.text) + '</span></div>';
									});
									if (item.cron_trigger_note) {
										line += '<div style="margin-top:4px;color:#868e96;">' + wiPreflightEsc(item.cron_trigger_note) + '</div>';
									}
									line += '</div>';
								}
								if (item.cron_driver_switch && item.cron_driver_switch.options && item.cron_driver_switch.options.length) {
									line += '<div class="wi-cron-driver-switch" style="margin:8px 0 0 22px;font-size:11px;color:#495057;">';
									line += wiPreflightEsc(item.cron_driver_switch.label || wiPreflightI18n.cronDriverLabel) + ': ';
									line += '<select class="wi-cron-driver-select" style="font-size:11px;max-width:100%;margin-top:4px;display:block;">';
									item.cron_driver_switch.options.forEach(function(opt) {
										var optLabel = opt.label + ' — ' + (opt.speed || '');
										line += '<option value="' + wiPreflightEsc(opt.value) + '"' + (item.cron_driver_switch.current === opt.value ? ' selected' : '') + '>' + wiPreflightEsc(optLabel) + '</option>';
									});
									line += '</select></div>';
								}
								if (item.cron_visitor_trigger) {
									var cvt = item.cron_visitor_trigger;
									var cvtMode = cvt.mode || (cvt.eligible || cvt.value === 'off' ? 'ready' : 'no_timer');
									line += '<div class="wi-cron-visitor-trigger" style="margin:8px 0 0 22px;font-size:11px;color:#495057;">';
									if (cvtMode === 'almost') {
										// Timer ist da, Schwelle fehlt: Schalter gesperrt, Adresse zum Kopieren anbieten.
										line += '<label style="display:flex;align-items:flex-start;gap:6px;cursor:default;">';
										line += '<input type="checkbox" class="wi-cron-visitor-trigger-toggle" style="margin-top:2px;"' + (cvt.value === 'off' ? ' checked' : '') + ' disabled>';
										line += '<span><strong>' + wiPreflightEsc(cvt.label) + '</strong></span>';
										line += '</label>';
										if (cvt.locked_note) {
											line += '<div style="margin-top:4px;">' + wiPreflightEsc(cvt.locked_note) + '</div>';
										}
										if (cvt.copy_line) {
											line += '<div style="margin-top:6px;">' + wiPreflightEsc(cvt.copy_line) + '</div>';
										}
										if (cvt.cron_url) {
											line += '<div class="wi-cron-visitor-copy-row" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:4px;">';
											line += '<code class="wi-cron-visitor-copy-url" style="font-size:10px;line-height:1.45;color:#1d2327;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;padding:2px 4px;word-break:break-all;">' + wiPreflightEsc(cvt.cron_url) + '</code>';
											line += '<button type="button" class="button button-small wi-cron-visitor-copy" data-copy-label="' + wiPreflightEsc(cvt.copy_button || '') + '" data-copy-done="' + wiPreflightEsc(cvt.copy_done || '') + '" style="font-size:11px;">' + wiPreflightEsc(cvt.copy_button || '') + '</button>';
											line += '</div>';
										}
									} else if (cvtMode === 'no_timer') {
										// Kein Timer auf dem Server: eine Checkbox waere sinnlos, nur die zwei Saetze.
										// Mit DISABLE_WP_CRON liefert der Server statt der Besuchs-Saetze die
										// Warnung, dass gerade nichts rausgeht.
										if (cvt.no_timer_blocked_note) {
											line += '<div>' + wiPreflightEsc(cvt.no_timer_blocked_note) + '</div>';
										}
										if (cvt.no_timer_blocked_action) {
											line += '<div style="margin-top:4px;">' + wiPreflightEsc(cvt.no_timer_blocked_action) + '</div>';
										}
										if (cvt.no_timer_note) {
											line += '<div>' + wiPreflightEsc(cvt.no_timer_note) + '</div>';
										}
										if (cvt.no_timer_action) {
											line += '<div style="margin-top:4px;">' + wiPreflightEsc(cvt.no_timer_action) + '</div>';
										}
									} else {
										line += '<label style="display:flex;align-items:flex-start;gap:6px;cursor:pointer;">';
										var cvtDisabled = ( ! cvt.eligible && cvt.value !== 'off' ) ? ' disabled' : '';
										line += '<input type="checkbox" class="wi-cron-visitor-trigger-toggle" style="margin-top:2px;"' + (cvt.value === 'off' ? ' checked' : '') + cvtDisabled + '>';
										// Der Hinweis kommt nur beim gesetzten Haken, sonst bliebe hier eine leere Zeile.
										var cvtHint = cvt.hint ? '<br>' + wiPreflightEsc(cvt.hint) : '';
										line += '<span><strong>' + wiPreflightEsc(cvt.label) + '</strong>' + cvtHint + '</span>';
										line += '</label>';
										if (cvt.value === 'off' && cvt.off_note) {
											line += '<div style="margin-top:4px;font-size:10px;">' + wiPreflightEsc(cvt.off_note) + '</div>';
										}
									}
									if (cvt.autorevert_note) {
										line += '<div style="margin-top:4px;color:#b45309;">' + wiPreflightEsc(cvt.autorevert_note) + '</div>';
									}
									line += '</div>';
								}
								if (item.cron_host_examples && item.cron_host_examples.length) {
									line += '<details style="margin:4px 0 0 22px;"><summary style="cursor:pointer;font-size:11px;color:#495057;">' + wiPreflightEsc(wiPreflightI18n.cronHostSetup) + '</summary>';
									line += '<div class="wi-cron-host-examples" style="margin-top:6px;">';
									item.cron_host_examples.forEach(function(ex) {
										line += '<div class="wi-cron-host-example" style="margin-bottom:4px;padding:6px 8px;background:#f6f7f7;border:1px solid #dcdcde;border-radius:3px;">';
										line += '<div style="font-size:10px;font-weight:600;color:#868e96;margin-bottom:2px;">' + wiPreflightEsc(ex.label) + '</div>';
										line += '<code style="display:block;font-size:10px;line-height:1.45;color:#1d2327;white-space:pre-wrap;word-break:break-all;">' + wiPreflightEsc(ex.line) + '</code>';
										line += '</div>';
									});
									line += '</div></details>';
								}
								if (item.tests_remaining > 0 && item.bad_score_steps && item.bad_score_steps.length) {
									line += '<ol style="margin:6px 0 0 20px;font-size:11px;color:#495057;">';
									item.bad_score_steps.forEach(function(step, idx) {
										if (idx < item.tests_remaining) { line += '<li>' + wiPreflightEsc(step) + '</li>'; }
									});
									line += '</ol>';
								}
								if (item.details) {
									var detailKey = item.key || '';
									var detailWasOpen = wiPreflightSavedOpen.itemDetails[detailKey] || false;
									if (item.key === 'mail_server_cron') {
										var cronDetailsOpen = (item.cron_verify_active || wiPreflightCronDetailsOpen || wiPreflightKeepCronSettingsOpen || detailWasOpen) ? ' open' : '';
										line += '<details data-wi-detail-key="' + wiPreflightEsc(detailKey) + '"' + cronDetailsOpen + ' style="margin:4px 0 0 18px;"><summary style="cursor:pointer;font-size:11px;color:#495057;">' + wiPreflightEsc('<?php echo esc_js( __( 'Technical details', 'webinar-ignition' ) ); ?>') + '</summary>';
										line += '<div style="margin:4px 0 0;font-size:11px;line-height:1.5;color:#495057;">';
										item.details.split('\n').forEach(function(dl){
											if (dl) { line += '<div>' + wiPreflightEsc(dl) + '</div>'; }
										});
										line += '</div></details>';
									} else {
										line += '<details data-wi-detail-key="' + wiPreflightEsc(detailKey) + '"' + (detailWasOpen ? ' open' : '') + ' style="margin:4px 0 0 18px;"><summary style="cursor:pointer;">' + wiPreflightEsc('<?php echo esc_js( __( 'Technical details', 'webinar-ignition' ) ); ?>') + '</summary><pre style="white-space:pre-wrap;margin:6px 0 0;font-size:11px;">' + wiPreflightEsc(item.details) + '</pre></details>';
									}
								}
								line += '</span></div>';
								html += line;
							});
							html += '</div></details>';
						});
						return html;
					}
					if (d.items) {
						d.items.forEach(function(item) {
							if (item.key === 'mail_server_cron' && item.cron_verify_active) {
								wiPreflightKeepSettingsOpen('mail_system');
								var startedMs = item.verify_started_at ? (item.verify_started_at * 1000) : (Date.now() - ((item.verify_elapsed || 0) * 1000));
								wiPreflightCronVerifyStartTick(startedMs, item.verify_max || 360);
								wiPreflightCronVerifyResume(5000);
							}
							if (item.key === 'mail_sendability' && item.health_key && (item.health_key === 'needs_retest_from_changed')) {
								wiPreflightKeepSettingsOpen('mail_system');
							}
							if (item.key === 'spam_score' && item.status === 'red' && (item.value == null || item.value === '')) {
								wiPreflightKeepSettingsOpen('mail_system');
							}
							if (item.key === 'bounce_management' && item.is_verifying) {
								wiPreflightKeepSettingsOpen('mail_system');
								if (wiPreflightBounceVerifyTimer) {
									clearTimeout(wiPreflightBounceVerifyTimer);
								}
								wiPreflightBounceVerifyTimer = setTimeout(function(){ runCheck(false); }, 5000);
							} else if (item.key === 'bounce_management') {
								if (wiPreflightBounceVerifyTimer) {
									clearTimeout(wiPreflightBounceVerifyTimer);
									wiPreflightBounceVerifyTimer = null;
								}
							}
						});
					}
					var container = document.getElementById('wi-preflight-items');
					if (container && d.items) {
						container.innerHTML = wiPreflightRenderGrouped(d.items);
						wiPreflightSyncSpamStatusFromItems(d.items);
					wiPreflightSyncSpamButtonFromItems(d.items);
						wiPreflightMaybeGuideToQualityCheck(d.items);
						wiPreflightKeepMailOpen = false;
						wiMailTestResumeCountdown();
										}
						if (wiMailTestLastError) {
							var statusSpan = document.querySelector('#wi-preflight-items .wi-mailtest-status');
							if (statusSpan) statusSpan.textContent = wiMailTestLastError;
							wiMailTestLastError = '';
						}
					var lastEl = document.getElementById('wi-preflight-last-checked');
					if (lastEl && d.mail_benchmark_last_checked_human) {
						lastEl.textContent = d.mail_benchmark_last_checked_human;
					}
					if (btn) btn.disabled = false;
				})
				.catch(function(){ if (btn) btn.disabled = false; });
		}

		function wiPreflightTabVisible() {
			var tab = document.getElementById('tab1');
			return !tab || window.getComputedStyle(tab).display !== 'none';
		}

		function wiPreflightRunOnce(force) {
			if (!force && wiPreflightHasRun) { return; }
			if (!force && !wiPreflightTabVisible()) { return; }
			wiPreflightHasRun = true;
			runCheck(!!force);
		}


		function wiPreflightSpamNeedsQualityCheck(items) {
			if (!items || !items.length) { return true; }
			var spamItem = null;
			items.forEach(function(item) {
				if (item.key === 'spam_score') { spamItem = item; }
			});
			if (!spamItem || spamItem.grayed) { return false; }
			if (spamItem.value != null && spamItem.status === 'green') { return false; }
			return true;
		}

		function wiPreflightShowMailStepsNotice() {
			var notice = document.getElementById('wi-preflight-mail-steps-notice');
			if (!notice) { return; }
			notice.innerHTML = wiPreflightEsc(wiPreflightI18n.mailStepsIntro) + '<br>' + wiPreflightEsc(wiPreflightI18n.mailStepsSendDone) + '<br>' + wiPreflightEsc(wiPreflightI18n.mailStepsQualityNext) + '<br>' + wiPreflightEsc(wiPreflightI18n.mailStepsSpeedNext);
			notice.style.display = 'block';
		}

		function wiPreflightScrollToQualityCheck() {
			var col = document.querySelector('.wi-preflight-actions__col--spam');
			var target = col || document.getElementById('wi-preflight-spam-score');
			if (!target) { return; }
			target.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}

		function wiPreflightMaybeGuideToQualityCheck(items) {
			if (!wiPreflightAfterMailConfirm) { return; }
			wiPreflightAfterMailConfirm = false;
			if (!wiPreflightMailSendabilityGreen || !wiPreflightSpamNeedsQualityCheck(items)) { return; }
			wiPreflightShowMailStepsNotice();
			setTimeout(function(){ wiPreflightScrollToQualityCheck(); }, 350);
		}

		function setSpamStatus(msg, show) {
			var el = document.getElementById('wi-preflight-spam-status');
			if (!el) return;
			if (show) { el.style.display = 'block'; el.textContent = msg; }
			else { el.style.display = 'none'; el.textContent = ''; }
		}



		function wiPreflightSyncSpamButtonFromItems(items) {
			var mailGreen = false;
			var spamGrayed = false;
			if (items && items.length) {
				items.forEach(function(item) {
					if (item.key === 'mail_sendability' && item.status === 'green') {
						mailGreen = true;
					}
					if (item.key === 'spam_score' && item.grayed) {
						spamGrayed = true;
					}
					if (item.key === 'spam_score' && item.view_url) {
						wiPreflightLastSpamViewUrl = item.view_url;
					}
				});
			}
			wiPreflightMailSendabilityGreen = mailGreen && !spamGrayed;
			var sb = document.getElementById('wi-preflight-spam-score');
			if (!sb) { return; }
			if (wiPreflightMailSendabilityGreen) {
				sb.disabled = false;
				sb.title = '';
			} else {
				sb.disabled = true;
				sb.title = wiPreflightI18n.verifyMailFirst;
			}
		}

		function wiPreflightSyncSpamStatusFromItems(items) {
			if (!items || !items.length) { return; }
			items.forEach(function(item) {
				if (item.key !== 'spam_score') { return; }
				if (wiSpamStatusLocked) { wiSpamStatusLocked = false; return; }
				if (item.message_html && (item.value || item.score_label)) {
					setSpamStatusHtml(item.message_html, true);
				} else if (item.score_label || item.message) {
					setSpamStatus(item.score_label || item.message, true);
				}
			});
		}

		function setSpamStatusHtml(html, show) {
			var el = document.getElementById('wi-preflight-spam-status');
			if (!el) return;
			if (show) { el.style.display = 'block'; el.innerHTML = html; }
			else { el.style.display = 'none'; el.innerHTML = ''; }
		}

		var wiMtPollMaxAttempts = 10;
		var wiSpamPollDone = false;
		var wiSpamStatusLocked = false;
		function wiPreflightEsc(s){
			return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
				return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]);
			});
		}
		var wiMtPollDelays = [15, 15, 15, 20, 20, 20, 30, 30, 30, 30];
		function wiMtPollDelaySeconds(attempt) {
			attempt = attempt || 0;
			if (attempt < 0) {
				return 30;
			}
			if (attempt >= wiMtPollDelays.length) {
				return wiMtPollDelays[wiMtPollDelays.length - 1];
			}
			return wiMtPollDelays[attempt];
		}

		var wiSpamTimer = null;
		function wiSpamCountdown(seconds, cb) {
			if (wiSpamTimer) { clearInterval(wiSpamTimer); wiSpamTimer = null; }
			var left = seconds;
			setSpamStatus(wiPreflightI18n.checkingIn + ' ' + left + 's…', true);
			wiSpamTimer = setInterval(function(){
				left -= 1;
				if (left <= 0) {
					clearInterval(wiSpamTimer); wiSpamTimer = null;
					setSpamStatus(wiPreflightI18n.waitingMailTester, true);
					cb();
					return;
				}
				setSpamStatus(wiPreflightI18n.checkingIn + ' ' + left + 's…', true);
			}, 1000);
		}

		function wiSpamStopCountdown() {
			if (wiSpamTimer) { clearInterval(wiSpamTimer); wiSpamTimer = null; }
		}

		function pollSpamScore(slug, attempt) {
			attempt = attempt || 0;
			var fd = new FormData();
			fd.append('action', 'wi_preflight_spam_score_poll');
			fd.append('security', nonce);
			fd.append('webinar_id', wid);
			if (slug) fd.append('slug', slug);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success) {
						wiSpamStopCountdown();
						setSpamStatus(resp.data && resp.data.message ? resp.data.message : wiPreflightI18n.pollFailed, true);
						var sb = document.getElementById('wi-preflight-spam-score');
						if (sb) sb.disabled = !wiPreflightMailSendabilityGreen;
						return;
					}
					var d = resp.data;
					if (d.status === 'pending') {
						if (attempt < wiMtPollMaxAttempts) {
							wiSpamCountdown(wiMtPollDelaySeconds(attempt), function(){ pollSpamScore(slug, attempt + 1); });
							return;
						}
						wiSpamStopCountdown();
						var timeoutLine = wiPreflightI18n.spamPollTimeout;
						var reportUrl = d.view_url || wiPreflightLastSpamViewUrl;
						if (reportUrl) {
							timeoutLine += ' <a href="' + wiPreflightEsc(reportUrl) + '" target="_blank" rel="noopener noreferrer">' + wiPreflightEsc(wiPreflightI18n.openLiveReport) + '</a>';
						}
						setSpamStatusHtml(timeoutLine, true);
						runCheck(false);
						var sbPending = document.getElementById('wi-preflight-spam-score');
						if (sbPending) { sbPending.disabled = !wiPreflightMailSendabilityGreen; }
						return;
					}
					wiSpamStopCountdown();
					if (d.status === 'unavailable' || d.valid_score === false) {
						setSpamStatus(d.message || wiPreflightI18n.spamNotAvailable, true);
						runCheck(false);
					} else if (d.status === 'complete' && d.score != null) {
						wiSpamPollDone = true;
						wiSpamStatusLocked = true;
						var reportLbl = wiPreflightI18n.openLiveReport;
						var spamLine = wiPreflightI18n.spamScoreLabel + ' ' + wiPreflightEsc(String(d.score)) + '/10';
						if (d.view_url) {
							spamLine += ' — <a href="' + wiPreflightEsc(d.view_url) + '" target="_blank" rel="noopener noreferrer">' + wiPreflightEsc(reportLbl) + '</a>';
						}
						setSpamStatusHtml(spamLine, true);
						runCheck(false);
					} else {
						setSpamStatus(d.message || wiPreflightI18n.noScoreYet, true);
						runCheck(false);
					}
					var sb = document.getElementById('wi-preflight-spam-score');
					if (sb) sb.disabled = !wiPreflightMailSendabilityGreen;
				})
				.catch(function(){
					if (!wiSpamPollDone && attempt < wiMtPollMaxAttempts) {
						wiSpamCountdown(wiMtPollDelaySeconds(attempt), function(){ pollSpamScore(slug, attempt + 1); });
						return;
					}
					wiSpamStopCountdown();
					if (!wiSpamPollDone) {
						setSpamStatus(wiPreflightI18n.networkError, true);
						runCheck(false);
					}
					var sb = document.getElementById('wi-preflight-spam-score');
					if (sb) sb.disabled = !wiPreflightMailSendabilityGreen;
				});
		}

		function runSpamScore() {
			wiSpamPollDone = false;
			wiSpamStatusLocked = false;
			wiPreflightKeepSettingsOpen('mail_system');
			var sb = document.getElementById('wi-preflight-spam-score');
			if (!wiPreflightMailSendabilityGreen) {
				setSpamStatus(wiPreflightI18n.verifyMailFirst, true);
				return;
			}
			if (sb) sb.disabled = true;
			setSpamStatus(wiPreflightI18n.sendingMailTester, true);
			var fd = new FormData();
			fd.append('action', 'wi_preflight_spam_score_start');
			fd.append('security', nonce);
			fd.append('webinar_id', wid);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success) {
						setSpamStatus((resp.data && resp.data.message) ? resp.data.message : wiPreflightI18n.couldNotStartTest, true);
						if (sb) sb.disabled = !wiPreflightMailSendabilityGreen;
						return;
					}
					wiSpamCountdown(25, function(){ pollSpamScore(resp.data.slug || '', 0); });
				})
				.catch(function(){
					setSpamStatus(wiPreflightI18n.networkError, true);
					if (sb) sb.disabled = !wiPreflightMailSendabilityGreen;
				});
		}

		function wiMailTestShowSentTo(wrap, sentTo) {
			var sentEl = wrap ? wrap.querySelector('.wi-mailtest-sent-to') : null;
			if (!sentEl) { return; }
			if (sentTo) {
				sentEl.textContent = wiPreflightI18n.mailTestSentTo.replace('%s', sentTo);
				sentEl.style.display = 'block';
			} else {
				sentEl.textContent = '';
				sentEl.style.display = 'none';
			}
		}

		var wiMailTestCountdownTimer = null;

		function wiMailTestCountdown(seconds, statusEl, onDone) {
			if (wiMailTestCountdownTimer) {
				clearInterval(wiMailTestCountdownTimer);
				wiMailTestCountdownTimer = null;
			}
			var left = Math.max(0, parseInt(seconds, 10) || 0);
			function tick() {
				if (!statusEl) return;
				if (left <= 0) {
					clearInterval(wiMailTestCountdownTimer);
					wiMailTestCountdownTimer = null;
					statusEl.textContent = wiPreflightI18n.mailTestConfirmTimeout;
					if (onDone) onDone();
					return;
				}
				var m = Math.floor(left / 60);
				var s = left % 60;
				var label = (m > 0 ? m + ':' : '') + (s < 10 && m > 0 ? '0' : '') + s;
				statusEl.textContent = wiPreflightI18n.mailTestConfirmWithin.replace('%s', label);
				left--;
			}
			tick();
			wiMailTestCountdownTimer = setInterval(tick, 1000);
		}

		function wiMailTestSend(wrap) {
			wiPreflightKeepSettingsOpen('mail_system');
			var sendBtn = wrap.querySelector('.wi-mailtest-send');
			var confirmBtn = wrap.querySelector('.wi-mailtest-confirm');
			var statusEl = wrap.querySelector('.wi-mailtest-status');
			if (sendBtn) sendBtn.disabled = true;
			if (statusEl) statusEl.textContent = wiPreflightI18n.mailTestSending;
			var fd = new FormData();
			fd.append('action', 'wi_preflight_mail_test_send');
			fd.append('security', nonce);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (sendBtn) sendBtn.disabled = false;
					if (!resp.success) {
						var errMsg = (resp.data && resp.data.message) ? resp.data.message : wiPreflightI18n.mailTestFailed;
						wiMailTestShowSentTo(wrap, '');
						if (statusEl) statusEl.textContent = errMsg;
						wiMailTestLastError = errMsg;
	
						runCheck(false);
						return;
					}
					wiMailTestShowSentTo(wrap, (resp.data && resp.data.sent_to) ? resp.data.sent_to : '');
					if (statusEl) statusEl.textContent = '';
					if (confirmBtn) confirmBtn.style.display = '';
					var secs = (typeof wiPreflightLastMailPending === 'number' && wiPreflightLastMailPending > 0)
						? wiPreflightLastMailPending
						: (typeof wiPreflightMailConfirmSecs === 'number' ? wiPreflightMailConfirmSecs : 60);
					wiMailTestCountdown(secs, statusEl, function(){ runCheck(false); });
				})
				.catch(function(){
					if (sendBtn) sendBtn.disabled = false;
					wiMailTestLastError = wiPreflightI18n.mailTestFailed;
					if (statusEl) statusEl.textContent = wiPreflightI18n.mailTestFailed;
					runCheck(false);
				});
		}

		function wiMailTestConfirm(wrap) {
			var confirmBtn = wrap.querySelector('.wi-mailtest-confirm');
			var statusEl = wrap.querySelector('.wi-mailtest-status');
			if (confirmBtn) confirmBtn.disabled = true;
			if (statusEl) statusEl.textContent = wiPreflightI18n.mailTestConfirming;
			var fd = new FormData();
			fd.append('action', 'wi_preflight_mail_test_confirm');
			fd.append('security', nonce);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(){
					wiPreflightAfterMailConfirm = true;
					wiPreflightKeepSettingsOpen('mail_system');
					var mailGroup = document.querySelector('#wi-preflight-items .wi-preflight-group');
					var allGroups = document.querySelectorAll('#wi-preflight-items .wi-preflight-group');
					allGroups.forEach(function(g){
						var sum = g.querySelector('summary');
						if (sum && sum.textContent && sum.textContent.match(/Mail.*(System|system|\(\d+\))/)) {
							g.setAttribute('open', '');
						}
					});
					var grayedItems = [];
					allGroups.forEach(function(g){
						var sum = g.querySelector('summary');
						if (sum && sum.textContent && sum.textContent.match(/Mail.*(System|system|\(\d+\))/)) {
							g.querySelectorAll('div[style*="opacity:0.5"]').forEach(function(el){ grayedItems.push(el); });
						}
					});
					if (grayedItems.length === 0) { runCheck(false); return; }
					var delay = 0;
					grayedItems.forEach(function(el){
						el.style.transition = 'none';
						el.style.transform = 'translateY(4px)';
						setTimeout(function(){
							el.style.transition = 'opacity 0.45s ease, transform 0.45s ease';
							el.style.opacity = '1';
							el.style.transform = 'translateY(0)';
							wiPreflightSetLineStatusIcon(el, 'green');
						}, delay);
						delay += 400;
					});
					setTimeout(function(){ runCheck(false); }, delay + 200);
				})
				.catch(function(){
					if (confirmBtn) confirmBtn.disabled = false;
					if (statusEl) statusEl.textContent = wiPreflightI18n.mailTestFailed;
				});
		}

		function wiPreflightCronVerifyFormatElapsed(sec) {
			sec = Math.max(0, Math.floor(sec));
			var m = Math.floor(sec / 60);
			var s = sec % 60;
			return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
		}

		function wiPreflightCronVerifyTick() {
			if (!wiPreflightCronVerifyStartedAt) { return; }
			var elapsed = Math.floor((Date.now() - wiPreflightCronVerifyStartedAt) / 1000);
			var max = wiPreflightCronVerifyMaxSec || 360;
			var label = wiPreflightI18n.cronVerifyActive + ' ' + wiPreflightCronVerifyFormatElapsed(elapsed) + ' / ' + wiPreflightCronVerifyFormatElapsed(max);
			document.querySelectorAll('.wi-cron-verify-status').forEach(function(el){ el.textContent = label; });
		}

		function wiPreflightCronVerifyStartTick(startedAtMs, maxSec) {
			wiPreflightCronVerifyStartedAt = startedAtMs;
			wiPreflightCronVerifyMaxSec = maxSec || 360;
			if (wiPreflightCronVerifyTickTimer) { clearInterval(wiPreflightCronVerifyTickTimer); }
			wiPreflightCronVerifyTickTimer = setInterval(wiPreflightCronVerifyTick, 1000);
			wiPreflightCronVerifyTick();
		}

		function wiPreflightCronVerifyStopTick() {
			if (wiPreflightCronVerifyTickTimer) {
				clearInterval(wiPreflightCronVerifyTickTimer);
				wiPreflightCronVerifyTickTimer = null;
			}
			wiPreflightCronVerifyStartedAt = 0;
		}

		function wiPreflightCronVerifyPoll() {
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_verify_poll');
			fd.append('security', nonce);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success || !resp.data) { return; }
					if (resp.data.done) {
						wiPreflightCronVerifyStopTick();
						if (wiPreflightCronVerifyTimer) { clearTimeout(wiPreflightCronVerifyTimer); wiPreflightCronVerifyTimer = null; }
						wiPreflightKeepSettingsOpen('mail_system');
						runCheck(false);
						return;
					}
					if (typeof resp.data.started_at === 'number') {
						wiPreflightCronVerifyStartTick(resp.data.started_at * 1000, resp.data.max || 360);
					}
					wiPreflightCronVerifyResume(5000);
				})
				.catch(function(){ wiPreflightCronVerifyResume(5000); });
		}

		function wiPreflightCronVerifyResume(delayMs) {
			if (wiPreflightCronVerifyTimer) { clearTimeout(wiPreflightCronVerifyTimer); }
			wiPreflightCronVerifyTimer = setTimeout(function(){
				wiPreflightCronVerifyPoll();
			}, delayMs || 5000);
		}

		function wiPreflightCronVerifyStart(btn) {
			if (btn) { btn.disabled = true; }
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_verify_start');
			fd.append('security', nonce);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success) {
						if (btn) { btn.disabled = false; }
						return;
					}
					wiPreflightKeepSettingsOpen('mail_system');
					runCheck(false);
					wiPreflightCronVerifyResume(5000);
				})
				.catch(function(){ if (btn) { btn.disabled = false; } });
		}

		function wiPreflightCronEnableWi(btn) {
			if (btn) { btn.disabled = true; }
			wiPreflightCronKeepSettingsOpen();
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_enable_wi');
			fd.append('security', nonce);
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success && btn) { btn.disabled = false; return; }
					runCheck(false);
				})
				.catch(function(){ if (btn) { btn.disabled = false; } });
		}

		function wiPreflightCronHostHint(selectEl) {
			if (!selectEl) { return; }
			wiPreflightCronKeepSettingsOpen();
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_host_hint');
			fd.append('security', nonce);
			fd.append('host', selectEl.value || 'generic');
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){ if (resp.success) { runCheck(false); } });
		}

		function wiPreflightCronDriver(selectEl) {
			if (!selectEl) { return; }
			wiPreflightCronKeepSettingsOpen();
			selectEl.disabled = true;
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_driver');
			fd.append('security', nonce);
			fd.append('driver', selectEl.value || 'external');
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					selectEl.disabled = false;
					if (resp.success) { runCheck(false); }
				})
				.catch(function(){ selectEl.disabled = false; });
		}

		function wiPreflightCronVisitorTrigger(checkboxEl) {
			if (!checkboxEl) { return; }
			wiPreflightCronKeepSettingsOpen();
			var wasChecked = checkboxEl.checked;
			checkboxEl.disabled = true;
			var fd = new FormData();
			fd.append('action', 'wi_preflight_cron_visitor_trigger');
			fd.append('security', nonce);
			fd.append('value', wasChecked ? 'off' : 'on');
			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (resp.success) { runCheck(false); return; }
					checkboxEl.checked = !wasChecked;
					checkboxEl.disabled = false;
				})
				.catch(function(){ checkboxEl.checked = !wasChecked; checkboxEl.disabled = false; });
		}

		function wiPreflightCronVisitorCopy(btnEl) {
			if (!btnEl) { return; }
			var row = btnEl.closest('.wi-cron-visitor-copy-row');
			var linkEl = row ? row.querySelector('.wi-cron-visitor-copy-url') : null;
			var url = linkEl ? (linkEl.textContent || '') : '';
			if (!url) { return; }
			var selectLink = function() {
				// Ohne Zwischenablage (aeltere Browser, http): Link markieren, damit der Host selbst kopiert.
				if (!linkEl || !window.getSelection || !document.createRange) { return; }
				var range = document.createRange();
				range.selectNodeContents(linkEl);
				var sel = window.getSelection();
				sel.removeAllRanges();
				sel.addRange(range);
			};
			var showDone = function() {
				var done = btnEl.getAttribute('data-copy-done') || '';
				var back = btnEl.getAttribute('data-copy-label') || btnEl.textContent;
				if (!done) { return; }
				btnEl.textContent = done;
				window.setTimeout(function(){ btnEl.textContent = back; }, 2000);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(url).then(showDone, selectLink);
			} else {
				selectLink();
			}
		}

		document.addEventListener('DOMContentLoaded', function(){
			var btn = document.getElementById('wi-preflight-refresh');
			if (btn) btn.addEventListener('click', function(){ wiPreflightRunOnce(true); });
			var spamBtn = document.getElementById('wi-preflight-spam-score');
			if (spamBtn) spamBtn.addEventListener('click', runSpamScore);
			var itemsBox = document.getElementById('wi-preflight-items');
			if (itemsBox) itemsBox.addEventListener('click', function(e){
				var t = e.target;
				if (t && t.classList && t.classList.contains('wi-mailtest-send')) {
					var w1 = t.closest('.wi-mailtest-wrap');
					if (w1) wiMailTestSend(w1);
				} else if (t && t.classList && t.classList.contains('wi-mailtest-confirm')) {
					var w2 = t.closest('.wi-mailtest-wrap');
					if (w2) wiMailTestConfirm(w2);
				} else if (t && t.classList && t.classList.contains('wi-cron-verify') && !t.disabled) {
					wiPreflightCronVerifyStart(t);
				} else if (t && t.classList && t.classList.contains('wi-cron-enable-wi')) {
					wiPreflightCronEnableWi(t);
				} else if (t && t.classList && t.classList.contains('wi-cron-visitor-copy')) {
					wiPreflightCronVisitorCopy(t);
				}
			});
			if (itemsBox) itemsBox.addEventListener('change', function(e){
				var t = e.target;
				if (t && t.classList && t.classList.contains('wi-cron-host-select')) {
					wiPreflightCronHostHint(t);
				} else if (t && t.classList && t.classList.contains('wi-cron-driver-select')) {
					wiPreflightCronDriver(t);
				} else if (t && t.classList && t.classList.contains('wi-cron-visitor-trigger-toggle') && !t.disabled) {
					wiPreflightCronVisitorTrigger(t);
				}
			});
			if (itemsBox) itemsBox.addEventListener('toggle', function(e){
				var t = e.target;
				if (!t || t.tagName !== 'DETAILS') { return; }
				var gid = t.getAttribute('data-wi-group-id');
				if (gid) { wiPreflightSavedOpen.groups[gid] = t.open; }
				var dk = t.getAttribute('data-wi-detail-key');
				if (dk) { wiPreflightSavedOpen.itemDetails[dk] = t.open; }
			}, true);
			setTimeout(function(){
				var tabEl = document.getElementById('tab1');
				var watch = function(){ if (wiPreflightTabVisible()) { wiPreflightRunOnce(false); } };
				watch();
				if (tabEl && 'MutationObserver' in window) {
					new MutationObserver(watch).observe(tabEl, { attributes:true, attributeFilter:['style','class'] });
				}
			}, 500);
			// #A303 perf: don't auto-run the preflight while the page is still loading the editor/
			// admin JS bundle. Tab switching must feel instant; the preflight (usually green) can
			// finish a bit later and only needs to raise the alarm when something is red.
			if (nonce) {
				var wiKickPreflight = function(){
					var requestedTab = '';
					try { requestedTab = new URLSearchParams(window.location.search).get('wi_tab') || ''; } catch(e) {}
					if (requestedTab && requestedTab !== 'tab1') { return; }
					wiPreflightRunOnce(false);
				};
				if ('requestIdleCallback' in window) {
					requestIdleCallback(wiKickPreflight, { timeout: 4000 });
				} else {
					setTimeout(wiKickPreflight, 2000);
				}
			}
		});
	})();
	</script>
	<?php endif; ?>

		<div class="weDashWebinarTitle">
			<div class="dashWebinarTitleIcon"><i class="icon-share-sign icon-3x"></i></div>
			<div class="dashWebinarTitleCopy">
				<h2 style="color:#3c2f26 !important;"><?php esc_html_e('Your Webinar URL', 'webinar-ignition'); ?></h2>

				<p>
					<?php
					if (webinarignition_is_auto( $webinar_data )) {
						esc_html_e('This is the URL for your live webinar you can share with your audience.', 'webinar-ignition');
					} else {
						esc_html_e('This is the URL for your evergreen webinar you can share with your audience.', 'webinar-ignition');
					}
					?>
				</p>
			</div>

			<br clear="left" />
		</div>

		<div class="weDashWebinarInner wi-dash-webinar-inner">
			<div class="wi-input-wrap">
				<p class="wi-title"><?php esc_html_e('Registration Page URL:', 'webinar-ignition'); ?></p>
				<?php
				// Compute initial URL server-side so it's visible immediately without JS.
				// This is the address the host copies into mails, ads and signatures, and the base for
				// the autofill / one-click links below. It read default_registration_page and
				// custom_registration_page raw, so a thank-you page sitting in either field was handed
				// out as the opt-in URL. Every candidate now passes the canonical role guard first —
				// only a page proven to be a thank-you or ended page is skipped, "unknown" is not.
				$_reg_share_url = '';
				$_wi_reg_share_blocked = function_exists( 'wi_page_role_blocks_registration_use' );
				if ( ! empty( $webinar_data->default_registration_page ) && get_post_type( (int) $webinar_data->default_registration_page ) === 'page'
					&& ! ( $_wi_reg_share_blocked && wi_page_role_blocks_registration_use( (int) $webinar_data->default_registration_page ) ) ) {
					$_reg_share_url = get_permalink( (int) $webinar_data->default_registration_page );
				}
				if ( ! $_reg_share_url && ! empty( $webinar_data->custom_registration_page ) ) {
					foreach ( (array) $webinar_data->custom_registration_page as $_wi_cp_candidate ) {
						$_wi_cp_candidate = (int) $_wi_cp_candidate;
						if ( $_wi_cp_candidate < 1
							|| ( $_wi_reg_share_blocked && wi_page_role_blocks_registration_use( $_wi_cp_candidate ) ) ) {
							continue;
						}
						$_reg_share_url = get_permalink( $_wi_cp_candidate );
						break;
					}
				}
				if ( ! $_reg_share_url
					&& ! ( $_wi_reg_share_blocked && wi_page_role_blocks_registration_use( (int) $data->postID ) ) ) {
					$_reg_share_url = get_permalink( $data->postID );
				}
				?>
				<input
					id="custom_registration_page-shareUrl-1"

					onclick="this.select()"
					type="text"
					class="inputField inputFieldDash wi-input"
					data-default-value="<?php echo esc_attr( urldecode( get_permalink($data->postID) ) ); ?>"
					value="<?php echo esc_attr( urldecode( $_reg_share_url ) ); ?>"
					readonly>
			</div>
			<?php
			if (webinarignition_is_auto( $webinar_data )) {
			?>
				<div class="wi-input-wrap">
					<p class="wi-title"><?php esc_html_e('Autofill Registration URL:', 'webinar-ignition'); ?></p>
					<p class="wi-desc"><?php esc_html_e('Use the link in emails. Replace NAME/EMAIL with placeholder e.g. %Subscriber:CustomFieldFirstName% %Subscriber:EmailAddress%', 'webinar-ignition'); ?></p>
					<?php
					$_wi_auto_reg_url = add_query_arg(
						array(
							'register-now' => '',
							'n'            => 'NAME',
							'e'            => 'EMAIL',
							'readonly'     => 'true',
						),
						$_reg_share_url
					);
					?>
					<input onclick="this.select()" type="text" id="auto_registration_page-shareUrl-1" class="inputField inputFieldDash wi-input"
						value="<?php echo esc_url( $_wi_auto_reg_url ); ?>">
				</div>
			<?php
			} else {
			?>
				<div class="wi-input-wrap">
					<p class="wi-title"><?php esc_html_e('One Click Registration URL:', 'webinar-ignition'); ?></p>
					<p class="wi-desc"><?php esc_html_e('Use the link in emails. Replace NAME/EMAIL with placeholder e.g. %Subscriber:CustomFieldFirstName% %Subscriber:EmailAddress%', 'webinar-ignition'); ?></p>
					<?php
					$_wi_one_click_url = add_query_arg(
						array(
							'register-now' => '',
							'n'            => 'NAME',
							'e'            => 'EMAIL',
							'readonly'     => 'true',
							'login'        => 'true',
						),
						$_reg_share_url
					);
					?>
					<input onclick="this.select()" type="text" id="auto_registration_page-shareUrl-2" class="inputField inputFieldDash wi-input"
						value="<?php echo esc_url( $_wi_one_click_url ); ?>">
				</div>
			<?php
			}
			?>

			<?php $host_presenters_url = WebinarignitionManager::webinarignition_get_host_presenters_url($ID); ?>
			<?php $support_stuff_url = WebinarignitionManager::webinarignition_get_support_stuff_url($ID); ?>
			<input type="hidden" name="host_presenters_url" value="<?php echo esc_url($host_presenters_url); ?>">
			<input type="hidden" name="support_stuff_url" value="<?php echo esc_url($support_stuff_url); ?>">
		</div>

		<div id="wi-dashboard-page-previews">
		<?php
		// #A1111: per-row Total/Unique view counts removed (funnel chart rebuild planned).
		// #A1224: resolve the same default registration page as the setup checklist (custom_registration_page / GB pages),
		// not just the legacy postID, so the preview opens the page the host actually attached.
		// #A1386: a plain HC campaign keeps its own landing page — see wi_admin_registration_preview_page_id().
		$reg_preview_page_id = function_exists( 'wi_admin_registration_preview_page_id' )
			? wi_admin_registration_preview_page_id( (int) $webinar_data->id, $webinar_data, (int) $data->postID )
			: (int) $data->postID;
		if ( $reg_preview_page_id <= 0 ) {
			$reg_preview_page_id = (int) $data->postID;
		}
		$registration_preview_url = wi_admin_safe_preview_url( $reg_preview_page_id, array( 'preview' => 'true' ) );
		// #A1421: "Page created" was measured by existence alone, so a linked page carrying no
		// registration form still showed the green tick while no visitor could sign up. Only claim
		// the page is ready when the opt-in is really on it. HC/legacy funnels render the form from
		// the WI template, so only GB campaigns are checked. The campaign family is used rather than
		// wi_resolve_render_path(), which answers for the current request and not for the linked page.
		$wi_reg_page_has_form = true;
		if ( $reg_preview_page_id > 0
			&& function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' )
			&& ! ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( (int) $webinar_data->id ) ) ) {
			$wi_reg_page_has_form = (bool) wi_post_has_linkable_wi_shortcode_for_notice( $reg_preview_page_id );
		}
		?>

		<a
			href="<?php echo ! empty( $registration_preview_url ) ? esc_url( $registration_preview_url ) : '#'; ?>"
			<?php if ( empty( $registration_preview_url ) ) : ?>onclick="return false;" aria-disabled="true"<?php else : ?>target="_blank"<?php endif; ?>
			data-default-href="<?php echo esc_url( $registration_preview_url ); ?>"
			class="custom_registration_page-webinarPreviewLinkDefaultHolder-1 wi-color-dark<?php echo empty( $registration_preview_url ) ? ' wi-preview-link--disabled' : ''; ?>">
				<div class="webinarPreviewItem webinarPreviewItemTop " style="<?php
					if (webinarignition_is_auto( $webinar_data )) {
						echo 'margin-top:0px;';
					}
				?>">

				<div class="webinarPreviewIcon"><i class="icon-calendar icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php esc_html_e('View Registration Page', 'webinar-ignition'); ?>

				</div>
				<?php if ( ! empty( $registration_preview_url ) && $wi_reg_page_has_form ) : ?>
				<span class="wi-page-created-badge" aria-hidden="true"><i class="icon-check" aria-hidden="true"></i> <?php esc_html_e( 'Page created', 'webinar-ignition' ); ?></span>
				<?php elseif ( ! empty( $registration_preview_url ) ) : ?>
				<span class="wi-page-missing-badge" title="<?php esc_attr_e( 'This page opens, but it carries no WebinarIgnition registration form, so visitors cannot sign up. Add the registration block to the page or link a different page below.', 'webinar-ignition' ); ?>"><i class="icon-warning-sign" aria-hidden="true"></i> <?php esc_html_e( 'No registration form on this page', 'webinar-ignition' ); ?></span>
				<?php else : ?>
				<span class="wi-page-missing-badge" aria-hidden="true"><i class="icon-warning-sign" aria-hidden="true"></i> <?php esc_html_e( 'Page not created yet', 'webinar-ignition' ); ?></span>
				<?php endif; ?>
				<br clear="both" />
			</div>
		</a>



		<?php
		/**
		 * Build the Thank You preview URL.
		 *
		 * - If a dedicated Thank You page was created for this webinar
		 *   (`custom_thankyou_page` is set), use its real permalink.
		 * - If not (legacy webinars), fall back to the old behavior:
		 *   main webinar post URL with `?thankyou` so the legacy thankyou
		 *   template continues to work.
		 */
		$thank_you_preview_url = '';

		if ( class_exists( 'WebinarignitionManager' ) && ! empty( $webinar_data ) ) {
			$has_custom_ty_page = ! empty( $webinar_data->custom_thankyou_page ) && get_post( $webinar_data->custom_thankyou_page );

			if ( $has_custom_ty_page ) {
				// New behavior: real dedicated Thank You page URL.
				$thank_you_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );

				$thank_you_preview_url = wi_admin_safe_preview_url_from_base(
					$thank_you_base_url,
					array(
						'thankyou' => '',
						'lid'      => '[lead_id]',
						'preview'  => 'true',
					)
				);
			} else {
				// Legacy behavior for old webinars with no dedicated Thank You page.
				$thank_you_preview_url = wi_admin_safe_preview_url(
					$data->postID,
					array(
						'thankyou' => '',
						'lid'      => '[lead_id]',
						'preview'  => 'true',
					)
				);
			}
		} else {
			// Safety fallback: keep the original legacy behavior.
			$thank_you_preview_url = wi_admin_safe_preview_url(
				$data->postID,
				array(
					'thankyou' => '',
					'lid'      => '[lead_id]',
					'preview'  => 'true',
				)
			);
		}
		?>

		<a href="<?php echo ! empty( $thank_you_preview_url ) ? esc_url( $thank_you_preview_url ) : '#'; ?>" <?php if ( empty( $thank_you_preview_url ) ) : ?>onclick="return false;" aria-disabled="true"<?php else : ?>target="_blank"<?php endif; ?> data-default-href="<?php echo esc_url( $thank_you_preview_url ); ?>" class="custom_thankyou_page-webinarPreviewLinkDefaultHolder wi-color-dark<?php echo empty( $thank_you_preview_url ) ? ' wi-preview-link--disabled' : ''; ?>">
			<div class="webinarPreviewItem">

				<div class="webinarPreviewIcon"><i class="icon-copy icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php esc_html_e('View Thank You Page', 'webinar-ignition'); ?>

				</div>
				<?php if ( ! empty( $thank_you_preview_url ) ) : ?>
				<span class="wi-page-created-badge" aria-hidden="true"><i class="icon-check" aria-hidden="true"></i> <?php esc_html_e( 'Page created', 'webinar-ignition' ); ?></span>
				<?php else : ?>
				<span class="wi-page-missing-badge" aria-hidden="true"><i class="icon-warning-sign" aria-hidden="true"></i> <?php esc_html_e( 'Page not created yet', 'webinar-ignition' ); ?></span>
				<?php endif; ?>
				<br clear="both" />
			</div>
		</a>








		<?php
		$_wi_preview_data_obj = ! empty( $webinar_data ) && is_object( $webinar_data ) ? $webinar_data : $data;
		$webinar_preview_url    = function_exists( 'wi_webinar_admin_dashboard_preview_url' )
			? wi_webinar_admin_dashboard_preview_url( $_wi_preview_data_obj, ! empty( $data->postID ) ? (int) $data->postID : 0 )
			: '';
		?>

		<a
			href="<?php echo ! empty( $webinar_preview_url ) ? esc_url( $webinar_preview_url ) : '#'; ?>"
			<?php if ( empty( $webinar_preview_url ) ) : ?>onclick="return false;" aria-disabled="true"<?php else : ?>target="_blank"<?php endif; ?>
			data-default-href="<?php echo esc_url( $webinar_preview_url ); ?>"
			class="custom_webinar_page-webinarPreviewLinkDefaultHolder<?php echo empty( $webinar_preview_url ) ? ' wi-preview-link--disabled' : ''; ?>">
			<div class="webinarPreviewItem wi-color-dark">

				<div class="webinarPreviewIcon"><i class="icon-microphone icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php esc_html_e('Preview Webinar Page', 'webinar-ignition'); ?>

				</div>
				<?php if ( ! empty( $webinar_preview_url ) ) : ?>
				<span class="wi-page-created-badge" aria-hidden="true"><i class="icon-check" aria-hidden="true"></i> <?php esc_html_e( 'Page created', 'webinar-ignition' ); ?></span>
				<?php else : ?>
				<span class="wi-page-missing-badge" aria-hidden="true"><i class="icon-warning-sign" aria-hidden="true"></i> <?php esc_html_e( 'Page not created yet', 'webinar-ignition' ); ?></span>
				<?php endif; ?>
				<br clear="both" />
			</div>

		</a>



		<?php
		$replay_preview_url = function_exists( 'wi_replay_admin_dashboard_preview_url' )
			? wi_replay_admin_dashboard_preview_url( $webinar_data, ! empty( $data->postID ) ? (int) $data->postID : 0, '11111' )
			: wi_admin_safe_preview_url( $data->postID, array(
				'replay' => '',
				'lid' => '11111',
				'preview' => 'true',
			) );
		?>
		<a
			href="<?php echo ! empty( $replay_preview_url ) ? esc_url( $replay_preview_url ) : '#'; ?>"
			<?php if ( empty( $replay_preview_url ) ) : ?>onclick="return false;" aria-disabled="true"<?php else : ?>target="_blank"<?php endif; ?>
			data-default-href="<?php echo esc_url( $replay_preview_url ); ?>"
			class="custom_replay_page-webinarPreviewLinkDefaultHolder wi-color-dark<?php echo empty( $replay_preview_url ) ? ' wi-preview-link--disabled' : ''; ?>">
			<div class="webinarPreviewItem webinarPreviewItemBottom">

				<div class="webinarPreviewIcon"><i class="icon-film icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php esc_html_e('Preview Replay Page', 'webinar-ignition'); ?>
				</div>
				<?php if ( ! empty( $replay_preview_url ) ) : ?>
				<span class="wi-page-created-badge" aria-hidden="true"><i class="icon-check" aria-hidden="true"></i> <?php esc_html_e( 'Page created', 'webinar-ignition' ); ?></span>
				<?php else : ?>
				<span class="wi-page-missing-badge" aria-hidden="true"><i class="icon-warning-sign" aria-hidden="true"></i> <?php esc_html_e( 'Page not created yet', 'webinar-ignition' ); ?></span>
				<?php endif; ?>
				<br clear="both" />
			</div>
		</a>

		</div>

		<div class="timezoneRef" style="<?php
										if ( webinarignition_is_auto( $webinar_data ) ) {
											echo 'display:none;';
										}
										?>">
			<div class="timezoneRefTitle">
				<b><?php esc_html_e( 'Reference', 'webinar-ignition' ); ?></b>
				<?php esc_html_e( 'Local time:', 'webinar-ignition' ); ?>
				<?php
				$wi_ref_tz   = isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '';
				$wi_ref_dfmt = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format', 'F j, Y' );
				$wi_ref_tfmt = ! empty( $webinar_data->time_format ) && ! in_array( $webinar_data->time_format, array( '12hour', '24hour' ), true )
					? $webinar_data->time_format
					: get_option( 'time_format', 'H:i' );
				?>
				<span class="timezoneRefZ"
					data-date-format="<?php echo esc_attr( $wi_ref_dfmt ); ?>"
					data-time-format="<?php echo esc_attr( $wi_ref_tfmt ); ?>"
				><?php
					echo esc_html( WiEventSchedule::format_current_time_in_tz( $wi_ref_tz, $wi_ref_dfmt, $wi_ref_tfmt ) );
				?></span>
			</div>
		</div>

		<?php if (webinarignition_is_auto( $webinar_data )) { ?>

			<div class="timezoneRef">
				<b><?php esc_html_e('Notice:', 'webinar-ignition'); ?></b> <?php esc_html_e('The previews above are for the Thank You Page, Webinar & Replay are just previews. They change depending  on the time & date chosen by the lead...', 'webinar-ignition'); ?>
			</div>

		<?php } ?>

	</div>

	<div class="weDashRight wi-dash-right">

		<div class="weDashDateTitle">
			<!-- <i class="icon-ticket"></i> Webinar Event Info: -->
			<div class="dashWebinarTitleIcon"><i class="icon-ticket icon-3x"></i></div>

			<div class="dashWebinarTitleCopy">
				<h2 style="margin:0px; margin-top: 3px;"><?php esc_html_e('Webinar Event Info', 'webinar-ignition'); ?></h2>

				<p style="margin:0px; margin-top: 3px;"><?php esc_html_e('The core settings for your webinar event...', 'webinar-ignition'); ?></p>
			</div>

			<br clear="left" />
		</div>

		<div class="weDashDateInner">

			<?php
			$wi_renotify_campaign_id = isset( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
			if (
				$wi_renotify_campaign_id > 0
				&& function_exists( 'wi_mail_notif_renotify_ui_lead_count' )
			) {
				$wi_renotify_lead_count = wi_mail_notif_renotify_ui_lead_count( $wi_renotify_campaign_id );
				if ( $wi_renotify_lead_count > 0 ) {
				$wi_renotify_strings    = function_exists( 'wi_mail_notif_get_renotify_banner_strings' )
					? wi_mail_notif_get_renotify_banner_strings( $wi_renotify_campaign_id, (int) $wi_renotify_lead_count )
					: array(
						'renotify_message' => __( 'Event time changed. Reminders are not yet re-sent.', 'webinar-ignition' ),
						'renotify_button'  => sprintf(
							/* translators: %d: registrant count. */
							__( 'Send re-notification to %d registrants now', 'webinar-ignition' ),
							(int) $wi_renotify_lead_count
						),
					);
				?>
				<div id="wi-renotify-pending-banner" class="wi-renotify-pending-banner" style="margin:12px 0;padding:12px 16px;background:#fff8e5;border:1px solid #e6c200;border-radius:4px;">
					<p style="margin:0 0 10px;font-size:14px;line-height:1.6;color:#1d2327;"><?php echo esc_html( $wi_renotify_strings['renotify_message'] ); ?></p>
					<button type="button" class="button button-primary wi-renotify-send-btn" id="wi-send-event-renotify"
						data-campaign-id="<?php echo esc_attr( (string) $wi_renotify_campaign_id ); ?>"
						data-lead-count="<?php echo esc_attr( (string) $wi_renotify_lead_count ); ?>">
						<?php echo esc_html( $wi_renotify_strings['renotify_button'] ); ?>
					</button>
				</div>
				<?php
				}
			}
			if ( $wi_renotify_campaign_id > 0 && function_exists( 'wi_mail_notif_pop_admin_notices' ) ) {
				foreach ( wi_mail_notif_pop_admin_notices( $wi_renotify_campaign_id ) as $wi_notice_line ) {
					echo '<div class="notice notice-info inline wi-mail-tab-notice" style="margin:10px 0;padding:10px 14px;font-size:14px;line-height:1.6;"><p style="margin:0;font-size:14px;line-height:1.6;color:#1d2327;">' . esc_html( $wi_notice_line ) . '</p></div>';
				}
			}
			?>


			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php esc_html_e('Webinar Title', 'webinar-ignition'); ?>
					<span class="weDashSectionIcon"><i class="icon-desktop"></i></span>
				</span>

				<br clear="right" />
				<input type="text" class="inputField inputFieldDash elem webinar-title-input" name="webinarURLName2" id="webinarURLName2_dashboard" value="<?php echo esc_attr($webinar_data->webinarURLName2); ?>" />
			</div>

			<?php
			if (! empty($webinar_data->webinar_lang)) {

				// #A135 — Reuse editapp preloaded translation list (single wp_get_available_translations per request).
				$languages = isset( $GLOBALS['wi_editapp_available_translations'] ) && is_array( $GLOBALS['wi_editapp_available_translations'] )
					? $GLOBALS['wi_editapp_available_translations']
					: array();
				if ( empty( $languages ) && file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
					require_once ABSPATH . 'wp-admin/includes/translation-install.php';
					$languages = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();
				}
				$webinar_lang = ( 'en_US' === $webinar_data->webinar_lang )
					? 'English'
					: ( isset( $languages[ $webinar_data->webinar_lang ]['native_name'] )
						? $languages[ $webinar_data->webinar_lang ]['native_name']
						: $webinar_data->webinar_lang );
				$webinar_lang_auto_set = false;
				if (isset($webinar_data->id) && ! empty($webinar_data->id)) {
					$webinar_lang_auto_set = get_option("webinarignition_lang_auto_set_{$webinar_data->id}", false);
				}

			?>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php esc_html_e('Webinar Language', 'webinar-ignition'); ?>
						<span class="weDashSectionIcon"><i class="icon-desktop"></i></span>
					</span>

					<br clear="right" />
					<div class="inputField inputFieldDash" style="display: block;width: 100%;background-color: #f0f0f1;padding: 0 8px;min-height: 30px;border-radius: 4px;"><?php echo esc_html($webinar_lang); ?> <?php echo $webinar_lang_auto_set ? '<span>(<a href="https://webinarignition.tawk.help/article/auto-set-webinar-language-for-webinars-created-before-version-290" target="_blank">' . esc_html__('auto set', 'webinar-ignition') . '</a>)</span>' : ''; ?></div>
					<input type="hidden" class="inputField inputFieldDash elem" readonly name="webinar_lang" id="webinar_lang" value="<?php echo esc_attr($webinar_data->webinar_lang); ?>" />
					<?php
					$wi_lang_fallback_notice = method_exists( 'WebinarignitionManager', 'webinarignition_locale_fallback_notice' )
						? WebinarignitionManager::webinarignition_locale_fallback_notice( $webinar_data->webinar_lang, $languages )
						: '';
					if ( '' !== $wi_lang_fallback_notice ) :
					?>
						<p class="description" style="margin:6px 0 0;"><?php echo esc_html( $wi_lang_fallback_notice ); ?></p>
					<?php endif; ?>
				</div>
			<?php
			} //end if
			?>

			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php esc_html_e('Webinar Host(s)', 'webinar-ignition'); ?>
					<span class="weDashSectionIcon"><i class="icon-user"></i></span>
				</span>
				<br clear="right" />
				<?php
				// #HostWPUser: the WP user holding this webinar, shown split beside the host
				// name. The room header and registration photo fall back to this user's
				// Gravatar (instead of the site admin's), and the AI content harvest reads
				// this user's bio, social links and posts. Preselect in this order: the stored
				// user, the campaign creator, then the logged-in user only when their name
				// clearly matches the host name — never on a spelling mismatch.
				$wi_host_wp_user_id = isset( $webinar_data->webinar_host_wp_user_id ) ? absint( $webinar_data->webinar_host_wp_user_id ) : 0;
				$wi_host_wp_pick    = $wi_host_wp_user_id;

				// #HostCreator: fall back to whoever created the campaign (AI or human) when no
				// host user was stored yet — a suggestion only, never written on load.
				if ( $wi_host_wp_pick < 1 && ! empty( $webinar_data->webinar_created_by_user_id ) ) {
					$wi_host_wp_pick = absint( $webinar_data->webinar_created_by_user_id );
				}

				$wi_host_wp_me = is_user_logged_in() ? wp_get_current_user() : false;

				if ( $wi_host_wp_pick < 1 && $wi_host_wp_me ) {
					$wi_host_wp_name_raw = isset( $webinar_data->webinar_host ) ? (string) $webinar_data->webinar_host : '';
					if ( function_exists( 'webinarignition_normalize_host_name_tokens' ) ) {
						$wi_host_wp_tokens  = webinarignition_normalize_host_name_tokens( $wi_host_wp_name_raw );
						$wi_host_wp_display = webinarignition_normalize_host_name_tokens( $wi_host_wp_me->display_name );
						$wi_host_wp_full    = webinarignition_normalize_host_name_tokens( trim( (string) $wi_host_wp_me->first_name . ' ' . (string) $wi_host_wp_me->last_name ) );
						if ( ! empty( $wi_host_wp_tokens )
							&& ( implode( ' ', $wi_host_wp_tokens ) === implode( ' ', $wi_host_wp_display )
								|| implode( ' ', $wi_host_wp_tokens ) === implode( ' ', $wi_host_wp_full ) ) ) {
							$wi_host_wp_pick = (int) $wi_host_wp_me->ID;
						}
					}
				}

				$wi_host_wp_pick_user  = $wi_host_wp_pick > 0 ? get_userdata( $wi_host_wp_pick ) : false;
				$wi_host_wp_pick_label = $wi_host_wp_pick_user
					? $wi_host_wp_pick_user->display_name . ' (' . $wi_host_wp_pick_user->user_email . ')'
					: '';
				$wi_host_wp_me_label   = $wi_host_wp_me
					? $wi_host_wp_me->display_name . ' (' . $wi_host_wp_me->user_email . ')'
					: '';

				// #HostPhoto: resolve what the room will actually show, so the picker can name
				// the source (own upload beats Gravatar) and offer the matching Gravatar link.
				$wi_host_photo = isset( $webinar_data->lp_host_image ) ? (string) $webinar_data->lp_host_image : '';
				$wi_resolved   = function_exists( 'webinarignition_get_host_image_url' ) ? webinarignition_get_host_image_url( $webinar_data, true, 96 ) : '';
				$wi_grav       = function_exists( 'webinarignition_get_host_avatar_email' ) ? webinarignition_get_host_avatar_email( $webinar_data ) : '';
				$wi_grav_ok    = false;
				if ( '' !== $wi_grav && function_exists( 'webinarignition_host_gravatar_is_available' ) ) {
					$wi_grav_ok = (bool) webinarignition_host_gravatar_is_available( get_avatar_url( $wi_grav, array( 'size' => 96, 'default' => '404' ) ) );
				}
				if ( '' !== $wi_host_photo ) {
					$wi_photo_source = __( 'Own photo', 'webinar-ignition' );
				} elseif ( '' !== $wi_resolved ) {
					$wi_photo_source = __( 'Gravatar', 'webinar-ignition' );
				} else {
					$wi_photo_source = __( 'No photo', 'webinar-ignition' );
				}
				$wi_gravatar_url = 'https://gravatar.com/profile/avatars';
				if ( '' !== $wi_grav ) {
					$wi_gravatar_url = add_query_arg( 'email', $wi_grav, $wi_gravatar_url );
				}
				$wi_host_name    = isset( $webinar_data->webinar_host ) ? trim( (string) $webinar_data->webinar_host ) : '';
				$wi_host_compact = ( '' !== $wi_host_name && '' !== $wi_resolved );
				?>
				<div class="wi-host-section">
					<div class="wi-host-compact" id="wi_host_compact"<?php echo $wi_host_compact ? '' : ' hidden'; ?>>
						<span class="wi-host-compact-avatar" id="wi_host_compact_avatar">
							<?php if ( '' !== $wi_resolved ) : ?>
								<img src="<?php echo esc_url( $wi_resolved ); ?>" alt="" />
							<?php else : ?>
								<i class="icon-user" aria-hidden="true"></i>
							<?php endif; ?>
						</span>
						<span class="wi-host-compact-text">
							<span class="wi-host-compact-name" id="wi_host_compact_name"><?php echo esc_html( $wi_host_name ); ?></span>
							<span class="wi-host-compact-chip" id="wi_host_compact_chip"<?php echo $wi_host_wp_pick_user ? '' : ' hidden'; ?>><?php echo esc_html( sprintf( __( 'WP: %s', 'webinar-ignition' ), $wi_host_wp_pick_user ? $wi_host_wp_pick_user->display_name : '' ) ); ?></span>
						</span>
						<button type="button" class="button-link wi-host-expand" id="wi_host_expand" aria-expanded="<?php echo $wi_host_compact ? 'false' : 'true'; ?>">
							<i class="icon-pencil" aria-hidden="true"></i>
							<span><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></span>
						</button>
					</div>
					<div class="wi-host-full" id="wi_host_full"<?php echo $wi_host_compact ? ' hidden' : ''; ?>>
						<div class="wi-host-full-head">
							<span class="wi-host-full-title"><?php esc_html_e( 'Webinar Host(s)', 'webinar-ignition' ); ?></span>
							<button type="button" class="button-link wi-host-collapse" id="wi_host_collapse">
								<i class="icon-chevron-up" aria-hidden="true"></i>
								<span><?php esc_html_e( 'Collapse', 'webinar-ignition' ); ?></span>
							</button>
						</div>
						<div class="wi-host-user-split">
							<div class="wi-host-user-split-field">
								<label class="wi-host-field-label" for="webinar_host"><?php esc_html_e( 'Host name on the page', 'webinar-ignition' ); ?></label>
								<input type="text" class="inputField inputFieldDash elem" name="webinar_host" id="webinar_host"
									value="<?php echo esc_html($webinar_data->webinar_host); ?>" />
							</div>
							<div class="wi-host-user-split-field wi-host-user-pick" data-wi-host-user-pick data-wi-nonce="<?php echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>" data-wi-chip-prefix="<?php echo esc_attr__( 'WP: %s', 'webinar-ignition' ); ?>">
								<label class="wi-host-field-label" for="wi_host_wp_user_search"><?php esc_html_e( 'WordPress user', 'webinar-ignition' ); ?></label>
								<input type="text" class="inputField inputFieldDash wi-host-user-search" id="wi_host_wp_user_search" autocomplete="off" spellcheck="false"
									placeholder="<?php esc_attr_e( 'Search name, email or username…', 'webinar-ignition' ); ?>"
									value="<?php echo esc_attr( $wi_host_wp_pick_label ); ?>" />
								<input type="hidden" class="elem" name="webinar_host_wp_user_id" id="webinar_host_wp_user_id"
									value="<?php echo esc_attr( $wi_host_wp_pick ); ?>"
									data-wi-label="<?php echo esc_attr( $wi_host_wp_pick_user ? $wi_host_wp_pick_user->display_name : '' ); ?>" />
								<div class="wi-host-user-results" id="wi_host_wp_user_results" hidden></div>
								<div class="wi-host-user-hints">
									<?php if ( $wi_host_wp_me ) : ?>
										<?php
										// #HostPhoto (2026-11-07): the avatar travels with the button, so picking
										// yourself shows the photo at once instead of after a reload. default=404
										// keeps a missing Gravatar from rendering as a broken image.
										$wi_host_wp_me_avatar = get_avatar_url( $wi_host_wp_me->ID, array( 'size' => 96, 'default' => '404' ) );
										?>
										<button type="button" class="button-link wi-host-user-me" data-wi-host-user-id="<?php echo esc_attr( $wi_host_wp_me->ID ); ?>" data-wi-host-user-label="<?php echo esc_attr( $wi_host_wp_me_label ); ?>" data-wi-avatar="<?php echo esc_attr( $wi_host_wp_me_avatar ); ?>">
											<?php echo esc_html( sprintf( __( 'You: %s', 'webinar-ignition' ), $wi_host_wp_me->display_name ) ); ?>
										</button>
									<?php endif; ?>
									<button type="button" class="button-link wi-host-user-reset"><?php esc_html_e( '— No WP user —', 'webinar-ignition' ); ?></button>
								</div>
							</div>
						</div>
						<p class="description" style="margin:6px 0 0;"><?php esc_html_e( 'The WP user holding this webinar. Their Gravatar is shown in the room and registration photo, and the AI webinar creator reads their bio, social links and posts. Leave empty to use the host email or no photo.', 'webinar-ignition' ); ?></p>

						<?php
						// #HostPhoto: the host's own photo lives here, next to the name + user. The
						// preview shows what the room resolves (own upload beats Gravatar) and names
						// the source; the upload stays the override, so the host is never forced into
						// a Gravatar account.
						?>
						<div class="wi-host-photo-pick" data-wi-host-photo
							data-wi-src-own="<?php echo esc_attr__( 'Own photo', 'webinar-ignition' ); ?>"
							data-wi-src-gravatar="<?php echo esc_attr__( 'Gravatar', 'webinar-ignition' ); ?>"
							data-wi-src-none="<?php echo esc_attr__( 'No photo', 'webinar-ignition' ); ?>"
							data-wi-gravatar-ok="<?php echo $wi_grav_ok ? '1' : '0'; ?>">
							<span class="wi-host-photo-pick-label"><?php esc_html_e( 'Host photo', 'webinar-ignition' ); ?></span>
							<div class="wi-host-photo-preview" id="wi_host_photo_preview" data-wi-source="<?php echo esc_attr( $wi_photo_source ); ?>" <?php echo '' === $wi_resolved ? 'data-wi-empty="1"' : ''; ?>>
								<?php if ( '' !== $wi_resolved ) : ?>
									<img src="<?php echo esc_url( $wi_resolved ); ?>" alt="" />
								<?php else : ?>
									<span class="wi-host-photo-empty"><?php esc_html_e( 'No photo yet', 'webinar-ignition' ); ?></span>
								<?php endif; ?>
							</div>
							<div class="wi-host-photo-actions">
								<button type="button" class="wi-host-photo-upload button button-secondary" id="wi_host_photo_upload"><?php esc_html_e( 'Choose image', 'webinar-ignition' ); ?></button>
								<button type="button" class="wi-host-photo-delete button button-secondary" id="wi_host_photo_delete" <?php echo '' === $wi_host_photo ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></button>
								<span class="wi-host-photo-source" id="wi_host_photo_source"><?php echo esc_html( $wi_photo_source ); ?></span>
							</div>
							<input type="hidden" class="elem" name="lp_host_image" id="lp_host_image" value="<?php echo esc_attr( $wi_host_photo ); ?>" />
							<p class="description" style="margin:4px 0 0;"><?php esc_html_e( 'Your photo for the room header, the registration page and the animated hero. It overrides the Gravatar below, so the host needs no Gravatar account.', 'webinar-ignition' ); ?></p>
							<p class="description wi-host-photo-gravatar" style="margin:4px 0 0;">
								<a href="<?php echo esc_url( $wi_gravatar_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $wi_grav_ok ? __( 'Edit Gravatar', 'webinar-ignition' ) : __( 'No Gravatar — add one on gravatar.com', 'webinar-ignition' ) ); ?></a>
							</p>
						</div>
					</div>
				</div>
			</div>

			<?php
			// Evergreen Check
			if (webinarignition_is_auto( $webinar_data )) {
				// Evergreen
			?>
				<input type="hidden" class="inputField inputFieldDash elem" name="webinar_date" id="webinar_date"
					value="<?php echo esc_html($webinar_data->webinar_date); ?>" />
			<?php
			} else {
			?>

				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php esc_html_e('Event Date', 'webinar-ignition'); ?>
						<span class="weDashSectionIcon"><i class="icon-calendar"></i></span>
					</span>
					<br clear="right" />
					<?php
					// #A1136: HTML5 date from schedule kernel (same source as caption/time).
					// Legacy webinar_date only if kernel has no start moment.
					$wi_tab1_html5_date = '';
					if ( class_exists( 'WiEventSchedule' ) ) {
						$wi_dt = WiEventSchedule::from_campaign_live( $webinar_data );
						if ( $wi_dt instanceof DateTimeImmutable ) {
							$wi_iana = WiEventSchedule::normalize_tz( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
							try {
								$wi_tab1_html5_date = $wi_dt->setTimezone( new DateTimeZone( $wi_iana ) )->format( 'Y-m-d' );
							} catch ( Exception $e ) {
								$wi_tab1_html5_date = $wi_dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d' );
							}
						}
					}
					if ( '' === $wi_tab1_html5_date ) {
						$wi_tab1_date_value = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
						if ( '' !== $wi_tab1_date_value ) {
							$wi_tab1_dt = DateTime::createFromFormat( 'm-d-Y', $wi_tab1_date_value );
							if ( $wi_tab1_dt instanceof DateTime ) {
								$wi_tab1_html5_date = $wi_tab1_dt->format( 'Y-m-d' );
							} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $wi_tab1_date_value ) ) {
								$wi_tab1_html5_date = $wi_tab1_date_value;
							}
						}
					}
					?>
					<input type="date" class="inputField inputFieldDash elem wi-html5-datepicker" name="webinar_date" id="webinar_date"
						value="<?php echo esc_attr( $wi_tab1_html5_date ); ?>" />
					<!-- Hidden input field -->
					<input type="hidden" name="notify_current_user" id="notify_current_user" value="<?php echo esc_html(isset($webinar_data->notify_current_user) ? $webinar_data->notify_current_user : 'no'); ?>">
					<!-- Hidden input field for previous_date -->
					<input type="hidden" name="wi_live_previous_date" id="wi_live_previous_date" value="<?php echo esc_html(isset($webinar_data->wi_live_previous_date) ? $webinar_data->wi_live_previous_date : ""); ?>">
					<!-- Hidden input field for id -->
					<input type="hidden" name="wi_webinar_id_resend_mail" id="wi_webinar_id_resend_mail" value="<?php echo esc_html(isset($webinar_data->id) ? $webinar_data->id : ""); ?>">
					<!-- Hidden input field for timestamp -->
					<input type="hidden" name="wi_compare_timestamp" id="wi_compare_timestamp" value="">
					<input type="hidden" name="wi_wants_renotify" id="wi_wants_renotify" value="" />

				</div>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php esc_html_e('Event Time', 'webinar-ignition'); ?>
						<span class="weDashSectionIcon"><i class="icon-time"></i></span>
					</span>
					<br clear="right" />
					<?php
					// A046: native HTML5 time input — always 24h "H:i" internally,
					// display-format is shown in the live caption below (via JS).
					$wi_time_24h = class_exists( 'WiEventSchedule' )
						? WiEventSchedule::format_admin_time_24h( $webinar_data )
						: ( ! empty( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '' );
					// Server-side caption (initial render, updated live by JS).
					$wi_caption_local = class_exists( 'WiEventSchedule' )
						? WiEventSchedule::format_display_datetime( $webinar_data )
						: '';
					$wi_caption_tz    = isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '';
					?>
					<input type="time"
						class="wi-html5-timepicker inputField inputFieldDash elem"
						name="webinar_start_time"
						id="webinar_start_time"
						step="60"
						value="<?php echo esc_attr( $wi_time_24h ); ?>"
						data-wi-nopickatime="1" />
					<p class="wi-event-datetime-caption" id="wi_event_datetime_caption"
						data-tz="<?php echo esc_attr( $wi_caption_tz ); ?>">
						<?php echo esc_html( $wi_caption_local ); ?>
					</p>
				</div>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php esc_html_e('Event Duration', 'webinar-ignition'); ?>
						<span class="weDashSectionIcon"><i class="icon-time"></i></span>
					</span>
					<br clear="right" />
					<input type="number" class=" inputField inputFieldDash elem" 
					name="webinar_start_duration" 
					id="webinar_start_duration" 
					value="<?php echo esc_html($webinar_duration); ?>"
					data-time-format="<?php echo ($webinar_data->time_format === 'H:i') ? 'H' : 'false'; ?>" />
				</div>

				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php esc_html_e('Event Timezone', 'webinar-ignition'); ?>
						<span class="weDashSectionIcon"><i class="icon-globe"></i></span>
					</span>
					<br clear="right" />
					<?php
			// Normalize stored timezone via kernel (handles IANA + legacy numeric offsets).
			$webinarTZ = isset( $webinar_data->webinar_timezone )
				? WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone )
				: wp_timezone_string();
			?>

					<select name="webinar_timezone" id="webinar_timezone" class="wi_webinar_timezone inputField inputFieldDash elem webinar_timezone_b">
						<?php 
						 // Generate the timezone list
						 $timezone_options = webinarignition_create_tz_select_list( $webinarTZ, get_user_locale() );
					 
						 // Sanitize the output
						 echo wp_kses( $timezone_options, array(
							 'optgroup' => array(
								 'label' => array(), // Allow the 'label' attribute for <optgroup>
							 ),
							 'option' => array(
								 'value' => array(), // Allow the 'value' attribute for <option>
								 'selected' => array(), // Allow 'selected' to retain the selected state
							 ),
						 ) );
						 
						?>
					</select>

				</div>

			<?php
			} //end if
			?>
			<?php
			if(webinarignition_fs()->is__premium_only()){
				$statusCheck = WebinarignitionLicense::webinarignition_get_license_level(); // Added premium check
				$site_url = get_site_url(); 
				$statusCheck = new stdClass();

				$statusCheck->switch = 'free';
				$statusCheck->slug = 'free';
				$statusCheck->licensor = '';
				$statusCheck->is_free = 1;
				$statusCheck->is_dev = '';
				$statusCheck->is_registered = '';
				$statusCheck->title = 'Free';
				$statusCheck->member_area = '';
				$statusCheck->is_pending_activation = 1;
				$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
				$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
				$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
				$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
				$statusCheck->name = '';
			}
			else{
				$site_url = get_site_url(); 
				$statusCheck = new stdClass();

				$statusCheck->switch = 'free';
				$statusCheck->slug = 'free';
				$statusCheck->licensor = '';
				$statusCheck->is_free = 1;
				$statusCheck->is_dev = '';
				$statusCheck->is_registered = '';
				$statusCheck->title = 'Free';
				$statusCheck->member_area = '';
				$statusCheck->is_pending_activation = 1;
				$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
				$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
				$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
				$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
				$statusCheck->name = '';
			}
			$shortcode_string = $shortcode_string_new = '[wi_webinar_block id="' . $ID . '" block="reg_optin_section" readonly="false" background_color="transparent" contrast_color="example: #fff"]';
			$shortcode_string_link = '';
			$is_eg_webinar = strtolower($webinar_data->webinar_date) === 'auto'; // is evergreen webinar
			if( webinarignition_fs()->is__premium_only() ){
				$is_basic_pro = in_array($statusCheck->switch, array('pro', 'basic'));
				if ( $is_basic_pro) {
					$shortcode_string_link = sprintf(' %s <a href="https://webinarignition.tawk.help/article/create-your-own-designed-webinar-landing-pages_webinar-registration-pages" target="_blank">%s</a>', esc_html__('Please use the new!', 'webinar-ignition'), esc_html__('Read more', 'webinar-ignition'));
				}else{
					$shortcode_string_link = sprintf(' <a href="https://webinarignition.tawk.help/article/create-your-own-designed-webinar-landing-pages_webinar-registration-pages" target="_blank">%s</a>', esc_html__('Read more', 'webinar-ignition'));
				}
			}else{
				$shortcode_string_link = sprintf(' <a href="https://webinarignition.tawk.help/article/create-your-own-designed-webinar-landing-pages_webinar-registration-pages" target="_blank">%s</a>', esc_html__('Read more', 'webinar-ignition'));
			}
		
			?>

			<!-- NEW SHORTCODE -->
			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php echo esc_html_e('Registration Shortcode', 'webinar-ignition'); ?>

					<span class="weDashSectionIcon"><i class="icon-code"></i></span>
				</span>

				<br clear="right">
				<p class="code-example">
					<span class="code-example-value"><?php echo esc_attr($shortcode_string); ?></span>
					<span class="code-example-copy"><?php echo esc_html__('copy', 'webinar-ignition'); ?></span>
					<span class="code-example-copied"><?php echo esc_html__('Copied. Input into your content!', 'webinar-ignition'); ?></span>
				</p>
				<span style="float:right;"><?php echo wp_kses_post($shortcode_string_link); ?>&nbsp;</span>

				<div style="clear:both; margin-top: 15px">
					<p class="wi-reg-pages-panel__lead" style="margin:0;">
						<?php esc_html_e( 'Attach, activate, set default, or detach registration pages in the setup checklist panel above. Changes save instantly. No Save & Update needed for page linking.', 'webinar-ignition' ); ?>
					</p>
				</div>
			</div>

		</div>


	</div>

	<br clear="left" />

	<!-- NEW AREA END -->


	<div style="" class="wi-bottom-btns-wrap">
		<?php // P102: legacy statsDashbord (total_lp/ty/live/replay) removed — funnel chart is the source of truth. ?>

		<div class="editableSectionHeading2" style="display:none;">

			<?php
			// Display Leads For This App
			$getVersion = 'webinarignition_leads';
			$table_db_name = $wpdb->prefix . $getVersion;

			$ID = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null;

			// Sanitize input values
			$ID = intval($ID); // Ensure $ID is an integer

			// Prepare and execute the queries
			$leads = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d",
					$ID
				),
				OBJECT
			);

			$leads2 = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d",
					$ID
				),
				ARRAY_A
			);

			$totalLeads = count($leads2);
			?>

			<div class="editableSectionTitle">
				<i class="icon-user"></i>
				<?php esc_html_e('Manage Your Leads', 'webinar-ignition'); ?> ( <?php esc_html_e('Total Leads:', 'webinar-ignition'); ?> <?php echo esc_html($totalLeads); ?> )
			</div>

			<div class="editableSectionToggle">
				<!-- <i class="toggleIcon  icon-chevron-down "></i> -->
			</div>

			<br clear="all" />

		</div>

		<div class="leads" style="clear: both; display:none;">
			<table id="leads" class="table table-striped table-bordered">
				<thead>
					<tr>
						<th><i class="icon-user" style="margin-right: 5px;"></i><?php esc_html_e('Full Name', 'webinar-ignition'); ?></th>
						<th><i class="icon-envelope-alt" style="margin-right: 5px;"></i><?php esc_html_e('Email Address', 'webinar-ignition'); ?></th>
						<th><i class="icon-mobile-phone" style="margin-right: 5px;"></i><?php esc_html_e('Phone', 'webinar-ignition'); ?></th>
						<th><i class="icon-calendar" style="margin-right: 5px;"></i><?php esc_html_e('Sign Up Date', 'webinar-ignition'); ?></th>
						<th width="70"><i class="icon-trash" style="margin-right: 5px;"></i> <?php esc_html_e('delete', 'webinar-ignition'); ?></th>
					</tr>
				</thead>
				<tbody>

					<?php
					foreach ($leads as $leads) {
					?>
						<tr id="table_lead_<?php echo esc_attr($leads->ID); ?>">
							<td><?php echo esc_html($leads->name); ?></td>
							<td><?php echo esc_html($leads->email); ?></td>
							<td><?php echo esc_html($leads->phone); ?></td>
							<td><?php echo esc_html($leads->created); ?></td>
							<td>
								<center><i class="icon-remove delete_lead" lead_id="<?php echo esc_attr($leads->ID); ?>"></i></center>
							</td>
						</tr>
					<?php
					}
					?>

				</tbody>
			</table>
		</div>

	</div>

	<br clear="all" />

	<div class="wi-bottom-btns-wrap" style="border-top: 1px dotted #e2e2e2; padding-top: 15px; margin-top: 25px; ">
		<span style="float: right;" id="deleteCampaign"
			data-nonce="<?php echo esc_attr(wp_create_nonce('wi_delete_campaign_' . sanitize_text_field( wp_unslash( $_GET['id'] ) ) ) ); ?>" class="grey-btn"><i
				class="icon-trash" style="margin-right: 5px;"></i> <?php esc_html_e('Delete This Campaign', 'webinar-ignition'); ?></span>
		
		
				<a
				href="#TB_inline?width=637&height=550&inlineId=export-campaign" class="thickbox wi-color-dark">

				<span style="float: left;" id="exportCampaign" class="grey-btn"><i class="icon-magic"
					style="margin-right: 5px;"></i>
				<?php esc_html_e('Export Campaign', 'webinar-ignition'); ?></span></a>



		<?php // P102: legacy "Reset View Stats" removed — funnel chart replaces the old view counters. ?>
		<br clear="right" />
	</div>

	<!-- Export Modal -->
	<?php add_thickbox(); ?>
	<div id="export-campaign" style="display:none;">
		<p style="font-weight: bold; font-size: 18px;"><?php esc_html_e('Export Campaign Code:', 'webinar-ignition'); ?></p>
		<p><button type="button" id="download-campaign-code" class="button button-primary">
			Download Code
		</button></p>

		<p style="margin-top:-15px;"><?php esc_html_e('Copy & paste this code to the target website: Open the WebinarIgniton Dashboard, click the "Create a new webinar" button, select "Import campaign" from the drop-down menu, paste the code and click "Create new webinar".', 'webinar-ignition'); ?></p>
		<textarea onclick="this.select()"
			style="width:100%; height:250px;"><?php
			// One truth (§19): the same payload wi_export_campaign returns lives in
			// wi_campaign_export_payload() (inc/wi-capability-kernel.php), so the dashboard
			// export and the tool never drift apart.
			$wi_export_payload = function_exists( 'wi_campaign_export_payload' )
				? wi_campaign_export_payload( isset( $data->ID ) ? (int) $data->ID : ( isset( $ID ) ? (int) $ID : 0 ) )
				: $webinar_data;
			echo esc_textarea( wp_json_encode( $wi_export_payload, JSON_PRETTY_PRINT ) );
			?></textarea>
	</div>

	<?php
	// F4 (THEMA-wi-einladungstexte-speichern-verbessern): die abgesegneten Einladungstexte je
	// Kanal im Webinar-Edit anzeigen (E4). Nur lesbar; leer = es wird nichts angezeigt.
	if ( function_exists( 'wi_invite_texts_render_dashboard_block' ) ) {
		wi_invite_texts_render_dashboard_block( isset( $ID ) ? (int) $ID : 0 );
	}
	?>

</div>

