<?php
/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wi_is_evergreen_webinar = function_exists( 'webinarignition_is_auto' )
	? webinarignition_is_auto( $webinar_data )
	: ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) );
$webinar_type = $wi_is_evergreen_webinar ? 'evergreen' : 'live';

$wi_is_live_webinar_url        = ! $wi_is_evergreen_webinar && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active();
$wi_is_preview                  = WebinarignitionManager::webinarignition_url_is_preview_page();
$wi_can_live_host_cta_controls = current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' );
$wi_show_admin_bar_in_preview  = $wi_is_preview && $wi_can_live_host_cta_controls;
$wi_show_evergreen_host_header_tools = $wi_is_evergreen_webinar
	&& $wi_can_live_host_cta_controls
	&& function_exists( 'wi_request_live_webinar_query_flags_active' )
	&& wi_request_live_webinar_query_flags_active();

// Live-room auto-close presence (B2 R2): while an admin/host keeps the room open (host
// console or this admin room preview), it must not auto-close after its planned end — on
// every install. Independent of the staging-only interactive prompter gate; enqueued only
// for logged-in users with live-console access (never for participants/visitors/editors).
if ( function_exists( 'wi_admin_presence_maybe_enqueue' ) ) {
	wi_admin_presence_maybe_enqueue( $webinar_data );
}

// Campaign type wins over URL flags: hide WP admin bar for guests in live + evergreen rooms.
if ( ! $wi_show_admin_bar_in_preview ) {
	add_filter( 'show_admin_bar', '__return_false' );
}

$is_cta_aside   = false;
$is_cta_overlay = false;
$is_cta_timed   = false;

$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );
if ( ! empty( $webinar_cta_by_position ) ) {
	if ( ! empty( $webinar_cta_by_position['is_time'] ) ) {
		$is_cta_timed = true;
	}
	if ( ! empty( $webinar_cta_by_position['outer'] ) ) {
		$is_cta_aside = true;
	}
	if ( ! empty( $webinar_cta_by_position['overlay'] ) ) {
		$is_cta_overlay = true;
	}
}

$webinarId     = $webinar_data->id;
$webinar_aside = array();

$default_webinar_tabs_settings = array();
$webinar_tabs_settings         = isset( $webinar_data->webinar_tabs ) ? $webinar_data->webinar_tabs : $default_webinar_tabs_settings;
$has_qa_tab_in_settings        = false;
$has_giveaway_tab_in_settings  = false;
foreach ( $webinar_tabs_settings as $i => $webinar_tabs_setting ) {
	$show                 = true;
	$webinar_tabs_setting = (array) $webinar_tabs_setting;

	if ( ! empty( $webinar_tabs_setting['type'] ) && 'qa_tab' === $webinar_tabs_setting['type'] ) {
		$show = true;
	}

	if ( ! empty( $webinar_tabs_setting['type'] ) && 'giveaway_tab' === $webinar_tabs_setting['type'] ) {
		if ( ! wi_webinar_giveaway_is_visible( $webinar_data ) ) {
			$show = false;
		} else {
			$has_giveaway_tab_in_settings = true;
		}
	}

	if ( $show ) {
		$tab_name    = ! empty( $webinar_tabs_setting['name'] ) ? $webinar_tabs_setting['name'] : '';
		$tab_content = ! empty( $webinar_tabs_setting['content'] ) ? $webinar_tabs_setting['content'] : '';
		$is_qa_tab   = ! empty( $webinar_tabs_setting['type'] ) && 'qa_tab' === $webinar_tabs_setting['type'];

		$tab_id = 'tab-' . sha1( $i . $tab_content );

		if ( $is_qa_tab && 'hide' !== trim( $webinar_data->webinar_qa ) ) {
			$has_qa_tab_in_settings = true;
			$wi_tab_render          = webinarignition_get_webinar_qa( $webinar_data, false );
		} else {
			$wi_tab_render = do_shortcode( wpautop( $tab_content ) );
			if ( function_exists( 'webinarignition_cta_replace_placeholders' ) ) {
				$wi_merge_lead = function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null;
				if ( ! is_object( $wi_merge_lead ) && isset( $leadinfo ) && is_object( $leadinfo ) ) {
					$wi_merge_lead = $leadinfo;
				} elseif ( ! is_object( $wi_merge_lead ) && isset( $lead ) && is_object( $lead ) ) {
					$wi_merge_lead = $lead;
				}
				$wi_cta_meta = array();
				if ( is_object( $wi_merge_lead ) && function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
					$wi_cta_meta = wi_cta_load_lead_regform_meta( $wi_merge_lead, $webinar_data );
				}
				$wi_tab_render = webinarignition_cta_replace_placeholders( $wi_tab_render, $webinar_data, $wi_merge_lead, $wi_cta_meta, true );
			}
		}
		$tab_row = array(
			'title'   => $tab_name,
			'content' => $wi_tab_render,
		);
		// Mark built-in Q&A sidebar tab for live admin CTA bar (show/hide) + 100ms default-off.
		if ( $is_qa_tab && 'hide' !== trim( $webinar_data->webinar_qa ) ) {
			$tab_row['wi_tab_role'] = 'wi_live_qa_chat';
		}

		$webinar_aside[ $tab_id ] = $tab_row;
	}
}//end foreach

// if ( ! count( $webinar_aside ) ) {
	if ( ! $has_qa_tab_in_settings && 'hide' !== trim($webinar_data->webinar_qa) ) {
		$tab_content = webinarignition_get_webinar_qa( $webinar_data, false );
		$tab_name    = ! empty( $webinar_data->webinar_qa_section_title ) ? $webinar_data->webinar_qa_section_title : __( 'Q&A', 'webinar-ignition' );
		$tab_id      = 'tab-' . sha1( 'qa' . $tab_content );

		$webinar_aside[ $tab_id ] = array(
			'title'        => $tab_name,
			'content'      => $tab_content,
			'wi_tab_role'  => 'wi_live_qa_chat',
		);
	}

	if ( wi_webinar_giveaway_is_visible( $webinar_data ) && ! $has_giveaway_tab_in_settings ) {
		$tab_content = webinarignition_get_webinar_giveaway_compact( $webinar_data );
		$tab_name    = ! empty( $webinar_data->webinar_giveaway_title ) ? $webinar_data->webinar_giveaway_title : __( 'Giveaway', 'webinar-ignition' );
		$tab_id      = 'tab-' . sha1( 'giveaway' . $tab_content );

		$webinar_aside[ $tab_id ] = array(
			'title'   => $tab_name,
			'content' => $tab_content,
		);
	}
