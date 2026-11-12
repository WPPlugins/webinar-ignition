/**
 * Welcher Browser ist das, und was kann er? (Tobias 2026-11-10)
 *
 * Warum im Browser und nicht am Server: der User-Agent ist eingefroren (seit Chrome 110 steht
 * auf jedem Android "Android 10; K") und sagt nichts ueber Faehigkeiten. Was geht, weiss nur
 * der Browser selbst.
 *
 * Drei Dinge, die nur Chromium-Browser koennen:
 *   - Spracheingabe (Diktat) und der Wort-Mitlauf im Teleprompter: brauchen
 *     webkitSpeechRecognition.
 *   - Ton beim Bildschirm-Teilen: nur beim Teilen eines Browser-Tabs, und nur in Chromium.
 *     Fenster und ganzer Bildschirm tragen in keinem Browser Ton, auf dem Mac gibt es kein
 *     Systemaudio (gemessen 10.11.2026).
 *
 * Brave meldet sich als Chrome und bringt die Spracherkennung mit, aber nicht Googles Dienst
 * dahinter (dieselbe Messung wie in assets/wi-agent-admin.js). Deshalb zaehlt Brave fuer die
 * Spracheingabe nicht mit, fuer den Tab-Ton schon, denn das ist reine Browser-Technik.
 *
 * Ergebnis steht als window.WI_BROWSER bereit; der Raum-Hinweis
 * (assets/wi-live-screen-share-hint.js) liest dieselbe Antwort.
 */
(function () {
	'use strict';

	var ua = navigator.userAgent || '';
	var brands = (navigator.userAgentData && navigator.userAgentData.brands) || [];

	function hasBrand(pattern) {
		for (var i = 0; i < brands.length; i++) {
			if (brands[i] && pattern.test(String(brands[i].brand || ''))) {
				return true;
			}
		}
		return false;
	}

	var isIOS = /iPad|iPhone|iPod/.test(ua) ||
		(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var isAndroid = /Android/i.test(ua);
	var isFirefox = /Firefox\/|FxiOS\//.test(ua);
	var isEdge = /Edg\//.test(ua) || hasBrand(/Microsoft Edge/i);
	var isOpera = /OPR\/|Opera/.test(ua) || hasBrand(/Opera/i);
	var isBrave = !!navigator.brave;
	var isChromiumUA = /Chrome\/|Chromium\/|CriOS\//.test(ua);
	var isSafari = !isFirefox && !isEdge && !isOpera && !isChromiumUA && /Safari\//.test(ua);
	var isChrome = isChromiumUA && !isEdge && !isOpera && !isSafari && !isBrave;
	var isMobile = isIOS || isAndroid || /Mobile|Tablet/.test(ua);

	// Tab-Ton ist Browser-Technik: Chrome, Edge, Opera, Brave und jedes andere Chromium.
	var chromium = isChromiumUA || isEdge || isOpera;
	// Spracheingabe braucht den Dienst hinter der Schnittstelle, nicht nur die Schnittstelle.
	var speech = !!(window.SpeechRecognition || window.webkitSpeechRecognition);
	// Auf Tablet und Handy teilt der Browser nie den Bildschirm, dort fehlt immer eines der drei.
	var allThree = chromium && speech && !isBrave && !isMobile;

	function browserName() {
		if (isBrave) {
			return 'Brave';
		}
		if (isEdge) {
			return 'Edge';
		}
		if (isOpera) {
			return 'Opera';
		}
		if (isChrome) {
			return 'Chrome';
		}
		if (isSafari) {
			return 'Safari';
		}
		if (isFirefox) {
			return 'Firefox';
		}
		return chromium ? 'Chromium' : 'Browser';
	}

	window.WI_BROWSER = {
		name: browserName(),
		isChromium: chromium,
		canShareAudio: chromium,
		allThree: allThree,
		speech: speech,
		isMobile: isMobile,
		isIOS: isIOS,
		isAndroid: isAndroid
	};

	var i18n = window.wiBrowserHintI18n || {};
	var boxes = document.querySelectorAll('[data-wi-browser-hint]');

	for (var i = 0; i < boxes.length; i++) {
		var box = boxes[i];
		// Der Raum-Kasten gehoert dem Raum-Hinweis, er setzt seinen Text selbst.
		if (box.getAttribute('data-wi-browser-hint') !== 'preflight') {
			continue;
		}
		var badge = box.querySelector('.wi-bh__badge');
		var text = box.querySelector('.wi-bh__text');
		var good = window.WI_BROWSER.allThree;
		var words = good ? (i18n.preflightGood || '') : (i18n.preflightBad || '');
		if (!words) {
			continue;
		}
		if (badge) {
			badge.textContent = window.WI_BROWSER.name;
		}
		if (text) {
			text.textContent = words;
		}
		box.className += good ? ' is-good' : ' is-bad';
		box.hidden = false;
	}
})();
