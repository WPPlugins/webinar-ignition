/* global WEBINARIGNITION, io, jQuery */
(function ($) {
	'use strict';

	function cfg() {
		return window.WEBINARIGNITION || window.webinarData || {};
	}

	function webinarId() {
		var c = cfg();
		return String(c.webinarId || c.webinar_id || '');
	}

	function siteKey() {
		var c = cfg();
		return String(c.siteKey || c.site_key || '');
	}

	function socketPayloadMatchesThisWebinar(data) {
		if (!data || typeof data !== 'object') {
			return false;
		}
		var cur = webinarId();
		if (!cur || cur === 'undefined') {
			return false;
		}
		var expectedSk = siteKey();
		if (expectedSk && data.site_key !== undefined && String(data.site_key) !== expectedSk) {
			return false;
		}
		if (data.webinar_id !== undefined && String(data.webinar_id) === cur) {
			return true;
		}
		if (data.id !== undefined && data.id !== null) {
			var s = String(data.id);
			var m = /^webinarID-(\d+)$/i.exec(s);
			if (m && m[1] === cur) {
				return true;
			}
		}
		return !expectedSk && data.webinar_id === undefined && data.id === undefined;
	}

	function isPreview() {
		var c = cfg();
		if (c.is_preview === true || c.is_preview === 1 || c.is_preview === '1') {
			return true;
		}
		try {
			if (new URLSearchParams(window.location.search).get('preview') === 'true') {
				return true;
			}
		} catch (e) {
			// ignore
		}
		var lids = [];
		try {
			lids.push(new URLSearchParams(window.location.search).get('lid'));
		} catch (e2) {
			// ignore
		}
		lids.push(c.leadId, c.lead_id, c.lid);
		for (var i = 0; i < lids.length; i++) {
			if (lids[i] === undefined || lids[i] === null) {
				continue;
			}
			var s = String(lids[i]);
			if (s === '11111' || s === '[lead_id]') {
				return true;
			}
		}
		return false;
	}

	function ignoredRedirectMessage(status) {
		switch (String(status || '').toLowerCase()) {
			case 'countdown':
				return 'Redirect impulse to the thank-you page. Ignored.';
			case 'live':
				return 'Redirect impulse to the live room. Ignored.';
			case 'replay':
				return 'Redirect impulse to the replay. Ignored.';
			case 'closed':
				return 'Redirect impulse to the closed page. Ignored.';
			default:
				return 'Redirect impulse ignored.';
		}
	}

	function showPreviewToast(message) {
		var toast = document.createElement('div');
		toast.textContent = message;
		toast.style.cssText = 'position:fixed;top:20px;right:20px;background:#2196f3;color:#fff;padding:12px 20px;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,0.2);z-index:10000;font-size:14px;max-width:300px;word-wrap:break-word;';
		document.body.appendChild(toast);
		setTimeout(function () {
			if (toast.parentNode) {
				toast.parentNode.removeChild(toast);
			}
		}, 4000);
	}

	function isAdminLiveRoom() {
		var el = document.getElementById('is-user-admin');
		return !!(el && el.value === '1');
	}

	function normalizePayload(data) {
		if (!data || typeof data !== 'object') {
			return data;
		}
		if (data.data && typeof data.data === 'object') {
			return $.extend({}, data, data.data, data.data.data && typeof data.data.data === 'object' ? data.data.data : {});
		}
		return data;
	}

	function statusFromPayload(data) {
		if (!data || typeof data !== 'object') {
			return '';
		}
		return String(data.webinar_switch_status || data.webinar_switch || data.status || '').toLowerCase();
	}

	function isMasterSwitchPayload(data) {
		var action = String((data && (data.action || data.kind)) || '').toLowerCase();
		return action === 'webinar_status_updated' || action === 'master_switch_status_updated' || !!statusFromPayload(data);
	}


	function leadIdFromPage() {
		var c = cfg();
		var leadId = '';
		try {
			leadId = new URLSearchParams(window.location.search).get('lid') || '';
		} catch (e) {
			leadId = '';
		}
		if (!leadId && c.lead_id) {
			leadId = String(c.lead_id);
		}
		if (!leadId && window.WI_PARTICIPANT_ATTEND && window.WI_PARTICIPANT_ATTEND.lead_id) {
			leadId = String(window.WI_PARTICIPANT_ATTEND.lead_id);
		}
		return leadId;
	}

	function retryAttendOnLive() {
		if (window.__wiAttendedDone) {
			return;
		}
		if (typeof window.wiTryMarkLeadAttending === 'function') {
			window.wiTryMarkLeadAttending();
			return;
		}
		if (isPreview() || isAdminLiveRoom()) {
			return;
		}
		var c = cfg();
		var ajax = c.ajaxurl || c.ajax_url;
		var sec = c.nonce || c.security;
		var wid = webinarId();
		var leadId = leadIdFromPage();
		if (!ajax || !sec || !wid || !leadId) {
			return;
		}
		$.post(ajax, {
			action: 'webinarignition_lead_mark_attending',
			nonce: sec,
			webinar_id: wid,
			lead_id: leadId
		}).done(function (resp) {
			if (resp && resp.success) {
				window.__wiAttendedDone = true;
			}
		});
	}

	function isConfirmedThankYouRequest() {
		try {
			var params = new URLSearchParams(window.location.search);
			return params.has('confirmed') || params.has('thankyou');
		} catch (e) {
			return false;
		}
	}

	function buildFallbackUrl(status) {
		var normalized = String(status || '').toLowerCase();
		var current = new URL(window.location.href);
		var params = current.searchParams;
		params.delete('live');
		params.delete('replay');
		params.delete('countdown');
		params.delete('confirmed');
		params.delete('watch_type');
		params.delete('wi_state');
		params.set('webinar', '');
		if (normalized === 'live') {
			params.set('wi_state', 'live');
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			params.set('live', '');
			params.set('watch_type', 'live');
		} else if (normalized === 'replay') {
			params.set('wi_state', 'replay');
			params.set('replay', '');
		} else if (normalized === 'countdown') {
			params.set('countdown', '');
		}
		return current.toString();
	}

	function redirectForStatus(status) {
		if (isPreview()) {
			showPreviewToast(ignoredRedirectMessage(status));
			return;
		}
		var normalized = String(status || '').toLowerCase();
		if (!normalized) {
			return;
		}
		var masterUrls = cfg().masterSwitchUrls || {};
		var params = new URLSearchParams(window.location.search);
		var wiState = String(params.get('wi_state') || '').toLowerCase();
		var currentLive = params.has('live') || wiState === 'live';
		var currentReplay = params.has('replay') || wiState === 'replay';
		var currentCountdown = params.has('confirmed') || params.has('thankyou') || params.has('countdown');
		if (normalized === 'live') {
			retryAttendOnLive();
		}
		if ((normalized === 'live' && currentLive) || (normalized === 'replay' && currentReplay) || (normalized === 'countdown' && currentCountdown)) {
			return;
		}
		var targetUrl = masterUrls[normalized] || '';
		if ( ! targetUrl ) {
			targetUrl = buildFallbackUrl(normalized);
		}
		if (targetUrl && targetUrl !== window.location.href) {
			window.location.href = targetUrl;
		}
	}

	function handleMasterSwitchPayload(data) {
		data = normalizePayload(data);
		if (!socketPayloadMatchesThisWebinar(data)) {
			return false;
		}
		if (!isMasterSwitchPayload(data)) {
			return false;
		}
		var status = statusFromPayload(data);
		if (!status) {
			return false;
		}
		window.WEBINARIGNITION = window.WEBINARIGNITION || cfg();
		window.WEBINARIGNITION.webinar_switch_status = status;
		redirectForStatus(status);
		return true;
	}

	var pollInterval = null;
	var socket = null;

	function startPolling() {
		if (pollInterval) {
			return;
		}
		pollInterval = setInterval(function () {
			var c = cfg();
			var ajax = c.ajaxurl || c.ajax_url;
			var sec = c.nonce || c.security;
			var wid = webinarId();
			if (!ajax || !sec || !wid) {
				return;
			}
			$.post(ajax, {
				action: 'webinarignition_get_master_switch_status',
				security: sec,
				id: wid
			}).done(function (res) {
				if (res && res.webinar_switch_status) {
					handleMasterSwitchPayload({
						webinar_id: wid,
						webinar_switch_status: res.webinar_switch_status
					});
				}
			});
		}, 8000);
	}

	function stopPolling() {
		if (pollInterval) {
			clearInterval(pollInterval);
			pollInterval = null;
		}
	}

	function joinWebinarRoom() {
		if (!socket) {
			return;
		}
		var payload = { webinar_id: webinarId() };
		var sk = siteKey();
		if (sk) {
			payload.site_key = sk;
		}
		socket.emit('join_ms_room', payload);
	}

	function bindSocketEvents() {
		if (!socket) {
			return;
		}
		socket.on('connect', function () {
			stopPolling();
			joinWebinarRoom();
		});
		socket.on('cta_updated', function (data) {
			handleMasterSwitchPayload(normalizePayload(data));
		});
		socket.on('questions_refresh', function (data) {
			handleMasterSwitchPayload(normalizePayload(data));
		});
		socket.on('webinar_updated', function (data) {
			handleMasterSwitchPayload(normalizePayload(data));
		});
		socket.on('disconnect', function () {
			startPolling();
		});
	}

	function startSocket() {
		var c = cfg();
		if (typeof io === 'undefined' || !parseInt(c.enableThirdPartyServer, 10)) {
			startPolling();
			return;
		}
		var rawBase = c.nodeSocketBaseUrl || 'https://rt.webinarignition.com/';
		var socketUrl = String(rawBase).endsWith('/') ? rawBase : (rawBase + '/');
		var token = c.nodeSocketToken || '';
		var licenseToken = c.nodeLicenseToken || '';
		try {
			var authPayload = {};
			if (token) {
				authPayload.token = token;
			}
			if (licenseToken) {
				authPayload.license_token = licenseToken;
			}
			socket = io(socketUrl, {
				transports: ['websocket', 'polling'],
				reconnection: true,
				auth: authPayload
			});
			bindSocketEvents();
		} catch (e) {
			startPolling();
		}
	}

	$(function () {
		if (!webinarId()) {
			return;
		}
		startSocket();
		startPolling();
	});
}(jQuery));
