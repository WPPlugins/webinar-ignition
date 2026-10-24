/**
 * Human gate — the proof that a click came from a person and not from a script.
 *
 * Beside the existing counting, never instead of it. This file is self-contained on purpose:
 * assets/wi-funnel-events.js stays exactly as it is (it keeps posting "cta_click" for every
 * request), and nothing here can break it. It only ADDS the stricter "cta_click_human".
 *
 *   1. A trusted gesture must happen at least MIN_MS after the page started. Script-made clicks
 *      (element.click(), jQuery .trigger('click')) carry isTrusted === false and never count.
 *   2. Only then is the signed page token exchanged for a proof at the server.
 *   3. A click on an offer surface is reported once the proof is in — so a human who taps all
 *      three buttons still gives ONE answer, and a reload adds nothing.
 *
 * Nothing here fakes a user agent or a session: the server reads the real request.
 */
(function () {
	'use strict';

	var cfg = (window.WI_FUNNEL_EVENTS && window.WI_FUNNEL_EVENTS.human) ? window.WI_FUNNEL_EVENTS : null;
	if (!cfg || !cfg.ajaxUrl || !cfg.webinarId || !cfg.human.token) {
		return;
	}

	var MIN_MS = parseInt(cfg.human.minMs, 10) || 1200;
	var started = Date.now();
	var claimed = false;
	var resolved = false;
	var human = false;
	var waiting = [];

	function settle(ok) {
		resolved = true;
		human = ok === true;
		if (!human) {
			claimed = false; // a refused proof (e.g. too early) may be retried by a later gesture
		}
		var queue = waiting;
		waiting = [];
		for (var i = 0; i < queue.length; i++) {
			try {
				queue[i](human);
			} catch (e) {}
		}
	}

	function claim() {
		if (claimed) {
			return;
		}
		claimed = true;
		var body = new FormData();
		body.append('action', 'wi_human_proof');
		body.append('id', String(cfg.webinarId));
		body.append('token', String(cfg.human.token));
		if (window.fetch) {
			window.fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (j) { settle(!!(j && j.success)); })
				.catch(function () { settle(false); });
			return;
		}
		var xhr = new XMLHttpRequest();
		xhr.open('POST', cfg.ajaxUrl, true);
		xhr.withCredentials = true;
		xhr.onload = function () {
			var ok = false;
			try {
				ok = !!(JSON.parse(xhr.responseText) || {}).success;
			} catch (e) {}
			settle(ok);
		};
		xhr.onerror = function () { settle(false); };
		xhr.send(body);
	}

	// Only a gesture the browser itself produced can start the proof.
	function onGesture(ev) {
		if (!ev || ev.isTrusted !== true) {
			return;
		}
		if (Date.now() - started < MIN_MS) {
			return; // faster than reading a page: not a human
		}
		claim();
	}

	['pointerdown', 'mousedown', 'touchstart', 'keydown'].forEach(function (type) {
		document.addEventListener(type, onGesture, true);
	});

	function report(idx) {
		idx = (idx === 0 || idx) ? String(idx) : 'default';
		var body = new FormData();
		body.append('action', 'wi_human_click');
		body.append('id', String(cfg.webinarId));
		body.append('lead', String(cfg.leadId || ''));
		body.append('token', String(cfg.human.token));
		body.append('cta_index', idx);
		if (navigator.sendBeacon) {
			navigator.sendBeacon(cfg.ajaxUrl, body);
			return;
		}
		var xhr = new XMLHttpRequest();
		xhr.open('POST', cfg.ajaxUrl, true);
		xhr.withCredentials = true;
		xhr.send(body);
	}

	/**
	 * The CTA surfaces this gate watches. Kept byte-identical to the selector in
	 * assets/wi-funnel-events.js (the click listener there) on purpose: both must recognise the
	 * same buttons, otherwise the raw and the human number would count different things.
	 */
	var CTA_CLICK_SELECTOR = '.ctaArea a, .ctaArea button, .additionalCTA a, .wi-cta, [data-wi-cta], .cta-overlay-show-icon, .sidebarCTA a';

	/**
	 * Resolve a clicked element to its stable CTA index token. Mirror of ctaIndexOf() in
	 * assets/wi-funnel-events.js — same attributes, same fallback, so both counters agree on
	 * which offer a click belongs to.
	 *
	 * @param {Element} el Clicked element.
	 * @return {string} Index token.
	 */
	function ctaIndexOf(el) {
		var node = el && el.closest
			? el.closest('[data-cta-index],[data-cta-id],[id^="wi-cta-"],[id^="overlayCta"],[id^="orderBTN"]')
			: null;
		if (node) {
			var idx = node.getAttribute ? node.getAttribute('data-cta-index') : '';
			if (idx === null || idx === '') {
				idx = node.getAttribute ? node.getAttribute('data-cta-id') : '';
			}
			if (idx !== null && idx !== '') {
				return String(idx);
			}
			var m = (node.id || '').match(/(?:wi-cta-|overlayCta|orderBTN)([A-Za-z0-9]+)/);
			if (m && m[1]) {
				return m[1];
			}
		}
		return 'default';
	}

	// Own listener; the room's existing one keeps working untouched beside it.
	document.addEventListener(
		'click',
		function (ev) {
			var t = ev.target;
			if (!t || !t.closest || !t.closest(CTA_CLICK_SELECTOR)) {
				return;
			}
			if (!claimed) {
				if (Date.now() - started < MIN_MS) {
					return; // a click this early cannot follow a person reading the page
				}
				claim();
			}
			var idx = ctaIndexOf(t);
			if (resolved) {
				if (human) {
					report(idx);
				}
				return;
			}
			waiting.push(function (ok) {
				if (ok) {
					report(idx);
				}
			});
		},
		true
	);

	window.WIHuman = {
		ready: function () { return resolved; },
		ok: function () { return human === true; }
	};
})();