// }//end if

if (
    ( 'live' === $webinar_type && count( $webinar_aside ) > 0 ) || 
    ( isset( $webinar_data->live_webinar_ctas_position_radios ) && $webinar_data->live_webinar_ctas_position_radios == 'outer' )
) {
	$is_cta_aside = true;
}
elseif('live' ===  $webinar_type ){
	$is_cta_aside = true;
}

if ( $is_cta_aside && ! empty( $webinar_cta_by_position['outer'] ) ) {
	ob_start();
	include WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/webinar-cta.php';
	$cta_content = ob_get_clean();
	$tab_id      = 'tab-cta-sidebar';
	$cta_title   = __( 'Click Here', 'webinar-ignition' );

	if ( ! empty( $webinar_cta_by_position['outer'][0]['auto_action_title'] ) ) {
		$cta_title = $webinar_cta_by_position['outer'][0]['auto_action_title'];
	} elseif ( ! empty( $webinar_data->air_tab_copy ) ) {
		$cta_title = $webinar_data->air_tab_copy;
	}

	$webinar_aside_tmp = $webinar_aside;
	$webinar_aside     = array();

	if ( ! $is_cta_timed ) {
		$webinar_aside[ $tab_id ] = array(
			'title'   => $cta_title,
			'content' => $cta_content,
		);
	}

	$webinar_aside = array_merge( $webinar_aside, $webinar_aside_tmp );
}

