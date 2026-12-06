/**
 * WI Prompter — frontend JS.
 *
 * HARTER FEHLER-FIX (2026-07-30): Dieses Skript lag vorher als Inline-<script> im
 * Shortcode-Rueckgabewert. Das lief durch die `the_content`-Filterkette (u. a.
 * wptexturize/convert_chars), die nackte "&&" in "&#038;&#038;" umwandelte — ein
 * kompletter JS-Syntaxfehler, der JEDEN Klick-Handler auf der Seite verhindert hat
 * (bestaetigt per `node --check` auf dem tatsaechlich ausgelieferten HTML). Ab jetzt:
 * eigene, per wp_enqueue_script() geladene Datei — Content-Filter fassen das nie an.
 */
(function () {
	'use strict';

	var cfg = window.wiPrompterConfig || {};
	var ajaxUrl = cfg.ajaxUrl || '';
	var nonce = cfg.nonce || '';
	// Eine frische Pruefnummer holen, ohne die Seite neu zu laden (Tobias 13.08.2026). Alle
	// Aufrufe lesen dieselbe Variable `nonce` oben, darum heilt ein Erfolg hier nicht nur den
	// gerade gescheiterten Zug, sondern auch Oberflaechensprache, Uebergabe und alles Weitere
	// — die haengen an derselben Nummer und waeren sonst ebenso tot.
	// Die Gegenstelle verlangt bewusst KEINE Pruefnummer (sie waere ja die abgelaufene) und
	// steht hinter derselben Bremse wie die Sprachdateien; sie gibt nur heraus, was jeder
	// Seitenaufruf ohnehin offen im Quelltext mitliefert.
	function wipRefreshNonce() {
		return fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: 'action=wi_prompter_nonce'
		} ).then( function ( r ) { return r.json(); } ).then( function ( d ) {
			if ( d && d.success && d.data && d.data.nonce ) {
				nonce = d.data.nonce;
				return true;
			}
			return false;
		} ).catch( function () { return false; } );
	}
	var i18n = cfg.i18n || {};
	var langLabels = cfg.langLabels || {};
	// VV-LOK (2026-09-08): Anzeige-Format je Feld (eine Quelle im Plugin, wi_agent_fact_display_map).
	var factDisplay = cfg.factDisplay || {};
	// Enum-Werte (Kanal, Format, Rolle) in Worten statt als Rohschluessel: 'list' heisst
	// "E-Mail-Liste". Quelle ist die Registry im Plugin, mituebersetzt im uistrings-Endpunkt.
	var factValues = cfg.factValues || {};

	// NACHTRAG, AUF test.saleswonder.biz GEMESSEN (2026-12-02): Cloudflare Rocket Loader
	// schrieb das Daten-Skript `var wiPrompterConfig = {...}` auf einen fremden Typ und fuehrte
	// es ERST NACH dieser Datei aus. Beim Start standen hier also leere ajaxUrl und leere nonce:
	// jeder Klick ging an die Seite selbst, kam als HTML zurueck, und der Chat schwieg ohne
	// Fehlermeldung. Der Server markiert die Daten-Skripte jetzt (class-frontend-scripts.php);
	// diese Zeilen heilen zusaetzlich jede Seite, auf der ein Optimierer das trotzdem tut.
	function wipAdoptLateConfig() {
		var late = window.wiPrompterConfig;
		if ( ! late || 'object' !== typeof late ) { return; }
		if ( ! ajaxUrl && late.ajaxUrl ) { ajaxUrl = late.ajaxUrl; }
		if ( ! nonce && late.nonce ) { nonce = late.nonce; }
		if ( ( ! i18n || ! Object.keys( i18n ).length ) && late.i18n ) { i18n = late.i18n; }
		if ( ( ! factDisplay || ! Object.keys( factDisplay ).length ) && late.factDisplay ) { factDisplay = late.factDisplay; }
		if ( ( ! factValues || ! Object.keys( factValues ).length ) && late.factValues ) { factValues = late.factValues; }
	}
	document.addEventListener( 'DOMContentLoaded', wipAdoptLateConfig );
	window.addEventListener( 'load', wipAdoptLateConfig );
	window.setTimeout( wipAdoptLateConfig, 0 );

	var chatLog = document.getElementById( 'wip_chat_log' );
	var chatInput = document.getElementById( 'wip_chat_input' );
	var chatSend = document.getElementById( 'wip_chat_send' );
	var langSelect = document.getElementById( 'wip_language' );
	if ( ! chatLog || ! chatInput || ! chatSend || ! langSelect ) {
		return;
	}

	// =========================================================================================
	// DIE EINE STELLE, DIE DIE SPRACHE DER FERTIGEN TEXTE LIEST (Tobias 2026-10-01).
	//
	// Befund am lebenden Beispiel: die Faktenleiste zeigte „LANGUAGE (RECOGNISED FROM YOUR TEXT):
	// English" mit Haekchen, und der Bau bekam trotzdem „de" — das Auswahlfeld #wip_language
	// startet auf dieser Seite immer auf Englisch (der Seitencache darf nichts Besucher-Eigenes
	// ausliefern), aber jede Erzeugung schickte `langSelect.value` mit, WAEHREND die Fakten in
	// facts.language etwas anderes trugen. Das Feld und die Fakten konnten also auseinanderlaufen,
	// und wenn sie es taten, gewann stillschweigend das Feld: ein spanisches Webinar bekam
	// englische Texte, waehrend die Zeile daneben Spanisch behauptete.
	//
	// Ab hier liest NUR noch diese Funktion die Sprache. Reihenfolge, bewusst:
	//   1. facts.language — was der Host selbst gesagt hat oder was erkannt wurde. Das ist die
	//      Wahrheit der Zeile UND die Sprache der Texte; solange sie steht, hat sie Vorrang.
	//      LAUFZEIT-SICHER: `facts`, `langLabels` und `langSelect` sind an dieser Stelle noch
	//      nicht zugewiesen (`var` ist gehoisted, der Wert kommt erst weiter unten). Die einzige
	//      Aufrufstelle liegt in wipVarsReady() — die laeuft NACH dem Aufbau, dort stehen sie.
	//   2. das Auswahlfeld — der Rueckfall, wenn die Fakten (noch) nichts tragen.
	//   3. die Browsersprache — nur wenn beides leer ist, damit ein nie entschiedenes Gespraech
	//      nicht englisch wird, bloss weil das Feld so gerendert wurde.
	//   4. 'en' — der ehrliche Grundzustand dieser Seite, wie ueberall sonst.
	// Immer die KURZFORM: facts.language und der Wert des Feldes sind beide 2-buchstabig.
	function wipContentLanguage() {
		function known( code ) {
			return code && Object.prototype.hasOwnProperty.call( langLabels, code ) ? code : '';
		}
		var fromFacts = known( facts && facts.language ? String( facts.language ).toLowerCase().split( /[^a-z]/ )[ 0 ] : '' );
		if ( fromFacts ) { return fromFacts; }
		var fromSelect = known( String( langSelect.value || '' ).toLowerCase() );
		if ( fromSelect ) { return fromSelect; }
		var fromBrowser = known( ( navigator.language || '' ).toLowerCase().split( '-' )[ 0 ] );
		if ( fromBrowser ) { return fromBrowser; }
		return 'en';
	}

	// ALLES IN DEN CHAT (Tobias 2026-09-09): die generierten Texte + Pills + Bewertung + Gold
	// ("#wip_generate") lagen bisher UNTER dem Composer ("2 cm Raum unter dem Eingabefeld").
	// Der ganze Block wandert als gefuehrte Nachrichten OBEN in den Chatverlauf — schrittweise,
	// nachfragbar, im selben Scroll-Bereich wie das Gespraech. Der Move passiert einmal beim
	// Laden, noch bevor der Block je sichtbar war (er startet mit display:none -> kein Flackern).
	// Alle Unter-Elemente behalten ihre IDs, alle Listener (getElementById) funktionieren weiter.
	var wipGenerateEl = document.getElementById( 'wip_generate' );
	if ( wipGenerateEl && chatLog ) {
		chatLog.appendChild( wipGenerateEl );
		chatLog.classList.add( 'wip-chat-log--flows' );
	}
	// Alle neuen Chat-Zeilen (Bubbles, Denk-Zeile, Antwort-Knoepfe, Ask-Formular) landen VOR
	// dem Sammel-Block — also am aktuellen ENDE des Verlaufs. Ein gefuehrter Schritt, der
	// sichtbar wird, wird ebenfalls dorthin entlassen (wipReleaseStep), sodass neue Zeilen
	// immer UNTER ihm landen und der Verlauf strikt chronologisch bleibt.
	function wipChatInsert( node ) {
		// CHRONOLOGIE: vor JEDER neuen Chat-Zeile einen inzwischen sichtbar gewordenen
		// gefuehrten Schritt zuerst an das aktuelle Ende entlassen — so landet die neue Zeile
		// garantiert darunter. Beim Wiederherstellen haelt sich das heraus (wipRestoring) —
		// dort setzt wipReleaseRestoredFlow() die Schritte an ihre gespeicherte Stelle.
		if ( ! wipRestoring ) { wipReleaseVisibleSteps(); }
		if ( wipGenerateEl && wipGenerateEl.parentNode === chatLog ) {
			chatLog.insertBefore( node, wipGenerateEl );
		} else {
			chatLog.appendChild( node );
		}
	}
	// CHRONOLOGIE (Tobias 2026-09-11): #wip_generate ist nur noch der Sammel-Block der NOCH
	// NICHT gezeigten gefuehrten Schritte (Gold, Bonus, Uebergabe, E-Mail-Zeile, Congrats)
	// plus der drei Hidden-Felder. Sobald ein Schritt sichtbar wird, wird GENAU ER an die
	// aktuelle Stelle des Verlaufs entlassen (vor #wip_generate) — so steht jeder Schritt an
	// seiner zeitlichen Stelle und jede neue Chat-Zeile landet darunter. Vorher blieb der
	// ganze Block unten stehen und das Gespraech wuchs darueber (Tobias musste zweimal
	// scrollen und der Verlauf war nicht chronologisch).
	// ACHTUNG (PRUEFER-HINWEIS 2026-09-11): 'wip_bonus', 'wip_handoff' und 'wip_congrats'
	// werden derzeit nie ueber wipReleaseStep() sichtbar entlassen (Bonus/Uebergabe laufen im
	// Chat, Congrats bleibt verborgen). Sie bleiben bewusst in der Liste — der Mechanismus
	// deckt sie ab, sobald einer dieser Bloecke wieder eingeblendet wird. Nicht entfernen.
	//
	// ┌─ NAMENSKOLLISION, HART DOKUMENTIERT (Naht 2, 2026-10-07) ────────────────────────┐
	// │ 'FLOW' hat hier ZWEI voellig verschiedene Bedeutungen. Nicht verwechseln:        │
	// │                                                                                  │
	// │ (1) DIESE Mechanik — die CHRONOLOGIE der gefuehrten DOM-SCHRITTE.                │
	// │     Traeger: WIP_FLOW_STEP_IDS, wipFlowMarks, wipIsFlowBlock, die Klasse          │
	// │     '.wip-flow-step' und das Feld 'flowMarks' (in wipSaveSession).               │
	// │     Zweck: beim Neuladen findet ein gefuehrter Block (Gold/Bonus/Uebergabe)       │
	// │     seine Stelle im Verlauf wieder. Sie wird AKTIV gelesen und geschrieben        │
	// │     (Z. 178/188/1948) — NICHT anfassen, sie wird gebraucht.                       │
	// │                                                                                  │
	// │ (2) DIE STRECKE aus dem Relay (Naht 2) — Traeger: wipFlow, wipOberflaeche,        │
	// │     der Merker '.wip-flow-hint' und die Funktionen wipAdoptFlow/wipApply-         │
	// │     Oberflaeche/wipFlowHintText. Zweck: WELCHER FUNNEL-SCHRITT gerade dran ist    │
	// │     (thema/zielgruppe/kanal). Das ist die Kilometerstand-Anzeige.                 │
	// │                                                                                  │
	// │ Merksatz: '.wip-flow-step' = gefuehrter Bau-Block (alt).                          │
	// │           '.wip-flow-hint' = Funnel-Position (neu).                               │
	// │           'flowMarks' = Chronologie (alt). 'flow.jetzt' = Position (neu).         │
	// └──────────────────────────────────────────────────────────────────────────────────┘
	var WIP_FLOW_STEP_IDS = [ 'wip_gold', 'wip_bonus', 'wip_handoff', 'wip_email_row', 'wip_congrats' ];
	// Je entlassenem Schritt { id, at } bzw. { text:true, at }: at = Anzahl der ECHTEN
	// Gespraechs-Zuege in dem Moment (wipHistoryTurnCount()) — dieselbe Zaehlung, mit der der
	// Restore die Zuege nummeriert (data-wip-turn). Der Restore findet damit dieselbe Stelle
	// wieder (siehe wipReleaseRestoredFlow()).
	var wipFlowMarks = [];
	function wipIsFlowBlock( el ) {
		return !! el && ( el === wipGenerateEl || ( el.classList && el.classList.contains( 'wip-flow-step' ) ) );
	}
	// Sichtbar im Sinne des Verlaufs: kein hidden-Attribut, kein display:none — auch nicht
	// ueber einen verborgenen Vorfahren bis zum Chat-Log. So wird ein Schritt NICHT entlassen,
	// solange #wip_generate als Ganzes zu ist (sonst wuerde er durch den Move sichtbar).
	function wipStepVisible( el ) {
		var n = el;
		while ( n && 1 === n.nodeType ) {
			if ( n.hidden ) { return false; }
			if ( 'none' === window.getComputedStyle( n ).display ) { return false; }
			if ( n === chatLog ) { return true; }
			n = n.parentNode;
		}
		return false;
	}
	// Anzahl der ECHTEN Gespraechs-Zuege im Verlauf — genau die, die der Restore zaehlt und mit
	// data-wip-turn nummeriert (role UND content vorhanden). Ein Zug ohne Inhalt (leerer
	// Assistant-`say`) steht in history, aber nicht im Verlauf; er darf den Anker nicht
	// verschieben (PRUEFER-BEFUND 2026-09-11).
	function wipHistoryTurnCount() {
		if ( ! Array.isArray( history ) ) { return 0; }
		var n = 0;
		for ( var i = 0; i < history.length; i++ ) {
			var t = history[ i ];
			if ( t && t.role && t.content ) { n++; }
		}
		return n;
	}
	// Einen gefuehrten Schritt an die AKTUELLE Stelle des Verlaufs entlassen (idempotent).
	// Bewusst direkt vor #wip_generate eingefuegt (nicht ueber wipChatInsert) — sonst liefe die
	// wipChatInsert-Vorpruefung in sich selbst.
	function wipReleaseStep( el ) {
		if ( ! el || el.parentNode === chatLog ) { return; }
		if ( ! wipStepVisible( el ) ) { return; }
		if ( wipGenerateEl && wipGenerateEl.parentNode === chatLog ) {
			chatLog.insertBefore( el, wipGenerateEl );
		} else {
			chatLog.appendChild( el );
		}
		el.classList.add( 'wip-flow-step' );
		var at = wipHistoryTurnCount();
		for ( var i = 0; i < wipFlowMarks.length; i++ ) {
			if ( wipFlowMarks[ i ].id === el.id ) { return; }
		}
		wipFlowMarks.push( { id: el.id, at: at } );
	}
	// Alle bekannten Schritte pruefen — in der Reihenfolge, in der sie im Ablauf erscheinen.
	function wipReleaseVisibleSteps() {
		for ( var i = 0; i < WIP_FLOW_STEP_IDS.length; i++ ) {
			var el = document.getElementById( WIP_FLOW_STEP_IDS[ i ] );
			if ( el ) { wipReleaseStep( el ); }
		}
	}
	// Der erzeugte Text ist ebenfalls eine zeitliche Marke (er stand live VOR dem Gold). Es
	// gibt in der Sitzung nur EINEN wiederhergestellten Text, deshalb hoechstens eine
	// Text-Marke: eine neue ersetzt die alte an ihrer Stelle im Ablauf.
	function wipRecordTextEvent() {
		if ( wipRestoring ) { return; }
		for ( var i = 0; i < wipFlowMarks.length; i++ ) {
			if ( wipFlowMarks[ i ].text ) { wipFlowMarks.splice( i, 1 ); break; }
		}
		wipFlowMarks.push( { text: true, at: wipHistoryTurnCount() } );
	}
	// Anzahl der ECHTEN Chat-Zeilen (Bubbles, Options, Ask) OHNE den Generate-Block ganz unten.
	// Der Schritt-zurueck-Abzug zaehlt/trimmt nur diese — der Generate-Block darf nie mitgezaehlt
	// oder entfernt werden (PRUEFER-ROT 2, 2026-09-09).
	function wipChatRowCount() {
		var n = 0;
		for ( var i = 0; i < chatLog.children.length; i++ ) {
			// Entlassene Schritte (wip-flow-step) zaehlen nicht als Chat-Zeile: der
			// Schritt-zurueck-Abzug darf sie nie trimmen und die Zaehlung nicht verschieben.
			if ( wipIsFlowBlock( chatLog.children[ i ] ) ) { continue; }
			n++;
		}
		return n;
	}
	// Letzte SICHTBARE Chat-Zeile (fuer Mobile-Scroll). Ueberspringt den Generate-Block — der
	// steht ganz unten und ist in der Faktenphase display:none; lastElementChild waere sonst
	// immer er und der Mobile-Auto-Scroll liefe ins Leere (PRUEFER-GELB 1, 2026-09-09).
	function wipLastChatRow() {
		for ( var i = chatLog.children.length - 1; i >= 0; i-- ) {
			var c = chatLog.children[ i ];
			if ( c === wipGenerateEl ) { continue; }
			if ( c.offsetHeight > 0 ) { return c; }
		}
		return null;
	}

	// CHAT MAXIMAL (Tobias 2026-09-09): der Chat-Verlauf soll die linke Spalte voll bis zum
	// Composer ausfuellen. Das uebernimmt jetzt reines CSS (flex:1 1 auto auf .wip-chat-log) —
	// die fruehere JS-Nachmessung (wipSizeChatLog) liess den "58px toten Raum" stehen und
	// loeste die ResizeObserver-Schleife aus. wipSizeChatLog unten stellt nur noch die
	// Scroll-Position wieder her.
	var wipMainEl = chatLog.parentElement;

	// ENDE-VERANKERUNG (Tobias 2026-09-08): Beim Fenster-ziehe (groesser/kleiner) sprang der
	// Verlauf an den Anfang, statt an der letzten Nachricht stehen zu bleiben. Ursache: je nach
	// Breite scrollt mal der Verlauf selbst (Desk, feste Hoehe), mal die ganze Seite (mobil,
	// height:auto) — ein Resize ueber diese Grenze hinweg erzeugte eine frische Scroll-Position
	// = Anfang. wipChatPinned merkt sich, ob der Gastgeber am Ende war (Scroll-Position nah am
	// unteren Rand); wipSizeChatLog stellt das danach wieder her. Wer bewusst nach oben
	// gescrollt hat, um fruehere Nachrichten zu lesen, wird nicht zum Ende gerissen.
	var wipChatPinned = true;
	function wipPinnedAtChatEnd() {
		if ( ! chatLog ) { return true; }
		// Mobil/gestapelt: der Verlauf selbst hat keinen Scroll (height:auto), die Seite
		// scrollt. "Am Ende" heisst dann: die letzte Nachricht ist im unteren Bereich sichtbar.
		var shellEl = wipMainEl ? wipMainEl.parentElement : null;
		if ( shellEl && 'column' === window.getComputedStyle( shellEl ).flexDirection ) {
			var lastRow = wipLastChatRow();
			if ( ! lastRow ) { return true; }
			var rect = lastRow.getBoundingClientRect();
			return rect.bottom <= window.innerHeight + 60;
		}
		return chatLog.scrollTop + chatLog.clientHeight >= chatLog.scrollHeight - 24;
	}
	function wipPinChatToEnd() {
		if ( ! wipChatPinned || ! chatLog ) { return; }
		// Erst im naechsten Frame anwenden, damit das Layout nach der neuen Hoehe steht.
		window.requestAnimationFrame( function () {
			if ( ! wipChatPinned || ! chatLog ) { return; }
			var shellEl = wipMainEl ? wipMainEl.parentElement : null;
			if ( shellEl && 'column' === window.getComputedStyle( shellEl ).flexDirection ) {
				var lastRow = wipLastChatRow();
				if ( lastRow ) {
					lastRow.scrollIntoView( { block: 'end' } );
				}
				wipSyncJumpEnd();
				return;
			}
			chatLog.scrollTop = chatLog.scrollHeight;
			wipSyncJumpEnd();
		} );
	}
	if ( chatLog ) {
		chatLog.addEventListener( 'scroll', function () {
			wipChatPinned = wipPinnedAtChatEnd();
			wipSyncJumpEnd();
		}, { passive: true } );
	}
	// Mobil scrollt die SEITE, nicht der Verlauf — dort melden nur window-scroll-Events, ob
	// die letzte Nachricht noch unten im Blick ist (und ob der Gastgeber am Ende bleiben will).
	window.addEventListener( 'scroll', function () {
		if ( wipMainEl ) {
			var shellEl = wipMainEl.parentElement;
			if ( shellEl && 'column' === window.getComputedStyle( shellEl ).flexDirection ) {
				wipChatPinned = wipPinnedAtChatEnd();
			}
		}
		// Erst NACH dem Aktualisieren der Endstellung ausrichten — sonst zeichnet der Pfeil
		// den vorigen Stand (gemessen 13.09.: er blieb beim Hochscrollen aus, weil hier die
		// Reihenfolge vertauscht war).
		wipSyncJumpEnd();
	}, { passive: true } );
	// FOKUSMODUS-MOBIL (Pruefer-Fund F2, 2026-09-12): in der festen App-Flaeche ist .wip-main
	// der Scroller (html/body sind per overflow gesperrt) — weder das window- noch das
	// chat-log-Ereignis feuert dort. Ohne diesen Zuhoerer blieb wipChatPinned auf true stehen,
	// und jede neue Nachricht riss den Host ueber den ResizeObserver ans Ende, obwohl er
	// bewusst hochgescrollt hatte ("nicht zum Ende reissen" war so kaputt). Der Zuhoerer
	// haengt am echten Scroller und deckt damit ALLE Modi ab (mobil Fokus, Desktop, Seite).
	if ( wipMainEl ) {
		wipMainEl.addEventListener( 'scroll', function () {
			wipChatPinned = wipPinnedAtChatEnd();
			wipSyncJumpEnd();
		}, { passive: true } );
	}

	// SPRUNG-NACH-UNTEN-PFEIL (Tobias 2026-09-12, Punkt 9): Der Pfeil erscheint, sobald der
	// Host NICHT am Ende ist — hochgescrollt oder automatisch nach oben gerissen. Er nutzt
	// damit dieselbe Zustandsgroesse, die schon "nicht zum Ende reissen" steuert (F2-Fix),
	// und wird an genau den Scrollwegen aktualisiert, die diese Groesse pflegen:
	// .wip-main (Fokus), chat-log (Desktop) und window (Nicht-Fokus mobil).
	var jumpEndBtn = document.getElementById( 'wip_jump_end' );
	function wipSyncJumpEnd() {
		if ( ! jumpEndBtn ) { return; }
		var doorRow = document.getElementById( 'wip_door_row' );
		var onDoorRow = ! ! ( doorRow && ! doorRow.hidden );
		jumpEndBtn.classList.toggle( 'is-on', ! onDoorRow && ! wipChatPinned );
	}
	function wipJumpToEnd() {
		wipChatPinned = true;
		// DIREKT am echten Scroller ans Ende — bewusst NICHT ueber wipPinChatToEnd(): das holt
		// nur "die letzte Zeile" ins Bild, und deren Bestimmung (wipLastChatRow) kann bei
		// Sonderzeilen daneben greifen. Gemessen 13.09. im echten Browser: der Klick sprang
		// dadurch nur 271px statt ans Ende. Hier wird der Scroller selbst auf sein Maximum
		// gesetzt — .wip-main im Fokus, chat-log am Desktop, die Seite im Nicht-Fokus mobil.
		var didInner = false;
		if ( wipMainEl && wipMainEl.scrollHeight > wipMainEl.clientHeight + 4 ) { wipMainEl.scrollTop = wipMainEl.scrollHeight; didInner = true; }
		if ( chatLog && chatLog.scrollHeight > chatLog.clientHeight + 4 ) { chatLog.scrollTop = chatLog.scrollHeight; didInner = true; }
		if ( ! didInner ) {
			var de = document.scrollingElement || document.documentElement;
			de.scrollTop = de.scrollHeight;
		}
		window.setTimeout( wipSyncJumpEnd, 80 );
	}
	if ( jumpEndBtn ) {
		jumpEndBtn.addEventListener( 'click', wipJumpToEnd );
	}
	window.addEventListener( 'resize', wipSyncJumpEnd );

	function wipSizeChatLog() {
		if ( ! wipMainEl ) { return; }
		// Der Gastgeber war schon vor dem Nachmessen am Ende? Dann gehoert die Scroll-Position
		// nach dem Umbau wieder ans Ende — egal ob die Grenze Mobil/Desk ueberschritten wurde.
		var wasPinned = wipChatPinned;
		// Mobil/gestapelt (Shell ist column): keine feste Hoehe setzen — der Verlauf waechst
		// natuerlich mit. Eine feste Hoehe kaeme hier mit dem ResizeObserver in eine
		// Aufblaeh-Schleife und erzeugte die grosse weisse Flaeche.
		var wipShellEl = wipMainEl.parentElement;
		if ( wipShellEl && 'column' === window.getComputedStyle( wipShellEl ).flexDirection ) {
			if ( chatLog.style.height ) { chatLog.style.height = 'auto'; }
			if ( wasPinned ) { wipPinChatToEnd(); }
			return;
		}
		// CHAT MAXIMAL (2026-09-09): auf dem Desktop (Shell ist row) setzt der Chat-Log KEINE
		// feste Hoehe mehr — flex:1 1 auto (im CSS) fuellt den gesamten Rest bis zum Composer.
		// Das alte Nachmessen (avail - used) liess den "58px toten Raum" stehen und loeste bei
		// jedem Schreibzug die ResizeObserver-Schleife aus (2.8.100). Hier wird nur noch eine
		// eventuell veraltete Inline-Hoehe entfernt und die Scroll-Position gehalten.
		if ( chatLog.style.height && 'auto' !== chatLog.style.height ) {
			chatLog.style.height = 'auto';
		}
		if ( wasPinned ) { wipPinChatToEnd(); }
	}
	if ( wipMainEl ) {
		window.addEventListener( 'resize', wipSizeChatLog );
		if ( 'ResizeObserver' in window ) {
			var wipSizeObserver = new ResizeObserver( function () {
				// LOOP-FIX (2026-09-09): der Callback darf nicht synchron im Observer-Frame
				// schreiben (das erzeugt "loop completed"). Erst im naechsten Frame nachmessen —
				// so kann eine im Callback gesetzte Hoehe nicht denselben Frame erneut triggern.
				window.requestAnimationFrame( function () { wipSizeChatLog(); } );
			} );
			// Beobachte alle Geschwister mit — der Composer waechst beim Tippen, Statuszeilen
			// tauchen auf/verschwinden; jede Hoehenaenderung loest das Nachmessen aus.
			wipSizeObserver.observe( wipMainEl );
			for ( var wi = 0; wi < wipMainEl.children.length; wi++ ) {
				wipSizeObserver.observe( wipMainEl.children[ wi ] );
			}
		}
		wipSizeChatLog();
	}

	// =========================================================================================
	// E-028 (Tobias 2026-07-30) — INTERFACE LANGUAGE (separate from the webinar-language field
	// above, `langSelect` / #wip_language, which stays exactly as it was: content language,
	// speech-recognition language). This block is the SURFACE language: labels, buttons, hints.
	//
	// Three signals, in this order (Tobias, word for word): "explizite Dropdown-Wahl" beats
	// everything; "Browser-Sprache" is the most accurate automatic signal; "Zeitzonenerkennung"
	// (the same Intl.DateTimeFormat technique already used for the registrant timezone line in
	// webinarignition-premium/assets/wi-registrant-tz.js) is a weak, last-resort fallback, used
	// ONLY when neither of the first two produced anything (server sent 'en' with no cookie and
	// no matching Accept-Language — see wi_prompter_resolve_ui_locale() in wi-prompter.php).
	// A fourth path — mid-conversation follow-along — lives further down, near sendChat().
	// =========================================================================================
	var uiLangSelect = document.getElementById( 'wip_ui_lang' );
	var uiLocale = cfg.uiLocale || 'en';
	var uiLocalesTranslated = cfg.uiLocalesTranslated || [ 'en' ];
	var micLangLabels = cfg.micLangLabels || null;
	// Once the visitor (or the conversation-follow-along) has set the language explicitly,
	// nothing else may silently override it again — the strongest signal always wins for the
	// rest of the session, this flag is how later, weaker signals check that.
	var uiLangExplicit = false;
	// WELCHE SPRACHE DER OBERFLAECHE STECKT GERADE DRIN? (Tobias 2026-12-01) Gesetzt in
	// applyUiStrings(), gelesen bei der Wiederherstellung: so wird ein Paket nur dann
	// nachgeladen, wenn es noch fehlt — und nie das Paket der Webinar-Sprache.
	var wipUiApplied = '';
	// WAR DER LETZTE ZUG EIN VERSTECKTER? (Tobias 2026-12-01) Der stille Start-Zug des
	// Schritts "Der Grund zu kommen" ist keine Aussage des Hosts. Das Modell antwortet darauf
	// aber mit `ui_language`, und die Oberflaeche folgte dem bisher — im echten Lauf wurde
	// das deutsche Gespraech genau an dieser Stelle englisch.
	var wipLastTurnHidden = false;

	// TURNSTILE-SPRACHE (Tobias 26.11.2026, auf webinarignition.com gemessen): die
	// Bestaetigungskachel folgte der BROWSERSPRACHE, nicht der Oberflaeche. Ein deutscher
	// Browser sah auf einer Hindi-Seite "Bestaetigen Sie, dass Sie ein Mensch sind" und
	// daneben "Privatsphaere / Hilfe". Cloudflare kennt 37 Sprachen (Doku, 26.11.2026);
	// von unseren 23 Oberflaechen-Sprachen fehlen nur Afrikaans und Urdu. Fuer die zwei
	// faellt die Kachel bewusst auf Englisch, NICHT auf 'auto': 'auto' nimmt wieder die
	// Browsersprache und damit eine dritte Sprache, die niemand auf der Seite spricht.
	var TURNSTILE_LANGUAGES = {
		bg: 1, de: 1, el: 1, en: 1, es: 1, fr: 1, hi: 1, hr: 1, hu: 1, id: 1, it: 1, ja: 1,
		nb: 1, nl: 1, pl: 1, pt: 1, ro: 1, ru: 1, tr: 1, uk: 1, zh: 1
	};

	function turnstileLanguage( locale ) {
		var code = String( locale || 'en' ).toLowerCase().replace( '_', '-' ).split( '-' )[ 0 ];
		return TURNSTILE_LANGUAGES[ code ] ? code : 'en';
	}

	// JEDE SPRACHE IN IHRER EIGENEN SPRACHE (Tobias 26.11.2026, auf der Live-Seite gesehen):
	// das Auswahlfeld zeigte die Namen in der GERADE gewaehlten Sprache. Auf einer griechischen
	// Seite stand "Γερμανικά" fuer Deutsch, und wer kein Griechisch liest, findet seine eigene
	// Sprache nicht mehr. Die Liste ist genau der Ort, an dem man sich selbst finden muss.
	// Deshalb stehen hier Endonyme, also der Name in der Sprache selbst, und sie werden NIE
	// uebersetzt. Das gilt fuer BEIDE Felder: Oberflaechensprache und Webinar-Sprache.
	var LANGUAGE_ENDONYMS = {
		af: 'Afrikaans', bg: 'Български', de: 'Deutsch', el: 'Ελληνικά', en: 'English',
		es: 'Español', fr: 'Français', hi: 'हिन्दी', hr: 'Hrvatski', hu: 'Magyar',
		id: 'Bahasa Indonesia', it: 'Italiano', ja: '日本語', nb: 'Norsk bokmål',
		nl: 'Nederlands', pl: 'Polski', pt: 'Português', ro: 'Română', ru: 'Русский',
		tr: 'Türkçe', uk: 'Українська', ur: 'اردو', zh: '中文'
	};

	function languageEndonym( code ) {
		return Object.prototype.hasOwnProperty.call( LANGUAGE_ENDONYMS, code ) ? LANGUAGE_ENDONYMS[ code ] : '';
	}

	/**
	 * Schreibt die Endonyme in beide Auswahlfelder. Der WERT bleibt unangetastet, nur die
	 * sichtbare Beschriftung; die Felder beantworten verschiedene Fragen (Oberflaeche gegen
	 * Webinar-Sprache), ihre Auswahl darf sich nicht gegenseitig verschieben.
	 */
	function applyLanguageOptionLabels() {
		[ uiLangSelect, langSelect ].forEach( function ( select ) {
			if ( ! select ) { return; }
			Array.prototype.forEach.call( select.options, function ( opt ) {
				var own = languageEndonym( opt.value );
				if ( own ) { opt.textContent = own; }
			} );
		} );
	}

	function applyUiStrings( data ) {
		if ( ! data ) { return; }
		if ( data.i18n ) { i18n = data.i18n; }
		if ( data.factValues ) {
			factValues = data.factValues;
			if ( typeof wipFactRowsRefresh === 'function' ) { wipFactRowsRefresh(); }
		}
		if ( data.langLabels ) { langLabels = data.langLabels; }
		if ( data.locale ) { uiLocale = data.locale; }
		// Diese Sprache steckt jetzt in der Oberflaeche (siehe wipUiApplied oben).
		wipUiApplied = uiLocale;

		// Die Kachel muss mitwandern: sie ist einmal gerendert und behaelt sonst die Sprache
		// vom ersten Aufbau. Der Wechsel laeuft hier durch, weil applyUiStrings die EINE
		// Stelle ist, an der die Oberflaeche wirklich umgestellt wird (Auswahlfeld und
		// automatische Erkennung landen beide hier).
		refreshTurnstileLanguage();

		// DAS REGISTER GEWINNT GEGEN GETTEXT (Pruefer-Fund 1, 2026-10-06): diese Funktion
		// uebersetzt aus `i18n` (WordPress-Sprachdatei, eigene Zeitachse). Sie schrieb bisher
		// AUCH die Fakten-Labels und die Leisten-Kopfzeilen um — dieselben Knoten, die
		// wipApplyOberflaeche() aus dem Relay setzt. Ergebnis: zwei Schreiber, wechselnder
		// Gewinner, wieder Sprachmix. Darum sind die Register-Text-Schluessel hier AUSGENOMMEN;
		// sie kommen aus EINER Quelle (wipOberflaeche) und werden nur dort gesetzt.
		//
		// ACHTUNG (Pruefer-Fund 2): die Schluessel sind die ECHTEN `data-i18n`-Werte aus dem
		// HTML (`wi-prompter.php`), nicht die Fakt-Namen aus dem Register — die weichen ab
		// (Register: 'start_date', HTML: 'fact_date'). Eine Liste mit den falschen Namen
		// schuetzt genau die Zeilen NICHT, fuer die sie gedacht ist.
		var WIP_REGISTER_KEYS = {
			// Kopfzeilen der Fakten-Leiste
			facts_title_v2: 1, facts_show_all_v2: 1, facts_hide_empty: 1,
			quality_title: 1, quality_title_v2: 1,
			ready_hint: 1,
			// Die sichtbaren Fakten-Zeilen — exakt die data-i18n-Werte aus dem HTML.
			fact_topic: 1, fact_title: 1, fact_audience: 1, fact_goal: 1,
			fact_offer: 1, fact_channel: 1, fact_language: 1, fact_culture: 1,
			fact_style_sample: 1, fact_host: 1, fact_client_name: 1,
			// Diese neun trugen im HTML andere Namen als im Register (Pruefer-Fund 2).
			fact_benefit: 1, fact_date: 1, fact_duration: 1, fact_hook: 1,
			fact_source: 1, fact_target: 1, fact_testimonial: 1, fact_time: 1, fact_timezone: 1
		};

		document.querySelectorAll( '[data-i18n]' ).forEach( function ( el ) {
			var key = el.getAttribute( 'data-i18n' );
			if ( key && WIP_REGISTER_KEYS[ key ] ) { return; } // aus dem Relay, nicht von hier
			if ( key && Object.prototype.hasOwnProperty.call( i18n, key ) ) {
				el.innerHTML = i18n[ key ];
			}
		} );
		document.querySelectorAll( '[data-i18n-attr]' ).forEach( function ( el ) {
			var spec = el.getAttribute( 'data-i18n-attr' ) || '';
			spec.split( ',' ).forEach( function ( pair ) {
				var bits = pair.split( ':' );
				if ( bits.length !== 2 ) { return; }
				var attr = bits[ 0 ].trim();
				var key = bits[ 1 ].trim();
				if ( key && Object.prototype.hasOwnProperty.call( i18n, key ) ) {
					el.setAttribute( attr, i18n[ key ] );
				}
			} );
		} );
		// DER LETZTE GRIFF GEHOERT DEM REGISTER (Tobias 2026-10-06, live gemessen): der
		// i18n-Lauf oben setzt jeden Schluessel, den das Sprachpaket KENNT — und das Paket
		// kennt `ready_hint` mit dem ENGLISCHEN Wert (ein deutsches wi-prompter-Paket fehlt).
		// Damit ueberschrieb er genau die Texte, die aus dem Relay kommen. Darum steht der
		// Register-Lauf hier NACH dem Paket: eine Quelle gewinnt, und das ist das Relay.
		if ( typeof wipApplyOberflaeche === 'function' ) { wipApplyOberflaeche(); }
		// The mic button owns its own two words (Mic off / Mic on) and carries no data-i18n any
		// more, so a language switch has to re-apply them here (Tobias 2026-11-07).
		if ( typeof wipMicApplyLabel === 'function' ) { wipMicApplyLabel(); }
		// Der Platzhalter ist gerade in der neuen Sprache gesetzt worden. Die gemerkte
		// Vollfassung gilt nicht mehr, sonst kaeme nach dem Sprachwechsel der alte Satz
		// zurueck (Phase 7). Danach neu an die Feldbreite anpassen.
		if ( chatInput ) {
			chatInput.removeAttribute( 'data-wip-ph-full' );
			if ( typeof wipFitPlaceholder === 'function' ) { wipFitPlaceholder(); }
		}
		// DIE EIGENEN ZEILEN DER SEKTIONEN (Tobias 2026-12-01): sie werden beim Wiederherstellen
		// geschrieben, und das passiert VOR dem Sprachpaket (Seitencache oder Neuladen). Ohne
		// diesen Griff stuenden Abschlusszeile und Uebergabe-Frage nach F5 in der alten Sprache,
		// waehrend der Rest der Seite schon umgestellt ist.
		if ( typeof wipSectionTextRefresh === 'function' ) { wipSectionTextRefresh(); }
		// Two dropdowns share the same language-name list (langLabels) — refresh both option
		// texts, keep each dropdown's own selected VALUE untouched (they answer different
		// questions: interface language vs. webinar language).
		// Seit 26.11.2026 stehen dort Endonyme, damit jede Sprache in ihrer eigenen Sprache
		// zu finden ist (siehe LANGUAGE_ENDONYMS oben).
		applyLanguageOptionLabels();
		// The mic's "Speak in" list is a SEPARATE, larger set of language names (server:
		// wi_prompter_mic_lang_choices()) — the language buttons in the mic dropdown carry
		// data-lang (not "lang:xx" option values), so the loop above never touched them and 34
		// labels stayed in the previous language. Rebuild them, keeping their check span.
		if ( data.micLangLabels ) { micLangLabels = data.micLangLabels; }
		var micMenu = document.getElementById( 'wip_mic_menu' );
		if ( micMenu && micLangLabels ) {
			Array.prototype.forEach.call( micMenu.querySelectorAll( '.wip-mic-menu__lang' ), function ( btn ) {
				var code = btn.getAttribute( 'data-lang' ) || '';
				if ( ! code || ! Object.prototype.hasOwnProperty.call( micLangLabels, code ) ) { return; }
				// Same shape the server renders: "DE — German" (long dash kept on purpose,
				// this is existing markup, not new copy). Keep the check span as the first child.
				btn.innerHTML = '<span class="wip-mic-menu__check" aria-hidden="true"></span>'
					+ code.toUpperCase() + ' — ' + micLangLabels[ code ];
				btn.setAttribute( 'data-search', ( code + ' ' + micLangLabels[ code ] ).toLowerCase() );
			} );
		}
		// The disabled Realtime row is not rendered anymore (see wi-prompter.php) — removed
		// 2026-08-28 so the dropdown stays clean until Realtime is actually set up.
		if ( 'function' === typeof wipMicMenuCheckmarks ) { wipMicMenuCheckmarks(); }
		// S3: die Gruende sind uebersetzte Saetze — nach einem Sprachwechsel neu einsetzen.
		if ( 'function' === typeof wipApplyVoiceGuide ) { wipApplyVoiceGuide(); }
		// The pencil buttons in the fact sidebar carry "Edit: <field>" as title + aria-label,
		// composed server-side from two translated pieces. They have no data-i18n of their own
		// (the field name lives in the sibling span), so they were the largest remaining hole:
		// 14 buttons x 2 attributes stayed in the previous language after a switch.
		if ( i18n && i18n.fact_edit ) {
			document.querySelectorAll( '.wip-fact-edit' ).forEach( function ( btn ) {
				var row = btn.closest( '.wip-fact-row' );
				var labelEl = row ? row.querySelector( '.wip-fact-key [data-i18n]' ) : null;
				if ( ! labelEl ) { return; }
				var text = i18n.fact_edit + ': ' + labelEl.textContent;
				btn.setAttribute( 'title', text );
				btn.setAttribute( 'aria-label', text );
			} );
			// DER STIFT AN DEN EINLADUNGSTEXTEN steht nicht in einer Fakten-Zeile (S5,
			// 05.12.2026); die Schleife oben laesst ihn darum aus. Sein Label kommt aus
			// denselben zwei uebersetzten Stuecken.
			var inviteEditBtn = document.getElementById( 'wip_invite_edit' );
			if ( inviteEditBtn && i18n.invite_title ) {
				var inviteEditText = i18n.fact_edit + ': ' + i18n.invite_title;
				inviteEditBtn.setAttribute( 'title', inviteEditText );
				inviteEditBtn.setAttribute( 'aria-label', inviteEditText );
			}
		}
		// The webinar-language ROW shows a language NAME, which is itself translated — the row
		// has no data-i18n because its content is data, not a label. Re-read it from the (now
		// refreshed) langLabels, keeping whatever value the dropdown holds.
		//
		// NICHT MEHR AUS DER AUSWAHLBOX (Tobias 12.08.2026): die Box traegt weiter ihren
		// Vorgabewert 'en' als Rueckfall fuer die fertigen Texte. Von hier gelesen hat sie die
		// leere Zeile bei jedem Sprachwechsel der Oberflaeche wieder auf "Englisch" gesetzt —
		// genau die Behauptung, die weg sollte. Quelle ist jetzt facts.language: steht dort
		// nichts, bleibt die Zeile leer. Der Quellen-Zusatz wird gleich mit uebersetzt.
		wipRenderLanguageValueAndSource();
		// The topic-label swaps between "Topic" and "Client's topic" depending on the role pill
		// (see the role-pill click handler below) — re-apply that, not the generic data-i18n
		// value, so a language switch never reverts a role choice that is already in effect.
		var topicLabelEl = document.getElementById( 'wip_fact_topic_label' );
		// REGISTER GEWINNT (Pruefer-Fund 2, 2026-10-06): dieser zweite Schreiber setzte das
		// Themen-Label aus `i18n` (gettext) — auch dann, wenn das Relay-Register es schon in
		// der Host-Sprache gesetzt hatte. Ein Text, eine Quelle: liegt `oberflaeche.fakten`
		// vor, bleibt hier alles stehen.
		if ( topicLabelEl && roleInput && i18n && ! ( wipOberflaeche && wipOberflaeche.fakten ) ) {
			var isCustomerRole = roleInput.value !== 'own';
			topicLabelEl.textContent = isCustomerRole ? i18n.fact_topic_customer : i18n.fact_topic;
		}
		// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05): die Zeile unter der Avatar-Figur ("echter
		// Kunde" / "erfunden") wird von JS gesetzt und traegt darum kein data-i18n — genau der
		// Fall, an dem die Stift-Knoepfe und die Sprachzeile darueber schon einmal haengen
		// geblieben sind. Ein Aufruf zeichnet sie in der neuen Sprache neu; er liest nur facts
		// und aendert nichts weiter.
		wipAvatarRender();
		// G6 (2. Fix-Runde, 2026-09-08): der Barometer-Status-Badge hat kein data-i18n (Inhalt
		// ist Daten) und wurde nach einem Sprachwechsel bis zum naechsten Barometer-Render in
		// der alten Sprache behalten — jetzt beim Umschalten mitgezogen.
		if ( typeof wipRefreshQualityBadge === 'function' ) { wipRefreshQualityBadge(); }
		var wrapEl = document.querySelector( '.wi-prompter-wrap' );
		if ( wrapEl ) {
			// The tag comes from the server's own locale map (data.localeTag), which covers all
			// 23 languages. The seven-entry copy that used to live here left the other sixteen
			// on lang="en-US" while the page read Japanese — measured 04.08.
			var langTag = data.localeTag || { de: 'de-DE', en: 'en-US', es: 'es-ES', fr: 'fr-FR', it: 'it-IT', pt: 'pt-PT', nl: 'nl-NL' }[ uiLocale ] || 'en-US';
			wrapEl.setAttribute( 'lang', langTag );
		}
		if ( uiLangSelect ) { uiLangSelect.value = uiLocale; }
		// DER LETZTE GRIFF GEHOERT DEM REGISTER (Tobias 2026-10-06): das Register setzt die
		// Texte aus dem Relay als ALLERLETZTES — nach dem Sprachpaket-Lauf oben.
		if ( typeof wipApplyOberflaeche === 'function' ) { wipApplyOberflaeche(); }
		// PRUEFER-BEFUND 1 — hier, weil dies die einzige Stelle ist, an der die Sprache
		// tatsaechlich sichtbar umschaltet: Merkzeichen und Bildschirm koennen so gar nicht
		// auseinanderlaufen. Bleibt der Aufruf aus oder scheitert er (PRUEFER-BEFUND 2), wird
		// auch nichts aufgeschrieben — die Seite bleibt englisch, und der Server antwortet
		// englisch. Falsch waere beides zusammen: englische Seite, deutsche Mail.
		setUiAutoCookie( uiLocale );
		// PRUEFER-BEFUND 4 (04.08.): der Absende-Pfeil traegt seinen Hinweistext nicht als
		// data-i18n-attr, weil er WECHSELT (gesperrt: "bitte Haekchen setzen" / frei:
		// "absenden") — eine feste Zuordnung wuerde die freie Fassung ueberschreiben. Er wurde
		// darum einmal beim Laden gesetzt, also englisch, und danach nie wieder: einziger
		// Rueckstand von 160 geprueften Schluesseln. Die Funktion unten waehlt selbst die
		// richtige der beiden Fassungen — sie hier erneut aufzurufen ist die kleinste Loesung,
		// die beide Zustaende trifft. Rein anzeigend: sie liest dieselben Bedingungen und
		// setzt dieselben Klassen wie zuvor, aendert also keinen Sperrzustand.
		// ALLES IN DEN CHAT (2026-09-09): die Winkel-Kacheln sind Chat-Chips, die bei jedem
		// Anzeigen frisch aus dem aktuellen i18n gebaut werden — ein Rebuild beim Sprachwechsel
		// ist nicht mehr noetig (der naechste Aufruf von wipRenderDirectionChips zieht nach).
		updateComposerLock();
		// S3/S4 (Plan spracheingabe.md, 21.11.2026): die sieben Saetze der Spracheingabe stehen in
		// `i18n` und wurden hier bisher nicht neu geschrieben. Die Seite rendert bewusst englisch
		// (wi_prompter_apply_ui_locale('en')), der Sprachwechsel holt die Uebersetzung nach — ohne
		// diesen Aufruf blieben die Gruende englisch, waehrend der Rest der Seite schon deutsch war
		// (gemessen am 21.11.: „No microphone is plugged in…" bei deutscher Oberflaeche).
		if ( 'function' === typeof wipApplyVoiceGuide ) { wipApplyVoiceGuide(); }
	}

	function fetchUiStrings( locale, onDone ) {
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_uistrings' );
		payload.append( 'nonce', nonce );
		payload.append( 'locale', locale );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			// PRUEFER-BEFUND 2 (04.08., gemessen): onDone lief vorher AUCH im Fehlerfall und
			// AUCH bei data.success === false. Der Rueckruf dreht aber die WEBINAR-Sprache um
			// (siehe autoUiLanguageSignal unten). Ergebnis eines abgebrochenen Aufrufs: die
			// Oberflaeche blieb vollstaendig englisch, waehrend Faktenleiste und Auswahlfeld
			// "Deutsch" behaupteten — nach 14,7 s unveraendert, still, ohne zweiten Versuch.
			// Jetzt: der Rueckruf laeuft NUR, wenn wirklich uebersetzte Texte angekommen sind.
			// Absichtlich KEIN zweiter Versuch: scheitert der Aufruf, bleibt alles englisch —
			// Oberflaeche UND Webinar-Sprache, also in sich stimmig. Englisch ist der ehrliche
			// Grundzustand (siehe wi_prompter_resolve_ui_locale()), und ein Wiederholungslauf
			// wuerde genau den Endpunkt doppelt treffen, der ohnehin am teuersten ist
			// (PRUEFER-BEFUND 5). Wer will, waehlt weiterhin von Hand im Auswahlfeld.
			if ( data && data.success ) {
				applyUiStrings( data.data );
				if ( onDone ) { onDone(); }
			}
		} ).catch( function () { /* nichts umdrehen — siehe Kommentar oben */ } );
	}

	function setUiCookie( locale ) {
		try {
			var oneYear = 60 * 60 * 24 * 365;
			document.cookie = 'wip_ui_lang=' + encodeURIComponent( locale ) + ';path=/;max-age=' + oneYear + ';SameSite=Lax';
		} catch ( e ) { /* ignore */ }
	}

	// GESPRÄCHSSPRACHE DES HOSTS (Tobias 2026-10-01) — siehe wi_prompter_conversation_lang() in
	// wi-prompter.php. Ein zweites Merkzeichen, weil hier eine ANDERE Entscheidung haengt: nicht
	// "in welcher Sprache spreche ich den Host an", sondern "in welcher Sprache ist sein Webinar" —
	// und daran haengen die Themenvorschlaege und die fertigen Texte.
	//
	// Warum es das braucht: das Auswahlfeld #wip_language startete auf dieser Seite immer auf
	// Englisch und schrieb seinen Wert NIE in ein Merkzeichen. Der Server hatte damit kein
	// einziges Signal, das die Sprache des Hosts kennt, und die Themenvorschlaege fragten
	// ausgerechnet die Oberflaechen-Sprache ab — die auf dieser Seite (Seitencache) ohnehin
	// englisch gerendert wird. Ergebnis: deutscher Besucher, englische Vorschlaege, und
	// umgekehrt (Tobias 2026-10-01: ein englischer Client bekam deutsche Antwort-Chips).
	//
	// Geschrieben wird es NUR bei einer eigenen Wahl des Hosts. Die automatische Erkennung beim
	// Laden schreibt es bewusst NICHT: die ist ein Vorschlag fuer das Auswahlfeld, und wer sich
	// irrt, soll sich nicht dauerhaft ein Merkzeichen setzen. Genau deshalb ist die Wahl, die es
	// schreibt, ab dem Klick die staerkste Stimme — sie schlaegt Browsersprache und Code-Rueckfall.
	function setConversationLangCookie( code ) {
		try {
			var oneYear = 60 * 60 * 24 * 365;
			document.cookie = 'wip_lang=' + encodeURIComponent( code ) + ';path=/;max-age=' + oneYear + ';SameSite=Lax';
		} catch ( e ) { /* ignore */ }
	}

	// PRUEFER-BEFUND 1 (04.08., gemessen): die AUTOMATISCH erkannte Sprache erreichte den Server
	// nie. Nur die ausdrueckliche Auswahl im Feld schrieb ein Merkzeichen (setUiCookie oben);
	// autoUiLanguageSignal() und die Mitlauf-Erkennung im Gespraech riefen nur fetchUiStrings().
	// wi_prompter_resolve_ui_locale() fiel damit auf allen acht oeffentlichen Endpunkten auf
	// Englisch zurueck: der Gastgeber fuehrte das ganze Gespraech auf Deutsch und bekam seine
	// fertigen Texte per Mail auf Englisch ("Your finished text: Plan" / "Hi," / "Good luck with
	// your webinar!"). Getroffen hat es jeden Browser, dessen Sprache keine unserer 23 ist,
	// dessen Zeitzone aber eine der neun zugeordneten (slowakisch/tschechisch/daenisch/arabisch
	// eingestellt in Berlin, Wien, Zuerich; katalanisch in Madrid).
	//
	// ZWEITES Merkzeichen statt einer Erweiterung des ersten, damit "automatisch erkannt" nie
	// wie "ausdruecklich gewaehlt" behandelt wird: 'wip_ui_lang' bleibt Wort fuer Wort, was es
	// war (die staerkste Stimme, ein Jahr haltbar), 'wip_ui_lang_auto' ist neu und daneben.
	// Ohne Haltbarkeit — eine Erkennung ist keine gespeicherte Vorliebe, sondern eine
	// Beobachtung dieses Besuchs; sie wird bei jedem Seitenaufruf ohnehin neu getroffen, und
	// eine geaenderte Browsersprache soll nicht ein Jahr lang gegen ein altes Ergebnis anlaufen.
	// Am Render aendert das nichts (der bleibt bewusst englisch und zwischenspeicherbar, siehe
	// wi_prompter_shortcode()) — es verschlechtert also die 1,4 s bis zur sichtbaren Umschaltung
	// bei ausdruecklicher Wahl nicht.
	function setUiAutoCookie( locale ) {
		try {
			document.cookie = 'wip_ui_lang_auto=' + encodeURIComponent( locale ) + ';path=/;SameSite=Lax';
		} catch ( e ) { /* ignore */ }
	}

	// Signal 1 — explicit dropdown pick. Wins over everything from here on (uiLangExplicit=true).
	if ( uiLangSelect ) {
		uiLangSelect.addEventListener( 'change', function () {
			uiLangExplicit = true;
			var picked = uiLangSelect.value;
			setUiCookie( picked );
			fetchUiStrings( picked, null );
		} );
	}
	// Erster Aufbau: die Endonyme stehen sofort in der Liste, auch ohne Sprachwechsel.
	// Sonst zeigte eine gecachte englische Seite neben "English" ein "German" statt "Deutsch",
	// und der Besucher sucht seine Sprache in einer Liste, die er nicht liest.
	applyLanguageOptionLabels();

	// ZUFALLSSPRACHE-FIX (Tobias 2026-08-04, gemessen): the language decision used to happen on
	// the server, during a render that the edge cache stores under the URL alone. Whoever filled
	// the cache first decided the language for everyone: four measured requests returned German
	// for fr-FR/it-IT/en-US and French for de-DE. The render is English and request-independent
	// from 2.7.44 on (see wi_prompter_shortcode()), so the decision has to happen HERE, in the
	// browser — the one place a cached page still knows who is reading it.
	//
	// Same three signals as before, same order, just all three now client-side:
	//   1. explicit cookie (a dropdown pick from an earlier visit) — strongest, never overruled
	//   2. navigator.languages — the browser's own preference list, in the browser's own order;
	//      identical rule to the server's wi_prompter_detect_browser_locale(): first primary
	//      subtag that is one of ours wins ("fr-CA,en" -> fr)
	//   3. timezone — weak, last resort, only when 1+2 gave nothing. Never claimed as precise
	//      (Panama does not mean Spanish, an office VPN does not mean the visitor's language).
	// Nothing found -> English stays. English is the ground state, not German, not chance.
	function readUiCookie() {
		try {
			var m = document.cookie.match( /(?:^|;\s*)wip_ui_lang=([^;]*)/ );
			return m ? decodeURIComponent( m[ 1 ] ) : '';
		} catch ( e ) { return ''; }
	}

	function localeFromNavigator() {
		var list = [];
		try {
			if ( navigator.languages && navigator.languages.length ) { list = [].slice.call( navigator.languages ); }
			else if ( navigator.language ) { list = [ navigator.language ]; }
		} catch ( e ) { return ''; }
		for ( var i = 0; i < list.length; i++ ) {
			var primary = String( list[ i ] || '' ).toLowerCase().split( '-' )[ 0 ];
			if ( primary && Object.prototype.hasOwnProperty.call( langLabels, primary ) ) { return primary; }
		}
		return '';
	}

	function localeFromTimezone() {
		if ( ! window.Intl || typeof Intl.DateTimeFormat !== 'function' ) { return ''; }
		var tz = '';
		try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch ( e ) { return ''; }
		var map = {
			'Europe/Berlin': 'de', 'Europe/Vienna': 'de', 'Europe/Zurich': 'de',
			'Europe/Madrid': 'es', 'Europe/Paris': 'fr', 'Europe/Brussels': 'fr',
			'Europe/Rome': 'it', 'Europe/Lisbon': 'pt', 'Europe/Amsterdam': 'nl'
		};
		return map[ tz ] || '';
	}

	(function autoUiLanguageSignal() {
		var picked = readUiCookie();
		var fromCookie = !! ( picked && Object.prototype.hasOwnProperty.call( langLabels, picked ) );
		// PRUEFER-BEFUND (05.08., gemessen): das Merkzeichen 'wip_ui_lang' entsteht NUR bei
		// ausdruecklicher Wahl im Auswahlfeld (setUiCookie). Wer es beim zweiten Besuch liest,
		// liest also eine ausdrueckliche Wahl — und muss das Kennzeichen dafuer setzen. Bisher
		// tat das allein der 'change'-Zuhoerer, den beim zweiten Besuch niemand ausloest.
		// Folge: die Mitlauf-Erkennung im Gespraech (weiter unten, `! uiLangExplicit`) drehte
		// die Oberflaeche auf die Schreibsprache um, waehrend der Server dem Merkzeichen treu
		// blieb — Bildschirm deutsch, Mail franzoesisch. Genau der Riss, den der Kommentar
		// dort ausschliesst ("Never overrides an explicit dropdown pick").
		//
		// HIER und nicht weiter unten, weil unten drei Ausstiege davorliegen: gleiche Sprache
		// wie gerendert (seit 2.7.44 immer Englisch — betrifft also jede ausdrueckliche Wahl
		// von Englisch), keine Uebersetzungsdatei, unbekannter Wert. In allen drei Faellen ist
		// die Wahl trotzdem ausdruecklich getroffen worden.
		if ( fromCookie ) {
			uiLangExplicit = true;
		}
		if ( ! fromCookie ) {
			picked = localeFromNavigator() || localeFromTimezone();
		}
		if ( ! picked || ! Object.prototype.hasOwnProperty.call( langLabels, picked ) ) { return; }
		// SPRACH-FIX (Tobias 2026-09-11): die erkannte Sprache IMMER als schwache Vermutung
		// setzen — auch wenn die Oberflaeche schon in genau dieser Sprache steht. Vorher stand
		// hier ein frueher Ausstieg (`picked === uiLocale`), und dann lief
		// wipSetDetectedLanguage() gar nicht: ein deutscher Host mit deutscher Oberflaeche sah
		// in der Faktenleiste weiter "Sprache: —", obwohl der Browser Deutsch sprach. Nur das
		// NACHLADEN der Uebersetzungs-Strings ist jetzt bedingt — die Fakten-Zeile haengt nicht
		// daran, sie wird immer gesetzt.
		var wipFetchUi = ( picked !== uiLocale ) && ( 'en' === picked || uiLocalesTranslated.indexOf( picked ) !== -1 );
		if ( wipFetchUi ) {
			fetchUiStrings( picked, function () {
				// Vorschlag, keine Sperre: the WEBINAR-language dropdown starts on English now (a
				// cached page cannot carry a per-visitor default) — move it to the detected language,
				// but only while it is still untouched. A pick by the host (wipLangManuallySet) or a
				// language carried over from a saved session (wipSavedLangRestored) always wins.
				//
				// Ab 12.08.2026 durch wipSetDetectedLanguage() — eine Stelle fuer alle drei Wege, und
				// die Zeile sagt jetzt auch, WOHER der Wert kommt ('device' = Browsersprache/Zeitzone).
				// Kein Satz im Gespraech dafuer: vor der ersten Nachricht gibt es nichts zu bestaetigen.
				// weak: eine Browsersprache ist eine Vermutung, keine Aussage ueber das Webinar.
				wipSetDetectedLanguage( picked, 'device', true );
				// Der Register-Stand kommt ZULETZT (Tobias 2026-10-06): das Sprachpaket hat
				// gerade die Oberflaeche umgeschrieben — die Texte aus dem Relay setzen sich
				// danach wieder durch.
				if ( typeof wipApplyOberflaeche === 'function' ) { wipApplyOberflaeche(); }
			} );
		} else {
			// Kein Nachladen noetig (Oberflaeche ist schon in dieser Sprache, oder es gibt keine
			// Uebersetzung): die Fakten-Sprache trotzdem setzen — aber NACH dem restlichen Aufbau.
			// Hier, mitten im Skript, sind `facts` und `history` noch nicht angelegt (der
			// setUiCookie-Pfad laeuft asynchron und hatte das Problem nie). setTimeout(0) schiebt
			// den Aufruf hinter den Aufbau und hinter wipRestoreSession(), damit eine gespeicherte
			// Sitzung nicht ueberschrieben wird.
			setTimeout( function () { wipSetDetectedLanguage( picked, 'device', true ); }, 0 );
		}
	})();

	// E-024 (Tobias 2026-07-30): sichtbare Zustimmung "anonym mitlesen, dafuer kostenlos" —
	// vor dem ersten Absenden, ohne Haekchen kein Senden. Server prueft das Haekchen bei
	// jeder Anfrage zusaetzlich nach (kein Verlass auf reines Client-JS).
	var consentBox = document.getElementById( 'wip_consent' );
	// "wo abgebrochen wurde": ein Stand, der bei jedem erreichten Schritt weiterwandert,
	// und beim Verlassen der Seite als letztes Signal mitgeschickt wird (siehe unten).
	var funnelStage = 'greeting';
	var turnCount = 0;
	var dropoffSent = false;

	// FORTSCHRITT-WAHRHEIT + SELBST-START (THEMA-wi-prompter-fortschritt-ehrlich, 2026-09-08):
	// Die Zeile "Noch {n} Fragen, dann schreibe ich deine Texte." steht nur noch auf der Zahl,
	// die das Modell je Zug ehrlich mitliefert (data.data.questions_left) — nie auf einer festen
	// Feldrechnung. Ist die Zahl nicht da, versteckt sich die Zeile lieber, statt zu raten.
	var wipQuestionsLeft = null;
	// Schreib-Laeufe, die die SEITE selbst ausloest (nach der letzten Antwort bzw. auf
	// "texte bitte") — getrennt vom Chat-Warte-Icon, damit beides sich nicht in die Quere kommt.
	// ALLES IN DEN CHAT (2026-09-09): hiess wipAutoWriting; jetzt deckt es JEDE laufende
	// Erzeugung ab (Typ-Chip-Klick, Refine, Auto-Start), nicht nur den Auto-Start.
	var wipGenerating = false;
	// SCHLANGE VON EINER (Tobias 2026-12-01): waehrend ein Zug laeuft, bleibt das Feld offen.
	// Genau EINE getippte Nachricht wartet und geht raus, sobald die Antwort da ist. Kommt
	// keine Antwort, bleibt sie stehen und geht beim naechsten Versuch mit. Damit ist immer
	// nur eine Anfrage unterwegs, und der Host muss nicht raten, ob sein Klick ankam.
	var wipTurnBusy = false;
	var wipPendingSend = '';
	// ALLES IN DEN CHAT (2026-09-09): die Sorten-Frage ("Welchen Text möchtest du?") wird nur
	// EINMAL als Chat-Chips gestellt — danach bestimmt der Host den weiteren Weg frei per Chat.
	var wipTypeAsked = false;
	// THEMA-eine-frage-zur-zeit (2026-09-09): ob das Modell zuletzt gemeldet hat, dass es mit
	// Fragen fertig ist (data.data.ready). Die Seite zeigt die Sorten-Frage von sich aus NUR,
	// wenn dieser Zustand belegt — nie rein aus Thema+Zielgruppe, wenn noch eine Frage offen ist.
	var wipModelReady = false;
	// Der gewaehlte Weg nach "Noch ein Text?" (THEMA-eine-frage-zur-zeit): 'texts' = noch eine
	// Sorte, 'email' = per E-Mail schicken, 'web' = weiter zur Webseite, '' = noch nicht gewaehlt.
	// Wird gespeichert, damit der Restore genau die Felder zeigt, die zum gewaehlten Weg gehoeren.
	var wipMoreTextsPath = '';
	// DER FLUSS AUS DEM RELAY (Phase 2a, Tobias 2026-10-06): der Server sagt in jeder Antwort,
	// wo der Host steht (`flow.jetzt`), was als Naechstes kommt (`flow.weiter`), welche Chips
	// dazu gehoeren und welche Schritte fertig sind. Dieser Browser RIET das bisher selbst aus
	// Text, DOM und 125 eigenen Merkern — und beide Tueren konnten darum auseinanderlaufen.
	// Hier wird der Serverstand nur abgelegt und beim naechsten Zug mitgeschickt; entschieden
	// wird nichts mehr doppelt. Ein Chip-Klick meldet sich als flow_step/flow_choice zurueck.
	var wipFlow = null;
	// WELCHER SCHRITT STEHT GERADE IM BILD? (2026-12-04, lokal gemessen.) Der gemeinsame
	// Client und diese Seite teilen dasselbe Fluss-OBJEKT, und die Wiederaufnahme aendert es
	// an Ort und Stelle. Ein Vergleich auf "dasselbe Objekt" sieht dann keine Aenderung, und
	// die Fluss-Zeile blieb auf dem Schritt davor stehen. Darum der zuletzt GEZEIGTE Schritt
	// als eigener Wert, den keine fremde Aenderung mitzieht.
	var wipFlowGezeigt = '';
	var wipSprache = null;
	// DIE OBERFLAECHE AUS DEM RELAY (Tobias 2026-10-06, am Screenshot gemessen): mit jeder
	// /chat-Antwort liefert der Server `oberflaeche` — `texte` (Oberflaechen-Labels) und `fakten`
	// (die Beschriftungen der Fakten-Spalte), beide aus DERSELBEN Quelle wie `sprache.host`
	// (Register language-labels.json). Ohne diesen Griff blieb die linke Spalte englisch,
	// waehrend applyUiStrings() nur die data-i18n-Traeger umschrieb — genau der Mix aus
	// "TOPIC/TITLE" englisch neben "Was deine Teilnehmer davon haben" deutsch.
	var wipOberflaeche = null;
	// Welcher Chip wurde zuletzt geklickt — reist beim naechsten Zug als flow_choice mit und
	// wird danach verbraucht, damit er nicht jeden weiteren Zug faelschlich markiert.
	var wipFlowStep = '';
	var wipFlowChoice = '';
	// EINE ANNAHME, EIN ORT (Tobias 2026-12-03, auf Staging gemessen).
	//
	// Wiederaufnahme, Chat-Antwort und Host-Chip-Klick liefen durch zwei verschiedene Tueren:
	// der Chat nahm den Stand selbst an, der Klick adoptierte ihn nur im gemeinsamen Client.
	// Folge beim Klick: `wipFlow` und `wipOberflaeche` blieben auf dem alten Stand, die Zeile
	// fehlte, die Fakten-Labels standen englisch. Hier ist die EINE Stelle, durch die jede
	// angenommene Fluss-Antwort geht — Stand uebernehmen, zeichnen, sichern.
	//
	// Sie pusht NICHTS in den gemeinsamen Client (sonst loeste sie ein zweites `wi:flow` aus
	// und liefe im Kreis). Das bleibt bei wipAdoptFlow.
	function wipFlowUebernehmen( flow, sprache, oberflaeche ) {
		var stand = wipFlowStandUebernehmen(
			{ flow: wipFlow, sprache: wipSprache, oberflaeche: wipOberflaeche },
			flow,
			sprache,
			oberflaeche
		);
		// Ein Zug ist angekommen: der Fehler von vorhin gilt nicht mehr.
		wipFlowFehlerClear();
		if ( ! stand.geaendert ) { return false; }
		wipFlow = stand.flow;
		wipFlowGezeigt = ( wipFlow && wipFlow.jetzt ) ? String( wipFlow.jetzt ) : '';
		wipSprache = stand.sprache;
		wipOberflaeche = stand.oberflaeche;
		// EINE SPRACHE UND EINE ZEILE: wipApplyOberflaeche setzt die Fakten-Labels und die
		// Fluss-Zeile; kommt keine Oberflaeche mit, zeichnet die Zeile allein.
		if ( wipOberflaeche ) { wipApplyOberflaeche(); }
		if ( typeof wipSpaeterRender === 'function' ) { wipSpaeterRender(); }
		return true;
	}
	function wipAdoptFlow( flow, sprache, oberflaeche ) {
		// 1. Der eigene Zustand und das Bild — dieselbe Stelle wie jeder andere Weg.
		wipFlowUebernehmen( flow, sprache, oberflaeche );
		// 2. DEN GEMEINSAMEN CLIENT MITZIEHEN (Tobias 2026-11-28): die Antwort des Chats traegt
		// Position, Sprache und Oberflaeche schon. Damit steht der Client nach JEDEM Zug auf
		// demselben Schritt wie der Chat, ohne eine zweite Anfrage.
		if ( window.WIFlow && window.WIFlow.adopt && flow ) {
			window.WIFlow.adopt( { flow: flow, sprache: sprache || null, oberflaeche: oberflaeche || null } );
		}
	}
	// EIN KLICK, DER NICHT ANKOMMT, SAGT WARUM (Tobias 2026-12-01).
	// Der gemeinsame Client meldet jeden Fehlschlag als `wi:flow-fehler`. Vorher hatte
	// keiner der Aufrufer ein `.catch`, also tat der Klick nichts und niemand sagte es.
	// Die Zeile steht an EINER Stelle im Verlauf, nicht je Klick eine neue.
	function wipFlowFehlerClear() {
		var old = document.getElementById( 'wip_flow_fehler' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
	}
	function wipFlowFehler( detail ) {
		var art = ( detail && detail.error ) ? String( detail.error ) : 'netz';
		// SPRACHE (Tobias 2026-12-01, live gemessen): die Seite rendert absichtlich englisch
		// und holt ihre Sprache erst ueber uistrings. Ein Satz aus WIFlowConfig waere deshalb
		// immer englisch. Er kommt aus i18n, das nach dem Laden deutsch ist.
		var rueck = ( window.WIFlowConfig && window.WIFlowConfig.texte ) ? window.WIFlowConfig.texte : {};
		var satz;
		if ( 'challenge' === art ) {
			satz = i18n.flow_fehler_challenge || rueck.challenge || 'The security check did not come back. Your click was not lost, try again in a moment.';
		} else if ( 'netz' === art ) {
			satz = i18n.flow_fehler_netz || rueck.netz || 'No connection right now. Your click was not lost, try again in a moment.';
		} else if ( 'json' === art || 'html' === art ) {
			satz = i18n.flow_fehler_unlesbar || rueck.unlesbar || 'The answer was unreadable. Your click was not lost, try again in a moment.';
		} else {
			satz = i18n.flow_fehler_allgemein || rueck.fehler || 'That did not go through. Your click was not lost, try again in a moment.';
		}
		wipFlowFehlerClear();
		var line = document.createElement( 'div' );
		line.id = 'wip_flow_fehler';
		line.className = 'wip-flow-fehler';
		line.setAttribute( 'role', 'status' );
		line.textContent = satz;
		wipChatInsert( line );
		if ( line.scrollIntoView ) { line.scrollIntoView( { block: 'nearest' } ); }
	}
	document.addEventListener( 'wi:flow-fehler', function ( ev ) {
		wipFlowFehler( ev && ev.detail ? ev.detail : null );
	} );
	// Von einem Chip-Klick gerufen (siehe renderFlatOptions/renderAsk-Erweiterung unten):
	// merkt sich, welcher Schritt offen war und welcher Chip geklickt wurde.
	function wipNoteFlowChoice( chipId ) {
		if ( ! wipFlow || ! wipFlow.jetzt || ! chipId ) { return; }
		wipFlowStep = String( wipFlow.jetzt );
		wipFlowChoice = String( chipId );
	}
	// ---------------------------------------------------------------------------------
	// PHASE 2a — DIE REINE FLUSS-LOGIK (testbar, OHNE DOM).
	// Diese vier Funktionen entscheiden, welche Chips der Fluss zeigt, was ein Klick
	// meldet und was die dezente Zeile sagt. Sie sind die EINZIGE Wahrheit fuer beides:
	// der Browser ruft sie unten (renderFlowChips/renderFlatOptions), und
	// wi-flow-render.test.js zieht sie ZWISCHEN den beiden Marken direkt aus dieser
	// Datei und prueft sie ohne DOM und ohne Netz.
	// WIP-FLOW-PURE-BEGIN
	function wipFlowChipList( flow ) {
		var out = [];
		if ( ! flow || ! flow.chips || ! flow.chips.length ) { return out; }
		for ( var i = 0; i < flow.chips.length; i++ ) {
			var c = flow.chips[ i ];
			if ( ! c ) { continue; }
			var label = ( c.label == null ) ? '' : String( c.label ).trim();
			if ( ! label ) { continue; }
			out.push( { id: ( c.id == null ) ? '' : String( c.id ), label: label } );
		}
		return out;
	}
	// DIE FRAGE GEHOERT ZU IHREN CHIPS (Tobias 2026-12-03, an zwei Bildern gemessen).
	//
	// Bis heute setzte die Seite die Chips des REGISTERS unter die Frage des MODELLS:
	// oben "Was erzaehlt sie ihrer Freundin?" (Testimonial), unten die Zielgruppen-Chips.
	// Die Chips beantworteten also eine Frage, die gar nicht dastand.
	//
	// Der Vertrag ist jetzt: Chips nur als Paar. Entweder `say` + `options` aus der
	// Modellantwort (dann zeichnet die Seite gar keine Register-Chips), oder der Satz und
	// die Chips des offenen Register-Feldes — beide aus DEMSELBEN `flow.offen[0]`. Diese
	// Funktion ist die eine Stelle, die das Paar bildet; ohne Frage gibt es keinen Block.
	// Sie ist rein (kein DOM, kein Netz), damit der Test sie aus dem Datei-Text pruefen kann.
	function wipFlowChipBlock( flow ) {
		if ( ! flow || typeof flow !== 'object' ) { return null; }
		var offen = ( flow.offen && flow.offen.length ) ? flow.offen[ 0 ] : null;
		var frage = ( offen && offen.satz != null ) ? String( offen.satz ).trim() : '';
		if ( ! frage ) { return null; }
		// Die Chips kommen aus demselben Eintrag wie der Satz. Der Rueckfall auf flow.chips
		// gilt NUR fuer eine alte Relay-Fassung, die `offen[0].chips` gar nicht kennt (undefined).
		// Ein LEERES Array heisst: dieses Feld hat keine Chips, der Host tippt. Dann duerfen
		// die Chips des Schritts (etwa "Text zeigen") nicht unter einer fremden Frage stehen
		// (05.12.2026, im Lauf gemessen: "Wie heisst du als Gastgeber?" mit "Text zeigen").
		var quelle = ( offen && Array.isArray( offen.chips ) ) ? offen.chips : flow.chips;
		var chips = wipFlowChipList( { chips: quelle } );
		if ( ! chips.length ) { return null; }
		return { frage: frage, chips: chips };
	}
	// DIE AKTION DES SCHRITTS (Tobias 05.12.2026, Action-Modus). Der Schritt traegt sie im
	// Register (`flow.aktion`), die Flaeche liest sie und raet nichts. `keine` heisst Chat
	// und Chips wie bisher. Rein, damit wi-flow-render.test.js sie aus dem Datei-Text prueft.
	function wipFlowAktion( flow ) {
		var a = ( flow && flow.aktion != null ) ? String( flow.aktion ).trim() : '';
		return a || 'keine';
	}
	// Traegt dieser Schritt eine Flaeche statt einer Chip-Reihe? `fertig` traegt keine:
	// der Frontend-Agent sagt nie "Webinar ist fertig", nach der Uebergabe fuehrt der
	// Backend-Agent die Checkliste (Tobias 05.12.2026).
	function wipFlowHatPanel( flow ) {
		var a = wipFlowAktion( flow );
		return 'verbinden' === a || 'uebergeben' === a || 'texte' === a;
	}
	// DAS ECHO DER TIEFENFRAGE FUELLT DIE SEITE (Tobias 2026-12-03, auf Staging und Live
	// gemessen): das Modell gab bei der dritten Antwort kein Echo zurueck, sondern stellte
	// sofort die naechste Frage. Die Vorlage steht im Register (`flow.offen[0].echo` mit
	// `{wert}`); hier wird sie mit der Antwort gefuellt. Rein, damit der Test sie prueft.
	function wipEchoSatz( vorlage, wert ) {
		var v = ( vorlage == null ) ? '' : String( vorlage );
		var w = ( wert == null ) ? '' : String( wert ).replace( /^\s+|\s+$/g, '' );
		if ( ! v || ! w ) { return ''; }
		if ( v.indexOf( '{wert}' ) >= 0 ) { return v.replace( /\{wert\}/g, w ); }
		return v + ' ' + w;
	}
	// Braucht es die Fluss-Chips? Nur, wenn das Modell selbst KEINEN Chip liefert
	// (weder ask-Gruppen noch options), der Server eine Position samt Chips kennt UND die
	// eigene Fuehrung diesen Zug nicht schon selbst bestreitet (`guidedOwnsTurn`): ist das
	// Modell fertig/kuendigt an oder laeuft der „Anderer Kanal"-Dialog, setzt die Seite gleich
	// ihre eigene Chip-Reihe — dann fuellt der Fluss keine zweite daneben (F3 = nur die Luecke).
	//
	// Die Abschaltung aus `0b5661850` ist damit zurueckgenommen, aber NUR als Paar: es gibt
	// Register-Chips genau dann, wenn `wipFlowChipBlock` eine Frage dazu liefert.
	function wipFlowShouldRender( modelOptions, modelAsk, flow, guidedOwnsTurn ) {
		// EINE AKTION TRAEGT DIE FLAECHE, NICHT DIE CHIPS (Tobias 05.12.2026): an einem
		// Aktionsschritt zeichnet die Seite ihr Panel, keine zweite Chip-Reihe daneben.
		// `texte` fragt zuerst seine Felder (Art, Gastgeber, Angebot); solange eines offen
		// ist, gehoeren Frage und Chips dem Chat. `fertig` zeichnet gar nichts: der
		// Frontend-Agent sagt nie "Webinar ist fertig".
		var aktion = wipFlowAktion( flow );
		if ( 'keine' !== aktion ) {
			var hatOffen = !!( flow && flow.offen && flow.offen.length );
			if ( ! ( 'texte' === aktion && hatOffen ) ) { return false; }
		}
		// DIE ART-FRAGE IST PFLICHT (Tobias 2026-12-03, auf Staging gemessen): am Schritt
		// `texte` ist die Frage Live/Evergreen der einzige Weg nach vorn. Sagte das Modell
		// "das steht schon", unterdrueckte `guidedOwnsTurn` die Register-Chips, und die Seite
		// stand still (Bild: nur "Text zeigen" und "Text ändern"). Darum gewinnt hier das
		// Register, sobald das offene Feld die Art ist.
		var offenFeld = ( flow && flow.offen && flow.offen.length ) ? flow.offen[ 0 ] : null;
		if ( offenFeld && offenFeld.keys && offenFeld.keys.indexOf( 'webinar_type' ) >= 0 && offenFeld.chips && offenFeld.chips.length ) {
			return true;
		}
		if ( guidedOwnsTurn ) { return false; }
		if ( modelAsk && modelAsk.groups && modelAsk.groups.length ) { return false; }
		if ( modelOptions && modelOptions.length ) { return false; }
		return !! wipFlowChipBlock( flow );
	}
	// Was meldet ein Klick an den Server? Die Chip-ID, wenn bekannt — sonst das
	// sichtbare Label. So bleibt JEDER bestehende Aufrufer ohne IDs unveraendert.
	function wipFlowChipChoice( ids, index, label ) {
		if ( ids && ids[ index ] ) { return String( ids[ index ] ); }
		return ( label == null ) ? '' : String( label );
	}
	// WAS EIN CHIP GESCHRIEBEN HAT, KOMMT IN DIE FAKTEN (Tobias 2026-12-03, live gemessen).
	//
	// Der Relay schreibt den Wert eines geklickten Chips in seine eigene Faktenkopie und
	// schickt ihn als `flow.setzt` zurueck. Diese Seite uebernahm ihn nie, schickte beim
	// naechsten Zug also Fakten ohne ihn — und der Fluss fiel zurueck (gemessen an `type`:
	// Klick "Live", naechster Zug fragte die Art erneut). Hier steht die Auswahl: nur
	// Schluessel, die `facts` schon kennt. Was facts nicht fuehrt, legt auch kein Chip an.
	// Rueckgabe sind die GEAENDERTEN Schluessel, damit der Aufrufer nur die Zeilen neu
	// zeichnet, die sich wirklich bewegt haben.
	// STUFE 6b (05.12.2026): JEDER WERT TRAEGT SEINE HERKUNFT. Der Merge nimmt fuer Textfelder
	// nur host, chip, seite, abgeleitet und texter. Ein Wert mit quelle=modell faellt weg und
	// steht in `verworfen`. Fehlt die Herkunft (aelterer Relay), gilt der Wert wie bisher.
	var WIP_FLOW_QUELLEN = { host: 1, chip: 1, seite: 1, abgeleitet: 1, texter: 1 };
	// Was der Merge abgelehnt hat, zuletzt. Leer heisst: alles angenommen.
	var wipFlowVerworfen = [];
	function wipFlowSetztUebernehmen( facts, setzt, herkunft, verworfen ) {
		var geaendert = [];
		if ( ! facts || typeof facts !== 'object' || ! setzt || typeof setzt !== 'object' ) { return geaendert; }
		var hk = ( herkunft && typeof herkunft === 'object' ) ? herkunft : null;
		Object.keys( setzt ).forEach( function ( key ) {
			if ( ! Object.prototype.hasOwnProperty.call( facts, key ) ) { return; }
			if ( hk && hk[ key ] && typeof hk[ key ] === 'object' ) {
				var quelle = String( hk[ key ].quelle || '' );
				if ( quelle && ! WIP_FLOW_QUELLEN[ quelle ] ) {
					if ( verworfen && typeof verworfen.push === 'function' ) {
						verworfen.push( { key: key, grund: 'quelle_' + quelle } );
					}
					return;
				}
			}
			var val = setzt[ key ];
			if ( val === null || val === undefined ) { return; }
			if ( typeof val !== 'string' && typeof val !== 'number' && typeof val !== 'boolean' ) { return; }
			var text = String( val ).trim();
			if ( ! text ) { return; }
			var alt = ( facts[ key ] == null ) ? '' : String( facts[ key ] );
			if ( alt === text ) { return; }
			facts[ key ] = text;
			geaendert.push( key );
		} );
		return geaendert;
	}
	// Die dezente Zeile unter den Fluss-Chips. '' heisst: nichts zeigen.
	//
	// NEUE FORM (Tobias 2026-12-03): hoechstens der LETZTE geschaffene Streckenschritt mit
	// seiner Nummer — `3/10 · Zielgruppe`. Die frueheren Woerter (`step`/`done`) und die Liste
	// aller fertigen Schritte sind damit hinfaellig; `stepLabel`/`doneLabel` bleiben nur im
	// Aufrufvertrag, damit die beiden Aufrufer unveraendert weiterlaufen.
	//
	// Auf dem ERSTEN Bild ist die Zeile aus: ohne `flow` oder ohne einen fertigen Schritt gibt
	// die Funktion einen LEEREN String zurueck. Sie ist reiner Text, kein Link — der Aufrufer
	// setzt sie als `textContent` in ein `div`.
	//
	// `von` kommt aus dem Register (`flow.von`, heute 10), nie aus eigenem Zaehlen. Die Namen
	// kommen als Parameter herein (aus `oberflaeche.schritte`) — bewusst NICHT aus einer
	// aeusseren Variablen, damit diese Funktion aus dem Datei-Text allein auswertbar bleibt
	// (wi-flow-render.test.js).
	// EIN STAND, EINE REGEL (Tobias 2026-12-03): welche Felder eine angenommene Antwort
	// uebernimmt, entscheidet genau diese Funktion — fuer Wiederaufnahme, Chat und Klick.
	// Rein (kein DOM, kein Netz), damit wi-flow-render.test.js den Griff selbst prueft.
	// `stand` ist {flow, sprache, oberflaeche}; zurueck kommt ein NEUER Stand mit `geaendert`.
	// DERSELBE Gegenstand zeichnet nicht neu: der Chat gibt seine Antwort erst eigenhaendig
	// in den Client (der meldet sie als `wi:flow` zurueck), und ohne diesen Vergleich liefe
	// jede Antwort zweimal durch die Anzeige.
	function wipFlowStandUebernehmen( stand, flow, sprache, oberflaeche ) {
		var alt = ( stand && 'object' === typeof stand ) ? stand : {};
		var neu = {
			flow: alt.flow || null,
			sprache: alt.sprache || null,
			oberflaeche: alt.oberflaeche || null,
			geaendert: false
		};
		if ( flow && 'object' === typeof flow && flow.jetzt && ( alt.flow !== flow || flow.jetzt !== wipFlowGezeigt ) ) {
			neu.flow = flow;
			neu.geaendert = true;
		}
		if ( sprache && 'object' === typeof sprache && sprache.host && alt.sprache !== sprache ) {
			neu.sprache = sprache;
			neu.geaendert = true;
		}
		if ( oberflaeche && 'object' === typeof oberflaeche && alt.oberflaeche !== oberflaeche ) {
			neu.oberflaeche = oberflaeche;
			neu.geaendert = true;
		}
		return neu;
	}
	// DAS TOR VOR EINEM CHIP (Tobias 2026-12-03, auf Staging gemessen): ein Chip ist ein
	// Sende-Versuch. Ohne Einverstaendnis lief der Fluss trotzdem weiter, die Reihe war weg,
	// und der Host sah nichts. Dieselbe Pruefung wie im Sender, nur hier entschieden, damit
	// der Klick-Handler nichts nachbaut. Rueckgabe ist der Grund, '' heisst: durch.
	function wipChipTorGrund( zustand ) {
		var z = ( zustand && 'object' === typeof zustand ) ? zustand : {};
		if ( z.turnstileBlocked ) { return 'turnstile_blocked'; }
		if ( ! z.consent ) { return 'consent'; }
		if ( ! z.turnstileReady ) { return 'turnstile_wait'; }
		if ( z.busy ) { return 'busy'; }
		return '';
	}
	// WIP-FLOW-PURE-END
	// ---------------------------------------------------------------------------------
	// EINE FESTE TERMIN-ZEILE (Plan Schritt 6 "Termin", Tobias 2026-12-03).
	//
	// Die Einladung wird geschrieben, BEVOR der Host den Termin nennt (Register: `texte`
	// kommt vor `termin`). Das Modell schreibt den Termin darum nie aus. Hier wird er aus
	// den Fakten gerechnet und beim Zeigen, Mailen und Kopieren als feste Zeile eingesetzt —
	// kein zweiter Modellzug, und `lastContent` bleibt die reine Roh-Fassung (eine Wahrheit).
	//
	// Beide Funktionen sind rein (kein DOM, kein Netz, kein Zustand), damit
	// wi-flow-render.test.js sie direkt aus dem Datei-Text pruefen kann.
	// WIP-TERMIN-BEGIN
	function wipTerminZeileAusFacts( facts, loc ) {
		var f = ( facts && 'object' === typeof facts ) ? facts : {};
		var d = ( f.start_date == null ) ? '' : String( f.start_date ).replace( /^\s+|\s+$/g, '' );
		var t = ( f.start_time == null ) ? '' : String( f.start_time ).replace( /^\s+|\s+$/g, '' );
		if ( ! d || ! t ) { return ''; }
		// NUR ECHTE WERTE (Tobias 2026-12-03, auf Staging gemessen): das Modell legte die
		// Datumsantwort nach `start_time`, und die Zeile las "Termin: Donnerstag, 10.
		// Dezember 2026, Donnerstag, 10. Dezember 2026." Lieber keine Zeile als eine falsche:
		// sieht der eine Teil nicht nach Datum bzw. Uhrzeit aus, bleibt der Text, wie er ist.
		var datumPlausibel = /^\d{4}-\d{2}-\d{2}$/.test( d ) || /\d{1,2}\.\s*\d{1,2}\.?/.test( d ) || /(Januar|Februar|März|April|Mai|Juni|Juli|August|September|Oktober|November|Dezember|January|February|March|April|May|June|July|August|September|October|November|December)/i.test( d ) || /(Montag|Dienstag|Mittwoch|Donnerstag|Freitag|Samstag|Sonntag|Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday)/i.test( d );
		var zeitPlausibel = /^\d{1,2}[:.]\d{2}$/.test( t ) || /^\d{1,2}$/.test( t ) || /\d{1,2}\s*Uhr/i.test( t ) || /\d{1,2}([:.]\d{2})?\s*[ap]m/i.test( t );
		if ( ! datumPlausibel || ! zeitPlausibel ) { return ''; }
		var tag = ( loc == null ) ? '' : String( loc );
		// Beschriftung je Sprache. Diese fuenf Woerter sind zugleich das Erkennungsmuster
		// in wipMitTerminzeile() — eine Zeile, die so beginnt, gilt schon als Terminzeile.
		var label = 'Date';
		if ( /^de/i.test( tag ) ) { label = 'Termin'; }
		else if ( /^es/i.test( tag ) ) { label = 'Fecha'; }
		else if ( /^(it|pt|ca)/i.test( tag ) ) { label = 'Data'; }
		else if ( /^nl/i.test( tag ) ) { label = 'Datum'; }
		// Datum: ISO (2026-12-10) wird gerechnet, eine ausgeschriebene Form bleibt stehen.
		var datum = d;
		var dm = /^(\d{4})-(\d{2})-(\d{2})$/.exec( d );
		if ( dm ) {
			var dd = new Date( Number( dm[ 1 ] ), Number( dm[ 2 ] ) - 1, Number( dm[ 3 ] ), 12, 0, 0 );
			if ( ! isNaN( dd.getTime() ) ) {
				try {
					datum = new Intl.DateTimeFormat( tag || 'en', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' } ).format( dd );
				} catch ( e ) { datum = d; }
			}
		}
		// Uhrzeit: HH:MM wird gerechnet, eine ausgeschriebene Form bleibt stehen.
		var zeit = t;
		var tm = /^(\d{1,2}):(\d{2})$/.exec( t );
		if ( tm ) {
			var td = new Date( 2000, 0, 1, Number( tm[ 1 ] ), Number( tm[ 2 ] ), 0 );
			if ( ! isNaN( td.getTime() ) ) {
				try {
					zeit = new Intl.DateTimeFormat( tag || 'en', { hour: 'numeric', minute: '2-digit' } ).format( td );
					if ( /[ap]m/i.test( zeit ) ) { zeit = zeit.toLowerCase(); }
					if ( /^de/i.test( tag ) ) { zeit = zeit + ' Uhr'; }
				} catch ( e ) { zeit = t; }
			}
		}
		return label + ': ' + datum + ', ' + zeit;
	}
	function wipMitTerminzeile( text, zeile ) {
		var t = ( text == null ) ? '' : String( text );
		var z = ( zeile == null ) ? '' : String( zeile ).replace( /^\s+|\s+$/g, '' );
		if ( ! t || ! z ) { return t; }
		// NUR die Einladungs-Mail: Betreff ODER Button-Zeile. Kurze Kanaltexte (WhatsApp,
		// Status) tragen beides nicht und bleiben unangetastet.
		var istMail = /^\s*(Betreff|Subject)\s*:/mi.test( t ) || /^\s*(Button|CTA)\s*:/mi.test( t );
		if ( ! istMail ) { return t; }
		// EINE TERMINZEILE, GERECHNET (Tobias 2026-12-03, auf Staging gemessen): das Modell
		// schrieb "Mittwoch, 10. Dezember", der 10.12.2026 ist ein Donnerstag. Eine vorhandene
		// Zeile wird darum durch die gerechnete ersetzt, nicht stehen gelassen. Idempotent:
		// der zweite Durchlauf schreibt dieselbe Zeile.
		var vorhanden = /^([ \t]*)(Termin|Date|Fecha|Data|Datum)\s*:[^\n]*/mi;
		if ( vorhanden.test( t ) ) {
			return t.replace( vorhanden, function ( m, ws ) { return ws + z; } );
		}
		// Absaetze samt ihren Trennern, damit die uebrige Formatierung erhalten bleibt.
		var teile = t.split( /(\n[ \t]*\n+)/ );
		var ziel = -1;
		for ( var i = teile.length - 1; i >= 0; i -= 2 ) {
			var p = teile[ i ];
			if ( /(^|\n)\s*(Button|CTA)\s*:/i.test( p ) || /\[DEIN ANMELDE-LINK|Anmelde-Link|registration link|http/i.test( p ) ) {
				ziel = i;
				break;
			}
		}
		if ( ziel === -1 ) { return t.replace( /\s+$/, '' ) + '\n\n' + z; }
		teile.splice( ziel, 0, z, '\n\n' );
		return teile.join( '' );
	}
	// WIP-TERMIN-END
	// ---------------------------------------------------------------------------------
	// `flow.setzt` in DIE Fakten und in die Sitzung (Tobias 2026-12-03). Die Auswahl steht
	// in wipFlowSetztUebernehmen() oben; hier folgt der eine Griff, den JEDE angenommene
	// Fluss-Antwort nimmt: Zeilen zeichnen mit demselben Zeichner wie jede Modellantwort,
	// danach sichern — sonst fehlt der Wert nach F5 im naechsten Zug.
	function wipFlowSetztFakten( setzt, herkunft ) {
		// Was der Merge ablehnt, steht danach in `wipFlowVerworfen` (Stufe 6b). Die Seite kann
		// es zeigen oder zaehlen; der Wert selbst landet nie in den Fakten.
		var verworfen = [];
		var geaendert = wipFlowSetztUebernehmen( facts, setzt, herkunft, verworfen );
		wipFlowVerworfen = verworfen;
		if ( ! geaendert.length ) { return; }
		var teil = {};
		geaendert.forEach( function ( k ) { teil[ k ] = facts[ k ]; } );
		updateFacts( teil );
		wipSaveSession();
	}
	// ---------------------------------------------------------------------------------
	// DIE OBERFLAECHE IN EINER SPRACHE (Tobias 2026-10-06, am Screenshot gemessen).
	// Diese Funktion ERGAENZT applyUiStrings()/fetchUiStrings() — sie ersetzt sie NICHT. Sie
	// setzt aus der einen Relay-Quelle (`oberflaeche`) genau einmal alle sichtbaren Texte in
	// EINE Sprache: die Fluss-Zeile, die Fakten-Labels rechts und die Kopf-Labels der Leiste.
	// Die Modell-Chips bleiben unberuehrt — die kommen schon in der Host-Sprache aus dem Relay.
	function wipOberflaecheText( gruppe, key ) {
		if ( ! wipOberflaeche || ! wipOberflaeche[ gruppe ] ) { return ''; }
		var v = wipOberflaeche[ gruppe ][ key ];
		return ( v == null ) ? '' : String( v );
	}
	function wipSetText( selector, text ) {
		if ( ! text ) { return; }
		var el = document.querySelector( selector );
		if ( el ) {
			el.textContent = String( text );
			// DAUERHAFT, NICHT NUR EINMAL (Tobias 2026-10-06, live gemessen): der Knoten traegt
			// `data-i18n` und wurde von JEDEM Sprachpaket-Lauf wieder ueberschrieben — und das
			// Paket kennt z.B. `ready_hint` mit dem ENGLISCHEN Wert (ein deutsches wi-prompter-
			// Paket gibt es nicht). Ein Text, der aus dem Register kommt, darf nicht bei jedem
			// Sprachwechsel neu ueberschrieben werden. Darum wird die Marke hier entfernt: der
			// Register-Stand ist ab jetzt der einzige Schreiber dieses Knotens.
			if ( el.getAttribute( 'data-i18n' ) ) { el.removeAttribute( 'data-i18n' ); }
		}
	}
	function wipSetFactLabel( key, text ) {
		if ( ! text ) { return; }
		var row = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
		if ( ! row ) { return; }
		var lbl = row.querySelector( '.wip-fact-key span[data-i18n]' );
		if ( lbl ) {
			lbl.textContent = String( text );
			// Dauerhaft: siehe wipSetText() — der Register-Stand ist der einzige Schreiber.
			lbl.removeAttribute( 'data-i18n' );
		}
		// Der Stift daneben traegt dasselbe Label im aria-label und im title. Ohne diesen
		// Griff blieb dort die englische Fassung des ersten Renderns stehen (2026-12-04
		// im Waechter gemessen), waehrend die Zeile daneben schon deutsch war.
		var edit = row.querySelector( '.wip-fact-edit' );
		if ( edit ) {
			var prefix = edit.getAttribute( 'data-wip-edit-prefix' ) || '';
			if ( prefix ) {
				edit.setAttribute( 'aria-label', prefix + String( text ) );
				edit.setAttribute( 'title', prefix + String( text ) );
			}
		}
	}
	function wipApplyOberflaeche() {
		if ( ! wipOberflaeche || typeof wipOberflaeche !== 'object' ) { return; }
		var texte = wipOberflaeche.texte || {};
		var fakten = wipOberflaeche.fakten || {};
		// 1. Die Fakten-Labels rechts: der Register-Schluessel IST das data-fact der Zeile
		//    (topic, title, audience, participant_goal, start_timezone, ...).
		Object.keys( fakten ).forEach( function ( key ) {
			// Die Themen-Zeile wechselt mit der Rolle ("Thema" / "Thema des Kunden") — die
			// Kunden-Fassung kennt das Register nicht, darum bleibt sie stehen (siehe role-Pill).
			if ( 'topic' === key && roleInput && roleInput.value !== 'own' ) { return; }
			wipSetFactLabel( key, fakten[ key ] );
		} );
		// Sprache/Zeitzone: `fakten` traegt die volleren Register-Labels ("Sprache (aus deinem
		// Text erkannt)"); die kuerzeren `texte`-Fassungen greifen nur, falls die Fakten-Quelle
		// den Schluessel nicht kennt — die Zeile bleibt so in JEDEM Fall einsprachig.
		wipSetFactLabel( 'language', fakten.language || texte.language );
		wipSetFactLabel( 'start_timezone', fakten.start_timezone || texte.timezone );
		// 2. Die Kopf-Labels der Leiste.
		wipSetText( '.wip-sidebar-title', texte.noted );
		wipSetText( '#wip_facts_toggle', texte.show_all );
		wipSetText( '.wip-quality-title-text', texte.barometer );
		// Der Barometer-Satz ("Das reicht mir, um deine Texte zu schreiben …") kommt aus dem
		// Register statt aus dem gettext-Paket — sonst stand er als einziger englisch
		// (2026-10-06 im Live-Screenshot gesehen).
		//
		// ZWEI QUELLEN, EINE REGEL (Tobias 2026-10-06, live gemessen): der Knoten traegt seinen
		// englischen Text aus dem PHP-Render, und `texte.ready_hint` kommt erst mit der naechsten
		// Antwort. Ist das Register noch nicht da oder leer, bleibt deshalb NICHTS stehen statt
		// Englisch: der Knoten wird versteckt, bis ein deutscher Wert vorliegt — ein leerer
		// Hinweis ist besser als ein englischer in einem deutschen Gespraech.
		var rhText = texte.ready_hint || fakten.ready_hint || '';
		// OHNE REGISTER AUS DEM SPRACHPAKET (Tobias 2026-10-06): vor der ersten Antwort gibt
		// es kein `oberflaeche` — dann kommt der Satz aus `i18n`, das ihn seit heute DEUTSCH
		// kennt (die Uebersetzung fehlte vorher, deshalb stand er als einziger englisch).
		if ( ! rhText && i18n && i18n.ready_hint ) { rhText = String( i18n.ready_hint ); }
		var rhEl = document.getElementById( 'wip_ready_hint' );
		if ( rhEl ) {
			if ( rhText ) {
				rhEl.textContent = String( rhText );
				if ( rhEl.getAttribute( 'data-i18n' ) ) { rhEl.removeAttribute( 'data-i18n' ); }
				rhEl.setAttribute( 'data-wip-register', '1' );
			} else if ( ! rhEl.getAttribute( 'data-wip-register' ) ) {
				// Noch kein Register-Wert: den englischen Render nicht zeigen.
				rhEl.textContent = '';
			}
		}
	}
	// DIE FLUSS-ZEILE GEHOERT DEM STAND, NICHT DER CHIP-REIHE (Tobias 2026-12-03, auf
	// Staging gemessen). clearInlineChoices() raeumt die Reihe weg — danach war die Zeile
	// ganz fort, obwohl der Fluss weitergezogen war. Jetzt zeichnet diese EINE Stelle sie
	// aus dem angenommenen Stand: hoechstens eine Zeile, nie ein Stau.
	// ANDERER KANAL (Tobias 2026-09-11): Merker für den mehrfach benutzbaren Chip „Anderer
	// Kanal". Er wird beim Chip-Klick gesetzt und bleibt stehen, bis das Modell fertig gefragt
	// ist — dann startet die Erzeugung mit type='custom'. Ueberlebt das Neuladen
	// (wipSaveSession), damit ein F5 mitten im Kanal-Dialog den Faden nicht verliert.
	// PRUEFER-BEFUND F3 (2026-09-11): KEIN Vergleichsanker mehr auf den Kanalnamen. Der alte
	// Anker (`!== wipCustomPrevChannel`) liess einen zweiten Lauf desselben Kanals ins Leere
	// laufen — der Merker allein plus „Modell fertig" genuegt.
	var wipCustomPending = false;
	// PRUEFER-BEFUND F1 (2026-09-11, MITTEL): der Kanalname, der beim Klick auf „Anderer Kanal"
	// bereits bekannt war (facts.channel, normalisiert). A2 laesst facts.channel bewusst stehen,
	// damit ein spaeterer normaler Kanal seine Kanal-Zeile nicht verliert. Folge: wipCustomHasChannel
	// hielt einen ALTEN Kanal faelschlich fuer „gerade gesetzt" und der Trigger startete schon
	// mitten in einer Rueckfrage ohne '?' („Nenn mir bitte noch den Kanalnamen.") mit dem alten
	// Wert (z. B. linkedin). Nur ein facts.channel, das sich von DIESEM Stand unterscheidet, ist
	// ein frisch genannter Kanal. Ueberlebt das Neuladen (wipSaveSession), sonst oeffnete F5
	// mitten im Kanal-Dialog die Luecke wieder.
	var wipCustomChannelBefore = '';
	// DETERMINISTISCHE FELD-ZUORDNUNG (Tobias 2026-09-10): welches facts-Feld der Assistent mit
	// seiner letzten Frage offen hat (data.data.ask_field vom Server). Der Browser schickt es beim
	// naechsten Zug als pending_field mit; der Server traegt die Host-Antwort dann bestimmt in
	// genau dieses Feld ein. Wird von jeder Antwort neu gesetzt; seit dem Bonus-Interview
	// (Tobias 2026-09-11) ueberlebt er das Neuladen (wipSaveSession), damit eine offene
	// Bonus-Frage nach F5 nicht die Zuordnung verliert.
	var wipPendingField = '';
	// BONUS-INTERVIEW IM CHAT (Tobias 2026-09-11): die drei Bonus-Fragen
	// (testimonial_line / opening_hook / usp) laufen nicht mehr als statisches Formular,
	// sondern einzeln nacheinander im Chat. wipBonusStarted = Intro + erster Modell-Zug
	// sind raus; wipBonusActive = das Interview laeuft (jede Antwort ist Teil davon, und
	// jede Anfrage traegt bonus_phase=1); wipBonusDone = alle drei durch, der Weiter-Knopf
	// (bzw. der gefuehrte WordPress-Dialog) darf erscheinen. Alles drei ueberlebt das
	// Neuladen, damit nach F5 kein ZWEITES Interview startet.
	var wipBonusStarted = false;
	var wipBonusActive = false;
	var wipBonusDone = false;
	// Tobias 2026-11-28: der Schritt "Der Grund zu kommen" startet sein Interview selbst,
	// sobald der Fluss ihn erreicht — auch nach einem Neuladen und auch dann, wenn kein
	// Text-Ereignis ihn angestossen hat. Der Merker verhindert, dass mehrere Fluss-Ereignisse
	// mehrere stille Start-Zuege planen.
	var wipBonusAutoTried = false;
	var wipTextAutoTried = false;
	// Der Intro-Satz des Schritts wird EINMAL in der Sprache des Gespraechs geholt, bevor er
	// im Verlauf steht (Tobias 2026-11-29, live gemessen: "Your title and your invitation are
	// in place" mitten im deutschen Gespraech). Das Sprachpaket der Seite war zu diesem
	// Zeitpunkt noch englisch, weil die Seite englisch aufgebaut wurde.
	var wipBonusLangDone = false;
	// Pruefer-Befund #4 (2026-09-11): ein einziger automatischer zweiter Anlauf fuer den
	// stillen Start-Zug. Danach ein Chip "Nochmal versuchen" — kein endloser Automatismus.
	var wipBonusStartRetries = 0;

	// Cloudflare Turnstile — "bevor er den ersten Klick absendet" (Tobias). Ohne hinterlegten
	// Site-Key bleibt turnstileReady von Anfang an true (Seite laeuft normal weiter, siehe
	// wi_prompter_turnstile_gate() auf dem Server, das dann als No-Op durchlaesst).
	var turnstileSiteKey = cfg.turnstileSiteKey || '';
	var turnstileReady = ! turnstileSiteKey;
	var turnstileToken = '';
	var turnstileWidgetId = null;
	// KEIN EINMAL-MERKMAL MEHR (Tobias 2026-11-28, live gemessen): vorher trug nur der
	// ALLERERSTE Zug der Seite ein Token. Ein Token lebt aber
	// 300 Sekunden und laesst sich genau einmal pruefen (Cloudflare). Wer die Seite ueber
	// Nacht offen liess, schickte danach fuer immer ein leeres Feld und bekam "bitte noch
	// einmal senden", was nie gelingen konnte. Jetzt traegt jeder Zug das aktuelle Token;
	// fehlt es, holt der Client vorher ein frisches (turnstileRequestToken).
	var turnstileRenewCount = 0;      // hoechstens drei stille Erneuerungen je Seitenaufruf
	var turnstileRefreshWaiters = []; // offene Zusagen auf ein frisches Token
	// Die Sprache, mit der die Kachel GERADE gerendert ist (null = noch nicht gerendert).
	// refreshTurnstileLanguage() vergleicht damit und rendert nur bei echter Aenderung neu.
	var turnstileLanguageRendered = null;
	// Ein Besuch, den der Server schon als geprueft fuehrt, wird nicht noch einmal gefragt
	// (Tobias 2026-11-29). Die Pruefung gilt je BESUCH, nicht je Anfrage (siehe
	// wi_prompter_turnstile_gate()); trotzdem wartete der Rueckkehrer bisher auf ein Widget,
	// obwohl der Server ihn laengst durchliesse. Das kostete Wartezeit und sperrte jeden
	// automatisierten Prueflauf aus, der das Besuchs-Cookie hat, aber kein Token bekommt.
	// Der Client fragt deshalb EINMAL nach; die Antwort ist die einzige Wahrheit.
	var turnstileVisitChecked = false;
	// One early proof per page load (see verifyVisit below). A retry is allowed after a
	// network failure, never after an answer, so the endpoint is not hammered.
	var verifyVisitSent = false;
	// DERSELBE RIEGEL WIE BEI DER ZUSTIMMUNG (Tobias 13.08.2026, woertlich: "genauso den chat
	// sperren wie bei consens when nicht akzeptiert"). Kein neuer Mechanismus: der Riegel
	// existiert, sperrt das Eingabefeld, nennt den Grund und ist dem Besucher vertraut — er
	// bekommt hier nur einen anderen Satz.
	//
	// Erkannt wird NICHT der Browser (das waere Raterei), sondern der Zustand: nach Ablauf der
	// Gnadenfrist ist kein Nachweis angekommen, oder der Rahmen hat selbst einen Fehler
	// gemeldet. Trifft der Nachweis spaeter doch noch ein, faellt der Riegel von selbst wieder
	// (der Rueckruf setzt ihn zurueck und ruft updateComposerLock erneut) — eine langsame
	// Leitung sperrt also niemanden dauerhaft aus.
	//
	// Warum das die frueher bewusst gewaehlte Nachsicht ersetzt ("nicht die Seite lahmlegen",
	// 30.07.): sie hat nicht durchgelassen, sie hat nur den Aufprall verschoben. Am 13.08. hat
	// ein Gastgeber eine halbe Stunde geschrieben, ist erst am Ende gegen die Wand gelaufen und
	// hat den Browser geschlossen — im privaten Fenster nimmt das den ganzen Verlauf mit. Ein
	// Riegel am Anfang kostet ihn zehn Sekunden, das Durchlassen hat ihn eine halbe Stunde und
	// seine Arbeit gekostet.
	var turnstileBlocked = false;

	// Tobias 2026-07-30 (dringend, "und jetzt blockiert" — Sackgasse live gefunden): vorher machte
	// dies das Eingabefeld UND den Absende-Pfeil per `disabled`-Attribut unbenutzbar. Ein
	// deaktivierter Pfeil nimmt aber gar keine Klicks mehr an — der Grund fuer die Sperre (das
	// Haekchen, zwei Bildschirmhoehen weiter oben) blieb dadurch unsichtbar, und ein Chip-Klick
	// (der nur den Text einfuellt, siehe wireExampleChips) fuehrte in eine Sackgasse ohne Erklaerung.
	// Jetzt: das Feld bleibt IMMER beschreibbar (auch ohne Haekchen — DHH R3: "Feld bleibt
	// beschreibbar"), der Pfeil bleibt IMMER klickbar (nur optisch gedimmt via CSS-Klasse, kein
	// `disabled`), und der Klick selbst zeigt den Grund + springt zum Haekchen (siehe
	// wipPromptForConsent() direkt darunter, aufgerufen aus sendChat()).
	function updateComposerLock() {
		var locked = ! ( consentBox && consentBox.checked ) || ! turnstileReady || turnstileBlocked;
		var composerEl = chatInput.closest ? chatInput.closest( '.wip-composer' ) : null;
		if ( composerEl ) { composerEl.classList.toggle( 'is-locked', locked ); }
		chatSend.classList.toggle( 'is-locked', locked );
		// Der Grund steht im Aufsatz des Pfeils — und der gesperrte Nachweis geht der fehlenden
		// Zustimmung vor: ein Haekchen zu setzen hilft nicht, solange gar nichts gesendet
		// werden kann.
		chatSend.title = locked ? ( turnstileBlocked ? ( i18n.turnstile_blocked || '' ) : ( ! turnstileReady ? ( i18n.turnstile_wait || '' ) : ( i18n.consent_required || '' ) ) ) : ( i18n.submit_label || '' );
	}

	// Der Riegel zeigt sich von selbst, sobald er zuschnappt — nicht erst beim ersten
	// Sendeversuch. Genau das ist "im Voraus": der Satz steht da, waehrend der Gastgeber noch
	// die Seite liest, nicht nach einer halben Stunde Arbeit.
	function wipShowTurnstileBlocked() {
		if ( ! turnstileBlocked ) { return; }
		setError( i18n.turnstile_blocked || '' );
	}

	// Klick auf den gesperrten Pfeil (oder Sende-Versuch) zeigt den Grund UND springt zum Haekchen —
	// "wo man klickt", nicht nur oben im Chat (Tobias 2026-07-30).
	function wipPromptForConsent() {
		setError( i18n.consent_required );
		if ( consentBox ) {
			try { consentBox.focus(); } catch ( eFocus ) { /* ignore */ }
			if ( consentBox.scrollIntoView ) {
				try { consentBox.scrollIntoView( { behavior: 'smooth', block: 'center' } ); } catch ( eScroll ) { consentBox.scrollIntoView(); }
			}
		}
	}

	/**
	 * DAS TOR VOR EINEM CHIP (Tobias 2026-12-03, auf Staging gemessen).
	 *
	 * Ein Chip-Klick ist ein Sende-Versuch und nimmt dieselbe Pruefung wie der Absende-Pfeil:
	 * Einverstaendnis, gesperrter Nachweis, kein laufender Zug. Ohne diese Zeile raeumte der
	 * Klick die Reihe weg und rief den Fluss, obwohl sendChat() danach abbrach — der Host sah
	 * nichts und der Schritt war fort. Der Grund wird gezeigt, die Reihe bleibt stehen.
	 *
	 * @return {boolean} true, wenn der Klick weiterlaufen darf.
	 */
	function wipChipTor() {
		var grund = wipChipTorGrund( {
			turnstileBlocked: turnstileBlocked,
			consent: !! ( consentBox && consentBox.checked ),
			turnstileReady: turnstileReady,
			busy: !! ( wipGenerating || wipTurnBusy ),
		} );
		if ( 'turnstile_blocked' === grund ) { wipShowTurnstileBlocked(); }
		else if ( 'consent' === grund ) { wipPromptForConsent(); }
		else if ( 'turnstile_wait' === grund ) { setError( i18n.turnstile_wait ); }
		return '' === grund;
	}

	// Tobias 2026-07-31 ("der Block hat seine Aufgabe erledigt ... danach nimmt er nur noch Platz
	// weg"): sobald zugestimmt wurde, klappt der ganze Satz-plus-Haekchen-Block zu einer einzigen
	// Zeile zusammen — Gespraechsverlauf und Eingabefeld ruecken ohne Scrollen ins Bild. "Das
	// Widerrufen ist keine Nettigkeit, es ist die Bedingung": ein Klick auf die eingeklappte Zeile
	// zeigt den vollen Satz wieder, das Haekchen bleibt bedienbar (abwaehlen sperrt den Chat wieder
	// wie eh und je, dieselbe updateComposerLock()). Ohne Zustimmung bleibt IMMER alles offen und
	// lesbar — collapsed wird nur mit `true` aufgerufen, wenn wirklich zugestimmt ist.
	function wipApplyConsentCollapse( collapsed ) {
		var row = document.querySelector( '.wip-consent-row' );
		var collapsedEl = document.getElementById( 'wip_consent_collapsed' );
		if ( ! row || ! collapsedEl ) { return; }
		var reallyCollapsed = collapsed && !! ( consentBox && consentBox.checked );
		row.hidden = reallyCollapsed;
		collapsedEl.hidden = ! reallyCollapsed;
	}

	if ( consentBox ) {
		consentBox.addEventListener( 'change', function () {
			setError( '' );
			updateComposerLock();
			// Abwaehlen (Widerruf) klappt sofort wieder auf — "sie muss auffindbar bleiben, nur
			// nicht im Weg stehen" gilt nur, SOLANGE das Haekchen gesetzt ist.
			wipApplyConsentCollapse( consentBox.checked );
			// WIDERRUF BEENDET DEN FOKUS (Tobias 2026-11-27): ist der Fokusmodus an, waere die
			// Zustimmungs-Zeile ausgeblendet und das gerade abgewaehlte Haekchen unsichtbar —
			// dieselbe Sackgasse wie beim Start ohne Haekchen. Also zurueck auf die normale
			// Seite, wo die Zeile samt Haekchen steht.
			if ( ! consentBox.checked && wipFocusWrap && wipFocusWrap.classList.contains( 'wip-focus' ) ) {
				wipSetFocus( false );
			}
			// PRUEFER-BEFUND B2 (2026-08-25): wurde eine Winkel-Kachel vor dem Haekchen geklickt,
			// kehrte wipMaybeFetchDirections() am Consent-Gate zurueck. Jetzt nach jeder Aenderung
			// erneut versuchen — ohne Zustimmung kehrt die Funktion selbst zurueck (Gate), mit
			// Zustimmung laedt sie nach, und das Merkzeichen verhindert Doppel-/Parallel-Abrufe.
		wipMaybeFetchDirections();
			wipSaveSession();
		} );
	}
	var consentCollapsedEl = document.getElementById( 'wip_consent_collapsed' );
	if ( consentCollapsedEl ) {
		consentCollapsedEl.addEventListener( 'click', function () {
			wipApplyConsentCollapse( false );
			var row = document.querySelector( '.wip-consent-row' );
			if ( row && row.scrollIntoView ) {
				try { row.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); } catch ( eScroll2 ) { row.scrollIntoView(); }
			}
		} );
	}

	/**
	 * One proof per page load (Tobias 2026-11-09): the server decides whether a visit has
	 * passed the check, so the browser hands it the one token it has, right after Turnstile
	 * produced it. Without this call the first three cheap requests (strings, topics) would
	 * answer "not verified" and the page would look poorer for a moment. A visitor who never
	 * gets a token is not blocked here; the gate on the first AI call stays the wall.
	 */
	function verifyVisit( token ) {
		if ( ! turnstileSiteKey || ! token || verifyVisitSent ) { return; }
		verifyVisitSent = true;
		var fd = new FormData();
		fd.append( 'action', 'wi_prompter_verify' );
		fd.append( 'nonce', nonce );
		fd.append( 'cf_turnstile_token', token );
		fetch( ajaxUrl, { method: 'POST', body: fd } ).catch( function () {
			verifyVisitSent = false; // network only: next token may try again
		} );
	}

	/**
	 * Die Bestaetigungskachel in der Sprache der Oberflaeche neu aufbauen.
	 *
	 * turnstile.render() backt `language` beim Rendern ein; ein spaeterer Wechsel braucht
	 * deshalb remove() und ein neues render(). Ohne diesen Nachlauf blieb die Kachel nach
	 * einem Sprachwechsel in der alten Sprache stehen, waehrend die Seite schon umgestellt war.
	 */
	function refreshTurnstileLanguage() {
		if ( ! turnstileSiteKey || ! window.turnstile ) { return; }
		if ( null == turnstileWidgetId ) { return; }
		var wanted = turnstileLanguage( uiLocale );
		if ( wanted === turnstileLanguageRendered ) { return; }
		try { window.turnstile.remove( turnstileWidgetId ); } catch ( eTsRefresh ) { /* ignore */ }
		turnstileWidgetId = null;
		turnstileToken = '';
		turnstileReady = false;
		updateComposerLock();
		initTurnstile();
	}

	function initTurnstile() {
		// Ein geprueftes Besuchs-Cookie braucht keine Kachel (siehe turnstileVisitChecked).
		if ( turnstileVisitChecked ) { return; }
		var mount = document.getElementById( 'wip_turnstile' );
		if ( ! turnstileSiteKey || ! mount || ! window.turnstile || null !== turnstileWidgetId ) {
			return;
		}
		turnstileLanguageRendered = turnstileLanguage( uiLocale );
		turnstileWidgetId = window.turnstile.render( mount, {
			sitekey: turnstileSiteKey,
			// Die Sprache der Kachel, aus der Oberflaeche und nicht aus dem Browser.
			// Siehe TURNSTILE_LANGUAGES oben und refreshTurnstileLanguage().
			language: turnstileLanguageRendered,
			// NICHT size: 'invisible' — das ist kein gueltiger Wert (gueltig sind nur 'normal',
			// 'flexible', 'compact'). render() warf daran, der Rueckruf feuerte nie, der Token
			// blieb leer, und JEDER Besucher bekam auf seine ERSTE Nachricht eine Absage.
			// Unsichtbar bleibt es trotzdem: 'interaction-only' zeigt das Feld nur dann, wenn
			// Cloudflare wirklich eine Handlung braucht.
			appearance: 'interaction-only',
			// execution: 'execute' gehoert zum execute()-Aufruf am Ende dieser Funktion (Tobias
			// 13.08.2026, in seiner Konsole belegt: "Call to execute() on a widget that is
			// already executing"). Ohne diese Zeile startet render() den Nachweis SOFORT selbst,
			// und der Aufruf darunter ist dann ein zweiter Start auf demselben Widget. Mit ihr
			// wartet das Widget, bis es gerufen wird — ein Start statt zwei.
			execution: 'execute',
			callback: function ( token ) {
				turnstileToken = token || '';
				turnstileReady = true;
				// Doch noch angekommen: der Riegel faellt wieder. Eine langsame Leitung, die
				// die Gnadenfrist reisst, sperrt damit niemanden dauerhaft aus.
				turnstileBlocked = false;
				setError( '' );
				updateComposerLock();
				verifyVisit( turnstileToken );
				turnstileSettle( turnstileToken );
			},
			'error-callback': function () {
				// Der Rahmen meldet selbst, dass er nicht durchkommt (Netzwerk, Blocker, oder
				// wie am 13.08. ein privates Safari-Fenster, das ihm die Rueckmeldung sperrt).
				// Frueher lief die Seite hier bewusst weiter und der Server sagte spaeter ab.
				// Das hat den Aufprall nur verschoben — jetzt greift derselbe Riegel wie bei
				// fehlender Zustimmung, sofort und mit einem Satz, der den Ausweg nennt.
				turnstileToken = '';
				turnstileReady = true;
				turnstileBlocked = true;
				turnstileSettle( '' );
				updateComposerLock();
				wipShowTurnstileBlocked();
			},
			'expired-callback': function () {
				// EIN ABGELAUFENES TOKEN WIRD ERSETZT (Tobias 2026-11-28): vorher wurde es nur
				// geleert, und danach hatte die Seite keines mehr. Jetzt laeuft die Pruefung
				// unsichtbar nach; das Widget erscheint dabei nur, wenn Cloudflare wirklich
				// eine Handlung braucht (appearance: 'interaction-only').
				turnstileToken = '';
				if ( turnstileRefreshWaiters.length ) { return; } // Erneuerung laeuft schon
				if ( turnstileBlocked ) { return; }
				if ( turnstileRenewCount >= 3 ) { return; }
				turnstileRenewCount++;
				turnstileRequestToken( 8000 ).then( function ( fresh ) {
					if ( ! fresh ) { return; }
					// Belegbar ohne Klick: in der Konsole steht die Erneuerung, am Element
					// steht data-token-state="fresh" (siehe Pruefplan, Fall 2).
					try { console.debug( 'WI Prompter: Turnstile token renewed (' + turnstileRenewCount + ')' ); } catch ( eDbg ) { /* ignore */ }
					var mountEl = document.getElementById( 'wip_turnstile' );
					if ( mountEl && mountEl.dataset ) { mountEl.dataset.tokenState = 'fresh'; }
				} );
			}
		} );
		try { window.turnstile.execute( turnstileWidgetId ); } catch ( eTs ) { /* ignore */ }
	}

	/**
	 * Loest alle offenen Zusagen auf ein frisches Token.
	 *
	 * @param {string} token Das frische Token, oder '' wenn keines kam.
	 */
	function turnstileSettle( token ) {
		var waiting = turnstileRefreshWaiters;
		turnstileRefreshWaiters = [];
		for ( var i = 0; i < waiting.length; i++ ) {
			try { waiting[ i ]( token || '' ); } catch ( eSettle ) { /* ignore */ }
		}
	}

	/**
	 * Holt ein frisches Token: reset + execute, hoechstens `timeoutMs`.
	 *
	 * Cloudflare erneuert ein Token nur ueber das Widget. `reset` macht das alte ungueltig,
	 * `execute` startet die Pruefung neu; ihr Ergebnis kommt im callback oben und loest
	 * die Zusage hier auf. Laeuft schon eine Pruefung ("already executing"), wartet diese
	 * Funktion einfach auf deren callback.
	 *
	 * @param {number} timeoutMs Obergrenze; danach geht es ohne Token weiter.
	 * @return {Promise<string>} Frisches Token oder ''.
	 */
	function turnstileRequestToken( timeoutMs ) {
		if ( ! turnstileSiteKey ) { return Promise.resolve( '' ); }
		if ( ! window.turnstile || null === turnstileWidgetId ) { return Promise.resolve( turnstileToken || '' ); }
		return new Promise( function ( resolve ) {
			var done = false;
			function finish( token ) {
				if ( done ) { return; }
				done = true;
				resolve( token || '' );
			}
			turnstileRefreshWaiters.push( finish );
			try { window.turnstile.reset( turnstileWidgetId ); } catch ( eReset ) { /* ignore */ }
			try { window.turnstile.execute( turnstileWidgetId ); } catch ( eExec ) { /* laeuft schon; callback loest auf */ }
			window.setTimeout( function () { finish( turnstileToken || '' ); }, timeoutMs || 5000 );
		} );
	}

	if ( turnstileSiteKey ) {
		// Erst fragen, ob dieser Besuch schon geprueft ist, dann erst die Kachel starten.
		// Antwortet der Server mit "verified", bleibt die Kachel aus und der Composer ist
		// sofort offen. Antwortet er nicht oder mit nein, laeuft alles wie bisher.
		var startTurnstileWidget = function () {
			if ( turnstileVisitChecked ) { return; }
			var wipTsTries = 0;
			var wipTsPoll = window.setInterval( function () {
				wipTsTries++;
				if ( window.turnstile ) {
					window.clearInterval( wipTsPoll );
					initTurnstile();
				} else if ( wipTsTries > 100 ) { // ~20s durchprobiert, dann aufgeben statt haengen bleiben
					window.clearInterval( wipTsPoll );
				}
			}, 200 );
		};
		var fdStatus = new FormData();
		fdStatus.append( 'action', 'wi_prompter_visit_status' );
		fdStatus.append( 'nonce', nonce );
		fetch( ajaxUrl, { method: 'POST', body: fdStatus } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				if ( data && data.success && data.data && data.data.verified ) {
					turnstileVisitChecked = true;
					turnstileReady = true;
					setError( '' );
					updateComposerLock();
					return;
				}
				startTurnstileWidget();
			} )
			.catch( startTurnstileWidget );
		// Kurze Gnadenfrist statt endlosem Warten, falls Turnstile gar nicht laedt (Netzwerk,
		// Blocker). Bis 13.08.2026 wurde danach einfach durchgelassen — und genau dieses
		// Durchlassen ist die halbe Stunde, die ein Gastgeber verloren hat: die Seite sah heil
		// aus, der Server sagte erst beim Senden ab, und der Sammeltext verriet den Grund nicht.
		//
		// Seit 18.08.2026 entscheidet der TOKEN, nicht die Uhr — und es wird NICHT mehr
		// "blockiert" behauptet, wenn nach der Frist keiner da ist. Ein fehlender Token nach
		// 12 s ist kein Beweis fuer eine Blockade: ein normales Safari kann einfach langsam
		// sein oder noch auf die Interaktion am Kasten warten. Falsch "blockiert" zu melden
		// hiesse einem ganz normalen Gastgeber, sein Browser/Fenster sei das Problem und er
		// muesste wechseln — genau der Vorwurf, der am 18.08.2026 in einem normalen Safari
		// auftauchte. Echte Blockaden meldet allein der 'error-callback' oben.
		//
		// Also bleibt der Riegel nach der Frist einfach ehrlich in "laeuft noch" (turnstileReady
		// bleibt false, Grundtext = turnstile_wait). Kommt der Token spaeter doch, oeffnet der
		// Rueckruf oben wieder; kommt er nie, sagt der Server beim ersten Sendeversuch klar
		// "Sicherheitspruefung ist noch nicht fertig" (turnstile_gate). Die Sperre sitzt so
		// weiterhin von Anfang an, nur ohne die falsche Beschuldigung.
		window.setTimeout( function () {
			if ( turnstileToken ) { return; }
			updateComposerLock();
		}, 12000 );
	}

	updateComposerLock();

	function sendDropoffBeacon() {
		if ( dropoffSent || ! navigator.sendBeacon || ! consentBox || ! consentBox.checked ) {
			return;
		}
		dropoffSent = true;
		var fd = new FormData();
		fd.append( 'action', 'wi_prompter_dropoff' );
		fd.append( 'nonce', nonce );
		fd.append( 'funnel_stage', funnelStage );
		fd.append( 'turns', String( turnCount ) );
		navigator.sendBeacon( ajaxUrl, fd );
	}
	window.addEventListener( 'pagehide', sendDropoffBeacon );
	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'hidden' ) { sendDropoffBeacon(); }
	} );

	var history = [];
	// Wie viele Verlaufs-Eintraege mitreisen. Zehn Eintraege sind FUENF Wechsel — das ist
	// Absicht und bleibt so: je mehr eigene Prosa-Antworten das Modell im Zusammenhang sieht,
	// desto haeufiger vergisst es die JSON-Huelle (E-091, am oeffentlichen Lernbuch gemessen:
	// Zug 1-3 = 17 % Ausfall, Zug 4-7 = 46 %, Zug 8-12 = 50 %). Groesser machen waere also
	// genau die falsche Richtung.
	var WIP_HISTORY_KEEP = 10;
	// Ab wann ein herausgefallener eigener Beitrag als Konzept gilt und nicht als Zwischenruf.
	var WIP_HISTORY_ANCHOR_MIN = 200;
	// Deckel, damit ein sehr langer Einwurf nicht bei jedem weiteren Zug voll mitreist.
	var WIP_HISTORY_ANCHOR_MAX = 6000;

	/**
	 * Der Verlauf, wie er mit einem Zug mitreist: das Fenster der letzten Eintraege — und davor
	 * der erste ausfuehrliche eigene Beitrag des Gastgebers, sobald er herausgefallen ist.
	 *
	 * DER BELEGTE SCHADEN (E-163, 13.08.2026, echte Gastgeberin auf der oeffentlichen Seite,
	 * Sitzung 506db2b808dc, im oeffentlichen Lernbuch nachgezaehlt):
	 * Sie fuegte im ERSTEN Zug ihr fertig ausformuliertes Konzept ein. Jeder Zug legt zwei
	 * Eintraege ab (ihren und die Antwort), das Fenster fasst zehn:
	 *
	 *   Zug 5 (17:20:25)  Eintraege  1..9   ihr Konzept ist dabei
	 *   Zug 6 (17:20:38)  Eintraege  2..11  ihr Konzept ist DRAUSSEN
	 *   Zug 7 (17:22:05)  Eintraege  4..13  sie schreibt "bitte lese das oben aus dem verlauf"
	 *
	 * Genau in dem Zug, in dem sie darum bat, war ihr Text seit zwei Zuegen nicht mehr dabei.
	 * Das Modell hat nicht vergessen — es hat ihn nie bekommen. Sie musste dasselbe Konzept ein
	 * zweites Mal einfuegen (Zug 8), und erst da stand alles in der Faktenleiste.
	 *
	 * Bewusst NUR ein Beitrag des Gastgebers, nie eine Antwort des Modells: eigene Prosa im
	 * Zusammenhang ist genau das, was die Huelle kostet (E-091 oben). Und bewusst nur EINER,
	 * damit der Zusatz gedeckelt bleibt.
	 */
	function wipHistoryForRequest() {
		// DIE REGISTER-FRAGEN REISEN NICHT MIT (05.12.2026): sie stehen im Verlauf, damit sie
		// nach einem Neuladen wieder dastehen. Fuer den Modell-Auftrag sind sie Oberflaeche;
		// sie wuerden die letzten zehn Zuege halbieren.
		var chat = history.filter( function ( t ) { return t && ! t.flow; } );
		var keep = chat.slice( -WIP_HISTORY_KEEP );
		if ( chat.length <= WIP_HISTORY_KEEP ) { return keep; }
		var dropped = chat.slice( 0, chat.length - WIP_HISTORY_KEEP );
		// Der ERSTE ausfuehrliche Beitrag, nicht der laengste. Zwei Gruende, beide am 13.08. auf
		// dem Pruefserver an der echten Seite gemessen: er ist die Eroeffnung — das, was der
		// Gastgeber als Aufgabe hingelegt hat —, und er bleibt ueber das ganze Gespraech DERSELBE.
		// Mit "der laengste" wanderte der Anker mit: in einer Registerkarte mit mitgebrachtem
		// Gespraech hielt er einen alten, laengeren Beitrag fest, waehrend die frische Eroeffnung
		// trotzdem herausfiel. Genau der Fall, den diese Funktion verhindern soll.
		var best = '';
		for ( var i = 0; i < dropped.length; i++ ) {
			var turn = dropped[ i ];
			if ( ! turn || 'user' !== turn.role ) { continue; }
			var text = ( turn.content || '' ).toString();
			if ( text.length >= WIP_HISTORY_ANCHOR_MIN ) { best = text; break; }
		}
		if ( ! best ) { return keep; }
		if ( best.length > WIP_HISTORY_ANCHOR_MAX ) {
			// An der letzten Wortgrenze abschneiden, damit kein halbes Wort dasteht.
			var cut = best.slice( 0, WIP_HISTORY_ANCHOR_MAX );
			var space = cut.lastIndexOf( ' ' );
			best = ( space > WIP_HISTORY_ANCHOR_MAX - 200 ) ? cut.slice( 0, space ) : cut;
		}
		return [ { role: 'user', content: best } ].concat( keep );
	}
	// Feldnamen = GETEILTES Schema mit dem Plugin (wi_agent_chat_facts_allowlist(),
	// inc/wi-agent-chat.php) + den zwei echten Erweiterungen host/client_name.
	// P1 v4.0 (Tobias 2026-08-04, "nur funktionierende Felder"): pro Besitzer genau ein Feld —
	// 'goal' gehoert dem Gastgeber, 'participant_goal' dem Teilnehmer. Beide fehlten hier, obwohl
	// beide eine Zeile in der Seitenleiste haben; 'motivation' ist raus, es war die zweite
	// Teilnehmer-Ablage und damit der Grund, warum die Einladungstexte ins Leere lasen.
	// 'start_timezone' kommt dazu: gesammelt, an die Texte gegeben, bisher nie gezeigt.
	// ZIELADRESSE (Tobias 2026-08-05): 'target_url' steht hier ausdrücklich NEBEN 'reference_url'
	// und ersetzt es nicht. Quelle = ein Text des Gastgebers, an dem der Ton hängt; Ziel = das
	// WordPress, in dem das Webinar am Ende steht. Ein Feld konnte den Unterschied nicht tragen —
	// deshalb las die KI am 05.08. ein Ziel als Quelle und lehnte es wegen "kein Inhalt" ab.
	// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05): die fünf neuen Felder stehen hier mit, damit sie
	// denselben Weg gehen wie alle anderen — mitgeschickt, gespeichert, und beim "Schritt zurück"
	// wieder auf den Stand von vorhin gesetzt (wipApplyFactsSnapshot läuft über Object.keys(facts)).
	// 'avatar_name' reist mit, damit der Avatar über mehrere Züge derselbe bleibt; in einen
	// erzeugten Text kommt er nie (siehe wi_prompter_facts_to_text() in der PHP).
	// Alle fünf sind einfache Zeichenketten — Listen mit Semikolon getrennt, nie als Array.
	// 'language' startet LEER (Tobias 12.08.2026), nicht mehr auf dem Vorgabewert des
	// versteckten Auswahlfeldes: leer heisst "danach hat noch niemand gefragt". Vorher stand
	// hier 'en', und damit reiste bei jeder Anfrage eine Sprache mit, die niemand gewaehlt
	// hatte — die KI bekam sie als Tatsache vorgesetzt und gab sie zurueck. Siehe
	// wipSetDetectedLanguage(); der Rueckfall der fertigen Texte liegt weiter im Auswahlfeld.
	var facts = { topic: '', title: '', goal: '', audience: '', audience_role: '', participant_goal: '', channel: '', webinar_type: '', start_date: '', start_offset_days: '', start_time: '', start_timezone: '', evergreen_start: '', evergreen_cadence: '', evergreen_days: '', evergreen_time: '', duration_minutes: '', host: '', offer: '', client_name: '', reference_url: '', target_url: '', testimonial_line: '', opening_hook: '', usp: '', hardships: '', avatar_name: '', avatar: '', avatar_source: '', audience_questions: '', language: '', culture: '', style_sample: '', accepted_invitation: '', type: '', custom_channel: '', schedule: null };

	// Techniker-Verzweigung (Tobias 2026-07-30): derselbe Mechanismus, nur andere
	// Beschriftungen — "Thema" wird zu "Thema des Kunden", eine zusaetzliche Zeile
	// "Kundenname" erscheint. Kein zweites System.
	var roleInput = document.getElementById( 'wip_role' );
	var rolePills = document.querySelectorAll( '.wip-role-pill' );
	rolePills.forEach( function ( p ) {
		p.addEventListener( 'click', function () {
			rolePills.forEach( function ( x ) { x.classList.remove( 'active' ); } );
			p.classList.add( 'active' );
			var role = p.getAttribute( 'data-role' );
			if ( roleInput ) { roleInput.value = role; }
			var topicLabel = document.getElementById( 'wip_fact_topic_label' );
			var clientRow = document.getElementById( 'wip-fact-row-client_name' );
			if ( 'own' === role ) {
				if ( topicLabel ) { topicLabel.textContent = i18n.fact_topic; }
				if ( clientRow ) { clientRow.style.display = 'none'; }
			} else {
				if ( topicLabel ) { topicLabel.textContent = i18n.fact_topic_customer; }
				if ( clientRow ) { clientRow.style.display = ''; }
			}
		} );
	} );
	var lastContent = '';
	// =====================================================================================
	// ALLE ERZEUGTEN TEXTE BEHALTEN, NICHT NUR DEN LETZTEN (Tobias 2026-08-05).
	//
	// Gemessen an der Datei selbst: es gab genau EINE Ablage, `lastContent`, und jeder neue
	// Durchlauf überschrieb sie. Wer erst Titel und Einladung erzeugte und danach die
	// Bestätigungs- und Erinnerungsmails, hatte hinterher nur noch die Erinnerungsmails — die
	// Einladung war weg. In die Übergabe ans Plugin reiste deshalb immer nur der zuletzt
	// erzeugte Text, während die Seite verspricht: "Du tippst nichts davon ein zweites Mal."
	//
	// Nach Sorte abgelegt, nicht angehängt: erzeugt jemand dieselbe Sorte zweimal (oder
	// verbessert sie über 'refine'), gilt die neuere Fassung — zwei Fassungen desselben Textes
	// im Bündel wären schlimmer als eine.
	var generatedByType = {};
	var lastGeneratedType = '';
	// EIGENE KANAele (B1, Prueferbefund 2026-09-12): custom-Texte wurden bisher gar nicht
	// behalten — die Selbst-Mail haengte nur den zuletzt gezeigten Text EINMAL als 'custom' an.
	// Erzeugte der Host „Xing", dann „WeChat", trug die Mail nur WeChat; zeigte er danach eine
	// bereits erzeugte normale Sorte, fehlte der eigene Kanal ganz. Jetzt wird JEDER eigene
	// Kanal mit Namen + Inhalt behalten (generatedCustom), in Erzeugungs-Reihenfolge; derselbe
	// Kanalname ersetzt seinen Text (wie generatedByType).
	var generatedCustom = [];
	// Zaehler fuer NAMENLOSE eigene Kanaele (Befund 2026-09-12): vorher fiel ein Lauf ohne
	// Kanalnamen auf denselben Ersatz-Schluessel wie der naechste — „Xing" nach leerem Namen
	// haette den ersten Text ersetzt statt daneben zu stehen. Ein Zaehler gibt jedem namenlosen
	// Kanal einen eigenen Platz; die Beschriftung bleibt der uebliche Ersatzname.
	var wipCustomUnnamedSeq = 0;
	function wipRememberCustom( label, content ) {
		content = ( content || '' ).trim();
		if ( ! content ) { return; }
		label = ( label || '' ).trim();
		var key;
		if ( label ) {
			key = label.toLowerCase();
		} else {
			wipCustomUnnamedSeq += 1;
			key = '\u0000custom:' + wipCustomUnnamedSeq;
			label = ( i18n && i18n.type_custom ) ? String( i18n.type_custom ) : '';
		}
		for ( var i = 0; i < generatedCustom.length; i++ ) {
			if ( generatedCustom[ i ].key === key ) { generatedCustom[ i ].content = content; return; }
		}
		generatedCustom.push( { key: key, label: label, content: content } );
	}
	function wipRememberGenerated( type, content ) {
		content = ( content || '' ).trim();
		if ( ! content ) { return; }
		// ANDERER KANAL (Tobias 2026-09-11): Custom-Texte werden NIE nach Sorte abgelegt. Es
		// gibt beliebig viele eigene Kanaele — wuerde der erste unter 'custom' gespeichert,
		// zeigte der zweite Kanal-Lauf nur den ersten Text statt einen neuen zu schreiben.
		// Sie wandern stattdessen nach generatedCustom (mit ihrem Kanalnamen).
		if ( type === 'custom' ) {
			wipRememberCustom( ( facts && facts.custom_channel ) ? facts.custom_channel : '', content );
			return;
		}
		// 'refine' verbessert den zuletzt gezeigten Text und ist keine eigene Sorte — sonst stünde
		// die verbesserte Fassung neben der alten im Bündel.
		var key = ( type === 'refine' ) ? ( lastGeneratedType || 'starter' ) : ( type || 'starter' );
		generatedByType[ key ] = content;
		lastGeneratedType = key;
	}
	/**
	 * Alle behaltenen Texte als EIN lesbarer Block, in einer festen, sinnvollen Reihenfolge.
	 *
	 * Reihenfolge nicht alphabetisch, sondern wie der Gastgeber sie braucht: zuerst Titel und
	 * Einladung ('starter'), dann der Ablauf, dann die einzelnen Einladungssorten. Die
	 * Gegenseite im Plugin kappt ohnehin bei 12000 Zeichen — was zuerst kommt, überlebt.
	 */
	function wipAllGeneratedText() {
		var order = [ 'starter', 'invites', 'list', 'personal', 'facebook', 'whatsapp', 'instagram', 'linkedin', 'telegram', 'youtube' ];
		var out = [];
		var seen = {};
		order.forEach( function ( k ) {
			if ( generatedByType[ k ] ) { out.push( generatedByType[ k ] ); }
		} );
		Object.keys( generatedByType ).forEach( function ( k ) {
			if ( order.indexOf( k ) === -1 && generatedByType[ k ] ) { out.push( generatedByType[ k ] ); }
		} );
		out.forEach( function ( c ) { seen[ c ] = true; } );
		// EIGENE KANAele (Befund 2026-09-12): derselbe Block, den die Mail schon traegt
		// (wipEmailTexts). Vorher kannte nur die Mail generatedCustom — der im Browser
		// ausgestellte Uebergabe-Link reiste ohne die eigenen Kanaele. ANS ENDE angehaengt:
		// der erste Text bleibt Titel/Einladung ('starter'), und die Gegenseite liest die
		// Titelzeile weiterhin aus dem ersten Block (wi_prompter_handoff_extract_title).
		generatedCustom.forEach( function ( entry ) {
			var c = ( entry.content || '' ).trim();
			if ( c && ! seen[ c ] ) { seen[ c ] = true; out.push( c ); }
		} );
		// Nichts behalten (z. B. eine wiederhergestellte alte Sitzung): der zuletzt gezeigte Text
		// ist dann immer noch besser als gar keiner.
		if ( ! out.length ) { return lastContent || ''; }
		// DIE TERMIN-ZEILE BEIM LESEN (Plan Schritt 6): jedes Einladungs-Stueck bekommt die
		// aus den Fakten gerechnete Zeile. `lastContent`/`generatedByType` bleiben roh.
		var wipZ = wipTerminZeileAusFacts( facts, wipFactLocale() );
		out = out.map( function ( c ) { return wipMitTerminzeile( c, wipZ ); } );
		return out.join( '\n\n' );
	}
	/**
	 * Die gewaehlten Kanaltexte fuer die Selbst-Mail (Tobias 2026-09-11).
	 *
	 * Die Mail trug bisher nur `content` = den zuletzt erzeugten Text. Tobias: „Ich finde die
	 * Kanaele, die er gewaehlt hat, per E-Mail schicken gut — dass er was in der Hand hat." Also
	 * reist die ganze Liste als [{type,content}, …] mit, in der Reihenfolge, in der die Texte
	 * entstanden sind. Der Server rendert jeden unter seiner Kanal-Beschriftung.
	 *
	 * Die Karte `generatedByType` kennt die Reihenfolge des Erzeugens (Einfuege-Reihenfolge der
	 * Objekt-Schluessel); die eigenen Kanaele liegen in `generatedCustom` (Name + Inhalt, in
	 * Erzeugungs-Reihenfolge, derselbe Name ersetzt seinen Text). Beide werden angehaengt.
	 * Der zuletzt gezeigte Text kommt nur dazu, wenn er noch nicht in der Liste steht.
	 * Doppelte Texte und doppelte Sorten fallen raus.
	 *
	 * @returns {Array.<{type:string,content:string,label?:string}>}
	 */
	function wipEmailTexts() {
		var out = [];
		var seenContent = {};
		var seenType = {};
		Object.keys( generatedByType ).forEach( function ( k ) {
			var c = ( generatedByType[ k ] || '' ).trim();
			if ( ! c || seenType[ k ] || seenContent[ c ] ) { return; }
			seenType[ k ] = true;
			seenContent[ c ] = true;
			out.push( { type: k, content: c } );
		} );
		// Jeder eigene Kanal unter seinem Namen (B1). Dedupliziert ueber den Inhalt — zwei
		// Eintraege mit demselben Text sind eine Wand, nicht zwei Kanaele.
		generatedCustom.forEach( function ( entry ) {
			var c = ( entry.content || '' ).trim();
			if ( ! c || seenContent[ c ] ) { return; }
			seenContent[ c ] = true;
			out.push( { type: 'custom', label: entry.label || '', content: c } );
		} );
		var last = ( lastContent || '' ).trim();
		if ( last && ! seenContent[ last ] ) {
			var cur = ( typeof typeInput !== 'undefined' && typeInput ) ? typeInput.value : '';
			if ( cur === 'custom' ) {
				var lbl = ( facts && facts.custom_channel ) ? String( facts.custom_channel ).trim() : '';
				if ( ! lbl && i18n && i18n.type_custom ) { lbl = String( i18n.type_custom ); }
				seenContent[ last ] = true;
				out.push( { type: 'custom', label: lbl, content: last } );
			} else {
				var t = ( cur || 'starter' );
				if ( ! seenType[ t ] ) {
					seenType[ t ] = true;
					seenContent[ last ] = true;
					out.push( { type: t, content: last } );
				}
			}
		}
		// DIE TERMIN-ZEILE BEIM LESEN (Plan Schritt 6): derselbe Griff wie beim Zeigen.
		var wipZMail = wipTerminZeileAusFacts( facts, wipFactLocale() );
		out.forEach( function ( e ) { e.content = wipMitTerminzeile( e.content, wipZMail ); } );
		return out;
	}
	// Tobias 2026-07-30: "zuletzt angebotene Chips gehoeren zum Zustand wie Verlauf und Fakten" —
	// set right where sendChat()'s response renders them, cleared right where a new message is
	// about to be sent (the pending choice has then been resolved either way). Read by
	// wipSaveSession() / wipRestoreSession() below.
	var lastOptions = null;
	var lastAsk = null;
	// ZWEI FRAGEN, EIN CHIP (Tobias 2026-09-11): der Server meldet je Zug, ob eine Frage
	// offen blieb (2+ Fragen mit nur flachen Chips, oder eine vom Modell uebersprungene Frage).
	// Der Wert gehoert zum Zustand wie lastOptions/lastAsk: er reist beim naechsten Zug als
	// open_questions zurueck, damit ein einzelner Chip-Klick nie als "alles beantwortet" zaehlt.
	// Bleibt 0 bei jedem normalen Ein-Frage-Turn und bei einem echten ask-Formular.
	var wipOpenQuestions = 0;
	// =====================================================================================
	// WELCHE FELDER DER MENSCH SELBST GESETZT HAT (Tobias 2026-08-05, Befund 2).
	//
	// Bis heute gab es dafuer keine Markierung: nach dem Merge war ein von Hand getippter Wert
	// nicht mehr von einem erkannten Fakt zu unterscheiden, und beim naechsten Zug gewann die
	// Vermutung des Modells, weil sie spaeter kam.
	//
	// Feldname => true, sobald Stift, Bonus-Feld oder Sprachauswahl ihn gesetzt haben. Reist bei
	// jedem Zug mit (sendChat), kommt vom Server geprueft zurueck (handleChatResponse) und
	// ueberlebt ein Neuladen (wipSaveSession). Der eigentliche Schutz sitzt serverseitig — hier
	// steht nur, WER etwas gesetzt hat.
	// =====================================================================================
	// Feldname => true, wenn dafuer schon EINMAL ein Vorschlag gemacht wurde (dann fragt das
	// Modell nie wieder), sonst false. Das Merkzeichen setzt der Server, nicht der Browser.
	var wipHumanSet = {};
	// Was VOR der Stift-Aenderung drinstand — nur fuer den einen Zug, in dem sie passiert.
	// Der Server braucht es als Rueckfall: ergibt der neue Wert keinen lesbaren Termin, soll
	// nicht der alte gute verloren gehen (siehe wi_prompter_ajax_chat()).
	var wipHumanPrev = {};
	function wipMarkHumanSet( key ) {
		if ( ! key ) { return; }
		// Ein neuer Wert von Hand hebt ein frueheres "schon gefragt" auf: er hat sich gerade neu
		// entschieden, und darueber darf das Modell einmal sprechen.
		wipHumanSet[ key ] = false;
	}
	function wipHumanSetToList() {
		var out = [];
		Object.keys( wipHumanSet ).forEach( function ( k ) {
			out.push( wipHumanSet[ k ] ? ( k + '!' ) : k );
		} );
		return out;
	}
	function wipHumanSetFromList( list ) {
		if ( ! list || ! list.length ) { wipHumanSet = {}; return; }
		var next = {};
		list.forEach( function ( entry ) {
			var s = String( entry || '' );
			if ( ! s ) { return; }
			if ( s.charAt( s.length - 1 ) === '!' ) { next[ s.slice( 0, -1 ) ] = true; }
			else { next[ s ] = false; }
		} );
		wipHumanSet = next;
	}
	// Tobias 2026-07-30: set to true for exactly one intentional reload (the "Neu anfangen"
	// click below) so the beforeunload/pagehide autosave net further down does not undo the
	// clear it is about to perform. See both usages for the full story.
	var wipSkipUnloadSave = false;
	// AA (Tobias 2026-07-30): two flags for the "Language of the webinar" dropdown vs. the
	// language the AI recognises from what the host is actually typing (facts.language). The
	// dropdown is what finished texts are written in — it must follow the recognised language
	// UNTIL the host picks one themselves; from that moment on their own choice always wins, and
	// we ask about a mismatch only once per conversation, not on every turn. See updateFacts().
	var wipLangManuallySet = false;
	var wipLangAskedOnce = false;
	// True once wipRestoreSession() has put a saved webinar language back into the dropdown —
	// the automatic language detection above must not overwrite it (it lands asynchronously,
	// after the synchronous restore has run).
	var wipSavedLangRestored = false;

	// =========================================================================================
	// EINE STELLE FUER DIE ERKANNTE SPRACHE (Tobias 12.08.2026, im Browser nachgemessen).
	//
	// Vorher: der Gastgeber tippte "Auswandern nach Panama", die KI erkannte Deutsch, die
	// Oberflaeche drehte sich auf Deutsch — und die Faktenleiste behauptete weiter
	// "SPRACHE: Englisch" mit Haekchen. Gemessen am Pruefserver: die Zeile startete fertig
	// gesetzt auf Englisch, und das eine Signal, das die Schreibsprache WIRKLICH kennt
	// ('ui_language', im Zusatz-Prompt mit "IMMER SETZEN" verlangt), hat die Webinar-Sprache
	// nie angefasst — es tauschte nur die Beschriftungen der Oberflaeche aus.
	//
	// Es gab drei Wege, die dieselbe Zeile setzten (Laden, Zusatzfeld der KI, facts-Abgleich),
	// und keiner sagte, woher der Wert kam. Ab jetzt gehen alle drei hier durch:
	//
	//   quelle 'device'  — beim Laden aus Browsersprache/Zeitzone. Kein Satz im Gespraech:
	//                      vor der ersten Nachricht hat niemand etwas gesagt, worauf man
	//                      beilaeufig antworten koennte.
	//   quelle 'text'    — im Gespraech, aus dem was der Gastgeber tippt. Das ist die Quelle,
	//                      der die Sprache folgen soll, und sie schlaegt 'device'.
	//
	// Die Quelle steht danach sichtbar in der Zeile (fact_src_device / fact_src_text) — genau
	// wie es die Zeitzone eine Zeile hoeher schon vormacht. Was der Gastgeber selbst gewaehlt
	// hat, bekommt KEINEN Zusatz; dort raeumt wipClearLanguageSource() den Baustein wieder weg.
	//
	// Unveraendert bleiben die beiden Vorfahrtsregeln: eine eigene Wahl des Gastgebers
	// (wipLangManuallySet / von Hand gesetzt) und eine mitgebrachte Sprache aus einer
	// gespeicherten Sitzung (wipSavedLangRestored) gewinnen immer. Vorschlag, keine Sperre.
	// =========================================================================================
	// Welche Quelle gerade in der Zeile steht: '' (vom Gastgeber selbst / mitgebracht),
	// 'device' oder 'text'. Gemerkt, weil die Quellen-Woerter selbst uebersetzt sind: wechselt
	// die Oberflaechensprache mitten im Gespraech, muss auch dieser Zusatz mitwechseln
	// (applyUiStrings() ruft deshalb wipRenderLanguageValueAndSource()).
	var wipLanguageSourceKind = '';
	// Steht in der Zeile nur eine VERMUTUNG (Geraet oder Schreibsprache) oder eine im Gespraech
	// festgestellte Webinar-Sprache? Im Browser gemessen (12.08.2026, zwei Laeufe): der Host
	// tippt auf Deutsch "Mach das Webinar bitte auf Englisch" — das Modell trug richtig
	// Englisch als Webinar-Sprache ein, und unmittelbar danach setzte 'ui_language' (= die
	// Sprache, in der er TIPPT, also Deutsch) die Zeile wieder auf Deutsch zurueck. Der Satz
	// im Chat sagte Englisch, die Leiste daneben Deutsch. Genau darum sind das zwei Dinge:
	// eine Vermutung darf eine Feststellung nie ueberschreiben, nur eine Luecke fuellen.
	var wipLanguageIsWeakGuess = false;
	// Wert und Quellen-Zusatz neu schreiben — ohne Aufblitzen, weil das hier auch bei einem
	// blossen Sprachwechsel der Oberflaeche laeuft, wo sich fuer den Gastgeber nichts geaendert
	// hat. Steht keine Sprache, bleibt die Zeile leer: sie behauptet nichts.
	function wipRenderLanguageValueAndSource() {
		var valEl = document.getElementById( 'wip_fact_language_val' );
		var srcEl = document.getElementById( 'wip_fact_language_src' );
		var code  = ( facts && facts.language ) ? facts.language : '';
		if ( valEl ) { valEl.textContent = code ? ( langLabels[ code ] || code ) : '—'; }
		if ( srcEl ) {
			srcEl.textContent = ( code && 'device' === wipLanguageSourceKind ) ? ( i18n.fact_src_device || '' )
				: ( ( code && 'text' === wipLanguageSourceKind ) ? ( i18n.fact_src_text || '' ) : '' );
		}
	}
	// Die Zeile auf den Stand von facts.language bringen. `source` leer bedeutet "ohne Zusatz" —
	// der Gastgeber selbst oder eine mitgebrachte Sitzung. Setzt selbst KEINE Fakten: wer die
	// Zeile zeigt, hat facts.language vorher schon geschrieben (drei Aufrufer, alle direkt
	// darueber bzw. beim Wiederherstellen und in der Auswahlbox).
	function wipShowLanguageRow( code, source ) {
		var row = document.querySelector( '.wip-fact-row[data-fact="language"]' );
		if ( ! row ) { return; }
		wipLanguageSourceKind = source || '';
		row.classList.add( 'is-set' );
		var chk = row.querySelector( '.wip-fact-check' );
		if ( chk ) { chk.textContent = '✓'; }
		wipRenderLanguageValueAndSource();
		row.classList.remove( 'wip-flash' );
		void row.offsetWidth;
		row.classList.add( 'wip-flash' );
	}
	// `weak` = blosse Vermutung (Geraet beim Laden, Schreibsprache im Gespraech). Ohne `weak` ist
	// es eine im Gespraech festgestellte Webinar-Sprache — die darf immer setzen, die Vermutung
	// nur, solange nichts feststeht oder dort selbst nur eine Vermutung sitzt.
	function wipSetDetectedLanguage( rawCode, source, weak ) {
		var code = ( rawCode || '' ).toString().trim();
		// HALBE KENNUNGEN AUCH (Tobias 2026-10-01, am lebenden Beispiel gemessen): das Modell
		// schickt die Sprache als 'en', 'de', 'en-US', 'es_MX', 'EN'. Der Vergleich unten ist
		// STRENG gegen die Tabelle — 'en-US' fiel deshalb still durch und die Zeile blieb auf '—',
		// obwohl die Antwort daneben schon englisch war. Erst auf die Kurzform bringen, dann streng
		// pruefen: nur so sind beide Schreibweisen dieselbe Sprache, und erfundene Werte fallen
		// weiter heraus (dieselbe Regel wie im Server, wi_agent_chat_merge_facts()).
		code = code.toLowerCase().split( /[^a-z]/ )[ 0 ];
		if ( ! code || ! Object.prototype.hasOwnProperty.call( langLabels, code ) ) { return; }
		// Vorfahrt: eigene Wahl steht fest, eine mitgebrachte Sitzung nur gegen VERMUTUNGEN
		// (Tobias 2026-11-27, an der Live-Seite gemessen): vorher sperrte sie alles, auch die
		// Feststellung aus dem Gespraech. Folge: die Zeile stand auf Deutsch (aus einer
		// frueheren Sitzung), der Host schrieb "my webinar language should be English", und
		// die Zeile blieb deutsch. Jetzt gilt: eine blosse Vermutung (Geraet, schwache
		// Texterkennung) weicht der mitgebrachten Sprache; eine Feststellung des Modells
		// (`weak` falsch) schlaegt sie, weil sie das ist, was der Host gerade gesagt hat.
		if ( wipLangManuallySet ) { return; }
		if ( wipSavedLangRestored && weak ) { return; }
		if ( wipHumanSet && Object.prototype.hasOwnProperty.call( wipHumanSet, 'language' ) ) { return; }
		if ( weak && facts.language && ! wipLanguageIsWeakGuess ) { return; }
		var isNew = facts.language !== code;
		if ( isNew ) { facts.language = code; }
		wipLanguageIsWeakGuess = !! weak;
		if ( langSelect && langSelect.value !== code ) { langSelect.value = code; }
		// DIE SPRACHE AUCH ALS MERKZEICHEN (Tobias 2026-11-28, live gemessen): eine Feststellung
		// aus dem Gespraech (`source` nicht 'device') ist eine Aussage des Hosts, keine Vermutung.
		// Ohne dieses Merkzeichen kannte der Server sie erst nach dem naechsten Neuladen — und
		// antwortete bis dahin englisch („Noted, your webinar will be in German."). Eine blosse
		// Geraete-Vermutung schreibt weiterhin nichts (siehe wipSaveSession).
		if ( ! weak && 'device' !== source ) { setConversationLangCookie( code ); }
		wipShowLanguageRow( code, source );
		if ( isNew ) { wipSaveSession(); }
		// Beilaeufig bestaetigen, nicht nachfragen — im Gespraech, einmal. Beim Laden
		// ('device') bleibt es still: da hat noch niemand etwas gesagt, worauf man antworten
		// koennte, und die Zeile zeigt die Vermutung samt Quelle ohnehin sichtbar an.
		// Kultur-Rueckfrage zuerst pruefen: hat sie gefeuert, unterbleibt der beilaeufige
		// Sprachen-Hinweis — eine Frage zur Zeit, und der Hinweis wuerde direkt daneben stehen.
		var wipCultureAsked = wipMaybeAskCulture();
		// WAEHREND DER WIEDERHERSTELLUNG SCHWEIGEN (Tobias 2026-12-01, live gemessen): was aus
		// der gespeicherten Sitzung zurueckkommt, hat der Host in der vorigen Sitzung schon
		// gesehen. Steht der Satz beim Neuladen noch einmal da, ist er nicht nur doppelt,
		// sondern oft auch englisch ("Noted, your webinar will be in German."), weil das
		// Sprachpaket der Oberflaeche in diesem Moment noch unterwegs ist.
		if ( 'text' === source && isNew && ! wipLangAskedOnce && ! wipCultureAsked && ! wipRestoring ) {
			wipLangAskedOnce = true;
			// DER SATZ SPRICHT DIE SPRACHE DES GESPRAECHS (Tobias 2026-11-28, live gemessen):
			// der Seitencache liefert die Seite englisch, das Sprachpaket kommt erst danach.
			// Stand es noch nicht, sagte die Seite „Noted, your webinar will be in German." —
			// der englische Vorgabewert aus dem Code, mitten im deutschen Gespraech. Darum:
			// erst das Paket der Zielsprache holen, dann den Satz schreiben.
			// DER SATZ SPRICHT DIE OBERFLAECHE, NICHT DAS WEBINAR (Tobias 2026-12-01, live
			// gemessen): hier stand ein fetchUiStrings( code ), also das Paket der
			// WEBINAR-Sprache. Das gilt fuer die ganze Seite, nicht nur fuer diesen Satz:
			// ein deutsches Gespraech mit englischem Webinar kippte damit komplett auf
			// Englisch, samt Auswahlfeld. Zwei Sprachen, zwei Zustaendigkeiten —
			// facts.language sagt, wie die TEXTE klingen, uiLocale sagt, wie die OBERFLAECHE
			// spricht. Das Paket der Oberflaeche holt autoUiLanguageSignal() beim Aufbau.
			addBubble( 'assistant', ( i18n.lang_detected_note || 'Noted, your webinar will be in %s. Tell me if you want a different one.' ).split( '%s' ).join( langLabels[ code ] || code ) );
		}
	}

	// =========================================================================================
	// KULTUR: ZEITZONE GEGEN SPRACHE (Tobias 2026-09-11).
	//
	// Sprache und Kultur sind zwei Dinge: die Sprache sagt, WIE die Texte geschrieben werden,
	// die Kultur sagt, FUER WEN (Region/Zielpublikum) — und steuert Ton, Beispiele und lokale
	// Bezüge. Ein deutschsprachiges Webinar mit Zeitzone Panama ist ein echter Widerspruch: es
	// kann ein Webinar fuer Deutsche in Panama sein (Kultur Deutschland) oder eins fuer Leute
	// vor Ort auf Deutsch (Kultur Panama/Latino). Genau EINMAL wird danach gefragt.
	//
	// Die Zeitzone ist nur der AUSLOESER, nie die Entscheidung. Die Zuordnung hier ist bewusst
	// grob (Kontinent statt Land) und absichtlich unvollstaendig: kennt sie eine Sprache nicht,
	// wird NICHT gefragt. Die Kultur selbst nennt das Modell aus der Antwort des Gastgebers.
	// =========================================================================================
	var wipCultureAskedOnce = false;
	// FIX #1 (Pruefer-Befund 2026-09-11): die Seite hat in DIESEM Zug gerade selbst ihre Kultur-
	// Frage gestellt. wipMaybeAskCulture() setzt wipPendingField='culture'; direkt danach
	// ueberschreibt handleChatResponse() es mit dem (oft leeren) ask_field des Modells — die
	// deterministische Zuordnung war dadurch live inert. Dieser Merker laesst 'culture' gewinnen.
	var wipCultureAskedJustNow = false;
	// Merkt, ob die letzte Modell-Antwort selbst eine Frage gestellt hat (Fragezeichen am Ende
	// oder angebotene Optionen). Dann stellt die Seite ihre Kultur-Frage NICHT — eine Frage zur
	// Zeit, und keine Doppelfrage neben der des Modells.
	var wipLastReplyAsked = false;

	function wipTimezoneArea( tz ) {
		var t = String( tz || '' );
		if ( t.indexOf( '/' ) === -1 ) { return ''; }
		var area = t.split( '/' )[ 0 ];
		// Atlantic = Kanaren/Azoren/Reykjavik, also Europa-Zeit. Alles Unbekannte (Etc/...,
		// Indian/...) bleibt leer und loest bewusst keine Frage aus.
		if ( 'Atlantic' === area ) { return 'Europe'; }
		if ( 'Europe' === area || 'America' === area || 'Africa' === area || 'Asia' === area || 'Australia' === area || 'Pacific' === area ) { return area; }
		return '';
	}
	function wipLanguageHomeAreas( lang ) {
		var m = {
			de: [ 'Europe' ], fr: [ 'Europe', 'Africa' ], es: [ 'Europe', 'America' ],
			pt: [ 'Europe', 'America', 'Africa' ], it: [ 'Europe' ], nl: [ 'Europe', 'America' ],
			ru: [ 'Europe', 'Asia' ], pl: [ 'Europe' ], ro: [ 'Europe' ], bg: [ 'Europe' ],
			el: [ 'Europe' ], hr: [ 'Europe' ], hu: [ 'Europe' ], uk: [ 'Europe' ],
			sv: [ 'Europe' ], da: [ 'Europe' ], nb: [ 'Europe' ], fi: [ 'Europe' ],
			cs: [ 'Europe' ], sk: [ 'Europe' ], tr: [ 'Europe', 'Asia' ],
			zh: [ 'Asia' ], ja: [ 'Asia' ], ko: [ 'Asia' ], hi: [ 'Asia' ], id: [ 'Asia' ], th: [ 'Asia' ],
			ar: [ 'Asia', 'Africa' ], ur: [ 'Asia' ], he: [ 'Asia' ], af: [ 'Africa' ],
			// Englisch ist ueberall zuhause — kein Widerspruch, also nie eine Frage.
			en: [ 'Europe', 'America', 'Africa', 'Asia', 'Australia', 'Pacific' ]
		};
		return m[ lang ] || null;
	}
	// true, wenn die Kultur-Rueckfrage gerade gestellt wurde.
	function wipMaybeAskCulture() {
		if ( wipCultureAskedOnce || wipLastReplyAsked ) { return false; }
		// DER FLUSS HAT VORFAHRT (Tobias 2026-12-03, auf Staging gemessen): solange ein Feld
		// des Registers offen ist, gehoert die naechste Antwort dorthin. Die Kultur-Frage kam
		// mitten im Kanal-Schritt, auf Englisch, und der naechste Chip wurde als `culture`
		// gespeichert ("KULTUR / REGION: Meine E-Mail-Liste"). Sie kommt spaeter, nicht jetzt.
		if ( wipFlow && wipFlow.jetzt && wipFlow.offen && wipFlow.offen.length ) { return false; }
		if ( ! facts || facts.culture ) { return false; }
		// Die Webinar-Sprache kann aus den Fakten kommen oder, direkt nach einem Neuladen, aus
		// dem sichtbaren Auswahlfeld (dieselbe Rueckfall-Regel wie wipFactLocale()). Ohne diesen
		// Rueckfall waere facts.language nach dem Restore leer und die Frage unterbliebe.
		var lang = facts.language ? String( facts.language ) : ( langSelect ? String( langSelect.value || '' ) : '' );
		if ( ! lang || ! facts.start_timezone ) { return false; }
		// Vorfahrt nur fuer eine ausdrueckliche Wahl in DIESER Sitzung: hat der Gastgeber die
		// Sprache selbst im Auswahlfeld gesetzt, draengt die Seite ihre Rueckfrage nicht daneben.
		// wipSavedLangRestored steht bewusst NICHT hier: nach einem Neuladen ist es true und
		// wuerde die einmalige Frage stillschweigend unterdruecken, obwohl noch niemand sie
		// beantwortet hat.
		if ( wipLangManuallySet || ( wipHumanSet && wipHumanSet.language ) ) { return false; }
		var area = wipTimezoneArea( facts.start_timezone );
		if ( ! area ) { return false; }
		var homes = wipLanguageHomeAreas( lang );
		if ( ! homes || homes.indexOf( area ) !== -1 ) { return false; }
		wipCultureAskedOnce = true;
		var langName = langLabels[ lang ] || lang;
		var tzName = wipFactDisplayValue( 'start_timezone', facts.start_timezone );
		var q = ( i18n.lang_culture_question || 'Your webinar is in %1$s and your time zone is %2$s. Who is it for: the people where you are, or the people from the %1$s-speaking region?' )
			.split( '%1$s' ).join( langName )
			.split( '%2$s' ).join( tzName );
		addBubble( 'assistant', q );
		history.push( { role: 'assistant', content: q } );
		// Die naechste Antwort gehoert in facts.culture — deterministisch, auch wenn das Modell
		// sie im facts-Patch vergisst (derselbe Weg wie ask_field/pending_field im Server).
		// FIX #1 (Pruefer-Befund 2026-09-11): UNBEDINGT setzen — die Seite hat gerade gefragt,
		// also gehoert die naechste Antwort hierher (vorher blieb ein alter pending-Feld-Wert
		// stehen). Der Merker wipCultureAskedJustNow laesst 'culture' das anschliessende
		// ask_field-Setzen in handleChatResponse() ueberleben.
		wipPendingField = 'culture';
		wipCultureAskedJustNow = true;
		// FIX #2: waehrend eines Session-Restores ist das hier ein No-Op (Guard in
		// wipSaveSession) — der Restore sichert danach EINMAL vollstaendig.
		wipSaveSession();
		return true;
	}

	// =========================================================================================
	// E-029 (Tobias 2026-07-30): "aus Versehen auf Neuladen, und der ganze Inhalt ist weg" — a
	// host can lose twenty minutes of typed-out topic/goal/date/offer to one accidental reload.
	// Saved ONLY in this browser (localStorage, never sent anywhere) — it is the host's own data,
	// and this is also the clean privacy path: nothing about the actual conversation content ever
	// reaches us through this mechanism, same boundary as the learn-consent telemetry keeps
	// (summaries only, see wi_prompter_learn_emit()), just stricter — this saves NOTHING to us at
	// all. Expires after 7 days so a shared/public browser does not carry a stranger's webinar
	// around indefinitely.
	// =========================================================================================
	var WIP_STORAGE_KEY = 'wipSession_v1';
	// DIE SITZUNGS-KENNUNG DES PROMPTERS (Tobias 2026-10-06). Bis heute schickte diese Seite
	// NIE eine Kennung an den Server — der einzige stabile Schluessel lag lokal in
	// localStorage (WIP_STORAGE_KEY) und reiste nicht mit. Folge: der Relay konnte keine
	// Position erinnern, und eine Wahl/ein Chip-Klick hielt genau EINEN Zug (Pruefer-Fund,
	// dreimal in Folge gemessen). Diese Kennung ist stabil (einmal erzeugt, bleibt sie) und
	// traegt NICHTS ausser sich selbst — der Server speichert darunter nur die Schritt-ID.
	function wipFlowSessionId() {
		try {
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
			// Kein localStorage (privater Modus): keine Kennung, aber die Seite funktioniert.
			// Der Relay faellt dann auf die reine Ableitung aus den Fakten zurueck.
			return '';
		}
	}
	var WIP_STORAGE_TTL_MS = 7 * 24 * 60 * 60 * 1000;
	// FIX #2 (Pruefer-Befund 2026-09-11): true, solange wipRestoreSession() den gespeicherten
	// Stand in die Seite einspielt. In diesem Fenster ist die Seite halb aufgebaut (role, Chips,
	// Barometer/Gold noch nicht zurueckgesetzt) — ein wipSaveSession() jetzt wuerde den
	// gespeicherten Schnappschuss mit Leerwerten ueberschreiben (belegt: role, lastOptions,
	// ratingRound verloren). wipSaveSession() steigt waehrenddessen sofort aus; der Restore
	// sichert danach EINMAL vollstaendig.
	var wipRestoring = false;

	// =========================================================================================
	// TEST-MARKER (Tobias 2026-08-28) — reine Buchhaltung fuer das Lernbuch, aendert NIE etwas
	// am Ergebnis fuer den Nutzer (kein anderes Modell, kein anderer Text, keine andere Grenze).
	// Tobias testet oft ausgeloggt/inkognito — dort greift die Plugin-Erkennung des
	// Produkt-Eigners (wi_tracking_agent_learn_actor) nicht. Deshalb: ?wi_test=1 beim
	// Seitenaufruf kennzeichnet diese Sitzung als eigenen Test, ?wi_test=0 (oder kein
	// Parameter) nicht. Gleiche Speicherart wie die Entwuerfe (localStorage, siehe
	// WIP_STORAGE_KEY oben), damit das Kennzeichen das Neuladen ueberlebt. Der Wert reist als
	// 'wi_test' in den Lern-AJAX-Payloads mit und wird serverseitig auf 'owner'/'customer'
	// abgebildet (wi_prompter_learn_actor() im PHP).
	// =========================================================================================
	var WIP_TEST_STORAGE_KEY = 'wipTestMarker_v1';
	function wipTestMarker() {
		try { return localStorage.getItem( WIP_TEST_STORAGE_KEY ) === '1' ? '1' : '0'; } catch ( e ) { return '0'; }
	}
	function wipInitTestMarker() {
		var m = /(?:[?&])wi_test=([01])(?:&|$)/.exec( window.location.search );
		if ( ! m ) { return; }
		try {
			if ( '1' === m[1] ) { localStorage.setItem( WIP_TEST_STORAGE_KEY, '1' ); }
			else { localStorage.removeItem( WIP_TEST_STORAGE_KEY ); }
		} catch ( e ) {}
	}
	function wipAppendTestMarker( p ) {
		if ( ! p ) { return; }
		p.append( 'wi_test', wipTestMarker() );
	}

	// Tobias 2026-07-30 (vollstaendige Liste, nach dem dritten Anlauf an dieser Stelle — jedes Mal
	// fehlte vorher ein anderer Teil): Verlauf, Fakten, von Hand gesetzte Werte (== facts, es gibt
	// noch kein separates Feld dafuer), Zustimmung, Sprache, Rolle, zuletzt angebotene Chips, Text
	// im Eingabefeld, Fertig-Zustand (== facts.topic/audience, daraus abgeleitet, kein eigenes Feld
	// noetig), erzeugte Texte. Alles unten drin, sonst ist die Wiederherstellung nicht "fertig".
	function wipSaveSession() {
		// FIX #2 (Pruefer-Befund 2026-09-11): waehrend eines Session-Restores NICHT sichern —
		// der Schnappschuss traegt sonst den halb wiederhergestellten Stand. Der Restore selbst
		// ruft wipSaveSession() erst nach Abschluss auf (siehe wipRestoreSession).
		if ( wipRestoring ) { return; }
		// EINE VERMUTUNG WIRD NICHT GESPEICHERT (Tobias 2026-11-27, an der Live-Seite
		// gemessen): beim Laden raet die Seite die Webinar-Sprache aus dem Geraet und zeigt sie
		// als Vermutung (Quelle "device"). Diese Vermutung wanderte bisher in die gespeicherte
		// Sitzung — und kam beim naechsten Besuch als feste Sprache zurueck, auch wenn der Host
		// nie etwas dazu gesagt hatte. Ergebnis: leeres Gespraech, Oberflaeche englisch,
		// "Sprache: Deutsch". Dieselbe Regel wie beim Merkzeichen der Oberflaeche: eine
		// Erkennung ist eine Beobachtung dieses Besuchs, keine gespeicherte Vorliebe. Was der
		// Host selbst waehlt oder im Gespraech feststellt, wird weiter gespeichert.
		var wipSaveFacts = facts;
		var wipSaveLang = langSelect.value;
		if ( wipLanguageIsWeakGuess && 'device' === wipLanguageSourceKind && facts && facts.language ) {
			wipSaveFacts = {};
			for ( var wipFk in facts ) {
				if ( Object.prototype.hasOwnProperty.call( facts, wipFk ) ) { wipSaveFacts[ wipFk ] = facts[ wipFk ]; }
			}
			wipSaveFacts.language = '';
			wipSaveLang = '';
		}
		try {
			var snapshot = {
				history: history,
				facts: wipSaveFacts,
				language: wipSaveLang,
				role: roleInput ? roleInput.value : 'own',
				consent: !! ( consentBox && consentBox.checked ),
				lastOptions: lastOptions,
				lastAsk: lastAsk,
				draft: chatInput.value || '',
				// DIE E-MAIL-ADRESSE UND IHR HAEKCHEN UEBERLEBEN DAS NEULADEN (Tobias 2026-11-28):
				// live gemessen ging die Adresse nach F5 verloren, obwohl die Seite "sieben Tage"
				// verspricht. Beides gehoert zur Sitzung wie der Verlauf.
				email: ( function () { var e = document.getElementById( 'wip_email' ); return e ? String( e.value || '' ) : ''; } )(),
				emailConsent: !! ( function () { var c = document.getElementById( 'wip_email_consent' ); return c && c.checked; } )(),
				// DIE TEXT-SEKTION UEBERLEBT DAS NEULADEN (Tobias 2026-11-29, Variante A):
				// 'offen' heisst, die E-Mail-Zeile stand noch da; 'zu' heisst, die Zeile
				// „Texte · fertig" steht und Gold/Fragen sind dran. Ohne diesen Wert waere
				// nach F5 unklar, welche Sektion offen ist.
				textSection: wipTextSection,
				// DIE UEBERGABE-SEKTION UEBERLEBT DAS NEULADEN (Tobias 2026-12-01, Block 2b):
				// 'offen' heisst, die eine Frage stand da; 'zu' heisst, die Zeile
				// „Uebertragen · fertig" steht. Dieselbe Form wie textSection.
				handoffSection: wipHandoffSection,
				generated: lastContent ? { content: lastContent, type: ( typeof typeInput !== 'undefined' && typeInput ) ? typeInput.value : 'invites' } : null,
				// JE KNOPF EIN TEXT (Tobias 05.08.2026): der Ablagekasten selbst gehoert in die
				// Sitzung, nicht nur der zuletzt gezeigte Text. Ohne diese Zeile waeren nach einem
				// Neuladen alle Haken weg und jeder Knopf zeigte wieder denselben einen Text —
				// genau der Zustand, der behoben werden sollte.
				generatedByType: generatedByType,
				// B1: die eigenen Kanaele (Name + Inhalt) gehoeren wie die acht Sorten zur
				// Sitzung — sonst fehlen sie nach F5 in der Selbst-Mail.
				generatedCustom: generatedCustom.slice(),
				lastGeneratedType: lastGeneratedType || '',
				// Auftrag 3 (Tobias 2026-07-31): "Ihre Wahl muss ein Neuladen ueberstehen." manual
				// carries whether the host picked the stage himself, so a restore does not quietly
				// fall back to the automatic estimate.
				quality: lastQualityStage ? { stage: lastQualityStage, next: lastQualityNext, manual: wipQualityManual } : null,
				// P3 v4.0 (Tobias 2026-08-04): das erreichte Gold und der wievielte Anlauf gehoeren
				// zur Sitzung. Sonst waere der Buzzer nach einem Neuladen weg — eine Auszeichnung,
				// die man wieder einsammelt, ist keine. Gleiche Begruendung wie beim Barometer
				// darueber: "nach dem Wiederherstellen muss der Bildschirm genau so aussehen wie
				// vor dem Neuladen."
				gold: !! wipGoldFired,
				ratingRound: wipRatingRound || 1,
				// DER FLUSS (Pruefer-Fund 3, Tobias 2026-10-06): die Uebergabe-Tafel und die
				// letzte Relay-Position ueberleben das Neuladen. Ohne handoffOpened faellt
				// `uebertragen` nach F5 von "fertig" auf "offen" zurueck — der Host landet
				// wieder beim Bild-4-Symptom, obwohl er die Tafel schon gesehen hat.
				handoffOpened: !! wipHandoffOpened,
				flow: wipFlow || null,
				// OBERFLAECHE (Tobias 2026-10-06): die zuletzt empfangenen Relay-Texte ueberleben
				// das Neuladen — sonst steht nach F5 wieder der englische Grundzustand, obwohl
				// der Host zuletzt deutsch gefuehrt wurde (wipApplyOberflaeche beim Restore).
				oberflaeche: wipOberflaeche || null,
				flowStep: wipFlowStep || '',
				flowChoice: wipFlowChoice || '',
				// P5 v4.0: "hoechstens einmal pro Sitzung" darf nicht am Neuladen scheitern —
				// sonst bettelt der Abbruch-Hinweis bei jedem Laden erneut, und genau das macht
				// ihn schlimmer als gar keinen.
				leaveShown: !! wipLeaveShown,
				// PRUEFER-BEFUND 2 (2026-08-05) — die Recherche muss das Neuladen ueberstehen.
				// Ohne diese Zeile ist das Merkzeichen nach F5 wieder false, wipRestoreSession()
				// ruft updateFacts() mit den gesicherten Fakten, und der stehende Avatar loest
				// eine ZWEITE bezahlte Perplexity-Anfrage aus — ohne dass jemand etwas getan hat.
				// Dasselbe in jedem weiteren Tab. Gleiche Begruendung wie bei leaveShown darueber:
				// "hoechstens einmal pro Sitzung" darf nicht am Neuladen scheitern.
				audienceQuestionsDone: !! wipAudienceQuestionsDone,
				// Tobias 2026-08-05 (Befund 2): Ohne diese Zeile waere nach einem Neuladen
				// unbekannt, welche Werte der Mensch selbst gesetzt hat — und das Modell duerfte
				// sie im naechsten Zug still ueberschreiben. Dieselbe Begruendung wie bei
				// leaveShown und audienceQuestionsDone darueber: der Schutz darf nicht am
				// Neuladen scheitern.
				humanSet: wipHumanSetToList(),
				// PRUEFER-BEFUND B4 (2026-08-25): der gewaehlte Einladungs-Winkel ueberlebt das
				// Neuladen. Ohne diese Zeile startete das Hidden-Feld #wip_direction bei jedem
				// Reload leer — die Wahl ging verloren, obwohl Verlauf und Fakten zurueckkamen.
				direction: directionInput ? directionInput.value : '',
				// PRUEFER-BEFUND B7 (2026-08-25): der Winkel-Abruf ueberlebt das Neuladen —
				// Merkzeichen UND Fingerprint zusammen. Ohne diese Zeilen waere
				// wipDirectionsFetched nach F5 wieder false, wipRestoreSession() ruft
				// updateFacts() mit den gesicherten Fakten, und es feuert ein ZWEITER bezahlter
				// Ableitungs-Aufruf (1 AI-Derivation + 1 Slot im ai-Rate-Limit) — derselbe
				// Schaden wie bei audienceQuestionsDone oben ("hoechstens einmal pro Sitzung"
				// darf nicht am Neuladen scheitern). Der Fingerprint schuetzt zugleich vor
				// echtem Zielgruppen-Wechsel: aendert sich der Faktensatz, zieht
				// wipMaybeFetchDirections() neu.
				directionFetched: wipDirectionsFetched,
				directionFingerprint: wipDirectionsFingerprint,
				// THEMA-eine-frage-zur-zeit (2026-09-09): der Restore darf die Sorten-Frage nur
				// dann von selbst zeigen, wenn der gespeicherte Zustand belegt, dass der
				// Assistent fertig gefragt hat (modelReady) — und nach dem Gold muss die
				// "Noch ein Text?"-Frage samt gewaehltem Weg wieder da sein.
				modelReady: !! wipModelReady,
				// ZWEI FRAGEN, EIN CHIP (Tobias 2026-09-11): eine offene Frage aus dem letzten
				// Zug ueberlebt das Neuladen — sonst koennte ein Chip-Klick nach F5 doch wieder
				// als "alles beantwortet" durchgehen.
				openQuestions: wipOpenQuestions || 0,
				moreTextsPath: wipMoreTextsPath || '',
				// ANDERER KANAL (Tobias 2026-09-11): der offene Kanal-Dialog ueberlebt das
				// Neuladen — sonst startet nach F5 keine Custom-Erzeugung mehr, obwohl der Host
				// den Chip schon gewaehlt und den Kanal genannt hat.
				customPending: !! wipCustomPending,
				// F1 (Prueferbefund 2026-09-11): der beim Kanal-Dialog bereits bekannte Kanal
				// reist mit — sonst wuerde F5 mitten im Dialog die Luecke wieder oeffnen und ein
				// alter Kanal als „gerade genannt" durchgehen.
				customChannelBefore: wipCustomChannelBefore || '',
				// BONUS-INTERVIEW (Tobias 2026-09-11): Interview-Zustand + das gerade offene
				// facts-Feld ueberleben das Neuladen. Ohne das startete nach F5 ein ZWEITES
				// Interview (doppelte Fragen), und die Antwort auf die offene Frage wuerde
				// nicht mehr sicher in testimonial_line/opening_hook/usp einsortiert.
				pendingField: wipPendingField || '',
				// KULTUR-RUECKFRAGE (Tobias 2026-09-11): "nur einmal fragen" darf nicht am
				// Neuladen scheitern — sonst fragt die Seite nach jedem F5 erneut. Die Frage
				// selbst steht ohnehin im gesicherten Verlauf und kommt mit zurueck.
				cultureAsked: !! wipCultureAskedOnce,
				// FIX #5 (Pruefer-Befund 2026-09-11): der Merker "die letzte Modell-Antwort
				// hat selbst gefragt" ueberlebt das Neuladen. Sonst kann nach einem F5 waehrend
				// einer offenen Modell-Frage die Kultur-Frage daneben erscheinen (eine Frage
				// zur Zeit). Er wird beim Restore VOR updateFacts() zurueckgesetzt.
				lastReplyAsked: !! wipLastReplyAsked,
				bonusStarted: !! wipBonusStarted,
				bonusActive: !! wipBonusActive,
				bonusDone: !! wipBonusDone,
				// CHRONOLOGIE (Tobias 2026-09-11): wo im Gespraech die gefuehrten Schritte
				// (Gold, E-Mail-Zeile, …) entlassen wurden — der Restore setzt sie an dieselbe
				// Stelle zurueck (at = history.length beim Entlassen).
				flowMarks: wipFlowMarks.slice(),
				// A2 (Prueferbefund 2026-09-12): die interaktive Checkliste nach der Uebergabe
				// (Schritt, Antworten/Fortschritt, premium) gehoert in die Sitzung. Ohne sie ist
				// nach F5 Fortschritt UND Frage weg und der Gastgeber haengt ohne Aufforderung.
				checklist: wipChecklist ? {
					origin: wipChecklist.origin || '',
					premium: wipChecklist.premium || null,
					keepLicenceStep: !! wipChecklist.keepLicenceStep,
					passed: wipChecklist.passed || {},
					step: wipChecklist.step || '',
					// F5 waehrend der Wartezeit (Befund 2026-09-12): im Schritt 'watching' traegt
					// die Sitzung den Schluessel mit, damit der Restore den Abhol-Poll erneut
					// starten kann statt ohne Frage zu haengen.
					watchingKey: wipChecklist.watchingKey || '',
					finished: !! wipChecklist.finished,
					// Befund 2026-09-12: merkt, dass der Abschluss die kurze Erfolgsmeldung
					// "Texte angekommen" ist (eigener Restore-Weg ohne Link-Hinweis/Chip).
					arrivedOk: !! wipChecklist.arrivedOk,
					finishText: wipChecklist.finishText || '',
					finishPlugins: !! wipChecklist.finishPlugins
				} : null,
				// DER VERBINDEN-KNOPF UEBERLEBT DAS NEULADEN (Tobias 2026-09-13): die Antworten
				// des gefuehrten WordPress-Dialogs (ja WP, ja WI, Adresse) werden im Browser
				// gemerkt, damit "In meinem WordPress oeffnen" nach F5 wieder da ist. Bewusst
				// NICHT in facts — nur an dieser einen Stelle wichtig.
				connect: {
					ready: !! wipConnectReady,
					origin: wipConnectOpenOrigin || ''
				},
				ts: Date.now()
			};
			localStorage.setItem( WIP_STORAGE_KEY, JSON.stringify( snapshot ) );
		} catch ( e ) {
			// Private mode / quota / disabled storage: fail silently, same as the quote-hint save
			// elsewhere in this file — a lost autosave is not worth interrupting the conversation.
		}
	}

	// "Neu anfangen" (Tobias 2026-07-30, wörtlich): "es wird nicht mehr geleert" bezog sich auf
	// die Zustimmung UND die Sprache — beide gehören der Person, nicht dem Gespräch, und ein
	// Widerruf ist weiterhin jederzeit über dasselbe Häkchen möglich. Alles andere (Verlauf,
	// Fakten, Entwurf, zuletzt angebotene Chips, erzeugte Texte, Barometer) verschwindet. Statt
	// den ganzen Schlüssel zu löschen, bleibt ein schlankes Objekt stehen, das KEIN `history`-Feld
	// hat — wipRestoreSession() unten liest daraus nur consent+language und rendert sonst nichts,
	// die Seite startet wie bei einem frischen Besuch.
	function wipClearSavedSession() {
		try {
			var snapshot = {
				consent: !! ( consentBox && consentBox.checked ),
				language: langSelect ? langSelect.value : '',
				ts: Date.now()
			};
			localStorage.setItem( WIP_STORAGE_KEY, JSON.stringify( snapshot ) );
			// NEUE SITZUNG, NEUE POSITION (Tobias 2026-12-03, live gemessen): „Neu anfangen"
			// leerte bisher nur den Verlauf. Die Fluss-Kennung `wipFlowSid_v1` blieb stehen —
			// und unter GENAU IHR merkt sich der Relay die Position (`/wi/v1/flow/resume`,
			// `session_id`). Nach dem Neuladen holte die Seite die Position zurueck und
			// zeichnete den letzten Schritt wieder hin („Wo soll dein Webinar stehen?" samt
			// seinen drei Antworten), obwohl das Gespraech leer war. Der Knopf sah damit aus
			// wie ein Reload. Wer neu anfaengt, bekommt jetzt eine neue Kennung und damit die
			// erste Frage.
			try { localStorage.removeItem( 'wipFlowSid_v1' ); } catch ( e2 ) {}
			try { sessionStorage.clear(); } catch ( e3 ) {}
		} catch ( e ) {}
	}

	// Replays a saved conversation into the visible chat log + facts panel on page load. Runs
	// once, synchronously, before the host can type anything — restoring TEXT only (the click
	// choices / grouped-ask rows from mid-conversation are not saved; the conversation continues
	// normally from a typed or dictated reply instead, same as reopening any chat tool).
	function wipRestoreSession() {
		var raw;
		try { raw = localStorage.getItem( WIP_STORAGE_KEY ); } catch ( e ) { return; }
		if ( ! raw ) { return; }
		var saved;
		try { saved = JSON.parse( raw ); } catch ( e ) { wipClearSavedSession(); return; }
		if ( ! saved ) { return; }
		if ( ! saved.ts || ( Date.now() - saved.ts ) > WIP_STORAGE_TTL_MS ) { wipClearSavedSession(); return; }

		// FIX #2 (Pruefer-Befund 2026-09-11): waehrend des Einspielens keine Speicherung. Der
		// Marker wipRestoring laesst jedes wipSaveSession() in dieser Zeit sofort aussteigen
		// (sonst ueberschreibt z. B. wipMaybeAskCulture() den Schnappschuss mit dem halb
		// wiederhergestellten Stand — role/lastOptions/ratingRound gingen verloren). Danach
		// wird EINMAL vollstaendig gesichert — dann stimmt der Stand.
		wipRestoring = true;
		var didRestore = false;
		try {
			didRestore = wipRestoreSessionApply( saved );
		} finally {
			wipRestoring = false;
		}
		// GESPRÄCHSSPRACHE SICHERN (Tobias 2026-10-01): eine wiederhergestellte Sitzung traegt die
		// Sprache, in der dieses Gespraech gefuehrt wird — sie gehoert ins selbe Merkzeichen wie
		// eine eigene Wahl, sonst faellt der Server nach einem Neuladen auf seine Browsersprache
		// zurueck, waehrend der Bildschirm etwas anderes zeigt.
		if ( didRestore && facts.language ) { setConversationLangCookie( facts.language ); }
		if ( didRestore ) { wipSaveSession(); }
	}
	// Der eigentliche Restore (ausgelagert, damit der wipRestoring-Marker in jedem Ausgang —
	// auch bei einem fruehen `return` — ueber das finally zurueckgesetzt wird). Liefert true,
	// wenn ein vollstaendiger Verlauf wiederhergestellt wurde (dann lohnt die End-Sicherung).
	function wipRestoreSessionApply( saved ) {
		// Zustimmung + Sprache gehören der Person, nicht dem Gespräch (Tobias 2026-07-30) — sie
		// gelten auch dann, wenn unten kein Verlauf mehr steht (z. B. direkt nach "Neu anfangen").
		// Deshalb hier, VOR dem History-Gate, statt weiter unten im Nur-bei-Restore-Zweig.
		// NUR MIT VERLAUF (Tobias 2026-11-27, an der Live-Seite gemessen): eine gespeicherte
		// Sprache OHNE Gespraech ist keine Entscheidung des Hosts, sondern ein Rest — meist aus
		// einer frueheren Sitzung, in der die Sprache nur geraten und dann mitgesichert wurde
		// (das Sichern einer blossen Vermutung ist in wipSaveSession() abgestellt). Genau so
		// entstand der Befund "Oberflaeche englisch, Sprache: Deutsch, Verlauf leer": das leere
		// Gespraech brachte eine Sprache mit, die Oberflaeche nicht. Eine leere Sitzung traegt
		// darum keine Sprache mehr; die Zeile startet leer (bzw. auf der Vermutung des Geraets)
		// und folgt danach dem, was der Host schreibt.
		var wipSavedHasHistory = Array.isArray( saved.history ) && saved.history.length > 0;
		if ( saved.language && wipSavedHasHistory ) {
			langSelect.value = saved.language;
			wipSavedLangRestored = true;
			facts.language = saved.language;
			// Seit die Zeile leer startet (Tobias 12.08.2026) genuegt es nicht mehr, nur den Text
			// zu setzen — ohne Haekchen saehe eine mitgebrachte Sprache aus wie "noch offen".
			// OHNE Quellen-Zusatz: mitgebracht ist nicht frisch geraten.
			wipShowLanguageRow( saved.language, '' );
			// KEIN "VOM MENSCHEN GESETZT" MEHR (Tobias 2026-11-27): die Zeile wurde frueher als
			// eigene Wahl gesperrt, damit kein Server-Wert sie ueberschreibt. Damit war aber auch
			// die Feststellung aus dem Gespraech gesperrt ("mein Webinar ist auf Englisch") — die
			// Sprache liess sich nie mehr korrigieren. Der Schutz gegen VERMUTUNGEN bleibt
			// (wipSavedLangRestored in wipSetDetectedLanguage), die Feststellung gewinnt. Die
			// Zeile wird hier ohnehin ausdruecklich gezeichnet.
		}
		if ( saved.consent && consentBox ) {
			consentBox.checked = true;
			updateComposerLock();
		}
		// Tobias 2026-07-31: "die Zustimmung selbst bleibt gespeichert ... und wird von 'Neu
		// anfangen' nicht geloescht" — gilt auch fuer den eingeklappten Zustand, unabhaengig davon,
		// ob unten noch ein Verlauf steht (z. B. direkt nach einem Reset).
		wipApplyConsentCollapse( !! ( consentBox && consentBox.checked ) );

		if ( ! Array.isArray( saved.history ) || ! saved.history.length ) { return false; }

		// The markup always starts with one static greeting bubble (server-rendered, so it shows
		// instantly before any JS runs) — replaying a real saved conversation replaces it instead
		// of appending after it, or the host would see the greeting twice.
		// CHRONOLOGIE (Tobias 2026-09-11): waren schon Schritte entlassen (im Normalfall nicht,
		// der Restore laeuft einmal beim Laden), zuerst zurueck in den Sammel-Block — sonst
		// zerstoert das Leeren sie, und der Restore baut sie gleich aus flowMarks neu auf.
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-flow-step' ), function ( el ) {
			if ( wipGenerateEl ) { wipGenerateEl.appendChild( el ); }
		} );
		chatLog.innerHTML = '';
		// ALLES IN DEN CHAT (PRUEFER-ROT 1, 2026-09-09): das Leeren entfernt auch den
		// Generate-Block (der beim Laden ans Chat-Ende gehaengt wurde). Seine Listener haengen
		// an den (noch referenzierten) Knoten und ueberleben den Move — deshalb hier einfach
		// wieder ans Ende setzen, bevor die Verlaufs-Bubbles darueber rekonstruiert werden.
		if ( wipGenerateEl ) { chatLog.appendChild( wipGenerateEl ); }

		// Jede Zelle traegt ihre Nummer (data-wip-turn), damit die entlassenen Schritte beim
		// Wiederherstellen exakt an ihre Stelle zwischen den Zuegen zurueckfinden.
		var wipTurnNo = 0;
		saved.history.forEach( function ( turn ) {
			if ( ! turn || ! turn.role || ! turn.content ) { return; }
			wipTurnNo++;
			var row = addBubble( 'assistant' === turn.role ? 'assistant' : 'user', turn.content );
			row.setAttribute( 'data-wip-turn', String( wipTurnNo ) );
		} );
		history = saved.history;

		// PRUEFER-BEFUND 2 (2026-08-05): MUSS vor updateFacts() unten stehen. Dort haengt
		// wipMaybeFetchAudienceQuestions() am Ende, und die gesicherten Fakten tragen den
		// fertigen Avatar — ohne diese Zeile loest jedes Neuladen (und jeder zweite Tab) eine
		// weitere bezahlte Recherche aus, ohne dass der Gastgeber irgendetwas getan hat. Die
		// zweite Bremse (facts.audience_questions gesetzt) greift erst NACH dem Abhaken, also
		// genau in diesem Fenster nicht.
		if ( saved.audienceQuestionsDone ) { wipAudienceQuestionsDone = true; }
		// MUSS vor updateFacts() unten stehen, aus demselben Grund wie die Zeile darueber: dort
		// entscheidet updateFacts(), ob ein LEERER Wert eine Loeschung des Menschen ist oder nur
		// eine Stelle, zu der das Modell nichts gesagt hat. Ohne die Liste waere jede von Hand
		// geleerte Zeile nach einem Neuladen wieder gefuellt.
		if ( saved.humanSet ) { wipHumanSetFromList( saved.humanSet ); }

		// PRUEFER-BEFUND B7 (2026-08-25): Winkel-Abruf-Merkzeichen + Fingerprint MUSS vor
		// updateFacts() unten stehen — dort haengt wipMaybeFetchDirections() am Ende, und ohne
		// diese Wiederherstellung loest jedes Neuladen mit gesicherten Fakten einen ZWEITEN
		// bezahlten Ableitungs-Aufruf aus (siehe wipSaveSession() oben). Der Fingerprint macht
		// den Schutz zugleich genau richtig: unveraenderte Fakten -> kein Fetch, echter
		// Zielgruppen-/Fakten-Wechsel -> der Vergleich in wipMaybeFetchDirections() schlaegt fehl
		// und der neue Faktensatz wird frisch abgeleitet.
		if ( saved.directionFetched ) { wipDirectionsFetched = true; }
		if ( saved.directionFingerprint ) { wipDirectionsFingerprint = saved.directionFingerprint; }

		// PRUEFER-BEFUND B4 (2026-08-25): der gewaehlte Winkel zurueck ins Hidden-Feld — VOR
		// updateFacts() unten, denn der dadurch ausgeloeste Winkel-Abruf (B1) zeichnet die Kacheln
		// gleich mit dem richtigen aktiven Zustand. Ein Wert, der in den frisch geladenen Optionen
		// nicht mehr steckt, bleibt trotzdem erhalten und wandert weiter als `direction` mit.
		if ( directionInput && saved.direction ) {
			directionInput.value = saved.direction;
		}

		// BONUS-INTERVIEW (Tobias 2026-09-11): Interview-Zustand + offenes Feld zuerst
		// zurueckholen — VOR jeder Stelle weiter unten, die wipBonusReveal() aufruft
		// (wipRestoreMoreTextsPath('web')). So weiss wipBonusReveal() sofort, ob es das
		// Interview nur fortsetzt (Frage steht schon im wiederhergestellten Verlauf) oder
		// den Weiter-Knopf zeigt (fertig) oder es wirklich neu startet (noch nie begonnen).
		// Wichtig: ein LAUFENDES Interview wird NICHT erneut angestossen — kein zweites
		// Interview, keine doppelten Fragen, keine doppelten Modell-Kosten.
		if ( saved.pendingField ) { wipPendingField = String( saved.pendingField ); }
		// KULTUR-RUECKFRAGE: das Merkzeichen zuerst zurueckholen, VOR dem updateFacts() unten —
		// sonst fragt die Seite nach einem Neuladen trotz gesicherter Sprache+Zeitzone erneut.
		if ( saved.cultureAsked ) { wipCultureAskedOnce = true; }
		// FIX #5 (Pruefer-Befund 2026-09-11): "die letzte Modell-Antwort hat selbst gefragt"
		// wiederherstellen — VOR updateFacts() unten. So erscheint nach einem F5 waehrend einer
		// offenen Modell-Frage keine zweite (Kultur-)Frage daneben. Der naechste Modell-Zug
		// rechnet den Merker ohnehin frisch aus.
		if ( saved.lastReplyAsked ) { wipLastReplyAsked = true; }
		if ( saved.bonusDone ) {
			wipBonusDone = true;
			wipBonusActive = false;
			wipBonusStarted = true;
		} else if ( saved.bonusStarted ) {
			wipBonusStarted = true;
			wipBonusActive = true;
		}

		if ( saved.facts && 'object' === typeof saved.facts ) {
			// BEIRAT-DHH R8 fix (Tobias 2026-07-30, found while testing the newly-hidden sidebar):
			// updateFacts() only touches the DOM for a key when its NEW value differs from the
			// CURRENT `facts` value — but `facts = saved.facts` used to make both point at the very
			// same object, so every comparison was trivially true and the sidebar stayed on its
			// hidden/empty starting state after a restore, even though the data was there. Resetting
			// `facts` first and letting updateFacts() merge the saved values in (its normal job for
			// values arriving from the server) fixes the comparison and reveals the sidebar again.
			// 'language' auch hier leer statt aus dem Auswahlfeld (Tobias 12.08.2026): traegt die
			// gespeicherte Sitzung eine Sprache, setzt der Block weiter oben sie schon sichtbar
			// und updateFacts() merged sie gleich darunter. Traegt sie keine, soll auch nach
			// einem Neuladen nichts "Englisch" behaupten, was niemand gewaehlt hat.
			facts = { topic: '', title: '', goal: '', audience: '', participant_goal: '', start_date: '', start_time: '', start_timezone: '', duration_minutes: '', host: '', offer: '', client_name: '', reference_url: '', testimonial_line: '', opening_hook: '', usp: '', language: '', culture: '', style_sample: '', accepted_invitation: '', type: '', custom_channel: '', schedule: null };
			// P1 v4.0 (2026-08-04): eine Sitzung, die vor dieser Aenderung begonnen hat, traegt den
			// Teilnehmer-Nutzen noch unter 'motivation'. Ohne diese Zeile waere die Antwort dieser
			// Person nach dem naechsten Laden aus der Seitenleiste verschwunden. Kein Vorratscode —
			// solche Sitzungen liegen jetzt in echten Browsern.
			if ( saved.facts.motivation && ! saved.facts.participant_goal ) {
				saved.facts.participant_goal = saved.facts.motivation;
			}
			updateFacts( saved.facts );
		}
		// saved.language wurde bereits oben, vor dem History-Gate, angewendet.
		if ( saved.role && roleInput ) {
			roleInput.value = saved.role;
			document.querySelectorAll( '.wip-role-pill' ).forEach( function ( p ) {
				p.classList.toggle( 'active', p.getAttribute( 'data-role' ) === saved.role );
			} );
			var topicLabel = document.getElementById( 'wip_fact_topic_label' );
			var clientRow = document.getElementById( 'wip-fact-row-client_name' );
			if ( 'own' !== saved.role ) {
				if ( topicLabel ) { topicLabel.textContent = i18n.fact_topic_customer; }
				if ( clientRow ) { clientRow.style.display = ''; }
			}
		}
		// Tobias 2026-07-30 (dritter Anlauf an dieser Stelle — Befund 10, 22, jetzt): die zuletzt
		// angebotenen Antwortmoeglichkeiten gehoeren zum Zustand wie Verlauf und Fakten. Ohne das
		// zeigte ein Reload nach der letzten Rueckfrage GAR KEINE Chips (falsch: das Gespraech wirkt
		// dann unbeantwortbar) oder — schlimmer — es gab NIE einen sauberen Fall, weil die Funktion
		// unten (wipRevealAfterFirstTurn) wegen der Reihenfolge im Skript (siehe naechster Kommentar)
		// gar nicht griff und die drei STARTBEISPIELE stehen blieben, obwohl das Thema laengst
		// beantwortet war — genau der Fund von Tobias: "die Chips sind die vom ersten Zug".
		if ( saved.lastAsk && saved.lastAsk.groups && saved.lastAsk.groups.length ) {
			renderAsk( saved.lastAsk );
			lastAsk = saved.lastAsk;
		} else if ( saved.lastOptions && saved.lastOptions.length ) {
			renderFlatOptions( saved.lastOptions );
			lastOptions = saved.lastOptions;
		}

		// Text im Eingabefeld ueberlebt das Neuladen (Tobias 2026-07-30: "nichts, was der Mensch
		// geschrieben hat, geht verloren" — derselbe Gedanke wie beim Verlauf, nur fuer den
		// angefangenen, noch nicht abgeschickten Satz).
		if ( saved.draft ) {
			chatInput.value = saved.draft;
			chatInput.style.height = 'auto';
			chatInput.style.height = chatInput.scrollHeight + 'px';
			wipSyncSendButton();
			// Der wiederhergestellte Satz ist beim Oeffnen MARKIERT (Tobias 2026-07-30, Wahl A):
			// wer lostippt, ueberschreibt ihn; wer ihn behalten will, klickt einmal hinein. Damit
			// bleibt die Rettung genau so, wie sie gedacht war ("nichts, was der Mensch geschrieben
			// hat, geht verloren") — nur klebt der alte Satz niemandem mehr ungewollt im Feld.
			// Das ist das uebliche Verhalten von Entwurfsfeldern, nichts Neuzulernendes.
			// preventScroll: die Seite darf beim Laden nicht zum Widget springen, falls es weit
			// unten steht — die Markierung ist trotzdem sichtbar, sobald man hinschaut.
			chatInput.focus( { preventScroll: true } );
			chatInput.select();
		}

		// E-MAIL-ADRESSE UND HAEKCHEN ZURUECK (Tobias 2026-11-28): der Host muss seine Adresse
		// nach einem Neuladen nicht neu tippen. Das Feld existiert immer im Markup, die Zeile
		// kann verborgen sein; der Wert steht trotzdem bereit.
		if ( saved.email ) {
			var wipEmailField = document.getElementById( 'wip_email' );
			if ( wipEmailField ) { wipEmailField.value = String( saved.email ); }
		}
		if ( saved.emailConsent ) {
			var wipEmailConsentField = document.getElementById( 'wip_email_consent' );
			if ( wipEmailConsentField ) { wipEmailConsentField.checked = true; }
		}

		// saved.consent wurde bereits oben, vor dem History-Gate, angewendet.

		// Erzeugte Texte + der "fertig"-Bereich (E-mail-Zeile, Installations-Hinweis) gehoeren
		// ebenfalls zur Sitzung — wer schon fertige Texte hatte, soll sie nach einem Reload nicht
		// neu erzeugen muessen.
		// JE KNOPF EIN TEXT: erst den Ablagekasten zurueckholen, DANN den zuletzt gezeigten Text.
		if ( saved.generatedByType && 'object' === typeof saved.generatedByType ) {
			Object.keys( saved.generatedByType ).forEach( function ( k ) {
				if ( 'string' === typeof saved.generatedByType[ k ] && saved.generatedByType[ k ] ) {
					generatedByType[ k ] = saved.generatedByType[ k ];
				}
			} );
		}
		// B1: die eigenen Kanaele zurueckholen (Name + Inhalt), sonst fehlen sie nach F5 in der
		// Selbst-Mail wieder.
		if ( saved.generatedCustom && Array.isArray( saved.generatedCustom ) ) {
			generatedCustom.length = 0;
			saved.generatedCustom.forEach( function ( entry ) {
				if ( ! entry || typeof entry !== 'object' ) { return; }
				var lbl = ( typeof entry.label === 'string' ) ? entry.label : '';
				var cnt = ( typeof entry.content === 'string' ) ? entry.content : '';
				// Namenlose Kanaele tragen eine reservierte Kennung (Befund 2026-09-12). Ohne
				// diese Zeile fielen zwei gespeicherte namenlose Kanaele beim Wiederherstellen
				// ueber denselben Ersatz-Namen wieder zusammen. lbl leeren -> neuer eigener
				// Platz ueber den Zaehler.
				if ( typeof entry.key === 'string' && 0 === entry.key.indexOf( '\u0000' ) ) { lbl = ''; }
				if ( cnt ) { wipRememberCustom( lbl, cnt ); }
			} );
		}
		if ( saved.lastGeneratedType ) { lastGeneratedType = String( saved.lastGeneratedType ); }

		if ( saved.generated && saved.generated.content ) {
			lastContent = saved.generated.content;
			if ( typeInput && saved.generated.type ) {
				typeInput.value = saved.generated.type;
			}
			var emailRow = document.getElementById( 'wip_email_row' );
			// ALLES IN DEN CHAT (2026-09-09): der fertige Text kommt beim Wiederherstellen als
			// Chat-Bubble zurueck (mit Kopieren-Knopf) — nicht mehr in einen Ergebnis-Kasten.
			wipShowGeneratedText( lastContent );
			// THEMA-eine-frage-zur-zeit (2026-09-09): die E-Mail-Zeile erscheint NUR auf dem
			// Weg "per E-Mail schicken" — nie von selbst nach einem Text, auch nicht beim
			// Wiederherstellen (vorher stand sie hier immer sofort sichtbar).
			if ( emailRow && saved.moreTextsPath === 'email' ) { emailRow.style.display = 'flex'; }
			// THEMA-eine-frage-zur-zeit (2026-09-11): der Fertig-Satz #wip_congrats bleibt beim
			// Wiederherstellen verborgen. Er gehoert ausschliesslich zum Weg "weiter zur
			// Webseite" und kehrt dort ueber wipRestoreMoreTextsPath('web') zurueck.
			// FUND 2 (2026-09-09, PRUEFER-BEFUND rot): die Freigabe erscheint im Live-Flow auch
			// nach den kurzen 3x2-Streams (whatsapp/personal/facebook). Nach einem Reload zwischen
			// Stream-Erzeugen und Freigeben muss sie genauso zurueckkehren wie beim Starter — sonst
			// haengt der Host fest: lastContent (Restore :1348) blockiert wipCanAskType(), und es
			// gibt keinen Weg mehr zu Gold/Handoff.
			if ( ! saved.gold && ( saved.generated.type === 'starter' || WIP_STREAM_TYPES.indexOf( saved.generated.type ) !== -1 ) ) {
				wipShowAcceptQuestion( false );
			} else if ( ! saved.gold && saved.generated.type !== 'starter' && WIP_STREAM_TYPES.indexOf( saved.generated.type ) === -1 ) {
				// THEMA-eine-frage-zur-zeit (2026-09-09): lange Sorte ohne Freigabe-Runde — der
				// gewaehlte Weg nach "Noch ein Text?" wird wiederhergestellt, bzw. die offene
				// Frage neu gestellt. Ohne das haengt der Host nach einem Reload: E-Mail-Feld und
				// Bonus/Webseite sind erst auf dem jeweiligen Weg sichtbar.
				wipRestoreMoreTextsPath( saved.moreTextsPath );
			}
		}

		// SEKTION NACH DEM NEULADEN (Tobias 2026-11-29, Variante A): steht die Text-Sektion noch
		// offen, ist SIE dran (nicht Gold, nicht die Fragen). Ist sie zu, bleibt ihre Zeile
		// stehen. Vor dem Gold-Block, damit nichts doppelt aufgeht.
		if ( saved.textSection ) { wipTextSectionRestore( saved.textSection ); }

		// P3 v4.0: erreichtes Gold ueberlebt das Neuladen — Buzzer, goldene Emojis und der Satz
		// mit dem naechsten Schritt stehen wieder da. Ohne Konfetti: der Regen feiert den Moment,
		// in dem es passiert, und wuerde bei jedem Neuladen erneut losgehen.
		// Unter Variante A gehoert Gold HINTER die Text-Sektion: steht sie noch offen, wird es
		// nicht wiederhergestellt (sonst stuende Gold ueber der offenen Mail-Zeile).
		if ( saved.gold && 'offen' !== saved.textSection ) {
			wipGoldFired = true;
			var buzzerRestore = document.getElementById( 'wip_buzzer' );
			if ( buzzerRestore ) { buzzerRestore.classList.add( 'is-on' ); }
			[ 'wip_pdf_btn', 'wip_link_btn', 'wip_mic' ].forEach( function ( id ) {
				var goldEl = document.getElementById( id );
				if ( goldEl ) { goldEl.classList.add( 'is-gold' ); }
			} );
			var goldRestore = document.getElementById( 'wip_gold' );
			if ( goldRestore ) { goldRestore.style.display = 'block'; }
			// THEMA-eine-frage-zur-zeit (2026-09-09): die Transfer-Zeilen + der Uebertragen-
			// Knopf im Gold-Block gehoeren erst zum Weg "weiter zur Webseite" — bis dahin
			// ausgeblendet halten (wipRestoreMoreTextsPath fuegt sie ueber den Weg wieder ein).
			if ( typeof wipHideTransfer === 'function' ) { wipHideTransfer(); }
			// THEMA-eine-frage-zur-zeit: Bonus-Fragen + Uebertragen-Knopf erscheinen NUR auf
			// dem Weg "weiter zur Webseite" — nicht mehr automatisch mit dem Gold. Der Restore
			// setzt genau die Felder des gewaehlten Wegs zurueck (email/web) bzw. stellt die
			// offene "Noch ein Text?"-Frage wieder hin (kein Weg gewaehlt).
			wipRestoreMoreTextsPath( saved.moreTextsPath );
		}
		// BLOCK 2b (Tobias 2026-12-01): nach F5 stehen die Inhalte da, wie der Host sie
		// verlassen hat: Gold auf seiner Zeile, die Abschlusszeile, dann die Uebergabe mit
		// ihrer einen Frage (oder, wenn er sie beantwortet hat, ihrer Zeile). Erst der
		// gespeicherte Zustand der Uebergabe, damit wipBonusSectionClose sie nicht ungefragt
		// aufreisst, wenn sie schon zu war.
		var gespeicherteUebergabe = saved.handoffSection ? String( saved.handoffSection ) : '';
		if ( 'zu' === gespeicherteUebergabe ) { wipHandoffSection = 'zu'; }
		if ( wipBonusDone && 'offen' !== saved.textSection ) { wipBonusSectionClose(); }
		if ( gespeicherteUebergabe ) { wipHandoffSectionRestore( gespeicherteUebergabe ); }
		if ( saved.ratingRound ) { wipRatingRound = parseInt( saved.ratingRound, 10 ) || 1; }
		// P4: freigegebene Einladungstexte ueberleben das Neuladen — das Akkordeon wird aus den
		// wiederhergestellten Fakten (facts.accepted_invitation) neu gerendert.
		setTimeout( function () {
			if ( typeof wipRenderInviteAccordion === 'function' ) { wipRenderInviteAccordion(); }
		}, 0 );
		// P5 v4.0: einmal weggeklickt bleibt weggeklickt, auch nach einem Neuladen.
		if ( saved.leaveShown ) { wipLeaveShown = true; }
		// DER FLUSS (Pruefer-Fund 3, Tobias 2026-10-06): die Uebergabe-Tafel und die letzte
		// Relay-Position kommen mit zurueck. Ohne handoffOpened faellt `uebertragen` nach F5
		// auf "offen" zurueck — der Host saehe das Bild-4-Symptom erneut.
		if ( saved.handoffOpened ) { wipHandoffOpened = true; }
		if ( saved.flow && typeof saved.flow === 'object' && saved.flow.jetzt ) { wipFlow = saved.flow; }
		// OBERFLAECHE (Tobias 2026-10-06): die Relay-Texte kommen mit zurueck — wipApplyOberflaeche
		// setzt daraus am Ende des Restores dieselbe Sprache wie vor dem Neuladen.
		if ( saved.oberflaeche && typeof saved.oberflaeche === 'object' ) { wipOberflaeche = saved.oberflaeche; }
		// flowStep/flowChoice werden BEWUSST nicht wiederhergestellt: sie gehoeren zu genau
		// einem Zug (der Klick ist mit der wiederhergestellten Antwort schon verdaut). Ein
		// zweiter Versand derselben Wahl waere eine falsche Aussage ueber den aktuellen Zug.
		// THEMA-eine-frage-zur-zeit (2026-09-09): der Restore darf die Sorten-Frage nur von
		// selbst zeigen, wenn der gespeicherte Zustand belegt, dass der Assistent fertig gefragt
		// hat (saved.modelReady). Ohne diesen Beleg erscheint sie nach einem Reload nicht mehr
		// automatisch — wer sie will, gibt dem Assistenten einen Zug, der ready=true meldet.
		if ( saved.modelReady ) { wipModelReady = true; }
		// ZWEI FRAGEN, EIN CHIP (Tobias 2026-09-11): die Zahl der offenen Fragen gehoert zum
		// Zustand — sonst koennte ein Chip-Klick nach dem Neuladen wieder als vollstaendige
		// Antwort durchgehen.
		wipOpenQuestions = ( saved.openQuestions && 'number' === typeof saved.openQuestions )
			? Math.max( 0, Math.min( 20, saved.openQuestions | 0 ) )
			: 0;
		if ( saved.moreTextsPath ) { wipMoreTextsPath = String( saved.moreTextsPath ); }
		// ANDERER KANAL (Tobias 2026-09-11): der offene Kanal-Dialog kommt mit zurueck. Ist der
		// Kanalname schon in den wiederhergestellten Fakten, startet der naechste fertige
		// Modell-Zug die Custom-Erzeugung; ist er noch offen, fragt der Chat weiter.
		if ( saved.customPending ) { wipCustomPending = true; }
		// F1 (Prueferbefund 2026-09-11): den beim Kanal-Dialog bereits bekannten Kanal
		// mit zurueckholen — die Luecke darf nach F5 nicht wieder aufgehen.
		if ( saved.customChannelBefore ) { wipCustomChannelBefore = String( saved.customChannelBefore ).toLowerCase().trim(); }

		// Barometer-Stand gehoert ebenfalls zur Sitzung (Tobias 2026-07-30: "nach dem
		// Wiederherstellen muss der Bildschirm genau so aussehen wie vor dem Neuladen") — inklusive
		// einer selbst gewaehlten Stufe (Auftrag 3, Tobias 2026-07-31): eine gespeicherte manuelle
		// Wahl geht direkt ueber wipRenderQualityBarometer() auf den Schirm, damit sie nicht durch
		// den naechsten automatischen Wert ueberschrieben wird, bevor ueberhaupt eine neue
		// Modell-Antwort da ist.
		if ( saved.quality && saved.quality.stage ) {
			if ( saved.quality.manual ) {
				wipQualityManual = true;
				wipRenderQualityBarometer( saved.quality.stage, saved.quality.next );
			} else {
				updateQualityBarometer( saved.quality.stage, saved.quality.next );
			}
		}

		var hint = document.getElementById( 'wip_resumed_hint' );
		if ( hint ) {
			hint.hidden = false;
			// "Nach ein paar Sekunden, oder sobald die erste neue Nachricht geschrieben ist" — beide
			// Wege gebaut: dieser Timer deckt den Fall ab, dass jemand nur liest und nichts Neues
			// schreibt; wipRevealAfterFirstTurn() (oben) deckt den Fall ab, dass sofort weitergetippt
			// wird. `hint` bleibt hier gueltig (Closure), auch wenn spaeter erneut restored wird.
			window.setTimeout( function () { hint.hidden = true; }, 6000 );
		}
		wipRevealAfterFirstTurn();
		// ALLES IN DEN CHAT (2026-09-09): stand der Host beim Neuladen schon vor dem Text
		// (Fakten reichen, noch kein Text), wird jetzt — wie im Live-Zug — der bekannte Kanal
		// direkt geschrieben (facts.channel), sonst der volle Satz ("invites"); keine
		// Sorten-Frage mehr. wipCanAskType() prueft selbst, ob schon Text/Gold da ist.
		// THEMA-eine-frage-zur-zeit (2026-09-09): NUR wenn der gespeicherte Zustand belegt, dass
		// der Assistent fertig gefragt hat (wipModelReady aus saved.modelReady). Nie rein aus
		// Thema+Zielgruppe, solange eine offene Frage im Raum stehen koennte.
		// Prüferbefund 2026-09-17 (Runde 2): der Custom-Kanal-Dialog darf auch nach dem Neuladen
		// nicht umgangen werden — sonst schreibt der Reload im Custom-Fall den Standard-Text
		// ("invites"), genau der Falsch-Kanal, den der Live-Riegel verhindert.
		if ( ! wipCustomPending && wipModelReady && wipCanAskType() ) { wipAutoStartChannel(); }
		// CHRONOLOGIE (Tobias 2026-09-11): zuletzt die entlassenen gefuehrten Schritte an ihre
		// aufgezeichnete Stelle zwischen den Zuegen setzen. Danach sieht der Verlauf nach dem
		// Neuladen genau so aus wie vorher — Gold zwischen den beiden Gespraechsphasen, nicht
		// ganz unten. MUSS nach allen Anzeige-Zustaenden (Gold/E-Mail) und nach dem erzeugten
		// Text stehen, sonst finden die Schritte ihre Stelle nicht.
		wipReleaseRestoredFlow( saved, wipTurnNo );
		// A2 (Prueferbefund 2026-09-12): die Uebergabe-Checkliste wiederherstellen — Fortschritt
		// UND die aktuelle Frage. GANZ am Ende, damit die Chat-Wiederherstellung (die die
		// Fragen-Bubbles nicht kennt, weil addBubble kein history schreibt) nicht dazwischenfunkt
		// und kein Duplikat entsteht.
		// Der Verbinden-Knopf ueberlebt das Neuladen (Tobias 2026-09-13): war der Schritt
		// "Verbinden" erreicht, wird die Karte mit "In meinem WordPress oeffnen" wieder
		// gezeichnet — die Antworten des Dialogs stehen dafuer in der Sitzung (saved.connect).
		// VOR der Checkliste, damit die Reihenfolge Knopf -> Checkliste stimmt.
		if ( saved.connect && saved.connect.ready && saved.connect.origin ) {
			wipConnectOpenOrigin = String( saved.connect.origin );
			wipConnectStarted = true;
			wipConnectReady = true;
			wipConnectShowConnect();
		}
		if ( saved.checklist ) { wipChecklistRestore( saved.checklist ); }
		// OBERFLAECHE (Tobias 2026-10-06): zuletzt die gespeicherte Relay-Oberflaeche anwenden —
		// sonst stuenden die Labels nach F5 wieder im englischen Grundzustand. Rein anzeigend.
		wipApplyOberflaeche();
		// Die Notiz der aufgeschobenen Schritte ueberlebt das Neuladen (Tobias 2026-12-01).
		if ( typeof wipSpaeterRender === 'function' ) { wipSpaeterRender(); }
		// DIE OBERFLAECHE SPRICHT DIE SPRACHE DES GESPRAECHS (Tobias 2026-11-28, live gemessen):
		// der Seitencache liefert die Seite englisch, die Uebersetzung kommt erst per JavaScript
		// nach. Waehrend dieses Fensters laeuft die Wiederherstellung — und die Saetze, die sie
		// selbst schreibt, kamen deshalb englisch ("Noted, your webinar will be in German.",
		// "Another text?"), waehrend Chat und Fluss danach deutsch waren.
		//
		// HIER STAND EIN PAKET-NACHLADEN (Tobias 2026-12-01, gemessen und wieder entfernt):
		// erst mit facts.language (der WEBINAR-Sprache — ein deutsches Gespraech ueber ein
		// englisches Webinar wurde damit nach jedem F5 englisch), dann mit uiLocale. Beides
		// ist falsch: die Seite ist zwischengespeichert und kommt IMMER englisch, also ist
		// uiLocale hier "en" und ueberschrieb die deutsche Fassung, die autoUiLanguageSignal()
		// parallel geholt hat (gemessen: ui=en nach F5, obwohl der Host deutsch spricht).
		// Das Paket der Oberflaeche holt genau eine Stelle: autoUiLanguageSignal() beim Aufbau,
		// aus Merkzeichen oder Browsersprache. Die Saetze, die diese Wiederherstellung schreibt,
		// schweigen darum (siehe wipSetDetectedLanguage: waehrend wipRestoring kein Hinweis).
		// wipRevealSidebar() + updateCountdown() already ran inside updateFacts() above when any
		// saved fact had a real value — nothing left to do here for a real, non-empty restore.
		return true;
	}
	// Letztes "normales" Kind des Verlaufs (kein Sammel-Block, kein entlassener Schritt) —
	// Anker fuer Schritte, die ganz am Ende standen (at >= Anzahl der Zuege).
	function wipLastPlainChild() {
		for ( var i = chatLog.children.length - 1; i >= 0; i-- ) {
			var c = chatLog.children[ i ];
			if ( wipIsFlowBlock( c ) ) { continue; }
			// Auch die generierte Text-Bubble ist kein regulaerer Anker: ein Schritt darf sich
			// nicht relativ zur Text-Marke verankern (PRUEFER-BEFUND 2026-09-11). Erkannt wird
			// sie ueber ihre Klasse UND ihr Erzeugungs-Merkmal — die Klasse bekommt sie erst
			// beim Platzieren, das Merkmal schon bei der Erzeugung.
			if ( c.classList && c.classList.contains( 'wip-text-mark' ) ) { continue; }
			if ( c.getAttribute && '1' === c.getAttribute( 'data-wip-generated' ) ) { continue; }
			return c;
		}
		return null;
	}
	// Nummer des Zuges, hinter dem `el` im Verlauf steht: zaehlt die Zellen mit data-wip-turn
	// VOR `el` — exakt die Nummer, die wipReleaseRestoredFlow() beim naechsten Restore sucht.
	function wipTurnCountBefore( el ) {
		var n = 0;
		for ( var i = 0; i < chatLog.children.length; i++ ) {
			var c = chatLog.children[ i ];
			if ( c === el ) { break; }
			if ( c.getAttribute && c.getAttribute( 'data-wip-turn' ) ) { n++; }
		}
		return n;
	}
	// CHRONOLOGIE-FIX (PRUEFER-BEFUND 2026-09-11, HOCH): wipFlowMarks aus den TATSAECHLICH im
	// Verlauf stehenden Marken neu aufbauen. Ohne das blieb wipFlowMarks nach einem Restore
	// leer, und wipRestoreSession() schrieb mit dem End-wipSaveSession() ein `flowMarks: []` —
	// der ZWEITE Reload warf Gold/E-Mail dann ans Ende (Chronologie weg). at wird aus der
	// echten Position der Zelle abgeleitet (Anzahl der Zuege davor) und passt damit exakt zur
	// data-wip-turn-Nummerierung. Reihenfolge = DOM-Reihenfolge.
	function wipRebuildFlowMarks() {
		wipFlowMarks.length = 0;
		for ( var i = 0; i < chatLog.children.length; i++ ) {
			var c = chatLog.children[ i ];
			if ( ! c.classList ) { continue; }
			if ( c.classList.contains( 'wip-text-mark' ) ) {
				wipFlowMarks.push( { text: true, at: wipTurnCountBefore( c ) } );
			} else if ( c.classList.contains( 'wip-flow-step' ) && c.id ) {
				wipFlowMarks.push( { id: c.id, at: wipTurnCountBefore( c ) } );
			}
		}
	}
	// Setzt die in flowMarks aufgezeichneten Schritte/Text-Marken an ihre Stelle zurueck.
	// at = Anzahl der Gespraechs-Zuege beim Entlassen; die Zuege tragen data-wip-turn, also ist
	// die Stelle exakt. Schritte, die im wiederhergestellten Zustand nicht sichtbar sind
	// (z. B. die E-Mail-Zeile eines anderen Wegs), bleiben im Sammel-Block.
	function wipReleaseRestoredFlow( saved, totalTurns ) {
		var marks = ( saved && Array.isArray( saved.flowMarks ) ) ? saved.flowMarks : [];
		// Einmal ermitteln: die eine wiederhergestellte Text-Bubble (kann mehrfach als Marke
		// vorkommen; sie wandert dann an die Stelle der letzten Marke — das ist die, die nach
		// dem Neuladen gezeigt wird).
		var textRow = chatLog.querySelector( '[data-wip-generated="1"]' );
		// PRUEFER-BEFUND 2026-09-11 (HOCH): die erzeugte Text-Bubble ist IMMER eine Text-Marke.
		// Die Kennzeichnung wird deshalb hier, VOR jedem Zweig, gesetzt — nicht erst beim
		// Platzieren. Vorher stand eine Text-Bubble nach einem Restore ohne Text-Eintrag in
		// flowMarks (bzw. im "steht schon genau richtig"-Frueh-Return unten) ohne
		// `wip-text-mark` da: die While-Schleife konnte sie nicht ueberspringen, das Gold
		// landete VOR dem Text (live ist "Text, dann Gold"), und wipRebuildFlowMarks() verlor
		// die Text-Marke (flowMarks nach Reload = nur {wip_gold}).
		if ( textRow ) { textRow.classList.add( 'wip-text-mark' ); }
		// Aeltere Sitzung ohne Aufzeichnung: das Sichtbare ans Ende, in Ablauf-Reihenfolge.
		// Nur DIESER Fall (keine flowMarks in der Sitzung) trifft den Notweg — sobald der
		// Restore Marken aufgebaut hat, greift er nicht mehr. wipRebuildFlowMarks() haelt den
		// Schnappschuss danach auch hier konsistent (inkl. der oben gesetzten Text-Marke),
		// damit der naechste Reload stabil bleibt.
		if ( ! marks.length ) {
			wipReleaseVisibleSteps();
			wipRebuildFlowMarks();
			return;
		}
		marks.forEach( function ( mark ) {
			if ( ! mark ) { return; }
			var isText = !! mark.text;
			var el = isText ? textRow : ( mark.id ? document.getElementById( mark.id ) : null );
			if ( ! el ) { return; }
			// Bereits in diesem Durchgang entlassen? (Text-Bubble wird immer repositioniert.)
			if ( ! isText && el.classList.contains( 'wip-flow-step' ) ) { return; }
			if ( ! wipStepVisible( el ) ) { return; }
			// PRUEFER-BEFUND 2026-09-11 (HOCH): Marke IMMER setzen, BEVOR ein Zweig — auch der
			// "steht schon genau richtig"-Frueh-Return unten — zurueckkehrt. Sonst fehlte die
			// Kennzeichnung genau dort und die While-Schleife ordnete das Gold vor den Text.
			if ( isText ) { el.classList.add( 'wip-text-mark' ); }
			else { el.classList.add( 'wip-flow-step' ); }
			var at = ( 'number' === typeof mark.at ) ? mark.at : totalTurns;
			if ( at <= 0 ) {
				// Vor jedem Gespraechs-Zug entlassen (praktisch nie) — an den Anfang setzen.
				var firstRow = chatLog.querySelector( '[data-wip-turn="1"]' ) || wipGenerateEl;
				if ( firstRow && firstRow !== el ) { chatLog.insertBefore( el, firstRow ); }
				return;
			}
			var anchor;
			if ( at >= totalTurns ) {
				// Stand ganz am Ende (hinter dem letzten Zug).
				anchor = wipLastPlainChild();
			} else {
				anchor = chatLog.querySelector( '[data-wip-turn="' + at + '"]' ) || wipLastPlainChild();
			}
			if ( ! anchor || anchor.parentNode !== chatLog || anchor === el ) { return; }
			// Reihenfolge bei gleicher Stelle halten: hinter schon eingefuegte Marken — aber
			// nie hinter/ueber die eigene Bubble hinweg.
			while ( anchor.nextSibling && anchor.nextSibling !== el && 1 === anchor.nextSibling.nodeType
				&& ( anchor.nextSibling.classList.contains( 'wip-flow-step' )
					|| anchor.nextSibling.classList.contains( 'wip-text-mark' ) ) ) {
				anchor = anchor.nextSibling;
			}
			if ( anchor.nextSibling === el ) { return; } // steht schon genau richtig, Marke sitzt
			anchor.parentNode.insertBefore( el, anchor.nextSibling );
		} );
		// Die Marken aus dem tatsaechlich platzierten Zustand neu aufbauen — damit die
		// End-Sicherung (wipRestoreSession -> wipSaveSession) den richtigen Stand traegt und
		// der ZWEITE Reload dieselbe Chronologie zeigt (PRUEFER-BEFUND 2026-09-11, HOCH).
		wipRebuildFlowMarks();
	}
	// Tobias 2026-07-30 (Ursache des Reload-Bugs gefunden): dieser Aufruf stand vorher HIER, weit
	// oben im Skript — aber `wipRevealAfterFirstTurn()`, `renderAsk()`, `renderFlatOptions()`,
	// `updateComposerLock()` und mehrere `var`s, die die Funktion oben braucht (z. B.
	// `exampleChipsRow`, `restartBtn`, `pdfBtnEl`, `typeInput`), werden erst WEITER UNTEN im
	// Skript zugewiesen. `var` wird zwar gehoisted, der WERT aber erst an der Stelle gesetzt, an
	// der die Zeile tatsaechlich läuft — rief die Wiederherstellung sich selbst an dieser fruehen
	// Stelle auf, waren all diese Variablen zum Zeitpunkt des Aufrufs noch `undefined`, jeder darauf
	// aufbauende Schritt schlug STILL fehl (kein Fehler im Log, einfach nichts passiert). Der
	// eigentliche Aufruf steht deshalb jetzt GANZ AM ENDE der Datei, nachdem jede Variable und jede
	// Funktion, die die Wiederherstellung braucht, wirklich existiert.

	// =========================================================================================
	// DREI TUEREN + WAS-KANNST-DU (THEMA-ai-webinar-writer-einstieg-chips, 2026-09-08).
	// Der Einstieg ist eine Chip-Zeile: "Thema finden", "Texte schreiben", "Technisch umsetzen"
	// und dezent "Was kannst du?". Drei Tueren oeffnen einen Zweig unten (Vorschlaege füllen
	// das Feld), die vierte antwortet inline. Nach einer Wahl raeumt der Zweig auf (Tobias:
	// "Knopf die ganze Zeit eingeblendet = schlecht"); mit der ersten echten Nachricht
	// verschwindet die ganze Zeile (wipRevealAfterFirstTurn unten).
	//
	// Die frueheren drei freien Beispiel-Chips (example_1..3) sind der Fallback der
	// Themen-Vorschlaege, wenn der Server keine aktuellen Themen liefert. Die frueheren
	// Start-Kacheln ("Neu"/"Verbessern") und der noidea-Knopf stehen nicht mehr frei auf dem
	// ersten Screen; das noidea-Tiefengespraech lebt als dezente Option im Thema-Zweig weiter
	// (sendChat(no_idea_msg), siehe wipDoorRenderSuggestions). Alle Elemente werden ueber
	// getElementById gefunden — die Position im Markup ist fuer das Verhalten ohne Bedeutung.
	// =========================================================================================
	var wipDoorRow = document.getElementById( 'wip_door_row' );
	var wipDoorPanel = document.getElementById( 'wip_door_panel' );

	function wipDoorClose() {
		if ( wipDoorPanel ) { wipDoorPanel.hidden = true; wipDoorPanel.textContent = ''; }
		if ( wipDoorRow ) { wipDoorRow.hidden = true; }
	}

	/**
	 * WANN DIE VIER EINSTIEGS-CHIPS DA SIND (Tobias 2026-12-01).
	 *
	 * Bis heute verschwanden sie mit der ERSTEN Nachricht. Damit waren sie weg, sobald das
	 * Gespraech anfing — genau dann, wenn der Host merkt, dass er doch lieber beim Thema
	 * anfangen will. Jetzt entscheidet der FLUSS: solange er die eigenen Fragen stellt (Thema,
	 * Zielgruppe, Kanal, Termin, auch der Umweg "Deine Seite lesen"), bleiben die Chips als
	 * Rueckweg stehen. Ab dem Schritt Texte traegt der Fluss, dann gehen sie.
	 *
	 * @param {string} jetzt Schritt des Flusses, leer wenn er noch nicht geantwortet hat.
	 */
	function wipDoorSyncFlow( jetzt ) {
		if ( ! wipDoorRow ) { return; }
		// DIE TUER-CHIPS GEHOEREN ZUM ALTEN EINSTIEG (Tobias 2026-12-03, auf Staging gesehen):
		// ab der Zielgruppe standen vier Knoepfe mitten im Fluss ("Find a topic", "Write the
		// texts", "Set it up technically", "What can you do?"). Sie beantworten keine Frage und
		// fuehren in einen zweiten Weg. Der Fluss fragt selbst; die Reihe bleibt zu.
		wipDoorRow.hidden = true;
		if ( wipDoorPanel ) { wipDoorPanel.hidden = true; wipDoorPanel.textContent = ''; }
	}

	function wipDoorFillInput( text ) {
		chatInput.value = text || '';
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipSyncSendButton();
		chatInput.focus();
	}

	// Vorschlaege in den Zweig zeichnen: bis zu drei Themen + "Ich schreibe es unten rein".
	// Im Thema-Zweig zusaetzlich die dezente noidea-Option (Tiefengespraech statt Themenliste).
	function wipDoorRenderSuggestions( door, topics ) {
		if ( ! wipDoorPanel ) { return; }
		wipDoorPanel.textContent = '';
		var list = document.createElement( 'div' );
		list.className = 'wip-door-topicrow';
		var chosen = topics && topics.length ? topics : [ 'example_1', 'example_2', 'example_3' ];
		var real = topics && topics.length ? topics : null;
		chosen.forEach( function ( t ) {
			var btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.className = 'wip-door-optbtn';
			if ( real ) {
				btn.textContent = t;
			} else {
				// Fallback: i18n-Schluessel — data-i18n haengt den Knopf an den Sprachwechsel.
				btn.setAttribute( 'data-i18n', t );
				btn.textContent = i18n[ t ] || t;
			}
			btn.addEventListener( 'click', function () {
				wipDoorFillInput( real ? t : ( i18n[ t ] || t ) );
				wipDoorClose();
			} );
			list.appendChild( btn );
		} );
		wipDoorPanel.appendChild( list );

		var writeBtn = document.createElement( 'button' );
		writeBtn.type = 'button';
		writeBtn.className = 'wip-door-writebtn';
		writeBtn.setAttribute( 'data-i18n', 'door_write' );
		writeBtn.textContent = i18n.door_write || 'I wrote it below';
		writeBtn.addEventListener( 'click', function () {
			// Nur Fokus ins leere Feld, keine Vorschlaege mehr — der Zweig raeumt auf.
			chatInput.focus();
			wipDoorClose();
		} );
		wipDoorPanel.appendChild( writeBtn );

		// Das Tiefengespraech fuer "ich habe ueberhaupt keine Idee" lebt nur im Thema-Zweig.
		if ( 'topic' === door ) {
			var noIdeaDoor = document.createElement( 'button' );
			noIdeaDoor.type = 'button';
			noIdeaDoor.className = 'wip-door-writebtn';
			noIdeaDoor.setAttribute( 'data-i18n', 'no_idea' );
			noIdeaDoor.textContent = i18n.no_idea || 'I have no idea which webinar to run';
			noIdeaDoor.addEventListener( 'click', function () {
				sendChat( i18n.no_idea_msg || 'I have no idea which webinar I should run. Please ask me a few questions.' );
			} );
			wipDoorPanel.appendChild( noIdeaDoor );
		}
	}

	// "Was kannst du?" ist eine statische Antwort, kein Modell-Aufruf — als HTML-Schluessel,
	// damit der Sprachwechsel den ganzen Block neu zeichnet.
	function wipDoorShowAnswer() {
		if ( ! wipDoorPanel ) { return; }
		if ( ! wipDoorPanel.hidden ) {
			wipDoorPanel.hidden = true;
			wipDoorPanel.textContent = '';
			return;
		}
		wipDoorPanel.textContent = '';
		var box = document.createElement( 'div' );
		box.className = 'wip-door-answer';
		box.setAttribute( 'data-i18n', 'door_what_answer' );
		box.innerHTML = i18n.door_what_answer || '';
		wipDoorPanel.appendChild( box );
		wipDoorPanel.hidden = false;
	}

	function wipDoorOpenTexts( door ) {
		if ( ! wipDoorPanel || ! wipDoorRow ) { return; }
		wipDoorRow.hidden = true;
		wipDoorPanel.hidden = false;
		wipDoorPanel.textContent = '';
		var loading = document.createElement( 'div' );
		loading.className = 'wip-door-loading';
		loading.textContent = i18n.door_topics_load || 'Looking for current topics…';
		wipDoorPanel.appendChild( loading );

		var uiCode = ( uiLangSelect && uiLangSelect.value ) ? String( uiLangSelect.value ) : String( uiLocale || 'en' );
		var payload = 'action=wi_prompter_topics&nonce=' + encodeURIComponent( nonce )
			+ '&locale=' + encodeURIComponent( 'de' === uiCode ? 'de' : 'en' );
		if ( consentBox && consentBox.checked ) { payload += '&learn_consent=1'; }

		fetch( ajaxUrl + '?' + payload, { method: 'GET', headers: { 'Accept': 'application/json' } } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( data ) {
				var topics = ( data && data.success && data.data && Array.isArray( data.data.topics ) ) ? data.data.topics : [];
				wipDoorRenderSuggestions( door, topics );
			} )
			.catch( function () { wipDoorRenderSuggestions( door, [] ); } );
	}

	if ( wipDoorRow ) {
		Array.prototype.forEach.call( wipDoorRow.querySelectorAll( '.wip-door-btn' ), function ( btn ) {
			btn.addEventListener( 'click', function () {
				var door = btn.getAttribute( 'data-door' );
				if ( 'topic' === door || 'texts' === door ) {
					// Beide Tueren oeffnen denselben Themen-Zweig; nur "Thema finden" haengt
					// die noidea-Option an (wipDoorRenderSuggestions unterscheidet per door).
					wipDoorOpenTexts( door );
				} else if ( 'tech' === door ) {
					wipDoorFillInput( i18n.door_tech_start || 'I want to implement my webinar technically in WordPress.' );
					wipDoorClose();
				} else if ( 'what' === door ) {
					wipDoorShowAnswer();
				}
			} );
		} );
	}

	// BEIRAT-DHH R14 (Tobias 2026-07-30): "erst sichtbar, wenn schon etwas gesammelt ist" — the
	// restart link, the attach button, the sidebar, and the example chips all key off the same
	// moment: has a real conversation actually started. wipRevealAfterFirstTurn() runs once, right
	// after the first sent message (see sendChat() below) and once more inside wipRestoreSession()
	// for a reloaded conversation that already has history.
	var restartBtn = document.getElementById( 'wip_restart' );
	var pdfBtnEl = document.getElementById( 'wip_pdf_btn' );
	// P2 v4.0 (Tobias 2026-08-04): die Weltkugel gehoert zum selben Moment wie die Bueroklammer —
	// beide sind Quellen-Knoepfe, beide erscheinen, sobald es ueberhaupt ein Thema gibt, zu dem
	// eine Quelle passen koennte. Startknoepfe und "Ich habe keine Ahnung" gehen im selben Zug,
	// sie haben ihre Aufgabe dann erledigt.
	var linkBtnEl = document.getElementById( 'wip_link_btn' );
	// Entfernte Einstiegs-Elemente (Beispiel-Chips, Start-Kacheln, noidea-Zeile) — die
	// Variablen bleiben als null-tolerante Referenzen, damit die Reveal-Guards unten laufen.
	var exampleChipsRow = document.getElementById( 'wip_example_chips' );
	var startChoiceRow = document.getElementById( 'wip_start_choice' );
	var startHelpRow = document.getElementById( 'wip_starthelp' );
	function wipRevealAfterFirstTurn() {
		if ( restartBtn ) { restartBtn.hidden = false; }
		if ( pdfBtnEl ) { pdfBtnEl.hidden = false; }
		if ( linkBtnEl ) { linkBtnEl.hidden = false; }
		if ( startChoiceRow ) { startChoiceRow.hidden = true; }
		if ( startHelpRow ) { startHelpRow.hidden = true; }
		if ( exampleChipsRow ) { exampleChipsRow.style.display = 'none'; }
		// DIE VIER EINSTIEGS-CHIPS HAENGEN AM FLUSS, NICHT AN DER ERSTEN NACHRICHT
		// (Tobias 2026-12-01): sie bleiben, solange das Gespraech seine eigenen Fragen stellt,
		// damit der Host jederzeit zu "Thema finden" zurueck kann. Ab dem Schritt Texte traegt
		// der Fluss, dann gehen sie. Siehe wipDoorSyncFlow().
		var wipJetzt = ( wipFlow && wipFlow.jetzt ) ? wipFlow.jetzt : '';
		if ( typeof wipDoorSyncFlow === 'function' ) { wipDoorSyncFlow( wipJetzt ); }
		else if ( wipDoorRow ) { wipDoorRow.hidden = true; }
		if ( wipDoorPanel ) { wipDoorPanel.hidden = true; }
		// Tobias 2026-07-31 ("ein Hinweis, der bleibt, ist kein Hinweis mehr, sondern Moebli-
		// erung"): der "Gespraech von vorhin"-Hinweis hat seine Aufgabe erledigt, sobald die
		// erste NEUE Nachricht abgeschickt wird — spaetestens dann weiss der Host es laengst.
		var resumedHintEl = document.getElementById( 'wip_resumed_hint' );
		if ( resumedHintEl ) { resumedHintEl.hidden = true; }
	}

	if ( restartBtn ) {
		restartBtn.addEventListener( 'click', function () {
			// Tobias 2026-07-30: "eine Rueckfrage davor, wenn schon etwas gesammelt ist" — a button
			// that silently destroys twenty minutes of typed answers is the same mistake in new
			// clothes. Nothing to lose (fresh page) -> no confirm needed, per the plugin's own "+"
			// (see startNewAgentHistorySession() in assets/wi-agent-admin.js), which also skips the
			// confirm precisely because it archives the old session first — this page has no server
			// history to archive into, so the confirm is the honest substitute for that safety net.
			if ( history.length && ! window.confirm( i18n.restart_confirm || 'Start over? Your current conversation will be deleted.' ) ) {
				return;
			}
			// Tobias 2026-07-30 ("es wird nicht mehr geleert" — der eigentliche Fund): der Klick
			// hat schon immer wipClearSavedSession() + reload() ausgefuehrt — nur griff das nie,
			// weil window.location.reload() selbst ein "unload" ist, und die beforeunload/pagehide-
			// Listener weiter unten (fuer die ECHT versehentliche Reload-Rettung gedacht) den
			// gerade geloeschten Stand aus dem noch im Speicher stehenden `history`/`facts` sofort
			// wieder zurueckschrieben, bevor die neue Seite ueberhaupt lud. Das Haekchen war also
			// nie das Problem — dieses Flag schaltet die Autosave-Rettung fuer GENAU diesen einen,
			// absichtlichen Reload aus.
			wipSkipUnloadSave = true;
			wipClearSavedSession();
			window.location.reload();
		} );
	}

	// (Tobias 2026-08-28): the send arrow is grey + dead while there is nothing to send, so
	// nobody can click it into an error. Enabled the moment there is text in the field.
	// SCHLANGE VON EINER (Tobias 2026-12-01): laeuft ein Zug, bleibt das Feld offen und der
	// Sender FREI — die Nachricht wartet dann. Gesperrt ist er nur, wenn nichts zu senden ist
	// oder die eine Wartestelle schon belegt ist (dann steht der Text im Feld und niemand
	// verliert ihn). Ist der Zug vorbei, geht die wartende Nachricht von selbst raus.
	// DER PLATZHALTER PASST INS FELD (Tobias 2026-12-03, Phase 7).
	//
	// Auf dem Handy stand "z. B. Ich will Menschen zeigen, wie sie endlich wieder gut
	// schlafen" mitten im Wort abgeschnitten im Eingabefeld. Ein Platzhalter ist ein
	// Beispiel, kein Satz zum Mitlesen. Darum: passt der volle Satz nicht, nimmt die Seite
	// den ersten Teilsatz (bis zum ersten Komma), sonst kuerzt sie an der letzten
	// Wortgrenze mit "…". Kein neuer Text, keine Uebersetzung: derselbe Satz, nur kuerzer.
	function wipFitPlaceholder() {
		if ( ! chatInput ) { return; }
		if ( ! chatInput.getAttribute( 'data-wip-ph-full' ) ) {
			var voll = chatInput.getAttribute( 'placeholder' ) || '';
			if ( ! voll ) { return; }
			chatInput.setAttribute( 'data-wip-ph-full', voll );
		}
		var vollText = chatInput.getAttribute( 'data-wip-ph-full' ) || '';
		var breite = chatInput.clientWidth || 0;
		if ( ! breite || ! vollText ) { return; }
		// Grobe Schaetzung: 16px Schrift, rund 7,6px je Zeichen. Lieber etwas zu knapp.
		var maxZeichen = Math.floor( breite / 7.6 );
		if ( vollText.length <= maxZeichen ) {
			chatInput.setAttribute( 'placeholder', vollText );
			return;
		}
		var komma = vollText.indexOf( ',' );
		if ( komma > 0 && komma <= maxZeichen ) {
			chatInput.setAttribute( 'placeholder', vollText.slice( 0, komma ) );
			return;
		}
		var kurz = vollText.slice( 0, Math.max( 1, maxZeichen - 1 ) );
		kurz = kurz.replace( /\s+\S*$/, '' ).replace( /[\s,;:.]+$/, '' );
		chatInput.setAttribute( 'placeholder', kurz + '\u2026' );
	}

	function wipSyncSendButton() {		if ( ! chatSend ) { return; }
		if ( ! wipGenerating && ! wipTurnBusy && '' !== wipPendingSend ) { wipFlushQueue(); return; }
		var hatText = !!( chatInput && chatInput.value && chatInput.value.trim() );
		var belegt = ( wipGenerating || wipTurnBusy ) && '' !== wipPendingSend;
		chatSend.disabled = ! hatText || belegt;
	}

	// Die eine wartende Nachricht abschicken. Wird gerufen, sobald kein Zug mehr laeuft.
	function wipFlushQueue() {
		if ( '' === wipPendingSend ) { return; }
		if ( wipGenerating || wipTurnBusy ) { return; }
		var text = wipPendingSend;
		wipPendingSend = '';
		wipQueueHintClear();
		if ( ! chatInput ) { return; }
		// Wie getippt: der Text kommt ins Feld und geht den normalen Weg. So gilt dieselbe
		// Pruefung (Zustimmung, Turnstile, Fluss-Satz) wie bei jeder Handeingabe.
		chatInput.value = text;
		chatInput.style.height = 'auto';
		sendChat();
	}

	// Die Zeile, die sagt, dass etwas wartet. EINE Zeile, nicht je Nachricht eine.
	function wipQueueHintClear() {
		var old = document.getElementById( 'wip_queue_hint' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
	}
	function wipQueueHintShow() {
		var rueck = ( window.WIFlowConfig && window.WIFlowConfig.texte ) ? window.WIFlowConfig.texte : {};
		wipQueueHintClear();
		var line = document.createElement( 'div' );
		line.id = 'wip_queue_hint';
		line.className = 'wip-flow-hint';
		line.setAttribute( 'role', 'status' );
		line.textContent = i18n.flow_wartet || rueck.wartet || 'Waiting: this goes out as soon as the answer is here.';
		wipChatInsert( line );
	}
	// Der Klick auf den Sender: laeuft ein Zug, wandert der Text in die Schlange.
	function wipSendOrQueue() {
		if ( wipGenerating || wipTurnBusy ) {
			var text = chatInput ? chatInput.value.trim() : '';
			if ( ! text || '' !== wipPendingSend ) { return; }
			wipPendingSend = text;
			chatInput.value = '';
			chatInput.style.height = 'auto';
			wipQueueHintShow();
			wipSyncSendButton();
			return;
		}
		sendChat();
	}

	chatInput.addEventListener( 'input', function () {
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipSyncSendButton();
	} );
	wipSyncSendButton();

	// Live-Diktat — Logik 1:1 aus dem WI-KI-Agenten uebernommen (Tobias' zwei Regeln, heute im
	// Admin repariert, siehe webinarignition-premium/assets/wi-agent-admin.js #A1263/#E-006):
	// 1) Vorhandener Text bleibt stehen, Gesprochenes wird angehaengt, nie ersetzt.
	// 2) Greift der Mensch ins Feld (tippen/Klick), stoppt das Diktat sofort und seine
	//    Korrektur gilt — kein Zurueckspringen beim spaeteren Stopp.
	var micBtn = document.getElementById( 'wip_mic' );
	var mic = {
		recording: false, recognition: null, finals: [], interim: '', base: '', lastText: '',
		pendingFinish: false, restartScheduled: false, lastResultConfidence: 0,
		// DER EINE ZUSTAND (Tobias 2026-12-03, Phase 6): siehe wipMicState().
		state: 'idle', error: '',
		// Record-then-transcribe (local Whisper) state — same shape as the backend agent.
		mode: '', stream: null, chunks: [], recorder: null, whisper: null, whisperLoading: null,
		transformers: null, transcribing: false, starting: false, cancelMicStart: false, loadMs: 0
	};

	function getSpeechRecognitionCtor() {
		return window.SpeechRecognition || window.webkitSpeechRecognition || null;
	}
	// (Tobias 2026-08-27): Brave ships webkitSpeechRecognition but strips the Google speech
	// backend, so live dictation always fails there with a network error. Detect it explicitly —
	// never trust the constructor alone, and never guess from the user agent (Chromium can lie).
	function wipIsBraveBrowser() {
		try { return !!( navigator.brave && navigator.brave.isBrave ); } catch ( e ) { return false; }
	}
	function wipWebSpeechBlocked() {
		try {
			var raw = sessionStorage.getItem( 'wip_ws_blocked' );
			if ( ! raw ) { return false; }
			if ( Date.now() - parseInt( raw, 10 ) > 10 * 60 * 1000 ) { sessionStorage.removeItem( 'wip_ws_blocked' ); return false; }
			return true;
		} catch ( e ) { return false; }
	}
	function wipSetWebSpeechBlocked() {
		try { sessionStorage.setItem( 'wip_ws_blocked', String( Date.now() ) ); } catch ( e ) { /* ignore */ }
	}
	// Live Web Speech is only considered usable when the browser REALLY has it: a constructor
	// alone is not enough (Brave), and a runtime network failure marks it blocked for the session.
	// S3: the shared module also knows the secure context and Brave through its own measurement.
	function wipWebSpeechUsable() {
		if ( window.wiVoice && 'function' === typeof window.wiVoice.can && ! window.wiVoice.can( 'live' ) ) {
			return false;
		}
		return !! getSpeechRecognitionCtor() && ! wipIsBraveBrowser() && ! wipWebSpeechBlocked();
	}
	// The record path needs the browser APIs here; whether a microphone exists at all is async
	// and arrives through wiVoice.guide() in wipApplyVoiceGuide().
	function wipCanRecordNow() {
		if ( window.wiVoice && 'function' === typeof window.wiVoice.can && ! window.wiVoice.can( 'record' ) ) {
			return false;
		}
		return !!( navigator.mediaDevices && navigator.mediaDevices.getUserMedia && typeof MediaRecorder !== 'undefined' );
	}
	// S3 (Plan spracheingabe.md, §5a): Grund und Handgriff je Ursache. Englisch ist die Quelle,
	// die Uebersetzung kommt ueber die eigene Textdomain dieser Seite.
	function wipVoiceHintText( cause ) {
		var voice = window.wiVoice;
		if ( ! cause || ! voice || 'function' !== typeof voice.hint ) {
			return '';
		}
		var key = 'mic_cause_' + String( cause ).replace( /-/g, '_' );
		var one = {};
		one[ cause ] = { reason: i18n[ key ] || '', action: i18n[ key + '_action' ] || '' };
		return voice.hint( cause, one );
	}
	// Method preference: 'webspeech' (default when live dictation works) or 'record' (local
	// Whisper). Persisted; a browser without live Web Speech (Brave/Safari/Firefox) starts on
	// 'record' so the mic just works.
	var WIP_MIC_METHOD_STORAGE_KEY = 'wip_mic_method';
	function wipMicMethodPreference() {
		try {
			var v = ( localStorage.getItem( WIP_MIC_METHOD_STORAGE_KEY ) || '' ).trim();
			return 'record' === v ? 'record' : 'webspeech';
		} catch ( e ) { return 'webspeech'; }
	}
	function wipSetMicMethodPreference( method ) {
		try {
			if ( 'record' === method ) { localStorage.setItem( WIP_MIC_METHOD_STORAGE_KEY, 'record' ); }
			else { localStorage.removeItem( WIP_MIC_METHOD_STORAGE_KEY ); }
		} catch ( e ) { /* ignore */ }
	}
	// (Tobias 2026-08-27): mic status/error text lives INLINE, left of the mic button — right where
	// the visitor is looking — instead of below in the general #wip_status line or in the text
	// field. Empty clears it.
	function wipSetMicStatus( text ) {
		var el = document.getElementById( 'wip_mic_status' );
		if ( el ) { el.textContent = text || ''; }
	}

	function wiJoinDictation( base, text ) {
		base = ( base || '' ).replace( /\s+$/, '' );
		text = ( text || '' ).trim();
		if ( ! base ) { return text; }
		if ( ! text ) { return base; }
		return base + ' ' + text;
	}

	// Erkennungssprache — 1:1 aus dem WI-KI-Agenten uebernommen (normalizeSpeechLang(),
	// assets/wi-agent-admin.js). Tobias 2026-07-30: Deutsch gesprochen wurde Englisch
	// erkannt, weil die Erkennung ohne "lang" die Browser-Voreinstellung nimmt. Die
	// Basis-Quelle ist hier facts.language (dasselbe geteilte Feld wie im Plugin) — vom
	// Sprachfeld dieser Seite gesetzt, vom Chat ueberschreibbar, nie vom Browser geraten.
	// E-030 (Tobias 2026-07-31): the recognizer only ever listens in ONE language at a time —
	// whatever tag it gets below. Before this map only "de" and "en" got a full region tag
	// (de-DE, en-US); a bare code like "es" for the other five languages in the dropdown
	// (wi_prompter_language_options()) went through unchanged and the recognizer silently
	// fell back to the browser/OS default — which is why dictating Spanish came back as
	// German word-salad on a German-locale machine: it was never actually listening for
	// Spanish. Same map as assets/wi-agent-admin.js normalizeSpeechLang().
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
		if ( ! lang ) { return 'de-DE'; }
		var lower = lang.toLowerCase();
		if ( lower.indexOf( '-' ) > 0 ) {
			var parts = lang.split( '-' );
			return parts[ 0 ].toLowerCase() + '-' + parts[ 1 ].toUpperCase();
		}
		if ( WI_SPEECH_LANG_REGIONS[ lower ] ) { return WI_SPEECH_LANG_REGIONS[ lower ]; }
		return lang;
	}
	// E-032 (Tobias 2026-07-31): "die Sprachen, die Web Speech kann" — same list and same
	// source as assets/wi-agent-admin.js (Google Cloud Speech-to-Text documentation,
	// cloud.google.com/speech-to-text/docs/languages, fetched 2026-07-31 — the closest citable
	// source for Chrome's built-in recognizer, which MDN does not separately document; Safari's
	// own coverage is not separately confirmed). Same three-rule shape as
	// wi_prompter_nearest_ui_lang() in wi-prompter.php: exact match wins, then a close relative,
	// then English — never a silent guess at an unsupported code.
	var WI_SPEECH_LANG_RELATIVES = {
		gsw: 'de', lb: 'de', bar: 'de',
		gl: 'pt', oc: 'fr', co: 'it', sc: 'it',
		sco: 'en', ms: 'id', sr: 'hr', sl: 'hr'
	};
	function nearestSpeechLang( raw ) {
		var base = ( raw || '' ).toString().trim().toLowerCase().split( /[-_]/ )[ 0 ];
		if ( ! base ) { return 'en'; }
		if ( WI_SPEECH_LANG_REGIONS[ base ] ) { return base; }
		if ( WI_SPEECH_LANG_RELATIVES[ base ] ) { return WI_SPEECH_LANG_RELATIVES[ base ]; }
		return 'en';
	}
	// E-032: "Auto" means the BROWSER's own language (Tobias, correcting an earlier, more
	// complicated reading of "Auto" as content-based guessing) — navigator.language is the
	// most honest signal without asking anyone anything. The webinar-language dropdown / facts
	// are only a fallback for the rare browser that does not expose navigator.language.
	function browserSpeechLangGuess() {
		try {
			if ( navigator.language ) { return navigator.language; }
			if ( navigator.languages && navigator.languages.length ) { return navigator.languages[ 0 ]; }
		} catch ( e ) { /* ignore */ }
		return facts.language || ( langSelect ? langSelect.value : '' ) || 'en';
	}
	function currentSpeechLang() {
		var manual = micLangManualCode();
		if ( manual ) { return normalizeSpeechLang( manual ); }
		return normalizeSpeechLang( nearestSpeechLang( browserSpeechLangGuess() ) );
	}

	// Unsinnige Zeichenfolgen wie "[SPLPLPLPL...]" duerfen nicht ungefiltert ins Feld —
	// dieselbe Absicherung wie im Admin (stripSttCharacterRuns / sanitizeWhisperTranscript).
	function sanitizeSttText( text ) {
		var cleaned = ( text || '' ).toString();
		if ( ! cleaned ) { return ''; }
		cleaned = cleaned.replace( /(.)\1{5,}/g, function ( run, ch ) { return /\s/.test( ch ) ? ' ' : ''; } );
		cleaned = cleaned.replace( /([A-Za-zÄÖÜäöüß]{1,3})\1{3,}/g, '' );
		cleaned = cleaned.replace( /\b([A-Za-zÄÖÜäöüß])(?:\s+\1){3,}\b/g, '' );
		cleaned = cleaned.replace( /\[[^\]]{1,48}\]/g, ' ' );
		return cleaned.replace( /\s{2,}/g, ' ' ).trim();
	}

	function getMicLiveText() {
		var text = ( mic.finals || [] ).join( ' ' ).replace( /\s+/g, ' ' ).trim();
		if ( mic.interim ) { text = text ? ( text + ' ' + mic.interim ) : mic.interim; }
		return ( text || '' ).replace( /\s+/g, ' ' ).trim();
	}

	function setMicRecording( on ) {
		mic.recording = on;
		// DER ZUSTAND FOLGT DEM SCHALTER, AUSSER WAEHREND DES ABSCHLIESSENS (Tobias 2026-12-03).
		// "starting" bleibt stehen, bis der Erkenner wirklich laeuft (rec.onstart), damit die
		// Folge idle -> starting -> listening sichtbar ist und nicht in einer Zeile verschwindet.
		if ( on ) {
			if ( 'starting' !== mic.state ) { wipMicState( 'listening' ); }
		} else if ( 'listening' === mic.state || 'starting' === mic.state ) {
			wipMicState( 'idle' );
		}
		if ( micBtn ) {
			micBtn.classList.toggle( 'is-recording', on );
			micBtn.setAttribute( 'aria-pressed', on ? 'true' : 'false' );
			wipMicApplyLabel();
		}
	}

	// =========================================================================================
	// DIE ZUSTANDSMASCHINE DES MIKROFONS (Tobias 2026-12-03, Phase 6).
	//
	// Bis heute stand der Zustand in vier Booleanen (recording, starting, pendingFinish,
	// restartScheduled) und zwei Modus-Werten. Jede Stelle setzte einen davon, und keine
	// konnte sagen, was gerade gilt: ein Klick waehrend "startet" oder "schliesst ab" tat
	// mal nichts, mal doppelt, und ob der Balken rot ist, war eine eigene Frage.
	//
	// Jetzt gibt es EINEN Zustand, den Oberflaeche, Klick und Pruefung lesen:
	//   idle       aus
	//   starting   Berechtigung, Geraet oder Modell wird geholt
	//   listening  es hoert zu
	//   finishing  es schliesst ab (die letzten Woerter kommen noch)
	//   error      gescheitert; der Grund steht in mic.error
	//
	// Der Zustand steht als `data-mic-state` am Knopf, damit CSS und Pruefung ihn sehen,
	// ohne die Booleanen nachzurechnen.
	// =========================================================================================
	var MIC_STATES = { idle: 1, starting: 1, listening: 1, finishing: 1, error: 1 };
	function wipMicState( next, grund ) {
		if ( next && MIC_STATES[ next ] ) {
			mic.state = next;
			mic.error = ( 'error' === next ) ? String( grund || '' ) : '';
			if ( micBtn ) { micBtn.setAttribute( 'data-mic-state', next ); }
		}
		return mic.state;
	}
	// Pruefhaken (kein Betriebsmerkmal): der Zustand ist von aussen lesbar.
	window.wipMicState = function () { return mic.state; };

	// MIC BUTTON LABEL (Tobias 2026-11-07): "das Icon wirkt rot, auch wenn das Mikro aus ist".
	// The button now says in words whether the microphone listens, and aria-label plus title say
	// the same thing, so screenreader and hover never disagree with the icon. Text comes from the
	// page's own string set (wi_prompter_strings), so it follows the interface language.
	function wipMicApplyLabel() {
		if ( ! micBtn ) { return; }
		var text = mic.recording
			? ( i18n.mic_state_on || 'Mic on' )
			: ( i18n.mic_state_off || 'Mic off' );
		var label = micBtn.querySelector( '.wip-mic__label' );
		if ( label ) { label.textContent = text; }
		micBtn.setAttribute( 'aria-label', text );
		micBtn.setAttribute( 'title', text );
	}

	// (2026-08-27, Tobias: "mikrofon icons und usability wie im backend") — the mic is ONE icon
	// that records immediately plus a tiny caret that opens a small dropdown with the method row
	// ("Web Speech (instant)") and its language submenu (Auto first). Auto keeps using the
	// existing smart guess (facts.language / the visible webinar-language dropdown); picking a
	// language here pins it and turns that guessing off, same rule as the plugin's own agent
	// chat. See the dropdown wiring below (wipMicMenuEl / wipMicMenuOpenPanel).
	var WIP_MIC_LANG_STORAGE_KEY = 'wip_mic_lang_manual';
	function micLangManualCode() {
		try {
			return ( localStorage.getItem( WIP_MIC_LANG_STORAGE_KEY ) || '' ).trim();
		} catch ( e ) {
			return '';
		}
	}
	// E-033 (Tobias 2026-07-31): "wählt jemand eine Sprache, gehört dieses Signal in den
	// Lernspeicher" — mirrors sendDropoffBeacon() below exactly (single lightweight signal,
	// only when consent is checked, same nonce, no Turnstile/rate-limit needed for a
	// no-AI-call, no-cost POST). Only the language code travels, nothing typed and nothing
	// personal. wi_prompter_ajax_lang_signal() on the PHP side is the receiving end.
	function sendMicLangSignal( code ) {
		if ( ! code || ! consentBox || ! consentBox.checked ) { return; }
		var fd = new FormData();
		fd.append( 'action', 'wi_prompter_lang_signal' );
		fd.append( 'nonce', nonce );
		fd.append( 'locale', normalizeSpeechLang( code ) );
		fetch( ajaxUrl, { method: 'POST', body: fd } ).catch( function () { /* ignore */ } );
	}
	function setMicLangManualCode( code ) {
		try {
			if ( code ) { localStorage.setItem( WIP_MIC_LANG_STORAGE_KEY, code ); }
			else { localStorage.removeItem( WIP_MIC_LANG_STORAGE_KEY ); }
		} catch ( e ) { /* ignore — private browsing etc. */ }
		if ( code ) { sendMicLangSignal( code ); }
	}
	function wipMicLangLabel( code ) {
		if ( code ) { return code.toUpperCase(); }
		// E-032 (Tobias 2026-07-31): show what "Auto" actually resolves to instead of hiding
		// which language is really being listened for.
		var resolved = nearestSpeechLang( browserSpeechLangGuess() ).toUpperCase();
		var tpl = i18n.mic_lang_auto_resolved || 'Auto (%s)';
		return tpl.replace( '%s', resolved );
	}

	// (2026-08-27, Tobias: "mikrofon icons und usability wie im backend") — the mic is ONE icon
	// that records immediately plus a tiny caret that opens a small dropdown with the two methods
	// ("Web Speech (instant)" = external, "Record, then write it down" = local Whisper), each with
	// its own language submenu. The language submenus stay COLLAPSED when the dropdown opens so
	// both methods are visible without scrolling; clicking a method expands its language list.
	// The choices are rendered in PHP (wi-prompter.php) so they are one source of truth.
	var wipMicMenuEl = document.getElementById( 'wip_mic_menu' );
	var wipMicMenuOpen = false;
	function wipMicLangManualCodeValidated() {
		var code = micLangManualCode();
		if ( ! code ) { return ''; }
		var any = wipMicMenuEl ? wipMicMenuEl.querySelector( '.wip-mic-menu__lang[data-lang="' + code + '"]' ) : null;
		if ( ! any ) { setMicLangManualCode( '' ); return ''; }
		return code;
	}
	function wipMicMenuOpenPanel( open ) {
		wipMicMenuOpen = !! open;
		if ( wipMicMenuEl ) {
			if ( open ) { wipMicMenuEl.removeAttribute( 'hidden' ); }
			else { wipMicMenuEl.setAttribute( 'hidden', 'hidden' ); }
		}
		var caret = document.getElementById( 'wip_mic_caret' );
		if ( caret ) { caret.setAttribute( 'aria-expanded', open ? 'true' : 'false' ); }
	}
	// Expand one method row's language submenu (and collapse the others). Pass '' to collapse all.
	function wipMicMenuOpenMethod( method ) {
		if ( ! wipMicMenuEl ) { return; }
		var i;
		var methodEls = wipMicMenuEl.querySelectorAll( '.wip-mic-menu__method' );
		for ( i = 0; i < methodEls.length; i++ ) {
			var langs = methodEls[ i ].querySelector( '.wip-mic-menu__langs' );
			var btn = methodEls[ i ].querySelector( '.wip-mic-menu__method-btn' );
			var active = ( method && methodEls[ i ].getAttribute( 'data-method' ) === method );
			if ( langs ) {
				if ( active ) { langs.removeAttribute( 'hidden' ); }
				else { langs.setAttribute( 'hidden', 'hidden' ); }
			}
			if ( btn ) { btn.setAttribute( 'aria-expanded', active ? 'true' : 'false' ); }
		}
	}
	// Reflect which method is active (checkmark) and keep the stored choice on a method that
	// exists. Whether a row is locked is NOT decided here: wipApplyVoiceGuide() is the one
	// writer, because only it knows the async truth (no device, denied, dead service) and the
	// reason. Two writers left a clickable dead row behind (reviewer, S3).
	function wipSyncMicMethodUi() {
		var menu = wipMicMenuEl;
		if ( ! menu ) { return; }
		var usableByMethod = {
			webspeech: wipWebSpeechUsable(),
			record: wipCanRecordNow()
		};
		if ( 'webspeech' === wipMicMethodPreference() && ! usableByMethod.webspeech ) {
			wipSetMicMethodPreference( 'record' );
		}
		if ( 'record' === wipMicMethodPreference() && ! usableByMethod.record && usableByMethod.webspeech ) {
			wipSetMicMethodPreference( 'webspeech' );
		}
		wipMicMenuCheckmarks();
	}

	// S3: die asynchrone Wahrheit (Mikrofon vorhanden, Berechtigung, Dienst) plus Grund und
	// Handgriff. Diese Funktion ist die EINE Stelle, die eine Methodenzeile sperrt oder freigibt;
	// wipSyncMicMethodUi() davor setzt nur Wahl und Haken. Laeuft beim Aufbau, beim Oeffnen des
	// Menues und nach einem Sprachwechsel.
	function wipApplyVoiceGuide() {
		var voice = window.wiVoice;
		if ( ! voice || 'function' !== typeof voice.guide ) { return; }
		voice.guide().then( function ( guide ) {
			var hint = wipVoiceHintText( guide.cause );
			// Der Sperr-Merker der Sitzung (Netzfehler) sperrt live zusaetzlich. Er hat keinen
			// eigenen cause-Eintrag, darum traegt der Eintrag den Satz 7, statt ohne Grund
			// dazustehen.
			var blockLive = wipWebSpeechBlocked();
			if ( ! hint && blockLive && guide.live ) {
				hint = wipVoiceHintText( 'no-service' );
			}
			var usableByMethod = {
				webspeech: guide.live && ! blockLive,
				record: guide.record
			};
			if ( wipMicMenuEl ) {
				var rows = wipMicMenuEl.querySelectorAll( '.wip-mic-menu__method[data-method]' );
				for ( var i = 0; i < rows.length; i++ ) {
					var id = rows[ i ].getAttribute( 'data-method' ) || '';
					if ( ! Object.prototype.hasOwnProperty.call( usableByMethod, id ) ) { continue; }
					var usable = !! usableByMethod[ id ];
					var btn = rows[ i ].querySelector( '.wip-mic-menu__method-btn' );
					var reasonEl = rows[ i ].querySelector( '.wip-mic-menu__reason' );
					rows[ i ].classList.toggle( 'is-unavailable', ! usable );
					if ( btn ) { btn.disabled = ! usable; }
					if ( reasonEl ) {
						reasonEl.textContent = usable ? '' : hint;
						reasonEl.hidden = usable || ! hint;
					}
					// Eine gesperrte Methode ohne Grund (Aufnahme tot, live laeuft) wird
					// ausgeblendet, statt ohne Grund dazustehen. Kein neuer Satz dafuer.
					rows[ i ].hidden = ! usable && ! hint;
				}
			}
			if ( 'webspeech' === wipMicMethodPreference() && ! usableByMethod.webspeech && usableByMethod.record ) {
				wipSetMicMethodPreference( 'record' );
			}
			if ( 'record' === wipMicMethodPreference() && ! usableByMethod.record && usableByMethod.webspeech ) {
				wipSetMicMethodPreference( 'webspeech' );
			}
			wipMicMenuCheckmarks();
			var usable = guide.live || guide.record;
			var mic = document.getElementById( 'wip_mic' );
			var unavailEl = document.getElementById( 'wip_mic_unavail' );
			if ( mic ) {
				if ( usable ) {
					mic.removeAttribute( 'disabled' );
				} else {
					mic.setAttribute( 'disabled', 'disabled' );
					if ( hint ) { mic.setAttribute( 'title', hint ); }
				}
			}
			if ( ! usable && unavailEl && hint ) {
				unavailEl.textContent = hint;
				unavailEl.removeAttribute( 'hidden' );
			}
		} );
	}
	function wipMicMenuCheckmarks() {
		if ( ! wipMicMenuEl ) { return; }
		var lang = wipMicLangManualCodeValidated();
		var method = wipMicMethodPreference();
		var check = '✓';
		var i;
		var langEls = wipMicMenuEl.querySelectorAll( '.wip-mic-menu__lang' );
		for ( i = 0; i < langEls.length; i++ ) {
			var lcheck = langEls[ i ].querySelector( '.wip-mic-menu__check' );
			if ( lcheck ) {
				lcheck.textContent = ( ( langEls[ i ].getAttribute( 'data-lang' ) || '' ) === lang ) ? check : '';
			}
		}
		// The ACTIVE method carries the check — scoped to the method BUTTON's own check span.
		var methodChecks = wipMicMenuEl.querySelectorAll( '.wip-mic-menu__method-btn .wip-mic-menu__check' );
		for ( i = 0; i < methodChecks.length; i++ ) {
			var mbtn = methodChecks[ i ].closest( '.wip-mic-menu__method-btn' );
			methodChecks[ i ].textContent = ( mbtn && mbtn.getAttribute( 'data-method' ) === method ) ? check : '';
		}
	}
	function wipMicToggleMenu() {
		if ( wipMicMenuOpen ) {
			wipMicCloseMenu();
		} else {
			wipSyncMicMethodUi();
			wipApplyVoiceGuide();
			wipMicMenuOpenMethod( '' ); // languages stay collapsed: both methods visible at once
			wipMicMenuOpenPanel( true );
		}
	}
	function wipMicCloseMenu() {
		wipMicMenuOpenPanel( false );
	}
	if ( wipMicMenuEl ) {
		var wipMicCaretEl = document.getElementById( 'wip_mic_caret' );
		if ( wipMicCaretEl ) {
			wipMicCaretEl.addEventListener( 'click', function ( ev ) {
				ev.preventDefault();
				ev.stopPropagation();
				wipMicToggleMenu();
			} );
		}
		wipMicMenuEl.addEventListener( 'click', function ( ev ) {
			var methodBtn = ev.target && ev.target.closest ? ev.target.closest( '.wip-mic-menu__method-btn' ) : null;
			if ( methodBtn ) {
				ev.preventDefault();
				if ( methodBtn.disabled ) { return; }
				var method = methodBtn.getAttribute( 'data-method' ) || 'webspeech';
				var wasOpen = methodBtn.getAttribute( 'aria-expanded' ) === 'true';
				wipSetMicMethodPreference( 'record' === method ? 'record' : 'webspeech' );
				// Toggle (Tobias 2026-08-28): clicking an already-open method collapses its
				// language submenu again instead of leaving it stuck open.
				wipMicMenuOpenMethod( wasOpen ? '' : method );
				wipMicMenuCheckmarks();
				return;
			}
			var langBtn = ev.target && ev.target.closest ? ev.target.closest( '.wip-mic-menu__lang' ) : null;
			if ( langBtn ) {
				ev.preventDefault();
				setMicLangManualCode( langBtn.getAttribute( 'data-lang' ) || '' );
				wipMicCloseMenu();
				wipRestartMicIfRecording();
				return;
			}
		} );
		document.addEventListener( 'click', function ( ev ) {
			if ( ! wipMicMenuOpen ) { return; }
			var wrap = document.querySelector( '.wip-mic-wrap' );
			if ( wrap && wrap.contains( ev.target ) ) { return; }
			wipMicCloseMenu();
		} );
		document.addEventListener( 'keydown', function ( ev ) {
			if ( 'Escape' === ev.key ) { wipMicCloseMenu(); }
		} );
		wipSyncMicMethodUi();
		wipApplyVoiceGuide();
	}
	function wipMicMenuOpenForLanguage() {
		wipSyncMicMethodUi();
		wipApplyVoiceGuide();
		wipMicMenuOpenMethod( wipMicMethodPreference() );
		wipMicMenuOpenPanel( true );
	}

	// Schreibt nur, solange das Feld noch exakt dem entspricht, was zuletzt selbst
	// hineingeschrieben wurde — greift der Mensch ein, stoppt sofort statt zu ueberschreiben.
	function updateMicLivePreview() {
		if ( ! mic.recording ) { return; }
		if ( chatInput.value !== mic.lastText ) {
			stopMicForFieldTakeover();
			return;
		}
		var text = getMicLiveText();
		if ( ! text ) { return; }
		var joined = sanitizeSttText( wiJoinDictation( mic.base, text ) );
		chatInput.value = joined;
		mic.lastText = joined;
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipSyncSendButton();
		// DIE NEUESTE ZEILE BLEIBT IM BILD (Tobias 2026-12-03, Phase 6). Beim Diktieren
		// waechst das Eingabefeld, und auf dem Handy schiebt die Tastatur den Verlauf nach
		// oben. Wer mitschreibt, will sehen, was zuletzt dastand — also holt die Seite die
		// letzte Zeile ins Bild, aber nur wenn sie wirklich draussen ist (kein Zappeln,
		// wenn alles schon passt).
		wipKeepNewestLineVisible();
	}

	/**
	 * Die letzte Zeile des Verlaufs ins Bild holen, ohne zu springen, wenn sie schon da ist.
	 */
	function wipKeepNewestLineVisible() {
		if ( ! chatLog ) { return; }
		var zeilen = chatLog.querySelectorAll( '.wip-msg' );
		if ( ! zeilen.length ) { return; }
		var letzte = zeilen[ zeilen.length - 1 ];
		var r = letzte.getBoundingClientRect ? letzte.getBoundingClientRect() : null;
		var box = chatLog.getBoundingClientRect ? chatLog.getBoundingClientRect() : null;
		if ( ! r || ! box ) { return; }
		if ( r.bottom <= box.bottom && r.top >= box.top ) { return; }
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	function finishMicSpeech() {
		// E-030 (Tobias 2026-07-31): capture ONLY this turn's raw dictation before it is
		// discarded below — sanitizeSttText() strips noise runs (the "[SPLPLPLPL…]" shape),
		// and if most of THIS turn's words get stripped, that is the same signature as the
		// recognizer listening in the wrong language. Measured on the turn alone, not the
		// whole field, so earlier typed/dictated text never skews the check.
		var thisTurnRaw = getMicLiveText();
		mic.recognition = null;
		mic.finals = [];
		mic.interim = '';
		mic.base = '';
		setMicRecording( false );
		wipMicState( 'idle' );
		wipSetMicStatus( '' );
		// Nie neu zusammensetzen und zurueckschreiben — das Feld haelt schon den richtigen
		// Stand (entweder aus updateMicLivePreview oder der Korrektur des Menschen). Nur noch
		// saeubern/bestaetigen.
		var cleaned = sanitizeSttText( chatInput.value );
		if ( cleaned !== chatInput.value ) { chatInput.value = cleaned; }
		mic.lastText = chatInput.value;
		var turnCleaned = thisTurnRaw ? sanitizeSttText( thisTurnRaw ) : '';
		var lowConfidence = mic.lastResultConfidence > 0 && mic.lastResultConfidence < 0.5;
		var looksLikeSalad = thisTurnRaw.length >= 15 && turnCleaned.length <= Math.max( 2, Math.floor( thisTurnRaw.length * 0.4 ) );
		if ( lowConfidence || looksLikeSalad ) {
			wiFlashMicUnclearHint();
		}
	}

	// E-030/E-032 (Tobias 2026-07-31): quiet, non-blocking "Netz dahinter" — the public page has
	// no protected server endpoint to silently re-check with Whisper (unlike the plugin's own
	// agent chat, see wi-agent-admin.js wiStartAutoAudioCapture()); opening one here without the
	// same Turnstile + soft-pause protection the chat already has would be an unmetered,
	// unauthenticated way to run up Tobias' OpenAI bill — explicitly not built, by instruction.
	// So this can only OFFER a switch, never decide one ("Anbieten, nicht entscheiden"; "lieber
	// ein Angebot zu wenig als ein falscher Alarm"). With the mic collapsed to an icon the offer
	// now opens the mic dropdown with the language submenu already expanded, so a visitor can
	// pick the right language in one click; it auto-closes again and never blocks sending.
	var wipMicLangOfferTimer = null;
	function hideMicLangSwitchOffer() {
		if ( wipMicLangOfferTimer ) {
			window.clearTimeout( wipMicLangOfferTimer );
			wipMicLangOfferTimer = null;
		}
	}
	function showMicLangSwitchOffer() {
		wipMicMenuOpenForLanguage();
		if ( wipMicLangOfferTimer ) { window.clearTimeout( wipMicLangOfferTimer ); }
		wipMicLangOfferTimer = window.setTimeout( wipMicCloseMenu, 8000 );
	}
	function wiFlashMicUnclearHint() {
		showMicLangSwitchOffer();
	}

	function finalizeMicStop() {
		// ERST "schliesst ab", DANN der Schalter aus (Tobias 2026-12-03): sonst sah der Host
		// "aus", obwohl die letzten Woerter noch unterwegs waren, und ein zweiter Klick
		// startete ein neues Diktat mitten in der Uebergabe.
		wipMicState( 'finishing' );
		setMicRecording( false );
		var rec = mic.recognition;
		if ( ! rec ) { finishMicSpeech(); return; }
		mic.pendingFinish = true;
		try { rec.stop(); } catch ( e ) { /* ignore */ }
		window.setTimeout( function () {
			if ( mic.pendingFinish ) {
				mic.pendingFinish = false;
				mic.recognition = null;
				finishMicSpeech();
			}
		}, 450 );
	}

	// "Ein Mensch kann eh nur eins zurzeit machen" (Tobias) — tippt oder klickt der Host ins
	// Feld waehrend das Diktat laeuft, stoppt es sofort statt spaeter zurueckzuspringen.
	function stopMicForFieldTakeover() {
		if ( ! mic.recording ) { return; }
		if ( mic.mode === 'recorder' ) { wipStopMicRecord(); }
		else { finalizeMicStop(); }
	}
	chatInput.addEventListener( 'input', stopMicForFieldTakeover );
	chatInput.addEventListener( 'focus', stopMicForFieldTakeover );

	// FOKUSMODUS (Tobias 2026-08-31): nur die zwei Spalten, alles darueber hinter einem Icon.
	// Aktiviert sich automatisch, sobald der Cursor ins Eingabefeld geht; das Entfokus-Icon
	// oben in der Kopfzeile beendet ihn. Das Icon animiert beim Aktivieren kurz.
	var wipFocusWrap    = document.querySelector( '.wi-prompter-wrap' );
	var wipFocusToggle  = document.getElementById( 'wip_focus_toggle' );

	// KOPFZELLEN DER VORLAGE (Tobias 2026-09-13): im Fokus wird alles ausgeblendet, was
	// oberhalb des Prompters Seite ist — die WP-Adminleiste und der Footer per CSS, und hier
	// alles, was erst zur Laufzeit erkennbar ist: semantische Header, Template-Parts und
	// Blockgruppen-GESCHWISTER oberhalb des Prompter-Zweigs (die "Kopfzelle" der Vorlage).
	// Vorfahren des Prompters (z. B. die main-Gruppe, die ihn selbst traegt) werden NIE
	// ausgeblendet — deshalb der contains()-Test in beide Richtungen. Nichts wird entfernt:
	// es kommt nur die Klasse .wip-focus-hidden dran, die beim Entfokus wieder verschwindet.
	// Welche Elemente es traf, steht danach als data-wip-focus-hidden am Wrap (Nachschau).
	function wipFocusHeadCells() {
		var cells = [];
		if ( ! wipFocusWrap ) { return cells; }
		function push( el ) {
			if ( ! el || 1 !== el.nodeType ) { return; }
			if ( wipFocusWrap.contains( el ) ) { return; }   // liegt IM Prompter
			if ( el.contains( wipFocusWrap ) ) { return; }   // traegt den Prompter (Vorfahre)
			if ( cells.indexOf( el ) !== -1 ) { return; }
			cells.push( el );
		}
		var semantic = document.querySelectorAll( 'header, .wp-block-template-part' );
		for ( var i = 0; i < semantic.length; i++ ) { push( semantic[ i ] ); }
		var node = wipFocusWrap;
		while ( node && node.parentElement && node !== document.body ) {
			var sib = node.previousElementSibling;
			while ( sib ) {
				if ( sib.classList && ( sib.classList.contains( 'wp-block-group' ) || sib.classList.contains( 'wp-block-post-title' ) ) ) {
					push( sib );
				}
				sib = sib.previousElementSibling;
			}
			node = node.parentElement;
		}
		return cells;
	}

	function wipFocusHideHeadCells() {
		var cells = wipFocusHeadCells();
		var names = [];
		for ( var i = 0; i < cells.length; i++ ) {
			var el = cells[ i ];
			el.classList.add( 'wip-focus-hidden' );
			var name = ( el.tagName || '' ).toLowerCase();
			if ( el.id ) { name += '#' + el.id; }
			if ( el.className && 'string' === typeof el.className ) {
				var cls = el.className.replace( 'wip-focus-hidden', '' ).trim().split( /\s+/ ).slice( 0, 2 ).join( '.' );
				if ( cls ) { name += '.' + cls; }
			}
			names.push( name );
		}
		// Nachschau: welche Kopfzellen es konkret traf (leer = die Vorlage hat keine).
		wipFocusWrap.setAttribute( 'data-wip-focus-hidden', names.length ? names.join( ',' ) : 'keine' );
	}

	function wipFocusShowHeadCells() {
		var hidden = document.querySelectorAll( '.wip-focus-hidden' );
		for ( var i = 0; i < hidden.length; i++ ) {
			hidden[ i ].classList.remove( 'wip-focus-hidden' );
		}
		if ( wipFocusWrap ) { wipFocusWrap.removeAttribute( 'data-wip-focus-hidden' ); }
	}

	// FOKUS NUR MIT ZUSTIMMUNG (Tobias 2026-11-27, an der Live-Seite gemessen): der
	// Fokusmodus blendet die Zustimmungs-Zeile aus (CSS: .wip-consent-row display:none). Er
	// startete aber schon beim ersten Klick ins Eingabefeld — also BEVOR das Haekchen gesetzt
	// war. Danach sagte der Absende-Riegel "Please check the box above, then we can get
	// started.", und "above" war nirgends mehr zu sehen: eine Sackgasse ohne Ausweg.
	// Regel ab jetzt: der Fokusmodus geht nur an, wenn die Box getickt ist. Ohne Haekchen
	// fuehrt der Klick auf das Fokus-Symbol zum Haekchen (wipPromptForConsent), statt eine
	// Flaeche zu oeffnen, in der die Bedingung verschwunden ist.
	function wipConsentGiven() {
		return !! ( consentBox && consentBox.checked );
	}

	function wipSetFocus( on ) {
		if ( ! wipFocusWrap ) { return; }
		// Der Riegel sitzt HIER, nicht nur an den Aufrufstellen: jede kuenftige Stelle, die
		// den Fokus anfordert, trifft dieselbe Bedingung. Ausnahmen gibt es keine.
		if ( on && ! wipConsentGiven() ) { return; }
		var now = wipFocusWrap.classList.contains( 'wip-focus' );
		if ( now === !! on ) { return; }
		wipFocusWrap.classList.toggle( 'wip-focus', !! on );
		// FESTE FLAECHE IM GUTENBERG-WEG (Tobias 2026-09-13): der Wrap bleibt im Fluss und
		// wird eine Bildschirmhoehe hoch. Beim Betreten deshalb die aktuelle Viewport-Hoehe
		// messen (Tastatur-Fall) und an den Dokumentanfang stellen — die feste Flaeche sitzt
		// oben; das Drumherum (Adminleiste, Kopfzellen, Footer) wird ausgeblendet.
		if ( on ) {
			if ( 'function' === typeof wipSyncKeyboardOffset ) { wipSyncKeyboardOffset(); }
			if ( window.scrollTo ) { try { window.scrollTo( 0, 0 ); } catch ( eScroll ) {} }
			wipFocusHideHeadCells();
		} else {
			wipFocusShowHeadCells();
		}
		if ( wipFocusToggle ) {
			var onIcon  = wipFocusToggle.querySelector( '.wip-focus-icon--on' );
			var offIcon = wipFocusToggle.querySelector( '.wip-focus-icon--off' );
			if ( onIcon ) { onIcon.hidden = !! on; }
			if ( offIcon ) { offIcon.hidden = ! on; }
			var lbl = on ? ( i18n.focus_exit || '' ) : ( i18n.focus_enter || '' );
			if ( lbl ) {
				wipFocusToggle.title = lbl;
				wipFocusToggle.setAttribute( 'aria-label', lbl );
			}
			if ( on ) {
				// kurz animieren, damit man den Wechsel sieht (und weiss, wo man zurueckkommt)
				wipFocusToggle.classList.remove( 'wip-focus-pop' );
				void wipFocusToggle.offsetWidth;
				wipFocusToggle.classList.add( 'wip-focus-pop' );
			}
		}
		// ENTFOKUS (Tobias 2026-09-12; erweitert beim Pruefer-Fund F3, 2026-09-12): das X sitzt
		// in der Kopfzeile und beendet den Fokusmodus. Steht der Cursor noch in IRGENDEINEM
		// Feld des Prompters (Chat, E-Mail, Uebergabe-Domain, Link, Bonus), wird er hier
		// herausgenommen — sonst bliebe auf dem Handy die Tastatur offen, obwohl der
		// Fokusmodus schon aus ist.
		if ( ! on ) {
			var activeEl = document.activeElement;
			if ( activeEl && 'function' === typeof activeEl.blur ) {
				var activeTag = ( activeEl.tagName || '' ).toLowerCase();
				if ( 'input' === activeTag || 'textarea' === activeTag || 'select' === activeTag ) {
					try { activeEl.blur(); } catch ( eBlur ) {}
				}
			}
		}
	}

	if ( wipFocusToggle ) {
		wipFocusToggle.addEventListener( 'click', function () {
			var wantOn = ! ( wipFocusWrap && wipFocusWrap.classList.contains( 'wip-focus' ) );
			// Ohne Haekchen oeffnet das Symbol keinen Fokus, sondern zeigt die Bedingung.
			if ( wantOn && ! wipConsentGiven() ) {
				wipPromptForConsent();
				return;
			}
			wipSetFocus( wantOn );
		} );
	}
	// ESCAPE BEENDET DEN FOKUS (Tobias 2026-11-27): dieselbe Tuer wie das X oben rechts.
	// Vorher gab es nur die Maus. Wer im Fokus tippt und zurueck will, drueckt Escape — und
	// landete in keinem Handler. Die Taste greift NUR im Fokus und nur, wenn kein anderes
	// Fenster offen ist, das Escape selbst schliesst: sonst schloesse ein Druck zwei Dinge
	// (erst das Leave-Fenster, dann ungesehen den Fokus). Leave-Overlay, Fakten-Drawer und
	// das Mikrofon-Menue behalten darum den Vortritt.
	document.addEventListener( 'keydown', function ( ev ) {
		if ( 'Escape' !== ev.key ) { return; }
		if ( ! wipFocusWrap || ! wipFocusWrap.classList.contains( 'wip-focus' ) ) { return; }
		if ( document.querySelector( '.wip-leave.is-open' ) ) { return; }
		if ( wipFocusWrap.classList.contains( 'wip-drawer-open' ) ) { return; }
		if ( wipMicMenuOpen ) { return; }
		ev.preventDefault();
		wipSetFocus( false );
	} );
	// Auto-Aktivierung: sobald der Cursor ins Eingabefeld geht (Fokus). Zusaetzlich click/input,
	// damit der Fokusmodus auch dann startet, wenn ein Browser den Fokus nicht als 'focus'-
	// Event meldet, sondern nur als Klick/Tippen — "Cursor reinsetzen" ist beides.
	// Erst nach der Zustimmung: wipSetFocus() prueft dieselbe Bedingung selbst noch einmal.
	chatInput.addEventListener( 'focus', function () { wipSetFocus( true ); } );
	chatInput.addEventListener( 'click', function () { wipSetFocus( true ); } );
	chatInput.addEventListener( 'input', function () { wipSetFocus( true ); } );
	// TASTATUR-MODUS FUER JEDES TEXT-FELD (Pruefer-Fund F3, 2026-09-12; nachgeschaerft beim
	// Folgebefund): bisher startete der Fokus-/Viewport-Modus NUR beim Chat-Feld. E-Mail,
	// Uebergabe-Domain, Link- und Bonus-Felder liegen ebenfalls im Prompter — auf dem Handy
	// blieb der Composer dabei an der Layout-Viewport-Unterkante, also HINTER der Tastatur:
	// der Host tippt blind, im Uebergabe-Schritt, der bei fast jedem Durchlauf kommt.
	// AUSDRUECKLICHE POSITIV-LISTE statt "alles ausser Kaestchen": nur Felder, die eine
	// Bildschirmtastatur oeffnen (Text/Suche/Nummer/Datum/Zeit) und damit den Viewport
	// schrumpfen. Ein <select> wie #wip_ui_lang (Topbar-Sprachauswahl) braucht keine Tastatur
	// — und der Fokusmodus blendet die Topbar per CSS aus, das Dropdown waere sofort weg
	// (Pruefer-Fund, 2026-09-12). Range/Farbe/Datei/Buttons ebenso ausgenommen.
	if ( wipFocusWrap ) {
		wipFocusWrap.addEventListener( 'focusin', function ( ev ) {
			var field = ev.target;
			if ( ! field || ! field.tagName ) { return; }
			var fieldTag = field.tagName.toLowerCase();
			var fieldType = ( field.type || '' ).toLowerCase();
			var keyboardTypes = [ 'text', 'email', 'url', 'tel', 'password', 'search', 'number', 'date', 'datetime-local', 'month', 'week', 'time' ];
			var isKeyboardField = ( 'textarea' === fieldTag ) || ( 'input' === fieldTag && keyboardTypes.indexOf( fieldType ) !== -1 );
			if ( ! isKeyboardField ) { return; }
			// Das Leave-Overlay (.wip-leave) ist ein eigenes, schliessendes Modal. Ein dort
			// ausgeloester Fokusmodus blieb nach dem Schliessen haengen (Pruefer-Fund) —
			// das Modal braucht den App-Modus nicht, es ist selbst schon bildschirmfuellend.
			if ( field.closest && field.closest( '.wip-leave' ) ) { return; }
			// Ohne Zustimmung bleibt die normale Seite stehen (sie zeigt das Haekchen).
			if ( ! wipConsentGiven() ) { return; }
			wipSetFocus( true );
		} );
	}

	function startMicRecognition() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor ) { return false; }
		var rec = new Ctor();
		mic.recognition = rec;
		rec.lang = currentSpeechLang();
		rec.continuous = true;
		rec.interimResults = true;
		rec.maxAlternatives = 1;
		rec.onresult = function ( ev ) {
			var interim = '';
			for ( var i = ev.resultIndex; i < ev.results.length; i++ ) {
				if ( ev.results[ i ].isFinal ) {
					mic.finals.push( ev.results[ i ][ 0 ].transcript );
					// E-030 (Auftrag 2, Tobias 2026-07-31): the browser's OWN confidence score for
					// this final result — "das wäre das sauberste Merkmal von allen". Some engines
					// report 0 for every result (a known gap, not a bug here); 0 is treated as "no
					// signal" so it never wrongly flags good speech.
					var conf = ev.results[ i ][ 0 ].confidence;
					if ( 'number' === typeof conf && conf > 0 ) { mic.lastResultConfidence = conf; }
				} else if ( ev.results[ i ][ 0 ] && ev.results[ i ][ 0 ].transcript ) {
					interim += ev.results[ i ][ 0 ].transcript;
				}
			}
			mic.interim = interim;
			updateMicLivePreview();
		};
		rec.onerror = function ( ev ) {
			var code = ( ev && ev.error ) ? ev.error : '';
			if ( code === 'aborted' || code === 'no-speech' ) { return; }
			mic.recognition = null;
			wipMicState( 'error', code );
			setMicRecording( false );
			if ( code === 'network' || code === 'service-not-allowed' ) {
				// Brave and similar: the constructor exists but the live backend is stripped, so
				// Web Speech always fails with a network error. Mark it blocked for the session,
				// switch to the local record path, and record now — the visitor clicked "speak"
				// and expects something to work, never an error to decode.
				wipSetWebSpeechBlocked();
				wipSetMicMethodPreference( 'record' );
				wipSyncMicMethodUi();
				wipApplyVoiceGuide();
				// SAGEN, DASS UMGESTELLT WURDE (Tobias 2026-11-27): der Wechsel auf die lokale
				// Aufnahme passierte bisher lautlos. Der Host hörte auf zu sprechen, die Ansage
				// war plötzlich eine andere, und niemand erklärte warum. Der Merker wird in
				// wipStartMicRecord() genau einmal in der Ansage verbraucht.
				mic.switchedNotice = true;
				window.setTimeout( function () {
					if ( ! mic.recording && ! mic.transcribing ) { wipStartMicRecord(); }
				}, 60 );
			}
		};
		rec.onend = function () {
			if ( mic.pendingFinish && mic.recognition === rec ) {
				mic.pendingFinish = false;
				mic.recognition = null;
				finishMicSpeech();
				return;
			}
			if ( mic.recording && mic.mode === 'webspeech' && mic.recognition === rec ) {
				if ( ! mic.restartScheduled ) {
					mic.restartScheduled = true;
					window.setTimeout( function () {
						mic.restartScheduled = false;
						if ( mic.recording && mic.mode === 'webspeech' ) {
							// Restart with a FRESH recognition object: the old one already ended
							// (browser-side silence), so rec.start() on it would throw InvalidStateError
							// and leave the session dead while mic.recording stayed true. finals /
							// interim live on mic, not on the object, so nothing is lost.
							mic.recognition = null;
							var restartAttempts = 0;
							var doRestart = function () {
								restartAttempts++;
								if ( ! mic.recording || mic.mode !== 'webspeech' ) { return; }
								if ( startMicRecognition() ) { return; }
								if ( restartAttempts < 3 ) {
									window.setTimeout( doRestart, restartAttempts === 1 ? 300 : 600 );
								} else {
									console.warn( '[wip-mic] webspeech restart failed' );
								}
							};
							doRestart();
						}
					}, 200 );
				}
				return;
			}
			if ( mic.recognition === rec ) { finishMicSpeech(); }
		};
		try { rec.start(); } catch ( e3 ) { mic.recognition = null; return false; }
		// DER ERKENNER SAGT SELBST, WANN ER HOERT (Tobias 2026-12-03): `onstart` kommt, sobald
		// der Dienst wirklich laeuft. Bis dahin bleibt "starting" stehen. Meldet ein Browser
		// `onstart` nicht, zieht der naechste Takt nach — nie haengt der Knopf in "starting".
		rec.onstart = function () {
			if ( mic.recording && 'starting' === mic.state ) { wipMicState( 'listening' ); }
		};
		window.setTimeout( function () {
			if ( mic.recording && 'starting' === mic.state ) { wipMicState( 'listening' ); }
		}, 250 );
		return true;
	}

	function startMicSpeech() {
		var Ctor = getSpeechRecognitionCtor();
		if ( ! Ctor ) { return; }
		hideMicLangSwitchOffer();
		wipSetMicStatus( '' );
		wipMicState( 'starting' );
		mic.mode = 'webspeech';
		mic.finals = [];
		mic.interim = '';
		mic.pendingFinish = false;
		mic.lastResultConfidence = 0;
		// Vorhandener Feldinhalt (getippt oder frueher diktiert) wird zur Basis — Diktat haengt
		// an, statt beim ersten erkannten Wort alles zu loeschen.
		mic.base = chatInput.value || '';
		mic.lastText = mic.base;
		setMicRecording( true );
		if ( ! startMicRecognition() ) { setMicRecording( false ); }
	}

	// =====================================================================================
	// RECORD-THEN-TRANSCRIBE (local Whisper) — ported from the backend agent
	// (webinarignition-premium/assets/wi-agent-admin.js). Fully on-device: MediaRecorder +
	// Xenova/whisper-base via transformers.js, no server call, no cost. This is what makes the
	// mic work in Brave / Firefox / Safari where live Web Speech does not exist or is stripped.
	// =====================================================================================
	function wipStopMicTracks() {
		if ( mic.stream ) {
			mic.stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e ) { /* ignore */ } } );
		}
		mic.stream = null;
		mic.recorder = null;
		mic.chunks = [];
		mic.recording = false;
		mic.starting = false;
		mic.mode = '';
		setMicRecording( false );
	}
	function wipMicAudioConstraints() {
		return { audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: { ideal: 1 } } };
	}
	function wipRequestMicStream() {
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia ) {
			return Promise.reject( new Error( 'no_getusermedia' ) );
		}
		return navigator.mediaDevices.getUserMedia( wipMicAudioConstraints() ).catch( function () {
			return navigator.mediaDevices.getUserMedia( { audio: true } );
		} );
	}
	// whisper-base (local STT path). Loaded lazily on first record; desktop preloads it eagerly
	// in the background so the first use is instant and the model is already in the browser cache
	// for next time (see the visibility block below).
	function wipLoadBrowserWhisper( quiet ) {
		if ( mic.whisper ) { return Promise.resolve( mic.whisper ); }
		if ( mic.whisperLoading ) { return mic.whisperLoading; }
		if ( ! quiet ) { wipSetMicStatus( i18n.mic_loading_model || 'Loading speech model (one-time download)…' ); }
		var loadStart = Date.now();
		mic.whisperLoading = import( 'https://cdn.jsdelivr.net/npm/@xenova/transformers@2.17.2' )
			.then( function ( mod ) {
				mic.transformers = mod;
				if ( mod.env ) { mod.env.allowLocalModels = false; mod.env.useBrowserCache = true; }
				return mod.pipeline( 'automatic-speech-recognition', 'Xenova/whisper-base' );
			} )
			.then( function ( pipe ) {
				mic.whisper = pipe;
				mic.whisperLoading = null;
				mic.loadMs = Date.now() - loadStart;
				return pipe;
			} )
			.catch( function ( err ) { mic.whisperLoading = null; throw err; } );
		return mic.whisperLoading;
	}
	function wipWhisperLanguageFromLocale( raw ) {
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
	// Auto-detects language by default; a pinned language from the dropdown is passed to Whisper
	// so the "Speak in" choice is respected on the record path too.
	function wipWhisperDecodeOptions() {
		var opts = { sampling_rate: 16000, task: 'transcribe' };
		var manual = micLangManualCode();
		if ( manual ) {
			var hinted = wipWhisperLanguageFromLocale( manual );
			if ( hinted ) { opts.language = hinted; }
		}
		return opts;
	}
	function wipDecodeBlobToFloat32( blob ) {
		return blob.arrayBuffer().then( function ( buf ) {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if ( ! Ctx ) { return null; }
			var ctx = new Ctx();
			return ctx.decodeAudioData( buf.slice( 0 ) ).then( function ( audio ) {
				var data = audio.getChannelData( 0 );
				if ( audio.sampleRate === 16000 ) { return { raw: data, sampling_rate: 16000 }; }
				var ratio = audio.sampleRate / 16000;
				var newLen = Math.max( 1, Math.round( data.length / ratio ) );
				var out = new Float32Array( newLen );
				for ( var i = 0; i < newLen; i++ ) {
					out[ i ] = data[ Math.min( data.length - 1, Math.round( i * ratio ) ) ];
				}
				try { ctx.close(); } catch ( e ) { /* ignore */ }
				return { raw: out, sampling_rate: 16000 };
			} ).catch( function () { try { ctx.close(); } catch ( e2 ) { /* ignore */ } return null; } );
		} );
	}
	function wipExtractWhisperText( out ) {
		if ( typeof out === 'string' ) { return out; }
		if ( out && out.text ) { return out.text; }
		return '';
	}
	function wipTranscribeBlobBrowser( blob ) {
		return wipLoadBrowserWhisper().then( function ( pipe ) {
			var opts = wipWhisperDecodeOptions();
			return wipDecodeBlobToFloat32( blob ).then( function ( audio ) {
				if ( audio && audio.raw && ( audio.raw instanceof Float32Array || audio.raw instanceof Float64Array ) ) {
					opts.sampling_rate = audio.sampling_rate || 16000;
					var raw = audio.raw instanceof Float32Array ? audio.raw : new Float32Array( audio.raw );
					return pipe( raw, opts ).then( wipExtractWhisperText );
				}
				var url = URL.createObjectURL( blob );
				return pipe( url, opts ).then( wipExtractWhisperText ).then( function ( t ) {
					URL.revokeObjectURL( url );
					return t;
				} );
			} );
		} );
	}
	function wipWriteDictation( text ) {
		text = sanitizeSttText( ( text || '' ).toString() );
		if ( ! text ) { return; }
		var joined = wiJoinDictation( mic.base, text );
		chatInput.value = joined;
		mic.lastText = joined;
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipSyncSendButton();
	}
	function wipStartMicRecord() {
		if ( mic.transcribing || mic.starting || mic.recording ) { return; }
		if ( ! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined' ) {
			wipSetMicStatus( i18n.mic_unavailable_desktop || 'Speech input is not available in this browser. Type your words instead.' );
			return;
		}
		mic.mode = 'recorder';
		mic.starting = true;
		wipMicState( 'starting' );
		mic.cancelMicStart = false;
		mic.base = chatInput.value || '';
		mic.lastText = mic.base;
		if ( ! mic.whisper ) {
			wipSetMicStatus( i18n.mic_loading_model || 'Loading speech model (one-time download)…' );
			wipLoadBrowserWhisper( true );
		}
		wipRequestMicStream().then( function ( stream ) {
			if ( mic.cancelMicStart ) {
				mic.cancelMicStart = false;
				mic.starting = false;
				stream.getTracks().forEach( function ( t ) { try { t.stop(); } catch ( e ) { /* ignore */ } } );
				return;
			}
			mic.starting = false;
			mic.stream = stream;
			mic.chunks = [];
			var mime = '';
			var mimeCandidates = [ 'audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/aac' ];
			for ( var mi = 0; mi < mimeCandidates.length; mi++ ) {
				if ( MediaRecorder.isTypeSupported( mimeCandidates[ mi ] ) ) { mime = mimeCandidates[ mi ]; break; }
			}
			try {
				mic.recorder = mime ? new MediaRecorder( stream, { mimeType: mime } ) : new MediaRecorder( stream );
			} catch ( e ) {
				mic.recorder = new MediaRecorder( stream );
			}
			mic.recorder.ondataavailable = function ( ev ) {
				if ( ev.data && ev.data.size > 0 ) { mic.chunks.push( ev.data ); }
			};
			mic.recorder.onstop = function () {
				var blob = new Blob( mic.chunks, { type: ( mic.recorder && mic.recorder.mimeType ) || 'audio/webm' } );
				wipStopMicTracks();
				if ( ! blob.size ) { wipSetMicStatus( i18n.mic_unclear || 'No speech detected.' ); return; }
				mic.transcribing = true;
				wipSetMicStatus( i18n.mic_transcribing || 'Transcribing your speech…' );
				wipTranscribeBlobBrowser( blob ).then( function ( text ) {
					wipWriteDictation( text );
					wipSetMicStatus( '' );
				} ).catch( function () {
					wipSetMicStatus( i18n.mic_unclear || 'Could not transcribe. Please try again.' );
				} ).finally( function () { mic.transcribing = false; } );
			};
			mic.recorder.start( 250 );
			mic.recording = true;
			setMicRecording( true );
			// Der Aufnahme-Weg hat kein `onstart`: hier ist der Erkenner mit dem Start des
			// Recorders wirklich an, also ist "listening" jetzt die Wahrheit.
			wipMicState( 'listening' );
			// EINE ANSAGE, DIE DEN WECHSEL ERKLAERT (Tobias 2026-11-27): kam dieser Start aus dem
			// ausgefallenen Web Speech, sagt die Zeile warum. Sonst bleibt es die normale Ansage.
			if ( mic.switchedNotice ) {
				mic.switchedNotice = false;
				wipSetMicStatus( i18n.mic_switched_local || 'The live speech service is not answering. I switched to recording: speak, and I write it down when you stop.' );
			} else {
				wipSetMicStatus( i18n.mic_record_announce || "I'm listening. When you stop, I'll write everything down." );
			}
		} ).catch( function ( err ) {
			mic.starting = false;
			mic.cancelMicStart = false;
			var name = ( err && err.name ) ? err.name : '';
			if ( name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'not-allowed' ) {
				wipSetMicStatus( i18n.mic_unclear || 'Microphone access was blocked.' );
			} else {
				wipSetMicStatus( i18n.mic_unclear || 'No microphone found.' );
			}
		} );
	}
	function wipStopMicRecord() {
		if ( mic.starting ) {
			mic.cancelMicStart = true;
			mic.starting = false;
			setMicRecording( false );
			return;
		}
		if ( ! mic.recording || mic.mode !== 'recorder' ) { return; }
		mic.recording = false;
		setMicRecording( false );
		wipSetMicStatus( i18n.mic_transcribing || 'Transcribing your speech…' );
		if ( ! mic.recorder || mic.recorder.state === 'inactive' ) { wipStopMicTracks(); return; }
		try { mic.recorder.stop(); } catch ( e ) { wipStopMicTracks(); wipSetMicStatus( i18n.mic_unclear || 'Could not transcribe.' ); }
	}
	// The ONE mic click: stop if recording, otherwise record via the current method — with the
	// local fallback whenever live Web Speech is not actually usable here.
	function wipMicClick() {
		if ( mic.recording ) {
			if ( mic.mode === 'recorder' ) { wipStopMicRecord(); }
			else { finalizeMicStop(); }
			return;
		}
		if ( mic.transcribing || mic.starting ) { return; }
		// Satz 7b sagt "starte das Diktat neu" — darum faellt der Probe-Cache hier, sonst bliebe
		// eine einmal falsche Messung fuer die ganze Seitenlebensdauer stehen (Plan §5a).
		if ( window.wiVoice && 'function' === typeof window.wiVoice.reset ) {
			window.wiVoice.reset();
		}
		// DER KLICK IST DER BEGINN (Tobias 2026-12-03): "starting" gilt ab hier, nicht erst
		// wenn der Erkenner schon laeuft. Sonst gibt es den Zustand nur in einer Zeile und
		// niemand (auch keine Pruefung) kann ihn sehen.
		wipMicState( 'starting' );
		if ( 'record' === wipMicMethodPreference() || ! wipWebSpeechUsable() ) {
			wipStartMicRecord();
		} else {
			startMicSpeech();
		}
	}

	// Auftrag 4 (Tobias 2026-07-31): "Prüf, was das Gerät wirklich kann, statt es aus der
	// Bildschirmbreite zu raten." getSpeechRecognitionCtor() below already does exactly that —
	// it asks the browser directly ('SpeechRecognition' in window), not screen width. What was
	// missing on this page (the plugin agent explains itself in its status line) is telling the
	// VISITOR why, in one sentence, when it is
	// missing — and phrasing that sentence for their actual device (phone vs. desktop), so a
	// phone visitor is not told to "try Safari" when their phone's Safari is the very browser
	// that is missing it.
	function wipIsMobileDevice() {
		try {
			if ( navigator.userAgentData && 'boolean' === typeof navigator.userAgentData.mobile ) {
				return navigator.userAgentData.mobile;
			}
		} catch ( e ) { /* ignore */ }
		return /iPhone|iPod|Android.*Mobile|Windows Phone/i.test( navigator.userAgent || '' );
	}
	function wipMicUnavailableSentence() {
		if ( wipIsMobileDevice() ) {
			return i18n.mic_unavailable_mobile || 'Dictation is not available in this mobile browser. Try Chrome on Android, or Safari on iPhone.';
		}
		// Kein Browsername mehr in diesem Satz (Texter 12.11.2026): Safari kann den lokalen
		// Aufnahme-Weg, eine Empfehlung fuehrte in die falsche Richtung.
		return ( i18n.mic_unavailable_desktop || 'Speech input is not available in this browser. Type your words instead.' );
	}
	if ( micBtn ) {
		var micUnavailEl = document.getElementById( 'wip_mic_unavail' );
		var canRecord = wipCanRecordNow();
		var canLive = wipWebSpeechUsable();
		if ( canLive || canRecord ) {
			// (2026-08-27) — the mic works whenever EITHER live Web Speech OR the local record path
			// exists. Only when neither is possible does the "not available" sentence show.
			micBtn.removeAttribute( 'hidden' );
			var wipMicCaretVisible = document.getElementById( 'wip_mic_caret' );
			if ( wipMicCaretVisible ) { wipMicCaretVisible.removeAttribute( 'hidden' ); }
			wipSyncMicMethodUi();
			// Desktop: preload the local Whisper model eagerly (no volume limit) so the first
			// record is instant and it is already in the browser cache next time. Mobile: deferred
			// — it downloads on first use, with the "Loading speech model" line shown then.
			if ( ! wipIsMobileDevice() && canRecord ) { wipLoadBrowserWhisper( true ).catch( function () { /* ignore */ } ); }
		} else if ( micUnavailEl ) {
			// Silent by default (most visitors can dictate); this only shows on the minority of
			// browsers/devices that genuinely cannot, and says why in one sentence.
			micUnavailEl.textContent = wipMicUnavailableSentence();
			micUnavailEl.removeAttribute( 'hidden' );
		}
		micBtn.addEventListener( 'click', wipMicClick );
		// DER ZUSTAND STEHT VON ANFANG AN AM KNAPF (Tobias 2026-12-03): ohne diese Zeile fehlte
		// `data-mic-state` bis zum ersten Klick, und weder CSS noch Pruefung konnte "aus" sehen.
		wipMicState( 'idle' );
		// S3: die gemessene Wahrheit (Mikrofon, Berechtigung, Dienst) und der Grund je Ursache
		// ersetzen hier die Vermutung aus der Bildschirmbreite.
		wipApplyVoiceGuide();
	}

	// Datei anhaengen (Tobias 2026-07-30, erweitert 2026-08-05): Server prueft Inhalt und Groesse,
	// die Datei wird nie gespeichert — nur der extrahierte Text kommt zurueck und geht als
	// Referenz-Material in die naechsten Chat-Nachrichten mit (Daten, keine Anweisung).
	//
	// Seit 05.08. nicht mehr nur PDF, sondern auch Word, PowerPoint, Excel, OpenDocument, CSV,
	// Text, Markdown, RTF und HTML. Die Variablen- und Element-Namen bleiben pdf*: sie stehen an
	// gut zwei Dutzend Stellen, und Umbenennen wuerde nichts verbessern, aber alles anfassen.
	//
	// DIE ENTSCHEIDUNG FAELLT IM SERVER, NICHT HIER. Diese Pruefung ist reine Freundlichkeit: sie
	// erspart einen Upload, der ohnehin abgelehnt wuerde, und gibt sofort den passenden Satz.
	// Deshalb ist sie bewusst grosszuegig — was sie durchlaesst, entscheidet der Inhaltstest im
	// Server (wi_prompter_sniff_file_kind). Eine strengere Liste hier wuerde nur dafuer sorgen,
	// dass eine gueltige Datei mit ungewohnter Endung gar nicht erst ankommt.
	var pdfBtn = document.getElementById( 'wip_pdf_btn' );
	var pdfInput = document.getElementById( 'wip_pdf_input' );
	var pdfStatusEl = document.getElementById( 'wip_pdf_status' );
	var pdfText = '';

	// =========================================================================================
	// BILDER (Tobias 05.08.2026) — "manchmal ist ein bild zur klaerung besser, das darf nicht
	// ueberhand nehmen."
	//
	// Ein Bild geht NICHT durch den Datei-Endpunkt (wi_prompter_pdf). Es bleibt als Datei hier im
	// Browser liegen und reist erst mit dem naechsten Chat-Zug mit — dieselbe Sitzung, dieselbe
	// Bewegung wie beim gelesenen Dateitext, nur ohne Zwischenstopp beim Server. Umgewandelt
	// (base64) wird es erst dort, im letzten Moment vor dem Relay: das spart auf dem Weg ein
	// Drittel Datenmenge und haelt die grossen Zeichenketten aus dem Speicher dieser Seite.
	//
	// Vorschau ueber createObjectURL statt base64 im DOM — dasselbe Bild, ohne es ein zweites Mal
	// im Arbeitsspeicher zu halten. Jede erzeugte Adresse wird wieder freigegeben.
	//
	// DREI DECKEL, NICHT ZWEI (Pruefer-Befund 05.08.): der Relay begrenzt Anzahl (6), Einzelgroesse
	// (5 MB base64) UND die SUMME aller Bilder einer Anfrage (15 MB base64). Der dritte war hier
	// zuerst nicht abgebildet — vier Bildschirmfotos zu je 3 MB sind von dieser Oberflaeche erlaubt
	// und ergeben 16 MB base64, der Relay haette das vierte STILL weggeworfen. Gemessen an der
	// ausgelieferten Relay-Fassung: 4 angeheftet -> 3 beim Modell. Deshalb rechnet wipTakeImage()
	// unten gegen die Summe und sagt es VORHER. Ein Deckel, der erst hinterher zuschlaegt, ist
	// genau das, wogegen er gebaut wurde.
	//
	// Die Zahlen kommen aus dem Server (cfg.imageMax*) und stammen dort aus denselben Funktionen,
	// gegen die spaeter geprueft wird. Die Pruefung hier ist trotzdem keine Formsache: sie ist die
	// EINZIGE Stelle, an der noch ein Mensch sitzt, dem man sagen kann, warum sein Bild nicht
	// mitkommt.
	// =========================================================================================
	var imageRow = document.getElementById( 'wip_image_row' );
	var wipImages = [];
	var WIP_IMAGE_MAX_MB = parseInt( cfg.imageMaxMb, 10 ) || 3;
	var WIP_IMAGE_MAX_COUNT = parseInt( cfg.imageMaxCount, 10 ) || 6;
	// Die Summe, in ROHEN Bytes. Der Relay rechnet in base64-Zeichen; der Server gibt uns die
	// Grenze bereits zurueckgerechnet, damit hier und dort dieselbe Zahl gilt.
	var WIP_IMAGE_MAX_TOTAL = parseInt( cfg.imageMaxTotalBytes, 10 ) || ( 11 * 1024 * 1024 );
	// Die vier Arten, die Anthropic wirklich versteht — gespiegelt aus
	// wi_prompter_image_media_type(). Was hier nicht steht, wuerde der Server ohnehin abweisen.
	var WIP_IMAGE_OK_TYPES = { 'image/png': 1, 'image/jpeg': 1, 'image/webp': 1, 'image/gif': 1 };
	var WIP_IMAGE_OK_EXT = /\.(png|jpe?g|webp|gif)$/i;
	// Absichtlich WEITER als die Liste darueber: HEIC vom iPhone, TIFF, BMP und SVG sind Bilder,
	// nur eben keine, die mitkoennen. Sie muessen als Bild erkannt werden, damit der Gastgeber den
	// passenden Satz bekommt ("diese Bildart geht nicht") statt "ich kann diese Dateiart nicht
	// lesen" — der eine Satz zeigt einen Weg, der andere klingt nach kaputtem Werkzeug.
	var WIP_IMAGE_ANY_EXT = /\.(png|jpe?g|gif|webp|heic|heif|avif|bmp|tiff?|svg|ico)$/i;

	function wipIsAnyImage( file ) {
		var name = file.name || '';
		return ( file.type && /^image\//.test( file.type ) ) || WIP_IMAGE_ANY_EXT.test( name );
	}
	function wipIsUsableImage( file ) {
		if ( file.type ) { return 1 === WIP_IMAGE_OK_TYPES[ file.type ]; }
		// Manche Systeme liefern gar keinen Typ. Dann bleibt nur der Name — und der Server prueft
		// danach ohnehin die Kennbytes.
		return WIP_IMAGE_OK_EXT.test( file.name || '' );
	}
	function wipImagesTotalBytes( list ) {
		var sum = 0;
		for ( var i = 0; i < list.length; i++ ) { sum += list[ i ].file.size || 0; }
		return sum;
	}

	function wipReleaseImages( list ) {
		for ( var i = 0; i < list.length; i++ ) {
			try { URL.revokeObjectURL( list[ i ].url ); } catch ( e ) {}
		}
	}

	function wipRenderImages() {
		if ( ! imageRow ) { return; }
		while ( imageRow.firstChild ) { imageRow.removeChild( imageRow.firstChild ); }
		imageRow.hidden = ! wipImages.length;
		wipImages.forEach( function ( entry, idx ) {
			var chip = document.createElement( 'span' );
			chip.className = 'wip-image-chip';
			var img = document.createElement( 'img' );
			img.src = entry.url;
			img.alt = entry.file.name || '';
			chip.appendChild( img );
			var drop = document.createElement( 'button' );
			drop.type = 'button';
			drop.className = 'wip-image-drop';
			drop.textContent = '×';
			drop.title = i18n.image_remove || 'Remove this picture';
			drop.setAttribute( 'aria-label', drop.title );
			drop.addEventListener( 'click', function () {
				// Weg heisst weg: die Adresse wird freigegeben und der Eintrag verschwindet aus der
				// Liste, aus der sendChat() spaeter schoepft. Ein Bild, das er zurueckgezogen hat,
				// kann danach nicht mehr still mitgehen.
				wipReleaseImages( wipImages.splice( idx, 1 ) );
				wipRenderImages();
				if ( pdfStatusEl ) { pdfStatusEl.textContent = ''; }
			} );
			chip.appendChild( drop );
			imageRow.appendChild( chip );
		} );
		if ( pdfBtn ) {
			if ( wipImages.length || pdfText ) {
				pdfBtn.classList.add( 'has-file' );
			} else {
				pdfBtn.classList.remove( 'has-file' );
			}
		}
	}

	// Eine angeheftete Datei annehmen — oder ehrlich sagen, warum nicht. Gibt true zurueck, wenn
	// die Datei als Bild behandelt wurde (dann geht sie NICHT an den Datei-Endpunkt).
	function wipTakeImage( file ) {
		if ( ! wipIsAnyImage( file ) ) { return false; }
		if ( ! wipIsUsableImage( file ) ) {
			if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.image_kind_hint || ''; }
			return true;
		}
		if ( wipImages.length >= WIP_IMAGE_MAX_COUNT ) {
			if ( pdfStatusEl ) {
				pdfStatusEl.textContent = ( i18n.image_too_many || 'At most %d pictures.' )
					.replace( '%d', String( WIP_IMAGE_MAX_COUNT ) );
			}
			return true;
		}
		if ( file.size > WIP_IMAGE_MAX_MB * 1024 * 1024 ) {
			if ( pdfStatusEl ) {
				pdfStatusEl.textContent = ( i18n.image_too_large || 'This picture is too large. It may be at most %d MB.' )
					.replace( '%d', String( WIP_IMAGE_MAX_MB ) );
			}
			return true;
		}
		// Der dritte Deckel: die SUMME. Hier faellt das vierte Bildschirmfoto auf, das der Relay
		// sonst still verworfen haette — und der Gastgeber erfaehrt es, solange er noch etwas
		// dagegen tun kann (eines wegnehmen, kleiner speichern).
		if ( wipImagesTotalBytes( wipImages ) + ( file.size || 0 ) > WIP_IMAGE_MAX_TOTAL ) {
			if ( pdfStatusEl ) {
				pdfStatusEl.textContent = ( i18n.image_total_too_large || 'Together these pictures are too large. Please remove one first.' );
			}
			return true;
		}
		wipImages.push( { file: file, url: URL.createObjectURL( file ) } );
		wipRenderImages();
		if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.image_ok || ''; }
		return true;
	}

	// =========================================================================================
	// P5 v4.0 (Tobias 2026-08-04) — die Ausnahme, die ueber Nutzen oder Aerger entscheidet:
	// "Wenn er nicht gerade eine Datei sucht und deshalb den Browser verlaesst. Das Suchen kann
	// aber auch im Fenster ueber die Bueroklammer passieren."
	// Ein Dateiauswahl-Fenster sieht fuer den Browser aus wie Weggehen: der Zeiger verlaesst das
	// Dokument (mouseout ohne relatedTarget), auf dem Handy wird die Seite sogar unsichtbar. Ohne
	// diese Sperre bestraft der Abbruch-Hinweis genau den, der sich gerade Muehe gibt.
	// wipFileDialogClosedAt statt eines einfachen "wieder zu": das Schliessen meldet sich ueber
	// change oder ueber window.focus, und beides kann NACH dem Weggeh-Signal eintreffen — die
	// kurze Nachlauffrist faengt diese Reihenfolge ab.
	// =========================================================================================
	var wipFileDialogOpen = false;
	var wipFileDialogClosedAt = 0;
	function wipFileDialogBusy() {
		if ( wipFileDialogOpen ) { return true; }
		return wipFileDialogClosedAt > 0 && ( Date.now() - wipFileDialogClosedAt ) < 3000;
	}
	function wipFileDialogDone() {
		if ( ! wipFileDialogOpen ) { return; }
		wipFileDialogOpen = false;
		wipFileDialogClosedAt = Date.now();
	}
	// Abbrechen im Dateidialog meldet KEIN change — nur das Fenster bekommt den Fokus zurueck.
	// Die drei weiteren Wege sind kein Vorratscode, sondern der Schutz gegen einen stillen
	// Dauerzustand: bliebe die Sperre haengen (ein Browser, der kein focus meldet), waere der
	// Abbruch-Hinweis fuer den Rest der Sitzung tot, ohne dass es irgendwo auffaellt. Wer wieder
	// tippt, klickt oder die Seite zurueckholt, hat den Dateidialog nachweislich hinter sich.
	window.addEventListener( 'focus', wipFileDialogDone );
	document.addEventListener( 'pointerdown', wipFileDialogDone );
	document.addEventListener( 'keydown', wipFileDialogDone );
	document.addEventListener( 'visibilitychange', function () {
		if ( 'visible' === document.visibilityState ) { wipFileDialogDone(); }
	} );

	if ( pdfBtn && pdfInput ) {
		pdfBtn.addEventListener( 'click', function () {
			wipFileDialogOpen = true;
			pdfInput.click();
		} );
		pdfInput.addEventListener( 'change', function () {
			wipFileDialogDone();
			var file = pdfInput.files && pdfInput.files[ 0 ];
			if ( ! file ) { return; }
			var fileName = file.name || '';
			// Bilder gehen einen eigenen Weg (siehe wipTakeImage weiter oben): sie werden NICHT
			// hochgeladen und nicht ausgelesen, sondern bleiben als Datei liegen und reisen mit dem
			// naechsten Chat-Zug mit.
			if ( wipTakeImage( file ) ) {
				pdfInput.value = '';
				return;
			}
			// Nur was sicher nichts wird: Ton, Film, Archive, Programme und die alten binaeren
			// Office-Formate (.doc/.xls/.ppt sind etwas voellig anderes als .docx/.xlsx/.pptx).
			// Alles andere darf es versuchen — entschieden wird am Inhalt, im Server.
			if ( /\.(zip|rar|7z|tar|gz|bz2|exe|msi|dmg|pkg|app|mp4|mov|avi|mkv|webm|mp3|wav|m4a|aac|flac|doc|xls|ppt|pages|numbers|key|psd|ai|indd)$/i.test( fileName ) ) {
				if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.file_unsupported; }
				pdfInput.value = '';
				return;
			}
			if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.file_reading; }
			pdfBtn.disabled = true;

			var fd = new FormData();
			fd.append( 'action', 'wi_prompter_pdf' );
			fd.append( 'nonce', nonce );
			fd.append( 'pdf', file );

			fetch( ajaxUrl, { method: 'POST', body: fd } ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
				pdfBtn.disabled = false;
				pdfInput.value = '';
				if ( data && data.success ) {
					pdfText = data.data.text || '';
					pdfBtn.classList.add( 'has-file' );
					if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.file_ok; }
				} else {
					if ( pdfStatusEl ) { pdfStatusEl.textContent = ( data && data.data && data.data.message ) ? data.data.message : i18n.generic_error; }
				}
			} ).catch( function () {
				pdfBtn.disabled = false;
				pdfInput.value = '';
				if ( pdfStatusEl ) { pdfStatusEl.textContent = i18n.connection_error; }
			} );
		} );
	}

	// =========================================================================================
	// P2 v4.0 (Tobias 2026-08-04) — die Weltkugel neben der Bueroklammer. "Das Bild stellt die
	// Frage, nicht ein Satz": zwei Symbole, kein Forderungssatz, eine Quelle reicht.
	// Es wird NICHTS Neues zum Lesen von Seiten gebaut — die Adresse geht als ganz normale
	// Chat-Nachricht raus, und dieselbe vorhandene Maschinerie wie bisher liest sie
	// (wi_agent_collect_url_refs im Plugin + die [EIGENE SEITE]/[fremde Seite]-Markierung in
	// wi_prompter_ajax_chat). Der Einwand "Ich nehme die Fakten, nicht die Saetze" faellt damit
	// automatisch an der Stelle an, an der er hingehoert: sichtbar im Gespraech.
	// =========================================================================================
	var linkBtn = document.getElementById( 'wip_link_btn' );
	var linkRow = document.getElementById( 'wip_link_row' );
	var linkInput = document.getElementById( 'wip_link_input' );
	var linkAdd = document.getElementById( 'wip_link_add' );
	if ( linkBtn && linkRow && linkInput && linkAdd ) {
		linkBtn.addEventListener( 'click', function () {
			linkRow.hidden = ! linkRow.hidden;
			if ( ! linkRow.hidden ) { linkInput.focus(); }
		} );
		// Als Zuweisung statt Deklaration: eine Funktions-Deklaration innerhalb eines Blocks ist
		// im strict mode blockgebunden — hier zwar gueltig, aber der Rest der Datei macht es
		// anders, und eine Ausnahme, die man erklaeren muss, ist eine Ausnahme zu viel.
		var wipSubmitLink = function () {
			var raw = ( linkInput.value || '' ).trim();
			if ( ! raw ) { return; }
			// Wer eine Adresse aus der Adresszeile kopiert, hat "https://" dabei; wer sie tippt,
			// meistens nicht. Beides annehmen statt den Menschen an der Form scheitern lassen.
			var url = /^https?:\/\//i.test( raw ) ? raw : ( 'https://' + raw );
			if ( ! /^https?:\/\/[^\s.\/]+\.[^\s\/]{2,}(\/|$)/i.test( url ) ) {
				setError( i18n.link_invalid || 'That does not look like a web address yet.' );
				return;
			}
			setError( '' );
			linkInput.value = '';
			linkRow.hidden = true;
			var tpl = i18n.link_msg || 'Here is a page you can look at: %s';
			sendChat( tpl.split( '%s' ).join( url ) );
		};
		linkAdd.addEventListener( 'click', wipSubmitLink );
		linkInput.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) { e.preventDefault(); wipSubmitLink(); }
		} );
	}

	// Tobias 2026-07-31 ("Sternchen beim Leser sind schlechter als gar keine Hervorhebung —
	// das ist heute schon einmal passiert, damals mit den Absaetzen"): der geteilte
	// System-Prompt (WI_AGENT_CHAT_SYSTEM_PROMPT, "WHAT NEEDS CONFIRMING MUST BE VISIBLE")
	// weist das Modell jetzt an, das EINE zu bestaetigende Stueck in "**doppelte Sternchen**"
	// zu packen — diese Seite benutzt denselben Prompt, bekommt die Markierung also auch,
	// hatte aber noch KEINE Stelle, die sie in <strong> uebersetzt (appendFormattedText unten
	// gab bisher jede Zeile als reinen Text aus). Ported 1:1 aus derselben Funktion im
	// KI-Agenten (assets/wi-agent-admin.js, appendInlineFormattedLine, #A1425b): NUR das enge
	// Muster **so** wird zu <strong>, alles andere bleibt ein reiner Text-Knoten — das ist kein
	// Markdown-Parser und kann kein HTML einschleusen.
	function appendInlineFormattedLine( parent, line ) {
		var re = /\*\*([^*]+)\*\*/g;
		var lastIndex = 0;
		var m;
		var any = false;
		while ( ( m = re.exec( line ) ) !== null ) {
			any = true;
			if ( m.index > lastIndex ) {
				parent.appendChild( document.createTextNode( line.slice( lastIndex, m.index ) ) );
			}
			var strong = document.createElement( 'strong' );
			strong.appendChild( document.createTextNode( m[ 1 ] ) );
			parent.appendChild( strong );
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

	// E-029 (Tobias 2026-07-30): "Absaetze und Textstrukturen bitte" — a reply used to land as a
	// single unbroken textContent string, no matter how many separate thoughts it held. Ported
	// 1:1 from the SAME logic in the WI-KI-Agent (assets/wi-agent-admin.js,
	// appendFormattedAgentText — "vom Plugin uebernehmen, nicht erfinden"): blank lines split
	// paragraphs, single newlines become line breaks inside one, and a literal backslash-n
	// (the model double-escaping) is turned back into a real break first. Text stays plain — only
	// <p>/<br> structure, plus the narrow **bold** -> <strong> marker above, is added; nothing
	// from the model is ever parsed as HTML.
	function appendFormattedText( host, text ) {
		var norm = String( text == null ? '' : text )
			.replace( /\\([nrt"'\\])/g, function ( m, c ) {
				if ( 'n' === c || 'r' === c ) { return '\n'; }
				if ( 't' === c ) { return '\t'; }
				return c;
			} )
			.replace( /\r\n?/g, '\n' )
			.replace( /\n{3,}/g, '\n\n' );
		var blocks = norm.split( /\n{2,}/ );
		var any = false;
		blocks.forEach( function ( block ) {
			var trimmed = block.replace( /^\n+|\n+$/g, '' );
			if ( ! trimmed ) { return; }
			any = true;
			var p = document.createElement( 'p' );
			p.className = 'wip-bubble-p';
			var lines = trimmed.split( '\n' );
			lines.forEach( function ( line, i ) {
				if ( i > 0 ) { p.appendChild( document.createElement( 'br' ) ); }
				appendInlineFormattedLine( p, line );
			} );
			host.appendChild( p );
		} );
		if ( ! any ) {
			// Fall back to a plain text node so an all-whitespace reply is never silently empty.
			host.appendChild( document.createTextNode( String( text == null ? '' : text ) ) );
		}
	}

	// Tobias 2026-08-05 ("vielleicht auch absaetze rein"): Ein diktierter Beitrag kommt ohne
	// Satzzeichen und steht dann als eine einzige Wand in der Sprechblase — ausgerechnet dort,
	// wo der Gastgeber Hoerfehler der Spracherkennung finden soll.
	//
	// HARTE GRENZE: seine Worte bleiben seine Worte. Hier wird NICHTS umformuliert, NICHTS
	// gekuerzt und KEIN Satzzeichen erfunden — schon gar nicht aus einem gesprochenen "Punkt",
	// das in aller Regel einen Aufzaehlungspunkt meint. Geaendert wird ausschliesslich, an
	// welcher Stelle ein Absatz BEGINNT; der gespeicherte Text (history, Sitzungsspeicher, was
	// an die KI geht) bleibt Zeichen fuer Zeichen derselbe, weil diese Funktion nur die
	// Anzeige baut.
	//
	// Deshalb bewusst rein laengenbasiert und an Wortgrenzen: eine Sinn-Erkennung waere geraten,
	// und geraten wird an fremdem Text nicht. Greift nur bei langen Blocks, die selbst keine
	// Absaetze mitbringen.
	function appendDictationParagraphs( host, text ) {
		var raw = String( text == null ? '' : text );
		if ( raw.length <= 400 || /\n\s*\n/.test( raw ) ) {
			host.textContent = raw;
			return;
		}
		var CHUNK = 220;
		var rest = raw;
		while ( rest.length ) {
			var take = rest;
			if ( rest.length > CHUNK ) {
				var cut = rest.lastIndexOf( ' ', CHUNK );
				if ( cut < CHUNK * 0.5 ) { cut = rest.indexOf( ' ', CHUNK ); }
				if ( cut > 0 ) { take = rest.slice( 0, cut ); }
			}
			var p = document.createElement( 'p' );
			p.className = 'wip-bubble-p';
			p.textContent = take;
			host.appendChild( p );
			rest = rest.slice( take.length ).replace( /^ +/, '' );
		}
	}

	function addBubble( role, text ) {
		var row = document.createElement( 'div' );
		row.className = 'wip-msg wip-msg--' + role;
		var bubble = document.createElement( 'span' );
		bubble.className = 'wip-bubble';
		if ( 'assistant' === role ) {
			appendFormattedText( bubble, text );
		} else {
			appendDictationParagraphs( bubble, text );
		}
		row.appendChild( bubble );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
		return row;
	}

	// Tobias 2026-07-31: "Einen Moment ... muss oben unter die Chat-Bubbles ... Icon + 'Einen
	// Moment ...' waere das Beste, und dann sieht der User: warten." The old wait_msg lived far
	// away in #wip_status, below the composer AND the barometer — a real visitor kept asking
	// what was happening because she never saw it. This renders as the NEXT row in the SAME
	// chat log, right where the reply will land — same place ChatGPT-style tools put their own
	// "thinking" row. The icon is our own: the real WebinarIgnition flame artwork
	// (webinarignition-premium/images/logo-avatar.png), the same "I'm working on it" indicator
	// already shipped in the WI-KI-Agent chat (wiShowThinking() in assets/wi-agent-admin.js) —
	// "vom Plugin uebernehmen, nicht erfinden". Built with DOM methods, not innerHTML, so the
	// image URL never needs manual escaping.
	function wipShowThinking( labelText ) {
		var row = document.getElementById( 'wip_thinking' );
		if ( ! row ) {
			row = document.createElement( 'div' );
			row.className = 'wip-thinking';
			row.id = 'wip_thinking';
			row.setAttribute( 'role', 'status' );
			row.setAttribute( 'aria-live', 'polite' );
			var flameWrap = document.createElement( 'span' );
			flameWrap.className = 'wip-flame-wrap';
			if ( cfg.flameUrl ) {
				var img = document.createElement( 'img' );
				img.className = 'wip-flame';
				img.src = cfg.flameUrl;
				img.alt = '';
				img.setAttribute( 'aria-hidden', 'true' );
				flameWrap.appendChild( img );
			} else {
				flameWrap.classList.add( 'wip-flame-wrap--dot' );
			}
			var label = document.createElement( 'span' );
			label.className = 'wip-thinking__label';
			label.textContent = labelText || ( i18n.wait_msg || 'One moment …' );
			row.appendChild( flameWrap );
			row.appendChild( label );
			wipChatInsert( row );
		} else if ( labelText ) {
			// FORTSCHRITT (THEMA-wi-prompter-fortschritt-ehrlich): eine schon stehende Wartezeile
			// darf ihren Text nachziehen (z. B. "Einen Moment …" -> "Ich erstelle dir gerade …").
			var existing = row.querySelector( '.wip-thinking__label' );
			if ( existing ) { existing.textContent = labelText; }
		}
		// Keeps it in view for a long conversation, same scroll call addBubble() already uses —
		// this is exactly the case Tobias called out separately ("bei langem Verlauf im Blick").
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	function wipHideThinking() {
		var row = document.getElementById( 'wip_thinking' );
		if ( row && row.parentNode ) { row.parentNode.removeChild( row ); }
		// Tobias 2026-09-11: Die Erzeugung zeigt ihren Zustand nur noch in der Statuszeile
		// (keine Chat-Wartezeile mehr). Der 60-Sekunden-Still-Takt haengt aber an #wip_thinking
		// (siehe wipIdleTick/MutationObserver) — hier ist der ehrliche Endpunkt jeder Runde,
		// darum die Uhr auch dann zuruecksetzen, wenn es gar keine Wartezeile gab.
		wipIdleReset();
		// DER ZUG IST VORBEI (Tobias 2026-12-01): die Sperre faellt, und die eine wartende
		// Nachricht geht jetzt raus. Hier ist der EINE Endpunkt jeder Runde — Erfolg wie
		// Fehler laufen durch, darum steht die Schlange genau an dieser Stelle.
		wipTurnBusy = false;
		wipSyncSendButton();
	}

	// =========================================================================================
	// E-029 (Tobias 2026-07-30) — "am Ende Fragen ... wieder in Multiple-Choice-Fragen
	// umgewandelt". The shared system prompt (WI_AGENT_CHAT_SYSTEM_PROMPT, see
	// wi-agent-chat.php OUTPUT FORMAT / MULTIPLE CHOICE / GROUPED QUESTIONS) already asks the
	// model for a flat "options" array (one open question) or a grouped "ask" (two-or-more
	// questions bundled, one option may carry a typed-in field) — wi_prompter_ajax_chat() now
	// passes both through unchanged. This renders them the same way the WI-KI-Agent does
	// (wiRenderChatOptions / wiCreateAskElement in assets/wi-agent-admin.js): a click either
	// sends the choice straight away (flat options), or fills a small form that only sends once
	// every group has an answer (grouped ask) — never one request per click.
	// =========================================================================================
	function clearInlineChoices() {
		// Phase 2a: die dezente Fluss-Zeile gehoert zu IHREN Chips — sie verschwindet mit
		// ihnen, wie .wip-optrow/.wip-ask, damit sich nicht bei jedem Zug eine alte anstaut.
		// AUSGENOMMEN die Warte-Zeile der Schlange (Tobias 2026-12-01): sie gehoert dem Host,
		// nicht dem Zug, und muss stehen bleiben, bis die Nachricht raus ist.
		var old = chatLog.querySelectorAll( '.wip-optrow, .wip-ask, .wip-flow-hint' );
		Array.prototype.forEach.call( old, function ( el ) {
			if ( 'wip_queue_hint' === el.id ) { return; }
			el.remove();
		} );
	}

	// Tobias 2026-07-31 ("da musst du nicht auf die KI warten"): manche Antwort-Chips fuehren zu
	// einer Antwort, die schon feststeht, bevor jemand klickt — "ich ergaenze noch etwas" endet
	// IMMER bei "schreib einfach los", nie bei etwas anderem. Diese Chips ("Sorte A") werden lokal
	// beantwortet, ohne Anfrage an den KI-Relay: kein Warten, keine Kosten fuer eine Antwort, die
	// ohnehin feststand. Ein Chip mit einer echten Aussage ("Passt genau so", jede Auswahl die eine
	// Angabe setzt — "Sorte B") geht weiterhin ueber sendChat() zur KI, unveraendert. Enge, volle
	// Muster (kein Teilstring-Treffer) statt eines breiten Rateregex — eine echte inhaltliche
	// Antwort darf NIE versehentlich lokal beantwortet werden, das waere schlimmer als zwei
	// Sekunden Warten.
	// Tobias 2026-08-23: die Ausweich-Antwort steht jetzt in der VERGANGENHEIT ("Hab ich unten
	// geschrieben"). Wer sie antippt, hat schon getippt — der Klick schickt also den Feldinhalt,
	// statt eine Runde mit "schreib einfach los" zu verbrennen. Die alten Zukunfts-Fassungen
	// bleiben hier stehen: laufende Sitzungen und zwischengespeicherte Antworten kennen sie noch.
	var WIP_LOCAL_ONLY_OPTION_PATTERNS = [
		/^hab(e)?\s+ich\s+(unten\s+)?(schon\s+)?(rein)?geschrieben$/,
		/^steht\s+(schon\s+)?unten$/,
		/^(it'?s\s+|i'?ve\s+)?(already\s+)?(written|typed)\s+(it\s+)?(below|in the box)$/,
		// Pruefer-Befund 2026-09-30: "I wrote it below" (die im Prompt genannte englische Fassung)
		// fehlte — nur "written/typed" traf. Ein englischer Host verlor damit seinen getippten Text.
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
	function wipIsLocalOnlyOption( label ) {
		var t = String( label || '' ).trim().toLowerCase().replace( /[.!]+$/, '' );
		if ( ! t ) { return false; }
		return WIP_LOCAL_ONLY_OPTION_PATTERNS.some( function ( re ) { return re.test( t ); } );
	}

	// Dieselben lokalen Schritte, die sendChat() fuer eine echte Nachricht macht (Bubble +
	// Verlauf) — nur OHNE jede Netzwerk-Anfrage. "Der Verlauf muss stimmen": beide Zeilen landen
	// in `history`, damit die KI beim naechsten ECHTEN Zug (wenn der Host wirklich tippt) den
	// Zusammenhang hat und nicht erneut fragt, worum es geht.
	function wipHandleLocalOnlyOption( label ) {
		// Der eigentliche Punkt der Vergangenheitsform: steht schon etwas im Feld, IST das die
		// Antwort — der Klick schickt sie ab. Nur bei leerem Feld bleibt es bei der Einladung,
		// jetzt zu tippen.
		//
		// sendChat() OHNE Argument — genau der Weg des Absenden-Knopfes darunter. Mit Argument
		// gilt der Zug als Chip-Klick (fromChip), dann bleibt der getippte Text im Feld stehen
		// und wandert beim naechsten Zug ein zweites Mal mit. Ohne Argument raeumt sendChat das
		// Feld selbst auf, setzt die Hoehe zurueck und legt den Text bei einem Fehler wieder
		// hinein. Zwei Knoepfe, ein Verhalten.
		if ( chatInput && String( chatInput.value || '' ).trim() ) {
			clearInlineChoices();
			sendChat();
			return;
		}
		var wipPrevOptions = lastOptions;
		var wipPrevAsk = lastAsk;
		clearInlineChoices();
		// P2 v4.0: auch dieser Weg fuegt zwei Zeilen zum Verlauf hinzu — ohne Abzug waere
		// "Schritt zurueck" genau hier blind, und das faellt erst auf, wenn es jemand braucht.
		wipPushBackState( label, wipPrevOptions, wipPrevAsk );
		lastOptions = null;
		lastAsk = null;
		wipRevealAfterFirstTurn();
		addBubble( 'user', label );
		history.push( { role: 'user', content: label } );
		// Nur die Einladung zu schreiben — nie etwas behaupten, das die KI noch nicht weiss (kein
		// "verstanden, ich habe das notiert").
		var reply = i18n.local_type_more_reply || 'Sure, just type it below.';
		addBubble( 'assistant', reply );
		history.push( { role: 'assistant', content: reply } );
		wipSaveSession();
		chatInput.focus();
	}

	// `ids` (optional, Phase 2a): traegt zu jeder Option den Chip-SCHLUESSEL. Beim Klick
	// meldet wipNoteFlowChoice dann die ID statt des sichtbaren Labels. Bestehende Aufrufer
	// mit einem Argument bleiben unveraendert — dann faellt es auf das Label zurueck.
	function renderFlatOptions( options, ids ) {
		if ( ! options || ! options.length ) { return null; }
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow';
		options.forEach( function ( o, i ) {
			var label = ( o == null ) ? '' : String( o ).trim();
			if ( ! label ) { return; }
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			b.textContent = label;
			b.addEventListener( 'click', function () {
				// DAS TOR GILT AUCH HIER (Tobias 2026-12-03, auf Staging gemessen): ohne
				// Einverstaendnis lief der Fluss trotzdem, die Reihe war weg und der Host sah
				// nichts. Dieselbe Pruefung wie im Sender, VOR dem Raeumen und VOR jedem
				// Fluss-Aufruf. Der Grund steht im Composer, die Reihe bleibt stehen.
				if ( ! wipChipTor() ) { return; }
				if ( wipIsLocalOnlyOption( label ) ) {
					wipHandleLocalOnlyOption( label );
				} else {
					clearInlineChoices();
					// Der Klick meldet sich beim Server als Chip zurueck (nur wenn ein
					// Relay-Fluss vorliegt) — so kennt der Server den Schritt, auch wenn
					// der Chip nicht aus dem Register stammt. Ist zu dieser Option eine
					// Chip-ID bekannt (Fluss-Chips), meldet sie sich — nicht das Label.
					if ( wipFlow && wipFlow.jetzt ) {
						var wipWahl = wipFlowChipChoice( ids, i, label );
						wipNoteFlowChoice( wipWahl );
						// DER KLICK IST DIE ENTSCHEIDUNG (Tobias 2026-11-29, Matrix gemessen):
						// bis heute erfuhr der Fluss von einem Chat-Chip nur ueber den
						// Modellzug. Antwortete das Modell nicht (Bremse, leerer Zug), blieb
						// der Schritt stehen, obwohl der Chip "Read it from my site" oder
						// "Skip the channel" ausdruecklich "weiter" sagt. Jetzt geht die Wahl
						// sofort an den Fluss; der Modellzug liefert nur noch den Text.
						if ( window.WIFlow && window.WIFlow.choose ) {
							window.WIFlow.choose( { id: wipWahl, label: label }, { facts: facts } ).then( function ( res ) {
								// Der Grund steht schon als Zeile (wi:flow-fehler). Die Reihe
								// bleibt, wo sie ist; kein Neuzeichnen mit altem Stand.
								if ( ! res || ! res.ok ) { return; }
								if ( typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
							} ).catch( function () { /* der Fluss ist Zusaetzliches, nie ein Blocker */ } );
						}
					}
					sendChat( label );
				}
			} );
			row.appendChild( b );
		} );
		if ( ! row.children.length ) { return null; }
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
		return row;
	}

	// F3 (Phase 2a, Tobias 2026-10-06): das Modell liefert KEINEN Chip, aber der Relay-Fluss
	// kennt den naechsten Schritt. Dann rendert die Seite die Fluss-Chips — in derselben
	// flachen Chip-Reihe wie renderFlatOptions, nur MIT den Chip-IDs, damit der Klick dem
	// Server den Schluessel meldet. Darunter EINE dezente Zeile aus wipFlow: der sichtbare
	// Beleg, dass diese Position vom Server kommt und nicht geraten ist.
	/**
	 * Die Register-Frage in den Verlauf (Befund 05.12.2026). Sie ist eine Assistenten-Zeile,
	 * die der Host liest, also gehoert sie in `history` — sonst fehlt sie nach einem Neuladen.
	 * Sie traegt `flow: true`: fuer die Wiederherstellung zaehlt sie, fuer den Modell-Auftrag
	 * nicht (dort reisen nur echte Chat-Zuege, siehe wipHistoryForRequest).
	 * Eine wortgleiche Wiederholung direkt davor wird nicht doppelt gespeichert.
	 */
	function wipHistoryFlowFrage( text ) {
		var t = String( text == null ? '' : text ).replace( /\s+/g, ' ' ).trim();
		if ( ! t ) { return; }
		var letzte = history.length ? history[ history.length - 1 ] : null;
		if ( letzte && 'assistant' === letzte.role && String( letzte.content || '' ).replace( /\s+/g, ' ' ).trim() === t ) { return; }
		history.push( { role: 'assistant', content: t, flow: true } );
		wipSaveSession();
	}

	function renderFlowChips( ohneFrage ) {
		// EIN AKTIONSSCHRITT ZEICHNET SEIN PANEL, KEINE CHIP-REIHE (Tobias 05.12.2026).
		// Dieselbe Entscheidung wie in wipFlowShouldRender, damit kein Aufrufer daneben
		// eine zweite Reihe aufmacht.
		if ( ! wipFlowShouldRender( null, null, wipFlow, false ) ) { return false; }
		var block = wipFlowChipBlock( wipFlow );
		if ( ! block ) { return false; }
		// DIE FRAGE STEHT UEBER IHREN CHIPS (Tobias 2026-12-03). Beides kommt aus demselben
		// Register-Eintrag (`flow.offen[0]`); ohne Satz gaebe es hier gar keinen Block.
		// Sie sieht aus wie eine Antwort des Assistenten, weil sie eine Frage an den Host ist.
		// `ohneFrage` gilt NUR auf dem ersten Screen, wenn die Begruessung den Satz schon
		// traegt (wipFlowFirstQuestion): dann waere eine zweite Bubble die zweite Frage.
		if ( ! ohneFrage ) {
			// DIE FRAGE STEHT SCHON DA, WENN SIE DIE LETZTE BLASE IST (Befund 05.12.2026, nach
			// dem Neuladen gemessen): der wiederhergestellte Verlauf endet mit genau dieser
			// Frage, und der Fluss zeichnete sie ein zweites Mal darunter. Verglichen wird der
			// sichtbare Text, nicht die Quelle: Begruessung, wiederhergestellte Zeile und
			// Register-Frage sind derselbe Satz.
			var schonDa = false;
			try {
				var blasen = chatLog.querySelectorAll( '.wip-msg--assistant .wip-bubble' );
				if ( blasen.length ) {
					var letzteBlase = String( blasen[ blasen.length - 1 ].innerText || '' ).replace( /\s+/g, ' ' ).trim();
					schonDa = letzteBlase === String( block.frage || '' ).replace( /\s+/g, ' ' ).trim();
				}
			} catch ( e ) { /* ohne DOM bleibt es beim Zeichnen */ }
			if ( ! schonDa ) {
				var frageRow = addBubble( 'assistant', block.frage );
				if ( frageRow ) { frageRow.classList.add( 'wip-flow-frage' ); }
			}
			// DIE REGISTER-FRAGE GEHOERT IN DEN VERLAUF (Befund 05.12.2026, Bild 2): sie stand
			// sichtbar im Chat, wurde aber nie gespeichert. Nach F5 begann der Verlauf darum
			// mit der Antwort des Hosts, und die Frage davor fehlte.
			wipHistoryFlowFrage( block.frage );
		}
		var labels = [];
		var ids = [];
		for ( var i = 0; i < block.chips.length; i++ ) {
			labels.push( block.chips[ i ].label );
			ids.push( block.chips[ i ].id );
		}
		// Die Reihe bekommt eine eigene Marke: so ist im DOM pruefbar, dass JEDE
		// Register-Reihe ihre Frage direkt darueber hat (kein Chip ohne Frage).
		var row = renderFlatOptions( labels, ids );
		if ( row ) {
			row.classList.add( 'wip-optrow--flow' );
			// WELCHEM SCHRITT DIESE REIHE GEHOERT (2026-12-04): die Pruefwerkzeuge muessen
			// alte Reihen im Verlauf von der aktuellen unterscheiden koennen. Ohne die Marke
			// klickt ein Laeufer die Chips der vorigen Frage (gemessen im Erkunder).
			row.setAttribute( 'data-flow-step', String( ( wipFlow && wipFlow.jetzt ) || '' ) );
		}
		chatLog.scrollTop = chatLog.scrollHeight;
		// AUF DEM ERSTEN SCREEN STEHT DIE FRAGE GANZ DA (Tobias 2026-12-03, Phase 7): die
		// Chip-Reihe scrollte den Verlauf ans Ende, und auf dem Handy war die erste Zeile der
		// Frage oben abgeschnitten. Vor der ersten Antwort gibt es nichts Wichtigere als die
		// Frage — also steht der Verlauf am Ende oben, nicht unten. Die Schritt-Zeile bleibt
		// (Entscheidung von Tobias steht aus), sie sitzt unter den Chips.
		if ( ohneFrage && chatLog ) { chatLog.scrollTop = 0; }
		return true;
	}

	/**
	 * #E-081, zweite Haelfte — FRONTEND-PARITAET (Tobias 2026-09-13).
	 *
	 * Der Server hat einen Vorschlag fuer ein Feld, das der HOST selbst gesetzt hat, NICHT
	 * angewendet (sein Wortlaut gewinnt) — aber er schickt ihn als res.protected_suggest mit.
	 * Bis hierher kannte diese Seite das Feld gar nicht und der Vorschlag verschwand still.
	 * Jetzt dieselbe Ein-Klick-Rueckfrage wie im Backend-Agenten: "Ja, deine Formulierung nehmen"
	 * hebt den Schutz fuer genau dieses Feld auf und schreibt den Wert; "Nein" laesst alles, wie
	 * es ist. Beide Antworten sind still — kein Modell-Zug, keine Kosten: das ist eine
	 * Entscheidung ueber die Faktenleiste, kein neues Thema fuer den Chat.
	 */
	function renderProtectedSuggestion( sug ) {
		var old = chatLog.querySelector( '.wip-protected-suggest' );
		if ( old ) { old.remove(); }
		if ( ! sug || ! sug.key || ! sug.value ) { return; }
		// Der Feldname kommt aus der Faktenleiste selbst — dieselbe Beschriftung, die der Host
		// dort sieht, in seiner Sprache. Faellt sie aus, bleibt der Schluessel (nie leer).
		var label = '';
		var row = document.querySelector( '.wip-fact-row[data-fact="' + sug.key + '"]' );
		if ( row ) {
			var lbl = row.querySelector( '.wip-fact-key span[data-i18n]' );
			if ( lbl ) { label = String( lbl.textContent || '' ).trim(); }
		}
		if ( ! label ) { label = String( sug.key ); }
		var wrap = document.createElement( 'div' );
		// Bewusst .wip-ask: clearInlineChoices() raeumt genau .wip-optrow/.wip-ask weg — die
		// Rueckfrage verschwindet also mit der naechsten Antwort, statt stehen zu bleiben.
		wrap.className = 'wip-ask wip-protected-suggest';
		var lead = document.createElement( 'p' );
		lead.className = 'wip-ask-group-label';
		lead.textContent = ( i18n.protected_kept_lead || 'You wrote the %1$s yourself, so it stays. I would put it like this: %2$s' )
			.replace( '%1$s', label ).replace( '%2$s', String( sug.value ) );
		wrap.appendChild( lead );
		var optrow = document.createElement( 'div' );
		optrow.className = 'wip-optrow';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'wip-opt-btn';
		yes.textContent = i18n.protected_take_mine || 'Yes, use your wording';
		yes.addEventListener( 'click', function () {
			// Schutz fuer dieses eine Feld aufheben + Wert schreiben (wie das Backend:
			// delete wiFluidProtected[key] + wiFluidFacts[key] = value). Danach gelten fuer das
			// Feld wieder die normalen Regeln, und der Wert ueberlebt ein Neuladen.
			try { delete wipHumanSet[ sug.key ]; } catch ( e ) {}
			wipForceFactFromServer( sug.key, sug.value );
			wrap.remove();
			wipSaveSession();
		} );
		var no = document.createElement( 'button' );
		no.type = 'button';
		no.className = 'wip-opt-btn';
		no.textContent = i18n.protected_keep_host || 'No, keep mine';
		no.addEventListener( 'click', function () { wrap.remove(); } );
		optrow.appendChild( yes );
		optrow.appendChild( no );
		wrap.appendChild( optrow );
		wipChatInsert( wrap );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	// Sind schon fertige Texte da? Nur dann ist ein Neu-Erzeugen ueberhaupt ein Thema; vorher
	// erzeugt der normale Weg die Texte ohnehin aus den neuen Fakten.
	function wipHasGeneratedTexts() {
		if ( lastContent ) { return true; }
		if ( generatedByType && 'object' === typeof generatedByType ) {
			for ( var k in generatedByType ) {
				if ( Object.prototype.hasOwnProperty.call( generatedByType, k ) && generatedByType[ k ] ) { return true; }
			}
		}
		return false;
	}

	/**
	 * EIN-KLICK-ANGEBOT nach einer Fakten-Aenderung (Tobias 2026-09-13, Entscheidung 3).
	 *
	 * Der Server meldet (retext_offer.fields), welche text-praegenden Fakten dieser Zug geaendert
	 * hat — aber nur, wenn der Zug selbst nichts fragt. Hier wird daraus EINE sichtbare Frage:
	 * "Ja, neu erzeugen" laeuft ueber den bestehenden Erzeugungs-Weg (derselbe Text-Typ wie
	 * zuletzt, mit den neuen Fakten); "Jetzt nicht" laesst alles, wie es ist. Bewusst kein
	 * stilles Ueberschreiben (Tobias: ein feinjustierter Text darf nicht verloren gehen) und
	 * bewusst kein zweiter offener Punkt neben einer Frage des Assistenten.
	 */
	function renderRetextOffer( offer ) {
		var old = chatLog.querySelector( '.wip-retext-offer' );
		if ( old ) { old.remove(); }
		if ( ! offer || ! offer.fields || ! offer.fields.length ) { return; }
		if ( ! wipHasGeneratedTexts() ) { return; }
		var names = [];
		( offer.fields || [] ).forEach( function ( k ) {
			var row = document.querySelector( '.wip-fact-row[data-fact="' + k + '"]' );
			if ( ! row ) { return; }
			var lbl = row.querySelector( '.wip-fact-key span[data-i18n]' );
			if ( lbl && lbl.textContent ) { names.push( String( lbl.textContent ).trim() ); }
		} );
		var label = names.slice( 0, 3 ).join( ', ' );
		if ( ! label ) { label = String( offer.fields[ 0 ] ); }
		var wrap = document.createElement( 'div' );
		wrap.className = 'wip-ask wip-retext-offer';
		var lead = document.createElement( 'p' );
		lead.className = 'wip-ask-group-label';
		lead.textContent = ( i18n.retext_offer_lead || 'You changed %1$s. Should I rewrite your finished texts with it?' )
			.replace( '%1$s', label );
		wrap.appendChild( lead );
		var optrow = document.createElement( 'div' );
		optrow.className = 'wip-optrow';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'wip-opt-btn wip-opt-btn--primary';
		yes.textContent = i18n.retext_offer_yes || 'Yes, rewrite them';
		yes.addEventListener( 'click', function () {
			var t = lastGeneratedType || 'invites';
			if ( 'refine' === t || 'plan' === t ) { t = 'invites'; }
			typeInput.value = t;
			if ( inviteTypeInput && 'invites' !== t ) { inviteTypeInput.value = t; }
			wrap.remove();
			wipStartGenerate();
		} );
		var no = document.createElement( 'button' );
		no.type = 'button';
		no.className = 'wip-opt-btn';
		no.textContent = i18n.retext_offer_no || 'Not now';
		no.addEventListener( 'click', function () { wrap.remove(); } );
		optrow.appendChild( yes );
		optrow.appendChild( no );
		wrap.appendChild( optrow );
		wipChatInsert( wrap );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	// Sanitizes an already-server-sanitized {groups,submit} payload defensively on the client
	// too (same rule as the plugin's wiSanitizeAskGroups): at most one free-text option across
	// the whole ask, groups without options are dropped.
	function sanitizeAskGroups( groups ) {
		var out = [];
		var textUsed = false;
		( groups || [] ).forEach( function ( g ) {
			if ( ! g || ! g.id || ! ( g.options && g.options.length ) ) { return; }
			var multi = !! ( g.multi || 'checkbox' === g.type );
			var opts = [];
			g.options.forEach( function ( o ) {
				if ( ! o || ! o.id ) { return; }
				var isText = ( 'text' === o.input ) && ! textUsed;
				if ( isText ) { textUsed = true; }
				opts.push( { id: String( o.id ), label: o.label || o.id, input: isText ? 'text' : null, placeholder: o.placeholder || '' } );
			} );
			if ( ! opts.length ) { return; }
			out.push( { id: String( g.id ), label: g.label || g.id, multi: multi, options: opts } );
		} );
		return out;
	}

	/**
	 * Eine gebuendelte Frage zeichnen.
	 *
	 * Tobias 2026-08-05 (Befund 1): Die Frage nach dem Uebergabe-Link braucht GENAU dieses
	 * Bauteil — Frage, Optionen, gesperrt bis beantwortet — aber ihre Antwort darf NICHT zur KI
	 * gehen: sie steht fest, und das Modell hat die Zielinstallation nie gesehen (siehe WAS DORT
	 * STEHT, WEISST DU NICHT im Systemtext). Deshalb zwei optionale Parameter statt eines zweiten
	 * Bauteils daneben. Ohne sie verhaelt sich die Funktion wie bisher, Zeichen fuer Zeichen.
	 *
	 * @param {Object}   ask      { groups, submit } wie vom Server.
	 * @param {Function} onAnswer Optional: bekommt den fertigen Antworttext. Ohne: sendChat().
	 * @param {Element}  hostEl   Optional: wohin gezeichnet wird. Ohne: der Chat-Verlauf.
	 */
	function renderAsk( ask, onAnswer, hostEl ) {
		var groups = sanitizeAskGroups( ask && ask.groups );
		if ( ! groups.length ) { return; }
		var askHost = hostEl || chatLog;
		var wrap = document.createElement( 'div' );
		wrap.className = 'wip-ask';

		groups.forEach( function ( g, gi ) {
			var gEl = document.createElement( 'div' );
			gEl.className = 'wip-ask-group';
			var name = 'wip-ask-g' + gi;
			var labelEl = document.createElement( 'p' );
			labelEl.className = 'wip-ask-group-label';
			labelEl.textContent = g.label;
			gEl.appendChild( labelEl );
			var optWrap = document.createElement( 'div' );
			optWrap.className = 'wip-ask-options';
			optWrap.setAttribute( 'role', g.multi ? 'group' : 'radiogroup' );
			g.options.forEach( function ( o, oi ) {
				var optLabel = document.createElement( 'label' );
				optLabel.className = 'wip-ask-option';
				var inp = document.createElement( 'input' );
				inp.type = g.multi ? 'checkbox' : 'radio';
				inp.name = name;
				inp.value = o.id;
				var inputId = name + '-o' + oi;
				inp.id = inputId;
				optLabel.setAttribute( 'for', inputId );
				optLabel.appendChild( inp );
				var span = document.createElement( 'span' );
				span.textContent = o.label;
				optLabel.appendChild( span );
				optWrap.appendChild( optLabel );
				if ( o.input ) {
					var ta = document.createElement( 'input' );
					ta.type = 'text';
					ta.className = 'wip-ask-option-input';
					ta.setAttribute( 'data-for', inputId );
					ta.placeholder = o.placeholder || '';
					ta.disabled = true;
					ta.style.display = 'none';
					optWrap.appendChild( ta );
				}
			} );
			gEl.appendChild( optWrap );
			wrap.appendChild( gEl );
		} );

		var footer = document.createElement( 'p' );
		footer.className = 'wip-ask-footer';
		var submitBtn = document.createElement( 'button' );
		submitBtn.type = 'button';
		submitBtn.className = 'wip-ask-submit';
		submitBtn.disabled = true;
		submitBtn.textContent = ( ask && ask.submit ) || i18n.ask_continue || 'Continue';
		footer.appendChild( submitBtn );
		wrap.appendChild( footer );

		function textInputFor( inputEl ) {
			return wrap.querySelector( '.wip-ask-option-input[data-for="' + inputEl.id + '"]' );
		}
		function optionFor( g, id ) {
			var found = null;
			g.options.forEach( function ( o ) { if ( o.id === id ) { found = o; } } );
			return found;
		}
		function groupAnswered( gEl, g ) {
			var checked = gEl.querySelectorAll( 'input[type="radio"]:checked, input[type="checkbox"]:checked' );
			if ( ! checked.length ) { return false; }
			var ok = true;
			Array.prototype.forEach.call( checked, function ( inp ) {
				var opt = optionFor( g, inp.value );
				if ( opt && opt.input ) {
					var ta = textInputFor( inp );
					if ( ! ta || ! ( ta.value || '' ).replace( /^\s+|\s+$/g, '' ) ) { ok = false; }
				}
			} );
			return ok;
		}
		var groupEls = wrap.querySelectorAll( '.wip-ask-group' );
		function syncSubmit() {
			var complete = true;
			groupEls.forEach ? groupEls.forEach( check ) : Array.prototype.forEach.call( groupEls, check );
			function check( gEl, gi ) { if ( ! groupAnswered( gEl, groups[ gi ] ) ) { complete = false; } }
			submitBtn.disabled = ! complete;
		}
		Array.prototype.forEach.call( wrap.querySelectorAll( 'input[type="radio"], input[type="checkbox"]' ), function ( inp ) {
			inp.addEventListener( 'change', function () {
				var ta = textInputFor( inp );
				Array.prototype.forEach.call( wrap.querySelectorAll( '.wip-ask-option-input' ), function ( other ) {
					if ( other !== ta ) { other.style.display = 'none'; other.disabled = true; }
				} );
				if ( ta ) { ta.style.display = 'block'; ta.disabled = false; ta.focus(); }
				syncSubmit();
			} );
		} );
		Array.prototype.forEach.call( wrap.querySelectorAll( '.wip-ask-option-input' ), function ( ta ) {
			ta.addEventListener( 'input', syncSubmit );
		} );
		submitBtn.addEventListener( 'click', function () {
			if ( submitBtn.disabled ) { return; }
			var lines = [];
			Array.prototype.forEach.call( groupEls, function ( gEl, gi ) {
				var g = groups[ gi ];
				var checked = gEl.querySelectorAll( 'input:checked' );
				var labels = [];
				Array.prototype.forEach.call( checked, function ( inp ) {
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
			if ( onAnswer ) {
				// Oertlich beantwortet: keine Anfrage, keine Kosten, keine Erfindung. Die
				// Knopfreihe verschwindet, damit niemand zweimal antwortet.
				wrap.remove();
				onAnswer( lines.join( '\n' ) );
				return;
			}
			clearInlineChoices();
			sendChat( lines.join( '\n' ) );
		} );

		if ( askHost === chatLog ) { wipChatInsert( wrap ); }
		else { askHost.appendChild( wrap ); }
		if ( askHost === chatLog ) { chatLog.scrollTop = chatLog.scrollHeight; }
	}

	// BEIRAT-DHH R8 (Tobias 2026-07-30): the sidebar starts hidden (see wip-sidebar[hidden] in the
	// markup) and appears the moment the first real note lands — never a wall of ten empty rows.
	function wipRevealSidebar() {
		var sidebarEl = document.getElementById( 'wip_sidebar' );
		if ( sidebarEl && sidebarEl.hidden ) { sidebarEl.hidden = false; }
		wipSyncFactsToggle();
	}

	// Tobias 2026-08-30: unausgefuellte Fakten standardmaessig einklappen — die Leiste bleibt so
	// kurz, dass alles auf eine Seite passt. Der Umschalter klappt die uebrigen Felder auf und
	// macht die Leiste dabei scrollbar. Der Knopf erscheint nur, wenn es ueberhaupt versteckte
	// (noch leere) Zeilen gibt — ist alles gefuellt, gibt es nichts zu zeigen und kein Knopf.
	function wipSyncFactsToggle() {
		var sidebarEl = document.getElementById( 'wip_sidebar' );
		var toggle = document.getElementById( 'wip_facts_toggle' );
		if ( ! sidebarEl || ! toggle ) { return; }
		var rows = sidebarEl.querySelectorAll( '.wip-fact-row' );
		var hiddenCount = 0;
		rows.forEach( function ( row ) { if ( ! row.classList.contains( 'is-set' ) ) { hiddenCount++; } } );
		toggle.hidden = hiddenCount === 0;
		var expanded = sidebarEl.classList.contains( 'is-facts-expanded' );
		var key = expanded ? 'facts_hide_empty' : 'facts_show_all_v2';
		if ( i18n && Object.prototype.hasOwnProperty.call( i18n, key ) ) {
			toggle.setAttribute( 'data-i18n', key );
			toggle.innerHTML = i18n[ key ];
		}
	}
	function wipToggleFactsExpanded() {
		var sidebarEl = document.getElementById( 'wip_sidebar' );
		if ( ! sidebarEl ) { return; }
		sidebarEl.classList.toggle( 'is-facts-expanded' );
		wipSyncFactsToggle();
	}
	function wireFactsToggle() {
		var toggle = document.getElementById( 'wip_facts_toggle' );
		if ( toggle ) { toggle.addEventListener( 'click', wipToggleFactsExpanded ); }
	}

	// FAKTEN-DRAWER MOBIL (Tobias 2026-09-09, THEMA D Stufe 2): unterhalb 560px wird die Sidebar
	// per CSS zum Off-Canvas-Drawer von rechts (nicht mehr unter den Chat gestapelt). Der Toggle
	// in der Topbar oeffnet, das X im Head schliesst — rein manuell, wie im Backend
	// (.wi-agent-facts-panel: kein Auto-Oeffnen, sonst wuerde jede landende Notiz den Chat
	// verdecken). Auf Desktop/Tablet ist der Toggle via CSS display:none — die Klicks haengen
	// zwar, tun aber nur dort etwas, wo der Drawer existiert.
	function wipSetDrawer( open ) {
		var wrap = document.querySelector( '.wi-prompter-wrap' );
		if ( ! wrap ) { return; }
		wrap.classList.toggle( 'wip-drawer-open', !! open );
		var toggle = document.getElementById( 'wip_drawer_toggle' );
		if ( toggle ) { toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' ); }
		// FAKTEN-FAB (2026-09-09): beim Oeffnen des Drawers die Tastatur schliessen, falls der
		// Cursor im Eingabefeld steht — sonst bleibt die Tastatur ueber dem vollflaechigen
		// Drawer offen und verdeckt ihn.
		if ( open && document.activeElement && chatInput && document.activeElement === chatInput ) {
			try { chatInput.blur(); } catch ( eBlur ) {}
		}
	}
	function wipToggleDrawer() {
		var wrap = document.querySelector( '.wi-prompter-wrap' );
		wipSetDrawer( ! ( wrap && wrap.classList.contains( 'wip-drawer-open' ) ) );
	}
	function wireFactsDrawer() {
		var toggle = document.getElementById( 'wip_drawer_toggle' );
		if ( toggle ) { toggle.addEventListener( 'click', wipToggleDrawer ); }
		var close = document.getElementById( 'wip_drawer_close' );
		if ( close ) { close.addEventListener( 'click', function () { wipSetDrawer( false ); } ); }
	}

	// FORTSCHRITT-WAHRHEIT (THEMA-wi-prompter-fortschritt-ehrlich, 2026-09-08): Die Zeile unter
	// dem Eingabefeld zeigt NICHT mehr eine feste Feldrechnung (topic/audience/start_time raten
	// die echten Rueckfragen des Gespraechs nie — gemessen: sie blieb auf "2" stehen, waehrend
	// das Modell weiter Tiefengang, Zusatz- und Kaffee-Fragen stellte). Sie zeigt nur noch die
	// Zahl, die das Modell selbst je Zug ehrlich mitliefert (data.data.questions_left); fehlt
	// sie, versteckt sich die Zeile, statt zu raten.
	function updateCountdown() {
		var el = document.getElementById( 'wip_countdown' );
		if ( ! el ) { return; }
		var n = ( 'number' === typeof wipQuestionsLeft ) ? wipQuestionsLeft : null;
		if ( n !== null && n > 0 && ! lastContent ) {
			var line = ( i18n.countdown_line || '{n} more questions, then I will write your texts.' ).replace( '{n}', String( n ) );
			el.textContent = line;
			el.hidden = false;
			return;
		}
		// Keine Zahl vom Modell? Dann keine erfundene Zahl zeigen. Solange der Assistent aber
		// noch mitten im Fragen ist (funnelStage 'chatting', noch kein Text erzeugt), bleibt die
		// Zeile ehrlich OHNE Zaehler stehen — sie verspricht nur, was sicher passiert.
		if ( n === null && 'chatting' === funnelStage && ! lastContent && ! wipGenerating ) {
			el.textContent = i18n.countdown_gentle || 'Just a few more questions, then I will write your texts.';
			el.hidden = false;
			return;
		}
		el.hidden = true;
	}

	// Barometer (Tobias 2026-07-30): "ein Grund weiterzumachen mit den nervigen Fragen" — the model
	// judges tragfaehigkeit per turn (quality_stage/quality_next, see wi_prompter_ajax_chat() in the
	// PHP), this only renders what the server already decided; no client-side scoring logic, so the
	// four stages always mean whatever the prompt's criteria say (concrete moments, own words, a
	// read source, a known goal — never "how many fields are filled").
	var qualityStageOrder = [ 'grundgeruest', 'brauchbar', 'persoenlich', 'trifft' ];
	var lastQualityStage = null;
	var lastQualityNext = '';
	// Auftrag 3 (Tobias 2026-07-31): "Der Host kann selbst waehlen, und es wird automatisch
	// bewertet, bis er selbst waehlt." wipQualityManual flips to true the moment a stage is
	// clicked — from then on the server's own estimate keeps arriving (lastAutoQualityStage
	// below still tracks it quietly), but it no longer overwrites what the host chose, so the
	// display never contradicts him mid-conversation. "Zurueck zur Automatik" (wired further
	// down) reads lastAutoQualityStage back out, so returning does not need a fresh model turn.
	var wipQualityManual = false;
	var lastAutoQualityStage = null;
	var lastAutoQualityNext = '';

	// G6 (2026-09-08): liest den AKTUELLEN Status (Stufe .is-current) und schreibt ihn in den
	// kollabierten Badge. Eine Quelle, zwei Aufrufer: wipRenderQualityBarometer() (bei jeder
	// neuen Stufe) und applyUiStrings() (bei jedem Sprachwechsel, 2. Fix-Runde — sonst behielte
	// der Badge die alte Sprache bis zum naechsten Barometer-Render).
	function wipRefreshQualityBadge() {
		var curEl = document.getElementById( 'wip_quality_current' );
		if ( ! curEl ) { return; }
		var curStage = document.querySelector( '#wip_quality_stages .wip-quality-stage.is-current' );
		curEl.textContent = curStage ? ( curStage.textContent || '' ).trim() : '';
		curEl.hidden = ! curEl.textContent;
	}

	function wipRenderQualityBarometer( stage, nextHint ) {
		var wrap = document.getElementById( 'wip_quality' );
		if ( ! wrap || ! stage || qualityStageOrder.indexOf( stage ) === -1 ) { return; }
		lastQualityStage = stage;
		lastQualityNext = nextHint || '';
		wrap.hidden = false;
		var reachedIndex = qualityStageOrder.indexOf( stage );
		document.querySelectorAll( '#wip_quality_stages .wip-quality-stage' ).forEach( function ( el ) {
			var idx = qualityStageOrder.indexOf( el.getAttribute( 'data-stage' ) );
			el.classList.toggle( 'is-reached', idx <= reachedIndex );
			el.classList.toggle( 'is-current', idx === reachedIndex );
		} );
		// G6 (2026-09-08, Diktat Tobias): der AKTUELLE Status steht im kollabierten Badge.
		wipRefreshQualityBadge();
		var nextEl = document.getElementById( 'wip_quality_next' );
		if ( nextEl ) { nextEl.textContent = nextHint || ''; nextEl.style.display = nextHint ? 'block' : 'none'; }
		var modeEl = document.getElementById( 'wip_quality_mode' );
		if ( modeEl ) { modeEl.hidden = ! wipQualityManual; }
		var autoBtn = document.getElementById( 'wip_quality_auto_btn' );
		if ( autoBtn ) { autoBtn.hidden = ! wipQualityManual; }
		// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05): die Avatar-Karte faerbt sich mit GENAU DIESER
		// Stufe. Kein zweiter Fortschrittsbegriff — eine Quelle, zwei Anzeigen. Bewusst hier und
		// nicht in wipAvatarRender(): die Stufe aendert sich auch dann, wenn kein Fakt dazukam.
		var av = document.getElementById( 'wip_avatar' );
		if ( av ) { av.setAttribute( 'data-stage', stage ); }
	}

	// Called with the SERVER's own estimate, once per turn (see sendChat() below). Keeps
	// tracking the real value even while a manual pick is in effect, but only actually changes
	// what is on screen when nobody has overridden it.
	function updateQualityBarometer( stage, nextHint, noRise ) {
		if ( ! stage || qualityStageOrder.indexOf( stage ) === -1 ) { return; }
		// E-064 (gemessen 2026-08-05, Sitzung c4e96f0a): waehrend der Gastgeber viermal
		// dieselbe Nachricht schickte und viermal nichts bekam, STIEG das Barometer von
		// 'grundgeruest' auf 'brauchbar'. Es belohnte ihn dafuer, dass er feststeckt.
		// Eine Wiederholung bringt kein neues Material — also darf die Stufe nicht steigen.
		// Fallen darf sie ohnehin nicht (Deckel direkt darunter, E-044); zusammen halten die
		// beiden Klemmen die Stufe bei einer Wiederholung schlicht still. Der Deckel gilt nur
		// fuer die AUTOMATIK — eine Stufe, die der Gastgeber selbst anklickt, bleibt unberuehrt.
		if ( noRise && lastAutoQualityStage && qualityStageOrder.indexOf( stage ) > qualityStageOrder.indexOf( lastAutoQualityStage ) ) {
			stage = lastAutoQualityStage;
			nextHint = lastAutoQualityNext;
		}
		// E-044 (gemessen 2026-08-04, Sitzung 0ccaf263): der Balken fiel von "brauchbar" zurueck auf
		// "grundgeruest", NACHDEM der Gastgeber sein persoenliches Ziel erzaehlt hatte. Das Modell
		// schaetzt die Stufe bei jedem Zug neu und soll das ausdruecklich nicht an gefuellten Feldern
		// festmachen — also schwankt sie.
		// #J8 (Tobias B, 2026-08-30): der Fall-Deckel ist entfernt — das Barometer darf fallen, wenn
		// der Gastgeber seine eigenen Worte durch Duenneres ersetzt. Das ist das ehrliche Signal,
		// und es entspricht der Plugin-Fassung (4.18.51), wo derselbe Balken bewusst ohne die Klemme
		// gebaut wurde. Beide Oberflaechen verhalten sich damit gleich. Die noRise-Klemme oben
		// (eine Wiederholung bringt kein neues Material und darf nicht steigen) bleibt unberuehrt;
		// und eine Stufe, die der Gastgeber selbst anklickt, wird weiterhin nie ueberschrieben.
		lastAutoQualityStage = stage;
		lastAutoQualityNext = nextHint || '';
		if ( wipQualityManual ) { return; }
		wipRenderQualityBarometer( stage, nextHint );
	}

	// A tap or Enter/Space on a stage: the host's own judgment, stands until "Zurueck zur
	// Automatik" or "Neu anfangen". No new hint text is invented for the position he picked —
	// the old one was reasoning for a DIFFERENT (automatic) stage, so it is cleared instead of
	// silently staying attached to a stage it no longer describes.
	document.querySelectorAll( '#wip_quality_stages .wip-quality-stage' ).forEach( function ( el ) {
		function pick() {
			wipQualityManual = true;
			wipRenderQualityBarometer( el.getAttribute( 'data-stage' ), '' );
			wipSaveSession();
		}
		el.addEventListener( 'click', pick );
		el.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) { e.preventDefault(); pick(); }
		} );
	} );

	var qualityAutoBtn = document.getElementById( 'wip_quality_auto_btn' );
	if ( qualityAutoBtn ) {
		qualityAutoBtn.addEventListener( 'click', function () {
			wipQualityManual = false;
			if ( lastAutoQualityStage ) {
				wipRenderQualityBarometer( lastAutoQualityStage, lastAutoQualityNext );
			} else {
				var modeEl = document.getElementById( 'wip_quality_mode' );
				if ( modeEl ) { modeEl.hidden = true; }
				qualityAutoBtn.hidden = true;
			}
			wipSaveSession();
		} );
	}

	// Tobias 2026-08-31: der Beschreibungstext + Modus-Hinweis + "Zurueck zur Automatik" liegen
	// hinter dem Info-Icon (#wip_quality_help). Klick/Enter/Space klappt den Detail-Block auf.
	var qualityHelpEl = document.getElementById( 'wip_quality_help' );
	var qualityDetailEl = document.getElementById( 'wip_quality_detail' );
	function wipToggleQualityDetail() {
		if ( ! qualityHelpEl || ! qualityDetailEl ) { return; }
		var show = qualityDetailEl.hidden;
		qualityDetailEl.hidden = ! show;
		qualityHelpEl.setAttribute( 'aria-expanded', show ? 'true' : 'false' );
	}
	if ( qualityHelpEl ) {
		qualityHelpEl.addEventListener( 'click', wipToggleQualityDetail );
		qualityHelpEl.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) { e.preventDefault(); wipToggleQualityDetail(); }
		} );
	}

	// MERGE-ZIELBILD Pkt. 3 (2026-09-09): die Sidebar-Akkordeons (Barometer + Avatar) oeffnen
	// zuverlaessig per KLICK UND Hover. Die CSS-Hover-Variante allein versagte auf Touch/
	// kleinen Schirmen (kein Hover). Hier: ein Klick auf die kollabierte Einzeile klappt sie
	// auf (Klasse .is-open), ein weiterer Klick klappt sie zu. Auf interaktive Innen-Elemente
	// (Stufe, Hilfe, "Das reicht mir") reagiert der Toggle NICHT — die behalten ihren Klick.
	var wipQualityEl = document.getElementById( 'wip_quality' );
	if ( wipQualityEl ) {
		wipQualityEl.addEventListener( 'click', function ( e ) {
			if ( e.target.closest( '.wip-quality-stage, .wip-quality-help, .wip-quality-enough, .wip-quality-auto-btn' ) ) { return; }
			wipQualityEl.classList.toggle( 'is-open' );
		} );
	}

	// =========================================================================================
	// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05) — DIE AVATAR-KARTE.
	//
	// Sie zeigt den EINEN Menschen, fuer den geschrieben wird. Zwei Dinge sind daran wichtig:
	//
	// 1. SIE ERFINDET KEINEN ZWEITEN FORTSCHRITTSBEGRIFF. Die Faerbung haengt woertlich am
	//    Barometer-Stand, den es schon gibt (qualityStageOrder oben) — gesetzt in EINER Zeile
	//    in wipRenderQualityBarometer(). Ein zweiter Begriff von "wie weit sind wir" wuerde dem
	//    ersten frueher oder spaeter widersprechen, und niemand koennte sehen, welcher luegt.
	// 2. KEINE BIBLIOTHEK, KEINE KOLLISIONS-RECHNUNG. Die Wortwolke ist eine <ul> mit
	//    umgebrochenen <li> in drei Groessen. Echter Text, damit ein Vorleseprogramm sie lesen
	//    kann; die Groesse ist Zier, keine Bedeutung.
	// =========================================================================================
	var avatarCard = document.getElementById( 'wip_avatar' );

	// MERGE-ZIELBILD Pkt. 3 (2026-09-09): die Avatar-Karte oeffnet zuverlaessig per KLICK UND
	// Hover (CSS-Hover allein versagte auf Touch). Klick auf die kollabierte Zeile klappt sie
	// auf (Klasse .is-open), weiterer Klick klappt sie zu. Der Avatar traegt bereits
	// tabindex="0" (G4), damit er per Tastatur fokussierbar ist — :focus oeffnet ihn ebenfalls.
	if ( avatarCard ) {
		avatarCard.addEventListener( 'click', function () {
			avatarCard.classList.toggle( 'is-open' );
		} );
	}

	// Hoechstens drei Sinnbilder, FEST im Code zugeordnet — nie vom Modell geliefert. Ein Emoji,
	// das die KI aussucht, ist ein Emoji, fuer das niemand geradesteht.
	var wipAvatarEmojiMap = [
		// 'earn' steht hier bewusst NICHT: es steckt in 'learn', und auf einer Webinar-Seite
		// kommt 'learn' staendig vor — das Geld-Sinnbild waere fast immer faelschlich an.
		{ icon: '💰', words: [ 'geld', 'umsatz', 'einkommen', 'verdien', 'money', 'revenue', 'income', 'salary' ] },
		{ icon: '⏳', words: [ 'zeit', 'endlich', 'schneller', 'time', 'finally', 'faster' ] },
		{ icon: '👀', words: [ 'sichtbar', 'ernst genommen', 'gehört', 'gehoert', 'visible', 'taken seriously', 'heard' ] }
	];

	// Aus einem Satz die Kernwoerter ziehen: keine ganzen Saetze in der Wolke, sonst ist es
	// keine Wolke, sondern der Absatz noch einmal. Fuellwoerter fliegen raus, kurze Woerter auch.
	var wipAvatarStop = [ 'und', 'oder', 'aber', 'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einen', 'einem', 'einer', 'eines', 'ist', 'sind', 'war', 'waren', 'hat', 'habe', 'haben', 'wird', 'werden', 'nicht', 'noch', 'schon', 'auch', 'sich', 'sie', 'ihr', 'ihre', 'ihren', 'ihm', 'ihn', 'mit', 'ohne', 'von', 'vom', 'für', 'fuer', 'auf', 'aus', 'bei', 'nach', 'über', 'ueber', 'unter', 'vor', 'zum', 'zur', 'wenn', 'dass', 'weil', 'sein', 'seine', 'man', 'sehr', 'mehr', 'dann', 'als', 'wie', 'was', 'wer', 'wo', 'the', 'and', 'but', 'for', 'with', 'that', 'this', 'their', 'they', 'them', 'from', 'have', 'has', 'was', 'were', 'not', 'you', 'your', 'are', 'want', 'wants' ];

	function wipAvatarWords( text ) {
		var out = [];
		var seen = {};
		String( text || '' )
			.split( /[^0-9a-zA-ZäöüßÄÖÜáàâéèêíìîóòôúùûñç]+/ )
			.forEach( function ( w ) {
				if ( w.length < 5 ) { return; }
				// Verglichen wird klein, ANGEZEIGT wird die eigene Schreibweise des Gastgebers:
				// ein deutsches Substantiv in Kleinschreibung sieht aus wie ein Tippfehler, und
				// es sind seine Worte, nicht unsere.
				var key = w.toLowerCase();
				if ( wipAvatarStop.indexOf( key ) !== -1 ) { return; }
				if ( seen[ key ] ) { return; }
				seen[ key ] = true;
				out.push( w );
			} );
		return out;
	}

	/**
	 * Karte neu zeichnen. Ruhig aufrufbar, so oft man will — sie liest nur facts.
	 */
	// PRUEFER-BEFUND 3 (2026-08-05): liefert das Modell eines dieser Felder als Liste, macht
	// wi_agent_chat_merge_facts() daraus die Zeichenkette "Array" (kein Array-Zweig fuer diese
	// Felder, siehe der Kasten in wi_prompter_facts_to_text()). "Array" hat fuenf Zeichen und
	// rutscht damit durch den Laengenfilter der Wortwolke — es stuende sichtbar in der Karte.
	// Hier als leer behandelt: lieber eine Karte ohne Wolke als eine mit einem Maschinenwort.
	function wipNoArray( v ) {
		var s = String( v || '' ).trim();
		return ( 'Array' === s ) ? '' : s;
	}

	function wipAvatarRender() {
		if ( ! avatarCard ) { return; }
		var avatar = wipNoArray( facts.avatar );
		var audience = wipNoArray( facts.audience );
		// Kein leerer Rahmen: die Karte erscheint erst, wenn es wirklich jemanden zu zeigen gibt.
		if ( ! avatar && ! audience ) {
			avatarCard.classList.remove( 'is-on' );
			return;
		}
		avatarCard.classList.add( 'is-on' );

		var sourceEl = document.getElementById( 'wip_avatar_source' );
		if ( sourceEl ) {
			var src = String( facts.avatar_source || '' ).toLowerCase();
			var label = '';
			if ( avatar && 'echter kunde' === src ) {
				label = i18n.avatar_real || '';
			} else if ( avatar ) {
				label = i18n.avatar_invented || '';
			}
			sourceEl.textContent = label;
			sourceEl.hidden = ! label;
		}

		var wordsEl = document.getElementById( 'wip_avatar_words' );
		if ( ! wordsEl ) { return; }
		// Quelle der Woerter: der Avatar selbst und die vom Gastgeber BESTAETIGTEN Fragen seiner
		// Zielgruppe. Nichts anderes — die Wolke soll zeigen, was diesen einen Menschen umtreibt,
		// nicht was sonst noch in den Fakten steht.
		var source = ( avatar || audience ) + ' ' + wipNoArray( facts.audience_questions );
		var words = wipAvatarWords( source ).slice( 0, 14 );
		var sizes = [ 'is-l', 'is-m', 'is-m', 'is-s' ];
		wordsEl.textContent = '';
		words.forEach( function ( w, i ) {
			var li = document.createElement( 'li' );
			li.className = sizes[ i % sizes.length ];
			li.textContent = w;
			wordsEl.appendChild( li );
		} );
		// Hoechstens drei, und nur wenn das Wort wirklich vorkommt.
		var lower = source.toLowerCase();
		var placed = 0;
		wipAvatarEmojiMap.forEach( function ( entry ) {
			if ( placed >= 3 ) { return; }
			var hit = entry.words.some( function ( w ) { return lower.indexOf( w ) !== -1; } );
			if ( ! hit ) { return; }
			placed++;
			var li = document.createElement( 'li' );
			li.className = 'is-emoji';
			li.textContent = entry.icon;
			wordsEl.appendChild( li );
		} );
		wordsEl.hidden = ! wordsEl.children.length;
	}

	// =========================================================================================
	// Die echten Fragen der Zielgruppe — EINMAL pro Sitzung, still im Hintergrund.
	//
	// Bewusst OHNE await im Chat-Pfad: der Gastgeber soll nicht auf eine Recherche warten, die
	// er nicht bestellt hat. Faellt sie aus, faellt sie lautlos aus — der Systemtext sagt dann
	// ausdruecklich nichts darueber und fragt stattdessen normal (DIE FRAGEN DER ZIELGRUPPE).
	// Das Ergebnis wird nur zwischengelegt; benutzt wird es im naechsten Zug, wenn der
	// Gastgeber die Fragen einzeln abhakt.
	// =========================================================================================
	var wipAudienceQuestionsDone = false;
	var wipAudienceQuestionsFound = [];

	/**
	 * Merkzeichen setzen UND sofort sichern — aber nur dieses eine Feld.
	 *
	 * PRUEFER-BEFUND 2, zweite Haelfte: wipRestoreSession() ruft am Ende KEIN wipSaveSession().
	 * Feuert die Recherche also waehrend einer Wiederherstellung, stuende das Merkzeichen bis
	 * zum naechsten Gespraechszug nur im Arbeitsspeicher — und ein zweites Neuladen davor
	 * loeste erneut eine bezahlte Anfrage aus, also genau den Fehler noch einmal.
	 *
	 * Ein voller wipSaveSession() waere hier das falsche Werkzeug und richtete Schaden an:
	 * mitten in der Wiederherstellung sind Chips, Entwurf, erzeugte Texte, Barometer und Gold
	 * noch nicht zurueckgesetzt — ein Abzug in diesem Moment wuerde sie mit Leerwerten
	 * ueberschreiben und dem Gastgeber seine Arbeit nehmen. Darum wird der gespeicherte Stand
	 * gelesen, ein Feld geaendert und zurueckgeschrieben.
	 */
	function wipMarkAudienceQuestionsDone() {
		wipAudienceQuestionsDone = true;
		try {
			var raw = localStorage.getItem( WIP_STORAGE_KEY );
			if ( ! raw ) { return; }
			var saved = JSON.parse( raw );
			if ( ! saved || 'object' !== typeof saved ) { return; }
			saved.audienceQuestionsDone = true;
			localStorage.setItem( WIP_STORAGE_KEY, JSON.stringify( saved ) );
		} catch ( e ) {
			// Privater Modus / Speicher voll: still scheitern, wie ueberall sonst in dieser Datei.
			// Schlimmster Fall ist eine zweite Recherche, kein kaputtes Gespraech.
		}
	}

	function wipMaybeFetchAudienceQuestions() {
		if ( wipAudienceQuestionsDone ) { return; }
		// wipNoArray auch hier: auf ein verunglücktes "Array" hin eine bezahlte Recherche zu
		// starten waere Geld fuer ein Maschinenwort (PRUEFER-BEFUND 3).
		if ( ! wipNoArray( facts.avatar ) ) { return; }
		// Ein wiederhergestelltes Gespraech, in dem die Fragen schon abgehakt sind, braucht keine
		// zweite Recherche — sie waere eine bezahlte Anfrage auf eine beantwortete Frage.
		if ( wipNoArray( facts.audience_questions ) ) { wipMarkAudienceQuestionsDone(); return; }
		// Ohne Haekchen antwortet der Endpunkt ohnehin mit 'consent_required' (gleiche Regel wie
		// beim Chat). Das Merkzeichen bleibt dann bewusst UNGESETZT, damit der Versuch nach dem
		// Haekchen noch einmal laeuft, statt still fuer immer zu unterbleiben.
		if ( consentBox && ! consentBox.checked ) { return; }
		wipMarkAudienceQuestionsDone();
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_audience_questions' );
		payload.append( 'nonce', nonce );
		payload.append( 'facts', JSON.stringify( facts ) );
		payload.append( 'learn_consent', '1' );
		wipAppendTestMarker( payload );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			if ( ! data || ! data.success || ! data.data || ! data.data.questions ) { return; }
			wipAudienceQuestionsFound = data.data.questions;
		} ).catch( function () {
			// Kein Fehlertext, kein Hinweis: ein Ausfall hier darf im Gespraech nichts aendern.
		} );
	}

	// P2 v4.0 (Pruefer-Befund 2026-08-04): "Europe/Berlin" ist eine Maschinen-Kennung, kein Satz,
	// den ein Mensch sagt — und der Zusatz-Prompt verbietet auf dieser Seite ausdruecklich genau
	// solche Fachwoerter. Angezeigt wird deshalb der Klartext-Teil ("Berlin", "New York"), waehrend
	// facts.start_timezone die echte Kennung behaelt: die fertigen Texte und der spaetere
	// Webinar-Termin rechnen damit, ein umbenannter Wert waere dort falsch.
	// VV-LOK (2026-09-08, Formatquelle = Kampagnensprache facts.language): auch Datum, Uhrzeit,
	// Dauer und Sprache werden lokalisiert — derselbe Weg wie im Backend-Panel (wiFactDisplayValue
	// in wi-agent-admin.js), nur mit der display-Map aus wi-prompter.php (wi_prompter_fact_display_map).
	function wipFactLocale() {
		var l = ( facts && facts.language ) ? String( facts.language ) : '';
		var region = { de: 'de-DE', en: 'en-US', es: 'es-ES', fr: 'fr-FR', it: 'it-IT', nl: 'nl-NL', zh: 'zh-CN', pt: 'pt-PT', ja: 'ja-JP', ru: 'ru-RU' };
		return region[ l ] || l || 'en';
	}
	function wipFactDisplayValue( key, val ) {
		var s = String( val || '' );
		var tag = factDisplay[ key ] || 'text';
		// EIN SATZ IST KEINE ADRESSE (Tobias 2026-10-07, live gesehen: in der Zeile "Ein Text
		// von dir" stand "http://IchzeigeMenschen,wiesieParasitennatürlichlo..." — ein ganzer
		// Satz, vom Modell als Adresse verpackt). Eine Adresse hat einen Punkt in der Domain;
		// fehlt er, ist es Prosa und wird als solche gezeigt — nie als anklickbarer Link.
		if ( 'url' === tag && ! /^https?:\/\/[^\s\/]+\.[^\s\/.]{2,}/i.test( s ) ) {
			return s.replace( /^https?:\/\//i, '' );
		}
		// EINE KODIERTE ADRESSE WIRD ENTSCHLUESSELT (Tobias 2026-10-06, im Live-Screenshot
		// gesehen: "http%3A%2F%2F...%2520..." — doppelt kodiert, weil der Wert als Nachricht
		// durch zwei Kodierungen lief). Eine Adresse ist zum Anklicken und Lesen da, nicht zum
		// Entschluesseln. Nur bei Adress-Feldern, nur wenn es wirklich kodiert aussieht, und
		// hoechstens zwei Runden — ein echter '%' im Pfad bleibt sonst nicht stehen.
		if ( 'url' === tag && /%[0-9A-Fa-f]{2}/.test( s ) ) {
			var vorher = '';
			var runden = 0;
			while ( s !== vorher && runden < 3 ) {
				vorher = s;
				try { s = decodeURIComponent( s ); } catch ( e ) { break; }
				runden++;
			}
		}
		// Zeit/Zeitzone bleiben die altbewaehrten Klartext-Regeln; der Rest folgt dem display-Tag.
		if ( 'timezone_iana' === tag && s.indexOf( '/' ) !== -1 && s.indexOf( '(' ) === -1 ) {
			var parts = s.split( '/' );
			return parts[ parts.length - 1 ].split( '_' ).join( ' ' );
		}
		if ( 'iso_date' === tag && /^\d{4}-\d{2}-\d{2}$/.test( s ) ) {
			var dp = s.split( '-' ).map( Number );
			var dd = new Date( dp[ 0 ], dp[ 1 ] - 1, dp[ 2 ], 12, 0, 0 );
			if ( ! isNaN( dd.getTime() ) ) {
				try { return new Intl.DateTimeFormat( wipFactLocale(), { dateStyle: 'long' } ).format( dd ); } catch ( e ) {}
			}
		}
		if ( 'time_hhmm' === tag && /^\d{1,2}:\d{2}(:\d{2})?$/.test( s ) ) {
			var tm = s.split( ':' );
			var tt = new Date( 1970, 0, 1, Number( tm[ 0 ] ), Number( tm[ 1 ] ) || 0, Number( tm[ 2 ] ) || 0 );
			if ( ! isNaN( tt.getTime() ) ) {
				try { return new Intl.DateTimeFormat( wipFactLocale(), { hour: '2-digit', minute: '2-digit' } ).format( tt ); } catch ( e ) {}
			}
		}
		if ( 'duration_minutes' === tag && /^\d+$/.test( s ) ) {
			var units = i18n.durationUnit || {};
			var lang  = ( facts && facts.language ) ? String( facts.language ) : '';
			return s + ' ' + ( ( units[ lang ] != null ) ? units[ lang ] : ( units.en || '' ) );
		}
		// EIN ROHER SCHLUESSEL IST KEINE ANZEIGE (Tobias 2026-12-02, live gemessen: in der
		// Zeile "Wenn du auf Knopfdruck erreichst" stand "list"). Die Registry kennt die Worte.
		if ( 'enum' === tag && factValues[ key ] && factValues[ key ][ s ] != null ) {
			return String( factValues[ key ][ s ] );
		}
		if ( 'language_code' === tag && /^[a-z]{2,3}([-_][A-Za-z]{2,4})?$/.test( s ) ) {
			try {
				return new Intl.DisplayNames( [ wipFactLocale() ], { type: 'language' } ).of( s.replace( /_/, '-' ) );
			} catch ( e ) {}
			var lnames = i18n.languageNames || {};
			if ( lnames[ s ] != null ) { return lnames[ s ]; }
		}
		return s;
	}

	/**
	 * Die im Gespraech genannte Zieladresse in die beiden Adressfelder unten uebernehmen.
	 *
	 * Beide Felder bleiben unangetastet, sobald etwas darin steht — der Mensch gewinnt, dieselbe
	 * Regel wie bei den Fakten. Auf #wip_domain wird zusaetzlich ein 'input'-Ereignis ausgeloest,
	 * weil daran die Pruefung und die Beschriftung des Abschluss-Knopfes haengen (sync() in
	 * wireCongratsLink) — ohne das stuende die Adresse da und der Knopf wuesste nichts davon.
	 *
	 * @param {string} val Adresse aus facts.target_url.
	 */
	function wipPrefillDomainFields( val ) {
		val = ( val || '' ).trim();
		if ( ! val ) { return; }
		var d1 = document.getElementById( 'wip_domain' );
		var d2 = document.getElementById( 'wip_handoff_domain' );
		if ( d1 && ! ( d1.value || '' ).trim() ) {
			d1.value = val;
			try { d1.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } catch ( e ) {}
		}
		if ( d2 && ! ( d2.value || '' ).trim() ) { d2.value = val; }
	}

	/**
	 * Einen Wert setzen, den der SERVER entschieden hat — auch wenn er leer ist.
	 *
	 * Gebraucht fuer genau einen Fall (Tobias 2026-08-05, Befund 2, im Browser gemessen): der
	 * Gastgeber tippt "sdfsdfa" als Termin, der Server erkennt, dass das kein Termin ist, und
	 * schickt den vorherigen Wert zurueck. updateFacts() ueberspringt leere Werte — richtig fuer
	 * "das Modell hat dazu nichts gesagt", falsch fuer diesen Fall. Ohne diese Funktion stand
	 * "sdfsdfa" mit gruenem Haken in der Leiste, obwohl es in den Fakten nicht mehr drin war:
	 * zwei Wahrheiten, und die sichtbare war die falsche.
	 *
	 * Bewusst ENG: nur fuer die Felder, die der Stift in DIESEM Zug angefasst hat.
	 *
	 * @param {string} key Feldname.
	 * @param {string} val Wert vom Server (darf leer sein).
	 */
	function wipForceFactFromServer( key, val ) {
		val = ( val == null ) ? '' : String( val ).trim();
		if ( facts[ key ] === val ) { return; }
		facts[ key ] = val;
		var row = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
		if ( ! row ) { return; }
		var chk = row.querySelector( '.wip-fact-check' );
		var valEl2 = row.querySelector( '.wip-fact-val' );
		row.classList.toggle( 'is-set', !! val );
		if ( chk ) { chk.textContent = val ? '✓' : '○'; }
		if ( valEl2 ) { valEl2.textContent = val ? wipFactDisplayValue( key, val ) : '—'; }
	}

	// Zuletzt gezeichnete Liste als Signatur (label+done, normalisiert): updateFacts() vergleicht
	// damit und zeichnet NUR bei echter Aenderung neu — der Server spiegelt die Liste oft
	// unveraendert in jedem Zug, ein Re-Render waere dann reine Arbeit ohne sichtbare Folge
	// (Fund 4, Tobias 2026-09-11). wipTasksRender() setzt die Signatur mit, damit auch der
	// Schritt-zurueck-Weg (wipApplyFactsSnapshot) sie fortschreibt.
	var wipTasksSig = null;
	// Re-Entry-Sperre gegen die Doppelklick-Kaskade (Prüfer-Befund B3).
	var wipTasksClickLock = false;

	// ECHTE Bool-Auswertung (Prüfer-Befund B6, Tobias 2026-09-11): ein String "false" ist in JS
	// truthy — !! "false" waere true und liesse einen offenen Posten vorzeitig verschwinden.
	// Nur echte Wahrheit zaehlt: true, 1, "1", "true", "yes", "on".
	function wipTaskBool( v ) {
		if ( true === v ) { return true; }
		if ( false === v || v == null ) { return false; }
		if ( 'number' === typeof v ) { return 1 === v; }
		if ( 'string' === typeof v ) {
			var s = v.trim().toLowerCase();
			return s === 'true' || s === '1' || s === 'yes' || s === 'on';
		}
		return false;
	}
	// STABILE KENNUNG eines Postens (Prüfer-Befund B2/B3): key > as_id > Label. Der Haken und
	// der Merge arbeiten damit statt mit dem Listen-Index — ein getickter Posten bleibt getickt,
	// auch wenn das Modell dieselbe Liste erneut schickt.
	function wipTaskIdentity( t ) {
		if ( 'string' === typeof t ) {
			var str = t.trim();
			return str ? 'l:' + str.toLowerCase() : '';
		}
		if ( ! t || 'object' !== typeof t ) { return ''; }
		if ( t.key ) { return 'k:' + String( t.key ).toLowerCase(); }
		var asId = parseInt( t.as_id || t.asId, 10 );
		if ( asId > 0 ) { return 'a:' + asId; }
		var lbl = ( 'string' === typeof t.label ) ? t.label : '';
		return lbl ? 'l:' + lbl.trim().toLowerCase() : '';
	}
	// Die Rohliste als Array — auch wenn sie als {items:[…]} ankommt (Prüfer-Befund B4).
	function wipTasksArrayOf( raw ) {
		if ( raw && ! Array.isArray( raw ) && Array.isArray( raw.items ) ) { return raw.items.slice(); }
		return Array.isArray( raw ) ? raw.slice() : [];
	}
	// MERGE GEGEN DEN EIGENEN STAND (Prüfer-Befund B2): der Modell-Patch ERSETZT die Liste.
	// Ein lokal fertig+bestätigter Posten darf dabei nicht zurueckkommen. Er wird anhand der
	// stabilen Kennung wieder eingesetzt (bleibt damit versteckt) — auch wenn das Modell ihn
	// erneut als offen sendet.
	function wipTasksMergeLocal( incoming, local ) {
		var inc = wipTasksArrayOf( incoming );
		var loc = wipTasksArrayOf( local );
		var confirmed = {};
		loc.forEach( function ( t ) {
			if ( ! t || 'object' !== typeof t ) { return; }
			if ( wipTaskBool( t.done ) && wipTaskBool( t.confirmed ) ) {
				var k = wipTaskIdentity( t );
				if ( k ) { confirmed[ k ] = t; }
			}
		} );
		var out = [];
		var used = {};
		inc.forEach( function ( t ) {
			var k = wipTaskIdentity( t );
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

	// Rohliste -> saubere {label, done, confirmed, key, src}-Posten. Dieselbe Normalisierung fuer
	// das Rendern UND fuer den Signatur-Vergleich, damit beide nie auseinanderlaufen. 'key' ist
	// die stabile Kennung fuer den Haken, 'src' bleibt der Index im ECHTEN facts.tasks-Array.
	// TASK-LIST EXTENSION (Tobias 2026-09-11): fertig UND bestaetigt wird gar nicht mehr gezeigt.
	function wipTasksNormalized( raw ) {
		var arr = wipTasksArrayOf( raw );
		var items = [];
		for ( var i = 0; i < arr.length; i++ ) {
			var t = arr[ i ];
			if ( typeof t === 'string' ) { t = { label: t }; }
			if ( ! t || typeof t.label !== 'string' || ! t.label.trim() ) { continue; }
			var tDone = wipTaskBool( t.done );
			var tConf = wipTaskBool( t.confirmed );
			if ( tDone && tConf ) { continue; }
			items.push( { label: t.label.trim(), done: tDone, confirmed: tConf, key: wipTaskIdentity( t ), src: i } );
		}
		return items;
	}

	/**
	 * AUFGABENLISTE (Tobias 2026-09-11) — den Abschnitt "Aufgaben" in der Fakten-Spalte zeichnen.
	 *
	 * Dieselbe Quelle wie die Backend-Seitenleiste: facts.tasks (inc/wi-agent-facts.php), eine
	 * Liste {label, done, confirmed, as_id}. Der Assistent fuehrt sie und arbeitet sie nacheinander
	 * ab. Der Haken ist ANKLICKBAR: Klick = der Gastgeber bestaetigt den Posten (done+confirmed),
	 * damit verlaesst er die Liste. Leer = kein Abschnitt (keine leere "Anklage").
	 *
	 * Bewusst OHNE innerHTML: die Labels kommen aus dem Gespraech und werden als Textknoten
	 * gesetzt, nie als Markup (ein Label mit "<" darf nichts ausloesen).
	 */
	function wipTasksRender() {
		var host = document.getElementById( 'wip_tasks' );
		var list = document.getElementById( 'wip_tasks_list' );
		if ( ! host || ! list ) { return; }
		wipTasksBind();
		var items = wipTasksNormalized( facts.tasks );
		wipTasksSig = JSON.stringify( items );
		list.textContent = '';
		var confirmAll = document.getElementById( 'wip_tasks_confirm_all' );
		if ( ! items.length ) {
			// (Tobias 2026-08-27, dieselbe Regel wie im Backend) — nichts zu tun, dann
			// verschwindet der ganze Abschnitt statt als leerer Kasten Platz zu kosten.
			host.hidden = true;
			if ( confirmAll ) { confirmAll.hidden = true; }
			return;
		}
		// "Alle bestaetigen" (Tobias 2026-09-11, Punkt 3) — erst ab zwei Posten lohnt der Klick.
		if ( confirmAll ) { confirmAll.hidden = items.length < 2; }
		var i;
		for ( i = 0; i < items.length; i++ ) {
			var li = document.createElement( 'li' );
			li.className = 'wip-tasks-item' + ( items[ i ].done ? ' is-done' : '' )
				+ ( items[ i ].confirmed ? ' is-confirmed' : '' );
			// Der Haken ist ein eigener Knopf (kein <span> mehr): Klick bestaetigt, ohne Modell-Zug.
			var chk = document.createElement( 'button' );
			chk.type = 'button';
			chk.className = 'wip-tasks-check';
			chk.setAttribute( 'data-task-confirm', items[ i ].key || ( 'i:' + items[ i ].src ) );
			chk.setAttribute( 'aria-pressed', items[ i ].confirmed ? 'true' : 'false' );
			chk.setAttribute( 'aria-label', ( i18n.tasks_confirm_aria || 'Mark as done' ) );
			chk.title = ( i18n.tasks_confirm_aria || 'Mark as done' );
			chk.textContent = items[ i ].done ? '✓' : '○';
			var lab = document.createElement( 'span' );
			lab.className = 'wip-tasks-label';
			lab.textContent = items[ i ].label;
			li.appendChild( chk );
			li.appendChild( lab );
			list.appendChild( li );
		}
		host.hidden = false;
	}

	// ABHAK-MECHANIK (Tobias 2026-09-11): der Haken bestaetigt genau diesen Posten — done UND
	// confirmed, damit faellt er aus der Liste. Rein oertlich (localStorage, wipSaveSession),
	// KEIN Modell-Zug: der Klick ist deterministisch und ueberlebt das Neuladen.
	//
	// STABILER KEY STATT INDEX (Prüfer-Befund B2/B3/B4): der Posten wird ueber seine Kennung
	// gesucht (funktioniert auch bei der {items:[…]}-Form), und er bleibt in facts.tasks stehen
	// — nur versteckt (wipTasksNormalized ueberspringt done+confirmed). So kann ihn der naechste
	// Modell-Patch nicht zurueckholen: wipTasksMergeLocal erkennt ihn an der Kennung wieder.
	function wipTaskFindIndex( key ) {
		var arr = wipTasksArrayOf( facts.tasks );
		for ( var i = 0; i < arr.length; i++ ) {
			if ( wipTaskIdentity( arr[ i ] ) === key ) { return i; }
		}
		return -1;
	}
	function wipTasksConfirm( key ) {
		if ( ! key ) { return; }
		var arr = wipTasksArrayOf( facts.tasks );
		var idx = wipTaskFindIndex( key );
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
		facts.tasks = arr;
		wipTasksRender();
		wipSaveSession();
	}
	// "Alle bestaetigen": alle Posten fertig+bestätigt — sie werden nicht mehr gezeigt, bleiben
	// aber (wie der einzelne Haken) in den Fakten, damit sie nicht zurueckkommen.
	function wipTasksConfirmAll() {
		var arr = wipTasksArrayOf( facts.tasks );
		arr.forEach( function ( t, i ) {
			if ( 'string' === typeof t ) {
				arr[ i ] = { label: t, done: true, confirmed: true };
				return;
			}
			if ( t && 'object' === typeof t ) { t.done = true; t.confirmed = true; }
		} );
		facts.tasks = arr;
		wipTasksRender();
		wipSaveSession();
	}
	// Einmalige Bindung der Klick-Handler (idempotent) — die Elemente existieren schon im HTML.
	function wipTasksBind() {
		var list = document.getElementById( 'wip_tasks_list' );
		if ( list && ! list.__wipTaskBound ) {
			list.__wipTaskBound = true;
			list.addEventListener( 'click', function ( e ) {
				// DOPPELKLICK-SCHUTZ (Prüfer-Befund B3): wipTasksRender() baut die Liste synchron
				// neu; ohne Sperre traefe der zweite Klick den naechsten Posten. 350 ms.
				if ( wipTasksClickLock ) { return; }
				wipTasksClickLock = true;
				window.setTimeout( function () { wipTasksClickLock = false; }, 350 );
				var b = e.target;
				while ( b && b !== list ) {
					if ( b.classList && b.classList.contains( 'wip-tasks-check' ) ) {
						wipTasksConfirm( b.getAttribute( 'data-task-confirm' ) || '' );
						return;
					}
					b = b.parentNode;
				}
			} );
		}
		var all = document.getElementById( 'wip_tasks_confirm_all' );
		if ( all && ! all.__wipTaskBound ) {
			all.__wipTaskBound = true;
			all.addEventListener( 'click', wipTasksConfirmAll );
		}
	}

	/**
	 * ALLE WERTE NEU ZEICHNEN, WENN DIE SPRACHE DA IST (Tobias 2026-12-02, live gemessen).
	 *
	 * Datum, Uhrzeit und Dauer werden mit `Intl` in der Gespraechssprache formatiert. Die
	 * Sprache steht aber erst fest, wenn das Modell sie festgestellt hat — der Termin kam
	 * vorher und wurde darum englisch gezeichnet ("December 9, 2026", "11:00 AM",
	 * "60 minutes"), und zwar fuer immer: `updateFacts()` zeichnet eine Zeile nur, wenn sich
	 * ihr WERT aendert, und der Termin aenderte sich nicht mehr.
	 */
	function wipFactRowsRefresh() {
		var rows = document.querySelectorAll( '.wip-fact-row[data-fact]' );
		for ( var i = 0; i < rows.length; i++ ) {
			var key = rows[ i ].getAttribute( 'data-fact' );
			var val = facts[ key ];
			if ( typeof val !== 'string' || ! val ) { continue; }
			var el = rows[ i ].querySelector( '.wip-fact-val' );
			if ( el ) { el.textContent = wipFactDisplayValue( key, val ); }
		}
		wipScheduleLineApply();
	}

	/**
	 * EINE TERMIN-ZEILE (Befund B9, Tobias 2026-12-02): "Mi, 9. Dez 2026, 11:00, Europe/Berlin".
	 *
	 * Reine Anzeige. Die drei Fakten bleiben getrennt und reisen getrennt weiter — hier wird nur
	 * zusammengesetzt, was der Gastgeber ohnehin nebeneinander lesen wuerde. Datum und Uhrzeit
	 * werden ueber dieselbe Sprache formatiert wie die uebrigen Zeilen (wipFactLocale()).
	 */
	function wipScheduleLine() {
		var d  = String( facts.start_date || '' ).replace( /^\s+|\s+$/g, '' );
		var t  = String( facts.start_time || '' ).replace( /^\s+|\s+$/g, '' );
		var tz = String( facts.start_timezone || '' ).replace( /^\s+|\s+$/g, '' );
		if ( ! d && ! t ) { return ''; }
		var out = [];
		if ( /^\d{4}-\d{2}-\d{2}$/.test( d ) ) {
			var dp = d.split( '-' ).map( Number );
			var dd = new Date( dp[ 0 ], dp[ 1 ] - 1, dp[ 2 ], 12, 0, 0 );
			if ( ! isNaN( dd.getTime() ) ) {
				var loc = ( typeof wipFactLocale === 'function' ) ? wipFactLocale() : 'en';
				var text = '';
				try {
					var p = {};
					new Intl.DateTimeFormat( loc, { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' } )
						.formatToParts( dd ).forEach( function ( x ) { p[ x.type ] = x.value; } );
					var wd = String( p.weekday || '' ).replace( /\.$/, '' );
					var mo = String( p.month || '' ).replace( /\.$/, '' );
					if ( /^de/i.test( loc ) ) {
						text = wd + ', ' + p.day + '. ' + mo + ' ' + p.year;
					} else {
						text = wd + ', ' + mo + ' ' + p.day + ', ' + p.year;
					}
				} catch ( e ) { text = d; }
				out.push( text );
			} else {
				out.push( d );
			}
		} else if ( d ) {
			out.push( d );
		}
		if ( t ) { out.push( t ); }
		// Die Kennung, nicht der Staedtename: "Europe/Berlin" sagt eindeutig, welche Sommerzeit
		// gilt; "Berlin" liesse offen, ob gemeint ist, was der Leser darunter versteht.
		if ( tz ) { out.push( tz ); }
		return out.join( ', ' );
	}

	function wipScheduleLineApply() {
		var row = document.querySelector( '.wip-fact-row[data-fact="start_date"]' );
		if ( ! row ) { return; }
		var line = wipScheduleLine();
		var valEl = row.querySelector( '.wip-fact-val' );
		if ( valEl && ! row.querySelector( '.wip-fact-edit-input' ) ) {
			valEl.textContent = line || '—';
		}
		var chk = row.querySelector( '.wip-fact-check' );
		row.classList.toggle( 'is-set', !! line );
		if ( chk ) { chk.textContent = line ? '✓' : '○'; }
	}

	// EINE FAKTEN-ZEILE AUF DEN STAND BRINGEN (Tobias 2026-12-03, auf Staging gemessen).
	//
	// updateFacts() sprang bisher aus, sobald der WERT schon dastand. Das ist richtig fuer eine
	// Modellantwort und falsch fuer alles, was die Fakten vorher schreibt und danach zeichnet
	// (wipFlowSetztFakten): der Wert stand in `facts` und in der Sitzung, die Zeile zeigte
	// weiter "—". Diese Stelle zeichnet, was dasteht, und meldet, ob sich etwas geaendert hat —
	// steht die Zeile schon richtig, bleibt sie ruhig (kein Flackern bei jedem Zug).
	// WIP-FLOW-ROW-BEGIN
	function wipFactRowSetzen( key, val ) {
		var row = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
		if ( ! row ) { return false; }
		var anzeige = wipFactDisplayValue( key, val );
		var wertEl = row.querySelector( '.wip-fact-val' );
		var stift = row.querySelector( '.wip-fact-check' );
		if ( row.classList.contains( 'is-set' ) && wertEl && String( wertEl.textContent ) === String( anzeige ) ) {
			return false;
		}
		row.classList.add( 'is-set' );
		if ( stift ) { stift.textContent = '✓'; }
		if ( wertEl ) { wertEl.textContent = anzeige; }
		row.classList.remove( 'wip-flash' );
		void row.offsetWidth;
		row.classList.add( 'wip-flash' );
		// Datum, Uhrzeit und Zeitzone stehen in EINER Zeile (Befund B9): jede Aenderung an
		// einem der drei zeichnet sie neu, sonst stuende dort die halbe Wahrheit.
		if ( 'start_date' === key || 'start_time' === key || 'start_timezone' === key ) {
			wipScheduleLineApply();
		}
		return true;
	}
	// WIP-FLOW-ROW-END

	function updateFacts( newFacts ) {
		var changed = false;
		Object.keys( newFacts || {} ).forEach( function ( key ) {
			// FORMAT UND SENDEEZEITEN (Tobias 2026-09-11): 'schedule' ist der EINE verschachtelte
			// Fakt (Evergreen-Sendezeiten). Er darf NIE durch den String-Cast unten laufen — sonst
			// wuerde aus dem Objekt "[object Object]" und der Zeitplan ginge beim Handoff verloren
			// (genau das war der Ist-Stand: der Handoff reichte ihn als String weiter, die
			// Empfangsseite verwarf ihn). Einen gesetzten Plan ueberschreibt nur ein ECHTES neues
			// Objekt; ein leerer Wert heisst "dazu nichts gesagt" (wie bei leeren Skalaren unten).
			if ( 'schedule' === key ) {
				var wiSch = newFacts[ key ];
				if ( wiSch && 'object' === typeof wiSch && ! Array.isArray( wiSch ) ) {
					facts[ key ] = wiSch;
					changed = true;
				}
				return;
			}
			// AUFGABENLISTE (Tobias 2026-09-11): der zweite Listen-Fakt. Er darf NIE durch den
			// String-Cast unten laufen — der macht aus dem Array "[object Object]" und die Liste
			// waere zerstoert (dieselbe Falle wie bei 'schedule' darueber). Er wird roh
			// uebernommen und sofort gezeichnet; eine leere Liste ([]) blendet den Abschnitt aus.
			if ( 'tasks' === key ) {
				// MERGE GEGEN DEN EIGENEN STAND (Prüfer-Befund B2): der Modell-Patch ersetzt
				// sonst die Liste und holt einen lokal getickten Posten zurueck. wipTasksMergeLocal
				// haelt fertig+bestätigte Posten anhand ihrer Kennung fest. Die {items:[…]}-Form
				// wird dabei genauso behandelt (Prüfer-Befund B4).
				var wiTlArr = wipTasksMergeLocal( newFacts[ key ], facts.tasks );
				// Nur zeichnen, wenn sich die Liste wirklich geaendert hat: der Server spiegelt
				// facts.tasks oft unveraendert in jedem Zug, und ein Re-Render waere dann reine
				// Arbeit ohne sichtbare Folge (Fund 4, Tobias 2026-09-11).
				var wiTlSig = JSON.stringify( wipTasksNormalized( wiTlArr ) );
				facts.tasks = wiTlArr;
				if ( wiTlSig !== wipTasksSig ) {
					changed = true;
					wipTasksRender();
				}
				return;
			}
			var val = ( newFacts[ key ] || '' ).toString().trim();
			if ( ! val ) {
				// EIN GELEERTES FELD BLEIBT LEER (Tobias 2026-08-05, Befund 2). Ein leerer Wert
				// wurde hier immer uebersprungen — richtig fuer "das Modell hat dazu nichts
				// gesagt", falsch fuer "der Mensch hat geloescht". Beides ist jetzt zu
				// unterscheiden: steht das Feld auf der Liste der von Hand gesetzten, war es eine
				// Loeschung, und die Zeile geht mit.
				if ( wipHumanSet.hasOwnProperty( key ) && facts[ key ] ) {
					facts[ key ] = '';
					changed = true;
					var emptyRow = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
					if ( emptyRow ) {
						emptyRow.classList.remove( 'is-set' );
						var emptyChk = emptyRow.querySelector( '.wip-fact-check' );
						var emptyVal = emptyRow.querySelector( '.wip-fact-val' );
						if ( emptyChk ) { emptyChk.textContent = '○'; }
						if ( emptyVal ) { emptyVal.textContent = '—'; }
					}
					if ( 'start_date' === key || 'start_time' === key || 'start_timezone' === key ) {
						wipScheduleLineApply();
					}
				}
				return;
			}
			// AA (Tobias 2026-07-30): 'language' is the one fact that must also move a SECOND,
			// visible control — the "Language of the webinar" dropdown, which is what finished
			// texts are actually written in (see the payload.append('language', …) call sites).
			// Every other fact only updates its own row below; this one pulls the dropdown along
			// too, as long as the host has not chosen it themselves, and asks about a mismatch
			// exactly once per conversation.
			if ( 'language' === key ) {
				// Ab 12.08.2026 derselbe Weg wie beim Laden und beim Zusatzfeld der KI: eine
				// Stelle, die setzt, die Quelle nennt und EINMAL beilaeufig bestaetigt statt zu
				// fragen. Der alte Satz ("Du schreibst gerade auf Englisch — soll das Webinar
				// auch auf Englisch sein?") verlangte eine Antwort auf eine blosse Vermutung.
				// Quelle 'text': dieser Wert kommt aus dem Gespraech, also aus dem, was der
				// Gastgeber getippt hat.
				var langBefore = facts.language;
				// NICHT weak: das ist die Webinar-Sprache, wie das Modell sie aus dem Gespraech
				// festgestellt hat — sie schlaegt die Schreibsprache.
				wipSetDetectedLanguage( val, 'text', false );
				if ( facts.language !== langBefore ) {
					changed = true;
					// Datum, Uhrzeit und Dauer haengen an der Sprache: jetzt neu zeichnen.
					wipFactRowsRefresh();
				}
				// Hat der Gastgeber die Sprache selbst gesetzt, laesst die Stelle oben sie in
				// Ruhe — dann bleibt hier auch die Zeile unberuehrt, statt seine Wahl mit dem
				// Vorschlag des Modells zu ueberschreiben.
				return;
			}
			if ( facts[ key ] === val ) {
				// DER WERT STAND SCHON, DIE ZEILE VIELLEICHT NICHT (wipFactRowSetzen): dann
				// zieht die Zeile hier nach, ohne dass der Wert ein zweites Mal geschrieben wird.
				if ( wipFactRowSetzen( key, val ) ) { changed = true; }
				return;
			}
			facts[ key ] = val;
			changed = true;
			// DIE ADRESSE WIRD NUR EINMAL VERLANGT (Tobias 2026-08-05, Befund 3): "die Adresse
			// wird zweimal getippt". Sie wird im Gespraech erfragt und geprueft — die beiden
			// Felder unten wurden bisher nur GELESEN, nie gefuellt. Ab jetzt tragen sie den Wert
			// aus dem Gespraech, solange der Gastgeber dort nichts Eigenes stehen hat: was er
			// selbst tippt, gewinnt immer.
			if ( 'target_url' === key ) { wipPrefillDomainFields( val ); }
			wipFactRowSetzen( key, val );
		} );
		if ( changed ) { wipRevealSidebar(); }
		updateCountdown();
		// DIE TERMIN-ZEILE ZIEHT NACH: kommt der Termin erst nach den Texten, wird die
		// schon gezeigte Einladung hier neu gezeichnet (ein Ort, keine zweite Anzeige).
		wipGeneratedTextRefresh();
		// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05): die Karte liest nur facts, also reicht ein
		// Aufruf nach jedem Zug. Die Recherche laeuft daneben weiter und blockiert hier nichts —
		// sie feuert genau einmal, sobald der Avatar zum ersten Mal steht.
		wipAvatarRender();
		wipMaybeFetchAudienceQuestions();
		// PRUEFER-BEFUND B1 (2026-08-25): die Einladungs-Winkel gehoeren wie die Zielgruppen-Fragen
		// zur Faktensammlung. Ohne diesen Aufruf liefen sie nur beim Pill-Klick und beim Init —
		// und das Init passiert VOR wipRestoreSession(), wenn facts noch leer ist und die Funktion
		// sofort zurueckkehrt. Hier nach jedem Faktensatz laeuft sie nach dem Session-Restore UND
		// nach einer spaeter eintreffenden Zielgruppe automatisch nach (Schutz: Merkzeichen
		// wipDirectionsFetched + Fingerprint, gleiche Regel wie bei den Zielgruppen-Fragen).
		wipMaybeFetchDirections();
		// KULTUR (Tobias 2026-09-11): jetzt liegen Sprache UND Zeitzone aus den Server-Fakten
		// (bzw. nach einem Neuladen aus dem Auswahlfeld) vor — genau hier den Widerspruch
		// (z. B. Zeitzone Panama, Sprache Deutsch) pruefen und EINMAL nachfragen.
		// wipMaybeAskCulture() merkt sich selbst, dass es gefragt hat.
		wipMaybeAskCulture();
		// E-029 (Tobias 2026-07-30, Live-Test-Befund 10): requiring ALL FOUR fields meant the
		// "generate texts" section — and with it the ONLY handoff (email capture, install link) —
		// stayed hidden for a real host whose motivation/host fields never got filled (Befund 15:
		// a JSON-parse failure silently dropped them turn after turn). "Der Abschluss darf nicht
		// davon abhaengen, dass alles perfekt gesammelt ist" — topic + audience is the true
		// minimum a text needs; the other two enrich but must never block reaching the handoff.
		if ( facts.topic && facts.audience ) {
			var genEl = document.getElementById( 'wip_generate' );
			var hintEl = document.getElementById( 'wip_ready_hint' );
			if ( genEl ) { genEl.style.display = 'block'; }
			if ( hintEl ) { hintEl.style.display = 'block'; }
		}
	}

	// =========================================================================================
	// P2 v4.0 (Tobias 2026-08-04) — "Schritt zurueck: eine Frage zurueck, OHNE etwas zu
	// verlieren." Der harte Teil ist das "ohne etwas zu verlieren": ein Zug aendert vier Dinge
	// gleichzeitig — den Verlauf, die Faktenleiste, die angebotenen Antwort-Knoepfe und das
	// Barometer. Wer nur die letzten zwei Sprechblasen loescht, laesst die Leiste auf einem
	// Stand stehen, den es im Gespraech nicht mehr gibt: die Anzeige wuerde dem Verlauf
	// widersprechen, und niemand koennte sehen, welcher von beiden luegt.
	// Deshalb wird VOR jedem Zug ein vollstaendiger Abzug gelegt und beim Zurueckgehen als
	// Ganzes wiederhergestellt. Der Text, der abgeschickt wurde, kommt ins Eingabefeld zurueck
	// — man geht ja zurueck, um ihn zu AENDERN, nicht um ihn neu zu tippen.
	// Bewusst NICHT im localStorage: ein Neuladen ist etwas anderes als ein Schritt zurueck,
	// und dafuer gibt es die Wiederherstellung (wipRestoreSession) schon.
	// =========================================================================================
	var wipBackStack = [];
	var backBtn = document.getElementById( 'wip_back_btn' );

	function wipUpdateBackBtn() {
		if ( backBtn ) { backBtn.hidden = ! wipBackStack.length; }
	}

	function wipPushBackState( sentText, prevOptions, prevAsk ) {
		var factsCopy = {};
		Object.keys( facts ).forEach( function ( k ) { factsCopy[ k ] = facts[ k ]; } );
		wipBackStack.push( {
			history: history.slice(),
			facts: factsCopy,
			// Erst NACH clearInlineChoices() gezaehlt (siehe Aufrufstelle in sendChat) — sonst
			// wuerde beim Zurueckgehen eine schon entfernte Knopfreihe mitgezaehlt und eine echte
			// Sprechblase stehenbleiben.
			bubbleCount: wipChatRowCount(),
			draft: sentText || '',
			lastOptions: prevOptions || null,
			lastAsk: prevAsk || null,
			quality: { stage: lastQualityStage, next: lastQualityNext, manual: wipQualityManual }
		} );
		wipUpdateBackBtn();
	}

	// Setzt die Faktenleiste auf einen frueheren Stand — auch nach unten. updateFacts() kann das
	// bewusst nicht: dort wird ein leerer Wert uebersprungen ("die KI hat dazu nichts Neues
	// gesagt"), was fuer den Vorwaertsweg richtig und fuer den Rueckweg falsch ist.
	function wipApplyFactsSnapshot( snap ) {
		Object.keys( facts ).forEach( function ( key ) {
			// 'language' hat mit dem Auswahlfeld oben eine eigene, sichtbarere Bedienung und
			// gehoert der Person, nicht dem einzelnen Zug — bleibt unangetastet.
			if ( 'language' === key ) { return; }
			// 'schedule' ist ein Objekt und darf nicht in einen String gewandelt werden — er
			// wird als Ganzes aus dem Abzug uebernommen (oder geleert). Ohne eigenen Zweig
			// stuende nach einem Schritt zurueck "[object Object]" im Feld.
			if ( 'schedule' === key ) {
				facts[ key ] = ( snap && snap[ key ] && 'object' === typeof snap[ key ] ) ? snap[ key ] : null;
				return;
			}
			// 'tasks' ist eine Liste und darf nicht in einen String gewandelt werden — sie wird
			// als Ganzes aus dem Abzug uebernommen (oder geleert). Sonst stuende nach einem
			// Schritt zurueck "[object Object]" in den Fakten (Tobias 2026-09-11).
			if ( 'tasks' === key ) {
				facts[ key ] = ( snap && Array.isArray( snap[ key ] ) ) ? snap[ key ] : [];
				wipTasksRender();
				return;
			}
			var val = ( snap && snap[ key ] ) ? String( snap[ key ] ) : '';
			facts[ key ] = val;
			var row = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
			if ( ! row ) { return; }
			var check = row.querySelector( '.wip-fact-check' );
			var valEl = row.querySelector( '.wip-fact-val' );
			if ( val ) {
				row.classList.add( 'is-set' );
				if ( check ) { check.textContent = '✓'; }
				if ( valEl ) { valEl.textContent = wipFactDisplayValue( key, val ); }
			} else {
				row.classList.remove( 'is-set' );
				if ( check ) { check.textContent = '○'; }
				if ( valEl ) { valEl.textContent = '—'; }
			}
		} );
		updateCountdown();
		// EINLADUNGSTEXTE v4.1: auch die Karte geht mit zurueck. Sonst zeigte sie einen Menschen,
		// den es im Gespraech gerade nicht mehr gibt — genau der Widerspruch zwischen Anzeige und
		// Verlauf, den der Schritt-zurueck-Abzug oben vermeiden soll.
		wipAvatarRender();
		// Der Schreiben-Bereich verschwindet wieder, wenn die Grundlage dafuer nicht mehr steht —
		// aber NIE, wenn schon Texte darin liegen: die wegzublenden waere genau das Verlieren, das
		// dieser Knopf verhindern soll.
		if ( ! lastContent && ! ( facts.topic && facts.audience ) ) {
			var genEl = document.getElementById( 'wip_generate' );
			var hintEl = document.getElementById( 'wip_ready_hint' );
			if ( genEl ) { genEl.style.display = ''; }
			if ( hintEl ) { hintEl.style.display = ''; }
		}
	}

	function wipStepBack() {
		if ( ! wipBackStack.length ) { return; }
		var snap = wipBackStack.pop();
		clearInlineChoices();
		// PRUEFER-ROT 2 (2026-09-09): nur ECHTE Chat-Zeilen trimmen — der Generate-Block ganz
		// unten darf nie entfernt werden (lastChild waere sonst immer er).
		while ( wipChatRowCount() > snap.bubbleCount ) {
			var target = null;
			for ( var i = chatLog.children.length - 1; i >= 0; i-- ) {
				if ( wipIsFlowBlock( chatLog.children[ i ] ) ) { continue; }
				target = chatLog.children[ i ];
				break;
			}
			if ( ! target ) { break; }
			chatLog.removeChild( target );
		}
		history = snap.history.slice();
		wipApplyFactsSnapshot( snap.facts );
		chatInput.value = snap.draft || '';
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipSyncSendButton();
		// Die Wahl, die vor diesem Zug offen stand, wird neu gezeichnet — mit lebenden Handlern.
		// Ein wiederhergestelltes Stueck HTML haette Knoepfe ohne Funktion ergeben, also genau
		// das, was von aussen wie ein kaputtes Werkzeug aussieht.
		lastOptions = snap.lastOptions || null;
		lastAsk = snap.lastAsk || null;
		if ( lastAsk && lastAsk.groups && lastAsk.groups.length ) {
			renderAsk( lastAsk );
		} else if ( lastOptions && lastOptions.length ) {
			renderFlatOptions( lastOptions );
		}
		if ( snap.quality && snap.quality.stage ) {
			wipQualityManual = !! snap.quality.manual;
			// Der Deckel aus E-044 muss hier MITGEHEN. Ein Schritt zurueck nimmt einen Zug weg —
			// damit ist auch das Gesagte aus jenem Zug weg, und der Hoechststand von damals darf
			// die naechste automatische Schaetzung nicht sofort wieder hochziehen.
			if ( ! wipQualityManual ) {
				lastAutoQualityStage = snap.quality.stage;
				lastAutoQualityNext = snap.quality.next || '';
			}
			wipRenderQualityBarometer( snap.quality.stage, snap.quality.next );
		}
		setError( '' );
		// FORTSCHRITT-WAHRHEIT: ein Schritt zurueck entfernt den letzten Zug — die dazugehoerige
		// Modell-Zahl (questions_left) gehoert damit nicht mehr zur Anzeige. Lieber kurz keine
		// Zeile zeigen, als eine Zahl, die zum Stand davor nicht passt; der naechste Zug meldet
		// eine frische.
		wipQuestionsLeft = null;
		updateCountdown();
		wipUpdateBackBtn();
		wipSaveSession();
		chatInput.focus();
	}

	if ( backBtn ) {
		backBtn.addEventListener( 'click', wipStepBack );
	}

	// =========================================================================================
	// Auftrag 1 (Tobias 2026-07-31): lange Werte klemmen auf 3 Zeilen (CSS line-clamp,
	// .wip-fact-val). Hover/Antippen/Enter zeigt den vollen Text in EINER geteilten schwebenden
	// Flaeche (#wip_fact_tooltip) statt den Wert selbst aufzuklappen — so verrutscht beim
	// Aufklappen nichts darunter, das Tooltip-Element ist position:absolute und nimmt nie Platz
	// im normalen Fluss ein. Nur Werte, die WIRKLICH abgeschnitten sind (scrollHeight >
	// clientHeight), zeigen ueberhaupt etwas — Sprache/Dauer bleiben dadurch unveraendert.
	// Hover oeffnet erst nach der 3-Sekunden-Hover-Bremse (Ring am Zeiger, Tobias 2026-09-12);
	// Klick/Tippen (Touch) und Enter/Leertaste oeffnen weiterhin sofort.
	// =========================================================================================
	function wipFactTooltipHide() {
		var tip = document.getElementById( 'wip_fact_tooltip' );
		if ( tip ) { tip.hidden = true; }
	}

	// Tobias 2026-07-31 ("das ist bereits eine Liste, nur mit Semikolon geschrieben — mach eine
	// daraus"): erkennt Semikolon- oder (schwaecher) Komma-getrennte Werte und baut daraus eine
	// echte Aufzaehlung statt einer Textwand. "Erkenne die Form, statt sie zu erzwingen" — ein
	// zusammenhaengender Satz mit gelegentlichem Komma bleibt Fliesstext: Semikolon ist ein
	// eindeutiges Listen-Signal (mind. 1x), Komma zaehlt nur, wenn mind. 3 kurze, satzzeichenfreie
	// Teile entstehen (sonst haette ein normaler Satz mit zwei, drei Kommas hier mitgezaehlt).
	// "Wo mehr Struktur drinsteckt, mach mehr daraus": beginnt ein Punkt mit einem kurzen
	// "Label:", wird das Label als kleine Ueberschrift im Punkt hervorgehoben.
	function wipStructuredFactParts( raw ) {
		var text = String( raw || '' ).trim();
		var parts = null;
		if ( text.indexOf( ';' ) !== -1 ) {
			parts = text.split( /;\s*/ );
		} else {
			var commaParts = text.split( /,\s*/ );
			if ( commaParts.length >= 3 ) {
				var allShort = commaParts.every( function ( p ) {
					return p.length > 0 && p.length <= 60 && ! /[.!?]/.test( p );
				} );
				if ( allShort ) { parts = commaParts; }
			}
		}
		if ( ! parts ) { return null; }
		parts = parts.map( function ( p ) { return p.replace( /[.\s]+$/, '' ).trim(); } ).filter( function ( p ) { return p.length > 0; } );
		return parts.length >= 2 ? parts : null;
	}

	function wipRenderStructuredValue( container, raw ) {
		var parts = wipStructuredFactParts( raw );
		if ( ! parts ) {
			container.appendChild( document.createTextNode( String( raw || '' ) ) );
			return;
		}
		var ul = document.createElement( 'ul' );
		ul.className = 'wip-fact-tooltip-list';
		parts.forEach( function ( part ) {
			var li = document.createElement( 'li' );
			var labelMatch = part.match( /^([^:]{1,28}):\s*(.+)$/ );
			if ( labelMatch && ! /[.!?]/.test( labelMatch[ 1 ] ) ) {
				var strong = document.createElement( 'strong' );
				strong.textContent = labelMatch[ 1 ] + ':';
				li.appendChild( strong );
				li.appendChild( document.createTextNode( ' ' + labelMatch[ 2 ] ) );
			} else {
				li.textContent = part;
			}
			ul.appendChild( li );
		} );
		container.appendChild( ul );
	}

	// Tobias 2026-07-31 (Befund: die Flaeche zeigt nur den Wert, ohne Beschriftung — sie
	// verdeckt dabei genau die Zeile, zu der sie gehoert, also ordnet der Leser den Text der
	// falschen Nachbarzeile zu). Die Beschriftung steht jetzt zuerst oben in der Flaeche, in
	// derselben Schreibweise wie in der Leiste (".wip-fact-key [data-i18n]"), damit die Flaeche
	// auch ohne die verdeckte Zeile fuer sich allein verstaendlich ist.
	function wipFactTooltipShow( row ) {
		var tip = document.getElementById( 'wip_fact_tooltip' );
		var valEl = row ? row.querySelector( '.wip-fact-val' ) : null;
		if ( ! tip || ! valEl || row.querySelector( '.wip-fact-edit-input' ) ) { return; }
		if ( valEl.scrollHeight <= valEl.clientHeight + 1 ) { return; } // nicht abgeschnitten — nichts zu zeigen.
		tip.innerHTML = '';
		var labelEl = row.querySelector( '.wip-fact-key [data-i18n]' );
		if ( labelEl ) {
			var heading = document.createElement( 'div' );
			heading.className = 'wip-fact-tooltip-heading';
			heading.textContent = labelEl.textContent;
			tip.appendChild( heading );
		}
		wipRenderStructuredValue( tip, valEl.textContent );
		tip.style.top = row.offsetTop + 'px';
		tip.hidden = false;
	}

	// Tobias 2026-07-31 (Flacker-Fund, zweite Absicherung): die Flaeche darf jetzt hoeher werden
	// als der gekuerzte Wert (Aufzaehlungen brauchen Platz) — ein reines mouseleave auf
	// .wip-fact-val allein wuerde schliessen, sobald die Maus beim Lesen tiefer als der
	// urspruengliche 3-Zeilen-Kasten wandert, obwohl sie optisch noch klar "in" der schwebenden
	// Flaeche steht. "Ein Hover, der eine gemeinsame Umhuellung von Feld und Flaeche prueft, statt
	// nur das Feld" (wortnahe Vorgabe): ein einzelner globaler mousemove-Listener haelt die Flaeche
	// offen, solange der Zeiger irgendwo im Rechteck von .wip-fact-val ODER der aktuell gezeigten
	// Flaeche steht, und schliesst nur, wenn er wirklich BEIDE verlassen hat.
	var wipFactHoverRow = null;
	function wipFactPointInRect( x, y, rect ) {
		return !! rect && x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom;
	}
	// HOVER-BREMSE (Tobias 2026-09-12): der Ring folgt dem Zeiger, solange die Wartezeit laeuft.
	document.addEventListener( 'mousemove', function ( e ) {
		if ( wipFactHoverTimer && wipFactRingEl && ! wipFactRingEl.hidden ) {
			wipFactRingEl.style.left = ( e.clientX + 14 ) + 'px';
			wipFactRingEl.style.top = ( e.clientY + 14 ) + 'px';
		}
		if ( ! wipFactHoverRow ) { return; }
		var valEl = wipFactHoverRow.querySelector( '.wip-fact-val' );
		var tip = document.getElementById( 'wip_fact_tooltip' );
		var inVal = valEl && wipFactPointInRect( e.clientX, e.clientY, valEl.getBoundingClientRect() );
		var inTip = tip && ! tip.hidden && wipFactPointInRect( e.clientX, e.clientY, tip.getBoundingClientRect() );
		if ( ! inVal && ! inTip ) {
			wipFactTooltipHide();
			wipFactHoverRow = null;
		}
	} );

	// =========================================================================================
	// HOVER-BREMSE (Tobias 2026-09-12): die volle Fakten-Flaeche ging bisher SOFORT auf, sobald
	// der Zeiger beim Scrollen ueber eine gekuerzte Wertzeile strich — beim Durchscrollen der
	// Fakten-Spalte verdeckte sie damit staendig die Nachbarzeilen. Jetzt zaehlt ein kleines
	// Raedchen am Zeiger drei Sekunden lang mit (ein Ring, der sich Stueck fuer Stueck fuellt);
	// erst wenn er voll ist, geht die Flaeche auf. Wer weiterzieht, sieht nichts. Klick/Tippen
	// (Touch) und Enter/Leertaste (Tastatur) oeffnen weiterhin SOFORT — dort gibt es kein
	// "Hover", also auch keine Wartezeit. Der gemeinsame Schliess-Pfad oben bleibt unveraendert.
	// =========================================================================================
	var WIP_FACT_HOVER_DELAY = 3000;
	var wipFactHoverTimer = null;
	var wipFactHoverRaf = 0;
	var wipFactRingEl = null;
	function wipFactRing() {
		if ( wipFactRingEl && wipFactRingEl.isConnected ) { return wipFactRingEl; }
		var el = document.createElement( 'div' );
		el.className = 'wip-fact-ring';
		el.hidden = true;
		el.setAttribute( 'aria-hidden', 'true' );
		el.innerHTML = '<svg viewBox="0 0 36 36" width="24" height="24"><circle class="wip-fact-ring-track" cx="18" cy="18" r="15"></circle><circle class="wip-fact-ring-fill" cx="18" cy="18" r="15" transform="rotate(-90 18 18)"></circle></svg>';
		document.body.appendChild( el );
		wipFactRingEl = el;
		return el;
	}
	function wipFactRingCancel() {
		if ( wipFactHoverTimer ) { clearTimeout( wipFactHoverTimer ); wipFactHoverTimer = null; }
		if ( wipFactHoverRaf ) { cancelAnimationFrame( wipFactHoverRaf ); wipFactHoverRaf = 0; }
		if ( wipFactRingEl ) { wipFactRingEl.hidden = true; }
	}
	function wipFactRingRun( x, y ) {
		var el = wipFactRing();
		var fill = el.querySelector( '.wip-fact-ring-fill' );
		var circumference = 2 * Math.PI * 15;
		fill.style.strokeDasharray = circumference;
		fill.style.strokeDashoffset = circumference;
		el.style.left = ( x + 14 ) + 'px';
		el.style.top = ( y + 14 ) + 'px';
		el.hidden = false;
		if ( wipFactHoverRaf ) { cancelAnimationFrame( wipFactHoverRaf ); }
		var start = ( window.performance && performance.now ) ? performance.now() : Date.now();
		function step() {
			var now = ( window.performance && performance.now ) ? performance.now() : Date.now();
			var t = Math.min( 1, ( now - start ) / WIP_FACT_HOVER_DELAY );
			fill.style.strokeDashoffset = String( circumference * ( 1 - t ) );
			if ( t < 1 ) { wipFactHoverRaf = requestAnimationFrame( step ); }
		}
		wipFactHoverRaf = requestAnimationFrame( step );
	}
	function wipFactHoverStart( row, x, y ) {
		var valEl = row.querySelector( '.wip-fact-val' );
		if ( ! valEl || row.querySelector( '.wip-fact-edit-input' ) ) { return; }
		if ( valEl.scrollHeight <= valEl.clientHeight + 1 ) { return; } // nicht abgeschnitten — nichts zu zeigen.
		wipFactRingCancel();
		wipFactRingRun( x, y );
		wipFactHoverTimer = setTimeout( function () {
			wipFactHoverTimer = null;
			wipFactRingCancel();
			if ( ! valEl.matches( ':hover' ) ) { return; } // Zeiger ist schon weitergezogen
			wipFactTooltipShow( row );
			wipFactHoverRow = row;
		}, WIP_FACT_HOVER_DELAY );
	}

	document.querySelectorAll( '.wip-fact-val' ).forEach( function ( valEl ) {
		var row = valEl.closest( '.wip-fact-row' );
		if ( ! row ) { return; }
		valEl.addEventListener( 'mouseenter', function ( e ) {
			wipFactHoverStart( row, e.clientX, e.clientY );
		} );
		valEl.addEventListener( 'mouseleave', function () {
			wipFactRingCancel();
		} );
		// Touch/Tastatur (Tobias 2026-07-31: "auch ohne Maus ... ein Tippen soll ihn
		// aufklappen"): derselbe Klick, der auf dem Handy ein "tap" ist, oeffnet/schliesst hier
		// dieselbe Flaeche wie der Hover auf dem Desktop.
		valEl.addEventListener( 'click', function () {
			wipFactRingCancel();
			var tip = document.getElementById( 'wip_fact_tooltip' );
			if ( tip && ! tip.hidden && tip.style.top === row.offsetTop + 'px' ) {
				wipFactTooltipHide();
				wipFactHoverRow = null;
				return;
			}
			wipFactTooltipShow( row );
			wipFactHoverRow = row;
		} );
		valEl.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) { e.preventDefault(); wipFactTooltipShow( row ); wipFactHoverRow = row; }
			else if ( 'Escape' === e.key ) { wipFactTooltipHide(); wipFactHoverRow = null; }
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( e.target.closest && ( e.target.closest( '.wip-fact-val' ) || e.target.closest( '.wip-fact-tooltip' ) ) ) { return; }
		wipFactTooltipHide();
		wipFactHoverRow = null;
	} );

	// =========================================================================================
	// Auftrag 2 (Tobias 2026-07-31, wiederholt): ein Stift an jedem Feld, gefuellt oder leer.
	// Klick oeffnet ein Eingabefeld direkt an der Stelle des Werts — "selbst hineinschreiben,
	// ohne den Umweg ueber das Gespraech" (bewusst ANDERS als der Stift im KI-Agenten des
	// Plugin-Backends, der das Feld als Bearbeitungsziel in den Chat zurueckbringt — hier gibt
	// es diese Chat-Umleitung nicht, siehe PHP-Kommentar bei den Fact-Zeilen).
	// =========================================================================================
	// Tobias 2026-07-31 (harter Befund, Vorrang vor allem anderen an diesem Tag): "sdfsdfa" bei
	// TERMIN eingetragen — gespeichert, gruener Haken, niemand hat widersprochen. "Bis jetzt ging
	// jede Angabe ueber die KI, damit die Rahmenbedingungen klar sind. Das fehlt jetzt." Der Stift
	// schrieb bisher DIREKT in facts, an der KI vorbei — eine zweite, unbestaetigte Wahrheit genau
	// dort, wo spaeter echte Texte draus gebaut werden. Ab jetzt geht eine Stift-Aenderung densel-
	// ben Weg wie eine getippte Nachricht (sendChat(), schon vorhanden fuer Chip-Klicks — "es
	// braucht kein neues Bauteil"): sie erscheint als eigene Chat-Zeile ("Termin geaendert:
	// sdfsdfa"), die KI antwortet darauf — nimmt es an, oder fragt nach ("Als Termin kann ich
	// 'sdfsdfa' nicht lesen ...") — und NUR ihre Antwort (updateFacts() aus dem Server-Merge)
	// entscheidet, was am Ende wirklich in facts steht. Der Wert in der Leiste ist bis dahin
	// erkennbar vorlaeufig (.wip-fact-pending), niemals eine zweite, unbestaetigte Wahrheit.
	// VV-LOK-FIX (Befund 1, Tobias 2026-09-08): das Bearbeitungsfeld zeigt die lokalisierte Form
	// ("90 Minuten", "22. September 2026", "6:00 PM") — aber facts muss den ROH-Wert behalten,
	// sonst kaeme "90 Minuten" als duration_minutes, "22. September 2026" als start_date oder
	// "6:00 PM" als start_time am Kernel vorbei. Beim Speichern wird die bearbeitete Anzeigeform
	// deshalb in die kanonische Roh-Form zurueckgefuehrt (duration -> Zahl, start_date -> ISO,
	// start_time -> HH:MM). Das ist die Umkehrung von wipFactDisplayValue(); Text-Felder bleiben
	// unveraendert. Server-Merge + Modell normalisieren danach weiter (der Kernel mit
	// parse_start_date_expression()/parse_start_time_expression() bleibt der endgueltige Richter).
	var WI_MONTH_MAP = { jan:1, january:1, januar:1, feb:2, february:2, februar:2, mar:3, march:3, maerz:3, märz:3, apr:4, april:4, mai:5, may:5, jun:6, june:6, juni:6, jul:7, july:7, juli:7, aug:8, august:8, sep:9, september:9, oct:10, october:10, oktober:10, nov:11, november:11, dec:12, december:12, dez:12, dezember:12 };
	function wipFactEditToRaw( key, val ) {
		var v = String( val == null ? '' : val ).trim();
		if ( '' === v ) { return v; }
		if ( 'duration_minutes' === key ) {
			var dm = v.match( /^\d+/ );
			return dm ? dm[ 0 ] : v; // reine Zahl ("90 Minuten" -> "90")
		}
		if ( 'start_time' === key ) {
			// Befund 1-Nachfolge (2026-09-08): robuste Zeit-Rueckfuehrung fuer das, was ein
			// Gastgeber wirklich tippt — mit UND ohne Doppelpunkt (am/pm), 24h-Rollover
			// ("24:00" -> "00:00") und der deutschen "18 Uhr"-Form. Der Kernel bleibt der
			// endgueltige Richter (parse_start_time_expression); hier wird nur eine lesbare
			// HH:MM-Normalform geliefert. Ein reiner Durations-Text wie "1h30" wird NICHT als
			// Stunde "1" missdeutet (kein nackter Stunden-Branch) — er bleibt roh.
			var th = null, tmi = 0;
			var hm = v.match( /(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(am|pm)?/i );
			if ( hm ) {
				th  = parseInt( hm[ 1 ], 10 );
				tmi = parseInt( hm[ 2 ], 10 );
				var ap = hm[ 4 ] ? hm[ 4 ].toLowerCase() : '';
				if ( 'pm' === ap && th < 12 ) { th += 12; }
				if ( 'am' === ap && 12 === th ) { th = 0; }
			} else {
				// "1 pm" / "1pm" / "9:30 pm" — Stunde + am/pm ohne Doppelpunkt. "1h30" hat
				// weder am/pm noch Doppelpunkt und faellt hier NICHT durch.
				var apm = v.match( /(\d{1,2})\s*(am|pm)\b/i );
				if ( apm ) {
					th  = parseInt( apm[ 1 ], 10 );
					var ap2 = apm[ 2 ].toLowerCase();
					if ( 'pm' === ap2 && th < 12 ) { th += 12; }
					if ( 'am' === ap2 && 12 === th ) { th = 0; }
				} else {
					// "18 Uhr" / "18uhr" — deutsche Stunde mit dem vollen Wort "uhr" (kein
					// nacktes "h"), damit "1h30" nicht als Stunde "1" durchgeht.
					var uhr = v.match( /^(\d{1,2})\s*uhr\b/i );
					if ( uhr ) { th = parseInt( uhr[ 1 ], 10 ); }
				}
			}
			if ( th !== null && th >= 0 && th <= 24 && tmi >= 0 && tmi < 60 ) {
				if ( 24 === th && 0 === tmi ) { th = 0; } // "24:00" -> "00:00"
				else if ( th > 24 ) { th = th % 24; }
				return ( th < 10 ? '0' : '' ) + th + ':' + ( tmi < 10 ? '0' : '' ) + tmi;
			}
			return v;
		}
		if ( 'start_timezone' === key ) {
			// Befund 1-Nachfolge (2026-09-08): das Feld ist mit der lokalen Stadt vorbefuellt
			// ("Panama" statt "America/Panama"). Eine IANA-Kennung (mit "/") bleibt. Ein
			// Kurzwert wie "Chicago" ist mehrdeutig und wird NICHT still als IANA gespeichert —
			// facts behaelt die letzte gueltige Zone, bis das Modell die Aenderung aufloest
			// (sendChat traegt sie als Chat-Zeile; der Server normalisiert mit der echten Zone).
			if ( v.indexOf( '/' ) !== -1 ) { return v; }
			var curTz = ( facts && facts.start_timezone ) ? String( facts.start_timezone ) : '';
			return curTz;
		}
		if ( 'start_date' === key ) {
			if ( /^\d{4}-\d{2}-\d{2}$/.test( v ) ) { return v; }
			// "22. September 2026" | "September 22, 2026" | "22 Sep 2026"
			var md = v.match( /(\d{1,2})[.\-\/\s]\s*([A-Za-zäöüß]+)\s*\.?\s*(\d{4})/ )
			      || v.match( /([A-Za-zäöüß]+)\s+(\d{1,2})\s*,?\s*(\d{4})/ );
			if ( md ) {
				var day, monthName, year;
				if ( /\d/.test( md[ 1 ] ) ) {
					day = parseInt( md[ 1 ], 10 ); monthName = md[ 2 ].toLowerCase(); year = parseInt( md[ 3 ], 10 );
				} else {
					monthName = md[ 1 ].toLowerCase(); day = parseInt( md[ 2 ], 10 ); year = parseInt( md[ 3 ], 10 );
				}
				var month = WI_MONTH_MAP[ monthName ];
				if ( month && day >= 1 && day <= 31 && year >= 1900 && year <= 2100 ) {
					return year + '-' + ( month < 10 ? '0' : '' ) + month + '-' + ( day < 10 ? '0' : '' ) + day;
				}
			}
			return v;
		}
		return v;
	}
	function wipEditFactField( key, row, editLabel ) {
		var valEl = row.querySelector( '.wip-fact-val' );
		if ( ! valEl || row.querySelector( '.wip-fact-edit-input' ) ) { return; } // schon in Bearbeitung.
		// Dieselbe Sperre wie sendChat() selbst — ohne Zustimmung/Sicherheitscheck darf gar nicht
		// erst ein Eingabefeld aufgehen, sonst bliebe die Zeile ohne KI-Antwort stecken.
		if ( ! consentBox || ! consentBox.checked ) { wipPromptForConsent(); return; }
		if ( ! turnstileReady ) { setError( i18n.turnstile_wait ); return; }
		wipFactTooltipHide();
		var current  = facts[ key ] || '';
		// VV-LOK (2026-09-08): das Bearbeitungsfeld zeigt die lokalisierte Form (z. B.
		// "22. September 2026" statt "2026-09-22"), damit der Gastgeber versteht und editieren
		// kann, was er bestaetigt. facts[ key ] bleibt roh; die no-change-Erkennung unten
		// vergleicht deshalb die Anzeigeform, nicht den Rohwert.
		var currentDisplay = wipFactDisplayValue( key, current );
		var input    = document.createElement( 'input' );
		input.type      = 'text';
		input.className = 'wip-fact-edit-input';
		input.value      = currentDisplay;
		var wasHidden = valEl.hidden;
		valEl.hidden  = true;
		valEl.insertAdjacentElement( 'afterend', input );
		// Leichte, nicht blockierende Vorpruefung (Tobias: "ein Feld, das den Menschen aussperrt,
		// ist schlimmer als eines, das Unsinn annimmt" — die KI bleibt die eigentliche Instanz,
		// das hier ist nur ein Hinweis unter dem Feld, nie ein Blocker).
		var hint = document.createElement( 'p' );
		hint.className = 'wip-fact-edit-hint';
		hint.hidden = true;
		input.insertAdjacentElement( 'afterend', hint );
		function updateHint() {
			var v = input.value.trim();
			var msg = '';
			if ( 'start_time' === key && v ) {
				var looksDateish = /\d/.test( v ) && /\d{1,2}[.\-\/]\d{1,2}|:\d{2}|uhr|am\b|pm\b|montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag|jan|feb|mär|apr|mai|jun|jul|aug|sep|okt|nov|dez|january|february|march|april|may|june|july|august|september|october|november|december/i.test( v );
				if ( ! looksDateish ) { msg = i18n.fact_hint_start_time || ''; }
			} else if ( 'duration_minutes' === key && v ) {
				// VV-LOK: das Feld ist mit der lokalisierten Form vorbefuellt ("60 Minuten");
				// eine Zahl mit optionaler Einheit ist weiterhin ok, nur ein echter Fremdtext warnt.
				if ( ! /^\d+(\s*[a-zäöüß]+)?$/i.test( v ) ) { msg = i18n.fact_hint_duration || ''; }
			}
			hint.textContent = msg;
			hint.hidden = ! msg;
		}
		input.addEventListener( 'input', updateHint );
		updateHint();
		input.focus();
		input.select();

		var done = false;
		function finish( save ) {
			if ( done ) { return; }
			done = true;
			input.remove();
			hint.remove();
			if ( ! save ) { valEl.hidden = wasHidden; return; }
			var val = input.value.trim();
			// VV-LOK: no-change vergleicht die ANZEIGEform (die das Feld vorbefuellt) — sonst
			// wuerde jeder unveraenderte Save auf "60 Minuten" als Aenderung von "60" gezahlt.
			if ( val === currentDisplay ) { valEl.hidden = wasHidden; return; }

			// Sichtbare Chat-Zeile bauen — dieselbe Sprache, die der Host schon eingestellt hat.
			var labelEl = row.querySelector( '.wip-fact-key [data-i18n]' );
			var label = labelEl ? labelEl.textContent : key;
			// Steht der Stift in einer ANDEREN Zeile als sein Feld (Uhrzeit in der Termin-Zeile),
			// traegt der Stift seine eigene Beschriftung — sonst stuende "Datum geaendert zu: 19:00".
			if ( editLabel ) { label = editLabel; }
			var msg = ( '' === val )
				? ( i18n.fact_edit_cleared_msg || '{field} cleared' ).split( '{field}' ).join( label )
				: ( i18n.fact_edit_changed_msg || '{field} changed to: {value}' ).split( '{field}' ).join( label ).split( '{value}' ).join( val );

			// =====================================================================================
			// WAS ER TIPPT, IST DER WERT (Tobias 2026-08-05, Befund 2).
			//
			// Hier stand bisher ausdruecklich: "Vorlaeufig anzeigen — OHNE facts[key] anzufassen."
			// Der Wert reiste also NUR als Chat-Satz mit, und ob er ankam, entschied das Modell.
			// Im Browser gemessen (05.08., zwei Laeufe): bei "Thema: Sauerteig ohne
			// Kuechenmaschine" behielt das Modell seine EIGENE Formulierung, bei "Termin:
			// 8. September" trug es gar nichts ein. Von Hand gesetzt war damit nichts — und ein
			// Schutz fuer einen Wert, der nie ankommt, sperrt das Feld nur leer zu.
			//
			// Also umgekehrt: sein Wert geht SOFORT in die Fakten und reist als Fakt mit, der
			// Server schuetzt ihn dort, und der alte Wert reist als Rueckfall daneben (human_prev)
			// — falls die Pruefung sagt, dass der neue kein lesbarer Termin ist.
			// =====================================================================================
			wipHumanPrev[ key ] = current;
			// VV-LOK-FIX (Befund 1): in facts landet die ROH-Normalform (nicht die lokalisierte
			// Anzeigeform aus dem Feld) — duration -> Zahl, start_date -> ISO, start_time -> HH:MM.
			facts[ key ] = wipFactEditToRaw( key, val );
			wipMarkHumanSet( key );

			valEl.hidden = false;
			valEl.textContent = '' === val ? '—' : val;
			row.classList.add( 'wip-fact-pending' );
			// Die kombinierte Termin-Zeile sofort nachziehen (Befund B9): sonst stuende nach dem
			// Speichern der Uhrzeit nur "19:00" in der Zeile, ohne Tag und Zeitzone.
			if ( 'start_date' === key || 'start_time' === key || 'start_timezone' === key ) {
				wipScheduleLineApply();
			}

			sendChat( msg, function () {
				// Nach der Antwort (angenommen oder abgelehnt/nachgefragt): die Zeile ehrlich auf
				// das setzen, was facts WIRKLICH enthaelt — nie auf das nur Eingetippte. Deckt
				// beide Faelle: die KI hat es uebernommen (updateFacts hat facts[key] und die Zeile
				// schon aktualisiert) ODER sie hat es NICHT uebernommen (facts[key] unveraendert,
				// die vorlaeufige Anzeige muss wieder weg).
				row.classList.remove( 'wip-fact-pending' );
				var real = facts[ key ] || '';
				valEl.textContent = real || '—';
				row.classList.toggle( 'is-set', !! real );
				var chk = row.querySelector( '.wip-fact-check' );
				if ( chk ) { chk.textContent = real ? '✓' : '○'; }
				if ( 'start_date' === key || 'start_time' === key || 'start_timezone' === key ) {
					wipScheduleLineApply();
				}
			} );
		}
		input.addEventListener( 'keydown', function ( e ) {
			if ( 'Enter' === e.key ) { e.preventDefault(); finish( true ); }
			else if ( 'Escape' === e.key ) { e.preventDefault(); finish( false ); }
		} );
		input.addEventListener( 'blur', function () { finish( true ); } );
	}

	document.querySelectorAll( '.wip-fact-edit' ).forEach( function ( btn ) {
		var row = btn.closest( '.wip-fact-row' );
		if ( ! row ) { return; }
		// Der Stift darf ein ANDERES Feld bearbeiten als die Zeile traegt (Befund B9): die
		// Uhrzeit hat ihren eigenen Stift in der Termin-Zeile, damit Datum, Uhrzeit und Zeitzone
		// nicht drei Zeilen brauchen. Ohne data-wip-fact gilt wie bisher das Feld der Zeile.
		var key = btn.getAttribute( 'data-wip-fact' ) || row.getAttribute( 'data-fact' );
		if ( ! key ) { return; }
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			// Beschriftung des Feldes, das dieser Stift wirklich bearbeitet (siehe oben). Der
			// aria-Text lautet "Bearbeiten: Uhrzeit" — fuer den Chat-Satz bleibt nur "Uhrzeit".
			var own = '';
			if ( btn.getAttribute( 'data-wip-fact' ) ) {
				own = String( btn.getAttribute( 'aria-label' ) || '' );
				var pre = ( i18n && i18n.fact_edit ) ? String( i18n.fact_edit ) : '';
				if ( pre && 0 === own.indexOf( pre + ':' ) ) { own = own.slice( pre.length + 1 ).replace( /^\s+/, '' ); }
			}
			wipEditFactField( key, row, own );
		} );
	} );

	langSelect.addEventListener( 'change', function () {
		// AA (Tobias 2026-07-30): a change fired by the host's OWN click always wins from here on
		// — updateFacts() above stops pulling the dropdown along once this is true.
		wipLangManuallySet = true;
		facts.language = langSelect.value;
		// GESPRÄCHSSPRACHE (Tobias 2026-10-01): die eigene Wahl auch serverseitig merken, damit
		// die Themenvorschlaege und alles, was den Server ohne Browser-Signal erreicht, derselben
		// Sprache folgen. Ohne diese Zeile blieb der Server auf seinem Rueckfall stehen.
		setConversationLangCookie( langSelect.value );
		// Die dritte Umgehung (Tobias 2026-08-05, Befund 2): auch die Sprachauswahl schreibt
		// direkt in facts. wipLangManuallySet haelt nur die AUSWAHLBOX fest; ohne die Zeile hier
		// duerfte das Modell facts.language weiterhin still umstellen.
		wipMarkHumanSet( 'language' );
		// Was der Gastgeber selbst gewaehlt hat, bleibt OHNE Zusatz (Tobias 12.08.2026) — der
		// Quellen-Baustein muss hier also weg, sonst behauptet die Zeile weiter "erkannt", wo
		// jemand entschieden hat. wipShowLanguageRow(..., '') setzt Haekchen, Wert und leere
		// Quelle in einem Zug; die Zeile startet seit dieser Fassung leer.
		wipShowLanguageRow( langSelect.value, '' );
		wipRestartMicIfRecording();
		// 6a (2026-08-26): die Sprache ist Teil des Winkel-Fingerprints — ein Sprachwechsel
		// muss also einen Neufetch der Winkel in der neuen Sprache ausloesen. Der Fingerprint
		// enthaelt langSelect.value, also entscheidet wipMaybeFetchDirections() selbst, ob
		// wirklich neu abgeleitet wird (unveraenderte Sprache -> kein Doppel-Fetch).
		wipMaybeFetchDirections();
	} );

	// "Wechselt er die Auswahl, wechselt die Erkennung mit — auch mitten im Gespraech" (Tobias
	// 2026-07-30, shared by both language controls now — the webinar-language dropdown above
	// AND the E-030 dictation-language select): laeuft das Diktat gerade, mit der neuen Sprache
	// neu starten. Der bereits erkannte Text bleibt stehen (dieselbe Basis-Regel wie beim Stop).
	function wipRestartMicIfRecording() {
		if ( ! mic.recording ) { return; }
		// Record path: the language choice applies at transcription time (auto-detect, or the
		// pinned language passed to Whisper), so there is nothing live to restart.
		if ( mic.mode === 'recorder' ) { return; }
		var keepBase = chatInput.value || '';
		finalizeMicStop();
		window.setTimeout( function () {
			mic.finals = [];
			mic.interim = '';
			mic.pendingFinish = false;
			mic.base = keepBase;
			mic.lastText = keepBase;
			setMicRecording( true );
			if ( ! startMicRecognition() ) { setMicRecording( false ); }
		}, 500 );
	}

	// E-029: a tapped chip (flat "options") or a submitted grouped "ask" both call this with the
	// resulting message already built — same request path as typing + Send, just without the
	// detour through the textarea.
	// Tobias 2026-07-31 (harter Befund am Stift): "es gibt einen Weg, auf dem von Hand gesetzte
	// Werte uebergeben werden — pruef, ob das schon laengst da ist." Genau das ist sendChat()
	// selbst (schon der Weg fuer Chip-Klicks, siehe fromChip). onSettled ist die einzige
	// Erweiterung — ein optionaler Abschluss-Haken, den der Stift-Editor unten braucht, um die
	// Zeile NACH der KI-Antwort ehrlich auf das zu setzen, was facts wirklich enthaelt (egal ob
	// die KI die Aenderung angenommen oder nachgefragt hat). Kein neues Bauteil, nur ein Hinweis
	// "ich bin fertig" fuer einen Aufrufer, der auf das Ergebnis warten muss.
	// E-064: Vergleicht den neuen Zug mit dem letzten EIGENEN Zug des Gastgebers. Bewusst
	// grosszuegig verglichen (Klein-/Grossschreibung, mehrfache Leerzeichen und Satzzeichen
	// am Ende egal), damit 'Titel anders' und 'titel anders.' als dasselbe zaehlen — es geht
	// um den Menschen, der zum zweiten Mal dasselbe sagt, nicht um Zeichengleichheit.
	function wipIsSameAsLastUserTurn( text ) {
		function norm( s ) {
			return String( s || '' ).toLowerCase().replace( /\s+/g, ' ' ).replace( /[.!?,;:\s]+$/, '' ).trim();
		}
		var cur = norm( text );
		if ( ! cur ) { return false; }
		for ( var i = history.length - 1; i >= 0; i-- ) {
			if ( history[ i ] && 'user' === history[ i ].role ) {
				return norm( history[ i ].content ) === cur;
			}
		}
		return false;
	}

	// GETIPPTE FLUSS-ANTWORTEN (Tobias 2026-09-15): Der Host tippt "weiter zur webseite"
	// in das Chat-Feld, statt den Chip zu klicken. Vorher ging der Text als normaler Zug
	// ans Modell (sendChat), das Modell antwortete "Gut, dann schreibe ich dir jetzt die
	// Texte." — und es passierte nichts; der Host wiederholte es und es hing. Dieser Router
	// faengt genau die Saetze ab, mit denen die gerade OFFENE Wahl als Klick beantwortet
	// wuerde, und stoesst denselben Ablauf an wie der Chip. Er greift NUR, solange die
	// jeweilige Wahl wirklich offen ist — "offen" sagt allein das DOM (die Chip-Zeile bzw.
	// die Freigabe existiert), keine zweite Wahrheit. Freier Chat wird nie entfuehrt: ohne
	// offene Wahl liefert er '' zurueck und der Text geht unveraendert ans Modell.
	// (wipMoreTextsPath ist KEIN Offen-Signal — es wird erst beim Waehlen gesetzt.)
	function wipRouteFlowPhrase( text ) {
		function norm( s ) {
			return String( s || '' ).toLowerCase().replace( /\s+/g, ' ' ).replace( /[.!?,;:\s]+$/, '' ).trim();
		}
		var t = norm( text );
		if ( ! t ) { return ''; }
		// Der "Noch ein Text?"-Chip (wipRenderMoreTextsChoices) traegt data-i18n am Button:
		// existiert der passende Button, ist genau dieser Weg offen.
		function moreTextsBtn( key ) {
			var row = chatLog.querySelector( '.wip-more-texts' );
			if ( ! row ) { return null; }
			var btns = row.querySelectorAll( 'button[data-i18n="' + key + '"]' );
			return btns.length ? btns[ 0 ] : null;
		}
		// Freigabe "Passt das?" (wipRenderAcceptChoices): offen = das .wip-accept-Element steht.
		var acceptOpen = !! chatLog.querySelector( '.wip-accept' );

		if ( moreTextsBtn( 'more_texts_web' ) ) {
			var webPhrases = [ 'weiter zur webseite', 'zur webseite', 'weiter', 'continue to the website', 'to the website', 'website' ];
			if ( webPhrases.indexOf( t ) !== -1 ) { return 'more_texts_web'; }
		}
		if ( moreTextsBtn( 'more_texts_email' ) ) {
			var emailPhrases = [ 'per e-mail', 'per email', 'email', 'mail' ];
			if ( emailPhrases.indexOf( t ) !== -1 ) { return 'more_texts_email'; }
		}
		if ( moreTextsBtn( 'more_texts_yes' ) ) {
			var yesPhrases = [ 'noch ein text', 'noch einen text', 'another text', 'noch einen' ];
			if ( yesPhrases.indexOf( t ) !== -1 ) { return 'more_texts_yes'; }
		}
		if ( acceptOpen ) {
			var acceptPhrases = [ 'passt', 'passt so', 'sieht gut aus', 'looks good', 'ok' ];
			if ( acceptPhrases.indexOf( t ) !== -1 ) { return 'accept'; }
		}
		return '';
	}

	function sendChat( overrideText, onSettled, opts ) {
		// BONUS-INTERVIEW (Tobias 2026-09-11): opts.hidden = der stille Start-Zug. Der Text
		// reist zum Modell ("Host sagt gerade: ..."), wird aber NICHT als Sprechblase gezeigt
		// und NICHT in den Verlauf gelegt — sonst stuende nach einem Neuladen ein Satz im Chat,
		// den der Host nie gesagt hat. Alle uebrigen Aufrufer uebergeben kein opts.
		var wipOpts   = ( opts && 'object' === typeof opts ) ? opts : {};
		var wipHidden = !! wipOpts.hidden;
		// Der letzte Zug ist der, auf dessen Antwort handleChatResponse() jetzt wartet.
		wipLastTurnHidden = wipHidden;
		// Der gesperrte Nachweis steht VOR der Zustimmung: ein Haekchen zu setzen bringt nichts,
		// solange von hier gar nichts hinausgeht. Sonst schickte der Riegel den Gastgeber zum
		// Haekchen, das er laengst gesetzt hat — genau die Sackgasse, die am 13.08. eine halbe
		// Stunde gekostet hat.
		if ( turnstileBlocked ) {
			wipShowTurnstileBlocked();
			if ( onSettled ) { onSettled( false ); }
			return;
		}
		if ( ! consentBox || ! consentBox.checked ) {
			wipPromptForConsent();
			if ( onSettled ) { onSettled( false ); }
			return;
		}
		if ( ! turnstileReady ) {
			setError( i18n.turnstile_wait );
			if ( onSettled ) { onSettled( false ); }
			return;
		}
		var fromChip = ( 'string' === typeof overrideText );
		var text = fromChip ? overrideText.trim() : chatInput.value.trim();
		if ( ! text ) {
			// (Tobias 2026-08-28): the send arrow is grey + dead while empty, so this path is
			// normally unreachable. Silently do nothing — no red "write something first" line.
			if ( onSettled ) { onSettled( false ); }
			return;
		}
		setError( '' );
		// WER SENDET, WILL DEN VERLAUF SEHEN (Tobias 2026-12-03, Phase 7): der erste Screen
		// steht oben, damit die Frage ganz da ist. Mit dem ersten Zug heftet der Verlauf
		// wieder an, sonst stuende die eigene Nachricht unter dem Rand.
		wipChatPinned = true;
		// GETIPPTE FLUSS-ANTWORTEN (Tobias 2026-09-15): der Router muss VOR
		// clearInlineChoices()/wipHideAccept() laufen, sonst ist die offene Wahl schon aus dem
		// DOM und der "Offen"-Check fande nichts. Ein versteckter Bonus-Start-Zug ist nie eine
		// Host-Eingabe und wird uebersprungen. Greift der Router, steht die User-Bubble trotzdem
		// (der Host hat es getippt), nur das Modell sieht es nicht — kein Zug, keine Kosten.
		if ( ! wipHidden ) {
			var wipFlowRoute = wipRouteFlowPhrase( text );
			if ( wipFlowRoute ) {
				addBubble( 'user', text );
				history.push( { role: 'user', content: text } );
				if ( ! fromChip ) {
					chatInput.value = '';
					chatInput.style.height = 'auto';
				}
				wipSyncSendButton();
				// Dieselbe Aufraeumung wie beim Chip-Klick: die beantwortete Wahl-Zeile weg.
				clearInlineChoices();
				// DER FLUSS ERFAHRT VOM KLICK (Tobias 2026-10-06, live gemessen): dieser
				// Seiten-eigene Chip ("Noch ein Text?") meldete dem Relay NICHTS — der Host
				// klickte "Nein – weiter zur Webseite", und der Fluss sprang stattdessen
				// mitten in den Termin-Schritt (mit Sprachmix). Jetzt reist der Klick mit,
				// wie bei jedem Modell-Chip.
				wipNoteFlowChoice( text );
				if ( 'accept' === wipFlowRoute ) {
					wipAcceptInvitation();
				} else if ( 'more_texts_web' === wipFlowRoute ) {
					wipOnMoreTextsWeb();
				} else if ( 'more_texts_email' === wipFlowRoute ) {
					wipOnMoreTextsEmail();
				} else if ( 'more_texts_yes' === wipFlowRoute ) {
					wipOnMoreTextsYes();
				}
				wipSaveSession();
				if ( onSettled ) { onSettled( true ); }
				return;
			}
		}
		// P2 v4.0: die zuletzt angebotene Wahl noch festhalten, BEVOR sie unten geleert wird —
		// sie gehoert zum Stand von vorhin und muss beim "Schritt zurueck" wieder erscheinen.
		var wipPrevOptions = lastOptions;
		var wipPrevAsk = lastAsk;
		clearInlineChoices();
		// ALLES IN DEN CHAT (2026-09-09): eine offene Freigabe-Frage ("Passt das?") gehoert
		// zum beantworteten Stand — wer stattdessen frei tippt, hat sich anders entschieden.
		wipHideAccept();
		// SORTEN-FRAGE DARF ZURUECKKOMMEN (Tobias 2026-09-10, gemessen): Der Merker
		// wipTypeAsked war ein Einmal-Schalter. Hat der Assistent die Sorten-Frage gezeigt
		// (z. B. etwas zu frueh mit ready=true), der Host tippt aber statt eine Sorte zu
		// waehlen weiter, blieb er fuer IMMER true — danach konnte die Sorten-Frage nie mehr
		// erscheinen. Folge: Der Assistent kuendigt an "Ich schreibe dir jetzt die Texte",
		// die Seite zeigt aber keine Chips und es kommt nichts. Jeder neue Host-Zug setzt den
		// Merker zurueck; die Frage kommt so beim naechsten ready=true wieder. Innerhalb eines
		// Zuges bleibt sie einmalig (der Antwort-Handler ruft wipAskTypeQuestion nur einmal).
		wipTypeAsked = false;
		// Abzug erst hier, nach clearInlineChoices(): so zaehlt bubbleCount nur echte
		// Sprechblasen, keine Knopfreihe, die es gleich ohnehin nicht mehr gibt. Der stille
		// Bonus-Start-Zug kennt keinen Schritt zurueck — er kommt nicht in den Verlauf.
		if ( ! wipHidden ) { wipPushBackState( text, wipPrevOptions, wipPrevAsk ); }
		// Die zuletzt angebotene Wahl ist jetzt beantwortet (per Chip oder frei getippt) — egal wie,
		// sie gehoert nicht mehr in den gespeicherten Zustand (sonst zeigt ein Reload nach dieser
		// Antwort weiterhin die schon beantworteten Chips).
		lastOptions = null;
		lastAsk = null;
		wipRevealAfterFirstTurn();
		// Tobias 2026-08-05: ERST sichern, DANN leeren. Eine Gastgeberin hatte 150 Woerter
		// diktiert, bekam "Das kam leider nicht sauber an" und ihr Text war weg — zweimal
		// hintereinander. Das Feld wird weiter unten geleert; von hier an gibt es eine Kopie,
		// die im Fehlerfall zurueckgelegt werden kann.
		var wipSentText = text;
		// Pruefer-Befund #1 (2026-09-11): ein VERBORGENER Zug (Bonus-Start) traegt keinen Text,
		// den der Host getippt hat. Sein interner Trigger-Satz darf deshalb NIE ins Eingabefeld
		// zurueckwandern — sonst stuende dort ein englischer Satz, den der Host ahnungslos als
		// eigene Nachricht abschicken koennte. Fuer sichtbare Zuege bleibt alles wie bisher.
		function wipRestoreTurnText() {
			if ( wipHidden ) { return; }
			chatInput.value = wipSentText;
		}
		// E-064: Ist das woertlich dieselbe Nachricht wie der letzte eigene Zug, dann steckt
		// er fest — das Barometer darf dafuer nicht steigen (Klemme in
		// updateQualityBarometer()). MUSS vor dem history.push() unten stehen, sonst
		// vergleicht sich der Zug mit sich selbst und jeder Zug waere eine Wiederholung.
		var wipIsRepeatTurn = wipIsSameAsLastUserTurn( text );
		// Der stille Bonus-Start-Zug bleibt unsichtbar und verlaesst den Verlauf nicht —
		// sonst stuende er nach einem Neuladen als Satz des Hosts im Chat.
		var wipUserRow = null;
		if ( ! wipHidden ) {
			wipUserRow = addBubble( 'user', text );
			history.push( { role: 'user', content: text } );
			// DAS ECHO GIBT DER RELAY (Vertrag 1.3, seit Stufe 1c und 8d): `say` beginnt mit
			// dem Echo des Registers, fuer JEDES Feld, auch `bonus`. Die Seite zeichnet es
			// deshalb NICHT mehr selbst — sonst stand die Antwort bei `bonus` zweimal
			// (Waechterin 05.12.2026, 3 von 3 Bildern). Nur eine Stelle sagt es.
		}
		if ( ! fromChip ) {
			chatInput.value = '';
			chatInput.style.height = 'auto';
		}
		chatSend.disabled = true;
		// Ein Zug laeuft (Tobias 2026-12-01): der Sender bleibt bedienbar, damit die naechste
		// Nachricht in die Schlange gehen kann. Die Sperre oben gilt nur fuer den Moment des
		// Absendens; wipSyncSendButton rechnet sie gleich neu.
		wipTurnBusy = true;
		wipSyncSendButton();
		// SELBST-START AUF "TEXTE BITTE" (THEMA-wi-prompter-fortschritt-ehrlich, 2026-09-08):
		// Der gemessene Fehlschlag vom 08.09. — der Assistent kündigte die Texte an ("ich
		// schreibe dir jetzt die Einladungstexte"), die Seite schrieb aber nichts, und erst ein
		// manuelles "texte bitte" stiess einen weiteren leeren Chat-Zug an. Wer jetzt explizit
		// die Texte verlangt und genug Fakten hat, bekommt sie bestimmt. ALLES IN DEN CHAT
		// (2026-09-09): statt des Auto-Starts fragt der Chat jetzt zuerst die Sorte (Chips),
		// sofern sie noch nicht gewaehlt ist — danach schreibt die Seite selbst los.
		// THEMA-eine-frage-zur-zeit (2026-09-09): auch ein explizites "texte bitte" zeigt die
		// Sorten-Frage NUR, wenn der Assistent fertig gefragt hat (wipModelReady). Hat er eine
		// offene Frage, geht der Text als normaler Zug ans Modell — die offene Frage wird nie
		// still uebersprungen, sonst entsteht die Doppelfrage von neuem.
		if ( wipIsWriteIntent( text ) && wipModelReady && wipCanAskType() ) {
			if ( wipAutoStartChannel() ) { return; }
		}
		// ALLES IN DEN CHAT (2026-09-09): nach [Nochmal aendern] ist dieser Zug der
		// Ueberarbeiten-Wunsch (wipRefinePending), kein Modell-Zug — der Text wird als
		// User-Bubble oben schon gezeigt, hier wird nur der Refine-Lauf angestossen.
		if ( wipRefinePending ) {
			wipRefinePending = false;
			wipRunRefine( text );
			return;
		}
		wipShowThinking();

		// BILDER (Tobias 05.08.2026): ERST sichern, DANN leeren — genau wie bei wipSentText ein paar
		// Zeilen darueber, und aus demselben Grund. Die Leiste ist ab jetzt leer, weil die Bilder
		// unterwegs sind; geht der Zug schief und sein Text kommt zurueck ins Eingabefeld, kommen
		// sie mit zurueck (wipRestoreTurnImages(), auf JEDEM Fehlerweg).
		// Damit reist jedes Bild GENAU EINMAL mit und nicht bei jedem folgenden Zug erneut — der
		// teuerste denkbare Fehler an dieser Stelle, Bilder kosten ein Vielfaches von Text.
		var wipTurnImages = wipImages.slice();
		if ( wipTurnImages.length ) {
			wipImages = [];
			wipRenderImages();
		}

		// Die Rueckgabe, EINE Stelle fuer alle Fehlerwege (Pruefer-Befund 05.08.).
		//
		// Vorher hing sie an zwei der drei Ausgaenge und stand unter der Bedingung
		// "! wipImages.length". Beides war falsch:
		//   — der dritte Ausgang (data.success falsch: Relay-Zeitueberschreitung, quota_exceeded,
		//     429, 413) gab weder Text noch Bilder zurueck. Der Gastgeber sah eine Fehlerzeile, die
		//     Kaertchen waren weg, die Bilder nie angekommen — bei der Zeitueberschreitung war
		//     sogar schon bezahlt.
		//   — heftet er waehrend des laufenden Zuges ein neues Bild an, ist wipImages nicht mehr
		//     leer, und die Rueckgabe waere uebersprungen worden: die abgeschickten Bilder still weg.
		// Jetzt werden sie VORANGESTELLT (sie waren zuerst da) und was er inzwischen angeheftet hat
		// bleibt stehen. Doppelt kann nichts werden: wipTurnImages wird danach geleert.
		function wipRestoreTurnImages() {
			if ( ! wipTurnImages.length ) { return; }
			wipImages = wipTurnImages.concat( wipImages );
			wipTurnImages = [];
			wipRenderImages();
		}

		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_chat' );
		payload.append( 'nonce', nonce );
		payload.append( 'message', text );
		payload.append( 'history', JSON.stringify( wipHistoryForRequest() ) );
		payload.append( 'facts', JSON.stringify( facts ) );
		payload.append( 'language', wipContentLanguage() );
		payload.append( 'role', roleInput ? roleInput.value : 'own' );
		payload.append( 'learn_consent', '1' );
		wipAppendTestMarker( payload );
		// Tobias 2026-08-05 (Befund 2): welche Werte vom Menschen kommen. Der Server schuetzt sie
		// beim Merge und schickt die Liste geprueft zurueck.
		payload.append( 'human_set', JSON.stringify( wipHumanSetToList() ) );
		// DER FLUSS (Phase 2a, Tobias 2026-10-06): der Chip-Klick reist mit — wie pending_field
		// daneben, dasselbe Muster. Der Server rechnet damit den Schritt fort, statt ihn zu
		// erraten. Ein verborgener Zug ist keine Host-Wahl und meldet darum nichts.
		payload.append( 'flow_step', wipHidden ? '' : ( wipFlowStep || '' ) );
		payload.append( 'flow_choice', wipHidden ? '' : ( wipFlowChoice || '' ) );
		// DIE OFFENEN SCHLUESSEL DES REGISTERS (Tobias 2026-12-03): die Pflichtliste im
		// Prompt begann immer mit `topic`, waehrend das Register (etwa `ergebnis`) einen
		// anderen Schritt offen hat — Zeile und Frage nannten verschiedene Schritte. Der
		// erste offene Eintrag der LETZTEN Fluss-Antwort reist mit; der Server stellt seine
		// Schluessel vor die festen fuenf. Leer oder fehlend heisst: Liste wie bisher.
		var wipFlowOffen = ( window.WIFlow && window.WIFlow.state && window.WIFlow.state.flow )
			? window.WIFlow.state.flow
			: wipFlow;
		var wipFlowOffenKeys = ( wipFlowOffen && wipFlowOffen.offen && wipFlowOffen.offen.length
			&& wipFlowOffen.offen[ 0 ] && wipFlowOffen.offen[ 0 ].keys )
			? wipFlowOffen.offen[ 0 ].keys
			: [];
		payload.append( 'flow_offen', JSON.stringify( wipFlowOffenKeys ) );
		// WAS DER SCHRITT SCHREIBEN DARF (H5, Architektur 2026-12-04): der Relay liefert die
		// Liste mit der Position (`flow.schreibt`). Der Server laesst auf einem Zug mit
		// Chip-Wahl nur diese Schluessel durch. Gemessen: eine Antwort auf `participant_goal`
		// landete zusaetzlich in `offer`, `opening_hook` und `goal`.
		var wipFlowSchreibt = ( wipFlowOffen && wipFlowOffen.schreibt && wipFlowOffen.schreibt.length )
			? wipFlowOffen.schreibt
			: [];
		payload.append( 'flow_schreibt', JSON.stringify( wipFlowSchreibt ) );
		// SIGNALE (Tobias 2026-10-06): was der Browser WEISS und nicht in den Fakten steht.
		// Ohne sie kann der Relay `texte` nie als erledigt sehen und bleibt dort stehen
		// (Pruefer-Fund 2). Nur echte Kennzeichen, keine Texte.
		//
		// Pruefer-Fund A/B (2026-10-06, gemessen): hier standen zuerst die FALSCHEN Variablen.
		// `handoff_shown` griff auf wipGoldFired — das ist „Texte angenommen" (wipFireGold),
		// nicht „Uebergabe gezeigt"; dadurch galt `uebertragen` schon nach dem Gold als fertig
		// und die Position sprang an der Uebergabe-Stufe vorbei. Richtig ist wipHandoffOpened,
		// das genau beim Zeigen der Tafel/des Dialog-Zwischenschritts gesetzt wird.
		// `connected` griff auf wipConnectStarted — das ist der START des Dialogs, lange
		// bevor eine Adresse genannt ist. Es gibt im Browser keine Abschluss-Marke fuer
		// „verbunden"; darum wird das Signal hier NICHT gesetzt (der Server nimmt dann die
		// Fakten, die wirklich vorliegen). Der Signale-Name bleibt im Vertrag, damit die
		// Tueren ihn einheitlich fuellen koennen, sobald es die Marke gibt.
		payload.append( 'flow_signals', JSON.stringify( {
			texts_ready: !! lastContent,
			handoff_shown: !! wipHandoffOpened,
		} ) );
		// Die Sitzungs-Kennung (Tobias 2026-10-06): ohne sie konnte der Relay keine Position
		// erinnern und eine Wahl hielt nur einen Zug. Traegt nichts ausser sich selbst.
		payload.append( 'flow_session', wipFlowSessionId() );
		// Vom Host getippte Wege liest der Server selbst aus der Nachricht; ein einmal
		// gemeldeter Klick gilt genau fuer diesen einen Zug.
		// FUER DEN FEHLERFALL MERKEN (Tobias 2026-12-03): gleich werden Schritt und Chip
		// geleert. Ein erneuter Sendeversuch braucht beide wieder, sonst verliert der Fluss
		// die Wahl dieses Zuges.
		wipRememberFailedTurn( text, wipFlowStep, wipFlowChoice, wipPendingField );
		wipFlowStep = '';
		wipFlowChoice = '';
		// BONUS-INTERVIEW (Tobias 2026-09-11): solange das Interview laeuft, traegt JEDER Zug
		// dieses Flag — der Server haengt dann den Bonus-Block an den Chat-Zusatz an (nur
		// diese Seite, nicht Relay/Backend/MCP). Danach wieder leer.
		payload.append( 'bonus_phase', wipBonusActive ? '1' : '' );
		// Nur in dem Zug, in dem der Stift benutzt wurde: welche Felder er gerade geaendert hat
		// und was vorher darin stand. Der Server prueft genau diese und hat einen Rueckfall.
		var wipPrevKeysSent = Object.keys( wipHumanPrev );
		if ( wipPrevKeysSent.length ) {
			payload.append( 'human_prev', JSON.stringify( wipHumanPrev ) );
			wipHumanPrev = {};
		}
		if ( pdfText ) { payload.append( 'pdf_text', pdfText ); }
		// EINLADUNGSTEXTE v4.1 (Tobias 2026-08-05): die im Hintergrund geholten Fragen reisen im
		// naechsten Zug EINMAL mit und werden danach geleert — sie sind ein Vorschlag fuer diesen
		// einen Zug, kein Dauergast im Prompt. Was der Gastgeber davon abhakt, steht danach in
		// facts.audience_questions und geht ohnehin mit den Fakten mit.
		if ( wipAudienceQuestionsFound.length ) {
			payload.append( 'audience_questions_found', JSON.stringify( wipAudienceQuestionsFound ) );
			wipAudienceQuestionsFound = [];
		}
		// P-84-1 (Tobias 2026-08-04): Diese Seite laeuft auf Panama-Zeit, nicht auf der des
		// Gastgebers. Sein eigener Rechner kennt beides sicher. Die Zeitzonen-Kennung ist der
		// groessere Wert: aus ihr laesst sich sein Datum ableiten, umgekehrt nicht — und ein
		// Webinar muss spaeter in SEINER Zeitzone angelegt werden, nicht in Panama. Sein Datum
		// geht als Rueckfall mit, fuer den Fall dass der Server die Kennung nicht kennt.
		// Alles in try/catch: faellt hier etwas aus, geht die Nachricht trotzdem raus.
		try {
			var wipNow = new Date();
			var wipTz  = ( window.Intl && Intl.DateTimeFormat )
				? ( Intl.DateTimeFormat().resolvedOptions().timeZone || '' )
				: '';
			if ( wipTz ) { payload.append( 'client_tz', wipTz ); }
			payload.append( 'client_date', wipNow.getFullYear() + '-' +
				String( wipNow.getMonth() + 1 ).padStart( 2, '0' ) + '-' +
				String( wipNow.getDate() ).padStart( 2, '0' ) );
		} catch ( e ) {}
		// JEDER ZUG TRAEGT DAS AKTUELLE TOKEN (Tobias 2026-11-28): vorher reiste es nur beim
		// allerersten Zug mit, danach nie wieder. `cf_turnstile_first` bleibt fuer eine alte,
		// zwischengespeicherte Seite im Feld, die Torwache entscheidet ohnehin serverseitig.
		payload.append( 'cf_turnstile_first', '1' );
		payload.set( 'cf_turnstile_token', turnstileToken || '' );

		// =====================================================================================
		// Tobias 2026-08-05 — der stille zweite Anlauf.
		//
		// Gemessene Ursache (20 nachgestellte Zuege auf Staging, 05.08.): in 10 von 10
		// Fehlschlaegen antwortete das Modell in ganz normaler Prosa OHNE die verlangte
		// JSON-Huelle — nie abgeschnitten (104 bis 592 Ausgabe-Tokens von 8000 erlaubten). Kurze
		// Zuege spaet im Gespraech traf es am haertesten ("Titel anders": 5 von 5). Der Server
		// birgt solche Antworten jetzt selbst (wi_prompter_rescue_plain_prose_answer) und setzt
		// `retryable` nur noch, wenn wirklich nichts zu retten war. Genau dann — und genau
		// EINMAL — geht derselbe Zug still noch einmal raus: der Besucher sieht nur, dass es
		// einen Moment laenger dauert, seine Sprechblase steht schon, der Verlauf bleibt gleich.
		// Kein Schleifenrisiko: fire(true) kann sich nicht selbst noch einmal aufrufen.
		// =====================================================================================
		// Hoechstens EINE frische Pruefnummer je Zug — sonst koennten sich Holen und Senden
		// gegenseitig endlos aufrufen, falls der Server dauerhaft 403 antwortet.
		var wipNonceRefreshedThisTurn = false;
		// Genau EIN zweiter Anlauf, wenn die Torwache das Token ablehnt (Tobias 2026-11-28).
		var wipTurnstileGateRetried = false;
		function fire( isRetry ) {
			// OHNE TOKEN ERST EINES HOLEN (Tobias 2026-11-28): hoechstens fuenf Sekunden. Kommt
			// keines, geht der Zug trotzdem raus — der Server entscheidet, und ein Ausfall bei
			// Cloudflare blockiert niemanden (wi_prompter_turnstile_verify).
			if ( turnstileSiteKey && ! turnstileToken && ! turnstileBlocked ) {
				return turnstileRequestToken( 5000 ).then( function () {
					return wipFireRequest( isRetry );
				} );
			}
			return wipFireRequest( isRetry );
		}

		function wipFireRequest( isRetry ) {
			// Das Token reist mit JEDEM Zug, auch beim stillen zweiten Anlauf (Tobias 2026-11-28).
			payload.set( 'cf_turnstile_token', turnstileToken || '' );
			var opts;
			if ( wipTurnImages.length ) {
				// BILDER: nur DANN wird die Anfrage mehrteilig. Ohne Bild bleibt unten alles Zeichen
				// fuer Zeichen wie bisher — wer keine Bilder anheftet, merkt von diesem Umbau nichts.
				//
				// Die Bilder gehen als echte Dateien mit, nicht als base64 im Formularfeld: in einer
				// x-www-form-urlencoded-Anfrage wuerde base64 erst um ein Drittel wachsen und dann
				// noch einmal, weil '+' und '/' darin je drei Zeichen werden. Aus 3 MB Bild waeren
				// gut 5 MB Anfrage geworden, bei drei Bildern 15 — und PHP wirft eine Anfrage ueber
				// post_max_size KOMPLETT weg, samt Nachricht und Pruefnummer.
				//
				// KEIN Content-Type von Hand: den setzt der Browser mitsamt Trennmarke selbst. Wer
				// ihn hier setzt, zerreisst die Anfrage.
				var fd = new FormData();
				payload.forEach( function ( value, key ) { fd.append( key, value ); } );
				if ( isRetry ) { fd.append( 'retry', '1' ); }
				for ( var i = 0; i < wipTurnImages.length; i++ ) {
					fd.append( 'image_' + i, wipTurnImages[ i ].file, wipTurnImages[ i ].file.name || ( 'image_' + i ) );
				}
				opts = { method: 'POST', body: fd };
			} else {
				var body = payload.toString();
				if ( isRetry ) { body += '&retry=1'; }
				opts = {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: body
				};
			}
			// =================================================================================
			// ABGELAUFENE PRUEFNUMMER HEILT SICH SELBST (Tobias 13.08.2026).
			//
			// Am Live-Server nachgemessen: eine falsche Pruefnummer beantwortet WordPress mit
			// HTTP 403 und dem Rumpf  -1  . Das Tueckische daran: "-1" ist GUELTIGES JSON. Die
			// Zeile hier hiess frueher .then( r => r.json() ) und lief deshalb ohne Fehler
			// durch — nur kam als `data` die Zahl -1 statt eines Objekts. `data.success` war
			// undefined, `data.data` auch, und ganz unten fiel alles auf i18n.generic_error
			// zurueck: "hat gerade nicht geklappt, versuch es gleich noch einmal." Genau diesen
			// Satz hat ein Gastgeber viermal hintereinander gelesen und viermal dieselbe
			// Nachricht neu getippt. Der Rat darin war sogar falsch: gleich noch einmal
			// versuchen half nie, die Nummer blieb tot bis zum Neuladen.
			//
			// Jetzt wird der Status mitgelesen. Ist die Nummer tot, holt der Browser EINMAL
			// still eine frische und schickt denselben Zug erneut — der Gastgeber merkt nur,
			// dass es einen Wimpernschlag laenger dauert. Erst wenn auch das scheitert, kommt
			// ein Satz, der sagt was los ist und was hilft (neu laden), statt zu einem fuenften
			// vergeblichen Versuch einzuladen.
			// =================================================================================
			var httpStatus = 0;
			// EINE HAENGENDE ANFRAGE DARF DIE SEITE NICHT SPERREN (Befund 05.12.2026, Browsertest
			// browser-6): ohne Grenze wartet `fetch` unbegrenzt. Dann bleibt `wipTurnBusy` wahr, die
			// Warteschlange steht, und der Host liest "Einen Moment ..." fuer immer. Der Relay gibt
			// nach 90 s auf; der Browser wartet 120 s und meldet dann ehrlich den Fehler. Das ist
			// eine Notbremse, kein Inhaltsdeckel.
			var wipChatAbort = ( 'undefined' !== typeof AbortController ) ? new AbortController() : null;
			var wipChatTimer = null;
			if ( wipChatAbort ) {
				opts.signal = wipChatAbort.signal;
				wipChatTimer = window.setTimeout( function () { wipChatAbort.abort(); }, 120000 );
			}
			return fetch( ajaxUrl, opts ).then( function ( r ) {
				if ( wipChatTimer ) { window.clearTimeout( wipChatTimer ); wipChatTimer = null; }
				httpStatus = r.status;
				return r.text();
			} ).then( function ( raw ) {
				var data = null;
				try { data = JSON.parse( raw ); } catch ( eParse ) { data = null; }
				// TORWACHE ABGELEHNT (Tobias 2026-11-28): das Token war abgelaufen oder schon
				// verbraucht. Der Server nennt den Grund als Code, damit der Client ihn von
				// jedem anderen Fehler unterscheiden kann. Ein frisches Token, dann derselbe
				// Zug GENAU EINMAL erneut. Die Torwache merkt den Besuch dabei selbst.
				if ( data && data.success === false && data.data && 'turnstile_gate' === data.data.code && ! wipTurnstileGateRetried ) {
					wipTurnstileGateRetried = true;
					setError( '' );
					return turnstileRequestToken( 5000 ).then( function ( fresh ) {
						if ( ! fresh ) { handleChatResponse( data, isRetry ); return; }
						return wipFireRequest( isRetry );
					} );
				}
				// E2E-BEFUND (Tobias 2026-09-14): ein HTTP 429 (Host-Rate-Limit auf
				// wi_prompter_chat) wurde als tote Pruefnummer behandelt, sobald sein Rumpf
				// kein JSON war — gemessen auf wp.com-Staging, wo der Host ein nicht-JSON-429
				// liefert. Der Gastgeber las dann "connection expired ... reload", obwohl nur
				// gerade zu viele Anfragen kamen. Ein 429 ist KEIN Session-/Pruefnummer-Fehler:
				// eigene ehrliche Meldung mit Wartezeit (i18n.rate_limited_error). Echte
				// Session-Fehler (403, unlesbarer Rumpf) bleiben "expired" (handleDeadNonce).
				if ( 429 === httpStatus ) {
					handleRateLimited();
					return;
				}
				// Tot ist sie, wenn WordPress mit 403 abweist oder der Rumpf gar kein Objekt
				// ist (das rohe -1). Beides zusammen, weil ein Zwischenspeicher den Status
				// verbiegen kann, der Rumpf aber bleibt.
				var nonceDead = ( 403 === httpStatus ) || ( null === data ) || ( 'object' !== typeof data );
				if ( nonceDead ) {
					if ( ! wipNonceRefreshedThisTurn ) {
						wipNonceRefreshedThisTurn = true;
						return wipRefreshNonce().then( function ( ok ) {
							if ( ! ok ) { handleDeadNonce(); return; }
							// Die Pruefnummer steckt schon im zusammengebauten Formular —
							// dort muss die frische hinein, sonst geht die tote erneut raus.
							payload.set( 'nonce', nonce );
							return fire( isRetry );
						} );
					}
					handleDeadNonce();
					return;
				}
				if ( data && data.success && data.data && data.data.retryable && ! isRetry ) {
					return fire( true );
				}
				handleChatResponse( data, isRetry );
			} );
		}

		// Auch der frische Anlauf kam nicht durch. Sein Text geht zurueck ins Eingabefeld,
		// seine Sprechblase und der Verlaufseintrag verschwinden wieder — genau wie im schon
		// vorhandenen Weg fuer eine unlesbare Antwort, damit seine Nachricht nach dem naechsten
		// Absenden nicht doppelt im Verlauf steht. Er verliert kein Wort.
		function handleDeadNonce() {
			wipHideThinking();
			// Pruefer-Befund #1: bei einem verborgenen Zug gibt es keine Host-Sprechblase und
			// keinen Verlaufseintrag zurueckzunehmen — und der Trigger-Satz darf nie ins Feld.
			if ( ! wipHidden ) {
				if ( wipUserRow && wipUserRow.parentNode ) {
					wipUserRow.parentNode.removeChild( wipUserRow );
				}
				if ( history.length && 'user' === history[ history.length - 1 ].role ) {
					history.pop();
				}
			}
			wipRestoreTurnImages();
			wipRestoreTurnText();
			try { chatInput.style.height = 'auto'; chatInput.style.height = chatInput.scrollHeight + 'px'; } catch ( e ) {}
			wipSyncSendButton();
			setError( i18n.nonce_expired || i18n.generic_error );
			// AUCH HIER EIN KLICK STATT NEU TIPPEN (Tobias 2026-12-03).
			if ( ! wipHidden ) { wipOfferManualResend( i18n.nonce_expired || i18n.generic_error ); }
			wipSaveSession();
			if ( onSettled ) { onSettled( false ); }
		}

		// E2E-BEFUND (Tobias 2026-09-14): HTTP 429 = "gerade zu viele Anfragen, kurz warten"
		// — kein Session-Fehler. Sonst exakt derselbe Fehlerweg wie handleChatResponse mit
		// success=false: seine Sprechblase bleibt im Verlauf, seine Bilder kommen zurueck in
		// die Leiste, kein Wort geht verloren. Nur die Meldung ist neu.
		function handleRateLimited() {
			wipHideThinking();
			wipRestoreTurnImages();
			wipSyncSendButton();
			setError( i18n.rate_limited_error || i18n.generic_error );
			wipSaveSession();
			if ( onSettled ) { onSettled( false ); }
		}

		function handleChatResponse( data, isRetry ) {
			wipHideThinking();
			// Auch der zweite Anlauf hat nichts Lesbares gebracht. Jetzt NICHT um Wiederholung
			// bitten — der Text ist ja noch da. Er wandert zurueck ins Eingabefeld, die
			// Sprechblase und der Verlaufseintrag dieses Zuges verschwinden wieder (sonst
			// stuende seine Nachricht nach dem naechsten Absenden doppelt im Verlauf), und
			// daneben liegt ein Knopf, der genau denselben Text noch einmal schickt.
			if ( data && data.success && data.data && data.data.retryable && isRetry ) {
				// Pruefer-Befund #1: bei einem verborgenen Zug gibt es keine Host-Sprechblase und
				// keinen Verlaufseintrag zurueckzunehmen — und sein Trigger-Satz darf nie ins
				// Eingabefeld. Der manuelle "Nochmal senden"-Knopf gehoert ebenfalls nur zu einem
				// sichtbaren Zug; der Bonus-Start bekommt seinen eigenen Wiederhol-Weg (#4).
				if ( ! wipHidden ) {
					if ( wipUserRow && wipUserRow.parentNode ) {
						wipUserRow.parentNode.removeChild( wipUserRow );
					}
					if ( history.length && 'user' === history[ history.length - 1 ].role ) {
						history.pop();
					}
				}
				// BILDER: sein Text kommt zurueck, also kommen seine Bilder mit zurueck. Sonst
				// schickt der Knopf daneben denselben Text ohne die Bilder noch einmal los, und
				// niemand saehe, dass sie fehlen.
				wipRestoreTurnImages();
				wipRestoreTurnText();
				try { chatInput.style.height = 'auto'; chatInput.style.height = chatInput.scrollHeight + 'px'; } catch ( e ) {}
				wipSyncSendButton();
				if ( ! wipHidden ) {
					wipOfferManualResend();
					wipSaveSession();
				}
				if ( onSettled ) { onSettled( false ); }
				return;
			}
			if ( data && data.success ) {
				// FORTSCHRITT-WAHRHEIT (THEMA-wi-prompter-fortschritt-ehrlich): die ehrliche Zahl
				// der noch offenen Rueckfragen kommt vom Modell (data.data.questions_left, siehe
				// Chat-Addendum). Fehlt sie, bleibt der Zaehler "unbekannt" und die Countdown-Zeile
				// versteckt sich, statt mit einer geratenen Zahl zu luegen (updateCountdown()).
				// Stufe 8 (05.12.2026): den Zaehler gibt es nicht mehr; die Zeile bleibt verborgen.
				wipQuestionsLeft = null;
				// BILDER: der Zug ist durch, die Bilder sind angekommen. Die Vorschau-Adressen
				// werden freigegeben; die Bilder selbst gehen NICHT noch einmal mit. Was der Agent
				// darauf gesehen hat, steht ab jetzt in seiner Antwort und damit im Verlauf — genau
				// dafuer verlangt die Regel BILDER im Systemtext diesen einen Satz von ihm.
				if ( wipTurnImages.length ) {
					wipReleaseImages( wipTurnImages );
					wipTurnImages = [];
				}
				addBubble( 'assistant', data.data.say );
				history.push( { role: 'assistant', content: data.data.say } );
				// TERMIN (Tobias 2026-08-05, Befund 2): dieselbe Bauart wie die Zeile darueber und
				// aus demselben Grund — der Server hat den Wert eben selbst zerlegt und weiss, WAS
				// fehlt. Bewusst NICHT in den Verlauf (history): der Satz kommt von der Seite, nicht
				// vom Modell, und stuende er im Verlauf, wuerde das Modell ihn beim naechsten Zug
				// fuer seine eigene Aussage halten.
				if ( data.data.start_time_check ) {
					addBubble( 'assistant', data.data.start_time_check );
				}
				// Die gepruefte Liste der von Hand gesetzten Felder — mit dem Merkzeichen, fuer
				// welche schon einmal ein Vorschlag gemacht wurde. Sie kommt vom Server, damit
				// beides an EINER Stelle entschieden wird.
				if ( data.data.human_set ) {
					wipHumanSetFromList( data.data.human_set );
				}
				// Was der Stift in DIESEM Zug angefasst hat, entscheidet der Server — auch wenn er
				// es leer zurueckgibt (unlesbarer Termin). Muss VOR updateFacts() stehen, sonst
				// laeuft dessen "leere Werte ueberspringen" darueber.
				if ( wipPrevKeysSent.length && data.data.facts ) {
					wipPrevKeysSent.forEach( function ( k ) {
						wipForceFactFromServer( k, data.data.facts[ k ] );
					} );
				}
				// E-071 (2026-08-05): Die Uebergabe-Tafel kommt zum Gastgeber, er sucht sie nicht.
				// Anlass war ein echter Gastgeber, der dreimal darum bat, seinen Stand in sein
				// eigenes WordPress zu bekommen, und dreimal zum Abtippen geschickt wurde. Der
				// Systemtext sagt ihm jetzt, was passiert; hier passiert es. Bewusst KEIN Satz
				// wie "weiter unten auf der Seite" — das ist die Formulierung, die laut Regel
				// im Systemtext bisher Leute verloren hat. Es ist exakt dieselbe Bewegung wie
				// beim Weiter-Knopf nach dem Gold (wipHandoffOpened + einblenden + hinscrollen),
				// nur ausgeloest vom Gespraech statt vom Knopf, damit es hier keinen zweiten
				// Weg gibt, der spaeter auseinanderlaufen kann.
				// NACHGEMESSEN, UND ES WAR ZUERST FALSCH: Die Tafel liegt INNERHALB von
				// #wip_generate, und dieser Abschnitt ist selbst ausgeblendet, solange der
				// Gastgeber die Textwerkstatt noch nicht erreicht hat. display='block' auf der
				// Tafel allein bringt dann gar nichts - im Browser gemessen: Hoehe 0, ausserhalb
				// des Sichtfelds. Das Modell haette ihm also etwas versprochen, was die Seite
				// nicht einloest. Deshalb wird hier NUR eingeblendet, wenn es auch wirklich
				// sichtbar wird; sonst bleibt alles wie es war (kein halber Zustand) und der
				// Weiter-Knopf nach dem Gold bleibt der Weg, wie bisher.
				if ( data.data.open_handoff && ! wipConnectStarted && wipGoldFired && ! wipBonusActive ) {
					// BLOCK 2b (Tobias 2026-12-01): die Uebergabe stellt ihre EINE Frage selbst.
					// Der fruehere gefuehrte Dialog mit drei Achsen wird hier nicht mehr gestartet.
					wipHandoffOpened = true;
					wipHandoffSectionOpen();
				}
				// KULTUR (Tobias 2026-09-11): hat das Modell in DIESER Antwort selbst eine Frage
				// gestellt (Fragezeichen am Ende oder Chips/ask), dann stellt die Seite ihre
				// Kultur-Rueckfrage nicht daneben — eine Frage zur Zeit. Ohne Frage des Modells
				// holt die Seite den Widerspruch nach.
				wipLastReplyAsked = !! (
					( data.data.say && /\?\s*$/.test( String( data.data.say ).trim() ) )
					|| ( data.data.options && data.data.options.length )
					|| ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length )
				);
				// FIX #1 (Pruefer-Befund 2026-09-11): zuruecksetzen, bevor updateFacts() unten
				// laufen kann — wipMaybeAskCulture() setzt den Merker, wenn die Seite in DIESEM
				// Zug ihre Kultur-Frage stellt.
				wipCultureAskedJustNow = false;
				updateFacts( data.data.facts );
				// DEN FLUSS AUS DEN FAKTEN NACHZIEHEN (Tobias 2026-11-29, live gemessen): der
				// Zug hat gerade testimonial_line, opening_hook und usp gesetzt. Ohne diese
				// Meldung erfuhr der Fluss davon nichts, weil er nur Klicks kennt; "Der Grund
				// zu kommen" blieb offen, obwohl alle drei Antworten da waren, und der Host
				// zeigte weiter denselben Schritt. sync() schickt dieselben Fakten an dieselbe
				// Quelle und adoptiert Position und fertig-Liste. Der Host zeichnet danach neu.
				if ( window.WIFlow && window.WIFlow.sync ) {
					// Die Signale mitgeben, die die Seite sicher weiss: ohne `texts_ready` rechnet
					// der Relay "Texte" wieder offen und die Position faellt zurueck.
					var wipSyncSignale = {};
					if ( lastContent ) { wipSyncSignale.texts_ready = true; }
					window.WIFlow.sync( facts, wipSyncSignale ).then( function () {
						if ( typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
					} ).catch( function () { /* der Fluss ist Zusaetzliches, nie ein Blocker */ } );
				}
				// DETERMINISTISCHE FELD-ZUORDNUNG (Tobias 2026-09-10): der Server sagt, nach
				// welchem facts-Feld die aktuelle Frage fragt (data.data.ask_field). Der Browser
				// merkt es sich bis zum naechsten Zug und schickt es dann als pending_field mit.
				// FIX #1: hat die Seite in diesem Zug selbst die Kultur-Frage gestellt, gewinnt
				// 'culture' — sonst ueberschrieb das (leere) ask_field des Modells die Zuordnung,
				// und die Antwort des Hosts landete in keinem Feld (live gemessen: inert).
				// Stufe 8 (05.12.2026): `ask_field` gibt es nicht mehr. Nur die Kultur-Frage
				// der Seite selbst setzt noch einen Merker.
				wipPendingField = wipCultureAskedJustNow ? 'culture' : '';
				// BONUS-INTERVIEW (Tobias 2026-09-11): solange das Interview laeuft, ist jede
				// Antwort des Modells Teil davon. Der Server meldet mit bonus_done, dass alle
				// drei Fragen durch sind — dann erscheint der Weiter-Knopf (starter/stream)
				// bzw. startet der gefuehrte WordPress-Dialog (invites). Der zweite Zweig ist
				// die Gegenprobe: alle drei Fakten da UND die Antwort stellt keine Frage mehr
				// (falls der Server-Beleg in einem Grenzfall fehlt).
				// Pruefer-Befund #5: die nackte bonus_done-Meldung beendet erst, wenn wirklich
				// schon eine Bonus-Antwort da ist — sonst waere das Interview vor der ersten
				// Frage "fertig". Die Alles-da-Gegenprobe bleibt unveraendert.
				if ( wipBonusActive && ( ( data.data.bonus_done && wipBonusHasAnyAnswer() ) || wipBonusLooksDone( data ) ) ) {
					wipBonusFinish();
				}
				// DER FLUSS AUS DEM RELAY (Phase 2a, Tobias 2026-10-06). Der Server hat die
				// Position jetzt schon ausgesprochen (facts + history + getippter Weg). Bis
				// hierher riet dieser Browser sie selbst — genau das Doppelgleis, das
				// abgeschafft wird: Michael und Tobias mussten dasselbe sehen.
				//
				// ZUERST ablegen, DANN entscheiden: nur so kann der Fluss unten einspringen,
				// wenn das Modell selbst keinen Chip liefert (F3). Ablegen ist folgenlos,
				// wenn keine Daten kommen — der alte Weg bleibt voll funktionsfaehig.
				wipAdoptFlow( data.data.flow || null, data.data.sprache || null, data.data.oberflaeche || null );
				// OBERFLAECHE IN EINER SPRACHE (Tobias 2026-10-06): nach dem Ablegen sofort
				// anwenden — nicht erst beim naechsten AJAX-Umschalten. Das ist der Griff, der
				// die Fluss-Zeile, die Fakten-Labels rechts und die Kopf-Labels der Leiste aus
				// derselben Quelle wie sprache.host in EINE Sprache setzt.
				wipApplyOberflaeche();
				// DIE SPRACHE DES GESPRAECHS GILT AUCH FUER DEN FLUSS (Tobias 2026-11-29, live
				// gemessen): beim ersten Aufbau stand die Seiten-Sprache im Fluss, also "Step:
				// The reason to come" mit "Skip this", waehrend das Gespraech deutsch lief. Erst
				// nach F5 war es deutsch. Jetzt sagt der Chat dem Fluss die Gespraechssprache,
				// sobald er sie kennt, und der Stand kommt in dieser Sprache neu.
				if ( wipSprache && wipSprache.host && window.WIFlow && window.WIFlow.setLocale ) {
					window.WIFlow.setLocale( wipSprache.host ).then( function ( gewechselt ) {
						if ( gewechselt ) { wipRenderFlowHost(); }
					} );
				}
				// SPRACHE AUS DEM FLUSS (Phase 2a, F1) — PRUEFER-BEFUND (2026-10-06): hier
				// stand `wipSprache.host`, und das war falsch. `sprache.host` ist die
				// GESPRAECHSSPRACHE (host_pick > erkannt > browser > en); `facts.language`
				// aber ist die WEBINAR-/Inhalts-Sprache. Ein deutscher Satz in einem englisch
				// gefuehrten Webinar haette die Texte still auf Deutsch gestellt — genau der
				// gemessene F1-Fehler ("der Satz im Chat sagte Englisch, die Leiste Deutsche").
				// Darum: facts.language folgt `sprache.webinar`. Die Gespraechssprache wirkt
				// weiterhin auf die Chip-Sprache — die kommt aus dem Relay, nicht von hier.
				if ( wipSprache && wipSprache.webinar && typeof wipSetDetectedLanguage === 'function' ) {
					wipSetDetectedLanguage( wipSprache.webinar, 'flow' );
				}
				// E-029: a turn with 2+ bundled questions comes back as data.data.ask.groups —
				// render the gated radio/checkbox form instead of a flat button row (same
				// abwaertskompatible rule as the WI-KI-Agent: ask wins over options when both
				// would otherwise show).
				if ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length ) {
					renderAsk( data.data.ask );
					lastAsk = data.data.ask;
					lastOptions = null;
				} else if ( wipFlowShouldRender(
					data.data.options || [],
					data.data.ask || null,
					wipFlow,
					// Die eigene Fuehrung bestreitet den Zug, wenn der „Anderer Kanal"-Dialog
					// laeuft oder das Modell fertig ist/ankuendigt — dann setzt die Seite ihre
					// eigene Reihe (Zeilen 6758/6763) und der Fluss darf keine zweite daneben
					// legen. Der alte Weg behaelt hier den Vortritt; der Fluss fuellt nur die
					// Luecke, in der sonst GAR kein Chip da waere (F3).
					! ! ( wipCustomPending || wipModelDoneAsking( data ) || wipModelAnnouncesWriting( data ) )
				) ) {
					// F3: das Modell liefert KEINEN Chip, aber der Relay-Fluss kennt den
					// naechsten Schritt. Dann zeigt die Seite den Fluss — mit den Chip-IDs,
					// damit der Klick dem Server den SCHLUESSEL meldet, nicht nur das Label.
					// NACH DEN TEXTEN FUEHRT DER HOST (Tobias 2026-11-29): dort steht die
					// Reihe schon, und die Chat-Reihe daneben war die zweite und dritte gleiche
					// Reihe im Bild. Eine Quelle, ein Zeichner.
					if ( ! ( wipFlow && wipFlowStepInHost( wipFlow.jetzt ) ) ) {
						renderFlowChips();
					}
					lastAsk = null;
					// Bewusst NICHT als lastOptions sichern: das sind Fluss-Chips, keine
					// Modell-Chips — der Restore soll sie nicht ohne IDs nachbauen.
					lastOptions = null;
				} else if ( wipFlow && wipFlowStepInHost( wipFlow.jetzt ) ) {
					// EINS NACH DEM ANDEREN (Tobias 2026-11-29): auf einem Host-Schritt traegt der
					// Host die eine Reihe. Die Modell-Chips daneben waren das zweite Thema, das
					// gleichzeitig offen stand ("oben mail chips und unten mail chips"). Sie
					// kommen beim naechsten Schritt wieder, wenn der Host sie nicht mehr fuehrt.
					lastOptions = null;
					lastAsk = null;
				} else {
					renderFlatOptions( data.data.options || [] );
					lastOptions = data.data.options || [];
					lastAsk = null;
				}
				// #E-081, zweite Haelfte — FRONTEND-PARITAET (Tobias 2026-09-13): hatte das Modell
				// fuer ein vom Host selbst gesetztes Feld eine andere Formulierung, hat der Server
				// sie NICHT angewendet. Statt sie still zu verwerfen, kommt sie hier als EINE
				// sichtbare Rueckfrage (derselbe Bauteil wie im Backend-Agenten). Nach den Chips,
				// damit die Frage nach seinen eigenen Worten zuletzt steht — direkt ueber dem
				// Eingabefeld.
				renderProtectedSuggestion( data.data.protected_suggest || null );
				// EIN-KLICK-ANGEBOT (Tobias 2026-09-13): hat dieser Zug einen text-praegenden Fakt
				// geaendert und dabei nichts gefragt, bietet die Seite EINMAL an, die fertigen
				// Texte neu zu erzeugen. Ohne fertige Texte passiert hier nichts — dann erzeugt
				// der normale Weg sie ohnehin aus den neuen Fakten.
				renderRetextOffer( data.data.retext_offer || null );
				// ZWEI FRAGEN, EIN CHIP (Tobias 2026-09-11): der Server zaehlt die offenen Fragen
				// dieses Zugs (eine echte ask-Gruppe ist nie offen). Der Wert reist beim naechsten
				// Zug mit; solange > 0, kann kein einzelner Chip-Klick als "alles beantwortet"
				// durchgehen (der Server haelt ready dann selbst auf false).
				// Stufe 8 (05.12.2026): `open_questions` gibt es nicht mehr.
				wipOpenQuestions = 0;
				turnCount++;
				funnelStage = data.data.ready ? 'facts_ready' : 'chatting';
				// THEMA-eine-frage-zur-zeit (2026-09-09): der "fertig mit Fragen"-Zustand wird
				// gemerkt und gespeichert — der Restore braucht ihn, um die Sorten-Frage nur
				// mit Beleg zu zeigen. PRUEFER-BEFUND ROT (f62c7d2b9): vorher stand hier der
				// ROHE data.data.ready — meldete das Modell ready=true zusammen mit einer
				// Freitext-Frage ('?') oder options-Chips, war live keine Sorte-Frage da, aber
				// modelReady:true gespeichert, und der Restore zeigte sie nach einem Reload doch.
				// Jetzt wird DIESELBE Heuristik gespeichert, die live entscheidet
				// (wipModelDoneAsking: ready=true UND Antwort endet nicht auf '?' UND keine
				// options/ask) — gespeicherter Zustand und Live-Entscheidung sind identisch.
				// wipModelDoneAsking ist eine Funktions-Deklaration im selben IIFE-Scope und
				// beim Ausfuehren dieses Zuges laengst hoisted/definiert.
				// ANKÜNDIGUNG ALS AUSLÖSER (Tobias 2026-09-17): Lautet die Antwort "Gut, dann
				// schreibe ich dir jetzt die Texte." OHNE offene Frage, gilt derselbe Zustand wie
				// "fertig gefragt" — sonst wartete die Seite ewig (E2E: 8x dieselbe Ankündigung,
				// kein Text). Gespeicherter Zustand und Live-Entscheidung bleiben identisch.
				wipModelReady = wipModelDoneAsking( data ) || wipModelAnnouncesWriting( data );
				// FORTSCHRITT-WAHRHEIT: die Countdown-Zeile haengt am gerade gesetzten funnelStage
				// ('chatting' = Assistent fragt noch) und an der frischen questions_left — erst jetzt
				// neu zeichnen (updateFacts() oben lief noch mit dem alten Stand).
				updateCountdown();
				updateQualityBarometer( data.data.quality_stage, data.data.quality_next, wipIsRepeatTurn );
				// BONUS-INTERVIEW (Tobias 2026-09-11): die drei eigenen Worte hoben frueher
				// ueber wipBonusSync das Barometer auf 'trifft' — ohne Modell-Zug. Heute sind
				// es echte Zuege, die Hebung bleibt trotzdem als Netz (gleiche Funktion).
				// Bedingung wipBonusStarted, nicht wipBonusActive: auf dem LETZTEN Zug ist das
				// Interview schon beendet (active=false), die drei Antworten sind aber genau
				// dann vollstaendig — sonst feuerte die Hebung nie. Idempotent und laesst eine
				// von Hand gewaehlte Stufe unberuehrt.
				if ( wipBonusStarted && typeof wipBonusMaybeReachTop === 'function' ) { wipBonusMaybeReachTop(); }
				wipSaveSession();
				// DEN ROTEN FADEN NACHZIEHEN (Tobias 2026-11-28): steht der Fluss jetzt auf
				// Texten oder spaeter, zeigt der Host den naechsten Schritt samt Chips.
				wipRenderFlowHost();
				// SELBST-START NACH DER LETZTEN ANTWORT (THEMA-wi-prompter-fortschritt-ehrlich):
				// Hat das Modell dem Gastgeber in DIESEM Zug keine weitere Frage gestellt (keine
				// options, kein ask), fragt die Seite jetzt die Sorte als Chat-Chips (ALLES IN DEN
				// CHAT, 2026-09-09) — der Host muss nichts mehr anstossen.
				// THEMA-eine-frage-zur-zeit (2026-09-09): die Sorten-Frage erscheint NUR, wenn das
				// Modell wirklich fertig mit Fragen ist (ready=true UND die Antwort endet nicht auf
				// '?' — Freitext-Fragen ohne Chips zaehlen als offene Frage). Vorher wurde sie
				// rein aus "keine options/ask + Thema + Zielgruppe" ausgeloest — genau das erzeugte
				// die gemessene Doppelfrage neben einer offenen Kanal-Freitextfrage. wipModelDoneAsking()
				// prueft beides zusammen, wipCanAskType() die Basisbedingungen.
				// ANDERER KANAL (Tobias 2026-09-11): Hat der Host den Chip „Anderer Kanal"
				// gewaehlt, startet die Erzeugung JETZT — mit type='custom', sobald das Modell
				// fertig gefragt ist (ready, keine offene Frage). BEWUSST NICHT ueber
				// wipCanAskType(): nach einem bereits erzeugten Text ist lastContent gesetzt und
				// genau dieser Waechter wuerde den zweiten Kanal-Lauf verhindern (der Chip ist
				// mehrfach benutzbar). Solange das Modell noch nachfragt (z. B. nach dem Link),
				// ist wipModelDoneAsking() false — dann bleibt wipCustomPending stehen und der
				// naechste Zug greift.
				// PRUEFER-BEFUND F3 (2026-09-11): KEIN Kanalnamen-Vergleich mehr. Der alte
				// Anker `facts.custom_channel !== wipCustomPrevChannel` liess den zweiten Lauf
				// desselben Kanals (Xing → „Noch ein Text?" → Anderer Kanal → Xing) ins Leere
				// laufen. Der Merker + „Modell fertig" ist die ganze Bedingung.
				// ANDERER KANAL (Tobias 2026-09-11, „kein Grund mehr, Texte nicht zu generieren"):
				// Hat der Host den Chip gewaehlt und ist das Modell fertig gefragt, wird IMMER
				// erzeugt. Steht der Kanalname (facts.custom_channel), wird er als type='custom'
				// geschrieben. Fehlt er (das Modell hat ihn nicht gesetzt), wird NICHT blockiert:
				// dann der bekannte Kanal der acht, sonst der volle Satz — ein Text kommt immer.
				// Der Vergleich mit einem VORIGEN Kanal bleibt weg (F3: derselbe Kanal darf ein
				// zweites Mal erzeugt werden).
				var wipCustomName = ( facts && facts.custom_channel ) ? String( facts.custom_channel ).trim() : '';
				var wipKnown = ( facts && facts.channel ) ? String( facts.channel ).toLowerCase().trim() : '';
				var wipValid = [ 'list', 'personal', 'facebook', 'whatsapp', 'instagram', 'linkedin', 'telegram', 'youtube' ];
				// A1 (Prueferbefund 2026-09-11, MITTEL): NICHT mitten in einer Rueckfrage
				// starten. Der Befund: das Modell fragt ohne '?' nach — z. B. „Nenn mir bitte
				// noch den Kanalnamen." — und wipCustomReady() hielt das fuer „fertig", weil
				// keine Chips, kein ask, kein '?' am Ende da waren. Dann lief die Erzeugung
				// los, bevor der Kanal ueberhaupt feststand. Jetzt startet der Custom-Zweig
				// nur, wenn entweder ein Kanal wirklich gesetzt ist (custom_channel, oder
				// facts.channel ist einer der acht) ODER das Modell ausdruecklich ready=true
				// meldet. Sonst wartet die Seite — das Modell klaert noch.
				// F1 (Prueferbefund 2026-09-11, MITTEL): facts.channel zaehlt NUR, wenn es sich vom
				// Stand beim Klick auf „Anderer Kanal" unterscheidet. A2 laesst facts.channel
				// bewusst stehen; ohne diesen Vergleich hielt der Trigger einen ALTEN Kanal fuer
				// „gerade gesetzt" und startete mitten in einer Rueckfrage ohne '?'. Ein frisch
				// genannter bekannter Kanal (≠ wipCustomChannelBefore) startet weiterhin als dieser
				// Kanal, ein gesetzter custom_channel weiterhin als 'custom'.
				var wipCustomHasChannel = ( '' !== wipCustomName && 'Array' !== wipCustomName )
					|| ( '' !== wipKnown && wipValid.indexOf( wipKnown ) !== -1 && wipKnown !== wipCustomChannelBefore );
				var wipCustomModelReady = ! ! ( data && data.data && data.data.ready === true );
				if ( wipCustomPending && wipCustomReady( data ) && ( wipCustomHasChannel || wipCustomModelReady ) && ! wipGenerating ) {
					wipCustomPending = false;
					if ( '' !== wipCustomName && 'Array' !== wipCustomName ) {
						typeInput.value = 'custom';
						if ( inviteTypeInput ) { inviteTypeInput.value = 'custom'; }
					} else {
						typeInput.value = ( wipValid.indexOf( wipKnown ) !== -1 ) ? wipKnown : 'invites';
						if ( inviteTypeInput && typeInput.value !== 'invites' ) { inviteTypeInput.value = typeInput.value; }
					}
					wipStartGenerate();
				// Prüferbefund 2026-09-17: der Custom-Kanal-Zweig (oben) verlangt Kanal ODER
				// ready=true. Ohne den Riegel ! wipCustomPending startete die Ankündigung hier
				// am Custom-Weg vorbei mit dem Standard-Text ("invites") — falscher Kanal.
				} else if ( ! wipCustomPending && ( wipModelDoneAsking( data ) || wipModelAnnouncesWriting( data ) ) && wipCanAskType() && ! wipBonusActive && 'culture' !== wipPendingField ) {
					// FIX #6 (Pruefer-Befund 2026-09-11): ist die Kultur-Frage gerade offen
					// (pendingField === 'culture'), wird die Auto-Erzeugung dieses Zugs zurueckgestellt
					// — sonst kann die Kultur den gerade entstehenden Text nicht mehr steuern.
					wipAutoStartChannel();
				} else if ( ! wipCustomPending && ! wipGenerating && ! wipBonusActive && 'culture' !== wipPendingField
					&& ( wipModelDoneAsking( data ) || wipModelAnnouncesWriting( data ) ) ) {
					// DER FLUSS LÄUFT IMMER WEITER (Tobias 2026-10-01, am lebenden Beispiel
					// gemessen: „make the flow always run").
					//
					// Befund aus dem echten Gespraech eines Kunden: der Text war fertig, und
					// danach antwortete der Assistent DREIMAL hintereinander „Gut, dann schreibe
					// ich dir jetzt die Texte." — es passierte nichts. Die Seite stand still, und
					// nur ein Klick von Hand brachte sie weiter.
					//
					// Warum: der Zweig darueber haengt an wipCanAskType(), und das ist nach dem
					// ERSTEN Text dauerhaft false („es gibt schon einen Text"). Fuer die
					// Fortsetzung war damit niemand mehr zustaendig — obwohl der Assistent mit
					// seiner Ankuendigung genau sagt, dass er weitermachen will. Genau das ist
					// die Luecke: eine Ankuendigung ohne offene Frage heisst „schreib weiter",
					// und sie muss auch dann greifen, wenn schon ein Text dasteht.
					//
					// Bewusst OHNE wipCanAskType(): die Bedingung ist hier „der Assistent ist
					// fertig mit Fragen UND es laeuft nichts UND wir stehen nach einem Text".
					// Ohne vorherigen Text bleibt es beim Weg darueber (Kanal/Sorten-Frage).
					// Laeuft schon etwas, tut dieser Zweig nichts (kein zweiter Auftrag, keine
					// doppelten Kosten).
					wipResumeAfterText();
				}
				// E-028 — fourth signal, mid-conversation follow-along: "die Antworten von der
				// KI sind ja schon [in der Sprache des Menschen], dann kann auch die
				// Benutzeroberflaeche drumrum [mitgehen]" (Tobias 2026-07-30). The server only
				// ever returns a value here when the model was confident AND it is one of our
				// seven known codes (see wi_prompter_ajax_chat() sanitizing `ui_language`).
				// Never overrides an explicit dropdown pick, and never fires twice for the same
				// language in a row.
				// PRUEFER-BEFUND 1 gilt hier genauso — deshalb sitzt das Merkzeichen in
				// applyUiStrings() und nicht an den Aufrufstellen: eine Stelle, alle Wege.
				// DIE WEBINAR-SPRACHE FOLGT DEM, WAS DER GASTGEBER TIPPT (Tobias 12.08.2026).
				// 'ui_language' ist das einzige Signal, das die Schreibsprache wirklich kennt
				// (Zusatz-Prompt: "IMMER SETZEN") — es hat bisher nur die BESCHRIFTUNGEN der
				// Oberflaeche getauscht. Am Pruefserver gemessen: Host tippt deutsch, die
				// Oberflaeche dreht sich auf Deutsch, und die Faktenleiste sagte weiter
				// "Englisch". Das Modell selbst liefert facts.language oft gar nicht mit
				// (im Versuch vom 12.08. kein einziges Mal), deshalb hing die Zeile fest.
				// Dieser Aufruf steht bewusst VOR und AUSSERHALB der Oberflaechen-Bedingung:
				// die Webinar-Sprache muss auch dann folgen, wenn die Oberflaeche schon in
				// derselben Sprache steht oder der Gastgeber sie ausdruecklich gewaehlt hat.
				// weak: 'ui_language' ist die Sprache, in der er TIPPT — nicht die des Webinars.
				// Wer auf Deutsch "mach es auf Englisch" schreibt, meint Englisch. Darum fuellt
				// dieses Signal nur eine Luecke und ueberschreibt nie, was im Gespraech feststeht.
				if ( data.data.ui_language && ! wipLastTurnHidden ) {
					wipSetDetectedLanguage( data.data.ui_language, 'text', true );
					if ( ! uiLangExplicit && data.data.ui_language !== uiLocale ) {
						// DER LETZTE GRIFF NACH DEM SPRACHPACKET (Tobias 2026-10-06, live gemessen):
						// dieser Aufruf laedt das i18n-Paket NACH dem Antwort-Handler und setzte
						// damit genau die Texte zurueck, die aus dem Relay kommen (`ready_hint`
						// stand danach wieder englisch, weil das Paket den englischen Wert kennt).
						// Der Rueckruf setzt den Register-Stand ein zweites Mal — danach ist Ruhe.
						fetchUiStrings( data.data.ui_language, function () {
							if ( typeof wipApplyOberflaeche === 'function' ) { wipApplyOberflaeche(); }
						} );
					}
				}
			} else {
				var wipRelayGrund = ( data && data.data && data.data.message ) ? data.data.message : i18n.generic_error;
				// Der Relay antwortet englisch. Ein Kontingent- oder Taktfehler ist aber eine
				// feste Meldung, kein Inhalt: sie kommt in der Sprache des Hosts (2026-12-04
				// im Laeufer gemessen, "There are too many requests ..." auf deutscher Seite).
				if ( data && data.data && /too many requests|quota/i.test( String( data.data.code || '' ) + ' ' + wipRelayGrund ) ) {
					wipRelayGrund = i18n.rate_limited_error || wipRelayGrund;
				}
				setError( wipRelayGrund );
				// PRUEFER-BEFUND 05.08. — DER DRITTE AUSGANG, der bis eben nichts zurueckgab.
				//
				// Hier landen Relay-Zeitueberschreitung, quota_exceeded, 429 und 413. Der Gastgeber
				// sah eine Fehlerzeile, seine Bild-Kaertchen waren verschwunden, und beim Modell
				// waren die Bilder nie angekommen — bei der Zeitueberschreitung war sogar schon
				// bezahlt. Sein Text steht in diesem Fall noch im Verlauf, seine Bilder muessen also
				// zurueck in die Leiste, damit der naechste Versuch sie wieder mitnimmt.
				wipRestoreTurnImages();
				// EIN KLICK, KEIN NEUES TIPPEN (Tobias 2026-12-03, Phase 5): der Zug ist
				// gescheitert, nicht der Satz des Hosts. Seine Sprechblase und der Verlaufs-
				// eintrag gehen zurueck (sonst stuende die Nachricht nach dem erneuten Senden
				// doppelt da), sein Text steht im Feld, und daneben liegt der Knopf, der
				// GENAU diesen Zug noch einmal schickt — mit seinem Schritt und seinem Chip.
				if ( ! wipHidden ) {
					if ( wipUserRow && wipUserRow.parentNode ) {
						wipUserRow.parentNode.removeChild( wipUserRow );
					}
					if ( history.length && 'user' === history[ history.length - 1 ].role ) {
						history.pop();
					}
					wipRestoreTurnText();
					try { chatInput.style.height = 'auto'; chatInput.style.height = chatInput.scrollHeight + 'px'; } catch ( e ) {}
					wipOfferManualResend( wipRelayGrund );
				}
			}
			// Fassungswechsel waehrend des Gespraechs (Tobias 2026-08-05). Kostet keine eigene
			// Anfrage: die Fassung des Servers reist in jeder Chat-Antwort mit.
			if ( data && data.data && data.data.version ) {
				wipCheckVersion( data.data.version );
			}
			wipSyncSendButton();
			if ( onSettled ) { onSettled( !! ( data && data.success ) ); }
		}

		fire( false ).catch( function () {
			wipHideThinking();
			setError( i18n.connection_error );
			// Auch hier gilt: sein Text darf nicht verloren gehen, nur weil das Netz gewackelt
			// hat. Gleiche Behandlung wie beim endgueltigen Fehlschlag oben — und dasselbe fuer
			// seine Bilder, die sonst still weg waeren. Bewusst AUSSERHALB der Bedingung darunter:
			// die Bilder gehoeren zurueck, egal ob im Eingabefeld inzwischen etwas anderes steht.
			wipRestoreTurnImages();
			// Pruefer-Befund #1: nur ein sichtbarer Zug legt seinen Text zurueck ins Feld und
			// nimmt Sprechblase/Verlauf zurueck. Ein verborgener Zug hat nichts davon — und sein
			// Trigger-Satz darf nie beim Host landen.
			if ( ! wipHidden && ! chatInput.value ) {
				chatInput.value = wipSentText;
				if ( wipUserRow && wipUserRow.parentNode ) {
					wipUserRow.parentNode.removeChild( wipUserRow );
				}
				if ( history.length && 'user' === history[ history.length - 1 ].role ) {
					history.pop();
				}
				wipSaveSession();
			}
			// EIN KLICK STATT NEU TIPPEN (Phase 5, Tobias 2026-12-03): ein Netzfehler ist
			// derselbe Fall wie ein Relay-Fehler. Der Zug liegt in `wipFailedTurn` (Text,
			// Schritt, Chip), also bietet die Fehlerzeile denselben Knopf an. Ohne ihn stand
			// die Fehlerzeile da und der Host musste seinen Satz neu tippen.
			if ( ! wipHidden ) { wipOfferManualResend( i18n.connection_error ); }
			wipSyncSendButton();
			if ( onSettled ) { onSettled( false ); }
		} );
	}

	// =====================================================================================
	// SELBST-START DES ERSTEN TEXTES (THEMA-wi-prompter-fortschritt-ehrlich, 2026-09-08).
	// ALLES IN DEN CHAT (2026-09-09): statt des Auto-Starts fragt die Seite jetzt zuerst die
	// Sorte als Chat-Chips (wipAskTypeQuestion) — danach schreibt sie selbst los. Falsch-
	// positive sind durch wipCanAskType() abgesichert (Thema + Zielgruppe da, noch kein Text
	// erzeugt, kein Lauf aktiv).
	// =====================================================================================
	var WIP_WRITE_INTENT = [
		/^texte(\s+bitte)?[.!]*$/i,
		/^bitte\s+schreib(e)?\s+(mir\s+)?(jetzt\s+)?(die\s+)?(einladungs)?texte/i,
		/^schreib(e)?\s+(jetzt\s+)?(mir\s+)?(die\s+)?(einladungs)?texte/i,
		/^mach(e)?\s+(jetzt\s+)?(die\s+)?(einladungs)?texte/i,
		/^erstell(e)?\s+(jetzt\s+)?(mir\s+)?(die\s+)?(einladungs)?texte/i,
		/^schreib\s+los[.!]*$/i,
		/^texts?(\s+please)?[.!]*$/i,
		/^please\s+write\s+(me\s+)?(the\s+)?texts/i,
		/^write\s+(the\s+)?texts[.!]*$/i,
		/^write\s+them[.!]*$/i
	];
	function wipIsWriteIntent( text ) {
		var t = String( text || '' ).trim().toLowerCase().replace( /\s+/g, ' ' );
		if ( ! t ) { return false; }
		return WIP_WRITE_INTENT.some( function ( re ) { return re.test( t ); } );
	}

	// ALLES IN DEN CHAT (2026-09-09): die Sorten-Frage als Chat-Chips ersetzt den Auto-Start.
	// wipCanAskType/wipAskTypeQuestion pruefen selbst, ob schon ein Text erzeugt wurde oder
	// gerade etwas laeuft.
	function wipCanAskType() {
		if ( wipTypeAsked ) { return false; }
		if ( wipGenerating ) { return false; }
		if ( lastContent ) { return false; }
		if ( ! facts.topic || ! facts.audience ) { return false; }
		return true;
	}

	function wipAskTypeQuestion() {
		if ( ! wipCanAskType() ) { return false; }
		wipTypeAsked = true;
		addBubble( 'assistant', i18n.type_question || 'What should I write for you first?' );
		wipRenderTypeChips();
		wipSaveSession();
		return true;
	}

	// SOFORT-SCHREIBEN STATT SORTEN-FRAGE (Tobias 2026-09-10): Kuendigt der Assistent die Texte
	// an (ready=true, keine offene Frage), schreibt die Seite SOFORT den Text fuer den Kanal des
	// Hosts — statt erst eine Sorten-Auswahl zu zeigen. Der Kanal kommt aus facts.channel (die
	// Frage nach der Reichweite stellt der Assistent ohnehin); fehlt er, wird der volle Satz
	// ("alle Einladungen") geschrieben. Weitere Kanaele bleiben ueber "Noch ein Text?"
	// (Sorten-Chips) erreichbar. Der Einladungs-Winkel wird dabei NICHT gefragt — sofort heisst
	// sofort; ohne Winkel ist der Text ohnehin korrekt.
	function wipChannelType() {
		// ANDERER KANAL (Tobias 2026-09-11): hat der Host einen Kanal ausserhalb der acht
		// genannt, ist DAS der Kanal — nicht der Rueckfall auf 'invites'. Der Name steht in
		// facts.custom_channel (das Modell schreibt ihn dorthin, siehe Chat-Zusatz).
		if ( facts && facts.custom_channel ) { return 'custom'; }
		var ch = ( facts && facts.channel ) ? String( facts.channel ).toLowerCase().trim() : '';
		var valid = [ 'list', 'personal', 'facebook', 'whatsapp', 'instagram', 'linkedin', 'telegram', 'youtube' ];
		return valid.indexOf( ch ) !== -1 ? ch : 'invites';
	}

	function wipAutoStartChannel() {
		if ( ! wipCanAskType() ) { return false; }
		wipTypeAsked = true;
		var t = wipChannelType();
		typeInput.value = t;
		if ( inviteTypeInput && t !== 'invites' ) { inviteTypeInput.value = t; }
		wipStartGenerate();
		return true;
	}

	// =====================================================================================
	// DER FLUSS LÄUFT WEITER (Tobias 2026-10-01: "make the flow always run").
	//
	// Der Fall, der das ausgeloest hat: der erste Text war fertig, danach kuendigte der
	// Assistent dreimal „Gut, dann schreibe ich dir jetzt die Texte." an, und auf dem
	// Bildschirm passierte nichts. Der Host blieb sitzen und musste von Hand klicken.
	//
	// Diese Funktion ist der Schritt, der gefehlt hat. Sie laeuft NUR, wenn:
	//   - der Assistent fertig mit Fragen ist bzw. das Schreiben ankuendigt (der Aufrufer
	//     prueft das), und
	//   - wirklich schon ein Text dasteht (lastContent) — vorher ist der andere Zweig dran.
	// Sie baut den Kontakt zum Host NICHT neu auf: die naechste Wahl („Noch ein Text?" mit
	// „weiter zur Webseite") ist genau der Weg zum Ziel und steht nach jedem fertigen Text.
	// Steht diese Wahl schon offen, passiert nichts — kein zweites Fenster, kein Flackern.
	// Ein laufender Auftrag wird nie unterbrochen (wipGenerating prueft der Aufrufer).
	//
	// Bewusst KEIN zweiter Text von selbst: welche Sorte als naechstes dran ist, entscheidet
	// der Host („Noch ein Text?" / E-Mail / weiter zur Webseite). Automatisch waere hier
	// geraten und wuerde bezahlte Aufrufe erzeugen, die niemand angefordert hat.
	function wipResumeAfterText() {
		if ( wipGenerating ) { return false; }
		if ( ! lastContent ) { return false; }
		// Ist der Host schon weiter (Grund zu kommen laeuft, Verbinden laeuft), nicht stoeren.
		if ( wipBonusActive || wipBonusDone || wipConnectStarted ) { return false; }
		// Kurze Sorten (starter/stream) haben ihre eigene Freigabe-Runde („Passt das?").
		// Steht die noch, ist DAS der offene Punkt — kein zweites Fenster daneben.
		var acceptRow = document.getElementById( 'wip_accept' );
		if ( acceptRow && acceptRow.offsetParent !== null ) { return false; }
		// Tobias 2026-11-28: der naechste Schritt ist "Der Grund zu kommen", nicht die
		// Drei-Wege-Wahl "Noch ein Text?". wipAfterTexts meldet die Texte an den Fluss und
		// startet die drei Fragen im Chat.
		wipAfterTexts();
		return true;
	}

	// =====================================================================================
	// THEMA-eine-frage-zur-zeit (2026-09-09): "FERTIG MIT FRAGEN" statt Heuristik.
	// Die Sorten-Frage darf von sich aus NUR erscheinen, wenn das Modell zuverlaessig
	// meldet, dass es mit Fragen fertig ist. Das ist der gespeicherte Zustand
	// `wipModelReady` (data.data.ready === true) PLUS die defensive Gegenprobe, dass die
	// letzte Antwort keine offene Frage ist — auch Freitext-Fragen ohne options-Chips
	// zaehlen als offene Frage. wipModelDoneAsking() entscheidet das fuer einen
	// Chat-Zug; wipTextIsQuestion() erkennt eine Freitext-Frage am abschliessenden '?'.
	// =====================================================================================
	function wipTextIsQuestion( text ) {
		return /\?\s*$/.test( String( text || '' ).trim() );
	}

	function wipModelDoneAsking( data ) {
		if ( ! data || ! data.data ) { return false; }
		// Das Modell-Flag ist der erste Beleg: ready=true heisst laut Prompt "keine Frage
		// mehr offen in dieser Antwort". Fehlt es, ist nie "fertig" — auch nicht, wenn Thema
		// und Zielgruppe schon stehen (die gemessene Doppelfrage kam genau so zustande).
		if ( data.data.ready !== true ) { return false; }
		// Defensive Gegenprobe: Chips in derselben Antwort waeren eine offene Frage.
		if ( data.data.options && data.data.options.length ) { return false; }
		if ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length ) { return false; }
		// Und die wichtigste: endet die Antwort auf '?', ist eine Freitext-Frage offen —
		// dann ist der Assistent eben doch nicht fertig, egal was ready behauptet.
		var say = String( data.data.say || '' ).trim();
		if ( wipTextIsQuestion( say ) ) { return false; }
		return true;
	}

	// ANDERER KANAL (Tobias 2026-09-11, „kein Grund mehr, Texte nicht zu generieren"):
	// Derselbe „fertig gefragt"-Test, aber OHNE die harte ready===true-Bedingung. Grund: Beim
	// eigenen Kanal sagt das Modell gemessen „Alles beisammen. Ich schreibe dir jetzt die Texte."
	// und setzt ready trotzdem false — dann wartete die Seite ewig und es kam KEIN Text. Fuer
	// den Custom-Weg zaehlt nur, dass KEINE Frage offen ist: keine Chips, kein ask, kein '?' am
	// Ende, keine offene Frage vom Vorzug. Ein Frage-Zug startet also weiterhin nicht.
	function wipCustomReady( data ) {
		if ( ! data || ! data.data ) { return false; }
		if ( data.data.options && data.data.options.length ) { return false; }
		if ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length ) { return false; }
		var say = String( data.data.say || '' ).trim();
		if ( wipTextIsQuestion( say ) ) { return false; }
		return true;
	}

	// ANKÜNDIGUNG ALS AUSLÖSER (Tobias 2026-09-17): Der Assistent sagt gemessen "Gut, dann
	// schreibe ich dir jetzt die Texte." und lässt `ready` trotzdem false — dann wartete die
	// Seite, und ohne ausdrückliche Aufforderung kam NIE ein Text (E2E-Befund: 8x dieselbe
	// Ankündigung). Kündigt die Antwort das Schreiben an UND ist keine Frage offen (keine
	// Chips, kein ask, kein '?', keine offene Frage — dieselben Gegenproben wie
	// wipCustomReady), startet die Ankündigung selbst die Erzeugung. Bewusst eng gefasst:
	// nur echte Schreib-Ankündigungen, nie eine inhaltliche Antwort mit dem Wort "schreibe".
	// ENG GEFASST (Prüferbefund 2026-09-17): Ein "Jetzt"-Wort (jetzt/nun/sofort/gleich) UND
	// ein Text-Nomen müssen im selben Satz stehen, und der Satz darf keine Bedingung tragen.
	// Sonst traf "Nenn mir den Kanalnamen, dann schreibe ich dir die Einladung dafür." oder
	// "Ich schreibe dir jetzt die drei wichtigsten Punkte auf." — und die offene Frage wäre
	// still übersprungen worden.
	var WIP_WRITING_ANNOUNCEMENT = [
		/(schreibe|schreib)\s+(ich|dir|ihnen|euch)\b[^?]{0,20}\b(jetzt|nun|sofort|gleich)\b[^?]{0,40}\b(text|texte|einladung|einladungen|e-?mails?|mails?|nachricht)/i,
		/\b(jetzt|nun|sofort|gleich)\s+(schreibe|schreib)\s+(ich|dir|ihnen|euch)\b[^?]{0,40}\b(text|texte|einladung|einladungen|e-?mails?|mails?|nachricht)/i,
		/\bich\s+(schreibe|schreib)\s+(jetzt|nun|sofort|gleich)\b[^?]{0,40}\b(text|texte|einladung|einladungen|e-?mails?|mails?|nachricht)/i,
		/(i'?ll|i\s+will|i\s+am|i'?m)\s+(now\s+)?(writing|drafting|write|draft)\s+(your|the)\s+(texts?|invitations?|e?-?mails?|mails?)/i
	];
	// Eine Ankündigung MIT Bedingung oder vorgeschalteter Bitte ist keine Ausführung
	// ("... sobald du mir sagst ...", "Nenn mir den Kanalnamen, dann schreibe ich dir ...").
	var WIP_WRITING_CONDITION = /\b(sobald|falls|sofern|bevor|wenn\s+(du|sie|ihr)|once\s+you|if\s+you|when\s+you|until\s+you|nenn|nenne|sag|sage|gib|gebt|schick|schicke|erz[äa]hl|erz[äa]hle|verrate|tell\s+me|give\s+me|let\s+me\s+know|send\s+me)\b/i;
	function wipTextAnnouncesWriting( text ) {
		var t = String( text || '' ).trim();
		if ( ! t ) { return false; }
		// Satzweise, ohne Lookbehind (ältere Browser): an jedem Satzzeichen/Zeilenumbruch trennen.
		var sentences = t.split( /[.!?\n]+/ );
		for ( var i = 0; i < sentences.length; i++ ) {
			if ( WIP_WRITING_CONDITION.test( sentences[ i ] ) ) { continue; }
			if ( WIP_WRITING_ANNOUNCEMENT.some( function ( re ) { return re.test( sentences[ i ] ); } ) ) { return true; }
		}
		return false;
	}
	function wipModelAnnouncesWriting( data ) {
		if ( ! data || ! data.data ) { return false; }
		if ( ! wipTextAnnouncesWriting( data.data.say ) ) { return false; }
		// SICHTBARE offene Fragen blocken weiter (Chips, ask, abschließendes '?'). Der
		// serverseitige Zähler open_questions blockt hier absichtlich NICHT: er zählt gemessen
		// auch dann noch eine Frage, wenn das Modell die Ausführung bereits ankündigt, und
		// verhinderte den Start (E2E: "Gut, dann schreibe ich dir jetzt die Texte." blieb stehen).
		if ( data.data.options && data.data.options.length ) { return false; }
		if ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length ) { return false; }
		if ( wipTextIsQuestion( data.data.say ) ) { return false; }
		return true;
	}

	// =====================================================================================
	// THEMA-eine-frage-zur-zeit (2026-09-09): "NOCH EIN TEXT?" NACH DEM FERTIGEN TEXT.
	// Nach [Passt] (Freigabe) kommt NICHT mehr das gebuendelte Paket (Bewertung + E-Mail +
	// Bonus + Uebertragen), sondern eine kurze Wahl mit drei Wegen:
	//   (a) noch ein Text/andere Sorte  -> Sorten-Chips erneut zeigen (generatedByType
	//       reicht schon erzeugte nur erneut aus, kein zweiter Aufruf),
	//   (b) per E-Mail schicken         -> JETZT erst E-Mail-Feld + Kontakt-Haekchen,
	//   (c) weiter zur Webseite         -> JETZT erst Bonus-Fragen + Uebertragen-Knopf
	//       (der den gefuehrten WordPress-Dialog startet, wipConnectStart).
	// Der gewaehlte Weg wird gespeichert (wipMoreTextsPath), damit ein Reload genau die
	// Felder des gewaehlten Wegs zurueckbringt und sonst die offene Frage neu stellt.
	// =====================================================================================
	function wipAskMoreTextsQuestion() {
		addBubble( 'assistant', i18n.more_texts_question || 'Another text?' );
		wipRenderMoreTextsChoices();
		wipSaveSession();
	}

	/**
	 * Nach dem fertigen Text geht es WEITER, nicht zurueck (Tobias 2026-11-28).
	 *
	 * Bis heute stand hier die Drei-Wege-Wahl "Noch ein Text? / per E-Mail / weiter zur
	 * Webseite" — ein Angebot aufzuhoeren ("du kannst es machen, musst es aber nicht").
	 * Jetzt meldet die Seite dem Fluss, dass die Texte stehen, und startet den naechsten
	 * Schritt: "Der Grund zu kommen" stellt seine drei Fragen im Chat, eine nach der
	 * anderen, wie die Fragen davor. Die zwei Auswege (ueberspringen, spaeter) sind Chips
	 * des Flusses, kein Satz im Gespraech.
	 */
	function wipAfterTexts() {
		// DIE MAIL-ZEILE KOMMT HINTER DEN TERMIN (Tobias 2026-12-03): seit dem Register-Umbau
		// steht der Fluss nach den Texten auf `termin`, nicht mehr auf `bonus`. Die Sektion
		// oeffnet deshalb NICHT hier, sondern beim Eintritt in `bonus` (wi:flow-Listener):
		// erst fragt der Chat den Termin, dann kommt die Mail.
		//
		// Eine neue Text-Runde hebt die alte Entscheidung auf: wer „Text ändern" nimmt, erneut
		// textet und erneut den Termin beantwortet, bekommt die Zeile wieder angeboten. Steht
		// die Sektion gerade offen, bleibt sie offen (kein zweiter Aufschlag im selben Zug).
		if ( 'offen' !== wipTextSection ) { wipTextSection = ''; }
		// Der Fluss zieht den Schritt nach (texte -> termin) und zeichnet seine Chips.
		wipFlowContinue( 'texts_ready' );
	}

	/* =====================================================================================
	 * SEKTIONEN (Tobias 2026-11-29, Variante A) — EINE Sektion sichtbar, die vorige als Zeile.
	 *
	 * Warum hier und nicht je Block: bisher setzte jeder Block seine Sichtbarkeit selbst
	 * (wipFireGold, wipShowConnectIntro, wipReleaseEmailStep). Deshalb standen am Ende fuenf
	 * Dinge gleichzeitig offen, und nichts blendete je wieder aus. Jetzt entscheidet diese
	 * EINE Stelle, was offen ist; die Bloecke werden nur noch geoeffnet, nie selbst verwaltet.
	 *
	 * Die POSITION bleibt beim Relay (`flow.jetzt`). Die Sektion ist eine Seiten-Sache, weil
	 * die Mail laut Entscheidung nur die Text-Sektion schliesst und den Fluss nicht
	 * weiterzieht — und weil `texte.fertig_wenn` fuer alle vier Tueren gilt, die Mail aber nur
	 * der Prompter hat. Kein Register-Umbau, keine Sonderregel je Tuer.
	 * ===================================================================================== */
	var wipTextSection = '';   // '' = noch nicht erreicht, 'offen', 'zu'
	// Welchen Schritt hat der Client zuletzt gemeldet? Am `bonus` oeffnet die Text-Sektion nur
	// beim Eintritt, nicht bei jedem `wi:flow`-Tick (Tobias 2026-12-03).
	var wipFlowLetzterSchritt = '';

	function wipSectionName( id ) {
		if ( wipOberflaeche && wipOberflaeche.schritte && wipOberflaeche.schritte[ id ] ) {
			return String( wipOberflaeche.schritte[ id ] );
		}
		return { texte: 'Texte', bonus: 'Der Grund zu kommen', uebertragen: 'Übertragen', verbinden: 'Verbinden' }[ id ] || id;
	}

	/** Die zugeklappte Zeile bauen (idempotent). */
	/**
	 * WAS AUFGESCHOBEN IST, STEHT IN DER FAKTENLEISTE (Tobias 2026-12-01).
	 *
	 * Quelle ist `flow.spaeter` aus dem Relay. Jede Zeile nennt den Schritt beim Namen und
	 * bietet "Jetzt": das ist keine Chip-Wahl, sondern eine Positions-Wahl (WIFlow.zurueck),
	 * damit der Schritt aus der Aufschub-Liste faellt und der Zeiger dort stehen bleibt.
	 * Der Chat bekommt dafuer KEIN neues Element, die Notiz gehoert in die Seitenleiste.
	 */
	function wipSpaeterRender() {
		var box = document.getElementById( 'wip_spaeter_box' );
		var list = document.getElementById( 'wip_spaeter_list' );
		if ( ! box || ! list ) { return; }
		// DIE UEBERSCHRIFT SPRICHT DIE SPRACHE DES GESPRAECHS (Tobias 2026-12-02, live
		// gemessen): der Seitencache liefert die Seite englisch, die Ueberschrift stand
		// deshalb als "Still open" ueber einer deutschen Liste. Sie hat kein data-i18n,
		// also setzt sie diese Stelle aus dem geladenen Sprachpaket.
		var titel = box.querySelector( '.wip-spaeter-title' );
		if ( titel && i18n.spaeter_titel ) { titel.textContent = String( i18n.spaeter_titel ); }
		// DER EIGENE STAND GEWINNT (Tobias 2026-12-03): die Annahme laeuft VOR dem Client,
		// darum ist `wipFlow` hier schon der neue Stand — der Client kann noch den alten halten.
		var flow = wipFlow || ( ( window.WIFlow && window.WIFlow.state ) ? window.WIFlow.state.flow : null );
		var ids = ( flow && Array.isArray( flow.spaeter ) ) ? flow.spaeter : [];
		list.innerHTML = '';
		if ( ! ids.length ) { box.hidden = true; return; }
		var namen = ( wipOberflaeche && wipOberflaeche.schritte ) ? wipOberflaeche.schritte : null;
		ids.forEach( function ( id ) {
			var row = document.createElement( 'div' );
			row.className = 'wip-spaeter-row';
			var name = document.createElement( 'b' );
			name.textContent = ( namen && namen[ id ] ) ? String( namen[ id ] ) : String( id );
			var jetzt = document.createElement( 'button' );
			jetzt.type = 'button';
			jetzt.textContent = i18n.spaeter_jetzt || 'Now';
			jetzt.addEventListener( 'click', function () {
				if ( ! window.WIFlow || ! window.WIFlow.zurueck ) { return; }
				jetzt.disabled = true;
				// EINMAL WIEDERHOLEN (Tobias 2026-12-01, gemessen): der Klick kam in die
				// Fluss-Bremse (429) und tat dann still nichts, der Eintrag blieb stehen.
				// Jetzt: ein zweiter Anlauf nach einer Sekunde, danach ehrlich wieder frei.
				var versuch = function ( nr ) {
					window.WIFlow.zurueck( id, { facts: facts } ).then( function ( res ) {
						if ( res && res.ok === false && nr < 2 ) {
							window.setTimeout( function () { versuch( nr + 1 ); }, 1200 );
							return;
						}
						wipSpaeterRender();
						wipRenderFlowHost();
						wipSaveSession();
					} ).catch( function () {
						if ( nr < 2 ) { window.setTimeout( function () { versuch( nr + 1 ); }, 1200 ); return; }
						jetzt.disabled = false;
					} );
				};
				versuch( 1 );
			} );
			row.appendChild( name );
			row.appendChild( jetzt );
			list.appendChild( row );
		} );
		box.hidden = false;
	}

	function wipSectionLine( id ) {
		var el = document.getElementById( 'wip_sec_line_' + id );
		if ( ! el ) {
			el = document.createElement( 'div' );
			el.className = 'wip-sec-line';
			el.id = 'wip_sec_line_' + id;
		}
		el.textContent = '';
		var tick = document.createElement( 'span' );
		tick.className = 'wip-sec-tick';
		tick.textContent = '✓';
		var name = document.createElement( 'b' );
		name.textContent = wipSectionName( id );
		var rest = document.createElement( 'span' );
		var doneWord = wipOberflaecheText( 'texte', 'done' ) || 'fertig';
		// AUFGESCHOBEN IST NICHT FERTIG (Tobias 2026-12-01): dann steht dort ein offener
		// Kreis und KEIN Wort, das "fertig" behauptet.
		var flowJetzt = ( window.WIFlow && window.WIFlow.state ) ? window.WIFlow.state.flow : ( wipFlow || null );
		var istSpaeter = !!( flowJetzt && Array.isArray( flowJetzt.spaeter ) && flowJetzt.spaeter.indexOf( id ) !== -1 );
		if ( istSpaeter ) { tick.textContent = '◷'; }
		rest.textContent = istSpaeter ? '' : ( ' · ' + doneWord );
		el.appendChild( tick );
		el.appendChild( document.createTextNode( ' ' ) );
		el.appendChild( name );
		el.appendChild( rest );
		return el;
	}

	/** Die Zeile an die Stelle setzen, an der der Block stand (sonst ans Ende des Verlaufs). */
	function wipSectionLinePlace( id ) {
		var line = wipSectionLine( id );
		if ( line.parentNode === chatLog ) { return; }
		var row = document.getElementById( 'wip_email_row' );
		if ( row && row.parentNode === chatLog ) {
			chatLog.insertBefore( line, row.nextSibling );
		} else if ( wipGenerateEl && wipGenerateEl.parentNode === chatLog ) {
			chatLog.insertBefore( line, wipGenerateEl );
		} else {
			chatLog.appendChild( line );
		}
	}

	/** Text-Sektion oeffnen: die E-Mail-Zeile erscheint an ihrer Stelle im Verlauf. */
	function wipTextSectionOpen() {
		wipTextSection = 'offen';
		var old = document.getElementById( 'wip_sec_line_texte' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
		var row = document.getElementById( 'wip_email_row' );
		if ( row ) {
			row.style.display = 'flex';
			wipReleaseStep( row );
			if ( row.scrollIntoView ) {
				try { row.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); } catch ( e ) { row.scrollIntoView(); }
			}
		}
		wipSaveSession();
	}

	/**
	 * Text-Sektion schliessen: Zeile statt Block, und JETZT erst Gold + die drei Fragen.
	 * Wird vom erfolgreichen Versand gerufen und vom Weg „Ohne Mail".
	 *
	 * @param {boolean} [ohneBonus] Nur fuer den Testhaken (?wipdebug=1): die Sektion schliessen,
	 *                              ohne das Interview zu starten. Im Betrieb nie gesetzt.
	 */
	function wipTextSectionClose( ohneBonus ) {
		if ( 'zu' === wipTextSection ) { return; }
		wipTextSection = 'zu';
		wipSectionLinePlace( 'texte' );
		var row = document.getElementById( 'wip_email_row' );
		if ( row ) { row.style.display = 'none'; }
		wipSaveSession();
		wipFireGold();
		// „Soll auch der Rest nach dir klingen?" gehoert VOR die drei Fragen (Tobias
		// 2026-11-29): der Satz laedt zur Vertiefung ein, die Fragen sind die Vertiefung.
		if ( typeof wipRevealTransfer === 'function' ) { wipRevealTransfer(); }
		if ( ! ohneBonus && typeof wipBonusReveal === 'function' ) { wipBonusReveal(); }
	}

	/** Nach einem Neuladen: die Sektion steht so, wie der Host sie verlassen hat. */
	function wipTextSectionRestore( zustand ) {
		if ( 'offen' === zustand ) {
			wipTextSectionOpen();
			return;
		}
		if ( 'zu' === zustand ) {
			wipTextSection = 'zu';
			wipSectionLinePlace( 'texte' );
			var row = document.getElementById( 'wip_email_row' );
			if ( row ) { row.style.display = 'none'; }
		}
	}

	/* =====================================================================================
	 * BLOCK 2b (Tobias 2026-12-01): der Abschluss der Inhalte und die Uebergabe mit EINER Frage.
	 *
	 * Bis heute blieben nach der dritten Vertiefungsfrage Gold und die drei Fragen offen
	 * stehen, und der technische Schritt stellte drei Achsen nacheinander (WordPress da?
	 * WebinarIgnition installiert? welche Adresse?). Jetzt gilt dieselbe Regel wie bei der
	 * Text-Sektion: EINE Sektion ist offen.
	 *
	 *   A) Gold klappt auf die Zeile „Der Grund zu kommen · fertig", darunter steht EINE
	 *      Abschlusszeile, dann oeffnet sich die Uebergabe.
	 *   B) Die Uebergabe fragt einmal: „Wo soll dein Webinar stehen?" mit drei Antworten.
	 *      Karten und Adressfeld erscheinen erst nach der Antwort, die sie braucht.
	 *
	 * Die POSITION bleibt beim Relay. `handoff_shown` meldet die Seite in dem Moment, in dem
	 * der Host die Uebergabe wirklich beginnt (Weg WordPress) — genau das Ereignis, mit dem
	 * `uebertragen` im Register fertig ist. Den Weg „Spaeter" meldet die Seite als Chip-Wahl,
	 * damit der Fluss auf `fertig` geht und nicht auf demselben Schritt stehen bleibt.
	 * ===================================================================================== */
	var wipHandoffSection = '';   // '' = noch nicht erreicht, 'offen', 'zu'
	var wipBonusSection = '';     // dasselbe fuer „Der Grund zu kommen"
	var wipAbschlussShown = false;

	/** Die Abschlusszeile („Der Inhalt steht. Jetzt der Ort.") — hoechstens einmal. */
	function wipAbschlussShow( nachEl ) {
		if ( wipAbschlussShown ) { return; }
		var text = i18n.abschluss || '';
		if ( ! text ) { return; }
		wipAbschlussShown = true;
		var el = document.createElement( 'div' );
		el.className = 'wip-abschluss';
		el.id = 'wip_abschluss';
		el.textContent = text;
		if ( nachEl && nachEl.parentNode === chatLog ) {
			if ( nachEl.nextSibling ) { chatLog.insertBefore( el, nachEl.nextSibling ); }
			else { chatLog.appendChild( el ); }
		} else {
			wipChatInsert( el );
		}
	}

	/** A: Gold auf eine Zeile, die Abschlusszeile, dann die Uebergabe oeffnen. */
	function wipBonusSectionClose() {
		if ( 'zu' === wipBonusSection ) { return; }
		wipBonusSection = 'zu';
		// Die Zeile gehoert ANS ENDE, nicht an den Platz des Gold-Blocks: das Gold stand VOR den
		// drei Fragen, die Zeile „fertig" aber erst danach (Tobias 2026-12-01, im Bild gemessen).
		var line = wipSectionLine( 'bonus' );
		wipChatInsert( line );
		if ( goldWrap ) { goldWrap.style.display = 'none'; }
		wipAbschlussShow( line );
		wipSaveSession();
		wipHandoffSectionOpen();
	}

	/**
	 * Die Beschriftung des dritten Wegs. Sie steht NICHT als neuer Text im Plugin: das Register
	 * fuehrt sie am Schritt `uebertragen` bereits in 23 Sprachen (Chip `spaeter`). Ein eigener
	 * Schluessel waere eine zweite Quelle und in 22 Sprachen zunaechst englisch.
	 */
	function wipHandoffLaterLabel() {
		var flow = ( window.WIFlow && window.WIFlow.state ) ? window.WIFlow.state.flow : ( wipFlow || null );
		var chips = ( flow && flow.chips ) ? flow.chips : null;
		if ( chips ) {
			for ( var i = 0; i < chips.length; i++ ) {
				if ( chips[ i ] && 'spaeter' === chips[ i ].id && chips[ i ].label ) {
					return String( chips[ i ].label );
				}
			}
		}
		return i18n.uebertrag_spaeter || 'Transfer later';
	}

	/** Die drei Antworten als eine Reihe. Eigener Rueckruf, kein Modellaufruf. */
	function wipHandoffChoices() {
		// GENAU EINE REIHE (auch nach einem zweiten Wiederherstellen oder einem Sprachwechsel):
		// eine neue raeumt die alte weg, bevor sie sich zeichnet. Am 01.12. standen sonst zwei
		// Reihen untereinander, eine englische und eine deutsche.
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-optrow--uebergabe' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
		var labels = [
			i18n.uebertrag_wp || 'Connect my WordPress site',
			i18n.uebertrag_neu || 'Set up WordPress first',
			wipHandoffLaterLabel()
		];
		wipConnectRenderChips( labels, function ( label ) {
			if ( label === labels[ 0 ] ) { wipHandoffBranch( 'wp' ); return; }
			if ( label === labels[ 1 ] ) { wipHandoffBranch( 'neu' ); return; }
			wipHandoffBranch( 'spaeter' );
		}, 'wip-optrow--uebergabe', [ 'wichtig', 'wichtig', 'leise' ] );
	}

	/**
	 * B: die Uebergabe. KEIN SATZ, DREI CHIPS (Tobias 05.12.2026, Entscheidung 1).
	 *
	 * Bis heute stellte die Seite hier die Frage „Soll ich dein Webinar auf deiner Seite
	 * anlegen, oder reicht dir ein Link?". Sie sagte dasselbe wie die drei Chips darunter und
	 * war eine zweite Frage neben der ersten. Der Satz faellt weg: die drei Wege
	 * (Connect my WordPress site / Set up WordPress first / Transfer later) tragen ihn.
	 */
	function wipHandoffSectionOpen() {
		if ( 'zu' === wipHandoffSection ) { return; }
		// KEINE UEBERGABE OHNE INHALT (Tobias 2026-12-03, Phase 8): ohne fertigen Text gibt es
		// nichts zu uebertragen. Das Register haelt `uebertragen` schon hinter `texts_ready`;
		// dieser Riegel deckt die Wege, die die Sektion direkt oeffnen (Restore, Modell-Wunsch,
		// alter Knopf). Die Sektion oeffnet dann nicht und die Chips bleiben aus.
		if ( ! wipHasGeneratedTexts() ) { return; }
		if ( 'offen' === wipHandoffSection ) {
			// Nachziehen, was fehlt (zweiter Restore, Sprachwechsel): keine zweite Reihe.
			if ( ! chatLog.querySelector( '.wip-optrow--uebergabe' ) ) { wipHandoffChoices(); }
			return;
		}
		wipHandoffSection = 'offen';
		wipHandoffChoices();
		wipSaveSession();
	}

	/**
	 * Nach einem Sprachwechsel (applyUiStrings): die Sektionen sprechen die neue Sprache.
	 * Betroffen sind nur die Texte, die DIESE Seite selbst geschrieben hat, nicht der Verlauf.
	 */
	function wipSectionTextRefresh() {
		var ab = document.getElementById( 'wip_abschluss' );
		if ( ab && i18n.abschluss ) { ab.textContent = i18n.abschluss; }
		// wipSectionLine baut die Zeile an Ort und Stelle neu (es holt das vorhandene Element).
		[ 'texte', 'bonus', 'uebertragen' ].forEach( function ( id ) {
			var alt = document.getElementById( 'wip_sec_line_' + id );
			if ( alt && alt.parentNode === chatLog ) { wipSectionLine( id ); }
		} );
		// KEINE UEBERGABE-FRAGE MEHR (05.12.2026): der Satz faellt weg, die drei Chips tragen
		// den Schritt. Eine alte Bubble aus einer frueheren Fassung wird entfernt.
		var alteFrage = document.getElementById( 'wip_uebergabe_frage' );
		if ( alteFrage && alteFrage.parentNode ) { alteFrage.parentNode.removeChild( alteFrage ); }
		var reihe = chatLog.querySelector( '.wip-optrow--uebergabe' );
		if ( reihe && 'offen' === wipHandoffSection ) {
			if ( reihe.parentNode ) { reihe.parentNode.removeChild( reihe ); }
			wipHandoffChoices();
		}
	}

	/**
	 * B zu: die Zeile „Uebertragen · fertig". Sie steht dort, wo die Frage stand — direkt hinter
	 * dem Gold-Block, also in der Mitte des Verlaufs und nicht am Ende.
	 */
	function wipHandoffSectionClose() {
		if ( 'zu' === wipHandoffSection ) { return; }
		wipHandoffSection = 'zu';
		// Dieselbe Regel: die Zeile steht hinter der Frage und ihren Antworten, nicht davor.
		wipChatInsert( wipSectionLine( 'uebertragen' ) );
		wipSaveSession();
	}

	/** Nach einem Neuladen: die Sektion steht so, wie der Host sie verlassen hat. */
	function wipHandoffSectionRestore( zustand ) {
		if ( 'offen' === zustand ) {
			// Die Frage-Bubble ist keine Chat-Zeile des Hosts und kommt nicht mit dem Verlauf
			// zurueck — sie wird hier neu gestellt, samt Antworten.
			wipHandoffSection = '';
			wipHandoffSectionOpen();
			return;
		}
		if ( 'zu' === zustand ) {
			wipHandoffSection = 'zu';
			wipChatInsert( wipSectionLine( 'uebertragen' ) );
		}
	}

	/**
	 * Die Uebergabe meldet sich fertig: Zeile setzen, Sektion zu. Wird von
	 * wipConnectShowConnect() gerufen (Adresse geprueft, Link bereit) und vom Weg „Spaeter".
	 */
	function wipHandoffSectionDone() {
		if ( 'zu' === wipHandoffSection ) { return; }
		wipHandoffSectionClose();
		if ( typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
	}

	/**
	 * Eine der drei Antworten. WordPress und „erst anlegen" beginnen die Uebergabe und lassen die
	 * Sektion OFFEN: sie ist erst fertig, wenn die Adresse geprueft ist und der Uebergabe-Link
	 * bereitsteht (wipConnectShowConnect). „Spaeter" schickt die Chip-Wahl des Registers, damit
	 * der Fluss auf `fertig` geht, statt auf demselben Schritt stehen zu bleiben.
	 *
	 * @param {string} weg 'wp' | 'neu' | 'spaeter'
	 */
	function wipHandoffBranch( weg ) {
		wipConnectStarted = true;
		if ( 'spaeter' === weg ) {
			// SPAETER HEISST SPAETER (Tobias 2026-12-01): hier stand der Link-Chip, also
			// "Link reicht mir". Wer aufschiebt, will nicht die Mail, sondern den Schritt
			// offen lassen. Der Chip `spaeter` aus dem Register nimmt ihn aus der
			// Rastposition, laesst ihn offen und merkt ihn fuer die Faktenleiste.
			if ( window.WIFlow && window.WIFlow.choose ) {
				window.WIFlow.choose( { id: 'spaeter' }, { facts: facts } )
					.then( function ( res ) {
						if ( res && res.ok ) {
							// Die Faktenleiste zieht nach (Tobias 2026-12-01, gemessen): die
							// Uebergabe-Reihe laeuft nicht ueber wipRenderFlowHost, darum fehlte
							// der Eintrag "Uebertragen" in "Noch offen", obwohl die Zeile ◷ zeigte.
							if ( typeof wipSpaeterRender === 'function' ) { wipSpaeterRender(); }
							wipHandoffSectionDone();
							return;
						}
						// Der Klick raeumt die Reihe weg; ohne Antwort des Flusses muss sie
						// zurueck, sonst steht die Frage ohne Antworten da.
						wipHandoffChoices();
					} )
					.catch( function () { wipHandoffChoices(); } );
				return;
			}
			wipHandoffSectionDone();
			return;
		}
		// Erst das Format (live/evergreen), dann nur noch das, was der Weg braucht. Die
		// Formatfrage faellt weg, sobald das Gespraech die Art schon kennt.
		wipFormatCollect( function () {
			if ( 'neu' === weg ) { wipConnectShowNowp(); return; }
			wipConnectAskUrl();
		} );
	}

	function wipRenderMoreTextsChoices() {
		// Eine offene Wahl dieser Art gibt es hoechstens einmal — eine neue raeumt die alte weg.
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-more-texts' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
		// Die Zeile traegt .wip-optrow mit, damit clearInlineChoices() sie beim Klick genau wie
		// jede andere Antwort-Chip-Zeile entfernt (kein leeres Wrapper-Div bleibt zurueck).
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow wip-more-texts';
		var ways = [
			{ key: 'more_texts_yes', fn: wipOnMoreTextsYes },
			{ key: 'more_texts_email', fn: wipOnMoreTextsEmail },
			{ key: 'more_texts_web', fn: wipOnMoreTextsWeb }
		];
		ways.forEach( function ( w ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			// Der getippte-Fluss-Router (wipRouteTypedChoice) findet den offenen Weg ueber
			// button[data-i18n="more_texts_*"] — ohne dieses Attribut bleibt "weiter zur
			// webseite / per e-mail / noch ein text" getippt wirkungslos.
			b.setAttribute( 'data-i18n', w.key );
			b.textContent = i18n[ w.key ] || w.key;
			b.addEventListener( 'click', function () {
				clearInlineChoices();
				w.fn();
			} );
			row.appendChild( b );
		} );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	// Weg (a): noch ein Text — die Sorten-Chips kommen zurueck. Bereits erzeugte Sorten
	// werden bei erneutem Waehlen nur erneut angezeigt (generatedByType in wipOnTypePicked),
	// nie neu erzeugt. Fakten bleiben stehen.
	function wipOnMoreTextsYes() {
		wipMoreTextsPath = 'texts';
		addBubble( 'assistant', i18n.type_question || 'What should I write for you first?' );
		wipRenderTypeChips();
		wipSaveSession();
	}

	// Weg (b): per E-Mail schicken — erst jetzt werden E-Mail-Feld + Kontakt-Haekchen
	// sichtbar. Bonus und Uebertragen bleiben verborgen.
	function wipOnMoreTextsEmail() {
		wipMoreTextsPath = 'email';
		var emailRow = document.getElementById( 'wip_email_row' );
		if ( emailRow ) { emailRow.style.display = 'flex'; }
		// CHRONOLOGIE: die E-Mail-Zeile erscheint jetzt an DIESER Stelle des Verlaufs.
		wipReleaseStep( emailRow );
		if ( emailRow && emailRow.scrollIntoView ) { emailRow.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); }
		wipSaveSession();
		// DER ABLAUF GEHT WEITER (Tobias 2026-11-28): bis heute war der Klick auf
		// "Per E-Mail schicken" eine eigene Schleife. Jetzt meldet die Seite dem Fluss, dass
		// die Texte stehen, und zeichnet seinen naechsten Schritt mit den Chips. Der Versand
		// ist freiwillig; die Fortsetzung haengt nicht daran.
		wipFlowContinue( 'texts_ready' );
	}

	/**
	 * Den Schritt im Fortsetzungs-Host zeichnen, aus dem Stand, den der Client schon haelt.
	 * Kein Netzaufruf. `#wip_flow_continue` steht ausserhalb der E-Mail-Zeile, damit der
	 * naechste Schritt auch nach einem Neuladen sichtbar ist (Tobias 2026-11-28).
	 */
	/**
	 * Traegt der Host den Schritt? Nach den Texten fuehrt EINE Reihe im Host, nicht zusaetzlich
	 * die Chat-Reihe (Tobias 2026-11-28/29, live gemessen: drei gleiche Reihen an "Der Grund
	 * zu kommen"). Eine Quelle fuer beide Aufrufer, damit Host und Chat nicht auseinanderlaufen.
	 *
	 * @param {string} step Kennung des offenen Schritts.
	 * @return {boolean}
	 */
	function wipFlowStepInHost( step ) {
		// EIN AKTIONSSCHRITT GEHOERT IMMER DEM HOST (Tobias 05.12.2026): sein Panel ist die
		// Flaeche des Schritts. `fertig` zeichnet nichts, braucht aber auch keine Chat-Reihe.
		var flowJetzt = ( window.WIFlow && window.WIFlow.state ) ? window.WIFlow.state.flow : ( wipFlow || null );
		if ( 'keine' !== wipFlowAktion( flowJetzt ) ) { return true; }
		// BLOCK 2b (Tobias 2026-12-01): an `uebertragen` fuehrt die Uebergabe-Sektion mit ihren
		// drei Antworten. Die Chip-Reihe des Registers fuer diesen Schritt wuerde daneben eine
		// zweite Reihe aufmachen — genau der Fehler, der am 29.11. behoben wurde.
		// "TEXT ZEIGEN" BRAUCHT EINEN TEXT (Tobias 2026-12-03, auf Staging gemessen): vor dem
		// ersten Text sind "Text zeigen" und "Text ändern" die einzigen Knoepfe, und beide tun
		// nichts. Dann gehoert die Reihe dem Register (Frage plus Feld-Chips).
		if ( 'texte' === step && ! lastContent ) { return false; }
		return !! { texte: 1, bonus: 1, verbinden: 1, fertig: 1 }[ step ];
	}

	/* =====================================================================================
	 * DER ACTION-MODUS (Tobias 05.12.2026): der Schritt traegt seine Aktion, die Flaeche
	 * zeigt sie. Kein Umschalter, keine zweite Liste. Drei Flaechen im Frontend:
	 *   verbinden  — Seitenadresse, "Verbinden", "Ich habe es verbunden"
	 *   uebergeben — "In meinem WordPress oeffnen", "Link kopieren", "Der Link gilt 7 Tage"
	 *   texte      — Countdown (max 30 s), die Texte entstehen zusammen, danach in die
	 *                Seitenleiste. Im Chat nur EINGEBLENDET, nicht als Verlauf gespeichert.
	 * `fertig` zeichnet nichts: der Frontend-Agent sagt nie "Webinar ist fertig".
	 * Eine Aktion sperrt den Chat nie; der Host kann jederzeit tippen und korrigieren.
	 * ===================================================================================== */
	var wipActionTextDeadline = 0;
	var wipActionTextTimer = 0;
	var wipActionTextStarted = false;
	var wipActionTextRun = false;
	var wipActionHandoff = null;

	function wipActionWort( flow, key, fallback ) {
		var t = ( flow && flow.panel && flow.panel[ key ] ) ? String( flow.panel[ key ] ) : '';
		return t || fallback || '';
	}
	function wipActionKnopf( label, klasse, onClick ) {
		var b = document.createElement( 'button' );
		b.type = 'button';
		b.className = 'wip-action-btn' + ( klasse ? ' ' + klasse : '' );
		b.textContent = label;
		b.addEventListener( 'click', onClick );
		return b;
	}
	function wipActionHinweis( text ) {
		var p = document.createElement( 'p' );
		p.className = 'wip-action-hinweis';
		p.setAttribute( 'role', 'status' );
		p.textContent = text || '';
		return p;
	}
	function wipActionKopf( host, flow, aktion, titelFallback, unterFallback ) {
		var box = document.createElement( 'div' );
		box.className = 'wip-action';
		box.setAttribute( 'data-aktion', String( aktion ) );
		var titel = document.createElement( 'p' );
		titel.className = 'wip-action-titel';
		titel.textContent = wipActionWort( flow, 'titel', titelFallback );
		box.appendChild( titel );
		var unter = wipActionWort( flow, 'unter', unterFallback );
		if ( unter ) {
			var p = document.createElement( 'p' );
			p.className = 'wip-action-unter';
			p.textContent = unter;
			box.appendChild( p );
		}
		host.appendChild( box );
		return box;
	}

	/** Der Uebergabe-Schluessel, einmal je Schritt gemuenzt (zwei Klicks, ein Schluessel). */
	function wipActionHandoffData( done ) {
		if ( wipActionHandoff ) { done( wipActionHandoff ); return; }
		if ( typeof wipHandoffMintKey !== 'function' ) { done( null ); return; }
		wipHandoffMintKey( function ( data ) {
			if ( data ) { wipActionHandoff = data; }
			done( data );
		} );
	}
	/** Die Seite, zu der der Link zeigt: die bekannte Adresse, sonst die eigene Seite. */
	function wipActionOrigin() {
		var known = ( typeof wipConnectOpenOrigin === 'string' && wipConnectOpenOrigin ) ? wipConnectOpenOrigin : '';
		if ( ! known && facts && facts.target_url ) { known = String( facts.target_url ); }
		if ( ! known ) { known = String( window.location.origin || '' ); }
		return String( known ).replace( /\/$/, '' );
	}
	function wipActionOpenHandoff( origin, kopieren, checklist ) {
		origin = origin || wipActionOrigin();
		wipActionHandoffData( function ( data ) {
			if ( ! data || ! data.key ) {
				addBubble( 'assistant', i18n.handoff_failed || 'The handover could not be prepared just now. Please try again in a moment.' );
				return;
			}
			var url = wipHandoffTargetUrl( origin, data );
			if ( kopieren ) {
				var sagte = function () {
					setStatus( i18n.copy_done || 'Copied.' );
					window.setTimeout( function () { setStatus( '' ); }, 2500 );
				};
				if ( navigator.clipboard && navigator.clipboard.writeText ) {
					navigator.clipboard.writeText( url ).then( sagte, function () { window.prompt( '', url ); } );
				} else {
					window.prompt( '', url );
				}
				return;
			}
			wipHandoffOpened = true;
			window.open( url, '_blank', 'noopener' );
			if ( checklist ) {
				wipChecklistReset();
				wipHandoffAskArrived( origin, data.key );
			}
		} );
	}

	/** Das Panel `verbinden`: Adresse, Verbinden, Ich habe es verbunden. */
	function wipActionVerbindenPanel( host, flow ) {
		var box = wipActionKopf( host, flow, 'verbinden', 'WordPress verbinden', 'Nur die Verbindung. Deine Inhalte bleiben hier.' );
		var input = document.createElement( 'input' );
		input.type = 'text';
		input.id = 'wip_action_domain';
		input.className = 'wip-action-input';
		input.placeholder = wipActionWort( flow, 'feld', 'https://meine-seite.de' );
		input.setAttribute( 'aria-label', input.placeholder );
		box.appendChild( input );
		var hinweis = wipActionHinweis( '' );
		var zeile = document.createElement( 'div' );
		zeile.className = 'wip-action-row';
		var verbinden = wipActionKnopf( wipActionWort( flow, 'knopf', 'Verbinden' ), 'wip-action-btn--primary', function () {
			var display = ( typeof wipSanitizeDomainToOrigin === 'function' ) ? wipSanitizeDomainToOrigin( input.value ) : String( input.value || '' ).trim();
			if ( ! display ) {
				hinweis.textContent = i18n.target_unusable || i18n.handoff_domain_needed || 'Das ist noch keine Adresse — so etwas wie example.com.';
				input.focus();
				return;
			}
			wipConnectInputRaw = String( input.value || '' ).trim();
			wipConnectOpenOrigin = display;
			// Nur die Verbindung: der Link oeffnet die Agent-Seite im WordPress des Hosts.
			wipActionOpenHandoff( display, false, false );
		} );
		var verbunden = wipActionKnopf( wipActionWort( flow, 'knopf2', 'Ich habe es verbunden' ), '', function () {
			if ( window.WIFlow && window.WIFlow.signal ) {
				window.WIFlow.signal( 'connected', facts );
			}
		} );
		zeile.appendChild( verbinden );
		zeile.appendChild( verbunden );
		box.appendChild( zeile );
		box.appendChild( hinweis );
		return true;
	}

	/** Das Panel `uebergeben`: oeffnen oder Link kopieren. Ein Satz, keine Frage. */
	function wipActionUebergebenPanel( host, flow ) {
		var box = wipActionKopf( host, flow, 'uebergeben', 'In deinem WordPress öffnen', 'Alles gesichert. Der Link gilt 7 Tage.' );
		var zeile = document.createElement( 'div' );
		zeile.className = 'wip-action-row';
		zeile.appendChild( wipActionKnopf( wipActionWort( flow, 'knopf', 'In meinem WordPress öffnen' ), 'wip-action-btn--primary', function () {
			// `uebergeben` fragt nichts mehr (Tobias 05.12.2026): kein Checklisten-Interview
			// neben dem Panel. Die Verbindung und ihre Rueckfrage gehoeren zu `verbinden`.
			wipActionOpenHandoff( wipActionOrigin(), false, false );
		} ) );
		zeile.appendChild( wipActionKnopf( wipActionWort( flow, 'knopf2', 'Link kopieren' ), '', function () {
			wipActionOpenHandoff( wipActionOrigin(), true, false );
		} ) );
		box.appendChild( zeile );
		return true;
	}

	/** Der Countdown der Textrunde. Budget 80 s, nicht 30 (Messung 06.12.2026).
	 *
	 * Vorher stand hier "Maximum 30 s, gemessen 6 bis 18 s, typisch 12" — das galt fuer EINEN
	 * Text. Mit Denken max schreibt der Relay eine Serie von sieben Mails gemessen in 72 s
	 * (deutsch) und 49 s (englisch), ohne Denken in 14 s und 10 s. Bei 30 s stand der Zaehler
	 * auf null, waehrend die Texte noch kamen. 12 s je Mail als Puffer, sieben Mails, also
	 * 84 s; gedeckelt auf 80 s, damit der Zaehler nicht ueber eine Minute hinaus laeuft.
	 */
	var WIP_ACTION_TEXT_BUDGET = 80;
	function wipActionTextTick() {
		var el = document.getElementById( 'wip_action_sekunde' );
		if ( ! el ) {
			if ( wipActionTextTimer ) { window.clearInterval( wipActionTextTimer ); wipActionTextTimer = 0; }
			return;
		}
		var rest = Math.max( 0, Math.ceil( ( wipActionTextDeadline - Date.now() ) / 1000 ) );
		el.textContent = String( el.getAttribute( 'data-vorlage' ) || '' ).replace( '{n}', String( rest ) );
		var bar = document.getElementById( 'wip_action_bar' );
		if ( bar ) { bar.style.width = String( Math.round( ( ( WIP_ACTION_TEXT_BUDGET - rest ) / WIP_ACTION_TEXT_BUDGET ) * 100 ) ) + '%'; }
	}
	function wipActionTextStart() {
		if ( wipGenerating || ! typeInput ) { return; }
		wipTextAutoTried = true;
		wipActionTextStarted = true;
		wipActionTextRun = true;
		wipActionTextDeadline = Date.now() + ( WIP_ACTION_TEXT_BUDGET * 1000 );
		typeInput.value = 'invites';
		if ( inviteTypeInput ) { inviteTypeInput.value = 'invites'; }
		wipStartGenerate();
		if ( typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
	}
	/** Die Texte stehen: im Chat breit einblenden, nicht in den Verlauf schreiben. */
	function wipActionPreviewHide() {
		var old = document.getElementById( 'wip_mail_preview' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
	}
	function wipActionPreviewShow( content ) {
		wipActionPreviewHide();
		var row = document.createElement( 'div' );
		row.className = 'wip-msg wip-msg--assistant wip-mail-preview';
		row.id = 'wip_mail_preview';
		row.setAttribute( 'data-wip-preview', '1' );
		var bubble = document.createElement( 'span' );
		bubble.className = 'wip-bubble';
		appendFormattedText( bubble, String( content || '' ) );
		row.appendChild( bubble );
		wipChatInsert( row );
		if ( row.scrollIntoView ) {
			try { row.scrollIntoView( { block: 'nearest' } ); } catch ( e ) { /* ohne Scrollen */ }
		}
	}
	/** Der Lauf ist fertig: Text zeigen, Schritt offen lassen, auf "Passt so" warten. */
	function wipActionTextsDone( content ) {
		lastContent = content;
		wipRememberGenerated( 'invites', content );
		lastGeneratedType = 'invites';
		wipActionTextRun = false;
		wipActionTextDeadline = 0;
		setStatus( '' );
		wipGenerating = false;
		wipHideThinking();
		wipSyncSendButton();
		funnelStage = 'generated';
		wipActionPreviewShow( content );
		wipRenderFlowHost();
		wipSaveSession();
	}
	/** "Passt so": die Texte wandern in die Seitenleiste, der Chat klappt zu. */
	function wipActionTextsAccept() {
		var text = ( generatedByType && generatedByType.invites ) ? String( generatedByType.invites ) : String( lastContent || '' );
		if ( text ) {
			facts.accepted_invitation = text;
			if ( typeof updateFacts === 'function' ) { updateFacts( { accepted_invitation: facts.accepted_invitation } ); }
			if ( typeof wipRenderInviteAccordion === 'function' ) { wipRenderInviteAccordion(); }
		}
		wipActionPreviewHide();
		wipFlowContinue( 'texts_ready' );
	}
	function wipActionTextsChange( flow ) {
		var h = wipActionWort( flow, 'hinweis', '' );
		if ( h ) { setStatus( h ); }
		if ( chatInput ) { chatInput.focus(); }
	}

	/** Das Panel `texte`: Countdown, fertige Texte, oder der Start-Knopf nach einem Fehler. */
	function wipActionTextePanel( host, flow ) {
		// ERST DIE FELDER, DANN DIE TEXTE (05.12.2026): solange der Schritt noch etwas fragt
		// (Art, Gastgeber, Angebot), gehoert die Flaeche dem Chat. Kein Lauf neben einer Frage.
		if ( flow && flow.offen && flow.offen.length ) { return false; }
		var text = ( generatedByType && generatedByType.invites ) ? String( generatedByType.invites ) : '';
		var hatText = !! ( text || ( lastContent && 'invites' === lastGeneratedType ) );
		var box = wipActionKopf( host, flow, 'texte', 'Deine Texte entstehen', 'Sie entstehen zusammen, nicht einzeln.' );
		if ( hatText ) {
			if ( ! document.getElementById( 'wip_mail_preview' ) ) {
				wipActionPreviewShow( text || lastContent );
			}
			var fertig = document.createElement( 'p' );
			fertig.className = 'wip-action-fertig';
			fertig.textContent = wipActionWort( flow, 'fertig', 'Fertig. Lies die Texte und markiere, was geändert werden soll.' );
			box.appendChild( fertig );
			var zeile = document.createElement( 'div' );
			zeile.className = 'wip-action-row';
			zeile.appendChild( wipActionKnopf( wipActionWort( flow, 'passt', 'Passt so' ), 'wip-action-btn--primary', wipActionTextsAccept ) );
			zeile.appendChild( wipActionKnopf( wipActionWort( flow, 'aendern', 'Text ändern' ), '', function () { wipActionTextsChange( flow ); } ) );
			box.appendChild( zeile );
			return true;
		}
		if ( ! wipGenerating && ! wipActionTextStarted ) {
			// Der Schritt will die Texte: genau ein Lauf, ohne zweiten Klick.
			wipActionTextStarted = true;
			window.setTimeout( wipActionTextStart, 0 );
		}
		if ( wipGenerating ) {
			if ( ! wipActionTextDeadline ) { wipActionTextDeadline = Date.now() + ( WIP_ACTION_TEXT_BUDGET * 1000 ); }
			var rest = document.createElement( 'p' );
			rest.className = 'wip-action-rest';
			var sek = document.createElement( 'span' );
			sek.id = 'wip_action_sekunde';
			sek.setAttribute( 'data-vorlage', wipActionWort( flow, 'sekunde', 'Noch etwa {n} Sekunden' ) );
			var restSek = Math.max( 0, Math.ceil( ( wipActionTextDeadline - Date.now() ) / 1000 ) );
			sek.textContent = String( sek.getAttribute( 'data-vorlage' ) ).replace( '{n}', String( restSek ) );
			rest.appendChild( sek );
			box.appendChild( rest );
			var bar = document.createElement( 'div' );
			bar.className = 'wip-action-bar';
			var fuell = document.createElement( 'i' );
			fuell.id = 'wip_action_bar';
			fuell.style.width = String( Math.round( ( ( WIP_ACTION_TEXT_BUDGET - restSek ) / WIP_ACTION_TEXT_BUDGET ) * 100 ) ) + '%';
			bar.appendChild( fuell );
			box.appendChild( bar );
			if ( ! wipActionTextTimer ) { wipActionTextTimer = window.setInterval( wipActionTextTick, 1000 ); }
			return true;
		}
		// Kein Lauf und kein Text (etwa nach einem Fehler): ein ehrlicher Start-Knopf.
		var zeile2 = document.createElement( 'div' );
		zeile2.className = 'wip-action-row';
		zeile2.appendChild( wipActionKnopf( wipActionWort( flow, 'start', 'Texte schreiben' ), 'wip-action-btn--primary', function () {
			wipActionTextStarted = false;
			wipActionTextStart();
			wipRenderFlowHost();
		} ) );
		box.appendChild( zeile2 );
		return true;
	}

	function wipActionPanelRender( host, flow, aktion ) {
		if ( 'verbinden' === aktion ) { return wipActionVerbindenPanel( host, flow ); }
		if ( 'uebergeben' === aktion ) { return wipActionUebergebenPanel( host, flow ); }
		if ( 'texte' === aktion ) { return wipActionTextePanel( host, flow ); }
		return false;
	}

	function wipRenderFlowHost() {
		var host = document.getElementById( 'wip_flow_continue' );
		if ( ! host || ! window.WIFlow ) { return false; }
		var flow = window.WIFlow.state.flow;
		host.innerHTML = '';
		// DIE FREIGABE HAT VORFAHRT (Befund 05.12.2026): solange "Passt das?" offen ist,
		// steht keine zweite Reihe daneben. wipHideAccept() zeichnet danach neu.
		if ( document.getElementById( 'wip_accept' ) ) { return false; }
		// DER SCHRITT ENTSCHEIDET (Tobias 05.12.2026): traegt er eine Aktion, zeichnet die
		// Seite ihre Flaeche. `fertig` zeichnet nichts; der Frontend-Agent sagt nie "fertig".
		var aktion = wipFlowAktion( flow );
		if ( 'keine' !== aktion ) {
			if ( 'fertig' === aktion ) { return false; }
			// `texte` fragt zuerst seine Felder (Art, Gastgeber, Angebot). Solange eines offen
			// ist, gehoeren Frage und Chips dem Chat; das Panel kommt erst, wenn keines mehr
			// offen ist. Sonst starteten die Texte, waehrend die Art noch gefragt wurde
			// (05.12.2026, im Lauf gemessen: Panel "fertig" bei offenem webinar_type).
			if ( 'texte' === aktion && flow.offen && flow.offen.length ) { return false; }
			var gezeichnet = wipActionPanelRender( host, flow, aktion );
			if ( gezeichnet && host.scrollIntoView ) {
				try { host.scrollIntoView( { behavior: 'smooth', block: 'nearest' } ); } catch ( eA ) { host.scrollIntoView(); }
			}
			return gezeichnet;
		}
		if ( ! flow || ! flow.chips || ! flow.chips.length ) { return false; }
		// Vor den Texten fuehrt der Chat selbst (eine Frage zur Zeit). Der Host ist fuer den
		// roten Faden NACH den Texten da: Text zeigen/aendern, Bonus, Uebertragen, Verbinden.
		if ( ! wipFlowStepInHost( flow.jetzt ) ) { return false; }
		// NAMEN AUCH OHNE RELAY-OBERFLAECHE: die wiederhergestellte Sitzung traegt sie.
		var namen = ( wipOberflaeche && wipOberflaeche.schritte ) ? wipOberflaeche.schritte : null;
		window.WIFlow.render( host, function ( chip ) {
			// Die zwei Chips am Schritt "Der Grund zu kommen" sind AUSWEGE, keine Einladung
			// (Tobias 2026-11-28). Wer sie klickt, verlaesst den Schritt endgueltig: das
			// Interview ist beendet, nicht nur pausiert — sonst zoege ein spaeterer Zug es
			// wieder auf.
			var vorher = ( window.WIFlow.state && window.WIFlow.state.flow ) ? window.WIFlow.state.flow.jetzt : '';
			// Die zwei Chips des Schritts "Texte" halten, was sie versprechen.
			if ( chip && 'text_zeigen' === chip.id && lastContent ) { wipShowGeneratedText( lastContent ); }
			if ( chip && 'text_aendern' === chip.id && typeof wipRenderTypeChips === 'function' ) { wipRenderTypeChips(); }
			// KEIN RESET IM FRONTEND (Tobias 05.12.2026, Action-Modus, hart): der frueher hier
			// gebaute Start-over-Griff auf `neu_starten` ist zurueckgenommen. Der Frontend-Agent
			// sagt nie "fertig" und bietet kein "Von vorn beginnen"; ein neues Webinar oeffnet
			// sich daneben, Verlauf, Fakten und Lernen bleiben stehen. Der Chip wird am
			// Schritt `fertig` gar nicht mehr gezeichnet (wipFlowShouldRender).
			window.WIFlow.choose( chip, { facts: facts } ).then( function ( res ) {
				// NICHT ANGEKOMMEN HEISST: DIE REIHE STEHT WIEDER DA (Tobias 2026-12-01).
				// Vorher lief dieser Zweig auch bei einem Fehlschlag weiter, als waere der
				// Klick durch — der Grund stand nirgends. Jetzt zeichnet die Reihe neu,
				// und die Fehlerzeile sagt warum.
				if ( ! res || ! res.ok ) {
					wipRenderFlowHost();
					return;
				}
				// Die Faktenleiste zieht nach JEDEM Fluss-Klick nach (Tobias 2026-12-01):
				// wipAdoptFlow laeuft nur bei einer Chat-Antwort, nicht bei einem Chip-Klick.
				// Ohne diese Zeile blieb "Noch offen" leer, obwohl der Relay den Schritt merkte.
				if ( typeof wipSpaeterRender === 'function' ) { wipSpaeterRender(); }
				var after = window.WIFlow.state.flow;
				if ( 'bonus' === vorher && after && 'bonus' !== after.jetzt ) {
					wipBonusDone = true;
					wipBonusActive = false;
					// Auch der Ausweg schliesst die Sektion: sonst stuenden Gold und Uebergabe
					// gleichzeitig offen (Tobias 2026-12-01).
					wipBonusSectionClose();
					wipSaveSession();
				}
				if ( after && 'uebertragen' === after.jetzt && 'keine' === wipFlowAktion( after ) ) {
					// BLOCK 2b: dieselbe eine Frage, kein Dialog mit drei Achsen.
					wipHandoffSectionOpen();
				}
				wipRenderFlowHost();
			} );
		}, namen );
		// INS BILD (Tobias 2026-11-28): der naechste Schritt stand da und niemand sah ihn,
		// weil der lange Chat-Verlauf darueber lag. Nach dem Zeichnen holt die Seite ihn ins
		// Sichtfeld, auch nach einem Neuladen.
		if ( host.children.length && host.scrollIntoView ) {
			try {
				host.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
			} catch ( eScroll ) {
				host.scrollIntoView();
			}
		}
		return host.children.length > 0;
	}

	/**
	 * DER ERSTE SCREEN FRAGT SELBST (Tobias 2026-12-03).
	 *
	 * Bis heute fragte die Seite den Fluss beim Laden nur, wenn eine GESPEICHERTE Sitzung
	 * da war (`WIFlow.resume`). Ein frischer Besuch bekam gar keinen Stand: unter der
	 * Begruessung standen die vier Einstiegs-Chips, und die Frage darueber beantworteten
	 * sie nicht. Ein alter Besuch mit leerem Gespraech bekam das Gegenteil: die gemerkte
	 * Position von gestern (etwa `bonus` mit "Ueberspringen / Spaeter beantworten").
	 *
	 * Jetzt gilt: mit Gespraech wird wiederaufgenommen, ohne Gespraech beginnt der Fluss
	 * neu (neue Kennung, erste Frage). Die Sprache kommt aus dem Host, nicht aus der Seite:
	 * die Seite rendert absichtlich englisch, die Uebersetzung kommt erst danach.
	 */
	function wipFlowBoot() {
		if ( ! window.WIFlow ) { return; }
		var sprache = wipFlowHostSprache();
		if ( sprache && window.WIFlow.localeSet ) { window.WIFlow.localeSet( sprache ); }
		if ( history && history.length ) {
			// MIT FAKTEN WIEDERAUFNEHMEN (Befund 05.12.2026, Bild 2). `resume()` fragt den Relay
			// nur nach der gemerkten Schritt-ID, OHNE Fakten. Der Relay rechnet dann jeden Wert
			// des Schritts als leer und fragt das erste Feld erneut, obwohl die Antwort schon
			// im Panel steht (gemessen: nach F5 fragte er `audience_role` wieder, obwohl es
			// gefuellt war). `sync` schickt dieselben Fakten wie ein Chat-Zug; Position,
			// Fertig-Liste und Aufschub kommen weiterhin aus dem Sitzungsspeicher (`zug.js`).
			if ( ! window.WIFlow.sync ) { return; }
			var nachSync = function ( res ) {
				if ( ! res || ! res.flow || ! res.flow.jetzt ) { return; }
				wipAdoptFlow( res.flow, res.sprache, res.oberflaeche );
				var hostGezeichnet = wipRenderFlowHost();
				if ( ! hostGezeichnet && ! lastOptions && ! document.querySelector( '.wip-optrow' ) ) { renderFlowChips(); }
			};
			window.WIFlow.sync( facts, wipFlowSignale() ).then( nachSync ).catch( function () {
				// Ohne Netz bleibt die reine Wiederaufnahme als Rueckfall.
				if ( window.WIFlow.resume ) { window.WIFlow.resume().then( nachSync ).catch( function () {} ); }
			} );
			return;
		}
		// Kein Gespraech: die alte Position gilt nicht. Neue Kennung, dann die erste Frage.
		if ( window.WIFlow.resetSession ) { window.WIFlow.resetSession(); }
		if ( ! window.WIFlow.sync ) { return; }
		window.WIFlow.sync( {}, {} ).then( function ( res ) {
			if ( ! res || ! res.ok || ! res.flow || ! res.flow.jetzt ) { return; }
			wipAdoptFlow( res.flow, res.sprache, res.oberflaeche );
			wipFlowFirstQuestion();
		} ).catch( function () { /* ohne Netz bleibt die Begruessung stehen */ } );
	}

	/**
	 * Die Sprache des HOSTS fuer die Fluss-Anfrage (Tobias 2026-12-03).
	 *
	 * `cfg.locale` ist die Sprache, in der die Seite GERENDERT wurde — absichtlich englisch,
	 * damit der Seitencache nichts Besucher-Eigenes ausliefert. Die echte Sprache steht im
	 * Merkzeichen (eigene Wahl) oder in der Browsersprache; erst danach die Oberflaeche.
	 *
	 * @return {string} Sprachkuerzel, nie leer.
	 */
	function wipFlowHostSprache() {
		try {
			var c = readUiCookie();
			if ( c && langLabels && Object.prototype.hasOwnProperty.call( langLabels, c ) ) { return c; }
		} catch ( e ) { /* kein Cookie lesbar */ }
		try {
			var n = localeFromNavigator();
			if ( n && langLabels && Object.prototype.hasOwnProperty.call( langLabels, n ) ) { return n; }
		} catch ( e2 ) { /* kein Navigator */ }
		return ( typeof uiLocale === 'string' && uiLocale ) ? uiLocale : 'en';
	}

	/**
	 * GENAU EINE FRAGE AUF DEM ERSTEN SCREEN (Tobias 2026-12-03).
	 *
	 * Die Begruessung ist die Frage des ersten Schritts. Steht im Verlauf nur sie, uebernimmt
	 * sie den Satz des Registers — sonst stuenden zwei Fragen untereinander ("Worum soll es
	 * gehen?" und "Mir fehlt noch das Thema…"). Ihre Chips kommen aus demselben Eintrag.
	 *
	 * @return {boolean} Ob Chips gezeichnet wurden.
	 */
	function wipFlowFirstQuestion() {
		var block = wipFlowChipBlock( wipFlow );
		if ( ! block ) { return false; }
		var msgs = chatLog ? chatLog.querySelectorAll( '.wip-msg' ) : [];
		var begruessung = null;
		if ( msgs.length === 1 && chatLog ) {
			var b = chatLog.querySelector( '.wip-msg--assistant .wip-bubble' );
			if ( b && 'greeting' === b.getAttribute( 'data-i18n' ) ) { begruessung = b; }
		}
		if ( begruessung ) {
			begruessung.textContent = block.frage;
			// Ohne die Marke wuerde der naechste Sprachwechsel die alte Begruessung
			// zurueckschreiben und die Frage des Registers ueberschreiben.
			begruessung.removeAttribute( 'data-i18n' );
			wipDoorSyncFlow( wipFlow && wipFlow.jetzt ? wipFlow.jetzt : '' );
			// DIE ERSTE FRAGE UEBERLEBT DAS NEULADEN (Befund 05.12.2026): sie steht in der
			// Begruessungs-Bubble und wurde nie gespeichert. Nach F5 begann der Verlauf mit
			// der ersten Antwort des Hosts.
			wipHistoryFlowFrage( block.frage );
		}
		var gezeichnet = renderFlowChips( !! begruessung );
		// DER ERSTE SCREEN STEHT OBEN, NICHT UNTEN (Tobias 2026-12-03, Phase 7): auf dem Handy
		// ist Frage + vier Chips hoeher als der Verlauf. Der Anheft-Mechanismus zog ihn ans
		// Ende, und die erste Zeile der Frage war abgeschnitten. Vor der ersten Antwort ist die
		// Frage das Wichtigste: oben stehen, nicht anheften. Wer danach sendet, heftet wieder.
		if ( begruessung && chatLog ) {
			wipChatPinned = false;
			chatLog.scrollTop = 0;
			if ( typeof wipSyncJumpEnd === 'function' ) { wipSyncJumpEnd(); }
		}
		return gezeichnet;
	}

	/**
	 * Was die Seite SICHER weiss, unabhaengig vom Modell. Diese Signale gehoeren in JEDEN
	 * Fluss-Aufruf: der Relay rechnet die Position aus Fakten + Signalen neu, und ein
	 * fehlendes `texts_ready` macht "Texte" wieder offen — die Position faellt dann auf den
	 * ersten offenen Schritt zurueck. Genau das ist am 29.11.2026 nach dem Mail-Versand
	 * passiert: der `handoff_shown`-Aufruf trug nur sein eigenes Signal, und der Fluss
	 * landete wieder auf "Termin" statt auf "Verbinden" (live gemessen, mail-7).
	 *
	 * @return {object}
	 */
	function wipFlowSignale() {
		var signale = {};
		if ( lastContent ) { signale.texts_ready = true; }
		return signale;
	}

	/**
	 * Den Fluss auf den naechsten Schritt bringen und ihn zeichnen.
	 *
	 * Die Quelle bleibt der Relay: `signal` schickt ein Ereignis (texts_ready), `choose`
	 * meldet einen Chip-Klick, `render` zeichnet, was zurueckkommt. Kein Modell, keine
	 * zweite Logik in dieser Datei.
	 *
	 * @param {string} signalName Ereignis oder '' zum reinen Nachfragen.
	 */
	function wipFlowContinue( signalName ) {
		var host = document.getElementById( 'wip_flow_continue' );
		if ( ! host || ! window.WIFlow ) { return; }
		var pending = signalName ? window.WIFlow.signal( signalName, facts, wipFlowSignale() ) : window.WIFlow.resume();
		pending.then( function ( res ) {
			if ( ! res || ! res.ok ) { return; }
			var hostGezeichnet = wipRenderFlowHost();
			// DER CHAT FRAGT DEN NAECHSTEN SCHRITT (Tobias 2026-12-03): dieser Zug kam ohne
			// Tastendruck (die Texte stehen, der Fluss zieht auf `termin`). Bisher zeichnete
			// nur der Host; auf einem Chat-Schritt blieb die Frage aus und der Host sass vor
			// dem Termin ohne Frage. Dieselbe Regel wie bei jedem Chat-Zug: die Reihe des
			// vorigen Schritts gehoert weg, dann zeichnet der Register-Eintrag Frage + Chips.
			if ( ! hostGezeichnet && res.flow && ! lastOptions ) {
				wipFlow = res.flow;
				clearInlineChoices();
				renderFlowChips();
			}
		} ).catch( function () { /* der Fluss ist Zusaetzliches, nie ein Blocker */ } );
	}

	// DER UEBERGABE-BLOCK WIRD WIRKLICH ENTLASSEN (Tobias 2026-11-28, Block A 5): bis heute
	// stand #wip_handoff mit display:none im Sammelblock und wurde nie gezeigt. Sobald der
	// Fluss auf `uebertragen` steht, wird er an seine Stelle im Verlauf entlassen. Die
	// Funktion ist idempotent (wipReleaseStep prueft, ob der Block schon im Verlauf steht).
	// SEIT 2026-12-01 NICHT MEHR GERUFEN (Block 2b): die Uebergabe-Tafel erscheint nicht mehr,
	// die Sektion fragt selbst. Bleibt als Zeichen des alten Wegs stehen.
	function wipReleaseHandoffStep() {
		var block = document.getElementById( 'wip_handoff' );
		if ( ! block ) { return; }
		block.hidden = false;
		block.style.display = 'block';
		wipReleaseStep( block );
	}

	// EINE REIHE, AUCH NACH DEM SCHRITTWECHSEL (Tobias 2026-11-29, im Live-Bild gemessen):
	// die Chips des Modells, die VOR dem Host-Schritt standen, bleiben sonst stehen und stehen
	// dann ueber der Host-Reihe — im Bild "oben Mail-Chips, unten Mail-Chips". Ab hier fuehrt
	// der Host. Die Freigabe "Passt das?" (im .wip-accept-Kasten) bleibt: sie ist der Weg
	// weiter am Schritt "Texte", kein Modell-Chip.
	function wipClearStaleChatChips() {
		if ( ! chatLog ) { return; }
		var rows = chatLog.querySelectorAll( '.wip-optrow' );
		Array.prototype.forEach.call( rows, function ( el ) {
			if ( el.closest && el.closest( '.wip-accept' ) ) { return; }
			// Die drei Antworten der Uebergabe-Sektion sind die Fuehrung dieses Schritts, kein
			// stehengebliebener Modell-Chip (Tobias 2026-12-01, Block 2b).
			if ( el.classList && el.classList.contains( 'wip-optrow--uebergabe' ) ) { return; }
			el.remove();
		} );
		lastOptions = null;
		lastAsk = null;
	}

	// DIE MAIL GEHOERT ZUM UEBERGEBEN (Tobias 2026-11-29, gemessen): seit "Der Grund zu kommen"
	// selbst fragt, zeichnet die Seite die alte Drei-Wege-Wahl nicht mehr. Damit war der Weg
	// "per E-Mail schicken" nicht mehr erreichbar und die Adresszeile blieb fuer immer zu —
	// der Host konnte sich seine Texte gar nicht mehr schicken. Der Fluss sagt es ohnehin:
	// `uebertragen` ist mit `handoff_shown` fertig, und die Mail IST dieses Ereignis (der Link
	// liegt in derselben Mail). Also steht die Adresszeile an diesem Schritt, neben der Tafel.
	// SEIT 2026-12-01 NICHT MEHR GERUFEN (Block 2b): die Mail-Zeile gehoert zur Text-Sektion und
	// schliesst sie; an der Uebergabe kam sie vorher wieder hoch, obwohl sie da nicht hingehoert.
	function wipReleaseEmailStep() {
		var row = document.getElementById( 'wip_email_row' );
		if ( ! row ) { return; }
		if ( '' === String( row.style.display || '' ) || 'none' === row.style.display ) {
			row.style.display = 'flex';
		}
		if ( ! wipMoreTextsPath ) { wipMoreTextsPath = 'email'; }
		wipReleaseStep( row );
	}

	// Der Client meldet jeden uebernommenen Stand (`wi:flow`, seit 2026-11-28). Das ist die
	// EINE Stelle, durch die jede angenommene Fluss-Antwort geht — Chat-Antwort, Host-Klick,
	// Wiederaufnahme, Sync. Darum steht hier auch der Griff, der `flow.setzt` in die Fakten
	// uebernimmt (Tobias 2026-12-03): was ein Chip wirklich geschrieben hat, muss weiterreisen,
	// sonst faellt der Fluss beim naechsten Zug zurueck.
	// NACHLESE BEIM AUFBAU (2026-12-04, lokal gemessen): ist der Relay schnell, ist die
	// Wiederaufnahme des gemeinsamen Clients schon durch, BEVOR dieser Zuhörer steht. Dann
	// fehlt der `wi:flow`-Ruf, und die Fluss-Zeile blieb auf dem Schritt davor stehen
	// ("1/10 · Thema", waehrend der Client schon `zielgruppe` war). Der Nachhol-Griff liest
	// den Stand des Clients einmal, nachdem der Zuhörer steht; ein spaeterer Ruf ist harmlos,
	// weil wipFlowUebernehmen denselben Stand nicht zweimal zeichnet.
	try {
		if ( window.WIFlow && window.WIFlow.state && window.WIFlow.state.flow ) {
			wipFlowUebernehmen( window.WIFlow.state.flow, window.WIFlow.state.sprache || null, window.WIFlow.state.oberflaeche || null );
		}
	} catch ( eNachlese ) { /* der Client fehlt, der Zuhörer genuegt */ }
	if ( typeof document.addEventListener === 'function' ) {
		document.addEventListener( 'wi:flow', function ( ev ) {
			var detail = ( ev && ev.detail ) ? ev.detail : {};
			var flow = detail.flow || null;
			// 1. JEDER WEG NIMMT DIESELBE ANNAHME (Tobias 2026-12-03, auf Staging gemessen):
			// Stand, Sprache und Oberflaeche in den eigenen Zustand und ins Bild. Ohne diese
			// Zeile blieb beim Host-Klick alles auf dem alten Stand — die Zeile fehlte, die
			// Fakten-Labels standen englisch. Sie ruft NICHT den Client (kein Kreislauf).
			wipFlowUebernehmen( flow, detail.sprache || null, detail.oberflaeche || null );
			// DIE HOST-REIHE FOLGT DEM STAND (2026-12-04, im Erkunder gemessen): nach einem
			// uebernommenen Stand ohne Chat-Zug blieb die Reihe der VORIGEN Frage stehen.
			// wipRenderFlowHost raeumt #wip_flow_continue selbst und zeichnet den Schritt.
			if ( flow && typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
			// 2. Was ein Chip geschrieben hat, geht in die Fakten — nach der Annahme, damit
			// die Sitzung am Ende den NEUEN Fluss traegt und nicht den alten.
			if ( flow && flow.setzt ) { wipFlowSetztFakten( flow.setzt, flow.herkunft ); }
			// 3. EIN STAND, EINE SITZUNG: der angenommene Fluss ist der gesicherte (a).
			if ( flow ) { wipSaveSession(); }
			// BLOCK 2b (Tobias 2026-12-01): die Uebergabe-Tafel wird NICHT mehr entlassen, und
			// die Mail-Zeile kommt hier nicht zurueck: sie schliesst die Text-Sektion und hat
			// an diesem Schritt nichts mehr zu suchen (vorher stand sie hier wieder offen).
			// Stattdessen fuehrt die eine Frage der Uebergabe-Sektion.
			if ( flow && ! wipRestoring ) {
				// DER SCHRITT ENTSCHEIDET (Tobias 05.12.2026): traegt er eine Aktion, fuehrt
				// sein Panel. Die alte Uebergabe-Sektion mit ihren drei Chips oeffnet dann
				// nicht daneben — sonst stuenden zwei Flaechen fuer denselben Schritt.
				if ( 'keine' === wipFlowAktion( flow ) && 'uebertragen' === flow.jetzt ) { wipHandoffSectionOpen(); }
				else if ( 'offen' === wipHandoffSection ) { wipHandoffSectionClose(); }

				// DIE MAIL-ZEILE OEFFNET AM BONUS (Tobias 2026-12-03): nach den Texten fragt
				// der Chat erst den Termin. Erst wenn der beantwortet ist und der Fluss auf
				// `bonus` steht, kommt die Text-Sektion (E-Mail-Zeile) — nicht schon bei
				// `texte` und nicht bei jedem erneuten Melden desselben Schritts. Der Merker
				// `wipFlowLetzterSchritt` macht daraus den EINTRITT, nicht den Tick.
				if ( 'bonus' === flow.jetzt && 'bonus' !== wipFlowLetzterSchritt && '' === wipTextSection ) {
					wipTextSectionOpen();
				}
			}
			// Der letzte gemeldete Schritt, auch waehrend der Wiederherstellung: sonst gaelte
			// der erste Stand nach einem F5 als Eintritt und die Sektion ginge doppelt auf.
			if ( flow ) { wipFlowLetzterSchritt = flow.jetzt; }
			// Die vier Einstiegs-Chips folgen dem Fluss, nicht der ersten Nachricht.
			if ( flow ) { wipDoorSyncFlow( flow.jetzt ); }
			// Auf einem Host-Schritt traegt der Host die eine Reihe — alte Modell-Chips raeumen.
			// Die Antworten der Uebergabe-Sektion sind davon ausgenommen (wipClearStaleChatChips).
			if ( flow && ( 'uebertragen' === flow.jetzt || 'verbinden' === flow.jetzt ) ) { wipClearStaleChatChips(); }
			// DER GRUND ZU KOMMEN FRAGT SELBST (Tobias 2026-11-28): erreicht der Fluss den
			// Schritt, startet das Interview im Chat — Intro-Satz, dann die erste offene
			// Frage. Kein Klick noetig, kein "Noch ein Text?" davor. Der Merker verhindert
			// doppelte Start-Zuege; wipBonusReveal prueft Started/Done selbst.
			// Der Auto-Start gilt NUR, wenn die Text-Sektion zu ist (Tobias 2026-11-29,
			// Variante A). Sonst zieht der Fluss schon auf `bonus`, waehrend der Host noch
			// bei der Mail steht — genau der Fehler, den die Gegenpruefung gefunden hat.
			if ( flow && 'bonus' === flow.jetzt && 'zu' === wipTextSection && ! wipBonusDone && ! wipBonusStarted && ! wipBonusAutoTried ) {
				wipBonusAutoTried = true;
				window.setTimeout( function () {
					if ( typeof wipBonusReveal === 'function' ) { wipBonusReveal(); }
				}, 0 );
			}
			// DIE TEXTE STARTEN, WENN DIE ART STEHT (Tobias 2026-12-03, im gemischten Lauf
			// gefunden): blieb das Modell nach einer Querfrage bei der Art stehen, war das Feld
			// beantwortet, der Schritt `texte` aber nicht fertig (`texts_ready` fehlt) — und die
			// Seite wartete auf einen Zug, den niemand mehr macht. Jetzt schreibt sie selbst,
			// sobald die Art in den Fakten steht und noch kein Text da ist. Genau einmal.
			if ( flow && 'keine' === wipFlowAktion( flow ) && 'texte' === flow.jetzt && ! lastContent && ! wipGenerating && ! wipTextAutoTried
				&& ( 'live' === String( facts.webinar_type || '' ) || 'evergreen' === String( facts.webinar_type || '' ) || 'auto' === String( facts.webinar_type || '' )
					|| 'live' === String( facts.type || '' ) || 'evergreen' === String( facts.type || '' ) || 'auto' === String( facts.type || '' ) ) ) {
				wipTextAutoTried = true;
				window.setTimeout( function () {
					if ( typeof wipStartGenerate === 'function' ) { wipStartGenerate(); }
				}, 0 );
			}
		} );
	}

	// Der Uebergang ins eigene WordPress beginnt mit einem Erklaer-Satz als Chat-Bubble
	// (Tobias 2026-09-11): der Assistent sagt, was jetzt steht (Titel + Einladungen) und was
	// WebinarIgnition im eigenen WordPress daraus baut (Ablauf, Angebot, Anmeldeseite,
	// automatische Mails) — ohne dass etwas doppelt getippt wird. Danach startet der gefuehrte
	// Dialog (wipConnectStart). Ersetzt den frueheren statischen Block #wip_congrats, der mit
	// seiner grossen Schrift nicht als Chat-Text taugte. Beide Texte sind vorhanden
	// (congrats_title_v2 / congrats_body_v2) — es kommt kein neuer Schluessel dazu.
	// PRUEFER-BEFUND 2 (2026-09-11, NIEDRIG): Die Bubble wird HOECHSTENS EINMAL pro
	// Seiten-Lebensdauer gesetzt. Eine zweite Runde "Noch ein Text?" -> erzeugen ->
	// "weiter zur Webseite" darf sie nicht doppelt in den Chat schreiben. Der gefuehrte Dialog
	// ist ohnehin einmalig (wipConnectStart prueft wipConnectStarted selbst).
	// AUCH DIESER WEG IST SEIT 2026-12-01 NICHT MEHR IM ABLAUF (Block 2b): die Uebergabe stellt
	// ihre eine Frage in der Sektion. Kein Aufrufer mehr (grep 01.12.2026).
	function wipShowConnectIntro() {
		if ( wipConnectIntroShown ) {
			if ( typeof wipConnectStart === 'function' ) { wipConnectStart(); }
			return;
		}
		wipConnectIntroShown = true;
		// EREIGNIS STATT CHAT (Tobias 2026-11-28): die Uebergabe ist geoeffnet. Der Fluss
		// erfaehrt es ohne Modellaufruf und steht danach auf `verbinden`.
		if ( window.WIFlow && window.WIFlow.signal ) {
			window.WIFlow.signal( 'handoff_shown', facts );
		}
		var introTitle = i18n.congrats_title_v2 || '';
		var introBody = i18n.congrats_body_v2 || '';
		var introText = introTitle;
		if ( introBody ) { introText = introTitle ? ( introTitle + '\n\n' + introBody ) : introBody; }
		if ( introText ) { addBubble( 'assistant', introText ); }
		if ( typeof wipConnectStart === 'function' ) { wipConnectStart(); }
	}

	// Der Gold-Knopf #wip_gold_next fuehrt NUR fuer starter/stream in den gefuehrten Dialog
	// (nach den drei Bonus-Fragen) — so war es vor dem Umbau, und die dokumentierte Reihenfolge
	// "erst die 3 Bonus-Fragen, dann weiter" haengt daran. Fuer "Alles auf einmal" (invites)
	// uebernimmt der Auto-Start aus wipShowConnectIntro; dort waere der Knopf eine tote
	// Schaltflaeche, weil wipConnectStart nur einmal laeuft. Deshalb bleibt er fuer invites weg.
	function wipGoldNextIsPath() {
		return ! ( typeInput && 'invites' === typeInput.value );
	}

	// Weg (c): weiter zur Webseite — jetzt startet das Bonus-Interview im Chat, und erst
	// NACH den drei Fragen erscheint der Uebertragen-Knopf (starter/stream) bzw. der
	// gefuehrte WordPress-Dialog (invites).
	// Der Gold-Block wird mit eingeblendet: auch nach langen Sorten ohne Freigabe-Runde
	// traegt der Web-Weg die Transfer-Texte, nicht nur nach dem Feiern.
	function wipOnMoreTextsWeb() {
		wipMoreTextsPath = 'web';
		if ( goldWrap ) { goldWrap.style.display = 'block'; }
		// CHRONOLOGIE: der Gold-Block erscheint an DIESER Stelle des Verlaufs (falls er nicht
		// schon beim Feiern entlassen wurde — dann ist der Aufruf folgenlos).
		wipReleaseStep( goldWrap );
		wipRevealTransfer();
		// Tobias 2026-09-11: der statische 3-Felder-Block kommt NICHT mehr — wipBonusReveal()
		// startet jetzt das Interview im Chat (bzw. zeigt den Weiter-Knopf, wenn es schon
		// durch ist). Den gefuehrten WordPress-Dialog startet fuer invites erst
		// wipRevealBonusContinue() nach der letzten Bonus-Antwort; deshalb steht hier bewusst
		// KEIN sofortiger wipShowConnectIntro()-Aufruf mehr (er kaeme mitten ins Interview).
		if ( typeof wipBonusReveal === 'function' ) { wipBonusReveal(); }
		wipSaveSession();
	}

	// Die Transfer-Zeilen + der Uebertragen-Knopf im Gold-Block bleiben verborgen, bis der
	// Weg "weiter zur Webseite" gewaehlt ist — der Gold-Block selbst (Feier) darf sofort.
	function wipHideTransfer() {
		if ( ! goldWrap ) { return; }
		Array.prototype.forEach.call( goldWrap.querySelectorAll( '.wip-gold-transfer, .wip-gold-transfer-body, #wip_gold_next' ), function ( el ) {
			el.style.display = 'none';
		} );
	}
	function wipRevealTransfer() {
		if ( ! goldWrap ) { return; }
		Array.prototype.forEach.call( goldWrap.querySelectorAll( '.wip-gold-transfer, .wip-gold-transfer-body' ), function ( el ) {
			el.style.display = '';
		} );
		// Der Knopf nur, wenn er der Weg ist (starter/stream) UND das Bonus-Interview durch
		// ist — vorher waere er ein Weg am Interview vorbei. Fuer invites bleibt er verborgen;
		// dort startet der gefuehrte Dialog nach dem Interview. Beim Wiederherstellen steht
		// wipBonusDone schon fest (aus der Sitzung), der Knopf kommt also genau wie vor F5.
		var goldNext = document.getElementById( 'wip_gold_next' );
		// BLOCK 2b (Tobias 2026-12-01): der Knopf im Gold-Block fuehrt nicht mehr weiter. Nach
		// dem Interview uebernimmt die Uebergabe-Sektion (eine Frage, drei Antworten). Der Knopf
		// bleibt verborgen, damit nicht zwei Wege gleichzeitig offen stehen.
		if ( goldNext ) { goldNext.style.display = 'none'; }
	}

	// Restore-Helfer (THEMA-eine-frage-zur-zeit): bringt den nach "Noch ein Text?" gewaehlten
	// Weg zurueck — E-Mail-Zeile, oder Bonus + Uebertragen (Web), oder die offene Frage selbst.
	// Wird sowohl nach erreichtem Gold als auch nach langen Sorten ohne Freigabe-Runde benutzt.
	function wipRestoreMoreTextsPath( path ) {
		// Nach einem Neuladen gilt derselbe Weg wie live (Tobias 2026-11-28): die Texte
		// stehen, also kommt "Der Grund zu kommen" — nicht die alte Drei-Wege-Wahl und
		// nicht das E-Mail-Feld (das gehoert jetzt zum Schritt "Uebertragen").
		if ( path === 'web' && goldWrap ) { goldWrap.style.display = 'block'; }
		setTimeout( function () {
			if ( typeof wipRevealTransfer === 'function' ) { wipRevealTransfer(); }
			// wipBonusReveal() entscheidet selbst: Interview fortsetzen (Frage steht im
			// wiederhergestellten Verlauf), Weiter-Knopf zeigen (fertig) oder Interview
			// neu starten (noch nie begonnen).
			if ( typeof wipBonusReveal === 'function' ) { wipBonusReveal(); }
		}, 0 );
	}

	// Die Sorten-Chips (Titel+erste Einladung, Liste, WhatsApp, …) — derselbe Chip-Stil wie die
	// uebrigen Antwort-Chips (renderFlatOptions), aber mit eigenem Klick: Sorte setzen + Lauf
	// starten statt an die KI zu schicken.
	var WIP_TYPE_CHIPS = [
		{ type: 'starter', emoji: '✍️', key: 'type_starter' },
		{ type: 'list', emoji: '📧', key: 'type_list' },
		{ type: 'personal', emoji: '💬', key: 'type_personal' },
		{ type: 'facebook', emoji: '📱', key: 'type_facebook' },
		{ type: 'whatsapp', emoji: '🟢', key: 'type_whatsapp' },
		{ type: 'instagram', emoji: '📸', key: 'type_instagram' },
		{ type: 'linkedin', emoji: '💼', key: 'type_linkedin' },
		{ type: 'telegram', emoji: '✈️', key: 'type_telegram' },
		{ type: 'youtube', emoji: '▶️', key: 'type_youtube' },
		// ANDERER KANAL (Tobias 2026-09-11): für alles, was die acht nicht abdecken (Xing,
		// WeChat, Line, KakaoTalk, Viber, Zalo, Threads, …) — mehrfach benutzbar. Der Klick
		// erzeugt NICHTS: wipOnTypePicked('custom') fragt im Chat nach Kanalname + Link.
		{ type: 'custom', emoji: '➕', key: 'type_custom' },
		{ type: 'invites', emoji: '🗂️', key: 'type_invites' }
	];

	function wipRenderTypeChips() {
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow';
		WIP_TYPE_CHIPS.forEach( function ( c ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			b.textContent = c.emoji + ' ' + ( i18n[ c.key ] || c.type );
			b.addEventListener( 'click', function () {
				clearInlineChoices();
				wipOnTypePicked( c.type );
			} );
			row.appendChild( b );
		} );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	// Sorte gewaehlt: merken + erzeugen. Liegt zu dieser Sorte schon ein Text, wird er nur als
	// Bubble erneut gezeigt (kein erneuter Aufruf, keine Kosten). Sonst: falls Einladungs-Winkel
	// abgeleitet wurden, erst als Chat-Chips fragen (sie starten die Erzeugung), sonst sofort los.
	function wipOnTypePicked( type ) {
		// ANDERER KANAL (Tobias 2026-09-11): Der Chip erzeugt NICHTS. Er oeffnet den
		// Kanal-Dialog: merken, dass ein eigener Kanal gewuenscht ist, nach Name + optional
		// Link fragen (Bubble), Eingabe fokussieren. Den Kanalnamen schreibt das Modell im
		// naechsten Chat-Zug nach facts.custom_channel; erst dann startet die Erzeugung
		// (siehe der Trigger im Chat-Antwort-Pfad). So bleibt jeder Lauf ein neuer Kanal.
		if ( type === 'custom' ) {
			typeInput.value = 'custom';
			if ( inviteTypeInput ) { inviteTypeInput.value = 'custom'; }
			wipCustomPending = true;
			// ALTER EIGENER KANAL WEG (Tobias 2026-09-11): Ein frueherer Lauf darf den neuen nicht
			// faerben. Sonst trug z. B. ein vorheriger KakaoTalk-Lauf seinen Namen in den
			// naechsten Lauf, und ein „LinkedIn" bekam einen KakaoTalk-Text. Gefuellt wird nur,
			// was das Modell JETZT aus der Antwort des Hosts liest.
			// A2 (Prueferbefund 2026-09-11): NUR facts.custom_channel leeren. facts.channel
			// (einer der acht) bleibt stehen — wurde auch er geleert, verlor ein spaeterer
			// normaler Kanal seine Kanal-Zeile. Der Trigger bevorzugt ohnehin custom_channel.
			facts.custom_channel = '';
			// F1 (Prueferbefund 2026-09-11): den damaligen Kanalstand merken, BEVOR der Host den
			// neuen Kanal nennt. Ein facts.channel, das diesem Stand entspricht, ist KEIN frisch
			// gesetzter Kanal — der Trigger wartet dann (siehe wipCustomHasChannel). Erst ein
			// abweichender Wert zaehlt als „gerade genannt".
			wipCustomChannelBefore = ( facts && facts.channel ) ? String( facts.channel ).toLowerCase().trim() : '';
			var askRow = addBubble( 'assistant', i18n.custom_ask || 'Which channel would you like? Tell me its name — and if you like, the link to the channel page.' );
			// data-i18n: die Bubble soll bei einem Sprachwechsel (bzw. nach dem Wiederherstellen,
			// bevor die Strings da sind) nachuebersetzt werden — wie die anderen Bubbles.
			var askBubble = askRow.querySelector( '.wip-bubble' );
			if ( askBubble ) { askBubble.setAttribute( 'data-i18n', 'custom_ask' ); }
			if ( chatInput ) { chatInput.focus(); }
			wipSaveSession();
			return;
		}
		// ANDERER KANAL: waehlt der Host doch eine der acht Sorten, endet der Kanal-Dialog —
		// sonst koennte ein spaeterer Modell-Zug noch die Custom-Erzeugung ausloesen.
		wipCustomPending = false;
		// PRUEFER-BEFUND F2 (2026-09-11): der zuletzt genannte eigene Kanal darf NICHT im
		// Payload bleiben. Sonst reiste facts.custom_channel in den naechsten (z. B. LinkedIn-)
		// Lauf und der Text bekaeme zusaetzlich die neutrale „Eigener Kanal"-Zeile eines
		// frueheren Xing-Laufs. Serverseitig steht dieselbe Gegenprobe.
		facts.custom_channel = '';
		typeInput.value = type;
		if ( inviteTypeInput && type !== 'invites' ) { inviteTypeInput.value = type; }
		var stored = generatedByType[ type ];
		if ( stored ) {
			lastContent = stored;
			lastGeneratedType = type;
			wipShowGeneratedText( stored );
			funnelStage = 'generated';
			// FUND 2 (2026-09-09): die Freigabe erscheint auch fuer die kurzen 3x2-Streams,
			// nicht nur fuer den Starter — auch beim erneuten Zeigen eines schon erzeugten
			// kurzen Textes (KEIN neuer Aufruf, keine Kosten).
			if ( type === 'starter' || WIP_STREAM_TYPES.indexOf( type ) !== -1 ) {
				wipShowAcceptQuestion( false );
			} else {
				// THEMA-eine-frage-zur-zeit (2026-09-09): langes Spektrum ohne Freigabe-Runde —
				// auch beim erneuten Zeigen eines schon erzeugten Textes geht es weiter
				// (Tobias 2026-11-28: "Der Grund zu kommen" fragt, statt "Noch ein Text?").
				wipAfterTexts();
			}
			wipSaveSession();
			return;
		}
		if ( wipRenderDirectionChips() ) { return; }
		wipStartGenerate();
	}

	// Der Erzeugungs-Lauf: Flamme zeigen, Payload bauen und je nach Sorte streamen (kurze
	// Einladungen) oder asynchron pollen (lange Texte). Ersetzt den frueheren Generate-Knopf
	// und den Auto-Start.
	function wipStartGenerate() {
		if ( wipGenerating ) { return; }
		setError( '' );
		wipHideAccept();
		var label = ( 'starter' === typeInput.value )
			? ( i18n.writing_title_first || 'I am writing your title and your first invitation now…' )
			: ( i18n.writing_texts || 'I am writing your texts now…' );
		// wipGenerating MUSS vor setGeneratingStatus() stehen — daran haengt die Flamme.
		wipGenerating = true;
		// DER ACTION-MODUS SCHREIBT ANDERS (Tobias 05.12.2026): am Schritt `texte` bleibt der
		// Text im Chat zur Ansicht (breit, nicht im Verlauf gespeichert), und der Schritt
		// schliesst erst mit "Passt so"; danach wandern die Texte in die Seitenleiste.
		var wipFlowFuerAktion = ( window.WIFlow && window.WIFlow.state && window.WIFlow.state.flow ) ? window.WIFlow.state.flow : wipFlow;
		wipActionTextRun = ( 'texte' === wipFlowAktion( wipFlowFuerAktion ) );
		// Der Schritt `texte` schreibt die Texte ZUSAMMEN (Tobias 05.12.2026): auch wenn ein
		// anderer Weg die Erzeugung anstoesst, gilt hier die eine Sorte, nicht "Titel + erste
		// Einladung". Sonst stuende im Panel ein Text, den der Schritt nicht meint.
		if ( wipActionTextRun ) {
			if ( typeInput ) { typeInput.value = 'invites'; }
			if ( inviteTypeInput ) { inviteTypeInput.value = 'invites'; }
		}
		// NUR EIN HINWEIS (Tobias 2026-09-11): die Statuszeile OBEN im Composer zeigt den
		// Schreibzustand. Die fruehere zusaetzliche Wartezeile im Chat entfaellt hier — sonst
		// stuende derselbe Satz zweimal auf dem Schirm ("nur einmal je Hinweis").
		setGeneratingStatus( label );
		// SCHLANGE VON EINER (Tobias 2026-12-01): der Sender bleibt frei, damit die naechste
		// Nachricht warten kann. wipSyncSendButton sperrt ihn nur, wenn nichts zu senden ist
		// oder die eine Wartestelle schon belegt ist.
		wipSyncSendButton();
		var payload = wipBuildGeneratePayload();
		if ( WIP_STREAM_TYPES.indexOf( typeInput.value ) !== -1 ) {
			wipGenerateStream( payload, function ( content ) {
				wipFinishGenerate( content );
			} );
		} else {
			wipGenerateAsync( payload, function ( content ) {
				wipFinishGenerate( content );
			} );
		}
	}

	// Den fertigen Text als Assistant-Bubble zeigen.
	// OHNE „Copy text" (Tobias 2026-11-29: „Copy text braucht er nicht mehr"). Der Text
	// bleibt markierbar, und der Weg ihn mitzunehmen ist die Mail in der Text-Sektion.
	function wipShowGeneratedText( content ) {
		// DIE TERMIN-ZEILE BEIM ZEIGEN (Plan Schritt 6): gerechnet aus den Fakten, nicht vom
		// Modell erfunden. `lastContent` bleibt die Roh-Fassung; die Zeile entsteht beim Lesen.
		var roh = String( content || '' );
		var zeile = wipTerminZeileAusFacts( facts, wipFactLocale() );
		content = wipMitTerminzeile( roh, zeile );
		var row = addBubble( 'assistant', content );
		// CHRONOLOGIE: als Text-Marke kennzeichnen (der Restore setzt die Bubble damit an ihre
		// Stelle zwischen den Zuegen, nicht ans Ende).
		row.setAttribute( 'data-wip-generated', '1' );
		// ROH UND TERMIN AM KNOTEN: nur so kann der Nachlauf unten die schon gezeigte
		// Einladung neu zeichnen, wenn der Termin erst danach kommt.
		row.setAttribute( 'data-wip-roh', roh );
		row.setAttribute( 'data-wip-termin', zeile || '' );
		wipRecordTextEvent();
	}

	// DIE TERMIN-ZEILE ZIEHT NACH (Tobias 2026-12-03, auf Staging gemessen): die Texte werden
	// geschrieben, BEVOR der Host den Termin nennt (Register: texte vor termin). Ohne diesen
	// Nachlauf blieb die schon gezeigte Einladung ohne Termin-Zeile stehen, obwohl die Fakten
	// sie laengst tragen. Zeichnet nur, wenn die Zeile sich geaendert hat.
	function wipGeneratedTextRefresh() {
		var zeile = wipTerminZeileAusFacts( facts, wipFactLocale() );
		if ( ! zeile ) { return false; }
		var rows = document.querySelectorAll( '#wip_chat_log [data-wip-generated="1"]' );
		var geaendert = false;
		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ].getAttribute( 'data-wip-termin' ) === zeile ) { continue; }
			var roh = rows[ i ].getAttribute( 'data-wip-roh' );
			var bubble = rows[ i ].querySelector( '.wip-bubble' );
			if ( ! roh || ! bubble ) { continue; }
			bubble.textContent = '';
			appendFormattedText( bubble, wipMitTerminzeile( roh, zeile ) );
			rows[ i ].setAttribute( 'data-wip-termin', zeile );
			geaendert = true;
		}
		return geaendert;
	}

	// Kopieren-Logik (vorher am #wip_copy_btn), jetzt an einer beliebigen Bubble.
	function wipCopyText( text, feedbackEl ) {
		if ( ! text ) { return; }
		// DIE TERMIN-ZEILE BEIM KOPIEREN (Plan Schritt 6): dieselbe Regel wie beim Zeigen.
		text = wipMitTerminzeile( text, wipTerminZeileAusFacts( facts, wipFactLocale() ) );
		var said = function ( msg ) {
			feedbackEl.textContent = msg;
			setTimeout( function () { feedbackEl.textContent = i18n.copy_btn || 'Copy text'; }, 2500 );
		};
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( text ).then( function () {
				said( i18n.copy_done || 'Copied.' );
			} ).catch( function () {
				said( i18n.copy_failed || 'Copying was blocked.' );
			} );
			return;
		}
		said( i18n.copy_failed || 'Copying was blocked.' );
	}

	// Knopf neben der Meldung, der genau den zurueckgelegten Text noch einmal schickt. Bewusst
	// mit der schon vorhandenen Beschriftung 'submit_label' ("Send") statt eines neuen Wortes:
	// ein neuer Text stuende bis zum naechsten Uebersetzungslauf in 25 Sprachen englisch da.
	// EIN FEHLGESCHLAGENER ZUG IST NICHT WEG (Tobias 2026-12-03, Phase 5).
	//
	// Bisher gab es den "nochmal senden"-Knopf nur, wenn das Modell unlesbar geantwortet
	// hatte. Bei einem Relay-Fehler (Zeitueberschreitung, 502, leerer Rumpf) stand die
	// Fehlerzeile da und der Host musste seinen Satz neu tippen — oder den Chip erneut
	// suchen. Jetzt merkt sich die Seite den Zug (Text, Schritt, Chip, offenes Feld) und
	// schickt ihn auf einen Klick unveraendert noch einmal. Der Chip-Klick bleibt dabei
	// ein Chip-Klick: ohne `flow_step`/`flow_choice` faellt der Fluss auf den Vorschritt
	// zurueck und die Wahl waere verloren.
	var wipFailedTurn = null;
	function wipRememberFailedTurn( text, step, choice, field ) {
		if ( ! text ) { return; }
		wipFailedTurn = {
			text: String( text ),
			step: String( step || '' ),
			choice: String( choice || '' ),
			field: String( field || '' )
		};
	}
	function wipResendFailedTurn() {
		var t = wipFailedTurn;
		wipFailedTurn = null;
		setError( '' );
		if ( ! t ) { sendChat(); return; }
		wipFlowStep = t.step;
		wipFlowChoice = t.choice;
		wipPendingField = t.field;
		chatInput.value = t.text;
		try { chatInput.style.height = 'auto'; chatInput.style.height = chatInput.scrollHeight + 'px'; } catch ( e ) {}
		sendChat();
	}

	function wipOfferManualResend( grund ) {
		var errEl = document.getElementById( 'wip_error' );
		if ( ! errEl ) { return; }
		errEl.textContent = grund || i18n.retry_kept_text || i18n.generic_error;
		var btn = document.getElementById( 'wip_resend_btn' );
		if ( ! btn ) {
			btn = document.createElement( 'button' );
			btn.type = 'button';
			btn.id = 'wip_resend_btn';
			btn.className = 'wip-resend-btn';
			btn.addEventListener( 'click', function () {
				btn.remove();
				wipResendFailedTurn();
			} );
			errEl.appendChild( document.createTextNode( ' ' ) );
			errEl.appendChild( btn );
		}
		// DIE BESCHRIFTUNG SAGT, WAS DER KLICK TUT (Tobias 2026-12-03, "erneut senden"):
		// "Senden" neben einer Fehlerzeile liest sich wie der normale Sender. `retry_button`
		// ("Erneut versuchen") steht schon in allen 26 Sprachen und meint genau das.
		btn.textContent = i18n.retry_button || 'Erneut senden';
	}

	// Eine neue Fassung wurde ausgeliefert, waehrend diese Seite offen ist. Der zweite Satz der
	// Meldung ist der wichtige und er ist geprueft: der Sitzungsspeicher haengt an keiner
	// Fassungsnummer, ein Neuladen stellt Verlauf, Fakten und Entwurf unveraendert wieder her.
	// Hoechstens einmal je Seitenaufruf — ein Hinweis, der bei jeder Antwort erneut aufpoppt,
	// waere schlimmer als keiner.
	var wipVersionNoticeShown = false;
	// Cache-sicherer Neuladen-Weg (Tobias 2026-09-11): ein echtes Shift-Reload ist per JS nicht
	// moeglich, ein einmaliger URL-Parameter erzwingt denselben Effekt. Der Parameter wird beim
	// naechsten Laden sofort wieder aus der Adresse entfernt (wipStripReloadParam unten), damit
	// die Adresse sauber bleibt.
	function wipHardReload() {
		try {
			var u = new URL( window.location.href );
			u.searchParams.set( 'wip_reload', Date.now().toString( 36 ) );
			window.location.replace( u.toString() );
		} catch ( e ) { window.location.reload(); }
	}
	function wipStripReloadParam() {
		try {
			var u = new URL( window.location.href );
			if ( u.searchParams.has( 'wip_reload' ) ) {
				u.searchParams.delete( 'wip_reload' );
				// window.history, nicht history: die Unterhaltung haelt eine eigene Variable
				// `history` (Gespraechsverlauf) und verdeckt das Browser-Objekt.
				window.history.replaceState( null, '', u.toString() );
			}
		} catch ( e ) {}
	}
	wipStripReloadParam();
	function wipCheckVersion( serverVersion ) {
		if ( wipVersionNoticeShown || ! cfg.version || serverVersion === cfg.version ) { return; }
		wipVersionNoticeShown = true;
		wipSaveSession();
		var bar = document.createElement( 'div' );
		bar.className = 'wip-version-notice';
		bar.setAttribute( 'role', 'status' );
		bar.appendChild( document.createTextNode( ( i18n.version_changed || '' ) + ' ' ) );
		var reloadBtn = document.createElement( 'button' );
		reloadBtn.type = 'button';
		reloadBtn.className = 'wip-version-reload';
		reloadBtn.textContent = i18n.version_reload_btn || 'Reload page';
		reloadBtn.addEventListener( 'click', wipHardReload );
		bar.appendChild( reloadBtn );
		// Tobias 2026-09-11: nicht mehr oben in .wi-prompter-wrap (im Fokusmodus weggescrollt),
		// sondern unter dem Eingabefeld — als letztes Kind IN den Composer, direkt unter
		// .wip-composer-bar. So klebt der Hinweis mobil mit dem Eingabefeld (sticky) und bleibt
		// im Fokusmodus ohne Scrollen sichtbar.
		var composer = document.querySelector( '.wip-composer' );
		if ( composer ) {
			composer.appendChild( bar );
		} else {
			var wrap = document.querySelector( '.wi-prompter-wrap' );
			if ( wrap ) { wrap.insertBefore( bar, wrap.firstChild ); }
		}
	}

	function setStatus( text ) {
		var el = document.getElementById( 'wip_status' );
		if ( el ) { el.textContent = text || ''; }
	}
	// Statuszeile MIT der WI-Flamme — nur waehrend eines laufenden Schreibvorgangs (Tobias
	// 2026-09-10). setStatus() bleibt die reine Textzeile fuer alles andere (z. B. "Ready to go!").
	// Grund: Die Flamme stand bisher NUR in der Chat-Zeile; auf dem Handy scrollt der Chat, die
	// Statuszeile unter dem Composer ist die einzige immer sichtbare Stelle — dort war nur Text.
	function setGeneratingStatus( text ) {
		var el = document.getElementById( 'wip_status' );
		if ( ! el ) { return; }
		el.textContent = '';
		if ( cfg.flameUrl ) {
			var img = document.createElement( 'img' );
			img.className = 'wip-status-flame';
			img.src = cfg.flameUrl;
			img.alt = '';
			img.setAttribute( 'aria-hidden', 'true' );
			el.appendChild( img );
			el.appendChild( document.createTextNode( ' ' ) );
		}
		if ( text ) { el.appendChild( document.createTextNode( text ) ); }
	}
	function setError( text ) {
		var el = document.getElementById( 'wip_error' );
		if ( el ) { el.textContent = text || ''; }
	}

	chatSend.addEventListener( 'click', wipSendOrQueue );
	chatInput.addEventListener( 'keydown', function ( e ) {
		if ( e.key === 'Enter' && ! e.shiftKey ) {
			e.preventDefault();
			sendChat();
		}
	} );

	// ZITAT-BUTTON (Tobias 2026-08-31): Text in einer AGENT-Nachricht markieren -> schwebender
	// "Zitieren"-Button -> markierter Text landet als Zitat-Zeile oben im Eingabefeld, damit der
	// Gastgeber sich direkt auf den Ausschnitt beziehen kann, den er geaendert haben will.
	//
	// Portiert aus dem WI-KI-Agenten (assets/wi-agent-admin.js P3.13: wiSelectionQuote /
	// wiEnsureQuoteBtn / wiPositionQuoteBtn / wiMaybeShowQuoteBtn / wiApplyQuoteFromSelection /
	// wiBindQuoteSelection), angepasst an den Frontend-Prompter: Agent-Nachrichten tragen hier
	// die Klasse "wip-msg--assistant" (addBubble( 'assistant', … )), und statt eines separaten
	// Composer-Target-UI (das der Prompter nicht hat) landet das Zitat als "> …"-Praefix direkt
	// in der Textarea — "einleitende Zeile mit dem zitierten Text, danach die neue Eingabe".
	//
	// MOBIL-NACHRUESTUNG (Tobias 2026-10-17, iPhone-Befund: "Button erscheint nicht, stattdessen
	// kommt 'Kopieren / Auswahl suchen', und ein Tap zitiert 'Kartendetails* Powered by Stripe'").
	// Drei Fehler, drei Ursachen — jede einzeln behoben:
	//  (a) AUSLOESER: an der Auswahl hing nur `mouseup`. iOS liefert bei einer Textauswahl kein
	//      mouseup (die Auswahl kommt aus dem System), der Button erschien dort also nie. Zusaetzlich
	//      haengen jetzt `selectionchange` (mit 180ms-Debounce: WebKit feuert das bei jedem
	//      Lupen-Schritt), `pointerup` und `touchend` (beide passive) daran. `mouseup` bleibt
	//      unveraendert — der Desktop-Pfad ist damit unberuehrt.
	//  (b) ORT: der Button war `position:fixed` am VIEWPORT (unten rechts). Auf dem iPhone sass er
	//      damit ueber dem Zahlungsformular unter dem Chat, und ein Tap traf genau das. Jetzt ist er
	//      ein Kind von `.wip-composer` (der bringt `position:relative` bereits mit und sitzt mitten
	//      im Prompter-Gehaeuse) und haengt per `position:absolute` ueber dessen Oberkante. Er kann
	//      damit nur innerhalb der Composer-Breite stehen und nichts ausserhalb des Prompters
	//      erreichen. Die Rechnung steht am CSS-Block in wi-prompter.php.
	//  (c) BEZUG: `wipApplyQuoteFromSelection()` las den Text beim KLICK neu aus der Selection — auf
	//      iOS ist die Auswahl beim Antippen des Buttons aber schon zusammengebrochen, also kam
	//      nichts (oder der falsche Absatz) an. Darum wird beim ZEIGEN ein Snapshot festgehalten
	//      (Text + Nachricht + Kurzkopf), und der Klick liest NUR noch den Snapshot. Die Zitatzeile
	//      nennt ausserdem die Quelle: "> [Agent 3 · „So faengt die Nachricht an…"]: markierter
	//      Text" — bei zwei aehnlichen Saetzen weiss der Agent damit, WELCHE Stelle gemeint ist.
	var wipQuoteBtn = null;
	var wipQuoteSnap = null;
	var wipQuoteTimer = 0;

	// Kurzkopf der Nachricht: die ersten ~40 Zeichen ihres SICHTBAREN Textes, aus den Absaetzen
	// zusammengesetzt — `textContent` allein klebte zwei Absaetze ohne Leerzeichen aneinander.
	function wipQuoteHead( row ) {
		var HEAD = 40;
		var paras = row.querySelectorAll( '.wip-bubble-p' );
		var full = '';
		var i;
		if ( paras.length ) {
			var parts = [];
			for ( i = 0; i < paras.length; i++ ) { parts.push( paras[ i ].textContent ); }
			full = parts.join( ' ' );
		} else {
			var bubble = row.querySelector( '.wip-bubble' ) || row;
			full = String( bubble.textContent || '' );
		}
		full = full.replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
		if ( full.length <= HEAD ) { return full; }
		var head = full.slice( 0, HEAD );
		// Nicht mitten im Wort abschneiden, wenn das letzte Wort noch in die Kopfzeile passt.
		var cut = head.lastIndexOf( ' ' );
		if ( cut > HEAD - 12 ) { head = head.slice( 0, cut ); }
		return head.replace( /\s+$/, '' ) + '…';
	}
	// Stabile Kennung der Agent-Nachricht: ihre Nummer im Chat (1 = erste Agent-Antwort) — die
	// Zahl, die der Gastgeber selbst nachzaehlen kann. Einmal gesetzt bleibt sie stehen: neue
	// Zeilen haengen hinten an, die Nummer davor verliert dadurch nicht ihre Bedeutung.
	function wipQuoteRowKey( row ) {
		var key = row.getAttribute( 'data-wip-msg' );
		if ( key ) { return key; }
		var rows = chatLog ? chatLog.querySelectorAll( '.wip-msg--assistant' ) : [];
		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ] === row ) {
				key = String( i + 1 );
				row.setAttribute( 'data-wip-msg', key );
				return key;
			}
		}
		return '';
	}
	// Liest die aktuelle Auswahl. Gibt NUR zurueck, was in einer Agent-Nachricht des Chatlogs
	// liegt — eigene Nachrichten, das Zahlungsformular und der Rest der Seite loesen nichts aus.
	function wipSelectionQuote() {
		var sel = window.getSelection && window.getSelection();
		if ( ! sel || sel.isCollapsed || ! sel.rangeCount ) { return null; }
		var text = String( sel.toString() ).replace( /\s+/g, ' ' ).replace( /^\s+|\s+$/g, '' );
		if ( text.length < 2 ) { return null; }
		var node = sel.anchorNode;
		if ( node && 3 === node.nodeType ) { node = node.parentNode; }
		if ( ! node || ! node.closest ) { return null; }
		var row = node.closest( '.wip-msg--assistant' );
		if ( ! row || ! chatLog || ! chatLog.contains( row ) ) { return null; }
		return { text: text, row: row };
	}
	// Der Anker: der Composer im Prompter-Gehaeuse. `position:relative` bringt er bereits mit
	// (wi-prompter.php .wip-composer); die Pruefung deckt nur den Fall ab, dass ein Theme oder
	// Fremd-CSS das ueberschreibt. relative OHNE offsets verschiebt kein bestehendes Layout.
	// Warum NICHT der Chatlog als Anker: `.wip-chat-log` ist ein Scroll-Container
	// (`overflow-y:auto` in wi-prompter.php) — ein absolut positioniertes Kind darin scrollt mit
	// dem Verlauf weg und wird an seinen Raendern abgeschnitten. Der Composer sitzt dagegen
	// ausserhalb des Scrollbereichs und ist schon positioniert.
	// `offsetParent` wird bewusst NICHT als alleiniger Test benutzt: es ist auch bei
	// `position:fixed` null (Composer im Drawer-Zustand, <=560px) — ein Umstellen auf relative
	// wuerde ihn dort aus dem Bild springen lassen. Entscheidend ist die berechnete `position`.
	function wipQuoteHost() {
		// Erst im SELBEN Prompter-Gehaeuse suchen (chatLog -> .wi-prompter-wrap -> .wip-composer),
		// damit eine Seite mit zwei Promptern nicht den Button des ersten in den zweiten haengt.
		var wrap = ( chatLog && chatLog.closest ) ? chatLog.closest( '.wi-prompter-wrap' ) : null;
		var host = wrap ? wrap.querySelector( '.wip-composer' ) : null;
		if ( ! host ) { host = document.querySelector( '.wip-composer' ) || document.querySelector( '.wi-prompter-wrap' ); }
		if ( ! host ) { return null; }
		if ( 'static' === window.getComputedStyle( host ).position ) { host.style.position = 'relative'; }
		return host;
	}
	function wipEnsureQuoteBtn() {
		var host = wipQuoteHost();
		if ( ! host ) { return null; }
		if ( ! wipQuoteBtn ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.id = 'wip_quote_btn';
			b.className = 'wip-quote-btn';
			b.hidden = true;
			b.textContent = i18n.quote_action || 'Quote';
			// Desktop: ein Klick auf den Button darf die Auswahl nicht zusammenbrechen lassen.
			b.addEventListener( 'mousedown', function ( ev ) { ev.preventDefault(); } );
			// iOS: derselbe Zweck fuer Touch — WebKit bricht die Auswahl beim Antippen sonst
			// zusammen, bevor ein Handler sie lesen kann. `passive:false` ist noetig, damit
			// preventDefault wirkt; das Zitat selbst kommt aus dem Snapshot.
			b.addEventListener( 'touchstart', function ( ev ) { ev.preventDefault(); }, { passive: false } );
			b.addEventListener( 'touchend', function ( ev ) {
				ev.preventDefault();
				wipApplyQuoteSnapshot();
			}, { passive: false } );
			b.addEventListener( 'click', function () { wipApplyQuoteSnapshot(); } );
			wipQuoteBtn = b;
		}
		// Der Button gehoert IN den Prompter (Tobias 2026-10-17): als Kind des Composers. Damit
		// ist er per CSS auf dessen Breite festgelegt und kann nicht ueber Fremd-Elemente ragen.
		if ( wipQuoteBtn.parentNode !== host ) { host.appendChild( wipQuoteBtn ); }
		return wipQuoteBtn;
	}
	// Kein wipPositionQuoteBtn mehr (Tobias 2026-10-17): die Lage kommt aus CSS — right:8px,
	// bottom:calc(100% + 8px) in wi-prompter.php. Die alte Rechnung setzte right/bottom gegen den
	// VIEWPORT und war genau die Ursache dafuer, dass der Button auf dem Handy ueber dem
	// Zahlungsformular stand.
	function wipHideQuoteBtn() {
		// 2026-10-17 (Prüfer-Fund 5, Nacharbeit): den laufenden 180ms-Debounce mit abraeumen.
		// Ohne das feuerte ein kurz zuvor per `selectionchange`/`pointerup` eingeplanter Check
		// NACH Escape / Scroll / Aussentap und holte den Button wieder hervor — obwohl die
		// Auswahl weg ist. `wipQuoteTimer` lebt im selben Scope (oben neben wipQuoteSnap).
		if ( wipQuoteTimer ) {
			window.clearTimeout( wipQuoteTimer );
			wipQuoteTimer = 0;
		}
		// Snapshot mit verwerfen: sonst zitiert ein spaeterer Klick einen Ausschnitt, den der Host
		// gar nicht mehr markiert hat.
		wipQuoteSnap = null;
		if ( wipQuoteBtn ) { wipQuoteBtn.hidden = true; }
	}
	function wipMaybeShowQuoteBtn() {
		var info = wipSelectionQuote();
		if ( ! info ) { wipHideQuoteBtn(); return; }
		var b = wipEnsureQuoteBtn();
		if ( ! b ) { wipHideQuoteBtn(); return; }
		// Snapshot JETZT: Text, Nachricht und Kurzkopf. Das ist der Kern des iOS-Fixes — der Klick
		// liest danach nichts mehr aus der (dann zusammengebrochenen) Auswahl.
		wipQuoteSnap = {
			text: info.text,
			key: wipQuoteRowKey( info.row ),
			head: wipQuoteHead( info.row )
		};
		b.hidden = false;
	}
	function wipApplyQuoteSnapshot() {
		var snap = wipQuoteSnap;
		if ( ! snap || ! snap.text ) { wipHideQuoteBtn(); return; }
		var snip = snap.text;
		var MAX = 280;
		if ( snip.length > MAX ) { snip = snip.slice( 0, MAX ) + '…'; }
		// "> [Agent 3 · „Anfang der Nachricht…"]: markierter Text" — Quelle in der Zeile, damit der
		// Agent bei zwei aehnlichen Saetzen die RICHTIGE Stelle aendert. Uebersetzbar ist nur
		// "Agent %s" (i18n.quote_msg_label); Zeichensetzung und Text bleiben, wie sie sind.
		var label = String( i18n.quote_msg_label || 'Agent %s' ).replace( '%s', snap.key || '?' );
		var quoteLine = '> [' + label + ( snap.head ? ' · „' + snap.head + '"' : '' ) + ']: ' + snip;
		var existing = String( chatInput.value || '' );
		chatInput.value = quoteLine + '\n\n' + ( existing ? existing : '' );
		chatInput.style.height = 'auto';
		chatInput.style.height = chatInput.scrollHeight + 'px';
		wipHideQuoteBtn();
		try { window.getSelection().removeAllRanges(); } catch ( e ) {}
		chatInput.focus();
	}
	// Debounce fuer `selectionchange`: WebKit feuert das bei jedem Lupen-Schritt und bei jedem
	// Klick; ohne Sammlung wuerde der Button im Takt der Ereignisse blinken.
	function wipQueueQuoteCheck() {
		if ( wipQuoteTimer ) { window.clearTimeout( wipQuoteTimer ); }
		wipQuoteTimer = window.setTimeout( function () {
			wipQuoteTimer = 0;
			wipMaybeShowQuoteBtn();
		}, 180 );
	}
	function wipBindQuoteSelection() {
		document.addEventListener( 'mouseup', function () { window.setTimeout( wipMaybeShowQuoteBtn, 0 ); } );
		document.addEventListener( 'pointerup', wipQueueQuoteCheck, { passive: true } );
		document.addEventListener( 'touchend', wipQueueQuoteCheck, { passive: true } );
		document.addEventListener( 'selectionchange', wipQueueQuoteCheck, { passive: true } );
		document.addEventListener( 'mousedown', function ( e ) {
			if ( wipQuoteBtn && e.target !== wipQuoteBtn && ! wipQuoteBtn.contains( e.target ) ) { wipHideQuoteBtn(); }
		} );
		document.addEventListener( 'keydown', function ( e ) { if ( 'Escape' === e.key ) { wipHideQuoteBtn(); } } );
		// Weggescrollt = Auswahl weg: im Chatlog UND in seiner Spalte (`.wip-main` scrollt im
		// Fokusmodus). Ohne das haengt der Button ueber einer Auswahl, die nicht mehr zu sehen ist.
		if ( chatLog ) { chatLog.addEventListener( 'scroll', wipHideQuoteBtn, { passive: true } ); }
		var main = document.querySelector( '.wip-main' );
		if ( main && main !== chatLog ) { main.addEventListener( 'scroll', wipHideQuoteBtn, { passive: true } ); }
	}
	wipBindQuoteSelection();

	var typeInput = document.getElementById( 'wip_type' );
	// Schritt 1 (Tobias 2026-08-01): Die Kacheln sind jetzt von Anfang an sichtbar — der Besucher
	// waehlt die Sorte, statt blind im Standardzweig zu landen, der gar keine Einladung lieferte.
	// Klickt jemand eine der vier Einladungssorten, merkt sich #wip_invite_type sie zusaetzlich:
	// waehlt er danach "Alles auf einmal", bekommt der sechste Abschnitt genau diese Sorte.
	var inviteTypeInput = document.getElementById( 'wip_invite_type' );
	// Frontend-Paritaet (2026-08-25): Einladungs-Winkel. #wip_direction haelt den gewaehlten
	// Winkel (leer = "ohne Winkel"), #wip_directions ist die Sektion, #wip_direction_pills
	// die Kacheln darin.
	var directionInput = document.getElementById( 'wip_direction' );

	// =========================================================================================
	// ALLES IN DEN CHAT (2026-09-09): die Typ-Kacheln (#wip_type_pills), der "JE KNOPF EIN TEXT"-
	// Durchschalter und der Ergebnis-Kasten sind entfernt. Die Sorten-Wahl lebt jetzt als
	// Chat-Chips (wipAskTypeQuestion/wipRenderTypeChips weiter unten), und ein schon erzeugter
	// Text wird als Bubble erneut gezeigt statt neu bezahlt (wipOnTypePicked).
	// =========================================================================================

	// Ein wiederhergestelltes Gespraech (Session) hat schon eine Plattform gewaehlt und steht
	// mitten im Ablauf — die Winkel dann ebenfalls holen, sobald die Zielgruppe da ist.
	wipMaybeFetchDirections();

	// =========================================================================================
	// EINLADUNGS-WINKEL (2026-08-25, Frontend-Paritaet zum MCP): holt drei kurze, zielgruppen-
	// abhaengige Haltungen vom Endpunkt. ALLES IN DEN CHAT (2026-09-09): die Wahl lebt jetzt als
	// Chat-Chips (wipRenderDirectionChips, nach der Sorten-Wahl) statt als Kacheln unter den
	// Typ-Pills. Ein Ausfall ist KEIN Fehler: die Chips bleiben weg und es wird normal ohne
	// Winkel geschrieben (rueckwaertskompatibel).
	// =========================================================================================
	var wipDirectionsFetched = false;
	var wipDirectionsLoading = false;
	var wipDirectionsFingerprint = '';
	var wipDirectionsOptions = [];

	// Die Winkel-Chips nach der Sorten-Wahl: "ohne Winkel" zuerst (Default), dann die drei
	// abgeleiteten Haltungen. Klick setzt #wip_direction und startet die Erzeugung.
	function wipRenderDirectionChips() {
		var real = wipDirectionsOptions.filter( function ( o ) { return o && ! o.skip && o.value; } );
		if ( ! real.length ) { return false; }
		addBubble( 'assistant', i18n.direction_heading || 'Optional: give your invitation a direction' );
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow';
		var none = document.createElement( 'button' );
		none.type = 'button';
		none.className = 'wip-opt-btn';
		none.textContent = i18n.direction_none || 'No particular angle';
		none.addEventListener( 'click', function () {
			clearInlineChoices();
			if ( directionInput ) { directionInput.value = ''; }
			wipStartGenerate();
		} );
		row.appendChild( none );
		real.forEach( function ( opt ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			b.textContent = ( opt.label_key && i18n[ opt.label_key ] ) ? i18n[ opt.label_key ] : ( opt.label || '' );
			b.addEventListener( 'click', function () {
				clearInlineChoices();
				if ( directionInput ) { directionInput.value = opt.value || ''; }
				wipStartGenerate();
			} );
			row.appendChild( b );
		} );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
		return true;
	}

	function wipMaybeFetchDirections() {
		// Ohne Zielgruppe/Avatar kein Winkel — die Chips bleiben weg.
		if ( ! wipNoArray( facts.avatar ) && ! wipNoArray( facts.audience ) ) { return; }
		// Ohne Haekchen antwortet der Endpunkt mit leerer Ableitung; das Merkzeichen bleibt
		// bewusst UNSETZT, damit der Versuch nach dem Haekchen noch einmal laeuft (gleiche
		// Regel wie bei den Zielgruppen-Fragen).
		if ( consentBox && ! consentBox.checked ) { return; }
		if ( wipDirectionsLoading ) { return; }

		// Pro Faktensatz einmal ableiten; nur bei einer Aenderung erneut. 6a (2026-08-26): die
		// Sprache ist Teil des Fingerprints — wechselt der Gastgeber nach dem Fetch die
		// Webinar-Sprache, werden die Winkel neu abgeleitet (sonst blieben sie in der alten
		// Sprache). Der Persistenz-Mechanismus (directionFetched/Fingerprint in der Session)
		// bleibt; unveraenderter Faktensatz + Sprache -> kein Doppel-Fetch.
		var fp = wipNoArray( facts.avatar ) + '|' + wipNoArray( facts.audience ) + '|' + wipNoArray( facts.topic ) + '|' + wipNoArray( facts.offer ) + '|' + ( langSelect ? langSelect.value : '' );
		if ( wipDirectionsFetched && fp === wipDirectionsFingerprint ) { return; }

		wipDirectionsLoading = true;

		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_directions' );
		payload.append( 'nonce', nonce );
		payload.append( 'facts', JSON.stringify( facts ) );
		// PRUEFER-BEFUND B7 (2026-08-25): die Webinar-Sprache mitschicken, damit der Server den
		// Ableitungs-Prompt und die Winkel-Labels in derselben Sprache baut wie die Oberflaeche
		// (deutsch ODER englisch) — dieselbe Sprachlogik wie die uebrigen Generate-Aufrufe.
		payload.append( 'language', wipContentLanguage() );
		payload.append( 'learn_consent', '1' );
		wipAppendTestMarker( payload );

		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			wipDirectionsLoading = false;
			// PRUEFER-BEFUND B8 (2026-08-25): Merkzeichen + Fingerprint NUR bei Erfolg setzen.
			// Die einzige erreichbare success:false-Antwort ist das Rate-Limit (429) — wird sie
			// hier trotzdem als "erledigt" markiert, laeden die Winkel fuer diesen Faktensatz nie
			// nach, und der persistierte Merker haelt das ueber Reloads hinweg fest. Bei
			// success:false (Rate-Limit) nicht setzen, damit ein spaeterer Versuch neu fetcht.
			if ( data && data.success ) {
				wipDirectionsFetched = true;
				wipDirectionsFingerprint = fp;
			}
			wipDirectionsOptions = ( data && data.success && data.data && Array.isArray( data.data.options ) ) ? data.data.options : [];
		} ).catch( function () {
			wipDirectionsLoading = false;
			wipDirectionsOptions = [];
		} );
	}

	// Barometer "reicht mir" (Tobias 2026-07-30: "wer aufhoeren will, hoert auf und bekommt, was da
	// ist") — jumps straight to the writing section instead of implying more questions are required.
	// Only meaningful once facts.topic + facts.audience exist (same minimum as #wip_generate itself,
	// see updateFacts()) — before that there is nothing to write yet, so just close the barometer.
	var qualityEnoughBtn = document.getElementById( 'wip_quality_enough' );
	if ( qualityEnoughBtn ) {
		qualityEnoughBtn.addEventListener( 'click', function () {
			// ALLES IN DEN CHAT (2026-09-09): "reicht mir" fuehrt jetzt zur Sorten-Frage im Chat
			// (der Schreib-Schritt), statt zu einem (entfernten) Kachel-Block zu scrollen.
			// THEMA-eine-frage-zur-zeit (2026-09-09): auch hier NUR, wenn der Assistent fertig
			// gefragt hat (wipModelReady) — eine offene Frage wird nie mit der Sorten-Frage
			// ueberblendet. Ohne Beleg bleibt es beim bisherigen Rueckzug (Barometer zu).
			if ( wipModelReady && wipCanAskType() ) {
				wipAskTypeQuestion();
			} else {
				var wrap = document.getElementById( 'wip_quality' );
				if ( wrap ) { wrap.hidden = true; }
			}
		} );
	}

	// 2026-08-25 (Streaming fuer kurze Einladungen): die kurzen Einzelkanaele sind die
	// "3x2 Saetze"-Texte — der Gastgeber soll sie in Sekunden live entstehen sehen statt
	// auf einen Ladebalken zu starren. Sie laufen ueber die Streaming-Action; alle anderen
	// bleiben auf dem bewaehrten Puffer-Weg.
	//
	// WICHTIG (2026-09-11): Diese Liste MUSS exakt wi_prompter_type_is_short_invite() in
	// wi-prompter.php entsprechen (7 Kanaele). Stand hier nur whatsapp/personal/facebook,
	// waehrend der Server laengst auch instagram/linkedin/telegram/youtube synchron
	// beantwortete: Der Browser nahm dann den async-Job-Weg, bekam aber gar keine job_id
	// (Antwort kam synchron mit content) — er pollte "job_id=undefined" und zeigte faelschlich
	// "Dieser Schreibauftrag ist nicht mehr bekannt". Beide Listen zusammen aendern.
	var WIP_STREAM_TYPES = [ 'whatsapp', 'personal', 'facebook', 'instagram', 'linkedin', 'telegram', 'youtube' ];

	// Der gemeinsame Anfrage-Rumpf beider Wege — eine Wahrheit, kein zweiter Pfad.
	function wipBuildGeneratePayload() {
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_generate' ); // Stream setzt unten um.
		payload.append( 'nonce', nonce );
		payload.append( 'type', typeInput.value );
		// Schritt 1: welche Einladungssorte der sechste Abschnitt bekommt.
		if ( inviteTypeInput ) { payload.append( 'invite_type', inviteTypeInput.value ); }
		// Frontend-Paritaet (2026-08-25): gewaehlter Einladungs-Winkel. Leer = "ohne Winkel",
		// dann wird kein Feld geschickt und der Text entsteht ganz ohne Richtung.
		if ( directionInput && directionInput.value ) { payload.append( 'direction', directionInput.value ); }
		// Schritt 1: der gelesene PDF-Text hing bisher nur am Chat und fehlte
		// ausgerechnet dort, wo der fertige Text entsteht.
		if ( pdfText ) { payload.append( 'pdf_text', pdfText ); }
		payload.append( 'facts', JSON.stringify( facts ) );
		payload.append( 'language', wipContentLanguage() );
		payload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
		wipAppendTestMarker( payload );
		return payload;
	}

	// Der gemeinsame Abschluss einer Erzeugung — was danach sichtbar wird.
	function wipFinishGenerate( content ) {
		// LEERER TEXT IST KEIN FERTIGER TEXT (Tobias 2026-09-11): kommet hier ein leerer oder
		// nur-Leerzeichen-Text an, darf NIE „Fertig!" erscheinen — sonst steht die Meldung ohne
		// Text auf dem Schirm. Stattdessen ehrlicher Fehler + Lauf-Zustand sauber zuruecksetzen.
		if ( ! content || ! String( content ).trim() ) {
			wipGenerating = false;
			wipHideThinking();
			wipSyncSendButton();
			setStatus( '' );
			setError( i18n.generic_error );
			return;
		}
		// DER ACTION-MODUS SCHREIBT ANDERS (Tobias 05.12.2026): am Schritt `texte` bleiben die
		// Texte im Chat zur Ansicht, nicht als Chatverlauf; der Schritt schliesst erst mit
		// "Passt so". Danach wandern sie in die Seitenleiste.
		if ( wipActionTextRun && 'texte' === wipFlowAktion( wipFlow ) ) {
			wipActionTextsDone( content );
			return;
		}
		lastContent = content;
		wipRememberGenerated( typeInput.value, lastContent );
		// Kein „Fertig!"-Satz mehr (Tobias 2026-09-12): der fertige Text steht als Bubble da,
		// die Freigabe-Frage folgt — die Statuszeile daneben war doppelt und passte nicht.
		// Nur LEEREN, sonst bliebe „Dein Text wird geschrieben …" stehen.
		setStatus( '' );
		wipGenerating = false;
		wipHideThinking();
		wipSyncSendButton();
		// ALLES IN DEN CHAT (2026-09-09): der fertige Text erscheint als Chat-Bubble (mit
		// Kopieren-Knopf), nicht mehr in einem Ergebnis-Kasten unter dem Eingabefeld.
		wipShowGeneratedText( lastContent );
		// THEMA-eine-frage-zur-zeit (2026-09-09): die E-Mail-Zeile erscheint NICHT mehr von
		// selbst nach einem fertigen Text — sie gehoert ausschliesslich zum Weg "per E-Mail
		// schicken" (wipOnMoreTextsEmail). Vorher stand hier `emailRow.style.display = 'flex'`
		// und buendelte E-Mail-Feld + Kontakt-Haekchen mit dem ganzen Rest.
		// THEMA-eine-frage-zur-zeit (2026-09-11): der Fertig-Satz #wip_congrats erscheint
		// NICHT mehr von selbst nach "Alles auf einmal" — erst die Antwort auf "Noch ein
		// Text?" wird abgewartet. Nur der Weg "weiter zur Webseite" (wipOnMoreTextsWeb)
		// blendet ihn ein; "per E-Mail"/"Noch ein Text" lassen ihn verborgen.
		funnelStage = 'generated';
		// P3 v4.0: Nach dem Zwischenstopp (Titel + 1. Einladungsmail) entscheidet der
		// Gastgeber selbst, ob der Text sitzt. FUND 2 (2026-09-09): dieselbe Freigabe
		// ("Passt das?" als Chat-Frage) gehoert jetzt auch nach den kurzen 3x2-Streams
		// (whatsapp/personal/facebook) — dort fehlte sie, und der Ablauf sprang direkt
		// zum E-Mail-/Kopier-Schritt.
		if ( typeInput.value === 'starter' || WIP_STREAM_TYPES.indexOf( typeInput.value ) !== -1 ) {
			wipShowAcceptQuestion( false );
		} else {
			// THEMA-eine-frage-zur-zeit (2026-09-09): die langen Sorten (Liste, alle auf
			// einmal, …) haben keine Freigabe-Runde — ihr naechster Schritt war frueher die
			// kurze Wahl "Noch ein Text?". Seit 2026-11-28 geht es direkt weiter: "Der Grund
			// zu kommen" fragt seine drei Fragen im Chat.
			wipAfterTexts();
		}
		wipSaveSession();
	}

	// Der Stream-Weg: fetch mit Reader, SSE `data:`-Zeilen auslesen. ALLES IN DEN CHAT
	// (2026-09-09): der Text wird am Ende als Ganzes ueber onDone gerendert (die Flamme zeigt
	// den Arbeitszustand, der fertige Text erscheint als Bubble). Kommt vor dem Stream ein
	// JSON-Fehler (z. B. 429), faellt er als Error in den catch und wird angezeigt.
	function wipGenerateStream( payload, onDone ) {
		payload.set( 'action', 'wi_prompter_generate_stream' );
		return fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( res ) {
			var ct = res.headers.get( 'Content-Type' ) || '';
			if ( ct.indexOf( 'text/event-stream' ) === -1 ) {
				// Fehler VOR dem Stream (Rate-Limit, Consent …) kommt als JSON.
				return res.json().then( function ( data ) {
					throw new Error( ( data && data.data && data.data.message ) ? data.data.message : i18n.generic_error );
				} );
			}
			var reader = res.body.getReader();
			var decoder = new TextDecoder( 'utf-8' );
			var buffer = '';
			var content = '';
			var hadError = false;

			function handleEvent( event ) {
				var lines = event.split( '\n' );
				for ( var i = 0; i < lines.length; i++ ) {
					var line = lines[ i ];
					if ( line.indexOf( 'data:' ) !== 0 ) { continue; }
					var json = line.slice( 5 ).trim();
					if ( ! json || json === '[DONE]' ) { continue; }
					var data;
					try { data = JSON.parse( json ); } catch ( e ) { continue; }
					if ( data.error ) {
						hadError = true;
						setError( typeof data.error === 'string' ? data.error : i18n.generic_error );
						continue;
					}
					var delta = data.choices && data.choices[ 0 ] && data.choices[ 0 ].delta && data.choices[ 0 ].delta.content;
					if ( typeof delta === 'string' && delta ) {
						content += delta;
					}
				}
			}

			function pump() {
				return reader.read().then( function ( r ) {
					if ( r.done ) {
						if ( ! hadError && content ) {
							onDone( content );
						} else {
							// Fehler mitten im Stream oder leeres Ergebnis: den Lauf-Zustand
							// zuruecksetzen, sonst bleibt die Flamme + der gesperrte Senden-
							// Knopf fuer immer haengen (PRUEFER-BEFUND, 2026-09-09).
							wipGenerating = false;
							wipHideThinking();
							wipSyncSendButton();
							// Status-Flamme loeschen — sonst brennt "I am writing…" weiter,
							// obwohl der Lauf vorbei ist (PRUEFER-BEFUND, 2026-09-10).
							setStatus( '' );
						}
						return;
					}
					buffer += decoder.decode( r.value, { stream: true } );
					var idx;
					while ( ( idx = buffer.indexOf( '\n\n' ) ) !== -1 ) {
						handleEvent( buffer.slice( 0, idx ) );
						buffer = buffer.slice( idx + 2 );
					}
					return pump();
				} );
			}
			return pump();
		} ).catch( function ( err ) {
			wipGenerating = false;
			wipHideThinking();
			wipSyncSendButton();
			setStatus( '' );
			setError( ( err && err.message ) ? err.message : i18n.connection_error );
		} );
	}

	// Async-Job-Weg fuer lange Texte (2026-08-26): statt synchron in der Leitung zu haengen
	// (die ~120-s-Proxy-Frist von webinarignition.com kappt lange Aufrufe), nimmt der Server
	// den Auftrag sofort an und gibt eine job_id zurueck; der Browser fragt alle paar Sekunden
	// nach, bis der Text steht. Kein Doppel-Auftrag, kein haengender Spinner, ehrliche Meldung.
	// ALLES IN DEN CHAT (2026-09-09): der Knopf-Parameter ist entfallen — der Lauf-Zustand
	// lebt in wipGenerating und wird beim Erfolg (wipFinishGenerate) bzw. hier bei jedem
	// Fehlerweg zurueckgesetzt.
	function wipGenerateAsync( payload, onDone, isRetry ) {
		var pollTimer = null;
		// Einmaliger stiller Neuversuch (2026-09-11): ein Cache-Flush kann den Auftrag
		// verschwinden lassen (job_unknown); dann genau EINMAL neu starten statt aufzugeben.
		var retried = !! isRetry;
		// Falls der Worker nie startet (Spawn-Ausfall), nicht endlos pollen — nach ~4 Min
		// ehrlich abbrechen und einen erneuten Versuch anbieten, statt eines haengenden Spinners.
		var startAt = Date.now();
		var MAX_POLL_MS = 240000;
		function finish( statusText ) {
			if ( pollTimer ) { clearTimeout( pollTimer ); pollTimer = null; }
			wipGenerating = false;
			wipHideThinking();
			wipSyncSendButton();
			setStatus( statusText || '' );
		}
		// 1) Auftrag annehmen -> job_id
		return fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			if ( ! data || ! data.success ) {
				finish( '' );
				setError( ( data && data.data && data.data.message ) ? data.data.message : i18n.generic_error );
				return;
			}
			var jobId = data.data.job_id;
			// Sicherheitsnetz (2026-09-11): Antwortet der Server SYNCHRON (kurze Sorte, content
			// statt job_id), darf hier nie mit "job_id=undefined" gepollt werden — das ergab
			// faelschlich "Dieser Schreibauftrag ist nicht mehr bekannt". Lieber den fertigen
			// Text direkt nehmen. Faengt jede kuenftige Client/Server-Listen-Abweichung ab.
			if ( ! jobId ) {
				if ( typeof data.data.content === 'string' && data.data.content.trim() ) {
					finish( '' );
					onDone( data.data.content );
					return;
				}
				finish( '' );
				setError( i18n.generic_error );
				return;
			}
			// Ehrliche Meldung statt Countdown: das Schreiben dauert ~1,5 Min und die Antwort
			// kommt asynchron zurueck. Der Gastgeber sieht, dass etwas laeuft.
			setGeneratingStatus( i18n.async_writing || 'Your text is being written… it will appear here shortly.' );

			function poll() {
				pollTimer = null;
				if ( ( Date.now() - startAt ) > MAX_POLL_MS ) {
					finish( '' );
					setError( i18n.async_timeout || 'The text is taking unusually long. Please try again in a moment.' );
					return;
				}
				var p = new URLSearchParams();
				p.append( 'action', 'wi_prompter_generate_status' );
				p.append( 'nonce', nonce );
				p.append( 'job_id', jobId );
				return fetch( ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: p.toString()
				} ).then( function ( r ) { return r.json(); } ).then( function ( st ) {
					if ( st && st.success && st.data ) {
						if ( st.data.status === 'done' ) {
							// Leerer Text darf NIE als „fertig" gelten — sonst steht „Fertig!"
							// ohne Text auf dem Schirm (Tobias 2026-09-11). Ehrlicher Fehler.
							if ( ! st.data.content || ! String( st.data.content ).trim() ) {
								finish( '' );
								setError( i18n.generic_error );
								return;
							}
							finish( '' );
							onDone( st.data.content );
							return;
						}
						if ( st.data.status === 'failed' ) {
							finish( '' );
							setError( st.data.error ? st.data.error : i18n.generic_error );
							return;
						}
						if ( st.data.status === 'writing' ) {
							pollTimer = setTimeout( poll, 4000 );
							return;
						}
					}
					// Unbekannter Status / Fehler: nicht endlos pollen. Bei verschwundenem
					// Auftrag (z. B. Cache-Flush) einmal still neu starten.
					if ( st && st.data && st.data.code === 'job_unknown' && ! retried ) {
						retried = true;
						return wipGenerateAsync( payload, onDone, true );
					}
					finish( '' );
					setError( ( st && st.data && st.data.message ) ? st.data.message : i18n.generic_error );
				} ).catch( function () {
					finish( '' );
					setError( i18n.connection_error );
				} );
			}
			pollTimer = setTimeout( poll, 1500 );
		} ).catch( function () {
			finish( '' );
			setError( i18n.connection_error );
		} );
	}

	// =========================================================================================
	// ALLES IN DEN CHAT (2026-09-09): der fruehere Generate-Knopf, der Kopier-Knopf und der
	// Klapp-Knopf fuer den Ergebnis-Kasten sind entfernt — Erzeugen laeuft jetzt ueber die
	// Sorten-Chips (wipStartGenerate), Kopieren sitzt direkt in der Text-Bubble (wipCopyText),
	// und ein Ergebnis-Kasten zum Einklappen gibt es nicht mehr (der Chat scrollt selbst).
	// =========================================================================================

	// =========================================================================================
	// P3 v4.0 (Tobias 2026-08-04) — BEWERTUNG, NACHSCHAERFEN, GOLD.
	//
	// Der Ablauf, in Tobias' Reihenfolge:
	//   1. Titel + 1. Einladungsmail entstehen (Typ 'starter', oben)
	//   2. Schieberegler 1-10: "Wie stark fuehlst du dich angesprochen?"
	//   3. bei 7 oder weniger: EINE Frage, EIN Satz, und GENAU DIESER Text wird ueberarbeitet
	//   4. bei 8 bis 10: GOLD — Konfetti, Buzzer, die drei Emojis leuchten golden
	//
	// Gefeiert wird das ERGEBNIS, nicht die Antwort auf eine Frage. Bei America's Got Talent
	// drueckt die Jury den goldenen Knopf, wenn sie etwas Fertiges gesehen hat — und hier
	// entscheidet der GASTGEBER, ob es gut ist, nicht der Agent.
	// =========================================================================================
	var goldWrap = document.getElementById( 'wip_gold' );

	// Der wievielte Anlauf: 1 = der erste Text, 2 = nach dem ersten Nachschaerfen. Ohne diese
	// Zahl liesse sich im Lernbuch "beim ersten Mal gut" nicht von "erst nach dreimal
	// Nachbessern gut" unterscheiden — und genau das ist die Frage, die den Prompt bewertet.
	var wipRatingRound = 1;
	var wipGoldFired = false;
	// ALLES IN DEN CHAT (2026-09-09): der 1-10-Wert lebt nicht mehr in #wip_rating_range
	// (der Block ist entfernt), sondern in einer Variable — der Regler ist jetzt ein Chat-
	// Element (siehe wipRenderAcceptChoices). Der Wert reist weiter in die Bewertung/Lernbuch
	// (wipSendRating) und in die Uebergabe (wipHandoffMintKey).
	var wipRatingValue = 7;
	// ALLES IN DEN CHAT (2026-09-09): die Freigabe ("Passt das?") ist jetzt eine Chat-Frage.
	// wipRefinePending merkt sich, dass der naechste Chat-Zug ein Ueberarbeiten-Wunsch ist
	// (statt einer Modell-Frage) — [Nochmal aendern] startet Refine als Chat-Eingabe.
	var wipRefinePending = false;

	/**
	 * Freigabe-Frage "Passt das?" als Chat-Schritt (ALLES IN DEN CHAT, 2026-09-09).
	 * Nach dem generierten Text: eine Assistant-Bubble mit der Frage, darunter Chips
	 * [Passt]/[Nochmal aendern] + 1-10-Schieberegler als Chat-Element. [Passt] = Freigabe
	 * (accepted_invitation + Gold), [Nochmal] = Refine als Chat-Eingabe.
	 *
	 * @param {boolean} afterRefine true = der Text wurde gerade ueberarbeitet; dann fragt die
	 *                              Ueberschrift "Wie liest es sich jetzt?" statt der Erstfrage.
	 */
	function wipShowAcceptQuestion( afterRefine ) {
		var q = afterRefine
			? ( i18n.refine_done || 'Here is the reworked version. How does it read now?' )
			: ( i18n.accept_question || 'Does this fit?' );
		addBubble( 'assistant', q );
		wipRenderAcceptChoices();
		wipSaveSession();
	}

	// Der 1-10-Regler + [Passt]/[Nochmal]-Chips als EIN Chat-Element. Bewusst mit DOM-Methoden
	// gebaut (nicht innerHTML), wie die uebrigen Chat-Zeilen.
	function wipRenderAcceptChoices() {
		wipHideAccept();
		var box = document.createElement( 'div' );
		box.className = 'wip-accept';
		box.id = 'wip_accept';

		var row = document.createElement( 'div' );
		row.className = 'wip-optrow';
		var yes = document.createElement( 'button' );
		yes.type = 'button';
		yes.className = 'wip-opt-btn wip-opt-btn--yes';
		yes.textContent = i18n.accept_yes || 'Works for me';
		yes.addEventListener( 'click', wipAcceptInvitation );
		var change = document.createElement( 'button' );
		change.type = 'button';
		change.className = 'wip-opt-btn';
		change.textContent = i18n.accept_change || 'Change it';
		change.addEventListener( 'click', wipStartRefine );
		row.appendChild( yes );
		row.appendChild( change );
		box.appendChild( row );

		var hint = document.createElement( 'p' );
		hint.className = 'wip-accept-q';
		hint.textContent = i18n.rating_question || '';
		box.appendChild( hint );

		var slide = document.createElement( 'div' );
		slide.className = 'wip-accept-slide';
		var range = document.createElement( 'input' );
		range.type = 'range';
		range.min = '1';
		range.max = '10';
		range.step = '1';
		range.value = String( wipRatingValue );
		range.setAttribute( 'aria-label', i18n.rating_value_label || 'Your rating out of 10' );
		range.setAttribute( 'aria-valuetext', String( wipRatingValue ) + ' / 10' );
		var num = document.createElement( 'span' );
		num.className = 'wip-accept-num';
		num.setAttribute( 'aria-hidden', 'true' );
		num.textContent = String( wipRatingValue );
		range.addEventListener( 'input', function () {
			wipRatingValue = parseInt( range.value, 10 ) || 7;
			num.textContent = String( wipRatingValue );
			range.setAttribute( 'aria-valuetext', String( wipRatingValue ) + ' / 10' );
		} );
		slide.appendChild( range );
		slide.appendChild( num );
		box.appendChild( slide );

		var ends = document.createElement( 'div' );
		ends.className = 'wip-accept-ends';
		var low = document.createElement( 'span' );
		low.textContent = i18n.rating_low || 'Not yet';
		var high = document.createElement( 'span' );
		high.textContent = i18n.rating_high || 'Exactly right';
		ends.appendChild( low );
		ends.appendChild( high );
		box.appendChild( ends );

		wipChatInsert( box );
		// NUR EINE REIHE AUF EINMAL (Befund 05.12.2026, 13 von 30 Laeufen): die Freigabe
		// "Passt das?" stand gleichzeitig mit der Chip-Reihe des Schritts `texte` im Host
		// ("Kein Angebot / Text zeigen / Text aendern"). Beide fragen dasselbe, und der Host
		// sieht zwei Reihen untereinander. Solange die Freigabe offen ist, gehoert die Reihe
		// ihr; danach zeichnet wipHideAccept() den Schritt neu.
		var hostReihe = document.getElementById( 'wip_flow_continue' );
		if ( hostReihe ) { hostReihe.innerHTML = ''; }
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	function wipHideAccept() {
		var old = chatLog.querySelectorAll( '.wip-accept' );
		Array.prototype.forEach.call( old, function ( el ) { el.remove(); } );
		// DIE REIHE DES SCHRITTS KOMMT ZURUECK (Befund 05.12.2026): wipRenderAcceptChoices
		// hat sie fuer die Dauer der Freigabe geleert.
		if ( typeof wipRenderFlowHost === 'function' ) { wipRenderFlowHost(); }
	}

	// [Passt]: die Bewertung ins Lernbuch tragen, die Chips wegraeumen und Gold feiern —
	// wipFireGold() speichert facts.accepted_invitation (Akkordeon rechts) und macht den
	// naechsten Schritt (Gold-Block → Handoff = Folge-Thema Verbinden/Install).
	function wipAcceptInvitation() {
		wipSendRating( wipRatingValue );
		wipHideAccept();
		// DIE FREIGABE WIRD HIER FESTGEHALTEN (Gegenpruefung Opus 29.11.2026): bisher schrieb
		// wipFireGold() den freigegebenen Text aus `lastContent`. Gold wandert jetzt hinter die
		// Mail, also koennte dort ein zwischenzeitlich nachgebesserter Text als „freigegeben"
		// gespeichert werden. Der Text, der hier freigegeben wird, ist der freigegebene.
		if ( lastContent ) {
			facts.accepted_invitation = String( lastContent );
			if ( typeof updateFacts === 'function' ) { updateFacts( { accepted_invitation: facts.accepted_invitation } ); }
			if ( typeof wipRenderInviteAccordion === 'function' ) { wipRenderInviteAccordion(); }
		}
		// THEMA-eine-frage-zur-zeit (2026-09-09): nach dem Feiern kommt NICHT mehr das
		// gebuendelte Paket (Bonus + Uebertragen + E-Mail), sondern die kurze Wahl
		// "Noch ein Text?" — E-Mail-Feld, Bonus und Uebertragen-Knopf erscheinen erst
		// auf dem jeweiligen Weg (wipOnMoreTextsEmail / wipOnMoreTextsWeb).
		// Tobias 2026-11-29 (Variante A): die Wahl faellt weg. Diese Freigabe oeffnet die
		// TEXT-Sektion mit der Mail; Gold und die drei Feinschliff-Fragen kommen erst, wenn
		// diese Sektion geschlossen ist (wipTextSectionClose).
		wipAfterTexts();
	}

	// [Nochmal aendern]: Refine als Chat-Eingabe. Der naechste abgeschickte Text ist der
	// Ueberarbeiten-Wunsch (wipRefinePending), kein Modell-Zug.
	function wipStartRefine() {
		wipHideAccept();
		wipRefinePending = true;
		addBubble( 'assistant', i18n.refine_intro || 'That is a good start. Tell me honestly: what exactly does this text still need?' );
		wipSaveSession();
		if ( chatInput ) { chatInput.focus(); }
	}

	/**
	 * Goldenes Konfetti. Bewusst ohne fremde Bibliothek — ein paar Rechtecke, die fallen und
	 * sich danach selbst entfernen. pointer-events:none steht im CSS, damit waehrend des Regens
	 * nichts unklickbar wird.
	 */
	function wipConfetti() {
		try {
			if ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ) { return; }
		} catch ( e ) {}
		var layer = document.createElement( 'div' );
		layer.className = 'wip-confetti';
		layer.setAttribute( 'aria-hidden', 'true' );
		var golds = [ '#ffd54f', '#f3c73f', '#e0a800', '#fff0b3', '#c99700' ];
		var i;
		for ( i = 0; i < 90; i++ ) {
			var bit = document.createElement( 'i' );
			bit.style.left = ( Math.random() * 100 ) + 'vw';
			bit.style.background = golds[ i % golds.length ];
			bit.style.animationDuration = ( 2.4 + Math.random() * 2.2 ) + 's';
			bit.style.animationDelay = ( Math.random() * 0.9 ) + 's';
			bit.style.transform = 'rotate(' + Math.floor( Math.random() * 360 ) + 'deg)';
			layer.appendChild( bit );
		}
		document.body.appendChild( layer );
		window.setTimeout( function () {
			if ( layer.parentNode ) { layer.parentNode.removeChild( layer ); }
		}, 6000 );
	}

	/**
	 * Das Gold: Buzzer in der rechten Leiste, die drei Emojis am Eingabefeld leuchten golden,
	 * Konfetti, und der Satz, der den naechsten Schritt nennt.
	 */
	function wipFireGold() {
		wipGoldFired = true;
		// P4 (2026-09-08, Tobias UX-Runde): Gold = Zustimmung. Der gerade freigegebene
		// Einladungstext wird wortgleich in die Fakten uebernommen (facts.accepted_invitation,
		// der kanonische handoff-tragende Schluessel "accepted invitation text") und rechts im
		// neuen Akkordeon "Einladungstexte" dauerhaft angezeigt. Er reist damit auch in den
		// Backend-Agenten (P5) mit.
		if ( lastContent ) {
			facts.accepted_invitation = String( lastContent );
			// Nur dieses eine Feld melden — das ganze facts-Objekt wuerde jede Zeile neu
			// rendern und koennte die Sprach-Sonderbehandlung in updateFacts anstossen.
			if ( typeof updateFacts === 'function' ) { updateFacts( { accepted_invitation: facts.accepted_invitation } ); }
			if ( typeof wipRenderInviteAccordion === 'function' ) { wipRenderInviteAccordion(); }
		}
		var buzzer = document.getElementById( 'wip_buzzer' );
		// Die Leiste kann noch verborgen sein, wenn jemand sehr schnell durch ist — ohne sie
		// waere der Buzzer da und trotzdem unsichtbar.
		wipRevealSidebar();
		if ( buzzer ) { buzzer.classList.add( 'is-on' ); }
		// Die drei Emojis: Bueroklammer, Weltkugel, Mikrofon.
		[ 'wip_pdf_btn', 'wip_link_btn', 'wip_mic' ].forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el ) { el.classList.add( 'is-gold' ); }
		} );
		wipConfetti();
		if ( goldWrap ) {
			goldWrap.style.display = 'block';
			// THEMA-eine-frage-zur-zeit (2026-09-09): Bonus-Fragen UND Uebertragen-Knopf
			// gehoeren jetzt zum Weg "weiter zur Webseite" — nicht mehr automatisch zum Gold.
			// Die Transfer-Zeilen + der Knopf im Gold-Block bleiben bis dahin ausgeblendet
			// (wipHideTransfer); wipOnMoreTextsWeb holt sie mit wipRevealTransfer() zurueck.
			if ( typeof wipHideTransfer === 'function' ) { wipHideTransfer(); }
			// Kein scrollIntoView mehr zum Gold: direkt darauf folgt die "Noch ein Text?"-Frage
			// (wipAskMoreTextsQuestion), und deren Chat-Scroll haelt die Wahl im Blick.
		}
		// CHRONOLOGIE (Tobias 2026-09-11): das Gold wird an der aktuellen Stelle des Verlaufs
		// eingefuegt — die naechste Chat-Zeile ("Noch ein Text?") landet darunter, der Verlauf
		// bleibt chronologisch.
		wipReleaseStep( goldWrap );
		funnelStage = 'gold';
	}

	// P4 (2026-09-08, Tobias UX-Runde): das Akkordeon "Einladungstexte" rechts. Zeigt den
	// freigegebenen Text (facts.accepted_invitation) dauerhaft an; erscheint erst mit dem
	// ersten Text und ist ueber die Kopfzeile ein-/ausklappbar. Aufruf bei jedem Gold und bei
	// der Wiederherstellung — einmal verdrahtet (Toggle), mehrfach gerendert.
	function wipRenderInviteAccordion() {
		var inviteWrap = document.getElementById( 'wip_invite' );
		if ( ! inviteWrap ) { return; }
		var body = document.getElementById( 'wip_invite_body' );
		var text = ( facts && facts.accepted_invitation ) ? String( facts.accepted_invitation ).trim() : '';
		if ( ! text ) {
			inviteWrap.hidden = true;
			return;
		}
		inviteWrap.hidden = false;
		if ( body ) { body.textContent = text; }
	}

	var inviteToggle = document.getElementById( 'wip_invite_toggle' );
	if ( inviteToggle ) {
		inviteToggle.addEventListener( 'click', function () {
			var wrap = document.getElementById( 'wip_invite' );
			if ( ! wrap ) { return; }
			var open = ! wrap.classList.contains( 'is-open' );
			wrap.classList.toggle( 'is-open', open );
			wrap.classList.toggle( 'is-closed', ! open );
			inviteToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
	}

	// DER STIFT AN DEN EINLADUNGSTEXTEN (Tobias 05.12.2026, Schritt-Modell S5). "Invitation
	// texts" war der einzige Punkt der Faktenleiste ohne Stift. Er oeffnet DENSELBEN Weg wie
	// der Chip "Text aendern" im Chat: die Sorten-Auswahl (wipRenderTypeChips), ein Klick
	// erzeugt neu. Kein zweiter Aenderungsweg, keine zweite Quelle.
	var inviteEdit = document.getElementById( 'wip_invite_edit' );
	if ( inviteEdit ) {
		inviteEdit.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			if ( typeof wipRenderTypeChips === 'function' ) { wipRenderTypeChips(); }
		} );
	}

	/**
	 * Die Note ins Lernbuch. Eigener, billiger Endpunkt (wi_prompter_ajax_rate) — er ruft keine
	 * KI und zaehlt deshalb nicht gegen die Gespraechsbremse. Schlaegt der Aufruf fehl, merkt
	 * der Gastgeber davon nichts: seine Bewertung wirkt trotzdem sofort auf dem Bildschirm.
	 * Die Note ist eine Messung, kein Arbeitsschritt.
	 */
	function wipSendRating( value ) {
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_rate' );
		payload.append( 'nonce', nonce );
		payload.append( 'rating', String( value ) );
		payload.append( 'rating_round', String( wipRatingRound ) );
		payload.append( 'type', typeInput ? typeInput.value : 'starter' );
		payload.append( 'facts', JSON.stringify( facts ) );
		payload.append( 'language', wipContentLanguage() );
		payload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
		wipAppendTestMarker( payload );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).catch( function () {} );
	}

	// ALLES IN DEN CHAT (2026-09-09): der Refine-Lauf. [Nochmal aendern] setzt wipRefinePending,
	// der naechste abgeschickte Chat-Text ist der Ueberarbeiten-Wunsch (kein Modell-Zug).
	// NUR DIESER EINE TEXT wird ueberarbeitet — nichts anderes wird neu erzeugt. Die Vorlage
	// kommt aus dem Browser, weil dort der Text liegt, den er wirklich vor sich sieht.
	function wipRunRefine( wish ) {
		wish = ( wish || '' ).trim();
		if ( ! wish || ! lastContent ) { return; }
		setError( '' );
		wipGenerating = true;
		// NUR EIN HINWEIS (Tobias 2026-09-11): Statuszeile oben im Composer statt Wartezeile im Chat.
		setGeneratingStatus( i18n.writing_texts || 'I am writing your texts now…' );
		// SCHLANGE VON EINER (Tobias 2026-12-01): der Sender bleibt frei, damit die naechste
		// Nachricht warten kann. wipSyncSendButton sperrt ihn nur, wenn nichts zu senden ist
		// oder die eine Wartestelle schon belegt ist.
		wipSyncSendButton();

		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_generate' );
		payload.append( 'nonce', nonce );
		payload.append( 'type', 'refine' );
		payload.append( 'previous_text', lastContent );
		payload.append( 'refine_wish', wish );
		payload.append( 'rating', String( wipRatingValue ) );
		payload.append( 'rating_round', String( wipRatingRound ) );
		if ( pdfText ) { payload.append( 'pdf_text', pdfText ); }
		payload.append( 'facts', JSON.stringify( facts ) );
		// PRUEFER-BEFUND B5 (2026-08-25): der Refine-Weg baute seinen Payload separat und liess
		// `direction` weg. Jetzt genauso wie im normalen Erzeugen (wipBuildGeneratePayload).
		if ( directionInput && directionInput.value ) { payload.append( 'direction', directionInput.value ); }
		payload.append( 'language', wipContentLanguage() );
		payload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
		wipAppendTestMarker( payload );

		// Async-Job-Weg (2026-08-26): 'refine' ist eine lange Sorte und laeuft wie die
		// uebrigen langen Texte ueber den Job — der Browser pollt, bis der ueberarbeitete
		// Text da ist.
		wipGenerateAsync( payload, function ( content ) {
			lastContent = content;
			wipRememberGenerated( 'refine', lastContent );
			wipGenerating = false;
			wipHideThinking();
			wipSyncSendButton();
			wipShowGeneratedText( lastContent );
			wipRatingRound = wipRatingRound + 1;
			funnelStage = 'refined';
			// Und wieder freigeben lassen — der Kreis schliesst sich, bis es sitzt.
			wipShowAcceptQuestion( true );
			wipSaveSession();
		} );
	}

	// =========================================================================================
	// P4 v4.0 (Tobias 2026-08-04) — DER UEBERGANG INS PLUGIN.
	//
	// Zwei Wege nebeneinander, keiner versteckt: kostenloser Zugang (niedrigste Huerde) und
	// Testphase mit Zahlungsdaten (Tobias: "wer Zahlungsdetails eingibt, hat mehr Erfolg mit
	// dem Plugin"). Beide laufen ueber den Freemius-Checkout, der Name und Adresse mit SEINEM
	// eigenen Zustimmungsweg erhebt — deshalb gibt es hier kein eigenes Adressfeld.
	//
	// Und daneben, NICHT dahinter gesperrt: der Weg fuer alle, die WordPress und
	// WebinarIgnition schon haben. Sie durch eine Anmeldung zu schicken, die sie laengst
	// hinter sich haben, waere eine erfundene Huerde.
	//
	// Der Schluessel entsteht erst hier, auf Klick, per AJAX. Er steht NIRGENDS im Quelltext
	// dieser Seite — das ist Absicht, sonst waere "einmal gueltig" wertlos.
	// =========================================================================================
	var handoffWrap = document.getElementById( 'wip_handoff' );
	var handoffStatus = document.getElementById( 'wip_handoff_status' );
	var handoffDomain = document.getElementById( 'wip_handoff_domain' );
	// P5 v4.0: "Gold erreicht UND weitergegangen" ist die Bedingung, unter der der
	// Abbruch-Hinweis schweigt — wer hier steht, hat nichts mehr zu verlieren. Das Gold allein
	// reicht nicht: zwischen Buzzer und diesem Block liegt genau der Schritt, um den es geht.
	var wipHandoffOpened = false;

	function wipHandoffSay( text, isError ) {
		if ( ! handoffStatus ) { return; }
		handoffStatus.textContent = text || '';
		handoffStatus.classList.toggle( 'is-error', !! isError );
	}

	/**
	 * Einen frischen Einmal-Schluessel holen.
	 *
	 * Jeder Klick holt einen NEUEN — ein Schluessel gilt genau einmal, also waere ein
	 * gemerkter beim zweiten Versuch schon verbraucht. Lieber ein zusaetzlicher billiger
	 * Aufruf als ein Link, der beim zweiten Anlauf ins Leere fuehrt.
	 *
	 * @param {Function} done Bekommt { key, source } oder null.
	 */
	function wipHandoffMintKey( done ) {
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_handoff' );
		payload.append( 'nonce', nonce );
		payload.append( 'facts', JSON.stringify( facts ) );
		// ALLE erzeugten Texte, nicht nur der zuletzt gezeigte (Tobias 2026-08-05) - siehe
		// wipAllGeneratedText() oben. Die Gegenseite im Plugin nimmt genau ein 'text'-Feld
		// (wi_agent_handoff_to_session(), Kappung bei 12000 Zeichen), deshalb ein Block statt
		// mehrerer Felder: so reist alles mit, ohne dass drueben etwas geaendert werden muss.
		payload.append( 'content', wipAllGeneratedText() );
		payload.append( 'rating', String( wipRatingValue || 0 ) );
		// P6 v4.0: die Zustimmung muss MITREISEN, sonst schweigt wi_prompter_learn_consent_ok()
		// drueben und das Lernbuch bekommt von diesem Schritt nie etwas zu sehen. Genau daran ist
		// der erste Versuch gescheitert: der Eintrag war gebaut, die Liste stimmte, die Felder
		// waren gefuellt — und trotzdem null Zeilen, weil diese eine Zeile fehlte. Dieselbe
		// Schreibweise wie an den vier anderen Aufrufstellen, kein neuer Mechanismus.
		payload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
		wipAppendTestMarker( payload );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			if ( data && data.success && data.data && data.data.key ) {
				done( data.data );
				return;
			}
			done( null );
		} ).catch( function () { done( null ); } );
	}

	// =========================================================================================
	// EINE FRAGE, WEIL MESSEN NICHT GEHT (Tobias 2026-08-05, Befund 1).
	//
	// Er hat den Uebergabe-Link auf einer echten Kundenseite eingeloest — WordPress da,
	// WebinarIgnition da, Fassung 4.17.28 — und bekam dort "Noch nichts gesammelt". Ohne
	// Fehlermeldung. Der Grund: die Gegenstelle inc/wi-agent-handoff.php kam erst mit 4.17.197.
	//
	// ERKENNEN GEHT NICHT, UND ZWAR PRINZIPIELL: Die Pruefung dieser Seite fragt
	// GET /wp-json/wi/v1 ab. 200 heisst "WebinarIgnition laeuft dort" — die FASSUNG steht dort
	// nicht, und eine alte Fassung kann sich nicht selbst melden, weil sie keinen
	// Versions-Endpunkt kennt.
	//
	// EINE VERSIONSAUSKUNFT WAERE DER NAHELIEGENDE WEG UND IST AUSDRUECKLICH ABGELEHNT: eine
	// Fassungsnummer nach aussen ist ein Fingerabdruck. Wer sie abfragen kann, sucht das Netz
	// nach Seiten mit derselben Fassung ab und trifft alle mit demselben bekannten Loch auf
	// einmal. Auch die schwaechere Form ohne Zahl faellt weg: das FEHLEN der Antwort verraet
	// dasselbe.
	//
	// Also wird der Mensch gefragt. Er sieht, was wir nicht sehen koennen. Antwort oertlich, weil
	// sie feststeht — kein KI-Aufruf fuer eine Auskunft, die das Modell nicht hat.
	// =========================================================================================
	var wipHandoffAskShown = false;

	// =========================================================================================
	// DIE INTERAKTIVE CHECKLISTE NACH DER UEBERGABE (Tobias 2026-09-11).
	//
	// Vorher warf der "Nein"-Zweig ALLE Ursachen auf einmal hin (falsche Adresse, nicht
	// eingeloggt, alte Fassung, Lizenz) — der Gastgeber musste selbst raten, welche die seine
	// ist. Jetzt laeuft er Schritt fuer Schritt durch EINE Frage nach der anderen, sortiert
	// nach Groesse (der groesste Blocker zuerst). Jeder Schritt hat Antwort-Chips; die
	// Reihenfolge ist fest:
	//   1. Sind die Texte angekommen?          -> ja: fertig.
	//   2. Dieselbe Adresse wie oben?          -> nein: Adresse korrigieren.
	//   3. Ist WebinarIgnition dort aktiv?     -> nein: Plugin-Seite oeffnen, aktivieren.
	//   4. Kostenlos oder Premium?             -> Bedingung fuer 5./6.
	//   5. Lizenz noch gueltig?   (nur Premium)
	//   6. Fassung aktuell?       (nur Premium)
	// Am Ende steht immer der Weg zurueck: Link erneut oeffnen. Der Link gilt 7 Tage und
	// mehrfach, es geht also nichts verloren.
	//
	// FREIER TEXT BLEIBT FREI: die Chips tragen .wip-checklist-step, NICHT .wip-optrow/.wip-ask
	// — clearInlineChoices() (das jeder freie Chat-Zug ausloest) raeumt nur diese zwei weg und
	// laesst die Checkliste stehen. Der Gastgeber darf also jederzeit zwischendurch frei tippen.
	//
	// KEIN KI-AUFRUF: jede Antwort steht fest, das Modell hat die Zielinstallation nie gesehen.
	// Es reist nur die eine bestehende Server-Messung fuer Schritt 1 (ja/nein, sonst nichts).
	// =========================================================================================
	var wipChecklist = null;      // { origin, premium, keepLicenceStep, passed:{}, step, finished, finishText, finishPlugins }
	var wipChecklistEl = null;    // Fortschritts-Kasten (.wip-checklist), waechst in place
	var WIP_CHECKLIST_BASE = [ 'hocheck_step_arrived', 'hocheck_step_addr', 'hocheck_step_active', 'hocheck_step_version' ];

	/**
	 * Die Checkliste zuruecksetzen. Wird bei JEDEM neuen Uebergabe-Link gerufen, damit ein
	 * zweiter Anlauf wieder mit Schritt 1 beginnt statt an einer alten Frage haengen zu bleiben.
	 */
	function wipChecklistReset() {
		// Einen noch laufenden Abhol-Poll stoppen (A1): ein zweiter Anlauf darf nicht von der
		// spaeten Antwort des ersten gestoert werden.
		wipHandoffPickedStop();
		wipChecklist = null;
		wipChecklistEl = null;
		wipHandoffAskShown = false;
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-checklist, .wip-checklist-step' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
	}

	/**
	 * Einen Schritt als WIRKLICH bestanden/bejaht markieren (A1). Nicht mehr aus der reinen
	 * Index-Rechnung: eine verneinte Bedingung darf nie den gruenen Haken bekommen.
	 */
	function wipChecklistPass( key ) {
		if ( ! wipChecklist ) { wipChecklist = { origin: null, premium: null, passed: {}, step: '' }; }
		if ( ! wipChecklist.passed ) { wipChecklist.passed = {}; }
		wipChecklist.passed[ key ] = true;
	}

	/**
	 * Der Plan dieses Durchlaufs. Lizenz/Update haengen NUR am WIRKLICH ausgewerteten
	 * Premium-Zustand (A4) — 'free'/'unknown' heisst, die beiden Schritte gehoeren nicht dazu.
	 * Sonderfall: Premium erkannt, Lizenz dann abgelaufen/frei (keepLicenceStep) haelt den
	 * Lizenz-Schritt sichtbar, weil dort der Befund steht.
	 */
	function wipChecklistPlan() {
		var plan = WIP_CHECKLIST_BASE.slice();
		var premium = wipChecklist ? wipChecklist.premium : null;
		if ( 'premium' === premium ) {
			plan.push( 'hocheck_step_licence', 'hocheck_step_update' );
		} else if ( wipChecklist && wipChecklist.keepLicenceStep ) {
			plan.push( 'hocheck_step_licence' );
		}
		return plan;
	}

	/**
	 * Den Fortschritt zeichnen (A1): was erledigt ist, wo wir stehen, was noch kommt. Ein Kasten,
	 * der an Ort und Stelle waechst (nicht pro Schritt ein neuer), damit der Verlauf schlank
	 * bleibt und "welcher Schritt, was noch" trotzdem sichtbar ist.
	 *
	 * `is-done` NUR, wenn der Schritt wirklich bestanden wurde (wipChecklistPass) — der aktuelle
	 * Schritt (auch der letzte) ist `is-current` und damit nie gruen; ein verneinter Schritt
	 * bleibt offen.
	 *
	 * @param {string} currentKey Der Schritt, der gerade laeuft ('' = alle beantwortet/erledigt).
	 */
	function wipChecklistProgress( currentKey ) {
		var plan = wipChecklistPlan();
		var passed = ( wipChecklist && wipChecklist.passed ) ? wipChecklist.passed : {};
		if ( ! wipChecklistEl || ! wipChecklistEl.parentNode ) {
			wipChecklistEl = document.createElement( 'div' );
			wipChecklistEl.className = 'wip-checklist';
			wipChatInsert( wipChecklistEl );
		}
		while ( wipChecklistEl.firstChild ) { wipChecklistEl.removeChild( wipChecklistEl.firstChild ); }
		var ul = document.createElement( 'ul' );
		ul.className = 'wip-checklist-list';
		plan.forEach( function ( key ) {
			var li = document.createElement( 'li' );
			var isCurrent = ( '' !== currentKey && key === currentKey );
			li.className = isCurrent ? 'is-current' : ( passed[ key ] ? 'is-done' : '' );
			var label = document.createElement( 'span' );
			label.setAttribute( 'data-i18n', key );
			label.textContent = i18n[ key ] || key;
			li.appendChild( label );
			ul.appendChild( li );
		} );
		wipChecklistEl.appendChild( ul );
	}

	/**
	 * Antwort-Chips eines Checklisten-Schritts. Bewusst NICHT .wip-optrow/.wip-ask: so
	 * ueberstehen sie einen freien Chat-Zug (clearInlineChoices) und blockieren ihn nicht.
	 */
	function wipChecklistChips( options, onPick ) {
		if ( ! options || ! options.length ) { return null; }
		var row = document.createElement( 'div' );
		row.className = 'wip-checklist-step';
		options.forEach( function ( opt ) {
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			if ( opt.key ) {
				var span = document.createElement( 'span' );
				span.setAttribute( 'data-i18n', opt.key );
				span.textContent = i18n[ opt.key ] || opt.fallback || opt.key;
				b.appendChild( span );
			} else {
				b.textContent = opt.label || '';
			}
			b.addEventListener( 'click', function () {
				if ( row.parentNode ) { row.parentNode.removeChild( row ); }
				if ( typeof onPick === 'function' ) { onPick( opt.id ); }
			} );
			row.appendChild( b );
		} );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
		return row;
	}

	/**
	 * Einen Schritt zeichnen: Fortschritt + GENAU EINE Frage + Antwort-Chips.
	 *
	 * @param {string} stepKey     Fortschritts-Zeile dieses Schritts.
	 * @param {string} questionKey i18n-Schluessel der Frage (fuer den Sprachwechsel).
	 * @param {string} question    Der Fragetext selbst.
	 * @param {Array}  options     [{ id, key|label }].
	 * @param {Function} onPick    Bekommt die id der gewaehlten Antwort.
	 */
	function wipChecklistAsk( stepKey, questionKey, question, options, onPick ) {
		if ( wipChecklist ) {
			wipChecklist.step = stepKey;
			wipChecklist.finished = false;
		}
		wipChecklistProgress( stepKey );
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-checklist-step' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
		var row = addBubble( 'assistant', question );
		var bubble = row ? row.querySelector( '.wip-bubble' ) : null;
		if ( bubble && questionKey ) { bubble.setAttribute( 'data-i18n', questionKey ); }
		wipChecklistChips( options, onPick );
		// A2: der Checklisten-Zustand gehoert in die Sitzung — sonst ist nach F5 Fortschritt UND
		// Frage weg und der Gastgeber haengt ohne Aufforderung.
		wipSaveSession();
	}

	/**
	 * Nach dem Oeffnen des Uebergabe-Links: die Checkliste beginnen.
	 *
	 * @param {string} origin Adresse der Zielinstallation (schon auf Schema+Host reduziert).
	 * @param {string} key    Optional der frisch ausgestellte Einmal-Schluessel (A1). Mit ihm
	 *                        sieht die Quelle selbst nach, ob das Buendel drueben geholt wurde;
	 *                        ohne ihn (z. B. beim Wiederherstellen) bleibt es bei der Frage.
	 */
	function wipHandoffAskArrived( origin, key ) {
		if ( wipHandoffAskShown ) { return; }
		wipHandoffAskShown = true;
		wipChecklist = { origin: origin, premium: null, keepLicenceStep: false, passed: {}, step: '', finished: false };
		// A1 (Tobias 2026-09-12): mit Schluessel erst MESSEN statt fragen. Erst wenn der Poll
		// ausbleibt, faellt es auf die manuelle Frage zurueck — dort kann der Gastgeber „Ja"
		// sagen, falls unsere Messung daneben lag.
		if ( key ) {
			// F5 waehrend der Wartezeit (Befund 2026-09-12): den Wartezustand als Checklisten-Schritt
			// 'watching' samt Schluessel in die Sitzung schreiben. Ein beliebiges wipSaveSession() in
			// den ~60 s serialisiert das; nach dem Neuladen startet wipChecklistRestore() den Poll
			// damit erneut, statt im default-Zweig ohne Frage zu haengen.
			wipChecklist.step = 'watching';
			wipChecklist.watchingKey = String( key );
			addBubble( 'assistant', i18n.hocheck_watching || 'One moment — I am checking whether your texts have arrived over there.' );
			wipHandoffWatchPicked( key, origin );
			wipSaveSession();
			return;
		}
		wipChecklistAskArrived();
	}

	// =========================================================================================
	// ABHOL-STATUS POLLEN (A1, Tobias 2026-09-12).
	//
	// Waehrend die Quelle alle ~4 s nachsieht, ob ihr Buendel drueben geholt wurde, laeuft der
	// eigentliche Poll FLUECHTIG: Generations-Zaehler, Versuchszahl und der In-Flight-Riegel
	// leben nur im Speicher und verhindern, dass eine spaete Antwort eines alten Polls einen
	// frischen Anlauf stoert (wipChecklistReset() stoppt und zaehlt hoch). NUR Schluessel und
	// Wartezustand werden als Checklisten-Schritt 'watching' in die Sitzung geschrieben — so
	// startet nach F5 alles neu, statt ohne Frage zu haengen (Befund 2026-09-12).
	// =========================================================================================
	var wipHandoffPickedKey = '';
	var wipHandoffPickedTimer = null;
	var wipHandoffPickedGen = 0;
	var wipHandoffPickedTries = 0;
	var wipHandoffPickedBusy = false;
	var WIP_HANDOFF_PICK_TRIES = 15;      // ~60 s bei 4 s Abstand
	var WIP_HANDOFF_PICK_INTERVAL = 4000;

	/** Polling beenden und den Merker loeschen. Zaehlt hoch, damit Laufendes verworfen wird. */
	function wipHandoffPickedStop() {
		wipHandoffPickedGen = ( wipHandoffPickedGen || 0 ) + 1;
		wipHandoffPickedKey = '';
		wipHandoffPickedTries = 0;
		wipHandoffPickedBusy = false;
		if ( wipHandoffPickedTimer ) {
			clearTimeout( wipHandoffPickedTimer );
			wipHandoffPickedTimer = null;
		}
	}

	/** Einen Poll absetzen (loescht einen wartenden Timer, damit nie zwei laufen). */
	function wipHandoffPickedPoll() {
		if ( ! wipHandoffPickedKey ) { return; }
		// In-Flight-Riegel (Befund 2026-09-12): jedes visibilitychange startete bisher sofort
		// einen weiteren POST, auch waehrend einer lief — parallele Polls trieben den
		// Versuchszaehler mehrfach hoch und erschoepften das 15er-Fenster vorzeitig. Der laufende
		// Request plant den naechsten selbst.
		if ( wipHandoffPickedBusy ) { return; }
		if ( wipHandoffPickedTimer ) { clearTimeout( wipHandoffPickedTimer ); wipHandoffPickedTimer = null; }
		var gen = wipHandoffPickedGen;
		wipHandoffPickedBusy = true;
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_handoff_picked' );
		payload.append( 'nonce', nonce );
		payload.append( 'key', wipHandoffPickedKey );
		wipAppendTestMarker( payload );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			wipHandoffPickedBusy = false;
			// Ein neuerer Anlauf hat uebernommen — diese Antwort ist veraltet und wird verworfen.
			if ( gen !== wipHandoffPickedGen ) { return; }
			if ( data && data.success && data.data ) {
				var picked   = ( 1 === parseInt( data.data.picked, 10 ) );
				var rejected = ( 1 === parseInt( data.data.rejected, 10 ) );
				// Erfolg NUR bei geholt UND nicht verworfen (Prueferbefund 2026-09-12): sonst
				// meldete die Quelle Erfolg, obwohl das Ziel das Buendel verworfen hat.
				if ( picked && ! rejected ) {
					wipHandoffPickedStop();
					wipChecklistArrivedOk();
					return;
				}
				if ( rejected ) {
					// Geholt, aber verworfen — sofort auf die manuelle Frage (ohne weitere Polls).
					wipHandoffPickedStop();
					wipChecklistAskArrived();
					return;
				}
			}
			wipHandoffPickedSchedule( gen );
		} ).catch( function () {
			wipHandoffPickedBusy = false;
			// Fehler/Netzausfall NIE als „nicht angekommen" werten — beim naechsten Versuch weiter.
			if ( gen !== wipHandoffPickedGen ) { return; }
			wipHandoffPickedSchedule( gen );
		} );
	}

	/** Naechsten Versuch planen oder nach Erschoepfung auf die manuelle Frage zurueckfallen. */
	function wipHandoffPickedSchedule( gen ) {
		if ( gen !== wipHandoffPickedGen ) { return; }
		wipHandoffPickedTries++;
		if ( wipHandoffPickedTries >= WIP_HANDOFF_PICK_TRIES ) {
			wipHandoffPickedStop();
			wipChecklistAskArrived();
			return;
		}
		wipHandoffPickedTimer = setTimeout( wipHandoffPickedPoll, WIP_HANDOFF_PICK_INTERVAL );
	}

	/** Den Poll fuer einen Schluessel starten. */
	function wipHandoffWatchPicked( key, origin ) {
		wipHandoffPickedStop();
		wipHandoffPickedKey = String( key || '' );
		if ( ! wipHandoffPickedKey ) {
			wipChecklistAskArrived();
			return;
		}
		wipHandoffPickedPoll();
	}

	// Der Host kommt in der Regel auf diesen Tab zurueck — dann sofort einmal nachsehen, statt
	// auf den naechsten 4-s-Takt zu warten. Der Versuchszaehler laeuft dabei normal weiter.
	document.addEventListener( 'visibilitychange', function () {
		if ( ! document.hidden && wipHandoffPickedKey ) { wipHandoffPickedPoll(); }
	} );

	/**
	 * Der ERFOLGSFALL „Texte angekommen" — EIN Weg fuer zwei Ausloeser (A1, Tobias 2026-09-12):
	 * den „Ja"-Chip der manuellen Frage und den automatischen Abhol-Poll. Inhalt und Wirkung
	 * sind Zeichen fuer Zeichen der bisherige Erfolgszweig.
	 */
	function wipChecklistArrivedOk() {
		// A1: nur ein bejahtes "angekommen" bekommt den gruenen Haken.
		wipChecklistPass( 'hocheck_step_arrived' );
		// ERFOLGSFALL = GANZ FERTIG: sind die Texte da, ist die Uebergabe gelungen und
		// die uebrigen Diagnose-Schritte gegenstandslos. Sie offen stehen zu lassen
		// saehe aus wie "nicht fertig"; der Erfolg selbst belegt sie. Deshalb den
		// ganzen Plan dieses Durchlaufs als bestanden zeichnen.
		wipChecklistPlan().forEach( function ( key ) { wipChecklistPass( key ); } );
		// Kurz und konkret: was drueben liegt, und dass man wiederkommen darf.
		var okText = i18n.hocheck_ok_v2 || i18n.hocheck_ok || 'Perfect. Carry on right there, your texts are waiting.';
		// DER ZWEITE SATZ FAELLT WEG (Tobias 05.12.2026): "If something is missing over there or
		// looks unclear, just come back here." sagte nicht, was der Host tun soll, und liess ihn
		// raetseln. Der Erfolg ist ein Ende; der Weg zurueck ist der Tab selbst.
		// TERMINAL ABSCHLIESSEN (Befund 2026-09-12): Der Erfolgsfall ist ein ENDE, kein
		// offener Schritt. Vorher blieb step='hocheck_step_arrived' und finished=false
		// stehen — nach F5 nahm der Restore den Ask-Zweig, stellte die Frage erneut und
		// die erste Zeile verlor ihren Haken. Jetzt wird der Zustand wie jeder andere
		// Abschluss terminal gesetzt; `arrivedOk` merkt, dass hier die kurze
		// Erfolgsmeldung gehoert (ohne Link-Hinweis und Aufklappen-Chip, die dieser Weg
		// nie zeigt). So fragt der Restore nicht erneut und alle Haken bleiben gruen.
		if ( wipChecklist ) {
			wipChecklist.finished = true;
			wipChecklist.step = 'finished';
			wipChecklist.arrivedOk = true;
			wipChecklist.finishText = okText;
			wipChecklist.finishPlugins = false;
		}
		wipChecklistProgress( '' );
		addBubble( 'assistant', okText );
		wipSaveSession();
	}

	/** Schritt 1 zeichnen — auch beim Wiederherstellen (A2), dann OHNE den Zustand zu leeren. */
	function wipChecklistAskArrived() {
		wipChecklistAsk(
			'hocheck_step_arrived',
			'hocheck_group',
			i18n.hocheck_group || 'Are your texts showing up over there now?',
			[ { id: 'yes', key: 'hocheck_yes' }, { id: 'no', key: 'hocheck_no' } ],
			function ( answer ) {
				var saidNo = ( 'no' === answer );

				// DIE ANTWORT GEHT AN DEN SERVER (2026-08-11). Vorher aenderte sie NUR Text im
				// Browser — eine Messvorrichtung ohne Messung, und damit blieb unbekannt, wie oft
				// die Uebergabe wirklich traegt. Es reist ein Ja oder Nein, sonst nichts: keine
				// Adresse, kein Domainname, kein Schluessel (Begruendung bei
				// wi_prompter_ajax_handoff_arrived() im PHP). Die Anzeige haengt NICHT an der
				// Antwort des Servers — der Gastgeber soll nie auf eine Messung warten.
				var arrivedPayload = new URLSearchParams();
				arrivedPayload.append( 'action', 'wi_prompter_handoff_arrived' );
				arrivedPayload.append( 'nonce', nonce );
				arrivedPayload.append( 'arrived', saidNo ? '0' : '1' );
				arrivedPayload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
				wipAppendTestMarker( arrivedPayload );
				fetch( ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
					body: arrivedPayload.toString()
				} ).catch( function () {} );

				if ( ! saidNo ) {
					// A1 (2026-09-12): derselbe Erfolgsfall wie beim Abhol-Poll — EIN Weg, damit
					// Chip und Messung nie auseinanderlaufen.
					wipChecklistArrivedOk();
					return;
				}
				wipChecklistStepSame();
			}
		);
	}

	/** Schritt 2 — ist das offene WordPress dasselbe wie die Adresse oben? */
	function wipChecklistStepSame() {
		wipChecklistAsk(
			'hocheck_step_addr',
			'hocheck_same_q',
			i18n.hocheck_same_q || 'Is the address in the field the same WordPress you have open?',
			[ { id: 'same', key: 'hocheck_same_yes' }, { id: 'other', key: 'hocheck_same_no' } ],
			function ( id ) {
				if ( 'other' === id ) { wipChecklistFixAddress(); }
				else {
					wipChecklistPass( 'hocheck_step_addr' );
					wipChecklistStepActive();
				}
			}
		);
	}

	/** Schritt 2 (andere Seite) — Adresse korrigieren anbieten; danach fuehrt der Weg neu hin. */
	function wipChecklistFixAddress() {
		if ( wipChecklist ) { wipChecklist.step = 'fix'; wipChecklist.finished = false; }
		wipChecklistProgress( 'hocheck_step_addr' );
		addBubble( 'assistant', i18n.hocheck_same_fix_help || 'Then correct the address above — I check it and we open the link again.' );
		wipChecklistChips( [ { id: 'fix', key: 'connect_fix_url' } ], function () {
			wipConnectAskUrl();
		} );
		wipSaveSession();
	}

	/** Schritt 3 — ist WebinarIgnition dort aktiv? */
	function wipChecklistStepActive() {
		wipChecklistAsk(
			'hocheck_step_active',
			'hocheck_active_q',
			i18n.hocheck_active_q || 'Is WebinarIgnition active there?',
			[ { id: 'yes', key: 'hocheck_active_yes' }, { id: 'no', key: 'hocheck_active_no' } ],
			function ( id ) {
				if ( 'no' === id ) { wipChecklistActiveHelp(); }
				else {
					wipChecklistPass( 'hocheck_step_active' );
					wipChecklistStepVersion();
				}
			}
		);
	}

	/** Schritt 3 (nicht aktiv) — Plugin-Seite oeffnen, aktivieren; dann weiter zur Fassung. */
	function wipChecklistActiveHelp() {
		wipChecklistProgress( 'hocheck_step_active' );
		addBubble( 'assistant', i18n.hocheck_active_help || 'Open the plugin page there, activate WebinarIgnition, then open the link again below.' );
		wipChecklistRenderPluginCard();
		wipChecklistStepVersion();
	}

	/**
	 * Schritt 4 — kostenlos oder Premium? Von aussen ist das nicht sichtbar (kein Fingerabdruck),
	 * also fragt die Checkliste. Die Antwort steuert sauber ueber EINE Zustandsvariable
	 * (wipChecklist.premium), NICHT ueber Textvergleich: nur "premium" zeigt Lizenz + Update.
	 */
	function wipChecklistStepVersion() {
		wipChecklistAsk(
			'hocheck_step_version',
			'hocheck_version_q',
			i18n.hocheck_version_q || 'Which version is running there — the free one or Premium?',
			[
				{ id: 'free', key: 'hocheck_version_free' },
				{ id: 'premium', key: 'hocheck_version_premium' },
				{ id: 'unknown', key: 'hocheck_version_unknown' }
			],
			function ( id ) {
				if ( 'premium' === id ) {
					wipChecklist.premium = 'premium';
					wipChecklistPass( 'hocheck_step_version' );
					wipChecklistStepLicence();
				} else if ( 'free' === id ) {
					wipChecklist.premium = 'free';
					wipChecklistPass( 'hocheck_step_version' );
					wipChecklistFinish( i18n.hocheck_free_help, true );
				} else {
					wipChecklist.premium = 'unknown';
					wipChecklistFinish( i18n.hocheck_unknown_help, true );
				}
			}
		);
	}

	/** Schritt 5 (nur Premium) — laeuft die Lizenz noch? */
	function wipChecklistStepLicence() {
		// A4: den Premium-Zustand WIRKLICH auswerten — ohne bestaetigtes Premium gibt es keinen
		// Lizenz-Schritt (z. B. bei einem widerspruechlichen Wiederherstellen).
		if ( ! wipChecklist || 'premium' !== wipChecklist.premium ) {
			wipChecklistFinish( i18n.hocheck_free_help, true );
			return;
		}
		wipChecklistAsk(
			'hocheck_step_licence',
			'hocheck_licence_q',
			i18n.hocheck_licence_q || 'Is your licence still running?',
			[
				{ id: 'yes', key: 'hocheck_licence_yes' },
				{ id: 'no', key: 'hocheck_licence_no' },
				{ id: 'free', key: 'hocheck_licence_free' }
			],
			function ( id ) {
				if ( 'yes' === id ) {
					wipChecklistPass( 'hocheck_step_licence' );
					wipChecklistStepCurrent();
				} else {
					// Lizenz abgelaufen ODER "ich nutze die freie Fassung": der Schritt bleibt mit
					// seinem Befund sichtbar (keepLicenceStep), bekommt aber keinen gruenen Haken.
					wipChecklist.premium = 'free';
					wipChecklist.keepLicenceStep = true;
					wipChecklistFinish( ( 'no' === id ) ? i18n.hocheck_lic_out : i18n.hocheck_free_help, true );
				}
			}
		);
	}

	/** Schritt 6 (nur Premium, Lizenz laeuft) — ist die Fassung dort aktuell? */
	function wipChecklistStepCurrent() {
		wipChecklistAsk(
			'hocheck_step_update',
			'hocheck_current_q',
			i18n.hocheck_current_q || 'Is WebinarIgnition there up to date?',
			[ { id: 'yes', key: 'hocheck_current_yes' }, { id: 'no', key: 'hocheck_current_no' } ],
			function ( id ) {
				if ( 'no' === id ) { wipChecklistFinish( i18n.hocheck_update_help, true ); }
				else {
					wipChecklistPass( 'hocheck_step_update' );
					wipChecklistFinish( i18n.hocheck_done_ok, false );
				}
			}
		);
	}

	/** Die Plugin-Seite der Zielinstallation als Karte (nur wenn die Adresse bekannt ist). */
	function wipChecklistRenderPluginCard() {
		if ( wipChecklist && wipChecklist.origin ) {
			wipConnectRenderCard( {
				label: i18n.hocheck_plugins || 'Open the plugin page over there',
				href: wipChecklist.origin + '/wp-admin/plugins.php'
			} );
		}
	}

	/**
	 * Das Ende jedes Zweigs: was zu tun ist, und der Weg zurueck — Link erneut oeffnen.
	 * Die 7-Tage-Zusage ist der BESTEHENDE Satz (handoff_link_note), kein neuer Wortlaut.
	 * Der fertige Zustand reist in der Sitzung (A2), damit nach F5 derselbe Abschluss bleibt.
	 */
	function wipChecklistFinish( text, showPlugins ) {
		if ( wipChecklist ) {
			wipChecklist.finished = true;
			wipChecklist.step = 'finished';
			wipChecklist.finishText = text || '';
			wipChecklist.finishPlugins = !! showPlugins;
		}
		wipChecklistProgress( '' );
		if ( text ) { addBubble( 'assistant', text ); }
		if ( showPlugins ) { wipChecklistRenderPluginCard(); }
		if ( i18n.handoff_link_note ) { addBubble( 'assistant', i18n.handoff_link_note ); }
		wipChecklistChips( [ { id: 'reopen', key: 'hocheck_reopen' } ], function () {
			if ( wipChecklist && wipChecklist.origin ) { wipConnectDoHandoff( wipChecklist.origin, null ); }
		} );
		wipSaveSession();
	}

	/**
	 * A2 — die Checkliste nach einem Neuladen wieder herstellen: Fortschritt + AKTUELLE Frage.
	 *
	 * Der Zustand reist in der Sitzung (wipSaveSession: checklist). Die Fragen-Bubbles stehen
	 * NICHT im gespeicherten Verlauf (addBubble schreibt kein `history`) — deshalb entsteht hier
	 * kein Duplikat. Der Fortschritt wird aus premium + passed neu gezeichnet; die aktuelle
	 * Frage wird ueber denselben Zeichen-Weg erneut gezeigt (kein Ueberspringen).
	 */
	function wipChecklistRestore( saved ) {
		if ( ! saved || 'object' !== typeof saved || ! saved.origin ) { return; }
		wipChecklistEl = null;
		wipChecklist = {
			origin: String( saved.origin ),
			premium: ( 'premium' === saved.premium || 'free' === saved.premium || 'unknown' === saved.premium ) ? saved.premium : null,
			keepLicenceStep: !! saved.keepLicenceStep,
			passed: ( saved.passed && 'object' === typeof saved.passed ) ? saved.passed : {},
			step: saved.step ? String( saved.step ) : '',
			watchingKey: saved.watchingKey ? String( saved.watchingKey ) : '',
			finished: !! saved.finished,
			arrivedOk: !! saved.arrivedOk,
			finishText: saved.finishText ? String( saved.finishText ) : '',
			finishPlugins: !! saved.finishPlugins
		};
		// Die Frage wird hier gezeigt; ein spaeterer Klick auf "Uebergabe oeffnen" setzt ueber
		// wipChecklistReset() zurueck und beginnt sauber bei Schritt 1.
		wipHandoffAskShown = true;
		if ( wipChecklist.finished ) {
			// ERFOLGSFALL "Texte angekommen" (Befund 2026-09-12): derselbe kurze Abschluss wie
			// nach dem Klick — Fortschritt ganz gruen plus die eine Erfolgsmeldung. NICHT
			// wipChecklistFinish(), sonst kaeme der Link-Hinweis samt Aufklappen-Chip dazu, den
			// dieser Weg nie zeigt. So fragt nichts erneut und alle Haken bleiben gruen.
			if ( wipChecklist.arrivedOk ) {
				wipChecklistProgress( '' );
				if ( wipChecklist.finishText ) { addBubble( 'assistant', wipChecklist.finishText ); }
				return;
			}
			wipChecklistFinish( wipChecklist.finishText, wipChecklist.finishPlugins );
			return;
		}
		switch ( wipChecklist.step ) {
			case 'hocheck_step_arrived': wipChecklistAskArrived(); break;
			case 'hocheck_step_addr':    wipChecklistStepSame(); break;
			case 'hocheck_step_active':  wipChecklistStepActive(); break;
			case 'hocheck_step_version': wipChecklistStepVersion(); break;
			case 'hocheck_step_licence': wipChecklistStepLicence(); break;
			case 'hocheck_step_update':  wipChecklistStepCurrent(); break;
			case 'fix':                  wipChecklistFixAddress(); break;
			case 'watching':
				// F5 waehrend der Wartezeit (Befund 2026-09-12): mit Schluessel den Abhol-Poll
				// erneut starten, sonst die manuelle Frage stellen — in keinem Fall haengt der
				// Gastgeber nach dem Neuladen ohne Aufforderung.
				if ( wipChecklist.watchingKey ) {
					addBubble( 'assistant', i18n.hocheck_watching || 'One moment — I am checking whether your texts have arrived over there.' );
					wipHandoffWatchPicked( wipChecklist.watchingKey, wipChecklist.origin );
				} else {
					wipChecklistAskArrived();
				}
				break;
			default: break;
		}
	}

	/**
	 * Aus der eingetippten Adresse den Link ins eigene wp-admin bauen.
	 *
	 * wipSanitizeDomainToOrigin() (weiter unten in dieser Datei, E-029) reduziert alles auf
	 * Schema und Host — eine mitkopierte Unterseite oder Suchanfrage faellt weg.
	 */
	function wipHandoffTargetUrl( origin, data ) {
		return origin + '/wp-admin/admin.php?page=webinarignition_agent'
			+ '&wi_handoff=' + encodeURIComponent( data.key )
			+ '&wi_handoff_from=' + encodeURIComponent( data.source || '' );
	}

	// =========================================================================================
	// P6 v4.0 (Tobias 2026-08-04) — DIE DREI BONUS-FRAGEN NACH DEM GOLD.
	//
	// Drei Antworten, die immer dieselben sind, brauchen kein Modell: hier wird DIREKT in facts
	// geschrieben, ohne einen einzigen Aufruf. Das ist bewusst anders als beim Stift in der
	// Seitenleiste (wipEditFactField() weiter oben), der die Aenderung als Chat-Nachricht
	// schickt und die KI entscheiden laesst — dort muss sie es naemlich in einen laufenden
	// Zusammenhang einordnen. Hier gibt es nichts einzuordnen: die Frage steht fest, die Antwort
	// gehoert in genau ein Feld, und ein Aufruf dafuer waere Geld fuer nichts.
	//
	// Von hier aus reisen die drei Saetze von allein weiter: in die Seitenleiste (dieselbe Zeile
	// wie jedes andere Feld), in die gespeicherte Sitzung (saveSession schreibt facts), ins
	// Lernbuch (wi_prompter_learn_emit) und in die Uebergabe ans Plugin
	// (wi_prompter_handoff_fields).
	// =========================================================================================
	var bonusWrap = document.getElementById( 'wip_bonus' );
	var bonusStatus = document.getElementById( 'wip_bonus_status' );

	/**
	 * E-045 (gemessen 2026-08-04, 11 aufgezeichnete Sitzungen): "Sounds like you" hat niemand
	 * erreicht — auch nicht die sechs, die alles beisammen hatten. Der Grund steht in dieser
	 * Datei: die Stufe wird AUSSCHLIESSLICH aus einer Modell-Antwort neu berechnet (sendChat()
	 * ruft updateQualityBarometer()). Die Bonus-Runde ist aber kein Gespraechszug — sie schreibt
	 * direkt in facts, ohne einen einzigen Aufruf (siehe Kasten oben). Genau in dem Moment, in
	 * dem das Material fuer die hoechste Stufe eintrifft, bekommt das Barometer es also nie zu
	 * sehen und friert auf dem Stand des letzten Gespraechszugs ein.
	 *
	 * Der kleinste Weg zurueck ist KEIN stiller Modell-Aufruf (der kostet Geld fuer eine Frage,
	 * deren Antwort schon feststeht), sondern die drei Felder hier selbst zu lesen. Die Stufe
	 * 'trifft' verlangt laut Prompt "konkrete Momente UND eigene Worte" — die drei Bonus-Antworten
	 * SIND die eigenen Worte des Gastgebers, und 'persoenlich' bestaetigt bereits einen konkreten
	 * Moment. Deshalb beide Bedingungen zusammen, nie eine allein: wer nur ein Feld ausfuellt,
	 * springt nicht.
	 *
	 * Gehoben wird ueber updateQualityBarometer(), damit alles gilt, was dort schon steht: eine
	 * von Hand gewaehlte Stufe bleibt unberuehrt (wipQualityManual), und "Zurueck zur Automatik"
	 * findet den gehobenen Wert vor. Der Hinweistext wird geleert — der Prompt laesst quality_next
	 * auf 'trifft' ausdruecklich leer, es gibt keine naechste Stufe mehr.
	 */
	function wipBonusMaybeReachTop() {
		if ( ! lastAutoQualityStage ) { return; }
		if ( qualityStageOrder.indexOf( lastAutoQualityStage ) < qualityStageOrder.indexOf( 'persoenlich' ) ) { return; }
		var complete = [ 'testimonial_line', 'opening_hook', 'usp' ].every( function ( key ) {
			return !! String( facts[ key ] || '' ).trim();
		} );
		if ( ! complete ) { return; }
		updateQualityBarometer( 'trifft', '' );
	}

	/**
	 * Eine Bonus-Antwort ins Feld schreiben und die Zeile in der Seitenleiste nachziehen.
	 *
	 * @param {string} key Feldname (testimonial_line | opening_hook | usp).
	 * @param {string} val Was der Gastgeber getippt hat.
	 */
	function wipBonusSync( key, val ) {
		val = ( val || '' ).trim();
		if ( facts[ key ] === val ) { return; }
		facts[ key ] = val;
		// EINE DER DREI UMGEHUNGEN (Tobias 2026-08-05, Befund 2): diese drei Felder schreiben
		// direkt in facts, an der KI vorbei — das ist hier richtig (die Antworten stehen fest,
		// ein Modell-Aufruf waere Geld fuer nichts). Ohne Markierung wuerde das Modell sie beim
		// naechsten Zug aber still ueberschreiben, obwohl es die eigenen Worte des Gastgebers
		// sind — genau die, die das Barometer auf 'trifft' heben.
		wipMarkHumanSet( key );
		var row = document.querySelector( '.wip-fact-row[data-fact="' + key + '"]' );
		if ( row ) {
			var chk = row.querySelector( '.wip-fact-check' );
			var valEl = row.querySelector( '.wip-fact-val' );
			row.classList.toggle( 'is-set', !! val );
			if ( chk ) { chk.textContent = val ? '✓' : '○'; }
			if ( valEl ) { valEl.textContent = val || '—'; }
			if ( val ) {
				row.classList.remove( 'wip-flash' );
				void row.offsetWidth;
				row.classList.add( 'wip-flash' );
			}
		}
		wipRevealSidebar();
		if ( bonusStatus && val ) { bonusStatus.textContent = i18n.bonus_saved || ''; }
		// Vor dem Speichern, damit die gehobene Stufe mit in die Sitzung geht: nach einem
		// Neuladen wird der Barometer-Stand aus saved.quality wiederhergestellt, nicht neu
		// gerechnet — stuende die Hebung erst danach, waere sie beim naechsten Besuch weg.
		wipBonusMaybeReachTop();
		wipSaveSession();
	}

	[ 'wip_bonus_1', 'wip_bonus_2', 'wip_bonus_3' ].forEach( function ( id ) {
		var el = document.getElementById( id );
		if ( ! el ) { return; }
		var key = el.getAttribute( 'data-fact' );
		if ( ! key ) { return; }
		// Beim Verlassen des Feldes uebernehmen, nicht bei jedem Tastendruck: sonst blinkt die
		// Seitenleiste bei jedem Buchstaben und die Sitzung wird im Sekundentakt geschrieben.
		el.addEventListener( 'blur', function () { wipBonusSync( key, el.value ); } );
		el.addEventListener( 'change', function () { wipBonusSync( key, el.value ); } );
	} );

	/**
	 * Sind alle drei Bonus-Antworten da? Gegenprobe zum Server-Beleg bonus_done (falls der
	 * in einem Grenzfall fehlt) — beide Wege fuehren zum selben Ende des Interviews.
	 */
	function wipBonusAllFactsSet() {
		return [ 'testimonial_line', 'opening_hook', 'usp' ].every( function ( key ) {
			return !! String( facts[ key ] || '' ).trim();
		} );
	}

	/**
	 * Pruefer-Befund #5 (2026-09-11): Ist ueberhaupt schon EINE der drei Bonus-Antworten da?
	 * Die reine bonus_done-Meldung (ready=true ohne Frage) darf das Interview NICHT beenden,
	 * solange noch keine einzige Bonus-Frage beantwortet wurde — sonst waere der Weiter-Knopf
	 * schon da, bevor die erste Frage gestellt ist. Die Gegenprobe wipBonusLooksDone() verlangt
	 * ohnehin alle drei Antworten und ist davon nicht betroffen.
	 */
	function wipBonusHasAnyAnswer() {
		return [ 'testimonial_line', 'opening_hook', 'usp' ].some( function ( key ) {
			return !! String( facts[ key ] || '' ).trim();
		} );
	}

	/**
	 * Gegenprobe zum Server-Beleg bonus_done: das Interview ist ebenfalls durch, wenn alle drei
	 * Antworten in den Fakten stehen UND die Antwort keine Frage mehr stellt. Die zweite
	 * Bedingung ist wichtig — sonst erschiene der Weiter-Knopf neben einer offenen Frage.
	 */
	function wipBonusLooksDone( data ) {
		if ( ! wipBonusAllFactsSet() ) { return false; }
		if ( ! data || ! data.data ) { return false; }
		if ( data.data.ask && data.data.ask.groups && data.data.ask.groups.length ) { return false; }
		if ( data.data.options && data.data.options.length ) { return false; }
		if ( /\?\s*$/.test( String( data.data.say || '' ).trim() ) ) { return false; }
		return true;
	}

	/** Der stille Start-Zug: nur dieser Text reist als "Host sagt gerade" zum Modell. */
	function wipBonusTriggerText() {
		return i18n.bonus_trigger_v2 || i18n.bonus_trigger || 'I am ready — please ask me the first of the three questions.';
	}

	/**
	 * BONUS-INTERVIEW IM CHAT (Tobias 2026-09-11) — der Start.
	 *
	 * wipBonusReveal() wurde frueher aus zwei Wegen gerufen (Live: "weiter zur Webseite",
	 * Restore: gewaehlter Web-Weg). Es zeigt NICHT mehr das 3-Felder-Formular, sondern
	 * startet das Interview genau einmal:
	 *   - fertig  -> den Weiter-Knopf zeigen bzw. den gefuehrten Dialog starten
	 *   - laeuft  -> nichts (die Frage steht schon im Chat, kein zweites Interview)
	 *   - neu     -> Intro-Bubble + stiller Start-Zug (bonus_phase=1)
	 *
	 * Der stille Zug wartet auf den Sicherheits-Nachweis (Turnstile), damit er nicht
	 * verworfen wird; nach 60 s gibt er auf (dann greift der normale Fehlerweg des Chats).
	 */
	function wipBonusBegin( tries ) {
		tries = tries || 0;
		if ( wipBonusStarted || wipBonusDone ) { return; }
		if ( ! turnstileReady ) {
			if ( tries < 120 ) {
				window.setTimeout( function () { wipBonusBegin( tries + 1 ); }, 500 );
			}
			return;
		}
		// SPRACHE VOR DEM SATZ: erst das Paket der Gespraechssprache holen, dann schreiben.
		// DIE OBERFLAECHE, NICHT DAS WEBINAR (Tobias 2026-12-01, gemessen): hier stand
		// `facts.language`. Das ist die Sprache der fertigen Texte — wer deutsch spricht und
		// ein englisches Webinar will, bekam an dieser Stelle die ganze Seite auf Englisch,
		// samt Auswahlfeld. Der Satz, den dieser Schritt zeigt, gehoert zur Oberflaeche.
		if ( ! wipBonusLangDone ) {
			wipBonusLangDone = true;
			var wipBonusZiel = uiLocale;
			if ( wipBonusZiel && typeof fetchUiStrings === 'function' && wipUiApplied !== wipBonusZiel ) {
				var wipBonusWeiter = function () { wipBonusBegin( tries ); };
				// Netz haengt oder Paket fehlt: nach 2,5 s geht es trotzdem weiter.
				window.setTimeout( wipBonusWeiter, 2500 );
				fetchUiStrings( wipBonusZiel, function () { window.setTimeout( wipBonusWeiter, 0 ); } );
				return;
			}
		}
		wipBonusStarted = true;
		wipBonusActive = true;
		wipBonusStartRetries = 0;
		// bonus_intro_v2 (Tobias 2026-09-11): kein "Feld leer lassen" mehr — die drei Fragen
		// laufen im Chat, der neue Satz laedt zum freien Erzaehlen ein. Alter Key bleibt im
		// String-Set (wi_prompter_strings) stehen, wird hier aber nicht mehr gezeigt.
		// EINMAL, AUCH WENN ZWEI WEGE STARTEN (Tobias 2026-11-28, lokal gemessen): der
		// Fluss-Waechter und wipAfterTexts koennen im selben Moment starten. Steht der Satz
		// schon im Verlauf, kommt er kein zweites Mal.
		var wipBonusIntro = i18n.bonus_intro_v3 || i18n.bonus_intro_v2 || '';
		var wipBonusIntroShown = false;
		if ( wipBonusIntro && chatLog ) {
			Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-msg--assistant .wip-bubble' ), function ( b ) {
				if ( ! wipBonusIntroShown && b.textContent && b.textContent.trim() === String( wipBonusIntro ).trim() ) {
					wipBonusIntroShown = true;
				}
			} );
		}
		if ( wipBonusIntro && ! wipBonusIntroShown ) {
			addBubble( 'assistant', wipBonusIntro );
		}
		wipSaveSession();
		wipBonusStartTurn();
	}

	/**
	 * Den stillen Start-Zug absenden (Pruefer-Befund #4, 2026-09-11).
	 *
	 * Der stille Zug laeuft NICHT endlos: EIN automatischer zweiter Anlauf, danach ein sichtbarer
	 * Chip "Nochmal versuchen". So haengt der Host nach einem Start-Fehler nicht vor einer
	 * Intro-Bubble ohne Frage. Bei einem Fehlschlag wird der Zustand zurueckgenommen (wipBonusActive
	 * = false), damit ein Reload oder der Knopf den Anfang erneut versuchen kann (wipBonusReveal).
	 */
	function wipBonusStartTurn() {
		// Der stille Zug: nicht als Sprechblase, nicht in den Verlauf (opts.hidden). Scheitert
		// er, wird der Start zurueckgenommen — so kann ein Reload oder ein neuer Versuch das
		// Interview doch noch beginnen, statt in einem halben Zustand zu haengen.
		sendChat( wipBonusTriggerText(), function ( ok ) {
			if ( ok ) { wipBonusClearRetry(); return; }
			wipBonusStarted = false;
			wipBonusActive = false;
			wipSaveSession();
			if ( wipBonusStartRetries < 1 ) {
				wipBonusStartRetries++;
				window.setTimeout( function () { wipBonusRetry(); }, 900 );
				return;
			}
			wipBonusOfferRetry();
		}, { hidden: true } );
	}

	/** Den Start-Zug wiederholen, OHNE die Intro-Bubble ein zweites Mal zu zeigen. */
	function wipBonusRetry() {
		if ( wipBonusDone || wipBonusActive ) { return; }
		wipBonusClearRetry();
		wipBonusStarted = true;
		wipBonusActive = true;
		wipSaveSession();
		wipBonusStartTurn();
	}

	/** Den "Nochmal versuchen"-Chip entfernen, falls er steht. */
	function wipBonusClearRetry() {
		var old = document.getElementById( 'wip_bonus_retry' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
	}

	/**
	 * Pruefer-Befund #4: nach einem endgueltig gescheiterten Start bleibt die Intro-Bubble
	 * stehen — hier kommt die wiederholbare Moeglichkeit dazu. Eine Chip-Zeile, die den stillen
	 * Zug erneut ausloest; kein Automatismus, der endlos weiterlaeuft.
	 */
	function wipBonusOfferRetry() {
		if ( document.getElementById( 'wip_bonus_retry' ) ) { return; }
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow';
		row.id = 'wip_bonus_retry';
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'wip-opt-btn';
		btn.textContent = i18n.retry_button || 'Try again';
		btn.addEventListener( 'click', function () { wipBonusRetry(); } );
		row.appendChild( btn );
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	/**
	 * Das Interview ist durch: Weiter-Knopf zeigen (starter/stream) bzw. den gefuehrten
	 * WordPress-Dialog starten (invites). Genau EINMAL (wipBonusDone als Riegel).
	 */
	function wipBonusFinish() {
		if ( wipBonusDone ) { return; }
		wipBonusDone = true;
		wipBonusActive = false;
		// BLOCK 2b (Tobias 2026-12-01): das Interview schliesst seine Sektion. Gold klappt auf
		// eine Zeile, darunter steht die Abschlusszeile, und die Uebergabe stellt ihre eine
		// Frage. Der alte Weiter-Knopf im Gold-Block entfaellt damit: er war der Weg an der
		// Sektion vorbei.
		wipBonusSectionClose();
		wipSaveSession();
	}

	/**
	 * Nach dem Interview: der Weg zur Webseite. starter/stream bekommen den Uebertragen-Knopf
	 * #wip_gold_next (sein Klick startet wipConnectStart, unveraendert); "Alles auf einmal"
	 * (invites) hat keinen Knopf — dort startet der gefuehrte Dialog.
	 */
	function wipRevealBonusContinue() {
		// BLOCK 2b (Tobias 2026-12-01): nach dem Interview fuehrt die Uebergabe-Sektion, nicht
		// mehr ein Knopf im Gold-Block. Der Knopf bleibt im Markup (der gefuehrte Dialog der
		// frueheren Fassung haengt daran), wird aber nicht mehr eingeblendet. Die Sektion oeffnet
		// wipBonusSectionClose() — hier NICHT, sonst stuende die Frage vor der Abschlusszeile.
		var btn = document.getElementById( 'wip_gold_next' );
		if ( btn ) { btn.style.display = 'none'; }
		wipSaveSession();
	}

	/**
	 * Der Weg "weiter zur Webseite" waehlt den Bonus-Schritt. Siehe wipBonusBegin().
	 */
	function wipBonusReveal() {
		if ( wipBonusDone ) { wipRevealBonusContinue(); return; }
		if ( wipBonusStarted ) { return; }
		wipBonusBegin( 0 );
	}

	var goldNextBtn = document.getElementById( 'wip_gold_next' );
	if ( goldNextBtn ) {
		goldNextBtn.addEventListener( 'click', function () {
			// BLOCK 2b (Tobias 2026-12-01): der Knopf ist nicht mehr sichtbar; falls ihn ein
			// alter Stand doch zeigt, fuehrt er in die Uebergabe-Sektion und nicht mehr in den
			// gefuehrten Dialog mit drei Achsen.
			wipHandoffSectionOpen();
		} );
	}

	/**
	 * Freemius-Checkout oeffnen. Die Bibliothek wird erst JETZT geladen, nicht beim
	 * Seitenaufbau: die allermeisten Besucher kommen nie bis hierher, und ein fremdes Skript
	 * auf jedem Seitenaufruf waere fuer sie nur Ladezeit ohne Gegenwert.
	 *
	 * @param {string} planId  Freemius-Tarifnummer.
	 * @param {boolean} isTrial Testphase (Zahlungsdaten) statt kostenlosem Zugang.
	 */
	function wipOpenFreemius( planId, isTrial ) {
		var fsCfg = cfg.freemius || {};
		if ( ! fsCfg.js || ! fsCfg.pluginId || ! fsCfg.publicKey || ! planId ) {
			wipHandoffSay( i18n.handoff_failed || 'Could not open the signup.', true );
			return;
		}
		var start = function () {
			if ( ! window.FS || ! window.FS.Checkout ) {
				wipHandoffSay( i18n.handoff_failed || 'Could not open the signup.', true );
				return;
			}
			var handler = new window.FS.Checkout( {
				plugin_id: fsCfg.pluginId,
				plan_id: planId,
				public_key: fsCfg.publicKey
			} );
			var opts = {
				// Nach dem Abschluss steht der Gastgeber wieder hier — mit dem Hinweis, dass
				// jetzt nur noch sein WordPress fehlt. Die Adresse, die er bei Freemius
				// angegeben hat, wird hier bewusst NICHT gelesen und NICHT gespeichert.
				purchaseCompleted: function () {
					wipHandoffSay( i18n.handoff_checkout_done || '' );
					if ( handoffDomain ) { handoffDomain.focus(); }
				},
				success: function () {
					wipHandoffSay( i18n.handoff_checkout_done || '' );
					if ( handoffDomain ) { handoffDomain.focus(); }
				}
			};
			if ( isTrial ) { opts.trial = 'paid'; }
			handler.open( opts );
		};
		if ( window.FS && window.FS.Checkout ) { start(); return; }
		var tag = document.createElement( 'script' );
		tag.src = fsCfg.js;
		tag.onload = start;
		tag.onerror = function () {
			wipHandoffSay( i18n.handoff_failed || 'Could not open the signup.', true );
		};
		document.head.appendChild( tag );
	}

	var handoffFreeBtn = document.getElementById( 'wip_handoff_free' );
	if ( handoffFreeBtn ) {
		handoffFreeBtn.addEventListener( 'click', function () {
			wipHandoffSay( '' );
			wipOpenFreemius( ( cfg.freemius || {} ).freePlan, false );
		} );
	}

	var handoffTrialBtn = document.getElementById( 'wip_handoff_trial' );
	if ( handoffTrialBtn ) {
		handoffTrialBtn.addEventListener( 'click', function () {
			wipHandoffSay( '' );
			wipOpenFreemius( ( cfg.freemius || {} ).trialPlan, true );
		} );
	}

	// =========================================================================================
	// EIN ENDE STATT ZWEI UNGLEICHER WEGE (Tobias 2026-08-11).
	//
	// GEMESSEN, UND ES WAR DER SCHLECHTERE WEG, DER ALLEN OFFENSTAND:
	//
	//   Gold -> "Weiter"      Feld #wip_handoff_domain   KEINE Pruefung: es wurde immer ein
	//                                                    Schluessel geloest und blind geoeffnet.
	//                                                    Erreichbar von JEDER Kachel.
	//   Glueckwunsch          Feld #wip_domain           MIT Pruefung (probeTargetState).
	//                                                    Erreichbar NUR von der Kachel 'invites'.
	//
	// Die voreingestellte Kachel ist 'starter'. Ein normaler Besucher sah die Weiche
	// install / wporg / handoff also nie und landete immer im blinden Weg — der eine Knopf, der
	// "oeffnen" sagt, fuehrte auch dann ins wp-admin, wenn dort gar kein WebinarIgnition liegt.
	//
	// AB HIER: EINE Adresse, EINE Weiche, von allen sechs Kacheln aus erreichbar. Die Pruefung
	// selbst ist unveraendert (wi_prompter_probe_target_url() im PHP, seit 2.7.55) — sie bekommt
	// nur einen Weg statt keinen. Auch der tolerante Fall bleibt, wie er war: 'unusable',
	// 'unreach' und 'ok_wi' fallen auf 'handoff', damit eine nicht-oeffentliche Installation
	// nicht abgewiesen wird.
	//
	// ENTFERNT WIRD NICHTS: beide Felder bleiben stehen und spiegeln sich gegenseitig, wer also
	// unten im Glueckwunsch tippt, hat es oben in der Uebergabe auch stehen und umgekehrt.
	// Getippt wird trotzdem nur einmal.
	// =========================================================================================
	var wipTargetMode      = 'wporg';
	var wipTargetProbed    = '';
	var wipTargetTimer     = null;
	var wipTargetListeners = [];

	// =========================================================================================
	// DIE GETIPPTE ADRESSE IST EIN VORSCHLAG, NICHT DIE WAHRHEIT (Tobias 2026-08-13).
	//
	// Eine Kundin trug ihre Adresse MIT `www.` ein, ihr WordPress laeuft ohne. Der Anmelde-Keks
	// gilt nur fuer den kanonischen Namen, also war sie ueber den anderen Namen fuer WordPress
	// nicht angemeldet: bei jedem Klick die Anmeldemaske, und `redirect_to` zeigte danach wieder
	// auf den falschen Namen. Die Uebergabe lief nie, die Texte kamen nie an.
	//
	// Ab hier gibt es ZWEI Adressen, und sie werden bewusst nicht vermischt:
	//
	//   wipCurrentTargetBase()    der GETIPPTE Wert MIT bereinigtem Unterordner (`/wp`). Bleibt
	//                             die Kennung der Pruefung und geht so an den Server — wer ihn
	//                             durch den geprueften ersetzt, laesst `wipTargetProbed` nie
	//                             wieder passen und prueft bei jedem Tastendruck neu.
	//   wipCurrentTargetOrigin()  derselbe Wert OHNE Pfad (Schema+Host) — nur fuer Anzeige und
	//                             als geduldiger Rueckfall.
	//   wipTargetOpenOrigin()     der Wert, unter dem der Server tatsaechlich antwortet. Alles,
	//                             was geOEFFNET oder verLINKT wird, nimmt diesen — inklusive
	//                             Unterordner, damit `…/wp/` zu `…/wp/wp-admin/…` fuehrt.
	//
	// Solange nichts Geprueftes vorliegt (noch nicht geprueft, nicht erreichbar, Bremse aktiv),
	// sind beide gleich: dann bleibt es beim heutigen Verhalten.
	// =========================================================================================
	var wipTargetCanonical    = '';
	var wipTargetCanonicalFor = '';
	var wipTargetNoteShown    = false;
	// Der fremde Name, wenn der Server unter einem anderen antwortet als dem getippten. Geoeffnet
	// wird dann weiter der getippte — dieser hier steht nur im Satz davor, damit der Gastgeber es
	// merkt, statt spaeter vor einer leeren Uebergabe zu sitzen.
	var wipTargetForeign      = '';
	var wipTargetForeignFor   = '';

	/** Wer auf die Weiche hoert (Uebergabe-Knopf, Glueckwunsch-Knopf). */
	function wipTargetOnChange( fn ) {
		wipTargetListeners.push( fn );
		fn( wipTargetMode, wipTargetOpenOrigin() );
	}

	// P7 (2026-09-08, Tobias UX-Runde, "NUR iFrame-Route"): drei klare Stufen im Uebergabe-Block,
	// je nach erkanntem Zustand — wporg = kein WordPress, install = WordPress ohne
	// WebinarIgnition, handoff = WordPress mit WebinarIgnition. Genau eine Karte ist sichtbar;
	// OHNE getippte Adresse bleiben ALLE Karten zu (neutral) — ein Host mit WordPress sieht nie
	// ein falsches "No WordPress yet"-Label, bevor er seine Adresse eintippt. Pruefer-Befund R1.
	// Die Erkennung selbst ist unveraendert (wi_prompter_probe_target_url / wipTargetProbe).
	function wipRenderInstallStages( mode, origin ) {
		var stages = {
			nowp:    document.getElementById( 'wip_stage_nowp' ),
			install: document.getElementById( 'wip_stage_install' ),
			connect: document.getElementById( 'wip_stage_connect' )
		};
		if ( ! stages.nowp || ! stages.install || ! stages.connect ) { return; }
		// Keine Adresse getippt -> alle Karten zu (neutraler Start, R1).
		if ( ! origin ) {
			[ 'nowp', 'install', 'connect' ].forEach( function ( k ) { stages[ k ].hidden = true; } );
			return;
		}
		// Mit Adresse: genau die passende Stufe an.
		var show = 'wporg' === mode ? 'nowp' : ( 'install' === mode ? 'install' : 'connect' );
		[ 'nowp', 'install', 'connect' ].forEach( function ( k ) {
			stages[ k ].hidden = ( k !== show );
		} );
	}
	// Sofort beim Start (leere Adresse -> alle zu) und bei jeder Weichen-Aenderung.
	wipTargetOnChange( wipRenderInstallStages );

	/** Die EINE Adresse — egal, in welches der beiden Felder sie getippt wurde. */
	function wipCurrentTargetOrigin() {
		var a = wipSanitizeDomainToOrigin( handoffDomain ? handoffDomain.value : '' );
		if ( a ) { return a; }
		var el = document.getElementById( 'wip_domain' );
		return wipSanitizeDomainToOrigin( el ? el.value : '' );
	}

	/**
	 * Die EINE Adresse MIT bereinigtem Unterordner — der Wert, der wirklich geprueft wird
	 * (Tobias 2026-09-11).
	 *
	 * DER BELEGTE FALL: der Host tippte `https://…/wp/`, sein WordPress liegt unter `/wp`.
	 * `wipCurrentTargetOrigin()` (Schema+Host) kennt den Unterordner nicht, also suchte die
	 * Probe nur die Wurzel + feste Ordner und der Uebergabe-Link liess `/wp` weg. Hier steht
	 * derselbe bereinigte Pfad wie in wipSanitizeInputForProbe() — die enge Regel bleibt
	 * unveraendert, nur der Aufrufer wechselt.
	 */
	function wipCurrentTargetBase() {
		var raw = handoffDomain ? handoffDomain.value : '';
		if ( ! String( raw || '' ).trim() ) {
			var el = document.getElementById( 'wip_domain' );
			raw = el ? el.value : '';
		}
		return wipSanitizeInputForProbe( raw );
	}

	/** Die Adresse zum Oeffnen: geprueft wenn bekannt, sonst der getippte Wortlaut (mit Pfad). */
	function wipTargetOpenOrigin() {
		var typed = wipCurrentTargetOrigin();
		if ( ! typed ) { return ''; }
		var base = wipCurrentTargetBase() || typed;
		if ( wipTargetCanonical && wipTargetCanonicalFor === base ) { return wipTargetCanonical; }
		// Der pfad-bewusste Wert zuerst: bei `…/wp/` muss der Link `…/wp/wp-admin/…` lauten,
		// `typed` (nur Schema+Host) waere der Rueckfall OHNE Unterordner (Tobias 2026-09-11).
		return base;
	}

	/** Der Satz vor dem Klick — nur wenn der gepruefte Name ein anderer ist als der getippte. */
	function wipTargetCanonicalNote() {
		var typed = wipCurrentTargetOrigin();
		if ( ! typed ) { return ''; }
		// Verglichen wird der pfad-bewusste getippte Wert: sonst meldete der Hinweis bei JEDER
		// Unterordner-Adresse einen "anderen Namen", obwohl nur der Unterordner dazukam.
		var base = wipCurrentTargetBase() || typed;
		// Der Server hat nachgesehen und einen FREMDEN Namen genannt. Geoeffnet wird trotzdem der
		// getippte — aber ungesagt bleibt das nicht: sonst klickt der Gastgeber und wundert sich,
		// warum sein Konzept nirgends ankommt.
		if ( wipTargetForeign && wipTargetForeignFor === base ) {
			var f = ( i18n && i18n.target_foreign ) ? i18n.target_foreign : '';
			return f ? f.replace( '{other}', wipTargetForeign ).replace( '{url}', base ) : '';
		}
		var open = wipTargetOpenOrigin();
		if ( ! open || open === base ) { return ''; }
		var t = ( i18n && i18n.target_canonical ) ? i18n.target_canonical : '';
		return t ? t.replace( '{url}', open ) : '';
	}

	/**
	 * Den Satz zeigen, ohne fremde Meldungen zu ueberschreiben.
	 *
	 * Steht in einem Statusfeld gerade etwas anderes (ein Fehler, der Installations-Hinweis),
	 * bleibt es stehen. Nur der eigene Satz wird gesetzt und spaeter auch wieder weggeraeumt,
	 * wenn die Adresse wechselt und kein Unterschied mehr besteht.
	 */
	function wipTargetShowCanonicalNote() {
		var note = wipTargetCanonicalNote();
		// Nichts zu sagen und nichts von uns zu entfernen: dann auch nichts anfassen.
		if ( ! note && ! wipTargetNoteShown ) { return; }

		var congrats = document.getElementById( 'wip_congrats_status' );
		if ( congrats ) {
			// Schreiben nur in ein leeres Feld oder ueber den eigenen frueheren Satz.
			var congratsFree = wipTargetNoteShown || '' === congrats.textContent.trim();
			if ( congratsFree ) {
				congrats.textContent = note;
				congrats.classList.remove( 'is-error' );
			}
		}

		wipHandoffSay( note );
		wipTargetNoteShown = !! note;
	}

	function wipTargetSet( mode, origin ) {
		wipTargetMode = mode;
		wipTargetListeners.forEach( function ( fn ) { fn( mode, origin ); } );
		// Nach den Zuhoerern: sie setzen ihre Statusfelder zurueck, und dieser Satz gehoert
		// danach wieder hin.
		wipTargetShowCanonicalNote();
	}

	function wipTargetProbe( origin ) {
		// Geprueft wird MIT Pfad (Tobias 2026-09-11): `origin` ist nur Schema+Host und dient als
		// stabile Kennung, der Server braucht dagegen den bereinigten Unterordner — sonst findet
		// er eine Installation unter `/wp` nicht. Ohne Pfad sind beide gleich.
		var base = wipCurrentTargetBase() || origin;
		if ( wipTargetProbed === base ) { return; }
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_target_state' );
		payload.append( 'nonce', nonce );
		payload.append( 'target', base );
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			// Inzwischen weitergetippt: die Antwort gehoert zu einer Adresse von gestern.
			if ( ( wipCurrentTargetBase() || wipCurrentTargetOrigin() ) !== base ) { return; }
			var st = ( data && data.success && data.data ) ? ( data.data.state || '' ) : '';
			// Ein LEERER Zustand ist kein Befund, sondern ein Achselzucken — genau so antwortet
			// der Server auch, wenn die Bremse zugeschlagen hat. Wer ihn sich als "geprueft"
			// merkt, nagelt die Adresse fuer den Rest der Sitzung auf den Uebergabe-Weg fest,
			// auch lange nach Ablauf des Zeitfensters. Also: Weg anbieten, aber offen lassen,
			// damit die naechste Eingabe erneut prueft.
			if ( '' === st ) { wipTargetSet( 'handoff', wipTargetOpenOrigin() ); return; }
			wipTargetProbed = base;
			// Unter welchem Namen antwortet dieser Server wirklich? Der Server hat gerade
			// nachgesehen; ab jetzt wird DAMIT geoeffnet, nicht mit dem Wortlaut von hier.
			// Leer heisst "nichts Belegtes" (nicht erreichbar, unbrauchbar) — dann bleibt der
			// getippte Wert stehen, genau wie bisher.
			var canon = ( data && data.data && data.data.origin ) ? String( data.data.origin ) : '';
			wipTargetCanonical    = canon;
			wipTargetCanonicalFor = canon ? base : '';
			// Leer heisst seit 2.8.22 zweierlei: nichts Belegtes ODER ein fremder Name. Nur der
			// zweite Fall bekommt einen Satz; 'unknown' (Bremse, nicht erreichbar) schweigt wie
			// bisher, weil es dazu nichts Wahres zu sagen gibt.
			var oState = ( data && data.data && data.data.origin_state ) ? String( data.data.origin_state ) : '';
			var oOther = ( data && data.data && data.data.origin_other ) ? String( data.data.origin_other ) : '';
			wipTargetForeign    = ( 'foreign' === oState ) ? oOther : '';
			wipTargetForeignFor = wipTargetForeign ? base : '';
			// Dieselben drei Zustaende wie im Chat-Weg (wipConnectProbe): Schutz, Wartung und
			// 404 duerfen hier nicht als "alles gut" durchgehen. Der Chat-Weg zeigt dafuer
			// denselben Hinweis samt Chips — genau den nimmt dieser Weg jetzt auch, damit beide
			// Adress-Wege nie Verschiedenes behaupten (Prueferbefund 2026-09-11).
			if ( 'protected' === st || 'maintenance' === st || 'notfound' === st ) {
				wipConnectShowProblem( st, wipTargetOpenOrigin() || origin );
				return;
			}
			if ( 'ok_wp' === st ) { wipTargetSet( 'install', wipTargetOpenOrigin() ); return; }
			if ( 'no_wp' === st ) {
				// Traegt die getippte Adresse selbst einen WP-Pfad (`/wp`, `/wp-admin` …), ist
				// "kein WordPress" nicht belegt — wahrscheinlich eine Bot-/WAF-Schranke oder
				// Wartung. Dann denselben toleranten Weg wie bei ''/`unreach`: Verbinden
				// anbieten, mit der Adresse inkl. Unterordner (Tobias 2026-09-11).
				wipTargetSet( wipUrlLooksLikeWp( base ) ? 'handoff' : 'wporg', wipTargetOpenOrigin() );
				return;
			}
			wipTargetSet( 'handoff', wipTargetOpenOrigin() );
		} ).catch( function () {
			// Unklar bleibt der tolerante Fall: den Weg trotzdem anbieten.
		} );
	}

	/**
	 * Beide Felder gleichziehen, dann pruefen.
	 *
	 * @param {HTMLElement|null} source Das Feld, in das gerade getippt wurde. null heisst
	 *                                  "nur neu bewerten, nichts abschreiben" — sonst wuerde ein
	 *                                  Aufruf ohne Quelle beide Felder leeren.
	 */
	function wipTargetSync( source ) {
		if ( source ) {
			var typed = source.value;
			[ handoffDomain, document.getElementById( 'wip_domain' ) ].forEach( function ( el ) {
				if ( el && el !== source && el.value !== typed ) { el.value = typed; }
			} );
		}

		var origin = wipCurrentTargetOrigin();
		if ( ! origin ) {
			wipTargetProbed       = '';
			wipTargetCanonical    = '';
			wipTargetCanonicalFor = '';
			wipTargetForeign      = '';
			wipTargetForeignFor   = '';
			wipTargetSet( 'wporg', '' );
			return;
		}
		if ( wipTargetProbed !== ( wipCurrentTargetBase() || origin ) ) {
			// Solange nichts bekannt ist: den Weg anbieten, nicht die Installation vermuten.
			wipTargetSet( 'handoff', wipTargetOpenOrigin() );
		} else {
			wipTargetSet( wipTargetMode, wipTargetOpenOrigin() );
		}
		if ( wipTargetTimer ) { clearTimeout( wipTargetTimer ); }
		wipTargetTimer = setTimeout( function () { wipTargetProbe( origin ); }, 700 );
	}

	if ( handoffDomain ) {
		handoffDomain.addEventListener( 'input', function () { wipTargetSync( handoffDomain ); } );
	}

	var handoffOpenBtn = document.getElementById( 'wip_handoff_open' );
	if ( handoffOpenBtn ) {
		// Die Beschriftung folgt der Weiche: ein Knopf, der "oeffnen" sagt, muss oeffnen.
		wipTargetOnChange( function ( mode ) {
			var key = ( 'handoff' === mode ) ? 'handoff_open_btn' : 'congrats_cta_install';
			handoffOpenBtn.setAttribute( 'data-i18n', key );
			if ( i18n && i18n[ key ] ) { handoffOpenBtn.textContent = i18n[ key ]; }
		} );

		handoffOpenBtn.addEventListener( 'click', function () {
			// Geoeffnet wird der geprueften Name, nicht der getippte (13.08.).
			var origin = wipTargetOpenOrigin();
			if ( ! origin ) {
				wipHandoffSay( i18n.handoff_domain_needed || 'Type your WordPress address first.', true );
				if ( handoffDomain ) { handoffDomain.focus(); }
				return;
			}
			// Dort laeuft WordPress, aber kein WebinarIgnition: in SEINE Plugin-Suche, nicht in
			// ein wp-admin, in dem nichts zu oeffnen ist.
			if ( 'install' === wipTargetMode ) {
				wipHandoffSay( i18n.congrats_install_note || '' );
				window.open( origin + '/wp-admin/plugin-install.php?s=webinarignition&tab=search&type=term', '_blank', 'noopener' );
				return;
			}
			if ( 'wporg' === wipTargetMode ) {
				wipHandoffSay( '' );
				window.open( 'https://wordpress.org/plugins/webinar-ignition/', '_blank', 'noopener' );
				return;
			}
			handoffOpenBtn.disabled = true;
			wipHandoffSay( i18n.handoff_preparing || '' );
			wipHandoffMintKey( function ( data ) {
				handoffOpenBtn.disabled = false;
				if ( ! data ) {
					wipHandoffSay( i18n.handoff_failed || 'Could not prepare the handover.', true );
					return;
				}
				wipHandoffSay( '' );
				wipHandoffOpened = true;
				window.open( wipHandoffTargetUrl( origin, data ), '_blank', 'noopener' );
				// Befund 1: erst jetzt fragen — vorher gibt es nichts zu sehen.
				wipChecklistReset();
				wipHandoffAskArrived( origin, data && data.key ? data.key : '' );
			} );
		} );
	}

	// P7 (2026-09-08): der Download-/Aktivieren-Knopf im WI-Install-Dialog (Stufe "WP ohne WI")
	// fuehrt denselben Weg wie der Oeffnen-Knopf in dieser Stufe: in die Plugin-Suche der
	// getippten Installation (WebinarIgnition ist dort noch nicht installiert). Bewusst in
	// dieselbe Weiche, damit eine aendernde Adresse auch hier nie ins Leere fuehrt.
	var installDialogBtn = document.getElementById( 'wip_stage_install_btn' );
	if ( installDialogBtn ) {
		installDialogBtn.addEventListener( 'click', function () {
			var origin = wipTargetOpenOrigin();
			if ( ! origin ) {
				wipHandoffSay( i18n.handoff_domain_needed || 'Type your WordPress address first.', true );
				if ( handoffDomain ) { handoffDomain.focus(); }
				return;
			}
			window.open( origin + '/wp-admin/plugin-install.php?s=webinarignition&tab=search&type=term', '_blank', 'noopener' );
			wipHandoffSay( i18n.stage_install_after || '' );
		} );
	}

	// =========================================================================================
	// E-029 (Tobias 2026-07-30): "das war jetzt nicht gut, wir wollen ja zu der Webseite kommen" —
	// the tech-CTA used to be a hardcoded link to webinarignition.com/#pricing (a price), right
	// when someone had just finished planning their webinar and wanted to START, not buy. Given a
	// domain, this builds a link straight into THAT install's own plugin search (WebinarIgnition
	// is free on wordpress.org) — no sale, no account, no detour. The domain never leaves the
	// browser: it is read straight from the input and used only to build an href, never sent in
	// any fetch() call.
	// =========================================================================================
	function wipSanitizeDomainToOrigin( raw ) {
		var v = ( raw || '' ).trim();
		if ( ! v ) { return ''; }
		// Accept "example.com", "www.example.com", or a full URL — always reduce to scheme+host,
		// never keep a path/query someone pastes along with it (Tobias: "nur Schema und Host").
		if ( ! /^https?:\/\//i.test( v ) ) { v = 'https://' + v; }
		try {
			var u = new URL( v );
			if ( ! u.hostname || u.hostname.indexOf( '.' ) === -1 ) { return ''; }
			return u.protocol + '//' + u.hostname + ( u.port ? ':' + u.port : '' );
		} catch ( e ) {
			return '';
		}
	}

	/**
	 * Die getippte Adresse MIT bereinigtem Pfad — nur fuer die Pruefung (Tobias 2026-09-11).
	 *
	 * Der Host tippt seine Adresse in jeder Form: mit/ohne https, mit/ohne www., mit
	 * `/wp-admin` am Ende, oder als Unterseite (`example.com/wp/`). `wipSanitizeDomainToOrigin`
	 * wirft den Pfad weg — richtig fuer Anzeige und Oeffnen, aber dann kennt die Server-Probe
	 * den Unterordner nicht und sucht nur Wurzel + feste Ordnerliste. Liegt die Installation
	 * woanders, wird sie nicht gefunden. Deshalb geht an den Server der bereinigte Pfad mit:
	 * Verwaltungs-Endstuecke (wp-admin, wp-login.php, wp-json, …) und alles danach fallen weg,
	 * hoechstens drei Ebenen bleiben. Der Server sondiert diesen Ort als ZUSATZ-Kandidat.
	 *
	 * Dieselbe enge Regel wie im PHP (wi_prompter_typed_base_from_url): nur Harmloses
	 * (`[A-Za-z0-9._~-]`) je Ebene, und `index.php` ist eine Datei, kein Unterordner. Sonst
	 * schickte JS einen Pfad, den PHP verwarf — der Hinweis fiele still weg, und `…/index.php/`
	 * wuerde sogar als Kandidat sondiert (Prueferbefund 2026-09-11).
	 *
	 * Anzeige/Open bleibt scheme+host (wipSanitizeDomainToOrigin) — hier kommt wirklich nur
	 * der Hinweis fuer die Suche heraus.
	 */
	function wipSanitizeInputForProbe( raw ) {
		var origin = wipSanitizeDomainToOrigin( raw );
		if ( ! origin ) { return ''; }
		var v = ( raw || '' ).trim();
		if ( ! /^https?:\/\//i.test( v ) ) { v = 'https://' + v; }
		try {
			var u = new URL( v );
			var segs = ( u.pathname || '' ).split( '/' ).filter( Boolean );
			var cut = [ 'wp-admin', 'wp-login.php', 'wp-json', 'wp-content', 'wp-includes', 'index.php', 'xmlrpc.php', 'wp-cron.php', 'wp-activate.php', 'wp-signup.php', 'wp-trackback.php', 'feed' ];
			var keep = [];
			for ( var i = 0; i < segs.length && keep.length < 3; i++ ) {
				var seg = segs[ i ];
				if ( cut.indexOf( seg.toLowerCase() ) !== -1 ) { break; }
				// Ein Segment mit unerlaubten Zeichen laesst den GANZEN Pfad fallen — genau
				// wie die PHP-Regex, damit beide Seiten denselben Kandidaten sehen.
				if ( ! /^[A-Za-z0-9._~-]+$/.test( seg ) ) { return origin; }
				keep.push( seg );
			}
			return keep.length ? origin + '/' + keep.join( '/' ) : origin;
		} catch ( e ) {
			return origin;
		}
	}

	/**
	 * Traegt die eingetippte Adresse selbst einen WordPress-Pfad? (Tobias 2026-09-11)
	 *
	 * DER BELEGTE FALL: `https://wi-on-apache.byethost7.com/wp/` — dort IST WordPress, aber
	 * byethost beantwortet Nicht-Browser-Anfragen mit einer JS-Schranke (`/aes.js`, keine
	 * WP-Marker). Die Server-Probe sagt dann `no_wp`, und ohne diese Pruefung bekaeme der
	 * Gastgeber die "kein WordPress"-Karten, obwohl er genau richtig getippt hat.
	 *
	 * Geprueft werden AUSSCHLIESSLICH Pfad-Segmente der Adresse, nie der Hostname:
	 * `/wp`, `/wp-admin`, `/wp-login.php`, `/wp-json`, `/wp-content`, `/wp-includes`.
	 * Ein Host wie `wi.domain.de` oder `wp.example.com` zaehlt bewusst NICHT — nur der
	 * getippte Pfad. So bleibt die Aussage: "die Adresse deutet auf eine WordPress-Struktur".
	 *
	 * @param {string} raw Adresse, wie getippt (oder als bereinigter Pruef-Target).
	 * @return {boolean}
	 */
	function wipUrlLooksLikeWp( raw ) {
		var v = String( raw || '' ).trim();
		if ( ! v ) { return false; }
		if ( ! /^https?:\/\//i.test( v ) ) { v = 'https://' + v; }
		var path = '';
		try { path = new URL( v ).pathname || ''; } catch ( e ) { return false; }
		var segs = path.split( '/' ).filter( Boolean );
		var markers = [ 'wp', 'wp-admin', 'wp-login.php', 'wp-json', 'wp-content', 'wp-includes' ];
		for ( var i = 0; i < segs.length; i++ ) {
			if ( markers.indexOf( segs[ i ].toLowerCase() ) !== -1 ) { return true; }
		}
		return false;
	}
	// =========================================================================================
	// DER ABSCHLUSS-KNOPF GEHT JETZT DENSELBEN WEG WIE DIE UEBERGABE (Tobias 2026-08-05).
	//
	// Aus seinem eigenen Durchlauf: er ging alles zu Ende, trug unten seine WordPress-Adresse ein,
	// klickte "WebinarIgnition in deinem eigenen WordPress oeffnen" — und landete auf
	// plugin-install.php?s=webinarignition, also bei "installiere das Plugin", obwohl es dort
	// laengst installiert war. Keine Uebergabe, nichts vorbefuellt.
	//
	// Der Grund war eine Waise: der Knopf hing noch am Stand VOR der Uebergabe. Nebenan gab es
	// wipHandoffTargetUrl() mit dem richtigen Weg, benutzt hat ihn nur ein zweiter Knopf weiter
	// oben. Der Abschluss-Knopf sitzt aber genau dort, wo jeder Besucher am Ende landet — die
	// Uebergabe wurde damit praktisch nie ausgeloest, und alles, was daran gebaut wurde
	// (Zieladresse im Gespraech, Texte im Buendel, Schluessel), war unerreichbar.
	//
	// Jetzt entscheidet die tolerante Pruefung (wi_prompter_probe_target_url() im PHP, seit
	// 2.7.55) ueber Ziel UND Beschriftung — gefragt wird, sobald eine brauchbare Adresse im Feld
	// steht, nicht erst beim Klick, damit die Beschriftung im Moment des Klicks stimmt:
	//
	//   WordPress da, WebinarIgnition erkannt  -> in den Agenten, mit wi_handoff  ("oeffnen")
	//   WordPress da, kein WebinarIgnition     -> Plugin-Suche dort              ("installieren")
	//   kein WordPress                         -> wordpress.org                  ("installieren")
	//   nicht erreichbar / unklar              -> in den Agenten                 ("oeffnen")
	//
	// Der letzte Fall ist Absicht: eine interne Installation kann diese Seite nicht sehen
	// (Tobias: "es kann auch eine nicht oeffentliche seite sein"), und dann wird der Weg trotzdem
	// angeboten, statt jemanden abzuweisen, dessen Adresse in Ordnung ist.
	// =========================================================================================
	function wireCongratsLink() {
		var domainInput = document.getElementById( 'wip_domain' );
		var cta = document.getElementById( 'wip_congrats_cta' );
		var fallback = document.getElementById( 'wip_congrats_fallback' );
		var status = document.getElementById( 'wip_congrats_status' );
		if ( ! domainInput || ! cta ) { return; }

		// 'handoff' = klicken loest die Uebergabe aus (kein normaler Link).
		// 'install'  = normaler Link in die Plugin-Suche des Gastgebers.
		// 'wporg'    = normaler Link auf das kostenlose Verzeichnis.
		//
		// 2026-08-11: Weiche, Pruefung und Zustand liegen jetzt EINE Ebene hoeher (wipTargetSync /
		// wipTargetOnChange, siehe der Block bei der Uebergabe-Tafel). Vorher hatte dieser Knopf
		// seine eigene Kopie davon und war der einzige Ort, an dem ueberhaupt geprueft wurde —
		// erreichbar allerdings nur ueber die Kachel 'invites'. Hier steht deshalb keine eigene
		// Pruefung mehr, nur noch, wie dieser Knopf auf das gemeinsame Ergebnis reagiert.

		function say( text, isError ) {
			if ( ! status ) { return; }
			status.textContent = text || '';
			status.classList.toggle( 'is-error', !! isError );
		}

		function setLabel( key ) {
			// data-i18n MIT umhaengen, nicht nur den Text setzen: sonst holt ein spaeterer
			// Sprachwechsel (applyUiStrings) die alte Beschriftung zurueck.
			cta.setAttribute( 'data-i18n', key );
			if ( i18n && i18n[ key ] ) { cta.textContent = i18n[ key ]; }
		}

		function setMode( next, origin ) {
			cta.style.display = 'inline-block';
			if ( 'handoff' === next ) {
				setLabel( 'congrats_cta' );
				// Der href bleibt als Rueckfall gefuellt, damit ein Klick ohne JavaScript nicht ins
				// Leere geht — der Klick-Behandler faengt ihn im Normalfall ab.
				cta.href = 'https://wordpress.org/plugins/webinar-ignition/';
				if ( fallback ) { fallback.style.display = 'none'; }
				say( '' );
				return;
			}
			if ( 'install' === next ) {
				setLabel( 'congrats_cta_install' );
				cta.href = origin + '/wp-admin/plugin-install.php?s=webinarignition&tab=search&type=term';
				if ( fallback ) { fallback.style.display = 'none'; }
				say( i18n.congrats_install_note || '' );
				return;
			}
			setLabel( 'congrats_cta_install' );
			cta.href = 'https://wordpress.org/plugins/webinar-ignition/';
			// Kein Link ins Nichts (Tobias E-029): ohne brauchbare Adresse stehen die Schritte in
			// Worten daneben.
			if ( fallback ) { fallback.style.display = 'block'; }
			say( '' );
		}

		// Dieser Knopf hoert jetzt auf die gemeinsame Weiche, statt eine zweite zu betreiben.
		wipTargetOnChange( setMode );

		cta.addEventListener( 'click', function ( ev ) {
			if ( 'handoff' !== wipTargetMode ) { return; }
			// Geoeffnet wird der geprueften Name, nicht der getippte (13.08.).
			var origin = wipTargetOpenOrigin();
			if ( ! origin ) { return; }
			ev.preventDefault();
			say( i18n.congrats_preparing || '' );
			wipHandoffMintKey( function ( data ) {
				if ( ! data ) {
					say( i18n.congrats_failed || '', true );
					return;
				}
				say( '' );
				wipHandoffOpened = true;
				window.open( wipHandoffTargetUrl( origin, data ), '_blank', 'noopener' );
				// THEMA B (2026-09-09): der statische Uebergabe-Block wird nicht mehr eingeblendet
				// — die "angekommen?"-Frage rendert jetzt im Chat (wipHandoffAskArrived).
				wipChecklistReset();
				wipHandoffAskArrived( origin, data && data.key ? data.key : '' );
			} );
		} );

		// Beide Felder fuehren in dieselbe Weiche — getippt wird nur einmal, egal wo.
		domainInput.addEventListener( 'input', function () { wipTargetSync( domainInput ); } );
		wipTargetSync( null );
	}
	wireCongratsLink();

	// =========================================================================================
	// THEMA B (Tobias 2026-09-09) — VERBINDEN/INSTALL ALS GEFUEHRTER CHAT-DIALOG.
	//
	// Statt der statischen Bloecke #wip_handoff + #wip_install_stages (die vorher nach dem Gold
	// unter dem Composer auftauchten) laeuft der Uebergang ins eigene WordPress jetzt als
	// gefuehrte Chat-Nachrichten mit nachfragbaren Chips — Schritt fuer Schritt:
	//
	//   1. "Hast du schon eine WordPress-Seite?" -> [Ja, ich habe WordPress] / [Nein, ...]
	//   2. [Nein] -> "So bekommst du WordPress" (wordpress.com-Link) + [Fertig]-Chip
	//   3. [Ja]   -> Adresse erfragen (Inline-Eingabe im Chat) -> Server prueft
	//   4. Ergebnis:  WP ohne WI -> "WebinarIgnition installieren" (Dialog-Karte + Recheck-Chip)
	//                 WP mit WI    -> "Verbinden" (Uebergabe-Trigger)
	//                 kein WP      -> "So bekommst du WordPress" (wie Schritt 2)
	//
	// Die Server-Endpunkte bleiben UNVERAENDERT: wi_prompter_target_state (pruefen),
	// wi_prompter_handoff (Einmal-Schluessel), wi_prompter_handoff_arrived (Messung). Nur die
	// Frontend-Fuehrung wandert in den Chat; die statischen Bloecke werden nicht mehr gezeigt.
	// =========================================================================================

	var wipConnectStarted = false;   // der Dialog laeuft einmal (der Gold-Knopf kann mehrfach klicken)
	var wipConnectIntroShown = false; // die Erklaer-Bubble hoechstens einmal pro Seiten-Lebensdauer (PRUEFER-BEFUND 2)
	var wipConnectOpenOrigin = '';   // kanonischer Name (www-Fix), sonst der getippte MIT Pfad
	var wipConnectInputRaw   = '';   // die zuletzt getippte Adresse im Verbinden-Dialog (roh) —
	                                 // fuer den WP-Struktur-Hinweis im no_wp-Fall (Tobias 2026-09-11)
	var wipConnectWiMissing  = false; // Host hat "kein WebinarIgnition" gewaehlt: erst die Adresse
	                                  // erheben, dann die Install-Karte auf SEINER Seite zeigen
	                                  // (Tobias 2026-09-12)
	var wipConnectReady       = false; // Schritt "Verbinden" (Uebergabe-Knopf) wurde erreicht.
	                                  // Reist in der Sitzung (wipSaveSession: connect), damit der
	                                  // Knopf "In meinem WordPress oeffnen" ein Neuladen
	                                  // ueberlebt (Tobias 2026-09-13). Bewusst NICHT in facts —
	                                  // nur an dieser Stelle wichtig.

	/**
	 * Antwort-Chips mit eigenem Rueckruf zeichnen — wie renderFlatOptions, aber der Klick
	 * geht an onPick statt an die KI. Die Antworten dieses Dialogs stehen fest und brauchen
	 * keinen Modell-Aufruf (derselbe Grund wie bei wipHandleLocalOnlyOption).
	 */
	function wipConnectRenderChips( options, onPick, extraClass, tones ) {
		if ( ! options || ! options.length ) { return; }
		var row = document.createElement( 'div' );
		row.className = 'wip-optrow wip-optrow--connect' + ( extraClass ? ' ' + extraClass : '' );
		options.forEach( function ( label, idx ) {
			label = ( label == null ) ? '' : String( label ).trim();
			if ( ! label ) { return; }
			var b = document.createElement( 'button' );
			b.type = 'button';
			b.className = 'wip-opt-btn';
			// Der Ton je Antwort (Tobias 2026-12-01): "leise" schiebt auf, "wichtig" fuehrt
			// weiter. Ohne Angabe bleibt es beim bisherigen Aussehen.
			if ( tones && tones[ idx ] ) { b.className += ' wip-opt-btn--' + tones[ idx ]; }
			b.textContent = label;
			b.addEventListener( 'click', function () {
				clearInlineChoices();
				if ( typeof onPick === 'function' ) { onPick( label ); }
			} );
			row.appendChild( b );
		} );
		if ( ! row.children.length ) { return; }
		wipChatInsert( row );
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	/**
	 * Eine Dialog-Karte im Chat (Name + Beschreibung + Link/Knopf) — dieselben Klassen wie die
	 * frueheren Install-Stufen (#wip_stage_*), damit das Aussehen gleich bleibt.
	 */
	function wipConnectRenderCard( opts ) {
		var card = document.createElement( 'div' );
		card.className = 'wip-connect-card';
		if ( opts.name ) {
			var nameEl = document.createElement( 'p' );
			nameEl.className = 'wip-install-dialog-name';
			nameEl.textContent = opts.name;
			card.appendChild( nameEl );
		}
		if ( opts.desc ) {
			var descEl = document.createElement( 'p' );
			descEl.className = 'wip-install-dialog-desc';
			descEl.textContent = opts.desc;
			card.appendChild( descEl );
		}
		var action;
		if ( opts.href ) {
			action = document.createElement( 'a' );
			action.href = opts.href;
			action.target = '_blank';
			action.rel = 'noopener noreferrer';
		} else {
			action = document.createElement( 'button' );
			action.type = 'button';
			if ( typeof opts.onClick === 'function' ) {
				action.addEventListener( 'click', opts.onClick );
			}
		}
		action.className = 'wip-install-dialog-btn';
		action.textContent = opts.label || '';
		card.appendChild( action );
		wipChatInsert( card );
		chatLog.scrollTop = chatLog.scrollHeight;
		return card;
	}

	/**
	 * PRUEFER 4: alte Ergebnis-Karten wegraeumen, bevor ein neues Ergebnis erscheint — sonst
	 * stapeln sich bei jedem "nochmal pruefen" weitere Install-/Verbinden-Karten. Die Frage-
	 * und Eingabe-Karten (.wip-optrow, .wip-connect-url) bleiben unberuehrt; nur die
	 * Dialog-Ergebnis-Karten werden ersetzt.
	 */
	function wipConnectClearResultCards() {
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-connect-card' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
	}

	// =========================================================================================
	// FORMAT WAHLEN — LIVE ODER EVERGREEN (Tobias 2026-09-11, Entscheidung 1).
	//
	// Der Backend-Agent fragt live/evergreen NICHT mehr, wenn es hier schon entschieden ist.
	// Deshalb steht die Wahl im TECHNISCHEN Schritt (der gefuehrte WordPress-Dialog,
	// wipConnectStart) — dort gehoert die Technik-Frage hin, und sie steht VOR der Adressfrage,
	// damit die Fakten vollstaendig sind, bevor irgendein Uebergabe-Schluessel entsteht
	// (wipHandoffMintKey).
	//
	// DETERMINISTISCH, OHNE MODELL-AUFRUF: die Antwort steht fest (zwei Wege), sie kostet keinen
	// Token. Die Sendezeiten fuer Evergreen werden in genau der Form gesammelt, die
	// wi_agent_handoff_sanitize_schedule() erwartet: { blocks:[{time:"HH:MM",weekdays:[...]}] }.
	// Es werden nur Felder gelesen, die vorher von Hand gesetzt wurden — hier wird nichts geraten.
	//
	// WENN DIE KI ES SCHON WEISS, WIRD NICHT GEFRAGT (eine Frage zur Zeit): hat das Gespraech
	// facts.type bereits gesetzt, entfaellt die Frage; bei Evergreen wird nur der Zeitplan
	// nachgeholt, wenn noch keiner da ist.
	// =========================================================================================
	function wipFormatType() {
		var t = ( facts && facts.type ) ? String( facts.type ).toLowerCase().trim() : '';
		return ( 'live' === t || 'evergreen' === t ) ? t : '';
	}
	function wipFormatScheduleHasBlocks() {
		return !! ( facts && facts.schedule && 'object' === typeof facts.schedule
			&& Array.isArray( facts.schedule.blocks ) && facts.schedule.blocks.length );
	}
	// Kurzer Wochentagsname in der Sprache der Seite — aus Intl, damit keine 7 neuen
	// Sprachschluessel noetig sind. 2024-01-01 war ein Montag; new Date(2024,0,dow) trifft
	// jeden Wochentag (dow 0 = Sonntag -> 31.12.2023).
	function wipFormatWeekdayLabel( dow ) {
		try {
			return new Intl.DateTimeFormat( wipFactLocale(), { weekday: 'short' } ).format( new Date( 2024, 0, dow ) );
		} catch ( e ) {
			return [ 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ][ dow ] || '';
		}
	}
	var WIP_FORMAT_DOW = { mon: 1, tue: 2, wed: 3, thu: 4, fri: 5, sat: 6, sun: 0 };
	function wipFormatReadBlocks( rows ) {
		var out = [];
		Array.prototype.forEach.call( rows.querySelectorAll( '.wip-format-row' ), function ( row ) {
			var timeEl = row.querySelector( '.wip-format-time' );
			var time = timeEl ? String( timeEl.value || '' ).trim() : '';
			if ( ! /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test( time ) ) { return; }
			var days = [];
			Array.prototype.forEach.call( row.querySelectorAll( '.wip-format-day.is-on' ), function ( b ) {
				var d = b.getAttribute( 'data-day' );
				if ( d ) { days.push( d ); }
			} );
			if ( ! days.length ) { return; }
			out.push( { time: time, weekdays: days } );
		} );
		return out;
	}
	function wipFormatScheduleLabel( blocks ) {
		return blocks.map( function ( b ) {
			var names = b.weekdays.map( function ( k ) { return wipFormatWeekdayLabel( WIP_FORMAT_DOW[ k ] ); } );
			return names.join( ', ' ) + ' ' + b.time;
		} ).join( ' · ' );
	}
	function wipFormatCollect( done ) {
		done = ( typeof done === 'function' ) ? done : function () {};
		var t = wipFormatType();
		if ( 'live' === t ) { done(); return; }
		if ( 'evergreen' === t ) {
			if ( wipFormatScheduleHasBlocks() ) { done(); return; }
			wipFormatAskTimes( done );
			return;
		}
		wipFormatAskFormat( done );
	}
	function wipFormatAskFormat( done ) {
		addBubble( 'assistant', i18n.format_q || 'How should your webinar run?' );
		var liveLabel = i18n.format_live || 'Live — I present at a set time';
		var egLabel = i18n.format_evergreen || 'Automatically — a recording runs at set times';
		wipConnectRenderChips( [ liveLabel, egLabel ], function ( label ) {
			var isEg = ( label === egLabel );
			addBubble( 'user', label );
			facts.type = isEg ? 'evergreen' : 'live';
			wipMarkHumanSet( 'type' );
			if ( ! isEg ) { facts.schedule = null; }
			wipSaveSession();
			if ( isEg ) { wipFormatAskTimes( done ); }
			else { done(); }
		} );
	}
	function wipFormatAskTimes( done ) {
		addBubble( 'assistant', i18n.format_times_q || 'When should it run? Pick the weekdays and the time — up to three blocks.' );
		var wrap = document.createElement( 'div' );
		wrap.className = 'wip-format-times';
		var rows = document.createElement( 'div' );
		wrap.appendChild( rows );
		var addBtn = document.createElement( 'button' );
		addBtn.type = 'button';
		addBtn.className = 'wip-opt-btn wip-format-add';
		addBtn.textContent = i18n.format_add_block || 'Add another time';
		var okBtn = document.createElement( 'button' );
		okBtn.type = 'button';
		okBtn.className = 'wip-opt-btn wip-opt-btn--primary wip-format-ok';
		okBtn.textContent = i18n.format_continue || 'Continue';
		function addRow() {
			if ( rows.children.length >= 3 ) { return; }
			var row = document.createElement( 'div' );
			row.className = 'wip-format-row';
			var daysBox = document.createElement( 'div' );
			daysBox.className = 'wip-format-days';
			[ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ].forEach( function ( key ) {
				var b = document.createElement( 'button' );
				b.type = 'button';
				b.className = 'wip-format-day';
				b.setAttribute( 'data-day', key );
				b.textContent = wipFormatWeekdayLabel( WIP_FORMAT_DOW[ key ] );
				b.addEventListener( 'click', function () { b.classList.toggle( 'is-on' ); sync(); } );
				daysBox.appendChild( b );
			} );
			row.appendChild( daysBox );
			var timeEl = document.createElement( 'input' );
			timeEl.type = 'time';
			timeEl.className = 'wip-format-time';
			timeEl.addEventListener( 'input', sync );
			row.appendChild( timeEl );
			rows.appendChild( row );
			sync();
		}
		function sync() {
			addBtn.style.display = ( rows.children.length >= 3 ) ? 'none' : '';
			okBtn.disabled = ( wipFormatReadBlocks( rows ).length === 0 );
		}
		var actions = document.createElement( 'div' );
		actions.className = 'wip-format-actions';
		actions.appendChild( addBtn );
		actions.appendChild( okBtn );
		wrap.appendChild( actions );
		addBtn.addEventListener( 'click', addRow );
		okBtn.addEventListener( 'click', function () {
			var blocks = wipFormatReadBlocks( rows );
			if ( ! blocks.length ) { return; }
			facts.schedule = { blocks: blocks };
			wipMarkHumanSet( 'schedule' );
			wipSaveSession();
			wrap.remove();
			addBubble( 'user', wipFormatScheduleLabel( blocks ) );
			done();
		} );
		wipChatInsert( wrap );
		addRow();
		chatLog.scrollTop = chatLog.scrollHeight;
	}

	/**
	 * NICHT MEHR IM ABLAUF (Tobias 2026-12-01, Block 2b): seit die Uebergabe ihre EINE Frage
	 * selbst stellt (wipHandoffSectionOpen / wipHandoffBranch), hat diese Kette keinen Aufrufer
	 * mehr — am 01.12.2026 mit grep geprueft. Sie bleibt als alter Weg stehen, weil die
	 * Adress- und Karten-Schritte daraus weiterbenutzt werden (wipConnectAskUrl,
	 * wipConnectShowNowp, wipConnectShowInstall, wipConnectShowConnect). Wer die Uebergabe
	 * aendert, aendert die Sektion, NICHT diese drei Achsen.
	 *
	 * Schritt 1: die Einstiegsfrage.
	 */
	function wipConnectStart() {
		if ( wipConnectStarted ) { return; }
		wipConnectStarted = true;
		// ZUERST DAS FORMAT (Tobias 2026-09-11): live/evergreen + (bei Evergreen) die
		// Sendezeiten gehoeren in diesen technischen Schritt und muessen stehen, BEVOR ein
		// Uebergabe-Schluessel entsteht — sonst fragt der Backend-Agent dasselbe noch einmal.
		// Ist das Format aus dem Gespraech schon bekannt, wird nicht erneut gefragt.
		wipFormatCollect( function () {
			wipConnectAskWordpress();
		} );
	}

	function wipConnectAskWordpress() {
		addBubble( 'assistant', i18n.connect_ask_wp || 'Hast du schon eine WordPress-Seite?' );
		wipConnectRenderChips( [
			i18n.connect_yes_wp || 'Ja, ich habe WordPress',
			i18n.connect_no_wp || 'Nein, ich brauche noch eine'
		], function ( label ) {
			if ( label === ( i18n.connect_no_wp || 'Nein, ich brauche noch eine' ) ) {
				wipConnectShowNowp();
			} else {
				wipConnectAskWi();
			}
		} );
	}

	/**
	 * Schritt 2 (Ja, WordPress da): die WebinarIgnition-Frage GETRENNT stellen (Tobias 2026-09-12)
	 * — "gefuehrt statt reingefallen". Der Host kann WordPress haben, aber das Plugin noch nicht;
	 * die Server-Probe (wipConnectProbe, ok_wp) kann das nur raten und fuehrt bei einem Bot-/
	 * Schutz-Vorhang direkt ins Verbinden. Deshalb fragt dieser Schritt ausdruecklich, BEVOR die
	 * Adresse erhoben wird. BEIDE Wege fuehren zuerst in die Adressfrage (wipConnectAskUrl); "Nein"
	 * merkt sich das (wipConnectWiMissing) und zeigt danach die Install-Karte auf der Adresse des
	 * Hosts statt auf wordpress.org (Tobias 2026-09-12). Der ok_wp-Pfad in wipConnectShowInstall
	 * bleibt zusaetzlich als Guertel und Hosentraeger bestehen.
	 */
	function wipConnectAskWi() {
		addBubble( 'assistant', i18n.connect_ask_wi || 'Is WebinarIgnition already installed on it?' );
		wipConnectRenderChips( [
			i18n.connect_yes_wi || 'Yes, WebinarIgnition is installed',
			i18n.connect_no_wi || 'No, not yet'
		], function ( label ) {
			if ( label === ( i18n.connect_no_wi || 'No, not yet' ) ) {
				// Der Host sagt selbst, dass WebinarIgnition fehlt: Adresse zuerst, dann die
				// Install-Karte — so zielt der Link auf SEINE Seite (Tobias 2026-09-12).
				wipConnectWiMissing = true;
				wipConnectAskUrl();
			} else {
				// Ausdrueckliches "Ja" raeumt den Merker wieder weg (der Dialog kann erneut
				// hier hereinlaufen).
				wipConnectWiMissing = false;
				wipConnectAskUrl();
			}
		} );
	}

	/** Schritt 2 (Nein): zwei Wege — TasteWP (kostenlos, in Sekunden) + WordPress.com. */
	function wipConnectShowNowp() {
		wipConnectClearResultCards();
		addBubble( 'assistant', ( i18n.stage_nowp_body || '' ) + '\n\n' + ( i18n.stage_nowp_note || '' ) );
		// Tobias 2026-09-11: zwei Moeglichkeiten nebeneinander, beide als Karte. TasteWP
		// zuerst — die kostenlose Test-Installation in Sekunden, ohne Anmeldung (niedrigste
		// Huerde). Danach WordPress.com wie bisher (kostenpflichtiger Tarif, weil dort Plugins
		// erlaubt sind). Keine erfundenen Preise/Bedingungen.
		//
		// TasteWP-Link = Ein-Klick-Setup: TasteWP unterstuetzt pre-installed-plugin-slug
		// (mehrfach). So kommt WordPress + WebinarIgnition + SureMail (SMTP) fertig
		// installiert an. Slugs verifiziert (Tobias 2026-09-11): webinar-ignition, suremails.
		// Die Texte (stage_tastewp_desc_v2 / stage_wp_dialog_desc_v2) sind NEUE _v2-Schluessel:
		// TasteWP = temporaer, aber umwandelbar; WordPress.com = ausdruecklich dauerhaft. Der
		// alte Schluessel bleibt als Rueckfall, damit ein noch nicht aktualisierter Katalog
		// nie eine leere Karte zeigt.
		wipConnectRenderCard( {
			name: i18n.stage_tastewp_name || 'TasteWP',
			desc: i18n.stage_tastewp_desc_v2 || i18n.stage_tastewp_desc || '',
			label: i18n.stage_tastewp_btn || 'Start a free test site',
			href: 'https://tastewp.com/new/?pre-installed-plugin-slug=webinar-ignition&pre-installed-plugin-slug=suremails'
		} );
		wipConnectRenderCard( {
			name: i18n.stage_wp_dialog_name || 'WordPress.com',
			desc: i18n.stage_wp_dialog_desc_v2 || i18n.stage_wp_dialog_desc || '',
			label: i18n.stage_wp_dialog_btn || 'Create your WordPress site',
			href: 'https://wordpress.com/pricing/'
		} );
		// Tobias 2026-09-12: auch dieser Weg (gerade eine Seite besorgt) fuehrt zuerst durch die
		// getrennte WebinarIgnition-Frage — nicht direkt in die Adressfrage. Tobias 2026-12-01
		// (Block 2b): die Zwischenfrage faellt weg, die Pruefung der Adresse entscheidet selbst.
		wipConnectRenderChips( [ i18n.connect_got_wp || 'Fertig — ich habe jetzt WordPress' ], function () {
			wipConnectAskUrl();
		} );
	}

	/**
	 * Schritt 3b (Tobias 2026-09-11): die getippte Adresse antwortet, aber ohne WordPress.
	 *
	 * Vorher fiel dieser Fall sofort in die Hosting-Karten — auch bei einem Gastgeber, der
	 * laengst eine Seite hat, deren WordPress nur in einem Unterordner liegt. Jetzt wird erst
	 * gesagt, was gemessen wurde, und der Host waehlt: Adresse korrigieren oder erst eine Seite
	 * besorgen. Die Hosting-Karten (wipConnectShowNowp) kommen nur auf die zweite Wahl — und
	 * unveraendert im expliziten "Nein"-Zweig der Einstiegsfrage.
	 *
	 * TOLERANT FORMULIERT (Tobias 2026-09-11, Problem 2): "kein WordPress gefunden" ist ein
	 * Urteil, das die Messung nicht hergibt — ein Bot-/Schutz-Vorhang (z. B. eine
	 * JS-Schranke, die dem Pruefer nie den api.w.org-Verweis zeigt) sieht fuer uns genauso aus.
	 * Die Zeile sagt deshalb nur, dass die Probe von hier aus nichts Sicheres erkennt, und
	 * fragt nach, statt abzulehnen.
	 */
	function wipConnectShowNoWp( origin ) {
		wipConnectClearResultCards();
		var msg = i18n.connect_no_wp_found || 'I could not tell for sure whether WordPress is behind {url}. If it is WordPress, we just carry on.';
		addBubble( 'assistant', msg.replace( '{url}', origin ) );
		// Tobias 2026-09-11, „Durchkommen ist Pflicht": Auch wenn die Probe von hier aus nichts
		// erkennt (Bot-/Schutz-Vorhang), muss der Host trotzdem zur Uebergabe kommen. Die Option
		// steht SICHTBAR als erster Chip und fuehrt direkt in den Verbinden-Schritt — sie haengt
		// NICHT am Erkennungsergebnis.
		var carryLabel = i18n.connect_carry_on || 'It is WordPress — carry on with this site';
		var fixLabel  = i18n.connect_fix_url || 'Correct the address';
		var needLabel = i18n.connect_need_site || 'I need a site first';
		wipConnectRenderChips( [ carryLabel, fixLabel, needLabel ], function ( label ) {
			if ( label === needLabel ) { wipConnectShowNowp(); }
			else if ( label === fixLabel ) { wipConnectAskUrl(); }
			else { wipConnectShowConnect(); }
		} );
	}

	/**
	 * Schritt 3c (Tobias 2026-09-11): die Seite ist da, aber die nicht-eingeloggte KI kommt
	 * nicht hinein. 401/403 = Passwort/Login, 503 = Wartungs-/Bau-Modus, 404 = falsche Adresse.
	 * Statt „kein WordPress" wird der wahrscheinliche Grund genannt und der naechste Schritt
	 * angeboten: Schutz/Wartung kurz aus, dann erneut pruefen — oder die Adresse korrigieren.
	 *
	 * @param {string} state    'protected' | 'maintenance' | 'notfound'
	 * @param {string} origin   Anzeige/Adresse des Hosts (scheme+host).
	 * @param {string} [target] Der reduzierte Pruef-Target inkl. Unterordner
	 *                          (wipSanitizeInputForProbe). Er muss den Recheck ueberleben:
	 *                          sonst prueft „nochmal pruefen" die pfadlose Wurzel und findet
	 *                          eine Installation unter `/myblog` nicht mehr (Prueferbefund
	 *                          2026-09-11).
	 */
	function wipConnectShowProblem( state, origin, target ) {
		wipConnectClearResultCards();
		var msg = i18n.target_no_wp || 'I could not tell for sure from here that it is WordPress. If it is WordPress, we just carry on.';
		if ( 'protected' === state ) { msg = i18n.target_protected || msg; }
		else if ( 'maintenance' === state ) { msg = i18n.target_maintenance || msg; }
		else if ( 'notfound' === state ) { msg = i18n.target_notfound || msg; }
		addBubble( 'assistant', msg );
		var fix = i18n.connect_fix_url || 'Correct the address';
		// Der Recheck schickt denselben Target (mit Pfad) erneut — nicht die pfadlose Wurzel.
		var probe = target || origin;
		var carry = i18n.connect_carry_on || 'It is WordPress — carry on with this site';
		if ( 'notfound' === state ) {
			// 404 heisst: unter DIESER Adresse ist nichts. Eine zweite Probe ohne Aenderung
			// liefert wieder 404 — also nicht erneut pruefen, sondern Adresse korrigieren.
			// „Durchkommen ist Pflicht": auch hier muss der Host weiterkommen, denn ein
			// WAF/Bot-Vorhang beantwortet Nicht-Browser-Requests mit 404, obwohl die Seite
			// steht. Deshalb der Carry-Chip auch hier (neben „Adresse korrigieren").
			wipConnectRenderChips( [ carry, fix ], function ( label ) {
				if ( label === fix ) { wipConnectAskUrl(); }
				else { wipConnectShowConnect(); }
			} );
			return;
		}
		// Schutz/Wartung: kurz entsperren, dann erneut pruefen — oder die Adresse korrigieren.
		// Tobias 2026-09-11, „Durchkommen ist Pflicht": ein Bot-/Schutz-Vorhang darf den Host
		// nicht aufhalten. Zusaetzlich fuehrt der mittlere Chip OHNE Erkennung direkt in den
		// Verbinden-Schritt (Uebergabe) — er haengt nicht am Pruefergebnis.
		var recheck = i18n.connect_recheck_btn || 'Done — check again';
		wipConnectRenderChips( [ recheck, carry, fix ], function ( label ) {
			if ( label === fix ) { wipConnectAskUrl(); }
			else if ( label === carry ) { wipConnectShowConnect(); }
			// `true` = frisch messen: der Host hat gerade freigegeben (Tobias 2026-09-11).
			else { wipConnectProbe( probe, origin, true ); }
		} );
	}

	/** Schritt 3 (Ja): Adresse erfragen — Inline-Eingabe im Chat. */
	function wipConnectAskUrl() {
		// Nie zwei Eingabefelder nebeneinander: eine erneute Frage raeumt die alte Karte weg.
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-connect-url' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
		addBubble( 'assistant', i18n.connect_ask_url || 'Trage die Adresse deiner WordPress-Seite ein (z. B. example.com):' );
		var card = document.createElement( 'div' );
		card.className = 'wip-connect-url';
		var input = document.createElement( 'input' );
		input.type = 'text';
		input.placeholder = i18n.handoff_domain_ph || 'example.com';
		input.setAttribute( 'aria-label', i18n.handoff_domain_label || 'Your WordPress address' );
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'wip-opt-btn wip-opt-btn--primary';
		btn.textContent = i18n.connect_check_btn || 'Prüfen';
		card.appendChild( input );
		card.appendChild( btn );
		wipChatInsert( card );
		chatLog.scrollTop = chatLog.scrollHeight;

		function go() {
			var display = wipSanitizeDomainToOrigin( input.value );
			if ( ! display ) {
				addBubble( 'assistant', i18n.target_unusable || i18n.handoff_domain_needed || 'Das ist noch keine Adresse — so etwas wie example.com.' );
				input.focus();
				return;
			}
			// Dem Server den bereinigten PFAD mitgeben (Unterordner-Suche), anzeigen aber
			// weiter die saubere Adresse (Tobias 2026-09-11). Die rohe Eingabe wird gemerkt:
			// nur sie traegt Marker wie `/wp-login.php`, die der bereinigte Target abschneidet —
			// daraus entsteht der WP-Struktur-Hinweis (wipUrlLooksLikeWp) fuer den no_wp-Fall.
			wipConnectInputRaw = String( input.value || '' ).trim();
			// Der Host hat in wipConnectAskWi "Nein" gesagt (Plugin fehlt): Adresse merken und
			// die Install-Karte direkt zeigen — NICHT probieren. Der Link zielt damit auf SEINE
			// Seite, nicht auf wordpress.org (Tobias 2026-09-12).
			if ( wipConnectWiMissing ) {
				Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-connect-url' ), function ( el ) {
					if ( el.parentNode ) { el.parentNode.removeChild( el ); }
				} );
				wipConnectOpenOrigin = wipSanitizeInputForProbe( input.value );
				wipConnectShowInstall();
				return;
			}
			wipConnectProbe( wipSanitizeInputForProbe( input.value ), display );
		}
		btn.addEventListener( 'click', go );
		input.addEventListener( 'keydown', function ( e ) { if ( 'Enter' === e.key ) { go(); } } );
		input.focus();
	}

	/**
	 * Server prueft die Adresse (wi_prompter_target_state) — die Antwort steuert den Schritt.
	 *
	 * @param {string} target  Was der Server prueft: scheme+host, plus bereinigter Unterordner-
	 *                          Hinweis (wipSanitizeInputForProbe), damit eine Installation in
	 *                          einem Unterordner gefunden wird (Tobias 2026-09-11).
	 * @param {string} display Was der Host als seine Adresse sieht (scheme+host), und der
	 *                          Rueckfall, falls der Server nichts Belegtes nennt. Fehlt er
	 *                          (aeltere Aufrufer), ist er gleich `target`.
	 * @param {boolean} fresh  true NUR beim ausdruecklichen „nochmal pruefen"-Chip: dann soll der
	 *                          Server frisch messen statt den zehn Minuten alten Befund zu lesen.
	 *                          Die Erst-Probe (getippte Adresse) sendet es nicht (Tobias 2026-09-11).
	 */
	function wipConnectProbe( target, display, fresh ) {
		display = display || target;
		addBubble( 'user', display );
		// Der Rueckfall ist der PFAD-BEWUSSTE Wert (`target`), NICHT `display` (nur Schema+Host):
		// bei `https://…/wp/` muss der Uebergabe-Link `…/wp/wp-admin/…` lauten. `display` bleibt
		// ausschliesslich der sichtbare Text und der allerletzte Rueckfall (Tobias 2026-09-11).
		// PRUEFER 2: der getippte Name ist der Rueckfall, SOBALD geprueft wird — sonst haette
		// ein Fehlschlag im .catch einen leeren origin und der Verbinden-Knopf waere ein stilles
		// No-op. Der kanonische Name (www-Fix) setzt ihn bei Erfolg um.
		wipConnectOpenOrigin = target || display;
		// Der WP-Struktur-Hinweis (no_wp) liest die rohe Eingabe: sie traegt Marker wie
		// `/wp-login.php`, die `target` abschneidet (Tobias 2026-09-11).
		var looksWp = wipUrlLooksLikeWp( wipConnectInputRaw ) || wipUrlLooksLikeWp( target );
		// Die Eingabe hat ihren Zweck erfuellt — das Ergebnis ersetzt die Eingabekarte.
		Array.prototype.forEach.call( chatLog.querySelectorAll( '.wip-connect-url' ), function ( el ) {
			if ( el.parentNode ) { el.parentNode.removeChild( el ); }
		} );
		wipShowThinking( i18n.connect_checking || '' );
		var payload = new URLSearchParams();
		payload.append( 'action', 'wi_prompter_target_state' );
		payload.append( 'nonce', nonce );
		payload.append( 'target', target );
		// `fresh=1` nur beim ausdruecklichen Recheck — der Server misst dann neu, statt den
		// gemerkten Befund von vorhin zurueckzugeben (sonst bliebe „geschuetzt"/„Wartung" stehen,
		// obwohl der Host gerade freigegeben hat; Tobias 2026-09-11).
		if ( fresh ) { payload.append( 'fresh', '1' ); }
		fetch( ajaxUrl, {
			method: 'POST',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: payload.toString()
		} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
			wipHideThinking();
			var st = ( data && data.success && data.data ) ? ( data.data.state || '' ) : '';
			// Kanonischer Name (www-Fix, 13.08.): geoeffnet wird, worunter der Server antwortet.
			// ACHTUNG: der Rueckfall ist `target` (pfad-bewusst), NICHT `display` (nur
			// Schema+Host) — sonst faellt der Unterordner `/wp` wieder aus dem Link heraus
			// (Tobias 2026-09-11).
			var canon = ( data && data.data && data.data.origin ) ? String( data.data.origin ) : '';
			wipConnectOpenOrigin = canon || target || display;
			// PRUEFER 1: antwortet der Server unter einem FREMDEN Namen, wird das nicht still
			// verschwiegen — dieselbe Warnung wie die alte Weiche (wipTargetCanonicalNote).
			var oState = ( data && data.data && data.data.origin_state ) ? String( data.data.origin_state ) : '';
			var oOther = ( data && data.data && data.data.origin_other ) ? String( data.data.origin_other ) : '';
			if ( 'foreign' === oState && oOther && i18n.target_foreign ) {
				addBubble( 'assistant', i18n.target_foreign.replace( '{other}', oOther ).replace( '{url}', display ) );
			}
			if ( 'ok_wp' === st ) { wipConnectShowInstall(); return; }
			// Kein WordPress gefunden. Traegt die getippte Adresse aber selbst einen WP-Pfad
			// (`/wp`, `/wp-admin` …), ist das keine belegte Aussage — wahrscheinlich nur eine
			// Bot-/WAF-Schranke oder Wartung. Dann denselben toleranten Weg wie bei
			// ''/`unreach` nehmen: Verbinden anbieten, mit Adresse inkl. Unterordner
			// (`wipConnectOpenOrigin`), statt die "kein WordPress"-Karten zu zeigen
			// (Tobias 2026-09-11).
			if ( 'no_wp' === st ) {
				if ( looksWp ) { wipConnectShowConnect(); return; }
				// Sonst: nicht sofort die Hosting-Karten, sondern erst fragen (Tobias
				// 2026-09-11) — viele haben eine Seite, nur liegt das WordPress woanders.
				wipConnectShowNoWp( display );
				return;
			}
			// Geschützt / Wartungsmodus / 404: den wahrscheinlichen Grund nennen statt „kein
			// WordPress" (Tobias 2026-09-11).
			if ( 'protected' === st || 'maintenance' === st || 'notfound' === st ) {
				wipConnectShowProblem( st, display, target );
				return;
			}
			// ok_wi, unusable, unreach, '' -> toleranter Fall: trotzdem verbinden anbieten.
			wipConnectShowConnect();
		} ).catch( function () {
			wipHideThinking();
			wipConnectShowConnect();
		} );
	}

	/** Schritt 4a: WordPress da, WebinarIgnition fehlt -> Install-Dialog-Karte. */
	function wipConnectShowInstall() {
		wipConnectClearResultCards();
		var origin = wipConnectOpenOrigin;
		addBubble( 'assistant', ( i18n.stage_install_title || '' ) + '\n\n' + ( i18n.stage_install_body || '' ) );
		wipConnectRenderCard( {
			name: i18n.stage_wi_dialog_name || 'WebinarIgnition — free',
			desc: i18n.stage_wi_dialog_desc || '',
			label: i18n.stage_wi_dialog_btn || 'Download / activate WebinarIgnition',
			onClick: function () {
				if ( origin ) {
					// Die Ziel-URL ist die SEITE DES GASTGEBERS, nicht wordpress.org: der
					// Plugin-Installations-Dialog der eigenen Seite oeffnet direkt die Info zu
					// webinar-ignition — der Host installiert dort mit einem Klick
					// (Tobias 2026-09-12).
					window.open( origin + '/wp-admin/plugin-install.php?tab=plugin-information&plugin=webinar-ignition&TB_iframe=true&width=772&height=558', '_blank', 'noopener' );
				}
				addBubble( 'assistant', i18n.stage_install_after || i18n.stage_install_note || '' );
			}
		} );
		// DER PLUGIN-LINK VON WP.ORG (Tobias 2026-12-03, Phase 8): die Karte oeffnet den
		// Installationsdialog der EIGENEN Seite. Wer im Verzeichnis nachlesen will, bekommt
		// hier den direkten, sichtbaren Link. Kein neuer Satz: die Adresse selbst, in jeder
		// Sprache gleich.
		var wporgRow = document.createElement( 'p' );
		wporgRow.className = 'wip-connect-wporg';
		var wporgLink = document.createElement( 'a' );
		wporgLink.id = 'wip_wporg_link';
		wporgLink.href = 'https://wordpress.org/plugins/webinar-ignition/';
		wporgLink.target = '_blank';
		wporgLink.rel = 'noopener noreferrer';
		wporgLink.textContent = 'wordpress.org/plugins/webinar-ignition';
		wporgRow.appendChild( wporgLink );
		wipChatInsert( wporgRow );
		// Fertig installiert -> dieselbe Adresse erneut pruefen (kein neues Tippen).
		// `true` = frisch messen: sonst saehe der Host den gemerkten Befund „ohne WebinarIgnition",
		// obwohl er das Plugin gerade aktiviert hat (Tobias 2026-09-11).
		// CARRY-CHIP (Prüferbefund 2026-09-11): Ein falsches `ok_wp` — etwa weil eine fremde
		// WordPress-Seite nur ein `/wp-content/`-Bild eingebettet trug — hielte den Host sonst in
		// einer Schleife aus Installieren und erneut Prüfen fest. „Durchkommen ist Pflicht":
		// deshalb auch hier der Weg direkt in die Übergabe, ohne neues Prüfergebnis.
		var carryInstall = i18n.connect_carry_on || 'It is WordPress — carry on with this site';
		wipConnectRenderChips( [ i18n.connect_recheck_btn || 'Fertig — nochmal prüfen', carryInstall ], function ( label ) {
			if ( label === carryInstall ) { wipConnectShowConnect(); return; }
			if ( origin ) { wipConnectProbe( origin, origin, true ); }
			else { wipConnectAskUrl(); }
		} );
	}

	/** Schritt 4b: alles da -> Verbinden (Uebergabe-Trigger). */
	function wipConnectShowConnect() {
		wipConnectClearResultCards();
		var origin = wipConnectOpenOrigin;
		// Der erreichte Verbinden-Schritt reist in der Sitzung mit (Tobias 2026-09-13): so ist
		// der Knopf nach einem Neuladen wieder da, ohne dass die Antworten in die Fakten gehen.
		wipConnectReady = true;
		// JETZT IST DIE UEBERGABE GEMACHT (Tobias 2026-12-01, Block 2b): die Adresse ist geprueft,
		// der Uebergabe-Link steht bereit. Erst hier meldet die Seite `handoff_shown` und schliesst
		// die Sektion zur Zeile — nicht schon bei der Antwort auf die Frage, sonst stuende
		// „Uebertragen · fertig" ueber den Fragen nach der Adresse.
		if ( window.WIFlow && window.WIFlow.signal ) {
			window.WIFlow.signal( 'handoff_shown', facts );
		}
		wipHandoffSectionDone();
		addBubble( 'assistant', ( i18n.stage_connect_title || '' ) + '\n\n' + ( i18n.stage_connect_body || '' ) );
		var card = wipConnectRenderCard( {
			desc: i18n.stage_connect_note || '',
			label: i18n.handoff_open_btn || 'Open in my WordPress',
			onClick: function () {
				wipConnectDoHandoff( origin, card );
			}
		} );
		wipSaveSession();
	}

	/** Einmal-Schluessel holen + Uebergabe-Link oeffnen (wie der fruehere handoffOpenBtn). */
	function wipConnectDoHandoff( origin, card ) {
		if ( ! origin ) { return; }
		var btn = card ? card.querySelector( '.wip-install-dialog-btn' ) : null;
		if ( btn ) {
			btn.disabled = true;
			btn.textContent = i18n.handoff_preparing || 'Preparing the handover …';
		}
		wipHandoffMintKey( function ( data ) {
			if ( btn ) {
				btn.disabled = false;
				btn.textContent = i18n.handoff_open_btn || 'Open in my WordPress';
			}
			if ( ! data ) {
				addBubble( 'assistant', i18n.handoff_failed || 'The handover could not be prepared just now. Please try again in a moment.' );
				return;
			}
			wipHandoffOpened = true;
			window.open( wipHandoffTargetUrl( origin, data ), '_blank', 'noopener' );
			// Befund 1 (Tobias 2026-08-05): erst jetzt fragen — vorher gibt es nichts zu sehen.
			// Jeder neue Link setzt die Checkliste zurueck: ein zweiter Anlauf beginnt wieder
			// bei Schritt 1 (wipHandoffAskShown wird dort geloescht).
			wipChecklistReset();
			wipHandoffAskArrived( origin, data && data.key ? data.key : '' );
		} );
	}

	var emailSendBtn = document.getElementById( 'wip_email_send' );
	if ( emailSendBtn ) {
		emailSendBtn.addEventListener( 'click', function () {
			var emailEl = document.getElementById( 'wip_email' );
			var email = emailEl ? emailEl.value.trim() : '';
			var statusEl = document.getElementById( 'wip_email_status' );
			if ( ! email || email.indexOf( '@' ) === -1 ) {
				if ( statusEl ) { statusEl.textContent = i18n.need_email; }
				return;
			}
			emailSendBtn.disabled = true;
			// EINLADUNGSTEXTE-DURCHGANG (2026-07-31): same shared-banner fix as wip_generate_btn
			// above — a stale "No connection" from an earlier failed chat turn must not keep
			// sitting on screen once this button succeeds.
			setError( '' );
			if ( statusEl ) { statusEl.textContent = i18n.wait_msg; }

			var payload = new URLSearchParams();
			payload.append( 'action', 'wi_prompter_email' );
			payload.append( 'nonce', nonce );
			payload.append( 'email', email );
			payload.append( 'content', lastContent );
			// ALLE gewaehlten Kanaltexte (Tobias 2026-09-11): content bleibt als Rueckfall fuer
			// aeltere Server, texts traegt die ganze Liste [{type,content}, …] mit Beschriftung.
			payload.append( 'texts', JSON.stringify( wipEmailTexts() ) );
			// Der Weg zurueck, wenn (noch) keine Ziel-URL da ist: genau diese Seite MIT Query
			// (B2, Prueferbefund 2026-09-12): auf Plain-Permalinks (`/?page_id=N`) zeigte
			// origin+pathname nur auf die Startseite. Ohne Hash — der Server verwirft ihn.
			// Der Server prueft die Herkunft (Schema/Host/Port), bevor er den Link in die Mail setzt.
			payload.append( 'page_url', window.location.origin + window.location.pathname + window.location.search );
			payload.append( 'type', typeInput.value );
			payload.append( 'facts', JSON.stringify( facts ) );
			payload.append( 'language', wipContentLanguage() );
			payload.append( 'learn_consent', ( consentBox && consentBox.checked ) ? '1' : '0' );
			wipAppendTestMarker( payload );
			// Zweite, getrennte Zustimmung (Tobias 2026-07-30) — eigenes Haekchen am E-Mail-Feld,
			// unabhaengig vom oberen Mitlese-Consent; siehe wip-email-consent-label im Markup und
			// wi_prompter_ajax_email() im PHP.
			var emailConsentBox = document.getElementById( 'wip_email_consent' );
			payload.append( 'email_consent', ( emailConsentBox && emailConsentBox.checked ) ? '1' : '0' );

			fetch( ajaxUrl, {
				method: 'POST',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: payload.toString()
			} ).then( function ( r ) { return r.json(); } ).then( function ( data ) {
				emailSendBtn.disabled = false;
				if ( statusEl ) { statusEl.textContent = ( data && data.success ) ? i18n.mail_sent_ok : i18n.mail_sent_fail; }
				if ( data && data.success ) {
					// GESENDET STATT ZWEITER KNOPF (Tobias 2026-11-28): der Knopf hat seine
					// Aufgabe erledigt und verschwindet; die Fortsetzung darunter bleibt stehen.
					emailSendBtn.style.display = 'none';
					funnelStage = 'emailed';
					// P-84-2: bisher erfuhr die KI nie, dass die Mail raus ist — sie forderte den Host
					// danach noch zweimal auf, seine Adresse einzutragen (belegt, Sitzung
					// 6a8f224fcae9cf94). Derselbe Weg wie bei wipHandleLocalOnlyOption(): das Ereignis
					// gehoert in den Verlauf, aus dem die naechste Antwort gebildet wird
					// (payload 'history' = wipHistoryForRequest(), also das Fenster der letzten zehn
					// Eintraege plus der erste ausfuehrliche Beitrag des Gastgebers).
					// Nur die Assistenten-Zeile, KEINE erfundene Nutzer-Aeusserung — dieselbe
					// Zurueckhaltung wie dort: nie etwas behaupten, das die KI noch nicht weiss.
					history.push( { role: 'assistant', content: i18n.mail_sent_ok || 'The email is on its way to you.' } );
					// DIE MAIL SCHLIESST DIE TEXT-SEKTION (Tobias 2026-11-29, Variante A): sie
					// meldet nicht mehr dem Fluss-Schritt `uebertragen` (der fruehere Name
					// `handoff_shown` war falsch geworden), sondern schliesst die Sektion —
					// Zeile statt Block, und danach erst Gold und die drei Fragen.
					wipTextSectionClose();
					wipSaveSession();
				}
			} ).catch( function () {
				emailSendBtn.disabled = false;
				if ( statusEl ) { statusEl.textContent = i18n.connection_error; }
			} );
		} );
	}

	// OHNE MAIL WEITER (Tobias 2026-11-29, Variante A): die Mail ist freiwillig. Dieser Knopf
	// schliesst die Text-Sektion genauso wie ein erfolgreicher Versand, nur ohne Versand.
	var wipEmailSkipBtn = document.getElementById( 'wip_email_skip' );
	if ( wipEmailSkipBtn ) {
		wipEmailSkipBtn.addEventListener( 'click', function () {
			wipTextSectionClose();
		} );
	}

	// DIE ADRESSE WIRD SOFORT GEMERKT (Tobias 2026-11-28): tippt der Host seine Adresse und
	// laedt dann neu, steht sie wieder da — auch ohne Versand. Dasselbe fuer das Haekchen.
	var wipEmailInput = document.getElementById( 'wip_email' );
	if ( wipEmailInput ) {
		wipEmailInput.addEventListener( 'input', function () { wipSaveSession(); } );
		wipEmailInput.addEventListener( 'change', function () { wipSaveSession(); } );
	}
	var wipEmailConsentInput = document.getElementById( 'wip_email_consent' );
	if ( wipEmailConsentInput ) {
		wipEmailConsentInput.addEventListener( 'change', function () { wipSaveSession(); } );
	}

	// =========================================================================================
	// P5 v4.0 (Tobias 2026-08-04) — DER ABBRUCH-HINWEIS.
	//
	// "Der Teilnehmer gewinnt nur, wenn er abschliesst." Gemessen: 9 von 17 Gespraechen hoeren
	// vor dem Ergebnis auf. Ein Abbrecher ist kein halber Erfolg, sondern keiner.
	//
	// Beim Verlassen zeigt sich eine Karte mit drei Dingen: was er schon hat (Thema, Ziel, Titel
	// BEIM NAMEN), was noch fehlt, und ein Knopf zum Weitermachen. Kein Formular.
	//
	// Der Hinweis SCHWEIGT in fuenf Faellen — und die Liste ist wichtiger als der Hinweis selbst,
	// denn einer, der zu oft kommt, ist schlimmer als gar keiner:
	//   1. Ein Dateidialog ist offen oder gerade zu (wipFileDialogBusy, siehe Bueroklammer oben).
	//      Tobias' eigene Ausnahme, und die einzige, die ueber Nutzen oder Aerger entscheidet.
	//   2. Er ist fertig: Gold erreicht UND weitergegangen (der Uebergabe-Block ist offen).
	//   3. Er hat noch nichts gesagt — ein leeres Gespraech ist kein Verlust.
	//   4. Es gibt nichts zu zeigen — ohne Thema, Ziel oder Titel waere die Karte eine leere
	//      Drohung statt eines Belegs.
	//   5. Er hat sie in dieser Sitzung schon einmal weggeklickt. Hoechstens EINMAL, und das
	//      ueberlebt auch ein Neuladen (im Schnappschuss, siehe wipSaveSession()) — sonst
	//      bettelt sie beim naechsten Laden erneut.
	//
	// Bewusst KEIN beforeunload-Rueckgabewert: der wuerde nur den nackten Browser-Dialog zeigen,
	// bei JEDEM Neuladen, ohne ein einziges Wort davon, was auf dem Spiel steht.
	// =========================================================================================
	var leaveWrap = document.getElementById( 'wip_leave' );
	var leaveList = document.getElementById( 'wip_leave_list' );
	var leaveLose = document.getElementById( 'wip_leave_lose' );
	var wipLeaveShown = false;
	var wipHiddenAt = 0;
	// MOBILE-INAKTIVITAET (Tobias 2026-09-09) — Zustand der Inaktivitaets-Uhr. Die Funktionen
	// (wipIdleStart/wipIdleTick/wipIdleReset/...) stehen weiter unten bei der Verlass-Karte;
	// hier liegt nur der Zustand, den alle Stellen derselben IIFE teilen.
	var wipIdleLastActivity = 0;   // Zeitstempel der letzten echten Aktivitaet
	var wipIdleTimer = null;       // setInterval-Handle der Uhr
	var wipIdleArmed = false;      // Interaktions-Listener/Observer schon registriert?
	// EXIT-FEEDBACK (2026-09-09): die Elemente der zweiten Karten-Zone. Bewusst einzelne
	// Variablen statt einer Abfrage im Moment — der Send-Zustand haengt an Chips UND Kommentar
	// und wird von mehreren Stellen neu bewertet. wipLeaveFbSent ist der Dauer-Zustand NACH
	// erfolgreichem Versand: er sperrt den Knopf fuer den Rest dieser Kartensichtung, damit
	// keine Chip-/Kommentar-Interaktion eine zweite (Dubletten-)Mail ausloesen kann.
	var leaveFbChips = document.getElementById( 'wip_leave_fb_chips' );
	var leaveFbComment = document.getElementById( 'wip_leave_fb_comment' );
	var leaveFbSend = document.getElementById( 'wip_leave_feedback_send' );
	var leaveFbStatus = document.getElementById( 'wip_leave_feedback_status' );
	var wipLeaveFbBusy = false;
	var wipLeaveFbSent = false;

	/**
	 * Den Titel aus dem erzeugten Text lesen.
	 *
	 * Eins zu eins dieselbe Regel wie wi_prompter_handoff_extract_title() im PHP (erste Zeile
	 * mit Inhalt; eine kurze, komplett grossgeschriebene Zeile ist eine Ueberschrift, nicht der
	 * Titel) — es waere schlecht, wenn diese Karte einen anderen Titel nennt als der, der
	 * gleich ins Plugin hinuebergeht. Zusaetzlich fallen hier die Auszeichnungszeichen weg
	 * (** und #), weil das hier gelesen und nicht weiterverarbeitet wird.
	 */
	function wipLeaveExtractTitle( content ) {
		var lines = String( content || '' ).split( /\r\n|\r|\n/ );
		var i;
		for ( i = 0; i < lines.length; i++ ) {
			var line = lines[ i ].replace( /<[^>]*>/g, '' ).replace( /^[#\s>*_-]+/, '' ).replace( /[*_#\s]+$/, '' ).trim();
			if ( ! line ) { continue; }
			if ( line === line.toUpperCase() && line.length <= 40 ) { continue; }
			if ( line.length > 120 ) { line = line.slice( 0, 120 ).replace( /\s+\S*$/, '' ) + ' …'; }
			return line;
		}
		return '';
	}

	/**
	 * Alles, was der Gast schon hat, beim NAMEN (P5 v4.0, erweitert 2026-09-08).
	 *
	 * Frueher standen hier nur Thema, Ziel und Titel. Tobias 2026-09-08: die Karte soll
	 * spueren lassen, wie viel schon da ist — also liest sie jetzt dieselben Zeilen wie die
	 * rechte Leiste "Das hab ich mir notiert": jede gefuellte Tatsache, mit genau der
	 * Beschriftung und dem Wert, die der Gast gerade dort sieht. Quelle ist das DOM der
	 * Fakten-Leiste, nicht ein zweites Abbild der Fakten — so kann die Karte nie etwas
	 * anderes behaupten als die Seite selbst (kein Drift zwischen Leiste und Karte).
	 */
	function wipLeaveRows() {
		var rows = [];
		var hostRows = document.querySelectorAll( '#wip_facts_body .wip-fact-row.is-set' );
		var i;
		for ( i = 0; i < hostRows.length; i++ ) {
			var row = hostRows[ i ];
			var labelEl = row.querySelector( '.wip-fact-key [data-i18n]' );
			var valEl = row.querySelector( '.wip-fact-val' );
			var label = labelEl ? labelEl.textContent.replace( /\s+/g, ' ' ).trim() : '';
			var val = valEl ? valEl.textContent.replace( /\s+/g, ' ' ).trim() : '';
			if ( ! label || ! val || '—' === val ) { continue; }
			if ( val.length > 120 ) { val = val.slice( 0, 120 ).replace( /\s+\S*$/, '' ) + ' …'; }
			rows.push( { key: label, val: val } );
		}
		// Fallback, falls die Fakten-Leiste ausnahmsweise nicht im DOM steht: der bisherige
		// Mindest-Satz aus Thema und Ziel.
		if ( ! rows.length ) {
			var topicKey = ( roleInput && 'own' !== roleInput.value )
				? ( i18n.fact_topic_customer || 'Topic' )
				: ( i18n.fact_topic || 'Topic' );
			if ( facts.topic ) { rows.push( { key: topicKey, val: facts.topic } ); }
			if ( facts.goal ) { rows.push( { key: i18n.fact_goal || 'Goal', val: facts.goal } ); }
		}
		var title = wipLeaveExtractTitle( lastContent );
		if ( title ) { rows.push( { key: i18n.leave_label_title || 'Title', val: title } ); }
		return rows;
	}

	function wipLeaveClose() {
		if ( ! leaveWrap ) { return; }
		leaveWrap.classList.remove( 'is-open' );
		leaveWrap.setAttribute( 'aria-hidden', 'true' );
		// Wer die Karte schliesst (Stay, X, "Leave anyway", Hintergrund-Klick, Escape), hat
		// entschieden — die Inaktivitaets-Uhr stoppt hier genauso wie beim Zeigen selbst.
		wipIdleStop();
	}

	// =========================================================================================
	// EXIT-FEEDBACK (2026-09-09) — die Feedback-Zone der Verlass-Karte.
	//
	// Sie fragt beim Verlassen nach dem Grund und schickt ihn per Mail an den Betreiber
	// (action=wi_prompter_feedback, wi_prompter_ajax_feedback() im PHP — dasselbe Muster wie
	// wi_prompter_ajax_email: gleiche Nonce, gleicher Rate-Limit-Topf 'mail', kein Turnstile-,
	// kein Consent-Hard-Stop).
	//
	// Bewusst KEIN Auto-Leave und KEIN Auto-Close nach dem Senden: der Besucher entscheidet
	// selbst, ob er "Keep going" nimmt, "Leave anyway" klickt oder die Karte schliesst. Und
	// bewusst wird nirgends gespeichert, dass er gehen wollte — der Grund existiert nur in der
	// einen Mail. Die 1x-pro-Sitzung-Regel der Karte bleibt unveraendert.
	// =========================================================================================
	function wipLeaveFbSelectedReasons() {
		var out = [];
		if ( ! leaveFbChips ) { return out; }
		leaveFbChips.querySelectorAll( '.wip-leave-fb-chip' ).forEach( function ( btn ) {
			if ( 'true' === btn.getAttribute( 'aria-pressed' ) ) {
				var reason = btn.getAttribute( 'data-reason' ) || '';
				if ( reason ) { out.push( reason ); }
			}
		} );
		return out;
	}

	function wipLeaveFbCanSend() {
		if ( leaveFbComment && leaveFbComment.value.replace( /\s+/g, '' ).length > 0 ) { return true; }
		return wipLeaveFbSelectedReasons().length > 0;
	}

	function wipLeaveFbSyncSend() {
		// Nach erfolgreichem Versand (wipLeaveFbSent) aktiviert hier nichts den Knopf wieder:
		// kein Chip-Toggle, keine Texteingabe — die zweite Mail waere eine Dublette.
		if ( leaveFbSend && ! wipLeaveFbBusy && ! wipLeaveFbSent ) { leaveFbSend.disabled = ! wipLeaveFbCanSend(); }
	}

	function wipLeaveFbReset() {
		wipLeaveFbBusy = false;
		wipLeaveFbSent = false;
		if ( leaveFbChips ) {
			leaveFbChips.querySelectorAll( '.wip-leave-fb-chip' ).forEach( function ( btn ) {
				btn.setAttribute( 'aria-pressed', 'false' );
			} );
		}
		if ( leaveFbComment ) { leaveFbComment.value = ''; }
		if ( leaveFbStatus ) {
			leaveFbStatus.textContent = '';
			leaveFbStatus.classList.remove( 'is-error' );
		}
		wipLeaveFbSyncSend();
	}

	function wipLeaveFbStatusText( key, isError ) {
		if ( ! leaveFbStatus ) { return; }
		leaveFbStatus.textContent = i18n[ key ] || '';
		leaveFbStatus.classList.toggle( 'is-error', !! isError );
	}

	// Die Gespraechsabschrift fuer die Mail: jede Rolle als eigene Zeile, Rollennamen aus der
	// i18n-Quelle (leave_fb_role_user / leave_fb_role_ai), damit die Abschrift in der Sprache
	// steht, die der Besucher gerade sieht (Fallback englisch). WIP_HISTORY_KEEP gilt bewusst
	// NICHT hier — die Mail darf das GESAMTE Gespraech tragen, nur die Laenge ist gedeckelt
	// (60000 Zeichen, das Ende der Kappung wird mit "…" markiert).
	function wipLeaveFbTranscript() {
		var roleUser = i18n.leave_fb_role_user || 'You';
		var roleAi = i18n.leave_fb_role_ai || 'Assistant';
		var max = 60000;
		var out = '';
		var i;
		for ( i = 0; i < history.length; i++ ) {
			var entry = history[ i ] || {};
			var name = 'assistant' === entry.role ? roleAi : roleUser;
			var line = name + ': ' + String( entry.content || '' ).replace( /\s+$/g, '' );
			if ( out.length + line.length + 1 > max ) {
				out += ( out && '\n' !== out.charAt( out.length - 1 ) ? '\n' : '' ) + '…';
				break;
			}
			out += line + '\n';
		}
		return out;
	}

	function wipLeaveFbSend() {
		if ( ! leaveFbSend || wipLeaveFbBusy || wipLeaveFbSent ) { return; }
		var reasons = wipLeaveFbSelectedReasons();
		var comment = leaveFbComment ? leaveFbComment.value.replace( /\s+$/g, '' ) : '';
		if ( ! reasons.length && ! comment ) { return; }
		wipLeaveFbBusy = true;
		leaveFbSend.disabled = true;
		wipLeaveFbStatusText( 'leave_fb_sending', false );

		var fd = new FormData();
		fd.append( 'action', 'wi_prompter_feedback' );
		fd.append( 'nonce', nonce );
		reasons.forEach( function ( reason ) { fd.append( 'reasons[]', reason ); } );
		fd.append( 'comment', comment );
		fd.append( 'transcript', wipLeaveFbTranscript() );

		fetch( ajaxUrl, { method: 'POST', body: fd } )
			.then( function ( r ) { return r.json().catch( function () { return null; } ); } )
			.then( function ( data ) {
				wipLeaveFbBusy = false;
				if ( data && data.success ) {
					// Bleibt deaktiviert — und zwar dauerhaft: wipLeaveFbSent sperrt den Knopf
					// jetzt fuer den Rest dieser Kartensichtung. Die Mail ist raus, ein zweites
					// Mal ergibt keinen Sinn, und weder Chip-Toggle noch Texteingabe
					// (wipLeaveFbSyncSend) koennen ihn wieder aktivieren.
					wipLeaveFbSent = true;
					wipLeaveFbStatusText( 'leave_fb_sent_ok', false );
					leaveFbSend.disabled = true;
					return;
				}
				wipLeaveFbStatusText( 'leave_fb_fail', true );
				leaveFbSend.disabled = false;
			} )
			.catch( function () {
				wipLeaveFbBusy = false;
				wipLeaveFbStatusText( 'leave_fb_fail', true );
				leaveFbSend.disabled = false;
			} );
	}

	function wipLeaveMaybeShow() {
		if ( ! leaveWrap || wipLeaveShown ) { return; }
		if ( wipFileDialogBusy() ) { return; }
		if ( wipGoldFired && wipHandoffOpened ) { return; }
		if ( ! history.length ) { return; }
		var rows = wipLeaveRows();
		if ( ! rows.length ) { return; }

		if ( leaveList ) {
			leaveList.innerHTML = '';
			rows.forEach( function ( row ) {
				var li = document.createElement( 'li' );
				var b = document.createElement( 'b' );
				b.textContent = row.key;
				li.appendChild( b );
				li.appendChild( document.createTextNode( row.val ) );
				leaveList.appendChild( li );
			} );
		}
		if ( leaveLose ) {
			// Zwei Saetze, weil nur so beide wahr sind: die Sitzung liegt sieben Tage in DIESEM
			// Browser (E-029). "Alles weg" waere gelogen — und ein Hinweis, der beim ersten
			// Nachpruefen als Uebertreibung auffliegt, kostet mehr Vertrauen als er einbringt.
			leaveLose.textContent = lastContent
				? ( i18n.leave_lose_text || '' )
				: ( i18n.leave_lose_notext || '' );
		}

		// Frische Feedback-Zone: Karte erscheint hoechstens einmal je Sitzung, also reicht der
		// Reset hier (statt bei jedem Schliessen) — wer die Karte sieht, startet leer.
		wipLeaveFbReset();

		wipLeaveShown = true;
		leaveWrap.classList.add( 'is-open' );
		leaveWrap.setAttribute( 'aria-hidden', 'false' );
		// Karte ist jetzt draussen (max. 1x je Sitzung): die Inaktivitaets-Uhr hat ihr Ziel
		// erreicht und stoppt — sie soll nicht im Hintergrund weiterlaufen.
		wipIdleStop();
		var stayBtn = document.getElementById( 'wip_leave_stay' );
		if ( stayBtn ) { stayBtn.focus( { preventScroll: true } ); }
	}

	// =========================================================================================
	// MOBILE-INAKTIVITAET (Tobias 2026-09-09) — "der Besucher wird still".
	//
	// Auf dem Handy gibt es keinen Mauszeiger, der nach oben aus dem Fenster faehrt. Wer dort
	// weggehen will, wird einfach still: legt das Geraet weg, schaut weg, bleibt sitzen. Fuer
	// genau dieses Stillwerden zaehlt hier eine Uhr: Tippt, scrollt oder schreibt der Besucher
	// ~60 Sekunden nichts, erscheint dieselbe Verlass-Karte einmal sanft. Alle bestehenden
	// Hueten (schon gezeigt, Dateidialog offen, fertig + Handoff, leeres Gespraech, nichts zu
	// zeigen) prueft wipLeaveMaybeShow() — diese Uhr ruft sie nur auf.
	//
	// KRITISCH (Tobias): Waehrend der Besucher auf eine gerade generierte Antwort wartet,
	// laeuft die Uhr NICHT. Die Wartezeile #wip_thinking steckt dann im Chatlog, und jeder
	// Tick ueberspringt sich, solange sie steht. Gezaehlt wird erst NACH Abschluss der
	// Generierung: sobald #wip_thinking wieder aus dem DOM verschwindet (wipHideThinking() und
	// jeder Fehler-/Abbruch-Pfad landen dort), setzt ein MutationObserver auf dem Chatlog die
	// Uhr auf null — die frisch beantwortete Runde beginnt also erst nach dem letzten
	// generierten Wort. Ein Senden selbst resettet die Uhr NICHT (das Signal ist das
	// Verschwinden der Wartezeile, nicht der Abschick-Klick).
	//
	// Nur auf Touch-Geraeten (kein Hover): (hover:none) per matchMedia oder ein
	// ontouchstart-Hinweis. Der Desktop-Maus-Exit oben bleibt unveraendert — beide Trigger
	// koexistieren, auf einem Geraet greift nur, was sein Eingabegerät kann.
	// =========================================================================================
	function wipIdleIsTouch() {
		return !! ( ( window.matchMedia && window.matchMedia( '(hover: none)' ).matches )
			|| ( 'ontouchstart' in window ) );
	}

	function wipIdleReset() {
		wipIdleLastActivity = Date.now();
	}

	function wipIdleStop() {
		if ( wipIdleTimer ) { window.clearInterval( wipIdleTimer ); }
		wipIdleTimer = null;
	}

	// Ein Tick alle 5 Sekunden. Der 60-Sekunden-Schwellwert darf dadurch um bis zu 5 Sekunden
	// ueberzogen werden — bei "~60 Sekunden" ist genau das die gewollte Toleranz.
	function wipIdleTick() {
		if ( ! leaveWrap ) { wipIdleStop(); return; }
		// Schon gezeigt (wipLeaveShown, ueberlebt auch ein Neuladen): die Karte kam in dieser
		// Sitzung bereits einmal — die Uhr hat ihre Arbeit getan.
		if ( wipLeaveShown ) { wipIdleStop(); return; }
		// Gerade wird eine Antwort generiert: pausieren. Kein Reset, keine Anzeige — der naechste
		// Tick rechnet mit dem Zeitstempel von VOR der Anfrage weiter. Den stellt wipHideThinking()
		// am Ende der Runde auf null (Chat-Turns ueber #wip_thinking, Erzeugung ueber wipGenerating);
		// erst danach kann die Uhr wieder gegen 60 Sekunden laufen.
		if ( wipGenerating || document.getElementById( 'wip_thinking' ) ) { return; }
		if ( Date.now() - wipIdleLastActivity >= 60000 ) {
			wipLeaveMaybeShow();
			// Gezeigt? Dann ist die Arbeit getan (die Karte kommt max. 1x). NICHT gezeigt —
			// z. B. weil es noch nichts zu sichern gab: die Uhr startet eine frische Runde,
			// damit ein spaeteres Stillwerden mit Inhalt die Karte noch bekommen kann.
			if ( wipLeaveShown ) { wipIdleStop(); }
			else { wipIdleReset(); }
		}
	}

	function wipIdleStart() {
		if ( ! leaveWrap || wipLeaveShown || ! wipIdleIsTouch() ) { return; }
		if ( wipIdleTimer ) { return; }
		wipIdleLastActivity = Date.now();
		wipIdleTimer = window.setInterval( wipIdleTick, 5000 );
		if ( wipIdleArmed ) { return; }
		wipIdleArmed = true;

		// Jede sichtbare Interaktion ist ein Lebenszeichen. scroll passiv + capture, weil das
		// Scroll-Ereignis nicht blubbert — so erreicht auch das Scrollen im Chatlog die Uhr.
		var idleEvents = [ 'pointerdown', 'touchstart', 'keydown', 'input', 'scroll' ];
		idleEvents.forEach( function ( type ) {
			document.addEventListener( type, wipIdleReset, { passive: true, capture: true } );
		} );

		// Ende der Generierung = frischer 60-Sekunden-Takt. Der Observer lauscht auf dem
		// Chatlog und setzt die Uhr auf null, sobald die Wartezeile #wip_thinking entfernt
		// wird — egal auf welchem Pfad (fertige Antwort, Fehler, Abbruch). Tobias' Regel
		// exakt: Gezaehlt wird erst, wenn nichts mehr generiert wird.
		var obs = new MutationObserver( function ( mutations ) {
			var i, j, nodes;
			for ( i = 0; i < mutations.length; i++ ) {
				nodes = mutations[ i ].removedNodes;
				for ( j = 0; j < nodes.length; j++ ) {
					if ( nodes[ j ] && nodes[ j ].nodeType === 1 && nodes[ j ].id === 'wip_thinking' ) {
						wipIdleReset();
						return;
					}
				}
			}
		} );
		obs.observe( chatLog, { childList: true } );
	}

	if ( leaveWrap ) {
		// Gemessen 2026-09-08 (TwentyTwentyFive-Blocktheme, Staging): WordPress Global-Styles
		// begrenzten #wip_leave als Kind des Layout-Containers auf content-size + margin auto —
		// der schwarze Hintergrund deckte nur die Bildschirmmitte ab. An das <body>-Ende gezogen
		// (Konfetti macht es genauso) ist die Karte von keinem Theme-Container und keiner
		// transformierenden Vorfahren-Box mehr abhaengig; die CSS-Sperre oben faengt den Rest.
		if ( leaveWrap.parentNode && leaveWrap.parentNode !== document.body ) {
			document.body.appendChild( leaveWrap );
		}
		var leaveStay = document.getElementById( 'wip_leave_stay' );
		if ( leaveStay ) {
			leaveStay.addEventListener( 'click', function () {
				wipLeaveClose();
				if ( chatInput ) { chatInput.focus( { preventScroll: true } ); }
			} );
		}
		[ 'wip_leave_go', 'wip_leave_x' ].forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el ) { el.addEventListener( 'click', wipLeaveClose ); }
		} );
		leaveWrap.addEventListener( 'click', function ( e ) {
			if ( e.target === leaveWrap ) { wipLeaveClose(); }
		} );
		document.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && leaveWrap.classList.contains( 'is-open' ) ) { wipLeaveClose(); }
		} );

		// EXIT-FEEDBACK — Chip umschalten (mehrere gleichzeitig waehlbar), Kommentar-Eingabe und
		// Send. Delegation auf dem Chips-Container: der Sprachwechsel (applyUiStrings) ersetzt
		// die inneren Texte, nicht die Knöpfe selbst — die Listener bleiben also am Leben.
		if ( leaveFbChips ) {
			leaveFbChips.addEventListener( 'click', function ( e ) {
				var btn = e.target.closest ? e.target.closest( '.wip-leave-fb-chip' ) : null;
				if ( ! btn || ! leaveFbChips.contains( btn ) ) { return; }
				var pressed = 'true' === btn.getAttribute( 'aria-pressed' );
				btn.setAttribute( 'aria-pressed', pressed ? 'false' : 'true' );
				wipLeaveFbSyncSend();
			} );
		}
		if ( leaveFbComment ) {
			leaveFbComment.addEventListener( 'input', wipLeaveFbSyncSend );
		}
		if ( leaveFbSend ) {
			leaveFbSend.addEventListener( 'click', wipLeaveFbSend );
		}

		// Zeiger verlaesst das Fenster nach OBEN — zur Adresszeile, zum Schliesskreuz, zu den
		// Tabs. Das ist der eine Weg hinaus, den ein Browser vorher verraet.
		document.addEventListener( 'mouseout', function ( e ) {
			if ( e.relatedTarget || e.clientY > 0 ) { return; }
			wipLeaveMaybeShow();
		} );

		// Auf dem Handy gibt es keinen Zeiger, der nach oben verschwindet. Dort ist das einzige
		// ehrliche Signal, dass die Seite unsichtbar wurde und spaeter wiederkommt. Die
		// 20 Sekunden trennen "kurz etwas nachgeschaut" von "weg gewesen" — und sie sind auch
		// der Grund, warum ein Blick in eine andere App keinen Hinweis ausloest.
		document.addEventListener( 'visibilitychange', function () {
			if ( 'hidden' === document.visibilityState ) {
				wipHiddenAt = Date.now();
				return;
			}
			if ( wipHiddenAt && ( Date.now() - wipHiddenAt ) >= 20000 ) {
				wipLeaveMaybeShow();
			}
			wipHiddenAt = 0;
		} );
	}

	// E-029: safety net for the save above — covers a tab close or reload that lands between two
	// completed turns (the per-turn wipSaveSession() call already covers the normal case).
	// Tobias 2026-07-30: this net must stay OUT of the "Neu anfangen" reload — wipSkipUnloadSave
	// is set to true right before that one, intentional reload (see restartBtn click above).
	window.addEventListener( 'beforeunload', function () { if ( ! wipSkipUnloadSave ) { wipSaveSession(); } } );
	window.addEventListener( 'pagehide', function () { if ( ! wipSkipUnloadSave ) { wipSaveSession(); } } );

	// Tobias 2026-07-30 (dritter Anlauf, siehe der lange Kommentar oben in wipRestoreSession()):
	// dieser Aufruf muss GANZ AM ENDE stehen — erst hier sind alle Variablen und Funktionen, die
	// die Wiederherstellung braucht, wirklich zugewiesen. Pruefschritt, der das kuenftig verhindert:
	// Gespraech fuehren, halben Satz tippen, neu laden — Haekchen gesetzt, Satz noch da, Chips
	// passend zur letzten Frage, Pfeil sofort benutzbar, ohne irgendetwas nachzuholen.
	wipInitTestMarker();
	wireFactsToggle();
	wireFactsDrawer();
	// Der Platzhalter wird an die Feldbreite angepasst (Phase 7) und bei jeder
	// Fensteraenderung neu, weil das Feld auf dem Handy schmaler ist.
	wipFitPlaceholder();
	window.addEventListener( 'resize', function () { wipFitPlaceholder(); } );
	wipRestoreSession();
	// DER ERSTE SCREEN (Tobias 2026-12-03): mit Gespraech wird wiederaufgenommen, ohne
	// Gespraech fragt der Fluss selbst — die erste Frage mit ihren Werten. Die alte Fassung
	// fragte nur bei einer gespeicherten Sitzung und liess den ersten Screen ohne Stand.
	wipFlowBoot();
	// Sprung-Pfeil gleich nach der Wiederherstellung einmal ausrichten (der wiederhergestellte
	// Verlauf steht dann schon, und wipChatPinned ist gueltig).
	wipSyncJumpEnd();
	// MOBILE-INAKTIVITAET: erst jetzt starten, GANZ am Ende — nach wipRestoreSession(), damit
	// die Uhr nach der Wiederherstellung beginnt und die Wiederherstellung selbst nicht als
	// "Aktivitaet" verbucht. Touch-Prüfung + leaveWrap-Guard liegen in wipIdleStart() selbst.
	wipIdleStart();

	// MOBIL CHAT-APP (Tobias 2026-09-09): Eingabe klebt unten, der Fakten-FAB klebt als Kind
	// der Eingabezeile direkt ueber ihr (CSS, kein Abstand-JS noetig). Nur die Tastatur muss
	// gemessen werden: der Browser meldet das Sinken des visuellen Viewports ueber
	// visualViewport, waehrend innerHeight auf iOS gleich bleibt. Der Offset landet in der
	// CSS-Variable --wip-kb, die die klebende Eingabezeile (und damit den FAB) ueber die
	// Tastatur hebt.
	var wipTouchDevice = ( 'ontouchstart' in window ) || ( navigator.maxTouchPoints > 0 );
	function wipSyncKeyboardOffset() {
		var kb = 0;
		var vvh = '';
		var vvt = '';
		if ( window.visualViewport ) {
			/* Die feste Fokus-Flaeche (CSS .wip-focus) haengt am SICHTBAREN Viewport:
			   Hoehe = visualViewport.height, Versatz = offsetTop. Oeffnet sich die Tastatur,
			   schrumpft die Flaeche mit und die Eingabezeile bleibt an ihrer Unterkante
			   ueber der Tastatur stehen — das ist der Fix fuer den Sprung nach oben
			   (Handy/Safari, Tobias 2026-09-12). Guard: ein 0-Wert (Uebergangsmoment beim
			   Oeffnen/Schliessen der Tastatur) darf die Flaeche nicht auf 0 druecken — dann
			   gilt der CSS-Fallback 100dvh. Deshalb wird die Variable in dem Fall ENTFERNT
			   statt auf leer gesetzt: ein leerer custom-property-Wert wuerde var(--wip-vvh,
			   100dvh) ungueltig machen (Hoehe faellt auf auto) und die Flaeche gar nicht
			   mehr begrenzen. */
			if ( window.visualViewport.height > 0 ) {
				vvh = Math.round( window.visualViewport.height ) + 'px';
			}
			vvt = Math.round( window.visualViewport.offsetTop || 0 ) + 'px';
			if ( wipTouchDevice ) {
				var gap = window.innerHeight - window.visualViewport.height;
				if ( gap > 60 ) { kb = gap; }
			}
		}
		var rootStyle = document.documentElement.style;
		rootStyle.setProperty( '--wip-kb', kb + 'px' );
		if ( vvh ) { rootStyle.setProperty( '--wip-vvh', vvh ); } else { rootStyle.removeProperty( '--wip-vvh' ); }
		if ( vvt ) { rootStyle.setProperty( '--wip-vvt', vvt ); } else { rootStyle.removeProperty( '--wip-vvt' ); }
	}
	if ( window.visualViewport ) {
		window.visualViewport.addEventListener( 'resize', wipSyncKeyboardOffset );
		window.visualViewport.addEventListener( 'scroll', wipSyncKeyboardOffset );
	}
	window.addEventListener( 'resize', wipSyncKeyboardOffset );
	wipSyncKeyboardOffset();

	// TESTHAKEN (nur mit ?wipdebug=1): prueft den Sektions-Weg ohne Modell — Text zeigen,
	// Sektion oeffnen, schliessen. Ohne den Parameter existiert der Haken nicht. Gebaut am
	// 29.11.2026, weil der Weg sonst nur mit sieben Modell-Zuegen pruefbar waere.
	if ( /[?&]wipdebug=1/.test( window.location.search ) ) {
		window.wipDebug = {
			text: function ( t ) {
				lastContent = String( t || 'Testtext' );
				wipShowGeneratedText( lastContent );
				// Wie im Betrieb: ohne Verlauf wirft die Wiederherstellung den Schnappschuss weg.
				history.push( { role: 'assistant', content: lastContent } );
			},
			sectionOpen: function () { wipTextSectionOpen(); },
			sectionClose: function () { wipTextSectionClose( true ); },
			// DIE TEXTE STEHEN (Tobias 2026-12-03): derselbe Weg wie nach einem fertigen
			// Text — Fluss auf `termin`, Sektion bleibt zu. Ohne diesen Haken waere der
			// Uebergang nur mit einem Modell-Zug pruefbar.
			afterTexts: function () { wipAfterTexts(); },
			// FAKTEN FUER EINEN LAUF OHNE MODELL: der Fluss rechnet aus Fakten und Signalen,
			// also braucht ein Prueflauf dieselben Werte, die das Gespraech sonst liefert.
			// Bewusst ohne updateFacts(): das loest bezahlte Ableitungen aus und gehoert nicht
			// in einen Messlauf.
			fakten: function ( patch ) {
				if ( ! patch || 'object' !== typeof patch ) { return; }
				Object.keys( patch ).forEach( function ( k ) { facts[ k ] = patch[ k ]; } );
			},
			// BLOCK 2b (2026-12-01): der Abschluss der Inhalte und die Uebergabe-Frage, ohne
			// sieben Modell-Zuege und ohne einen dritten Termin zu erfinden.
			bonusFinish: function () { wipBonusDone = true; wipBonusActive = false; wipBonusSectionClose(); },
			handoffOpen: function () { wipHandoffSection = ''; wipHandoffSectionOpen(); },
			handoffClose: function () { wipHandoffSectionClose(); },
			// Phase 8: die Install-Karte der Uebergabe ohne Server-Probe zeigen (der echte Weg
			// braucht eine WordPress-Seite OHNE WebinarIgnition). Derselbe Zeichner wie im Betrieb.
			installCard: function () { wipConnectOpenOrigin = 'https://example.com'; wipConnectShowInstall(); },
			// Wann sind die vier Einstiegs-Chips da? Der Fluss entscheidet (2026-12-01).
			door: function ( step ) { wipDoorSyncFlow( String( step || '' ) ); },
			stand: function () {
				var row = document.getElementById( 'wip_email_row' );
				var line = document.getElementById( 'wip_sec_line_texte' );
				var gold = document.getElementById( 'wip_gold' );
				var bonusLine = document.getElementById( 'wip_sec_line_bonus' );
				var handoffLine = document.getElementById( 'wip_sec_line_uebertragen' );
				var ab = document.getElementById( 'wip_abschluss' );
				var handoffBlock = document.getElementById( 'wip_handoff' );
				return {
					textSection: wipTextSection,
					handoffSection: wipHandoffSection,
					emailRowSichtbar: !! ( row && 'none' !== row.style.display && row.getBoundingClientRect().height > 0 ),
					zeile: line ? line.textContent : null,
					goldSichtbar: !! ( gold && 'none' !== gold.style.display && gold.getBoundingClientRect().height > 0 ),
					bonusZeile: bonusLine ? bonusLine.textContent : null,
					abschluss: ab ? ab.textContent : null,
					handoffZeile: handoffLine ? handoffLine.textContent : null,
					tafelSichtbar: !! ( handoffBlock && ! handoffBlock.hidden && handoffBlock.getBoundingClientRect().height > 0 ),
					frage: ( function () {
						var rows = chatLog.querySelectorAll( '.wip-msg--assistant' );
						var last = rows.length ? rows[ rows.length - 1 ] : null;
						return last ? String( last.textContent || '' ).trim() : null;
					} )(),
					einstieg: !!( typeof wipDoorRow !== 'undefined' && wipDoorRow && ! wipDoorRow.hidden ),
					antworten: ( function () {
						var r = chatLog.querySelector( '.wip-optrow--uebergabe' );
						if ( ! r ) { return []; }
						return Array.prototype.map.call( r.querySelectorAll( 'button' ), function ( b ) { return b.textContent; } );
					} )()
				};
			}
		};
	}
})();
