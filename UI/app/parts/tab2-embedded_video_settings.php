<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var $input_get
 * @var $webinar_data
 */
$wi_embed_settings_is_integration_tab = ! empty( $wi_embed_settings_is_integration_tab );
$wi_video_type_toggle                 = function_exists( 'wi_resolve_webinar_video_type_toggle_for_display' )
	? wi_resolve_webinar_video_type_toggle_for_display( $webinar_data )
	: ( isset( $webinar_data->webinar_video_type_toggle ) ? $webinar_data->webinar_video_type_toggle : 'iframe' );
$wi_video_controls_value              = isset( $webinar_data->webinar_live_overlay ) && '' !== (string) $webinar_data->webinar_live_overlay
	? (string) $webinar_data->webinar_live_overlay
	: ( 'youtube' === $wi_video_type_toggle ? '1' : '0' );

if ( ! $wi_embed_settings_is_integration_tab ) {
	webinarignition_display_option(
		$input_get['id'],
		$wi_video_type_toggle,
		esc_html__( 'Video Type', 'webinar-ignition' ),
		'webinar_video_type_toggle',
		esc_html__( 'Choose between YouTube URL or embedded iframe code for live video.', 'webinar-ignition' ),
		esc_html__( 'YouTube Link', 'webinar-ignition' ) . ' [youtube], ' . esc_html__( 'Embedded Code', 'webinar-ignition' ) . ' [iframe]'
	);
	?>
	<div id="youtube-url-container">
		<?php include WEBINARIGNITION_PATH . 'UI/app/parts/tab2-youtube_video_settings.php'; ?>
	</div>
	<?php
}
?>

<div id="iframe-embed-container" class="wi-embed-iframe-only">
    <?php
    webinarignition_display_textarea(
        $input_get['id'],
        $webinar_data->webinar_live_video,
        esc_html__( 'Live Video Embed Code', 'webinar-ignition' ),
        'webinar_live_video',
        esc_html__( 'This is the embed code for the live streaming for the webinar, can be Youtube, Vimeo, YouStream, etc...', 'webinar-ignition' ),
        esc_html__( 'Live video embed code...', 'webinar-ignition' )
    );
    ?>

</div>


<?php
$wi_embed_multilingual_enabled = isset( $webinar_data->wi_embed_multilingual_enabled ) && 'yes' === (string) $webinar_data->wi_embed_multilingual_enabled;
$wi_embed_language_streams     = ( ! empty( $webinar_data->wi_embed_language_streams ) && is_array( $webinar_data->wi_embed_language_streams ) )
	? array_values( $webinar_data->wi_embed_language_streams )
	: array();
