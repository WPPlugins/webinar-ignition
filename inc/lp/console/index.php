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
$wi_console_webinar_url = ( function_exists( 'wi_resolve_webinar_room_base_url' ) ? wi_resolve_webinar_room_base_url( $webinar_data ) : '' );
$wi_order_track_url = ( function_exists( 'wi_get_order_tracking_pixel_url' ) ? wi_get_order_tracking_pixel_url( $webinar_data ) : '' );
$wi_order_track_snippet = '';
if ( $wi_order_track_url ) {
    $wi_order_track_snippet = "<img src='" . esc_url( $wi_order_track_url ) . "' width='1' height='1' style='display:none;'>";
}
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
echo esc_url( $wi_console_webinar_url );
?>"
    data-webinarignition-url="<?php 
echo esc_url( WEBINARIGNITION_URL );
?>"
    data-order-track-url="<?php 
echo esc_url( $wi_order_track_url );
?>"
    data-order-track-snippet="<?php 
echo esc_attr( $wi_order_track_snippet );
?>"
    data-ajax-nonce="<?php 
echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
?>"
    data-can-delete-leads="<?php 
echo ( !empty( $is_admin ) ? 'true' : 'false' );
?>"
    data-is-support="<?php 
echo esc_attr( ( empty( $is_support ) ? 'false' : 'true' ) );
?>"
>

	
	<?php 
