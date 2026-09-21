/**
 * CTA video player mute/unmute wiring (registration / thank-you pages, and any
 * context that renders the CTA video area from webinarignition_get_video_area()).
 *
 * Handles both CTA video shapes rendered by webinarignition_get_video_area():
 *
 *  - Native <video autoplay muted> (#wi_ctaVideoPlayer): playback starts browser-native —
 *    no JavaScript, no load order, no dependency on a library — and is therefore immune
 *    to defer/delay/concatenate reordering by cache/optimizer plugins.
 *  - YouTube embed iframe (iframe[data-wi-cta-youtube="1"] inside #wi_ctaVideo): the iframe
 *    autoplays muted via its URL params, "Audio On" unmutes through the YouTube postMessage
 *    command API — same on/off button pair as the native player.
 *
 * This file only wires the mute/unmute buttons and the resume memo, and restores a src that a
 * lazy-load plugin may have moved to data-* attributes. Pages that load registration-page.js
 * (which wires the YouTube pair itself) never double-bind: the first wiring sets
 * data-wi-mute-wired on #wi_ctaVideo and the second one skips.
 */
(function () {
	'use strict';

	function boot() {
		var root = document.getElementById('wi_ctaVideo');
		var video = document.getElementById('wi_ctaVideoPlayer');
		var yt = root ? root.querySelector('iframe[data-wi-cta-youtube="1"]') : null;
		if (!video && !yt) {
			return;
		}
		// Idempotency: whichever wiring runs first (this file or registration-page.js) wins.
		if (root && root.getAttribute('data-wi-mute-wired') === '1') {
			return;
		}

		var unmute = root ? root.querySelector('.wi_videoPlayerUnmute') : null;
		var mute = root ? root.querySelector('.wi_videoPlayerMute') : null;
		var replay = root ? root.querySelector('.wi_videoPlayerReplay') : null;

		function show(el, on) {
			if (el) {
				el.style.display = on ? 'block' : 'none';
			}
		}

		// Initial state: autoplay muted (via the HTML attribute), show "Audio On".
		show(mute, false);
		show(unmute, true);

		if (yt) {
			// YouTube embed: unmute via the postMessage command API — the iframe already plays
			// itself, so no play() call (mirrors the pair in registration-page.js).
			var ytCommand = function (func) {
				try {
					yt.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: '' }), '*');
				} catch (e) {
					// cross-origin postMessage failures are non-fatal — the button just stays visible.
				}
			};
			if (unmute) {
				unmute.addEventListener('click', function (e) {
					e.preventDefault();
					ytCommand('unMute');
					show(unmute, false);
					show(mute, true);
				});
			}
			if (mute) {
				mute.addEventListener('click', function (e) {
					e.preventDefault();
					ytCommand('mute');
					show(mute, false);
					show(unmute, true);
				});
			}
			if (root) {
				root.setAttribute('data-wi-mute-wired', '1');
			}
			return;
		}

		// Restore src if a lazy-load plugin moved it to a data-* attribute.
		var fallbacks = ['data-wi-cta-url', 'data-breeze', 'data-src', 'data-lazy-src', 'data-lazyload', 'data-original'];
		if (!video.getAttribute('src')) {
			for (var i = 0; i < fallbacks.length; i++) {
				var url = video.getAttribute(fallbacks[i]);
				if (url) {
					video.setAttribute('src', url);
					break;
				}
			}
		}

		function play() {
			var p = video.play();
			if (p && typeof p.catch === 'function') {
				p.catch(function () {
					video.muted = true;
					var p2 = video.play();
					if (p2 && typeof p2.catch === 'function') {
						p2.catch(function () { /* no-op */ });
					}
				});
			}
		}

		if (unmute) {
			unmute.addEventListener('click', function (e) {
				e.preventDefault();
				video.muted = false;
				play();
				show(unmute, false);
				show(mute, true);
			});
		}
		if (mute) {
			mute.addEventListener('click', function (e) {
				e.preventDefault();
				video.muted = true;
				show(mute, false);
				show(unmute, true);
			});
		}

		// Resume memo.
		try {
			var saved = localStorage.getItem('wi_ctaVideoPlayer_time');
			if (saved) {
				video.currentTime = parseFloat(saved) || 0;
			}
			video.addEventListener('timeupdate', function () {
				try {
					localStorage.setItem('wi_ctaVideoPlayer_time', String(video.currentTime));
				} catch (e) { /* no-op */ }
			});
			video.addEventListener('ended', function () {
				try {
					localStorage.removeItem('wi_ctaVideoPlayer_time');
				} catch (e) { /* no-op */ }
				show(replay, true);
			});
			if (replay) {
				replay.addEventListener('click', function (e) {
					e.preventDefault();
					show(replay, false);
					video.currentTime = 0;
					play();
				});
			}
		} catch (e) { /* no-op */ }

		if (root) {
			root.setAttribute('data-wi-mute-wired', '1');
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