if ( ! empty( $wi_embed_language_streams ) ) {
	$wi_embed_language_streams = array_values(
		array_filter(
			$wi_embed_language_streams,
			static function ( $wi_embed_row ) {
				if ( ! is_array( $wi_embed_row ) ) {
					return false;
				}
				$wi_embed_label = isset( $wi_embed_row['label'] ) ? trim( (string) $wi_embed_row['label'] ) : '';
				$wi_embed_code  = isset( $wi_embed_row['embed_code'] ) ? trim( (string) $wi_embed_row['embed_code'] ) : '';
				return '' !== $wi_embed_label || '' !== $wi_embed_code;
			}
		)
	);
}
if ( empty( $wi_embed_language_streams ) ) {
	$wi_embed_language_streams = array(
		array(
			'label'      => 'Deutsch',
			'embed_code' => '',
			'is_default' => true,
		),
		array(
			'label'      => 'English',
			'embed_code' => '',
			'is_default' => false,
		),
	);
}
$wi_embed_language_default = 0;
foreach ( $wi_embed_language_streams as $wi_embed_index => $wi_embed_stream ) {
	if ( ! empty( $wi_embed_stream['is_default'] ) ) {
		$wi_embed_language_default = (int) $wi_embed_index;
		break;
	}
}
$wi_embed_next_row_index = count( $wi_embed_language_streams );
$wi_embed_lang_max_streams = function_exists( 'wi_embed_language_stream_max' ) ? wi_embed_language_stream_max() : 0;
$wi_embed_lang_min_streams  = defined( 'WI_EMBED_LANGUAGE_STREAM_MIN' ) ? (int) WI_EMBED_LANGUAGE_STREAM_MIN : 2;
?>
<div id="wi-embed-language-panel" class="editSection wi-embed-language-section wi-embed-language-stacked">
	<div class="wi-embed-language-intro">
		<div class="inputTitleCopy"><?php esc_html_e( 'Language streams', 'webinar-ignition' ); ?></div>
		<p class="description wi-embed-language-intro-text">
			<?php esc_html_e( 'Add as many iframe embed codes as you need (e.g. Deutsch, English, Français). Participants switch with buttons on the live video.', 'webinar-ignition' ); ?>
		</p>
		<label class="wi-embed-language-toggle-label">
			<input type="checkbox" name="wi_embed_multilingual_enabled" value="yes" <?php checked( $wi_embed_multilingual_enabled ); ?> id="wi_embed_multilingual_enabled">
			<?php esc_html_e( 'Show language switcher on video', 'webinar-ignition' ); ?>
		</label>
	</div>
	<div class="wi-embed-language-body">
	<style>
		#wi-embed-language-panel,
		#wi-embed-language-panel .inputSection,
		#wi_integration_embeded_video #wi-embed-language-panel {
			width: 100%;
			max-width: none;
			box-sizing: border-box;
		}
		.wi-embed-language-rows {
			width: 100%;
			max-width: 100%;
			margin-top: 12px;
		}
		.wi-embed-language-row {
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
		.wi-embed-language-row-remove {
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
		.wi-embed-language-row-head {
			display: grid;
			grid-template-columns: minmax(220px, 2fr) minmax(160px, 1fr);
			gap: 16px 24px;
			align-items: end;
			margin-bottom: 10px;
			width: 100%;
		}
		@media (max-width: 782px) {
			.wi-embed-language-row-head {
				grid-template-columns: 1fr;
			}
		}
		.wi-embed-language-row-head > div,
		.wi-embed-language-embed-field {
			min-width: 0;
			width: 100%;
		}
		.wi-embed-language-row label {
			display: block;
			font-weight: 600;
			margin-bottom: 6px;
		}
		.wi-embed-language-row-head input[type="text"] {
			display: block;
			width: 100% !important;
			max-width: 100% !important;
			box-sizing: border-box;
			min-height: 36px;
			padding: 6px 10px;
		}
		.wi-embed-language-embed-field {
			margin-top: 4px;
		}
		.wi-embed-language-row textarea,
		.wi-embed-language-embed-field textarea {
			display: block;
			width: 100% !important;
			max-width: 100% !important;
			min-height: 120px;
			box-sizing: border-box;
			padding: 10px 12px;
			font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
			font-size: 13px;
			line-height: 1.45;
			resize: vertical;
		}
		#wi-embed-add-language-stream { margin-top: 4px; }

		#wi-embed-language-panel.wi-embed-language-stacked {
			display: block !important;
		}
		#wi-embed-language-panel .wi-embed-language-intro,
		#wi-embed-language-panel .wi-embed-language-body {
			width: 100%;
			max-width: 100%;
			float: none;
			box-sizing: border-box;
		}
		#wi-embed-language-panel .wi-embed-language-intro {
			margin-bottom: 16px;
			padding-bottom: 12px;
			border-bottom: 1px dotted #e4e4e4;
		}
		#wi-embed-language-panel .wi-embed-language-intro .inputTitleCopy {
			font-size: 14px;
			font-weight: 700;
			margin: 0 0 8px;
		}
		#wi-embed-language-panel .wi-embed-language-intro-text {
			margin: 0 0 12px;
			max-width: 920px;
		}
		#wi-embed-language-panel .wi-embed-language-toggle-label {
			display: inline-flex;
			align-items: center;
			gap: 8px;
			font-weight: 600;
		}
	</style>
