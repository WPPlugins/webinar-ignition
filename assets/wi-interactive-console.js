/* Phase 1 Interactive Webinar — host interactive prompter.
 * Renders a teleprompter script, turns [TRIGGER:...] markers into live beats, fires a beat
 * when the scroll position crosses it (or on manual button), and shows live engagement scores.
 * v2 — added compact reading mode, STT auto-scroll, silence detection, mic feedback states.
 */
(function ($) {
	'use strict';

	if (!window.WI_PROMPTER) {
		return;
	}
	var C = window.WI_PROMPTER;
	var T = C.translations || {};
	var $tab = $('#prompterTab');
	if (!$tab.length) {
		return;
	}

	var segments = []; // parsed beats
	var fired = {}; // segmentKey -> 1
	var skipped = {}; // segmentKey -> 1
	var scores = {}; // segmentKey -> { thumbs_up, thumbs_down, poll_votes, poll_choices, cta_clicks, hovers, clicks }
	var beatsOrder = []; // [{seg,kind,arg}] in script order
	var autoFire = true;
	// Prev/Next step without firing, but the step scrolls the beat into view — and onViewScroll
	// fires any beat that crosses the 40% line. Without a guard the programmatic scroll of a plain
	// step reads as "the host scrolled onto this beat" and sets it off (live measured 2026-09-20:
	// next1/next2 fired). The guard is armed for the exact duration of our own animate and cleared
	// when it finishes, so genuine user scrolling is never suppressed — scroll-to-fire keeps working.
	var stepping = false;
	var stepGuardTimer = null;
	var sttRec = null;
	var sttOn = false;
	var sttStream = null; // mic MediaStream held for the active STT session — stopped in stopStt()
	var sttStarting = false; // true while a start is pending — blocks a second start
	var sttSession = 0; // bumps on every start/stop — a late begin() of an abandoned start is ignored
	var sttRestartTimer = null; // pending recognizer restart (browser-side silence end)
	var sttLastError = ''; // last recognizer error code — blocks the restart loop while set
	var lastTranscript = '';

	// ── Reading mode / follow mode state ──
	var isReading = true;
	var followMode = true;
	// sttWordCursor (declared with the word index above) is the word-level resume point.
	var lastSpeechTime = 0; // timestamp of last final result
	// Timestamp of the last result of ANY kind, interim included. The scroll loop uses this so a
	// long spoken sentence without a final result does not count as silence (Tobias 2026-11-07).
	// lastSpeechTime stays final-only: the "keep going" nudge and the paused hint depend on it.
	var lastHeardAt = 0;
	// Rolling tail of the last final words, used as the anchor for the interim follow text.
	var sttFollowTailText = '';
	var silenceTimeout = null;
	var sttWords = []; // array of {word, index} for each word in the script
	var sttLinePositions = []; // array of {lineEl, startIdx, endIdx} per line element
	var sttWordCursor = 0; // index of the last matched script word (word-level follow)
	var wordMarkOn = true; // "Wort-Markierung": paint recognized words green (toggle in the toolbar)
	var $sttMarked = null; // last painted word spans (for fast un-paint)
	var sourceRenderTimer = null; // debounce timer for the typing re-render (editing mode)

	// ── Marker parsing ──
	var TRIGGER_RE = /^\[TRIGGER:(CTA|POLL|THUMBS|SLIDE|SKIP)(?:\s+"([^"]*)")?\]\s*$/i;

	function parseScript(text) {
		var out = [];
		var beats = [];
		var lines = String(text || '').split(/\r?\n/);
		var beatIndex = 0;
		lines.forEach(function (line, i) {
			var bare = line.trim();
			var m = bare ? TRIGGER_RE.exec(bare) : null;
			if (m) {
				var kind = m[1].toLowerCase();
				segments[beatIndex] = null;
				var beat = {
					type: 'beat',
					seg: 'seg-' + beatIndex,
					kind: kind,
					arg: m[2] != null ? m[2] : ''
				};
				out.push(beat);
				beatsOrder.push(beat);
				beatIndex++;
				return;
			}
			if (/^\s*\[?(\d+:\d{2})\]?\s*$/.test(bare)) {
				out.push({ type: 'timestamp', text: bare });
				return;
			}
			out.push({ type: 'line', text: line.replace(/\s+$/, '') });
		});
		return { lines: out, beats: beatIndex };
	}

	// ── Word helpers (one tokenizer for matching + rendering) ──
	// Normalize one token the same way everywhere: lowercase, keep umlauts/digits/hyphen.
	function normWord(w) {
		return String(w || '').toLowerCase().replace(/[^a-zäöüß0-9-]/g, '');
	}
	// Zerlegt einen Absatz in SÄTZE (Tobias 2026-10-08): Satzende = . ! ? … oder ; gefolgt von
	// Leerzeichen. Jeder Satz wird eine eigene Prompter-Zeile, damit der Text Satz für Satz
	// mitläuft und der nächste Satz immer als Vorlauf darunter steht. Sehr kurze Reste werden an
	// den vorigen Satz gehängt, damit keine Ein-Wort-Zeilen entstehen.
	function splitSentences(text) {
		var raw = String(text == null ? '' : text).trim();
		if (raw === '') return [];
		// Ohne Lookbehind (ältere Browser): manuell durchlaufen und am Satzzeichen + Lehrzeichen
		// trennen, das Satzzeichen bleibt am Satz.
		var parts = [];
		var buf = '';
		for (var i = 0; i < raw.length; i++) {
			var ch = raw.charAt(i);
			buf += ch;
			if ('!.?…'.indexOf(ch) !== -1) {
				// nur trennen, wenn danach Leerzeichen oder Ende kommt (nicht bei "z.B.")
				var next = raw.charAt(i + 1);
				if (next === '' || /\s/.test(next)) {
					parts.push(buf);
					buf = '';
					// das trennende Leerzeichen überspringen
					while (/\s/.test(raw.charAt(i + 1))) { i++; }
				}
			}
		}
		if (buf.trim() !== '') { parts.push(buf); }

		var out = [];
		parts.forEach(function (p) {
			p = p.trim();
			if (p === '') return;
			// Zu kurze Reste (< 3 Wörter) an die vorige Zeile hängen.
			if (out.length && p.split(/\s+/).length < 3) {
				out[out.length - 1] = out[out.length - 1] + ' ' + p;
			} else {
				out.push(p);
			}
		});
		return out.length ? out : [raw];
	}

	// Render a body line word by word, each word its own <span data-wi="<global index>">.
	// Punctuation stays in the visible text (we keep the raw token), only the index is normalized.
	function appendWords($el, text, startIndex) {
		var raw = String(text == null ? '' : text);
		// Split keeping the separators so spacing/punctuation is preserved verbatim.
		var parts = raw.split(/(\s+)/);
		var idx = startIndex;
		parts.forEach(function (part) {
			if (part === '') return;
			if (/^\s+$/.test(part)) {
				$el.append(document.createTextNode(part));
				return;
			}
			var $w = $('<span class="wi-word"></span>');
			$w.text(part);
			if (normWord(part) !== '') {
				$w.attr('data-wi', idx);
				idx++;
			}
			$el.append($w);
		});
		return idx;
	}

	function render(scriptText, opts) {
		opts = opts || {};
		// Beat-state belongs to the script: a rebuilt script can shift/remove beats, so the
		// positional seg-keys of the old script must not survive (fired stayed set before →
		// nextUnfired() returned an index of the *old* script, so Fire could trigger the wrong
		// beat or silently nothing). Scores are engagement data, not script state — keep them.
		// keepBeatState (live typing): only when the beat-seg order is unchanged may fired/
		// skipped carry over — any added/removed/reordered beat must still clear (F1 must not
		// come back), so compare the old order to the freshly parsed one before keeping.
		var keepBeatState = opts.keepBeatState === true;
		var prevBeats = keepBeatState ? beatsOrder.slice() : null;
		var prevFired = keepBeatState ? fired : null;
		var prevSkipped = keepBeatState ? skipped : null;
		beatsOrder = [];
		var parsed = parseScript(scriptText);
		// Same number of beats AND in the same seg order → the script was only edited in place
		// (typing body text), so the positional seg-keys still point at the same beats. Keep
		// fired/skipped; beatsOrder itself is the freshly parsed one (carries the updated arg).
		var sameOrder = false;
		if (keepBeatState && prevBeats && prevBeats.length === parsed.beats) {
			sameOrder = true;
			for (var bi = 0; bi < prevBeats.length; bi++) {
				if (prevBeats[bi].seg !== beatsOrder[bi].seg) { sameOrder = false; break; }
			}
		}
		if (sameOrder) {
			fired = prevFired;
			skipped = prevSkipped;
		} else {
			fired = {};
			skipped = {};
		}
		segments = segments.slice(0, parsed.beats);
		var $view = $('#wiPrompterView');
		$view.empty();

		sttWords = [];
		sttLinePositions = [];

		var seen = 0;
		var seenWordIdx = 0; // running global word index — the DOM assigns data-wi from it
		parsed.lines.forEach(function (line) {
			if (line.type === 'beat') {
				seen++;
				var $beat = buildBeat(line, seen);
				$view.append($beat);
				return;
			}
			if (line.type === 'timestamp') {
				var $ts = $('<div class="wi-prompter-line wi-prompter-timestamp"></div>').text(line.text);
				$view.append($ts);
				return;
			}
			// Body lines werden in SÄTZE zerlegt (Tobias 2026-10-08): jede Zeile im Prompter ist EIN
			// Satz. Grund: die ganze Zeile "ganz oben" funktioniert nur, wenn sich die Zeile auch
			// bewegt — war der ganze Absatz EIN Element, blieb das Scrollen stehen. Ein Satz pro
			// Zeile heißt auch: kurze, gut lesbare Zeilen und klares Satz-für-Satz-Mitlaufen.
			// Jede Zeile wird WORT FÜR WORT gerendert (ein <span data-wi> pro Wort), damit der
			// Prompter genau die erkannten Wörter färben kann; der Index ist der globale Wortzähler,
			// den rebuildLinePositions() zurückliest.
			var sentences = splitSentences(line.text);
			sentences.forEach(function (sentence) {
				var $p = $('<div class="wi-prompter-line"></div>');
				seenWordIdx = appendWords($p, sentence, seenWordIdx);
				$view.append($p);
			});
		});

		// Reading mode paints word spans; when the word-mark toggle is off the paint is simply
		// suppressed (see paintSttProgress) — the spans themselves stay for a stable layout.
		if (!wordMarkOn) $view.addClass('wi-no-wordmark'); else $view.removeClass('wi-no-wordmark');

		// buildBeat creates fresh beats with no fired/skipped marks. When keepBeatState carried
		// the state over (typing), paint it back onto the new DOM so a fired beat still shows
		// "Triggered" and stays out of nextUnfired() — otherwise the kept JS state was invisible
		// and the next scroll/step would re-fire it (measured 2026-09-20).
		if (sameOrder) {
			Object.keys(fired).forEach(function (seg) {
				markFired(seg);
				$('.wi-prompter-beat[data-seg="' + seg + '"] .wi-prompter-beat-status')
					.text(T.fired || 'Triggered');
			});
			Object.keys(skipped).forEach(function (seg) { markSkipped(seg); });
		}
		renderBeatRail();
		$('.wi-prompter-beat').each(function () {
			setHeatEl($(this).find('.wi-prompter-heat'), heatFor($(this).data('seg')));
		});
		if (parsed.beats === 0) {
			$('#wiPrompterBeats').html('<div class="wi-prompter-beats-empty">' + $('<div>').text(T.no_beats || '').html() + '</div>');
		}

		// After render, rebuild line position references for STT follow
		rebuildLinePositions();

		// Point Fire/Prev/Next at the new script (no beat is current after a rebuild, so this
		// resolves to nextUnfired() of the *new* beatsOrder).
		updateTouchBar();
	}

	// Rebuild sttWords + sttLinePositions FROM THE DOM: the body-line word spans carry data-wi
	// (assigned by appendWords in render order). Reading the index back from the very elements
	// that get painted makes a drift between "match index" and "paint index" impossible.
	function rebuildLinePositions() {
		sttWords = [];
		sttLinePositions = [];
		var $view = $('#wiPrompterView');
		var lineEls = $view.children('.wi-prompter-line, .wi-prompter-beat');
		lineEls.each(function () {
			var $el = $(this);
			var $words = $el.find('.wi-word[data-wi]');
			if ($el.hasClass('wi-prompter-beat') || $el.hasClass('wi-prompter-timestamp') || $words.length === 0) {
				sttLinePositions.push({ el: this, startIdx: -1, endIdx: -1 });
				return;
			}
			var first = parseInt($words.first().attr('data-wi'), 10);
			var last = parseInt($words.last().attr('data-wi'), 10);
			$words.each(function () {
				var wi = parseInt(this.getAttribute('data-wi'), 10);
				var w = normWord($(this).text());
				if (w !== '') { sttWords[wi] = { word: w, index: wi }; }
			});
			sttLinePositions.push({ el: this, startIdx: first, endIdx: last + 1 });
		});
		// sttWords is sparse-safe (indices come from data-wi): the length is one past the max.
	}

	function buildBeat(beat, n) {
		var isSkip = beat.kind === 'skip';
		var conClass = isSkip ? ' wi-prompter-beat-skip' : '';
		var $wrap = $('<div class="wi-prompter-beat wi-prompter-beat-' + beat.kind + conClass + '"></div>')
			.attr('data-seg', beat.seg)
			.attr('data-idx', n - 1);
		var label = ($('<div>').text(kindLabel(beat.kind)).html());
		var text = beat.arg || '…';
		$('<span class="wi-prompter-beat-label"></span>').html(label).appendTo($wrap);
		$('<div class="wi-prompter-beat-text"></div>').text(text).appendTo($wrap);

		// Live "traffic" dot
		$('<span class="wi-prompter-heat" data-seg="' + beat.seg + '"></span>').appendTo($wrap);

		var $actions = $('<div class="wi-prompter-beat-actions"></div>').appendTo($wrap);
		if (isSkip) {
			var $skipBtn = $('<button type="button" class="button secondary small wi-prompter-skip-btn"></button>');
			$skipBtn.text(skipped[beat.seg] ? (T.skipped || 'Skipped') : (T.skip_btn || 'Skip'));
			$skipBtn.on('click', function () {
				markSkipped(beat.seg);
			});
			$skipBtn.appendTo($actions);
		} else {
			var $btn = $('<button type="button" class="button secondary small wi-prompter-fire-btn"></button>');
			$btn.text(T.fire_again || 'Trigger again');
			$btn.on('click', function () {
				fireBeat(beat);
			});
			$btn.appendTo($actions);
		}
		$('<span class="wi-prompter-beat-status"></span>').appendTo($actions);

		$wrap.data('beat', beat);
		return $wrap;
	}

	function markSkipped(seg) {
		skipped[seg] = 1;
		var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
		$beat.addClass('wi-prompter-skipped');
		$beat.find('.wi-prompter-skip-btn').text(T.skipped || 'Skipped');
		$beat.find('.wi-prompter-beat-status').text(T.skipped || 'Skipped');
		var $rail = $('.wi-prompter-score-item[data-seg="' + seg + '"]');
		if ($rail.length) {
			$rail.find('.wi-prompter-score-ts').text(T.skipped || 'Skipped');
		}
	}

	function kindLabel(kind) {
		if (kind === 'poll') return 'POLL';
		if (kind === 'thumbs') return 'THUMBS';
		if (kind === 'slide') return 'SLIDE';
		if (kind === 'skip') return 'SKIP';
		return 'CTA';
	}

	// ── Firing ──
	function fireBeat(beat) {
		var seg = beat.seg;
		if (beat.kind === 'skip') {
			markSkipped(seg);
			fired[seg] = 1;
			updateHeat(seg);
			updateTouchBar();
			return;
		}
		var payload = {
			webinar_id: C.webinar_id,
			id: 'wi-interactive-' + beat.seg + '-' + Date.now(),
			type: 'wi_interactive',
			segment: beat.seg,
			trigger: { type: beat.kind }
		};
		if ((beat.kind === 'poll' || beat.kind === 'slide' || beat.kind === 'cta') && beat.arg) {
			if (beat.kind === 'cta') {
				var sep = beat.arg.indexOf(':');
				if (sep > 0) {
					payload.trigger.label = beat.arg.slice(0, sep).trim();
					payload.trigger.url = beat.arg.slice(sep + 1).trim();
				} else {
					payload.trigger.label = 'Open';
					payload.trigger.url = beat.arg.trim();
				}
			} else {
				payload.trigger.question = beat.arg;
				payload.trigger.name = beat.arg;
			}
		}
		if (beat.kind === 'slide' && C.slides && C.slides[beat.arg]) {
			payload.trigger.slide_html = String(C.slides[beat.arg]);
		}

		fired[beat.seg] = 1;
		markFired(beat.seg);
		updateHeat(beat.seg);

		var $status = $('.wi-prompter-beat[data-seg="' + beat.seg + '"] .wi-prompter-beat-status');
		$status.html($('<div>').text(T.fired || 'Triggered').html() + ' · ' + new Date().toLocaleTimeString());

		$.ajax({
			url: C.ajaxurl,
			method: 'POST',
			data: {
				action: 'webinarignition_interactive_trigger_forward',
				security: C.trigger_nonce,
				webinar_id: payload.webinar_id,
				id: payload.id,
				segment: payload.segment,
				trigger: JSON.stringify(payload.trigger)
			}
		}).fail(function () {
			$status.text('!');
		});
		updateTouchBar();
	}

	function markFired(seg) {
		$('.wi-prompter-beat[data-seg="' + seg + '"]').addClass('wi-prompter-fired');
	}

	// ── Auto fire on scroll ──
	// While a Prev/Next step is scrolling itself into view, "scroll" events are ours, not the
	// host's — suppress auto-fire until the view has stopped moving. The guard is released by
	// scroll-settle (no scroll event for 150ms) with a hard 1.5s ceiling; genuine scrolling after
	// that fires exactly as before.
	function armStepGuard() {
		stepping = true;
		if (stepGuardTimer) { clearTimeout(stepGuardTimer); }
		stepGuardTimer = setTimeout(releaseStepGuard, 1500);
	}
	function noteStepScrollSettle() {
		if (!stepping) return;
		if (stepGuardTimer) { clearTimeout(stepGuardTimer); }
		stepGuardTimer = setTimeout(releaseStepGuard, 150);
	}
	function releaseStepGuard() {
		stepping = false;
		if (stepGuardTimer) { stepGuardTimer = null; }
	}

	function onViewScroll() {
		if (!autoFire) return;
		if (stepping) { noteStepScrollSettle(); return; } // our own step-scroll must not fire
		var $view = $('#wiPrompterView');
		var viewRect = $view[0].getBoundingClientRect();
		var lineY = viewRect.top + viewRect.height * 0.4;
		$('.wi-prompter-beat').each(function () {
			var $beat = $(this);
			var seg = $beat.data('seg');
			if (fired[seg]) return;
			var r = this.getBoundingClientRect();
			if (r.top < lineY && r.bottom > viewRect.top) {
				fireBeat($beat.data('beat'));
				var $rail = $('.wi-prompter-score-item[data-seg="' + seg + '"]');
				if ($rail.length) {
					$rail.addClass('wi-prompter-current');
				}
			}
		});
	}

	// ── Heat ──
	function heatFor(seg) {
		var s = scores[seg];
		if (!s) return 0;
		if (beatsOrder.length && beatsOrder.some(function (b) { return b.seg === seg && b.kind === 'slide'; })) {
			return (s.hovers || 0) + (s.clicks || 0);
		}
		return (s.thumbs_up || 0) + (s.thumbs_down || 0) + (s.poll_votes || 0) + (s.cta_clicks || 0) + (s.hovers || 0) + (s.clicks || 0);
	}

	function heatTier(h) {
		if (h <= 0) return 'cold';
		if (h < 6) return 'warm';
		return 'hot';
	}

	function setHeatEl($el, h) {
		var size = 8 + Math.min(40, h) * 0.8;
		$el.css('width', size + 'px');
		$el.css('height', size + 'px');
		var cls = $el.attr('class').replace(/(wi-heat-(cold|warm|hot)\s*)/g, '');
		$el.addClass('wi-heat-' + heatTier(h));
	}

	function updateHeat(seg) {
		var h = heatFor(seg);
		setHeatEl($('.wi-prompter-beat[data-seg="' + seg + '"] .wi-prompter-heat'), h);
		setHeatEl($('.wi-prompter-score-item[data-seg="' + seg + '"] .wi-prompter-heat'), h);

		var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
		if (fired[seg] && heatTier(h) === 'cold' && !skipped[seg]) {
			$beat.addClass('wi-prompter-cold');
		}
	}

	function refreshAllHeat() {
		Object.keys(scores).forEach(function (seg) { updateHeat(seg); });
	}

	// ── Presenter navigation highlight ──
	function setCurrent(seg) {
		$('.wi-prompter-beat.wi-prompter-current').removeClass('wi-prompter-current');
		$('.wi-prompter-score-item.wi-prompter-current').removeClass('wi-prompter-current');
		if (!seg) return;
		$('.wi-prompter-beat[data-seg="' + seg + '"]').addClass('wi-prompter-current');
		$('.wi-prompter-score-item[data-seg="' + seg + '"]').addClass('wi-prompter-current');
	}

	// Setzt den Mitlauf-Cursor an die Stelle des Beats (Tobias 2026-10-08), damit manuelles
	// Weitergehen nicht vom automatischen Mitlaufen überschrieben wird.
	function snapSttCursorToBeat(seg) {
		var $view = $('#wiPrompterView');
		if (!$view.length) return;
		var $beat = $view.find('.wi-prompter-beat[data-seg="' + seg + '"]');
		if (!$beat.length) return;
		// alle Wörter im Baum durchgehen; das erste Wort NACH dem Beat ist die neue Position
		var words = $view.find('.wi-word[data-wi]').toArray();
		var found = 0;
		for (var i = 0; i < words.length; i++) {
			var wi = parseInt(words[i].getAttribute('data-wi'), 10);
			// liegt das Wort nach dem Beat? (compareDocumentPosition)
			if ($beat[0].compareDocumentPosition(words[i]) & Node.DOCUMENT_POSITION_FOLLOWING) {
				found = wi;
				break;
			}
		}
		sttWordCursor = found;
	}

	function scrollBeatIntoView(seg) {
		var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
		if (!$beat.length) return;
		var $view = $('#wiPrompterView');
		if (!$view.length) return;
		// WEICH scrollen statt springen (Tobias 2026-10-08: "alles ein durchgehender Fluss … auch
		// bei den Pfeiltasten nicht springen"). Dieselbe Schleife wie beim Mitlaufen zieht den Text
		// sanft zur Beat-Zeile — Oberkante oben, damit der Beat-Text von oben gelesen werden kann.
		var y = $view[0].scrollTop + $beat[0].offsetTop - $view[0].offsetTop - 6;
		smoothScrollTo(y);
	}

	function nextUnfired() {
		for (var i = 0; i < beatsOrder.length; i++) {
			if (!fired[beatsOrder[i].seg]) return beatsOrder[i];
		}
		return null;
	}

	function goToIndex(i, fire) {
		if (i < 0) i = 0;
		if (i >= beatsOrder.length) i = beatsOrder.length - 1;
		var beat = beatsOrder[i];
		if (fire === false) {
			// Arm the guard BEFORE the scroll starts (a scroll event before this point would still
			// fire), and release it only once our animate has settled AND the view has stopped
			// moving for a moment — jQuery emits trailing scroll events around the callback, so a
			// fixed timer or a single frame would let one slip through and fire the beat.
			armStepGuard();
		}
		setCurrent(beat.seg);
		// STT-Cursor auf den Beat setzen (Tobias 2026-10-08): springt der Gastgeber mit Prev/Next,
		// darf das Mitlaufen ihn nicht gleich wieder zurückreißen. Der Beat wird zur neuen Position.
		snapSttCursorToBeat(beat.seg);
		scrollBeatIntoView(beat.seg);
		updateTouchBar();
		if (fire === false) {
			return beat;
		}
		if (fired[beat.seg]) return beat;
		fireBeat(beat);
		return beat;
	}

	// ── Touch-friendly Prev / Fire / Next bar (console + room strip) ──
	// Web Speech runs only in Chromium; without a keyboard (iPad/touch) the host needs a
	// visible way to step and fire beats. Reuses goToIndex()/fireBeat() — no new logic.
	function touchCurrentIndex() {
		var idx = -1;
		$('.wi-prompter-beat.wi-prompter-current').each(function () {
			var v = $(this).data('idx');
			if (v != null) idx = v;
		});
		return idx;
	}

	function touchCurrentBeat() {
		var idx = touchCurrentIndex();
		if (idx >= 0 && beatsOrder[idx]) return beatsOrder[idx];
		return nextUnfired();
	}

	function updateTouchBar() {
		var $fire = $('#wiPrompterTouchFire');
		if (!$fire.length) return;
		var beat = touchCurrentBeat();
		$fire.text(beat && fired[beat.seg] ? (T.fire_again || 'Trigger again') : (T.fire || 'Trigger'));
	}

	function buildTouchControls() {
		if ($('#wiPrompterTouchControls').length) return;
		var $view = $('#wiPrompterView');
		if (!$view.length) return;
		var $bar = $('<div id="wiPrompterTouchControls" class="wi-prompter-touch-controls" role="group"></div>');
		$('<button type="button" class="wi-prompter-touch-btn" id="wiPrompterTouchPrev"></button>')
			.text(T.prev || 'Prev')
			.on('click', function () {
				if (!beatsOrder.length) return;
				var i = touchCurrentIndex();
				goToIndex(i < 0 ? 0 : i - 1, false);
				updateTouchBar();
			})
			.appendTo($bar);
		$('<button type="button" class="wi-prompter-touch-btn wi-prompter-touch-fire" id="wiPrompterTouchFire"></button>')
			.text(T.fire || 'Trigger')
			.on('click', function () {
				var beat = touchCurrentBeat();
				if (beat) fireBeat(beat);
				updateTouchBar();
			})
			.appendTo($bar);
		$('<button type="button" class="wi-prompter-touch-btn" id="wiPrompterTouchNext"></button>')
			.text(T.next || 'Next')
			.on('click', function () {
				if (!beatsOrder.length) return;
				var i = touchCurrentIndex();
				goToIndex(i < 0 ? 0 : i + 1, false);
				updateTouchBar();
			})
			.appendTo($bar);
		// Als GESCHWISTER des Lesefensters einhängen, nicht darin (Tobias 2026-10-07): die view
		// steckt jetzt in `.wi-prompter-readbox`; $view.before() hätte die Knopfleiste IN der Box
		// geparkt. Sie gehört als eigene Rasterspalte (rechts) in `.wi-prompter-stage`.
		var $anchor = $view.closest('.wi-prompter-readbox');
		if (!$anchor.length) { $anchor = $view; }
		$anchor.after($bar);
		updateTouchBar();
	}

	// ── STT Auto-Scroll: follow the speaker WORD BY WORD ──
	//
	// WARUM NEU (Tobias 2026-10-06): Die alte Fassung verlangte ZWEI aufeinanderfolgende EXAKTE
	// Wörter aus dem erkannten Text. Die Spracherkennung liefert aber zerhackte, umgestellte und
	// leicht falsche Wörter — der strenge Treffer scheiterte, die Position blieb stehen, es scrollte
	// nicht, und man sah nicht, WAS erkannt wurde. Jetzt: unscharfer Vergleich (Abstand ≤1 bei
	// längeren Wörtern zählt), Einzelwort-Fortschritt als Rückfall, und die erkannten Wörter werden
	// sichtbar markiert.
	function wordsClose(a, b) {
		if (a === b) return true;
		if (a.length < 4 || b.length < 4) return false; // short words: only exact (sonst zu viel Rauschen)
		if (Math.abs(a.length - b.length) > 1) return false;
		return editDistance(a, b) <= 1;
	}
	function editDistance(a, b) {
		var m = a.length, n = b.length;
		if (m === 0) return n;
		if (n === 0) return m;
		var prev = new Array(n + 1), cur = new Array(n + 1);
		for (var j = 0; j <= n; j++) prev[j] = j;
		for (var i = 1; i <= m; i++) {
			cur[0] = i;
			for (j = 1; j <= n; j++) {
				var cost = (a[i - 1] === b[j - 1]) ? 0 : 1;
				cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + cost);
			}
			var tmp = prev; prev = cur; cur = tmp;
		}
		return prev[n];
	}

	// LAUFENDER TEXT FÜR DAS MITLAUFEN (Tobias 2026-11-07).
	// `finalChunk` sind die Wörter, die in diesem Ereignis final geworden sind, `interim` ist das
	// aktuelle Zwischenergebnis. Zurück kommt: die letzten finalen Wörter (höchstens 24, mehr
	// braucht die Suche nicht, sie ankert am Cursor) plus das Zwischenergebnis. So hat die Suche
	// auch mitten im Satz einen Anker, ohne dass ein alter Satz ewig mitgeschleppt wird.
	function sttFollowTail(finalChunk, interim) {
		var f = (finalChunk || '').replace(/\s+/g, ' ').trim();
		if (f) {
			sttFollowTailText = (sttFollowTailText + ' ' + f).replace(/\s+/g, ' ').trim();
			var parts = sttFollowTailText.split(' ');
			if (parts.length > 24) { sttFollowTailText = parts.slice(parts.length - 24).join(' '); }
		}
		var i = (interim || '').replace(/\s+/g, ' ').trim();
		return (sttFollowTailText + ' ' + i).replace(/\s+/g, ' ').trim();
	}

	// isFinal === false marks a call that came from an INTERIM result only (no final words in
	// this event). Such a call may still pull a short, local run, but it must never drive the
	// "keep going" nudge below: that nudge is counted per event, and interim events arrive many
	// times per second, so it would race the cursor through the script.
	function sttFollowText(transcript, isFinal) {
		if (!followMode || !sttOn) return;
		var t = (transcript || '').toLowerCase().replace(/[^a-zäöüß0-9\s-]/g, '');
		var spokenWords = t.split(/\s+/).filter(function (w) { return w.length > 0; });
		if (spokenWords.length < 1) return;

		var total = sttWords.length;
		if (!total) return;

		// ── AM CURSOR ANKERN (Tobias 2026-10-08: "Du springst noch zu viel") ─────────────────────
		//
		// Der alte Ansatz suchte VORWÄRTS und nahm den ERSTEN Treffer irgendwo im Text. Bei
		// Allerweltswörtern ("der", "und", "die") griff er weit vorne zu und riss den Marker
		// mehrere Sätze nach vorn. Genau das war das Springen.
		//
		// Jetzt wird JEDER Startpunkt nahe am Cursor geprüft und der LÄNGSTE ununterbrochene Lauf
		// gewertet — der Marker wandert nur so weit, wie die Erkennung wirklich zusammenhängt.
		//
		// Grenzen (bewusst eng):
		//   LAUF_MIN   = 3   — erst drei Wörter in Folge gelten als "sicher"; darunter (1-2) nur,
		//                      wenn sie direkt am Cursor sitzen (kleiner Vorlauf, siehe LOCAL_BACK).
		//   LOCAL_BACK = 4   — ein Lauf darf höchstens 4 Wörter hinter dem Cursor beginnen (Resync
		//                      nach einem Fehlwort), nie weiter.
		//   REACH      = 60  — der Lauf darf höchstens 60 Wörter vor dem Cursor enden. Das deckt
		//                      sogar ein zügig vorgelesenes Stück ab, ohne ans Textende zu springen.
		//   GAP        = 6   — innerhalb eines Laufs dürfen höchstens 6 Wörter übersprungen werden
		//                      (ein verschlucktes/fehlerkanntes Wort), dann bricht der Lauf.
		// SUCHE IM GANZEN VORLAUF, nicht nur am Cursor (Tobias 2026-10-09: "ich hatte einen Satz
		// schneller gelesen … du hast es nicht als nächsten Text erkannt"). Liest der Sprecher
		// schneller, springt seine erkannte Phrase weiter voraus — ein Lauf, der nur am Cursor
		// startet, findet sie dann nicht. Deshalb:
		//   * Suche an JEDEM Startpunkt von (Cursor − LOCAL_BACK) bis (Cursor + REACH).
		//   * Nimm den LÄNGSTEN Lauf — das ist die sicherste Übereinstimmung.
		//   * Bei gleich langen Läufen den Cursor-nächsten (kein unnötiges Springen).
		//   * Ein weit voraus liegender Lauf zählt nur, wenn er LANG genug ist (echter Text, kein
		//     Zufallstreffer eines Allerweltswortes).
		var LOCAL_BACK = 8;
		// REACH: wie weit voraus überhaupt gesucht wird. Tobias 2026-10-09: "ich habe schneller
		// gesprochen und das hat nicht mehr funktioniert." Bei zügigem Lesen ist man schnell >80
		// Wörter voraus — dann fand die Suche nichts mehr. Jetzt ein ganzes Stück weiter (200 Wörter
		// ≈ zwei Minuten Text). Das Springen verhindert NICHT die Reichweite, sondern die Längen-
		// Bremse unten (kurze Treffer ziehen nur kurz).
		var REACH      = 200;
		var GAP        = 6;
		var startLow   = Math.max(0, sttWordCursor - LOCAL_BACK);
		var startHigh  = Math.min(total - 1, sttWordCursor + REACH);

		var bestEnd = -1;   // Cursor-Position (Wortindex+1) nach dem besten Lauf
		var bestLen = 0;    // Länge des besten Laufs (in Trefferwörtern)
		var bestStartDist = 1e9;

		for (var start = startLow; start <= startHigh; start++) {
			var wi = start;
			var si = 0;
			var len = 0;
			var end = start;
			var skipScript = 0; // übersprungene SKRIPT-Wörter (verschluckt beim Lesen)
			var skipSpoken = 0; // übersprungene GESPROCHENE Wörter (falsch erkannt/gehört)
			while (si < spokenWords.length && wi < total) {
				if (wi > sttWordCursor + REACH) { break; }
				if (sttWords[wi] && wordsClose(sttWords[wi].word, spokenWords[si])) {
					len++;
					wi++;
					si++;
					end = wi;
					skipScript = 0;
					skipSpoken = 0;
				} else {
					// Kein Treffer: ein Wörtchen entweder im Skript ODER beim Gesprochenen
					// überspringen. Beides bis GAP — so bricht ein einzelnes falsch erkanntes Wort
					// ("bringt" statt "blinkt") den Lauf NICHT ab (Tobias 2026-10-09). Wir überspringen
					// das SKRIPT-Wort zuerst, weil das der häufigere Fall beim Vorlesen ist.
					if (skipScript < GAP) {
						skipScript++;
						wi++;
					} else if (skipSpoken < GAP) {
						skipSpoken++;
						si++;
						skipScript = 0;
					} else {
						break;
					}
				}
			}
			if (end <= sttWordCursor) { continue; } // Lauf liegt ganz hinter dem Cursor
			var dist = Math.abs(start - sttWordCursor);
			if (len > bestLen || (len === bestLen && len > 0 && dist < bestStartDist)) {
				bestLen = len;
				bestEnd = end;
				bestStartDist = dist;
			}
		}

		// VORTRITT-BREMSE, NEU (Tobias 2026-10-09: "ich habe schneller gesprochen und das hat dann
		// nicht mehr funktioniert"). Die Erkennung liefert den flüssig gelesenen Text oft in
		// KLEINEN HÄPPCHEN (viele kurze "gehört"-Zeilen) — nie ein langer Lauf. Eine reine
		// Längen-Bremse ließ den Marker dann stehen.
		//
		// Jetzt zählt: WIE VIELE WÖRTER des Skripts deckt der Lauf ab (nicht nur seine Trefferzahl)?
		// Ein Lauf, der beim Cursor beginnt, aber über 30 Wörter bis zum Ende reicht, heißt: du
		// hast diese 30 Wörter gelesen (mit ein paar Fehlern drin). Das ist echtes Weiterlesen und
		// darf durchgehen.
		var reach = bestEnd - sttWordCursor;   // wie weit der Lauf vom Cursor ausreicht (Skript-Wörter)
		var plausible = false;
		if (bestLen >= 5) {
			// Fünf saubere Treffer in Folge: sicher genug, egal wie weit — das ist echter Text.
			plausible = true;
		} else if (bestLen >= 3 && bestStartDist <= LOCAL_BACK && reach <= 25) {
			// Kurzer Treffer (3-4), der DIREKT am Cursor beginnt und nicht weit reicht: der normale
			// Fall beim stockenden Lesen. Kleines Stück, sicher.
			plausible = true;
		} else if (bestLen >= 2 && bestStartDist <= 2 && reach <= 12) {
			// ZWEI WÖRTER DIREKT AM CURSOR (Tobias 2026-11-07: "vorlesen hängt hinterher").
			// Beim flüssigen Lesen liefert die Erkennung oft nur ein kurzes Zwischenergebnis, und
			// die alte Grenze von drei Wörtern ließ den Marker stehen. Ein Lauf, der höchstens zwei
			// Wörter hinter dem Cursor beginnt und höchstens zwölf Wörter weit reicht, ist kein
			// Zufallstreffer eines Allerweltswortes weit vorne: er zieht sofort, aber nur ein
			// kleines Stück. Die Bremse gegen weit entfernte Treffer bleibt unverändert.
			plausible = true;
		}
		// Sonst: kurzer Lauf, der weit reicht = die Erkennung ist gesprungen. NICHT springen.

		// WEITERLAUF-MOTOR (Tobias 2026-10-09: "viele Teile nicht erkannt — und dann soll es ja
		// trotzdem weitergehen. Muss ich dann wieder fangen?"). Trifft die Erkennung schlecht, soll
		// der Text TROTZDEM weiterlaufen, damit der Sprecher nicht selbst nachschieben muss. Solange
		// Sprache ankommt (frische finale Ergebnisse), rückt der Cursor ein kleines Stück weiter —
		// angetrieben davon, WIE VIEL du sprichst, nicht nur davon, ob es genau passt.
		//
		// Grenzen: nur wenn in der letzten Sekunde Sprache kam, höchstens so viele Wörter, wie du
		// gerade gesprochen hast (nie mehr), und immer nur vorwärts an der Cursor-Stelle.
		var before = sttWordCursor;
		if (bestEnd > sttWordCursor && plausible) {
			sttWordCursor = bestEnd;
			paintSttProgress();
			scrollToSttPosition();
		} else if (spokenWords.length === 1 && sttWords[sttWordCursor] && wordsClose(sttWords[sttWordCursor].word, spokenWords[0])) {
			// Einzelwort exakt am Cursor (nicht irgendwo vorne) — höchstens ein Wort weiter.
			sttWordCursor = sttWordCursor + 1;
			paintSttProgress();
			scrollToSttPosition();
		} else if (isFinal !== false && Date.now() - lastSpeechTime < 1500 && spokenWords.length >= 2) {
			// Kein sicherer Treffer, aber es wird gerade gesprochen: sanft weiterlaufen, höchstens
			// so weit wie gesprochen wurde (gedeckelt, damit ein langer Satz nicht weiterspringt).
			// Nur bei einem FINALEN Ergebnis: Zwischenergebnisse kommen mehrfach pro Sekunde, und
			// dieser Zweig zählt pro Aufruf, mit ihnen würde der Cursor durch das Skript rennen.
			var nudge = Math.max(1, Math.min(6, Math.round(spokenWords.length * 0.6)));
			sttWordCursor = Math.min(total, sttWordCursor + nudge);
			paintSttProgress();
			scrollToSttPosition();
		}
		// TRACKING (Tobias 2026-10-08): jede Runde festhalten — gehört / Trefferlauf / Cursor vorher
		// und nachher. So sieht man später Zeile für Zeile, ob und wie das Mitlaufen griff.
		// bestScore gab es nie: der Aufruf warf hier jedes Mal einen ReferenceError und das
		// Tracking-Log fiel still aus (2026-11-07). Der Trefferlauf heißt bestLen.
		//
		// GEDROSSELT (Tobias 2026-11-07): seit Zwischenergebnisse mitlaufen, kommt diese Funktion
		// viele Male pro Sekunde. Jeder Aufruf schickt eine POST-Anfrage, darum wird nur
		// protokolliert, wenn der Cursor sich bewegt hat, und ein Stehenbleiben höchstens einmal
		// pro Sekunde. Die Diagnose bleibt, die Leitung bleibt ruhig.
		if (before !== sttWordCursor || Date.now() - lastFollowLogAt > 1000) {
			lastFollowLogAt = Date.now();
			logFollow(spokenWords.join(' '), bestLen, before, sttWordCursor, currentLineText());
		}
	}

	// Der sichtbare Text der Zeile, in der der Cursor gerade steht (für das Log).
	function currentLineText() {
		for (var i = 0; i < sttLinePositions.length; i++) {
			var lp = sttLinePositions[i];
			if (lp.startIdx >= 0 && sttWordCursor > lp.startIdx && sttWordCursor <= lp.endIdx) {
				return (lp.el && lp.el.textContent) ? lp.el.textContent.trim() : '';
			}
		}
		return '';
	}

	// Paint every recognized word (green) and highlight the current line. Toggle-gated.
	function paintSttProgress() {
		var $view = $('#wiPrompterView');
		if (!$view.length) return;
		if ($sttMarked && $sttMarked.length) { $sttMarked.removeClass('wi-stt-done'); }
		$sttMarked = $view.find('.wi-word[data-wi]').filter(function () {
			return parseInt(this.getAttribute('data-wi'), 10) < sttWordCursor;
		});
		if (wordMarkOn && $sttMarked.length) { $sttMarked.addClass('wi-stt-done'); }
	}

	// ── KONTINUIERLICHES SCROLLEN (Tobias 2026-10-08) ────────────────────────────────────────
	//
	// Vorher: die view wurde bei jedem Treffer mit animate() auf eine neue Zeile "geworfen" — das
	// wirkte wie Springen. Best practice (PromptSmart VoiceTrack, Speakflow Flow): der Text läuft
	// WEICH mit, angetrieben von der erkannten Position, und HÄLT AN, wenn der Sprecher pausiert.
	//
	// So läuft es jetzt: eine requestAnimationFrame-Schleife zieht die aktuelle Scrollposition mit
	// einer GESCHWINDIGKEIT auf die Zielposition zu — schneller, wenn der Marker weiter vorne ist
	// (der Sprecher ist voraus), langsamer, wenn er nah dran ist. Ohne neuen erkannten Input hält
	// sie an (Pause), und fährt wieder an, sobald Sprache kommt.
	var scrollRAF = null;
	var scrollTargetY = null;

	function sttTargetScrollY() {
		var $view = $('#wiPrompterView');
		if (!$view.length) return null;
		// Zeile am Cursor bestimmen.
		var targetLine = null;
		for (var i = 0; i < sttLinePositions.length; i++) {
			var lp = sttLinePositions[i];
			if (lp.startIdx >= 0 && sttWordCursor > lp.startIdx && sttWordCursor <= lp.endIdx) {
				targetLine = lp.el;
				break;
			}
		}
		if (!targetLine) {
			// No line for the cursor (yet): aim for the end, but clamped to what can actually be
			// scrolled, so the loop reaches its target instead of pushing against the end.
			var fallbackEl = $view[0];
			return Math.max(0, fallbackEl.scrollHeight - fallbackEl.clientHeight);
		}
		$view.find('.wi-stt-current').removeClass('wi-stt-current');
		$(targetLine).addClass('wi-stt-current');
		// DIE AKTUELLE ZEILE STEHT GANZ OBEN (Tobias 2026-10-08). Grund: der Sprecher liest die
		// folgende Zeile voraus, bevor er sie sagt — so kann er betonen, statt Wort für Wort
		// abzulesen. Deshalb ist die gerade gelesene Zeile die OBERSTE sichtbare Zeile, der weiter
		// unten stehende Text ist der Vorlauf.
		//
		// VORLAUF PRÜFEN (Tobias 2026-11-07: "wer zügig liest, ist immer in der letzten sichtbaren
		// Zeile"). Ganz oben stehen heißt: darunter sind noch viewH − lineH Pixel. Das trägt nur,
		// wenn dort mindestens DREI Zeilen Platz haben. In einer flachen Lesebox (Telefon 132px,
		// große Schrift) trägt es nicht, dann rückt die aktive Zeile in die Mitte, damit die
		// nächsten Zeilen sichtbar sind. Nie über den Textanfang hinaus (Deckel: targetY).
		var el = $view[0];
		var lineRect = targetLine.getBoundingClientRect();
		var viewRect = el.getBoundingClientRect();
		var targetY = lineRect.top - viewRect.top + el.scrollTop;
		var lineH = lineRect.height || 24;
		var roomBelow = el.clientHeight - lineH;
		var topGap = 6; // few pixels of air so the top edge does not stick to the frame
		// Measured on QA 2026-11-07 (390x844 and 1280x900, box 186 px, paragraph 90 px): asking
		// for THREE lines below pushed the active paragraph to the middle every time and left
		// exactly ONE line visible below (top=93, linesVisibleBelow=1), while top placement showed
		// five (top=6). So centre only when less than one full line fits below; otherwise the
		// active line stays at the top and everything under it is the lookahead the host reads
		// ahead from.
		if (roomBelow < lineH) {
			topGap = Math.min(targetY, Math.max(topGap, Math.round(roomBelow / 2)));
		}
		var maxY = Math.max(0, el.scrollHeight - el.clientHeight);
		return Math.max(0, Math.min(maxY, targetY - topGap));
	}

	function scrollToSttPosition() {
		// Nur die ZIELPOSITION neu setzen; die Schleife fährt weich dorthin. Kein animate() mehr,
		// kein harter Sprung.
		scrollTargetY = sttTargetScrollY();
		startScrollLoop();
	}

	function stopScrollLoop() {
		if (scrollRAF) { cancelAnimationFrame(scrollRAF); scrollRAF = null; }
	}

	// ── Weiches Scrollen für JEDE Bewegung (Tobias 2026-10-08) ────────────────────────────────
	// Pfeiltasten, Prev/Next und Beat-Wechsel sollen NICHT springen, sondern wie mit der Maus sanft
	// scrollen — ein durchgehender Fluss. Eine eigene Easing-Schleife, damit sie auch ohne Mikrofon
	// läuft (die STT-Schleife ist ans Zuhören gebunden).
	var manualRAF = null;
	var manualTargetY = null;
	function smoothScrollTo(y) {
		var el = document.getElementById('wiPrompterView');
		if (!el) return;
		var maxY = Math.max(0, el.scrollHeight - el.clientHeight);
		manualTargetY = Math.max(0, Math.min(maxY, y));
		if (manualRAF) return;
		function step() {
			manualRAF = null;
			var cur = el.scrollTop;
			var diff = manualTargetY - cur;
			if (Math.abs(diff) < 0.5) { manualTargetY = null; return; }
			var stepPx = Math.max(0.5, Math.min(12, Math.abs(diff) * 0.18));
			el.scrollTop = cur + (diff > 0 ? stepPx : -stepPx);
			manualRAF = requestAnimationFrame(step);
		}
		manualRAF = requestAnimationFrame(step);
	}
	// Pfeiltasten: um sanft eine Zeile weiter/ zurück (nicht 90px-Sprung).
	function smoothScrollBy(deltaPx) {
		var el = document.getElementById('wiPrompterView');
		if (!el) return;
		var base = (manualTargetY == null) ? el.scrollTop : manualTargetY;
		smoothScrollTo(base + deltaPx);
	}

	// Die Schleife läuft, SOLANGE das Mikrofon an ist (Tobias 2026-10-08: "Das Mikrofon bleibt die
	// ganze Zeit an"). Sie bewegt nur dann nichts, wenn gerade KEIN neuer erkannter Text kam
	// (Pause/Suchen) — und fährt von selbst wieder an, sobald Sprache kommt. Kein Neustart nötig.
	function startScrollLoop() {
		if (scrollRAF) { return; }
		var $view = $('#wiPrompterView');
		if (!$view.length) { return; }
		var el = $view[0];

		function step() {
			scrollRAF = null;
			if (!sttOn || !followMode) { return; } // Mikro aus / Follow aus -> Schleife endet ganz
			// Ohne neuen erkannten Text: nichts tun, aber die Schleife am Leben lassen (idle), damit
			// sie beim nächsten Input sofort wieder weich weiterzieht — kein harter Neustart.
			var idle = Date.now() - Math.max(lastSpeechTime, lastHeardAt);
			if (scrollTargetY != null && idle <= 1200) {
				var cur = el.scrollTop;
				var diff = scrollTargetY - cur;
				if (Math.abs(diff) < 1) {
					scrollTargetY = null;
				} else {
					// AUFHOLEN STATT AUSKLINGEN (Tobias 2026-11-07: "vorlesen hängt hinterher").
					// Der alte Faktor 0.10 ließ die Reststrecke exponentiell ausklingen: 45px
					// brauchten rund eine halbe Sekunde, 400px über eine Sekunde. Jetzt schließt
					// ein Schritt die Strecke in wenigen Bildern (eine Zeile unter 120ms, 400px
					// unter 250ms), mindestens 2px pro Bild, damit er am Ende nicht kriecht.
					// Nie mehr als die Reststrecke: kein Überschwingen, kein harter Sprung.
					var stepPx = Math.max(2, Math.min(120, Math.abs(diff) * 0.55));
					if (stepPx > Math.abs(diff)) { stepPx = Math.abs(diff); }
					el.scrollTop = cur + (diff > 0 ? stepPx : -stepPx);
				}
			}
			scrollRAF = requestAnimationFrame(step);
		}
		scrollRAF = requestAnimationFrame(step);
	}

	function updateSttSilence() {
		var now = Date.now();
		var elapsed = now - lastSpeechTime;
		var $status = $('#wiPrompterSttStatus');

		if (sttOn && followMode && elapsed > 2500) {
			// Paused due to silence
			$status.removeClass('is-active is-loading is-error').addClass('is-paused');
			$status.text(T.stt_paused || 'Paused — waiting for speech...');
			if (C.icons && C.icons['circle-pause']) {
				$status.html(C.icons['circle-pause'] + ' ' + $status.html());
			}
		} else if (sttOn) {
			$status.removeClass('is-paused is-loading is-error').addClass('is-active');
			// text() first so the label stays escaped, then prepend the shipped icon markup.
			$status.text(T.stt_listening || 'Listening...');
			if (C.icons && C.icons.mic) {
				$status.html(C.icons.mic + ' ' + $status.html());
			}
		}
	}

	function resetSttPosition() {
		sttWordCursor = 0;
		scrollTargetY = null;
		sttFollowTailText = '';
		stopScrollLoop();
		var $view = $('#wiPrompterView');
		$view.find('.wi-stt-current').removeClass('wi-stt-current');
		$view.find('.wi-word.wi-stt-done').removeClass('wi-stt-done');
		$sttMarked = null;
	}

	// ── Speech-to-Text ──
	function speechSupported() {
		return !!(window.SpeechRecognition || window.webkitSpeechRecognition);
	}

	// S3/S4 (Plan spracheingabe.md, §5a): VOR und NACH dem Klick nennt die Flaeche den Grund
	// aus der einen Satzquelle. Diese Flaeche bietet nur live an. Welche Ursache gilt,
	// entscheidet das gemeinsame Modul: der Fehlercode des Recognizers nennt sie fuer diesen
	// Versuch (wiVoice.causeForError), sonst misst wiVoice.guide() den Zustand. Hier wird nur
	// angezeigt.
	function voiceHintText(cause) {
		var voice = window.wiVoice;
		if (!voice || 'function' !== typeof voice.hint || !cause) { return ''; }
		var hints = (C.translations && C.translations.voice_hints) ? C.translations.voice_hints : {};
		return voice.hint(cause, hints);
	}
	function sttShowCause(cause) {
		var text = cause ? voiceHintText(cause) : '';
		if (text) { setSttStatus(text, 'is-error'); }
		return text;
	}
	function sttShowErrorCode(code) {
		var voice = window.wiVoice;
		var cause = (voice && 'function' === typeof voice.causeForError) ? voice.causeForError(code) : '';
		if (cause) { return sttShowCause(cause); }
		// Kein Code (etwa ein werfendes new SR() oder start()): das Modul misst den Zustand.
		// Findet es keine Ursache, bleibt Satz 7: ein Fehlstart hat immer einen Grund, und
		// "Mic blocked" ohne Satz waere eine leere Meldung.
		if (voice && 'function' === typeof voice.guide) {
			voice.guide().then(function (guide) {
				sttShowCause(guide.cause || 'no-service');
			});
		}
		return '';
	}
	// Kein Recognizer im Browser: die Aufnahme traegt dann allein (record-only) oder gar nichts
	// (none). Dieselbe Regel wie §5a, ohne die Aufnahme totzusagen, wenn sie lebt.
	function sttShowNoRecognizer() {
		var voice = window.wiVoice;
		if (voice && 'function' === typeof voice.can && voice.can('record')) {
			return sttShowCause('record-only');
		}
		return sttShowCause('none');
	}

	function applyVoiceGuide() {
		var voice = window.wiVoice;
		if (!voice || 'function' !== typeof voice.guide) { return; }
		voice.guide().then(function (guide) {
			var $btn = $('#wiPrompterMic');
			if (!$btn.length) { return; }
			var hint = voiceHintText(guide.cause);
			// 'no-service' ist voruebergehend: Satz 7b sagt "starte das Diktat neu", also bleibt
			// der Knopf dafuer offen und der Klick probiert es erneut. Jede andere Sperre ist
			// hart, dort ist der Knopf zu.
			var retryable = guide.cause === 'no-service';
			if (!guide.live && !retryable) {
				$btn.attr('disabled', 'disabled');
				if (hint) {
					$btn.attr('title', hint).attr('aria-label', hint);
				}
				sttShowCause(guide.cause);
				return;
			}
			$btn.removeAttr('disabled');
			if (!guide.live && hint) {
				$btn.attr('title', hint).attr('aria-label', hint);
				sttShowCause(guide.cause);
			}
		});
	}

	function sttMatchTranscript() {
		var t = (lastTranscript || '').toLowerCase();
		if (!t) return;
		for (var i = 0; i < beatsOrder.length; i++) {
			var b = beatsOrder[i];
			if (!b.arg || fired[b.seg]) continue;
			var needle = String(b.arg).toLowerCase();
			if (needle.length >= 3 && t.indexOf(needle) !== -1) {
				fireBeat(b);
				setCurrent(b.seg);
				scrollBeatIntoView(b.seg);
				lastTranscript = '';
				return;
			}
		}
		if (t.indexOf('next') !== -1 || t.indexOf('weiter') !== -1) {
			var nxt = nextUnfired();
			if (nxt) { goToIndex(beatsOrder.indexOf(nxt)); lastTranscript = ''; }
		}
	}

	function showMicState(state) {
		var $btn = $('#wiPrompterMic');
		$btn.removeClass('is-active is-loading is-error');
		// DER KNOPF SAGT, WAS ER TUT UND WIE ER STEHT (Tobias 2026-11-07: "das Icon wirkt rot,
		// auch wenn das Mikro aus ist"). Vier Zustände, jeder mit eigener Beschriftung; Farbe,
		// Icon und Text sagen dasselbe, und aria-label/title sprechen den Zustand mit, damit
		// Screenreader und Hover nicht etwas anderes behaupten als das Auge sieht. Rot ist
		// ausschließlich der Fehlerzustand.
		var label = T.mic_off || 'Mic off';
		if (state === 'active') {
			$btn.addClass('is-active').attr('aria-pressed', 'true');
			label = T.mic_on || 'Mic on';
		} else if (state === 'loading') {
			$btn.addClass('is-loading').attr('aria-pressed', 'false');
			label = T.mic_starting || 'Starting...';
		} else if (state === 'error') {
			$btn.addClass('is-error').attr('aria-pressed', 'false');
			label = T.mic_blocked || 'Mic blocked';
		} else {
			$btn.attr('aria-pressed', 'false');
		}
		$btn.find('.wi-prompter-mic-label').text(label);
		$btn.attr('aria-label', label).attr('title', label);
		// Den Start-Knopf der mobilen Leiste mitziehen (Tobias 2026-10-09): an/aus sichtbar.
		try { $(window).trigger('wi:prompter:stt', [state === 'active']); } catch (e) {}
	}

	function setSttStatus(msg, cls) {
		var $status = $('#wiPrompterSttStatus');
		$status.removeClass('is-active is-paused is-loading is-error');
		if (cls) $status.addClass(cls);
		$status.text(msg);
	}

	// LIVE-ANZEIGE der Erkennung (Tobias 2026-10-07): das, was das Web Speech gerade als Text
	// liefert — wörtlich, inkl. Zwischenergebnisse. Nur eine Anzeige; schreibt nichts ins Skript.
	function showHeard(text) {
		var el = document.getElementById('wiPrompterHeardText');
		if (el) { el.textContent = text || ''; }
		// GRÜNER SCHIEBER (Tobias 2026-10-09): zeigt dem Sprecher, ob er gut ankommt. Grün = es kam
		// gerade Text an (gut erkannt), Grau = kurze Pause. So sieht man ohne Fachwissen, ob das
		// Sprechen "trägt".
		var fill = document.getElementById('wiPrompterHeardMeterFill');
		if (fill) {
			if (text && text.length) {
				fill.style.width = Math.min(100, 30 + text.length * 4) + '%';
				fill.classList.add('is-hot');
			} else {
				fill.style.width = '8%';
				fill.classList.remove('is-hot');
			}
		}
	}

	// TRACKING-LOG (Tobias 2026-10-08: "Du musst noch mehr tracken … was ich sage UND wie dein
	// Scrollen ist"). Jede Zeile hält BEIDE Seiten fest: was die Erkennung gehört hat, und wie der
	// Prompter darauf reagiert hat — Cursor vorher/nachher, Trefferlauf, Fortschritt in Wörtern,
	// die aktuelle Zeile. Nur so kann man nebeneinanderlegen, ob der Gastgeber falsch liest oder das
	// Mitlaufen hängt. Gedrosselt (~1/2 s) an den Server; immer auch in die Browser-Konsole.
	var heardLog = [];
	var heardLogTimer = null;
	// Last time the follow line was written to the log. Interim results call the follow many
	// times per second; without this the diagnostic POST would fire as often.
	var lastFollowLogAt = 0;
	var sttDiag = { lastHeard: '', lastAdvance: 0, stalls: 0, jumps: 0, ticks: 0, startedAt: Date.now() };

	function logHeard(text) {
		heardLog.push(text);
		if (heardLogTimer) { return; }
		heardLogTimer = setTimeout(function () {
			heardLogTimer = null;
			var batch = heardLog.splice(0, heardLog.length);
			if (!batch.length) { return; }
			postSttLog({ kind: 'heard', lines: batch });
			try { if (window.console && console.log) { console.log('[WI Prompter · gehört]', batch.join(' | ')); } } catch (e) {}
		}, 500);
	}

	// Eine Treffer-Zeile: HÖRTE x -> Trefferlauf n Wörter -> Cursor a→b (Fortschritt +d) -> Zeile z.
	function logFollow(heard, matched, before, after, lineText) {
		sttDiag.ticks++;
		if (after > before) { sttDiag.lastAdvance = Date.now(); } else { sttDiag.stalls++; }
		if (after - before > 40) { sttDiag.jumps++; }
		var rec = {
			kind: 'follow',
			heard: String(heard || '').slice(0, 200),
			matched: matched,
			from: before,
			to: after,
			delta: after - before,
			word: (sttWords[after - 1] && sttWords[after - 1].word) ? sttWords[after - 1].word : '',
			line: String(lineText || '').slice(0, 80),
			total: sttWords.length
		};
		postSttLog({ kind: 'follow', lines: [JSON.stringify(rec)] });
		try {
			if (window.console && console.log) {
				console.log('[WI Prompter · scroll]', 'hörte=' + rec.heard, '| Treffer=' + matched,
					'| Cursor ' + before + '→' + after + ' (+' + rec.delta + ')',
					'| Wort="' + rec.word + '"');
			}
		} catch (e) {}
	}

	function postSttLog(payload) {
		if (!C.stt_log_url) { return; }
		var body = { action: 'wi_prompter_stt_log', webinar_id: C.webinar_id || 0 };
		if (payload.kind === 'follow') {
			body.follow = (payload.lines || []).slice(0, 20);
		} else {
			body.lines = (payload.lines || []).slice(0, 50);
		}
		try {
			// X-WP-Nonce ist PFLICHT (Tobias 2026-10-08): ohne ihn beantwortet WordPress den
			// REST-Aufruf mit 401 (im Log sichtbar als "Failed to load resource: 401"), und das
			// Tracking kam nie an. Derselbe wp_rest-Nonce wie beim Admin-Presence-Aufruf.
			var headers = { 'Content-Type': 'application/json' };
			if (C.admin_presence_nonce) { headers['X-WP-Nonce'] = C.admin_presence_nonce; }
			fetch(C.stt_log_url, {
				method: 'POST',
				headers: headers,
				body: JSON.stringify(body),
				credentials: 'same-origin',
				keepalive: true
			});
		} catch (e) {}
	}

	function releaseSttStream() {
		if (sttStream) {
			try { sttStream.getTracks().forEach(function (t) { try { t.stop(); } catch (e) {} }); } catch (e) {}
			sttStream = null;
		}
	}

	function stopStt() {
		if (silenceTimeout) {
			clearInterval(silenceTimeout);
			silenceTimeout = null;
		}
		if (sttRestartTimer) {
			clearTimeout(sttRestartTimer);
			sttRestartTimer = null;
		}
		if (sttRec) {
			try { sttRec.onresult = null; } catch (e) {}
			try { sttRec.onerror = null; } catch (e) {}
			try { sttRec.onend = null; } catch (e) {}
			try { sttRec.stop(); } catch (e) {}
			sttRec = null;
		}
		// Kontinuierliches Scrollen anhalten, wenn das Mikrofon aus geht (Tobias 2026-10-08).
		scrollTargetY = null;
		sttFollowTailText = '';
		stopScrollLoop();
		// Release the microphone: without this every prompter-mic start leaves a live track
		// (the browser keeps showing "recording"), one per start.
		releaseSttStream();
		// Abandon any start whose getUserMedia promise is still pending (session token).
		sttSession++;
		sttStarting = false;
		sttOn = false;
		sttLastError = '';
		showMicState('off');
		setSttStatus('', '');
	}

	// One recognizer session. The recognizer is rebuilt for every restart: an ended
	// SpeechRecognition object throws InvalidStateError on a second start(), and the old code
	// called start() again on the very same object — the session then died silently while the
	// mic button stayed green. lastTranscript/lastSpeechTime live on the module, so no text is
	// lost when the object is replaced.
	function startSttRecognizer() {
		var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
		if (!SR) {
			showMicState('error');
			sttShowNoRecognizer();
			releaseSttStream();
			return;
		}
		var rec;
		try {
			rec = new SR();
		} catch (e) {
			showMicState('error');
			sttShowErrorCode('');
			sttOn = false;
			releaseSttStream();
			return;
		}
		// Sprache der Erkennung (Tobias 2026-10-07): Ein deutsches Webinar MUSS deutsch erkannt
		// werden — der alte Rückfall auf die Admin-Sprache (C.lang, z. B. en_US) ließ Sprache auf
		// Englisch laufen ("Mexicans list of storage of English"). Neue Reihenfolge:
		//   1) die ausdrückliche Wahl im Dropdown,
		//   2) die Sprache des WEBINARS (C.webinar_lang, z. B. "de"),
		//   3) die Admin-/Browsersprache als letzter Notnagel.
		var selLang = $('#wiPrompterLang').val();
		var webinarLang = (C.webinar_lang || '').trim();
		rec.lang = selLang || webinarLang || C.lang || (navigator.language || 'en-US');
		rec.continuous = true;
		rec.interimResults = true;
		sttRec = rec;

		rec.onresult = function (e) {
			var s = '';
			var interim = '';
			var live = ''; // interim + final, for the on-screen readout
			for (var i = e.resultIndex; i < e.results.length; i++) {
				live += e.results[i][0].transcript + ' ';
				if (e.results[i].isFinal) {
					s += e.results[i][0].transcript + ' ';
					lastSpeechTime = Date.now();
				} else {
					interim += e.results[i][0].transcript + ' ';
				}
			}
			// LIVE-ANZEIGE (Tobias 2026-10-07): zeige wörtlich, was erkannt wurde — auch die
			// Zwischenergebnisse. Nur zum Vergleichen beim Testen (falsch gelesen vs. falsch erkannt).
			showHeard((live || '').trim());
			lastTranscript = s;
			if (s) { logHeard(s.trim()); }
			sttMatchTranscript();
			// ZWISCHENERGEBNISSE MITNEHMEN (Tobias 2026-11-07: "vorlesen hängt hinterher").
			// Beim flüssigen Lesen finalisiert Chrome erst nach einer Sprechpause; bis dahin war
			// `s` leer, sttFollowText bekam nichts, und der Marker lief in Schüben. Jetzt geht der
			// LAUFENDE Text mit: der kurze finale Rest als Anker plus das aktuelle Zwischenergebnis.
			// Doppelt zählen kann dabei nichts: sttWordCursor läuft nur vorwärts.
			lastHeardAt = Date.now();
			if (!s && !interim) { return; }
			var followText = sttFollowTail(s, interim);
			if (followText) { sttFollowText(followText, !!s); }
		};
		rec.onerror = function (e) {
			var code = (e && e.error) ? e.error : '';
			// aborted = we stopped it ourselves (stopStt) or the recognizer was replaced — not an error.
			if (code === 'aborted') { return; }
			if (code === 'no-speech') {
				// Transient silence: the recognizer ends itself, onend restarts it. Not an error.
				updateSttSilence();
				return;
			}
			if (code === 'not-allowed' || code === 'service-not-allowed') {
				// Permission denied or the browser refuses the service outright. Stay off until the
				// host clicks again — restarting would only produce the same refusal in a loop.
				sttOn = false;
				sttLastError = code;
				showMicState('error');
				sttShowErrorCode(code);
				releaseSttStream();
				return;
			}
			// network / audio-capture / anything else: without this the onend handler restarted the
			// recognizer immediately and forever — a silent start→error→end→start loop while the
			// button looked healthy. Remember the failure so onend stops instead of looping.
			sttOn = false;
			sttLastError = code || 'error';
			showMicState('error');
			sttShowErrorCode(code);
			releaseSttStream();
		};
		rec.onend = function () {
			if (sttRec !== rec) { return; }
			// Restart only when the host still wants it AND the last run did not fail — the error
			// path above owns the message, this path owns the normal browser-side silence end.
			if (sttOn && !sttLastError) {
				if (sttRestartTimer) { clearTimeout(sttRestartTimer); }
				sttRestartTimer = setTimeout(function () {
					sttRestartTimer = null;
					if (sttOn && !sttLastError) { startSttRecognizer(); }
				}, 250);
			}
		};
		try {
			rec.start();
		} catch (e) {
			sttOn = false;
			sttLastError = 'start';
			showMicState('error');
			sttShowErrorCode('');
			sttRec = null;
			releaseSttStream();
		}
	}

	function startStt() {
		// A second start while a start is still pending would open a second recognizer and orphan
		// the first. Ignore it until the first one settles.
		if (sttStarting) { return; }
		// Satz 7b sagt "starte das Diktat neu" — darum faellt der Probe-Cache hier, sonst bliebe
		// eine einmal falsche Messung fuer die ganze Seitenlebensdauer stehen (Plan §5a).
		if (window.wiVoice && 'function' === typeof window.wiVoice.reset) {
			window.wiVoice.reset();
		}
		stopStt();

		showMicState('loading');
		setSttStatus((T.stt_starting || 'Starting microphone...'), 'is-loading');

		if (!speechSupported()) {
			showMicState('error');
			sttShowNoRecognizer();
			return;
		}

		// sttOn is set only in begin(), NOT here: between now and then lies the getUserMedia
		// permission dialog, which can stay open for seconds. sttOn=true in that window made the
		// next click take the "stop" branch (stopStt), while the still-pending promise resolved
		// afterwards and started a recognizer anyway — green button, "Listening…", but sttOn=false:
		// no auto-scroll and no restart, i.e. a silent dead mic. The session token closes that hole:
		// every start gets a number, stopStt() bumps it, and a late begin() of an abandoned start
		// sees a stale number and does nothing.
		var session = ++sttSession;
		sttLastError = '';
		sttStarting = true;

		var begin = function () {
			// Abandoned by a stop/restart while getUserMedia was pending — drop this start whole.
			if (session !== sttSession) {
				releaseSttStream();
				return;
			}
			sttStarting = false;
			sttLastError = '';
			sttOn = true;
			showMicState('active');
			setSttStatus((T.stt_listening || 'Listening...'), 'is-active');
			startSttRecognizer();
			if (silenceTimeout) { clearInterval(silenceTimeout); }
			silenceTimeout = setInterval(updateSttSilence, 1000);
		};

		// The recognizer opens the microphone itself — requiring getUserMedia FIRST aborted the
		// whole feature whenever that permission was denied, even though SpeechRecognition would
		// have worked. So: when getUserMedia is available we ask for the stream only to keep the
		// browser's "recording" indicator honest; when it is missing or refused we still start the
		// recognizer. Its own onerror then reports the truth (denied → blocked, network → unavailable).
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			begin();
			return;
		}
		navigator.mediaDevices.getUserMedia({ audio: true })
			.then(function (stream) {
				// Held so stopStt() can release the microphone again.
				sttStream = stream;
				begin();
			})
			.catch(function () {
				// Permission refused or no device: let the recognizer try anyway — it reports the
				// real reason itself, and a working recognizer must not be blocked by this.
				begin();
			});
	}

	// ── Side rail ──
	function renderBeatRail() {
		var $rail = $('#wiPrompterBeats');
		$rail.empty();
		var any = false;
		$('.wi-prompter-beat').each(function () {
			var beat = $(this).data('beat');
			if (!beat) return;
			any = true;
			$rail.append(buildScoreItem(beat, $(this).hasClass('wi-prompter-fired')));
		});
		if (!any) {
			$rail.html('<div class="wi-prompter-beats-empty">' + $('<div>').text(T.no_beats || '').html() + '</div>');
		}
	}

	function buildScoreItem(beat, isFired) {
		var s = scores[beat.seg] || { thumbs_up: 0, thumbs_down: 0, poll_votes: 0, poll_choices: {}, cta_clicks: 0, hovers: 0, clicks: 0 };
		var total = (s.thumbs_up || 0) + (s.thumbs_down || 0) + (s.poll_votes || 0) + (s.cta_clicks || 0) + (s.hovers || 0) + (s.clicks || 0);
		var $item = $('<div class="wi-prompter-score-item" data-seg="' + beat.seg + '"></div>');
		$item.data('beat', beat);
		$('<div class="wi-prompter-score-head"></div>')
			.append($('<span class="wi-prompter-beat-label"></span>').text(kindLabel(beat.kind)))
			.append($('<span class="wi-prompter-heat" data-seg="' + beat.seg + '"></span>'))
			.append($('<span class="wi-prompter-score-ts"></span>'))
			.appendTo($item);
		var $grid = $('<div class="wi-prompter-score-grid"></div>').appendTo($item);
		$('<span>Thumbs ▲</span>').appendTo($grid);
		$('<b class="wi-prompter-score-thumbs-up">' + (s.thumbs_up || 0) + '</b>').appendTo($grid);
		$('<span>Thumbs ▼</span>').appendTo($grid);
		$('<b class="wi-prompter-score-thumbs-down">' + (s.thumbs_down || 0) + '</b>').appendTo($grid);
		if (beat.kind === 'poll') {
			$('<span>Poll votes</span>').appendTo($grid);
			$('<b class="wi-prompter-score-poll">' + (s.poll_votes || 0) + '</b>').appendTo($grid);
		}
		if (beat.kind === 'cta') {
			$('<span>CTA clicks</span>').appendTo($grid);
			$('<b class="wi-prompter-score-cta">' + (s.cta_clicks || 0) + '</b>').appendTo($grid);
		}
		if (beat.kind === 'slide') {
			$('<span>Hovered</span>').appendTo($grid);
			$('<b class="wi-prompter-score-hovers">' + (s.hovers || 0) + '</b>').appendTo($grid);
			$('<span>Details opened</span>').appendTo($grid);
			$('<b class="wi-prompter-score-clicks">' + (s.clicks || 0) + '</b>').appendTo($grid);
		}
		$('<span class="wi-prompter-score-total">Total</span>').appendTo($grid);
		$('<b class="wi-prompter-score-total">' + total + '</b>').appendTo($grid);
		setHeatEl($item.find('.wi-prompter-heat'), heatFor(beat.seg));
		if (skipped[beat.seg]) {
			$item.find('.wi-prompter-score-ts').text(T.skipped || 'Skipped');
		}
		return $item;
	}

	function applyScore(payload) {
		var seg = payload.segment || '__global__';
		scores[seg] = payload.scores || {};
		var $item = $('.wi-prompter-score-item[data-seg="' + seg + '"]');
		if (!$item.length) {
			var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
			var beat = $beat.data('beat');
			if (beat) {
				$('#wiPrompterBeats').prepend(buildScoreItem(beat, $beat.hasClass('wi-prompter-fired')));
			}
		} else {
			var s = scores[seg];
			var total = (s.thumbs_up || 0) + (s.thumbs_down || 0) + (s.poll_votes || 0) + (s.cta_clicks || 0) + (s.hovers || 0) + (s.clicks || 0);
			$item.find('.wi-prompter-score-thumbs-up').text(s.thumbs_up || 0);
			$item.find('.wi-prompter-score-thumbs-down').text(s.thumbs_down || 0);
			$item.find('.wi-prompter-score-poll').text(s.poll_votes || 0);
			$item.find('.wi-prompter-score-cta').text(s.cta_clicks || 0);
			$item.find('.wi-prompter-score-hovers').text(s.hovers || 0);
			$item.find('.wi-prompter-score-clicks').text(s.clicks || 0);
			$item.find('.wi-prompter-score-total').last().text(total);
		}
		updateHeat(seg);
	}

	// ── Socket ──
	function connectSocket() {
		if (!window.io || !C.node_socket_base_url) return;
		var socket = window.io(C.node_socket_base_url, {
			transports: ['websocket', 'polling'],
			auth: { token: C.node_socket_token || '', license_token: C.node_license_token || '' }
		});
		socket.on('connect', function () {
			socket.emit('authenticate', { webinar_id: C.webinar_id, site_key: C.site_key || '', user_role: 'admin' });
			socket.emit('join_webinar', { webinar_id: C.webinar_id, site_key: C.site_key || '' });
		});
		socket.on('wi_engagement', function (payload) {
			if (!payload) return;
			applyScore(payload);
		});
		return socket;
	}

	// ── Live-room auto-close presence ──
	// While this console / room preview is open, stamp admin presence so the server-side
	// auto-close (inc/wi-auto-close-room.php) knows an admin/host is still in the room and
	// keeps the room from closing. Sends on open, then every minute while open.
	function adminPresenceBeat() {
		if (!C.admin_presence_url || !C.webinar_id) return;
		$.post(C.admin_presence_url, {
			webinar_id: C.webinar_id,
			_wpnonce: C.admin_presence_nonce || C.rate_nonce || ''
		});
	}

	// ── Mode toggle ──
	function setReadingMode(reading) {
		isReading = reading;
		$tab.removeClass('wi-prompter-mode-reading wi-prompter-mode-editing');
		$tab.addClass(reading ? 'wi-prompter-mode-reading' : 'wi-prompter-mode-editing');

		var $label = $('#wiPrompterModeToggle .wi-prompter-mode-label');
		$label.text(reading ? (T.edit || 'Edit') : (T.read || 'Read'));

		if (reading) {
			$('#wiPrompterFollow').prop('checked', followMode);
		}

		// Persist the choice only for the console tab — the room strip has no toggle, so it must not
		// overwrite the host's console preference either (toggling "Read" in the room would
		// otherwise flip the console to reading on its next load).
		if (!$tab.data('room-prompter')) {
			try {
				window.localStorage.setItem('wiPrompterMode_' + (C.webinar_id || ''), reading ? 'reading' : 'editing');
			} catch (e) {}
		}
	}

	// ── Größe vom Host (Tobias 2026-10-07) ──
	// Drei Griffe (rechts, unten, unten-rechts) ändern Breite/Höhe des Lesefensters. Gespeichert
	// per Kampagne; beim Öffnen wiederhergestellt. Kein Eingriff in Text/Modus/Beats.
	function setupPrompterResize() {
		var box = document.getElementById('wiPrompterReadBox');
		if (!box) return;
		var vp = document.getElementById('wiPrompterView');
		if (!vp) return;
		var lsKey = 'wiPrompterSize_' + (C.webinar_id || '');
		var fontPx = 20; // aktuelle Schriftgröße (px), Standard 20

		// Schriftgröße anwenden: die view erbt sie an die Zeilen (CSS: font-size der .wi-prompter-line
		// folgt der view, wenn sie per Inline gesetzt wird — wir setzen sie auf die view UND die
		// Zeilen, weil die Zeilen eine eigene font-size-Regel haben).
		function applyFont(px) {
			fontPx = Math.max(14, Math.min(48, Math.round(px)));
			vp.style.fontSize = fontPx + 'px';
			// Auch der Container der Wort-Spans erbt; die Zeilen-Regel überschreibt sonst.
			$('#wiPrompterView .wi-prompter-line').css('font-size', fontPx + 'px');
			var $r = document.getElementById('wiPrompterFontRange');
			if ($r) { $r.value = fontPx; }
		}

		// Gespeicherte Größe + Schrift anwenden (Tobias 2026-10-08: Breite, Höhe UND Schriftgröße
		// merken — "für gute und für schlechte Augen"). Die Breite setzt AUCH die readbox (und damit
		// die Mittelspalte), sonst würde die 720px-Spalte eine breitere Wahl abschneiden.
		var savedState = null;
		try {
			savedState = JSON.parse(window.localStorage.getItem(lsKey) || 'null');
		} catch (e) { savedState = null; }
		if (savedState) {
			if (savedState.w > 0) { vp.style.width = savedState.w + 'px'; box.style.width = savedState.w + 'px'; }
			if (savedState.h > 0) { vp.style.height = savedState.h + 'px'; vp.style.maxHeight = savedState.h + 'px'; }
			if (savedState.f > 0) { applyFont(savedState.f); }
		}

		function saveSize() {
			try {
				window.localStorage.setItem(lsKey, JSON.stringify({
					w: Math.round(vp.getBoundingClientRect().width),
					h: Math.round(vp.getBoundingClientRect().height),
					f: fontPx
				}));
			} catch (e) {}
		}

		// Der Griff rechts zieht die readbox (= Mittelspalte) mit, damit die Breite wirklich wächst.
		function applyWidth(px) {
			px = Math.max(240, Math.min(1600, px));
			vp.style.width = px + 'px';
			box.style.width = px + 'px';
		}

		// Schriftgröße-Schieber + / - (Tobias 2026-10-08). Live anwenden, am Ende speichern.
		var $range = $('#wiPrompterFontRange');
		if ($range.length) {
			$range.val(fontPx);
			$range.off('input.wiFont').on('input.wiFont', function () { applyFont(parseFloat(this.value)); });
			$range.off('change.wiFont').on('change.wiFont', saveSize);
		}
		$('#wiPrompterFontMinus').off('click.wiFont').on('click.wiFont', function () {
			applyFont(fontPx - 2); saveSize();
		});
		$('#wiPrompterFontPlus').off('click.wiFont').on('click.wiFont', function () {
			applyFont(fontPx + 2); saveSize();
		});

		function drag($h, axis) {
			$h.off('mousedown.wiResize').on('mousedown.wiResize', function (ev) {
				ev.preventDefault();
				var startX = ev.clientX, startY = ev.clientY;
				var rect = vp.getBoundingClientRect();
				var startW = rect.width, startH = rect.height;
				$h.addClass('is-dragging');
				$(document.body).addClass('wi-prompter-resizing');

				function move(e2) {
					if (axis === 'e' || axis === 'se') {
						applyWidth(startW + (e2.clientX - startX));
					}
					if (axis === 's' || axis === 'se') {
						var h = Math.max(80, Math.min(900, startH + (e2.clientY - startY)));
						vp.style.height = h + 'px';
						vp.style.maxHeight = h + 'px';
					}
					window.dispatchEvent(new Event('resize'));
				}
				function up() {
					$(document).off('mousemove.wiResize mouseup.wiResize');
					$h.removeClass('is-dragging');
					$(document.body).removeClass('wi-prompter-resizing');
					saveSize();
				}
				$(document).on('mousemove.wiResize', move).on('mouseup.wiResize', up);
			});
		}
		drag($('#wiPrompterResizeE'), 'e');
		drag($('#wiPrompterResizeS'), 's');
		drag($('#wiPrompterResizeSE'), 'se');
	}

	// ── MOBILE LEISTE (Tobias 2026-10-09) ─────────────────────────────────────────────────────
	// Auf dem Telefon ist oben nur: Start (Mikrofon an/aus), Pause, und zwei Burger-Menüs, hinter
	// denen der seltene Kram liegt (Load kit/Sprache/Follow/Words/Fire line · Schriftgröße).
	// Der Start-Knopf spiegelt den Mikrofon-Zustand; Pause hält das Mitlaufen an, ohne das Mikro
	// auszuschalten (Tobias: "das Mikrofon bleibt die ganze Zeit an").
	function setupPrompterMobileBar() {
		var $start = $('#wiPrompterMobileStart');
		if ($start.length) {
			$start.off('click.wiMobile').on('click.wiMobile', function () {
				// Denselben Weg wie der Mikrofon-Knopf — eine Wahrheit.
				$('#wiPrompterMic').trigger('click');
			});
		}
		$('#wiPrompterMobilePause').off('click.wiMobile').on('click.wiMobile', function () {
			// Pause = Mitlaufen aus, Mikrofon bleibt. Nochmal = wieder an.
			var $b = $(this);
			var paused = $b.toggleClass('is-paused').hasClass('is-paused');
			if (paused) {
				followMode = false;
				scrollTargetY = null;
				setSttStatus((T.stt_paused || 'Paused'), 'is-paused');
			} else {
				followMode = true;
				$('#wiPrompterFollow').prop('checked', true);
				if (sttOn) { setSttStatus((T.stt_listening || 'Listening…'), 'is-active'); }
			}
			$b.attr('aria-pressed', paused ? 'true' : 'false');
		});
		// Burger-Menüs: klappen die Werkzeugleiste bzw. die Schriftgröße ein/aus (nur die Anzeige).
		$('#wiPrompterMobileMenuA').off('click.wiMobile').on('click.wiMobile', function () {
			var open = $tab.toggleClass('wi-mbar-open-tools').hasClass('wi-mbar-open-tools');
			$(this).attr('aria-expanded', open ? 'true' : 'false');
		});
		$('#wiPrompterMobileMenuB').off('click.wiMobile').on('click.wiMobile', function () {
			var open = $tab.toggleClass('wi-mbar-open-size').hasClass('wi-mbar-open-size');
			$(this).attr('aria-expanded', open ? 'true' : 'false');
		});
		// Start-Knopf an den echten Mikrofon-Zustand koppeln (Start <-> Stop).
		$(window).off('wi:prompter:stt.wiMobile').on('wi:prompter:stt.wiMobile', function (e, on) {
			var on2 = !!on;
			$('#wiPrompterMobileStart').toggleClass('is-on', on2).attr('aria-pressed', on2 ? 'true' : 'false');
			var $lbl = $('#wiPrompterMobileStart .wi-prompter-mbtn-label');
			if ($lbl.length) {
				$lbl.text(on2 ? ($lbl.data('label-on') || 'Stop') : ($lbl.data('label-off') || 'Start'));
			}
		});
	}

	// ── ERKANNT-ZEILE (Tobias 2026-10-09) ────────────────────────────────────────────────────
	// Standardmäßig AN (man sieht, was man spricht). Das × blendet sie aus; die Wahl wird gemerkt.
	function setupHeardBar() {
		var $bar = $('#wiPrompterHeard');
		if (!$bar.length) return;
		var key = 'wiPrompterHeardOn_' + (C.webinar_id || '');
		var on = true;
		try {
			var v = window.localStorage.getItem(key);
			if (v === '0') { on = false; }
		} catch (e) {}
		$bar.toggle(on);
		$('#wiPrompterHeardHide').off('click.wiHeard').on('click.wiHeard', function () {
			$bar.hide();
			try { window.localStorage.setItem(key, '0'); } catch (e) {}
		});
	}

	// ── Bootstrap ──
	function init() {
		// The room strip has no reading/editing toggle, so it always reads — never inherit an
		// "editing" choice the host made in the console tab: the room renders `data-room-prompter`
		// and would otherwise start with the textarea open and no way back (no #wiPrompterModeToggle
		// there). The console tab keeps its remembered preference.
		if ($tab.data('room-prompter')) {
			isReading = true;
		} else {
			// Restore mode preference
			try {
				var saved = window.localStorage.getItem('wiPrompterMode_' + (C.webinar_id || ''));
				if (saved === 'reading') isReading = true;
				else if (saved === 'editing') isReading = false;
			} catch (e) {}
		}
		setReadingMode(isReading);

		// Typing re-render is DEBOUNCED (Prüfer-Fund 4, 2026-10-06): render() now builds one span
		// per word, so re-rendering on every keystroke made a long script lag while editing. Wait
		// for a short typing pause instead. The final value is always rendered (trailing call).
		var $source = $('#wiPrompterSource');
		if (sourceRenderTimer) { clearTimeout(sourceRenderTimer); sourceRenderTimer = null; }
		$source.off('input.wiPrompter').on('input.wiPrompter', function () {
			if (sourceRenderTimer) { clearTimeout(sourceRenderTimer); }
			sourceRenderTimer = setTimeout(function () {
				sourceRenderTimer = null;
				render($('#wiPrompterSource').val(), { keepBeatState: true });
			}, 300);
		});
		$('#wiPrompterLoadKit').off('click.wiPrompter').on('click.wiPrompter', function () {
			$('#wiPrompterSource').val(C.initial_script || '');
			render($('#wiPrompterSource').val());
			resetSttPosition();
		});
		$('#wiPrompterAutoFire').off('change.wiPrompter').on('change.wiPrompter', function () {
			autoFire = !!$(this).prop('checked');
		});
		$('#wiPrompterFollow').off('change.wiPrompter').on('change.wiPrompter', function () {
			followMode = !!$(this).prop('checked');
			if (followMode && sttOn) {
				setSttStatus((T.stt_listening || 'Listening...'), 'is-active');
			} else if (sttOn) {
				setSttStatus((T.stt_on || 'Voice triggers on'), 'is-active');
			}
			if (!followMode) {
				scrollTargetY = null;
				stopScrollLoop();
				$('#wiPrompterView').find('.wi-stt-current').removeClass('wi-stt-current');
			}
		});
		// Wort-Markierung (Tobias 2026-10-06): an = erkannte Worte grün + aktuelle Zeile;
		// aus = nur die aktuelle Zeile. Reine Anzeige — das Mikrofon bleibt unberührt.
		$('#wiPrompterWordMark').off('change.wiPrompter').on('change.wiPrompter', function () {
			wordMarkOn = !!$(this).prop('checked');
			var $view = $('#wiPrompterView');
			if (wordMarkOn) {
				$view.removeClass('wi-no-wordmark');
				paintSttProgress();
			} else {
				$view.addClass('wi-no-wordmark');
				$view.find('.wi-word.wi-stt-done').removeClass('wi-stt-done');
			}
		});
		$('#wiPrompterWordMark').prop('checked', wordMarkOn);
		$('#wiPrompterModeToggle').off('click.wiPrompter').on('click.wiPrompter', function () {
			setReadingMode(!isReading);
		});

		$('#wiPrompterMic').off('click.wiPrompter').on('click.wiPrompter', function () {
			var $btn = $(this);
			if ($btn.attr('disabled')) return;
			// sttStarting counts as "on" too: during the pending getUserMedia the host's click means
			// "stop" — otherwise the button felt dead until the permission dialog was answered.
			if (sttOn || sttStarting) { stopStt(); }
			else if (!speechSupported()) { $btn.attr('disabled', 'disabled'); }
			else { startStt(); }
		});
		if (!speechSupported()) {
			$('#wiPrompterMic').attr('disabled', 'disabled');
		}
		// S3: die gemessene Wahrheit (HTTPS, Mikrofon, Berechtigung, Dienst) statt der reinen
		// Konstruktor-Pruefung.
		applyVoiceGuide();

		// SPRACHWECHSEL WIRKT SOFORT (Tobias 2026-10-07): rec.lang wird nur beim Start gesetzt —
		// im Dropdown auf Deutsch stellen, während das Mikro läuft, änderte bisher NICHTS (die
		// Erkennung lief weiter auf Englisch). Jetzt startet die Erkennung mit der neuen Sprache
		// neu, sobald das Dropdown wechselt und das Mikrofon an ist.
		$('#wiPrompterLang').off('change.wiPrompter').on('change.wiPrompter', function () {
			if (!sttOn && !sttStarting) { return; } // Mikro aus: wirkt beim nächsten Start sowieso
			stopStt();
			// Kurz warten, damit der alte Recognizer sauber endet, dann mit neuer Sprache neu starten.
			setTimeout(function () { startStt(); }, 250);
		});

		var $browserNotice = $('#wiPrompterBrowserNotice');
		if ($browserNotice.length && !speechSupported()) {
			$browserNotice.show();
		}

		// Closing the room strip must silence the microphone: otherwise the host closes the panel,
		// the recognizer keeps listening and can still fire beats into the room, and the browser
		// keeps its "recording" indicator. Only the room dispatches this event (the console tab
		// stays open), so nothing changes on the console.
		$(window).off('wi:prompter:close.wiPrompterMic').on('wi:prompter:close.wiPrompterMic', function () {
			stopStt();
		});

		// Output rating barometer
		var rating = 0;
		var $stars = $('#wiPrompterStars');
		if ($stars.length) {
			for (var ri = 1; ri <= 10; ri++) {
				var $star = $('<span class="wi-prompter-star" data-v="' + ri + '"></span>');
				$stars.append($star);
			}
		}
		$stars.off('click.wiPrompter').on('click.wiPrompter', '.wi-prompter-star', function () {
			rating = parseInt($(this).data('v'), 10) || 0;
			$('#wiPrompterStars .wi-prompter-star').each(function () {
				$(this).toggleClass('is-on', parseInt($(this).data('v'), 10) <= rating);
			});
		});
		$('#wiPrompterRateSubmit').off('click.wiPrompter').on('click.wiPrompter', function () {
			if (rating < 1) return;
			var note = $('#wiPrompterRatingNote').val() || '';
			$.post(C.rate_output_url, {
				output_kind: 'slide',
				quality_rating: rating,
				quality_note: note,
				_wpnonce: C.rate_nonce
			}, function () {
				$('#wiPrompterRateSubmit').prop('disabled', true).text(T.rating_sent || 'Thanks');
			});
		});

		$('#wiPrompterView').off('scroll.wiPrompter').on('scroll.wiPrompter', onViewScroll);

		// Keyboard navigation
		$(document).off('keydown.wiPrompter').on('keydown.wiPrompter', function (e) {
			var tag = (e.target && e.target.tagName) || '';
			if (tag === 'TEXTAREA' || tag === 'INPUT') return;
			var idx = -1;
			$('.wi-prompter-beat.wi-prompter-current').each(function () {
				var v = $(this).data('idx');
				if (v != null) idx = v;
			});
			if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
				var nxt = idx < 0 ? 0 : (e.key === 'ArrowRight' ? idx + 1 : idx - 1);
				if (nxt >= 0 && nxt < beatsOrder.length) goToIndex(nxt);
				e.preventDefault();
			} else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				// WEICH scrollen, nicht springen (Tobias 2026-10-08): eine Schrittweite in sanfter
				// Bewegung. ArrowRight/Left bleiben für die Beat-Sprünge (Feuern).
				smoothScrollBy(e.key === 'ArrowDown' ? 120 : -120);
				e.preventDefault();
			}
		});

		// GRÖSSE VOM HOST (Tobias 2026-10-07): Breite und Höhe des Lesefensters per Ziehen
		// einstellen; die Wahl wird je Kampagne gemerkt. So bestimmt der Sprecher selbst, wie
		// breit und hoch sein Text steht. Nur Größe — Inhalt und Modus bleiben unberührt.
		setupPrompterResize();

		// ── MOBILE LEISTE, ERKANNT-ZEILE, BURGER-MENÜS (Tobias 2026-10-09) ──────────────────────
		setupPrompterMobileBar();
		setupHeardBar();

		render($('#wiPrompterSource').val());
		buildTouchControls();

		// Initial scores — switched back on 04.11.2026 after the server side was repaired.
		//
		// The call used to produce a red line in every host console: the answer came back without
		// Access-Control-Allow-Origin for the site's origin and the endpoint said 403 Forbidden,
		// because its origin/key check never accepted a site's own licence token. Both fixed on the
		// realtime server (origin reflected for the public read-only paths, licence token accepted).
		// Proven: preflight reflects the origin, the call answers 200 with segments when the bearer
		// token is sent, and stays 403 without it.
		//
		// The token travels as a bearer header, and a failure still writes nothing into the UI:
		// live scores keep arriving over the socket, so a missed first paint costs nothing.
		if (C.engagement_url) {
			$.ajax({
				url: C.engagement_url,
				data: { webinar_id: C.webinar_id },
				dataType: 'json',
				timeout: 8000,
				headers: C.node_license_token ? { Authorization: 'Bearer ' + C.node_license_token } : {}
			})
				.done(function (res) {
					if (!res || !res.segments) return;
					Object.keys(res.segments).forEach(function (seg) {
						scores[seg] = res.segments[seg];
						var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
						if ($beat.length) {
							applyScore({ segment: seg, scores: res.segments[seg] });
						}
					});
				})
				.fail(function () {
					// No UI message on purpose: the socket delivers the scores anyway.
				});
		}
		connectSocket();

		// Stamp admin presence on open, then every minute while the console is open.
		adminPresenceBeat();
		setInterval(adminPresenceBeat, 60000);
	}

	if (document.readyState !== 'loading') {
		init();
	} else {
		$(document).ready(init);
	}
})(jQuery);