$webinar_modern_background_color = ! empty( $webinar_data->webinar_modern_background_color ) ? $webinar_data->webinar_modern_background_color : '#ced4da';
$webinar_modern_text_color       = webinarignition_get_text_color_from_bg_color( $webinar_modern_background_color );
$webinar_live_bgcolor            = empty( $webinar_data->webinar_live_bgcolor ) ? '#000' : $webinar_data->webinar_live_bgcolor;
$lp_metashare_title              = isset( $webinar_data->lp_metashare_title ) ? $webinar_data->lp_metashare_title : '';
$lp_metashare_desc               = isset( $webinar_data->lp_metashare_desc ) ? $webinar_data->lp_metashare_desc : '';
?><!DOCTYPE html>
<html <?php echo WebinarignitionManager::webinarignition_get_chrome_language_attributes(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes the tag itself. ?>>
<head>
	<meta charset="utf-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<title>
		<?php
		if ( empty( $webinar_data->meta_site_title_webinar ) ) {
			webinarignition_display( ! empty( $lp_metashare_title ) ? $lp_metashare_title : ( ! empty( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : '' ), __( 'Webinar', 'webinar-ignition' ) );
		} else {
			echo esc_html( $webinar_data->meta_site_title_webinar );
		}
		?>
	</title>

	<meta name="description" content="
	<?php
	if ( empty( $webinar_data->meta_desc_webinar ) ) {
		webinarignition_display( $lp_metashare_desc, _x( 'Join us live. Register in a minute and get your personal link.', 'user_journey', 'webinar-ignition' ) );
	} else {
		echo esc_html( $webinar_data->meta_desc_webinar );
	}
	?>
	">

	<?php if ( ! empty( $webinar_data->ty_share_image ) ) : ?>
		<meta property="og:image" content="<?php webinarignition_display( $webinar_data->ty_share_image, '' ); ?>"/>
	<?php endif ?>

	<?php wp_head(); ?>

	<style>
		html {
			font-size: 16px !important;
		}
		/* Keep the standalone webinar room inside the viewport; theme/footer chrome must not overlay the player. */
		html,
		body#webinarignition.webinar_page {
			height: 100%;
			min-height: 100%;
			margin: 0 !important;
			padding: 0 !important;
			overflow: hidden;
			/* #A1041 — Room chrome stays WI gray; never FSE base/background white/cream. */
			--wi-room-chrome-bg: <?php echo esc_html( $webinar_modern_background_color ); ?>;
			/* Kontrastfarbe fuer Text AUF dem Chrome (Kopf und Fuss). Gemessen 21.10. auf QA: der
			 * Fuss erbte die Textfarbe der dunklen Videoflaeche (weiss) und stand damit auf hellem
			 * Grau (Kontrast 1,4:1). Die Farbe kommt hier aus dem Hintergrund, nicht aus dem Theme. */
			--wi-room-chrome-text: <?php echo esc_html( function_exists( 'wi_contrast_text_color' ) ? wi_contrast_text_color( $webinar_modern_background_color ) : '#1d2327' ); ?>;
		}
		body#webinarignition.webinar_page {
			display: flex;
			flex-direction: column;
			height: 100vh;
			height: 100dvh;
			padding-bottom: 0 !important;
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
			background-color: var(--wi-room-chrome-bg, #ced4da) !important;
		}
		@media screen and (min-width: 783px) {
			body.admin-bar#webinarignition.webinar_page,
			body.customize-support#webinarignition.webinar_page {
				margin-top: var(--wp-admin--admin-bar--height, 32px) !important;
				height: calc(100vh - var(--wp-admin--admin-bar--height, 32px));
				height: calc(100dvh - var(--wp-admin--admin-bar--height, 32px));
			}
		}
		/* Toolbar + mobile admin bar: WP adds .admin-bar to body via body_class(); keep webinar header below the bar. */
		@media screen and (max-width: 782px) {
			body.admin-bar#webinarignition.webinar_page,
			body.customize-support#webinarignition.webinar_page {
				margin-top: var(--wp-admin--admin-bar--height, 46px) !important;
				height: calc(100vh - var(--wp-admin--admin-bar--height, 46px));
				height: calc(100dvh - var(--wp-admin--admin-bar--height, 46px));
			}
		}
		#webinarHeader,
		#webinarFooter {
			flex: 0 0 auto !important;
			position: static !important;
			left: auto !important;
			right: auto !important;
			bottom: auto !important;
			width: 100%;
			height: auto !important;
			max-height: none;
		}
		#webinarContent {
			flex: 1 1 0% !important;
			height: auto !important;
			min-height: 0;
			overflow: hidden;
			/* #A1042 — Room fill uses live/video bg so leftover space is not chrome-gray (looked like a tall footer). */
			background-color: <?php echo esc_html( $webinar_live_bgcolor ); ?> !important;
		}
		#webinar-content-container-X,
		#webinarVideo,
		#webinarVideo > .wi-row,
		#webinarVideo > .wi-row > .wi-col-12 {
			height: 100% !important;
			min-height: 0;
		}
		/* Sidebar flex chain: propagate height from aside down to tab panes (#A001). */
		#webinarSidebar {
			display: flex;
			flex-direction: column;
			min-height: 0;
		}
		#webinarSidebar > .wi-row,
		#webinarSidebar > .wi-row > .wi-col-12 {
			flex: 1 1 auto;
			min-height: 0;
			display: flex;
			flex-direction: column;
		}
		.webinarVideoCtaCombined {
			position: relative;
		}
		#webinarVideo,
		#webinarSidebar ul.wi-bg-light {
			background-color: <?php echo esc_html( $webinar_live_bgcolor ); ?> !important;
		}

		.webinarVideoCtaCombined .webinarVideoCTA {
			position: absolute;
			top: 0;
			bottom: 0;
			left: 0;
			right: 0;
			height: auto;
			z-index: 2;
		}

		#webinarHeader > .wi-row.wi-bg-light,
		#webinarHeader,
		#webinarHeader .webinar-modern-header-container,
		#webinarFooter,
		#webinarFooter .wi-row,
		#webinarFooter .bottomArea,
		#webinarFooter .wiContainer {
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
			background-color: var(--wi-room-chrome-bg, #ced4da) !important;
		}

		#cta-controls-bar {
			background-color: transparent !important;
		}

		#cta-toggle-parent-container,
		.toggle-icon-container {
			background-color: transparent !important;
		}

		/* #A1042 — Footer hugs 1–N lines of content; never stretch into leftover viewport. */
		#webinarFooter {
			min-height: 0 !important;
			height: auto !important;
			flex: 0 0 auto !important;
			align-self: stretch;
			padding: 0 !important;
			margin: 0 !important;
			line-height: 1.2 !important;
		}
		#webinarFooter .wi-row,
		#webinarFooter .wi-p-2 {
			/* #A1046 — Slight top bias (middle of 8/2 and 2/10). */
			padding-top: 4px !important;
			padding-bottom: 5px !important;
			padding-left: 8px !important;
			padding-right: 8px !important;
			margin: 0 !important;
			min-height: 0 !important;
			height: auto !important;
			flex: 0 0 auto !important;
		}
		#webinarFooter .bottomArea,
		#webinarFooter .wiContainer {
			margin: 0 !important;
			padding: 0 !important;
			min-height: 0 !important;
			height: auto !important;
			line-height: 1.2 !important;
		}
		/* #A1043 — Bootstrap .container is ~1170px; margin:0 killed auto-center. Full width + text center. */
		#webinarFooter .wiContainer,
		#webinarFooter .wiContainer.container {
			width: 100% !important;
			max-width: none !important;
			margin-left: 0 !important;
			margin-right: 0 !important;
			text-align: center !important;
		}
		#webinarFooter,
		#webinarFooter .bottomArea,
		#webinarFooter .wi-row,
		#webinarFooter .wiContainer > div,
		#webinarFooter p,
		#webinarFooter .wi-footer-branding {
			text-align: center !important;
		}
		#webinarFooter .bottomArea .wiContainer > div {
			margin: 0 !important;
		}
		#webinarFooter .wi-footer-branding {
			margin-top: 2px !important;
			margin-bottom: 0 !important;
			display: block;
			padding-bottom: 0 !important;
			font-size: 0.92em !important;
		}
		/* #A1042c — Footer height follows editor: separate <p> = separate lines; one <p> = one line. Do not force p inline. */
		#webinarFooter p {
			display: block !important;
			margin: 0 !important;
			padding: 0 !important;
		}
		/* Links stay inline inside a paragraph (theme may force a{display:block}). */
		#webinarFooter a {
			display: inline !important;
			white-space: normal !important;
		}
		#webinarFooter .bottomArea .wiContainer > div {
			display: block !important;
			text-align: center !important;
			white-space: normal !important;
			line-height: 1.3 !important;
		}
		#webinarFooter b,
		#webinarFooter strong {
			font-weight: 700;
		}

		.showOnVideo{
			background-color: #ced4d969 !important;
		}
		.showOnVideo:hover{
			background-color:rgb(206, 212, 217) !important;
		}
		.showOnVideo svg path {
			stroke: <?php echo esc_html( $webinar_modern_text_color ); ?> !important;
		}

		.sidebar-toggle-container:hover{
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
		}

		#webinarHeader > .wi-row.wi-bg-light .wi-h4,
		#webinarFooter > .wi-row.wi-bg-light,
		#webinarHeader a,
		#webinarFooter a {
			color: <?php echo esc_html( $webinar_modern_text_color ); ?> !important;
		}

		#webinarSidebar ul.wi-bg-light .nav-link {
			color: <?php echo esc_html( webinarignition_get_text_color_from_bg_color( $webinar_live_bgcolor ) ); ?> !important;
		}

		#webinarSidebar ul.wi-bg-light .nav-link.active{
			color: black !important;
		}

		#webinarVideo, #webinarSidebar {
			-webkit-transition: width 0.3s ease, margin 0.3s ease;
			-moz-transition: width 0.3s ease, margin 0.3s ease;
			-o-transition: width 0.3s ease, margin 0.3s ease;
			transition: width 0.3s ease, margin 0.3s ease;
		}

		#webinarLoader {
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
		}
		/* WI live Q&A: hide tab + panel when .wi-qa-tab-hidden (100ms default; admin toggle). */
		#webinarTabs li.wi-live-qa-sidebar.wi-qa-tab-hidden,
		#webinarTabsContent .wi-tab-pane.wi-live-qa-pane.wi-qa-tab-hidden {
			display: none !important;
		}
	</style>
</head>

<body id="webinarignition" <?php body_class( $wi_show_evergreen_host_header_tools ? array( 'webinar_page', 'wi-evergreen-host-header-tools' ) : array( 'webinar_page' ) ); ?>>

