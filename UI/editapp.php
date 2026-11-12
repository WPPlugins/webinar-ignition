<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>

<?php
if ( ! function_exists( 'wi_admin_template_structure_suffix' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/lp/wi-router.php';
}

global $wpdb;
$table_db_name = $wpdb->prefix . WEBINARIGNITION_PLUGIN_NAME;
$ID            = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null;

// #A134 — Dismiss default-registration shortcode notice without losing it on accidental refresh.
if ( $ID && isset( $_GET['wi_dismiss_default_reg_sc'], $_GET['_wpnonce'] )
	&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wi_dismiss_default_reg_' . (int) $ID ) ) {
	delete_transient( 'wi_notice_default_reg_no_sc_' . get_current_user_id() . '_' . (int) $ID );
	wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $ID ) );
	exit;
}

// #A230 — Dismiss custom TY missing countdown shortcode notice.
if ( $ID && isset( $_GET['wi_dismiss_custom_ty_no_cd_sc'], $_GET['_wpnonce'] )
	&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'wi_dismiss_custom_ty_' . (int) $ID ) ) {
	delete_transient( 'wi_notice_custom_ty_no_cd_sc_' . get_current_user_id() . '_' . (int) $ID );
	wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $ID ) );
	exit;
}

$sql           = "SELECT * FROM $table_db_name WHERE ID = %d";
// Check if ID is valid before proceeding
if ( $ID ) {
    // Use placeholders directly in the prepared query
    $data = $wpdb->get_row(
        $wpdb->prepare(
            "SELECT * FROM {$table_db_name} WHERE ID = %d",
            $ID
        ),
        OBJECT
    );
} else {
    $data = null; // Handle the case where ID is not valid
}

if ( $ID && ! $data ) {
	wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
	exit;
}

// Return Option Object:
$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );

if ( $ID && function_exists( 'wi_ai_provision_standard_registration_pages' ) ) {
	$wi_ai_reg_provisioned = wi_ai_provision_standard_registration_pages( (int) $ID );
	if ( $wi_ai_reg_provisioned > 0 ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
	}
}

// Safety check: If webinar_data is false or null, create a default object to prevent errors
if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
	$webinar_data = (object) array(
		'id' => $ID,
		'webinar_date' => 'AUTO',
		'date_format' => get_option( 'date_format' ),
		'settings_language' => '',
		'webinar_status' => 'published',
		'webinar_lang' => get_locale(),
		'time_format' => get_option( 'time_format' ),
		'webinar_start_duration' => 60,
		// Add other default properties as needed
	);
	
	// Log the issue for debugging
	// error_log( "WebinarIgnition: Warning - webinar_data was false for ID: {$ID}. Using default object to prevent errors." );
}

function webinarIgnition_stripslashesFull( $input ) {
	if ( is_array( $input ) ) {
		$input = array_map( 'webinarIgnition_stripslashesFull', $input );
	} elseif ( is_object( $input ) ) {
		$vars = get_object_vars( $input );
		foreach ( $vars as $k => $v ) {
			$input->{$k} = webinarIgnition_stripslashesFull( $v );
		}
	} else {
		$input = stripslashes( $input );
	}
	return $input;
}

$webinar_date_format       = ! empty( $webinar_data->date_format ) ? $webinar_data->date_format : ( ( $webinar_data && webinarignition_is_auto( $webinar_data ) ) ? 'l, F j, Y' : get_option( 'date_format' ) );
if($webinar_data){
	$webinar_data->date_format = stripslashes($webinar_date_format); // just in case date_format has backslashes, as in 'j \d\e F \d\e Y'
}
$wi_is_ai_created_webinar = false;
if ( is_object( $webinar_data ) ) {
	$wi_created_by = isset( $webinar_data->webinar_created_by ) ? strtolower( (string) $webinar_data->webinar_created_by ) : '';
	$wi_is_ai_created_webinar = ( 'ai' === $wi_created_by );
	if ( ! $wi_is_ai_created_webinar && ! empty( $webinar_data->custom_registration_pages ) ) {
		$wi_ai_legacy_pages = wp_json_encode( $webinar_data->custom_registration_pages );
		$wi_is_ai_created_webinar = ( is_string( $wi_ai_legacy_pages ) && false !== strpos( $wi_ai_legacy_pages, 'template_3' ) && false !== strpos( $wi_ai_legacy_pages, 'picsum.photos' ) && false !== strpos( $wi_ai_legacy_pages, 'wi_webinar_block' ) );
	}
}
$default_page_url = get_edit_post_link( $data->postID );

