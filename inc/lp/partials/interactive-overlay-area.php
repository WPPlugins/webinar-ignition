<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/**
 * Interactive Webinar — participant overlay (staging-gated).
 *
 * Standalone Socket.IO listener that reacts to host-fired interactive triggers:
 *   data.type === 'wi_interactive' and data.trigger = { type: 'cta'|'poll'|'thumbs'|'slide', ... }
 * Renders a small overlay and posts the participant's action to the relay (no PII).
 * Live installs never receive/react (gate is off => this whole partial is not rendered).
 * @var $webinar_data
 */
if ( ! function_exists( 'wi_interactive_webinar_enabled' ) || ! wi_interactive_webinar_enabled() ) {
	return;
}

if ( ! wp_script_is( 'socket-io', 'registered' ) ) {
	wp_register_script( 'socket-io', WEBINARIGNITION_URL . 'assets/socket.io.min.js', array(), null, true );
}
$wi_interactive_frontend_handle = 'wi-interactive-frontend';
if ( ! wp_script_is( $wi_interactive_frontend_handle, 'registered' ) ) {
	wp_register_script(
		$wi_interactive_frontend_handle,
		WEBINARIGNITION_URL . 'assets/wi-interactive-frontend.js',
		array( 'jquery', 'socket-io' ),
		defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1',
		true
	);
}
wp_enqueue_script( $wi_interactive_frontend_handle );

$_wi_interactive_frontend_data = array(
	'webinar_id'           => (int) $webinar_data->id,
	'node_socket_base_url' => function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : '',
	'node_socket_token'    => function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '',
	'node_license_token'   => function_exists( 'wi_node_license_token_get' ) ? wi_node_license_token_get() : '',
	'site_key'             => function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '',
	'wi_signal_url'        => function_exists( 'wi_node_get_wi_signal_url' ) ? esc_url_raw( wi_node_get_wi_signal_url() ) : '',
	// Icon markup from the set that ships with the plugin, so the overlay renders no emoji
	// characters — WordPress would rewrite those into images from an external CDN.
	'icons'                => function_exists( 'wi_icon_js_map' )
		? wi_icon_js_map( array( 'thumbs-up', 'thumbs-down' ) )
		: array(),
	'translations'         => array(
		'send'       => esc_html__( 'Send', 'webinar-ignition' ),
		'prompt'     => esc_html__( 'Type your answer', 'webinar-ignition' ),
		'open'       => esc_html__( 'Open', 'webinar-ignition' ),
		'feel'       => esc_html__( 'Is this useful?', 'webinar-ignition' ),
		'like'       => esc_html__( 'Yes', 'webinar-ignition' ),
		'dislike'    => esc_html__( 'No', 'webinar-ignition' ),
		'close'      => esc_html__( 'Close', 'webinar-ignition' ),
		'thanks'     => esc_html__( 'Thanks!', 'webinar-ignition' ),
		'answered'   => esc_html__( 'Answer sent', 'webinar-ignition' ),
		'slide_label'=> esc_html__( 'Slide', 'webinar-ignition' ),
		'more'       => esc_html__( '↗ More details — hover to see more', 'webinar-ignition' ),
		'my_interests'=> esc_html__( 'Your interests this session', 'webinar-ignition' ),
		'no_interests'=> esc_html__( 'You have not explored any interactive slide yet.', 'webinar-ignition' ),
		'my_interests_btn'=> esc_html__( 'Σ My interests', 'webinar-ignition' ),
	),
);
wp_add_inline_script(
	$wi_interactive_frontend_handle,
	'(function(){
		var __wiI = ' . wp_json_encode( $_wi_interactive_frontend_data ) . ';
		window.WI_INTERACTIVE = Object.assign( {}, window.WI_INTERACTIVE || {}, __wiI );
	})();',
	'before'
);
?>
<style>
	.wi-interactive-overlay{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:2147483000;width:min(92vw,480px);transition:opacity .18s ease,transform .18s ease}
	.wi-interactive-hidden{opacity:0;pointer-events:none;transform:translateX(-50%) translateY(12px)}
	.wi-interactive-overlay-inner{position:relative;background:#fff;color:#1d2327;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.32);padding:18px 18px 14px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
	.wi-interactive-close{position:absolute;top:8px;right:10px;border:0;background:none;font-size:22px;line-height:1;cursor:pointer;color:#787c82}
	.wi-interactive-question{font-size:16px;font-weight:600;margin:0 0 12px;padding-right:18px}
	.wi-interactive-input{display:block;width:100%;box-sizing:border-box;padding:9px 11px;border:1px solid #c3c4c7;border-radius:6px;font-size:14px;margin-bottom:10px}
	.wi-interactive-btn{display:inline-block;background:#2271b1;color:#fff;border:0;border-radius:6px;padding:10px 16px;font-size:14px;font-weight:600;cursor:pointer;text-decoration:none}
	.wi-interactive-thumbs{display:flex;gap:10px}
	.wi-interactive-thumb.up{background:#2c8a5c}.wi-interactive-thumb.down{background:#c6483f}
.wi-interactive-thanks{font-size:15px;margin:4px 0;color:#2c8a5c}
.wi-interactive-my-interests{position:fixed;left:14px;bottom:14px;z-index:2147483002;background:rgba(34,113,177,.92);color:#fff;border:0;border-radius:999px;padding:9px 15px;font-size:13px;font-weight:600;cursor:pointer;box-shadow:0 4px 14px rgba(0,0,0,.25)}
.wi-slide-hover-hit{margin-top:8px}
@media (max-width:600px){.wi-interactive-overlay{bottom:12px}}
</style>
<div id="wiInteractiveOverlay" class="wi-interactive-overlay wi-interactive-hidden" aria-live="polite">
	<div class="wi-interactive-overlay-inner">
		<button type="button" id="wiInteractiveClose" class="wi-interactive-close" aria-label="<?php echo esc_attr( $_wi_interactive_frontend_data['translations']['close'] ); ?>">&times;</button>
		<div id="wiInteractiveBody"></div>
	</div>
</div>
<button type="button" id="wiInteractiveInterestsBtn" class="wi-interactive-my-interests" aria-label="<?php echo esc_attr( $_wi_interactive_frontend_data['translations']['my_interests_btn'] ); ?>"><?php echo esc_html( $_wi_interactive_frontend_data['translations']['my_interests_btn'] ); ?></button>