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
// WP-Standard (THEMA-wi-wp-standard-sprache): the host console UI (and the mini agent it hosts)
// follows the USER locale, not the campaign language. The console is only ever reached logged-in
// (auth_redirect in webinarignition_display_console_page); participants are never here.
if ( is_user_logged_in() && function_exists( 'get_user_locale' ) ) {
    $wi_console_ui_locale = (string) get_user_locale();
    if ( '' !== $wi_console_ui_locale ) {
        switch_to_locale( $wi_console_ui_locale );
        if ( class_exists( 'WebinarignitionManager' ) ) {
            WebinarignitionManager::webinarignition_load_participant_textdomain( $wi_console_ui_locale );
        }
    }
}
$wi_console_webinar_url = ( function_exists( 'wi_resolve_webinar_room_base_url' ) ? wi_resolve_webinar_room_base_url( $webinar_data ) : '' );
$wi_order_track_url = ( function_exists( 'wi_get_order_tracking_pixel_url' ) ? wi_get_order_tracking_pixel_url( $webinar_data ) : '' );
// Prefer the shared site funnel pixel (one product across all webinars) over the campaign wid= pixel.
$wi_shared_pixel_url = ( function_exists( 'wi_funnel_purchase_pixel_url' ) ? wi_funnel_purchase_pixel_url( 0 ) : '' );
$wi_order_track_snippet = '';
if ( $wi_shared_pixel_url ) {
    $wi_order_track_snippet = "<img src='" . esc_url( $wi_shared_pixel_url ) . "' width='1' height='1' alt='' style='display:none;'>";
} elseif ( $wi_order_track_url ) {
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
    data-console-view="<?php 
echo esc_attr( ( function_exists( 'wi_console_requested_view' ) ? wi_console_requested_view() : '' ) );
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

	<?php 
// Live-room auto-close presence (B2 R2): while the host keeps the console open, the room
// must not auto-close after its planned end — on every install. Independent of the
// staging-only interactive prompter gate. Enqueues only for logged-in console holders.
if ( function_exists( 'wi_admin_presence_maybe_enqueue' ) ) {
    wi_admin_presence_maybe_enqueue( $webinar_data );
}
?>

	<!-- TOP AREA -->
	<div class="topArea">
		<div class="consoleLogo">
			<?php 
// Cremiger Kopf (Tobias 2026-10-05): wi-logo.png hat WEISSEN Text und wird
// auf hellem Grund unsichtbar. Darum — wie im Admin-Kopf — die Flamme als
// Bild plus dunkler Schriftzug; ein eigenes Console-Logo (live_console_logo)
// hat weiter Vorrang und bleibt unangetastet.
if ( !empty( $webinar_data->live_console_logo ) ) {
    ?>
				<img src="<?php 
    echo esc_url( $webinar_data->live_console_logo );
    ?>">
				<?php 
} else {
    ?>
				<span class="wi-console-brand">
					<img class="wi-console-flame" src="<?php 
    echo esc_url( WEBINARIGNITION_URL . 'images/wi-flame-icon.png' );
    ?>" alt="" border="0">
					<span class="wi-console-word">Webinar<em>Ignition</em></span>
				</span>
				<?php 
}
?>
		</div>
		<?php 
// Tobias 2026-10-07: Der Webinar-Titel gehoert in den Kopf, direkt neben das
// Logo — vorher stand er nur als Chip im Dashboard-Bereich, sodass man auf
// anderen Reitern (Prompter, Fragen, Registrants) nicht wusste, in welchem
// Webinar man gerade ist. Er begleitet jetzt den ganzen Aufenthalt.
$wi_console_title = ( !empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : $data->appname );
?>
		<div class="wi-console-topbar-title" title="<?php 
echo esc_attr( $wi_console_title );
?>">
			<span class="wi-console-topbar-label"><?php 
esc_html_e( 'Webinar', 'webinar-ignition' );
?></span>
			<span class="wi-console-topbar-name"><?php 
echo esc_html( $wi_console_title );
?></span>
		</div>
	</div>


	<!-- Main Area -->
	<div class="mainWrapper">

			<div class="activeQuestionsHeadline">



			<div class="wi-console-main-nav">
				<a href="#" class="dashTopBTN button lc-btn small" tabID="dashboardTab">
					<?php 
echo wi_fa3_icon( 'cogs' );
?><span class="wi-lbl-long"><?php 
esc_html_e( 'Console Dashboard', 'webinar-ignition' );
?></span><span class="wi-lbl-short"><?php 
esc_html_e( 'Dashboard', 'webinar-ignition' );
?></span>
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
						<?php 
    echo wi_fa3_icon( 'microphone' );
    ?><span class="wi-lbl-long"><?php 
    esc_html_e( 'Live CTAs', 'webinar-ignition' );
    ?></span><span class="wi-lbl-short"><?php 
    esc_html_e( 'CTAs', 'webinar-ignition' );
    ?></span>
					</a>
				<?php 
}
?>
				<?php 
