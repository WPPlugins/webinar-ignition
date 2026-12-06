/**
 * WI Flow Client — der eine Adapter vor dem Fluss (Tobias 2026-11-28).
 *
 * Der Relay fuehrt den roten Faden ohne Modell (`/wi-ai/flow`, `/wi-ai/flow/resume`).
 * Bis heute rechnete jede Tuer ihre Position selbst: vier Adapter, vier Stellen fuer
 * denselben Fehler, keine Wiederaufnahme.
 *
 * Diese Datei hat fuenf Aufgaben und sonst keine:
 *   1. Stand uebernehmen   adopt(response)  — aus einer Chat-Antwort oder vom Endpunkt
 *   3. Chips zeichnen      render()
 *   4. Wahl melden         choose(chip)
 *   5. Beim Laden          resume(), step() — die eine Lesestelle fuer `flow.jetzt`
 *
 * Sie entscheidet nichts: `flow.jetzt`, `flow.weiter` und die Chips kommen vom Server.
 * Beschriftungen kommen aus dem Fluss, also in der Sprache des Webinars (Schritt 9).
 *
 * Einbindung:
 *   window.WIFlowConfig = { door: 'prompter', mode: 'ajax',
 *     ajaxUrl: '.../admin-ajax.php', nonce: '...',
 *     actions: { flow: 'wi_prompter_flow', resume: 'wi_prompter_flow_resume' } };
 *   // oder mode: 'rest', restUrl: '.../wp-json/wi/v1'
 *
 * @package WebinarIgnition
 */
