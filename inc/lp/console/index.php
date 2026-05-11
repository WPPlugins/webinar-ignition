<?php

/**
 * @var $is_host
 * @var $is_support
 * @var $webinar_id
 * @var $webinar_data
 * @var $post
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
switch_to_locale( $webinar_data->webinar_lang );
unload_textdomain( 'webinar-ignition' );
load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );
?><!DOCTYPE html>
<html lang="en" style="margin-top:0 !important;">
<head>
	<title><?php 
esc_html_e( 'WebinarIgnition - Live Webinar Console', 'webinar-ignition' );
?></title>
	<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
	<?php 
wp_head();
?>
</head>

<body 
    id="webinarignition_console"
    rel="js-data-provider"
    class="webinarignition console wi-console"
    data-webinar-id="<?php 
echo esc_attr( $webinar_id );
?>"
    data-webinar-type="<?php 
echo esc_attr( ( webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' ) );
?>"
    data-ajax-url="<?php 
echo esc_url( admin_url( 'admin-ajax.php' ) );
?>"
    data-post-url="<?php 
echo esc_url( admin_url( 'admin-post.php' ) );
?>"
    data-webinar-url="<?php 
echo esc_url( get_permalink( $post->ID ) );
?>"
    data-webinarignition-url="<?php 
echo esc_url( WEBINARIGNITION_URL );
?>"
    data-ajax-nonce="<?php 
echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
?>"
    data-is-support="<?php 
echo esc_attr( ( empty( $is_support ) ? 'false' : 'true' ) );
?>"
>

	
	<?php 
if ( !$is_support && !current_user_can( 'manage_options' ) ) {
    ?>
			<center>
				<h2 style="margin-top: 30px;"><?php 
    esc_html_e( 'Not Available - Only Viewable<br> By Admin / Webinar Host', 'webinar-ignition' );
    ?></h2>

				<p><?php 
    esc_html_e( '* If you are seeing this as an error, please log into your WP Admin area... *', 'webinar-ignition' );
    ?></p>
			</center>
	<?php 
    die;
}
?>

	<!-- TOP AREA -->
	<div class="topArea">
		<div class="consoleLogo">
			<?php 
$logo = $assets . 'images/wi-logo.png';
if ( !empty( $webinar_data->live_console_logo ) ) {
    $logo = $webinar_data->live_console_logo;
}
?>
			<img src="<?php 
echo esc_url( $logo );
?>">
		</div>
	</div>


	<!-- Main Area -->
	<div class="mainWrapper">

			<div class="activeQuestionsHeadline">



			<?php 
if ( !$is_support ) {
    ?>
				<a href="#" class="dashTopBTN button lc-btn small" tabID="dashboardTab">
					<i class="icon-cogs"></i>
					<?php 
    esc_html_e( 'Console Dashboard', 'webinar-ignition' );
    ?>
				</a>
				<?php 
    if ( !$is_host ) {
        ?>
					<a

						href="<?php 
        echo esc_url( admin_url() ) . 'admin.php?page=webinarignition-dashboard&id=' . esc_html( $webinar_data->id );
        ?>" class="button small secondary lc-btn"
						target="_blank">
						<i class="icon-cog"></i><?php 
        esc_html_e( 'Settings', 'webinar-ignition' );
        ?>
					</a>
					<?php 
        global $wpdb;
        $tbl_webinarignition = $wpdb->prefix . 'webinarignition';
        // Check if post_id is found
        $webinar_id = $wpdb->get_var( $wpdb->prepare( "SELECT postID FROM {$tbl_webinarignition}  WHERE ID = %d LIMIT 1", $webinar_data->id ) );
        ?>

					<?php 
        if ( !is_null( $webinar_id ) ) {
            ?>
						<?php 
            $webinar_preview_url = add_query_arg( array(
                'webinar' => '',
                'lid'     => '[lead_id]',
                'preview' => 'true',
            ), get_the_permalink( $webinar_id ) );
            ?>
						<a

							href="<?php 
            echo esc_url( $webinar_preview_url );
            ?>" class="button small secondary lc-btn"
							target="_blank">
							<i class="icon-desktop"></i><?php 
            esc_html_e( 'Webinar', 'webinar-ignition' );
            ?>
						</a>
					<?php 
        }
        ?>
				<?php 
    }
    ?>


				<?php 
    if ( !$is_host ) {
        ?>
					<a
						href="#"
						<?php 
        echo ( webinarignition_is_auto( $webinar_data ) ? ' style="display:none;"' : '' );
        ?>
						class="dashTopBTN button secondary small lc-btn" tabID="onairTab">
						<i class="icon-microphone"></i> <?php 
        esc_html_e( 'Live CTAs', 'webinar-ignition' );
        ?>
					</a>
				<?php 
    }
    ?>
				<a href="#" class="dashTopBTN button secondary small lc-btn" tabID="questionTab" id="questionTabBTN"><i class="icon-question-sign"></i> <?php 
    esc_html_e( 'Manage Questions', 'webinar-ignition' );
    ?></a>
				<a href="#" class="dashTopBTN button secondary small lc-btn" tabID="leadTab" id="leadTabBTN"><i class="icon-group"></i> <?php 
    esc_html_e( 'Manage Registrants', 'webinar-ignition' );
    ?> </a>
			<?php 
}
?>
		</div>


		<?php 
if ( !$is_support ) {
    include 'dash.php';
    if ( !$is_host ) {
        include 'air.php';
    }
}
// Questions
require 'question.php';
if ( !$is_support ) {
    require 'lead.php';
}
?>
	</div>

	<?php 
require 'partials/footerArea.php';
?>

	<div id="overlay" style="position: fixed; display: none;  width: 100%;  height: 100%;   top: 0;  left: 0;  right: 0; bottom: 0;  background-color: rgba(0,0,0,0.5);   z-index: 2;  cursor: pointer;"></div>
	<?php 
echo ( isset( $webinar_data->live_console_footer_code ) ? do_shortcode( $webinar_data->live_console_footer_code ) : '' );
?>
	<?php 
wp_enqueue_editor();
wp_enqueue_media();
wp_enqueue_script(
    'webinarignition-live-cta-manager',
    WEBINARIGNITION_URL . 'assets/webinarignition-live-cta-manager.js',
    array('jquery', 'wp-editor', 'wp-tinymce'),
    WEBINARIGNITION_VERSION,
    true
);
$wi_console_placeholder_items = array(
    array(
        'text'  => 'Webinar HTML link',
        'value' => '{LINK}',
    ),
    array(
        'text'  => 'Webinar URL',
        'value' => '{WEBINARURL}',
    ),
    array(
        'text'  => 'Webinar Description',
        'value' => '{WEBINARDESC}',
    ),
    array(
        'text'  => 'Date',
        'value' => '{DATE}',
    ),
    array(
        'text'  => 'Title',
        'value' => '{TITLE}',
    ),
    array(
        'text'  => 'Host',
        'value' => '{HOST}',
    ),
    array(
        'text'  => 'Full Name',
        'value' => '{FULLNAME}',
    )
);
if ( !empty( $webinar_data->ar_fields_order ) && is_array( $webinar_data->ar_fields_order ) ) {
    foreach ( $webinar_data->ar_fields_order as $wi_console_field ) {
        switch ( $wi_console_field ) {
            case 'ar_name':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'First Name',
                    'value' => '{FIRSTNAME}',
                );
                break;
            case 'ar_lname':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Last Name',
                    'value' => '{LASTNAME}',
                );
                break;
            case 'ar_email':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Email Address',
                    'value' => '{EMAIL}',
                );
                break;
            case 'ar_phone':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Phone No',
                    'value' => '{PHONENUM}',
                );
                break;
            case 'ar_salutation':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Title/Salutation',
                    'value' => '{SALUTATION}',
                );
                break;
            case 'ar_reason':
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Participation Reason',
                    'value' => '{REASON}',
                );
                break;
            case 'ar_custom_1':
            case 'ar_custom_2':
            case 'ar_custom_3':
            case 'ar_custom_4':
            case 'ar_custom_5':
            case 'ar_custom_6':
            case 'ar_custom_7':
            case 'ar_custom_15':
            case 'ar_custom_16':
            case 'ar_custom_17':
            case 'ar_custom_18':
                $wi_console_index = str_replace( 'ar_custom_', '', $wi_console_field );
                $wi_console_placeholder_items[] = array(
                    'text'  => 'Custom Field' . $wi_console_index,
                    'value' => '{CUSTOM' . $wi_console_index . '}',
                );
                break;
        }
    }
}
$wi_console_can_use_multi_cta = false;
// Merge console-specific data into the existing WEBINARIGNITION object instead of
// overwriting it. Using wp_localize_script here would generate `var WEBINARIGNITION = {…}`
// AFTER the full frontend localization, wiping out `assets`, `webinar`, `current_user`,
// etc. that webinarignition-frontend.js needs. Object.assign preserves both.
$_wi_console_extra = array(
    'ajax_url'              => admin_url( 'admin-ajax.php' ),
    'ajax_nonce'            => wp_create_nonce( 'webinarignition_ajax_nonce' ),
    'nonce'                 => wp_create_nonce( 'webinarignition_ajax_nonce' ),
    'webinar_page'          => 'console',
    'can_use_multi_cta'     => (bool) $wi_console_can_use_multi_cta,
    'custom_dropdown_items' => $wi_console_placeholder_items,
    'translations'          => array(
        'text_saving'                    => esc_html__( 'Save', 'webinar-ignition' ),
        'save_broadcast'                 => esc_html__( 'Saved Broadcast Message Settings', 'webinar-ignition' ),
        'save_on_air'                    => esc_html__( 'Save', 'webinar-ignition' ),
        'tabName_required'               => esc_html__( 'Tab Name is required', 'webinar-ignition' ),
        'free_plan_limit'                => esc_html__( 'Plan Limit', 'webinar-ignition' ),
        'multiple_ctas_require_ultimate' => esc_html__( 'Multiple CTAs require Higher plan', 'webinar-ignition' ),
        'upgrade_now'                    => esc_html__( 'Upgrade Now', 'webinar-ignition' ),
    ),
);
// Deep-merge so that nested keys like `translations` are preserved from
// the frontend localization (e.g. answer_sent_successfully) and only
// console-specific translation keys are added or overridden on top.
wp_add_inline_script( 'webinarignition-live-cta-manager', '(function(){
			var __wiExtra = ' . wp_json_encode( $_wi_console_extra ) . ';
			window.WEBINARIGNITION = window.WEBINARIGNITION || {};
			window.WEBINARIGNITION.translations = Object.assign( {}, window.WEBINARIGNITION.translations || {}, __wiExtra.translations || {} );
			delete __wiExtra.translations;
			window.WEBINARIGNITION = Object.assign( window.WEBINARIGNITION, __wiExtra );
		})();', 'before' );
wp_footer();
?>
	<script>
	jQuery(function ($) {
		var $console = $('#webinarignition_console');
		if (!$console.length) {
			return;
		}
		var storageKey = 'wiLastOpenConsoleTab' + ($console.data('webinar-id') || '');
		function showConsoleTab(tabID) {
			if (!tabID || !$('#' + tabID).length) {
				tabID = 'dashboardTab';
			}
			$('.consoleTabs').hide();
			$('#' + tabID).show();
			$('.dashTopBTN').removeClass('success').addClass('secondary lc-btn');
			$('.dashTopBTN[tabID="' + tabID + '"]').addClass('success').removeClass('lc-btn');
			try {
				window.localStorage.setItem(storageKey, tabID);
			} catch (e) {}
		}
		$('.dashTopBTN').off('click.wiConsoleTabs').on('click.wiConsoleTabs', function (event) {
			event.preventDefault();
			showConsoleTab($(this).attr('tabID'));
		});
		var initialTab = 'dashboardTab';
		try {
			initialTab = window.localStorage.getItem(storageKey) || initialTab;
		} catch (e) {}
		showConsoleTab(initialTab);
	});
	</script>
	<?php 
restore_previous_locale();
?>


	<style>

		#webinarignition_console [class^="icon-"], #webinarignition_console [class*=" icon-"], #webinarignition_console [class^="icon-"]:before, #webinarignition_console [class*=" icon-"]:before {
			font-family: FontAwesome !important;
		}

	</style>

</body>
</html>