if ( function_exists( 'wi_host_teleprompter_enabled' ) && wi_host_teleprompter_enabled() ) {
    ?>
					<a href="#" class="dashTopBTN button secondary small lc-btn" tabID="prompterTab" id="prompterTabBTN">
						<?php 
    echo wi_fa3_icon( 'play' );
    ?><span class="wi-lbl-long"><?php 
    esc_html_e( 'Prompter', 'webinar-ignition' );
    ?></span><span class="wi-lbl-short"><?php 
    esc_html_e( 'Prompter', 'webinar-ignition' );
    ?></span>
					</a>
				<?php 
}
?>
				<a href="#" class="dashTopBTN button secondary small lc-btn" tabID="questionTab" id="questionTabBTN"><?php 
echo wi_fa3_icon( 'question-sign' );
?><span class="wi-lbl-long"><?php 
esc_html_e( 'Manage Questions', 'webinar-ignition' );
?></span><span class="wi-lbl-short"><?php 
esc_html_e( 'Questions', 'webinar-ignition' );
?></span></a>
				<a href="#" class="dashTopBTN button secondary small lc-btn" tabID="leadTab" id="leadTabBTN"><?php 
echo wi_fa3_icon( 'group' );
?><span class="wi-lbl-long"><?php 
esc_html_e( 'Manage Registrants', 'webinar-ignition' );
?></span><span class="wi-lbl-short"><?php 
esc_html_e( 'Registrants', 'webinar-ignition' );
?></span></a>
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
						<?php 
    echo wi_fa3_icon( 'cog' );
    ?><span class="wi-lbl-long"><?php 
    esc_html_e( 'Settings', 'webinar-ignition' );
    ?></span><span class="wi-lbl-short"><?php 
    esc_html_e( 'Settings', 'webinar-ignition' );
    ?></span>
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
							<?php 
        echo wi_fa3_icon( 'desktop' );
        ?><span class="wi-lbl-long"><?php 
        esc_html_e( 'Webinar', 'webinar-ignition' );
        ?></span><span class="wi-lbl-short"><?php 
        esc_html_e( 'Webinar', 'webinar-ignition' );
        ?></span>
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
include wi_premium_path( 'inc/lp/console/dash.php' );
if ( !$is_host ) {
    include 'air.php';
}
if ( function_exists( 'wi_host_teleprompter_enabled' ) && wi_host_teleprompter_enabled() ) {
    include wi_premium_path( 'inc/lp/console/prompter.php' );
}
require wi_premium_path( 'inc/lp/console/question.php' );
require 'lead.php';
?>
	</div>

	<?php 
