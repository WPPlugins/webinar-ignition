(function ($) {
	$(document).ready(function () {
		const FULL_DASH_ARRAY = 283;
		const WARNING_THRESHOLD = 10;
		const ALERT_THRESHOLD = 5;

		const COLOR_CODES = {
			info: { color: "green" },
			warning: { color: "orange", threshold: WARNING_THRESHOLD },
			alert: { color: "red", threshold: ALERT_THRESHOLD },
		};

		function wiFormatCountdownSeconds(time) {
			const minutes = Math.floor(time / 60);
			let seconds = Math.floor(time % 60);
			if (seconds < 10) {
				seconds = "0" + seconds;
			}
			return minutes + ":" + seconds;
		}

		var webinar_type = wi_data.webinar_type;
		var show_timer = wi_data.show_timer;
		var wi_paused_interval = false;

		var WI_TIME_LIMIT = parseInt(wi_data.time_limit, 10) || 0;
		var wi_timeover_timeLeft = WI_TIME_LIMIT;
		let remainingPathColor = COLOR_CODES.info.color;

		const videoElement = document.querySelector("video");

		jQuery(document.body).on("wi_start_timeout_countdown", function () {
			var el = document.getElementById("wi_count_down_5_mint");
			if (!el) {
				return;
			}
			if (wi_data.watch_quota_global && !show_timer && !wi_data.show_admin_orb) {
				return;
			}
			var root = document.getElementById("wi_live_admin_watch_root");
			if (root) {
				root.style.display = "block";
			}
			el.innerHTML =
				'<div class="base-timer">' +
				'<svg class="base-timer__svg" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg">' +
				'<g class="base-timer__circle">' +
				'<circle class="base-timer__path-elapsed" cx="50" cy="50" r="45"></circle>' +
				'<path id="base-timer-path-remaining" stroke-dasharray="283" class="base-timer__path-remaining ' +
				remainingPathColor +
				'" d="M 50, 50 m -45, 0 a 45,45 0 1,0 90,0 a 45,45 0 1,0 -90,0"></path>' +
				"</g></svg>" +
				'<span id="base-timer-label" class="base-timer__label">' +
				wiFormatCountdownSeconds(wi_timeover_timeLeft) +
				"</span></div>";
		});

		function wiTimeoverCalculateTimeFraction() {
			var total = parseInt(wi_data.watch_limit, 10) || WI_TIME_LIMIT || 1;
			if (total < 1) {
				total = 1;
			}
			return wi_timeover_timeLeft / total;
		}

		function wiTimeoverSetCircleDasharrayLive() {
			var circleDasharray = (wiTimeoverCalculateTimeFraction() * FULL_DASH_ARRAY).toFixed(0) + " 283";
			var element = document.getElementById("base-timer-path-remaining");
			if (element) {
				element.setAttribute("stroke-dasharray", circleDasharray);
			}
		}

		function wiTimeoverCalculateTimeFractionVideo() {
			var lim = WI_TIME_LIMIT || 1;
			const rawTimeFraction = wi_timeover_timeLeft / lim;
			return rawTimeFraction - (1 / lim) * (1 - rawTimeFraction);
		}

		function wiTimeoverSetCircleDasharrayVideo() {
			const circleDasharray =
				(wiTimeoverCalculateTimeFractionVideo() * FULL_DASH_ARRAY).toFixed(0) + " 283";
			var element = document.getElementById("base-timer-path-remaining");
			if (element) {
				element.setAttribute("stroke-dasharray", circleDasharray);
			}
		}

		function setRemainingPathColor(secs) {
			const alert = COLOR_CODES.alert;
			const warning = COLOR_CODES.warning;
			const info = COLOR_CODES.info;
			var pathRemainingElement = document.getElementById("base-timer-path-remaining");
			if (!pathRemainingElement) {
				return;
			}
			if (secs <= alert.threshold) {
				pathRemainingElement.classList.remove(warning.color);
				pathRemainingElement.classList.add(alert.color);
			} else if (secs <= warning.threshold) {
				pathRemainingElement.classList.remove(info.color);
				pathRemainingElement.classList.add(warning.color);
			}
		}

		function wiLiveWatchAjaxPayload(base) {
			var p = base || {};
			if (wi_data.watch_quota_global) {
				p.watch_quota_global = 1;
			}
			return p;
		}

		function wiLiveWatchFinalize() {
			if (!wi_data.lead_id || !wi_data.finalize_nonce || !wi_data.ajax_url) {
				return;
			}
			$.post(
				wi_data.ajax_url,
				wiLiveWatchAjaxPayload({
					action: "wi_live_watch_finalize",
					nonce: wi_data.finalize_nonce,
					lead_id: wi_data.lead_id,
				})
			);
		}

		var liveTimerInterval = null;
		var liveHeartbeatInterval = null;
		var wiServerRemainBase = 0;
		var wiLastHbAtMs = Date.now();

		function wiLiveSyncedRemaining() {
			return Math.max(0, wiServerRemainBase - Math.floor((Date.now() - wiLastHbAtMs) / 1000));
		}

		function wiAdminOrbCaptionBucket(secs) {
			var plan = wi_data.orb_plan || "capped40";
			var left = parseInt(secs, 10);
			if (isNaN(left) || left <= 0) {
				return "zero";
			}
			if (left <= 60) {
				return "last";
			}
			if (plan !== "essential" && left <= 300) {
				return "warn5";
			}
			return "early";
		}

		function wiUpdateAdminOrbCaption(secs) {
			if (!wi_data.needs_upgrade_style) {
				return;
			}
			var captions = wi_data.orb_captions || {};
			var ctas = wi_data.orb_ctas || {};
			var bucket = wiAdminOrbCaptionBucket(secs);
			var line = captions[bucket] || captions.early || "";
			var cta = ctas[bucket] || ctas.zero || "Upgrade here";
			var lineEl = document.getElementById("wi_live_admin_watch_upgrade_line");
			var ctaEl = document.getElementById("wi_live_admin_watch_upgrade_cta");
			if (lineEl) {
				lineEl.textContent = line;
			}
			if (ctaEl) {
				ctaEl.textContent = cta;
			}
		}

		if (wi_data.live_watch_tick && wi_data.lead_id && wi_data.heartbeat_nonce && wi_data.ajax_url && webinar_type === "live") {
			var hbSec = 20;
			function wiLiveWatchDoHeartbeat() {
				$.post(
					wi_data.ajax_url,
					wiLiveWatchAjaxPayload({
						action: "wi_live_watch_heartbeat",
						nonce: wi_data.heartbeat_nonce,
						lead_id: wi_data.lead_id,
					})
				)
					.done(function (res) {
						var p = res && res.success && res.data ? res.data : res && res.data ? res.data : res;
						if (p && p.remaining !== undefined && p.remaining !== null) {
							var r = parseInt(p.remaining, 10);
							if (!isNaN(r) && r >= 0) {
								wiServerRemainBase = r;
								wiLastHbAtMs = Date.now();
								wi_timeover_timeLeft = wiLiveSyncedRemaining();
								var tl = $("#base-timer-label");
								if (tl.length) {
									tl.html(wiFormatCountdownSeconds(wi_timeover_timeLeft));
								}
								wiTimeoverSetCircleDasharrayLive();
								wiUpdateAdminOrbCaption(wi_timeover_timeLeft);
							}
						}
						if (p && (p.blocked === true || p.blocked === 1)) {
							if (liveTimerInterval) {
								clearInterval(liveTimerInterval);
								liveTimerInterval = null;
							}
							if (liveHeartbeatInterval) {
								clearInterval(liveHeartbeatInterval);
								liveHeartbeatInterval = null;
							}
							wiLiveWatchFinalize();
							window.setTimeout(function () {
								window.location.reload();
							}, 400);
						}
					})
					.fail(function () {});
			}
			window.setTimeout(wiLiveWatchDoHeartbeat, 600);
			liveHeartbeatInterval = setInterval(wiLiveWatchDoHeartbeat, hbSec * 1000);
		}

		if (show_timer && webinar_type === "live") {
			var wiOrbTotal = parseInt(wi_data.watch_limit, 10);
			if (!wiOrbTotal || wiOrbTotal < 1) {
				wiOrbTotal = WI_TIME_LIMIT || 300;
			}
			var tlInit = parseInt(wi_data.time_limit, 10);
			if (isNaN(tlInit) || tlInit < 0) {
				tlInit = wiOrbTotal;
			}
			wiServerRemainBase = tlInit;
			wiLastHbAtMs = Date.now();
			wi_timeover_timeLeft = wiLiveSyncedRemaining();

			var rootLive = document.getElementById("wi_live_admin_watch_root");
			var mintLive = document.getElementById("wi_count_down_5_mint");
			if (rootLive) {
				rootLive.style.display = "block";
			}
			if (mintLive) {
				mintLive.style.display = "block";
			}
			if (wi_data.needs_upgrade_style) {
				var capPar = document.getElementById("wi_live_admin_watch_upgrade_caption_par");
				if (capPar) {
					capPar.style.display = "block";
				}
				wiUpdateAdminOrbCaption(wi_timeover_timeLeft);
			}
			jQuery(document.body).trigger("wi_start_timeout_countdown");
			wiTimeoverSetCircleDasharrayLive();

			var wiAutoCloseDone = false;
			function wiMaybeAutoCloseThenFinalize() {
				if (wiAutoCloseDone) {
					return;
				}
				wiAutoCloseDone = true;
				wiUpdateAdminOrbCaption(0);
				function wiFinalizeAndReload() {
					wiLiveWatchFinalize();
					window.setTimeout(function () {
						window.location.reload();
					}, 400);
				}
				if (
					wi_data.auto_close_on_zero &&
					parseInt(wi_data.webinar_campaign_id, 10) > 0 &&
					wi_data.auto_close_nonce &&
					wi_data.ajax_url
				) {
					$.post(wi_data.ajax_url, {
						action: "wi_live_watch_auto_close_webinar",
						nonce: wi_data.auto_close_nonce,
						webinar_id: wi_data.webinar_campaign_id,
					}).always(function () {
						wiFinalizeAndReload();
					});
					return;
				}
				// Fallback: finalize + reload so nobody stays in an open room after the cap.
				wiFinalizeAndReload();
			}

			liveTimerInterval = setInterval(function () {
				wi_timeover_timeLeft = wiLiveSyncedRemaining();
				var timerLabel = $("#base-timer-label");
				if (timerLabel.length) {
					timerLabel.html(wiFormatCountdownSeconds(wi_timeover_timeLeft));
				}
				setRemainingPathColor(wi_timeover_timeLeft);
				wiTimeoverSetCircleDasharrayLive();
				wiUpdateAdminOrbCaption(wi_timeover_timeLeft);
				if (wi_timeover_timeLeft <= 0) {
					if (liveTimerInterval) {
						clearInterval(liveTimerInterval);
						liveTimerInterval = null;
					}
					if (liveHeartbeatInterval) {
						clearInterval(liveHeartbeatInterval);
						liveHeartbeatInterval = null;
					}
					wiMaybeAutoCloseThenFinalize();
				}
			}, 1000);
		} else if (wi_data.show_admin_orb && webinar_type === "live") {
			// Quota exhausted / cooldown: still show host orb + upgrade (no auto-close loop).
			WI_TIME_LIMIT = parseInt(wi_data.time_limit, 10) || 0;
			wi_timeover_timeLeft = WI_TIME_LIMIT;
			var rootStatic = document.getElementById("wi_live_admin_watch_root");
			var mintStatic = document.getElementById("wi_count_down_5_mint");
			if (rootStatic) {
				rootStatic.style.display = "block";
			}
			if (mintStatic) {
				mintStatic.style.display = "block";
			}
			if (wi_data.needs_upgrade_style) {
				var capStatic = document.getElementById("wi_live_admin_watch_upgrade_caption_par");
				if (capStatic) {
					capStatic.style.display = "block";
				}
				wiUpdateAdminOrbCaption(wi_timeover_timeLeft);
			}
			jQuery(document.body).trigger("wi_start_timeout_countdown");
			wiTimeoverSetCircleDasharrayLive();
		}

		if (
			(wi_data.is_preview || wi_data.webinar_live_video) &&
			!(show_timer && webinar_type === "live") &&
			!wi_data.watch_quota_global
		) {
			WI_TIME_LIMIT = parseInt(wi_data.time_limit, 10) || 0;
			wi_timeover_timeLeft = WI_TIME_LIMIT;
			if (WI_TIME_LIMIT > 0 || wi_data.is_preview) {
				jQuery(document.body).trigger("wi_start_timeout_countdown");
			}
		}

		if (videoElement) {
			videoElement.addEventListener("timeupdate", function () {
				if (!wi_paused_interval) {
					const videoCurrentTime = videoElement.currentTime;

					wi_timeover_timeLeft = WI_TIME_LIMIT - videoCurrentTime;

					if (wi_timeover_timeLeft <= 300) {
						var box = document.getElementById("wi_count_down_5_mint");
						var rootBox = document.getElementById("wi_live_admin_watch_root");
						if (rootBox && (show_timer || wi_data.show_admin_orb || !wi_data.watch_quota_global)) {
							rootBox.style.display = "block";
						}
						if (box && (show_timer || wi_data.show_admin_orb || !wi_data.watch_quota_global)) {
							box.style.display = "block";
						}
					} else {
						var box2 = document.getElementById("wi_count_down_5_mint");
						var rootBox2 = document.getElementById("wi_live_admin_watch_root");
						if (rootBox2) {
							rootBox2.style.display = "none";
						}
						if (box2) {
							box2.style.display = "none";
						}
					}

					if (wi_timeover_timeLeft <= 0) {
						if (videoElement.pause) {
							videoElement.pause();
						}
						return;
					}

					var timerLabel = document.getElementById("base-timer-label");
					if (timerLabel) {
						timerLabel.innerHTML = wiFormatCountdownSeconds(wi_timeover_timeLeft);
					}
					wiTimeoverSetCircleDasharrayVideo();
					setRemainingPathColor(wi_timeover_timeLeft);
				}
			});
		}
	});
})(jQuery);
