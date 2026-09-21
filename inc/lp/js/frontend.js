(function( $ ) {
	// intl-tel-input v29.2.3 (2026-09-07) — the upstream jQuery-plugin API (0.9.13) was removed;
	// v29 is vanilla JS: window.intlTelInput(input, options). The shipped build bundles the
	// libphonenumber utils, so validation and E.164 output are synchronous.
	//
	// What this does for the participant (§15):
	//   - country auto-detection (same ipinfo.io provider the 0.9.13 init used; one request per
	//     page, cached; on failure the field falls back to an iso2 the page explicitly declared
	//     via data-wi-country on a .wi_phone_number element — e.g. the webinar's own country —
	//     and only if none is declared it keeps the neutral globe state, where the visitor can
	//     still pick a country or type the full +<country-code> number),
	//   - live formatting + strict digit input,
	//   - on submit (registration-page.js / after-footer.js) the number is validated and the
	//     E.164 form (e.g. +491512345678) is what reaches the database / CRM / WhatsApp.
	//
	// Graceful degradation: if the library does not load, the plain <input type="tel"> keeps
	// working exactly as before (server-side fallback unchanged). If init throws for one field,
	// that field is left untouched — a phone input must never block registration.

	function wiInitIntlTelInput() {
		if ( typeof window.intlTelInput !== 'function' ) {
			return;
		}

		var inputs = document.querySelectorAll( '.wi_phone_number' );
		if ( ! inputs.length ) {
			return;
		}

		// Shared, cached lookup: every enhanced field on the page resolves against one request
		// (intl-tel-input v29 resolves a single auto-country per page anyway). On failure the
		// page may declare a fallback iso2 via data-wi-country on a .wi_phone_number element
		// (e.g. the webinar's own country once the host stores one). Without a declared,
		// well-formed two-letter code the field keeps the neutral globe state — a country is
		// never guessed.
		var countryPromise = null;
		function wiDeclaredFallbackCountry() {
			var phoneField = document.querySelector( '.wi_phone_number' );
			var declared = ( phoneField && phoneField.dataset ) ? phoneField.dataset.wiCountry : '';
			return ( declared && /^[A-Za-z]{2}$/.test( declared ) ) ? declared.toLowerCase() : '';
		}
		function wiLookupCountry() {
			if ( ! countryPromise ) {
				countryPromise = fetch( window.location.protocol + '//ipinfo.io/json', {
					signal: ( typeof AbortSignal !== 'undefined' && AbortSignal.timeout )
						? AbortSignal.timeout( 6000 )
						: undefined
				} )
					.then( function ( res ) {
						if ( ! res.ok ) {
							throw new Error( 'ipinfo status ' + res.status );
						}
						return res.json();
					} )
					.then( function ( data ) {
						// data.country is the visitor's real country; only when it is missing
						// ('' is not a valid iso2 → the library would go neutral) use the page's
						// declared fallback, never a guess.
						return ( data && data.country )
							? String( data.country ).toLowerCase()
							: wiDeclaredFallbackCountry();
					} )
					.catch( function () {
						return wiDeclaredFallbackCountry();
					} );
			}
			return countryPromise;
		}

		var i;
		for ( i = 0; i < inputs.length; i++ ) {
			var input = inputs[ i ];
			// Never double-init (markup can be re-scanned by cache/optimizer plugins).
			if ( input.dataset.wiIti === '1' || input.closest( '.iti' ) ) {
				continue;
			}
			try {
				window.intlTelInput( input, {
					// Defaults of 29.2.3 already deliver what WhatsApp/CRM need:
					// separateDialCode, countrySelectorMode AUTO (fullscreen on narrow
					// screens), strictMode, formatAsYouType — left untouched here.
					initialCountryLookup: wiLookupCountry
				} );
				input.dataset.wiIti = '1';
			} catch ( initErr ) {
				// Never break the registration form because a field enhancement failed.
			}
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', wiInitIntlTelInput );
	} else {
		wiInitIntlTelInput();
	}

})( jQuery );
