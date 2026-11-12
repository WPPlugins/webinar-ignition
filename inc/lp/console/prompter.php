<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * Interactive Webinar Prompter (staging-gated).
 *
 * CANONICAL NAME: "Console-TelePrompter" (Host-Konsole / Backend / Plugin).
 * This is the FULL teleprompter tab inside the WP-admin live console (console/index.php),
 * shown as tab "Prompter" (#prompterTab). It has the mic + language dropdown + rating
 * barometer + the complete beat/score rail. DO NOT confuse with the frontend
 * "Room-TelePrompter-Strip" (webinar_page/webinar-prompter-room.php).
 *
 * Standalone prompter for the host: shows the teleprompter script of the active launch kit
 * (or any pasted script), renders [TRIGGER:...] marker lines as live beats, auto-fires a beat
 * when the scroll position crosses it, and shows the live engagement scores of the room.
 *
 * Gated on the same staging flag as the rest of Phase 1 - live installs never render this.
 * @var $webinar_data
 */
if ( ! function_exists( 'wi_host_teleprompter_enabled' ) || ! wi_host_teleprompter_enabled() ) {
	return;
}

$_wi_prompter_data = function_exists( 'wi_interactive_prompter_prepare' ) ? wi_interactive_prompter_prepare( $webinar_data ) : null;
if ( ! is_array( $_wi_prompter_data ) ) {
	return;
}
$wi_prompter_initial_script = isset( $_wi_prompter_data['initial_script'] ) ? (string) $_wi_prompter_data['initial_script'] : '';
$wi_tr                      = isset( $_wi_prompter_data['translations'] ) ? $_wi_prompter_data['translations'] : array();
?>
<div id="prompterTab" class="consoleTabs wi-prompter-tab wi-prompter-mode-reading">
	<div class="wi-prompter-layout">
		<div class="wi-prompter-stage">
			<div class="wi-prompter-toolbar">
				<button type="button" id="wiPrompterLoadKit" class="button secondary small"><?php echo esc_html( $wi_tr['load_kit'] ?? __( 'Load launch kit script', 'webinar-ignition' ) ); ?></button>
				<button type="button" id="wiPrompterModeToggle" class="button secondary small wi-prompter-mode-toggle" title="Toggle reading/editing mode">
					<span class="wi-prompter-mode-icon" aria-hidden="true"></span>
					<span class="wi-prompter-mode-label"><?php echo esc_html__( 'Edit', 'webinar-ignition' ); ?></span>
				</button>
				<label class="wi-prompter-speech" title="<?php echo esc_attr__( 'Microphone: listens to you while you read. Switch on to mark what you said and to fire beats by speaking their name. Nothing is recorded or sent anywhere but the recognition service.', 'webinar-ignition' ); ?>">
					<?php /* MIC BUTTON (Tobias 2026-11-07): "das Icon wirkt rot, auch wenn das Mikro aus
					        ist". Jetzt trägt der Knopf ein zustandsabhängiges Icon (aus = durchgestrichenes
					        Mikrofon, an = gefülltes) und eine kurze sichtbare Beschriftung. showMicState()
					        in assets/wi-interactive-console.js hält Beschriftung, aria-label, title und
					        aria-pressed im Gleichklang. Kein Emoji: das färbt der Browser selbst. */ ?>
					<button type="button" id="wiPrompterMic" class="wi-prompter-mic" aria-label="<?php echo esc_attr__( 'Mic off', 'webinar-ignition' ); ?>" aria-pressed="false" title="<?php echo esc_attr__( 'Mic off', 'webinar-ignition' ); ?>">
						<span class="wi-prompter-mic-icon" aria-hidden="true">
							<?php echo wi_icon( 'mic-off', array( 'size' => '16px', 'class' => 'wi-mic-off', 'valign' => '0px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG aus dem Plugin, in wi_icon() maskiert. ?>
							<?php echo wi_icon( 'mic-active', array( 'size' => '16px', 'class' => 'wi-mic-on', 'valign' => '0px' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG aus dem Plugin, in wi_icon() maskiert. ?>
						</span>
						<span class="wi-prompter-mic-label"><?php echo esc_html__( 'Mic off', 'webinar-ignition' ); ?></span>
					</button>
					<select id="wiPrompterLang" class="wi-prompter-lang" title="<?php echo esc_attr__( 'Language the recognition listens in. "Auto" uses the language of this webinar. Change it and the recognition restarts with the new language straight away.', 'webinar-ignition' ); ?>">
						<?php /* "Automatisch (<Webinar-Sprache>)" — der Host sieht die wirksame Sprache (Tobias 2026-10-07). */ ?>
						<?php $wi_prompter_auto_tag = ( isset( $_wi_prompter_data['webinar_lang'] ) && '' !== $_wi_prompter_data['webinar_lang'] ) ? strtoupper( (string) $_wi_prompter_data['webinar_lang'] ) : ''; ?>
						<option value=""><?php echo esc_html( ( $wi_tr['stt_auto'] ?? __( 'Auto', 'webinar-ignition' ) ) . ( '' !== $wi_prompter_auto_tag ? ' (' . $wi_prompter_auto_tag . ')' : '' ) ); ?></option>
						<?php foreach ( wi_mic_speech_lang_choices() as $_wi_prompter_lang_code => $_wi_prompter_lang_label ) : ?>
							<option value="<?php echo esc_attr( $_wi_prompter_lang_code ); ?>"><?php echo esc_html( strtoupper( $_wi_prompter_lang_code ) . ' — ' . $_wi_prompter_lang_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php /* Hover-Texte (Tobias 2026-10-07): jeder Schalter erklärt beim Überfahren in
				        einfachen Worten, was er TUT. */ ?>
				<label class="wi-prompter-fireline-toggle" title="<?php echo esc_attr__( 'Fire line: when you read past a trigger line (a poll, a slide, a call to action in your script), it fires by itself into the room. Off = you fire each one yourself with "Trigger".', 'webinar-ignition' ); ?>">
					<input type="checkbox" id="wiPrompterAutoFire" checked>
					<span><?php echo esc_html( $wi_tr['fire_line'] ?? __( 'Fire line', 'webinar-ignition' ) ); ?></span>
				</label>
				<label class="wi-prompter-follow-toggle" title="<?php echo esc_attr__( 'Follow: the script scrolls along as you speak, so your place stays at the top. Off = you scroll yourself.', 'webinar-ignition' ); ?>">
					<input type="checkbox" id="wiPrompterFollow" checked>
					<span><?php echo esc_html__( 'Follow', 'webinar-ignition' ); ?></span>
				</label>
				<?php /* Wort-Markierung (Tobias 2026-10-06): erkannte Worte grün mitlaufen lassen.
				        Gleicher Knopf, gleiche id wie im Raum-Streifen — das geteilte JS treibt beide. */ ?>
				<label class="wi-prompter-wordmark-toggle" title="<?php echo esc_attr__( 'Words: marks in green every word your voice recognition already heard — so you see how far along you are. Display only; it changes nothing.', 'webinar-ignition' ); ?>">
					<input type="checkbox" id="wiPrompterWordMark" checked>
					<span><?php echo esc_html( $wi_tr['word_mark'] ?? __( 'Words', 'webinar-ignition' ) ); ?></span>
				</label>
				<?php /* Schriftgröße (Tobias 2026-10-08): Schieber kleiner/größer — neben Breite und Höhe. */ ?>
				<div class="wi-prompter-fontsize" title="<?php echo esc_attr__( 'Text size in the prompter — for good and for weak eyes. Remembered.', 'webinar-ignition' ); ?>">
					<button type="button" id="wiPrompterFontMinus" class="wi-prompter-fontsize-btn" aria-label="<?php echo esc_attr__( 'Smaller text', 'webinar-ignition' ); ?>">&minus;</button>
					<input type="range" id="wiPrompterFontRange" class="wi-prompter-fontsize-range" min="14" max="48" step="1" value="20" aria-label="<?php echo esc_attr__( 'Text size', 'webinar-ignition' ); ?>">
					<button type="button" id="wiPrompterFontPlus" class="wi-prompter-fontsize-btn" aria-label="<?php echo esc_attr__( 'Larger text', 'webinar-ignition' ); ?>">+</button>
				</div>
			</div>
			<div class="wi-prompter-stt-status" id="wiPrompterSttStatus"></div>
			<?php /* Live-Erkennungsanzeige (Tobias 2026-10-07): wörtlich, was die Spracherkennung hört — zum Vergleich beim Testen. */ ?>
			<div class="wi-prompter-heard" id="wiPrompterHeard">
				<span class="wi-prompter-heard-label"><?php echo esc_html__( 'hears:', 'webinar-ignition' ); ?></span>
				<span class="wi-prompter-heard-text" id="wiPrompterHeardText"></span>
				<span class="wi-prompter-heard-meter" id="wiPrompterHeardMeter" title="<?php echo esc_attr__( 'Speak quality: green = recognized well', 'webinar-ignition' ); ?>"><span class="wi-prompter-heard-meter-fill" id="wiPrompterHeardMeterFill"></span></span>
				<button type="button" class="wi-prompter-heard-hide" id="wiPrompterHeardHide" aria-label="<?php echo esc_attr__( 'Hide this line', 'webinar-ignition' ); ?>">&times;</button>
			</div>
			<div class="wi-prompter-browser-notice-wrap" id="wiPrompterBrowserNotice" style="display:none;">
				<p class="wi-prompter-browser-notice"><?php echo esc_html( $wi_tr['browser_notice'] ?? __( 'Speech recognition not supported in this browser.', 'webinar-ignition' ) ); ?></p>
			</div>
			<h3 class="wi-prompter-title"><?php echo esc_html__( 'Interactive Prompter', 'webinar-ignition' ); ?></h3>
			<p class="wi-prompter-hint"><?php echo esc_html( $_wi_prompter_data['paste_hint'] ?? $wi_tr['paste_hint'] ?? '' ); ?></p>
			<div class="wi-prompter-editor-area">
				<textarea id="wiPrompterSource" spellcheck="false" placeholder="<?php echo esc_attr( $wi_tr['script_label'] ?? __( 'Teleprompter script', 'webinar-ignition' ) ); ?>"><?php echo esc_textarea( $wi_prompter_initial_script ); ?></textarea>
				<div class="wi-prompter-readbox" id="wiPrompterReadBox">
					<div id="wiPrompterView" class="wi-prompter-view"></div>
					<?php /* Größe vom Host einstellbar (Tobias 2026-10-07): rechts und unten ziehen, wird gemerkt. */ ?>
					<span class="wi-prompter-resize wi-prompter-resize-e" id="wiPrompterResizeE" title="<?php echo esc_attr__( 'Drag to set the width', 'webinar-ignition' ); ?>"></span>
					<span class="wi-prompter-resize wi-prompter-resize-s" id="wiPrompterResizeS" title="<?php echo esc_attr__( 'Drag to set the height', 'webinar-ignition' ); ?>"></span>
					<span class="wi-prompter-resize wi-prompter-resize-se" id="wiPrompterResizeSE" title="<?php echo esc_attr__( 'Drag to set width and height', 'webinar-ignition' ); ?>"></span>
				</div>
			</div>
			<p class="wi-prompter-hint"><?php echo esc_html( $_wi_prompter_data['beats_hint'] ?? '' ); ?> <?php echo esc_html( $_wi_prompter_data['skip_hint'] ?? '' ); ?></p>
			<div class="wi-prompter-rating">
				<span class="wi-prompter-rating-label"><?php echo esc_html( $wi_tr['rating_me'] ?? __( 'Rate output', 'webinar-ignition' ) ); ?></span>
				<div class="wi-prompter-stars" id="wiPrompterStars"></div>
				<input type="text" id="wiPrompterRatingNote" class="wi-prompter-rating-note" maxlength="400" placeholder="<?php echo esc_attr( $wi_tr['rating_what'] ?? '' ); ?>">
				<button type="button" id="wiPrompterRateSubmit" class="button small"><?php echo esc_html( $wi_tr['rating_me'] ?? __( 'Rate output', 'webinar-ignition' ) ); ?></button>
			</div>
		</div>
		<div class="wi-prompter-side">
			<h3 class="wi-prompter-title"><?php echo esc_html( $wi_tr['live_feed'] ?? __( 'Live engagement', 'webinar-ignition' ) ); ?></h3>
			<div id="wiPrompterBeats" class="wi-prompter-beats"></div>
		</div>
	</div>
</div>
