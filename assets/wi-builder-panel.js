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

	function wiFlag(val) {
		return val === 1 || val === true || val === '1';
	}

	var state = {
		surface: cfg.primarySurface || 'reg',
		campaignId: parseInt(cfg.campaignId, 10) || 0,
		primarySurface: cfg.primarySurface || '',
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
		return state.primarySurface !== '' && state.primarySurface !== target;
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
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text).then(function () { return true; }).catch(function () { return false; });
		}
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
		return Promise.resolve(ok);
	}

	function markPreviewDirty() {
		state.previewDirty = true;
		if (state.overlayOpen) {
			refreshOpenSurfaces();
		}
	}

	function schedulePreviewFetch() {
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
				var contentW = Math.ceil(Math.max(measureEl.offsetWidth, measureEl.clientWidth));
				var contentH = Math.ceil(Math.max(measureEl.offsetHeight, measureEl.scrollHeight, doc.body.scrollHeight));
				var maxDialogW = window.innerWidth - 48;
				var maxDialogH = Math.min(window.innerHeight * 0.88, window.innerHeight - 48);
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
		el.innerHTML = '';
		var doc = documentHtml || previewErrorDocument();
		var frame = document.createElement('iframe');
		frame.className = 'wi-builder-panel__preview-frame';
		frame.setAttribute('title', t('preview'));
		frame.setAttribute('scrolling', 'no');
		frame.setAttribute('sandbox', 'allow-same-origin allow-scripts');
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
			refreshOpenSurfaces();
			return;
		}
		state.overlayOpen = true;
		var overlay = ensureOverlayShell();
		overlay.classList.add('is-visible');
		syncOverlayBodyClass();
		ensurePreviewLoaded().then(function () {
			var body = overlay.querySelector('.wi-builder-panel__overlay-body');
			fillPreviewContainer(body, state.previewLoading ? previewLoadingDocument() : state.previewDocument);
			refreshOpenSurfaces();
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
			clearPreviewHoverTimers();
			state.previewHoverTimer = setTimeout(function () {
				openPreviewOverlay(false);
			}, 260);
		});
		btn.addEventListener('mouseleave', function () {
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

	function loadPackage(pkg) {
		if (!pkg) {
			return;
		}
		state.activePkgId = pkg.id;
		state.shortcodes = pkg.shortcodes || '';
		var ta = root.querySelector('.wi-builder-panel__textarea');
		if (ta) {
			ta.value = state.shortcodes;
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

	function renderCampaignOptions() {
		var sel = root.querySelector('.wi-builder-panel__campaign');
		if (!sel) {
			return;
		}
		var html = '';
		(cfg.campaigns || []).forEach(function (c) {
			var selected = parseInt(c.id, 10) === state.campaignId ? ' selected' : '';
			var fullTitle = c.title_full || c.label || '';
			html += '<option value="' + escHtml(String(c.id)) + '"' + selected + ' title="' + escHtml(fullTitle) + '">' + escHtml(c.label) + '</option>';
		});
		sel.innerHTML = html;
	}


	function bindSetupPanelChrome() {
		var head = root.querySelector('.wi-builder-panel__head');
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		function togglePanel() {
			var collapsed = root.classList.toggle('is-collapsed');
			root.classList.toggle('is-open', !collapsed);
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

	function applyPanelStartCollapsed() {
		if (!wiFlag(cfg.panelStartCollapsed)) {
			return;
		}
		root.classList.add('is-collapsed');
		root.classList.remove('is-open');
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		var head = root.querySelector('.wi-builder-panel__head');
		if (toggle) {
			toggle.textContent = '+';
			toggle.setAttribute('aria-label', t('expand'));
		}
		if (head) {
			head.setAttribute('aria-expanded', 'false');
		}
		closePreviewOverlay();
	}

	function syncWizardRootClasses() {
		var phase = cfg.setupPhase || '';
		var active = cfg.panelMode === 'setup'
			|| wiFlag(cfg.needsBuild)
			|| wiFlag(cfg.needsPublish);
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
		}
		if (data.needsWebinarPick !== undefined) {
			cfg.needsWebinarPick = data.needsWebinarPick ? 1 : 0;
		}
		if (data.pageAttached !== undefined) {
			cfg.pageAttached = data.pageAttached ? 1 : 0;
		}
		if (Array.isArray(data.regPackages)) {
			cfg.regPackages = data.regPackages;
		}
		if (Array.isArray(data.tyPackages)) {
			cfg.tyPackages = data.tyPackages;
		}
		if (cfg.panelMode === 'setup') {
			renderSetup();
			return true;
		}
		initShortcodesPanel();
		return true;
	}

	function bindSetupWizardDelegation() {
		if (root.getAttribute('data-wi-wizard-delegate')) {
			return;
		}
		root.setAttribute('data-wi-wizard-delegate', '1');
		root.addEventListener('click', function (e) {
			var btn = e.target && e.target.closest ? e.target.closest('button') : null;
			if (!btn || btn.disabled || !root.contains(btn)) {
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-build-done')) {
				e.preventDefault();
				btn.disabled = true;
				completeBuild().then(function (ok) {
					if (!ok) {
						btn.disabled = false;
					}
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-continue') && cfg.setupPhase === 'builder') {
				e.preventDefault();
				btn.disabled = true;
				completeSetup().then(function (ok) {
					if (!ok) {
						btn.disabled = false;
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
				btn.disabled = true;
				refreshSetupPhase().then(function () {
					btn.disabled = false;
				});
				return;
			}
			if (btn.classList.contains('wi-builder-panel__setup-skip')) {
				e.preventDefault();
				btn.disabled = true;
				skipWizard().then(function (ok) {
					if (!ok) {
						btn.disabled = false;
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
			if (state.campaignId < 1) {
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

	function setupShellHtml(bodyHtml) {
		var skip = '';
		if (wiFlag(cfg.showSkipWizard)) {
			skip = '<p class="wi-builder-panel__setup-skip-wrap"><button type="button" class="wi-builder-panel__setup-skip">' + escHtml(t('setupSkipWizard')) + '</button></p>';
		}
		return '<div class="wi-builder-panel">' +
			'<div class="wi-builder-panel__head" role="button" tabindex="0" aria-expanded="true">' +
				'<strong>' + escHtml(t('title')) + '</strong>' +
				'<button type="button" class="wi-builder-panel__toggle" aria-label="' + escHtml(t('collapse')) + '">−</button>' +
			'</div>' +
			'<div class="wi-builder-panel__body">' + bodyHtml + skip + '</div>' +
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
					showPanelNotice(ajaxErrorMessage(json));
					return false;
				}
				cfg.setupPhase = json.data.setupPhase || 'publish';
				cfg.linkedPageId = json.data.linkedPageId || pageId;
				cfg.linkedEditUrl = json.data.linkedEditUrl || cfg.linkedEditUrl;
				renderSetup();
				return true;
			})
			.catch(function () { return false; });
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
		if (!showBack) {
			return '<button type="button" class="' + continueClass + '">' + escHtml(continueLabel) + '</button>';
		}
		return '<div class="wi-builder-panel__setup-nav">' +
			'<button type="button" class="wi-builder-panel__setup-back" data-back-from="' + escHtml(fromPhase) + '">' + escHtml(t('setupBackBtn')) + '</button>' +
			'<button type="button" class="' + continueClass + '">' + escHtml(continueLabel) + '</button>' +
		'</div>';
	}

	function bindSetupBackButtons(scope) {
		var host = scope || root;
		host.querySelectorAll('.wi-builder-panel__setup-back').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var from = btn.getAttribute('data-back-from') || '';
				btn.disabled = true;
				goSetupBack(from).then(function (ok) {
					if (!ok) {
						btn.disabled = false;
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
		var map = { webinar: 1, page: 2, builder: 3, build: 4, publish: 5, complete: 5 };
		var step = map[phase] || 1;
		var total = cfg.standaloneWizard ? 5 : 4;
		if (!cfg.standaloneWizard && phase === 'webinar') {
			step = 1;
		} else if (!cfg.standaloneWizard) {
			step = Math.max( 1, step - 1 );
		}
		return '<p class="wi-builder-panel__setup-progress">' + escHtml(t('setupProgress').replace('%1$s', String(step)).replace('%2$s', String(total))) + '</p>';
	}

	function pageBuilderCampaignOptions(selectedId) {
		var list = cfg.pageBuilderCampaigns && cfg.pageBuilderCampaigns.length
			? cfg.pageBuilderCampaigns
			: (cfg.campaigns || []);
		if (!list.length) {
			return '';
		}
		var html = '<option value="">' + escHtml(t('setupWebinarSelectPlaceholder')) + '</option>';
		html += list.map(function (c) {
			var sel = parseInt(c.id, 10) === selectedId ? ' selected' : '';
			return '<option value="' + escHtml(String(c.id)) + '"' + sel + '>' + escHtml(c.label || ('#' + c.id)) + '</option>';
		}).join('');
		return html;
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

	function setupCompleteActionsHtml() {
		var regSeen = regPageAlreadySeen();
		var regDoneClass = regSeen ? ' is-done' : '';
		var attached = wiFlag(cfg.pageAttached);
		var attachDoneClass = attached ? ' is-done' : '';
		var settingsLockedClass = attached ? '' : ' is-locked';
		var regBlock = cfg.viewPageUrl
			? ('<a class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--primary' + regDoneClass + '" href="' + escHtml(cfg.viewPageUrl) + '" target="_blank" rel="noopener noreferrer" data-wi-action="reg-page">' +
				'<span class="wi-builder-panel__setup-complete-step">1</span>' +
				'<span class="wi-builder-panel__setup-complete-text">' + escHtml(t('setupOpenRegPage')) + '</span>' +
				'<span class="wi-builder-panel__setup-complete-check" aria-hidden="true"></span>' +
			'</a>')
			: '';
		var attachBlock = '';
		if (cfg.viewPageUrl) {
			attachBlock = '<div class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--attach' + attachDoneClass + '">' +
				'<span class="wi-builder-panel__setup-complete-step">2</span>' +
				'<span class="wi-builder-panel__setup-complete-text">' +
					'<strong class="wi-builder-panel__setup-complete-label">' + escHtml(t('setupAttachRegPage')) + '</strong>' +
					'<span class="wi-builder-panel__setup-complete-hint">' + escHtml(t('setupAttachRegPageHint')) + '</span>' +
					( attached ? '' : ('<a class="wi-builder-panel__setup-complete-preview" href="' + escHtml(cfg.viewPageUrl) + '" target="_blank" rel="noopener noreferrer">' + escHtml(t('setupOpenRegPage')) + '</a>') ) +
				'</span>' +
				'<span class="wi-builder-panel__setup-complete-check" aria-hidden="true"></span>' +
			'</div>';
		}
		var dashBlock = '';
		if (cfg.dashboardUrl) {
			if (attached) {
				dashBlock = '<a class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--secondary" href="' + escHtml(cfg.dashboardUrl) + '" data-wi-action="settings">' +
					'<span class="wi-builder-panel__setup-complete-step">3</span>' +
					'<span class="wi-builder-panel__setup-complete-text">' + escHtml(t('setupOpenSettings')) + '</span>' +
				'</a>';
			} else {
				dashBlock = '<div class="wi-builder-panel__setup-complete-action wi-builder-panel__setup-complete-action--secondary is-locked' + settingsLockedClass + '">' +
					'<span class="wi-builder-panel__setup-complete-step">3</span>' +
					'<span class="wi-builder-panel__setup-complete-text">' + escHtml(t('setupOpenSettings')) + '</span>' +
				'</div>';
			}
		}
		return '<div class="wi-builder-panel__setup-complete-actions">' + regBlock + attachBlock + dashBlock + '</div>' +
			'<p class="wi-builder-panel__setup-wizard-closed' + (wiFlag(cfg.wizardComplete) ? ' is-done' : '') + '">' +
				escHtml(wiFlag(cfg.wizardComplete) ? t('setupWizardClosed') : t('setupWizardClosing')) +
			'</p>';
	}

	function bindSetupCompleteActions() {
		root.querySelectorAll('[data-wi-action="reg-page"]').forEach(function (link) {
			link.addEventListener('click', function () {
				try {
					window.sessionStorage.setItem(setupRegPageSeenKey(), '1');
				} catch (e) {}
				link.classList.add('is-done');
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
			if (cfg.setupPhase === 'complete' && (cfg.postId > 0 || state.campaignId > 0) && !wiFlag(cfg.pageAttached)) {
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
			var options = pageBuilderCampaignOptions(state.campaignId);
			var empty = !options;
			return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--webinar">' +
				setupProgressHtml('webinar') +
				'<strong>' + escHtml(t('setupWebinarTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupWebinarBody')) + '</p>' +
				(empty
					? ('<p>' + escHtml(t('setupWebinarEmpty')) + '</p>' +
						(cfg.createWebinarUrl ? '<a class="wi-builder-panel__setup-link" href="' + escHtml(cfg.createWebinarUrl) + '">' + escHtml(t('setupWebinarCreateBtn')) + '</a>' : ''))
					: ('<label class="wi-builder-panel__setup-webinar-label">' + escHtml(t('selectWebinar')) +
						'<select class="wi-builder-panel__setup-webinar-select">' + options + '</select></label>' +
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
			return '<div class="wi-builder-panel__setup-step">' +
				setupProgressHtml('build') +
				'<strong>' + escHtml(t('setupBuildTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupBuildBody')) + '</p>' +
			'</div>' +
			'<div class="wi-builder-panel__setup-shortcodes">' + shortcodesBodyHtml() + '</div>' +
			'<div class="wi-builder-panel__setup-step">' +
				setupNavHtml('build', 'wi-builder-panel__setup-build-done', t('setupBuildDoneBtn'), true) +
			'</div>';
		}
		if (phase === 'publish') {
			var viewLink = cfg.viewPageUrl
				? ('<a class="wi-builder-panel__setup-link" href="' + escHtml(cfg.viewPageUrl) + '" target="_blank" rel="noopener noreferrer">' + escHtml(t('setupViewPage')) + '</a>')
				: '';
			return '<div class="wi-builder-panel__setup-step">' +
				setupProgressHtml('publish') +
				'<strong>' + escHtml(t('setupPublishTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupPublishBody')) + '</p>' +
				viewLink +
				setupNavHtml('publish', 'wi-builder-panel__setup-refresh', t('setupRefresh'), true) +
			'</div>';
		}
		if (phase === 'complete') {
			return '<div class="wi-builder-panel__setup-step wi-builder-panel__setup-step--complete">' +
				setupProgressHtml('complete') +
				'<strong>' + escHtml(t('setupCompleteTitle')) + '</strong>' +
				'<p>' + escHtml(t('setupCompleteBody')) + '</p>' +
				setupCompleteActionsHtml() +
			'</div>';
		}
		return '<div class="wi-builder-panel__setup-step">' +
			setupProgressHtml('page') +
			'<strong>' + escHtml(t('setupPageTitle')) + '</strong>' +
			'<p>' + escHtml(t('setupPageBody')) + '</p>' +
		'</div>';
	}

	function completeBuild() {
		var body = new FormData();
		body.append('action', 'wi_panel_page_builder_build_done');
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

	function renderWizardBanners() {
		if (cfg.panelMode !== 'setup') {
			return;
		}
		var body = root.querySelector('.wi-builder-panel__body');
		if (!body) {
			return;
		}
		body.querySelectorAll('.wi-builder-panel__publish-banner, .wi-builder-panel__build-banner').forEach(function (el) {
			el.remove();
		});
		if (cfg.wizardComplete && !wiFlag(cfg.needsBuild) && cfg.setupPhase !== 'build' && !wiFlag(cfg.needsPublish) && cfg.setupPhase !== 'publish') {
			var done = document.createElement('div');
			done.className = 'wi-builder-panel__publish-banner is-complete';
			done.innerHTML = '<p><strong>' + escHtml(t('setupPublishTitle')) + '</strong></p>' +
				(cfg.dashboardUrl ? '<a class="wi-builder-panel__setup-link wi-builder-panel__dashboard-link" href="' + escHtml(cfg.dashboardUrl) + '">' + escHtml(t('setupDashboardBtn')) + '</a>' : '');
			body.insertBefore(done, body.firstChild);
			return;
		}
		if (wiFlag(cfg.needsBuild) || cfg.setupPhase === 'build') {
			var build = document.createElement('div');
			build.className = 'wi-builder-panel__build-banner';
			build.innerHTML = '<p><strong>' + escHtml(t('setupBuildTitle')) + '</strong></p>' +
				'<p>' + escHtml(t('setupBuildBody')) + '</p>' +
				setupNavHtml('build', 'wi-builder-panel__setup-build-done', t('setupBuildDoneBtn'), true);
			body.insertBefore(build, body.firstChild);
			var buildBtn = build.querySelector('.wi-builder-panel__setup-build-done');
			if (buildBtn) {
				buildBtn.addEventListener('click', function () {
					buildBtn.disabled = true;
					completeBuild().then(function (ok) {
						if (!ok) {
							buildBtn.disabled = false;
						}
					});
				});
			}
			bindSetupBackButtons(build);
			return;
		}
		if (!cfg.needsPublish && cfg.setupPhase !== 'publish') {
			return;
		}
		var banner = document.createElement('div');
		banner.className = 'wi-builder-panel__publish-banner';
		banner.innerHTML = '<p><strong>' + escHtml(t('setupPublishTitle')) + '</strong></p>' +
			'<p>' + escHtml(t('setupPublishBody')) + '</p>' +
			setupNavHtml('publish', 'wi-builder-panel__setup-refresh', t('setupRefresh'), true);
		body.insertBefore(banner, body.firstChild);
		var refreshBtn = banner.querySelector('.wi-builder-panel__setup-refresh');
		if (refreshBtn) {
			refreshBtn.addEventListener('click', function () {
				refreshBtn.disabled = true;
				refreshSetupPhase().then(function () {
					refreshBtn.disabled = false;
				});
			});
		}
		bindSetupBackButtons(banner);
	}

	function renderPublishBanner() {
		renderWizardBanners();
	}

	function renderSetup() {
		var phase = cfg.setupPhase || 'page';
		if (cfg.needsWebinarPick && !state.campaignId) {
			phase = 'webinar';
			cfg.setupPhase = 'webinar';
		}
		syncWizardRootClasses();
		root.innerHTML = setupShellHtml(renderSetupPhaseBody(phase));
		bindSetupPanelChrome();

		var webinarBtn = root.querySelector('.wi-builder-panel__setup-webinar-continue');
		if (webinarBtn) {
			webinarBtn.addEventListener('click', function () {
				var sel = root.querySelector('.wi-builder-panel__setup-webinar-select');
				var cid = sel ? (parseInt(sel.value, 10) || 0) : 0;
				if (cid < 1) {
					return;
				}
				webinarBtn.disabled = true;
				completeWebinarPick(cid).then(function (ok) {
					if (!ok) {
						webinarBtn.disabled = false;
					}
				});
			});
		}

		var pickBtn = root.querySelector('.wi-builder-panel__setup-continue');
		if (pickBtn && phase === 'builder') {
			pickBtn.addEventListener('click', function () {
				pickBtn.disabled = true;
				completeSetup().then(function (ok) {
					if (!ok) {
						pickBtn.disabled = false;
					}
				});
			});
		}
		var refreshBtn = root.querySelector('.wi-builder-panel__setup-refresh');
		if (refreshBtn && phase !== 'publish') {
			refreshBtn.addEventListener('click', function () {
				if (phase === 'page' && !(cfg.postId > 0)) {
					window.location.reload();
					return;
				}
				refreshBtn.disabled = true;
				refreshSetupPhase().then(function () {
					refreshBtn.disabled = false;
				});
			});
		}
		bindSetupBackButtons(root);

		if (phase === 'build') {
			mountSetupShortcodes();
		}
		if (phase === 'complete') {
			bindSetupCompleteActions();
			bindCompletePhasePolling();
		}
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
		return '<div class="wi-builder-panel__row wi-builder-panel__surfaces">' +
			'<label><input type="radio" name="wi_bp_surface" value="reg"' + (state.surface === 'reg' ? ' checked' : '') + (surfaceLocked('reg') ? ' disabled' : '') + '><span>' + escHtml(t('surfaceReg')) + surfaceInfoIcon('reg') + '</span></label>' +
			'<label><input type="radio" name="wi_bp_surface" value="ty"' + (state.surface === 'ty' ? ' checked' : '') + (surfaceLocked('ty') ? ' disabled' : '') + '><span>' + escHtml(t('surfaceTy')) + surfaceInfoIcon('ty') + '</span></label>' +
		'</div>' +
		'<div class="wi-builder-panel__row">' +
			'<label>' + escHtml(t('selectWebinar')) + '</label>' +
			'<select class="wi-builder-panel__campaign"></select>' +
		'</div>' +
		'<div class="wi-builder-panel__packages"></div>' +
		'<div class="wi-builder-panel__row">' +
			'<textarea class="wi-builder-panel__textarea" spellcheck="false"></textarea>' +
		'</div>' +
		'<div class="wi-builder-panel__actions">' +
			'<button type="button" class="wi-builder-panel__copy">' + escHtml(t('copySelection')) + '</button>' +
		'</div>' +
		'<div class="wi-builder-panel__preview-wrap">' +
			'<button type="button" class="wi-builder-panel__preview-btn">' + escHtml(t('preview')) + '</button>' +
		'</div>';
	}

	function bindShortcodesPanelEvents(scope) {
		var host = scope || root;
		renderCampaignOptions();
		renderPackageButtons();
		bindPreviewButton(host.querySelector('.wi-builder-panel__preview-btn'));

		var ta = host.querySelector('.wi-builder-panel__textarea');
		if (ta) {
			ta.value = state.shortcodes;
			ta.addEventListener('input', function () {
				state.shortcodes = ta.value;
				state.activePkgId = '';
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

		var campaignSel = host.querySelector('.wi-builder-panel__campaign');
		if (campaignSel) {
			campaignSel.addEventListener('change', function () {
				state.campaignId = parseInt(campaignSel.value, 10) || 0;
				state.activePkgId = '';
				fetchCatalog().then(function () {
					if (state.packages.length) {
						loadPackage(state.packages[0]);
					}
				});
			});
		}

		var copyBtn = host.querySelector('.wi-builder-panel__copy');
		if (copyBtn) {
			copyBtn.addEventListener('click', function () {
				var text = state.shortcodes;
				copyText(text).then(function (ok) {
					if (!ok) {
						return;
					}
					copyBtn.textContent = t('copied');
					setTimeout(function () { copyBtn.textContent = t('copySelection'); }, 1500);
					if (cfg.postId && !state.primarySurface) {
						setSurfaceLock(state.surface);
					}
				});
			});
		}
	}

	function render() {
		syncWizardRootClasses();
		root.innerHTML =
			'<div class="wi-builder-panel">' +
				'<div class="wi-builder-panel__head" role="button" tabindex="0" aria-expanded="true">' +
					'<strong>' + escHtml(t('title')) + '</strong>' +
					'<button type="button" class="wi-builder-panel__toggle" aria-label="' + escHtml(t('collapse')) + '">−</button>' +
				'</div>' +
				'<div class="wi-builder-panel__body">' + shortcodesBodyHtml() + '</div>' +
			'</div>';

		bindShortcodesPanelEvents(root);

		var head = root.querySelector('.wi-builder-panel__head');
		var toggle = root.querySelector('.wi-builder-panel__toggle');
		function togglePanel() {
			var collapsed = root.classList.toggle('is-collapsed');
			root.classList.toggle('is-open', !collapsed);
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

	if (cfg.panelMode === 'setup') {
		if (cfg.needsWebinarPick && !state.campaignId) {
			cfg.setupPhase = 'webinar';
		}
		bindSetupWizardDelegation();
		bindElementorWizardSync();
		renderSetup();
		prefillSuggestedPageTitle();
	} else {
		prefillSuggestedPageTitle();
		initShortcodesPanel();
	}
	applyPanelStartCollapsed();
	root.classList.toggle('is-wi-editor-surface', wiFlag(cfg.isWiEditorSurface));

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
