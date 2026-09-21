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
if ( ! function_exists( 'wi_interactive_webinar_enabled' ) || ! wi_interactive_webinar_enabled() ) {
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
				<label class="wi-prompter-speech" title="<?php echo esc_attr( $wi_tr['stt_on'] ?? __( 'Voice triggers', 'webinar-ignition' ) ); ?>">
					<button type="button" id="wiPrompterMic" class="wi-prompter-mic" aria-label="<?php echo esc_attr( $wi_tr['stt_on'] ?? __( 'Voice triggers', 'webinar-ignition' ) ); ?>" aria-pressed="false">
						<span class="wi-prompter-mic-icon" aria-hidden="true"></span>
					</button>
					<select id="wiPrompterLang" class="wi-prompter-lang" title="<?php echo esc_attr( $wi_tr['stt_lang'] ?? __( 'Language', 'webinar-ignition' ) ); ?>">
						<option value=""><?php echo esc_html( $wi_tr['stt_auto'] ?? __( 'Auto', 'webinar-ignition' ) ); ?></option>
						<?php foreach ( wi_mic_speech_lang_choices() as $_wi_prompter_lang_code => $_wi_prompter_lang_label ) : ?>
							<option value="<?php echo esc_attr( $_wi_prompter_lang_code ); ?>"><?php echo esc_html( strtoupper( $_wi_prompter_lang_code ) . ' — ' . $_wi_prompter_lang_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="wi-prompter-fireline-toggle">
					<input type="checkbox" id="wiPrompterAutoFire" checked>
					<span><?php echo esc_html( $wi_tr['fire_line'] ?? __( 'Fire line', 'webinar-ignition' ) ); ?></span>
				</label>
				<label class="wi-prompter-follow-toggle" title="<?php echo esc_attr__( 'Auto-scroll follows your speech', 'webinar-ignition' ); ?>">
					<input type="checkbox" id="wiPrompterFollow" checked>
					<span><?php echo esc_html__( 'Follow', 'webinar-ignition' ); ?></span>
				</label>
			</div>
			<div class="wi-prompter-stt-status" id="wiPrompterSttStatus"></div>
			<div class="wi-prompter-browser-notice-wrap" id="wiPrompterBrowserNotice" style="display:none;">
				<p class="wi-prompter-browser-notice"><?php echo esc_html( $wi_tr['browser_notice'] ?? __( 'Speech recognition not supported in this browser.', 'webinar-ignition' ) ); ?></p>
			</div>
			<h3 class="wi-prompter-title"><?php echo esc_html__( 'Interactive Prompter', 'webinar-ignition' ); ?></h3>
			<p class="wi-prompter-hint"><?php echo esc_html( $_wi_prompter_data['paste_hint'] ?? $wi_tr['paste_hint'] ?? '' ); ?></p>
			<div class="wi-prompter-editor-area">
				<textarea id="wiPrompterSource" spellcheck="false" placeholder="<?php echo esc_attr( $wi_tr['script_label'] ?? __( 'Teleprompter script', 'webinar-ignition' ) ); ?>"><?php echo esc_textarea( $wi_prompter_initial_script ); ?></textarea>
				<div id="wiPrompterView" class="wi-prompter-view"></div>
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
