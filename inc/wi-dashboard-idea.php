<?php
/**
 * WP dashboard widget — "Webinar Idea (AI chat)": one slim chat-style prompt card that
 * hands the host's idea straight to the built-in AI Agent. Nothing is stored here; the
 * single field forwards via GET (?wi_idea=...&wi_idea_send=1), which the Agent page reads
 * to prefill the composer and start the conversation immediately. A one-time layout nudge
 * on update places this card top-left and the Funnel card top-right.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the WI "Webinar Idea (AI chat)" dashboard widget — one slim, chat-style prompt
 * field. Sending it both prefills the Agent composer AND starts the conversation
 * immediately (?wi_idea_send=1, auto-send, handled in assets/wi-agent-admin.js).
 *
 * @return void
 */
function wi_dashboard_idea_chat_register() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_add_dashboard_widget(
		'wi_dashboard_idea_chat',
		__( 'Webinar Idea (AI chat)', 'webinar-ignition' ),
		'wi_dashboard_idea_chat_render',
		null,
		null,
		'normal',
		'high'
	);
}
add_action( 'wp_dashboard_setup', 'wi_dashboard_idea_chat_register' );

/**
 * Einmaliger Layout-Nudge nach dem Release: die Chat-Karte oben links (normal-Spalte) und
 * die Funnel-Karte oben rechts (side-Spalte) platzieren — genau einmal pro User, danach
 * entscheidet der Admin selbst über die Reihenfolge.
 *
 * Option VOR dem Reorder setzen (remember-first): auch wenn nichts zu sortieren ist,
 * läuft dieser Nudge nie wieder für diesen User. Keine gespeicherte Reihenfolge → fertig.
 *
 * @return void
 */
function wi_dashboard_idea_release_layout_once() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}

	if ( get_user_option( 'wi_dashboard_idea_layout_4116', $user_id ) ) {
		return;
	}

	// Remember first: even if there is nothing to reorder, we never run again for this user.
	update_user_option( $user_id, 'wi_dashboard_idea_layout_4116', 1, true );

	$order = get_user_option( 'meta-box-order_dashboard', $user_id );
	if ( ! is_array( $order ) ) {
		// No saved order — the registered 'normal' / 'side' defaults already place them.
		return;
	}

	// Entferne alle drei WI-Karten aus jeder Spalte, damit sie nur an ihrer Zielposition leben.
	foreach ( $order as $column => $ids ) {
		$list = array_filter( explode( ',', (string) $ids ) );
		$keep = array_values( array_diff( $list, array( 'wi_dashboard_idea', 'wi_dashboard_idea_chat', 'wi_funnel_dashboard' ) ) );
		if ( count( $keep ) !== count( $list ) ) {
			$order[ $column ] = implode( ',', $keep );
		}
	}

	// Chat-Karte an den Anfang der normal-Spalte (oben links).
	$normal           = isset( $order['normal'] ) ? array_filter( explode( ',', (string) $order['normal'] ) ) : array();
	$order['normal']  = implode( ',', array_merge( array( 'wi_dashboard_idea_chat' ), $normal ) );

	// Funnel-Karte an den Anfang der side-Spalte (oben rechts).
	$side           = isset( $order['side'] ) ? array_filter( explode( ',', (string) $order['side'] ) ) : array();
	$order['side']  = implode( ',', array_merge( array( 'wi_funnel_dashboard' ), $side ) );

	update_user_option( $user_id, 'meta-box-order_dashboard', $order, true );
}
add_action( 'wp_dashboard_setup', 'wi_dashboard_idea_release_layout_once', 8 );

/**
 * Render the "Webinar Idea (AI chat)" dashboard widget — one slim, round chat prompt field.
 *
 * When the AI Agent is disabled, show a link to the step-by-step builder instead of a dead
 * CTA. Otherwise the single prompt field forwards the idea to the Agent page via GET
 * (?wi_idea=...&wi_idea_send=1), which starts the conversation immediately. Nothing is
 * saved here; all styling is inline and scoped under this widget's container so the rest
 * of the dashboard stays untouched.
 *
 * @return void
 */
