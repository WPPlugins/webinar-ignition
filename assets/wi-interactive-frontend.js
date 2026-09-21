/* Phase 1 Interactive Webinar — participant overlay.
 * Listens on its own Socket.IO connection for host-fired interactive triggers
 * (data.type === 'wi_interactive') and lets the participant answer. No PII.
 */
(function ($) {
	'use strict';

	var C = window.WI_INTERACTIVE;
	if (!C || !C.webinar_id) {
		return;
	}
	var T = C.translations || {};
	// Icons arrive as ready-made markup from the plugin's own SVG set. Missing entry means
	// no icon, never a broken image.
	var ICONS = C.icons || {};
	function icon(name) {
		return ICONS[name] ? ICONS[name] + ' ' : '';
	}

	var $overlay = $('#wiInteractiveOverlay');
	if (!$overlay.length) {
		return;
	}
	var $body = $('#wiInteractiveBody');
	var active = null; // { type, segment }
	var slideJsonHandled = {};
	var interests = {}; // segment -> slide name (this session's, kept locally = private to participant)
	var hoverTimer = null;
	var hoverEnterAt = 0;

	// ── Post an answer to the relay (no PII: kind + segment + value) ──
	function send(kind, value) {
		if (!active) return;
		var payload = {
			kind: kind,
			webinar_id: C.webinar_id,
			segment: active.segment || '',
			value: value
		};
		var url = C.wi_signal_url;
		if (window.fetch && url) {
			var headers = { 'Content-Type': 'application/json' };
			// Licence token (Stufe 3): the relay verifies it when present; after the
			// transition window a browser without one is refused (minimal signals only).
			if (C.node_license_token) {
				headers['Authorization'] = 'Bearer ' + C.node_license_token;
			}
			fetch(url, {
				method: 'POST',
				headers: headers,
				body: JSON.stringify(payload)
			}).catch(function () {});
		} else if (url) {
			$.post(url, JSON.stringify(payload)).fail(function () {});
		}
	}

	function show(kind, segment) {
		active = { type: kind, segment: segment };
		$overlay.removeClass('wi-interactive-hidden');
	}

	function hide() {
		active = null;
		$overlay.addClass('wi-interactive-hidden');
	}

	function esc(s) {
		return $('<div>').text(s || '').html();
	}

	// ── Trigger renderers ──
	function renderCta(trig, segment) {
		var label = trig.label || T.open || 'Open';
		var url = trig.url || '#';
		$body.html(
			'<p class="wi-interactive-question">' + (trig.message ? esc(trig.message) : '') + '</p>' +
			'<a class="wi-interactive-btn wi-interactive-cta" href="#" data-url="' + esc(url) + '">' + esc(label) + '</a>'
		);
		show('cta', segment);
		$body.find('.wi-interactive-cta').on('click', function (e) {
			e.preventDefault();
			send('cta_click', label);
			window.open($(this).attr('data-url'), '_blank');
			hide();
		});
	}

	function renderPoll(trig, segment) {
		$body.html(
			'<p class="wi-interactive-question">' + esc(trig.question || '') + '</p>' +
			'<input type="text" class="wi-interactive-input" maxlength="140" placeholder="' + esc(T.prompt || 'Type your answer') + '">' +
			'<button type="button" class="wi-interactive-btn wi-interactive-send">' + esc(T.send || 'Send') + '</button>'
		);
		show('poll', segment);
		$body.find('.wi-interactive-send').on('click', function () {
			var v = $body.find('.wi-interactive-input').val();
			if (!v) return;
			send('poll', v);
			$body.html('<p class="wi-interactive-thanks">' + esc(T.answered || 'Answer sent') + '</p>');
		});
		$body.find('.wi-interactive-input').on('keydown', function (e) {
			if (e.key === 'Enter') {
				e.preventDefault();
				$body.find('.wi-interactive-send').trigger('click');
			}
		});
	}

	function renderThumbs(trig, segment) {
		$body.html(
			'<p class="wi-interactive-question">' + esc(trig.question || T.feel || 'Is this useful?') + '</p>' +
			'<div class="wi-interactive-thumbs">' +
				'<button type="button" class="wi-interactive-btn wi-interactive-thumb up">' + icon('thumbs-up') + esc(T.like || 'Yes') + '</button>' +
				'<button type="button" class="wi-interactive-btn wi-interactive-thumb down">' + icon('thumbs-down') + esc(T.dislike || 'No') + '</button>' +
			'</div>'
		);
		show('thumbs', segment);
		$body.find('.wi-interactive-thumb').on('click', function () {
			var dir = $(this).hasClass('up') ? 'up' : 'down';
			send('thumbs', dir);
			$body.html('<p class="wi-interactive-thanks">' + esc(T.thanks || 'Thanks!') + '</p>');
		});
	}

	// A minimal, self-contained animated slide used whenever the host's trigger carries no
	// hand-crafted html. Pure SVG + embedded CSS so it scales to any resolution via viewBox;
	// the host's AI-built slides (from the launch kit) replace this for real webinars.
	function buildSlide(name) {
		var safe = esc(name || 'Slide');
		return '<div class="wi-slide-card" style="max-width:100%;">'
			+ '<svg viewBox="0 0 400 225" style="width:100%;height:auto;display:block;border-radius:8px;background:linear-gradient(135deg,#102a43 0%,#1c3d5a 60%,#24527a 100%);" aria-role="img">'
			+ '<defs>'
			+ '<linearGradient id="wig1" x1="0" y1="0" x2="1" y2="1">'
			+ '<stop offset="0%" stop-color="#2294e0"/><stop offset="100%" stop-color="#6cc7ff"/>'
			+ '</linearGradient>'
			+ '<style>@keyframes wiPulse{0%{opacity:.25;transform:scale(.85)}50%{opacity:.9;transform:scale(1.06)}100%{opacity:.25;transform:scale(.85)}}'
			+ '.wi-dot{animation:wiPulse 2.4s ease-in-out infinite;transform-origin:center}</style>'
			+ '</defs>'
			+ '<circle class="wi-dot" cx="200" cy="110" r="46" fill="url(#wig1)" style="animation-delay:0s"/>'
			+ '<circle class="wi-dot" cx="200" cy="110" r="34" fill="rgba(255,255,255,.95)" style="animation-delay:.3s"/>'
			+ '<text x="200" y="120" text-anchor="middle" font-family="system-ui" font-size="22" font-weight="700" fill="#102a43" style="animation:wiPulse 2.4s ease-in-out infinite;animation-delay:.6s">' + safe + '</text>'
			+ '</svg>'
			+ '<div class="wi-slide-hover-hit" style="margin-top:8px;font-size:13px;color:#2271b1;text-align:center;padding:10px;border:1px dashed #c3c4c7;border-radius:8px;cursor:pointer">'
			+ esc(T.more || '↗ More details — hover to see more') + '</div>'
			+ '</div>';
	}

	// Hover-tracking: a slide counts as interesting when the participant stays on it
	// (hovered the card or its details area) for at least the hold window. Sends once per
	// slide so aggregated scores reflect interested people, not frantic mouse movement.
	function armHoverTracking() {
		var hold = 350;
		$('#wiInteractiveBody').off('mouseenter.wiSlide mouseleave.wiSlide');
		$('#wiInteractiveBody')
			.on('mouseenter.wiSlide', function () {
				if (hoverTimer) return;
				hoverEnterAt = Date.now();
				hoverTimer = window.setTimeout(function () {
					hoverTimer = null;
					if (active && active.type === 'slide') {
						send('slide_hover', active.value || '');
						slideJsonHandled.hover = true;
					}
				}, hold);
			})
			.on('mouseleave.wiSlide', function () {
				if (hoverTimer) {
					window.clearTimeout(hoverTimer);
					hoverTimer = null;
				}
			});
	}

	function renderSlide(trig, segment) {
		var name = trig.question || trig.name || (T.slide_label || 'Slide');
		var html = (trig.slide_html && String(trig.slide_html).trim()) || buildSlide(name);
		$body.html(html);
		show('slide', segment);
		active.value = name;
		slideJsonHandled.hover = false;
		slideJsonHandled.click = false;

		// "See more" detail area — strongest sign of interest.
		$body.off('click.wiSlideMore', '.wi-slide-hover-hit').on('click.wiSlideMore', '.wi-slide-hover-hit', function () {
			if (!slideJsonHandled.click) {
				slideJsonHandled.click = true;
				send('slide_click', name);
			}
		});
		armHoverTracking();

		// Privately collect for the participant's own "my interests" card (not sent per-keyed).
		if (!interests[segment] && name) {
			interests[segment] = name;
		}
	}

	// Participant-facing summary of what held their interest this session. Shows only the
	// slides they interacted with (stored locally), plus nothing else — Option A: no dossier.
	function openInterests() {
		$overlay.removeClass('wi-interactive-hidden');
		var names = Object.keys(interests)
			.filter(function (k) { return !!interests[k]; })
			.map(function (k) { return interests[k]; });
		var heading = T.my_interests || 'Your interests this session';
		var empty = $('<div>').text(T.no_interests || 'You have not explored any interactive slide yet.').html();
		var body = names.length
			? '<ul style="margin:4px 0 0;padding-left:18px;line-height:1.7">'
				+ names.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('')
				+ '</ul>'
			: '<p style="margin:4px 0;color:#646970">' + empty + '</p>';
		$body.html(
			'<p class="wi-interactive-question">' + esc(heading) + '</p>' + body +
			'<div style="margin-top:12px"><button type="button" class="wi-interactive-btn wi-interactive-thanks">' + esc(T.close || 'Close') + '</button></div>'
		);
		// Attach to the current window (the overlay stays put).
		$body.find('.wi-interactive-thanks').on('click', hide);
	}

	function renderTrigger(data) {
		var trig = data && data.trigger ? data.trigger : null;
		if (!trig || !trig.type) return;
		var segment = data.segment || '';
		switch (trig.type) {
			case 'cta': renderCta(trig, segment); break;
			case 'poll': renderPoll(trig, segment); break;
			case 'thumbs': renderThumbs(trig, segment); break;
			case 'slide': renderSlide(trig, segment); break;
		}
	}

	// ── Close ──
	$('#wiInteractiveClose').on('click', hide);

	// "My interests" — participant-facing summary lives on a floating button, always reachable.
	$('#wiInteractiveInterestsBtn').on('click', openInterests);

	// ── Socket ──
	function connect() {
		if (!window.io || !C.node_socket_base_url) return;
		var socket = window.io(C.node_socket_base_url, {
			transports: ['websocket', 'polling'],
			auth: { token: C.node_socket_token || '', license_token: C.node_license_token || '' }
		});
		socket.on('connect', function () {
			socket.emit('join_webinar', { webinar_id: C.webinar_id, site_key: C.site_key || '' });
		});
		socket.on('cta_updated', function (notification) {
			var data = notification && notification.data ? notification.data : notification;
			if (!data) return;
			// Only the interactive triggers we own — ignore the legacy CTA payloads.
			if (data.type === 'wi_interactive' && data.trigger) {
				renderTrigger(data);
			} else if (data.type && data.trigger && (data.type === 'poll' || data.type === 'thumbs' || data.type === 'cta' || data.type === 'slide')) {
				renderTrigger(data);
			}
		});
	}
	if (document.readyState !== 'loading') {
		connect();
	} else {
		$(document).ready(connect);
	}
})(jQuery);