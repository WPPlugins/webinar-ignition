/**
 * webinar-hcr.js — HCR Room Video Module
 * Handles YT and 100ms video initialization only.
 * CTA admin bar, polling, overlays, sidebar tabs: handled by webinarignition-cta-live-frontend.js.
 */
/* global WI_HCR, YT */
(function ($) {
    'use strict';
    var cfg = window.WI_HCR || {};

    function wiHcrNormalize100msSubdomain(host) {
        host = (host || '').toString().trim();
        host = host.replace(/^https?:\/\//i, '');
        host = host.replace(/\/+$/, '');
        host = host.replace(/\.app\.100ms\.live$/i, '');
        return host;
    }

    // ── HcrVideoLayout — viewport fit (YouTube contain, 100ms fill band) ───
    var HcrVideoLayout = (function () {
        var ro;
        var debounceTimer;

        function readTopOffset(root) {
            try {
                var v = getComputedStyle(root).getPropertyValue('--wi-hcr-top-offset').trim();
                return parseFloat(v) || 0;
            } catch (e) {
                return 0;
            }
        }

        function availRect() {
            var root = document.querySelector('.wi-hcr');
            if (!root) {
                return null;
            }
            var st = root.querySelector('.wi-hcr__stage');
            var hdr = root.querySelector('.wi-hcr__header');
            if (!st) {
                return null;
            }
            var w = st.clientWidth || root.clientWidth || window.innerWidth;
            var topOff = readTopOffset(root);
            var hh = hdr ? hdr.offsetHeight : 50;
            var h = Math.max(160, window.innerHeight - topOff - hh - 8);
            return { w: w, h: h };
        }

        function fitYoutube($box) {
            if (($box.attr('data-wi-hcr-video-kind') || '') !== 'youtube') {
                return;
            }
            var arW = parseFloat($box.attr('data-wi-hcr-aspect-w'));
            var arH = parseFloat($box.attr('data-wi-hcr-aspect-h'));
            if (!arW || !arH || arW < 1 || arH < 1) {
                arW = 16;
                arH = 9;
            }
            var r = availRect();
            if (!r || r.w < 1) {
                return;
            }
            var scale = Math.min(r.w / arW, r.h / arH);
            var bw = Math.floor(arW * scale * 1000) / 1000;
            var bh = Math.floor(arH * scale * 1000) / 1000;
            $box.css({
                width: bw + 'px',
                height: bh + 'px',
                marginLeft: 'auto',
                marginRight: 'auto',
                maxWidth: '100%',
                aspectRatio: 'auto'
            });
        }

        function fit100ms($box) {
            if (($box.attr('data-wi-hcr-video-kind') || '') !== '100ms') {
                return;
            }
            var r = availRect();
            if (!r || r.w < 1) { return; }
            $box.css({
                width: '100%',
                height: r.h + 'px',
                minHeight: '',
                maxHeight: '',
                maxWidth: '100%',
                marginLeft: '',
                marginRight: '',
                aspectRatio: 'unset'
            });
            // Ensure HMS iframe fills the new-room container
            var vb = document.getElementById('vidBox');
            if (vb) {
                $(vb).find('#wi-hcr-hms-root iframe, iframe').each(function () {
                    this.style.width = '100%';
                    this.style.height = '100%';
                    this.style.minHeight = '100%';
                });
            }
        }

        function layout() {
            var $b = $('.wi-hcr__video');
            if (!$b.length) {
                return;
            }
            var kind = $b.attr('data-wi-hcr-video-kind') || '';
            if (kind === '100ms') {
                fit100ms($b);
            } else {
                fitYoutube($b);
            }
        }

        function schedule() {
            if (debounceTimer) {
                clearTimeout(debounceTimer);
            }
            debounceTimer = setTimeout(function () {
                debounceTimer = null;
                layout();
            }, 50);
        }

        function init() {
            if (!document.querySelector('.wi-hcr')) {
                return;
            }
            layout();
            if (typeof ResizeObserver !== 'undefined') {
                ro = new ResizeObserver(function () {
                    schedule();
                });
                var root = document.querySelector('.wi-hcr');
                var st = root && root.querySelector('.wi-hcr__stage');
                if (st) {
                    ro.observe(st);
                }
                if (root) {
                    ro.observe(root);
                }
            }
            $(window).on('resize orientationchange', schedule);
        }

        return { init: init, layout: layout };
    }());

    // ── HcrVideoYt — YT skeleton → playing ──────────────────────────────────
    var HcrVideoYt = (function () {
        var $c, videoId, player, wiHcrResumeEnabled, wiHcrWebinarId, wiHcrPhpHardReload, wiHcrForceRestart, wiHcrSaveInterval;
        function init() {
            $c = $('[data-wi-hcr-video="yt"]');
            if (!$c.length) {
                return;
            }
            videoId = $c.attr('data-video-id') || '';
            if (!videoId) {
                return;
            }
            // Read resume flags from container (emitted by PHP wi-hcr-video-yt.php)
            wiHcrResumeEnabled  = ($c.data('wi-resume-on-reload') == '1');  // eslint-disable-line eqeqeq
            wiHcrPhpHardReload  = ($c.data('wi-hard-reload') == '1');       // eslint-disable-line eqeqeq
            wiHcrWebinarId      = String($c.data('wi-webinar-id') || '0');
            wiHcrForceRestart   = (window.location.search.indexOf('wi_restart') !== -1);
            if (window.WiHcrLayout && window.WiHcrLayout.layout) {
                window.WiHcrLayout.layout();
            }
            requestAnimationFrame(function () {
                var s = document.createElement('script');
                s.src = 'https://www.youtube-nocookie.com/iframe_api';
                s.async = true;
                document.body.appendChild(s);
            });
            window.wiHcrYtReady = function () {
                if (typeof YT === 'undefined' || !YT.Player) {
                    setTimeout(window.wiHcrYtReady, 500);
                    return;
                }
                player = new YT.Player('wi-hcr-yt-player', {
                    videoId: videoId,
                    playerVars: {
                        autoplay: 1,
                        mute: 1,
                        controls: 0,
                        rel: 0,
                        modestbranding: 1,
                        playsinline: 1,
                        iv_load_policy: 3,
                        fs: 0,
                        disablekb: 1,
                        origin: window.location.origin
                    },
                    events: { onReady: onReady, onStateChange: onStateChange }
                });
                setTimeout(hideSkeleton, 3000);
            };
            if (window.YT && window.YT.loaded) {
                window.wiHcrYtReady();
            } else if (!window.onYouTubeIframeAPIReady) {
                window.onYouTubeIframeAPIReady = function () {
                    if (window.wiHcrYtReady) {
                        window.wiHcrYtReady();
                    }
                };
            } else {
                var _p = window.onYouTubeIframeAPIReady;
                window.onYouTubeIframeAPIReady = function () {
                    _p();
                    if (window.wiHcrYtReady) {
                        window.wiHcrYtReady();
                    }
                };
            }
            $c.on('click', '[data-wi-hcr-yt-audio-btn]', function () {
                if (player && player.unMute) {
                    player.unMute();
                    player.setVolume(100);
                }
                $(this).fadeOut(200);
            });
        }
        function onReady() {
            $c.find('[data-wi-hcr-yt-slot]').show();
            $c.find('[data-wi-hcr-yt-mute]').show();
            if (player && player.playVideo) {
                player.playVideo();

                // ── Resume on soft tab reload ──────────────────────────────
                if (window.WiYTResume) {
                    if (window.WiYTResume.shouldResume(wiHcrResumeEnabled, wiHcrPhpHardReload, wiHcrForceRestart)) {
                        var hcrStored = window.WiYTResume.read(wiHcrWebinarId, videoId);
                        if (hcrStored && hcrStored.t > 3) {
                            try {
                                var hcrDur = player.getDuration();
                                if (!hcrDur || hcrStored.t < hcrDur - 5) {
                                    player.seekTo(hcrStored.t, true);
                                }
                            } catch (e) {}
                        }
                    } else {
                        window.WiYTResume.clear(wiHcrWebinarId, videoId);
                    }
                    if (wiHcrResumeEnabled) {
                        wiHcrSaveInterval = setInterval(function () {
                            try {
                                if (player && player.getPlayerState &&
                                        player.getPlayerState() === YT.PlayerState.PLAYING) {
                                    var hcrT = player.getCurrentTime();
                                    if (hcrT > 1) { window.WiYTResume.write(wiHcrWebinarId, videoId, hcrT); }
                                }
                            } catch (e) {}
                        }, 2000);
                        $(window).on('pagehide.wi-hcr-yt beforeunload.wi-hcr-yt', function () {
                            try {
                                if (player && player.getCurrentTime) {
                                    var hcrFlushT = player.getCurrentTime();
                                    if (hcrFlushT > 1) { window.WiYTResume.write(wiHcrWebinarId, videoId, hcrFlushT); }
                                }
                            } catch (e) {}
                        });
                    }
                }
                // ──────────────────────────────────────────────────────────
            }
            if (window.WiHcrLayout && window.WiHcrLayout.layout) {
                window.WiHcrLayout.layout();
            }
        }
        function onStateChange(e) {
            if (e.data === 1 || e.data === 3) {
                hideSkeleton();
                $c.find('[data-wi-hcr-yt-audio-btn]').fadeIn(200);
            }
            if (e.data === 0 && window.WiYTResume) { // 0 = ENDED
                window.WiYTResume.clear(wiHcrWebinarId, videoId);
                if (wiHcrSaveInterval) { clearInterval(wiHcrSaveInterval); wiHcrSaveInterval = null; }
            }
        }
        function hideSkeleton() {
            $c.find('[data-wi-hcr-yt-skeleton]').fadeOut(300);
        }
        return { init: init };
    }());

    // ── HcrVideo100ms — skeleton → preflight → room ─────────────────────────
    var HcrVideo100ms = (function () {
        var $c, $sk, $pf, $rm, $er, hmsData = {}, sdkOk = false, stream = null, camOn = true, micOn = true;
        function init() {
            $c = $('[data-wi-hcr-video="100ms"]');
            if (!$c.length) {
                return;
            }
            if (window.WiHcrLayout && window.WiHcrLayout.layout) {
                window.WiHcrLayout.layout();
            }
            try {
                hmsData = JSON.parse($c.attr('data-wi-hcr-hms') || '{}');
            } catch (e) {}
            if (hmsData.subdomain) {
                hmsData.subdomain = wiHcrNormalize100msSubdomain(hmsData.subdomain);
            }
            $sk = $c.find('[data-wi-hcr-hms-skeleton]');
            $pf = $c.find('[data-wi-hcr-hms-preflight]');
            $rm = $c.find('[data-wi-hcr-hms-room]');
            $er = $c.find('[data-wi-hcr-hms-error]');
            $c.on('click', '[data-wi-hcr-hms-retry]', retry);
            $sk.show();
            requestAnimationFrame(function () {
                var idle = window.requestIdleCallback || function (cb) {
                    setTimeout(cb, 200);
                };
                idle(loadSdk);
            });
        }
        function loadSdk() {
            if (sdkOk) {
                return;
            }
            sdkOk = true;
            showPreflight();
        }
        function t(k) {
            return (cfg.translations && cfg.translations[k]) ? cfg.translations[k] : k;
        }
        function showPreflight() {
            var bg = getComputedStyle(document.documentElement).getPropertyValue('--wi-hcr-join-bg').trim() || '#6bba40';
            var fg = getComputedStyle(document.documentElement).getPropertyValue('--wi-hcr-join-color').trim() || '#fff';
            $sk.fadeOut(200, function () {
                $pf.html('<div class="wi-hcr__preflight"><div class="wi-hcr__preflight-preview"><video class="wi-hcr__preflight-video" autoplay muted playsinline data-wi-hcr-pf-video></video><div class="wi-hcr__preflight-no-cam" data-wi-hcr-pf-nocam style="display:none;"><span>&#128248;</span></div></div><div class="wi-hcr__preflight-controls"><button type="button" class="wi-hcr__preflight-toggle-cam" data-wi-hcr-pf-cam>&#128249;</button><button type="button" class="wi-hcr__preflight-toggle-mic" data-wi-hcr-pf-mic>&#127908;</button></div><button type="button" class="wi-hcr__preflight-join wiButton" data-wi-hcr-pf-join style="background:' + bg + ';color:' + fg + ';">' + t('join') + '</button></div>').show();
            });
            var vEl = $pf.find('[data-wi-hcr-pf-video]')[0];
            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                navigator.mediaDevices.getUserMedia({ video: true, audio: true }).then(function (s) {
                    stream = s;
                    if (vEl) {
                        vEl.srcObject = s;
                    }
                }).catch(function (err) {
                    $pf.find('[data-wi-hcr-pf-video]').hide();
                    $pf.find('[data-wi-hcr-pf-nocam]').show();
                    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                        $pf.find('[data-wi-hcr-pf-join]').before('<p class="wi-hcr__preflight-hint">' + t('cam_permission_denied') + '</p>');
                    }
                });
            }
            $pf.on('click', '[data-wi-hcr-pf-join]', joinRoom);
            $pf.on('click', '[data-wi-hcr-pf-cam]', function () {
                if (!stream) {
                    return;
                }
                camOn = !camOn;
                stream.getVideoTracks().forEach(function (t) {
                    t.enabled = camOn;
                });
                $(this).toggleClass('wi-hcr__preflight-toggle--off', !camOn);
            });
            $pf.on('click', '[data-wi-hcr-pf-mic]', function () {
                if (!stream) {
                    return;
                }
                micOn = !micOn;
                stream.getAudioTracks().forEach(function (t) {
                    t.enabled = micOn;
                });
                $(this).toggleClass('wi-hcr__preflight-toggle--off', !micOn);
            });
        }
        function joinRoom() {
            if (stream) {
                stream.getTracks().forEach(function (t) {
                    t.stop();
                });
                stream = null;
            }
            $pf.fadeOut(200, function () {
                $rm.show();
                mountRoom();
            });
        }
        function hcrEmbedUrl() {
            var subdomain = String(hmsData.subdomain || '').trim().replace(/^https?:\/\//i, '').replace(/\/+$/, '');
            if (!subdomain || !hmsData.roomCode) {
                return '';
            }
            if (subdomain.indexOf('.100ms.live') === -1) {
                subdomain = subdomain + '.app.100ms.live';
            }
            var url = new URL('https://' + subdomain + '/meeting/' + encodeURIComponent(hmsData.roomCode));
            if (hmsData.userName) {
                url.searchParams.set('name', hmsData.userName);
            }
            var wiNeedsPreflight = hmsData.isHost || !!hmsData.participantNeedsMedia;
            url.searchParams.set('skip_preview_headful', wiNeedsPreflight ? 'false' : 'true');
            return url.toString();
        }
        function mountRoom() {
            var el = document.getElementById('wi-hcr-hms-root');
            if (!el) {
                showError('Room element not found.');
                return;
            }
            var src = hcrEmbedUrl();
            if (!src) {
                showError('Video room is not ready yet.');
                return;
            }
            try {
                var iframe = document.createElement('iframe');
                iframe.src = src;
                iframe.allow = (hmsData.isHost || hmsData.participantNeedsMedia)
                    ? 'camera; microphone; autoplay; display-capture; clipboard-read; clipboard-write'
                    : 'autoplay';
                iframe.allowFullscreen = true;
                iframe.referrerPolicy = 'no-referrer-when-downgrade';
                iframe.title = '100ms live room';
                iframe.style.cssText = 'border:0;width:100%;height:100%;min-height:100%;display:block;';
                el.replaceChildren(iframe);
                iframe.addEventListener('load', function () {
                    iframe.classList.add('wi-hms-ready');
                });
            } catch (e) {
                showError('Failed to join: ' + e.message);
            }
            if (window.WiHcrLayout && window.WiHcrLayout.layout) {
                window.WiHcrLayout.layout();
            }
        }
        function showError(msg) {
            $pf.hide();
            $sk.hide();
            $er.find('[data-wi-hcr-hms-error-msg]').text(msg || 'Error');
            $er.show();
        }
        function retry() {
            $er.hide();
            $sk.show();
            sdkOk = false;
            stream = null;
            camOn = true;
            micOn = true;
            var idle = window.requestIdleCallback || function (cb) {
                setTimeout(cb, 200);
            };
            idle(loadSdk);
        }
        return { init: init };
    }());

    $(function () {
        if (document.querySelector('.wi-hcr') || document.querySelector('.wi-high-capacity-gb-shortcode-shell')) {
            window.WiHcrLayout = HcrVideoLayout;
            HcrVideoLayout.init();
        }
    });


    // ── HcrLegacy100ms — fill #vidBox for legacy HCR shortcode room ─────────
    var HcrLegacy100ms = (function () {
        var mo;
        var resizeTimer;

        function applyFill() {
            // Legacy room: no .wi-hcr__video--100ms wrapper, direct #vidBox
            var vb = document.getElementById('vidBox');
            if (!vb) { return; }

            // Height: from top of #vidBox to viewport bottom
            var topPos = vb.getBoundingClientRect().top;
            var availH = Math.max(220, window.innerHeight - Math.max(0, topPos));

            vb.style.height = availH + 'px';
            vb.style.maxHeight = availH + 'px';
            vb.style.overflow = 'hidden';
            vb.style.display = 'flex';
            vb.style.flexDirection = 'column';
            vb.style.alignItems = 'stretch';

            // HMS room root (legacy id: wi-hms-root)
            vb.querySelectorAll('#wi-hms-root, .wi-hms-root').forEach(function (r) {
                r.style.flex = '1 1 auto';
                r.style.width = '100%';
                r.style.height = '100%';
                r.style.minHeight = '0';
                r.style.display = 'flex';
                r.style.flexDirection = 'column';
            });

            // Iframes (HMS Prebuilt renders one)
            vb.querySelectorAll('iframe').forEach(function (f) {
                f.style.flex = '1 1 auto';
                f.style.width = '100%';
                f.style.height = '100%';
                f.style.minHeight = '100%';
                f.style.border = '0';
            });
        }

        function scheduleApply() {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(applyFill, 60);
        }

        function watchForMount(vb) {
            if (!vb || mo) { return; }
            mo = new MutationObserver(function () { applyFill(); });
            mo.observe(vb, { childList: true, subtree: true });
        }

        function init() {
            var vi = (cfg.video_integration || '').toLowerCase();
            if (vi.indexOf('100_ms') === -1 && vi.indexOf('100ms') === -1) { return; }
            // Skip if new room renderer is active (it has .wi-hcr__video--100ms)
            if (document.querySelector('.wi-hcr__video--100ms')) { return; }
            var vb = document.getElementById('vidBox');
            if (!vb) { return; }
            applyFill();
            watchForMount(vb);
            $(window).on('resize orientationchange', scheduleApply);
            if (typeof ResizeObserver !== 'undefined') {
                var ro = new ResizeObserver(scheduleApply);
                ro.observe(document.documentElement);
            }
        }

        return { init: init, applyFill: applyFill };
    }());

    $(window).on('load', function () {
        if (window.WiHcrLayout && window.WiHcrLayout.layout) {
            window.WiHcrLayout.layout();
        }
        // Legacy shortcode room (100ms): init fill + resize
        HcrLegacy100ms.init();

        var vi = $('[data-wi-hcr]').attr('data-video-integration') || (cfg.video_integration || '');
        if (vi.indexOf('100ms') !== -1 || vi.indexOf('100_ms') !== -1) {
            HcrVideo100ms.init();
        } else {
            HcrVideoYt.init();
        }
    });

    window.WiHcr = { VideoYt: HcrVideoYt, Video100ms: HcrVideo100ms, VideoLayout: HcrVideoLayout, Legacy100ms: HcrLegacy100ms };

    // HCR: attend tracking is handled globally by `wi-participant-attend-once.js` (passive Option A) to avoid player-specific gaps.

    // HCR: webinarignition-frontend is dequeued — still fire purchased webhook when TY sets #user-purchase-cookie (same as webinarignition-frontend.js).
    (function () {
        function runOrder() {
            var c = window.WI_HCR || {};
            var qs = '';
            try { qs = window.location.search || ''; } catch (e) { qs = ''; }
            if (/[?&]console(?:=|&|$)/.test(qs) || /[?&]preview(?:=|&|$)/.test(qs)) {
                return;
            }
            if (typeof jQuery === 'undefined' || !c.ajax_url || !c.nonce || !c.webinar_id || !c.track_order_lead) {
                return;
            }
            if (!document.getElementById('user-purchase-cookie')) {
                return;
            }
            jQuery.post(c.ajax_url, {
                action: 'webinarignition_track_order',
                security: c.nonce,
                id: c.webinar_id,
                lead: c.track_order_lead
            });
        }
        $(function () {
            setTimeout(runOrder, 1200);
        });
    }());

}(jQuery));
