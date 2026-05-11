<?php
/**
 * @var $input_get
 * @var $webinar_data
 */

$statusCheck = WebinarignitionLicense::webinarignition_get_license_level();

$cfg = function_exists( 'wi_get_100ms_streaming_config' )
	? wi_get_100ms_streaming_config( $webinar_data )
	: array(
		'management_token' => (string) get_option( 'hundered_ms_management_token', '' ),
		'template_id'      => '',
		'subdomain'        => '',
	);

$hundered_ms_management_token = $cfg['management_token'];
$room_id                       = ! empty( $webinar_data->hunderedms_template_room_id ) ? esc_html( $webinar_data->hunderedms_template_room_id ) : '';
$hundered_template             = ! empty( $webinar_data->hunderedms_template ) ? esc_html( $webinar_data->hunderedms_template ) : '';
$hundered_ms_template_subdomain = ! empty( $webinar_data->hundered_ms_template_subdomain ) ? esc_html( $webinar_data->hundered_ms_template_subdomain ) : '';
$wi_100ms_uses_global           = function_exists( 'wi_streaming_use_global_100ms' ) && wi_streaming_use_global_100ms( $webinar_data );
$wi_100ms_default_streams       = array(
	array(
		'label'         => 'Deutsch',
		'language_code' => 'de',
		'hms_role'      => 'viewer-deutsch',
		'is_default'    => true,
	),
	array(
		'label'         => 'English',
		'language_code' => 'en',
		'hms_role'      => 'viewer-english',
		'is_default'    => false,
	),
);
$wi_100ms_global_streams        = get_option( 'wi_100ms_default_room_switcher_streams', array() );
$wi_100ms_has_webinar_switch    = isset( $webinar_data->wi_100ms_multilingual_enabled );
$wi_100ms_multilingual_enabled  = $wi_100ms_has_webinar_switch
	? ( 'yes' === (string) $webinar_data->wi_100ms_multilingual_enabled )
	: ( $wi_100ms_uses_global && 'yes' === (string) get_option( 'wi_100ms_default_room_switcher_enabled', 'no' ) );
$wi_100ms_language_streams      = ! empty( $webinar_data->wi_100ms_language_streams ) && is_array( $webinar_data->wi_100ms_language_streams )
	? $webinar_data->wi_100ms_language_streams
	: array();

if ( empty( $wi_100ms_language_streams ) && $wi_100ms_uses_global && is_array( $wi_100ms_global_streams ) && ! empty( $wi_100ms_global_streams ) ) {
	$wi_100ms_language_streams = $wi_100ms_global_streams;
}
if ( empty( $wi_100ms_language_streams ) ) {
	$wi_100ms_language_streams = $wi_100ms_default_streams;
}

if ( $wi_100ms_uses_global ) {
	$def_tid = (string) get_option( 'wi_100ms_default_template_id', '' );
	$def_sub = (string) get_option( 'wi_100ms_default_template_subdomain', '' );
	if ( '' !== $def_tid ) {
		$hundered_template = $def_tid;
	}
	if ( '' !== $def_sub ) {
		$hundered_ms_template_subdomain = $def_sub;
	}
}

$hundered_ms_templates = array();
if ( '' !== $hundered_ms_management_token ) {
	$hundered_ms_templates = WebinarignitionManager::get_100ms_templates( $hundered_ms_management_token );
}

$wi_100ms_template_subdomain_map = get_option( 'wi_100ms_template_subdomain_map', array() );
if ( ! is_array( $wi_100ms_template_subdomain_map ) ) {
	$wi_100ms_template_subdomain_map = array();
}
if ( '' !== $hundered_template && '' !== $hundered_ms_template_subdomain ) {
	$wi_100ms_template_subdomain_map[ $hundered_template ] = $hundered_ms_template_subdomain;
}
?>
<div class="editSection infoSection">
	<p>
		<?php
		printf(
			/* translators: 1: open anchor tag, 2: close anchor tag */
			esc_html__(
				'Go to 100ms %1$sDeveloper Settings%2$s and copy the management token. You can load templates without saving the whole webinar.',
				'webinar-ignition'
			),
			'<a href="https://dashboard.100ms.live/developer" target="_blank" rel="noopener noreferrer">',
			'</a>',
		);
		?>
	</p>
</div>
<?php
webinarignition_display_field(
	$input_get['id'],
	$hundered_ms_management_token,
	esc_html__( '100MS Management Token', 'webinar-ignition' ),
	'hundered_ms_token',
	esc_html__( 'Paste your 100ms management token here.', 'webinar-ignition' ),
	''
);
?>
<p class="description" style="margin: -10px 0 15px;">
	<button type="button" class="button" id="wi-100ms-load-templates"><?php esc_html_e( 'Load templates from 100ms', 'webinar-ignition' ); ?></button>
	<span id="wi-100ms-templates-status" class="description" style="margin-left:8px;"></span>
