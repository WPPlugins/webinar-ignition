/**
 * WebinarIgnition statistics-consent helper (one source of truth for participant pages).
 *
 * Statistics (the reg-page reach beacon + the wi_utm_<campaign> cookie) run only when:
 *   - Do Not Track is off (window.doNotTrack / navigator.doNotTrack / navigator.msDoNotTrack),
 *   - and consent allows statistics. Order:
 *       a) WP Consent API: wp_has_consent('statistics'); otherwise wp_has_consent('statistics-anonymous')
 *          grants the anonymous tier (aggregate reach only, no cookie, no attribution).
 *       b) recognised consent plugins: Complianz, CookieYes, Borlabs Cookie, Real Cookie Banner
 *          (full statistics only — they have no separate anonymous category).
 *       c) no consent tool on the page → allow (cookie-free, pseudonymous analytics; the host
 *          is responsible — same stance as WP Statistics).
 *
 * Race-safe: while neither a consent plugin global nor a WP Consent signal is visible yet, the
 * decision waits (DOMContentLoaded / consent events). Only after a short grace window with still
 * no tool does "no tool" resolve to allow — so a late-loading consent script never gets bypassed.
 * A tool present but unanswered waits for an explicit grant, indefinitely.
 *
 * Public API:
 *   window.wiConsentAllowsStatistics()               — full tier (bool; false while undecided).
 *   window.wiConsentAllowsAnonymousStatistics()       — anonymous tier (bool).
 *   window.wiOnStatisticsConsentChange(cb)            — cb(decision) immediately and on every change,
 *                                                       decision = 'granted' | 'anonymous' | 'denied' | 'unknown'
 *                                                       ('unknown' is undecided, never a revocation).
 *   window.wiOnStatisticsConsent(cb)                  — cb(true) once, when full statistics apply.
 */