if ( !$is_support && !$is_host && !current_user_can( 'manage_options' ) ) {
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



			<div class="wi-console-main-nav">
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
			</div>
			<?php 
if ( !$is_support && !$is_host ) {
    ?>
				<div class="wi-console-external-nav">
					<a

						href="<?php 
    echo esc_url( admin_url() ) . 'admin.php?page=webinarignition-dashboard&id=' . esc_html( $webinar_data->id );
    ?>" class="button small secondary lc-btn wi-console-external-link"
						target="_blank">
						<i class="icon-cog"></i><?php 
    esc_html_e( 'Settings', 'webinar-ignition' );
    ?>
					</a>
					<?php 
    $webinar_preview_url = ( function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ? wi_webinar_admin_dashboard_preview_url( $webinar_data ) : '' );
    ?>

					<?php 
    if ( !empty( $webinar_preview_url ) ) {
        ?>
						<a

							href="<?php 
        echo esc_url( $webinar_preview_url );
        ?>" class="button small secondary lc-btn wi-console-external-link"
							target="_blank">
							<i class="icon-desktop"></i><?php 
        esc_html_e( 'Webinar', 'webinar-ignition' );
        ?>
						</a>
					<?php 
    }
    ?>
				</div>
			<?php 
}
?>
		</div>


		<?php 
include 'dash.php';
if ( !$is_host ) {
    include 'air.php';
}
require 'question.php';
require 'lead.php';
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
$wi_console_use_lite_editor = function_exists( 'wi_editor_host_prefers_lite' ) && wi_editor_host_prefers_lite();
wp_enqueue_editor();
wp_enqueue_media();
if ( function_exists( 'wi_enqueue_shared_editor' ) ) {
    wi_enqueue_shared_editor();
}
if ( function_exists( 'wi_editor_host_is_wpcom' ) && wi_editor_host_is_wpcom() ) {
    wp_add_inline_script( 'wi-shared-editor', 'window.wiTinymceCorePaths=' . wp_json_encode( array(
        'base_url'  => includes_url( 'js/tinymce' ),
        'skin_url'  => includes_url( 'js/tinymce/skins/lightgray' ),
        'theme_url' => includes_url( 'js/tinymce/themes/modern/theme.js' ),
    ) ) . ';', 'before' );
}
wp_enqueue_script(
    'webinarignition-live-cta-manager',
    WEBINARIGNITION_URL . 'assets/webinarignition-live-cta-manager.js',
    array(
        'jquery',
        'wp-editor',
        'wp-tinymce',
        'wi-shared-editor'
    ),
    WEBINARIGNITION_VERSION,
    true
);
$wi_console_placeholder_items = array(
    array(
        'text'  => 'Webinar join button',
        'value' => '{LINK}',
    ),
    array(
        'text'  => 'Join button (custom label)',
        'value' => '{LINK:Join now}',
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
    'node_socket_base_url'  => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : '' ),
    'node_socket_token'     => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
    'site_key'              => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
    'siteKey'               => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
    'qa_chat_refresh'       => ( !empty( $webinar_data->webinar_qa_chat_refresh ) ? (int) $webinar_data->webinar_qa_chat_refresh : 2 ),
    'nonce'                 => wp_create_nonce( 'webinarignition_ajax_nonce' ),
    'webinar_page'          => 'console',
    'can_delete_leads'      => !empty( $is_admin ),
    'can_use_multi_cta'     => (bool) $wi_console_can_use_multi_cta,
    'custom_dropdown_items' => $wi_console_placeholder_items,
    'wi_editor_lite'        => ( $wi_console_use_lite_editor ? '1' : '0' ),
    'translations'          => array(
        'text_saving'                             => esc_html__( 'Save', 'webinar-ignition' ),
        'save_broadcast'                          => esc_html__( 'Saved Broadcast Message Settings', 'webinar-ignition' ),
        'save_on_air'                             => esc_html__( 'Save', 'webinar-ignition' ),
        'tabName_required'                        => esc_html__( 'Tab Name is required', 'webinar-ignition' ),
        'free_plan_limit'                         => esc_html__( 'Plan Limit', 'webinar-ignition' ),
        'multiple_ctas_require_ultimate'          => esc_html__( 'Multiple CTAs require Higher plan', 'webinar-ignition' ),
        'upgrade_now'                             => esc_html__( 'Upgrade Now', 'webinar-ignition' ),
        'del_all_active_questions_confirmation'   => esc_html__( 'Delete all active questions? This cannot be undone.', 'webinar-ignition' ),
        'del_all_answered_questions_confirmation' => esc_html__( 'Delete all answered questions? This cannot be undone.', 'webinar-ignition' ),
        'del_all_leads_confirmation'              => esc_html__( 'Delete all registrants? This cannot be undone.', 'webinar-ignition' ),
        'del_leads_admin_only'                    => esc_html__( 'Only a site administrator can delete registrants. You can still import leads.', 'webinar-ignition' ),
        'order_track_url_unavailable'             => esc_html__( 'Order tracking URL is not available yet. Save a registration page for this webinar first.', 'webinar-ignition' ),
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
		function wiConsoleInitLeadsTable() {
			var $table = $('#leads');
			if (!$table.length || $table.data('wiNativeLeads')) {
				return;
			}
			$table.data('wiNativeLeads', true);
			var $rows = $table.find('tbody tr');
			var perPage = 10;
			var currentPage = 1;
			var translations = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
			var $controls = $('<div class="wi-console-leads-controls"></div>');
			var $search = $('<input type="search" class="wi-console-leads-search">').attr('placeholder', translations.search_your_leads || 'Search Through Your Leads Here...');
			var $info = $('<div class="wi-console-leads-info"></div>');
			var $pager = $('<div class="wi-console-leads-pager"></div>');
			var $prev = $('<button type="button" class="button secondary small"></button>').text(translations.paginate_previous || 'Previous');
			var $next = $('<button type="button" class="button secondary small"></button>').text(translations.paginate_next || 'Next');
			$pager.append($prev, $next);
			$controls.append($search, $info, $pager);
			$table.before($controls);
			function filteredRows() {
				var query = ($search.val() || '').toLowerCase();
				if (!query) {
					return $rows;
				}
				return $rows.filter(function () {
					return $(this).text().toLowerCase().indexOf(query) !== -1;
				});
			}
			function render() {
				var $filtered = filteredRows();
				var total = $filtered.length;
				var totalPages = Math.max(1, Math.ceil(total / perPage));
				currentPage = Math.min(currentPage, totalPages);
				var start = (currentPage - 1) * perPage;
				var end = Math.min(start + perPage, total);
				$rows.hide();
				$filtered.slice(start, end).show();
				var infoTemplate = total ? (translations.info || 'Showing _START_ to _END_ of _TOTAL_ entries') : (translations.info_empty || 'Showing 0 to 0 of 0 entries');
				$info.text(infoTemplate.replace('_START_', total ? start + 1 : 0).replace('_END_', end).replace('_TOTAL_', total));
				$prev.prop('disabled', currentPage <= 1);
				$next.prop('disabled', currentPage >= totalPages);
			}
			$search.on('input', function () {
				currentPage = 1;
				render();
			});
			window.wiConsoleFilterLeads = function (query) {
				$search.val(query || '');
				currentPage = 1;
				render();
			};
			$prev.on('click', function () {
				if (currentPage > 1) {
					currentPage--;
					render();
				}
			});
			$next.on('click', function () {
				currentPage++;
				render();
			});
			render();
		}
		wiConsoleInitLeadsTable();
		$(document).off('click.wiImportLeads').on('click.wiImportLeads', '#importLeads', function (event) {
			event.preventDefault();
			$('.orderCodeArea').hide();
			$('.importCSVArea').not('.orderCodeArea').toggle();
			return false;
		});
		function wiConsoleOrderTrackingCode() {
			var $console = $('#webinarignition_console');
			var translations = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
			var snippet = $console.attr('data-order-track-snippet') || $console.data('order-track-snippet') || '';
			if (snippet) {
				return snippet;
			}
			var trackUrl = $console.attr('data-order-track-url') || $console.data('order-track-url') || '';
			if (trackUrl) {
				return "<img src='" + trackUrl + "' width='1' height='1' style='display:none;'>";
			}
			var url = $console.data('webinar-url') || window.webinarUrl || '';
			var id = $console.data('webinar-id') || window.webinarId || '';
			if (!url || !id) {
				return translations.order_track_url_unavailable || 'Order tracking URL is not available yet. Save a registration page for this webinar first.';
			}
			var sep = url.indexOf('?') !== -1 ? '&' : '?';
			return "<img src='" + url + sep + 'trkorder=' + id + "' width='1' height='1' style='display:none;'>";
		}
		$(document).off('click.wiOrderCode').on('click.wiOrderCode', '#showtrackingcode', function (event) {
			event.preventDefault();
			var code = wiConsoleOrderTrackingCode();
			var $area = $('.orderCodeArea');
			$area.find('#orderTrackingCode').val(code);
			$('.importCSVArea').not('.orderCodeArea').hide();
			$area.toggle();
			return false;
		});
		$(document).off('click.wiCopyOrderCode').on('click.wiCopyOrderCode', '#copyOrderTrackingCode', function (event) {
			event.preventDefault();
			var code = $('#orderTrackingCode').val() || wiConsoleOrderTrackingCode();
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(code).catch(function () {
					$('#orderTrackingCode').trigger('focus').trigger('select');
				});
			} else {
				$('#orderTrackingCode').trigger('focus').trigger('select');
			}
			return false;
		});
		$(document).off('click.wiAddCsv').on('click.wiAddCsv', '#addCSV', function (event) {
			event.preventDefault();
			var csv = ($('#importCSV').val() || '').trim();
			if (!csv) {
				alert('Please paste CSV data first.');
				return false;
			}
			var $console = $('#webinarignition_console');
			$.post($console.data('ajax-url') || window.ajaxurl, {
				action: 'webinarignition_import_csv_leads',
				id: $console.data('webinar-id') || window.webinarId,
				csv: csv,
				security: $console.data('ajax-nonce') || (window.wiRegJS && window.wiRegJS.ajax_nonce),
			}).done(function () {
				location.reload();
			}).fail(function () {
				alert('Import failed. Please try again or check the CSV format.');
			});
			return false;
		});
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
