<?php
/**
 * 100ms live: RoomKit in-page (same origin) after user clicks Join — room code from WI.
 *
 * @var object $webinar_data
 * @var string $assets
 * @var object $statusCheck
 * @var string $room_id
 * @var string $hundered_ms_management_token
 * @var string $hundered_ms_template_subdomain
 */

$admin_meeting_code    = isset( $webinar_data->admin_meeting_code ) && ! empty( $webinar_data->admin_meeting_code ) ? (string) $webinar_data->admin_meeting_code : '';
$attendee_meeting_code = isset( $webinar_data->attendee_meeting_code ) && ! empty( $webinar_data->attendee_meeting_code ) ? (string) $webinar_data->attendee_meeting_code : '';

if ( function_exists( 'wi_100ms_try_refresh_room_meeting_codes' ) ) {
	wi_100ms_try_refresh_room_meeting_codes( $webinar_data );
	$admin_meeting_code    = isset( $webinar_data->admin_meeting_code ) && ! empty( $webinar_data->admin_meeting_code ) ? (string) $webinar_data->admin_meeting_code : '';
	$attendee_meeting_code = isset( $webinar_data->attendee_meeting_code ) && ! empty( $webinar_data->attendee_meeting_code ) ? (string) $webinar_data->attendee_meeting_code : '';
}

// Host / broadcaster code: site admin or anyone who can edit published pages (Editor / moderator roles).
$wi_hms_is_host_context = current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' );
if ( $wi_hms_is_host_context ) {
	$meeting_code = '' !== $admin_meeting_code ? $admin_meeting_code : $attendee_meeting_code;
} else {
	$meeting_code = $attendee_meeting_code;
}

$wi_hms_language_streams = array();
if ( ! empty( $webinar_data->wi_100ms_multilingual_enabled ) && 'yes' === (string) $webinar_data->wi_100ms_multilingual_enabled && ! empty( $webinar_data->wi_100ms_language_streams ) && is_array( $webinar_data->wi_100ms_language_streams ) ) {
	foreach ( $webinar_data->wi_100ms_language_streams as $wi_language_stream ) {
		if ( ! is_array( $wi_language_stream ) || empty( $wi_language_stream['label'] ) || empty( $wi_language_stream['hms_attendee_code'] ) ) {
			continue;
		}
		$wi_hms_language_streams[] = array(
			'label'         => sanitize_text_field( $wi_language_stream['label'] ),
			'languageCode'  => isset( $wi_language_stream['language_code'] ) ? sanitize_key( $wi_language_stream['language_code'] ) : '',
			'role'          => isset( $wi_language_stream['hms_role'] ) ? sanitize_key( $wi_language_stream['hms_role'] ) : '',
			'roomCode'      => sanitize_text_field( $wi_language_stream['hms_attendee_code'] ),
			'isDefault'     => ! empty( $wi_language_stream['is_default'] ),
		);
	}
}
if ( ! empty( $wi_hms_language_streams ) ) {
	$wi_default_language_stream = $wi_hms_language_streams[0];
	foreach ( $wi_hms_language_streams as $wi_language_stream ) {
		if ( ! empty( $wi_language_stream['isDefault'] ) ) {
			$wi_default_language_stream = $wi_language_stream;
			break;
		}
	}
	$meeting_code = $wi_default_language_stream['roomCode'];
}

$wi_is_preview_request = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
$wi_is_live_watch      = isset( $_GET['live'] );

if ( $wi_is_preview_request && is_user_logged_in() ) {
	$user_name = wp_get_current_user()->display_name;
} elseif ( $wi_is_live_watch && is_user_logged_in() && function_exists( 'wi_user_can_100ms_autostart_live_preview' ) && wi_user_can_100ms_autostart_live_preview( $webinar_data ) ) {
	// Logged-in host / page editor on live room: WP display name (auto-start path without ?preview).
	$user_name = wp_get_current_user()->display_name;
} else {
	$user_name = isset( $lead->name ) ? (string) $lead->name : '';
	if ( empty( $user_name ) && function_exists( 'wi_webinar_cookie_get_participant' ) ) {
		$wi_cookie_participant = wi_webinar_cookie_get_participant( isset( $webinar_data->ID ) ? (int) $webinar_data->ID : 0 );
		if ( $wi_cookie_participant && ! empty( $wi_cookie_participant->display_name ) ) {
			$user_name = (string) $wi_cookie_participant->display_name;
		}
	}
}

$user_name = $user_name ? $user_name : __( 'Guest', 'webinar-ignition' );
$ver       = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1';
$script_path = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'assets/wi-hms-live.js' : '';

