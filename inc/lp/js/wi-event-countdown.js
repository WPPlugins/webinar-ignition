/**
 * WI event countdown (page-agnostic).
 *
 * Counts down to the webinar start, then optionally flips to counting up.
 * Pure epoch math, so DST and timezones can never shift the result.
 * No jQuery, no server polling: one shared 1s ticker for the whole page,
 * and the DOM is only written when the rendered string actually changes.
 */
( function () {
	'use strict';

	var SELECTOR = '.wi-event-countdown, [data-wi-cd-target-unix]';
	var items    = [];
	var timer    = null;

	/**
	 * Fired once on a countdown root when it reaches zero.
	 *
	 * Surfaces that used the old jquery-countdown onExpiry hook (thank-you page:
	 * reveal the join button / wait for the host) listen for this instead. The
	 * name is stable so PHP partials and after-footer.js can share it.
	 */
	var ZERO_EVENT = 'wi-countdown-zero';

	function l10n() {
		var o = ( typeof window.wiEventCountdownL10n === 'object' && window.wiEventCountdownL10n ) ? window.wiEventCountdownL10n : {};
		return {
			// Full format strings so translators control wording AND spacing.
			dh: o.dh || '%1$dd %2$dh',
			hm: o.hm || '%1$dh %2$dm',
			m:  o.m  || '%1$dm'
		};
	}

	function fmt( pattern, a, b ) {
		return pattern.replace( '%1$d', a ).replace( '%2$d', b );
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	/**
	 * Remaining time before start.
	 *
	 * >= 1 day  -> "2d 14h"
	 * >= 1 hour -> "02:15:33" (second precision) / "2h 15m" (minute precision)
	 * < 1 hour  -> "15:33"    (second precision) / "15m"    (minute precision)
	 */
	function formatRemaining( secs, precision ) {
		var t = l10n();
		var d = Math.floor( secs / 86400 );
		var h = Math.floor( ( secs % 86400 ) / 3600 );
		var m = Math.floor( ( secs % 3600 ) / 60 );
		var s = secs % 60;

		if ( d > 0 ) {
			return fmt( t.dh, d, h );
		}
		if ( 'minute' === precision ) {
			return h > 0 ? fmt( t.hm, h, m ) : fmt( t.m, m, 0 );
		}
		if ( h > 0 ) {
			return h + ':' + pad( m ) + ':' + pad( s );
		}
		return pad( m ) + ':' + pad( s );
	}

	/** Time since start: "12:04", "1:02:04" past the hour, "9d 16h" past the day. */
	function formatElapsed( secs ) {
		var d = Math.floor( secs / 86400 );
		var h = Math.floor( ( secs % 86400 ) / 3600 );
		var m = Math.floor( ( secs % 3600 ) / 60 );
		var s = secs % 60;

		// Same day form as the countdown side: nobody reads "232:54:36".
		if ( d > 0 ) {
			return fmt( l10n().dh, d, h );
		}
		return h > 0 ? ( h + ':' + pad( m ) + ':' + pad( s ) ) : ( m + ':' + pad( s ) );
	}

	function write( item, text ) {
		if ( item.last === text ) {
			return;
		}
		item.last            = text;
		item.value.textContent = text;
	}

	/**
	 * Block/cell mode (thank-you "Kästen" look, ex jquery-countdown markup).
	 *
	 * The server renders a .countdown_row with one .countdown_section per unit
	 * (d/h/m/s), each holding a .countdown_amount number plus its label. This
	 * engine only ticks the amounts, hides the day cell at zero and swaps
	 * singular/plural labels — the layout CSS keeps working unchanged because
	 * the DOM shape is the same as before.
	 */

	function periodCells( nowMs, item ) {
		var diff = Math.round( ( item.targetMs - nowMs ) / 1000 );
		if ( diff > 0 ) {
			return {
				d: Math.floor( diff / 86400 ),
				h: Math.floor( ( diff % 86400 ) / 3600 ),
				m: Math.floor( ( diff % 3600 ) / 60 ),
				s: diff % 60
			};
		}
		return { d: 0, h: 0, m: 0, s: 0 };
	}

	function writeCells( item, cells ) {
		var unit, cell, amount, labelText, shown, i;

		for ( i = 0; i < item.cells.length; i++ ) {
			cell = item.cells[ i ];
			unit = cell.unit;
			amount = String( cells[ unit ] );

			// The old plugin hid the day box once no full day was left ('d' in the
			// format is only shown while non-zero) and re-counted its show class.
			if ( 'd' === unit ) {
				var hideDay = ( 0 === cells.d );
				if ( hideDay !== cell.hidden ) {
					cell.hidden = hideDay;
					// The grid CSS sets .countdown_section { display: flex !important; }
					// — a plain inline style would lose, so set it with !important.
					cell.el.style.setProperty( 'display', hideDay ? 'none' : '', 'important' );
				}
			}

			if ( cell.lastAmount !== amount ) {
				cell.lastAmount        = amount;
				cell.amount.textContent = amount;
			}

			// Singular/plural label ("1 Day" vs "2 Days"), exactly like the plugin's
			// labels/labels1 lookup by amount.
			labelText = ( 1 === cells[ unit ] && cell.label1 ) ? cell.label1 : cell.labelN;
			if ( cell.lastLabel !== labelText ) {
				cell.lastLabel = labelText;
				if ( cell.labelNode && labelText ) {
					cell.labelNode.nodeValue = labelText;
				}
			}
		}

		shown = item.cells.length;
		for ( i = 0; i < item.cells.length; i++ ) {
			if ( 'd' === item.cells[ i ].unit && item.cells[ i ].hidden ) {
				shown = item.cells.length - 1;
				break;
			}
		}
		item.row.classList.remove( 'countdown_show1', 'countdown_show2', 'countdown_show3',
			'countdown_show4', 'countdown_show5', 'countdown_show6', 'countdown_show7' );
		if ( shown > 0 ) {
			item.row.classList.add( 'countdown_show' + shown );
		}
	}

	function renderCells( item, nowMs ) {
		if ( item.done ) {
			return;
		}
		var diff = Math.round( ( item.targetMs - nowMs ) / 1000 );

		if ( diff > 0 ) {
			item.started = false;
			writeCells( item, periodCells( nowMs, item ) );
			return;
		}

		// Reached zero: hold the 00:00:00 state and let the owning surface react
		// (old jquery-countdown fired onExpiry exactly once here).
		if ( ! item.started ) {
			item.started = true;
			item.done    = true;
			writeCells( item, periodCells( nowMs, item ) );
			try {
				item.root.dispatchEvent( new CustomEvent( ZERO_EVENT, { bubbles: true } ) );
			} catch ( e ) {
				var evt = document.createEvent( 'Event' );
				evt.initEvent( ZERO_EVENT, true, false );
				item.root.dispatchEvent( evt );
			}
		}
	}

	function render( item, nowMs ) {
		if ( item.blocks ) {
			renderCells( item, nowMs );
			return;
		}

		var diff = Math.round( ( item.targetMs - nowMs ) / 1000 );

		if ( diff > 0 ) {
			if ( item.started ) {
				item.started = false;
				item.root.classList.remove( 'wi-event-countdown--elapsed', 'wi-event-countdown--started' );
				if ( item.label ) {
					item.label.textContent = item.labelText;
				}
			}
			write( item, formatRemaining( diff, item.precision ) );
			return;
		}

		if ( ! item.started ) {
			item.started = true;
			item.root.classList.add( item.showElapsed ? 'wi-event-countdown--elapsed' : 'wi-event-countdown--started' );
			if ( item.label ) {
				if ( item.showElapsed ) {
					item.label.textContent = item.elapsedLabel;
				} else {
					item.label.textContent = '';
				}
			}
		}

		if ( item.showElapsed ) {
			write( item, formatElapsed( -diff ) );
		} else {
			write( item, item.startedLabel );
		}
	}

	function parseCells( el, row ) {
		var cells  = [];
		var units  = row.querySelectorAll( '.countdown_section[data-wi-cd-unit]' );
		var i, sec, amount, unit, label1, labelN, labelNode, nodes, j;

		for ( i = 0; i < units.length; i++ ) {
			sec    = units[ i ];
			amount = sec.querySelector( '.countdown_amount' );
			unit   = sec.getAttribute( 'data-wi-cd-unit' );
			if ( ! amount || ! unit ) {
				continue;
			}
			label1 = sec.getAttribute( 'data-wi-cd-label-one' ) || '';
			labelN = sec.getAttribute( 'data-wi-cd-label-many' ) || '';
			labelNode = null;
			nodes = sec.childNodes;
			for ( j = 0; j < nodes.length; j++ ) {
				if ( 3 === nodes[ j ].nodeType && nodes[ j ].nodeValue && nodes[ j ].nodeValue.replace( /\s/g, '' ).length > 0 ) {
					labelNode = nodes[ j ];
					break;
				}
			}
			cells.push( {
				el:         sec,
				unit:       unit,
				amount:     amount,
				label1:     label1,
				labelN:     labelN,
				labelNode:  labelNode,
				hidden:     false,
				lastAmount: null,
				lastLabel:  null
			} );
		}

		return cells;
	}

	function add( el ) {
		if ( el.classList.contains( 'wi-event-countdown--ready' ) ) {
			return;
		}

		var target = parseInt( el.getAttribute( 'data-wi-cd-target-unix' ), 10 );
		if ( ! target || target <= 0 ) {
			return;
		}

		var value = el.querySelector( '.wi-event-countdown-value' );
		var row   = el.querySelector( '.countdown_row' );
		var cells = ( ! value && row ) ? parseCells( el, row ) : [];
		if ( ! value && ! cells.length ) {
			return;
		}

		var server = parseInt( el.getAttribute( 'data-wi-cd-server-unix' ), 10 );
		var label  = el.querySelector( '.wi-event-countdown-label' );

		var item = {
			root:         el,
			value:        value,
			blocks:       ! value && !! cells.length,
			cells:        cells,
			row:          row,
			label:        label,
			labelText:    label ? label.textContent : '',
			elapsedLabel: el.getAttribute( 'data-wi-cd-elapsed-label' ) || '',
			startedLabel: el.getAttribute( 'data-wi-cd-started-label' ) || '',
			precision:    el.getAttribute( 'data-wi-cd-precision' ) || 'second',
			showElapsed:  '1' === el.getAttribute( 'data-wi-cd-elapsed' ),
			// Browser clocks are often minutes off. Measure the offset once, then
			// stay on the local clock: no repeated server calls at any attendee count.
			skewMs:       server > 0 ? ( Date.now() - ( server * 1000 ) ) : 0,
			targetMs:     target * 1000,
			started:      false,
			done:         false,
			last:         null
		};

		el.classList.add( 'wi-event-countdown--ready' );
		items.push( item );
		render( item, Date.now() - item.skewMs );
		start();
	}

	function tick() {
		if ( document.hidden ) {
			return;
		}
		var i;
		for ( i = 0; i < items.length; i++ ) {
			render( items[ i ], Date.now() - items[ i ].skewMs );
		}
	}

	/**
	 * Replace a countdown's target and server time, then tick from the new numbers.
	 *
	 * The page may have been rendered minutes or days before this runs (page cache), and the
	 * webinar may have been moved since. Without this, the only way to correct a cached
	 * countdown would be a fresh PHP render per visitor.
	 *
	 * @param {Element} el   Countdown root (or any element carrying the data attributes).
	 * @param {Object}  opts { target: unix seconds, server: unix seconds, showElapsed: bool }
	 */
	function set( el, opts ) {
		opts = opts || {};
		var target = parseInt( opts.target, 10 );
		if ( ! el || ! target || target <= 0 ) {
			return;
		}
		var item = null;
		var i;
		for ( i = 0; i < items.length; i++ ) {
			if ( items[ i ].root === el ) {
				item = items[ i ];
				break;
			}
		}

		if ( ! item ) {
			el.setAttribute( 'data-wi-cd-target-unix', String( target ) );
			if ( opts.server ) {
				el.setAttribute( 'data-wi-cd-server-unix', String( parseInt( opts.server, 10 ) ) );
			}
			el.classList.remove( 'wi-event-countdown--ready' );
			add( el );
			return;
		}

		item.targetMs = target * 1000;
		if ( opts.server ) {
			item.skewMs = Date.now() - ( parseInt( opts.server, 10 ) * 1000 );
		}
		if ( 'boolean' === typeof opts.showElapsed ) {
			item.showElapsed = opts.showElapsed;
		}
		item.started = false;
		item.done    = false;
		item.last    = null;
		el.classList.remove( 'wi-event-countdown--elapsed', 'wi-event-countdown--started' );
		if ( item.label ) {
			item.label.textContent = item.labelText;
		}
		render( item, Date.now() - item.skewMs );
		start();
	}

	function start() {
		if ( timer || ! items.length ) {
			return;
		}
		timer = window.setInterval( tick, 1000 );
	}

	function init( root ) {
		var scope = root && root.querySelectorAll ? root : document;
		var nodes = scope.querySelectorAll( SELECTOR );
		var i;
		for ( i = 0; i < nodes.length; i++ ) {
			add( nodes[ i ] );
		}
	}

	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden ) {
			tick();
		}
	} );

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init( document );
		} );
	} else {
		init( document );
	}

	// Public hook for markup inserted after page load (grid filtering, AJAX panels).
	window.wiEventCountdownInit = init;

	// Public hook for a corrected schedule on a cached page (see inc/lp/js/wi-live-channel.js).
	window.wiEventCountdownSet = set;
}() );
