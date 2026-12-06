/**
 * WI live channel (browser side).
 *
 * A cached page is correct at the moment it was written and wrong from then on. This script
 * reads two static files and puts the truth back: date, time, countdown target, countdown
 * server time and the guest button. No PHP, no WordPress start, no cache purge per visitor.
 *
 * Files (see inc/wi-live-channel.php):
 *   <base>manifest.json?_=<ts>   small, never cached, carries the current hash per campaign
 *   <base><id>-<hash>.json       immutable, cached forever by browser and CDN
 *
 * The server time comes from the manifest's `Date` header, so a file that was written days ago
 * still produces the right countdown. The browser clock is only the last fallback.
 *
 * Plain ES5 on purpose: it runs before jQuery is ready and on old phones.
 */
( function ( window, document ) {
	'use strict';

	var cfg = window.wiLiveChannelConfig || {};
	if ( ! cfg.base ) {
		return;
	}

	var state = {
		booted:      false,
		manifest:    null,   // { campaigns: { id: {h, f} } }
		serverNow:   0,      // unix seconds, from the Date header
		data:        {},     // id -> payload
		loading:     {},     // id -> true while a file is in flight
		waiting:     {},     // id -> [callback]
		failed:      {},     // id -> true when the file could not be read
		manifestDone: false,
		manifestOk:  false
	};

	function now() {
		return state.serverNow > 0 ? state.serverNow : Math.round( Date.now() / 1000 );
	}

	function toArray( nodeList ) {
		var out = [];
		var i;
		for ( i = 0; i < nodeList.length; i++ ) {
			out.push( nodeList[ i ] );
		}
		return out;
	}

	function each( list, fn ) {
		var i;
		for ( i = 0; i < list.length; i++ ) {
			fn( list[ i ], i );
		}
	}

	/** Seconds since the page was rendered, for the last-resort clock. */
	function manifestUrl() {
		return cfg.base + 'manifest.json?_wi=' + Date.now();
	}

	function dataUrl( id, file ) {
		return cfg.base + file;
	}

	function restUrl( file ) {
		return cfg.rest ? cfg.rest + file : '';
	}

	/** Plain XHR: fetch() is missing on the phones this has to work on. */
	function getJson( url, wantDateHeader, done ) {		var xhr = new XMLHttpRequest();
		var finished = false;
		function finish( json, dateHeader ) {
			if ( finished ) {
				return;
			}
			finished = true;
			done( json || null, dateHeader || '' );
		}
		try {
			xhr.open( 'GET', url, true );
			xhr.setRequestHeader( 'Accept', 'application/json' );
			xhr.onreadystatechange = function () {
				if ( 4 !== xhr.readyState ) {
					return;
				}
				var json = null;
				if ( xhr.status >= 200 && xhr.status < 300 && xhr.responseText ) {
					try {
						json = JSON.parse( xhr.responseText );
					} catch ( e ) {
						json = null;
					}
				}
				finish( json, wantDateHeader ? ( xhr.getResponseHeader( 'Date' ) || xhr.getResponseHeader( 'X-WI-Server-Time' ) || '' ) : '' );
			};
			xhr.onerror = function () {
				finish( null, '' );
			};
			xhr.send( null );
		} catch ( e ) {
			finish( null, '' );
		}
	}

	function serverTimeFromHeader( header ) {
		if ( ! header ) {
			return 0;
		}
		var ms = Date.parse( header );
		if ( isNaN( ms ) ) {
			return 0;
		}
		return Math.round( ms / 1000 );
	}

	/** Visitor's UTC offset in minutes east of UTC at the event instant. */
	function visitorOffset( instant, iana ) {
		if ( ! iana && window.WiRegistrantTz && window.WiRegistrantTz.getStoredTimezone ) {
			iana = window.WiRegistrantTz.getStoredTimezone();
		}
		var at = new Date( ( instant > 0 ? instant : now() ) * 1000 );
		if ( iana && window.WiRegistrantTz && typeof window.WiRegistrantTz.offsetMinutesAt === 'function' ) {
			var east = window.WiRegistrantTz.offsetMinutesAt( iana, at );
			if ( east !== null ) {
				return east;
			}
		}
		// getTimezoneOffset() is minutes WEST of UTC, so negate.
		return -at.getTimezoneOffset();
	}

	/** Nearest row of the payload's offset table. */
	function dateRowFor( payload, instant, iana ) {
		if ( ! payload || ! payload.dt ) {
			return null;
		}
		var offset = visitorOffset( instant, iana );
		var step = Math.round( offset / 15 ) * 15;
		var key = String( step );
		if ( payload.dt[ key ] ) {
			return payload.dt[ key ];
		}
		return null;
	}

	/** The state this campaign is in at `at`, from its timeline. */
	function stateAt( payload, at ) {
		if ( ! payload || ! payload.states || ! payload.states.length ) {
			return '';
		}
		var current = payload.states[ 0 ].state;
		var i;
		for ( i = 0; i < payload.states.length; i++ ) {
			if ( payload.states[ i ].at <= at ) {
				current = payload.states[ i ].state;
			}
		}
		return current;
	}

	function rootsFor( id ) {
		var out = [];
		var nodes = document.querySelectorAll( '[data-wi-live-campaign="' + id + '"]' );
		each( toArray( nodes ), function ( node ) {
			out.push( node );
		} );
		return out;
	}

	function setText( node, text ) {
		if ( ! node || typeof text !== 'string' ) {
			return;
		}
		if ( node.textContent !== text ) {
			node.textContent = text;
		}
	}

	function hide( node, yes ) {
		if ( ! node ) {
			return;
		}
		if ( yes ) {
			node.style.display = 'none';
		} else if ( node.style.display === 'none' ) {
			node.style.display = '';
		}
	}

	/**
	 * Countdown inside a campaign root: new target, new server time, unhide when it counts again.
	 */
	function patchCountdown( root, payload ) {
		if ( ! payload.start || payload.kind !== 'live' ) {
			return;
		}
		var nodes = root.querySelectorAll( '[data-wi-cd-target-unix]' );
		// The bar counts to the start, whatever the host switch says. It is pending only when
		// the start has already passed at the moment the page is read.
		var counting = payload.start > now();

		each( toArray( nodes ), function ( node ) {
			if ( typeof window.wiEventCountdownSet === 'function' ) {
				window.wiEventCountdownSet( node, {
					target: payload.start,
					server: now(),
					pending: ! counting
				} );
			} else {
				node.setAttribute( 'data-wi-cd-target-unix', String( payload.start ) );
				node.setAttribute( 'data-wi-cd-server-unix', String( now() ) );
			}

			// The bar is hidden while the event has started (the page was rendered after the
			// start). Once it counts again, the whole bar has to come back, not only its text.
			if ( counting ) {
				node.classList.remove( 'wi-cd-pending' );
			} else {
				node.classList.add( 'wi-cd-pending' );
			}

			var bar = node.parentNode;
			while ( bar && bar !== root && ! ( bar.classList && bar.classList.contains( 'wi-cd-bar' ) ) ) {
				bar = bar.parentNode;
			}
			if ( bar && bar !== root && bar.classList ) {
				if ( counting ) {
					bar.classList.remove( 'wi-cd-bar--pending' );
				} else {
					bar.classList.add( 'wi-cd-bar--pending' );
				}
			}
		} );
	}

	function patchCta( root, payload ) {
		if ( ! payload || ! payload.cta || ! payload.cta.guest ) {
			return;
		}
		var buttons = root.querySelectorAll( '[data-wi-live-cta="guest"]' );
		if ( ! buttons.length ) {
			return;
		}
		var current = stateAt( payload, now() );
		var cta = payload.cta.guest[ current ] || payload.cta.guest.countdown;
		var card = root.querySelector( '[data-wi-live-card]' ) || root;

		each( toArray( buttons ), function ( btn ) {
			if ( ! cta || ! cta.url ) {
				// Ended for guests: the card is not theirs to click, so it goes away.
				hide( btn, true );
				if ( current === 'closed' || current === 'too_late' ) {
					hide( card, true );
				}
				return;
			}
			hide( btn, false );
			hide( card, false );
			if ( btn.getAttribute( 'href' ) !== cta.url ) {
				btn.setAttribute( 'href', cta.url );
			}
			var label = btn.querySelector( '[data-wi-live-cta-label]' );
			if ( label ) {
				setText( label, cta.label );
			} else {
				setText( btn, cta.label );
			}
			btn.setAttribute( 'data-wi-live-state', current );
		} );
	}

	function patchRoot( root, payload ) {
		var id = root.getAttribute( 'data-wi-live-campaign' );
		var row = dateRowFor( payload, payload.start );

		if ( row ) {
			each( toArray( root.querySelectorAll( '[data-wi-live-field="date"]' ) ), function ( node ) {
				setText( node, row.d );
			} );
			each( toArray( root.querySelectorAll( '[data-wi-live-field="time"]' ) ), function ( node ) {
				setText( node, row.t );
			} );
		}

		// The grid's own batch call skips a card whose timezone attribute already matches the
		// visitor's. Setting it here is what keeps that call from firing on every page view.
		if ( window.WiRegistrantTz && window.WiRegistrantTz.getStoredTimezone ) {
			var iana = window.WiRegistrantTz.getStoredTimezone();
			if ( iana ) {
				each( toArray( root.querySelectorAll( '.wig-live-date, .wig-live-time' ) ), function ( node ) {
					node.setAttribute( 'data-webinar_timezone', iana );
				} );
			}
		}

		patchCountdown( root, payload );
		patchCta( root, payload );
		root.setAttribute( 'data-wi-live-applied', String( payload.hash || '' ) );
	}

	function patchAll() {
		var id;
		for ( id in state.data ) {
			if ( ! Object.prototype.hasOwnProperty.call( state.data, id ) ) {
				continue;
			}
			each( rootsFor( id ), function ( root ) {
				patchRoot( root, state.data[ id ] );
			} );
		}
	}

	function flushWaiting( id ) {
		var list = state.waiting[ id ] || [];
		state.waiting[ id ] = [];
		each( list, function ( cb ) {
			try {
				cb( state.data[ id ] || null );
			} catch ( e ) { /* a broken callback must not stop the others */ }
		} );
	}

	/**
	 * The payload, kept in the browser under its own hash.
	 *
	 * A static file carries no Cache-Control, so the browser's own heuristic decides how long it
	 * lives, and a grid with twenty cards would ask for twenty files again on the next visit.
	 * The hash names the content, so a stored copy can never be stale: a new save produces a new
	 * hash, and the manifest points at it.
	 */
	function storageKey( id, hash ) {
		return 'wiLive:' + id + ':' + hash;
	}

	function readStored( id, hash ) {
		try {
			var raw = window.localStorage.getItem( storageKey( id, hash ) );
			if ( ! raw ) {
				return null;
			}
			var json = JSON.parse( raw );
			return ( json && json.hash === hash ) ? json : null;
		} catch ( e ) {
			return null;
		}
	}

	function writeStored( id, hash, json ) {
		try {
			window.localStorage.setItem( storageKey( id, hash ), JSON.stringify( json ) );
		} catch ( e ) { /* private mode or full: the network path still works */ }
	}

	function dropOlderStored( id, keepHash ) {
		try {
			var prefix = 'wiLive:' + id + ':';
			var i, key;
			for ( i = window.localStorage.length - 1; i >= 0; i-- ) {
				key = window.localStorage.key( i );
				if ( key && 0 === key.indexOf( prefix ) && key !== storageKey( id, keepHash ) ) {
					window.localStorage.removeItem( key );
				}
			}
		} catch ( e ) { /* ignore */ }
	}

	function loadData( id, hash ) {
		if ( state.data[ id ] && state.data[ id ].hash === hash ) {
			flushWaiting( id );
			return;
		}
		if ( state.loading[ id ] ) {
			return;
		}

		var stored = readStored( id, hash );
		if ( stored ) {
			state.data[ id ] = stored;
			patchAll();
			flushWaiting( id );
			return;
		}

		state.loading[ id ] = true;

		var file = id + '-' + hash + '.json';
		var fallback = restUrl( file );

		function accept( json ) {
			state.loading[ id ] = false;
			if ( json && json.id && json.hash ) {
				state.data[ String( json.id ) ] = json;
				writeStored( String( json.id ), json.hash, json );
				dropOlderStored( String( json.id ), json.hash );
				patchAll();
			} else {
				state.failed[ id ] = true;
			}
			flushWaiting( id );
		}

		getJson( dataUrl( id, file ), false, function ( json ) {
			if ( json ) {
				accept( json );
				return;
			}
			if ( fallback ) {
				getJson( fallback, false, accept );
				return;
			}
			accept( null );
		} );
	}

	function loadManifest( done ) {
		if ( state.manifestDone ) {
			done( state.manifestOk );
			return;
		}
		getJson( manifestUrl(), true, function ( json, dateHeader ) {
			state.manifestDone = true;
			if ( ! json || ! json.campaigns ) {
				// Static file refused by the host: the REST route answers the same bytes.
				if ( cfg.rest ) {
					getJson( cfg.rest + 'manifest.json', true, function ( restJson, restDate ) {
						state.serverNow = serverTimeFromHeader( restDate );
						state.manifest = ( restJson && restJson.campaigns ) ? restJson : null;
						state.manifestOk = !! state.manifest;
						done( state.manifestOk );
					} );
					return;
				}
				state.manifestOk = false;
				done( false );
				return;
			}
			state.serverNow = serverTimeFromHeader( dateHeader );
			state.manifest = json;
			state.manifestOk = true;
			done( true );
		} );
	}

	/** id -> hash the page was rendered with. */
	function renderedHashes() {
		var out = {};
		each( toArray( document.querySelectorAll( '[data-wi-live-campaign]' ) ), function ( root ) {
			var id = root.getAttribute( 'data-wi-live-campaign' );
			var hash = root.getAttribute( 'data-wi-live-hash' ) || '';
			if ( id && hash && ! out[ id ] ) {
				out[ id ] = hash;
			}
		} );
		return out;
	}

	// ── Grid fragment: cards that were added or removed after the page was cached ──

	function gridManifestEntry( page ) {
		if ( ! state.manifest || ! state.manifest.grids ) {
			return null;
		}
		return state.manifest.grids[ String( page ) ] || null;
	}

	function gridStorageKey( page, hash ) {
		return 'wiLiveGrid:' + page + ':' + hash;
	}

	function dropOlderGridStored( page, keepKey ) {
		try {
			var prefix = 'wiLiveGrid:' + page + ':';
			var i, key;
			for ( i = window.localStorage.length - 1; i >= 0; i-- ) {
				key = window.localStorage.key( i );
				if ( key && 0 === key.indexOf( prefix ) && key !== keepKey ) {
					window.localStorage.removeItem( key );
				}
			}
		} catch ( e ) { /* ignore */ }
	}

	function gridContainers() {
		return toArray( document.querySelectorAll( '.wi_grid_container, [data-wi-grid-page]' ) );
	}

	function gridWrapper( container ) {
		if ( container.classList && container.classList.contains( 'wi_grid_wrapper' ) ) {
			return container;
		}
		return container.querySelector( '.wi_grid_wrapper' ) || container;
	}

	function gridCardId( node ) {
		return String( node && node.getAttribute ? ( node.getAttribute( 'data-webinar-id' ) || '' ) : '' );
	}

	function gridDomIds( wrapper ) {
		var out = [];
		each( toArray( wrapper.querySelectorAll( '.wi_grid_webinar' ) ), function ( card ) {
			out.push( gridCardId( card ) );
		} );
		return out;
	}

	/**
	 * Does the page's own card list already match the manifest?
	 *
	 * The manifest carries the id list per grid, a few dozen bytes. The fragment, which holds
	 * the full markup, is only fetched when this answer is no. A page whose cards did not
	 * change therefore downloads nothing extra.
	 */
	function gridIdsMatch( entry ) {
		var containers = gridContainers();
		var lists = entry && entry.c ? entry.c : null;
		if ( ! lists || ! lists.length || ! containers.length ) {
			return false;
		}
		if ( lists.length !== containers.length ) {
			return false;
		}
		var i, want, dom;
		for ( i = 0; i < containers.length; i++ ) {
			if ( ! lists[ i ] ) {
				return false;
			}
			want = [];
			each( lists[ i ], function ( id ) { want.push( String( id ) ); } );
			dom = gridDomIds( gridWrapper( containers[ i ] ) );
			if ( dom.join( ',' ) !== want.join( ',' ) ) {
				return false;
			}
		}
		return true;
	}

	function isRegisteredCard( node ) {
		if ( ! node || ! node.querySelector ) {
			return false;
		}
		return !!( node.querySelector( '[data-registered="1"]' ) || node.querySelector( '.wi_grid_cta_btn--registered' ) );
	}

	function gridCardFromHtml( html ) {
		var holder = document.createElement( 'div' );
		holder.innerHTML = html;
		return holder.firstElementChild || ( holder.childNodes.length ? holder.childNodes[ 0 ] : null );
	}

	function gridSetEmptyLine( wrapper, text, hasCards ) {
		var empty = wrapper.querySelector( '.wi_grid_empty' );
		if ( hasCards ) {
			if ( empty && empty.parentNode ) {
				empty.parentNode.removeChild( empty );
			}
			return;
		}
		if ( empty || ! text ) {
			return;
		}
		var line = document.createElement( 'p' );
		line.className = 'wi_grid_empty';
		line.setAttribute( 'style', 'width:100%;margin:12px 0;text-align:center;opacity:.75;' );
		line.textContent = text;
		wrapper.appendChild( line );
	}

	/** The type filter lives on the container, so a swapped card must respect it. */
	function gridApplyFilter( container ) {
		var select = container.querySelector( '.wi-webinar-type-filter' );
		if ( ! select ) {
			return;
		}
		var chosen = [];
		var i;
		for ( i = 0; i < select.options.length; i++ ) {
			if ( select.options[ i ].selected ) {
				chosen.push( select.options[ i ].value );
			}
		}
		var cards = toArray( container.querySelectorAll( '.wi_grid_webinar' ) );
		var shown = 0;
		each( cards, function ( card ) {
			var type = card.getAttribute( 'data-webinar_type' ) || '';
			var show = ! chosen.length || chosen.indexOf( type ) !== -1;
			card.style.display = show ? '' : 'none';
			if ( show ) {
				shown++;
			}
		} );
		var wrapper = gridWrapper( container );
		if ( wrapper && wrapper.classList ) {
			if ( 1 === shown ) {
				wrapper.classList.add( 'wi_one_item_only' );
			} else {
				wrapper.classList.remove( 'wi_one_item_only' );
			}
		}
	}

	function gridCampaignKnown( id ) {
		return !!( state.manifest && state.manifest.campaigns && state.manifest.campaigns[ String( id ) ] );
	}

	/**
	 * Put the fragment's card list onto the page, but only where it differs.
	 *
	 * A card that is gone from the guest view is removed, unless this visitor is registered
	 * for it: he signed up in time and keeps his seat. A new card is inserted only when its
	 * campaign still has a data file, so a campaign deleted straight from the database cannot
	 * come back through an old fragment.
	 */
	function gridSwap( fragment ) {
		if ( ! fragment || ! fragment.grids || ! fragment.grids.length ) {
			return;
		}
		var containers = gridContainers();
		if ( ! containers.length ) {
			return;
		}
		var changed = false;
		var added = [];

		each( fragment.grids, function ( grid, index ) {
			var container = containers[ index ];
			if ( ! container ) {
				return;
			}
			var wrapper = gridWrapper( container );
			var domCards = toArray( wrapper.querySelectorAll( '.wi_grid_webinar' ) );
			var want = grid.cards || [];
			var wantIds = [];
			var existing = {};

			each( want, function ( card ) { wantIds.push( String( card.id ) ); } );
			each( domCards, function ( card ) { existing[ gridCardId( card ) ] = card; } );

			if ( gridDomIds( wrapper ).join( ',' ) === wantIds.join( ',' ) ) {
				return;
			}

			each( domCards, function ( card ) {
				var id = gridCardId( card );
				if ( wantIds.indexOf( id ) === -1 && ! isRegisteredCard( card ) && card.parentNode ) {
					card.parentNode.removeChild( card );
					changed = true;
				}
			} );

			each( want, function ( card, order ) {
				var id = String( card.id );
				var node = existing[ id ];
				var current = wrapper.querySelectorAll( '.wi_grid_webinar' )[ order ] || null;

				if ( node && node.parentNode === wrapper ) {
					if ( current && current !== node ) {
						wrapper.insertBefore( node, current );
					}
					return;
				}
				if ( ! gridCampaignKnown( id ) ) {
					return;
				}
				node = gridCardFromHtml( card.html );
				if ( ! node ) {
					return;
				}
				if ( current ) {
					wrapper.insertBefore( node, current );
				} else {
					wrapper.appendChild( node );
				}
				added.push( id );
				changed = true;
			} );

			gridSetEmptyLine( wrapper, grid.empty || '', wrapper.querySelectorAll( '.wi_grid_webinar' ).length > 0 );
		} );

		if ( ! changed ) {
			return;
		}

		each( added, function ( id ) {
			var entry = state.manifest && state.manifest.campaigns ? state.manifest.campaigns[ id ] : null;
			if ( entry && entry.h ) {
				loadData( id, entry.h );
			}
		} );
		patchAll();
		each( gridContainers(), gridApplyFilter );

		if ( window.wi && typeof window.wi.wiGridDetectParentBackground === 'function' ) {
			try {
				window.wi.wiGridDetectParentBackground();
			} catch ( e ) { /* layout helper must not break the swap */ }
		}
		try {
			document.dispatchEvent( new CustomEvent( 'wi_live_grid_swapped', { detail: { added: added } } ) );
		} catch ( e ) {
			var ev = document.createEvent( 'CustomEvent' );
			ev.initCustomEvent( 'wi_live_grid_swapped', true, true, { added: added } );
			document.dispatchEvent( ev );
		}
	}

	function gridLoad( page ) {
		var entry = gridManifestEntry( page );
		if ( ! entry || ! entry.f ) {
			return;
		}
		if ( gridIdsMatch( entry ) ) {
			return;
		}

		var key = gridStorageKey( page, entry.h );

		function accept( json ) {
			if ( ! json || ! json.grids ) {
				return;
			}
			try {
				window.localStorage.setItem( key, JSON.stringify( json ) );
			} catch ( e ) { /* private mode or full: the network path still works */ }
			dropOlderGridStored( page, key );
			gridSwap( json );
		}

		try {
			var raw = window.localStorage.getItem( key );
			if ( raw ) {
				var stored = JSON.parse( raw );
				if ( stored && stored.hash === entry.h ) {
					gridSwap( stored );
					return;
				}
			}
		} catch ( e ) { /* ignore */ }

		getJson( cfg.base + entry.f, false, function ( json ) {
			if ( json ) {
				accept( json );
				return;
			}
			if ( cfg.rest ) {
				getJson( cfg.rest + entry.f, false, accept );
			}
		} );
	}

	function boot() {
		if ( state.booted ) {
			return;
		}
		state.booted = true;

		var rendered = renderedHashes();
		var ids = [];
		var id;
		for ( id in rendered ) {
			if ( Object.prototype.hasOwnProperty.call( rendered, id ) ) {
				ids.push( id );
			}
		}

		// A grid page with zero cards has no campaign root, and must still be checked: a card
		// created after the page was cached is exactly the case this exists for.
		var page = cfg.page ? String( cfg.page ) : '';
		var wantsGrid = !!( page && document.querySelector( '.wi_grid_container, [data-wi-grid-page]' ) );

		if ( ! ids.length && ! wantsGrid ) {
			return;
		}

		loadManifest( function () {
			if ( wantsGrid ) {
				gridLoad( page );
			}
			each( ids, function ( campaignId ) {
				var entry = state.manifest && state.manifest.campaigns ? state.manifest.campaigns[ campaignId ] : null;
				// The manifest names the file that is current NOW. Without a manifest the page's
				// own hash is the best guess, and the file it points at is still immutable.
				var hash = ( entry && entry.h ) ? entry.h : rendered[ campaignId ];
				loadData( campaignId, hash );
			} );
		} );
	}

	/**
	 * Dates for the grid and the registration page, in the same shape the AJAX call returns.
	 *
	 * Returns false when this feature cannot answer (no config, campaign unknown, files not
	 * readable). The caller then runs its old AJAX call, which is the fallback the preflight
	 * row names.
	 *
	 * @param {string[]} ids       Campaign ids on the page.
	 * @param {string}   iana      Visitor timezone.
	 * @param {Function} callback  Called with {id: {date, time, duration}} or null.
	 */
	function fetchDates( ids, iana, callback ) {
		if ( ! ids || ! ids.length ) {
			callback( null );
			return;
		}
		loadManifest( function ( ok ) {
			if ( ! ok ) {
				callback( null );
				return;
			}
			var out = {};
			var pending = ids.length;
			var answered = false;

			function finish() {
				if ( answered ) {
					return;
				}
				answered = true;
				callback( out );
			}

			function one( id ) {
				var entry = state.manifest.campaigns[ id ];
				var hash = entry && entry.h ? entry.h : '';
				if ( ! hash ) {
					pending--;
					if ( pending <= 0 ) {
						finish();
					}
					return;
				}
				state.waiting[ id ] = state.waiting[ id ] || [];
				state.waiting[ id ].push( function ( payload ) {
					if ( payload && payload.dt ) {
						var row = dateRowFor( payload, payload.start, iana );
						if ( row ) {
							out[ id ] = {
								date:     row.d,
								time:     row.t,
								duration: payload.duration_text || ''
							};
						}
					}
					pending--;
					if ( pending <= 0 ) {
						finish();
					}
				} );
				loadData( id, hash );
			}

			each( ids, function ( id ) {
				one( String( id ) );
			} );
			if ( pending <= 0 ) {
				finish();
			}
		} );
	}

	/** fetchDates, but null instead of a partial map: a caller must be able to fall back. */
	function fetchDatesOrNull( ids, iana, callback ) {
		fetchDates( ids, iana, function ( map ) {
			var hasAny = false;
			var key;
			for ( key in map ) {
				if ( Object.prototype.hasOwnProperty.call( map, key ) ) {
					hasAny = true;
					break;
				}
			}
			callback( hasAny ? map : null );
		} );
	}

	// A campaign's state can change while the page sits open (start, late cutoff, replay close).
	function tickStates() {
		var id;
		for ( id in state.data ) {
			if ( ! Object.prototype.hasOwnProperty.call( state.data, id ) ) {
				continue;
			}
			each( rootsFor( id ), function ( root ) {
				patchCta( root, state.data[ id ] );
			} );
		}
	}

	window.wiLiveChannel = {
		fetchDates: fetchDatesOrNull,
		boot:       boot,
		refresh:    function () {
			state.manifestDone = false;
			state.booted = false;
			boot();
		},
		serverNow:  now,
		stateAt:    function ( id ) {
			return state.data[ String( id ) ] ? stateAt( state.data[ String( id ) ], now() ) : '';
		}
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			tickStates();
		}
	} );

	// One slow ticker for the states a countdown cannot announce (late cutoff, replay close).
	window.setInterval( tickStates, 60000 );
}( window, document ) );