if ( function_exists( 'wi_asset_version' ) && $script_path && is_readable( $script_path ) ) {
	$ver = wi_asset_version( 'assets/wi-hms-live.js' );
}
// admin-ajax always returns application/javascript from PHP (avoids nginx/octet-stream on .mjs/.js for static files).
$script_url = add_query_arg(
	array(
		'action' => 'wi_hms_live_esm',
		'ver'    => $ver,
	),
	admin_url( 'admin-ajax.php' )
);

// 100ms's own Prebuilt UI provides the camera/mic preview ("Get Started") gate, so the WI Join
// button is redundant for hosts AND cookie-identified guests. Auto-mount the iframe and let
// 100ms handle preview / permission prompts. Filterable for legacy installs that need the gate.
$wi_hms_host_autostart_user = function_exists( 'wi_user_can_100ms_autostart_live_preview' )
	? wi_user_can_100ms_autostart_live_preview( $webinar_data )
	: ( is_user_logged_in() && ( current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' ) ) );
$wi_hms_autostart           = (bool) apply_filters(
	'wi_100ms_autostart_room',
	true,
	$webinar_data,
	array(
		'is_preview' => $wi_is_preview_request,
		'is_live'    => $wi_is_live_watch,
		'is_host'    => $wi_hms_host_autostart_user,
	)
);

// Enqueue during body is too late for WP script queue; print module + config in footer (before default footer scripts).
static $wi_hms_footer_registered = false;
if ( ! $wi_hms_footer_registered ) {
	$wi_hms_footer_registered = true;
	$wi_subdomain = function_exists( 'wi_get_100ms_effective_subdomain' )
		? (string) wi_get_100ms_effective_subdomain( $webinar_data )
		: ( isset( $webinar_data->hundered_ms_template_subdomain ) ? (string) $webinar_data->hundered_ms_template_subdomain : '' );
	$wi_language_switch_visible = ! empty( $wi_hms_language_streams )
		? ( 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ), 1 ) )
		: false;
	$wi_cfg_json  = wp_json_encode(
		array(
			'roomCode'          => $meeting_code,
			'subdomain'         => $wi_subdomain,
			'userName'          => $user_name,
			'previewAutoStart'  => $wi_hms_autostart,
			'streams'           => $wi_hms_language_streams,
			'languageSwitchVisible' => $wi_language_switch_visible,
		)
	);
	$wi_i18n_json = wp_json_encode(
		array(
			'joinFailed'       => __( 'Could not start video. Please try again or use another browser.', 'webinar-ignition' ),
			'missingRoomOrName' => __( 'Video room is not ready yet. Save the webinar in the dashboard (100ms tab) to create join codes, then reload this page.', 'webinar-ignition' ),
		)
	);
	add_action(
		'wp_footer',
		static function () use ( $script_url, $wi_cfg_json, $wi_i18n_json ) {
			echo '<script id="wi-hms-inline-config">window.WI_HMS=' . $wi_cfg_json . ';window.WI_HMS_I18N=' . $wi_i18n_json . ';</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			// $script_url already includes &ver= from add_query_arg — do not append a second ?ver= (breaks module load).
			echo '<script type="module" src="' . esc_url( $script_url ) . '"></script>' . "\n";
			echo '<script id="wi-hms-language-switcher">(function(){var cfg=window.WI_HMS||{};var streams=Array.isArray(cfg.streams)?cfg.streams:[];if(streams.length<2){return;}function setActiveButton(activeCode){document.querySelectorAll("[data-wi-hms-language-index]").forEach(function(item){var stream=streams[parseInt(item.getAttribute("data-wi-hms-language-index"),10)];var active=!!(stream&&String(stream.roomCode)===String(activeCode));item.classList.toggle("is-active",active);item.setAttribute("aria-pressed",active?"true":"false");});}function embedUrl(code){var subdomain=String(cfg.subdomain||"").trim().replace(/^https?:\/\//i,"").replace(/\/+$/,"");if(!subdomain||!code){return "";}var url=new URL("https://"+subdomain+"/meeting/"+encodeURIComponent(code));if(cfg.userName){url.searchParams.set("name",cfg.userName);}url.searchParams.set("skip_preview_headful","false");return url.toString();}function switchToCode(code){if(!code||String(cfg.roomCode||"")===String(code)){setActiveButton(cfg.roomCode);return;}cfg.roomCode=code;setActiveButton(code);var root=document.getElementById("wi-hms-root");var iframe=root?root.querySelector("iframe"):null;var src=embedUrl(code);if(iframe&&src){iframe.src=src;}}function defaultStream(){return streams.find(function(s){return !!s.isDefault;})||streams[0];}function setVisible(visible,reset){var wrap=document.querySelector(".wi-hms-language-switch");if(wrap){wrap.style.display=visible?"flex":"none";}if(reset){var stream=defaultStream();if(stream&&stream.roomCode){switchToCode(stream.roomCode);}}}window.WI_HMS_SWITCHER={setVisible:setVisible,resetToDefault:function(){setVisible(false,true);},show:function(){setVisible(true,false);}};setVisible(cfg.languageSwitchVisible!==false,false);setActiveButton(cfg.roomCode);document.addEventListener("click",function(event){var btn=event.target.closest?event.target.closest("[data-wi-hms-language-index]"):null;if(!btn){return;}event.preventDefault();var index=parseInt(btn.getAttribute("data-wi-hms-language-index"),10);var stream=streams[index];if(!stream||!stream.roomCode){return;}if(btn.getAttribute("aria-pressed")==="true"||String(cfg.roomCode||"")===String(stream.roomCode)){return;}switchToCode(stream.roomCode);});})();</script>' . "\n";
		},
		5
	);
}
?>
<?php if ( count( $wi_hms_language_streams ) > 1 ) : ?>
	<style>
		.wi-hms-language-switch {
			position: absolute;
			top: 10px;
			left: 10px;
			z-index: 30;
			display: flex;
			gap: 6px;
			flex-wrap: wrap;
			max-width: calc(100% - 20px);
			pointer-events: none;
		}
		.wi-hms-language-switch .wi-hms-language-btn {
			min-height: 32px;
			padding: 6px 12px !important;
			border: 1px solid rgba(17, 24, 39, 0.28) !important;
			border-radius: 5px !important;
			box-shadow: 0 2px 8px rgba(0,0,0,0.22);
			pointer-events: auto;
		}
		.wi-hms-language-switch .wi-hms-language-btn.is-active,
		.wi-hms-language-switch .wi-hms-language-btn[aria-pressed="true"] {
			background: #111827 !important;
			border-color: #111827 !important;
			color: #fff !important;
			box-shadow: 0 0 0 2px rgba(255,255,255,0.28), 0 2px 8px rgba(0,0,0,0.24);
		}
		.wi-hms-language-switch .wi-hms-language-btn:not(.is-active):not([aria-pressed="true"]) {
			background: rgba(255,255,255,0.96) !important;
			color: #111827 !important;
		}
	</style>
	<div class="wi-hms-language-switch" role="group" aria-label="<?php esc_attr_e( 'Choose webinar room', 'webinar-ignition' ); ?>" style="display:<?php echo $wi_language_switch_visible ? 'flex' : 'none'; ?>;">
		<?php foreach ( $wi_hms_language_streams as $wi_language_index => $wi_language_stream ) : ?>
			<button type="button" class="wiButton wi-hms-language-btn<?php echo ! empty( $wi_language_stream['isDefault'] ) ? ' is-active' : ''; ?>" data-wi-hms-language-index="<?php echo esc_attr( $wi_language_index ); ?>" aria-pressed="<?php echo ! empty( $wi_language_stream['isDefault'] ) ? 'true' : 'false'; ?>" style="padding:8px 14px;">
				<?php echo esc_html( $wi_language_stream['label'] ); ?>
			</button>
		<?php endforeach; ?>
	</div>
