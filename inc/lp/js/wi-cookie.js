/*!
 * WebinarIgnition — eigener Cookie-Shim (ersetzt jquery-cookie 1.3.1, WP-Weg AGENTS §34)
 *
 * Die Fremd-Bibliothek jquery-cookie (carhartl, 2013, EOL) wurde entfernt. Alle
 * Aufrufstellen im Plugin nutzen nur diese Formen — sie bleiben unverändert:
 *
 *   $.cookie(name)                      -> Wert lesen (String) oder undefined
 *   $.cookie(name, value, {expires})    -> setzen (expires = Tage, number)
 *   $.cookie(name, value, {expires, path:'/'}) -> setzen mit Pfad
 *   $.removeCookie(name)                -> löschen
 *   jQuery.cookie(...)                  -> gleiche Funktion
 *
 * Verhalten ist bewusst identisch zur alten v1.3.1-Lib (Cookie-NAMEN und WERTE
 * unverändert — we-trk-* wird serverseitig via $_COOKIE gelesen):
 *   - key und value werden mit encodeURIComponent geschrieben, beim Lesen mit
 *     decodeURIComponent (nach + -> Leerzeichen) dekodiert
 *   - expires als number = Tage ab heute (via Date.setDate)
 *   - path/domain/secure nur, wenn angegeben (kein impliziter Default-Pfad)
 *   - JSON-Option wurde im Plugin nie benutzt -> Werte bleiben Strings
 */
(function (factory) {
	if (typeof define === 'function' && define.amd) {
		// AMD. Register as anonymous module.
		define(['jquery'], factory);
	} else {
		// Browser globals.
		factory(window.jQuery);
	}
}(function ($) {
	'use strict';

	function decodeCookieValue(value) {
		// '+' bedeutet Leerzeichen (historisches Cookie-Encoding).
		return decodeURIComponent(value.replace(/\+/g, ' '));
	}

	/**
	 * Cookie lesen oder schreiben.
	 *
	 * @param {string} [key]   Cookie-Name; ohne key -> Objekt aller Cookies.
	 * @param {*}      [value] Wert; nur gesetzt, wenn argument nicht undefined ist.
	 * @param {object} [options] { expires: number|Date, path, domain, secure }
	 * @return {string|object|undefined}
	 */
	function wiCookie(key, value, options) {
		// write
		if (value !== undefined) {
			var opts = {};
			var k;
			for (k in (options || {})) {
				if (Object.prototype.hasOwnProperty.call(options, k)) {
					opts[k] = options[k];
				}
			}
			if (typeof opts.expires === 'number') {
				var days = opts.expires;
				var expDate = new Date();
				expDate.setDate(expDate.getDate() + days);
				opts.expires = expDate;
			}

			var cookie = encodeURIComponent(key) + '=' + encodeURIComponent(String(value));
			if (opts.expires) {
				cookie += '; expires=' + opts.expires.toUTCString();
			}
			if (opts.path) {
				cookie += '; path=' + opts.path;
			}
			if (opts.domain) {
				cookie += '; domain=' + opts.domain;
			}
			if (opts.secure) {
				cookie += '; secure';
			}
			document.cookie = cookie;
			return cookie;
		}

		// read
		var cookies = document.cookie ? document.cookie.split('; ') : [];
		var result = key ? undefined : {};
		for (var i = 0; i < cookies.length; i++) {
			var parts = cookies[i].split('=');
			var name = decodeCookieValue(parts.shift());
			var cookieValue = decodeCookieValue(parts.join('='));
			if (key && key === name) {
				result = cookieValue;
				break;
			}
			if (!key) {
				result[name] = cookieValue;
			}
		}
		return result;
	}

	/**
	 * Cookie entfernen (setzt Ablauf in die Vergangenheit).
	 *
	 * @param {string} key
	 * @param {object} [options] gleiche Optionen wie beim Setzen (z. B. path: '/').
	 * @return {boolean} true, wenn ein Cookie mit diesem Namen existierte.
	 */
	wiCookie.removeCookie = function (key, options) {
		if (wiCookie(key) !== undefined) {
			wiCookie(key, '', $.extend({}, options, { expires: -1 }));
			return true;
		}
		return false;
	};

	$.cookie = wiCookie;
	$.removeCookie = wiCookie.removeCookie;
}));
