/**
 * #A1DASHASYNC — our dashboard widgets: fixed-size skeleton first, content streamed in after.
 *
 * Loads one widget after the other (never six requests at once) and keeps the reserved height,
 * so the dashboard paints immediately and nothing moves while the content arrives.
 */
( function () {
	'use strict';

	var cfg = window.wiDashAsync || {};
	var queue = Array.prototype.slice.call( document.querySelectorAll( '[data-wi-async]' ) );
	if ( ! queue.length || ! cfg.ajaxUrl ) {
		return;
	}

	var EVENT = 'wi:dashboard-widget-loaded';
	var i18n = cfg.i18n || {};
	var WIDE = '(min-width: 783px)';

	/**
	 * Reserved size, per layout: the narrow dashboard stacks the KPI cards, so our widgets are
	 * taller there. Picking the matching value keeps the placeholder almost exactly as tall as
	 * the content — nothing below it moves when the content arrives.
	 */
	function applyReservedHeight( el ) {
		var narrow = parseInt( el.getAttribute( 'data-wi-async-height' ), 10 ) || 0;
		var wide = parseInt( el.getAttribute( 'data-wi-async-height-wide' ), 10 ) || narrow;
		var use = window.matchMedia && window.matchMedia( WIDE ).matches ? wide : narrow;
		if ( use > 0 ) {
			el.style.minHeight = use + 'px';
		}
	}

	function applyReservedHeights() {
		queue.forEach( applyReservedHeight );
	}

	applyReservedHeights();
	try {
		if ( window.matchMedia ) {
			window.matchMedia( WIDE ).addEventListener( 'change', applyReservedHeights );
		}
	} catch ( e ) {
		// Older engines: no listener, the server-side default stays.
	}

	function setNote( el, text, isError ) {
		var note = el.querySelector( '.wi-dash-async__note' );
		if ( ! note ) {
			note = document.createElement( 'p' );
			note.className = 'wi-dash-async__note';
			el.appendChild( note );
		}
		note.textContent = text || '';
		note.hidden = ! text;
		el.classList.toggle( 'is-error', !! isError );
	}

	function load( el ) {
		var id = el.getAttribute( 'data-wi-async' );
		var body = new FormData();
		body.append( 'action', 'wi_dash_widget' );
		body.append( 'widget', id );
		body.append( 'nonce', cfg.nonce || el.getAttribute( 'data-wi-async-nonce' ) || '' );

		return window
			.fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) {
				return r.json();
			} )
			.then( function ( res ) {
				if ( ! res || ! res.success || ! res.data || typeof res.data.html !== 'string' ) {
					throw new Error( 'bad response' );
				}
				el.innerHTML = res.data.html;
				el.classList.remove( 'is-loading', 'is-error' );
				el.classList.add( 'is-loaded' );
				// The reserved min-height stays on the container on purpose.
				document.dispatchEvent( new CustomEvent( EVENT, { detail: { widget: id, el: el } } ) );
			} );
	}

	function fail( el ) {
		el.classList.remove( 'is-loading' );
		var text = i18n.error || 'Could not load this panel.';
		var label = i18n.retry || 'Try again';
		el.innerHTML = '<p class="wi-dash-async__note is-error">' + text + '</p><p><button type="button" class="button wi-dash-async__retry">' + label + '</button></p>';
		var btn = el.querySelector( '.wi-dash-async__retry' );
		if ( btn ) {
			btn.addEventListener( 'click', function () {
				el.innerHTML = '';
				el.classList.add( 'is-loading' );
				load( el ).catch( function () {
					fail( el );
				} );
			} );
		}
	}

	// One after the other: the first widget is visible almost immediately, the rest follow.
	( function next( i ) {
		if ( i >= queue.length ) {
			initAbChart();
			return;
		}
		var el = queue[ i ];
		el.classList.add( 'is-loading' );
		load( el )
			.catch( function () {
				fail( el );
			} )
			.then( function () {
				next( i + 1 );
			} );
	} )( 0 );

	/**
	 * "Webinar Idea (AI chat)" card: grow the field, swap mic ↔ send while typing, and hand the
	 * idea to the AI Agent. Its behavior used to live in an inline <script> inside the widget —
	 * which never ran, because the widget arrives over AJAX and is injected with innerHTML
	 * (inline scripts in injected HTML do not execute). So the arrow never appeared and the mic
	 * click did nothing. Same wiring as the A/B chart: run it here, after the widget loaded.
	 */
	function initIdeaChat( scope ) {
		var root = ( scope || document ).querySelector( '.wi-idea-chat' );
		if ( ! root ) {
			return;
		}
		var ta = root.querySelector( '.wi-idea-chat-input' );
		var btn = root.querySelector( '.wi-idea-chat-send' );
		var mic = root.querySelector( '.wi-idea-chat-mic' );
		var hint = root.closest( '.inside' ) && root.closest( '.inside' ).querySelector( '.wi-idea-chat-hint' );
		if ( ! ta || ! btn || root.getAttribute( 'data-wi-idea-ready' ) === '1' ) {
			return;
		}
		root.setAttribute( 'data-wi-idea-ready', '1' );

		var adminUrl = root.getAttribute( 'data-admin-url' ) || '';
		var MAX = 120;

		function grow() {
			ta.style.height = 'auto';
			var next = Math.min( ta.scrollHeight, MAX );
			ta.style.height = next + 'px';
			ta.style.overflowY = ta.scrollHeight > MAX ? 'auto' : 'hidden';
		}
		function hasText() {
			return !! ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
		}
		// The mic stays visible at all times (verified decision 2026-09-08): it opens the AI Agent
		// and starts dictation. Only the send arrow appears/disappears with text. Hiding the mic
		// while typing would force the host to clear the field just to speak.
		function sync() {
			btn.hidden = ! hasText();
		}
		function send() {
			var val = ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
			if ( ! val ) {
				if ( hint ) {
					hint.hidden = false;
				}
				return;
			}
			var q = new URLSearchParams();
			q.set( 'page', 'webinarignition_agent' );
			q.set( 'wi_idea', val );
			q.set( 'wi_idea_send', '1' );
			window.location.href = adminUrl + '?' + q.toString();
		}
		ta.addEventListener( 'input', function () {
			grow();
			sync();
			if ( hint ) {
				hint.hidden = true;
			}
		} );
		ta.addEventListener( 'keydown', function ( ev ) {
			if ( ev.isComposing || 229 === ev.keyCode ) {
				return;
			}
			if ( 'Enter' === ev.key && ! ev.shiftKey && hasText() ) {
				ev.preventDefault();
				send();
			}
		} );
		btn.addEventListener( 'click', send );
		if ( mic ) {
			mic.addEventListener( 'click', function () {
				// The mic starts a NEW webinar (?wi_idea_new=1) and begins recording (?wi_mic=1).
				// Typed text stays untouched in the dashboard field.
				var q = new URLSearchParams();
				q.set( 'page', 'webinarignition_agent' );
				q.set( 'wi_mic', '1' );
				q.set( 'wi_idea_new', '1' );
				window.location.href = adminUrl + '?' + q.toString();
			} );
		}
		grow();
		sync();
	}

	/**
	 * A/B split-test widget: its chart data travels in a data attribute of the widget wrapper,
	 * so the chart is built here — after the widget was injected. (Inline scripts inside injected
	 * HTML never run, and inline footer scripts are lost when the page response is truncated.)
	 */
	function initAbChart() {
		var wrap = document.querySelector( '.wi-optin-ab-dashboard-widget[data-wi-ab-chart]' );
		if ( ! wrap ) {
			return;
		}
		if ( ! window.Chart ) {
			window.setTimeout( initAbChart, 500 ); // Chart.js (CDN) may still be on its way
			return;
		}
		var canvas = wrap.querySelector( 'canvas' );
		if ( ! canvas || canvas.getAttribute( 'data-wi-ab-done' ) === '1' ) {
			return;
		}
		var chartData = null;
		try {
			chartData = JSON.parse( wrap.getAttribute( 'data-wi-ab-chart' ) || 'null' );
		} catch ( e ) {
			chartData = null;
		}
		if ( ! chartData || ! chartData.labels ) {
			return;
		}
		canvas.setAttribute( 'data-wi-ab-done', '1' );
		var wiCrossGrid = {
			id: 'wiCrossGrid',
			beforeDatasetsDraw: function ( chart ) {
				var area = chart.chartArea;
				var xs = chart.scales.x;
				var ys = chart.scales.y;
				if ( ! area || ! xs || ! ys ) {
					return;
				}
				var arm = 2.5;
				var ctx = chart.ctx;
				ctx.save();
				ctx.strokeStyle = '#d0d5dd';
				ctx.lineWidth = 1;
				ctx.lineCap = 'round';
				ctx.beginPath();
				for ( var i = 0; i < xs.ticks.length; i++ ) {
					var x = xs.getPixelForTick( i );
					if ( x < area.left || x > area.right ) {
						continue;
					}
					for ( var j = 0; j < ys.ticks.length; j++ ) {
						var y = ys.getPixelForValue( ys.ticks[ j ].value );
						if ( y < area.top || y > area.bottom ) {
							continue;
						}
						ctx.moveTo( x - arm, y );
						ctx.lineTo( x + arm, y );
						ctx.moveTo( x, y - arm );
						ctx.lineTo( x, y + arm );
					}
				}
				ctx.stroke();
				ctx.restore();
			}
		};
		new window.Chart( canvas, {
			type: 'line',
			plugins: [ wiCrossGrid ],
			data: {
				labels: chartData.labels,
				datasets: [
					{ label: 'Yes', data: chartData.connect, borderColor: '#1f8f45', backgroundColor: 'rgba(31,143,69,0.12)', tension: 0.25 },
					{ label: 'Page', data: chartData.impression, borderColor: '#2271b1', backgroundColor: 'rgba(34,113,177,0.12)', tension: 0.25 },
					{ label: 'No', data: chartData.skip, borderColor: '#d9822b', backgroundColor: 'rgba(217,130,43,0.12)', tension: 0.25 }
				]
			},
			options: {
				maintainAspectRatio: false,
				responsive: true,
				plugins: { legend: { position: 'bottom' } },
				scales: {
					x: { grid: { display: false }, border: { display: false } },
					y: { beginAtZero: true, ticks: { precision: 0 }, grid: { display: false }, border: { display: false } }
				}
			}
		} );
	}

	/**
	 * A/B widget compact peek (#A1ABCOMPACT): the chart and its legend stay visible; the variant
	 * table and the "Open full dashboard" link sit behind "Show more". Faithful port of the funnel
	 * widget's initPeek (600 ms dwell, 8 px tolerance, suppressed after unpin, close on leave) so
	 * every compact widget behaves the same.
	 */
	function initAbPeek() {
		var root = document.querySelector( '.wi-optin-ab-dashboard-widget' );
		if ( ! root || root.getAttribute( 'data-wi-ab-peek' ) === '1' ) {
			return;
		}
		var btn = root.querySelector( '.wi-ab-peek' );
		if ( ! btn ) {
			return;
		}
		root.setAttribute( 'data-wi-ab-peek', '1' );
		var label = root.querySelector( '.wi-ab-peek-label' );
		var abI18n = ( cfg.i18n || {} );
		var labelMore = abI18n.showMore || 'Show more';
		var labelLess = abI18n.showLess || 'Show less';
		var pinned = false;
		var dwellMs = 600;
		var moveTolerance = 8;
		var hoverTimer = null;
		var suppressed = false;
		var lastX = 0;
		var lastY = 0;

		function setOpen( open ) {
			root.classList.toggle( 'is-expanded', !! open );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			if ( label ) {
				label.textContent = open ? labelLess : labelMore;
			}
		}
		function clearDwell() {
			if ( hoverTimer ) {
				window.clearTimeout( hoverTimer );
				hoverTimer = null;
			}
		}
		function restartDwell() {
			clearDwell();
			if ( suppressed || root.classList.contains( 'is-hover-open' ) ) {
				return;
			}
			hoverTimer = window.setTimeout( function () {
				hoverTimer = null;
				root.classList.add( 'is-hover-open' );
			}, dwellMs );
		}

		setOpen( false );
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			pinned = ! pinned;
			setOpen( pinned );
			clearDwell();
			if ( ! pinned ) {
				suppressed = true;
				root.classList.remove( 'is-hover-open' );
			}
		} );

		if ( ! window.matchMedia || ! window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			return;
		}
		root.addEventListener( 'mouseenter', function ( e ) {
			suppressed = false;
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		root.addEventListener( 'mousemove', function ( e ) {
			if ( Math.abs( e.clientX - lastX ) < moveTolerance && Math.abs( e.clientY - lastY ) < moveTolerance ) {
				return;
			}
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		root.addEventListener( 'wheel', function () {
			restartDwell();
		}, { passive: true } );
		root.addEventListener( 'mouseleave', function () {
			clearDwell();
			suppressed = false;
			root.classList.remove( 'is-hover-open' );
		} );
	}

	document.addEventListener( EVENT, function ( event ) {
		if ( ! event.detail ) {
			return;
		}
		if ( event.detail.widget === 'wi_optin_ab_dashboard_widget' ) {
			// Peek first, and each in its own try: the table is hidden by CSS and only revealed
			// by initAbPeek, so a chart failure must not leave it unreachable.
			try {
				initAbPeek();
			} catch ( e ) {
				/* leave the CSS-hidden table hidden rather than throw */
			}
			try {
				initAbChart();
			} catch ( e ) {
				/* chart stays empty; the peek still works */
			}
		}
		if ( event.detail.widget === 'wi_dashboard_idea_chat' ) {
			initIdeaChat( event.detail.el );
		}
	} );
} )();
