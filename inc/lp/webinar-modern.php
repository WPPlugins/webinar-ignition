<?php
/**
 * @var $webinar_data
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// Add custom links to admin bar (hook registered after $webinar_type — live only, see below).
if ( ! function_exists( 'webinarignition_admin_bar_links' ) ) {
	function webinarignition_admin_bar_links() {
		if ( ! is_super_admin() ) {
			return;
		}

		global $wpdb, $wp_admin_bar;
		if ( ! isset( $wp_admin_bar ) || ! $wp_admin_bar ) {
			return;
		}

		$current_post_id = get_queried_object_id();
		if ( isset( $_GET['page_id'] ) && is_numeric( $_GET['page_id'] ) && $_GET['page_id'] > 0 ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$current_post_id = absint( wp_unslash( $_GET['page_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$webinar_id = 0;
		if ( $current_post_id > 0 ) {
			$webinar_id = absint( get_post_meta( $current_post_id, 'webinarignitionx_webinar_id', true ) );
			if ( ! $webinar_id ) {
				$webinar_id = absint( get_post_meta( $current_post_id, 'webinarignitionx_meta_box_select', true ) );
			}
			if ( ! $webinar_id ) {
				$webinar_id = absint( get_post_meta( $current_post_id, '_wi_high_capacity_gb_campaign_id', true ) );
			}
		}

		$webinar_data = null;
		if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}

		if ( ! $webinar_id ) {
			$protocol    = ( isset( $_SERVER['HTTPS'] ) && ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] ) ? 'https://' : 'http://';
			$host        = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
			$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$url         = $protocol . $host . $request_uri;
			$pattern     = '/\/([^\/?]+)\/?\?/';
			preg_match( $pattern, $url, $matches );
			if ( isset( $matches[1] ) ) {
				$webinar_name = sanitize_title( $matches[1] );
				$results      = $wpdb->get_results( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s ORDER BY ID ASC", $webinar_name ) );
				$first_post_id  = isset( $results[0]->ID ) ? absint( $results[0]->ID ) : 0;
				$second_post_id = isset( $results[1]->ID ) ? absint( $results[1]->ID ) : 0;
				$tbl_webinarignition = $wpdb->prefix . 'webinarignition';
				$webinar_id = absint( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$tbl_webinarignition} WHERE postID = %d OR postID = %d LIMIT 1", $first_post_id, $second_post_id ) ) );
				if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
					$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
				}
			}
		}

		$console_base = '';
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->webinar_permalink ) ) {
			$console_base = (string) $webinar_data->webinar_permalink;
		} elseif ( is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$console_base = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		}
		if ( empty( $console_base ) && $current_post_id > 0 ) {
			$console_base = get_permalink( $current_post_id );
		}

		$wp_admin_bar->add_menu(
			array(
				'id'     => 'webinarignition_menu',
				'title'  => __( 'WebinarIgnition', 'webinar-ignition' ),
				'href'   => '#',
				'parent' => 'top-secondary',
				'meta'   => array( 'class' => 'custom-menu' ),
			)
		);

		if ( ! empty( $console_base ) ) {
			$wp_admin_bar->add_menu(
				array(
					'id'     => 'webinar_console',
					'title'  => __( 'Live Console', 'webinar-ignition' ),
					'href'   => add_query_arg( 'console', '', $console_base ) . '#/dashboard',
					'parent' => 'webinarignition_menu',
					'meta'   => array( 'class' => 'custom-link', 'target' => '_blank' ),
				)
			);
		}

		if ( $webinar_id > 0 ) {
			$wp_admin_bar->add_menu(
				array(
					'id'     => 'webinar_settings',
					'title'  => __( 'Settings Dashboard', 'webinar-ignition' ),
					'href'   => admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_id ) ),
					'parent' => 'webinarignition_menu',
					'meta'   => array( 'class' => 'custom-link', 'target' => '_blank' ),
				)
			);
		}
	}
}//end if



$wi_is_evergreen_webinar = function_exists( 'webinarignition_is_auto' )
	? webinarignition_is_auto( $webinar_data )
	: ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) );
$webinar_type = $wi_is_evergreen_webinar ? 'evergreen' : 'live';

$wi_is_live_webinar_url        = ! $wi_is_evergreen_webinar && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active();
$wi_is_preview                  = WebinarignitionManager::webinarignition_url_is_preview_page();
$wi_can_live_host_cta_controls = current_user_can( 'manage_options' ) || current_user_can( 'edit_published_pages' );
$wi_show_admin_bar_in_preview  = $wi_is_preview && $wi_can_live_host_cta_controls;

// Campaign type wins over URL flags: evergreen watch URLs may contain ?live&webinar for legacy routing.
if ( $wi_is_evergreen_webinar && ! $wi_show_admin_bar_in_preview ) {
	add_filter( 'show_admin_bar', '__return_false' );
} else {
	add_action( 'admin_bar_menu', 'webinarignition_admin_bar_links', 999 );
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
foreach ( $webinar_tabs_settings as $i => $webinar_tabs_setting ) {
	$show                 = true;
	$webinar_tabs_setting = (array) $webinar_tabs_setting;

	if ( ! empty( $webinar_tabs_setting['type'] ) && 'qa_tab' === $webinar_tabs_setting['type'] ) {
		$show = true;
	}

	if ( ! empty( $webinar_tabs_setting['type'] ) && 'giveaway_tab' === $webinar_tabs_setting['type'] ) {
		$show = true;
	}

	if ( $show ) {
		$tab_name    = ! empty( $webinar_tabs_setting['name'] ) ? $webinar_tabs_setting['name'] : '';
		$tab_content = ! empty( $webinar_tabs_setting['content'] ) ? $webinar_tabs_setting['content'] : '';
		$is_qa_tab   = ! empty( $webinar_tabs_setting['type'] ) && 'qa_tab' === $webinar_tabs_setting['type'];

		$tab_id = 'tab-' . sha1( $i . $tab_content );

		if ( $is_qa_tab && 'hide' !== trim( $webinar_data->webinar_qa ) ) {
			$has_qa_tab_in_settings = true;
			$wi_tab_render          = webinarignition_get_webinar_qa( $webinar_data, true );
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

	if ( 'hide' !== trim($webinar_data->webinar_giveaway_toggle) ) {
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
<html lang="en">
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
		webinarignition_display( $lp_metashare_desc, __( 'Join this webinar and discover industry secrets!', 'webinar-ignition' ) );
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
		}
		body#webinarignition.webinar_page {
			display: flex;
			flex-direction: column;
			height: 100vh;
			height: 100dvh;
			padding-bottom: 0 !important;
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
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
			flex: 0 0 auto;
			position: static !important;
			left: auto !important;
			right: auto !important;
			bottom: auto !important;
			width: 100%;
		}
		#webinarContent {
			flex: 1 1 0;
			height: auto !important;
			min-height: 0;
			overflow: hidden;
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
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
		#webinarFooter {
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
		}

		#cta-controls-bar {
			background-color: <?php echo esc_html( $webinar_modern_background_color ); ?> !important;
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

<body id="webinarignition" <?php body_class( array( 'webinar_page' ) ); ?>>

<div id="webinarHeader">
	<div class="webinar-modern-header-container">
		<div class="webinar-modern-title-container">
			<div class="wi-h4 wi-mm-0">
				<?php webinarignition_get_webinar_title( $webinar_data, true ); ?>
			</div>
		</div>

		<div class="webinar-host-name-container">
			<div class="wi-h4 wi-mm-0">
				<?php webinarignition_get_host_name( $webinar_data, true ); ?>
			</div>
		</div>
	</div>
	<?php
	if ( ( 'live' === $webinar_type || $wi_is_live_webinar_url ) && $wi_can_live_host_cta_controls ) {
		?>
			<div id="cta-toggle-parent-container"></div>
		<?php
	}
	?>
</div>
<?php
$lead_hash = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
$leadInfo  = '' !== $lead_hash ? webinarignition_get_lead_info( $lead_hash, $webinar_data, false ) : false;
if ( ! empty( $leadInfo ) && ! get_option( 'webinarignition_lead_confirmed_' . $leadInfo->ID ) ) {
	do_action( 'webinarignition_wp2leads_lead_confirmed', $leadInfo->ID, $webinar_data->id );
}
$hide_top_admin_bar = get_option('webinarignition_hide_top_admin_bar', 1); // Default to '0' if not set
?>
<input id="admin-bar-hidden" type="hidden" value="<?php echo esc_html( $hide_top_admin_bar ); ?>">
<input id="is-user-admin" type="hidden" value="<?php echo esc_attr( $wi_can_live_host_cta_controls ? '1' : '0' ); ?>">
<input id="is-video-control-enabeled" type="hidden" value="<?php echo isset($webinar_data->webinar_show_videojs_controls) ? esc_html(absint($webinar_data->webinar_show_videojs_controls)) : ''; ?>">
<input type="hidden" id="wi-video-integration" value="<?php echo esc_attr( function_exists( 'wi_get_effective_video_integration_for_display' ) ? wi_get_effective_video_integration_for_display( $webinar_data ) : ( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' ) ); ?>" />

<div id="webinarContent" style="overflow: hidden;">
	<div class="wi-row wi-g-0" id="webinar-content-container-X">
		<?php
		$is_aside_visible = true;

		if ( count( $webinar_aside ) === 1 && $is_cta_aside && $is_cta_timed ) {
			$is_aside_visible = true;
		}

		if ( ! wp_validate_boolean( $is_aside_visible ) && count( $webinar_cta_by_position['outer'] ) > 0 ) {
			$is_aside_visible = true;
		}

		if ( ( wp_validate_boolean( $is_cta_aside ) || count( $webinar_aside ) > 0 ) && ( ! is_null( $webinar_aside ) || count( $webinar_cta_by_position['outer'] ) > 0 ) && $is_aside_visible ) {
			?>
		<main id="webinarVideo" class="wi-col-12 <?php echo ( ! is_null( $webinar_aside ) && count( $webinar_aside ) > 0 ) ? 'wi-col-lg-9' : ''; ?>">
			<?php
		} else {
			?>
		<main id="webinarVideo" class="wi-col-12">
			<?php
		}
		?>

			<div class="wi-row wi-g-0">
				<div class="wi-col-12">
					<?php webinarignition_get_webinar_video_cta_comb( $webinar_data, true ); ?>
				</div>
			</div>
			<?php
				if( 'live' === $webinar_type ){
					?>
					<div class="sidebar-toggle-container <?php echo count( $webinar_aside ) > 0 ? 'sidebar-visible' : ''; ?>">
						<svg id="sidebarToggleIcon" width="40px" height="40px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
							<!-- Initially, this is the "Close" icon  -->
							<path d="M9 6L15 12L9 18" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</div>
					<?php
				}
				?>
		</main>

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
			<aside id="webinarSidebar" class="wi-col-12 <?php echo count( $webinar_aside ) > 0 ? 'wi-col-lg-3' : ''; ?>" <?php echo ! $is_aside_visible ? ' style="display:none;"' : ''; ?>>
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
													<div id="orderBTNCopy_<?php echo absint( $index ); ?>" class="wi-cta-fill" style="display:flex;flex-direction:column;flex:1 1 auto;min-height:0;height:100%;">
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
															$advanced_iframe_install_url = admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' );
															$install_advanced_iframe_text = __( 'Install Advanced Iframe', 'webinar-ignition' );
															$refresh_msg = __( 'After installing and activating, refresh this page to see your content.', 'webinar-ignition' );
															$refresh_btn = __( 'Refresh page', 'webinar-ignition' );
															?>
															<div class="wi-advanced-iframe-install-block" style="text-align: center; padding: 20px; background: #f9f9f9; border: 1px solid #ddd; border-radius: 4px; margin: 10px 0;">
																<a href="<?php echo esc_url( $advanced_iframe_install_url ); ?>" target="_blank" rel="noopener noreferrer" class="wi-advanced-iframe-btn" ><?php echo esc_html( $install_advanced_iframe_text ); ?></a>
																<p class="wi-advanced-iframe-refresh-msg" style="margin: 10px 0; color: #666; font-size: 14px;"><?php echo esc_html( $refresh_msg ); ?></p>
																<button type="button" class="wi-advanced-iframe-refresh-btn" onclick="window.location.reload();"><?php echo esc_html( $refresh_btn ); ?></button>
															</div>
															<?php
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

