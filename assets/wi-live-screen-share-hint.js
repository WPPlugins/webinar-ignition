/**
 * Host-Hinweis "Bildschirm teilen" im Live-Raum (Tobias 2026-11-03).
 *
 * Warum es das gibt: Der Host (Michael) will vom Tablet aus seinen Bildschirm zeigen. Die
 * Teilen-Funktion selbst gehoert dem Anbieter (Daily, 100ms) und ist dort vorhanden; gefehlt
 * hat der Weg dorthin und eine ehrliche Antwort, wenn das Geraet es gar nicht kann.
 *
 * Gemessen am 03.11.2026 im Daily-Raum von Kampagne 426 als Admin-Vorschau:
 *   - Desktop-Chrome: Knopf "Teilen" steht in der unteren Leiste (Owner-Token, iframe mit
 *     allow="... display-capture ...").
 *   - ChromeOS-Kennung: derselbe Knopf.
 *   - Android-Tablet-Kennung: kein Teilen-Knopf, weil Chrome auf Android kein
 *     getDisplayMedia hat. Dort hilft kein Plugin, sondern nur ein anderes Geraet.
 *
 * Host-Entscheidung 03.11.2026: keinen Test-Knopf mehr anbieten (kann weg), dafuer den
 * 100ms-Weg zeigen, wenn der Browser es nicht kann und der Raum auf 100ms laeuft: die
 * native 100ms-App teilt den Bildschirm per MediaProjection, der Link fuehrt zu den
 * 100ms-Einstellungen mit dem QR-Code. Daily hat keine App, dort bleibt der ehrliche Satz.
 *
 * Nachtrag 03.11.2026, am Geraet gemessen: Android 14 teilt in der App zuverlaessig, Android 10
 * reisst beim Wechsel in eine andere App ab. iOS hat getDisplayMedia erst ab iOS 27. Deshalb
 * entscheidet jetzt auch das Geraet, nicht nur der Anbieter, und der Satz nennt die Grenze.
 *
 * Die Texte stehen hier, weil der Host sie liest; Markup und JS liegen in assets/, damit kein
 * Optimierer am Inline-Script escapen kann (gemessen 03.11.2026 auf der Kundenseite: das
 * "&&" im Inline-Script kam als "&amp;&amp;" an, das Script brach ab, der Hinweis blieb leer).
 */