require wi_premium_path( 'inc/lp/console/partials/footerArea.php' );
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
$wi_console_placeholder_items = wi_merge_tag_dropdown_items( $webinar_data, 'cta' );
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
    'node_license_token'    => ( function_exists( 'wi_node_license_token_get' ) ? wi_node_license_token_get() : '' ),
    'site_key'              => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
    'siteKey'               => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
    'qa_chat_refresh'       => ( !empty( $webinar_data->webinar_qa_chat_refresh ) ? (int) $webinar_data->webinar_qa_chat_refresh : 10 ),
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
        'utm_filter_title'                        => esc_html__( 'Filter the registrant list by UTM values (source, medium, campaign, term, content).', 'webinar-ignition' ),
        'utm_chips_label'                         => esc_html__( 'Filter by UTM:', 'webinar-ignition' ),
        'utm_chips_hint'                          => esc_html__( 'Click one value — or several (all must match), e.g. a newsletter campaign combined with a Facebook source.', 'webinar-ignition' ),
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
		// A named address wins over the last tab you had open: /wi-console/22/questions/
		// should land on questions, and so should the questions link in a host mail.
		var viewMap = {
			dashboard: 'dashboardTab',
			questions: 'questionTab',
			registrants: 'leadTab',
			leads: 'leadTab',
			ctas: 'onairTab',
			cta: 'onairTab',
			live: 'onairTab',
			prompter: 'prompterTab'
		};
		var requestedView = ($console.data('console-view') || '').toString().toLowerCase();
		if (!requestedView) {
			var hashView = (window.location.hash || '').replace(/^#\/?/, '').toLowerCase();
			if (hashView) {
				requestedView = hashView;
			}
		}
		if (requestedView && viewMap[requestedView]) {
			initialTab = viewMap[requestedView];
		}
		showConsoleTab(initialTab);
		function wiConsoleInitLeadsTable() {
			var $table = $('#leads');
			if (!$table.length || $table.data('wiNativeLeads')) {
				return;
			}
			// If a foreign DataTables already took over this table (frontend asset / theme),
			// leave the DOM alone — the native pager+search would double up and fight it.
			if ($.fn.dataTable && $.fn.dataTable.isDataTable && $.fn.dataTable.isDataTable($table)) {
				return;
			}
			$table.data('wiNativeLeads', true);
			var $rows = $table.find('tbody tr');
			var perPage = 10;
			var currentPage = 1;
			var translations = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
			var $controls = $('<div class="wi-console-leads-controls"></div>');
			var $search = $('<input type="search" class="wi-console-leads-search">').attr('placeholder', translations.search_your_leads || 'Search Through Your Leads Here...');

			// #A1UTMC: clickable UTM chips (values found on this campaign's leads). Click one —
			// or several (AND). Values come from the table's data-utm-all attribute.
			var utmChipAll = [];
			try {
				utmChipAll = JSON.parse($table.attr('data-utm-all') || '[]') || [];
			} catch (e) {
				utmChipAll = [];
			}
			var utmChipActive = [];
			var $utmChipsBox = $('<div class="wi-console-leads-chips"></div>');
			var $utmChipsBar = $('<div class="wi-console-leads-utm-chips-bar"></div>')
				.append($('<span class="wi-console-leads-utm-chips-label"></span>').text(translations.utm_chips_label || 'Filter by UTM:'))
				.append($('<span class="wi-console-leads-utm-chips-hint"></span>').text(translations.utm_chips_hint || 'Click one value — or several (all must match).'))
				.append($utmChipsBox);
			function utmChipLower(s) { return String(s == null ? '' : s).toLowerCase(); }
			function utmChipIsActive(v) {
				var lv = utmChipLower(v);
				for (var ci = 0; ci < utmChipActive.length; ci++) {
					if (utmChipLower(utmChipActive[ci]) === lv) {
						return true;
					}
				}
				return false;
			}
			function renderUtmChips() {
				if (!$utmChipsBox.length) {
					return;
				}
				$utmChipsBox.empty();
				if (!utmChipAll.length) {
					$utmChipsBar.hide();
					return;
				}
				$utmChipsBar.show();
				utmChipAll.forEach(function (v) {
					if (typeof v !== 'string' || !String(v).trim()) {
						return;
					}
					var chipBtn = $('<button type="button" class="wi-console-leads-chip"></button>')
						.text(String(v).trim())
						.toggleClass('is-active', utmChipIsActive(v))
						.attr('title', translations.utm_filter_title || 'Filter the registrant list by UTM values. Several chips = all must match.')
						.on('click', function () {
							var found = -1;
							var lv = utmChipLower(v);
							for (var k = 0; k < utmChipActive.length; k++) {
								if (utmChipLower(utmChipActive[k]) === lv) {
									found = k;
									break;
								}
							}
							if (found === -1) {
								utmChipActive.push(String(v).trim());
							} else {
								utmChipActive.splice(found, 1);
							}
							renderUtmChips();
							currentPage = 1;
							render();
						});
					$utmChipsBox.append(chipBtn);
				});
			}
			renderUtmChips();

			var $info = $('<div class="wi-console-leads-info"></div>');
			var $pager = $('<div class="wi-console-leads-pager"></div>');
			var $prev = $('<button type="button" class="button secondary small"></button>').text(translations.paginate_previous || 'Previous');
			var $next = $('<button type="button" class="button secondary small"></button>').text(translations.paginate_next || 'Next');
			$pager.append($prev, $next);
			$controls.append($search, $info, $pager);
			$table.before($controls, $utmChipsBar);
			function chipMatchesRow(value, utmText, words) {
				value = String(value == null ? '' : value).toLowerCase().trim();
				if (!value) {
					return false;
				}
				if (value.indexOf(' ') !== -1) {
					// Value with spaces: phrase match on the combined UTM text.
					return utmText.indexOf(value) !== -1;
				}
				// Whole-value match — "mail" must not match "email"/"gmail".
				return words.indexOf(value) !== -1;
			}
			function filteredRows() {
				var query = ($search.val() || '').toLowerCase();
				return $rows.filter(function () {
					var $row = $(this);
					if (query && $row.text().toLowerCase().indexOf(query) === -1) {
						return false;
					}
					var utmText = ($row.attr('data-wi-utm') || '').toLowerCase();
					if (utmChipActive.length) {
						// AND over the clicked chips (whole-value match per chip).
						var words = utmText.split(/\s+/);
						for (var c = 0; c < utmChipActive.length; c++) {
							if (!utmText || !chipMatchesRow(utmChipActive[c], utmText, words)) {
								return false;
							}
						}
					}
					return true;
				});
			}
			function render() {
				var $filtered = filteredRows();
				updateFilterTiles($filtered);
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
			// #A1UTMS: recompute the stat tiles (registered / attended / purchased) for the rows
			// that match the active chip / UTM / text filter — across all pages, not just page 1.
			function updateFilterTiles($set) {
				var reg = 0;
				var att = 0;
				var paid = 0;
				$set.each(function () {
					var $r = $(this);
					if ($r.attr('data-wi-bounced') === '1') {
						return;
					}
					reg++;
					if ($r.attr('data-wi-event') === 'yes') {
						att++;
					}
					if ($r.attr('data-wi-paid') === 'yes') {
						paid++;
					}
				});
				var num = function (n) {
					try {
						return Number(n || 0).toLocaleString();
					} catch (e) {
						return String(n || 0);
					}
				};
				var $lt = $('#leadTotal');
				if ($lt.length) { $lt.text(num(reg)); }
				var $et = $('#eventTotal');
				if ($et.length) { $et.text(num(att)); }
				var $ot = $('#orderTotal');
				if ($ot.length) { $ot.text(num(paid)); }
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
		function wiConsoleCsvReportTable(list, title) {
			list = list || [];
			if (!list.length) {
				return '';
			}
			var html = '<h3 class="wi-csv-import-report__subtitle">' + title + '</h3>';
			html += '<table class="widefat striped wi-csv-import-report__table"><thead><tr><th>Email</th><th>Reason</th></tr></thead><tbody>';
			list.forEach(function (row) {
				var label = row.reason_label || row.reason || '';
				html += '<tr><td>' + $('<div>').text(row.email || '').html() + '</td><td>' + $('<div>').text(label).html() + '</td></tr>';
			});
			html += '</tbody></table>';
			return html;
		}
		function wiConsoleShowCsvImportReport(stats, onClose) {
			stats = stats || {};
			var total = parseInt(stats.total_rows, 10) || 0;
			var imported = parseInt(stats.imported, 10) || 0;
			var blocked = parseInt(stats.blocked_email, 10) || 0;
			var mailSkipped = parseInt(stats.imported_mail_skipped, 10) || 0;
			var html = '<h2 class="wi-csv-import-report__title">CSV import summary</h2>';
			html += '<p>Imported <strong>' + imported + '</strong> of <strong>' + total + '</strong> data row(s).</p>';
			if (blocked > 0) {
				html += '<p><strong>' + blocked + '</strong> email(s) were blocked and not imported.</p>';
				html += wiConsoleCsvReportTable(stats.blocked_list, 'Blocked emails');
			}
			if (mailSkipped > 0) {
				html += '<p><strong>' + mailSkipped + '</strong> lead(s) imported without signup email.</p>';
				html += wiConsoleCsvReportTable(stats.mail_skipped_list, 'Signup email skipped');
			}
			html += '<p><button type="button" class="button button-primary wi-csv-report-close">OK, reload list</button></p>';
			$('#wi-csv-import-report-overlay').remove();
			var $overlay = $('<div id="wi-csv-import-report-overlay" class="wi-csv-import-report-overlay"></div>');
			$overlay.append($('<div class="wi-csv-import-report__dialog"></div>').html(html));
			$('body').append($overlay);
			$overlay.on('click', '.wi-csv-report-close', function () {
				$overlay.remove();
				if (typeof onClose === 'function') {
					onClose();
				}
			});
		}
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
			}).done(function (response) {
				if (response && response.success && response.data) {
					wiConsoleShowCsvImportReport(response.data, function () {
						location.reload();
					});
				} else {
					location.reload();
				}
			}).fail(function () {
				alert('Import failed. Please try again or check the CSV format.');
			});
			return false;
		});
	});
	</script>
	<script>
	/* #urabfrage (Tobias 2026-10-17): „Wo ist dein Shop?" — die Adresse ist Frage 1.
	 *
	 * Warum hier und nicht in air.php: air.php läuft, BEVOR die Live-CTAs geladen sind, und seine
	 * Radios gab es zu dem Zeitpunkt noch gar nicht (gemessen 17.10.: Erkennung lief ins Leere,
	 * der Satz hinterließ nur ein „("). Diese Datei ist der letzte Block der Konsole — hier steht
	 * alles, was air.php gebaut hat. Das Feld trägt seine Kennung (#wiwcc-shop-url); liegt der
	 * Angebots-Block noch nicht im DOM, wartet dieser Code, bis er da ist.
	 *
	 * WAS er tut: sobald eine Adresse im Feld steht, prüft er sie EINMAL über den bestehenden Weg
	 * (wp_ajax wi_cta_link_check — derselbe Aufruf, den air.php nutzt) und schreibt das Ergebnis in
	 * den Satz darunter (#wiwcc-site-kind): WooCommerce hier / woanders (gepaart?) / fremder
	 * Anbieter / keine Antwort. Erkennen ist eine ANZEIGE: gespeichert wird nur, was der Host ohnehin
	 * über den Weg wählt. Ein eigener Klick im „Erkannt anders?"-Block gewinnt immer (routeTouched).
	 */
	(function () {
		var $ = window.jQuery;
		if (!$) { return; }
		var seen = {};
		function ready() {
			return $('#wiwcc-shop-url').length > 0;
		}
		function kindText(data) {
			if (!data) { return ''; }
			if (data.kind_sentence) { return String(data.kind_sentence); }
			if (data.site_kind && data.site_kind.sentence) { return String(data.site_kind.sentence); }
			return '';
		}
		function routeTouchedNow() {
			var el = document.getElementById('wiwcc-ways');
			return el ? el.hasAttribute('data-touched') : false;
		}
		function apply(data) {
			var kind = (data && (data.kind || (data.site_kind && data.site_kind.kind))) || '';
			var text = kindText(data);
			var out = document.getElementById('wiwcc-site-kind');
			if (out && text) {
				out.textContent = text;
				out.className = 'wi-woo-cta-status' + (kind ? ' is-' + kind : '');
			}
			if (!kind || routeTouchedNow()) { return; }
			var r = $('input[name="wiwcc-route"][value="' + kind + '"]');
			if (!r.length || r.is(':checked')) { return; }
			r.prop('checked', true).trigger('change');
		}
		function check() {
			if (!ready()) { return; }
			var url = String($('#wiwcc-shop-url').val() || '').trim();
			if (!url) { return; }
			if (seen[url]) { return; }
			seen[url] = true;
			var panel = document.getElementById('wi-woo-cta-panel');
			var cfg = window.WEBINARIGNITION || {};
			var ajax = (panel && panel.getAttribute('data-ajax-url')) || cfg.ajaxurl || window.ajaxurl || '/wp-admin/admin-ajax.php';
			var nonce = panel ? String(panel.getAttribute('data-nonce') || '') : '';
			var campaign = panel ? String(panel.getAttribute('data-campaign') || '') : '';
			var route = String($('input[name="wiwcc-route"]:checked').val() || '');
			$.post(ajax, { action: 'wi_cta_link_check', nonce: nonce, campaign_id: campaign, route: route, url: url })
				.done(function (res) { if (res && res.success && res.data) { apply(res.data); } })
				.fail(function () { seen[url] = false; });
		}
		$(document).on('click', 'input[name="wiwcc-route"]', function () {
			var way = document.getElementById('wiwcc-ways');
			if (way) { way.setAttribute('data-touched', '1'); }
		});
		$(document).on('change blur', '#wiwcc-shop-url', check);
		var tries = 0;
		var timer = setInterval(function () {
			tries++;
			if (ready()) { clearInterval(timer); check(); }
			else if (tries > 60) { clearInterval(timer); }
		}, 500);
	})();
	</script>
	<?php 
restore_previous_locale();
?>


	<style>

		.wi-csv-import-report-overlay{position:fixed;inset:0;z-index:100100;background:rgba(0,0,0,.45);display:flex;align-items:center;justify-content:center;padding:24px;box-sizing:border-box}
		.wi-csv-import-report__dialog{max-width:640px;width:100%;max-height:85vh;overflow:auto;background:#fff;border-radius:8px;padding:20px 24px;box-shadow:0 8px 32px rgba(0,0,0,.2)}
		.wi-csv-import-report__title{margin:0 0 12px;font-size:18px}
		.wi-csv-import-report__subtitle{margin:16px 0 8px;font-size:14px}
		.wi-csv-import-report__hint{margin:14px 0 0;font-size:12px;color:#646970}
		.wi-csv-import-report__table{margin:8px 0 12px}

	</style>

</body>
</html>
