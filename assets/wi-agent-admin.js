/**
 * WebinarIgnition AI Agent admin UI (#A1119 / #A1124 / #A1125).
 *
 * Plan-preview-before-write client for the wi/v1 agent REST surface. Speech
 * input (Web Speech API) fills the same textarea used by the typed flow.
 */
( function () {
	'use strict';

	if ( typeof window.wiAgent === 'undefined' ) {
		return;
	}

	var cfg = window.wiAgent;

	function wiCfgTruthy( val ) {
		if ( val === true || val === 1 || val === '1' ) {
			return true;
		}
		if ( val === false || val === 0 || val === '0' || val === '' || val === null || typeof val === 'undefined' ) {
			return false;
		}
		return !! val;
	}

	function isWhisperAutoLang() {
		return wiCfgTruthy( cfg.speechWhisperAutoLang );
	}

	var lastPlan = null;
	var planNeedsRepreviewAfterVersion = false;
	var planEnvelope = null;
	var lastApplyResult = null;
	var lastIntent = '';
	// #AT-2: a live build with no date at all used to stamp the silent 14-day guess straight onto
	// a public page (see #AT below in wiCanonicalIntentFromFacts). This flags "we already asked for
	// the date in this conversation" so wiRunBuildHandoff() interrupts the FIRST such build to ask,
	// but never blocks the host in a loop on the second attempt — reset alongside lastIntent.
	var wiAskedLiveDate = false;
	var previewInFlight = false;
	var previewAbortCtrl = null;
	// FIX #sendhang (Tobias 2026-09-29: "es schickt nicht ab, wenn etwas bei Create eingegeben
	// wurde"). Measured cause: doChatTurn() never sends while wiAgentBusy() is true — it QUEUES
	// the message and only prints a note. wiAgentBusy() reads previewInFlight, and that flag was
	// reset in exactly one place: doChatTurn()'s .finally, and there only `if ( previewAbortCtrl
	// === myCtrl )`. Every path that clears/overwrites previewAbortCtrl first (an early return, a
	// second turn replacing the controller, a browser without AbortController) left the flag TRUE
	// forever: the arrow appeared, typing worked, and every send was silently swallowed into the
	// queue. The stamp below lets the SAME flag heal itself instead of trusting every path to
	// remember the reset — the turn that owns it also owns the release.
	var wiChatTurnStartedAt = 0;
	// Upper bound for one chat turn. MUST sit behind the request's own deadline below
	// (chatDeadline = WI_BUILDING_HARD_CAP_MS + 10000), or a perfectly healthy long turn would be
	// declared dead while it is still running — and the next send would start a SECOND request in
	// parallel. The value is assigned only AFTER WI_BUILDING_HARD_CAP_MS is defined (see there);
	// a `var` assignment up here would read `undefined` (hoisting) and the net would never fire.
	var WI_CHAT_TURN_MAX_MS = 0;
	function wiChatTurnIsStale() {
		return !! previewInFlight && wiChatTurnStartedAt > 0 && ( Date.now() - wiChatTurnStartedAt ) > WI_CHAT_TURN_MAX_MS;
	}
	// Releases the turn. `ctrl` is the controller that owns the flag: without it (or with a
	// matching one) the release always happens — a missing/foreign controller must never keep
	// the composer locked.
	function wiReleaseChatTurn( ctrl ) {
		if ( ctrl && previewAbortCtrl && previewAbortCtrl !== ctrl ) { return false; }
		if ( ! previewInFlight && ! previewAbortCtrl ) { return false; }
		previewInFlight = false;
		previewAbortCtrl = null;
		wiChatTurnStartedAt = 0;
		return true;
	}
	var threadLog = [];
	// §11u Befund 3: die Nachricht, fuer die die Seite schon einmal selbst nachgefragt hat.
	var wiRetryTurnFor = '';
	var sessionRestoring = false;
	// Set while restoreAgentSessionFromServerIfEmpty()'s async server GET is in flight, so an
	// auto-send (?wi_idea_send=1) waits for the restore to land instead of being overwritten.
	var wiSessionRestorePending = false;
	var sessionHydrated = false;
	// Tobias 2026-11-13 (§9 Schritt 1): WordPress setzt den Nonce EINMAL beim Seitenaufbau
	// (inc/wi-agent-rest.php:4338), die Frist ist `nonce_life` = 86400 s. Danach antwortet die
	// Route 403 `rest_cookie_invalid_nonce` ("Cookie check failed"), und WordPress weist ab,
	// BEVOR der Handler laeuft: der Zug kostet keine freie Antwort, aber eine Erneuerung des
	// Nonce gibt es nicht. Deshalb merkt sich die Seite die Frage, laedt EINMAL neu und schickt
	// sie danach selbst. Der Merker liegt in sessionStorage, getrennt je Konto.
	var WI_RESEND_TURN_KEY = 'wiAgentResendTurn_u' + ( cfg.userId || 0 );
	// OPTIN-35 (Tobias 2026-11-14): die vierte Frage einer unverbundenen Seite wird gemerkt,
	// nicht abgewiesen. Eigener Schluessel, NICHT der Wiederhol-Schluessel oben: der gehoert zum
	// abgelaufenen Nonce und gilt nur 120 Sekunden. Dieser hier lebt, bis die Frage raus ist,
	// damit sie ein Neuladen und den Klick in der Bestaetigungsmail uebersteht. sessionStorage
	// ist je Tab: eine zweite Registerkarte bringt keine zweite gemerkte Frage mit.
	var WI_HELD_TURN_KEY = 'wiAgentHeldTurn_u' + ( cfg.userId || 0 );
	// Der lokale Zaehler der freien Antworten (OPTIN-35). Beim Aufbau aus der cfg, danach aus
	// jeder Antwort (res.free_turns) nachgezogen. Eine Zahl, die der Server fuehrt.
	var wiFreeTurns = cfg.freeTurns || { limit: 3, used: 0, remaining: 3 };
	var WI_NONCE_RELOAD_KEY = 'wiAgentNonceReloadAt_u' + ( cfg.userId || 0 );
	var WI_NONCE_RELOAD_WINDOW_MS = 120000;
	var WI_RESEND_TURN_MAX_AGE_MS = 120000;
	function wiSessionGetRaw( key ) {
		try { return window.sessionStorage.getItem( key ); } catch ( e ) { return null; }
	}
	function wiSessionSetRaw( key, val ) {
		try { window.sessionStorage.setItem( key, String( val ) ); } catch ( e ) {}
	}
	function wiSessionDropRaw( key ) {
		try { window.sessionStorage.removeItem( key ); } catch ( e ) {}
	}
	// Steht beim Laden eine gemerkte Frage an, ist DIESER Aufruf die Fortsetzung des
	// Gastgeber-Zugs, nicht der Dashboard-Knopf: die ?wi_idea_*-Parameter wegnehmen, sonst
	// schickt die Seite die Idee gleichzeitig noch einmal.
	var wiResumeTurnAfterReload = null;
	try {
		var wiResumeTurnRaw = wiSessionGetRaw( WI_RESEND_TURN_KEY );
		if ( wiResumeTurnRaw ) {
			var wiResumeTurnData = JSON.parse( wiResumeTurnRaw );
			var wiResumeTurnAge = Date.now() - ( parseInt( wiResumeTurnData && wiResumeTurnData.at, 10 ) || 0 );
			if ( wiResumeTurnData && wiResumeTurnData.message && wiResumeTurnAge <= WI_RESEND_TURN_MAX_AGE_MS ) {
				wiResumeTurnAfterReload = wiResumeTurnData;
				var wiResumeParams = new URLSearchParams( window.location.search );
				if ( wiResumeParams.has( 'wi_idea' ) || wiResumeParams.has( 'wi_idea_send' ) || wiResumeParams.has( 'wi_idea_new' ) ) {
					wiResumeParams.delete( 'wi_idea' );
					wiResumeParams.delete( 'wi_idea_send' );
					wiResumeParams.delete( 'wi_idea_new' );
					var wiResumeQuery = wiResumeParams.toString();
					try {
						window.history.replaceState( null, '', window.location.pathname + ( wiResumeQuery ? '?' + wiResumeQuery : '' ) + window.location.hash );
					} catch ( eHist ) {}
				}
			} else {
				wiSessionDropRaw( WI_RESEND_TURN_KEY );
			}
		}
	} catch ( eResume ) {
		wiResumeTurnAfterReload = null;
	}
	// The dashboard "Webinar Idea (AI chat)" card means: start a NEW webinar, never continue the
	// last session. It sends ?wi_idea_send=1 for the typed idea and ?wi_idea_new=1 for the mic
	// button. Read once here, before any restore, so neither the local draft nor the async server
	// restore can pull the old thread/target back in.
	var wiUrlStartsNewWebinar = false;
	try {
		var wiStartUrlParams = new URLSearchParams( window.location.search );
		wiUrlStartsNewWebinar = ( wiStartUrlParams.get( 'wi_idea_send' ) === '1' ) || ( wiStartUrlParams.get( 'wi_idea_new' ) === '1' );
	} catch ( eIdeaSend ) {
		wiUrlStartsNewWebinar = false;
	}
	var sessionSaveTimer = null;
	var sessionDraft = { webinarId: 0, title: '', topic: '' };
	// B1/#Regel4: real publish state per campaign id (string key), read from the
	// /agent/campaign-facts/{id} endpoint so the panel never has to guess "draft" before an
	// apply result exists.
	var wiCampaignPublishedMap = {};
	// #E-013 Teil 1 (2026-07-29): the ground truth for the selected campaign
	// (wi_agent_target_campaign_state — time/timezone/duration_minutes/…), as last returned by
	// either /agent/chat or /agent/campaign-facts/{id}. Facts-panel display prefers this over
	// facts.* (the host's in-progress conversational wish) for the same three fields — the model
	// already reads this on every turn, the panel used to have no way to.
	var wiTargetCampaignTruth = null;
	function wiSetTargetCampaignTruth( camp ) {
		wiTargetCampaignTruth = ( camp && 'object' === typeof camp ) ? camp : null;
	}
	var draftCart = [];
	var clarifyState = {
		questions: [],
		answers: {},
		index: 0,
		complete: true
	};
	var openPopoverId = null;
	var historyList = [];
	var historySaveTimer = null;
	var activeSessionId = '';
	// Fluid chat: a pending applicable change (build/improve) that the "Confirm & apply"
	// button can trigger, plus a light id->{title,type} map to seed the facts panel in improve mode.
	var wiPendingBuild = null;
	// P126/Punkt 7: every change of that state also changes what the step bar may promise, so it
	// runs through one setter instead of seven scattered assignments — a later assignment cannot
	// silently leave the bar looking "applied" while a proposal is still waiting.
	function wiSetPendingBuild( value ) {
		wiPendingBuild = value;
		wiSyncActionbarPending();
	}
	var wiWebinarMeta = {};
	var wiBuilding = false;
	// #A-async (2026-09-07, gemessen E2E Staging): wiPollBuildPending() ist ein aktiver
	// Selbst-Antrieb — jede Runde schickt genau EINEN Request und wartet dann ~3 s auf die
	// naechste. In dieser Pause ist wiBuildInFlightCount 0, und der Watchdog unten haelt genau
	// das fuer eine haengende Flagge und gibt den Bau frei ("stuck building state", im E2E-Lauf
	// nach ~30 s gemessen) — der Poll stirbt mitten im Long-Job. Das Flag sagt dem Watchdog:
	// hier laeuft absichtlich ein Poll-Loop mit Pausen, nicht anhaengen, sondern weiterzaehlen.
	var wiBuildPollActive = false;
	// #0v: watchdog for wiBuilding. The guard in wiRunBuildHandoff() only protects the host as long
	// as the flag reliably clears again — a flag stuck at true would lock the host out of building
	// entirely, which is worse than the duplicate it prevents. Every normal path clears it; this is
	// the last resort for a request that never settles at all (dead network, closed laptop lid).
	// Kept at/below the server-side dedupe window (wi_agent_apply_plan_dedupe_window, 3 min) so a
	// build retried after the watchdog still runs into the server latch if the create did go through.
	var wiBuildingTimer = null;
	// #task1 (2026-08-28, Prüfer-Befund 1): how long a build may run before the watchdog releases
	// it. The longest measured build was 10:27, so this hard cap is twice that — a build may take
	// its time, but a host is never locked out for the rest of the session.
	var WI_BUILDING_HARD_CAP_MS = 1200000; // 20 min
	// #task1: how often the watchdog re-checks a build that is still legitimately running.
	var WI_BUILDING_CHECK_MS = 30000; // 30 s
	// FIX #sendhang: the chat turn's own safety net, DERIVED from the request deadline so it can
	// never fire while the request is still alive (wiAgentBusy's stale check reads this).
	// chatDeadline = WI_BUILDING_HARD_CAP_MS + 10000; +30s keeps a margin behind it.
	WI_CHAT_TURN_MAX_MS = WI_BUILDING_HARD_CAP_MS + 30000;
	// #task1 (2026-08-28, Prüfer-Befund 1): the marker hangs on the REAL lifecycle of the build
	// requests, not on wiBuilding. wiBuildFetch() increments it right before each build fetch
	// (wi_preview_plan, then wi_apply_plan) and decrements it in .finally(), so it is reliably
	// back to 0 whether the request resolves, rejects or is aborted. A counter (not a boolean)
	// because the two fetches can overlap in flight — one .finally() must never free the other's
	// marker. The watchdog reads "> 0" as "a request is verifiably still running".
	var wiBuildInFlightCount = 0;
	// #task1: when the current build was armed; the watchdog measures its hard cap against this.
	var wiBuildStartedAt = 0;
	// #busy: single source of truth — is ANY turn / build / apply request in flight? Every chat
	// button that starts a new generation is gated on this (see wiSyncBusyState), so a click
	// during a running turn/build can never start a second one.
	function wiAgentBusy() {
		// FIX #sendhang: a previewInFlight nobody released must not lock the composer forever —
		// the same "stuck flag" idea the build watchdog above already uses. Checked here (the one
		// place every gate reads) so it heals for the button, Enter and the chip handlers alike.
		// The dead request is ABORTED first (#FUND-1, Prüfer 2026-09-29): releasing the flag alone
		// would let a zombie turn land its reply after the next one, or even fire a second
		// build handoff. Abort, then release.
		if ( wiChatTurnIsStale() ) {
			try { if ( previewAbortCtrl ) { previewAbortCtrl.abort(); } } catch ( e ) {}
			wiReleaseChatTurn( previewAbortCtrl );
		}
		return !! wiBuilding || !! previewInFlight || wiBuildInFlightCount > 0;
	}
	// #task3 (2026-08-28): the host's parked (generated, not yet approved) text pack, read once on
	// load via the read-only wi_agent_pending_texts tool. When its title matches the next build, we
	// offer to reuse those texts instead of generating (and billing) a second time after a reload.
	// It survives a browser restart because the pack lives in user meta server-side; this var is only
	// this page load's cached view of it. The ownership check stays where it always was (token vs.
	// user meta, hash_equals) — a token that does not belong to this host simply never reuses.
	var wiPendingTextsOffer = null;
	// #0§: chat turns doChatTurn() holds back while wiBuilding is true collect here instead of
	// reaching the agent against a webinar that does not exist yet. wiSetBuilding() drains this
	// the moment a build ends, see wiDrainQueuedChatMessages() further down.
	var wiQueuedChatMessages = [];
	// P2.11: show the "everything is in the right panel →" hint once, the first time facts appear.
	var wiFactsHintShown = false;
	// #0f: show the "select text to quote it" hint once ever per user (localStorage, not per session).
	var wiQuoteHintShown = false;

	function formatNumber( n ) {
		try {
			return Number( n ).toLocaleString();
		} catch ( e ) {
			return String( n );
		}
	}

	function closeAgentPopover() {
		if ( ! openPopoverId ) {
			return;
		}
		if ( 'wi-agent-popover-target' === openPopoverId ) {
			var $selClose = agentTargetJq();
			if ( $selClose && $selClose.data( 'select2' ) ) {
				$selClose.select2( 'close' );
			}
		}
		var pop = $( openPopoverId );
		if ( pop ) {
			pop.hidden = true;
		}
		document.querySelectorAll( '.wi-agent-toolbar-btn[aria-expanded="true"], .wi-agent-pill[aria-expanded="true"], .wi-agent-src[aria-expanded="true"]' ).forEach( function ( btn ) {
			btn.setAttribute( 'aria-expanded', 'false' );
		} );
		openPopoverId = null;
	}

	function positionAgentPopover( popoverId, anchorEl ) {
		var pop = $( popoverId );
		var shell = document.querySelector( '.wi-agent-shell' );
		if ( ! pop || ! anchorEl || ! shell ) {
			return;
		}
		var shellRect = shell.getBoundingClientRect();
		var anchorRect = anchorEl.getBoundingClientRect();
		var gap = 6;
		var preferAbove = anchorEl.closest( '.wi-agent-dock' ) || anchorEl.closest( '.wi-agent-composer-pills' );
		var popHeight = pop.offsetHeight;
		var spaceBelow = shellRect.bottom - anchorRect.bottom;
		var spaceAbove = anchorRect.top - shellRect.top;
		var openAbove = preferAbove || ( spaceBelow < popHeight + gap && spaceAbove > spaceBelow );
		var top;
		if ( openAbove ) {
			top = anchorRect.top - shellRect.top - popHeight - gap;
			pop.classList.add( 'wi-agent-popover--above' );
		} else {
			top = anchorRect.bottom - shellRect.top + gap;
			pop.classList.remove( 'wi-agent-popover--above' );
		}
		if ( top < 8 ) {
			top = 8;
		}
		var maxTop = Math.max( 8, shellRect.height - popHeight - 8 );
		if ( top > maxTop ) {
			top = maxTop;
		}
		var left = anchorRect.left - shellRect.left;
		var maxLeft = Math.max( 8, shellRect.width - pop.offsetWidth - 8 );
		if ( left > maxLeft ) {
			left = maxLeft;
		}
		if ( left < 8 ) {
			left = 8;
		}
		pop.style.top = top + 'px';
		pop.style.left = left + 'px';
	}

	function toggleAgentPopover( popoverId, anchorEl ) {
		if ( openPopoverId === popoverId ) {
			closeAgentPopover();
			return;
		}
		closeAgentPopover();
		var pop = $( popoverId );
		if ( ! pop || ! anchorEl ) {
			return;
		}
		pop.hidden = false;
		positionAgentPopover( popoverId, anchorEl );
		anchorEl.setAttribute( 'aria-expanded', 'true' );
		openPopoverId = popoverId;
		if ( 'wi-agent-popover-target' === popoverId ) {
			ensureAgentTargetSelect2();
			setTimeout( openAgentTargetSelect2, 60 );
		}
	}

	function agentTargetJq() {
		var sel = $( 'wi-agent-target' );
		if ( ! sel || typeof window.jQuery === 'undefined' || ! window.jQuery.fn.select2 ) {
			return null;
		}
		return window.jQuery( sel );
	}

	function ensureAgentTargetSelect2() {
		var $sel = agentTargetJq();
		if ( ! $sel || ! $sel.length ) {
			return;
		}
		var $parent = window.jQuery( '#wi-agent-popover-target' );
		if ( ! $parent.length ) {
			$parent = window.jQuery( document.body );
		}
		if ( $sel.data( 'select2' ) ) {
			return;
		}
		$sel.select2( {
			width: '100%',
			dropdownParent: $parent,
			dropdownCssClass: 'wi-agent-target-select2-dropdown',
			placeholder: cfg.i18n.targetSearchPlaceholder || 'Search webinars…',
			allowClear: true,
			templateResult: function ( data ) {
				if ( ! data.id ) {
					return data.text;
				}
				var el = data.element;
				if ( el && el.classList && el.classList.contains( 'wi-agent-target-hc' ) ) {
					return window.jQuery( '<span class="wi-agent-target-hc-label"></span>' ).text( data.text );
				}
				return data.text;
			}
		} );
		$sel.on( 'select2:open.wiAgentTarget', function () {
			var $pop = window.jQuery( '#wi-agent-popover-target' );
			$pop.children( '.select2-container' ).not( '.select2' ).css( {
				position: 'static',
				top: 'auto',
				left: 'auto',
				width: '100%'
			} );
			$pop.find( '.select2-dropdown' ).css( {
				position: 'relative',
				top: 'auto',
				left: 'auto',
				width: '100%'
			} );
			var btn = $( 'wi-agent-target-pill' );
			if ( btn && openPopoverId === 'wi-agent-popover-target' ) {
				window.requestAnimationFrame( function () {
					positionAgentPopover( 'wi-agent-popover-target', btn );
				} );
			}
		} );
	}

	function openAgentTargetSelect2() {
		var $sel = agentTargetJq();
		if ( $sel && $sel.data( 'select2' ) && openPopoverId === 'wi-agent-popover-target' ) {
			$sel.select2( 'open' );
		}
	}

	function setAgentTargetValue( value ) {
		var sel = $( 'wi-agent-target' );
		if ( ! sel ) {
			return;
		}
		var val = value ? String( value ) : '';
		sel.value = val;
		var $sel = agentTargetJq();
		if ( $sel && $sel.data( 'select2' ) ) {
			$sel.val( val || null ).trigger( 'change.select2' );
		}
	}

	/**
	 * The target — new webinar vs. improve #216 — is a ONE-TIME decision per chat (#A1274).
	 * It used to keep drifting: after the first build the id stuck in the facts, the pill
	 * silently flipped to "Verbessern: #216" and a conversation about a completely
	 * different topic was written into the old campaign. Tobias: "entweder neu oder
	 * verbessern — will er was anderes, macht er einen neuen Chat."
	 */
	var wiTargetLocked = false;
	// E2 (Tobias 2026-11-09): Die Ziel-Sperre hat zwei Bedeutungen. "Der Host hat entschieden"
	// (Webinare sind da, eins gewaehlt) und "es gibt nichts zu waehlen" (frische Seite, 0
	// Webinare). Nur die erste ist eine Entscheidung: auf einer frischen Seite muss die
	// Startkarte mit Ueberschrift und Einladung stehen bleiben, sonst sieht der erste Host
	// nur noch Knoepfe ohne Satz.
	var wiTargetLockedNoChoice = false;

	function wiLockTargetPill() {
		if ( wiTargetLocked ) {
			return;
		}
		wiTargetLocked = true;
		// #A1296: once the choice is made and a conversation exists, the pill has no job
		// left. Tobias: "ich habe kein Ziel mehr gesehen und es nicht vermisst." A locked
		// control that still highlights on hover reads as a broken function.
		var btn = $( 'wi-agent-target-pill' );
		if ( btn ) {
			btn.hidden = true;
			btn.classList.add( 'wi-agent-target-pill--locked' );
			btn.removeAttribute( 'title' );
		}
		// (Tobias 2026-08-27, "genauso wie Ziel: … Ideen button ausblenden") — the Ideas pill
		// is a start-of-conversation affordance too: it only belongs at the beginning of a
		// fresh chat, hidden once a real conversation exists, shown again only on reset.
		var ideasBtn = $( 'wi-agent-ideas-pill' );
		if ( ideasBtn ) {
			ideasBtn.hidden = true;
		}
		if ( 'function' === typeof wiSyncRestartLinkVisibility ) { wiSyncRestartLinkVisibility(); }
	}

	function wiUnlockTargetPill() {
		wiTargetLocked = false;
		// E2: die Sperre kann auch "es gibt nichts zu waehlen" heissen — die faellt hier mit.
		wiTargetLockedNoChoice = false;
		var btn = $( 'wi-agent-target-pill' );
		if ( btn ) {
			btn.hidden = false;
			btn.classList.remove( 'wi-agent-target-pill--locked' );
			btn.removeAttribute( 'title' );
		}
		var ideasBtn = $( 'wi-agent-ideas-pill' );
		if ( ideasBtn ) {
			ideasBtn.hidden = false;
		}
		if ( 'function' === typeof wiSyncRestartLinkVisibility ) { wiSyncRestartLinkVisibility(); }
	}

	function initAgentPopovers() {
		var map = [
			{ btn: 'wi-agent-status-pill', pop: 'wi-agent-popover-status' },
			{ btn: 'wi-agent-consent-shield', pop: 'wi-agent-popover-consent' },
			{ btn: 'wi-agent-ideas-pill', pop: 'wi-agent-popover-ideas' },
			{ btn: 'wi-agent-toolbar-help', pop: 'wi-agent-popover-help' },
			{ btn: 'wi-agent-toolbar-more', pop: 'wi-agent-popover-more' },
			{ btn: 'wi-agent-toolbar-history', pop: 'wi-agent-popover-history' },
			{ btn: 'wi-agent-target-pill', pop: 'wi-agent-popover-target' }
		];
		map.forEach( function ( row ) {
			var btn = $( row.btn );
			if ( ! btn ) {
				return;
			}
			btn.addEventListener( 'click', function ( ev ) {
				ev.stopPropagation();
				// The learning notice now lives inside the ⋯ menu once accepted, so anchor its
				// popover to the ⋯ button and close the menu first — otherwise it would try to
				// position itself against an element inside another popover.
				if ( 'wi-agent-consent-shield' === row.btn && btn.closest && btn.closest( '.wi-agent-popover' ) ) {
					closeAgentPopover();
					var moreBtn = $( 'wi-agent-toolbar-more' ) || btn;
					toggleAgentPopover( row.pop, moreBtn );
					return;
				}
				if ( 'wi-agent-target-pill' === row.btn && wiTargetLocked ) {
					setStatus( ( cfg.i18n.targetLockedHint || 'Das Ziel steht für diesen Chat. Für ein anderes Webinar unten neu starten.' ) );
					wiRenderRestartLink();
					return;
				}
				toggleAgentPopover( row.pop, btn );
				// Verlauf: Der Popover geht sofort auf (wie das Frage-Icon). Die Liste lädt
				// erst danach — schlägt das Laden fehl, bleibt der Popover offen und zeigt
				// im catch den Leer-Zustand (siehe loadHistorySessionsList).
				if ( 'wi-agent-toolbar-history' === row.btn && openPopoverId === row.pop ) {
					loadHistorySessionsList();
				}
			} );
		} );
		document.addEventListener( 'click', function () {
			closeAgentPopover();
		} );
		document.querySelectorAll( '.wi-agent-popover' ).forEach( function ( pop ) {
			pop.addEventListener( 'click', function ( ev ) {
				ev.stopPropagation();
			} );
		} );
		document.addEventListener( 'keydown', function ( ev ) {
			if ( 'Escape' === ev.key ) {
				closeAgentPopover();
			}
		} );
		window.addEventListener( 'resize', function () {
			if ( openPopoverId ) {
				var anchor = document.querySelector( '[aria-controls="' + openPopoverId + '"][aria-expanded="true"]' );
				if ( anchor ) {
					positionAgentPopover( openPopoverId, anchor );
				}
			}
		} );
	}

	function syncStatusPill() {
		var labelEl = $( 'wi-agent-status-pill-label' );
		var bodyEl = $( 'wi-agent-popover-status-body' );
		if ( ! labelEl || ! bodyEl ) {
			return;
		}
		var ap = cfg.aiProvider || {};
		var pillText = cfg.i18n.toolbarAiStatus || 'AI status';
		var bodyHtml = '';
		if ( ap.ready && ap.label ) {
			pillText = 'AI: ' + ap.label;
			bodyHtml += '<p>' + esc( ap.label ) + '</p>';
		} else {
			bodyHtml += '<p class="description">' + esc( cfg.i18n.noAiKeyTitle || 'No AI key ready yet' ) + '</p>';
			if ( ap.connectors_url ) {
				bodyHtml += '<p><a href="' + escAttr( ap.connectors_url ) + '">' + esc( cfg.i18n.connectorsLink || 'Settings → Connectors' ) + '</a></p>';
			}
		}
		if ( cfg.showQuotaUi && cfg.inclusiveRemaining != null && cfg.inclusiveBudget != null ) {
			var quotaTpl = cfg.i18n.inclusiveQuota || 'Inclusive AI allowance: %1$s of %2$s compute units remaining.';
			var quotaLine = quotaTpl.replace( '%1$s', formatNumber( cfg.inclusiveRemaining ) ).replace( '%2$s', formatNumber( cfg.inclusiveBudget ) );
			bodyHtml += '<p>' + esc( quotaLine ) + '</p>';
			if ( ! ap.ready || ! ap.label ) {
				pillText = formatNumber( cfg.inclusiveRemaining ) + ' units';
			}
		}
		labelEl.textContent = pillText;
		bodyEl.innerHTML = bodyHtml;
	}

	// Tobias 2026-09-15: the "Manual create" link only belongs on a FRESH new build. It is hidden
	// as soon as the host works on an existing webinar (target picked or a restored draft) or the
	// session already carries content (handoff facts) — manual create asks everything anew and
	// would silently discard what they brought. The server already skips the element entirely for
	// ?wi_handoff / ?wi_start / the embed; this covers a target picked later in the chat and a
	// restored session. Runs on every syncTargetPillLabel() and on each incoming facts update.
	function syncManualCreateLink() {
		var el = $( 'wi-create-agent-manual' );
		if ( ! el ) {
			return;
		}
		var hasTarget = effectiveSessionWebinarId() > 0;
		var hasDraft = '' !== sessionDraftTitle();
		var hasFacts = ! ! ( wiFluidFacts && typeof wiFluidFacts === 'object' && Object.keys( wiFluidFacts ).length );
		el.hidden = hasTarget || hasDraft || hasFacts;
	}

	function syncTargetPillLabel() {
		syncManualCreateLink();
		var pillLabel = $( 'wi-agent-target-pill-label' );
		var sel = $( 'wi-agent-target' );
		if ( ! pillLabel || ! sel ) {
			return;
		}
		var id = effectiveSessionWebinarId();
		var draftTitle = sessionDraftTitle();
		// C3: once a target is picked, the pill states a fact — it must not keep the same
		// blue "pick me" hover ring used before any choice was made, or hovering it looks
		// like a still-missing decision.
		var pillBtn = $( 'wi-agent-target-pill' );
		if ( pillBtn ) {
			pillBtn.classList.toggle( 'wi-agent-target-pill--chosen', id > 0 || !! draftTitle || wiSelectedSourceId() > 0 );
		}
		// HC source pick: the pill says the legacy webinar is a SOURCE, not an edit target.
		var srcId = wiSelectedSourceId();
		if ( srcId > 0 ) {
			var srcOpt = sel.options[ sel.selectedIndex ];
			var srcText = ( srcOpt && srcOpt.textContent ) ? srcOpt.textContent.replace( /^\s+|\s+$/g, '' ) : '';
			var srcPrefix = cfg.i18n.targetImportPrefix || 'Import from';
			pillLabel.textContent = srcText ? ( srcPrefix + ' ' + srcText ) : ( cfg.i18n.targetNewWebinar || 'Create new' );
			return;
		}
		if ( id > 0 ) {
			var opt = sel.options[ sel.selectedIndex ];
			var text = ( opt && opt.textContent ) ? opt.textContent.replace( /^\s+|\s+$/g, '' ) : '';
			if ( ! text && draftTitle ) {
				text = draftTitle;
			}
			var prefix = cfg.i18n.targetImprovePrefix || 'Improve';
			pillLabel.textContent = text ? ( prefix + ': ' + text ) : ( cfg.i18n.targetNewWebinar || 'Create new' );
			return;
		}
		if ( draftTitle ) {
			var continuePrefix = cfg.i18n.targetContinueDraft || 'Continue draft';
			pillLabel.textContent = continuePrefix + ': ' + draftTitle;
			return;
		}
		pillLabel.textContent = cfg.i18n.targetNewWebinar || 'Create new';
	}

	function sessionDraftTitle() {
		if ( sessionDraft.title ) {
			return sanitizeSessionDraftTitle( sessionDraft.title );
		}
		if ( sessionDraft.topic ) {
			return sanitizeSessionDraftTitle( sessionDraft.topic );
		}
		return '';
	}

	function sanitizeSessionDraftTitle( raw ) {
		var s = String( raw || '' ).replace( /^\s+|\s+$/g, '' );
		if ( ! s ) {
			return '';
		}
		var m = s.match( /^Continue drafting live webinar ["'](.+?)["']/i );
		if ( m && m[ 1 ] ) {
			return m[ 1 ].replace( /^\s+|\s+$/g, '' );
		}
		m = s.match( /^Continue draft:\s*(.+)$/i );
		if ( m && m[ 1 ] ) {
			return sanitizeSessionDraftTitle( m[ 1 ] );
		}
		if ( s.length > 100 ) {
			m = s.match( /["']([^"']{8,100})["']/ );
			if ( m && m[ 1 ] ) {
				return m[ 1 ];
			}
		}
		return s;
	}

	// HC webinars are pickable ONLY as the SOURCE for a brand-new webinar (import/migrate),
	// never as an edit target. The engine is read off the option's meta so a selected HC
	// option is recognised as a source and the whole UI keeps "create new" semantics.
	function wiSelectedSourceId() {
		var sel = $( 'wi-agent-target' );
		if ( ! sel || ! sel.value ) {
			return 0;
		}
		var meta = wiWebinarMeta[ String( sel.value ) ];
		return ( meta && 'hc' === meta.engine ) ? ( parseInt( sel.value, 10 ) || 0 ) : 0;
	}

	function effectiveSessionWebinarId() {
		// A picked HC source never counts as an existing webinar to edit — it is a source.
		if ( wiSelectedSourceId() > 0 ) {
			return 0;
		}
		var id = selectedWebinarId();
		if ( id > 0 ) {
			return id;
		}
		if ( sessionDraft.webinarId > 0 ) {
			return sessionDraft.webinarId;
		}
		return 0;
	}

	function findCreateStep( plan ) {
		var steps = ( plan && plan.data && plan.data.steps ) ? plan.data.steps : ( plan && plan.steps ) ? plan.steps : [];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( steps[ i ] && 'wi_create_webinar' === steps[ i ].tool ) {
				return steps[ i ];
			}
		}
		return null;
	}

	function titleFromTargetOption( opt ) {
		if ( ! opt || ! opt.textContent ) {
			return '';
		}
		var text = opt.textContent.replace( /^\s+|\s+$/g, '' );
		return text.replace( /^#\d+\s*[—–-]\s*/, '' );
	}

	function syncSessionWebinarHeading() {
		var el = $( 'wi-agent-session-title' );
		if ( ! el ) {
			return;
		}
		var title = sessionDraftTitle();
		var sel = $( 'wi-agent-target' );
		if ( ! title && sel && sel.selectedIndex >= 0 ) {
			title = titleFromTargetOption( sel.options[ sel.selectedIndex ] );
		}
		if ( title ) {
			el.textContent = title;
			el.title = title;
			el.setAttribute( 'aria-label', title );
			el.hidden = false;
		} else {
			el.textContent = '';
			el.removeAttribute( 'title' );
			el.removeAttribute( 'aria-label' );
			el.hidden = true;
		}
	}

	function bindSessionTargetFromId( id ) {
		if ( id < 1 ) {
			return;
		}
		sessionDraft.webinarId = id;
		if ( selectedWebinarId() !== id ) {
			setAgentTargetValue( id );
		}
	}

	function updateSessionDraftFromPlan( plan ) {
		var data = plan && plan.data ? plan.data : plan;
		if ( ! data ) {
			syncSessionWebinarHeading();
			syncTargetPillLabel();
			return;
		}
		var step = findCreateStep( plan );
		if ( step && step.args ) {
			if ( step.args.title ) {
				sessionDraft.title = sanitizeSessionDraftTitle( step.args.title );
			} else if ( step.args.topic ) {
				sessionDraft.topic = sanitizeSessionDraftTitle( step.args.topic );
			}
		}
		mergePlanIntoDraftCart( plan, lastIntent );
		syncSessionWebinarHeading();
		syncTargetPillLabel();
		scheduleSaveSession();
	}

	function updateSessionDraftFromApply( res ) {
		var created = findCreateResult( res );
		var improved = findImproveResult( res );
		var row = created || improved;
		if ( ! row || ! row.id ) {
			syncSessionWebinarHeading();
			syncTargetPillLabel();
			return;
		}
		sessionDraft.webinarId = parseInt( row.id, 10 ) || 0;
		if ( row.title ) {
			sessionDraft.title = String( row.title );
		}
		if ( row.status ) {
			sessionDraft.status = String( row.status );
		}
		sessionDraft.applied = true;
		bindSessionTargetFromId( sessionDraft.webinarId );
		syncSessionWebinarHeading();
		syncTargetPillLabel();
		scheduleSaveSession();
	}

	function buildPlanSessionPayload() {
		var id = effectiveSessionWebinarId();
		var title = sessionDraftTitle();
		if ( ! title && lastPlan ) {
			var step = findCreateStep( { data: lastPlan } );
			if ( step && step.args ) {
				title = step.args.title || step.args.topic || '';
			}
		}
		return {
			webinar_id: id,
			draft_title: sanitizeSessionDraftTitle( title )
		};
	}

	function draftCartFind( id ) {
		for ( var i = 0; i < draftCart.length; i++ ) {
			if ( draftCart[ i ] && draftCart[ i ].id === id ) {
				return draftCart[ i ];
			}
		}
		return null;
	}

	function upsertDraftCartItem( item ) {
		if ( ! item || ! item.id ) {
			return;
		}
		var existing = draftCartFind( item.id );
		if ( existing ) {
			existing.label = item.label || existing.label;
			existing.kind = item.kind || existing.kind;
			if ( item.meta ) {
				if ( 'mail' === item.kind && existing.meta && existing.meta.mail_edit && item.meta.mail_edit ) {
					var merged = dedupeMailEdits( [ existing.meta.mail_edit, item.meta.mail_edit ] );
					if ( merged.length ) {
						existing.meta.mail_edit = merged[ 0 ];
						existing.label = formatMailEditLabel( merged[ 0 ] );
					}
				} else {
					existing.meta = item.meta;
				}
			}
			return;
		}
		draftCart.push( {
			id: item.id,
			kind: item.kind || 'item',
			label: item.label || '',
			included: item.included !== false,
			meta: item.meta || null
		} );
	}

	function dedupeMailEdits( edits ) {
		var map = {};
		var order = [];
		( edits || [] ).forEach( function ( edit ) {
			if ( ! edit || null === edit.slot || typeof edit.slot === 'undefined' ) {
				return;
			}
			var field = edit.field || 'body';
			var key = String( edit.slot ) + ':' + String( field );
			if ( ! map[ key ] ) {
				map[ key ] = edit;
				order.push( key );
				return;
			}
			var prev = map[ key ];
			if ( 'body' === field ) {
				var a = String( prev.value || '' ).replace( /\s+/g, ' ' ).trim();
				var b = String( edit.value || '' ).replace( /\s+/g, ' ' ).trim();
				if ( ! a ) {
					map[ key ] = edit;
				} else if ( b && b !== a ) {
					if ( a.indexOf( b ) >= 0 ) {
						map[ key ] = prev;
					} else if ( b.indexOf( a ) >= 0 ) {
						map[ key ] = edit;
					} else {
						map[ key ] = { slot: edit.slot, field: field, value: b };
					}
				}
			} else if ( 'subject' === field ) {
				var subj = String( edit.value || prev.value || '' ).trim();
				if ( subj ) {
					map[ key ] = { slot: edit.slot, field: field, value: subj };
				}
			} else if ( edit.offset ) {
				map[ key ] = edit;
			}
		} );
		return order.map( function ( key ) {
			return map[ key ];
		} );
	}

	function mailCartItemId( edit ) {
		var field = edit && edit.field ? String( edit.field ) : 'body';
		return 'mail-' + String( edit.slot ) + '-' + field;
	}

	function mailBodySlotKeys( mailEdits ) {
		var keys = {};
		( mailEdits || [] ).forEach( function ( edit ) {
			if ( edit && ( 'body' === edit.field || ! edit.field ) ) {
				keys[ String( edit.slot ) ] = true;
			}
		} );
		return keys;
	}

	function stepLabelDuplicatesMailSlot( label, mailBodySlots ) {
		if ( ! label || ! mailBodySlots ) {
			return false;
		}
		var m = /(?:Reminder|Erinnerung)\s*(\d+)/i.exec( label );
		if ( m && mailBodySlots[ m[ 1 ] ] ) {
			return true;
		}
		return false;
	}

	function formatMailEditLabel( edit ) {
		if ( ! edit ) {
			return '';
		}
		if ( edit._thank_you ) {
			return cfg.i18n.cartThankYouMail || 'Thank-you email after live';
		}
		var slot = ( 'signup' === edit.slot ) ? ( cfg.i18n.cartMailSignup || 'Confirmation email' ) : ( ( cfg.i18n.cartMailReminder || 'Reminder %s' ).replace( '%s', String( edit.slot ) ) );
		if ( 'offset' === edit.field && edit.offset ) {
			return slot + ': ' + edit.offset.value + ' ' + edit.offset.unit + ' ' + edit.offset.dir;
		}
		if ( 'subject' === edit.field && edit.value ) {
			return slot + ' - ' + edit.value;
		}
		if ( 'body' === edit.field ) {
			if ( edit.value ) {
				var preview = String( edit.value ).replace( /\s+/g, ' ' ).trim();
				if ( preview.length > 72 ) {
					preview = preview.substring( 0, 69 ) + '…';
				}
				return slot + ' - ' + preview;
			}
			return slot + ' (body)';
		}
		return slot;
	}

	function collectMailEditsFromPlan( plan ) {
		var edits = [];
		var data = plan && plan.data ? plan.data : plan;
		if ( ! data || ! data.steps ) {
			return edits;
		}
		data.steps.forEach( function ( s ) {
			if ( s && s.args && s.args.mail_edits && s.args.mail_edits.length ) {
				edits = edits.concat( s.args.mail_edits );
			}
		} );
		return edits;
	}

	function formatReminderCartLabel( args ) {
		if ( ! args || ! args.reminders ) {
			return '';
		}
		var n = parseInt( args.reminders, 10 ) || 0;
		if ( n < 1 ) {
			return '';
		}
		var frame = args.reminder_frame;
		var frameText = '';
		if ( frame && frame.preset === 'custom' && frame.offsets ) {
			var parts = [];
			var slots = frame.offsets;
			for ( var si = 1; si <= 5; si++ ) {
				var off = slots[ si ] || slots[ String( si ) ];
				if ( ! off || off.enabled === false || ! off.value ) {
					continue;
				}
				parts.push( off.value + ' ' + off.unit + ' ' + off.dir );
			}
			if ( parts.length ) {
				frameText = parts.join( ', ' );
			}
		}
		if ( ! frameText && 'all_before' === frame ) {
			frameText = cfg.i18n.cartRemindersBefore || 'before the live event';
		} else if ( ! frameText && 'all_after' === frame ) {
			frameText = cfg.i18n.cartRemindersAfter || 'after the live event';
		} else if ( ! frameText && frame && frame.preset === 'custom' ) {
			frameText = cfg.i18n.cartRemindersDaily || 'one per day before live';
		}
		var base = ( cfg.i18n.cartReminders || '%d reminder emails' ).replace( '%d', String( n ) );
		return frameText ? base + ' (' + frameText + ')' : base;
	}

	function mergePlanIntoDraftCart( plan, userIntent ) {
		var data = plan && plan.data ? plan.data : plan;
		var createStep = findCreateStep( plan );
		var args = createStep && createStep.args ? createStep.args : {};
		var title = args.title || args.topic || sessionDraftTitle();
		if ( title ) {
			upsertDraftCartItem( {
				id: 'webinar-core',
				kind: 'webinar',
				label: title,
				included: true
			} );
		}
		var reminderLabel = formatReminderCartLabel( args );
		if ( reminderLabel ) {
			upsertDraftCartItem( {
				id: 'reminder-sequence',
				kind: 'reminder',
				label: reminderLabel,
				included: true
			} );
		}
		var mailEdits = dedupeMailEdits( collectMailEditsFromPlan( plan ) );
		var mailBodySlots = mailBodySlotKeys( mailEdits );
		if ( mailEdits.length ) {
			mailEdits.forEach( function ( edit ) {
				var lbl = formatMailEditLabel( edit );
				if ( ! lbl ) {
					return;
				}
				upsertDraftCartItem( {
					id: mailCartItemId( edit ),
					kind: 'mail',
					label: lbl,
					included: true,
					meta: { mail_edit: edit }
				} );
			} );
		}
		if ( data && data.steps && data.steps.length ) {
			data.steps.forEach( function ( step, idx ) {
				if ( ! step || ! step.tool ) {
					return;
				}
				if ( 'wi_create_webinar' === step.tool ) {
					return;
				}
				upsertDraftCartItem( {
					id: 'step-' + step.tool + '-' + idx,
					kind: 'step',
					label: step.label || step.tool,
					included: true,
					meta: { step_index: idx }
				} );
			} );
		}
		if ( data && data.gaps && data.gaps.length ) {
			data.gaps.forEach( function ( gap, gi ) {
				if ( ! gap ) {
					return;
				}
				upsertDraftCartItem( {
					id: 'gap-' + ( gap.kind || gi ),
					kind: 'gap',
					label: gap.reason || gap.suggestion || ( cfg.i18n.cartGapOpen || 'Still open in plan' ),
					included: true,
					meta: { gap: gap }
				} );
			} );
		} else {
			draftCart = draftCart.filter( function ( item ) {
				return ! item || 'gap' !== item.kind;
			} );
		}
		renderDraftCart();
		scheduleSaveSession();
	}

	function normalizeDraftCartMailItems() {
		var mailEdits = [];
		var rest = [];
		draftCart.forEach( function ( item ) {
			if ( item && 'mail' === item.kind && item.meta && item.meta.mail_edit ) {
				mailEdits.push( item.meta.mail_edit );
			} else if ( item ) {
				rest.push( item );
			}
		} );
		if ( ! mailEdits.length ) {
			return;
		}
		var deduped = dedupeMailEdits( mailEdits );
		draftCart = rest;
		deduped.forEach( function ( edit ) {
			draftCart.push( {
				id: mailCartItemId( edit ),
				kind: 'mail',
				label: formatMailEditLabel( edit ),
				included: true,
				meta: { mail_edit: edit }
			} );
		} );
	}

	function renderDraftCart() {
		var wrap = $( 'wi-agent-draft-cart' );
		if ( ! wrap ) {
			return;
		}
		// Fluid chat owns the surface: the accumulating facts live in the persistent right
		// panel, not in an inline draft cart. Keep the cart hidden when fluid chat is on.
		if ( typeof wiFluidChatOn === 'function' && wiFluidChatOn() ) {
			wrap.innerHTML = '';
			wrap.hidden = true;
			return;
		}
		if ( ! draftCart.length ) {
			wrap.innerHTML = '';
			wrap.hidden = true;
			return;
		}
		var title = sessionDraftTitle() || ( cfg.i18n.cartDefaultTitle || 'Your webinar draft' );
		var html = '<div class="wi-agent-draft-cart__inner">';
		html += '<p class="wi-agent-draft-cart__kicker">' + esc( cfg.i18n.cartKicker || 'Draft cart' ) + '</p>';
		html += '<h3 class="wi-agent-draft-cart__title" title="' + escAttr( title ) + '">' + esc( title ) + '</h3>';
		html += '<p class="wi-agent-draft-cart__hint description">' + esc( cfg.i18n.cartHint || 'Uncheck anything you do not want in the final webinar. Then confirm & apply.' ) + '</p>';
		html += '<ul class="wi-agent-draft-cart__list">';
		draftCart.forEach( function ( item ) {
			if ( ! item || ! item.id ) {
				return;
			}
			html += '<li class="wi-agent-draft-cart__item wi-agent-draft-cart__item--' + escAttr( item.kind || 'item' ) + '">';
			html += '<label class="wi-agent-draft-cart__label">';
			html += '<input type="checkbox" class="wi-agent-draft-cart__check" data-cart-id="' + escAttr( item.id ) + '"' + ( item.included !== false ? ' checked' : '' ) + '>';
			html += '<span class="wi-agent-draft-cart__text">' + esc( item.label || '' ) + '</span>';
			html += '</label></li>';
		} );
		html += '</ul></div>';
		wrap.innerHTML = html;
		wrap.hidden = false;
		wrap.querySelectorAll( '.wi-agent-draft-cart__check' ).forEach( function ( input ) {
			input.addEventListener( 'change', function () {
				var row = draftCartFind( input.getAttribute( 'data-cart-id' ) );
				if ( row ) {
					row.included = !! input.checked;
					scheduleSaveSession();
					syncWorkflowSteps();
				}
			} );
		} );
	}

	function applyDraftCartToPlan( plan ) {
		if ( ! plan || ! draftCart.length ) {
			return plan;
		}
		var core = draftCartFind( 'webinar-core' );
		if ( core && core.included === false ) {
			return null;
		}
		var out = JSON.parse( JSON.stringify( plan ) );
		var excludedMail = {};
		var excludedSteps = {};
		draftCart.forEach( function ( item ) {
			if ( ! item || item.included !== false ) {
				return;
			}
			if ( 'mail' === item.kind && item.meta && item.meta.mail_edit ) {
				var edit = item.meta.mail_edit;
				excludedMail[ String( edit.slot ) + ':' + String( edit.field ) ] = true;
			}
			if ( 'step' === item.kind && item.meta && typeof item.meta.step_index === 'number' ) {
				excludedSteps[ item.meta.step_index ] = true;
			}
		} );
		if ( out.steps && out.steps.length ) {
			out.steps = out.steps.filter( function ( step, idx ) {
				return ! excludedSteps[ idx ];
			} );
			out.steps.forEach( function ( step ) {
				if ( ! step || ! step.args || ! step.args.mail_edits ) {
					return;
				}
				step.args.mail_edits = step.args.mail_edits.filter( function ( edit ) {
					return ! excludedMail[ String( edit.slot ) + ':' + String( edit.field ) ];
				} );
			} );
		}
		return out;
	}

	function draftCartBlocksApply() {
		var core = draftCartFind( 'webinar-core' );
		return core && core.included === false;
	}

	function syncSessionDraftFromTarget() {
		// HC source pick: it is a SOURCE for a new webinar, never an existing webinar to edit.
		var srcId = wiSelectedSourceId();
		if ( srcId > 0 ) {
			sessionDraft.webinarId = 0;
			wiFluidFacts.source_webinar_id = String( srcId );
			var selHc = $( 'wi-agent-target' );
			if ( selHc && selHc.selectedIndex >= 0 ) {
				var pickedHc = titleFromTargetOption( selHc.options[ selHc.selectedIndex ] );
				if ( pickedHc ) {
					sessionDraft.title = pickedHc;
				}
			}
			syncSessionWebinarHeading();
			syncTargetPillLabel();
			return;
		}
		// Any non-source pick clears a previously remembered source.
		if ( wiFluidFacts.source_webinar_id ) {
			delete wiFluidFacts.source_webinar_id;
		}
		var id = selectedWebinarId();
		if ( id > 0 ) {
			sessionDraft.webinarId = id;
			var sel = $( 'wi-agent-target' );
			if ( sel && sel.selectedIndex >= 0 ) {
				var picked = titleFromTargetOption( sel.options[ sel.selectedIndex ] );
				if ( picked ) {
					sessionDraft.title = picked;
				}
			}
		} else {
			sessionDraft.webinarId = 0;
		}
		syncSessionWebinarHeading();
		syncTargetPillLabel();
	}

	function agentHasChatActivity() {
		var thread = $( 'wi-agent-thread' );
		var plan = $( 'wi-agent-plan' );
		var result = $( 'wi-agent-result' );
		var clarify = $( 'wi-agent-clarify' );
		if ( thread && thread.children && thread.children.length > 0 ) {
			return true;
		}
		if ( plan && plan.innerHTML && plan.innerHTML.replace( /\s+/g, '' ).length > 0 ) {
			return true;
		}
		if ( result && result.innerHTML && result.innerHTML.replace( /\s+/g, '' ).length > 0 ) {
			return true;
		}
		if ( clarify && clarify.classList && clarify.classList.contains( 'is-visible' ) ) {
			return true;
		}
		return false;
	}

	function syncDockLayout() {
		var shell = document.querySelector( '.wi-agent-shell' );
		if ( ! shell ) {
			return;
		}
		shell.classList.toggle( 'wi-agent-shell--chat-active', agentHasChatActivity() );
		scheduleAgentViewportLayout();
	}

	function initConsentPopoverSlot() {
		var slot = $( 'wi-agent-consent-popover-slot' );
		var box = $( 'wi-agent-learn-consent' );
		var labelSpan = $( 'wi-agent-consent-label' );
		var unlock = $( 'wi-agent-consent-unlock' );
		if ( ! slot || ! box || ! hasConsentUi() ) {
			return;
		}
		if ( slot.contains( box ) ) {
			return;
		}
		var wrap = document.createElement( 'label' );
		wrap.className = 'wi-agent-consent-popover-label';
		wrap.setAttribute( 'for', 'wi-agent-learn-consent' );
		if ( box.parentNode ) {
			box.parentNode.removeChild( box );
		}
		if ( labelSpan && labelSpan.parentNode ) {
			labelSpan.parentNode.removeChild( labelSpan );
		}
		wrap.appendChild( box );
		if ( labelSpan ) {
			wrap.appendChild( labelSpan );
		}
		slot.innerHTML = '';
		slot.appendChild( wrap );
		if ( cfg.docsUrl && ! slot.querySelector( 'a[href="' + cfg.docsUrl + '"]' ) ) {
			var docsP = document.createElement( 'p' );
			docsP.className = 'description';
			var docsA = document.createElement( 'a' );
			docsA.href = cfg.docsUrl;
			docsA.target = '_blank';
			docsA.rel = 'noopener';
			docsA.textContent = cfg.i18n.toolbarDocs || 'Agent docs (llms.txt)';
			docsP.appendChild( docsA );
			slot.appendChild( docsP );
		}
	}

	function moveConsentToUnlock() {
		var slot = $( 'wi-agent-consent-popover-slot' );
		var unlock = $( 'wi-agent-consent-unlock' );
		var box = $( 'wi-agent-learn-consent' );
		var labelSpan = $( 'wi-agent-consent-label' );
		if ( ! unlock || ! box || hasConsentUi() ) {
			return;
		}
		if ( unlock.contains( box ) ) {
			return;
		}
		var wrap = document.createElement( 'label' );
		wrap.className = 'wi-agent-consent-unlock__label';
		wrap.setAttribute( 'for', 'wi-agent-learn-consent' );
		if ( box.parentNode ) {
			box.parentNode.removeChild( box );
		}
		if ( labelSpan && labelSpan.parentNode ) {
			labelSpan.parentNode.removeChild( labelSpan );
		}
		wrap.appendChild( box );
		if ( labelSpan ) {
			wrap.appendChild( labelSpan );
		}
		var oldLabel = unlock.querySelector( '.wi-agent-consent-unlock__label' );
		if ( oldLabel ) {
			oldLabel.remove();
		}
		unlock.appendChild( wrap );
		if ( slot ) {
			slot.innerHTML = '';
		}
	}

	function syncConsentChrome() {
		var unlock = $( 'wi-agent-consent-unlock' );
		var on = hasConsentUi();
		if ( unlock ) {
			unlock.hidden = on;
		}
		// 4.27.4 Nachbesserung (Tobias 2026-11-09): der Eintrag "Learning notice" im ⋯-Menue
		// bleibt immer sichtbar. Er ist die einzige Stelle, an der ein Gastgeber mit
		// abgeschaltetem Lernen das Haekchen wieder setzen kann.
		if ( on ) {
			initConsentPopoverSlot();
			wiFlyShieldIntoMenu();
		} else {
			moveConsentToUnlock();
		}
	}

	/**
	 * Once the host accepts, the learning notice flies into the ⋯ menu and leaves the
	 * toolbar (#A1278). Tobias: "dann können wir's animiert in die drei Punkte reinlaufen
	 * lassen und sofort verschwinden lassen." The movement is the explanation — it shows
	 * WHERE the notice went, so nobody thinks it vanished for good. Without this the
	 * shield sat in the toolbar until the next page load.
	 */
	function wiFlyShieldIntoMenu() {
		var shield = $( 'wi-agent-consent-shield' );
		var more = $( 'wi-agent-toolbar-more' );
		if ( ! shield || ! more || shield.dataset.wiFlown ) {
			return;
		}
		// Already living inside the ⋯ popover (page loaded with consent) — nothing to move.
		if ( shield.closest && shield.closest( '.wi-agent-popover' ) ) {
			return;
		}
		shield.dataset.wiFlown = '1';

		var from = shield.getBoundingClientRect();
		var to = more.getBoundingClientRect();
		if ( ! from.width || ! to.width ) {
			wiRetireShield();
			return;
		}
		var dx = ( to.left + to.width / 2 ) - ( from.left + from.width / 2 );
		var dy = ( to.top + to.height / 2 ) - ( from.top + from.height / 2 );

		closeAgentPopover();
		shield.style.transition = 'transform 0.45s cubic-bezier(0.4, 0, 0.2, 1), opacity 0.45s ease';
		shield.style.pointerEvents = 'none';
		// Next frame, so the browser has the start state before the transition begins.
		window.requestAnimationFrame( function () {
			shield.style.transform = 'translate(' + Math.round( dx ) + 'px, ' + Math.round( dy ) + 'px) scale(0.35)';
			shield.style.opacity = '0';
		} );
		var done = false;
		var finish = function () {
			if ( done ) { return; }
			done = true;
			wiRetireShield();
			// A short nudge on the menu button so the eye lands where the notice went.
			more.classList.add( 'wi-agent-toolbar-btn--received' );
			window.setTimeout( function () { more.classList.remove( 'wi-agent-toolbar-btn--received' ); }, 600 );
		};
		shield.addEventListener( 'transitionend', finish, { once: true } );
		// Fallback: transitionend does not fire if the tab is hidden mid-flight.
		window.setTimeout( finish, 800 );
	}

	/**
	 * Take the shield out of the toolbar and put a plain row into the ⋯ menu, so the
	 * learning notice stays reachable without reloading the page.
	 */
	function wiRetireShield() {
		var shield = $( 'wi-agent-consent-shield' );
		var morePop = $( 'wi-agent-popover-more' );
		if ( shield && shield.parentNode ) {
			shield.parentNode.removeChild( shield );
		}
		if ( ! morePop || morePop.querySelector( '#wi-agent-consent-shield' ) ) {
			return;
		}
		var p = document.createElement( 'p' );
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'button-link';
		b.id = 'wi-agent-consent-shield';
		b.setAttribute( 'aria-haspopup', 'true' );
		b.setAttribute( 'aria-expanded', 'false' );
		b.setAttribute( 'aria-controls', 'wi-agent-popover-consent' );
		b.innerHTML = '<span class="dashicons dashicons-shield" aria-hidden="true" style="vertical-align:middle"></span> '
			+ esc( cfg.i18n.consentNoticeTitle || 'Learning notice' );
		b.addEventListener( 'click', function ( ev ) {
			ev.stopPropagation();
			closeAgentPopover();
			toggleAgentPopover( 'wi-agent-popover-consent', $( 'wi-agent-toolbar-more' ) || b );
		} );
		p.appendChild( b );
		var title = morePop.querySelector( '.wi-agent-popover-title' );
		if ( title && title.nextSibling ) {
			morePop.insertBefore( p, title.nextSibling );
		} else {
			morePop.appendChild( p );
		}
	}

	// W1b (2026-09-11): a campaign is one shared thread, fe<campaign_id> — the exact id the
	// frontend mini-agent stores under (inc/wi-frontend-edit-agent.php). The Studio only joins
	// it while a campaign is targeted; a brand-new webinar keeps the per-admin s<…> id.
	function wiCampaignIdFromSessionId( sid ) {
		var m = String( sid || '' ).match( /^fe(\d+)$/ );
		return m ? ( parseInt( m[ 1 ], 10 ) || 0 ) : 0;
	}

	function legacySessionStorageKey() {
		return 'wiAgentSession_v1_u' + ( cfg.userId || 0 );
	}

	// One draft blob per session id, so switching threads can never show or overwrite another
	// thread's local draft.
	function sessionStorageKey() {
		return legacySessionStorageKey() + '_' + getActiveSessionId();
	}

	function readAgentSessionRaw() {
		var key = sessionStorageKey();
		try {
			var raw = sessionStorage.getItem( key );
			if ( ! raw ) {
				raw = localStorage.getItem( key );
				if ( raw ) {
					sessionStorage.setItem( key, raw );
					localStorage.removeItem( key );
				}
			}
			if ( raw ) {
				return raw;
			}
			// Drafts written before W1b lived under the bare per-admin key. Adopt one once —
			// but only for the per-admin thread it belonged to, never for a campaign thread,
			// so one campaign can never surface another thread's draft.
			var sid = getActiveSessionId();
			if ( wiCampaignIdFromSessionId( sid ) > 0 ) {
				return null;
			}
			var storedActive = readStoredAdminSessionId();
			if ( storedActive && storedActive !== sid ) {
				return null;
			}
			var legacy = sessionStorage.getItem( legacySessionStorageKey() );
			if ( ! legacy ) {
				legacy = localStorage.getItem( legacySessionStorageKey() );
			}
			if ( ! legacy ) {
				return null;
			}
			sessionStorage.setItem( key, legacy );
			localStorage.removeItem( key );
			sessionStorage.removeItem( legacySessionStorageKey() );
			localStorage.removeItem( legacySessionStorageKey() );
			return legacy;
		} catch ( e ) {
			return null;
		}
	}

	// The bare key belongs to the per-admin thread only; a campaign thread must never delete
	// it, or the host would lose the new-webinar draft he left behind.
	function removeLegacySessionRawIfAdmin() {
		if ( wiCampaignIdFromSessionId( getActiveSessionId() ) > 0 ) {
			return;
		}
		sessionStorage.removeItem( legacySessionStorageKey() );
		localStorage.removeItem( legacySessionStorageKey() );
	}

	function writeAgentSessionRaw( raw ) {
		var key = sessionStorageKey();
		try {
			sessionStorage.setItem( key, raw );
			localStorage.removeItem( key );
			removeLegacySessionRawIfAdmin();
		} catch ( e2 ) {
			/* quota / private mode */
		}
	}

	function clearAgentSessionRaw() {
		var key = sessionStorageKey();
		try {
			sessionStorage.removeItem( key );
			localStorage.removeItem( key );
			removeLegacySessionRawIfAdmin();
		} catch ( e ) {
			/* ignore */
		}
	}

	function captureAgentSession() {
		var ta = $( 'wi-agent-intent' );
		var statusEl = $( 'wi-agent-status' );
		return {
			v: 1,
			savedAt: Date.now(),
			pluginVer: cfg.pluginVer || '',
			targetId: selectedWebinarId() || '',
			sessionDraft: sessionDraft,
			draftCart: draftCart,
			intent: ta ? ( ta.value || '' ) : '',
			lastIntent: lastIntent || '',
			planNeedsRepreviewAfterVersion: !! planNeedsRepreviewAfterVersion,
			thread: threadLog,
			planEnvelope: planEnvelope,
			clarifyState: clarifyState,
			applyResult: lastApplyResult,
			fluidFacts: wiFluidFacts,
			fluidRecent: wiFluidRecent,
			// Was noch offen ist, reist mit der Sitzung (Befund B8). Vorher gefiltert: ein Fakt, den
			// der Host inzwischen gefuellt hat, ist nicht mehr offen — sonst stuende er fuer immer da.
			openFacts: wiOpenFacts.filter( function ( it ) {
				var k = it && it.key;
				if ( ! k ) { return false; }
				var v = wiFluidFacts ? wiFluidFacts[ k ] : null;
				if ( v == null ) { return true; }
				if ( Array.isArray( v ) ) { return v.length === 0; }
				return String( v ).replace( /^\s+|\s+$/g, '' ) === '';
			} ),
			// #E-081: which values came from the host's own hand. Without this a resumed session
			// forgets it, and the next model patch quietly wins again — the exact bug.
			fluidProtected: wiFluidProtected,
			// Which panel values were copied out of a campaign, and out of which one. Without this
			// a resumed session forgets the difference between "the campaign said so" and "the
			// host said so", and the next target switch leaves the old webinar's values standing.
			factsSeededFrom: wiFactsSeededFrom,
			factsSeededKeys: wiFactsSeededKeys,
			factsSeededVals: wiFactsSeededVals,
			// BAROMETER: the stage belongs to the session, like the facts do — reloading the page in
			// the middle of a conversation must not reset it to "nothing yet". A manual pick travels
			// with it, otherwise the host's own judgement would silently be overruled on return.
			quality: wiQualityStage ? { stage: wiQualityStage, next: wiQualityNext, manual: wiQualityManual } : null,
			status: statusEl ? ( statusEl.textContent || '' ) : ''
		};
	}

	function scheduleSaveSession() {
		if ( sessionRestoring || ! sessionHydrated || wiSessionRestorePending ) {
			return;
		}
		if ( sessionSaveTimer ) {
			window.clearTimeout( sessionSaveTimer );
		}
		sessionSaveTimer = window.setTimeout( function () {
			sessionSaveTimer = null;
			flushSaveSession();
		}, 350 );
	}

	function flushSaveSession() {
		if ( sessionRestoring || ! sessionHydrated || wiSessionRestorePending ) {
			return;
		}
		try {
			writeAgentSessionRaw( JSON.stringify( captureAgentSession() ) );
		} catch ( e ) {
			/* quota / private mode */
		}
		scheduleHistoryServerSave();
	}

	function flushSaveSessionOnExit() {
		if ( sessionRestoring || wiSessionRestorePending ) {
			return;
		}
		try {
			writeAgentSessionRaw( JSON.stringify( captureAgentSession() ) );
		} catch ( e2 ) {
			/* quota / private mode */
		}
		flushHistoryServerSave();
	}

	function activeSessionStorageKey() {
		return 'wiAgentActiveSessionId_u' + ( cfg.userId || 0 );
	}

	// The campaign whose shared thread (fe<id>) is active, if any. Kept apart from the per-admin
	// id, so leaving a campaign returns to the new-webinar thread the host had before.
	function activeCampaignStorageKey() {
		return 'wiAgentActiveCampaignId_u' + ( cfg.userId || 0 );
	}

	function readStoredAdminSessionId() {
		try {
			var id = sessionStorage.getItem( activeSessionStorageKey() );
			if ( ! id ) {
				id = localStorage.getItem( activeSessionStorageKey() );
			}
			return id || '';
		} catch ( e0 ) {
			return '';
		}
	}

	function getActiveSessionId() {
		if ( activeSessionId ) {
			return activeSessionId;
		}
		try {
			var campId = parseInt( sessionStorage.getItem( activeCampaignStorageKey() ) || localStorage.getItem( activeCampaignStorageKey() ), 10 ) || 0;
			if ( campId > 0 ) {
				activeSessionId = 'fe' + campId;
				return activeSessionId;
			}
			var id = readStoredAdminSessionId();
			if ( id ) {
				activeSessionId = id;
				return id;
			}
		} catch ( e0 ) {
			/* ignore */
		}
		var newId = 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 );
		setActiveSessionId( newId );
		return newId;
	}

	function setActiveSessionId( id ) {
		if ( ! id ) {
			return;
		}
		activeSessionId = String( id );
		var campId = wiCampaignIdFromSessionId( activeSessionId );
		try {
			if ( campId > 0 ) {
				// Campaign thread (shared with the mini-agent). Remember it so a reload reopens
				// the same thread — but never overwrite the per-admin id below.
				sessionStorage.setItem( activeCampaignStorageKey(), String( campId ) );
				localStorage.setItem( activeCampaignStorageKey(), String( campId ) );
			} else {
				sessionStorage.setItem( activeSessionStorageKey(), activeSessionId );
				localStorage.setItem( activeSessionStorageKey(), activeSessionId );
				sessionStorage.removeItem( activeCampaignStorageKey() );
				localStorage.removeItem( activeCampaignStorageKey() );
			}
		} catch ( e1 ) {
			/* ignore */
		}
	}

	function scheduleHistoryServerSave() {
		if ( sessionRestoring || ! sessionHydrated || wiSessionRestorePending ) {
			return;
		}
		if ( historySaveTimer ) {
			window.clearTimeout( historySaveTimer );
		}
		historySaveTimer = window.setTimeout( function () {
			historySaveTimer = null;
			flushHistoryServerSave();
		}, 900 );
	}

	function flushHistoryServerSave() {
		if ( sessionRestoring || ! sessionHydrated || wiSessionRestorePending ) {
			return;
		}
		var payload = captureAgentSession();
		return api( '/sessions', 'POST', { id: getActiveSessionId(), session: payload } ).then( function ( res ) {
			if ( res && res.id ) {
				setActiveSessionId( res.id );
			}
			return res;
		} ).catch( function () {
			return null;
		} );
	}

	function loadHistorySessionsList() {
		return api( '/sessions', 'GET' ).then( function ( res ) {
			historyList = ( res && res.sessions && res.sessions.length ) ? res.sessions : [];
			renderHistoryPopover();
			return historyList;
		} ).catch( function () {
			historyList = [];
			renderHistoryPopover();
			return historyList;
		} );
	}

	function formatHistoryWhen( ts ) {
		if ( ! ts ) {
			return '';
		}
		var d = new Date( ts * 1000 );
		var now = new Date();
		if ( d.toDateString() === now.toDateString() ) {
			return d.toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } );
		}
		return d.toLocaleDateString( [], { month: 'short', day: 'numeric' } );
	}

	function renderHistoryPopover() {
		var listEl = $( 'wi-agent-history-list' );
		if ( ! listEl ) {
			return;
		}
		var active = getActiveSessionId();
		var html = '';
		if ( ! historyList.length ) {
			html = '<li class="wi-agent-history-empty">' + esc( cfg.i18n.historyEmpty || 'No saved sessions yet.' ) + '</li>';
		} else {
			historyList.forEach( function ( row ) {
				var isActive = row.id === active;
				html += '<li><button type="button" class="wi-agent-history-item' + ( isActive ? ' is-active' : '' ) + '" data-session-id="' + escAttr( row.id || '' ) + '">';
				html += '<span class="wi-agent-history-item__title">' + esc( row.title || 'Session' ) + '</span>';
				html += '<span class="wi-agent-history-item__meta">' + esc( formatHistoryWhen( row.savedAt ) );
				if ( isActive ) {
					html += ' · ' + esc( cfg.i18n.historyActive || 'Current' );
				}
				// Sessions from other admins on this install carry their name; your own carry none.
				if ( row.authorName ) {
					html += ' · ' + esc( ( cfg.i18n.historyByAuthor || 'by %s' ).replace( '%s', row.authorName ) );
				}
				html += '</span></button>';
				if ( false === row.canDelete ) {
					// Deleting stays with the author — show the can, but not as a live button.
					var notYours = cfg.i18n.historyDeleteNotYours || 'Only the user who started this session can delete it.';
					html += '<button type="button" class="wi-agent-history-delete" disabled title="' + escAttr( notYours ) + '" aria-label="' + escAttr( notYours ) + '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
				} else {
					html += '<button type="button" class="wi-agent-history-delete" data-delete-id="' + escAttr( row.id || '' ) + '" title="' + escAttr( cfg.i18n.historyDeleteOne || 'Delete this session' ) + '" aria-label="' + escAttr( cfg.i18n.historyDeleteOne || 'Delete this session' ) + '"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>';
				}
				html += '</li>';
			} );
		}
		listEl.innerHTML = html;
	}

	/**
	 * Remove one entry from the history list (#A1275). Deleting the session you are
	 * currently in only clears the saved copy — the open chat keeps running, so nothing
	 * disappears under the host's hands mid-sentence.
	 *
	 * B (Tobias 2026-11-20): "delete" must also mean the thread does not come back after a
	 * reload. The row is deleted on the server, but the open chat keeps its own draft in the
	 * browser and saved it again on the next autosave — after a reload the deleted session
	 * was back in the list and in the chat. When the deleted row is the open one, the draft
	 * goes with it and a fresh session id takes over.
	 */
	function deleteHistorySession( id ) {
		if ( ! id ) { return; }
		var wasActive = ( id === getActiveSessionId() );
		var dropLocally = function () {
			historyList = ( historyList || [] ).filter( function ( r ) { return r && r.id !== id; } );
			renderHistoryPopover();
		};
		return api( '/sessions/' + encodeURIComponent( id ), 'DELETE' ).then( function ( res ) {
			// "not_found" means the row was never persisted server-side (the running
			// session lives in the browser until it is saved). Gone is gone — drop it from
			// the list instead of showing an error for something that does not exist.
			if ( res && false === res.ok && 'not_found' !== res.error ) {
				setStatus( 'not_yours' === res.error
					? ( cfg.i18n.historyDeleteNotYours || 'Only the user who started this session can delete it.' )
					: ( cfg.i18n.historyDeleteFailed || 'Could not delete that session.' ) );
				return;
			}
			// The server row is gone. If that was the open chat, its browser draft would
			// write the very same session back on the next tick.
			if ( wasActive ) {
				wiDropDeletedActiveSession();
			}
			if ( res && res.sessions ) {
				historyList = res.sessions.length ? res.sessions : [];
				renderHistoryPopover();
			} else {
				dropLocally();
			}
		} ).catch( function () {
			setStatus( cfg.i18n.historyDeleteFailed || 'Could not delete that session.' );
		} );
	}

	/**
	 * Forget the open chat after its saved session was deleted (B, Tobias 2026-11-20).
	 *
	 * Order matters: the old draft is cleared under the old id, then a new id is minted, so
	 * the pending autosave cannot post the thread back under the deleted id. No save here —
	 * an idle new chat must not write an empty row on its own.
	 */
	function wiDropDeletedActiveSession() {
		if ( historySaveTimer ) {
			window.clearTimeout( historySaveTimer );
			historySaveTimer = null;
		}
		if ( sessionSaveTimer ) {
			window.clearTimeout( sessionSaveTimer );
			sessionSaveTimer = null;
		}
		try { clearAgentSessionRaw(); } catch ( eClear ) { /* ignore */ }
		setActiveSessionId( 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) );
		resetAgentSession( { skipConfirm: true, skipSave: true } );
	}

	// W1b (2026-09-11): the campaign thread is shared with the frontend mini-agent, which stores
	// it as {role, content} — the Studio renders {kind:'chat', role, text}. Accept both, so a
	// thread the mini-agent wrote is shown here instead of an empty chat.
	function wiNormalizeThreadLog( list ) {
		if ( ! Array.isArray( list ) ) {
			return [];
		}
		var out = [];
		for ( var i = 0; i < list.length; i++ ) {
			var entry = list[ i ];
			if ( ! entry ) {
				continue;
			}
			if ( entry.kind ) {
				out.push( entry );
				continue;
			}
			var text = ( typeof entry.text === 'string' && entry.text !== '' )
				? entry.text
				: ( typeof entry.content === 'string' ? entry.content : '' );
			if ( ! text ) {
				continue;
			}
			out.push( { kind: 'chat', role: ( 'user' === entry.role ? 'user' : 'agent' ), text: text } );
		}
		return out;
	}

	// The mini-agent saves no `fluidRecent`; when it is missing, the shared thread itself is the
	// recent context, so the next Studio turn does not answer as if the conversation were empty.
	function wiRecentForSavedSession( savedRecent, log ) {
		if ( Array.isArray( savedRecent ) && savedRecent.length ) {
			return savedRecent.slice();
		}
		var out = [];
		( log || [] ).forEach( function ( entry ) {
			if ( entry && entry.kind === 'chat' && entry.text ) {
				out.push( { role: ( 'user' === entry.role ? 'user' : 'assistant' ), content: entry.text } );
			}
		} );
		return out;
	}

	function applySavedSessionBlob( saved, opts ) {
		if ( ! saved || saved.v !== 1 ) {
			return;
		}
		// Fluid chat re-runs everything through /chat, so the legacy "plugin updated — re-preview
		// the plan" flow does not apply. Never surface that dev-ish notice to the host.
		var versionMismatch = saved.pluginVer && cfg.pluginVer && saved.pluginVer !== cfg.pluginVer && ! wiFluidChatOn();
		if ( saved.targetId ) {
			setAgentTargetValue( saved.targetId );
		}
		if ( saved.sessionDraft && typeof saved.sessionDraft === 'object' ) {
			sessionDraft = {
				webinarId: parseInt( saved.sessionDraft.webinarId, 10 ) || 0,
				title: saved.sessionDraft.title ? String( saved.sessionDraft.title ) : '',
				topic: saved.sessionDraft.topic ? String( saved.sessionDraft.topic ) : '',
				status: saved.sessionDraft.status ? String( saved.sessionDraft.status ) : '',
				applied: !! saved.sessionDraft.applied
			};
		}
		if ( Array.isArray( saved.draftCart ) ) {
			draftCart = saved.draftCart.slice();
			normalizeDraftCartMailItems();
		}
		var ta = $( 'wi-agent-intent' );
		if ( ta && typeof saved.intent === 'string' && ! wiFirstIdeaApplied ) {
			ta.value = sanitizeWhisperTranscript( saved.intent );
		}
		threadLog = wiNormalizeThreadLog( saved.thread );
		rebuildThreadFromLog();
		wiFluidFacts = ( saved.fluidFacts && typeof saved.fluidFacts === 'object' ) ? saved.fluidFacts : {};
		wiOpenFacts = Array.isArray( saved.openFacts ) ? saved.openFacts.slice() : [];
		wiFluidRecent = wiRecentForSavedSession( saved.fluidRecent, threadLog );
		// Sessions saved before #E-081 carry no list — then nothing is protected, exactly as before.
		wiFluidProtected = ( saved.fluidProtected && typeof saved.fluidProtected === 'object' ) ? saved.fluidProtected : {};
		wiPendingFactEditKey = '';
		// Older sessions carry neither key — then nothing counts as campaign-seeded, so a switch
		// releases nothing. That is the safe direction: it never throws away a host's own value.
		wiFactsSeededFrom = parseInt( saved.factsSeededFrom, 10 ) || 0;
		wiFactsSeededKeys = ( saved.factsSeededKeys && typeof saved.factsSeededKeys === 'object' ) ? saved.factsSeededKeys : {};
		// Sessions saved before the values were recorded carry keys without values. Then a switch
		// behaves as it did before: it releases the marked keys. Every session started from here on
		// carries the values and keeps whatever the host changed.
		wiFactsSeededVals = ( saved.factsSeededVals && typeof saved.factsSeededVals === 'object' ) ? saved.factsSeededVals : {};
		wiFactSnapshot = {};
		renderFactsPanel( wiFluidFacts, {} );
		// (Tobias 2026-09-15): bei Rückkehr — open to-dos when open items exist, but NEVER start a
		// loop (the host must not trigger work just by opening/returning to the page). A loop starts
		// only right after a fresh build (wiFinishBuildApply).
		wiOpenTasksAndLead();
		// #E-171: reset first. A session without a stage (older sessions, or one that never got an
		// estimate) must clear the previous one, otherwise the barometer of the chat we just left
		// keeps standing over the loaded one — and a manual pick would outlive every switch.
		wiResetQualityBarometer();
		if ( saved.quality && saved.quality.stage ) {
			if ( saved.quality.manual ) {
				wiQualityManual = true;
				wiRenderQualityBarometer( saved.quality.stage, saved.quality.next || '' );
			} else {
				wiUpdateQualityBarometer( saved.quality.stage, saved.quality.next || '' );
			}
		}
		planEnvelope = null;
		lastPlan = null;
		lastApplyResult = null;
		resetClarifyState( [] );
		var planWrapClear = $( 'wi-agent-plan' );
		if ( planWrapClear ) {
			planWrapClear.innerHTML = '';
		}
		var resultWrapClear = $( 'wi-agent-result' );
		if ( resultWrapClear ) {
			resultWrapClear.innerHTML = '';
		}
		if ( saved.planEnvelope ) {
			planEnvelope = saved.planEnvelope;
			if ( typeof saved.lastIntent === 'string' ) {
				lastIntent = saved.lastIntent;
			}
			if ( versionMismatch ) {
				planNeedsRepreviewAfterVersion = true;
				renderPlan( saved.planEnvelope, { stale: true } );
				resetClarifyState( [] );
			} else {
				planNeedsRepreviewAfterVersion = !! saved.planNeedsRepreviewAfterVersion;
				renderPlan( saved.planEnvelope );
				restoreClarifyFromSaved( saved.clarifyState );
			}
		} else {
			planNeedsRepreviewAfterVersion = false;
		}
		if ( ! versionMismatch ) {
			if ( saved.applyResult ) {
				lastApplyResult = saved.applyResult;
				renderResult( saved.applyResult );
			}
			if ( saved.status ) {
				setStatus( saved.status );
			}
		} else {
			var verMsg = cfg.i18n.pluginUpdatedRepreview || 'Plugin updated to %s. Preview the plan again before applying.';
			setStatus( verMsg.replace( '%s', cfg.pluginVer || '' ) );
		}
		syncIntentPlaceholder();
		syncTargetPillLabel();
		// (Tobias 2026-08-27): a restored chat with content is an ongoing conversation — the
		// target + ideas pills belong only at the start of a fresh chat, so a reload must lock
		// them again (rebuildThreadFromLog() re-renders the thread without the lock that a live
		// appendChatMessage() would otherwise fire).
		if ( agentHasChatActivity() ) {
			wiLockTargetPill();
		}
		syncSessionWebinarHeading();
		renderDraftCart();
		syncWorkflowSteps();
		syncEmptyState();
		if ( planEnvelope && threadLog.length ) {
			var tail = threadLog[ threadLog.length - 1 ];
			if ( tail && tail.kind === 'chat' && tail.role === 'agent' && ! tail.planSnapshot ) {
				tail.planSnapshot = capturePlanTurnSnapshot();
			}
		}
		// A synthetic blank (no saved draft for that thread) must NOT be persisted: the follow-up
		// server GET may fail/return empty, and a stored blank would then survive reload and be
		// posted over the campaign's shared thread. Leaving local storage untouched means a later
		// peek returns null and the server restore runs again.
		if ( ! ( opts && opts.synthetic ) ) {
			try {
				writeAgentSessionRaw( JSON.stringify( saved ) );
			} catch ( eBlob ) {
				/* ignore */
			}
		}
	}

	function restoreAgentSessionFromServerIfEmpty() {
		var id = getActiveSessionId();
		wiSessionRestorePending = true;
		api( '/sessions/' + encodeURIComponent( id ), 'GET' ).then( function ( res ) {
			wiSessionRestorePending = false;
			if ( ! res || ! res.session ) {
				loadHistorySessionsList();
				return;
			}
			sessionRestoring = true;
			try {
				applySavedSessionBlob( res.session );
			} finally {
				sessionRestoring = false;
			}
			scheduleSaveSession();
			scheduleAgentViewportLayout();
			loadHistorySessionsList();
		} ).catch( function () {
			wiSessionRestorePending = false;
			loadHistorySessionsList();
		} );
	}

	function switchToHistorySession( id, skipSaveCurrent ) {
		if ( ! id || id === getActiveSessionId() ) {
			closeAgentPopover();
			return;
		}
		var load = function () {
			api( '/sessions/' + encodeURIComponent( id ), 'GET' ).then( function ( res ) {
				if ( ! res || ! res.session ) {
					return;
				}
				sessionRestoring = true;
				try {
					setActiveSessionId( id );
					applySavedSessionBlob( res.session );
				} finally {
					sessionRestoring = false;
					sessionHydrated = true;
				}
				scheduleSaveSession();
				scheduleAgentViewportLayout();
				loadHistorySessionsList();
				closeAgentPopover();
			} );
		};
		if ( skipSaveCurrent ) {
			load();
			return;
		}
		flushSaveSession();
		var pending = flushHistoryServerSave();
		if ( pending && pending.then ) {
			pending.then( load );
		} else {
			load();
		}
	}

	// W1b (2026-09-11): the target select is the Studio's other way into a campaign. Picking one
	// joins (or returns to) that campaign's shared thread fe<id>; clearing it goes back to the
	// per-admin new-webinar thread. The thread being left is saved under its own id first, so one
	// thread's draft can never be written into another's.
	function wiSwitchSessionForTarget() {
		var campaignId = selectedWebinarId();
		var current = getActiveSessionId();
		var currentCampaignId = wiCampaignIdFromSessionId( current );
		if ( campaignId > 0 ? ( currentCampaignId === campaignId ) : ( 0 === currentCampaignId ) ) {
			return;
		}
		// Persist the thread being left under its own id BEFORE the active id changes.
		flushSaveSession();
		var load = function () {
			var nextId;
			if ( campaignId > 0 ) {
				nextId = 'fe' + campaignId;
			} else {
				nextId = readStoredAdminSessionId();
				if ( ! nextId || wiCampaignIdFromSessionId( nextId ) > 0 ) {
					nextId = 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 );
				}
			}
			setActiveSessionId( nextId );
			var local = peekSavedAgentSession();
			sessionRestoring = true;
			try {
				if ( local ) {
					applySavedSessionBlob( local );
				} else {
					// No local draft for this thread yet: clear the visible chat (the blank carries
					// the target, so the select is untouched) and load what the server holds for it.
					// Synthetic, so it is never written to local storage (see applySavedSessionBlob).
					applySavedSessionBlob( {
						v: 1,
						savedAt: Date.now(),
						pluginVer: cfg.pluginVer || '',
						targetId: campaignId > 0 ? String( campaignId ) : '',
						intent: '',
						thread: [],
						fluidRecent: []
					}, { synthetic: true } );
				}
			} finally {
				sessionRestoring = false;
				sessionHydrated = true;
			}
			// A thread's saved blob may carry a target of its own; the host's current pick wins.
			setAgentTargetValue( campaignId > 0 ? campaignId : '' );
			syncSessionDraftFromTarget();
			syncTargetPillLabel();
			syncSessionWebinarHeading();
			scheduleAgentViewportLayout();
			loadHistorySessionsList();
			if ( campaignId > 0 && ! local ) {
				// Sets wiSessionRestorePending until it resolves, so the blank above is never
				// posted over the thread the server is about to hand back.
				restoreAgentSessionFromServerIfEmpty();
			} else {
				scheduleSaveSession();
			}
		};
		// Chain on the flush promise, exactly like switchToHistorySession(): the old thread's id
		// must not be re-applied by the POST response after the new id was already set.
		var pending = flushHistoryServerSave();
		if ( pending && pending.then ) {
			pending.then( load );
		} else {
			load();
		}
	}

	function startNewAgentHistorySession() {
		flushSaveSession();
		var pending = flushHistoryServerSave();
		var begin = function () {
			setActiveSessionId( 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) );
			resetAgentSession( { skipConfirm: true } );
			loadHistorySessionsList();
			closeAgentPopover();
		};
		if ( pending && pending.then ) {
			pending.then( begin );
		} else {
			begin();
		}
	}

	function initAgentHistoryUi() {
		// Starting a new webinar is its own toolbar affordance (the "+" next to the clock),
		// matching the WP admin-bar "+ New" and the "new chat" plus icon in every major AI tool.
		// The history (clock) dropdown now lists only past sessions.
		var newTopBtn = $( 'wi-agent-toolbar-new' );
		var listEl = $( 'wi-agent-history-list' );
		if ( newTopBtn ) {
			newTopBtn.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				startNewAgentHistorySession();
			} );
		}
		var clearBtn = $( 'wi-agent-history-clear' );
		if ( clearBtn ) {
			clearBtn.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				ev.stopPropagation();
				if ( ! window.confirm( cfg.i18n.historyClearConfirm || 'Delete all saved sessions?' ) ) {
					return;
				}
				api( '/sessions', 'DELETE' ).then( function ( res ) {
					historyList = ( res && res.sessions && res.sessions.length ) ? res.sessions : [];
					renderHistoryPopover();
				} ).catch( function () {
					setStatus( cfg.i18n.historyDeleteFailed || 'Could not delete that session.' );
				} );
			} );
		}
		if ( listEl ) {
			listEl.addEventListener( 'click', function ( ev ) {
				var t = ev.target;
				while ( t && t !== listEl ) {
					if ( t.classList && t.classList.contains( 'wi-agent-history-delete' ) ) {
						// Tidy up (#A1275) — must never double as "open this session".
						ev.preventDefault();
						ev.stopPropagation();
						var delId = t.getAttribute( 'data-delete-id' );
						if ( delId ) {
							deleteHistorySession( delId );
						}
						return;
					}
					if ( t.classList && t.classList.contains( 'wi-agent-history-item' ) ) {
						var sid = t.getAttribute( 'data-session-id' );
						if ( sid ) {
							switchToHistorySession( sid );
						}
						return;
					}
					t = t.parentNode;
				}
			} );
		}
		// Der Klick auf den Verlauf läuft seit 2026-10-02 über initAgentPopovers(), damit er
		// sich genau wie das Frage-Icon verhält: Klick auf → zu, Klick wieder → auf. Kein
		// Hover-Öffnen mehr (vorher öffnete 180 ms Hover und hing zusätzlich am Laden).
	}

	function logThreadEntry( entry ) {
		if ( sessionRestoring || ! entry ) {
			return;
		}
		threadLog.push( entry );
		scheduleSaveSession();
	}

	function restoreClarifyFromSaved( savedClarify ) {
		if ( ! savedClarify || ! savedClarify.questions || ! savedClarify.questions.length ) {
			renderClarifyWizard( [] );
			return;
		}
		clarifyState = {
			questions: savedClarify.questions,
			answers: savedClarify.answers || {},
			index: savedClarify.index || 0,
			complete: !! savedClarify.complete
		};
		if ( lastPlan && clarifyState.answers ) {
			lastPlan.clarify_answers = clarifyState.answers;
		}
		var wrap = $( 'wi-agent-clarify' );
		if ( clarifyState.complete ) {
			if ( wrap ) {
				wrap.innerHTML = clarifyDoneHtml();
				wrap.classList.add( 'is-visible' );
			}
		} else {
			renderClarifyStep();
		}
		syncClarifyConfirmGate();
	}

	function peekSavedAgentSession() {
		try {
			var raw = readAgentSessionRaw();
			if ( ! raw ) {
				return null;
			}
			var saved = JSON.parse( raw );
			if ( ! saved || saved.v !== 1 ) {
				return null;
			}
			return saved;
		} catch ( e ) {
			return null;
		}
	}

	function restoreIntentDraftEarly() {
		var saved = peekSavedAgentSession();
		if ( ! saved ) {
			return;
		}
		var ta = $( 'wi-agent-intent' );
		if ( ta && typeof saved.intent === 'string' ) {
			ta.value = saved.intent;
			// Restored text is SELECTED on open (Tobias 2026-07-30, choice A): typing overwrites it,
			// one click keeps it. Same behaviour as the public prompter surface — the rescue stays
			// exactly as intended (nothing a person wrote is lost) without the old sentence sticking
			// in the field. Standard draft-field behaviour, nothing a host has to learn.
			// Only when there is something to select, and never scroll the admin page on load.
			if ( saved.intent ) {
				ta.focus( { preventScroll: true } );
				ta.select();
			}
		}
	}

	// The dashboard idea card starts a NEW webinar. Keep the previous session in history
	// (save it to the server first), then drop the local draft and mint a fresh session id.
	function wiStartFreshIdeaSession() {
		try {
			var prevRaw = readAgentSessionRaw();
			var prevId = getActiveSessionId();
			if ( prevRaw && prevId ) {
				var prev = null;
				try { prev = JSON.parse( prevRaw ); } catch ( eParse ) { prev = null; }
				if ( prev && prev.v === 1 ) {
					api( '/sessions', 'POST', { id: prevId, session: prev } ).catch( function () { /* keep going */ } );
				}
			}
		} catch ( ePrev ) { /* ignore */ }
		try { clearAgentSessionRaw(); } catch ( eClear ) { /* ignore */ }
		setActiveSessionId( 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) );
	}

	function restoreAgentSession() {
		if ( wiUrlStartsNewWebinar ) {
			// Fresh webinar from the dashboard idea card (typed idea OR mic): do not restore the old session.
			wiStartFreshIdeaSession();
			wiConsumeNewWebinarMarker();
			sessionHydrated = true;
			loadHistorySessionsList();
			return;
		}
		// W1b (2026-09-11): arriving from a campaign (?wi_start=<id>) means the Studio joins that
		// campaign's shared thread — the same fe<id> the frontend mini-agent uses.
		var wiStartCampaignId = wiStartCampaignIdFromUrl();
		if ( wiStartCampaignId > 0 ) {
			setActiveSessionId( 'fe' + wiStartCampaignId );
		}
		var saved = peekSavedAgentSession();
		if ( ! saved ) {
			getActiveSessionId();
			sessionHydrated = true;
			restoreAgentSessionFromServerIfEmpty();
			return;
		}
		sessionRestoring = true;
		try {
			applySavedSessionBlob( saved );
		} finally {
			sessionRestoring = false;
			sessionHydrated = true;
		}
		scheduleSaveSession();
		scheduleAgentViewportLayout();
		loadHistorySessionsList();
		maybeAutoRevealFactsDrawer();
	}

	function resetAgentSession( opts ) {
		opts = opts || {};
		if ( ! opts.skipConfirm && ! window.confirm( cfg.i18n.resetConfirm || 'Clear this Agent session and start fresh?' ) ) {
			return;
		}
		// W1b (Fork 1, 2026-09-11): a reset started on the shared campaign thread fe<cid> must
		// never flush or empty that shared server row — Studio and frontend mini-agent live in
		// it together. Detect it here and take the local-only path below.
		var resetFromCampaign = wiCampaignIdFromSessionId( getActiveSessionId() ) > 0;
		// A fresh chat gets the choice back — new vs. improve is decided once per chat.
		wiUnlockTargetPill();
		if ( ! opts.skipConfirm && ! resetFromCampaign ) {
			flushSaveSession();
			flushHistoryServerSave();
		}
		resetMicRecState();
		clearWebSpeechBlocked();
		try {
			clearAgentSessionRaw();
		} catch ( e3 ) {
			/* ignore */
		}
		threadLog = [];
		planEnvelope = null;
		lastApplyResult = null;
		lastPlan = null;
		planNeedsRepreviewAfterVersion = false;
		sessionDraft = { webinarId: 0, title: '', topic: '' };
		draftCart = [];
		var carriedFacts = opts.keepFacts ? JSON.parse( JSON.stringify( wiFluidFacts || {} ) ) : null;
		wiFluidFacts = {};
		wiFluidRecent = [];
		wiOpenFacts = [];
		// #E-081: a fresh chat protects nothing. Facts carried over on purpose (keepFacts) keep
		// their protection below, because they are the host's own values.
		if ( ! opts.keepFacts ) { wiFluidProtected = {}; }
		wiPendingFactEditKey = '';
		// A fresh chat has no campaign behind its panel yet. Facts carried over on purpose
		// (keepFacts) count as the host's from here on, so they are never released by a switch.
		wiFactsSeededFrom = 0;
		wiFactsSeededKeys = {};
		wiFactsSeededVals = {};
		wiFactSnapshot = {};
		// #E-171: the quality estimate belongs to the chat, not to the panel.
		wiResetQualityBarometer();
		wiSetPendingBuild( null );
		wiFactsHintShown = false;
		if ( carriedFacts && Object.keys( carriedFacts ).length ) {
			wiFluidFacts = carriedFacts;
		}
		renderFactsPanel( wiFluidFacts, {} );
		var fluidOptRow = document.querySelector( '.wi-fluid-optrow' );
		if ( fluidOptRow ) { fluidOptRow.remove(); }
		resetClarifyState( [] );
		var thread = $( 'wi-agent-thread' );
		if ( thread ) {
			thread.innerHTML = '';
		}
		var planWrap = $( 'wi-agent-plan' );
		if ( planWrap ) {
			planWrap.innerHTML = '';
		}
		var cartWrapReset = $( 'wi-agent-draft-cart' );
		if ( cartWrapReset ) {
			cartWrapReset.innerHTML = '';
			cartWrapReset.hidden = true;
		}
		var clarifyWrap = $( 'wi-agent-clarify' );
		if ( clarifyWrap ) {
			clarifyWrap.innerHTML = '';
			clarifyWrap.classList.remove( 'is-visible' );
		}
		var resultWrap = $( 'wi-agent-result' );
		if ( resultWrap ) {
			resultWrap.innerHTML = '';
		}
		// P1.1: a fresh session has no webinar yet — clear the page-review action bar (Registration /
		// Thank-you / Room / next pulse / Settings). Otherwise the last webinar's buttons + a Settings
		// link pointing at the previous campaign linger after "+".
		var actionbarWrap = $( 'wi-agent-actionbar' );
		if ( actionbarWrap ) {
			actionbarWrap.innerHTML = '';
			actionbarWrap.hidden = true;
		}
		var intentTa = $( 'wi-agent-intent' );
		if ( intentTa ) {
			intentTa.value = '';
			autoGrowIntent( intentTa );
		}
		// E2: ein Reset leert das Feld, also auch die Datei-Chips.
		wiClearPendingFiles();
		setAgentTargetValue( '' );
		setStatus( '' );
		syncEmptyState();
		syncIntentPlaceholder();
		syncTargetPillLabel();
		syncSessionWebinarHeading();
		syncWorkflowSteps();
		// W1b (Fork 1): the local draft above was cleared; leaving the active id at fe<cid> would
		// make the save below POST an empty session over the shared campaign row. Mint a fresh
		// per-admin thread instead, so the shared fe<cid> row is simply left intact.
		if ( resetFromCampaign ) {
			setActiveSessionId( 's' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 ) );
		}
		if ( ! opts.skipSave ) {
			scheduleSaveSession();
		}
	}

	function $( id ) {
		return document.getElementById( id );
	}

	// Strang A (P6, 2026-08-17): the Settings modal. A READABLE reference to the writable global
	// settings, grouped by Settings-page tab, each field with its live value and a deep link to the
	// exact tab + field on the Settings page. Deliberately NOT an inline write surface: writing an
	// install-wide setting must keep going through the chat agent, which announces the change and
	// waits for the host's agreement before applying (#E-0nn). The modal exists so the host sees
	// every writable setting in one place and the agent can point at one while it leads the
	// conversation — not so a switch here can flip a value the agent never confirmed.
	function wiSettingsValueDisplay( type, value ) {
		if ( value === null || value === undefined || value === '' ) {
			return '<span class="wi-agent-settings-none">' + esc( cfg.i18n.settingsNotSet || 'not set' ) + '</span>';
		}
		if ( 'bool' === type || 'yesno' === type ) {
			var on = 'yesno' === type ? '1' === String( value ) : ! ! value;
			return on
				? '<span class="wi-agent-settings-on">' + esc( cfg.i18n.settingsOn || 'on' ) + '</span>'
				: '<span class="wi-agent-settings-off">' + esc( cfg.i18n.settingsOff || 'off' ) + '</span>';
		}
		if ( 'color' === type ) {
			var c = String( value );
			return '<span class="wi-agent-settings-swatch" style="background:' + escAttr( c ) + '"></span> ' + esc( c );
		}
		return esc( String( value ) );
	}

	function wiRenderSettingsModal() {
		var body = $( 'wi-agent-settings-modal-body' );
		if ( ! body ) {
			return;
		}
		var data = ( window.wiAgentSettings && window.wiAgentSettings.modules ) || [];
		if ( ! data.length ) {
			body.innerHTML = '<p class="description">' + esc( cfg.i18n.settingsNone || 'No writable settings found.' ) + '</p>';
			return;
		}
		var html = '';
		data.forEach( function ( module ) {
			html += '<div class="wi-agent-settings-module">';
			html += '<div class="wi-agent-settings-module__head">';
			html += '<h3 class="wi-agent-settings-module__title">' + esc( module.title || '' ) + '</h3>';
			if ( module.url ) {
				html += '<a class="wi-agent-settings-module__open button button-small" href="' + escAttr( module.url ) + '" target="_blank" rel="noopener">' + esc( cfg.i18n.settingsOpenTab || 'Open tab' ) + '</a>';
			}
			html += '</div>';
			html += '<ul class="wi-agent-settings-module__fields">';
			( module.fields || [] ).forEach( function ( field ) {
				html += '<li class="wi-agent-settings-field' + ( field.editable ? '' : ' wi-agent-settings-field--locked' ) + '">';
				html += '<div class="wi-agent-settings-field__row">';
				html += '<div class="wi-agent-settings-field__label">' + esc( field.label || field.key ) + '</div>';
				html += '<div class="wi-agent-settings-field__value">' + wiSettingsValueDisplay( field.type, field.value ) + '</div>';
				if ( field.url ) {
					html += '<a class="wi-agent-settings-field__goto dashicons dashicons-external" href="' + escAttr( field.url ) + '" target="_blank" rel="noopener" title="' + escAttr( cfg.i18n.settingsGoTo || 'Open on the Settings page' ) + '" aria-label="' + escAttr( cfg.i18n.settingsGoTo || 'Open on the Settings page' ) + '"></a>';
				}
				html += '</div>';
				if ( field.read_only || field.taboo ) {
					html += '<div class="wi-agent-settings-field__hint">' + esc( cfg.i18n.settingsReadOnly || 'Read-only — the agent can show it but not change it.' ) + '</div>';
				}
				html += '</li>';
			} );
			html += '</ul>';
			html += '</div>';
		} );
		body.innerHTML = html;
	}

	// P9: der eine Lern-Schalter. Einmal verdrahtet, nicht bei jedem Oeffnen neu —
	// sonst haengen nach dem dritten Oeffnen drei Zuhoerer am selben Kaestchen.
	var wiLearningToggleWired = false;
	function wiWireLearningToggle() {
		if ( wiLearningToggleWired ) {
			return;
		}
		var box = $( 'wi-agent-learning-toggle' );
		if ( ! box ) {
			return;
		}
		wiLearningToggleWired = true;
		box.addEventListener( 'change', function () {
			var state = $( 'wi-agent-learning-state' );
			var want  = !! box.checked;
			box.disabled = true;
			if ( state ) {
				state.textContent = cfg.i18n.learningSaving || 'Saving…';
			}
			api( 'agent/learning', 'POST', { enabled: want ? 1 : 0 } )
				.then( function ( res ) {
					box.checked = !! ( res && res.enabled );
					if ( state ) {
						state.textContent = ( res && res.message ) ? res.message : '';
					}
				} )
				.catch( function () {
					// Kein stiller Rueckfall: das Kaestchen springt zurueck und sagt, dass
					// nichts gespeichert wurde — sonst glaubt der Gastgeber, es sei aus.
					box.checked = ! want;
					if ( state ) {
						state.textContent = cfg.i18n.learningSaveFailed || 'Could not save that just now — nothing changed.';
					}
				} )
				.then( function () {
					box.disabled = false;
				} );
		} );
	}

	function wiOpenSettingsModal() {
		var modal = $( 'wi-agent-settings-modal' );
		if ( ! modal ) {
			return;
		}
		wiRenderSettingsModal();
		wiWireLearningToggle();
		modal.hidden = false;
		document.body.classList.add( 'wi-agent-settings-modal--open' );
		var closeBtn = modal.querySelector( '[data-wi-settings-close]' );
		if ( closeBtn ) {
			closeBtn.focus();
		}
	}

	function wiCloseSettingsModal() {
		var modal = $( 'wi-agent-settings-modal' );
		if ( ! modal ) {
			return;
		}
		modal.hidden = true;
		document.body.classList.remove( 'wi-agent-settings-modal--open' );
	}

	function initAgentSettingsModal() {
		var btn = $( 'wi-agent-toolbar-settings' );
		var modal = $( 'wi-agent-settings-modal' );
		if ( btn && modal ) {
			btn.addEventListener( 'click', function ( ev ) {
				ev.stopPropagation();
				closeAgentPopover();
				wiOpenSettingsModal();
			} );
			modal.querySelectorAll( '[data-wi-settings-close]' ).forEach( function ( el ) {
				el.addEventListener( 'click', function () {
					wiCloseSettingsModal();
				} );
			} );
			document.addEventListener( 'keydown', function ( ev ) {
				if ( 'Escape' === ev.key && ! modal.hidden ) {
					wiCloseSettingsModal();
				}
			} );
		}
	}

	function setStatus( msg ) {
		var el = $( 'wi-agent-status' );
		if ( el ) {
			el.textContent = msg || '';
		}
	}

	// C2 (2026-07-27 test): once a webinar already exists (draft or published), the composer's
	// main action is "Update", not "Create" — and the separate draft-preview button goes away,
	// because there is nothing left to "view" that the chat + facts panel do not already show.
	function wiHasExistingWebinarTarget() {
		return !! ( ( sessionDraft && sessionDraft.webinarId > 0 ) || ( wiFluidFacts && wiFluidFacts.existing_webinar_id ) );
	}
	function wiDraftAlreadyExists() {
		return !! ( lastPlan || planEnvelope ) || wiHasExistingWebinarTarget();
	}
	function wiConfirmButtonLabel() {
		return wiHasExistingWebinarTarget() ? ( cfg.i18n.confirmUpdate || 'Update' ) : ( cfg.i18n.confirmCreate || 'Create' );
	}

	function updateConfirmButtonVisual() {
		var confirmBtn = $( 'wi-agent-confirm' );
		if ( ! confirmBtn ) {
			return;
		}
		// Fluid chat: a proposed build/improve is an applicable change even before a plan card
		// exists — the host needs an active "Confirm & apply" affordance, not just the agent text.
		var ready = confirmPlanReady() || ( wiFluidChatOn() && !! wiPendingBuild );
		confirmBtn.disabled = ! ready;
		// C1 (2026-07-27 test, said twice): an inactive action goes away, it does not sit there
		// greyed out taking up composer space.
		confirmBtn.hidden = ! ready;
		if ( ready ) {
			confirmBtn.classList.add( 'button-primary' );
		} else {
			confirmBtn.classList.remove( 'button-primary' );
		}
		confirmBtn.textContent = wiConfirmButtonLabel();
		// "View draft" only until a draft/webinar exists — after that the Create/Update button
		// above is the only action left (Tobias 2026-07-27: "I would never click update draft again").
		var previewBtn = $( 'wi-agent-preview' );
		if ( previewBtn ) {
			previewBtn.hidden = !! previewBtn.disabled || wiDraftAlreadyExists();
		}
		syncClarifyDoneCopy();
	}

	// #A1312: REST requests are not wp-admin requests, so WordPress answers them in the SITE
	// language, not in the language the host set for himself. That is why a German admin got
	// English agent replies (notices, error bubbles) even though the translation exists.
	// `_locale=user` is the core-supported switch for exactly this — wp.apiFetch adds it to
	// every block-editor request for the same reason.
	// B5 (Tobias 2026-11-16): die Sprachwahl haengt an der FERTIGEN Adresse, nie am Pfad.
	// Mit leerem Permalink traegt `cfg.root` schon `?rest_route=/wi/v1/agent`; ein `?` im Pfad
	// machte daraus `…?rest_route=/wi/v1/agent/chat?_locale=user`, und WordPress las
	// `chat?_locale=user` als Route und antwortete `rest_no_route` (auf /funnel ausgeloest).
	function apiUrl( path ) {
		var root = String( cfg.root || '' );
		var rest = String( path || '' );
		// Plain permalinks: root is ".../index.php?rest_route=/wi/v1/agent". A "?" inside the
		// path would start a second query string, the rest_route value then ends in
		// "/webinars?limit=2000" and WordPress answers rest_no_route (404). Gemessen am
		// 20.11. auf /funnel4: /agent/webinars?limit=2000 war 404, /agent/status ohne Query 200.
		if ( root.indexOf( '?' ) !== -1 && rest.indexOf( '?' ) !== -1 ) {
			rest = rest.replace( '?', '&' );
		}
		var url = root + rest;
		if ( /[?&]_locale=/.test( url ) ) {
			return url;
		}
		return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + '_locale=user';
	}

	function api( path, method, body, signal ) {
		return fetch( apiUrl( path ), {
			method: method,
			headers: {
				'Content-Type': 'application/json',
				// Makes wp_is_json_request() true for GET calls too, so `_locale=user` is honored.
				'Accept': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			credentials: 'same-origin',
			signal: signal || undefined,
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
					} else if ( data && data.code ) {
						msg = String( data.code );
					}
					var err = new Error( msg );
					// BQ: callers need to tell "this thing is gone" from "the network hiccupped".
					// The message is translated into 26 languages and must never be matched on;
					// the code and the status are stable. Additive — existing callers read .message.
					err.code   = ( data && data.code ) ? String( data.code ) : '';
					err.status = r.status;
					throw err;
				}
				return data;
			} );
		} );
	}

	function esc( str ) {
		var d = document.createElement( 'div' );
		d.textContent = str == null ? '' : String( str );
		return d.innerHTML;
	}

	function kernelVersionLabel( version ) {
		if ( ! version ) {
			return '';
		}
		return '<p style="margin:0 0 8px;color:#646970;"><small>' + esc( 'Kernel v' + version ) + '</small></p>';
	}

	function intentSlotsSummaryHtml( plan ) {
		var data = plan && plan.data ? plan.data : plan;
		if ( ! data ) {
			return '';
		}
		var html = '';
		if ( data.intent_slots_summary && data.intent_slots_summary.length ) {
			html += '<div class="wi-agent-intent-slots" style="margin:8px 0;padding:10px 12px;border-left:3px solid #72aee6;background:#f0f6fc;">';
			html += '<strong>' + esc( cfg.i18n.intentSlotsTitle || 'What we understood' ) + '</strong><ul style="margin:6px 0 0;">';
			data.intent_slots_summary.forEach( function ( line ) {
				html += '<li>' + esc( line ) + '</li>';
			} );
			html += '</ul></div>';
		}
		if ( data.intent_slots && data.intent_slots.open && data.intent_slots.open.length ) {
			html += '<p class="wi-agent-intent-open description">' + esc( ( cfg.i18n.intentOpenCount || '%d text block(s) still open, answer the question below.' ).replace( '%d', String( data.intent_slots.open.length ) ) ) + '</p>';
		}
		return html;
	}

	function planNotesForUi( notes ) {
		if ( ! notes || ! notes.length ) {
			return [];
		}
		return notes.filter( function ( note ) {
			var n = ( note || '' ).toLowerCase();
			if ( n.indexOf( 'dauerpuls' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'next pulse' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'suggested next' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'tip after apply' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'best webinar' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'parsed by the ai planner' ) !== -1 ) {
				return false;
			}
			if ( n.indexOf( 'regex heuristics' ) !== -1 ) {
				return false;
			}
			return true;
		} );
	}

	function resetClarifyState( questions ) {
		clarifyState.questions = Array.isArray( questions ) ? questions : [];
		clarifyState.answers = {};
		clarifyState.index = 0;
		clarifyState.complete = clarifyState.questions.length < 1;
	}

	function clarifyNeedsInput() {
		return clarifyState.questions.length > 0 && ! clarifyState.complete;
	}

	function confirmPlanReady() {
		return !! lastPlan && ! clarifyNeedsInput() && ! draftCartBlocksApply() && ! planNeedsRepreviewAfterVersion;
	}

	function clarifyDoneMessage() {
		if ( confirmPlanReady() ) {
			return cfg.i18n.clarifyDone || 'Thanks. You can confirm & apply now.';
		}
		if ( planNeedsRepreviewAfterVersion ) {
			return ( cfg.i18n.pluginUpdatedRepreview || 'Plugin updated to %s. Preview the plan again before applying.' ).replace( '%s', cfg.pluginVer || '' );
		}
		if ( draftCartBlocksApply() ) {
			return cfg.i18n.cartCoreExcluded || 'Include the webinar in your draft cart to apply.';
		}
		return cfg.i18n.clarifyRepreviewFirst || 'Preview the plan again, then confirm & apply.';
	}

	function syncClarifyDoneCopy() {
		var doneP = document.querySelector( '.wi-agent-clarify-done' );
		if ( doneP ) {
			doneP.textContent = clarifyDoneMessage();
		}
	}

	function syncClarifyConfirmGate() {
		updateConfirmButtonVisual();
	}

	function clarifyAnswerLabels( q, answer ) {
		if ( ! q || ! answer ) {
			return [];
		}
		if ( answer.labels && answer.labels.length ) {
			return answer.labels.slice();
		}
		var labels = [];
		var choices = answer.choices && answer.choices.length ? answer.choices : ( answer.choice ? [ answer.choice ] : [] );
		choices.forEach( function ( id ) {
			if ( 'other' === id && answer.other ) {
				labels.push( answer.other );
				return;
			}
			( q.options || [] ).forEach( function ( opt ) {
				if ( opt && opt.id === id ) {
					labels.push( opt.label || opt.id );
				}
			} );
		} );
		return labels;
	}

	function finishClarifyEarly() {
		clarifyState.complete = true;
		if ( lastPlan ) {
			lastPlan.clarify_answers = clarifyState.answers;
		}
		var wrap = $( 'wi-agent-clarify' );
		if ( wrap ) {
			wrap.innerHTML = clarifyDoneHtml();
			wrap.classList.add( 'is-visible' );
			bindClarifyBuildNow( wrap );
		}
		syncClarifyConfirmGate();
		syncWorkflowSteps();
		scheduleSaveSession();
	}

	function bindClarifyBuildNow( root ) {
		var scope = root || document;
		var btn = scope.querySelector ? scope.querySelector( '#wi-agent-build-now' ) : null;
		if ( ! btn ) {
			btn = $( 'wi-agent-build-now' );
		}
		if ( ! btn ) {
			return;
		}
		btn.addEventListener( 'click', finishClarifyEarly );
	}

	function clarifyDoneHtml() {
		var html = '<div class="wi-agent-clarify-done-card">';
		html += '<p class="wi-agent-clarify-done">' + esc( clarifyDoneMessage() ) + '</p>';
		if ( clarifyState.answers && Object.keys( clarifyState.answers ).length ) {
			html += '<ul class="wi-agent-clarify-recap">';
			clarifyState.questions.forEach( function ( q ) {
				if ( ! q || ! q.id || ! clarifyState.answers[ q.id ] ) {
					return;
				}
				var labels = clarifyAnswerLabels( q, clarifyState.answers[ q.id ] );
				if ( ! labels.length ) {
					return;
				}
				html += '<li><strong>' + esc( q.prompt || q.id ) + '</strong>: ' + esc( labels.join( '; ' ) ) + '</li>';
			} );
			html += '</ul>';
		}
		if ( lastPlan && lastPlan.steps && lastPlan.steps.length ) {
			html += '<p class="wi-agent-clarify-apply-hint">' + esc( cfg.i18n.clarifyApplyHint || 'When you confirm, the agent will:' ) + '</p>';
			html += '<ol class="wi-agent-clarify-apply-steps">';
			lastPlan.steps.forEach( function ( step ) {
				if ( ! step ) {
					return;
				}
				html += '<li>' + esc( step.label || step.tool || '' ) + '</li>';
			} );
			html += '</ol>';
		}
		html += '<p class="description">' + esc( cfg.i18n.continueChatHint || 'You can keep chatting below to refine. Then preview again before apply.' ) + '</p>';
		html += '</div>';
		return html;
	}

	function renderClarifyWizard( questions ) {
		var wrap = $( 'wi-agent-clarify' );
		if ( ! wrap ) {
			return;
		}
		resetClarifyState( questions );
		if ( ! clarifyState.questions.length ) {
			wrap.innerHTML = '';
			wrap.classList.remove( 'is-visible' );
			syncClarifyConfirmGate();
			return;
		}
		wrap.classList.add( 'is-visible' );
		renderClarifyStep();
		syncClarifyConfirmGate();
	}

	function renderClarifyStep() {
		var wrap = $( 'wi-agent-clarify' );
		if ( ! wrap || clarifyState.complete || ! clarifyState.questions.length ) {
			if ( wrap ) {
				wrap.innerHTML = '';
				wrap.classList.remove( 'is-visible' );
			}
			return;
		}
		var q = clarifyState.questions[ clarifyState.index ];
		if ( ! q ) {
			clarifyState.complete = true;
			renderClarifyStep();
			syncClarifyConfirmGate();
			return;
		}
		var total = clarifyState.questions.length;
		var num = clarifyState.index + 1;
		var multi = !! q.allow_multiple;
		var html = '<div class="wi-agent-clarify-card">';
		html += '<p class="wi-agent-clarify-kicker">' + esc( ( cfg.i18n.clarifyProgress || 'Question %1$s of %2$s' ).replace( '%1$s', String( num ) ).replace( '%2$s', String( total ) ) ) + '</p>';
		html += '<h3 class="wi-agent-clarify-prompt">' + esc( q.prompt || '' ) + '</h3>';
		if ( q.hint ) {
			html += '<p class="wi-agent-clarify-hint description">' + esc( q.hint ) + '</p>';
		}
		html += '<div class="wi-agent-clarify-options" role="' + ( multi ? 'group' : 'radiogroup' ) + '" aria-label="' + escAttr( q.prompt || '' ) + '">';
		( q.options || [] ).forEach( function ( opt ) {
			if ( ! opt || ! opt.id ) {
				return;
			}
			html += '<label class="wi-agent-clarify-option">';
			html += '<input type="' + ( multi ? 'checkbox' : 'radio' ) + '" name="wi-agent-clarify-choice" value="' + escAttr( opt.id ) + '">';
			html += '<span class="wi-agent-clarify-option-label">' + esc( opt.label || opt.id );
			if ( opt.recommended ) {
				html += ' <span class="wi-agent-clarify-rec-badge">' + esc( cfg.i18n.clarifyRecommended || 'Suggested for your topic' ) + '</span>';
			}
			html += '</span>';
			html += '</label>';
		} );
		if ( q.allow_other !== false ) {
			html += '<label class="wi-agent-clarify-option wi-agent-clarify-option--other">';
			html += '<input type="' + ( multi ? 'checkbox' : 'radio' ) + '" name="wi-agent-clarify-choice" value="other">';
			html += '<span class="wi-agent-clarify-option-label">' + esc( cfg.i18n.clarifyOther || 'Other (type below)' ) + '</span>';
			html += '</label>';
			html += '<textarea class="wi-agent-clarify-other" rows="2" placeholder="' + escAttr( cfg.i18n.clarifyOtherPlaceholder || 'Your answer…' ) + '"></textarea>';
		}
		html += '</div>';
		if ( multi ) {
			html += '<p class="wi-agent-clarify-multi-hint description">' + esc( cfg.i18n.clarifyMultiHint || 'Select one or more. You can match different reminder emails.' ) + '</p>';
		}
		html += '<p class="wi-agent-clarify-actions">';
		html += '<button type="button" class="button button-primary" id="wi-agent-clarify-next" disabled>' + esc( cfg.i18n.clarifyContinue || 'Continue' ) + '</button> ';
		html += '<button type="button" class="button" id="wi-agent-clarify-skip">' + esc( cfg.i18n.clarifySkip || 'Skip - not relevant' ) + '</button> ';
		html += '<button type="button" class="button" id="wi-agent-build-now">' + esc( cfg.i18n.buildNow || 'Build webinar now' ) + '</button>';
		html += '</p></div>';
		wrap.innerHTML = html;
		bindClarifyBuildNow( wrap );

		var nextBtn = $( 'wi-agent-clarify-next' );
		var skipBtn = $( 'wi-agent-clarify-skip' );
		var otherTa = wrap.querySelector( '.wi-agent-clarify-other' );
		var inputs = wrap.querySelectorAll( 'input[name="wi-agent-clarify-choice"]' );

		function selectedChoices() {
			var ids = [];
			inputs.forEach( function ( input ) {
				if ( input.checked ) {
					ids.push( input.value );
				}
			} );
			return ids;
		}

		function syncNextEnabled() {
			var choices = selectedChoices();
			var ok = choices.length > 0;
			if ( choices.indexOf( 'other' ) >= 0 && otherTa ) {
				ok = !! ( otherTa.value || '' ).replace( /^\s+|\s+$/g, '' );
			}
			if ( nextBtn ) {
				nextBtn.disabled = ! ok;
			}
		}

		inputs.forEach( function ( input ) {
			input.addEventListener( 'change', syncNextEnabled );
		} );
		if ( otherTa ) {
			otherTa.addEventListener( 'input', syncNextEnabled );
		}
		if ( nextBtn ) {
			nextBtn.addEventListener( 'click', function () {
				var choices = selectedChoices();
				if ( ! choices.length ) {
					return;
				}
				var other = otherTa ? ( otherTa.value || '' ).replace( /^\s+|\s+$/g, '' ) : '';
				if ( choices.indexOf( 'other' ) >= 0 && ! other ) {
					return;
				}
				var storedChoices = choices.filter( function ( id ) {
					return 'other' !== id;
				} );
				var labels = [];
				storedChoices.forEach( function ( id ) {
					( q.options || [] ).forEach( function ( opt ) {
						if ( opt && opt.id === id ) {
							labels.push( opt.label || opt.id );
						}
					} );
				} );
				if ( choices.indexOf( 'other' ) >= 0 && other ) {
					storedChoices.push( 'other' );
					labels.push( other );
				}
				clarifyState.answers[ q.id ] = {
					choices: storedChoices,
					choice: storedChoices[ 0 ] || '',
					labels: labels,
					other: other
				};
				clarifyState.index += 1;
				if ( clarifyState.index >= clarifyState.questions.length ) {
					clarifyState.complete = true;
					if ( lastPlan ) {
						lastPlan.clarify_answers = clarifyState.answers;
					}
					wrap.innerHTML = clarifyDoneHtml();
					wrap.classList.add( 'is-visible' );
					bindClarifyBuildNow( wrap );
					syncClarifyConfirmGate();
					syncWorkflowSteps();
					scheduleSaveSession();
					attachPlanSnapshotToLastAgentEntry();
					return;
				}
				renderClarifyStep();
				scheduleSaveSession();
				attachPlanSnapshotToLastAgentEntry();
			} );
		}
		if ( skipBtn ) {
			skipBtn.addEventListener( 'click', function () {
				clarifyState.answers[ q.id ] = { skipped: true };
				clarifyState.index += 1;
				if ( clarifyState.index >= clarifyState.questions.length ) {
					clarifyState.complete = true;
					if ( lastPlan ) {
						lastPlan.clarify_answers = clarifyState.answers;
					}
					wrap.innerHTML = clarifyDoneHtml();
					wrap.classList.add( 'is-visible' );
					bindClarifyBuildNow( wrap );
					syncClarifyConfirmGate();
					syncWorkflowSteps();
					scheduleSaveSession();
					attachPlanSnapshotToLastAgentEntry();
					return;
				}
				renderClarifyStep();
				scheduleSaveSession();
				attachPlanSnapshotToLastAgentEntry();
			} );
		}
	}

	function typoHintsHtml( hints ) {
		if ( ! hints || ! hints.length ) {
			return '';
		}
		var html = '<div class="wi-agent-typo-hints" role="note">';
		hints.forEach( function ( h ) {
			if ( ! h || ! h.suggested ) {
				return;
			}
			var label = h.applied
				? ( cfg.i18n.typoApplied || 'Corrected to: %s' ).replace( '%s', h.suggested )
				: ( cfg.i18n.typoDidYouMean || 'Did you mean: %s?' ).replace( '%s', h.suggested );
			html += '<button type="button" class="button button-secondary wi-agent-typo-chip" data-field="' + escAttr( h.field || 'topic' ) + '" data-value="' + escAttr( h.suggested ) + '">' + esc( label ) + '</button> ';
		} );
		html += '</div>';
		return html;
	}

	function bindTypoHintChips( root ) {
		if ( ! root ) {
			return;
		}
		root.querySelectorAll( '.wi-agent-typo-chip' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var field = btn.getAttribute( 'data-field' ) || 'topic';
				var value = btn.getAttribute( 'data-value' ) || '';
				if ( ! value || ! lastPlan || ! lastPlan.steps ) {
					return;
				}
				lastPlan.steps.forEach( function ( step ) {
					if ( step && step.tool === 'wi_create_webinar' && step.args ) {
						step.args[ field ] = value;
					}
				} );
				renderPlan( planEnvelope || { ok: true, data: lastPlan } );
			} );
		} );
	}

	function renderPlan( plan, opts ) {
		opts = opts || {};
		var wrap = $( 'wi-agent-plan' );
		var confirmBtn = $( 'wi-agent-confirm' );
		if ( ! wrap ) {
			return;
		}
		// Silent mode (#A1284): keep the plan in memory so the build can run, but show
		// neither the plan card nor the clarify questions. Used when the host already
		// confirmed the build in conversation.
		if ( opts.silent ) {
			lastPlan = ( plan && plan.ok && plan.data && plan.data.steps && plan.data.steps.length ) ? plan.data : null;
			if ( lastPlan ) { lastPlan.intent = lastIntent; }
			planEnvelope = plan;
			wrap.innerHTML = '';
			renderClarifyWizard( [] );
			syncWorkflowSteps();
			scheduleSaveSession();
			return;
		}
		if ( ! plan || ! plan.ok || ! plan.data || ! plan.data.steps || ! plan.data.steps.length ) {
			// A (#A1292): an answer/suggestion response has no steps but carries notes — show them.
			if ( plan && plan.ok && plan.data && plan.data.answer && plan.data.notes && plan.data.notes.length ) {
				var ansHtml = '<div class="wi-agent-answer" style="margin:4px 0;">';
				plan.data.notes.forEach( function ( n ) {
					ansHtml += '<p style="margin:4px 0;">' + esc( n ) + '</p>';
				} );
				ansHtml += '</div>';
				wrap.innerHTML = ansHtml;
				lastPlan = null;
				planEnvelope = plan;
				renderClarifyWizard( [] );
				syncWorkflowSteps();
				scheduleSaveSession();
				return;
			}
			// P2.10: a conversational (fluid-chat) turn legitimately has no plan steps — the reply lives
			// in the chat bubble. Don't leave a stale "No steps in this plan" card behind; clear silently.
			wrap.innerHTML = '';
			lastPlan = null;
			planEnvelope = null;
			renderClarifyWizard( [] );
			syncWorkflowSteps();
			scheduleSaveSession();
			return;
		}
		if ( opts.stale ) {
			lastPlan = null;
		} else {
			lastPlan = plan.data;
			lastPlan.intent = lastIntent;
		}
		planEnvelope = plan;
		var html = '<h2>' + esc( cfg.i18n.planTitle || 'Plan' ) + '</h2>' + kernelVersionLabel( plan.data.kernel_version );
		if ( opts.stale ) {
			html = '<div class="notice notice-warning inline" style="margin:0 0 12px;padding:8px 12px;"><p>' + esc( clarifyDoneMessage() ) + '</p></div>' + html;
		}
		if ( plan.data.typo_hints && plan.data.typo_hints.length ) {
			html += typoHintsHtml( plan.data.typo_hints );
		}
		if ( plan.data.logic_check && plan.data.logic_check.issues && plan.data.logic_check.issues.length ) {
			html += '<div class="wi-agent-logic-check" style="margin:8px 0;padding:10px 12px;border-left:3px solid #dba617;background:#fcf9e8;">';
			html += '<strong>' + esc( cfg.i18n.logicCheckTitle || 'Logic check' ) + '</strong><ul style="margin:6px 0 0;">';
			plan.data.logic_check.issues.forEach( function ( issue ) {
				html += '<li>' + esc( issue ) + '</li>';
			} );
			html += '</ul></div>';
		}
		if ( plan.data.gaps && plan.data.gaps.length ) {
			html += '<div class="wi-agent-gap-notice" style="margin:8px 0;padding:10px 12px;border-left:3px solid #d63638;background:#fcf0f1;">';
			html += '<strong>' + esc( cfg.i18n.gapNoticeTitle || 'Still missing from plan' ) + '</strong><ul style="margin:6px 0 0;">';
			plan.data.gaps.forEach( function ( gap ) {
				html += '<li>' + esc( gap.reason || gap.suggestion || '' ) + '</li>';
			} );
			html += '</ul></div>';
		}
		html += intentSlotsSummaryHtml( plan );
		if ( plan.data.understanding_card ) {
			// No big in-card "audience" box any more — move the sensed audience into the
			// right facts panel as a collapsed, correctable "instinct" entry.
			wiCaptureAudienceInstinct( plan.data.understanding_card );
			renderAudienceInstinct( wiFluidFacts );
		}
		if ( plan.data.tier_compare ) {
			html += tierCompareHtml( plan.data.tier_compare );
		} else if ( cfg.isPlus && plan.data.understanding_card ) {
			html += '<p class="wi-agent-tier-compare__footnote">' + esc( cfg.i18n.plusActiveNote || 'You are on Plus. Journey copy uses Opus.' ) + '</p>';
		}
		html += '<ol>';
		plan.data.steps.forEach( function ( step ) {
			html += '<li><strong>' + esc( step.label || step.tool ) + '</strong></li>';
		} );
		html += '</ol>';
		var uiNotes = planNotesForUi( plan.data.notes || [] );
		if ( uiNotes.length ) {
			html += '<ul class="wi-agent-notes" style="margin:8px 0 0;color:#50575e;">';
			uiNotes.forEach( function ( note ) {
				html += '<li>' + esc( note ) + '</li>';
			} );
			html += '</ul>';
		}
		if ( plan.data.needs_confirm ) {
			html += '<p><em>' + esc( plan.data.understanding_card ? ( cfg.i18n.confirmMsgUnderstanding || cfg.i18n.confirmMsg ) : cfg.i18n.confirmMsg ) + '</em></p>';
		}
		wrap.innerHTML = html;
		bindTierCompareUpgradeLinks( wrap );
		bindTypoHintChips( wrap );
		if ( opts.stale ) {
			renderClarifyWizard( [] );
		} else if ( ! opts.preserveClarify ) {
			renderClarifyWizard( plan.data.clarifying_questions || [] );
		}
		updateConfirmButtonVisual();
		syncWorkflowSteps();
		scheduleSaveSession();
		syncDockLayout();
		scrollAgentStreamToTurnStart();
		updateSessionDraftFromPlan( plan );
	}

	// #verifikation/B1: the step results live under data.results in the error envelopes too
	// (apply_plan returns them on ok:false nothing_changed / create_failed / nothing_applied).
	// Reading them WITHOUT gating on the top-level ok lets a nothing_changed apply (whose improve
	// step really did run and reported unchanged=true) still reach the honest no-op Action-Bar
	// instead of vanishing. A failed step keeps returning null (step.result.ok is false), so a
	// real failure still shows no success data.
	function findCreateResult( res ) {
		var steps = ( res && res.data && res.data.results ) ? res.data.results : [];
		for ( var i = 0; i < steps.length; i++ ) {
			var step = steps[ i ];
			if ( step && 'wi_create_webinar' === step.tool && step.result && step.result.ok && step.result.data ) {
				return step.result.data;
			}
		}
		return null;
	}

	function findImproveResult( res ) {
		var steps = ( res && res.data && res.data.results ) ? res.data.results : [];
		for ( var i = 0; i < steps.length; i++ ) {
			var step = steps[ i ];
			if ( step && 'wi_improve_webinar' === step.tool && step.result && step.result.ok && step.result.data ) {
				return step.result.data;
			}
		}
		return null;
	}

	function stepSummaryLines( res ) {
		// #A1341: the step lines are the support detail behind the honest "no webinar was created"
		// sentence, so they must survive a failed apply. A failed build now answers ok:false, which
		// under the old condition emptied exactly the list that explains the failure.
		var steps = ( res && res.data && res.data.results ) ? res.data.results : [];
		var lines = [];
		steps.forEach( function ( step ) {
			if ( ! step ) {
				return;
			}
			var ok = !! ( step.result && step.result.ok );
			lines.push( step.tool + ': ' + ( ok ? cfg.i18n.stepOk : cfg.i18n.stepFailed ) );
		} );
		return lines;
	}

	function audienceProfileHtml( data ) {
		if ( ! data || ! data.audience_profile_summary ) {
			return '';
		}
		var title = cfg.i18n.audienceProfileTitle || 'How we understand your audience';
		var html = '<div class="wi-agent-audience-profile" style="margin:8px 0;padding:10px;background:#fff;border-radius:6px;border:1px solid #dcdcde;">';
		html += '<strong style="display:block;margin-bottom:6px;">' + esc( title ) + '</strong>';
		html += '<pre style="margin:0;white-space:pre-wrap;font-family:inherit;font-size:13px;line-height:1.45;">' + esc( data.audience_profile_summary ) + '</pre>';
		html += '</div>';
		return html;
	}

	function understandingCardHtml( card ) {
		if ( ! card || ! card.sections || ! card.sections.length ) {
			return '';
		}
		var html = '<div class="wi-agent-understanding-card" style="margin:12px 0 16px;padding:14px;background:#f6f7f7;border-radius:8px;border:1px solid #c3c4c7;">';
		if ( card.intro ) {
			html += '<p style="margin:0 0 12px;font-size:14px;line-height:1.5;">' + esc( card.intro ) + '</p>';
		}
		card.sections.forEach( function ( section ) {
			if ( ! section || ! section.lines || ! section.lines.length ) {
				return;
			}
			html += '<div class="wi-agent-understanding-section" style="margin:0 0 12px;">';
			html += '<strong style="display:block;margin-bottom:4px;font-size:13px;">' + esc( section.heading || section.id || '' ) + '</strong>';
			html += '<ul style="margin:0;padding-left:18px;font-size:13px;line-height:1.45;">';
			section.lines.forEach( function ( line ) {
				html += '<li>' + esc( line ) + '</li>';
			} );
			html += '</ul></div>';
		} );
		html += '</div>';
		return html;
	}

	function tierCompareHtml( tc ) {
		if ( ! tc || tc.is_plus ) {
			return '';
		}
		var title = cfg.i18n.tierCompareTitle || 'Journey copy: Inclusive vs Plus (your prompt)';
		var subjLabel = cfg.i18n.tierCompareSubject || 'Confirmation subject';
		var remLabel = cfg.i18n.tierCompareReminder || 'Reminder excerpt';
		var inner = '<div class="wi-agent-tier-compare">';
		inner += '<div class="wi-agent-tier-compare__grid">';
		[ 'sonnet', 'opus' ].forEach( function ( key ) {
			var col = tc[ key ];
			if ( ! col ) {
			 return;
			}
			var mod = 'opus' === key ? ' wi-agent-tier-compare__col--plus' : '';
			inner += '<div class="wi-agent-tier-compare__col' + mod + '">';
			inner += '<p class="wi-agent-tier-compare__label">' + esc( col.label || key ) + '</p>';
			inner += '<p class="wi-agent-tier-compare__field"><strong>' + esc( subjLabel ) + '</strong><br>' + esc( col.confirmation_subject || '' ) + '</p>';
			inner += '<p class="wi-agent-tier-compare__field"><strong>' + esc( remLabel ) + '</strong><br>' + esc( col.reminder_excerpt || '' ) + '</p>';
			inner += '</div>';
		} );
		inner += '</div>';
		if ( tc.footnote ) {
			inner += '<p class="wi-agent-tier-compare__footnote">' + esc( tc.footnote ) + '</p>';
		}
		inner += '<p class="wi-agent-tier-compare__actions">';
		if ( tc.show_trial && tc.trial_url ) {
			inner += '<a class="button button-secondary wi-agent-tier-compare__upgrade" href="' + escAttr( tc.trial_url ) + '">' + esc( tc.trial_label || cfg.i18n.tierCompareTrial || 'Plus trial · Stronger journey copy' ) + '</a> ';
		}
		if ( tc.upgrade_url ) {
			inner += '<a class="button button-primary wi-agent-tier-compare__upgrade" href="' + escAttr( tc.upgrade_url ) + '">' + esc( tc.upgrade_label || cfg.i18n.tierCompareUpgrade || 'Upgrade to Plus' ) + '</a>';
		}
		inner += '</p></div>';
		return '<details class="wi-agent-plan-collapsible"><summary>' + esc( title ) + '</summary>' + inner + '</details>';
	}

	function expandAgentPlanCollapsibles() {
		document.querySelectorAll( '.wi-agent-plan-collapsible' ).forEach( function ( el ) {
			el.open = true;
		} );
	}

	function refreshAgentPlanAfterTierUnlock() {
		expandAgentPlanCollapsibles();
		if ( planEnvelope ) {
			renderPlan( planEnvelope );
		}
		scrollAgentStreamToTurnStart();
	}

	function bindTierCompareUpgradeLinks( root ) {
		if ( ! root ) {
			return;
		}
		var links = root.querySelectorAll( '.wi-agent-tier-compare__upgrade' );
		links.forEach( function ( link ) {
			link.setAttribute( 'target', '_blank' );
			link.setAttribute( 'rel', 'noopener noreferrer' );
			link.addEventListener( 'click', function () {
				try {
					sessionStorage.setItem( 'wiAgentAwaitingPlus', '1' );
				} catch ( e1 ) {
					/* ignore */
				}
				flushSaveSession();
				setStatus( cfg.i18n.checkoutNewTab || 'Checkout opens in a new tab, this wizard stays here.' );
				pollPlusAfterCheckout();
			} );
		} );
	}

	function markAgentReturnFromCheckout() {
		try {
			var params = new URLSearchParams( window.location.search );
			if ( '1' === params.get( 'wi_agent_return' ) ) {
				sessionStorage.setItem( 'wiAgentAwaitingPlus', '1' );
			}
		} catch ( e0 ) {
			/* ignore */
		}
	}

	function maybeWelcomePlusReturn() {
		var flag = null;
		try {
			flag = sessionStorage.getItem( 'wiAgentAwaitingPlus' );
		} catch ( e2 ) {
			return;
		}
		if ( ! flag ) {
			return;
		}
		try {
			sessionStorage.removeItem( 'wiAgentAwaitingPlus' );
		} catch ( e3 ) {
			/* ignore */
		}
		refreshAgentPlanAfterTierUnlock();
		var msg = cfg.i18n.plusUnlocked || 'Plus is active. Your draft is still here. Click Preview plan to continue with Opus depth.';
		if ( cfg.isPlusVip ) {
			msg = cfg.i18n.vipUnlocked || 'Plus VIP is active. Conversion polish is unlocked. Click Preview plan to continue.';
		}
		setStatus( msg );
		syncWorkflowSteps();
		var previewBtn = $( 'wi-agent-preview' );
		if ( previewBtn && ! previewBtn.disabled ) {
			try {
				previewBtn.focus();
			} catch ( e4 ) {
				/* ignore */
			}
		}
	}

	function pollPlusAfterCheckout() {
		if ( cfg.isPlus && cfg.isPlusVip ) {
			return;
		}
		var flag = null;
		try {
			flag = sessionStorage.getItem( 'wiAgentAwaitingPlus' );
		} catch ( e5 ) {
			return;
		}
		if ( ! flag ) {
			return;
		}
		var attempts = 0;
		var timer = setInterval( function () {
			attempts++;
			api( '/tools', 'GET' ).then( function ( res ) {
				if ( ! res || false === res.premium_code_active ) {
					return;
				}
				var changed = false;
				if ( res && res.is_plus && ! cfg.isPlus ) {
					cfg.isPlus = true;
					changed = true;
				}
				if ( res && res.is_plus_vip && ! cfg.isPlusVip ) {
					cfg.isPlusVip = true;
					changed = true;
				}
				if ( changed ) {
					clearInterval( timer );
					maybeWelcomePlusReturn();
				}
			} ).catch( function () { /* ignore */ } );
			if ( attempts >= 36 ) {
				clearInterval( timer );
			}
		}, 10000 );
	}

	function frameSummaryLines( frames ) {
		var lines = [];
		if ( ! frames ) {
			return lines;
		}
		if ( frames.reminder_frame_label ) {
			lines.push( frames.reminder_frame_label );
		}
		if ( frames.media_label ) {
			lines.push( frames.media_label );
		}
		if ( frames.page_path === 'page_builder' ) {
			lines.push( cfg.i18n.pagePathBuilder || 'Page builder registration path' );
		}
		return lines;
	}

	function renderResult( res ) {
		var wrap = $( 'wi-agent-result' );
		if ( ! wrap ) {
			return;
		}
		lastApplyResult = res;
		var html = '';
		var created = findCreateResult( res );
		var improved = findImproveResult( res );
		// #A1271 No success card any more. The agent already confirms the change in its own
		// sentence, and the resulting state lives in the facts panel on the right — a third
		// copy of the same information reads like a leftover artefact (Tobias 2026-07-26).
		// The action bar below still offers the concrete next steps.
		var WI_SHOW_SUCCESS_CARD = false;
		if ( WI_SHOW_SUCCESS_CARD && improved ) {
			var improvedView = viewUrlForCampaign( improved );
			html += '<div class="wi-agent-success-card" style="background:#f0f6fc;border:1px solid #c3d4e0;border-radius:8px;padding:14px;margin-bottom:10px;">';
			html += '<h2 style="margin:0 0 6px;">' + esc( cfg.i18n.improvedTitle || 'Webinar improved' ) + '</h2>';
			if ( improvedView ) {
				html += '<p style="margin:0 0 10px;"><strong><a href="' + escAttr( improvedView ) + '" target="_blank" rel="noopener noreferrer">#' + esc( improved.id ) + '</a></strong></p>';
			} else {
				html += '<p style="margin:0 0 10px;"><strong>#' + esc( improved.id ) + '</strong></p>';
			}
			var improvedFields = humanizeUpdatedFields( improved.improved, improved.improved_labels );
			if ( improvedFields.length ) {
				html += '<p style="margin:0 0 8px;">' + esc( cfg.i18n.changedLabel || 'Updated' ) + ': ' + esc( improvedFields.join( ', ' ) ) + '</p>';
			}
			html += '</div>';
		}
		if ( WI_SHOW_SUCCESS_CARD && created ) {
			html += '<div class="wi-agent-success-card" style="background:#f0f6fc;border:1px solid #c3d4e0;border-radius:8px;padding:14px;margin-bottom:10px;">';
			html += '<h2 style="margin:0 0 6px;">' + esc( cfg.i18n.createdTitle ) + '</h2>';
			html += '<p style="margin:0 0 10px;"><strong>' + esc( created.title || '' ) + '</strong> (#' + esc( created.id ) + ') &mdash; ' + esc( created.status || '' ) + '</p>';
			html += '</div>';
		}
		// P2.10: host-visible card stays friendly — a short confirmation only. Tool names, the raw JSON
		// expander, the reminder-plan tech line and any "something went wrong" / "no steps" leftovers are
		// diagnostics only: console, never the card.
		try { if ( window.console && console.log ) { console.log( '[WI Agent] apply result', res ); } } catch ( e ) {}
		wrap.innerHTML = html;
		renderActionBar( res );
		scheduleSaveSession();
		updateSessionDraftFromApply( res );
	}

	// #0i: prefer the server's own translation table (WI_Capability_Kernel::humanize_changed_fields()) —
	// it knows the real mail-slot timing semantics and every field this build can write. `labels`, when
	// given, is that pre-translated, already-deduped list ("improved_labels" / "configured_labels").
	// The regex table below is now only a defensive fallback for a result with no *_labels yet; per
	// Regel 2 it must never leak a raw DB key either, so anything it cannot classify is folded into a
	// "N more settings" count instead of being shown verbatim ("email_notiff_sbj_5" -> counted, not printed).
	function humanizeUpdatedFields( arr, labels ) {
		if ( Array.isArray( labels ) && labels.length ) {
			var seenLabel = {}, outLabel = [];
			labels.forEach( function ( label ) {
				var l = String( label || '' );
				if ( l && ! seenLabel[ l ] ) { seenLabel[ l ] = 1; outLabel.push( l ); }
			} );
			if ( outLabel.length ) { return outLabel; }
		}
		if ( ! Array.isArray( arr ) || ! arr.length ) { return []; }
		var seen = {}, out = [], unknown = 0;
		function push( label ) { if ( label && ! seen[ label ] ) { seen[ label ] = 1; out.push( label ); } }
		arr.forEach( function ( raw ) {
			var k = String( raw ), m;
			if ( ( m = k.match( /^email_notiff_(?:sbj_|body_)?(\d)/ ) ) || ( m = k.match( /^email_notiff_(\d)_/ ) ) ) {
				push( ( cfg.i18n.fieldMailLabel || 'Email %d' ).replace( '%d', m[1] ) ); return;
			}
			if ( /^email_signup/.test( k ) ) { push( cfg.i18n.fieldConfirmMail || 'Confirmation email' ); return; }
			if ( /headline|cd_headline/.test( k ) ) { push( cfg.i18n.fieldHeadline || 'Headline' ); return; }
			if ( /webinar_desc|sales_copy|lp_sales/.test( k ) ) { push( cfg.i18n.fieldDesc || 'Registration copy' ); return; }
			if ( /(^|_)title$|webinar_name|cd_title|webinar_title/.test( k ) ) { push( cfg.i18n.fieldTitle || 'Title' ); return; }
			if ( /thankyou|thank_you|ty_page/.test( k ) ) { push( cfg.i18n.fieldTyPage || 'Thank-you page' ); return; }
			if ( /registration_page|lp_page|landing|lp_url/.test( k ) ) { push( cfg.i18n.fieldRegPage || 'Registration page' ); return; }
			if ( /reminder|notif_offset|schedule_mode/.test( k ) ) { push( cfg.i18n.fieldReminders || 'Reminder emails' ); return; }
			if ( /video|hunderedms|youtube|100ms/.test( k ) ) { push( cfg.i18n.fieldVideo || 'Video' ); return; }
			if ( /commerce|cta|action_time|offer/.test( k ) ) { push( cfg.i18n.fieldCta || 'Offer / CTA' ); return; }
			if ( /start|date|time/.test( k ) ) { push( cfg.i18n.fieldSchedule || 'Start time' ); return; }
			unknown++;
		} );
		if ( unknown > 0 ) {
			out.push( 1 === unknown
				? ( cfg.i18n.fieldMoreOne || 'one more setting' )
				: ( cfg.i18n.fieldMore || '%d more settings' ).replace( '%d', unknown ) );
		}
		return out;
	}

	// P126/Regel 2: the bar has to answer "is it applied, and where do I see it?".
	// It can only do that honestly now that `improved` carries the REAL before/after
	// diff (wi-capability-kernel.php) instead of the intended fields — mapping an
	// intent list onto these buttons would point the host at pages that never moved.
	// Order matters: ty_* and reg_* both contain "video", so the specific surfaces are
	// matched before the generic room/video catch-all.
	function wiChangedSurfaces( keys ) {
		var out = { reg: false, ty: false, room: false, any: false };
		if ( ! Array.isArray( keys ) ) { return out; }
		keys.forEach( function ( raw ) {
			var k = String( raw ).toLowerCase();
			if ( /thankyou|thank_you|(^|_)ty_/.test( k ) ) { out.ty = true; out.any = true; return; }
			if ( /reg_video|registration_page|lp_|landing|headline|webinar_desc|sales_copy|appname|webinarurlname|title|webinar_name/.test( k ) ) { out.reg = true; out.any = true; return; }
			if ( /room|webinar_video|hunderedms|100ms|cta|commerce|action_time|offer|youtube|video/.test( k ) ) { out.room = true; out.any = true; return; }
			// Emails and reminders have no page button here — deliberately not mapped,
			// so nothing gets highlighted that the host cannot actually open.
		} );
		return out;
	}

	// P126/Punkt 7 (Tobias: "wenn wir sagen, mach was im Webinarraum, und es ist nicht bestätigt —
	// macht es ja noch keinen Sinn, den Webinarraum anzuklicken"). While a proposal is only
	// PROPOSED, the pages behind these buttons still show the previous state. Dim them so the bar
	// stops looking like it already leads somewhere. Deliberately NOT disabled — the host may still
	// want to look at the old page; he just should not mistake it for the result.
	function wiSyncActionbarPending() {
		var bar = $( 'wi-agent-actionbar' );
		if ( ! bar ) { return; }
		var pending = !! wiPendingBuild;
		bar.classList.toggle( 'is-proposal-pending', pending );
		var pages = bar.querySelectorAll( '.wi-agent-actionstep--page' );
		var hint  = cfg.i18n.actionbarPendingHint || 'Not applied yet. This page still shows the previous state';
		for ( var i = 0; i < pages.length; i++ ) {
			if ( pending ) {
				if ( ! pages[ i ].hasAttribute( 'data-wi-title-applied' ) ) {
					pages[ i ].setAttribute( 'data-wi-title-applied', pages[ i ].getAttribute( 'title' ) || '' );
				}
				pages[ i ].setAttribute( 'title', hint );
			} else if ( pages[ i ].hasAttribute( 'data-wi-title-applied' ) ) {
				var back = pages[ i ].getAttribute( 'data-wi-title-applied' );
				if ( back ) { pages[ i ].setAttribute( 'title', back ); } else { pages[ i ].removeAttribute( 'title' ); }
				pages[ i ].removeAttribute( 'data-wi-title-applied' );
			}
		}
	}

	// #A-live D/E: persistent action bar pinned ABOVE the input. Sequence = Registration -> Thank-you
	// -> Room (settings last), reviewed page by page; after the last page the "next pulse" turns active.
	// markVisited=false lets the bar OPEN on a later step (the page that changed) without
	// ticking the earlier ones — a checkmark must only ever mean "you looked at this".
	function wiActionbarAdvance( bar, idx, markVisited ) {
		var pages = bar.querySelectorAll( '.wi-agent-actionstep--page' );
		var pulse = bar.querySelector( '#wi-agent-actionbar-pulse' );
		var tick  = ( false !== markVisited );
		for ( var i = 0; i < pages.length; i++ ) {
			pages[ i ].classList.remove( 'button-primary' );
			if ( tick && i < idx ) { pages[ i ].classList.add( 'is-visited' ); }
		}
		if ( pulse ) { pulse.classList.remove( 'button-primary' ); }
		if ( idx < pages.length && pages[ idx ] ) {
			pages[ idx ].classList.add( 'button-primary' );
		} else if ( pulse ) {
			pulse.classList.add( 'button-primary' );
		}
	}

	// M4 (Tobias 2026-10-02, Handy-Screenshot): "Die großen CTA-Buttons sollen weg — sie sollen
	// sich einklappen lassen, und statt ihrer bleibt links ein schwebendes Icon." Der Zustand
	// liegt in localStorage, pro Chat bzw. Kampagne (fe<id>) — damit die Reihe nach einem
	// Neuladen so bleibt, wie der Host sie verlassen hat. Nichts wird still entfernt: die
	// Knöpfe bleiben voll funktionsfähig, sie sind nur ein- bzw. ausgeklappt.
	function wiActionbarCollapsedStorageKey() {
		return 'wi-agent-cta-row-collapsed_u' + ( cfg.userId || 0 ) + '_' + ( getActiveSessionId() || '' );
	}

	function wiActionbarReadCollapsed() {
		try {
			return '1' === localStorage.getItem( wiActionbarCollapsedStorageKey() );
		} catch ( e ) {
			return false;
		}
	}

	function wiActionbarWriteCollapsed( collapsed ) {
		try {
			if ( collapsed ) {
				localStorage.setItem( wiActionbarCollapsedStorageKey(), '1' );
			} else {
				localStorage.removeItem( wiActionbarCollapsedStorageKey() );
			}
		} catch ( e ) {
			/* quota / private mode */
		}
	}

	// Setzt nur die Anzeige + die ARIA-Zustände. `persist` schreibt zusätzlich nach localStorage —
	// beim Wiederherstellen nach einem Render absichtlich NICHT, sonst würde ein gemerkter
	// Zustand als frische Nutzer-Entscheidung neu geschrieben.
	function wiActionbarApplyCollapsed( bar, collapsed, persist ) {
		if ( ! bar ) { return; }
		collapsed = !! collapsed;
		bar.classList.toggle( 'is-cta-collapsed', collapsed );
		var grip = bar.querySelector( '.wi-agent-actionbar__grip' );
		var bubble = bar.querySelector( '.wi-agent-actionbar__bubble' );
		if ( grip ) { grip.setAttribute( 'aria-expanded', collapsed ? 'false' : 'true' ); }
		if ( bubble ) { bubble.setAttribute( 'aria-expanded', collapsed ? 'true' : 'false' ); }
		if ( persist ) { wiActionbarWriteCollapsed( collapsed ); }
	}

	// Vom Host ausgelöst (Tipp/Tastatur). Der Fokus darf nicht ins Nichts fallen: eingeklappt
	// wandert er auf das Icon, aufgeklappt zurück auf den Griff.
	function wiActionbarSetCollapsed( bar, collapsed ) {
		wiActionbarApplyCollapsed( bar, collapsed, true );
		if ( ! bar ) { return; }
		var target = bar.querySelector( collapsed ? '.wi-agent-actionbar__bubble' : '.wi-agent-actionbar__grip' );
		if ( target ) { target.focus(); }
	}

	// #0o "Mehr Impulse: Erledigtes raus, Fehlendes rein" — the server derives the REAL open work
	// for this campaign (wi-capability-kernel.php open_tasks_for_campaign()) and ships it as
	// built.open_tasks. Kept at module scope because wiOpenMorePulsesAsk() runs later, on the
	// pulse button click, when `built` is out of scope again.
	var wiLastOpenTasks = null;
	function renderActionBar( res ) {
		var bar = $( 'wi-agent-actionbar' );
		if ( ! bar ) { return; }
		var built = findCreateResult( res ) || findImproveResult( res );
		if ( ! built ) { bar.hidden = true; bar.innerHTML = ''; return; }
		wiLastOpenTasks = ( Array.isArray( built.open_tasks ) && built.open_tasks.length ) ? built.open_tasks : null;
		var pages = [];
		if ( built.lp_url ) { pages.push( { key: 'reg', url: built.lp_url, label: cfg.i18n.openReg || 'Registration page' } ); }
		if ( built.ty_url ) { pages.push( { key: 'ty', url: built.ty_url, label: cfg.i18n.openTy || 'Thank-you page' } ); }
		if ( built.room_url ) { pages.push( { key: 'room', url: built.room_url, label: cfg.i18n.openRoom || 'Open webinar room' } ); }
		if ( ! pages.length && ! built.next_pulse ) { bar.hidden = true; bar.innerHTML = ''; return; }
		// P126/Regel 2 — say what this bar is for RIGHT NOW, instead of always
		// "review page by page" even when nothing moved.
		var changed  = Array.isArray( built.improved ) ? wiChangedSurfaces( built.improved ) : null;
		var lead     = cfg.i18n.actionbarReview || 'Review your new webinar page by page:';
		if ( built.reused ) {
			// U: a reused create built nothing this time — "your NEW webinar" would be the same
			// second-webinar lie the chat bubble above no longer tells.
			lead = cfg.i18n.actionbarNothingChanged || 'Nothing changed: the pages are as they were:';
		} else if ( built.unchanged ) {
			lead = cfg.i18n.actionbarNothingChanged || 'Nothing changed: the pages are as they were:';
		} else if ( changed && changed.any ) {
			lead = cfg.i18n.actionbarChangedHere || 'Applied. This is where it changed:';
		}
		// M4: Griff (einklappen) + schwebendes Icon (aufklappen). Bewusst Inline-SVGs statt einer
		// neuen Icon-Bibliothek — currentColor, damit die WP-Blautöne aus dem CSS greifen.
		var wiActionbarChevronSvg = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 5.5 8 12l6.5 6.5"></path></svg>';
		var wiActionbarGlobeSvg = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="12" cy="12" r="9"></circle><path d="M3 12h18"></path><path d="M12 3c2.5 2.7 2.5 15.3 0 18"></path><path d="M12 3c-2.5 2.7-2.5 15.3 0 18"></path></svg>';
		var collapseLabel = cfg.i18n.actionbarCollapse || 'Buttons einklappen';
		var expandLabel   = cfg.i18n.actionbarExpand || 'Buttons einblenden';
		var html = '<div class="wi-agent-actionbar__panel">';
		html += '<p class="wi-agent-actionbar__lead">' + esc( lead ) + '</p>';
		html += '<div class="wi-agent-actionbar__strip">';
		html += '<button type="button" class="wi-agent-actionbar__grip" aria-expanded="true" aria-controls="wi-agent-actionbar-row" aria-label="' + escAttr( collapseLabel ) + '" title="' + escAttr( collapseLabel ) + '">' + wiActionbarChevronSvg + '</button>';
		html += '<div class="wi-agent-actionbar__row" id="wi-agent-actionbar-row">';
		pages.forEach( function ( s, i ) {
			var isChanged = !! ( changed && changed[ s.key ] );
			var cls = 'button wi-agent-actionstep wi-agent-actionstep--page' + ( isChanged ? ' is-changed' : '' );
			var ttl = isChanged ? ' title="' + escAttr( cfg.i18n.actionbarChangedHint || 'This page changed just now' ) + '"' : '';
			html += '<a class="' + cls + '" data-idx="' + i + '"' + ttl + ' href="' + escAttr( s.url ) + '" target="_blank" rel="noopener">' + esc( s.label ) + '</a>';
		} );
		if ( built.next_pulse ) {
			html += '<button type="button" class="button wi-agent-actionstep wi-agent-actionstep--pulse" id="wi-agent-actionbar-pulse" data-pulse="' + escAttr( built.next_pulse ) + '">' + esc( cfg.i18n.morePulses || 'More impulses' ) + '</button>';
		}
		if ( built.edit_url ) {
			html += '<a class="wi-agent-actionstep--settings" href="' + escAttr( built.edit_url ) + '" target="_blank" rel="noopener">' + esc( cfg.i18n.openSettings || 'Settings' ) + '</a>';
		}
		html += '</div>'; // .wi-agent-actionbar__row
		html += '</div>'; // .wi-agent-actionbar__strip
		html += '</div>'; // .wi-agent-actionbar__panel
		html += '<button type="button" class="wi-agent-actionbar__bubble" aria-expanded="false" aria-controls="wi-agent-actionbar-row" aria-label="' + escAttr( expandLabel ) + '" title="' + escAttr( expandLabel ) + '">' + wiActionbarGlobeSvg + '</button>';
		bar.innerHTML = html;
		bar.hidden = false;
		// Der gemerkte Zustand wird nach JEDEM Render wiederhergestellt (auch wenn danach ein
		// neues Build-Ergebnis dieselbe Leiste neu füllt) — aber ohne erneut zu speichern.
		wiActionbarApplyCollapsed( bar, wiActionbarReadCollapsed(), false );
		var gripBtn = bar.querySelector( '.wi-agent-actionbar__grip' );
		if ( gripBtn ) {
			gripBtn.addEventListener( 'click', function () { wiActionbarSetCollapsed( bar, true ); } );
		}
		var bubbleBtn = bar.querySelector( '.wi-agent-actionbar__bubble' );
		if ( bubbleBtn ) {
			bubbleBtn.addEventListener( 'click', function () { wiActionbarSetCollapsed( bar, false ); } );
		}
		// Start the walkthrough on the page that actually moved, not blindly on page 1 —
		// that is the page the host wants to check after an apply.
		var startIdx = 0;
		if ( changed && changed.any ) {
			for ( var pi = 0; pi < pages.length; pi++ ) {
				if ( changed[ pages[ pi ].key ] ) { startIdx = pi; break; }
			}
		}
		wiActionbarAdvance( bar, startIdx, false );
		wiSyncActionbarPending();
		var pageBtns = bar.querySelectorAll( '.wi-agent-actionstep--page' );
		Array.prototype.forEach.call( pageBtns, function ( btn ) {
			btn.addEventListener( 'click', function () {
				var i = parseInt( btn.getAttribute( 'data-idx' ), 10 ) || 0;
				wiActionbarAdvance( bar, i + 1 );
			} );
		} );
		var pulseBtn = $( 'wi-agent-actionbar-pulse' );
		if ( pulseBtn ) {
			// F4 (2026-07-27 test): this used to drop a ready-made prompt into the box and start it
			// right away — Tobias: "that startled me". "More impulses" now only opens a checklist;
			// nothing is sent until Continue is clicked, and any number of topics can be picked so
			// nothing gets lost ("a task card I work through step by step").
			pulseBtn.addEventListener( 'click', function () {
				wiOpenMorePulsesAsk( bar, pulseBtn );
			} );
		}
	}
	// F4/P123 — "More impulses" checklist. Same grouped-ask mechanic as the chat's res.ask (Aufgabe 1):
	// one checkbox group, gated Continue, single bundled message, nothing sent while the host is picking.
	function wiOpenMorePulsesAsk( bar, pulseBtn ) {
		if ( ! bar ) { return; }
		var old = bar.querySelector( '.wi-agent-ask' );
		if ( old ) { old.remove(); }
		// #0o: prefer the server's real open-task list (already labelled per campaign state) over
		// the old fixed five-item list, which kept offering steps the host had already done. Falls
		// back to the fixed list only when an older/resumed session has no open_tasks yet.
		var options = null;
		var groupLabel = cfg.i18n.morePulsesPrompt || 'What should the agent tackle next? Pick as many as you like.';
		if ( wiLastOpenTasks && wiLastOpenTasks.length ) {
			options = [];
			var hasOpenWork = false;
			wiLastOpenTasks.forEach( function ( t ) {
				if ( ! t || ! t.id || ! t.label ) { return; }
				options.push( { id: String( t.id ), label: t.label } );
				if ( 'deeper' !== t.id && 'reg' !== t.id ) { hasOpenWork = true; }
			} );
			if ( ! hasOpenWork ) {
				groupLabel = cfg.i18n.morePulsesPromptAllDone || 'Everything essential is in place. Pick a polish step:';
			}
			if ( ! options.length ) { options = null; }
		}
		if ( ! options ) {
			options = [
				{ id: 'ctas', label: cfg.i18n.pulseCtas || 'CTAs & offer' },
				{ id: 'mails', label: cfg.i18n.pulseMails || 'Adjust emails' },
				{ id: 'reg', label: cfg.i18n.pulseReg || 'Sharpen the registration page' },
				{ id: 'video', label: cfg.i18n.pulseVideo || 'Video / room' },
				{ id: 'deeper', label: cfg.i18n.pulseDeeper || 'Go deeper: more questions about my topic' }
			];
		}
		var ask = {
			groups: [ {
				id: 'more_pulses',
				label: groupLabel,
				type: 'checkbox',
				options: options
			} ],
			submit: cfg.i18n.askContinue || 'Continue'
		};
		var el = wiCreateAskElement( ask, function ( message ) {
			el.remove();
			// #busy (Prüfer): re-arm the pulse button through the busy state instead of raw re-enable —
			// if a build started while the checklist was open, the button must stay disabled.
			wiSyncBusyState();
			doChatTurn( message );
		} );
		if ( ! el ) { return; }
		if ( pulseBtn ) { pulseBtn.disabled = true; }
		bar.appendChild( el );
		if ( typeof scrollAgentStreamToElement === 'function' ) { scrollAgentStreamToElement( el, 'nearest' ); }
	}


	// #A1213/#A1221 Chat: user = bubble only; agent = freestyle wide text (Perplexity-like).
	function syncEmptyState() {
		var empty = $( 'wi-agent-empty' );
		var thread = $( 'wi-agent-thread' );
		if ( ! empty ) {
			syncDockLayout();
			return;
		}
		var hasMsgs = thread && thread.children && thread.children.length > 0;
		if ( hasMsgs ) {
			empty.classList.add( 'is-hidden' );
		} else {
			empty.classList.remove( 'is-hidden' );
			wiSyncResumedEmptyState( empty );
		}
		wiSyncEmptyDecided( empty );
		wiSyncEmptyChoice();
		syncDockLayout();
	}

	/**
	 * B2/B3 (Tobias 2026-10-05): Der obere Pitch ("Was sollen wir gestalten?" + Buttons) gehört
	 * nur auf den ersten Screen. Sobald der Host entschieden hat, blenden wir ihn aus — das Neue
	 * steht dann oben. Zwei Signale für "entschieden": (a) ein Zug ist gelaufen (Thread hat
	 * Nachrichten), (b) der Ziel-Knopf ist gesperrt/gesetzt (Knopf gedrückt oder Deep-Link).
	 * Kein Fremdzustand: wir lesen nur, was die Seite schon führt.
	 */
	function wiSyncEmptyDecided( empty ) {
		if ( ! empty ) { return; }
		var thread = $( 'wi-agent-thread' );
		var hasMsgs = ! ! ( thread && thread.children && thread.children.length > 0 );
		var sel = $( 'wi-agent-target' );
		var targetChosen = ! ! ( sel && sel.value );
		var decided = hasMsgs || targetChosen || ( !! wiTargetLocked && ! wiTargetLockedNoChoice );
		empty.classList.toggle( 'wi-agent-empty--decided', decided );
	}

	/**
	 * Restart-with-facts is NOT a cold start (#A1279). Tobias restarted a tangled chat,
	 * kept his facts, and got the whole first-contact pitch again — "I take care of / stays
	 * with you", three ways to start, three playbook teasers. All of that answers questions
	 * he has already answered. This renders a calm resumed surface instead: one line, and
	 * chips for what is actually still missing.
	 */
	function wiSyncResumedEmptyState( empty ) {
		var facts = wiFluidFacts || {};
		var meaningful = [ 'topic', 'title', 'audience', 'type', 'goal', 'existing_webinar_id' ];
		var hasFacts = meaningful.some( function ( k ) {
			return facts[ k ] !== undefined && facts[ k ] !== null && '' !== String( facts[ k ] );
		} );
		empty.classList.toggle( 'wi-agent-empty--resumed', hasFacts );

		var host = $( 'wi-agent-empty-resumed' );
		if ( ! hasFacts ) {
			if ( host ) { host.remove(); }
			return;
		}
		if ( ! host ) {
			host = document.createElement( 'div' );
			host.id = 'wi-agent-empty-resumed';
			host.className = 'wi-agent-empty-resumed';
			empty.appendChild( host );
		}

		// What is still open, in the order the conversation needs it.
		var wanted = [
			{ key: 'topic',             label: cfg.i18n.resumedNeedTopic    || 'Thema schärfen',        ask: cfg.i18n.resumedAskTopic    || 'Worum geht es im Webinar, und wem hilfst du damit?' },
			{ key: 'audience',          label: cfg.i18n.resumedNeedAudience || 'Zielgruppe',            ask: cfg.i18n.resumedAskAudience || 'Für wen ist das Webinar?' },
			{ key: 'type',              label: cfg.i18n.resumedNeedType     || 'Live oder Evergreen',   ask: cfg.i18n.resumedAskType     || 'Soll es live laufen oder als Evergreen?' },
			{ key: 'start_offset_days', label: cfg.i18n.resumedNeedDate     || 'Datum',                 ask: cfg.i18n.resumedAskDate     || 'Wann soll es stattfinden?' },
			{ key: 'video',             label: cfg.i18n.resumedNeedVideo    || 'Video / Raum',          ask: cfg.i18n.resumedAskVideo    || 'Wie überträgst du. 100ms Studio oder eigenes Video?' }
		];
		var missing = wanted.filter( function ( w ) {
			var v = facts[ w.key ];
			return v === undefined || v === null || '' === String( v );
		} ).slice( 0, 3 );

		var html = '<p class="wi-agent-empty-resumed__lead">'
			+ esc( cfg.i18n.resumedLead || 'Alles, was du mir schon gesagt hast, steht rechts. Sag einfach, wie es weitergeht.' )
			+ '</p>';
		if ( missing.length ) {
			html += '<p class="wi-agent-empty-resumed__hint">' + esc( cfg.i18n.resumedOpen || 'Offen ist noch:' ) + '</p>';
			html += '<div class="wi-agent-empty-openers">';
			missing.forEach( function ( m ) {
				html += '<button type="button" class="button wi-agent-resumed-chip" data-ask="' + escAttr( m.ask ) + '">' + esc( m.label ) + '</button>';
			} );
			html += '</div>';
		} else {
			html += '<div class="wi-agent-empty-openers">'
				+ '<button type="button" class="button button-primary wi-agent-resumed-chip" data-ask="' + escAttr( cfg.i18n.resumedBuildAsk || 'Bau es jetzt.' ) + '">'
				+ esc( cfg.i18n.resumedBuild || 'Alles da, bau es' ) + '</button></div>';
		}
		host.innerHTML = html;
		host.querySelectorAll( '.wi-agent-resumed-chip' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				var ta = $( 'wi-agent-intent' );
				if ( ta ) {
					ta.value = b.getAttribute( 'data-ask' ) || '';
					autoGrowIntent( ta );
					wiSyncSendBtn();
					ta.focus();
				}
			} );
		} );
	}

	/**
	 * #A1305 Dominant entry choice — "Create new" vs. "Improve existing" is the first
	 * decision a host must make once webinars already exist (Tobias: "das muss er als
	 * Erstes aussuchen"). Shown only on a true cold start (no thread, no facts, no target
	 * already chosen) and only when there is something to improve at all. Once decided the
	 * block disappears for the rest of this chat — the target pill lock already enforces
	 * "one decision per chat" everywhere else.
	 */
	function wiShouldShowEmptyChoice() {
		if ( wiTargetLocked ) { return false; }
		if ( ! webinarsReady ) { return false; }
		var sel = $( 'wi-agent-target' );
		if ( ! sel || sel.value ) { return false; }
		var hasWebinars = !! ( sel.options && sel.options.length > 1 );
		if ( ! hasWebinars ) { return false; }
		var thread = $( 'wi-agent-thread' );
		if ( thread && thread.children && thread.children.length > 0 ) { return false; }
		var facts = wiFluidFacts || {};
		var meaningful = [ 'topic', 'title', 'audience', 'type', 'goal', 'existing_webinar_id' ];
		var hasFacts = meaningful.some( function ( k ) {
			return facts[ k ] !== undefined && facts[ k ] !== null && '' !== String( facts[ k ] );
		} );
		return ! hasFacts;
	}
	function wiSyncEmptyChoice() {
		var empty = $( 'wi-agent-empty' );
		var block = $( 'wi-agent-choice' );
		if ( ! empty || ! block ) { return; }
		if ( ! webinarsReady ) { return; } // don't flash the block before we know if webinars exist.
		var sel = $( 'wi-agent-target' );
		var hasWebinars = !! ( sel && sel.options && sel.options.length > 1 );
		if ( hasWebinars && sel && sel.value && ! wiTargetLocked ) {
			// A target already stands (deep link / restored session) — the decision is made.
			wiLockTargetPill();
		}
		var show = wiShouldShowEmptyChoice();
		block.hidden = ! show;
		var wasAwaiting = empty.classList.contains( 'wi-agent-empty--awaiting-choice' );
		empty.classList.toggle( 'wi-agent-empty--awaiting-choice', show );
		// E2: der Leit-Satz nennt "Tippe unten auf ein Beispiel" nur, wenn die Beispiele auch
		// stehen. Im Auswahl-Zustand sind sie aus, also muss der Satz neu geschrieben werden —
		// und zwar hier, weil erst dieser Aufruf den Zustand setzt (vorher stand er noch nicht).
		if ( wasAwaiting !== show ) { syncEmptyLead(); }
		// B2/B3 (Tobias 2026-10-05): Der obere Pitch fällt weg, sobald entschieden wurde — auch
		// wenn nur der Ziel-Knopf gesetzt wurde (Knopf "Neues Webinar"). Deshalb hier mitziehen.
		wiSyncEmptyDecided( empty );
		if ( ! hasWebinars ) {
			// Nothing to improve yet — no choice to make, go straight to "create new".
			wiTargetLockedNoChoice = true;
			wiLockTargetPill();
			wiSyncEmptyDecided( empty );
		}
	}
	function wiInitEmptyChoice() {
		var block = $( 'wi-agent-choice' );
		if ( ! block || block.__wiBound ) { return; }
		block.__wiBound = true;
		var newBtn = $( 'wi-agent-choice-new' );
		var existingBtn = $( 'wi-agent-choice-existing' );
		if ( newBtn ) {
			newBtn.addEventListener( 'click', function () {
				setAgentTargetValue( '' );
				syncSessionDraftFromTarget();
				syncIntentPlaceholder();
				syncTargetPillLabel();
				scheduleSaveSession();
				wiLockTargetPill();
				wiSyncEmptyChoice();
				var ta = $( 'wi-agent-intent' );
				if ( ta ) { ta.focus(); }
			} );
		}
		if ( existingBtn ) {
			existingBtn.addEventListener( 'click', function ( ev ) {
				// Punkt F: without this the popover opened and closed again in the SAME click —
				// the event bubbled on to the document listener above, whose only job is
				// closeAgentPopover(). "Ein bestehendes verbessern" therefore did nothing at all,
				// which is the first thing every existing customer clicks. Every other opener in
				// this file already stops the click here (the target pill itself does it at the
				// map handler above); this one button was the exception.
				ev.stopPropagation();
				toggleAgentPopover( 'wi-agent-popover-target', $( 'wi-agent-target-pill' ) );
			} );
		}
	}

	var agentViewportResizeTimer = null;

	function scrollAgentStreamByDelta( delta ) {
		var stream = document.querySelector( '.wi-agent-stream' );
		if ( ! stream || ! delta ) {
			return;
		}
		stream.scrollTop = Math.max( 0, stream.scrollTop + delta );
	}

	function scrollAgentStreamToElement( el, align ) {
		var stream = document.querySelector( '.wi-agent-stream' );
		if ( ! stream || ! el ) {
			return;
		}
		var padding = 12;
		var streamRect = stream.getBoundingClientRect();
		var elRect = el.getBoundingClientRect();
		if ( 'start' === align ) {
			scrollAgentStreamByDelta( elRect.top - streamRect.top - padding );
			return;
		}
		if ( 'end' === align ) {
			scrollAgentStreamByDelta( elRect.bottom - streamRect.bottom + padding );
			return;
		}
		if ( elRect.top < streamRect.top + padding ) {
			scrollAgentStreamByDelta( elRect.top - streamRect.top - padding );
		} else if ( elRect.bottom > streamRect.bottom - padding ) {
			scrollAgentStreamByDelta( elRect.bottom - streamRect.bottom + padding );
		}
	}

	function findAgentTurnStartElement() {
		var thread = $( 'wi-agent-thread' );
		if ( thread ) {
			var userMsgs = thread.querySelectorAll( '.wi-agent-msg--user' );
			if ( userMsgs.length ) {
				return userMsgs[ userMsgs.length - 1 ];
			}
		}
		var plan = $( 'wi-agent-plan' );
		if ( plan && ( plan.textContent || '' ).replace( /^\s+|\s+$/g, '' ) ) {
			return plan.querySelector( 'h2' ) || plan;
		}
		return null;
	}

	function scrollAgentStreamToTurnStart() {
		var anchor = findAgentTurnStartElement();
		if ( anchor ) {
			scrollAgentStreamToElement( anchor, 'start' );
		}
	}

	function scrollAgentStreamToEnd() {
		var stream = document.querySelector( '.wi-agent-stream' );
		if ( stream ) {
			stream.scrollTop = stream.scrollHeight;
		}
	}

	function syncAgentViewportLayout() {
		var wrap = document.querySelector( '.wi-agent-wrap' );
		if ( ! wrap ) {
			return;
		}
		var top = wrap.getBoundingClientRect().top;
		var h = Math.max( 320, Math.floor( window.innerHeight - top - 8 ) );
		wrap.style.height = h + 'px';
		wrap.style.maxHeight = h + 'px';
	}

	function scheduleAgentViewportLayout() {
		syncAgentViewportLayout();
		if ( agentViewportResizeTimer ) {
			window.clearTimeout( agentViewportResizeTimer );
		}
		agentViewportResizeTimer = window.setTimeout( syncAgentViewportLayout, 120 );
	}

	function bindAgentViewportObservers() {
		window.addEventListener( 'resize', scheduleAgentViewportLayout );
		if ( window.visualViewport ) {
			window.visualViewport.addEventListener( 'resize', scheduleAgentViewportLayout );
			window.visualViewport.addEventListener( 'scroll', scheduleAgentViewportLayout );
		}
		var wpbody = document.getElementById( 'wpbody-content' );
		if ( wpbody && typeof ResizeObserver !== 'undefined' ) {
			var ro = new ResizeObserver( function () {
				scheduleAgentViewportLayout();
			} );
			ro.observe( wpbody );
		}
	}

	function initAgentViewportLayout() {
		scheduleAgentViewportLayout();
		if ( typeof window.requestAnimationFrame === 'function' ) {
			window.requestAnimationFrame( syncAgentViewportLayout );
		}
		window.setTimeout( syncAgentViewportLayout, 120 );
		bindAgentViewportObservers();
	}

	/**
	 * The WebinarIgnition flame as the "I'm working on it" indicator (#A1276).
	 * This is the REAL logo artwork (images/logo-avatar.png), not a redrawn copy —
	 * Tobias asked for the actual icon. The flicker is CSS on top of the image, so
	 * there are no sprite frames to load and no JS timer while the model thinks.
	 */
	function wiFlameMarkup() {
		var src = cfg.flameUrl || '';
		if ( ! src ) {
			return '';
		}
		return '<span class="wi-agent-flame-wrap"><img class="wi-agent-flame" src="' + escAttr( src ) + '" alt="" aria-hidden="true" /></span>';
	}

	// C4 (2026-07-27 test): the flame was only wired to the short chat turn. The build phase
	// ("Webinar wird erstellt…" / "E-Mails und Anmeldeseiten werden erstellt…") runs 1–2 minutes —
	// by far the longest wait in the whole flow — and is exactly where it was missing. Both
	// wiRunBuildHandoff() and doApply() now drive the same row via an optional label + updates.
	function wiShowThinking( label ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) {
			return;
		}
		var row = $( 'wi-agent-thinking' );
		if ( ! row ) {
			row = document.createElement( 'div' );
			row.className = 'wi-agent-thinking';
			row.id = 'wi-agent-thinking';
			row.setAttribute( 'role', 'status' );
			row.setAttribute( 'aria-live', 'polite' );
			row.innerHTML = wiFlameMarkup() + '<span class="wi-agent-thinking__label"></span>';
			thread.appendChild( row );
		}
		var labelEl = row.querySelector( '.wi-agent-thinking__label' );
		if ( labelEl ) {
			labelEl.textContent = label || cfg.i18n.thinking || 'Arbeitet…';
		}
		// §1 Punkt 5 (Tobias 2026-11-23): EINE Statuszeile. Die Notizzeile unter dem Thread
		// (#wi-agent-status) trug in jedem Bau-Schritt denselben Satz ein zweites Mal. Sie wird
		// hier geleert und bleibt fuer echte Hinweise (Upload, Fehler) frei.
		setStatus( '' );
		// C5: keep the status line in view while it changes, not just on first insert.
		scrollAgentStreamToElement( row, 'nearest' );
	}

	function wiHideThinking() {
		var row = $( 'wi-agent-thinking' );
		if ( row && row.parentNode ) {
			row.parentNode.removeChild( row );
		}
	}

	// #busy: disables every chat-triggering button in the thread (options, tasks, ask/clarify,
	// retry) while a turn/build/apply is in flight. Only buttons WE disabled for busy
	// (data-wi-busy-disabled) are re-enabled again — buttons already disabled for another reason
	// (done tasks, gated ask groups) keep their state. The task list lives outside the thread
	// (#wi-agent-tasks), so both containers are swept.
	function wiSetThreadButtonsDisabled( busy ) {
		var hosts = [];
		var thread = $( 'wi-agent-thread' );
		var tasks = $( 'wi-agent-tasks' );
		if ( thread ) { hosts.push( thread ); }
		if ( tasks ) { hosts.push( tasks ); }
		for ( var h = 0; h < hosts.length; h++ ) {
			var btns = hosts[ h ].querySelectorAll( 'button' );
			for ( var i = 0; i < btns.length; i++ ) {
				var b = btns[ i ];
				if ( busy ) {
					if ( ! b.disabled && ! b.hasAttribute( 'data-wi-busy-disabled' ) ) {
						b.setAttribute( 'data-wi-busy-disabled', '1' );
						b.disabled = true;
					}
				} else if ( b.hasAttribute( 'data-wi-busy-disabled' ) ) {
					b.removeAttribute( 'data-wi-busy-disabled' );
					b.disabled = false;
				}
			}
		}
	}
	// #busy: applies the busy state to every chat trigger. Called at every flag transition
	// (wiSetBuilding, doChatTurn, the apply flow) so the host can never click a button that
	// would start a second generation while one is already running.
	function wiSyncBusyState() {
		var busy = wiAgentBusy();
		wiSetThreadButtonsDisabled( busy );
		var sendBtn = $( 'wi-agent-send' );
		if ( sendBtn ) {
			if ( busy ) { sendBtn.disabled = true; } else { wiSyncSendBtn(); }
		}
		var confirmBtn = $( 'wi-agent-confirm' );
		if ( confirmBtn ) {
			if ( busy ) { confirmBtn.disabled = true; } else { updateConfirmButtonVisual(); }
		}
		var pulseBtn = $( 'wi-agent-actionbar-pulse' );
		if ( pulseBtn ) { pulseBtn.disabled = busy; }
	}

	// #A1237: the create step used to fail with a hard cURL 28 after exactly 120s when
	// webinar_content/landing_page thought on 'high' a moment too long. The server timeouts
	// were raised to 300s; here we show the host a countdown of ~2 minutes against that wall,
	// so the "Creating webinar content with AI…" wait reads as a bounded process, not a hang.
	// Refreshes the visible thinking row label every second with the seconds remaining.
	var wiBuildCountdownTimer = null;
	var WI_BUILD_COUNTDOWN_MS = 120000; // ~2 min, matches the "1–2 min" status text
	function wiStartBuildCountdown( baseLabel ) {
		wiStopBuildCountdown();
		var deadline = Date.now() + WI_BUILD_COUNTDOWN_MS;
		var update = function () {
			var row = $( 'wi-agent-thinking' );
			var labelEl = row ? row.querySelector( '.wi-agent-thinking__label' ) : null;
			// #A1237: only refresh while the "Creating webinar content…" label is still the one on
			// screen. A later stage (e.g. "Writing emails…") overwrites it; leaving its own text intact.
			var cur = labelEl ? ( labelEl.textContent || '' ) : '';
			if ( cur.indexOf( baseLabel ) !== 0 ) { wiStopBuildCountdown(); return; }
			var left = Math.max( 0, Math.round( ( deadline - Date.now() ) / 1000 ) );
			if ( left <= 0 ) {
				// #task2 (2026-08-28): the ~2 min estimate ran out but the build is still going
				// (measured: a build takes 3–10 min). Never a negative number or a false "almost
				// done" — swap the count for one calm, honest sentence and stop ticking.
				if ( labelEl ) {
					labelEl.textContent = baseLabel + ' — ' + ( cfg.i18n.buildCountdownStalled || 'this is taking longer than usual — I am still on it' );
				}
				wiStopBuildCountdown();
				return;
			}
			var ls = Math.floor( left / 60 );
			var ss = left % 60;
			var label = baseLabel + ' (' + ( cfg.i18n.countdownLeft || 'ca.' ) + ' ' + ls + ':' + ( ss < 10 ? '0' : '' ) + ss + ')';
			if ( labelEl ) { labelEl.textContent = label; }
		};
		wiBuildCountdownTimer = setInterval( update, 1000 );
		update();
	}
	function wiStopBuildCountdown() {
		if ( wiBuildCountdownTimer ) { clearInterval( wiBuildCountdownTimer ); wiBuildCountdownTimer = null; }
	}

	// #ruhe (Tobias 2026-11-08): Werkzeugdaten gehoeren dem Modell, nicht der Sprechblase.
	// Der Server schickt den gelesenen Rohdump doppelt: einmal in `say` (damit der naechste Zug
	// des Modells die Felder kennt) und einmal als `details`. Hier wird genau dieser Text aus der
	// sichtbaren Blase geschnitten und hinter einem aufklappbaren "Details" abgelegt. Kein
	// zweiter Datenweg, keine Umschreibung: es ist derselbe String.
	function wiStripReplyDetails( text, res ) {
		var raw = String( text == null ? '' : text );
		var details = ( res && typeof res.details === 'string' ) ? res.details : '';
		if ( '' === details ) { return raw; }
		if ( raw.indexOf( details ) === -1 ) { return raw; }
		return raw.replace( details, '' ).replace( /\s+$/, '' );
	}
	function wiAppendReplyDetails( entry, res ) {
		if ( ! entry ) { return; }
		var details = ( res && typeof res.details === 'string' ) ? res.details : '';
		if ( '' === details ) { return; }
		if ( entry.querySelector( '.wi-agent-details' ) ) { return; }
		var label = ( res && typeof res.details_label === 'string' && res.details_label !== '' ) ? res.details_label : ( ( cfg && cfg.i18n && cfg.i18n.replyDetails ) ? cfg.i18n.replyDetails : 'Details' );
		var wrap = document.createElement( 'details' );
		wrap.className = 'wi-agent-details';
		var sum = document.createElement( 'summary' );
		// Zeilenzahl macht die Groesse ehrlich, ohne den Inhalt zu zeigen.
		var lines = details.split( '\n' ).filter( function ( l ) { return l.replace( /\s/g, '' ) !== ''; } ).length;
		sum.textContent = label + ( lines > 0 ? ' (' + lines + ')' : '' );
		var pre = document.createElement( 'pre' );
		pre.className = 'wi-agent-details__body';
		pre.textContent = details;
		wrap.appendChild( sum );
		wrap.appendChild( pre );
		entry.appendChild( wrap );
	}

	function appendChatMessage( role, text, draftText ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread || ! text ) {
			return;
		}
		var savedDraft = ( draftText != null && draftText !== '' ) ? draftText : text;
		var entry = buildChatMessageNode( role, text, savedDraft, threadLog.length );
		thread.appendChild( entry );
		syncEmptyState();
		if ( 'user' === role ) {
			scrollAgentStreamToTurnStart();
		} else {
			scrollAgentStreamToElement( entry, 'start' );
			wiMaybeShowQuoteHint();
		}
		logThreadEntry( { kind: 'chat', role: role, text: text, draftText: savedDraft } );
		// The moment a conversation exists, the target is decided (#A1274). Locking only
		// after a fresh turn left a hole: a session restored from the history had content
		// but an open picker, so mid-conversation you could still switch to "improve #216".
		wiLockTargetPill();
	}

	// #Links (Nachtrag 2026-11-21, Gegenpruefung): die deterministische Link-Zeile des Servers
	// (res.links) und der Studio-Knopf (res.studio) gehoeren unter die Antwort. Beides sind
	// Server-Daten, nie HTML aus dem Modell. Steht eine Adresse schon im Antworttext, wird sie
	// nicht ein zweites Mal gezeichnet.
	function wiAppendResultLinks( entry, res ) {
		if ( ! entry || ! res ) {
			return;
		}
		var row = null;
		var ensureRow = function () {
			if ( ! row ) {
				row = document.createElement( 'div' );
				row.className = 'wi-agent-links';
				entry.appendChild( row );
			}
			return row;
		};
		var hrefOf = function ( href ) {
			var probe = document.createElement( 'a' );
			probe.href = String( href );
			return probe.href;
		};
		var seen = {};
		var existing = entry.querySelectorAll( 'a[href]' );
		for ( var i = 0; i < existing.length; i++ ) {
			seen[ existing[ i ].href ] = true;
		}
		var add = function ( href, label, cls ) {
			var key = hrefOf( href );
			if ( ! key || seen[ key ] ) {
				return;
			}
			seen[ key ] = true;
			ensureRow().appendChild( wiAgentLink( href, label, cls ) );
		};
		if ( Object.prototype.toString.call( res.links ) === '[object Array]' ) {
			for ( var j = 0; j < res.links.length; j++ ) {
				var item = res.links[ j ];
				if ( ! item || ! item.url || ! item.label ) {
					continue;
				}
				add( item.url, item.label, 'wi-agent-link-button' );
			}
		}
		if ( res.studio && res.studio.url ) {
			add( res.studio.url, res.studio.label || 'Studio', 'wi-agent-link-button wi-agent-link-button--primary' );
		}
	}

	// Sperre (Tobias 2026-11-09): solange ein Hinweis steht, der `blocking` meldet, kann der
	// Host nicht tippen und nicht senden, jede Anfrage endet sonst wieder an derselben Wand,
	// und er tippt ins Leere. Die Entscheidung kommt vom Server (notice.blocking), das JS raet
	// nichts; ohne blocking wird nichts angefasst. Das Flag haelt die Sperre auch dann fest,
	// wenn der Turn-Zustand den Senden-Knopf sonst wieder freigibt (wiSyncSendBtn).
	var wiVersionBlocking = false;
	var wiVersionBlockNotice = null;
	// Schritt 32 (22.11.2026): der Satz kommt aus der Antwort des Servers, nicht aus einer
	// zweiten Fassung im Skript. Ohne den Satz in der Antwort bleibt der Platzhalter, wie er war.
	function wiVersionBlockText( notice ) {
		return ( notice && notice.text ) ? String( notice.text ) : '';
	}
	function wiApplyVersionBlock( notice ) {
		if ( ! notice || ! notice.blocking ) { return; }
		wiVersionBlockNotice = notice;
		if ( ! wiVersionBlockPrior ) { wiVersionBlockPrior = wiVersionBlockSnapshot(); }
		wiVersionBlocking = true;
		var ta = $( 'wi-agent-intent' );
		if ( ta ) {
			ta.disabled = true;
			var blockText = wiVersionBlockText( notice );
			if ( blockText ) { ta.placeholder = blockText; }
		}
		var blockSend = $( 'wi-agent-send' );
		if ( blockSend ) { blockSend.disabled = true; }
		// Die Beispiel-Chips waeren ein zweiter Weg ins Leere: weg, solange gesperrt ist.
		// style.display zusaetzlich zu hidden, weil die beiden Container im CSS display:flex
		// tragen und das Attribut hidden sonst ueberschrieben wird.
		var blockOpeners = $( 'wi-agent-empty-openers' );
		if ( blockOpeners ) { blockOpeners.hidden = true; blockOpeners.style.display = 'none'; }
		var blockEmptyChips = $( 'wi-agent-empty-chips' );
		if ( blockEmptyChips ) { blockEmptyChips.hidden = true; blockEmptyChips.style.display = 'none'; }
		// Auch die Startkarte bietet Wege ins Leere (Datei, Link, eigene Seite, Sprechen):
		// sie verschwindet mit der Sperre, statt einen zweiten Weg anzubieten (Tobias 2026-11-10).
		var blockSources = $( 'wi-agent-startcard-sources' );
		if ( blockSources ) { blockSources.hidden = true; blockSources.style.display = 'none'; }
		var blockStart = $( 'wi-agent-empty-start' );
		if ( blockStart ) { blockStart.hidden = true; }
		// Tobias 2026-11-10: die Sperre gilt fuer den GANZEN Weg ins Leere, nicht nur fuer das
		// Textfeld. Auf der TasteWP-Sandbox konnte der Host trotz Sperre diktieren und Dateien
		// hochladen; beides endet in derselben Wand, weil der Turn so oder so abgelehnt wird.
		var blockMic = $( 'wi-agent-mic-go' );
		if ( blockMic ) { blockMic.disabled = true; }
		var blockMicCaret = $( 'wi-agent-mic-caret' );
		if ( blockMicCaret ) { blockMicCaret.disabled = true; }
		var blockUpload = $( 'wi-agent-upload' );
		if ( blockUpload ) { blockUpload.disabled = true; }
		var blockVeil = $( 'wi-agent-dropveil' );
		if ( blockVeil ) { blockVeil.hidden = true; }
		var blockComposer = $( 'wi-agent-composer' );
		if ( blockComposer ) { blockComposer.classList.add( 'wi-agent-composer--blocked' ); }
	}

	// Verbinden im Verlauf (Tobias 2026-11-11): die Karte stand bisher nur in der Seitenleiste,
	// und die ist auf Mobil eingeklappt. Eine Kopie wandert als letzte Nachricht in den Verlauf,
	// damit sie unabhaengig von Sidebar und Fakten sichtbar bleibt. Faellt die Sperre, wird sie
	// ohne Neuladen entfernt und die zuletzt gestellte Frage geht erneut raus.
	var wiVersionBlockPrior = null;
	var wiConnectPollTimer = null;
	var wiLastBlockedMessage = '';

	function wiVersionBlockTargets() {
		return [ 'wi-agent-intent', 'wi-agent-send', 'wi-agent-empty-openers', 'wi-agent-empty-chips',
			'wi-agent-startcard-sources', 'wi-agent-empty-start', 'wi-agent-mic-go', 'wi-agent-mic-caret',
			'wi-agent-upload', 'wi-agent-dropveil', 'wi-agent-composer' ];
	}

	function wiVersionBlockSnapshot() {
		var out = {};
		var ids = wiVersionBlockTargets();
		for ( var i = 0; i < ids.length; i++ ) {
			var el = document.getElementById( ids[ i ] );
			if ( ! el ) { continue; }
			out[ ids[ i ] ] = {
				disabled: !! el.disabled,
				hidden: !! el.hidden,
				display: el.style.display,
				placeholder: 'string' === typeof el.placeholder ? el.placeholder : null
			};
		}
		return out;
	}

	function wiClearVersionBlock() {
		var prior = wiVersionBlockPrior || {};
		wiVersionBlocking = false;
		var ids = wiVersionBlockTargets();
		for ( var i = 0; i < ids.length; i++ ) {
			var id = ids[ i ];
			var el = document.getElementById( id );
			if ( ! el || ! prior[ id ] ) { continue; }
			el.disabled = prior[ id ].disabled;
			el.hidden = prior[ id ].hidden;
			el.style.display = prior[ id ].display;
			if ( 'wi-agent-intent' === id && 'string' === typeof prior[ id ].placeholder ) {
				el.placeholder = prior[ id ].placeholder;
			}
		}
		var composer = document.getElementById( 'wi-agent-composer' );
		if ( composer ) { composer.classList.remove( 'wi-agent-composer--blocked' ); }
		wiVersionBlockPrior = null;
		if ( 'function' === typeof wiSyncSendBtn ) { wiSyncSendBtn(); }
	}

	// Der Kopf der Verbinden-Karte ist EIN Knoten, der immer im Markup steht und zwei Varianten
	// der Ueberschrift traegt (UI/opt-in/wi-optin-connect-card.php). Hier wird nur dieser eine
	// Knoten umgeschaltet, nie ein zweites Element aufgedeckt:
	//   Zaehler 0                      -> quota sichtbar, fallback versteckt, Knoten sichtbar
	//   Zaehler > 0, Statustitel da    -> Knoten hidden, der Status ist der Kopf
	//   Zaehler > 0, Slotzeile da      -> Knoten hidden, die Slotzeile ist der Kopf (nur Studio)
	//   Zaehler > 0, sonst             -> fallback sichtbar, Knoten sichtbar
	// Die Karte deckt sich an fuenf Stellen auf; jede zieht den Kopf nach, damit er zum Zaehler
	// passt und nicht zum Stand des Seitenaufbaus (21.11.2026, Tobias: im Mini fehlte er ganz).
	// Gelesen wird `remaining`, NICHT `wiFreeTurnsExhausted()`: das gibt ausserhalb von `none`
	// false. Der Statustitel wird im DOM gelesen (`wiConnectCardStatus` legt ihn dort an), kein
	// neuer Zustand vom Server.
	function wiSyncConnectHead() {
		var slot = document.getElementById( 'wi-agent-connect-card-slot' );
		if ( ! slot ) { return; }
		var remaining = ( wiFreeTurns && 'undefined' !== typeof wiFreeTurns.remaining && null !== wiFreeTurns.remaining )
			? parseInt( wiFreeTurns.remaining, 10 )
			: null;
		if ( null === remaining || isNaN( remaining ) ) { return; }
		var intro = slot.querySelector( '.wi-connect-card__intro' );
		if ( ! intro ) { return; }
		// OPTIN-49: nach einem Freemius-Opt-out hat der SERVER den Kopf entschieden (der Satz
		// des Widerrufs, Variante fallback, sichtbar). Der Zaehler darf ihn nicht ueberschreiben,
		// sonst behauptet der Kontingent-Kopf bei 3 von 3 eine gemerkte Frage, die es nicht gibt.
		if ( '1' === intro.getAttribute( 'data-wi-head-lock' ) ) { return; }
		var used = 0 === remaining;
		var titleEl = slot.querySelector( '.wi-connect-card__alert-title' );
		var hasTitle = !! titleEl && '' !== String( titleEl.textContent || '' ).replace( /\s+/g, '' );
		// Im Studio druckt der Server die Zeile aus wi_agent_connect_card_line() vor die Karte.
		// Steht sie da, ist SIE der Kopf, und der Ein-Zeiler der Karte faellt weg (sonst zweimal
		// derselbe Satz). Die Tab-Zeile traegt dieselbe Klasse, sagt aber etwas anderes: sie ist
		// ausgenommen. Im Mini gibt es die Zeile nicht, dort bleibt es beim Ein-Zeiler.
		var freeLine = slot.querySelector( '.wi-agent-free-line:not(.wi-agent-tab-line)' );
		var quotaHead = intro.querySelector( '[data-wi-head="quota"]' );
		var fallbackHead = intro.querySelector( '[data-wi-head="fallback"]' );
		if ( quotaHead ) { quotaHead.hidden = ! used; }
		if ( fallbackHead ) { fallbackHead.hidden = used; }
		intro.hidden = used ? false : ( hasTitle || !! freeLine );
	}

	function wiPlaceConnectNote() {
		if ( 'verified' === cfg.agentState ) { return; }
		// Messung 13.11. auf /fresh: die Karte wurde als Klon in den Verlauf gehaengt und der
		// Slot versteckt. Beim naechsten Aufbau des Verlaufs war der Klon weg, der Slot blieb
		// versteckt, und damit war die Flaeche mit "Erneut senden" gar nicht mehr erreichbar.
		// Die Karte bleibt jetzt im Slot, wo sie im HTML steht; sie ist Teil des Streams.
		// §5.9, Schritt 4 (Tobias 2026-11-23): EIN Oeffner, hier ohne Fokuswechsel. Dieser Aufruf
		// kommt beim Seitenaufbau und nach einer gehaltenen Frage, nicht von einem Klick.
		wiOpenConnectCard( { focus: false } );
	}

	function wiConnectStatusTick() {
		if ( 'verified' === cfg.agentState || ! cfg.root ) { return; }
		window.fetch( cfg.root + '/status', {
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce }
		} ).then( function ( r ) { return r.json(); } ).then( function ( st ) {
			if ( st && st.connected ) { wiOnConnected(); }
		} ).catch( function () { /* still not connected */ } );
	}

	// OPTIN-45 (22.11.2026): der zweite Tab der Bestaetigungsseite fragt ueber den Speicher,
	// ob der Chat hier noch lebt. Er schreibt `wi-agent-handover-ping` mit Token und Zeit;
	// dieser Tab antwortet einmal mit demselben Token, solange der Ping hoechstens fuenf
	// Sekunden alt ist. Eine alte Antwort aus einem frueheren Aufbau zaehlt damit nicht.
	function wiHandoverAnswer( ev ) {
		if ( ! ev || ! ev.newValue ) { return; }
		var ping = null;
		try { ping = JSON.parse( ev.newValue ); } catch ( e ) { return; }
		if ( ! ping || 'undefined' === typeof ping.t || ! ping.at ) { return; }
		if ( ( Date.now() - Number( ping.at ) ) > 5000 ) { return; }
		try {
			window.localStorage.setItem( 'wi-agent-handover-answer', JSON.stringify( { t: ping.t, from: 'studio', at: Date.now() } ) );
		} catch ( e ) {}
		wiConnectStatusTick();
	}

	function wiConnectPollStop() {
		if ( wiConnectPollTimer ) {
			window.clearInterval( wiConnectPollTimer );
			wiConnectPollTimer = null;
		}
	}

	function wiStartConnectPoll() {
		if ( 'verified' === cfg.agentState || wiConnectPollTimer || 'hidden' === document.visibilityState ) { return; }
		// Tobias 2026-11-11: keine Minute warten. Solange die Sperre steht, wird alle vier
		// Sekunden gefragt; der Server antwortet aus dem gemerkten Stand und geht nur alle
		// 15 Sekunden selbst zu Freemius. Sobald die Bestaetigung da ist, hoert die Schleife auf.
		wiConnectPollTimer = window.setInterval( wiConnectStatusTick, 4000 );
	}

	// §11bb 1: die Zuhoerer gehoeren NICHT in den Start-Pfad. Vorher haengte jeder
	// Hide-Show-Zyklus einen weiteren Satz an, und beim Zurueckkommen feuerten alle.
	var wiConnectPollWired = false;
	function wiConnectPollWire() {
		if ( wiConnectPollWired ) { return; }
		wiConnectPollWired = true;
		// §11y 4 (Tobias 2026-11-15): im verborgenen Tab ruht die Schleife. Vorher fragte ein
		// offener Tab alle vier Sekunden weiter, rund 900 Anfragen je Stunde. Beim Zurueckkommen
		// ein Zug, dann laeuft sie wieder.
		document.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === document.visibilityState ) {
				wiConnectStatusTick();
				wiStartConnectPoll();
			} else {
				wiConnectPollStop();
			}
		} );
		window.addEventListener( 'focus', wiConnectStatusTick );
		// Derselbe Browser, andere Karte: die Konto-Seite, auf der der Bestaetigungsklick landet,
		// schreibt ein Zeichen. Das kommt hier ohne Server an, deshalb entsperrt es sofort.
		window.addEventListener( 'storage', function ( ev ) {
			if ( ! ev ) { return; }
			if ( 'wi-agent-unlocked' === ev.key ) { wiConnectStatusTick(); return; }
			if ( 'wi-agent-handover-ping' === ev.key ) { wiHandoverAnswer( ev ); return; }
			// OPTIN-47: in einem anderen Tab wurde "Continue here" geklickt. Der bisherige
			// Besitzer gibt ab; der ankommende Tab hat den Merker noch vor sich.
			if ( WI_TAKEOVER_KEY === ev.key ) { wiHeldTakeoverYield(); }
		} );
	}

	function wiOnConnected() {
		if ( 'verified' === cfg.agentState ) { return; }
		cfg.agentState = 'verified';
		if ( wiConnectPollTimer ) { window.clearInterval( wiConnectPollTimer ); wiConnectPollTimer = null; }
		wiClearVersionBlock();
		var note = document.getElementById( 'wi-agent-connect-note' );
		if ( note && note.parentNode ) { note.parentNode.removeChild( note ); }
		var slot = document.getElementById( 'wi-agent-connect-card-slot' );
		if ( slot ) { slot.hidden = true; }
		// §5.9, Schritt 3: mit der Karte faellt auch die Zeile, die zu ihr fuehrte.
		var promptLines = document.querySelectorAll( '[data-wi-connect-open]' );
		for ( var pl = 0; pl < promptLines.length; pl++ ) {
			if ( promptLines[ pl ].parentNode ) { promptLines[ pl ].parentNode.removeChild( promptLines[ pl ] ); }
		}
		// 38 (Tobias 2026-11-16): die Leiste traegt heute nur die Opt-in-Karte, spaeter auch
		// andere. Nach der Bestaetigung geht je Karte nur die Opt-in-Karte; die Leiste selbst
		// nur, wenn danach kein Kind mehr uebrig ist. #wi-agent-rail-links liegt ausserhalb.
		var rail = document.getElementById( 'wi-agent-rail' );
		if ( rail ) {
			var optinCards = rail.querySelectorAll( '.wi-agent-rail-card--optin' );
			for ( var cardIndex = 0; cardIndex < optinCards.length; cardIndex++ ) {
				if ( optinCards[ cardIndex ].parentNode ) { optinCards[ cardIndex ].parentNode.removeChild( optinCards[ cardIndex ] ); }
			}
			if ( ! rail.firstElementChild && rail.parentNode ) { rail.parentNode.removeChild( rail ); }
		}
		var stale = document.querySelectorAll( '[data-wi-gate-note]' );
		for ( var i = 0; i < stale.length; i++ ) {
			if ( stale[ i ].parentNode ) { stale[ i ].parentNode.removeChild( stale[ i ] ); }
		}
		// Auch eine Blase aus einem frueheren Aufbau: sie traegt denselben Wortlaut.
		var noteText = cfg.freeNoteText ? String( cfg.freeNoteText ).slice( 0, 40 ) : '';
		if ( noteText ) {
			var bubbles = document.querySelectorAll( '#wi-agent-thread .wi-agent-msg--agent' );
			for ( var j = 0; j < bubbles.length; j++ ) {
				if ( 0 === ( bubbles[ j ].textContent || '' ).indexOf( noteText ) && bubbles[ j ].parentNode ) {
					bubbles[ j ].parentNode.removeChild( bubbles[ j ] );
				}
			}
		}
		var pending = wiLastBlockedMessage;
		wiLastBlockedMessage = '';
		// OPTIN-35: die vierte Frage liegt nicht im Speicher, sondern in sessionStorage und
		// uebersteht damit das Neuladen. Sie hat Vorrang, weil sie die neuere ist.
		if ( wiReadHeldTurn() ) {
			wiSendHeldTurn();
			return;
		}
		if ( pending ) { doChatTurn( pending, { skipEcho: true } ); }
	}

	// Ist die Karte sichtbar? Nur dann ist ihr Knopf die Handlung und der Chip "Seite verbinden"
	// faellt weg (Plan 39, Tobias 2026-11-17). Steht sie versteckt im Slot, oeffnet der Chip sie,
	// statt zu verschwinden.
	function wiConnectCardVisible() {
		var el = document.getElementById( 'wi-agent-connect-card-slot' );
		return !! ( el && el.firstElementChild && ! el.hidden );
	}

	// §5.9, Schritt 3 (Tobias 2026-11-23): die Zeile ueber dem Dock steht nur, solange die Karte
	// versteckt ist. Sichtbar ist sie nach DERSELBEN Frage wie ihr `hidden` am Slot
	// (wiConnectCardVisible). Aufgerufen aus jedem Weg, der den Slot aufdeckt.
	function wiSyncConnectPrompt() {
		var lines = document.querySelectorAll( '[data-wi-connect-open]' );
		if ( ! lines.length ) { return; }
		var visible = wiConnectCardVisible();
		for ( var i = 0; i < lines.length; i++ ) {
			lines[ i ].hidden = visible;
		}
	}

	// Die Karte aufdecken. Ein Ort fuer alle Wege: der Chip-Klick, die Adresse
	// ?wi_connect=1 (wi_agent_connect_card_url()), die Zeile statt nichts (§5.9) und
	// wiPlaceConnectNote(). `opts.focus === false` laesst den Fokus, wo er ist: der Aufbau
	// soll nicht ins E-Mail-Feld springen, wenn der Host gerade tippt.
	function wiOpenConnectCard( opts ) {
		var cardSlot = document.getElementById( 'wi-agent-connect-card-slot' );
		if ( ! cardSlot ) { return false; }
		// Leerer Slot (Tobias 2026-11-10): kann vorkommen, wenn die Seite die Karte beim Aufbau
		// nicht mitgeliefert hat. Dann gibt es nichts aufzudecken, und der Aufrufer laesst den
		// Link laufen, statt den Klick zu schlucken. Auf der TasteWP-Sandbox nachgestellt:
		// der Host drueckte [Seite verbinden] und es passierte nichts.
		if ( ! cardSlot.firstElementChild ) { return false; }
		cardSlot.hidden = false;
		wiSyncConnectHead();
		wiSyncConnectPrompt();
		// §5.9, Schritt 4 (Tobias 2026-11-23): die Felder muessen im Sichtfeld stehen, nicht
		// hinter dem Eingabefeld (gemessen 17.11.: Slot-Unterkante 881 px, Feld ab 823 px).
		// Ein Tick verzoegert, damit der spaetere Layout-Lauf sie nicht zurueckschiebt.
		window.setTimeout( function () {
			if ( 'function' === typeof scrollAgentStreamToElement ) {
				scrollAgentStreamToElement( cardSlot, 'end' );
			}
		}, 0 );
		if ( ! ( opts && opts.focus === false ) ) {
			var emailField = document.getElementById( 'wi-connect-card-email' );
			if ( emailField ) {
				try { emailField.focus(); } catch ( e ) { /* ignore */ }
			}
		}
		return true;
	}
	function wiConnectCardRequested() {
		try {
			return /(^|[?&])wi_connect=1(&|$)/.test( window.location.search );
		} catch ( e ) {
			return false;
		}
	}

	// VERSIONS-GATE (Tobias 2026-10-15): derselbe eine Hinweis wie im Mini-Agenten, hier an der
	// Backend-/Studio-Tuer. Text und Chips kommen fertig aus inc/wi-agent-version-notice.php
	// (cfg.versionNotice) — das JS rendert nur. null = kein Banner (Default). Der Banner sitzt
	// oben im Thread und wird nie in den Verlauf geschrieben.
	// Die Chip-Zeile des Hinweises, EINMAL gebaut: der Banner oben und die Blase einer Antwort
	// (res.relay_notice) nutzen dieselbe Funktion und damit dieselben Klassen.
	function wiVersionChipsRow( notice ) {
		// Chips-Zeile IMMER anlegen (auch ohne Chips), damit der Reload-Knopf ein Ziel hat
		// (Pruefer-Fund §NEU 2: ohne row konnte der Reload-Zweig werfen und die restliche
		// Initialisierung abbrechen).
		var row = document.createElement( 'div' );
		row.className = 'wi-agent-version-banner__chips';

		if ( notice.chips && notice.chips.length ) {
			for ( var i = 0; i < notice.chips.length; i++ ) {
				var chip = notice.chips[ i ];
				if ( ! chip || ! chip.label ) { continue; }
				// EINE Handlung je Bildschirm (Tobias 2026-11-10): ist die Verbinden-Karte sichtbar,
				// ist ihr Knopf die Handlung, und der zweite "Seite verbinden"-Knopf faellt weg.
				// Steht sie nur versteckt im Slot, bleibt der Chip und deckt sie auf (Plan 39).
				if ( 'connect_site' === chip.action && wiConnectCardVisible() ) { continue; }
				var a = document.createElement( 'a' );
				a.className = 'wi-agent-version-chip' + ( chip.primary ? ' wi-agent-version-chip--primary' : '' );
				a.textContent = chip.label;
				if ( chip.url ) {
					a.href = chip.url;
					if ( chip.new_tab ) {
						a.target = '_blank';
						a.rel = 'noopener';
					}
				}
				// Verbinden (Tobias 2026-11-09): die Karte steht schon im HTML (Banner-Slot).
				// Der Klick deckt sie an Ort und Stelle auf, statt auf eine andere Seite zu
				// fuehren. Gibt es den Slot nicht, bleibt der Link ein normaler Link.
				if ( 'connect_site' === chip.action ) {
					a.addEventListener( 'click', function ( ev ) {
						// Gibt es den Slot nicht, bleibt der Link ein normaler Link.
						if ( ! document.getElementById( 'wi-agent-connect-card-slot' ) ) { return; }
						// Leerer Slot: ebenfalls der normale Link, sonst passiert gar nichts.
						if ( ! wiOpenConnectCard() ) { return; }
						ev.preventDefault();
					} );
				}
				row.appendChild( a );
			}
		}

		// Versions-Gate (Tobias 2026-10-15, Pruefer-Fund FUND 4): derselbe sekundaere Reload wie
		// im Mini — nur bei Fall A (Update moeglich). Im wp-admin gibt es keinen #hardreload-Weg,
		// deshalb hier derselbe Cache-Bust-Gedanke mit ?wi_refresh=<ts>: ein blankes
		// location.reload() kann aus bfcache/nginx mit altem HTML beantwortet werden. Ein Reload
		// im Lizenz-Fall hilft nicht (er aendert den Lizenzstand nicht) und fehlt darum.
		if ( notice.kind === 'version' ) {
			var reload = document.createElement( 'button' );
			reload.type = 'button';
			reload.className = 'wi-agent-version-reload';
			reload.textContent = ( cfg.i18n && cfg.i18n.versionReload ) || 'Reload the page';
			reload.addEventListener( 'click', function () {
				try {
					var u = new URL( window.location.href );
					u.searchParams.set( 'wi_refresh', String( Date.now() ) );
					window.location.href = u.toString();
				} catch ( e ) {
					try { window.location.reload(); } catch ( e2 ) { /* ignore */ }
				}
			} );
			row.appendChild( reload );
		}
		return row;
	}

	function wiRenderVersionBanner() {
		var notice = cfg && cfg.versionNotice;
		// Sperre VOR den vorzeitigen Rueckgaben: sie gilt auch dann, wenn der Banner oben nicht
		// mehr gezeichnet wird (z. B. weil schon ein Verlauf da ist). Der Hinweis steht dann in
		// der Blase der Antwort, gesperrt ist der Chat trotzdem.
		wiApplyVersionBlock( notice );
		// Adresse aus wi_agent_connect_card_url() (?wi_connect=1): kommt der Host per Link hier
		// an (z. B. aus dem Mini-Agenten, dessen Knopf keine Karte hat), steht die Karte sofort
		// offen. Sonst muesste er denselben Knopf ein zweites Mal druecken. Auch bei einem
		// wiederhergestellten Verlauf, deshalb vor den Rueckgaben.
		// Tobias 2026-11-10: nicht mehr an den Hinweis gebunden. Die Adresse ist die Bitte des
		// Hosts, die Karte zu sehen, und die Karte steht seit dieser Runde immer im HTML.
		if ( wiConnectCardRequested() ) {
			wiOpenConnectCard();
		}
		if ( ! notice || ! notice.text ) { return; }
		// §11z 2 (Tobias 2026-11-15): bei pending steht die Karte im Verlauf, mit demselben Satz.
		// Banner plus Karte waren zwei Statuszeilen uebereinander, und §11q erlaubt eine.
		if ( 'pending' === cfg.agentState ) { return; }
		// Der Banner bleibt nur, solange kein Verlauf da ist: steht schon ein Gespraech im
		// Thread, traegt die naechste Antwort den Hinweis selbst, und ein zweiter oben waere
		// Doppelung.
		if ( threadLog.length > 0 ) { return; }
		// Eigener Slot AUSSERHALB des Threads (Pruefer-Fund §NEU 1, 2026-10-15): im Thread zaehlte
		// der Banner als Nachricht, dann sperrte er den Ziel-Knopf und versteckte die Start-Flaeche,
		// und jeder Verlaufs-Neuaufbau loeschte ihn. Beides ist damit erledigt.
		var slot = $( 'wi-agent-version-banner' );
		if ( ! slot ) { return; }
		if ( slot.querySelector( '.wi-agent-version-banner' ) ) { return; }
		slot.innerHTML = '';

		var entry = document.createElement( 'div' );
		entry.className = 'wi-agent-version-banner';

		var line = document.createElement( 'p' );
		line.className = 'wi-agent-version-banner__text';
		line.textContent = notice.text;
		entry.appendChild( line );

		entry.appendChild( wiVersionChipsRow( notice ) );

		slot.appendChild( entry );
	}

	// Der Hinweis reist jetzt mit der Antwort (res.relay_notice): er gehoert direkt unter die
	// Blase, an die Stelle, an der der Host ihn braucht. Text und Chips kommen fertig vom
	// Server, das JS entscheidet nichts. Der Banner oben faellt dann weg, damit derselbe Hinweis
	// nicht zweimal in einer Sitzung steht.
	function wiAppendVersionChips( bubble, notice ) {
		if ( ! bubble || ! notice || ! notice.chips || ! notice.chips.length ) { return; }
		if ( bubble.querySelector( '.wi-agent-version-banner__chips' ) ) { return; }
		bubble.appendChild( wiVersionChipsRow( notice ) );
		var slot = $( 'wi-agent-version-banner' );
		if ( slot ) { slot.innerHTML = ''; }
	}

	// Freie Antworten (OPTIN-35, Tobias 2026-11-14): die Zeile steht NICHT mehr nach Antwort 2.
	// Frage 1 bis 3 laufen normal, nur gezaehlt. Erst die vierte Frage haelt die Seite zurueck:
	// sie wird gemerkt, die Zeile steht ueber der Karte mit dem Feld, und die Antwort kommt nach
	// dem Eintragen und Bestaetigen der Adresse. Kein Verlust, keine Wand.
	function wiFreeTurnsExhausted() {
		// Nur die unverbundene Seite hat freie Antworten. 'pending' hat die Adresse schon, dort
		// wartet die Bestaetigung, und die Frage darf hinaus.
		if ( 'none' !== cfg.agentState ) { return false; }
		if ( ! wiFreeTurns || ! wiFreeTurns.limit ) { return false; }
		return ( parseInt( wiFreeTurns.used, 10 ) || 0 ) >= ( parseInt( wiFreeTurns.limit, 10 ) || 0 );
	}

	// Die Karte aufdecken. Der Satz, der hier frueher stand, ist seit 21.11.2026 die erste Zeile
	// der Karte selbst (`UI/opt-in/wi-optin-connect-card.php`); eine zweite Zeile darueber mit
	// derselben Bitte war einer zu viel. Diese Funktion deckt den Slot nur noch auf.
	function wiShowFreeHold() {
		var slot = $( 'wi-agent-connect-card-slot' );
		if ( ! slot ) { return; }
		// Die Karte steht erst bei Frage 4 offen. Ein leerer Slot bleibt leer: dann gibt es
		// nichts aufzudecken.
		if ( slot.firstElementChild ) {
			slot.hidden = false;
			wiSyncConnectHead();
			// §5.9: die Zeile statt nichts verschwindet mit der sichtbaren Karte.
			wiSyncConnectPrompt();
			// Sie stand bis eben versteckt im DOM: ohne diesen Zug lag ihr Feld hinter dem
			// Eingabefeld (gemessen 17.11.: Slot-Unterkante 881 px, Feld ab 823 px), und der
			// Host sah die Zeile, aber nicht die Felder, zu denen sie fuehrt.
			if ( typeof scrollAgentStreamToElement === 'function' ) {
				scrollAgentStreamToElement( slot );
			}
		}
		// B1 (Tobias 2026-11-16): die Startkarte gehoert nicht ueber die vierte Frage. Sie
		// verschwindet mit der Verbinden-Karte, damit der Blick von der letzten Antwort zur
		// Karte und ihrem Feld geht und nicht erst an "Was sollen wir gestalten?" vorbei.
		var empty = $( 'wi-agent-empty' );
		if ( empty ) { empty.classList.add( 'is-hidden' ); }
	}

	// B2 (Tobias 2026-11-16): die Karte sendet per fetch, nicht als voller Formular-POST.
	// Ein POST laedt die Seite neu, und Verlauf und gemerkte vierte Frage liegen im Browser.
	// Gemessen am 16.11.: nach dem Klick stand eine NEUE Agent-Sitzung da, die vierte Frage
	// lag in der alten. Hier bleibt die Seite stehen, die Antwort setzt den Zustand.
	function wiConnectCardStatus( form, text, title ) {
		if ( ! form ) { return; }
		// 21.11.2026 (Tobias): die Antwort steht im Flex-Kasten des Formulars, direkt hinter dem
		// Adressfeld, und nimmt eine eigene Zeile. Vorher lag sie hinter dem ganzen Formular und
		// rutschte im Mini unter den sichtbaren Rand.
		var box = form.querySelector( '.wi-connect-card__status' );
		if ( ! box && form.parentNode ) {
			box = form.parentNode.querySelector( '.wi-connect-card__status' );
		}
		if ( ! box ) {
			box = document.createElement( 'p' );
			box.className = 'wi-connect-card__status wi-connect-card__alert';
			box.setAttribute( 'role', 'status' );
			var anchor = form.querySelector( 'input[type="email"]' );
			if ( anchor && anchor.parentNode ) {
				anchor.parentNode.insertBefore( box, anchor.nextSibling );
			} else if ( form.parentNode ) {
				form.parentNode.insertBefore( box, form.nextSibling );
			}
		}
		// 21.11.2026 (Tobias): EINE Antwort, neutral, nie rot, ohne Admin-Satz. Der Satz steht
		// im Span, der Titel davor als eigener Span. Beide kommen vom Server (`message` und
		// `title` im JSON, dieselbe Quelle wie die PHP-Vorlage), damit ein Neuladen und die
		// Antwort ohne Neuladen denselben Wortlaut tragen.
		var span = box.querySelector( '.wi-connect-card__alert-text' );
		if ( ! span ) {
			box.textContent = '';
			span = document.createElement( 'span' );
			span.className = 'wi-connect-card__alert-text';
			box.appendChild( span );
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
		span.textContent = String( text || '' );
		box.setAttribute( 'role', 'status' );
		if ( ! text && ! title ) { return; }
		// Der Satz muss sichtbar sein (gemessen 16.11.: die Karte steht am Ende des Streams
		// und ihr unterer Teil lag hinter dem Eingabefeld, der Host sah die Bestaetigung nicht).
		if ( typeof scrollAgentStreamToElement === 'function' ) {
			scrollAgentStreamToElement( box, 'nearest' );
		}
	}

	// B3 (Tobias 2026-11-16): die vierte Frage hat ihre Blase verdient, bevor sie rausgeht.
	// wiSendHeldTurn() sendet mit skipEcho, damit sie nicht doppelt im Verlauf steht. Kam die
	// Seite aber frisch vom Server (Neuladen, Klick in der Mail), fehlt die Blase dort, und die
	// Antwort haette keinen Bezug. EINE Stelle fuer beide Wege.
	function wiEnsureHeldBubble( message ) {
		var text = String( message || '' );
		if ( ! text ) { return; }
		var last = threadLog.length ? threadLog[ threadLog.length - 1 ] : null;
		if ( last && 'user' === last.role && String( last.text || '' ) === text ) { return; }
		appendChatMessage( 'user', text, text );
	}

	function wiSubmitConnectCard( form, ev ) {
		// A3 (Tobias 2026-11-23): der Rueckweg im Widerruf ist ein VOLLER POST. Er schreibt die
		// zwei Freigaben und springt in dieselbe Flaeche zurueck; die Karte ist danach weg, weil
		// der Server `verified` liest. Ein JSON-Weg muesste die Karte danach von Hand schliessen
		// und den Chat freigeben, also eine zweite Wahrheit neben dem Server.
		if ( form && form.getAttribute && form.getAttribute( 'data-wi-consent' ) === '1' ) { return; }
		if ( ev ) { ev.preventDefault(); }
		if ( ! form || form.dataset.wiSending === '1' ) { return; }
		form.dataset.wiSending = '1';
		var btn = form.querySelector( 'button[type="submit"]' );
		if ( btn ) { btn.disabled = true; }

		// B3: die gemerkte Frage steht als Blase im Verlauf, BEVOR irgendetwas rausgeht.
		var held = wiReadHeldTurn();
		if ( held ) { wiEnsureHeldBubble( held.message ); }

		// B2: den Verlauf synchron schreiben, wie wiChatAuthFailure() es tut. flushSaveSession()
		// haelt an, solange der Server-Verlauf noch laedt; hier ist der Stand schon da.
		try {
			writeAgentSessionRaw( JSON.stringify( captureAgentSession() ) );
			scheduleHistoryServerSave();
		} catch ( eSave ) {}

		var body = new FormData( form );
		body.append( 'wi_optin_ajax', '1' );
		// Achtung (gemessen 16.11.): `form.action` ist hier NICHT die Adresse. Das Formular
		// traegt ein Feld `name="action"`, und das ueberschattet die Eigenschaft; fetch landete
		// damit auf "[object HTMLInputElement]" und die Seite antwortete mit der Startseite.
		// Deshalb das Attribut lesen, nie die Eigenschaft.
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
			// Den Satz nennt der Server, dieselbe Quelle wie beim Neuladen.
			wiConnectCardStatus( form, ( res && res.message ) ? res.message : '', ( res && res.title ) ? res.title : '' );
			// Entscheidung B (21.11.2026): scheitert die Adresse an der Wegwerf-Liste, deckt
			// der Server den Haken "trotzdem fortsetzen" auf. Jeder andere Status versteckt
			// ihn wieder, damit er kein Dauerangebot wird.
			var overrideRow = form.querySelector( '.wi-connect-card__override' );
			if ( overrideRow ) {
				overrideRow.hidden = 'disposable_domain' !== String( ( res && res.status ) || '' );
			}
			// Plan 41f (Tobias 2026-11-17): ab dem ersten Absenden heisst derselbe Knopf
			// "Resend confirmation email". Das Etikett entscheidet der Server (res.label),
			// damit es nach einem Neuladen dasselbe sagt. Ein Fehlschlag laesst es stehen.
			// 22.11.2026 (OPTIN-39): `label` ist der Name (first/same/new), `button` sein Text.
			// `reference` und die Grundform kommen aus derselben Funktion wie Karte und Panel;
			// `data-wi-address` ist die gemerkte Adresse, nie der Feldwert.
			if ( btn && res && 'undefined' !== typeof res.reference ) { btn.setAttribute( 'data-wi-address', String( res.reference ) ); }
			if ( btn && res && res.base ) {
				var baseText = btn.getAttribute( 'data-wi-label-' + String( res.base ) ) || '';
				if ( baseText ) { btn.setAttribute( 'data-wi-label-base', baseText ); }
			}
			if ( btn && res && res.label ) {
				var labelText = btn.getAttribute( 'data-wi-label-' + String( res.label ) ) || '';
				if ( ! labelText ) { labelText = res.button ? String( res.button ) : ''; }
				if ( labelText ) { btn.textContent = labelText; }
			} else if ( btn && res && res.button ) { btn.textContent = String( res.button ); }
			if ( res && res.email ) {
				var emailField = document.getElementById( 'wi-connect-card-email' );
				if ( emailField && ! emailField.value ) { emailField.value = String( res.email ); }
			}
			var state = ( res && res.state ) ? String( res.state ) : '';
			if ( 'verified' === state ) {
				// wiOnConnected() setzt den Zustand selbst, blendet die Karte aus und schickt
				// die gemerkte Frage. Vorher aufrufen, sonst steigt es wegen 'verified' aus.
				wiOnConnected();
				return;
			}
			if ( state && 'none' !== state ) { cfg.agentState = state; }
			// Kein Neuladen: Blase, Verlauf und Merker bleiben stehen. 'sent' heisst, die Mail
			// ist unterwegs; die vierte Frage wartet auf die Bestaetigung (wiResumeHeldTurn).
			if ( held ) { wiShowFreeHold(); }
		} ).catch( function () {
			form.dataset.wiSending = '';
			if ( btn ) { btn.disabled = false; }
			// Ein Fehlschlag wird in der Karte genannt, nicht verschwiegen: der Host soll
			// wissen, dass die Adresse nicht eingetragen wurde, und es noch einmal versuchen.
			wiConnectCardStatus( form, ( cfg.i18n && cfg.i18n.connectCardFailed ) ? cfg.i18n.connectCardFailed : 'We could not connect that email right now. Please try again.', '' );
		} );
	}

	function wiWireConnectCard() {
		// §5.9, Schritt 3 (Tobias 2026-11-23): die Zeile statt nichts oeffnet die Karte ueber
		// denselben Oeffner wie der Chip. Ein Zuhoerer am Dokument, damit ein zweiter Aufbau der
		// Zeile keinen zweiten braucht.
		document.addEventListener( 'click', function ( ev ) {
			var opener = ( ev.target && ev.target.closest ) ? ev.target.closest( '[data-wi-connect-open]' ) : null;
			if ( ! opener ) { return; }
			ev.preventDefault();
			wiOpenConnectCard();
		} );
		document.addEventListener( 'submit', function ( ev ) {
			var form = ev.target;
			if ( ! form || ! form.classList || ! form.classList.contains( 'wi-connect-card__form' ) ) { return; }
			var slot = document.getElementById( 'wi-agent-connect-card-slot' );
			if ( ! slot || ! slot.contains( form ) ) { return; }
			wiSubmitConnectCard( form, ev );
		}, true );
		// 22.11.2026 (OPTIN-39): beim Tippen das Etikett nachziehen, aber nicht rechnen. Der
		// Server hat `data-wi-address` (die gemerkte Adresse) und `data-wi-label-base` gesetzt;
		// `new` gilt nur, wenn das Feld davon abweicht. Dieselbe Regel wie im Panel und im Mini.
		document.addEventListener( 'input', function ( ev ) {
			var field = ev.target;
			if ( ! field || ! field.type || 'email' !== field.type ) { return; }
			var form = field.form;
			if ( ! form || ! form.classList || ! form.classList.contains( 'wi-connect-card__form' ) ) { return; }
			var slot = document.getElementById( 'wi-agent-connect-card-slot' );
			if ( ! slot || ! slot.contains( form ) ) { return; }
			wiSyncConnectLabel( form );
		}, true );
		// A3b (Tobias 2026-11-23): der Pflicht-Haken traegt den Stern, der Knopf bleibt grau, bis
		// er sitzt. Der Server entscheidet weiter die Pflicht; das Skript nimmt nur den toten
		// Klick weg. Ohne JavaScript bleibt der Knopf offen und der Satz kommt wie bisher.
		document.addEventListener( 'change', function ( ev ) {
			var box = ev.target;
			if ( ! box || 'checkbox' !== box.type ) { return; }
			var form = box.form;
			if ( ! form || ! form.classList || ! form.classList.contains( 'wi-connect-card__form' ) ) { return; }
			var slot = document.getElementById( 'wi-agent-connect-card-slot' );
			if ( ! slot || ! slot.contains( form ) ) { return; }
			wiSyncConnectConsent( form );
		}, true );
		wiSyncConnectConsent();
	}

	// Ein Pflicht-Haken, ein Knopf, ein Hinweis. Karte und Mini binden je ihre eigene Karte
	// (OPTIN-43), die Regel ist dieselbe: `data-wi-required="1"` am Kaestchen, sonst nichts.
	function wiSyncConnectConsent( form ) {
		var slot = document.getElementById( 'wi-agent-connect-card-slot' );
		if ( ! slot ) { return; }
		var forms = form ? [ form ] : slot.querySelectorAll( '.wi-connect-card__form' );
		Array.prototype.forEach.call( forms, function ( f ) {
			var reqs = f.querySelectorAll( 'input[data-wi-required="1"]' );
			if ( ! reqs.length ) { return; }
			var ready = true;
			Array.prototype.forEach.call( reqs, function ( r ) {
				if ( ! r.checked ) { ready = false; }
			} );
			var btn = f.querySelector( 'button[type="submit"]' );
			if ( btn ) { btn.disabled = ! ready; }
			var hint = f.querySelector( '[data-wi-req-hint]' );
			if ( hint ) { hint.hidden = !! ready; }
		} );
	}

	function wiSyncConnectLabel( form ) {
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

	// Die vierte Frage merken: sie steht als Blase im Verlauf, geht aber nicht an den Relay.
	// Erst das Eintragen und Bestaetigen der Adresse loest sie aus (wiResumeHeldTurn,
	// wiOnConnected). Der Merker liegt tab-eigen in sessionStorage und faellt vor dem Senden weg.
	function wiHoldFreeTurn( message, flowChoice, flowStep, flowStrecke ) {
		wiSessionSetRaw( WI_HELD_TURN_KEY, JSON.stringify( {
			message: String( message ),
			at: Date.now(),
			flowChoice: flowChoice ? String( flowChoice ) : '',
			flowStep: flowStep ? String( flowStep ) : '',
			flowStrecke: flowStrecke ? String( flowStrecke ) : ''
		} ) );
		// 2f: das Signal in localStorage, damit ein zweiter Tab den Besitzer findet, auch wenn
		// dieser Tab inzwischen geschlossen ist.
		wiHeldSignalPublish( message );
		var ta = $( 'wi-agent-intent' );
		if ( ta ) { ta.value = ''; autoGrowIntent( ta ); syncWorkflowSteps(); }
		wiClearPendingFiles();
		upsertUserPreviewMessage( message, message );
		wiShowFreeHold();
		setStatus( '' );
	}

	// 2f (Tobias 2026-11-20): die vierte Frage ueber den Tab-Wechsel.
	//
	// Der Klick in der Bestaetigungsmail oeffnet einen zweiten Tab, meist im Mailprogramm. Die
	// gemerkte vierte Frage liegt aber in `sessionStorage` des Tabs, in dem sie getippt wurde
	// (`WI_HELD_TURN_KEY`). Der zweite Tab hat sie nicht und zeigt nur den Verlauf. Deshalb eine
	// Bruecke zwischen den Tabs derselben Seite: BroadcastChannel, Rueckfall localStorage-Ereignis.
	//
	// Der Tab MIT der Frage ist der Besitzer: auf `claim` antwortet er mit `owner` und schickt die
	// Frage. Ein Tab OHNE Frage fragt nach, wartet 1,5 s und zeigt danach die Zeile mit dem Weg
	// zurueck. Antwortet niemand (erster Tab zu, Neustart, Handy), liest er den Turn-Log vom
	// Server und schickt die letzte Frage ohne Antwort. Kein Doppelversand: der Merker `gesendet`
	// steht VOR dem Senden, tab-uebergreifend in localStorage.
	//
	// Der Riegel ist die gemerkte Frage selbst: solange keine vierte Frage wartet, steht kein
	// Signal in localStorage und die Bruecke tut nichts. Damit ist sie nur im Opt-in-Fall aktiv
	// und nie beim gewoehnlichen Aufbau der Assistenten-Seite.
	var WI_BRIDGE_NAME = 'wi-agent-held-turn';
	var WI_BRIDGE_CLAIM_MS = 1500;
	var WI_HELD_SIGNAL_KEY = 'wiAgentHeldTurnSignal_u' + ( cfg.userId || 0 );
	var WI_HELD_SENT_KEY = 'wiAgentHeldTurnSent_u' + ( cfg.userId || 0 );
	var WI_HELD_SENT_TAB_KEY = 'wiAgentHeldTurnSentTab_u' + ( cfg.userId || 0 );
	// So lange nach dem Senden zeigt ein ANDERER Tab die Zeile "weiter im ersten Tab". Kurz
	// gehalten: die Landung aus der Mail folgt dem Senden in Sekunden, ein spaeter geoeffneter
	// zweiter Tab soll die Zeile nicht mehr sehen.
	var WI_HELD_SENT_LINE_MS = 120000;
	var WI_BRIDGE_MSG_KEY = 'wiAgentHeldTurnMsg_u' + ( cfg.userId || 0 );
	var WI_HELD_BRIDGE_TTL_MS = 2 * 60 * 60 * 1000;
	// OPTIN-47 (Tobias 2026-11-22): "Continue here" auf der Uebergabeseite schreibt diesen
	// Merker mit der Zeit des Klicks. Der ankommende Tab liest ihn beim Aufbau und wird damit
	// Besitzer der gehaltenen Frage. Nur ein frischer Merker zieht, und der Verbraucher nimmt
	// ihn beim Lesen weg: ein Neuladen loest ihn kein zweites Mal aus.
	var WI_TAKEOVER_KEY = 'wi-agent-takeover';
	var WI_TAKEOVER_FRESH_MS = 10000;
	// Steht, sobald ein anderer Tab per "Continue here" uebernommen hat. Der bisherige Besitzer
	// antwortet dann auf keinen Anspruch mehr und laesst seine Frage fallen.
	var wiHeldGivenUp = false;
	var wiBridgeTabId = 't' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 8 );
	var wiBridgeStarted = false;
	var wiBridgeChannel = null;
	var wiBridgeHandlers = [];
	var wiHeldOwnerSending = false;

	function wiLocalGetRaw( key ) {
		try { return window.localStorage.getItem( key ); } catch ( e ) { return null; }
	}
	function wiLocalSetRaw( key, val ) {
		try { window.localStorage.setItem( key, String( val ) ); } catch ( e ) {}
	}
	function wiLocalDropRaw( key ) {
		try { window.localStorage.removeItem( key ); } catch ( e ) {}
	}

	// Das Signal: "in diesem Browser wartet eine gemerkte vierte Frage". Es haelt auch, wenn der
	// Tab, der sie tippte, geschlossen wird. Nach zwei Stunden gilt es nicht mehr (derselbe
	// Zeitraum wie beim Ruecksprung-Merker der Bestaetigung).
	function wiHeldSignalPublish( message ) {
		var text = String( message || '' );
		if ( ! text ) { return; }
		wiLocalSetRaw( WI_HELD_SIGNAL_KEY, JSON.stringify( { message: text, at: Date.now() } ) );
	}
	function wiHeldSignalRead() {
		var raw = wiLocalGetRaw( WI_HELD_SIGNAL_KEY );
		if ( ! raw ) { return null; }
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e ) { data = null; }
		var at = ( data && data.at ) ? parseInt( data.at, 10 ) : 0;
		if ( ! data || ! data.message || ! at || ( Date.now() - at ) > WI_HELD_BRIDGE_TTL_MS ) {
			wiLocalDropRaw( WI_HELD_SIGNAL_KEY );
			return null;
		}
		return data;
	}
	function wiHeldSignalClear() {
		wiLocalDropRaw( WI_HELD_SIGNAL_KEY );
	}

	// Der Merker `gesendet`, tab-uebergreifend. Er steht, bevor gesendet wird, damit weder ein
	// zweiter Tab noch ein Neuladen dieselbe Frage ein zweites Mal schickt.
	function wiHeldWasSent( message ) {
		var raw = wiLocalGetRaw( WI_HELD_SENT_KEY );
		if ( ! raw ) { return false; }
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e ) { data = null; }
		var at = ( data && data.at ) ? parseInt( data.at, 10 ) : 0;
		if ( ! data || ! at || ( Date.now() - at ) > WI_HELD_BRIDGE_TTL_MS ) {
			wiLocalDropRaw( WI_HELD_SENT_KEY );
			return false;
		}
		return String( data.message || '' ) === String( message || '' );
	}
	function wiHeldMarkSent( message ) {
		var text = String( message || '' );
		if ( ! text ) { return; }
		wiLocalSetRaw( WI_HELD_SENT_KEY, JSON.stringify( { message: text, at: Date.now() } ) );
		// Tab-eigen: dieser Tab hat sie geschickt. Ein Neuladen hier soll keine Zeile zeigen,
		// die auf einen anderen Tab verweist.
		wiSessionSetRaw( WI_HELD_SENT_TAB_KEY, JSON.stringify( { message: text, at: Date.now() } ) );
		wiHeldSignalClear();
		wiBridgePost( { type: 'sent' } );
	}
	// Der tab-uebergreifende Merker, nur wenn er juenger als `ms` ist. null = keiner.
	function wiHeldSentRecord( ms ) {
		var raw = wiLocalGetRaw( WI_HELD_SENT_KEY );
		if ( ! raw ) { return null; }
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e ) { data = null; }
		var at = ( data && data.at ) ? parseInt( data.at, 10 ) : 0;
		if ( ! data || ! at || ( Date.now() - at ) > ms ) { return null; }
		return data;
	}
	function wiHeldSentByThisTab() {
		var raw = wiSessionGetRaw( WI_HELD_SENT_TAB_KEY );
		if ( ! raw ) { return false; }
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e ) { data = null; }
		var at = ( data && data.at ) ? parseInt( data.at, 10 ) : 0;
		return !! ( data && at && ( Date.now() - at ) <= WI_HELD_BRIDGE_TTL_MS );
	}

	// Die Bruecke selbst. Zwei Tabs derselben Seite, derselbe Name. Cfg.userId reist mit, damit
	// zwei angemeldete Admins in einem Browser sich nicht gegenseitig bedienen.
	function wiBridgeDispatch( msg ) {
		if ( ! msg || 'object' !== typeof msg ) { return; }
		if ( msg.from && msg.from === wiBridgeTabId ) { return; }
		if ( 'undefined' !== typeof msg.userId && ( parseInt( msg.userId, 10 ) || 0 ) !== ( parseInt( cfg.userId, 10 ) || 0 ) ) { return; }
		for ( var i = 0; i < wiBridgeHandlers.length; i++ ) {
			try { wiBridgeHandlers[ i ]( msg ); } catch ( e ) {}
		}
	}
	function wiBridgeStart() {
		if ( wiBridgeStarted ) { return; }
		wiBridgeStarted = true;
		if ( 'BroadcastChannel' in window ) {
			try { wiBridgeChannel = new window.BroadcastChannel( WI_BRIDGE_NAME ); } catch ( e ) { wiBridgeChannel = null; }
		}
		if ( wiBridgeChannel ) {
			wiBridgeChannel.onmessage = function ( ev ) { wiBridgeDispatch( ev && ev.data ); };
			return;
		}
		// Rueckfall ohne BroadcastChannel: ein localStorage-Ereignis, das jede andere Karte hoert.
		window.addEventListener( 'storage', function ( ev ) {
			if ( ! ev || WI_BRIDGE_MSG_KEY !== ev.key || ! ev.newValue ) { return; }
			var data = null;
			try { data = JSON.parse( ev.newValue ); } catch ( e ) { data = null; }
			wiBridgeDispatch( data );
		} );
	}
	function wiBridgePost( msg ) {
		var out = { from: wiBridgeTabId, userId: parseInt( cfg.userId, 10 ) || 0 };
		for ( var k in msg ) {
			if ( Object.prototype.hasOwnProperty.call( msg, k ) ) { out[ k ] = msg[ k ]; }
		}
		wiBridgeStart();
		if ( wiBridgeChannel ) {
			try { wiBridgeChannel.postMessage( out ); } catch ( e ) {}
			return;
		}
		try {
			window.localStorage.setItem( WI_BRIDGE_MSG_KEY, JSON.stringify( out ) );
			window.localStorage.removeItem( WI_BRIDGE_MSG_KEY );
		} catch ( e ) {}
	}
	function wiBridgeListen( handler ) {
		wiBridgeStart();
		wiBridgeHandlers.push( handler );
		return function () {
			var at = wiBridgeHandlers.indexOf( handler );
			if ( at >= 0 ) { wiBridgeHandlers.splice( at, 1 ); }
		};
	}

	// OPTIN-47 (Tobias 2026-11-22): der Weg von "Continue here" in den Besitz.
	//
	// Der Merker der Uebergabeseite sagt: dieser Tab hat gerade geklickt. Damit ist er der
	// Besitzer. Er liest die gehaltene Frage aus dem gemeinsamen Signal, weil der alte Tab sie
	// in seinem sessionStorage hatte und sie beim Abgeben fallen gelassen hat. Danach geht
	// genau der Weg, den jeder Besitzer geht: verbunden wird gesendet, sonst steht die Karte.
	function wiTakeoverConsume() {
		var raw = wiLocalGetRaw( WI_TAKEOVER_KEY );
		if ( ! raw ) { return false; }
		// Einmal gelesen heisst verbraucht: der Merker faellt hier weg, nicht erst nach dem
		// Senden. Ein Neuladen findet ihn nicht mehr.
		wiLocalDropRaw( WI_TAKEOVER_KEY );
		var data = null;
		try { data = JSON.parse( raw ); } catch ( e ) { data = null; }
		var at = ( data && data.at ) ? parseInt( data.at, 10 ) : 0;
		return !! ( at && ( Date.now() - at ) <= WI_TAKEOVER_FRESH_MS );
	}
	function wiHeldTakeoverStart() {
		var sig = wiHeldSignalRead();
		// Ohne gehaltene Frage gibt es nichts zu uebernehmen.
		if ( ! sig || ! sig.message ) { return; }
		// Die Frage gehoert ab jetzt diesem Tab. Der alte Tab hat sie beim Abgeben fallen
		// gelassen, deshalb liegt sie in genau einem Tab.
		wiSessionSetRaw( WI_HELD_TURN_KEY, JSON.stringify( { message: String( sig.message ), at: Date.now() } ) );
		wiResumeHeldTurn();
	}
	// Der bisherige Besitzer gibt ab: keine Antwort auf einen Anspruch mehr, und die Zeile
	// sagt, dass der Chat im anderen Tab weitergeht. Seine Frage faellt hier weg, damit ein
	// Neuladen dieses Tabs sie nicht ein zweites Mal schickt.
	function wiHeldTakeoverYield() {
		if ( wiHeldGivenUp || ! wiReadHeldTurn() ) { return; }
		wiHeldGivenUp = true;
		wiSessionDropRaw( WI_HELD_TURN_KEY );
		wiShowTabLine();
	}

	// Der Besitzer: er haelt die Frage in seinem sessionStorage.
	function wiHeldBridgeClaim( msg ) {
		if ( ! msg || 'claim' !== msg.type ) { return; }
		// Hat ein anderer Tab per "Continue here" uebernommen, gibt dieser hier nicht mehr ab.
		if ( wiHeldGivenUp ) { return; }
		var held = wiReadHeldTurn();
		if ( ! held ) { return; }
		wiBridgePost( { type: 'owner', to: msg.from } );
		wiHeldMarkSent( held.message );
		if ( 'verified' === cfg.agentState ) { wiHeldSendFromOwner(); return; }
		// Der Besitzer weiss vom Klick noch nichts: einmal den Stand fragen. wiOnConnected()
		// setzt auf `verified` und schickt die gemerkte Frage ueber denselben Weg wie bisher.
		wiConnectStatusTick();
	}
	function wiHeldSendFromOwner() {
		if ( wiHeldOwnerSending ) { return; }
		wiHeldOwnerSending = true;
		wiSendHeldTurn();
	}

	// Der neue Tab: kein Merker in diesem Tab. Er fragt nach dem Besitzer.
	function wiHeldBridgeMaybeClaim() {
		wiBridgeStart();
		wiBridgeListen( wiHeldBridgeClaim );
		var own = wiReadHeldTurn();
		if ( own ) { wiHeldSignalPublish( own.message ); return; }
		// Dieser Tab hat die Frage selbst geschickt (Neuladen nach dem Senden): keine Zeile,
		// die auf einen anderen Tab verweist.
		if ( wiHeldSentByThisTab() ) { return; }
		// OPTIN-47: kam dieser Tab ueber "Continue here", ist er der Besitzer. Der Merker ist
		// dabei verbraucht, damit ein Neuladen ihn nicht ein zweites Mal ausloest.
		if ( wiTakeoverConsume() ) { wiHeldTakeoverStart(); return; }
		// Ein ANDERER Tab hat sie gerade geschickt, waehrend diese Seite aufgebaut wurde (der
		// Besitzer erfaehrt es ueber das Zeichen der Konto-Seite und sendet vor unserem
		// Anspruch). Dann ist die Frage unterwegs, und hier steht die Zeile.
		if ( 'verified' === cfg.agentState && wiHeldSentRecord( WI_HELD_SENT_LINE_MS ) ) {
			wiShowTabLine();
			return;
		}
		var sig = wiHeldSignalRead();
		if ( ! sig ) { return; }
		// Senden kann nur eine verbundene Seite. Vor der Bestaetigung sagt das Signal nur, dass
		// im Besitzer-Tab eine Frage wartet; sie geht nach dem Klick dort raus.
		if ( 'verified' !== cfg.agentState ) { return; }
		if ( wiHeldWasSent( sig.message ) ) { wiShowTabLine(); return; }
		wiHeldClaimAndWait();
	}
	function wiHeldClaimAndWait() {
		var answered = false;
		var off = wiBridgeListen( function ( msg ) {
			if ( ! msg || msg.to !== wiBridgeTabId ) { return; }
			if ( 'owner' === msg.type || 'sent' === msg.type ) { answered = true; }
		} );
		wiBridgePost( { type: 'claim' } );
		window.setTimeout( function () {
			off();
			if ( answered ) { wiShowTabLine(); return; }
			wiHeldSendFromLog();
		}, WI_BRIDGE_CLAIM_MS );
	}

	// Die letzte Frage im Verlauf, auf die keine Antwort folgt. '' = es ist nichts offen.
	function wiHeldLastUnansweredText() {
		if ( ! threadLog.length ) { return ''; }
		var lastUser = -1;
		for ( var i = threadLog.length - 1; i >= 0; i-- ) {
			var entry = threadLog[ i ];
			if ( entry && 'user' === entry.role && entry.text ) { lastUser = i; break; }
		}
		if ( lastUser < 0 ) { return ''; }
		for ( var j = lastUser + 1; j < threadLog.length; j++ ) {
			var after = threadLog[ j ];
			if ( after && 'agent' === after.role ) { return ''; }
		}
		return String( threadLog[ lastUser ].text || '' );
	}
	// Rueckfall ohne Besitzer: der Verlauf kommt vom Server. Also warten, bis der Aufbau des
	// Verlaufs durch ist, dann die letzte offene Frage schicken und die Antwort hier zeigen.
	function wiHeldSendFromLog() {
		var tries = 0;
		var attempt = function () {
			tries++;
			if ( wiSessionRestorePending || ! sessionHydrated ) {
				if ( tries < 20 ) { window.setTimeout( attempt, 250 ); } else { wiShowTabLine(); }
				return;
			}
			var text = wiHeldLastUnansweredText();
			if ( ! text || wiHeldWasSent( text ) ) { wiShowTabLine(); return; }
			wiHeldMarkSent( text );
			wiEnsureHeldBubble( text );
			window.setTimeout( function () {
				doChatTurn( text, { skipEcho: true } );
			}, 0 );
		};
		attempt();
	}

	// Die Zeile mit dem Weg zurueck. Sie sitzt im selben Slot wie die Zeile der vierten Frage,
	// ueber dem Feld. Ein leerer Verlauf bleibt nie stehen: die Zeile ist immer da, wenn dieser
	// Tab die Frage nicht selbst beantwortet.
	function wiShowTabLine() {
		var slot = $( 'wi-agent-connect-card-slot' );
		if ( ! slot ) { return; }
		var line = slot.querySelector( '.wi-agent-tab-line' );
		if ( ! line ) {
			line = document.createElement( 'p' );
			line.className = 'wi-agent-free-line wi-agent-tab-line';
			line.appendChild( document.createTextNode( wiTabLineText() ) );
			slot.insertBefore( line, slot.firstChild );
		}
		slot.hidden = false;
		wiSyncConnectHead();
		// §5.9: der Slot ist jetzt offen, die Zeile statt nichts faellt mit ihm weg.
		wiSyncConnectPrompt();
		var empty = $( 'wi-agent-empty' );
		if ( empty ) { empty.classList.add( 'is-hidden' ); }
		if ( typeof scrollAgentStreamToElement === 'function' ) {
			scrollAgentStreamToElement( line );
		}
	}
	// Wortlaut von Tobias (2026-11-20). Quelle ist Englisch, die Uebersetzung kommt aus der
	// Sprachdatei; der Ersatztext hier ist derselbe msgid, nie eine zweite Fassung.
	function wiTabLineText() {
		return ( cfg.i18n && cfg.i18n.tabLineText ) ? String( cfg.i18n.tabLineText ) : 'Nothing lost, your chat and question four wait in the first tab.';
	}

	// Die gemerkte Frage lesen. null = keine gemerkt (oder der Eintrag ist unlesbar).
	function wiReadHeldTurn() {
		var raw = wiSessionGetRaw( WI_HELD_TURN_KEY );
		if ( ! raw ) { return null; }
		try {
			var data = JSON.parse( raw );
			return ( data && data.message ) ? data : null;
		} catch ( e ) { return null; }
	}

	// Kam die Seite mit einer gemerkten Frage zurueck (Neuladen, Klick in der Mail): ist die
	// Adresse bestaetigt, geht genau diese Frage raus. Steht die Verbindung noch, bleibt sie
	// gemerkt und die Zeile ueber der Karte sagt, was fehlt.
	function wiResumeHeldTurn() {
		var held = wiReadHeldTurn();
		if ( ! held ) { return; }
		// 2f: auch nach einem Neuladen ist dieser Tab der Besitzer. Das Signal sagt es den
		// anderen Tabs.
		wiHeldSignalPublish( held.message );
		if ( 'verified' === cfg.agentState ) {
			wiSendHeldTurn();
			return;
		}
		wiShowFreeHold();
	}

	// Die gemerkte Frage senden. Der Merker faellt VOR dem Senden weg, damit ein zweiter Aufbau
	// dieselbe Frage nicht ein zweites Mal schickt.
	function wiSendHeldTurn() {
		var held = wiReadHeldTurn();
		if ( ! held || ! held.message ) { return; }
		// B3 (Tobias 2026-11-16): die Blase steht, bevor gesendet wird. Der Zug laeuft mit
		// skipEcho, damit die Frage nicht doppelt im Verlauf landet.
		wiEnsureHeldBubble( held.message );
		wiSessionDropRaw( WI_HELD_TURN_KEY );
		// 2f Punkt 3: der tab-uebergreifende Merker steht ebenfalls, bevor gesendet wird. Er
		// verhindert, dass ein zweiter Tab oder ein Neuladen dieselbe Frage noch einmal schickt.
		wiHeldMarkSent( held.message );
		if ( held.flowStep ) { wiChatFlowStep = String( held.flowStep ); }
		if ( held.flowStrecke ) { wiChatFlowStrecke = String( held.flowStrecke ); }
		var flowChoice = held.flowChoice ? String( held.flowChoice ) : '';
		window.setTimeout( function () {
			doChatTurn( String( held.message ), { skipEcho: true, flowChoice: flowChoice } );
		}, 0 );
	}

	// P2.11: once the panel first fills, drop one subtle in-chat hint pointing to the right sidebar
	// so hosts notice their webinar facts are being tracked there. Shown at most once per session.
	function maybeShowFactsSidebarHint() {
		if ( wiFactsHintShown ) { return; }
		var body = $( 'wi-agent-facts-body' );
		var hasFacts = body && ! body.querySelector( '.wi-agent-facts-empty' ) && body.textContent && body.textContent.replace( /\s+/g, '' ).length > 0;
		if ( ! hasFacts ) { return; }
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		wiFactsHintShown = true;
		var hint = document.createElement( 'p' );
		hint.className = 'wi-agent-facts-hint';
		// Conditional (#A1277): on a narrow window there IS no panel on the right — just the
		// button that slides it in. Pointing right would be a lie.
		hint.textContent = wiIsMobileAgent()
			? ( cfg.i18n.factsSidebarHintSmall || 'Everything I note about your webinar is behind “Dein Webinar” below ↘' )
			: ( cfg.i18n.factsSidebarHint || 'Everything I note about your webinar lives in the panel on the right →' );
		thread.appendChild( hint );
	}

	// Mobile Auto-Reveal (Tobias 2026-09-09, Handoff-E2E): die Fakten sind das Gold des Hosts.
	// Nach einer Uebergabe vom Frontend-Prompter sieht er auf dem schmalen Fenster die Sidebar
	// nicht — also faehrt das Drawer EINMAL kurz herein (3 s), geht dann zu, und der
	// "Dein Webinar"-Knopf oben pulsiert, bis er ihn selbst einmal geoeffnet hat. Nur mobil,
	// nur wenn wirklich Fakten da sind, nur einmal pro Sitzung (sessionStorage), nie bei
	// prefers-reduced-motion. Kein Auto-Reveal ueberdeckt das Eingabefeld dauerhaft — es geht
	// von selbst wieder zu, bevor der Host tippt.
	function wiFactsRevealStorageKey() {
		return 'wiAgentFactsReveal_v1_u' + ( cfg.userId || 0 );
	}
	function maybeAutoRevealFactsDrawer() {
		if ( ! wiIsMobileAgent() ) { return; }
		var body = $( 'wi-agent-facts-body' );
		var hasFacts = body && ! body.querySelector( '.wi-agent-facts-empty' )
			&& body.textContent && body.textContent.replace( /\s+/g, '' ).length > 0;
		if ( ! hasFacts ) { return; }
		if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) { return; }
		try {
			if ( sessionStorage.getItem( wiFactsRevealStorageKey() ) ) { return; }
			sessionStorage.setItem( wiFactsRevealStorageKey(), '1' );
		} catch ( e ) {
			return;
		}
		// Puls erst AN, wenn der Host den Knopf noch nie selbst benutzt hat (er kennt ihn nicht).
		// Der Toggle entsteht erst in wiInitFactsDrawer() — das laeuft spaeter als dieser
		// Restore-Hook. Deshalb wird die Hint-Klasse erst gesetzt, sobald das Drawer wieder
		// zu ist; bis dahin existiert der Knopf sicher.
		wiToggleFactsDrawer( true );
		setTimeout( function () {
			wiToggleFactsDrawer( false );
			var toggle = $( 'wi-agent-facts-toggle' );
			if ( ! toggle ) { return; }
			toggle.classList.add( 'wi-agent-facts-toggle--hint' );
			toggle.addEventListener( 'click', function once() {
				toggle.classList.remove( 'wi-agent-facts-toggle--hint' );
				toggle.removeEventListener( 'click', once );
			} );
		}, 3000 );
	}

	// #0f: the "Quote in chat" button (P3.13) only ever appears while text is selected, so a host
	// who never tries selecting a reply would never learn it exists. Drop one subtle hint the first
	// time an agent reply is on screen — persisted per user in localStorage, never shown again after.
	function wiQuoteHintStorageKey() {
		return 'wiAgentQuoteHint_v1_u' + ( cfg.userId || 0 );
	}
	function wiMaybeShowQuoteHint() {
		if ( wiQuoteHintShown ) { return; }
		var thread = $( 'wi-agent-thread' );
		if ( ! thread || ! thread.querySelector( '.wi-agent-msg--agent' ) ) { return; }
		wiQuoteHintShown = true;
		try {
			if ( localStorage.getItem( wiQuoteHintStorageKey() ) ) { return; }
			localStorage.setItem( wiQuoteHintStorageKey(), '1' );
		} catch ( e ) {
			return; // private mode / quota: skip rather than nag on every visit
		}
		var hint = document.createElement( 'p' );
		hint.className = 'wi-agent-quote-hint';
		hint.textContent = cfg.i18n.quoteHint || 'Tip: select text in a reply to quote it in the chat.';
		thread.appendChild( hint );
	}

	function buildChatMessageNode( role, text, draftText, turnIndex ) {
		// Ein WordPress-Rohsatz gehoert in keine Blase (§11u Befund 1), weder aus einem frischen
		// Fehler noch aus einem alten gespeicherten Turn. Der Text im Verlauf bleibt unangetastet,
		// hier wird nur gezeichnet.
		if ( role !== 'user' && wiLooksLikeRawSentence( text ) ) {
			text = cfg.i18n.applyRetry || 'That didn’t go through. Let’s try that again.';
		}
		var savedDraft = ( draftText != null && draftText !== '' ) ? draftText : text;
		var entry = document.createElement( 'div' );
		entry.className = 'wi-agent-msg wi-agent-msg--' + role;
		if ( role === 'user' ) {
			var row = document.createElement( 'div' );
			row.className = 'wi-agent-user-row';
			var editBtn = document.createElement( 'button' );
			editBtn.type = 'button';
			editBtn.className = 'wi-agent-bubble-edit button-link';
			editBtn.setAttribute( 'aria-label', cfg.i18n.chatEditIntent || 'Edit in the box below' );
			editBtn.title = cfg.i18n.chatEditIntent || 'Edit in the box below';
			var editIcon = document.createElement( 'span' );
			editIcon.className = 'dashicons dashicons-edit';
			editIcon.setAttribute( 'aria-hidden', 'true' );
			editBtn.appendChild( editIcon );
			var draft = savedDraft;
			editBtn.addEventListener( 'click', function () {
				var ta = $( 'wi-agent-intent' );
				if ( ! ta ) {
					return;
				}
				// #A1290: editing a message cancels any in-flight plan and steps back to that
				// message — only the updated version stays (no duplicate turns). The new text
				// then produces a fresh turn in its place, so the draft cart reflects the update.
				if ( previewInFlight && previewAbortCtrl ) {
					try { previewAbortCtrl.abort(); } catch ( e ) {}
					// FIX #sendhang: release through the one helper so the stamp is cleared too.
					wiReleaseChatTurn( null );
					wiSyncBusyState();
				}
				var tgt = ( typeof turnIndex === 'number' ) ? threadLog[ turnIndex ] : null;
				if ( tgt && 'user' === tgt.role && ( tgt.draftText === draft || tgt.text === text ) ) {
					threadLog = threadLog.slice( 0, turnIndex );
					var wasRestoring = sessionRestoring;
					sessionRestoring = true;
					rebuildThreadFromLog();
					restorePlanTurnSnapshot( findLastPlanSnapshotInLog() );
					sessionRestoring = wasRestoring;
					flushSaveSession();
				}
				ta.value = draft;
				invalidatePlanAfterEdit();
				syncWorkflowSteps();
				ta.focus();
			} );
			var bubble = document.createElement( 'div' );
			bubble.className = 'wi-agent-bubble';
			bubble.textContent = text;
			row.appendChild( editBtn );
			row.appendChild( bubble );
			entry.appendChild( row );
		} else {
			var label = document.createElement( 'span' );
			label.className = 'wi-agent-msg-label';
			label.textContent = cfg.i18n.chatAgent || 'Agent';
			entry.appendChild( label );
			appendFormattedAgentText( entry, text );
		}
		return entry;
	}

	// #A1425b: the model marks the ONE thing a host must confirm with "**like this**"
	// (see WI_AGENT_CHAT_SYSTEM_PROMPT "WHAT NEEDS CONFIRMING MUST BE VISIBLE"). Turn that
	// narrow marker into <strong>; every other character stays a plain text node, so this
	// is not a general markdown parser and cannot inject HTML.
	// #Farben (2026-08-31): additionally turn "#RRGGBB" hex codes into a coloured bar (the hex
	// text ON the colour), so a proposed or applied colour is SEEABLE, not only readable.
	function wiHexContrast( hex ) {
		var r = parseInt( hex.slice( 0, 2 ), 16 );
		var g = parseInt( hex.slice( 2, 4 ), 16 );
		var b = parseInt( hex.slice( 4, 6 ), 16 );
		return ( 0.2126 * r + 0.7152 * g + 0.0722 * b ) > 140 ? '#1d2327' : '#ffffff';
	}
	function wiHexSwatch( token ) {
		var hex = String( token || '' ).replace( '#', '' );
		var wrap = document.createElement( 'span' );
		wrap.className = 'wi-hex';
		wrap.style.backgroundColor = '#' + hex;
		wrap.style.color = wiHexContrast( hex );
		wrap.appendChild( document.createTextNode( token ) );
		return wrap;
	}
	// #Links (Nachtrag 2026-11-21, Gegenpruefung): EIN Helfer baut jeden Link im Studio-Chat.
	// Dieselbe Regel wie im Mini (feaLink): neuer Tab, kein window.opener, Text statt HTML.
	// Die zwei Tueren bleiben getrennte Dateien, ihr Verhalten ist gleich und wird von EINEM
	// gemeinsamen Fall geprueft (scripts/wi-agent-link-render-test.js).
	function wiAgentLink( href, label, className ) {
		var a = document.createElement( 'a' );
		a.className = className || 'wi-agent-link';
		a.href = String( href );
		a.target = '_blank';
		a.rel = 'noopener noreferrer';
		a.textContent = ( label != null && label !== '' ) ? String( label ) : String( href );
		return a;
	}
	function wiAgentLinkIsSafe( href ) {
		// #Links (Stufe 12, Gegenpruefung 2026-11-21): dieselbe Regel wie im Mini-Chat und wie
		// serverseitig in wi_agent_link_is_safe_url — https, eigene Installation oder die eine
		// Preis-Adresse. Die Liste kommt aus PHP (wiAgent.linkPrefixes). Ein fremder oder
		// unsicherer Treffer aus dem Modelltext bleibt Text, kein Klick.
		var url = String( href || '' );
		if ( url.indexOf( 'https://' ) !== 0 ) {
			return false;
		}
		if ( /[\s<>"']/.test( url ) ) {
			return false;
		}
		var prefixes = [];
		if ( typeof window !== 'undefined' && window.wiAgent && window.wiAgent.linkPrefixes && window.wiAgent.linkPrefixes.length ) {
			prefixes = window.wiAgent.linkPrefixes;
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
	function appendInlineFormattedLine( parent, line ) {
		// #Links (Nachtrag 2026-11-21): neben **fett** und #RRGGBB werden jetzt auch
		// [Text](url) und nackte http(s)-Adressen echte Links. Ein Satzzeichen direkt hinter
		// der Adresse gehoert zum Satz, nicht zur Adresse. Gleiche Regel wie feaAppendText im
		// Mini; die zwei Tueren sind getrennte Dateien mit gleichem Verhalten.
		var re = /\*\*([^*]+)\*\*|(^|[\s(:"'])#([0-9a-fA-F]{6})(?![0-9a-fA-F])|\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)|(https?:\/\/[^\s<>"']+)/g;
		var lastIndex = 0;
		var m;
		var any = false;
		while ( ( m = re.exec( line ) ) !== null ) {
			any = true;
			if ( m.index > lastIndex ) {
				parent.appendChild( document.createTextNode( line.slice( lastIndex, m.index ) ) );
			}
			if ( m[ 1 ] !== undefined ) {
				var strong = document.createElement( 'strong' );
				strong.appendChild( document.createTextNode( m[ 1 ] ) );
				parent.appendChild( strong );
			} else if ( m[ 5 ] !== undefined ) {
				if ( wiAgentLinkIsSafe( m[ 5 ] ) ) {
					parent.appendChild( wiAgentLink( m[ 5 ], m[ 4 ] ) );
				} else {
					parent.appendChild( document.createTextNode( m[ 0 ] ) );
				}
			} else if ( m[ 6 ] !== undefined ) {
				var href = m[ 6 ];
				var tail = '';
				while ( href.length > 1 && /[.,;:!?)\]]$/.test( href ) ) {
					tail = href.slice( -1 ) + tail;
					href = href.slice( 0, -1 );
				}
				if ( ! wiAgentLinkIsSafe( href ) ) {
					parent.appendChild( document.createTextNode( m[ 0 ] ) );
				} else {
					parent.appendChild( wiAgentLink( href ) );
					if ( tail !== '' ) {
						parent.appendChild( document.createTextNode( tail ) );
					}
				}
			} else {
				if ( m[ 2 ] ) {
					parent.appendChild( document.createTextNode( m[ 2 ] ) );
				}
				parent.appendChild( wiHexSwatch( '#' + m[ 3 ] ) );
			}
			lastIndex = re.lastIndex;
		}
		if ( ! any ) {
			parent.appendChild( document.createTextNode( line ) );
			return;
		}
		if ( lastIndex < line.length ) {
			parent.appendChild( document.createTextNode( line.slice( lastIndex ) ) );
		}
	}

	// P2.11: render agent replies with real paragraph breaks. Blank lines split paragraphs; single
	// newlines (list items, steps) become line breaks inside a paragraph. Text stays plain (no HTML
	// injection) — only <p>/<br> structure, plus the narrow **bold** -> <strong> marker above, is
	// added for readability.
	// #Bullets (2026-09-03): Assistenten-Listen ("- …"-Zeilen, auch "* …" / "• …") werden als
	// echte <ul>/<li> dargestellt statt als rohe Spiegelstriche — reine Darstellung, der Text
	// bleibt unangetastet. Funktioniert auch OHNE Leerzeile zwischen Überschrift und Liste.
	function appendFormattedAgentText( entry, text ) {
		// #A1283: the model sometimes double-escapes and the LITERAL characters
		// backslash+n reach us ("einsatzbereit:\\n\\nHeadline:"). Turn those back into
		// real breaks before anything else — otherwise the reader sees escape codes
		// instead of the paragraphs the text was written with.
		var norm = String( text == null ? '' : text )
			.replace( /\\([nrt"'\\])/g, function ( m, c ) {
				// Also \" and \' — not only \n. The model escapes more than line breaks,
				// and the reader was seeing \"wir zeigen im Webinar\" with the slashes.
				if ( 'n' === c || 'r' === c ) { return '\n'; }
				if ( 't' === c ) { return '\t'; }
				return c;
			} )
			.replace( /\r\n?/g, '\n' )
			.replace( /\n{3,}/g, '\n\n' );
		var lines = norm.split( '\n' );
		var bulletRe = /^ {0,3}(?:-|\*|•) (?!\s*$)(.*)$/;
		// EIN zeilenbasierter Durchlauf über den gesamten normalisierten Text: Leerzeile =
		// Absatzgrenze für normalen Text, "- …"-Zeilen werden zu <ul>/<li>. Der bisherige
		// Absatz-/<br>-Umbau für normalen Text bleibt dabei exakt erhalten.
		var p = null;      // offener <p>, null wenn keiner offen
		var pHasContent = false;
		var list = null;   // offene <ul>, null wenn keine offen
		var i, line, m;
		function closeP() {
			if ( p ) {
				entry.appendChild( p );
				p = null;
				pHasContent = false;
			}
		}
		function appendParaLine( line ) {
			if ( ! p ) {
				p = document.createElement( 'p' );
				p.className = 'wi-agent-msg-p';
				pHasContent = false;
			}
			if ( pHasContent ) {
				p.appendChild( document.createElement( 'br' ) );
			}
			appendInlineFormattedLine( p, line );
			pHasContent = true;
		}
		for ( i = 0; i < lines.length; i++ ) {
			line = lines[ i ];
			m = bulletRe.exec( line );
			if ( m ) {
				// Bullet-Zeile: den offenen Absatz zuerst beenden (auch OHNE Leerzeile davor),
				// dann die Liste aufbauen.
				closeP();
				if ( ! list ) {
					list = document.createElement( 'ul' );
					list.className = 'wi-agent-bullets';
					entry.appendChild( list );
				}
				var li = document.createElement( 'li' );
				appendInlineFormattedLine( li, m[ 1 ] );
				list.appendChild( li );
			} else if ( list && line.replace( /\s/g, '' ) === '' ) {
				// Leere Zeile im laufenden Bullet-Lauf: ignorieren, die Liste läuft weiter.
			} else if ( line.replace( /\s/g, '' ) === '' ) {
				// Leere Zeile außerhalb einer Liste: Absatzgrenze.
				closeP();
			} else {
				// Normale Textzeile: eine offene Liste beenden, dann normale Absatz-Verarbeitung.
				list = null;
				appendParaLine( line );
			}
		}
		closeP();
	}

	function findLastPreviewTurnStart() {
		var i = threadLog.length - 1;
		while ( i >= 0 ) {
			var e = threadLog[ i ];
			if ( e.kind === 'result' ) {
				return -1;
			}
			if ( e.kind === 'chat' && e.role === 'agent' ) {
				i--;
				continue;
			}
			if ( e.kind === 'chat' && e.role === 'user' ) {
				return i;
			}
			break;
		}
		return -1;
	}

	function shouldStartNewPreviewTurn() {
		if ( ! threadLog.length ) {
			return false;
		}
		var last = threadLog[ threadLog.length - 1 ];
		if ( last.kind === 'result' ) {
			return true;
		}
		if ( last.kind === 'chat' && last.role === 'agent' ) {
			return true;
		}
		return false;
	}

	function capturePlanTurnSnapshot() {
		return {
			planEnvelope: planEnvelope,
			lastPlan: lastPlan,
			draftCart: draftCart.slice(),
			clarifyState: {
				questions: ( clarifyState.questions || [] ).slice(),
				answers: Object.assign( {}, clarifyState.answers || {} ),
				index: clarifyState.index || 0,
				complete: !! clarifyState.complete
			},
			lastIntent: lastIntent,
			planNeedsRepreviewAfterVersion: planNeedsRepreviewAfterVersion,
			// #AT-2: carried the same way as lastIntent so editing back to an earlier turn cannot
			// leave the host permanently past the one-time date question (or bring it back a second
			// time within the same still-open turn).
			askedLiveDate: wiAskedLiveDate
		};
	}

	function attachPlanSnapshotToLastAgentEntry() {
		if ( ! threadLog.length ) {
			return;
		}
		var last = threadLog[ threadLog.length - 1 ];
		if ( last.kind === 'chat' && last.role === 'agent' ) {
			last.planSnapshot = capturePlanTurnSnapshot();
			scheduleSaveSession();
		}
	}

	function findLastPlanSnapshotInLog() {
		var j = threadLog.length - 1;
		while ( j >= 0 ) {
			var e = threadLog[ j ];
			if ( e.kind === 'chat' && e.role === 'agent' && e.planSnapshot ) {
				return e.planSnapshot;
			}
			j--;
		}
		return null;
	}

	function restorePlanTurnSnapshot( snapshot ) {
		if ( ! snapshot ) {
			lastPlan = null;
			planEnvelope = null;
			planNeedsRepreviewAfterVersion = false;
			lastIntent = '';
			wiAskedLiveDate = false; // #AT-2: same lifetime as lastIntent, see capturePlanTurnSnapshot
			draftCart = [];
			var planWrapEmpty = $( 'wi-agent-plan' );
			if ( planWrapEmpty ) {
				planWrapEmpty.innerHTML = '';
			}
			renderDraftCart();
			renderClarifyWizard( [] );
			syncWorkflowSteps();
			return;
		}
		planEnvelope = snapshot.planEnvelope || null;
		lastPlan = snapshot.lastPlan || null;
		planNeedsRepreviewAfterVersion = !! snapshot.planNeedsRepreviewAfterVersion;
		draftCart = Array.isArray( snapshot.draftCart ) ? snapshot.draftCart.slice() : [];
		normalizeDraftCartMailItems();
		lastIntent = snapshot.lastIntent || '';
		wiAskedLiveDate = !! snapshot.askedLiveDate; // #AT-2: same lifetime as lastIntent
		var savedClarify = snapshot.clarifyState || null;
		if ( planEnvelope ) {
			renderPlan( planEnvelope, { preserveClarify: true } );
		} else if ( lastPlan ) {
			renderPlan( { ok: true, data: lastPlan }, { preserveClarify: true } );
		} else {
			var planWrap = $( 'wi-agent-plan' );
			if ( planWrap ) {
				planWrap.innerHTML = '';
			}
		}
		if ( savedClarify && savedClarify.questions && savedClarify.questions.length ) {
			restoreClarifyFromSaved( savedClarify );
		} else {
			renderClarifyWizard( [] );
		}
		renderDraftCart();
		syncWorkflowSteps();
	}

	function rebuildThreadFromLog() {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) {
			return;
		}
		thread.innerHTML = '';
		threadLog.forEach( function ( entry, idx ) {
			if ( ! entry ) {
				return;
			}
			if ( entry.kind === 'chat' ) {
				thread.appendChild( buildChatMessageNode( entry.role, entry.text, entry.draftText, idx ) );
			} else if ( entry.kind === 'result' && entry.res ) {
				appendResultChatMessage( entry.res );
			}
		} );
		syncEmptyState();
		scrollAgentStreamToTurnStart();
		wiMaybeShowQuoteHint();
		// Die Fluss-Zeile liegt im Client, nicht im Verlauf: nach dem Neuaufbau zurueckholen
		// (Schritt 3, 28.11.2026).
		if ( window.WIFlow && window.WIFlow.hint ) { window.WIFlow.hint( thread ); }
		// Der Versions-Banner liegt AUSSERHALB des Threads (eigener Slot, Pruefer-Fund §NEU 1) und
		// ueberlebt diesen Neuaufbau — hier ist also nichts zu tun.
	}

	function upsertUserPreviewMessage( intent, draftText ) {
		if ( shouldStartNewPreviewTurn() || previewInFlight ) {
			appendChatMessage( 'user', intent, draftText );
			return;
		}
		var userIdx = findLastPreviewTurnStart();
		if ( userIdx < 0 ) {
			appendChatMessage( 'user', intent, draftText );
			return;
		}
		threadLog[ userIdx ] = { kind: 'chat', role: 'user', text: intent, draftText: draftText || intent };
		threadLog = threadLog.slice( 0, userIdx + 1 );
		var wasRestoring = sessionRestoring;
		sessionRestoring = true;
		rebuildThreadFromLog();
		sessionRestoring = wasRestoring;
		scheduleSaveSession();
	}

	function viewUrlForCampaign( data ) {
		if ( ! data ) {
			return '';
		}
		return data.view_url || data.lp_url || data.edit_url || '';
	}

	function appendExternalLink( parent, href, label ) {
		if ( ! parent || ! href || ! label ) {
			return;
		}
		var a = document.createElement( 'a' );
		a.href = href;
		a.target = '_blank';
		a.rel = 'noopener noreferrer';
		a.textContent = label;
		parent.appendChild( a );
	}

	// #A1218/#A1220/#A1221 After improve/create: short freestyle reply + links.
	function appendResultChatMessage( res ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) {
			return;
		}
		var improved = findImproveResult( res );
		var created = findCreateResult( res );
		var data = improved || created;
		var viewUrl = viewUrlForCampaign( data );
		if ( ! data ) {
			appendChatMessage( 'agent', resultSummaryText( res ) );
			return;
		}
		var entry = document.createElement( 'div' );
		entry.className = 'wi-agent-msg wi-agent-msg--agent';
		var label = document.createElement( 'span' );
		label.className = 'wi-agent-msg-label';
		label.textContent = cfg.i18n.chatAgent || 'Agent';
		entry.appendChild( label );
		// U: the create step carried `reused: true` since the dedupe guard was built and nobody read
		// it — its own doc comment says callers CAN tell when they care. A double-click reuses the
		// webinar just built, so "Webinar created" a second time sends the host looking for a second
		// webinar that does not exist. Mirror the sentence the improve path already has.
		var reusedCreate = !! ( created && created.reused && ! improved );
		// P126/P2: never open with "Webinar improved" when nothing actually moved.
		var leadTitle = ( data && data.unchanged )
			? ( cfg.i18n.unchangedTitle || 'Nothing to change on' )
			: ( improved
				? ( cfg.i18n.improvedTitle || 'Webinar improved' )
				: ( reusedCreate
					? ( cfg.i18n.reusedTitle || 'You already built this a moment ago' )
					: ( cfg.i18n.createdTitle || 'Webinar created' ) ) );
		entry.appendChild( document.createTextNode( leadTitle + ' ' ) );
		if ( viewUrl ) {
			appendExternalLink( entry, viewUrl, '#' + data.id );
		} else {
			entry.appendChild( document.createTextNode( '#' + data.id ) );
		}
		entry.appendChild( document.createTextNode( '. ' ) );
		if ( data && data.unchanged ) {
			// P126/P2: the host asked for something the campaign already had. Say that
			// plainly — an empty "Updated:" line or a made-up list would both be lies.
			entry.appendChild( document.createTextNode( ( cfg.i18n.nothingToChange || 'It already stood that way.' ) + ' ' ) );
		} else if ( reusedCreate ) {
			// U: say that no second webinar exists, so nobody goes hunting for it.
			entry.appendChild( document.createTextNode( ( cfg.i18n.reusedBody || 'Nothing new was created. This is the one you just built.' ) + ' ' ) );
		} else if ( improved && improved.improved && improved.improved.length ) {
			// #A1271 Plain host labels, never raw field keys — "Video" instead of "video:100ms".
			var okFields = ( 'function' === typeof humanizeUpdatedFields ) ? humanizeUpdatedFields( improved.improved, improved.improved_labels ) : [];
			if ( okFields.length ) {
				entry.appendChild( document.createTextNode( ( cfg.i18n.changedLabel || 'Updated' ) + ': ' + okFields.join( ', ' ) + '. ' ) );
			}
		}
		// AT-3: "Updated: Start time." names the intent, not the result. The kernel reads the
		// campaign back from the database after saving and returns the ACTUAL stored values —
		// say those plainly instead of letting the host assume the request landed unchanged.
		//
		// The read-back fields always carry the campaign's CURRENT schedule, not only what this
		// turn touched — so gate on the changed list, otherwise a title-only edit would end with
		// "Now stored in the webinar: 08-15-2026" and read like the date had just been set. After a
		// create there is no changed list and the whole schedule is new, so it always applies.
		var scheduleKeys = [ 'webinar_date', 'webinar_date_submit', 'webinar_start_time', 'webinar_start_time_submit', 'webinar_timezone', 'webinar_start_duration', 'auto_video_length', 'webinar_event_start_gmt', 'start_offset', 'start_time', 'start_timezone', 'duration_minutes' ];
		var changedKeys = ( improved && Array.isArray( improved.improved ) ) ? improved.improved : [];
		var touchedSchedule = ! improved || changedKeys.some( function ( key ) {
			return scheduleKeys.indexOf( String( key ) ) !== -1;
		} );
		var scheduleParts = [];
		if ( data.start_date_written ) {
			scheduleParts.push( String( data.start_date_written ) );
		}
		if ( data.start_time_written ) {
			var scheduleTime = String( data.start_time_written );
			if ( data.start_timezone_written ) {
				scheduleTime += ' (' + String( data.start_timezone_written ) + ')';
			}
			scheduleParts.push( scheduleTime );
		}
		if ( data.duration_written ) {
			scheduleParts.push( ( cfg.i18n.durationMinLabel || '%s min' ).replace( '%s', String( data.duration_written ) ) );
		}
		if ( touchedSchedule && scheduleParts.length ) {
			entry.appendChild( document.createTextNode( ( cfg.i18n.inWebinarNowLabel || 'Now stored in the webinar' ) + ': ' + scheduleParts.join( ', ' ) + '. ' ) );
		}
		if ( data.start_time_ambiguous ) {
			var ambiguousMsg = cfg.i18n.timeAmbiguousLabel || 'The time you mentioned was ambiguous, so it was not saved.';
			if ( data.start_time_ambiguous_raw ) {
				ambiguousMsg += ' ' + ( cfg.i18n.timeAmbiguousRawLabel || 'You said: “%s”.' ).replace( '%s', String( data.start_time_ambiguous_raw ) );
			}
			entry.appendChild( document.createTextNode( ambiguousMsg + ' ' ) );
		}
		// #E3b (Tobias 2026-11-07): the kernel already knows where the changed fact shows and
		// whether the host's texts were left alone. This card dropped both, so a date change read
		// "Updated: Date." while the thank-you page kept the old date. One line, then the offer as
		// a chip instead of a paragraph.
		if ( data && data.affected_places_line ) {
			entry.appendChild( document.createTextNode( ' ' + String( data.affected_places_line ) ) );
		}
		if ( data && data.copy_notice ) {
			entry.appendChild( document.createTextNode( ' ' + String( data.copy_notice ) ) );
		}
		if ( data && ( data.copy_kept || data.copy_notice ) ) {
			var rewriteChip = document.createElement( 'button' );
			rewriteChip.type = 'button';
			rewriteChip.className = 'button wi-agent-fact-chip';
			rewriteChip.textContent = cfg.i18n.rewriteTextsChip || 'Re-write the texts';
			rewriteChip.addEventListener( 'click', function () {
				if ( rewriteChip.disabled ) { return; }
				rewriteChip.disabled = true;
				doChatTurn( rewriteChip.textContent );
			} );
			entry.appendChild( document.createTextNode( ' ' ) );
			entry.appendChild( rewriteChip );
		}
		// #0e: "Webinar created" used to be the whole story even when a CTA the host had just
		// agreed on never reached the campaign. The kernel now reads the campaign back from the
		// database (verified.missing lists only things this build actually asked for and did not
		// get), so say plainly what did NOT land instead of letting it pass as done.
		var missing = ( data && data.verified && Array.isArray( data.verified.missing ) ) ? data.verified.missing : [];
		if ( missing.length ) {
			// #0i Regel 2: an unmapped requested key is dropped, never shown as its raw name.
			var missingLabels = missing.map( function ( key ) {
				if ( 'cta' === key ) { return cfg.i18n.fieldCtaLabel || 'Offer / CTA'; }
				if ( 'cta_timing' === key ) { return cfg.i18n.fieldCtaTiming || 'Offer timing'; }
				if ( 'mail_cta' === key ) { return cfg.i18n.fieldMailCta || 'Reminder mail link'; }
				return '';
			} ).filter( function ( label ) { return !! label; } );
			if ( missingLabels.length ) {
				entry.appendChild( document.createTextNode( ( cfg.i18n.notAppliedLabel || 'Not applied yet' ) + ': ' + missingLabels.join( ', ' ) + '. ' ) );
			}
		}
		// Deep-Flow finding 1: page-review / step navigation (Registration / Thank-you / Room / Settings)
		// lives ONLY in the pinned action bar below. Do not repeat those links inline in the message —
		// the bare "#id" reference above is enough here.
		thread.appendChild( entry );
		syncEmptyState();
		scrollAgentStreamToElement( entry, 'start' );
		wiMaybeShowQuoteHint();
		logThreadEntry( { kind: 'result', res: res } );
	}

	function planSummaryText( plan ) {
		if ( ! plan || ! plan.ok || ! plan.data ) {
			if ( plan && ! plan.ok && plan.error ) {
				return String( plan.error );
			}
			return cfg.i18n.noSteps;
		}
		var notes = plan.data.notes || [];
		var steps = plan.data.steps || [];
		var hasWrite = steps.some( function ( step ) {
			return step && ( step.scope === 'content' || step.scope === 'control' );
		} );
		if ( ! hasWrite && notes.length ) {
			return notes.join( ' ' );
		}
		if ( ! steps.length ) {
			return notes.length ? notes.join( ' ' ) : cfg.i18n.noSteps;
		}
		var labels = steps.map( function ( step ) {
			return step.label || step.tool;
		} );
		var text = ( cfg.i18n.chatPlanPrefix || 'Plan' ) + ': ' + labels.join( ', ' ) + '.';
		if ( plan.data.needs_confirm ) {
			text += ' ' + cfg.i18n.confirmMsg;
		}
		return text;
	}

	function resultSummaryText( res ) {
		var created = findCreateResult( res );
		var improved = findImproveResult( res );
		if ( improved ) {
			return ( cfg.i18n.improvedTitle || 'Webinar improved' ) + ' #' + improved.id + '.';
		}
		if ( created ) {
			// U: same honesty in the fallback summary as in the chat bubble above.
			if ( created.reused ) {
				return ( cfg.i18n.reusedTitle || 'You already built this a moment ago' ) + ': ' + ( created.title || '' ) + ' (#' + created.id + '). ' + ( cfg.i18n.reusedBody || 'Nothing new was created. This is the one you just built.' );
			}
			return ( cfg.i18n.createdTitle || 'Webinar created' ) + ': ' + ( created.title || '' ) + ' (#' + created.id + ').';
		}
		// #A1306 (0z5): reached only when a build produced NO campaign. It used to close on raw tool
		// names ("wi_create_webinar: failed") or the literal "Details (JSON)" — right after the agent
		// had written "your webinar is built", so the host believed it worked (measured 2026-07-29:
		// three repeats of "give me my registration link"). Say the one honest sentence first; the
		// step lines stay behind it for support, never as the whole answer.
		// #A1355: a plan that never contained a create step did not fail to BUILD — it failed to
		// change something that already exists. Saying "no webinar was created" there names a
		// different failure than the one the host just hit, and "say build it" sends them the wrong
		// way. Decide from the steps that actually ran, so the sentence matches the request.
		var wasBuild = true;
		if ( res && res.data && Array.isArray( res.data.results ) && res.data.results.length ) {
			wasBuild = res.data.results.some( function ( step ) {
				return step && 'wi_create_webinar' === step.tool;
			} );
		}
		var text = wasBuild
			? ( cfg.i18n.nothingBuilt || 'No webinar was created. Nothing has been saved yet.' )
			: ( cfg.i18n.nothingChanged || 'Nothing was changed. Your webinar is exactly as it was.' );
		// Der Grund kommt vom Server und darf kein Rohsatz sein (§11u Befund 1): dann bleibt der
		// Satz ohne "Reason:" stehen, statt einen WordPress-Text anzuhängen.
		var reason = ( res && ! res.ok && res.error && ! wiLooksLikeRawSentence( res.error ) ) ? String( res.error ) : '';
		if ( reason ) {
			text += ' ' + ( cfg.i18n.nothingBuiltReason || 'Reason: %s' ).replace( '%s', reason );
		}
		var lines = stepSummaryLines( res );
		if ( lines.length ) {
			text += ' (' + lines.join( '; ' ) + ')';
		}
		return text + ' ' + ( wasBuild
			? ( cfg.i18n.nothingBuiltRetry || 'Say “build it” and I will try again.' )
			: ( cfg.i18n.nothingChangedRetry || 'Tell me what to change and I will try again.' ) );
	}

	function scrollConsentUnlockIntoView() {
		var unlock = $( 'wi-agent-consent-unlock' );
		if ( unlock && ! unlock.hidden ) {
			unlock.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
		}
	}

	function webinarListRequiredForIntent() {
		return selectedWebinarId() > 0 || effectiveSessionWebinarId() > 0;
	}

	function hasConsentUi() {
		// Tobias 2026-11-09: hier stand die Sperre vor dem Assistenten. Sie hat seit dem 29.08.
		// serverseitig nichts mehr verhindert (wi_agent_require_learn_consent() gibt true), und
		// mit dem entfernten Unlock-Kasten haette sie einen Gastgeber mit abgeschaltetem Lernen
		// still ausgesperrt: Haekchen aus, Senden blockiert, keine Stelle zum Wiedereinschalten.
		// Der Lern-Schalter bleibt eine Einstellung, kein Tor. Was er steuert, ist die
		// Telemetrie (cfg.learnEnabled) und was der Server annimmt (wi_agent_learn_emit).
		return true;
	}

	function syncConsentLock() {
		var shell = document.querySelector( '.wi-agent-shell' );
		var on = hasConsentUi();
		cfg.consentGiven = on;
		if ( shell ) {
			shell.classList.toggle( 'wi-agent-shell--locked', ! on );
		}
		syncConsentChrome();
		syncWorkflowSteps();
	}

	function ensureConsent() {
		if ( hasConsentUi() ) {
			return Promise.resolve( true );
		}
		var box = $( 'wi-agent-learn-consent' );
		if ( ! box || ! box.checked ) {
			setStatus( cfg.i18n.consentRequired || cfg.i18n.error );
			scrollConsentUnlockIntoView();
			syncConsentLock();
			return Promise.resolve( false );
		}
		return api( '/consent', 'POST', { accept: true } ).then( function () {
			syncConsentLock();
			return true;
		} ).catch( function ( err ) {
			setStatus( wiFriendlyErrorText( err ) );
			return false;
		} );
	}

	function selectedWebinarId() {
		var sel = $( 'wi-agent-target' );
		if ( ! sel || ! sel.value ) {
			return 0;
		}
		var opt = sel.options[ sel.selectedIndex ];
		if ( opt && opt.disabled ) {
			return 0;
		}
		var id = parseInt( sel.value, 10 );
		return id > 0 ? id : 0;
	}

	// Mirror PHP WI_Capability_Kernel::extract_webinar_id (Nummer N / webinar #N / #N).
	function intentNamesWebinarId( text ) {
		var s = String( text || '' );
		var m = s.match( /\b(?:webinar|campaign|kampagne)s?\s*(?:nummer|number|nr\.?|#)?\s*(\d{1,10})\b/i );
		if ( m ) {
			return parseInt( m[ 1 ], 10 ) || 0;
		}
		m = s.match( /\b(?:nummer|number|nr\.?)\s*(\d{1,10})\b/i );
		if ( m ) {
			return parseInt( m[ 1 ], 10 ) || 0;
		}
		m = s.match( /#(\d{1,10})\b/ );
		return m ? ( parseInt( m[ 1 ], 10 ) || 0 ) : 0;
	}

	// E2 (Tobias 2026-11-09): die fünf Quellen der Startkarte. Jeder Knopf tut genau das, was
	// er verspricht — und nur Dinge, die der Agent wirklich kann:
	//   File          öffnet die Dateiauswahl (Text, PDF, Office, Bild werden gelesen)
	//   Link          schreibt "https://" ins Feld; der Agent öffnet die Adresse selbst
	//   Own page      listet die letzten 8 Seiten der Site, ein Klick schreibt die URL ins Feld
	//   Existing ...  öffnet die Webinar-Auswahl; der Agent liest die Kampagne als Beispiel
	//   Speak         startet die Diktierfunktion, die schon im Feld sitzt
	// Kein Knopf ist ein Platzhalter: fehlt eine Fähigkeit, fehlt der Knopf (siehe File im
	// Startbildschirm: dort heißt er "File im Agenten", weil er nur dorthin führt).
	function wiAppendToIntent( text ) {
		var ta = $( 'wi-agent-intent' );
		var add = String( text == null ? '' : text );
		if ( ! ta || ! add ) { return; }
		var v = ( ta.value || '' ).replace( /\s+$/, '' );
		ta.value = v ? ( v + ' ' + add ) : add;
		autoGrowIntent( ta );
		invalidatePlanAfterEdit();
		syncWorkflowSteps();
		scheduleSaveSession();
		try {
			ta.focus();
			ta.setSelectionRange( ta.value.length, ta.value.length );
		} catch ( e ) { /* ignore */ }
		// 20.11.2026 (Tobias): der Absenden-Pfeil haengt am `input`-Ereignis. Ein programmatisch
		// gefuelltes Feld feuert es nicht, also blieb der Pfeil versteckt. Hier steht er an der
		// einen Stelle, durch die Link und eigene Seite laufen.
		wiSyncSendBtn();
	}
	// Ohne Webinare gibt es nichts zu wählen: dann verschwindet "Existing webinar", statt eine
	// leere Liste zu öffnen. Gleiche Regel wie auf der Startseite (dort fehlt "Own page", wenn
	// die Site keine Seiten hat).
	function syncStartSources() {
		var past = $( 'wi-agent-src-past' );
		if ( ! past ) { return; }
		var sel = $( 'wi-agent-target' );
		var has = !! ( sel && sel.options && sel.options.length > 1 );
		past.hidden = ! has;
	}
	function initStartSources() {
		var fileBtn = $( 'wi-agent-src-file' );
		if ( fileBtn ) {
			fileBtn.addEventListener( 'click', function () {
				var input = $( 'wi-agent-upload-input' );
				if ( input ) { input.click(); }
			} );
		}
		var linkBtn = $( 'wi-agent-src-link' );
		if ( linkBtn ) {
			linkBtn.addEventListener( 'click', function () { wiAppendToIntent( 'https://' ); } );
		}
		var speakBtn = $( 'wi-agent-src-speak' );
		if ( speakBtn ) {
			speakBtn.addEventListener( 'click', function () {
				var mic = $( 'wi-agent-mic-go' );
				if ( mic ) { mic.click(); }
			} );
		}
		var pastBtn = $( 'wi-agent-src-past' );
		if ( pastBtn ) {
			pastBtn.addEventListener( 'click', function ( ev ) {
				// Wie die Pillen: sonst schliesst der Dokument-Klick aus initAgentPopovers den
				// Popover im selben Zug wieder.
				ev.stopPropagation();
				toggleAgentPopover( 'wi-agent-popover-target', pastBtn );
			} );
		}
		var pageBtn = $( 'wi-agent-src-page' );
		var pageBox = $( 'wi-agent-src-pages' );
		if ( pageBtn && pageBox ) {
			pageBtn.addEventListener( 'click', function () {
				var open = pageBox.hidden;
				pageBox.hidden = ! open;
				pageBtn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
			Array.prototype.forEach.call( pageBox.querySelectorAll( '.wi-agent-startcard__page' ), function ( item ) {
				item.addEventListener( 'click', function () {
					wiAppendToIntent( item.getAttribute( 'data-url' ) || '' );
					pageBox.hidden = true;
					pageBtn.setAttribute( 'aria-expanded', 'false' );
				} );
			} );
		}
		syncStartSources();
	}
	// P1.5: grow the chat input with its content (Perplexity/Claude style) so everything typed stays
	// visible without a manual resize handle. Caps at ~40vh, then scrolls internally.
	// Empty state: three ways INTO a conversation about the host's own webinar —
	// distinct from the example sparks, which only demo what is possible (#A1266).
	function renderEmptyOpeners() {
		var host = $( 'wi-agent-empty-openers' );
		if ( ! host || host.__wiBound ) { return; }
		host.__wiBound = true;
		var opts = [
			{ label: cfg.i18n.openerMaterial || 'I already have material', msg: cfg.i18n.openerMaterialMsg || '' },
			{ label: cfg.i18n.openerTopic || 'I know my topic', msg: cfg.i18n.openerTopicMsg || '' },
			{ label: cfg.i18n.openerBlank || 'I am starting from zero', msg: cfg.i18n.openerBlankMsg || '' }
		];
		opts.forEach( function ( o ) {
			if ( ! o.msg ) { return; }
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button wi-agent-opener';
			b.textContent = o.label;
			b.addEventListener( 'click', function () { doChatTurn( o.msg ); } );
			host.appendChild( b );
		} );
	}
	// B1 (Tobias 2026-10-05): Der "Schnellstart / Kurz und heute erledigt"-Block wurde ENTFERNT.
	// Er hatte nichts dahinter und drehte sich im Kreis mit den Fragen. Es gibt keinen
	// Shortcut-Knopf mehr; schnell wird es erst, wenn die Daten fertig sind.
	// Die frühere Funktion syncShortPath() und ihr Aufruf sind mit dem Block entfallen.
	function syncShortPath() {
		// absichtlich leer — der Block existiert nicht mehr. Bleibt als No-op stehen, damit
		// ein alter Aufruf an keiner Stelle einen ReferenceError wirft.
	}
	// "It feels stuck" — the conversation is tangled, the facts are not (#A1268).
	// Start a clean thread but carry everything the host already told us.
	function wiRestartKeepingFacts() {
		var had = wiFluidFacts && Object.keys( wiFluidFacts ).length;
		if ( ! had ) {
			setStatus( cfg.i18n.restartNoFacts || 'Nothing collected yet. Just start typing.' );
			return;
		}
		if ( ! window.confirm( cfg.i18n.restartConfirm || 'Start a fresh conversation and keep everything you already told me?' ) ) {
			return;
		}
		resetAgentSession( { skipConfirm: true, keepFacts: true } );
		setStatus( cfg.i18n.restartDone || 'Fresh start. I kept your facts on the right.' );
		var ta = $( 'wi-agent-intent' );
		if ( ta ) { ta.focus(); }
	}
	function wiRenderRestartLink() {
		var host = $( 'wi-agent-composer' );
		if ( ! host || host.__wiRestartBound ) { return; }
		host.__wiRestartBound = true;
		var wrap = document.createElement( 'p' );
		wrap.className = 'wi-agent-restart-hint';
		var a = document.createElement( 'button' );
		a.type = 'button';
		a.className = 'button-link wi-agent-restart-link';
		a.textContent = cfg.i18n.restartLink || 'Feels stuck? Start over with what I already know';
		a.addEventListener( 'click', wiRestartKeepingFacts );
		wrap.appendChild( a );
		host.appendChild( wrap );
		// (Tobias 2026-08-27: "Hier genau das Gegenteil von dem Ideen-Button und Zielbutton.
		// Diesen Link nur anzeigen, wenn man schon im Thema drin ist.") — the restart link only
		// makes sense once a conversation exists (there is something to restart); at the very
		// start of a fresh chat it is pointless noise, the exact opposite of Ideas/Ziel.
		wiSyncRestartLinkVisibility();
	}
	// Hidden until there is a conversation (see wiRenderRestartLink); shown once chat activity
	// exists and hidden again on a fresh reset. Tied to the same lifecycle as the pills.
	function wiSyncRestartLinkVisibility() {
		var host = $( 'wi-agent-composer' );
		if ( ! host ) { return; }
		var wrap = host.querySelector( '.wi-agent-restart-hint' );
		if ( ! wrap ) { return; }
		wrap.hidden = ! agentHasChatActivity();
	}
	// #A1269/#A1270 Each phrase in the lead points at the control it talks about — the
	// host cannot find "the dropdown", "a spark" or "Ideas" from the words alone.
	var WI_POINT_TARGETS = {
		target: 'wi-agent-target-pill',
		sparks: 'wi-agent-empty-chips',
		ideas: 'wi-agent-ideas-pill'
	};
	function wiBindDropdownHint() {
		var hints = document.querySelectorAll( '.wi-agent-dd-hint' );
		if ( ! hints || ! hints.length ) { return; }
		Array.prototype.forEach.call( hints, function ( hint ) {
			if ( hint.__wiBound ) { return; }
			var key = hint.getAttribute( 'data-point' ) || 'target';
			var el  = $( WI_POINT_TARGETS[ key ] || WI_POINT_TARGETS.target );
			if ( ! el ) { return; }
			hint.__wiBound = true;
			var on = function () { el.classList.add( 'is-pointed' ); };
			var off = function () { el.classList.remove( 'is-pointed' ); };
			hint.addEventListener( 'mouseenter', on );
			hint.addEventListener( 'mouseleave', off );
			hint.addEventListener( 'focus', on );
			hint.addEventListener( 'blur', off );
		} );
	}
	function wiSyncSendBtn() {
		var btn = $( 'wi-agent-send' );
		var ta = $( 'wi-agent-intent' );
		if ( ! btn || ! ta ) { return; }
		// Sperre (Tobias 2026-11-09): solange der Verbinden-Hinweis steht, bleibt der Senden-
		// Knopf aus, auch wenn der Turn-Zustand ihn gerade freigeben will.
		if ( wiVersionBlocking ) { btn.disabled = true; return; }
		// #busy (Prüfer): the input listener calls this on every keystroke; while a turn/build runs,
		// the busy state owns the button, so typing must not light the arrow back up.
		if ( wiAgentBusy() ) { btn.disabled = true; return; }
		// #E-006 (2026-07-29): "Pfeil erst sichtbar, wenn etwas eingegeben wurde" (Tobias)
		// — sending empty gives nothing, so the arrow only appears once the field holds
		// something to send, not merely greyed-out the whole time.
		var hasText = !! ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
		btn.disabled = ! hasText;
		btn.hidden = ! hasText;
	}
	function autoGrowIntent( ta ) {
		ta = ta || $( 'wi-agent-intent' );
		if ( ! ta ) { return; }
		ta.style.height = 'auto';
		var max = Math.max( 160, Math.round( window.innerHeight * 0.4 ) );
		var next = Math.min( ta.scrollHeight, max );
		ta.style.height = next + 'px';
		ta.style.overflowY = ( ta.scrollHeight > max ) ? 'auto' : 'hidden';
	}

	// P1.6: read a dropped/attached text file client-side (never uploaded) and fold it into the chat
	// input as editable context. Guards on size + type so binaries don't leak in as garbage.
	var WI_UPLOAD_MAX_BYTES = 2 * 1024 * 1024;
	// Bilder + PDF + Office (THEMA-agent-bilder): hard client-side ceilings that mirror the backend
	// caps, so the host hears a friendly sentence instead of a failed request.
	var WI_UPLOAD_MAX_IMAGE_BYTES = 5 * 1024 * 1024; // 5 MB decoded per image.
	var WI_UPLOAD_MAX_DOC_BYTES   = 5 * 1024 * 1024; // 5 MB per PDF/Office file.
	var WI_MAX_IMAGES             = 5;               // max attached images per turn (backend: 5).
	var WI_EXTRACT_MAX_CHARS      = 50000;           // cap extracted PDF/Office text.
	// #B2: POST-Body-Budget. PHP post_max_size kommt als cfg.postMaxBytes (Bytes) vom Server;
	// ohne Wert 7 MB Default. Die gesamte base64-Groesse aller angehaengten Bilder darf das
	// Limit minus 1 MB Reserve (Nachrichtentext + Form-Overhead) nicht ueberschreiten.
	var WI_POST_MAX_BYTES = ( cfg.postMaxBytes && cfg.postMaxBytes > 0 ) ? cfg.postMaxBytes : ( 7 * 1024 * 1024 );
	var WI_POST_SAFETY_BYTES = 1024 * 1024;          // 1 MB Reserve fuer Nachrichtentext + Overhead.
	function wiPendingBase64Bytes() {
		var n = 0;
		wiPendingImages.forEach( function ( im ) { n += ( im.data ? im.data.length : 0 ); } );
		return n;
	}
	// Images awaiting send: { name, media_type, data } where data is RAW base64 (no data: prefix),
	// so the send body stays clean and nothing is ever persisted to a log or the learn store.
	var wiPendingImages = [];
	// E2 (Tobias 2026-11-09): gelesene Texte, PDFs und Office-Dokumente. Sie stehen als Block
	// ("--- name ---" + Inhalt) im Feld darunter und reisen als Text mit der Nachricht. Der Chip
	// haelt fest, WAS drin ist, und der ×-Knopf nimmt genau diesen Block wieder heraus.
	// { name, block } — block ist der exakte Text, der eingefuegt wurde.
	var wiPendingFiles = [];
	function wiFileLooksTextual( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		if ( type.indexOf( 'text/' ) === 0 || type === 'application/json' || type === '' ) {
			// empty type is common for .md/.markdown/.log — fall through to extension check.
		}
		if ( /\.(txt|md|markdown|csv|tsv|json|log|rtf|html?|xml|yml|yaml)$/.test( name ) ) { return true; }
		return type.indexOf( 'text/' ) === 0 || type === 'application/json';
	}
	function wiIngestTextIntoIntent( name, content ) {
		var ta = $( 'wi-agent-intent' );
		if ( ! ta ) { return; }
		var clean = String( content == null ? '' : content ).replace( /\r\n?/g, '\n' ).replace( /\s+$/, '' );
		if ( ! clean ) { return; }
		var header = name ? ( '--- ' + name + ' ---\n' ) : '';
		var block = header + clean;
		ta.value = ta.value ? ( ta.value.replace( /\s+$/, '' ) + '\n\n' + block ) : block;
		// E2: der Chip entsteht HIER, weil jeder Weg (Datei, PDF, Office, Einfuegen, Drop mit
		// Text) durch diese eine Funktion laeuft. Ohne Namen (eingefuegter Text) gibt es keinen
		// Chip — der Host sieht seinen Text ja selbst im Feld.
		if ( name ) {
			wiPendingFiles.push( { name: name, block: block } );
			wiRenderAttachments();
		}
		autoGrowIntent( ta );
		invalidatePlanAfterEdit();
		syncWorkflowSteps();
		scheduleSaveSession();
		try { ta.focus(); } catch ( e ) { /* ignore */ }
		if ( name ) { setStatus( ( cfg.i18n.uploadAdded || 'Added %s to the context below. Edit before you send.' ).replace( '%s', name ) ); }
		// 20.11.2026 (Tobias): Datei, PDF, Office, Einfuegen und Drop landen alle hier, und
		// keiner von ihnen feuert das `input`-Ereignis, an dem der Absenden-Pfeil haengt.
		wiSyncSendBtn();
	}
	// Ein Chip entfernen heisst: genau seinen Block aus dem Feld nehmen, nicht das ganze Feld
	// leeren. Was der Host selbst getippt hat, bleibt stehen.
	function wiRemovePendingFile( idx ) {
		var f = wiPendingFiles[ idx ];
		if ( ! f ) { return; }
		var ta = $( 'wi-agent-intent' );
		if ( ta && f.block ) {
			var v = ta.value || '';
			var at = v.indexOf( f.block );
			if ( at >= 0 ) {
				v = ( v.slice( 0, at ) + v.slice( at + f.block.length ) )
					.replace( /\n{3,}/g, '\n\n' )
					.replace( /^\s+/, '' )
					.replace( /\s+$/, '' );
				ta.value = v;
				autoGrowIntent( ta );
				invalidatePlanAfterEdit();
				syncWorkflowSteps();
				scheduleSaveSession();
			}
		}
		wiPendingFiles.splice( idx, 1 );
		wiRenderAttachments();
		setStatus( '' );
	}
	function wiClearPendingFiles() {
		if ( ! wiPendingFiles.length ) { return; }
		wiPendingFiles = [];
		wiRenderAttachments();
	}
	// Wer den Block im Feld selbst wegloescht, hat den Anhang weggenommen — dann darf der Chip
	// nicht stehen bleiben. Prueft nur, ob der Block noch im Feld steht (billig, laeuft beim Tippen).
	function wiPrunePendingFiles() {
		if ( ! wiPendingFiles.length ) { return; }
		var ta = $( 'wi-agent-intent' );
		if ( ! ta ) { return; }
		var v = ta.value || '';
		var before = wiPendingFiles.length;
		wiPendingFiles = wiPendingFiles.filter( function ( f ) { return ! f.block || v.indexOf( f.block ) >= 0; } );
		if ( wiPendingFiles.length !== before ) { wiRenderAttachments(); }
	}
	// ---- Bilder + PDF + Office (THEMA-agent-bilder) ------------------------------------------
	// Type/extension detection. Order matters in wiReadUploadFile(): image, pdf, office, then text.
	function wiFileLooksImage( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		if ( /\.(png|jpe?g|webp|gif)$/.test( name ) ) { return true; }
		return /^image\/(png|jpe?g|webp|gif)$/.test( type );
	}
	function wiFileLooksPdf( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		var type = ( file && file.type ? file.type : '' ).toLowerCase();
		return /\.pdf$/.test( name ) || 'application/pdf' === type;
	}
	function wiFileLooksOffice( file ) {
		var name = ( file && file.name ? file.name : '' ).toLowerCase();
		// P4b: .ods und .odp gehoeren dazu — gleiches ZIP, gleiche content.xml wie .odt.
		return /\.(docx|pptx|xlsx|odt|ods|odp)$/.test( name );
	}
	// Lazy-load a LOCAL vendor script (no CDN — wp.org guideline #8). Resolves with the global the
	// UMD build attaches (window.pdfjsLib / window.JSZip). Cached per URL, so a second request costs
	// nothing.
	var wiVendorCache = {};
	function wiLoadVendorScript( url ) {
		if ( wiVendorCache[ url ] ) { return wiVendorCache[ url ]; }
		wiVendorCache[ url ] = new Promise( function ( resolve, reject ) {
			var s = document.createElement( 'script' );
			s.src = url;
			s.async = true;
			s.onload = function () { resolve(); };
			s.onerror = function () { delete wiVendorCache[ url ]; reject( new Error( 'vendor load failed: ' + url ) ); };
			document.head.appendChild( s );
		} );
		return wiVendorCache[ url ];
	}
	function wiVendorUrl( rel ) {
		return ( cfg.assetsUrl || '' ) + 'vendor/' + rel;
	}
	var wiPdfJsReady = null;
	function wiLoadPdfJs() {
		if ( wiPdfJsReady ) { return wiPdfJsReady; }
		wiPdfJsReady = wiLoadVendorScript( wiVendorUrl( 'pdfjs/pdf.min.js' ) ).then( function () {
			var lib = ( typeof window.pdfjsLib !== 'undefined' ) ? window.pdfjsLib : null;
			if ( ! lib ) { throw new Error( 'pdf.js not available' ); }
			if ( lib.GlobalWorkerOptions ) {
				lib.GlobalWorkerOptions.workerSrc = wiVendorUrl( 'pdfjs/pdf.worker.min.js' );
			}
			return lib;
		} ).catch( function ( err ) { wiPdfJsReady = null; throw err; } );
		return wiPdfJsReady;
	}
	var wiJszipReady = null;
	function wiLoadJszip() {
		if ( wiJszipReady ) { return wiJszipReady; }
		wiJszipReady = wiLoadVendorScript( wiVendorUrl( 'jszip/jszip.min.js' ) ).then( function () {
			var J = ( typeof window.JSZip !== 'undefined' ) ? window.JSZip : null;
			if ( ! J ) { throw new Error( 'JSZip not available' ); }
			return J;
		} ).catch( function ( err ) { wiJszipReady = null; throw err; } );
		return wiJszipReady;
	}
	// PDF text layer via pdf.js. Reads the array buffer, walks every page, joins the text items,
	// caps at WI_EXTRACT_MAX_CHARS. Empty/scanned PDFs resolve to '' — the caller shows the hint.
	function wiExtractPdfText( file ) {
		return wiLoadPdfJs().then( function ( pdfjsLib ) {
			return new Promise( function ( resolve, reject ) {
				var fr = new FileReader();
				fr.onload = function () {
					try {
						var data = new Uint8Array( fr.result );
						pdfjsLib.getDocument( { data: data } ).promise.then( function ( pdf ) {
							var tasks = [];
							for ( var p = 1; p <= pdf.numPages; p++ ) {
								tasks.push( pdf.getPage( p ).then( function ( page ) {
									return page.getTextContent().then( function ( tc ) {
										var parts = [];
										( tc.items || [] ).forEach( function ( it ) { if ( it && it.str ) { parts.push( it.str ); } } );
										return parts.join( ' ' );
									} );
								} ) );
							}
							Promise.all( tasks ).then( function ( texts ) {
								var joined = texts.join( '\n' ).replace( /[ \t]+\n/g, '\n' ).replace( /\n{2,}/g, '\n' ).trim();
								if ( joined.length > WI_EXTRACT_MAX_CHARS ) { joined = joined.slice( 0, WI_EXTRACT_MAX_CHARS ); }
								resolve( joined );
							}, reject );
						}, reject );
					} catch ( e ) { reject( e ); }
				};
				fr.onerror = function () { reject( new Error( 'read error' ) ); };
				fr.readAsArrayBuffer( file );
			} );
		} );
	}
	// Office text via JSZip: unzip the OOXML/ODF, pick the text-bearing XML entries and strip tags.
	function wiOfficeTargets( name, names ) {
		var lower = ( name || '' ).toLowerCase();
		var out = [];
		if ( /\.docx$/.test( lower ) ) {
			if ( names.indexOf( 'word/document.xml' ) > -1 ) { out.push( 'word/document.xml' ); }
		} else if ( /\.pptx$/.test( lower ) ) {
			names.filter( function ( n ) { return /^ppt\/slides\/slide[0-9]+\.xml$/.test( n ); } )
				.sort( function ( a, b ) { return wiSlideNumber( a ) - wiSlideNumber( b ); } )
				.forEach( function ( n ) { out.push( n ); } );
		} else if ( /\.xlsx$/.test( lower ) ) {
			if ( names.indexOf( 'xl/sharedStrings.xml' ) > -1 ) { out.push( 'xl/sharedStrings.xml' ); }
			names.filter( function ( n ) { return /^xl\/worksheets\/sheet[0-9]+\.xml$/.test( n ); } )
				.sort( function ( a, b ) { return wiSlideNumber( a ) - wiSlideNumber( b ); } )
				.forEach( function ( n ) { out.push( n ); } );
		} else if ( /\.(odt|ods|odp)$/.test( lower ) ) {
			// P4b: Tabelle (.ods) und Praesentation (.odp) legen ihren Text in derselben
			// content.xml ab wie das Textdokument (.odt) — sie waren nur nie in der Liste.
			// Wer aus OpenOffice/LibreOffice kommt, bringt genau diese drei mit.
			if ( names.indexOf( 'content.xml' ) > -1 ) { out.push( 'content.xml' ); }
		}
		return out;
	}
	function wiSlideNumber( n ) {
		var m = /([0-9]+)\.xml$/.exec( n );
		return m ? parseInt( m[ 1 ], 10 ) : 0;
	}
	function wiXmlToText( xml ) {
		var txt = String( xml == null ? '' : xml );
		// Paragraph / row / tab boundaries become line breaks so lists and tables keep their shape.
		txt = txt.replace( /<\/(w:p|w:tr|w:tc|a:p|text:p|text:h|text:tab)>/gi, '\n' );
		txt = txt.replace( /<(w:tab|text:tab)\s*\/?>/gi, '\t' );
		txt = txt.replace( /<[^>]+>/g, ' ' );
		txt = txt.replace( /&lt;/g, '<' ).replace( /&gt;/g, '>' ).replace( /&quot;/g, '"' ).replace( /&apos;/g, "'" ).replace( /&amp;/g, '&' );
		txt = txt.replace( /&#x([0-9a-f]+);/gi, function ( m, h ) { return String.fromCodePoint( parseInt( h, 16 ) ); } );
		txt = txt.replace( /&#([0-9]+);/g, function ( m, d ) { return String.fromCodePoint( parseInt( d, 10 ) ); } );
		txt = txt.replace( /[ \t]+/g, ' ' ).replace( / *\n */g, '\n' ).replace( /\n{2,}/g, '\n' ).trim();
		return txt;
	}
	function wiExtractOfficeText( file, name ) {
		return wiLoadJszip().then( function ( JSZip ) {
			return new Promise( function ( resolve, reject ) {
				var fr = new FileReader();
				fr.onload = function () {
					JSZip.loadAsync( fr.result ).then( function ( zip ) {
						var names = Object.keys( zip.files || {} );
						var targets = wiOfficeTargets( name, names );
						if ( ! targets.length ) { resolve( '' ); return; }
						var reads = targets.map( function ( t ) {
							return zip.file( t ).async( 'string' );
						} );
						Promise.all( reads ).then( function ( xmls ) {
							var text = xmls.map( wiXmlToText ).join( '\n' ).replace( /\n{2,}/g, '\n' ).trim();
							if ( text.length > WI_EXTRACT_MAX_CHARS ) { text = text.slice( 0, WI_EXTRACT_MAX_CHARS ); }
							resolve( text );
						}, reject );
					}, reject );
				};
				fr.onerror = function () { reject( new Error( 'read error' ) ); };
				fr.readAsArrayBuffer( file );
			} );
		} );
	}
	// Visible confirmation chips — the "animiert ohne sichtbare Verknüpfung" fix. Each pending image
	// renders a thumbnail chip with a ×-remove button; a status line tells the host it rides along.
	// E2 (2026-11-09): dieselbe Leiste zeigt jetzt auch gelesene Dateien (Text, PDF, Office). Sie
	// haben kein Vorschaubild, aber denselben ×-Knopf — sichtbar, was mitgeht, und ein Weg zurueck.
	function wiRenderAttachments() {
		var wrap = $( 'wi-agent-attachments' );
		if ( ! wrap ) { return; }
		if ( ! wiPendingImages.length && ! wiPendingFiles.length ) { wrap.hidden = true; wrap.innerHTML = ''; return; }
		wrap.hidden = false;
		var html = '';
		if ( wiPendingImages.length ) {
			html += '<span class="wi-agent-attachment__privacy">' + esc( cfg.i18n.uploadImagePrivacy || 'Your image goes to the AI service for analysis. Do not attach personal data such as contact lists or card numbers.' ) + '</span>';
		}
		wiPendingFiles.forEach( function ( f, i ) {
			html += '<span class="wi-agent-attachment wi-agent-attachment--file" data-file="' + i + '">'
				+ '<span class="dashicons dashicons-media-text" aria-hidden="true"></span>'
				+ '<span class="wi-agent-attachment__name">' + esc( f.name || '' ) + '</span>'
				+ '<button type="button" class="wi-agent-attachment__remove" data-remove-file="' + i + '" aria-label="' + escAttr( cfg.i18n.removeFile || 'Remove file' ) + '" title="' + escAttr( cfg.i18n.removeFile || 'Remove file' ) + '">&times;</button>'
				+ '</span>';
		} );
		wiPendingImages.forEach( function ( img, i ) {
			var src = 'data:' + img.media_type + ';base64,' + img.data;
			html += '<span class="wi-agent-attachment" data-i="' + i + '">'
				+ '<img class="wi-agent-attachment__thumb" src="' + src + '" alt="" loading="lazy">'
				+ '<span class="wi-agent-attachment__name">' + esc( img.name || 'image' ) + '</span>'
				+ '<button type="button" class="wi-agent-attachment__remove" data-remove="' + i + '" aria-label="' + escAttr( cfg.i18n.removeImage || 'Remove image' ) + '" title="' + escAttr( cfg.i18n.removeImage || 'Remove image' ) + '">&times;</button>'
				+ '</span>';
		} );
		wrap.innerHTML = html;
		Array.prototype.forEach.call( wrap.querySelectorAll( '[data-remove]' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var idx = parseInt( btn.getAttribute( 'data-remove' ), 10 );
				if ( ! isNaN( idx ) && idx >= 0 && idx < wiPendingImages.length ) {
					wiPendingImages.splice( idx, 1 );
					wiRenderAttachments();
					if ( ! wiPendingImages.length ) { setStatus( '' ); }
				}
			} );
		} );
		Array.prototype.forEach.call( wrap.querySelectorAll( '[data-remove-file]' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var idx = parseInt( btn.getAttribute( 'data-remove-file' ), 10 );
				if ( ! isNaN( idx ) && idx >= 0 ) { wiRemovePendingFile( idx ); }
			} );
		} );
	}
	function wiClearPendingImages() {
		if ( ! wiPendingImages.length ) { return; }
		wiPendingImages = [];
		wiRenderAttachments();
	}
	// A turn is "held" when the backend answered ok:true WITHOUT the model ever seeing the
	// message — privacy_hold, capacity/license notices, gentle pause. On those, attached
	// images were NOT consumed and must stay in the composer for the retry.
	var WI_HELD_NOTE_RE = /(?:^|\s)(privacy_hold(?:_already_answered|_reask)?|gentle_pause|capacity_notice|license_notice|free_allowance_used)(?:\s|$)/;
	function wiTurnHeld( note ) {
		if ( ! note ) { return false; }
		return WI_HELD_NOTE_RE.test( String( note ) );
	}
	// Paste an image straight out of the clipboard (e.g. a screenshot) onto the composer/textarea.
	// Text paste stays untouched — only a clipboard image/* item is intercepted.
	function wiWirePasteImageHandler() {
		var targets = [];
		var ta = $( 'wi-agent-intent' );
		if ( ta ) { targets.push( ta ); }
		var composer = $( 'wi-agent-composer' );
		if ( composer ) { targets.push( composer ); }
		targets.forEach( function ( el ) {
			el.addEventListener( 'paste', function ( ev ) {
				if ( wiVersionBlocking ) { return; } // gesperrt: erst verbinden
				var items = ( ev.clipboardData && ev.clipboardData.items ) ? ev.clipboardData.items : null;
				if ( ! items ) { return; }
				var found = null;
				for ( var i = 0; i < items.length; i++ ) {
					var it = items[ i ];
					if ( it && it.kind === 'file' && it.type && /^image\/(png|jpe?g|webp|gif)$/i.test( it.type ) ) {
						try { found = it.getAsFile(); } catch ( e ) { found = null; }
						if ( found ) { break; }
					}
				}
				if ( ! found ) { return; }
				ev.preventDefault();
				wiReadUploadImage( found );
			} );
		} );
	}
	function wiReadUploadImage( file ) {
		if ( file.size > WI_UPLOAD_MAX_IMAGE_BYTES ) {
			setStatus( ( cfg.i18n.uploadImageTooBig || '%s is over 5 MB. Please use a smaller image.' ).replace( '%s', file.name || '' ) );
			return;
		}
		if ( wiPendingImages.length >= WI_MAX_IMAGES ) {
			setStatus( cfg.i18n.uploadMaxImages || 'Up to 5 images per message. Remove one first.' );
			return;
		}
		setStatus( ( cfg.i18n.uploadReading || 'Reading %s…' ).replace( '%s', file.name || '' ) );
		var reader = new FileReader();
		reader.onload = function () {
			var result = String( reader.result || '' );
			var m = /^data:([^;,]+);base64,(.*)$/.exec( result );
			if ( ! m ) { setStatus( cfg.i18n.error || '' ); return; }
			var media_type = m[ 1 ].toLowerCase();
			if ( ! /^image\/(png|jpe?g|webp|gif)$/.test( media_type ) ) {
				setStatus( ( cfg.i18n.uploadImageUnsupported || '%s is not a supported image.' ).replace( '%s', file.name || '' ) );
				return;
			}
			// Guard decoded size too — a data URL of a 6 MB image is over the cap even if the
			// original file size looked fine.
			try {
				if ( ( m[ 2 ].length * 3 ) / 4 > WI_UPLOAD_MAX_IMAGE_BYTES + 1024 ) {
					setStatus( ( cfg.i18n.uploadImageTooBig || '%s is over 5 MB. Please use a smaller image.' ).replace( '%s', file.name || '' ) );
					return;
				}
			} catch ( e ) { /* ignore */ }
			if ( wiPendingImages.length >= WI_MAX_IMAGES ) { setStatus( cfg.i18n.uploadMaxImages || 'Up to 5 images per message. Remove one first.' ); return; }
			// #B2: Gesamt-base64-Budget gegen post_max_size. Die Bilder reisen base64-in-Form,
			// also zaehlt die SUMME aller Datenlaengen — nicht nur die Einzel-Bild-Groesse.
			if ( wiPendingBase64Bytes() + ( m[ 2 ] ? m[ 2 ].length : 0 ) > ( WI_POST_MAX_BYTES - WI_POST_SAFETY_BYTES ) ) {
				setStatus( cfg.i18n.uploadPostLimit || 'Too many or too large images for the server upload limit. Remove one first.' );
				return;
			}
			wiPendingImages.push( { name: file.name || '', media_type: media_type, data: m[ 2 ] } );
			wiRenderAttachments();
			setStatus( ( cfg.i18n.uploadImageAdded || 'Image added — it goes with the message when you send.' ).replace( '%s', file.name || '' ) );
		};
		reader.onerror = function () { setStatus( cfg.i18n.error || '' ); };
		reader.readAsDataURL( file );
	}
	function wiReadUploadPdf( file ) {
		if ( file.size > WI_UPLOAD_MAX_DOC_BYTES ) {
			setStatus( ( cfg.i18n.uploadTooBig || '%s is too large (over 2 MB). Paste the key parts instead.' ).replace( '%s', file.name || '' ) );
			return;
		}
		setStatus( ( cfg.i18n.pdfReading || 'Reading the text in %s…' ).replace( '%s', file.name || '' ) );
		wiExtractPdfText( file ).then( function ( text ) {
			if ( ! text ) {
				setStatus( ( cfg.i18n.pdfNoText || '%s: no text found. It may be a scanned image PDF — attach a screenshot instead.' ).replace( '%s', file.name || '' ) );
				return;
			}
			wiIngestTextIntoIntent( file.name || '', text );
		} ).catch( function () {
			setStatus( ( cfg.i18n.pdfNoText || '%s: no text found. It may be a scanned image PDF — attach a screenshot instead.' ).replace( '%s', file.name || '' ) );
		} );
	}
	function wiReadUploadOffice( file ) {
		if ( file.size > WI_UPLOAD_MAX_DOC_BYTES ) {
			setStatus( ( cfg.i18n.uploadTooBig || '%s is too large (over 2 MB). Paste the key parts instead.' ).replace( '%s', file.name || '' ) );
			return;
		}
		setStatus( ( cfg.i18n.officeReading || 'Reading %s…' ).replace( '%s', file.name || '' ) );
		wiExtractOfficeText( file, file.name || '' ).then( function ( text ) {
			if ( ! text ) {
				setStatus( ( cfg.i18n.officeNoText || 'No text found in %s.' ).replace( '%s', file.name || '' ) );
				return;
			}
			wiIngestTextIntoIntent( file.name || '', text );
		} ).catch( function () {
			setStatus( ( cfg.i18n.officeNoText || 'No text found in %s.' ).replace( '%s', file.name || '' ) );
		} );
	}
	function wiReadUploadFile( file ) {
		if ( ! file ) { return; }
		if ( wiVersionBlocking ) { return; } // gesperrt: erst verbinden, kein Umweg ueber Datei
		if ( wiFileLooksImage( file ) ) { wiReadUploadImage( file ); return; }
		if ( wiFileLooksPdf( file ) ) { wiReadUploadPdf( file ); return; }
		if ( wiFileLooksOffice( file ) ) { wiReadUploadOffice( file ); return; }
		if ( ! wiFileLooksTextual( file ) ) {
			setStatus( ( cfg.i18n.uploadUnsupported || '%s is not a text file. Drop a .txt, .md, .csv or paste the text.' ).replace( '%s', file.name || '' ) );
			return;
		}
		if ( file.size > WI_UPLOAD_MAX_BYTES ) {
			setStatus( ( cfg.i18n.uploadTooBig || '%s is too large (over 2 MB). Paste the key parts instead.' ).replace( '%s', file.name || '' ) );
			return;
		}
		setStatus( ( cfg.i18n.uploadReading || 'Reading %s…' ).replace( '%s', file.name || '' ) );
		var reader = new FileReader();
		reader.onload = function () { wiIngestTextIntoIntent( file.name || '', String( reader.result || '' ) ); };
		reader.onerror = function () { setStatus( cfg.i18n.error || '' ); };
		reader.readAsText( file );
	}
	function initAgentUpload() {
		var btn = $( 'wi-agent-upload' );
		var input = $( 'wi-agent-upload-input' );
		var composer = $( 'wi-agent-composer' );
		var dropzone = $( 'wi-agent-dropzone' );
		if ( btn && input ) {
			btn.addEventListener( 'click', function () {
				if ( wiVersionBlocking ) { return; } // gesperrt: erst verbinden
				input.click();
			} );
			input.addEventListener( 'change', function () {
				if ( wiVersionBlocking ) { input.value = ''; return; }
				var files = input.files ? Array.prototype.slice.call( input.files ) : [];
				files.forEach( wiReadUploadFile );
				input.value = '';
			} );
		}
		if ( ! composer ) { return; }
		// E2 (Tobias 2026-11-09): der Drop gilt dem GANZEN Chat, nicht nur dem Feld. Der eine
		// Zuhörer sitzt deshalb auf der Shell; das Feld behaelt seinen eigenen Rahmen als
		// Hinweis, aber die Datei darf fallen, wo sie will — ueber dem Verlauf, ueber den
		// Fakten, ueber dem Feld. Der Schleier (wi-agent-dropveil) sagt vorher, was passiert,
		// und liegt mit pointer-events: none ueber allem, damit der Drop unten ankommt.
		var shell = document.querySelector( '.wi-agent-shell' ) || composer;
		var veil = $( 'wi-agent-dropveil' );
		var dragDepth = 0;
		var draggingFiles = false;
		var setDrag = function ( on, isFiles ) {
			// E2: zwei Anzeigen, nie beide. Bei einer DATEI spricht der Schleier ueber dem
			// ganzen Chat; der eigene Kasten im Feld bleibt still, sonst sagt dieselbe Sache
			// zweimal etwas anderes ("ganzflaechig" oben, "nur hier" unten). Zieht jemand
			// markierten TEXT, ist der Kasten im Feld weiterhin die richtige Ansage.
			if ( dropzone ) { dropzone.classList.toggle( 'is-active', !! on && ! isFiles ); }
			composer.classList.toggle( 'wi-agent-composer--dragover', !! on && ! isFiles );
			if ( veil ) { veil.hidden = ! ( on && isFiles ); }
		};
		// Nur echte Dateien zeigen den Schleier. Zieht der Host markierten Text, ist das ein
		// Einfuegen in das Feld und braucht keine ganzflaechige Ansage.
		var dtHasFiles = function ( dt ) {
			if ( ! dt ) { return false; }
			var types = dt.types;
			if ( ! types ) { return draggingFiles; }
			for ( var i = 0; i < types.length; i++ ) {
				if ( 'Files' === types[ i ] ) { return true; }
			}
			return false;
		};
		shell.addEventListener( 'dragenter', function ( ev ) {
			if ( wiVersionBlocking ) { return; } // gesperrt: erst verbinden
			if ( ! ev.dataTransfer ) { return; }
			ev.preventDefault();
			dragDepth++;
			if ( dtHasFiles( ev.dataTransfer ) ) {
				draggingFiles = true;
				setDrag( true, true );
			} else {
				// Markierter Text aus einem anderen Fenster: der Kasten im Feld sagt weiter,
				// dass er hier hineingehoert. Ein ganzflaechiger Schleier waere zu viel.
				setDrag( true, false );
			}
		} );
		shell.addEventListener( 'dragover', function ( ev ) {
			if ( wiVersionBlocking ) { return; }
			if ( ! ev.dataTransfer ) { return; }
			ev.preventDefault();
			try { ev.dataTransfer.dropEffect = 'copy'; } catch ( e ) { /* ignore */ }
			// Manche Browser liefern beim ersten dragover noch keine types: nachziehen, sonst
			// bleibt der Schleier aus, obwohl eine Datei ueber dem Chat haengt.
			if ( ! draggingFiles && dtHasFiles( ev.dataTransfer ) ) {
				draggingFiles = true;
				dragDepth = 1;
				setDrag( true, true );
			}
		} );
		shell.addEventListener( 'dragleave', function ( ev ) {
			dragDepth = Math.max( 0, dragDepth - 1 );
			// Verlaesst der Zeiger das Fenster, kommt kein dragleave mehr nach — dann hier zu.
			if ( ! ev.relatedTarget ) { dragDepth = 0; }
			if ( dragDepth === 0 ) { draggingFiles = false; setDrag( false, false ); }
		} );
		shell.addEventListener( 'drop', function ( ev ) {
			if ( wiVersionBlocking ) { return; }
			if ( ! ev.dataTransfer ) { return; }
			ev.preventDefault();
			dragDepth = 0;
			draggingFiles = false;
			setDrag( false, false );
			var dt = ev.dataTransfer;
			var files = dt.files ? Array.prototype.slice.call( dt.files ) : [];
			if ( files.length ) {
				files.forEach( wiReadUploadFile );
				return;
			}
			var txt = '';
			try { txt = dt.getData( 'text/plain' ) || dt.getData( 'text' ) || ''; } catch ( e ) { txt = ''; }
			if ( txt ) { wiIngestTextIntoIntent( '', txt ); }
		} );
		// Letzte Sicherung: endet ein Ziehen ausserhalb des Fensters, bleibt sonst der Schleier
		// stehen und der Chat sieht gesperrt aus.
		window.addEventListener( 'dragend', function () {
			dragDepth = 0;
			draggingFiles = false;
			setDrag( false, false );
		} );
		window.addEventListener( 'drop', function () {
			dragDepth = 0;
			draggingFiles = false;
			setDrag( false, false );
		} );
	}

	function composeIntent() {
		var text = ( ( $( 'wi-agent-intent' ) || {} ).value || '' ).replace( /^\s+|\s+$/g, '' );
		var id = effectiveSessionWebinarId();
		if ( id < 1 ) {
			return text;
		}
		// Already names a campaign id — keep user wording.
		if ( intentNamesWebinarId( text ) > 0 ) {
			if ( ! /\b(improve|update|change|verbesser|aktualisier|überarbeite|ueberarbeite|änder|aender|bestehende)/i.test( text ) ) {
				return 'Improve webinar ' + id + ' ' + text;
			}
			return text;
		}
		return ( 'Improve webinar ' + id + ( text ? ( ' ' + text ) : '' ) ).replace( /^\s+|\s+$/g, '' );
	}

	function escAttr( str ) {
		return String( str == null ? '' : str ).replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' ).replace( /</g, '&lt;' );
	}

	function syncIntentPlaceholder() {
		var ta = $( 'wi-agent-intent' );
		if ( ! ta ) {
			return;
		}
		// Sperre (Tobias 2026-11-09): der Platzhalter sagt, warum das Feld grau ist. Er darf
		// nicht von einem spaeteren Ziel-Wechsel wieder ueberschrieben werden. Der Rest dieser
		// Funktion laeuft weiter, die Start-Flaeche haengt daran.
		if ( wiVersionBlocking ) {
			var blockedText = wiVersionBlockText( wiVersionBlockNotice );
			if ( blockedText ) { ta.placeholder = blockedText; }
		} else if ( effectiveSessionWebinarId() > 0 || sessionDraftTitle() ) {
			ta.placeholder = cfg.i18n.placeholderImprove || ta.placeholder;
		} else {
			ta.placeholder = cfg.i18n.placeholderCreate || ta.placeholder;
		}
		syncEmptyLead();
		syncIdeasPanel();
		syncWorkflowSteps();
	}
	function syncEmptyLead() {
		syncShortPath();
		var lead = $( 'wi-agent-empty-lead' );
		if ( ! lead ) {
			return;
		}
		if ( effectiveSessionWebinarId() > 0 || sessionDraftTitle() ) {
			lead.textContent = cfg.i18n.emptyLeadImprove || lead.textContent;
			renderEmptyOpeners();
		} else {
			// #A1269 Only point at the target dropdown once the host actually HAS webinars.
			// On a fresh site the sentence describes a control that would only show an
			// empty list — confusing instead of helpful.
			var tgtSel = $( 'wi-agent-target' );
			var hasWebinars = !! ( tgtSel && tgtSel.options && tgtSel.options.length > 1 );
			if ( hasWebinars ) {
				var pt = function ( key, text ) {
					return '<span class="wi-agent-dd-hint" data-point="' + key + '" tabindex="0">' + esc( text ) + '</span>';
				};
				// #A1282: never carry spacing INSIDE a translatable string. The English
				// source had " to create a new webinar. " with edge spaces; Loco trims
				// them, so German rendered as "Dropdown leerum ein neues Webinar zu
				// erstellen.Tippe unten…". Separators belong in the code, words in the
				// translation.
				var seg = function ( v, fallback ) {
					return String( v || fallback ).replace( /^\s+|\s+$/g, '' );
				};
				// #A1295: only point at the sparks when sparks are actually on screen.
				// Pointing at nothing reads as a broken feature.
				// E2: in der Auswahl ("neu oder bestehend") sind die Beispiele ausgeblendet —
				// dann darf der Satz sie nicht mehr nennen.
				var sparksEl = $( 'wi-agent-empty-chips' );
				var emptyEl = $( 'wi-agent-empty' );
				var sparksOff = !! ( emptyEl && emptyEl.classList.contains( 'wi-agent-empty--awaiting-choice' ) );
				var hasSparks = ! sparksOff && !! ( sparksEl && sparksEl.children && sparksEl.children.length );
				lead.innerHTML = pt( 'target', seg( cfg.i18n.emptyLeadCreateDd, 'Leave the dropdown empty' ) )
					+ ' ' + esc( seg( cfg.i18n.emptyLeadCreateMid, 'to create a new webinar.' ) )
					// E2: der Ideas-Hinweis haengt am Beispiel-Satz ("Tippe unten auf ein Beispiel,
					// das ganze Playbook steht unter Ideas"). Ohne Beispiele faellt er mit weg,
					// sonst stuende da ein Satz, der mit kleinem Wort nach einem Punkt beginnt:
					// "…to create a new webinar. the full playbook lives under Ideas."
					+ ( hasSparks
						? ( ' ' + pt( 'sparks', seg( cfg.i18n.emptyLeadCreateSparks, 'Tap a spark below' ) ) + ', ' + pt( 'ideas', seg( cfg.i18n.emptyLeadCreateIdeas, 'the full playbook lives under Ideas' ) ) )
						: '' )
					+ '.';
				wiBindDropdownHint();
			} else {
				lead.textContent = cfg.i18n.emptyLeadCreateFirst || cfg.i18n.emptyLeadCreate || lead.textContent;
			}
			renderEmptyOpeners();
		}
	}

	function ideasPanelKey() {
		return ( effectiveSessionWebinarId() > 0 || sessionDraftTitle() ) ? 'improve' : 'create';
	}

	function ideaPanelChipSample( panel ) {
		if ( ! panel ) {
			return '';
		}
		if ( panel.chipSample ) {
			return String( panel.chipSample );
		}
		if ( panel.sample ) {
			return String( panel.sample );
		}
		if ( panel.items && panel.items.length ) {
			var first = panel.items[ 0 ];
			if ( first && typeof first === 'object' && first.sample ) {
				return String( first.sample );
			}
			if ( typeof first === 'string' ) {
				return first;
			}
		}
		return '';
	}

	function bindIdeaSampleButtons( root ) {
		if ( ! root ) {
			return;
		}
		root.querySelectorAll( '.wi-agent-idea-sample' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function ( ev ) {
				ev.stopPropagation();
				var ta = $( 'wi-agent-intent' );
				var sample = btn.getAttribute( 'data-sample' ) || '';
				if ( ta && sample ) {
					ta.value = sample;
					invalidatePlanAfterEdit();
					syncWorkflowSteps();
					ta.focus();
					closeAgentPopover();
					// 20.11.2026 (Tobias): der Vorschlag fuellt das Feld programmatisch, ohne
					// `input`-Ereignis. Ohne diesen Aufruf blieb der Absenden-Pfeil versteckt.
					wiSyncSendBtn();
				}
			} );
		} );
	}

	function syncEmptyChips() {
		var wrap = $( 'wi-agent-empty-chips' );
		if ( ! wrap || ! cfg.i18n || ! cfg.i18n.ideaPanels ) {
			return;
		}
		var panels = cfg.i18n.ideaPanels[ ideasPanelKey() ] || [];
		var html = '';
		panels.forEach( function ( panel ) {
			var sample = ideaPanelChipSample( panel );
			if ( ! sample ) {
				return;
			}
			var summary = panel && panel.summary ? String( panel.summary ) : '';
			var snippet = summary;
			if ( ! snippet ) {
				snippet = sample.length > 72 ? sample.substring( 0, 69 ) + '…' : sample;
			}
			html += '<button type="button" class="wi-agent-empty-chip wi-agent-idea-sample" data-sample="' + escAttr( sample ) + '">';
			html += '<strong>' + esc( panel.title || '' ) + '</strong>';
			html += '<span class="wi-agent-empty-chip-summary">' + esc( snippet ) + '</span>';
			html += '</button>';
		} );
		wrap.innerHTML = html;
		bindIdeaSampleButtons( wrap );
	}

	function syncIdeasPanel() {
		var wrap = $( 'wi-agent-ideas' );
		if ( ! wrap || ! cfg.i18n || ! cfg.i18n.ideaPanels ) {
			return;
		}
		var panels = cfg.i18n.ideaPanels[ ideasPanelKey() ] || [];
		var tryLabel = cfg.i18n.ideasTryThis || cfg.i18n.ideasTrySample || 'Try this';
		var html = '<div class="wi-agent-ideas-grid">';
		panels.forEach( function ( panel ) {
			if ( ! panel ) {
				return;
			}
			html += '<div class="wi-agent-ideas-col">';
			html += '<strong class="wi-agent-ideas-col-title">' + esc( panel.title || '' ) + '</strong>';
			if ( panel.items && panel.items.length ) {
				html += '<ul class="wi-agent-ideas-list">';
				panel.items.forEach( function ( item ) {
					var text = typeof item === 'string' ? item : ( item && item.text ? item.text : '' );
					var sample = typeof item === 'object' && item && item.sample ? item.sample : '';
					if ( ! text && ! sample ) {
						return;
					}
					html += '<li class="wi-agent-ideas-item">';
					if ( text ) {
						html += '<span class="wi-agent-ideas-item-text">' + esc( text ) + '</span>';
					}
					if ( sample ) {
						html += '<button type="button" class="button-link wi-agent-idea-sample wi-agent-ideas-item-try" data-sample="' + escAttr( sample ) + '">' + esc( tryLabel ) + '</button>';
					}
					html += '</li>';
				} );
				html += '</ul>';
			}
			if ( panel.sample && ( ! panel.items || ! panel.items.length ) ) {
				html += '<button type="button" class="button button-small wi-agent-idea-sample" data-sample="' + escAttr( panel.sample ) + '">' + esc( cfg.i18n.ideasTrySample || 'Use this example' ) + '</button>';
			}
			html += '</div>';
		} );
		html += '</div>';
		wrap.innerHTML = html;
		bindIdeaSampleButtons( wrap );
		syncEmptyChips();
	}

	function canPreviewNow() {
		if ( webinarListRequiredForIntent() && ! webinarsReady ) {
			return false;
		}
		var intent = composeIntent();
		if ( ! intent.trim() && planNeedsRepreviewAfterVersion && lastIntent.trim() ) {
			return true;
		}
		if ( ! intent.trim() ) {
			return false;
		}
		if ( selectedWebinarId() > 0 && ! ( ( $( 'wi-agent-intent' ) || {} ).value || '' ).trim() ) {
			return false;
		}
		return true;
	}

	function invalidatePlanAfterEdit() {
		if ( ! lastPlan && ! planEnvelope ) {
			return;
		}
		lastPlan = null;
		planEnvelope = null;
		var planWrap = $( 'wi-agent-plan' );
		if ( planWrap ) {
			planWrap.innerHTML = '';
		}
		renderClarifyWizard( [] );
		var confirmBtn = $( 'wi-agent-confirm' );
		if ( confirmBtn ) {
			confirmBtn.disabled = true;
		}
		setStatus( cfg.i18n.workflowRepreview || '' );
		scheduleSaveSession();
	}

	// #A-live F: draft button progresses View draft -> Update draft (a webinar exists) -> Update
	// webinar (that webinar is published).
	function wiDraftButtonLabel() {
		var hasWebinar = ( sessionDraft && sessionDraft.webinarId > 0 ) || ( wiFluidFacts && wiFluidFacts.existing_webinar_id );
		if ( ! hasWebinar ) {
			// P1.2: before any draft/plan exists, clicking BUILDS the draft -> "Create draft".
			// Once a draft/plan is on screen it becomes "View draft".
			if ( ! lastPlan && ! planEnvelope ) {
				return cfg.i18n.createDraft || cfg.i18n.viewDraft || 'Create draft';
			}
			return cfg.i18n.viewDraft || cfg.i18n.workflowStep2 || 'View draft';
		}
		// #Regel4: same real-state check as wiWebinarLifecycle() — a picked, already
		// published campaign must say "Update webinar", not "Update draft".
		var published = 'published' === wiWebinarLifecycle();
		return published ? ( cfg.i18n.updateWebinar || 'Update webinar' ) : ( cfg.i18n.updateDraft || 'Update draft' );
	}

	function syncWorkflowSteps() {
		var previewBtn = $( 'wi-agent-preview' );
		var step1 = $( 'wi-agent-step-1' );
		var step2 = $( 'wi-agent-step-2' );
		var step3 = $( 'wi-agent-step-3' );
		var hasPlan = !! lastPlan;
		var canPreview = canPreviewNow();
		if ( previewBtn ) {
			previewBtn.disabled = ! canPreview;
			previewBtn.hidden = ! canPreview;
			var lbl = wiDraftButtonLabel();
			if ( lbl ) { previewBtn.textContent = lbl; }
		}
		updateConfirmButtonVisual();
		[ step1, step2, step3 ].forEach( function ( el ) {
			if ( el ) {
				el.classList.remove( 'is-active', 'is-done' );
			}
		} );
		if ( hasPlan ) {
			if ( step1 ) {
				step1.classList.add( 'is-done' );
			}
			if ( step2 ) {
				step2.classList.add( 'is-done' );
			}
			if ( step3 ) {
				step3.classList.add( 'is-active' );
			}
		} else if ( canPreview ) {
			if ( step1 ) {
				step1.classList.add( 'is-done' );
			}
			if ( step2 ) {
				step2.classList.add( 'is-active' );
			}
		} else {
			if ( step1 ) {
				step1.classList.add( 'is-active' );
			}
		}
	}

	var webinarsReady = false;

	function loadWebinarOptions() {
		var sel = $( 'wi-agent-target' );
		if ( ! sel ) {
			webinarsReady = true;
			return Promise.resolve();
		}
		var keep = sel.value;
		var previewBtn = $( 'wi-agent-preview' );
		sel.disabled = true;
		syncWorkflowSteps();
		webinarsReady = false;
		var loadTimer = null;
		function armTimeout() {
			window.clearTimeout( loadTimer );
			loadTimer = window.setTimeout( function () {
				if ( ! webinarsReady ) {
					webinarsReady = true;
					syncWorkflowSteps();
					setStatus( cfg.i18n.webinarsFailed || cfg.i18n.error );
				}
			}, 12000 );
		}
		function showFailed() {
			window.clearTimeout( loadTimer );
			sel.disabled = false;
			webinarsReady = true;
			syncWorkflowSteps();
			setStatus( cfg.i18n.webinarsFailed || cfg.i18n.error );
		}
		// #HC-Import-Dropdown (2026-09-17): walk the list in pages — the fallback for an install
		// whose server-side value gate caps `limit` at 200. Whether there is more comes from the
		// SERVER (data.has_more), never from the returned row count: the kernel drops phantom rows
		// (a campaign row without its data option), so a full page can be one entry short and a
		// "short page = end" test would cut the list silently.
		function pageWebinarList( pageSize, startOffset ) {
			var all = [];
			function nextPage( offset, depth ) {
				return api( '/webinars?limit=' + pageSize + ( offset ? '&offset=' + offset : '' ), 'GET' ).then( function ( res ) {
					var rows = ( res && res.ok && res.data && res.data.webinars ) ? res.data.webinars : [];
					var more = ( res && res.ok && res.data ) ? !! res.data.has_more : false;
					all = all.concat( rows );
					if ( more && depth < 25 ) {
						return nextPage( offset + pageSize, depth + 1 );
					}
					return { ok: !!( res && res.ok ), data: { webinars: all } };
				} );
			}
			return nextPage( startOffset || 0, 1 );
		}
		function fetchWebinarList() {
			// ONE big request first: 2000 is wi_list_webinars' own ceiling, so the full list normally
			// arrives in a single call. If that value is refused (an older/other value gate caps
			// `limit` at 200) or the install really has more than 2000 campaigns, the list is paged
			// instead of showing a truncated dropdown.
			return api( '/webinars?limit=2000', 'GET' ).then( function ( res ) {
				if ( res && res.ok && res.data && res.data.has_more ) {
					return pageWebinarList( 200, 0 );
				}
				return ( res && res.ok ) ? res : pageWebinarList( 200, 0 );
			} );
		}
		function attemptList( first ) {
			return fetchWebinarList().then( function ( res ) {
				window.clearTimeout( loadTimer );
				var list = ( res && res.ok && res.data && res.data.webinars ) ? res.data.webinars : [];
				var firstOpt = sel.options.length ? sel.options[ 0 ] : null;
				var hcHint = cfg.i18n.hcDropdownHint || 'Legacy HC: agent: Gutenberg only';
				var hcImportHint = cfg.i18n.hcImportHint || 'import as new webinar';
				sel.innerHTML = '';
				var empty = document.createElement( 'option' );
				empty.value = '';
				empty.textContent = firstOpt ? firstOpt.textContent : '—';
				sel.appendChild( empty );
				list.forEach( function ( w ) {
					if ( ! w || ! w.id ) {
						return;
					}
					var engine = ( 'hc' === ( w.engine || '' ) ) ? 'hc' : 'gb';
					wiWebinarMeta[ String( w.id ) ] = { title: w.title || '', type: w.type || '', engine: engine };
					var opt = document.createElement( 'option' );
					opt.value = String( w.id );
					var label = '#' + w.id + ': ' + ( w.title || 'Webinar' ) + ( w.type ? ( ' (' + w.type + ')' ) : '' );
					// Legacy HC webinars are pickable ONLY as a SOURCE for a brand-new webinar
					// (import/migrate), never as an edit target. wi-agent-target-hc keeps the
					// marker so the choice is still recognised as HC on the way out.
					if ( 'hc' === engine ) {
						opt.className = 'wi-agent-target-hc';
						opt.textContent = label + ' · ' + hcImportHint;
					} else {
						opt.textContent = label;
					}
					sel.appendChild( opt );
				} );
				if ( keep ) {
					var keepStr = String( keep );
					var keepOk = false;
					for ( var ki = 0; ki < sel.options.length; ki++ ) {
						if ( sel.options[ ki ].value === keepStr ) {
							if ( sel.options[ ki ].disabled ) {
								sel.value = '';
							} else {
								sel.value = keepStr;
							}
							keepOk = true;
							break;
						}
					}
					if ( ! keepOk ) {
						sel.value = '';
					}
				}
				sel.disabled = false;
				webinarsReady = true;
				syncIntentPlaceholder();
				syncTargetPillLabel();
				syncWorkflowSteps();
				wiSyncEmptyChoice();
				// E2: die Webinar-Liste ist jetzt da — erst jetzt weiß die Startkarte, ob es
				// "Existing webinar" überhaupt gibt.
				syncStartSources();
				ensureAgentTargetSelect2();
				var $sel = agentTargetJq();
				if ( $sel && $sel.data( 'select2' ) ) {
					$sel.trigger( 'change.select2' );
				}
			} ).catch( function ( err ) {
				// E2E-BEFUND (Tobias 2026-09-14): "Webinare konnten nicht geladen werden"
				// trat waehrend eines parallelen Full-Sync-Deploys auf (Plugin kurz unlesbar
				// -> REST 404/5xx) und blieb bis zum Neuladen stehen. Ein transientes
				// Scheitern (Netz, 429, 5xx, 404 waehrend Full-Sync) heilt nach Sekunden:
				// GENAU EINMAL still nachladen, dann ist das Ziel-Dropdown wieder da. 403
				// (Rechte/Pruefnummer) und alles Dauerhafte zeigen sofort die ehrliche Meldung.
				var status = ( err && err.status ) ? err.status : 0;
				var transient = ( 0 === status ) || 404 === status || 429 === status || status >= 500;
				if ( first && transient ) {
					armTimeout();
					window.setTimeout( function () { attemptList( false ); }, 1800 );
					return;
				}
				showFailed();
			} );
		}
		armTimeout();
		return attemptList( true );
	}

	// W1b (2026-09-11): ?wi_start=<id> is also the campaign whose shared thread (fe<id>) the
	// Studio joins. Read once, non-destructively — wiSeedStartWebinarFromUrl() consumes its own copy.
	var wiStartCampaignIdCached = -1;
	function wiStartCampaignIdFromUrl() {
		if ( wiStartCampaignIdCached >= 0 ) {
			return wiStartCampaignIdCached;
		}
		wiStartCampaignIdCached = 0;
		try {
			var p = new URLSearchParams( window.location.search );
			wiStartCampaignIdCached = parseInt( p.get( 'wi_start' ), 10 ) || 0;
		} catch ( eStartCid ) {
			wiStartCampaignIdCached = 0;
		}
		return wiStartCampaignIdCached;
	}

	// Phase 3 (2026-08-31): ?wi_start=<id> in der Adresszeile = der Host kommt vom Frontend-Edit-
	// Agent und will genau diese Kampagne im Studio weiterbauen. Läuft NACH dem saved.targetId-
	// Restore, damit der bewusste Host-Klick gewinnt; nur einmal pro Seiten-Lade angewendet.
	var wiStartWebinarIdFromUrl = 0;
	var wiStartWebinarUrlRead = false;
	function wiSeedStartWebinarFromUrl() {
		if ( ! wiStartWebinarUrlRead ) {
			wiStartWebinarUrlRead = true;
			try {
				var p = new URLSearchParams( window.location.search );
				wiStartWebinarIdFromUrl = parseInt( p.get( 'wi_start' ), 10 ) || 0;
			} catch ( e ) { wiStartWebinarIdFromUrl = 0; }
		}
		if ( wiStartWebinarIdFromUrl < 1 ) { return; }
		var id = wiStartWebinarIdFromUrl;
		wiStartWebinarIdFromUrl = 0;
		// Nur seeden, wenn die Kampagne wirklich in der geladenen Liste ist und wählbar ist —
		// sonst bliebe der Select leer, während sessionDraft.webinarId still auf die ID zeigt.
		var sel = $( 'wi-agent-target' );
		var found = false;
		if ( sel && sel.options ) {
			for ( var i = 0; i < sel.options.length; i++ ) {
				if ( String( sel.options[ i ].value ) === String( id ) && ! sel.options[ i ].disabled ) {
					found = true;
					break;
				}
			}
		}
		if ( ! found ) { return; }
		bindSessionTargetFromId( id );
		syncSessionWebinarHeading();
		syncTargetPillLabel();
	}

	// Phase 4 (2026-09-07): ?wi_idea=... = the host typed his webinar in one sentence on the
	// dashboard first-visitor hero and clicked "Create with the AI Agent". Prefill the composer
	// with that sentence — NOT auto-sent, so the host can read/edit it or pick a target first.
	//
	// 2026-09-08: the dashboard "Webinar Idea (AI chat)" card also sends ?wi_idea_send=1, which
	// marks the same prefill to be auto-sent once after init (see the delayed send at the call
	// site). All other ?wi_idea= entry points (e.g. the hero) remain pure prefill.
	// It also starts a fresh session (new webinar) — see wiStartFreshIdeaSession().
	var wiStartIdeaFromUrl = '';
	var wiStartIdeaUrlRead = false;
	// Set once a ?wi_idea= prefill landed in the composer; applySavedSessionBlob() checks it
	// so a later async session restore cannot overwrite the host's fresh one-sentence idea.
	var wiFirstIdeaApplied = false;
	// ?wi_idea_send=1: start the conversation right after the prefill settles instead of just
	// prefilling. Only ever true for the explicit auto-send entry point.
	// ?wi_ask=1 (2026-11-08): the same auto-send, but WITHOUT the fresh webinar session — a
	// prepared question from inside the admin ("Built in: meetings and streaming" asks about
	// the room and the plan) must not throw away the draft the host is already writing.
	var wiAutoSendIdea = false;
	// The mic button on the dashboard idea card sends ?wi_idea_new=1 (start a NEW webinar, then
	// record). Consume just that marker so an F5 does not fork the session again. ?wi_mic=1 must
	// stay for its own reader further down.
	function wiConsumeNewWebinarMarker() {
		try {
			var url = new URL( window.location.href );
			if ( ! url.searchParams.has( 'wi_idea_new' ) ) { return; }
			url.searchParams.delete( 'wi_idea_new' );
			var qs = url.searchParams.toString();
			window.history.replaceState( null, '', url.pathname + ( qs ? '?' + qs : '' ) + url.hash );
		} catch ( eConsumeNew ) { /* ignore */ }
	}
	// Consume the one-shot idea marker so a reload (F5) does not start a second fresh session
	// and re-send the same idea. Only the idea params are removed — ?wi_mic=1 stays for its
	// own reader further down.
	function wiConsumeIdeaUrlParams() {
		try {
			var url = new URL( window.location.href );
			var p = url.searchParams;
			if ( ! p.has( 'wi_idea' ) && ! p.has( 'wi_idea_send' ) && ! p.has( 'wi_ask' ) ) { return; }
			p.delete( 'wi_idea' );
			p.delete( 'wi_idea_send' );
			p.delete( 'wi_ask' );
			var qs = p.toString();
			window.history.replaceState( null, '', url.pathname + ( qs ? '?' + qs : '' ) + url.hash );
		} catch ( eConsume ) { /* ignore */ }
	}
	function wiSeedFirstIdeaFromUrl() {
		if ( ! wiStartIdeaUrlRead ) {
			wiStartIdeaUrlRead = true;
			try {
				var p = new URLSearchParams( window.location.search );
				wiStartIdeaFromUrl = ( p.get( 'wi_idea' ) || '' ).replace( /^\s+|\s+$/g, '' );
				// ?wi_ask=1 sends too, but keeps the running session (see wiAutoSendIdea above).
				wiAutoSendIdea = ( p.get( 'wi_idea_send' ) === '1' ) || ( p.get( 'wi_ask' ) === '1' );
			} catch ( e ) { wiStartIdeaFromUrl = ''; }
		}
		if ( wiAutoSendIdea ) { wiConsumeIdeaUrlParams(); }
		if ( ! wiStartIdeaFromUrl ) { return false; }
		var idea = wiStartIdeaFromUrl;
		wiStartIdeaFromUrl = '';
		var ta = $( 'wi-agent-intent' );
		if ( ! ta ) { return false; }
		// value/textContent only — never HTML, so a typed sentence cannot inject markup.
		ta.value = idea;
		wiFirstIdeaApplied = true;
		autoGrowIntent( ta );
		wiSyncSendBtn();
		syncWorkflowSteps();
		scheduleSaveSession();
		ta.focus( { preventScroll: true } );
		return true;
	}

	// #Uebergabe (Stueck 7, 2026-11-21): ?wi_task=<schluessel> kommt vom Studio-Knopf des
	// Mini-Agenten (res.studio.url). Der Schluessel traegt den letzten Stand des Chats und wird
	// GENAU EINMAL eingeloest (POST wi/v1/agent/task-take). Danach steht der Text im Feld und
	// geht einmal raus; die Adresse verliert wi_task, damit ein Neuladen nichts doppelt sendet.
	// wi_start bleibt stehen: es seedet die Kampagne wie bisher (wiSeedStartWebinarFromUrl).
	var wiTaskTakeStarted = false;
	function wiConsumeTaskUrlParam() {
		try {
			var url = new URL( window.location.href );
			if ( ! url.searchParams.has( 'wi_task' ) ) { return; }
			url.searchParams.delete( 'wi_task' );
			var qs = url.searchParams.toString();
			window.history.replaceState( null, '', url.pathname + ( qs ? '?' + qs : '' ) + url.hash );
		} catch ( eTaskConsume ) { /* ignore */ }
	}
	function wiTaskNoticeText( key, fallback ) {
		return ( cfg.i18n && cfg.i18n[ key ] ) ? cfg.i18n[ key ] : fallback;
	}
	// #Uebergabe (Nachtrag 2026-11-21, Gegenpruefung): EINE Stelle entscheidet den Satz aus dem
	// Grund des Servers (invalid | expired | user_mismatch). Ohne Grund ist es ein Netzfehler,
	// nicht "abgelaufen", und ein fremdes Konto ist auch keins.
	function wiTaskFailureKey( code ) {
		code = code ? String( code ) : '';
		if ( 'user_mismatch' === code ) { return 'taskForeignAccount'; }
		if ( 'expired' === code || 'invalid' === code ) { return 'taskExpired'; }
		return 'taskOffline';
	}
	function wiTaskNotice( text ) {
		// KEIN leerer Studio-Start und kein automatisches Senden: nur diese eine Zeile. Sie
		// wartet, bis der Verlauf-Restore durch ist, sonst wuerde ein Neuaufbau des Threads sie
		// wieder wegnehmen.
		var tries = 0;
		var show = function () {
			tries++;
			if ( ! wiSessionRestorePending ) {
				appendChatMessage( 'agent', text );
				return;
			}
			if ( tries < 20 ) {
				setTimeout( show, 250 );
			}
		};
		show();
	}
	function wiTaskFailureNotice( err ) {
		var key = wiTaskFailureKey( err && err.code ? err.code : '' );
		var fallback = {
			taskExpired: 'The hand-over has expired or was already used. Please write your last request again.',
			taskForeignAccount: 'This hand-over belongs to a different account. Nothing was sent.',
			taskOffline: 'The connection failed, so the hand-over was not taken. Nothing was sent. Please write your last request again.'
		};
		wiTaskNotice( wiTaskNoticeText( key, fallback[ key ] ) );
	}
	function wiSendSeededTaskOnce() {
		var tries = 0;
		var attempt = function () {
			tries++;
			if ( ! wiSessionRestorePending && wiFluidChatOn() && ! wiAgentBusy() ) {
				var ta = $( 'wi-agent-intent' );
				var text = ( ta && ta.value || '' ).replace( /^\s+|\s+$/g, '' );
				if ( text ) {
					// Derselbe Sendeweg wie Enter und der Senden-Pfeil — nichts neu gebaut.
					doChatTurn( text );
				}
				return;
			}
			if ( tries < 20 ) {
				setTimeout( attempt, 250 );
			}
		};
		attempt();
	}
	function wiSeedTaskFromUrl() {
		if ( wiTaskTakeStarted ) { return false; }
		var key = '';
		try {
			var p = new URLSearchParams( window.location.search );
			key = ( p.get( 'wi_task' ) || '' ).replace( /\s+/g, '' );
		} catch ( eTaskUrl ) {
			key = '';
		}
		if ( ! key ) { return false; }
		wiTaskTakeStarted = true;
		// Adresse zuerst bereinigen: ein zweiter Lauf (F5) findet den Schluessel nicht mehr.
		wiConsumeTaskUrlParam();
		if ( ! /^[a-f0-9]{32}$/.test( key ) ) {
			wiTaskFailureNotice( { code: 'invalid' } );
			return true;
		}
		api( '/task-take', 'POST', { key: key } ).then( function ( data ) {
			var ta = $( 'wi-agent-intent' );
			if ( ! data || true !== data.ok || ! data.text || ! ta ) {
				wiTaskFailureNotice( { code: ( data && data.reason ) ? data.reason : '' } );
				return;
			}
			// value only — never HTML, so the carried sentence cannot inject markup.
			ta.value = String( data.text );
			wiFirstIdeaApplied = true;
			autoGrowIntent( ta );
			wiSyncSendBtn();
			syncWorkflowSteps();
			scheduleSaveSession();
			ta.focus( { preventScroll: true } );
			wiSendSeededTaskOnce();
		} ).catch( function ( err ) {
			wiTaskFailureNotice( err );
		} );
		return true;
	}

	// #A1293: fluid chat layer — one small /agent/chat turn per message, rendered in the existing
	// thread with clickable option chips. Reuses consent, api(), abort, upsertUserPreviewMessage.
	var wiFluidFacts = {}, wiFluidRecent = [];
	// WELCHE FAKTEN DER UEBERGEBENDE AGENT OFFEN LIESS (Befund B8, 2026-12-02): die Liste reist
	// im Uebergabe-Buendel mit und wird hier gehalten, damit sie ein Neuladen ueberlebt. Sie ist
	// KEINE zweite Faktquelle — sie beschreibt nur, was in wiFluidFacts noch leer ist.
	var wiOpenFacts = [];
	// FLUSSVERLUST (Tobias 2026-08-13, wörtlich: "da hab ich das eingefügt im Ganzen und er hat dann
	// zwei Prompt später wieder nicht verstanden, um was es geht. Das ist dann ein Verlust des
	// Flusses und das merken die Leute.")
	//
	// Gemessen an diesem Code, nicht geraten: der Verlauf wird nach ANZAHL gekürzt, nicht nach
	// Umfang. Sechs Einträge sind DREI Wechsel, und jeder Zug legt zwei ab. Wer sein fertiges
	// Konzept im ersten Zug einfügt, verliert es beim VIERTEN Absenden:
	//
	//   Zug 1  Einträge 1..1   das Konzept ist dabei
	//   Zug 2  Einträge 1..3   dabei
	//   Zug 3  Einträge 1..5   dabei
	//   Zug 4  Einträge 2..7   DRAUSSEN — und genau dann fragt er "worum ging es?"
	//
	// Das Modell hat nichts vergessen, es hat den Text nie bekommen. Was jeden Zug überlebt, sind
	// die FAKTEN — aber nur, was in ihnen gelandet ist; alles andere ist an dieser Stelle weg.
	//
	// Der Anker ist kein neuer Einfall: die öffentliche Seite hat genau diesen Fall am selben Tag
	// gelöst (wipHistoryForRequest() in wi-prompter.js, an einer echten Gastgeberin nachgezählt —
	// sie bat "bitte lese das oben aus dem verlauf", und ihr Text war seit zwei Zügen nicht mehr
	// dabei). Hier steht dieselbe Regel, mit denselben Grenzen: der ERSTE ausführliche Beitrag des
	// Gastgebers bleibt vorn stehen, solange das Gespräch läuft.
	//
	// Bewusst der ERSTE und nicht der längste: er ist die Eröffnung — das, was der Gastgeber als
	// Aufgabe hingelegt hat — und er bleibt über das ganze Gespräch derselbe. Mit "der längste"
	// wandert der Anker mit und lässt die frische Eröffnung trotzdem herausfallen.
	//
	// Das Fenster bleibt bei sechs. Es zu vergrößern wäre die teure Antwort auf ein Problem, das
	// ein einziger Anker löst — und jeder zusätzliche Eintrag reist bei JEDEM Zug erneut mit.
	var WI_RECENT_KEEP = 6;
	var WI_RECENT_ANCHOR_MIN = 200;
	var WI_RECENT_ANCHOR_MAX = 6000;
	function wiRecentForRequest() {
		var keep = wiFluidRecent.slice( -WI_RECENT_KEEP );
		if ( wiFluidRecent.length <= WI_RECENT_KEEP ) { return keep; }
		var dropped = wiFluidRecent.slice( 0, wiFluidRecent.length - WI_RECENT_KEEP );
		var best = '';
		for ( var i = 0; i < dropped.length; i++ ) {
			var turn = dropped[ i ];
			if ( ! turn || 'user' !== turn.role ) { continue; }
			var text = ( turn.content || '' ).toString();
			if ( text.length >= WI_RECENT_ANCHOR_MIN ) { best = text; break; }
		}
		if ( ! best ) { return keep; }
		if ( best.length > WI_RECENT_ANCHOR_MAX ) {
			// An der letzten Wortgrenze abschneiden, damit kein halbes Wort dasteht.
			var cut = best.slice( 0, WI_RECENT_ANCHOR_MAX );
			var space = cut.lastIndexOf( ' ' );
			best = ( space > WI_RECENT_ANCHOR_MAX - 200 ) ? cut.slice( 0, space ) : cut;
		}
		return [ { role: 'user', content: best } ].concat( keep );
	}
	// #E-081 (Tobias 2026-08-05: "der Mensch gewinnt, und er darf nicht neu tippen"): the fields the
	// host set himself. Only the browser knows which pencil he pressed, so the list is kept here and
	// travels with every turn; the server drops any model patch for a field in it. wiPendingFactEditKey
	// holds the field between "pencil pressed" and "message actually sent" — a pencil he abandons must
	// not freeze anything.
	var wiFluidProtected = {}, wiPendingFactEditKey = '';
	// #E-086: renderFactsPanel() only ever received "ready" as a pass-through value from a turn
	// result. Any caller without a turn at hand — the "Yes, use your wording" button — passed {}
	// and silently cleared the "ready to build" mark, even though nothing got worse. Remember the
	// last flag a turn actually reported so those callers can hand it back.
	var wiLastReady = false;
	function wiProtectedList() { return Object.keys( wiFluidProtected ); }
	function wiFluidChatOn() { return ! cfg || cfg.fluidChat !== false; }
	// Deep-Flow finding 1: after a webinar exists the page-review / step navigation lives ONLY in the
	// pinned bottom action bar (Registration / Thank-you / Room / Next pulse / Settings). The chat model
	// keeps re-offering the same buttons as reply chips, which piles a big duplicate cluster into the
	// message. Once the action bar carries those pages, strip page/step-nav chips so the flow stays lean.
	var WI_PAGE_STEP_OPTION_RE = /(registrierungs?seite|registration\s*page|reg[\s-]*page|opt[\s-]*in\s*page|danke[\s-]*seite|dankeseite|thank[\s-]*you|webinar[\s-]*raum|webinarraum|webinar\s*(?:öffnen|oeffnen|ansehen|anzeigen|room|open|view)|open\s*(?:the\s*)?webinar|open\s*room|view\s*(?:the\s*)?(?:page|webinar|room)|(?:seite|page)\s*(?:ansehen|anzeigen|öffnen|oeffnen|view|open)|nächste[rn]?\s*impuls|naechste[rn]?\s*impuls|next\s*(?:pulse|impulse|step)|einstellungen|settings)/i;
	function wiActionBarHasPages() {
		var bar = $( 'wi-agent-actionbar' );
		return !! ( bar && ! bar.hidden && bar.querySelector( '.wi-agent-actionstep--page' ) );
	}
	function wiFilterChatOptions( opts ) {
		if ( ! opts || ! opts.length || ! wiActionBarHasPages() ) { return opts || []; }
		return opts.filter( function ( o ) {
			return ! ( o && WI_PAGE_STEP_OPTION_RE.test( String( o ) ) );
		} );
	}
	// #Ausweich-Chip (Tobias 2026-09-30): der Relay haengt an jede inhaltliche Frage den
	// Ausweich-Chip "Hab ich unten geschrieben". Wer ihn antippt, HAT schon getippt — der Klick
	// muss also den Feldinhalt absenden, nicht das Chip-Label ans Modell schicken (sonst stirbt
	// der getippte Text im geleerten Feld und das Modell fragt erneut). Das Web-Frontend
	// (wi-prompter.js, wipIsLocalOnlyOption/wipHandleLocalOnlyOption) loest das laengst; hier wird
	// dasselbe Muster wortgleich uebernommen. Nur EXAKTE Labels (kein Teilstring-Treffer) — eine
	// echte inhaltliche Antwort darf nie versehentlich lokal beantwortet werden.
	var WI_LOCAL_ONLY_OPTION_PATTERNS = [
		/^hab(e)?\s+ich\s+(unten\s+)?(schon\s+)?(rein)?geschrieben$/,
		/^steht\s+(schon\s+)?unten$/,
		/^(it'?s\s+|i'?ve\s+)?(already\s+)?(written|typed)\s+(it\s+)?(below|in the box)$/,
		// Pruefer-Befund 2026-09-30: die Vergangenheitsform "I wrote it below" ist die im Prompt
		// genannte englische Fassung und fehlte (nur "written/typed" traf) — ein englischer Host
		// verlor damit seinen getippten Text.
		/^i\s+(?:have\s+)?(?:already\s+)?(?:wrote|typed)\s+(?:it\s+)?(?:below|in the box)$/,
		/^ich\s+erg[äa]nze\s+(noch\s+)?(etwas|was)( dazu)?$/,
		/^ich\s+schreib(e)?\s+(noch\s+)?(etwas|was)\s+dazu$/,
		/^ich\s+formuliere\s+(das|es)\s+anders$/,
		/^ich\s+tippe\s+(das|es)?\s*(unten\s+)?selbst$/,
		/^ich\s+schreib'?s\s+(unten\s+)?selbst$/,
		/^i'?ll\s+add\s+something$/,
		/^i'?ll\s+write\s+(that|it)\s+myself$/,
		/^i'?ll\s+(rephrase|reword|formulate)\s+(that|it)\s+differently$/,
		/^i'?ll\s+type\s+it\s+(below\s+)?myself$/
	];
	function wiIsLocalOnlyOption( label ) {
		var t = String( label || '' ).trim().toLowerCase().replace( /[.!]+$/, '' );
		if ( ! t ) { return false; }
		return WI_LOCAL_ONLY_OPTION_PATTERNS.some( function ( re ) { return re.test( t ); } );
	}
	// Feld hat Text -> diesen absenden (doChatTurn raeumt das Feld selbst auf und rendert die
	// Host-Bubble). Feld leer -> nur fokussieren + EINE kurze Statuszeile, KEIN Modell-Zug, die
	// Chips bleiben stehen (damit "tippen, dann Chip" funktioniert).
	function wiHandleLocalOnlyOption() {
		var ta = $( 'wi-agent-intent' );
		if ( ta && String( ta.value || '' ).trim() ) {
			var text = String( ta.value || '' ).trim();
			doChatTurn( text );
			return;
		}
		if ( ta ) { ta.focus(); }
		setStatus( cfg.i18n.typeItBelow || 'Sure, just type it below.' );
	}
	// Tobias 2026-09-15: ein optionaler empfohlener nächster Schritt (res.next_step, neues
	// Server-Feld) wird als EIN hervorgehobener Chip an den Anfang der Options-Zeile gestellt
	// (WP-Admin-Primary). Fehlt das Feld, bleibt alles exakt wie zuvor (Rückwärtskompatibilität).
	function wiRenderChatOptions( opts, nextStep ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var old = thread.querySelector( '.wi-fluid-optrow' );
		if ( old ) { old.remove(); }
		opts = wiFilterChatOptions( opts );
		var step = ( nextStep && String( nextStep ) ) ? String( nextStep ) : '';
		if ( ( ! opts || ! opts.length ) && ! step ) { return; }
		var row = document.createElement( 'div' );
		row.className = 'wi-fluid-optrow';
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin:4px 0 12px;';
		if ( step ) {
			var ns = document.createElement( 'button' );
			ns.type = 'button';
			ns.className = 'button button-primary wi-fluid-optrow__next';
			ns.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;box-shadow:0 1px 0 rgba(0,0,0,.1);font-weight:600;';
			ns.textContent = step;
			ns.addEventListener( 'click', function () { doChatTurn( step, { flowChoice: step } ); } );
			row.appendChild( ns );
		}
		opts.forEach( function ( o ) {
			if ( ! o ) { return; }
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button';
			b.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
			b.textContent = o;
			b.addEventListener( 'click', function () {
				if ( wiIsLocalOnlyOption( o ) ) { wiHandleLocalOnlyOption(); return; }
				// DER FLUSS-RUECKWEG (Tobias 2026-10-06): der Chip meldet sich als Wahl —
				// welcher Schritt war offen (wiChatFlowStep aus der letzten Antwort), welcher
				// Chip wurde gedrueckt. Der Relay rechnet damit exakt statt zu raten.
				doChatTurn( o, { flowChoice: o } );
			} );
			row.appendChild( b );
		} );
		thread.appendChild( row );
	}

	// S9 (Tobias 2026-10-08): die dezente Positions-Zeile kommt seit 2026-11-28 aus dem
	// gemeinsamen Client (assets/wi-flow-client.js, WIFlow.hint). Der eigene Zeichner hier ist
	// entfallen (Schritt 3 in fluss-alle-tueren.md): eine Form, eine Sprache, drei Tueren.


	// WP-3 (2026-09-05): persistenter Datenschutz-Banner. While a privacy question is open
	// (privacy_pending on every chat response — server truth, Prüfer-Befund MEDIUM-3) a small
	// persistent banner shows ONLY the title + the two answer chips + (when resolvable) the manual
	// console import link. The question text is the agent bubble in the thread and is never
	// duplicated in the banner (Prüfer-Befund LOW-4). Unrelated turns run normally to the model
	// (no "Sorry" reask, Regel 4); the banner stays until the server reports privacy_pending:false
	// — the answer (typed or tapped) consumed the hold, or the 30-min TTL expired server-side. It
	// lives outside the option row (wiRenderChatOptions clears .wi-fluid-optrow) so it survives
	// unrelated turns.
	var wiPrivacyBannerEl = null;
	function wiClearPrivacyBanner() {
		if ( wiPrivacyBannerEl && wiPrivacyBannerEl.parentNode ) {
			wiPrivacyBannerEl.parentNode.removeChild( wiPrivacyBannerEl );
		}
		wiPrivacyBannerEl = null;
	}
	function wiRenderPrivacyBanner( options, link ) {
		wiClearPrivacyBanner();
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-privacy-pending';
		wrap.style.cssText = 'border-left:3px solid #d54e21;background:#fdf3ee;border-radius:4px;padding:8px 12px;margin:8px 0;';
		var html = '<div class="wi-privacy-pending__title">' + esc( cfg.i18n.privacyPendingTitle || 'Privacy confirmation pending' ) + '</div>';
		if ( link ) {
			html += '<a class="wi-privacy-pending__link" href="' + escAttr( link ) + '" target="_blank" rel="noopener">' + esc( cfg.i18n.privacyManualImport || 'Manual import' ) + '</a>';
		}
		wrap.innerHTML = html;
		( options || [] ).forEach( function ( o ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button wi-privacy-pending__chip';
			b.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
			b.textContent = o;
			b.addEventListener( 'click', function () {
				wiClearPrivacyBanner();
				doChatTurn( o );
			} );
			wrap.appendChild( b );
		} );
		thread.appendChild( wrap );
		wiPrivacyBannerEl = wrap;
	}
	function wiPrivacyAnswerMatches( text ) {
		if ( ! wiPrivacyBannerEl ) { return false; }
		var t = String( text || '' ).replace( /^\s+|\s+$/g, '' ).toLowerCase();
		var chips = wiPrivacyBannerEl.querySelectorAll( '.wi-privacy-pending__chip' );
		for ( var i = 0; i < chips.length; i++ ) {
			if ( String( chips[ i ].textContent || '' ).trim().toLowerCase() === t ) {
				return true;
			}
		}
		return false;
	}

	// #P129: grouped ask — one turn can carry several questions (e.g. "when" AND "which room"). A flat
	// button row answers only one of them with a single click and hides the rest; real radio/checkbox
	// groups plus a single gated "Continue" fix that. Free text is a real option inside a group ("I'll
	// type it below") instead of a loose field next to the buttons — Tobias: "I don't know when to send
	// it. If I type something below, it skips the question above." While that option is picked nothing
	// is sent: the chat waits in the browser until Continue bundles every group into one message.
	// Shared by the fluid-chat "ask" payload (Aufgabe 1) and the actionbar "More impulses" checklist
	// (Aufgabe 2, F4) so both use the exact same radio/checkbox/free-text/gate behaviour.
	var wiAskSeq = 0;
	function wiSanitizeAskGroups( groups ) {
		var out = [];
		var textUsed = false;
		( groups || [] ).forEach( function ( g ) {
			if ( ! g || ! g.id || ! ( g.options && g.options.length ) ) { return; }
			// #P129 multi-select: `multi: true` (or the older `type: 'checkbox'`) both mean "more than
			// one answer allowed" — rendered as checkboxes with their own gated confirm button (Regel 2)
			// instead of the immediate-on-click single radio pick.
			var multi = !! ( g.multi || 'checkbox' === g.type );
			var type = multi ? 'checkbox' : 'radio';
			var opts = [];
			g.options.forEach( function ( o ) {
				if ( ! o || ! o.id ) { return; }
				// Regel 5: at most ONE free-text option across the whole ask. Extra ones the model
				// sends anyway become plain options instead of leaving the host with two open fields.
				var isText = ( 'text' === o.input ) && ! textUsed;
				if ( isText ) { textUsed = true; }
				opts.push( {
					id: String( o.id ),
					label: o.label || o.id,
					input: isText ? 'text' : null,
					placeholder: o.placeholder || ''
				} );
			} );
			if ( ! opts.length ) { return; }
			out.push( { id: String( g.id ), label: g.label || g.id, type: type, multi: multi, options: opts } );
		} );
		return out;
	}
	function wiAskGroupsHtml( groups, prefix ) {
		var html = '';
		groups.forEach( function ( g, gi ) {
			var name = prefix + '-g' + gi;
			html += '<div class="wi-agent-ask-group" data-group="' + gi + '">';
			html += '<p class="wi-agent-ask-group-label" id="' + name + '-label">' + esc( g.label ) + '</p>';
			html += '<div class="wi-agent-ask-options" role="' + ( g.multi ? 'group' : 'radiogroup' ) + '" aria-labelledby="' + name + '-label">';
			g.options.forEach( function ( o, oi ) {
				var inputId = name + '-o' + oi;
				html += '<label class="wi-agent-ask-option" for="' + inputId + '">';
				html += '<input type="' + ( g.multi ? 'checkbox' : 'radio' ) + '" id="' + inputId + '" name="' + name + '" value="' + escAttr( o.id ) + '">';
				html += '<span class="wi-agent-ask-option-label">' + esc( o.label ) + '</span>';
				html += '</label>';
				if ( o.input ) {
					html += '<input type="text" class="wi-agent-ask-option-input" data-for="' + inputId + '" placeholder="' + escAttr( o.placeholder || '' ) + '" disabled>';
				}
			} );
			html += '</div>';
			// No per-group confirm button: a checkbox group counts as answered as soon as one box
			// sits (Regel 2/3, Tobias 2026-11-23), and stays freely editable until "Continue".
			html += '</div>';
		} );
		return html;
	}
	// Wires groups already in the DOM: reveals/focuses the free-text field for the picked option, keeps
	// "Continue" disabled with an open-questions hint until every group has a valid answer, and — the
	// core of Regel 4 — never calls api()/doChatTurn on its own. Only the Continue click (onSubmit) does.
	function wiBindAskGroups( container, groups, onSubmit ) {
		var submitBtn = container.querySelector( '.wi-agent-ask-submit' );
		var openHint = container.querySelector( '.wi-agent-ask-open-hint' );
		var groupEls = container.querySelectorAll( '.wi-agent-ask-group' );

		function textInputFor( optInput ) {
			return container.querySelector( '.wi-agent-ask-option-input[data-for="' + optInput.id + '"]' );
		}
		function optionFor( g, id ) {
			var found = null;
			g.options.forEach( function ( o ) { if ( o.id === id ) { found = o; } } );
			return found;
		}
		function syncTextVisibility() {
			container.querySelectorAll( '.wi-agent-ask-option-input' ).forEach( function ( ta ) {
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
			// Jede Gruppe misst gleich: mindestens eine Wahl, Freitext gefuellt, wenn er gewaehlt ist.
			// Kein Gruppen-Confirm, keine Sperre (Tobias 2026-11-23).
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
				syncTextVisibility();
				if ( inp.checked ) {
					var ta = textInputFor( inp );
					if ( ta ) { ta.disabled = false; ta.style.display = 'block'; ta.focus(); }
				}
				syncSubmit();
			} );
		} );
		container.querySelectorAll( '.wi-agent-ask-option-input' ).forEach( function ( ta ) {
			ta.addEventListener( 'input', syncSubmit );
			// No 'change'/'blur' send hook here on purpose — typing must never trigger a request.
		} );
		syncTextVisibility();
		syncSubmit();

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
	// Builds one detached <div class="wi-agent-ask"> for a given { groups, submit } payload. Returns
	// null when there is nothing renderable (keeps callers simple: `if ( ! el ) { return; }`).
	function wiCreateAskElement( ask, onSubmit ) {
		var groups = wiSanitizeAskGroups( ask && ask.groups );
		if ( ! groups.length ) { return null; }
		wiAskSeq += 1;
		var prefix = 'wi-ask-' + wiAskSeq;
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-agent-ask';
		wrap.innerHTML = wiAskGroupsHtml( groups, prefix ) +
			'<p class="wi-agent-ask-footer">' +
			'<button type="button" class="button button-primary wi-agent-ask-submit" disabled>' + esc( ( ask && ask.submit ) || cfg.i18n.askContinue || 'Continue' ) + '</button>' +
			'<span class="wi-agent-ask-open-hint" role="status"></span>' +
			'</p>';
		wiBindAskGroups( wrap, groups, onSubmit );
		return wrap;
	}
	// Renders (or, given null/empty, clears) the grouped ask inside the chat thread — the res.ask
	// counterpart to wiRenderChatOptions( [] )/wiRenderChatOptions( opts ) above. Bundles every group's
	// answer into ONE message and sends it through the normal doChatTurn() request (Regel 4: exactly one
	// request, never one per group/keystroke).
	function wiRenderChatAsk( ask ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var oldAsk = thread.querySelector( '.wi-agent-ask' );
		if ( oldAsk ) { oldAsk.remove(); }
		var el = wiCreateAskElement( ask, function ( message ) {
			el.remove();
			doChatTurn( message );
		} );
		if ( ! el ) { return; }
		thread.appendChild( el );
	}
	// #Halt-als-Frage (Punkt 3, gemessen 2026-11-23): ein Halt bei fehlenden Pflichtfeldern
	// (Host-Name, Live-Datum) kommt aus dem Kernel mit res.ask. Statt den Satz als tote
	// Fehlerzeile stehen zu lassen, zeichnet diese Tuer die Karte mit demselben Renderer wie
	// jede Modell-Rueckfrage: Vorschlag zum Antippen, Freitext fuer den eigenen Wert.
	function wiRenderHaltAsk( res ) {
		if ( ! res || ! res.ask || Object.prototype.toString.call( res.ask.groups ) !== '[object Array]' || ! res.ask.groups.length ) {
			return false;
		}
		wiRenderChatAsk( res.ask );
		return true;
	}
	// Task-Loop (Tobias 2026-09-15): "Aufgabe automatisch bis fertig". Der Server-Turn meldet mit
	// res.task_continue, dass die laufende Aufgabe noch Schritte hat; der Client setzt sie dann in
	// verdeckten Turns ([[wi-task-continue]], { hidden:true }) fort, bis sie fertig ist.
	// wiTaskLoopCount ist der Schutz gegen einen Endlos-Loop: nach WI_TASK_LOOP_CAP Fortsetzungen
	// wird angehalten und der Zähler zurückgesetzt. Eine echte Host-Nachricht (doChatTurn ohne
	// { hidden }) setzt den Zähler ohnehin sofort zurück — siehe Kopf von doChatTurn.
	var wiTaskLoopCount = 0;
	// DER FLUSS (Tobias 2026-10-06): der zuletzt offene Register-Schritt. Ein Chip-Klick
	// meldet ihn zusammen mit dem Chip als flow_step/flow_choice — dann rechnet der Relay
	// exakt, statt den Weg aus dem Chip-Text zu erraten.
	var wiChatFlowStep = '';
	// WIEDERAUFNAHME (Tobias 2026-11-28): der geteilte Client fragt beim Laden "wo war ich?".
	// Der Schritt kommt aus dem Relay, nicht aus dem Verlauf dieses Tabs.
	if ( window.WIFlow && window.WIFlow.resume ) {
		window.WIFlow.resume().then( function () {
			// Der Client haelt den Schritt; diese Tuer liest ihn nur noch dort (Schritt 3).
			var s = window.WIFlow.step();
			if ( s.jetzt ) {
				wiChatFlowStep = s.jetzt;
				window.WIFlow.hint( $( 'wi-agent-thread' ) );
			}
		} ).catch( function () { /* Zusaetzliches, nie ein Blocker */ } );
	}
	// DIE STRECKE (Tobias 2026-10-08): welche Route (standard/evergreen) laeuft — aus
	// res.flow.strecke der letzten Antwort, genau wie wiChatFlowStep. Reist als flow_strecke;
	// ohne Strecke in der Antwort wird der alte Stand GELOESCHT (wie beim Schritt).
	var wiChatFlowStrecke = '';
	// DIE SITZUNGS-KENNUNG (Tobias 2026-10-08): dasselbe Muster wie im Prompter
	// (inc/wi-prompter/wi-prompter.js wipFlowSessionId): 16 Byte aus crypto, Hex, einmal
	// erzeugt und in localStorage gemerkt. Der Schlüssel ist je Tuer eigener (der Relay
	// erinnert die Position unter EINER Kennung). Ohne localStorage: keine Kennung — der
	// Relay faellt dann auf die reine Ableitung aus den Fakten zurueck.
	// EINE SITZUNG FUER CHAT UND FLUSS (A1, 06.12.2026): Chat und gemeinsamer Fluss-Client
	// trugen zwei Kennungen (`wiStudioFlowSid_v1` und `wipFlowSid_v1`). Der Chat speicherte
	// die Position unter der einen, `WIFlow.resume()` fragte unter der anderen — die
	// Wiederaufnahme kam leer zurueck (gemessen auf der Zielseite). Jetzt gilt die Kennung
	// des Fluss-Clients, und nur wenn er fehlt, die eigene.
	function wiChatFlowSessionId() {
		try {
			if ( window.WIFlow && window.WIFlow.sessionId ) {
				var gemeinsam = String( window.WIFlow.sessionId() || '' );
				if ( /^[a-f0-9]{8,32}$/i.test( gemeinsam ) ) { return gemeinsam; }
			}
			var k = 'wipFlowSid_v1';
			var v = localStorage.getItem( k );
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
			localStorage.setItem( k, neu );
			return neu;
		} catch ( e ) {
			return '';
		}
	}
	var WI_TASK_LOOP_CAP = 6;
	function doChatTurn( message, opts ) {
		message = ( message || '' ).replace( /^\s+|\s+$/g, '' );
		if ( ! message ) { setStatus( cfg.i18n.emptyIntent || '' ); return; }
		// Task-Loop: jede sichtbare Host-Nachricht (Eingabefeld, Knopf, Chip — alles ohne
		// { hidden }) beendet den automatischen Weiter-Lauf sofort. Nur der interne
		// [[wi-task-continue]] (hidden) läuft weiter, ohne den Zähler zurückzusetzen.
		var hidden = !! ( opts && opts.hidden );
		if ( ! hidden ) { wiTaskLoopCount = 0; }
		// DER FLUSS (Tobias 2026-10-06): ein Chip-Klick meldet den offenen Schritt + den
		// gedrueckten Chip. Getippter Text bleibt unveraendert.
		var flowChoice = ( opts && opts.flowChoice ) ? String( opts.flowChoice ) : '';
		var flowStep = ( flowChoice && wiChatFlowStep ) ? String( wiChatFlowStep ) : '';
		// DIE STRECKE + SITZUNG (Tobias 2026-10-08): die Strecke aus der letzten Antwort,
		// die Sitzung stabil je Browser (Muster wie im Prompter). Beide reisen in JEDEM Zug
		// mit — leere Werte ignoriert der Server (additiv).
		var flowStrecke = wiChatFlowStrecke || '';
		var flowSession = wiChatFlowSessionId();
		// B8 (2026-07-27 test): without the learning-hint checkbox the send/confirm buttons were
		// only greyed out — the message still got echoed into the thread and the box still cleared
		// before the (async) consent gate ran further down. Stop here, before any visible side
		// effect, so nothing moves until the learning notice is checked.
		if ( ! hasConsentUi() ) {
			setStatus( cfg.i18n.consentRequired || cfg.i18n.error );
			scrollConsentUnlockIntoView();
			syncConsentLock();
			return;
		}
		message = wiApplyComposerTargetToMessage( message );
		// OPTIN-35 (Tobias 2026-11-14): die drei freien Antworten sind aufgebraucht und die Seite
		// ist nicht verbunden. Die Frage geht NICHT an den Relay, dort faellt sie. Sie wird
		// gemerkt, die Zeile ueber der Karte sagt, was fehlt, und nach dem Eintragen und
		// Bestaetigen geht genau diese Frage von selbst raus. Der Relay bleibt der Notausgang,
		// falls dieser Merker einmal fehlt. Die Selbstnachfrage desselben Zugs ist ausgenommen:
		// sie ist kein zweiter Zug und darf nicht in der Zeile landen.
		if ( ! hidden && ! ( opts && opts.freeTurnRetry ) && wiFreeTurnsExhausted() ) {
			wiHoldFreeTurn( message, flowChoice, flowStep, flowStrecke );
			return;
		}
		// WP-3: answering an open privacy question (typed or tapped) drops the banner right away —
		// the answer consumes the hold on the server.
		if ( wiPrivacyBannerEl && wiPrivacyAnswerMatches( message ) ) {
			wiClearPrivacyBanner();
		}
		var ta = $( 'wi-agent-intent' );
		var skipEcho = !! ( opts && opts.skipEcho );
		// hidden (Task-Loop): die Nachricht geht normal an /agent/chat, aber es wird kein
		// Host-Bubble gerendert, das Eingabefeld bleibt unangetastet und es wird nichts in die
		// Busy-Queue gelegt (der verdeckte Fortsetzungs-Turn ist ein interner Folgeturn, kein
		// Host-Klick, der auf eine laufende Generation warten müsste).
		if ( ! skipEcho && ! hidden ) {
			upsertUserPreviewMessage( message, message );
			if ( ta ) { ta.value = ''; autoGrowIntent( ta ); syncWorkflowSteps(); }
			// E2: der Datei-Block stand im Feld, das Feld ist jetzt leer — also sind auch die
			// Chips weg. Bleiben liessen sie einen Anhang stehen, der nicht mehr mitreist.
			wiClearPendingFiles();
			// #0§/#busy: a turn reaches the agent only while nothing is in flight. wiAgentBusy()
			// (wiBuilding, previewInFlight, build requests) means the agent is answering about a
			// webinar that does not exist yet — a click during a running generation must never
			// start a second one (sibling of the #0v double-build guard below, on the "just talk"
			// side — 2026-07-28 host confusion). Instead of aborting the in-flight request, the
			// message is queued: it still lands in the thread, only the request waits.
			// wiSetBuilding() calls wiDrainQueuedChatMessages() the moment a build ends;
			// doChatTurn()'s own .finally drains a plain-turn queue the same way.
			if ( wiAgentBusy() ) {
				wiQueuedChatMessages.push( message );
				appendChatMessage( 'agent', cfg.i18n.buildAlreadyRunning || 'I am still building. I will take your answer along.' );
				return;
			}
		}
		wiRenderChatOptions( [] );
		wiRenderChatAsk( null );
		wiSetPendingBuild( null ); // a new message supersedes any pending proposal
		// #E-081: he pressed the pencil for this field and is sending his own words for it now.
		// The field is marked AFTER this turn, never before — his own value reaches the panel
		// through the model's patch, so protecting it up front would block exactly the sentence he
		// just typed. For the same reason an already protected field is released for this one turn.
		var wiEditKey = wiPendingFactEditKey;
		wiPendingFactEditKey = '';
		wiRenderProtectedSuggestion( null );
		// A2 (Tobias 2026-09-15): ein verdeckter Loop-Turn ([[wi-task-continue]]) schreibt NICHTS in
		// wiFluidRecent — sonst trüge der nächste Turn den Marker in `recent` mit, und der Server
		// sendete ihn weiter. Weder der Marker noch ein Ersatztext; die Fortsetzung erreicht den
		// Server allein über das `message`-Feld des laufenden Requests.
		if ( ! hidden ) {
			wiFluidRecent.push( { role: 'user', content: message } );
		}
		setStatus( cfg.i18n.statusSending || cfg.i18n.planning || '' );
		ensureConsent().then( function ( ok ) {
			if ( ! ok ) { return; }
			previewInFlight = true;
			// FIX #sendhang: stamp the owning turn so a flag nobody releases can be recognised as
			// stale by wiAgentBusy() instead of locking the composer for the rest of the session.
			wiChatTurnStartedAt = Date.now();
			wiSyncBusyState();
			var myCtrl = ( typeof AbortController !== 'undefined' ) ? new AbortController() : null;
			previewAbortCtrl = myCtrl;
			// #busy (Prüfer): give the /chat turn the same bounded life as wiBuildFetch — a dead
			// connection would otherwise hold previewInFlight true forever and lock every button.
			var chatDeadline = null;
			if ( myCtrl ) {
				chatDeadline = setTimeout( function () { try { myCtrl.abort(); } catch ( e ) {} }, WI_BUILDING_HARD_CAP_MS + 10000 );
			}
			// Seed the selected campaign into facts so a build → improve targets it.
			var seededId = effectiveSessionWebinarId();
			if ( seededId > 0 && ! wiFluidFacts.existing_webinar_id ) { wiFluidFacts.existing_webinar_id = String( seededId ); }
			// Deep-Flow #4: the UI target OWNS New-vs-Improve. 0 = "Neu erstellen" — a webinar id
			// that merely appears inside the pasted text must never flip us into improve mode.
			if ( ! ( seededId > 0 ) && wiFluidFacts.existing_webinar_id ) { delete wiFluidFacts.existing_webinar_id; }
			// HC source pick: it must NEVER ride as existing_webinar_id (that would mean "edit").
			// It travels as its own source marker instead — the agent exports it and builds a NEW
			// Gutenberg webinar from it (wi_create_webinar with source).
			var srcId = wiSelectedSourceId();
			if ( srcId > 0 ) {
				wiFluidFacts.source_webinar_id = String( srcId );
				if ( wiFluidFacts.existing_webinar_id ) { delete wiFluidFacts.existing_webinar_id; }
				seededId = 0;
			}
			// P126/Regel 3: one label, one meaning. Answering in chat and applying changes
			// are different acts, so they must never show the same busy line — otherwise
			// the host cannot tell whether anything is actually being written.
			wiShowThinking( cfg.i18n.statusChatThinking || '' );
			var wiTurnMessage = message;
			api( '/chat', 'POST', { message: message, facts: wiFluidFacts, recent: wiRecentForRequest(), target_id: seededId, source_id: srcId, protected: wiProtectedList().filter( function ( k ) { return k !== wiEditKey; } ), images: wiPendingImages.map( function ( im ) { return { media_type: im.media_type, data: im.data }; } ), flow_step: flowStep, flow_choice: flowChoice, flow_strecke: flowStrecke, flow_session: flowSession, free_turn_retry: ( opts && opts.freeTurnRetry ) ? 1 : 0 }, myCtrl ? myCtrl.signal : undefined ).then( function ( res ) {
				wiHideThinking();
			if ( res && res.ok ) {
				// DER FLUSS (Tobias 2026-10-06): den offenen Schritt dieser Antwort merken —
				// der naechste Chip-Klick meldet ihn zurueck. Seit 2026-11-28 haelt ihn der
				// gemeinsame Client (WIFlow.adopt); diese Tuer liest nur noch dort (Schritt 3).
				// KEIN flow in der Antwort heisst "kein Register-Schritt" — dann bleibt der
				// alte Stand leer, sonst reiste er bei einem spaeteren Chip faelschlich mit.
				if ( window.WIFlow && window.WIFlow.adopt ) { window.WIFlow.adopt( res ); }
				var wiStepNow = ( window.WIFlow && window.WIFlow.step ) ? window.WIFlow.step() : { jetzt: '', strecke: '' };
				wiChatFlowStep = wiStepNow.jetzt;
				// DIE STRECKE aus derselben Antwort merken — der naechste Zug meldet sie als
				// flow_strecke zurueck. Kein flow => alter Stand wird geleert (wie beim Schritt).
				wiChatFlowStrecke = wiStepNow.strecke;
				// Images rode along with THIS message — but only clear them when the turn
				// actually reached the model. Hold turns (privacy_hold, capacity_notice,
				// license_notice, gentle_pause) return ok:true without ever seeing the
				// images; clearing here would silently drop the host's attachment.
				if ( ! wiTurnHeld( res.note ) ) {
					wiClearPendingImages();
				}
					appendChatMessage( 'agent', wiStripReplyDetails( res.say || '', res ) );
					var thread = $( 'wi-agent-thread' );
					if ( thread && thread.lastElementChild ) {
						thread.lastElementChild.style.whiteSpace = 'pre-wrap';
						wiAppendReplyDetails( thread.lastElementChild, res );
						// Der Hinweis des Relays (update/connect/license) gehoert unter diese Blase.
						wiAppendVersionChips( thread.lastElementChild, res.relay_notice );
						// #Links (Nachtrag 2026-11-21): Link-Zeile und Studio-Knopf aus der Antwort.
						wiAppendResultLinks( thread.lastElementChild, res );
						// OPTIN-35: der Stand des Zaehlers reist mit jeder Antwort mit. Er
						// entscheidet, ob die NAECHSTE Frage gehalten wird, nicht diese.
						if ( res.free_turns ) {
							wiFreeTurns = res.free_turns;
							// 21.11.2026: der Zaehler aendert sich auch bei offener Karte, etwa wenn das
							// 24-Stunden-Fenster ablaeuft. Ohne diesen Zug bliebe der Kopf beim alten Stand.
							wiSyncConnectHead();
						}
						// Sperre (Tobias 2026-11-09): kommt der Hinweis mit der Antwort, gilt sie
						// ab jetzt auch hier, nicht nur beim Banner oben.
						wiApplyVersionBlock( res.relay_notice );
						// Sperre im Verlauf (Tobias 2026-11-11): die Blase, die die Wand erklaert,
						// wird gemerkt und nach dem Verbinden ohne Neuladen wieder entfernt.
						if ( 'free_allowance_used' === res.note ) {
							wiLastBlockedMessage = wiTurnMessage;
							thread.lastElementChild.setAttribute( 'data-wi-gate-note', '1' );
							wiPlaceConnectNote();
						}
					}
					// §11u Befund 3: der Host tippt nicht zweimal. Hat der Server eine echte
					// Modell-Antwort geliefert und daraus nichts uebernommen (res.retry_turn), fragt
					// die Seite DIESELBE Nachricht einmal von selbst nach. Der Merker haelt es bei
					// einem Versuch je Nachricht, auch wenn der Host sie spaeter erneut sendet.
					if ( res.retry_turn && ! hidden && message && message !== wiRetryTurnFor ) {
						wiRetryTurnFor = message;
						window.setTimeout( function () {
							if ( wiAgentBusy() ) { return; }
							// freeTurnRetry: derselbe Zug, kein zweiter. Der lokale Zaehler der
							// freien Antworten bleibt dadurch stehen (Gegenpruefung 14.11.2026).
							doChatTurn( message, { skipEcho: true, freeTurnRetry: true } );
						}, 0 );
					}
					// A2: auch die Antwort eines verdeckten Loop-Turns bleibt aus wiFluidRecent —
					// die sichtbare Blase steht im threadLog, aber die Modell-Historie trägt den
					// internen Loop-Ablauf nicht mit.
					if ( ! hidden ) {
						wiFluidRecent.push( { role: 'assistant', content: res.say || '' } );
					}
					if ( res.facts ) {
						// AUFGABENLISTE MERGEN (Prüfer-Befund B2): der Modell-Patch ERSETZT sonst
						// die Liste und holt einen lokal getickten Posten zurueck. Lokal
						// fertig+bestätigte Posten bleiben anhand ihrer stabilen Kennung erhalten.
						if ( res.facts.tasks !== undefined ) {
							res.facts.tasks = wiMergeTasksLocal( res.facts.tasks, wiFluidFacts.tasks );
						} else if ( Array.isArray( wiFluidFacts.tasks ) && wiFluidFacts.tasks.length ) {
							res.facts.tasks = wiFluidFacts.tasks;
						}
						wiFluidFacts = res.facts;
						syncManualCreateLink();
					}
					// #E-081: now that his own wording is in the panel, it is his — from the next
					// turn on no model patch touches this field without asking.
					//
					// Only single-value fields (Prüfer-Befund 2). The lists — notes, key_points,
					// mail_notes, testimonials — carry a pencil too, but they GROW: the merge appends
					// to them, and the one-visible-question below can only offer a single value. A
					// protected list would silently stop growing with no way out, which is exactly the
					// "I told you that already" the append-only ledger was built against.
					//
					// Notice turns (relay capacity / licence) answer ok:true with the facts UNCHANGED
					// — his sentence never arrived, so freezing the old value here would be a lie.
					if ( wiEditKey && 'capacity_notice' !== res.note && 'license_notice' !== res.note && 'free_allowance_used' !== res.note ) {
						var wiEditVal = wiFluidFacts[ wiEditKey ];
						if ( 'string' === typeof wiEditVal || 'number' === typeof wiEditVal ) {
							wiFluidProtected[ wiEditKey ] = true;
						}
					}
					// #E-013 Teil 1: every turn re-reads the campaign fresh server-side — carry that
					// ground truth into the panel too, not just into the model's own prompt.
					wiSetTargetCampaignTruth( res.target_campaign );
					renderFactsPanel( wiFluidFacts, { ready: !! res.ready } );
					// BAROMETER: drawn from the same turn that produced the facts, so the stage and the
					// panel never disagree. An empty or unknown stage leaves the display untouched.
					wiUpdateQualityBarometer( res.quality_stage || '', res.quality_next || '' );
					// Phase 2 (2026-08-31): der Offline-Hinweis, wenn der volle Prompt nicht geladen
					// werden konnte (Relay down). "prüfe jetzt ob online" holt ihn neu.
					wiPromptOfflineBanner( !! res.prompt_offline );
					maybeShowFactsSidebarHint();
					// #P129: a turn with several questions ("when" AND "which room") comes back as
					// res.ask.groups — render the gated radio/checkbox groups instead of one flat
					// button row. Older/simple turns keep sending a flat res.options array and render
					// exactly as before (abwärtskompatibel).
					// WP-3 (Prüfer-Befund MEDIUM-3): the banner follows the SERVER truth — every chat
					// response carries `privacy_pending`. A fresh hold (note=privacy_hold) renders it
					// with the new question's chips instead of a plain option row (the question text
					// is the agent bubble above, never duplicated — Prüfer-Befund LOW-4); an unrelated
					// turn while a hold is open keeps the banner and renders the model's own options
					// below it; privacy_pending:false — e.g. the free answer "nimm sie raus" consumed
					// the hold on the server — hides it. The 30-min TTL is enforced server-side
					// (wi_agent_privacy_pending), so no local timer is needed here.
					var wiHoldOpen = !!( res && res.privacy_pending === true );
					var wiFreshHold = wiHoldOpen && res.note === 'privacy_hold';
					if ( wiFreshHold ) {
						wiRenderChatAsk( null );
						wiRenderChatOptions( [] );
						wiRenderPrivacyBanner( res.options, res.privacy_link );
					} else {
						if ( ! wiHoldOpen ) {
							wiClearPrivacyBanner();
						}
						// c2/c3 (Tobias 2026-09-09): "ja, ich baue" ist die Antwort — keine zweite
						// Fragerunde, während der Build anläuft. Der Spinner läuft weiter; mitgelieferte
						// Optionen/Ask werden verworfen. Echte Ob/Was-Gabelungen ohne res.build bleiben
						// unberührt (die else-Zweige rendern sie unverändert).
						if ( res.build && res.build.action ) {
							wiRenderChatAsk( null );
							wiRenderChatOptions( [] );
						} else if ( res.ask && res.ask.groups && res.ask.groups.length ) {
							wiRenderChatOptions( [] );
							wiRenderChatAsk( res.ask );
						} else {
							wiRenderChatAsk( null );
							wiRenderChatOptions( res.options || [], res.next_step );
						}
					}
					// S9 (Tobias 2026-10-08): die Positions-Zeile aus DIESER Antwort — unter der
					// letzten Antwort und den Chips. Seit 2026-11-28 zeichnet sie der gemeinsame
					// Client (WIFlow.hint), dieselbe Form wie im Prompter und im Mini (Schritt 3).
					if ( window.WIFlow && window.WIFlow.hint ) { window.WIFlow.hint( $( 'wi-agent-thread' ) ); }
					// #E-081, second half: the model had a different wording for a field the host set
					// himself. It was NOT applied — it is offered once, in his own view, with a yes.
					// Rendered AFTER the option chips on purpose: both live in the same thread, and
					// this way the question about his own words stands last, closest to the composer.
					wiRenderProtectedSuggestion( res.protected_suggest || null );
					setStatus( '' );
					wiLockTargetPill();
					if ( res.build && res.build.action ) {
						// Explicit yes ("ja bau es") — turn facts into one canonical intent and run
						// the existing preview → apply pipeline so a real webinar is created/updated.
						wiSetPendingBuild( null );
						wiRunBuildHandoff( res.build );
					} else {
						// Ready but not yet confirmed: light up "Confirm & apply" as the manual affordance.
						wiSetPendingBuild( res.ready ? { action: wiFluidFacts.existing_webinar_id ? 'improve' : 'create' } : null );
						updateConfirmButtonVisual();
					}
					scheduleSaveSession();
					// Task-Loop (Tobias 2026-09-15): "Aufgabe automatisch bis fertig". Sagt der
					// Server (res.task_continue), dass die laufende Aufgabe noch Schritte hat, wird
					// sie in verdeckten Turns weitergeschrieben — ohne dass ein Host-Bubble
					// erscheint. Stopp NUR bei echten Frage-Signalen (res.ask-Gruppen, res.ask_field,
					// Datenschutz-Hold, res.build) und hart über WI_TASK_LOOP_CAP. res.options allein
					// stoppt NICHT (B3, Tobias 2026-09-15): dort hängt der Server bewusst
					// Aufgaben-Chips an, an denen der Loop nicht hängen bleiben soll.
					var wiTaskHasQuestion = !! ( res.ask && res.ask.groups && res.ask.groups.length )
						|| !! ( res.ask_field )
						|| !! ( res.build && res.build.action );
					if ( res && res.task_continue && ! wiTaskHasQuestion && res.privacy_pending !== true ) {
						wiTaskLoopCount = ( wiTaskLoopCount || 0 ) + 1;
						if ( wiTaskLoopCount > WI_TASK_LOOP_CAP ) {
							wiTaskLoopCount = 0;
						} else {
							wiShowThinking( ( cfg.i18n.taskWorking || 'Working on:' ) + ' ' + ( res.task_label || '' ) );
							// setTimeout(0): erst nach .finally (wiHideThinking/previewInFlight=false)
							// weiterlaufen, damit der nächste Turn nicht in die Busy-Queue fällt.
							setTimeout( function () { doChatTurn( '[[wi-task-continue]]', { hidden: true } ); }, 0 );
						}
					}
				} else {
					// Deep-Flow finding 3: a non-ok chat turn (e.g. server hiccup) stays friendly and
					// retryable — never dump res.error ("internal server error") into the thread.
					try { if ( window.console && console.warn ) { console.warn( '[WI Agent] chat not ok', res ); } } catch ( e ) {}
					wiChatFailure( message, ( res && res.error ) ? new Error( String( res.error ) ) : null );
				}
			} ).catch( function ( err ) {
				if ( myCtrl && myCtrl.signal && myCtrl.signal.aborted ) {
					// FIX #sendhang: an aborted turn still owns the flag — release it here too.
					// Previously only the .finally touched it, so any path that ended without a
					// matching controller left previewInFlight true and swallowed every later send.
					if ( wiReleaseChatTurn( myCtrl ) ) { wiSyncBusyState(); }
					return;
				}
				if ( ! hidden && wiChatAuthFailure( message, err, { flowChoice: flowChoice, flowStep: flowStep, flowStrecke: flowStrecke } ) ) { return; }
				wiChatFailure( message, err );
			} ).finally( function () {
				wiHideThinking();
				if ( chatDeadline ) { clearTimeout( chatDeadline ); }
				// FIX #sendhang: one release, every path (resolve, reject, abort, no AbortController).
				wiReleaseChatTurn( myCtrl );
				wiSyncBusyState();
				// #busy: a message queued while a plain turn (not a build) was running must still
				// go out once it is done — wiSetBuilding() only drains after a build. The
				// wiAgentBusy() guard keeps the queue held while a build is still running.
				if ( ! wiAgentBusy() && wiQueuedChatMessages.length ) {
					wiDrainQueuedChatMessages();
				}
			} );
		} );
	}
	// BAROMETER (Tobias 2026-08-13, "ran und promter ins plugin") — four calm stages instead of a
	// percentage. Tobias 2026-07-30 on why it exists: "ein Grund weiterzumachen mit den nervigen
	// Fragen". The model judges its OWN material every turn and sends quality_stage/quality_next
	// (see BAROMETER in WI_AGENT_CHAT_SYSTEM_PROMPT, inc/wi-agent-chat.php); nothing here judges
	// anything, this only draws what came back.
	var wiQualityOrder = [ 'grundgeruest', 'brauchbar', 'persoenlich', 'trifft' ];
	var wiQualityStage = null;
	var wiQualityNext = '';
	// "er bewertet, bis er selbst wählt" (Tobias 2026-07-30): one click on a stage freezes the
	// host's own judgement. The automatic estimate keeps arriving and is remembered in
	// wiQualityAutoStage, so "let it estimate again" does not need a fresh model turn.
	var wiQualityManual = false;
	var wiQualityAutoStage = null;
	var wiQualityAutoNext = '';

	// #E-171: a fresh chat has no estimate yet. Nothing ever set the wrapper back to hidden, so the
	// stage of the chat we just left kept standing over an empty panel — and captureAgentSession()
	// wrote that foreign stage into the NEW session, which made it stick. Cleared wherever the facts
	// are cleared, and before a loaded session applies its own (or has none).
	function wiResetQualityBarometer() {
		wiQualityStage = null;
		wiQualityNext = '';
		wiQualityManual = false;
		wiQualityAutoStage = null;
		wiQualityAutoNext = '';
		var wrap = $( 'wi-agent-quality' );
		if ( wrap ) {
			wrap.hidden = true;
			var stages = wrap.querySelectorAll( '.wi-agent-quality__stage' );
			Array.prototype.forEach.call( stages, function ( el ) {
				el.classList.remove( 'is-reached' );
				el.classList.remove( 'is-current' );
				el.setAttribute( 'aria-pressed', 'false' );
			} );
			var curEl = $( 'wi-agent-quality-current' );
			if ( curEl ) { curEl.hidden = true; curEl.textContent = ''; }
		}
		var nextEl = $( 'wi-agent-quality-next' );
		if ( nextEl ) { nextEl.textContent = ''; }
		var modeEl = $( 'wi-agent-quality-mode' );
		if ( modeEl ) { modeEl.hidden = true; }
		var autoBtn = $( 'wi-agent-quality-auto' );
		if ( autoBtn ) { autoBtn.hidden = true; }
	}

	// G6 (2. Fix-Runde, 2026-09-08): liest den AKTUELLEN Status (Stufe .is-current) in den
	// kollabierten Badge. Eine Quelle fuer Badge und Stufe (beide aus el.textContent), damit
	// sie nie auseinanderlaufen — auch nicht nach einem Re-Render des Barometers.
	function wiRefreshQualityBadge() {
		var curEl = $( 'wi-agent-quality-current' );
		if ( ! curEl ) { return; }
		var curStage = $( 'wi-agent-quality' ) ? document.querySelector( '#wi-agent-quality .wi-agent-quality__stage.is-current' ) : null;
		curEl.textContent = curStage ? ( curStage.textContent || '' ).trim() : '';
		curEl.hidden = ! curEl.textContent;
	}

	function wiRenderQualityBarometer( stage, nextHint ) {
		var wrap = $( 'wi-agent-quality' );
		if ( ! wrap || ! stage || wiQualityOrder.indexOf( stage ) === -1 ) { return; }
		wiQualityStage = stage;
		wiQualityNext = nextHint || '';
		wrap.hidden = false;
		var reached = wiQualityOrder.indexOf( stage );
		var stages = wrap.querySelectorAll( '.wi-agent-quality__stage' );
		Array.prototype.forEach.call( stages, function ( el ) {
			var idx = wiQualityOrder.indexOf( el.getAttribute( 'data-stage' ) );
			el.classList.toggle( 'is-reached', idx > -1 && idx <= reached );
			el.classList.toggle( 'is-current', idx === reached );
			el.setAttribute( 'aria-pressed', idx === reached ? 'true' : 'false' );
		} );
		// G6 (2026-09-08, Diktat Tobias): der aktuelle Status steht im kollabierten Badge.
		wiRefreshQualityBadge();
		var nextEl = $( 'wi-agent-quality-next' );
		if ( nextEl ) { nextEl.textContent = wiQualityNext; }
		var modeEl = $( 'wi-agent-quality-mode' );
		if ( modeEl ) { modeEl.hidden = ! wiQualityManual; }
		var autoBtn = $( 'wi-agent-quality-auto' );
		if ( autoBtn ) { autoBtn.hidden = ! wiQualityManual; }
	}

	function wiUpdateQualityBarometer( stage, nextHint ) {
		if ( ! stage || wiQualityOrder.indexOf( stage ) === -1 ) { return; }
		// A barometer that only ever climbs is a decoration. It may fall — that is the honest signal
		// when the host replaces his own wording with something thinner — but it is remembered as the
		// automatic value either way, so switching back from a manual pick lands on the real estimate.
		wiQualityAutoStage = stage;
		wiQualityAutoNext = nextHint || '';
		if ( wiQualityManual ) { return; }
		wiRenderQualityBarometer( stage, nextHint );
	}

	// Phase 2 (2026-08-31): der Offline-Hinweis (Relay down -> schlanker Prompt). Ein "prüfe jetzt
	// ob online"-Knopf raeumt die Sperre und holt den vollen Prompt neu.
	function wiPromptOfflineBanner( offline ) {
		var existing = document.getElementById( 'wi-prompt-offline-banner' );
		if ( ! offline ) {
			if ( existing && existing.parentNode ) { existing.parentNode.removeChild( existing ); }
			return;
		}
		if ( existing ) { return; }

		var i18n = ( cfg && cfg.i18n ) ? cfg.i18n : {};
		var banner = document.createElement( 'div' );
		banner.id = 'wi-prompt-offline-banner';
		banner.setAttribute( 'role', 'status' );
		banner.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:10px;margin:0 0 12px;padding:10px 14px;background:#fff7e6;border:1px solid #e6a700;border-radius:6px;color:#5c4500;font-size:13px;line-height:1.4;';

		var text = document.createElement( 'span' );
		text.textContent = i18n.offlineNotice || 'Offline — erwarte nichts Großartiges, prüfe jetzt ob online.';

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.textContent = i18n.checkOnline || 'Prüfe jetzt ob online';
		btn.style.cssText = 'flex:0 0 auto;padding:6px 12px;background:#0a7cff;color:#fff;border:0;border-radius:4px;cursor:pointer;font-size:13px;';
		btn.addEventListener( 'click', function () {
			btn.disabled = true;
			api( '/prompt-retry', 'POST', {} ).then( function ( r ) {
				if ( r && r.online ) {
					wiPromptOfflineBanner( false );
				} else {
					btn.disabled = false;
					text.textContent = i18n.stillOffline || 'Immer noch offline — versuch es gleich noch einmal.';
				}
			} ).catch( function () {
				btn.disabled = false;
				text.textContent = i18n.stillOffline || 'Immer noch offline — versuch es gleich noch einmal.';
			} );
		} );

		banner.appendChild( text );
		banner.appendChild( btn );

		var thread = $( 'wi-agent-thread' );
		if ( thread && thread.parentNode ) {
			thread.parentNode.insertBefore( banner, thread );
		} else {
			document.body.appendChild( banner );
		}
	}

	( function wiWireQualityBarometer() {
		var wrap = $( 'wi-agent-quality' );
		if ( ! wrap ) { return; }
		var stages = wrap.querySelectorAll( '.wi-agent-quality__stage' );
		Array.prototype.forEach.call( stages, function ( el ) {
			function pick() {
				wiQualityManual = true;
				wiRenderQualityBarometer( el.getAttribute( 'data-stage' ), '' );
				scheduleSaveSession();
			}
			el.addEventListener( 'click', pick );
			el.addEventListener( 'keydown', function ( ev ) {
				if ( 'Enter' === ev.key || ' ' === ev.key ) { ev.preventDefault(); pick(); }
			} );
		} );
		var autoBtn = $( 'wi-agent-quality-auto' );
		if ( autoBtn ) {
			autoBtn.addEventListener( 'click', function () {
				wiQualityManual = false;
				if ( wiQualityAutoStage ) {
					wiRenderQualityBarometer( wiQualityAutoStage, wiQualityAutoNext );
				} else {
					var modeEl = $( 'wi-agent-quality-mode' );
					if ( modeEl ) { modeEl.hidden = true; }
					autoBtn.hidden = true;
				}
				scheduleSaveSession();
			} );
		}
	} )();

	// Persistent right-side facts panel — human-readable labels, updates live from res.facts.
	function wiFactLabels() { return ( cfg.i18n && cfg.i18n.factLabels ) ? cfg.i18n.factLabels : {}; }
	function wiFactValues() { return ( cfg.i18n && cfg.i18n.factValues ) ? cfg.i18n.factValues : {}; }
	function wiFactDisplay() { return ( cfg.i18n && cfg.i18n.factDisplay ) ? cfg.i18n.factDisplay : {}; }
	function wiDurationUnits() { return ( cfg.i18n && cfg.i18n.durationUnit ) ? cfg.i18n.durationUnit : {}; }
	function wiLanguageNames() { return ( cfg.i18n && cfg.i18n.languageNames ) ? cfg.i18n.languageNames : {}; }
	// Formatquelle = HOST-Sprache (Entscheidung 4, Tobias 2026-11-23): das Panel ist die
	// Oberflaeche des Gastgebers, also liest er "22. September 2026" bei deutschem Panel, auch
	// wenn das Webinar englisch ist. Die eine Quelle ist dieselbe wie Punkt 1 (Profil, sonst
	// Seite), geliefert als cfg.i18n.factLocale. Die Webinar-Sprache bleibt Rueckfall, damit
	// eine aeltere Fassung ohne das Feld nichts verliert.
	function wiFactLocale() {
		var host = ( cfg.i18n && cfg.i18n.factLocale ) ? String( cfg.i18n.factLocale ) : '';
		if ( host ) { return host; }
		var l = ( wiFluidFacts && wiFluidFacts.language ) ? String( wiFluidFacts.language ) : '';
		var region = { de: 'de-DE', en: 'en-US', es: 'es-ES', fr: 'fr-FR', it: 'it-IT', nl: 'nl-NL', zh: 'zh-CN', pt: 'pt-PT', ja: 'ja-JP', ru: 'ru-RU' };
		return region[ l ] || l || 'en';
	}
	var wiFactSnapshot = {};
	// Audience "instinct" (Gespür) lives as a collapsed entry in the right facts panel, not as a
	// big in-card box. Captured from the latest plan's understanding_card audience section; falls
	// back to the short audience fact collected in chat. Correctable via chat (info-icon hints it).
	var wiAudienceInstinct = null;
	var wiInstinctOpen = false;
	var wiInstinctLastHtml = '';
	function wiCaptureAudienceInstinct( card ) {
		if ( ! card || ! card.sections || ! card.sections.length ) { return; }
		for ( var i = 0; i < card.sections.length; i++ ) {
			var s = card.sections[ i ];
			if ( s && 'audience' === s.id && s.lines && s.lines.length ) {
				wiAudienceInstinct = { lines: s.lines.slice() };
				return;
			}
		}
	}
	function wiAudienceInstinctLines( facts ) {
		if ( wiAudienceInstinct && wiAudienceInstinct.lines && wiAudienceInstinct.lines.length ) {
			return wiAudienceInstinct.lines;
		}
		if ( facts && facts.audience ) { return [ String( facts.audience ) ]; }
		return [];
	}
	function renderAudienceInstinct( facts ) {
		var host = $( 'wi-agent-instinct' );
		if ( ! host ) { return; }
		var lines = wiAudienceInstinctLines( facts || wiFluidFacts );
		if ( ! lines.length ) {
			if ( wiInstinctLastHtml !== '' ) { host.innerHTML = ''; wiInstinctLastHtml = ''; }
			host.hidden = true;
			return;
		}
		var label   = cfg.i18n.audienceInstinctLabel || 'How we sense your audience';
		var hint    = cfg.i18n.audienceInstinctHint || 'our first impression. Does it fit?';
		var correct = cfg.i18n.audienceInstinctCorrect || 'Not quite? Tell me in the chat what to change and I’ll adjust the audience.';
		var html = '<details class="wi-agent-instinct"' + ( wiInstinctOpen ? ' open' : '' ) + '>';
		html += '<summary class="wi-agent-instinct__summary">';
		html += '<span class="wi-agent-instinct__label">' + esc( label ) + '</span>';
		html += '<span class="wi-agent-instinct__info" role="img" tabindex="0" aria-label="' + escAttr( hint ) + '" title="' + escAttr( hint ) + '">&#9432;</span>';
		html += '</summary>';
		html += '<div class="wi-agent-instinct__body"><ul class="wi-agent-instinct__list">';
		lines.forEach( function ( line ) { html += '<li>' + esc( line ) + '</li>'; } );
		html += '</ul><p class="wi-agent-instinct__correct">' + esc( correct ) + '</p></div>';
		html += '</details>';
		host.hidden = false;
		if ( html === wiInstinctLastHtml ) { return; }
		host.innerHTML = html;
		wiInstinctLastHtml = html;
		var det = host.querySelector( 'details' );
		if ( det ) { det.addEventListener( 'toggle', function () { wiInstinctOpen = det.open; } ); }
	}
	// P2.7: the facts panel is the END STATE, not a change log. Drop change-protocol lines the model
	// sometimes appends to notes/mail_notes ("Korrigiert: …", "CTA korrigiert", "Removed X",
	// "Changed Y to Z", "Aktualisiert: …") so only the final values remain.
	// Weak markers only count as a change-log line when they START the line ("Update: …", "Note: …").
	var WI_FACT_CHANGELOG_START_RE = /^\s*(hinweis|update[d]?|note[d]?|fixed|adjusted|angepasst)\b\s*[:\-–—]?/i;
	// Strong change verbs mark a protocol line anywhere they appear ("CTA korrigiert", "18-Uhr-Slot gestrichen").
	var WI_FACT_CHANGELOG_ANY_RE = /\b(korrigiert|korrektur|geändert|geaendert|entfernt|gestrichen|aktualisiert|corrected|changed|removed|deleted|replaced)\b/i;
	function wiCleanFactList( arr ) {
		return arr.filter( function ( item ) {
			var s = ( item == null ? '' : String( item ) ).trim();
			if ( ! s ) { return false; }
			if ( WI_FACT_CHANGELOG_START_RE.test( s ) ) { return false; }
			if ( WI_FACT_CHANGELOG_ANY_RE.test( s ) ) { return false; }
			return true;
		} );
	}
	// §1 Punkt 6, Entscheidung D (Tobias 2026-11-23): Titel und Thema sind zwei Felder, oft
	// derselbe Wert. Gezeigt wird das Thema dann nicht — verglichen ueber die Anzeigeform,
	// damit Schreibweise und Leerraum nicht als Unterschied zaehlen.
	function wiFactTopicIsTitle( facts ) {
		if ( ! facts ) { return false; }
		var norm = function ( s ) { return String( s == null ? '' : s ).replace( /\s+/g, ' ' ).trim().toLowerCase(); };
		var t = norm( wiFactDisplayValue( 'title', facts.title ) );
		var p = norm( wiFactDisplayValue( 'topic', facts.topic ) );
		return t !== '' && t === p;
	}
	function wiFactDisplayValue( key, v ) {
		var values = wiFactValues();
		if ( values[ key ] && values[ key ][ v ] != null ) { return values[ key ][ v ]; }
		// VV-LOK (2026-09-08, Entscheidung 3): Anzeige-Format je Feld kommt aus der Registry
		// (wi_agent_fact_display_map). Nur die klar rohen Formen werden lokalisiert — ein Wert,
		// der schon eine Zusammenfassung traegt (z. B. "18:00 (not saved yet, the chat says …)"
		// aus wiApplyScheduleTruth()), faellt durch den Format-Filter und bleibt wie er ist.
		var tag = wiFactDisplay()[ key ] || 'text';
		var str = ( v == null ) ? '' : String( v );
		if ( 'iso_date' === tag && /^\d{4}-\d{2}-\d{2}$/.test( str ) ) {
			var dp = str.split( '-' ).map( Number );
			var dd = new Date( dp[ 0 ], dp[ 1 ] - 1, dp[ 2 ], 12, 0, 0 );
			if ( ! isNaN( dd.getTime() ) ) {
				try { return new Intl.DateTimeFormat( wiFactLocale(), { dateStyle: 'long' } ).format( dd ); } catch ( e ) {}
			}
		}
		if ( 'time_hhmm' === tag && /^\d{1,2}:\d{2}(:\d{2})?$/.test( str ) ) {
			var tm = str.split( ':' );
			var tt = new Date( 1970, 0, 1, Number( tm[ 0 ] ), Number( tm[ 1 ] ) || 0, Number( tm[ 2 ] ) || 0 );
			if ( ! isNaN( tt.getTime() ) ) {
				try { return new Intl.DateTimeFormat( wiFactLocale(), { hour: '2-digit', minute: '2-digit' } ).format( tt ); } catch ( e ) {}
			}
		}
		if ( 'timezone_iana' === tag && str.indexOf( '/' ) !== -1 && str.indexOf( '(' ) === -1 ) {
			var tzParts = str.split( '/' );
			return tzParts[ tzParts.length - 1 ].split( '_' ).join( ' ' );
		}
		if ( 'duration_minutes' === tag && /^\d+$/.test( str ) ) {
			var units = wiDurationUnits();
			// Einheit in der Host-Sprache (Entscheidung 4): "60 Minuten" im deutschen Panel.
			var lang  = ( cfg.i18n && cfg.i18n.factHostLang ) ? String( cfg.i18n.factHostLang ) : ( ( wiFluidFacts && wiFluidFacts.language ) ? String( wiFluidFacts.language ) : '' );
			return str + ' ' + ( ( units[ lang ] != null ) ? units[ lang ] : ( units.en || '' ) );
		}
		if ( 'language_code' === tag && /^[a-z]{2,3}([-_][A-Za-z]{2,4})?$/.test( str ) ) {
			try {
				return new Intl.DisplayNames( [ wiFactLocale() ], { type: 'language' } ).of( str.replace( /_/, '-' ) );
			} catch ( e ) {}
			var lnames = wiLanguageNames();
			if ( lnames[ str ] != null ) { return lnames[ str ]; }
		}
		if ( Array.isArray( v ) ) {
			// AO follow-up (2026-07-31): testimonials are {quote,url} objects — the plain
			// join() below would print "[object Object]"; the real HTML rendering (with a
			// clickable source link) happens in wiTestimonialsRowHtml(), this text form is
			// only used for the "did this change" flash and the catch-all present() check.
			if ( 'testimonials' === key ) {
				return v.map( function ( t ) { return t && t.quote ? t.quote : ''; } ).filter( function ( s ) { return s; } ).join( ' · ' );
			}
			var list = ( key === 'notes' || key === 'mail_notes' || key === 'key_points' ) ? wiCleanFactList( v ) : v;
			return list.join( ' · ' );
		}
		if ( v && typeof v === 'object' ) {
			// P1 v4.0 (2026-08-04): facts.schedule is the only nested fact — {instant_access:bool,
			// blocks:[{time,weekdays:[]}]}. The generic object join below would print
			// "true · [object Object]", so giving it a panel label without this would have made a
			// garbage row visible instead of an invisible field. Spell the air times out instead.
			if ( 'schedule' === key ) {
				var parts = [];
				if ( v.instant_access ) { parts.push( cfg.i18n.scheduleInstantAccess || 'Instant access' ); }
				( Array.isArray( v.blocks ) ? v.blocks : [] ).forEach( function ( b ) {
					if ( ! b || ! b.time ) { return; }
					var days = Array.isArray( b.weekdays ) ? b.weekdays.join( ', ' ) : '';
					parts.push( days ? ( b.time + ' (' + days + ')' ) : b.time );
				} );
				return parts.join( ' · ' );
			}
			return Object.keys( v ).filter( function ( kk ) { return v[ kk ] !== '' && v[ kk ] != null; } )
				.map( function ( kk ) { return v[ kk ]; } ).join( ' · ' );
		}
		return String( v );
	}
	// Long narrative fields get their own full-width row; short scalar fields sit 2-up in a grid.
	// reminder_frame (reminder DETAILS) only renders when present — progressive disclosure over the
	// short reminders count. cta_timing is long only when its text is long, else it joins the grid.
	// #E-029 (Tobias 2026-07-30): "das Ziel ... steht da nicht in der Seitenleiste ... es ist der
	// Massstab fuer alles darunter" — goal moved right after topic/title, ahead of audience, so
	// it reads as the yardstick the panel is organized around, not one entry among many.
	// ZWEI-ZIELE (2026-07-30): participant_goal sits directly under goal — same yardstick, other
	// direction (what changes for the participants). Renders only when present, like every row.
	// AO follow-up (2026-07-31): testimonials sits right after key_points — both are the
	// "why should anyone believe this" material, and a real quote from the host's own site
 	// belongs next to the points she makes herself, not buried at the bottom of the panel.
 	// G3 (2026-09-08, Pruefer-Befund, Diktat Tobias): 'accepted_invitation' ist aus der Zeilen-
 	// Anzeige ENTFERNT — der freigegebene Einladungstext erscheint NUR im eigenen Akkordeon
 	// "Invitation texts" (renderInvites, siehe unten). Das ist der beauftragte Ersatz (Diktat:
 	// "Texte gehoeren ins Akkordeon"), kein stiller Verlust; die Zeile waere nur doppelt.
 	var WI_FACT_LONG_ORDER = [ 'title', 'lp_headline', 'topic', 'goal', 'participant_goal', 'audience', 'motivation', 'key_points', 'testimonials', 'commerce', 'cta_timing', 'mail_cta', 'mail_notes', 'notes', 'reference_url', 'reminder_frame' ];
	// C7 (2026-07-27 test): show the webinar duration next to when it starts, once the prompt
	// has set it (facts.duration_minutes — Live default 60, Evergreen: read from the MP4 length).
	// Befund 1d: 'host' and 'client_name' sit next to 'role' on purpose — the three answer one
	// question together ("who is typing, and who is on stage?"), and the host must be able to
	// correct the name with the pencil before he builds, not discover it on the finished page.
	var WI_FACT_SHORT_ORDER = [ 'type', 'start_offset_days', 'duration_minutes', 'reminders', 'mood', 'language', 'existing_webinar_id', 'video', 'speaker', 'guest', 'experience_level', 'tech_comfort', 'role', 'host', 'client_name', 'tone', 'cta_timing' ];
	// A testimonial's whole point is the page it came from — "wie Perplexity es macht" (Tobias
	// 2026-07-31): the quote sits with a small, clickable source label right next to it,
	// pointing at the exact page, never at the homepage. Deliberately narrow: this label only
	// ever appears on facts that were actually read off a page — a fact the host said herself
	// never gets one, because that would be a source we made up.
	function wiFactSourceLabel( url ) {
		try {
			return String( url ).replace( /^https?:\/\//i, '' ).replace( /^www\./i, '' ).replace( /\/.*$/, '' );
		} catch ( e ) {
			return String( url || '' );
		}
	}
	function wiTestimonialsRowHtml( k, list, labels, cls ) {
		var items = ( Array.isArray( list ) ? list : [] ).filter( function ( t ) { return t && t.quote; } );
		if ( ! items.length ) { return ''; }
		var disp = wiFactDisplayValue( k, list );
		var changed = String( wiFactSnapshot[ k ] == null ? '' : wiFactSnapshot[ k ] ) !== String( disp );
		wiFactSnapshot[ k ] = disp;
		var h = '<div class="wi-agent-fact-row ' + cls + ( changed ? ' wi-agent-fact-row--flash' : '' ) + '">';
		h += '<div class="wi-agent-fact-key">' + esc( labels[ k ] || k ) + '</div>';
		h += '<div class="wi-agent-fact-val wi-agent-fact-val--testimonials">';
		items.forEach( function ( t ) {
			// AO follow-up (corrected 2026-07-31): "kind":"name" is a client/employer/teaching-post
			// finding, not a spoken sentence — quotation marks around it would misrepresent it as
			// something someone said. Only a real "quote" gets the blockquote + quotation marks.
			if ( 'name' === t.kind ) {
				h += '<div class="wi-agent-fact-reference-name">' + esc( t.quote ) + '</div>';
			} else {
				h += '<blockquote class="wi-agent-fact-quote">“' + esc( t.quote ) + '”</blockquote>';
			}
			if ( t.url ) {
				h += '<a class="wi-agent-fact-source" href="' + escAttr( t.url ) + '" target="_blank" rel="noopener noreferrer">' + esc( wiFactSourceLabel( t.url ) ) + '</a>';
			}
		} );
		h += '</div>';
		var pencilLabel = ( cfg.i18n.factEditPencil || 'Edit' ) + ' ' + ( labels[ k ] || k );
		h += '<button type="button" class="wi-agent-fact-edit" data-fact-key="' + escAttr( k ) + '" aria-label="' + escAttr( pencilLabel ) + '" title="' + escAttr( pencilLabel ) + '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>';
		h += '</div>';
		return h;
	}
	function wiFactRowHtml( k, v, labels, cls ) {
		if ( 'testimonials' === k ) { return wiTestimonialsRowHtml( k, v, labels, cls ); }
		var disp = wiFactDisplayValue( k, v );
		if ( disp === '' ) { return ''; }
		var changed = String( wiFactSnapshot[ k ] == null ? '' : wiFactSnapshot[ k ] ) !== String( ( Array.isArray( v ) || typeof v === 'object' ) ? disp : v );
		wiFactSnapshot[ k ] = ( Array.isArray( v ) || typeof v === 'object' ) ? disp : v;
		var h = '<div class="wi-agent-fact-row ' + cls + ( changed ? ' wi-agent-fact-row--flash' : '' ) + '">';
		h += '<div class="wi-agent-fact-key">' + esc( labels[ k ] ) + '</div>';
		// X: the real campaign state in brackets behind the title — and nothing at all while no
		// webinar exists, so an empty session never claims a "(Draft)" for something that is not there.
		var valOut = disp;
		if ( 'title' === k ) {
			var titleState = wiWebinarLifecycle();
			if ( 'published' === titleState ) {
				valOut = disp + ' (' + ( cfg.i18n.factsStatusPublished || 'Published' ) + ')';
			} else if ( 'draft' === titleState ) {
				valOut = disp + ' (' + ( cfg.i18n.factsStatusDraft || 'Draft' ) + ')';
			}
		}
		h += '<div class="wi-agent-fact-val">' + esc( valOut ) + '</div>';
		// P3.12: on-hover pencil brings this field into the chat as the edit target + MC options.
		var pencilLabel = ( cfg.i18n.factEditPencil || 'Edit' ) + ' ' + ( labels[ k ] || k );
		h += '<button type="button" class="wi-agent-fact-edit" data-fact-key="' + escAttr( k ) + '" aria-label="' + escAttr( pencilLabel ) + '" title="' + escAttr( pencilLabel ) + '"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>';
		h += '</div>';
		return h;
	}
	// C7 (2026-07-27 test): a free note that clearly restates the Video/room or CTA-timing
	// category read as a contradiction sitting next to a stale/placeholder value for that same
	// category — e.g. "Video/room: decide later" right above a note saying "own MP4 available".
	// Move only the clearly-matching lines into their category, DISPLAY ONLY — the facts object
	// used for the actual build request (wiFluidFacts) is never touched here. Anything that is
	// not a confident match stays a plain note, per "im Zweifel: Notiz stehen lassen".
	var WI_NOTE_TO_VIDEO_RE = /\b(mp4|eigenes\s+video|own\s+(?:recorded\s+)?video|habe\s+(?:ein|einen)\s+video|aufzeichnung\s+vorhanden|recording\s+available|already\s+have\s+a\s+video)\b/i;
	var WI_NOTE_TO_CTA_TIMING_RE = /\b(cta\s+(?:am|at)\s+(?:ende|end)|angebot\s+am\s+(?:ende|schluss)|offer\s+at\s+the\s+end|cta\s+mid[- ]webinar|mid[- ]webinar\s+cta)\b/i;
	// #E-013 Teil 1 (2026-07-29): the model already treats these as two different things —
	// target_campaign.{time,timezone,duration_minutes} is what the campaign really has right now
	// (wi_agent_target_campaign_state(), re-read fresh every turn); facts.{start_time,
	// start_timezone,duration_minutes} is only the host's in-progress WISH for this conversation,
	// not yet written anywhere. The panel used to show only the wish, so an already-set timezone
	// or duration stayed invisible until the host happened to repeat it here (or, worse, an
	// unsaved wish could read exactly like a saved value). Ground truth wins for display; when a
	// real campaign is selected and both exist and differ, show the difference instead of one
	// silently hiding the other. Never fabricates a value for either side — empty stays empty.
	var WI_SCHEDULE_TRUTH_KEYS = { start_time: 'time', start_timezone: 'timezone', duration_minutes: 'duration_minutes' };
	function wiHasValue( v ) {
		if ( v === undefined || v === null || '' === v ) { return false; }
		return ! ( 'number' === typeof v && 0 === v );
	}
	function wiApplyScheduleTruth( facts ) {
		var truth = wiTargetCampaignTruth; // null = no real campaign selected yet (still drafting/creating) — nothing to reconcile against.
		if ( ! truth || ! facts || 'object' !== typeof facts ) { return facts; }
		var display = null;
		var setDisplay = function ( k, v ) {
			if ( v === facts[ k ] ) { return; }
			if ( ! display ) { display = {}; Object.keys( facts ).forEach( function ( kk ) { display[ kk ] = facts[ kk ]; } ); }
			display[ k ] = v;
		};
		Object.keys( WI_SCHEDULE_TRUTH_KEYS ).forEach( function ( factKey ) {
			var truthVal = truth[ WI_SCHEDULE_TRUTH_KEYS[ factKey ] ];
			var hasTruth = wiHasValue( truthVal );
			var wishVal  = facts[ factKey ];
			var hasWish  = wiHasValue( wishVal );
			if ( hasTruth ) {
				var truthStr = String( truthVal );
				if ( hasWish && String( wishVal ) !== truthStr ) {
					var diffTpl = cfg.i18n.factTruthVsWish || '%s (not saved yet, the chat says %s)';
					setDisplay( factKey, diffTpl.replace( '%s', truthStr ).replace( '%s', String( wishVal ) ) );
				} else {
					setDisplay( factKey, truthStr );
				}
			} else if ( hasWish ) {
				// The selected campaign genuinely has nothing stored here yet — the wish is only a
				// draft for the next build, never the value that is actually live right now.
				var draftTpl = cfg.i18n.factWishNotSaved || '%s (not saved yet)';
				setDisplay( factKey, draftTpl.replace( '%s', String( wishVal ) ) );
			}
		} );
		return display || facts;
	}
	function wiFactsForDisplay( facts ) {
		var notesRaw = Array.isArray( facts.notes ) ? facts.notes : [];
		if ( ! notesRaw.length ) { return facts; }
		var display = null;
		var keepNotes = [];
		notesRaw.forEach( function ( note ) {
			var s = ( note == null ? '' : String( note ) ).trim();
			if ( ! s ) { return; }
			if ( WI_NOTE_TO_VIDEO_RE.test( s ) && ! ( facts.video && 'later' !== facts.video ) ) {
				if ( ! display ) { display = {}; Object.keys( facts ).forEach( function ( k ) { display[ k ] = facts[ k ]; } ); }
				display.video = s;
				return;
			}
			if ( WI_NOTE_TO_CTA_TIMING_RE.test( s ) && ! facts.cta_timing ) {
				if ( ! display ) { display = {}; Object.keys( facts ).forEach( function ( k ) { display[ k ] = facts[ k ]; } ); }
				display.cta_timing = s;
				return;
			}
			keepNotes.push( s );
		} );
		if ( ! display ) { return facts; }
		display.notes = keepNotes;
		return display;
	}
	function renderFactsPanel( facts, opts ) {
		opts = opts || {};
		// #E-086: only a caller that really knows the state passes "ready" — remember it, so a
		// caller that has no turn result can hand the last known one back instead of clearing it.
		if ( Object.prototype.hasOwnProperty.call( opts, 'ready' ) ) { wiLastReady = !! opts.ready; }
		var body = $( 'wi-agent-facts-body' );
		var readyEl = $( 'wi-agent-facts-ready' );
		if ( ! body ) { return; }
		facts = wiFactsForDisplay( wiApplyScheduleTruth( facts || {} ) );
		var labels = wiFactLabels();
		var present = function ( k ) {
			var v = facts[ k ];
			if ( v === undefined || v === null || v === '' ) { return false; }
			if ( Array.isArray( v ) && ! v.length ) { return false; }
			return wiFactDisplayValue( k, v ) !== '';
		};
		var ctaLong = present( 'cta_timing' ) && String( wiFactDisplayValue( 'cta_timing', facts.cta_timing ) ).length > 24;
		// §1 Punkt 6, Entscheidung D (Tobias 2026-11-23, gemessen: Titel und Thema standen als
		// zwei Zeilen mit demselben Wert da): das Thema erscheint nur, wenn es sich wirklich vom
		// Titel unterscheidet (Vergleich ueber die ANGEZEIGTE Form, siehe wiFactTopicIsTitle).
		var hideTopic = wiFactTopicIsTitle( facts );
		var seen = {};
		var html = '';
		// Full-width narrative rows.
		WI_FACT_LONG_ORDER.forEach( function ( k ) {
			if ( 'cta_timing' === k && ! ctaLong ) { return; }
			if ( 'topic' === k && hideTopic ) { return; }
			if ( ! present( k ) ) { return; }
			seen[ k ] = 1;
			html += wiFactRowHtml( k, facts[ k ], labels, 'wi-agent-fact-row--full' );
		} );
		// Compact 2-up scalar grid.
		var cells = '';
		WI_FACT_SHORT_ORDER.forEach( function ( k ) {
			if ( 'cta_timing' === k && ctaLong ) { return; }
			if ( 'topic' === k && hideTopic ) { return; }
			if ( ! present( k ) ) { return; }
			seen[ k ] = 1;
			cells += wiFactRowHtml( k, facts[ k ], labels, 'wi-agent-fact-cell' );
		} );
		if ( cells ) { html += '<div class="wi-agent-facts-grid">' + cells + '</div>'; }
		// Catch-all for any future fact key not in either list — never drop it silently.
		// G3 (2. Fix-Runde, 2026-09-08): accepted_invitation wird hier bewusst als "gesehen"
		// markiert, damit der Catch-all ihn NICHT als zweite volle Zeile rendert — er erscheint
		// einzig im Akkordeon "Invitation texts" (renderInvites liest facts.accepted_invitation
		// direkt und bleibt unberuehrt). Ersatz statt doppelt, kein stiller Verlust.
		seen[ 'accepted_invitation' ] = 1;
		// F4: invite_texts ist ein Objekt (Kanal-Map), kein Skalar — nie als Fakten-Zeile rendern;
		// es erscheint einzig im Akkordeon "Invitation texts" (renderInvites liest es direkt).
		seen[ 'invite_texts' ] = 1;
		// THEMA-wi-approved-texts: approved_texts ist ein Objekt (Einheiten-Map), kein Skalar —
		// erscheint einzig im Akkordeon "Approved texts" (renderApprovedTexts liest es direkt).
		seen[ 'approved_texts' ] = 1;
		Object.keys( labels ).forEach( function ( k ) {
			if ( seen[ k ] || ! present( k ) ) { return; }
			html += wiFactRowHtml( k, facts[ k ], labels, 'wi-agent-fact-row--full' );
		} );
		body.innerHTML = html || ( '<p class="wi-agent-facts-empty">' + esc( cfg.i18n.factsPanelEmpty || '' ) + '</p>' );
		wiBindFactEdit();
		wiSetBuildBusy( !! opts.building );
		if ( readyEl ) {
			// X: draft/published no longer sit down here — they stand next to the webinar title,
			// where they read as the state of the WEBINAR. This spot keeps progress only.
			// §1 Punkt 5 (Tobias 2026-11-23): EINE Statuszeile. Waehrend eines Baus fuehrt die
			// Flamme im Thread (wiShowThinking) mit Stufe und Countdown. Der Streifen im Panel
			// schwieg dazu schon immer dasselbe ("Building your webinar…") und faellt darum weg;
			// nach dem Bau zeigt er wieder "Ready to build".
			if ( opts.building ) {
				readyEl.textContent = '';
				readyEl.className = 'wi-agent-facts-panel__ready';
				readyEl.hidden = true;
			} else if ( opts.ready ) {
				// Icon markup ships with the plugin (cfg.icons); textContent would print the
				// tags literally, so this one spot writes markup instead.
				readyEl.textContent = cfg.i18n.factsReadyLabel || 'Ready to build';
				if ( cfg.icons && cfg.icons.check ) {
					readyEl.innerHTML = cfg.icons.check + ' ' + readyEl.innerHTML;
				}
				readyEl.className = 'wi-agent-facts-panel__ready is-ready';
				readyEl.hidden = false;
			} else {
				readyEl.textContent = '';
				readyEl.className = 'wi-agent-facts-panel__ready';
				readyEl.hidden = true;
			}
		}
		renderAudienceInstinct( facts );
		renderPieces( facts );
		renderTasks( facts );
		renderInvites( facts );
		renderApprovedTexts( facts );
	}

	// P6 (2026-09-08) + F4 (THEMA-wi-einladungstexte-speichern-verbessern): das Akkordeon
	// "Einladungstexte" im Backend-Faktenpanel. Zeigt jetzt ein KANAL-Untermenue je abgesegnetem
	// Kanal (facts.invite_texts) statt nur des einen Handoff-Textes. Tobias 2026-09-15: ein
	// Kanal-Klick zeigt die Texte jetzt DIREKT darunter im Faktenpanel (Copy je Sorte + "Alles
	// kopieren", wiShowInviteChannelInFacts) statt ins Chatfenster; der Chat-Umweg bleibt NUR zum
	// Bearbeiten (wiShowInviteTextInChat, display-only, nie KI-Versand). Rueckfall auf den alten
	// Einzeltext (facts.accepted_invitation), solange kein Kanal gespeichert ist.
	function renderInvites( facts ) {
		var body = $( 'wi-agent-invites' );
		var acc = $( 'wi-agent-invites-acc' );
		if ( ! body || ! acc ) { return; }

		var map = ( facts && facts.invite_texts && facts.invite_texts.channels ) ? facts.invite_texts.channels : null;
		var mainChannel = ( facts && facts.invite_texts && facts.invite_texts.main_channel ) ? String( facts.invite_texts.main_channel ) : '';
		var channelKeys = map ? Object.keys( map ) : [];

		if ( channelKeys.length ) {
			// Hauptkanal zuerst, Rest in gespeicherter Reihenfolge.
			var ordered = channelKeys.slice();
			if ( mainChannel && ordered.indexOf( mainChannel ) !== -1 ) {
				ordered = [ mainChannel ].concat( ordered.filter( function ( k ) { return k !== mainChannel; } ) );
			}
			var nav = document.createElement( 'div' );
			nav.className = 'wi-agent-invites-nav';
			var chanLabels = ( facts.invite_texts && facts.invite_texts.labels ) ? facts.invite_texts.labels : {};
			ordered.forEach( function ( ch ) {
				var btn = document.createElement( 'button' );
				btn.type = 'button';
				btn.className = 'wi-agent-invites-chan' + ( ch === mainChannel ? ' wi-agent-invites-chan--main' : '' );
				btn.textContent = wiInviteChannelLabel( ch, chanLabels );
				if ( ch === mainChannel ) {
					btn.setAttribute( 'data-label', cfg.i18n.inviteTextsMain || 'Main' );
				}
				btn.addEventListener( 'click', function () { wiShowInviteChannelInFacts( facts, ch ); } );
				nav.appendChild( btn );
			} );
			body.innerHTML = '';
			body.appendChild( nav );
			// Der zuletzt geoeffnete Kanal bleibt nach einem Fakten-Rerender offen (wie die
			// frueher im Chat festgeklebte Zeile) — sonst kollabiert die Ansicht bei jedem Turn.
			if ( wiOpenInviteChannel && map[ wiOpenInviteChannel ] ) {
				wiShowInviteChannelInFacts( facts, wiOpenInviteChannel );
			}
			body.hidden = false;
			acc.hidden = false;
			return;
		}

		// Kein Kanal gespeichert: alter Einzeltext (Frontend-Handoff) bleibt sichtbar.
		var text = ( facts && facts.accepted_invitation ) ? String( facts.accepted_invitation ).trim() : '';
		if ( ! text ) {
			wiOpenInviteChannel = '';
			body.innerHTML = '';
			body.hidden = true;
			acc.hidden = true;
			return;
		}
		wiOpenInviteChannel = '';
		body.innerHTML = '';
		var legacy = document.createElement( 'p' );
		legacy.className = 'wi-agent-invites-legacy';
		legacy.textContent = text;
		body.appendChild( legacy );
		body.hidden = false;
		acc.hidden = false;
	}

	// THEMA-wi-approved-texts (Tobias 2026-10-05): das Akkordeon "Freigegebene Texte". Zeigt den
	// dauerhaften Besitz der Kampagne (facts.approved_texts) — Titel, Registrierung (Ueberschrift,
	// Beschreibung, ggf. Bullets) und die Mails (Bestaetigung + Erinnerungen). Je Einheit ein
	// Copy-Knopf, dazu "Alles kopieren". Alles ueber textContent, nie ungepruefte Werte ins
	// innerHTML. Erscheint nur, wenn facts.approved_texts da ist.
	function renderApprovedTexts( facts ) {
		var body = $( 'wi-agent-approved' );
		var acc = $( 'wi-agent-approved-acc' );
		if ( ! body || ! acc ) { return; }
		var at = ( facts && facts.approved_texts && 'object' === typeof facts.approved_texts ) ? facts.approved_texts : null;
		if ( ! at ) {
			body.innerHTML = '';
			body.hidden = true;
			acc.hidden = true;
			return;
		}
		var i18n = cfg.i18n || {};
		var groups = [];

		if ( at.title ) {
			groups.push( { label: i18n.approvedTextsTitle || 'Webinar title', blocks: [ { text: String( at.title ) } ] } );
		}

		var reg = ( at.registration && 'object' === typeof at.registration ) ? at.registration : null;
		if ( reg ) {
			var rblocks = [];
			if ( reg.headline ) { rblocks.push( { label: i18n.approvedTextsHeadline || 'Headline', text: String( reg.headline ) } ); }
			if ( reg.description ) { rblocks.push( { label: i18n.approvedTextsDescription || 'Description', text: String( reg.description ) } ); }
			if ( Array.isArray( reg.bullets ) && reg.bullets.length ) {
				rblocks.push( {
					label: i18n.approvedTextsBullets || 'Bullets',
					text: reg.bullets.map( function ( b ) { return '• ' + String( b ); } ).join( '\n' )
				} );
			}
			if ( rblocks.length ) { groups.push( { label: i18n.approvedTextsRegistration || 'Registration page', blocks: rblocks } ); }
		}

		var mails = ( at.mails && 'object' === typeof at.mails ) ? at.mails : null;
		if ( mails ) {
			var order = [ 'signup' ].concat( [ '1', '2', '3', '4', '5' ].filter( function ( k ) { return mails[ k ]; } ) );
			var mblocks = [];
			order.forEach( function ( kind ) {
				var m = mails[ kind ];
				if ( ! m || ( ! m.subject && ! m.body ) ) { return; }
				var label = ( 'signup' === kind )
					? ( i18n.approvedTextsMailSignup || 'Confirmation email' )
					: ( i18n.approvedTextsMailReminder || 'Email %s' ).replace( '%s', kind );
				var text = '';
				if ( m.subject ) { text += ( i18n.approvedTextsSubject || 'Subject' ) + ': ' + String( m.subject ) + '\n'; }
				if ( m.body ) { text += ( m.subject ? '\n' : '' ) + String( m.body ); }
				mblocks.push( { label: label, text: text } );
			} );
			if ( mblocks.length ) { groups.push( { label: i18n.approvedTextsMails || 'Emails', blocks: mblocks } ); }
		}

		if ( ! groups.length ) {
			body.innerHTML = '';
			body.hidden = true;
			acc.hidden = true;
			return;
		}

		var copyBtn = function ( text ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button button-secondary wi-agent-approved__copy';
			b.textContent = i18n.approvedTextsCopy || 'Copy';
			b.addEventListener( 'click', function () {
				wiCopyText( text );
				var old = b.textContent;
				b.textContent = i18n.approvedTextsCopied || 'Copied';
				setTimeout( function () { b.textContent = old; }, 1600 );
			} );
			return b;
		};

		body.innerHTML = '';
		var full = '';
		groups.forEach( function ( group ) {
			var gEl = document.createElement( 'div' );
			gEl.className = 'wi-agent-approved__group';
			var gTitle = document.createElement( 'div' );
			gTitle.className = 'wi-agent-approved__group-title';
			gTitle.textContent = group.label;
			gEl.appendChild( gTitle );

			var groupText = '';
			group.blocks.forEach( function ( block ) {
				groupText += ( groupText ? '\n\n' : '' ) + ( block.label ? block.label + '\n' : '' ) + block.text;
				var bEl = document.createElement( 'div' );
				bEl.className = 'wi-agent-approved__block';
				if ( block.label ) {
					var bLabel = document.createElement( 'div' );
					bLabel.className = 'wi-agent-approved__block-label';
					bLabel.textContent = block.label;
					bEl.appendChild( bLabel );
				}
				var pre = document.createElement( 'div' );
				pre.className = 'wi-agent-approved__block-text';
				pre.textContent = block.text;
				bEl.appendChild( pre );
				bEl.appendChild( copyBtn( block.text ) );
				gEl.appendChild( bEl );
			} );
			full += ( full ? '\n\n' : '' ) + group.label + '\n' + groupText;
			body.appendChild( gEl );
		} );

		var actions = document.createElement( 'div' );
		actions.className = 'wi-agent-approved__actions';
		var all = document.createElement( 'button' );
		all.type = 'button';
		all.className = 'button wi-agent-approved__copyall';
		all.textContent = i18n.approvedTextsCopyAll || 'Copy all';
		all.addEventListener( 'click', function () {
			wiCopyText( full );
			var old = all.textContent;
			all.textContent = i18n.approvedTextsCopied || 'Copied';
			setTimeout( function () { all.textContent = old; }, 1600 );
		} );
		actions.appendChild( all );
		body.appendChild( actions );

		if ( at.invitation_ref ) {
			var ref = document.createElement( 'p' );
			ref.className = 'wi-agent-approved__ref';
			ref.textContent = i18n.approvedTextsInvitationRef || '';
			body.appendChild( ref );
		}

		body.hidden = false;
		acc.hidden = false;
	}

	// Tobias 2026-09-15: Kanal-Text direkt im Faktenpanel unter dem Kanal-Untermenue anzeigen.
	// Je Sorte ein Copy-Knopf (echte Zeilenumbrueche, wiCopyText) + "Alles kopieren" + ein
	// "Bearbeiten"-Knopf, der NUR den alten Chat-Umweg (wiShowInviteTextInChat, display-only)
	// oeffnet. Dazu die Short-Link-Statistik des Kanals (facts.short_link_stats), wenn vorhanden.
	var wiOpenInviteChannel = '';
	function wiShowInviteChannelInFacts( facts, channel ) {
		var body = $( 'wi-agent-invites' );
		if ( ! body ) { return; }
		var kinds = ( facts && facts.invite_texts && facts.invite_texts.channels && facts.invite_texts.channels[ channel ] ) ? facts.invite_texts.channels[ channel ] : null;
		if ( ! kinds ) { return; }
		wiOpenInviteChannel = String( channel || '' );
		var chanLabels = ( facts && facts.invite_texts && facts.invite_texts.labels ) ? facts.invite_texts.labels : {};

		// Genau EIN Kanal gleichzeitig offen: ein erneuter Klick ersetzt den alten Detailblock.
		var detail = body.querySelector( '.wi-agent-invite-detail' );
		if ( detail ) { detail.remove(); }
		detail = document.createElement( 'div' );
		detail.className = 'wi-agent-invite-detail';

		var head = document.createElement( 'div' );
		head.className = 'wi-agent-invite-detail__head';
		var chan = document.createElement( 'span' );
		chan.className = 'wi-agent-invite-detail__chan';
		chan.textContent = wiInviteChannelLabel( channel, chanLabels );
		head.appendChild( chan );
		detail.appendChild( head );

		var order = [ 'announcement', 'curiosity', 'last_call', 'missed_it' ];
		var kindLabels = ( cfg.i18n && cfg.i18n.inviteTextKinds ) ? cfg.i18n.inviteTextKinds : {};
		var full = '';
		var blocks = document.createElement( 'div' );
		blocks.className = 'wi-agent-invite-detail__kinds';
		order.forEach( function ( kind ) {
			var e = kinds[ kind ];
			if ( ! e || ( ! e.subject && ! e.body ) ) { return; }
			// Zeilenumbrueche bleiben exakt erhalten: subject und body werden mit echtem \n
			// verbunden, Anzeige via textContent/pre-wrap, Kopie via wiCopyText(raw).
			var text = ( e.subject ? e.subject + '\n' : '' ) + ( e.body || '' );
			var title = kindLabels[ kind ] || kind;
			// "Alles kopieren" nutzt dieselbe Zeichenkette wie der Chat-Umweg (ein Wahrheitswert).
			full += ( full ? '\n\n' : '' ) + title + '\n' + text;

			var block = document.createElement( 'div' );
			block.className = 'wi-agent-invite-detail__kind';
			var t = document.createElement( 'div' );
			t.className = 'wi-agent-invite-detail__kind-title';
			t.textContent = title;
			block.appendChild( t );
			var pre = document.createElement( 'div' );
			pre.className = 'wi-agent-invite-detail__kind-text';
			pre.textContent = text;
			block.appendChild( pre );
			var kcopy = document.createElement( 'button' );
			kcopy.type = 'button';
			kcopy.className = 'button button-secondary wi-agent-invite-detail__copy';
			kcopy.textContent = cfg.i18n.inviteTextsCopy || 'Copy';
			kcopy.addEventListener( 'click', function () {
				wiCopyText( text );
				var old = kcopy.textContent;
				kcopy.textContent = cfg.i18n.inviteTextsCopied || 'Copied';
				setTimeout( function () { kcopy.textContent = old; }, 1600 );
			} );
			block.appendChild( kcopy );
			blocks.appendChild( block );
		} );
		detail.appendChild( blocks );

		var actions = document.createElement( 'div' );
		actions.className = 'wi-agent-invite-detail__actions';
		var all = document.createElement( 'button' );
		all.type = 'button';
		all.className = 'button wi-agent-invite-detail__copyall';
		all.textContent = cfg.i18n.inviteTextsCopyAll || 'Copy all';
		all.addEventListener( 'click', function () {
			wiCopyText( full );
			var old = all.textContent;
			all.textContent = cfg.i18n.inviteTextsCopied || 'Copied';
			setTimeout( function () { all.textContent = old; }, 1600 );
		} );
		actions.appendChild( all );
		var edit = document.createElement( 'button' );
		edit.type = 'button';
		edit.className = 'button button-link wi-agent-invite-detail__edit';
		edit.textContent = cfg.i18n.inviteTextsEdit || 'Edit';
		edit.addEventListener( 'click', function () { wiShowInviteTextInChat( facts, channel ); } );
		actions.appendChild( edit );
		detail.appendChild( actions );

		// F4-Aufgabe 2: Kanal-Statistik je Short-Link. Fehlt facts.short_link_stats — nichts
		// anzeigen (kein "0", kein Platzhalter); stats_available:false — nur Klicks, keine
		// Anmeldungen. Alles ueber textContent, nie ungepruefte Werte ins innerHTML.
		var stats = ( facts && facts.short_link_stats && facts.short_link_stats.links ) ? facts.short_link_stats : null;
		if ( stats && stats.links.length ) {
			var links = stats.links.filter( function ( l ) { return !!( l && l.channel === channel ); } );
			if ( links.length ) {
				var ls = document.createElement( 'div' );
				ls.className = 'wi-agent-invite-detail__stats';
				links.forEach( function ( l ) {
					var line = document.createElement( 'div' );
					line.className = 'wi-agent-invite-detail__link';
					var bits = [];
					if ( l.label ) { bits.push( String( l.label ) ); }
					if ( l.short_url ) { bits.push( String( l.short_url ) ); }
					line.appendChild( document.createTextNode( bits.join( ' — ' ) ) );
					var stat = ( cfg.i18n.inviteStatsClicks || 'Clicks' ) + ': ' + ( 'number' === typeof l.clicks ? l.clicks : 0 );
					if ( stats.stats_available === true && 'number' === typeof l.registrations ) {
						stat += ' · ' + ( cfg.i18n.inviteStatsRegistrations || 'Registrations' ) + ': ' + l.registrations;
					}
					var s = document.createElement( 'span' );
					s.className = 'wi-agent-invite-detail__link-stats';
					s.textContent = stat;
					line.appendChild( s );
					ls.appendChild( line );
				} );
				detail.appendChild( ls );
			}
		}

		body.appendChild( detail );
	}

	// Lesbare Kanal-Bezeichnung im Untermenue (dieselbe Wortliste wie wi_invite_texts_channels).
	var WI_INVITE_CHANNEL_LABELS = {
		list: 'Email', personal: 'Direct message', facebook: 'Facebook', whatsapp: 'WhatsApp',
		instagram: 'Instagram', linkedin: 'LinkedIn', telegram: 'Telegram', youtube: 'YouTube'
	};
	function wiInviteChannelLabel( ch, labels ) {
		if ( labels && labels[ ch ] ) { return labels[ ch ]; }
		return WI_INVITE_CHANNEL_LABELS[ ch ] || String( ch || '' );
	}

	// F4: der abgesegnete Kanal-Text erscheint im Chatfenster als grosse kopierbare Zeile —
	// Display-only, wird NIE an die KI geschickt.
	function wiShowInviteTextInChat( facts, channel ) {
		var kinds = ( facts && facts.invite_texts && facts.invite_texts.channels && facts.invite_texts.channels[ channel ] ) ? facts.invite_texts.channels[ channel ] : null;
		if ( ! kinds ) { return; }
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var chanLabels = ( facts && facts.invite_texts && facts.invite_texts.labels ) ? facts.invite_texts.labels : {};
		var node = buildInviteTextMessageNode( channel, kinds, chanLabels );
		thread.appendChild( node );
		if ( 'function' === typeof scrollAgentStreamToElement ) { scrollAgentStreamToElement( node, 'start' ); }
	}

	function buildInviteTextMessageNode( channel, kinds, chanLabels ) {
		var order = [ 'announcement', 'curiosity', 'last_call', 'missed_it' ];
		var kindLabels = ( cfg.i18n && cfg.i18n.inviteTextKinds ) ? cfg.i18n.inviteTextKinds : {};
		var entry = document.createElement( 'div' );
		entry.className = 'wi-agent-msg wi-agent-msg--invite';
		var head = document.createElement( 'div' );
		head.className = 'wi-agent-invite-msg__head';
		var label = document.createElement( 'span' );
		label.className = 'wi-agent-msg-label';
		label.textContent = cfg.i18n.inviteTextsLabel || 'Invitation texts';
		var chan = document.createElement( 'span' );
		chan.className = 'wi-agent-invite-msg__chan';
		chan.textContent = wiInviteChannelLabel( channel, chanLabels );
		head.appendChild( label );
		head.appendChild( chan );
		entry.appendChild( head );

		var body = document.createElement( 'div' );
		body.className = 'wi-agent-invite-msg__body';
		var full = '';
		order.forEach( function ( kind ) {
			var e = kinds[ kind ];
			if ( ! e || ( ! e.subject && ! e.body ) ) { return; }
			var block = document.createElement( 'div' );
			block.className = 'wi-agent-invite-msg__kind';
			var title = document.createElement( 'strong' );
			title.textContent = kindLabels[ kind ] || kind;
			block.appendChild( title );
			var text = ( e.subject ? e.subject + '\n' : '' ) + ( e.body || '' );
			full += ( full ? '\n\n' : '' ) + title.textContent + '\n' + text;
			var pre = document.createElement( 'div' );
			pre.className = 'wi-agent-invite-msg__text';
			pre.textContent = text;
			block.appendChild( pre );
			body.appendChild( block );
		} );
		entry.appendChild( body );

		var actions = document.createElement( 'div' );
		actions.className = 'wi-agent-invite-msg__actions';
		var copy = document.createElement( 'button' );
		copy.type = 'button';
		copy.className = 'button button-secondary wi-agent-invite-msg__copy';
		copy.textContent = cfg.i18n.inviteTextsCopy || 'Copy';
		copy.addEventListener( 'click', function () {
			wiCopyText( full );
			var old = copy.textContent;
			copy.textContent = cfg.i18n.inviteTextsCopied || 'Copied';
			setTimeout( function () { copy.textContent = old; }, 1600 );
		} );
		actions.appendChild( copy );
		entry.appendChild( actions );
		return entry;
	}

	// Kleiner Kopier-Helfer (Clipboard API mit Fallback), wiederverwendbar.
	function wiCopyText( text ) {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text )[ 'catch' ]( function () {} );
			return;
		}
		var ta = document.createElement( 'textarea' );
		ta.value = text;
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild( ta );
		ta.select();
		try { document.execCommand( 'copy' ); } catch ( e ) {}
		document.body.removeChild( ta );
	}


	// ---------------------------------------------------------------------------
	// P3.12/13/15 + lifecycle/busy — sidebar edit target, quote-in-chat, task list.
	// ---------------------------------------------------------------------------

	// Real lifecycle of the session webinar: none | draft | published (mirrors wiDraftButtonLabel).
	function wiWebinarLifecycle() {
		var hasWebinar = ( sessionDraft && sessionDraft.webinarId > 0 ) || ( wiFluidFacts && wiFluidFacts.existing_webinar_id );
		if ( ! hasWebinar ) { return 'none'; }
		var st = ( sessionDraft && sessionDraft.status ) ? String( sessionDraft.status ).toLowerCase() : '';
		if ( st ) {
			var published = [ 'active', 'publish', 'published', 'live', 'go', 'on' ].indexOf( st ) !== -1;
			return published ? 'published' : 'draft';
		}
		// #Regel4: before any apply result exists (host just picked an existing campaign),
		// fall back to the campaign's real publish state — never guess "draft" for a webinar
		// the dashboard already calls Published.
		var id = effectiveSessionWebinarId();
		if ( id > 0 && wiCampaignPublishedMap.hasOwnProperty( String( id ) ) ) {
			return wiCampaignPublishedMap[ String( id ) ] ? 'published' : 'draft';
		}
		return 'draft';
	}

	// Friendly failure text (no bare "something went wrong") + console diagnostics.
	function wiFriendlyFailure( err ) {
		try { if ( window.console && console.error ) { console.error( '[WI Agent] action failed', err ); } } catch ( e ) {}
		return cfg.i18n.applyRetry || cfg.i18n.error || 'That didn’t go through. Let’s try that again.';
	}

	// Deep-Flow finding 3: raw technical errors ("Failed to fetch", "Internal server error",
	// "rest_…", HTTP 500) and even the bland "Something went wrong." must NEVER surface in the thread.
	// Detect anything that looks technical so we can swap it for a friendly, retryable message.
	var WI_TECH_ERROR_RE = /(failed to fetch|networkerror|load failed|internal server error|server error|rest_[a-z_]+|cookie check failed|http[\s_]*\d{3}|\b[45]\d{2}\b|json|syntaxerror|typeerror|undefined|null\b|exception|stack|fatal|timeout|timed out|abort|something went wrong|etwas ist schiefgelaufen)/i;
	// Tobias 2026-11-13 (§11u Befund 1): "AGENT / Cookie check failed" stand zweimal in der Blase.
	// Der Laufzeit-Weg ist dicht (api() wirft code+status, wiChatAuthFailure/wiFriendlyErrorText
	// filtern), der Verlaufs-Aufbau zeichnete aber ALTE Turns woertlich, und zwei Stellen gaben
	// `res.error` blank in die Blase. Deshalb ein eigener, enger Riegel fuer Blaesentext: nur ein
	// WordPress- oder REST-Rohsatz, nie normale Prosa. WI_TECH_ERROR_RE ist dafuer zu breit
	// (er trifft auch "500" oder "null" in einem normalen Satz).
	//
	// ZWEI STAERKEN, EINE GRENZE (Tobias 2026-11-13, Riegel-Luecke ueber 160 Zeichen): die alte
	// Fassung gab ab 161 Zeichen IMMER false zurueck, also ging ein langer Rohsatz ungefiltert in
	// die Blase ("Cookie check failed" plus Erklaerung). Jetzt gilt:
	//   - starke Marker (WordPress/REST/Transport) zaehlen bis 400 Zeichen,
	//   - schwache Marker (Syntax-Fehler, "500 error") nur bis 160, weil ein echter Antworttext
	//     ueber Code sie enthalten kann,
	//   - laenger als 400 ist Prosa, kein Rohsatz aus WordPress.
	var WI_RAW_STRONG_RE = /(cookie check failed|nonce (check )?failed|rest_cookie_invalid_nonce|rest_[a-z_]+|failed to fetch|networkerror|internal server error|wp_error|fatal error|stack trace|curl error \d+|http\/1\.[01] [45]\d{2})/i;
	var WI_RAW_WEAK_RE = /(syntaxerror|typeerror|unexpected token|json parse|\b[45]\d{2} (error|forbidden|unauthorized|bad request)\b)/i;
	// A4 (Tobias 2026-11-14): WordPress liefert seine Rohsaetze uebersetzt. Die drei Saetze, die
	// der Chat wirklich gesehen hat, reisen in der Sprache dieser Seite mit (cfg.rawSentences, je
	// msgid und Uebersetzung). Das ist kein Worterbuch, sondern der Satz, den WordPress selbst
	// gerade anzeigen wuerde, in allen 26 Sprachen.
	var WI_RAW_TRANSLATED = [];
	(function () {
		var list = ( typeof cfg !== 'undefined' && cfg && cfg.rawSentences ) ? cfg.rawSentences : [];
		for ( var i = 0; i < list.length; i++ ) {
			var needle = String( list[ i ] == null ? '' : list[ i ] ).replace( /\s+/g, ' ' ).trim().toLowerCase();
			// Kurze Reste ("Error") waeren eine Wortliste und traefen normale Prosa.
			if ( needle.length >= 12 ) { WI_RAW_TRANSLATED.push( needle ); }
		}
	}());
	function wiRawSentenceTranslated( text ) {
		if ( ! WI_RAW_TRANSLATED.length ) { return false; }
		var hay = String( text ).toLowerCase();
		for ( var i = 0; i < WI_RAW_TRANSLATED.length; i++ ) {
			if ( hay.indexOf( WI_RAW_TRANSLATED[ i ] ) !== -1 ) { return true; }
		}
		return false;
	}
	var WI_RAW_SENTENCE_MAX = 400;
	var WI_RAW_SENTENCE_SHORT = 160;
	function wiLooksLikeRawSentence( text ) {
		var raw = String( text == null ? '' : text ).replace( /\s+/g, ' ' ).trim();
		if ( ! raw ) { return false; }
		// Plan Schritt 7 (15.11.): ein langer Rohsatz rutschte durch, weil die Pruefung bei
		// WI_RAW_SENTENCE_MAX aufhoerte. Jetzt zaehlen Anfang und Ende, normale Prosa bleibt
		// stehen, weil der starke Marker eng ist.
		if ( WI_RAW_STRONG_RE.test( raw.slice( 0, WI_RAW_SENTENCE_MAX ) )
			|| WI_RAW_STRONG_RE.test( raw.slice( -WI_RAW_SENTENCE_MAX ) ) ) { return true; }
		if ( raw.length > WI_RAW_SENTENCE_MAX ) { return false; }
		// Der uebersetzte WordPress-Satz zaehlt wie ein starker Marker: er ist genau der Rohsatz,
		// den der Host sonst lesen muesste.
		if ( wiRawSentenceTranslated( raw ) ) { return true; }
		return raw.length <= WI_RAW_SENTENCE_SHORT && WI_RAW_WEAK_RE.test( raw );
	}
	// Der Grund eines fehlgeschlagenen Apply kommt vom Server. Er darf kein Rohsatz sein, sonst
	// steht wieder ein WordPress-Text in der Blase. EIN Ort fuer alle Aufrufer.
	function wiServerReasonText( res ) {
		var fallback = cfg.i18n.statusApplyFailed || 'Could not apply the change.';
		var raw = ( res && res.error ) ? String( res.error ) : '';
		if ( ! raw ) { return fallback; }
		return wiLooksLikeRawSentence( raw ) ? fallback : raw;
	}
	function wiFriendlyErrorText( err ) {
		try { if ( window.console && console.error ) { console.error( '[WI Agent] error', err ); } } catch ( e ) {}
		var raw = ( err && err.message ) ? String( err.message ) : '';
		// A genuinely host-friendly server message (short, human, not technical) may pass through;
		// otherwise fall back to the friendly retry copy. Never echo a technical string.
		if ( raw && raw.length <= 140 && ! WI_TECH_ERROR_RE.test( raw ) ) { return raw; }
		return cfg.i18n.applyRetry || 'That didn’t go through. Let’s try that again.';
	}
	// Tobias 2026-11-13 (§9 Schritt 1): ein abgelaufener Nonce und eine abgemeldete Sitzung sind
	// keine Modellfehler. Beide faengt dieser Zweig VOR wiChatFailure() ab, damit der englische
	// Rohsatz ("Cookie check failed") nie im Chat steht und "Try again" nicht mit demselben alten
	// Nonce erneut scheitert. Erster Fall: die Frage merken, EINMAL neu laden, danach selbst
	// senden. Zweiter Fall binnen 2 Minuten oder 401: ein Satz plus Knopf, kein Reload-Loop.
	function wiIsNonceExpired( err ) {
		if ( ! err ) { return false; }
		if ( 'rest_cookie_invalid_nonce' === err.code ) { return true; }
		return 403 === err.status && /cookie check failed/i.test( String( err.message || '' ) );
	}
	function wiIsSignInGone( err ) {
		return !! ( err && 401 === err.status );
	}
	function wiAppendAuthButton( signIn ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		// Gegenpruefung 13.11.: der Wiederhol-Knopf aus wiChatFailure() traegt dieselbe
		// Zeilenklasse. Raeumte nur `.wi-agent-authrow` weg, standen zwei Knoepfe, zwei Wege.
		var old = thread.querySelector( '.wi-fluid-optrow' );
		if ( old ) { old.remove(); }
		var row = document.createElement( 'div' );
		row.className = 'wi-fluid-optrow wi-agent-authrow';
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin:4px 0 12px;';
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'button button-primary';
		b.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		b.textContent = signIn
			? ( cfg.i18n.chatSignInBtn || 'Sign in' )
			: ( cfg.i18n.chatReloadBtn || 'Reload' );
		b.addEventListener( 'click', function () {
			if ( ! signIn ) { window.location.reload(); return; }
			var url = cfg.loginUrl || '';
			if ( ! url ) { return; }
			var sep = url.indexOf( '?' ) === -1 ? '?' : '&';
			window.location.href = url + sep + 'redirect_to=' + encodeURIComponent( window.location.href );
		} );
		row.appendChild( b );
		thread.appendChild( row );
		if ( 'function' === typeof scrollAgentStreamToElement ) { scrollAgentStreamToElement( row, 'nearest' ); }
	}
	// Rueckgabe true heisst: uebernommen, wiChatFailure() laeuft nicht mehr.
	function wiChatAuthFailure( message, err, flow ) {
		var signIn = wiIsSignInGone( err );
		if ( ! signIn && ! wiIsNonceExpired( err ) ) { return false; }
		var lastReload = parseInt( wiSessionGetRaw( WI_NONCE_RELOAD_KEY ), 10 ) || 0;
		var reloadAllowed = ! signIn && ( ! lastReload || ( Date.now() - lastReload ) > WI_NONCE_RELOAD_WINDOW_MS );
		if ( reloadAllowed ) {
			wiSessionSetRaw( WI_NONCE_RELOAD_KEY, String( Date.now() ) );
			// Die ganze Frage merken, samt Fluss-Markern: nach dem Neuladen sind
			// wiChatFlowStep und wiChatFlowStrecke weg, der Chip-Klick soll trotzdem
			// denselben Schritt melden wie vorher.
			wiSessionSetRaw( WI_RESEND_TURN_KEY, JSON.stringify( {
				message: message,
				at: Date.now(),
				flowChoice: ( flow && flow.flowChoice ) ? String( flow.flowChoice ) : '',
				flowStep: ( flow && flow.flowStep ) ? String( flow.flowStep ) : '',
				flowStrecke: ( flow && flow.flowStrecke ) ? String( flow.flowStrecke ) : ''
			} ) );
			// Die Frage steht als Blase im Verlauf (der Zug kam nie an). Sie darf nicht ein
			// zweites Mal in die Modell-Historie wandern, sonst reist sie doppelt mit.
			var lastRecent = wiFluidRecent.length ? wiFluidRecent[ wiFluidRecent.length - 1 ] : null;
			if ( lastRecent && 'user' === lastRecent.role && String( lastRecent.content || '' ) === message ) {
				wiFluidRecent.pop();
			}
			setStatus( cfg.i18n.chatSessionRenewing || 'Your session has expired. The page refreshes and your question goes through right after.' );
			// Den Verlauf MIT der Frage sofort schreiben, nicht ueber flushSaveSession():
			// das haelt an, solange der Server-Verlauf noch laedt (wiSessionRestorePending),
			// und genau dann fehlt nach dem Neuladen die Blase zur gemerkten Frage
			// (gemessen 13.11.: Frage getippt direkt nach dem Aufbau, Antwort landete ohne
			// Frage im Verlauf).
			try { writeAgentSessionRaw( JSON.stringify( captureAgentSession() ) ); } catch ( eSave ) {}
			// Gegenpruefung 13.11.: standen Satz und reload() im selben Tick, sah der Host
			// keinen Grund, nur einen Sprung. Kurz stehen lassen, dann laden. Genau EIN Timer,
			// damit kein zweiter Reload dazukommt.
			window.setTimeout( function () { window.location.reload(); }, 450 );
			return true;
		}
		// Kein zweiter Reload. Der Satz nennt den Grund, der Knopf tut das eine Richtige.
		setStatus( '' );
		appendChatMessage( 'agent', signIn
			? ( cfg.i18n.chatSignInExpired || 'Your sign-in has expired. Sign in again, then your question goes through.' )
			: ( cfg.i18n.chatReloadExpired || 'Your session is still expired. Reload the page, then send your question again.' ) );
		// Die Frage bleibt im Feld, damit niemand sie neu tippen muss.
		var ta = $( 'wi-agent-intent' );
		if ( ta && ! String( ta.value || '' ).replace( /\s+/g, '' ) ) {
			ta.value = message;
			autoGrowIntent( ta );
			wiSyncSendBtn();
		}
		wiAppendAuthButton( signIn );
		return true;
	}
	// Fortsetzung nach dem einmaligen Neuladen: die gemerkte Frage geht genau dann von selbst
	// raus, wenn das Feld leer ist. Steht inzwischen eigener Text im Feld, gewinnt der Mensch;
	// die gemerkte Frage kommt dann als Wiederholungs-Knopf, damit nichts verloren geht.
	function wiResumeTurnIfRemembered() {
		var record = wiResumeTurnAfterReload;
		if ( ! record || ! record.message ) { return; }
		var message = String( record.message );
		var flowChoice = record.flowChoice ? String( record.flowChoice ) : '';
		wiResumeTurnAfterReload = null;
		wiSessionDropRaw( WI_RESEND_TURN_KEY );
		var tries = 0;
		var attempt = function () {
			tries++;
			if ( ! wiSessionRestorePending && wiFluidChatOn() && ! wiAgentBusy() ) {
				var ta = $( 'wi-agent-intent' );
				var typed = ta ? String( ta.value || '' ).replace( /^\s+|\s+$/g, '' ) : '';
				if ( ! typed ) {
					// Die Fluss-Marker von vor dem Neuladen zuruecklegen, sonst meldet der
					// Chip-Klick seinen Schritt nicht mehr.
					if ( record.flowStrecke ) { wiChatFlowStrecke = String( record.flowStrecke ); }
					if ( record.flowStep ) { wiChatFlowStep = String( record.flowStep ); }
					// Dieselbe Frage stand schon als Blase im Verlauf: kein zweites Echo.
					doChatTurn( message, { skipEcho: true, flowChoice: flowChoice } );
				} else {
					wiChatFailure( message, null );
				}
				return;
			}
			if ( tries < 24 ) {
				window.setTimeout( attempt, 250 );
				return;
			}
			// Nach rund 6 s nicht bereit: die Frage ins Feld legen, damit sie nicht verloren geht.
			var fallback = $( 'wi-agent-intent' );
			if ( fallback && ! String( fallback.value || '' ).replace( /\s+/g, '' ) ) {
				fallback.value = message;
				autoGrowIntent( fallback );
				wiSyncSendBtn();
				fallback.focus();
			}
		};
		attempt();
	}
	// Friendly failure inside the chat thread + a one-click retry chip. Used for the fluid chat and
	// build/apply flows so a hiccup never leaves the host stuck on a raw error bubble.
	function wiChatFailure( retryMessage, err ) {
		setStatus( '' );
		var text = wiFriendlyErrorText( err );
		appendChatMessage( 'agent', text );
		if ( ! retryMessage ) { return; }
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var old = thread.querySelector( '.wi-fluid-optrow' );
		if ( old ) { old.remove(); }
		var row = document.createElement( 'div' );
		row.className = 'wi-fluid-optrow wi-agent-retryrow';
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin:4px 0 12px;';
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'button button-primary';
		b.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		b.textContent = cfg.i18n.chatRetry || 'Try again';
		b.addEventListener( 'click', function () { row.remove(); doChatTurn( retryMessage ); } );
		row.appendChild( b );
		thread.appendChild( row );
		if ( 'function' === typeof scrollAgentStreamToElement ) { scrollAgentStreamToElement( row, 'nearest' ); }
	}
	// Build/update failed: stay friendly, clear busy state, and re-arm "Confirm & apply" so the host
	// can retry the same build in one click (Deep-Flow finding 3: never stuck on a raw error).
	function wiBuildFailure( action, err ) {
		wiSetBuilding( false );
		wiSetBuildBusy( false );
		wiHideThinking();
		// Gegenpruefung 13.11.: ein abgelaufener Nonce ist kein Bau-Fehler. Vorher stand
		// danach "Confirm & apply" wieder da, und der zweite Klick scheiterte am selben
		// alten Nonce. Jetzt gilt hier dieselbe Regel wie im Chat: Satz, einmal neu laden,
		// danach traegt der frische Nonce den naechsten Klick. Kein gemerkter Zug: der Bau
		// haengt am Plan, nicht an einer Frage.
		if ( wiChatAuthFailure( '', err ) ) { return; }
		setStatus( '' );
		renderFactsPanel( wiFluidFacts, { ready: true } );
		appendChatMessage( 'agent', wiFriendlyErrorText( err ) );
		wiSetPendingBuild( { action: ( 'improve' === action ) ? 'improve' : 'create' } );
		updateConfirmButtonVisual();
	}

	// Build/update WORKING state on the draft + confirm buttons (animated, like the mic pulse).
	function wiSetOneBtnBusy( btn, on, busyLabel ) {
		if ( ! btn ) { return; }
		if ( on ) {
			if ( null === btn.getAttribute( 'data-wi-busy-label' ) ) {
				btn.setAttribute( 'data-wi-busy-label', btn.textContent );
			}
			btn.classList.add( 'wi-agent-btn-busy' );
			btn.setAttribute( 'aria-busy', 'true' );
			if ( busyLabel ) { btn.textContent = busyLabel; }
		} else {
			btn.classList.remove( 'wi-agent-btn-busy' );
			btn.removeAttribute( 'aria-busy' );
			var orig = btn.getAttribute( 'data-wi-busy-label' );
			if ( null !== orig ) { btn.textContent = orig; btn.removeAttribute( 'data-wi-busy-label' ); }
		}
	}
	function wiSetBuildBusy( on ) {
		var label = cfg.i18n.busyWorking || 'We’re on it…';
		wiSetOneBtnBusy( $( 'wi-agent-preview' ), on, label );
		wiSetOneBtnBusy( $( 'wi-agent-confirm' ), on, label );
		if ( ! on ) { try { syncWorkflowSteps(); } catch ( e ) {} }
	}

	function wiClosestEl( el, cls ) {
		while ( el && el !== document ) {
			if ( el.nodeType === 1 && el.classList && el.classList.contains( cls ) ) { return el; }
			el = el.parentNode;
		}
		return null;
	}

	// Composer edit target: a field pencil (P3.12) or a quoted message part (P3.13) shown above input.
	var wiComposerTarget = null;
	function wiSetComposerTarget( t ) { wiComposerTarget = t; wiRenderComposerTarget(); }
	function wiClearComposerTarget() { wiComposerTarget = null; wiRenderComposerTarget(); }
	function wiRenderComposerTarget() {
		var host = $( 'wi-agent-composer-target' );
		if ( ! host ) { return; }
		if ( ! wiComposerTarget ) { host.hidden = true; host.innerHTML = ''; return; }
		var t = wiComposerTarget;
		var isQuote = ( 'quote' === t.kind );
		var lbl = isQuote
			? ( cfg.i18n.quoteTargetLabel || 'Selected from the message' )
			: ( ( cfg.i18n.editTargetLabel || 'Editing' ) + ': ' + ( t.label || '' ) );
		var body = isQuote ? ( t.snippet || '' ) : ( cfg.i18n.editTargetHint || 'Pick an option below or type your change.' );
		var h = '<div class="wi-agent-ctx' + ( isQuote ? ' wi-agent-ctx--quote' : ' wi-agent-ctx--field' ) + '">';
		h += '<span class="wi-agent-ctx__icon dashicons ' + ( isQuote ? 'dashicons-editor-quote' : 'dashicons-edit' ) + '" aria-hidden="true"></span>';
		h += '<div class="wi-agent-ctx__main"><span class="wi-agent-ctx__label">' + esc( lbl ) + '</span>';
		h += '<span class="wi-agent-ctx__body">' + esc( body ) + '</span></div>';
		h += '<button type="button" class="wi-agent-ctx__x" aria-label="' + escAttr( cfg.i18n.composerTargetClear || 'Remove' ) + '" title="' + escAttr( cfg.i18n.composerTargetClear || 'Remove' ) + '">&times;</button>';
		h += '</div>';
		host.innerHTML = h;
		host.hidden = false;
		var x = host.querySelector( '.wi-agent-ctx__x' );
		// #E-081 (Prüfer-Befund 3): pressing the X abandons the pencil as well. Only HERE — the same
		// clear also runs while a message is being sent, and wiping the key there would switch the
		// whole protection off. Abandoning and sending are two different acts.
		if ( x ) { x.addEventListener( 'click', function () { wiPendingFactEditKey = ''; wiClearComposerTarget(); } ); }
	}
	// Fold the active target into the message before it goes to the agent, then clear it.
	function wiApplyComposerTargetToMessage( message ) {
		var t = wiComposerTarget;
		if ( ! t ) { return message; }
		wiClearComposerTarget();
		if ( 'quote' === t.kind && t.snippet ) {
			return ( cfg.i18n.quotePrefix || 'About this part of your message:' ) + ' "' + t.snippet + '"\n\n' + message;
		}
		if ( 'field' === t.kind && t.label ) {
			return t.label + ': ' + message;
		}
		return message;
	}

	// P3.12: per-field edit config — chips for known fields, prefill for free text.
	function wiChoiceChips( arr, tmpl ) {
		return ( arr || [] ).map( function ( label ) {
			return { label: label, msg: String( tmpl ).replace( '%s', label ) };
		} );
	}
	function wiFactEditConfig( key ) {
		var vals = wiFactValues();
		var typeVals = vals.type || {};
		var videoVals = vals.video || {};
		var i = cfg.i18n || {};
		switch ( key ) {
			case 'type':
				return { chips: [
					{ label: typeVals.live || 'Live', msg: i.editTypeLive || 'Change the format to a live webinar' },
					{ label: typeVals.evergreen || 'Evergreen', msg: i.editTypeEvergreen || 'Change the format to an evergreen (auto) webinar' }
				] };
			case 'video':
				return { chips: [
					{ label: videoVals.daily || 'Daily.co', msg: i.editVideoDaily || 'Use the Daily.co live room for the video' },
					{ label: videoVals['100ms'] || '100ms', msg: i.editVideo100ms || 'Use the 100ms live studio for the video' },
					{ label: videoVals.embed || 'Own stream', msg: i.editVideoEmbed || 'Use my own stream or a recorded video' },
					{ label: videoVals.later || 'Decide later', msg: i.editVideoLater || 'Decide the video setup later' }
				] };
			case 'mood':
				return { chips: wiChoiceChips( i.moodChoices || [ 'Calm', 'Energetic', 'Playful', 'Professional', 'Warm', 'Bold' ], i.editMoodTo || 'Change the mood to %s' ) };
			case 'language':
				return { chips: wiChoiceChips( i.languageChoices || [ 'German', 'English', 'Spanish', 'French', 'Italian', 'Dutch' ], i.editLanguageTo || 'Switch the language to %s' ) };
			case 'reminders':
				return { chips: wiChoiceChips( [ '1', '2', '3' ], i.editRemindersTo || 'Set reminder emails to %s' ) };
			default:
				// Deep-Flow finding 6: prefill the CURRENT value so small swaps are one edit
				// (e.g. "Change the Zielgruppe: Remote-Gründer" with the value already filled),
				// not an empty "Change the X:" prompt. Only for scalar string/number values.
				var flabel = wiFactLabels()[ key ] || key;
				var curRaw = ( wiFluidFacts && wiFluidFacts[ key ] != null ) ? wiFluidFacts[ key ] : '';
				var isScalar = ( 'string' === typeof curRaw || 'number' === typeof curRaw );
				var curVal = isScalar ? String( curRaw ).replace( /^\s+|\s+$/g, '' ) : '';
				if ( curVal ) {
					var tmplV = i.editFieldPrefillValue || 'Change the %1$s: %2$s';
					return { prefill: tmplV.replace( '%1$s', flabel ).replace( '%2$s', curVal ) };
				}
				return { prefill: ( i.editFieldPrefill || 'Change the %s: ' ).replace( '%s', flabel ) };
		}
	}
	function wiEditFactField( key ) {
		var labels = wiFactLabels();
		var label = labels[ key ] || key;
		// #E-081: whatever he sends next is his own wording for THIS field. Marked when the message
		// really goes out (doChatTurn), not here — otherwise an opened and closed pencil would
		// silently protect a value he never touched.
		wiPendingFactEditKey = key;
		wiSetComposerTarget( { kind: 'field', label: label } );
		var conf = wiFactEditConfig( key );
		var ta = $( 'wi-agent-intent' );
		if ( conf.chips && conf.chips.length ) {
			wiRenderFieldEditChips( label, conf.chips );
			if ( ta ) { ta.focus(); }
		} else if ( ta ) {
			ta.value = conf.prefill || '';
			autoGrowIntent( ta );
			ta.focus();
			syncWorkflowSteps();
		}
		wiOpenFactsDrawerIfMobile( false );
	}
	function wiRenderFieldEditChips( label, chips ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var old = thread.querySelector( '.wi-fluid-optrow' );
		if ( old ) { old.remove(); }
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-fluid-optrow wi-agent-fieldedit';
		var lead = document.createElement( 'p' );
		lead.className = 'wi-agent-fieldedit__lead';
		lead.textContent = ( cfg.i18n.editFieldLead || 'Change %s, pick one or type your own:' ).replace( '%s', label );
		wrap.appendChild( lead );
		var row = document.createElement( 'div' );
		row.className = 'wi-agent-fieldedit__row';
		chips.forEach( function ( c ) {
			if ( ! c || ! c.label ) { return; }
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button';
			b.textContent = c.label;
			b.addEventListener( 'click', function () { wiClearComposerTarget(); doChatTurn( c.msg ); } );
			row.appendChild( b );
		} );
		wrap.appendChild( row );
		thread.appendChild( wrap );
	}
	/**
	 * #E-081: the one visible question that keeps the protection from becoming a cage.
	 *
	 * The server already refused to overwrite the host's own wording — it only tells us what the
	 * model would have said. "Yes" lifts this field out of the protected list and writes the value;
	 * "No" leaves everything as it is. Both answers are silent (no model turn, no cost): the panel
	 * is the end state, and this is a decision about the panel, not a new topic for the chat.
	 */
	function wiRenderProtectedSuggestion( sug ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var old = thread.querySelector( '.wi-agent-protected-suggest' );
		if ( old ) { old.remove(); }
		if ( ! sug || ! sug.key || ! sug.value ) { return; }
		var i = cfg.i18n || {};
		var label = wiFactLabels()[ sug.key ] || sug.key;
		var wrap = document.createElement( 'div' );
		// NOT wi-fluid-optrow: wiRenderChatOptions() removes the first element carrying that class,
		// and it runs right after this in the same turn — the question would be deleted before the
		// host could see it (Prüfer-Befund 1, nachgestellt in einer echten DOM-Engine). Its own
		// class keeps the two rows apart; the layout comes from wi-agent-fieldedit.
		wrap.className = 'wi-agent-fieldedit wi-agent-protected-suggest';
		wrap.style.cssText = 'margin:4px 0 12px;';
		var lead = document.createElement( 'p' );
		lead.className = 'wi-agent-fieldedit__lead';
		lead.textContent = ( i.protectedKeptLead || 'You wrote the %1$s yourself, so it stays. I would put it like this: %2$s' )
			.replace( '%1$s', label ).replace( '%2$s', String( sug.value ) );
		wrap.appendChild( lead );
		var row = document.createElement( 'div' );
		row.className = 'wi-agent-fieldedit__row';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'button';
		yes.textContent = i.protectedTakeMine || 'Yes, use your wording';
		yes.addEventListener( 'click', function () {
			delete wiFluidProtected[ sug.key ];
			wiFluidFacts[ sug.key ] = sug.value;
			// #E-086: one field got a better wording — nothing became incomplete, so the
			// "ready to build" mark must survive the click.
			renderFactsPanel( wiFluidFacts, { ready: wiLastReady } );
			wrap.remove();
			scheduleSaveSession();
		} );
		var no = document.createElement( 'button' );
		no.type = 'button';
		no.className = 'button';
		no.textContent = i.protectedKeepHost || 'No, keep mine';
		no.addEventListener( 'click', function () { wrap.remove(); } );
		row.appendChild( yes );
		row.appendChild( no );
		wrap.appendChild( row );
		thread.appendChild( wrap );
	}
	function wiBindFactEdit() {
		var body = $( 'wi-agent-facts-body' );
		if ( ! body || body.__wiEditBound ) { return; }
		body.__wiEditBound = true;
		body.addEventListener( 'click', function ( e ) {
			var btn = wiClosestEl( e.target, 'wi-agent-fact-edit' );
			if ( ! btn ) { return; }
			e.preventDefault();
			var key = btn.getAttribute( 'data-fact-key' );
			if ( key ) { wiEditFactField( key ); }
		} );
	}

	// P3.13: select part of an agent message -> floating "Quote in chat" -> composer quote target.
	var wiQuoteBtn = null;
	function wiSelectionQuote() {
		var sel = window.getSelection && window.getSelection();
		if ( ! sel || sel.isCollapsed || ! sel.rangeCount ) { return null; }
		var text = String( sel.toString() ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
		if ( text.length < 2 ) { return null; }
		var node = sel.anchorNode;
		if ( node && 3 === node.nodeType ) { node = node.parentNode; }
		if ( ! wiClosestEl( node, 'wi-agent-msg--agent' ) ) { return null; }
		return { text: text, rect: sel.getRangeAt( 0 ).getBoundingClientRect() };
	}
	function wiEnsureQuoteBtn() {
		if ( wiQuoteBtn ) { return wiQuoteBtn; }
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.id = 'wi-agent-quote-btn';
		b.className = 'wi-agent-quote-btn';
		b.hidden = true;
		b.innerHTML = '<span class="dashicons dashicons-editor-quote" aria-hidden="true"></span><span>' + esc( cfg.i18n.quoteAction || 'Quote in chat' ) + '</span>';
		b.addEventListener( 'mousedown', function ( ev ) { ev.preventDefault(); } );
		b.addEventListener( 'click', function () { wiApplyQuoteFromSelection(); } );
		document.body.appendChild( b );
		wiQuoteBtn = b;
		return b;
	}
	function wiHideQuoteBtn() { if ( wiQuoteBtn ) { wiQuoteBtn.hidden = true; } }
	// Docked to the bottom-right corner of the conversation area rather than hovering over the
	// selection itself — a rect built from the selection could land on top of a paragraph, the
	// thread header, or another button. The corner is always empty space.
	function wiPositionQuoteBtn( b ) {
		var GAP = 14;
		var stream = document.querySelector( '.wi-agent-stream' );
		var rect = stream ? stream.getBoundingClientRect() : null;
		b.style.right = ( rect ? Math.max( GAP, window.innerWidth - rect.right + GAP ) : GAP ) + 'px';
		b.style.bottom = ( rect ? Math.max( GAP, window.innerHeight - rect.bottom + GAP ) : GAP ) + 'px';
	}
	function wiMaybeShowQuoteBtn() {
		var info = wiSelectionQuote();
		if ( ! info ) { wiHideQuoteBtn(); return; }
		var b = wiEnsureQuoteBtn();
		b.hidden = false;
		wiPositionQuoteBtn( b );
	}
	function wiApplyQuoteFromSelection() {
		var info = wiSelectionQuote();
		if ( ! info ) { wiHideQuoteBtn(); return; }
		var snip = info.text;
		var MAX = 280;
		if ( snip.length > MAX ) { snip = snip.slice( 0, MAX ) + '…'; }
		wiSetComposerTarget( { kind: 'quote', snippet: snip } );
		wiHideQuoteBtn();
		try { window.getSelection().removeAllRanges(); } catch ( e ) {}
		var ta = $( 'wi-agent-intent' );
		if ( ta ) { ta.focus(); }
	}
	function wiBindQuoteSelection() {
		document.addEventListener( 'mouseup', function () { window.setTimeout( wiMaybeShowQuoteBtn, 0 ); } );
		document.addEventListener( 'mousedown', function ( e ) {
			if ( wiQuoteBtn && e.target !== wiQuoteBtn && ! wiQuoteBtn.contains( e.target ) ) { wiHideQuoteBtn(); }
		} );
		document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key ) { wiHideQuoteBtn(); } } );
		var stream = document.querySelector( '.wi-agent-stream' );
		if ( stream ) { stream.addEventListener( 'scroll', wiHideQuoteBtn ); }
	}

	// P3.15: blocker/preflight tasks under the facts. Clickable -> route into chat. Critical
	// (preflight) tasks offer a "fix now / schedule before the webinar" choice first.
	//
	// TASK-LIST EXTENSION (Tobias 2026-09-11): two DIFFERENT things share this list and must not
	// be confused —
	//   source 'fact'      = the assistant's own list (facts.tasks). It gets an interactive tick
	//                        (the host's confirmation, no model call) BESIDE the route-to-chat
	//                        button, and it leaves the list once done AND confirmed.
	//   source 'preflight' = readiness blockers from the preflight endpoint. Unchanged: the whole
	//                        row routes into chat, no tick.
	var wiExtraTasks = [];
	// Re-Entry-Sperre gegen die Doppelklick-Kaskade (Prüfer-Befund B3): renderTasks() baut die
	// Liste synchron neu, ein zweiter Klick traefe sonst den naechsten Posten.
	var wiTaskClickLock = false;
	// ECHTE Bool-Auswertung (Prüfer-Befund B6, Tobias 2026-09-11): ein String "false" ist in JS
	// truthy — !! "false" waere true und liesse einen offenen Posten vorzeitig verschwinden.
	// Nur echte Wahrheit zaehlt: true, 1, "1", "true", "yes", "on".
	function wiTaskBool( v ) {
		if ( true === v ) { return true; }
		if ( false === v || null === v || 'undefined' === typeof v ) { return false; }
		if ( 'number' === typeof v ) { return 1 === v; }
		if ( 'string' === typeof v ) {
			var s = v.trim().toLowerCase();
			return s === 'true' || s === '1' || s === 'yes' || s === 'on';
		}
		return false;
	}
	// STABILE KENNUNG eines Postens (Prüfer-Befund B2/B3): key > as_id > Label. Der Haken und
	// der Merge arbeiten damit statt mit dem Listen-Index — ein getickter Posten bleibt getickt,
	// auch wenn das Modell dieselbe Liste erneut schickt (oder die Anzeige neu gebaut wird).
	function wiTaskIdentity( t ) {
		if ( 'string' === typeof t ) {
			var str = t.trim();
			return str ? 'l:' + str.toLowerCase() : '';
		}
		if ( ! t || 'object' !== typeof t ) { return ''; }
		if ( t.key ) { return 'k:' + String( t.key ).toLowerCase(); }
		var asId = parseInt( t.as_id || t.asId, 10 );
		if ( asId > 0 ) { return 'a:' + asId; }
		var lbl = t.label || t.title || t.text || '';
		return lbl ? 'l:' + String( lbl ).trim().toLowerCase() : '';
	}
	// MERGE GEGEN DEN EIGENEN STAND (Prüfer-Befund B2): der Modell-Patch ERSETZT die Liste.
	// Ein lokal fertig+bestätigter Posten darf dabei nicht zurueckkommen. Er wird anhand der
	// stabilen Kennung wieder eingesetzt (bleibt damit versteckt) — auch wenn das Modell ihn
	// erneut als offen sendet. Lokal Bestaetigtes, das der Patch auslaesst, bleibt ebenfalls.
	function wiMergeTasksLocal( incoming, local ) {
		var inc = Array.isArray( incoming ) ? incoming.slice() : ( incoming && Array.isArray( incoming.items ) ? incoming.items.slice() : [] );
		var loc = Array.isArray( local ) ? local : ( local && Array.isArray( local.items ) ? local.items : [] );
		var confirmed = {};
		loc.forEach( function ( t ) {
			if ( ! t || 'object' !== typeof t ) { return; }
			if ( wiTaskBool( t.done ) && wiTaskBool( t.confirmed ) ) {
				var k = wiTaskIdentity( t );
				if ( k ) { confirmed[ k ] = t; }
			}
		} );
		var out = [];
		var used = {};
		inc.forEach( function ( t ) {
			var k = wiTaskIdentity( t );
			if ( k && confirmed[ k ] && ! used[ k ] ) {
				out.push( confirmed[ k ] );
				used[ k ] = true;
			} else {
				out.push( t );
			}
		} );
		Object.keys( confirmed ).forEach( function ( k ) {
			if ( ! used[ k ] ) { out.push( confirmed[ k ] ); }
		} );
		return out;
	}
	function wiNormalizeTask( task ) {
		var obj = ( 'string' === typeof task ) ? { label: task } : ( task || {} );
		var label = obj.label || obj.title || obj.text || '';
		if ( ! label ) { return null; }
		return {
			label: String( label ),
			done: wiTaskBool( obj.done ),
			confirmed: wiTaskBool( obj.confirmed ),
			priority: ( 'high' === obj.priority ) ? 'high' : 'low',
			kind: obj.kind || '',
			critical: !! obj.critical || 'preflight' === obj.kind,
			msg: obj.prompt || obj.action || ( ( cfg.i18n.taskDoNow || 'Let’s do this task now:' ) + ' ' + label ),
			key: obj.key ? String( obj.key ) : '',
			// as_id reist als stabile Kennung mit (Action-Scheduler-Bezug, noch ohne Hook).
			asId: ( parseInt( obj.as_id, 10 ) > 0 ) ? parseInt( obj.as_id, 10 ) : 0,
			// C8: the real settings/install link straight from the preflight item — no chat
			// prose to get wrong or go stale.
			actionUrl: obj.action_url ? String( obj.action_url ) : '',
			linkLabel: obj.link_label ? String( obj.link_label ) : '',
			// 'fact' | 'preflight', set by wiCollectTasks. factIndex is the position inside the
			// ORIGINAL facts.tasks array, so a tick can edit exactly that item.
			source: '',
			factIndex: -1
		};
	}
	function wiCollectTasks( facts ) {
		var f = facts || wiFluidFacts || {};
		var t = f ? f.tasks : null;
		var factItems = Array.isArray( t ) ? t : ( t && Array.isArray( t.items ) ? t.items : [] );
		var out = [];
		var i;
		for ( i = 0; i < factItems.length; i++ ) {
			var n = wiNormalizeTask( factItems[ i ] );
			if ( ! n ) { continue; }
			// Defensive cleanup: a post that is finished AND accepted never shows again, even if
			// an older snapshot still carries it (the server sanitizer drops it on the next turn).
			if ( n.done && n.confirmed ) { continue; }
			n.source = 'fact';
			n.factIndex = i;
			out.push( n );
		}
		if ( wiExtraTasks && wiExtraTasks.length ) {
			for ( i = 0; i < wiExtraTasks.length; i++ ) {
				var e = wiNormalizeTask( wiExtraTasks[ i ] );
				if ( ! e ) { continue; }
				e.source = 'preflight';
				out.push( e );
			}
		}
		if ( ! out.length && /[?&]wi_agent_demo_tasks=1/.test( location.search ) ) {
			[
				{ label: cfg.i18n.demoTask100ms || 'Set up the 100ms live studio', priority: 'high' },
				{ label: cfg.i18n.demoTaskMp4 || 'Upload your recorded MP4', priority: 'high' },
				{ label: cfg.i18n.demoTaskRegVideo || 'Add an intro video to your registration page' },
				{ label: cfg.i18n.demoTaskRegPage || 'Build your own registration page in the page builder', kind: 'preflight', critical: true, priority: 'high' }
			].forEach( function ( d ) { var dn = wiNormalizeTask( d ); if ( dn ) { dn.source = 'preflight'; out.push( dn ); } } );
		}
		// High-priority first, keep stable order otherwise.
		out.sort( function ( a, b ) { return ( a.priority === b.priority ) ? 0 : ( 'high' === a.priority ? -1 : 1 ); } );
		return out;
	}
	// The raw facts.tasks array (copy) — the tick edits exactly this before saving the session.
	function wiFactTaskArray() {
		var t = wiFluidFacts ? wiFluidFacts.tasks : null;
		if ( Array.isArray( t ) ) { return t.slice(); }
		if ( t && Array.isArray( t.items ) ) { return t.items.slice(); }
		return [];
	}
	// Confirm ONE assistant task: done AND confirmed -> it leaves the list. Pure session edit,
	// no model call — the host's tick is the final word (Tobias 2026-09-11, points 3+4).
	//
	// STABILER KEY STATT INDEX (Prüfer-Befund B2/B3): der Posten wird ueber seine Kennung
	// gesucht, nicht ueber die Listenposition — so trifft ein zweiter Klick nicht den naechsten
	// Posten. Der fertig+bestätigte Posten bleibt in den Fakten und wird nur nicht mehr
	// ANGEZEIGT (wiCollectTasks ueberspringt done+confirmed); dadurch erkennt wiMergeTasksLocal
	// ihn beim naechsten Modell-Patch wieder und holt ihn nicht zurueck.
	function wiConfirmTask( key ) {
		if ( ! key ) { return; }
		var arr = wiFactTaskArray();
		var idx = -1;
		for ( var i = 0; i < arr.length; i++ ) {
			if ( wiTaskIdentity( arr[ i ] ) === key ) { idx = i; break; }
		}
		if ( idx < 0 ) { return; }
		var raw = arr[ idx ];
		if ( 'string' === typeof raw ) {
			raw = { label: raw };
		} else if ( ! raw || 'object' !== typeof raw ) {
			return;
		}
		raw.done = true;
		raw.confirmed = true;
		arr[ idx ] = raw;
		wiFluidFacts.tasks = arr;
		scheduleSaveSession();
		renderTasks( wiFluidFacts );
	}
	// Confirm ALL assistant tasks at once. Preflight blockers are untouched.
	function wiConfirmAllTasks() {
		var arr = wiFactTaskArray();
		arr.forEach( function ( x, i ) {
			if ( 'string' === typeof x ) {
				arr[ i ] = { label: x, done: true, confirmed: true };
				return;
			}
			if ( x && 'object' === typeof x ) { x.done = true; x.confirmed = true; }
		} );
		wiFluidFacts.tasks = arr;
		scheduleSaveSession();
		renderTasks( wiFluidFacts );
	}
	// DIE TEILE (Tobias 2026-11-09): der laufende Auftrag im Faktenpanel, direkt ueber der
	// To-do-Liste. Eigene Funktion, weil das eine andere Sache ist: bei 'tasks' ist erledigt +
	// bestaetigt der Austritt aus der Liste, bei 'pieces' ist der Fortschritt die Auskunft und
	// ein erledigter Teil bleibt mit Haken stehen. Ein Tipp schickt GENAU diesen Teil in den
	// Chat ("Step 3: …"), die anderen bleiben unberuehrt.
	function wiPieceList( facts ) {
		var f = facts || wiFluidFacts || {};
		var raw = f ? f.pieces : null;
		var list = Array.isArray( raw ) ? raw : ( raw && Array.isArray( raw.items ) ? raw.items : [] );
		var out = [];
		for ( var i = 0; i < list.length; i++ ) {
			var p = list[ i ];
			if ( ! p ) { continue; }
			var o = ( 'string' === typeof p ) ? { label: p } : p;
			var label = String( o.label || o.title || '' ).trim();
			if ( ! label ) { continue; }
			var state = String( o.state || 'planned' );
			if ( 'running' !== state && 'done' !== state && 'skipped' !== state ) { state = 'planned'; }
			out.push( { label: label, state: state, note: o.note ? String( o.note ) : '', index: i } );
		}
		return out;
	}
	function wiPieceMessage( p ) {
		var tpl = cfg.i18n.pieceRun || 'Step %1$d: %2$s. Only this step now, the others stay as they are.';
		return String( tpl ).replace( '%1$d', String( p.index + 1 ) ).replace( '%2$s', p.label );
	}
	// Ein bestaetigter Write schliesst den laufenden Teil, genau wie im Mini (Tobias 2026-11-09):
	// das Modell schreibt seine Antwort VOR dem Werkzeug-Aufruf und sieht die Ruecklese nicht,
	// hier liegt sie vor. Nur genau EIN laufender Teil wird geschlossen; sonst bleibt die Liste.
	function wiCloseRunningPiece() {
		var list = ( wiFluidFacts && Array.isArray( wiFluidFacts.pieces ) ) ? wiFluidFacts.pieces : null;
		if ( ! list ) { return false; }
		var running = -1;
		var count = 0;
		for ( var i = 0; i < list.length; i++ ) {
			if ( list[ i ] && String( list[ i ].state || '' ) === 'running' ) {
				running = i;
				count++;
			}
		}
		if ( count !== 1 || running < 0 ) { return false; }
		var closed = {};
		var key;
		for ( key in list[ running ] ) {
			if ( Object.prototype.hasOwnProperty.call( list[ running ], key ) ) {
				closed[ key ] = list[ running ][ key ];
			}
		}
		closed.state = 'done';
		list[ running ] = closed;
		renderPieces( wiFluidFacts );
		scheduleSaveSession();
		return true;
	}

	function renderPieces( facts ) {
		var host = $( 'wi-agent-pieces' );
		if ( ! host ) { return; }
		var acc = $( 'wi-agent-pieces-acc' );
		var count = $( 'wi-agent-pieces-count' );
		var items = wiPieceList( facts );
		if ( ! items.length ) {
			host.hidden = true;
			host.innerHTML = '';
			if ( acc ) { acc.hidden = true; }
			if ( count ) { count.hidden = true; count.textContent = ''; }
			return;
		}
		var openCount = 0;
		var i;
		for ( i = 0; i < items.length; i++ ) {
			if ( 'done' !== items[ i ].state ) { openCount++; }
		}
		var h = '<ul class="wi-agent-tasks__list">';
		items.forEach( function ( p ) {
			var cls = 'wi-agent-task wi-agent-task--piece';
			if ( 'done' === p.state ) { cls += ' is-done'; }
			if ( 'running' === p.state ) { cls += ' is-high'; }
			var icon = ( 'done' === p.state ) ? 'dashicons-yes'
				: ( ( 'running' === p.state ) ? 'dashicons-update' : ( ( 'skipped' === p.state ) ? 'dashicons-marker' : '' ) );
			h += '<li class="' + cls + '">';
			h += '<button type="button" class="wi-agent-task__btn" data-piece-index="' + p.index + '"'
				+ ( ( 'done' === p.state || 'running' === p.state ) ? ' disabled' : '' ) + '>';
			// Geplanter Teil: die NUMMER des Teils, nicht ein Pfeil (Tobias 2026-11-09: im Mini
			// steht die Nummer, im Studio stand ein ">" — dieselbe Sache, dieselbe Anzeige).
			if ( '' !== icon ) {
				h += '<span class="wi-agent-task__check dashicons ' + icon + '" aria-hidden="true"></span>';
			} else {
				h += '<span class="wi-agent-task__num" aria-hidden="true">' + String( p.index + 1 ) + '</span>';
			}
			h += '<span class="wi-agent-task__label">' + esc( p.label );
			if ( p.note ) { h += '<span class="wi-agent-task__note">' + esc( p.note ) + '</span>'; }
			h += '</span>';
			if ( 'done' !== p.state && 'running' !== p.state ) {
				h += '<span class="wi-agent-task__cta">' + esc( cfg.i18n.taskCta || 'Do this now' ) + '</span>';
			}
			h += '</button></li>';
		} );
		h += '</ul>';
		host.innerHTML = h;
		host.hidden = false;
		if ( acc ) { acc.hidden = false; }
		if ( count ) {
			count.textContent = String( openCount );
			count.hidden = openCount <= 0;
		}
		if ( ! host.__wiPieceBound ) {
			host.__wiPieceBound = true;
			host.addEventListener( 'click', function ( e ) {
				var btn = wiClosestEl( e.target, 'wi-agent-task__btn' );
				if ( ! btn || btn.disabled ) { return; }
				var idx = parseInt( btn.getAttribute( 'data-piece-index' ), 10 );
				var cur = wiPieceList( wiFluidFacts );
				var piece = null;
				for ( var k = 0; k < cur.length; k++ ) {
					if ( cur[ k ].index === idx ) { piece = cur[ k ]; break; }
				}
				if ( ! piece ) { return; }
				wiOpenFactsDrawerIfMobile( false );
				doChatTurn( wiPieceMessage( piece ) );
			} );
		}
		wiSyncBusyState();
	}
	function renderTasks( facts ) {
		var host = $( 'wi-agent-tasks' );
		if ( ! host ) { return; }
		var tasks = wiCollectTasks( facts );
		var openCount = 0;
		var i;
		for ( i = 0; i < tasks.length; i++ ) { if ( ! tasks[ i ].done ) { openCount++; } }
		var acc = $( 'wi-agent-tasks-acc' );
		var count = $( 'wi-agent-tasks-count' );
		if ( ! tasks.length ) {
			// (Tobias 2026-08-27: "oder ausblenden wenn nichts zu tun ist") — no tasks at all,
			// the whole to-do accordion disappears so it never costs panel space.
			host.hidden = true; host.innerHTML = '';
			if ( acc ) { acc.hidden = true; }
			if ( count ) { count.hidden = true; count.textContent = ''; }
			return;
		}
		var title = cfg.i18n.tasksTitle || 'To finish your webinar';
		var intro = cfg.i18n.tasksIntro || 'These don’t block your webinar. Tap one and I’ll help you do it.';
		var factOpen = 0;
		for ( i = 0; i < tasks.length; i++ ) {
			if ( 'fact' === tasks[ i ].source ) { factOpen++; }
		}
		var h = '<div class="wi-agent-tasks__head"><span class="wi-agent-tasks__title">' + esc( title ) + '</span>';
		// CONFIRM ALL (Tobias 2026-09-11, point 3): "einzeln oder alle bestätigen". Only the
		// assistant's own list is affected — preflight blockers keep their own flow.
		if ( factOpen > 1 ) {
			h += '<button type="button" class="wi-agent-tasks__confirm-all" id="wi-agent-tasks-confirm-all">'
				+ esc( cfg.i18n.taskConfirmAll || 'Confirm all' ) + '</button>';
		}
		h += '</div>';
		h += '<p class="wi-agent-tasks__intro">' + esc( intro ) + '</p>';
		h += '<ul class="wi-agent-tasks__list">';
		tasks.forEach( function ( t, idx ) {
			var cls = 'wi-agent-task' + ( t.done ? ' is-done' : '' ) + ( t.critical ? ' is-critical' : '' ) + ( 'high' === t.priority ? ' is-high' : '' ) + ( 'fact' === t.source ? ' is-fact' : '' );
			h += '<li class="' + cls + '">';
			if ( 'fact' === t.source ) {
				// The tick is the host's confirmation. A button of its own, so it never fires the
				// route-to-chat button beside it and costs no model call. Traegt die STABILE
				// Kennung des Postens (nicht den Listen-Index) — Prüfer-Befund B3.
				h += '<button type="button" class="wi-agent-task__tick" data-task-confirm="' + escAttr( wiTaskIdentity( t ) ) + '"'
					+ ' aria-pressed="' + ( t.confirmed ? 'true' : 'false' ) + '"'
					+ ' title="' + escAttr( cfg.i18n.taskConfirmTitle || 'Done — close this task' ) + '"'
					+ ' aria-label="' + escAttr( cfg.i18n.taskConfirmTitle || 'Done — close this task' ) + '">';
				h += '<span class="dashicons ' + ( t.done ? 'dashicons-yes' : 'dashicons-marker' ) + '" aria-hidden="true"></span>';
				h += '</button>';
			}
			h += '<button type="button" class="wi-agent-task__btn" data-task-index="' + idx + '"' + ( t.done ? ' disabled' : '' ) + '>';
			if ( 'preflight' === t.source ) {
				h += '<span class="wi-agent-task__check dashicons ' + ( t.done ? 'dashicons-yes' : 'dashicons-arrow-right-alt2' ) + '" aria-hidden="true"></span>';
			}
			h += '<span class="wi-agent-task__label">' + esc( t.label ) + '</span>';
			if ( ! t.done ) { h += '<span class="wi-agent-task__cta">' + esc( cfg.i18n.taskCta || 'Do this now' ) + '</span>'; }
			h += '</button>';
			// C8: a real, clickable link straight to the settings/install page — sourced from
			// the preflight item itself, next to (not inside) the chat-trigger button.
			if ( ! t.done && t.actionUrl ) {
				h += '<a class="wi-agent-task__link" href="' + escAttr( t.actionUrl ) + '" target="_blank" rel="noopener noreferrer">';
				h += esc( t.linkLabel || cfg.i18n.taskOpenLink || 'Open' ) + '</a>';
			}
			h += '</li>';
		} );
		h += '</ul>';
		host.innerHTML = h;
		host.hidden = false;
		if ( acc ) { acc.hidden = false; }
		// (Tobias 2026-08-27: "bei den To-dos bitte die Anzahl hinmachen") — the accordion
		// header shows how many tasks are still open, so the collapsed list still tells the
		// host whether there is work left without taking up panel space.
		if ( count ) {
			count.textContent = String( openCount );
			count.hidden = openCount <= 0;
		}
		if ( ! host.__wiTaskBound ) {
			host.__wiTaskBound = true;
			host.addEventListener( 'click', function ( e ) {
				// DOPPELKLICK-SCHUTZ (Prüfer-Befund B3): renderTasks() baut die Liste synchron
				// neu. Ohne Sperre landet der zweite Klick eines Doppelklicks auf dem naechsten
				// Posten und hakt ihn faelschlich mit ab. 350 ms Re-Entry-Sperre.
				if ( wiTaskClickLock ) { return; }
				wiTaskClickLock = true;
				window.setTimeout( function () { wiTaskClickLock = false; }, 350 );
				// Tick first: the confirmation is deterministic and must not fall through to chat.
				// Der Wert ist die STABILE Kennung des Postens (kein Listen-Index) — B3.
				var tick = wiClosestEl( e.target, 'wi-agent-task__tick' );
				if ( tick ) { wiConfirmTask( tick.getAttribute( 'data-task-confirm' ) || '' ); return; }
				var all = wiClosestEl( e.target, 'wi-agent-tasks__confirm-all' );
				if ( all ) { wiConfirmAllTasks(); return; }
				var btn = wiClosestEl( e.target, 'wi-agent-task__btn' );
				if ( ! btn || btn.disabled ) { return; }
				var idx = parseInt( btn.getAttribute( 'data-task-index' ), 10 );
				var cur = wiCollectTasks( wiFluidFacts );
				var task = cur[ idx ];
				if ( ! task ) { return; }
				// Mobile (Tobias 2026-09-14): die Fakten-Leiste liegt als Overlay ÜBER dem Chat.
				// Ohne Schließen landet die Rückfrage im verdeckten Chat — der Host sieht "nichts".
				wiOpenFactsDrawerIfMobile( false );
				if ( task.critical ) { wiOfferTaskChoice( task ); }
				else if ( task.msg ) { doChatTurn( task.msg ); }
			} );
		}
		// #busy: renderTasks() replaces the task buttons' DOM, so re-apply the busy lock after a
		// re-render (e.g. renderFactsPanel({building:true}) during a build) — fresh buttons would
		// otherwise stay clickable until the next busy transition.
		wiSyncBusyState();
	}
	// (Tobias 2026-08-27: "zwischen Fakten und To-do-Liste die Akkordeons wechseln") — only one
	// panel accordion is open at a time. Opening the to-dos collapses the facts and vice versa,
	// so the two never stack and the to-dos can never push the facts out of view again.
	function wiWireFactsAccordion() {
		var accs = document.querySelectorAll( '.wi-agent-facts-acc' );
		if ( ! accs.length ) { return; }
		var i;
		for ( i = 0; i < accs.length; i++ ) {
			if ( accs[ i ].__wiAccBound ) { continue; }
			accs[ i ].__wiAccBound = true;
			accs[ i ].addEventListener( 'toggle', function () {
				if ( ! this.open ) { return; }
				var j;
				for ( j = 0; j < accs.length; j++ ) {
					if ( accs[ j ] !== this && accs[ j ].open ) { accs[ j ].open = false; }
				}
			} );
		}
	}
	// (Tobias 2026-09-15): "Das Erstellen ist beendet, dann soll es weitergehen mit der To-do-Liste.
	// Die soll aufklappen in den Fakten und er soll sie Schritt für Schritt durchgehen — er führt."
	// Two call sites:
	//   * the successful build terminal (wiFinishBuildApply, create AND improve) — opens the to-do
	//     list AND starts ONE hidden continuation turn so the agent leads through the open items;
	//   * a session load/switch (applySavedSessionBlob) — opens the list when open items exist, but
	//     NEVER starts a loop: the host must not trigger work just by opening the page.
	// wiTasksLeadFiredFor is the reload/rerender guard (campaign id + open-count, cleared when a new
	// build starts), so every build leads exactly once and no rerender can double-fire.
	var wiTasksLeadFiredFor = '';
	function wiOpenTasksAndLead( opts ) {
		var startLoop = !! ( opts && opts.startLoop );
		var tasks = wiCollectTasks( wiFluidFacts );
		var openTasks = tasks.some( function ( t ) { return ! t.done; } );
		var acc = $( 'wi-agent-tasks-acc' );
		if ( acc && openTasks ) {
			// Same "only one accordion open" rule as wiWireFactsAccordion(): opening the to-dos
			// collapses the facts (and any other fact accordion) — the two never stack.
			var accs = document.querySelectorAll( '.wi-agent-facts-acc' );
			for ( var i = 0; i < accs.length; i++ ) { accs[ i ].open = false; }
			acc.open = true;
		}
		if ( ! startLoop ) { return; } // return path: open only, never start a loop
		if ( ! openTasks ) { return; }
		var openCount = 0;
		for ( var j = 0; j < tasks.length; j++ ) { if ( ! tasks[ j ].done ) { openCount++; } }
		var campId = ( wiFluidFacts && wiFluidFacts.existing_webinar_id ) ? String( wiFluidFacts.existing_webinar_id ) : getActiveSessionId();
		var key = ( campId || 'new' ) + ':' + openCount;
		if ( key === wiTasksLeadFiredFor ) { return; } // already led this build/state — no double-fire
		wiTasksLeadFiredFor = key;
		// Fresh lead: reset the loop counter and start ONE hidden continuation turn. The
		// setTimeout(0) lets the build's own .finally() clear the in-flight counters first (same
		// reason the task_continue loop uses it), so the next turn does not fall into the busy queue.
		wiTaskLoopCount = 0;
		window.setTimeout( function () {
			if ( wiAgentBusy() ) { return; } // a turn is running again (previewInFlight/wiBuilding) — hold
			doChatTurn( '[[wi-task-continue]]', { hidden: true } );
		}, 0 );
	}
	// Critical preflight task -> "fix now / schedule in the lead days" choice, then route to chat.
	function wiOfferTaskChoice( task ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { if ( task.msg ) { doChatTurn( task.msg ); } return; }
		var old = thread.querySelector( '.wi-fluid-optrow' );
		if ( old ) { old.remove(); }
		var wrap = document.createElement( 'div' );
		wrap.className = 'wi-fluid-optrow wi-agent-taskchoice';
		var lead = document.createElement( 'p' );
		lead.className = 'wi-agent-fieldedit__lead';
		lead.textContent = cfg.i18n.taskChoiceLead || 'Shall we sort this out now, or schedule it for one of the days before your webinar?';
		wrap.appendChild( lead );
		var row = document.createElement( 'div' );
		row.className = 'wi-agent-fieldedit__row';
		// Der Posten-eigene Auftrag (task.msg aus dem Preflight-Prompt) hat Vorrang vor dem
		// generischen Satz — sonst bekommt der Agent nur das Label zu sehen (Tobias 2026-09-14).
		var fixNowMsg = task.msg || ( cfg.i18n.taskFixNowMsg || 'Let’s look at this now and fix it together: %s' ).replace( '%s', task.label );
		var opts = [
			{ label: cfg.i18n.taskFixNow || 'Look at it now', msg: fixNowMsg },
			{ label: cfg.i18n.taskScheduleLater || 'Schedule it before the webinar', msg: ( cfg.i18n.taskScheduleMsg || 'Schedule this on one of the days before the webinar starts: %s' ).replace( '%s', task.label ) }
		];
		opts.forEach( function ( o ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'button';
			b.textContent = o.label;
			b.addEventListener( 'click', function () { doChatTurn( o.msg ); } );
			row.appendChild( b );
		} );
		wrap.appendChild( row );
		thread.appendChild( wrap );
		// Leiste schließen und ans Ende scrollen, damit die Rückfrage wirklich sichtbar ist.
		wiOpenFactsDrawerIfMobile( false );
		scrollAgentStreamToEnd();
	}
	// Pull readiness blockers from the preflight REST endpoint into the task list.
	// C8 — remembers the preflight task keys shown on the LAST load so a re-check (tab focus
	// back, e.g. host installed SureMail in another tab) can tell what just got resolved.
	// null = nothing loaded yet, so the very first load never falsely announces a "fix".
	var wiPreflightTaskKeys = null;
	function wiLoadPreflightTasks() {
		var id = ( wiFluidFacts && wiFluidFacts.existing_webinar_id ) ? wiFluidFacts.existing_webinar_id : effectiveSessionWebinarId();
		// Readiness tasks belong to an existing webinar. On a blank "create new" session
		// they are noise — the host has not even said what the webinar is about yet.
		if ( ! ( id > 0 ) ) {
			if ( wiExtraTasks && wiExtraTasks.length ) { wiExtraTasks = []; renderTasks( wiFluidFacts ); }
			wiPreflightTaskKeys = null;
			return;
		}
		var path = '/preflight-tasks?webinar_id=' + encodeURIComponent( id );
		api( path, 'GET' ).then( function ( res ) {
			if ( res && res.ok && Array.isArray( res.tasks ) ) {
				var newKeys = {};
				res.tasks.forEach( function ( t ) {
					if ( t && t.key ) { newKeys[ String( t.key ) ] = t.label || t.key; }
				} );
				if ( wiPreflightTaskKeys ) {
					var resolved = [];
					Object.keys( wiPreflightTaskKeys ).forEach( function ( k ) {
						if ( ! newKeys.hasOwnProperty( k ) ) { resolved.push( wiPreflightTaskKeys[ k ] ); }
					} );
					if ( resolved.length ) { wiAnnouncePreflightResolved( resolved ); }
				}
				wiPreflightTaskKeys = newKeys;
				wiExtraTasks = res.tasks;
				renderTasks( wiFluidFacts );
			}
		} ).catch( function () {} );
	}

	// C8 — one short chat line when the host comes back from fixing something (e.g. SureMail
	// tab) instead of leaving them to notice a task quietly vanished.
	function wiAnnouncePreflightResolved( labels ) {
		var text = ( 1 === labels.length )
			? ( cfg.i18n.taskResolvedOne || 'Nice, that’s sorted now: %s' ).replace( '%s', labels[ 0 ] )
			: ( cfg.i18n.taskResolvedMany || 'Nice, these are sorted now: %s' ).replace( '%s', labels.join( ', ' ) );
		appendChatMessage( 'agent', text );
	}

	// C8 — re-check readiness tasks when the host comes back to this tab (no polling; only on
	// an actual return), throttled so rapid focus/visibility events do not double-fire.
	var wiPreflightRefreshedAt = 0;
	function wiMaybeRefreshPreflightTasks() {
		var now = Date.now();
		if ( now - wiPreflightRefreshedAt < 4000 ) { return; }
		wiPreflightRefreshedAt = now;
		wiLoadPreflightTasks();
	}

	// Mobile: right facts panel becomes a collapsible drawer.
	// 1024px, matching the CSS overlay breakpoint — see wi-agent-admin.css. Below this the
	// facts panel is a slide-in overlay; it must never stack under the chat.
	function wiIsMobileAgent() { return window.matchMedia && window.matchMedia( '(max-width: 1024px)' ).matches; }
	function wiToggleFactsDrawer( force ) {
		var layout = document.querySelector( '.wi-agent-layout' );
		var panel = $( 'wi-agent-facts-panel' );
		var toggle = $( 'wi-agent-facts-toggle' );
		if ( ! layout || ! panel ) { return; }
		var open = ( undefined === force ) ? ! layout.classList.contains( 'wi-agent-drawer-open' ) : !! force;
		layout.classList.toggle( 'wi-agent-drawer-open', open );
		if ( toggle ) { toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' ); }
	}
	function wiOpenFactsDrawerIfMobile( open ) {
		if ( wiIsMobileAgent() ) { wiToggleFactsDrawer( !! open ); }
	}
	function wiFactsDrawerIsOpen() {
		var layout = document.querySelector( '.wi-agent-layout' );
		return !!( layout && layout.classList.contains( 'wi-agent-drawer-open' ) );
	}
	function wiInitFactsDrawer() {
		var panel = $( 'wi-agent-facts-panel' );
		if ( ! panel || $( 'wi-agent-facts-toggle' ) ) { return; }
		var t = document.createElement( 'button' );
		t.type = 'button';
		t.id = 'wi-agent-facts-toggle';
		t.className = 'wi-agent-facts-toggle';
		t.setAttribute( 'aria-controls', 'wi-agent-facts-panel' );
		t.setAttribute( 'aria-expanded', 'false' );
		t.title = cfg.i18n.factsDrawerOpen || 'Your webinar';
		t.innerHTML = '<span class="dashicons dashicons-clipboard" aria-hidden="true"></span>'
			+ '<span class="screen-reader-text">' + esc( cfg.i18n.factsDrawerOpen || 'Your webinar' ) + '</span>';
		t.addEventListener( 'click', function () { wiToggleFactsDrawer(); } );
		// Sits with the other toolbar icons, top right (Tobias 2026-07-26): floating over the
		// composer covered the buttons, and hiding it entirely would make the facts
		// unreachable on a narrow window. Toolbar keeps it findable without stealing room.
		var toolbarEnd = document.querySelector( '.wi-agent-toolbar-end' );
		if ( toolbarEnd ) {
			toolbarEnd.appendChild( t );
			t.classList.add( 'wi-agent-toolbar-btn', 'wi-agent-toolbar-btn--icon' );
		} else {
			document.body.appendChild( t );
		}
		// A close affordance inside the drawer head.
		var head = panel.querySelector( '.wi-agent-facts-panel__head' );
		if ( head && ! head.querySelector( '.wi-agent-facts-close' ) ) {
			var c = document.createElement( 'button' );
			c.type = 'button';
			c.className = 'wi-agent-facts-close';
			c.setAttribute( 'aria-label', cfg.i18n.factsDrawerClose || 'Close' );
			c.innerHTML = '&times;';
			c.addEventListener( 'click', function () { wiToggleFactsDrawer( false ); } );
			head.appendChild( c );
		}
		// Best Practice Schliessen (Tobias 2026-09-13): Escape und ein Klick ausserhalb der
		// Leiste schliessen das Drawer — wie das X oben. Der Toggle selbst ist ausgenommen,
		// sonst wuerde sein Klick das gerade geoeffnete Drawer sofort wieder schliessen.
		// Capture-Phase, damit dieser Handler VOR dem Fokusmodus-Handler laeuft: der wird vom
		// (frueher geladenen) wi-agent-shared.js in der Bubble-Phase registriert. So schliesst
		// Escape nur die oberste Ebene (das Drawer); der Fokusmodus bleibt an, und erst der
		// naechste Escape verlaesst ihn.
		document.addEventListener( 'keydown', function ( ev ) {
			if ( 'Escape' === ev.key && wiFactsDrawerIsOpen() ) {
				wiToggleFactsDrawer( false );
				ev.stopPropagation();
			}
		}, true );
		document.addEventListener( 'click', function ( ev ) {
			if ( ! wiFactsDrawerIsOpen() ) { return; }
			if ( panel.contains( ev.target ) || t.contains( ev.target ) ) { return; }
			wiToggleFactsDrawer( false );
		} );
	}


	// Seed the facts panel from the currently loaded webinar so improve / "continue draft" mode
	// reflects the real campaign (title, type, id) instead of "nothing collected yet". Only fills
	// gaps — anything the chat already learned stays; new chat facts merge on top.
	function wiSeedFactsFromWebinar() {
		if ( ! wiFluidChatOn() ) {
			return;
		}
		var id = effectiveSessionWebinarId();
		var meta = id > 0 ? wiWebinarMeta[ String( id ) ] : null;
		// This runs on every target change, before the campaign's own settings arrive — so it is
		// the first place that must let go of the previous campaign's values.
		var changed = id > 0 ? wiReleaseCampaignSeededFacts( id ) : false;
		if ( id > 0 && ! wiFluidFacts.existing_webinar_id ) {
			wiFluidFacts.existing_webinar_id = String( id );
			wiFactsSeededKeys.existing_webinar_id = true;
			wiFactsSeededVals.existing_webinar_id = String( id );
			wiFactsSeededFrom = id;
			changed = true;
		}
		if ( ! wiFluidFacts.title ) {
			var t = ( meta && meta.title ) ? meta.title : sessionDraftTitle();
			// Only a title read off the campaign belongs to the campaign; a draft title the host
			// is still working on is his and must not be released on the next switch.
			if ( t ) {
				wiFluidFacts.title = t;
				if ( meta && meta.title ) { wiFactsSeededKeys.title = true; wiFactsSeededVals.title = t; wiFactsSeededFrom = id; }
				changed = true;
			}
		}
		if ( ! wiFluidFacts.type && meta && meta.type ) {
			wiFluidFacts.type = /auto|evergreen/i.test( meta.type ) ? 'evergreen' : 'live';
			wiFactsSeededKeys.type = true;
			wiFactsSeededVals.type = wiFluidFacts.type;
			wiFactsSeededFrom = id;
			changed = true;
		}
		if ( changed ) {
			renderFactsPanel( wiFluidFacts, {} );
			scheduleSaveSession();
		}
		// B1: the dropdown/list meta above only has id/title/type. Fetch the campaign's real
		// settings (language, reminders, video, publish state) so "improve an existing one"
		// shows a filled panel right away — before the host types a single word.
		if ( id > 0 ) {
			wiLoadCampaignFacts( id );
		}
	}

	// B1 — request sequence so a fast second target switch cannot let a stale response for the
	// PREVIOUS webinar land after the host already picked a different one.
	var wiCampaignFactsSeq = 0;
	// BQ: numbers this browser has already been told are gone. Without this the panel would
	// re-seed the same dead id on the next render, re-ask the server and repeat the sentence.
	var wiKnownMissingCampaigns = {};
	function wiLoadCampaignFacts( id ) {
		id = parseInt( id, 10 ) || 0;
		if ( id < 1 ) { return; }
		if ( wiKnownMissingCampaigns[ String( id ) ] ) { return; }
		var seq = ++wiCampaignFactsSeq;
		api( '/campaign-facts/' + id, 'GET' ).then( function ( res ) {
			if ( seq !== wiCampaignFactsSeq ) { return; }
			if ( ! res || ! res.ok ) { return; }
			// #E-013 Teil 1: opening an existing webinar shows its real stored values right away,
			// not only once the host repeats them in the chat.
			wiSetTargetCampaignTruth( res.target_campaign );
			wiApplyCampaignFacts( id, res.facts || {}, res.published );
		} ).catch( function ( err ) {
			// BQ (Tobias 2026-07-29): a resumed session can carry a webinar that was deleted in
			// another tab. The server says so plainly — 404 wi_agent_campaign_not_found, measured
			// on staging — and this handler used to swallow it, so the panel kept showing
			// "WEBINAR-ID <n>" and the agent kept talking about it until the host sent a message.
			// Only a definite "not found" clears anything: a timeout or a 500 must never take the
			// host's webinar off his screen.
			if ( ! err || ( 'wi_agent_campaign_not_found' !== err.code && 404 !== err.status ) ) { return; }
			wiForgetMissingCampaign( id );
		} );
	}

	/**
	 * Drop a webinar number that no longer stands for anything, and say so once.
	 *
	 * The server-side guard (#A1310, wi_agent_chat_enforce_target) already does this for every
	 * reply. This is the other door: page load and target pick, where no message has been sent yet.
	 */
	function wiForgetMissingCampaign( id ) {
		var key = String( id );
		if ( wiKnownMissingCampaigns[ key ] ) { return; }
		wiKnownMissingCampaigns[ key ] = true;
		if ( String( effectiveSessionWebinarId() ) !== key ) { return; }
		// A stale dropdown can still offer a campaign that was deleted since the page loaded.
		var sel = $( 'wi-agent-target' );
		// '' is the "— Create new webinar —" option; '0' would match nothing and leave it blank.
		if ( sel && String( sel.value ) === key ) { sel.value = ''; }
		sessionDraft.webinarId = 0;
		if ( wiFluidFacts.existing_webinar_id ) { delete wiFluidFacts.existing_webinar_id; }
		wiSetTargetCampaignTruth( null );
		delete wiCampaignPublishedMap[ key ];
		syncSessionWebinarHeading();
		syncTargetPillLabel();
		renderFactsPanel( wiFluidFacts, {} );
		scheduleSaveSession();
		var line = cfg.i18n.webinarGone || '';
		if ( line ) { appendChatMessage( 'agent', line.replace( '%d', key ) ); }
	}

	// Which panel values came from a campaign (not from the host), and from which one. A value the
	// host typed is his and stays; a value we copied out of campaign A stops being true the moment
	// the target becomes campaign B.
	var wiFactsSeededFrom = 0;
	var wiFactsSeededKeys = {};
	// ...and WHAT the campaign wrote there. Without the value, "campaign-seeded" stays true even
	// after the host has renamed the title or changed the language in the chat (a chat turn
	// replaces the whole facts object, so no single mark is ever cleared) — and the next target
	// switch would then throw the host's own words away. Measured on staging: six keys get marked,
	// among them title and language.
	var wiFactsSeededVals = {};

	// Same value? Ids arrive as number and string ('174' vs 174), reminders/video can be arrays.
	function wiFactsSameValue( a, b ) {
		if ( a === b ) { return true; }
		if ( a == null || b == null ) { return false; }
		if ( 'object' === typeof a || 'object' === typeof b ) {
			try { return JSON.stringify( a ) === JSON.stringify( b ); } catch ( e ) { return false; }
		}
		return String( a ) === String( b );
	}

	/**
	 * Target switched — release only what the PREVIOUS campaign put in the panel, so the new one
	 * can fill it. Anything the host typed was never recorded here and is left alone.
	 *
	 * Measured on staging before this existed (276 -> 174, both paths seeded): the panel kept
	 * campaign A's title, webinar id and reminder count next to campaign B's publish state and
	 * start time — "Webhook Learning Test EWEBHOOK (Veröffentlicht)" over "Webinar-ID 276" while
	 * the target already was 174. This panel is how the host knows WHICH webinar he is changing.
	 *
	 * @param {number|string} id Campaign the panel is about to describe.
	 * @return {boolean} True when something was released (caller must re-render).
	 */
	function wiReleaseCampaignSeededFacts( id ) {
		if ( ! wiFactsSeededFrom || String( wiFactsSeededFrom ) === String( id ) ) {
			return false;
		}
		var changed = false;
		Object.keys( wiFactsSeededKeys ).forEach( function ( k ) {
			if ( ! wiFluidFacts.hasOwnProperty( k ) ) {
				return;
			}
			// Only let go of what STILL reads exactly as the campaign wrote it. Anything the host
			// has changed since (title renamed in the chat, language switched, pencil edit) is his
			// and stays — that is what a switch must never delete.
			if ( wiFactsSeededVals.hasOwnProperty( k ) && ! wiFactsSameValue( wiFluidFacts[ k ], wiFactsSeededVals[ k ] ) ) {
				return;
			}
			delete wiFluidFacts[ k ];
			changed = true;
		} );
		wiFactsSeededKeys = {};
		wiFactsSeededVals = {};
		wiFactsSeededFrom = 0;
		return changed;
	}

	// The campaign's own settings are the BASELINE, not an override — anything the host
	// already told the chat (or edited by hand) must win. Only fills gaps that are still empty.
	function wiApplyCampaignFacts( id, facts, published ) {
		if ( String( effectiveSessionWebinarId() ) !== String( id ) ) { return; }
		var changed = wiReleaseCampaignSeededFacts( id );
		wiFactsSeededFrom = parseInt( id, 10 ) || 0;
		Object.keys( facts || {} ).forEach( function ( k ) {
			var cur = wiFluidFacts[ k ];
			if ( cur === undefined || cur === null || '' === cur ) {
				wiFluidFacts[ k ] = facts[ k ];
				wiFactsSeededKeys[ k ] = true;
				wiFactsSeededVals[ k ] = facts[ k ];
				changed = true;
			}
		} );
		if ( 'boolean' === typeof published ) {
			wiCampaignPublishedMap[ String( id ) ] = published;
			changed = true;
		}
		// #E-013 Teil 1: the ground truth (timezone/duration/time) can be the only new thing this
		// load adds — every wish key may already be filled, so "changed" above stays false and the
		// panel would silently keep showing "not set" for fields the campaign actually has.
		if ( changed || wiTargetCampaignTruth ) {
			renderFactsPanel( wiFluidFacts, {} );
			scheduleSaveSession();
		}
	}

	// #A-live integration: pull an MP4/recorded-video URL out of the facts (kernel/chat may store it
	// under media/video_url/reg_video, or inline in video/notes) so the build hand-off spells it out
	// for the planner -> media {type,url} arg -> lp_cta_video_url + reg-page custom_video_url.
	function wiMediaUrlFromFacts( f ) {
		if ( ! f ) { return ''; }
		if ( f.media && f.media.url ) { return String( f.media.url ); }
		var cand = [ f.video_url, f.mp4_url, f.media_url, f.reg_video, f.intro_video ];
		for ( var i = 0; i < cand.length; i++ ) { if ( cand[ i ] && /^https?:\/\//i.test( String( cand[ i ] ) ) ) { return String( cand[ i ] ); } }
		var scan = [ f.video, f.notes, f.mail_notes ];
		for ( var j = 0; j < scan.length; j++ ) {
			var v = scan[ j ];
			var str = Array.isArray( v ) ? v.join( ' ' ) : ( v && typeof v === 'object' ? '' : String( v == null ? '' : v ) );
			var m = str.match( /https?:\/\/\S+\.mp4(?:\?\S*)?/i );
			if ( m ) { return m[ 0 ]; }
		}
		return '';
	}
	// #A-live integration: describe the evergreen recurring schedule (instant-access + blocks of
	// time/weekdays) so the planner can emit the schedule arg. Accepts a structured facts.schedule
	// { instant_access, blocks:[{time, weekdays|days}] } if the kernel/chat provides one.
	function wiScheduleIntentText( f ) {
		if ( ! f || ! f.schedule || typeof f.schedule !== 'object' ) { return ''; }
		var sch = f.schedule;
		var parts = [];
		if ( sch.instant_access === false ) { parts.push( 'turn OFF same-day instant access ("Heute – Sofortzugang")' ); }
		else if ( sch.instant_access === true ) { parts.push( 'keep same-day instant access ON' ); }
		// #evergreen-tz (2026-09-13): carry the recurring air-times' own IANA zone into the
		// canonical intent, so the kernel's parse_evergreen_schedule_from_intent() can put it on
		// the schedule arg. Without this the zone never left the panel and an evergreen fell back
		// to the SITE timezone (measured: "18:00 Europe/Berlin" stored as America/Panama).
		if ( sch.timezone && /^[A-Za-z]+\/[A-Za-z_+0-9-]+$/.test( String( sch.timezone ) ) ) {
			parts.push( 'timezone ' + String( sch.timezone ) );
		}
		var blocks = Array.isArray( sch.blocks ) ? sch.blocks : [];
		blocks.forEach( function ( b ) {
			if ( ! b || ! b.time ) { return; }
			var days = b.weekdays || b.days || [];
			if ( Array.isArray( days ) && days.length ) { parts.push( 'a session at ' + b.time + ' on ' + days.join( '/' ) ); }
		} );
		if ( ! parts.length ) { return ''; }
		return 'Evergreen recurring schedule: ' + parts.join( '; ' ) + '. Disable any other schedule block.';
	}

	// THREE SEPARATE VIDEOS (Tobias decision): reg teaser / thank-you clip / webinar-room MP4 each land
	// on their own surface. Spell each per-surface fact into the canonical intent with the EXACT
	// surface-labelled wording the kernel matches (parse_video_surfaces_from_intent → structured
	// reg_media / ty_media / room_media args). The webinar room only accepts MP4 — an embed is refused
	// server-side (reload restarts video+CTAs, breaks tracking). Each line is its OWN sentence so the
	// kernel's per-surface regexes (which stop at ". ; \n") isolate each URL cleanly.
	function wiSurfaceVideoUrl( v ) {
		if ( ! v ) { return ''; }
		if ( 'string' === typeof v ) { return /^https?:\/\//i.test( v ) ? v.replace( /^\s+|\s+$/g, '' ) : ''; }
		if ( 'object' === typeof v && v.url && /^https?:\/\//i.test( String( v.url ) ) ) { return String( v.url ).replace( /^\s+|\s+$/g, '' ); }
		return '';
	}
	function wiSurfaceVideoLines( f ) {
		var lines = [];
		var reg = wiSurfaceVideoUrl( f.reg_video );
		if ( reg ) { lines.push( 'Registration page video (teaser): ' + reg ); }
		var room = wiSurfaceVideoUrl( f.webinar_video );
		if ( room ) { lines.push( 'Webinar room video (MP4): ' + room ); }
		var ty = wiSurfaceVideoUrl( f.ty_video );
		if ( ty ) { lines.push( 'Thank-you page video: ' + ty ); }
		return lines;
	}

	// f.commerce carried only { provider, url } into a bare "offer link URL" clause before — the kernel's
	// extract_commerce_frame() infers the provider from keywords in the intent text itself, so a digistore
	// or woo URL without its keyword silently downgraded to the generic "url" provider (and a non-digistore
	// URL was rejected outright unless the sentence also said sell/offer/checkout/etc.). Spell the provider
	// keyword back in so the host's chosen CTA actually survives into the built webinar.
	//
	// #Chat-Weg (§1, 2026-10-05): the free prompt sentence did not name the host's AFFILIATE ID, although
	// the panel asks for it and stores it (wi_commerce_affiliate). The sentence is what the planner reads,
	// so his answer travels with it now — under the same name the panel and the kernel use. Only when he
	// really gave one: an empty fact adds nothing to the sentence. A value that is not a plain word is
	// dropped rather than spelled into a prompt (the kernel strips what cannot stand in a query parameter
	// anyway — commerce_affiliate_id()).
	function wiCommerceAffiliateText( c ) {
		if ( ! c ) { return ''; }
		var raw = ( c.affiliate != null && '' !== String( c.affiliate ) ) ? c.affiliate
			: ( ( c.affiliate_id != null && '' !== String( c.affiliate_id ) ) ? c.affiliate_id : '' );
		if ( '' === String( raw ) ) { return ''; }
		var id = String( raw ).replace( /\s+/g, '' ).slice( 0, 100 );
		if ( ! /^[A-Za-z0-9._\-]+$/.test( id ) ) { return ''; }
		return ' with affiliate ID ' + id;
	}
	function wiCommerceIntentText( f ) {
		var c = f.commerce;
		if ( ! c || ! c.url ) { return ''; }
		var aff = wiCommerceAffiliateText( c );
		if ( 'digistore' === c.provider ) { return 'digistore offer link ' + c.url + aff; }
		if ( 'woo' === c.provider ) { return 'woocommerce offer link ' + c.url + aff; }
		return 'offer link ' + c.url + aff;
	}

	// f.cta_timing is free host chat text ("nach 20 Minuten", "mid", "20 minutes in") that was never sent
	// to the kernel at all. extract_cta_timing() only understands a few fixed English shapes (after/at N
	// minutes, or the early/mid/middle/late presets), so normalize into one of those shapes here; anything
	// that doesn't fit is dropped rather than shipped as unparsable free text the kernel would just ignore.
	function wiCtaTimingIntentText( f ) {
		var t = f.cta_timing;
		if ( ! t || 'string' !== typeof t ) { return ''; }
		var m = t.match( /(\d{1,3})/ );
		if ( m ) {
			var mins = parseInt( m[ 1 ], 10 );
			if ( ! isNaN( mins ) ) {
				if ( mins < 0 ) { mins = 0; }
				if ( mins > 180 ) { mins = 180; }
				return 'show the offer after ' + mins + ' minutes';
			}
		}
		var lower = t.toLowerCase();
		if ( /\bearly\b|\bfr[uü]h\b/.test( lower ) ) { return 'cta timing early'; }
		if ( /\bmid(?:dle)?\b|\bmitt(?:e|ig)\b/.test( lower ) ) { return 'cta timing middle'; }
		if ( /\blate\b|\bsp[aä]t\b/.test( lower ) ) { return 'cta timing late'; }
		return '';
	}

	// f.mail_cta (the 1-click register link for the post-live reminder mail) was never surfaced into the
	// intent at all, so extract_mail_cta_url() — which requires the literal phrase "link to <url>" — had
	// nothing to match and the reminder mail shipped without a join link.
	function wiMailCtaIntentText( f ) {
		var u = f.mail_cta;
		if ( ! u || 'string' !== typeof u || ! /^https?:\/\//i.test( u ) ) { return ''; }
		return 'Reminder mail link to ' + u;
	}

	// #AT (2026-07-28, guitar webinar): f.start_time / f.start_timezone / f.duration_minutes were
	// collected in the chat and confirmed twice out loud — and then dropped right here, so the build
	// stamped the silent 14-day default at whatever o'clock it happened to run, 60 minutes long.
	// Both write paths already exist in the kernel (start_time from #0t, duration_minutes from #0x);
	// only the sentence never mentioned them. Emitted as OWN sentences, like the CTA/mail clauses
	// below, so the reminder/CTA minute regexes (bounded by the next period) can never cross into
	// these numbers.
	function wiStartTimeIntentText( f ) {
		var t = f.start_time;
		if ( ! t || 'string' !== typeof t ) { return ''; }
		t = t.replace( /^\s+|\s+$/g, '' ).replace( /[.]+$/, '' );
		if ( ! t ) { return ''; }
		var out = 'Start time ' + t;
		var tz = f.start_timezone;
		if ( tz && 'string' === typeof tz && /^[A-Za-z][A-Za-z0-9_+\-\/]{2,63}$/.test( tz ) ) { out += ' (' + tz + ')'; }
		return out;
	}

	// #E-055 (2026-08-04, follow-up to #E-054): facts.start_date existed everywhere EXCEPT in the
	// sentence this file hands to the kernel — measured 0 places in the whole plugin that write
	// args['start_date'], while the model was told (wi-agent-chat.php) to pass the named day and
	// "never turn it into a day count". A host who names 8 September therefore got NOTHING written
	// and the generator's "+2 days" stayed standing. Returns the ISO day, or '' when it is not a
	// plain calendar date — the kernel's parse_start_date_expression() is the strict judge, this is
	// only the gate that keeps garbage out of the sentence.
	function wiStartDateIso( f ) {
		var d = f && f.start_date;
		if ( ! d || 'string' !== typeof d ) { return ''; }
		d = d.replace( /^\s+|\s+$/g, '' );
		if ( ! /^\d{4}-\d{2}-\d{2}$/.test( d ) ) { return ''; }
		var parts = d.split( '-' );
		var y = parseInt( parts[ 0 ], 10 );
		var mo = parseInt( parts[ 1 ], 10 );
		var da = parseInt( parts[ 2 ], 10 );
		if ( y < 2000 || y > 2100 || mo < 1 || mo > 12 || da < 1 || da > 31 ) { return ''; }
		var probe = new Date( Date.UTC( y, mo - 1, da ) );
		if ( probe.getUTCFullYear() !== y || ( probe.getUTCMonth() + 1 ) !== mo || probe.getUTCDate() !== da ) { return ''; }
		return d;
	}

	// Own sentence for the improve branch, same shape as wiStartTimeIntentText() above. The create
	// branch says it inline ("starting on 2026-09-08"); the kernel accepts both spellings.
	function wiStartDateIntentText( f ) {
		var iso = wiStartDateIso( f );
		return iso ? ( 'Start date ' + iso ) : '';
	}

	function wiDurationIntentText( f ) {
		var d = f.duration_minutes;
		if ( d == null || d === '' ) { return ''; }
		var mins = parseInt( d, 10 );
		if ( isNaN( mins ) || mins < 1 || mins > 1440 ) { return ''; }
		return 'The webinar itself runs ' + mins + ' minutes';
	}

	// Compose one dense canonical intent sentence from the collected facts for the
	// existing preview_plan() pipeline (Slice 1 hand-off).
	// #A1371: the credibility line the host gave about himself ("15 Jahre Studio, 400 Titel").
	// The chat prompt asks for it and stores it in facts.speaker, the facts panel ticks it off —
	// and it was carried nowhere, so lp_host_info was empty on all 194 campaigns on staging.
	// Quoted in the intent so a clause appended behind it can never be read as part of the text;
	// double quotes and line breaks are therefore stripped here (see parse_host_info_from_intent).
	function wiHostCredibilityText( f ) {
		var raw = f && f.speaker;
		if ( Array.isArray( raw ) ) { raw = raw.join( ', ' ); }
		if ( ! raw || 'string' !== typeof raw ) { return ''; }
		return raw.replace( /["\r\n]+/g, ' ' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ).slice( 0, 300 );
	}

	// WER HAELT DAS WEBINAR (Tobias 2026-08-05, Befund 1d): the NAME of the person who appears in
	// the webinar. Collected by the prompt, kept by the allowlist, shown in the panel — and carried
	// nowhere, so the kernel fell back to the logged-in account and a real registration page read
	// "Deine Trainerin - Tobias" for a webinar held by a woman.
	// Which of the two names belongs on the page is decided by facts.role: when an agency, an
	// assistant or a partner is typing (role customer/both) the copy speaks in the CLIENT's name,
	// not the typist's. Same quoted marker shape as the credibility and goal clauses below, so a
	// clause appended behind it can never be read as part of the name.
	function wiHostNameText( f ) {
		var role = ( f && 'string' === typeof f.role ) ? f.role.toLowerCase() : '';
		var raw = ( ( 'customer' === role || 'both' === role ) && f && f.client_name ) ? f.client_name : ( f && f.host );
		if ( ! raw || 'string' !== typeof raw ) { return ''; }
		return raw.replace( /["\r\n]+/g, ' ' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ).slice( 0, 120 );
	}

	// #A1377: the host's answer to "Was soll nach dem Webinar anders sein?" — the one the prompt
	// calls "der Massstab fuer alles darunter" and the panel lists right after the title. It was
	// collected, shown, and then carried nowhere: measured through the kernel's own
	// build_wizard_session_for_agent() on staging, the AI writer got "Goal: <the topic>" — the
	// SUBJECT of the webinar in place of its PURPOSE — on every single agent build.
	// Quoted for the same reason as the credibility line above, and cleaned the same way.
	function wiGoalText( f ) {
		var raw = f && f.goal;
		if ( Array.isArray( raw ) ) { raw = raw.join( ', ' ); }
		if ( ! raw || 'string' !== typeof raw ) { return ''; }
		return raw.replace( /["\r\n]+/g, ' ' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ).slice( 0, 300 );
	}

	// P6 v4.0 (#A1466): the four facts that were collected, kept by the allowlist and shown in the
	// panel — and then carried NOWHERE. Measured 2026-08-04 on 4.17.203: 'testimonial_line',
	// 'opening_hook', 'usp' and 'participant_goal' appear in wi_agent_chat_merge_facts()'s allowed
	// list and in the panel labels, but grep found zero readers past that point. The build order
	// this function composes is the ONLY road from the panel to the AI writer (the kernel puts it
	// into the writer's prompt as "Host request:" via build_agent_dialog_block()), so a fact that
	// is not in this sentence is a fact no text ever reads — chain link 4 missing, exactly the way
	// it was missing for participant_goal for five days.
	// Same shape as the credibility and goal clauses above: own labelled sentence, quoted, quotes
	// and line breaks stripped so a following clause can never be read as part of the text.
	function wiExtraFactClause( f, key, label, maxlen ) {
		var raw = f && f[ key ];
		if ( Array.isArray( raw ) ) { raw = raw.join( ', ' ); }
		if ( ! raw || 'string' !== typeof raw ) { return ''; }
		// maxlen defaults to 300 (keeps every clause a tight quote). accepted_invitation is the
		// host's WORD-FOR-WORD approved invitation and the writer's voice anchor, so a 300-char
		// cap would amputate a long invitation mid-sentence — this one key gets the full dialog
		// room (12000, the _agent_dialog ceiling) instead. All other fact clauses stay at 300.
		if ( ! maxlen ) { maxlen = 300; }
		var clean = raw.replace( /["\r\n]+/g, ' ' ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' ).slice( 0, maxlen );
		return clean ? ( '. ' + label + ': "' + clean + '"' ) : '';
	}
	function wiP6FactClauses( f ) {
		return wiExtraFactClause( f, 'participant_goal', 'Participant goal' )
			+ wiExtraFactClause( f, 'testimonial_line', 'Participant result' )
			+ wiExtraFactClause( f, 'opening_hook', 'Opening hook' )
			+ wiExtraFactClause( f, 'usp', 'Unique strength' )
			// WAS DER GASTGEBER VERKAUFT (Tobias 2026-08-05, Befund 4): facts.offer wird erfragt,
			// reist in der Uebergabe mit und steht in der Leiste — und hatte hier keine Klausel.
			// wiCommerceIntentText() daneben liest f.commerce.url, ein Objekt, das auf diesem Weg nie
			// entsteht; der Satz, den der Gastgeber ueber sein Angebot geschrieben hat, erreichte
			// deshalb keinen einzigen Text. Dieselbe Falle wie bei participant_goal.
			//
			// DAS WORT "offer" STEHT ABSICHTLICH NICHT IM ETIKETT: extract_commerce_frame() im
			// Faehigkeiten-Kern sucht im GANZEN Auftragssatz nach sell/offer/product/checkout und
			// nimmt dann die erste beste Adresse darin als Verkaufslink — auch eine, die als
			// Referenzseite gemeint war. "Host offering" traegt die Bedeutung, ohne diesen Schalter
			// umzulegen.
			+ wiExtraFactClause( f, 'offer', 'Host offering' )
			// AKZEPTIERTE EINLADUNG ALS FAKT (Tobias 2026-08-26, "Sog statt Druck"): facts.accepted_invitation
			// ist der wörtlich abgesegnete Einladungstext des Gastgebers — der Anker, von dem
			// Registrierungsseite und Erinnerungsmails ausgehen. Wie offer oben hatte er hier keine
			// Klausel und erreichte deshalb keinen Text, den der Kernel-Writer schreibt (dieselbe
			// Falle wie participant_goal). Eigene Zeile, damit der Writer die abgesegnete Stimme
			// als Ausgangspunkt nutzt: gleiche Stimme, gleiche Sog-Muster — nie 1:1 kopiert.
			+ wiExtraFactClause( f, 'accepted_invitation', 'Accepted invitation', 12000 );
	}

	function wiCanonicalIntentFromFacts( action ) {
		var f = wiFluidFacts || {};
		var surfaceLines = wiSurfaceVideoLines( f );
		if ( 'improve' === action ) {
			var id = f.existing_webinar_id || effectiveSessionWebinarId();
			var changes = [];
			if ( f.title ) { changes.push( 'title "' + f.title + '"' ); }
			if ( f.topic ) { changes.push( 'topic ' + f.topic ); }
			if ( f.audience ) { changes.push( 'audience ' + f.audience ); }
			if ( f.reminders != null && f.reminders !== '' ) { changes.push( f.reminders + ' reminder emails' ); }
			if ( f.video ) { changes.push( 'video ' + f.video ); }
			// Same drop as the create branch below: the offer-link fact never reached the kernel here either.
			var commerceTxtI = wiCommerceIntentText( f );
			if ( commerceTxtI ) { changes.push( commerceTxtI ); }
			if ( Array.isArray( f.mail_notes ) && f.mail_notes.length ) { changes.push( f.mail_notes.join( '; ' ) ); }
			// Legacy single-MP4 conflation ONLY when no per-surface video is given (backward compat);
			// with surface videos we keep reg/room/ty strictly separate below.
			if ( ! surfaceLines.length ) {
				var mediaUrl = wiMediaUrlFromFacts( f );
				if ( mediaUrl ) { changes.push( 'use this recorded MP4 as the webinar video and put it on the registration page: ' + mediaUrl ); }
			}
			var schedTxt = wiScheduleIntentText( f );
			if ( schedTxt ) { changes.push( schedTxt ); }
			var out = ( 'Improve webinar ' + ( id || '' ) + ' in place (only the changed fields, do not recreate)' + ( changes.length ? ( ': ' + changes.join( ', ' ) ) : '' ) ).replace( /^\s+|\s+$/g, '' );
			if ( surfaceLines.length ) { out += '. ' + surfaceLines.join( '. ' ) + '.'; }
			// cta_timing / mail_cta dropped here too — see create branch note below. Own sentences so the
			// kernel's timing regex (which stops at the next period) never crosses into an unrelated number.
			var ctaTimingTxtI = wiCtaTimingIntentText( f );
			if ( ctaTimingTxtI ) { out += '. ' + ctaTimingTxtI; }
			var mailCtaTxtI = wiMailCtaIntentText( f );
			if ( mailCtaTxtI ) { out += '. ' + mailCtaTxtI; }
			// #AT: the improve branch lost clock time and length on the very same path ("change the
			// date to 15 August" over the panel threw them away a second time).
			// #E-055: improve is the tool a host reaches for when he finds the WRONG day on his
			// webinar — the named day has to survive this branch too, not only create.
			var startDateTxtI = wiStartDateIntentText( f );
			if ( startDateTxtI ) { out += '. ' + startDateTxtI; }
			var startTimeTxtI = wiStartTimeIntentText( f );
			if ( startTimeTxtI ) { out += '. ' + startTimeTxtI; }
			var durTxtI = wiDurationIntentText( f );
			if ( durTxtI ) { out += '. ' + durTxtI; }
			// #Axxx: facts.language (the WEBINAR/participant language) was collected and shown in
			// the facts panel but never sent to the kernel on improve — only the create branch
			// below carried it, so "switch the language to Spanish" on an EXISTING webinar never
			// reached wi_improve_webinar's args at all (see augment_agent_args_from_intent() /
			// parse_language_from_intent() in inc/wi-capability-kernel.php).
			if ( f.language ) { out += '. Language: ' + f.language; }
			if ( wiHostNameText( f ) ) { out += '. Host name: "' + wiHostNameText( f ) + '"'; }
			if ( wiHostCredibilityText( f ) ) { out += '. Host credibility: "' + wiHostCredibilityText( f ) + '"'; }
			if ( wiGoalText( f ) ) { out += '. Goal: "' + wiGoalText( f ) + '"'; }
			out += wiP6FactClauses( f );
			return out;
		}
		var type = ( 'evergreen' === f.type ) ? 'evergreen' : 'live';
		var name = f.title || f.topic || 'my webinar';
		var s = 'Create a ' + type + ' webinar titled "' + name + '"';
		if ( f.topic && f.topic !== name ) { s += ' about ' + f.topic; }
		if ( f.audience ) { s += ' for ' + f.audience; }
		if ( 'live' === type ) {
			// #E-055: a day the host actually NAMED goes into the sentence as itself and NOTHING
			// else — no day count beside it, or the kernel would have two answers to one question.
			var startIsoC = wiStartDateIso( f );
			if ( startIsoC ) {
				s += ', starting on ' + startIsoC;
			} else {
			// #AT: the 14 was stamped in silence. Marked as provisional so the kernel can say it out
			// loud in the plan notes instead of the host finding a wrong date on the live page later.
			var hasDays = ( f.start_offset_days != null && f.start_offset_days !== '' );
			var days = hasDays ? parseInt( f.start_offset_days, 10 ) : 14;
			if ( ! isNaN( days ) && days >= 0 ) { s += ', starting in ' + days + ' days' + ( hasDays ? '' : ' (no date given yet)' ); }
			}
		}
		var rem = ( f.reminders != null && f.reminders !== '' ) ? parseInt( f.reminders, 10 ) : 3;
		if ( ! isNaN( rem ) ) { s += ', ' + rem + ' reminder emails'; }
		if ( '100ms' === f.video ) { s += ', built-in 100ms live studio'; }
		else if ( 'embed' === f.video ) { s += ', embedded video stream'; }
		// Bare URL dropped the provider before — see wiCommerceIntentText() note above.
		var commerceTxtC = wiCommerceIntentText( f );
		if ( commerceTxtC ) { s += ', ' + commerceTxtC; }
		if ( f.motivation ) { s += '. Motivation: ' + f.motivation; }
		if ( f.reference_url ) { s += '. Reference page: ' + f.reference_url; }
		if ( f.language ) { s += '. Language: ' + f.language; }
		if ( wiHostNameText( f ) ) { s += '. Host name: "' + wiHostNameText( f ) + '"'; }
		if ( wiHostCredibilityText( f ) ) { s += '. Host credibility: "' + wiHostCredibilityText( f ) + '"'; }
		if ( wiGoalText( f ) ) { s += '. Goal: "' + wiGoalText( f ) + '"'; }
		if ( surfaceLines.length ) {
			s += '. ' + surfaceLines.join( '. ' ) + '.';
		} else {
			var mediaUrlC = wiMediaUrlFromFacts( f );
			if ( mediaUrlC ) { s += '. Use this recorded MP4 as the webinar video and put it on the registration page: ' + mediaUrlC; }
		}
		var schedTxtC = wiScheduleIntentText( f );
		if ( schedTxtC ) { s += '. ' + schedTxtC; }
		// f.cta_timing / f.mail_cta were never sent to the kernel at all before — see notes above. Own
		// sentences so the timing regex (bounded by the next period) can't cross into an unrelated number.
		var ctaTimingTxtC = wiCtaTimingIntentText( f );
		if ( ctaTimingTxtC ) { s += '. ' + ctaTimingTxtC; }
		var mailCtaTxtC = wiMailCtaIntentText( f );
		if ( mailCtaTxtC ) { s += '. ' + mailCtaTxtC; }
		// #AT: clock time is a live concept (evergreen carries its times in the schedule blocks
		// above); the length applies to both formats.
		if ( 'live' === type ) {
			var startTimeTxtC = wiStartTimeIntentText( f );
			if ( startTimeTxtC ) { s += '. ' + startTimeTxtC; }
		}
		var durTxtC = wiDurationIntentText( f );
		if ( durTxtC ) { s += '. ' + durTxtC; }
		s += wiP6FactClauses( f );
		return s;
	}

	// #0v: single place that owns the wiBuilding flag, so the "already building" guard below and the
	// watchdog can never drift apart. Setting it true arms the watchdog, setting it false disarms it.
	function wiSetBuilding( on ) {
		wiBuilding = !! on;
		if ( ! on ) { wiStopBuildCountdown(); }
		if ( wiBuildingTimer ) { clearTimeout( wiBuildingTimer ); wiBuildingTimer = null; }
		if ( ! wiBuilding ) {
			// #task1 (Prüfer-Befund 1): the lock cleared. The in-flight marker is NOT reset here —
			// it is owned by wiBuildFetch()'s own .finally(), so this setter can never tear it down
			// while a request is still settling. The watchdog reads the counter directly.
			wiBuildStartedAt = 0;
			// #0§: every way a build ends — apply succeeds, apply fails, consent gets declined here
			// in wiRunBuildHandoff(), or the watchdog below lets go of a stuck state — clears the
			// flag through this one setter, so this is the one place a chat turn doChatTurn() held
			// back can go out for real, instead of staying queued forever.
			wiDrainQueuedChatMessages();
			wiSyncBusyState();
			return;
		}
		// #task1: arming the lock starts the clock the watchdog measures its hard cap against.
		if ( ! wiBuildStartedAt ) { wiBuildStartedAt = Date.now(); }
		wiBuildingTimer = setTimeout( wiBuildingWatchdog, WI_BUILDING_CHECK_MS );
		wiSyncBusyState();
	}

	// #task1 (Prüfer-Befund 1): the watchdog. Two cases, no silent fallback:
	//   * A request is verifiably running (wiBuildInFlightCount > 0): keep the lock and re-arm,
	//     but not forever — past the 20-min hard cap the lock is released AND the host is told,
	//     honestly, so a dead connection can never lock him out for the rest of the session.
	//   * No request is running (0) yet wiBuilding is still true: that is a stuck flag — release
	//     it silently and drain the queue, writing nothing into the conversation (a real failure
	//     is reported by the request's own .catch() branch, never here).
	function wiBuildingWatchdog() {
		wiBuildingTimer = null;
		if ( ! wiBuilding ) { return; }
		if ( wiBuildInFlightCount > 0 ) {
			var elapsed = Date.now() - ( wiBuildStartedAt || Date.now() );
			if ( elapsed < WI_BUILDING_HARD_CAP_MS ) {
				// A build legitimately takes 3–10 min — re-arm instead of killing a good build with
				// a false failure message.
				wiBuildingTimer = setTimeout( wiBuildingWatchdog, WI_BUILDING_CHECK_MS );
				return;
			}
			// Hard cap reached with a request still in the air — release AND tell the host. No
			// silent fallback, no permanent lock. The request itself is aborted a few seconds later
			// by wiBuildFetch()'s own deadline, after this message has already gone out.
			wiBuildStartedAt = 0;
			wiSetBuilding( false );
			appendChatMessage( 'agent', cfg.i18n.buildStuckReleased || "That's taking unusually long. I've released the build — feel free to try again." );
			return;
		}
		// No request in the air but the lock never cleared — a stuck flag. Release it silently.
		// The watchdog must NEVER write a failure here; the request's own .catch() does that.
		// #A-async: EXCEPT when an async build poll is deliberately between two rounds — its ~3 s
		// pauses are the design, not a hang. Re-arm instead of releasing; the poll loop itself
		// terminates (wiFinishBuildApply / wiBuildFailure) once the job is done or gave up.
		if ( wiBuildPollActive ) {
			wiBuildingTimer = setTimeout( wiBuildingWatchdog, WI_BUILDING_CHECK_MS );
			return;
		}
		try { if ( window.console && console.warn ) { console.warn( '[WI Agent] build watchdog released a stuck building state' ) } } catch ( e ) {}
		wiBuildStartedAt = 0;
		wiSetBuilding( false );
	}

	// #0§: drains the queue doChatTurn() fills while wiBuilding is true. Several turns typed during
	// one build are joined into a single follow-up message, in the order they were typed, so the
	// agent gets one coherent turn instead of racing several /chat requests against each other.
	function wiDrainQueuedChatMessages() {
		if ( ! wiQueuedChatMessages.length ) { return; }
		var combined = wiQueuedChatMessages.join( '\n' );
		wiQueuedChatMessages = [];
		doChatTurn( combined, { skipEcho: true } );
	}

	// #task1 (Prüfer-Befund 1): the single gateway every build fetch goes through. It owns the
	// in-flight marker (wiBuildInFlightCount) — incremented here right before the request goes out,
	// decremented in .finally() — so the marker is false/0 whether the request resolves, rejects or
	// is aborted, and can never be stuck at true by a wiSetBuilding() that only tracks wiBuilding.
	// The AbortController + deadline give a dead connection a bounded life instead of leaving it
	// open forever; the deadline fires just AFTER the watchdog's hard cap has already released the
	// lock and told the host, so the watchdog always speaks first and this abort only tidies up the
	// dangling fetch. The marker is reset here, not in wiSetBuilding(), for the same reason.
	function wiBuildFetch( args, ok, fail ) {
		wiBuildInFlightCount++;
		var ctrl = ( typeof AbortController !== 'undefined' ) ? new AbortController() : null;
		var deadline = null;
		if ( ctrl ) {
			deadline = setTimeout( function () { try { ctrl.abort(); } catch ( e ) {} }, WI_BUILDING_HARD_CAP_MS + 10000 );
		}
		api( '/invoke', 'POST', args, ctrl ? ctrl.signal : undefined ).then( ok ).catch( function ( err ) {
			var aborted = ( ctrl && ctrl.signal && ctrl.signal.aborted ) || ( err && err.name === 'AbortError' );
			if ( aborted ) { return; } // the watchdog already told the host — stay silent
			if ( fail ) { fail( err ); }
		} ).finally( function () {
			if ( deadline ) { clearTimeout( deadline ); }
			if ( wiBuildInFlightCount > 0 ) { wiBuildInFlightCount--; }
			// #busy: the last build request just settled. wiSetBuilding(false) ran while this counter
			// was still > 0 (its .then runs before this .finally), so its wiSyncBusyState() saw "busy".
			// Re-sync here so the buttons re-enable exactly once the counter reaches 0.
			wiSyncBusyState();
		} );
	}

	function wiRunBuildHandoff( build ) {
		// #0v: one "build it" must produce exactly ONE webinar. A build takes ~40 seconds, and every
		// chat turn coming back with res.build started another one — a host who politely answers the
		// agent's OWN follow-up question mid-build got a second and a third webinar (2026-07-28:
		// campaigns 223/224/225, same title, two of them published with reminders already queued,
		// ~39 extra WordPress pages). wiBuilding was set here but only ever checked in doApply().
		// The host's answer still reaches the conversation — it just must not start a second build.
		if ( wiBuilding ) {
			appendChatMessage( 'agent', cfg.i18n.buildAlreadyRunning || 'I am still building. I will take your answer along.' );
			return;
		}
		var action = ( build && 'improve' === build.action ) ? 'improve' : 'create';
		// #AT-2: 'create' + live + no start_offset_days at all would otherwise fall straight through
		// to wiCanonicalIntentFromFacts()'s silent 14-day guess (see #AT there). Ask via the existing
		// resumedAskDate question ONCE per conversation instead — a host who says "build it" again
		// without a date the second time gets the old (documented) 14-day fallback, never a stall.
		if ( 'create' === action && wiFluidFacts && 'evergreen' !== wiFluidFacts.type ) {
			var hasStartDays = ( wiFluidFacts.start_offset_days != null && wiFluidFacts.start_offset_days !== '' );
			// #E-055: a named day counts just as much as a day count here. Without this a host who
			// already said "8 September" was asked for his date a SECOND time, right before the build.
			var hasStartDate = ( '' !== wiStartDateIso( wiFluidFacts ) );
			if ( ! hasStartDays && ! hasStartDate && ! wiAskedLiveDate ) {
				wiAskedLiveDate = true;
				appendChatMessage( 'agent', ( cfg.i18n.buildNeedsDate || 'One more thing before I build: ' ) + ( cfg.i18n.resumedAskDate || 'Wann soll es stattfinden?' ) + ( cfg.i18n.buildDateAnyDayHint || ' If any day works for you, just say "whenever is fine" and I will build it.' ) );
				return;
			}
		}
		if ( 'improve' === action && wiFluidFacts.existing_webinar_id ) {
			setAgentTargetValue( wiFluidFacts.existing_webinar_id );
		}
		var intent = wiCanonicalIntentFromFacts( action );
		if ( ! intent ) { return; }
		lastIntent = intent;

		// #task3: the build body, run once the "reuse the parked texts from before?" question is
		// answered (or immediately when there is nothing to ask). reuseToken, when set, is stamped
		// onto the apply plan as approved_texts so the kernel reuses the already-generated texts
		// instead of paying for a second generation.
		var startBuild = function ( reuseToken ) {
			// (Tobias 2026-09-15): a NEW build leads the to-do list again — clear the guard that
			// stopped the previous build's post-build lead from firing twice on reload/rerender.
			wiTasksLeadFiredFor = '';
			wiSetBuilding( true );
			var cBtn = $( 'wi-agent-confirm' );
			if ( cBtn ) { cBtn.disabled = true; }
			// Deep-Flow #4 / Evergreen+MP4: do NOT show "Webinar-Inhalte werden mit KI erstellt (1–2 Min)…"
			// or the building state before the confirmation gate has actually passed — otherwise the host
			// sees a build running that they never confirmed, and a declined consent leaves it dangling.
			ensureConsent().then( function ( ok ) {
				if ( ! ok ) { wiSetBuilding( false ); setStatus( '' ); renderFactsPanel( wiFluidFacts, { ready: true } ); return; }
				renderFactsPanel( wiFluidFacts, { building: true } );
				wiShowThinking( cfg.i18n.statusApplyCreating || cfg.i18n.applying || '' );
				wiStartBuildCountdown( cfg.i18n.statusApplyCreating || cfg.i18n.applying || '' );
				wiBuildFetch(
					{ tool: 'wi_preview_plan', args: { intent: intent, session: buildPlanSessionPayload() } },
					function ( res ) {
						// #A1284: we are here BECAUSE the host confirmed "build it". Showing the plan
						// card with its clarify wizard now re-opens a question round both sides just
						// closed. Tobias: "Wir waren uns beide einig, dass wir keine Fragen mehr
						// stellen — dann muss dieser Teil auch nicht mehr kommen." Render silently:
						// lastPlan is still set, the build still runs, only the questions stay away.
						renderPlan( res, { silent: true } );
						if ( ! lastPlan ) { wiBuildFailure( action, null ); return; }
						wiApplyBuiltPlan( reuseToken || undefined );
					},
					function ( err ) {
						wiBuildFailure( action, err );
					}
				);
			} ).catch( function ( err ) {
				// #0v: ensureConsent() resolves rather than rejects today, but a throw anywhere in the
				// handler above must not leave the door locked for the rest of the session.
				wiBuildFailure( action, err );
			} );
		};

		// #task3: a fresh, title-matching text pack parked before the host reloaded (after the
		// approval halt) — ask instead of silently paying for a second generation. Reuse only
		// applies to a create: an improve refresh has no approval halt and no parked pack.
		var reuseOffer = ( 'create' === action ) ? wiPendingTextsOfferFor( wiFluidFacts && wiFluidFacts.title, wiFluidFacts && wiFluidFacts.type ) : null;
		if ( reuseOffer ) {
			wiAskTextsReuse( reuseOffer, function ( take ) {
				var token = take ? reuseOffer.token : null;
				if ( ! take ) { wiPendingTextsOffer = null; }
				startBuild( token );
			} );
			return;
		}
		startBuild( null );
	}

	// KEIN BAU OHNE JA (Tobias 2026-08-13): the create step comes back with the finished texts and
	// no webinar when the host has not approved them yet. Found the same way findCreateResult()
	// finds its step — the plan keeps every step result verbatim.
	function wiFindTextsApprovalHalt( res ) {
		var steps = ( res && res.data && res.data.results ) ? res.data.results : [];
		for ( var i = 0; i < steps.length; i++ ) {
			var out = ( steps[ i ] && steps[ i ].result ) ? steps[ i ].result : null;
			if ( out && ! out.ok && 'texts_approval_required' === out.code && out.data && out.data.approval_token ) {
				return out.data;
			}
		}
		if ( res && ! res.ok && 'texts_approval_required' === res.code && res.data && res.data.approval_token ) {
			return res.data;
		}
		return null;
	}

	// Carry the host's yes down to the create step. The kernel only reuses the parked texts when it
	// sees this token, so without it the approval would silently pay for a second generation.
	// #task3 (Prüfer-Befund 4): the token is stamped onto a DEEP COPY that only travels to the
	// server — never onto the live plan object, which is kept on the session (planEnvelope →
	// scheduleSaveSession → browser storage + server-side session history). Otherwise the approval
	// key would leak into both, exactly what this function's job must not do. Returns the copy.
	function wiStampApprovedTextsOnPlan( plan, token ) {
		if ( ! plan || ! token ) { return plan; }
		var copy = ( typeof JSON !== 'undefined' ) ? JSON.parse( JSON.stringify( plan ) ) : plan;
		var steps = ( copy && copy.steps ) ? copy.steps : [];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( steps[ i ] && 'wi_create_webinar' === steps[ i ].tool ) {
				if ( ! steps[ i ].args ) { steps[ i ].args = {}; }
				steps[ i ].args.approved_texts = token;
			}
		}
		return copy;
	}

	// Email bodies arrive as HTML. Shown as escaped markup they would be unreadable, and shown raw
	// they would be an injection hole — so: block tags become line breaks, the rest is dropped, and
	// what is left is escaped on the way into the DOM.
	function wiPlainTextFromHtml( raw ) {
		var s = String( raw || '' );
		s = s.replace( /<\s*br\s*\/?>/gi, '\n' );
		s = s.replace( /<\s*\/\s*(p|div|tr|h[1-6]|li)\s*>/gi, '\n' );
		s = s.replace( /<[^>]*>/g, '' );
		s = s.replace( /&nbsp;/gi, ' ' );
		s = s.replace( /\n{3,}/g, '\n\n' );
		return s.replace( /^\s+|\s+$/g, '' );
	}

	// #task3: the parked pack cached on load (wiPendingTextsOffer), but only when its title matches
	// the webinar the host is about to build AND its type does too. Matching keeps us from offering
	// one webinar's texts on a different build — or a live pack on an evergreen build (Prüfer-Befund
	// 2) — and an exact normalized match is deliberately strict: a mismatch means "write new", the
	// safe direction. No fuzzy matching beyond the shared normalization (Prüfer-Befund 3): foreign
	// texts on the wrong webinar are worse than one generation too many.
	function wiPendingTextsOfferFor( title, type ) {
		var o = wiPendingTextsOffer;
		if ( ! o || ! o.token || ! o.title ) { return null; }
		// Prüfer-Befund 2: never offer a live pack on an evergreen build or the other way round.
		var targetType = ( 'evergreen' === ( type || '' ) ) ? 'evergreen' : 'live';
		var offerType = ( 'evergreen' === ( o.type || '' ) ) ? 'evergreen' : 'live';
		if ( targetType !== offerType ) { return null; }
		// Prüfer-Befund 3: both sides normalized identically — trim, collapse repeated whitespace,
		// ignore case — because the server parks the derived, sanitized title while the JS holds the
		// raw host title.
		var norm = function ( s ) {
			return String( s || '' ).replace( /^\s+|\s+$/g, '' ).replace( /\s+/g, ' ' ).toLowerCase();
		};
		var a = norm( o.title );
		var b = norm( title );
		if ( ! a ) { return null; }
		// The JS title is empty but a fresh pack is parked: still offer it and let the host see the
		// PARKED title in the question — more honest than silently paying for a second generation.
		if ( ! b ) { return o; }
		return ( a === b ) ? o : null;
	}

	// #task3: read the host's parked text pack once on load. Fire-and-forget — a failure (network,
	// consent not yet given) just means "no offer", never blocks the agent.
	function wiFetchPendingTextsOffer() {
		api( '/invoke', 'POST', { tool: 'wi_agent_pending_texts', args: {} } ).then( function ( res ) {
			var d = ( res && res.data ) ? res.data : null;
			if ( d && d.pending && d.token && d.title ) {
				wiPendingTextsOffer = { token: d.token, title: d.title, type: d.type || '' };
			} else {
				wiPendingTextsOffer = null;
			}
		} ).catch( function () {
			wiPendingTextsOffer = null;
		} );
	}

	// #task3: the "I still have the texts from before — take them, or write new?" box. Same visual
	// language as the texts-approval checkpoint below: two plain buttons, one yes, one no. The
	// callback receives true (take them) or false (write new).
	function wiAskTextsReuse( offer, done ) {
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { done( false ); return; }
		var old = thread.querySelector( '.wi-agent-texts-reuse' );
		if ( old ) { old.remove(); }
		var box = document.createElement( 'div' );
		box.className = 'wi-agent-texts-reuse';
		box.style.cssText = 'margin:8px 0 14px;padding:14px;border:1px solid #c3c4c7;border-left:3px solid #2271b1;border-radius:8px;background:#fff;';
		var tpl = cfg.i18n.textsReuseQuestion || 'I still have the texts from before for "%s" — take them, or write new?';
		var msg = ( offer && offer.title ) ? tpl.replace( '%s', String( offer.title ) ) : tpl.replace( /(%s|"")/g, '' ).replace( /\s{2,}/g, ' ' );
		var p = document.createElement( 'p' );
		p.style.cssText = 'margin:0 0 12px;color:#50575e;font-size:13px;';
		p.textContent = msg;
		box.appendChild( p );
		var row = document.createElement( 'div' );
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'button button-primary';
		yes.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		yes.textContent = cfg.i18n.textsReuseTake || 'Take them';
		yes.addEventListener( 'click', function () { box.remove(); done( true ); } );
		var no = document.createElement( 'button' );
		no.type = 'button';
		no.className = 'button';
		no.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		no.textContent = cfg.i18n.textsReuseRewrite || 'Write new';
		no.addEventListener( 'click', function () { box.remove(); done( false ); } );
		row.appendChild( yes );
		row.appendChild( no );
		box.appendChild( row );
		thread.appendChild( box );
		if ( 'function' === typeof scrollAgentStreamToElement ) { scrollAgentStreamToElement( box, 'nearest' ); }
	}

	// The checkpoint itself: every generated text the host is about to send out, then one yes.
	// Rendered into the conversation because that is where the host is already looking, and left
	// there afterwards so he can still read what he approved.
	function wiRenderTextsApproval( halt ) {
		wiSetBuildBusy( false );
		wiHideThinking();
		wiSetBuilding( false );
		setStatus( '' );
		renderFactsPanel( wiFluidFacts, { ready: true } );
		var thread = $( 'wi-agent-thread' );
		if ( ! thread ) { return; }
		var old = thread.querySelector( '.wi-agent-texts-approval' );
		if ( old ) { old.remove(); }
		var box = document.createElement( 'div' );
		box.className = 'wi-agent-texts-approval';
		box.style.cssText = 'margin:8px 0 14px;padding:14px;border:1px solid #c3c4c7;border-left:3px solid #2271b1;border-radius:8px;background:#fff;';
		var html = '<strong style="display:block;margin:0 0 4px;font-size:14px;">' + esc( cfg.i18n.textsApprovalTitle || 'Read these before I build' ) + '</strong>';
		html += '<p style="margin:0 0 12px;color:#50575e;font-size:13px;">' + esc( cfg.i18n.textsApprovalIntro || '' ) + '</p>';
		( halt.texts || [] ).forEach( function ( item ) {
			if ( ! item || ! item.text ) { return; }
			html += '<div style="margin:0 0 12px;">';
			html += '<strong style="display:block;margin-bottom:3px;font-size:12px;color:#1d2327;">' + esc( item.label || item.key || '' ) + '</strong>';
			html += '<div style="white-space:pre-wrap;font-size:13px;line-height:1.5;color:#2c3338;">' + esc( wiPlainTextFromHtml( item.text ) ) + '</div>';
			html += '</div>';
		} );
		html += '<p style="margin:10px 0 0;color:#50575e;font-size:12px;">' + esc( cfg.i18n.textsApprovalHint || '' ) + '</p>';
		box.innerHTML = html;
		var row = document.createElement( 'div' );
		row.style.cssText = 'display:flex;flex-wrap:wrap;gap:8px;margin:12px 0 0;';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'button button-primary';
		yes.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		yes.textContent = cfg.i18n.textsApprovalConfirm || 'Yes, build it';
		yes.addEventListener( 'click', function () {
			row.remove();
			if ( wiBuilding ) { return; }
			wiSetBuilding( true );
			wiSetBuildBusy( true );
			renderFactsPanel( wiFluidFacts, { building: true } );
			wiShowThinking( cfg.i18n.statusApplyWriting || cfg.i18n.applying || '' );
			wiApplyBuiltPlan( halt.approval_token );
		} );
		var no = document.createElement( 'button' );
		no.type = 'button';
		no.className = 'button';
		no.style.cssText = 'border-radius:16px;white-space:normal;height:auto;padding:6px 14px;';
		no.textContent = cfg.i18n.textsApprovalReject || 'Not yet';
		no.addEventListener( 'click', function () {
			row.remove();
			// #task3 (Prüfer-Befund 3): the texts were just parked server-side for THIS build. Cache
			// the offer right here so a SECOND "build it" in the same window offers reuse instead of
			// paying for a new generation. title/type come from the facts of the build that parked
			// them, so a later wiPendingTextsOfferFor() match on the same title+type finds them.
			wiPendingTextsOffer = { token: halt.approval_token, title: ( wiFluidFacts && wiFluidFacts.title ) || '', type: ( wiFluidFacts && wiFluidFacts.type ) || '' };
			appendChatMessage( 'agent', cfg.i18n.textsApprovalHeld || '' );
		} );
		row.appendChild( yes );
		row.appendChild( no );
		box.appendChild( row );
		thread.appendChild( box );
		if ( 'function' === typeof scrollAgentStreamToElement ) { scrollAgentStreamToElement( box, 'nearest' ); }
	}

	function wiFindBuildPending( res ) {
		var steps = ( res && res.data && res.data.results ) ? res.data.results : [];
		for ( var i = 0; i < steps.length; i++ ) {
			var out = ( steps[ i ] && steps[ i ].result ) ? steps[ i ].result : null;
			if ( out && ! out.ok && 'build_pending' === out.code && out.data && out.data.build_key ) {
				return out.data;
			}
		}
		if ( res && ! res.ok && 'build_pending' === res.code && res.data && res.data.build_key ) {
			return res.data;
		}
		return null;
	}

	// Like wiStampApprovedTextsOnPlan, but stamps the build_key of the running job onto the
	// create step. Deep copy, never mutates the live plan (same rule as the approval token).
	function wiStampBuildKeyOnPlan( plan, buildKey ) {
		if ( ! plan || ! buildKey ) { return plan; }
		var copy = ( typeof JSON !== 'undefined' ) ? JSON.parse( JSON.stringify( plan ) ) : plan;
		var steps = ( copy && copy.steps ) ? copy.steps : [];
		for ( var i = 0; i < steps.length; i++ ) {
			if ( steps[ i ] && 'wi_create_webinar' === steps[ i ].tool ) {
				if ( ! steps[ i ].args ) { steps[ i ].args = {}; }
				steps[ i ].args.build_key = buildKey;
			}
		}
		return copy;
	}

	// Poll loop. Every round the server runs exactly ONE generation phase inline (bounded,
	// well under the PHP time limit), so a build also finishes on hosts without wp-cron or
	// visitor traffic. If the server restarts a stale job it hands back a fresh build_key —
	// the client follows it, so a recovered job is never paid for twice.
	var WI_BUILD_PENDING_MAX_ROUNDS = 300; // ~3 s apart -> ~15 min of text generation headroom
	// Harte Zeit-Obergrenze unabhaengig von der Rundenzahl: eine Runde kann deutlich laenger als
	// 3 s dauern (der Server rechnet darin eine ganze Phase, auf langsamen Hosts bis ~60 s), dann
	// waeren 300 Runden Stunden statt 15 Minuten. Beides zusammen begrenzt den Poll sauber.
	var WI_BUILD_PENDING_MAX_MS = 15 * 60 * 1000;
	function wiPollBuildPending( buildKey ) {
		if ( ! lastPlan || ! buildKey ) { return; }
		wiBuildPollActive = true;
		var startedAt = Date.now();
		var plan = applyDraftCartToPlan( lastPlan ) || lastPlan;
		plan.intent = lastIntent || '';
		plan.agent_thread = threadLog.slice();
		var cur = buildKey;
		plan = wiStampBuildKeyOnPlan( plan, cur );
		var round = 0;
		wiShowThinking( cfg.i18n.statusApplyWriting || cfg.i18n.applying || '' );
		var poll = function () {
			if ( ! wiBuilding ) { wiBuildPollActive = false; return; }
			if ( round >= WI_BUILD_PENDING_MAX_ROUNDS || ( Date.now() - startedAt ) >= WI_BUILD_PENDING_MAX_MS ) {
				wiBuildPollActive = false;
				wiBuildFailure( wiFluidFacts.existing_webinar_id ? 'improve' : 'create', new Error( 'build-pending-timeout' ) );
				return;
			}
			round++;
			wiBuildFetch(
				{ tool: 'wi_apply_plan', args: { plan: plan, confirm: true } },
				function ( res ) {
					var pend = wiFindBuildPending( res );
					if ( pend && pend.build_key ) {
						if ( pend.build_key !== cur ) {
							cur = pend.build_key;
							plan = wiStampBuildKeyOnPlan( plan, cur );
						}
						window.setTimeout( poll, 3000 );
						return;
					}
					wiBuildPollActive = false;
					wiFinishBuildApply( res );
				},
				function ( err ) {
					// Transient network hiccup — a few silent retries before giving up honestly.
					if ( round < 4 && wiBuilding ) {
						window.setTimeout( poll, 3000 );
						return;
					}
					wiBuildPollActive = false;
					wiBuildFailure( wiFluidFacts.existing_webinar_id ? 'improve' : 'create', err );
				}
			);
		};
		poll();
	}

	// Terminal handling of an apply response (approval halt, failure or done). Shared by the
	// direct apply and the build_pending poll so the wire contract stays identical on both.
	function wiFinishBuildApply( res ) {
		// The build stopped on purpose and nothing was written — show the texts and wait for the
		// yes. Checked before anything below clears lastPlan, because the approved run needs it.
		var textsHalt = wiFindTextsApprovalHalt( res );
		if ( textsHalt ) { wiRenderTextsApproval( textsHalt ); return; }
		wiSetBuildBusy( false );
		wiHideThinking();
		// #verifikation/B2 (gleicher Defekt wie doApply): ein fehlgeschlagenes Apply
		// (nothing_changed, create_failed, …) ist kein "done" und darf den noch nicht
		// angewendeten Plan nicht verwerfen. Ehrliche Fehlerzeile + Plan behalten; die
		// Action-Bar zeigt den No-Op weiter über B1.
		if ( ! ( res && res.ok ) ) {
			setStatus( '' );
			appendChatMessage( 'agent', wiServerReasonText( res ) );
			wiRenderHaltAsk( res );
			renderResult( res );
			wiSetPendingBuild( null );
			wiSetBuilding( false );
			syncWorkflowSteps();
			return;
		}
		setStatus( cfg.i18n.statusApplyDone || '' );
		lastPlan = null;
		planEnvelope = null;
		var planWrap = $( 'wi-agent-plan' );
		if ( planWrap ) { planWrap.innerHTML = ''; }
		renderClarifyWizard( [] );
		syncWorkflowSteps();
		renderResult( res );
		appendResultChatMessage( res );
		updateSessionDraftFromApply( res );
		var built = findCreateResult( res ) || findImproveResult( res );
		if ( built && built.id ) {
			wiFluidFacts.existing_webinar_id = String( built.id );
		}
		// Reflect a changed title in the top header + target pill (the improve result may not
		// echo it back, so trust the fact the host just confirmed).
		var newTitle = wiFluidFacts.title || ( built && built.title ? String( built.title ) : '' ) || ( built && built.title_after ? String( built.title_after ) : '' );
		if ( newTitle ) {
			sessionDraft.title = sanitizeSessionDraftTitle( newTitle );
			wiFluidFacts.title = sessionDraft.title;
			syncSessionWebinarHeading();
			syncTargetPillLabel();
		}
		wiSetPendingBuild( null );
		wiSetBuilding( false );
		// #task3: a successful build consumed (or replaced) the parked pack server-side, so the
		// cached offer from load is stale — drop it so a later build in this session never offers
		// a token that no longer reuses. A FAILED build keeps the offer (the pack is still there,
		// so the host should still be able to reuse it instead of paying twice).
		wiPendingTextsOffer = null;
		updateConfirmButtonVisual();
		wiCloseRunningPiece();
		renderFactsPanel( wiFluidFacts, {} );
		scheduleSaveSession();
		// (Tobias 2026-09-15): after a successful build (create AND improve) the to-do list opens
		// and the agent leads through the remaining items step by step. Exactly once per build —
		// wiTasksLeadFiredFor (cleared at the start of the next build) stops reload/rerender from
		// firing a second loop.
		wiOpenTasksAndLead( { startLoop: true } );
	}

	function wiApplyBuiltPlan( approvedTextsToken ) {
		if ( ! lastPlan ) { return; }
		var planToApply = applyDraftCartToPlan( lastPlan ) || lastPlan;
		planToApply.intent = lastIntent || '';
		planToApply.agent_thread = threadLog.slice();
		if ( approvedTextsToken ) { planToApply = wiStampApprovedTextsOnPlan( planToApply, approvedTextsToken ); }
		wiShowThinking( cfg.i18n.statusApplyWriting || cfg.i18n.applying || '' );
		wiBuildFetch(
			{ tool: 'wi_apply_plan', args: { plan: planToApply, confirm: true } },
			function ( res ) {
				var buildPending = wiFindBuildPending( res );
				if ( buildPending && buildPending.build_key ) { wiPollBuildPending( buildPending.build_key ); return; }
				wiFinishBuildApply( res );
			},
			function ( err ) {
				wiSetBuildBusy( false );
				wiBuildFailure( wiFluidFacts.existing_webinar_id ? 'improve' : 'create', err );
			}
		);
	}

	function doPreview() {
		if ( $( 'wi-agent-target' ) && webinarListRequiredForIntent() && ! webinarsReady ) {
			setStatus( cfg.i18n.loadingWebinars || 'Loading webinars…' );
			return;
		}
		var ta = $( 'wi-agent-intent' );
		var draftText = ta ? ( ta.value || '' ).replace( /^\s+|\s+$/g, '' ) : '';
		var intent = composeIntent();
		// Fluid chat owns the surface: the "View draft" button feeds the chat engine.
		// The legacy plan preview is only reached internally via the build hand-off.
		if ( wiFluidChatOn() ) {
			if ( draftText ) { doChatTurn( draftText ); }
			else { setStatus( cfg.i18n.emptyIntent || '' ); }
			return;
		}
		if ( ! intent.trim() && planNeedsRepreviewAfterVersion && lastIntent.trim() ) {
			intent = lastIntent;
			draftText = lastIntent;
		}
		if ( ! intent.trim() ) {
			setStatus( effectiveSessionWebinarId() > 0 ? ( cfg.i18n.pickChange || cfg.i18n.emptyIntent ) : cfg.i18n.emptyIntent );
			return;
		}
		if ( effectiveSessionWebinarId() > 0 && ! draftText ) {
			setStatus( cfg.i18n.pickChange || cfg.i18n.emptyIntent );
			return;
		}
		// Title-only change without target id (dropdown or free-text Nummer N) → ask to pick.
		if ( selectedWebinarId() < 1 && intentNamesWebinarId( intent ) < 1 && /\b(?:titel|title)\b/i.test( intent ) && /\b(?:füg|fueg|einfüg|anfüg|append|am\s+ende)\b/i.test( intent ) ) {
			setStatus( cfg.i18n.pickChange || cfg.i18n.emptyIntent );
			return;
		}
		if ( previewInFlight && previewAbortCtrl ) {
			// #A1288: a new or edited message supersedes the one still planning —
			// abort the in-flight request and run this one instead of blocking it.
			try { previewAbortCtrl.abort(); } catch ( e ) {}
			// FIX #sendhang: release through the one helper so the stamp is cleared too.
			wiReleaseChatTurn( null );
			wiSyncBusyState();
		}
		ensureConsent().then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			var myCtrl = ( typeof AbortController !== 'undefined' ) ? new AbortController() : null;
			previewAbortCtrl = myCtrl;
			previewInFlight = true;
			// FIX #sendhang: stamp this turn as well (see wiAgentBusy).
			wiChatTurnStartedAt = Date.now();
			wiSyncBusyState();
			setStatus( cfg.i18n.statusSending || cfg.i18n.planning );
			var resultEl = $( 'wi-agent-result' );
			if ( resultEl ) {
				resultEl.innerHTML = '';
			}
			lastApplyResult = null;
			upsertUserPreviewMessage( intent, draftText );
			lastIntent = intent;
			if ( ta ) {
				ta.value = '';
				syncWorkflowSteps();
			}
			api( '/invoke', 'POST', { tool: 'wi_preview_plan', args: { intent: intent, session: buildPlanSessionPayload() } }, myCtrl ? myCtrl.signal : undefined ).then( function ( res ) {
				planNeedsRepreviewAfterVersion = false;
				setStatus( cfg.i18n.statusReceived || '' );
				renderPlan( res );
				appendChatMessage( 'agent', planSummaryText( res ) );
				attachPlanSnapshotToLastAgentEntry();
				setStatus( '' );
			} ).catch( function ( err ) {
				if ( ( myCtrl && myCtrl.signal && myCtrl.signal.aborted ) || ( err && err.name === 'AbortError' ) ) {
					return; // superseded by a newer/edited message — stay silent
				}
				setStatus( '' );
				appendChatMessage( 'agent', wiFriendlyErrorText( err ) );
			} ).finally( function () {
				if ( previewAbortCtrl === myCtrl ) {
					previewInFlight = false;
					previewAbortCtrl = null;
				}
				wiSyncBusyState();
				syncWorkflowSteps();
			} );
		} );
	}

	function doApply() {
		if ( wiBuilding ) {
			appendChatMessage( 'agent', cfg.i18n.buildAlreadyRunning || 'I am still building. I will take your answer along.' );
			return;
		}
		// Fluid chat: "Confirm & apply" on a proposed change runs the build hand-off
		// (canonical intent → preview_plan → apply_plan) against the real webinar.
		if ( wiFluidChatOn() && wiPendingBuild && ! lastPlan ) {
			var pending = wiPendingBuild;
			wiSetPendingBuild( null );
			wiRunBuildHandoff( pending );
			return;
		}
		if ( planNeedsRepreviewAfterVersion ) {
			var verMsg = cfg.i18n.pluginUpdatedRepreview || 'Plugin updated to %s. Preview the plan again before applying.';
			setStatus( verMsg.replace( '%s', cfg.pluginVer || '' ) );
			return;
		}
		if ( ! lastPlan || clarifyNeedsInput() || draftCartBlocksApply() ) {
			if ( draftCartBlocksApply() ) {
				setStatus( cfg.i18n.cartCoreExcluded || 'Include the webinar in your draft cart to apply.' );
			}
			return;
		}
		var planToApply = applyDraftCartToPlan( lastPlan );
		if ( ! planToApply ) {
			setStatus( cfg.i18n.cartCoreExcluded || 'Include the webinar in your draft cart to apply.' );
			return;
		}
		if ( clarifyState.complete && clarifyState.answers && Object.keys( clarifyState.answers ).length ) {
			planToApply.clarify_answers = clarifyState.answers;
		}
		planToApply.intent = lastIntent || composeIntent();
		planToApply.agent_thread = threadLog.slice();
		if ( clarifyState.questions && clarifyState.questions.length ) {
			planToApply.clarifying_questions = clarifyState.questions.slice();
		}
		ensureConsent().then( function ( ok ) {
			if ( ! ok ) {
				return;
			}
			wiSetBuildBusy( true );
			wiShowThinking( cfg.i18n.statusApplySending || cfg.i18n.applying || '' );
			var applyTimerCreating = window.setTimeout( function () {
				wiShowThinking( cfg.i18n.statusApplyCreating || cfg.i18n.applying || '' );
				wiStartBuildCountdown( cfg.i18n.statusApplyCreating || cfg.i18n.applying || '' );
			}, 2500 );
			var applyTimerWriting = window.setTimeout( function () {
				wiShowThinking( cfg.i18n.statusApplyWriting || cfg.i18n.applying || '' );
			}, 15000 );
			api( '/invoke', 'POST', { tool: 'wi_apply_plan', args: { plan: planToApply, confirm: true } } ).then( function ( res ) {
				window.clearTimeout( applyTimerCreating );
				window.clearTimeout( applyTimerWriting );
				// Same stop as in wiApplyBuiltPlan(): this panel path is only reachable with a restored
				// plan, but it goes through the same endpoint, so it can meet the same checkpoint. Left
				// unhandled it would show the host a failure for a build that is merely waiting on him.
				var textsHalt = wiFindTextsApprovalHalt( res );
				if ( textsHalt ) { wiRenderTextsApproval( textsHalt ); return; }
				// #A-async: same checkpoint as wiApplyBuiltPlan() — the texts are still being
				// written in the background. Poll the same apply with the build_key until a
				// terminal answer arrives; the terminal handling is the shared wiFinishBuildApply().
				var buildPending = wiFindBuildPending( res );
				if ( buildPending && buildPending.build_key ) { wiPollBuildPending( buildPending.build_key ); return; }
				wiHideThinking();
				// #verifikation/B2: a failed apply (nothing_changed, create_failed, nothing_applied)
				// must NOT be reported as "done" and must NOT drop the still-unapplied plan. Show the
				// honest error and keep lastPlan so the host can re-confirm after a clearer wording.
				// renderResult still runs so a nothing_changed no-op keeps the honest Action-Bar
				// visible (findCreateResult/findImproveResult now read the step data even on ok:false,
				// B1); for a real failure the step finders return null and the bar stays hidden.
				if ( ! ( res && res.ok ) ) {
					wiSetBuildBusy( false );
					setStatus( '' );
					appendChatMessage( 'agent', wiServerReasonText( res ) );
					wiRenderHaltAsk( res );
					renderResult( res );
					syncWorkflowSteps();
					return;
				}
				setStatus( cfg.i18n.statusApplyDone || '' );
				lastPlan = null;
				planEnvelope = null;
				var planWrap = $( 'wi-agent-plan' );
				if ( planWrap ) {
					planWrap.innerHTML = '';
				}
				renderClarifyWizard( [] );
				var confirmBtn = $( 'wi-agent-confirm' );
				if ( confirmBtn ) {
					confirmBtn.disabled = true;
				}
				syncWorkflowSteps();
				renderResult( res );
				appendResultChatMessage( res );
				wiCloseRunningPiece();
				runAutoDauerpuls( res, 0 );
			} ).catch( function ( err ) {
				window.clearTimeout( applyTimerCreating );
				window.clearTimeout( applyTimerWriting );
				wiSetBuildBusy( false );
				wiHideThinking();
				setStatus( '' );
				appendChatMessage( 'agent', wiFriendlyErrorText( err ) );
			} );
		} );
	}

	function micErrorMessage( code ) {
		if ( code === 'not-allowed' || code === 'PermissionDeniedError' || code === 'NotAllowedError' ) {
			return cfg.i18n.micDenied;
		}
		if ( code === 'no-speech' ) {
			return cfg.i18n.micNoSpeech;
		}
		if ( code === 'audio-capture' || code === 'NotFoundError' ) {
			return cfg.i18n.micNoMic;
		}
		if ( code === 'NotSupportedError' ) {
			return cfg.i18n.micNoSupport;
		}
		if ( code === 'network' || code === 'service-not-allowed' ) {
			return cfg.i18n.micNetwork || cfg.i18n.micFailed;
		}
		return cfg.i18n.micFailed;
	}

	var MIC_SPEECH_TRIM_THRESHOLD = 0.016;

	function micAudioConstraints() {
		return {
			audio: {
				echoCancellation: true,
				noiseSuppression: true,
				autoGainControl: true,
				channelCount: { ideal: 1 }
			}
		};
	}

	function requestMicStream() {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			return Promise.reject( new Error( 'no_getusermedia' ) );
		}
		return navigator.mediaDevices.getUserMedia( micAudioConstraints() ).catch( function () {
			return navigator.mediaDevices.getUserMedia( { audio: true } );
		} );
	}

	function teardownMicAudioFilter() {
		var nodes = [ 'filterSource', 'filterHighpass', 'filterLowpass', 'filterCompressor', 'filterDest' ];
		var ni;
		for ( ni = 0; ni < nodes.length; ni++ ) {
			var node = micRecState[ nodes[ ni ] ];
			if ( node ) {
				try {
					node.disconnect();
				} catch ( e ) { /* ignore */ }
				micRecState[ nodes[ ni ] ] = null;
			}
		}
		if ( micRecState.filterCtx ) {
			try {
				micRecState.filterCtx.close();
			} catch ( e2 ) { /* ignore */ }
			micRecState.filterCtx = null;
		}
	}

	function attachMicAudioFilter( rawStream ) {
		teardownMicAudioFilter();
		var Ctx = window.AudioContext || window.webkitAudioContext;
		if ( ! Ctx || ! rawStream ) {
			return rawStream;
		}
		try {
			var ctx = new Ctx();
			var source = ctx.createMediaStreamSource( rawStream );
			var highpass = ctx.createBiquadFilter();
			highpass.type = 'highpass';
			highpass.frequency.value = 110;
			highpass.Q.value = 0.71;
			var lowpass = ctx.createBiquadFilter();
			lowpass.type = 'lowpass';
			lowpass.frequency.value = 6800;
			lowpass.Q.value = 0.71;
			var compressor = ctx.createDynamicsCompressor();
			compressor.threshold.value = -28;
			compressor.knee.value = 18;
			compressor.ratio.value = 3;
			compressor.attack.value = 0.004;
			compressor.release.value = 0.2;
			var dest = ctx.createMediaStreamDestination();
			source.connect( highpass );
			highpass.connect( lowpass );
			lowpass.connect( compressor );
			compressor.connect( dest );
			if ( ctx.state === 'suspended' ) {
				ctx.resume().catch( function () { /* ignore */ } );
			}
			micRecState.filterCtx = ctx;
			micRecState.filterSource = source;
			micRecState.filterHighpass = highpass;
			micRecState.filterLowpass = lowpass;
			micRecState.filterCompressor = compressor;
			micRecState.filterDest = dest;
			return dest.stream;
		} catch ( e3 ) {
			teardownMicAudioFilter();
			return rawStream;
		}
	}

	function isLikelySilenceHallucination( text ) {
		var cleaned = sanitizeWhisperTranscript( text );
		cleaned = cleaned.replace( /\*/g, '' ).replace( /[\[\]()]/g, '' ).trim().toLowerCase();
		if ( ! cleaned || cleaned === '.' || cleaned === '...' ) {
			return true;
		}
		var exactNoise = [
			'musik', 'music', 'applause', 'applaus', 'subtitle', 'untertitel', 'silence',
			'you', 'bye', 'thank you', 'thanks', 'get', 'wet', 'splats', 'split'
		];
		var ni;
		for ( ni = 0; ni < exactNoise.length; ni++ ) {
			if ( cleaned === exactNoise[ ni ] ) {
				return true;
			}
		}
		var substringNoise = [
			'thanks for watching', 'thank you for watching', 'please subscribe',
			'listen to me', 'copyright', 'all rights reserved'
		];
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
		// #A1263: noisy input can make the recognizer emit a short chunk (2-3 chars) repeated
		// many times in a row with no spaces, e.g. "SPLPLPLPLPL..." — the single-char run above
		// does not catch that shape, so strip it separately before collapsing whitespace.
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
		// #A1345: if a long utterance was almost entirely noise, what is left is a stump, not
		// speech. Measured on the real recorded turn (29.07., 20:35:51 UTC, 4.16.786): dictation
		// returned 886 characters of "[SPLPLPLPL…"; the run-stripper above (#A1263, shipped in
		// 4.16.790) correctly removes the repeat but leaves "[S" — two characters that would then
		// be pasted into the composer and could be sent as the host's own message. Every caller
		// already treats empty text as "no speech detected", so hand them nothing instead of a
		// stump. Length-gated so a genuine short answer ("ja", "ok") is never swallowed: it only
		// applies when the input was long AND nearly all of it was noise.
		var original = ( text || '' ).toString().trim();
		if ( original.length >= 40 && cleaned.length <= Math.max( 2, Math.floor( original.length / 10 ) ) ) {
			return '';
		}
		return cleaned;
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


	// E-030 (Tobias 2026-07-31): the browser's speech recognizer only ever listens in ONE
	// language at a time — whatever tag it is given here. Before this map, only "de" and "en"
	// got a full region tag (de-DE, en-US); every other bare code (es, fr, it, pt, nl, …)
	// went through unchanged. A bare "es" is not a language the recognizer reliably matches,
	// so it silently fell back to the browser/OS default — which is why speaking Spanish with
	// facts.language="es" came back as German word-salad on a German-locale machine: the
	// recognizer was never actually listening for Spanish. Region tags fix that.
	var WI_SPEECH_LANG_REGIONS = {
		en: 'en-US', de: 'de-DE', es: 'es-ES', fr: 'fr-FR', it: 'it-IT', pt: 'pt-PT',
		nl: 'nl-NL', pl: 'pl-PL', ru: 'ru-RU', uk: 'uk-UA', tr: 'tr-TR', ja: 'ja-JP',
		zh: 'zh-CN', ko: 'ko-KR', ar: 'ar-SA', hi: 'hi-IN', sv: 'sv-SE', da: 'da-DK',
		no: 'no-NO', nb: 'nb-NO', fi: 'fi-FI', cs: 'cs-CZ', hu: 'hu-HU', ro: 'ro-RO',
		el: 'el-GR', he: 'he-IL', id: 'id-ID', vi: 'vi-VN', th: 'th-TH', bg: 'bg-BG',
		hr: 'hr-HR', sk: 'sk-SK', ca: 'ca-ES', af: 'af-ZA', ur: 'ur-PK'
	};
	function normalizeSpeechLang( raw ) {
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
		if ( WI_SPEECH_LANG_REGIONS[ lower ] ) {
			return WI_SPEECH_LANG_REGIONS[ lower ];
		}
		return lang;
	}

	// E-032 (Tobias 2026-07-31): "die Sprachen, die Web Speech kann" — WI_SPEECH_LANG_REGIONS
	// above is that list; it was cross-checked against Google's own Cloud Speech-to-Text
	// language documentation (cloud.google.com/speech-to-text/docs/languages, fetched
	// 2026-07-31), the closest published, citable source for what Chrome's built-in
	// webkitSpeechRecognition can actually recognize — Chromium's speech recognizer is
	// Google-backed and MDN does not publish its own separate language list. Safari's own
	// coverage is NOT separately confirmed by this source; treat it as the same best-known
	// list, not a guarantee. Every code below is one of the 33 keys in that map.
	//
	// A code the browser hands us that is NOT in that list (a regional/related language the
	// map has no exact entry for) used to go through unchanged in normalizeSpeechLang() above
	// and silently mismatch — same failure shape as the missing-region bug this file already
	// fixed once. nearestSpeechLang() closes that gap with the same three-rule shape already
	// proven on the public page (wi_prompter_nearest_ui_lang() in wi-prompter.php): (1) exact
	// base match wins, (2) a close, mutually-intelligible relative folds onto the nearest
	// language we do have, (3) nothing close -> English, never a guess.
	var WI_SPEECH_LANG_RELATIVES = {
		gsw: 'de', lb: 'de', bar: 'de', // Swiss German, Luxembourgish, Bavarian
		gl: 'pt', // Galician
		oc: 'fr', // Occitan
		co: 'it', sc: 'it', // Corsican, Sardinian
		sco: 'en', // Scots
		ms: 'id', // Malay -> Indonesian (mutually intelligible)
		sr: 'hr', sl: 'hr' // Serbian, Slovenian -> Croatian (closest South Slavic we have)
	};
	function nearestSpeechLang( raw ) {
		var base = ( raw || '' ).toString().trim().toLowerCase().split( /[-_]/ )[ 0 ];
		if ( ! base ) {
			return 'en';
		}
		if ( WI_SPEECH_LANG_REGIONS[ base ] ) {
			return base;
		}
		if ( WI_SPEECH_LANG_RELATIVES[ base ] ) {
			return WI_SPEECH_LANG_RELATIVES[ base ];
		}
		return 'en';
	}

	// E-032: "Auto" means the BROWSER's own language (Tobias, correcting an earlier, more
	// complicated reading of "Auto" as content-based guessing) — navigator.language is what
	// the browser itself reports, the most honest signal without asking anyone anything.
	// cfg.speechLang (wp-admin interface locale) and the page's own lang attribute are only a
	// fallback for the rare browser that does not expose navigator.language at all.
	function browserSpeechLangGuess() {
		try {
			if ( navigator.language ) {
				return navigator.language;
			}
			if ( navigator.languages && navigator.languages.length ) {
				return navigator.languages[ 0 ];
			}
		} catch ( e ) { /* ignore */ }
		if ( cfg.speechLang ) {
			return cfg.speechLang;
		}
		return document.documentElement.getAttribute( 'lang' ) || 'en';
	}

	/** ISO-639-1 → Whisper language name (transformers.js / Xenova). Empty = auto-detect. */
	function whisperLanguageFromLocale( raw ) {
		var tag = normalizeSpeechLang( raw || '' ).toLowerCase();
		var base = tag.split( '-' )[ 0 ];
		var map = {
			en: 'english', de: 'german', fr: 'french', es: 'spanish', it: 'italian',
			nl: 'dutch', pt: 'portuguese', pl: 'polish', ru: 'russian', uk: 'ukrainian',
			tr: 'turkish', ja: 'japanese', zh: 'chinese', ko: 'korean', ar: 'arabic',
			hi: 'hindi', sv: 'swedish', da: 'danish', no: 'norwegian', nb: 'norwegian',
			fi: 'finnish', cs: 'czech', hu: 'hungarian', ro: 'romanian', el: 'greek',
			he: 'hebrew', id: 'indonesian', vi: 'vietnamese', th: 'thai', bg: 'bulgarian',
			hr: 'croatian', sk: 'slovak', ca: 'catalan', af: 'afrikaans', ur: 'urdu'
		};
		return map[ base ] || '';
	}

	// E-030/E-032/E-039 rebuild (2026-08-27, Tobias: "Spracherkennung auf ein Icon reduzieren" /
	// "alles in einem Icon" / "in einer Linie"): the whole dictation surface is now ONE compact
	// control — a round mic icon (#wi-agent-mic-go) that starts recording immediately with the
	// saved method + language, plus a tiny caret (#wi-agent-mic-caret) that opens a small
	// dropdown (#wi-agent-mic-menu) with exactly the two available methods, each with its own
	// language submenu (Automatic first). The choices are rendered in PHP (wi-agent-rest.php) so
	// there is a single source of truth; this code only wires clicks and persists the selection.
	// Language default stays Auto (empty) — the existing smart guess, with a silent Whisper
	// re-check when it sounds wrong (see finishWebSpeech()); a pinned language turns that silent
	// re-check off (Tobias: "das ist seine Sprache, nicht unsere Vermutung").
	var WI_MIC_LANG_STORAGE_KEY = 'wi_agent_mic_lang_manual';
	var WI_MIC_METHOD_STORAGE_KEY = 'wi_agent_mic_method';
	var wiMicMenuEl = null;
	var wiMicMenuOpen = false;
	function micLangManualCode() {
		try {
			return ( localStorage.getItem( WI_MIC_LANG_STORAGE_KEY ) || '' ).trim();
		} catch ( e ) {
			return '';
		}
	}
	function setMicLangManualCode( code ) {
		try {
			if ( code ) { localStorage.setItem( WI_MIC_LANG_STORAGE_KEY, code ); }
			else { localStorage.removeItem( WI_MIC_LANG_STORAGE_KEY ); }
		} catch ( e ) { /* ignore — private browsing etc. */ }
		// E-033 (Tobias 2026-07-31): "wählt jemand eine Sprache, gehört dieses Signal in den
		// Lernspeicher" — reuses the existing, already-consent-gated STT telemetry pipe
		// (emitSttTelemetry() → REST /stt-telemetry → wi_agent_learn_emit(), all fields
		// already allow-listed there) instead of a new endpoint. Only the language CODE and
		// the server's own timestamp travel — no prompt, no name, no page content. A choice
		// of Turkish that WI has not translated yet is itself the useful signal: it says a
		// host wanted Turkish and could pick it, which only exists because this list now
		// covers every recognizer language, not only the 23 WI already translates.
		if ( code && 'function' === typeof emitSttTelemetry ) {
			emitSttTelemetry( { provider: 'lang_picker', outcome: 'selected', locale: normalizeSpeechLang( code ) } );
		}
	}
	// 'webspeech' (default) or 'record' — never 'realtime' here (disabled option, cannot be
	// picked; kept out of storage so a stale value never silently selects something unavailable).
	function micMethodPreference() {
		try {
			var v = ( localStorage.getItem( WI_MIC_METHOD_STORAGE_KEY ) || '' ).trim();
			return ( 'record' === v ) ? 'record' : 'webspeech';
		} catch ( e ) {
			return 'webspeech';
		}
	}
	function setMicMethodPreference( method ) {
		try {
			if ( 'record' === method ) { localStorage.setItem( WI_MIC_METHOD_STORAGE_KEY, 'record' ); }
			else { localStorage.removeItem( WI_MIC_METHOD_STORAGE_KEY ); }
		} catch ( e ) { /* ignore */ }
	}
	// The method+language submenus are rendered by PHP; only the CURRENT method/language is
	// tracked in JS. A stored language that is not among the rendered options (old data) is
	// silently dropped back to Auto rather than left pointing at nothing.
	function micLangManualCodeValidated() {
		var code = micLangManualCode();
		if ( ! code ) {
			return '';
		}
		var any = wiMicMenuEl ? wiMicMenuEl.querySelector( '.wi-agent-mic-menu__lang[data-lang="' + code + '"]' ) : null;
		if ( ! any ) {
			setMicLangManualCode( '' );
			return '';
		}
		return code;
	}
	function wiMicMenuOpenPanel( open ) {
		wiMicMenuOpen = !! open;
		if ( wiMicMenuEl ) {
			if ( open ) {
				wiMicMenuEl.removeAttribute( 'hidden' );
			} else {
				wiMicMenuEl.setAttribute( 'hidden', 'hidden' );
			}
		}
		var caret = $( 'wi-agent-mic-caret' );
		if ( caret ) {
			caret.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
	}
	function wiMicMenuOpenMethod( method ) {
		if ( ! wiMicMenuEl ) {
			return;
		}
		var i;
		var methodEls = wiMicMenuEl.querySelectorAll( '.wi-agent-mic-menu__method' );
		for ( i = 0; i < methodEls.length; i++ ) {
			var langs = methodEls[ i ].querySelector( '.wi-agent-mic-menu__langs' );
			var btn = methodEls[ i ].querySelector( '.wi-agent-mic-menu__method-btn' );
			var active = ( method && methodEls[ i ].getAttribute( 'data-method' ) === method );
			if ( langs ) {
				if ( active ) {
					langs.removeAttribute( 'hidden' );
				} else {
					langs.setAttribute( 'hidden', 'hidden' );
				}
			}
			if ( btn ) {
				btn.setAttribute( 'aria-expanded', active ? 'true' : 'false' );
			}
		}
	}
	function wiMicMenuCheckmarks() {
		if ( ! wiMicMenuEl ) {
			return;
		}
		var method = micMethodPreference();
		var lang = micLangManualCodeValidated();
		var checkIcon = ( cfg.icons && cfg.icons.check ) ? cfg.icons.check : '✓';
		var i;
		var methodEls = wiMicMenuEl.querySelectorAll( '.wi-agent-mic-menu__method' );
		for ( i = 0; i < methodEls.length; i++ ) {
			// Each method renders exactly one check (inside its button when usable, as a
			// direct child when disabled) — one query finds both.
			var check = methodEls[ i ].querySelector( '.wi-agent-mic-menu__check' );
			if ( check ) {
				check.innerHTML = ( methodEls[ i ].getAttribute( 'data-method' ) === method ) ? checkIcon : '';
			}
		}
		var langEls = wiMicMenuEl.querySelectorAll( '.wi-agent-mic-menu__lang' );
		for ( i = 0; i < langEls.length; i++ ) {
			var lcheck = langEls[ i ].querySelector( '.wi-agent-mic-menu__check' );
			if ( lcheck ) {
				lcheck.innerHTML = ( ( langEls[ i ].getAttribute( 'data-lang' ) || '' ) === lang ) ? checkIcon : '';
			}
		}
	}
	function wiMicMenuOpenForMethod( method, openLang ) {
		wiMicMenuCheckmarks();
		wiMicMenuOpenMethod( method || micMethodPreference() );
		wiMicMenuOpenPanel( true );
		if ( openLang ) {
			wiMicMenuOpenMethod( method || micMethodPreference() );
		}
	}
	// E-032: non-blocking OFFER only — never an automatic switch ("Anbieten, nicht
	// entscheiden"). Fires from the same local, cost-free word-salad heuristic that already
	// exists (wiSpeechLooksUnclear()); with the dropdown collapsed to an icon it now opens the
	// mic menu with the current method's language submenu already expanded, so the host can pick
	// the right language in one click. It auto-closes again and never stops the host from
	// sending whatever is already in the box.
	var wiMicLangOfferTimer = null;
	function showMicLangSwitchOffer() {
		wiMicMenuOpenForMethod( micMethodPreference(), true );
		if ( wiMicLangOfferTimer ) { clearTimeout( wiMicLangOfferTimer ); }
		wiMicLangOfferTimer = setTimeout( wiMicCloseMenu, 8000 );
	}
	function hideMicLangSwitchOffer() {
		if ( wiMicLangOfferTimer ) {
			clearTimeout( wiMicLangOfferTimer );
			wiMicLangOfferTimer = null;
		}
	}
	function wiMicCloseMenu() {
		hideMicLangSwitchOffer();
		wiMicMenuOpenPanel( false );
	}
	function wiMicToggleMenu() {
		if ( wiMicMenuOpen ) {
			wiMicCloseMenu();
		} else {
			wiMicMenuCheckmarks();
			wiMicMenuOpenMethod( micMethodPreference() );
			wiMicMenuOpenPanel( true );
			wiMicApplyVoiceGuide();
		}
	}
	function initMicLangMenu() {
		wiMicMenuEl = $( 'wi-agent-mic-menu' );
		if ( ! wiMicMenuEl ) {
			return;
		}
		var caret = $( 'wi-agent-mic-caret' );
		if ( caret ) {
			caret.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				wiMicToggleMenu();
			} );
		}
		// Method row toggles its own language submenu and becomes the active method.
		wiMicMenuEl.addEventListener( 'click', function ( ev ) {
			var methodBtn = ev.target && ev.target.closest ? ev.target.closest( '.wi-agent-mic-menu__method-btn' ) : null;
			if ( methodBtn ) {
				ev.preventDefault();
				var method = methodBtn.getAttribute( 'data-method' ) || '';
				setMicMethodPreference( 'record' === method ? 'record' : 'webspeech' );
				wiMicMenuOpenMethod( method );
				wiMicMenuCheckmarks();
				if ( 'function' === typeof syncMicLiveButtonVisibility ) { syncMicLiveButtonVisibility(); }
				return;
			}
			var langBtn = ev.target && ev.target.closest ? ev.target.closest( '.wi-agent-mic-menu__lang' ) : null;
			if ( langBtn ) {
				ev.preventDefault();
				setMicLangManualCode( langBtn.getAttribute( 'data-lang' ) || '' );
				wiMicCloseMenu();
				return;
			}
		} );
		// Close on outside click or Escape — a light dropdown, never modal.
		document.addEventListener( 'click', function ( ev ) {
			if ( ! wiMicMenuOpen ) {
				return;
			}
			var wrap = $( 'wi-agent-mic-wrap' );
			if ( wrap && wrap.contains( ev.target ) ) {
				return;
			}
			wiMicCloseMenu();
		} );
		document.addEventListener( 'keydown', function ( ev ) {
			if ( 'Escape' === ev.key ) {
				wiMicCloseMenu();
			}
		} );
		wiMicMenuCheckmarks();
		wiMicApplyVoiceGuide();
	}

	// Option A (Tobias 2026-09-10): "Auto" must use the HOST's own language for the live
	// recognizer. When the host deliberately chose a WP user language (it differs from the site
	// language), that choice wins; otherwise the browser/OS language, exactly as before.
	function wiHostSpeechLangGuess() {
		if ( cfg.speechLang && cfg.siteLang && cfg.speechLang !== cfg.siteLang ) {
			return cfg.speechLang;
		}
		return browserSpeechLangGuess();
	}

	// FIX 3b: the webinar language may arrive as a NAME ("Deutsch", "German") rather than a
	// BCP-47 code; nearestSpeechLang() would fold that to "en" and yield a false mismatch.
	// Fold names to codes first, leave anything already code-shaped unchanged.
	function wiSpeechLangCode( raw ) {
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
	function wiWebinarSpeechLang() {
		var l = ( wiFluidFacts && wiFluidFacts.language ) ? String( wiFluidFacts.language ) : '';
		var code = l ? wiSpeechLangCode( l ) : '';
		return code ? normalizeSpeechLang( nearestSpeechLang( code ) ) : '';
	}

	// True when the host's own language and the webinar language are different languages
	// (compared by base, so de-DE vs de is NOT a mismatch). Only then does Auto need the
	// language-agnostic Whisper auto-detect as the final result.
	function wiSpeechLangMismatch() {
		var host = normalizeSpeechLang( nearestSpeechLang( wiHostSpeechLangGuess() ) );
		var webinar = wiWebinarSpeechLang();
		return !! ( host && webinar && host.split( '-' )[ 0 ] !== webinar.split( '-' )[ 0 ] );
	}

	function speechLocaleHint() {
		// Explicit pick always wins — the whole point of the control.
		var manual = micLangManualCode();
		if ( manual ) {
			return normalizeSpeechLang( manual );
		}
		// E-032 (Tobias 2026-07-31, replaces the #E-012 facts.language priority below): "Auto"
		// is the browser's own language, folded onto the nearest one the recognizer can
		// actually do (nearestSpeechLang()) — not a guess at what the webinar content will be
		// about. Simpler and more honest than picking between several signals.
		return normalizeSpeechLang( nearestSpeechLang( wiHostSpeechLangGuess() ) );
	}

	// #A1214 Speak: Web Speech API first (best quality in Chrome/Edge), MediaRecorder+Whisper fallback.
	var micRecState = {
		recording: false,
		starting: false,
		mode: '',
		sttProvider: '',
		stream: null,
		recorder: null,
		chunks: [],
		recognition: null,
		finals: [],
		interim: '',
		wsBase: '',
		whisper: null,
		whisperLoading: null,
		recordStartedAt: 0,
		loadMs: 0,
		compareActive: false,
		compareWsRetries: 0,
		comparePcm: null,
		audioCtx: null,
		compareProcessor: null,
		compareSource: null,
		compareSilentGain: null,
		comparePendingFinish: false,
		compareWsFinalized: false,
		compareWsFinalText: '',
		wsStandaloneRetries: 0,
		wsPendingFinish: false,
		wsLastError: '',
		wsWhisperFullComposed: false,
		lastSpeechText: '',
		wsRestartScheduled: false,
		cancelMicStart: false,
		transcribing: false,
		wsAutoAudio: null,
		lastResultConfidence: 0
	};
	var MIC_MIN_RECORD_MS = 1200;
	var WS_BLOCKED_SESSION_KEY = 'wi_agent_ws_blocked';
	var dauerpulsCount = 0;
	var DAUERPULS_MAX = 5;

	function emitSttTelemetry( payload ) {
		// 4.27.4 Nachbesserung (Tobias 2026-11-09): die Telemetrie haengt am Lern-Schalter,
		// nicht an der Einwilligungs-Oberflaeche. Fehlt der Schluessel, gilt der alte Zustand.
		var learnEnabled = ( 'undefined' === typeof cfg.learnEnabled ) ? true : !! cfg.learnEnabled;
		if ( ! learnEnabled || ! hasConsentUi() ) {
			return;
		}
		payload = payload || {};
		fetch( cfg.root + '/stt-telemetry', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce
			},
			credentials: 'same-origin',
			body: JSON.stringify( payload )
		} ).catch( function () { /* ignore */ } );
	}

	function runAutoDauerpuls( res, depth ) {
		depth = depth || 0;
		if ( depth >= DAUERPULS_MAX ) {
			return;
		}
		var created = findCreateResult( res );
		var improved = findImproveResult( res );
		var pulse = ( created && created.next_pulse ) ? created.next_pulse : ( improved && improved.next_pulse ? improved.next_pulse : '' );
		if ( ! pulse ) {
			dauerpulsCount = 0;
			return;
		}
		dauerpulsCount = depth + 1;
		var ta = $( 'wi-agent-intent' );
		if ( ta ) {
			var userDraft = ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
			if ( ! userDraft ) {
				ta.value = pulse;
			} else {
				dauerpulsCount = 0;
				return;
			}
		}
		var cid = ( created && created.id ) ? created.id : ( improved && improved.id ? improved.id : 0 );
		if ( cid > 0 ) {
			setAgentTargetValue( cid );
		}
		syncIntentPlaceholder();
		setStatus( cfg.i18n.statusSending || cfg.i18n.planning );
		api( '/plan', 'POST', { intent: composeIntent(), session: buildPlanSessionPayload() } ).then( function ( planRes ) {
			if ( ! planRes || ! planRes.ok || ! planRes.data || ! planRes.data.steps || ! planRes.data.steps.length ) {
				setStatus( '' );
				dauerpulsCount = 0;
				return;
			}
			setStatus( cfg.i18n.statusReceived || '' );
			lastPlan = planRes.data;
			planEnvelope = planRes;
			renderPlan( planRes );
			return api( '/apply', 'POST', { plan: lastPlan, confirm: true } ).then( function ( applyRes ) {
				setStatus( '' );
				lastPlan = null;
				planEnvelope = null;
				renderResult( applyRes );
				appendResultChatMessage( applyRes );
				runAutoDauerpuls( applyRes, depth + 1 );
			} );
		} ).catch( function () {
			setStatus( '' );
			dauerpulsCount = 0;
		} );
	}

	function sttMicButtonIds() {
		// E-030 rebuild: the whole surface is one icon button now — the round mic glyph
		// (#wi-agent-mic-go) carries the recording/transcribing state, its caret is the only
		// other part of the control and never changes state.
		return [ 'wi-agent-mic-go' ];
	}

	// P1.4: while recording, the mic icon shows a live, pulsing red state so the host can SEE
	// something is happening (not just the small status line). The icon keeps its shape — only
	// the class/colour change, never the glyph or any text.
	function setMicButtonRecording( on, provider ) {
		var m = $( 'wi-agent-mic-go' );
		if ( ! m ) { return; }
		var active = !! ( on && provider );
		m.setAttribute( 'aria-pressed', active ? 'true' : 'false' );
		m.classList.remove( 'wi-agent-mic--transcribing' );
		if ( active ) { m.classList.add( 'wi-agent-mic--recording' ); }
		else { m.classList.remove( 'wi-agent-mic--recording' ); }
		m.style.borderColor = active ? '#d63638' : '';
		m.style.color = active ? '#d63638' : '';
	}

	// P1.4: after "stop", transcription can take a few seconds — keep the visible pulsing
	// "Transcribing…" state ON the mic icon so the host knows work is still happening.
	function setMicButtonTranscribing( on ) {
		var m = $( 'wi-agent-mic-go' );
		if ( ! m ) { return; }
		m.classList.remove( 'wi-agent-mic--recording' );
		if ( on ) {
			m.classList.add( 'wi-agent-mic--transcribing' );
			m.style.borderColor = '#d63638';
			m.style.color = '#d63638';
		} else {
			m.classList.remove( 'wi-agent-mic--transcribing' );
			m.style.borderColor = '';
			m.style.color = '';
		}
	}

	function showComparePanel( on ) {
		var panel = $( 'wi-agent-stt-compare' );
		if ( ! panel ) {
			return;
		}
		if ( on ) {
			panel.removeAttribute( 'hidden' );
		} else {
			panel.setAttribute( 'hidden', 'hidden' );
		}
	}

	function compareOutEl( which ) {
		return $( which === 'whisper' ? 'wi-agent-stt-compare-whisper' : 'wi-agent-stt-compare-webspeech' );
	}

	function resetComparePanel() {
		var ws = compareOutEl( 'webspeech' );
		var wh = compareOutEl( 'whisper' );
		if ( ws ) {
			ws.textContent = cfg.i18n.micCompareWebSpeechWaiting || 'Listening…';
			ws.className = 'wi-agent-stt-compare-out is-live is-pending';
		}
		if ( wh ) {
			wh.textContent = cfg.i18n.micCompareWhisperRecording || 'Recording…';
			wh.className = 'wi-agent-stt-compare-out is-pending';
		}
	}

	function updateCompareWebSpeechLive() {
		var el = compareOutEl( 'webspeech' );
		if ( ! el || ! micRecState.compareActive ) {
			return;
		}
		var text = ( micRecState.finals || [] ).join( ' ' );
		if ( micRecState.interim ) {
			text = text ? ( text + ' ' + micRecState.interim ) : micRecState.interim;
		}
		text = text.replace( /\s+/g, ' ' ).trim();
		el.textContent = text || ( cfg.i18n.micCompareWebSpeechWaiting || 'Listening…' );
		el.className = 'wi-agent-stt-compare-out is-live' + ( text ? '' : ' is-pending' );
	}

	function setCompareWhisperStatus( text, pending ) {
		var el = compareOutEl( 'whisper' );
		if ( ! el ) {
			return;
		}
		el.textContent = text || '';
		el.className = 'wi-agent-stt-compare-out' + ( pending ? ' is-pending' : '' );
	}

	function getWebSpeechFinalText() {
		var text = ( micRecState.finals || [] ).join( ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( ! text && micRecState.interim ) {
			text = ( micRecState.interim || '' ).replace( /\s+/g, ' ' ).trim();
		}
		return text;
	}

	function finishCompareWebSpeechColumn() {
		var el = compareOutEl( 'webspeech' );
		var text = getWebSpeechFinalText();
		if ( el ) {
			el.textContent = text || ( cfg.i18n.micNoSpeech || 'No speech detected.' );
			el.className = 'wi-agent-stt-compare-out is-live' + ( text ? '' : ' is-pending' );
		}
		return text;
	}

	function finalizeCompareWebSpeechColumn() {
		if ( micRecState.compareWsFinalized ) {
			return micRecState.compareWsFinalText || '';
		}
		micRecState.compareWsFinalized = true;
		var text = finishCompareWebSpeechColumn();
		micRecState.compareWsFinalText = text;
		micRecState.finals = [];
		micRecState.interim = '';
		return text;
	}

	function maybeAutoApplyCompareResult( whisperText ) {
		var ws = micRecState.compareWsFinalText || getWebSpeechFinalText();
		whisperText = ( whisperText || '' ).toString().trim();
		if ( ws || ! whisperText || isLikelySilenceHallucination( whisperText ) ) {
			return;
		}
		fillIntentAndPreview( whisperText );
	}

	function stopMicStreamOnly() {
		teardownMicAudioFilter();
		if ( micRecState.stream ) {
			micRecState.stream.getTracks().forEach( function ( t ) {
				try { t.stop(); } catch ( e ) { /* ignore */ }
			} );
		}
		micRecState.stream = null;
		micRecState.recorder = null;
		micRecState.chunks = [];
	}

	// #A1263: `text` normally is a fresh fragment to append to whatever the composer already
	// holds. Some callers (live dictation, multi-segment write-it-down reveal) instead pass a
	// fully composed string that already includes the pre-dictation base — opts.isFullComposed
	// tells this function which contract it is getting so it never re-appends a stale copy of
	// that base on top of text the host already edited by hand.
	function fillIntentAndPreview( text, opts ) {
		opts = opts || {};
		text = sanitizeWhisperTranscript( ( text || '' ).toString().trim() );
		if ( ! text ) {
			setStatus( cfg.i18n.micNoSpeech );
			return;
		}
		if ( isLikelySilenceHallucination( text ) ) {
			setStatus( cfg.i18n.micNoSpeech );
			return;
		}
		var ta = $( 'wi-agent-intent' );
		if ( ta ) {
			var prevValue = ta.value;
			var fieldMatchesOurs = !! micRecState.lastSpeechText && ta.value === micRecState.lastSpeechText;
			if ( opts.isFullComposed ) {
				if ( fieldMatchesOurs || ! prevValue ) {
					ta.value = text;
				}
				// else: the host already edited the field by hand — leave their text alone.
			} else if ( fieldMatchesOurs ) {
				ta.value = text;
			} else if ( ta.value ) {
				ta.value = ta.value + ' ' + text;
			} else {
				ta.value = text;
			}
			if ( ta.value !== prevValue ) {
				invalidatePlanAfterEdit();
			}
			ta.value = sanitizeWhisperTranscript( ta.value );
			micRecState.lastSpeechText = ta.value;
			autoGrowIntent( ta );
			wiSyncSendBtn();
			try { ta.focus(); } catch ( e ) { /* ignore */ }
		}
		setStatus( cfg.i18n.workflowHintPreview || '' );
		syncWorkflowSteps();
		scheduleSaveSession();
	}

	function stopMicTracks() {
		teardownMicAudioFilter();
		if ( micRecState.stream ) {
			micRecState.stream.getTracks().forEach( function ( t ) {
				try { t.stop(); } catch ( e ) { /* ignore */ }
			} );
		}
		micRecState.stream = null;
		micRecState.recorder = null;
		micRecState.chunks = [];
		micRecState.recording = false;
		micRecState.starting = false;
		micRecState.mode = '';
		micRecState.sttProvider = '';
		setMicButtonRecording( false, '' );
	}

	function getSpeechRecognitionCtor() {
		return window.SpeechRecognition || window.webkitSpeechRecognition || null;
	}

	// A single network hiccup used to disable Web Speech for the whole tab session
	// (sessionStorage survives Shift-Reload), which silently downgraded the host to
	// Whisper forever - and Whisper cannot show live text. Self-heal instead: the
	// block expires, and a fresh page load always gets one more try.
	var WS_BLOCK_TTL_MS = 10 * 60 * 1000;
	function isWebSpeechBlocked() {
		try {
			var raw = sessionStorage.getItem( WS_BLOCKED_SESSION_KEY );
			if ( ! raw ) { return false; }
			if ( '1' === raw ) { sessionStorage.removeItem( WS_BLOCKED_SESSION_KEY ); return false; }
			var ts = parseInt( raw, 10 );
			if ( ! ts || ( Date.now() - ts ) > WS_BLOCK_TTL_MS ) {
				sessionStorage.removeItem( WS_BLOCKED_SESSION_KEY );
				return false;
			}
			return true;
		} catch ( e ) { /* ignore */ }
		return false;
	}

	// Brave ships webkitSpeechRecognition but strips the Google speech backend, so it
	// always fails with a network error. Say so instead of silently degrading to Whisper,
	// which can only transcribe after the host stops speaking.
	function wiIsBraveBrowser() {
		try {
			return !! ( navigator.brave && navigator.brave.isBrave );
		} catch ( e ) { return false; }
	}
	// S4: the hint speaks the cause from §5a, never a browser name. Whether the host is on
	// Brave, Firefox or Opera no longer changes the sentence: Brave means "the service is
	// blocked", every other browser without live means "recording only". The browser
	// detection that used to name Chrome, Edge, Safari, Firefox, Opera or Brave is gone; the
	// module's own measurement answers the same question without the user agent.
	function wiMicUnavailableHint() {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.can ) {
			return cfg.i18n.micWebSpeechUnavailable || cfg.i18n.micNetwork || '';
		}
		if ( 'function' === typeof voice.context && 'secure' !== voice.context() ) {
			return wiVoiceHintText( 'insecure' );
		}
		if ( voice.can( 'live' ) ) {
			// The browser has the live path, so what failed is the service behind it.
			return wiVoiceHintText( 'no-service' ) || cfg.i18n.micNetwork;
		}
		return wiVoiceHintText( wiIsBraveBrowser() ? 'brave' : 'record-only' )
			|| cfg.i18n.micWebSpeechUnavailable || cfg.i18n.micNetwork || '';
	}
	function markWebSpeechBlocked() {
		try {
			sessionStorage.setItem( WS_BLOCKED_SESSION_KEY, String( Date.now() ) );
		} catch ( e ) { /* ignore */ }
		syncMicLiveButtonVisibility();
		wiMicApplyVoiceGuide();
	}

	function clearWebSpeechBlocked() {
		try {
			sessionStorage.removeItem( WS_BLOCKED_SESSION_KEY );
		} catch ( e ) { /* ignore */ }
		syncMicLiveButtonVisibility();
		wiMicApplyVoiceGuide();
	}

	// E-030 rebuild: dictation is now ONE icon control. Web Speech live needs the browser's
	// SpeechRecognition; the record-then-transcribe path needs only a microphone + local Whisper
	// (the flow itself reports a missing mic), so the control is essentially always usable.
	// What changes at runtime is whether the "Web Speech" METHOD row in the dropdown is live or
	// greyed out — never which mic button shows (there is only one).
	//
	// S3: the shared module owns the browser question (secure context, Brave, constructor).
	// wiMicApplyVoiceGuide() below owns the row display; this check stays the one truth for the
	// click path, so the button never starts a method the module says is dead.
	function wiMicWebSpeechUsable() {
		if ( window.wiVoice && 'function' === typeof window.wiVoice.can && ! window.wiVoice.can( 'live' ) ) {
			return false;
		}
		return !! getSpeechRecognitionCtor() && ! isWebSpeechBlocked();
	}
	function syncMicLiveButtonVisibility() {
		var wrap = $( 'wi-agent-mic-wrap' );
		if ( ! wrap ) { return; }
		// Record-then-transcribe always exists → the control stays visible; hiding it would
		// silently remove the only dictation path on browsers without live Web Speech.
		wrap.removeAttribute( 'hidden' );
		wrap.style.display = '';
	}

	// S3 (Plan spracheingabe.md, §5a): VOR dem Klick sagen, welche Methode jetzt geht, und bei
	// einer gesperrten den Grund mit Handgriff nennen. Die Entscheidung faellt einmal im
	// gemeinsamen Modul (wiVoice.guide(), dieselbe Reihenfolge wie §5a); hier wird sie nur
	// angezeigt. Fehlt das Modul, bleibt die bisherige Anzeige stehen statt zu raten.
	function wiVoiceHintText( cause ) {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.hint || ! cause ) {
			return '';
		}
		return voice.hint( cause, cfg.voiceHints || {} );
	}
	function wiMicApplyVoiceGuide() {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.guide || ! wiMicMenuEl ) {
			return;
		}
		voice.guide().then( function ( guide ) {
			var hint = wiVoiceHintText( guide.cause );
			// Der Sperr-Merker der Sitzung (Netzfehler) bleibt eine zweite, kurzfristige Ursache:
			// er sperrt nur live, nie die Aufnahme. Er hat keinen eigenen cause-Eintrag, darum
			// traegt der Eintrag hier den Satz der Ursache "Dienst antwortet nicht" (7), statt
			// ohne Grund dazustehen.
			var sessionBlockedLive = guide.live && ! wiMicWebSpeechUsable();
			if ( ! hint && sessionBlockedLive ) {
				hint = wiVoiceHintText( 'no-service' );
			}
			var methods = {
				webspeech: guide.live && wiMicWebSpeechUsable(),
				record: guide.record
			};
			var rows = wiMicMenuEl.querySelectorAll( '.wi-agent-mic-menu__method[data-voice-gated]' );
			for ( var i = 0; i < rows.length; i++ ) {
				var methodId = rows[ i ].getAttribute( 'data-method' ) || '';
				var usable = !! methods[ methodId ];
				var btn = rows[ i ].querySelector( '.wi-agent-mic-menu__method-btn' );
				var reasonEl = rows[ i ].querySelector( '.wi-agent-mic-menu__reason' );
				rows[ i ].classList.toggle( 'is-unavailable', ! usable );
				if ( btn ) {
					if ( ! btn.getAttribute( 'data-wi-voice-title' ) ) {
						btn.setAttribute( 'data-wi-voice-title', btn.getAttribute( 'title' ) || '' );
					}
					btn.disabled = ! usable;
					if ( ! usable && hint ) {
						btn.title = hint;
					} else {
						var ownBtnTitle = btn.getAttribute( 'data-wi-voice-title' );
						if ( ownBtnTitle ) { btn.setAttribute( 'title', ownBtnTitle ); }
					}
				}
				if ( reasonEl ) {
					reasonEl.textContent = usable ? '' : hint;
					reasonEl.hidden = usable || ! hint;
				}
				// Eine gesperrte Methode ohne Grund (Aufnahme tot, live laeuft) wird ausgeblendet,
				// statt ohne Grund dazustehen. Ein eigener Satz dafuer existiert nicht.
				rows[ i ].hidden = ! usable && ! hint;
			}
			var anyUsable = guide.live || guide.record;
			// Eine gespeicherte Methode, die gerade nicht geht, faellt auf die andere zurueck.
			// Sonst startet der naechste Klick auf einem gesperrten Weg.
			if ( anyUsable ) {
				if ( 'record' === micMethodPreference() && ! methods.record && methods.webspeech ) {
					setMicMethodPreference( 'webspeech' );
				}
				if ( 'webspeech' === micMethodPreference() && ! methods.webspeech && methods.record ) {
					setMicMethodPreference( 'record' );
				}
			}
			wiMicMenuCheckmarks();
			var go = $( 'wi-agent-mic-go' );
			if ( ! go ) { return; }
			// Die eigenen Beschriftungen einmal sichern, vor dem ersten Ueberschreiben.
			if ( ! go.getAttribute( 'data-wi-voice-title' ) ) {
				go.setAttribute( 'data-wi-voice-title', go.getAttribute( 'title' ) || '' );
				go.setAttribute( 'data-wi-voice-label', go.getAttribute( 'aria-label' ) || '' );
			}
			if ( anyUsable ) {
				go.disabled = false;
				var ownTitle = go.getAttribute( 'data-wi-voice-title' );
				if ( ownTitle ) { go.setAttribute( 'title', ownTitle ); }
				var ownLabel = go.getAttribute( 'data-wi-voice-label' );
				if ( ownLabel ) { go.setAttribute( 'aria-label', ownLabel ); }
				return;
			}
			// Kein Weg offen: der Knopf ist gesperrt, der Grund steht sichtbar da und im Tooltip.
			go.disabled = true;
			if ( hint ) {
				go.setAttribute( 'title', hint );
				go.setAttribute( 'aria-label', hint );
			}
			if ( 'function' === typeof setStatus ) { setStatus( hint ); }
		} );
	}

	// Dictation test (Tobias): removed — the dedicated Test button is gone. The live/record
	// dictation itself already reports the chosen language's viability while the host records.

	function resetMicRecState() {
		if ( micRecState.recognition ) {
			try {
				micRecState.recognition.onend = null;
				micRecState.recognition.onerror = null;
				micRecState.recognition.onresult = null;
				micRecState.recognition.abort();
			} catch ( e ) { /* ignore */ }
			micRecState.recognition = null;
		}
		micRecState.wsPendingFinish = false;
		micRecState.wsRestartScheduled = false;
		micRecState.wsStandaloneRetries = 0;
		micRecState.wsLastError = '';
		micRecState.finals = [];
		micRecState.interim = '';
		micRecState.lastSpeechText = '';
		micRecState.compareActive = false;
		micRecState.comparePendingFinish = false;
		micRecState.compareWsFinalized = false;
		micRecState.compareWsFinalText = '';
		micRecState.cancelMicStart = false;
		// E-030: safety net for exit paths that bypass finishWebSpeech()'s own cleanup (e.g. the
		// network-error branch in startWebSpeechRecognition()) — never leave the shadow capture's
		// mic stream open.
		if ( micRecState.wsAutoAudio ) { wiStopAutoAudioCapture(); }
		stopMicTracks();
	}

	function loadBrowserWhisper( quiet ) {
		if ( micRecState.whisper ) {
			return Promise.resolve( micRecState.whisper );
		}
		if ( micRecState.whisperLoading ) {
			return micRecState.whisperLoading;
		}
		if ( ! quiet && ! micRecState.recording ) {
			setStatus( cfg.i18n.micLoading || 'Loading speech model...' );
		}
		var loadStart = Date.now();
		// whisper-base: clearer than tiny (local STT path).
		var model = 'Xenova/whisper-base';
		micRecState.whisperLoading = import( 'https://cdn.jsdelivr.net/npm/@xenova/transformers@2.17.2' )
			.then( function ( mod ) {
				micRecState.transformers = mod;
				if ( mod.env ) {
					mod.env.allowLocalModels = false;
					mod.env.useBrowserCache = true;
					// #kein-freeze (Tobias 2026-09-14): Modell + Inferenz laufen im Hintergrund-Worker
					// der ONNX-Laufzeit statt im Hauptthread — sonst blockiert der Whisper-Lauf die
					// Seite (gemessen als Einfrieren beim Ende des Diktats).
					if ( mod.env.backends && mod.env.backends.onnx && mod.env.backends.onnx.wasm ) {
						mod.env.backends.onnx.wasm.proxy = true;
					}
				}
				return mod.pipeline( 'automatic-speech-recognition', model );
			} )
			.then( function ( pipe ) {
				micRecState.whisper = pipe;
				micRecState.whisperLoading = null;
				micRecState.loadMs = Date.now() - loadStart;
				return pipe;
			} )
			.catch( function ( err ) {
				micRecState.whisperLoading = null;
				throw err;
			} );
		return micRecState.whisperLoading;
	}

	function fileExtForMime( mime ) {
		mime = ( mime || '' ).toLowerCase();
		if ( mime.indexOf( 'mp4' ) !== -1 ) {
			return 'mp4';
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
			// Accept + _locale=user: this endpoint's failure message is shown to the host,
			// so it must arrive in his language (see apiUrl above).
			headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json' },
			credentials: 'same-origin',
			body: fd
		} ).then( function ( r ) {
			return r.text().then( function ( text ) {
				var data = null;
				try { data = text ? JSON.parse( text ) : null; } catch ( e ) { data = null; }
				if ( r.status === 501 ) {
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

	function decodeBlobToFloat32( blob ) {
		return blob.arrayBuffer().then( function ( buf ) {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if ( ! Ctx ) {
				return null;
			}
			// Safari suspends a new AudioContext until it's created inside a user-gesture handler;
			// decode always runs from the mic Stop click, so this stays within that gesture.
			var ctx = new Ctx();
			return ctx.decodeAudioData( buf.slice( 0 ) ).then( function ( audio ) {
				var data = audio.getChannelData( 0 );
				// Whisper expects ~16kHz; resample if needed.
				if ( audio.sampleRate === 16000 ) {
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

	// E-030 (Tobias 2026-07-31, THE actual root cause behind "auf einer deutschen Seite ging
	// überhaupt nichts anderes — auch nach Neustart nicht"): this used to check
	// isWhisperAutoLang() (cfg.speechWhisperAutoLang, hardcoded true server-side) FIRST and,
	// when true, return the raw navigator.language — completely bypassing speechLocaleHint()'s
	// whole priority chain (manual pick → facts.language → interface locale) for the LIVE
	// SpeechRecognition rec.lang. Since that config flag is always true, EVERY live dictation
	// (both the main mic and "compare both") silently used the browser/OS language, no matter
	// what facts.language said or, as of today, what the language pick in the mic dropdown said
	// — proven live on staging: selecting Spanish there still set rec.lang to "de-DE" on a
	// German-locale browser until this fix. isWhisperAutoLang() is a real setting for a
	// DIFFERENT step — whether the post-recording Whisper transcription auto-detects language
	// from audio (whisperDecodeOptions() below, genuine ML auto-detect) — it was never meant to
	// govern what language the BROWSER's live recognizer listens for; the browser has no
	// equivalent auto-detect, so it needs an explicit, correct language every time.
	function webSpeechLangHint() {
		return speechLocaleHint();
	}

	function whisperDecodeOptions() {
		var opts = {
			sampling_rate: 16000,
			task: 'transcribe'
		};
		if ( ! isWhisperAutoLang() && wiCfgTruthy( cfg.speechForceLang ) ) {
			var hinted = whisperLanguageFromLocale( speechLocaleHint() );
			if ( hinted ) {
				opts.language = hinted;
			}
		}
		return opts;
	}

	/** Split mono PCM at speech pauses so each chunk gets its own Whisper language detect. */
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

	function setMicTranscribeProgress( current, total ) {
		var wrap = $( 'wi-agent-mic-progress' );
		if ( ! wrap || ! total ) {
			return;
		}
		var pct = Math.max( 0, Math.min( 100, Math.round( ( current / total ) * 100 ) ) );
		var bar = wrap.querySelector( '.wi-agent-mic-progress-bar' );
		if ( bar ) {
			bar.style.width = pct + '%';
		}
		var label = wrap.querySelector( '.wi-agent-mic-progress-label' );
		if ( label ) {
			label.textContent = current + ' / ' + total;
		}
		wrap.setAttribute( 'aria-valuenow', String( pct ) );
		wrap.removeAttribute( 'hidden' );
	}

	function clearMicTranscribeProgress() {
		var wrap = $( 'wi-agent-mic-progress' );
		if ( ! wrap ) {
			return;
		}
		wrap.setAttribute( 'hidden', 'hidden' );
		wrap.setAttribute( 'aria-valuenow', '0' );
		var bar = wrap.querySelector( '.wi-agent-mic-progress-bar' );
		if ( bar ) {
			bar.style.width = '0%';
		}
	}

	// #Axxx: a bare " (3/7)" text suffix used to be the only progress signal — a real bar
	// replaces it, and each finished part now lands in the composer as soon as it is ready
	// instead of only once every part is done. liveTextTarget opts a caller into that reveal;
	// the compare column (transcribeCompareBlob) never passes it, so its own output is untouched.
	function transcribeWhisperSegments( pipe, samples, opts, liveTextTarget ) {
		opts = opts || {};
		var rate = opts.sampling_rate || 16000;
		samples = trimTrailingSilence( samples, rate, { threshold: MIC_SPEECH_TRIM_THRESHOLD } );
		var segments = splitAudioBySilence( samples, rate, { threshold: MIC_SPEECH_TRIM_THRESHOLD } );
		clearMicTranscribeProgress();
		// #A1263: only the multi-segment reveal below ever hands back a fully composed
		// (base + new text) string — reset the flag so a stale true from a previous session
		// cannot make the caller treat a plain fragment as already including the base.
		micRecState.wsWhisperFullComposed = false;
		if ( segments.length <= 1 ) {
			// A single part would sit at "1/1" forever — say what is actually happening instead.
			setStatus( cfg.i18n.micWritingNow || cfg.i18n.micTranscribing || 'Transcribing...' );
			return pipe( samples, opts ).then( extractWhisperText ).then( sanitizeWhisperTranscript );
		}
		var parts = [];
		var idx = 0;
		var liveTa = liveTextTarget ? $( 'wi-agent-intent' ) : null;
		var liveBase = liveTa ? liveTa.value : '';
		if ( liveTa ) {
			// The composer is the single source of truth from here on: only treat it as "ours"
			// to overwrite while it still holds exactly what we captured as the base.
			micRecState.lastSpeechText = liveBase;
		}
		function nextSegment() {
			if ( idx >= segments.length ) {
				clearMicTranscribeProgress();
				var cumulative = sanitizeWhisperTranscript( parts.join( ' ' ).replace( /\s+/g, ' ' ).trim() );
				if ( liveTa && cumulative ) {
					micRecState.wsWhisperFullComposed = true;
					return Promise.resolve( wiJoinDictation( liveBase, cumulative ) );
				}
				return Promise.resolve( cumulative );
			}
			var partNum = idx + 1;
			setStatus( cfg.i18n.micTranscribing || 'Transcribing...' );
			setMicTranscribeProgress( idx, segments.length );
			var seg = segments[ idx ];
			idx++;
			return pipe( seg, opts ).then( extractWhisperText ).then( function ( t ) {
				t = sanitizeWhisperTranscript( ( t || '' ).toString().trim() );
				if ( t && ! isLikelySilenceHallucination( t ) ) {
					parts.push( t );
					// Reveal the finished part where the final composed text also lands (the same
					// field fillIntentAndPreview() writes to), additive with whatever was there
					// before this recording — lastSpeechText is kept in sync so the eventual
					// fillIntentAndPreview() call sees an already-correct value and confirms it,
					// instead of appending it a second time. Only write while the field still
					// matches what we wrote ourselves — if the host edited it by hand meanwhile,
					// their edit is the truth and must not be clobbered by a late-arriving segment.
					if ( liveTa && liveTa.value === micRecState.lastSpeechText ) {
						var joined = wiJoinDictation( liveBase, sanitizeWhisperTranscript( parts.join( ' ' ).replace( /\s+/g, ' ' ).trim() ) );
						liveTa.value = joined;
						micRecState.lastSpeechText = joined;
						if ( 'function' === typeof autoGrowIntent ) { autoGrowIntent( liveTa ); }
					}
				}
				setMicTranscribeProgress( partNum, segments.length );
				return nextSegment();
			} );
		}
		return nextSegment();
	}

	function transcribeBlobBrowser( blob, liveTextTarget ) {
		return loadBrowserWhisper().then( function ( pipe ) {
			setStatus( cfg.i18n.micTranscribing || 'Transcribing...' );
			var opts = whisperDecodeOptions();
			return decodeBlobToFloat32( blob ).then( function ( audio ) {
				// Xenova WhisperFeatureExtractor needs Float32Array, not { raw, sampling_rate }.
				if ( audio && audio.raw && ( audio.raw instanceof Float32Array || audio.raw instanceof Float64Array ) ) {
					opts.sampling_rate = audio.sampling_rate || 16000;
					var raw = audio.raw instanceof Float32Array ? audio.raw : new Float32Array( audio.raw );
					return transcribeWhisperSegments( pipe, raw, opts, liveTextTarget );
				}
				var url = URL.createObjectURL( blob );
				var mod = micRecState.transformers;
				var reader = mod && typeof mod.read_audio === 'function' ? mod.read_audio( url, 16000 ) : null;
				var run = reader
					? reader.then( function ( raw ) {
						return transcribeWhisperSegments( pipe, raw, opts, liveTextTarget );
					} )
					: pipe( url, opts ).then( extractWhisperText ).then( sanitizeWhisperTranscript );
				return run.then( function ( text ) {
					URL.revokeObjectURL( url );
					return sanitizeWhisperTranscript( text );
				} ).catch( function ( err ) {
					URL.revokeObjectURL( url );
					throw err;
				} );
			} );
		} );
	}

	function transcribeBlob( blob, liveTextTarget ) {
		// Default: on-device Whisper (no API key). Optional OpenAI Whisper only if configured.
		setStatus( cfg.i18n.micTranscribing || 'Transcribing...' );
		return transcribeBlobBrowser( blob, liveTextTarget ).catch( function ( err ) {
			return transcribeBlobServer( blob ).then( function ( res ) {
				if ( res && res.skip ) {
					throw err;
				}
				return ( res && res.text ) ? res.text : '';
			} );
		} );
	}

	// BT: charsReturned is the *length* of what dictation handed back, never the text. Without it a
	// session only says "someone dictated" — we could not tell a working fix from a broken one.
	// Left at 0 for the error/empty outcomes, where nothing came back by definition.
	// #A2143 providerUsed: the paths that finish a dictation call stopMicTracks() first, which
	// clears sttProvider and mode — so those telemetry lines arrived with an empty provider, the
	// one field that says which way rescued a host whose first attempt failed. Callers on those
	// paths capture the provider in a local before the cleanup and hand it in here. Kept as an
	// argument on purpose: a marker surviving on micRecState would let a later line inherit the
	// provider of an earlier session, and a wrong provider is worse than an empty one.
	// S6 (2026-11-21): four fields say WHERE a dictation failed, not just that it did. Without them
	// the rows only count sessions, and "Chrome cannot listen on http" and "Firefox never had live"
	// look like the same failure — though one is fixable and the other is a browser limit.
	// Slugs only, no browser name in any user-facing sentence.
	function sttBrowserSlug() {
		var ua = '';
		try { ua = String( navigator.userAgent || '' ); } catch ( e ) { ua = ''; }
		try {
			if ( navigator.brave && typeof navigator.brave.isBrave === 'function' ) {
				return 'brave';
			}
		} catch ( e ) { /* not Brave, keep reading the UA */ }
		if ( /Edg\//.test( ua ) ) { return 'edge'; }
		if ( /OPR\//.test( ua ) ) { return 'opera'; }
		if ( /Firefox\//.test( ua ) ) { return 'firefox'; }
		if ( /Chrome\//.test( ua ) ) { return 'chrome'; }
		if ( /Safari\//.test( ua ) ) { return 'safari'; }
		return 'other';
	}

	// The module owns the capability answer; the payload only reads it. 'unknown' when the module
	// is missing, so a row never claims a browser could not listen when nobody asked it.
	function sttAbilitySlug() {
		if ( ! window.wiVoice ) { return 'unknown'; }
		try {
			if ( window.wiVoice.live() ) { return 'live'; }
			return window.wiVoice.record() ? 'record' : 'none';
		} catch ( e ) {
			return 'unknown';
		}
	}

	// The way this session actually ran, in three words the store can group by: live, record,
	// compare. Empty when nothing started.
	function sttMethodSlug() {
		var mode = micRecState.mode || '';
		var provider = micRecState.sttProvider || '';
		if ( 'compare' === mode || 'compare_both' === provider ) { return 'compare'; }
		if ( 'webspeech' === provider ) { return 'live'; }
		if ( 'recorder' === mode || 'whisper_local' === provider || 'whisper' === provider ) { return 'record'; }
		return provider ? 'record' : '';
	}

	function sttTelemetryPayload( outcome, errorCode, charsReturned, providerUsed ) {
		var started = micRecState.recordStartedAt || Date.now();
		return {
			provider: micRecState.sttProvider || micRecState.mode || providerUsed || '',
			outcome: outcome || '',
			duration_ms: Math.max( 0, Date.now() - started ),
			load_ms: micRecState.loadMs || 0,
			locale: speechLocaleHint(),
			error_code: errorCode || '',
			chars_returned: Math.max( 0, parseInt( charsReturned, 10 ) || 0 ),
			browser: sttBrowserSlug(),
			context: ( window.wiVoice && window.wiVoice.context ) ? window.wiVoice.context() : 'unknown',
			ability: sttAbilitySlug(),
			method: sttMethodSlug()
		};
	}

	function micProviderButtonId( provider ) {
		// E-030 rebuild: every provider (Web Speech live, record-then-transcribe, compare)
		// now maps onto the ONE mic icon button.
		return 'wi-agent-mic-go';
	}

	function micProviderButtonKey( provider ) {
		return 'wi-agent-mic-go';
	}

	function scheduleCompareWebSpeechRetry( code ) {
		if ( ! micRecState.recording || micRecState.mode !== 'compare' || ! micRecState.compareActive ) {
			return;
		}
		if ( micRecState.compareWsRetries >= 5 ) {
			if ( ! getWebSpeechFinalText() ) {
				var failEl = compareOutEl( 'webspeech' );
				if ( failEl ) {
					failEl.textContent = micErrorMessage( code );
					failEl.className = 'wi-agent-stt-compare-out is-pending';
				}
			}
			return;
		}
		micRecState.compareWsRetries += 1;
		micRecState.recognition = null;
		var el = compareOutEl( 'webspeech' );
		if ( el && ! getWebSpeechFinalText() ) {
			el.textContent = cfg.i18n.micCompareWebSpeechWaiting || 'Listening…';
			el.className = 'wi-agent-stt-compare-out is-live is-pending';
		}
		window.setTimeout( function () {
			if ( micRecState.recording && micRecState.mode === 'compare' && micRecState.compareActive ) {
				startCompareWebSpeechRecognition();
			}
		}, 280 );
	}

	function startCompareWebSpeechRecognition() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor || ! micRecState.compareActive ) {
			return false;
		}
		var rec = new Ctor();
		micRecState.recognition = rec;
		var baseTa = $( 'wi-agent-intent' );
		micRecState.wsBase = ( baseTa && baseTa.value !== micRecState.lastSpeechText ) ? baseTa.value : '';
		rec.lang = webSpeechLangHint();
		rec.continuous = true;
		rec.interimResults = true;
		rec.maxAlternatives = 1;
		rec.onresult = function ( ev ) {
			var interim = '';
			var i;
			for ( i = ev.resultIndex; i < ev.results.length; i++ ) {
				if ( ev.results[ i ].isFinal ) {
					micRecState.finals.push( ev.results[ i ][ 0 ].transcript );
				} else if ( ev.results[ i ][ 0 ] && ev.results[ i ][ 0 ].transcript ) {
					interim += ev.results[ i ][ 0 ].transcript;
				}
			}
			micRecState.interim = interim;
			updateCompareWebSpeechLive();
		};
		rec.onerror = function ( ev ) {
			var code = ( ev && ev.error ) ? ev.error : '';
			if ( code === 'aborted' ) {
				return;
			}
			if ( code === 'network' || code === 'service-not-allowed' || code === 'no-speech' ) {
				scheduleCompareWebSpeechRetry( code );
				return;
			}
			if ( ! getWebSpeechFinalText() ) {
				var el = compareOutEl( 'webspeech' );
				if ( el ) {
					el.textContent = micErrorMessage( code );
					el.className = 'wi-agent-stt-compare-out is-pending';
				}
			}
		};
		rec.onend = function () {
			if ( micRecState.recording && micRecState.mode === 'compare' && micRecState.recognition === rec ) {
				try {
					rec.start();
				} catch ( e2 ) { /* ignore restart races */ }
				return;
			}
			if ( micRecState.comparePendingFinish && micRecState.recognition === rec ) {
				micRecState.comparePendingFinish = false;
				micRecState.recognition = null;
				finalizeCompareWebSpeechColumn();
				return;
			}
			if ( micRecState.recognition === rec && micRecState.compareActive ) {
				finalizeCompareWebSpeechColumn();
			}
		};
		try {
			rec.start();
		} catch ( e3 ) {
			micRecState.recognition = null;
			scheduleCompareWebSpeechRetry( 'NotSupportedError' );
			return false;
		}
		return true;
	}

	function stopCompareWhisperCapture() {
		if ( micRecState.compareProcessor ) {
			try {
				micRecState.compareProcessor.disconnect();
			} catch ( e ) { /* ignore */ }
			micRecState.compareProcessor.onaudioprocess = null;
			micRecState.compareProcessor = null;
		}
		if ( micRecState.compareSource ) {
			try {
				micRecState.compareSource.disconnect();
			} catch ( e2 ) { /* ignore */ }
			micRecState.compareSource = null;
		}
		if ( micRecState.compareSilentGain ) {
			try {
				micRecState.compareSilentGain.disconnect();
			} catch ( e3 ) { /* ignore */ }
			micRecState.compareSilentGain = null;
		}
	}

	function closeCompareAudioCtx() {
		if ( micRecState.audioCtx ) {
			try {
				micRecState.audioCtx.close();
			} catch ( e ) { /* ignore */ }
			micRecState.audioCtx = null;
		}
	}

	function mergeComparePcmToFloat32() {
		var parts = micRecState.comparePcm;
		if ( ! parts || ! parts.length ) {
			return null;
		}
		var total = 0;
		var pi;
		for ( pi = 0; pi < parts.length; pi++ ) {
			total += parts[ pi ].length;
		}
		if ( total < 1 ) {
			return null;
		}
		var out = new Float32Array( total );
		var off = 0;
		for ( pi = 0; pi < parts.length; pi++ ) {
			out.set( parts[ pi ], off );
			off += parts[ pi ].length;
		}
		return out;
	}

	function resampleComparePcm( raw, sampleRate ) {
		if ( ! raw || ! raw.length ) {
			return null;
		}
		if ( sampleRate === 16000 ) {
			return raw;
		}
		var ratio = sampleRate / 16000;
		var newLen = Math.max( 1, Math.round( raw.length / ratio ) );
		var out = new Float32Array( newLen );
		var i;
		for ( i = 0; i < newLen; i++ ) {
			out[ i ] = raw[ Math.min( raw.length - 1, Math.round( i * ratio ) ) ];
		}
		return out;
	}

	function transcribeCompareBlob( blob ) {
		if ( ! blob || ! blob.size ) {
			setCompareWhisperStatus( cfg.i18n.micNoSpeech || 'No speech detected.', true );
			return;
		}
		setCompareWhisperStatus( cfg.i18n.micCompareWhisperTranscribing || cfg.i18n.micTranscribing || 'Transcribing…', true );
		transcribeBlobBrowser( blob ).then( function ( text ) {
			text = ( text || '' ).toString().trim();
			if ( isLikelySilenceHallucination( text ) ) {
				setCompareWhisperStatus( cfg.i18n.micNoSpeech || 'No speech detected.', true );
				return;
			}
			setCompareWhisperStatus( text, false );
			maybeAutoApplyCompareResult( text );
		} ).catch( function ( err ) {
			setCompareWhisperStatus( ( err && err.message ) ? err.message : cfg.i18n.micFailed, true );
		} );
	}

	function startCompareMediaRecorder( stream ) {
		if ( ! stream || typeof MediaRecorder === 'undefined' ) {
			return false;
		}
		micRecState.chunks = [];
		var mimeCandidates = [
			'audio/webm;codecs=opus',
			'audio/webm',
			'audio/mp4',
			'audio/aac'
		];
		var mime = '';
		var mi;
		for ( mi = 0; mi < mimeCandidates.length; mi++ ) {
			if ( MediaRecorder.isTypeSupported( mimeCandidates[ mi ] ) ) {
				mime = mimeCandidates[ mi ];
				break;
			}
		}
		try {
			micRecState.recorder = mime ? new MediaRecorder( stream, { mimeType: mime } ) : new MediaRecorder( stream );
		} catch ( e ) {
			micRecState.recorder = new MediaRecorder( stream );
		}
		micRecState.recorder.ondataavailable = function ( ev ) {
			if ( ev.data && ev.data.size > 0 ) {
				micRecState.chunks.push( ev.data );
			}
		};
		micRecState.recorder.onstop = function () {
			var blob = new Blob( micRecState.chunks, { type: ( micRecState.recorder && micRecState.recorder.mimeType ) || 'audio/webm' } );
			micRecState.chunks = [];
			micRecState.recorder = null;
			if ( micRecState.stream ) {
				micRecState.stream.getTracks().forEach( function ( t ) {
					try { t.stop(); } catch ( e2 ) { /* ignore */ }
				} );
				micRecState.stream = null;
			}
			transcribeCompareBlob( blob );
		};
		micRecState.recorder.start( 250 );
		return true;
	}

	function startCompareWhisperPcmCapture( stream ) {
		if ( ! stream || micRecState.compareProcessor ) {
			return false;
		}
		var Ctx = window.AudioContext || window.webkitAudioContext;
		if ( ! Ctx ) {
			return false;
		}
		try {
			micRecState.comparePcm = [];
			micRecState.audioCtx = new Ctx();
			micRecState.compareSource = micRecState.audioCtx.createMediaStreamSource( stream );
			micRecState.compareProcessor = micRecState.audioCtx.createScriptProcessor( 4096, 1, 1 );
			micRecState.compareSilentGain = micRecState.audioCtx.createGain();
			micRecState.compareSilentGain.gain.value = 0;
			micRecState.compareProcessor.onaudioprocess = function ( ev ) {
				if ( ! micRecState.recording || micRecState.mode !== 'compare' ) {
					return;
				}
				var input = ev.inputBuffer.getChannelData( 0 );
				micRecState.comparePcm.push( new Float32Array( input ) );
			};
			micRecState.compareSource.connect( micRecState.compareProcessor );
			micRecState.compareProcessor.connect( micRecState.compareSilentGain );
			micRecState.compareSilentGain.connect( micRecState.audioCtx.destination );
			if ( micRecState.audioCtx.state === 'suspended' ) {
				micRecState.audioCtx.resume().catch( function () { /* ignore */ } );
			}
			return true;
		} catch ( e4 ) {
			stopCompareWhisperCapture();
			closeCompareAudioCtx();
			micRecState.comparePcm = null;
			return false;
		}
	}

	function startCompareBoth() {
		if ( ! cfg.speechCompareEnabled ) {
			return;
		}
		if ( micRecState.starting || micRecState.recording ) {
			return;
		}
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			setStatus( cfg.i18n.micNoSupport );
			emitSttTelemetry( sttTelemetryPayload( 'error', 'no_support' ) );
			return;
		}
		if ( ! getSpeechRecognitionCtor() ) {
			// Die Aufnahme lebt hier, nur live fehlt. Darum die Ursache "nur Aufnahme" statt
			// "beides tot" (S4, Pruefer-Befund).
			setStatus( wiVoiceHintText( 'record-only' ) || cfg.i18n.micWebSpeechUnavailable || cfg.i18n.micNoSupport );
			return;
		}
		if ( typeof MediaRecorder === 'undefined' ) {
			setStatus( cfg.i18n.micNoSupport );
			return;
		}
		micRecState.compareActive = true;
		micRecState.sttProvider = 'compare_both';
		micRecState.starting = true;
		micRecState.compareWsRetries = 0;
		micRecState.comparePendingFinish = false;
		micRecState.compareWsFinalized = false;
		micRecState.compareWsFinalText = '';
		micRecState.comparePcm = null;
		showComparePanel( true );
		resetComparePanel();
		loadBrowserWhisper( true );
		setStatus( cfg.i18n.micCompareStart || cfg.i18n.micStart );
		micRecState.mode = 'compare';
		micRecState.recordStartedAt = Date.now();
		micRecState.finals = [];
		micRecState.interim = '';
		requestMicStream().then( function ( stream ) {
			if ( ! micRecState.compareActive || micRecState.mode !== 'compare' ) {
				stream.getTracks().forEach( function ( t ) {
					try { t.stop(); } catch ( e0 ) { /* ignore */ }
				} );
				return;
			}
			micRecState.starting = false;
			micRecState.stream = stream;
			var recordStream = attachMicAudioFilter( stream );
			if ( ! startCompareWebSpeechRecognition() ) {
				stopMicStreamOnly();
				micRecState.compareActive = false;
				micRecState.mode = '';
				showComparePanel( false );
				setStatus( cfg.i18n.micNoSupport );
				return;
			}
			if ( ! startCompareMediaRecorder( recordStream ) ) {
				setCompareWhisperStatus( cfg.i18n.micNoSupport, true );
			}
			micRecState.recording = true;
			setMicButtonRecording( true, micProviderButtonKey( 'compare_both' ) );
		} ).catch( function ( err ) {
			micRecState.starting = false;
			micRecState.compareActive = false;
			micRecState.mode = '';
			showComparePanel( false );
			var name = ( err && err.name ) ? err.name : '';
			setStatus( micErrorMessage( name ) );
			emitSttTelemetry( sttTelemetryPayload( 'error', name || 'mic_failed' ) );
		} );
	}

	function stopCompareBoth() {
		if ( micRecState.starting ) {
			return;
		}
		if ( micRecState.mode !== 'compare' ) {
			return;
		}
		var durationMs = micRecState.recordStartedAt ? ( Date.now() - micRecState.recordStartedAt ) : 0;
		if ( micRecState.recordStartedAt && durationMs < MIC_MIN_RECORD_MS ) {
			setStatus( cfg.i18n.micCompareStart || cfg.i18n.micStart );
			return;
		}
		micRecState.compareActive = false;
		micRecState.compareWsFinalized = false;
		micRecState.compareWsFinalText = '';
		micRecState.recording = false;
		setMicButtonRecording( false, '' );
		if ( micRecState.recognition ) {
			var recStop = micRecState.recognition;
			micRecState.comparePendingFinish = true;
			try {
				recStop.stop();
			} catch ( e ) { /* ignore */ }
			window.setTimeout( function () {
				if ( micRecState.comparePendingFinish ) {
					micRecState.comparePendingFinish = false;
					micRecState.recognition = null;
					finalizeCompareWebSpeechColumn();
				}
			}, 500 );
		} else {
			finalizeCompareWebSpeechColumn();
		}
		if ( micRecState.recorder && micRecState.recorder.state !== 'inactive' ) {
			try {
				micRecState.recorder.stop();
			} catch ( eRec ) {
				micRecState.recorder = null;
				stopMicStreamOnly();
				setCompareWhisperStatus( cfg.i18n.micFailed, true );
			}
		} else {
			stopMicStreamOnly();
			setCompareWhisperStatus( cfg.i18n.micNoSpeech || 'No speech detected.', true );
		}
		// #A2143 Remember which way ran before the two lines below clear it — the telemetry call
		// at the end of this function would otherwise report an empty provider.
		var sttProviderUsed = micRecState.sttProvider || micRecState.mode || '';
		micRecState.mode = '';
		micRecState.sttProvider = '';
		setStatus( cfg.i18n.micCompareDone || cfg.i18n.workflowHintPreview || '' );
		emitSttTelemetry( sttTelemetryPayload( 'success', 'compare_both', 0, sttProviderUsed ) );
	}

	function toggleMicCompare() {
		if ( micRecState.starting ) {
			return;
		}
		if ( micRecState.recording && micRecState.mode === 'compare' ) {
			stopCompareBoth();
			return;
		}
		if ( micRecState.recording ) {
			return;
		}
		startCompareBoth();
	}

	function startMicRecord( provider ) {
		if ( micRecState.transcribing ) {
			return;
		}
		if ( micRecState.starting || micRecState.recording ) {
			return;
		}
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined' ) {
			setStatus( cfg.i18n.micNoSupport );
			emitSttTelemetry( sttTelemetryPayload( 'error', 'no_support' ) );
			return;
		}
		micRecState.sttProvider = provider || 'whisper_local';
		micRecState.starting = true;
		micRecState.cancelMicStart = false;
		if ( micRecState.sttProvider === 'whisper_local' ) {
			var taFresh = $( 'wi-agent-intent' );
			if ( taFresh && micRecState.lastSpeechText && taFresh.value === micRecState.lastSpeechText ) {
				taFresh.value = '';
				micRecState.lastSpeechText = '';
			}
		}
		if ( 'whisper_local' === micRecState.sttProvider && ! micRecState.whisper ) {
			setStatus( cfg.i18n.micLocalHint || cfg.i18n.micLoading );
			loadBrowserWhisper( true );
		} else if ( 'recorder_fallback' === micRecState.sttProvider && ! micRecState.whisper ) {
			loadBrowserWhisper( true );
		}
		requestMicStream().then( function ( stream ) {
			if ( micRecState.cancelMicStart ) {
				micRecState.cancelMicStart = false;
				micRecState.starting = false;
				stream.getTracks().forEach( function ( t ) {
					try { t.stop(); } catch ( e0 ) { /* ignore */ }
				} );
				return;
			}
			micRecState.starting = false;
			micRecState.stream = stream;
			micRecState.chunks = [];
			micRecState.mode = 'recorder';
			micRecState.recordStartedAt = Date.now();
			var recordStream = attachMicAudioFilter( stream );
			var mimeCandidates = [
				'audio/webm;codecs=opus',
				'audio/webm',
				'audio/mp4',
				'audio/aac'
			];
			var mime = '';
			for ( var mi = 0; mi < mimeCandidates.length; mi++ ) {
				if ( MediaRecorder.isTypeSupported( mimeCandidates[ mi ] ) ) {
					mime = mimeCandidates[ mi ];
					break;
				}
			}
			try {
				micRecState.recorder = mime ? new MediaRecorder( recordStream, { mimeType: mime } ) : new MediaRecorder( recordStream );
			} catch ( e ) {
				micRecState.recorder = new MediaRecorder( recordStream );
			}
			micRecState.recorder.ondataavailable = function ( ev ) {
				if ( ev.data && ev.data.size > 0 ) {
					micRecState.chunks.push( ev.data );
				}
			};
			micRecState.recorder.onstop = function () {
				var blob = new Blob( micRecState.chunks, { type: ( micRecState.recorder && micRecState.recorder.mimeType ) || 'audio/webm' } );
				// #A2143 stopMicTracks() clears sttProvider and mode on the next line, and every
				// telemetry call in this callback runs after it — so capture the provider first.
				var sttProviderUsed = micRecState.sttProvider || micRecState.mode || '';
				stopMicTracks();
				if ( ! blob.size ) {
					setStatus( cfg.i18n.micNoSpeech );
					emitSttTelemetry( sttTelemetryPayload( 'empty', 'no_speech', 0, sttProviderUsed ) );
					return;
				}
				micRecState.transcribing = true;
				setMicButtonTranscribing( true );
				// #B6: on-device Whisper transcription runs on the main thread and can freeze the
				// tab for longer recordings ("Page Unresponsive"). Text-only notice before the
				// blocking call starts — no threading change today, that is a separate project.
				setStatus( cfg.i18n.micTranscribingLongHint || cfg.i18n.micTranscribing || cfg.i18n.micLoading );
				// #A2143 sttProviderUsed is captured BEFORE stopMicTracks() cleared it (line above),
				// so passing it here switches the segment-by-segment reveal ON for local Whisper —
				// #J14 (Tobias A, 2026-08-30): the text grows visibly, section by section, instead
				// of appearing all at once at the end.
				transcribeBlob( blob, 'whisper_local' === sttProviderUsed ).then( function ( text ) {
					text = sanitizeWhisperTranscript( ( text || '' ).toString().trim() );
					if ( isLikelySilenceHallucination( text ) ) {
						setStatus( cfg.i18n.micNoSpeech );
						emitSttTelemetry( sttTelemetryPayload( 'empty', 'no_text', 0, sttProviderUsed ) );
						return;
					}
					emitSttTelemetry( sttTelemetryPayload( 'success', '', text.length, sttProviderUsed ) );
					fillIntentAndPreview( text, { isFullComposed: !! micRecState.wsWhisperFullComposed } );
				} ).catch( function ( err ) {
					setStatus( ( err && err.message ) ? err.message : cfg.i18n.micFailed );
					emitSttTelemetry( sttTelemetryPayload( 'error', 'transcribe_failed', 0, sttProviderUsed ) );
				} ).finally( function () {
					micRecState.transcribing = false;
					setMicButtonTranscribing( false );
				} );
			};
			micRecState.recorder.start( 250 );
			micRecState.recording = true;
			setMicButtonRecording( true, micProviderButtonKey( micRecState.sttProvider ) );
			// The write-it-down promise stays visible for as long as the recording runs — a
			// generic "Recording..." status here would read as if the announcement had been a lie.
			setStatus( 'whisper_local' === micRecState.sttProvider ? ( cfg.i18n.micWriteDownAnnounce || cfg.i18n.micStart ) : cfg.i18n.micStart );
		} ).catch( function ( err ) {
			micRecState.starting = false;
			micRecState.cancelMicStart = false;
			var name = ( err && err.name ) ? err.name : '';
			setStatus( micErrorMessage( name ) );
			emitSttTelemetry( sttTelemetryPayload( 'error', name || 'mic_failed' ) );
		} );
	}

	function stopMicRecord() {
		if ( micRecState.starting ) {
			micRecState.cancelMicStart = true;
			micRecState.starting = false;
			setMicButtonRecording( false, '' );
			return;
		}
		if ( ! micRecState.recording || micRecState.mode !== 'recorder' ) {
			return;
		}
		micRecState.recording = false;
		setMicButtonRecording( false, '' );
		setMicButtonTranscribing( true );
		setStatus( cfg.i18n.micTranscribing || cfg.i18n.micLoading );
		if ( ! micRecState.recorder || micRecState.recorder.state === 'inactive' ) {
			setMicButtonTranscribing( false );
			stopMicTracks();
			return;
		}
		try {
			micRecState.recorder.stop();
		} catch ( e ) {
			stopMicTracks();
			setStatus( cfg.i18n.micFailed );
		}
	}

	function getWebSpeechLiveText() {
		var text = ( micRecState.finals || [] ).join( ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( micRecState.interim ) {
			text = text ? ( text + ' ' + micRecState.interim ) : micRecState.interim;
		}
		return ( text || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function wiJoinDictation( base, text ) {
		base = ( base || '' ).replace( /\s+$/, '' );
		text = ( text || '' ).trim();
		if ( ! base ) { return text; }
		if ( ! text ) { return base; }
		return base + ' ' + text;
	}
	// #A1263: the composer is the single source of truth while live dictation runs. This only
	// ever writes into it while it still holds exactly what we wrote last (lastSpeechText) — the
	// moment the host edits or clicks into the field, stopWebSpeechForFieldTakeover() (wired to
	// the composer's own focus/input listeners) stops listening first, so this function then sees
	// a mismatch and backs off instead of clobbering the edit.
	function updateWebSpeechLivePreview() {
		if ( micRecState.mode !== 'webspeech' || ! micRecState.recording ) {
			return;
		}
		var ta = $( 'wi-agent-intent' );
		if ( ! ta ) {
			var fallbackText = getWebSpeechLiveText();
			if ( fallbackText ) { setStatus( fallbackText ); }
			return;
		}
		if ( ta.value !== micRecState.lastSpeechText ) {
			// The host already took the field over by hand (normally caught by the focus/input
			// listener already) — never overwrite it with a stale recognition buffer.
			stopWebSpeechForFieldTakeover();
			return;
		}
		var text = getWebSpeechLiveText();
		if ( ! text ) { return; }
		var joined = sanitizeWhisperTranscript( wiJoinDictation( micRecState.wsBase, text ) );
		ta.value = joined;
		micRecState.lastSpeechText = joined;
		if ( 'function' === typeof autoGrowIntent ) { autoGrowIntent( ta ); }
	}

	// Shared stop mechanics for both the explicit Stop button and an automatic stop triggered by
	// the host taking the composer over by hand. Never rewrites the field on the way out — see
	// finishWebSpeech(), which now only ever confirms whatever is already there.
	function finalizeWebSpeechStop() {
		micRecState.recording = false;
		setMicButtonRecording( false, '' );
		var rec = micRecState.recognition;
		if ( ! rec ) {
			finishWebSpeech();
			return;
		}
		micRecState.wsPendingFinish = true;
		try {
			rec.stop();
		} catch ( e ) { /* ignore */ }
		window.setTimeout( function () {
			if ( micRecState.wsPendingFinish ) {
				micRecState.wsPendingFinish = false;
				micRecState.recognition = null;
				finishWebSpeech();
			}
		}, 450 );
	}

	function stopWebSpeech() {
		if ( micRecState.recordStartedAt && ( Date.now() - micRecState.recordStartedAt ) < MIC_MIN_RECORD_MS ) {
			setStatus( cfg.i18n.micStart );
			return;
		}
		finalizeWebSpeechStop();
	}

	// #A1263: "a human can only do one thing at a time" (Tobias) — the moment the host focuses or
	// types into the composer while live dictation is running, treat that as them taking over by
	// hand and stop listening immediately, before the next recognition tick can overwrite what
	// they just typed and before a later Stop press could snap the field back to an older state.
	function stopWebSpeechForFieldTakeover() {
		if ( ! micRecState.recording || micRecState.mode !== 'webspeech' ) {
			return;
		}
		finalizeWebSpeechStop();
	}

	function scheduleWebSpeechStandaloneRetry( code ) {
	}

	function startWebSpeechRecognition() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor || micRecState.mode !== 'webspeech' ) {
			return false;
		}
		var rec = new Ctor();
		micRecState.recognition = rec;
		rec.lang = webSpeechLangHint();
		rec.continuous = true;
		rec.interimResults = true;
		rec.maxAlternatives = 1;
		rec.onresult = function ( ev ) {
			var interim = '';
			var i;
			for ( i = ev.resultIndex; i < ev.results.length; i++ ) {
				if ( ev.results[ i ].isFinal ) {
					micRecState.finals.push( ev.results[ i ][ 0 ].transcript );
					// E-030 (Tobias 2026-07-31, "das wäre das sauberste Merkmal von allen"): the
					// browser's OWN confidence score for this final result — cheaper and more direct
					// than guessing from character patterns. Chrome reports a real 0–1 value here;
					// some engines report 0 for every result (a known, documented gap, not a bug in
					// this code) — 0 is therefore treated as "no signal", not as "certainly wrong",
					// so it can never wrongly flag good speech on a browser that just doesn't fill
					// this field in.
					var conf = ev.results[ i ][ 0 ].confidence;
					if ( 'number' === typeof conf && conf > 0 ) {
						micRecState.lastResultConfidence = conf;
					}
				} else if ( ev.results[ i ][ 0 ] && ev.results[ i ][ 0 ].transcript ) {
					interim += ev.results[ i ][ 0 ].transcript;
				}
			}
			micRecState.interim = interim;
			updateWebSpeechLivePreview();
		};
		rec.onerror = function ( ev ) {
			var errCode = ( ev && ev.error ) ? ev.error : '';
			if ( errCode === 'aborted' ) {
				return;
			}
			if ( errCode === 'network' || errCode === 'service-not-allowed' ) {
				micRecState.wsLastError = errCode;
				setStatus( wiMicUnavailableHint() );
				emitSttTelemetry( sttTelemetryPayload( 'error', errCode || 'webspeech_network' ) );
				markWebSpeechBlocked();
				resetMicRecState();
				return;
			}
			if ( errCode === 'no-speech' ) {
				return;
			}
			micRecState.recognition = null;
			micRecState.recording = false;
			micRecState.mode = '';
			setMicButtonRecording( false, '' );
			emitSttTelemetry( sttTelemetryPayload( 'error', errCode || 'webspeech_error' ) );
			setStatus( micErrorMessage( errCode ) );
		};
		rec.onend = function () {
			if ( micRecState.wsPendingFinish && micRecState.recognition === rec ) {
				micRecState.wsPendingFinish = false;
				micRecState.recognition = null;
				finishWebSpeech();
				return;
			}
			if ( micRecState.recording && micRecState.mode === 'webspeech' && micRecState.recognition === rec && ! micRecState.wsLastError ) {
				if ( ! micRecState.wsRestartScheduled ) {
					micRecState.wsRestartScheduled = true;
					window.setTimeout( function () {
						micRecState.wsRestartScheduled = false;
						if ( micRecState.recording && micRecState.mode === 'webspeech' && ! micRecState.wsLastError ) {
							// Restart with a FRESH recognition object: the old one already ended
							// (browser-side silence), so rec.start() on it would throw InvalidStateError
							// and leave the session dead while micRecState.recording stayed true. finals /
							// interim live on micRecState, not on the object, so nothing is lost.
							micRecState.recognition = null;
							var restartAttempts = 0;
							var doRestart = function () {
								restartAttempts++;
								if ( ! micRecState.recording || micRecState.mode !== 'webspeech' || micRecState.wsLastError ) {
									return;
								}
								if ( startWebSpeechRecognition() ) {
									return;
								}
								if ( restartAttempts < 3 ) {
									window.setTimeout( doRestart, restartAttempts === 1 ? 300 : 600 );
								} else {
									console.warn( '[wi-mic] webspeech restart failed after ' + restartAttempts + ' attempts' );
									finalizeWebSpeechStop();
								}
							};
							doRestart();
						}
					}, 200 );
				}
				return;
			}
			if ( micRecState.recording && micRecState.mode === 'webspeech' ) {
				return;
			}
			if ( micRecState.recognition === rec ) {
				finishWebSpeech();
			}
		};
		try {
			rec.start();
		} catch ( e3 ) {
			micRecState.recognition = null;
			return false;
		}
		return true;
	}

	// #A1263: no longer recomputes and rewrites the field from wsBase + finals — that used to
	// snap the composer back to an older recognition state whenever it did not exactly match what
	// the host had just typed by hand. The field already holds the right text (kept in sync tick
	// by tick via updateWebSpeechLivePreview, or left exactly as the host edited it once they took
	// it over); this only confirms/sanitizes whatever is there and updates bookkeeping.
	// E-030: applies a corrected transcript for THIS turn only — re-joins it onto wsBase (the
	// text that was already in the field before this dictation started), exactly the same join
	// rule startWebSpeech()/updateWebSpeechLivePreview() already use, so a silent Whisper
	// correction cannot clobber text typed or dictated earlier in the same field.
	// E-030 (Auftrag 2, Tobias 2026-07-31): "das Jetzt im Browser selbst — ohne die KI" — word-
	// salad has recognizable shape without any model call: (a) the browser's OWN confidence
	// score for the final result, when it reports one (the cleanest signal there is, per
	// Tobias); (b) failing that, how much sanitizeWhisperTranscript()'s noise-run stripper had
	// to remove (repeated chars/silly runs like "p p p p p" or "Lolol"). Both run locally, cost
	// nothing, call no API — they only decide WHETHER to ask (or silently re-check), never what
	// the "right" text is.
	function wiSpeechLooksUnclear( raw, cleaned ) {
		var confidence = micRecState.lastResultConfidence || 0;
		if ( confidence > 0 && confidence < 0.5 ) {
			return true;
		}
		var text = ( raw || '' ).trim();
		var clean = cleaned || ( text ? sanitizeWhisperTranscript( text ) : '' );
		return text.length >= 15 && clean.length <= Math.max( 2, Math.floor( text.length * 0.4 ) );
	}

	function wiApplyCorrectedSpeech( ta, wsBaseForTurn, text ) {
		if ( ! ta || ! text ) { return; }
		var base = ( wsBaseForTurn || '' ).replace( /\s+$/, '' );
		var joined = base ? ( base + ' ' + text ) : text;
		if ( ta.value === joined ) { return; }
		ta.value = joined;
		invalidatePlanAfterEdit();
		micRecState.lastSpeechText = ta.value;
		autoGrowIntent( ta );
		wiSyncSendBtn();
	}

	function finishWebSpeech() {
		var ta = $( 'wi-agent-intent' );
		var newSpeech = getWebSpeechLiveText();
		var fieldTakenOver = !! ( ta && ta.value !== micRecState.lastSpeechText );
		var wsBaseForTurn = micRecState.wsBase;
		var wasAutoMode = ! micLangManualCode();
		var audioCapture = wiStopAutoAudioCapture();
		micRecState.wsBase = '';
		micRecState.recognition = null;
		micRecState.finals = [];
		micRecState.interim = '';
		micRecState.recording = false;
		micRecState.mode = '';
		setMicButtonRecording( false, '' );
		if ( ta ) {
			var prevValue = ta.value;
			var cleaned = sanitizeWhisperTranscript( ta.value );
			if ( cleaned !== ta.value ) {
				ta.value = cleaned;
			}
			if ( ta.value !== prevValue ) {
				invalidatePlanAfterEdit();
			}
			micRecState.lastSpeechText = ta.value;
			autoGrowIntent( ta );
			wiSyncSendBtn();
		}
		// E-030: a host who took the field over by hand (typed/edited while still "recording",
		// same signal stopMicForFieldTakeover() uses elsewhere) gets no silent Whisper correction
		// on top of their own edit — their text already won, same rule as everywhere else in
		// this file. The audio capture is still stopped above either way (never leak the mic).
		if ( fieldTakenOver ) {
			audioCapture.then( function () { /* discard — field takeover already won */ } );
		}
		var speechAlone = ( newSpeech || '' ).trim();
		var speechAloneCleaned = speechAlone ? sanitizeWhisperTranscript( speechAlone ) : '';
		var looksUnclear = wiSpeechLooksUnclear( speechAlone, speechAloneCleaned );

		// #sprachwechsel (Tobias 2026-09-14): Im Auto-Modus zuerst die SPRACHE aus dem Text erkennen
		// (die KI findet sie auch in Kauderwelsch), sie setzen und den Text mit dem Schatten-Audio
		// korrigieren. Eine manuell gewaehlte Sprache wird NIE ueberschrieben; die Webinar-Sprache
		// bleibt aussen vor (sie ist Inhalt, nicht Erkennungs-Trigger).
		var wantsHeal = ! fieldTakenOver && wasAutoMode && looksUnclear;
		var wantsSilent = ! fieldTakenOver && ! newSpeech;
		if ( wantsHeal ) {
			setStatus( cfg.i18n.micTranscribingLongHint || cfg.i18n.micTranscribing || cfg.i18n.micLoading );
			wiDetectLanguage( speechAlone ).then( function ( lang ) {
				var currentBase = normalizeSpeechLang( nearestSpeechLang( wiHostSpeechLangGuess() ) ).split( '-' )[ 0 ];
				var healed = false;
				var name = '';
				if ( lang && lang !== currentBase ) {
					setMicLangManualCode( lang );
					healed = true;
					name = wiMicLangName( lang );
				}
				wiRunWhisperCorrection( ta, audioCapture, wsBaseForTurn, newSpeech, fieldTakenOver, healed, name );
			} );
			return;
		}
		if ( wantsSilent ) {
			setStatus( cfg.i18n.micTranscribingLongHint || cfg.i18n.micTranscribing || cfg.i18n.micLoading );
			wiRunWhisperCorrection( ta, audioCapture, wsBaseForTurn, newSpeech, fieldTakenOver, false, '' );
			return;
		}
		wiFinishWebSpeechAfterFallback( ta, newSpeech, fieldTakenOver, false );
	}

	// Korrektur-Lauf: das Schatten-Audio an Whisper, Ergebnis ins Feld. `healed`/`name` sorgen fuer
	// die Rueckmeldung, wenn die KI zuvor die Sprache gesetzt hat.
	function wiRunWhisperCorrection( ta, audioCapture, wsBaseForTurn, newSpeech, fieldTakenOver, healed, name ) {
		audioCapture.then( function ( blob ) {
			if ( ! blob || ! blob.size ) {
				wiFinishWebSpeechAfterFallback( ta, newSpeech, fieldTakenOver, false, healed, name );
				return;
			}
			transcribeBlob( blob ).then( function ( text ) {
				text = sanitizeWhisperTranscript( ( text || '' ).toString().trim() );
				var used = false;
				if ( text && ! isLikelySilenceHallucination( text ) ) {
					wiApplyCorrectedSpeech( ta, wsBaseForTurn, text );
					used = true;
				}
				wiFinishWebSpeechAfterFallback( ta, newSpeech, fieldTakenOver, used, healed, name );
			} ).catch( function () {
				wiFinishWebSpeechAfterFallback( ta, newSpeech, fieldTakenOver, false, healed, name );
			} );
		} );
	}

	// Leichte Sprach-Erkennung aus dem diktierten Text (Server -> Relay, ~10 Tokens). Faellt die
	// Antwort aus, ist der Code leer — dann bleiben wir bei der bisherigen Spracherkennung.
	function wiDetectLanguage( text ) {
		var t = ( text || '' ).trim();
		if ( ! t ) {
			return Promise.resolve( '' );
		}
		return fetch( apiUrl( '/detect-language' ), {
			method: 'POST',
			headers: { 'X-WP-Nonce': cfg.nonce, 'Accept': 'application/json', 'Content-Type': 'application/json' },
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

	// Der lesbare Name aus dem eigenen Mic-Menue ("DE — Deutsch" -> "Deutsch"), sonst der Code.
	function wiMicLangName( code ) {
		try {
			var menu = $( 'wi-agent-mic-menu' );
			if ( menu && code ) {
				var btn = menu.querySelector( '.wi-agent-mic-menu__lang[data-lang="' + String( code ).replace( /"/g, '' ) + '"]' );
				if ( btn ) {
					var txt = ( btn.textContent || '' ).trim();
					var idx = txt.indexOf( '—' );
					return ( idx !== -1 ) ? txt.slice( idx + 1 ).trim() : txt;
				}
			}
		} catch ( e ) { /* ignore */ }
		return String( code || '' ).toUpperCase();
	}

	// Shared tail of finishWebSpeech() — runs either immediately (no fallback needed) or after
	// the Whisper attempt above settles. `whisperUsed` only affects which status/telemetry line
	// is shown; the field itself was already written by wiApplyCorrectedSpeech() when it applies.
	function wiFinishWebSpeechAfterFallback( ta, newSpeech, fieldTakenOver, whisperUsed, healed, langName ) {
		var finalText = ta ? ta.value : '';
		if ( ! finalText && ! fieldTakenOver ) {
			if ( micRecState.wsLastError === 'network' || micRecState.wsLastError === 'service-not-allowed' ) {
				setStatus( wiMicUnavailableHint() );
			} else {
				setStatus( cfg.i18n.micNoSpeech );
			}
			micRecState.wsLastError = '';
			emitSttTelemetry( sttTelemetryPayload( 'empty', 'no_speech' ) );
			resetMicRecState();
			try { ta && ta.focus(); } catch ( e ) { /* ignore */ }
			return;
		}
		emitSttTelemetry( sttTelemetryPayload( whisperUsed ? 'success_corrected' : 'success', '', ( newSpeech || '' ).length ) );
		if ( healed && langName && cfg.i18n.micLangDetected ) {
			// #sprachwechsel: die KI hat die Sprechsprache erkannt und gesetzt — dem Host sagen.
			setStatus( String( cfg.i18n.micLangDetected ).replace( '%s', langName ) );
		} else if ( whisperUsed ) {
			setStatus( cfg.i18n.workflowHintPreview || '' );
		} else {
			// E-030 (Tobias 2026-07-31): "Netz dahinter" — this is the honest last resort: Auto
			// mode's silent Whisper re-check either was not available (no mic-audio capture, no
			// server key) or did not produce a better result either. Non-blocking on purpose
			// (Tobias: "nicht blockieren, wer trotzdem abschicken will") — only the status line.
			var looksUnclear = wiSpeechLooksUnclear( newSpeech, '' );
			if ( looksUnclear && cfg.i18n.micUnclearSpeech ) {
				setStatus( cfg.i18n.micUnclearSpeech );
				// E-032: the actionable OFFER next to the status line — a click opens the
				// language picker; nothing switches on its own.
				showMicLangSwitchOffer();
			} else {
				setStatus( cfg.i18n.workflowHintPreview || '' );
			}
		}
		syncWorkflowSteps();
		scheduleSaveSession();
		resetMicRecState();
		try { ta && ta.focus(); } catch ( e ) { /* ignore */ }
	}

	// E-030 (Tobias 2026-07-31): "still an Whisper und dessen Ergebnis nehmen" only works if a
	// recording of the SAME utterance still exists once Web Speech's live text turns out to be
	// word-salad — Web Speech itself only ever hands back text, never audio. So a second,
	// independent capture runs quietly alongside every dictation: its own getUserMedia()
	// stream, its own MediaRecorder, nothing shown in the UI. Two concurrent mic consumers in
	// one tab is ordinary browser behavior (this plugin's own "compare both" mode already does
	// exactly that — see startCompareWebSpeechRecognition() — so this is a proven pattern here,
	// not a new risk). The RECORDING itself costs nothing; finishWebSpeech() decides whether it
	// is ever sent to paid Whisper transcription, and does that only for Auto-mode word-salad
	// or a totally empty result — never on every turn just because a language was pinned.
	function wiStartAutoAudioCapture() {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined' ) {
			micRecState.wsAutoAudio = null;
			return;
		}
		navigator.mediaDevices.getUserMedia( { audio: true } ).then( function ( stream ) {
			// Racing the human: dictation may already have stopped (or restarted) by the time
			// permission resolves. Only keep this stream if it is still the ONE capture this
			// turn expects — anything else means it arrived too late to be useful.
			if ( micRecState.wsAutoAudio !== 'pending' ) {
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
				micRecState.wsAutoAudio = null;
				return;
			}
			rec.ondataavailable = function ( ev ) {
				if ( ev.data && ev.data.size > 0 ) { chunks.push( ev.data ); }
			};
			micRecState.wsAutoAudio = { stream: stream, recorder: rec, chunks: chunks, mime: mime || 'audio/webm' };
			try { rec.start( 250 ); } catch ( e4 ) { /* ignore — capture just stays empty */ }
		} ).catch( function () {
			// Denied / unavailable — Auto mode simply falls back to the plain "unclear" hint
			// further down, same as before this feature existed. Never blocks dictation itself.
			micRecState.wsAutoAudio = null;
		} );
	}

	// Stops the shadow capture and returns its Blob (or null). Always releases the mic stream,
	// whether the caller wants the audio or not (called from every exit path of a WS turn).
	function wiStopAutoAudioCapture() {
		var cap = micRecState.wsAutoAudio;
		micRecState.wsAutoAudio = null;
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
		micRecState.finals = [];
		micRecState.interim = '';
		micRecState.mode = 'webspeech';
		micRecState.sttProvider = 'webspeech';
		micRecState.recordStartedAt = Date.now();
		micRecState.loadMs = 0;
		micRecState.wsStandaloneRetries = 0;
		micRecState.wsPendingFinish = false;
		micRecState.wsLastError = '';
		micRecState.wsRestartScheduled = false;
		micRecState.lastResultConfidence = 0;
		micRecState.recording = true;
		// E-032: a new take starts fresh — an offer left over from the previous, unclear take
		// should not linger once the host is speaking again.
		if ( 'function' === typeof hideMicLangSwitchOffer ) { hideMicLangSwitchOffer(); }
		// #A1263: capture whatever is already in the composer (typed or dictated earlier) as the
		// base to append to — this was missing before, which is why starting a new dictation used
		// to wipe out existing text the moment the first result came in.
		var baseTa = $( 'wi-agent-intent' );
		micRecState.wsBase = baseTa ? baseTa.value : '';
		micRecState.lastSpeechText = micRecState.wsBase;
		setMicButtonRecording( true, 'mic-fast' );
		setStatus( cfg.i18n.micStart );
		// Shadow capture always runs (it costs nothing — local recording only). Whether it is
		// EVER sent to paid Whisper transcription is decided in finishWebSpeech(): only for
		// Auto-mode word-salad, or a totally empty result (Tobias's one named exception for a
		// manually pinned language too) — never on every turn just because a language was picked.
		micRecState.wsAutoAudio = 'pending';
		wiStartAutoAudioCapture();
		if ( ! startWebSpeechRecognition() ) {
			micRecState.recording = false;
			micRecState.mode = '';
			setMicButtonRecording( false, '' );
			emitSttTelemetry( sttTelemetryPayload( 'error', 'webspeech_start' ) );
			wiStopAutoAudioCapture();
			return false;
		}
		return true;
	}

	function toggleMicFast() {
		if ( micRecState.starting ) {
			return;
		}
		if ( ! getSpeechRecognitionCtor() || isWebSpeechBlocked() ) {
			setStatus( wiMicUnavailableHint() );
			return;
		}
		if ( micRecState.recording && micRecState.mode === 'compare' ) {
			return;
		}
		if ( micRecState.recording ) {
			if ( micRecState.mode === 'webspeech' ) {
				stopWebSpeech();
				return;
			}
			if ( micRecState.mode === 'recorder' && ( micRecState.sttProvider === 'webspeech' || micRecState.sttProvider === 'recorder_fallback' ) ) {
				stopMicRecord();
			}
			return;
		}
		if ( ! startWebSpeech() ) {
			startMicRecord( 'recorder_fallback' );
		}
	}

	// Two clear promises instead of one ambiguous mic button (#Axxx): "write along" only exists
	// where the browser can actually show live text — reuses the same Web Speech detection used
	// elsewhere, no fallback to the write-it-down flow here; Button B (toggleMicLocal) owns that.
	function toggleMicListenLive() {
		if ( micRecState.transcribing || micRecState.starting ) {
			return;
		}
		if ( micRecState.recording && micRecState.mode === 'webspeech' ) {
			stopWebSpeech();
			return;
		}
		if ( micRecState.recording ) {
			return;
		}
		if ( ! getSpeechRecognitionCtor() || isWebSpeechBlocked() ) {
			setStatus( wiMicUnavailableHint() );
			return;
		}
		if ( ! startWebSpeech() ) {
			setStatus( wiMicUnavailableHint() );
			return;
		}
		// Lands after startWebSpeech() so it is the last thing set this tick — startWebSpeech()
		// sets its own generic "Recording..." status first.
		setStatus( cfg.i18n.micLiveAnnounce );
	}

	// Always available — records, then writes everything down once the host stops. No attempt
	// to use live dictation here; Button A (toggleMicListenLive) owns that promise instead.
	function toggleMicLocal() {
		if ( micRecState.transcribing ) {
			return;
		}
		if ( micRecState.starting ) {
			micRecState.cancelMicStart = true;
			micRecState.starting = false;
			setMicButtonRecording( false, '' );
			return;
		}
		if ( micRecState.recording && micRecState.mode === 'compare' ) {
			return;
		}
		if ( micRecState.recording ) {
			if ( micRecState.mode === 'recorder' ) {
				stopMicRecord();
			}
			return;
		}
		// Lands before recording starts (a silent composer reads as broken) — startMicRecord()
		// keeps it visible for as long as the recording runs.
		setStatus( cfg.i18n.micWriteDownAnnounce );
		startMicRecord( 'whisper_local' );
	}

	// 2026-09-08 (Dashboard-AI-Chat-Karte ?wi_mic=1): ein gemeinsamer Mic-Start-Zweig, damit der
	// Studio-Klick und der URL-Auto-Start denselben Weg gehen (eine Wahrheit, kein Nachbau).
	// Zuerst der Consent-Guard; dann die gespeicherte bzw. die beste verfügbare Methode. Die
	// Mic-Funktionen melden Permission-/Support-Fehler selbst freundlich — hier gibt es keine
	// eigene Fehlerlogik.
	function wiStartMicDictation() {
		if ( ! hasConsentUi() ) {
			setStatus( cfg.i18n.consentRequired || cfg.i18n.error );
			scrollConsentUnlockIntoView();
			return;
		}
		// Satz 7b sagt "starte das Diktat neu" — darum faellt der Probe-Cache hier, sonst bliebe
		// eine einmal falsche Messung fuer die ganze Seitenlebensdauer stehen (Plan §5a).
		if ( window.wiVoice && 'function' === typeof window.wiVoice.reset ) {
			window.wiVoice.reset();
		}
		if ( 'record' === micMethodPreference() || ! wiMicWebSpeechUsable() ) {
			toggleMicLocal();
		} else {
			toggleMicListenLive();
		}
	}

	// Fokusmodus (2026-09-12): die Logik lebt jetzt in assets/wi-agent-shared.js
	// (window.WIAgentShared) — eine Quelle fuer Backend (Standalone + Embed) und spaeter den
	// Frontend-Agenten. Hier wird nur noch verdrahtet. Der alte Embed-Guard ist weg: der Fokus
	// funktioniert damit auch im Webinar-Reiter (iframe). Anders als frueher bleibt die
	// Fakten-Sidebar sichtbar (Paritaet zum Frontend) — ausgeblendet wird nur die Kopfzeile
	// [data-wi-focus-hide]; Escape oder der schwebende "Show sidebar"-Knopf beenden den Fokus.
	function wiInitAgentFocusMode() {
		if ( ! window.WIAgentShared || 'function' !== typeof window.WIAgentShared.focus ) {
			return;
		}
		window.WIAgentShared.focus( {
			enter: ( cfg.i18n && cfg.i18n.focusEnter ) ? cfg.i18n.focusEnter : 'Focus mode',
			exit: ( cfg.i18n && cfg.i18n.focusExit ) ? cfg.i18n.focusExit : 'Exit focus mode'
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		restoreAgentSession();
		// VERSIONS-GATE (Tobias 2026-10-15): den Versions-Banner zeigen, wenn der Relay gemeldet
		// hat, dass diese Plugin-Fassung zu alt ist. Nach dem Verlauf (setzt sich oben ein).
		wiRenderVersionBanner();
		// #task3: read this host's parked (generated, not yet approved) text pack so a build after
		// a reload can offer to reuse it instead of paying for a second generation. Fire-and-forget.
		wiFetchPendingTextsOffer();
		syncEmptyState();
		syncIdeasPanel();
		syncWorkflowSteps();
		syncStatusPill();
		syncTargetPillLabel();
		syncSessionWebinarHeading();
		syncConsentChrome();
		initMicLangMenu();
		wiWireFactsAccordion();
		syncMicLiveButtonVisibility();
		initAgentPopovers();
		initAgentHistoryUi();
		initAgentSettingsModal();
		initAgentUpload();
		initStartSources();
		wiWirePasteImageHandler();
		wiRenderAttachments();
		wiRenderRestartLink();
		wiInitEmptyChoice();
		var p = $( 'wi-agent-preview' );
		var c = $( 'wi-agent-confirm' );
		var mCompare = $( 'wi-agent-mic-compare' );
		var mMicGo = $( 'wi-agent-mic-go' );
		var consent = $( 'wi-agent-learn-consent' );
		var target = $( 'wi-agent-target' );
		var intentTa = $( 'wi-agent-intent' );
		var resetBtn = $( 'wi-agent-reset' );
		if ( intentTa ) {
			intentTa.addEventListener( 'input', function () {
				autoGrowIntent( intentTa );
				invalidatePlanAfterEdit();
				syncWorkflowSteps();
				scheduleSaveSession();
				// E2: wer den Datei-Block im Feld selbst wegloescht, hat den Anhang weggenommen.
				wiPrunePendingFiles();
				// #A1263: typing while live dictation is running means the host is taking the
				// field over by hand — stop listening now, before the next recognition tick can
				// overwrite what they just typed. No-op when dictation is not running.
				if ( 'function' === typeof stopWebSpeechForFieldTakeover ) { stopWebSpeechForFieldTakeover(); }
			} );
			// #A1263: same rule for just clicking/tabbing into the field — "a human can only do
			// one thing at a time" (Tobias): going into the text ends the dictation immediately.
			intentTa.addEventListener( 'focus', function () {
				if ( 'function' === typeof stopWebSpeechForFieldTakeover ) { stopWebSpeechForFieldTakeover(); }
			} );
			autoGrowIntent( intentTa );
			intentTa.addEventListener( 'blur', flushSaveSession );
			// Fluid chat feel: Enter sends, Shift+Enter makes a newline.
			intentTa.addEventListener( 'keydown', function ( ev ) {
				if ( 'Enter' === ev.key && ! ev.shiftKey && wiFluidChatOn() ) {
					var val = ( intentTa.value || '' ).replace( /^\s+|\s+$/g, '' );
					if ( ! val ) { return; }
					ev.preventDefault();
					doChatTurn( val );
				}
			} );
			// Visible send affordance next to Enter — the one primary action in the bar.
			intentTa.addEventListener( 'input', wiSyncSendBtn );
			wiSyncSendBtn();
			var sendBtn = $( 'wi-agent-send' );
			if ( sendBtn ) {
				sendBtn.addEventListener( 'click', function () {
					var val = ( intentTa.value || '' ).replace( /^\s+|\s+$/g, '' );
					if ( ! val ) { intentTa.focus(); return; }
					doChatTurn( val );
				} );
			}
		}
		window.addEventListener( 'beforeunload', flushSaveSessionOnExit );
		window.addEventListener( 'pagehide', flushSaveSessionOnExit );
		if ( p ) {
			p.addEventListener( 'click', doPreview );
		}
		if ( c ) {
			c.addEventListener( 'click', doApply );
		}
		if ( mCompare ) {
			mCompare.addEventListener( 'click', toggleMicCompare );
		}
		// E-030 rebuild: the ONE mic icon starts dictation immediately with the saved method.
		// The method is the host's explicit pick from the caret dropdown; the only runtime
		// override is that a browser without live Web Speech falls back to record-then-transcribe
		// (the same promise the greyed-out "Web Speech" row in the dropdown makes).
		if ( mMicGo ) {
			mMicGo.addEventListener( 'click', function () {
				if ( wiVersionBlocking ) { return; } // gesperrt: erst verbinden
				// Eine Wahrheit: derselbe Zweig wie der URL-Auto-Start (?wi_mic=1).
				wiStartMicDictation();
			} );
		}
		var useWs = $( 'wi-agent-stt-use-webspeech' );
		var useWh = $( 'wi-agent-stt-use-whisper' );
		if ( useWs ) {
			useWs.addEventListener( 'click', function () {
				var el = compareOutEl( 'webspeech' );
				if ( el && el.textContent ) {
					fillIntentAndPreview( el.textContent );
				}
			} );
		}
		if ( useWh ) {
			useWh.addEventListener( 'click', function () {
				var el = compareOutEl( 'whisper' );
				if ( el && el.textContent ) {
					fillIntentAndPreview( el.textContent );
				}
			} );
		}
		if ( resetBtn ) {
			resetBtn.addEventListener( 'click', resetAgentSession );
		}
		if ( target ) {
			var onAgentTargetChange = function () {
				var choiceBlock = $( 'wi-agent-choice' );
				var wasAwaitingChoice = !! ( choiceBlock && ! choiceBlock.hidden );
				syncSessionDraftFromTarget();
				syncIntentPlaceholder();
				syncTargetPillLabel();
				// W1b: switching the campaign switches the shared thread; re-seed the facts
				// afterwards, because loading the thread replaces the panel.
				wiSwitchSessionForTarget();
				wiSeedFactsFromWebinar();
				closeAgentPopover();
				scheduleSaveSession();
				if ( wasAwaitingChoice && target.value ) {
					// #A1305 "Improve an existing one" → pick a webinar → decision made.
					wiLockTargetPill();
				}
				wiSyncEmptyChoice();
			};
			// #target-select2 (Tobias 2026-09-13): the target is a select2 widget. select2 sets the
			// value through jQuery (.val().trigger('change')) — a NATIVE 'change' listener never
			// fires for that. Measured on staging: picking an existing webinar set the <select>
			// value, but the facts panel stayed "Nothing collected yet" and the pill stayed
			// "Create new" — the whole change handler was skipped. Bind through jQuery so the pick
			// really takes effect. Programmatic setAgentTargetValue() triggers 'change.select2'
			// (namespaced), which still does NOT run this handler — no recursion.
			if ( window.jQuery ) {
				window.jQuery( target ).on( 'change', onAgentTargetChange );
			} else {
				target.addEventListener( 'change', onAgentTargetChange );
			}
			loadWebinarOptions().then( function () {
				var saved = peekSavedAgentSession();
				if ( saved && saved.targetId ) {
					setAgentTargetValue( saved.targetId );
				}
				ensureAgentTargetSelect2();
				syncTargetPillLabel();
				syncSessionWebinarHeading();
				// Phase 3: ?wi_start=<id> gewinnt über die gespeicherte Session-Auswahl — der Host
				// hat bewusst „im Studio fertig bauen" für genau diese Kampagne geklickt.
				wiSeedStartWebinarFromUrl();
				syncTargetPillLabel();
				// W1b (2026-09-11): a restored target the host picked himself (not a campaign
				// this chat created) also means "working on this campaign" — join its shared
				// thread fe<id>, so Studio and mini-agent are one conversation. A campaign
				// created by this very chat keeps its own thread (new-webinar flow).
				var wiRestoredForTarget = peekSavedAgentSession();
				var wiTargetCreatedHere = ! ! ( wiRestoredForTarget && wiRestoredForTarget.sessionDraft && wiRestoredForTarget.sessionDraft.applied );
				if ( ! wiUrlStartsNewWebinar && selectedWebinarId() > 0 && ! wiTargetCreatedHere ) {
					wiSwitchSessionForTarget();
				}
				wiSeedFactsFromWebinar();
				wiSyncEmptyChoice();
			} ).catch( function () {
				syncTargetPillLabel();
			} );
		}
		// Phase 4: ?wi_idea=... prefill runs AFTER the intent listeners and after
		// restoreAgentSession(), so the host's one-sentence idea wins over any restored draft.
		var wiSeedLanded = wiSeedFirstIdeaFromUrl();
		// #Uebergabe (Stueck 7, 2026-11-21): der Studio-Knopf des Mini-Agenten reist mit
		// ?wi_task=<schluessel>. Er wird hier eingeloest, NACH dem Session-Restore und nach dem
		// wi_start-Seed, damit der Text im Feld landet und genau einmal rausgeht. Kommt nichts
		// zurueck (abgelaufen, benutzt, fremder Benutzer), steht eine Zeile und es wird nicht
		// gesendet.
		wiSeedTaskFromUrl();
		// 2026-09-08 (dashboard AI-chat card): with ?wi_idea_send=1, start the conversation once
		// the async session restore and the fluid-chat init have settled. The server restore
		// (restoreAgentSessionFromServerIfEmpty) runs async and would overwrite the thread if it
		// landed after an early send — so we poll (every 250 ms, max ~5 s) until nothing is
		// pending and the chat is ready. We send the CURRENT composer text (the host may have
		// edited the prefill), never a remembered snapshot. If we run out of time or something
		// stays busy, we don't send — the prefill stays editable and the host sends himself.
		// The flag is cleared in every branch so the idea is never sent twice on this load.
		// The card also forces a fresh session first (wiUrlStartsNewWebinar) so the idea starts a new webinar.
		if ( wiSeedLanded && wiAutoSendIdea ) {
			var tries = 0;
			var attemptAutoSend = function () {
				tries++;
				if ( ! wiSessionRestorePending && wiFluidChatOn() && ! wiAgentBusy() ) {
					var ta = $( 'wi-agent-intent' );
					var idea = ( ta && ta.value || '' ).replace( /^\s+|\s+$/g, '' );
					wiAutoSendIdea = false;
					if ( idea ) {
						// Same send path as Enter / the send arrow — nothing rebuilt.
						doChatTurn( idea );
					}
					return;
				}
				if ( tries < 20 ) {
					setTimeout( attemptAutoSend, 250 );
				} else {
					wiAutoSendIdea = false;
				}
			};
			attemptAutoSend();
		}
		// §9 Schritt 1 (Tobias 2026-11-13): kam diese Seite durch einen abgelaufenen Nonce
		// hierher, geht die gemerkte Frage jetzt raus, sobald Verlauf und Chat bereit sind.
		wiResumeTurnIfRemembered();
		// OPTIN-35 (Tobias 2026-11-14): die vierte Frage hat ein Neuladen ueberlebt. Ist die
		// Adresse inzwischen bestaetigt, geht sie jetzt raus; sonst steht die Zeile ueber der
		// Karte und sagt, was noch fehlt.
		wiResumeHeldTurn();
		// ?wi_mic=1 (2026-09-08, Dashboard-AI-Chat-Karte): startet die Spracherkennung einmal,
		// sobald Session-Restore und Fluid-Chat bereit sind. Der Parameter wird unabhängig von
		// ?wi_idea=... gelesen; mit wi_idea_send schließt er sich aus (Send hat Priorität). Der
		// Start ruft nur denselben Studio-Zweig (wiStartMicDictation) — Fehler behandeln die
		// Mic-Funktionen selbst. Das Flag wird in jedem Zweig geleert, nie doppelt gestartet.
		var wiStartMicFromUrl = false;
		try {
			wiStartMicFromUrl = ( new URLSearchParams( window.location.search ).get( 'wi_mic' ) === '1' );
		} catch ( eMicUrl ) {
			wiStartMicFromUrl = false;
		}
		if ( wiStartMicFromUrl && ! wiAutoSendIdea ) {
			var micTries = 0;
			var attemptMicStart = function () {
				micTries++;
				if ( ! wiSessionRestorePending && wiFluidChatOn() && ! wiAgentBusy() ) {
					wiStartMicFromUrl = false;
					wiStartMicDictation();
					return;
				}
				if ( micTries < 20 ) {
					setTimeout( attemptMicStart, 250 );
				} else {
					wiStartMicFromUrl = false;
				}
			};
			attemptMicStart();
		}
		// 2f (Tobias 2026-11-20): der Klick in der Mail kann in einem zweiten Tab gelandet sein.
		// Dann uebernimmt der Tab mit der gemerkten Frage, oder dieser Tab holt sie aus dem
		// Turn-Log. Ohne gemerkte vierte Frage tut der Aufruf nichts.
		wiHeldBridgeMaybeClaim();
		markAgentReturnFromCheckout();
		maybeWelcomePlusReturn();
		pollPlusAfterCheckout();
		// #A-79MB (2026-07-31): do NOT preload the local Whisper model here. It downloaded
		// ~76 MB (encoder+decoder .onnx + wasm runtime) from jsdelivr/huggingface on every
		// fresh page open, for every host — including the majority whose browser shows the
		// live Web Speech button instead and never touches this fallback at all (see
		// syncMicLiveButtonVisibility()). loadBrowserWhisper() is already called from the
		// actual mic-record start paths (startMicRecord(), compare mode), so it now loads
		// only on first genuine use, same as the intended "click mic -> then it loads" flow.
		if ( consent ) {
			consent.addEventListener( 'change', function () {
				var accept = !! consent.checked;
				api( '/consent', 'POST', { accept: accept } ).then( function () {
					syncConsentLock();
					if ( accept ) {
						initConsentPopoverSlot();
					}
					setStatus( accept ? '' : ( cfg.i18n.consentLocked || cfg.i18n.consentRequired || '' ) );
					scheduleAgentViewportLayout();
				} ).catch( function ( err ) {
					consent.checked = ! accept;
					syncConsentLock();
					setStatus( ( err && err.message ) ? err.message : wiFriendlyFailure( err ) );
				} );
			} );
			syncConsentLock();
		}
		initAgentViewportLayout();
		// P3.12/13/15 + mobile drawer init.
		wiBindQuoteSelection();
		wiInitFactsDrawer();
		wiLoadPreflightTasks();
		// C8 — re-check readiness tasks without a reload when the host comes back from fixing
		// something in another tab (e.g. installing SureMail), for every preflight item.
		document.addEventListener( 'visibilitychange', function () {
			if ( 'visible' === document.visibilityState ) { wiMaybeRefreshPreflightTasks(); }
		} );
		window.addEventListener( 'focus', wiMaybeRefreshPreflightTasks );
		// Plan 39 (Tobias 2026-11-17): die Karte deckt sich beim Aufbau NICHT mehr von selbst auf.
		// Der Server sagt mit cfg.connectCardOpen, ob der Opt-in der naechste Schritt ist (dieselbe
		// Funktion wie das `hidden` am Slot). Vorher stand hier ein eigener Zweig fuer 'none', und
		// auf einer frischen Seite war das Feld offen, bevor der Host eine Antwort bekommen hatte.
		// Im Zustand 'pending' gehoert sie weiterhin offen hin: dort ist sie die Flaeche mit
		// "Erneut senden". Die vierte Frage deckt sie ueber wiShowFreeHold() auf.
		if ( cfg.connectCardOpen ) {
			wiPlaceConnectNote();
		}
		wiConnectPollWire();
		wiStartConnectPoll();
		// B2 (Tobias 2026-11-16): die Verbinden-Karte sendet im Assistenten per fetch, damit
		// Verlauf und gemerkte vierte Frage stehen bleiben. Einmal gebunden, nicht je Aufbau.
		wiWireConnectCard();
		wiInitAgentFocusMode();
	} );
} )();
