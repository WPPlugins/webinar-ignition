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
	var sttRec = null;
	var sttOn = false;
	var lastTranscript = '';

	// ── Reading mode / follow mode state ──
	var isReading = true;
	var followMode = true;
	var sttPosition = 0; // character index in script text where speech matching resumes
	var lastSpeechTime = 0; // timestamp of last final result
	var silenceTimeout = null;
	var sttWords = []; // array of {word, index} for each word in the script
	var sttLinePositions = []; // array of {lineEl, startIdx, endIdx} per line element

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

	// ── Build a word-index from script text for STT matching ──
	function buildSttIndex(scriptText) {
		sttWords = [];
		sttLinePositions = [];
		var lines = String(scriptText || '').split(/\r?\n/);
		var globalIdx = 0;
		lines.forEach(function (line) {
			var trimmed = line.trim();
			if (!trimmed) return;
			var words = trimmed.split(/\s+/);
			var startIdx = globalIdx;
			words.forEach(function (w) {
				if (!w) return;
				sttWords.push({ word: w.toLowerCase().replace(/[^a-zäöüß0-9-]/g, ''), index: globalIdx });
				globalIdx++;
			});
		});
	}

	function render(scriptText) {
		// Beat-state belongs to the script: a rebuilt script can shift/remove beats, so the
		// positional seg-keys of the old script must not survive (fired stayed set before →
		// nextUnfired() returned an index of the *old* script, so Fire could trigger the wrong
		// beat or silently nothing). Scores are engagement data, not script state — keep them.
		beatsOrder = [];
		fired = {};
		skipped = {};
		var parsed = parseScript(scriptText);
		segments = segments.slice(0, parsed.beats);
		var $view = $('#wiPrompterView');
		$view.empty();

		buildSttIndex(scriptText);

		var seen = 0;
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
			var $p = $('<div class="wi-prompter-line"></div>').text(line.text);
			$view.append($p);
		});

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

	function rebuildLinePositions() {
		sttLinePositions = [];
		var $view = $('#wiPrompterView');
		var lineEls = $view.children('.wi-prompter-line, .wi-prompter-beat');
		var wordIdx = 0;
		lineEls.each(function () {
			var $el = $(this);
			var text = $el.text() || '';
			var words = text.trim().split(/\s+/);
			var wc = words.length;
			if ($el.hasClass('wi-prompter-beat') || $el.hasClass('wi-prompter-timestamp')) {
				wc = 0; // don't track STT position inside beats/timestamps
			}
			if (wc > 0) {
				sttLinePositions.push({ el: this, startIdx: wordIdx, endIdx: wordIdx + wc });
				wordIdx += wc;
			} else {
				sttLinePositions.push({ el: this, startIdx: -1, endIdx: -1 });
			}
		});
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
	function onViewScroll() {
		if (!autoFire) return;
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

	function scrollBeatIntoView(seg) {
		var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
		if ($beat.length) {
			var $view = $('#wiPrompterView');
			$view.animate({ scrollTop: $view[0].scrollTop + $beat[0].offsetTop - $view[0].offsetTop - 20 }, 120);
		}
	}

	function nextUnfired() {
		for (var i = 0; i < beatsOrder.length; i++) {
			if (!fired[beatsOrder[i].seg]) return beatsOrder[i];
		}
		return null;
	}

	function goToIndex(i) {
		if (i < 0) i = 0;
		if (i >= beatsOrder.length) i = beatsOrder.length - 1;
		var beat = beatsOrder[i];
		setCurrent(beat.seg);
		scrollBeatIntoView(beat.seg);
		updateTouchBar();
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
				goToIndex(i < 0 ? 0 : i - 1);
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
				goToIndex(i < 0 ? 0 : i + 1);
				updateTouchBar();
			})
			.appendTo($bar);
		$view.before($bar);
		updateTouchBar();
	}

	// ── STT Auto-Scroll: follow speaker by matching words ──
	function sttFollowText(transcript) {
		if (!followMode || !sttOn) return;
		var t = (transcript || '').toLowerCase().replace(/[^a-zäöüß0-9\s-]/g, '');
		var spokenWords = t.split(/\s+/).filter(function (w) { return w.length > 0; });
		if (spokenWords.length < 2) return;

		// Greedy match from sttPosition forward
		var bestMatch = -1;
		var matchLen = 0;
		for (var si = 0; si < spokenWords.length; si++) {
			var found = -1;
			for (var wi = sttPosition; wi < sttWords.length; wi++) {
				if (sttWords[wi].word === spokenWords[si]) {
					found = wi;
					break;
				}
			}
			if (found >= 0) {
				// Count consecutive matches
				var consec = 1;
				for (var k = 1; k + si < spokenWords.length && found + k < sttWords.length; k++) {
					if (sttWords[found + k].word === spokenWords[si + k]) {
						consec++;
					} else {
						break;
					}
				}
				if (consec >= 2 && found + consec > bestMatch + matchLen) {
					bestMatch = found;
					matchLen = consec;
				}
				if (consec >= 3) break; // good enough
			}
		}

		if (bestMatch >= 0 && matchLen >= 2) {
			var newPos = bestMatch + matchLen;
			if (newPos > sttPosition) {
				sttPosition = newPos;
				scrollToSttPosition();
			}
		}
	}

	function scrollToSttPosition() {
		var $view = $('#wiPrompterView');
		if (!$view.length) return;

		// Find which line contains the current position
		var targetLine = null;
		for (var i = 0; i < sttLinePositions.length; i++) {
			var lp = sttLinePositions[i];
			if (lp.startIdx >= 0 && sttPosition >= lp.startIdx && sttPosition < lp.endIdx) {
				targetLine = lp.el;
				break;
			}
		}

		// Clear previous STT highlight
		$view.find('.wi-stt-current').removeClass('wi-stt-current');

		if (!targetLine) {
			// Position is past the end - scroll to bottom
			$view.scrollTop($view[0].scrollHeight);
			return;
		}

		$(targetLine).addClass('wi-stt-current');

		// Scroll so the target line is at ~20% from the bottom
		var lineRect = targetLine.getBoundingClientRect();
		var viewRect = $view[0].getBoundingClientRect();
		var targetY = lineRect.top - viewRect.top + $view[0].scrollTop;
		var desiredY = targetY - (viewRect.height * 0.7);

		if (desiredY > $view[0].scrollTop + 10 || desiredY < $view[0].scrollTop - 10) {
			$view.animate({ scrollTop: Math.max(0, desiredY) }, 80);
		}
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
		sttPosition = 0;
		$('#wiPrompterView').find('.wi-stt-current').removeClass('wi-stt-current');
	}

	// ── Speech-to-Text ──
	function speechSupported() {
		return !!(window.SpeechRecognition || window.webkitSpeechRecognition);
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
		if (state === 'active') {
			$btn.addClass('is-active').attr('aria-pressed', 'true');
		} else if (state === 'loading') {
			$btn.addClass('is-loading');
		} else if (state === 'error') {
			$btn.addClass('is-error');
		}
	}

	function setSttStatus(msg, cls) {
		var $status = $('#wiPrompterSttStatus');
		$status.removeClass('is-active is-paused is-loading is-error');
		if (cls) $status.addClass(cls);
		$status.text(msg);
	}

	function stopStt() {
		if (silenceTimeout) {
			clearInterval(silenceTimeout);
			silenceTimeout = null;
		}
		if (sttRec) {
			try { sttRec.onresult = null; } catch (e) {}
			try { sttRec.stop(); } catch (e) {}
			sttRec = null;
		}
		sttOn = false;
		showMicState('off');
		setSttStatus('', '');
	}

	function startStt() {
		stopStt();

		// Phase 4: Permission check + transition state
		showMicState('loading');
		setSttStatus((T.stt_starting || 'Starting microphone...'), 'is-loading');

		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			showMicState('error');
			setSttStatus((T.stt_unavailable || 'Microphone not available'), 'is-error');
			$('#wiPrompterMic').attr('disabled', 'disabled');
			return;
		}

		navigator.mediaDevices.getUserMedia({ audio: true })
			.then(function () {
				var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
				if (!SR) {
					showMicState('error');
					setSttStatus((T.stt_unavailable || 'Speech recognition not supported'), 'is-error');
					return;
				}
				try {
					var rec = new SR();
				} catch (e) {
					showMicState('error');
					setSttStatus((T.stt_denied || 'Microphone blocked'), 'is-error');
					return;
				}
				var selLang = $('#wiPrompterLang').val();
				rec.lang = selLang || C.lang || (navigator.language || 'en-US');
				rec.continuous = true;
				rec.interimResults = true;
				sttRec = rec;
				sttOn = true;
				showMicState('active');
				setSttStatus((T.stt_listening || 'Listening...'), 'is-active');

				rec.onresult = function (e) {
					var s = '';
					for (var i = e.resultIndex; i < e.results.length; i++) {
						if (e.results[i].isFinal) {
							s += e.results[i][0].transcript + ' ';
							lastSpeechTime = Date.now();
						}
					}
					lastTranscript = s;
					sttMatchTranscript();
					sttFollowText(lastTranscript);
				};
				rec.onerror = function (e) {
					if (e.error === 'not-allowed' || e.error === 'service-not-allowed') {
						showMicState('error');
						setSttStatus((T.stt_denied || 'Microphone blocked'), 'is-error');
						sttOn = false;
					}
					if (e.error === 'no-speech') {
						// transient — update silence indicator
						updateSttSilence();
					}
				};
				rec.onend = function () {
					if (sttOn && sttRec === rec) {
						try { rec.start(); } catch (e) {}
					}
				};
				try { rec.start(); } catch (e) {
					showMicState('error');
					setSttStatus((T.stt_denied || 'Microphone blocked'), 'is-error');
					sttOn = false;
				}

				// Start silence detection interval
				silenceTimeout = setInterval(updateSttSilence, 1000);
			})
			.catch(function (err) {
				showMicState('error');
				if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
					setSttStatus((T.stt_denied || 'Microphone permission denied'), 'is-error');
				} else {
					setSttStatus((T.stt_unavailable || 'Microphone not available'), 'is-error');
				}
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

		try {
			window.localStorage.setItem('wiPrompterMode_' + (C.webinar_id || ''), reading ? 'reading' : 'editing');
		} catch (e) {}
	}

	// ── Bootstrap ──
	function init() {
		// Restore mode preference
		try {
			var saved = window.localStorage.getItem('wiPrompterMode_' + (C.webinar_id || ''));
			if (saved === 'reading') isReading = true;
			else if (saved === 'editing') isReading = false;
		} catch (e) {}
		setReadingMode(isReading);

		$('#wiPrompterSource').off('input.wiPrompter').on('input.wiPrompter', function () {
			render($(this).val());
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
				$('#wiPrompterView').find('.wi-stt-current').removeClass('wi-stt-current');
			}
		});
		$('#wiPrompterModeToggle').off('click.wiPrompter').on('click.wiPrompter', function () {
			setReadingMode(!isReading);
		});

		$('#wiPrompterMic').off('click.wiPrompter').on('click.wiPrompter', function () {
			var $btn = $(this);
			if ($btn.attr('disabled')) return;
			if (sttOn) { stopStt(); }
			else if (!speechSupported()) { $btn.attr('disabled', 'disabled'); }
			else { startStt(); }
		});
		if (!speechSupported()) {
			$('#wiPrompterMic').attr('disabled', 'disabled');
		}

		var $browserNotice = $('#wiPrompterBrowserNotice');
		if ($browserNotice.length && !speechSupported()) {
			$browserNotice.show();
		}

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
				var $v = document.getElementById('wiPrompterView');
				if ($v) $v.scrollTop += (e.key === 'ArrowDown' ? 90 : -90);
				e.preventDefault();
			}
		});

		render($('#wiPrompterSource').val());
		buildTouchControls();

		// Initial scores
		if (C.engagement_url) {
			$.get(C.engagement_url, { webinar_id: C.webinar_id })
				.done(function (res) {
					if (!res || !res.segments) return;
					Object.keys(res.segments).forEach(function (seg) {
						scores[seg] = res.segments[seg];
						var $beat = $('.wi-prompter-beat[data-seg="' + seg + '"]');
						if ($beat.length) {
							applyScore({ segment: seg, scores: res.segments[seg] });
						}
					});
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
