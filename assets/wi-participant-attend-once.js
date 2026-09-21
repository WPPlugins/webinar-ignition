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

	var done = !!w.__wiAttendedDone;
	var pending = false;
	var attempts = 0;
	var maxAttempts = 3;

	function tryFire() {
		if (done || pending || w.__wiAttendedDone) {
			done = true;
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
			if (resp && resp.success) {
				done = true;
				w.__wiAttendedDone = true;
			}
		});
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

	$(w).on('load.wiAttendOnce', function () {
		schedulePassive();
	});
})(jQuery, window);