<?php endif; ?>
<div id="wi-hms-join-wrap" class="wi-hms-join-wrap"<?php echo $wi_hms_autostart ? ' hidden' : ''; ?>>
	<div class="wi-hms-join-hint" role="status">
		<?php
		if ( $wi_is_preview_request ) {
			esc_html_e( 'Preview: test your camera and microphone before going live.', 'webinar-ignition' );
		} else {
			esc_html_e( 'Click Join to open the video room (camera and microphone may be requested).', 'webinar-ignition' );
		}
		?>
	</div>
	<button type="button" class="wiButton wiButton-lg wi-hms-join-btn" id="wi-hms-join-btn">
		<?php esc_html_e( 'Join video room', 'webinar-ignition' ); ?>
	</button>
	<p id="wi-hms-join-error" class="wi-hms-join-error" style="color:#c00;margin-top:8px;" role="alert"></p>
</div>
<div id="wi-hms-root" class="wi-hms-root<?php echo $wi_hms_autostart ? ' wi-hms-root-preview' : ''; ?>" style="position:relative;width:100%;min-height:<?php echo $wi_hms_autostart ? 'min(560px,80vh)' : '320px'; ?>;height:100%;">
	<div class="wi-hms-loading" aria-hidden="true"><div class="wi-hms-loading-spinner"></div></div>
</div>
