/**
 * 100ms Prebuilt embed via iframe (stable, supported).
 * Avoids esm.sh dependency drift and multi-MB Roomkit bundles on live pages.
 *
 * Required from window.WI_HMS:
 *  - roomCode  (string, required) e.g. "mzw-yfol-jkw"
 *  - subdomain (string, required) e.g. "your-team.app.100ms.live"
 *  - userName  (string)            display name preselect (?name=)
 *  - previewAutoStart (bool)       hide WI Join wrap and embed immediately
 *  - isHost, participantNeedsMedia (bool) control prejoin / iframe allow
 *
 * Served as .js via admin-ajax.php?action=wi_hms_live_esm
 */
const mount = document.getElementById('wi-hms-root');
const btn = document.getElementById('wi-hms-join-btn');
const cfg = window.WI_HMS || {};

let hmsMountStarted = false;

function buildEmbedUrl() {
	let subdomain = String(cfg.subdomain || '').trim();
	if (!subdomain) {
		return '';
	}
	subdomain = subdomain.replace(/^https?:\/\//i, '').replace(/\/+$/, '');
	const roomPath = '/meeting/' + encodeURIComponent(cfg.roomCode);
	const url = new URL('https://' + subdomain + roomPath);
	if (cfg.userName) {
		url.searchParams.set('name', cfg.userName);
	}
	const wiNeedsPreflight = cfg.isHost || !!cfg.participantNeedsMedia;
	url.searchParams.set('skip_preview_headful', wiNeedsPreflight ? 'false' : 'true');
	return url.toString();
}

function buildIframeAllow() {
	if (cfg.isHost || cfg.participantNeedsMedia) {
		return 'camera; microphone; autoplay; display-capture; clipboard-read; clipboard-write';
	}
	return 'autoplay';
}

function showError(messageKey) {
	const err = document.getElementById('wi-hms-join-error');
	if (err) {
		const i18n = window.WI_HMS_I18N || {};
		err.textContent =
			(messageKey && i18n[messageKey]) ||
			i18n.missingRoomOrName ||
			'Video room is not ready yet. Save the webinar in the dashboard, then reload.';
	}
	document.getElementById('wi-hms-join-wrap')?.removeAttribute('hidden');
}

function start() {
	if (hmsMountStarted) {
		return;
	}
	if (!mount || !cfg.roomCode || !cfg.userName) {
		showError('missingRoomOrName');
		return;
	}
	const src = buildEmbedUrl();
	if (!src) {
		showError('missingRoomOrName');
		return;
	}
	hmsMountStarted = true;
	if (btn) {
		btn.disabled = true;
	}
	document.getElementById('wi-hms-join-wrap')?.setAttribute('hidden', 'hidden');

	mount.style.position = mount.style.position || 'relative';
	mount.style.minHeight = mount.style.minHeight || '480px';
	mount.style.height = mount.style.height || '100%';

	const iframe = document.createElement('iframe');
	iframe.src = src;
	iframe.allow = buildIframeAllow();
	iframe.allowFullscreen = true;
	iframe.referrerPolicy = 'no-referrer-when-downgrade';
	iframe.title = '100ms live room';
	iframe.style.cssText = 'border:0;width:100%;height:100%;min-height:inherit;display:block;';
	mount.replaceChildren(iframe);
	iframe.addEventListener('load', function () {
		iframe.classList.add('wi-hms-ready');
	});
}

if (btn) {
	btn.addEventListener('click', start);
}

if (cfg.previewAutoStart && mount) {
	queueMicrotask(start);
}
