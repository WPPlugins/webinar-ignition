/**
 * Was kann dieser Browser, und was fehlt hier? (Tobias 2026-11-10, Fassung 12.11.2026)
 *
 * Warum im Browser und nicht am Server: der User-Agent ist eingefroren (seit Chrome 110 steht
 * auf jedem Android "Android 10; K") und sagt nichts ueber Faehigkeiten. Was geht, weiss nur
 * der Browser selbst.
 *
 * Grundsatz (Tobias 12.11.2026): im Plugin wird die Faehigkeit geprueft, nicht der Browser
 * gesperrt. Keine Blockliste auf Namen. Firefox 160 erkennt seit 10.11.2026 lokal, was gestern
 * unmoeglich war; was da ist, wird benutzt, auch bei unbekanntem Namen. Der Name dient dem
 * Abzeichen und der Kennung.
 *
 * Kein gruener Fall (Tobias 12.11.2026): ist der Browser in Ordnung, erscheint gar nichts.
 * Die Meldung traegt nur die Zeilen, die hier fehlen, darunter die Handlungszeile und den
 * Knopf "Verstanden". Ein Satz statt einer Liste war der Entwurf davor.
 *
 * Merker je Konto und Browser (Plan §10 Punkt 4c): die Kennung besteht aus Browser-Name,
 * gemessenen Faehigkeiten und einem kurzen Hash. Der Server schickt die gesehenen Kennungen
 * im data-Attribut `data-wi-seen` mit; hier wird verglichen. Wechselt der Host Safari →
 * Firefox → Chrome, ist jede Kennung neu, also erscheint die Meldung je einmal. Lernt ein
 * Browser etwas dazu, aendert sich die Kennung ebenfalls. `localStorage` ist die zweite
 * Sicherung. Nur wenn wirklich etwas fehlt, wird gemerkt.
 *
 * Whisper ist kein Ersatz fuer den Mitlauf (Tobias 12.11.2026): der record-Weg wertet den
 * ganzen Block erst nach dem Stopp aus. Ohne Echtzeit kein Mitlauf.
 */