$wi_default_reg_no_sc = get_transient( 'wi_notice_default_reg_no_sc_' . get_current_user_id() . '_' . (int) $ID );
$wi_custom_ty_no_cd_sc = get_transient( 'wi_notice_custom_ty_no_cd_sc_' . get_current_user_id() . '_' . (int) $ID );

?>
<?php
// Free language limit notice.
if ( function_exists( 'wi_free_language_is_free' ) && wi_free_language_is_free() && is_object( $webinar_data ) ) {
	$wi_active_lang  = wi_free_language_get_active();
	$wi_webinar_lang = isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : 'en_US';
	$wi_webinar_root = wi_free_language_primary( $wi_webinar_lang );
	$wi_active_root  = wi_free_language_primary( $wi_active_lang );
	if ( '' !== $wi_webinar_root && '' !== $wi_active_root && $wi_webinar_root !== $wi_active_root ) {
		$wi_active_name = wi_free_language_get_name( $wi_active_lang );
		echo '<div class="notice notice-warning" style="margin:12px 0;"><p><strong>' . esc_html__( 'WebinarIgnition', 'webinar-ignition' ) . ':</strong> ';
		echo sprintf(
			/* translators: %1$s: active language name, %2$s: webinar language */
			esc_html__( 'Free: Deine aktive Sprache ist "%1$s". Dieses Webinar ist auf "%2$s" und kann nicht veröffentlicht werden. Wechsle die aktive Sprache in der Übersicht oder upgrade auf Plus.', 'webinar-ignition' ),
			esc_html( $wi_active_name ),
			esc_html( wi_free_language_get_name( $wi_webinar_lang ) )
		);
		echo '</p></div>';
	}
}
?>
<?php if ( ! empty( $wi_default_reg_no_sc['invalid_page_id'] ) ) : ?>
	<div class="notice notice-warning" style="margin:12px 0;">
		<p>
			<strong><?php esc_html_e( 'WebinarIgnition', 'webinar-ignition' ); ?>:</strong>
			<?php
			$wi_bad = (int) $wi_default_reg_no_sc['invalid_page_id'];
			$wi_ok  = ! empty( $wi_default_reg_no_sc['fallback_page_id'] ) ? (int) $wi_default_reg_no_sc['fallback_page_id'] : 0;
			if ( $wi_ok > 0 ) {
				echo esc_html(
					sprintf(
						/* translators: 1: page ID without shortcode, 2: new default page ID */
						__( 'The default registration page (ID %1$d) has no WebinarIgnition shortcode and cannot be used as the fallback. Default was moved to page ID %2$d. Add the registration shortcode to page %1$d, then select it again.', 'webinar-ignition' ),
						$wi_bad,
						$wi_ok
					)
				);
			} else {
				echo esc_html(
					sprintf(
						/* translators: %d: page ID */
						__( 'The default registration page (ID %d) has no WebinarIgnition shortcode and cannot be used as the fallback. Default was cleared. Pick a page that contains the shortcode (or use a WI-created registration page).', 'webinar-ignition' ),
						$wi_bad
					)
				);
			}
			?>
		</p>
		<p style="margin:8px 0 0;">
			<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $ID . '&wi_dismiss_default_reg_sc=1' ), 'wi_dismiss_default_reg_' . (int) $ID ) ); ?>">
				<?php esc_html_e( 'Dismiss', 'webinar-ignition' ); ?>
			</a>
		</p>
	</div>
<?php endif; ?>

