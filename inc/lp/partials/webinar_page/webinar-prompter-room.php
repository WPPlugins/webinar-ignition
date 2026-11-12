<?php
/**
 * Compact host teleprompter strip for the webinar room.
 *
 * CANONICAL NAME: "Room-TelePrompter-Strip" (Frontend / öffentliche Room-Seite).
 * This is the COMPACT, collapsible strip pinned at the top of the public webinar room
 * (webinar-modern.php, host-only). It carries the Load-launch-kit toolbar, the voice controls
 * (mic + language + Follow) and the Fire-line toggle, plus the touch Prev/Fire/Next bar — but NO
 * rating barometer and NO beat/score rail. DO NOT confuse with the backend "Console-Prompter"
 * (console/prompter.php).
 *
 * Voice controls (Tobias 2026-10-01): the host reads live here, so mic + language + Follow live
 * here too — the same controls, markup and ids as the console tab, driven by the same shared JS
 * (assets/wi-interactive-console.js). Before this the room had no microphone at all, which is why
 * the live webinar seemed to have no working voice/auto-scroll.
 *
 * Reuses the same shared prepare/enqueue + markup as the live console tab, but rendered as a
 * full-width reading bar at the very top of the window (Tobias 18.09.): it starts at the window
 * edge and covers the WP admin bar and the room header row, the script sits in the middle with the
 * controls left and right beside it, and video/participants stay visible below the bar.
 *
 * No header row of its own (Tobias 17.09.): the round T button in the room's floating icon cluster
 * (assets/webinarignition-cta-live-frontend-a312.js) is the one opener/closer and drives this panel
 * through the wi:prompter:open / wi:prompter:close events below. This partial stays the only place
 * that owns the panel state.
 *
 * The CTA bar is deliberately NOT hidden any more (Tobias 18.09.): the bar sits on top of the
 * header, so the CTAs are covered automatically — a slideUp()/slideDown() would only move layout
 * for nothing.
 *
 * The panel carries its own close icon (Tobias 17.09.: "rechts hat er ein schließen icon"): a real
 * 32×32 <button> that CSS pins into the panel's top-right corner (absolutely positioned, so it takes
 * no row and no padding of its own). It is deliberately NOT a second state owner: it dispatches the
 * same wi:prompter:close event the T button dispatches, so open and close always run through
 * setOpen() below. It is the LAST child of the panel — see the note at the markup.
 *
 * Only rendered for the host (the caller gates on host rights + interactive gate).
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_host_teleprompter_enabled' ) || ! wi_host_teleprompter_enabled() ) {
	return;
}

$_wi_prompter_data = function_exists( 'wi_interactive_prompter_prepare' ) ? wi_interactive_prompter_prepare( $webinar_data ) : null;
if ( ! is_array( $_wi_prompter_data ) ) {
	return;
}

$wi_prompter_initial_script = isset( $_wi_prompter_data['initial_script'] ) ? (string) $_wi_prompter_data['initial_script'] : '';
$wi_tr                      = isset( $_wi_prompter_data['translations'] ) ? $_wi_prompter_data['translations'] : array();
$wi_prompter_close_label    = isset( $wi_tr['close'] ) && '' !== $wi_tr['close'] ? $wi_tr['close'] : __( 'Close', 'webinar-ignition' );
?>
<div id="prompterTab" class="wi-prompter-tab wi-prompter-tab--room" data-room-prompter="1">
	<div id="wiPrompterRoomBody" class="wi-prompter-room-body" hidden>
		<div class="wi-prompter-layout">
			<?php /* MOBILE LEISTE (Tobias 2026-10-09): auf dem Telefon soll oben nur das Nötigste stehen —
			        Start (Mikrofon an/aus), Pause, und zwei Burger-Menüs für den seltenen Kram. Alles
			        andere bleibt auf dem Desktop unverändert. Sichtbar nur bis 900px (CSS). */ ?>
			<div class="wi-prompter-mobilebar" id="wiPrompterMobileBar">
				<button type="button" id="wiPrompterMobileStart" class="wi-prompter-mbtn wi-prompter-mbtn--start" aria-pressed="false">
					<span class="wi-prompter-mbtn-icon" aria-hidden="true"></span>
					<span class="wi-prompter-mbtn-label" data-label-off="<?php echo esc_attr__( 'Start', 'webinar-ignition' ); ?>" data-label-on="<?php echo esc_attr__( 'Stop', 'webinar-ignition' ); ?>"><?php echo esc_html__( 'Start', 'webinar-ignition' ); ?></span>
				</button>
				<button type="button" id="wiPrompterMobilePause" class="wi-prompter-mbtn" aria-label="<?php echo esc_attr__( 'Pause — the text stops following, the microphone stays on', 'webinar-ignition' ); ?>">
					<span class="wi-prompter-mbtn-icon wi-prompter-mbtn-icon--pause" aria-hidden="true"></span>
				</button>
				<span class="wi-prompter-mbar-spacer"></span>
				<button type="button" id="wiPrompterMobileMenuA" class="wi-prompter-mbtn wi-prompter-mbtn--menu" aria-label="<?php echo esc_attr__( 'More settings', 'webinar-ignition' ); ?>" aria-expanded="false">&#9776;</button>
				<button type="button" id="wiPrompterMobileMenuB" class="wi-prompter-mbtn wi-prompter-mbtn--menu" aria-label="<?php echo esc_attr__( 'Text size and display', 'webinar-ignition' ); ?>" aria-expanded="false">&#8942;</button>
			</div>
			<div class="wi-prompter-stage">
				<div class="wi-prompter-toolbar">
					<button type="button" id="wiPrompterLoadKit" class="button secondary small"><?php echo esc_html( isset( $wi_tr['load_kit'] ) ? $wi_tr['load_kit'] : __( 'Load launch kit script', 'webinar-ignition' ) ); ?></button>
					<?php /* Voice controls: the room strip is where the host actually reads live, so the mic,
					        the language picker and the speech-follow toggle live here too — the same controls,
					        the same markup and the same ids as the WP-admin console tab (console/prompter.php),
					        so the shared JS (assets/wi-interactive-console.js) drives both surfaces unchanged.
					        Tobias 2026-10-01: the teleprompter must work on the live server, not only staging. */ ?>
					<label class="wi-prompter-speech" title="<?php echo esc_attr__( 'Microphone: listens to you while you read. Switch on to mark what you said and to fire beats by speaking their name. Nothing is recorded or sent anywhere but the recognition service.', 'webinar-ignition' ); ?>">
						<?php /* MIC BUTTON (Tobias 2026-11-07): same markup, same id and the same shared JS
						        as the WP-admin console tab. Crossed mic while off, filled mic while
						        listening, plus a short visible label; showMicState() keeps label,
						        aria-label, title and aria-pressed in step with the state. No emoji:
						        the browser colours emoji on its own. */ ?>
						<button type="button" id="wiPrompterMic" class="wi-prompter-mic" aria-label="<?php echo esc_attr__( 'Mic off', 'webinar-ignition' ); ?>" aria-pressed="false" title="<?php echo esc_attr__( 'Mic off', 'webinar-ignition' ); ?>">
							<span class="wi-prompter-mic-icon" aria-hidden="true">
								<?php echo wi_icon( 'mic-off', array( 'size' => '16px', 'class' => 'wi-mic-off', 'valign' => '0px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG aus dem Plugin, in wi_icon() maskiert. ?>
								<?php echo wi_icon( 'mic-active', array( 'size' => '16px', 'class' => 'wi-mic-on', 'valign' => '0px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG aus dem Plugin, in wi_icon() maskiert. ?>
							</span>
							<span class="wi-prompter-mic-label"><?php echo esc_html__( 'Mic off', 'webinar-ignition' ); ?></span>
						</button>
						<select id="wiPrompterLang" class="wi-prompter-lang" title="<?php echo esc_attr( isset( $wi_tr['stt_lang'] ) ? $wi_tr['stt_lang'] : __( 'Language', 'webinar-ignition' ) ); ?>">
							<?php /* "Automatisch (<Webinar-Sprache>)": der Host sieht sofort, welche Sprache
							        die Erkennung nutzt — bei einem deutschen Webinar also DE. Tobias 2026-10-07. */ ?>
							<?php $wi_prompter_auto_tag = ( isset( $_wi_prompter_data['webinar_lang'] ) && '' !== $_wi_prompter_data['webinar_lang'] ) ? strtoupper( (string) $_wi_prompter_data['webinar_lang'] ) : ''; ?>
							<option value=""><?php echo esc_html( ( isset( $wi_tr['stt_auto'] ) ? $wi_tr['stt_auto'] : __( 'Auto', 'webinar-ignition' ) ) . ( '' !== $wi_prompter_auto_tag ? ' (' . $wi_prompter_auto_tag . ')' : '' ) ); ?></option>
							<?php if ( function_exists( 'wi_mic_speech_lang_choices' ) ) : ?>
								<?php foreach ( wi_mic_speech_lang_choices() as $_wi_prompter_lang_code => $_wi_prompter_lang_label ) : ?>
									<option value="<?php echo esc_attr( $_wi_prompter_lang_code ); ?>"><?php echo esc_html( strtoupper( $_wi_prompter_lang_code ) . ' — ' . $_wi_prompter_lang_label ); ?></option>
								<?php endforeach; ?>
							<?php endif; ?>
						</select>
					</label>
					<?php /* Hover-Texte (Tobias 2026-10-07): jeder Schalter erklärt beim Überfahren in
					        einfachen Worten, was er TUT. "Fire line" allein versteht niemand. */ ?>
					<label class="wi-prompter-follow-toggle" title="<?php echo esc_attr__( 'Follow: the script scrolls along as you speak, so your place stays at the top. Off = you scroll yourself.', 'webinar-ignition' ); ?>">
						<input type="checkbox" id="wiPrompterFollow" checked>
						<span><?php echo esc_html__( 'Follow', 'webinar-ignition' ); ?></span>
					</label>
					<?php /* Wort-Markierung (Tobias 2026-10-06): erkannte Worte grün mitlaufen lassen.
					        Gleicher Knopf, gleiche id wie im Konsolen-Reiter — das geteilte JS treibt beide. */ ?>
					<label class="wi-prompter-wordmark-toggle" title="<?php echo esc_attr__( 'Words: marks in green every word your voice recognition already heard — so you see how far along you are. Display only; it changes nothing.', 'webinar-ignition' ); ?>">
						<input type="checkbox" id="wiPrompterWordMark" checked>
						<span><?php echo esc_html( isset( $wi_tr['word_mark'] ) ? $wi_tr['word_mark'] : __( 'Words', 'webinar-ignition' ) ); ?></span>
					</label>
					<label class="wi-prompter-fireline-toggle" title="<?php echo esc_attr__( 'Fire line: when you read past a trigger line (a poll, a slide, a call to action in your script), it fires by itself into the room. Off = you fire each one yourself with "Trigger".', 'webinar-ignition' ); ?>">
						<input type="checkbox" id="wiPrompterAutoFire" checked>
						<span><?php echo esc_html( isset( $wi_tr['fire_line'] ) ? $wi_tr['fire_line'] : __( 'Fire line', 'webinar-ignition' ) ); ?></span>
					</label>
					<?php /* Schriftgröße (Tobias 2026-10-08): "Font größer/kleiner Schieber". Neben Breite und
					        Höhe die dritte Anpassung — für gute und für schlechte Augen. Wird gemerkt. */ ?>
					<div class="wi-prompter-fontsize" title="<?php echo esc_attr__( 'Text size in the prompter — for good and for weak eyes. Remembered.', 'webinar-ignition' ); ?>">
						<button type="button" id="wiPrompterFontMinus" class="wi-prompter-fontsize-btn" aria-label="<?php echo esc_attr__( 'Smaller text', 'webinar-ignition' ); ?>">&minus;</button>
						<input type="range" id="wiPrompterFontRange" class="wi-prompter-fontsize-range" min="14" max="48" step="1" value="20" aria-label="<?php echo esc_attr__( 'Text size', 'webinar-ignition' ); ?>">
						<button type="button" id="wiPrompterFontPlus" class="wi-prompter-fontsize-btn" aria-label="<?php echo esc_attr__( 'Larger text', 'webinar-ignition' ); ?>">+</button>
					</div>
				</div>
				<div class="wi-prompter-stt-status" id="wiPrompterSttStatus"></div>
				<?php /* Live-Erkennungsanzeige (Tobias 2026-10-07): zeigt WÖRTLICH, was die Spracherkennung
				        gerade hört — nur auf dieser Host-Fläche, damit man beim Testen vergleichen kann, ob
				        man selbst falsch liest oder die Erkennung daneben liegt. Rein lesend, keine Aktion. */ ?>
				<?php /* Erkannt-Zeile (Tobias 2026-10-09): standardmäßig AN, mit grünem Balken, der zeigt,
				        ob/wie gut gesprochen wird — man kann sie später ausblenden. */ ?>
				<div class="wi-prompter-heard" id="wiPrompterHeard">
					<span class="wi-prompter-heard-label"><?php echo esc_html__( 'gehört:', 'webinar-ignition' ); ?></span>
					<span class="wi-prompter-heard-text" id="wiPrompterHeardText"></span>
					<span class="wi-prompter-heard-meter" id="wiPrompterHeardMeter" title="<?php echo esc_attr__( 'Speak quality: green = recognized well, yellow = stumbles, red = nothing recognized', 'webinar-ignition' ); ?>"><span class="wi-prompter-heard-meter-fill" id="wiPrompterHeardMeterFill"></span></span>
					<button type="button" class="wi-prompter-heard-hide" id="wiPrompterHeardHide" aria-label="<?php echo esc_attr__( 'Hide this line', 'webinar-ignition' ); ?>">&times;</button>
				</div>
				<div class="wi-prompter-browser-notice-wrap" id="wiPrompterBrowserNotice" style="display:none;">
					<p class="wi-prompter-browser-notice"><?php echo esc_html( isset( $wi_tr['browser_notice'] ) ? $wi_tr['browser_notice'] : '' ); ?></p>
				</div>
				<textarea id="wiPrompterSource" spellcheck="false" placeholder="<?php echo esc_attr( isset( $wi_tr['script_label'] ) ? $wi_tr['script_label'] : __( 'Teleprompter script', 'webinar-ignition' ) ); ?>"><?php echo esc_textarea( $wi_prompter_initial_script ); ?></textarea>
				<div class="wi-prompter-readbox" id="wiPrompterReadBox">
					<div id="wiPrompterView" class="wi-prompter-view"></div>
					<?php /* Größe vom Host einstellbar (Tobias 2026-10-07): rechts und unten ziehen, die
					        Wahl wird gemerkt. So bestimmt der Sprecher Breite UND Höhe selbst. */ ?>
					<span class="wi-prompter-resize wi-prompter-resize-e" id="wiPrompterResizeE" title="<?php echo esc_attr__( 'Drag to set the width', 'webinar-ignition' ); ?>"></span>
					<span class="wi-prompter-resize wi-prompter-resize-s" id="wiPrompterResizeS" title="<?php echo esc_attr__( 'Drag to set the height', 'webinar-ignition' ); ?>"></span>
					<span class="wi-prompter-resize wi-prompter-resize-se" id="wiPrompterResizeSE" title="<?php echo esc_attr__( 'Drag to set width and height', 'webinar-ignition' ); ?>"></span>
				</div>
			</div>
			<div class="wi-prompter-side">
				<h3 class="wi-prompter-title"><?php echo esc_html( isset( $wi_tr['live_feed'] ) ? $wi_tr['live_feed'] : __( 'Live engagement', 'webinar-ignition' ) ); ?></h3>
				<div id="wiPrompterBeats" class="wi-prompter-beats"></div>
			</div>
		</div>
		<?php /* LAST child on purpose: visually pinned top right by CSS (position: absolute, so the DOM
		        order does not move it), but in the tab order it comes after the host controls instead
		        of in front of them — and the D1/D2 probe (wi-prompter-d1d2d3-probe.mjs) clicks the FIRST
		        visible control inside the panel as "a harmless click into the panel"; as the first child
		        that click would hit the close icon and close the panel mid-flow. Keep it last. */ ?>
		<div class="wi-prompter-close-slot">
			<button type="button" id="wiPrompterClose" class="wi-prompter-close" aria-label="<?php echo esc_attr( $wi_prompter_close_label ); ?>"><span aria-hidden="true">&times;</span></button>
		</div>
	</div>
</div>
<script>
(function () {
	'use strict';
	var strip = document.getElementById('prompterTab');
	if (!strip) return;
	var body = document.getElementById('wiPrompterRoomBody');
	if (!body) return;
	var closeBtn = document.getElementById('wiPrompterClose');

	function setOpen(open) {
		body.hidden = !open;
		strip.classList.toggle('is-open', open);
		// #A-WPCROWN (Tobias 2026-09-27): derselbe Zustand als Klasse am <body>.
		// Grund: die CSS-Regeln, die den Teleprompter ueber die WP-Leiste legen und die WP-Leiste
		// dabei absenken, hingen an :has(#prompterTab.is-open). Browser ohne :has()-Unterstuetzung
		// verwerfen genau diese Regeln (ein unbekanntes :has() in einer Selektor-Liste killt die
		// ganze Regel) — dann bleibt die WP-Leiste VOR dem Panel, obwohl das Panel bei y=0 beginnt.
		// Eine Klasse am <body> kann jeder Browser; setOpen() bleibt die einzige Stelle, die den
		// Zustand aendert, also gibt es weiterhin nur eine Wahrheit.
		document.body.classList.toggle('wi-prompter-open', open);
		window.dispatchEvent(new Event('resize'));
	}

	// The panel's own × is a second DOOR, not a second switch: it announces the same intent the
	// (T) button announces, and setOpen() above stays the one place that changes the state.
	if (closeBtn) {
		closeBtn.addEventListener('click', function () {
			window.dispatchEvent(new Event('wi:prompter:close'));
		});
	}

	window.addEventListener('wi:prompter:open', function () { setOpen(true); });
	window.addEventListener('wi:prompter:close', function () { setOpen(false); });
})();
</script>