<div class="wi-embed-language-rows" id="wi-embed-language-rows" data-wi-next-index="<?php echo esc_attr( (string) $wi_embed_next_row_index ); ?>">
		<?php foreach ( $wi_embed_language_streams as $wi_embed_index => $wi_embed_stream ) : ?>
			<?php
			$wi_embed_label = isset( $wi_embed_stream['label'] ) ? (string) $wi_embed_stream['label'] : '';
			$wi_embed_code  = isset( $wi_embed_stream['embed_code'] ) ? (string) $wi_embed_stream['embed_code'] : '';
			?>
			<div class="wi-embed-language-row" data-wi-embed-row="<?php echo esc_attr( (string) $wi_embed_index ); ?>">
				<button type="button" class="button wi-embed-language-row-remove" title="<?php esc_attr_e( 'Remove stream', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Remove stream', 'webinar-ignition' ); ?>">×</button>
				<div class="wi-embed-language-row-head">
					<div>
						<label><?php esc_html_e( 'Button label', 'webinar-ignition' ); ?></label>
						<input type="text" name="wi_embed_language_streams[<?php echo esc_attr( (string) $wi_embed_index ); ?>][label]" value="<?php echo esc_attr( $wi_embed_label ); ?>" placeholder="<?php esc_attr_e( 'e.g. Deutsch', 'webinar-ignition' ); ?>">
					</div>
					<div class="wi-embed-language-default">
						<label>
							<input type="radio" name="wi_embed_language_default" value="<?php echo esc_attr( (string) $wi_embed_index ); ?>" <?php checked( (int) $wi_embed_index, $wi_embed_language_default ); ?>>
							<?php esc_html_e( 'Default on load', 'webinar-ignition' ); ?>
						</label>
					</div>
				</div>
				<div class="wi-embed-language-embed-field">
					<label><?php esc_html_e( 'Iframe embed code', 'webinar-ignition' ); ?></label>
					<textarea rows="8" cols="80" class="wi-embed-language-embed-code" name="wi_embed_language_streams[<?php echo esc_attr( (string) $wi_embed_index ); ?>][embed_code]" placeholder="<?php esc_attr_e( '<iframe src=...></iframe>', 'webinar-ignition' ); ?>"><?php echo esc_textarea( $wi_embed_code ); ?></textarea>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
	<p>
		<button type="button" class="button button-secondary" id="wi-embed-add-language-stream">
			<?php esc_html_e( 'Add language stream', 'webinar-ignition' ); ?>
		</button>
	</p>
		<p class="description" id="wi-embed-language-stream-hint"><?php
		if ( $wi_embed_lang_max_streams > 0 ) {
			printf(
				/* translators: 1: minimum streams, 2: maximum streams */
				esc_html__( 'Add between %1$d and %2$d language streams (each with iframe embed code) for the switcher. The default stream is copied to Live Video Embed Code on save.', 'webinar-ignition' ),
				(int) $wi_embed_lang_min_streams,
				(int) $wi_embed_lang_max_streams
			);
		} else {
			printf(
				/* translators: %d: minimum streams */
				esc_html__( 'Add at least %d language streams (no upper limit). Each needs iframe embed code. The default stream is copied to Live Video Embed Code on save.', 'webinar-ignition' ),
				(int) $wi_embed_lang_min_streams
			);
		}
		?></p>
	</div>
