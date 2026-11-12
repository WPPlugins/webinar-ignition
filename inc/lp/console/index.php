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
    <?php 
/* Tobias 2026-11-12: der Kontrast-Waechter (assets/wi-contrast-guard.js) schrieb auf der
   Konsole Inline-Farben mit !important. Gegen Inline-!important kommt kein CSS an, deshalb
   stand "Live" im aktiven orangen Schalter dunkel (gemessen: color rgb(17,17,17) auf
   #e64f1d). Die Konsole hat ihre eigenen Farben, hier soll der Waechter nicht eingreifen. */
?>
    data-wi-contrast-guard="off"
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
        'del_lead_confirmation'                   => esc_html__( 'Delete this registrant?', 'webinar-ignition' ),
        'del_lead_confirm_yes'                    => esc_html__( 'Delete', 'webinar-ignition' ),
        'del_lead_confirm_no'                     => esc_html__( 'Cancel', 'webinar-ignition' ),
        'del_lead_failed'                         => esc_html__( 'The registrant could not be deleted.', 'webinar-ignition' ),
        'order_track_url_unavailable'             => esc_html__( 'Order tracking URL is not available yet. Save a registration page for this webinar first.', 'webinar-ignition' ),
        'utm_filter_title'                        => esc_html__( 'Filter the registrant list by UTM values (source, medium, campaign, term, content).', 'webinar-ignition' ),
        'utm_chips_label'                         => esc_html__( 'Filter by UTM:', 'webinar-ignition' ),
        'utm_chips_hint'                          => esc_html__( 'Click one value — or several (all must match), e.g. a newsletter campaign combined with a Facebook source.', 'webinar-ignition' ),
        'lead_tz_pick'                            => esc_html__( 'Please pick a timezone first.', 'webinar-ignition' ),
        'lead_tz_save_failed'                     => esc_html__( 'The timezone could not be saved.', 'webinar-ignition' ),
        'lead_tz_detected_named'                  => esc_html__( '(detected: %s)', 'webinar-ignition' ),
        'lead_add_event_tz'                       => esc_html__( 'Event timezone', 'webinar-ignition' ),
        'lead_tz_search'                          => esc_html__( 'Search timezone', 'webinar-ignition' ),
        'lead_add_mail_required'                  => esc_html__( 'Every row needs an email address.', 'webinar-ignition' ),
        'utm_chips_reset'                         => esc_html__( 'Reset', 'webinar-ignition' ),
        'utm_chips_reset_hint'                    => esc_html__( 'Clear all UTM filters', 'webinar-ignition' ),
        'lead_add_sending'                        => esc_html__( 'Adding...', 'webinar-ignition' ),
        'lead_add_added'                          => esc_html__( '%d added', 'webinar-ignition' ),
        'lead_add_skipped'                        => esc_html__( '%d skipped:', 'webinar-ignition' ),
        'lead_add_need_row'                       => esc_html__( 'Add at least one row with a name and an email address.', 'webinar-ignition' ),
        'lead_add_failed'                         => esc_html__( 'The registrants could not be added. Please try again.', 'webinar-ignition' ),
        'lead_add_skip_exists'                    => esc_html__( 'already registered', 'webinar-ignition' ),
        'lead_add_skip_tz'                        => esc_html__( 'invalid timezone', 'webinar-ignition' ),
        'lead_add_skip_email'                     => esc_html__( 'invalid email', 'webinar-ignition' ),
        'lead_add_skip_name'                      => esc_html__( 'name missing', 'webinar-ignition' ),
        'lead_add_skip_failed'                    => esc_html__( 'could not be saved', 'webinar-ignition' ),
        'lead_add_remove'                         => esc_html__( 'Remove', 'webinar-ignition' ),
        'lead_add_skip_no_tz_column'              => esc_html__( 'the database does not have the timezone column yet', 'webinar-ignition' ),
        'lead_add_row_limit'                      => esc_html__( 'Up to 50 rows at a time. Add these first, then the next ones.', 'webinar-ignition' ),
        'lead_add_timezone'                       => esc_html__( 'Timezone', 'webinar-ignition' ),
        'lead_add_extra_show'                     => esc_html__( 'Show the other fields of this campaign', 'webinar-ignition' ),
        'lead_add_extra_hide'                     => esc_html__( 'Hide the other fields of this campaign', 'webinar-ignition' ),
        'import_mail_disabled'                    => esc_html__( 'No confirmation email was sent (checkbox off).', 'webinar-ignition' ),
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
			// Die Registranten-Liste laedt nach, sobald sie sichtbar ist: erst dann hat sie
			// eine Hoehe, an der sich "unten" messen laesst (inc/lp/console/index.php, wiConsoleInitLeadsTable).
			if (tabID === 'leadTab' && typeof window.wiConsoleLeadsVisible === 'function') {
				window.wiConsoleLeadsVisible();
			}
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
		// Teilnehmer-Zentrale (Tobias 2026-11-07): die Liste wird serverseitig gefiltert,
		// sortiert und seitenweise geholt. Der Browser haelt nur die Zeilen, die er zeigt.
		// Kein DataTables, kein zweites JS-Paket: die zehn Zeilen der ersten Seite stehen
		// schon im HTML, hier kommt nur das Nachladen, Sortieren und Filtern dazu.
		function wiConsoleInitLeadsTable() {
			var $table = $('#leads');
			if (!$table.length) {
				return;
			}
			// Ein fremdes DataTables auf dieser Tabelle wuerde die zehn gerenderten Zeilen
			// seitenweise umbrechen und gegen den Server arbeiten.
			if ($.fn.dataTable && $.fn.dataTable.isDataTable && $.fn.dataTable.isDataTable($table)) {
				return;
			}
			var $console = $('#webinarignition_console');
			var ajaxUrl = $console.data('ajax-url') || window.ajaxurl || '';
			var nonce = $console.attr('data-ajax-nonce') || (window.wiRegJS && window.wiRegJS.ajax_nonce) || '';
			var webinarId = $console.attr('data-webinar-id') || '';
			var t = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
			var $tbody = $table.children('tbody');
			var $foot = $('#wi-leads-foot');
			var $loadedLabel = $foot.find('.wi-console-leads-loaded');
			var $showAll = $foot.find('.wi-console-leads-showall');
			var $sentinel = $foot.find('.wi-console-leads-sentinel');
			var $search = $('#wi-leads-search');

			var state = {
				sort: String($table.attr('data-wi-leads-sort') || 'date'),
				dir: String($table.attr('data-wi-leads-dir') || 'desc'),
				filter: String($table.attr('data-wi-leads-filter') || 'all'),
				q: $search.length ? String($search.val() || '') : '',
				utm: [],
				total: parseInt($table.attr('data-wi-leads-total') || '0', 10) || 0,
				loaded: parseInt($table.attr('data-wi-leads-loaded') || '0', 10) || 0,
				limit: parseInt($table.attr('data-wi-leads-limit') || '10', 10) || 10,
				all: false
			};
			$('.wi-console-leads-chip.is-active').each(function () {
				state.utm.push(String($(this).attr('data-wi-utm') || ''));
			});

			var busy = false;
			var pendingReload = false;
			var fillGuard = 0;

			function fmt(n) {
				try {
					return Number(n || 0).toLocaleString();
				} catch (e) {
					return String(n || 0);
				}
			}
			function label(key, fallback) {
				return t[key] || fallback;
			}
			function loadedText() {
				if (!state.total) {
					return label('console_leads_none', 'No registrants match.');
				}
				if (state.loaded >= state.total && state.all) {
					return label('console_leads_all_shown', 'All %s shown').replace('%s', fmt(state.total));
				}
				return label('console_leads_x_of_y', '%1$s of %2$s loaded')
					.replace('%1$s', fmt(state.loaded))
					.replace('%2$s', fmt(state.total));
			}
			function paint() {
				$loadedLabel.text(loadedText());
				if (state.loaded < state.total) {
					$showAll.removeAttr('hidden');
				} else {
					$showAll.attr('hidden', 'hidden');
				}
				$table.attr('data-wi-leads-total', state.total).attr('data-wi-leads-loaded', state.loaded);
				// Den Zustand auch am DOM sichtbar halten (Filter, Sortierung, Richtung): so
				// steht in der Tabelle, was gerade gilt, und ein Reload/Test liest dasselbe.
				$table
					.attr('data-wi-leads-sort', state.sort)
					.attr('data-wi-leads-dir', state.dir)
					.attr('data-wi-leads-filter', state.filter);
				paintSort();
				paintFilter();
				paintChips();
			}
			function paintSort() {
				$table.find('th[data-wi-sort]').each(function () {
					var $th = $(this);
					var key = String($th.attr('data-wi-sort') || '');
					var active = (key === state.sort);
					var arrow = active ? (state.dir === 'asc' ? '\u2191' : '\u2193') : '\u2195';
					$th.toggleClass('is-sorted', active)
						.attr('aria-sort', active ? (state.dir === 'asc' ? 'ascending' : 'descending') : 'none');
					$th.find('.wi-leads-sort-arrow').text(arrow);
					$th.find('a.wi-leads-sort').attr(
						'title',
						active
							? (state.dir === 'asc' ? label('console_leads_sort_desc', 'Sort descending') : label('console_leads_sort_off', 'Remove sorting'))
							: label('console_leads_sort_asc', 'Sort ascending')
					);
				});
			}
			function paintFilter() {
				$('[data-wi-lead-filter]').each(function () {
					var $tile = $(this);
					var on = (String($tile.attr('data-wi-lead-filter') || '') === state.filter);
					$tile.toggleClass('is-active', on).attr('aria-current', on ? 'true' : 'false');
					// Q1 (Tobias 2026-11-08): die Gesamt-Kachel ist eine Flaeche mit drei Zielen, der
					// Rahmen gehoert an die Kachel, nicht an jeden Link darin.
					var $card = $tile.closest('.leadStat');
					if ($card.length) {
						$card.toggleClass('is-active', on && 'bounced' !== String($tile.attr('data-wi-lead-filter') || ''))
							.toggleClass('is-bounced-active', on && 'bounced' === String($tile.attr('data-wi-lead-filter') || ''));
					}
				});
			}
			function paintChips() {
				$('.wi-console-leads-chip').each(function () {
					var $chip = $(this);
					var value = String($chip.attr('data-wi-utm') || '').toLowerCase();
					var on = false;
					for (var i = 0; i < state.utm.length; i++) {
						if (String(state.utm[i]).toLowerCase() === value) {
							on = true;
							break;
						}
					}
					$chip.toggleClass('is-active', on).attr('aria-current', on ? 'true' : 'false');
				});
				if (state.utm.length) {
					$('.wi-console-leads-utm-reset').removeAttr('hidden');
				} else {
					$('.wi-console-leads-utm-reset').attr('hidden', 'hidden');
				}
			}
			function load(mode) {
				if (busy) {
					pendingReload = true;
					return;
				}
				busy = true;
				var previous = state.loaded;
				var offset = (mode === 'more') ? state.loaded : 0;
				var data = {
					action: 'webinarignition_console_leads',
					security: nonce,
					webinar_id: webinarId,
					sort: state.sort,
					dir: state.dir,
					filter: state.filter,
					q: state.q,
					utm: state.utm,
					limit: state.limit,
					offset: offset
				};
				if (mode === 'all') {
					data.all = 1;
				}
				if (mode === 'more') {
					$sentinel.text(label('console_leads_loading', 'Loading...'));
				} else if (mode === 'all') {
					$showAll.text(label('console_leads_loading', 'Loading...'));
				}
				$.ajax({ type: 'post', url: ajaxUrl, data: data, dataType: 'json' })
					.done(function (response) {
						if (!response || !response.success || !response.data) {
							$sentinel.text('');
							$showAll.text(label('console_leads_show_all', 'Show all'));
							return;
						}
						var d = response.data;
						if (mode === 'more') {
							if (parseInt(d.loaded, 10) <= previous) {
								// Nichts dazugekommen: nicht in einer Schleife weiterladen.
								state.total = parseInt(d.total, 10) || state.total;
								state.loaded = parseInt(d.loaded, 10) || previous;
								$sentinel.text('');
								paint();
								return;
							}
							$tbody.append(d.html);
						} else {
							$tbody.html(d.html);
						}
						state.total = parseInt(d.total, 10) || 0;
						state.loaded = parseInt(d.loaded, 10) || 0;
						state.all = !!d.all;
						$sentinel.text('');
						$showAll.text(label('console_leads_show_all', 'Show all'));
						paint();
						if (mode !== 'more') {
							fillGuard = 0;
							// Ein kurzer Bildschirm: nachladen, bis die Seite gefuellt ist.
							if (nearBottom()) {
								load('more');
							}
						} else if (nearBottom() && fillGuard < 5) {
							fillGuard++;
							load('more');
						}
					})
					.fail(function () {
						$sentinel.text('');
						$showAll.text(label('console_leads_show_all', 'Show all'));
					})
					.always(function () {
						busy = false;
						if (pendingReload) {
							pendingReload = false;
							load('reload');
						}
					});
			}
			function nearBottom() {
				if (!state.total || state.loaded >= state.total || state.all) {
					return false;
				}
				if (!$sentinel.length) {
					return false;
				}
				var rect = $sentinel[0].getBoundingClientRect();
				var vh = window.innerHeight || document.documentElement.clientHeight || 0;
				return rect.top <= vh + 200;
			}
			function onScroll() {
				if (busy || !nearBottom()) {
					return;
				}
				load('more');
			}
			$(window).on('scroll.wiConsoleLeads', onScroll);
			$(window).on('resize.wiConsoleLeads', function () {
				if (!busy && nearBottom()) {
					load('more');
				}
			});

			// Filter: die drei Kacheln. "Leads gesamt" ist der Reset (Filter, Suche, Chips).
			$(document).on('click.wiConsoleLeads', '[data-wi-lead-filter]', function (event) {
				event.preventDefault();
				var next = String($(this).attr('data-wi-lead-filter') || '');
				if (next === 'all') {
					state.filter = 'all';
					state.q = '';
					state.utm = [];
					$search.val('');
				} else {
					state.filter = (state.filter === next) ? 'all' : next;
				}
				load('reload');
				return false;
			});

			// Sortierung: aufsteigend, absteigend, aus (zurueck auf "neueste zuerst").
			$(document).on('click.wiConsoleLeads', 'th[data-wi-sort] a.wi-leads-sort', function (event) {
				event.preventDefault();
				var key = String($(this).closest('th').attr('data-wi-sort') || '');
				if (state.sort !== key) {
					state.sort = key;
					state.dir = 'asc';
				} else if (state.dir === 'asc') {
					state.dir = 'desc';
				} else {
					state.sort = 'date';
					state.dir = 'desc';
				}
				load('reload');
				return false;
			});

			// UTM-Chips: einzeln an/aus, mehrere muessen alle zutreffen.
			$(document).on('click.wiConsoleLeads', '.wi-console-leads-chip', function (event) {
				event.preventDefault();
				var value = String($(this).attr('data-wi-utm') || '');
				var lower = value.toLowerCase();
				var next = [];
				var found = false;
				for (var i = 0; i < state.utm.length; i++) {
					if (String(state.utm[i]).toLowerCase() === lower) {
						found = true;
					} else {
						next.push(state.utm[i]);
					}
				}
				if (!found) {
					next.push(value);
				}
				state.utm = next;
				load('reload');
				return false;
			});
			$(document).on('click.wiConsoleLeads', '.wi-console-leads-utm-reset', function (event) {
				event.preventDefault();
				state.utm = [];
				load('reload');
				return false;
			});

			// Freitextsuche: kurz warten, dann serverseitig suchen (wirkt mit den Filtern).
			var searchTimer = null;
			$search.on('input', function () {
				var value = String($(this).val() || '');
				if (searchTimer) {
					clearTimeout(searchTimer);
				}
				searchTimer = setTimeout(function () {
					state.q = value;
					load('reload');
				}, 350);
			});

			// "alle anzeigen": den Rest holen, damit Strg+F die ganze Liste findet.
			$showAll.on('click', function (event) {
				event.preventDefault();
				load('all');
				return false;
			});

			// Aus der Fragen-Liste heraus auf eine E-Mail klicken: Liste auf diese Adresse.
			window.wiConsoleFilterLeads = function (query) {
				state.q = String(query || '');
				state.filter = 'all';
				$search.val(state.q);
				load('reload');
			};
			// Wird beim Wechsel auf den Registranten-Reiter gerufen: erst dann hat die
			// Liste eine Hoehe, an der sich "unten" ueberhaupt messen laesst.
			window.wiConsoleLeadsVisible = function () {
				paint();
				if (!busy && nearBottom()) {
					load('more');
				}
			};

			paint();
			window.setTimeout(function () {
				if (typeof window.wiConsoleLeadsVisible === 'function') {
					window.wiConsoleLeadsVisible();
				}
			}, 400);
		}
		wiConsoleInitLeadsTable();
		// Panel "Add registrants" mit drei Reitern (von Hand, CSV-Text, CSV-Datei). Der zuletzt
		// gewaehlte Reiter steht im sessionStorage, damit ein Reload nach dem Import nicht wieder
		// auf Reiter 1 springt. Solange das Panel offen ist, traegt der Knopf die Klasse
		// wi-add-open und ist damit rot gefuellt.
		function wiConsoleAddPanel() {
			return $('.importCSVArea').not('.orderCodeArea').first();
		}
		function wiConsoleAddStorage(key, value) {
			try {
				if (undefined === value) {
					return window.sessionStorage.getItem(key);
				}
				window.sessionStorage.setItem(key, value);
			} catch (e) {}
			return null;
		}
		function wiConsoleAddTabNames() {
			var names = [];
			wiConsoleAddPanel().find('.wi-add-tab').each(function () {
				names.push(String($(this).attr('data-tab') || ''));
			});
			return names;
		}
		function wiConsoleAddActivateTab(tab) {
			var names = wiConsoleAddTabNames();
			if (!names.length) {
				return '';
			}
			tab = String(tab || '');
			if (names.indexOf(tab) === -1) {
				tab = names[0];
			}
			var $panel = wiConsoleAddPanel();
			$panel.find('.wi-add-tab').each(function () {
				var mine = String($(this).attr('data-tab') || '');
				var on = mine === tab;
				$(this).toggleClass('wi-add-tab--active', on).attr('aria-pressed', on ? 'true' : 'false');
			});
			$panel.find('[data-wi-tab-panel]').each(function () {
				var mine = String($(this).attr('data-wi-tab-panel') || '');
				$(this).toggleClass('is-active', mine === tab);
			});
			wiConsoleAddStorage('wiAddRegistrantsTab', tab);
			if ('manual' === tab && typeof wiConsoleLeadAddAfterTabOpen === 'function') {
				wiConsoleLeadAddAfterTabOpen();
			}
			if ('file' === tab && typeof wiConsoleCsvFileSync === 'function') {
				wiConsoleCsvFileSync();
			}
			return tab;
		}
		function wiConsoleAddOpenPanel(open) {
			var $panel = wiConsoleAddPanel();
			var $btn = $('#importLeads');
			$('.orderCodeArea').hide();
			if (open) {
				$panel.show();
				$btn.addClass('wi-add-open');
				wiConsoleAddActivateTab(wiConsoleAddStorage('wiAddRegistrantsTab') || wiConsoleAddTabNames()[0] || '');
			} else {
				$panel.hide();
				$btn.removeClass('wi-add-open');
			}
		}
		$(document).off('click.wiImportLeads').on('click.wiImportLeads', '#importLeads', function (event) {
			event.preventDefault();
			// Der Knopf ist der Zustand (nicht die Sichtbarkeit des Panels): so bleibt
			// Aufklappen/Zuklappen auch dann richtig, wenn das Panel noch nicht gemessen ist.
			wiConsoleAddOpenPanel(!$(this).hasClass('wi-add-open'));
			return false;
		});
		$(document).off('click.wiAddTab').on('click.wiAddTab', '.wi-add-tab', function (event) {
			event.preventDefault();
			wiConsoleAddActivateTab(String($(this).attr('data-tab') || ''));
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
			$('#importLeads').removeClass('wi-add-open');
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
			var reportTranslations = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
			var html = '<h2 class="wi-csv-import-report__title">CSV import summary</h2>';
			html += '<p>Imported <strong>' + imported + '</strong> of <strong>' + total + '</strong> data row(s).</p>';
			// Der Host hat die Bestätigungsmail abgewählt: einmal deutlich sagen, sonst wirkt der
			// Import wie mit Mail.
			if (stats.mail_disabled) {
				html += '<p>' + $('<div>').text(String(reportTranslations.import_mail_disabled || 'No confirmation email was sent (checkbox off).')).html() + '</p>';
			}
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
				alert((window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.csv_paste_first) || 'Please paste CSV data first.');
				return false;
			}
			var $console = $('#webinarignition_console');
			var $csvPanel = $('[data-wi-tab-panel="csv"]').first();
			var $importTz = $csvPanel.find('#wi-import-tz');
			var $importSendMail = $csvPanel.find('.wi-import-sendmail');
			var payload = {
				action: 'webinarignition_import_csv_leads',
				id: $console.data('webinar-id') || window.webinarId,
				csv: csv,
				security: $console.data('ajax-nonce') || (window.wiRegJS && window.wiRegJS.ajax_nonce),
			};
			// Zeitzone und Bestätigungsmail nur mitschicken, wenn die Felder da sind (Live-Konsole).
			if ($importTz.length) {
				payload.timezone = String($importTz.val() || '');
			}
			if ($importSendMail.length) {
				payload.send_mail = $importSendMail.is(':checked') ? 1 : 0;
			}
			$.post($console.data('ajax-url') || window.ajaxurl, payload).done(function (response) {
				if (response && response.success && response.data) {
					wiConsoleShowCsvImportReport(response.data, function () {
						location.reload();
					});
				} else {
					location.reload();
				}
			}).fail(function () {
				alert((window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.csv_import_failed) || 'Import failed. Please try again or check the CSV format.');
			});
			return false;
		});
		// Zeitzone nachtragen (nur Live): die Auswahlliste steht einmal als #wi-lead-tz-options
		// auf der Seite, jedes Select klont daraus. Fehlt die Liste (Evergreen oder fehlende
		// Berechtigung), passiert nichts, das Element wird dann auch nicht gerendert.
		function wiConsoleLeadTzOptionsHtml() {
			var tpl = document.getElementById('wi-lead-tz-options');
			return tpl ? String(tpl.innerHTML || '') : '';
		}
		// "Change timezone" in der Teilnehmerkarte ist entfernt (Tobias 2026-10-30): der Link
		// tat nichts und wird nicht gebraucht. Die Zone bleibt sichtbar, inklusive "(detected)".
		// Der AJAX-Endpunkt wi_console_lead_timezone_save bleibt fuer spaeter liegen, die
		// Oberflaeche dafuer ist weg.
		// Registranten manuell anlegen (nur Live): Zeilen anlegen und entfernen, die Zeitzonenliste
		// aus dem Template #wi-lead-tz-options klonen. Vorbelegung ist die Ereignis-Zeitzone
		// (data-event-tz am Bereich), die erste Option bleibt "Event timezone" mit leerem Wert.
		function wiConsoleLeadAddTranslations() {
			return (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) ? window.WEBINARIGNITION.translations : {};
		}
		function wiConsoleLeadAddTzSelect($select, fallbackTz) {
			var translations = wiConsoleLeadAddTranslations();
			// Eine gerade gebaute Zeile haengt noch nicht im DOM, dann findet closest() den
			// Bereich nicht. Deshalb reicht der Aufrufer die Ereignis-Zeitzone mit.
			var $scope = $select.closest('[data-event-tz]');
			var eventTz = $scope.length ? String($scope.attr('data-event-tz') || '') : String(fallbackTz || '');
			var html = '<option value="">' + $('<div>').text(String(translations.lead_add_event_tz || 'Event timezone')).html() + '</option>';
			var tpl = document.getElementById('wi-lead-tz-options');
			if (tpl) {
				html += String(tpl.innerHTML || '');
			}
			$select.html(html);
			if (eventTz) {
				$select.val(eventTz);
			}
			wiConsoleLeadTzEnhance($select);
		}
		// Suchfeld ueber die Zeitzonen-Auswahl legen (dasselbe Bauteil wie im Dashboard,
		// assets/wi-tz-search.js). Ohne das Bauteil bleibt eine normale Auswahlliste stehen.
		function wiConsoleLeadTzEnhance($select) {
			if (!$select || !$select.length || !window.WiTzSearch) {
				return;
			}
			if ($select.data('wiTzSearch')) {
				window.WiTzSearch.rebuild($select);
				return;
			}
			var translations = wiConsoleLeadAddTranslations();
			window.WiTzSearch.attach($select, {
				ariaLabel: String(translations.lead_tz_search || 'Search timezone'),
				placeholder: String(translations.lead_tz_search || 'Search timezone')
			});
		}
		// Ein Kontakt-Kasten: Zeile 1 Name/Mail/Telefon/Zeitzone, Zeile 2 die Zusatzfelder der
		// Kampagne. Die Zusatzfelder kommen aus #wi-lead-add-extra-fields (in lead.php aus
		// ar_fields_order gebaut), damit PHP und JS nie auseinanderlaufen.
		function wiConsoleLeadAddCloneExtraFields($line) {
			var tpl = document.getElementById('wi-lead-add-extra-fields');
			if (!tpl) {
				return;
			}
			var $row = $line.find('.wi-lead-add-extra-row').first();
			if (!$row.length || $row.children().length) {
				return;
			}
			$row.html(String(tpl.innerHTML || ''));
		}
		function wiConsoleLeadAddLine() {
			var translations = wiConsoleLeadAddTranslations();
			var $first = $('.wi-lead-add-line').first();
			function placeholder(selector, fallback) {
				var value = $first.length ? String($first.find(selector).attr('placeholder') || '') : '';
				return value || fallback;
			}
			var removeText = $first.length ? String($first.find('.wi-lead-add-remove').text() || '') : '';
			var $line = $('<div class="wi-lead-add-line"></div>');
			var $main = $('<div class="wi-lead-add-main"></div>');
			var nameText = placeholder('.wi-lead-add-name', 'Name');
			var emailText = placeholder('.wi-lead-add-email', 'Email');
			var phoneText = placeholder('.wi-lead-add-phone', 'Phone');
			var tzText = String(translations.lead_add_timezone || 'Timezone');
			$main.append($('<input type="text" class="wi-lead-add-name">').attr('placeholder', nameText).attr('aria-label', nameText));
			$main.append($('<input type="email" class="wi-lead-add-email">').attr('placeholder', emailText).attr('aria-label', emailText));
			$main.append($('<input type="tel" class="wi-lead-add-phone">').attr('placeholder', phoneText).attr('aria-label', phoneText));
			var $tz = $('<select class="wi-lead-add-tz"></select>').attr('aria-label', tzText);
			$main.append($tz);
			var $tzScope = $('.wi-lead-add-area').first();
			wiConsoleLeadAddTzSelect($tz, $tzScope.length ? String($tzScope.attr('data-event-tz') || '') : '');
			$main.append($('<a href="#" class="wi-lead-add-remove"></a>').text(removeText || String(translations.lead_add_remove || 'Remove')));
			$line.append($main);
			$line.append($('<div class="wi-lead-add-extra-row"></div>'));
			wiConsoleLeadAddCloneExtraFields($line);
			return $line;
		}
		function wiConsoleLeadAddSkipReason(reason) {
			var translations = wiConsoleLeadAddTranslations();
			var map = {
				exists: translations.lead_add_skip_exists || 'already registered',
				invalid_timezone: translations.lead_add_skip_tz || 'invalid timezone',
				invalid_email: translations.lead_add_skip_email || 'invalid email',
				missing_name: translations.lead_add_skip_name || 'name missing',
				no_timezone_column: translations.lead_add_skip_no_tz_column || 'the database does not have the timezone column yet',
				insert_failed: translations.lead_add_skip_failed || 'could not be saved'
			};
			return map[reason] || String(reason || '');
		}
		$('.wi-lead-add-tz, #wi-import-tz').each(function () {
			if (!$(this).find('option').length) {
				wiConsoleLeadAddTzSelect($(this));
			} else {
				wiConsoleLeadTzEnhance($(this));
			}
		});
		// Zusatzfelder ein-/ausblenden. Der Schalter sitzt oben im Reiter "By hand"; der Zustand
		// bleibt im sessionStorage, damit er beim naechsten Oeffnen nicht wieder zuklappt.
		function wiConsoleLeadAddApplyExtra(show) {
			var $area = $('.wi-lead-add-area').first();
			if (!$area.length) {
				return;
			}
			var translations = wiConsoleLeadAddTranslations();
			$area.toggleClass('wi-lead-add-extra', !!show);
			var $toggle = $area.find('.wi-lead-add-extra-toggle');
			$toggle.attr('aria-expanded', show ? 'true' : 'false');
			$toggle.find('.wi-lead-add-extra-sign').text(show ? '\u2212' : '+');
			$toggle.find('.wi-lead-add-extra-text').text(show
				? String(translations.lead_add_extra_hide || 'Hide the other fields of this campaign')
				: String(translations.lead_add_extra_show || 'Show the other fields of this campaign'));
			wiConsoleAddStorage('wiAddExtraFields', show ? '1' : '0');
		}
		$(document).off('click.wiLeadAddExtra').on('click.wiLeadAddExtra', '.wi-lead-add-extra-toggle', function (event) {
			event.preventDefault();
			wiConsoleLeadAddApplyExtra(!$('.wi-lead-add-area').first().hasClass('wi-lead-add-extra'));
			return false;
		});
		// Nach dem Oeffnen des Reiters: mindestens eine Zeile, Zeitzonen-Suchfeld neu aufsetzen
		// (im versteckten Panel kann das Bauteil seine Position nicht berechnen).
		function wiConsoleLeadAddAfterTabOpen() {
			var $area = $('.wi-lead-add-area').first();
			if (!$area.length) {
				return;
			}
			if (!$area.find('.wi-lead-add-list .wi-lead-add-line').length) {
				$area.find('.wi-lead-add-list').append(wiConsoleLeadAddLine());
			}
			$area.find('.wi-lead-add-tz').each(function () {
				if (!$(this).find('option').length) {
					wiConsoleLeadAddTzSelect($(this));
				} else {
					wiConsoleLeadTzEnhance($(this));
				}
			});
			wiConsoleLeadAddSyncRowLimit();
		}
		// Serverseitig sind 50 Zeilen je Aufruf erlaubt (inc/callback.php); hier haengt sich
		// keine Zeile nach, wenn die Grenze erreicht ist.
		var wiConsoleLeadAddMaxRows = 50;
		function wiConsoleLeadAddRowCount() {
			return $('.wi-lead-add-list .wi-lead-add-line').length;
		}
		// Die naechste Zeile entsteht, sobald in der letzten Zeile ein NAME steht. Das Telefon
		// ist optional und darf das Nachwachsen nicht blockieren: die meisten Gaeste tragen
		// keine Nummer ein (gemessen 2026-10-30, Tobias).
		function wiConsoleLeadAddLineFilled($line) {
			if (!$line || !$line.length) {
				return false;
			}
			var name = String($line.find('.wi-lead-add-name').val() || '').trim();
			return !!name;
		}
		function wiConsoleLeadAddSyncRowLimit() {
			var translations = wiConsoleLeadAddTranslations();
			var atLimit = wiConsoleLeadAddRowCount() >= wiConsoleLeadAddMaxRows;
			var $hint = $('.wi-lead-add-limit');
			if (atLimit) {
				$hint.text(String(translations.lead_add_row_limit || 'Up to 50 rows at a time. Add these first, then the next ones.')).show();
			} else {
				$hint.text('').hide();
			}
		}
		// Kein Knopf mehr: sobald in der letzten Zeile ein Name steht, kommt eine leere Zeile
		// dazu. E-Mail und Telefon sind optional und blockieren das Nachwachsen nicht.
		function wiConsoleLeadAddGrow() {
			if (wiConsoleLeadAddRowCount() >= wiConsoleLeadAddMaxRows) {
				wiConsoleLeadAddSyncRowLimit();
				return;
			}
			var $last = $('.wi-lead-add-list .wi-lead-add-line').last();
			if (!wiConsoleLeadAddLineFilled($last)) {
				return;
			}
			$('.wi-lead-add-list').append(wiConsoleLeadAddLine());
			wiConsoleLeadAddSyncRowLimit();
		}
		$(document)
			.off('input.wiLeadAddGrow change.wiLeadAddGrow', '.wi-lead-add-main input, .wi-lead-add-main select')
			.on('input.wiLeadAddGrow change.wiLeadAddGrow', '.wi-lead-add-main input, .wi-lead-add-main select', function () {
				wiConsoleLeadAddGrow();
			});
		$(document).off('click.wiLeadAddRemove').on('click.wiLeadAddRemove', '.wi-lead-add-remove', function (event) {
			event.preventDefault();
			var $list = $('.wi-lead-add-list');
			var $line = $(this).closest('.wi-lead-add-line');
			$line.remove();
			if (!$list.find('.wi-lead-add-line').length) {
				$list.append(wiConsoleLeadAddLine());
			}
			wiConsoleLeadAddSyncRowLimit();
			return false;
		});
		$(document).off('click.wiLeadAddSubmit').on('click.wiLeadAddSubmit', '.wi-lead-add-submit', function (event) {
			event.preventDefault();
			var translations = wiConsoleLeadAddTranslations();
			var $area = $('.wi-lead-add-area').first();
			var $status = $area.find('.wi-lead-add-status');
			var $btn = $(this);
			var rows = [];
			$area.find('.wi-lead-add-list .wi-lead-add-line').each(function () {
				var $line = $(this);
				var name = String($line.find('.wi-lead-add-name').val() || '').trim();
				var email = String($line.find('.wi-lead-add-email').val() || '').trim();
				var phone = String($line.find('.wi-lead-add-phone').val() || '').trim();
				var timezone = String($line.find('.wi-lead-add-tz').val() || '');
				// Zusatzfelder dieser Zeile: nur die Slugs, die auch im Kasten stehen.
				var extra = {};
				var extraCount = 0;
				$line.find('[data-extra-slug]').each(function () {
					var slug = String($(this).attr('data-extra-slug') || '');
					if (!slug) {
						return;
					}
					var value = String($(this).val() || '').trim();
					if (!value) {
						return;
					}
					extra[slug] = value;
					extraCount++;
				});
				if (!name && !email && !phone && !extraCount) {
					return;
				}
				var row = { name: name, email: email, phone: phone, timezone: timezone };
				if (extraCount) {
					row.extra = extra;
				}
				rows.push(row);
			});
			if (!rows.length) {
				$status.text(String(translations.lead_add_need_row || 'Add at least one row with a name and an email address.'));
				return false;
			}
			// Die E-Mail ist Pflicht (Tobias 2026-10-30): sie ist die Identitaet des Leads. Eine
			// Zeile mit Namen aber ohne Adresse wird hier sichtbar markiert, statt still als
			// "invalid_email" zurueckzukommen.
			var missingMail = false;
			$area.find('.wi-lead-add-list .wi-lead-add-line').each(function () {
				var $line = $(this);
				var hasName = !!String($line.find('.wi-lead-add-name').val() || '').trim();
				var hasMail = !!String($line.find('.wi-lead-add-email').val() || '').trim();
				$line.find('.wi-lead-add-email').toggleClass('wi-lead-add-email-missing', hasName && !hasMail);
				if (hasName && !hasMail) {
					missingMail = true;
				}
			});
			if (missingMail) {
				$status.text(String(translations.lead_add_mail_required || 'Every row needs an email address.'));
				return false;
			}
			$btn.prop('disabled', true);
			$status.text(String(translations.lead_add_sending || 'Adding...'));
			$.post($console.data('ajax-url') || window.ajaxurl, {
				action: 'wi_console_lead_add',
				webinar_id: $console.data('webinar-id') || window.webinarId,
				send_mail: $area.find('.wi-lead-add-sendmail').is(':checked') ? 1 : 0,
				rows: JSON.stringify(rows),
				security: $console.data('ajax-nonce') || (window.wiRegJS && window.wiRegJS.ajax_nonce),
			}).done(function (response) {
				var data = (response && response.success && response.data) ? response.data : null;
				if (!data) {
					$status.text(String(translations.lead_add_failed || 'The registrants could not be added. Please try again.'));
					return;
				}
				var added = data.added || [];
				var skipped = data.skipped || [];
				var parts = [];
				parts.push(String(translations.lead_add_added || '%d added').replace('%d', String(added.length)));
				if (skipped.length) {
					var lines = [];
					skipped.forEach(function (row) {
						lines.push(String(row.email || '') + ' (' + wiConsoleLeadAddSkipReason(String(row.reason || '')) + ')');
					});
					parts.push(String(translations.lead_add_skipped || '%d skipped:').replace('%d', String(skipped.length)));
					parts.push(lines.join(', '));
				}
				$status.text(parts.join(' '));
				if (added.length) {
					window.setTimeout(function () {
						location.reload();
					}, 1200);
				}
			}).fail(function (xhr) {
				var message = String(translations.lead_add_failed || 'The registrants could not be added. Please try again.');
				if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
					message = String(xhr.responseJSON.data.message);
				}
				$status.text(message);
			}).always(function () {
				$btn.prop('disabled', false);
			});
			return false;
		});
		// ── Reiter "CSV file": Schritt 2 und 3 ────────────────────────────────────────
		// Schritt 2 ("Read and map") erscheint erst, wenn eine Datei gewaehlt ist, und sendet das
		// bestehende Formular #csv-upload-form ab. Den Rest macht das vorhandene JS
		// (assets/webinarignition-admin-dashboard.js:701-1050), das daraus die Mapping-Tabelle
		// mit #confirm-mapping baut. Der Knopf im Fuss (#wi-csv-import-btn) bleibt gesperrt, bis
		// diese Tabelle wirklich im DOM steht, und loest dann #confirm-mapping aus.
		function wiConsoleCsvFilePanel() {
			return $('[data-wi-tab-panel="file"]').first();
		}
		function wiConsoleCsvHasFile() {
			var input = document.querySelector('[data-wi-tab-panel="file"] input[type="file"]');
			return !!(input && input.files && input.files.length);
		}
		function wiConsoleCsvMappingReady() {
			var box = document.getElementById('mapping-container');
			return !!(box && box.querySelector('#confirm-mapping'));
		}
		function wiConsoleCsvFileSync() {
			var $filePanel = wiConsoleCsvFilePanel();
			if (!$filePanel.length) {
				return;
			}
			var hasFile = wiConsoleCsvHasFile();
			// Schritt 2 zeigt ohne Datei den ruhigen Text, mit Datei den Knopf. Eine leere
			// Nummer "2" soll nicht dastehen (gesehen 2026-10-30).
			$filePanel.find('#wi-csv-readmap').toggle(hasFile).attr('aria-disabled', hasFile ? 'false' : 'true');
			$filePanel.find('.wi-add-step-hint').toggle(!hasFile);
			var ready = wiConsoleCsvMappingReady();
			var $import = $filePanel.find('#wi-csv-import-btn');
			$import.toggleClass('wi-btn-locked', !ready).attr('aria-disabled', ready ? 'false' : 'true');
		}
		$(document).off('change.wiCsvFile').on('change.wiCsvFile', '[data-wi-tab-panel="file"] input[type="file"]', function () {
			wiConsoleCsvFileSync();
		});
		$(document).off('click.wiCsvReadmap').on('click.wiCsvReadmap', '#wi-csv-readmap', function (event) {
			event.preventDefault();
			if (!wiConsoleCsvHasFile()) {
				return false;
			}
			var form = document.getElementById('csv-upload-form');
			if (!form) {
				return false;
			}
			var submitBtn = form.querySelector('input[type="submit"]');
			if (form.requestSubmit && submitBtn) {
				form.requestSubmit(submitBtn);
			} else {
				$(form).trigger('submit');
			}
			return false;
		});
		// Dateiname im Reiter "CSV file" selbst schreiben: der Browser beschriftet sein Feld in
		// seiner Sprache, der Text daneben kommt von uns (Tobias 2026-10-30).
		$(document).off('change.wiCsvFileLabel').on('change.wiCsvFileLabel', '#csv-upload-form .wi-file-native', function () {
			var $name = $(this).closest('.wi-file-pick').find('.wi-file-name');
			var files = this.files || [];
			var empty = String($name.attr('data-empty') || 'No file chosen');
			$name.text(files.length && files[0] && files[0].name ? files[0].name : empty);
		});
		$(document).off('change.wiCsvSendmail').on('change.wiCsvSendmail', '#wi-csv-sendmail-check', function () {
			$('#wi-csv-sendmail').val($(this).is(':checked') ? '1' : '0');
		});
		$(document).off('click.wiCsvImport').on('click.wiCsvImport', '#wi-csv-import-btn', function (event) {
			event.preventDefault();
			if (!wiConsoleCsvMappingReady()) {
				return false;
			}
			var $check = wiConsoleCsvFilePanel().find('.wi-import-sendmail').first();
			$('#wi-csv-sendmail').val($check.length && $check.is(':checked') ? '1' : '0');
			$('#mapping-container #confirm-mapping').trigger('click');
			return false;
		});
		(function wiConsoleCsvWatchMapping() {
			var box = document.getElementById('mapping-container');
			if (!box || !window.MutationObserver) {
				return;
			}
			var observer = new window.MutationObserver(function () {
				wiConsoleCsvFileSync();
			});
			observer.observe(box, { childList: true, subtree: true });
		})();
		wiConsoleLeadAddApplyExtra('1' === wiConsoleAddStorage('wiAddExtraFields'));
		wiConsoleCsvFileSync();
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
