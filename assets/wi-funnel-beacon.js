(function () {
	// P102 funnel: fire one registration-page reach beacon per campaign on this page.
	// Uniqueness is deduped server-side (campaign-scoped hash), so a repeated beacon only
	// ever re-counts a raw view, never a fake unique.
	if (window.__wiFunnelBeaconSent) {
		return;
	}
	var cfg = window.WI_FUNNEL_BEACON;
	if (!cfg || !cfg.ajax_url) {
		return;
	}
	window.__wiFunnelBeaconSent = true;

	// Campaign IDs for this request: WI_FUNNEL_BEACON_IDS is pushed once per reg block (distinct
	// server-side). cfg.webinar_id stays as a single-id fallback.
	function campaignIds() {
		var ids = [];
		var raw = window.WI_FUNNEL_BEACON_IDS;
		if (raw && raw.length) {
			for (var i = 0; i < raw.length; i++) {
				var v = String(raw[i] || '').replace(/[^0-9]/g, '');
				if (v && ids.indexOf(v) === -1) { ids.push(v); }
			}
		}
		if (!ids.length && cfg.webinar_id) {
			var one = String(cfg.webinar_id).replace(/[^0-9]/g, '');
			if (one) { ids.push(one); }
		}
		return ids;
	}
	var IDS = campaignIds();

	// #A1UTMSRC: derive a single utm_source from document.referrer (facebook.com → facebook,
	// mail.google.com → email). The map is sent via WI_FUNNEL_BEACON.source_map and mirrors the
	// server-side wi_source_from_referrer(): host-boundary match only, so facebook.com.evil.com
	// or google.evil.com never match. A referrer from this site returns '' (internal navigation
	// is not a source); an unknown external host is returned bare. utm_medium is never invented.
	function sourceFromReferrer() {
		var ref = '';
		try { ref = String(document.referrer || ''); } catch (e) {}
		if (!ref) { return ''; }
		var host = '';
		try { host = String(new URL(ref, window.location.href).hostname || '').toLowerCase(); } catch (e2) {}
		if (!host) { return ''; }
		host = host.replace(/^www\./, '');
		if (!host) { return ''; }
		var here = String(window.location.hostname || '').toLowerCase().replace(/^www\./, '');
		if (here && host === here) { return ''; }
		var map = (cfg.source_map && typeof cfg.source_map === 'object') ? cfg.source_map : {};
		var keys = Object.keys(map);
		for (var i = 0; i < keys.length; i++) {
			var d = String(keys[i]).toLowerCase();
			if (host === d || host.slice(-(d.length + 1)) === '.' + d) {
				return map[keys[i]];
			}
		}
		return host;
	}

	// Read the existing per-campaign UTM cookie into a keyed object (empty when absent/legacy).
	function readUtmCookie(id) {
		var out = {};
		try {
			var name = 'wi_utm_' + id + '=';
			var jar = String(document.cookie || '').split(';');
			for (var i = 0; i < jar.length; i++) {
				var c = jar[i].replace(/^\s+/, '');
				if (c.indexOf(name) === 0) {
					new URLSearchParams(c.slice(name.length)).forEach(function (v, k) { out[k] = v; });
				}
			}
		} catch (e) {}
		return out;
	}

	// #A1UTMF: persist any UTM parameters found in this page URL into a per-campaign
	// cookie (wi_utm_<campaign>). The server reads it on every later funnel event AND on the
	// server-side 1-click auto-register of this browser (room joins, CTA clicks, replay,
	// purchase pixel, register-now&login…) so UTM attribution survives hosts/edges that strip
	// utm_* from GET requests before the origin sees them. Stored keyed (k=v&k=v) so the
	// values can be mapped back onto the right utm_source/utm_medium/utm_campaign/… columns.
	// Existing keys are kept, so a later page without UTM never wipes an earlier source.
	function persistUtmCookie(id) {
		var utmKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
		var merge = {};
		var existing = readUtmCookie(id);
		for (var e = 0; e < utmKeys.length; e++) {
			if (existing[utmKeys[e]]) { merge[utmKeys[e]] = existing[utmKeys[e]]; }
		}
		try {
			var params = new URLSearchParams(window.location.search);
			for (var i = 0; i < utmKeys.length; i++) {
				var val = params.get(utmKeys[i]);
				if (!val) { continue; }
				val = String(val).trim().toLowerCase();
				if (val) { merge[utmKeys[i]] = val; }
			}
		} catch (e2) {}
		// Referrer fallback: only when neither this URL nor the stored cookie has a utm_source.
		if (!merge.utm_source) {
			var refSource = sourceFromReferrer();
			if (refSource) { merge.utm_source = String(refSource).trim().toLowerCase(); }
		}
		var pairs = [];
		for (var k = 0; k < utmKeys.length; k++) {
			if (merge[utmKeys[k]]) {
				pairs.push(encodeURIComponent(utmKeys[k]) + '=' + encodeURIComponent(merge[utmKeys[k]]));
			}
		}
		if (!pairs.length) {
			return;
		}
		try {
			// 30 days: a visitor often registers today and only joins the room / hits the CTA
			// days later (after a browser restart) — a session cookie would drop UTM there.
			var maxAge = 30 * 24 * 60 * 60;
			document.cookie = 'wi_utm_' + id + '=' + pairs.join('&') +
				'; path=/; Max-Age=' + maxAge + '; SameSite=Lax';
		} catch (e3) {}
	}

	function send(id, anon) {
		var body = 'action=wi_funnel_beacon&id=' + encodeURIComponent(id) +
			'&page_id=' + encodeURIComponent(cfg.page_id || 0) +
			(anon ? '&anon=1' : '');

		try {
			if (navigator.sendBeacon) {
				var blob = new Blob([body], { type: 'application/x-www-form-urlencoded' });
				if (navigator.sendBeacon(cfg.ajax_url, blob)) {
					return;
				}
			}
		} catch (e) {}

		// Fallback: fire-and-forget XHR.
		try {
			var xhr = new XMLHttpRequest();
			xhr.open('POST', cfg.ajax_url, true);
			xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
			xhr.send(body);
		} catch (e2) {}
	}

	// Revocation: drop the attribution cookie the moment statistics consent is withdrawn.
	function removeUtmCookie(id) {
		try {
			document.cookie = 'wi_utm_' + id + '=; path=/; Max-Age=0; SameSite=Lax';
		} catch (e) {}
	}
	function removeAllUtmCookies() {
		for (var i = 0; i < IDS.length; i++) {
			removeUtmCookie(IDS[i]);
		}
	}

	// Consent gate (full tier): no attribution cookie and no full beacon without statistics
	// consent (DNT wins). Anonymous statistics-anonymous is handled by trackAnonymous().
	// wp_has_consent / known consent plugins are checked in assets/wi-consent.js.
	function track() {
		if (window.__wiFunnelBeaconTracked) {
			return;
		}
		// Fail closed: if the consent helper did not load, nothing fires.
		if (typeof window.wiConsentAllowsStatistics !== 'function' || !window.wiConsentAllowsStatistics()) {
			return;
		}
		window.__wiFunnelBeaconTracked = true;
		for (var c = 0; c < IDS.length; c++) {
			persistUtmCookie(IDS[c]);
		}
		var fire = function () {
			for (var i = 0; i < IDS.length; i++) {
				send(IDS[i]);
			}
		};
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fire);
		} else {
			fire();
		}
	}

	// Anonymous tier (statistics-anonymous): aggregate reach only. No wi_utm_ cookie, no
	// attribution — just one anon-flagged beacon per campaign.
	function trackAnonymous() {
		if (window.__wiFunnelBeaconTracked) {
			return;
		}
		if (typeof window.wiConsentAllowsAnonymousStatistics !== 'function' || !window.wiConsentAllowsAnonymousStatistics()) {
			return;
		}
		window.__wiFunnelBeaconTracked = true;
		var fire = function () {
			for (var i = 0; i < IDS.length; i++) {
				send(IDS[i], true);
			}
		};
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fire);
		} else {
			fire();
		}
	}

	// Race-safe decision lives in wi-consent.js: fire once when statistics are granted (full) or
	// anonymous, drop the cookies only on an explicit denial/revocation ('denied'). 'unknown'
	// (undecided/grace) must never delete the stored attribution cookies.
	if (typeof window.wiOnStatisticsConsentChange === 'function') {
		window.wiOnStatisticsConsentChange(function (state) {
			if (state === 'granted') {
				track();
			} else if (state === 'anonymous') {
				// Anonymous tier promises no attribution: drop any cookie a previous full
				// consent left behind, then fire the aggregate-only beacon.
				removeAllUtmCookies();
				trackAnonymous();
			} else if (state === 'denied') {
				removeAllUtmCookies();
			}
		});
	}
})();
