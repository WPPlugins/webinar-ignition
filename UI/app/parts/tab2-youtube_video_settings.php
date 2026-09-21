<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * YouTube-only live video fields (Integration → YouTube tab).
 * P118 #A1214: Room name + URL rows (wi_youtube_streams), global GDPR/resume/controls below.
 *
 * @var $input_get
 * @var $webinar_data
 */

$wi_yt_multilingual_enabled = isset( $webinar_data->wi_youtube_multilingual_enabled ) && 'yes' === (string) $webinar_data->wi_youtube_multilingual_enabled;
$wi_yt_streams              = ( ! empty( $webinar_data->wi_youtube_streams ) && is_array( $webinar_data->wi_youtube_streams ) )
	? array_values( $webinar_data->wi_youtube_streams )
	: array();
if ( ! empty( $wi_yt_streams ) ) {
	$wi_yt_streams = array_values(
		array_filter(
			$wi_yt_streams,
			static function ( $wi_yt_row ) {
				if ( ! is_array( $wi_yt_row ) ) {
					return false;
				}
				$wi_yt_label = isset( $wi_yt_row['label'] ) ? trim( (string) $wi_yt_row['label'] ) : '';
				$wi_yt_url   = isset( $wi_yt_row['youtube_url'] ) ? trim( (string) $wi_yt_row['youtube_url'] ) : '';
				return '' !== $wi_yt_label || '' !== $wi_yt_url;
			}
		)
	);
}
// #A1216: migrate single webinar_youtube_url into the first room row when streams are empty.
$wi_yt_legacy_url = isset( $webinar_data->webinar_youtube_url ) ? trim( (string) $webinar_data->webinar_youtube_url ) : '';
if ( empty( $wi_yt_streams ) ) {
	$wi_yt_streams = array(
		array(
			'label'       => 'Deutsch',
			'youtube_url' => $wi_yt_legacy_url,
			'is_default'  => true,
		),
		array(
			'label'       => 'English',
			'youtube_url' => '',
			'is_default'  => false,
		),
	);
}
$wi_yt_default = 0;
foreach ( $wi_yt_streams as $wi_yt_index => $wi_yt_stream ) {
	if ( ! empty( $wi_yt_stream['is_default'] ) ) {
		$wi_yt_default = (int) $wi_yt_index;
		break;
	}
}
$wi_yt_next_row_index = count( $wi_yt_streams );
$wi_yt_max_streams    = function_exists( 'wi_youtube_stream_max' ) ? wi_youtube_stream_max() : 0;
$wi_yt_min_streams    = defined( 'WI_YOUTUBE_STREAM_MIN' ) ? (int) WI_YOUTUBE_STREAM_MIN : 2;
?>
<div id="wi-youtube-rooms-panel" class="editSection wi-yt-rooms-section wi-yt-rooms-stacked">
	<div class="wi-yt-rooms-intro">
		<div class="inputTitleCopy"><?php esc_html_e( 'YouTube rooms', 'webinar-ignition' ); ?></div>
		<p class="description wi-yt-rooms-intro-text">
			<?php esc_html_e( 'Add as many rooms as you need (room name + YouTube URL). Participants switch with buttons on the live video. GDPR, resume, and controls below apply to every room.', 'webinar-ignition' ); ?>
		</p>
		<label class="wi-yt-rooms-toggle-label">
			<input type="checkbox" name="wi_youtube_multilingual_enabled" value="yes" <?php checked( $wi_yt_multilingual_enabled ); ?> id="wi_youtube_multilingual_enabled">
			<?php esc_html_e( 'Show room switcher on video', 'webinar-ignition' ); ?>
		</label>
	</div>
	<div class="wi-yt-rooms-body">
	<style>
		#wi-youtube-rooms-panel,
		#wi-youtube-rooms-panel .inputSection,
		#wi_integration_youtube #wi-youtube-rooms-panel {
			width: 100%;
			max-width: none;
			box-sizing: border-box;
		}
		.wi-yt-rooms-rows {
			width: 100%;
			max-width: 100%;
			margin-top: 12px;
		}
		.wi-yt-room-row {
			width: 100%;
			max-width: 100%;
			box-sizing: border-box;
			border: 1px solid #dcdcde;
			border-radius: 6px;
			background: #fff;
			padding: 14px 14px 16px 44px;
			margin-bottom: 12px;
			position: relative;
		}
		.wi-yt-room-row-remove {
			position: absolute;
			top: 10px;
			left: 10px;
			width: 28px;
			height: 28px;
			padding: 0;
			line-height: 26px;
			text-align: center;
			border-radius: 4px;
		}
		.wi-yt-room-row-head {
			display: grid;
			grid-template-columns: minmax(180px, 1.2fr) minmax(220px, 2fr) minmax(140px, 1fr);
			gap: 16px 24px;
			align-items: end;
			width: 100%;
		}
		@media (max-width: 782px) {
			.wi-yt-room-row-head {
				grid-template-columns: 1fr;
			}
		}
		.wi-yt-room-row-head > div {
			min-width: 0;
			width: 100%;
		}
		.wi-yt-room-row label {
			display: block;
			font-weight: 600;
			margin-bottom: 6px;
		}
		.wi-yt-room-row-head input[type="text"],
		.wi-yt-room-row-head input[type="url"] {
			display: block;
			width: 100% !important;
			max-width: 100% !important;
			box-sizing: border-box;
			min-height: 36px;
			padding: 6px 10px;
		}
		#wi-yt-add-room { margin-top: 4px; }
		#wi-youtube-rooms-panel.wi-yt-rooms-stacked {
			display: block !important;
		}
		#wi-youtube-rooms-panel .wi-yt-rooms-intro,
		#wi-youtube-rooms-panel .wi-yt-rooms-body {
			width: 100%;
			max-width: 100%;
			float: none;
			box-sizing: border-box;
		}
		#wi-youtube-rooms-panel .wi-yt-rooms-intro {
			margin-bottom: 16px;
			padding-bottom: 12px;
			border-bottom: 1px dotted #e4e4e4;
		}
		#wi-youtube-rooms-panel .wi-yt-rooms-intro .inputTitleCopy {
			font-size: 14px;
			font-weight: 700;
			margin: 0 0 8px;
		}
		#wi-youtube-rooms-panel .wi-yt-rooms-intro-text {
			margin: 0 0 12px;
			max-width: 920px;
		}
		#wi-youtube-rooms-panel .wi-yt-rooms-toggle-label {
			display: inline-flex;
			align-items: center;
			gap: 8px;
			font-weight: 600;
		}
	</style>
	<div class="wi-yt-rooms-rows" id="wi-yt-rooms-rows" data-wi-next-index="<?php echo esc_attr( (string) $wi_yt_next_row_index ); ?>">
		<?php foreach ( $wi_yt_streams as $wi_yt_index => $wi_yt_stream ) : ?>
			<?php
			$wi_yt_label = isset( $wi_yt_stream['label'] ) ? (string) $wi_yt_stream['label'] : '';
			$wi_yt_url   = isset( $wi_yt_stream['youtube_url'] ) ? (string) $wi_yt_stream['youtube_url'] : '';
			?>
			<div class="wi-yt-room-row" data-wi-yt-row="<?php echo esc_attr( (string) $wi_yt_index ); ?>">
				<button type="button" class="button wi-yt-room-row-remove" title="<?php esc_attr_e( 'Remove room', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Remove room', 'webinar-ignition' ); ?>">×</button>
				<div class="wi-yt-room-row-head">
					<div>
						<label><?php esc_html_e( 'Room name', 'webinar-ignition' ); ?></label>
						<input type="text" name="wi_youtube_streams[<?php echo esc_attr( (string) $wi_yt_index ); ?>][label]" value="<?php echo esc_attr( $wi_yt_label ); ?>" placeholder="<?php esc_attr_e( 'e.g. Deutsch', 'webinar-ignition' ); ?>">
					</div>
					<div>
						<label><?php esc_html_e( 'YouTube URL', 'webinar-ignition' ); ?></label>
						<input type="url" name="wi_youtube_streams[<?php echo esc_attr( (string) $wi_yt_index ); ?>][youtube_url]" value="<?php echo esc_attr( $wi_yt_url ); ?>" placeholder="<?php esc_attr_e( 'https://www.youtube.com/watch?v=...', 'webinar-ignition' ); ?>">
					</div>
					<div class="wi-yt-room-default">
						<label>
							<input type="radio" name="wi_youtube_default" value="<?php echo esc_attr( (string) $wi_yt_index ); ?>" <?php checked( (int) $wi_yt_index, $wi_yt_default ); ?>>
							<?php esc_html_e( 'Default on load', 'webinar-ignition' ); ?>
						</label>
					</div>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<p>
		<button type="button" class="button button-secondary" id="wi-yt-add-room">
			<?php esc_html_e( 'Add room', 'webinar-ignition' ); ?>
		</button>
	</p>
		<p class="description" id="wi-yt-rooms-hint"><?php
		if ( $wi_yt_max_streams > 0 ) {
			printf(
				/* translators: 1: minimum rooms, 2: maximum rooms */
				esc_html__( 'Add between %1$d and %2$d rooms (each with a YouTube URL) for the switcher. The default room is copied to the single YouTube URL field on save.', 'webinar-ignition' ),
				(int) $wi_yt_min_streams,
				(int) $wi_yt_max_streams
			);
		} else {
			printf(
				/* translators: %d: minimum rooms */
				esc_html__( 'Add at least %d rooms (no upper limit). Each needs a YouTube URL. The default room is copied to the single YouTube URL field on save.', 'webinar-ignition' ),
				(int) $wi_yt_min_streams
			);
		}
		?></p>
	</div>