<?php
// Lead resolved before the header for the participant's evergreen slot.
// Same query count as before.
$lead_hash = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
// Stufe B FUND 2 (2026-10-02): resolve through the ONE guarded resolver so a numeric foreign
// ?lid cannot hand a logged-in host without preview a foreign lead (host preview exempt).
$leadInfo = '' !== $lead_hash
	? ( function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( $lead_hash, $webinar_data, false )
		: webinarignition_get_lead_info( $lead_hash, $webinar_data, false ) )
	: false;

// Host-Vorschau (2026-11-03): klickt der Seiten-Administrator einen echten Teilnehmerlink, liest
// er den Raum als Teilnehmer, aber sein Besuch ist KEIN Besuch: kein Webhook an WP2Leads, kein
// "confirmed"-Flag am fremden Lead, keine Zählung (die Schreib-Schutze sitzen in
// wi_ajax_skip_lead_status_write() und wi_funnel_event_ajax()). Sein EIGENER Lead bleibt ein
// echter Teilnehmer-Besuch, deshalb die E-Mail-Prüfung.
$wi_admin_test_active     = is_object( $leadInfo )
	&& function_exists( 'wi_request_is_admin_participant_test' )
	&& wi_request_is_admin_participant_test()
	&& ! ( function_exists( 'wi_lead_row_belongs_to_current_user' ) && wi_lead_row_belongs_to_current_user( $leadInfo ) );
$wi_room_countdown_anchor = function_exists( 'webinarignition_wi_event_countdown_anchor' )
	? webinarignition_wi_event_countdown_anchor( $webinar_data, ( ! empty( $leadInfo ) && is_object( $leadInfo ) ) ? $leadInfo : null )
	: null;
?>
<div id="webinarHeader">
	<?php if ( $wi_can_live_host_cta_controls && function_exists( 'wi_host_teleprompter_enabled' ) && wi_host_teleprompter_enabled() && ( 'live' === $webinar_type ) ) : ?>
		<?php // Host-only strip: live webinar only (Tobias 13.09.); renders in the WP user locale, not the campaign language (§35). ?>
		<?php $wi_room_prompter_restore = wi_room_host_locale_enter(); ?>
		<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/webinar-prompter-room.php'; ?>
		<?php wi_room_host_locale_leave( $wi_room_prompter_restore ); ?>
	<?php endif; ?>
	<div class="webinar-modern-header-container<?php echo $wi_show_evergreen_host_header_tools ? ' wi-evergreen-host-header-row' : ''; ?><?php echo ! empty( $wi_room_countdown_anchor ) ? ' wi-has-room-countdown' : ''; ?>">
		<div class="webinar-modern-title-container">
			<div class="wi-h4 wi-mm-0">
				<?php webinarignition_get_webinar_title( $webinar_data, true ); ?>
			</div>
		</div>
	<?php if ( ! empty( $wi_room_countdown_anchor ) ) : ?>
		<?php
		echo webinarignition_render_wi_event_countdown( array( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'target_unix'   => $wi_room_countdown_anchor['target'],
			'server_unix'   => $wi_room_countdown_anchor['server'],
			'surface'       => 'room',
			'variant'       => 'inline',
			'precision'     => 'second',
			'label'         => _x( 'Starts in', 'user_journey', 'webinar-ignition' ),
			'elapsed_label' => _x( 'Running for', 'user_journey', 'webinar-ignition' ),
			// Only count up while the broadcast is actually live. In countdown /
			// replay / closed the counter stays put (the component renders nothing
			// once the start has passed), so a past date never runs on as elapsed.
			// Die Uhr ist eine Host-Anzeige (Tobias 11.11.2026): sie sagt, wie lange
			// der Host schon sendet, nicht was der Teilnehmer bekommt. Teilnehmer sehen
			// im Kopf nur Titel und Host; "Starts in" vor dem Start bleibt fuer alle.
			// In der Host-Vorschau als Teilnehmer gilt die Teilnehmer-Sicht, sonst
			// zeigt die Vorschau etwas anderes als der echte Raum.
			'show_elapsed'  => ( 'live' === (string)( $webinar_data->webinar_switch ?? '' ) )
				&& $wi_can_live_host_cta_controls
				&& empty( $wi_admin_test_active ),
		) );
		?>
	<?php endif; ?>
	<?php if ( $wi_show_evergreen_host_header_tools ) : ?>
		<div id="cta-toggle-parent-container" class="wi-evergreen-host-tools-slot"></div>
		<?php
		// #A1316 — the host CTA toggles are a row of their own no longer: they live in the title row
		// (between title/countdown and host), so the room chrome above the video is ONE grey row.
		// Same element id and same mount point for the host-chrome JS — only its place in the
		// header moved. Participants never get this element (host + live only).
		?>
	<?php elseif ( ( 'live' === $webinar_type ) && $wi_can_live_host_cta_controls ) : ?>
		<div id="cta-toggle-parent-container"></div>
	<?php endif; ?>
		<div class="webinar-host-name-container">
			<span class="wi-host-avatar-group">
				<?php
				$wi_host_avatar_src = function_exists( 'webinarignition_get_host_image_url' ) ? webinarignition_get_host_image_url( $webinar_data ) : '';
				$wi_gravatar_email  = function_exists( 'webinarignition_get_host_avatar_email' ) ? webinarignition_get_host_avatar_email( $webinar_data ) : '';
				// Gravatar's real editor. The old link pointed at gravatar.com/?email=… and landed on
				// the homepage, pre-filling nothing (the editor takes no email in the URL any more).
				// We land on the avatar editor and carry the host mail as a hint so the host sees
				// which identity to manage.
				$wi_gravatar_url    = 'https://gravatar.com/profile/avatars';
				if ( '' !== $wi_gravatar_email ) {
					$wi_gravatar_url = add_query_arg( 'email', rawurlencode( $wi_gravatar_email ), $wi_gravatar_url );
				}
				$wi_host_placeholder_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 448 512" aria-hidden="true" focusable="false"><path d="M224 256A128 128 0 1 0 224 0a128 128 0 1 0 0 256zm-96 55.2C54 332.9 0 401.3 0 482.3 0 498.7 13.3 512 29.7 512H418.3c16.4 0 29.7-13.3 29.7-29.7 0-81-54-149.4-128-171.1V362c6.6 1.8 13.5 2.7 20.5 2.7 26.8 0 50.4-14.8 62-36.3l10-20.2c4.4-8.9.7-19.5-8.2-23.9l-20.2-10c-8.9-4.4-19.5-.7-23.9 8.2l-10 20.2c-5.1 10.3-15.7 17.3-27 17.3H224z"/></svg>';

				if ( $wi_can_live_host_cta_controls ) {
					// Host (preview): the avatar slot is one click away from a photo. The
					// person icon sits underneath as a clean placeholder; a real photo (own
					// upload or Gravatar) renders on top and removes itself if it 404s. The
					// whole slot links to Gravatar with the host email pre-filled, so setting
					// the photo is one click. Attendees never get this box or link.
					// Host tool: its title/aria strings follow the WP user locale (§35).
					$wi_room_avatar_restore = wi_room_host_locale_enter();
					echo '<a class="wi-host-avatar wi-host-avatar--placeholder" href="' . esc_url( $wi_gravatar_url ) . '" target="_blank" rel="noopener" title="' . esc_attr( __( 'Add or edit your host photo (Gravatar)', 'webinar-ignition' ) ) . '" aria-label="' . esc_attr( __( 'Add or edit your host photo (Gravatar)', 'webinar-ignition' ) ) . '">' . $wi_host_placeholder_svg;
					if ( '' !== $wi_host_avatar_src ) {
						echo '<img src="' . esc_attr( $wi_host_avatar_src ) . '" alt="" loading="lazy" decoding="async" onerror="this.remove()" />';
					}
					echo '</a>';
					wi_room_host_locale_leave( $wi_room_avatar_restore );
				} elseif ( '' !== $wi_host_avatar_src ) {
					webinarignition_get_host_avatar( $webinar_data, true );
				}
				?>
			</span>
			<div class="wi-h4 wi-mm-0">
				<?php webinarignition_get_host_name( $webinar_data, true ); ?>
			</div>
		</div>
	</div>
