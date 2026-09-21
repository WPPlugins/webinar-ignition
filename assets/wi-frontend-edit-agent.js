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
					var msg = cfg.i18n.error;
					if ( data && data.message ) {
						msg = data.message;
					}
					var err = new Error( msg );
					err.code = ( data && data.code ) ? String( data.code ) : '';
					err.status = r.status;
					throw err;
				}
				return data;
			} );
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

		// #whole-page (2026-09-08): das FEA-Stylesheet macht Button-/Link-Text auf der Seite des
		// Hosts markierbar (body.wi-fea-quotable), damit Zitate ueber die GANZE Seite gehen —
		// auch "Platz sichern" & Co. FEA-Code und -Assets laden nur fuer Admins; Teilnehmer
		// bekommen weder Klasse noch Stylesheet zu sehen.
		try {
			document.body.classList.add( 'wi-fea-quotable' );
		} catch ( e ) { /* ignore */ }

	// Persistent history for this campaign, as {role, content} pairs (the shape the chat
	// engine accepts as `recent`). Loaded from /agent/sessions and written back on every turn.
	var thread = [];
	var sending = false;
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
	function feaAppendText( parent, text ) {
		var re = /\*\*([^*]+)\*\*|(^|[\s(:"'])#([0-9a-fA-F]{6})(?![0-9a-fA-F])/g;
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
	function feaAppendMessage( entry, text ) {
		var norm = String( text == null ? '' : text ).replace( /\r\n?/g, '\n' );
		var lines = norm.split( '\n' );
		var bulletRe = /^ {0,3}(?:-|\*|•) (?!\s*$)(.*)$/;
		var buf = '';
		var list = null;   // offener <ul>, null wenn kein Bullet-Lauf läuft
		var i, line, m;
		for ( i = 0; i < lines.length; i++ ) {
			line = lines[ i ];
			m = bulletRe.exec( line );
			if ( m ) {
				// Bullet-Zeile: zuerst den gepufferten Fließtext absetzen. Abschließende
				// Newlines trimmen — die Blockgrenze zur Liste stellt den Umbruch ohnehin her,
				// sonst entstünde (pre-wrap) eine leere Extra-Zeile zwischen Überschrift/Liste.
				if ( buf !== '' ) {
					feaAppendText( entry, buf.replace( /\n+$/, '' ) );
					buf = '';
				}
				if ( ! list ) {
					list = document.createElement( 'ul' );
					list.className = 'wi-fea-bullets';
					entry.appendChild( list );
				}
				var li = document.createElement( 'li' );
				feaAppendText( li, m[ 1 ] );
				list.appendChild( li );
			} else if ( list && line.replace( /\s/g, '' ) === '' ) {
				// Leere Zeile im laufenden Bullet-Lauf: ignorieren, die Liste läuft weiter.
			} else {
				// Normale Textzeile: eine offene Liste beenden und die Zeile puffern.
				list = null;
				buf += line + '\n';
			}
		}
		// Restlicher Fließtext: Trailing-Newlines trimmen, damit keine leere Endzeile entsteht.
		buf = buf.replace( /\n+$/, '' );
		if ( buf !== '' ) {
			feaAppendText( entry, buf );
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
		threadEl.scrollTop = threadEl.scrollHeight;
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
		appendMsg( 'agent', cfg.supportIntro, 'wi-fea-msg--ok wi-fea-msg--support-intro' );
	}

	function lastRecent( limit ) {
		var out = [];
		for ( var i = Math.max( 0, thread.length - limit ); i < thread.length; i++ ) {
			out.push( { role: thread[ i ].role, content: thread[ i ].content } );
		}
		return out;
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
				send( step );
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
				send( opt );
			} );
				row.appendChild( b );
			} )( options[ i ] );
		}
		threadEl.appendChild( row );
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
		var f = {
			existing_webinar_id: String( cfg.webinarId || '' ),
			page_url: cfg.pageUrl || ''
		};
		var surf = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || 'registration' );
		if ( surf ) {
			f.surface = surf;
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
		// #studio-link (Tobias 2026-09-12, §47): der grosse Agent DERSELBEN Kampagne (Agent-Tab,
		// geteilter Thread fe<id>) ist ein KONDITIONALER Knopf, kein Dauerangebot. Er erscheint nur,
		// wenn DIESER Turn eine echte Studio-Uebergabe ist: der Server setzt dafuer res.studio_handoff
		// (der Mini-Agent liefert das strukturierte Feld "studio_handoff": true — nie aus Prosa
		// geraten). ZWEI Wege ans Flag: (a) §47 — der Mini setzt es selbst, wenn die Fakten/das
		// Thema fehlen und das komplette Frage-Interview noetig ist; (b) Server-Guard — der Server
		// setzt es (note=cannot_do_offer), wenn der Wunsch an diesem Webinar nachweislich nicht
		// ausfuehrbar ist (z. B. Umfrage auf der Danke-Seite, Fremdsystem-Verbindung) und das Modell
		// sonst eine Aenderung behauptet haette, ohne etwas zu liefern. Manuelle Textaenderungen,
		// Termine, Farben usw. sind Mini-Faelle und zeigen den Knopf nicht. Der Kopf-Studio-Link
		// (wi-fea-studio im Panel) bleibt unabhaengig davon.
		// Geprueft 2026-09-12: der Mini speichert unter Session 'fe<campaign_id>'
		// (inc/wi-frontend-edit-agent.php), und der Agent-Tab (wi_tab=tabAgent) haengt an
		// demselben Shared-Thread fe<id> (assets/wi-agent-admin.js) — der letzte gesprochene
		// Stand ist dort also wirklich da. [Neu laden] bleibt allein dem echten Write vorbehalten.
		if ( cfg.studioUrl && opts.studio ) {
			var studio = document.createElement( 'a' );
			studio.className = 'wi-fea-result wi-fea-result--studio';
			studio.href = cfg.studioUrl;
			studio.target = '_blank';
			studio.rel = 'noopener';
			studio.textContent = cfg.i18n.resultStudio || 'Studio';
			bar.appendChild( studio );
		}
		if ( bar.childNodes.length ) {
			entry.appendChild( bar );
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
		if ( ! hidden && ! pendingQuote && /^(?:reset|was\s+(?:machen\s+wir\s+)?als\s+nächstes|was\s+kommt\s+als\s+nächstes|noch\s+(?:was|etwas)\s+anderes|jetzt\s+was\s+anderes|nächste\s+anweisung|neue\s+anweisung|what\x27?s?\s+next|what\s+is\s+next|what\s+should\s+we\s+do\s+next|something\s+else|next\s+instruction|new\s+instruction)\b[.!?]?$/iu.test( message ) ) {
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
		var quoteCtx = ( pendingQuote && pendingQuote.ctx ) ? pendingQuote.ctx : null;
		if ( ! hidden && pendingQuote ) {
			message = '> "' + pendingQuote.text + '"\n\n' + message;
		}
		// WP-3: if the host answers an open privacy question (typed or tapped), the banner goes
		// away immediately — the answer consumes the hold on the server.
		if ( feaPrivacyBanner && feaPrivacyAnswerMatches( message ) ) {
			feaClearPrivacyBanner();
		}
		sending = true;
		sendBtn.disabled = true;
		showThinking( hidden ? ( ( cfg.i18n.taskWorking || 'Working on:' ) + ' ' + ( ( opts && opts.label ) || '' ) ) : undefined );
		if ( ! hidden ) {
			thread.push( { role: 'user', content: message } );
			appendMsg( 'user', message );
		}
		if ( ! hidden && typeof textOverride !== 'string' ) {
			inputEl.value = '';
		}
		if ( ! hidden ) {
			clearQuote();
		}

		var feaUiPage = feaIsEditor() ? feaActivePageSurface() : ( cfg.surface || '' );
		var chatBody = {
			message: message,
			facts: feaTurnFacts(),
			recent: lastRecent( 12 ),
			target_id: ( cfg.webinarId || 0 ),
			// WP-1 (2026-09-05): Oberflaechen-Kennung. 'fea' => Server komponiert den schlanken
			// Seiten-Editor-Prompt (kein DASHBOARD-Block, reduzierter Tool-Katalog).
			surface: 'fea',
			// Stufe 2 (2026-09-06): Modul der offenen Seite. Auf Einstellungs-/Konsole-Seiten kommt
			// es aus cfg (server-resolved); im je-Editor haengt es am AKTIVEN Tab (FEA_TAB_MODULE).
			// Der Server verwirft unbekannte Slugs (Whitelist gegen die Modul-Map des Packs).
			module: feaActiveModule() || ''
		};
		// W4-Kontext (2026-09-08): der HTML-Block, der den zitierten Text traegt, als verdeckte
		// Zusatz-Info fuer den Server. Er steht NIE im sichtbaren Chat (message bleibt reiner
		// Text + Blockquote) und NIE im Verlauf (thread/history tragen nur message).
		if ( quoteCtx ) {
			chatBody.quote_ctx = quoteCtx;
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
		api( '/chat', 'POST', chatBody ).then( function ( res ) {
			// #build-ohne-say (Tobias 2026-09-12): meldet der Turn einen Build (create/improve), ist
			// der Build der eigentliche Inhalt. Fehlt dann "say", darf daraus NICHT die Fehlerzeile
			// "Etwas ist schiefgelaufen" werden — applyBuild zeigt gleich selbst das Ergebnis. Der
			// Fehler-Fallback bleibt fuer jeden anderen Turn unveraendert.
			var feaBuildAction = ( res && res.build && res.build.action ) ? res.build.action : '';
			var say = res && typeof res.say === 'string' ? res.say : '';
			if ( ! say && ! feaBuildAction ) {
				say = cfg.i18n.error;
			}
			hideThinking();
			var sayEl = null;
			if ( say ) {
				thread.push( { role: 'agent', content: say } );
				sayEl = appendMsg( 'agent', say );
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
				renderOptions( res && res.options ? res.options : [], res && res.next_step );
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
			if ( res && String( res.note || '' ).indexOf( 'text_draft' ) === 0 && res.text_draft
				&& res.text_draft.kind && res.text_draft.text
				&& ( res.text_draft.anchor || res.text_draft.kind === 'insert_top' ) ) {
				feaRenderTextDraft( sayEl, res.text_draft );
				sending = false;
				sendBtn.disabled = false;
				renderOptions( res && res.options ? res.options : [], res && res.next_step );
				saveHistory();
				return;
			}
			// #backoffice: reine Antwort im Backend-Editor -> [Vorschau] der aktiven Seite (und
			// [Neu laden] NUR bei einem echten Write in diesem Turn, siehe res.changed — der
			// Server setzt es jetzt auch fuer die synchronen Schreibpfade). Bei einem Apply
			// uebernimmt applyBuild.
			// WP-Fix (2026-09-05): ein deterministischer Kleinedit (note=klein_edit) meldet
			// changed:true — dann [Neu laden] anbieten, damit der Host die gespeicherte Seite sieht.
			feaEditorActions( sayEl, { changed: !!( res && res.changed ), studio: !!( res && res.studio_handoff ) } );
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
			// #hardreload (Prüfer-Auflage 2026-09-05): der deterministische Kleinedit schreibt die
			// DB, aber auf Teilnehmer-Seiten (Reg/TY/Raum, nicht der Backend-Editor) zeigt die Seite
			// hinter dem Chat noch den ALTEN Text — feaEditorActions kehrt bei !feaIsEditor() um.
			// changed:true + kein Editor => den vorhandenen Hard-Reload-Knopf (derselbe Pfad wie
			// applyBuild auf Teilnehmer-Seiten, feaHardReloadButton) an die Agent-Bubble haengen.
			if ( ! feaIsEditor() && res && ( res.changed === true || res.note === 'klein_edit' ) ) {
				// C (2026-09-06): geänderten Text vormerken, damit nach dem Reload die Stelle auf
				// der Seite geringt und in den Viewport geholt werden kann.
				feaRememberChange( res && res.changed_text );
				sayEl.appendChild( feaHardReloadButton() );
			}
			// #busy: reset the turn state BEFORE rendering the fresh options so the new buttons
			// are active again — otherwise renderOptions would mark them disabled.
			sending = false;
			sendBtn.disabled = false;
			renderOptions( res && res.options ? res.options : [], res && res.next_step );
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
					// #hardreload (Tobias 2026-09-03): "Applied" erscheint nur, wenn die DB-Re-Read
					// die Aenderung belegt (feaApplyChangedSomething). Kein Auto-Reload: der Host
					// bekommt sichtbare Aktionen. Frontend: Hard-Reload-Button (Cache-Bust). Backend-
					// Editor (admin, nie page-gecacht): Aktionszeile mit [Vorschau] + [Neu laden].
					var doneEl = appendMsg( 'agent', cfg.i18n.appliedDone || 'Done — the change is saved. Reload to show it.', 'wi-fea-msg--ok' );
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
					appendMsg( 'agent', ( applyRes && applyRes.error ) ? applyRes.error : cfg.i18n.nothingChanged, 'wi-fea-msg--error' );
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
	function feaRenderTextDraft( entry, draft ) {
		var box = document.createElement( 'div' );
		box.className = 'wi-fea-draft';
		var pre = document.createElement( 'div' );
		pre.className = 'wi-fea-draft-text';
		pre.textContent = draft.text || '';
		box.appendChild( pre );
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
			return {
				tag: String( host.tagName || '' ).toLowerCase(),
				text: text,
				html: html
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

	if ( quoteClearBtn ) {
		quoteClearBtn.addEventListener( 'click', clearQuote );
	}
	bindQuoteSelection();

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
		feaApplyHeadline();
		feaRememberOpenState( true );
		feaSyncDirtyChip();
		feaScrollToLatest();
		if ( focusInput !== false ) {
			inputEl.focus();
		}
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
	if ( window.location.hash === '#wi-support' ) {
		feaOpenSupport();
	}

	closeBtn.addEventListener( 'click', closePanel );
	var copyBtnBind = el( 'wi-fea-copy' );
	if ( copyBtnBind ) {
		copyBtnBind.addEventListener( 'click', feaCopyThread );
	}
	var resetBtnBind = el( 'wi-fea-reset' );
	if ( resetBtnBind ) {
		resetBtnBind.addEventListener( 'click', feaResetThread );
	}
	sendBtn.addEventListener( 'click', function () {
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

	function addPencil( target, promptText, label ) {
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
			openWithPrompt( promptText || '' );
		} );
		target.appendChild( b );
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
			addPencil( videos[ i ], cfg.i18n.pencilVideo, cfg.i18n.pencilVideo );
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
					throw new Error( cfg.i18n.micNoSupport || cfg.i18n.micFailed );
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

		root.hidden = false;
		installPencils();
		initMicMenu();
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