</div>
<script>
(function($) {
	var wiYtMaxStreams = <?php echo (int) $wi_yt_max_streams; ?>;
	function wiYtRowsContainer() {
		return $('#wi-yt-rooms-rows');
	}
	function wiYtNextIndex() {
		var $c = wiYtRowsContainer();
		var next = parseInt($c.attr('data-wi-next-index'), 10);
		if (isNaN(next)) {
			next = $c.find('.wi-yt-room-row').length;
		}
		$c.attr('data-wi-next-index', String(next + 1));
		return next;
	}
	function wiYtRefreshRemoveButtons() {
		var rows = wiYtRowsContainer().find('.wi-yt-room-row');
		rows.find('.wi-yt-room-row-remove').prop('disabled', rows.length <= 1);
	}
	function wiYtRefreshAddButton() {
		var rows = wiYtRowsContainer().find('.wi-yt-room-row');
		var atMax = wiYtMaxStreams > 0 && rows.length >= wiYtMaxStreams;
		$('#wi-yt-add-room').prop('disabled', atMax);
	}
	function wiYtBuildRow(index) {
		var labelPh = <?php echo wp_json_encode( __( 'e.g. Deutsch', 'webinar-ignition' ) ); ?>;
		var urlPh = <?php echo wp_json_encode( __( 'https://www.youtube.com/watch?v=...', 'webinar-ignition' ) ); ?>;
		var roomLabel = <?php echo wp_json_encode( __( 'Room name', 'webinar-ignition' ) ); ?>;
		var urlLabel = <?php echo wp_json_encode( __( 'YouTube URL', 'webinar-ignition' ) ); ?>;
		var defaultLabel = <?php echo wp_json_encode( __( 'Default on load', 'webinar-ignition' ) ); ?>;
		var removeTitle = <?php echo wp_json_encode( __( 'Remove room', 'webinar-ignition' ) ); ?>;
		var isFirst = wiYtRowsContainer().find('.wi-yt-room-row').length === 0;
		var defaultChecked = isFirst ? ' checked' : '';
		return '<div class="wi-yt-room-row" data-wi-yt-row="' + index + '">' +
			'<button type="button" class="button wi-yt-room-row-remove" title="' + removeTitle + '" aria-label="' + removeTitle + '">×</button>' +
			'<div class="wi-yt-room-row-head">' +
			'<div><label>' + roomLabel + '</label>' +
			'<input type="text" name="wi_youtube_streams[' + index + '][label]" value="" placeholder="' + labelPh + '"></div>' +
			'<div><label>' + urlLabel + '</label>' +
			'<input type="url" name="wi_youtube_streams[' + index + '][youtube_url]" value="" placeholder="' + urlPh + '"></div>' +
			'<div class="wi-yt-room-default"><label>' +
			'<input type="radio" name="wi_youtube_default" value="' + index + '"' + defaultChecked + '> ' + defaultLabel +
			'</label></div></div></div>';
	}
	$(document).on('click', '#wi-yt-add-room', function(e) {
		e.preventDefault();
		var rows = wiYtRowsContainer().find('.wi-yt-room-row');
		if (wiYtMaxStreams > 0 && rows.length >= wiYtMaxStreams) {
			return;
		}
		var index = wiYtNextIndex();
		wiYtRowsContainer().append(wiYtBuildRow(index));
		wiYtRefreshRemoveButtons();
		wiYtRefreshAddButton();
	});
	$(document).on('click', '.wi-yt-room-row-remove', function(e) {
		e.preventDefault();
		var $row = $(this).closest('.wi-yt-room-row');
		if (wiYtRowsContainer().find('.wi-yt-room-row').length <= 1) {
			return;
		}
		var wasDefault = $row.find('input[type=radio][name=wi_youtube_default]').is(':checked');
		$row.remove();
		if (wasDefault) {
			wiYtRowsContainer().find('.wi-yt-room-row').first()
				.find('input[type=radio][name=wi_youtube_default]').prop('checked', true);
		}
		wiYtRefreshRemoveButtons();
		wiYtRefreshAddButton();
	});
	function toggleYtSingleUrl() {
		var on = $('#wi_youtube_multilingual_enabled').is(':checked');
		var $single = $('#wi-youtube-single-url-wrap');
		if (!$single.length) {
			return;
		}
		if (on) {
			$single.slideUp(150);
		} else {
			$single.slideUp(0).slideDown(150);
		}
	}
	$(function() {
		wiYtRefreshRemoveButtons();
		wiYtRefreshAddButton();
		$('#wi_youtube_multilingual_enabled').on('change', toggleYtSingleUrl);
		toggleYtSingleUrl();
	});
})(jQuery);
</script>

