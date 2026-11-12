/**
 * Participant attend sentinel: fire on live-room enter (countdown or live).
 * - First attempt on DOM ready (room enter).
 * - One retry at 16s if lead_mark_attending did not succeed yet.
 * - Single POST to WordPress admin-ajax: lead_mark_attending (sets lead_status='attending',
 *   does NOT fire the "attended" webhook — promotion requires ≥30s engaged via wi_funnel_event watch_ok).
 */
(function ($, w) {
	'use strict';

	var cfg = w.WI_PARTICIPANT_ATTEND || null;
	if (!cfg || parseInt(cfg.block, 10) === 1) {
		return;
	}
	if (w.__wiParticipantAttendOnceBoot) {
		return;
	}
	w.__wiParticipantAttendOnceBoot = 1;

	// #Replay-Writer (2026-11-05): the classic template's 30s timer carries neither live nor
	// replay on a shortcode/page-builder room. Live is written by the server when the room opens;
	// replay has no writer at all. This sentinel covers the replay surface as well, so a
	// participant who watches the replay is counted there, and only there.
	var surface = 'live';
	try {
		var q = new URLSearchParams(w.location.search);
		if ((q.get('wi_state') || '').toLowerCase() === 'replay' || q.has('replay') || (q.get('watch_type') || '').toLowerCase() === 'replay') {
			surface = 'replay';
		}
	} catch (e) {}

	var replayElapsed = 0;
	var replayLast = null;
	var replayDone = false;
	var replayTries = 0;
	var replayStarted = null;
	var replayTimer = null;
	var nowMs = function () {
		return (w.performance && w.performance.now) ? w.performance.now() : Date.now();
	};

	function replayStop() {
		replayDone = true;
		if (replayTimer !== null) {
			w.clearInterval(replayTimer);
			replayTimer = null;
		}
	}

	function replayTick() {
		if (replayDone) {
			return;
		}
		var now = nowMs();
		if (replayLast !== null && !w.document.hidden && (typeof w.document.hasFocus !== 'function' || w.document.hasFocus())) {
			var delta = now - replayLast;
			if (delta > 0 && delta < 5000) {
				replayElapsed += delta;
			}
		}
		replayLast = now;
		if (replayElapsed < 30000 || replayTries >= 3) {
			return;
		}
		replayElapsed = 0;
		replayTries += 1;
		if (!cfg.ajax_url || !cfg.nonce || !cfg.webinar_id || !cfg.lead_id) {
			replayStop();
			return;
		}
		$.post(cfg.ajax_url, {
			action: 'webinarignition_update_view_status',
			security: cfg.nonce,
			id: cfg.webinar_id,
			lead_id: cfg.lead_id,
			online_secs: 30,
			surface: 'replay'
		}).done(function (resp) {
			var data = resp && resp.data ? resp.data : {};
			if (data.replay_recorded) {
				replayStop();
				return;
			}
			if (data.window_state === 'after') {
				// Replay window open but nothing written (e.g. already marked): a few tries, then stop.
				if (replayTries >= 3) {
					replayStop();
				}
				return;
			}
			// Before/live: the replay window is not open yet. Keep watching, but not forever.
			replayTries = 0;
			replayElapsed = 0;
			if (replayStarted !== null && nowMs() - replayStarted > 7200000) {
				replayStop();
			}
		});
	}

	function startReplayWatch() {
		if (w.__wiReplayWatchBoot) {
			return;
		}
		w.__wiReplayWatchBoot = 1;
		replayLast = nowMs();
		replayStarted = replayLast;
		replayTimer = w.setInterval(replayTick, 1000);
		w.document.addEventListener('visibilitychange', function () {
			replayLast = nowMs();
		});
	}

	var done = !!w.__wiAttendedDone;
	var pending = false;
	var attempts = 0;
	var maxAttempts = 3;

	function tryFire() {
		if (done || pending || w.__wiAttendedDone) {
			done = true;
			return;
		}
		// A tab left open in the background is not attendance. Fire when the person
		// really looks at the room (visible tab); the visibility listener below retries.
		if (w.document && w.document.hidden) {
			return;
		}
		if (!cfg.ajax_url || !cfg.nonce || !cfg.webinar_id || !cfg.lead_id) {
			return;
		}
		attempts += 1;
		if (attempts > maxAttempts) {
			return;
		}

		pending = true;
		var attend = $.post(cfg.ajax_url, {
			action: 'webinarignition_lead_mark_attending',
			nonce: cfg.nonce,
			webinar_id: cfg.webinar_id,
			lead_id: cfg.lead_id
		});

		attend.always(function () {
			pending = false;
		});
		attend.done(function (resp) {
			var data = resp && resp.data ? resp.data : {};
			if (data.window_state === 'before') {
				// The room is open but the webinar has not started: opening the countdown page
				// is not attendance. Try again when the start is reached (server clock).
				var wait = parseInt(data.starts_in, 10) || 60;
				attempts = 0;
				w.setTimeout(tryFire, Math.min(Math.max(wait + 2, 30), 21600) * 1000);
				return;
			}
			if (resp && resp.success) {
				done = true;
				w.__wiAttendedDone = true;
			}
		});
	}

	if (surface === 'replay') {
		startReplayWatch();
		return;
	}

	w.wiTryMarkLeadAttending = tryFire;

	var passivePlanned = false;
	function schedulePassive() {
		if (passivePlanned) {
			return;
		}
		passivePlanned = true;
		tryFire();
		w.setTimeout(tryFire, 16000);
	}

	$(function () {
		schedulePassive();
	});

	document.addEventListener('visibilitychange', function () {
		if (!document.hidden) {
			attempts = 0;
			tryFire();
		}
	});

	$(w).on('load.wiAttendOnce', function () {
		schedulePassive();
	});
})(jQuery, window);