</div>
<script>
(function($) {
	var wiEmbedLangMaxStreams = <?php echo (int) $wi_embed_lang_max_streams; ?>;
	function wiEmbedLangRowsContainer() {
		return $('#wi-embed-language-rows');
	}
	function wiEmbedLangNextIndex() {
		var $c = wiEmbedLangRowsContainer();
		var next = parseInt($c.attr('data-wi-next-index'), 10);
		if (isNaN(next)) {
			next = $c.find('.wi-embed-language-row').length;
		}
		$c.attr('data-wi-next-index', String(next + 1));
		return next;
	}
	function wiEmbedLangRefreshRemoveButtons() {
		var rows = wiEmbedLangRowsContainer().find('.wi-embed-language-row');
		rows.find('.wi-embed-language-row-remove').prop('disabled', rows.length <= 1);
	}
	function wiEmbedLangRefreshAddButton() {
		var rows = wiEmbedLangRowsContainer().find('.wi-embed-language-row');
		var atMax = wiEmbedLangMaxStreams > 0 && rows.length >= wiEmbedLangMaxStreams;
		$('#wi-embed-add-language-stream').prop('disabled', atMax);
	}
	function wiEmbedLangBuildRow(index) {
		var labelPh = <?php echo wp_json_encode( __( 'e.g. Deutsch', 'webinar-ignition' ) ); ?>;
		var iframePh = <?php echo wp_json_encode( __( '<iframe src=...></iframe>', 'webinar-ignition' ) ); ?>;
		var btnLabel = <?php echo wp_json_encode( __( 'Button label', 'webinar-ignition' ) ); ?>;
		var iframeLabel = <?php echo wp_json_encode( __( 'Iframe embed code', 'webinar-ignition' ) ); ?>;
		var defaultLabel = <?php echo wp_json_encode( __( 'Default on load', 'webinar-ignition' ) ); ?>;
		var removeTitle = <?php echo wp_json_encode( __( 'Remove stream', 'webinar-ignition' ) ); ?>;
		var isFirst = wiEmbedLangRowsContainer().find('.wi-embed-language-row').length === 0;
		var defaultChecked = isFirst ? ' checked' : '';
		return '<div class="wi-embed-language-row" data-wi-embed-row="' + index + '">' +
			'<button type="button" class="button wi-embed-language-row-remove" title="' + removeTitle + '" aria-label="' + removeTitle + '">×</button>' +
			'<div class="wi-embed-language-row-head">' +
			'<div><label>' + btnLabel + '</label>' +
			'<input type="text" name="wi_embed_language_streams[' + index + '][label]" value="" placeholder="' + labelPh + '"></div>' +
			'<div class="wi-embed-language-default"><label>' +
			'<input type="radio" name="wi_embed_language_default" value="' + index + '"' + defaultChecked + '> ' + defaultLabel +
			'</label></div></div>' +
			'<div class="wi-embed-language-embed-field"><label>' + iframeLabel + '</label>' +
			'<textarea rows="8" cols="80" class="wi-embed-language-embed-code" name="wi_embed_language_streams[' + index + '][embed_code]" placeholder="' + iframePh + '"></textarea></div>' +
			'</div>';
	}
	$(document).on('click', '#wi-embed-add-language-stream', function(e) {
		e.preventDefault();
		var rows = wiEmbedLangRowsContainer().find('.wi-embed-language-row');
		if (wiEmbedLangMaxStreams > 0 && rows.length >= wiEmbedLangMaxStreams) {
			return;
		}
		var index = wiEmbedLangNextIndex();
		wiEmbedLangRowsContainer().append(wiEmbedLangBuildRow(index));
		wiEmbedLangRefreshRemoveButtons();
		wiEmbedLangRefreshAddButton();
	});
	$(document).on('click', '.wi-embed-language-row-remove', function(e) {
		e.preventDefault();
		var $row = $(this).closest('.wi-embed-language-row');
		if (wiEmbedLangRowsContainer().find('.wi-embed-language-row').length <= 1) {
			return;
		}
		var wasDefault = $row.find('input[type=radio][name=wi_embed_language_default]').is(':checked');
		$row.remove();
		if (wasDefault) {
			wiEmbedLangRowsContainer().find('.wi-embed-language-row').first()
				.find('input[type=radio][name=wi_embed_language_default]').prop('checked', true);
		}
		wiEmbedLangRefreshRemoveButtons();
		wiEmbedLangRefreshAddButton();
	});
	$(function() {
		wiEmbedLangRefreshRemoveButtons();
		wiEmbedLangRefreshAddButton();
	});
})(jQuery);
</script>


<div id="wi-embed-video-controls-panel" class="wi-integration-video-controls-panel" data-wi-video-controls-panel="embed">
<?php
webinarignition_display_option(
    $input_get['id'],
    $wi_video_controls_value,
    esc_html__( 'Video Controls', 'webinar-ignition' ),
    'webinar_live_overlay',
    esc_html__( "Embedded iframe videos default to enabled controls. YouTube uses the WebinarIgnition mute/unmute play overlay, so controls default to disabled when YouTube is selected. NB: This feature won't work with Zoom since users may need to sign in.", 'webinar-ignition' ),
    esc_html__( 'enabled', 'webinar-ignition' ) . ' [0], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [1]' );
