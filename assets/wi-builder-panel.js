(function () {
	'use strict';

	var cfg = window.wiBuilderPanel;
	if (!cfg || !cfg.ajaxUrl) {
		return;
	}

	var root = document.getElementById('wi-builder-panel-root');
	if (!root) {
		return;
	}
	/* Full-screen builders may nest the shell; keep the floating panel on body. */
	if (document.body && root.parentNode !== document.body) {
		document.body.appendChild(root);
	}

	function isOptimizePressBuilder() {
		var hash = String(window.location.hash || '').toLowerCase();
		if (hash.indexOf('op-builder') !== -1) {
			return true;
		}
		if (document.getElementById('op-builder') || document.getElementById('op3-app') || document.querySelector('.op3-builder, .op3-editor, [data-op3-builder]')) {
			return true;
		}
		var body = document.body;
		if (body && (body.classList.contains('op-editor-active') || body.classList.contains('op3-builder-active') || body.classList.contains('op3-editor') || body.classList.contains('op3-live-editor'))) {
			return true;
		}
		return false;
	}

	function syncOptimizePressPanelClass() {
		var on = isOptimizePressBuilder();
		root.classList.toggle('is-op-builder', on);
		if (on && document.body && root.parentNode !== document.body) {
			document.body.appendChild(root);
		}
	}

	syncOptimizePressPanelClass();
	window.addEventListener('hashchange', syncOptimizePressPanelClass);
	if (typeof MutationObserver === 'function' && document.body) {
		var opDomTimer = null;
		var opDomObserver = new MutationObserver(function () {
			if (opDomTimer) {
				clearTimeout(opDomTimer);
			}
			opDomTimer = setTimeout(syncOptimizePressPanelClass, 120);
		});
		opDomObserver.observe(document.body, { childList: true, subtree: false, attributes: true, attributeFilter: ['class'] });
	}

	function wiFlag(val) {
		return val === 1 || val === true || val === '1';
	}

	function wizardSurfaceIsTy() {
		return cfg.wizardSurface === 'ty' || state.surface === 'ty';
	}

	function tSurface(regKey, tyKey) {
		return wizardSurfaceIsTy() ? t(tyKey) : t(regKey);
	}

	var state = {
		surface: cfg.lockedSurface || cfg.primarySurface || cfg.wizardSurface || 'reg',
		campaignId: parseInt(cfg.campaignId, 10) || 0,
		primarySurface: cfg.primarySurface || cfg.lockedSurface || '',
		campaignLocked: wiFlag(cfg.campaignLocked),
		mixedSurface: wiFlag(cfg.mixedSurface),
		packages: [],
		shortcodes: '',
		activePkgId: '',
		previewTimer: null,
		previewSeq: 0,
		catalogSeq: 0,
		previewDocument: '',
		previewDirty: true,
		previewLoading: false,
		overlayOpen: false,
		overlayPinned: false,
		previewHoverTimer: null,
		previewHoverCloseTimer: null
	};

	function t(key) {
		return (cfg.i18n && cfg.i18n[key]) || key;
	}

	function escHtml(str) {
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function setBtnBusy(btn, on) {
		if (!btn) {
			return;
		}
		btn.disabled = !!on;
		btn.classList.toggle('is-busy', !!on);
		btn.setAttribute('aria-busy', on ? 'true' : 'false');
	}

	var noticeHideTimer = null;

	function showPanelNotice(message) {
		if (!message) {
			return;
		}
		var notice = document.getElementById('wi-builder-panel-notice');
		if (!notice) {
			notice = document.createElement('div');
			notice.id = 'wi-builder-panel-notice';
			notice.className = 'wi-builder-panel__notice';
			notice.setAttribute('role', 'alert');
			document.body.appendChild(notice);
		}
		notice.textContent = message;
		notice.classList.add('is-visible');
		if (noticeHideTimer) {
			clearTimeout(noticeHideTimer);
		}
		noticeHideTimer = setTimeout(function () {
			notice.classList.remove('is-visible');
		}, 6000);
	}

	function ajaxErrorMessage(json) {
		return (json && json.data && json.data.message) ? json.data.message : '';
	}

	function surfaceLocked(target) {
		if (state.campaignLocked && cfg.lockedSurface && cfg.lockedSurface !== target) {
			return true;
		}
		return state.primarySurface !== '' && state.primarySurface !== target;
	}

	function campaignLockedChipHtml() {
		var id = state.campaignId;
		var label = t('campaignLockedLabel') + (id ? ' #' + id : '');
		return '<div class="wi-builder-panel__campaign-locked" title="' + escHtml(t('surfaceLockedInfo')) + '">' +
			'<span class="wi-builder-panel__campaign-locked-text">' + escHtml(label) + '</span>' +
			' <span class="wi-builder-panel__surface-info" title="' + escHtml(t('surfaceLockedInfo')) + '" aria-label="' + escHtml(t('surfaceLockedInfo')) + '">i</span>' +
		'</div>';
	}

	function surfaceInfoIcon(target) {
		if (!surfaceLocked(target)) {
			return '';
		}
		var tip = t('surfaceLockedInfo');
		return ' <span class="wi-builder-panel__surface-info" title="' + escHtml(tip) + '" aria-label="' + escHtml(tip) + '">i</span>';
	}

	function currentPackages() {
		return state.surface === 'ty' ? (cfg.tyPackages || []) : (cfg.regPackages || []);
	}

	function refreshPackagesFromCfg() {
		var id = state.campaignId;
		var pkgs = state.surface === 'ty'
			? (cfg.tyPackages || [])
			: (cfg.regPackages || []);
		state.packages = pkgs.map(function (p) {
			return {
				id: p.id,
				label: p.label,
				hint: p.hint,
				shortcodes: String(p.shortcodes || '').replace(/\{id\}/g, String(id))
			};
		});
	}

	function fetchCatalog() {
		var seq = ++state.catalogSeq;
		var body = new FormData();
		body.append('action', 'wi_panel_shortcode_catalog');
		body.append('nonce', cfg.nonce);
		body.append('post_id', String(cfg.postId || 0));
		body.append('campaign_id', String(state.campaignId));
		body.append('surface', state.surface);
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (seq !== state.catalogSeq) {
					return;
				}
				if (!json || !json.success) {
					showPanelNotice(ajaxErrorMessage(json));
					return;
				}
				if (json.data && json.data.primary_surface !== undefined) {
					state.primarySurface = json.data.primary_surface || '';
				}
				if (json.data && Array.isArray(json.data.packages)) {
					state.packages = json.data.packages;
				}
			});
	}

	function setSurfaceLock(surface) {
		if (!cfg.postId || surfaceLocked(surface)) {
			return Promise.resolve(false);
		}
		var body = new FormData();
		body.append('action', 'wi_panel_set_primary_surface');
		body.append('nonce', cfg.nonce);
		body.append('post_id', String(cfg.postId));
		body.append('surface', surface);
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (json && json.success && json.data) {
					state.primarySurface = json.data.primary_surface || surface;
					return true;
				}
				showPanelNotice(ajaxErrorMessage(json));
				return false;
			})
			.catch(function () { return false; });
	}

	function copyText(text) {
		if (!text) {
			return Promise.resolve(false);
		}
		function fallbackCopy() {
			var ta = document.createElement('textarea');
			ta.value = text;
			ta.setAttribute('readonly', '');
			ta.style.position = 'absolute';
			ta.style.left = '-9999px';
			document.body.appendChild(ta);
			ta.select();
			var ok = false;
			try {
				ok = document.execCommand('copy');
			} catch (e) {
				ok = false;
			}
			document.body.removeChild(ta);
			return ok;
		}
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text).then(function () { return true; }).catch(function () {
				return fallbackCopy();
			});
		}
		return Promise.resolve(fallbackCopy());
	}

	function markPreviewDirty() {
		state.previewDirty = true;
		if (state.overlayOpen) {
			refreshOpenSurfaces();
		}
	}

	function schedulePreviewFetch() {
		// #A1097: never prefetch preview on editor boot; only while overlay is open.
		if (!state.overlayOpen) {
			return;
		}
		if (state.previewTimer) {
			clearTimeout(state.previewTimer);
		}
		state.previewTimer = setTimeout(function () {
			fetchPreview(true);
		}, 400);
	}

	function previewLoadingDocument() {
		return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body class="wi-builder-panel-preview-body"><p class="wi-builder-panel-preview-empty">' + escHtml(t('previewLoading')) + '</p></body></html>';
	}

	function previewErrorDocument() {
		return '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body class="wi-builder-panel-preview-body"><p class="wi-builder-panel-preview-empty">' + escHtml(t('previewError')) + '</p></body></html>';
	}

	function resetOverlayDialogSize() {
		var dialog = document.querySelector('#wi-builder-panel-preview-overlay .wi-builder-panel__overlay-dialog');
		if (!dialog) {
			return;
		}
		dialog.style.width = '';
		dialog.style.height = '';
		dialog.style.maxHeight = '';
		var bodyEl = dialog.querySelector('.wi-builder-panel__overlay-body');
		if (bodyEl) {
			bodyEl.style.maxHeight = '';
			bodyEl.style.overflowY = '';
		}
	}

	function previewUsesRegRail() {
		return state.surface !== 'ty' && /reg_optin|block="reg_optin|wi-sc-form-wrap|optinFormArea/i.test(state.shortcodes || '');
	}

	function syncOverlaySurfaceClass() {
		var dialog = document.querySelector('#wi-builder-panel-preview-overlay .wi-builder-panel__overlay-dialog');
		if (!dialog) {
			return;
		}
		dialog.classList.remove('is-surface-reg', 'is-surface-ty', 'is-reg-rail');
		if (state.surface === 'ty') {
			dialog.classList.add('is-surface-ty');
		} else {
			dialog.classList.add('is-surface-reg');
			if (previewUsesRegRail()) {
				dialog.classList.add('is-reg-rail');
			}
		}
	}

	function fitPreviewFrame(frame) {
		if (!frame) {
			return;
		}
		var measure = function () {
			try {
				var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
				if (!doc || !doc.body) {
					return;
				}
				var canvas = doc.querySelector('.wi-builder-panel-preview-canvas');
				var measureEl = canvas || doc.body;
				var contentW = Math.ceil(Math.max(measureEl.offsetWidth, measureEl.clientWidth, measureEl.scrollWidth || 0));
				var contentH = Math.ceil(Math.max(measureEl.offsetHeight, measureEl.scrollHeight, doc.body.scrollHeight));
				// #A1136: absolute CTA embeds (iframe/video) do not expand width:max-content → ~32px padding-only.
				var media = doc.querySelectorAll('iframe, video, img');
				var mi;
				for (mi = 0; mi < media.length; mi++) {
					var node = media[mi];
					var attrW = parseInt(node.getAttribute('width'), 10) || 0;
					var attrH = parseInt(node.getAttribute('height'), 10) || 0;
					var rw = 0;
					var rh = 0;
					try {
						var br = node.getBoundingClientRect();
						rw = Math.ceil(br.width);
						rh = Math.ceil(br.height);
					} catch (ignoreRect) { /* noop */ }
					contentW = Math.max(contentW, rw, attrW);
					contentH = Math.max(contentH, rh, attrH);
				}
				var maxDialogW = window.innerWidth - 48;
				var maxDialogH = Math.min(window.innerHeight * 0.88, window.innerHeight - 48);
				if (contentW < 160) {
					contentW = Math.min(maxDialogW, 592);
				} else if (canvas && media.length && contentW + 32 <= maxDialogW) {
					contentW = Math.min(maxDialogW, contentW + 32);
				}
				if (contentH < 100) {
					contentH = Math.max(contentH, 315);
				}
				var dialog = frame.closest('.wi-builder-panel__overlay-dialog');
				var head = dialog && dialog.querySelector('.wi-builder-panel__overlay-head');
				var headHeight = head ? head.offsetHeight : 0;
				var bodyEl = dialog && dialog.querySelector('.wi-builder-panel__overlay-body');
				var frameW = Math.min(contentW, maxDialogW);
				var totalH = headHeight + contentH;

				frame.style.width = frameW + 'px';
				frame.style.height = contentH + 'px';

				if (dialog) {
					dialog.style.width = frameW + 'px';
					if (totalH > maxDialogH) {
						dialog.style.maxHeight = maxDialogH + 'px';
						if (bodyEl) {
							bodyEl.style.maxHeight = (maxDialogH - headHeight) + 'px';
							bodyEl.style.overflowY = 'auto';
						}
					} else {
						dialog.style.maxHeight = '';
						dialog.style.height = 'auto';
						if (bodyEl) {
							bodyEl.style.maxHeight = '';
							bodyEl.style.overflowY = '';
						}
					}
				}
			} catch (e) {
				/* sandbox / timing */
			}
		};
		frame.addEventListener('load', function () {
			measure();
			window.setTimeout(measure, 80);
			window.setTimeout(measure, 350);
		});
	}

	function fillPreviewContainer(el, documentHtml) {
		if (!el) {
			return;
		}
		var doc = documentHtml || previewErrorDocument();
		var sig = String(doc.length) + ':' + String(doc).slice(0, 48) + ':' + String(doc).slice(-48);
		var existing = el.querySelector('iframe.wi-builder-panel__preview-frame');
		if (existing && existing.getAttribute('data-wi-doc-sig') === sig) {
			return;
		}
		el.innerHTML = '';
		var frame = document.createElement('iframe');
		frame.className = 'wi-builder-panel__preview-frame';
		frame.setAttribute('title', t('preview'));
		frame.setAttribute('scrolling', 'no');
		frame.setAttribute('sandbox', 'allow-same-origin allow-scripts');
		frame.setAttribute('data-wi-doc-sig', sig);
		frame.srcdoc = doc;
		fitPreviewFrame(frame);
		el.appendChild(frame);
	}

	function fetchPreview(silent) {
		var seq = ++state.previewSeq;
		state.previewLoading = true;
		if (!silent) {
			refreshOpenSurfaces();
		}

		var body = new FormData();
		body.append('action', 'wi_panel_shortcode_preview');
		body.append('nonce', cfg.nonce);
		body.append('post_id', String(cfg.postId || 0));
		body.append('campaign_id', String(state.campaignId));
		body.append('surface', state.surface);
		body.append('shortcodes', state.shortcodes);

		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (seq !== state.previewSeq) {
					return;
				}
				state.previewLoading = false;
				state.previewDirty = false;
				if (!json || !json.success || !json.data) {
					state.previewDocument = previewErrorDocument();
				} else {
					state.previewDocument = json.data.document || previewErrorDocument();
				}
				refreshOpenSurfaces();
			})
			.catch(function () {
				if (seq !== state.previewSeq) {
					return;
				}
				state.previewLoading = false;
				state.previewDocument = previewErrorDocument();
				refreshOpenSurfaces();
			});
	}

	function ensurePreviewLoaded() {
		if (state.previewDirty || !state.previewDocument) {
			return fetchPreview(false);
		}
		return Promise.resolve();
	}

	function getOverlayEl() {
		return document.getElementById('wi-builder-panel-preview-overlay');
	}

	function ensureOverlayShell() {
		var overlay = getOverlayEl();
		if (overlay) {
			return overlay;
		}
		overlay = document.createElement('div');
		overlay.id = 'wi-builder-panel-preview-overlay';
		overlay.className = 'wi-builder-panel__overlay';
		overlay.innerHTML =
			'<div class="wi-builder-panel__overlay-backdrop" role="presentation"></div>' +
			'<div class="wi-builder-panel__overlay-dialog" role="dialog" aria-modal="true" aria-label="' + escHtml(t('preview')) + '">' +
				'<div class="wi-builder-panel__overlay-head">' +
					'<strong>' + escHtml(t('preview')) + '</strong>' +
					'<button type="button" class="wi-builder-panel__overlay-close" aria-label="' + escHtml(t('previewClose')) + '">×</button>' +
				'</div>' +
				'<div class="wi-builder-panel__overlay-body"></div>' +
			'</div>';
		document.body.appendChild(overlay);
		bindPreviewOverlayDismiss(overlay);
		overlay.querySelector('.wi-builder-panel__overlay-backdrop').addEventListener('click', closePreviewOverlay);
		overlay.querySelector('.wi-builder-panel__overlay-close').addEventListener('click', closePreviewOverlay);
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && state.overlayOpen) {
				closePreviewOverlay();
			}
		});
		return overlay;
	}

	function clearPreviewHoverTimers() {
		if (state.previewHoverTimer) {
			clearTimeout(state.previewHoverTimer);
			state.previewHoverTimer = null;
		}
		if (state.previewHoverCloseTimer) {
			clearTimeout(state.previewHoverCloseTimer);
			state.previewHoverCloseTimer = null;
		}
	}

	function schedulePreviewHoverClose() {
		if (state.overlayPinned || !state.overlayOpen) {
			return;
		}
		clearPreviewHoverTimers();
		state.previewHoverCloseTimer = setTimeout(function () {
			closePreviewOverlay();
		}, 220);
	}

	function syncOverlayBodyClass() {
		document.body.classList.toggle('wi-builder-panel-overlay-open', state.overlayOpen);
		document.body.classList.toggle('wi-builder-panel-overlay-pinned', state.overlayOpen && state.overlayPinned);
	}

	function syncPreviewOverlayOpClass(overlay) {
		var el = overlay || getOverlayEl();
		if (!el) {
			return;
		}
		var on = isOptimizePressBuilder();
		el.classList.toggle('is-op-builder', on);
		if (on && document.body && el.parentNode !== document.body) {
			document.body.appendChild(el);
		}
		// Keep panel above OP iframe after overlay body-class changes.
		syncOptimizePressPanelClass();
	}

	function refreshOpenSurfaces() {
		syncOverlaySurfaceClass();
		var overlayBody = document.querySelector('#wi-builder-panel-preview-overlay .wi-builder-panel__overlay-body');
		if (state.overlayOpen && overlayBody) {
			fillPreviewContainer(overlayBody, state.previewLoading ? previewLoadingDocument() : state.previewDocument);
		}
		var previewBtn = root.querySelector('.wi-builder-panel__preview-btn');
		if (previewBtn) {
			previewBtn.classList.toggle('is-loading', state.previewLoading);
			previewBtn.classList.toggle('is-open', state.overlayOpen);
		}
	}

	function openPreviewOverlay(pinned) {
		clearPreviewHoverTimers();
		state.overlayPinned = !!pinned;
		if (state.overlayOpen) {
			syncOverlayBodyClass();
			syncPreviewOverlayOpClass();
			// Do not rebuild the iframe on re-hover — that caused the Live Preview blink (#A1106).
			var previewBtn = root.querySelector('.wi-builder-panel__preview-btn');
			if (previewBtn) {
				previewBtn.classList.toggle('is-loading', state.previewLoading);
				previewBtn.classList.toggle('is-open', state.overlayOpen);
			}
			syncOverlaySurfaceClass();
			return;
		}
		state.overlayOpen = true;
		var overlay = ensureOverlayShell();
		overlay.classList.add('is-visible');
		syncOverlayBodyClass();
		syncPreviewOverlayOpClass(overlay);
		ensurePreviewLoaded().then(function () {
			var body = overlay.querySelector('.wi-builder-panel__overlay-body');
			fillPreviewContainer(body, state.previewLoading ? previewLoadingDocument() : state.previewDocument);
			refreshOpenSurfaces();
			syncPreviewOverlayOpClass(overlay);
		});
	}

	function closePreviewOverlay() {
		clearPreviewHoverTimers();
		state.overlayOpen = false;
		state.overlayPinned = false;
		var overlay = getOverlayEl();
		if (overlay) {
			overlay.classList.remove('is-visible');
		}
		resetOverlayDialogSize();
		syncOverlayBodyClass();
		syncPreviewOverlayOpClass(overlay);
		refreshOpenSurfaces();
	}

	function bindPreviewOverlayDismiss(overlay) {
		if (!overlay || overlay.getAttribute('data-wi-preview-bound')) {
			return;
		}
		overlay.setAttribute('data-wi-preview-bound', '1');
		var dialog = overlay.querySelector('.wi-builder-panel__overlay-dialog');
		if (dialog) {
			dialog.addEventListener('mouseenter', function () {
				clearPreviewHoverTimers();
			});
			dialog.addEventListener('mouseleave', function () {
				schedulePreviewHoverClose();
			});
		}
	}

	function bindPreviewButton(btn) {
		if (!btn) {
			return;
		}
		btn.addEventListener('mouseenter', function () {
			// OptimizePress iframe steals hover; click-only avoids open/close blink (#A1106).
			if (isOptimizePressBuilder()) {
				return;
			}
			clearPreviewHoverTimers();
			state.previewHoverTimer = setTimeout(function () {
				openPreviewOverlay(false);
			}, 260);
		});
		btn.addEventListener('mouseleave', function () {
			if (isOptimizePressBuilder()) {
				return;
			}
			if (state.previewHoverTimer) {
				clearTimeout(state.previewHoverTimer);
				state.previewHoverTimer = null;
			}
			schedulePreviewHoverClose();
		});
		btn.addEventListener('click', function () {
			clearPreviewHoverTimers();
			if (state.overlayOpen) {
				if (state.overlayPinned) {
					closePreviewOverlay();
					return;
				}
				openPreviewOverlay(true);
				return;
			}
			openPreviewOverlay(true);
		});
	}

	function normalizeShortcodeLines(text) {
		return String(text || '')
			.split(/\r?\n/)
			.map(function (line) { return line.trim(); })
			.filter(function (line) { return line.length > 0; })
			.join('\n');
	}

	function shortcodeLineCount(text) {
		var normalized = normalizeShortcodeLines(text);
		if (!normalized) {
			return 1;
		}
		return normalized.split('\n').length;
	}

	function packageNeedsTallTextarea(pkg) {
		return !!(pkg && pkg.id === 'ty_global_lead');
	}

	function syncShortcodeTextareaSize(ta, pkg) {
		if (!ta) {
			return;
		}
		var lines = shortcodeLineCount(ta.value);
		var tall = packageNeedsTallTextarea(pkg);
		ta.classList.toggle('is-tall', tall);
		ta.classList.toggle('is-compact', !tall);
		if (tall) {
			ta.rows = Math.max(lines, 6);
			ta.style.height = '';
		} else {
			ta.rows = Math.max(1, lines);
			ta.style.height = 'auto';
		}
	}

	function advancePackageAfterCopy() {
		if (!state.packages.length || !state.activePkgId) {
			return null;
		}
		var idx = -1;
		state.packages.forEach(function (pkg, i) {
			if (pkg.id === state.activePkgId) {
				idx = i;
			}
		});
		if (idx < 0 || idx >= state.packages.length - 1) {
			return null;
		}
		return state.packages[idx + 1] || null;
	}

	function loadPackage(pkg) {
		if (!pkg) {
			return;
		}
		state.activePkgId = pkg.id;
		state.shortcodes = normalizeShortcodeLines(pkg.shortcodes || '');
		var ta = root.querySelector('.wi-builder-panel__textarea');
		if (ta) {
			ta.value = state.shortcodes;
			syncShortcodeTextareaSize(ta, pkg);
		}
		renderPackageButtons();
		markPreviewDirty();
		schedulePreviewFetch();
	}

	function renderPackageButtons() {
		var wrap = root.querySelector('.wi-builder-panel__packages');
		if (!wrap) {
			return;
		}
		var html = '';
		state.packages.forEach(function (pkg) {
			var disabled = surfaceLocked(state.surface) ? ' disabled' : '';
			var active = pkg.id === state.activePkgId ? ' is-active' : '';
			html += '<button type="button" class="wi-builder-panel__pkg-btn' + active + '"' + disabled + ' data-pkg="' + escHtml(pkg.id) + '" title="' + escHtml(pkg.hint || '') + '">' + escHtml(pkg.label) + '</button>';
		});
		wrap.innerHTML = html;
		wrap.querySelectorAll('.wi-builder-panel__pkg-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var id = btn.getAttribute('data-pkg');
				var pkg = state.packages.find(function (p) { return p.id === id; });
				loadPackage(pkg);
			});
		});
	}

	function campaignChoicesList() {
		if (cfg.pageBuilderCampaigns && cfg.pageBuilderCampaigns.length) {
			return cfg.pageBuilderCampaigns;
		}
		return cfg.campaigns || [];
	}

	// #A1094 keeps the picker list lazy, so at editor boot it is empty and the visible search
	// input could not render the already-bound campaign — it stayed blank while the hidden value
	// and the shortcode carried the right ID. If the bound campaign is not in the loaded list yet,
	// fall back to the single choice PHP localized. This never fills cfg.campaigns /
	// cfg.pageBuilderCampaigns, so the full lazy list still loads on focus/expand.
	function boundCampaignChoice(campaignId) {
		if (!(campaignId > 0) || !cfg.boundCampaign) {
			return null;
		}
		return parseInt(cfg.boundCampaign.id, 10) === parseInt(campaignId, 10) ? cfg.boundCampaign : null;
	}

	function findCampaignChoice(campaignId, list) {
		list = list || campaignChoicesList();
		return list.find(function (c) { return parseInt(c.id, 10) === parseInt(campaignId, 10); }) || boundCampaignChoice(campaignId);
	}

	var campaignChoicesLoadPromise = null;

	// #AK (2026-07-28): the standalone registration wizard boots with an empty campaign list on
	// purpose (#A1094/#A1097 keep it lazy so the editor stays fast). Step 1 read that empty list
	// synchronously and told the host "No webinars found" even with dozens of webinars present.
	// These two flags let step 1 say "loading" once, fetch, and repaint — the empty state is only
	// shown after the fetch really came back empty.
	var wizardWebinarFetchStarted = false;
	var wizardWebinarFetchDone = false;

	function ensureCampaignChoicesLoaded() {
		if ((cfg.pageBuilderCampaigns && cfg.pageBuilderCampaigns.length) || (cfg.campaigns && cfg.campaigns.length)) {
			return Promise.resolve(campaignChoicesList());
		}
		if (campaignChoicesLoadPromise) {
			return campaignChoicesLoadPromise;
		}
		var body = new FormData();
		body.append('action', 'wi_panel_campaign_choices');
		body.append('nonce', cfg.nonce);
		body.append('post_id', String(cfg.postId || 0));
		campaignChoicesLoadPromise = fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (json && json.success && json.data) {
					if (Array.isArray(json.data.pageBuilderCampaigns)) {
						cfg.pageBuilderCampaigns = json.data.pageBuilderCampaigns;
					}
					if (Array.isArray(json.data.campaigns)) {
						cfg.campaigns = json.data.campaigns;
					}
					if ((!cfg.pageBuilderCampaigns || !cfg.pageBuilderCampaigns.length) && cfg.campaigns && cfg.campaigns.length) {
						cfg.pageBuilderCampaigns = cfg.campaigns;
					}
				} else {
					campaignChoicesLoadPromise = null;
				}
				return campaignChoicesList();
			})
			.catch(function () {
				campaignChoicesLoadPromise = null;
				return [];
			});
		return campaignChoicesLoadPromise;
	}

	function campaignChoiceLabel(c) {
		return c.label || ('#' + c.id);
	}

	function campaignMatchesQuery(c, query) {
		if (!query) {
			return true;
		}
		query = String(query).toLowerCase().trim();
		if (!query) {
			return true;
		}
		var id = String(c.id || '');
		var label = campaignChoiceLabel(c).toLowerCase();
		var full = String(c.title_full || '').toLowerCase();
		return id.indexOf(query) !== -1 || label.indexOf(query) !== -1 || full.indexOf(query) !== -1;
	}

	function campaignSearchHtml(extraClass, selectedId, includeEmpty) {
		var selected = findCampaignChoice(selectedId);
		var inputVal = selected ? campaignChoiceLabel(selected) : '';
		var emptyAttr = includeEmpty ? ' data-include-empty="1"' : '';
		return '<div class="wi-builder-panel__campaign-search' + (extraClass ? ' ' + extraClass : '') + '"' + emptyAttr + '>' +
			'<input type="text" class="wi-builder-panel__campaign-search-input wi-builder-panel__field" autocomplete="off" spellcheck="false" value="' + escHtml(inputVal) + '" placeholder="' + escHtml(t('campaignSearchPlaceholder')) + '" />' +
			'<input type="hidden" class="wi-builder-panel__campaign-search-value" value="' + escHtml(String(selectedId || '')) + '" />' +
			'<ul class="wi-builder-panel__campaign-search-list" role="listbox" hidden></ul>' +
		'</div>';
	}

	function setCampaignSearchValue(wrap, campaignId) {
		if (!wrap) {
			return;
		}
		var list = campaignChoicesList();
		var selected = findCampaignChoice(campaignId, list);
		var input = wrap.querySelector('.wi-builder-panel__campaign-search-input');
		var hidden = wrap.querySelector('.wi-builder-panel__campaign-search-value');
		if (hidden) {
			hidden.value = campaignId > 0 ? String(campaignId) : '';
		}
		if (input) {
			input.value = selected ? campaignChoiceLabel(selected) : '';
		}
	}

	function getCampaignSearchValue(wrap) {
		if (!wrap) {
			return 0;
		}
		var hidden = wrap.querySelector('.wi-builder-panel__campaign-search-value');
		return hidden ? (parseInt(hidden.value, 10) || 0) : 0;
	}

	function renderCampaignSearchList(wrap, query) {
		var listEl = wrap.querySelector('.wi-builder-panel__campaign-search-list');
		if (!listEl) {
			return;
		}
		var includeEmpty = wrap.getAttribute('data-include-empty') === '1';
		var html = '';
		var matches = 0;
		if (includeEmpty && !query) {
			html += '<li class="wi-builder-panel__campaign-search-item" role="option" data-id="" tabindex="-1">' + escHtml(t('setupWebinarSelectPlaceholder')) + '</li>';
		}
		campaignChoicesList().forEach(function (c) {
			if (!campaignMatchesQuery(c, query)) {
				return;
			}
			matches += 1;
			html += '<li class="wi-builder-panel__campaign-search-item" role="option" data-id="' + escHtml(String(c.id)) + '" tabindex="-1">' + escHtml(campaignChoiceLabel(c)) + '</li>';
		});
		if (!html) {
			html = '<li class="wi-builder-panel__campaign-search-item is-empty" role="option" data-id="" tabindex="-1">' + escHtml(t('campaignSearchEmpty')) + '</li>';
		}
		listEl.innerHTML = html;
		listEl.hidden = false;
	}

	function initCampaignSearchSelects(scope, onChange) {
		var host = scope || root;
		host.querySelectorAll('.wi-builder-panel__campaign-search').forEach(function (wrap) {
			if (wrap.getAttribute('data-wi-search-bound')) {
				setCampaignSearchValue(wrap, getCampaignSearchValue(wrap) || state.campaignId);
				return;
			}
			wrap.setAttribute('data-wi-search-bound', '1');
			var input = wrap.querySelector('.wi-builder-panel__campaign-search-input');
			var listEl = wrap.querySelector('.wi-builder-panel__campaign-search-list');
			if (!input || !listEl) {
				return;
			}
			var closeList = function () {
				listEl.hidden = true;
			};
			var pickId = function (id) {
				var cid = parseInt(id, 10) || 0;
				setCampaignSearchValue(wrap, cid);
				closeList();
				if (typeof onChange === 'function') {
					onChange(cid, wrap);
				}
			};
			input.addEventListener('focus', function () {
				ensureCampaignChoicesLoaded().then(function () {
					renderCampaignSearchList(wrap, input.value);
				});
			});
			input.addEventListener('input', function () {
				wrap.querySelector('.wi-builder-panel__campaign-search-value').value = '';
				ensureCampaignChoicesLoaded().then(function () {
					renderCampaignSearchList(wrap, input.value);
				});
			});
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') {
					closeList();
					return;
				}
				if (e.key === 'Enter') {
					var first = listEl.querySelector('.wi-builder-panel__campaign-search-item:not(.is-empty)');
					if (first) {
						e.preventDefault();
						pickId(first.getAttribute('data-id'));
					}
				}
			});
			listEl.addEventListener('mousedown', function (e) {
				var item = e.target && e.target.closest ? e.target.closest('.wi-builder-panel__campaign-search-item') : null;
				if (!item || item.classList.contains('is-empty')) {
					return;
				}
				e.preventDefault();
				pickId(item.getAttribute('data-id'));
			});
			if (!wrap.getAttribute('data-wi-search-doc-bound')) {
				wrap.setAttribute('data-wi-search-doc-bound', '1');
				document.addEventListener('click', function (e) {
					if (!wrap.contains(e.target)) {
						closeList();
					}
				});
			}
		});
	}

	function persistCampaignPick(campaignId) {
		if (!cfg.postId || campaignId < 1) {
			return Promise.resolve(true);
		}
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_pick_webinar');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(campaignId));
		body.append('post_id', String(cfg.postId));
		body.append('persist_only', '1');
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					return false;
				}
				if (Array.isArray(json.data.regPackages)) {
					cfg.regPackages = json.data.regPackages;
				}
				if (Array.isArray(json.data.tyPackages)) {
					cfg.tyPackages = json.data.tyPackages;
				}
				return true;
			})
			.catch(function () { return false; });
	}

	function onCampaignSearchChange(campaignId) {
		if (state.campaignLocked) {
			return;
		}
		if (campaignId < 1 || campaignId === state.campaignId) {
			return;
		}
		state.campaignId = campaignId;
		cfg.campaignId = campaignId;
		state.activePkgId = '';
		persistCampaignPick(campaignId).then(function () {
			fetchCatalog().then(function () {
				if (state.packages.length) {
					loadPackage(state.packages[0]);
				}
			});
		});
	}

	function renderCampaignOptions() {
		initCampaignSearchSelects(root, onCampaignSearchChange);
		root.querySelectorAll('.wi-builder-panel__campaign-search').forEach(function (wrap) {
			setCampaignSearchValue(wrap, state.campaignId);
		});
	}


	function bindSetupPanelChrome() {
		var head = root.querySelector('.wi-builder-panel__head');
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		function togglePanel() {
			var collapsed = root.classList.toggle('is-collapsed');
			root.classList.toggle('is-open', !collapsed);
			// Remember the choice here too: the setup path used to drop it, so on a builder
			// screen the panel jumped back to collapsed after every reload (2026-10-21).
			writeAmbientCollapsedPref(collapsed);
			if (toggle) {
				toggle.textContent = collapsed ? '+' : '−';
				toggle.setAttribute('aria-label', collapsed ? t('expand') : t('collapse'));
			}
			if (head) {
				head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
			}
			if (collapsed) {
				closePreviewOverlay();
			} else {
				hydrateShortcodesPanelContent();
				ensureCampaignChoicesLoaded();
			}
		}
		if (head) {
			head.addEventListener('click', function (e) {
				if (e.target === toggle) {
					return;
				}
				togglePanel();
			});
		}
		if (toggle) {
			toggle.addEventListener('click', function (e) {
				e.stopPropagation();
				togglePanel();
			});
		}
	}

	var AMBIENT_COLLAPSE_KEY = 'wi_bp_ambient_collapsed';

	function readAmbientCollapsedPref() {
		try {
			var v = window.localStorage.getItem(AMBIENT_COLLAPSE_KEY);
			if (v === '1') {
				return true;
			}
			if (v === '0') {
				return false;
			}
		} catch (e) {
			/* ignore */
		}
		return null;
	}

	function writeAmbientCollapsedPref(collapsed) {
		try {
			window.localStorage.setItem(AMBIENT_COLLAPSE_KEY, collapsed ? '1' : '0');
		} catch (e) {
			/* ignore */
		}
	}

	function setPanelCollapsedChrome(collapsed) {
		root.classList.toggle('is-collapsed', !!collapsed);
		root.classList.toggle('is-open', !collapsed);
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		var head = root.querySelector('.wi-builder-panel__head');
		if (toggle) {
			toggle.textContent = collapsed ? '+' : '−';
			toggle.setAttribute('aria-label', collapsed ? t('expand') : t('collapse'));
		}
		if (head) {
			head.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
		}
		if (collapsed) {
			closePreviewOverlay();
		}
	}

	function applyPanelStartCollapsed() {
		if (!wiFlag(cfg.panelStartCollapsed)) {
			return;
		}
		setPanelCollapsedChrome(true);
	}

	function applyAmbientCollapsedPref() {
		if (wiFlag(rescueState().showRescue)) {
			return;
		}
		var pref = readAmbientCollapsedPref();
		if (pref === null) {
			return;
		}
		setPanelCollapsedChrome(pref);
	}

	function ambientShouldStartCollapsed() {
		if (wiFlag(rescueState().showRescue)) {
			return false;
		}
		var pref = readAmbientCollapsedPref();
		if (pref !== null) {
			return pref;
		}
		return wiFlag(cfg.panelStartCollapsed);
	}

	function rescueState() {
		return cfg.rescue || {};
	}

	function rescueCardHtml() {
		var r = rescueState();
		if (wiFlag(r.showRescue)) {
			var previewUrl = r.previewUrl || cfg.viewPageUrl || '';
			return '<div class="wi-builder-panel__rescue is-pending" role="status">' +
				'<strong>' + escHtml(t('rescueTitle')) + '</strong>' +
				'<p class="wi-builder-panel__rescue-what">' + escHtml(t('rescueWhat') || t('rescueBody')) + '</p>' +
				'<p>' + escHtml(t('rescueBody')) + '</p>' +
				'<p class="wi-builder-panel__rescue-hint">' + escHtml(t('rescueHint')) + '</p>' +
				'<div class="wi-builder-panel__rescue-actions">' +
					(r.restoreUrl ? '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--primary wi-builder-panel__rescue-restore" href="' + escHtml(r.restoreUrl) + '">' + escHtml(t('rescueRestore')) + '</a>' : '') +
					(r.keepUrl ? '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--secondary wi-builder-panel__rescue-keep" href="' + escHtml(r.keepUrl) + '">' + escHtml(t('rescueKeep')) + '</a>' : '') +
					(previewUrl ? '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--preview" href="' + escHtml(previewUrl) + '" target="_blank" rel="noopener noreferrer">' + escHtml(t('rescuePreview') || 'What visitors see') + '</a>' : '') +
				'</div>' +
			'</div>';
		}
		if (wiFlag(r.showWarn)) {
			return '<div class="wi-builder-panel__rescue is-warn" role="status">' +
				'<strong>' + escHtml(t('rescueWarnTitle')) + '</strong>' +
				'<p>' + escHtml(t('rescueWarnBody')) + '</p>' +
			'</div>';
		}
		return '';
	}

	function ensureRescueFloatingBanner() {
		var r = rescueState();
		var existing = document.getElementById('wi-gb-rescue-banner');
		// Admin/editor chrome: never show top banner (blocks work). Frontend only.
		if (!wiFlag(r.showBanner) || wiFlag(r.isEditorChrome)) {
			if (existing && existing.parentNode) {
				existing.parentNode.removeChild(existing);
			}
			return;
		}
		if (existing) {
			return;
		}
		var previewUrl = r.previewUrl || cfg.viewPageUrl || '';
		var keepUrl = r.keepUrl || '';
		if (keepUrl && previewUrl) {
			keepUrl += (keepUrl.indexOf('?') >= 0 ? '&' : '?') + 'wi_gb_redirect=' + encodeURIComponent(previewUrl);
		}
		var bar = document.createElement('div');
		bar.id = 'wi-gb-rescue-banner';
		bar.className = 'wi-gb-rescue-banner';
		bar.setAttribute('role', 'alertdialog');
		bar.innerHTML =
			'<div class="wi-gb-rescue-banner__inner">' +
				'<strong>' + escHtml(t('rescueBannerTitle') || t('rescueTitle')) + '</strong>' +
				'<span>' + escHtml(t('rescueWhat') || t('rescueBody')) + ' ' + escHtml(t('rescueBody')) + '</span>' +
				'<span class="wi-gb-rescue-banner__actions">' +
					(r.restoreUrl ? '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--primary" href="' + escHtml(r.restoreUrl) + '">' + escHtml(t('rescueRestore')) + '</a>' : '') +
					(keepUrl ? '<a class="wi-builder-panel__rescue-btn wi-builder-panel__rescue-btn--secondary" href="' + escHtml(keepUrl) + '">' + escHtml(t('rescueKeep')) + '</a>' : '') +
				'</span>' +
			'</div>';
		document.body.appendChild(bar);
	}

	function expandPanelForRescue() {
		var root = document.getElementById('wi-builder-panel');
		if (!root || !wiFlag(rescueState().showRescue)) {
			return;
		}
		root.classList.remove('is-collapsed');
		var head = root.querySelector('.wi-builder-panel__head');
		if (head) {
			head.setAttribute('aria-expanded', 'true');
		}
	}

	function maybeShowGutenbergRescueNotice() {
		// #A1091: Gutenberg top notices looked like one blue text link and blocked work. Panel only.
	}

	function syncWizardRootClasses() {
		var phase = cfg.setupPhase || '';
		var active = cfg.panelMode === 'setup'
			|| wiFlag(cfg.needsBuild)
			|| wiFlag(cfg.needsPublish)
			|| wiFlag(cfg.needsLandingTemplate)
			|| cfg.setupPhase === 'landing';
		root.classList.toggle('is-wi-wizard-setup', !!active);
		root.classList.toggle('is-setup-webinar', cfg.panelMode === 'setup' && phase === 'webinar');
	}

	function applySetupRefreshData(data) {
		if (!data) {
			return false;
		}
		if (data.setupPhase) {
			cfg.setupPhase = data.setupPhase;
		}
		if (data.panelMode) {
			cfg.panelMode = data.panelMode;
		}
		if (data.needsPublish !== undefined) {
			cfg.needsPublish = data.needsPublish ? 1 : 0;
		}
		if (data.needsBuild !== undefined) {
			cfg.needsBuild = data.needsBuild ? 1 : 0;
		}
		if (data.needsLandingTemplate !== undefined) {
			cfg.needsLandingTemplate = data.needsLandingTemplate ? 1 : 0;
		}
		if (data.hasWiLandingTemplate !== undefined) {
			cfg.hasWiLandingTemplate = data.hasWiLandingTemplate ? 1 : 0;
		}
		if (data.landingStepDone !== undefined) {
			cfg.landingStepDone = data.landingStepDone ? 1 : 0;
		}
		if (data.pageTemplateSlug !== undefined) {
			cfg.pageTemplateSlug = data.pageTemplateSlug;
		}
		if (data.landingTemplateSlug) {
			cfg.landingTemplateSlug = data.landingTemplateSlug;
		}
		if (data.wizardComplete !== undefined) {
			cfg.wizardComplete = data.wizardComplete ? 1 : 0;
		}
		if (data.dashboardUrl) {
			cfg.dashboardUrl = data.dashboardUrl;
		}
		if (data.viewPageUrl) {
			cfg.viewPageUrl = data.viewPageUrl;
		}
		if (data.linkedPageId) {
			cfg.linkedPageId = data.linkedPageId;
		}
		if (data.linkedEditUrl) {
			cfg.linkedEditUrl = data.linkedEditUrl;
		}
		if (data.campaignId !== undefined) {
			state.campaignId = parseInt(data.campaignId, 10) || 0;
			cfg.campaignId = state.campaignId;
			root.querySelectorAll('.wi-builder-panel__campaign-search').forEach(function (wrap) {
				setCampaignSearchValue(wrap, state.campaignId);
			});
		}
		if (data.needsWebinarPick !== undefined) {
			cfg.needsWebinarPick = data.needsWebinarPick ? 1 : 0;
		}
		if (data.pageAttached !== undefined) {
			cfg.pageAttached = data.pageAttached ? 1 : 0;
		}
		if (data.pagePublished !== undefined) {
			cfg.pagePublished = data.pagePublished ? 1 : 0;
		}
		if (data.webinarPublished !== undefined) {
			cfg.webinarPublished = data.webinarPublished ? 1 : 0;
		}
		if (data.editorChoice !== undefined) {
			cfg.editorChoice = data.editorChoice || '';
		}
		if (data.needsEditorChoice !== undefined) {
			cfg.needsEditorChoice = data.needsEditorChoice ? 1 : 0;
		}
		if (data.usesGutenbergBuild !== undefined) {
			cfg.usesGutenbergBuild = data.usesGutenbergBuild ? 1 : 0;
		}
		if (Array.isArray(data.regPackages)) {
			cfg.regPackages = data.regPackages;
		}
		if (Array.isArray(data.tyPackages)) {
			cfg.tyPackages = data.tyPackages;
		}
		if (data.wizardSurface) {
			cfg.wizardSurface = data.wizardSurface;
		}
		if (cfg.panelMode === 'setup') {
			renderSetup();
			return true;
		}
		initShortcodesPanel();
		if (wiFlag(cfg.wizardComplete)) {
			showPanelNotice(t('setupWizardClosed'));
		}
		return true;
	}

	function bindSetupWizardDelegation() {
		if (root.getAttribute('data-wi-wizard-delegate')) {
			return;
		}
		root.setAttribute('data-wi-wizard-delegate', '1');
		root.addEventListener('click', function (e) {
			var editorChoiceEl = e.target && e.target.closest ? e.target.closest('[data-wi-editor-choice]') : null;
			if (editorChoiceEl && root.contains(editorChoiceEl)) {
				var choice = editorChoiceEl.getAttribute('data-wi-editor-choice');
				if (choice === 'block' || choice === 'external') {
					if (editorChoiceEl.tagName === 'A') {
						setEditorChoice(choice, null);
						return;
					}
					e.preventDefault();
					setEditorChoice(choice, editorChoiceEl);
					return;
				}
			}
			var btn = e.target && e.target.closest ? e.target.closest('button') : null;
			if (!btn || btn.disabled || !root.contains(btn)) {
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-build-done')) {
				e.preventDefault();
				if (cfg.setupPhase === 'builder' && isGutenbergBuildPath() && cfg.postId > 0) {
					maybeUnlockThenBuildDone(btn);
					return;
				}
				setBtnBusy(btn, true);
				completeBuild().then(function (ok) {
					if (!ok) {
						setBtnBusy(btn, false);
					}
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-publish-now')) {
				e.preventDefault();
				setBtnBusy(btn, true);
				publishPage().then(function (ok) {
					if (!ok) {
						setBtnBusy(btn, false);
					}
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-continue') && cfg.setupPhase === 'builder') {
				e.preventDefault();
				setBtnBusy(btn, true);
				completeSetup().then(function (ok) {
					if (!ok) {
						setBtnBusy(btn, false);
					}
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-refresh')) {
				if (cfg.setupPhase === 'page' && !(cfg.postId > 0)) {
					window.location.reload();
					return;
				}
				e.preventDefault();
				setBtnBusy(btn, true);
				refreshSetupPhase().then(function () {
					setBtnBusy(btn, false);
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-skip')) {
				e.preventDefault();
				setBtnBusy(btn, true);
				skipWizard().then(function (ok) {
					if (!ok) {
						setBtnBusy(btn, false);
					}
				});
			}
		});
	}

	function bindElementorWizardSync() {
		if (!cfg.postId || cfg.panelMode !== 'setup' || root.getAttribute('data-wi-elementor-sync')) {
			return;
		}
		root.setAttribute('data-wi-elementor-sync', '1');
		var runRefresh = function () {
			if (state.campaignId < 1 || cfg.setupPhase === 'build') {
				return;
			}
			refreshSetupPhase();
		};
		if (window.jQuery) {
			jQuery(window).on('elementor:document:save elementor/document/after_save', runRefresh);
		}
		if (window.elementor && typeof elementor.on === 'function') {
			elementor.on('document:save', runRefresh);
		}
	}

	function beaconEditorChoiceExternal() {
		if (!(cfg.postId > 0) || state.campaignId < 1) {
			return;
		}
		var params = new URLSearchParams();
		params.append('action', 'wi_panel_page_builder_set_editor_choice');
		params.append('nonce', cfg.nonce);
		params.append('campaign_id', String(state.campaignId));
		params.append('post_id', String(cfg.postId));
		params.append('editor_choice', 'external');
		var body = params.toString();
		var sent = false;
		try {
			if (navigator.sendBeacon) {
				sent = navigator.sendBeacon(cfg.ajaxUrl, new Blob([body], { type: 'application/x-www-form-urlencoded' }));
			}
		} catch (e) {
			sent = false;
		}
		if (!sent) {
			fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				keepalive: true,
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body
			}).catch(function () {});
		}
		cfg.editorChoice = 'external';
		cfg.needsEditorChoice = 0;
	}

	function isBuilderLeaveTarget(el) {
		if (!el || !el.closest) {
			return false;
		}
		var node = el.closest('a, button, #elementor-switch-mode-button, .elementor-switch-mode');
		if (!node) {
			return false;
		}
		var id = node.id || '';
		var cls = typeof node.className === 'string' ? node.className : '';
		if (id === 'elementor-switch-mode-button' || cls.indexOf('elementor-switch-mode') !== -1) {
			return true;
		}
		var href = node.getAttribute('href') || '';
		if (!href) {
			return false;
		}
		var markers = [
			'action=elementor',
			'et_fb=1',
			'bricks=run',
			'fl_builder',
			'ct_builder=true',
			'breakdance=builder',
			'oxygen=builder',
			'action=architect',
			'tve=true'
		];
		for (var i = 0; i < markers.length; i++) {
			if (href.indexOf(markers[i]) !== -1) {
				return true;
			}
		}
		return false;
	}

	function bindBuilderLeaveTrack() {
		if (cfg.panelMode !== 'setup' || root.getAttribute('data-wi-builder-leave')) {
			return;
		}
		root.setAttribute('data-wi-builder-leave', '1');
		document.addEventListener('click', function (e) {
			if (cfg.editorChoice === 'block' || cfg.editorChoice === 'external') {
				return;
			}
			if (cfg.setupPhase !== 'builder' && cfg.setupPhase !== 'page' && cfg.setupPhase !== 'build') {
				return;
			}
			if (!isBuilderLeaveTarget(e.target)) {
				return;
			}
			beaconEditorChoiceExternal();
		}, true);
	}

	function bindGutenbergWizardSync() {
		if (!wiFlag(cfg.isBlockEditor) || cfg.panelMode !== 'setup' || root.getAttribute('data-wi-gb-sync')) {
			return;
		}
		root.setAttribute('data-wi-gb-sync', '1');
		var runRefresh = function () {
			if (state.campaignId < 1) {
				return;
			}
			if (
				cfg.setupPhase === 'page'
				|| cfg.setupPhase === 'publish'
				|| cfg.setupPhase === 'complete'
				|| wiFlag(cfg.needsPublish)
			) {
				refreshSetupPhase();
			}
		};
		if (window.wp && wp.data && typeof wp.data.subscribe === 'function') {
			var wasSaving = false;
			wp.data.subscribe(function () {
				var editor = wp.data.select('core/editor');
				var isSaving = editor && editor.isSavingPost();
				if (wasSaving && !isSaving) {
					if (editor && typeof editor.getCurrentPostId === 'function') {
						var newId = parseInt(editor.getCurrentPostId(), 10) || 0;
						if (newId > 0) {
							cfg.postId = newId;
						}
					}
					runRefresh();
				}
				wasSaving = !!isSaving;
			});
		}
		window.addEventListener('focus', runRefresh);
	}

	function maybeUnlockThenBuildDone(btn) {
		setBtnBusy(btn, true);
		var runBuildDone = function () {
			if (!editorContentHasWiSurfaceShortcodes()) {
				showPanelNotice(t('setupBuildNeedShortcodes'));
				setBtnBusy(btn, false);
				return;
			}
			completeBuild().then(function (ok) {
				if (!ok) {
					setBtnBusy(btn, false);
				}
			});
		};
		if (isGutenbergBuildPath() && cfg.postId > 0 && cfg.setupPhase === 'builder') {
			if (!editorContentHasWiSurfaceShortcodes()) {
				showPanelNotice(t('setupBuildNeedShortcodes'));
				setBtnBusy(btn, false);
				return;
			}
			completeSetup().then(function (ok) {
				if (ok) {
					runBuildDone();
					return;
				}
				refreshSetupPhase().then(function (refOk) {
					if (refOk && cfg.setupPhase === 'build') {
						runBuildDone();
						return;
					}
					setBtnBusy(btn, false);
				});
			});
			return;
		}
		runBuildDone();
	}

	function setupPhaseAllowsBack(phase) {
		if (phase === 'webinar') {
			return false;
		}
		if (phase === 'page') {
			return !!wiFlag(cfg.standaloneWizard);
		}
		if (phase === 'builder') {
			return state.campaignId > 0 && (cfg.editorChoice === 'block' || cfg.editorChoice === 'external');
		}
		if (phase === 'build' || phase === 'landing' || phase === 'publish' || phase === 'complete') {
			return state.campaignId > 0;
		}
		return false;
	}

	function setupFooterHtml(phase) {
		var skip = '';
		if (wiFlag(cfg.showSkipWizard)) {
			skip = '<button type="button" class="wi-builder-panel__setup-skip">' + escHtml(t('setupSkipWizard')) + '</button>';
		}
		var back = '';
		if (setupPhaseAllowsBack(phase)) {
			back = '<button type="button" class="wi-builder-panel__setup-back wi-builder-panel__setup-back--footer" data-back-from="' + escHtml(phase) + '">' + escHtml(t('setupGoBackBtn')) + '</button>';
		}
		if (!back && !skip) {
			return '';
		}
		var cls = 'wi-builder-panel__setup-footer';
		if (!back) {
			cls += ' wi-builder-panel__setup-footer--no-back';
		}
		return '<div class="' + cls + '">' + back + skip + '</div>';
	}

	function setupShellHtml(bodyHtml, phase) {
		var footer = setupFooterHtml(phase || cfg.setupPhase || '');
		var panelTitle = wiFlag(rescueState().showRescue) ? t('rescueTitle') : t('title');
		return '<div class="wi-builder-panel">' +
			'<div class="wi-builder-panel__head" role="button" tabindex="0" aria-expanded="true">' +
				'<strong>' + escHtml(panelTitle) + '</strong>' +
				'<button type="button" class="wi-builder-panel__toggle" aria-label="' + escHtml(t('collapse')) + '">−</button>' +
			'</div>' +
			'<div class="wi-builder-panel__body">' + rescueCardHtml() + bodyHtml + footer + '</div>' +
		'</div>';
	}

	function refreshSetupPhase() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_refresh_setup');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () { return false; });
	}

	function publishPage() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_publish_page');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json) || t('setupPublishFailed'));
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () {
				showPanelNotice(t('setupPublishFailed'));
				return false;
			});
	}

	function linkExistingPage(pageId) {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_link_page');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('page_id', String(pageId));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json) || t('setupLinkThisPageFailed'));
					return false;
				}
				cfg.setupPhase = json.data.setupPhase || cfg.setupPhase || 'complete';
				cfg.linkedPageId = json.data.linkedPageId || pageId;
				cfg.linkedEditUrl = json.data.linkedEditUrl || cfg.linkedEditUrl;
				if (json.data.pageAttached !== undefined) {
					cfg.pageAttached = json.data.pageAttached ? 1 : 0;
				} else {
					cfg.pageAttached = 1;
				}
				if (json.data.wizardComplete !== undefined) {
					cfg.wizardComplete = json.data.wizardComplete ? 1 : 0;
				}
				try {
					window.sessionStorage.setItem('wi-sc-page-linked', String(Date.now()));
				} catch (err) {}
				try {
					window.dispatchEvent(new CustomEvent('wi-sc-page-linked', { detail: { pageId: pageId, campaignId: state.campaignId } }));
				} catch (err2) {}
				renderSetup();
				return true;
			})
			.catch(function () {
				showPanelNotice(t('setupLinkThisPageFailed'));
				return false;
			});
	}

	function completeSetup() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_continue');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					if (json && json.data && json.data.setupPhase) {
						cfg.setupPhase = json.data.setupPhase;
						renderSetup();
					}
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () { return false; });
	}

	function skipWizard() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_skip_wizard');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				if (json.data.campaignId !== undefined) {
					var cid = parseInt(json.data.campaignId, 10) || 0;
					if (cid > 0) {
						state.campaignId = cid;
						cfg.campaignId = cid;
					}
				}
				cfg.panelMode = 'shortcodes';
				cfg.showSkipWizard = 0;
				if (Array.isArray(json.data.regPackages)) {
					cfg.regPackages = json.data.regPackages;
				}
				if (Array.isArray(json.data.tyPackages)) {
					cfg.tyPackages = json.data.tyPackages;
				}
				initShortcodesPanel();
				return true;
			})
			.catch(function () { return false; });
	}

	function setupNavHtml(fromPhase, continueClass, continueLabel, showBack) {
		return '<button type="button" class="' + continueClass + '">' + escHtml(continueLabel) + '</button>';
	}

	function bindSetupBackButtons(scope) {
		var host = scope || root;
		host.querySelectorAll('.wi-builder-panel__setup-back').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var from = btn.getAttribute('data-back-from') || '';
				setBtnBusy(btn, true);
				goSetupBack(from).then(function (ok) {
					if (!ok) {
						setBtnBusy(btn, false);
					}
				});
			});
		});
	}

	function goSetupBack(fromPhase) {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_setup_back');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		body.append('phase', fromPhase);
		if (cfg.standaloneWizard) {
			body.append('standalone_wizard', '1');
		}
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () { return false; });
	}

	function setupProgressHtml(phase) {
		var withLanding = isGutenbergBuildPath();
		var map = withLanding
			? { webinar: 1, page: 2, builder: 3, build: 4, landing: 5, publish: 6, complete: 6 }
			: { webinar: 1, page: 2, builder: 3, build: 4, publish: 5, complete: 5 };
		var step = map[phase] || 1;
		var total = cfg.standaloneWizard ? (withLanding ? 6 : 5) : (withLanding ? 5 : 4);
		if (!cfg.standaloneWizard && phase === 'webinar') {
			step = 1;
		} else if (!cfg.standaloneWizard) {
			step = Math.max( 1, step - 1 );
		}
		return '<p class="wi-builder-panel__setup-progress">' + escHtml(t('setupProgress').replace('%1$s', String(step)).replace('%2$s', String(total))) + '</p>';
	}

	function completeWebinarPick(campaignId) {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_pick_webinar');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(campaignId));
		body.append('post_id', String(cfg.postId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				state.campaignId = parseInt(json.data.campaignId, 10) || campaignId;
				cfg.campaignId = state.campaignId;
				cfg.needsWebinarPick = 0;
				cfg.setupPhase = json.data.setupPhase || 'page';
				cfg.panelMode = json.data.panelMode || 'setup';
				if (json.data.suggestedPageTitle) {
					cfg.suggestedPageTitle = json.data.suggestedPageTitle;
				}
				if (Array.isArray(json.data.regPackages)) {
					cfg.regPackages = json.data.regPackages;
				}
				if (Array.isArray(json.data.tyPackages)) {
					cfg.tyPackages = json.data.tyPackages;
				}
				prefillSuggestedPageTitle();
				renderSetup();
				return true;
			})
			.catch(function () { return false; });
	}

	function setupRegPageSeenKey() {
		return 'wi_bp_reg_seen_' + String(cfg.postId || cfg.linkedPageId || 0);
	}

	function regPageAlreadySeen() {
		try {
			return window.sessionStorage.getItem(setupRegPageSeenKey()) === '1';
		} catch (e) {
			return false;
		}
	}

	function isGutenbergBuildPath() {
		if (cfg.editorChoice === 'external') {
			return false;
		}
		if (cfg.editorChoice === 'block') {
			return true;
		}
		return wiFlag(cfg.usesGutenbergBuild) || (wiFlag(cfg.isBlockEditor) && cfg.postId > 0);
	}

	function setEditorChoice(choice, btn) {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_set_editor_choice');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || 0));
		body.append('editor_choice', choice);
		if (btn) {
			setBtnBusy(btn, true);
		}
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					if (btn) {
						setBtnBusy(btn, false);
					}
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () {
				if (btn) {
					setBtnBusy(btn, false);
				}
				return false;
			});
	}

	function setupEditorChoiceHtml() {
		return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--editor-choice">' +
			setupProgressHtml('builder') +
			'<strong>' + escHtml(t('setupEditorChoiceTitle')) + '</strong>' +
			'<p>' + escHtml(t('setupEditorChoiceBody')) + '</p>' +
			'<div class="wi-builder-panel__setup-editor-choices">' +
				'<button type="button" class="wi-builder-panel__setup-editor-choice wi-builder-panel__setup-editor-choice--block" data-wi-editor-choice="block">' + escHtml(t('setupEditorStayBlock')) + '</button>' +
			'</div>' +
			'<p class="wi-builder-panel__setup-editor-hint">' + escHtml(t('setupEditorExternalHint')) + '</p>' +
		'</div>';
	}

	function setupPublishPageBlockHtml() {
		if (wiFlag(cfg.pagePublished)) {
			return '';
		}
		return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--publish-reminder">' +
			'<strong>' + escHtml(tSurface('setupPublishTitle', 'setupPublishTitleTy')) + '</strong>' +
			'<p>' + escHtml(tSurface('setupPublishBody', 'setupPublishBodyTy')) + '</p>' +
			'<p class="wi-builder-panel__setup-publish-hint">' + escHtml(t('setupPublishBuilderHint')) + '</p>' +
			'<button type="button" class="wi-builder-panel__setup-publish-now wi-builder-panel__setup-continue">' + escHtml(t('setupPublishNow')) + '</button>' +
			'<button type="button" class="wi-builder-panel__setup-refresh">' + escHtml(t('setupRefresh')) + '</button>' +
		'</div>';
	}

	function setupLandingCompareHtml() {
		var focusSelected = wiFlag(cfg.hasWiLandingTemplate);
		var busyClass = 'wi-builder-panel__landing-card wi-builder-panel__landing-card--busy' + (focusSelected ? '' : ' is-selected');
		var focusClass = 'wi-builder-panel__landing-card wi-builder-panel__landing-card--focus' + (focusSelected ? ' is-selected' : '');
		return '<div class="wi-builder-panel__landing-compare" role="group" aria-label="' + escHtml(t('setupLandingTitle')) + '">' +
			'<button type="button" class="' + busyClass + '" data-wi-landing-choice="busy" aria-pressed="' + (focusSelected ? 'false' : 'true') + '">' +
				'<span class="wi-builder-panel__landing-preview" aria-hidden="true">' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--header"></span>' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--nav"></span>' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--content"></span>' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--footer"></span>' +
				'</span>' +
				'<span class="wi-builder-panel__landing-card-label">' + escHtml(t('setupLandingCompareLeft')) + '</span>' +
			'</button>' +
			'<button type="button" class="' + focusClass + '" data-wi-landing-choice="focus" aria-pressed="' + (focusSelected ? 'true' : 'false') + '">' +
				'<span class="wi-builder-panel__landing-preview" aria-hidden="true">' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--content wi-builder-panel__landing-wire--tall"></span>' +
					'<span class="wi-builder-panel__landing-wire wi-builder-panel__landing-wire--wi-footer"></span>' +
				'</span>' +
				'<span class="wi-builder-panel__landing-card-label">' + escHtml(t('setupLandingCompareRight')) + '</span>' +
			'</button>' +
		'</div>';
	}

	function setupLandingTemplateStepHtml() {
		var previewUrl = cfg.viewPageUrl || '';
		var focusSelected = wiFlag(cfg.hasWiLandingTemplate);
		var busyBtnClass = 'wi-builder-panel__setup-landing-skip' + (focusSelected ? '' : ' is-primary');
		var focusBtnClass = 'wi-builder-panel__setup-landing-apply' + (focusSelected ? ' is-primary' : '');
		var actions = '<div class="wi-builder-panel__setup-landing-choice-row">' +
				'<button type="button" class="' + busyBtnClass + '">' + escHtml(t('setupLandingSkipBtn')) + '</button>' +
				'<button type="button" class="' + focusBtnClass + '">' + escHtml(t('setupLandingApplyBtn')) + '</button>' +
			'</div>' +
			'<div class="wi-builder-panel__setup-landing-continue-row">' +
				(previewUrl ? ('<button type="button" class="wi-builder-panel__setup-link wi-builder-panel__setup-landing-preview" data-wi-action="view-page" data-view-url="' + escHtml(previewUrl) + '">' + escHtml(t('setupLandingPreviewBtn')) + '</button>') : '') +
				'<button type="button" class="wi-builder-panel__setup-landing-continue">' + escHtml(t('setupContinue')) + '</button>' +
			'</div>';
		return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--landing">' +
			setupProgressHtml('landing') +
			'<strong>' + escHtml(t('setupLandingTitle')) + '</strong>' +
			'<p>' + escHtml(t('setupLandingBody')) + '</p>' +
			setupLandingCompareHtml() +
			'<div class="wi-builder-panel__setup-landing-actions">' + actions + '</div>' +
		'</div>';
	}

	function setupPbChromeNudgeStepHtml() {
		return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--landing wi-builder-panel__setup-step--pb-chrome">' +
			setupProgressHtml('landing') +
			'<strong>' + escHtml(t('setupPbChromeTitle')) + '</strong>' +
			'<p>' + escHtml(t('setupPbChromeBody')) + '</p>' +
			'<p class="wi-builder-panel__setup-pb-chrome-hint">' + escHtml(t('setupPbChromeHint')) + '</p>' +
			'<div class="wi-builder-panel__setup-shortcodes">' + shortcodesBodyHtml() + '</div>' +
			'<div class="wi-builder-panel__setup-landing-actions">' +
				'<div class="wi-builder-panel__setup-landing-choice-row">' +
					'<button type="button" class="wi-builder-panel__setup-pb-chrome-skip">' + escHtml(t('setupPbChromeSkip')) + '</button>' +
					'<button type="button" class="wi-builder-panel__setup-pb-chrome-continue is-primary">' + escHtml(t('setupPbChromeContinue')) + '</button>' +
				'</div>' +
			'</div>' +
		'</div>';
	}

	function syncEditorPageTemplate(slug) {
		try {
			if (slug === undefined || slug === null || !window.wp || !wp.data) {
				return;
			}
			var editor = wp.data.dispatch('core/editor');
			if (editor && editor.editPost) {
				editor.editPost({ template: slug === 'default' ? '' : String(slug) });
			}
		} catch (e) {}
	}

	function getAvailablePageTemplates() {
		try {
			if (!window.wp || !wp.data || !wp.data.select('core/editor')) {
				return null;
			}
			var settings = wp.data.select('core/editor').getEditorSettings();
			if (!settings || typeof settings.availableTemplates !== 'object' || !settings.availableTemplates) {
				return null;
			}
			return settings.availableTemplates;
		} catch (e) {
			return null;
		}
	}

	function isRestSafeTemplateSlug(slug) {
		if (slug === undefined || slug === null || slug === '' || slug === 'default') {
			return true;
		}
		var s = String(slug);
		var available = getAvailablePageTemplates();
		if (available && typeof available === 'object') {
			if (Object.prototype.hasOwnProperty.call(available, s)) {
				return true;
			}
			// The classic_gb WI slug is often absent from the theme_page_templates enum, but the
			// server REST-Guard (rest_after_insert_page) now persists it regardless — so trust it
			// instead of blanking the template on save (#A1131).
			if (s.indexOf('//page-webinar-registration') !== -1 || s === 'page-webinar-registration' || s === 'page-webinar-registration.php') {
				return true;
			}
			return false;
		}
		if (s.indexOf('//page-webinar-registration') !== -1 || s === 'page-webinar-registration' || s === 'page-webinar-registration.php') {
			return true;
		}
		return true;
	}

	function clearInvalidEditorTemplate() {
		try {
			if (!window.wp || !wp.data || !wp.data.select('core/editor')) {
				return false;
			}
			var select = wp.data.select('core/editor');
			var editor = wp.data.dispatch('core/editor');
			if (!select || !editor || !editor.editPost || !select.getEditedPostAttribute) {
				return false;
			}
			var current = select.getEditedPostAttribute('template') || '';
			if (!current || isRestSafeTemplateSlug(current)) {
				return false;
			}
			editor.editPost({ template: '' });
			return true;
		} catch (e) {
			return false;
		}
	}

	function syncEditorTemplateFromServer(slug) {
		if (slug === undefined || slug === null) {
			return;
		}
		var s = String(slug);
		if (s === 'default') {
			s = '';
		}
		if (!isRestSafeTemplateSlug(s)) {
			clearInvalidEditorTemplate();
			return;
		}
		syncEditorPageTemplate(s);
	}

	function wiNormalizeShortcodeQuotes(content) {
		if (!content) {
			return '';
		}
		// Block serializers may store the shortcode inside JSON attributes with escaped quotes:
		// \" , \\u0022 (double) or \u0027 (single). Normalize them so the same matcher works
		// for plain, escaped and JSON-unicode markup.
		return String(content)
			.replace(/\\+u0022/gi, '"')
			.replace(/\\+u0027/gi, "'")
			.replace(/\\+"/g, '"')
			.replace(/\\+'/g, "'");
	}

	function editorContentHasWiSurfaceShortcodes() {
		var content = '';
		try {
			if (window.wp && wp.data && wp.data.select('core/editor') && wp.data.select('core/editor').getEditedPostContent) {
				content = String(wp.data.select('core/editor').getEditedPostContent() || '');
			}
		} catch (e) {}
		if (!content) {
			return false;
		}
		content = wiNormalizeShortcodeQuotes(content);
		var surface = cfg.wizardSurface || 'reg';
		if (surface === 'ty') {
			return /\[\s*webinarignition_ty_[a-z0-9_]+\b/i.test(content)
				|| /\[\s*wi_webinar_block\b[^\]]*block=["']ty_/is.test(content);
		}
		return /\[\s*wi_webinar_block\b[^\]]*block=["']reg_/is.test(content);
	}

	function saveEditorPost() {
		return new Promise(function (resolve) {
			try {
				if (!window.wp || !wp.data) {
					resolve(true);
					return;
				}
				clearInvalidEditorTemplate();
				var select = wp.data.select('core/editor');
				var editor = wp.data.dispatch('core/editor');
				if (!select || !editor || !editor.savePost) {
					resolve(true);
					return;
				}
				if (!select.isEditedPostDirty()) {
					resolve(true);
					return;
				}
				var sawSaving = false;
				var unsub = wp.data.subscribe(function () {
					if (select.isSavingPost() || select.isAutosavingPost()) {
						sawSaving = true;
						return;
					}
					if (!sawSaving) {
						return;
					}
					unsub();
					resolve(!select.didPostSaveRequestFail());
				});
				editor.savePost();
			} catch (e) {
				resolve(false);
			}
		});
	}

	function openGutenbergPageView(url) {
		return saveEditorPost().then(function (ok) {
			if (!ok) {
				showPanelNotice(t('setupLandingSaveFailed'));
				return false;
			}
			var target = url || cfg.viewPageUrl || '';
			if (!target && window.wp && wp.data && wp.data.select('core/editor')) {
				var ed = wp.data.select('core/editor');
				target = ed.getPermalink() || ed.getCurrentPostPreviewLink() || '';
			}
			if (target) {
				window.open(target, '_blank', 'noopener,noreferrer');
			}
			return !!target;
		});
	}

	function bindViewPageButtons(scope) {
		var el = scope || root;
		el.querySelectorAll('[data-wi-action="view-page"]').forEach(function (btn) {
			if (btn.getAttribute('data-wi-view-bound')) {
				return;
			}
			btn.setAttribute('data-wi-view-bound', '1');
			btn.addEventListener('click', function (e) {
				e.preventDefault();
				var href = btn.getAttribute('data-view-url') || btn.getAttribute('href') || cfg.viewPageUrl || '';
				setBtnBusy(btn, true);
				openGutenbergPageView(href).finally(function () {
					setBtnBusy(btn, false);
				});
			});
		});
	}

	function landingAjaxRefresh(action) {
		var body = new FormData();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () { return false; });
	}

	function clearLandingTemplate() {
		// #A1130: Meta via AJAX only — never savePost with a non-enum template slug first.
		clearInvalidEditorTemplate();
		return landingAjaxRefresh('wi_panel_page_builder_clear_landing_template').then(function (ok) {
			if (!ok) {
				return false;
			}
			syncEditorTemplateFromServer(cfg.pageTemplateSlug !== undefined ? cfg.pageTemplateSlug : '');
			return true;
		});
	}

	function applyLandingTemplate() {
		// #A1130: Server sets _wp_page_template; Gutenberg REST often rejects classic_gb prefixed slugs.
		clearInvalidEditorTemplate();
		return landingAjaxRefresh('wi_panel_page_builder_apply_landing_template').then(function (ok) {
			if (!ok) {
				return false;
			}
			syncEditorTemplateFromServer(cfg.pageTemplateSlug !== undefined ? cfg.pageTemplateSlug : '');
			return true;
		});
	}

	function skipLandingTemplate() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_landing_skip');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); })
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				return applySetupRefreshData(json.data);
			})
			.catch(function () { return false; });
	}

	function setupCompletePhaseShellHtml() {
		return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--complete">' +
			setupProgressHtml('complete') +
			'<strong>' + escHtml(tSurface('setupCompleteTitle', 'setupCompleteTitleTy')) + '</strong>' +
			'<p>' + escHtml(tSurface('setupCompleteBody', 'setupCompleteBodyTy')) + '</p>' +
			setupCompleteActionsHtml() +
		'</div>';
	}

	function setupCompleteActionsHtml() {
		var regSeen = regPageAlreadySeen();
		var attached = wiFlag(cfg.pageAttached);
		var regDoneClass = (regSeen || attached) ? ' is-done' : '';
		var attachDoneClass = attached ? ' is-done' : '';
		var regBlock = cfg.viewPageUrl
			? ('<a class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--primary' + regDoneClass + '" href="' + escHtml(cfg.viewPageUrl) + '" target="_blank" rel="noopener noreferrer" data-wi-action="reg-page">' +
				'<span class="wi-builder-panel__setup-complete-step">1</span>' +
				'<span class="wi-builder-panel__setup-complete-text">' + escHtml(tSurface('setupOpenRegPage', 'setupOpenTyPage')) + '</span>' +
				'<span class="wi-builder-panel__setup-complete-check" aria-hidden="true"></span>' +
			'</a>')
			: '';
		var attachBlock = '';
		if (cfg.viewPageUrl || cfg.postId > 0) {
			attachBlock = '<div class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--attach' + attachDoneClass + '">' +
				'<span class="wi-builder-panel__setup-complete-step">2</span>' +
				'<span class="wi-builder-panel__setup-complete-text">' +
					'<strong class="wi-builder-panel__setup-complete-label">' + escHtml(tSurface('setupAttachRegPage', 'setupAttachTyPage')) + '</strong>' +
					( attached ? '' : ('<span class="wi-builder-panel__setup-complete-hint">' + escHtml(tSurface('setupAttachRegPageHint', 'setupAttachTyPageHint')) + '</span>') ) +
					( attached ? '' : ('<button type="button" class="wi-builder-panel__setup-link-page wi-builder-panel__setup-continue" data-wi-action="link-this-page">' + escHtml(t('setupLinkThisPage')) + '</button>') ) +
				'</span>' +
				'<span class="wi-builder-panel__setup-complete-check" aria-hidden="true"></span>' +
			'</div>';
		}
		var dashBlock = '';
		if (cfg.dashboardUrl) {
			if (attached) {
				dashBlock = '<a class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--secondary" href="' + escHtml(cfg.dashboardUrl) + '" data-wi-action="settings">' +
					'<span class="wi-builder-panel__setup-complete-step">3</span>' +
					'<span class="wi-builder-panel__setup-complete-text">' + escHtml(t('setupNextChecklist')) + '</span>' +
				'</a>';
			} else {
				dashBlock = '<div class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--secondary is-locked">' +
					'<span class="wi-builder-panel__setup-complete-step">3</span>' +
					'<span class="wi-builder-panel__setup-complete-text">' +
						'<strong class="wi-builder-panel__setup-complete-label">' + escHtml(t('setupNextChecklist')) + '</strong>' +
						'<span class="wi-builder-panel__setup-complete-hint">' + escHtml(t('setupChecklistLockedHint')) + '</span>' +
					'</span>' +
				'</div>';
			}
		}
		var webinarBlock = '';
		if (!wiFlag(cfg.webinarPublished) && cfg.dashboardUrl && attached) {
			webinarBlock = '<a class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--webinar" href="' + escHtml(cfg.dashboardUrl) + '" target="_blank" rel="noopener noreferrer">' +
				'<span class="wi-builder-panel__setup-complete-step">4</span>' +
				'<span class="wi-builder-panel__setup-complete-text">' +
					'<strong class="wi-builder-panel__setup-complete-label">' + escHtml(t('setupPublishWebinar')) + '</strong>' +
					'<span class="wi-builder-panel__setup-complete-hint">' + escHtml(tSurface('setupPublishWebinarHint', 'setupPublishWebinarHintTy')) + '</span>' +
				'</span>' +
			'</a>';
		}
		return '<div class="wi-builder-panel__setup-complete-actions">' + regBlock + attachBlock + dashBlock + webinarBlock + '</div>' +
			'<p class="wi-builder-panel__setup-wizard-closed' + (wiFlag(cfg.wizardComplete) ? ' is-done' : '') + '">' +
				escHtml(wiFlag(cfg.wizardComplete) ? tSurface('setupWizardClosed', 'setupWizardClosedTy') : t('setupWizardClosing')) +
			'</p>';
	}

	function hasBlockEditorStore() {
		try {
			return !!(window.wp && wp.data && wp.data.select && wp.data.select('core/editor'));
		} catch (e) {
			return false;
		}
	}

	function blockEditorDirty() {
		try {
			var select = wp.data.select('core/editor');
			return !!(select && select.isEditedPostDirty && select.isEditedPostDirty());
		} catch (e) {
			return false;
		}
	}

	function bindSetupCompleteActions() {
		bindViewPageButtons(root);
		root.querySelectorAll('[data-wi-action="reg-page"]').forEach(function (link) {
			if (link.getAttribute('data-wi-view-bound')) {
				return;
			}
			link.setAttribute('data-wi-view-bound', '1');
			link.addEventListener('click', function (e) {
				var markSeen = function () {
					try {
						window.sessionStorage.setItem(setupRegPageSeenKey(), '1');
					} catch (err) {}
					link.classList.add('is-done');
				};
				// No block editor, or block editor with no unsaved changes:
				// let the native target="_blank" open the page, just mark seen.
				if (!hasBlockEditorStore() || !blockEditorDirty()) {
					markSeen();
					return;
				}
				// Block editor with unsaved changes: save first, then open.
				e.preventDefault();
				var href = link.getAttribute('href') || cfg.viewPageUrl || '';
				setBtnBusy(link, true);
				openGutenbergPageView(href).finally(function () {
					setBtnBusy(link, false);
					markSeen();
				});
			});
		});
		root.querySelectorAll('[data-wi-action="link-this-page"]').forEach(function (btn) {
			if (btn.getAttribute('data-wi-link-bound')) {
				return;
			}
			btn.setAttribute('data-wi-link-bound', '1');
			btn.addEventListener('click', function () {
				var pageId = cfg.postId || cfg.linkedPageId || 0;
				if (!pageId || !state.campaignId) {
					showPanelNotice(t('setupLinkThisPageFailed'));
					return;
				}
				setBtnBusy(btn, true);
				linkExistingPage(pageId).finally(function () {
					setBtnBusy(btn, false);
				});
			});
		});
	}

	function bindCompletePhasePolling() {
		if (root.getAttribute('data-wi-complete-poll')) {
			return;
		}
		root.setAttribute('data-wi-complete-poll', '1');
		var pollTimer = null;
		var pollAttach = function () {
			var inAttachPhase = cfg.setupPhase === 'complete' || cfg.setupPhase === 'publish';
			if (inAttachPhase && (cfg.postId > 0 || state.campaignId > 0) && !wiFlag(cfg.pageAttached)) {
				refreshSetupPhase().then(function (ok) {
					if (ok && wiFlag(cfg.pageAttached) && pollTimer) {
						window.clearInterval(pollTimer);
						pollTimer = null;
					}
				});
			}
		};
		window.addEventListener('focus', pollAttach);
		window.addEventListener('wi-sc-page-linked', pollAttach);
		window.addEventListener('storage', function (e) {
			if (e && e.key === 'wi-sc-page-linked') {
				pollAttach();
			}
		});
		pollTimer = window.setInterval(pollAttach, 4000);
	}

	function renderSetupPhaseBody(phase) {
		phase = phase || cfg.setupPhase || 'page';
		if (phase === 'webinar') {
			var empty = !campaignChoicesList().length;
			// #AK: empty list before the lazy fetch answered is "not known yet", not "none exist".
			if (empty && !wizardWebinarFetchDone) {
				return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--webinar">' +
					setupProgressHtml('webinar') +
					'<strong>' + escHtml(t('setupWebinarTitle')) + '</strong>' +
					'<p>' + escHtml(t('setupWebinarBody')) + '</p>' +
					// Structural guard: with a stale/older PHP side the key would be missing — then show
					// no line at all rather than leaking the raw key name into the host's screen.
					((cfg.i18n && cfg.i18n.setupWebinarLoading)
						? '<p class="wi-builder-panel__setup-webinar-loading">' + escHtml(cfg.i18n.setupWebinarLoading) + '</p>'
						: '') +
				'</div>';
			}
			return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--webinar">' +
				setupProgressHtml('webinar') +
				'<strong>' + escHtml(t('setupWebinarTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupWebinarBody')) + '</p>' +
				(empty
					? ('<p>' + escHtml(t('setupWebinarEmpty')) + '</p>' +
						(cfg.createWebinarUrl ? '<a class="wi-builder-panel__setup-link" href="' + escHtml(cfg.createWebinarUrl) + '">' + escHtml(t('setupWebinarCreateBtn')) + '</a>' : ''))
					: ('<label class="wi-builder-panel__setup-webinar-label">' + escHtml(t('selectWebinar')) +
						campaignSearchHtml('wi-builder-panel__setup-webinar-search', state.campaignId, true) +
						'</label>' +
						'<button type="button" class="wi-builder-panel__setup-webinar-continue">' + escHtml(t('setupWebinarPickBtn')) + '</button>')) +
			'</div>';
		}
		if (phase === 'page') {
			return '<div class="wi-builder-panel__setup-step">' +
				setupProgressHtml('page') +
				'<strong>' + escHtml(t('setupPageTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupPageBody')) + '</p>' +
				setupNavHtml('page', 'wi-builder-panel__setup-refresh', t('setupSavedDraft'), !!cfg.standaloneWizard) +
			'</div>';
		}
		if (phase === 'builder') {
			if (wiFlag(cfg.needsEditorChoice)) {
				return setupEditorChoiceHtml();
			}
			if (isGutenbergBuildPath() && cfg.postId > 0) {
				return '<div class="wi-builder-panel__setup-step">' +
					setupProgressHtml('builder') +
					'<strong>' + escHtml(t('setupStep1TitleBlock')) + '</strong>' +
					'<p>' + escHtml(t('setupStep1BodyBlock')) + '</p>' +
				'</div>' +
				'<div class="wi-builder-panel__setup-shortcodes">' + shortcodesBodyHtml() + '</div>' +
				'<div class="wi-builder-panel__setup-step">' +
					setupNavHtml('builder', 'wi-builder-panel__setup-build-done', t('setupBuildDoneBtn'), true) +
				'</div>';
			}
			return '<div class="wi-builder-panel__setup-step">' +
				setupProgressHtml('builder') +
				'<strong>' + escHtml(t('setupStep1Title')) + '</strong>' +
				'<p>' + escHtml(t('setupStep1Body')) + '</p>' +
			'</div>' +
			'<div class="wi-builder-panel__setup-step">' +
				'<p>' + escHtml(t('setupStep2Body')) + '</p>' +
				setupNavHtml('builder', 'wi-builder-panel__setup-continue', t('setupContinue'), true) +
			'</div>';
		}
		if (phase === 'build') {
			var buildBody = isGutenbergBuildPath() ? t('setupStep1BodyBlock') : tSurface('setupBuildBody', 'setupBuildBodyTy');
			var buildTitle = isGutenbergBuildPath() ? t('setupStep1TitleBlock') : tSurface('setupBuildTitle', 'setupBuildTitleTy');
			return '<div class="wi-builder-panel__setup-step">' +
				setupProgressHtml('build') +
				'<strong>' + escHtml(buildTitle) + '</strong>' +
				'<p>' + escHtml(buildBody) + '</p>' +
			'</div>' +
			'<div class="wi-builder-panel__setup-shortcodes">' + shortcodesBodyHtml() + '</div>' +
			'<div class="wi-builder-panel__setup-step">' +
				setupNavHtml('build', 'wi-builder-panel__setup-build-done', t('setupBuildDoneBtn'), true) +
			'</div>';
		}
		if (phase === 'landing') {
			if (!isGutenbergBuildPath()) {
				return setupPbChromeNudgeStepHtml();
			}
			return setupLandingTemplateStepHtml();
		}
		if (phase === 'publish') {
			return setupPublishPageBlockHtml();
		}
		if (phase === 'complete') {
			return setupCompletePhaseShellHtml();
		}
		return '<div class="wi-builder-panel__setup-step">' +
			setupProgressHtml('page') +
			'<strong>' + escHtml(t('setupPageTitle')) + '</strong>' +
			'<p>' + escHtml(t('setupPageBody')) + '</p>' +
		'</div>';
	}

	function completeBuild() {
		if (!editorContentHasWiSurfaceShortcodes()) {
			showPanelNotice(t('setupBuildNeedShortcodes'));
			return Promise.resolve(false);
		}
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_build_done');
		body.append('nonce', cfg.nonce);
		body.append('campaign_id', String(state.campaignId));
		body.append('post_id', String(cfg.postId || cfg.linkedPageId || 0));
		var runAjax = function () {
			return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (json) {
					if (!json || !json.success || !json.data) {
						showPanelNotice(ajaxErrorMessage(json));
						return false;
					}
					return applySetupRefreshData(json.data);
				})
				.catch(function () { return false; });
		};
		// Persist shortcodes before PHP content gate.
		return saveEditorPost().then(function (ok) {
			if (!ok) {
				showPanelNotice(t('setupLandingSaveFailed'));
				return false;
			}
			return runAjax();
		});
	}

	function renderSetup() {
		var phase = cfg.setupPhase || 'page';
		if (cfg.needsWebinarPick && !state.campaignId) {
			phase = 'webinar';
			cfg.setupPhase = 'webinar';
		}
		syncWizardRootClasses();
		root.innerHTML = setupShellHtml(renderSetupPhaseBody(phase), phase);
		bindSetupPanelChrome();

		// #AK: step 1 has nothing to choose from until the lazy list arrives. Fetch once, repaint once.
		if (phase === 'webinar' && !campaignChoicesList().length && !wizardWebinarFetchStarted) {
			wizardWebinarFetchStarted = true;
			ensureCampaignChoicesLoaded().then(function () {
				wizardWebinarFetchDone = true;
				if ((cfg.setupPhase || '') === 'webinar') {
					renderSetup();
				}
			});
		}

		var webinarBtn = root.querySelector('.wi-builder-panel__setup-webinar-continue');
		if (webinarBtn) {
			initCampaignSearchSelects(root);
			webinarBtn.addEventListener('click', function () {
				var search = root.querySelector('.wi-builder-panel__setup-webinar-search');
				var cid = getCampaignSearchValue(search);
				if (cid < 1) {
					return;
				}
				setBtnBusy(webinarBtn, true);
				completeWebinarPick(cid).then(function (ok) {
					if (!ok) {
						setBtnBusy(webinarBtn, false);
					}
				});
			});
		}

		var pickBtn = root.querySelector('.wi-builder-panel__setup-continue');
		if (pickBtn && phase === 'builder') {
			pickBtn.addEventListener('click', function () {
				setBtnBusy(pickBtn, true);
				completeSetup().then(function (ok) {
					if (!ok) {
						setBtnBusy(pickBtn, false);
					}
				});
			});
		}
		var publishNowBtn = root.querySelector('.wi-builder-panel__setup-publish-now');
		if (publishNowBtn) {
			publishNowBtn.addEventListener('click', function () {
				setBtnBusy(publishNowBtn, true);
				publishPage().then(function (ok) {
					if (!ok) {
						setBtnBusy(publishNowBtn, false);
					}
				});
			});
		}
		var refreshBtn = root.querySelector('.wi-builder-panel__setup-refresh');
		if (refreshBtn) {
			refreshBtn.addEventListener('click', function () {
				if (phase === 'page' && !(cfg.postId > 0)) {
					window.location.reload();
					return;
				}
				setBtnBusy(refreshBtn, true);
				refreshSetupPhase().then(function () {
					setBtnBusy(refreshBtn, false);
				});
			});
		}
		bindSetupBackButtons(root);

		if (phase === 'build') {
			mountSetupShortcodes();
		}
		if (phase === 'builder' && isGutenbergBuildPath() && cfg.postId > 0) {
			mountSetupShortcodes();
		}
		if (phase === 'landing') {
			if (!isGutenbergBuildPath()) {
				mountSetupShortcodes();
				var pbContinue = root.querySelector('.wi-builder-panel__setup-pb-chrome-continue');
				if (pbContinue) {
					pbContinue.addEventListener('click', function () {
						setBtnBusy(pbContinue, true);
						skipLandingTemplate().then(function () {
							setBtnBusy(pbContinue, false);
						});
					});
				}
				var pbSkip = root.querySelector('.wi-builder-panel__setup-pb-chrome-skip');
				if (pbSkip) {
					pbSkip.addEventListener('click', function () {
						setBtnBusy(pbSkip, true);
						skipLandingTemplate().then(function () {
							setBtnBusy(pbSkip, false);
						});
					});
				}
				return;
			}
			var landingApply = root.querySelector('.wi-builder-panel__setup-landing-apply');
			if (landingApply) {
				landingApply.addEventListener('click', function () {
					if (wiFlag(cfg.hasWiLandingTemplate)) {
						return;
					}
					setBtnBusy(landingApply, true);
					applyLandingTemplate().then(function () {
						setBtnBusy(landingApply, false);
					});
				});
			}
			var landingSkip = root.querySelector('.wi-builder-panel__setup-landing-skip');
			if (landingSkip) {
				landingSkip.addEventListener('click', function () {
					if (!wiFlag(cfg.hasWiLandingTemplate)) {
						return;
					}
					setBtnBusy(landingSkip, true);
					clearLandingTemplate().then(function () {
						setBtnBusy(landingSkip, false);
					});
				});
			}
			root.querySelectorAll('[data-wi-landing-choice]').forEach(function (card) {
				card.addEventListener('click', function () {
					var choice = card.getAttribute('data-wi-landing-choice');
					if (choice === 'focus' && !wiFlag(cfg.hasWiLandingTemplate)) {
						setBtnBusy(card, true);
						applyLandingTemplate().then(function () {
							setBtnBusy(card, false);
						});
					} else if (choice === 'busy' && wiFlag(cfg.hasWiLandingTemplate)) {
						setBtnBusy(card, true);
						clearLandingTemplate().then(function () {
							setBtnBusy(card, false);
						});
					}
				});
			});
			var landingContinue = root.querySelector('.wi-builder-panel__setup-landing-continue');
			if (landingContinue) {
				landingContinue.addEventListener('click', function () {
					setBtnBusy(landingContinue, true);
					skipLandingTemplate().then(function () {
						setBtnBusy(landingContinue, false);
					});
				});
			}
			bindViewPageButtons(root);
		}
		if (phase === 'complete' || phase === 'publish') {
			bindSetupCompleteActions();
			bindCompletePhasePolling();
		}
		bindGutenbergWizardSync();
	}

	function mountSetupShortcodes() {
		refreshPackagesFromCfg();
		state.packages = currentPackages().map(function (p) {
			return {
				id: p.id,
				label: p.label,
				hint: p.hint,
				shortcodes: String(p.shortcodes || '').replace(/\{id\}/g, String(state.campaignId))
			};
		});
		bindShortcodesPanelEvents(root);
		if (state.packages.length) {
			loadPackage(state.packages[0]);
		} else {
			fetchCatalog().then(function () {
				if (state.packages.length) {
					loadPackage(state.packages[0]);
				}
			});
		}
	}

	function shortcodesBodyHtml() {
		var bothLocked = state.campaignLocked && !!cfg.lockedSurface;
		var regDisabled = surfaceLocked('reg') || bothLocked ? ' disabled' : '';
		var tyDisabled = surfaceLocked('ty') || bothLocked ? ' disabled' : '';
		var campaignRow = state.campaignLocked
			? campaignLockedChipHtml()
			: campaignSearchHtml('wi-builder-panel__campaign-search', state.campaignId, false);
		return rescueCardHtml() +
		(state.mixedSurface ? mixedChooseHtml() : '') +
		'<div class="wi-builder-panel__row wi-builder-panel__surfaces">' +
			'<label><input type="radio" name="wi_bp_surface" value="reg"' + (state.surface === 'reg' ? ' checked' : '') + regDisabled + '><span>' + escHtml(t('surfaceReg')) + surfaceInfoIcon('reg') + '</span></label>' +
			'<label><input type="radio" name="wi_bp_surface" value="ty"' + (state.surface === 'ty' ? ' checked' : '') + tyDisabled + '><span>' + escHtml(t('surfaceTy')) + surfaceInfoIcon('ty') + '</span></label>' +
		'</div>' +
		'<div class="wi-builder-panel__row">' +
			'<label>' + escHtml(t('selectWebinar')) + '</label>' +
			campaignRow +
		'</div>' +
		'<div class="wi-builder-panel__packages"></div>' +
		'<div class="wi-builder-panel__row">' +
			'<textarea class="wi-builder-panel__textarea wi-builder-panel__field wi-builder-panel__code" spellcheck="false"></textarea>' +
		'</div>' +
		'<div class="wi-builder-panel__actions">' +
			'<button type="button" class="wi-builder-panel__copy">' + escHtml(t('copySelection')) + '</button>' +
		'</div>' +
		'<div class="wi-builder-panel__preview-wrap">' +
			'<button type="button" class="wi-builder-panel__preview-btn">' + escHtml(t('preview')) + '</button>' +
		'</div>' +
		ambientLandingLinksHtml();
	}

	function ambientLandingLinksHtml() {
		if (cfg.panelMode !== 'shortcodes') {
			return '';
		}
		if (!wiFlag(cfg.landingTemplateOfferAllowed)) {
			return '';
		}
		if (!(parseInt(cfg.postId, 10) > 0) || !(state.campaignId > 0)) {
			return '';
		}
		var isLanding = wiFlag(cfg.hasWiLandingTemplate);
		var label = isLanding ? t('landingRestoreBtn') : t('landingMakeBtn');
		var choice = isLanding ? 'restore' : 'make';
		var linkClass = 'wi-builder-panel__landing-link' + (isLanding ? ' wi-builder-panel__landing-link--restore' : ' wi-builder-panel__landing-link--make');
		return '<div class="wi-builder-panel__landing-links">' +
			'<button type="button" class="' + linkClass + '" data-wi-landing-ambient="' + choice + '">' + escHtml(label) + '</button>' +
		'</div>';
	}

	function mixedChooseHtml() {
		return '<div class="wi-builder-panel__mixed-banner" role="alert">' +
			'<p class="wi-builder-panel__mixed-title">' + escHtml(t('mixedChooseTitle')) + '</p>' +
			'<p class="wi-builder-panel__mixed-body">' + escHtml(t('mixedChooseBody')) + '</p>' +
			'<div class="wi-builder-panel__mixed-actions">' +
				'<button type="button" class="wi-builder-panel__mixed-pick" data-surface="reg">' + escHtml(t('mixedChooseReg')) + '</button>' +
				'<button type="button" class="wi-builder-panel__mixed-pick" data-surface="ty">' + escHtml(t('mixedChooseTy')) + '</button>' +
			'</div>' +
		'</div>';
	}

	function bindShortcodesPanelEvents(scope) {
		var host = scope || root;
		renderCampaignOptions();
		renderPackageButtons();
		bindPreviewButton(host.querySelector('.wi-builder-panel__preview-btn'));

		var landingBtn = host.querySelector('.wi-builder-panel__landing-link');
		if (landingBtn) {
			landingBtn.addEventListener('click', function () {
				var choice = landingBtn.getAttribute('data-wi-landing-ambient') || '';
				landingBtn.disabled = true;
				var run = choice === 'restore' ? clearLandingTemplate() : applyLandingTemplate();
				run.then(function (ok) {
					landingBtn.disabled = false;
					if (ok) {
						showPanelNotice(t('setupLandingApplied'));
					}
				});
			});
		}

		var ta = host.querySelector('.wi-builder-panel__textarea');
		if (ta) {
			ta.value = normalizeShortcodeLines(state.shortcodes);
			state.shortcodes = ta.value;
			var activePkg = state.packages.find(function (p) { return p.id === state.activePkgId; });
			syncShortcodeTextareaSize(ta, activePkg);
			ta.addEventListener('input', function () {
				state.shortcodes = ta.value;
				state.activePkgId = '';
				syncShortcodeTextareaSize(ta, null);
				renderPackageButtons();
				markPreviewDirty();
				schedulePreviewFetch();
			});
		}

		host.querySelectorAll('input[name="wi_bp_surface"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				if (!radio.checked) {
					return;
				}
				if (state.campaignLocked && cfg.lockedSurface && radio.value !== cfg.lockedSurface) {
					radio.checked = false;
					var keep = host.querySelector('input[name="wi_bp_surface"][value="' + cfg.lockedSurface + '"]');
					if (keep) {
						keep.checked = true;
					}
					showPanelNotice(t('surfaceLockedInfo'));
					return;
				}
				state.surface = radio.value;
				state.activePkgId = '';
				state.shortcodes = '';
				fetchCatalog().then(function () {
					if (state.packages.length) {
						loadPackage(state.packages[0]);
					} else {
						refreshPackagesFromCfg();
						if (state.packages.length) {
							loadPackage(state.packages[0]);
						}
					}
					renderPackageButtons();
				});
			});
		});

		host.querySelectorAll('.wi-builder-panel__mixed-pick').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var pick = btn.getAttribute('data-surface') || '';
				if (pick !== 'reg' && pick !== 'ty') {
					return;
				}
				if (!window.confirm(t('mixedChooseConfirm'))) {
					return;
				}
				var body = new FormData();
				body.append('action', 'wi_panel_resolve_mixed_surface');
				body.append('nonce', cfg.nonce);
				body.append('post_id', String(cfg.postId || 0));
				body.append('surface', pick);
				setBtnBusy(btn, true);
				fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function (r) { return r.json(); })
					.then(function (json) {
						setBtnBusy(btn, false);
						if (!json || !json.success) {
							showPanelNotice(ajaxErrorMessage(json));
							return;
						}
						window.location.reload();
					})
					.catch(function () {
						setBtnBusy(btn, false);
						showPanelNotice(t('previewError'));
					});
			});
		});

		var campaignSel = host.querySelector('.wi-builder-panel__campaign-search');
		if (campaignSel && !state.campaignLocked) {
			initCampaignSearchSelects(host, onCampaignSearchChange);
		}

		var copyBtn = host.querySelector('.wi-builder-panel__copy');
		if (copyBtn) {
			copyBtn.addEventListener('click', function () {
				var text = normalizeShortcodeLines(state.shortcodes);
				state.shortcodes = text;
				if (ta) {
					ta.value = text;
				}
				copyText(text).then(function (ok) {
					if (!ok) {
						return;
					}
					var nextPkg = advancePackageAfterCopy();
					if (nextPkg) {
						loadPackage(nextPkg);
						copyBtn.textContent = t('copiedNext').replace('%s', nextPkg.label);
						showPanelNotice(t('copiedNext').replace('%s', nextPkg.label));
					} else {
						copyBtn.textContent = t('copied');
					}
					setTimeout(function () { copyBtn.textContent = t('copySelection'); }, 1800);
					if (cfg.postId && !state.primarySurface) {
						setSurfaceLock(state.surface);
					}
				});
			});
		}
	}

	function render() {
		syncWizardRootClasses();
		var panelTitle = wiFlag(rescueState().showRescue) ? t('rescueTitle') : t('title');
		root.innerHTML =
			'<div class="wi-builder-panel">' +
				'<div class="wi-builder-panel__head" role="button" tabindex="0" aria-expanded="true">' +
					'<strong>' + escHtml(panelTitle) + '</strong>' +
					'<button type="button" class="wi-builder-panel__toggle" aria-label="' + escHtml(t('collapse')) + '">−</button>' +
				'</div>' +
				'<div class="wi-builder-panel__body">' + shortcodesBodyHtml() + '</div>' +
			'</div>';

		bindShortcodesPanelEvents(root);

		var head = root.querySelector('.wi-builder-panel__head');
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		function togglePanel() {
			var collapsed = !root.classList.contains('is-collapsed');
			setPanelCollapsedChrome(collapsed);
			writeAmbientCollapsedPref(collapsed);
			if (!collapsed) {
				hydrateShortcodesPanelContent();
				ensureCampaignChoicesLoaded();
			}
		}
		if (head) {
			head.addEventListener('click', function (e) {
				if (e.target === toggle) {
					return;
				}
				togglePanel();
			});
		}
		if (toggle) {
			toggle.addEventListener('click', function (e) {
				e.stopPropagation();
				togglePanel();
			});
		}
	}

	function hydrateShortcodesPanelContent() {
		refreshPackagesFromCfg();
		state.packages = currentPackages().map(function (p) {
			return {
				id: p.id,
				label: p.label,
				hint: p.hint,
				shortcodes: String(p.shortcodes || '').replace(/\{id\}/g, String(state.campaignId))
			};
		});
		if (state.packages.length) {
			loadPackage(state.packages[0]);
			return;
		}
		if (state.campaignId > 0) {
			fetchCatalog().then(function () {
				if (state.packages.length) {
					loadPackage(state.packages[0]);
				}
			});
		}
	}

	function initShortcodesPanel() {
		syncWizardRootClasses();
		refreshPackagesFromCfg();
		state.packages = currentPackages().map(function (p) {
			return {
				id: p.id,
				label: p.label,
				hint: p.hint,
				shortcodes: String(p.shortcodes || '').replace(/\{id\}/g, String(state.campaignId))
			};
		});

		render();

		ensureRescueFloatingBanner();
		expandPanelForRescue();
		maybeShowGutenbergRescueNotice();

		// #A1097 / #A1140: collapsed ambient editors only paint the shell; hydrate on expand / when already open.
		if (ambientShouldStartCollapsed()) {
			return;
		}
		hydrateShortcodesPanelContent();
		// Campaign list stays lazy until search focus / expand (ensureCampaignChoicesLoaded).
	}

	if (cfg.panelMode === 'setup') {
		if (cfg.needsWebinarPick && !state.campaignId) {
			cfg.setupPhase = 'webinar';
		}
		clearInvalidEditorTemplate();
		bindSetupWizardDelegation();
		bindElementorWizardSync();
		bindBuilderLeaveTrack();
		bindGutenbergWizardSync();
		renderSetup();
		prefillSuggestedPageTitle();
	} else {
		clearInvalidEditorTemplate();
		prefillSuggestedPageTitle();
		initShortcodesPanel();
	}
	applyPanelStartCollapsed();
	applyAmbientCollapsedPref();
	root.classList.toggle('is-wi-editor-surface', wiFlag(cfg.isWiEditorSurface));
	maybeShowGutenbergRescueNotice();

	function prefillSuggestedPageTitle() {
		var title = cfg.suggestedPageTitle || '';
		if (!title) {
			return;
		}
		var tries = 0;
		function attempt() {
			tries += 1;
			var filled = false;
			if (typeof wp !== 'undefined' && wp.data && wp.data.select && wp.data.dispatch) {
				try {
					var sel = wp.data.select('core/editor');
					if (sel && sel.getEditedPostAttribute) {
						var current = sel.getEditedPostAttribute('title');
						if (!current) {
							wp.data.dispatch('core/editor').editPost({ title: title });
						}
						current = sel.getEditedPostAttribute('title');
						filled = !!current;
					}
				} catch (e) {
					filled = false;
				}
			}
			if (!filled) {
				var input = document.querySelector('.editor-post-title__input, .edit-post-visual-editor__post-title-input');
				if (input) {
					var val = input.value || input.textContent || '';
					if (!val) {
						if (input.isContentEditable) {
							input.textContent = title;
						} else {
							input.value = title;
						}
						input.dispatchEvent(new Event('input', { bubbles: true }));
					}
					val = input.value || input.textContent || '';
					filled = !!val;
				}
			}
			if (!filled) {
				var classic = document.getElementById('title');
				if (classic && !classic.value) {
					classic.value = title;
					filled = !!classic.value;
				}
			}
			if (!filled && tries < 60) {
				window.setTimeout(attempt, 300);
			}
		}
		attempt();
	}
})();
