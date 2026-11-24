/**
 * wi-voice-input: one capability check for every speech input surface.
 *
 * Plan: ~/.opencode/plan/spracheingabe.md, steps S1 and S2 (2026-11-21).
 * No framework, ES5, no dependencies, no user-facing text: callers own the words.
 */
(function () {
	'use strict';

	var root = typeof window !== 'undefined' ? window : this;
	var availability = null;
	// What the browser's own available() said, when it said a named state. Kept apart from
	// availability on purpose: "unavailable" is the browser answering that it cannot listen
	// (Firefox 160 exposes the interface and says exactly that), while a failed or rejected
	// probe says nothing about the service. The two send the host to different next steps:
	// record instead, or wait and retry.
	var probeAnswer = null;

	function nav() {
		try {
			return root.navigator || null;
		} catch (e) {
			return null;
		}
	}

	function mediaDevices() {
		var n = nav();
		try {
			return (n && n.mediaDevices) ? n.mediaDevices : null;
		} catch (e) {
			return null;
		}
	}

	function speechCtor() {
		var api = null;
		try {
			api = root.SpeechRecognition || root.webkitSpeechRecognition || null;
		} catch (e) {
			api = null;
		}
		return (typeof api === 'function') ? api : null;
	}

	function isBrave() {
		var n = nav();
		return !!(n && n.brave && typeof n.brave.isBrave === 'function');
	}

	function context() {
		try {
			if (root.isSecureContext === true) {
				return 'secure';
			}
		} catch (e) {
			/* fall through to the address check */
		}
		var loc = null;
		try {
			loc = root.location || null;
		} catch (e) {
			loc = null;
		}
		if (!loc) {
			return 'insecure';
		}
		if (loc.protocol === 'https:') {
			return 'secure';
		}
		if (loc.hostname === 'localhost' || loc.hostname === '127.0.0.1') {
			return 'secure';
		}
		return 'insecure';
	}

	function baseLive() {
		if (context() !== 'secure') {
			return false;
		}
		if (isBrave()) {
			return false;
		}
		return speechCtor() !== null;
	}

	function live() {
		if (availability !== null) {
			return availability;
		}
		return baseLive();
	}

	function probe(locale) {
		var api = speechCtor();
		if (context() !== 'secure' || isBrave() || !api) {
			availability = false;
			probeAnswer = null;
			return Promise.resolve(false);
		}
		if (typeof api.available !== 'function') {
			availability = null;
			probeAnswer = null;
			return Promise.resolve(true);
		}
		var n = nav();
		var lang = locale || (n && n.language) || 'en-US';
		var asked;
		try {
			// Current Chrome and Edge (measured 2026-11-21, Chrome 157): available() takes a
			// SpeechRecognitionOptions dictionary and throws without it. Older builds take no
			// argument. Neither shape is a reason to lock the method: an unusable probe means
			// "unknown", and the real answer comes from the first attempt (causeForError).
			asked = api.available({ langs: [lang] });
		} catch (e) {
			try {
				asked = api.available();
			} catch (e2) {
				availability = null;
				probeAnswer = 'unknown';
				return Promise.resolve(true);
			}
		}
		return Promise.resolve(asked).then(function (value) {
			// Any definite answer that says "cannot listen" is a capability answer: the named
			// state 'unavailable' and the old boolean false mean the same thing. Only a probe
			// that never answered stays 'unknown'.
			availability = probeUsable(value);
			probeAnswer = availability ? 'available' : 'unavailable';
			return availability;
		}, function () {
			availability = null;
			probeAnswer = 'unknown';
			return true;
		});
	}

	/**
	 * Reads SpeechRecognition.available() the way MDN defines it.
	 *
	 * The interface answers with a string: 'available', 'downloadable', 'downloading' or
	 * 'unavailable'. Only 'unavailable' blocks; the other two non-available states still
	 * mean the recognizer can be used (the model downloads first). Old implementations
	 * return a boolean, which means what it says.
	 *
	 * @param {string|boolean} value Raw return of available().
	 * @return {boolean} True when live dictation may start.
	 */
	function probeUsable(value) {
		if (typeof value === 'string') {
			if ('unavailable' === value.toLowerCase()) {
				return false;
			}
			// 'available', 'downloadable', 'downloading' and any future named state.
			return '' !== value;
		}
		return !!value;
	}

	function record() {
		if (context() !== 'secure') {
			return false;
		}
		var md = mediaDevices();
		if (!md || typeof md.getUserMedia !== 'function') {
			return false;
		}
		return typeof root.MediaRecorder === 'function';
	}

	function device() {
		var md = mediaDevices();
		if (!md || typeof md.enumerateDevices !== 'function') {
			return Promise.resolve(null);
		}
		return Promise.resolve(md.enumerateDevices()).then(function (list) {
			if (!list || typeof list.length !== 'number') {
				return null;
			}
			for (var i = 0; i < list.length; i++) {
				if (list[i] && list[i].kind === 'audioinput') {
					return true;
				}
			}
			return false;
		}, function () {
			return null;
		});
	}

	function permission() {
		var n = nav();
		var perms = null;
		try {
			perms = n && n.permissions;
		} catch (e) {
			perms = null;
		}
		if (!perms || typeof perms.query !== 'function') {
			return Promise.resolve('unknown');
		}
		var asked = null;
		try {
			asked = perms.query({ name: 'microphone' });
		} catch (e) {
			return Promise.resolve('unknown');
		}
		return Promise.resolve(asked).then(function (status) {
			var state = status && status.state;
			if (state === 'granted' || state === 'denied' || state === 'prompt') {
				return state;
			}
			return 'unknown';
		}, function () {
			return 'unknown';
		});
	}

	/**
	 * Which row of the plan's cause table applies right now (§5a), or '' when both methods work.
	 *
	 * The rows are checked in the plan's order and the first match wins: HTTPS, microphone,
	 * permission, Brave, record-only, nothing, and last the live service itself. The ids are
	 * the keys the callers look their sentence up with; this module carries no words.
	 *
	 * @param {string} [locale] Language for the availability probe, e.g. 'de-DE'.
	 * @return {Promise<string>} 'insecure' | 'no-device' | 'denied' | 'brave' |
	 *                           'record-only' | 'none' | 'no-service' | ''
	 */
	function cause(locale) {
		if (context() !== 'secure') {
			return Promise.resolve('insecure');
		}
		return Promise.all([device(), permission()]).then(function (answers) {
			var hasDevice = answers[0];
			var permissionState = answers[1];
			if (hasDevice === false) {
				return 'no-device';
			}
			if (permissionState === 'denied') {
				return 'denied';
			}
			// Rows 4 to 6 ask whether the BROWSER has the live path at all, not whether the
			// service answered. A dead service is its own row (7), so a cached probe result must
			// not turn "record-only" into "no-service".
			var liveInBrowser = baseLive();
			if (!liveInBrowser && isBrave()) {
				return 'brave';
			}
			if (!liveInBrowser && record()) {
				return 'record-only';
			}
			if (!liveInBrowser && !record()) {
				return 'none';
			}
			// The service itself is the last row. Its probe is cached by probe(): one check per
			// page, not one per menu opening, until a caller resets the module.
			var settle = function () {
				if ('unavailable' === probeAnswer) {
					// The browser itself says it cannot listen live (measured 2026-11-21:
					// Firefox 160 exposes the interface and answers 'unavailable'). That is
					// "record instead", not "the service is down": waiting and retrying would
					// be a false next step while recording works right now.
					return record() ? 'record-only' : 'none';
				}
				return live() ? '' : 'no-service';
			};
			if (availability === null) {
				return probe(locale).then(settle);
			}
			return settle();
		});
	}

	/**
	 * What a control may offer right now: the cause and each method's truth.
	 *
	 * A blocking cause (no HTTPS, no microphone, denied permission) locks both methods.
	 * Brave, record-only and a dead live service lock live and keep recording, which is
	 * exactly what §5a says. When the cause is '', the method checks decide.
	 *
	 * @return {Promise<{cause:string,live:boolean,record:boolean}>}
	 */
	function guide() {
		return cause().then(function (value) {
			var recordAllowed = (value === '' || value === 'brave' || value === 'record-only' || value === 'no-service');
			return {
				cause: value,
				live: value === '' && live(),
				record: recordAllowed && record()
			};
		});
	}

	/**
	 * One sentence for a guide cause, from the caller's own sentence map.
	 *
	 * The module owns no words: it joins the reason and the next step the caller handed in,
	 * so the four method controls speak the same shape without copying the join four times.
	 *
	 * @param {string} value Cause from cause()/guide().
	 * @param {Object} hints Map cause -> {reason, action}.
	 * @return {string} Sentence, or '' when there is nothing to say.
	 */
	function hint(value, hints) {
		if (!value || !hints || !hints[value]) {
			return '';
		}
		var entry = hints[value];
		var reason = entry.reason || '';
		var action = entry.action || '';
		if (reason && action) {
			return reason + ' ' + action;
		}
		return reason || action;
	}

	/**
	 * The cause a recognizer error code stands for.
	 *
	 * The console gets these codes from the browser instead of a measurement. Mapping them
	 * here keeps one vocabulary. Every real code names a cause: a code the four rules do not
	 * know still means the live attempt failed, and sentence 7 (the service is not answering)
	 * is the honest fallback. An empty code means "no code", the caller measures with guide().
	 *
	 * @param {string} code SpeechRecognition error code.
	 * @return {string} Cause id, or '' for an empty code.
	 */
	function causeForError(code) {
		if (!code) {
			return '';
		}
		if ('network' === code) {
			return 'no-service';
		}
		if ('audio-capture' === code) {
			return 'no-device';
		}
		if ('service-not-allowed' === code) {
			return 'brave';
		}
		if ('not-allowed' === code || 'PermissionDeniedError' === code || 'NotAllowedError' === code) {
			return 'denied';
		}
		return 'no-service';
	}

	function reason() {
		if (context() !== 'secure') {
			return 'insecure';
		}
		if (!record()) {
			return 'no-record';
		}
		if (!live()) {
			return 'no-live';
		}
		return null;
	}

	function can(method) {
		if (method === 'live') {
			return live();
		}
		if (method === 'record') {
			return record();
		}
		return false;
	}

	function reset() {
		availability = null;
		probeAnswer = null;
	}

	root.wiVoice = {
		context: context,
		live: live,
		probe: probe,
		record: record,
		device: device,
		permission: permission,
		cause: cause,
		guide: guide,
		hint: hint,
		causeForError: causeForError,
		reason: reason,
		can: can,
		reset: reset
	};
})();
