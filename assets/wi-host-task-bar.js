/**
 * Host-only task strip (P136 #0l, reshaped 2026-09-24): shows/hides the #wi-host-task-bar markup
 * rendered by inc/wi-host-task-bar.php and turns a pill click into an entry point for the Mini
 * agent - the example instruction lands in the chat input, the chat opens, and NOTHING is sent
 * (the host still presses send, and may edit the wording first).
 *
 * Two things it deliberately owns:
 *   - Pills: window.wiFeaOpenWithText(text) is the Mini agent's small public entry (defined in
 *     assets/wi-frontend-edit-agent.js). When it is missing (Mini not enqueued on this screen) the
 *     pill keeps its plain <a href> deep-link as the fallback, so no click ever dead-ends.
 *   - Collapse: the strip starts open as before, but collapsing remembers the state only for this
 *     browser tab session and always leaves a small toggle icon by the Mini agent to open it again
 *     (no more silent, permanent-feeling dismissal).
 *
 * Vanilla JS on purpose: no jQuery dependency for a small widget.
 */
( function () {
	'use strict';

	function ready( fn ) {
		if ( 'loading' === document.readyState ) {
			document.addEventListener( 'DOMContentLoaded', fn );
		} else {
			fn();
		}
	}

	ready( function () {
		var bar = document.getElementById( 'wi-host-task-bar' );
		if ( ! bar || 'undefined' === typeof window.wiHostTaskBarData ) {
			return;
		}
		var toggle = document.getElementById( 'wi-host-task-bar-toggle' );

		var collapseKey = wiHostTaskBarData.collapseKey || '';

		function isCollapsed() {
			try {
				return !! ( collapseKey && window.sessionStorage && window.sessionStorage.getItem( collapseKey ) );
			} catch ( e ) {
				return false;
			}
		}
		function rememberCollapsed( collapsed ) {
			try {
				if ( ! collapseKey || ! window.sessionStorage ) {
					return;
				}
				if ( collapsed ) {
					window.sessionStorage.setItem( collapseKey, '1' );
				} else {
					window.sessionStorage.removeItem( collapseKey );
				}
			} catch ( e ) {
				// sessionStorage unavailable (private mode / disabled) - the state simply will not
				// persist for this tab; the strip still opens/closes for this view.
			}
		}
		function expand() {
			bar.removeAttribute( 'hidden' );
			if ( toggle ) {
				toggle.setAttribute( 'hidden', 'hidden' );
			}
			rememberCollapsed( false );
		}
		function collapse() {
			bar.setAttribute( 'hidden', 'hidden' );
			if ( toggle ) {
				toggle.removeAttribute( 'hidden' );
			}
			rememberCollapsed( true );
		}

		if ( isCollapsed() ) {
			if ( toggle ) {
				toggle.removeAttribute( 'hidden' );
			}
		} else {
			expand();
		}

		var collapseBtn = bar.querySelector( '.wi-host-task-bar__collapse' );
		if ( collapseBtn ) {
			collapseBtn.addEventListener( 'click', collapse );
		}
		if ( toggle ) {
			toggle.addEventListener( 'click', expand );
		}

		// Pill click: if the Mini agent exposes its open-with-text entry, fill the input and open the
		// chat instead of navigating - and never send. Otherwise fall through to the real href.
		bar.addEventListener( 'click', function ( ev ) {
			var pill = ev.target && ev.target.closest ? ev.target.closest( '.wi-host-task-bar__pill' ) : null;
			if ( ! pill ) {
				return;
			}
			if ( 'function' !== typeof window.wiFeaOpenWithText ) {
				return; // no Mini here → let the <a href> deep-link do its job.
			}
			var text = pill.getAttribute( 'data-text' ) || '';
			if ( ! text ) {
				return;
			}
			var handled = false;
			try {
				handled = window.wiFeaOpenWithText( text ) !== false;
			} catch ( e ) {
				handled = false;
			}
			if ( handled ) {
				ev.preventDefault();
			}
		} );

		// Mark that a Mini was on this screen at load time (diagnostics only; the click check above
		// is the real guard, so a Mini that appears later still works).
		bar.setAttribute( 'data-wi-fea', ( 'function' === typeof window.wiFeaOpenWithText ) ? '1' : '0' );
	} );
}() );
