<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<?php
// #A052 — WebinarIgnition admin webinar list (tabs, hero, row partials, health/unlinked UX).
if ( ! function_exists( 'wi_admin_template_structure_suffix' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/lp/wi-router.php';
}

$wi_dashboard_row_partial = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'UI/partials/webinar-dashboard-row.php' : '';

$wi_view = isset( $_GET['wi_view'] ) ? sanitize_key( wp_unslash( $_GET['wi_view'] ) ) : 'all';
// Legacy bookmarks: removed Broken/Defekt tab — show main list so shortcode/link notices stay visible.
if ( 'legacy' === $wi_view || 'broken' === $wi_view ) {
	$wi_view = 'all';
}
$wi_allowed_views = array( 'all', 'active', 'draft', 'unlinked', 'no_sc' );
if ( ! in_array( $wi_view, $wi_allowed_views, true ) ) {
	$wi_view = 'all';
}

global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
$results       = $wpdb->get_results( "SELECT * FROM {$table_db_name} ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

$published_rows = array();
$draft_rows     = array();

foreach ( $results as $row ) {
	$campaign_id = isset( $row->ID ) ? (int) $row->ID : ( isset( $row->id ) ? (int) $row->id : 0 );
	if ( $campaign_id <= 0 ) {
		continue;
	}
	$wd     = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
	$health = function_exists( 'wi_campaign_health_assess' ) ? wi_campaign_health_assess( $campaign_id, $wd ) : array( 'broken' => false, 'reasons' => array() );

	if ( $wd && is_object( $wd ) && ! empty( $wd->webinar_status ) && 'draft' === $wd->webinar_status ) {
		$draft_rows[] = array(
			'row'    => $row,
			'data'   => $wd,
			'health' => $health,
		);
	} else {
		$published_rows[] = array(
			'row'    => $row,
			'data'   => $wd,
			'health' => $health,
		);
	}
}

$count_active = count( $published_rows );
$count_draft  = count( $draft_rows );
$count_all    = $count_active + $count_draft;
$count_unlinked = ( function_exists( 'wi_sc_count_unlinked_rows' ) && current_user_can( 'manage_options' ) )
	? (int) wi_sc_count_unlinked_rows( array() )
	: 0;
$count_no_sc = 0;
if ( function_exists( 'wi_get_fallback_pages_without_sc' ) && current_user_can( 'edit_posts' ) ) {
	$wi_no_sc_list = wi_get_fallback_pages_without_sc();
	$count_no_sc   = is_array( $wi_no_sc_list ) ? count( $wi_no_sc_list ) : 0;
}

$wi_list_base = admin_url( 'admin.php?page=webinarignition-dashboard&webinars' );
$wi_create_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );

$show_tabs = ( $count_all + $count_unlinked + $count_no_sc ) > 0;

/**
 * Build tab URL for webinar list views.
 *
 * @param string $view View slug.
 * @return string Escaped admin URL.
 */
$wi_webinar_tab_url = static function ( $view ) use ( $wi_list_base ) {
	return esc_url( 'all' === $view ? remove_query_arg( 'wi_view', $wi_list_base ) : add_query_arg( 'wi_view', $view, $wi_list_base ) );
};

// One load for all list rows (avoid N× translation index + file scans).
$wi_dashboard_translations = array();
if ( file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
	require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	if ( function_exists( 'wp_get_available_translations' ) ) {
		$wi_dashboard_translations = wp_get_available_translations();
	}
}
?>

<div class="wi-webinars-admin-toolbar">
	<div class="wi-webinars-admin-toolbar__row">
	<a href="<?php echo esc_url( $wi_create_url ); ?>" class="button button-primary wi-webinars-admin-toolbar__add-new"><?php esc_html_e( 'Add New', 'webinar-ignition' ); ?></a>
	<?php if ( $show_tabs ) : ?>
	<ul class="subsubsub wi-webinars-admin-toolbar__tabs">
		<li class="all">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'all' ) ); ?>" class="<?php echo esc_attr( 'all' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'All', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_all ); ?>)</span>
			</a>
			<?php if ( $count_active > 0 || $count_draft > 0 || $count_unlinked > 0 || $count_no_sc > 0 ) : ?>
				|
			<?php endif; ?>
		</li>
		<?php if ( $count_active > 0 ) : ?>
		<li class="wi-view-active">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'active' ) ); ?>" class="<?php echo esc_attr( 'active' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'Active', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_active ); ?>)</span>
			</a>
			<?php if ( $count_draft > 0 || $count_unlinked > 0 || $count_no_sc > 0 ) : ?>|<?php endif; ?>
		</li>
		<?php endif; ?>
		<?php if ( $count_draft > 0 ) : ?>
		<li class="wi-view-draft">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'draft' ) ); ?>" class="<?php echo esc_attr( 'draft' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'Draft', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_draft ); ?>)</span>
			</a>
			<?php if ( $count_unlinked > 0 || $count_no_sc > 0 ) : ?>|<?php endif; ?>
		</li>
		<?php endif; ?>
		<?php if ( $count_unlinked > 0 ) : ?>
		<li class="wi-view-unlinked">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'unlinked' ) ); ?>" class="<?php echo esc_attr( 'unlinked' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'Unlinked SC', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_unlinked ); ?>)</span>
			</a>
			<?php if ( $count_no_sc > 0 ) : ?>|<?php endif; ?>
		</li>
		<?php endif; ?>
		<?php if ( $count_no_sc > 0 ) : ?>
		<li class="wi-view-no-sc">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'no_sc' ) ); ?>" class="<?php echo esc_attr( 'no_sc' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'No shortcode', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_no_sc ); ?>)</span>
			</a>
		</li>
		<?php endif; ?>
	</ul>
	<?php endif; ?>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
	<div class="wi-webinars-admin-toolbar__tools">
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=webinarignition-dashboard&webinars&wi_sc_revalidate_unlinked=1' ), 'wi_sc_revalidate_unlinked' ) ); ?>">
			<?php esc_html_e( 'Re-check unlinked shortcode list vs. campaigns', 'webinar-ignition' ); ?>
		</a>
		<span class="wi-webinars-admin-toolbar__tools-sep" aria-hidden="true"> · </span>
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=webinarignition-dashboard&webinars&wi_sc_full_rescan_unlinked=1' ), 'wi_sc_full_rescan_unlinked' ) ); ?>"
			onclick="return confirm(<?php echo wp_json_encode( __( 'Scan every WordPress page for WI shortcodes? This can take a while on large sites.', 'webinar-ignition' ) ); ?>);">
			<?php esc_html_e( 'Full shortcode scan (rebuild index)', 'webinar-ignition' ); ?>
		</a>
	</div>
	<?php endif; ?>
	</div>
