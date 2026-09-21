<?php
/**
 * Compact host teleprompter strip for the webinar room.
 *
 * CANONICAL NAME: "Room-TelePrompter-Strip" (Frontend / öffentliche Room-Seite).
 * This is the COMPACT, collapsible strip pinned at the top of the public webinar room
 * (webinar-modern.php, host-only). It has the Load-launch-kit + Fire-line toolbar but NO
 * mic/lang/rating/beat-rail. DO NOT confuse with the backend "Console-Prompter"
 * (console/prompter.php).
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

if ( ! function_exists( 'wi_interactive_webinar_enabled' ) || ! wi_interactive_webinar_enabled() ) {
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
			<div class="wi-prompter-stage">
				<div class="wi-prompter-toolbar">
					<button type="button" id="wiPrompterLoadKit" class="button secondary small"><?php echo esc_html( isset( $wi_tr['load_kit'] ) ? $wi_tr['load_kit'] : __( 'Load launch kit script', 'webinar-ignition' ) ); ?></button>
					<label class="wi-prompter-fireline-toggle">
						<input type="checkbox" id="wiPrompterAutoFire" checked>
						<span><?php echo esc_html( isset( $wi_tr['fire_line'] ) ? $wi_tr['fire_line'] : __( 'Fire line', 'webinar-ignition' ) ); ?></span>
					</label>
				</div>
				<div class="wi-prompter-browser-notice-wrap" id="wiPrompterBrowserNotice" style="display:none;">
					<p class="wi-prompter-browser-notice"><?php echo esc_html( isset( $wi_tr['browser_notice'] ) ? $wi_tr['browser_notice'] : '' ); ?></p>
				</div>
				<textarea id="wiPrompterSource" spellcheck="false" placeholder="<?php echo esc_attr( isset( $wi_tr['script_label'] ) ? $wi_tr['script_label'] : __( 'Teleprompter script', 'webinar-ignition' ) ); ?>"><?php echo esc_textarea( $wi_prompter_initial_script ); ?></textarea>
				<div id="wiPrompterView" class="wi-prompter-view"></div>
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
