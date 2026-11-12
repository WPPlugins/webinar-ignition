/**
 * #A1138 / #A1209 — WP Dashboard funnel timeseries (presets, series toggles, compare, CSV).
 * #A1FDCOMPACT — compact card + "show more" (same pattern as the WI Overview widget).
 * #A1FDUTMNUM  — UTM chips carry per-channel numbers.
 * #A1FDFAST    — abort the previous request on rapid clicks; only the last answer counts.
 */
(function () {
	'use strict';

	var SERIES_VIS_KEY = 'wi_funnel_dash_series_vis';
	var DEFAULT_VIS = {
		unique: true,
		registered: true,
		attended: true,
		sold: true,
		overlay: true,
	};

	function ready(fn) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn);
		} else {
			fn();
		}
	}

	function fmtNum(n) {
		n = parseInt(n, 10) || 0;
		try {
			return n.toLocaleString();
		} catch (e) {
			return String(n);
		}
	}

	function getCfg() {
		return window.wiFunnelDash || {};
	}

	function loadSeriesVis() {
		var out = {};
		Object.keys(DEFAULT_VIS).forEach(function (k) {
			out[k] = DEFAULT_VIS[k];
		});
		try {
			var raw = window.localStorage.getItem(SERIES_VIS_KEY);
			if (!raw) {
				return out;
			}
			var parsed = JSON.parse(raw);
			if (parsed && typeof parsed === 'object') {
				Object.keys(DEFAULT_VIS).forEach(function (k) {
					if (typeof parsed[k] === 'boolean') {
						out[k] = parsed[k];
					}
				});
			}
		} catch (e) {
			/* ignore */
		}
		return out;
	}

	function saveSeriesVis(vis) {
		try {
			window.localStorage.setItem(SERIES_VIS_KEY, JSON.stringify(vis));
		} catch (e) {
			/* ignore */
		}
	}

	/**
	 * #A1FDCOMPACT: pin on click, open on hover-dwell (fine pointers only). Mirrors the WI
	 * Overview widget: 600 ms dwell, 8 px move tolerance, suppressed after unpin, close on leave.
	 */
	function initPeek(root) {
		if (!root || root.getAttribute('data-wi-fd-peek') === '1') {
			return;
		}
		var btn = root.querySelector('.wi-fd-peek');
		if (!btn) {
			return;
		}
		root.setAttribute('data-wi-fd-peek', '1');
		var cfg = getCfg();
		var label = root.querySelector('.wi-fd-peek-label');
		var labelMore = (cfg.i18n && cfg.i18n.showMore) || 'Show more';
		var labelLess = (cfg.i18n && cfg.i18n.showLess) || 'Show less';
		var pinned = false;
		var dwellMs = 600;
		var moveTolerance = 8;
		var hoverTimer = null;
		var suppressed = false;
		var lastX = 0;
		var lastY = 0;

		function setOpen(open) {
			root.classList.toggle('is-expanded', !!open);
			btn.setAttribute('aria-expanded', open ? 'true' : 'false');
			if (label) {
				label.textContent = open ? labelLess : labelMore;
			}
		}
		function clearDwell() {
			if (hoverTimer) {
				window.clearTimeout(hoverTimer);
				hoverTimer = null;
			}
		}
		function restartDwell() {
			clearDwell();
			if (suppressed || root.classList.contains('is-hover-open')) {
				return;
			}
			hoverTimer = window.setTimeout(function () {
				hoverTimer = null;
				root.classList.add('is-hover-open');
			}, dwellMs);
		}

		setOpen(false);
		btn.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopPropagation();
			pinned = !pinned;
			setOpen(pinned);
			clearDwell();
			if (!pinned) {
				suppressed = true;
				root.classList.remove('is-hover-open');
			}
		});

		if (!window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
			return;
		}
		root.addEventListener('mouseenter', function (e) {
			suppressed = false;
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		});
		root.addEventListener('mousemove', function (e) {
			if (Math.abs(e.clientX - lastX) < moveTolerance && Math.abs(e.clientY - lastY) < moveTolerance) {
				return;
			}
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		});
		root.addEventListener('wheel', function () {
			restartDwell();
		}, { passive: true });
		root.addEventListener('mouseleave', function () {
			clearDwell();
			suppressed = false;
			root.classList.remove('is-hover-open');
		});
	}

	function initDashboard(root) {
		if (!root || root.getAttribute('data-wi-fd-init') === '1') {
			return;
		}
		root.setAttribute('data-wi-fd-init', '1');
		var cfg = getCfg();
		var chartEl = root.querySelector('[data-role="chart"]');
		var legendEl = root.querySelector('[data-role="legend"]');
		var rangeBox = root.querySelector('[data-role="range"]');
		var compareBox = root.querySelector('[data-role="compare"]');
		var rangeMin = root.querySelector('[data-role="range-min"]');
		var rangeMax = root.querySelector('[data-role="range-max"]');
		var rangeFill = root.querySelector('[data-role="range-fill"]');
		var fromLabel = root.querySelector('[data-role="range-from-label"]');
		var toLabel = root.querySelector('[data-role="range-to-label"]');
		var daysCache = [];
		var debounceTimer = null;
		var seriesVis = loadSeriesVis();
		var activeFetch = null;

		// #A1UTMF: UTM chips on the WP-Dashboard widget (click one or several = AND).
		var utmWrap = root.querySelector('.wi-fd-utm');
		var utmChipsEl = utmWrap ? utmWrap.querySelector('.wi-fd-utm__chips') : null;
		var utmAll = [];
		if (utmWrap) {
			try {
				utmAll = JSON.parse(utmWrap.getAttribute('data-utm-all') || '[]') || [];
			} catch (e) {
				utmAll = [];
			}
		}
		// #LinkCode: value => the host's own source text, for the chip tooltip.
		var utmLabels = {};
		if (utmWrap) {
			try {
				utmLabels = JSON.parse(utmWrap.getAttribute('data-utm-labels') || '{}') || {};
			} catch (e) {
				utmLabels = {};
			}
		}
		var utmActive = [];
		function utmLow(s) { return String(s == null ? '' : s).toLowerCase(); }
		// #A1FDKEEPRANGE: the arguments a UTM chip toggle must re-send so the current view
		// survives it. Preset stays preset; a custom range (or an open compare) sends its dates.
		function currentRangeArgs() {
			var args = {};
			var preset = root.getAttribute('data-preset') || '30';
			if (preset === 'custom') {
				args.preset = 'custom';
				args.from = root.getAttribute('data-from') || '';
				args.to = root.getAttribute('data-to') || '';
			} else {
				args.preset = preset;
			}
			if (compareBox && compareBox.classList.contains('is-open')) {
				var aFrom = root.querySelector('[data-role="a-from"]');
				var aTo = root.querySelector('[data-role="a-to"]');
				var bFrom = root.querySelector('[data-role="b-from"]');
				var bTo = root.querySelector('[data-role="b-to"]');
				if (aFrom && aFrom.value) {
					args.from = aFrom.value;
				}
				if (aTo && aTo.value) {
					args.to = aTo.value;
				}
				if (bFrom && bFrom.value) {
					args.b_from = bFrom.value;
				}
				if (bTo && bTo.value) {
					args.b_to = bTo.value;
				}
				if (aFrom && aTo && aFrom.value && aTo.value) {
					args.preset = 'custom';
				}
			}
			return args;
		}
		function renderUtmChips() {
			if (!utmWrap || !utmChipsEl) {
				return;
			}
			if (!utmAll.length) {
				// Server already rendered the short empty state — keep it visible.
				utmWrap.classList.add('is-empty');
				utmChipsEl.textContent = '';
				return;
			}
			utmWrap.classList.remove('is-empty');
			utmChipsEl.textContent = '';
			utmAll.forEach(function (v) {
				// New format: { key, visitors, reg }. Old string format stays supported.
				var key = '';
				var nums = null;
				if (typeof v === 'string') {
					key = String(v).trim();
				} else if (v && typeof v === 'object' && v.key != null) {
					key = String(v.key).trim();
					nums = {
						visitors: parseInt(v.visitors, 10) || 0,
						reg: parseInt(v.reg, 10) || 0,
					};
				}
				if (!key) {
					return;
				}
				var chip = document.createElement('button');
				chip.type = 'button';
				chip.className = 'wi-fd-utm__chip';
				if (nums) {
					chip.appendChild(document.createTextNode(key + ' '));
					var numEl = document.createElement('span');
					numEl.className = 'wi-fd-utm__chip-nums';
					numEl.textContent = fmtNum(nums.visitors) + ' · ' + fmtNum(nums.reg);
					chip.appendChild(numEl);
					var tpl = (cfg.i18n && cfg.i18n.utmChipTitle) || 'All time: %1$s visitors · %2$s registered';
					var lbl = utmLabels[String(key).toLowerCase()] || '';
					chip.title = (lbl ? lbl + '\n' : '') + tpl.replace('%1$s', fmtNum(nums.visitors)).replace('%2$s', fmtNum(nums.reg));
				} else {
					chip.textContent = key;
				}
				var on = false;
				utmActive.forEach(function (a) {
					if (utmLow(a) === utmLow(key)) {
						on = true;
					}
				});
				chip.classList.toggle('is-active', on);
				chip.addEventListener('click', function () {
					var found = -1;
					for (var i = 0; i < utmActive.length; i++) {
						if (utmLow(utmActive[i]) === utmLow(key)) {
							found = i;
							break;
						}
					}
					if (found === -1) {
						utmActive.push(key);
					} else {
						utmActive.splice(found, 1);
					}
					renderUtmChips();
					// #A1FDKEEPRANGE: a chip toggle must not silently reset the visible range.
					// Carry the active preset, or — for a custom range / open compare — the
					// current from/to (and B) so the graph stays exactly where it was.
					fetchSeries(currentRangeArgs());
				});
				utmChipsEl.appendChild(chip);
			});
		}
		renderUtmChips();

		function setLoading(on) {
			root.classList.toggle('wi-fd-loading', !!on);
		}

		// #A1FDPURGE: the "remove admin statistics" handler. It used to be an inline <script> in
		// the render, which never runs because the widget is injected via innerHTML.
		function initPurge() {
			var btn = root.querySelector('.wi-fd-purge-admin');
			if (!btn || btn.getAttribute('data-wi-fd-bound') === '1') {
				return;
			}
			btn.setAttribute('data-wi-fd-bound', '1');
			var status = root.querySelector('.wi-fd-purge-status');
			btn.addEventListener('click', function (ev) {
				ev.preventDefault();
				if (!window.confirm((cfg.i18n && cfg.i18n.purgeConfirm) || '')) {
					return;
				}
				btn.disabled = true;
				var body = new FormData();
				body.append('action', 'wi_funnel_purge_admin_stats');
				body.append('nonce', btn.getAttribute('data-nonce') || '');
				// Tobias 2026-10-22: the test mail addresses come along only after a SECOND,
				// separate confirmation. The plain click above never touches a lead row.
				var mailConfirm = (cfg.i18n && cfg.i18n.purgeMailConfirm) || '';
				if (mailConfirm && window.confirm(mailConfirm)) {
					body.append('with_test_mails', '1');
				}
				fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) {
						return r.json();
					})
					.then(function (json) {
						btn.disabled = false;
						if (json && json.success) {
							if (status) {
								status.textContent = (cfg.i18n && cfg.i18n.purgeDone) || '';
							}
							window.setTimeout(function () {
								window.location.reload();
							}, 500);
						} else if (status) {
							status.textContent = (cfg.i18n && cfg.i18n.purgeFail) || '';
						}
					})
					.catch(function () {
						btn.disabled = false;
					});
			});
		}

		function applySeriesVisibility() {
			var svg = chartEl ? chartEl.querySelector('.wi-fd-svg') : null;
			if (svg) {
				Object.keys(DEFAULT_VIS).forEach(function (key) {
					svg.classList.toggle('is-off-' + key, !seriesVis[key]);
				});
			}
			if (!legendEl) {
				return;
			}
			legendEl.querySelectorAll('.wi-fd-legend__btn[data-series]').forEach(function (btn) {
				var key = btn.getAttribute('data-series');
				if (!key || typeof seriesVis[key] === 'undefined') {
					return;
				}
				var on = !!seriesVis[key];
				btn.classList.toggle('is-on', on);
				btn.classList.toggle('is-off', !on);
				btn.setAttribute('aria-pressed', on ? 'true' : 'false');
			});
		}

		function applyPayload(data) {
			if (!data) {
				return;
			}
			if (data.range) {
				root.setAttribute('data-from', data.range.from || '');
				root.setAttribute('data-to', data.range.to || '');
				if (data.range.preset && data.range.preset !== 'custom') {
					root.setAttribute('data-preset', data.range.preset);
				}
			}
			daysCache = Array.isArray(data.days) ? data.days : [];
			if (chartEl) {
				if (data.empty) {
					// With an active UTM chip the honest answer is "no opt-ins from this source
					// yet", not a generic empty range hint.
					var emptyMsg = (cfg.i18n && cfg.i18n.empty) ? cfg.i18n.empty : 'No data';
					if (utmActive.length && cfg.i18n && cfg.i18n.emptyUtm) {
						emptyMsg = cfg.i18n.emptyUtm;
					}
					chartEl.innerHTML = '<p class="wi-fd-empty">' + emptyMsg + '</p>';
				} else if (data.svg) {
					chartEl.innerHTML = data.svg;
				}
			}
			var adminLegend = root.querySelector('[data-role="admin-legend"]');
			if (adminLegend) {
				adminLegend.hidden = !(data.has_admin || data.compare);
			}
			['unique', 'registered', 'attended', 'sold'].forEach(function (key) {
				// #A1FDKPI: the numbers now sit in the legend buttons (.wi-fd-legend__value).
				var el = root.querySelector('[data-kpi="' + key + '"]');
				if (el && data.kpis) {
					if (key === 'unique') {
						// Same honesty rule as the server render: a consent-gated visitor count
						// below the exact registrations is only a lower bound.
						var uV = parseInt(data.kpis.unique, 10) || 0;
						var rV = parseInt(data.kpis.registered, 10) || 0;
						if (uV < rV) {
							el.textContent = '≥ ' + fmtNum(uV);
							el.title = (cfg.i18n && cfg.i18n.visitorsIncomplete) || '';
						} else {
							el.textContent = fmtNum(uV);
							el.removeAttribute('title');
						}
					} else {
						el.textContent = fmtNum(data.kpis[key]);
						el.removeAttribute('title');
					}
				}
				var dEl = root.querySelector('[data-kpi-delta="' + key + '"]');
				if (!dEl) {
					return;
				}
				if (data.deltas && typeof data.deltas[key] !== 'undefined') {
					var d = parseInt(data.deltas[key], 10) || 0;
					dEl.hidden = false;
					dEl.textContent = (d > 0 ? '+' : '') + d + '% vs B';
					dEl.classList.toggle('is-up', d > 0);
					dEl.classList.toggle('is-down', d < 0);
				} else {
					dEl.hidden = true;
					dEl.textContent = '';
					dEl.classList.remove('is-up', 'is-down');
				}
			});
			applySeriesVisibility();
			syncRangeUi();
		}

		function syncRangeUi() {
			if (!rangeMin || !rangeMax || !daysCache.length) {
				return;
			}
			var maxIdx = Math.max(0, daysCache.length - 1);
			rangeMin.max = String(maxIdx);
			rangeMax.max = String(maxIdx);
			var a = parseInt(rangeMin.value, 10) || 0;
			var b = parseInt(rangeMax.value, 10) || maxIdx;
			// Clamp both handles into the new day count (a range change can shrink it), so the
			// labels/slider stay consistent with what is drawn.
			if (a < 0) { a = 0; }
			if (b < 0) { b = 0; }
			if (a > maxIdx) { a = maxIdx; }
			if (b > maxIdx) { b = maxIdx; }
			if (a > b) {
				var t = a;
				a = b;
				b = t;
			}
			rangeMin.value = String(a);
			rangeMax.value = String(b);
			if (fromLabel) {
				fromLabel.textContent = daysCache[a] || '';
			}
			if (toLabel) {
				toLabel.textContent = daysCache[b] || '';
			}
			if (rangeFill && maxIdx > 0) {
				var left = (a / maxIdx) * 100;
				var right = (b / maxIdx) * 100;
				rangeFill.style.left = left + '%';
				rangeFill.style.width = Math.max(0, right - left) + '%';
			}
		}

		function fetchSeries(extra) {
			if (!cfg.ajaxUrl || !cfg.nonce) {
				return;
			}
			setLoading(true);
			// #A1FDFAST: cancel the in-flight request so only the last click's answer is applied
			// (and nothing looks "stuck" while an older request is still on its way).
			if (activeFetch && typeof activeFetch.abort === 'function') {
				activeFetch.abort();
			}
			var controller = (typeof window.AbortController === 'function') ? new window.AbortController() : null;
			activeFetch = controller;
			var body = new FormData();
			body.append('action', 'wi_funnel_dash_series');
			body.append('nonce', cfg.nonce);
			body.append('preset', root.getAttribute('data-preset') || '30');
			if (extra) {
				Object.keys(extra).forEach(function (k) {
					if (extra[k] !== null && typeof extra[k] !== 'undefined' && extra[k] !== '') {
						body.append(k, extra[k]);
					}
				});
			}
			utmActive.forEach(function (t) {
				body.append('utm', t);
			});
			var opts = { method: 'POST', credentials: 'same-origin', body: body };
			if (controller) {
				opts.signal = controller.signal;
			}
			fetch(cfg.ajaxUrl, opts)
				.then(function (r) {
					return r.json();
				})
				.then(function (json) {
					if (activeFetch !== controller) {
						return; // a newer request superseded this one
					}
					activeFetch = null;
					setLoading(false);
					if (json && json.success && json.data) {
						applyPayload(json.data);
					}
				})
				.catch(function (err) {
					if (err && err.name === 'AbortError') {
						return; // normal cancellation, no toast, no loading reset
					}
					if (activeFetch !== controller) {
						return;
					}
					activeFetch = null;
					setLoading(false);
				});
		}

		root.querySelectorAll('.wi-fd-preset').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var p = btn.getAttribute('data-preset') || '30';
				root.setAttribute('data-preset', p);
				root.querySelectorAll('.wi-fd-preset').forEach(function (b) {
					var on = b === btn;
					b.classList.toggle('is-active', on);
					b.setAttribute('aria-pressed', on ? 'true' : 'false');
				});
				if (rangeBox) {
					rangeBox.classList.remove('is-open');
				}
				if (compareBox) {
					compareBox.classList.remove('is-open');
				}
				fetchSeries({ preset: p });
			});
		});

		var toggleRange = root.querySelector('[data-role="toggle-range"]');
		if (toggleRange && rangeBox) {
			toggleRange.addEventListener('click', function () {
				rangeBox.classList.toggle('is-open');
				if (rangeBox.classList.contains('is-open')) {
					// Seed days from current labels if empty.
					if (!daysCache.length) {
						fetchSeries({});
					} else {
						syncRangeUi();
					}
				}
			});
		}

		function onRangeChange() {
			syncRangeUi();
			if (debounceTimer) {
				clearTimeout(debounceTimer);
			}
			debounceTimer = setTimeout(function () {
				if (!daysCache.length || !rangeMin || !rangeMax) {
					return;
				}
				var a = parseInt(rangeMin.value, 10) || 0;
				var b = parseInt(rangeMax.value, 10) || 0;
				if (a > b) {
					var t = a;
					a = b;
					b = t;
				}
				var from = daysCache[a];
				var to = daysCache[b];
				if (!from || !to) {
					return;
				}
				root.setAttribute('data-preset', 'custom');
				fetchSeries({ from: from, to: to, preset: 'custom' });
			}, 280);
		}
		if (rangeMin) {
			rangeMin.addEventListener('input', onRangeChange);
		}
		if (rangeMax) {
			rangeMax.addEventListener('input', onRangeChange);
		}

		var toggleCompare = root.querySelector('[data-role="toggle-compare"]');
		if (toggleCompare && compareBox) {
			toggleCompare.addEventListener('click', function () {
				var open = compareBox.classList.toggle('is-open');
				toggleCompare.textContent = open
					? (cfg.i18n && cfg.i18n.compareOn) || 'Hide compare'
					: (cfg.i18n && cfg.i18n.compareOff) || 'Compare periods';
			});
		}

		var applyCompare = root.querySelector('[data-role="apply-compare"]');
		if (applyCompare) {
			applyCompare.addEventListener('click', function () {
				var aFrom = root.querySelector('[data-role="a-from"]');
				var aTo = root.querySelector('[data-role="a-to"]');
				var bFrom = root.querySelector('[data-role="b-from"]');
				var bTo = root.querySelector('[data-role="b-to"]');
				fetchSeries({
					from: aFrom ? aFrom.value : '',
					to: aTo ? aTo.value : '',
					b_from: bFrom ? bFrom.value : '',
					b_to: bTo ? bTo.value : '',
					preset: 'custom',
				});
			});
		}

		var exportBtn = root.querySelector('[data-role="export-csv"]');
		if (exportBtn) {
			exportBtn.addEventListener('click', function () {
				if (!cfg.ajaxUrl || !cfg.nonce) {
					return;
				}
				var url = cfg.ajaxUrl +
					'?action=wi_funnel_dash_export_csv' +
					'&nonce=' + encodeURIComponent(cfg.nonce) +
					'&preset=' + encodeURIComponent(root.getAttribute('data-preset') || '30') +
					'&from=' + encodeURIComponent(root.getAttribute('data-from') || '') +
					'&to=' + encodeURIComponent(root.getAttribute('data-to') || '');
				window.location.href = url;
			});
		}

		if (legendEl) {
			legendEl.addEventListener('click', function (ev) {
				var btn = ev.target.closest('.wi-fd-legend__btn[data-series]');
				if (!btn || !legendEl.contains(btn)) {
					return;
				}
				var key = btn.getAttribute('data-series');
				if (!key || typeof seriesVis[key] === 'undefined') {
					return;
				}
				seriesVis[key] = !seriesVis[key];
				saveSeriesVis(seriesVis);
				applySeriesVisibility();
			});
		}

		// Seed dual-slider from server-rendered days JSON.
		try {
			var rawDays = root.getAttribute('data-days');
			if (rawDays) {
				daysCache = JSON.parse(rawDays) || [];
			}
		} catch (e) {
			daysCache = [];
		}
		if (daysCache.length && rangeMin && rangeMax) {
			rangeMin.max = String(daysCache.length - 1);
			rangeMax.max = String(daysCache.length - 1);
			rangeMin.value = '0';
			rangeMax.value = String(daysCache.length - 1);
			syncRangeUi();
		}
		initPurge();
		applySeriesVisibility();
	}

	function boot() {
		var root = document.querySelector('.wi-fd-root');
		if (root) {
			initDashboard(root);
			initPeek(root);
		}
	}

	ready(boot);

	// The dashboard widgets are streamed in by wi-dashboard-async via innerHTML — scripts inside
	// injected HTML never run (see the loader's own comment in inc/wi-dashboard-async.php), so the
	// widget binds itself here once its container is filled.
	document.addEventListener('wi:dashboard-widget-loaded', function (ev) {
		var el = ev && ev.detail && ev.detail.el ? ev.detail.el : null;
		var root = el ? el.querySelector('.wi-fd-root') : document.querySelector('.wi-fd-root');
		if (!root) {
			return;
		}
		initDashboard(root);
		initPeek(root);
	});
})();