( function ( window, document ) {
	'use strict';

	if ( typeof window.wiConsentAllowsStatistics === 'function' ) {
		return;
	}

	var GRACE_MS      = 1200;
	var graceElapsed  = false;
	var graceArmed    = false;
	var eventsBound   = false;
	var handlers      = [];

	function dntOn() {
		var dnt = '';
		try {
			dnt = window.doNotTrack || window.navigator.doNotTrack || window.navigator.msDoNotTrack || '';
		} catch ( e ) {
			dnt = '';
		}
		dnt = String( dnt ).toLowerCase();
		return dnt === '1' || dnt === 'yes';
	}

	// true = allowed, false = denied, null = no answer (direct adapters only — the WP Consent
	// API is handled in decision() so it can also resolve 'anonymous').
	function state() {
		if ( typeof window.cmplz_has_consent === 'function' ) {
			try { return !! window.cmplz_has_consent( 'statistics' ); } catch ( e2 ) { return false; }
		}
		if ( typeof window.getCkyConsent === 'function' ) {
			try {
				var cky = window.getCkyConsent();
				return !! ( cky && cky.categories && cky.categories.statistics );
			} catch ( e3 ) { return false; }
		}
		if ( window.BorlabsCookie ) {
			try {
				if ( typeof window.BorlabsCookie.checkCookieConsent === 'function' ) {
					return !! window.BorlabsCookie.checkCookieConsent( 'statistics' );
				}
				if ( typeof window.BorlabsCookie.consent === 'function' ) {
					return !! window.BorlabsCookie.consent( 'statistics' );
				}
				if ( typeof window.BorlabsCookie.getCookieConsent === 'function' ) {
					return !! window.BorlabsCookie.getCookieConsent( 'statistics' );
				}
			} catch ( e4 ) { return false; }
		}
		if ( window.consentApi ) {
			try {
				if ( typeof window.consentApi.allows === 'function' ) {
					return !! window.consentApi.allows( 'statistics' );
				}
				if ( typeof window.consentApi.isConsentGiven === 'function' ) {
					return !! window.consentApi.isConsentGiven();
				}
			} catch ( e5 ) { return false; }
		}
		return null;
	}

	function toolPresent() {
		return typeof window.wp_has_consent === 'function'
			|| typeof window.wp_consent_type !== 'undefined'
			|| typeof window.cmplz_has_consent === 'function'
			|| typeof window.getCkyConsent === 'function'
			|| !! window.BorlabsCookie
			|| !! window.consentApi;
	}

	// 'granted' | 'anonymous' | 'denied' | 'unknown'. 'anonymous' = statistics-anonymous was
	// granted (aggregate reach only, no attribution). 'unknown' means "not decided yet" and must
	// never be read as a revocation by callers — only an explicit 'denied' may drop stored data.
	function decision() {
		if ( dntOn() ) {
			return 'denied';
		}
		// WP Consent API is the only source that can express statistics-anonymous.
		if ( typeof window.wp_has_consent === 'function' ) {
			var wpStats, wpAnon;
			try { wpStats = !! window.wp_has_consent( 'statistics' ); } catch ( e1 ) { wpStats = false; }
			if ( wpStats ) {
				return 'granted';
			}
			try { wpAnon = !! window.wp_has_consent( 'statistics-anonymous' ); } catch ( e2 ) { wpAnon = false; }
			return wpAnon ? 'anonymous' : 'denied';
		}
		// Direct adapters: no separate anonymous category, so only full statistics counts.
		var s = state();
		if ( s === true ) {
			return 'granted';
		}
		if ( s === false ) {
			return 'denied';
		}
		// No decision yet: a present tool must answer; "no tool" resolves after the grace.
		if ( ! toolPresent() && graceElapsed ) {
			return 'granted';
		}
		return 'unknown';
	}

	function allows() {
		return decision() === 'granted';
	}

	function notify() {
		var snapshot = handlers.slice();
		for ( var i = 0; i < snapshot.length; i++ ) {
			try { snapshot[ i ]( decision() ); } catch ( e ) {}
		}
	}

	function bindEvents() {
		if ( eventsBound ) {
			return;
		}
		eventsBound = true;
		try {
			if ( typeof window.wp_listen_for_consent_change === 'function' ) {
				window.wp_listen_for_consent_change( notify );
			}
		} catch ( e1 ) {}
		if ( ! document || ! document.addEventListener ) {
			return;
		}
		var names = [
			'wp_consent_type_defined',
			'wp_consent_change',
			'cmplz_status_change',
			'cookieyes_consent_update',
			'borlabs-cookie-consent-saved',
			'BorlabsCookieConsentChanged',
			'rcbConsent',
			'consent_update'
		];
		for ( var i = 0; i < names.length; i++ ) {
			document.addEventListener( names[ i ], notify );
		}
		// Consent plugins often finish their setup on DOMContentLoaded.
		document.addEventListener( 'DOMContentLoaded', notify );
	}

	function armGrace() {
		if ( graceArmed || graceElapsed ) {
			return;
		}
		graceArmed = true;
		window.setTimeout( function () {
			graceElapsed = true;
			notify();
		}, GRACE_MS );
	}

	window.wiConsentAllowsStatistics = allows;
	// Anonymous statistics-anonymous tier: aggregate reach only, never attribution.
	window.wiConsentAllowsAnonymousStatistics = function () { return decision() === 'anonymous'; };

	// Fires for grant, anonymous and revoke: cb(decision) immediately, then on every event / grace.
	// decision is 'granted' | 'anonymous' | 'denied' | 'unknown' — 'unknown' is NOT a revocation.
	window.wiOnStatisticsConsentChange = function ( cb ) {
		if ( typeof cb !== 'function' ) {
			return;
		}
		handlers.push( cb );
		bindEvents();
		armGrace();
		cb( decision() );
	};

	// Convenience: fire once, when statistics become granted.
	window.wiOnStatisticsConsent = function ( cb ) {
		if ( typeof cb !== 'function' ) {
			return;
		}
		var done = false;
		window.wiOnStatisticsConsentChange( function ( state ) {
			if ( ! done && state === 'granted' ) {
				done = true;
				cb( true );
			}
		} );
	};

	bindEvents();
	armGrace();
} )( window, document );