?>
</div>
<?php
webinarignition_display_color(
    $input_get['id'],
    $webinar_data->webinar_live_bgcolor,
    esc_html__( 'Live Video Background Color', 'webinar-ignition' ),
    'webinar_live_bgcolor',
    esc_html__( 'This is the color for the area around the video...', 'webinar-ignition' ),
    '#000000' );
webinarignition_display_info(
    esc_html__( 'Note: Live Embed Code', 'webinar-ignition' ),
    esc_html__( 'This is the embed code the live streaming service gives you, it is automatically resized to fit: 920px by 518px...', 'webinar-ignition' )
);
?>
<script>
jQuery(document).ready(function($) {
    var wiEmbedIntegrationTab = <?php echo $wi_embed_settings_is_integration_tab ? 'true' : 'false'; ?>;

    function wiVideoControlsPanelSelector(videoType) {
        if (videoType === 'youtube') {
            return '#wi-youtube-video-controls-panel';
        }
        return '#wi-embed-video-controls-panel';
    }

    function setVideoControlsDefault(value, videoType) {
        var panelSelector = wiVideoControlsPanelSelector(videoType || ($('#webinar_video_type_toggle').val() || 'iframe'));
        var $panel = $(panelSelector);
        if (!$panel.length) {
            $panel = $('.wi-integration-video-controls-panel').first();
        }
        var input = $panel.find('input[name="webinar_live_overlay"]');
        if (!input.length) {
            return;
        }
        input.val(value);
        $panel.find('.opts-grp-webinar_live_overlay').removeClass('optionSelectorSelected');
        $panel.find('.opts-grp-webinar_live_overlay .iconOpts').removeClass('icon-circle').addClass('icon-circle-blank');
        $panel.find('.opts-grp-webinar_live_overlay[data-value="' + value + '"]').addClass('optionSelectorSelected')
            .find('.iconOpts').removeClass('icon-circle-blank').addClass('icon-circle');
    }

    function toggleVideoFields(applyControlsDefault) {
        if (wiEmbedIntegrationTab) {
            $('#iframe-embed-container, #wi-embed-language-panel').show();
            return;
        }
        var videoType = $('#webinar_video_type_toggle').val() || $('input[name="webinar_video_type_toggle"]:checked').val() || 'iframe';
        var youtubeContainer = $('#youtube-url-container');
        var iframeContainer = $('#iframe-embed-container');
        var embedLangPanel = $('#wi-embed-language-panel');

        if (videoType === 'youtube') {
            youtubeContainer.show();
            iframeContainer.hide();
            embedLangPanel.hide();
            if (applyControlsDefault) {
                setVideoControlsDefault('1', 'youtube');
            }
        } else {
            youtubeContainer.hide();
            iframeContainer.show();
            embedLangPanel.show();
            if (applyControlsDefault) {
                setVideoControlsDefault('0', 'iframe');
            }
        }
    }

    if (!wiEmbedIntegrationTab) {
        setTimeout(function() {
            toggleVideoFields(false);
        }, 100);
        $('.opts-grp-webinar_video_type_toggle').on('click', function() {
            setTimeout(function() {
                toggleVideoFields(true);
            }, 0);
        });
        $('input[name="webinar_video_type_toggle"]').on('change', function() {
            toggleVideoFields(true);
        });
    }

    function toggleEmbedMultilingual() {
        var on = $('#wi_embed_multilingual_enabled').is(':checked');
        var singleWrap = $('#iframe-embed-container .editSection').first();
        if (!singleWrap.length) {
            singleWrap = $('#webinar_live_video').closest('.editSection');
        }
        if (on) {
            singleWrap.slideUp(150);
        } else {
            singleWrap.slideUp(0).slideDown(150);
        }
    }
    $('#wi_embed_multilingual_enabled').on('change', toggleEmbedMultilingual);
    toggleEmbedMultilingual();
});

</script>