(function () {
	'use strict';

	var box = document.getElementById('wi-live-screen-share-hint');
	if (!box) {
		return;
	}

	var i18n = window.wiScreenShareHintI18n || {};
	// Texte fuer den Ton beim Teilen stehen einmal zentral (inc/wi-browser-hint.php), weil die
	// Zeile im Pre-Flight dieselben Saetze in derselben Stimme zeigt.
	var i18nAudio = window.wiBrowserHintI18n || {};
	var text = box.querySelector('.wi-live-ssh-text');
	var link = box.querySelector('.wi-live-ssh-link');
	var close = box.querySelector('.wi-live-ssh-close');
	var qrs = box.querySelector('.wi-live-ssh-qrs');
	var key = 'wi_ssh_hint_' + (box.getAttribute('data-webinar') || '0');
	var canShare = !!(navigator.mediaDevices && typeof navigator.mediaDevices.getDisplayMedia === 'function');
	// Drei Faelle: app (100ms, native App kann teilen), stream (YouTube, Encoder), computer (Daily).
	var mode = box.getAttribute('data-mode') || 'computer';
	var settingsUrl = box.getAttribute('data-settings-url') || '';
	var ua = navigator.userAgent || '';
	// iPadOS meldet sich als Mac, deshalb die zweite Bedingung (Touch am Mac-Desktop = iPad).
	var isIOS = /iPad|iPhone|iPod/.test(ua) ||
		(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var isAndroid = /Android/i.test(ua);

	function remembered() {
		try {
			return window.localStorage.getItem(key) === '1';
		} catch (e) {
			return false;
		}
	}

	function remember() {
		try {
			window.localStorage.setItem(key, '1');
		} catch (e) {}
	}

	function showQrs(show) {
		// Die QR-Gruppe ist der einzige Teil, der je Geraet verschwindet; der Link darunter
		// bleibt stehen. Sichtbar wird der Kasten weiter nur ueber is-shown.
		if (qrs) {
			qrs.hidden = !show;
		}
	}

	function showLink() {
		if (!settingsUrl) {
			return;
		}
		link.textContent = i18n['label' + mode.charAt(0).toUpperCase() + mode.slice(1)] || i18n.labelComputer;
		link.setAttribute('href', settingsUrl);
		link.hidden = false;
	}

	function reveal() {
		if (remembered()) {
			return;
		}
		box.hidden = false;
		box.classList.add('is-shown');
	}

	function parseMajor(version) {
		var head = String(version || '').split('.')[0];
		var num = parseInt(head, 10);
		return isNaN(num) ? null : num;
	}

	/**
	 * Android-Hauptversion aus userAgentData, sonst null (unbekannt).
	 *
	 * Der User-Agent taugt dafuer nicht: seit Chrome 110 steht dort auf jedem Android
	 * "Android 10; K" (chromium.org/updates/ua-reduction). Firefox auf Android hat
	 * userAgentData gar nicht, dort bleibt die Version unbekannt und der Text sagt das nicht.
	 *
	 * @param {Function} callback bekommt die Hauptversion oder null.
	 */
	function androidMajor(callback) {
		var answered = false;

		function answer(value) {
			if (answered) {
				return;
			}
			answered = true;
			callback(value);
		}

		var data = navigator.userAgentData;
		if (!data || typeof data.getHighEntropyValues !== 'function') {
			answer(null);
			return;
		}

		// Notbremse: antwortet der Browser nicht, gilt die Version als unbekannt und der Kasten
		// erscheint trotzdem, statt unsichtbar zu warten.
		window.setTimeout(function () {
			answer(null);
		}, 1200);

		try {
			var pending = data.getHighEntropyValues(['platformVersion']);
			if (!pending || typeof pending.then !== 'function') {
				answer(null);
				return;
			}
			pending.then(function (values) {
				answer(parseMajor(values && values.platformVersion));
			}, function () {
				answer(null);
			});
		} catch (e) {
			answer(null);
		}
	}

	// Wegklicken und merken gilt fuer jeden Fall, auch fuer den asynchronen Android-Weg und fuer
	// den Ton-Hinweis. Deshalb haengt der Zuhoerer VOR allen Verzweigungen: am 12.11. gemessen,
	// dass der Kasten im Ton-Fall sonst nicht zu schliessen war (display blieb flex).
	close.addEventListener('click', function () {
		box.classList.remove('is-shown');
		box.hidden = true;
		remember();
	});

	if (canShare) {
		// Teilen funktioniert hier (Host-Entscheidung 03.11.2026: kein Test-Knopf mehr).
		// Seit 10.11.2026 bleibt eine Frage: kommt beim Teilen auch Ton mit? Das kann nur
		// Chromium, und dort nur beim Teilen eines Browser-Tabs. Der Host erfaehrt es hier,
		// nicht erst, wenn die Teilnehmer "ich hoer nix" schreiben.
		if ('stream' === mode) {
			return;
		}
		var browser = window.WI_BROWSER || null;
		var audioText = '';
		if (i18nAudio) {
			if (browser) {
				audioText = browser.canShareAudio ? (i18nAudio.roomOk || '') : (i18nAudio.roomNo || '');
			} else {
				audioText = (i18nAudio.roomNo || '');
			}
		}
		if (!audioText) {
			return;
		}
		text.textContent = audioText;
		showQrs(false);
		reveal();
		return;
	}

	// QR-Codes direkt im Raum (Tobias 2026-11-03): erster Code holt die App, zweiter verbindet
	// den Raum. Gezeichnet mit dem schon geladenen Vendor, als SVG, damit es scharf scannt.
	function buildQr(textValue, unit, margin) {
		if (typeof window.qrcode !== 'function' || !textValue) {
			return '';
		}
		var qr = window.qrcode(0, 'M');
		qr.addData(textValue);
		qr.make();
		var count = qr.getModuleCount();
		var size = (count + margin * 2) * unit;
		var path = [];
		for (var row = 0; row < count; row++) {
			for (var col = 0; col < count; col++) {
				if (qr.isDark(row, col)) {
					path.push('M' + ((col + margin) * unit) + ' ' + ((row + margin) * unit) +
						'h' + unit + 'v' + unit + 'h-' + unit + 'z');
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size +
			'" width="100%" height="100%" shape-rendering="crispEdges" role="img" aria-label="QR">' +
			'<rect width="' + size + '" height="' + size + '" fill="#ffffff"/>' +
			'<path d="' + path.join('') + '" fill="#000000"/></svg>';
	}

	var qrLinks = box.querySelectorAll('.wi-live-ssh-qr');
	for (var q = 0; q < qrLinks.length; q++) {
		var canvas = qrLinks[q].querySelector('.wi-live-ssh-qr-canvas');
		var qrUrl = qrLinks[q].getAttribute('data-url') || '';
		var svg = buildQr(qrUrl, 3, 2);
		if (canvas && svg) {
			canvas.innerHTML = svg;
		}
	}

	// iOS zuerst: jeder iOS-Browser ist WebKit, getDisplayMedia gibt es erst ab iOS 27. Darunter
	// hilft nur Spiegeln auf einen Rechner, der Play-Store-Code waere auf iOS sinnlos.
	if (isIOS) {
		text.textContent = i18n.ios || i18n[mode] || i18n.computer;
		showQrs(false);
		// Auf iOS gibt es keinen App-Weg, deshalb auch nicht der Link zu den 100ms-App-Hinweisen,
		// sondern der neutrale Satz "Einstellungen oeffnen".
		mode = 'computer';
		showLink();
		reveal();
		return;
	}

	// Android im 100ms-Raum: die App kann es, aber erst ab Android 14 zuverlaessig.
	if (isAndroid && 'app' === mode) {
		androidMajor(function (major) {
			if (null === major) {
				text.textContent = i18n.appUnknown || i18n.app || i18n.computer;
				showQrs(true);
			} else if (major >= 14) {
				text.textContent = i18n.app || i18n.appUnknown || i18n.computer;
				showQrs(true);
			} else {
				text.textContent = i18n.appOld || i18n.appUnknown || i18n.computer;
				showQrs(false);
			}
			showLink();
			reveal();
		});
		return;
	}

	// Alles andere (Desktop ohne Teilen, Daily, YouTube, Android ohne App-Weg): Satz je Anbieter.
	text.textContent = i18n[mode] || i18n.computer;
	showQrs(true);
	showLink();
	reveal();
})();
