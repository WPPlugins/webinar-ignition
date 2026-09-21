/* WebinarIgnition — shared agent focus module.
 *
 * One implementation for every surface that wants the calm focus mode: the admin
 * agent (standalone page AND the editor-iframe embed) and, later, the frontend
 * prompter. Vanilla JS, ES5, no jQuery — the surface only has to carry the data
 * attributes below; nothing is glued to class names.
 *
 * Contract (markup):
 *   [data-wi-focus-root]      the element that receives the toggled class
 *                             "wi-agent-focus".
 *   [data-wi-focus-composer]  the input field; focus/click/input inside it turns
 *                             the focus on.
 *   [data-wi-focus-toggle]    optional button. If present its labels/icons are
 *                             toggled; if absent the module creates a floating
 *                             "Show sidebar" restore button itself.
 *   [data-wi-focus-hide]      elements hidden while the focus is on (header/intro).
 *
 * Behaviour: auto-enter on focus/click/input in the composer; leave via the
 * button and via Escape. cfg.enabled === false makes it inert. Missing root or
 * composer -> nothing happens, nothing is created.
 */
( function () {
	'use strict';

	if ( window.WIAgentShared ) {
		return;
	}

	function pick( selector, scope ) {
		if ( ! selector ) {
			return null;
		}
		return ( scope || document ).querySelector( selector );
	}

	function setup( cfg ) {
		cfg = cfg || {};
		if ( false === cfg.enabled ) {
			return null;
		}

		var root = null;
		if ( cfg.root && cfg.root.nodeType === 1 ) {
			root = cfg.root;
		} else if ( 'string' === typeof cfg.root && cfg.root ) {
			root = pick( cfg.root );
		} else {
			root = pick( '[data-wi-focus-root]' );
		}
		if ( ! root ) {
			return null;
		}

		var composer = pick( '[data-wi-focus-composer]', root ) || pick( '[data-wi-focus-composer]' );
		if ( ! composer ) {
			return null;
		}

		// Idempotent: a second call only refreshes the labels/options.
		if ( root.__wiAgentFocusCtl ) {
			root.__wiAgentFocusCtl.configure( cfg );
			return root.__wiAgentFocusCtl;
		}

		var toggle = pick( '[data-wi-focus-toggle]', root ) || pick( '[data-wi-focus-toggle]' );
		var restore = null;
		var enterLabel = cfg.enter || 'Focus mode';
		var exitLabel = cfg.exit || 'Exit focus mode';
		// The sidebar stays visible in focus mode (frontend parity), so the floating button
		// leaves the focus — it does not "show" a sidebar that was never hidden.
		var restoreLabel = cfg.restore || exitLabel;

		function applyToggle() {
			if ( ! toggle ) {
				return;
			}
			var active = root.classList.contains( 'wi-agent-focus' );
			var onIcon = toggle.querySelector( '.wi-agent-focus-icon--on' );
			var offIcon = toggle.querySelector( '.wi-agent-focus-icon--off' );
			if ( onIcon ) { onIcon.hidden = active; }
			if ( offIcon ) { offIcon.hidden = ! active; }
			var label = active ? exitLabel : enterLabel;
			toggle.title = label;
			toggle.setAttribute( 'aria-label', label );
		}

		function createRestore() {
			if ( restore || toggle ) {
				return;
			}
			restore = document.createElement( 'button' );
			restore.type = 'button';
			restore.className = 'wi-agent-focus-restore';
			restore.textContent = restoreLabel;
			restore.setAttribute( 'aria-label', restoreLabel );
			restore.addEventListener( 'click', function () { set( false ); } );
			( root.parentNode || document.body ).appendChild( restore );
		}

		function removeRestore() {
			if ( restore && restore.parentNode ) {
				restore.parentNode.removeChild( restore );
			}
			restore = null;
		}

		function set( on ) {
			on = !! on;
			if ( root.classList.contains( 'wi-agent-focus' ) === on ) {
				return;
			}
			root.classList.toggle( 'wi-agent-focus', on );
			if ( on ) {
				createRestore();
				// A short pop on the toggle makes the switch visible (and shows where to come back).
				if ( toggle ) {
					toggle.classList.remove( 'wi-agent-focus-pop' );
					void toggle.offsetWidth;
					toggle.classList.add( 'wi-agent-focus-pop' );
				}
			} else {
				removeRestore();
			}
			applyToggle();
		}

		function enter() {
			set( true );
		}

		function onKey( ev ) {
			if ( 'Escape' === ev.key && root.classList.contains( 'wi-agent-focus' ) ) {
				set( false );
			}
		}

		composer.addEventListener( 'focus', enter );
		composer.addEventListener( 'click', enter );
		composer.addEventListener( 'input', enter );
		if ( toggle ) {
			toggle.addEventListener( 'click', function () {
				set( ! root.classList.contains( 'wi-agent-focus' ) );
			} );
		}
		document.addEventListener( 'keydown', onKey );

		function configure( next ) {
			next = next || {};
			if ( next.enter ) { enterLabel = next.enter; }
			if ( next.exit ) { exitLabel = next.exit; }
			if ( next.restore ) {
				restoreLabel = next.restore;
				if ( restore ) {
					restore.textContent = restoreLabel;
					restore.setAttribute( 'aria-label', restoreLabel );
				}
			}
			applyToggle();
		}

		var ctl = {
			set: set,
			enter: enter,
			exit: function () { set( false ); },
			isActive: function () { return root.classList.contains( 'wi-agent-focus' ); },
			configure: configure,
			destroy: function () {
				document.removeEventListener( 'keydown', onKey );
				removeRestore();
			}
		};
		root.__wiAgentFocusCtl = ctl;
		return ctl;
	}

	function init() {
		var roots = document.querySelectorAll( '[data-wi-focus-root]' );
		for ( var i = 0; i < roots.length; i++ ) {
			if ( ! roots[ i ].__wiAgentFocusCtl ) {
				setup( { root: roots[ i ] } );
			}
		}
	}

	window.WIAgentShared = {
		version: 1,
		focus: setup,
		init: init
	};

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