</p>
<div class="editSection infoSection">
	<p>
		<?php
		printf(
			/* translators: 1: open anchor tag, 2: close anchor tag */
			esc_html__(
				'Create templates in the 100ms %1$sDashboard%2$s. Pick one below and save the webinar to create the room and join codes.',
				'webinar-ignition'
			),
			'<a href="https://dashboard.100ms.live/dashboard" target="_blank" rel="noopener noreferrer">',
			'</a>',
		);
		?>
	</p>
</div>
<div class="editSection">
	<div class="inputTitle">
		<div class="inputTitleCopy"><?php esc_html_e( 'Select template', 'webinar-ignition' ); ?></div>
	</div>
	<div class="inputSection">
		<select
			name="hunderedms_template"
			id="hunderedms_template"
			class="form-control"
			data-subdomain-map="<?php echo esc_attr( wp_json_encode( $wi_100ms_template_subdomain_map ) ); ?>"
		>
			<option value=""><?php esc_html_e( 'Select 100MS template', 'webinar-ignition' ); ?></option>
			<?php
			if ( is_array( $hundered_ms_templates ) && ! empty( $hundered_ms_templates ) ) {
				foreach ( $hundered_ms_templates as $template ) {
					if ( empty( $template['id'] ) ) {
						continue;
					}
					$selected = ( $hundered_template === $template['id'] ) ? 'selected' : '';
					echo '<option value="' . esc_attr( $template['id'] ) . '" ' . $selected . '>' . esc_html( $template['name'] ?? $template['id'] ) . '</option>';
				}
			}
			?>
		</select>
	</div>
</div>
<div class="editSection infoSection">
	<p>
		<?php
		esc_html_e(
			'Copy the subdomain of the selected template (e.g. your-subdomain.app.100ms.live) and paste it below. WebinarIgnition remembers the pairing after saving and can prefill it the next time you choose this template.',
			'webinar-ignition'
		);
		?>
	</p>
	<p id="wi-100ms-subdomain-pairing-status" class="description" style="margin-top:8px;"></p>
</div>
<?php
webinarignition_display_field(
	$input_get['id'],
	$hundered_ms_template_subdomain,
	esc_html__( '100MS template subdomain', 'webinar-ignition' ),
	'hundered_ms_template_subdomain',
	esc_html__( 'Example: your-subdomain.app.100ms.live', 'webinar-ignition' ),
	''
);

?>
<div class="editSection">
	<div class="inputTitle">
		<div class="inputTitleCopy"><?php esc_html_e( 'Room switcher', 'webinar-ignition' ); ?></div>
	</div>
	<div class="inputSection">
		<p class="description" style="margin-top: 0;">
			<?php
			esc_html_e(
				'Optional: show room buttons in the live room. Use them for breakout rooms with different languages, topics, or levels. The matching 100ms roles must exist in the selected 100ms template; WebinarIgnition stores the room codes after saving.',
				'webinar-ignition'
			);
			?>
		</p>
		<label>
			<input type="checkbox" name="wi_100ms_multilingual_enabled" value="yes" <?php checked( $wi_100ms_multilingual_enabled ); ?>>
			<?php esc_html_e( 'Show room switcher in the 100ms live room', 'webinar-ignition' ); ?>
		</label>
	</div>
</div>
<div class="editSection infoSection" style="margin-top: 12px;">
	<p>
		<strong><?php esc_html_e( 'Recreate 100ms room and codes', 'webinar-ignition' ); ?></strong><br>
		<?php esc_html_e( 'Use this after changing roles in the 100ms template. WebinarIgnition will create a fresh 100ms room and detect the new role codes on save.', 'webinar-ignition' ); ?>
	</p>
	<input type="hidden" name="wi_100ms_recreate_room" id="wi_100ms_recreate_room" value="no">
	<button type="button" class="button" id="wi-100ms-recreate-room-codes">
		<?php esc_html_e( 'Recreate room + codes on save', 'webinar-ignition' ); ?>
	</button>
	<span class="description" style="margin-left:8px;">
		<?php esc_html_e( 'Existing 100ms room links stop working after the new room is saved.', 'webinar-ignition' ); ?>
	</span>
	<script>
		document.addEventListener('click', function(event) {
			var button = event.target.closest ? event.target.closest('#wi-100ms-recreate-room-codes') : null;
			if (!button) {
				return;
			}
			event.preventDefault();
			if (!window.confirm('<?php echo esc_js( __( 'Create a fresh 100ms room and new role codes now? Existing 100ms room links will stop working after save.', 'webinar-ignition' ) ); ?>')) {
				return;
			}
			var recreateInput = document.getElementById('wi_100ms_recreate_room');
			if (recreateInput) {
				recreateInput.value = 'yes';
			}
			var saveButton = document.getElementById('saveIt') || document.querySelector('.saveIt');
			if (saveButton) {
				saveButton.click();
			}
		});
	</script>