function wi_dashboard_idea_chat_render() {
	$agent_enabled = ( ! function_exists( 'wi_agent_is_enabled' ) || wi_agent_is_enabled() );

	if ( ! $agent_enabled ) {
		$create_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );
		?>
		<div class="inside">
			<p><?php esc_html_e( 'The built-in AI Agent is turned off on this site.', 'webinar-ignition' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( $create_url ); ?>"><?php esc_html_e( 'Build it step by step yourself', 'webinar-ignition' ); ?></a></p>
		</div>
		<?php
		return;
	}

	$admin_url = admin_url( 'admin.php' );
	?>
	<div class="inside">
		<div class="wi-idea-chat" data-admin-url="<?php echo esc_url( $admin_url ); ?>">
			<textarea class="wi-idea-chat-input" rows="1" maxlength="1000" placeholder="<?php esc_attr_e( 'What’s on your mind?', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Your webinar idea', 'webinar-ignition' ); ?>"></textarea>
			<button type="button" class="wi-idea-chat-mic" aria-label="<?php esc_attr_e( 'Speak: opens the AI Agent and starts recording', 'webinar-ignition' ); ?>" title="<?php esc_attr_e( 'Speak: opens the AI Agent and starts recording', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-microphone" aria-hidden="true"></span>
			</button>
			<button type="button" class="wi-idea-chat-send" hidden aria-label="<?php esc_attr_e( 'Build with the AI Agent', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-arrow-up-alt" aria-hidden="true"></span>
			</button>
		</div>
		<p class="wi-idea-chat-hint" hidden><?php esc_html_e( 'Type your webinar idea first…', 'webinar-ignition' ); ?></p>
	</div>
	<style>
	#wi_dashboard_idea_chat .inside .wi-idea-chat {
		display: flex;
		align-items: flex-end;
		gap: 8px;
		background: #fff;
		border: 1px solid #c3c4c7;
		border-radius: 18px;
		padding: 8px 8px 8px 14px;
		box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat:focus-within {
		border-color: #2271b1;
		box-shadow: 0 0 0 1px #2271b1;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-input {
		flex: 1 1 auto;
		width: auto;
		min-width: 0;
		border: 0;
		box-shadow: none;
		resize: none;
		overflow-y: hidden;
		min-height: 30px;
		background: transparent;
		color: #1d2327;
		font-size: 14px;
		line-height: 1.45;
		padding: 8px 0;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-input:focus {
		outline: none;
		box-shadow: none;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-input::placeholder {
		color: #646970;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-send {
		flex: 0 0 auto;
		width: 30px;
		height: 30px;
		margin: 0;
		padding: 0;
		border: 0;
		border-radius: 999px;
		background: #2271b1;
		color: #fff;
		cursor: pointer;
		display: inline-flex;
		align-items: center;
		justify-content: center;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-send[hidden] {
		display: none;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-send:hover {
		background: #135e96;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-send .dashicons {
		font-size: 20px;
		width: 20px;
		height: 20px;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-mic {
		flex: 0 0 auto;
		width: 30px;
		height: 30px;
		margin: 0;
		padding: 0;
		border: 1px solid #dcdcde;
		border-radius: 999px;
		background: #f6f7f7;
		color: #1d2327;
		cursor: pointer;
		display: inline-flex;
		align-items: center;
		justify-content: center;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-mic:hover {
		background: #ececee;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-mic .dashicons {
		font-size: 18px;
		width: 18px;
		height: 18px;
	}
	#wi_dashboard_idea_chat .inside .wi-idea-chat-hint {
		margin: 6px 2px 0;
		color: #646970;
		font-size: 12px;
	}
	</style>
	<script>
	(function () {
		var root = document.getElementById( 'wi_dashboard_idea_chat' );
		if ( ! root ) { return; }
		var chat = root.querySelector( '.wi-idea-chat' );
		var ta   = root.querySelector( '.wi-idea-chat-input' );
		var btn  = root.querySelector( '.wi-idea-chat-send' );
		var mic  = root.querySelector( '.wi-idea-chat-mic' );
		var hint = root.querySelector( '.wi-idea-chat-hint' );
		if ( ! chat || ! ta || ! btn ) { return; }
		var adminUrl = chat.getAttribute( 'data-admin-url' ) || '';
		var MAX = 120;
		function grow() {
			ta.style.height = 'auto';
			var next = Math.min( ta.scrollHeight, MAX );
			ta.style.height = next + 'px';
			ta.style.overflowY = ( ta.scrollHeight > MAX ) ? 'auto' : 'hidden';
		}
		function hasText() {
			return !! ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
		}
		function sync() {
			btn.hidden = ! hasText();
		}
		function send() {
			var val = ( ta.value || '' ).replace( /^\s+|\s+$/g, '' );
			if ( ! val ) {
				if ( hint ) { hint.hidden = false; }
				return;
			}
			var q = new URLSearchParams();
			q.set( 'page', 'webinarignition_agent' );
			q.set( 'wi_idea', val );
			q.set( 'wi_idea_send', '1' );
			window.location.href = adminUrl + '?' + q.toString();
		}
		ta.addEventListener( 'input', function () {
			grow();
			sync();
			if ( hint ) { hint.hidden = true; }
		} );
		ta.addEventListener( 'keydown', function ( ev ) {
			if ( ev.isComposing || 229 === ev.keyCode ) { return; }
			if ( 'Enter' === ev.key && ! ev.shiftKey && hasText() ) {
				ev.preventDefault();
				send();
			}
		} );
		btn.addEventListener( 'click', send );
		if ( mic ) {
			mic.addEventListener( 'click', function () {
				// Das Mikro startet jetzt auch ein NEUES Webinar (?wi_idea_new=1) und beginnt
				// danach die Aufnahme (?wi_mic=1). Der getippte Text bleibt unberührt im
				// Dashboard-Feld stehen.
				var q = new URLSearchParams();
				q.set( 'page', 'webinarignition_agent' );
				q.set( 'wi_mic', '1' );
				q.set( 'wi_idea_new', '1' );
				window.location.href = adminUrl + '?' + q.toString();
			} );
		}
		grow();
		sync();
	})();
	</script>
	<?php
}