<div id="wi-youtube-single-url-wrap">
<?php
webinarignition_display_field(
	$input_get['id'],
	$webinar_data->webinar_youtube_url,
	esc_html__( 'YouTube URL', 'webinar-ignition' ),
	'webinar_youtube_url',
	esc_html__( 'Enter the full YouTube video URL (e.g., https://www.youtube.com/watch?v=VIDEO_ID)', 'webinar-ignition' ),
	esc_html__( 'https://www.youtube.com/watch?v=...', 'webinar-ignition' )
);
?>
</div>

<?php
webinarignition_display_option(
	$input_get['id'],
	$webinar_data->webinar_youtube_gdpr,
	esc_html__( 'YouTube GDPR', 'webinar-ignition' ),
	'webinar_youtube_gdpr',
	esc_html__( 'Enable GDPR-compliant YouTube player', 'webinar-ignition' ),
	esc_html__( 'Yes', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'No', 'webinar-ignition' ) . ' [no]'
);

$wi_yt_resume_value = isset( $webinar_data->webinar_youtube_resume_on_reload )
	&& 'no' === $webinar_data->webinar_youtube_resume_on_reload ? 'no' : 'yes';
webinarignition_display_option(
	$input_get['id'],
	$wi_yt_resume_value,
	esc_html__( 'Resume on Tab Reload', 'webinar-ignition' ),
	'webinar_youtube_resume_on_reload',
	esc_html__( 'When enabled, reloading the tab (F5) continues the video from where the viewer left off. A hard reload (Ctrl/Cmd+Shift+R) or opening a fresh tab always restarts from the beginning.', 'webinar-ignition' ),
	esc_html__( 'Yes', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'No', 'webinar-ignition' ) . ' [no]'
);
?>
<div id="wi-youtube-video-controls-panel" class="wi-integration-video-controls-panel" data-wi-video-controls-panel="youtube">
<?php
$wi_yt_video_controls_value = isset( $webinar_data->webinar_live_overlay ) && '' !== (string) $webinar_data->webinar_live_overlay
	? (string) $webinar_data->webinar_live_overlay
	: '1';
webinarignition_display_option(
	$input_get['id'],
	$wi_yt_video_controls_value,
	esc_html__( 'Video Controls', 'webinar-ignition' ),
	'webinar_live_overlay',
	esc_html__( "Embedded iframe videos default to enabled controls. YouTube uses the WebinarIgnition mute/unmute play overlay, so controls default to disabled when YouTube is selected. NB: This feature won't work with Zoom since users may need to sign in.", 'webinar-ignition' ),
	esc_html__( 'enabled', 'webinar-ignition' ) . ' [0], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [1]'
);
?>
</div>
