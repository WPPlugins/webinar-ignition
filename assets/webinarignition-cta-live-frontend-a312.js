/* HCR guard: ensure WEBINARIGNITION.webinar exists before class reads it at startup.
   Reads webinar_id + webinar_switch from .wi-hcr (data-webinar-id / data-webinar-switch). */
(function(){
  if(!window.WEBINARIGNITION)window.WEBINARIGNITION={};
  var _el=document.querySelector('.wi-hcr[data-webinar-id]')||document.querySelector('[data-webinar-id]');
  var _wid=_el?parseInt(_el.getAttribute('data-webinar-id'),10)||0:0;
  var _swRaw=_el?_el.getAttribute('data-webinar-switch'):null;
  var _sw=(_swRaw!=null&&String(_swRaw).trim()!=='')?String(_swRaw).trim():'live';
  if(!window.WEBINARIGNITION.webinar){
    window.WEBINARIGNITION.webinar={webinar_date:'manual',live_stats:'enabled',id:_wid,webinar_switch:_sw};
  } else {
    var b=window.WEBINARIGNITION.webinar;
    if(!b.webinar_switch||b.webinar_switch===''){b.webinar_switch=_sw;}
    if((!b.id||b.id===0)&&_wid){b.id=_wid;}
  }
})();
(function ($) {
    // webinar-cta-manager.js
    class WebinarCTAManager {
        constructor(options) {
            this.defaults = {
                webinar: {},
                nonce: '',
                lead_id: '',
                ip: '',
                isPreview: false,
                showNotifications: true,
                socketEnabled: true,
                pollingInterval: 4000,
                fallbackPollingInterval: 30000,
                startupFetchDelayMs: 12000,
                nodeRelayAvailable: true,
                advancedIframeInstallUrl: '',
                installAdvancedIframeText: 'Install Advanced Iframe',
                isPremium: false,
                firstCtaId: null
            };

            this.settings = $.extend({}, this.defaults, options);
            this.displayedCTAs = {};
            this.pollingInterval = null;
            this.socket = null;
            this.connectionState = 'disconnected';
            this.connectionTimeout = null;
            this.reconnectAttempts = 0;
            this.maxReconnectAttempts = 5;
            this.masterSwitchFallbackInterval = null;
            this.pendingCtaStates = {};
            this.pendingCtaGraceUntil = {};
            this.ctaClientId = 'wi-' + String(Date.now()) + '-' + Math.random().toString(36).slice(2, 9);
            this.recentLocalToggleAt = {};
            this.ctaControlsSignature = '';
            this.ctaToggleGraceMs = 4000;
            this.localToggleRevision = {};
            this.lastKnownToggleRevision = 0;

            this.pendingLiveQaToggle = false;
            this.reloadingCtas = {};
            this.lastIntentionalSidebarTab = '';
            this.lastNonQaSidebarTabHref = '';
            this.lastAdminActivation = { href: '', ts: 0 };
            this.lastPresencePollAt = 0;
            this.presencePollIntervalMs = 30000;
            this.lastKnownHash = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_global_hash) || '';
            this.startupFetchTimer = null;
            this.overlayLayoutRaf = null;
            /** @type {number|null} ms since epoch — last matching socket push from Node in this tab */
            this.lastInboundRelayAt = null;

            this.init();
        }

        init() {
            const allowCtaCore = this.shouldInitialize();
            const mountHostChrome =
                $('#cta-toggle-parent-container').length > 0 && $('#is-user-admin').val() === '1';

            if (!allowCtaCore && !mountHostChrome) {
                return;
            }

            if (allowCtaCore) {
                this.cleanSessionStorage();
            }
            this.setupEventHandlers();
            if (mountHostChrome || allowCtaCore) {
                this.initializeCTAControls();
                this.applyLiveQaDefaultVisibility();
                this.mountLiveQaAdminToggle();
                if (mountHostChrome) {
                    const selfHost = this;
                    setTimeout(function () {
                        selfHost.mountLiveQaAdminToggle();
                    }, 120);
                    setTimeout(function () {
                        selfHost.mountLiveQaAdminToggle();
                    }, 500);
                    setTimeout(() => {
                        const $bar = $('#cta-controls-bar');
                        if ($bar.length && $bar.hasClass('bar-closed')) {
                            this.openControlBar($bar, $('#sidebarToggleIconU'));
                        }
                    }, 80);
                }
            }

            if (!allowCtaCore) {
                return;
            }

            // WordPress checks Node health server-side and caches it. Browsers use that decision;
            // they do not ask WordPress every few seconds whether Node is up.
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            const thirdPartyOn = (tp === 1 || tp === '1' || tp === true);
            const nodeAvailable = this.isNodeRelayAvailableFromWordPress();

            // If no MainHash exists yet, avoid a thundering herd against admin-ajax when Node is healthy.
            try {
                const mainHash = this.getMainHash && this.getMainHash();
                if (!mainHash) {
                    if (mountHostChrome || this.isAdminLiveRoom()) {
                        this.fetchLatestCTAs({ force: true, reason: 'startup-admin-controls' });
                    } else if (thirdPartyOn && nodeAvailable) {
                        this.scheduleLatestCtasFetch(this.settings.startupFetchDelayMs, 'startup-node-deferred');
                    } else {
                        this.fetchLatestCTAs({ force: true, reason: 'startup-polling' });
                    }
                }
            } catch (e) { }

            if (!thirdPartyOn || !nodeAvailable) {
                this.fallbackToPolling();
            } else {
                this.startSocketConnection();
                this.startPresenceCounter();
            }
        }

        shouldInitialize() {
            const { webinar } = this.settings;
            return (
                webinar.hasOwnProperty('webinar_date') &&
                webinar.webinar_date !== 'AUTO' &&
                webinar.live_stats !== 'disabled'
            );
        }

        cleanSessionStorage() {
            for (let i = 0; i < sessionStorage.length; i++) {
                const key = sessionStorage.key(i);
                if (key.startsWith('hash')) {
                    sessionStorage.removeItem(key);
                    i--;
                }
            }
        }

        setupEventHandlers() {
            // Remove any existing handlers to prevent duplicates
            this.removeEventHandlers();

            this.setupToggleBarHandler();
            this.setupSettingsIconHandler();
            this.setupToggleButtonHandler();
            this.setupReloadIframeHandler();
            this.setupAdvancedIframeRefreshHandler();
            this.bindPremiumBadgeHandler();
            $(document).on('shown.bs.tab', '#webinarTabs a[data-toggle="tab"]', (event) => {
                this.enforceSingleSidebarTabPane($(event.target));
                this.rememberActiveSidebarTab($(event.target));
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            });
        }

        removeEventHandlers() {
            $('body').off('click.wiCtaHost', '.cta-status-bar');
            $('body').off('click.wiCtaHost', '.settings-icon-air');
            $(document).off('click.wiCtaHost', '.toggle-btn');
            $(document).off('click.wiCtaHost', '.hide-show-cta-btn');
            $(document).off('click.wiCtaHost', '.cta-reload-btn');
            $(document).off('click.wiCtaHost', '.wi-advanced-iframe-refresh-btn');
            $(document).off('click.wiCtaHost', '[id^="premium-badge-"]');
            $(document).off('click', '#wi-live-qa-toggle-btn');
            $(document).off('change', '#wi-live-master-switch-select');
            $(document).off('shown.bs.tab', '#webinarTabs a[data-toggle="tab"]');
        }

        setupAdvancedIframeRefreshHandler() {
            $(document).on('click', '.wi-advanced-iframe-refresh-btn', (e) => {
                e.preventDefault();
                window.location.reload();
            });

            $(document).on('click', '#wi-live-qa-toggle-btn', (e) => {
                e.preventDefault();
                this.toggleLiveQaSidebarVisibility();
            });

            $(document).on('change', '#wi-live-master-switch-select', (e) => {
                this.persistMasterSwitchStatus($(e.currentTarget).val());
            });
        }

        setupToggleBarHandler() {
            $('body').on('click.wiCtaHost', '.cta-status-bar', (event) => {
                event.preventDefault();
                const upperBar = $('#cta-controls-bar');
                const icon = $('#sidebarToggleIconU');
                if (!upperBar.length || upperBar.data('wiBarAnimating') === true) {
                    return;
                }

                if (upperBar.hasClass('bar-closed')) {
                    this.openControlBar(upperBar, icon);
                } else {
                    this.closeControlBar(upperBar, icon);
                }
            });
        }

        openControlBar(upperBar, icon) {
            const $bar = upperBar;
            const el = $bar.get(0);
            if (!el) {
                return;
            }
            $bar.stop(true, true).data('wiBarAnimating', true).removeClass('bar-closed').attr('aria-hidden', 'false');
            $bar.css({ height: '', minHeight: '' });
            const targetPx = Math.max(el.scrollHeight, $bar.outerHeight() || 0);
            $bar.css({ height: 0, opacity: 0 });
            $bar.animate(
                { height: targetPx + 'px', opacity: 1 },
                180,
                function () {
                    // Drop inline height so CSS controls natural height (scrollHeight can over-reserve space).
                    $bar.css({ height: '', minHeight: '' }).data('wiBarAnimating', false);
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                }
            );

            icon.html(
                '<path d="M484.136 328.473 264.988 109.329c-5.064-5.064-11.816-7.844-19.172-7.844-7.208 0-13.964 2.78-19.02 7.844L7.852 328.265C2.788 333.333 0 340.089 0 347.297s2.784 13.968 7.852 19.032l16.124 16.124c5.064 5.064 11.824 7.86 19.032 7.86s13.964-2.796 19.032-7.86l183.852-183.852 184.056 184.064c5.064 5.06 11.82 7.852 19.032 7.852 7.208 0 13.96-2.792 19.028-7.852l16.128-16.132c10.488-10.492 10.488-27.568 0-38.06z" fill="#000000" opacity="1" data-original="#000000" class=""></path>'
            );
        }

        closeControlBar(upperBar, icon) {
            const $bar = upperBar;
            $bar.stop(true, true).data('wiBarAnimating', true);
            const startHeight = $bar.outerHeight() || $bar.get(0)?.scrollHeight || 0;
            $bar.css({ height: startHeight + 'px', opacity: 1 });
            $bar.animate(
                { height: '0px', opacity: 0 },
                180,
                function () {
                    $bar.addClass('bar-closed').attr('aria-hidden', 'true');
                    $bar.css({ height: '', minHeight: '' }).data('wiBarAnimating', false);
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                }
            );

            icon.html(
                '<path d="M225.923 354.706c-8.098 0-16.195-3.092-22.369-9.263L9.27 151.157c-12.359-12.359-12.359-32.397 0-44.751 12.354-12.354 32.388-12.354 44.748 0l171.905 171.915 171.906-171.909c12.359-12.354 32.391-12.354 44.744 0 12.365 12.354 12.365 32.392 0 44.751L248.292 345.449c-6.177 6.172-14.274 9.257-22.369 9.257z" fill="#000000" opacity="1" data-original="#000000" class=""></path>'
            );
        }

        scheduleOverlayLayoutRefresh() {
            if (this.overlayLayoutRaf && window.cancelAnimationFrame) {
                window.cancelAnimationFrame(this.overlayLayoutRaf);
            }
            if (!window.requestAnimationFrame) {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
                return;
            }
            this.overlayLayoutRaf = window.requestAnimationFrame(() => {
                this.overlayLayoutRaf = window.requestAnimationFrame(() => {
                    this.overlayLayoutRaf = null;
                    if (typeof window.setWebinarPageDimensions === 'function') {
                        window.setWebinarPageDimensions();
                    }
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                });
            });
        }

        applyIframeVersion(containerSelector, version) {
            try {
                if (!version) return;
                var $container = $(containerSelector);
                if (!$container || !$container.length) return;
                $container.find('iframe').each(function () {
                    var $iframe = $(this);
                    var src = $iframe.attr('src') || '';
                    if (!src) return;
                    var newSrc = src.replace(/[?&]wi_ver=[^&]*/, '');
                    var hasQuery = newSrc.indexOf('?') !== -1;
                    newSrc += (hasQuery ? '&' : '?') + 'wi_ver=' + encodeURIComponent(version);
                    if (newSrc !== src) {
                        $iframe.attr('src', newSrc);
                    }
                });
            } catch (err) { }
        }
        setupSettingsIconHandler() {
            $('.settings-icon-air').attr('title', 'Participant, CTAs, Questions');
            $('body').on('click.wiCtaHost', '.settings-icon-air', (e) => {
                e.preventDefault();
                // Drift-resistant: use current room URL (window.location), never DB-stored permalink.
                // Gear icon is rendered IN the live room — the current pathname IS the right base.
                const consoleUrl = window.location.origin + window.location.pathname + '?console#/dashboard';
                window.open(consoleUrl, '_blank');
            });
        }


        bindPremiumBadgeHandler() {
            $(document).on('click.wiCtaHost', '[id^="premium-badge-"]', function () {
                if (typeof WebinarCTAManager !== 'undefined' && WebinarCTAManager.showPremiumUpgradeMessage) {
                    WebinarCTAManager.showPremiumUpgradeMessage();
                } else {
                    alert(window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features.');
                }
            });
        }


        isLocalToggleFresh(ctaId) {
            const key = String(ctaId);
            if (this.pendingCtaStates[key]) {
                return true;
            }
            if (this.pendingCtaGraceUntil[key] && Date.now() < this.pendingCtaGraceUntil[key]) {
                return true;
            }
            if (this.recentLocalToggleAt[key] && (Date.now() - this.recentLocalToggleAt[key]) < this.ctaToggleGraceMs) {
                return true;
            }
            return false;
        }

        isAnyLocalToggleFresh() {
            const keys = new Set([
                ...Object.keys(this.pendingCtaStates || {}),
                ...Object.keys(this.pendingCtaGraceUntil || {}),
                ...Object.keys(this.recentLocalToggleAt || {}),
            ]);
            for (const key of keys) {
                if (this.isLocalToggleFresh(key)) {
                    return true;
                }
            }
            return false;
        }

        shouldIgnorePollToggleForCta(ctaId, pollRevision, pollState) {
            const key = String(ctaId);
            if (!this.isLocalToggleFresh(key)) {
                return false;
            }
            const localRev = this.localToggleRevision[key] || this.lastKnownToggleRevision || 0;
            if (pollRevision && localRev && pollRevision < localRev) {
                return true;
            }
            const localState = window.liveCtas && window.liveCtas[key] ? window.liveCtas[key].air_toggle : null;
            if (localState && pollState && localState !== pollState) {
                return true;
            }
            return true;
        }

        mergePollLiveCtasForFreshToggles(liveCtas) {
            if (!liveCtas || typeof liveCtas !== 'object') {
                return liveCtas;
            }
            const merged = Object.assign({}, liveCtas);
            for (const ctaId in merged) {
                if (!Object.prototype.hasOwnProperty.call(merged, ctaId)) {
                    continue;
                }
                if (!this.isLocalToggleFresh(ctaId)) {
                    continue;
                }
                if (window.liveCtas && window.liveCtas[ctaId] && window.liveCtas[ctaId].air_toggle) {
                    merged[ctaId] = Object.assign({}, merged[ctaId], {
                        air_toggle: window.liveCtas[ctaId].air_toggle,
                    });
                }
            }
            return merged;
        }

        getCtaControlsSignature(liveCtas) {
            const ids = Object.keys(liveCtas || {}).sort();
            return ids.map((id) => {
                const c = liveCtas[id] || {};
                return id + ':' + (c.cta_position || '') + ':' + (c.tab_text || '');
            }).join('|');
        }

        shouldFullRebuildCtaControls(liveCtas, options) {
            options = options || {};
            if (options.source === 'poll' && this.isAnyLocalToggleFresh()) {
                return false;
            }
            const sig = this.getCtaControlsSignature(liveCtas);
            if (sig === this.ctaControlsSignature) {
                return false;
            }
            this.ctaControlsSignature = sig;
            return true;
        }

        syncCtaBarFromRemote(liveCtas, options) {
            options = options || {};
            if (liveCtas && typeof liveCtas === 'object') {
                window.liveCtas = window.liveCtas || {};
                Object.assign(window.liveCtas, liveCtas);
            }
            if (this.shouldFullRebuildCtaControls(liveCtas, options)) {
                this.updateCTAControls(liveCtas);
                return;
            }
            for (const ctaId in liveCtas) {
                if (!Object.prototype.hasOwnProperty.call(liveCtas, ctaId)) {
                    continue;
                }
                const key = String(ctaId);
                if (this.pendingCtaStates[key]) {
                    continue;
                }
                if (options.source === 'poll' && this.shouldIgnorePollToggleForCta(key, options.toggle_revision, liveCtas[ctaId].air_toggle)) {
                    continue;
                }
                if (this.pendingCtaGraceUntil[key] && Date.now() < this.pendingCtaGraceUntil[key]) {
                    continue;
                }
                this.applyCtaBarState(ctaId, liveCtas[ctaId].air_toggle, { syncOverlay: false, source: options.source || 'remote' });
            }
        }

        applyCtaBarState(ctaId, newState, options) {
            options = options || {};
            const state = newState === 'on' ? 'on' : 'off';
            const toggleBtn = $(`.cta-toggle[data-cta-id="${ctaId}"] .toggle-btn`);
            const ctaToggle = toggleBtn.closest('.cta-toggle');
            const hideShowBtn = ctaToggle.find('.hide-show-cta-btn');
            const isActive = state === 'on';
            if (toggleBtn.length) {
                toggleBtn.toggleClass('active', isActive);
                toggleBtn.attr('data-status', state);
                toggleBtn.css('background', isActive ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)');
            }
            if (hideShowBtn.length) {
                this.updateHideShowButtonIcon(hideShowBtn, isActive);
            }
            if (window.liveCtas && window.liveCtas[ctaId]) {
                window.liveCtas[ctaId].air_toggle = state;
            }
            if (options.syncOverlay === false) {
                return;
            }
            if (state === 'on') {
                if ($(`#overlayCta${ctaId}`).length) {
                    this.showOverlayCTA(ctaId);
                } else if ($(`#tab-cta-sidebar-tab${ctaId}`).length) {
                    this.showOuterCTA(ctaId);
                }
            } else {
                if ($(`#overlayCta${ctaId}`).length) {
                    this.hideOverlayCTA(ctaId);
                } else if ($(`#tab-cta-sidebar-tab${ctaId}`).length) {
                    this.hideOuterCTA(ctaId);
                }
            }
        }

        setupToggleButtonHandler() {
            $(document).on('click.wiCtaHost', '.toggle-btn', (e) => {
                e.preventDefault();
                const button = $(e.target).closest('.toggle-btn');
                if (button.is('#wi-live-qa-toggle-btn') || button.closest('[data-wi-qa-toggle-wrap="1"]').length) {
                    return;
                }
                const ctaId = button.closest('.cta-toggle').data('cta-id');
                if (ctaId === undefined || ctaId === null || ctaId === '') {
                    return;
                }
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }
                const currentStatus = button.attr('data-status') || (button.hasClass('active') ? 'on' : 'off');
                const newState = currentStatus === 'on' ? 'off' : 'on';
                this.updateCTAState(ctaId, newState, button);
            });

            $(document).on('click.wiCtaHost', '.hide-show-cta-btn', (e) => {
                e.preventDefault();
                const button = $(e.target).closest('.hide-show-cta-btn');
                const ctaToggle = button.closest('.cta-toggle');
                const toggleBtn = ctaToggle.find('.toggle-btn');
                const ctaId = ctaToggle.data('cta-id');
                if (ctaToggle.closest('[data-wi-qa-status-wrap="1"]').length || ctaId === undefined || ctaId === null || ctaId === '') {
                    return;
                }
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }
                const currentStatus = toggleBtn.attr('data-status') || (toggleBtn.hasClass('active') ? 'on' : 'off');
                const newState = currentStatus === 'on' ? 'off' : 'on';
                this.updateCTAState(ctaId, newState, toggleBtn);
            });
        }

        setupReloadIframeHandler() {
            $(document).on('click.wiCtaHost', '.cta-reload-btn', (e) => {
                e.preventDefault();
                const button = $(e.target).closest('.cta-reload-btn');
                const ctaToggle = button.closest('.cta-toggle');
                const ctaId = ctaToggle.data('cta-id');
                const reloadKey = String(ctaId || '');

                // Check if user is premium and this is not first CTA
                if (!this.settings.isPremium && ctaId !== 1) {
                    this.showPremiumUpgradeMessage();
                    return;
                }

                if (!ctaId || this.reloadingCtas[reloadKey]) {
                    return;
                }

                this.reloadingCtas[reloadKey] = true;
                button.prop('disabled', true).attr('aria-busy', 'true');

                const finishReload = () => {
                    delete this.reloadingCtas[reloadKey];
                    button.prop('disabled', false).removeAttr('aria-busy');
                    this.scheduleOverlayLayoutRefresh();
                };

                const applyVersionOnce = (ver, ctaPosition) => {
                    if (!ver) {
                        return;
                    }
                    const overlayCTA = $(`#overlayCta${ctaId}`);
                    const sidebarCTA = $(`#tab-new-tab-content${ctaId}`);

                    // Keep current participant/admin visibility state. Reload should refresh content, not force-show a hidden overlay.
                    if (overlayCTA.length) {
                        this.applyIframeVersion(`#orderBTNCopy${ctaId}`, ver);
                    }
                    if (sidebarCTA.length && (!ctaPosition || ctaPosition === 'outer')) {
                        this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, ver);
                        this.activateSidebarCTATab(ctaId, { force: true });
                    }
                    if (window.liveCtas && window.liveCtas[ctaId]) {
                        window.liveCtas[ctaId].iframe_ver = ver;
                    }
                };

                // Bump server-side version once. Other clients pick this up via polling; the current admin tab updates once here.
                try {
                    $.ajax({
                        url: ajaxurl,
                        method: 'POST',
                        dataType: 'json',
                        data: {
                            action: 'webinarignition_bump_cta_version',
                            security: this.settings.nonce,
                            id: this.settings.webinar.id,
                            cta_id: ctaId
                        }
                    }).done((resp) => {
                        if (resp && resp.success && resp.data) {
                            applyVersionOnce(resp.data.iframe_ver, resp.data.cta_position);
                        }
                    }).always(() => {
                        window.setTimeout(finishReload, 250);
                    });
                } catch (err) {
                    console.error('Error bumping CTA version:', err);
                    finishReload();
                }
            });
        }

        updateCTAState(ctaId, newState, button) {
            const pendingKey = String(ctaId);
            if (this.pendingCtaStates[pendingKey]) {
                return;
            }
            this.pendingCtaStates[pendingKey] = true;
            const $button = button && button.jquery ? button : $(button);
            const ctaToggle = $button.closest('.cta-toggle');
            const $relatedButtons = ctaToggle.find('.toggle-btn, .hide-show-cta-btn');
            $relatedButtons.prop('disabled', true).attr('aria-busy', 'true');

            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'webinarignition_update_cta_state',
                    id: this.settings.webinar.id,
                    cta_id: ctaId,
                    new_state: newState,
                    security: this.settings.nonce,
                    client_id: this.ctaClientId
                },
                success: (response) => {
                    if (response.success) {
                        const rev = response.data && response.data.toggle_revision ? parseInt(response.data.toggle_revision, 10) : 0;
                        if (rev) {
                            this.lastKnownToggleRevision = rev;
                            this.localToggleRevision[pendingKey] = rev;
                        }
                        this.recentLocalToggleAt[pendingKey] = Date.now();
                        this.pendingCtaGraceUntil[pendingKey] = Date.now() + this.ctaToggleGraceMs;
                        this.applyCtaBarState(ctaId, newState, { syncOverlay: true, source: 'local' });
                        setTimeout(() => {
                            if (typeof window.setWebinarPageDimensions === 'function') {
                                window.setWebinarPageDimensions();
                            }
                        }, 400);
                    } else {
                        console.error('Failed to update CTA state:', response.data);
                        if (this.settings.showNotifications) {
                            this.showNotification('Failed to update CTA state', 'error', 3000);
                        }
                    }
                },
                error: (xhr, status, error) => {
                    console.error('AJAX error:', error);
                    if (this.settings.showNotifications) {
                        this.showNotification('Network error updating CTA', 'error', 3000);
                    }
                },
                complete: () => {
                    delete this.pendingCtaStates[pendingKey];
                    $relatedButtons.prop('disabled', false).removeAttr('aria-busy');
                }
            });
        }

        updateHideShowButtonIcon(hideShowBtn, isActive) {
            const eyeIcon = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z" fill="currentColor"/>
            </svg>`;

            const eyeSlashIcon = `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.17 2.17C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z" fill="currentColor"/>
            </svg>`;

            hideShowBtn.html(isActive ? eyeIcon : eyeSlashIcon);
        }

        syncSidebarToggleArrowState() {
            const sidebar = $('#webinarSidebar');
            const icon = $('#sidebarToggleIcon');
            const toggleContainer = $('.sidebar-toggle-container');

            if (!sidebar.length || !icon.length || !toggleContainer.length) {
                return;
            }

            // Keep sidebar arrow UI in sync with the same logic used in webinar-modern.js.
            if (sidebar.hasClass('wi-col-lg-3')) {
                toggleContainer.removeClass('showOnVideo');
                icon.html('<path d="M9 6L15 12L9 18" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
            } else {
                toggleContainer.addClass('showOnVideo');
                icon.html('<path d="M15 6L9.21261 11.7874V11.7874C9.09519 11.9048 9.09519 12.0952 9.21261 12.2126V12.2126L15 18" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
            }
        }

        showPremiumUpgradeMessage() {
            const upgradeUrl = window.WEBINARIGNITION?.upgrade_url || '/wp-admin/admin.php?page=webinarignition-dashboard-pricing';
            const message = `
                <div style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                     background: white; padding: 30px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.3); 
                     z-index: 10000; max-width: 400px; text-align: center;" id="premium-modal">
                    <h3 style="margin: 0 0 15px 0; color: #333;">${window.WEBINARIGNITION?.translations?.premium_feature || 'Premium Feature'}</h3>
                    <p style="margin: 0 0 20px 0; color: #666; line-height: 1.5;">
                        ${window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features and enhance your webinar experience.'}
                    </p>
                    <div style="display: flex; gap: 10px; justify-content: center;">
                        <a href="${upgradeUrl}" target="_blank" 
                           style="background: #e64f1d; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;">
                            ${window.WEBINARIGNITION?.translations?.upgrade_to_premium || 'Upgrade to Premium'}
                        </a>
                        <button onclick="document.getElementById('premium-modal').remove(); document.getElementById('premium-overlay').remove();" 
                           style="background: #f0f0f0; color: #333; padding: 10px 20px; 
                                  border: none; border-radius: 5px; cursor: pointer;">
                            ${window.WEBINARIGNITION?.translations?.maybe_later || 'Maybe Later'}
                        </button>
                    </div>
                </div>
                <div style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
                     background: rgba(0,0,0,0.5); z-index: 9999;" 
                     onclick="document.getElementById('premium-modal').remove(); document.getElementById('premium-overlay').remove();" id="premium-overlay"></div>
            `;
            $('body').append(message);
        }

        // Static method for premium upgrade message
        static showPremiumUpgradeMessage() {
            const upgradeUrl = window.WEBINARIGNITION?.upgrade_url || '/wp-admin/admin.php?page=webinarignition-dashboard-pricing';
            const message = `
                <div style="position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%); 
                     background: white; padding: 30px; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.3); 
                     z-index: 10000; max-width: 400px; text-align: center;" id="premium-modal-static">
                    <h3 style="margin: 0 0 15px 0; color: #333;">${window.WEBINARIGNITION?.translations?.premium_feature || 'Premium Feature'}</h3>
                    <p style="margin: 0 0 20px 0; color: #666; line-height: 1.5;">
                        ${window.WEBINARIGNITION?.translations?.multiple_cta_premium_message || 'Multiple CTA controls are available in Premium version. Upgrade to unlock all CTA features and enhance your webinar experience.'}
                    </p>
                    <div style="display: flex; gap: 10px; justify-content: center;">
                        <a href="${upgradeUrl}" target="_blank" 
                           style="background: #e64f1d; color: white; padding: 10px 20px; 
                                  text-decoration: none; border-radius: 5px; display: inline-block;">
                            ${window.WEBINARIGNITION?.translations?.upgrade_to_premium || 'Upgrade to Premium'}
                        </a>
                        <button onclick="document.getElementById('premium-modal-static').remove(); document.getElementById('premium-overlay-static').remove();" 
                           style="background: #f0f0f0; color: #333; padding: 10px 20px; 
                                  border: none; border-radius: 5px; cursor: pointer;">
                            ${window.WEBINARIGNITION?.translations?.maybe_later || 'Maybe Later'}
                        </button>
                    </div>
                </div>
                <div style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; 
                     background: rgba(0,0,0,0.5); z-index: 9999;" 
                     onclick="document.getElementById('premium-modal-static').remove(); document.getElementById('premium-overlay-static').remove();" id="premium-overlay-static"></div>
            `;
            $('body').append(message);
        }

        initializeCTAControls() {
            if ($('#cta-controls-bar').length) {
                return;
            }
            const controlBar = `
                <div id="cta-controls-bar" class="bar-closed" aria-hidden="true">
                    <span id="wi-live-viewer-count" title="Active participants (excl. admin)" style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;margin-right:8px;font-size:13px;font-weight:600;color:#fff;background:rgba(0,0,0,0.45);border-radius:12px;cursor:default;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg><span id="wi-viewer-num">–</span></span>
                    <div id="wi-live-qa-admin-toggle-slot"></div>
                    <div id="cta-toggle-container"></div>
                </div>
                <div class="toggle-icon-container">
                    <div class="down-icon cta-status-bar">
                        <svg id="sidebarToggleIconU" xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" width="21" height="21" x="0" y="0" viewBox="0 0 451.847 451.847" style="enable-background:new 0 0 512 512" xml:space="preserve" class="">
                            <g>
                                <path d="M225.923 354.706c-8.098 0-16.195-3.092-22.369-9.263L9.27 151.157c-12.359-12.359-12.359-32.397 0-44.751 12.354-12.354 32.388-12.354 44.748 0l171.905 171.915 171.906-171.909c12.359-12.354 32.391-12.354 44.744 0 12.365 12.354 12.365 32.392 0 44.751L248.292 345.449c-6.177 6.172-14.274 9.257-22.369 9.257z" fill="#000000" opacity="1" data-original="#000000" class=""></path>
                            </g>
                        </svg>
                    </div>
                    <div class="down-icon settings-icon-air" title="Participant, CTAs, Questions">
                        <svg xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" width="22" height="22" x="0" y="0" viewBox="0 0 682.667 682.667" style="enable-background:new 0 0 512 512" xml:space="preserve" class=""><g><defs><clipPath id="a" clipPathUnits="userSpaceOnUse"><path d="M0 512h512V0H0Z" fill="#000000" opacity="1" data-original="#000000"></path></clipPath></defs><g clip-path="url(#a)" transform="matrix(1.33333 0 0 -1.33333 0 682.667)"><path d="M0 0a191.783 191.783 0 0 0 49.719-20.638l15.688 15.69a32.121 32.121 0 0 0 22.727 9.415 32.116 32.116 0 0 0 22.718-9.415l22.718-22.719a32.11 32.11 0 0 0 9.415-22.718 32.113 32.113 0 0 0-9.415-22.726L117.881-88.8a191.838 191.838 0 0 0 20.638-49.719h22.147c17.746 0 32.134-14.388 32.134-32.133v-32.134c0-17.745-14.388-32.133-32.134-32.133h-22.147a191.831 191.831 0 0 0-20.638-49.718l15.689-15.689a32.117 32.117 0 0 0 9.415-22.727 32.11 32.11 0 0 0-9.415-22.718l-22.718-22.718a32.112 32.112 0 0 0-22.718-9.415 32.117 32.117 0 0 0-22.727 9.415L49.719-352.8A191.78 191.78 0 0 0 0-373.437v-22.148c0-17.746-14.388-32.134-32.134-32.134h-32.133c-17.746 0-32.133 14.388-32.133 32.134v22.148a191.78 191.78 0 0 0-49.719 20.637l-15.689-15.689a32.115 32.115 0 0 0-22.726-9.415 32.108 32.108 0 0 0-22.718 9.415l-22.719 22.718a32.114 32.114 0 0 0-9.415 22.718 32.121 32.121 0 0 0 9.415 22.727l15.69 15.689a191.796 191.796 0 0 0-20.638 49.718h-22.147c-17.746 0-32.134 14.388-32.134 32.133v32.134c0 17.745 14.388 32.133 32.134 32.133h22.147A191.803 191.803 0 0 0-214.281-88.8l-15.69 15.689a32.117 32.117 0 0 0-9.415 22.726 32.114 32.114 0 0 0 9.415 22.718l22.719 22.719a32.112 32.112 0 0 0 22.718 9.415 32.119 32.119 0 0 0 22.726-9.415l15.689-15.69A191.783 191.783 0 0 0-96.4 0v22.148c0 17.746 14.387 32.133 32.133 32.133h32.133C-14.388 54.281 0 39.894 0 22.148Z" style="stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" transform="translate(304.2 442.719)" fill="none" stroke="#000000" stroke-width="30" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="none" stroke-opacity="" data-original="#000000"></path><path d="M0 0c53.205 0 96.4-43.195 96.4-96.4 0-53.204-43.195-96.4-96.4-96.4-53.205 0-96.4 43.196-96.4 96.4C-96.4-43.195-53.205 0 0 0Z" style="stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" transform="translate(256 352.4)" fill="none" stroke="#000000" stroke-width="30" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="none" stroke-opacity="" data-original="#000000"></path></g></g></svg>
                    </div>		
                </div>
            `;

            $('#cta-toggle-parent-container').append(controlBar);

            setTimeout(() => {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            }, 600);
        }

        /**
         * 100ms ships its own in-room chat — hide WI Q&A tab by default for everyone.
         * YouTube/Vimeo/embed: WI Q&A stays visible by default.
         */
        getVideoIntegration() {
            const w = this.settings.webinar || window.WEBINARIGNITION?.webinar || {};
            if (w.video_integration) {
                return String(w.video_integration);
            }
            const v = $('#wi-video-integration').val();
            return v ? String(v) : '';
        }

        applyLiveQaDefaultVisibility() {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                return;
            }
            const w = window.WEBINARIGNITION || {};
            if (w.wi_live_qa_visibility_set === '1') {
                this.applyLiveQaSidebarVisibility(w.wi_live_qa_visible === '1');
                return;
            }
            const vi = this.getVideoIntegration();
            if (vi === '100_ms_integration') {
                $qaLis.addClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).addClass('wi-qa-tab-hidden');
                    }
                });
                this.activateFirstVisibleSidebarTab();
            } else {
                $qaLis.removeClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('wi-qa-tab-hidden');
                    }
                });
            }
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        activateFirstVisibleSidebarTab() {
            if (Date.now() - this.lastAdminActivation.ts < 1500 && this.lastAdminActivation.href) {
                const $saved = this.getRememberedVisibleSidebarTab();
                if ($saved.length) {
                    $saved.trigger('click');
                    return;
                }
            }
            const $preferred = this.getRememberedVisibleSidebarTab();
            const $link = $preferred.length
                ? $preferred
                : $('#webinarTabs li:not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]').first();
            if ($link.length) {
                $link.trigger('click');
            }
        }

        rememberActiveSidebarTab($link) {
            if (!$link || !$link.length) {
                return;
            }
            const $li = $link.closest('li');
            if (!$li.length || $li.hasClass('wi-qa-tab-hidden') || !$li.is(':visible')) {
                return;
            }
            const hrefRaw = $link.attr('href') || '';
            const aria = $link.attr('aria-controls') || '';
            this.lastIntentionalSidebarTab = hrefRaw || aria || '';
            if (!$li.hasClass('wi-live-qa-sidebar')) {
                let norm = '';
                if (hrefRaw && hrefRaw.charAt(0) === '#') {
                    norm = hrefRaw;
                } else if (hrefRaw) {
                    norm = '#' + String(hrefRaw).replace(/^#/, '');
                } else if (aria) {
                    norm = '#' + aria;
                }
                if (norm) {
                    this.lastNonQaSidebarTabHref = norm;
                }
            }
        }

        recordAdminActivation(href) {
            if (!href) {
                return;
            }
            const hrefStr = String(href);
            this.lastAdminActivation = { href: hrefStr, ts: Date.now() };
            this.lastIntentionalSidebarTab = hrefStr;
            /* Keep last CTA/other tab separately so hiding chat does not re-click Q&A. */
            if (!this.isLiveQaSidebarHref(hrefStr)) {
                this.lastNonQaSidebarTabHref = hrefStr;
            }
        }

        isLiveQaSidebarHref(hrefIn) {
            if (!hrefIn) {
                return false;
            }
            const needle = String(hrefIn);
            let found = false;
            $('#webinarTabs li.wi-live-qa-sidebar a[data-toggle="tab"]').each(function () {
                const h = $(this).attr('href') || '';
                const ac = $(this).attr('aria-controls') || '';
                const hashAc = ac ? '#' + ac : '';
                if (needle === h || needle === ac || (hashAc && needle === hashAc)) {
                    found = true;
                    return false;
                }
            });
            return found;
        }

        getRememberedNonQaSidebarTab() {
            if (!this.lastNonQaSidebarTabHref) {
                return $();
            }
            const tabKey = this.lastNonQaSidebarTabHref;
            const selector = tabKey.charAt(0) === '#'
                ? `#webinarTabs a[href="${tabKey}"]`
                : `#webinarTabs a[aria-controls="${tabKey}"]`;
            const $link = $(selector).first();
            if (
                $link.length &&
                $link.closest('li').is(':visible') &&
                !$link.closest('li').hasClass('wi-qa-tab-hidden')
            ) {
                return $link;
            }
            return $();
        }

        ensureOneSidebarTabActive() {
            const $already = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            });
            if ($already.length) {
                return;
            }
            const $pref = this.getRememberedNonQaSidebarTab();
            if ($pref.length) {
                $pref.trigger('click');
                return;
            }
            const $ctaLi = $('#webinarTabs li.wi-cta-tab:not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]')
                .first();
            if ($ctaLi.length) {
                $ctaLi.trigger('click');
                return;
            }
            const $nonQa = $('#webinarTabs li:not(.wi-live-qa-sidebar):not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]')
                .first();
            if ($nonQa.length) {
                $nonQa.trigger('click');
                return;
            }
            const $any = $('#webinarTabs li:not(.wi-qa-tab-hidden):visible a[data-toggle="tab"]').first();
            if ($any.length) {
                $any.trigger('click');
            }
        }

        getRememberedVisibleSidebarTab() {
            if (!this.lastIntentionalSidebarTab) {
                return $();
            }
            const selector = this.lastIntentionalSidebarTab.charAt(0) === '#'
                ? `#webinarTabs a[href="${this.lastIntentionalSidebarTab}"]`
                : `#webinarTabs a[aria-controls="${this.lastIntentionalSidebarTab}"]`;
            const $link = $(selector).first();
            if ($link.length && $link.closest('li').is(':visible') && !$link.closest('li').hasClass('wi-qa-tab-hidden')) {
                return $link;
            }
            return $();
        }

        /**
         * wp_localize_script passes wi_node_relay_tip as JSON string; normalize to object on WEBINARIGNITION.
         */
        ensureWiNodeRelayTipParsed() {
            const w = window.WEBINARIGNITION;
            if (!w || !w.wi_node_relay_tip) {
                return;
            }
            if (typeof w.wi_node_relay_tip === 'object' && w.wi_node_relay_tip.strings) {
                return;
            }
            if (typeof w.wi_node_relay_tip === 'string' && w.wi_node_relay_tip.length) {
                try {
                    const parsed = JSON.parse(w.wi_node_relay_tip);
                    if (parsed && parsed.strings) {
                        w.wi_node_relay_tip = parsed;
                    }
                } catch (e) {
                    /* leave as-is */
                }
            }
        }

        /**
         * Inline fallback so relay tooltip stays hidden until hover even if webinar-modern.css is stale or blocked.
         */
        ensureWiNodeRelayTooltipBaseCss() {
            if (typeof document === 'undefined') {
                return;
            }
            const css =
                '#wi-node-relay-info-tip.wi-node-relay-info-tip{' +
                'display:none!important;position:absolute!important;left:0!important;' +
                'top:100%!important;margin-top:8px!important;bottom:auto!important;z-index:12050!important;' +
                'min-width:268px!important;max-width:min(340px,calc(100vw - 32px))!important;padding:10px 12px!important;' +
                'background:#1e1e1e!important;color:#eee!important;font-size:12px!important;' +
                'line-height:1.45!important;border-radius:6px!important;' +
                'box-shadow:0 6px 20px rgba(0,0,0,0.35)!important;text-align:left!important;' +
                'max-height:min(70vh,420px)!important;overflow-y:auto!important;' +
                '}' +
                '.wi-node-relay-hover-target:hover #wi-node-relay-info-tip.wi-node-relay-info-tip,' +
                '.wi-node-relay-hover-target:focus-within #wi-node-relay-info-tip.wi-node-relay-info-tip{' +
                'display:block!important;' +
                '}' +
                '.wi-node-relay-info-btn.wi-node-relay-state-ok{background:#2e7d32!important;color:#fff!important;border-color:#1b5e20!important;' +
                '}' +
                '.wi-node-relay-info-btn.wi-node-relay-state-bad{background:#c62828!important;color:#fff!important;border-color:#8e0000!important;' +
                '}';
            let el = document.getElementById('wi-node-relay-tip-base-css');
            if (el) {
                el.textContent = css;
                return;
            }
            el = document.createElement('style');
            el.id = 'wi-node-relay-tip-base-css';
            el.textContent = css;
            document.head.appendChild(el);
        }

        relayTipStringsFallback() {
            return {
                btn_aria: 'Relay status',
                tip_title: 'Realtime relay (Node)',
                relay_path_label: 'Site → Node push',
                relay_path_node_socket: 'Active (socket + HTTP tick to Node)',
                relay_path_node_poll: 'Active (HTTP tick to Node; socket not connected)',
                relay_path_off: 'Off (no HTTP tick to Node)',
                connection: 'Browser connection',
                last_wp_questions: 'Last Q&A tick sent to Node (this site)',
                last_wp_cta: 'Last CTA notify sent to Node (this site)',
                last_inbound: 'Last push received in this tab',
                relay_off: 'Third-party relay disabled — WordPress polling only.',
                none: '—',
                state_socket: 'Socket active',
                state_polling: 'Polling (no socket)',
                state_disconnected: 'Disconnected',
                state_connecting: 'Connecting…',
                state_reconnecting: 'Reconnecting…',
                state_failed: 'Connection failed',
                state_other: 'Idle',
                relay_state_ok: 'Node relay active',
                relay_state_bad: 'Node relay problem'
            };
        }

        ensureLiveQaAdminToggleSlot() {
            if ($('#wi-live-qa-admin-toggle-slot').length) {
                return;
            }
            const $parent = $('#cta-toggle-parent-container');
            if (!$parent.length || $('#is-user-admin').val() !== '1') {
                return;
            }
            if (!$('#cta-controls-bar').length) {
                $parent.append(
                    '<div id="cta-controls-bar" class="bar-closed" aria-hidden="true">' +
                        '<div id="wi-live-qa-admin-toggle-slot"></div>' +
                    '</div>'
                );
            } else {
                $('#cta-controls-bar').prepend('<div id="wi-live-qa-admin-toggle-slot"></div>');
            }
        }

        mountLiveQaAdminToggle() {
            this.ensureLiveQaAdminToggleSlot();

            const $slot = $('#wi-live-qa-admin-toggle-slot');
            if (!$slot.length) {
                return;
            }
            if ($('#is-user-admin').val() !== '1') {
                $slot.empty();
                return;
            }
            this.ensureWiNodeRelayTooltipBaseCss();
            this.ensureWiNodeRelayTipParsed();
            const t = window.WEBINARIGNITION?.translations || {};
            const label = t.live_room_chat_toggle || 'Room chat';
            const onTxt = t.live_room_chat_on || 'Chat: on';
            const offTxt = t.live_room_chat_off || 'Chat: off';
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            const $wrap = $('<div class="cta-toggle wi-live-qa-chat-toggle-wrap" data-wi-qa-toggle-wrap="1"></div>');
            const tipPayload = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tipPayload && tipPayload.strings)
                ? tipPayload.strings
                : this.relayTipStringsFallback();
            // Master status + relay "i" always for admins; WI Q&A tab toggle only when a Q&A sidebar tab exists.
            this.mountMasterSwitchAdminDropdown($wrap);
            this.mount100msLanguageSwitchAdminToggle($wrap);
            {
                const $relay = $(
                    '<div class="wi-node-relay-admin-wrap" data-wi-node-relay-wrap="1"></div>'
                );
                const $hoverTarget = $('<span class="wi-node-relay-hover-target"></span>');
                const $ibtn = $(
                    '<button type="button" class="wi-node-relay-info-btn" aria-haspopup="true" aria-expanded="false"></button>'
                );
                $ibtn.attr('aria-label', st.btn_aria || 'Relay status').text('i');
                const $tip = $('<div class="wi-node-relay-info-tip" id="wi-node-relay-info-tip" role="tooltip"></div>');
                $hoverTarget.append($ibtn).append($tip);
                $relay.append($hoverTarget);
                $wrap.append($relay);
                const self = this;
                const refreshTipFromServer = function () {
                    self.ensureWiNodeRelayTipParsed();
                    self.refreshNodeRelayAdminHud();
                    const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
                    const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
                    if (ajax && sec) {
                        $.post(ajax, {
                            action: 'webinarignition_wi_node_relay_status',
                            security: sec
                        }).done(function (res) {
                            if (res && res.success && res.data && res.data.tip) {
                                window.WEBINARIGNITION.wi_node_relay_tip = res.data.tip;
                                self.refreshNodeRelayAdminHud();
                            }
                        });
                    }
                };
                $hoverTarget.on('mouseenter', refreshTipFromServer);
                $hoverTarget.on('focusin', function () {
                    $ibtn.attr('aria-expanded', 'true');
                    refreshTipFromServer();
                });
                $hoverTarget.on('focusout', function () {
                    $ibtn.attr('aria-expanded', 'false');
                });
            }
            if ($qaLis.length) {
                const hidden = $qaLis.first().hasClass('wi-qa-tab-hidden');
                const statusText = hidden ? offTxt : onTxt;
                const activeClass = hidden ? '' : ' active';
                const bg = hidden ? 'rgba(244,67,54,0.45)' : 'rgba(76,175,80,0.5)';
                const $btn = $(
                    '<button type="button" id="wi-live-qa-toggle-btn" class="wi-live-qa-toggle-btn tooltip-btn' +
                        activeClass +
                        '" style="height: 32px; min-height: 32px; padding: 0 10px; background: ' +
                        bg +
                        '; color: #fff; border: none; border-radius: 8px; cursor: pointer;"></button>'
                );
                $btn.attr('aria-label', label).attr('aria-pressed', hidden ? 'false' : 'true').removeAttr('title');
                $btn.append($('<span></span>').text(statusText));
                $wrap.append($btn);
            }
            $slot.empty().append($wrap);
            this.refreshNodeRelayAdminHud();
        }


        mount100msLanguageSwitchAdminToggle($wrap) {
            const hms = window.WI_HMS || {};
            if (!Array.isArray(hms.streams) || hms.streams.length < 2) {
                return;
            }
            const visible = hms.languageSwitchVisible !== false;
            const $btn = $('<button type="button" class="toggle-btn wi-100ms-language-admin-toggle"></button>');
            $btn.text(visible ? 'Rooms: on' : 'Rooms: off')
                .attr('aria-label', 'Room switcher')
                .attr('aria-pressed', visible ? 'true' : 'false')
                .toggleClass('active', visible)
                .on('click', (event) => {
                    event.preventDefault();
                    const nextVisible = $btn.attr('aria-pressed') !== 'true';
                    this.apply100msLanguageSwitchVisibility(nextVisible);
                    this.persist100msLanguageSwitchVisibility(nextVisible);
                });
            $wrap.append($('<div class="cta-toggle wi-100ms-language-toggle-wrap" data-wi-100ms-language-toggle-wrap="1"></div>').append($btn));
        }

        apply100msLanguageSwitchVisibility(visible) {
            if (window.WI_HMS) {
                window.WI_HMS.languageSwitchVisible = !!visible;
            }
            if (window.WI_HMS_SWITCHER) {
                if (visible && typeof window.WI_HMS_SWITCHER.show === 'function') {
                    window.WI_HMS_SWITCHER.show();
                } else if (!visible && typeof window.WI_HMS_SWITCHER.resetToDefault === 'function') {
                    window.WI_HMS_SWITCHER.resetToDefault();
                }
            }
            $('.wi-100ms-language-admin-toggle')
                .text(visible ? 'Rooms: on' : 'Rooms: off')
                .attr('aria-pressed', visible ? 'true' : 'false')
                .toggleClass('active', !!visible);
        }

        apply100msLanguageSwitchFromPayload(payload) {
            if (!payload || typeof payload.wi_100ms_language_switch_visible === 'undefined') {
                return false;
            }
            this.apply100msLanguageSwitchVisibility(!!payload.wi_100ms_language_switch_visible);
            return true;
        }

        persist100msLanguageSwitchVisibility(visible) {
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                this.pendingLiveQaToggle = false;
                this.syncLiveQaToggleButtonState(this.liveQaSidebarIsVisible());
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_100ms_language_switch',
                security: sec,
                id: this.settings.webinar.id,
                visible: visible ? '1' : '0'
            }).done((res) => {
                if (!res || !res.success) {
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    return;
                }
                this.refreshNodeRelayAdminHud();
            }).fail(() => {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
            });
        }

        mountMasterSwitchAdminDropdown($wrap) {
            const current = String((window.WEBINARIGNITION && (window.WEBINARIGNITION.webinar_switch_status || (window.WEBINARIGNITION.webinar && window.WEBINARIGNITION.webinar.webinar_switch))) || 'countdown');
            const $select = $('<select id="wi-live-master-switch-select" class="wi-live-master-switch-select" aria-label="Webinar status"></select>');
            [
                ['countdown', 'Countdown'],
                ['live', 'Live'],
                ['replay', 'Replay'],
                ['closed', 'Closed']
            ].forEach(function (row) {
                $select.append($('<option></option>').attr('value', row[0]).text(row[1]));
            });
            $select.val(current);
            $select.css({
                'height': '28px',
                'max-width': '118px',
                'border-radius': '6px',
                'border': '1px solid #bbb',
                'font-size': '12px',
                'margin-right': '6px'
            });
            $wrap.append($select);
        }

        updateMasterSwitchAdminDropdown(status) {
            const $select = $('#wi-live-master-switch-select');
            if ($select.length) {
                $select.val(status);
            }
        }

        persistMasterSwitchStatus(status) {
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id || !status) {
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_update_admin_webinar_status',
                webinarId: this.settings.webinar.id,
                security: sec,
                webinar_switch: status
            }).done((res) => {
                if (res && res.success) {
                    window.WEBINARIGNITION.webinar_switch_status = status;
                    this.updateMasterSwitchAdminDropdown(status);
                } else {
                    this.showNotification((res && res.data && res.data.message) || 'Failed to update webinar status', 'error', 3000);
                }
            }).fail(() => {
                this.showNotification('Network error updating webinar status', 'error', 3000);
            });
        }

        recordInboundFromNode() {
            this.lastInboundRelayAt = Date.now();
            this.refreshNodeRelayAdminHud();
        }

        getNodeRelayConnectionLabel() {
            this.ensureWiNodeRelayTipParsed();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tip && tip.strings) ? tip.strings : this.relayTipStringsFallback();
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            const thirdPartyOn = (tp === 1 || tp === '1' || tp === true);
            if (!thirdPartyOn) {
                return st.relay_off || 'Relay off';
            }
            const s = this.connectionState;
            if (s === 'authenticated' || s === 'connected') {
                return st.state_socket || 'Socket active';
            }
            if (s === 'polling') {
                return st.state_polling || 'Polling';
            }
            if (s === 'reconnecting') {
                return st.state_reconnecting || 'Reconnecting…';
            }
            if (s === 'failed') {
                return st.state_failed || 'Failed';
            }
            if (s === 'connecting') {
                return st.state_connecting || 'Connecting…';
            }
            if (s === 'disconnected') {
                return st.state_disconnected || 'Disconnected';
            }
            return st.state_other || s;
        }

        isNodeRelayAvailableFromWordPress() {
            const w = window.WEBINARIGNITION || {};
            if (w.node_relay_available === undefined && w.nodeRelayAvailable === undefined) {
                return true;
            }
            const available = w.node_relay_available !== undefined ? w.node_relay_available : w.nodeRelayAvailable;
            return (available === 1 || available === '1' || available === true);
        }

        stopPolling() {
            if (this.pollingInterval) {
                clearTimeout(this.pollingInterval);
                this.pollingInterval = null;
            }
        }

        scheduleLatestCtasFetch(baseDelayMs, reason) {
            if (this.startupFetchTimer) {
                clearTimeout(this.startupFetchTimer);
            }
            const base = Math.max(3000, parseInt(baseDelayMs, 10) || 12000);
            const jitter = Math.floor(Math.random() * base);
            this.startupFetchTimer = setTimeout(() => {
                this.startupFetchTimer = null;
                const mainHash = this.getMainHash && this.getMainHash();
                const hasCtas = window.liveCtas && Object.keys(window.liveCtas).length > 0;
                if (mainHash || hasCtas) {
                    return;
                }
                this.fetchLatestCTAs({ force: true, reason: reason || 'scheduled-recovery' });
            }, base + jitter);
        }

        /**
         * Whether WP→Node HTTP ticks are enabled (matches PHP wi_node_third_party_enabled).
         */
        isNodeRelayPushEnabled() {
            const tp = window.WEBINARIGNITION && window.WEBINARIGNITION.enable_third_party_server;
            return (tp === 1 || tp === '1' || tp === true);
        }

        /**
         * Short admin-facing line: confirms Node path vs polling-only.
         */
        getRelayPushPathLabel() {
            const fb = this.relayTipStringsFallback();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const s = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            if (!this.isNodeRelayPushEnabled()) {
                return s.relay_path_off || fb.relay_path_off;
            }
            const cs = this.connectionState;
            if (cs === 'authenticated' || cs === 'connected') {
                return s.relay_path_node_socket || fb.relay_path_node_socket;
            }
            return s.relay_path_node_poll || fb.relay_path_node_poll;
        }

        isNodeRelayHealthy() {
            if (!this.isNodeRelayPushEnabled()) {
                return false;
            }
            return (this.connectionState === 'authenticated' || this.connectionState === 'connected');
        }

        refreshNodeRelayButtonState() {
            const $btn = $('.wi-node-relay-info-btn');
            if (!$btn.length) {
                return;
            }
            const fb = this.relayTipStringsFallback();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            const ok = this.isNodeRelayHealthy();
            $btn
                .toggleClass('wi-node-relay-state-ok', ok)
                .toggleClass('wi-node-relay-state-bad', !ok)
                .attr('title', ok ? (st.relay_state_ok || 'Node relay active') : (st.relay_state_bad || 'Node relay problem'));
        }

        refreshNodeRelayAdminHud() {
            const $tip = $('#wi-node-relay-info-tip');
            this.refreshNodeRelayButtonState();
            if (!$tip.length) {
                return;
            }
            this.ensureWiNodeRelayTipParsed();
            const tip = window.WEBINARIGNITION && window.WEBINARIGNITION.wi_node_relay_tip;
            const fb = this.relayTipStringsFallback();
            const st = (tip && tip.strings) ? Object.assign({}, fb, tip.strings) : fb;
            const none = st.none || '—';
            const lq = (tip && tip.last_questions_outbound) ? tip.last_questions_outbound : none;
            const lc = (tip && tip.last_cta_outbound) ? tip.last_cta_outbound : none;
            let inbound = none;
            if (this.lastInboundRelayAt) {
                try {
                    inbound = new Date(this.lastInboundRelayAt).toLocaleString();
                } catch (e) {
                    inbound = none;
                }
            }
            const title = st.tip_title || 'Node relay';
            const conn = this.getNodeRelayConnectionLabel();
            const pathLine = this.getRelayPushPathLabel();
            const tz = (tip && tip.tz_label) ? tip.tz_label : '';
            const lines = [
                '<div class="wi-node-relay-tip-title">' + $('<span/>').text(title).html() + '</div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.relay_path_label || 'Site → Node').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(pathLine).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.connection || 'Connection').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(conn).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_wp_questions || 'Last Q&A tick (WP→Node)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(lq).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_wp_cta || 'Last CTA notify (WP→Node)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(lc).html() + '</span></div>',
                '<div class="wi-node-relay-tip-row"><span class="wi-node-relay-tip-k">' +
                    $('<span/>').text(st.last_inbound || 'Last push (this tab)').html() +
                    '</span> <span class="wi-node-relay-tip-v">' +
                    $('<span/>').text(inbound).html() + '</span></div>'
            ];
            if (tz) {
                lines.push(
                    '<div class="wi-node-relay-tip-tz">' +
                        $('<span/>').text('TZ: ' + tz).html() +
                        '</div>'
                );
            }
            $tip.html(lines.join(''));
        }

        wiDecodeChatStatusLabel(label) {
            return String(label || '').replace(/&amp;/g, '&');
        }

        getLiveChatStatus() {
            const t = window.WEBINARIGNITION?.translations || {};
            const hcr = window.WI_HCR || {};
            const w = window.WEBINARIGNITION?.webinar || this.settings?.webinar || {};
            const qaType = String(w.webinar_qa || hcr.webinar_qa || '').trim();
            if (qaType !== 'chat') {
                return {
                    state: 'off',
                    label: t.live_room_chat_status_off || 'Chat: Off',
                    tip: t.live_room_chat_tip_off || 'Chat Q&A not selected',
                    bg: 'rgba(158,158,158,0.55)'
                };
            }
            if (this.liveQaSidebarIsVisible()) {
                return {
                    state: 'onshow',
                    label: t.live_room_chat_status_on_show || 'Chat: ON&Show',
                    tip: t.live_room_chat_tip_on_show || 'Chat enabled in room',
                    bg: 'rgba(76,175,80,0.5)'
                };
            }
            return {
                state: 'on',
                label: t.live_room_chat_status_on || 'Chat: ON',
                tip: t.live_room_chat_tip_on || 'Chat Q&A selected',
                bg: 'rgba(255,193,7,0.55)'
            };
        }

        syncLiveQaStatusBadge() {
            const $badge = $('#wi-live-qa-status-badge');
            if (!$badge.length) {
                return;
            }
            const status = this.getLiveChatStatus();
            $badge
                .removeClass('wi-live-qa-status-badge--off wi-live-qa-status-badge--on wi-live-qa-status-badge--onshow')
                .addClass('wi-live-qa-status-badge--' + status.state)
                .attr('title', status.tip)
                .css('background', status.bg)
                .find('span').first().text(this.wiDecodeChatStatusLabel(status.label));
        }

        syncLiveQaToggleButtonState(visible) {
            const $btn = $('#wi-live-qa-toggle-btn');
            if (!$btn.length) {
                return;
            }
            const t = window.WEBINARIGNITION?.translations || {};
            const onTxt = t.live_room_chat_on || 'Chat: on';
            const offTxt = t.live_room_chat_off || 'Chat: off';
            $btn.toggleClass('active', !!visible)
                .attr('aria-pressed', visible ? 'true' : 'false')
                .css('background', visible ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.45)')
                .find('span').text(visible ? onTxt : offTxt);
        }

        liveQaSidebarIsVisible() {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if ($qaLis.length) {
                return !$qaLis.first().hasClass('wi-qa-tab-hidden');
            }
            const $hcrSidebar = $('.wi-hcr__sidebar');
            if ($hcrSidebar.length) {
                if ($hcrSidebar.hasClass('wi-hcr__sidebar--qa-hidden')) {
                    return false;
                }
                const hcr = window.WI_HCR || {};
                if (hcr.qa_visible !== undefined && String(hcr.qa_visible) !== '') {
                    return String(hcr.qa_visible) === '1';
                }
            }
            const w = window.WEBINARIGNITION || {};
            if (w.wi_live_qa_visibility_set === '1') {
                return w.wi_live_qa_visible === '1';
            }
            return false;
        }

        toggleLiveQaSidebarVisibility() {
            if (this.pendingLiveQaToggle) {
                return;
            }
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                return;
            }
            this.pendingLiveQaToggle = true;
            const nowHidden = $qaLis.first().hasClass('wi-qa-tab-hidden');
            this.applyLiveQaSidebarVisibility(nowHidden, true);
            this.persistLiveQaSidebarVisibility(nowHidden);
        }

        applyLiveQaSidebarVisibility(visible, forceActivate) {
            const $qaLis = $('#webinarTabs li.wi-live-qa-sidebar');
            if (!$qaLis.length) {
                this.syncLiveQaToggleButtonState(false);
                return;
            }
            visible = !!visible;
            if (visible) {
                $qaLis.removeClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('wi-qa-tab-hidden');
                    }
                });
                $('#webinarSidebar').addClass('wi-col-lg-3').removeClass('wi-hcr-sidebar-empty');
                $('#webinarVideo').addClass('wi-col-lg-9');
                $('.sidebar-toggle-container').addClass('sidebar-visible');
                const $activeVisibleTab = $('#webinarTabs li:visible a.active').filter(function () {
                    return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
                }).first();
                const $qaLink = $qaLis.first().find('a[data-toggle="tab"]').first();
                if ($qaLink.length && (forceActivate || !$activeVisibleTab.length)) {
                    if (typeof $qaLink.tab === 'function') {
                        $qaLink.tab('show');
                    } else {
                        this.activateSidebarTabLink($qaLink);
                    }
                    this.recordAdminActivation($qaLink.attr('href') || $qaLink.attr('aria-controls') || '');
                    this.enforceSingleSidebarTabPane($qaLink);
                }
                this.syncSidebarToggleArrowState();
            } else {
                $qaLis.addClass('wi-qa-tab-hidden');
                $qaLis.each(function () {
                    const href = $(this).find('a[data-toggle="tab"]').attr('href');
                    if (href) {
                        $(href).removeClass('active show').addClass('wi-qa-tab-hidden');
                    }
                    $(this).find('a[data-toggle="tab"]').removeClass('active').attr('aria-selected', 'false');
                });
                const $visibleTabs = $('#webinarTabs li').filter(function () {
                    return !$(this).hasClass('wi-qa-tab-hidden') && $(this).is(':visible');
                });
                if (!$visibleTabs.length) {
                    $('#webinarVideo').removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
                    $('#webinarSidebar').removeClass('wi-col-lg-3').addClass('wi-hcr-sidebar-empty');
                    $('.sidebar-toggle-container').removeClass('sidebar-visible');
                    this.syncSidebarToggleArrowState();
                }
                /* After Q&A is hidden, never leave the sidebar with zero active tabs
                   (re-clicking Q&A here was removed then stripped — empty pane). */
                this.ensureOneSidebarTabActive();
            }
            this.syncLiveQaToggleButtonState(visible);
            $(window).trigger('wi_webinar_refresh');
        }

        persistLiveQaSidebarVisibility(visible) {
            const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
            const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
            if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                return;
            }
            $.post(ajax, {
                action: 'webinarignition_live_qa_visibility',
                security: sec,
                id: this.settings.webinar.id,
                visible: visible ? '1' : '0'
            }).done((res) => {
                if (!res || !res.success) {
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    if (this.settings.showNotifications) {
                        this.showNotification('Failed to update chat state', 'error', 3000);
                    }
                    return;
                }
                this.refreshNodeRelayAdminHud();
            }).fail(() => {
                this.connectionState = 'failed';
                this.refreshNodeRelayAdminHud();
                if (this.settings.showNotifications) {
                    this.showNotification('Network error updating chat state', 'error', 3000);
                }
            }).always(() => {
                this.pendingLiveQaToggle = false;
                this.syncLiveQaToggleButtonState(this.liveQaSidebarIsVisible());
            });
        }

        detectIframeInCTA(cta) {
            // Check both showHTML (for active CTAs) and response (for inactive CTAs)
            const htmlContent = cta.showHTML || cta.response || '';

            // Return false if no content
            if (!htmlContent || !htmlContent.trim()) {
                return false;
            }

            // Direct HTML iframe/embed detection
            const hasDirectIframe =
                /<iframe[\s>]/i.test(htmlContent) ||          // iframe tags
                /<embed[\s>]/i.test(htmlContent) ||           // embed tags  
                /<object[\s>]/i.test(htmlContent);            // object tags

            // Common embed platform detection
            const hasEmbedPlatform =
                /youtube\.com\/embed|youtube-nocookie\.com\/embed|youtu\.be/i.test(htmlContent) || // YouTube
                /player\.vimeo\.com\/video/i.test(htmlContent) ||                                  // Vimeo
                /wistia\.com\/embed/i.test(htmlContent) ||                                         // Wistia
                /loom\.com\/embed/i.test(htmlContent);                                             // Loom

            // WordPress shortcode detection (more specific patterns)
            const hasShortcode =
                /\[(youtube|vimeo|video|wpvideo|embed|iframe|wistia|loom|jwplayer|brightcove)\s[^\]]*\]/i.test(htmlContent) || // Specific shortcodes with attributes
                /\[advanced_iframe[^\]]*\]/i.test(htmlContent);                                                                   // Advanced iframe shortcode

            const result = hasDirectIframe || hasEmbedPlatform || hasShortcode;

            return result;
        }

        /**
         * Returns HTML for "Install Advanced Iframe" block when CTA content uses [advanced_iframe] shortcode but plugin is inactive.
         * Includes install link and refresh-after-activate message.
         */
        getInstallAdvancedIframeMarkup() {
            const url = this.settings.advancedIframeInstallUrl || (typeof window.WEBINARIGNITION !== 'undefined' && window.WEBINARIGNITION.advanced_iframe_install_url) || '';
            const text = this.settings.installAdvancedIframeText || (typeof window.WEBINARIGNITION !== 'undefined' && window.WEBINARIGNITION.install_advanced_iframe_text) || 'Install Advanced Iframe';
            const refreshMsg = 'After installing and activating, refresh this page to see your content.';
            const refreshBtn = 'Refresh page';
            if (!url) {
                return '<p class="wi-advanced-iframe-message">' + refreshMsg + '</p>';
            }
            return '<div class="wi-advanced-iframe-install-block">' +
                '<a href="' + url + '" target="_blank" rel="noopener noreferrer" class="wi-advanced-iframe-btn">' + text + '</a>' +
                '<p class="wi-advanced-iframe-refresh-msg">' + refreshMsg + '</p>' +
                '<button type="button" class="wi-advanced-iframe-refresh-btn">' + refreshBtn + '</button>' +
                '</div>';
        }

        updateCTAControls(liveCtas) {
            const toggleContainer = $('#cta-toggle-container');
            const currentStates = {};

            // Store current states for comparison
            toggleContainer.find('.cta-toggle').each(function () {
                const ctaId = $(this).data('cta-id');
                const toggleBtn = $(this).find('.toggle-btn');
                const tabText = toggleBtn.find('span').text().replace(/^\d+\.\s*/, ''); // Extract tab text without CTA ID
                currentStates[ctaId] = {
                    position: toggleBtn.data('position'),
                    active: toggleBtn.hasClass('active'),
                    tabText: tabText
                };
            });

            // Check if we need to update anything
            let needsUpdate = false;
            const ctaIds = Object.keys(liveCtas);

            for (const ctaId in liveCtas) {
                if (liveCtas.hasOwnProperty(ctaId)) {
                    const cta = liveCtas[ctaId];
                    const isActive = cta.air_toggle === "on";
                    const positionText = cta.cta_position === 'overlay' ? 'overlay' : 'sidebar';
                    const tabText = cta.tab_text || 'No tab found.';

                    if (!currentStates[ctaId] ||
                        currentStates[ctaId].position !== positionText ||
                        currentStates[ctaId].active !== isActive ||
                        currentStates[ctaId].tabText !== tabText) {
                        needsUpdate = true;
                        console.log(`CTA ${ctaId} needs update:`, {
                            position: currentStates[ctaId]?.position !== positionText,
                            active: currentStates[ctaId]?.active !== isActive,
                            tabText: currentStates[ctaId]?.tabText !== tabText,
                            oldTabText: currentStates[ctaId]?.tabText,
                            newTabText: tabText
                        });
                        break;
                    }
                }
            }

            // Only update if something changed
            if (!needsUpdate && ctaIds.length === Object.keys(currentStates).length) {
                return;
            }

            toggleContainer.empty();

            console.log("Live ctas: ", liveCtas);

            for (const ctaId in liveCtas) {
                if (liveCtas.hasOwnProperty(ctaId)) {
                    const cta = liveCtas[ctaId];
                    const isActive = cta.air_toggle === "on";
                    const isNonPremiumCTA = !this.settings.isPremium && ctaId !== "1";

                    const positionText = cta.cta_position === 'overlay' ? 'overlay' : 'sidebar';
                    const tab_text = cta.tab_text || 'No tab found.';
                    const positionIcon = this.getCtaPositionIconHtml(positionText);
                    const ctaIds = Object.keys(liveCtas);
                    const isLastCTA = ctaId === ctaIds[ctaIds.length - 1];
                    const hasIframe = this.detectIframeInCTA(cta);
                    // console.log("CTA ID: ", ctaIds);

                    // console.log("hasIframe: ", hasIframe);

                    const toggleButton = `
                        <div class="cta-toggle ${isNonPremiumCTA ? 'non-premium-cta' : ''}" data-cta-id="${ctaId}">
                            <button class="hide-show-cta-btn ${isNonPremiumCTA ? 'disabled-btn' : ''}" type="button" title="Hide/Show CTA" aria-label="Hide/Show CTA" style="display:inline-flex;align-items:center;justify-content:center;padding:4px;width:26px;height:26px;border:1px solid rgba(0,0,0,0.2);border-top-left-radius: 8px;border-bottom-left-radius: 8px;border-top-right-radius:0px;border-bottom-right-radius:0px; background:#fff;color:#111;cursor:${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};">
                                ${isActive ?
                            `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z" fill="currentColor"/>
                                    </svg>` :
                            `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                        <path d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.17 2.17C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15.02-.16c0-1.66-1.34-3-3-3l-.17.01z" fill="currentColor"/>
                                    </svg>`
                        }    
                            </button>
                            <button class="toggle-btn ${isActive ? 'active' : ''} ${isNonPremiumCTA ? 'disabled-btn' : ''}"
                                    style="padding: 5px 10px; background: ${isNonPremiumCTA ? '#ccc' : (isActive ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)')}; 
                                        color: white; border: none; border-top-left-radius: 0px;border-bottom-left-radius: 0px;${hasIframe ? 'border-top-right-radius:0px;border-bottom-right-radius:0px;' : 'border-top-right-radius:8px; border-bottom-right-radius:8px;'} cursor: ${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};" data-position="${positionText}" data-status="${isActive ? 'on' : 'off'}">
                                        <span>${ctaId}. ${tab_text}</span>${positionIcon}
                            </button>
                            ${hasIframe ? `
                                <button class="cta-reload-btn ${isNonPremiumCTA ? 'disabled-btn' : ''}" type="button" title="Reload iframe" aria-label="Reload iframe" style="display:inline-flex;align-items:center;justify-content:center;padding:4px;width:26px;height:26px;border:1px solid rgba(0,0,0,0.2); border-top-right-radius: 8px;border-bottom-right-radius: 8px; border-top-left-radius: 0px; border-bottom-left-radius: 0px;background:#fff;color:#111;cursor:${isNonPremiumCTA ? 'not-allowed' : 'pointer'};opacity:${isNonPremiumCTA ? '0.5' : '1'};">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <polyline points="23 4 23 10 17 10"></polyline>
                                        <polyline points="1 20 1 14 7 14"></polyline>
                                        <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10"></path>
                                        <path d="M20.49 15a9 9 0 0 1-14.85 3.36L1 14"></path>
                                    </svg>
                                </button>` : ''}
                        </div>
                        ${!isLastCTA ? '<hr class="hr-line-on-off">' : ''}
                    `;

                    toggleContainer.append(toggleButton);
                }
            }
            this.mountLiveQaAdminToggle();
        }

        getCtaPositionIconHtml(position) {
            if (position === 'overlay') {
                return '<svg class="wi-cta-position-icon wi-cta-position-icon-overlay" aria-label="Overlay" role="img" width="15" height="15" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-left:6px;vertical-align:-2px;display:inline-block;">' +
                    '<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/>' +
                    '<rect x="7" y="9" width="10" height="6" rx="1" fill="currentColor" opacity="0.85"/>' +
                    '</svg>';
            }

            return '<svg class="wi-cta-position-icon wi-cta-position-icon-sidebar" aria-label="Sidebar" role="img" width="15" height="15" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" style="margin-left:6px;vertical-align:-2px;display:inline-block;">' +
                '<rect x="3" y="5" width="18" height="14" rx="2" stroke="currentColor" stroke-width="2"/>' +
                '<path d="M15 5v14" stroke="currentColor" stroke-width="2"/>' +
                '<rect x="16.5" y="7.5" width="2.5" height="9" rx="0.8" fill="currentColor" opacity="0.85"/>' +
                '</svg>';
        }

        // startPolling() {
        //     this.pollWebinarStatus({
        //         data: {
        //             action: 'webinarignition_broadcast_msg_poll_callback',
        //             security: this.settings.nonce,
        //             id: this.settings.webinar.id,
        //             lead_id: this.settings.lead_id, 
        //             ip: this.settings.ip,
        //             isPreview: this.settings.isPreview
        //         }
        //     });
        // }

        // pollWebinarStatus(options) {
        //     const settings = $.extend({
        //         method: 'GET',
        //         dataType: 'json',
        //         interval: 1000,
        //         data: {},
        //         url: ajaxurl
        //     }, options);

        //     const poll = () => {
        //         $.ajax({
        //             url: settings.url,
        //             method: settings.method,
        //             dataType: settings.dataType,
        //             data: settings.data,
        //             success: (jsonString) => {
        //                 this.handlePollResponse(jsonString);
        //                 setTimeout(poll, settings.interval);
        //             },
        //             error: (xhr, status, error) => {
        //                 console.error("Error in AJAX request: ", status, error);
        //                 setTimeout(poll, settings.interval);
        //             }
        //         });
        //     };

        //     poll();
        // }

        /**
         * Socket payloads may use webinar_id and/or id (e.g. webinarID-12).
         */
        expectedSiteKey() {
            const c = window.WEBINARIGNITION || {};
            return String(c.siteKey || c.site_key || '');
        }

        socketPayloadMatchesThisWebinar(data) {
            if (!data || typeof data !== 'object') {
                return false;
            }
            const cur = String(this.settings.webinar && this.settings.webinar.id !== undefined && this.settings.webinar.id !== null
                ? this.settings.webinar.id
                : '');
            if (!cur || cur === 'undefined') {
                return false;
            }
            const expectedSk = this.expectedSiteKey();
            if (expectedSk && data.site_key !== undefined && String(data.site_key) !== expectedSk) {
                return false;
            }
            if (data.webinar_id !== undefined && String(data.webinar_id) === cur) {
                return true;
            }
            if (data.id !== undefined && data.id !== null) {
                const s = String(data.id);
                const m = /^webinarID-(\d+)$/i.exec(s);
                if (m && m[1] === cur) {
                    return true;
                }
                if (s === cur) {
                    return true;
                }
            }
            return false;
        }

        socketPayloadHasWebinarScope(data) {
            return !!(data && typeof data === 'object' && (data.webinar_id !== undefined || data.id !== undefined));
        }

        normalizeSocketPayload(data) {
            if (!data || typeof data !== 'object') {
                return data;
            }
            if (data.data && typeof data.data === 'object') {
                return $.extend({}, data, data.data, data.data.data && typeof data.data.data === 'object' ? data.data.data : {});
            }
            return data;
        }

        getMasterSwitchStatusFromPayload(data) {
            if (!data || typeof data !== 'object') {
                return '';
            }
            return String(data.webinar_switch_status || data.webinar_switch || data.status || '').toLowerCase();
        }

        isMasterSwitchPayload(data) {
            const action = String((data && (data.action || data.kind)) || '').toLowerCase();
            return action === 'webinar_status_updated' || action === 'master_switch_status_updated' || !!this.getMasterSwitchStatusFromPayload(data);
        }

        isAdminLiveRoom() {
            const el = document.getElementById('is-user-admin');
            return !!(el && el.value === '1');
        }

        buildMasterSwitchRedirectUrl(status) {
            const normalized = String(status || '').toLowerCase();
            const current = new URL(window.location.href);
            const params = current.searchParams;
            params.delete('live');
            params.delete('replay');
            params.delete('countdown');
            params.delete('confirmed');
            params.delete('watch_type');
            params.set('webinar', '');
            if (normalized === 'live') {
                params.set('live', '');
                params.set('watch_type', 'live');
            } else if (normalized === 'replay') {
                params.set('replay', '');
            } else if (normalized === 'countdown') {
                params.set('countdown', '');
            }
            return current.toString();
        }

		wiCtaShouldDeferMasterSwitchToTyWait() {
			var wd = window.webinarData;
			if (wd && String(wd.currentPage || '') === 'thank_you') {
				return true;
			}
			var qs = window.location.search || '';
			var hcLiveTy = /[?&]live(?:=1)?(?:&|$)/i.test(qs) && /[?&]webinar(?:=1)?(?:&|$)/i.test(qs);
			if (hcLiveTy && document.getElementById('webinarBTNNN')) {
				return true;
			}
			if (document.getElementById('webinarBTNNN') && document.querySelector('.page-thankyou_cp, .wi-ty-countdown-host')) {
				return true;
			}
			return false;
		}

        handleMasterSwitchPayload(data) {
            if (this.wiCtaShouldDeferMasterSwitchToTyWait()) {
                return false;
            }
            if (!this.socketPayloadMatchesThisWebinar(data)) {
                return false;
            }
            if (!this.isMasterSwitchPayload(data)) {
                return false;
            }
            const status = this.getMasterSwitchStatusFromPayload(data);
            if (!status) {
                return false;
            }
            window.WEBINARIGNITION = window.WEBINARIGNITION || {};
            window.WEBINARIGNITION.webinar_switch_status = status;
            this.updateMasterSwitchAdminDropdown(status);
            if (!this.isAdminLiveRoom()) {
                const currentLive = new URLSearchParams(window.location.search).has('live');
                const masterUrls = window.WEBINARIGNITION && window.WEBINARIGNITION.masterSwitchUrls;
                const targetUrl = (masterUrls && masterUrls[status]) || this.buildMasterSwitchRedirectUrl(status);
                if (status === 'live' && currentLive) {
                    try {
                        const u = new URL(window.location.href);
                        u.searchParams.set('wi_ms', String(Date.now()));
                        window.location.replace(u.toString());
                    } catch (eMsCta) {
                        window.location.reload();
                    }
                } else if (status !== 'live' || !currentLive) {
                    window.location.href = targetUrl;
                }
            }
            return true;
        }

        startMasterSwitchFallbackPolling() {
            if (this.masterSwitchFallbackInterval || this.isAdminLiveRoom()) {
                return;
            }
            this.masterSwitchFallbackInterval = setInterval(() => {
                const ajax = window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url;
                const sec = window.WEBINARIGNITION && window.WEBINARIGNITION.nonce;
                if (!ajax || !sec || !this.settings.webinar || !this.settings.webinar.id) {
                    return;
                }
                $.post(ajax, {
                    action: 'webinarignition_get_master_switch_status',
                    security: sec,
                    id: this.settings.webinar.id
                }).done((res) => {
                    if (res && res.webinar_switch_status) {
                        this.handleMasterSwitchPayload({
                            webinar_id: String(this.settings.webinar.id),
                            webinar_switch_status: res.webinar_switch_status
                        });
                    }
                });
            }, 8000);
        }

        stopMasterSwitchFallbackPolling() {
            if (this.masterSwitchFallbackInterval) {
                clearInterval(this.masterSwitchFallbackInterval);
                this.masterSwitchFallbackInterval = null;
            }
        }

        applyLiveQaVisibilityFromPayload(data) {
            if (data && data.live_qa_visible !== undefined) {
                const visible = data.live_qa_visible === true || data.live_qa_visible === 1 || data.live_qa_visible === '1';
                if (window.WEBINARIGNITION) {
                    window.WEBINARIGNITION.wi_live_qa_visibility_set = '1';
                    window.WEBINARIGNITION.wi_live_qa_visible = visible ? '1' : '0';
                }
                // When the host turns room chat/Q&A on, participants must land on the Q&A tab too
                // (admin toggle uses forceActivate). Only force-activate on false→true transitions so
                // routine polling with chat already on does not steal focus from CTAs.
                const wasVisible = this.liveQaSidebarIsVisible();
                const forceActivate = !!visible && !wasVisible;
                this.applyLiveQaSidebarVisibility(visible, forceActivate);
                return true;
            }
            return false;
        }

        shouldShowSocketAdminToast() {
            if (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_socket_cta_toast_admin === '1') {
                return true;
            }
            const el = document.getElementById('is-user-admin');
            return !!(el && el.value === '1');
        }

        joinWebinarRoom() {
            if (!this.socket || !this.settings.webinar || !this.settings.webinar.id) {
                return;
            }
            const payload = { webinar_id: this.settings.webinar.id };
            const sk = this.expectedSiteKey();
            if (sk) {
                payload.site_key = sk;
            }
            this.socket.emit('join_webinar', payload);
        }

        emitSocketAuthenticate() {
            if (!this.socket) {
                return;
            }
            const isAdmin = this.shouldShowSocketAdminToast();
            const auth = {
                webinar_id: this.settings.webinar.id,
                nonce: this.settings.nonce,
                user_role: isAdmin ? 'admin' : 'viewer',
            };
            const sk = this.expectedSiteKey();
            if (sk) {
                auth.site_key = sk;
            }
            this.socket.emit('authenticate', auth);
        }


        getPresenceRestUrl(webinarId) {
            const w = window.WEBINARIGNITION || {};
            if (w.wi_presence_rest_url) {
                return String(w.wi_presence_rest_url);
            }
            const origin = window.location.origin || '';
            const sk = this.expectedSiteKey();
            let url = origin + '/wp-json/wi/v1/presence?webinar_id=' + encodeURIComponent(webinarId);
            if (sk) {
                url += '&site_key=' + encodeURIComponent(sk);
            }
            return url;
        }

        applyViewerCountFromPresence(data) {
            if (!data) {
                return;
            }
            let viewers = null;
            if (typeof data.viewers === 'number') {
                viewers = Math.max(0, data.viewers);
            } else if (typeof data.count === 'number') {
                viewers = Math.max(0, data.count - 1);
            }
            if (viewers === null) {
                return;
            }
            const el = document.getElementById('wi-viewer-num');
            if (el) {
                el.textContent = String(viewers);
            }
        }

        startPresenceCounter() {
            if (!this.shouldShowSocketAdminToast()) {
                return;
            }
            if (!document.getElementById('wi-live-viewer-count')) {
                return;
            }
            const webinarId = this.settings.webinar && this.settings.webinar.id;
            if (!webinarId) {
                return;
            }
            if (this._presenceInterval) {
                clearInterval(this._presenceInterval);
                this._presenceInterval = null;
            }
            const update = () => {
                const url = this.getPresenceRestUrl(webinarId);
                fetch(url, { credentials: 'same-origin' })
                    .then((r) => (r.ok ? r.json() : null))
                    .then((data) => this.applyViewerCountFromPresence(data))
                    .catch(() => {});
            };
            update();
            this._presenceInterval = setInterval(update, 15000);
        }

        startSocketConnection() {
            // Check if socket.io is available and enabled
            console.log('Starting socket connection');
            console.log('Socket.io available:', typeof io !== 'undefined');
            console.log('Socket.io enabled:', this.settings.socketEnabled);
            // // Check if third party server is enabled
            // if (window.WEBINARIGNITION?.enable_third_party_server === 1) {
            //     console.log('Third party server is enabled, using socket connection');
            // } else {
            //     console.log('Third party server is disabled, falling back to polling');
            //     this.fallbackToPolling();
            //     return;
            // }

            if (typeof io === 'undefined' || !this.settings.socketEnabled) {
                console.warn('Socket.io not available or disabled, falling back to polling');
                this.fallbackToPolling();
                this.startMasterSwitchFallbackPolling();
                return;
            }

            try {
                const rawBase = (window.WEBINARIGNITION && window.WEBINARIGNITION.node_socket_base_url)
                    ? String(window.WEBINARIGNITION.node_socket_base_url)
                    : 'https://nodejs-small-wildflower-8030.fly.dev/';
                const socketUrl = rawBase.endsWith('/') ? rawBase : (rawBase + '/');
                console.log('Socket URL:', socketUrl);

                // Socket.io connection with proper configuration
                var socketToken = (window.WEBINARIGNITION && window.WEBINARIGNITION.node_socket_token) || '';
                this.socket = io(socketUrl, {
                    transports: ['websocket', 'polling'],
                    upgrade: true,
                    rememberUpgrade: true,
                    timeout: 20000,
                    forceNew: false,
                    reconnection: true,
                    reconnectionAttempts: 5,
                    reconnectionDelay: 1000,
                    reconnectionDelayMax: 5000,
                    maxReconnectionAttempts: 5,
                    auth: socketToken ? { token: socketToken } : {}
                });

                // Connection state management
                this.connectionState = 'connecting';
                this.reconnectAttempts = 0;
                this.maxReconnectAttempts = 5;

                this.socket.on('connect', () => {
                    console.log('Socket.io connected for real-time CTA updates');
                    this.connectionState = 'connected';
                    this.reconnectAttempts = 0;
                    this.stopPolling();
                    this.stopMasterSwitchFallbackPolling();

                    // Clear any existing connection timeout
                    if (this.connectionTimeout) {
                        clearTimeout(this.connectionTimeout);
                        this.connectionTimeout = null;
                    }

                    // Authenticate (no lead identifiers — refetch stays on WordPress).
                    this.emitSocketAuthenticate();
                    // Some relay builds do not emit an authenticated ack; join now as a
                    // compatibility fallback and join again on authenticated below.
                    this.joinWebinarRoom();
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('authenticated', (data) => {
                    console.log('Socket authentication successful');
                    this.connectionState = 'authenticated';
                    this.stopPolling();
                    // Join the specific webinar room
                    this.joinWebinarRoom();
                    this.recordInboundFromNode();
                });

                this.socket.on('authentication_failed', (error) => {
                    console.error('Socket authentication failed:', error);
                    this.socket.disconnect();
                    this.refreshNodeRelayAdminHud();
                    // this.fallbackToPolling();
                });

                // Listen for CTA updates from the Socket.io server
                this.socket.on('cta_updated', (data) => {
                    console.log('CTA Updated via Socket.io:', data);
                    if (data && data.hash) {
                        this.lastKnownHash = data.hash;
                    }
                    const payload = this.normalizeSocketPayload(data);
                    const hasScope = this.socketPayloadHasWebinarScope(payload);
                    if (hasScope && !this.socketPayloadMatchesThisWebinar(payload)) {
                        return;
                    }
                    const handledMasterSwitch = this.handleMasterSwitchPayload(payload);
                    const handledLiveQa = this.applyLiveQaVisibilityFromPayload(payload);
                    const handledLanguageSwitch = this.apply100msLanguageSwitchFromPayload(payload);
                    if (!hasScope) {
                        // Legacy broadcast without webinar id: refetch from WordPress for this page only.
                        this.fetchLatestCTAs({ force: true, reason: 'legacy-socket-broadcast' });
                        this.recordInboundFromNode();
                        return;
                    }

                    // Handle the CTA update data
                    if (payload && payload.ctas) {
                        this.handleCTAsUpdate(payload.ctas);
                        this.activateLatestVisibleSidebarCTA(payload.ctas);
                    } else if (payload && payload.live_ctas) {
                        // Handle different data structure
                        this.handleCTAsUpdate(payload.live_ctas);
                        this.activateLatestVisibleSidebarCTA(payload.live_ctas);
                    } else if (!handledLiveQa && !handledMasterSwitch && !handledLanguageSwitch) {
                        // If no CTA data, fetch fresh data
                        this.fetchLatestCTAs({ force: true, reason: 'socket-missing-cta-data' });
                    }

                    this.recordInboundFromNode();
                });

                this.socket.on('questions_refresh', (data) => {
                    const payload = this.normalizeSocketPayload(data);
                    if (!this.socketPayloadHasWebinarScope(payload) || !this.socketPayloadMatchesThisWebinar(payload)) {
                        return;
                    }
                    this.handleMasterSwitchPayload(payload);
                    this.applyLiveQaVisibilityFromPayload(payload);
                    this.apply100msLanguageSwitchFromPayload(payload);
                    try {
                        $(document.body).trigger('wi_node_questions_tick', [payload]);
                    } catch (e) {
                        console.warn('questions_refresh handler', e);
                    }
                    this.recordInboundFromNode();
                });

                this.socket.on('cta_toggle_changed', (data) => {
                    console.log('CTA toggle changed:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    this.handleCTAToggleChange(data.cta_id, data.new_state, data);
                    this.recordInboundFromNode();
                });

                // Listen for general webinar updates
                this.socket.on('webinar_updated', (data) => {
                    console.log('Webinar updated via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (data.live_ctas) {
                        this.handleCTAsUpdate(data.live_ctas);
                    }
                    this.recordInboundFromNode();
                });

                // Listen for specific CTA changes
                this.socket.on('cta_added', (data) => {
                    console.log('CTA added via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (this.shouldShowSocketAdminToast()) {
                        this.showNotification('New CTA added!', 'success', 2000);
                    }
                    this.fetchLatestCTAs({ force: true, reason: 'socket-cta-added' }); // Fetch fresh data
                    this.recordInboundFromNode();
                });

                this.socket.on('cta_removed', (data) => {
                    console.log('CTA removed via Socket.io:', data);
                    if (!this.socketPayloadHasWebinarScope(data) || !this.socketPayloadMatchesThisWebinar(data)) {
                        return;
                    }
                    if (this.shouldShowSocketAdminToast()) {
                        this.showNotification('CTA removed!', 'info', 2000);
                    }
                    this.fetchLatestCTAs({ force: true, reason: 'socket-cta-removed' }); // Fetch fresh data
                    this.recordInboundFromNode();
                });

                this.socket.on('webinar_closed', () => {
                    console.log('Webinar closed via Socket.io');
                    window.location.reload();
                });

                this.socket.on('reconnect_attempt', (attemptNumber) => {
                    console.log(`Attempting to reconnect Socket.io... (attempt ${attemptNumber})`);
                    this.connectionState = 'reconnecting';
                    this.reconnectAttempts = attemptNumber;
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('reconnect', (attemptNumber) => {
                    console.log(`Socket.io reconnected after ${attemptNumber} attempts`);
                    this.connectionState = 'connected';
                    this.reconnectAttempts = 0;
                    this.stopPolling();
                    this.stopMasterSwitchFallbackPolling();

                    // Re-authenticate and re-join rooms
                    this.emitSocketAuthenticate();
                    this.joinWebinarRoom();
                    this.refreshNodeRelayAdminHud();
                });

                this.socket.on('reconnect_failed', () => {
                    console.error('Socket.io reconnection failed after maximum attempts');
                    this.connectionState = 'failed';
                    this.refreshNodeRelayAdminHud();
                    this.fallbackToPolling();
                    this.startMasterSwitchFallbackPolling();
                });

                this.socket.on('disconnect', (reason) => {
                    console.log('Socket.io disconnected:', reason);
                    this.connectionState = 'disconnected';
                    this.refreshNodeRelayAdminHud();

                    if (reason === 'io server disconnect') {
                        // Server forced disconnect, may need to reauthenticate
                        this.socket.connect();
                    } else if (reason === 'io client disconnect') {
                        // Client initiated disconnect, don't reconnect
                        return;
                    }
                });

                this.socket.on('error', (error) => {
                    console.error('Socket.io error:', error);
                });

                // Fall back if the browser cannot establish the socket even though WordPress saw Node as healthy.
                this.connectionTimeout = setTimeout(() => {
                    if (this.connectionState !== 'connected' && this.connectionState !== 'authenticated') {
                        this.fallbackToPolling();
                    }
                }, 10000);

            } catch (error) {
                console.error('Socket.io initialization failed:', error);
                // this.fallbackToPolling();
            }
        }

        // Handle CTA updates from Socket.io
        handleCTAsUpdate(liveCtas) {
            liveCtas = this.mergePollLiveCtasForFreshToggles(liveCtas);
            this.syncCtaBarFromRemote(liveCtas, { source: 'socket' });

            const ctaIdsToUpdate = new Set();
            const currentCTAs = {};

            for (const ctaId in liveCtas) {
                currentCTAs[ctaId] = true;
                const cta = liveCtas[ctaId];
                const storedHash = this.getCTAHash(ctaId);
                const currentHash = cta.hash;

                if (!storedHash || storedHash !== currentHash) {
                    ctaIdsToUpdate.add(ctaId);
                    this.setCTAHash(ctaId, currentHash);
                }
            }

            // Remove CTAs that are no longer in the response
            for (const displayedId in this.displayedCTAs) {
                if (!currentCTAs[displayedId]) {
                    this.removeCTA(displayedId);
                    delete this.displayedCTAs[displayedId];
                    this.removeCTAHash(displayedId);
                }
            }

            // Process each CTA
            if (Object.keys(liveCtas).length > 0) {
                for (const ctaId in liveCtas) {
                    if (liveCtas.hasOwnProperty(ctaId)) {
                        this.displayedCTAs[ctaId] = true;
                        const cta = liveCtas[ctaId];

                        if (cta.cta_position === 'overlay') {
                            this.handleOverlayCTA(ctaId, cta, ctaIdsToUpdate);
                        } else if (cta.cta_position === 'outer') {
                            this.handleOuterCTA(ctaId, cta, ctaIdsToUpdate);
                        }
                    }
                }
            } else {
                this.handleNoCTAs();
            }
        }

        // Show notification to user
        showNotification(message, type = 'info', duration = 3000) {
            if (!this.shouldShowSocketAdminToast()) {
                return;
            }

            // Remove any existing notifications
            $('.wi-socket-notification').remove();

            const notificationClass = type === 'error' ? 'wi-notification-error' :
                type === 'success' ? 'wi-notification-success' :
                    'wi-notification-info';

            const notification = $(`
                <div class="wi-socket-notification ${notificationClass}" style="
                    position: fixed;
                    top: 20px;
                    right: 20px;
                    background: ${type === 'error' ? '#f44336' : type === 'success' ? '#4caf50' : '#2196f3'};
                    color: white;
                    padding: 12px 20px;
                    border-radius: 4px;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.2);
                    z-index: 10000;
                    font-size: 14px;
                    max-width: 300px;
                    word-wrap: break-word;
                ">
                    ${message}
                </div>
            `);

            $('body').append(notification);

            // Auto-remove after duration
            setTimeout(() => {
                notification.fadeOut(300, () => {
                    notification.remove();
                });
            }, duration);
        }

        // Fallback to polling when socket.io fails
        fallbackToPolling() {
            console.log('Falling back to polling mechanism');
            this.connectionState = 'polling';

            // Disconnect socket if connected
            if (this.socket) {
                this.socket.disconnect();
                this.socket = null;
            }

            // Clear socket timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }

            // Start polling only as a non-Node fallback. Keep it slow enough to protect WordPress.
            this.startPolling();
            this.refreshNodeRelayAdminHud();
            this.startPresenceCounter();
        }

        // Start polling mechanism
        startPolling() {
            if (this.pollingInterval) {
                clearInterval(this.pollingInterval);
            }

            this.pollWebinarStatus({
                data: () => this.buildPollingPayload()
            });
        }

        buildPollingPayload() {
            const now = Date.now();
            const shouldTrackPresence = !this.lastPresencePollAt || (now - this.lastPresencePollAt) >= this.presencePollIntervalMs;
            if (shouldTrackPresence) {
                this.lastPresencePollAt = now;
            }
            return {
                action: 'webinarignition_broadcast_msg_poll_callback',
                security: this.settings.nonce,
                id: this.settings.webinar.id,
                lead_id: this.settings.lead_id,
                ip: this.settings.ip,
                isPreview: this.settings.isPreview,
                host_preview_key: this.settings.host_preview_key || '',
                track_presence: shouldTrackPresence ? '1' : '0'
            };
        }

        // Get current connection status
        getConnectionStatus() {
            return {
                state: this.connectionState,
                isConnected: this.connectionState === 'connected' || this.connectionState === 'authenticated',
                isPolling: this.connectionState === 'polling',
                reconnectAttempts: this.reconnectAttempts,
                hasSocket: this.socket !== null
            };
        }

        // Poll webinar status
        pollWebinarStatus(options) {
            const serverSafeInterval = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_safe_poll_interval_ms) || 30000;
            const baseInterval = this.isNodeRelayPushEnabled()
                ? Math.max(serverSafeInterval, parseInt(this.settings.fallbackPollingInterval, 10) || serverSafeInterval)
                : Math.max(4000, parseInt(this.settings.pollingInterval, 10) || 4000);

            const settings = $.extend({
                method: 'GET',
                dataType: 'json',
                interval: baseInterval,
                data: {},
                url: ajaxurl
            }, options);

            this._pollBackoffFactor = 1;

            const poll = () => {
                if (this.isNodeRelayHealthy()) {
                    this.stopPolling();
                    return;
                }

                const webinarId = this.settings.webinar && this.settings.webinar.id;
                if (webinarId && this.lastKnownHash) {
                    $.ajax({
                        url: ajaxurl,
                        method: 'GET',
                        dataType: 'json',
                        data: { action: 'wi_poll_hash', id: webinarId },
                        success: (res) => {
                            const serverHash = (res && res.hash) || '';
                            if (serverHash && serverHash === this.lastKnownHash) {
                                this._pollBackoffFactor = Math.min(this._pollBackoffFactor * 1.5, 4);
                                const nextInterval = Math.round(settings.interval * this._pollBackoffFactor);
                                this.pollingInterval = setTimeout(poll, nextInterval);
                                return;
                            }
                            this.lastKnownHash = serverHash;
                            this._pollBackoffFactor = 1;
                            this._doFullPoll(settings, poll);
                        },
                        error: () => {
                            this._doFullPoll(settings, poll);
                        }
                    });
                } else {
                    this._doFullPoll(settings, poll);
                }
            };

            poll();
        }

        _doFullPoll(settings, nextPoll) {
            $.ajax({
                url: settings.url,
                method: settings.method,
                dataType: settings.dataType,
                data: (typeof settings.data === 'function') ? settings.data() : settings.data,
                success: (jsonString) => {
                    this.handlePollResponse(jsonString);
                    this.pollingInterval = setTimeout(nextPoll, settings.interval);
                },
                error: (xhr, status, error) => {
                    console.error("Error in AJAX polling request: ", status, error);
                    this.pollingInterval = setTimeout(nextPoll, settings.interval);
                }
            });
        }

        // Handle no CTAs scenario
        handleNoCTAs() {
            // Remove all CTAs
            for (const displayedId in this.displayedCTAs) {
                this.removeCTA(displayedId);
                delete this.displayedCTAs[displayedId];
                this.removeCTAHash(displayedId);
            }

            // Hide control bar if no CTAs
            $('#cta-controls-bar').hide();
        }

        // Fetch latest CTAs from server when Socket.io doesn't provide complete data
        fetchLatestCTAs(options) {
            options = options || {};
            if (this.isNodeRelayHealthy() && !options.force) {
                return;
            }
            console.log('Fetching latest CTAs from server...', options.reason || 'manual');

            $.ajax({
                url: ajaxurl,
                method: 'GET',
                dataType: 'json',
                data: {
                    action: 'webinarignition_broadcast_msg_poll_callback',
                    security: this.settings.nonce,
                    id: this.settings.webinar.id,
                    lead_id: this.settings.lead_id,
                    ip: this.settings.ip,
                    isPreview: this.settings.isPreview,
                    host_preview_key: this.settings.host_preview_key || ''
                },
                success: (response) => {
                    console.log('Latest CTAs fetched:', response);
                    this.handlePollResponse(response);
                },
                error: (xhr, status, error) => {
                    console.error('Error fetching latest CTAs:', error);
                    if (this.settings.showNotifications) {
                        this.showNotification('Failed to fetch latest CTAs', 'error', 3000);
                    }
                }
            });
        }

        // Cleanup method for proper resource management
        destroy() {
            console.log('Destroying WebinarCTAManager...');

            // Disconnect socket
            if (this.socket) {
                this.socket.disconnect();
                this.socket = null;
            }

            // Clear polling interval
            this.stopPolling();
            if (this.startupFetchTimer) {
                clearTimeout(this.startupFetchTimer);
                this.startupFetchTimer = null;
            }
            this.stopMasterSwitchFallbackPolling();

            // Clear connection timeout
            if (this.connectionTimeout) {
                clearTimeout(this.connectionTimeout);
                this.connectionTimeout = null;
            }

            // Remove event handlers
            this.removeEventHandlers();

            // Clean up displayed CTAs
            for (const displayedId in this.displayedCTAs) {
                this.removeCTA(displayedId);
                this.removeCTAHash(displayedId);
            }

            // Clean up main hash
            this.removeMainHash();

            this.displayedCTAs = {};
            this.connectionState = 'disconnected';

            console.log('WebinarCTAManager destroyed');
        }

        // Handle individual CTA toggle changes
        handleCTAToggleChange(ctaId, newState, meta) {
            meta = meta || {};
            const key = String(ctaId);
            if (meta.origin_client_id && meta.origin_client_id === this.ctaClientId) {
                return;
            }
            if (this.recentLocalToggleAt[key] && (Date.now() - this.recentLocalToggleAt[key]) < this.ctaToggleGraceMs) {
                return;
            }
            if (meta.toggle_revision) {
                this.lastKnownToggleRevision = parseInt(meta.toggle_revision, 10) || this.lastKnownToggleRevision;
                this.localToggleRevision[key] = this.lastKnownToggleRevision;
            }
            this.applyCtaBarState(ctaId, newState, { syncOverlay: true, source: 'socket' });
        }




        handlePollResponse(jsonString) {
            if (this.wiCtaShouldDeferMasterSwitchToTyWait()) {
                return;
            }
            if (jsonString.hasOwnProperty('success') && jsonString.success === false &&
                jsonString.data.message === 'Invalid nonce' && $is_webinar_page) {
                location.reload();
                return;
            }

            const jsonobj = typeof jsonString === "string" ? JSON.parse(jsonString) : jsonString;

            console.log("jsonobj: ", jsonobj)

            if (jsonobj.webinar_closed === 'YES') {
                window.location.reload();
                return;
            }

            // Store main CTA hash if it exists
            if (jsonobj.hash) {
                sessionStorage.setItem('MainHash', jsonobj.hash);
            }

            this.applyLiveQaVisibilityFromPayload(jsonobj);
            this.apply100msLanguageSwitchFromPayload(jsonobj);
            let liveCtas = jsonobj.live_ctas || {};
            if (jsonobj.advanced_iframe_install_url) {
                this.settings.advancedIframeInstallUrl = jsonobj.advanced_iframe_install_url;
            }
            if (jsonobj.install_advanced_iframe_text) {
                this.settings.installAdvancedIframeText = jsonobj.install_advanced_iframe_text;
            }
            const pollRevision = jsonobj.toggle_revision ? parseInt(jsonobj.toggle_revision, 10) : 0;
            if (pollRevision) {
                this.lastKnownToggleRevision = Math.max(this.lastKnownToggleRevision || 0, pollRevision);
            }
            liveCtas = this.mergePollLiveCtasForFreshToggles(liveCtas);
            this.syncCtaBarFromRemote(liveCtas, { source: 'poll', toggle_revision: pollRevision });

            const ctaIdsToUpdate = new Set();
            const currentCTAs = {};

            for (const ctaId in liveCtas) {
                currentCTAs[ctaId] = true;
                const cta = liveCtas[ctaId];
                const storedHash = this.getCTAHash(ctaId);
                const currentHash = cta.hash;

                console.log(`CTA ${ctaId} Hash Check:`);
                console.log(`  - Stored hash: ${storedHash}`);
                console.log(`  - Current hash: ${currentHash}`);
                console.log(`  - Match: ${storedHash === currentHash}`);
                console.log(`  - air_toggle: ${cta.air_toggle}`);

                // Determine if update is needed
                let needsUpdate = false;
                let reason = '';

                if (currentHash) {
                    // CTA is ON (has a hash)
                    if (!storedHash || storedHash !== currentHash) {
                        needsUpdate = true;
                        reason = 'CTA is ON and hash changed or first load';
                    }
                    // Always update stored hash when CTA is ON
                    this.setCTAHash(ctaId, currentHash);
                } else if (storedHash) {
                    // CTA is OFF but had a hash (was previously ON) - needs to be hidden
                    needsUpdate = true;
                    reason = 'CTA was ON, now OFF - needs to be hidden';
                    // DON'T overwrite stored hash with undefined - preserve it for when CTA is turned back ON
                }
                // If both undefined (always OFF), don't add to update set

                if (needsUpdate) {
                    console.log(`  → Adding CTA ${ctaId} to update set (${reason})`);
                    ctaIdsToUpdate.add(ctaId);
                } else {
                    console.log(`  → CTA ${ctaId} no update needed (hash unchanged or always OFF)`);
                }
            }

            console.log('ctaIdsToUpdate:', ctaIdsToUpdate);

            // Remove CTAs that are no longer in the response
            for (const displayedId in this.displayedCTAs) {
                if (!currentCTAs[displayedId]) {
                    this.removeCTA(displayedId);
                    delete this.displayedCTAs[displayedId];
                    this.removeCTAHash(displayedId);
                }
            }

            // Process each CTA
            if (Object.keys(liveCtas).length > 0) {
                for (const ctaId in liveCtas) {
                    if (liveCtas.hasOwnProperty(ctaId)) {
                        this.displayedCTAs[ctaId] = true;
                        const cta = liveCtas[ctaId];

                        if (cta.cta_position === 'overlay') {
                            this.handleOverlayCTA(ctaId, cta, ctaIdsToUpdate);
                            console.log("handle overlay cta overlay CTA !");
                        } else if (cta.cta_position === 'outer') {
                            this.handleOuterCTA(ctaId, cta, ctaIdsToUpdate);
                        }
                    }
                }
            } else {
                this.handleNoCTAs();
            }

            const $activeSidebarLink = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            }).first();
            if ($activeSidebarLink.length) {
                this.enforceSingleSidebarTabPane($activeSidebarLink);
            }
        }
        handleOuterCTA(ctaId, cta, ctaIdsToUpdate) {
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);

            // Check if CTA exists and if tab name has changed
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingTabName = existingTab.length ? existingTab.text().trim() : '';
            const newTabName = (cta.tab_text || 'No tab found.').trim();
            const tabNameChanged = existingTabName !== newTabName;

            // Only refresh content if CTA is in the update set (hash changed)
            // Tab name changes should not trigger content refresh
            if (ctaIdsToUpdate.has(ctaId)) {
                if (cta.air_toggle === "on") {
                    console.log("handle outer cta outer CTA on!!");
                    this.createOuterCTA(ctaId, cta, btnColorA);
                } else if (cta.air_toggle === "off") {
                    // Hide CTA but keep in DOM (toggle is off but CTA still in array)
                    this.hideOuterCTA(ctaId);
                }
            } else if (cta.air_toggle === "on") {
                // If no content update needed but tab name changed, update only the tab text
                if (tabNameChanged && existingTab.length) {
                    console.log(`Updating only tab name for CTA ${ctaId} without content refresh`);
                    existingTab.text(newTabName);
                }
                // Ensure CTA is visible without refreshing content
                this.showOuterCTA(ctaId);
            } else if (cta.air_toggle === "off") {
                // If no update needed but toggle is off, ensure it's hidden
                this.hideOuterCTA(ctaId);
            }
        }

        activateLatestVisibleSidebarCTA(liveCtas) {
            if ($('#is-user-admin').val() !== '1') {
                return;
            }
            if (!liveCtas || typeof liveCtas !== 'object') {
                return;
            }
            const activeOuterIds = Object.keys(liveCtas).filter((ctaId) => {
                const cta = liveCtas[ctaId];
                return cta && cta.air_toggle === 'on' && cta.cta_position === 'outer';
            });
            if (!activeOuterIds.length) {
                return;
            }
            if (Date.now() - this.lastAdminActivation.ts < 1500 && this.lastAdminActivation.href) {
                const $saved = this.getRememberedVisibleSidebarTab();
                if ($saved.length) {
                    $saved.trigger('click');
                    return;
                }
            }
            this.activateSidebarCTATab(activeOuterIds[activeOuterIds.length - 1]);
        }

        hideSidebarTabPaneEl(el) {
            if (!el) {
                return;
            }
            el.classList.remove('active', 'show');
            el.style.setProperty('display', 'none', 'important');
        }

        showSidebarTabPaneEl(el) {
            if (!el) {
                return;
            }
            el.style.removeProperty('display');
            el.classList.add('active', 'show');
        }

        deactivateAllSidebarTabPanes() {
            $('#webinarTabs .wi-nav-link').removeClass('active').attr('aria-selected', 'false');
            $('.wi-tab-content .wi-tab-pane').each((_, el) => {
                this.hideSidebarTabPaneEl(el);
            });
        }

        enforceSingleSidebarTabPane($activeLink) {
            if (!$activeLink || !$activeLink.length) {
                return;
            }
            const href = $activeLink.attr('href');
            const paneSel = (href && href.charAt(0) === '#') ? href : ('#' + ($activeLink.attr('aria-controls') || ''));
            if (!paneSel || paneSel === '#') {
                return;
            }
            const paneId = paneSel.charAt(0) === '#' ? paneSel.substring(1) : paneSel;
            $('.wi-tab-content .wi-tab-pane').each((_, el) => {
                if (el.id === paneId) {
                    this.showSidebarTabPaneEl(el);
                } else {
                    this.hideSidebarTabPaneEl(el);
                }
            });
        }

        activateSidebarTabLink($link) {
            if (!$link || !$link.length || !$link.closest('li').is(':visible') || $link.closest('li').hasClass('wi-qa-tab-hidden')) {
                return;
            }
            const href = $link.attr('href');
            const paneId = (href && href.charAt(0) === '#') ? href.substring(1) : ($link.attr('aria-controls') || '');
            if (!paneId || !document.getElementById(paneId)) {
                return;
            }
            this.deactivateAllSidebarTabPanes();
            $link.addClass('active').attr('aria-selected', 'true');
            const paneEl = document.getElementById(paneId);
            this.showSidebarTabPaneEl(paneEl);
            this.rememberActiveSidebarTab($link);
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        // Activate a sidebar CTA tab only when there is no better user-selected visible tab.
        activateSidebarCTATab(ctaId, options = {}) {
            const sidebar = $('#webinarSidebar');
            if (!sidebar.length || !sidebar.hasClass('wi-col-lg-3')) {
                return;
            }

            const tab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const content = $(`#tab-new-tab-content${ctaId}`);
            if (!tab.length || !content.length || !tab.closest('li').is(':visible')) {
                return;
            }

            const force = !!options.force;
            const $activeVisibleTab = $('#webinarTabs li:visible a.active').filter(function () {
                return !$(this).closest('li').hasClass('wi-qa-tab-hidden');
            }).first();

            if (!force && $activeVisibleTab.length && $activeVisibleTab.closest('li.wi-live-qa-sidebar').length) {
                this.rememberActiveSidebarTab($activeVisibleTab);
                this.enforceSingleSidebarTabPane($activeVisibleTab);
                return;
            }

            if (!force && $activeVisibleTab.length && !$activeVisibleTab.is(tab)) {
                this.rememberActiveSidebarTab($activeVisibleTab);
                this.enforceSingleSidebarTabPane($activeVisibleTab);
                return;
            }

            this.activateSidebarTabLink(tab);
        }
        createSidebarWithTabs(ctaId, cta, tabText, btnColorA) {
            if (!$('#webinarSidebar').length && $('#webinarVideo').length) {
                $('#webinarVideo').after(`
                    <aside id="webinarSidebar" class="wi-col-12 wi-col-lg-3">
                        <div class="wi-col-12">
                            <div id="webinarTabsContent">
                                <div class="webinarTabsContent-inner">
                                    <div class="wi-tab-content"></div>
                                </div>
                            </div>
                        </div>
                    </aside>
                `);
            }
            this.createNewTabs(ctaId, cta, tabText, btnColorA);
        }

        createNewTabs(ctaId, cta, tabText, btnColorA) {
            if ($("#webinarTabs").length) {
                this.updateExistingTabs(ctaId, cta, tabText, btnColorA);
                return;
            }

            const buttonHTML = this.buildTimedCtaButtonHtml(cta);

            const tabsHtml = `
                <ul class="wi-nav wi-nav-tabs wi-bg-light wi-px-1 wi-pt-1" id="webinarTabs" role="tablist" kt-hidden-height="48" style="">
                    <li class="wi-nav-item nav-item wi-cta-tab">
                        <a class="wi-nav-link nav-link active" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="true">
                            ${tabText}
                        </a>
                    </li>
                </ul>
            `;

            const sidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
            const tabsContentHtml = `
                <div class="wi-tab-pane active" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
                    <div class="timedUnderArea test-7 tabContented" id="orderBTNSidebar${ctaId}" style="margin: auto; width: 100%;">
                        <div class="orderBTNCopy">${sidebarContent}</div>
                        ${buttonHTML ? `<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>` : ''}
                    </div>
                </div>
            `;

            $('#webinarSidebar').addClass("wi-col-lg-3");
            $("#webinarVideo").addClass("wi-col-lg-9");
            $('#webinarSidebar .wi-col-12').prepend(tabsHtml);
            $('#webinarTabsContent .webinarTabsContent-inner .wi-tab-content').append(tabsContentHtml);

            if (!$('.sidebar-toggle-container').hasClass('sidebar-visible')) {
                $('.sidebar-toggle-container').addClass('sidebar-visible');
            }
        }
        createOuterCTA(ctaId, cta, btnColorA) {
            const tabText = cta.tab_text;

            // Hide overlay CTA if it exists
            $(`#overlayCta${ctaId}`).css('display', 'none');

            // Check if sidebar CTA already exists
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingContent = $(`#tab-new-tab-content${ctaId}`);

            if (existingTab.length && existingContent.length) {
                // CTA exists, update its content
                console.log(`Updating sidebar CTA ${ctaId} content via createOuterCTA`);
                existingTab.closest('.wi-nav-item').css('display', 'block');
                $('#webinarSidebar').addClass("wi-col-lg-3");
                $('#webinarVideo').addClass("wi-col-lg-9");

                // Update tab text
                if (existingTab.text() !== tabText) {
                    existingTab.text(tabText);
                }

                // Update the HTML content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const sidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).html(sidebarContent);

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                }

                // Activate the reloaded CTA tab if sidebar is visible
                this.activateSidebarCTATab(ctaId);
            } else {
                // CTA doesn't exist, create it
                if ($("#webinarSidebar").length) {
                    if ($("#webinarTabs").length) {
                        this.updateExistingTabs(ctaId, cta, tabText, btnColorA);
                    } else {
                        this.createNewTabs(ctaId, cta, tabText, btnColorA);
                    }
                } else {
                    this.createSidebarWithTabs(ctaId, cta, tabText, btnColorA);
                }
            }

            setTimeout(() => {
                if (typeof window.setWebinarPageDimensions === 'function') {
                    window.setWebinarPageDimensions();
                }
            }, 600);
        }

        updateExistingTabs(ctaId, cta, tabText, btnColorA) {
            $("#webinarVideo").addClass("wi-col-lg-9");
            $("#webinarSidebar").addClass("wi-col-lg-3");

            // Check if the tab already exists
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingNavItem = existingTab.closest('.wi-nav-item');
            const existingContent = $(`#tab-new-tab-content${ctaId}`);

            if (existingTab.length && existingNavItem.length && existingContent.length) {
                // CTA exists but might be hidden - show it and update content
                console.log(`Updating sidebar CTA ${ctaId} content via updateExistingTabs`);
                existingNavItem.css('display', 'block');

                // Update the tab text if it has changed
                if (existingTab.text() !== tabText) {
                    existingTab.text(tabText);
                }

                // Update the HTML content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const sidebarContentUpdate = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).html(sidebarContentUpdate);

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    // this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                }

                // Activate the reloaded CTA tab if sidebar is visible
                this.activateSidebarCTATab(ctaId);
            } else if (!$(`#tab-cta-sidebar-tab${ctaId}`).length) {
                // Create the new tab (this is first time creation)
                const newTab = `
                    <li class="wi-nav-item nav-item wi-cta-tab">
                        <a class="wi-nav-link nav-link active tab-new-tab-content-new" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="true">
                            ${tabText}
                        </a>
                    </li>
                `;
                $("#webinarTabs").prepend(newTab);

                // Remove 'active' class from other tabs
                $("#webinarTabs .wi-nav-link")
                    .not(`#tab-cta-sidebar-tab${ctaId}`)
                    .removeClass("active")
                    .attr("aria-selected", "false");

                // Remove 'active' class from other content divs
                $(".wi-tab-content .wi-tab-pane").removeClass("active show");

                // Append the new content (or show Install Advanced Iframe block when shortcode used but plugin inactive)
                const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                const newTabSidebarContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const newDiv = `
                    <div class="wi-tab-pane active tab-new-tab-content-new" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
                        <div class="timedUnderArea test-7 tabContented" id="orderBTNSidebar${ctaId}">
                            <div class="orderBTNCopy">${newTabSidebarContent}</div>
                            ${buttonHTML ? `<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>` : ''}
                        </div>
                    </div>
                `;
                $(".wi-tab-content").prepend(newDiv);

                // Remove any old internal reload buttons from CTA content (sidebar)
                $(`#tab-new-tab-content${ctaId} .orderBTNCopy .wi-iframe-reload-btn`).remove();

                if (cta.iframe_ver) {
                    // this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                }
            } else {
                // Update existing tab content (don't change active state)
                const existingTabName = $(`#tab-cta-sidebar-tab${ctaId}`).text();
                if (existingTabName !== cta.tab_text) {
                    $(`#tab-cta-sidebar-tab${ctaId}`).text(tabText);
                }

                // Always update the content when hash changes (or show Install Advanced Iframe block)
                const sidebarContentHash = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).html(sidebarContentHash);
                $("#webinarSidebar").addClass("wi-col-lg-3");

                // Update or remove button
                $(`#orderBTNAreaPanel${ctaId}`).remove();
                if (cta.button_url && cta.button_url.trim() !== '') {
                    const buttonHTML = this.buildTimedCtaButtonHtml(cta);
                    $(`#orderBTNSidebar${ctaId}`).append(`<div id="orderBTNAreaPanel${ctaId}">${buttonHTML}</div>`);
                }

                // Apply iframe version if present
                if (cta.iframe_ver) {
                    // this.applyIframeVersion(`#tab-new-tab-content${ctaId} .orderBTNCopy`, cta.iframe_ver);
                }

                // Activate the reloaded CTA tab if sidebar is visible
                this.activateSidebarCTATab(ctaId);
            }

            if (cta.hash) {
                this.setCTAHash(ctaId, cta.hash);
            }
        }
        createOverlayCTA(ctaId, cta, btnColorA) {
            if ($("#webinarTabs").length == 0) {
                $("#webinarVideo").removeClass("wi-col-lg-9");
                $("#webinarSidebar").removeClass("wi-col-12");
            }

            // Hide any existing sidebar/tab instance for this CTA when moving to overlay
            $(`#tab-cta-sidebar-tab${ctaId}`).closest('.wi-nav-item').css('display', 'none');
            $(`#tab-new-tab-content${ctaId}`).removeClass('active');

            // Check if overlay CTA already exists
            const existingOverlayCTA = $(`#overlayCta${ctaId}`);

            if (existingOverlayCTA.length) {
                // CTA exists, update its content
                console.log(`Updating overlay CTA ${ctaId} content`);
                existingOverlayCTA.css('display', 'block');

                // Update the HTML content only when it actually changed; iframe reloads use wi_ver.
                const overlayContent = cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '');
                const $copy = $(`#orderBTNCopy${ctaId}`);
                if ($copy.html() !== overlayContent) {
                    $copy.html(overlayContent);
                } else if (cta.iframe_ver) {
                    this.applyIframeVersion(`#orderBTNCopy${ctaId}`, cta.iframe_ver);
                }

                // Update or remove button only when markup changed.
                const buttonHTML = cta.button_url && cta.button_url.trim() !== '' ? this.buildTimedCtaButtonHtml(cta) : '';
                const $buttonArea = $(`#orderBTNArea${ctaId}`);
                if (buttonHTML) {
                    if ($buttonArea.length) {
                        if ($buttonArea.html() !== buttonHTML) {
                            $buttonArea.html(buttonHTML);
                        }
                    } else {
                        $(`#orderBTN${ctaId}`).append(`<div id="orderBTNArea${ctaId}">${buttonHTML}</div>`);
                    }
                } else {
                    $buttonArea.remove();
                }

            } else {
                // CTA doesn't exist, create it
                const buttonHTML = this.buildTimedCtaButtonHtml(cta);

                const overlayCTA = `
                    <div id="overlayCta${ctaId}">
                        <div class="cta-overlay-show-icon" data-cta-id="${ctaId}">
                            <svg fill="#000000" width="34px" height="33px" viewBox="0 0 64 64" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;">
                            <g id="eye">
                                    <path d="M32.513,13.926c10.574,0.15 19.141,9.894 23.487,18.074c0,0 -1.422,2.892 -2.856,4.895c-0.694,0.969 -1.424,1.913 -2.191,2.826c-0.547,0.65 -1.112,1.283 -1.698,1.898c-5.237,5.5 -12.758,9.603 -20.7,8.01c-8.823,-1.77 -15.732,-9.498 -20.058,-17.629c0,0 1.248,-2.964 2.69,-4.964c0.646,-0.897 1.324,-1.77 2.034,-2.617c0.544,-0.649 1.108,-1.282 1.691,-1.897c4.627,-4.876 10.564,-8.63 17.601,-8.596Zm-0.037,4c-5.89,-0.022 -10.788,3.267 -14.663,7.35c-0.527,0.555 -1.035,1.127 -1.527,1.713c-0.647,0.772 -1.265,1.569 -1.854,2.386c-0.544,0.755 -1.057,1.805 -1.451,2.59c3.773,6.468 9.286,12.323 16.361,13.742c6.563,1.317 12.688,-2.301 17.016,-6.846c0.529,-0.555 1.04,-1.128 1.534,-1.715c0.7,-0.833 1.366,-1.694 1.999,-2.579c0.557,-0.778 1.144,-1.767 1.588,-2.567c-3.943,-6.657 -10.651,-13.944 -19.003,-14.074Z"/>
                                    <path d="M32.158,23.948c4.425,0 8.018,3.593 8.018,8.017c0,4.425 -3.593,8.017 -8.018,8.017c-4.424,0 -8.017,-3.592 -8.017,-8.017c0,-4.424 3.593,-8.017 8.017,-8.017Zm0,4.009c2.213,0 4.009,1.796 4.009,4.008c0,2.213 -1.796,4.009 -4.009,4.009c-2.212,0 -4.008,-1.796 -4.008,-4.009c0,-2.212 1.796,-4.008 4.008,-4.008Z"/>
                            </g>
                        </svg>
                        </div>
                        <div class="timedUnderArea test-7 hippopotemus" id="orderBTN${ctaId}" style="width: ${cta.box_width === '100%' ? '97%' : cta.box_width}; display: none;margin:auto;">
                            <div class="cta-overlay-hide-icon" data-cta-id="${ctaId}">
                                <svg width="32px" height="32px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <path fill-rule="evenodd" clip-rule="evenodd" d="M3.61399 4.21063C3.17804 3.87156 2.54976 3.9501 2.21069 4.38604C1.87162 4.82199 1.95016 5.45027 2.38611 5.78934L4.66386 7.56093C3.78436 8.54531 3.03065 9.68043 2.41854 10.896L2.39686 10.9389C2.30554 11.1189 2.18764 11.3514 2.1349 11.6381C2.09295 11.8661 2.09295 12.1339 2.1349 12.3618C2.18764 12.6485 2.30554 12.881 2.39686 13.0611L2.41854 13.104C4.35823 16.956 7.71985 20 12.0001 20C14.2313 20 16.2129 19.1728 17.8736 17.8352L20.3861 19.7893C20.8221 20.1284 21.4503 20.0499 21.7894 19.6139C22.1285 19.178 22.0499 18.5497 21.614 18.2106L3.61399 4.21063ZM16.2411 16.5654L14.4434 15.1672C13.7676 15.6894 12.9201 16 12.0001 16C9.79092 16 8.00006 14.2091 8.00006 12C8.00006 11.4353 8.11706 10.898 8.32814 10.4109L6.24467 8.79044C5.46659 9.63971 4.77931 10.6547 4.20485 11.7955C4.17614 11.8525 4.15487 11.8948 4.13694 11.9316C4.12114 11.964 4.11132 11.9853 4.10491 12C4.11132 12.0147 4.12114 12.036 4.13694 12.0684C4.15487 12.1052 4.17614 12.1474 4.20485 12.2045C5.9597 15.6894 8.76726 18 12.0001 18C13.5314 18 14.9673 17.4815 16.2411 16.5654ZM10.0187 11.7258C10.0064 11.8154 10.0001 11.907 10.0001 12C10.0001 13.1046 10.8955 14 12.0001 14C12.2667 14 12.5212 13.9478 12.7538 13.8531L10.0187 11.7258Z" fill="#0F1729"/>
                                    <path d="M10.9506 8.13908L15.9995 12.0661C15.9999 12.0441 16.0001 12.022 16.0001 12C16.0001 9.79085 14.2092 7.99999 12.0001 7.99999C11.6369 7.99999 11.285 8.04838 10.9506 8.13908Z" fill="#0F1729"/>
                                    <path d="M19.7953 12.2045C19.4494 12.8913 19.0626 13.5326 18.6397 14.1195L20.2175 15.3467C20.7288 14.6456 21.1849 13.8917 21.5816 13.104L21.6033 13.0611C21.6946 12.881 21.8125 12.6485 21.8652 12.3618C21.9072 12.1339 21.9072 11.8661 21.8652 11.6381C21.8125 11.3514 21.6946 11.1189 21.6033 10.9389L21.5816 10.896C19.6419 7.04402 16.2803 3.99998 12.0001 3.99998C10.2848 3.99998 8.71714 4.48881 7.32934 5.32257L9.05854 6.66751C9.98229 6.23476 10.9696 5.99998 12.0001 5.99998C15.2329 5.99998 18.0404 8.31058 19.7953 11.7955C19.824 11.8525 19.8453 11.8948 19.8632 11.9316C19.879 11.964 19.8888 11.9853 19.8952 12C19.8888 12.0147 19.879 12.036 19.8632 12.0684C19.8453 12.1052 19.824 12.1474 19.7953 12.2045Z" fill="#0F1729"/>
                                </svg>
                            </div>
                            <div id="orderBTNCopy${ctaId}">${cta.show_install_advanced_iframe ? this.getInstallAdvancedIframeMarkup() : (cta.showHTML || '')}</div>
                            ${buttonHTML ? `<div id="orderBTNArea${ctaId}">${buttonHTML}</div>` : ''}
                        </div>
                    </div>
                `;

                let $overlayTarget = $('.webinarVideoCTA .ctaArea').first();
                if (!$overlayTarget.length) {
                    const $videoHost = $('#vidBox').length ? $('#vidBox') : $('#webinarVideo');
                    if ($videoHost.length) {
                        $videoHost.css('position', 'relative');
                        if (!$videoHost.find('.webinarVideoCTA .ctaArea').length) {
                            $videoHost.append('<div id="webinarVideoCTA" class="webinarVideoCTA wi-live-overlay-cta-fallback"><div class="ctaArea"></div></div>');
                        }
                        $overlayTarget = $videoHost.find('.webinarVideoCTA .ctaArea').first();
                    }
                }

                if ($overlayTarget.length) {
                    $overlayTarget.append(overlayCTA);
                } else {
                    console.error("Target element '.webinarVideoCTA .ctaArea' not found in the DOM.");
                }
            }

            this.styleOverlayCTA(ctaId, cta);
            if (cta && cta.hash) {
                this.setCTAHash(ctaId, cta.hash);
            }
            this.scheduleOverlayLayoutRefresh();

            // When overlay CTA is reloaded, ensure user-hide state is honored.
            // Source of truth: sessionStorage flag set by X-icon click.
            const showIcon = $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`);
if (!this.isOverlayManuallyHidden(ctaId, cta)) {
                $(`#orderBTN${ctaId}`).css('display', 'flex');
                showIcon.hide();
}

            if (cta.iframe_ver && !existingOverlayCTA.length) {
                this.applyIframeVersion(`#orderBTNCopy${ctaId}`, cta.iframe_ver);
            }
        }
        styleOverlayCTA(ctaId, cta) {
            const orderBTN = $(`#orderBTN${ctaId}`);
            const boxAlignment = cta.box_alignment;
            const $timedUnderArea = $(`#overlayCta${ctaId} .timedUnderArea.test-7.hippopotemus`);
            const availableHeight = this.getOverlayCtaAvailableHeight();
            const $overlayHostCta = $(`#overlayCta${ctaId}`).closest('.webinarVideoCTA');
            if ($overlayHostCta.length) {
                $overlayHostCta.css({
                    'position': 'absolute',
                    'top': '0',
                    'bottom': 'auto',
                    'left': '0',
                    'right': '0',
                    'height': '100%',
                    'overflow': 'visible'
                });
            }

            $timedUnderArea.css({
                display: 'flex',
                'flex-direction': 'column',
                'align-items': 'stretch',
            });

            // Set box alignment
            if (boxAlignment && boxAlignment.trim() === "flex-end") {
                $timedUnderArea.css({
                    'right': '10px',
                    'left': 'auto'
                });
            } else if (boxAlignment && boxAlignment.trim() === "flex-start") {
                $timedUnderArea.css({
                    'left': '10px',
                    'margin': '0'
                });
            } else if (boxAlignment && boxAlignment.trim() === "center") {
                $timedUnderArea.css({
                    'margin': 'auto',
                    'left': '0',
                    'right': '0'
                });
            } else {
                $timedUnderArea.css({
                    'margin': 'auto',
                    'left': '0',
                    'right': '0'
                });
            }

            if (cta.box_width === '100%') {
                $timedUnderArea.css('width', '97%');
            } else {
                $timedUnderArea.css('width', cta.box_width);
            }
            const contentEl = document.getElementById('webinarContent');
            const isRoomFill = !!(contentEl && contentEl.classList.contains('wi-room-fill'));
            const overlaySlotPx = (typeof window.computeLiveOverlayCtaMaxHeightPx === 'function')
                ? window.computeLiveOverlayCtaMaxHeightPx()
                : availableHeight;
            $timedUnderArea.css({
                'max-height': overlaySlotPx + 'px',
                'min-height': isRoomFill ? overlaySlotPx + 'px' : '0',
                height: isRoomFill ? overlaySlotPx + 'px' : 'auto',
                overflow: 'hidden',
                position: 'absolute',
                top: isRoomFill ? '0' : '20px',
                bottom: isRoomFill ? '0' : 'auto',
                padding: '10px',
                'box-sizing': 'border-box',
            });
            const $copy = $(`#orderBTNCopy${ctaId}`);
            $copy.css({
                flex: '1 1 auto',
                'min-height': '0',
                'max-height': 'none',
                'overflow-y': 'auto',
                'box-sizing': 'border-box',
                display: 'flex',
                'flex-direction': 'column',
                'align-items': 'stretch',
            });
            $(`#orderBTNArea${ctaId}`).css({ flexShrink: '0' });
            $(`#orderBTNCopy${ctaId} iframe`).each(function () {
                const isCross = typeof window.wiIsCrossOriginTabIframe === 'function'
                    ? window.wiIsCrossOriginTabIframe(this)
                    : (this.src && this.src.indexOf('checkout.freemius.com') !== -1);
                if (isRoomFill && isCross) {
                    $(this).css({
                        flex: '1 1 0',
                        'min-height': '0',
                        width: '100%',
                    });
                    return;
                }
                this.removeAttribute('height');
                $(this).css({
                    flex: '1 1 auto',
                    'min-height': '0',
                    width: '100%',
                    height: '',
                    'max-height': 'none',
                });
            });

            window.requestAnimationFrame(() => {
                window.requestAnimationFrame(() => {
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                    if (isRoomFill && typeof window.wiApplyCrossOriginFillIframeChain === 'function') {
                        const copyEl = document.getElementById('orderBTNCopy' + ctaId);
                        if (copyEl) {
                            let copySlotPx = overlaySlotPx;
                            const btnArea = document.getElementById('orderBTNArea' + ctaId);
                            if (btnArea) {
                                copySlotPx = Math.max(120, overlaySlotPx - Math.ceil(btnArea.getBoundingClientRect().height));
                            }
                            const copyH = Math.floor(copyEl.getBoundingClientRect().height);
                            if (copyH > 80) {
                                copySlotPx = copyH;
                            }
                            window.wiApplyCrossOriginFillIframeChain(copyEl, copySlotPx);
                        }
                    }
                });
            });

            // Set background transparency
            this.setBackgroundTransparency(`#overlayCta${ctaId} .timedUnderArea.test-7`, cta.bg_transparency);

            // Show the CTA, but preserve manual hide state if user manually hid it.
            // Source of truth: sessionStorage flag set by X-icon click. NEVER infer from current
            // visibility (caused a self-reinforcing loop where show-icon visibility kept itself on).
            const showIcon = $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`);
            const isManuallyHidden = this.isOverlayManuallyHidden(ctaId, cta);
            if (!isManuallyHidden) {
                $('#webinarVideoCTA').addClass('webinarVideoCTAActive');
                orderBTN.removeClass('wi-cta-user-hidden').css('display', 'flex');
                $(`#overlayCta${ctaId}`).removeClass('wi-cta-user-hidden');
                showIcon.hide();
                $(`#wi-cta-${ctaId - 1}-tab`).removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                if (parseInt(ctaId, 10) === 1) {
                    $('#wi-cta-default-overlay').removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                }
            } else {
                // Use addClass(wi-cta-user-hidden) — beats display:flex !important.
                orderBTN.addClass('wi-cta-user-hidden');
                // Keep #overlayCta visible as host for show-icon.
                showIcon.css('display', 'flex');
                $(`#wi-cta-${ctaId - 1}-tab`).addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
                if (parseInt(ctaId, 10) === 1) {
                    $('#wi-cta-default-overlay').addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
                }
                $('#webinarVideoCTA').removeClass('webinarVideoCTAActive');
}

            // Handle iframes
            $(`#orderBTNCopy${ctaId} iframe`).on("load", function () {
                window.requestAnimationFrame(() => {
                    if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                        window.syncLiveOverlayCtaIframeHeights();
                    }
                });
                try {
                    const iframeDocument = this.contentDocument || this.contentWindow.document;
                    if (iframeDocument) {
                        const htmlElement = iframeDocument.documentElement;
                        const copyEl = $(`#orderBTNCopy${ctaId}`).get(0);
                        const ph = copyEl
                            ? Math.max(180, Math.floor(copyEl.getBoundingClientRect().height))
                            : 180;
                        htmlElement.style.setProperty("margin-top", "0px", "important");
                        htmlElement.style.setProperty("height", `${ph}px`, "important");
                    }
                } catch (e) {
                    // Cross-origin; cannot access iframe's document — outer height set in syncLiveOverlayCtaIframeHeights
                }
            });
        }

        getOverlayCtaAvailableHeight() {
            if (typeof window.computeLiveOverlayCtaMaxHeightPx === 'function') {
                return window.computeLiveOverlayCtaMaxHeightPx();
            }
            const overlayInset = 20;
            const vh = window.innerHeight || document.documentElement.clientHeight || 800;
            const videoCol = document.querySelector('.webinarVideoCtaCombined > .webinarVideo');
            const vidBox = document.getElementById('vidBox');
            const colRect = videoCol ? videoCol.getBoundingClientRect() : null;
            const vidRect = vidBox ? vidBox.getBoundingClientRect() : null;
            let anchorTop = 0;
            if (colRect) {
                anchorTop = Math.max(0, colRect.top);
            } else if (vidRect) {
                anchorTop = Math.max(0, vidRect.top);
            }
            const colH = colRect ? colRect.height : 0;
            const vidH = vidRect ? vidRect.height : 0;
            const vidOffset = vidBox ? vidBox.offsetHeight : 0;
            let videoPixelH = Math.max(colH || 0, vidH || 0, vidOffset || 0);
            const toViewportBottom = vh - anchorTop - overlayInset - overlayInset;
            const insideStack =
                videoPixelH > 80
                    ? Math.max(120, videoPixelH - overlayInset - overlayInset)
                    : Math.max(220, toViewportBottom * 0.85);
            let toFooter = toViewportBottom;
            const footer = document.getElementById('webinarFooter');
            if (footer && colRect) {
                const fr = footer.getBoundingClientRect();
                if (fr.top < colRect.bottom - 2 && fr.top > anchorTop + overlayInset + 24) {
                    toFooter = Math.max(120, fr.top - anchorTop - overlayInset - overlayInset);
                }
            }
            const cap = Math.min(toViewportBottom, toFooter, insideStack);
            const slotPx = Math.max(200, Math.floor(cap));
            if (typeof document !== 'undefined' && document.documentElement) {
                document.documentElement.style.setProperty(
                    '--wi-live-overlay-cta-slot-px',
                    slotPx + 'px'
                );
            }
            return slotPx;
        }

        setBackgroundTransparency(element, transparency) {
            // Ensure transparency is between 0 and 100
            transparency = Math.max(0, Math.min(100, transparency));

            // Convert transparency to a scale from 0 (fully opaque) to 1 (fully transparent)
            let alpha = 1 - (transparency / 100);

            // Get the current background color of the element
            let currentBgColor = $(element).css("background-color");

            // If the current background color is not rgba, convert it
            if (currentBgColor && !currentBgColor.includes("rgba")) {
                let rgb = currentBgColor.match(/\d+/g); // Extract RGB values
                if (rgb && rgb.length >= 3) {
                    currentBgColor = `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${alpha})`;
                } else {
                    // Fallback to black if background color is undefined or invalid
                    currentBgColor = `rgba(0, 0, 0, ${alpha})`;
                }
            } else {
                // Update the alpha value if it's already rgba
                currentBgColor = currentBgColor.replace(/[\d\.]+\)$/g, alpha + ")");
            }

            // Apply the new background color with transparency
            $(element).css("background-color", currentBgColor);
        }
        getCTAHash(ctaId) {
            return sessionStorage.getItem(`hash${ctaId}`) || '';
        }

        setCTAHash(ctaId, hash) {
            sessionStorage.setItem(`hash${ctaId}`, hash);
        }

        removeCTAHash(ctaId) {
            sessionStorage.removeItem(`hash${ctaId}`);
        }

        getMainHash() {
            return sessionStorage.getItem('MainHash') || '';
        }

        setMainHash(hash) {
            sessionStorage.setItem('MainHash', hash);
        }

        removeMainHash() {
            sessionStorage.removeItem('MainHash');
        }

        getOverlayManualHideKey(ctaId) {
            return `wi_cta_hidden_${ctaId}`;
        }

        getOverlayManualHideHash(ctaId) {
            try {
                return sessionStorage.getItem(this.getOverlayManualHideKey(ctaId)) || '';
            } catch (e) {
                return '';
            }
        }

        setOverlayManuallyHidden(ctaId, hidden, hash) {
            try {
                if (hidden) {
                    sessionStorage.setItem(this.getOverlayManualHideKey(ctaId), hash || this.getCTAHash(ctaId) || '1');
                } else {
                    sessionStorage.removeItem(this.getOverlayManualHideKey(ctaId));
                }
            } catch (e) {}
        }

        isOverlayManuallyHidden(ctaId, cta) {
            try {
                const pendingKey = this.getOverlayManualHideKey(ctaId) + '__pending';
                const pending = sessionStorage.getItem(pendingKey);
                if (pending === '1') {
                    const realHash = (cta && cta.hash) ? String(cta.hash) : (this.getCTAHash(ctaId) || '');
                    if (realHash) {
                        sessionStorage.setItem(this.getOverlayManualHideKey(ctaId), realHash);
                        sessionStorage.removeItem(pendingKey);
                        return true;
                    }
                    return true;
                }
                const stored = this.getOverlayManualHideHash(ctaId);
                if (!stored) {
                    return false;
                }
                const current = (cta && cta.hash !== undefined && cta.hash !== null && String(cta.hash) !== '')
                    ? String(cta.hash)
                    : (this.getCTAHash(ctaId) || '');
                if (!current) {
                    return false;
                }
                return stored === current;
            } catch (e) {
                return false;
            }
        }

        // Hide CTA (when toggle is off, but CTA still exists in array)
        hideCTA(ctaId) {
            // Hide overlay CTA
            $(`#overlayCta${ctaId}`).css('display', 'none');

            // Hide sidebar CTA if it exists
            const tabElement = $(`#tab-cta-sidebar-tab${ctaId}`);
            if (tabElement.length) {
                const wasActive = tabElement.hasClass('active');

                // Hide the nav item completely
                tabElement.closest('.wi-nav-item').css('display', 'none');
                tabElement.removeClass('active').attr('aria-selected', 'false');

                // Remove active class from content (don't use inline display style)
                $(`#tab-new-tab-content${ctaId}`).removeClass('active');

                // If the hidden tab was active, activate another visible tab
                if (wasActive) {
                    const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                    if (visibleNavItems.length > 0) {
                        const firstVisibleTab = visibleNavItems.first();
                        // Get the content ID from the href attribute (removes the # prefix)
                        // Fallback to aria-controls if href is not available
                        let firstContentId = firstVisibleTab.attr('href');
                        if (firstContentId && firstContentId.startsWith('#')) {
                            firstContentId = firstContentId.substring(1);
                        } else {
                            firstContentId = firstVisibleTab.attr('aria-controls');
                        }

                        if (firstContentId) {
                            firstVisibleTab.addClass('active').attr('aria-selected', 'true');
                            $(`#${firstContentId}`).addClass('active');
                        }
                    }
                }
            }
        }

        // Completely remove CTA from DOM (when CTA is not in array)
        removeCTA(ctaId) {
            // Check if the tab being removed was active
            const tabElement = $(`#tab-cta-sidebar-tab${ctaId}`);
            const wasActive = tabElement.hasClass('active');

            // Remove overlay CTA completely
            $(`#overlayCta${ctaId}`).remove();

            // Remove sidebar tab and content completely
            tabElement.closest('.wi-nav-item').remove();
            $(`#tab-new-tab-content${ctaId}`).remove();

            // If the removed tab was active, activate another tab
            if (wasActive) {
                const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                if (visibleNavItems.length > 0) {
                    const firstVisibleTab = visibleNavItems.first();
                    // Get the content ID from the href attribute (removes the # prefix)
                    // Fallback to aria-controls if href is not available
                    let firstContentId = firstVisibleTab.attr('href');
                    if (firstContentId && firstContentId.startsWith('#')) {
                        firstContentId = firstContentId.substring(1);
                    } else {
                        firstContentId = firstVisibleTab.attr('aria-controls');
                    }

                    if (firstContentId) {
                        this.activateSidebarTabLink(firstVisibleTab);
                    }
                }
            }

            // If no tabs left, adjust layout
            const remainingTabs = $('#webinarTabs .wi-nav-item .wi-nav-link');
            if (remainingTabs.length === 0) {
                $('#webinarVideo').removeClass('wi-col-lg-9');
                $('#webinarSidebar').removeClass('wi-col-lg-3');
            }
        }
        // Hide outer CTA (when toggle is off)
        hideOuterCTA(ctaId) {
            const tabElement = $(`#tab-cta-sidebar-tab${ctaId}`);
            const wasActive = tabElement.hasClass('active');

            // Hide the nav item completely
            tabElement.closest('.wi-nav-item').css('display', 'none');
            tabElement.removeClass('active').attr('aria-selected', 'false');

            // Remove active class from content (don't use inline display style)
            $(`#tab-new-tab-content${ctaId}`).removeClass('active');

            // If the hidden tab was active, activate another visible tab
            if (wasActive) {
                const visibleNavItems = $('#webinarTabs .wi-nav-item:visible .wi-nav-link');
                if (visibleNavItems.length > 0) {
                    const firstVisibleTab = visibleNavItems.first();
                    // Get the content ID from the href attribute (removes the # prefix)
                    // Fallback to aria-controls if href is not available
                    let firstContentId = firstVisibleTab.attr('href');
                    if (firstContentId && firstContentId.startsWith('#')) {
                        firstContentId = firstContentId.substring(1);
                    } else {
                        firstContentId = firstVisibleTab.attr('aria-controls');
                    }

                    if (firstContentId) {
                        this.activateSidebarTabLink(firstVisibleTab);
                    }
                }
            }

            // Check if any tabs are still visible
            if ($('#webinarTabs li:visible').length === 0) {
                console.log("No visible tabs remaining.");
                var webinarVideoElement = document.getElementById("webinarVideo");
                if (webinarVideoElement) {
                    webinarVideoElement.classList.remove("wi-col-lg-9");
                }
                $('#webinarSidebar').removeClass('wi-col-lg-3');
                // Remove sidebar-visible class when no tabs are left
                $('.sidebar-toggle-container').removeClass('sidebar-visible');
                this.syncSidebarToggleArrowState();
            } else {
                this.enforceSingleSidebarTabPane($('#webinarTabs li:visible a.active').first());
            }
        }

        // Show outer CTA (when toggle is on and CTA already exists)
        showOuterCTA(ctaId) {
            const existingTab = $(`#tab-cta-sidebar-tab${ctaId}`);
            const existingContent = $(`#tab-new-tab-content${ctaId}`);

            if (existingTab.length && existingContent.length) {
                // Check if it was hidden (just toggled on)
                const wasHidden = existingTab.closest('.wi-nav-item').css('display') === 'none';

                // Show the nav item
                existingTab.closest('.wi-nav-item').css('display', 'block');
                $('#webinarSidebar').addClass("wi-col-lg-3");
                $('#webinarVideo').addClass("wi-col-lg-9");
                
                // Add sidebar-visible class when showing sidebar tabs
                if (!$('.sidebar-toggle-container').hasClass('sidebar-visible')) {
                    $('.sidebar-toggle-container').addClass('sidebar-visible');
                }

                // Always bring the toggled CTA to front (admin explicitly enabled it).
                this.activateSidebarCTATab(ctaId, { force: true });
                this.recordAdminActivation('#tab-new-tab-content' + ctaId);

                this.syncSidebarToggleArrowState();
            }
        }

        usesFsePrimaryCta() {
            const w = typeof window !== 'undefined' ? window.WEBINARIGNITION : null;
            if (w && (w.wi_use_fse_primary_cta === true || w.wi_use_fse_primary_cta === 1 || w.wi_use_fse_primary_cta === '1')) {
                return true;
            }
            // Fallback: if the room already has any wi-fse-primary-cta element (e.g. the "Audio On"
            // button which always gets that class from PHP), the page is running inside a block theme.
            // Apply consistent styling to CTA buttons as well.
            if (typeof document !== 'undefined' && document.querySelector('.wi-fse-primary-cta')) {
                return true;
            }
            return false;
        }

        /**
         * Sidebar/overlay timed CTA link: theme primary on FSE pages, else dashboard pick + contrast text.
         */
        buildTimedCtaButtonHtml(cta) {
            if (!cta || !cta.button_url || String(cta.button_url).trim() === '') {
                return '';
            }
            const url = cta.button_url;
            const text = cta.button_text || '';
            const baseClass = 'large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn';
            if (this.usesFsePrimaryCta()) {
                // FSE/block-theme context: drop wiButton-block (forces 100% width) so the button
                // is auto-width and can be centered by the container. wp-block-button__link keeps
                // theme border-radius and color; wi-live-btn keeps width:auto !important guard.
                const fseCls = 'large radius button success addedArrow replayOrder wiButton wiButton-lg wi-live-btn wi-fse-primary-cta wp-block-button__link';
                return `<a href="${url}" target="_blank" class="${fseCls}">${text}</a>`;
            }
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);
            return `<a href="${url}" target="_blank" class="${baseClass}" style="background-color:${cta.button_color};color:${btnColorA};border: 1px solid rgba(0,0,0,0.20);">${text}</a>`;
        }

        getTextColorFromBgColor(hexColor) {
            // Remove the hash symbol if it exists
            let hexCode = '';
            if (hexColor) {
                hexCode = hexColor.replace(/^#/, '');
            }


            // Expand shorthand hex color (e.g., #abc to #aabbcc)
            if (hexCode.length === 3) {
                hexCode = hexCode.split('').map(char => char + char).join('');
            }

            // Convert hex to RGB
            const r = parseInt(hexCode.substring(0, 2), 16);
            const g = parseInt(hexCode.substring(2, 4), 16);
            const b = parseInt(hexCode.substring(4, 6), 16);

            // Calculate the YIQ value
            const yiq = (r * 299 + g * 587 + b * 114) / 1000;

            // Return black or white based on the YIQ value
            return (yiq >= 198) ? 'black' : 'white';
        }

        handleOverlayCTA(ctaId, cta, ctaIdsToUpdate) {
            const btnColorA = this.getTextColorFromBgColor(cta.button_color);
            console.log("handle overlay cta overlay CTA", ctaIdsToUpdate);
            if (ctaIdsToUpdate.has(ctaId)) {
                if (cta.air_toggle === "on") {
                    console.log("handle overlay cta overlay CTA on!!");
                    this.createOverlayCTA(ctaId, cta, btnColorA);
                } else if (cta.air_toggle === "off") {
                    // Hide CTA but keep in DOM (toggle is off but CTA still in array)
                    this.hideOverlayCTA(ctaId);
                }
            } else if (cta.air_toggle === "on") {
                // If no update needed but toggle is on, ensure it's visible.
                // Source of truth for "user-hidden": sessionStorage flag only.
                const isManuallyHidden = this.isOverlayManuallyHidden(ctaId, cta);

                if (!isManuallyHidden) {
                    console.log("handle overlay cta overlay CTA on!!! show overlay CTA");
                    this.showOverlayCTA(ctaId);
                } else {
                    console.log("handle overlay cta overlay CTA on but manually hidden, skipping show");
                }
            } else if (cta.air_toggle === "off") {
                // If no update needed but toggle is off, ensure it's hidden
                this.hideOverlayCTA(ctaId);
            }
        }

        // Hide ALL overlay DOM layers for a CTA (JS-injected + server-rendered).
        // Server-rendered: #wi-cta-{n}-tab (0-based index = ctaId-1) and #wi-cta-default-overlay.
        // JS-injected:    #overlayCta{id} + #orderBTN{id}.
        hideAllOverlayDomFor(ctaId) {
            // NOTE: #overlayCta${ctaId} stays visible because it hosts the show-icon (top:12px left:12px).
            // We hide its inner orderBTN + server-rendered layers; the show-icon sits in the video area corner.
            const selectors = [
                `#orderBTN${ctaId}`,
                `#wi-cta-${ctaId - 1}-tab`,
                `[data-cta-index="${ctaId - 1}"]`,
                `[data-cta-id="${ctaId}"].wi-cta-tab`,
            ];
            if (ctaId === 1) {
                selectors.push('#wi-cta-default-overlay');
            }
            // Add wi-cta-user-hidden class — defeats display:flex !important rules in webinar-modern.css.
            $(selectors.join(', ')).addClass('wi-cta-user-hidden').attr('aria-hidden', 'true');
            const $videoCta = $('#webinarVideoCTA');
            const stillVisible = $videoCta.find('.timedUnderArea:visible, .additional_autoaction_item:visible').length;
            if (!stillVisible) {
                $videoCta.removeClass('webinarVideoCTAActive');
            }
        }

        // Hide overlay CTA (when toggle is off)
        hideOverlayCTA(ctaId) {
this.hideAllOverlayDomFor(ctaId);
            $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`).hide();
            if (window.liveCtas && window.liveCtas[ctaId]) {
                window.liveCtas[ctaId].air_toggle = 'off';
            }
            if (typeof window.setWebinarPageDimensions === 'function') {
                window.setWebinarPageDimensions();
            }
        }

        // Show overlay CTA (when toggle is on and CTA already exists).
        // Admin-bar toggle "on" always clears the user's manual-hide flag so the CTA is shown.
        showOverlayCTA(ctaId) {
            const existingOverlay = $(`#overlayCta${ctaId}`);

            if (existingOverlay.length) {
                const isManHidden = this.isOverlayManuallyHidden(ctaId, window.liveCtas && window.liveCtas[ctaId]);
if (isManHidden) {
                    // Admin explicitly re-enabled via toggle -> lift the user-hide flag.
                    this.setOverlayManuallyHidden(ctaId, false);
                }
                // Remove sticky-hide class on all layers (set by X-icon handler).
                existingOverlay.removeClass('wi-cta-user-hidden').css('display', 'block').removeAttr('aria-hidden');
                $(`#orderBTN${ctaId}`).removeClass('wi-cta-user-hidden').css('display', 'flex').removeAttr('aria-hidden');
                $(`.cta-overlay-show-icon[data-cta-id="${ctaId}"]`).hide();
                $('#webinarVideoCTA').addClass('webinarVideoCTAActive');
                $(`#wi-cta-${ctaId - 1}-tab`).removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                if (ctaId === 1) {
                    $('#wi-cta-default-overlay').removeClass('wi-cta-user-hidden').removeAttr('aria-hidden').css('display', '');
                }
                window.requestAnimationFrame(() => {
                    window.requestAnimationFrame(() => {
                        if (typeof window.syncLiveOverlayCtaIframeHeights === 'function') {
                            window.syncLiveOverlayCtaIframeHeights();
                        }
                    });
                });
            }
        }
    }

    var webinar = window.WEBINARIGNITION.webinar;
    var $lead_id = window.WEBINARIGNITION.lead_id;
    var lead_info = window.WEBINARIGNITION.lead_info;
    var ajaxurl = window.WEBINARIGNITION.ajax_url;
    var webinar_page = window.WEBINARIGNITION.webinar_page;
    var nonce = window.WEBINARIGNITION.nonce;
    var $webinar_type = 'AUTO' === webinar.webinar_date ? 'evergreen' : 'live';
    var ip = window.WEBINARIGNITION.ip;
    var lid = window.WEBINARIGNITION.lid;
    var globalOffset = 0;
    var isPreview = new URLSearchParams(window.location.search).has('preview');
    var $is_webinar_page = window.WEBINARIGNITION.is_webinar_page;
    var $is_alt_webinar_page = window.WEBINARIGNITION.is_alt_webinar_page;
    // Determine premium status
    var isPremium = window.WEBINARIGNITION.can_use_multi_cta || false;

    if (window.wiLiveCtaManager && typeof window.wiLiveCtaManager.destroy === 'function') {
        window.wiLiveCtaManager.destroy();
    }

    var ctaManager = new WebinarCTAManager({
        webinar: webinar,
        nonce: nonce,
        lead_id: $lead_id,
        ip: ip,
        isPreview: isPreview,
        host_preview_key: window.WEBINARIGNITION.host_preview_key || '',
        isPremium: isPremium,
        nodeRelayAvailable: window.WEBINARIGNITION.node_relay_available,
        fallbackPollingInterval: window.WEBINARIGNITION.node_fallback_poll_interval || 30000,
    });
    window.wiLiveCtaManager = ctaManager;

    // Clean up when needed
    $(window).on('beforeunload', function () {
        if (typeof ctaManager !== 'undefined' && ctaManager.destroy) {
            ctaManager.destroy();
        }
    });

    // Also clean up on page hide (mobile browsers)
    $(window).on('pagehide', function () {
        if (typeof ctaManager !== 'undefined' && ctaManager.destroy) {
            ctaManager.destroy();
        }
    });

    // ── WiYTResume — lightweight sessionStorage helper for YouTube resume on soft reload ──
    window.WiYTResume = (function () {
        var PREFIX = 'wi_yt_pos_';
        var MAX_AGE_MS = 12 * 60 * 60 * 1000; // 12 hours

        function storageKey(webinarId, videoId) {
            return PREFIX + webinarId + '_' + videoId;
        }

        function read(webinarId, videoId) {
            try {
                var raw = sessionStorage.getItem(storageKey(webinarId, videoId));
                if (!raw) { return null; }
                var d = JSON.parse(raw);
                if (!d || typeof d.t !== 'number') { return null; }
                if (Date.now() - d.ts > MAX_AGE_MS) { return null; }
                return d;
            } catch (e) { return null; }
        }

        function write(webinarId, videoId, seconds) {
            try {
                sessionStorage.setItem(storageKey(webinarId, videoId), JSON.stringify({ t: seconds, ts: Date.now() }));
            } catch (e) {}
        }

        function clear(webinarId, videoId) {
            try { sessionStorage.removeItem(storageKey(webinarId, videoId)); } catch (e) {}
        }

        function getNavType() {
            try {
                var entries = performance.getEntriesByType('navigation');
                if (entries.length) { return entries[0].type; }
                // Fallback for older browsers
                if (performance.navigation) {
                    return ['navigate', 'reload', 'back_forward', 'prerender'][performance.navigation.type] || '';
                }
            } catch (e) {}
            return '';
        }

        /**
         * Returns true only when this is a soft tab reload (F5) with resume enabled.
         * Hard reload (Ctrl/Cmd+Shift+R) and fresh navigation both return false.
         */
        function shouldResume(resumeEnabled, phpHardReload, forceRestart) {
            if (!resumeEnabled) { return false; }
            if (forceRestart || phpHardReload) { return false; }
            var type = getNavType();
            // 'navigate' = fresh page load / link click; 'back_forward' = history navigation
            // 'reload'   = F5 or Ctrl+Shift+R — distinguished by phpHardReload above
            return type === 'reload' || type === 'back_forward';
        }

        return { read: read, write: write, clear: clear, shouldResume: shouldResume };
    }());

    window.WebinarIgnitionYouTubePlayer = {
        players: {},

        muteUiFor: function (containerId) {
            return $('.youtube-mute-controls[data-wi-youtube-player-id="' + containerId + '"]');
        },

        blockerFor: function (containerId) {
            return $('#' + containerId).siblings('.youtube-interaction-blocker');
        },

        /**
         * Intentional no-op: let YouTube adaptive bitrate choose quality (forced HD caused rebuffering).
         */
        applyPreferredQuality: function (player) {
            /* eslint-disable no-unused-vars */
            player;
            /* eslint-enable no-unused-vars */
        },
        
        init: function(videoId, containerId, gdprEnabled) {
            var self = this;
            var uniqueId = 'youtube-player-' + containerId;
            
            // Load YouTube IFrame API if not already loaded
            if (typeof YT === 'undefined') {
                var tag = document.createElement("script");
                tag.src = "https://www.youtube.com/iframe_api";
                var firstScriptTag = document.getElementsByTagName("script")[0];
                firstScriptTag.parentNode.insertBefore(tag, firstScriptTag);
                
                // Wait for API to be ready
                window.onYouTubeIframeAPIReady = function() {
                    self.createPlayer(videoId, containerId, gdprEnabled);
                };
            } else {
                // API already loaded, create player immediately
                self.createPlayer(videoId, containerId, gdprEnabled);
            }
        },
        
        createPlayer: function(videoId, containerId, gdprEnabled) {
            var self = this;
            var player;
            var isMuted = true;
            var hasStarted = false;
            
            // Build embed URL with GDPR consideration
            var domain = 'www.youtube-nocookie.com'; // Always use privacy-enhanced mode (Firefox ETP + GDPR)
            var embedUrl = 'https://' + domain + '/embed/' + videoId;
            var pageOrigin = (window.location && window.location.origin) ? window.location.origin : '';
            var $ytContainer = $('#' + containerId).closest('.youtube-video-container');
            var controlsBlocked = ($ytContainer.data('wi-video-controls-blocked') == '1');  // eslint-disable-line eqeqeq

            var playerVars = {
                    autoplay: 1,
                    controls: controlsBlocked ? 0 : 1,
                    disablekb: controlsBlocked ? 1 : 0,
                    fs: controlsBlocked ? 0 : 1,
                    modestbranding: 1,
                    rel: 0,
                    showinfo: 0,
                    iv_load_policy: 3,
                    cc_load_policy: 0,
                    playsinline: 1,
                    mute: 1,
                    start: 0,
                    enablejsapi: 1
            };
            if (pageOrigin) {
                playerVars.origin = pageOrigin;
            }

            // Read resume settings from the container element (data-wi-* attrs set by PHP).
            var wiResumeEnabled = ($ytContainer.data('wi-resume-on-reload') == '1');  // eslint-disable-line eqeqeq
            var wiPhpHardReload = ($ytContainer.data('wi-hard-reload') == '1');       // eslint-disable-line eqeqeq
            var wiWebinarId    = String($ytContainer.data('wi-webinar-id') || '0');
            var wiForceRestart = (window.location.search.indexOf('wi_restart') !== -1);
            var wiSaveInterval = null;

            player = new YT.Player(containerId, {
                videoId: videoId,
                host: 'https://www.youtube-nocookie.com', // privacy-enhanced embed (no tracking cookies)
                playerVars: playerVars,
                events: {
                    onReady: function(event) {
                        // Make iframe responsive
                        var iframe = event.target.getIframe();
                        iframe.style.position = 'absolute';
                        iframe.style.top = '0';
                        iframe.style.left = '0';
                        iframe.style.width = '100%';
                        // iframe.style.height = 'max(100%, calc(100% / (16.0 / 9.0))) !important';
                        iframe.style.border = 'none';
                        if (controlsBlocked) {
                            iframe.style.pointerEvents = 'none';
                            self.blockerFor(containerId).show();
                        } else {
                            iframe.style.pointerEvents = 'auto';
                            self.blockerFor(containerId).hide();
                        }
                        iframe.style.webkitUserSelect = 'none';
                        
                        event.target.setVolume(0);
                        event.target.playVideo();

                        // ── Resume on soft tab reload ──────────────────────────────────────
                        if (window.WiYTResume) {
                            if (window.WiYTResume.shouldResume(wiResumeEnabled, wiPhpHardReload, wiForceRestart)) {
                                var wiStored = window.WiYTResume.read(wiWebinarId, videoId);
                                if (wiStored && wiStored.t > 3) {
                                    try {
                                        var wiDur = event.target.getDuration();
                                        if (!wiDur || wiStored.t < wiDur - 5) {
                                            event.target.seekTo(wiStored.t, true);
                                        }
                                    } catch (e) {}
                                }
                            } else {
                                // Hard reload or fresh navigation — clear any stale stored position.
                                window.WiYTResume.clear(wiWebinarId, videoId);
                            }
                            // Start periodic position save every 2 s.
                            if (wiResumeEnabled) {
                                wiSaveInterval = setInterval(function () {
                                    try {
                                        if (player && player.getPlayerState &&
                                                player.getPlayerState() === YT.PlayerState.PLAYING) {
                                            var wiT = player.getCurrentTime();
                                            if (wiT > 1) { window.WiYTResume.write(wiWebinarId, videoId, wiT); }
                                        }
                                    } catch (e) {}
                                }, 2000);
                            }
                        }
                        // ──────────────────────────────────────────────────────────────────

                        // Show loading indicator initially
                        self.muteUiFor(containerId).find('.loading-indicator').show();
                        
                        // Hide loading and show mute button after video actually starts playing
                        var checkPlaying = setInterval(function() {
                            if (event.target.getPlayerState() === YT.PlayerState.PLAYING) {
                                self.muteUiFor(containerId).find('.loading-indicator').hide();
                                self.muteUiFor(containerId).find('.mute-unmute-btn').css('display', 'inline-flex');
                                hasStarted = true;
                                clearInterval(checkPlaying);
                            }
                        }, 500);
                        
                        // Fallback timeout in case video doesn't start
                        setTimeout(function() {
                            self.muteUiFor(containerId).find('.loading-indicator').hide();
                            self.muteUiFor(containerId).find('.mute-unmute-btn').css('display', 'inline-flex');
                            hasStarted = true;
                            clearInterval(checkPlaying);
                        }, 3000);
                        self.blockMediaKeys(containerId, event.target, controlsBlocked, videoId);
                    },
                    onStateChange: function(event) {
                        if (controlsBlocked && event.data === YT.PlayerState.PAUSED && event.target && !event.target.wiAllowPause) {
                            setTimeout(function () {
                                try {
                                    event.target.playVideo();
                                } catch (e) {}
                            }, 0);
                        }
                        if (event.data === YT.PlayerState.ENDED && window.WiYTResume) {
                            window.WiYTResume.clear(wiWebinarId, videoId);
                            if (wiSaveInterval) { clearInterval(wiSaveInterval); wiSaveInterval = null; }
                        }
                    }
                }
            });
            
            // Store player reference
            this.players[containerId] = {
                player: player,
                isMuted: isMuted,
                hasStarted: hasStarted
            };
            
            // Initialize controls
            this.initControls(containerId);

            // Flush position on page hide / unload so a quick F5 always has fresh data.
            if (window.WiYTResume && wiResumeEnabled) {
                $(window).on('pagehide.wi-yt-' + containerId + ' beforeunload.wi-yt-' + containerId, function () {
                    try {
                        if (player && player.getCurrentTime) {
                            var wiFlushT = player.getCurrentTime();
                            if (wiFlushT > 1) { window.WiYTResume.write(wiWebinarId, videoId, wiFlushT); }
                        }
                    } catch (e) {}
                });
            }
        },
        

        blockMediaKeys: function(containerId, player, controlsBlocked, videoId) {
            if (!controlsBlocked || !player) {
                return;
            }
            var ns = '.wi-yt-media-' + containerId;

            function wiYtIsTypingTarget(target) {
                if (!target) {
                    return false;
                }
                var tag = target.tagName ? target.tagName.toLowerCase() : '';
                return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
            }

            function wiYtIsMediaKeyEvent(e) {
                return (
                    e.code === 'Space' || e.key === ' ' ||
                    e.key === 'k' || e.key === 'K' ||
                    e.code === 'MediaPlayPause' || e.code === 'MediaPlay' || e.code === 'MediaPause' ||
                    e.keyCode === 179
                );
            }

            if (typeof window.wiRefreshWebinarMediaKeyBlock === 'function') {
                window.wiRefreshWebinarMediaKeyBlock();
            }

            $(window).off('keydown' + ns).on('keydown' + ns, function(e) {
                if (wiYtIsTypingTarget(e.target)) {
                    return;
                }
                if (!wiYtIsMediaKeyEvent(e)) {
                    return;
                }
                e.preventDefault();
                e.stopImmediatePropagation();
                return false;
            });

            $(window).off('pagehide' + ns).on('pagehide' + ns, function() {
                $(window).off('keydown' + ns);
            });
        },
        preventSeeking: function(player) {
            var lastTime = 0;
            var checkInterval = setInterval(function() {
                if (player && player.getCurrentTime) {
                    var currentTime = player.getCurrentTime();
                    if (Math.abs(currentTime - lastTime) > 2) {
                        // User tried to seek, reset to last valid position
                        player.seekTo(lastTime);
                    }
                    lastTime = currentTime;
                }
            }, 100);
            
            // Clear interval when video ends or after reasonable time
            setTimeout(function() {
                clearInterval(checkInterval);
            }, 60000);
        },
        
        initControls: function(containerId) {
            var self = this;
            
            // Mute button functionality (centered button)
            $(document).on('click', '#btn-' + containerId, function(e) {
                e.stopPropagation();
                var playerData = self.players[containerId];
                
                if (playerData && playerData.player && playerData.player.unMute) {
                    // Unmute the video
                    playerData.player.unMute();
                    playerData.player.setVolume(100);
                    playerData.isMuted = false;
                    
                    // Hide mute button and show unmute button
                    $(this).hide();
                    $('#unmute-btn-' + containerId).show();
                    
                    // Remove dim on interaction blocker (below CTA; mute stays on top layer)
                    self.blockerFor(containerId).css('background', 'transparent');
                }
            });
            
            // Unmute button functionality (bottom-left button)
            $(document).on('click', '#unmute-btn-' + containerId, function(e) {
                e.stopPropagation();
                var playerData = self.players[containerId];
                
                if (playerData && playerData.player && playerData.player.mute) {
                    // Mute the video
                    playerData.player.mute();
                    playerData.isMuted = true;
                    
                    // Hide unmute button and show mute button
                    $(this).hide();
                    $('#btn-' + containerId).css('display', 'inline-flex');
                    
                    // Restore dim on blocker
                    self.blockerFor(containerId).css('background', 'rgba(0,0,0,0.3)');
                }
            });
            
            // Hide overlay after user interaction for better UX
            // $(document).on('click', '#overlay-' + containerId, function(e) {
            //     if (e.target.id === 'overlay-' + containerId) {
            //         $(this).fadeOut();
            //     }
            // });
        }
    };
    
    // Initialize on document ready
    $(document).ready(function() {
        // Auto-initialize YouTube players with data attributes
        $('.youtube-video-container').each(function() {
            var $container = $(this);
            var $muteTop = $container.closest('.webinarVideoCtaCombined').children('.wi-youtube-mute-top-layer');
            var $muteControls = $container.find('.youtube-mute-controls');
            if ($muteTop.length && $muteControls.length) {
                $muteTop.append($muteControls);
            }
            var videoId = $container.data('video-id');
            var containerId = $container.find('[id^="youtube-player-"]').attr('id');
            var gdprEnabled = $container.data('gdpr-enabled');
            
            if (videoId && containerId) {
                window.WebinarIgnitionYouTubePlayer.init(videoId, containerId, gdprEnabled);
            }
        });
    });

}(jQuery))