<?php if ( ! empty( $wi_custom_ty_no_cd_sc['invalid_page_id'] ) ) : ?>
	<?php
	$wi_ty_notice_invalid_id = (int) $wi_custom_ty_no_cd_sc['invalid_page_id'];
	$wi_ty_notice_page_title = get_the_title( $wi_ty_notice_invalid_id );
	$wi_ty_notice_sc         = '[wi_webinar_block id="' . (int) $ID . '" block="ty_countdown"]';
	$wi_ty_notice_edit       = get_edit_post_link( $wi_ty_notice_invalid_id, 'raw' );
	$wi_ty_notice_design     = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $ID . '#wi_design_custom_thankyou_page' );
	$wi_ty_notice_dismiss    = wp_nonce_url( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . (int) $ID . '&wi_dismiss_custom_ty_no_cd_sc=1' ), 'wi_dismiss_custom_ty_' . (int) $ID );
	?>
	<div class="notice notice-warning wi-ty-no-cd-sc-notice" style="margin:12px 0;">
		<p>
			<strong><?php esc_html_e( 'WebinarIgnition', 'webinar-ignition' ); ?>:</strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %1$s: thank-you page title, %2$d: page ID */
					__( 'We switched this webinar back to the default thank-you page. Page "%1$s" (ID %2$d) cannot be used yet. It is missing the countdown shortcode for this webinar.', 'webinar-ignition' ),
					$wi_ty_notice_page_title ? $wi_ty_notice_page_title : __( 'Untitled', 'webinar-ignition' ),
					$wi_ty_notice_invalid_id
				)
			);
			?>
		</p>
		<p><?php esc_html_e( 'Next: edit that page, paste the shortcode, save the page, then select it again under Design → Thank You.', 'webinar-ignition' ); ?></p>
		<p style="margin:8px 0 0;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
			<?php if ( $wi_ty_notice_edit ) : ?>
			<a class="button button-small" href="<?php echo esc_url( $wi_ty_notice_edit ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit page', 'webinar-ignition' ); ?></a>
			<?php endif; ?>
			<a class="button button-small" href="<?php echo esc_url( $wi_ty_notice_design ); ?>"><?php esc_html_e( 'Open Thank You settings', 'webinar-ignition' ); ?></a>
			<button type="button" class="button button-small wi-ty-notice-copy-sc" data-copy="<?php echo esc_attr( $wi_ty_notice_sc ); ?>"><?php esc_html_e( 'Copy shortcode', 'webinar-ignition' ); ?></button>
			<a class="button button-small" href="<?php echo esc_url( $wi_ty_notice_dismiss ); ?>"><?php esc_html_e( 'Dismiss', 'webinar-ignition' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<div class="editTop" style="margin-bottom: 20px;">
	<div class="appinfo" style="margin-left: 5px;">

		<div class="apptopIcon">
			<i class="icon-<?php
			if ( $webinar_data && webinarignition_is_auto( $webinar_data ) ) {
				echo 'refresh ';
			} else {
				echo 'microphone ';
			}
			?>icon-2x "></i>
		</div>

		<div class="apptopTitle">
			<span class="appTitle">
				<span class="weName">
					<?php
$wi_header_title = ( is_object( $webinar_data ) && ! empty( $webinar_data->webinarURLName2 ) )
	? $webinar_data->webinarURLName2
	: get_the_title( $data->postID );
if ( empty( $wi_header_title ) ) {
	$wi_header_title = $data->appname;
}
echo esc_html( $wi_header_title );
?>
				</span>

				<span class="weNameField" style="display:none;">
					<input type="text"
						class="webinar-title-input"
						name="webinarURLName2"
						id="webinarURLName2_title"
						value="<?php $wi_edit_title = ( is_object( $webinar_data ) && ! empty( $webinar_data->webinarURLName2 ) ) ? $webinar_data->webinarURLName2 : get_the_title( $data->postID ); if ( empty( $wi_edit_title ) ) { $wi_edit_title = $data->appname; } echo esc_attr( $wi_edit_title ); ?>"
						style="background: transparent;color: #3c2f26;font-size: 22px;border: unset;font-weight: 700;"
					>
				</span>

				<a href="#"
				class="editURLWE">
					<?php esc_html_e( 'EDIT', 'webinar-ignition' ); ?>
				</a>
			</span>

			<span class="appMeta"><b><?php echo esc_html( $wi_is_ai_created_webinar ? __( 'AI-Created', 'webinar-ignition' ) : __( 'Created', 'webinar-ignition' ) ); ?>:</b> <?php echo esc_html( stripcslashes( $data->created ) ); ?><?php echo esc_html( function_exists( 'wi_admin_template_structure_suffix' ) ? wi_admin_template_structure_suffix( (int) $ID ) : ' (' . __( 'HC Legacy', 'webinar-ignition' ) . ')' ); ?></span>
		</div>

		<br clear="left"/>

	</div>

	<div class="appactionz">

		<?php
		// Live campaigns only: an evergreen webinar has no single start time here.
		// The countdown sits in the right-aligned action row, grouped with the
		// status toggle + Save button, mirroring the room header layout.
		$wi_admin_countdown_anchor = function_exists( 'webinarignition_wi_event_countdown_anchor' )
			? webinarignition_wi_event_countdown_anchor( $webinar_data, null )
			: null;
		if ( ! empty( $wi_admin_countdown_anchor ) ) {
			echo webinarignition_render_wi_event_countdown( array( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				'target_unix'   => $wi_admin_countdown_anchor['target'],
				'server_unix'   => $wi_admin_countdown_anchor['server'],
				'surface'       => 'admin',
				'variant'       => 'inline',
				'precision'     => 'second',
				'label'         => _x( 'Starts in', 'admin_ui', 'webinar-ignition' ),
				'elapsed_label' => _x( 'Running for', 'admin_ui', 'webinar-ignition' ),
				// Only count up while the broadcast is live; in countdown the counter
				// stops (component renders nothing once the start has passed).
				'show_elapsed'  => ( 'live' === (string)( $webinar_data->webinar_switch ?? '' ) ),
			) );
		}
		?>

		<label class="toggle-switchy" for="webinar_status" data-size="xl">
				<input <?php echo ( isset( $webinar_data->webinar_status ) && $webinar_data->webinar_status === 'draft' ) ? '' : 'checked'; ?> type="checkbox" id="webinar_status">
				<span class="toggle"><span class="switch"></span></span>
		</label>

		<?php
		// #Import-Handover (Tobias 2026-10-29): eine übernommene Kampagne veröffentlicht nicht mehr
		// nebenbei. Der Schalter bleibt bedienbar, aber das Speichern verlangt die ausdrückliche
		// Bestätigung, sonst bleibt die Kampagne Entwurf und der Hinweis nennt den Nachfolger.
		$wi_handover_ui = function_exists( 'wi_campaign_handover' ) ? wi_campaign_handover( (int) $webinar_data->id ) : array( 'successor_id' => 0 );
		if ( ! empty( $wi_handover_ui['successor_id'] ) ) :
			?>
			<span class="wi-handover-publish-hint" style="margin-left:15px;display:inline-block;max-width:520px;font-size:12px;line-height:1.5;color:#8a6100;background:#fcf3d7;border:1px solid #dba617;border-radius:4px;padding:6px 10px;vertical-align:middle;">
				<?php
				printf(
					/* translators: 1: successor campaign id, 2: successor title */
					esc_html__( 'Imported into #%1$s (%2$s). Participants, links and emails run through that campaign; this one stays reachable so unsubscribe links keep working, but it does not publish again.', 'webinar-ignition' ),
					absint( $wi_handover_ui['successor_id'] ),
					esc_html( '' !== (string) $wi_handover_ui['successor_title'] ? (string) $wi_handover_ui['successor_title'] : __( 'the new campaign', 'webinar-ignition' ) )
				);
				?>
				<a href="<?php echo esc_url( (string) $wi_handover_ui['successor_url'] ); ?>" style="margin-left:6px;font-weight:600;"><?php esc_html_e( 'Open the new campaign', 'webinar-ignition' ); ?></a>
				<label style="display:block;margin-top:4px;font-weight:600;">
					<input type="checkbox" name="wi_confirm_republish" id="wi_confirm_republish" value="1" style="margin-right:4px;" />
					<?php esc_html_e( 'Publish anyway', 'webinar-ignition' ); ?>
				</label>
			</span>
		<?php endif; ?>
		
		<span class=" btn blue-btn-4 saveIt " id="saveIt" style="margin-left: 15px;">
			<a href="#"><i class="icon-save" style="margin-right: 5px;"></i>
				<?php esc_html_e( 'Save & Update', 'webinar-ignition' ); ?>
			</a>
		</span>
	</div>

	<?php
	// M4 (Tobias 2026-10-02, Handy-Screenshot): Die Sticky-Leiste .appactionz (mit #saveIt)
	// gehört dem klassischen WI-Editor — sie wird oben in dieser Datei gerendert und von
	// assets/webinarignition-admin.js (Zeile ~102) beim Scrollen auf position: fixed gezogen.
	// Im KI-Agenten (Tab "AI Assistant" = eingebettetes Agent-iframe, wi_embed=1) wird sie
	// nicht gebraucht: der Agent speichert Fakten und Chat selbst im Browser-Cache, es gibt
	// dort keine Settings. Deshalb ausblenden — aber NUR solange der Agent-Tab gewählt ist
	// (wiEarlyMarkNav setzt .editSelected auf .editNav .editItem). Andere Tabs/Seiten bleiben
	// unberührt, die Speichern-Funktion wird nirgends abgeschaltet. :has reagiert live auf den
	// Tabwechsel. Der Fokusmodus läuft IM iframe, also zwangsläufig bei gewähltem Agent-Tab —
	// die Leiste ist dort bereits weg.
	?>
	<style id="wi-agent-hide-savebar">
		body:has(.editNav .editItem[tab="tabAgent"].editSelected) .editTop .appactionz {
			display: none !important;
		}
	</style>

	<br clear="all">

</div>

<div class="editNav wi-edit-nav">

	<div class="editItem editItemFirst editSelected" tab="tab1">
		<i class="icon-home icon-3x"></i>
		<?php esc_html_e( 'Overview', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Status & links', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tabAgent">
		<i class="icon-comments icon-3x"></i>
		<?php esc_html_e( 'AI Assistant', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Agent for this webinar', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tab9">
		<i class="icon-beaker icon-3x"></i>
		<?php esc_html_e( 'Look & pages', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Design & shortcodes', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tab3">
		<i class="icon-calendar icon-3x"></i>
		<?php esc_html_e( 'Registration', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Sign-up page', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tab4">
		<i class="icon-copy icon-3x"></i>
		<?php esc_html_e( 'Thank you', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'After signup', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tab2">
		<i class="icon-microphone icon-3x"></i>
		<?php
		if ( $webinar_data && webinarignition_is_auto( $webinar_data ) ) {
			esc_html_e( 'Video', 'webinar-ignition' );
			?><span class="wi-tab-label-sub"><?php esc_html_e( 'Automated replay', 'webinar-ignition' ); ?></span><?php
		} else {
			esc_html_e( 'Video', 'webinar-ignition' );
			?><span class="wi-tab-label-sub"><?php esc_html_e( 'Live room', 'webinar-ignition' ); ?></span><?php
		}
		?>
	</div>

	<div class="editItem" tab="tab5">
		<i class="icon-film icon-3x"></i>
		<?php esc_html_e( 'Replay', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Recording', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem" tab="tab8">
		<i class="icon-envelope icon-3x"></i>
		<?php esc_html_e( 'Emails', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Reminders', 'webinar-ignition' ); ?></span>
	</div>

	<div class="editItem editItemEnd" tab="tab6">
		<i class="icon-cogs icon-3x"></i>
		<?php esc_html_e( 'Advanced', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Extra options', 'webinar-ignition' ); ?></span>
	</div>

</div>
<script>
(function () {
	if (window.wiEarlyTabSwitchInit) {
		return;
	}
	window.wiEarlyTabSwitchInit = true;
	window.wiActiveTab = window.wiActiveTab || 'tab1';
	var wiEarlyPanelTimer = 0;
	function wiEarlyMarkNav(tabId) {
		var items = document.querySelectorAll('.editNav .editItem');
		for (var i = 0; i < items.length; i++) {
			items[i].classList.remove('editSelected');
		}
		var activeItem = document.querySelector('.editNav .editItem[tab="' + tabId + '"]');
		if (activeItem) {
			activeItem.classList.add('editSelected');
		}
	}
	function wiEarlyApplyPanels(tabId) {
		var target = document.getElementById(tabId);
		if (!target || !target.classList.contains('tabber')) {
			return false;
		}
		var tabbers = document.querySelectorAll('.tabber');
		for (var j = 0; j < tabbers.length; j++) {
			tabbers[j].style.display = 'none';
		}
		target.style.display = '';
		return true;
	}
	function wiEarlyShowTab(tabId) {
		if (!tabId) {
			return;
		}
		wiEarlyMarkNav(tabId);
		window.wiActiveTab = tabId;
		window.wiUserPickedTab = true;
		try {
			localStorage.setItem('wi_LastOpenedTab', JSON.stringify(tabId));
		} catch (e) {}
		if (wiEarlyApplyPanels(tabId)) {
			if (wiEarlyPanelTimer) {
				clearInterval(wiEarlyPanelTimer);
				wiEarlyPanelTimer = 0;
			}
			return;
		}
		var tabbers = document.querySelectorAll('.tabber');
		for (var k = 0; k < tabbers.length; k++) {
			tabbers[k].style.display = 'none';
		}
		if (wiEarlyPanelTimer) {
			clearInterval(wiEarlyPanelTimer);
		}
		var tries = 0;
		wiEarlyPanelTimer = setInterval(function () {
			if (wiEarlyApplyPanels(tabId) || ++tries > 300) {
				clearInterval(wiEarlyPanelTimer);
				wiEarlyPanelTimer = 0;
			}
		}, 16);
	}
	window.wiEarlyShowTab = wiEarlyShowTab;
	function wiEarlyOpenSection(sectionId) {
		if (!sectionId) {
			return false;
		}
		var head = document.querySelector('.editableSectionHeading[editsection="' + sectionId + '"]')
			|| document.querySelector('.editableSectionHeading[editSection="' + sectionId + '"]');
		var panel = document.getElementById(sectionId);
		if (!head || !panel) {
			return false;
		}
		panel.style.display = 'block';
		head.classList.add('editableSectionHeading_open');
		var icon = head.querySelector('.toggleIcon');
		if (icon) {
			icon.classList.remove('icon-chevron-down');
			icon.classList.add('icon-chevron-up');
		}
		return true;
	}
	function wiEarlyToggleSection(head) {
		if (!head || head.classList.contains('editableSectionHeadingDASH')) {
			return false;
		}
		if (head.classList.contains('wi-edit-toggle--disabled')) {
			return false;
		}
		var sectionId = head.getAttribute('editsection') || head.getAttribute('editSection') || '';
		if (!sectionId) {
			return false;
		}
		var panel = document.getElementById(sectionId);
		if (!panel) {
			return false;
		}
		var isOpen = head.classList.contains('editableSectionHeading_open');
		var icon = head.querySelector('.toggleIcon');
		if (isOpen) {
			panel.style.display = 'none';
			head.classList.remove('editableSectionHeading_open');
			if (icon) {
				icon.classList.remove('icon-chevron-up');
				icon.classList.add('icon-chevron-down');
			}
		} else {
			panel.style.display = 'block';
			head.classList.add('editableSectionHeading_open');
			if (icon) {
				icon.classList.remove('icon-chevron-down');
				icon.classList.add('icon-chevron-up');
			}
			try {
				if (window.wiStorageUtil && typeof window.wiStorageUtil.set === 'function') {
					window.wiStorageUtil.set('wi_lastOpenedSection', sectionId);
				} else {
					localStorage.setItem('wi_lastOpenedSection', JSON.stringify(sectionId));
				}
			} catch (wiEarlySecStoreErr) {}
			if (panel.querySelector('textarea.wi-lazy-wpeditor') && !panel.querySelector('.wi-editor-loading-hint')) {
				var wiEarlyHint = document.createElement('p');
				wiEarlyHint.className = 'wi-editor-loading-hint';
				wiEarlyHint.style.cssText = 'margin:8px 0;font-size:13px;color:#666;';
				wiEarlyHint.textContent = 'Editor loading…';
				panel.insertBefore(wiEarlyHint, panel.firstChild);
			}
			if (window.wiSharedEditor && typeof window.wiSharedEditor.initInContainer === 'function') {
				window.setTimeout(function () { window.wiSharedEditor.initInContainer(sectionId); }, 350);
			} else if (window.wiInitLazyEditorsIn && window.wiActiveTab) {
				window.wiInitLazyEditorsIn(window.wiActiveTab);
			}
			var userSel = panel.querySelector('.optionSelector.userSelected');
			if (userSel) {
				var optSel = panel.querySelector('.optionSelector.optionSelectorSelected');
				if (optSel) {
					optSel.click();
				}
			}
		}
		return true;
	}
	window.wiEarlyToggleSection = wiEarlyToggleSection;
	document.addEventListener('click', function (event) {
		var head = event.target.closest ? event.target.closest('.editableSectionHeading:not(.editableSectionHeadingDASH)') : null;
		if (head) {
			if (window.wiDashboardReady) {
				return;
			}
			event.preventDefault();
			event.stopImmediatePropagation();
			wiEarlyToggleSection(head);
			return;
		}
		var item = event.target.closest ? event.target.closest('.editNav .editItem') : null;
		if (!item) {
			return;
		}
		var tabId = item.getAttribute('tab');
		if (!tabId) {
			return;
		}
		event.preventDefault();
		event.stopImmediatePropagation();
		wiEarlyShowTab(tabId);
		// #A831: this capture-phase listener stays attached for the whole page lifetime and
		// stops the click before the jQuery handler in webinarignition-admin-dashboard.js can
		// run, so wi_showTab()/wiInitLazyEditorsIn() never fire on click once the main bundle
		// has loaded. Call the lazy editor init directly here so TinyMCE still initializes.
		if (window.wiInitLazyEditorsIn) {
			window.wiInitLazyEditorsIn(tabId);
		}
	}, true);
	try {
		var params = new URLSearchParams(window.location.search);
		var urlTab = params.get('wi_tab');
		var urlSection = params.get('wi_section');
		if (urlTab) {
			wiEarlyShowTab(urlTab);
		}
		if (urlSection) {
			if (!wiEarlyOpenSection(urlSection)) {
				var wiEarlySectionTimer = 0;
				var wiEarlySectionTries = 0;
				wiEarlySectionTimer = setInterval(function () {
					if (wiEarlyOpenSection(urlSection) || ++wiEarlySectionTries > 300) {
						clearInterval(wiEarlySectionTimer);
					}
				}, 16);
			}
		}
	} catch (e) {}
})();
</script>

<div class="editArea wi-edit-area">

	<?php
	// P121 P1 (#A1280) — the way back. Rendered before the form and never
	// hidden itself, so no setting can end up out of reach.
	if ( function_exists( 'wi_settings_reveal_render_control' ) ) {
		wi_settings_reveal_render_control( $ID );
	}
	?>

	<form id="editApp">

		<input type="text" class="inputField inputFieldNameEdit" name="webinarURLName2" id="webinarURLName2" value="<?php echo esc_attr( ! empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : $data->appname ); ?>" style="display:none;">
		<input type="hidden" name="webinar_permalink" id="webinar_permalink" value="<?php echo esc_url( get_permalink( $data->postID ) ); ?>">
		<input type="hidden" name="security" value="<?php echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>">

		<?php

		webinarignition_display_field_hidden(
			'action',
			'webinarignition_edit'
		);

		webinarignition_display_field_hidden(
			'id',
			$ID
		);

		?>

		<?php


		require WEBINARIGNITION_PATH . 'UI/app/tab1.php';
		require 'app/tabAgent.php';
		require WEBINARIGNITION_PATH . 'UI/app/tab2.php';
		require WEBINARIGNITION_PATH . 'UI/app/tab3.php';
		require 'app/tab4.php';
		require 'app/tab5.php';
		require WEBINARIGNITION_PATH . 'UI/app/tab6.php';
		require 'app/tab8.php';
		require 'app/tab9.php';

		?>


	</form>


	<div id="arcode_hdn_div"></div>
	<div id="arcode_hdn_div2"></div>
</div>
