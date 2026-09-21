/**
 * #A1138 / #A1209 — WP Dashboard funnel timeseries (presets, series toggles, compare, CSV).
 */
(function () {
	'use strict';

	var SERIES_VIS_KEY = 'wi_funnel_dash_series_vis';
	var DEFAULT_VIS = {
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

	ready(function () {
		var root = document.querySelector('.wi-fd-root');
		if (!root) {
			return;
		}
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
		var utmActive = [];
		function utmLow(s) { return String(s == null ? '' : s).toLowerCase(); }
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
				if (typeof v !== 'string' || !String(v).trim()) {
					return;
				}
				var chip = document.createElement('button');
				chip.type = 'button';
				chip.className = 'wi-fd-utm__chip';
				chip.textContent = String(v).trim();
				var on = false;
				utmActive.forEach(function (a) {
					if (utmLow(a) === utmLow(v)) {
						on = true;
					}
				});
				chip.classList.toggle('is-active', on);
				chip.addEventListener('click', function () {
					var found = -1;
					for (var i = 0; i < utmActive.length; i++) {
						if (utmLow(utmActive[i]) === utmLow(v)) {
							found = i;
							break;
						}
					}
					if (found === -1) {
						utmActive.push(String(v).trim());
					} else {
						utmActive.splice(found, 1);
					}
					renderUtmChips();
					fetchSeries({});
				});
				utmChipsEl.appendChild(chip);
			});
		}
		renderUtmChips();

		function setLoading(on) {
			root.classList.toggle('wi-fd-loading', !!on);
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
					chartEl.innerHTML = '<p class="wi-fd-empty">' + (cfg.i18n && cfg.i18n.empty ? cfg.i18n.empty : 'No data') + '</p>';
				} else if (data.svg) {
					chartEl.innerHTML = data.svg;
				}
			}
			var adminLegend = root.querySelector('[data-role="admin-legend"]');
			if (adminLegend) {
				adminLegend.hidden = !(data.has_admin || data.compare);
			}
			['registered', 'attended', 'sold'].forEach(function (key) {
				var el = root.querySelector('[data-kpi="' + key + '"]');
				if (el && data.kpis) {
					el.textContent = fmtNum(data.kpis[key]);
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
			if (a > b) {
				var t = a;
				a = b;
				b = t;
				rangeMin.value = String(a);
				rangeMax.value = String(b);
			}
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
			fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) {
					return r.json();
				})
				.then(function (json) {
					setLoading(false);
					if (json && json.success && json.data) {
						applyPayload(json.data);
					}
				})
				.catch(function () {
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
		applySeriesVisibility();
	});
})();
