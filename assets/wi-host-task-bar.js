/**
 * Host-only task strip (P136 #0l): shows/hides the #wi-host-task-bar markup rendered by
 * inc/wi-host-task-bar.php and remembers a dismissal only for the current browser tab session
 * (sessionStorage), so the strip reappears on the next visit while the tasks are still open -
 * no permanent hide. Vanilla JS on purpose: no jQuery dependency for a three-link widget.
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

		var dismissKey = wiHostTaskBarData.dismissKey || '';
		var dismissed  = false;
		try {
			dismissed = !! ( dismissKey && window.sessionStorage && window.sessionStorage.getItem( dismissKey ) );
		} catch ( e ) {
			dismissed = false;
		}
		if ( dismissed ) {
			return;
		}

		bar.removeAttribute( 'hidden' );

		var dismissBtn = bar.querySelector( '.wi-host-task-bar__dismiss' );
		if ( dismissBtn ) {
			dismissBtn.addEventListener( 'click', function () {
				bar.setAttribute( 'hidden', 'hidden' );
				try {
					if ( dismissKey && window.sessionStorage ) {
						window.sessionStorage.setItem( dismissKey, '1' );
					}
				} catch ( e ) {
					// sessionStorage unavailable (private mode / disabled) - dismissal just
					// will not persist for this tab; the strip will simply show again next time.
				}
			} );
		}
	} );
}() );