</div>
<?php
if ( ! empty( $leadInfo ) && ! $wi_admin_test_active && ! get_option( 'webinarignition_lead_confirmed_' . $leadInfo->ID ) ) {
	do_action( 'webinarignition_wp2leads_lead_confirmed', $leadInfo->ID, $webinar_data->id );
}
$hide_top_admin_bar = get_option('webinarignition_hide_top_admin_bar', 1); // Default to '0' if not set
?>
<input id="admin-bar-hidden" type="hidden" value="<?php echo esc_html( $hide_top_admin_bar ); ?>">
<input id="is-user-admin" type="hidden" value="<?php echo esc_attr( $wi_can_live_host_cta_controls ? '1' : '0' ); ?>">
<?php if ( $wi_show_evergreen_host_header_tools ) : ?>
<input type="hidden" id="wi-evergreen-host-header-tools" value="1" />
<?php endif; ?>
<input id="is-video-control-enabeled" type="hidden" value="<?php echo isset($webinar_data->webinar_show_videojs_controls) ? esc_html(absint($webinar_data->webinar_show_videojs_controls)) : ''; ?>">
<input type="hidden" id="wi-video-integration" value="<?php echo esc_attr( function_exists( 'wi_get_effective_video_integration_for_display' ) ? wi_get_effective_video_integration_for_display( $webinar_data ) : ( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' ) ); ?>" />