</div>
<div class="editSection wi-100ms-language-roles-section">
	<style>
		.wi-100ms-language-roles {
			max-width: 100%;
		}
		.wi-100ms-language-row {
			display: grid;
			grid-template-columns: minmax(70px, 0.6fr) minmax(150px, 1.2fr) minmax(80px, 0.6fr) minmax(170px, 1.4fr) minmax(90px, 0.7fr);
			gap: 10px;
			align-items: end;
			padding: 12px;
			border: 1px solid #dcdcde;
			border-radius: 6px;
			background: #fff;
			margin-bottom: 10px;
			box-sizing: border-box;
		}
		.wi-100ms-language-row label {
			display: block;
			font-weight: 600;
			margin-bottom: 4px;
		}
		.wi-100ms-language-row input[type="text"] {
			width: 100%;
			max-width: 100%;
			box-sizing: border-box;
		}
		.wi-100ms-language-default {
			padding-bottom: 6px;
		}
		.wi-100ms-language-status {
			font-size: 12px;
			line-height: 1.3;
			padding-bottom: 6px;
		}
		@media (max-width: 1100px) {
			.wi-100ms-language-row {
				grid-template-columns: 1fr 1fr;
			}
		}
		@media (max-width: 782px) {
			.wi-100ms-language-row {
				grid-template-columns: 1fr;
			}
		}
	</style>
	<div class="inputTitle">
		<div class="inputTitleCopy"><?php esc_html_e( 'Room roles', 'webinar-ignition' ); ?></div>
	</div>
	<div class="inputSection wi-100ms-language-roles">
		<?php
		$wi_has_default_stream = false;
		foreach ( $wi_100ms_language_streams as $wi_existing_stream ) {
			if ( ! empty( $wi_existing_stream['is_default'] ) ) {
				$wi_has_default_stream = true;
				break;
			}
		}
		$wi_language_rows = array();
		foreach ( $wi_100ms_language_streams as $wi_stream ) {
			if ( ! is_array( $wi_stream ) ) {
				continue;
			}
			if ( empty( $wi_stream['label'] ) && empty( $wi_stream['hms_role'] ) ) {
				continue;
			}
			$wi_language_rows[] = $wi_stream;
		}
		if ( empty( $wi_language_rows ) ) {
			$wi_language_rows = $wi_100ms_language_streams;
		}
		$wi_language_rows = array_slice( $wi_language_rows, 0, 4 );
		foreach ( $wi_language_rows as $wi_lang_index => $wi_stream ) {
			$wi_label         = isset( $wi_stream['label'] ) ? (string) $wi_stream['label'] : '';
			$wi_code          = isset( $wi_stream['language_code'] ) ? (string) $wi_stream['language_code'] : '';
			$wi_role          = isset( $wi_stream['hms_role'] ) ? str_replace( '_', '-', (string) $wi_stream['hms_role'] ) : '';
			$wi_has_room_code = ! empty( $wi_stream['hms_attendee_code'] );
			?>
			<div class="wi-100ms-language-row">
				<div class="wi-100ms-language-default">
					<label><?php esc_html_e( 'Default', 'webinar-ignition' ); ?></label>
					<input type="radio" name="wi_100ms_language_default" value="<?php echo esc_attr( $wi_lang_index ); ?>" <?php checked( ! empty( $wi_stream['is_default'] ) || ( 0 === $wi_lang_index && ! $wi_has_default_stream ) ); ?>>
				</div>
				<div>
					<label><?php esc_html_e( 'Room label', 'webinar-ignition' ); ?></label>
					<input type="text" name="wi_100ms_language_streams[<?php echo esc_attr( $wi_lang_index ); ?>][label]" value="<?php echo esc_attr( $wi_label ); ?>" placeholder="<?php esc_attr_e( 'Deutsch', 'webinar-ignition' ); ?>">
				</div>
				<div>
					<label><?php esc_html_e( 'Code', 'webinar-ignition' ); ?></label>
					<input type="text" name="wi_100ms_language_streams[<?php echo esc_attr( $wi_lang_index ); ?>][language_code]" value="<?php echo esc_attr( $wi_code ); ?>" placeholder="<?php esc_attr_e( 'de', 'webinar-ignition' ); ?>">
				</div>
				<div>
					<label><?php esc_html_e( '100ms role', 'webinar-ignition' ); ?></label>
					<input type="text" name="wi_100ms_language_streams[<?php echo esc_attr( $wi_lang_index ); ?>][hms_role]" value="<?php echo esc_attr( $wi_role ); ?>" placeholder="<?php esc_attr_e( 'viewer-deutsch', 'webinar-ignition' ); ?>">
				</div>
				<div class="wi-100ms-language-status">
					<label><?php esc_html_e( 'Status', 'webinar-ignition' ); ?></label>
					<?php echo $wi_has_room_code ? esc_html__( 'Saved', 'webinar-ignition' ) : esc_html__( 'Save to detect', 'webinar-ignition' ); ?>
				</div>
			</div>
			<?php
		}
		?>
		<p class="description">
			<?php esc_html_e( 'Tip: create these roles in your 100ms template first. WebinarIgnition hides the technical role codes and uses them for room buttons in the live room.', 'webinar-ignition' ); ?>
		</p>
	</div>
</div>
