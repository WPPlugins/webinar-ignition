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
	wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&webinars' ) );
	exit;
}

// Return Option Object:
$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );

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
$settings_language         = isset( $webinar_data->settings_language ) ? $webinar_data->settings_language : '';
if ( ! empty( $settings_language ) ) {
	switch_to_locale( $settings_language );
	unload_textdomain( 'webinar-ignition' );
	load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $settings_language . '.mo' );
}

$default_page_url = get_edit_post_link( $data->postID );

// #A135 — Load core translation index once per webinar edit screen (tab1 language label; avoids heavy re-reads).
$GLOBALS['wi_editapp_available_translations'] = array();
if ( file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
	require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	if ( function_exists( 'wp_get_available_translations' ) ) {
		$GLOBALS['wi_editapp_available_translations'] = wp_get_available_translations();
	}
}

$wi_default_reg_no_sc = get_transient( 'wi_notice_default_reg_no_sc_' . get_current_user_id() . '_' . (int) $ID );
$wi_custom_ty_no_cd_sc = get_transient( 'wi_notice_custom_ty_no_cd_sc_' . get_current_user_id() . '_' . (int) $ID );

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
						__( 'The default registration page (ID %d) has no WebinarIgnition shortcode and cannot be used as the fallback. Default was cleared — pick a page that contains the shortcode (or use a WI-created registration page).', 'webinar-ignition' ),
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
					__( 'We switched this webinar back to the default thank-you page. Page "%1$s" (ID %2$d) cannot be used yet — it is missing the countdown shortcode for this webinar.', 'webinar-ignition' ),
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
						style="background: transparent;color: white;font-size: 22px;border: unset;font-weight: 700;"
					>
				</span>

				<a href="#"
				class="editURLWE">
					<?php esc_html_e( 'EDIT', 'webinar-ignition' ); ?>
				</a>
			</span>

			<span class="appMeta"><b><?php esc_html_e( 'Created', 'webinar-ignition' ); ?>:</b> <?php echo esc_html( stripcslashes( $data->created ) ); ?><?php echo esc_html( function_exists( 'wi_admin_template_structure_suffix' ) ? wi_admin_template_structure_suffix( (int) $ID ) : ' (' . __( 'HC Legacy', 'webinar-ignition' ) . ')' ); ?></span>
		</div>

		<br clear="left"/>

	</div>

	<div class="appactionz" style="padding-top: 12px;">
		
		<label class="toggle-switchy" for="webinar_status" data-size="xl">
				<input <?php echo ( isset( $webinar_data->webinar_status ) && $webinar_data->webinar_status === 'draft' ) ? '' : 'checked'; ?> type="checkbox" id="webinar_status">
				<span class="toggle"><span class="switch"></span></span>
		</label>
		
		<span class=" btn blue-btn-4 saveIt " id="saveIt" style="margin-left: 15px;">
			<a href="#"><i class="icon-save" style="margin-right: 5px;"></i>
				<?php esc_html_e( 'Save & Update', 'webinar-ignition' ); ?>
			</a>
		</span>
	</div>


	<br clear="all">

</div>

<div class="editNav wi-edit-nav">

	<div class="editItem editItemFirst" tab="tab1">
		<i class="icon-home icon-3x"></i>
		<?php esc_html_e( 'Overview', 'webinar-ignition' ); ?><span class="wi-tab-label-sub"><?php esc_html_e( 'Status & links', 'webinar-ignition' ); ?></span>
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

	<br clear="all">

</div>

<div class="editArea wi-edit-area">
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


		require 'app/tab1.php';
		require 'app/tab2.php';
		require 'app/tab3.php';
		require 'app/tab4.php';
		require 'app/tab5.php';
		require 'app/tab6.php';
		require 'app/tab8.php';
		require 'app/tab9.php';

		?>


	</form>


	<div id="arcode_hdn_div"></div>
	<div id="arcode_hdn_div2"></div>
</div>

<style>
	
/* Colors: Default (blue) */
.editTop .toggle-switchy > input + .toggle:before {content:'<?php
 
switch_to_locale( $webinar_data->webinar_lang );
unload_textdomain( 'webinar-ignition' );
load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );

esc_html_e( 'Published', 'webinar-ignition' ); ?>';}
.editTop .toggle-switchy > input + .toggle:after {content:'<?php esc_html_e( 'Draft', 'webinar-ignition' ); ?>';}    
</style>