<div id="webinarContent" style="overflow: hidden;">
	<div class="wi-row wi-g-0" id="webinar-content-container-X">
		<?php
		$wi_has_aside_content = ( is_array( $webinar_aside ) && count( $webinar_aside ) > 0 )
			|| ( isset( $webinar_cta_by_position['outer'] ) && is_array( $webinar_cta_by_position['outer'] ) && count( $webinar_cta_by_position['outer'] ) > 0 );
		$is_aside_visible = true;

		if ( count( $webinar_aside ) === 1 && $is_cta_aside && $is_cta_timed ) {
			$is_aside_visible = true;
		}

		if ( ! wp_validate_boolean( $is_aside_visible ) && count( $webinar_cta_by_position['outer'] ) > 0 ) {
			$is_aside_visible = true;
		}

		if ( ( wp_validate_boolean( $is_cta_aside ) || count( $webinar_aside ) > 0 ) && ( ! is_null( $webinar_aside ) || count( $webinar_cta_by_position['outer'] ) > 0 ) && $is_aside_visible ) {
			?>
		<main id="webinarVideo" class="wi-col-12 <?php echo $wi_has_aside_content ? 'wi-col-lg-9' : ''; ?>">
			<?php
		} else {
			?>
		<main id="webinarVideo" class="wi-col-12">
			<?php
		}
		?>

		<?php
		// Host-Vorschau (2026-11-03): die Zeile sitzt als erstes Element im Raum (über Player und
		// CTA) und sagt dem testenden Administrator, dass er als Teilnehmer angemeldet ist und sein
		// Besuch nicht zählt. Sie hängt an $wi_admin_test_active (oben nach dem Auflösen des Leads
		// gesetzt), nicht am Hash der Zeile. Quelle englisch (§6), die deutsche Fassung steht in
		// languages/webinar-ignition-de_DE.po.
		if ( $wi_admin_test_active && is_object( $leadInfo ) ) :
			$wi_admin_test_who     = ! empty( $leadInfo->name )
				? (string) $leadInfo->name
				: ( ! empty( $leadInfo->email ) ? (string) $leadInfo->email : '' );
			$wi_admin_test_console = function_exists( 'wi_get_console_url' ) ? (string) wi_get_console_url( $webinar_data ) : '';
			?>
			<div id="wi-admin-test-notice" style="margin:0 0 .75em;padding:.5em .75em;border:1px solid rgba(0,0,0,.15);border-radius:.35em;font-size:.875em;line-height:1.45;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.35em .75em;">
				<span>
					<?php
					// Ohne Namen nie eine leere Klammer: dann die E-Mail, und ohne beides der Satz ohne Namen.
					echo esc_html(
						'' !== $wi_admin_test_who
							? sprintf(
								/* translators: %s: name or e-mail address of the participant whose link is being tested. */
								__( 'Host preview: you are signed in as a participant (%s). Your visit is not counted.', 'webinar-ignition' ),
								$wi_admin_test_who
							)
							: __( 'Host preview: you are signed in as a participant. Your visit is not counted.', 'webinar-ignition' )
					);
					?>
				</span>
				<?php if ( '' !== $wi_admin_test_console ) : ?>
					<a href="<?php echo esc_url( $wi_admin_test_console ); ?>"><?php echo esc_html__( 'Leave preview', 'webinar-ignition' ); ?></a>
				<?php endif; ?>
			</div>
		<?php endif; ?>

			<div class="wi-row wi-g-0">
				<div class="wi-col-12">
					<?php webinarignition_get_webinar_video_cta_comb( $webinar_data, true ); ?>
				</div>
			</div>
		</main>
		<?php
		if ( 'live' === $webinar_type ) {
			// D3 — aria-expanded describes the sidebar's OPEN state, not "content exists". The value
			// printed here is exactly the state this markup renders one line below: the same
			// variable decides the `wi-col-lg-3` class that means "expanded". After the first paint
			// JS keeps it honest (webinar-modern-a312.js / webinar-cta.js /
			// assets/webinarignition-cta-live-frontend-a312.js all write it from the live DOM).
			$wi_sidebar_starts_expanded = (bool) $wi_has_aside_content;
			?>
			<button type="button" class="sidebar-toggle-container" aria-label="Toggle sidebar" aria-expanded="<?php echo $wi_sidebar_starts_expanded ? 'true' : 'false'; ?>">
				<svg id="sidebarToggleIcon" width="24px" height="24px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<!-- Initially, this is the "Close" icon  -->
					<path d="M9 6L15 12L9 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>
			</button>
			<?php
		}
		?>

		<?php

		if ( 
			(
				( wp_validate_boolean( $is_cta_aside ) || ( is_array( $webinar_aside ) && count( $webinar_aside ) > 0 ) ) && 
				( ( is_array( $webinar_aside ) && count( $webinar_aside ) > 0 ) || 
				  ( isset( $webinar_cta_by_position['outer'] ) && is_array( $webinar_cta_by_position['outer'] ) && count( $webinar_cta_by_position['outer'] ) > 0 ) 
				) 
			) || 
			'live' === $webinar_type 
		) {
			$is_aside_visible = true;

			if ( ! is_null( $webinar_aside ) && count( $webinar_aside ) === 1 && $is_cta_aside && $is_cta_timed ) {
				$is_aside_visible = true;
			}
			// if ( wp_validate_boolean( $is_aside_visible ) && count( $webinar_cta_by_position['outer'] ) > 0 ) {
			if ( wp_validate_boolean( $is_aside_visible ) && isset( $webinar_cta_by_position['outer'] ) && is_array( $webinar_cta_by_position['outer'] ) && count( $webinar_cta_by_position['outer'] ) > 0 ) {
				$is_aside_visible = true;
			}
			?>
			<aside id="webinarSidebar" class="wi-col-12 <?php echo $wi_has_aside_content ? 'wi-col-lg-3' : ''; ?>" <?php echo ! $is_aside_visible ? ' style="display:none;"' : ''; ?>>
				<input value="<?php echo esc_attr($webinar_data->webinar_qa); ?>" type="hidden" id="qa-tab-webinar-modern" />
				<input value="<?php echo esc_attr($webinar_data->webinar_giveaway_toggle); ?>" type="hidden" id="giveaway-tab-webinar-modern" />
				<div class="wi-col-12">
						<?php
						if ( !  $webinar_cta_by_position ) {
							$webinar_cta_by_position = array();
						}

						if ( ! isset( $webinar_cta_by_position['outer'] ) ) {
							$webinar_cta_by_position['outer'] = array();
						}

						if ( ! is_array( $webinar_cta_by_position['outer'] ) && ! is_object( $webinar_cta_by_position['outer'] ) ) {
							$webinar_cta_by_position['outer'] = array();
						}

						if ( count( $webinar_aside ) > 0 || count( $webinar_cta_by_position['outer'] ) > 0 ) {
							$i = 1;
							?>
							<ul class="wi-nav wi-nav-tabs wi-bg-light wi-pt-1" id="webinarTabs" role="tablist">
								<?php

								if (
									empty( $webinar_cta_by_position )
									|| empty( $webinar_cta_by_position['is_time'] )
									|| empty( $webinar_cta_by_position['outer'] )
								) {
									$additional_autoactions = array();
								} else {
									$additional_autoactions = $webinar_cta_by_position['outer'];
								}
								if ( is_array($additional_autoactions) && !empty($additional_autoactions)) {
									foreach ( $additional_autoactions as $index => $additional_autoaction ) {
										$cta_position = $cta_position_default;
	
										if ( is_array($additional_autoaction) && ! empty( $additional_autoaction['cta_position'] ) ) {
											$cta_position = $additional_autoaction['cta_position'];
										}
	
										if ( $cta_position !== $cta_position_allowed ) {
											continue;
										}
	
										$auto_action_title = __( 'Click here', 'webinar-ignition' );
										if ( ! empty( $additional_autoaction['auto_action_title'] ) ) {
											$auto_action_title = $additional_autoaction['auto_action_title'];
										} elseif ( isset($additional_autoaction['auto_action_btn_copy']) && $additional_autoaction['auto_action_btn_copy'] ) {
											$auto_action_title = $additional_autoaction['auto_action_btn_copy'];
										}
										?>
										<li class="wi-nav-item nav-item wi-cta-tab" style="display:none;"><a class="wi-nav-link nav-link" data-toggle="tab" id="wi-cta-<?php echo absint( $index ); ?>-tab" href="#wi-cta-<?php echo absint( $index ); ?>" data-clicked="0"><?php echo esc_html( $auto_action_title ); ?></a></li>
										<?php
									}//end foreach
								}
								?>
								<?php
								foreach ( $webinar_aside as $slug => $data ) {
									if ( 'tab-cta-sidebar' === $slug && $is_cta_aside && $is_cta_timed ) {
										$i = 0;
									}
									?>
									<?php
									$wi_qa_li_class = ( ! empty( $data['wi_tab_role'] ) && 'wi_live_qa_chat' === $data['wi_tab_role'] ) ? ' wi-live-qa-sidebar' : '';
									?>
									<li class="wi-nav-item nav-item<?php echo esc_attr( $wi_qa_li_class ); ?>"<?php echo 0 === $i ? ' style="display:none;"' : ''; ?>>
										<a
											class="wi-nav-link nav-link<?php echo 1 === $i ? ' active' : ''; ?>"
											id="<?php echo esc_html( $slug ); ?>-tab"
											data-toggle="tab"
											href="#<?php echo esc_html( $slug ); ?>"
											role="tab"
											aria-controls="<?php echo esc_html( $slug ); ?>"
											aria-selected="true"
											<?php echo 'tab-cta-sidebar' === $slug ? ' data-default-text="' . esc_html__( 'Click Here', 'webinar-ignition' ) . '"' : ''; ?>
										>
											<?php echo esc_html( $data['title'] ); ?>
										</a>
									</li>
									<?php
									++$i;
								}//end foreach
								?>

							</ul>
							<?php
						}//end if

							$i = 1;
						?>
							<style>
								/* CTA sidebar inner flex chain: fill height instead of fixed vh (#A001). */
								#webinarTabsContent {
									position: relative;
									flex: 1 1 auto;
									min-height: 0;
									display: flex;
									flex-direction: column;
									overflow: hidden;
								}
								#webinarTabsContent .webinarTabsContent-inner {
									flex: 1 1 auto;
									min-height: 0;
									display: flex;
									flex-direction: column;
								}
								#webinarSidebar .additional_autoaction_item{
									flex: 1 1 auto;
									min-height: 0;
									height: 100% !important;
									overflow: auto;
								}
								/* Iframes inside CTA panels fill their container. */
								#tab-cta-sidebar iframe,
								#webinarSidebar .additional_autoaction_item iframe {
									width: 100%;
									height: 100%;
									min-height: 400px;
									border: 0;
									display: block;
								}
								<?php 
									if (isset($webinar_data->cta_position) && $webinar_data->cta_position == 'outer') {
										?>
										#tab-cta-sidebar{
											flex: 1 1 auto;
											min-height: 0;
											height: 100% !important;
											overflow: auto;
										}
										<?php
									}
								?>
							</style>
							<div id="webinarTabsContent" class="wi-p-3">
								<div class="webinarTabsContent-inner">
									<div class="wi-tab-content">
										<?php

										if (
											empty( $webinar_cta_by_position )
											|| empty( $webinar_cta_by_position['is_time'] )
											|| empty( $webinar_cta_by_position['outer'] )
										) {
											$additional_autoactions = array();
										} else {
											$additional_autoactions = $webinar_cta_by_position['outer'];
										}

										if ( is_array($additional_autoactions) && !empty($additional_autoactions)) {
											foreach ( $additional_autoactions as $index => $additional_autoaction ) {
												$cta_position = $cta_position_default;

												if ( is_array($additional_autoaction) && ! empty( $additional_autoaction['cta_position'] ) ) {
													$cta_position = $additional_autoaction['cta_position'];
												}

												if ( $cta_position !== $cta_position_allowed ) {
													continue;
												}

												$max_width = '';

												if ( ! empty( $additional_autoaction['auto_action_max_width'] ) ) {
													$max_width = $additional_autoaction['auto_action_max_width'];
												}
												?>
												<div class="wi-tab-pane additional_autoaction_item" id="wi-cta-<?php echo absint( $index ); ?>" data-max-width="<?php echo absint( $max_width ); ?>">
													<div class="timedUnderArea tabContented">
													<div id="orderBTNCopy_<?php echo absint( $index ); ?>" class="wi-cta-fill" style="display:flex;flex-direction:column;flex:1 1 auto;min-height:0;height:100%;">
													<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/wi-cta-iframe-loading.php'; ?>
														<?php
														if ( ! function_exists( 'is_plugin_active' ) ) {
															require_once ABSPATH . 'wp-admin/includes/plugin.php';
														}
														$advanced_iframe_active = ( function_exists( 'is_plugin_active' ) && 
															( is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || 
															  is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ) ) );
														$cta_content = isset( $additional_autoaction['auto_action_copy'] ) ? $additional_autoaction['auto_action_copy'] : '';
														$response_has_advanced_iframe = ( strpos( $cta_content, '[advanced_iframe' ) !== false );
														$show_install_advanced_iframe = ( ! $advanced_iframe_active && $response_has_advanced_iframe );
														if($show_install_advanced_iframe){
															$fallback_content = $cta_content;
															if ( function_exists( 'webinarignition_cta_replace_placeholders' ) ) {
																$wi_cta_lead = isset( $lead ) ? $lead : null;
																$fallback_content = webinarignition_cta_replace_placeholders( $fallback_content, $webinar_data, $wi_cta_lead, array(), true );
															}
															if ( function_exists( 'webinarignition_cta_native_iframe_fallback_html' ) ) {
																echo webinarignition_cta_native_iframe_fallback_html( $fallback_content ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes.
															}
														}
														else{
															include WEBINARIGNITION_PATH . 'inc/lp/partials/print_cta.php';
														}
														?>
													</div>

													<div id="orderBTNArea_<?php echo absint( $index ); ?>">
														<?php
														if ( ! empty( $additional_autoaction['auto_action_url'] ) ) :
															$btn_id     = wp_unique_id( 'orderBTN_' );
															$bg_color   = empty( $additional_autoaction['replay_order_color'] ) ? '#6BBA40' : $additional_autoaction['replay_order_color'];
															$text_color = webinarignition_get_text_color_from_bg_color( $bg_color );

															$hover_color      = webinarignition_get_hover_color_from_bg_color( $bg_color );
															$text_hover_color = webinarignition_get_text_color_from_bg_color( $hover_color );
															?>
															<style>
																#<?php echo esc_html( $btn_id ); ?> {
																	background-color: <?php echo esc_html( $bg_color ); ?>;
																	color: <?php echo esc_html( $text_color ); ?>;
																	white-space: normal;
																}
																#<?php echo esc_html( $btn_id ); ?>:hover {
																	background-color: <?php echo esc_html( $hover_color ); ?>;
																	color: <?php echo esc_html( $text_hover_color ); ?>;
																}
															</style>
															<a href="<?php webinarignition_display( $additional_autoaction['auto_action_url'], '#' ); ?>"
																id="<?php echo esc_html( $btn_id ); ?>"
																target="_blank"
																class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-evergreen-btn"
																style="border: 1px solid rgba(0,0,0,0.20);">
																<?php webinarignition_display( $additional_autoaction['auto_action_btn_copy'], __( 'Click Here To Grab Your Copy Now', 'webinar-ignition' ) ); ?>
															</a>
														<?php endif ?>
													</div>
													</div>
												</div>
												<?php
											}//end foreach
										}
										?>
										<?php
										foreach ( $webinar_aside as $slug => $data ) {
											if ( 'tab-cta-sidebar' === $slug && $is_cta_aside && $is_cta_timed ) {
												$i = 0;
											}
											?>
											<?php
											$wi_qa_pane_class = ( ! empty( $data['wi_tab_role'] ) && 'wi_live_qa_chat' === $data['wi_tab_role'] ) ? ' wi-live-qa-pane' : '';
											?>
											<div class="wi-tab-pane <?php echo 1 === $i || ! $is_aside_visible ? ' active' : ''; ?><?php echo esc_attr( $wi_qa_pane_class ); ?>" id="<?php echo esc_html( $slug ); ?>" role="tabpanel" aria-labelledby="<?php echo esc_html( $slug ); ?>-tab">
												<?php 
													$all_html_tags = array(
																	'a' => true,
																	'abbr' => true,
																	'address' => true,
																	'area' => true,
																	'article' => true,
																	'aside' => true,
																	'audio' => true,
																	'b' => true,
																	'base' => true,
																	'bdi' => true,
																	'bdo' => true,
																	'blockquote' => true,
																	'body' => true,
																	'br' => true,
																	'button' => true,
																	'canvas' => true,
																	'caption' => true,
																	'cite' => true,
																	'code' => true,
																	'col' => true,
																	'colgroup' => true,
																	'data' => true,
																	'datalist' => true,
																	'dd' => true,
																	'del' => true,
																	'details' => true, 
																	'dfn' => true,
																	'dialog' => true,
																	'div' => true,
																	'dl' => true,
																	'dt' => true,
																	'em' => true,
																	'embed' => true,
																	'fieldset' => true,
																	'figcaption' => true,
																	'figure' => true,
																	'footer' => true,
																	'form' => true,
																	'h1' => true,
																	'h2' => true,
																	'h3' => true,
																	'h4' => true,
																	'h5' => true,
																	'h6' => true,
																	'head' => true,
																	'header' => true,
																	'hgroup' => true,
																	'hr' => true,
																	'html' => true,
																	'i' => true,
																	'iframe' => true,
																	'img' => true,
																	'input' => true,
																	'ins' => true,
																	'kbd' => true,
																	'keygen' => true,
																	'label' => true,
																	'legend' => true,
																	'li' => true,
																	'link' => true,
																	'main' => true,
																	'map' => true,
																	'mark' => true,
																	'menu' => true,
																	'menuitem' => true,
																	'meta' => true,
																	'meter' => true,
																	'nav' => true,
																	'noscript' => true,
																	'object' => true,
																	'ol' => true,
																	'optgroup' => true,
																	'option' => true,
																	'output' => true,
																	'p' => true,
																	'param' => true,
																	'picture' => true,
																	'pre' => true,
																	'progress' => true,
																	'q' => true,
																	'rp' => true,
																	'rt' => true,
																	'ruby' => true,
																	's' => true,
																	'samp' => true,
																	'script' => true,
																	'section' => true,
																	'select' => true,
																	'small' => true,
																	'source' => true,
																	'span' => true,
																	'strong' => true,
																	'style' => true,
																	'sub' => true,
																	'summary' => true,
																	'sup' => true,
																	'table' => true,
																	'tbody' => true,
																	'td' => true,
																	'textarea' => true,
																	'tfoot' => true,
																	'th' => true,
																	'thead' => true,
																	'time' => true,
																	'title' => true,
																	'tr' => true,
																	'track' => true,
																	'u' => true,
																	'ul' => true,
																	'var' => true,
																	'video' => true,
																	'wbr' => true
																);
																
													foreach ($all_html_tags as $tag => $attributes) {
														$all_html_tags[$tag] = array_fill_keys(['class', 'id', 'style', 'src', 'href', 'alt', 'title', 'type', 'value', 'name', 'target', 'action', 'method', 'checked', 'selected', 'placeholder', 'width', 'height', 'border', 'align', 'valign', 'lang', 'xml:lang', 'aria-label', 'role', 'data-*', 'aria-hidden', 'aria-labelledby', 'aria-describedby', 'rel', 'media', 'accept', 'accept-charset', 'charset', 'async', 'defer', 'property', 'http-equiv', 'content', 'viewBox', 'd', 'x', 'y', 'viewbox', 'preserveAspectRatio', 'xmlns', 'version', 'baseProfile', 'required'], true);
													}
													echo wp_kses(
														$data['content'],
														array_merge(
															wp_kses_allowed_html('post'), // Allow default WordPress post tags and attributes.
															array(
																'*' => array( // Allow all tags.
																	'style' => true, // Allow inline CSS on all tags.
																	'class' => true, // Allow CSS classes.
																	'id'    => true, // Allow IDs.
																	'data-*' => true, // Allow data attributes.
																	'required' => true, // Allow required attribute on all tags.
																),
															),
															$all_html_tags
														)
													);
												?>
												
											</div>
											<?php
											++$i;
										}
										?>
									</div>
								</div>
							</div>
				</div>
			</aside>
			<?php
		}//end if
		?>
	</div>
</div>

<div id="webinarFooter">
	<div class="wi-row wi-g-0 wi-p-2">
		<div style="text-align: center;"><?php require_once WEBINARIGNITION_PATH . 'inc/lp/partials/powered_by.php'; ?></div>
	</div>
</div>

<div id="webinarLoader">
	<div class="box">
		<div class="box-inner">
			<div class="loader-14"></div>
		</div>
	</div>
</div>

<?php wp_footer(); ?>

<?php echo isset( $webinar_data->footer_code ) ? do_shortcode( $webinar_data->footer_code ) : ''; ?>
</body>
</html>
<?php

