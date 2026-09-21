/**
 * P102 / P116 Funnel middle events: CTA impression + click, honest watch threshold (room pages).
 * Does not modify Live-CTA a312 internals — listens for CTA surfaces + trusted wi_cta_show.
 */
(function () {
	'use strict';
	var cfg = window.WI_FUNNEL_EVENTS || null;
	if (!cfg || !cfg.ajaxUrl || !cfg.webinarId) {
		return;
	}

	function post(step, extra) {
		try {
			var body = new FormData();
			body.append('action', 'wi_funnel_event');
			body.append('id', String(cfg.webinarId));
			body.append('step', step);
			if (cfg.leadId) {
				body.append('lead', String(cfg.leadId));
			}
			if (extra) {
				for (var k in extra) {
					if (Object.prototype.hasOwnProperty.call(extra, k) && extra[k] !== null && extra[k] !== undefined && extra[k] !== '') {
						body.append(k, String(extra[k]));
					}
				}
			}
			if (navigator.sendBeacon) {
				navigator.sendBeacon(cfg.ajaxUrl, body);
			} else {
				var xhr = new XMLHttpRequest();
				xhr.open('POST', cfg.ajaxUrl, true);
				xhr.send(body);
			}
		} catch (e) {}
	}

	// Resolve a CTA surface element to its stable index token (default | 0 | 1 | 2 ...).
	// Additional overlay panes carry ids like wi-cta-2-tab / overlayCta2 / orderBTN2;
	// the main overlay carries data-cta-index="default".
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

	// Session-once impression dedupe per CTA index (server also dedupes per lead/session).
	function impressionKey(idx) {
		return 'wi_cta_imp_' + cfg.webinarId + '_' + idx;
	}
	function alreadyImpressed(idx) {
		try {
			return window.sessionStorage && sessionStorage.getItem(impressionKey(idx)) === '1';
		} catch (e) {
			return false;
		}
	}
	function markImpressed(idx) {
		try {
			if (window.sessionStorage) {
				sessionStorage.setItem(impressionKey(idx), '1');
			}
		} catch (e) {}
	}
	function fireImpression(idx) {
		idx = (idx === 0 || idx) ? String(idx) : 'default';
		if (alreadyImpressed(idx)) {
			return;
		}
		markImpressed(idx);
		post('cta_impression', { cta_index: idx });
	}

	// A CTA pane counts as shown only when displayed and not user-dismissed.
	function paneIsVisible(el) {
		if (!el || (el.classList && el.classList.contains('wi-cta-user-hidden'))) {
			return false;
		}
		return !!(el.offsetParent || (el.getClientRects && el.getClientRects().length));
	}

	var CTA_SELECTOR = '.ctaArea, .additionalCTA, .wi-cta, [data-wi-cta], .wi-cta-tab, [data-cta-index], .timedUnderArea, .sidebarCTA';

	// P0: IntersectionObserver >= 50% is a genuine impression (never fired from a click).
	function observeImpressions() {
		if (!('IntersectionObserver' in window)) {
			return;
		}
		var io = new IntersectionObserver(function (entries) {
			for (var i = 0; i < entries.length; i++) {
				var entry = entries[i];
				if (entry.isIntersecting && entry.intersectionRatio >= 0.5) {
					var el = entry.target;
					if (!(el.classList && el.classList.contains('wi-cta-user-hidden'))) {
						fireImpression(ctaIndexOf(el));
					}
				}
			}
		}, { threshold: [0.5] });
		var panes = document.querySelectorAll(CTA_SELECTOR);
		Array.prototype.forEach.call(panes, function (p) {
			io.observe(p);
		});
	}

	function bindImpressions() {
		observeImpressions();
		// Trusted secondary trigger: CTA reveal event carries the CTA index.
		if (window.jQuery) {
			window.jQuery(document).on('wi_cta_show', function (ev, ctaIndex) {
				var visible = document.querySelector('.wi-cta-tab:not(.wi-cta-user-hidden), .timedUnderArea:not(.wi-cta-user-hidden), .ctaArea:not(.wi-cta-user-hidden)');
				if (!visible || !paneIsVisible(visible)) {
					return;
				}
				var idx = (ctaIndex === 0 || ctaIndex) ? String(ctaIndex) : ctaIndexOf(visible);
				fireImpression(idx);
			});
		}
	}

	// Click = intent only. Never an impression.
	document.addEventListener(
		'click',
		function (ev) {
			var t = ev.target;
			if (!t || !t.closest) {
				return;
			}
			if (
				t.closest('.ctaArea a, .ctaArea button, .additionalCTA a, .wi-cta, [data-wi-cta], .cta-overlay-show-icon, .sidebarCTA a')
			) {
				post('cta_click', { cta_index: ctaIndexOf(t) });
			}
		},
		true
	);

	// P1: honest watch signal — count only seconds where the tab is visible and focused.
	var watchThresholdMs = Math.max(30000, parseInt(cfg.watchMs, 10) || 30000);
	var watchedMs = 0;
	var lastTick = null;
	var watchDone = false;

	function isEngaged() {
		if (document.hidden) {
			return false;
		}
		if (typeof document.hasFocus === 'function' && !document.hasFocus()) {
			return false;
		}
		return true;
	}
	function watchTick() {
		var now = (window.performance && performance.now) ? performance.now() : Date.now();
		if (lastTick !== null && isEngaged()) {
			var delta = now - lastTick;
			// Ignore long gaps (throttled/background timers) so seconds stay honest.
			if (delta > 0 && delta < 5000) {
				watchedMs += delta;
			}
		}
		lastTick = now;
		if (!watchDone && watchedMs >= watchThresholdMs) {
			watchDone = true;
			var secs = Math.round(watchedMs / 1000);
			post('watch_ok', { online_secs: secs });
			post('half_viewed', { online_secs: secs });
		}
	}

	function startWatchTracking() {
		watchTick();
		setInterval(watchTick, 1000);
		document.addEventListener('visibilitychange', function () {
			// Reset the tick baseline so hidden time is never credited.
			lastTick = (window.performance && performance.now) ? performance.now() : Date.now();
		});
	}

	function boot() {
		bindImpressions();
		post('joined');
		startWatchTracking();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	window.addEventListener('beforeunload', function () {
		post('exited', { online_secs: Math.round(watchedMs / 1000) });
	});
})();