( function ( window, document ) {
	'use strict';

	var cfg = window.WIFlowConfig || {};
	var state = { flow: null, sprache: null, oberflaeche: null, position: null, session: '', locale: '' };
	var listeners = [];

	function sessionId() {
		if ( state.session ) { return state.session; }
		try {
			var key = cfg.sessionKey || 'wipFlowSid_v1';
			var saved = window.localStorage.getItem( key );
			if ( saved && /^[a-f0-9]{8,32}$/i.test( saved ) ) { state.session = saved; return saved; }
			var raw = '';
			var bytes = window.crypto && window.crypto.getRandomValues ? new Uint8Array( 16 ) : null;
			if ( bytes ) {
				window.crypto.getRandomValues( bytes );
				for ( var i = 0; i < bytes.length; i++ ) {
					raw += ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 );
				}
			} else {
				for ( var j = 0; j < 32; j++ ) { raw += Math.floor( Math.random() * 16 ).toString( 16 ); }
			}
			window.localStorage.setItem( key, raw );
			state.session = raw;
			return raw;
		} catch ( e ) {
			return state.session || '';
		}
	}

	function locale() {
		return state.locale || cfg.locale || document.documentElement.lang || 'en';
	}

	/**
	 * Die Sprache setzen, OHNE neu zu holen (Tobias 2026-12-03).
	 *
	 * `setLocale()` holt danach die Position neu — richtig fuer ein laufendes Gespraech,
	 * falsch fuer den ersten Aufbau: dort gibt es noch keine Position, und die Anfrage
	 * kaeme mit der Sprache der Seite (`en-US`) statt mit der des Hosts.
	 *
	 * @param {string} l Sprachkuerzel, etwa 'de' oder 'de_DE'.
	 */
	function localeSet( l ) {
		var next = String( l || '' ).toLowerCase().split( /[_-]/ )[ 0 ];
		if ( next ) { state.locale = next; }
	}

	/**
	 * Eine NEUE Sitzung beginnen (Tobias 2026-12-03): die alte Kennung faellt weg.
	 *
	 * Der erste Screen darf nicht den Schritt von gestern zeigen. Ohne diese Zeile holte
	 * die Seite unter derselben Kennung die gespeicherte Position (etwa `bonus` mit
	 * "Ueberspringen / Spaeter beantworten") in ein leeres Gespraech.
	 */
	function resetSession() {
		state.session = '';
		state.flow = null;
		state.position = null;
		try { window.localStorage.removeItem( cfg.sessionKey || 'wipFlowSid_v1' ); } catch ( e ) { /* privater Modus */ }
	}

	/**
	 * Die Sprache des GESPRAECHS setzen (Tobias 2026-11-29, live gemessen).
	 *
	 * Beim ersten Aufbau kennt die Seite die Gespraechssprache noch nicht: sie steht erst in
	 * der ersten /chat-Antwort (`sprache.host`). Bis dahin kam die Chip-Sprache aus der
	 * Seiten-Sprache, und ein deutsches Gespraech zeigte "Step: The reason to come" mit
	 * "Skip this". Sobald die Sprache bekannt ist, wird sie hier gesetzt und der Stand in
	 * dieser Sprache neu geholt. Aendert sich nichts, passiert nichts.
	 *
	 * @param {string} l Sprachkuerzel, etwa 'de' oder 'de_DE'.
	 * @return {Promise<boolean>} true, wenn neu geholt wurde.
	 */
	function setLocale( l ) {
		var next = String( l || '' ).toLowerCase().split( /[_-]/ )[ 0 ];
		if ( ! next ) { return Promise.resolve( false ); }
		if ( next === String( locale() ).toLowerCase().split( /[_-]/ )[ 0 ] ) { return Promise.resolve( false ); }
		state.locale = next;
		return resume().then( function () { return true; } ).catch( function () { return false; } );
	}

	/**
	 * Die REST-Adresse einer Route bauen — in BEIDEN Permalink-Formen.
	 *
	 * `rest_url()` liefert entweder `…/wp-json/wi/v1` (huebsche Links) oder
	 * `…/index.php?rest_route=/wi/v1` (einfache Links, so steht die lokale Seite).
	 * Im zweiten Fall ist die Route ein Teil des QUERY-Strings: ein angehaengtes `?`
	 * machte daraus `?rest_route=/wi/v1/flow/resume?session_id=…`, und die Wiederaufnahme
	 * lief ins Leere. Gemessen am 28.11.2026 auf :8100.
	 *
	 * @param {string} route 'flow' oder 'flow/resume'.
	 * @param {object} query Werte fuer den Query-String.
	 * @return {string}
	 */
	function restEndpoint( route, query ) {
		var base = ( cfg.restUrl || '/wp-json/wi/v1' ).replace( /\/$/, '' );
		var q = [];
		Object.keys( query || {} ).forEach( function ( key ) {
			if ( query[ key ] === null || 'undefined' === typeof query[ key ] ) { return; }
			q.push( encodeURIComponent( key ) + '=' + encodeURIComponent( query[ key ] ) );
		} );
		// Einfache Permalinks: die Route haengt schon im Query-String.
		var plain = base.indexOf( 'rest_route=' ) >= 0;
		var url = base + '/' + route;
		if ( q.length ) { url += ( plain ? '&' : '?' ) + q.join( '&' ); }
		return url;
	}

	// EIN FEHLER IST EIN ERGEBNIS, KEIN STILLER ABBRUCH (Tobias 2026-12-01).
	// Vorher rief `request()` unbedingt `r.json()`: eine Challenge-Seite, ein 403, ein 429
	// oder eine HTML-Fehlerseite liess das scheitern, der Aufrufer hatte kein `.catch`,
	// und der Klick tat nichts. Jetzt kommt ein Grund zurueck, und jede Tuer hoert ihn.
	function fail( grund, status ) {
		var res = { ok: false, error: grund, status: status || 0 };
		try {
			document.dispatchEvent( new CustomEvent( 'wi:flow-fehler', { detail: res } ) );
		} catch ( e ) { /* alte Browser ohne CustomEvent */ }
		return res;
	}

	function request( path, data, method ) {
		var url;
		var body = null;
		if ( 'ajax' === cfg.mode ) {
			url = cfg.ajaxUrl;
			body = new FormData();
			body.append( 'action', 'resume' === path ? ( cfg.actions.resume || 'wi_prompter_flow_resume' ) : ( cfg.actions.flow || 'wi_prompter_flow' ) );
			body.append( 'nonce', cfg.nonce || '' );
			Object.keys( data || {} ).forEach( function ( key ) {
				var value = data[ key ];
				body.append( key, typeof value === 'object' ? JSON.stringify( value ) : value );
			} );
			method = 'POST';
		} else {
			if ( 'resume' === path ) {
				url = restEndpoint( 'flow/resume', data );
				method = 'GET';
			} else {
				// Die Route bleibt im Query-String, der Rumpf ist JSON: kein zweites `?`.
				url = restEndpoint( 'flow', null );
				method = 'POST';
				body = JSON.stringify( data || {} );
			}
		}
		var opts = { method: method, credentials: 'same-origin' };
		if ( body ) {
			if ( body instanceof FormData ) {
				opts.body = body;
			} else {
				opts.headers = { 'Content-Type': 'application/json' };
				opts.body = body;
			}
		}
		return window.fetch( url, opts ).then( function ( r ) {
			var typ = ( r.headers && r.headers.get ) ? String( r.headers.get( 'content-type' ) || '' ) : '';
			// Challenge und Fehlerseite: kein JSON, also kein Zustand, den man uebernehmen
			// duerfte. 403/429/503 sind die drei Codes, die Cloudflare und WordPress fuer
			// eine Challenge oder eine Bremse schicken.
			if ( ! r.ok || ( typ && typ.indexOf( 'json' ) < 0 ) ) {
				var grund = ( 403 === r.status || 429 === r.status || 503 === r.status ) ? 'challenge' : ( 'http_' + r.status );
				if ( r.ok && typ && typ.indexOf( 'html' ) >= 0 ) { grund = 'html'; }
				return fail( grund, r.status );
			}
			return r.json().then( function ( json ) {
				// admin-ajax antwortet { success, data }; REST antwortet direkt.
				if ( json && Object.prototype.hasOwnProperty.call( json, 'success' ) ) {
					return json.success ? json.data : fail( ( json.data && json.data.code ) || 'ajax_error' );
				}
				return json;
			}, function () {
				return fail( 'json' );
			} );
		}, function () {
			// Netz weg, Zeitlimit, abgebrochen: auch das ist ein Grund.
			return fail( 'netz' );
		} );
	}

	function emit() {
		for ( var i = 0; i < listeners.length; i++ ) {
			try { listeners[ i ]( state ); } catch ( e ) { /* ignore */ }
		}
		try {
			// DIE OBERFLAECHE REIST MIT (Tobias 2026-12-03): sie kommt in JEDER Fluss-Antwort
			// (`/flow` genauso wie `/flow/resume`) und gehoert zum uebernommenen Stand. Ohne
			// sie im Ereignis konnte der Empfaenger nach einem Klick nur den Fluss setzen —
			// die Fakten-Labels blieben englisch.
			document.dispatchEvent( new CustomEvent( 'wi:flow', { detail: { flow: state.flow, sprache: state.sprache, oberflaeche: state.oberflaeche, position: state.position } } ) );
		} catch ( e2 ) { /* ignore */ }
	}

	/**
	 * 1. Stand uebernehmen. Nimmt eine Chat-Antwort (`{flow, sprache}`) oder die
	 * Antwort des Endpunkts (`{flow, position, sprache}`).
	 *
	 * @param {object} response Antwort.
	 * @return {object|null} Der uebernommene Fluss.
	 */
	function adopt( response ) {
		if ( ! response || 'object' !== typeof response ) { return state.flow; }
		var flow = response.flow || ( response.data && response.data.flow ) || null;
		var sprache = response.sprache || ( response.data && response.data.sprache ) || null;
		var oberflaeche = response.oberflaeche || ( response.data && response.data.oberflaeche ) || null;
		var position = response.position || null;
		if ( flow && flow.jetzt ) {
			state.flow = flow;
			if ( position ) { state.position = position; }
			if ( sprache && sprache.host ) { state.sprache = sprache; }
			// Die Namen der Schritte und die zwei festen Woerter (step/done) reisen in der
			// Oberflaeche des Relays. Ohne sie stuende der Slug in der Zeile (Schritt 9).
			if ( oberflaeche && 'object' === typeof oberflaeche ) { state.oberflaeche = oberflaeche; }
			emit();
			return flow;
		}
		// Wiederaufnahme ohne Schritt: nichts uebernehmen, aber den Grund nennen koennen.
		if ( position ) { state.position = position; }
		return null;
	}

	/**
	 * Der offene Schritt und die Strecke — die EINE Lesestelle fuer `flow.jetzt`.
	 * Die Tueren fragen hier, sie lesen den Fluss nicht selbst (Schritt 3).
	 *
	 * @return {{jetzt: string, strecke: string, weiter: string, chips: Array}}
	 */
	function step() {
		var flow = state.flow || {};
		return {
			jetzt: flow.jetzt ? String( flow.jetzt ) : '',
			strecke: flow.strecke ? String( flow.strecke ) : '',
			weiter: flow.weiter ? String( flow.weiter ) : '',
			chips: Array.isArray( flow.chips ) ? flow.chips : []
		};
	}

	
	
	/**
	 * 3. Chips zeichnen. Eine Reihe Knoepfe, ein Klick meldet die Chip-ID.
	 *
	 * @param {Element} container Ziel.
	 * @param {Function} onChoose Wird mit dem Chip gerufen.
	 * @return {boolean} Ob etwas gezeichnet wurde.
	 */
	function render( container, onChoose, namen ) {
		if ( ! container ) { return false; }
		var chips = ( state.flow && state.flow.chips ) || [];
		container.innerHTML = '';
		if ( ! chips.length ) { return false; }
		var row = document.createElement( 'div' );
		row.className = 'wi-flow-chips';
		chips.forEach( function ( chip ) {
			if ( ! chip || ! chip.label ) { return; }
			var button = document.createElement( 'button' );
			button.type = 'button';
			// DER TON KOMMT AUS DEM REGISTER (Tobias 2026-12-01): "leise" schiebt auf oder
			// ueberspringt und sieht aus wie der unerreichte Barometer-Schritt (grau). Alles
			// andere ist der Weg, der weiterfuehrt (hellblau), beim Zeigen kraeftig blau.
			button.className = 'wi-flow-chip ' + ( 'leise' === chip.ton ? 'wi-flow-chip--leise' : 'wi-flow-chip--wichtig' );
			button.textContent = String( chip.label );
			button.addEventListener( 'click', function () {
				if ( onChoose ) { onChoose( chip ); }
			} );
			row.appendChild( button );
		} );
		container.appendChild( row );
		return true;
	}

	/**
	 * 4. Wahl melden. Der Klick ist die frischere Aussage als die Ableitung.
	 *
	 * @param {object} chip {id,label}
	 * @param {object} extra {facts, signals, message}
	 * @return {Promise<object>}
	 */
	function choose( chip, extra ) {
		var turn = Object.assign( {
			session_id: sessionId(),
			door: cfg.door || 'prompter',
			locale: locale(),
			flow_step: state.flow ? state.flow.jetzt : '',
			flow_choice: chip && chip.id ? chip.id : ( chip && chip.label ? chip.label : '' ),
			strecke: state.flow ? state.flow.strecke : '',
		}, extra || {} );
		if ( ! turn.flow_step || ! turn.flow_choice ) {
			return Promise.resolve( { ok: false, error: 'no_step' } );
		}
		return request( 'flow', turn ).then( function ( response ) {
			adopt( response );
			return response;
		} );
	}

	/**
	 * 4b. Zurueck zu einem aufgeschobenen Schritt (Tobias 2026-12-01).
	 *
	 * Kein Chip-Klick, sondern eine ausdrueckliche Wahl der POSITION: `flow_gewaehlt`
	 * schlaegt die Ableitung, und der Schritt faellt aus der Aufschub-Liste. Ohne das
	 * bliebe er beim naechsten Zug wieder "spaeter" und der Zeiger spraenge weg.
	 *
	 * @param {string} step Schritt-Kennung.
	 * @param {object} extra {facts, signals, spaeter}
	 * @return {Promise<object>}
	 */
	function zurueck( step, extra ) {
		var flow = state.flow || {};
		var rest = Array.isArray( flow.spaeter ) ? flow.spaeter.filter( function ( id ) { return id !== step; } ) : [];
		var turn = Object.assign( {
			session_id: sessionId(),
			door: cfg.door || 'prompter',
			locale: locale(),
			flow_step: step,
			flow_choice: '',
			flow_gewaehlt: true,
			strecke: flow.strecke || '',
			spaeter: rest,
		}, extra || {} );
		if ( ! turn.flow_step ) { return Promise.resolve( { ok: false, error: 'no_step' } ); }
		return request( 'flow', turn ).then( function ( response ) {
			adopt( response );
			return response;
		} );
	}

	/**
	 * 5. Beim Laden: wo war ich? Ohne Modell, ohne Text.
	 *
	 * @return {Promise<object>}
	 */
	function resume() {
		return request( 'resume', {
			session_id: sessionId(),
			door: cfg.door || 'prompter',
			locale: locale(),
		} ).then( function ( response ) {
			adopt( response );
			return response;
		} ).catch( function () {
			return { ok: false, error: 'network' };
		} );
	}

	/**
	 * Ereignis melden (Mail raus, Uebergabe geoeffnet, verbunden, gebaut) — ohne Modell.
	 *
	 * `extraSignals` gehoeren dazu: der Relay rechnet die Position aus Fakten UND Signalen
	 * neu. Ein Aufruf mit nur seinem eigenen Ereignis verliert die uebrigen — nach dem
	 * Mail-Versand fiel der Fluss deshalb von "Uebertragen" auf "Termin" zurueck, weil
	 * `texts_ready` fehlte (live gemessen 29.11.2026).
	 *
	 * @param {string} name signal
	 * @param {object} facts
	 * @param {object} [extraSignals] weitere Signale, die die Seite sicher weiss.
	 * @return {Promise<object>}
	 */
	function signal( name, facts, extraSignals ) {
		if ( ! name ) { return Promise.resolve( { ok: false, error: 'no_signal' } ); }
		var signals = Object.assign( {}, extraSignals || {} );
		signals[ name ] = true;
		return request( 'flow', {
			session_id: sessionId(),
			door: cfg.door || 'prompter',
			locale: locale(),
			signals: signals,
			facts: facts || {},
		} ).then( function ( response ) {
			adopt( response );
			return response;
		} );
	}

	/**
	 * Den Stand aus den Fakten nachziehen, nach jedem Chat-Zug. Ohne diese Meldung erfuhr der
	 * Fluss von den Antworten im Chat nichts: die Position blieb auf dem Schritt stehen, der
	 * zuletzt per Klick gemeldet wurde, und nach einem Neuladen war der naechste Schritt falsch.
	 *
	 * Signale gehoeren dazu: `texte.fertig_wenn` ist `texts_ready`, und ohne dieses Signal
	 * rechnet der Relay den Schritt wieder auf offen — die Position fiel im Live-Lauf vom
	 * Schritt zurueck auf "Texte", obwohl die Texte laengst standen (29.11.2026).
	 *
	 * @param {object} facts Fakten des Gespraechs.
	 * @param {object} [signals] Signale, die die Seite sicher weiss (etwa texts_ready).
	 * @return {Promise<object>}
	 */
	function sync( facts, signals ) {
		return request( 'flow', {
			session_id: sessionId(),
			door: cfg.door || 'prompter',
			locale: locale(),
			facts: facts || {},
			signals: signals || {},
		} ).then( function ( response ) {
			adopt( response );
			return response;
		} );
	}

	window.WIFlow = {
		adopt: adopt,
		sync: sync,
		choose: choose,
		zurueck: zurueck,
		resume: resume,
		render: render,
		signal: signal,
		step: step,
		setLocale: setLocale,
		localeSet: localeSet,
		resetSession: resetSession,
		state: state,
		onStep: function ( cb ) { if ( 'function' === typeof cb ) { listeners.push( cb ); } },
		sessionId: sessionId,
	};
}( window, document ) );
