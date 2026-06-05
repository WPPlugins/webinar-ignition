<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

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
		'hms_role'      => 'participant-deutsch',
		'is_default'    => true,
	),
	array(
		'label'         => 'English',
		'language_code' => 'en',
		'hms_role'      => 'participant-english',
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

// Templates are no longer fetched live on every dashboard load.
// The dropdown is hydrated from the persistent cache option (last successful
// "Load templates" click). This avoids a synchronous 100ms API call on every
// admin page load -- including 401-storms after a 14-day token expiry.
$hundered_ms_templates = get_option( 'wi_100ms_templates_cache', array() );
if ( ! is_array( $hundered_ms_templates ) ) {
	$hundered_ms_templates = array();
}
if ( '' !== $hundered_template ) {
	$has_saved = false;
	foreach ( $hundered_ms_templates as $tpl ) {
		if ( isset( $tpl['id'] ) && $tpl['id'] === $hundered_template ) {
			$has_saved = true;
			break;
		}
	}
	if ( ! $has_saved ) {
		array_unshift(
			$hundered_ms_templates,
			array(
				'id'   => $hundered_template,
				'name' => $hundered_template,
			)
		);
	}
}

$wi_100ms_template_subdomain_map = get_option( 'wi_100ms_template_subdomain_map', array() );
if ( ! is_array( $wi_100ms_template_subdomain_map ) ) {
	$wi_100ms_template_subdomain_map = array();
}
if ( '' !== $hundered_template && '' !== $hundered_ms_template_subdomain ) {
	$wi_100ms_template_subdomain_map[ $hundered_template ] = $hundered_ms_template_subdomain;
}

$wi_100ms_join_roles = function_exists( 'wi_100ms_get_webinar_join_roles' )
	? wi_100ms_get_webinar_join_roles( $webinar_data )
	: array(
		'admin'       => 'host',
		'participant' => 'guest',
	);
$wi_100ms_admin_role_saved       = $wi_100ms_join_roles['admin'];
$wi_100ms_participant_role_saved = $wi_100ms_join_roles['participant'];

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
<p class="description" style="margin: -5px 0 12px;">
	<?php esc_html_e( 'Management tokens expire after up to 14 days. Generate a new token in the 100ms developer dashboard when loading fails.', 'webinar-ignition' ); ?>
	<a href="<?php echo esc_url( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::get_100ms_developer_dashboard_url() : 'https://dashboard.100ms.live/developer' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( '100ms developer dashboard', 'webinar-ignition' ); ?></a>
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
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $template['id'] ), selected( $hundered_template, $template['id'], false ), esc_html( $template['name'] ?? $template['id'] ) );
				}
			}
			?>
		</select>
	</div>
</div>
<div class="editSection wi-100ms-template-insights-wrap" id="wi-100ms-template-insights" style="display:none;">
	<style>
		.wi-100ms-template-insights-wrap .wi-100ms-insights-table { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
		.wi-100ms-template-insights-wrap .wi-100ms-insights-table th,
		.wi-100ms-template-insights-wrap .wi-100ms-insights-table td { border: 1px solid #dcdcde; padding: 6px 8px; text-align: left; font-size: 13px; }
		.wi-100ms-template-insights-wrap .wi-100ms-insights-warn { color: #b32d2e; margin: 6px 0; }
	</style>
	<div class="inputTitle">
		<div class="inputTitleCopy"><?php esc_html_e( 'Template roles (from 100ms)', 'webinar-ignition' ); ?></div>
	</div>
	<div class="inputSection">
		<p class="description" id="wi-100ms-template-mode-line"></p>
		<div class="wi-100ms-join-roles" id="wi-100ms-join-roles" style="margin:10px 0 14px;">
			<p class="description"><?php esc_html_e( 'Publish, chat, and devices are configured in your 100ms template. WebinarIgnition only assigns which role name each person joins with (defaults: host for admins, guest for participants).', 'webinar-ignition' ); ?></p>
			<p class="description"><?php esc_html_e( 'For multiple languages, create matching roles in 100ms (e.g. participant-deutsch) and pick them in the room switcher below.', 'webinar-ignition' ); ?></p>
			<p style="margin:8px 0 6px;">
				<label for="wi_100ms_admin_role"><strong><?php esc_html_e( 'Admin join role', 'webinar-ignition' ); ?></strong></label><br>
				<select name="wi_100ms_admin_role" id="wi_100ms_admin_role" class="form-control" style="max-width:320px;">
					<option value="<?php echo esc_attr( $wi_100ms_admin_role_saved ); ?>" selected><?php echo esc_html( $wi_100ms_admin_role_saved ); ?></option>
				</select>
			</p>
			<p style="margin:8px 0 6px;">
				<label for="wi_100ms_participant_role"><strong><?php esc_html_e( 'Participant join role', 'webinar-ignition' ); ?></strong></label><br>
				<select name="wi_100ms_participant_role" id="wi_100ms_participant_role" class="form-control" style="max-width:320px;">
					<option value="<?php echo esc_attr( $wi_100ms_participant_role_saved ); ?>" selected><?php echo esc_html( $wi_100ms_participant_role_saved ); ?></option>
				</select>
			</p>
			<p class="description" id="wi-100ms-join-role-publish-hint"></p>
		</div>
		<p class="description" id="wi-100ms-chat-explainer" style="display:none;"></p>
		<table class="wi-100ms-insights-table" id="wi-100ms-roles-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Role', 'webinar-ignition' ); ?></th>
					<th><?php esc_html_e( 'Publish', 'webinar-ignition' ); ?></th>
					<th><?php esc_html_e( 'Chat (expected)', 'webinar-ignition' ); ?></th>
					<th><?php esc_html_e( 'Notes', 'webinar-ignition' ); ?></th>
				</tr>
			</thead>
			<tbody></tbody>
		</table>
		<div id="wi-100ms-insights-warnings"></div>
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
		<label>
			<input type="checkbox" name="wi_100ms_multilingual_enabled" id="wi_100ms_multilingual_enabled" value="yes" <?php checked( $wi_100ms_multilingual_enabled ); ?>>
			<?php esc_html_e( 'Enable and show room switcher in the 100ms live room', 'webinar-ignition' ); ?>
		</label>
		<div class="wi-100ms-room-switcher-panel" id="wi-100ms-room-switcher-extras"<?php echo $wi_100ms_multilingual_enabled ? '' : ' style="display:none;"'; ?>>
			<p class="description" style="margin-top: 10px;">
				<?php
				esc_html_e(
					'Optional: show room buttons in the live room for multiple languages or breakout rooms. Room role rows are saved as a draft when you enable the switcher; they only affect the live room and join codes when this option is enabled. Admin and participant join roles (host/guest) always apply when the switcher is off.',
					'webinar-ignition'
				);
				?>
			</p>
			<p style="margin-top:10px;">
				<button type="button" class="button button-secondary" id="wi-100ms-apply-suggested-roles"><?php esc_html_e( 'Apply suggested roles', 'webinar-ignition' ); ?></button>
			</p>
		</div>
	</div>
</div>
<div class="editSection infoSection wi-100ms-room-switcher-panel" id="wi-100ms-recreate-room-section" style="margin-top: 12px;<?php echo $wi_100ms_multilingual_enabled ? '' : ' display: none;'; ?>">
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
<div class="editSection wi-100ms-language-roles-section wi-100ms-room-switcher-panel" id="wi-100ms-language-roles-section"<?php echo $wi_100ms_multilingual_enabled ? '' : ' style="display:none;"'; ?>>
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