</div>

<div class="wi-webinars-page-heading wi-webinars-page-heading--list-hero" role="region" aria-label="<?php esc_attr_e( 'Webinar list overview', 'webinar-ignition' ); ?>">
	<span class="wi-webinars-page-heading__icon"><i class="icon-globe"></i></span>
	<span class="wi-webinars-page-heading__text"><?php esc_html_e( 'MANAGE ALL OF YOUR WEBINARS:', 'webinar-ignition' ); ?></span>
</div>

<?php
$wi_sc_link_summary_visible = ( $count_unlinked > 0 || $count_no_sc > 0 )
	&& in_array( $wi_view, array( 'all', 'unlinked', 'no_sc' ), true );
?>
<?php if ( $wi_sc_link_summary_visible ) : ?>
<div class="notice notice-warning" style="margin:12px 0 16px;max-width:960px;padding:12px 14px;">
	<p style="margin:0;line-height:1.55;">
		<?php
		esc_html_e(
			'WebinarIgnition detected shortcode or linking problems for 1–5 linked page(s) across your webinars. Open the Webinars list to review details and fix actions.',
			'webinar-ignition'
		);
		?>
	</p>
</div>
<?php endif; ?>
<?php if ( in_array( $wi_view, array( 'all', 'unlinked' ), true ) && $count_unlinked > 0 && function_exists( 'wi_sc_unlinked_pages_admin_notice' ) && current_user_can( 'manage_options' ) ) : ?>
	<?php wi_sc_unlinked_pages_admin_notice( array() ); ?>
<?php endif; ?>
<?php if ( in_array( $wi_view, array( 'all', 'no_sc' ), true ) && $count_no_sc > 0 && function_exists( 'wi_fallback_no_sc_admin_notice' ) && current_user_can( 'edit_posts' ) ) : ?>
	<?php wi_fallback_no_sc_admin_notice( array() ); ?>
<?php endif; ?>

<div id="listapps" class="dashList wi-list-apps">

	<div class="wi-webinar-wrap">
		<?php if ( 'all' === $wi_view ) : ?>
			<?php if ( ! empty( $published_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-ok-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Published webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $published_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_list_data   = $pack['data'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
				}
				?>
			<?php endif; ?>

			<?php if ( ! empty( $draft_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:16px;">
				<span><i class="icon-edit-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Draft webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $draft_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_list_data   = $pack['data'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
				}
				?>
			<?php endif; ?>

		<?php elseif ( 'active' === $wi_view ) : ?>
			<?php if ( ! empty( $published_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-ok-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Published webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $published_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_list_data   = $pack['data'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
				}
				?>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No published webinars in this view.', 'webinar-ignition' ); ?></p>
			<?php endif; ?>

		<?php elseif ( 'draft' === $wi_view ) : ?>
			<?php if ( ! empty( $draft_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-edit-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Draft webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $draft_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_list_data   = $pack['data'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
				}
				?>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No draft webinars in this view.', 'webinar-ignition' ); ?></p>
			<?php endif; ?>

		<?php elseif ( 'unlinked' === $wi_view ) : ?>
			<?php
			if ( $count_unlinked <= 0 ) {
				?>
				<p class="description"><?php esc_html_e( 'No unlinked shortcode pages.', 'webinar-ignition' ); ?></p>
				<?php
			}
			?>

		<?php elseif ( 'no_sc' === $wi_view ) : ?>
			<?php
			if ( $count_no_sc <= 0 ) {
				?>
				<p class="description"><?php esc_html_e( 'No registration pages missing a shortcode.', 'webinar-ignition' ); ?></p>
				<?php
			}
			?>

		<?php endif; ?>
	</div>

	<?php if ( ! $show_tabs ) : ?>
	<div class="appnew">
		<a href="<?php echo esc_url( $wi_create_url ); ?>">
			<div class="blue-btn-2 btn newWebinarBTN wi-btn-new-webinar">
				<i class="icon-plus-sign" style="margin-right: 5px;"></i>
				<?php esc_html_e( 'Create a New Webinar', 'webinar-ignition' ); ?>
			</div>
		</a>
		<br clear="right">
	</div>
	<?php endif; ?>
</div>

<br clear="left">
