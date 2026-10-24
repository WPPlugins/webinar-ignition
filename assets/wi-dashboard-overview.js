/**
 * #A1DBOPEEK — "WebinarIgnition Overview" dashboard widget: compact card, "Show more" peek.
 *
 * Pin on click, open on hover-dwell (fine pointers only). This used to be an inline <script>
 * in the render, which never runs: dashboard widgets are streamed in by wi-dashboard-async via
 * innerHTML, and <script> inside injected HTML does not execute (see the loader's own comment
 * in inc/wi-dashboard-async.php). Bound on ready AND on the loader's per-widget event.
 */
(function () {
	'use strict';

	function cfg() {
		return window.wiDashOverview || {};
	}

	function initOverview(scope) {
		var btn = scope && scope.querySelector ? scope.querySelector('.wi-dbo-peek') : null;
		if (!btn) {
			return;
		}
		var root = (btn.closest && btn.closest('#wi_dashboard_overview')) || document.getElementById('wi_dashboard_overview') || scope;
		if (!root || root.getAttribute('data-wi-dbo-peek') === '1') {
			return;
		}
		root.setAttribute('data-wi-dbo-peek', '1');

		var label = root.querySelector('.wi-dbo-peek-label');
		var i18n = cfg().i18n || {};
		var labelMore = i18n.showMore || 'Show more';
		var labelLess = i18n.showLess || 'Show less';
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

	function boot() {
		initOverview(document);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	document.addEventListener('wi:dashboard-widget-loaded', function (ev) {
		var detail = ev && ev.detail ? ev.detail : null;
		if (detail && detail.widget && detail.widget !== 'wi_dashboard_overview') {
			return;
		}
		initOverview(detail && detail.el ? detail.el : document);
	});
})();
