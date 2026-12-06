/**
 * Frontend Edit Agent (P136 · W3-W6) — host-only floating edit prompt.
 *
 * This file only ever loads for logged-in admins on a WebinarIgnition participant surface
 * (the enqueue is gated in inc/wi-frontend-edit-agent.php), so a participant never receives
 * or runs any of this code.
 *
 * The prompt is a thin shell around the existing chat engine: every send goes to
 * REST POST wi/v1/agent/chat, and the history is persisted per campaign through
 * REST GET/POST wi/v1/agent/sessions under the deterministic id `fe<campaign_id>`.
 */
( function () {
	'use strict';

	var cfg = window.wiFea;
	if ( ! cfg || ! cfg.restRoot || ! cfg.nonce ) {
		return;
	}

	function el( id ) {
		return document.getElementById( id );
	}

	// The locale must be appended to the FINISHED url, never to the path: with plain
	// permalinks cfg.restRoot already carries its own query string
	// (https://site/?rest_route=/wi/v1/agent), so a "?" in the path would make WordPress
	// parse the whole "?_locale=user" as part of rest_route and answer rest_no_route (404).
	function apiUrl( path ) {
		var url = String( cfg.restRoot || '' ) + String( path || '' );
		if ( ! /[?&]_locale=/.test( url ) ) {
			url += ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + '_locale=user';
		}
		return url;
	}

	/* §9 Schritt 1, zweite Flaeche (Tobias 2026-11-13): WordPress weist eine Anfrage mit
	   abgelaufenem Nonce ab, bevor unser Code sie sieht ("Cookie check failed"). Der Satz ist
	   WordPress-Kern und hat in der Blase nichts zu suchen. EINE Stelle traegt alle Wege:
	   `api()` baut den Fehler, hier wird er uebersetzt, und der erste Fall laedt die Seite
	   genau einmal neu, damit der frische Nonce den naechsten Klick traegt. Die Eingabe steht
	   danach wieder im Feld, damit der Host sie nicht neu tippen muss. */
	var FEA_NONCE_KEY_BASE = 'wi-fea-nonce|' + ( window.location && window.location.pathname ? window.location.pathname : '' );
	var FEA_NONCE_RELOAD_KEY = FEA_NONCE_KEY_BASE + '|reload';
	var FEA_NONCE_TEXT_KEY = FEA_NONCE_KEY_BASE + '|text';
	var FEA_NONCE_RELOAD_WINDOW_MS = 2 * 60 * 1000;

	function feaSessionGet( key ) {
		try { return sessionStorage.getItem( key ); } catch ( e ) { return null; }
	}
	function feaSessionSet( key, value ) {
		try { sessionStorage.setItem( key, String( value ) ); } catch ( e ) { /* ignore */ }
	}
	function feaSessionDrop( key ) {
		try { sessionStorage.removeItem( key ); } catch ( e ) { /* ignore */ }
	}

	// Ein zweiter abgelaufener Nonce binnen zwei Minuten laedt NICHT noch einmal, sonst dreht
	// die Seite im Kreis. Dann bleibt der Satz mit dem naechsten Schritt stehen.
	function feaNonceReloadAllowed() {
		var last = parseInt( feaSessionGet( FEA_NONCE_RELOAD_KEY ) || '0', 10 );
		return ! last || ( Date.now() - last ) > FEA_NONCE_RELOAD_WINDOW_MS;
	}

	function feaErrorText( data, status ) {
		var code = ( data && data.code ) ? String( data.code ) : '';
		if ( 'rest_cookie_invalid_nonce' === code ) {
			return feaNonceReloadAllowed() ? cfg.i18n.sessionRenewing : cfg.i18n.sessionStillExpired;
		}
		if ( 401 === status || 'rest_forbidden' === code ) {
			return cfg.i18n.signInExpired;
		}
		// Jeder andere WordPress-Kernsatz (rest_*) wird uebersetzt; eigene Meldungen des Servers
		// (z. B. "Nothing changed") bleiben wortgleich stehen.
		if ( /^rest_[a-z_]+$/.test( code ) ) {
			return cfg.i18n.error;
		}
		return ( data && data.message ) ? String( data.message ) : cfg.i18n.error;
	}

	// Nach dem Neuladen: die gemerkte Eingabe zurueck ins Feld, ohne neuen Text und ohne
	// zweiten Klick. Wird beim Aufbau der Flaeche aufgerufen.
	function feaRestoreRememberedInput() {
		var remembered = feaSessionGet( FEA_NONCE_TEXT_KEY );
		if ( null === remembered || '' === remembered ) { return; }
		feaSessionDrop( FEA_NONCE_TEXT_KEY );
		var field = document.getElementById( 'wi-fea-input' );
		if ( ! field || field.value ) { return; }
		field.value = remembered;
		field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}

	// Der Satz in der Blase kommt aus dem Init-Bereich (dort lebt appendMsg). `api()` liegt
	// ausserhalb und bekommt hier genau eine Funktion gereicht, statt selbst ins DOM zu greifen.
	var feaAppendAgentMessage = null;

	function api( path, method, body ) {
		return fetch( apiUrl( path ), {
			method: method,
			headers: {
				'Content-Type': 'application/json',
				'Accept': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			credentials: 'same-origin',
			body: body ? JSON.stringify( body ) : undefined
		} ).then( function ( r ) {
			return r.text().then( function ( text ) {
				var data = null;
				try {
					data = text ? JSON.parse( text ) : null;
				} catch ( e ) {
					data = null;
				}
				if ( ! r.ok ) {
					var code = ( data && data.code ) ? String( data.code ) : '';
					var errMessage = feaErrorText( data, r.status );
					var err = new Error( errMessage );
					err.code = code;
					err.status = r.status;
					if ( 'rest_cookie_invalid_nonce' === code && feaNonceReloadAllowed() ) {
						// Satz zuerst sichtbar machen, Frage merken, dann genau ein Neuladen.
						var typed = document.getElementById( 'wi-fea-input' );
						if ( typed && typed.value ) { feaSessionSet( FEA_NONCE_TEXT_KEY, typed.value ); }
						if ( feaAppendAgentMessage ) { feaAppendAgentMessage( errMessage ); }
						feaSessionSet( FEA_NONCE_RELOAD_KEY, String( Date.now() ) );
						window.setTimeout( function () { window.location.reload(); }, 450 );
						return new Promise( function () { /* die Seite geht gleich neu auf */ } );
					}
					throw err;
				}
				return data;
			} );
		} );
	}

	/* A relay overload answers 502/503 — the upstream model was not reached, so NOTHING was
	   applied; retry that ONCE. 504 (gateway TIMEOUT) is deliberately NOT retried: the upstream
	   may have received and processed the request, and /chat has write paths, so a retry could
	   apply twice. Any other error is never retried. */
	function chatPost( body, attempt ) {
		attempt = attempt || 0;
		return api( '/chat', 'POST', body ).catch( function ( err ) {
			var s = err && err.status;
			var busy = ( s === 502 || s === 503 );
			if ( busy && attempt < 1 ) {
				if ( typeof showThinking === 'function' && cfg.i18n.retrying ) { showThinking( cfg.i18n.retrying ); }
				return new Promise( function ( res ) { setTimeout( res, 1200 ); } ).then( function () {
					return chatPost( body, attempt + 1 );
				} );
			}
			if ( busy ) {
				var e = new Error( cfg.i18n.busy || cfg.i18n.error );
				e.status = s;
				e.code = 'relay_busy';
				throw e;
			}
			throw err;
		} );
	}

	// The footer script is printed BEFORE the markup (footer scripts fire at wp_footer 20,
	// the edit-agent markup at wp_footer 99), so every element lookup and every listener
	// must run after the DOM is ready — same ready() guard as wi-host-task-bar.js. Running
	// synchronously here would find no #wi-fea-root and silently never unhide the widget.
	function ready( fn ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		var root = el( 'wi-fea-root' );
		var fab = el( 'wi-fea-fab' );
		var panel = el( 'wi-fea-panel' );
		var closeBtn = el( 'wi-fea-close' );
		var maxBtn = el( 'wi-fea-max' );
		var sideEl = el( 'wi-fea-side' );
		var piecesEl = el( 'wi-fea-pieces' );
		var threadEl = el( 'wi-fea-thread' );
		var inputEl = el( 'wi-fea-input' );
		var sendBtn = el( 'wi-fea-send' );
		var micBtn = el( 'wi-fea-mic' );
		var quoteWrap = el( 'wi-fea-quote' );
		var quoteTextEl = el( 'wi-fea-quote-text' );
		var quoteClearBtn = el( 'wi-fea-quote-clear' );

		if ( ! root || ! fab || ! panel || ! threadEl || ! inputEl || ! sendBtn ) {
			return;
		}

		// Ein abgelaufener Nonce hat die Seite genau einmal neu geladen; die dort getippte
		// Eingabe steht jetzt wieder im Feld (kein neuer Text, kein zweiter Klick).
		feaRestoreRememberedInput();

		// Der Satz fuer den abgelaufenen Nonce entsteht in api() (ausserhalb dieses Bereichs);
		// hier bekommt sie die eine Funktion, die in die Blase schreibt.
		feaAppendAgentMessage = function ( text ) {
			appendMsg( 'agent', text, 'wi-fea-msg--error' );
		};

		// #whole-page (2026-09-08): das FEA-Stylesheet macht Button-/Link-Text auf der Seite des
		// Hosts markierbar (body.wi-fea-quotable), damit Zitate ueber die GANZE Seite gehen —
		// auch "Platz sichern" & Co. FEA-Code und -Assets laden nur fuer Admins; Teilnehmer
		// bekommen weder Klasse noch Stylesheet zu sehen.
		try {
			document.body.classList.add( 'wi-fea-quotable' );
		} catch ( e ) { /* ignore */ }

	// Sperre (Tobias 2026-11-09): solange der Verbinden-Hinweis steht, kann der Host nicht
	// tippen und nicht senden. Das Feld wird grau und der Platzhalter sagt, warum; die
	// Entscheidung kommt vom Server (notice.blocking), das JS raet nichts. Ohne blocking
	// wird nichts angefasst. Der Mini oeffnet keine Karte: sein Verbinden-Knopf folgt der
	// Adresse, weil er auf der Teilnehmer-Seite steht und dort keinen Banner-Slot hat.
	var feaVersionBlocking = false;
	var feaVersionBlockNotice = null;
	var feaVersionBlockPriorPlaceholder = null;
	var feaGatePollTimer = null;
	var feaGateListenersBound = false;
	function feaVersionBlockText( notice ) {
		return ( notice && notice.text ) ? String( notice.text ) : '';
	}
	function feaApplyVersionBlock( notice ) {
		// Gegenpruefung Opus, 13.11.: bei unbestaetigter Mail ist blocking jetzt false. Der Poll
		// hing aber an dieser Funktion und startete damit nie, also entsperrte der Mini nicht
		// ohne Neuladen. Der Poll haengt am Zustand der Seite, nicht an der Sperre.
		feaGatePollStart();
		if ( ! notice || ! notice.blocking ) { return; }
		feaVersionBlocking = true;
		feaVersionBlockNotice = notice;
		if ( inputEl ) {
			if ( null === feaVersionBlockPriorPlaceholder ) { feaVersionBlockPriorPlaceholder = inputEl.getAttribute( 'placeholder' ); }
			inputEl.disabled = true;
			var feaBlockedText = feaVersionBlockText( notice );
			if ( feaBlockedText ) { inputEl.placeholder = feaBlockedText; }
		}
		if ( sendBtn ) { sendBtn.disabled = true; }
		feaGatePollStart();
	}

	// Bestaetigung als Tor (Tobias 2026-11-11): dieselbe Sperre wie im Backend-Agenten, und
	// derselbe Weg heraus ohne Neuladen. Alle vier Sekunden fragen; der Server antwortet aus
	// dem gemerkten Stand und geht nur alle 15 Sekunden selbst zu Freemius. Klickt der Host im
	// selben Browser, kommt das Zeichen der Konto-Seite sofort an und die Sperre faellt ohne
	// eine einzige Anfrage.
	function feaGatePollStart() {
		// Nur die Bestaetigung ist ein Tor, das von selbst aufgeht. Andere Hinweise (freies
		// Kontingent, Version) aendern sich ohne Zutun nicht, eine Dauerabfrage waere Last ohne
		// Wirkung (Gegenpruefung 11.11.).
		if ( 'pending' !== cfg.agentState ) { return; }
		if ( ! cfg.restRoot || ! cfg.nonce ) { return; }
		// Erst die Zuhoerer, dann der Takt: eine Seite, die in einem Hintergrund-Tab aufgeht,
		// darf ihren Takt nicht verlieren, sobald der Tab sichtbar wird.
		if ( ! feaGateListenersBound ) {
			feaGateListenersBound = true;
			document.addEventListener( 'visibilitychange', function () {
				if ( 'visible' === document.visibilityState ) {
					feaGatePollStart();
					feaGateTick();
				} else {
					feaGatePollStop();
				}
			} );
			window.addEventListener( 'focus', feaGateTick );
			window.addEventListener( 'storage', function ( ev ) {
				if ( ev && 'wi-agent-unlocked' === ev.key ) { feaGateTick(); }
			} );
		}
		if ( feaGatePollTimer ) { return; }
		// 20.11.2026: im verborgenen Tab ruht die Frage, wie im Backend-Agenten
		// (assets/wi-agent-admin.js, wiStartConnectPoll). Ein offener Hintergrund-Tab soll
		// nicht alle vier Sekunden fragen.
		if ( 'hidden' === document.visibilityState ) { return; }
		feaGatePollTimer = window.setInterval( feaGateTick, 4000 );
	}
	function feaGatePollStop() {
		if ( feaGatePollTimer ) { window.clearInterval( feaGatePollTimer ); feaGatePollTimer = null; }
	}
	// OPTIN-45 (22.11.2026): der zweite Tab der Bestaetigungsseite fragt ueber den Speicher,
	// ob der Chat hier noch lebt. Der alte Zuhoerer unten haengt am Poll, und der laeuft nur im
	// Zustand `pending`; ein bereits verifizierter Mini antwortete also nie. Dieser Zuhoerer
	// bindet einmal, unabhaengig vom Zustand, und antwortet mit `from: 'mini'`.
	var feaHandoverBound = false;
	function feaHandoverListen() {
		if ( feaHandoverBound ) { return; }
		feaHandoverBound = true;
		window.addEventListener( 'storage', function ( ev ) {
			if ( ! ev || 'wi-agent-handover-ping' !== ev.key || ! ev.newValue ) { return; }
			var ping = null;
			try { ping = JSON.parse( ev.newValue ); } catch ( e ) { return; }
			if ( ! ping || 'undefined' === typeof ping.t || ! ping.at ) { return; }
			if ( ( Date.now() - Number( ping.at ) ) > 5000 ) { return; }
			try {
				window.localStorage.setItem( 'wi-agent-handover-answer', JSON.stringify( { t: ping.t, from: 'mini', at: Date.now() } ) );
			} catch ( e ) {}
			feaGatePollStart();
			feaGateTick();
		} );
	}
	function feaGateTick() {
		// 20.11.2026 (Tobias): hier brach die Frage ab, solange die Versionssperre NICHT stand.
		// Bei unbestaetigter Mail stand sie nicht, also fragte der Mini nie nach und die Karte
		// blieb nach der Bestaetigung stehen, bis jemand neu laedt. Jetzt fragt er, solange der
		// Zustand `pending` ist, bis `verified` oder `none` kommt. Derselbe Statusaufruf wie im
		// Backend-Agenten.
		if ( 'pending' !== cfg.agentState ) { return; }
		if ( 'hidden' === document.visibilityState ) { return; }
		if ( ! cfg.restRoot || ! cfg.nonce ) { return; }
		window.fetch( cfg.restRoot + '/status', {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		} ).then( function ( r ) { return r.json(); } ).then( function ( st ) {
			if ( ! st ) { return; }
			if ( st.connected ) { feaGateConnected(); return; }
			// `none`: es gibt nichts mehr zu bestaetigen, die Karte zum Eintragen steht schon.
			if ( st.state && 'pending' !== st.state ) { feaGatePollStop(); }
		} ).catch( function () { /* weiter warten */ } );
	}
	// Bestaetigt: Karte weg, Sperre weg, Frage ruht. Eine Stelle, die diesen Uebergang ausfuehrt.
	function feaGateConnected() {
		cfg.agentState = 'verified';
		feaGatePollStop();
		feaGateUnlock();
		var slot = el( 'wi-fea-connect-slot' );
		if ( slot ) { slot.hidden = true; }
		// §5.9: mit der Karte faellt auch die Zeile, die zu ihr fuehrte.
		var lines = document.querySelectorAll( '[data-wi-connect-open]' );
		for ( var i = 0; i < lines.length; i++ ) {
			if ( lines[ i ].parentNode ) { lines[ i ].parentNode.removeChild( lines[ i ] ); }
		}
	}
	function feaGateUnlock() {
		if ( ! feaVersionBlocking ) { return; }
		feaVersionBlocking = false;
		feaVersionBlockNotice = null;
		if ( feaGatePollTimer ) { window.clearInterval( feaGatePollTimer ); feaGatePollTimer = null; }
		if ( inputEl ) {
			inputEl.disabled = false;
			if ( null !== feaVersionBlockPriorPlaceholder ) { inputEl.setAttribute( 'placeholder', feaVersionBlockPriorPlaceholder ); }
			feaVersionBlockPriorPlaceholder = null;
		}
		if ( sendBtn ) { sendBtn.disabled = false; }
		var banners = threadEl.querySelectorAll( '.wi-fea-version-banner' );
		for ( var i = 0; i < banners.length; i++ ) {
			if ( banners[ i ].parentNode ) { banners[ i ].parentNode.removeChild( banners[ i ] ); }
		}
		var chipRows = threadEl.querySelectorAll( '[data-wi-gate-chips]' );
		for ( var k = 0; k < chipRows.length; k++ ) {
			if ( chipRows[ k ].parentNode ) { chipRows[ k ].parentNode.removeChild( chipRows[ k ] ); }
		}
		var notes = threadEl.querySelectorAll( '[data-wi-gate-note]' );
		for ( var j = 0; j < notes.length; j++ ) {
			if ( notes[ j ].parentNode ) { notes[ j ].parentNode.removeChild( notes[ j ] ); }
		}
	}

	// Freie Antworten (OPTIN-35, A5; Tobias 2026-11-14): der Mini haelt die vierte Frage einer
	// unverbundenen Seite zurueck, genau wie das Studio. Sie steht als Blase im Verlauf, geht
	// aber nicht an den Relay, bis die Adresse bestaetigt ist. Der Schluessel ist tab-eigen und
	// NICHT der Nonce-Schluessel oben; er faellt vor dem Senden weg.
	var FEA_HELD_TURN_KEY = FEA_NONCE_KEY_BASE + '|held';
	var feaFreeTurns = cfg.freeTurns || { limit: 3, used: 0, remaining: 3 };
	var feaHeldPollTimer = null;
	function feaFreeTurnsExhausted() {
		if ( 'none' !== cfg.agentState ) { return false; }
		if ( ! feaFreeTurns || ! feaFreeTurns.limit ) { return false; }
		return ( parseInt( feaFreeTurns.used, 10 ) || 0 ) >= ( parseInt( feaFreeTurns.limit, 10 ) || 0 );
	}
	// Die Karte aufdecken: `capture` vom Server ODER lokal erschoepft (21.11.2026). Der Server
	// kennt den Zaehler nur beim Aufbau, der Browser fuehrt ihn danach weiter (`res.free_turns`).
	// Dieselben drei Faelle wie `wi_agent_connect_card_mode()`. Im Zustand `pending` steht die
	// Zeile mit Adresse und "Erneut senden" schon offen im Markup; hier gibt es dann nichts zu tun.
	function feaShowFreeHold() {
		if ( ! cfg ) { return; }
		if ( 'capture' !== cfg.connectCardMode && ! feaFreeTurnsExhausted() ) { return; }
		feaShowConnectSlot();
	}
	// 21.11.2026 (Tobias): der Kopf der Karte ist EIN Knoten, der immer im Markup steht
	// (UI/opt-in/wi-optin-connect-card.php). Darin liegen zwei Varianten der Ueberschrift,
	// `data-wi-head="quota"` (drei Zeilen) und `data-wi-head="fallback"` (eine Zeile). Hier wird
	// nur dieser eine Knoten umgeschaltet, nie ein zweites Element aufgedeckt:
	//   Zaehler 0                      -> quota sichtbar, fallback versteckt, Knoten sichtbar
	//   Zaehler > 0, Statustitel da    -> Knoten hidden, der Status ist der Kopf
	//   Zaehler > 0, kein Statustitel  -> fallback sichtbar, Knoten sichtbar
	// `feaFreeTurns` fuehrt den Zaehler im Browser weiter; `feaFreeTurnsExhausted()` taugt hier
	// nicht, es gibt ausserhalb von `none` false. Der Statustitel wird im DOM gelesen, nicht als
	// neuer Zustand vom Server gefuehrt.
	function feaSyncConnectHead() {
		var slot = el( 'wi-fea-connect-slot' );
		if ( ! slot ) { return; }
		var remaining = ( feaFreeTurns && 'undefined' !== typeof feaFreeTurns.remaining && null !== feaFreeTurns.remaining )
			? parseInt( feaFreeTurns.remaining, 10 )
			: null;
		if ( null === remaining || isNaN( remaining ) ) { return; }
		var intro = slot.querySelector( '.wi-connect-card__intro' );
		if ( ! intro ) { return; }
		// OPTIN-49: derselbe Riegel wie im Studio (wiSyncConnectHead). Nach einem Opt-out traegt
		// der Kopf den Satz des Widerrufs, und der Zaehler laesst ihn stehen.
		if ( '1' === intro.getAttribute( 'data-wi-head-lock' ) ) { return; }
		var used = 0 === remaining;
		var titleEl = slot.querySelector( '.wi-connect-card__alert-title' );
		var hasTitle = !! titleEl && '' !== String( titleEl.textContent || '' ).replace( /\s+/g, '' );
		var quotaHead = intro.querySelector( '[data-wi-head="quota"]' );
		var fallbackHead = intro.querySelector( '[data-wi-head="fallback"]' );
		if ( quotaHead ) { quotaHead.hidden = ! used; }
		if ( fallbackHead ) { fallbackHead.hidden = used; }
		intro.hidden = used ? false : hasTitle;
	}
	// 21.11.2026 (Tobias): nur noch aus feaShowFreeHold gerufen. Die Karte aus dem Partial
	// steht versteckt im Slot und kommt mit der vierten gehaltenen Frage.
	function feaShowConnectSlot() {
		var slot = el( 'wi-fea-connect-slot' );
		if ( ! slot ) { return; }
		if ( ! slot.firstElementChild ) { return; }
		slot.hidden = false;
		feaSyncConnectHead();
		// §5.9 (Tobias 2026-11-23): mit der sichtbaren Karte verschwindet die Zeile.
		feaSyncConnectPrompt();
	}
	// §5.9, Schritt 3 (Tobias 2026-11-23): dieselbe Zeile wie im Studio, ein eigener Binder
	// (der Mini laedt wi-agent-admin.js nicht). Sie steht nur bei freiem Kontingent im Markup;
	// sichtbar ist die Karte nach `feaShowConnectSlot()` oder dem Klick hier.
	function feaOpenConnectCard() {
		var slot = el( 'wi-fea-connect-slot' );
		if ( ! slot || ! slot.firstElementChild ) { return false; }
		slot.hidden = false;
		feaSyncConnectHead();
		feaSyncConnectPrompt();
		// §5.10, Schritt 35 (Tobias 2026-11-23): wie im Studio landet der Fokus im Mailfeld,
		// sobald die Karte offen ist. Im Widerruf gibt es kein Feld, dann bleibt der Fokus.
		var cardField = document.getElementById( 'wi-connect-card-email' );
		if ( cardField ) {
			try { cardField.focus(); } catch ( e ) { /* ignore */ }
		}
		return true;
	}
	function feaSyncConnectPrompt() {
		var lines = document.querySelectorAll( '[data-wi-connect-open]' );
		if ( ! lines.length ) { return; }
		var slot = el( 'wi-fea-connect-slot' );
		var visible = !! ( slot && slot.firstElementChild && ! slot.hidden );
		for ( var i = 0; i < lines.length; i++ ) {
			lines[ i ].hidden = visible;
		}
	}
	function feaBindConnectPrompt() {
		var line = document.querySelector( '[data-wi-connect-open]' );
		if ( ! line ) { return; }
		line.addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			feaOpenConnectCard();
		} );
	}
	// 22.11.2026 (OPTIN-43): der Mini bindet SEINE Karte selbst. `wi-agent-admin.js` laedt hier
	// nicht, also gibt es keinen gemeinsamen Binder: dieselbe Karte, dieselbe Antwort, ein
	// eigener Slot. `wi_optin_email_capture` mit `wi_optin_ajax=1`, Antwort als JSON
	// (message, title, status, button, label, reference, base).
	function feaSubmitConnectCard( form, ev ) {
		// A3 (Tobias 2026-11-23): der Rueckweg im Widerruf ist ein VOLLER POST, kein fetch. Er
		// schreibt die zwei Freigaben und springt in dieselbe Flaeche zurueck; danach liest der
		// Server `verified`, die Karte ist weg. Kein zweiter Zustand im Browser.
		if ( form && form.getAttribute && form.getAttribute( 'data-wi-consent' ) === '1' ) { return; }
		if ( ev ) { ev.preventDefault(); }
		if ( ! form || form.dataset.wiSending === '1' ) { return; }
		form.dataset.wiSending = '1';
		var btn = form.querySelector( 'button[type="submit"]' );
		if ( btn ) { btn.disabled = true; }
		var body = new FormData( form );
		body.append( 'wi_optin_ajax', '1' );
		// `form.action` ist hier NICHT die Adresse: das Formular traegt ein Feld `name="action"`,
		// das die Eigenschaft ueberschattet (gemessen 16.11. im Backend-Agenten). Das Attribut lesen.
		var actionUrl = form.getAttribute( 'action' ) || window.location.href;
		window.fetch( actionUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		} ).then( function ( r ) {
			return r.text().then( function ( text ) {
				var data = null;
				try { data = text ? JSON.parse( text ) : null; } catch ( e ) { data = null; }
				if ( ! r.ok || ! data ) { throw new Error( 'connect_card_failed' ); }
				return data;
			} );
		} ).then( function ( payload ) {
			var res = ( payload && payload.data ) ? payload.data : payload;
			form.dataset.wiSending = '';
			if ( btn ) { btn.disabled = false; }
			feaConnectCardStatus( form, ( res && res.message ) ? String( res.message ) : '', ( res && res.title ) ? String( res.title ) : '' );
			// Entscheidung B (21.11.2026): nur nach `disposable_domain` steht der Haken da.
			var overrideRow = form.querySelector( '.wi-connect-card__override' );
			if ( overrideRow ) {
				overrideRow.hidden = 'disposable_domain' !== String( ( res && res.status ) || '' );
			}
			// Das Etikett kommt vom Server: `label` ist der Name (first/same/new), `button` sein
			// Text. Der Browser liest den Text aus seinem eigenen Attribut, er rechnet nicht.
			if ( btn ) {
				if ( res && 'undefined' !== typeof res.reference ) { btn.setAttribute( 'data-wi-address', String( res.reference ) ); }
				if ( res && res.base ) {
					var baseText = btn.getAttribute( 'data-wi-label-' + String( res.base ) ) || '';
					if ( baseText ) { btn.setAttribute( 'data-wi-label-base', baseText ); }
				}
				if ( res && res.label ) {
					var labelText = btn.getAttribute( 'data-wi-label-' + String( res.label ) ) || '';
					if ( ! labelText ) { labelText = ( res && res.button ) ? String( res.button ) : ''; }
					if ( labelText ) { btn.textContent = labelText; }
				} else if ( res && res.button ) {
					btn.textContent = String( res.button );
				}
			}
			var state = ( res && res.state ) ? String( res.state ) : '';
			if ( 'verified' === state ) {
				feaGateConnected();
				return;
			}
			if ( state && 'none' !== state ) { cfg.agentState = state; }
		} ).catch( function () {
			form.dataset.wiSending = '';
			if ( btn ) { btn.disabled = false; }
			// Kein neuer Satz: derselbe Text wie im Studio.
			var failed = ( cfg && cfg.i18n && cfg.i18n.connectCardFailed ) ? cfg.i18n.connectCardFailed : ( ( cfg && cfg.i18n && cfg.i18n.badFailed ) ? cfg.i18n.badFailed : '' );
			feaConnectCardStatus( form, failed, '' );
		} );
	}
	// Der Satz zur Antwort steht IM Formular, direkt hinter dem Knopf. Dieselbe Stelle wie im
	// Studio (`wiConnectCardStatus`), damit beide Flaechen gleich aussehen.
	function feaConnectCardStatus( form, text, title ) {
		if ( ! form ) { return; }
		var box = form.querySelector( '.wi-connect-card__status' );
		if ( ! box ) {
			box = document.createElement( 'p' );
			box.className = 'wi-connect-card__status wi-connect-card__alert';
			box.setAttribute( 'role', 'status' );
			form.appendChild( box );
		}
		var titleEl = box.querySelector( '.wi-connect-card__alert-title' );
		if ( title ) {
			if ( ! titleEl ) {
				titleEl = document.createElement( 'span' );
				titleEl.className = 'wi-connect-card__alert-title';
				box.insertBefore( titleEl, box.firstChild );
			}
			titleEl.textContent = String( title );
		} else if ( titleEl && titleEl.parentNode ) {
			titleEl.parentNode.removeChild( titleEl );
		}
		var span = box.querySelector( '.wi-connect-card__alert-text' );
		if ( ! span ) {
			span = document.createElement( 'span' );
			span.className = 'wi-connect-card__alert-text';
			box.appendChild( span );
		}
		span.textContent = String( text || '' );
		box.hidden = ! text && ! title;
	}
	// Beim Tippen: Feld gegen `data-wi-address`, sonst `data-wi-label-base`. Der Server rechnet,
	// der Browser tippt nach (OPTIN-39).
	function feaSyncConnectLabel( form ) {
		var btn = form.querySelector( 'button[type="submit"]' );
		var field = form.querySelector( 'input[type="email"]' );
		if ( ! btn || ! field ) { return; }
		var base = btn.getAttribute( 'data-wi-label-base' ) || '';
		var fresh = btn.getAttribute( 'data-wi-label-new' ) || '';
		var known = ( btn.getAttribute( 'data-wi-address' ) || '' ).trim().toLowerCase();
		var typed = ( field.value || '' ).trim().toLowerCase();
		var label = ( known && typed && typed !== known ) ? fresh : base;
		if ( label ) { btn.textContent = label; }
	}
	function feaBindConnectCard() {
		var slot = document.getElementById( 'wi-fea-connect-slot' );
		if ( ! slot ) { return; }
		var form = slot.querySelector( '.wi-connect-card__form' );
		if ( ! form ) { return; }
		form.addEventListener( 'submit', function ( ev ) {
			feaSubmitConnectCard( form, ev );
		} );
		var field = form.querySelector( 'input[type="email"]' );
		if ( field ) {
			field.addEventListener( 'input', function () { feaSyncConnectLabel( form ); } );
		}
		// A3b (Tobias 2026-11-23): der Pflicht-Haken traegt den Stern, der Knopf bleibt grau,
		// bis er sitzt. Dieselbe Regel wie im Studio, ein eigener Binder (OPTIN-43). Ohne
		// JavaScript bleibt der Knopf offen und der Server antwortet mit demselben Satz.
		form.addEventListener( 'change', function ( ev ) {
			var box = ev.target;
			if ( ! box || 'checkbox' !== box.type ) { return; }
			feaSyncConnectConsent( form );
		} );
		feaSyncConnectConsent( form );
	}

	function feaSyncConnectConsent( form ) {
		if ( ! form ) { return; }
		var reqs = form.querySelectorAll( 'input[data-wi-required="1"]' );
		if ( ! reqs.length ) { return; }
		var ready = true;
		Array.prototype.forEach.call( reqs, function ( r ) {
			if ( ! r.checked ) { ready = false; }
		} );
		var btn = form.querySelector( 'button[type="submit"]' );
		if ( btn ) { btn.disabled = ! ready; }
		var hint = form.querySelector( '[data-wi-req-hint]' );
		if ( hint ) { hint.hidden = !! ready; }
	}
	function feaHoldFreeTurn( message ) {
		feaSessionSet( FEA_HELD_TURN_KEY, JSON.stringify( { message: String( message ), at: Date.now() } ) );
		// Die Frage steht im Verlauf (und in der gespeicherten Sitzung), damit sie ein Neuladen
		// uebersteht. Beim Senden wird sie nicht ein zweites Mal angehaengt (opts.echoDone).
		thread.push( { role: 'user', content: String( message ) } );
		appendMsg( 'user', String( message ) );
		saveHistory();
		if ( inputEl ) { inputEl.value = ''; }
		feaShowFreeHold();
		feaStartHeldPoll();
	}
	function feaReadHeldTurn() {
		var raw = feaSessionGet( FEA_HELD_TURN_KEY );
		if ( ! raw ) { return null; }
		try {
			var data = JSON.parse( raw );
			return ( data && data.message ) ? data : null;
		} catch ( e ) { return null; }
	}
	function feaSendHeldTurn() {
		var held = feaReadHeldTurn();
		if ( ! held || ! held.message ) { return; }
		feaSessionDrop( FEA_HELD_TURN_KEY );
		if ( feaHeldPollTimer ) { window.clearInterval( feaHeldPollTimer ); feaHeldPollTimer = null; }
		window.setTimeout( function () {
			send( String( held.message ), { echoDone: true } );
		}, 0 );
	}
	// Solange die Frage gemerkt und die Adresse nicht bestaetigt ist, alle vier Sekunden fragen.
	// Der Server antwortet aus dem gemerkten Stand und geht nur alle 15 Sekunden selbst zu
	// Freemius. Sobald die Bestaetigung da ist, geht genau diese Frage raus.
	function feaStartHeldPoll() {
		if ( feaHeldPollTimer || ! cfg.restRoot || ! cfg.nonce ) { return; }
		feaHeldPollTimer = window.setInterval( feaHeldTick, 4000 );
	}
	function feaHeldTick() {
		if ( ! cfg.restRoot || ! cfg.nonce ) { return; }
		if ( ! feaReadHeldTurn() ) { return; }
		window.fetch( cfg.restRoot + '/status', {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		} ).then( function ( r ) { return r.json(); } ).then( function ( st ) {
			if ( st && st.connected ) { feaSendHeldTurn(); }
		} ).catch( function () { /* weiter warten */ } );
	}
	// Kam die Seite mit einer gemerkten Frage zurueck: ist die Adresse bestaetigt, geht sie
	// jetzt raus; sonst bleibt sie gemerkt und die Zeile ueber der Karte sagt, was fehlt.
	function feaResumeHeldTurn() {
		var held = feaReadHeldTurn();
		if ( ! held ) { return; }
		if ( 'verified' === cfg.agentState ) {
			feaSendHeldTurn();
			return;
		}
		// 22.11.2026: im Zustand `pending` steht die Karte schon offen im Slot; der Host hat sie
		// mit dem Seitenaufbau bekommen. Die gehaltene Frage beweist nur, dass er die vierte
		// Frage gestellt hat, hier gibt es nichts aufzudecken.
		if ( 'pending' !== cfg.agentState ) {
			feaShowFreeHold();
		}
		feaStartHeldPoll();
	}

	// Persistent history for this campaign, as {role, content} pairs (the shape the chat
	// engine accepts as `recent`). Loaded from /agent/sessions and written back on every turn.
	var thread = [];
	var sending = false;
	// DER FLUSS (Tobias 2026-10-06): der zuletzt offene Register-Schritt. Ein Chip-Klick
	// meldet ihn zusammen mit dem Chip als flow_step/flow_choice — dann rechnet der Relay
	// exakt, statt den Weg aus dem Chip-Text zu erraten.
	var feaFlowStep = '';
	// Ist diese Tuer IM Fluss (nicht nur abgeleitet)? Nur dann meldet sie ihren Schritt in
	// jedem Zug und der Server antwortet aus dem Register (06.12.2026).
	var feaFlowAktiv = false;
	// DIE FLUSS-FAKTEN (06.12.2026): der Mini traegt die Fakten nicht selbst, anders als
	// Studio und Prompter. Was der Fluss in diesem Browser geschrieben hat, reist im naechsten
	// Zug wieder mit; sonst fragt der Fluss dasselbe Feld erneut. Je Kampagne gemerkt, wie die
	// Fakten des Studios.
	var feaFlowFacts = feaFlowFactsLoad();
	function feaFlowFactsKey() {
		return 'wiMiniFlowFacts_v1_' + String( cfg.webinarId || 0 );
	}
	function feaFlowFactsLoad() {
		try {
			var raw = window.localStorage.getItem( 'wiMiniFlowFacts_v1_' + String( cfg.webinarId || 0 ) );
			var o = raw ? JSON.parse( raw ) : null;
			return ( o && typeof o === 'object' && Object.prototype.toString.call( o ) !== '[object Array]' ) ? o : {};
		} catch ( e ) { return {}; }
	}
	function feaFlowFactsSave() {
		try { window.localStorage.setItem( feaFlowFactsKey(), JSON.stringify( feaFlowFacts || {} ) ); } catch ( e ) { /* kein Speicher, kein Blocker */ }
	}
	// WIEDERAUFNAHME (Tobias 2026-11-28): derselbe Client wie im Prompter und im Backend.
	// NUR EINE GESPEICHERTE POSITION MACHT DIE MINI-TUER ZUR FLUSS-TUER (06.12.2026): der
	// Relay leitet `jetzt` auch aus den Fakten ab. Eine fertige Kampagne ohne Bonus-Fakt
	// stuende dann auf `bonus`, und der Mini fragte statt zu editieren. Gespeichert ist die
	// Position nur, wenn der Host den Fluss wirklich gegangen ist.
	if ( window.WIFlow && window.WIFlow.resume ) {
		window.WIFlow.resume().then( function ( r ) {
			feaFlowAktiv = ! ! ( r && r.position );
			// Der Client haelt den Schritt; diese Tuer liest ihn nur noch dort (Schritt 3).
			var s = window.WIFlow.step();
			if ( ! s.jetzt ) { return; }
			feaFlowStep = s.jetzt;
			// Der Verlauf wird nach dem Laden neu aufgebaut (renderThread) und nimmt die
			// Zeile dabei mit; darum hier und dort zeichnen (hint ist idempotent).
			feaDrawFlowHint();
		} ).catch( function () { /* Zusaetzliches, nie ein Blocker */ } );
	}
	// DIE STRECKE (Tobias 2026-10-08): welche Route (standard/evergreen) laeuft — aus
	// res.flow.strecke der letzten Antwort, genau wie feaFlowStep. Reist als flow_strecke;
	// ohne Strecke in der Antwort wird der alte Stand GELOESCHT.
	var feaFlowStrecke = '';
	// DIE SITZUNGS-KENNUNG (Tobias 2026-10-08): dasselbe Muster wie im Prompter
	// (inc/wi-prompter/wi-prompter.js wipFlowSessionId): 16 Byte aus crypto, Hex, einmal
	// erzeugt und in localStorage gemerkt. Eigener Schlüssel je Tuer (der Relay erinnert die
	// Position unter EINER Kennung). Ohne localStorage: keine Kennung.
	function feaFlowSessionId() {
		try {
			// EINE SITZUNG FUER CHAT UND FLUSS (Befund 3, Mini 06.12.2026): Chat und
			// gemeinsamer Fluss-Client trugen zwei Kennungen (`wiMiniFlowSid_v1` und die des
			// Clients). Der Chat schrieb die Position unter der einen, `WIFlow.resume()` fragte
			// unter der anderen — dieselbe Stelle wie im Studio (A1). Jetzt gilt die Kennung
			// des Fluss-Clients, und nur wenn er fehlt, die eigene.
			if ( window.WIFlow && window.WIFlow.sessionId ) {
				var gemeinsam = String( window.WIFlow.sessionId() || '' );
				if ( /^[a-f0-9]{8,32}$/i.test( gemeinsam ) ) { return gemeinsam; }
			}
			var k = 'wiMiniFlowSid_v1';
			var v = window.localStorage.getItem( k );
			if ( v && /^[a-f0-9]{8,32}$/i.test( v ) ) { return v; }
			var neu = '';
			try {
				if ( window.crypto && window.crypto.getRandomValues ) {
					var buf = new Uint8Array( 16 );
					window.crypto.getRandomValues( buf );
					for ( var i = 0; i < buf.length; i++ ) { neu += ( '0' + buf[ i ].toString( 16 ) ).slice( -2 ); }
				}
			} catch ( e ) { /* Rueckfall unten */ }
			if ( ! neu ) {
				neu = ( Date.now().toString( 16 ) + Math.random().toString( 16 ).slice( 2 ) ).slice( 0, 32 );
			}
			window.localStorage.setItem( k, neu );
			return neu;
		} catch ( e ) {
			return '';
		}
	}
	// #sichtbar (2026-09-15): meldet einen fehlgeschlagenen History-POST genau einmal pro
	// Fehlerserie (der naechste erfolgreiche POST setzt es zurueck) — kein Spam im Chat.
	var feaSaveFailReported = false;
	// Task-Loop wie im Studio (Tobias 2026-09-15): res.task_continue vom Server stösst einen
	// verdeckten Fortsetzungs-Turn an ([[wi-task-continue]]). Der Zaehler wird bei jeder
	// SICHTBAREN Host-Nachricht zurueckgesetzt und hart auf FEA_TASK_LOOP_CAP begrenzt.
	var feaTaskLoopCount = 0;
	var FEA_TASK_LOOP_CAP = 6;
	// W4: the exact text the host selected on the page, quoted into the next message so the
	// brain changes precisely that spot. null when nothing is quoted.
	var pendingQuote = null;
	// #BildPrompt (Tobias 2026-09-26): das im Mini-Agent angeklickte Bild der Seite. Reist als
	// verdeckter `image_ctx` mit dem naechsten Turn (nie sichtbar im Chat). null = kein Bild.
	var pendingImage = null;
	// Session id under which this admin's history lives. Starts as the per-admin deterministic
	// `fea<campaign_id>u<uid>` the enqueue passes in (never the Studio's shared `fe<campaign_id>`
	// row — the two must not overwrite each other). When the server forks a session another admin
	// owns into our own store under a fresh id (#A2141), we adopt that id so every later save
	// lands on the fork and the fork only ever happens once.
	var sessionId = cfg.sessionId || '';
	try {
		var feaStorageKey = 'wi-fea-session-' + ( cfg.webinarId || cfg.sessionId || '' );
		// fea-Ids sind pro Admin eindeutig: eine evtl. in localStorage gespeicherte alte Fork-Id
		// (s…, vom frueheren geteilten fe<campaign_id>) darf die neue Id nicht ueberschreiben —
		// also ignorieren und loeschen. Kein Import dieses alten Verlaufs (bewusst, siehe
		// loadHistory: ein Alt-Import waere der Pfad, ueber den Reset/Loeschen zurueckkaeme).
		if ( String( cfg.sessionId || '' ).indexOf( 'fea' ) === 0 ) {
			window.localStorage.removeItem( feaStorageKey );
		} else {
			var storedSessionId = window.localStorage.getItem( feaStorageKey );
			if ( storedSessionId ) {
				sessionId = storedSessionId;
			}
		}
	} catch ( e ) { /* ignore */ }
	function persistSessionId( id ) {
		sessionId = id;
		try {
			window.localStorage.setItem( 'wi-fea-session-' + ( cfg.webinarId || cfg.sessionId || '' ), id );
		} catch ( e ) { /* ignore */ }
	}

	// #Farben (2026-08-31): "#RRGGBB" Hex-Codes werden zu einem farbigen Balken (Text auf der
	// Farbe), damit eine vorgeschlagene oder angewendete Farbe sichtbar ist — Text bleibt plain.
	function feaHexContrast( hex ) {
		var r = parseInt( hex.slice( 0, 2 ), 16 );
		var g = parseInt( hex.slice( 2, 4 ), 16 );
		var b = parseInt( hex.slice( 4, 6 ), 16 );
		return ( 0.2126 * r + 0.7152 * g + 0.0722 * b ) > 140 ? '#1d2327' : '#ffffff';
	}
	function feaHexSwatch( token ) {
		var hex = String( token || '' ).replace( '#', '' );
		var wrap = document.createElement( 'span' );
		wrap.className = 'wi-fea-hex';
		wrap.style.backgroundColor = '#' + hex;
		wrap.style.color = feaHexContrast( hex );
		wrap.appendChild( document.createTextNode( token ) );
		return wrap;
	}
	// #Links (Stueck 7, 2026-11-21): EIN Helfer baut jeden Link — im Fliesstext und in der
	// Knopfzeile. Immer neuer Tab, nie window.opener, immer Text statt HTML aus dem Modell.
	function feaLink( href, label, className ) {
		var a = document.createElement( 'a' );
		a.className = className || 'wi-fea-link';
		a.href = String( href );
		a.target = '_blank';
		a.rel = 'noopener noreferrer';
		a.textContent = ( label != null && label !== '' ) ? String( label ) : String( href );
		return a;
	}
	// #Links (Stufe 12, Gegenpruefung 2026-11-21): eine Adresse aus dem MODELLTEXT wird nur
	// gezeichnet, wenn sie dieselbe Pruefung besteht wie ein vom Server gebauter Link
	// (wi_agent_link_is_safe_url): https, eigene Installation oder die eine Preis-Adresse.
	// Die Liste kommt aus PHP (linkPrefixes) — eine Wahrheit, nicht zwei. Was nicht durchkommt
	// (http://, fremder Host), bleibt Text: lesbar, aber kein Klick.
	function feaLinkIsSafe( href ) {
		var url = String( href || '' );
		if ( url.indexOf( 'https://' ) !== 0 ) {
			return false;
		}
		if ( /[\s<>"']/.test( url ) ) {
			return false;
		}
		var prefixes = [];
		if ( typeof window !== 'undefined' && window.wiFea && window.wiFea.linkPrefixes && window.wiFea.linkPrefixes.length ) {
			prefixes = window.wiFea.linkPrefixes;
		} else if ( typeof location !== 'undefined' && location.origin ) {
			prefixes = [ location.origin + '/' ];
		}
		prefixes = prefixes.concat( [ 'https://webinarignition.com/?' ] );
		for ( var i = 0; i < prefixes.length; i++ ) {
			var prefix = String( prefixes[ i ] || '' );
			if ( prefix !== '' && url.indexOf( prefix ) === 0 ) {
				return true;
			}
		}
		return false;
	}
	function feaAppendText( parent, text ) {
		// #Links (Stueck 7, 2026-11-21): neben **fett** und #RRGGBB wird jetzt auch jede
		// http(s)-Adresse ein echter Link. Eine Markdown-Adresse [Text](url) aus dem Prompt
		// bekommt den Text als Beschriftung, damit keine eckigen Klammern im Chat stehen.
		// Ein Satzzeichen direkt hinter der Adresse gehoert zum Satz, nicht zur Adresse: es
		// wird abgeschnitten und als Text hinter dem Link gezeichnet, damit der Link nicht
		// auf "…/preise." zeigt.
		var re = /\*\*([^*]+)\*\*|(^|[\s(:"'])#([0-9a-fA-F]{6})(?![0-9a-fA-F])|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|(https?:\/\/[^\s<>"']+)/g;
		var lastIndex = 0;
		var m;
		while ( ( m = re.exec( text ) ) !== null ) {
			if ( m.index > lastIndex ) {
				parent.appendChild( document.createTextNode( text.slice( lastIndex, m.index ) ) );
			}
			if ( m[ 1 ] !== undefined ) {
				var strong = document.createElement( 'strong' );
				strong.appendChild( document.createTextNode( m[ 1 ] ) );
				parent.appendChild( strong );
			} else if ( m[ 5 ] !== undefined ) {
				if ( feaLinkIsSafe( m[ 5 ] ) ) {
					parent.appendChild( feaLink( m[ 5 ], m[ 4 ] ) );
				} else {
					// Nicht sicher (http://, fremder Host): der Satz bleibt lesbar, aber ohne Klick.
					parent.appendChild( document.createTextNode( m[ 0 ] ) );
				}
			} else if ( m[ 6 ] !== undefined ) {
				var href = m[ 6 ];
				var tail = '';
				while ( href.length > 1 && /[.,;:!?)\]]$/.test( href ) ) {
					tail = href.slice( -1 ) + tail;
					href = href.slice( 0, -1 );
				}
				if ( ! feaLinkIsSafe( href ) ) {
					parent.appendChild( document.createTextNode( m[ 0 ] ) );
				} else {
					parent.appendChild( feaLink( href ) );
					if ( tail !== '' ) {
						parent.appendChild( document.createTextNode( tail ) );
					}
				}
			} else {
				if ( m[ 2 ] ) {
					parent.appendChild( document.createTextNode( m[ 2 ] ) );
				}
				parent.appendChild( feaHexSwatch( '#' + m[ 3 ] ) );
			}
			lastIndex = re.lastIndex;
		}
		if ( lastIndex < text.length ) {
			parent.appendChild( document.createTextNode( text.slice( lastIndex ) ) );
		}
	}

	// #Bullets (2026-09-03): Assistenten-Antworten schreiben Listen oft als "- …"-Zeilen
	// (auch "* …" oder "• …"), meist direkt unter einer Überschrift OHNE Leerzeile. Solche
	// Läufe werden als echte <ul>/<li> dargestellt statt als rohe Spiegelstriche. Es ist
	// reine Darstellung — der gespeicherte/gesendete Text bleibt unangetastet. feaAppendText
	// bleibt der Inline-Renderer (fett + Hex); diese Funktion steuert nur die Blockstruktur.
	// #Steps (2026-09-27): nummerierte Schritt-Zeilen ("1)", "2)", "1.") werden als <ol>
	// dargestellt, eine allein stehende "**…**"-Zeile als Ueberschrift-Block, und eine leere
	// Zeile trennt echte Absaetze (statt sie in den Fließtext zu schleifen). Ebenfalls reine
	// Darstellung — der gespeicherte und gesendete Text bleibt unveraendert.
	// Gepufferten Fließtext als echte Absaetze absetzen: eine leere Zeile trennt zwei Absaetze.
	function feaFlushParagraphs( entry, buf ) {
		var blocks = String( buf ).replace( /\n+$/, '' ).split( /\n[ \t]*\n/ );
		for ( var b = 0; b < blocks.length; b++ ) {
			var chunk = blocks[ b ].replace( /^\n+|\n+$/g, '' );
			if ( chunk === '' ) {
				continue;
			}
			var p = document.createElement( 'p' );
			p.className = 'wi-fea-p';
			feaAppendText( p, chunk );
			entry.appendChild( p );
		}
	}
	// #ruhe (Tobias 2026-11-08): der gelesene Rohdump liegt hinter "Details", nicht in der Blase.
	// Dieselbe Regel wie im Studio: sichtbar bleibt der Satz, die Daten klappen auf.
	function feaAppendDetails( entry, details, label ) {
		if ( ! entry || typeof details !== 'string' || '' === details ) {
			return;
		}
		if ( entry.querySelector( '.wi-fea-details' ) ) {
			return;
		}
		if ( ! label ) {
			label = ( cfg && cfg.i18n && cfg.i18n.replyDetails ) ? cfg.i18n.replyDetails : 'Details';
		}
		var wrap = document.createElement( 'details' );
		wrap.className = 'wi-fea-details';
		var sum = document.createElement( 'summary' );
		var lines = details.split( '\n' ).filter( function ( l ) { return l.replace( /\s/g, '' ) !== ''; } ).length;
		sum.textContent = label + ( lines > 0 ? ' (' + lines + ')' : '' );
		var pre = document.createElement( 'pre' );
		pre.className = 'wi-fea-details__body';
		pre.textContent = details;
		wrap.appendChild( sum );
		wrap.appendChild( pre );
		entry.appendChild( wrap );
	}

	function feaAppendMessage( entry, text ) {
		var norm = String( text == null ? '' : text ).replace( /\r\n?/g, '\n' );
		var lines = norm.split( '\n' );
		var bulletRe = /^ {0,3}(?:-|\*|•) (?!\s*$)(.*)$/;
		// Schritt-Zeile: "1) …"/"2) …" oder "1. …" — reine Nummerierung am Zeilenanfang.
		var stepRe = /^ {0,3}(\d{1,3})[.)]\s+(?!\s*$)(.*)$/;
		// Allein stehende Fett-Zeile ("**Titel**") = Ueberschrift-Block, nicht Inline-Fett.
		var headRe = /^ {0,3}\*\*([^*]+)\*\*[ \t]*$/;
		var buf = '';
		var list = null;   // offener <ul>, null wenn kein Bullet-Lauf läuft
		var steps = null;  // offene <ol>, null wenn kein Schritt-Lauf läuft
		var i, line, m;
		for ( i = 0; i < lines.length; i++ ) {
			line = lines[ i ];
			if ( ( m = bulletRe.exec( line ) ) ) {
				// Bullet-Zeile: zuerst den gepufferten Fließtext absetzen. Abschließende
				// Newlines trimmen — die Blockgrenze zur Liste stellt den Umbruch ohnehin her,
				// sonst entstünde (pre-wrap) eine leere Extra-Zeile zwischen Überschrift/Liste.
				if ( buf !== '' ) {
					feaFlushParagraphs( entry, buf );
					buf = '';
				}
				steps = null;
				if ( ! list ) {
					list = document.createElement( 'ul' );
					list.className = 'wi-fea-bullets';
					entry.appendChild( list );
				}
				var li = document.createElement( 'li' );
				feaAppendText( li, m[ 1 ] );
				list.appendChild( li );
			} else if ( ( m = stepRe.exec( line ) ) ) {
				// Nummerierte Schritt-Zeile: eigener <ol>-Lauf. Die Ziffern liefert das <ol>
				// selbst; startet die Nummerierung nicht bei 1, wird sie uebernommen.
				if ( buf !== '' ) {
					feaFlushParagraphs( entry, buf );
					buf = '';
				}
				list = null;
				if ( ! steps ) {
					steps = document.createElement( 'ol' );
					steps.className = 'wi-fea-steps';
					var startAt = parseInt( m[ 1 ], 10 );
					if ( startAt > 1 ) {
						steps.start = startAt;
					}
					entry.appendChild( steps );
				}
				var sli = document.createElement( 'li' );
				feaAppendText( sli, m[ 2 ] );
				steps.appendChild( sli );
			} else if ( ( m = headRe.exec( line ) ) ) {
				// Allein stehende **…**-Zeile: Ueberschrift-Block statt Inline-Fett.
				if ( buf !== '' ) {
					feaFlushParagraphs( entry, buf );
					buf = '';
				}
				list = null;
				steps = null;
				var head = document.createElement( 'p' );
				head.className = 'wi-fea-heading';
				var hstrong = document.createElement( 'strong' );
				// feaAppendText statt reinem Textknoten: ein Hex-Code in der Ueberschrift
				// behaelt seinen Farbbalken (wie im Fließtext).
				feaAppendText( hstrong, m[ 1 ] );
				head.appendChild( hstrong );
				entry.appendChild( head );
			} else if ( ( list || steps ) && line.replace( /\s/g, '' ) === '' ) {
				// Leere Zeile im laufenden Listen-Lauf: ignorieren, die Liste läuft weiter.
			} else {
				// Normale Textzeile: eine offene Liste beenden und die Zeile puffern.
				list = null;
				steps = null;
				buf += line + '\n';
			}
		}
		// Restlicher Fließtext: als Absaetze absetzen (leere Zeile trennt).
		if ( buf !== '' ) {
			feaFlushParagraphs( entry, buf );
		}
	}

	function appendMsg( role, text, extraClass ) {
		var entry = document.createElement( 'div' );
		entry.className = 'wi-fea-msg wi-fea-msg--' + role + ( extraClass ? ' ' + extraClass : '' );
		feaAppendMessage( entry, text );
		threadEl.appendChild( entry );
		if ( 'agent' === role ) {
			// Start at the TOP of the new reply, not its end.
			threadEl.scrollTop += entry.getBoundingClientRect().top - threadEl.getBoundingClientRect().top - 8;
		} else {
			threadEl.scrollTop = threadEl.scrollHeight;
		}
		return entry;
	}

	function renderThread() {
		threadEl.innerHTML = '';
		// WP-3: a rebuilt thread (history reload = session change) has no open privacy banner.
		feaPrivacyBanner = null;
		for ( var i = 0; i < thread.length; i++ ) {
			var item = thread[ i ];
			appendMsg( item.role === 'user' ? 'user' : 'agent', item.content || '' );
		}
		// #zustand: nach einem Reload steht der Host wieder am ENDE des Verlaufs, nicht am Anfang —
		// die appendMsg-Scrolls oben waehrend des Neu-Aufbaus enden sonst beliebig mitten im Thread
		// (bzw. bleiben bei verstecktem Panel ganz aus, weil ein display:none-Container keine
		// Scrollhoehe hat). Der letzte Zustand gewinnt: volle Fahrt ans Ende der letzten Nachricht.
		// Die Fluss-Zeile kommt nach dem Neuaufbau zurueck (sie wird mit dem Thread geleert).
		feaDrawFlowHint();
		threadEl.scrollTop = threadEl.scrollHeight;
		// VERSIONS-GATE (Tobias 2026-10-15, Pruefer-Fund FUND 3): der Neu-Aufbau hat den Banner
		// mitgenommen; ein Verlaufswechsel aendert nichts an der zu alten Fassung, also zurueck.
		feaVersionBanner();
	}

	// Support-Begrüßung (Tobias 2026-09-12): auf der Support-/Übersichts-Fläche zeigt der Mini
	// beim ersten Öffnen eine freundliche erste Zeile. Sie wird NUR angezeigt, nie in `thread`
	// gelegt (kein Verlauf, kein Server-Save) und per Klasse gegen Doppelung geschützt.
	function feaMaybeSupportGreeting() {
		if ( ! cfg || cfg.surface !== 'overview' || ! cfg.supportIntro ) {
			return;
		}
		if ( thread.length > 0 ) {
			return;
		}
		if ( threadEl.querySelector( '.wi-fea-msg--support-intro' ) ) {
			return;
		}
		appendMsg( 'agent', cfg.supportIntro, 'wi-fea-msg--support-intro' );
	}

	// #HC-Migration-Usability (Tobias 2026-09-29): proactive HC opening. On a legacy HardCoded
	// campaign the Mini cannot edit anything, so it says so the moment it opens and offers the
	// migration as tappable chips right away — the host does not have to type into a dead end
	// first. Text + chips come from the server (cfg.hcIntro / cfg.hcChips, one helper); a chip
	// sends its label as a normal message, and the server turns a migration chip into the Studio
	// hand-over (wi_agent_chat_hc_choice). Shown ONLY when the thread is empty (first open), never
	// saved to the history — same pattern as the support greeting.
	function feaMaybeHcGreeting() {
		if ( ! cfg || ! cfg.hcIntro || ! cfg.hcChips || ! cfg.hcChips.length ) {
			return;
		}
		// #debug/UI: mark the panel so the HC state is visible in the DOM (styling + tests).
		try { if ( panel ) { panel.classList.add( 'wi-fea-hc-campaign' ); } } catch ( e ) { /* ignore */ }
		// Tobias 2026-09-29: SHOW IT EVEN WITH A HISTORY. The Mini cannot edit an HC campaign, so the
		// way forward must be visible the moment the panel opens — not only in a brand-new chat. A
		// host who already has a chat here (like the one that produced the dead-end answer) would
		// otherwise never see the chips. Guard only against showing it twice in one open panel.
		if ( threadEl.querySelector( '.wi-fea-msg--hc-intro' ) ) {
			return;
		}
		// Put it ON TOP of the thread, above any existing history, so it is the first thing the host
		// sees — the migration question belongs at the start, not buried under old turns.
		var hcMsg = appendMsg( 'agent', cfg.hcIntro, 'wi-fea-msg--hc-intro' );
		renderOptions( cfg.hcChips.slice(), '' );
		var hcOpts = threadEl.lastChild;
		try {
			if ( threadEl.firstChild !== hcMsg ) {
				threadEl.insertBefore( hcMsg, threadEl.firstChild );
			}
			if ( hcOpts && threadEl.firstChild !== hcOpts ) {
				threadEl.insertBefore( hcOpts, hcMsg.nextSibling );
			}
		} catch ( e ) { /* ignore */ }
		feaScrollToLatest();
	}

	function lastRecent( limit ) {
		var out = [];
		for ( var i = Math.max( 0, thread.length - limit ); i < thread.length; i++ ) {
			out.push( { role: thread[ i ].role, content: thread[ i ].content } );
		}
		return out;
	}

	// #Verlauf (Tobias 2026-09-26): H2/H3 — Aufgabengrenze + Ein-Zeilen-Kontext.
	// Konservative, deterministische Heuristik (identisch zur Server-Seite
	// wi_agent_chat_message_is_follow_up / wi_agent_chat_assistant_text_is_finished_action):
	// - "Folgebezug": die Host-Nachricht ist nur ein Zitat ("> …", markierter Text) ODER eine
	//   reine Bestaetigung ("ja/passt/ok/weiter/genau/…", hoechstens drei solche Woerter).
	// - "abgeschlossene Aktion": die letzte Agenten-Antwort markiert selbst ein fertiges
	//   Ergebnis ("Done:" / "now reads" / "now saved").
	// Nur wenn BEIDES sicher zutrifft, faellt der Verlauf vor dieser Grenze in die
	// Ein-Zeilen-Zusammenfassung (H3) statt wortwoertlich mitzureisen. Sonst: unveraendert.
	function feaIsFollowUpMessage( msg ) {
		var t = String( msg || '' );
		// Zitat-Prefix (markierter Text) => Bezug auf den vorhandenen Anker, kein neues Ziel.
		if ( /^\s*>/.test( t ) ) { return true; }
		var norm = t.toLowerCase().replace( /[.,!?;:„“"'’()\[\]]/g, ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( ! norm ) { return true; }
		var confirm = { ja: 1, yes: 1, ok: 1, okay: 1, passt: 1, pass: 1, weiter: 1, genau: 1, gerne: 1, super: 1, danke: 1, gut: 1, richtig: 1, korrekt: 1, perfekt: 1, stimmt: 1, nein: 1, no: 1, nope: 1, yep: 1, sure: 1, continue: 1, perfect: 1, great: 1, right: 1, thanks: 1, thx: 1 };
		if ( confirm[ norm ] ) { return true; }
		var parts = norm.split( ' ' );
		if ( parts.length <= 3 ) {
			var all = true;
			for ( var i = 0; i < parts.length; i++ ) {
				if ( ! confirm[ parts[ i ] ] ) { all = false; break; }
			}
			if ( all ) { return true; }
		}
		return false;
	}
	function feaAgentTextIsFinishedAction( text ) {
		var t = String( text || '' );
		return /\bdone\s*:/i.test( t ) || /\bnow reads\b/i.test( t ) || /\bnow saved\b/i.test( t );
	}
	function feaLastAgentIndex() {
		for ( var i = thread.length - 1; i >= 0; i-- ) {
			var r = String( ( thread[ i ] && thread[ i ].role ) || '' );
			if ( r === 'agent' || r === 'assistant' ) { return i; }
		}
		return -1;
	}
	// Alles, was vor dem Fenster (H1, letzte <limit> Turns) UND vor der Aufgabengrenze (H2)
	// liegt, zu EINEM Satz; die letzten <limit> Turns bleiben wortwoertlich. Leer => kein Feld.
	function feaSessionSummaryText( limit, message ) {
		var start = Math.max( 0, thread.length - limit );
		var boundary = -1;
		if ( ! feaIsFollowUpMessage( message ) ) {
			var last = feaLastAgentIndex();
			if ( last >= 0 && feaAgentTextIsFinishedAction( thread[ last ].content ) ) { boundary = last; }
		}
		// Der Server schneidet bis einschliesslich des fertigen Assistant-Turns; dieselbe Grenze
		// gilt fuer die Zusammenfassung, damit der wegfallende "Done"-Turn nicht verloren geht.
		var end = start;
		if ( boundary >= 0 && ( boundary + 1 ) > end ) { end = boundary + 1; }
		if ( end <= 0 ) { return ''; }
		var dropped = thread.slice( 0, end );
		var lastFinished = '';
		for ( var k = dropped.length - 1; k >= 0; k-- ) {
			var rr = String( ( dropped[ k ] && dropped[ k ].role ) || '' );
			if ( rr === 'agent' || rr === 'assistant' ) {
				lastFinished = String( dropped[ k ].content || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 120 );
				break;
			}
		}
		if ( ! lastFinished ) { return 'Earlier in this chat: ' + dropped.length + ' turns.'; }
		return 'Earlier in this chat: ' + dropped.length + ' turns; last finished: ' + lastFinished;
	}

	function saveHistory() {
		var blob = {
			v: 1,
			savedAt: Date.now(),
			pluginVer: cfg.pluginVer || '',
			targetId: String( cfg.webinarId || '' ),
			intent: '',
			// #512kb (2026-09-15): der Server lehnt Sessions ueber 512 KB ab (wi-agent-rest.php,
			// wi_agent_rest_sessions_save). Anzeige und laufende Sitzung behalten den vollen
			// Verlauf; nur die Server-Zeile traegt die letzten 40 Zuege.
			thread: thread.slice( -40 ),
			fluidFacts: {
				existing_webinar_id: String( cfg.webinarId || '' ),
				surface: cfg.surface || 'registration',
				page_url: cfg.pageUrl || ''
			},
			fluidRecent: []
		};
		// W1b (Fork 2, 2026-09-11): this row is shared with the Studio, which writes its own
		// fields into it (draftCart, fluidProtected, quality, planEnvelope, applyResult, …).
		// Read the row first and overlay only this mini-agent's fields, so a save here never
		// drops what the Studio put there. Captured now so a concurrent fork cannot shift the
		// id under our own POST.
		var targetId = sessionId;
		function postSession( session ) {
			api( '/sessions', 'POST', { id: targetId, session: session } ).then( function ( res ) {
				// The server may fork a session another admin owns into our own store under a
				// fresh id (#A2141). Adopt the returned id so the next autosave lands on the
				// fork instead of re-forking a fresh orphan on every turn.
				feaSaveFailReported = false;
				var id = res && res.id ? String( res.id ) : '';
				if ( id && id !== targetId ) {
					persistSessionId( id );
				}
			} ).catch( function () {
				// History persistence is best-effort — never block the conversation on it — but
				// a failed POST is no longer silent: one honest line in the chat per error run.
				if ( ! feaSaveFailReported ) {
					feaSaveFailReported = true;
					appendMsg( 'agent', cfg.i18n.saveFailed || 'I could not save this conversation. The chat still works, but it may not be here after a reload.', 'wi-fea-msg--error' );
				}
			} );
		}
		api( '/sessions/' + encodeURIComponent( targetId ), 'GET' ).then( function ( res ) {
			var existing = ( res && res.session && typeof res.session === 'object' && ! Array.isArray( res.session ) && res.session.v )
				? res.session
				: null;
			if ( ! existing ) {
				// Nothing stored yet (or an empty row): save our blob unchanged, as before.
				return postSession( blob );
			}
			// Start from the existing server row, then overlay this mini-agent's own fields, so
			// Studio-only fields survive the save.
			var merged = existing;
			merged.v = blob.v;
			merged.savedAt = blob.savedAt;
			merged.pluginVer = blob.pluginVer;
			merged.targetId = blob.targetId;
			merged.intent = blob.intent;
			merged.thread = blob.thread;
			// Union, not overwrite: keep the Studio's host-captured facts and overlay this FEA's
			// own keys (existing_webinar_id, surface, page_url) on top.
			merged.fluidFacts = Object.assign(
				{},
				( existing.fluidFacts && 'object' === typeof existing.fluidFacts ) ? existing.fluidFacts : {},
				( blob.fluidFacts && 'object' === typeof blob.fluidFacts ) ? blob.fluidFacts : {}
			);
			merged.fluidRecent = blob.fluidRecent;
			return postSession( merged );
		} ).catch( function () {
			// GET failed: never block the save — POST our blob as today.
			return postSession( blob );
		} );
	}

	function renderLoadedThread( res ) {
		if ( ! res || ! res.session || ! res.session.thread ) {
			return false;
		}
		var loaded = [];
		var list = res.session.thread || [];
		for ( var i = 0; i < list.length; i++ ) {
			var t = list[ i ];
			if ( ! t ) {
				continue;
			}
			var role = t.role === 'user' ? 'user' : 'agent';
			var content = ( typeof t.content === 'string' && t.content !== '' )
				? t.content
				: ( typeof t.text === 'string' ? t.text : '' );
			if ( content === '' ) {
				continue;
			}
			loaded.push( { role: role, content: content } );
		}
		if ( loaded.length ) {
			thread = loaded;
			renderThread();
			return true;
		}
		return false;
	}

	function loadHistoryFrom( id ) {
		return api( '/sessions/' + encodeURIComponent( id ), 'GET' ).then( renderLoadedThread )
			.catch( function () {
				/* 404 (no history yet) or a failed fetch: start empty. */
				return false;
			} );
	}

	function loadHistory() {
		// Always try the deterministic per-admin id first; if it was forked to another admin
		// (#A2141), load the id this admin last adopted instead.
		loadHistoryFrom( cfg.sessionId ).then( function ( found ) {
			if ( ! found && sessionId && sessionId !== cfg.sessionId ) {
				return loadHistoryFrom( sessionId );
			}
			return found;
		} ).then( function () {
			// Prüfer-NIEDRIG-3 (2026-09-05): die Reload-Undo-Zeile erst NACH dem (erfolgreichen
			// oder leeren) Historie-Laden ans Thread-Ende haengen — nie in die Mitte eines gerade
			// neu aufgebauten Verlaufs.
			feaRenderReloadUndo();
			// Support (Tobias 2026-09-12): nach dem Laden — und nur wenn wirklich kein Verlauf
			// existiert — die freundliche Begrüßung zeigen (nie in den Server-Verlauf geschrieben).
			feaMaybeSupportGreeting();
			// #HC-Migration-Usability (2026-09-29): dieselbe Stelle, für die proaktive
			// HC-Migrations-Anzeige — nur wenn diese Kampagne eine Legacy-HC ist (cfg.hcIntro leer sonst).
			feaMaybeHcGreeting();
			// VERSIONS-GATE (Tobias 2026-10-15): zuletzt der Versions-Banner — er setzt sich
			// bewusst an den ANFANG des Threads (oberhalb der Begrüßungen), damit der Host die
			// blockierte Funktion zuerst sieht. Leer, wenn nichts ansteht.
			feaVersionBanner();
			// OPTIN-35 (Tobias 2026-11-14): die vierte Frage hat das Neuladen ueberlebt. Ist die
			// Adresse inzwischen bestaetigt, geht sie jetzt raus; sonst steht die Zeile ueber der
			// Karte. Zuletzt, damit der Verlauf vorher steht.
			feaResumeHeldTurn();
		} );
	}

	// Bewusst KEINE Migration des alten Mini-Verlaufs (fe<campaign_id> / fesettings / fesupport
	// oder eine s…-Fork-Id): ein Alt-Import waere genau der Pfad, ueber den ein Reset oder
	// Loeschen des Chats beim naechsten Reload still rueckgaengig gemacht wuerde (§40/§60).
	// Die neuen fea…u<uid>-Ids sind pro Admin eindeutig; wer nach dem Umstieg leer startet,
	// startet leer — der alte, mit dem Studio vermischte Verlauf bleibt bewusst unberuehrt.

	// #flame (2026-09-03): the WebinarIgnition flame as the "I'm working on it" indicator, same
	// artwork + CSS flicker as the backend Studio agent (assets/wi-agent-admin.js/.css). The real
	// logo image (cfg.flameUrl) animates via CSS, so there are no sprite frames and no JS timer.
	function flameWrapMarkup() {
		var src = cfg.flameUrl || '';
		if ( ! src ) {
			return '';
		}
		return '<span class="wi-fea-flame-wrap"><img class="wi-fea-flame" src="' + src + '" alt="" aria-hidden="true" /></span>';
	}
	function showThinking( label ) {
		hideThinking();
		var row = document.createElement( 'div' );
		row.className = 'wi-fea-thinking';
		row.id = 'wi-fea-thinking';
		row.setAttribute( 'role', 'status' );
		row.setAttribute( 'aria-live', 'polite' );
		var flame = flameWrapMarkup();
		if ( flame ) {
			row.innerHTML = flame;
		}
		var lbl = document.createElement( 'span' );
		lbl.className = 'wi-fea-thinking-label';
		lbl.textContent = label || cfg.i18n.thinking || '';
		row.appendChild( lbl );
		threadEl.appendChild( row );
		threadEl.scrollTop = threadEl.scrollHeight;
	}
	function hideThinking() {
		var row = el( 'wi-fea-thinking' );
		if ( row && row.parentNode ) {
			row.parentNode.removeChild( row );
		}
	}

	// Tobias 2026-09-15: der optionale, empfohlene naechste Schritt (res.next_step, Server-Feld)
	// wird als EIN hervorgehobener Chip an den Anfang der Options-Zeile gestellt (Muster: der
	// Studio-Chip in wi-agent-admin.js). Fehlt das Feld, bleibt alles exakt wie zuvor.
	function renderOptions( options, nextStep ) {
		var step = ( nextStep && String( nextStep ) ) ? String( nextStep ) : '';
		if ( ( ! options || ! options.length ) && ! step ) {
			return;
		}
		var row = document.createElement( 'div' );
		row.className = 'wi-fea-options';
		if ( step ) {
			var ns = document.createElement( 'button' );
			ns.type = 'button';
			ns.className = 'wi-fea-option wi-fea-option--next';
			// Inline, damit der Chip unabhaengig vom Theme sichtbar hervorgehoben ist (wie der
			// Studio-Chip); die Markenfarbe kommt aus der Mini-Palette, mit festem Fallback.
			ns.style.cssText = 'font-weight:600;border:1px solid var(--wi-fea-brand, #1a7f37);color:var(--wi-fea-brand, #1a7f37);background:#fff;';
			ns.textContent = step;
			ns.disabled = sending;
			ns.addEventListener( 'click', function () {
				send( step, { flowChoice: step } );
			} );
			row.appendChild( ns );
		}
		for ( var i = 0; i < options.length; i++ ) {
			( function ( opt ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wi-fea-option';
			b.textContent = opt;
			// #busy: options are inert while a turn is in flight — the send() guard already blocks
			// the double-send; this makes the state visible on freshly rendered buttons.
			b.disabled = sending;
			b.addEventListener( 'click', function () {
				// DER FLUSS-RUECKWEG (Tobias 2026-10-06): der Chip meldet sich als Wahl —
				// welcher Schritt war offen (feaFlowStep aus der letzten Antwort), welcher
				// Chip wurde gedrueckt. Der Relay rechnet damit exakt, statt zu raten.
				send( opt, { flowChoice: opt } );
			} );
				row.appendChild( b );
			} )( options[ i ] );
		}
		threadEl.appendChild( row );
	}

	// S9 (Tobias 2026-10-08): die dezente Positions-Zeile kommt seit 2026-11-28 aus dem
	// gemeinsamen Client (assets/wi-flow-client.js, WIFlow.hint). Der eigene Zeichner hier ist
	// entfallen (Schritt 3 in fluss-alle-tueren.md): eine Form, eine Sprache, drei Tueren.
	// Der Verlauf wird beim Laden neu aufgebaut (renderThread) und nimmt die Zeile mit;
	// deshalb zeichnet diese eine Stelle sie an jedem Ort, an dem der Thread neu entsteht.
	function feaDrawFlowHint() {
		if ( ! window.WIFlow || ! window.WIFlow.hint || ! threadEl ) { return; }
		window.WIFlow.hint( threadEl );
		threadEl.scrollTop = threadEl.scrollHeight;
	}


	// #Ask (2026-09-27): gebuendelte Rueckfragen (res.ask.groups) im Mini rendern — dieselbe
	// Form wie im Studio (wi-agent-admin.js, wiRenderChatAsk): Radio-/Checkbox-Gruppen plus EIN
	// gemeinsames, gesperrtes "Weiter". Die Antwort geht als EINE normale Chat-Nachricht raus
	// (send()), genau wie ein flacher Options-Chip; flache options + next_step bleiben
	// unveraendert (renderOptions). Reine Darstellung — die Wahl trifft allein der Host.
	var feaAskSeq = 0;
	function feaSanitizeAskGroups( groups ) {
		var out = [];
		var textUsed = false;
		// Defensiv: nur echte Arrays verarbeiten — ein kaputter/aelterer Relay-Wert darf den
		// ganzen Turn nicht in den Fehlerzweig kippen (dann waeren History-Save/Links weg).
		if ( Object.prototype.toString.call( groups ) !== '[object Array]' ) { return out; }
		groups.forEach( function ( g ) {
			if ( ! g || ! ( g.options && g.options.length ) ) { return; }
			var multi = !! ( g.multi || 'checkbox' === g.type );
			var opts = [];
			g.options.forEach( function ( o ) {
				var label = ( typeof o === 'string' ) ? o : ( o && ( o.label || o.id ) );
				if ( ! label ) { return; }
				// Hoechstens EIN Freitext-Feld ueber die ganze Frage hinweg.
				var isText = ! textUsed && o && 'text' === o.input;
				if ( isText ) { textUsed = true; }
				opts.push( {
					id: String( o && o.id ? o.id : label ),
					label: String( label ),
					input: isText ? 'text' : null,
					placeholder: ( o && o.placeholder ) ? String( o.placeholder ) : ''
				} );
			} );
			if ( ! opts.length ) { return; }
			out.push( {
				id: String( g.id || g.label || out.length ),
				label: String( g.label || g.id || '' ),
				multi: multi,
				options: opts
			} );
		} );
		return out;
	}
	// Bindet die Gruppen im DOM: zeigt das Freitext-Feld des gewaehlten Eintrags, haelt "Weiter"
	// gesperrt, solange eine Frage offen ist, und sendet erst beim Klick auf "Weiter" — nie pro
	// Auswahl/Tastendruck.
	function feaBindAskGroups( container, groups, onSubmit ) {
		var submitBtn = container.querySelector( '.wi-fea-ask-submit' );
		var openHint = container.querySelector( '.wi-fea-ask-open-hint' );
		var groupEls = container.querySelectorAll( '.wi-fea-ask-group' );

		function textInputFor( optInput ) {
			return container.querySelector( '.wi-fea-ask-option-input[data-for="' + optInput.id + '"]' );
		}
		function optionFor( g, id ) {
			var found = null;
			g.options.forEach( function ( o ) { if ( o.id === id ) { found = o; } } );
			return found;
		}
		function syncCheckedStyle() {
			container.querySelectorAll( '.wi-fea-ask-option' ).forEach( function ( lab ) {
				var inp = lab.querySelector( 'input' );
				if ( inp ) { lab.classList.toggle( 'is-checked', !! inp.checked ); }
			} );
		}
		function syncTextVisibility() {
			container.querySelectorAll( '.wi-fea-ask-option-input' ).forEach( function ( ta ) {
				var forId = ta.getAttribute( 'data-for' );
				var optInput = forId ? container.querySelector( '#' + forId ) : null;
				var show = !! ( optInput && optInput.checked );
				ta.style.display = show ? 'block' : 'none';
				ta.disabled = ! show;
			} );
		}
		function optionsAnswered( gEl, g ) {
			var checked = gEl.querySelectorAll( 'input:checked' );
			if ( ! checked.length ) { return false; }
			var ok = true;
			checked.forEach( function ( inp ) {
				var opt = optionFor( g, inp.value );
				if ( opt && opt.input ) {
					var ta = textInputFor( inp );
					if ( ! ta || ! ( ta.value || '' ).replace( /^\s+|\s+$/g, '' ) ) { ok = false; }
				}
			} );
			return ok;
		}
		function groupComplete( gEl, g ) {
			// Jede Gruppe zaehlt mit demselben Mass: mindestens eine Wahl, und ein gewaehltes
			// Freitext-Feld ist gefuellt. Kein Gruppen-Confirm, keine Sperre (Tobias 2026-11-23:
			// die Karte sperrte sich nach dem Bestaetigen selbst).
			return optionsAnswered( gEl, g );
		}
		function syncSubmit() {
			var open = [];
			groupEls.forEach( function ( gEl, gi ) {
				if ( ! groupComplete( gEl, groups[ gi ] ) ) { open.push( groups[ gi ].label ); }
			} );
			if ( submitBtn ) { submitBtn.disabled = !! open.length; }
			if ( openHint ) {
				openHint.textContent = open.length
					? ( ( cfg.i18n.askStillOpen || 'Still open: %s' ).replace( '%s', open.join( ', ' ) ) )
					: '';
			}
		}

		container.querySelectorAll( 'input[type="radio"], input[type="checkbox"]' ).forEach( function ( inp ) {
			inp.addEventListener( 'change', function () {
				syncCheckedStyle();
				syncTextVisibility();
				if ( inp.checked ) {
					var ta = textInputFor( inp );
					if ( ta ) { ta.disabled = false; ta.style.display = 'block'; ta.focus(); }
				}
				syncSubmit();
			} );
		} );
		container.querySelectorAll( '.wi-fea-ask-option-input' ).forEach( function ( ta ) {
			// Kein Send-Hook beim Tippen — erst "Weiter" schickt die gebuendelte Antwort.
			ta.addEventListener( 'input', syncSubmit );
		} );
		syncCheckedStyle();
		syncTextVisibility();
		syncSubmit();

		// Kein Gruppen-Bestaetigungsknopf mehr: eine Mehrfachauswahl ist beantwortet, sobald ein
		// Kaestchen sitzt, und bleibt bis zum gemeinsamen "Weiter" frei aenderbar.

		if ( submitBtn ) {
			submitBtn.addEventListener( 'click', function () {
				if ( submitBtn.disabled ) { return; }
				var lines = [];
				groupEls.forEach( function ( gEl, gi ) {
					var g = groups[ gi ];
					var checked = gEl.querySelectorAll( 'input:checked' );
					var labels = [];
					checked.forEach( function ( inp ) {
						var opt = optionFor( g, inp.value );
						if ( ! opt ) { return; }
						if ( opt.input ) {
							var ta = textInputFor( inp );
							var val = ta ? ( ta.value || '' ).replace( /^\s+|\s+$/g, '' ) : '';
							if ( val ) { labels.push( val ); }
						} else {
							labels.push( opt.label );
						}
					} );
					if ( labels.length ) { lines.push( g.label + ': ' + labels.join( ', ' ) ); }
				} );
				onSubmit( lines.join( '\n' ) );
			} );
		}
	}
	// Baut EIN abgesetztes <div class="wi-fea-ask"> fuer { groups, submit }. Gibt null zurueck,
	// wenn nichts darstellbar ist. Kein Modell-HTML: jede Beschriftung geht als Textknoten ins DOM.
	function feaCreateAskElement( ask, onSubmit ) {
		var groups = feaSanitizeAskGroups( ask && ask.groups );
		if ( ! groups.length ) { return null; }
		feaAskSeq += 1;
		var prefix = 'wi-fea-ask-' + feaAskSeq;
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-fea-ask';
		groups.forEach( function ( g, gi ) {
			var name = prefix + '-g' + gi;
			var gWrap = document.createElement( 'div' );
			gWrap.className = 'wi-fea-ask-group';
			gWrap.setAttribute( 'data-group', String( gi ) );
			var gLabel = document.createElement( 'p' );
			gLabel.className = 'wi-fea-ask-group-label';
			gLabel.id = name + '-label';
			gLabel.textContent = g.label;
			gWrap.appendChild( gLabel );
			var optsWrap = document.createElement( 'div' );
			optsWrap.className = 'wi-fea-ask-options';
			optsWrap.setAttribute( 'role', g.multi ? 'group' : 'radiogroup' );
			optsWrap.setAttribute( 'aria-labelledby', name + '-label' );
			g.options.forEach( function ( o, oi ) {
				var inputId = name + '-o' + oi;
				var lab = document.createElement( 'label' );
				lab.className = 'wi-fea-ask-option';
				lab.setAttribute( 'for', inputId );
				var inp = document.createElement( 'input' );
				inp.type = g.multi ? 'checkbox' : 'radio';
				inp.id = inputId;
				inp.name = name;
				inp.value = o.id;
				lab.appendChild( inp );
				var span = document.createElement( 'span' );
				span.className = 'wi-fea-ask-option-label';
				span.textContent = o.label;
				lab.appendChild( span );
				optsWrap.appendChild( lab );
				if ( o.input ) {
					var ta = document.createElement( 'input' );
					ta.type = 'text';
					ta.className = 'wi-fea-ask-option-input';
					ta.setAttribute( 'data-for', inputId );
					ta.placeholder = o.placeholder || '';
					ta.disabled = true;
					optsWrap.appendChild( ta );
				}
			} );
			gWrap.appendChild( optsWrap );
			wrap.appendChild( gWrap );
		} );
		var foot = document.createElement( 'p' );
		foot.className = 'wi-fea-ask-footer';
		var submit = document.createElement( 'button' );
		submit.type = 'button';
		submit.className = 'wi-fea-ask-submit';
		submit.disabled = true;
		submit.textContent = ( ask && ask.submit ) || cfg.i18n.askContinue || 'Continue';
		foot.appendChild( submit );
		var hint = document.createElement( 'span' );
		hint.className = 'wi-fea-ask-open-hint';
		hint.setAttribute( 'role', 'status' );
		foot.appendChild( hint );
		wrap.appendChild( foot );
		feaBindAskGroups( wrap, groups, onSubmit );
		return wrap;
	}
	function feaClearAsk() {
		var old = threadEl.querySelector( '.wi-fea-ask' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
	}
	function feaRenderAsk( ask ) {
		feaClearAsk();
		var askEl = feaCreateAskElement( ask, function ( message ) {
			if ( askEl && askEl.parentNode ) { askEl.parentNode.removeChild( askEl ); }
			send( message );
		} );
		if ( ! askEl ) { return; }
		threadEl.appendChild( askEl );
		threadEl.scrollTop = threadEl.scrollHeight;
	}
	// Antwort-Zeile eines Turns: gebuendelte Frage (ask) hat Vorrang, sonst die flachen
	// Options-Chips + next_step — exakt wie im Studio. Turns ohne ask bleiben unveraendert.
	function feaRenderReplyActions( res ) {
		// DIE TEILE (Tobias 2026-11-09): die laufende Auftragsliste kommt als eigenes Feld
		// (res.pieces, Quelle ist der Fakt pieces). Sie wird gezeichnet UND im Browser
		// gepuffert, damit die Spalte einen Reload uebersteht. Kommt das Feld leer, ist der
		// Auftrag zu Ende und die Spalte verschwindet (kein leerer Kasten).
		if ( res && Object.prototype.toString.call( res.pieces ) === '[object Array]' ) {
			feaStorePieces( res.pieces );
			feaRenderPieces( res.pieces );
		}
		// DER FLUSS (Tobias 2026-10-06): den offenen Schritt der letzten Antwort merken —
		// der naechste Chip-Klick meldet ihn als flow_step zurueck. Seit 2026-11-28 haelt
		// Schritt und Strecke der gemeinsame Client (WIFlow.adopt); diese Tuer liest nur
		// noch dort (Schritt 3). KEIN flow => alter Stand wird geleert (Pruefer-Fund 6).
		if ( window.WIFlow && window.WIFlow.adopt ) { window.WIFlow.adopt( res ); }
		// Die vom Fluss geschriebenen Fakten merken (06.12.2026): sie reisen im naechsten Zug
		// wieder mit, sonst fragt der Fluss dasselbe Feld erneut.
		if ( res && res.flow && res.flow.setzt && typeof res.flow.setzt === 'object' ) {
			Object.keys( res.flow.setzt ).forEach( function ( k ) { feaFlowFacts[ k ] = res.flow.setzt[ k ]; } );
			feaFlowFactsSave();
		}
		var feaStepNow = ( window.WIFlow && window.WIFlow.step ) ? window.WIFlow.step() : { jetzt: '', strecke: '' };
		feaFlowStep = feaStepNow.jetzt;
		feaFlowStrecke = feaStepNow.strecke;
		// Der Fluss ist zu Ende: die Tuer schweigt wieder und editiert (06.12.2026).
		if ( feaFlowStep === 'fertig' ) { feaFlowAktiv = false; }
		if ( res && res.ask && Object.prototype.toString.call( res.ask.groups ) === '[object Array]' && res.ask.groups.length ) {
			feaRenderAsk( res.ask );
			// S9 (Tobias 2026-10-08): die Positions-Zeile aus DIESER Antwort — unter der
			// Frage/den Chips. Gezeichnet vom gemeinsamen Client, dieselbe Form ueberall.
			feaDrawFlowHint();
			return;
		}
		renderOptions( res && res.options ? res.options : [], res && res.next_step );
		feaDrawFlowHint();
	}

	// ---- WP-3 (2026-09-05): persistenter Datenschutz-Banner ----
	// While a privacy question is open (privacy_pending on every chat response — server truth,
	// Prüfer-Befund MEDIUM-3) the host sees a small persistent banner with ONLY the title, the two
	// answer chips and — when resolvable — the manual import link. The full question text is the
	// agent bubble in the thread and is never duplicated in the banner (Prüfer-Befund LOW-4).
	// Unrelated turns run normally to the model (no "Sorry" reask, Regel 4); the banner stays
	// until the server reports privacy_pending:false — the answer (typed or tapped) consumed the
	// hold, or the 30-min TTL expired server-side.
	var feaPrivacyBanner = null;
	function feaClearPrivacyBanner() {
		if ( feaPrivacyBanner && feaPrivacyBanner.parentNode ) {
			feaPrivacyBanner.parentNode.removeChild( feaPrivacyBanner );
		}
		feaPrivacyBanner = null;
	}
	function feaRenderPrivacyBanner( options, link ) {
		feaClearPrivacyBanner();
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-fea-privacy-pending';
		wrap.style.cssText = 'border-left:3px solid #d54e21;background:#fdf3ee;border-radius:4px;padding:8px 12px;margin:8px 0;';
		var head = document.createElement( 'div' );
		head.className = 'wi-fea-privacy-pending__title';
		head.textContent = cfg.i18n.privacyPendingTitle || 'Privacy confirmation pending';
		wrap.appendChild( head );
		( options || [] ).forEach( function ( opt ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wi-fea-option wi-fea-privacy-pending__chip';
			b.textContent = opt;
			b.addEventListener( 'click', function () {
				// The answer consumes the hold on the server; drop the banner right away.
				feaClearPrivacyBanner();
				send( opt );
			} );
			wrap.appendChild( b );
		} );
		if ( link ) {
			var a = document.createElement( 'a' );
			a.className = 'wi-fea-privacy-pending__link';
			a.href = link;
			a.target = '_blank';
			a.rel = 'noopener';
			a.textContent = cfg.i18n.privacyManualImport || 'Manual import';
			wrap.appendChild( a );
		}
		threadEl.appendChild( wrap );
		feaPrivacyBanner = wrap;
	}
	function feaPrivacyAnswerMatches( text ) {
		if ( ! feaPrivacyBanner ) {
			return false;
		}
		var t = String( text || '' ).replace( /^\s+|\s+$/g, '' ).toLowerCase();
		var chips = feaPrivacyBanner.querySelectorAll( '.wi-fea-privacy-pending__chip' );
		for ( var i = 0; i < chips.length; i++ ) {
			if ( String( chips[ i ].textContent || '' ).trim().toLowerCase() === t ) {
				return true;
			}
		}
		return false;
	}

	// ---- Editor-Kontext (Backend je-Webinar): wo steht der Host, welche Seite wird editiert? ----
	// Der Mini-Agent laeuft seit Phase 4 auch auf admin.php?page=webinarignition-dashboard&id=<id>
	// (cfg.surface === 'editor'). Die echte Zielseite ergibt sich aus dem AKTIVEN Editor-Tab
	// (Registrierung -> Reg-Seite, Danke -> Danke-Seite, Video/Replay -> Live-Raum) — damit weiss
	// der Chat immer, wofuer er gerade spricht, statt zu raten. Derselbe Verlauf (fe<campaign_id>)
	// wie auf den Teilnehmer-Seiten, nur der Ort ist ein anderer.
	function feaIsEditor() {
		return ( 'editor' === cfg.surface );
	}
	function feaActiveTabName() {
		try {
			if ( window.wiActiveTab ) {
				return String( window.wiActiveTab );
			}
			var sel = document.querySelector( '.editNav .editItem.editSelected' );
			if ( sel ) {
				return String( sel.getAttribute( 'tab' ) || '' );
			}
		} catch ( e ) { /* ignore */ }
		return '';
	}
	var FEA_TAB_PAGE = { tab3: 'registration', tab4: 'thankyou', tab2: 'webinar', tab5: 'webinar' };
	function feaActivePageSurface() {
		if ( ! feaIsEditor() ) {
			return null;
		}
		return FEA_TAB_PAGE[ feaActiveTabName() ] || null;
	}
	// Stufe 2 (2026-09-06, je-Editor-Module): welcher Editor-Tab traegt welches Seiten-Modul.
	// Der aktive Tab entscheidet — derselbe Ort wie FEA_TAB_PAGE — und der Slug geht als `module`
	// mit dem Turn mit (Server-Whitelist gegen die Modul-Map des Packs; unbekannt => Basis).
	// Text-/Seiten-Tabs (tab3/tab4) und Overview/Replay/Advanced/Look&pages (tab1/tab5/tab6/tab9)
	// behalten bewusst KEIN Modul: dort gilt weiter die Basis mit page_text.
	var FEA_TAB_MODULE = { tab2: 'editor-100ms', tab8: 'editor-emails' };
	function feaActiveModule() {
		if ( feaIsEditor() ) {
			return FEA_TAB_MODULE[ feaActiveTabName() ] || '';
		}
		return cfg.module || '';
	}
	function feaActivePreviewUrl() {
		if ( ! feaIsEditor() ) {
			return '';
		}
		var page = FEA_TAB_PAGE[ feaActiveTabName() ] || '';
		if ( 'registration' === page ) {
			return cfg.regUrl || '';
		}
		if ( 'thankyou' === page ) {
			return cfg.tyUrl || '';
		}
		if ( 'webinar' === page ) {
			return cfg.roomUrl || '';
		}
		return '';
	}
	function feaTurnFacts() {
		// Die vom Fluss geschriebenen Fakten zuerst; Kennung und Seite gewinnen danach.
		var f = {};
		Object.keys( feaFlowFacts || {} ).forEach( function ( k ) { f[ k ] = feaFlowFacts[ k ]; } );
		f.existing_webinar_id = String( cfg.webinarId || '' );
		f.page_url = cfg.pageUrl || '';
		var surf = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || 'registration' );
		if ( surf ) {
			f.surface = surf;
		}
		// DIE TEILE (Tobias 2026-11-09): der Mini schickt die zuletzt bekannte Teile-Liste
		// wieder mit. Ohne diesen Rueckweg waere der Fakt nach EINEM Zug weg, weil die Tuer
		// ihre Fakten nicht selbst aus der Kampagne laedt (fea sendet nur Kennung + Seite).
		// Der Server saeubert und merged sie wie jede andere Fakt-Liste.
		if ( feaLastPieces.length ) {
			f.pieces = feaLastPieces;
		}
		return f;
	}
	function feaEditorFormDirty() {
		if ( ! feaIsEditor() ) {
			return false;
		}
		try {
			var form = document.getElementById( 'editApp' );
			return !! ( form && form.classList.contains( 'dirty' ) );
		} catch ( e ) {
			return false;
		}
	}
	// #screen (Tobias 2026-09-14): "wo steht der Host gerade" — welcher Reiter offen ist, welcher
	// Abschnitt (oder welche CTA) aufgeklappt ist und ob ungespeicherte Aenderungen bestehen. Das
	// sind reine SICHT-Zustaende, nie Inhalt: der Server legt sie als `screen` in das Payload, und
	// der Mini loest damit "der geoeffnete CTA", "dieser Bereich", "hier" eindeutig auf, statt zu
	// raten. Fehlt etwas, bleibt es leer — kein Fehler, kein Rueckschritt.
	function feaTextOf( node ) {
		try {
			return String( node && node.textContent ? node.textContent : '' ).replace( /\s+/g, ' ' ).trim();
		} catch ( e ) {
			return '';
		}
	}
	// Aktiver Reiter: je-Editor `.editNav .editItem.editSelected[tab]` (Rueckfall window.wiActiveTab),
	// Live-Konsole `.dashTopBTN.success[tabID]` (der Server setzt diese Klasse beim Tabwechsel).
	function feaTabInfo() {
		var id = '';
		var label = '';
		try {
			if ( feaIsEditor() ) {
				var item = document.querySelector( '.editNav .editItem.editSelected' );
				if ( item ) {
					id = String( item.getAttribute( 'tab' ) || '' );
					// Label ohne den kleinen Untertitel, sonst liest es sich "Video Live room".
					label = feaTextOf( item );
					var sub = item.querySelector( '.wi-tab-label-sub' );
					var subText = sub ? feaTextOf( sub ) : '';
					if ( subText && label.slice( -subText.length ) === subText ) {
						label = label.slice( 0, label.length - subText.length ).replace( /\s+$/, '' );
					}
				}
				if ( ! id && window.wiActiveTab ) {
					id = String( window.wiActiveTab );
				}
			} else if ( 'console' === cfg.surface ) {
				var btn = document.querySelector( '.dashTopBTN.success[tabID], .dashTopBTN[tabID].success' );
				if ( btn ) {
					id = String( btn.getAttribute( 'tabID' ) || '' );
					label = feaTextOf( btn );
				}
			}
		} catch ( e ) { /* ignore */ }
		return { id: id, label: label };
	}
	// Der AUFGEKLAPPTE CTA-Block (Konsole "Live-CTAs", Editor "zusaetzliche Auto-CTAs"). Beide
	// Flaechen markieren den offenen Block EXPLIZIT: die Konsole setzt `.auto_action_header.active`
	// (webinarignition-frontend.js), der wp-admin-Editor `.auto_action_item_active` auf den Block
	// (webinarignition-admin-dashboard.js). Bewusst kein "Body ist sichtbar"-Rueckfall: im Editor
	// sind die Bodies immer sichtbar, das wuerde den ersten Block faelschlich als offen melden.
	// Die Slot-Nummer kommt aus data-cta-id (Konsole) bzw. der Position in der Liste (Editor).
	//
	// NUR echte CTAs (Pruefer-Befund 2026-09-14): Webinar-Tabs (#webinar_tabs_container) und
	// Tracking-Tags (#tracking_tags_container) benutzen DASSELBE Markup (`.auto_action_header`,
	// Klick setzt `.auto_action_item_active`) und liegen im Editor teils im selben Bereich. Ohne
	// Eingrenzung wird ein aufgeklappter Webinar-Tab als "cta1" gelesen und der Mini schriebe in
	// den falschen Slot.
	function feaIsCtaItem( item ) {
		if ( ! item || ! item.classList ) {
			return false;
		}
		if ( item.classList.contains( 'webinar_tab_item' ) || item.classList.contains( 'tracking_tag_item' ) ) {
			return false;
		}
		try {
			if ( item.closest( '#webinar_tabs_container, #webinar_tabs_template_container, #tracking_tags_container, .tracking_tags_template_container' ) ) {
				return false;
			}
		} catch ( e ) { /* ignore */ }
		return true;
	}
	function feaCtaItemsIn( parent ) {
		var out = [];
		var kids = parent ? parent.children : null;
		for ( var i = 0; kids && i < kids.length; i++ ) {
			if ( feaIsCtaItem( kids[i] ) ) {
				out.push( kids[i] );
			}
		}
		return out;
	}
	function feaOpenCtaInfo() {
		try {
			var items = document.querySelectorAll( '.additional_auto_action_item' );
			for ( var i = 0; i < items.length; i++ ) {
				var item = items[i];
				if ( ! feaIsCtaItem( item ) ) {
					continue; // Webinar-Tab / Tracking-Tag, kein CTA
				}
				if ( ! item.offsetParent ) {
					continue; // versteckt (Vorlage)
				}
				var head = item.querySelector( '.auto_action_header' );
				var isOpen = item.classList.contains( 'auto_action_item_active' )
					|| ( head && head.classList.contains( 'active' ) );
				if ( ! isOpen ) {
					continue;
				}
				var slot = String( item.getAttribute( 'data-cta-id' ) || '' );
				if ( ! slot && item.parentNode ) {
					// Nur echte CTAs zaehlen — ein Tab/Tracking-Tag unter demselben Parent wuerde
					// die 1-basierte Slot-Nummer sonst verschieben.
					var siblings = feaCtaItemsIn( item.parentNode );
					slot = String( Array.prototype.indexOf.call( siblings, item ) + 1 );
				}
				if ( ! slot || '0' === slot ) {
					continue;
				}
				// Label bevorzugt den echten CTA-Namen (tab_text im `.auto_action_desc_holder`),
				// sonst die Kopfzeile — ohne die Knoepfe "copy/delete" im Text.
				var desc  = head ? head.querySelector( '.auto_action_desc_holder' ) : null;
				var descT = desc ? feaTextOf( desc ) : '';
				var label = descT ? ( 'CTA ' + slot + ': ' + descT ) : feaTextOf( head );
				return { el: item, id: 'cta' + slot, label: label || ( 'CTA ' + slot ) };
			}
		} catch ( e ) { /* ignore */ }
		return null;
	}
	// Stecken die Zusatz-CTAs IM offenen Abschnitt? Im wp-admin-Editor liegen sie in
	// "we_edit_auto_actions" (die Webinar-Tabs in "we_edit_webinar_tabs"): ohne diese Aufloesung
	// meldet der Bildschirm immer nur die Sektion, und "aendere den geoeffneten CTA" landet auf
	// der MAIN-CTA statt auf dem offenen Slot. Eine offene Sektion OHNE den aktiven CTA bleibt
	// unangetastet (kein sonstiger Verhaltenswechsel).
	function feaSectionHoldsCta( head, el ) {
		try {
			var sectionId = String( head.getAttribute( 'editsection' ) || head.getAttribute( 'editSection' ) || '' );
			if ( ! sectionId || ! el ) {
				return false;
			}
			var area = document.getElementById( sectionId );
			return !! ( area && area.contains( el ) );
		} catch ( e ) { /* ignore */ }
		return false;
	}
	function feaSectionInfo() {
		var id = '';
		var label = '';
		var head = null;
		try {
			head = document.querySelector( '.editableSectionHeading.editableSectionHeading_open' );
			if ( head && ! head.classList.contains( 'editableSectionHeadingDASH' ) ) {
				id = String( head.getAttribute( 'editsection' ) || head.getAttribute( 'editSection' ) || '' );
				label = feaTextOf( head.querySelector( '.wi-heading' ) || head );
			} else {
				head = null;
			}
		} catch ( e ) { /* ignore */ }
		// Der offene CTA hat Vorrang VOR der Sektion, die ihn enthaelt; ohne offene Sektion
		// (Live-Konsole) traegt der CTA den Zustand weiterhin allein.
		var cta = feaOpenCtaInfo();
		if ( cta && ( ! id || feaSectionHoldsCta( head, cta.el ) ) ) {
			return { id: cta.id, label: cta.label };
		}
		return { id: id, label: label };
	}
	function feaScreenState() {
		var tab = feaTabInfo();
		var section = feaSectionInfo();
		// #record (Tobias 2026-09-15): der Mini muss wissen, welcher Datensatz offen ist
		// (z. B. admin.php?page=webinarignition_settings&tab=webhooks&action=edit&id=10).
		// Werte kommen aus der URL; record_label NUR aus einer vorhandenen Ueberschrift/H1
		// des offenen Formulars — nie raten, sonst leer.
		var urlParams = null;
		try {
			urlParams = new URLSearchParams( window.location.search );
		} catch ( e ) { /* ignore */ }
		var action = urlParams ? ( urlParams.get( 'action' ) || '' ) : '';
		var rawId = urlParams ? ( urlParams.get( 'id' ) || '' ) : '';
		var recordId = parseInt( rawId, 10 );
		if ( ! isFinite( recordId ) || recordId < 0 ) {
			recordId = 0;
		}
		var recordLabel = '';
		if ( action === 'edit' && recordId > 0 ) {
			var head = document.querySelector( '#wpbody-content h1, #wpbody-content .wrap h1, .wrap h1' );
			if ( head && head.textContent ) {
				recordLabel = head.textContent.replace( /^\s+|\s+$/g, '' );
			}
		}
		return {
			tab: tab.id,
			tab_label: tab.label,
			section: section.id,
			section_label: section.label,
			dirty: feaEditorFormDirty(),
			action: action,
			record_id: recordId,
			record_label: recordLabel
		};
	}
	// #backoffice (2026-09-04): Aktionszeile unter einer Agent-Antwort im Backend-Editor.
	// [Vorschau] oeffnet die Seite, die der aktive Tab editiert (im selben Tab — dort laeuft der
	// Mini-Chat mit demselben Verlauf weiter). [Neu laden] NUR nach einer echten Aenderung
	// (Tobias 2026-09-12): ohne Aenderung gibt es nichts Neues zu laden — dann traegt der
	// Studio-Link den zuletzt gesprochenen Stand weiter. Beim Reload wird vorher gesichert,
	// damit ungespeicherte Formular-Aenderungen nie still verloren gehen.
	function feaEditorActions( entry, opts ) {
		if ( ! entry || ! feaIsEditor() ) {
			return;
		}
		opts = opts || {};
		var bar = document.createElement( 'div' );
		bar.className = 'wi-fea-resultbar';
		var add = function ( label, fn, cls ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wi-fea-result ' + ( cls || '' );
			b.textContent = label;
			b.addEventListener( 'click', fn );
			bar.appendChild( b );
		};
		var preview = feaActivePreviewUrl();
		if ( preview ) {
			add( cfg.i18n.resultPreview || 'Preview', function () {
				window.location.href = preview;
			}, 'wi-fea-result--preview' );
		}
		if ( opts.changed ) {
			add( cfg.i18n.resultReload || 'Reload', function () {
				// Reload wuerde ungespeicherte Formular-Aenderungen verlieren — erst sichern, dann
				// laden. Schlaegt das Sichern fehl, bleibt die Seite stehen (kein stiller Verlust).
				try {
					if ( feaEditorFormDirty() && window.webinarignition_saveIt ) {
						window.webinarignition_saveIt( function () {
							try { window.location.reload(); } catch ( e ) { /* ignore */ }
						}, null, function () { /* save failed: stay on page */ } );
						return;
					}
				} catch ( e ) { /* ignore */ }
				try { window.location.reload(); } catch ( e2 ) { /* ignore */ }
			}, 'wi-fea-result--reload' );
		}
		if ( bar.childNodes.length ) {
			entry.appendChild( bar );
		}
	}

	// #Links (Stueck 7, 2026-11-21): der Studio-Weg ist EINE Aktion, kein Dauerangebot, und gilt
	// auf JEDER Flaeche — auch im Support ohne Kampagne (Entscheidung Tobias 2026-11-21).
	// Quelle ist res.studio vom Server ({label,url} mit wi_task-Schluessel). Aeltere
	// Server-Antworten ohne res.studio fallen auf cfg.studioUrl + res.studio_handoff zurueck.
	// Steht dieselbe Adresse schon in der Link-Zeile (res.links), wird sie nicht doppelt
	// gezeichnet.
	function feaStudioAction( entry, res ) {
		if ( ! entry || ! res ) {
			return;
		}
		var href = '';
		var label = '';
		if ( res.studio && res.studio.url ) {
			href = String( res.studio.url );
			label = String( res.studio.label || ( cfg.i18n && cfg.i18n.resultStudio ) || 'Studio' );
		} else if ( cfg.studioUrl && res.studio_handoff ) {
			href = String( cfg.studioUrl );
			label = ( cfg.i18n && cfg.i18n.resultStudio ) || 'Studio';
		}
		if ( ! href ) {
			return;
		}
		var probe = document.createElement( 'a' );
		probe.href = href;
		var existing = entry.querySelectorAll( 'a[href]' );
		for ( var i = 0; i < existing.length; i++ ) {
			if ( existing[ i ].href === probe.href ) {
				return;
			}
		}
		var row = document.createElement( 'div' );
		row.className = 'wi-fea-resultbar wi-fea-resultbar--studio';
		row.appendChild( feaLink( href, label, 'wi-fea-result wi-fea-result--studio-primary' ) );
		var firstBar = entry.querySelector( '.wi-fea-resultbar' );
		if ( firstBar && firstBar.parentNode === entry ) {
			entry.insertBefore( row, firstBar );
		} else {
			entry.appendChild( row );
		}
	}

	// #savedirty (Tobias 2026-09-14): sind im wp-admin-Editor ungespeicherte Aenderungen offen,
	// bietet der Mini sie im Chat an — EIN Klick speichert ueber den VORHANDENEN Weg
	// (window.webinarignition_saveIt, derselbe wie [Neu laden] oben), danach ist der Entwurf
	// sauber und ein Schreib-Auftrag des Minis kann laufen. Nur sichtbar, solange es wirklich
	// etwas zu speichern gibt (dirty) UND der Speicherweg da ist — sonst passiert hier nichts.
	var dirtyChip = null;
	var dirtyChipState = '';
	var dirtyChipSaving = false;
	var dirtyChipSafety = null;
	function feaDirtyChipText( state ) {
		var i18n = cfg.i18n || {};
		if ( 'saving' === state ) {
			return i18n.saveDirtyBusy || 'Saving…';
		}
		if ( 'done' === state ) {
			return i18n.saveDirtyDone || 'Saved';
		}
		if ( 'failed' === state ) {
			return i18n.saveDirtyFailed || 'Could not save';
		}
		return i18n.saveDirty || 'Save changes';
	}
	function feaSetDirtyChipState( state ) {
		dirtyChipState = state || '';
		if ( ! dirtyChip ) {
			return;
		}
		var label = dirtyChip.querySelector( '.wi-fea-savedirty-label' );
		if ( label ) {
			label.textContent = feaDirtyChipText( dirtyChipState );
		}
		dirtyChip.className = 'wi-fea-savedirty' + ( dirtyChipState ? ' wi-fea-savedirty--' + dirtyChipState : '' );
	}
	function feaEnsureDirtyChip() {
		if ( dirtyChip || ! feaIsEditor() ) {
			return dirtyChip;
		}
		var composer = panel ? panel.querySelector( '.wi-fea-composer' ) : null;
		if ( ! composer ) {
			return null;
		}
		dirtyChip = document.createElement( 'button' );
		dirtyChip.type = 'button';
		dirtyChip.id = 'wi-fea-savedirty';
		dirtyChip.className = 'wi-fea-savedirty';
		dirtyChip.hidden = true;
		dirtyChip.title = ( cfg.i18n && cfg.i18n.saveDirtyTitle ) || 'You have unsaved changes on this page. Save them now?';
		var icon = document.createElement( 'span' );
		icon.className = 'wi-fea-savedirty-icon';
		icon.setAttribute( 'aria-hidden', 'true' );
		icon.textContent = '\uD83D\uDCBE';
		var label = document.createElement( 'span' );
		label.className = 'wi-fea-savedirty-label';
		label.textContent = feaDirtyChipText( '' );
		dirtyChip.appendChild( icon );
		dirtyChip.appendChild( label );
		dirtyChip.addEventListener( 'click', feaSaveDirtyNow );
		composer.insertBefore( dirtyChip, composer.firstChild );
		return dirtyChip;
	}
	function feaSaveDirtyNow() {
		if ( dirtyChipSaving || typeof window.webinarignition_saveIt !== 'function' ) {
			return;
		}
		dirtyChipSaving = true;
		feaSetDirtyChipState( 'saving' );
		// Der Speicherweg ruft `cbf` NUR bei Erfolg; scheitert er, bleibt die Seite stehen und
		// `onRejected` laeuft. Beides endet hier in EINEM Zustand, damit der Knopf nie haengt.
		var settle = function ( state ) {
			dirtyChipSaving = false;
			if ( dirtyChipSafety ) {
				window.clearTimeout( dirtyChipSafety );
				dirtyChipSafety = null;
			}
			feaSetDirtyChipState( state );
			window.setTimeout( function () {
				if ( ! dirtyChipSaving ) {
					feaSyncDirtyChip();
				}
			}, 1200 );
		};
		dirtyChipSafety = window.setTimeout( function () {
			if ( dirtyChipSaving ) {
				settle( feaEditorFormDirty() ? 'failed' : 'done' );
			}
		}, 20000 );
		try {
			window.webinarignition_saveIt( function () {
				settle( 'done' );
			}, null, function () {
				settle( 'failed' );
			} );
		} catch ( e ) {
			settle( 'failed' );
		}
	}
	function feaSyncDirtyChip() {
		if ( ! feaIsEditor() ) {
			return;
		}
		if ( ! dirtyChip ) {
			feaEnsureDirtyChip();
		}
		if ( ! dirtyChip || ! panel || panel.hidden ) {
			return;
		}
		feaSyncDirtyChipVisibility();
	}
	function feaSyncDirtyChipVisibility() {
		if ( ! dirtyChip ) {
			return;
		}
		var canSave = ( typeof window.webinarignition_saveIt === 'function' );
		var show = ( ! dirtyChipSaving ) && canSave && feaEditorFormDirty();
		dirtyChip.hidden = ! show;
	}
	if ( feaIsEditor() ) {
		// Der Editor markiert "dirty" ohne Event, das die FEA saehe (save/cleanDirty laeuft in
		// webinarignition-admin.js). Ein leichter Poll haelt den Knopf ehrlich — wie der
		// vorhandene Tab-Poll fuer die Kopfzeile.
		setInterval( feaSyncDirtyChip, 700 );
	}

	function send( textOverride, opts ) {
		if ( sending ) {
			return;
		}
		var hidden = !! ( opts && opts.hidden );
		if ( ! hidden ) {
			feaTaskLoopCount = 0;
		}
		// Läuft gerade ein Live-Diktat (Web Speech), wird es zuerst beendet — nur Zustand, der Text
		// steht ja schon live im Feld. Der Abschluss-Pfad schreibt nie ins Feld, also kann kein
		// asynchroner Nachzügler das nach dem Leeren geleerte Feld wieder befüllen.
		if ( micRec.active && micRec.mode === 'webspeech' ) {
			feaFinalizeWebSpeechStop();
		}
		var message = ( typeof textOverride === 'string' && textOverride !== '' ) ? textOverride : inputEl.value;
		message = ( message || '' ).replace( /^\s+|\s+$/g, '' );
		if ( message === '' ) {
			inputEl.focus();
			return;
		}
		// Manueller Schnitt Anweisung-fuer-Anweisung (Tobias 2026-09-06): Ist eine Anweisung
		// abgeschlossen, tippt der Host "reset"/"was als Nächstes"/"noch was anderes" bzw. klickt
		// den Footer-Knopf "Reset" — genau wie dieser wird dabei Chat + Server-Session geleert und
		// der Mini startet mit leerem Kontext, damit die NAECHSTE Anweisung frisch beginnt. Die
		// Phrase ist kein Webinar-Inhalt und landet nie als Nachricht am Modell. Nur als eigenstaendige
		// Eingabe; mit markiertem Zitat ist es kein Schnitt.
		if ( ! hidden && ! pendingQuote && ! pendingImage && /^(?:reset|was\s+(?:machen\s+wir\s+)?als\s+nächstes|was\s+kommt\s+als\s+nächstes|noch\s+(?:was|etwas)\s+anderes|jetzt\s+was\s+anderes|nächste\s+anweisung|neue\s+anweisung|what\x27?s?\s+next|what\s+is\s+next|what\s+should\s+we\s+do\s+next|something\s+else|next\s+instruction|new\s+instruction)\b[.!?]?$/iu.test( message ) ) {
			if ( typeof textOverride !== 'string' ) {
				inputEl.value = '';
			}
			feaResetThread();
			return;
		}
		// W4: carry the quoted selection into the turn, as a blockquote prefix the brain can
		// anchor on ("change exactly THIS text …"). Der Host sieht im Chat NUR den markierten
		// Text; der umgebende HTML-Block (Anfang/Ende des Inhalts) reist verdeckt als
		// `quote_ctx` mit, damit der Server die Stelle im Seiteninhalt findet.
		// #zitat (Tobias 2026-11-08): Markieren ist auch ohne Zitat erlaubt. Wer eine Frage zu
		// einer Stelle stellt, sieht keine Zitatzeile mehr: der markierte Block reist dann nur
		// noch verdeckt als `quote_ctx` mit (dieselbe Server-Info, kein sichtbarer Text). Ein
		// Zitat in der Sprechblase entsteht ausschliesslich ueber den Zitat-Knopf (setQuote).
		var selectionCtx = null;
		if ( ! hidden && ! pendingQuote && lastQuoteInfo && ( Date.now() - lastQuoteInfo.ts ) < 60000 ) {
			selectionCtx = lastQuoteInfo.ctx || ( lastQuoteInfo.text ? { text: lastQuoteInfo.text } : null );
		}
		var quoteCtx = pendingQuote
			? ( pendingQuote.ctx || ( pendingQuote.text ? { text: pendingQuote.text } : null ) )
			: selectionCtx;
		// #BildPrompt (Tobias 2026-09-26): dasselbe fuer ein angeklicktes Bild — der verdeckte
		// image_ctx reist mit dem Turn; sichtbarer Chat-Text bleibt rein (kein HTML).
		var imageCtx = ( ! hidden && pendingImage && pendingImage.ctx ) ? pendingImage.ctx : null;
		if ( ! hidden && pendingQuote ) {
			message = '> "' + pendingQuote.text + '"\n\n' + message;
		}
		// WP-3: if the host answers an open privacy question (typed or tapped), the banner goes
		// away immediately — the answer consumes the hold on the server.
		if ( feaPrivacyBanner && feaPrivacyAnswerMatches( message ) ) {
			feaClearPrivacyBanner();
		}
		// OPTIN-35 (A5, Tobias 2026-11-14): drei freie Antworten sind aufgebraucht und die Seite
		// ist nicht verbunden. Die Frage geht NICHT an den Relay, dort faellt sie. Sie wird
		// gemerkt, die Zeile ueber der Karte sagt, was fehlt. Der Relay bleibt der Notausgang.
		if ( ! hidden && feaFreeTurnsExhausted() ) {
			feaHoldFreeTurn( message );
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		showThinking( hidden ? ( ( cfg.i18n.taskWorking || 'Working on:' ) + ' ' + ( ( opts && opts.label ) || '' ) ) : undefined );
		// echoDone: die Blase steht schon (gehaltene Frage), sie darf nicht ein zweites Mal in
		// Verlauf und Historie landen.
		if ( ! hidden && ! ( opts && opts.echoDone ) ) {
			thread.push( { role: 'user', content: message } );
			appendMsg( 'user', message );
		}
		if ( ! hidden && typeof textOverride !== 'string' ) {
			inputEl.value = '';
			// E3: die Anhang-Chips verschwinden mit dem Feld, das ihren Block trug.
			if ( feaPendingFiles.length ) { feaPendingFiles = []; feaRenderAttachments(); }
		}
		if ( ! hidden ) {
			clearQuote();
			// #VideoWahl (Tobias 2026-09-26): eine neue Nachricht raeumt die Auswahl-Chips weg.
			hideVideoChoiceChips();
			// #Ask (2026-09-27): eine neue Nachricht raeumt auch eine offene gebuendelte
			// Rueckfrage weg — sie ist mit dieser Nachricht beantwortet (wie im Studio).
			feaClearAsk();
		}

		var feaUiPage = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		// Ein Klick auf einen Fluss-Chip ist der Eintritt in den Fluss (06.12.2026): ab hier
		// meldet die Tuer ihren Schritt in jedem Zug, bis der Fluss `fertig` meldet.
		if ( opts && opts.flowChoice ) { feaFlowAktiv = true; }
		var chatBody = {
			message: message,
			facts: feaTurnFacts(),
			// DER FLUSS-RUECKWEG (Tobias 2026-10-06): ein Chip-Klick meldet den offenen
			// Schritt und den gedrueckten Chip. Getippter Text bleibt unveraendert (der
			// Relay liest ihn ohnehin selbst).
			// DER SCHRITT IN JEDEM ZUG (Mini-Tuer, 06.12.2026): solange der Fluss laeuft
			// (Schritt bekannt und nicht `fertig`), meldet die Tuer ihren Schritt auch beim
			// getippten Text. Der Server nimmt das als Zeichen, dass dieser Zug zum Fluss
			// gehoert, und antwortet aus dem Register statt aus dem Seiten-Editor. Bei
			// `fertig` schweigt sie, dann editiert der Mini wie bisher.
			...( feaFlowAktiv && feaFlowStep && feaFlowStep !== 'fertig' ? { flow_step: feaFlowStep } : {} ),
			...( opts && opts.flowChoice && feaFlowStep ? { flow_choice: String( opts.flowChoice ) } : {} ),
			// DIE STRECKE + SITZUNG (Tobias 2026-10-08): wie flow_step/flow_choice, aber auf
			// JEDEM Zug — die Strecke aus der letzten Antwort, die Sitzung stabil je Browser.
			// Leere Werte ignoriert der Server (additiv).
			flow_strecke: feaFlowStrecke || '',
			flow_session: feaFlowSessionId(),
			// #Verlauf (Tobias 2026-09-26, Weg C): der Client schickt den GANZEN verfuegbaren
			// Verlauf (thread haelt bis zu 40 Zuege). Der Server waehlt daraus die zum Thema
			// passenden Turns aus (wi_agent_chat_select_context); geschnitten wird nichts mehr,
			// nur bei Budget-Ueberschreitung werden aeltere Themen-fremde Turns zusammengefasst.
			recent: lastRecent( 40 ),
			target_id: ( cfg.webinarId || 0 ),
			// WP-1 (2026-09-05): Oberflaechen-Kennung. 'fea' => Server komponiert den schlanken
			// Seiten-Editor-Prompt (kein DASHBOARD-Block, reduzierter Tool-Katalog).
			surface: 'fea',
			// Stufe 2 (2026-09-06): Modul der offenen Seite. Auf Einstellungs-/Konsole-Seiten kommt
			// es aus cfg (server-resolved); im je-Editor haengt es am AKTIVEN Tab (FEA_TAB_MODULE).
			// Der Server verwirft unbekannte Slugs (Whitelist gegen die Modul-Map des Packs).
			module: feaActiveModule() || ''
		};
		// #Verlauf (Tobias 2026-09-26, Weg C): Auswahl UND Zusammenfassung aelterer Turns
		// macht jetzt der Server aus dem ganzen Verlauf (wi_agent_chat_select_context). Der
		// Client schickt darum kein session_summary mehr. Die frueheren H1/H2/H3-Helfer oben
		// (feaIsFollowUpMessage/feaSessionSummaryText) bleiben als Referenz stehen, sind aber
		// nicht mehr im Sendeweg.
		// W4-Kontext (2026-09-08): der HTML-Block, der den zitierten Text traegt, als verdeckte
		// Zusatz-Info fuer den Server. Er steht NIE im sichtbaren Chat (message bleibt reiner
		// Text + Blockquote) und NIE im Verlauf (thread/history tragen nur message).
		if ( quoteCtx ) {
			chatBody.quote_ctx = quoteCtx;
		}
		// #BildPrompt (Tobias 2026-09-26): dasselbe fuer ein angeklicktes Bild. Er steht NIE im
		// sichtbaren Chat und NIE im Verlauf; der Server bereinigt ihn (src/alt/class) und loest
		// den core/image-Blockpfad auf.
		if ( imageCtx ) {
			chatBody.image_ctx = imageCtx;
		}
		// WP-Fix (2026-09-05): welche der drei Kampagnen-Seiten editiert wird. Auf Teilnehmer-
		// Seiten ist es cfg.surface (registration|thankyou|webinar); im Backend-Editor die Seite
		// des aktiven Tabs. Nicht ableitbar (Editor ohne aktiven Tab) => weglassen, der Server
		// faellt auf 'registration' zurueck.
		if ( feaUiPage === 'registration' || feaUiPage === 'thankyou' || feaUiPage === 'webinar' ) {
			chatBody.page = feaUiPage;
		}
		// #screen (Tobias 2026-09-14): der Sicht-Zustand des Hosts (offener Reiter, offener
		// Abschnitt bzw. offene CTA, ungespeicherte Aenderungen) reist als eigene Felder mit — der
		// Server bereinigt sie und legt sie NUR fuer den Frontend-Turn als `screen` ins Payload.
		// Defensiv: nicht vorhandene Werte bleiben leer, der Turn laeuft dann exakt wie bisher.
		var feaScreen = feaScreenState();
		if ( feaScreen.tab ) {
			chatBody.ui_tab = feaScreen.tab;
		}
		if ( feaScreen.tab_label ) {
			chatBody.ui_tab_label = feaScreen.tab_label;
		}
		if ( feaScreen.section ) {
			chatBody.ui_section = feaScreen.section;
		}
		if ( feaScreen.section_label ) {
			chatBody.ui_section_label = feaScreen.section_label;
		}
		if ( feaScreen.dirty ) {
			chatBody.ui_dirty = true;
		}
		// #record (Tobias 2026-09-15): welcher Datensatz offen ist — action (z. B. edit),
		// record_id (int, 0 = keiner) und record_label (Ueberschrift/H1, nur wenn vorhanden).
		// Nur mitsenden, was nicht leer ist, damit aeltere Server nichts kaputt bekommen;
		// der Server liest exakt diese drei Feldnamen.
		if ( feaScreen.action ) {
			chatBody.ui_action = feaScreen.action;
		}
		if ( feaScreen.record_id ) {
			chatBody.ui_record_id = feaScreen.record_id;
		}
		if ( feaScreen.record_label ) {
			chatBody.ui_record_label = feaScreen.record_label;
		}
		// E3 (Tobias 2026-11-09): angehaengte Bilder reisen als base64 mit dem Turn. Der Server
		// bereinigt sie (wi_agent_chat_sanitize_images: nur png/jpeg/webp/gif, 5 MB, hoechstens
		// 5) fuer JEDE Flaeche, nicht nur fuer das Studio. Danach raeumen: die Bilder sind im
		// body, ein zweiter Klick soll sie nicht doppelt schicken.
		if ( ! hidden && feaPendingImages.length ) {
			chatBody.images = feaPendingImages.map( function ( im ) {
				return { media_type: im.media_type, data: im.data };
			} );
			feaPendingImages = [];
			feaRenderAttachments();
		}
		chatPost( chatBody ).then( function ( res ) {
			// #build-ohne-say (Tobias 2026-09-12): meldet der Turn einen Build (create/improve), ist
			// der Build der eigentliche Inhalt. Fehlt dann "say", darf daraus NICHT die Fehlerzeile
			// "Etwas ist schiefgelaufen" werden — applyBuild zeigt gleich selbst das Ergebnis. Der
			// Fehler-Fallback bleibt fuer jeden anderen Turn unveraendert.
			var feaBuildAction = ( res && res.build && res.build.action ) ? res.build.action : '';
			var say = res && typeof res.say === 'string' ? res.say : '';
			if ( ! say && ! feaBuildAction ) {
				say = cfg.i18n.error;
			}
			// #ruhe (Tobias 2026-11-08): Werkzeugdaten bleiben beim Modell, nicht in der Blase.
			// `say` traegt den gelesenen Rohdump weiter (der naechste Zug braucht die Felder),
			// sichtbar wird er abgeschnitten und liegt hinter "Details".
			var feaSayDetails = ( res && typeof res.details === 'string' ) ? res.details : '';
			var feaSayVisible = say;
			if ( '' !== feaSayDetails && feaSayVisible.indexOf( feaSayDetails ) !== -1 ) {
				feaSayVisible = feaSayVisible.replace( feaSayDetails, '' ).replace( /\s+$/, '' );
			}
			hideThinking();
			// OPTIN-35: der Stand des Zaehlers reist mit jeder Antwort mit und entscheidet, ob
			// die NAECHSTE Frage gehalten wird. Er kann sich auch bei offener Karte aendern,
			// etwa wenn das 24-Stunden-Fenster ablaeuft; der Kopf wird darum nachgezogen.
			if ( res && res.free_turns ) {
				feaFreeTurns = res.free_turns;
				feaSyncConnectHead();
			}
			var sayEl = null;
			if ( say ) {
				thread.push( { role: 'agent', content: say } );
				sayEl = appendMsg( 'agent', feaSayVisible );
				if ( '' !== feaSayDetails ) {
					feaAppendDetails( sayEl, feaSayDetails, res && typeof res.details_label === 'string' ? res.details_label : '' );
				}
				// Der Hinweis des Relays (update/connect/license) gehoert unter genau diese Blase.
				if ( res && res.relay_notice ) {
					feaAppendVersionChips( sayEl, res.relay_notice );
					// Sperre (Tobias 2026-11-09): kommt der Hinweis mit der Antwort, gilt er ab
					// jetzt auch fuer das Eingabefeld, nicht nur fuer den Banner oben.
					feaApplyVersionBlock( res.relay_notice );
				}
			}
			// Phase 3 (2026-08-31): der Mini-Agent redet nicht nur, er setzt um. Meldet der Agent
			// einen Build (create/improve), wird der Plan angewendet und die Seite neu geladen —
			// der Host steht ja schon auf der Seite und sieht das Ergebnis direkt.
			if ( feaBuildAction ) {
				applyBuild( message );
				return;
			}
			// WP-3 (Prüfer-Befund MEDIUM-3): the banner follows the SERVER truth — every chat
			// response carries `privacy_pending`. A fresh hold (note=privacy_hold) renders it with
			// the new question's chips and returns (no plain option row); an unrelated turn while a
			// hold is open keeps the existing banner and renders the model's own options below it;
			// privacy_pending:false — e.g. the free answer "nimm sie raus" consumed the hold on the
			// server — hides it. The 30-min TTL is enforced server-side (wi_agent_privacy_pending),
			// so no local timer is needed here.
			if ( res && typeof res.privacy_pending === 'boolean' ) {
				if ( res.privacy_pending && res.note === 'privacy_hold' ) {
					feaRenderPrivacyBanner( res.options, res.privacy_link );
					sending = false;
					sendBtn.disabled = false;
					saveHistory();
					return;
				}
				if ( ! res.privacy_pending ) {
					feaClearPrivacyBanner();
				}
			} else if ( res && res.note === 'privacy_hold' ) {
				// Defensive fallback for a hold whose boolean is missing (older server): still
				// render the question once — never silently lose a held finding.
				feaRenderPrivacyBanner( res.options, res.privacy_link );
				sending = false;
				sendBtn.disabled = false;
				saveHistory();
				return;
			}
			// Tobias 2026-09-12 (Mail-only Entwurf): auf dem E-Mails-Tab liefert der Mini-Agent
			// neue Mail-Texte als strukturierten Entwurf (note=mail_draft, res.mail_draft.mails).
			// NICHTS ist in dem Moment gespeichert. Die Entwurfs-Bubbles zeigen je Mail Slot,
			// Betreff, Ueberschrift und Body; EIN [Uebernehmen]-Klick schreibt ausschliesslich die
			// Mail-Felder ueber /mail-draft-apply (Server: nur Mail-Felder + DB-Ruecklese). Die
			// Landing-Copy wird nie angefasst.
			if ( res && String( res.note || '' ).indexOf( 'mail_draft' ) === 0 && res.mail_draft
				&& res.mail_draft.mails && res.mail_draft.mails.length ) {
				feaRenderMailDraft( sayEl, res.mail_draft );
				sending = false;
				sendBtn.disabled = false;
				feaRenderReplyActions( res );
				saveHistory();
				return;
			}
			// #MailAnsicht (Tobias 2026-09-30): note=mail_read — der Server hat die gespeicherten
			// Mails nur GELESEN (kein Write), weil der Host sie sehen wollte. Dieselben Karten wie
			// der Entwurf, aber OHNE [Uebernehmen]/Undo: es gibt nichts zu speichern.
			// Praefix-Vergleich wie bei text_draft/mail_draft: der Server darf an die note einen
			// Vermerk anhaengen (z. B. "mail_read hc_migration_offer") — der Zweig muss trotzdem treffen.
			if ( res && String( res.note || '' ).indexOf( 'mail_read' ) === 0 && res.mail_read
				&& res.mail_read.mails && res.mail_read.mails.length ) {
				feaRenderMailRead( sayEl, res.mail_read );
				sending = false;
				sendBtn.disabled = false;
				feaRenderReplyActions( res );
				saveHistory();
				return;
			}
			// THEMA-mini-ki-text-erzeugung-ux (Option A, 2026-09-05): der Mini-Agent hat einen
			// strukturierten Textentwurf geliefert (note=text_draft, res.text_draft) — noch ist
			// NICHTS gespeichert. Ergebnis-Bubble mit dem generierten Text + "Übernehmen"-Klick
			// statt einer falschen "gespeichert"-Behauptung; der Klick laeuft ueber
			// /text-draft-apply (deterministisch, Anchor-Verifikation). Keine Editor-Aktionszeile
			// und kein Hard-Reload in diesem Schritt — die kommen erst nach dem Apply.
			// Prüfer-NIEDRIG-6 (2026-09-05): Praefix-Statt strikt-Vergleich — der Server kann an
			// die note noch einen Vermerk anhaengen (z. B. "text_draft invented_link_repaired",
			// wi_agent_chat_enforce_target repariert erfundene Links im say), und dann duerfte die
			// UI den Draft nicht verschlucken. klein_edit bleibt strikt (der Kleinedit-Pfad laeuft
			// ohne enforce_target, note wird nie erweitert).
			// #Anfang (Tobias 2026-09-14): insert_top has NO anchor (new block at position 0), so
			// the anchor is only required for the anchored kinds insert_after/replace_text.
			// #sichtbar (Tobias 2026-10-17, Kunden-Stimme K2): hat der SERVER den Entwurf in diesem
			// Turn selbst angewendet (Backend-Lauf aus dem Mini), gibt es nichts mehr zu klicken —
			// der "Übernehmen"-Knopf der Draft-Bubble wäre ein zweiter Write derselben Zeile.
			// Dann steht die Bestaetigung (mit dem neuen Text) schon als say da, und die Bubble
			// zeigt den gespeicherten Stand ohne Knopf.
			if ( res && res.applied_text_draft && res.text_draft
				&& res.text_draft.kind && res.text_draft.text ) {
				feaRenderTextDraft( sayEl, res.text_draft, true );
				sending = false;
				sendBtn.disabled = false;
				feaRenderReplyActions( res );
				feaStudioAction( sayEl, res );
				saveHistory();
				return;
			}
			if ( res && String( res.note || '' ).indexOf( 'text_draft' ) === 0 && res.text_draft
				&& res.text_draft.kind && res.text_draft.text
				&& ( res.text_draft.anchor || res.text_draft.kind === 'insert_top' ) ) {
				feaRenderTextDraft( sayEl, res.text_draft );
				sending = false;
				sendBtn.disabled = false;
				feaRenderReplyActions( res );
				feaStudioAction( sayEl, res );
				saveHistory();
				return;
			}
			// #backoffice: reine Antwort im Backend-Editor -> [Vorschau] der aktiven Seite (und
			// [Neu laden] NUR bei einem echten Write in diesem Turn, siehe res.changed — der
			// Server setzt es jetzt auch fuer die synchronen Schreibpfade). Bei einem Apply
			// uebernimmt applyBuild.
			// WP-Fix (2026-09-05): ein deterministischer Kleinedit (note=klein_edit) meldet
			// changed:true — dann [Neu laden] anbieten, damit der Host die gespeicherte Seite sieht.
			feaEditorActions( sayEl, { changed: !!( res && res.changed ) } );
			// #status-undo (Tobias 2026-09-15): hat der Server einen Status-Schalter gemeldet
			// (res.status_switched), haengt die Antwort-Bubble den "Rueckgaengig"-Knopf an —
			// in die vorhandene Aktionszeile, sonst eine eigene kleine Zeile. Er schaltet den
			// Gegenwert deterministisch ueber send( text ) zurueck und deaktiviert sich danach.
			if ( sayEl && res && res.status_switched && feaStatusUndoText( res.status_switched ) !== '' ) {
				var undoBar = sayEl.querySelector( '.wi-fea-resultbar' );
				if ( undoBar ) {
					undoBar.appendChild( feaStatusUndoButton( res.status_switched ) );
				} else {
					var undoRow = document.createElement( 'div' );
					undoRow.className = 'wi-fea-resultbar';
					undoRow.appendChild( feaStatusUndoButton( res.status_switched ) );
					sayEl.appendChild( undoRow );
				}
			}
			// #BildPrompt (Tobias 2026-09-26): der Server kann deterministische Links mitgeben
			// (res.links = [{label,url}]), z. B. "Open in dashboard" nach einem Bild-im-Prompt-Turn.
			// Sie erscheinen als Resultbar-Zeile unter der Agent-Bubble — auch dann, wenn es keine
			// Editor-Aktionszeile gibt (Teilnehmer-Seiten). Nie HTML aus dem Modell, nur label/url.
			if ( sayEl && res && Object.prototype.toString.call( res.links ) === '[object Array]' && res.links.length ) {
				var linkBar = sayEl.querySelector( '.wi-fea-resultbar' );
				if ( ! linkBar ) {
					linkBar = document.createElement( 'div' );
					linkBar.className = 'wi-fea-resultbar';
					sayEl.appendChild( linkBar );
				}
				for ( var li = 0; li < res.links.length; li++ ) {
					var linkItem = res.links[ li ];
					if ( ! linkItem || ! linkItem.url || ! linkItem.label ) {
						continue;
					}
					linkBar.appendChild( feaLink( linkItem.url, linkItem.label, 'wi-fea-result wi-fea-result--link' ) );
				}
			}
			// #Links (Stueck 7, 2026-11-21): der Studio-Knopf kommt NACH der Link-Zeile, damit
			// die Dublettenpruefung sie schon sieht; er setzt sich davor, solange er die eine
			// primaere Aktion ist.
			feaStudioAction( sayEl, res );
			// #hardreload (Prüfer-Auflage 2026-09-05): der deterministische Kleinedit schreibt die
			// DB, aber auf Teilnehmer-Seiten (Reg/TY/Raum, nicht der Backend-Editor) zeigt die Seite
			// hinter dem Chat noch den ALTEN Text — feaEditorActions kehrt bei !feaIsEditor() um.
			// changed:true + kein Editor => den vorhandenen Hard-Reload-Knopf (derselbe Pfad wie
			// applyBuild auf Teilnehmer-Seiten, feaHardReloadButton) an die Agent-Bubble haengen.
			if ( ! feaIsEditor() && res && ( res.changed || res.note === 'klein_edit' ) ) {
				// C (2026-09-06): geänderten Text vormerken, damit nach dem Reload die Stelle auf
				// der Seite geringt und in den Viewport geholt werden kann.
				feaRememberChange( res && res.changed_text );
				sayEl.appendChild( feaHardReloadButton() );
			}
			// #busy: reset the turn state BEFORE rendering the fresh options so the new buttons
			// are active again — otherwise renderOptions would mark them disabled.
			sending = false;
			sendBtn.disabled = false;
			// Sperre (Tobias 2026-11-09): der Reset oben gibt den Senden-Knopf frei. Steht der
			// Verbinden-Hinweis, bleibt er zu, sonst waere die Sperre nach einer Antwort weg.
			feaApplyVersionBlock( feaVersionBlockNotice );
			// #Ask (2026-09-27): gebuendelte Frage (res.ask) hat Vorrang, sonst flache options
			// + next_step wie bisher (feaRenderReplyActions).
			feaRenderReplyActions( res );
			saveHistory();
			// Task-Loop (Tobias 2026-09-15): der Server meldet mit res.task_continue, dass die
			// laufende Aufgabe noch Schritte hat. Sie wird in einem verdeckten Turn fortgesetzt
			// (kein Host-Bubble, nichts im Verlauf) und die Flamme bleibt mit dem Aufgaben-Label
			// sichtbar, damit der Host immer sieht, dass etwas passiert. Stopp bei echter Frage
			// (ask-Gruppen/ask_field), Build und offenem Datenschutz-Hold; options allein stoppt
			// NICHT (der Server haengt dort bewusst Aufgaben-Chips an). Harte Grenze: Cap 6.
			var feaTaskHasQuestion = !! ( res && res.ask && res.ask.groups && res.ask.groups.length )
				|| !! ( res && res.ask_field )
				|| !! ( res && res.build && res.build.action );
			if ( res && res.task_continue && ! feaTaskHasQuestion && res.privacy_pending !== true ) {
				feaTaskLoopCount = ( feaTaskLoopCount || 0 ) + 1;
				if ( feaTaskLoopCount > FEA_TASK_LOOP_CAP ) {
					feaTaskLoopCount = 0;
				} else {
					var feaTaskLabel = ( res.task_label || '' );
					showThinking( ( cfg.i18n.taskWorking || 'Working on:' ) + ' ' + feaTaskLabel );
					setTimeout( function () {
						send( '[[wi-task-continue]]', { hidden: true, label: feaTaskLabel } );
					}, 0 );
				}
			}
		} ).catch( function ( err ) {
			var msg = err && err.message ? err.message : cfg.i18n.error;
			hideThinking();
			appendMsg( 'agent', msg, 'wi-fea-msg--error' );
			sending = false;
			sendBtn.disabled = false;
		} );
	}

	// Phase 3 (2026-08-31): wendet eine gemeldete Änderung wirklich an — derselbe Pfad wie der
	// Studio-Agent (wi_preview_plan → wi_apply_plan über /invoke), danach Reload, damit der Host
	// das Ergebnis direkt sieht, statt einen Link zu bekommen. Der Server stellt dem Intent den
	// Kampagnen-Bezug voran (apply_agent_session_context: "Improve webinar <id>: …").
	// #verifikation (Tobias 2026-09-03): "Applied" erscheint nur, wenn das Ergebnis eine echte
	// Änderung belegt. Dazu gehört (a) der Plan-Intent trägt die ECHTE Host-Nachricht (inkl.
	// Quote-Präfix), nicht eine aus den IST-Fakten gebaute Wiederholung — gemessen auf Staging
	// (build_apply applied=1, changed:[]): feaIntentFromFacts() wiederholte Titel/Video/Erinnerungen
	// des aktuellen Stands als Intent, der Planner hatte nichts zu ändern, wi_improve_webinar lief
	// als stiller No-Op. Die Kampagnen-Fakten liefert der Server dem Planner ohnehin als eigenen
	// Snapshot (plan_from_structures → fill_structures_via_llm), also nicht in den Intent mischen.
	// Und (b) die Prüfung hier verifiziert die Schritt-Änderungen zusätzlich zum Kernel-ok.
	var feaControlTools = { wi_master_switch: 1, wi_room_switch: 1, wi_delete_webhook: 1 };
	function feaApplyChangedSomething( applyRes ) {
		var steps = ( applyRes && applyRes.data && applyRes.data.results && applyRes.data.results.length ) ? applyRes.data.results : null;
		if ( ! steps ) {
			return true; // no step list (create/quick paths): trust the kernel's ok
		}
		var sawNoChange = false;
		for ( var i = 0; i < steps.length; i++ ) {
			var step = steps[ i ];
			if ( ! step ) { continue; }
			var out = ( step.result && step.result.data ) ? step.result.data : ( step.data ? step.data : {} );
			if ( ! out ) { continue; }
			var lists = [ out.improved, out.configured, out.updated, out.changed ];
			var sawList = false;
			for ( var j = 0; j < lists.length; j++ ) {
				if ( Array.isArray( lists[ j ] ) ) {
					sawList = true;
					if ( lists[ j ].length ) { return true; }
				}
			}
			if ( sawList ) { sawNoChange = true; continue; }      // empty list = nothing moved
			if ( out.unchanged ) { sawNoChange = true; continue; } // explicit unchanged flag
			// No list keys at all: a neutral step (read tool / unknown shape) — neither side.
		}
		return ! sawNoChange;
	}
	// #hardreload (Tobias 2026-09-03): the host controls the reload. A plain location.reload() can
	// be answered from the browser's back-forward cache or a Breeze/nginx page cache with the OLD
	// HTML, so the change he just made stays invisible. This navigates to the same URL with a fresh
	// ?wi_refresh=<ts> cache-buster — a new URL that no cache can satisfy from the old copy.
	function feaHardReload() {
		try {
			var url = new URL( window.location.href );
			url.searchParams.set( 'wi_refresh', String( Date.now() ) );
			window.location.href = url.toString();
		} catch ( e ) {
			try { window.location.reload(); } catch ( e2 ) { /* ignore */ }
		}
	}
	// #hardreload (Prüfer-Auflage 2026-09-05): der vorhandene Hard-Reload-Knopf, den applyBuild auf
	// Teilnehmer-Seiten nutzt, als Wiederverwendungs-Funktion herausgezogen — derselbe Pfad und
	// dieselbe CSS-Klasse (wi-fea-hardreload), damit der Kleinedit-Pfad nichts Neues erfindet.
	function feaHardReloadButton() {
		var hardBtn = document.createElement( 'button' );
		hardBtn.type = 'button';
		hardBtn.className = 'wi-fea-hardreload';
		hardBtn.textContent = cfg.i18n.hardReload || 'Reload to show it';
		hardBtn.addEventListener( 'click', feaHardReload );
		return hardBtn;
	}
	// VERSIONS-GATE (Tobias 2026-10-15): wenn der Relay eine zu alte Plugin-Fassung erkennt,
	// sagt der Agent das in EINER Zeile und bietet die Chips an (vom Server: cfg.versionNotice).
	// Das JS entscheidet NICHTS — Text und Chips kommen fertig aus
	// inc/wi-agent-version-notice.php. Fall A: [Neue Version installieren] + ein sekundaerer
	// [Reload]-Knopf, der denselben ?wi_refresh-Cache-Bust wie #hardreload nutzt. Fall B
	// (Premium ohne aktive Lizenz): [Lizenz aktivieren] + [Lizenz kaufen], beide in neuem Tab.
	// Der Banner gehoert an den ANFANG des leeren Threads (der Host soll ihn zuerst sehen) und
	// wird nie in den Verlauf geschrieben — wie die Support-/HC-Begrueßung.
	// Die Chip-Zeile des Hinweises, EINMAL gebaut: der Banner oben und die Blase einer Antwort
	// (res.relay_notice) nutzen dieselbe Funktion und damit dieselben Klassen.
	function feaVersionChipsRow( notice ) {
		var row = document.createElement( 'div' );
		row.className = 'wi-fea-version-banner__chips';
		for ( var i = 0; i < notice.chips.length; i++ ) {
			var chip = notice.chips[ i ];
			if ( ! chip || ! chip.label ) { continue; }
			var a = document.createElement( 'a' );
			a.className = 'wi-fea-version-chip' + ( chip.primary ? ' wi-fea-version-chip--primary' : '' );
			a.textContent = chip.label;
			if ( chip.url ) {
				a.href = chip.url;
				// Externe/Lizenz-Ziele (Konto, Upgrade, Plugin-Updates) in neuem Tab — der Host
				// verliert seine Seite nicht. rel=noopener gegen Fenster-Zugriff.
				if ( chip.new_tab ) {
					a.target = '_blank';
					a.rel = 'noopener';
				}
			}
			row.appendChild( a );
		}

		// Fall A: zusaetzlich der Reload-Knopf (Cache-Bust) — nur wenn ein Update moeglich ist
		// (kind=version), nicht im Lizenz-Sonderfall: dort hilft Reload nicht weiter.
		if ( notice.kind === 'version' ) {
			var reload = document.createElement( 'button' );
			reload.type = 'button';
			reload.className = 'wi-fea-hardreload wi-fea-version-banner__reload';
			reload.textContent = ( cfg.i18n && cfg.i18n.versionReload ) || 'Reload the page';
			reload.addEventListener( 'click', feaHardReload );
			row.appendChild( reload );
		}
		return row;
	}

	function feaVersionBanner() {
		var notice = cfg && cfg.versionNotice;
		// Sperre VOR den Rueckgaben: sie gilt auch dann, wenn der Banner nicht gezeichnet wird
		// (weil schon ein Verlauf da ist). Der Hinweis steht dann in der Blase der Antwort.
		feaApplyVersionBlock( notice );
		// Der Satz ist der Grund des Banners, die Chips sind Beiwerk (Entscheidung 22.11.2026,
		// Schritt 32). Der neue Fall kind=connect liefert chips=array(): mit der alten
		// Chips-Bedingung zeigte der Mini nie den Satz, nur den abgeschnittenen Platzhalter,
		// waehrend das Studio denselben Hinweis laengst ohne Chips zeichnete.
		if ( ! notice || ! notice.text ) {
			return;
		}
		// §11z 2 (Tobias 2026-11-15): bei pending steht die Karte im Verlauf, mit demselben Satz.
		// Banner plus Karte waren zwei Statuszeilen uebereinander, und §11q erlaubt eine.
		if ( 'pending' === cfg.agentState ) { return; }
		// Der Banner bleibt nur, solange kein Verlauf da ist: steht schon eine Antwort im Thread,
		// traegt deren Blase den Hinweis selbst, und ein zweiter oben waere Doppelung.
		if ( thread.length > 0 ) {
			return;
		}
		// Doppelung in einem offenen Panel verhindern.
		if ( threadEl.querySelector( '.wi-fea-version-banner' ) ) {
			return;
		}
		if ( threadEl.querySelector( '.wi-fea-msg--version-banner' ) ) {
			return;
		}

		var entry = document.createElement( 'div' );
		entry.className = 'wi-fea-msg wi-fea-msg--agent wi-fea-msg--version-banner wi-fea-version-banner';

		var line = document.createElement( 'p' );
		line.className = 'wi-fea-version-banner__text';
		line.textContent = notice.text;
		entry.appendChild( line );

		// Ohne Chips bliebe ein leerer Flex-Kasten stehen. Die Zeile nur anhaengen, wenn sie
		// einen Chip traegt; die Sperre selbst haengt nicht daran.
		if ( notice.chips && notice.chips.length ) {
			entry.appendChild( feaVersionChipsRow( notice ) );
		}

		// Ganz oben einsetzen — vor Verlauf und Begruessungen, damit es das Erste ist.
		if ( threadEl.firstChild ) {
			threadEl.insertBefore( entry, threadEl.firstChild );
		} else {
			threadEl.appendChild( entry );
		}
	}

	// Der Hinweis reist jetzt mit der Antwort (res.relay_notice): er gehoert direkt unter die
	// Blase, an die Stelle, an der der Host ihn braucht. Text und Chips kommen fertig vom
	// Server, das JS entscheidet nichts. Der Banner oben faellt dann weg, damit derselbe Hinweis
	// nicht zweimal in einer Sitzung steht.
	function feaAppendVersionChips( bubble, notice ) {
		if ( ! bubble || ! notice || ! notice.chips || ! notice.chips.length ) {
			return;
		}
		if ( bubble.querySelector( '.wi-fea-version-banner__chips' ) ) {
			return;
		}
		var chips = feaVersionChipsRow( notice );
		// Merker fuer das Entsperren: die Chips gehoeren zur Sperre und gehen mit ihr.
		chips.setAttribute( 'data-wi-gate-chips', '1' );
		bubble.appendChild( chips );
		var banner = threadEl.querySelector( '.wi-fea-version-banner' );
		if ( banner && banner.parentNode ) {
			banner.parentNode.removeChild( banner );
		}
	}
	// #status-undo (Tobias 2026-09-15): hat der Server einen Status-Schalter gemeldet
	// (res.status_switched = { kind:'master'|'room', from, to }), haengt die Antwort-Bubble
	// einen kleinen "Rueckgaengig"-Knopf an. Der Klick schaltet den Gegenwert DETERMINISTISCH
	// ueber den vorhandenen send( text )-Weg zurueck — kein neuer Endpunkt. Ein unbekannter
	// from-Wert erzeugt KEINEN Knopf (nie raten); nach dem Klick ist er deaktiviert, damit er
	// nicht doppelt schaltet.
	function feaStatusUndoText( sw ) {
		if ( ! sw || ! sw.kind || ! sw.from ) {
			return '';
		}
		// WICHTIG (Pruefer-Befund 2026-09-19): Der Undo-Text muss der Parser
		// wi_agent_chat_status_intent() GARANTIERT erkennen — auch in den 23 Sprachen, in denen
		// die uebersetzten Chip-Saetze sonst durchfallen. Deshalb:
		//  - ROOM: sprachneutral "Raum auf <wert>" (der Parser kennt den Wert countdown/live/
		//    replay/closed und das Nomen "Raum" in jeder Sprache; "geschlossen" -> closed).
		//  - MASTER: die Verben "veroeffentlichen"/"zurueck auf Entwurf" (parser-verankert).
		if ( sw.kind === 'master' ) {
			if ( sw.from === 'published' ) {
				return 'Webinar veröffentlichen';
			}
			if ( sw.from === 'draft' ) {
				return 'Webinar zurück auf Entwurf';
			}
			return '';
		}
		if ( sw.kind === 'room' ) {
			if ( sw.from === 'countdown' ) {
				return 'Raum auf countdown';
			}
			if ( sw.from === 'live' ) {
				return 'Raum auf live';
			}
			if ( sw.from === 'replay' ) {
				return 'Raum auf replay';
			}
			if ( sw.from === 'closed' ) {
				return 'Raum schließen';
			}
			return '';
		}
		return '';
	}
	function feaStatusUndoButton( sw ) {
		var undoBtn = document.createElement( 'button' );
		undoBtn.type = 'button';
		undoBtn.className = 'wi-fea-result wi-fea-result--undo';
		undoBtn.textContent = ( cfg.i18n && cfg.i18n.undoStatus ) || 'Undo';
		undoBtn.addEventListener( 'click', function () {
			if ( undoBtn.disabled ) {
				return;
			}
			undoBtn.disabled = true;
			var undoText = feaStatusUndoText( sw );
			if ( undoText ) {
				send( undoText );
			}
		} );
		return undoBtn;
	}
	// #E3b (Tobias 2026-11-07): the apply result carries the kernel's own line ("Changed: date and
	// time. Shown on: …") and, when the host's texts were left untouched, its short notice. The page
	// agent used to print "Done" only, so the host never learned that the thank-you page still
	// carries the old date. Read it from the step results, same shape feaApplyChangedSomething uses.
	function feaFactInfoFromSteps( applyRes ) {
		var info = { line: '', notice: '', kept: false };
		var steps = ( applyRes && applyRes.data && applyRes.data.results ) ? applyRes.data.results : [];
		if ( ! steps || ! steps.length ) {
			return info;
		}
		for ( var i = 0; i < steps.length; i++ ) {
			var step = steps[ i ];
			var out = ( step && step.result && step.result.data ) ? step.result.data : ( step && step.data ? step.data : null );
			if ( ! out ) { continue; }
			if ( ! info.line && out.affected_places_line ) { info.line = String( out.affected_places_line ); }
			if ( ! info.notice && out.copy_notice ) { info.notice = String( out.copy_notice ); }
			if ( out.copy_kept ) { info.kept = true; }
		}
		return info;
	}
	function feaFactChip( label ) {
		var chip = document.createElement( 'button' );
		chip.type = 'button';
		chip.className = 'wi-fea-result wi-fea-result--fact';
		chip.textContent = label;
		chip.addEventListener( 'click', function () {
			if ( chip.disabled ) { return; }
			chip.disabled = true;
			send( label );
		} );
		return chip;
	}
	function applyBuild( message ) {
		var session = { webinar_id: ( cfg.webinarId || 0 ), draft_title: '' };
		// #verifikation: der echte Host-Wunsch (message, inkl. Quote-Präfix) IST der Plan-Intent.
		// Fakten höchstens als Kontext — die liefert der Server dem Planner bereits als Snapshot.
		var intent = message || '';
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		api( '/invoke', 'POST', { tool: 'wi_preview_plan', args: { intent: intent, session: session } } )
			.then( function ( planRes ) {
				if ( ! planRes || ! planRes.ok || ! planRes.data ) {
					throw new Error( ( planRes && planRes.error ) ? planRes.error : cfg.i18n.error );
				}
				// Veröffentlichen/Raum/Löschen sind die ausdrückliche Sache des Hosts, nie ein
				// stiller Nebeneffekt eines Chat-Zugs — statt still zu bestätigen, ins Studio schicken.
				var steps = ( planRes.data && planRes.data.steps ) ? planRes.data.steps : [];
				for ( var i = 0; i < steps.length; i++ ) {
					if ( steps[ i ] && feaControlTools[ steps[ i ].tool ] ) {
						throw new Error( cfg.i18n.controlNeedsConfirm || 'This change needs your confirmation in the studio.' );
					}
				}
				return api( '/invoke', 'POST', { tool: 'wi_apply_plan', args: { plan: planRes.data, confirm: true } } );
			} )
			.then( function ( applyRes ) {
				hideThinking();
				if ( applyRes && applyRes.ok && feaApplyChangedSomething( applyRes ) ) {
					// Die DB-Ruecklese belegt die Aenderung: der laufende Teil ist fertig.
					feaPiecesCloseRunning();
					// #hardreload (Tobias 2026-09-03): "Applied" erscheint nur, wenn die DB-Re-Read
					// die Aenderung belegt (feaApplyChangedSomething). Kein Auto-Reload: der Host
					// bekommt sichtbare Aktionen. Frontend: Hard-Reload-Button (Cache-Bust). Backend-
					// Editor (admin, nie page-gecacht): Aktionszeile mit [Vorschau] + [Neu laden].
					var doneEl = appendMsg( 'agent', cfg.i18n.appliedDone || 'Done — the change is saved. Reload to show it.', 'wi-fea-msg--ok' );
					// #E3b: the one line the kernel built, then the offer as a chip.
					var feaFact = feaFactInfoFromSteps( applyRes );
					if ( feaFact.line ) {
						doneEl.appendChild( document.createTextNode( ' ' + feaFact.line ) );
					}
					if ( feaFact.notice ) {
						doneEl.appendChild( document.createTextNode( ' ' + feaFact.notice ) );
					}
					if ( feaFact.kept || feaFact.notice ) {
						doneEl.appendChild( document.createTextNode( ' ' ) );
						doneEl.appendChild( feaFactChip( cfg.i18n.rewriteTexts || 'Re-write the texts' ) );
					}
					if ( feaIsEditor() ) {
						feaEditorActions( doneEl, { changed: true } );
					} else {
						doneEl.appendChild( feaHardReloadButton() );
					}
					try { saveHistory(); } catch ( e ) { /* ignore */ }
					sending = false;
					sendBtn.disabled = false;
				} else {
					// #verifikation: kein stiller Erfolg, kein stiller Reload — ehrliche Fehlerzeile
					// mit nutzbarem nächsten Schritt; der Host kann es im selben Feld neu versuchen.
					// #Halt-als-Frage (Punkt 3, gemessen 2026-11-23): ein Halt bei fehlenden
					// Pflichtfeldern (Host-Name, Live-Datum) kommt jetzt mit res.ask — dann ist der
					// Satz eine Frage und keine rote Fehlerzeile, und die Karte darunter traegt den
					// Vorschlag zum Antippen plus ein Freitextfeld. Ihre Antwort sendet als naechste
					// Nachricht, also derselbe Weg wie jede Rueckfrage des Modells.
					var feaHaltAsk = ( applyRes && applyRes.ask && Object.prototype.toString.call( applyRes.ask.groups ) === '[object Array]' && applyRes.ask.groups.length ) ? applyRes.ask : null;
					if ( feaHaltAsk ) {
						appendMsg( 'agent', ( applyRes && applyRes.error ) ? applyRes.error : cfg.i18n.nothingChanged );
						feaRenderAsk( feaHaltAsk );
					} else {
						appendMsg( 'agent', ( applyRes && applyRes.error ) ? applyRes.error : cfg.i18n.nothingChanged, 'wi-fea-msg--error' );
					}
					try { saveHistory(); } catch ( e ) { /* ignore */ }
					sending = false;
					sendBtn.disabled = false;
				}
			} )
			.catch( function ( err ) {
				hideThinking();
				appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
				sending = false;
				sendBtn.disabled = false;
			} );
	}

	// ---- KI-Text-ERZEUGUNG (THEMA-mini-ki-text-erzeugung-ux, Option A, Tobias 2026-09-05) ----
	// Der Mini-Agent liefert bei einem Erzeugungs-/Kuerzungs-/Neu-Generierungs-Wunsch einen
	// strukturierten DRAFT zurueck (res.text_draft: kind insert_after|replace_text, verbatim
	// anchor aus dem Seiten-Text, generierter text). NICHTS ist in dem Moment gespeichert. Die
	// Ergebnis-Bubble zeigt den generierten Text und einen "Uebernehmen"-Klick; erst der Klick
	// laesst den deterministischen Write-Pfad laufen (REST /text-draft-apply, gleiche
	// Guard-/Re-Read-Disziplin wie klein_edit, plus Block-INSERT fuer "Untertitel unter
	// Headline"). Danach Re-Read + Reload-Knopf wie beim Kleinedit.
	// Dritter Parameter `applied` (Tobias 2026-10-17): der Server hat den Entwurf in diesem Turn
	// selbst geschrieben (res.applied_text_draft) — dann steht der gespeicherte Stand ohne Knopf.
	function feaRenderTextDraft( entry, draft, applied ) {
		var box = document.createElement( 'div' );
		box.className = 'wi-fea-draft' + ( applied ? ' wi-fea-draft--applied' : '' );
		var pre = document.createElement( 'div' );
		pre.className = 'wi-fea-draft-text';
		pre.textContent = draft.text || '';
		box.appendChild( pre );
		// #sichtbar (Tobias 2026-10-17): schon gespeichert (Server hat es getan) -> Zeile ohne
		// Knopf, kein zweiter Write. Sonst der bisherige "Übernehmen"-Klick.
		if ( applied ) {
			entry.appendChild( box );
			return;
		}
		var bar = document.createElement( 'div' );
		bar.className = 'wi-fea-resultbar';
		var apply = document.createElement( 'button' );
		apply.type = 'button';
		apply.className = 'wi-fea-result wi-fea-result--apply';
		apply.textContent = cfg.i18n.textDraftApply || 'Apply';
		apply.addEventListener( 'click', function () {
			feaApplyTextDraft( draft, apply, box );
		} );
		bar.appendChild( apply );
		box.appendChild( bar );
		entry.appendChild( box );
	}
	function feaApplyTextDraft( draft, applyBtn, box ) {
		// #Anfang (Tobias 2026-09-14): insert_top carries no anchor — only the anchored kinds need one.
		if ( sending || ! draft || ! draft.kind || ! draft.text || ( ! draft.anchor && draft.kind !== 'insert_top' ) ) {
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		// Doppel-Klick-Schutz (Prüfer-Fixrunde MITTEL-4, 2026-09-05): schon WAEHREND des Laufs
		// ist der Apply-Knopf gesperrt — wie renderOptions es bei #busy tut. Nach Erfolg bleibt
		// er gesperrt und wird zur "Übernommen"-Markierung, damit ein zweiter Klick bei
		// insert_after nie ein Duplikat einfuegen kann.
		if ( applyBtn ) {
			applyBtn.disabled = true;
		}
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		var body = {
			campaign_id: ( cfg.webinarId || 0 ),
			kind: draft.kind,
			anchor: draft.anchor || '',
			text: draft.text
		};
		var page = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		if ( page === 'registration' || page === 'thankyou' || page === 'webinar' ) {
			body.page = page;
		}
		api( '/text-draft-apply', 'POST', body ).then( function ( res ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( res && res.ok && res.changed ) {
				// C (2026-09-06): Draft-Text vormerken (neuer sichtbarer Text), damit der Ring
				// nach dem Reload die Stelle auf der Seite findet.
				feaRememberChange( draft.text );
				// Der Write ist mit Ruecklese bestaetigt: der laufende Teil ist fertig.
				feaPiecesCloseRunning();
				// Uebernommen: Apply-Knopf dauerhaft deaktivieren + Box markieren (MITTEL-4).
				if ( applyBtn ) {
					applyBtn.textContent = cfg.i18n.textDraftApplied || 'Applied';
					applyBtn.disabled = true;
				}
				if ( box ) {
					box.classList.add( 'wi-fea-draft--applied' );
				}
				// Prüfer-NIEDRIG-3 (2026-09-05): eine frische Uebernahme ersetzt den Undo-Stand —
				// eine beim Seiten-Laden angebotene Reload-Undo-Zeile waere ab jetzt doppelt
				// (der Undo-Knopf dieser Bubble uebernimmt).
				feaRemoveReloadUndo();
				var say = ( res.say && typeof res.say === 'string' && res.say !== '' )
					? res.say
					: ( cfg.i18n.appliedDone || 'Done — the change is saved. Reload to show it.' );
				thread.push( { role: 'agent', content: say } );
				var doneEl = appendMsg( 'agent', say, 'wi-fea-msg--ok' );
				window.wiFeaLastChange = say;
				// Rueckgaengig (Prüfer-Fixrunde MITTEL-3, Tobias 2026-09-05): nur wenn der Server
				// gerade einen Undo-Stand gesichert hat (undo_available). Im Backend-Editor wandert
				// der Knopf in die Aktionszeile von feaEditorActions; auf Teilnehmer-Seiten in die
				// eigene Zeile neben dem Hard-Reload.
				if ( feaIsEditor() ) {
					feaEditorActions( doneEl, { changed: true } );
					if ( res && res.undo_available ) {
						var bar = doneEl.querySelector( '.wi-fea-resultbar' );
						if ( bar ) {
							bar.appendChild( feaTextDraftUndoButton() );
						} else {
							doneEl.appendChild( feaTextDraftUndoButton() );
						}
					}
				} else {
					var row = document.createElement( 'div' );
					row.className = 'wi-fea-resultbar';
					row.appendChild( feaHardReloadButton() );
					if ( res && res.undo_available ) {
						row.appendChild( feaTextDraftUndoButton() );
					}
					doneEl.appendChild( row );
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			} else {
				// Ehrliche Fehlerzeile (z. B. Anker steht nicht mehr wörtlich auf der Seite).
				// Kein "sende erneut" — der Wunsch kam an, nur dieser eine Fundort stimmte nicht.
				appendMsg( 'agent', ( res && res.message ) ? res.message : cfg.i18n.error, 'wi-fea-msg--error' );
				if ( applyBtn ) {
					applyBtn.disabled = false;
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			}
		} ).catch( function ( err ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( applyBtn ) {
				applyBtn.disabled = false;
			}
			appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
		} );
	}

	// ---- Undo (Prüfer-Fixrunde MITTEL-3, Tobias 2026-09-05) ----
	// Nach erfolgreichem text_draft-Apply sichert der Server den Vorher-Zustand des Ziel-Posts
	// (post_meta am Post, nur der letzte Stand). Dieser Knopf ruft die Revert-Route
	// (/text-draft-revert), die den alten post_content wiederherstellt und den Undo-Stand
	// leert. Undo gibt es bewusst NUR fuer text_draft-Apply — klein_edit bleibt ohne Undo.
	// Der optionale cleanup-Parameter (Prüfer-NIEDRIG-3, 2026-09-05) entfernt nach erfolgreichem
	// Revert die Zeile/Box, aus der der Knopf stammt — die Reload-Undo-Zeile verschwindet also,
	// statt als toter Knopf stehen zu bleiben. Bestehende Aufrufer (Apply-Bubble) lassen den
	// Parameter weg und behalten ihr bisheriges Verhalten.
	function feaTextDraftUndoButton( cleanup ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'wi-fea-result wi-fea-result--undo';
		b.textContent = cfg.i18n.textDraftUndo || 'Undo';
		b.addEventListener( 'click', function () {
			feaRevertTextDraft( b, cleanup );
		} );
		return b;
	}
	function feaRevertTextDraft( btn, cleanup ) {
		if ( sending ) {
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		if ( btn ) {
			btn.disabled = true;
		}
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		var body = { campaign_id: ( cfg.webinarId || 0 ) };
		var page = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		if ( page === 'registration' || page === 'thankyou' || page === 'webinar' ) {
			body.page = page;
		}
		api( '/text-draft-revert', 'POST', body ).then( function ( res ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( res && res.ok && res.changed ) {
				var say = ( res.say && typeof res.say === 'string' && res.say !== '' )
					? res.say
					: 'Undone. Reload the page to see the previous text.';
				thread.push( { role: 'agent', content: say } );
				window.wiFeaLastChange = say;
				var msgEl = appendMsg( 'agent', say, 'wi-fea-msg--ok' );
				if ( feaIsEditor() ) {
					feaEditorActions( msgEl, { changed: true } );
				} else {
					msgEl.appendChild( feaHardReloadButton() );
				}
				// Prüfer-NIEDRIG-3 (2026-09-05): die Quell-Zeile der Reload-Undo ist verbraucht.
				if ( cleanup && cleanup.parentNode ) {
					cleanup.parentNode.removeChild( cleanup );
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			} else {
				// Ehrliche kurze Fehlerzeile, wenn kein Undo-Stand mehr existiert (z. B. anderer
				// Tab hat zwischenzeitlich zurueckgenommen oder geaendert) — nie "sende erneut".
				appendMsg( 'agent', ( res && res.message ) ? res.message : cfg.i18n.error, 'wi-fea-msg--error' );
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			}
		} ).catch( function ( err ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
		} );
	}

	// ---- MAIL-ENTWURF (Tobias 2026-09-12, Mail-only Entwurf) ----
	// Auf dem E-Mails-Tab (Modul editor-emails) liefert der Mini-Agent neue Mail-Texte als
	// strukturierten Entwurf (res.mail_draft.mails je Slot signup|1..5). Es ist NICHTS gespeichert.
	// Der eine [Uebernehmen]-Klick ruft /mail-draft-apply: der Server schreibt ausschliesslich die
	// Mail-Felder ueber den Kernel-Pfad und belegt per DB-Ruecklese, was wirklich gespeichert ist.
	// Danach: [Neu laden] + Studio-Link (bestehende Aktionszeile) + Undo. Landing-Copy unberuehrt.
	function feaMailSlotLabel( slot ) {
		if ( String( slot ) === 'signup' ) {
			return cfg.i18n.mailDraftSlotSignup || 'Confirmation email';
		}
		var tpl = cfg.i18n.mailDraftSlotReminder || 'Reminder %d';
		return tpl.replace( '%d', String( slot ) );
	}
	// Baut die Mail-Karten (Slot, Betreff, Ueberschrift, Preview, Body als HTML) in EINE Box.
	// Von Entwurf UND reiner Ansicht geteilt, damit beide identisch lesen (Tobias 2026-09-30).
	function feaMailDraftCards( box, mails ) {
		var addLine = function ( card, label, value, cls, asHtml ) {
			if ( ! value ) {
				return;
			}
			var line = document.createElement( 'div' );
			line.className = 'wi-fea-maildraft-line ' + ( cls || '' );
			var lb = document.createElement( 'span' );
			lb.className = 'wi-fea-maildraft-label';
			lb.textContent = label;
			line.appendChild( lb );
			var tx = document.createElement( 'span' );
			tx.className = 'wi-fea-maildraft-value';
			if ( asHtml ) {
				// Der Mail-Body ist HTML (so liegen die gespeicherten Mails vor) und serverseitig
				// hart durch wp_kses_post + Platzhalter-Schutz gegangen — genau derselbe Inhalt,
				// der auch verschickt wuerde. Deshalb hier als Vorschau gerendert (lesbar) statt
				// roher <p>-Tags; Betreff/Ueberschrift/Preview bleiben reiner Text.
				tx.className += ' wi-fea-maildraft-html';
				tx.innerHTML = value;
			} else {
				tx.textContent = value;
			}
			line.appendChild( tx );
			card.appendChild( line );
		};
		for ( var i = 0; i < mails.length; i++ ) {
			var mail = mails[ i ] || {};
			var card = document.createElement( 'div' );
			card.className = 'wi-fea-maildraft-mail';
			var slot = document.createElement( 'div' );
			slot.className = 'wi-fea-maildraft-slot';
			slot.textContent = feaMailSlotLabel( mail.slot );
			card.appendChild( slot );
			addLine( card, cfg.i18n.mailDraftSubject || 'Subject', mail.subject );
			addLine( card, cfg.i18n.mailDraftHeading || 'Heading', mail.heading );
			addLine( card, cfg.i18n.mailDraftPreview || 'Preview text', mail.preview );
			addLine( card, cfg.i18n.mailDraftBody || 'Text', mail.body, 'wi-fea-maildraft-body', true );
			box.appendChild( card );
		}
	}
	function feaRenderMailDraft( entry, draft ) {
		var mails = ( draft && draft.mails && draft.mails.length ) ? draft.mails : null;
		if ( ! mails ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'wi-fea-maildraft';
		var head = document.createElement( 'div' );
		head.className = 'wi-fea-maildraft-head';
		head.textContent = cfg.i18n.mailDraftTitle || 'Email draft — nothing is saved yet';
		box.appendChild( head );
		feaMailDraftCards( box, mails );
		var bar = document.createElement( 'div' );
		bar.className = 'wi-fea-resultbar';
		var apply = document.createElement( 'button' );
		apply.type = 'button';
		apply.className = 'wi-fea-result wi-fea-result--apply';
		apply.textContent = cfg.i18n.mailDraftApply || 'Apply to the emails';
		apply.addEventListener( 'click', function () {
			feaApplyMailDraft( draft, apply, box );
		} );
		bar.appendChild( apply );
		box.appendChild( bar );
		entry.appendChild( box );
	}
	// #MailAnsicht (Tobias 2026-09-30): reine Lese-Ansicht der gespeicherten Mails
	// (note=mail_read). Dieselben Karten, aber OHNE [Uebernehmen]/Undo — es wird nichts gespeichert.
	function feaRenderMailRead( entry, read ) {
		var mails = ( read && read.mails && read.mails.length ) ? read.mails : null;
		if ( ! mails ) {
			return;
		}
		var box = document.createElement( 'div' );
		box.className = 'wi-fea-maildraft wi-fea-mailread';
		var head = document.createElement( 'div' );
		head.className = 'wi-fea-maildraft-head';
		head.textContent = cfg.i18n.mailReadTitle || 'Your stored emails — nothing is changed here';
		box.appendChild( head );
		feaMailDraftCards( box, mails );
		entry.appendChild( box );
	}
	function feaApplyMailDraft( draft, applyBtn, box ) {
		if ( sending || ! draft || ! draft.mails || ! draft.mails.length ) {
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		if ( applyBtn ) {
			applyBtn.disabled = true;
		}
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		api( '/mail-draft-apply', 'POST', { campaign_id: ( cfg.webinarId || 0 ), mails: draft.mails } ).then( function ( res ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( res && res.ok && res.changed ) {
				if ( applyBtn ) {
					applyBtn.textContent = cfg.i18n.mailDraftApplied || 'Applied';
					applyBtn.disabled = true;
				}
				if ( box ) {
					box.classList.add( 'wi-fea-draft--applied' );
				}
				feaRemoveReloadUndo();
				var say = ( res.say && typeof res.say === 'string' && res.say !== '' )
					? res.say
					: ( cfg.i18n.appliedDone || 'Done — the change is saved. Reload to show it.' );
				thread.push( { role: 'agent', content: say } );
				var doneEl = appendMsg( 'agent', say, 'wi-fea-msg--ok' );
				if ( feaIsEditor() ) {
					feaEditorActions( doneEl, { changed: true } );
					if ( res && res.undo_available ) {
						var bar = doneEl.querySelector( '.wi-fea-resultbar' );
						if ( bar ) {
							bar.appendChild( feaMailDraftUndoButton() );
						} else {
							doneEl.appendChild( feaMailDraftUndoButton() );
						}
					}
				} else {
					var row = document.createElement( 'div' );
					row.className = 'wi-fea-resultbar';
					row.appendChild( feaHardReloadButton() );
					if ( res && res.undo_available ) {
						row.appendChild( feaMailDraftUndoButton() );
					}
					doneEl.appendChild( row );
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			} else {
				// Ehrliche Fehlerzeile (z. B. ungueltiger Entwurf, nichts geaendert, Speichern
				// fehlgeschlagen). Kein "sende erneut" — der Wunsch kam an.
				appendMsg( 'agent', ( res && res.message ) ? res.message : cfg.i18n.error, 'wi-fea-msg--error' );
				if ( applyBtn ) {
					applyBtn.disabled = false;
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			}
		} ).catch( function ( err ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( applyBtn ) {
				applyBtn.disabled = false;
			}
			appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
		} );
	}
	function feaMailDraftUndoButton() {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'wi-fea-result wi-fea-result--undo';
		b.textContent = cfg.i18n.textDraftUndo || 'Undo';
		b.addEventListener( 'click', function () {
			feaRevertMailDraft( b );
		} );
		return b;
	}
	function feaRevertMailDraft( btn ) {
		if ( sending ) {
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		if ( btn ) {
			btn.disabled = true;
		}
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		api( '/mail-draft-revert', 'POST', { campaign_id: ( cfg.webinarId || 0 ) } ).then( function ( res ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( res && res.ok && res.changed ) {
				var say = ( res.say && typeof res.say === 'string' && res.say !== '' )
					? res.say
					: ( cfg.i18n.textDraftUndoDone || 'Undone.' );
				thread.push( { role: 'agent', content: say } );
				var msgEl = appendMsg( 'agent', say, 'wi-fea-msg--ok' );
				if ( feaIsEditor() ) {
					feaEditorActions( msgEl, { changed: true } );
				} else {
					msgEl.appendChild( feaHardReloadButton() );
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			} else {
				appendMsg( 'agent', ( res && res.message ) ? res.message : cfg.i18n.error, 'wi-fea-msg--error' );
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			}
		} ).catch( function ( err ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
		} );
	}

	// ---- Reload-Undo (Prüfer-NIEDRIG-3, 2026-09-05) ----
	// Der Apply-Bubble-Undo ueberlebt den Reload nicht — der Undo-Stand liegt aber serverseitig
	// am Ziel-Post weiter (cfg.undoAvailable, vom Server gegen den Clobber-Guard geprueft). Nach
	// dem Laden der Historie haengt diese Zeile den vorhandenen Undo-Knopf ans Thread-Ende; der
	// Klick laeuft ueber denselben feaRevertTextDraft-Pfad und entfernt die Zeile nach Erfolg.
	function feaUiIsGerman() {
		try {
			return ( ( document.documentElement.getAttribute( 'lang' ) || '' ).toLowerCase().indexOf( 'de' ) === 0 );
		} catch ( e ) {
			return false;
		}
	}
	function feaRemoveReloadUndo() {
		var row = document.querySelector( '.wi-fea-undo-reload' );
		if ( row && row.parentNode ) {
			row.parentNode.removeChild( row );
		}
	}
	function feaRenderReloadUndo() {
		if ( ! cfg.undoAvailable || feaIsEditor() ) {
			return;
		}
		if ( document.querySelector( '.wi-fea-undo-reload' ) ) {
			return;
		}
		var entry = appendMsg( 'agent', cfg.i18n.textDraftUndoReload || 'You applied a change to this page. Undo it?' );
		entry.classList.add( 'wi-fea-undo-reload' );
		var bar = document.createElement( 'div' );
		bar.className = 'wi-fea-resultbar';
		bar.appendChild( feaTextDraftUndoButton( entry ) );
		entry.appendChild( bar );
	}

	// ---- VERLAUF (Tobias 2026-10-14) ----
	// Mehrstufiges Rueckgaengig: die letzten Staende der Seite (aus den WordPress-Revisionen) und
	// der Kampagnen-Felder (eigener Server-Stapel) in EINER lesbaren Liste. Bewusst NICHT der
	// rohe wp-admin-Markup-Vergleich — je Schritt eine Zeile mit Zeit, Autor und dem SICHTBAREN
	// Text, plus [Wiederherstellen]. Der Verlauf liegt serverseitig, damit er geraeteunabhaengig
	// bleibt (Tobias: "vielleicht reicht es auch das im browser zu speichern" — reicht nicht:
	// ein zweites Geraet oder ein geleerter Cache haette den Stand nicht).
	function feaHistoryTimeLabel( entry ) {
		var raw = entry && entry.time ? Number( entry.time ) * 1000 : 0;
		if ( ! raw ) {
			return '';
		}
		try {
			return new Date( raw ).toLocaleString();
		} catch ( e ) {
			return ( entry.time_human || '' );
		}
	}
	function feaOpenHistory() {
		if ( sending ) {
			return;
		}
		// Prüfer-Fund MITTEL (2026-10-14): NUR eine echte Teilnehmer-Seite anfragen. Auf einem
		// Editor-Reiter ohne Seite oder auf einem Modul (console/settings/overview) liefert der
		// Client keinen gültigen Wert — der Server böge ihn still auf 'registration' und der Host
		// würde auf einem anderen Reiter stehend die REGISTRIERUNGS-Seite zurückrollen. Lieber
		// ehrlich sagen, dass es hier keine Seiten-Versionen gibt.
		var surface = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		if ( surface !== 'registration' && surface !== 'thankyou' && surface !== 'webinar' ) {
			appendMsg( 'agent', ( cfg.i18n.versionsNoPage || 'There are no page versions here — the versions belong to a registration, thank-you or room page.' ), 'wi-fea-msg--error' );
			return;
		}
		var existing = document.querySelector( '.wi-fea-history' );
		if ( existing && existing.parentNode ) {
			existing.parentNode.removeChild( existing );
			return;
		}
		var btn = el( 'wi-fea-history' );
		if ( btn ) {
			btn.disabled = true;
		}
		showThinking( cfg.i18n.versionsLoading || 'Loading the versions…' );
		var qs = '?campaign_id=' + encodeURIComponent( cfg.webinarId || 0 ) +
			'&page=' + encodeURIComponent( surface ) +
			'&limit=10';
		api( '/history' + qs, 'GET', null ).then( function ( res ) {
			hideThinking();
			if ( btn ) { btn.disabled = false; }
			var entries = ( res && res.entries ) ? res.entries : [];
			var box = document.createElement( 'div' );
			box.className = 'wi-fea-history';
			var title = document.createElement( 'div' );
			title.className = 'wi-fea-history-title';
			title.textContent = cfg.i18n.versionsTitle || 'Earlier versions';
			box.appendChild( title );
			if ( ! entries.length ) {
				var empty = document.createElement( 'div' );
				empty.className = 'wi-fea-history-empty';
				empty.textContent = cfg.i18n.versionsEmpty || 'No earlier versions yet.';
				box.appendChild( empty );
			} else {
				entries.forEach( function ( entry ) {
					var row = document.createElement( 'div' );
					row.className = 'wi-fea-history-row';
					var meta = document.createElement( 'div' );
					meta.className = 'wi-fea-history-meta';
					var when = feaHistoryTimeLabel( entry );
					var who = entry.author ? ( ' · ' + entry.author ) : '';
					var kind = ( entry.kind === 'field' )
						? ( cfg.i18n.versionsFieldTag || 'Setting' )
						: ( cfg.i18n.versionsTextTag || 'Text' );
					meta.textContent = kind + ' · ' + when + who;
					row.appendChild( meta );
					if ( entry.label ) {
						var lab = document.createElement( 'div' );
						lab.className = 'wi-fea-history-label';
						lab.textContent = entry.label;
						row.appendChild( lab );
					}
					var rest = document.createElement( 'button' );
					rest.type = 'button';
					rest.className = 'wi-fea-result wi-fea-result--undo';
					rest.textContent = cfg.i18n.versionsRestore || 'Restore this version';
					rest.addEventListener( 'click', function () {
						feaRestoreHistory( rest, entry );
					} );
					var bar = document.createElement( 'div' );
					bar.className = 'wi-fea-resultbar';
					bar.appendChild( rest );
					row.appendChild( bar );
					box.appendChild( row );
				} );
			}
			var say = appendMsg( 'agent', '', '' );
			say.appendChild( box );
			try { saveHistory(); } catch ( e ) { /* ignore */ }
		}, function ( err ) {
			hideThinking();
			if ( btn ) { btn.disabled = false; }
			// Ehrliche Diagnose-Zeile: der Code/Status aus der Antwort, nicht nur "etwas ging schief".
			var detail = ( err && err.code ) ? err.code : ( ( err && err.status ) ? ( 'http_' + err.status ) : '' );
			appendMsg( 'agent', ( cfg.i18n.error || 'Something went wrong.' ) + ( detail ? ( ' (' + detail + ')' ) : '' ), 'wi-fea-msg--error' );
		} );
	}
	function feaRestoreHistory( btn, entry ) {
		if ( sending ) {
			return;
		}
		// Dieselbe Einschränkung wie beim Öffnen: nur eine echte Teilnehmer-Seite.
		var surface = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		if ( surface !== 'registration' && surface !== 'thankyou' && surface !== 'webinar' ) {
			return;
		}
		sending = true;
		sendBtn.disabled = true;
		if ( btn ) { btn.disabled = true; }
		showThinking( cfg.i18n.applying || cfg.i18n.thinking );
		api( '/history-restore', 'POST', {
			campaign_id: ( cfg.webinarId || 0 ),
			page: surface,
			kind: ( entry && entry.kind ) ? entry.kind : 'revision',
			id: ( entry && entry.id ) ? entry.id : 0
		} ).then( function ( res ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( res && res.ok && res.changed ) {
				var say = ( res.say && typeof res.say === 'string' && res.say !== '' )
					? res.say
					: ( cfg.i18n.versionsRestored || 'Restored. Reload the page to see that earlier version.' );
				thread.push( { role: 'agent', content: say } );
				var msgEl = appendMsg( 'agent', say, 'wi-fea-msg--ok' );
				window.wiFeaLastChange = say;
				if ( feaIsEditor() ) {
					feaEditorActions( msgEl, { changed: true } );
				} else {
					msgEl.appendChild( feaHardReloadButton() );
				}
				var box = document.querySelector( '.wi-fea-history' );
				if ( box && box.parentNode ) {
					box.parentNode.removeChild( box );
				}
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			} else {
				appendMsg( 'agent', ( res && res.message ) ? res.message : cfg.i18n.error, 'wi-fea-msg--error' );
				if ( btn ) { btn.disabled = false; }
				try { saveHistory(); } catch ( e ) { /* ignore */ }
			}
		}, function ( err ) {
			hideThinking();
			sending = false;
			sendBtn.disabled = false;
			if ( btn ) { btn.disabled = false; }
			appendMsg( 'agent', ( err && err.message ) ? err.message : cfg.i18n.error, 'wi-fea-msg--error' );
		} );
	}

	// ---- W4: select text on the page -> "Quote in prompt" -> anchor the next change ----
	// #all-devices (T3 2026-09-05): quoting now works on touch and in Brave, not only with the
	// mouse. The last VALID selection is remembered on every trigger (mouseup / touchend /
	// selectionchange), because on touch and in Brave window.getSelection() can already be
	// collapsed when the quote button is tapped. quoteDismissed keeps an explicitly dismissed
	// button from resurrecting itself; the delayed dismiss (300 ms) lets the tap on the button
	// count instead of the following touchend/mousedown swallowing it.
	var lastQuoteInfo = null;
	var quoteDismissed = false;
	var quoteHideTimer = null;
	var lastTouchShown = 0;
	var lastTouchPos = null;

	function clearQuote() {
		pendingQuote = null;
		// #BildPrompt: der Streifen zeigt entweder ein Zitat ODER ein Bild — beides faellt hier.
		pendingImage = null;
		lastQuoteInfo = null;
		quoteDismissed = true;
		if ( quoteWrap ) {
			quoteWrap.hidden = true;
		}
		if ( quoteTextEl ) {
			quoteTextEl.textContent = '';
		}
	}

	// W4-Kontext (Tobias 2026-09-08): zu einem Zitat gehoert nicht nur der markierte Text, sondern
	// im Hintergrund auch der HTML-Block, der ihn traegt (Anfang/Ende des Inhalts). Der Host sieht
	// im Chat NUR den Text; der Block-Kontext reist verdeckt als `quote_ctx` mit dem Turn mit,
	// damit der Server die Stelle im Seiteninhalt findet und praziser aendert.
	var FEA_BLOCK_TAGS = { P:1, H1:1, H2:1, H3:1, H4:1, H5:1, H6:1, LI:1, BLOCKQUOTE:1, FIGCAPTION:1, TD:1, TH:1, DT:1, DD:1, PRE:1 };
	var FEA_LEAF_TAGS = { A:1, BUTTON:1, DIV:1, SECTION:1, SPAN:1, EM:1, STRONG:1 };
	function feaQuoteBlockContext( sel ) {
		try {
			if ( ! sel || ! sel.rangeCount ) {
				return null;
			}
			var range = sel.getRangeAt( 0 );
			var container = range.commonAncestorContainer;
			var el = container && 1 === container.nodeType ? container : ( container && container.parentElement ? container.parentElement : null );
			var block = null;
			var deepestLeaf = null;
			while ( el && 1 === el.nodeType && el !== document.body && el !== document.documentElement ) {
				if ( root && root.contains( el ) ) {
					block = null;
					deepestLeaf = null;
					break;
				}
				var tag = el.tagName ? el.tagName.toUpperCase() : '';
				if ( FEA_BLOCK_TAGS[ tag ] ) {
					block = el;
					break;
				}
				if ( FEA_LEAF_TAGS[ tag ] && ! deepestLeaf && ( el.textContent || '' ).length <= 400 ) {
					deepestLeaf = el;
				}
				el = el.parentElement;
			}
			var host = block || deepestLeaf;
			if ( ! host ) {
				return null;
			}
			var text = String( host.textContent || '' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
			var html = String( host.outerHTML || '' );
			if ( text.length > 1200 ) {
				text = text.slice( 0, 1200 ) + '…';
			}
			if ( html.length > 2200 ) {
				html = html.slice( 0, 2200 ) + '…';
			}
			if ( '' === text ) {
				return null;
			}
			// #Animation-Zitat (Tobias 2026-09-25): die CSS-Klasse(n) des Blocks + der naechsten
			// Vorfahren mitverorten (wi-* / wp-block-*). So weiss der Agent, WOHER der zitierte
			// Text kommt (z. B. "wi-reg-hero__slide" -> Animation) und aendert die richtige Stelle.
			var cls = [];
			var node = host;
			while ( node && 1 === node.nodeType && node !== document.body ) {
				var cn = String( node.className || '' );
				if ( cn ) {
					var parts = cn.split( /\s+/ );
					for ( var ci = 0; ci < parts.length; ci++ ) {
						if ( parts[ ci ] && /^(?:wi-|wp-block-)/.test( parts[ ci ] ) && cls.indexOf( parts[ ci ] ) === -1 ) {
							cls.push( parts[ ci ] );
						}
					}
				}
				if ( cls.length >= 6 ) {
					break;
				}
				node = node.parentElement;
			}
			return {
				tag: String( host.tagName || '' ).toLowerCase(),
				text: text,
				html: html,
				class: cls.join( ' ' )
			};
		} catch ( e ) {
			return null;
		}
	}

	function setQuote( text, ctx ) {
		if ( ! text || text.length < 2 ) {
			return;
		}
		var MAX = 280;
		var snip = text.length > MAX ? text.slice( 0, MAX ) + '…' : text;
		pendingQuote = { text: snip, ctx: ctx || null };
		// #BildPrompt (Prüfer 2026-09-26): Zitat und Bild schliessen sich aus — ein danach
		// gesetztes Zitat muss ein noch vorgemerktes Bild loeschen (Gegenrichtung macht
		// setImagePrompt schon). Sonst reisten quote_ctx UND image_ctx in denselben Turn.
		pendingImage = null;
		// #all-devices (T3 2026-09-05): wenn das FEA-Panel geschlossen ist, wird es beim Zitieren
		// geoeffnet (derselbe Pfad wie der FAB-Klick), damit der Host das Zitat sieht und direkt
		// den Ersatztext tippen kann — der deterministische W4-Flow braucht kein offenes Panel.
		if ( panel.hidden ) {
			openPanel();
		}
		if ( quoteWrap ) {
			quoteWrap.hidden = false;
		}
		if ( quoteTextEl ) {
			quoteTextEl.textContent = snip;
		}
		if ( inputEl ) {
			inputEl.focus();
		}
	}

	// #BildPrompt (Tobias 2026-09-26): zu einem angeklickten Bild gehoert nur {src, alt, class} —
	// KEIN HTML/Text. class sammelt die eigenen + naechsten Vorfahren-Klassen mit Praefix
	// wi-/wp-block- (wie feaQuoteBlockContext, max 6), damit der Server/das Modell den Ort kennt
	// (z. B. die Animation wi-reg-hero). Der Chat selbst (root) ist nie Quelle.
	function feaImageBlockContext( imgEl ) {
		try {
			if ( ! imgEl || 1 !== imgEl.nodeType || 'IMG' !== String( imgEl.tagName || '' ).toUpperCase() ) {
				return null;
			}
			if ( root && root.contains( imgEl ) ) {
				return null;
			}
			var src = String( imgEl.getAttribute( 'src' ) || '' ).replace( /^\s+|\s+$/g, '' );
			if ( ! src ) {
				return null;
			}
			var alt = String( imgEl.getAttribute( 'alt' ) || '' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
			var cls = [];
			var node = imgEl;
			while ( node && 1 === node.nodeType && node !== document.body ) {
				var cn = String( node.className || '' );
				if ( cn ) {
					var parts = cn.split( /\s+/ );
					for ( var ci = 0; ci < parts.length; ci++ ) {
						if ( parts[ ci ] && /^(?:wi-|wp-block-)/.test( parts[ ci ] ) && cls.indexOf( parts[ ci ] ) === -1 ) {
							cls.push( parts[ ci ] );
						}
					}
				}
				if ( cls.length >= 6 ) {
					break;
				}
				node = node.parentElement;
			}
			return { src: src, alt: alt, class: cls.join( ' ' ) };
		} catch ( e ) {
			return null;
		}
	}

	// Das Bild als Kontext vormerken (Analogon zu setQuote): der Streifen ueber dem Eingabefeld
	// zeigt einen kurzen Text (nie HTML), das Panel oeffnet sich. Zitat und Bild schliessen sich
	// aus — es gilt immer nur das zuletzt Gewaehlte.
	function setImagePrompt( ctx ) {
		if ( ! ctx || ! ctx.src ) {
			return;
		}
		pendingImage = { ctx: ctx };
		pendingQuote = null;
		if ( panel.hidden ) {
			openPanel();
		}
		if ( quoteWrap ) {
			quoteWrap.hidden = false;
		}
		if ( quoteTextEl ) {
			var label = cfg.i18n.imageAction || 'Image in prompt';
			quoteTextEl.textContent = ctx.alt ? ( label + ': ' + ctx.alt ) : label;
		}
		if ( inputEl ) {
			inputEl.focus();
		}
	}

	// Speichert die aktuelle Auswahl, wenn sie gueltig ist (nicht kollabiert, nicht unsere eigene
	// UI). Eine kollabierte Auswahl laesst die letzte gueltige unangetastet — beim Tap kann die
	// Auswahl schon weg sein, das Zitat aber noch gebraucht werden.
	function captureQuoteSelection() {
		var sel = window.getSelection && window.getSelection();
		if ( ! sel || sel.isCollapsed || ! sel.rangeCount ) {
			return;
		}
		var text = String( sel.toString() ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
		if ( text.length < 2 ) {
			return;
		}
		var node = sel.anchorNode;
		if ( node && 3 === node.nodeType ) {
			node = node.parentNode;
		}
		if ( node && root && root.contains( node ) ) {
			return;
		}
		var rect = null;
		try {
			rect = sel.getRangeAt( 0 ).getBoundingClientRect();
		} catch ( e ) { /* ignore */ }
		lastQuoteInfo = { text: text, rect: rect, ts: Date.now(), ctx: feaQuoteBlockContext( sel ) };
		quoteDismissed = false;
		// #all-devices race (2026-09-08): Ein Doppelklick auf EIN Wort schickt erst mousedown
		// (der einen 300-ms-Hide plant) und waehlt DANN das Wort aus. Der geplante Hide wuerde
		// den frisch gezeigten Button sonst ~300 ms spaeter wieder wegnehmen — genau das war
		// "einzelnes Wort in der Hero-Section geht nicht". Eine gueltige Neu-Auswahl storniert
		// also einen noch ausstehenden Hide.
		if ( quoteHideTimer ) {
			window.clearTimeout( quoteHideTimer );
			quoteHideTimer = null;
		}
	}

	function wiSelectionQuote() {
		var sel = window.getSelection && window.getSelection();
		var info = null;
		if ( sel && ! sel.isCollapsed && sel.rangeCount ) {
			var text = String( sel.toString() ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
			if ( text.length >= 2 ) {
				// Never quote our own UI — only the participant page the host wants to edit.
				var node = sel.anchorNode;
				if ( node && 3 === node.nodeType ) {
					node = node.parentNode;
				}
				if ( ! ( node && root && root.contains( node ) ) ) {
					var rect = null;
					try {
						rect = sel.getRangeAt( 0 ).getBoundingClientRect();
					} catch ( e ) { /* ignore */ }
					info = { text: text, rect: rect, ts: Date.now(), ctx: feaQuoteBlockContext( sel ) };
				}
			}
		}
		// #all-devices: ist die Live-Auswahl beim Tap schon kollabiert, die zuletzt gemerkte
		// gueltige Auswahl nutzen (Touch/Brave).
		if ( ! info && lastQuoteInfo ) {
			info = lastQuoteInfo;
		}
		return info;
	}

	var quoteBtn = null;
	function ensureQuoteBtn() {
		if ( quoteBtn ) {
			return quoteBtn;
		}
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.id = 'wi-fea-quote-btn';
		b.hidden = true;
		b.textContent = cfg.i18n.quoteAction || 'Quote in prompt';
		b.addEventListener( 'mousedown', function ( ev ) {
			ev.preventDefault();
		} );
		b.addEventListener( 'click', function () {
			var info = wiSelectionQuote();
			if ( ! info ) {
				hideQuoteBtn();
				return;
			}
			setQuote( info.text, info.ctx );
			hideQuoteBtn();
			lastQuoteInfo = null;
			quoteDismissed = true;
			try {
				window.getSelection().removeAllRanges();
			} catch ( e ) { /* ignore */ }
		} );
		document.body.appendChild( b );
		quoteBtn = b;
		return b;
	}
	function hideQuoteBtn() {
		if ( quoteHideTimer ) {
			window.clearTimeout( quoteHideTimer );
			quoteHideTimer = null;
		}
		if ( quoteBtn ) {
			quoteBtn.hidden = true;
		}
	}
	function scheduleHideQuoteBtn() {
		if ( quoteHideTimer ) {
			window.clearTimeout( quoteHideTimer );
		}
		quoteHideTimer = window.setTimeout( function () {
			hideQuoteBtn();
			quoteHideTimer = null;
		}, 300 );
	}
	function maybeShowQuoteBtn() {
		if ( quoteDismissed ) {
			hideQuoteBtn();
			return;
		}
		var info = wiSelectionQuote();
		if ( ! info ) {
			hideQuoteBtn();
			return;
		}
		var b = ensureQuoteBtn();
		// #all-devices race (2026-09-08): auch beim Show selbst einen noch ausstehenden Hide
		// stornieren (siehe captureQuoteSelection) — der Show ist der neue, gueltige Zustand.
		if ( quoteHideTimer ) {
			window.clearTimeout( quoteHideTimer );
			quoteHideTimer = null;
		}
		b.hidden = false;
		var GAP = 10;
		var left, top;
		// #all-devices (T3 2026-09-05): getBoundingClientRect kann auf Mobil 0 sein (z. B.
		// Brave/iOS) — dann die letzte Touch-Position bzw. mittig oben im Viewport nutzen.
		// Der Button ist position:fixed — die rect-Koordinaten sind schon viewport-relativ,
		// scrollX/scrollY duerfen NICHT addiert werden (sonst wandert er bei Scroll > 0 aus dem
		// sichtbaren Bereich, "Zitat bei gescrollter Seite unsichtbar").
		if ( info.rect && isFinite( info.rect.left ) && isFinite( info.rect.top )
			&& ( info.rect.width > 0 || info.rect.height > 0 ) ) {
			left = info.rect.left;
			top = info.rect.top - 40;
			if ( top < 0 ) {
				top = info.rect.top + info.rect.height + 4;
			}
		} else if ( lastTouchPos && isFinite( lastTouchPos.x ) && isFinite( lastTouchPos.y ) ) {
			left = lastTouchPos.x;
			top = lastTouchPos.y + 20;
		} else {
			left = Math.round( window.innerWidth / 2 );
			top = 12;
		}
		if ( ! isFinite( left ) || ! isFinite( top ) ) {
			left = Math.round( window.innerWidth / 2 );
			top = 12;
		}
		b.style.left = Math.max( GAP, Math.round( left ) ) + 'px';
		b.style.top = Math.max( GAP, Math.round( top ) ) + 'px';
	}
	function bindQuoteSelection() {
		document.addEventListener( 'mouseup', function () {
			captureQuoteSelection();
			window.setTimeout( maybeShowQuoteBtn, 0 );
		} );
		// #all-devices: selectionchange (gedebounced, feuert beim Drag mehrfach) + touchend,
		// damit das Zitat auch per Touch/Brave landet.
		var selDebounce = null;
		document.addEventListener( 'selectionchange', function () {
			if ( selDebounce ) {
				window.clearTimeout( selDebounce );
			}
			selDebounce = window.setTimeout( function () {
				captureQuoteSelection();
				maybeShowQuoteBtn();
			}, 150 );
		} );
		document.addEventListener( 'touchend', function ( e ) {
			captureQuoteSelection();
			if ( e && e.changedTouches && e.changedTouches.length ) {
				lastTouchPos = { x: e.changedTouches[ 0 ].clientX, y: e.changedTouches[ 0 ].clientY };
			}
			lastTouchShown = Date.now();
			window.setTimeout( maybeShowQuoteBtn, 0 );
		} );
		document.addEventListener( 'touchstart', function ( e ) {
			if ( e && e.touches && e.touches.length ) {
				lastTouchPos = { x: e.touches[ 0 ].clientX, y: e.touches[ 0 ].clientY };
			}
			if ( quoteBtn && e.target !== quoteBtn && ! quoteBtn.contains( e.target ) ) {
				quoteDismissed = true;
				scheduleHideQuoteBtn();
			}
		} );
		document.addEventListener( 'mousedown', function ( e ) {
			// Das synthetische mousedown direkt nach einem Touch-Release ist kein Dismiss — sonst
			// verschwindet der Button, bevor der Finger den Tap geschafft hat.
			if ( Date.now() - lastTouchShown < 600 ) {
				return;
			}
			if ( quoteBtn && e.target !== quoteBtn && ! quoteBtn.contains( e.target ) ) {
				quoteDismissed = true;
				scheduleHideQuoteBtn();
			}
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) {
				quoteDismissed = true;
				hideQuoteBtn();
			}
		} );
		window.addEventListener( 'scroll', function () {
			quoteDismissed = true;
			hideQuoteBtn();
		}, true );
		// #whole-page (2026-09-08): Text auf der ganzen Seite markieren — auch Button-/Link-Text.
		// Lässt der Host die Maus über einem <a>/<button> los, wuerde der Release-Klick sonst den
		// Link/Button ausloesen (Navigation/Submit), bevor er zitieren kann. Solange eine echte,
		// gerade gemachte Auswahl auf einem solchen Element liegt, wird genau dieser eine Klick
		// geschluckt — der Zitat-Knopf ist das Ziel, nicht die Seite.
		document.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( ! t || t === quoteBtn || ( quoteBtn && quoteBtn.contains( t ) ) ) {
				return;
			}
			if ( root && root.contains( t ) ) {
				return;
			}
			var el = ( t && 1 === t.nodeType ) ? t : null;
			var link = el ? el.closest( 'a[href], button, [role="button"], input[type="submit"]' ) : null;
			if ( ! link ) {
				return;
			}
			if ( ! lastQuoteInfo || ( Date.now() - lastQuoteInfo.ts ) > 1500 ) {
				return;
			}
			try {
				var s = window.getSelection && window.getSelection();
				if ( ! s || s.isCollapsed || ! s.rangeCount ) {
					return;
				}
				var r = s.getRangeAt( 0 );
				if ( r.intersectsNode && r.intersectsNode( link ) ) {
					e.preventDefault();
					e.stopImmediatePropagation();
				}
			} catch ( err ) { /* ignore */ }
		}, true );
	}
	// #BildPrompt (Tobias 2026-09-26): Klick auf ein Bild der Seite zeigt einen sichtbaren Knopf
	// "Bild im Prompt". Er merkt genau dieses Bild als Kontext vor (setImagePrompt) und oeffnet das
	// Panel. Eigene id (wi-fea-image-btn) und eigener Zustand — nie mit dem Zitat-Knopf vermischt.
	// Inline-Styles, weil der Knopf ausserhalb von #wi-fea-root sitzt (dort fehlen die Variablen).
	var imageBtn = null;
	var lastImageEl = null;
	function ensureImageBtn() {
		if ( imageBtn ) {
			return imageBtn;
		}
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.id = 'wi-fea-image-btn';
		b.hidden = true;
		b.textContent = cfg.i18n.imageAction || 'Image in prompt';
		b.style.position = 'fixed';
		b.style.zIndex = '999931';
		b.style.border = '1px solid #dcdcde';
		b.style.background = '#ffffff';
		b.style.color = '#1d2327';
		b.style.borderRadius = '8px';
		b.style.padding = '6px 12px';
		b.style.fontWeight = '600';
		b.style.fontSize = '13px';
		b.style.cursor = 'pointer';
		b.style.boxShadow = '0 2px 10px rgba( 0, 0, 0, 0.18 )';
		b.addEventListener( 'mousedown', function ( ev ) {
			ev.preventDefault();
		} );
		b.addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			ev.stopPropagation();
			if ( lastImageEl ) {
				setImagePrompt( feaImageBlockContext( lastImageEl ) );
			}
			hideImageBtn();
		} );
		document.body.appendChild( b );
		imageBtn = b;
		return b;
	}
	function hideImageBtn() {
		if ( imageBtn ) {
			imageBtn.hidden = true;
		}
	}
	function showImageBtn( imgEl ) {
		var b = ensureImageBtn();
		b.hidden = false;
		var GAP = 10;
		var left = Math.round( window.innerWidth / 2 );
		var top = 12;
		try {
			var rect = imgEl.getBoundingClientRect();
			if ( rect && isFinite( rect.left ) && isFinite( rect.top ) && ( rect.width > 0 || rect.height > 0 ) ) {
				left = rect.left;
				top = rect.top - 40;
				if ( top < 0 ) {
					top = rect.top + rect.height + 4;
				}
			}
		} catch ( e ) { /* ignore */ }
		if ( ! isFinite( left ) || ! isFinite( top ) ) {
			left = Math.round( window.innerWidth / 2 );
			top = 12;
		}
		b.style.left = Math.max( GAP, Math.round( left ) ) + 'px';
		b.style.top = Math.max( GAP, Math.round( top ) ) + 'px';
	}
	function bindImagePick() {
		document.addEventListener( 'click', function ( e ) {
			var t = e.target;
			if ( ! t || 1 !== t.nodeType ) {
				return;
			}
			if ( root && root.contains( t ) ) {
				return;
			}
			if ( imageBtn && ( t === imageBtn || imageBtn.contains( t ) ) ) {
				return;
			}
			if ( 'IMG' === String( t.tagName || '' ).toUpperCase() ) {
				lastImageEl = t;
				showImageBtn( t );
				// Ein verlinktes Bild wuerde sonst navigieren, bevor der Knopf nutzbar ist.
				if ( t.closest && t.closest( 'a[href]' ) ) {
					e.preventDefault();
				}
				return;
			}
			hideImageBtn();
		}, true );
		window.addEventListener( 'scroll', function () {
			hideImageBtn();
		}, true );
	}

	if ( quoteClearBtn ) {
		quoteClearBtn.addEventListener( 'click', clearQuote );
	}
	bindQuoteSelection();
	bindImagePick();

	// #zustand (2026-09-04): der Mini-Agent merkt sich pro Kampagne, ob er offen oder zu war.
	// War er offen, bleibt er nach einem Page-Reload offen; war er zu, bleibt er zu. Derselbe
	// localStorage-Mechanismus wie fuer die Session-Id oben (pro Host pro Kampagne). Nur diese
	// eine Voreinstellung wird gemerkt — der Verlauf selbst liegt ohnehin beim Server (/sessions).
	function feaOpenStateKey() {
		return 'wi-fea-open-' + ( cfg.webinarId || cfg.sessionId || '' );
	}
	function feaReadOpenState() {
		try {
			return window.localStorage.getItem( feaOpenStateKey() ) === '1';
		} catch ( e ) {
			return false;
		}
	}
	function feaRememberOpenState( open ) {
		try {
			if ( open ) {
				window.localStorage.setItem( feaOpenStateKey(), '1' );
			} else {
				window.localStorage.removeItem( feaOpenStateKey() );
			}
		} catch ( e ) { /* ignore */ }
	}

	/* =====================================================================
	   GROSS/KLEIN UND DIE TEILE-SPALTE (Tobias 2026-11-09)

	   Der Host arbeitet einen Auftrag mit mehreren Teilen ab. Klein ist der
	   gewohnte Zettel; gross ist die Arbeitsflaeche mit dem Chat links und
	   einer Spalte rechts, die steht, solange der Auftrag laeuft.

	   - Der Zustand (gross/klein) wird je Kampagne gemerkt, mit demselben
	     localStorage-Muster wie offen/zu daneben: nach einem Neuladen ist der
	     Mini so gross oder so klein wie beim Verlassen.
	   - Die Teile kommen aus der Antwort (res.pieces, Quelle ist der Fakt
	     pieces). Sie werden zusaetzlich im Browser abgelegt, damit die Spalte
	     nach einem Neuladen nicht leer ist, bis der naechste Zug sie frisch
	     schickt. Der Server bleibt die Wahrheit, der Browser nur der Puffer.
	   - Ein Tipp schickt GENAU EINEN Teil in den Chat. Der Agent fuehrt nur
	     ihn aus (Prompt-Regel WORK IN PIECES), die anderen bleiben stehen.
	   ===================================================================== */
	function feaMaxStateKey() {
		return 'wi-fea-max-' + ( cfg.webinarId || cfg.sessionId || '' );
	}
	function feaReadMaxState() {
		try {
			return window.localStorage.getItem( feaMaxStateKey() ) === '1';
		} catch ( e ) {
			return false;
		}
	}
	function feaRememberMaxState( on ) {
		try {
			if ( on ) {
				window.localStorage.setItem( feaMaxStateKey(), '1' );
			} else {
				window.localStorage.removeItem( feaMaxStateKey() );
			}
		} catch ( e ) { /* ignore */ }
	}

	var feaLastPieces = [];

	function feaPiecesStoreKey() {
		return 'wi-fea-pieces-' + ( cfg.webinarId || cfg.sessionId || '' );
	}
	function feaReadStoredPieces() {
		try {
			var raw = window.localStorage.getItem( feaPiecesStoreKey() );
			if ( ! raw ) { return []; }
			var v = JSON.parse( raw );
			return Object.prototype.toString.call( v ) === '[object Array]' ? v : [];
		} catch ( e ) {
			return [];
		}
	}
	function feaStorePieces( list ) {
		try {
			window.localStorage.setItem( feaPiecesStoreKey(), JSON.stringify( list || [] ) );
		} catch ( e ) { /* ignore */ }
	}

	// EIN BESTAETIGTER WRITE SCHLIESST DEN LAUFENDEN TEIL (Tobias 2026-11-09). Der Klick auf
	// "Uebernehmen" und der Build-Schreibvorgang passieren NACH der Modellantwort, also kann das
	// Modell den Teil nicht ehrlich auf done setzen (es sieht die Ruecklese nicht, siehe
	// wi_agent_chat_pieces_close_running() im Server). Hier liegt die Ruecklese vor (res.ok &&
	// res.changed, bzw. applyRes ok mit echter Aenderung) — darum schliesst genau diese Stelle
	// den einen laufenden Teil. Ohne laufenden Teil bleibt alles byte-gleich.
	function feaPiecesCloseRunning() {
		var list = Object.prototype.toString.call( feaLastPieces ) === '[object Array]' ? feaLastPieces : [];
		var running = -1;
		var count = 0;
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ] && feaPieceState( list[ i ] ) === 'running' ) {
				running = i;
				count++;
			}
		}
		if ( count !== 1 || running < 0 ) {
			return false;
		}
		var next = list.slice();
		var closed = {};
		var key;
		for ( key in next[ running ] ) {
			if ( Object.prototype.hasOwnProperty.call( next[ running ], key ) ) {
				closed[ key ] = next[ running ][ key ];
			}
		}
		closed.state = 'done';
		next[ running ] = closed;
		feaStorePieces( next );
		feaRenderPieces( next );
		return true;
	}

	function feaPieceState( p ) {
		var s = ( p && p.state ) ? String( p.state ) : 'planned';
		return ( s === 'running' || s === 'done' || s === 'skipped' ) ? s : 'planned';
	}

	// Zeichnet die Teile in die rechte Spalte. Leer = die Spalte verschwindet ganz,
	// damit die grosse Form ohne Auftrag nicht halb leer aussieht.
	function feaRenderPieces( list ) {
		feaLastPieces = Object.prototype.toString.call( list ) === '[object Array]' ? list : [];
		if ( ! sideEl || ! piecesEl ) { return; }
		piecesEl.innerHTML = '';
		if ( ! feaLastPieces.length ) {
			sideEl.hidden = true;
			return;
		}
		feaLastPieces.forEach( function ( p, i ) {
			var state = feaPieceState( p );
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wi-fea-piece';
			b.setAttribute( 'data-state', state );
			b.setAttribute( 'data-piece', String( i ) );
			if ( state === 'done' || state === 'running' ) {
				b.disabled = true;
			}
			var dot = document.createElement( 'span' );
			dot.className = 'wi-fea-piece__dot';
			dot.setAttribute( 'aria-hidden', 'true' );
			dot.textContent = ( state === 'done' ) ? '\u2713'
				: ( state === 'running' ? '\u25CF' : ( state === 'skipped' ? '\u2013' : String( i + 1 ) ) );
			b.appendChild( dot );
			var label = document.createElement( 'span' );
			label.className = 'wi-fea-piece__label';
			label.textContent = String( p && p.label ? p.label : '' );
			if ( p && p.note ) {
				var note = document.createElement( 'span' );
				note.className = 'wi-fea-piece__note';
				note.textContent = String( p.note );
				label.appendChild( note );
			}
			b.appendChild( label );
			if ( state !== 'done' && state !== 'running' ) {
				b.addEventListener( 'click', function () {
					var tpl = cfg.i18n.pieceRun || 'Step %1$d: %2$s. Only this step now, the others stay as they are.';
					var msg = tpl.replace( '%1$d', String( i + 1 ) ).replace( '%2$s', String( p && p.label ? p.label : '' ) );
					send( msg );
				} );
			}
			piecesEl.appendChild( b );
		} );
		sideEl.hidden = false;
	}

	function feaApplyMax( on ) {
		if ( ! panel ) { return; }
		var big = !! on;
		if ( big ) {
			panel.classList.add( 'wi-fea-max' );
		} else {
			panel.classList.remove( 'wi-fea-max' );
		}
		if ( maxBtn ) {
			var grow = maxBtn.getAttribute( 'data-label-grow' ) || 'Enlarge';
			var shrink = maxBtn.getAttribute( 'data-label-shrink' ) || 'Shrink';
			var now = big ? shrink : grow;
			maxBtn.setAttribute( 'aria-pressed', big ? 'true' : 'false' );
			maxBtn.setAttribute( 'aria-label', now );
			maxBtn.setAttribute( 'title', now );
			var glyph = maxBtn.firstElementChild;
			if ( glyph ) { glyph.textContent = big ? '\u2921' : '\u2922'; }
		}
		feaRenderPieces( feaLastPieces );
	}

	function feaSetMax( on ) {
		feaApplyMax( on );
		feaRememberMaxState( on );
	}
	// #zustand: ans Ende des Verlaufs scrollen (letzte Nachricht sichtbar). Wird beim Oeffnen und
	// nach dem Neu-Aufbau der Historie aufgerufen; waehrend eines laufenden Chat-Zugs laesst
	// appendMsg den Host bewusst an der Obergrenze der neuen Antwort weiterlesen (unveraendert).
	function feaScrollToLatest() {
		try {
			threadEl.scrollTop = threadEl.scrollHeight;
		} catch ( e ) { /* ignore */ }
	}

	function openPanel( focusInput ) {
		root.hidden = false;
		fab.hidden = true;
		panel.hidden = false;
		// #Prüfer-NIEDRIG: eine offene Video-Auswahl-Zeile beim Oeffnen des Panels immer raeumen,
		// damit sie nicht als Waise stehen bleibt (showVideoChoiceChips zeigt sie gleich danach).
		if ( typeof hideVideoChoiceChips === 'function' ) { hideVideoChoiceChips(); }
		feaApplyHeadline();
		feaRememberOpenState( true );
		feaSyncDirtyChip();
		// GROSS/KLEIN (Tobias 2026-11-09): den gemerkten Zustand anwenden und die zuletzt
		// bekannten Teile zeichnen, damit die Spalte nach einem Neuladen nicht leer ist,
		// bis der naechste Zug sie frisch schickt.
		feaApplyMax( feaReadMaxState() );
		if ( ! feaLastPieces.length ) {
			feaRenderPieces( feaReadStoredPieces() );
		}
		// #HC-Migration-Usability (Tobias 2026-09-29): on an HC campaign show the migration offer +
		// chips the moment the panel opens — even when a history already exists (the host then sees
		// it ON TOP, above the old turns). Idempotent: it never shows twice in one open panel.
		feaMaybeHcGreeting();
		feaScrollToLatest();
		if ( focusInput !== false ) {
			inputEl.focus();
		}
	}

	// Public entry for other host widgets (Tobias 2026-09-24: the host task bar's pills). Opens the
	// Mini and pre-fills the input with an example instruction - it NEVER sends: the host still
	// presses send, and may edit the wording first. Returns false only when there is nothing to
	// pre-fill, so a caller can fall back to its own deep-link.
	function feaOpenWithText( text ) {
		if ( typeof text !== 'string' || '' === text ) {
			return false;
		}
		openPanel( false );
		try {
			inputEl.value = text;
			inputEl.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			inputEl.focus();
			try {
				inputEl.setSelectionRange( text.length, text.length );
			} catch ( e ) { /* not supported for all input types */ }
		} catch ( e ) { /* ignore */ }
		return true;
	}

	// Stufe 2 (2026-09-06): surface-abhaengige Panel-Beschriftung — Titel/Hilfetext zeigen, auf
	// welcher Seite/Modul der Mini steht. cfg.headTitle/headHint kommen fuer server-bekannte
	// Flaechen (Settings/Konsole) vom PHP; im je-Editor haengt die Beschriftung am AKTIVEN Tab
	// (cfg.i18n.moduleHeadlines[tab]) und wird beim Tab-Wechsel aktualisiert (feaRefreshHeadline).
	function feaHeadTitleEl() {
		try {
			return document.querySelector( '.wi-fea-head-title' );
		} catch ( e ) {
			return null;
		}
	}
	function feaApplyHeadline() {
		try {
			var titleEl = feaHeadTitleEl();
			var fabEl = el( 'wi-fea-fab' );
			var title = ( cfg.headTitle && cfg.headTitle !== '' ) ? cfg.headTitle : ( cfg.i18n.title || 'Edit this webinar' );
			var hint = ( cfg.headHint && cfg.headHint !== '' ) ? cfg.headHint : '';
			if ( feaIsEditor() ) {
				var tab = feaActiveTabName();
				var mh = cfg.i18n.moduleHeadlines || {};
				if ( mh[ tab ] ) {
					title = mh[ tab ].title || title;
					hint = mh[ tab ].hint || hint;
				}
			}
			if ( titleEl ) {
				titleEl.textContent = title;
			}
			if ( fabEl ) {
				fabEl.setAttribute( 'title', hint || title );
				fabEl.setAttribute( 'aria-label', hint || title );
			}
		} catch ( e ) { /* ignore */ }
	}
	var feaLastHeadlineTab = '';
	function feaRefreshHeadline() {
		if ( ! panel || panel.hidden ) {
			return;
		}
		if ( feaIsEditor() ) {
			var tab = feaActiveTabName();
			if ( tab !== feaLastHeadlineTab ) {
				feaLastHeadlineTab = tab;
				feaApplyHeadline();
			}
		}
	}
	// Der Mini merkt sich pro Kampagne den offenen Zustand; beim Reload einer offenen Seite wird
	// der Titel nach dem Oeffnen ebenfalls gesetzt (initPath unten ruft openPanel oder liest den
	// Zustand — dort wird feaApplyHeadline ebenfalls aufgerufen). Ein leichter Tab-Poll haelt die
	// Beschriftung im je-Editor aktuell, solange das Panel offen ist.
	if ( feaIsEditor() ) {
		setInterval( feaRefreshHeadline, 900 );
	}

	function closePanel() {
		panel.hidden = true;
		fab.hidden = false;
		feaRememberOpenState( false );
	}

	// THEMA-mini-titel-anfuegen-demo-reset (2026-09-06) + manueller Schnitt (Tobias 2026-09-06):
	// Anweisung fuer Anweisung. Ist eine Anweisung abgeschlossen (oder hat sich ein Verlauf
	// verfahren), leert der Host den Mini-Chat mit einem Klick (Footer-Knopf "Reset") oder durch
	// Tippen von "reset"/"was als Nächstes"/"noch was anderes": Server-Session loeschen (REST
	// DELETE /sessions/<id>), lokale Session-Id zuruecksetzen und den Thread vor Ort leeren. Die
	// SEITE selbst bleibt unveraendert — nur der Chat startet neu, damit die naechste Anweisung
	// frisch beginnt. Bewusst OHNE native confirm()-Box (Tobias 2026-09-06): der Klick ist die
	// Bestaetigung, zurueckgesetzt wird nur der Chatverlauf, kein Seiteninhalt.
	// #copyable (Tobias 2026-09-13): den GANZEN Chatverlauf als Klartext in die Zwischenablage
	// kopieren, damit der Host ihn z. B. an den Support schicken kann. Der Text wird aus `thread`
	// (Rolle + Inhalt) gebaut, nicht aus dem DOM — so bleiben Listen sauber und die Auswahl
	// innerhalb des Panels loest kein Zitat aus. Kurzer Label-Wechsel auf "Copied" bestaetigt.
	function feaCopyThread() {
		var copyBtn = el( 'wi-fea-copy' );
		var labelEl = copyBtn ? copyBtn.querySelector( '.wi-fea-copy-label' ) : null;
		var you   = ( cfg.i18n && cfg.i18n.copyYou ) ? cfg.i18n.copyYou : 'You';
		var agent = ( cfg.i18n && cfg.i18n.copyAgent ) ? cfg.i18n.copyAgent : 'Assistant';
		var lines = [];
		for ( var i = 0; i < thread.length; i++ ) {
			var item = thread[ i ] || {};
			var body = String( item.content || '' ).replace( /\s+$/g, '' );
			if ( '' === body ) {
				continue;
			}
			lines.push( ( 'user' === item.role ? you : agent ) + ': ' + body );
		}
		var text = lines.join( '\n\n' );
		if ( '' === text ) {
			return;
		}
		function feaCopyDone() {
			if ( ! labelEl ) { return; }
			var old = labelEl.textContent;
			labelEl.textContent = ( cfg.i18n && cfg.i18n.copyDone ) ? cfg.i18n.copyDone : 'Copied';
			window.setTimeout( function () { labelEl.textContent = old; }, 1500 );
		}
		function feaCopyFail() {
			if ( labelEl ) {
				labelEl.textContent = ( cfg.i18n && cfg.i18n.copyFailed ) ? cfg.i18n.copyFailed : 'Copy failed';
			}
		}
		function feaCopyFallback() {
			try {
				var ta = document.createElement( 'textarea' );
				ta.value = text;
				ta.setAttribute( 'readonly', '' );
				ta.style.position = 'fixed';
				ta.style.left = '-9999px';
				document.body.appendChild( ta );
				ta.select();
				document.execCommand( 'copy' );
				document.body.removeChild( ta );
				feaCopyDone();
			} catch ( e ) {
				feaCopyFail();
			}
		}
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( feaCopyDone, feaCopyFallback );
		} else {
			feaCopyFallback();
		}
	}

	// #hostfeedback (Tobias 2026-10-03, Michael Blömeke): der Host meldet direkt auf seiner Seite
	// eine schwache Agent-Antwort ("Das war nicht gut"), damit die Agent-Schwächen strukturiert bei
	// uns ankommen — ohne den Chat von Hand zu kopieren. Es reisen die LETZTE Agent-Antwort, die
	// letzte Host-Nachricht, die Kampagnen-ID und die Seite mit (POST /feedback). Der Server legt
	// den Fall in den bestehenden Feedback-Store UND mailt ihn intern an den Betreiber. Der Chat
	// laeuft nach dem Klick unveraendert weiter (der Knopf blockiert keinen Zug); das Label
	// bestaetigt kurz und kommt danach zurueck.
	function feaSendBad() {
		var badBtn = el( 'wi-fea-bad' );
		if ( ! badBtn || badBtn.disabled ) {
			return;
		}
		var lastUser  = '';
		var lastAgent = '';
		for ( var i = thread.length - 1; i >= 0; i-- ) {
			var item = thread[ i ] || {};
			if ( ! lastAgent && 'agent' === item.role && item.content ) {
				lastAgent = String( item.content );
			}
			if ( ! lastUser && 'user' === item.role && item.content ) {
				lastUser = String( item.content );
			}
			if ( lastAgent && lastUser ) {
				break;
			}
		}
		if ( '' === lastAgent && '' === lastUser ) {
			return; // Es gibt noch nichts zu melden.
		}
		var labelEl = badBtn.querySelector( '.wi-fea-bad-label' );
		var label   = ( cfg.i18n && cfg.i18n.badLabel ) ? cfg.i18n.badLabel : 'This was not good';
		var sending = ( cfg.i18n && cfg.i18n.badSending ) ? cfg.i18n.badSending : 'Sending…';
		var thanks  = ( cfg.i18n && cfg.i18n.badThanks ) ? cfg.i18n.badThanks : 'Thank you, it arrived.';
		var failed  = ( cfg.i18n && cfg.i18n.badFailed ) ? cfg.i18n.badFailed : 'Could not send. Please try again.';
		badBtn.disabled = true;
		if ( labelEl ) { labelEl.textContent = sending; }
		// #Verlauf (Tobias 2026-10-14): die Meldung reist mit dem ZULETZT GEAENDERTEN Stand mit —
		// der Server legt ihn neben die schlechte Antwort in den Feedback-Store und in die interne
		// Mail. So laesst sich der Fall rekonstruieren, ohne beim Host nachzufragen, was er
		// geaendert hatte.
		var lastChange = null;
		try {
			lastChange = window.wiFeaLastChange || null;
		} catch ( e ) { lastChange = null; }
		api( '/feedback', 'POST', {
			last_user: lastUser,
			last_agent: lastAgent,
			campaign_id: ( cfg.webinarId || 0 ),
			page: ( cfg.surface || '' ),
			page_url: ( window.location.href || '' ),
			last_change: lastChange
		} ).then( function () {
			if ( labelEl ) { labelEl.textContent = thanks; }
		}, function () {
			if ( labelEl ) { labelEl.textContent = failed; }
		} ).then( function () {
			// Nur der Knopf kommt nach der Bestaetigung zurueck — der Chat ist davon unberuehrt.
			window.setTimeout( function () {
				if ( labelEl ) { labelEl.textContent = label; }
				badBtn.disabled = false;
			}, 2500 );
		} );
	}

	function feaResetThread() {
		if ( sending ) {
			return;
		}
		var resetBtn = el( 'wi-fea-reset' );
		if ( resetBtn ) {
			resetBtn.disabled = true;
		}
		var deadId = sessionId || cfg.sessionId || '';
		var finished = false;
		sending = true;
		sendBtn.disabled = true;
		function feaFinishReset() {
			if ( finished ) {
				return;
			}
			finished = true;
			thread = [];
			sessionId = cfg.sessionId || '';
			feaPrivacyBanner = null;
			feaRemoveReloadUndo();
			try {
				window.localStorage.removeItem( 'wi-fea-session-' + ( cfg.webinarId || cfg.sessionId || '' ) );
			} catch ( e ) { /* ignore */ }
			clearQuote();
			threadEl.innerHTML = '';
			var note = appendMsg( 'agent', cfg.i18n.resetDone || 'Okay. What should we do next?', 'wi-fea-msg--ok' );
			feaEditorActions( note, {} );
			// Die Fluss-Zeile hat den Reset ueberlebt (sie liegt im Client, nicht im Thread).
			feaDrawFlowHint();
			// #HC-Migration-Usability (2026-09-29): nach einem Reset sind wieder die proaktiven
			// HC-Chips sichtbar (leerer Verlauf) — sonst müsste der Host erneut ins Leere tippen.
			feaMaybeHcGreeting();
			// VERSIONS-GATE (Tobias 2026-10-15, Pruefer-Fund FUND 3): der Reset hat den Thread
			// geleert und damit auch den Versions-Banner geloescht — ein Reset aendert nichts an
			// der blockierten Funktion, also muss der Hinweis zurueck. Eigener Waechter drin.
			feaVersionBanner();
			sending = false;
			sendBtn.disabled = false;
			if ( resetBtn ) {
				resetBtn.disabled = false;
			}
			try {
				feaScrollToLatest();
				inputEl.focus();
			} catch ( e2 ) { /* ignore */ }
		}
		if ( '' !== deadId ) {
			// Loeschen ist best-effort (wie der History-Save): Haengt der Server, darf der Host nie
			// in einem gesperrten Chat stecken. Garantierter Abschluss nach 3 s, egal was kommt.
			// Ein Fehlschlag wird ehrlich gezeigt (saveFailed), nie still verschluckt.
			window.setTimeout( feaFinishReset, 3000 );
			api( '/sessions/' + encodeURIComponent( deadId ), 'DELETE' )
				.then( feaFinishReset )
				.catch( function () {
					feaFinishReset();
					appendMsg( 'agent', cfg.i18n.saveFailed || 'I could not save this conversation. The chat still works, but it may not be here after a reload.', 'wi-fea-msg--error' );
				} );
		} else {
			feaFinishReset();
		}
	}

	fab.addEventListener( 'click', openPanel );

	// Support-Trigger (Tobias 2026-09-12): der Support-Menüpunkt ist ein Auslöser, keine Seite.
	// Wo der Mini verfügbar ist, öffnet er ihn ohne Reload; auf anderen Seiten navigiert der
	// Link zur Übersicht (dort öffnet der Mini über den Hash #wi-support). Hier: Klick abfangen
	// + Hash beim Laden auswerten. Der Hash wird danach aufgeräumt, damit ein Reload nicht
	// erneut zwangsöffnet.
	function feaOpenSupport() {
		openPanel();
		try {
			if ( window.location.hash === '#wi-support' && window.history && window.history.replaceState ) {
				window.history.replaceState( null, '', window.location.pathname + window.location.search );
			}
		} catch ( e ) { /* ignore */ }
	}
	var feaSupportLinks = document.querySelectorAll( 'a[href*="#wi-support"]' );
	for ( var feaSl = 0; feaSl < feaSupportLinks.length; feaSl++ ) {
		feaSupportLinks[ feaSl ].addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			feaOpenSupport();
		} );
	}
	window.wiFeaOpen = feaOpenSupport;
	// Host task bar (Tobias 2026-09-24): the bar's pills call this to open the Mini with an example
	// instruction in the box. Same contract as feaOpenSupport: DOM-only, no send.
	window.wiFeaOpenWithText = feaOpenWithText;
	if ( window.location.hash === '#wi-support' ) {
		feaOpenSupport();
	}

	closeBtn.addEventListener( 'click', closePanel );
	// GROSS/KLEIN oben links (Tobias 2026-11-09). Der Zustand wird gemerkt und beim Oeffnen
	// wiederhergestellt (openPanel ruft feaApplyMax).
	if ( maxBtn ) {
		maxBtn.addEventListener( 'click', function () {
			feaSetMax( ! panel.classList.contains( 'wi-fea-max' ) );
		} );
	}
	var copyBtnBind = el( 'wi-fea-copy' );
	if ( copyBtnBind ) {
		copyBtnBind.addEventListener( 'click', feaCopyThread );
	}
	var resetBtnBind = el( 'wi-fea-reset' );
	if ( resetBtnBind ) {
		resetBtnBind.addEventListener( 'click', feaResetThread );
	}
	// #hostfeedback (Tobias 2026-10-03): Daumen-runter neben [Copy chat]/[Reset].
	var badBtnBind = el( 'wi-fea-bad' );
	if ( badBtnBind ) {
		badBtnBind.addEventListener( 'click', feaSendBad );
	}
	// #Verlauf (Tobias 2026-10-14): die mehrstufige Versionsliste.
	var histBtnBind = el( 'wi-fea-history' );
	if ( histBtnBind ) {
		histBtnBind.addEventListener( 'click', feaOpenHistory );
	}
	sendBtn.addEventListener( 'click', function () {
		// Sperre (Tobias 2026-11-09): solange der Verbinden-Hinweis steht, sendet der Mini
		// nichts. Ein Turn wuerde nur wieder denselben Hinweis holen.
		if ( feaVersionBlocking ) { return; }
		send();
	} );
	inputEl.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Enter' && ! e.shiftKey ) {
			e.preventDefault();
			send();
		}
	} );
	// #diktat: greift der Host während eines laufenden Live-Diktats selbst ins Feld (echtes Tippen
	// feuert 'input'; das programmatische .value= der Diktat-Vorschau tut das nicht), stoppt das
	// Diktat sofort — seine Korrektur gilt und wird nie von einem Diktat-Puffer überschrieben.
	inputEl.addEventListener( 'input', function () {
		if ( micRec.active && micRec.mode === 'webspeech' ) {
			feaFinalizeWebSpeechStop();
		}
	} );

	// ---- A (Tobias 2026-09-06): Peek-through — verlässt der Pointer das FEA, wird das Panel
	// nach ~1,5 s durchscheinend (~22 % Deckkraft), damit der Host die Seite dahinter sieht, ohne
	// den Chat zu schließen; ein Hover aufs Panel (oder Tippen ins Feld) holt es voll zurück.
	var feaPeekTimer = null;
	function feaPeekClear() {
		if ( feaPeekTimer ) { window.clearTimeout( feaPeekTimer ); feaPeekTimer = null; }
		if ( root ) { root.classList.remove( 'wi-fea-peek' ); }
	}
	function feaPeekArm() {
		feaPeekClear();
		feaPeekTimer = window.setTimeout( function () {
			var ae = document.activeElement;
			if ( ae && root && root.contains( ae ) ) { return; } // Host tippt/liest gerade.
			if ( root ) { root.classList.add( 'wi-fea-peek' ); }
		}, 1500 );
	}
	if ( root ) {
		root.addEventListener( 'mouseenter', feaPeekClear );
		root.addEventListener( 'mouseleave', feaPeekArm );
	}

	// ---- C (Tobias 2026-09-06): Change-Ring — nach einem erfolgreichen Write + Reload wird die
	// geänderte Stelle auf der Seite kurz umrandet und in den Viewport geholt. Das JS merkt sich
	// den geänderten Text VOR dem Reload (localStorage pro Webinar) und findet ihn danach wieder.
	function feaRingKey() { return 'wi-fea-ring-' + ( cfg.webinarId || 0 ); }
	function feaRememberChange( text ) {
		if ( feaIsEditor() ) { return; } // Der Backend-Editor zeigt die Änderung selbst.
		text = String( text || '' ).replace( /\s+/g, ' ' ).trim();
		if ( ! text ) { return; }
		try { window.localStorage.setItem( feaRingKey(), JSON.stringify( { text: text.slice( 0, 240 ), ts: Date.now() } ) ); } catch ( e ) { /* ignore */ }
	}
	function feaRingChangedText() {
		if ( feaIsEditor() ) { return; }
		var raw = null;
		try { raw = window.localStorage.getItem( feaRingKey() ); } catch ( e1 ) { return; }
		if ( ! raw ) { return; }
		try { window.localStorage.removeItem( feaRingKey() ); } catch ( e2 ) { /* ignore */ }
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e3 ) { return; }
		var needle = data && data.text ? String( data.text ).replace( /\s+/g, ' ' ).trim().toLowerCase() : '';
		if ( ! needle ) { return; }
		var els = document.querySelectorAll( 'p, h1, h2, h3, h4, h5, h6, li, span, div, a, blockquote, button, strong, em' );
		var best = null, bestLen = 1e9;
		for ( var i = 0; i < els.length; i++ ) {
			var el = els[ i ];
			if ( root && root.contains( el ) ) { continue; } // Nie den Chat selbst ringen.
			var txt = ( el.textContent || '' ).replace( /\s+/g, ' ' ).trim().toLowerCase();
			if ( txt && txt.indexOf( needle ) !== -1 && txt.length < bestLen ) { best = el; bestLen = txt.length; }
		}
		if ( ! best ) { return; }
		if ( ! best.getClientRects || ! best.getClientRects().length ) { return; }
		best.classList.add( 'wi-fea-ring' );
		try { best.scrollIntoView( { behavior: 'smooth', block: 'center' } ); } catch ( e4 ) { /* ignore */ }
	}
	feaRingChangedText();

	// ---- W5: pencil icons on the shortcode outputs (date/time/tz/format, banner image, teaser video) ----
	//
	// The date/time partials (inc/lp/partials/registration_page/live-dates.php, fixed-dates.php,
	// delayed-dates.php, custom-dates.php) and the banner (webinarignition_get_lp_banner →
	// .topArea) / teaser video (.ctaArea) carry no hook to inject admin-only buttons server-side.
	// The pencils are therefore added client-side — which is safe BECAUSE this whole script only
	// loads for logged-in admins on a resolved campaign, so a participant never gets any of it.

	function openWithPrompt( promptText ) {
		openPanel();
		inputEl.value = ( typeof promptText === 'string' ) ? promptText : '';
		inputEl.focus();
	}

	function addPencil( target, promptText, label, onClick ) {
		if ( ! target || target.querySelector( '.wi-fea-pencil' ) ) {
			return;
		}
		target.classList.add( 'wi-fea-has-pencil' );
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'wi-fea-pencil';
		b.setAttribute( 'aria-label', label || 'Edit' );
		b.title = label || 'Edit';
		b.innerHTML = '<span aria-hidden="true">&#9998;</span>';
		b.addEventListener( 'mousedown', function ( ev ) {
			ev.stopPropagation();
		} );
		b.addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			ev.stopPropagation();
			// #VideoWahl (Tobias 2026-09-26): ein optionaler eigener Klick-Pfad — der Video-Stift
			// zeigt dann eine Auswahl-Chips statt des generischen Satzes. Ohne onClick bleibt
			// alles exakt wie bisher.
			if ( typeof onClick === 'function' ) {
				onClick( ev );
				return;
			}
			openWithPrompt( promptText || '' );
		} );
		target.appendChild( b );
	}

	// #VideoWahl (Tobias 2026-09-26): der Stift am Video (.ctaArea) oeffnet nicht mehr den
	// generischen Satz, sondern eine Auswahl mit drei Chips — Animation / Video / Bild. Der Klick
	// schickt die passende Anweisung als Chat-Nachricht (send()); danach verschwinden die Chips
	// wieder. Muster wie renderOptions()/der Zitat-Streifen: eine Chip-Zeile ueber dem Eingabefeld.
	function hideVideoChoiceChips() {
		var row = el( 'wi-fea-video-choice' );
		if ( row && row.parentNode ) {
			row.parentNode.removeChild( row );
		}
	}
	// #VideoWahl (Tobias 2026-09-27): die Video-/Bild-Auswahl ist eine EINFACH-Auswahl
	// (Animation ODER Video ODER Bild) -> Radio-Gruppe mit EINEM "Weiter", gleiche Form wie die
	// gebuendelten Rueckfragen (feaRenderAsk), nur oberhalb des Eingabefelds. Erst "Weiter"
	// sendet; ein einzelner Klick sendet nie (vorher Sofort-Klick-Chips).
	function showVideoChoiceChips() {
		openPanel();
		hideVideoChoiceChips();
		var choices = [
			{ label: cfg.i18n.videoChoiceAnimation || 'Animation', text: cfg.i18n.videoChoiceAskAnimation || 'Animation' },
			{ label: cfg.i18n.videoChoiceVideo || 'Video', text: cfg.i18n.videoChoiceAskVideo || 'Video' },
			{ label: cfg.i18n.videoChoiceImage || 'Image', text: cfg.i18n.videoChoiceAskImage || 'Image' }
		];
		var name = 'wi-fea-video-choice-radio';
		var wrap = document.createElement( 'div' );
		wrap.id = 'wi-fea-video-choice';
		wrap.className = 'wi-fea-ask wi-fea-video-choice';
		var opts = document.createElement( 'div' );
		opts.className = 'wi-fea-ask-options';
		opts.setAttribute( 'role', 'radiogroup' );
		opts.setAttribute( 'aria-label', cfg.i18n.videoChoiceLabel || 'Video' );
		for ( var i = 0; i < choices.length; i++ ) {
			( function ( c, idx ) {
				var inputId = name + '-' + idx;
				var lab = document.createElement( 'label' );
				lab.className = 'wi-fea-ask-option';
				lab.setAttribute( 'for', inputId );
				var inp = document.createElement( 'input' );
				inp.type = 'radio';
				inp.id = inputId;
				inp.name = name;
				inp.value = String( idx );
				lab.appendChild( inp );
				var span = document.createElement( 'span' );
				span.className = 'wi-fea-ask-option-label';
				span.textContent = c.label;
				lab.appendChild( span );
				opts.appendChild( lab );
			} )( choices[ i ], i );
		}
		wrap.appendChild( opts );
		var foot = document.createElement( 'p' );
		foot.className = 'wi-fea-ask-footer';
		var submit = document.createElement( 'button' );
		submit.type = 'button';
		submit.className = 'wi-fea-ask-submit';
		submit.disabled = true;
		submit.textContent = cfg.i18n.askContinue || 'Weiter';
		foot.appendChild( submit );
		wrap.appendChild( foot );
		var inputs = opts.querySelectorAll( 'input[type="radio"]' );
		for ( var k = 0; k < inputs.length; k++ ) {
			inputs[ k ].addEventListener( 'change', function () {
				for ( var n = 0; n < inputs.length; n++ ) {
					var lab2 = inputs[ n ].parentNode;
					if ( lab2 ) { lab2.classList.toggle( 'is-checked', !! inputs[ n ].checked ); }
				}
				submit.disabled = false;
			} );
		}
		submit.addEventListener( 'click', function () {
			if ( submit.disabled ) { return; }
			var picked = null;
			for ( var n = 0; n < inputs.length; n++ ) {
				if ( inputs[ n ].checked ) { picked = choices[ parseInt( inputs[ n ].value, 10 ) ]; }
			}
			if ( ! picked ) { return; }
			hideVideoChoiceChips();
			send( picked.text );
		} );
		var anchor = document.querySelector( '.wi-fea-composer' );
		if ( anchor && anchor.parentNode ) {
			anchor.parentNode.insertBefore( wrap, anchor );
		} else if ( quoteWrap && quoteWrap.parentNode ) {
			quoteWrap.parentNode.insertBefore( wrap, quoteWrap.nextSibling );
		} else {
			panel.appendChild( wrap );
		}
		try {
			wrap.scrollIntoView( { block: 'nearest' } );
		} catch ( e ) { /* ignore */ }
	}

	// #BildPrompt (Tobias 2026-09-26): ein Bleistift an JEDEM Bild der Registrierungsseite
	// (nicht der Chat-UI). Klick oeffnet denselben Bild-im-Prompt-Fluss wie der Klick-Knopf.
	// Das Bild selbst kann keine Kinder tragen -> der Stift sitzt am <body> und wird ueber die
	// Bild-Position (Dokument-Koordinaten) gesetzt; Inline-Farben, weil --wi-fea-brand nur
	// innerhalb von #wi-fea-root definiert ist.
	var imagePencils = [];
	function positionImagePencil( b, imgEl ) {
		try {
			var rect = imgEl.getBoundingClientRect();
			var sx = window.pageXOffset || document.documentElement.scrollLeft || 0;
			var sy = window.pageYOffset || document.documentElement.scrollTop || 0;
			if ( ! rect || ! isFinite( rect.left ) || ! isFinite( rect.top ) || ( rect.width <= 0 && rect.height <= 0 ) ) {
				b.style.display = 'none';
				return;
			}
			b.style.display = 'flex';
			b.style.top = Math.round( rect.top + sy + 4 ) + 'px';
			b.style.left = Math.round( rect.left + sx + rect.width - 30 ) + 'px';
		} catch ( e ) { /* ignore */ }
	}
	// #BildPrompt (Tobias 2026-09-27): der gruene Bild-Stift gehoert NUR auf die Teilnehmer-Flaechen
	// (registration/thankyou/webinar). Admin-Flaechen (overview/editor/settings/console) haben keine
	// Teilnehmer-Bilder — dort wurde der Stift bisher an jedes <img> gehaengt (u. a. ans Plugin-Logo).
	function imagePencilSurfaceOk() {
		var s = String( ( window.wiFea && window.wiFea.surface ) || '' );
		return s === 'registration' || s === 'thankyou' || s === 'webinar';
	}
	// #BildPrompt-Filter (Tobias 2026-09-26): der gruene Bild-Stift gehoert nur an ECHTE
	// Inhalts-Bilder — nicht an 60-px-Icons, wp-image-Badges oder die Info-Pills der Animation.
	// Konservativ: nur ein SICHERES Klein-/Deko-Signal ueberspringt das Bild; unbekannte Masse
	// (0, z. B. noch nicht geladen) fuehren NICHT zum Ueberspringen. Der Video-Stift (.ctaArea),
	// der Datum-/Banner-Stift und das Host-Foto der Animation bleiben unveraendert.
	function isDecorativeImageClass( el ) {
		var cls = String( ( el && el.className ) || '' );
		return /(^|[^a-z0-9])(icon|badge|avatar|logo|emoji|flag)([^a-z0-9]|$)/i.test( cls );
	}
	function isInsideAnimationBadgeArea( el ) {
		var node = el ? el.parentNode : null;
		for ( var depth = 0; node && node.nodeType === 1 && depth < 8; depth++, node = node.parentNode ) {
			var cls = String( node.className || '' );
			if ( /(^|\s)wi-rh-benefits(\s|$)/i.test( cls ) ) { return true; }
			if ( /(^|\s)wi-rh-b[a-z0-9_-]*/i.test( cls ) ) { return true; }
			// "is-active"-Pill: nur wenn der Vorfahre zusaetzlich Pill/Badge ist — nie die
			// is-active Slide (die traegt das Host-Foto, das seinen Stift behaelt).
			if ( /(^|\s)is-active(\s|$)/i.test( cls ) && /pill|badge/i.test( cls ) ) { return true; }
		}
		return false;
	}
	function isContentImagePencilCandidate( imgEl ) {
		if ( ! imgEl ) { return false; }
		if ( isDecorativeImageClass( imgEl ) ) { return false; }
		if ( isInsideAnimationBadgeArea( imgEl ) ) { return false; }
		// #BildPrompt (Tobias 2026-09-27): Plugin-/Asset-Logos NIE — zweiter Gurt neben der
		// Wortgrenzen-Klasse, weil das Plugin-Header-Logo nur `class="welogo"` traegt ('e' vor
		// 'logo', kein Wortgrenzen-Treffer) und im Frontend-Branding/Footer auftauchen kann.
		if ( /(^|[^a-z0-9])welogo([^a-z0-9]|$)/i.test( String( ( imgEl.className ) || '' ) ) ) { return false; }
		// #BildPrompt (Prüfer-Fix MITTEL, 2026-09-27): NUR der ECHTE Plugin-Logo-DATEINAME wird
		// ausgeschlossen — dateinamen-genau (Anfang/Ende), nicht als Teilstring. Sonst verliert ein
		// Kundenbild wie "kiwi-logo-kampagne.png"/"swi-logo.png" faelschlich seinen Stift.
		var wiSrc  = String( ( imgEl.getAttribute && imgEl.getAttribute( 'src' ) ) || '' );
		var wiPath = wiSrc.split( /[?#]/ )[0];
		var wiFile = ( wiPath.split( '/' ).pop() || '' ).toLowerCase();
		if ( /^(?:wi-logo|webinarignition|webinarignition-white-grey)\.(?:png|jpe?g|svg|webp|gif)$/i.test( wiFile ) ) { return false; }
		var cw = imgEl.clientWidth || 0, ch = imgEl.clientHeight || 0;
		if ( cw > 0 && ch > 0 && cw < 80 && ch < 80 ) { return false; }
		var nw = imgEl.naturalWidth || 0, nh = imgEl.naturalHeight || 0;
		if ( nw > 0 && nh > 0 && nw < 80 && nh < 80 ) { return false; }
		return true;
	}
	function addImagePencil( imgEl ) {
		if ( ! imgEl || imgEl.getAttribute( 'data-wi-fea-image-pencil' ) === '1' ) {
			return;
		}
		// #BildPrompt-Filter: nur echte Inhalts-Bilder bekommen den Stift (siehe oben).
		if ( ! isContentImagePencilCandidate( imgEl ) ) {
			return;
		}
		imgEl.setAttribute( 'data-wi-fea-image-pencil', '1' );
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'wi-fea-pencil';
		b.setAttribute( 'aria-label', cfg.i18n.imageAction || 'Image in prompt' );
		b.title = cfg.i18n.imageAction || 'Image in prompt';
		b.innerHTML = '<span aria-hidden="true">&#9998;</span>';
		b.style.position = 'absolute';
		b.style.right = 'auto';
		b.style.backgroundColor = '#1a7f37';
		b.style.color = '#ffffff';
		b.addEventListener( 'mousedown', function ( ev ) {
			ev.stopPropagation();
		} );
		b.addEventListener( 'click', function ( ev ) {
			ev.preventDefault();
			ev.stopPropagation();
			setImagePrompt( feaImageBlockContext( imgEl ) );
		} );
		document.body.appendChild( b );
		positionImagePencil( b, imgEl );
		imagePencils.push( { b: b, img: imgEl } );
	}
	function repositionImagePencils() {
		for ( var k = 0; k < imagePencils.length; k++ ) {
			positionImagePencil( imagePencils[ k ].b, imagePencils[ k ].img );
		}
	}

	function installPencils() {
		var i;
		var dates = document.querySelectorAll( '.eventDate[data-wi-webinar-id]' );
		for ( i = 0; i < dates.length; i++ ) {
			addPencil( dates[ i ], cfg.i18n.pencilDate, cfg.i18n.pencilDate );
		}
		var banners = document.querySelectorAll( '.topArea' );
		for ( i = 0; i < banners.length; i++ ) {
			addPencil( banners[ i ], cfg.i18n.pencilImage, cfg.i18n.pencilImage );
		}
		var videos = document.querySelectorAll( '.ctaArea' );
		for ( i = 0; i < videos.length; i++ ) {
			// #VideoWahl (Tobias 2026-09-26): der Stift am Video zeigt die Auswahl-Chips
			// (Animation / Video / Bild) statt des generischen Satzes.
			addPencil( videos[ i ], cfg.i18n.pencilVideo, cfg.i18n.pencilVideo, showVideoChoiceChips );
		}
		installImagePencils();
		// #BildPrompt-Filter (Prüfer-NIEDRIG): zum DOMContentLoaded-Zeitpunkt sind Bild-Maße oft
		// noch 0 (ungeladen) — nach window.load den Lauf wiederholen und zuvor faelschlich
		// angehaengte Stifte an jetzt erkennbar dekorativen Bildern wieder entfernen.
		window.addEventListener( 'load', function () {
			installImagePencils();
			for ( var k = 0; k < imagePencils.length; k++ ) {
				var rec = imagePencils[ k ];
				if ( rec && rec.img && ! isContentImagePencilCandidate( rec.img ) ) {
					if ( rec.b && rec.b.parentNode ) { rec.b.parentNode.removeChild( rec.b ); }
					try { rec.img.removeAttribute( 'data-wi-fea-image-pencil' ); } catch ( e ) { /* ignore */ }
				}
			}
			repositionImagePencils();
		} );
		window.addEventListener( 'resize', repositionImagePencils );
	}

	// #BildPrompt: alle ECHTEN Inhalts-Bilder der Seite (der Chat selbst ausgenommen); kleine
	// Icons / Badges / Animations-Pills filtert addImagePencil() aus (#BildPrompt-Filter).
	// #BildPrompt (Tobias 2026-09-27): NUR auf Teilnehmer-Flaechen — auf Admin-Flaechen
	// (overview/editor/settings/console) gar nicht erst sammeln (kein Logo-Stift im Header).
	function installImagePencils() {
		if ( ! imagePencilSurfaceOk() ) {
			return;
		}
		var imgs = document.querySelectorAll( 'img' );
		for ( var j = 0; j < imgs.length; j++ ) {
			if ( root && root.contains( imgs[ j ] ) ) {
				continue;
			}
			addImagePencil( imgs[ j ] );
		}
	}

	// ---- W6: speech input — Web Speech API first, local Whisper.js in the browser as fallback ----
	//
	// Mirrors the backend Studio agent (assets/wi-agent-admin.js): Web Speech live when the browser
	// really supports it; otherwise (or when it fails, e.g. Brave ships webkitSpeechRecognition but
	// strips the Google backend) record on the mic and transcribe on-device with Xenova/whisper-base,
	// loaded once and cached in the browser (useBrowserCache). Because this mini-chat runs on the SAME
	// WordPress origin as the backend, the model files the host already downloaded there are reused.

	var micRec = { active: false, mode: '', recognition: null, stream: null, recorder: null, chunks: [], whisper: null, whisperLoading: null, transformers: null, wsFinals: [], wsInterim: '', wsBase: '', wsLastText: '', wsPendingFinish: false, 	wsRestartScheduled: false, wsAutoAudio: null, wsWhisperGen: 0 };

	function appendError( msg ) {
		appendMsg( 'agent', msg || cfg.i18n.error, 'wi-fea-msg--error' );
	}

	function sttNoteEl() {
		return document.getElementById( 'wi-fea-stt-note' );
	}

	function sttNote( text ) {
		var n = sttNoteEl();
		if ( ! n ) {
			return;
		}
		if ( text ) {
			n.textContent = text;
			n.hidden = false;
		} else {
			n.textContent = '';
			n.hidden = true;
		}
	}

	function getSpeechRecognitionCtor() {
		return window.SpeechRecognition || window.webkitSpeechRecognition || null;
	}

	function setMicRecording( on ) {
		if ( ! micBtn ) {
			return;
		}
		micBtn.classList.toggle( 'is-recording', !! on );
		micBtn.setAttribute( 'aria-label', on ? ( cfg.i18n.micStop || 'Stop' ) : ( cfg.i18n.micStart || 'Speak' ) );
	}

	function putTranscriptIntoInput( text ) {
		sttNote( '' );
		var t = ( text || '' ).replace( /^\s+|\s+$/g, '' );
		if ( t === '' ) {
			return;
		}
		var existing = inputEl.value.replace( /^\s+|\s+$/g, '' );
		inputEl.value = existing ? existing + ' ' + t : t;
		inputEl.focus();
	}

	// ---- Live-Diktat (Web Speech): kontinuierlich statt Einmal-Erkennung ----
	//
	// Das Mikro soll bei kurzen Sprechpausen dranbleiben (Tobias: "wenn ich kurz Luft hole, hört
	// schon wieder auf zu nehmen"): continuous=true + Auto-Restart nach onend halten die Erkennung
	// über Pausen hinweg am Leben, Finals/Interim wachsen live ins Feld — wie der Studio-Agent
	// (assets/wi-agent-admin.js). Der Abschluss schreibt NIE ins Feld: der Text steht längst live
	// dort, und so kann kein asynchroner Nachzügler ein nach send() geleertes Feld wieder befüllen.

	function feaJoinDictation( base, text ) {
		base = ( base || '' ).replace( /\s+$/, '' );
		text = ( text || '' ).trim();
		if ( ! base ) { return text; }
		if ( ! text ) { return base; }
		return base + ' ' + text;
	}

	function feaGetWebSpeechLiveText() {
		var text = ( micRec.wsFinals || [] ).join( ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( micRec.wsInterim ) {
			text = text ? ( text + ' ' + micRec.wsInterim ) : micRec.wsInterim;
		}
		return ( text || '' ).replace( /\s+/g, ' ' ).trim();
	}

	// Schreibt nur, solange das Feld noch exakt dem entspricht, was wir zuletzt hineingeschrieben
	// haben (wsLastText) — greift der Host mit eigener Eingabe dazwischen, stoppt das Diktat sofort,
	// statt seine Tipp-Eingabe mit einem veralteten Diktat-Puffer zu überschreiben.
	function feaUpdateWebSpeechLive() {
		if ( micRec.mode !== 'webspeech' || ! micRec.active ) {
			return;
		}
		if ( inputEl.value !== micRec.wsLastText ) {
			feaFinalizeWebSpeechStop();
			return;
		}
		var text = feaGetWebSpeechLiveText();
		if ( ! text ) { return; }
		var joined = feaJoinDictation( micRec.wsBase, text );
		inputEl.value = joined;
		micRec.wsLastText = joined;
	}

	// Gemeinsamer Abschluss (Stop-Klick, Feld-Übernahme, onend): räumt den Zustand auf und schreibt
	// NICHT direkt ins Feld — der Text steht schon live dort. Nur wenn das Feld noch exakt unserem
	// letzten Stand entspricht, wird Leerraum getrimmt.
	//
	// #sprachwechsel (Tobias 2026-09-14): Kauderwelsch (Web Speech hat in der falschen Basissprache
	// gehoert) wird jetzt automatisch geheilt:
	//   1. Text an die KI -> welche Sprache wurde WIRKLICH gesprochen?
	//   2. Andere Sprache erkannt: als Eingabesprache setzen + Hinweis + das Schatten-Audio an
	//      Whisper geben, damit der KORRIGIERTE Text sofort im Feld steht (kein zweites Sprechen).
	//   3. Keine klare Sprache: Whisper-Auto-Erkennung als zweite Stufe.
	// Whisper laeuft also NIE blind nach jedem Diktat (das war der Freeze) — nur ueber diese Entscheidung.
	function feaFinishWebSpeech() {
		var newSpeech = feaGetWebSpeechLiveText();
		var takeover = ( inputEl.value !== micRec.wsLastText );
		var audioCapture = feaStopAutoAudioCapture();
		var whisperGen = micRec.wsWhisperGen;
		var raw = ( newSpeech || '' ).trim();
		var clean = raw ? sanitizeWhisperTranscript( raw ) : '';
		var looksUnclear = raw.length >= 15 && clean.length <= Math.max( 2, Math.floor( raw.length * 0.4 ) );
		var currentLang = normalizeFeaSpeechLang( nearestFeaSpeechLang( feaHostSpeechLangGuess() ) ).split( '-' )[ 0 ];
		if ( inputEl.value === micRec.wsLastText ) {
			var trimmed = inputEl.value.replace( /^\s+|\s+$/g, '' );
			if ( trimmed !== inputEl.value ) {
				inputEl.value = trimmed;
			}
		}
		micRec.wsBase = '';
		micRec.wsFinals = [];
		micRec.wsInterim = '';
		micRec.wsPendingFinish = false;
		micRec.wsRestartScheduled = false;
		// Keep the settled field value as the baseline a later edit checks against — a human who
		// takes the field over after this point must never be overwritten.
		micRec.wsLastText = inputEl.value;
		micRec.recognition = null;
		micRec.active = false;
		micRec.mode = '';
		setMicRecording( false );
		sttNote( '' );
		inputEl.focus();

		if ( takeover || ! looksUnclear ) {
			return;
		}

		// Kauderwelsch: erst die Sprache bestimmen, dann ggf. den Text korrigieren.
		sttNote( cfg.i18n.micTranscribing || '' );
		feaDetectLanguage( raw ).then( function ( lang ) {
			if ( whisperGen !== micRec.wsWhisperGen ) {
				return;
			}
			var changed = !! ( lang && lang !== currentLang );
			if ( changed ) {
				feaSetManualLang( lang );
			}
			audioCapture.then( function ( blob ) {
				if ( whisperGen !== micRec.wsWhisperGen ) {
					return;
				}
				if ( ! blob || ! blob.size ) {
					feaAfterLangHeal( changed, lang );
					return;
				}
				transcribeBlob( blob ).then( function ( text ) {
					text = sanitizeWhisperTranscript( ( text || '' ).toString().trim() );
					if ( text && ! isLikelySilenceHallucination( text ) && inputEl.value === micRec.wsLastText ) {
						inputEl.value = text;
						micRec.wsLastText = text;
					}
					feaAfterLangHeal( changed, lang );
				} ).catch( function () {
					feaAfterLangHeal( changed, lang );
				} );
			} );
		} );
	}

	// Ergebnis der Sprach-Heilung sichtbar machen (nur wenn der Text NICHT schon korrigiert wurde).
	function feaAfterLangHeal( changed, lang ) {
		if ( changed && lang ) {
			sttNote( feaTemplate( cfg.i18n.micLangDetected || 'Set to %s — speak again and it will be better.', feaMicLangLabel( lang ) ) );
			return;
		}
		feaOfferMicLangSwitch();
	}

	function feaTemplate( tpl, value ) {
		return String( tpl || '' ).replace( '%s', value );
	}

	// Der lesbare Name aus dem eigenen Menue ("DE — Deutsch" -> "Deutsch"), sonst der Code.
	function feaMicLangLabel( code ) {
		var menu = feaMicMenuEl();
		if ( ! menu || ! code ) {
			return String( code || '' ).toUpperCase();
		}
		var btn = menu.querySelector( '.wi-fea-mic-menu__lang[data-lang="' + String( code ).replace( /"/g, '' ) + '"]' );
		if ( ! btn ) {
			return String( code ).toUpperCase();
		}
		var txt = ( btn.textContent || '' ).trim();
		var idx = txt.indexOf( '—' );
		return ( idx !== -1 ) ? txt.slice( idx + 1 ).trim() : txt;
	}

	function feaSetManualLang( code ) {
		try { localStorage.setItem( FEA_MIC_LANG_KEY, String( code || '' ) ); } catch ( e ) { /* ignore */ }
		feaMicCheckmarks();
	}

	// Leichte Sprach-Erkennung aus dem diktierten Text (Server -> Relay, ~10 Tokens, günstigstes
	// Modell). Faellt die Antwort aus, ist der Code leer und wir zeigen einfach das Sprachmenue.
	function feaDetectLanguage( text ) {
		var t = ( text || '' ).trim();
		if ( ! t ) {
			return Promise.resolve( '' );
		}
		return fetch( apiUrl( '/detect-language' ), {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'Accept': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			credentials: 'same-origin',
			body: JSON.stringify( { text: t } )
		} ).then( function ( r ) {
			return r.text().then( function ( body ) {
				var d = null;
				try { d = body ? JSON.parse( body ) : null; } catch ( e ) { d = null; }
				return ( d && d.ok && d.lang ) ? String( d.lang ) : '';
			} );
		} ).catch( function () { return ''; } );
	}

	// Stopp mit 450-ms-Grace: rec.stop() löst onend aus, das in dieser Zeit das letzte Final noch
	// mitnimmt. Feuert onend nicht (Erkennung war schon zu Ende), räumt der Timeout auf. active
	// bleibt während der Grace an, damit ein nach stop() eintreffendes letztes Final noch live ins
	// Feld geschrieben wird — der Feld==wsLastText-Guard schützt dabei jede fremde Eingabe; nur
	// der Button geht sofort zurück.
	function feaFinalizeWebSpeechStop() {
		setMicRecording( false );
		var rec = micRec.recognition;
		if ( ! rec ) {
			feaFinishWebSpeech();
			return;
		}
		micRec.wsPendingFinish = true;
		try { rec.stop(); } catch ( e ) { /* ignore */ }
		window.setTimeout( function () {
			if ( micRec.wsPendingFinish ) {
				micRec.wsPendingFinish = false;
				micRec.recognition = null;
				feaFinishWebSpeech();
			}
		}, 450 );
	}

	function micErrorMessage( code ) {
		if ( 'not-allowed' === code || 'PermissionDeniedError' === code || 'NotAllowedError' === code ) {
			return cfg.i18n.micDenied || cfg.i18n.micFailed;
		}
		if ( 'no-speech' === code ) {
			return cfg.i18n.micNoSpeech || cfg.i18n.micFailed;
		}
		if ( 'audio-capture' === code || 'NotFoundError' === code ) {
			return cfg.i18n.micNoMic || cfg.i18n.micFailed;
		}
		if ( 'NotSupportedError' === code ) {
			return cfg.i18n.micNoSupport || cfg.i18n.micFailed;
		}
		return cfg.i18n.micFailed;
	}

	// Web Speech is expiring: a single network hiccup used to disable it for the whole tab session.
	// Block it for a short TTL instead, so the record-then-Whisper fallback is used, and a fresh
	// page load always gets one more try (same shape as wi-agent-admin.js isWebSpeechBlocked()).
	var WS_BLOCK_KEY = 'wi-fea-ws-block';
	var WS_BLOCK_TTL_MS = 10 * 60 * 1000;
	function isWebSpeechBlocked() {
		try {
			var raw = sessionStorage.getItem( WS_BLOCK_KEY );
			if ( ! raw ) { return false; }
			if ( '1' === raw ) { sessionStorage.removeItem( WS_BLOCK_KEY ); return false; }
			var ts = parseInt( raw, 10 );
			if ( ! ts || ( Date.now() - ts ) > WS_BLOCK_TTL_MS ) {
				sessionStorage.removeItem( WS_BLOCK_KEY );
				return false;
			}
			return true;
		} catch ( e ) { /* ignore */ }
		return false;
	}
	function markWebSpeechBlocked() {
		try { sessionStorage.setItem( WS_BLOCK_KEY, String( Date.now() ) ); } catch ( e ) { /* ignore */ }
	}

	// Option A (Tobias 2026-09-10): the live recognizer must listen in the HOST's own language,
	// and when that differs from the WEBINAR language the final result is re-checked once with
	// the language-agnostic Whisper auto-detect. Mirrors the backend Studio agent
	// (assets/wi-agent-admin.js) — same map, same rules, `fea`-prefixed to avoid collisions.
	//
	// The browser's speech recognizer only ever listens in ONE language at a time — whatever tag
	// it is given here. A bare "es" is not a language it reliably matches, so it silently falls
	// back to the browser/OS default. Region tags fix that; nearestFeaSpeechLang() folds a code
	// the map has no exact entry for onto the closest one it does (or English, never a guess).
	var WI_FEA_SPEECH_LANG_REGIONS = {
		en: 'en-US', de: 'de-DE', es: 'es-ES', fr: 'fr-FR', it: 'it-IT', pt: 'pt-PT',
		nl: 'nl-NL', pl: 'pl-PL', ru: 'ru-RU', uk: 'uk-UA', tr: 'tr-TR', ja: 'ja-JP',
		zh: 'zh-CN', ko: 'ko-KR', ar: 'ar-SA', hi: 'hi-IN', sv: 'sv-SE', da: 'da-DK',
		no: 'no-NO', nb: 'nb-NO', fi: 'fi-FI', cs: 'cs-CZ', hu: 'hu-HU', ro: 'ro-RO',
		el: 'el-GR', he: 'he-IL', id: 'id-ID', vi: 'vi-VN', th: 'th-TH', bg: 'bg-BG',
		hr: 'hr-HR', sk: 'sk-SK', ca: 'ca-ES', af: 'af-ZA', ur: 'ur-PK'
	};
	var WI_FEA_SPEECH_LANG_RELATIVES = {
		gsw: 'de', lb: 'de', bar: 'de', // Swiss German, Luxembourgish, Bavarian
		gl: 'pt', // Galician
		oc: 'fr', // Occitan
		co: 'it', sc: 'it', // Corsican, Sardinian
		sco: 'en', // Scots
		ms: 'id', // Malay -> Indonesian (mutually intelligible)
		sr: 'hr', sl: 'hr' // Serbian, Slovenian -> Croatian (closest South Slavic we have)
	};
	function normalizeFeaSpeechLang( raw ) {
		var lang = ( raw || '' ).toString().trim().replace( '_', '-' );
		if ( ! lang ) {
			return 'en-US';
		}
		var lower = lang.toLowerCase();
		// Already has a region (e.g. "es-MX", "pt-BR") — respect it as given, only fix casing.
		if ( lower.indexOf( '-' ) > 0 ) {
			var parts = lang.split( '-' );
			return parts[ 0 ].toLowerCase() + '-' + parts[ 1 ].toUpperCase();
		}
		if ( WI_FEA_SPEECH_LANG_REGIONS[ lower ] ) {
			return WI_FEA_SPEECH_LANG_REGIONS[ lower ];
		}
		return lang;
	}
	function nearestFeaSpeechLang( raw ) {
		var base = ( raw || '' ).toString().trim().toLowerCase().split( /[-_]/ )[ 0 ];
		if ( ! base ) {
			return 'en';
		}
		if ( WI_FEA_SPEECH_LANG_REGIONS[ base ] ) {
			return base;
		}
		if ( WI_FEA_SPEECH_LANG_RELATIVES[ base ] ) {
			return WI_FEA_SPEECH_LANG_RELATIVES[ base ];
		}
		return 'en';
	}

	// Die Sprechsprache des Hosts: ein manuell gewaehlter Eintrag im Mini-Sprachmenue gewinnt
	// immer (wie im Studio). Sonst die WP-User-Sprache, wenn sie von der Seite abweicht; sonst die
	// Browser-/OS-Sprache. Die Webinar-Sprache spielt hier bewusst KEINE Rolle mehr — sie ist
	// Inhalt (Zielsprache), nicht Erkennungssprache (Tobias 2026-09-14).
	function feaHostSpeechLangGuess() {
		var manual = feaMicManualCode();
		if ( manual ) {
			return manual;
		}
		if ( cfg.userLang && cfg.siteLang && cfg.userLang !== cfg.siteLang ) {
			return cfg.userLang;
		}
		return navigator.language || ( document.documentElement && document.documentElement.lang ) || 'en-US';
	}

	// FIX 3: the webinar language may arrive as a NAME ("Deutsch", "German") rather than a
	// BCP-47 code; nearestFeaSpeechLang() would fold that to "en" and yield a false mismatch.
	// Fold names to codes first, leave anything already code-shaped unchanged.
	function feaSpeechLangCode( raw ) {
		var s = ( raw || '' ).toString().trim().toLowerCase().replace( /_/g, '-' );
		if ( ! s ) { return ''; }
		if ( /^[a-z]{2,3}(-[a-z0-9]{2,8})?$/.test( s ) ) { return s; }
		var names = {
			'german': 'de', 'deutsch': 'de', 'english': 'en', 'englisch': 'en',
			'spanish': 'es', 'spanisch': 'es', 'french': 'fr', 'französisch': 'fr', 'franzoesisch': 'fr',
			'italian': 'it', 'italienisch': 'it', 'portuguese': 'pt', 'portugiesisch': 'pt',
			'dutch': 'nl', 'niederländisch': 'nl', 'niederlaendisch': 'nl', 'polish': 'pl', 'polnisch': 'pl',
			'russian': 'ru', 'russisch': 'ru', 'ukrainian': 'uk', 'ukrainisch': 'uk',
			'turkish': 'tr', 'türkisch': 'tr', 'tuerkisch': 'tr', 'japanese': 'ja', 'japanisch': 'ja',
			'chinese': 'zh', 'chinesisch': 'zh', 'korean': 'ko', 'koreanisch': 'ko',
			'arabic': 'ar', 'arabisch': 'ar', 'hindi': 'hi', 'swedish': 'sv', 'schwedisch': 'sv',
			'danish': 'da', 'dänisch': 'da', 'daenisch': 'da', 'norwegian': 'no', 'norwegisch': 'no',
			'finnish': 'fi', 'finnisch': 'fi', 'czech': 'cs', 'tschechisch': 'cs',
			'hungarian': 'hu', 'ungarisch': 'hu', 'romanian': 'ro', 'rumänisch': 'ro', 'rumaenisch': 'ro',
			'greek': 'el', 'griechisch': 'el', 'hebrew': 'he', 'hebräisch': 'he', 'hebraeisch': 'he',
			'indonesian': 'id', 'indonesisch': 'id', 'vietnamese': 'vi', 'vietnamesisch': 'vi',
			'thai': 'th', 'thailändisch': 'th', 'thailaendisch': 'th', 'bulgarian': 'bg', 'bulgarisch': 'bg',
			'croatian': 'hr', 'kroatisch': 'hr', 'slovak': 'sk', 'slowakisch': 'sk',
			'catalan': 'ca', 'katalanisch': 'ca', 'afrikaans': 'af', 'urdu': 'ur'
		};
		return names[ s ] || '';
	}

	// The webinar/participant language as a normalized speech tag, or '' when not known yet.
	function feaWebinarSpeechLang() {
		var code = feaSpeechLangCode( cfg.webinarLang );
		return code ? normalizeFeaSpeechLang( nearestFeaSpeechLang( code ) ) : '';
	}

	// ---- Mini-Sprachmenue (Tobias 2026-09-14): dieselbe Idee wie im Studio, nur schlanker ----
	// Der Host waehlt seine Sprechsprache mit einem Klick; die Wahl bleibt im Browser gespeichert.
	// Genau die Wahl, die das Diktat braucht, wenn Web Speech in der falschen Sprache hoert
	// ("Kauderwelsch"). Es gibt KEINEN automatischen zweiten Erkennungslauf mehr — die alte
	// feaSpeechLangMismatch()-Logik (Host- vs. Webinar-Sprache) ist als Trigger ENTFERNT, weil
	// die Webinar-Sprache hier nichts zu suchen hat.
	var FEA_MIC_LANG_KEY = 'wi_fea_mic_lang';
	function feaMicManualCode() {
		try {
			return ( localStorage.getItem( FEA_MIC_LANG_KEY ) || '' ).trim();
		} catch ( e ) {
			return '';
		}
	}
	function feaMicMenuEl() {
		return el( 'wi-fea-mic-menu' );
	}
	function feaMicCheckmarks() {
		var menu = feaMicMenuEl();
		if ( ! menu ) {
			return;
		}
		var current = feaMicManualCode();
		var buttons = menu.querySelectorAll( '.wi-fea-mic-menu__lang' );
		for ( var i = 0; i < buttons.length; i++ ) {
			var code = buttons[ i ].getAttribute( 'data-lang' ) || '';
			buttons[ i ].classList.toggle( 'is-active', code === current );
		}
	}
	function feaMicOpen( open ) {
		var menu = feaMicMenuEl();
		var caret = el( 'wi-fea-mic-caret' );
		if ( ! menu ) {
			return;
		}
		menu.hidden = ! open;
		if ( caret ) {
			caret.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
		if ( open ) {
			feaMicCheckmarks();
		}
	}
	// Kauderwelsch erkannt: kurze Statuszeile + das Sprachmenue oeffnen, damit der Host in einem
	// Klick die richtige Sprache waehlt. Kein stiller Nachlauf, keine zweite Erkennung.
	function feaOfferMicLangSwitch() {
		sttNote( cfg.i18n.micUnclearSpeech || cfg.i18n.micTranscribing || '' );
		feaMicOpen( true );
	}
	// S3 (Plan spracheingabe.md, §5a): VOR dem Klick sagen, was hier geht. Der Mini-Agent hat
	// keinen Methodenwaehler — er nimmt live, sonst die Aufnahme. Darum sagt der Knopf selbst,
	// welche Methode jetzt traegt, und nennt bei einer Sperre Grund und Handgriff aus derselben
	// Quelle wie das Studio (wiVoice.guide() + cfg.voiceHints). Fehlt das Modul, bleibt alles
	// wie bisher, statt zu raten.
	function feaVoiceHintText( cause ) {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.hint || ! cause ) {
			return '';
		}
		return voice.hint( cause, ( cfg && cfg.voiceHints ) ? cfg.voiceHints : {} );
	}
	function feaVoiceSetButtonGated( btn, gated, hint ) {
		if ( ! btn ) {
			return;
		}
		if ( ! btn.getAttribute( 'data-wi-voice-title' ) ) {
			btn.setAttribute( 'data-wi-voice-title', btn.getAttribute( 'title' ) || '' );
		}
		btn.disabled = !! gated;
		if ( gated && hint ) {
			btn.setAttribute( 'title', hint );
		} else {
			var own = btn.getAttribute( 'data-wi-voice-title' );
			if ( own ) { btn.setAttribute( 'title', own ); }
		}
	}
	function feaApplyVoiceGuide() {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.guide ) {
			return;
		}
		voice.guide().then( function ( guide ) {
			var hint = feaVoiceHintText( guide.cause );
			var usable = guide.live || guide.record;
			var speakBtn = el( 'wi-fea-src-speak' );
			feaVoiceSetButtonGated( micBtn, ! usable, hint );
			feaVoiceSetButtonGated( speakBtn, ! usable, hint );
			if ( ! usable ) {
				if ( micBtn ) { micBtn.setAttribute( 'aria-label', hint || ( cfg.i18n.micStart || 'Speak' ) ); }
				if ( hint ) { sttNote( hint ); }
				return;
			}
			// Nur die Aufnahme traegt: das steht vor dem Klick da, nicht erst nach dem Start.
			if ( ! guide.live && hint ) {
				if ( micBtn ) { micBtn.setAttribute( 'title', hint ); }
				sttNote( hint );
			}
		} );
	}
	function initMicMenu() {
		var caret = el( 'wi-fea-mic-caret' );
		var menu = feaMicMenuEl();
		if ( caret ) {
			caret.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				feaMicOpen( menu ? menu.hidden : false );
			} );
		}
		if ( menu ) {
			menu.addEventListener( 'click', function ( ev ) {
				var btn = ev.target && ev.target.closest ? ev.target.closest( '.wi-fea-mic-menu__lang' ) : null;
				if ( ! btn ) {
					return;
				}
				ev.preventDefault();
				try {
					var code = btn.getAttribute( 'data-lang' ) || '';
					if ( code ) { localStorage.setItem( FEA_MIC_LANG_KEY, code ); }
					else { localStorage.removeItem( FEA_MIC_LANG_KEY ); }
				} catch ( e ) { /* private browsing */ }
				feaMicOpen( false );
			} );
			document.addEventListener( 'click', function ( ev ) {
				if ( menu.hidden ) {
					return;
				}
				var wrap = el( 'wi-fea-mic-wrap' );
				if ( wrap && wrap.contains( ev.target ) ) {
					return;
				}
				feaMicOpen( false );
			} );
		}
		feaMicCheckmarks();
		feaApplyVoiceGuide();
	}

	// Option A (Tobias 2026-09-10): shadow audio capture, mirrored from the backend Studio agent
	// (wiStartAutoAudioCapture). Web Speech only ever returns text, never audio — so a second,
	// independent MediaRecorder runs quietly alongside every dictation (its own getUserMedia
	// stream, nothing shown in the UI). Recording itself costs nothing; finishWebSpeech() decides
	// whether the audio is ever sent to Whisper. Two concurrent mic consumers in one tab is
	// ordinary browser behavior (this plugin's own record-then-Whisper mode already does it).
	function feaStartAutoAudioCapture() {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined' ) {
			micRec.wsAutoAudio = null;
			return;
		}
		navigator.mediaDevices.getUserMedia( { audio: true } ).then( function ( stream ) {
			// Racing the human: dictation may already have stopped (or restarted) by the time
			// permission resolves. Only keep this stream if it is still the ONE capture this
			// turn expects — anything else means it arrived too late to be useful.
			if ( micRec.wsAutoAudio !== 'pending' ) {
				stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e ) { /* ignore */ } } );
				return;
			}
			var chunks = [];
			var mime = '';
			var mimeCandidates = [ 'audio/webm;codecs=opus', 'audio/webm', 'audio/mp4' ];
			for ( var mi = 0; mi < mimeCandidates.length; mi++ ) {
				if ( MediaRecorder.isTypeSupported( mimeCandidates[ mi ] ) ) { mime = mimeCandidates[ mi ]; break; }
			}
			var rec;
			try {
				rec = mime ? new MediaRecorder( stream, { mimeType: mime } ) : new MediaRecorder( stream );
			} catch ( e2 ) {
				stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e3 ) { /* ignore */ } } );
				micRec.wsAutoAudio = null;
				return;
			}
			rec.ondataavailable = function ( ev ) {
				if ( ev.data && ev.data.size > 0 ) { chunks.push( ev.data ); }
			};
			micRec.wsAutoAudio = { stream: stream, recorder: rec, chunks: chunks, mime: mime || 'audio/webm' };
			try { rec.start( 250 ); } catch ( e4 ) { /* ignore — capture just stays empty */ }
		} ).catch( function () {
			// Denied / unavailable — Auto simply falls back to the plain live result, same as
			// before this feature existed. Never blocks dictation itself.
			micRec.wsAutoAudio = null;
		} );
	}

	// Stops the shadow capture and returns its Blob (or null). Always releases the mic stream,
	// whether the caller wants the audio or not (called from every exit path of a WS turn).
	function feaStopAutoAudioCapture() {
		var cap = micRec.wsAutoAudio;
		micRec.wsAutoAudio = null;
		if ( ! cap || 'pending' === cap ) {
			return Promise.resolve( null );
		}
		return new Promise( function ( resolve ) {
			cap.recorder.onstop = function () {
				cap.stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e ) { /* ignore */ } } );
				var blob = cap.chunks.length ? new Blob( cap.chunks, { type: cap.mime } ) : null;
				resolve( blob );
			};
			try {
				if ( cap.recorder.state !== 'inactive' ) { cap.recorder.stop(); }
				else { cap.recorder.onstop(); }
			} catch ( e ) {
				cap.stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e2 ) { /* ignore */ } } );
				resolve( null );
			}
		} );
	}

	function startWebSpeech() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor ) {
			return false;
		}
		micRec.active = true;
		micRec.mode = 'webspeech';
		setMicRecording( true );
		// Vorhandener Feldinhalt (getippt oder früher diktiert) wird zur Basis — das Diktat hängt
		// an, statt beim ersten erkannten Wort alles zu löschen.
		micRec.wsBase = inputEl.value || '';
		micRec.wsFinals = [];
		micRec.wsInterim = '';
		micRec.wsLastText = micRec.wsBase;
		micRec.wsPendingFinish = false;
		micRec.wsRestartScheduled = false;
		// #sprachwechsel (Tobias 2026-09-14): Das Schatten-Audio laeuft wieder mit (nur eine stille
		// Aufnahme, keine Rechnung). Es wird aber NUR ausgewertet, wenn der Text unklar ist und die
		// Sprach-Erkennung es verlangt — nicht mehr bei jedem Diktat.
		micRec.wsAutoAudio = 'pending';
		micRec.wsWhisperGen++;
		feaStartAutoAudioCapture();
		if ( ! startWebSpeechRecognition() ) {
			// Ctor exists but start() throws (no usable backend): same treatment as the network error.
			micRec.recognition = null;
			micRec.mode = '';
			// active stays true and startRecorder() immediately flips mode to 'recorder-starting',
			// so the button never flickers back to normal and a rapid second click during the async
			// getUserMedia hand-off is absorbed (no second recorder, no leaked first mic stream).
			markWebSpeechBlocked();
			sttNote( cfg.i18n.micBraveFallback || cfg.i18n.micNoSupport || cfg.i18n.micFailed );
			// Release the shadow capture before the recorder takes the mic — never leak a stream.
			feaStopAutoAudioCapture();
			startRecorder();
			return true;
		}
		return true;
	}

	function startWebSpeechRecognition() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor || micRec.mode !== 'webspeech' ) {
			return false;
		}
		var rec = new Ctor();
		micRec.recognition = rec;
		var lang = normalizeFeaSpeechLang( nearestFeaSpeechLang( feaHostSpeechLangGuess() ) );
		try { rec.lang = lang; } catch ( e ) { /* ignore */ }
		rec.continuous = true;
		rec.interimResults = true;
		rec.maxAlternatives = 1;
		rec.onresult = function ( ev ) {
			var interim = '';
			var i;
			for ( i = ev.resultIndex; i < ev.results.length; i++ ) {
				if ( ev.results[ i ].isFinal && ev.results[ i ][ 0 ] && ev.results[ i ][ 0 ].transcript ) {
					micRec.wsFinals.push( ( ev.results[ i ][ 0 ].transcript || '' ).replace( /\s+/g, ' ' ).trim() );
				} else if ( ev.results[ i ][ 0 ] && ev.results[ i ][ 0 ].transcript ) {
					interim += ev.results[ i ][ 0 ].transcript;
				}
			}
			micRec.wsInterim = interim;
			feaUpdateWebSpeechLive();
		};
		rec.onerror = function ( ev ) {
			var code = ( ev && ev.error ) ? ev.error : '';
			if ( 'aborted' === code ) {
				return;
			}
			// Brave/Chrome ship webkitSpeechRecognition but strip the Google speech backend, so live
			// dictation always dies with a network / service-not-allowed error. Ist schon Diktat-Text
			// live im Feld, wird sauber abgeschlossen (der Text bleibt stehen); sonst Web Speech kurz
			// blocken und auf die Whisper-Aufnahme fallen, damit der Host nicht hängenbleibt.
			if ( 'network' === code || 'service-not-allowed' === code ) {
				if ( micRec.wsLastText !== micRec.wsBase || micRec.wsFinals.length || micRec.wsInterim ) {
					feaFinishWebSpeech();
					return;
				}
				micRec.recognition = null;
				micRec.mode = '';
				// active stays true and startRecorder() immediately flips mode to 'recorder-starting',
				// so the button never flickers back to normal and a rapid second click during the async
				// getUserMedia hand-off is absorbed (no second recorder, no leaked first mic stream).
				markWebSpeechBlocked();
				sttNote( cfg.i18n.micBraveFallback || cfg.i18n.micNoSupport || cfg.i18n.micFailed );
				// Release the shadow capture before the recorder takes the mic — never leak a stream.
				feaStopAutoAudioCapture();
				// #vorladen: das Whisper-Modell jetzt schon im Hintergrund holen (kein Warten nach Stopp).
				preloadBrowserWhisper();
				startRecorder();
				return;
			}
			if ( micRec.recognition === rec ) {
				micRec.recognition = null;
				micRec.active = false;
				micRec.mode = '';
				setMicRecording( false );
				// This turn ends here (no feaFinishWebSpeech): release the shadow mic too.
				feaStopAutoAudioCapture();
				appendError( micErrorMessage( code ) );
			}
		};
		rec.onend = function () {
			if ( micRec.wsPendingFinish && micRec.recognition === rec ) {
				micRec.wsPendingFinish = false;
				micRec.recognition = null;
				feaFinishWebSpeech();
				return;
			}
			if ( micRec.active && micRec.mode === 'webspeech' && micRec.recognition === rec ) {
				// Kurze Sprechpausen beenden die Erkennung browser-seitig — damit das Mikro dran
				// bleibt, wird nach 200 ms mit einem FRISCHEN Recognition-Objekt neu gestartet
				// (rec.start() auf dem beendeten Objekt würde InvalidStateError werfen). Finals/
				// Interim leben auf micRec, nichts geht verloren. Bis 3 Versuche, sonst sauber
				// abschließen statt hängenzubleiben.
				if ( ! micRec.wsRestartScheduled ) {
					micRec.wsRestartScheduled = true;
					window.setTimeout( function () {
						micRec.wsRestartScheduled = false;
						if ( micRec.active && micRec.mode === 'webspeech' ) {
							micRec.recognition = null;
							var restartAttempts = 0;
							var doRestart = function () {
								restartAttempts++;
								if ( ! micRec.active || micRec.mode !== 'webspeech' ) {
									return;
								}
								if ( startWebSpeechRecognition() ) {
									return;
								}
								if ( restartAttempts < 3 ) {
									window.setTimeout( doRestart, restartAttempts === 1 ? 300 : 600 );
								} else {
									console.warn( '[wi-fea] webspeech restart failed after ' + restartAttempts + ' attempts' );
									feaFinalizeWebSpeechStop();
								}
							};
							doRestart();
						}
					}, 200 );
				}
				return;
			}
			if ( micRec.active && micRec.mode === 'webspeech' ) {
				return;
			}
			if ( micRec.recognition === rec ) {
				feaFinishWebSpeech();
			}
		};
		try {
			rec.start();
		} catch ( e ) {
			micRec.recognition = null;
			return false;
		}
		return true;
	}

	function fileExtForMime( mime ) {
		mime = ( mime || '' ).toLowerCase();
		if ( mime.indexOf( 'mp4' ) !== -1 ) {
			return 'mp4';
		}
		if ( mime.indexOf( 'mpeg' ) !== -1 || mime.indexOf( 'mp3' ) !== -1 ) {
			return 'mp3';
		}
		if ( mime.indexOf( 'aac' ) !== -1 ) {
			return 'aac';
		}
		return 'webm';
	}

	function transcribeBlobServer( blob ) {
		var fd = new FormData();
		fd.append( 'audio', blob, 'speak.' + fileExtForMime( blob.type ) );
		return fetch( apiUrl( '/transcribe' ), {
			method: 'POST',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' },
			credentials: 'same-origin',
			body: fd
		} ).then( function ( r ) {
			return r.text().then( function ( text ) {
				var data = null;
				try {
					data = text ? JSON.parse( text ) : null;
				} catch ( e ) {
					data = null;
				}
				if ( r.status === 501 ) {
					// No server speech key + no browser recognizer: honest fallback, ask to type.
					return { skip: true };
				}
				if ( ! r.ok ) {
					var msg = ( data && data.message ) ? data.message : cfg.i18n.micFailed;
					throw new Error( msg );
				}
				return { text: ( data && data.text ) ? data.text : '' };
			} );
		} );
	}

	function pickRecorderMime() {
		var cands = [ 'audio/webm', 'audio/mp4', 'audio/ogg', 'audio/mpeg' ];
		for ( var i = 0; i < cands.length; i++ ) {
			if ( typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported( cands[ i ] ) ) {
				return cands[ i ];
			}
		}
		return '';
	}

	// ---- on-device Whisper helpers (ported 1:1 from the backend Studio agent) ----

	var MIC_SPEECH_TRIM_THRESHOLD = 0.016;

	function normalizeWhisperToken( word ) {
		return ( word || '' ).toString().toLowerCase().replace( /[^a-z0-9äöüß]/gi, '' );
	}

	function stripRepetitiveWhisperTail( text ) {
		var cleaned = ( text || '' ).toString().trim();
		if ( ! cleaned ) {
			return '';
		}
		var parts = cleaned.split( /\s+/ );
		if ( parts.length < 4 ) {
			return cleaned;
		}
		var lastNorm = normalizeWhisperToken( parts[ parts.length - 1 ] );
		if ( ! lastNorm ) {
			return cleaned;
		}
		var run = 0;
		var i;
		for ( i = parts.length - 1; i >= 0; i-- ) {
			if ( normalizeWhisperToken( parts[ i ] ) === lastNorm ) {
				run++;
			} else {
				break;
			}
		}
		var tailNoise = { get: true, you: true, thanks: true, thank: true, bye: true, ok: true, okay: true, yeah: true, hmm: true, um: true, uh: true };
		if ( run >= 3 && ( lastNorm.length <= 8 || tailNoise[ lastNorm ] ) ) {
			return parts.slice( 0, parts.length - run ).join( ' ' ).trim();
		}
		return cleaned;
	}

	function stripSttCharacterRuns( text ) {
		var cleaned = ( text || '' ).toString();
		if ( ! cleaned ) {
			return '';
		}
		cleaned = cleaned.replace( /(.)\1{5,}/g, function ( run, ch ) {
			if ( /\s/.test( ch ) ) {
				return ' ';
			}
			return '';
		} );
		cleaned = cleaned.replace( /([A-Za-zÄÖÜäöüß]{1,3})\1{3,}/g, '' );
		cleaned = cleaned.replace( /\b([A-Za-zÄÖÜäöüß])(?:\s+\1){3,}\b/g, '' );
		return cleaned.replace( /\s{2,}/g, ' ' ).trim();
	}

	function sanitizeWhisperTranscript( text ) {
		var cleaned = stripRepetitiveWhisperTail( text );
		cleaned = stripSttCharacterRuns( cleaned );
		cleaned = cleaned.replace( /\[[^\]]{1,48}\]/g, ' ' );
		cleaned = cleaned.replace( /\(\s*(?:wet|music|applause|laughter|silence|noise|wind|rain)[^)]{0,24}\)/gi, ' ' );
		cleaned = cleaned.replace( /(?:\s*Get!?\s*){3,}$/gi, '' ).trim();
		cleaned = cleaned.replace( /(?:\s*Thank you\.?\s*){2,}$/gi, '' ).trim();
		cleaned = cleaned.replace( /(?:\s*Thanks\.?\s*){2,}$/gi, '' ).trim();
		cleaned = cleaned.replace( /\s+[!?.…]+\s*$/g, '' ).trim();
		var original = ( text || '' ).toString().trim();
		if ( original.length >= 40 && cleaned.length <= Math.max( 2, Math.floor( original.length / 10 ) ) ) {
			return '';
		}
		return cleaned;
	}

	function isLikelySilenceHallucination( text ) {
		var cleaned = sanitizeWhisperTranscript( text );
		cleaned = cleaned.replace( /\*/g, '' ).replace( /[\[\]()]/g, '' ).trim().toLowerCase();
		if ( ! cleaned || cleaned === '.' || cleaned === '...' ) {
			return true;
		}
		var exactNoise = [ 'musik', 'music', 'applause', 'applaus', 'subtitle', 'untertitel', 'silence', 'you', 'bye', 'thank you', 'thanks', 'get', 'wet', 'splats', 'split' ];
		var ni;
		for ( ni = 0; ni < exactNoise.length; ni++ ) {
			if ( cleaned === exactNoise[ ni ] ) {
				return true;
			}
		}
		var substringNoise = [ 'thanks for watching', 'thank you for watching', 'please subscribe', 'listen to me', 'copyright', 'all rights reserved' ];
		for ( ni = 0; ni < substringNoise.length; ni++ ) {
			if ( cleaned.indexOf( substringNoise[ ni ] ) !== -1 ) {
				return true;
			}
		}
		if ( /^(subtitle|untertitel|music|musik)\b/.test( cleaned ) ) {
			return true;
		}
		if ( /^(get!?\s*){3,}$/i.test( cleaned ) ) {
			return true;
		}
		var words = cleaned.split( /\s+/ ).filter( Boolean );
		if ( words.length >= 5 ) {
			var uniq = {};
			var wi;
			for ( wi = 0; wi < words.length; wi++ ) {
				uniq[ normalizeWhisperToken( words[ wi ] ) ] = true;
			}
			var uniqCount = 0;
			for ( wi in uniq ) {
				if ( uniq.hasOwnProperty( wi ) && wi ) {
					uniqCount++;
				}
			}
			if ( uniqCount && ( uniqCount / words.length ) < 0.34 ) {
				return true;
			}
		}
		return false;
	}

	function trimTrailingSilence( samples, sampleRate, opts ) {
		opts = opts || {};
		if ( ! samples || ! samples.length ) {
			return samples;
		}
		var threshold = typeof opts.threshold === 'number' ? opts.threshold : 0.012;
		var frameMs = 25;
		var frameLen = Math.max( 1, Math.round( sampleRate * frameMs / 1000 ) );
		var keepTailMs = typeof opts.keepTailMs === 'number' ? opts.keepTailMs : 250;
		var keepTailFrames = Math.max( 1, Math.ceil( keepTailMs / frameMs ) );
		var frames = Math.ceil( samples.length / frameLen );
		var lastSpeechFrame = 0;
		var f, start, end, rms, k;
		for ( f = 0; f < frames; f++ ) {
			start = f * frameLen;
			end = Math.min( samples.length, start + frameLen );
			rms = 0;
			for ( k = start; k < end; k++ ) {
				rms += samples[ k ] * samples[ k ];
			}
			rms = Math.sqrt( rms / ( end - start ) );
			if ( rms >= threshold ) {
				lastSpeechFrame = f;
			}
		}
		var cutSample = Math.min( samples.length, ( lastSpeechFrame + 1 + keepTailFrames ) * frameLen );
		if ( cutSample < samples.length && cutSample >= Math.round( samples.length * 0.25 ) ) {
			return samples.subarray( 0, cutSample );
		}
		return samples;
	}

	function splitAudioBySilence( samples, sampleRate, opts ) {
		opts = opts || {};
		var threshold = typeof opts.threshold === 'number' ? opts.threshold : 0.012;
		var minSilenceMs = typeof opts.minSilenceMs === 'number' ? opts.minSilenceMs : 750;
		var minSegmentMs = typeof opts.minSegmentMs === 'number' ? opts.minSegmentMs : 400;
		var frameMs = 25;
		var frameLen = Math.max( 1, Math.round( sampleRate * frameMs / 1000 ) );
		var minSilenceFrames = Math.max( 1, Math.ceil( minSilenceMs / frameMs ) );
		var minSegmentLen = Math.max( frameLen, Math.round( sampleRate * minSegmentMs / 1000 ) );
		var splitPoints = [ 0 ];
		var silenceCount = 0;
		var hadSpeech = false;
		var f, end, rms, k, cutAt, s, start, stop, prev, merged;

		for ( f = 0; f < samples.length; f += frameLen ) {
			end = Math.min( f + frameLen, samples.length );
			rms = 0;
			for ( k = f; k < end; k++ ) {
				rms += samples[ k ] * samples[ k ];
			}
			rms = Math.sqrt( rms / ( end - f ) );
			if ( rms >= threshold ) {
				hadSpeech = true;
				silenceCount = 0;
			} else if ( hadSpeech ) {
				silenceCount++;
				if ( silenceCount >= minSilenceFrames ) {
					cutAt = f - ( silenceCount * frameLen );
					if ( cutAt - splitPoints[ splitPoints.length - 1 ] >= minSegmentLen ) {
						splitPoints.push( cutAt );
						hadSpeech = false;
						silenceCount = 0;
					}
				}
			}
		}
		splitPoints.push( samples.length );
		var segments = [];
		for ( s = 0; s < splitPoints.length - 1; s++ ) {
			start = splitPoints[ s ];
			stop = splitPoints[ s + 1 ];
			if ( stop - start >= minSegmentLen ) {
				segments.push( samples.subarray( start, stop ) );
			} else if ( segments.length ) {
				prev = segments.pop();
				merged = new Float32Array( prev.length + ( stop - start ) );
				merged.set( prev );
				merged.set( samples.subarray( start, stop ), prev.length );
				segments.push( merged );
			}
		}
		if ( ! segments.length ) {
			segments.push( samples );
		}
		return segments;
	}

	function decodeBlobToFloat32( blob ) {
		return blob.arrayBuffer().then( function ( buf ) {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if ( ! Ctx ) {
				return null;
			}
			var ctx = new Ctx();
			return ctx.decodeAudioData( buf.slice( 0 ) ).then( function ( audio ) {
				var data = audio.getChannelData( 0 );
				if ( audio.sampleRate === 16000 ) {
					try { ctx.close(); } catch ( e ) { /* ignore */ }
					return { raw: data, sampling_rate: 16000 };
				}
				var ratio = audio.sampleRate / 16000;
				var newLen = Math.max( 1, Math.round( data.length / ratio ) );
				var out = new Float32Array( newLen );
				for ( var i = 0; i < newLen; i++ ) {
					out[ i ] = data[ Math.min( data.length - 1, Math.round( i * ratio ) ) ];
				}
				try { ctx.close(); } catch ( e ) { /* ignore */ }
				return { raw: out, sampling_rate: 16000 };
			} ).catch( function () {
				try { ctx.close(); } catch ( e2 ) { /* ignore */ }
				return null;
			} );
		} );
	}

	function extractWhisperText( out ) {
		if ( typeof out === 'string' ) {
			return out;
		}
		if ( out && out.text ) {
			return out.text;
		}
		return '';
	}

	// Load Xenova whisper-base once and cache it in the browser (same CDN + model as the backend,
	// same origin, useBrowserCache=true) — a host who already downloaded it in the Studio reuses it.
	function loadBrowserWhisper( quiet ) {
		if ( micRec.whisper ) {
			return Promise.resolve( micRec.whisper );
		}
		if ( micRec.whisperLoading ) {
			return micRec.whisperLoading;
		}
		if ( ! quiet ) {
			sttNote( cfg.i18n.micLoading || cfg.i18n.micTranscribing || '' );
		}
		micRec.whisperLoading = import( 'https://cdn.jsdelivr.net/npm/@xenova/transformers@2.17.2' )
			.then( function ( mod ) {
				micRec.transformers = mod;
				if ( mod.env ) {
					mod.env.allowLocalModels = false;
					mod.env.useBrowserCache = true;
					// #kein-freeze (Tobias 2026-09-14): Modell-Laden und Rechnen laufen im
					// Hintergrund-Worker der ONNX-Laufzeit, nicht im Hauptthread. Genau hier fror
					// die Seite ein — beim Ende des Diktats startete der Whisper-Nachlauf und
					// blockierte den Vordergrund, bis Download + Inferenz fertig waren.
					if ( mod.env.backends && mod.env.backends.onnx && mod.env.backends.onnx.wasm ) {
						mod.env.backends.onnx.wasm.proxy = true;
					}
				}
				return mod.pipeline( 'automatic-speech-recognition', 'Xenova/whisper-base' );
			} )
			.then( function ( pipe ) {
				micRec.whisper = pipe;
				micRec.whisperLoading = null;
				if ( ! quiet ) {
					sttNote( '' );
				}
				return pipe;
			} )
			.catch( function ( err ) {
				micRec.whisperLoading = null;
				if ( ! quiet ) {
					sttNote( '' );
				}
				throw err;
			} );
		return micRec.whisperLoading;
	}

	// #whisper-freigabe (2026-09-16): Das lokale Whisper-Modell (@xenova/transformers, ONNX/WASM) haelt
	// die Encoder- und Decoder-Session dauerhaft in `micRec.whisper` fest. Das native WASM-Speicherfeld
	// (RSS ~1,7 GB nach dem Diktat) wird von normalem GC nie wieder freigegeben. Deshalb wird die
	// Pipeline nach Abschluss der Transkription UND nach einer Idle-Zeit sauber disposed (modell.dispose()
	// gibt alle InferenceSessions frei) und die Referenzen auf null gesetzt. Beim naechsten Diktat baut
	// loadBrowserWhisper sie neu auf (Modell bleibt im Browser-Cache, kein erneuter Download).
	var whisperIdleTimer = null;
	var WHISPER_IDLE_MS = 60000;

	function clearWhisperIdleTimer() {
		if ( whisperIdleTimer ) {
			clearTimeout( whisperIdleTimer );
			whisperIdleTimer = null;
		}
	}

	function disposeBrowserWhisper() {
		clearWhisperIdleTimer();
		var pipe = micRec.whisper;
		micRec.whisper = null;
		micRec.whisperLoading = null;
		micRec.transformers = null;
		if ( pipe && pipe.model && typeof pipe.model.dispose === 'function' ) {
			try {
				// dispose() ist async und gibt alle ONNX-Sessions (Encoder + Decoder) frei, damit der
				// WASM-Speicher zurueckgeht. Fire-and-forget: Fehler beim Freigeben sind unkritisch.
				Promise.resolve( pipe.model.dispose() ).catch( function () { /* ignore */ } );
			} catch ( e ) { /* ignore */ }
		}
	}

	function scheduleWhisperIdleRelease() {
		clearWhisperIdleTimer();
		if ( micRec.whisper || micRec.transformers ) {
			whisperIdleTimer = setTimeout( disposeBrowserWhisper, WHISPER_IDLE_MS );
		}
	}

	function transcribeWhisperAudio( pipe, samples, rate ) {
		rate = rate || 16000;
		samples = trimTrailingSilence( samples, rate, { threshold: MIC_SPEECH_TRIM_THRESHOLD } );
		var segments = splitAudioBySilence( samples, rate, { threshold: MIC_SPEECH_TRIM_THRESHOLD } );
		var decodeOpts = { sampling_rate: rate, task: 'transcribe' };
		if ( segments.length <= 1 ) {
			sttNote( cfg.i18n.micTranscribing || '' );
			return pipe( samples, decodeOpts ).then( extractWhisperText ).then( sanitizeWhisperTranscript );
		}
		var parts = [];
		var idx = 0;
		function nextSegment() {
			if ( idx >= segments.length ) {
				return sanitizeWhisperTranscript( parts.join( ' ' ).replace( /\s+/g, ' ' ).trim() );
			}
			var seg = segments[ idx ];
			idx++;
			sttNote( cfg.i18n.micTranscribing || '' );
			return pipe( seg, decodeOpts ).then( extractWhisperText ).then( function ( t ) {
				t = sanitizeWhisperTranscript( ( t || '' ).toString().trim() );
				if ( t && ! isLikelySilenceHallucination( t ) ) {
					parts.push( t );
				}
				return nextSegment();
			} );
		}
		return nextSegment();
	}

	function transcribeBlobBrowser( blob ) {
		return loadBrowserWhisper().then( function ( pipe ) {
			return decodeBlobToFloat32( blob ).then( function ( audio ) {
				if ( ! audio || ! audio.raw ) {
					throw new Error( 'no_decode' );
				}
				var raw = audio.raw instanceof Float32Array ? audio.raw : new Float32Array( audio.raw );
				return transcribeWhisperAudio( pipe, raw, audio.sampling_rate || 16000 );
			} );
		} );
	}

	function transcribeBlob( blob ) {
		sttNote( cfg.i18n.micTranscribing || '' );
		return transcribeBlobBrowser( blob ).catch( function () {
			// Local Whisper could not load/run (offline / CDN blocked / no AudioContext): fall back to
			// the existing server /transcribe endpoint before giving up.
			return transcribeBlobServer( blob ).then( function ( res ) {
				if ( res && res.skip ) {
					// Aufnahme und lokale Whisper sind gelaufen, nur die Transkription fehlt (501,
					// kein Server-Schluessel). "Beides tot" waere falsch; der ehrliche Satz ist der
					// generische Fehler (S4, Pruefer-Befund).
					throw new Error( cfg.i18n.micFailed || 'Could not transcribe speech. Please type instead.' );
				}
				return ( res && res.text ) ? res.text : '';
			} );
		} );
	}

	function stopStreamAndTranscribe() {
		var mimeType = ( micRec.recorder && micRec.recorder.mimeType ) ? micRec.recorder.mimeType : 'audio/webm';
		var blob = new Blob( micRec.chunks, { type: mimeType } );
		if ( micRec.stream ) {
			micRec.stream.getTracks().forEach( function ( t ) {
				try { t.stop(); } catch ( e ) { /* ignore */ }
			} );
			micRec.stream = null;
		}
		micRec.recorder = null;
		micRec.active = false;
		micRec.mode = '';
		setMicRecording( false );
		if ( ! blob.size ) {
			sttNote( cfg.i18n.micNoSpeech || '' );
			// Diktat-Ende ohne Ton: trotzdem die Freigabe planen (pipeline wurde evtl. vorgeladen).
			scheduleWhisperIdleRelease();
			return;
		}
		transcribeBlob( blob ).then( function ( text ) {
			text = sanitizeWhisperTranscript( ( text || '' ).toString().trim() );
			if ( text && ! isLikelySilenceHallucination( text ) ) {
				putTranscriptIntoInput( text );
			} else {
				sttNote( '' );
				appendError( cfg.i18n.micNoSpeech || cfg.i18n.micFailed );
			}
			// Nach Abschluss der Transkription: Freigabe nach Idle-Zeit planen (kein Dauerzustand).
			scheduleWhisperIdleRelease();
		} ).catch( function ( err ) {
			sttNote( '' );
			appendError( ( err && err.message ) ? err.message : cfg.i18n.micFailed );
			scheduleWhisperIdleRelease();
		} );
	}

	function startRecorder() {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined' ) {
			micRec.active = false;
			micRec.mode = '';
			setMicRecording( false );
			appendError( cfg.i18n.micNoSupport || cfg.i18n.micFailed );
			return;
		}
		// If we were handed over from a Web Speech network error, active is already true (the button
		// stays red and the rapid re-click above is absorbed). Otherwise this is a fresh button start.
		micRec.active = true;
		micRec.mode = 'recorder-starting';
		setMicRecording( true );
		navigator.mediaDevices.getUserMedia( { audio: true } ).then( function ( stream ) {
			micRec.stream = stream;
			micRec.chunks = [];
			micRec.mode = 'recorder';
			setMicRecording( true );
			var mime = pickRecorderMime();
			var rec;
			try {
				rec = mime ? new MediaRecorder( stream, { mimeType: mime } ) : new MediaRecorder( stream );
			} catch ( e ) {
				rec = new MediaRecorder( stream );
			}
			micRec.recorder = rec;
			rec.ondataavailable = function ( ev ) {
				if ( ev.data && ev.data.size ) {
					micRec.chunks.push( ev.data );
				}
			};
			rec.onstop = function () {
				stopStreamAndTranscribe();
			};
			rec.start();
		} ).catch( function ( err ) {
			micRec.active = false;
			micRec.mode = '';
			setMicRecording( false );
			// Mikrofon verweigert: die evtl. vorgeladene Whisper-Pipeline wird nicht benutzt —
			// Freigabe nach Idle-Zeit planen, damit sie nicht ungenutzt haengen bleibt.
			scheduleWhisperIdleRelease();
			if ( err && ( err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError' ) ) {
				appendError( cfg.i18n.micDenied || cfg.i18n.micFailed );
			} else {
				appendError( cfg.i18n.micFailed );
			}
		} );
	}

	function startMic() {
		// Already recording or in the async mic hand-off: a repeat click must not start a second
		// recorder (would leak the first mic stream).
		if ( micRec.active ) {
			return;
		}
		// Neues Diktat beginnt: eine noch ausstehende Whisper-Freigabe abbrechen, damit die evtl.
		// noch gehaltene (oder gerade neu aufgebaute) Pipeline nicht versehentlich freigegeben wird.
		clearWhisperIdleTimer();
		// Satz 7b sagt "starte das Diktat neu" — darum faellt der Probe-Cache hier, sonst bliebe
		// eine einmal falsche Messung fuer die ganze Seitenlebensdauer stehen (Plan §5a).
		if ( window.wiVoice && 'function' === typeof window.wiVoice.reset ) {
			window.wiVoice.reset();
		}
		var Ctor = getSpeechRecognitionCtor();
		if ( Ctor && ! isWebSpeechBlocked() ) {
			startWebSpeech();
			return;
		}
		// #vorladen (Tobias 2026-09-14): Dieser Browser kann kein Web Speech (oder es ist blockiert).
		// Das Whisper-Modell wird SOFORT im Hintergrund geladen, waehrend die Aufnahme schon laeuft —
		// keine tote Wartezeit "erst Web Speech probieren, dann umsteigen" nach dem Stopp.
		preloadBrowserWhisper();
		startRecorder();
	}

	function preloadBrowserWhisper() {
		try {
			if ( micRec.whisper || micRec.whisperLoading ) {
				return;
			}
			loadBrowserWhisper( true ).catch( function () { /* der Record-Pfad faellt ohnehin auf den Server zurueck */ } );
		} catch ( e ) { /* ignore */ }
	}

	function stopMic() {
		if ( ! micRec.active ) {
			return;
		}
		if ( micRec.mode === 'webspeech' ) {
			feaFinalizeWebSpeechStop();
		} else if ( micRec.mode === 'recorder' && micRec.recorder ) {
			try { micRec.recorder.stop(); } catch ( e ) { /* ignore */ }
		}
		// mode 'recorder-starting' (async getUserMedia still pending): a stop here is a no-op — the
		// recorder will start momentarily and can be stopped then.
	}

	if ( micBtn ) {
		micBtn.addEventListener( 'click', function () {
			if ( micRec.active ) {
				stopMic();
			} else {
				startMic();
			}
		} );
	}

	// ---- E3 (Tobias 2026-11-09): Quellen am Mini-Agenten ---------------------------------
	// Dieselben Wege wie die Startkarte im Studio, hier als Leiste unter dem Feld. Jeder Knopf
	// tut nur, was diese Tuer wirklich kann: Text/PDF/Office liest der Browser selbst und legt
	// den Inhalt ins Feld (er reist als Text mit der Nachricht), ein Bild geht als base64 im
	// Turn mit (/agent/chat nimmt "images" unabhaengig von der Flaeche), Link schreibt
	// "https://" ins Feld und der Server oeffnet die Adresse, eigene Seite schreibt die
	// Permalink-URL hinein, Sprechen startet das Mikrofon, das hier schon sitzt.
	var feaPendingImages = [];
	var feaPendingFiles = [];
	var FEA_MAX_TEXT_BYTES = 2 * 1024 * 1024;
	var FEA_MAX_DOC_BYTES = 5 * 1024 * 1024;
	var FEA_MAX_IMAGE_BYTES = 5 * 1024 * 1024;
	var FEA_MAX_EXTRACT = 50000;
	var FEA_MAX_IMAGES = 5;
	var feaVendorCache = {};
	function feaVendorUrl( rel ) {
		return String( ( cfg && cfg.assetsUrl ) || '' ) + 'vendor/' + rel;
	}
	function feaLoadScript( url ) {
		if ( feaVendorCache[ url ] ) { return feaVendorCache[ url ]; }
		feaVendorCache[ url ] = new Promise( function ( resolve, reject ) {
			var s = document.createElement( 'script' );
			s.src = url;
			s.async = true;
			s.onload = function () { resolve(); };
			s.onerror = function () { delete feaVendorCache[ url ]; reject( new Error( 'vendor load failed' ) ); };
			document.head.appendChild( s );
		} );
		return feaVendorCache[ url ];
	}
	var feaPdfJsReady = null;
	function feaLoadPdfJs() {
		if ( feaPdfJsReady ) { return feaPdfJsReady; }
		feaPdfJsReady = feaLoadScript( feaVendorUrl( 'pdfjs/pdf.min.js' ) ).then( function () {
			var lib = ( typeof window.pdfjsLib !== 'undefined' ) ? window.pdfjsLib : null;
			if ( ! lib ) { throw new Error( 'pdf.js missing' ); }
			if ( lib.GlobalWorkerOptions ) {
				lib.GlobalWorkerOptions.workerSrc = feaVendorUrl( 'pdfjs/pdf.worker.min.js' );
			}
			return lib;
		} ).catch( function ( err ) { feaPdfJsReady = null; throw err; } );
		return feaPdfJsReady;
	}
	var feaJszipReady = null;
	function feaLoadJszip() {
		if ( feaJszipReady ) { return feaJszipReady; }
		feaJszipReady = feaLoadScript( feaVendorUrl( 'jszip/jszip.min.js' ) ).then( function () {
			var J = ( typeof window.JSZip !== 'undefined' ) ? window.JSZip : null;
			if ( ! J ) { throw new Error( 'JSZip missing' ); }
			return J;
		} ).catch( function ( err ) { feaJszipReady = null; throw err; } );
		return feaJszipReady;
	}
	function feaFileLooksImage( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		if ( /\.(png|jpe?g|webp|gif)$/.test( name ) ) { return true; }
		return /^image\/(png|jpe?g|webp|gif)$/.test( type );
	}
	function feaFileLooksPdf( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		return /\.pdf$/.test( name ) || 'application/pdf' === type;
	}
	function feaFileLooksOffice( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		return /\.(docx|pptx|xlsx|odt|ods|odp)$/.test( name );
	}
	function feaFileLooksText( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		if ( /\.(txt|md|markdown|csv|tsv|json|log|rtf|html?|xml|yml|yaml)$/.test( name ) ) { return true; }
		return type.indexOf( 'text/' ) === 0 || 'application/json' === type;
	}
	function feaXmlToText( xml ) {
		var txt = String( xml == null ? '' : xml );
		txt = txt.replace( /<\/(w:p|w:tr|w:tc|a:p|text:p|text:h|text:tab)>/gi, '\n' );
		txt = txt.replace( /<(w:tab|text:tab)\s*\/?>/gi, '\t' );
		txt = txt.replace( /<[^>]+>/g, ' ' );
		txt = txt.replace( /&lt;/g, '<' ).replace( /&gt;/g, '>' ).replace( /&quot;/g, '"' ).replace( /&apos;/g, "'" ).replace( /&amp;/g, '&' );
		txt = txt.replace( /&#x([0-9a-f]+);/gi, function ( m, h ) { return String.fromCodePoint( parseInt( h, 16 ) ); } );
		txt = txt.replace( /&#([0-9]+);/g, function ( m, d ) { return String.fromCodePoint( parseInt( d, 10 ) ); } );
		return txt.replace( /[ \t]+/g, ' ' ).replace( / *\n */g, '\n' ).replace( /\n{2,}/g, '\n' ).trim();
	}
	function feaOfficeTargets( name, names ) {
		var lower = ( name || '' ).toLowerCase();
		var out = [];
		var byNo = function ( a, b ) {
			var ma = /([0-9]+)\.xml$/.exec( a );
			var mb = /([0-9]+)\.xml$/.exec( b );
			return ( ma ? parseInt( ma[ 1 ], 10 ) : 0 ) - ( mb ? parseInt( mb[ 1 ], 10 ) : 0 );
		};
		if ( /\.docx$/.test( lower ) ) {
			if ( names.indexOf( 'word/document.xml' ) > -1 ) { out.push( 'word/document.xml' ); }
		} else if ( /\.pptx$/.test( lower ) ) {
			names.filter( function ( n ) { return /^ppt\/slides\/slide[0-9]+\.xml$/.test( n ); } ).sort( byNo ).forEach( function ( n ) { out.push( n ); } );
		} else if ( /\.xlsx$/.test( lower ) ) {
			if ( names.indexOf( 'xl/sharedStrings.xml' ) > -1 ) { out.push( 'xl/sharedStrings.xml' ); }
			names.filter( function ( n ) { return /^xl\/worksheets\/sheet[0-9]+\.xml$/.test( n ); } ).sort( byNo ).forEach( function ( n ) { out.push( n ); } );
		} else if ( /\.(odt|ods|odp)$/.test( lower ) ) {
			if ( names.indexOf( 'content.xml' ) > -1 ) { out.push( 'content.xml' ); }
		}
		return out;
	}
	function feaPdfText( file ) {
		return feaLoadPdfJs().then( function ( pdfjsLib ) {
			return new Promise( function ( resolve, reject ) {
				var fr = new FileReader();
				fr.onload = function () {
					try {
						var data = new Uint8Array( fr.result );
						pdfjsLib.getDocument( { data: data } ).promise.then( function ( pdf ) {
							var tasks = [];
							var walk = function ( page ) {
								return page.getTextContent().then( function ( tc ) {
									var parts = [];
									( tc.items || [] ).forEach( function ( it ) { if ( it && it.str ) { parts.push( it.str ); } } );
									return parts.join( ' ' );
								} );
							};
							for ( var p = 1; p <= pdf.numPages; p++ ) {
								tasks.push( pdf.getPage( p ).then( walk ) );
							}
							Promise.all( tasks ).then( function ( texts ) {
								var joined = texts.join( '\n' ).replace( /[ \t]+\n/g, '\n' ).replace( /\n{2,}/g, '\n' ).trim();
								resolve( joined.length > FEA_MAX_EXTRACT ? joined.slice( 0, FEA_MAX_EXTRACT ) : joined );
							}, reject );
						}, reject );
					} catch ( e ) { reject( e ); }
				};
				fr.onerror = function () { reject( new Error( 'read error' ) ); };
				fr.readAsArrayBuffer( file );
			} );
		} );
	}
	function feaOfficeText( file, name ) {
		return feaLoadJszip().then( function ( JSZip ) {
			return new Promise( function ( resolve, reject ) {
				var fr = new FileReader();
				fr.onload = function () {
					JSZip.loadAsync( fr.result ).then( function ( zip ) {
						var targets = feaOfficeTargets( name, Object.keys( zip.files || {} ) );
						if ( ! targets.length ) { resolve( '' ); return; }
						Promise.all( targets.map( function ( t ) { return zip.file( t ).async( 'string' ); } ) ).then( function ( xmls ) {
							var text = xmls.map( feaXmlToText ).join( '\n' ).replace( /\n{2,}/g, '\n' ).trim();
							resolve( text.length > FEA_MAX_EXTRACT ? text.slice( 0, FEA_MAX_EXTRACT ) : text );
						}, reject );
					}, reject );
				};
				fr.onerror = function () { reject( new Error( 'read error' ) ); };
				fr.readAsArrayBuffer( file );
			} );
		} );
	}
	// Gelesener Text kommt als Block ins Feld — dasselbe Format wie im Studio
	// ("--- name ---" + Inhalt), damit beide Tueren gleich aussehen und der Chip genau
	// seinen Block wieder herausnehmen kann.
	function feaAppendBlock( name, content ) {
		var clean = String( content == null ? '' : content ).replace( /\r\n?/g, '\n' ).replace( /\s+$/, '' );
		if ( ! clean ) { return; }
		var block = ( name ? ( '--- ' + name + ' ---\n' ) : '' ) + clean;
		inputEl.value = inputEl.value ? ( inputEl.value.replace( /\s+$/, '' ) + '\n\n' + block ) : block;
		if ( name ) {
			feaPendingFiles.push( { name: name, block: block } );
			feaRenderAttachments();
		}
		feaGrowInput();
		try { inputEl.focus(); } catch ( e ) { /* ignore */ }
		if ( name ) { sttNote( feaTemplate( cfg.i18n.uploadAdded || 'Added %s to the context below. Edit before you send.', name ) ); }
	}
	function feaGrowInput() {
		inputEl.style.height = '';
		inputEl.style.height = Math.min( inputEl.scrollHeight, 220 ) + 'px';
	}
	function feaRemoveFile( idx ) {
		var f = feaPendingFiles[ idx ];
		if ( ! f ) { return; }
		if ( f.block ) {
			var v = inputEl.value || '';
			var at = v.indexOf( f.block );
			if ( at >= 0 ) {
				inputEl.value = ( v.slice( 0, at ) + v.slice( at + f.block.length ) )
					.replace( /\n{3,}/g, '\n\n' ).replace( /^\s+/, '' ).replace( /\s+$/, '' );
				feaGrowInput();
			}
		}
		feaPendingFiles.splice( idx, 1 );
		feaRenderAttachments();
	}
	// Wer den Block im Feld selbst loescht, hat den Anhang weggenommen: der Chip darf nicht stehen
	// bleiben. Laeuft beim Tippen und ist billig (nur ein indexOf je Chip).
	function feaPruneFiles() {
		if ( ! feaPendingFiles.length ) { return; }
		var v = inputEl.value || '';
		var before = feaPendingFiles.length;
		feaPendingFiles = feaPendingFiles.filter( function ( f ) { return ! f.block || v.indexOf( f.block ) >= 0; } );
		if ( feaPendingFiles.length !== before ) { feaRenderAttachments(); }
	}
	function feaRenderAttachments() {
		var wrap = document.getElementById( 'wi-fea-attachments' );
		if ( ! wrap ) { return; }
		wrap.innerHTML = '';
		if ( ! feaPendingImages.length && ! feaPendingFiles.length ) { wrap.hidden = true; return; }
		wrap.hidden = false;
		var chip = function ( label, onRemove, thumbSrc ) {
			var el2 = document.createElement( 'span' );
			el2.className = 'wi-fea-attachment';
			if ( thumbSrc ) {
				var img = document.createElement( 'img' );
				img.className = 'wi-fea-attachment__thumb';
				img.alt = '';
				img.src = thumbSrc;
				el2.appendChild( img );
			} else {
				var icon = document.createElement( 'span' );
				icon.className = 'dashicons dashicons-media-text';
				icon.setAttribute( 'aria-hidden', 'true' );
				el2.appendChild( icon );
			}
			var name = document.createElement( 'span' );
			name.className = 'wi-fea-attachment__name';
			name.textContent = label;
			el2.appendChild( name );
			var x = document.createElement( 'button' );
			x.type = 'button';
			x.className = 'wi-fea-attachment__remove';
			x.setAttribute( 'aria-label', cfg.i18n.removeFile || 'Remove file' );
			x.title = cfg.i18n.removeFile || 'Remove file';
			x.textContent = '\u00d7';
			x.addEventListener( 'click', onRemove );
			el2.appendChild( x );
			wrap.appendChild( el2 );
		};
		feaPendingFiles.forEach( function ( f, i ) {
			chip( f.name || '', function () { feaRemoveFile( i ); }, '' );
		} );
		feaPendingImages.forEach( function ( im, i ) {
			chip( im.name || 'image', function () { feaPendingImages.splice( i, 1 ); feaRenderAttachments(); }, 'data:' + im.media_type + ';base64,' + im.data );
		} );
	}
	function feaReadFile( file ) {
		if ( ! file ) { return; }
		if ( feaFileLooksImage( file ) ) { feaReadImage( file ); return; }
		if ( feaFileLooksPdf( file ) ) {
			if ( file.size > FEA_MAX_DOC_BYTES ) { sttNote( feaTemplate( cfg.i18n.uploadTooBig || '%s is too large.', file.name || '' ) ); return; }
			sttNote( feaTemplate( cfg.i18n.pdfReading || 'Reading the text in %s…', file.name || '' ) );
			feaPdfText( file ).then( function ( text ) {
				if ( ! text ) { sttNote( feaTemplate( cfg.i18n.pdfNoText || '%s: no text found.', file.name || '' ) ); return; }
				feaAppendBlock( file.name || '', text );
			} ).catch( function () { sttNote( feaTemplate( cfg.i18n.pdfNoText || '%s: no text found.', file.name || '' ) ); } );
			return;
		}
		if ( feaFileLooksOffice( file ) ) {
			if ( file.size > FEA_MAX_DOC_BYTES ) { sttNote( feaTemplate( cfg.i18n.uploadTooBig || '%s is too large.', file.name || '' ) ); return; }
			sttNote( feaTemplate( cfg.i18n.officeReading || 'Reading %s…', file.name || '' ) );
			feaOfficeText( file, file.name || '' ).then( function ( text ) {
				if ( ! text ) { sttNote( feaTemplate( cfg.i18n.officeNoText || 'No text found in %s.', file.name || '' ) ); return; }
				feaAppendBlock( file.name || '', text );
			} ).catch( function () { sttNote( feaTemplate( cfg.i18n.officeNoText || 'No text found in %s.', file.name || '' ) ); } );
			return;
		}
		if ( ! feaFileLooksText( file ) ) { sttNote( feaTemplate( cfg.i18n.uploadUnsupported || '%s is not a text file.', file.name || '' ) ); return; }
		if ( file.size > FEA_MAX_TEXT_BYTES ) { sttNote( feaTemplate( cfg.i18n.uploadTooBig || '%s is too large.', file.name || '' ) ); return; }
		sttNote( feaTemplate( cfg.i18n.uploadReading || 'Reading %s…', file.name || '' ) );
		var reader = new FileReader();
		reader.onload = function () { feaAppendBlock( file.name || '', String( reader.result || '' ) ); };
		reader.onerror = function () { sttNote( cfg.i18n.error || '' ); };
		reader.readAsText( file );
	}
	function feaReadImage( file ) {
		if ( file.size > FEA_MAX_IMAGE_BYTES ) { sttNote( feaTemplate( cfg.i18n.uploadImageTooBig || '%s is over 5 MB.', file.name || '' ) ); return; }
		if ( feaPendingImages.length >= FEA_MAX_IMAGES ) { sttNote( cfg.i18n.uploadMaxImages || 'Up to 5 images per message.' ); return; }
		sttNote( feaTemplate( cfg.i18n.uploadReading || 'Reading %s…', file.name || '' ) );
		var reader = new FileReader();
		reader.onload = function () {
			var m = /^data:([^;,]+);base64,(.*)$/.exec( String( reader.result || '' ) );
			if ( ! m ) { sttNote( cfg.i18n.error || '' ); return; }
			var media = m[ 1 ].toLowerCase();
			if ( ! /^image\/(png|jpe?g|webp|gif)$/.test( media ) ) { sttNote( feaTemplate( cfg.i18n.uploadImageUnsupported || '%s is not a supported image.', file.name || '' ) ); return; }
			feaPendingImages.push( { name: file.name || '', media_type: media, data: m[ 2 ] } );
			feaRenderAttachments();
			sttNote( cfg.i18n.uploadImagePrivacy || '' );
		};
		reader.onerror = function () { sttNote( cfg.i18n.error || '' ); };
		reader.readAsDataURL( file );
	}
	function feaInitSources() {
		var fileBtn = document.getElementById( 'wi-fea-src-file' );
		var fileInput = document.getElementById( 'wi-fea-upload-input' );
		if ( fileBtn && fileInput ) {
			fileBtn.addEventListener( 'click', function () { fileInput.click(); } );
			fileInput.addEventListener( 'change', function () {
				var files = fileInput.files ? Array.prototype.slice.call( fileInput.files ) : [];
				files.forEach( feaReadFile );
				fileInput.value = '';
			} );
		}
		var linkBtn = document.getElementById( 'wi-fea-src-link' );
		if ( linkBtn ) {
			linkBtn.addEventListener( 'click', function () {
				var v = inputEl.value.replace( /\s+$/, '' );
				inputEl.value = v ? ( v + ' https://' ) : 'https://';
				feaGrowInput();
				try { inputEl.focus(); inputEl.setSelectionRange( inputEl.value.length, inputEl.value.length ); } catch ( e ) { /* ignore */ }
			} );
		}
		var speakBtn = document.getElementById( 'wi-fea-src-speak' );
		if ( speakBtn && micBtn ) {
			speakBtn.addEventListener( 'click', function () { micBtn.click(); } );
		}
		var pageBtn = document.getElementById( 'wi-fea-src-page' );
		var pageBox = document.getElementById( 'wi-fea-src-pages' );
		if ( pageBtn && pageBox ) {
			pageBtn.addEventListener( 'click', function () {
				var open = pageBox.hidden;
				pageBox.hidden = ! open;
				pageBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
			Array.prototype.forEach.call( pageBox.querySelectorAll( '.wi-fea-pages__item' ), function ( item ) {
				item.addEventListener( 'click', function () {
					var v = inputEl.value.replace( /\s+$/, '' );
					var url = item.getAttribute( 'data-url' ) || '';
					inputEl.value = v ? ( v + ' ' + url ) : url;
					pageBox.hidden = true;
					pageBtn.setAttribute( 'aria-expanded', 'false' );
					feaGrowInput();
					try { inputEl.focus(); } catch ( e ) { /* ignore */ }
				} );
			} );
		}
		inputEl.addEventListener( 'input', feaPruneFiles );
		// Datei direkt ins Feld ziehen (Screenshot, Word, PDF): derselbe Weg wie der Knopf.
		var composer = inputEl.closest ? inputEl.closest( '.wi-fea-composer' ) : null;
		if ( composer ) {
			composer.addEventListener( 'dragover', function ( ev ) {
				if ( ev.dataTransfer && ev.dataTransfer.types ) { ev.preventDefault(); }
			} );
			composer.addEventListener( 'drop', function ( ev ) {
				if ( ! ev.dataTransfer || ! ev.dataTransfer.files || ! ev.dataTransfer.files.length ) { return; }
				ev.preventDefault();
				Array.prototype.slice.call( ev.dataTransfer.files ).forEach( feaReadFile );
			} );
		}
	}


		root.hidden = false;
		installPencils();
		initMicMenu();
		feaInitSources();
		feaBindConnectCard();
		feaBindConnectPrompt();
		feaHandoverListen();
		loadHistory();
		// #zustand: der Host bleibt, wo er war. War der Mini-Agent offen, oeffnet er sich nach dem
		// Reload wieder (ohne den Fokus zu stehlen); war er zu oder ist kein Zustand gemerkt, bleibt
		// er zu. Der Verlauf laedt asynchron und renderThread scrollt beim Eintreffen ans Ende —
		// oeffnet der Host spaeter selbst, uebernimmt feaScrollToLatest() in openPanel diesen Job.
		if ( feaReadOpenState() ) {
			openPanel( false );
		}
	} );
} )();
