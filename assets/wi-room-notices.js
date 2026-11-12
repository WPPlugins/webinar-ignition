/**
 * Hinweis-Ebene im Raum (Tobias, 04.11.2026).
 *
 * Der Fehler: Hinweise lagen im Raumkasten und verschwanden hinter der WordPress-Admin-Leiste
 * (z-index 99999) oder hinter der CTA-Leiste. Diese Ebene liegt darueber, mit festem Abstand
 * unter der oberen Kante, damit kein Hinweis angeschnitten wird.
 *
 * Sie sammelt ausserdem die ehrliche CTA-Rueckmeldung: die Teilnehmerseite meldet einmal, dass
 * der Kasten wirklich sichtbar war. Erst dann liest der Host "angekommen".
 */
(function () {
	'use strict';

	var C = window.WI_ROOM_NOTICES || {};
	var layer = null;

	/**
	 * Kampagne dieses Aufrufs. Der Localize-Wert fehlt auf der Host-Konsole (sie kommt ohne
	 * ?wi_id), dort steht sie am body: data-webinar-id.
	 */
	function campaignId() {
		// Achtung: der Localize-Wert ist auf der Konsole die Zeichenkette "0", und die ist in
		// JavaScript wahr. Deshalb pruefen wir die Zahl, nicht den String (gemessen 04.11.2026).
		if (parseInt(C.campaignId, 10) > 0) {
			return String(C.campaignId);
		}
		var body = document.body;
		if (body && body.getAttribute) {
			var fromBody = body.getAttribute('data-webinar-id') || '';
			if (fromBody) {
				return fromBody;
			}
		}
		return '';
	}

	function ensureLayer() {
		if (layer && document.body && document.body.contains(layer)) {
			return layer;
		}
		layer = document.getElementById('wi-room-notices');
		if (!layer) {
			layer = document.createElement('div');
			layer.id = 'wi-room-notices';
			layer.className = 'wi-room-notices';
			layer.setAttribute('role', 'status');
			layer.setAttribute('aria-live', 'polite');
			(document.body || document.documentElement).appendChild(layer);
		}
		return layer;
	}

	function addNotice(text, options) {
		var host = ensureLayer();
		var box = document.createElement('div');
		box.className = 'wi-room-notice';
		box.setAttribute('role', 'status');
		if (options && options.tone) {
			box.setAttribute('data-tone', options.tone);
		}
		var body = document.createElement('span');
		body.className = 'wi-room-notice-text';
		body.textContent = text;
		box.appendChild(body);
		var close = document.createElement('button');
		close.type = 'button';
		close.className = 'wi-room-notice-close';
		close.setAttribute('aria-label', (C.i18n && C.i18n.withdraw) || 'Hide this hint');
		close.textContent = '\u00d7';
		close.addEventListener('click', function () {
			if (box.parentNode) {
				box.parentNode.removeChild(box);
			}
		});
		box.appendChild(close);
		host.appendChild(box);
		return box;
	}

	// Other room scripts add their notices through this one function, so every hint lands in the
	// same layer instead of inventing its own z-index.
	window.wiRoomNotice = addNotice;

	/**
	 * Die Ebene unter alle oberen Leisten schieben.
	 *
	 * Die WordPress-Admin-Leiste und die CTA-Leiste stehen beide oben und sind unterschiedlich
	 * hoch (gemessen 04.11.2026: Admin-Leiste 46 px auf dem Handy, CTA-Leiste direkt darunter).
	 * Eine feste CSS-Zahl haette den Hinweis entweder verdeckt oder unnoetig weit nach unten
	 * geschoben, deshalb wird die Kante gemessen.
	 */
	function placeLayer() {
		var host = ensureLayer();
		var offset = 12;
		var selectors = ['#wpadminbar', '#cta-controls-bar', '.wi-cta-bar', '#cta-controls'];
		for (var i = 0; i < selectors.length; i++) {
			var el = document.querySelector(selectors[i]);
			if (!el) {
				continue;
			}
			var style = window.getComputedStyle(el);
			if (style.display === 'none' || style.visibility === 'hidden') {
				continue;
			}
			var rect = el.getBoundingClientRect();
			// Nur Leisten, die oben stehen. Eine Leiste am unteren Rand darf den Hinweis nicht
			// nach unten ziehen.
			if (rect.height < 10 || rect.top > (window.innerHeight || 0) * 0.5) {
				continue;
			}
			offset = Math.max(offset, rect.bottom + 8);
		}
		host.style.top = Math.round(offset) + 'px';
	}

	/**
	 * Den Host-Hinweis "Bildschirm teilen" in die Ebene holen, damit er nicht mehr hinter der
	 * Admin-Leiste oder der CTA-Leiste liegt. Er behaelt sein Aussehen und seinen Schliessen-Knopf.
	 */
	function adoptHostHint() {
		var hint = document.getElementById('wi-live-screen-share-hint');
		if (!hint) {
			return false;
		}
		var host = ensureLayer();
		if (hint.parentNode !== host) {
			host.appendChild(hint);
			hint.classList.add('wi-room-notice-adopted');
		}
		return true;
	}

	/**
	 * Teilnehmerseite: einmal je Aufruf melden, dass der CTA-Kasten sichtbar war.
	 */
	function watchCtaDelivery() {
		var id = campaignId();
		if (!id || !C.ajaxUrl || document.body.classList.contains('wi-console')) {
			return;
		}
		var sent = false;
		var selector = '.webinarVideoCTA, #overlayCta1, #overlayCta2, #overlayCta3, [data-wi-cta-host]';

		function visible(el) {
			if (!el || !el.getBoundingClientRect) {
				return false;
			}
			var rect = el.getBoundingClientRect();
			return rect.width > 20 && rect.height > 20 && rect.bottom > 0 && rect.top < (window.innerHeight || 0);
		}

		var timer = window.setInterval(function () {
			if (sent) {
				window.clearInterval(timer);
				return;
			}
			var nodes = document.querySelectorAll(selector);
			for (var i = 0; i < nodes.length; i++) {
				if (visible(nodes[i])) {
					sent = true;
					window.clearInterval(timer);
					var data = new FormData();
					data.append('action', 'wi_cta_delivered');
					data.append('campaign_id', id);
					data.append('nonce', C.nonce || '');
					if (window.fetch) {
						window.fetch(C.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: data }).catch(function () {});
					}
					return;
				}
			}
		}, 2000);

		window.setTimeout(function () {
			window.clearInterval(timer);
		}, 5 * 60 * 1000);
	}

	/**
	 * Host-Konsole: eine Zeile, die erst "angekommen" sagt, wenn ein Teilnehmer es bestaetigt hat.
	 */
	function mountDeliveryLine() {
		var id = campaignId();
		if (!document.body.classList.contains('wi-console') || !id || !C.ajaxUrl) {
			return;
		}
		// Die Konsole hat keine .wi-console-topbar, nur den Titel darin (gemessen 04.11.2026).
		var target = document.querySelector('.wi-console-topbar') ||
			document.querySelector('.wi-console-topbar-title') ||
			document.querySelector('.wi-console-brand');
		if (!target) {
			return;
		}
		var bar = target.classList.contains('wi-console-topbar-title') || target.classList.contains('wi-console-brand')
			? (target.parentNode || target)
			: target;
		var line = document.createElement('span');
		line.id = 'wi-cta-delivery-line';
		line.className = 'wi-cta-delivery-line';
		line.setAttribute('data-state', 'pending');
		bar.appendChild(line);

		var i18n = C.i18n || {};
		// E4a (Tobias 2026-11-07): the console showed "Waiting for the first participant to
		// confirm it arrived." on every campaign, even when nobody was expected. That line only
		// exists now once a participant really confirmed it; until then there is nothing to say.
		var text = function (state, count) {
			if (state === 'delivered') {
				return (i18n.delivered || 'Arrived: %d participant(s) confirmed it.').replace('%d', String(count));
			}
			return '';
		};

		function paint(state, count) {
			var say = text(state, count);
			line.setAttribute('data-state', state);
			line.textContent = say;
			line.hidden = ('' === say);
		}

		function refresh() {
			var url = C.ajaxUrl + (C.ajaxUrl.indexOf('?') === -1 ? '?' : '&') +
				'action=wi_cta_delivery_status&campaign_id=' + encodeURIComponent(id);
			if (!window.fetch) {
				return;
			}
			window.fetch(url, { credentials: 'same-origin' })
				.then(function (res) { return res.json(); })
				.then(function (payload) {
					var data = (payload && payload.data) || {};
					var state = data.state === 'delivered' ? 'delivered' : 'pending';
					paint(state, data.count || 0);
				})
				.catch(function () {});
		}

		paint('pending', 0);
		refresh();
		window.setInterval(refresh, 20000);
	}

	function boot() {
		ensureLayer();
		placeLayer();
		adoptHostHint();
		// Der Host-Hinweis wird erst nach dem Laden eingeblendet; dann noch einmal nachholen.
		window.setTimeout(adoptHostHint, 1500);
		window.setTimeout(adoptHostHint, 5000);
		// Die Leisten entstehen teils spaeter (CTA-Leiste erst mit dem ersten CTA-Payload), und
		// auf dem Handy wechselt die Admin-Leiste die Hoehe: Lage deshalb nachmessen.
		window.addEventListener('resize', placeLayer);
		window.setInterval(placeLayer, 2000);
		watchCtaDelivery();
		mountDeliveryLine();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