(function () {
	'use strict';

	var cache = null;

	function hasBrand(pattern) {
		var brands = (navigator.userAgentData && navigator.userAgentData.brands) || [];
		for (var i = 0; i < brands.length; i++) {
			if (brands[i] && pattern.test(String(brands[i].brand || ''))) {
				return true;
			}
		}
		return false;
	}

	function detect() {
		var ua = navigator.userAgent || '';
		var isIOS = /iPad|iPhone|iPod/.test(ua) ||
			(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
		var isAndroid = /Android/i.test(ua);
		var isFirefox = /Firefox\/|FxiOS\//.test(ua);
		var isEdge = /Edg\//.test(ua) || hasBrand(/Microsoft Edge/i);
		var isOpera = /OPR\/|Opera/.test(ua) || hasBrand(/Opera/i);
		var isBrave = !!(navigator.brave && typeof navigator.brave.isBrave === 'function');
		var isChromiumUA = /Chrome\/|Chromium\/|CriOS\//.test(ua);
		var isSafari = !isFirefox && !isEdge && !isOpera && !isChromiumUA && /Safari\//.test(ua);
		var isChrome = isChromiumUA && !isEdge && !isOpera && !isSafari && !isBrave;
		var isMobile = isIOS || isAndroid || /Mobile|Tablet/.test(ua);

		var media = navigator.mediaDevices || null;
		var displayMedia = !!(media && typeof media.getDisplayMedia === 'function');
		var getUserMedia = !!(media && typeof media.getUserMedia === 'function');
		var mediaRecorder = typeof window.MediaRecorder === 'function' && getUserMedia;
		var audioContext = !!(window.AudioContext || window.webkitAudioContext);
		var speechInterface = !!(window.SpeechRecognition || window.webkitSpeechRecognition);

		// Tab-Ton ist Browser-Technik: nur Chromium liefert beim Teilen eine Tonspur.
		var chromium = isChromiumUA || isEdge || isOpera || isBrave;
		// Brave hat die Schnittstelle, der Dienst dahinter ist gesperrt (gemessen).
		// Liegt wi-voice-input vor, entscheidet das Modul; ohne Modul bleibt die lokale Pruefung.
		var speech = speechInterface && !isBrave;
		var voice = window.wiVoice;
		if (voice && typeof voice.live === 'function') {
			speech = !!voice.live();
		}

		function browserName() {
			if (isBrave) { return 'Brave'; }
			if (isEdge) { return 'Edge'; }
			if (isOpera) { return 'Opera'; }
			if (isChrome) { return 'Chrome'; }
			if (isSafari) { return 'Safari'; }
			if (isFirefox) { return 'Firefox'; }
			return chromium ? 'Chromium' : 'Browser';
		}

		return {
			name: browserName(),
			chromium: chromium,
			displayMedia: displayMedia,
			getUserMedia: getUserMedia,
			mediaRecorder: mediaRecorder,
			audioContext: audioContext,
			speechInterface: speechInterface,
			speech: speech,
			// Wort-Mitlauf: Echtzeit-Erkennung oder nichts.
			follow: speech,
			shareAudio: displayMedia && chromium,
			brave: isBrave,
			isMobile: isMobile,
			isIOS: isIOS,
			isAndroid: isAndroid
		};
	}

	function abilities() {
		if (!cache) {
			cache = detect();
		}
		return cache;
	}

	// Kurzer Hash ueber die Kennung: gleiche Faehigkeiten, gleiche Kennung, andere nicht.
	function shortHash(text) {
		var hash = 5381;
		for (var i = 0; i < text.length; i++) {
			hash = ((hash << 5) + hash + text.charCodeAt(i)) & 0xffffffff;
		}
		return (hash >>> 0).toString(36);
	}

	var kennungCache = '';

	function kennung() {
		if (kennungCache) {
			return kennungCache;
		}
		var a = abilities();
		var base = [
			String(a.name || 'browser').toLowerCase(),
			a.displayMedia ? '1' : '0',
			a.shareAudio ? '1' : '0',
			a.speech ? '1' : '0',
			a.mediaRecorder ? '1' : '0'
		].join('|');
		kennungCache = base + '|' + shortHash(base + '|' + (a.audioContext ? '1' : '0'));
		return kennungCache;
	}

	function seenIn(box) {
		var raw = (box && box.getAttribute('data-wi-seen')) || '';
		if (!raw) {
			return false;
		}
		var list = raw.split(',');
		for (var i = 0; i < list.length; i++) {
			if (list[i] === kennung()) {
				return true;
			}
		}
		return false;
	}

	function storageKey(context, webinarId, id) {
		if ('room' === context) {
			return 'wi_bh_room_' + (webinarId || '0') + '_' + id;
		}
		return 'wi_bh_pre_' + id;
	}

	function storedLocally(context, webinarId) {
		try {
			return window.localStorage.getItem(storageKey(context, webinarId, kennung())) === '1';
		} catch (e) {
			return false;
		}
	}

	function remember(context, webinarId) {
		try {
			window.localStorage.setItem(storageKey(context, webinarId, kennung()), '1');
		} catch (e) {}
		var i18n = window.wiBrowserHintI18n || {};
		if (!i18n.ajaxUrl || !window.fetch) {
			return;
		}
		var data = new FormData();
		data.append('action', 'wi_browser_hint_seen');
		data.append('nonce', i18n.nonce || '');
		data.append('context', context);
		data.append('webinar', String(webinarId || 0));
		data.append('kennung', kennung());
		window.fetch(i18n.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data }).catch(function () {});
	}

	function placeAboveRoom(box) {
		// Der Kasten nimmt sich seinen Platz ueber der Anbieter-Flaeche: direkt vor #wi-hms-root
		// einsetzen, damit der Raum darunter um genau diese Hoehe schrumpft und nichts verdeckt.
		var root = document.getElementById('wi-hms-root');
		if (!root || !root.parentNode) {
			return;
		}
		if (box.parentNode === root.parentNode && box.nextSibling === root) {
			return;
		}
		root.parentNode.insertBefore(box, root);
	}

	var i18n = window.wiBrowserHintI18n || {};

	/**
	 * Ohne HTTPS sperrt der Browser das Mikrofon; dann gibt es nur diese eine Zeile.
	 *
	 * @return {boolean}
	 */
	function isInsecure() {
		var voice = window.wiVoice;
		return !!(voice && typeof voice.context === 'function' && voice.context() !== 'secure');
	}

	/**
	 * Die Zeilen, die hier fehlen, in der Reihenfolge von Tobias (12.11.2026).
	 * Was vorhanden ist, wird nicht erwaehnt.
	 *
	 * @return {Array} Beschriftungen.
	 */
	function missingLines() {
		if (isInsecure()) {
			return [i18n.lineHttps || ''];
		}
		var a = abilities();
		var lines = [];
		if (!a.displayMedia) {
			lines.push(i18n.lineShare || '');
		} else if (!a.shareAudio) {
			lines.push(i18n.lineAudio || '');
		}
		if (!a.speech) {
			lines.push(i18n.lineFollow || '');
			lines.push(i18n.lineSpeech || '');
		}
		return lines.filter(function (line) { return !!line; });
	}

	function fill(box, context, webinarId) {
		if (seenIn(box) || storedLocally(context, webinarId)) {
			return;
		}
		var lines = missingLines();
		if (!lines.length) {
			// In Ordnung: keine Meldung, kein Merker (Tobias 12.11.2026).
			return;
		}
		var a = abilities();
		var badge = box.querySelector('.wi-bh__badge');
		var lead = box.querySelector('.wi-bh__lead');
		var list = box.querySelector('.wi-bh__list');
		var action = box.querySelector('.wi-bh__action');
		var ok = box.querySelector('.wi-bh__ok');
		if (badge) {
			badge.textContent = a.name;
		}
		if (lead) {
			// Ganzsatz ueber der Liste (Tobias 12.11.2026): "Brave kann nicht:".
			lead.textContent = (i18n.leadNo || '%s can\'t:').replace('%s', a.name);
		}
		if (list) {
			for (var i = 0; i < lines.length; i++) {
				var li = document.createElement('li');
				li.textContent = lines[i];
				list.appendChild(li);
			}
		}
		if (action) {
			// S4: der Handgriff gehoert zur Spracheingabe. Ohne HTTPS hilft er nicht, und fehlt
			// nur das Teilen oder der Ton, haette er mit dem Grund nichts zu tun; das leere
			// Element verschwindet per CSS (.wi-bh__action:empty).
			action.textContent = (isInsecure() || a.speech) ? '' : (i18n.actionLine || '');
		}
		if (ok) {
			ok.textContent = i18n.dismiss || 'Got it';
			ok.addEventListener('click', function (event) {
				var wrap = event.currentTarget.parentNode;
				wrap.hidden = true;
				wrap.classList.remove('is-shown');
			});
		}
		if ('room' === context) {
			placeAboveRoom(box);
		}
		box.hidden = false;
		box.classList.add('is-shown');
		remember(context, webinarId);
	}

	window.wiBrowserAbilities = abilities;
	window.wiBrowserHint = {
		abilities: abilities,
		kennung: kennung,
		seenIn: seenIn,
		storedLocally: storedLocally,
		missingLines: missingLines,
		remember: remember
	};
	// Alter Name, bleibt lesbar.
	window.WI_BROWSER = abilities();

	var boxes = document.querySelectorAll('[data-wi-browser-hint]');
	for (var i = 0; i < boxes.length; i++) {
		var box = boxes[i];
		var context = box.getAttribute('data-wi-browser-hint') === 'room' ? 'room' : 'preflight';
		var webinarId = box.getAttribute('data-webinar') || '0';
		fill(box, context, webinarId);
	}
})();
