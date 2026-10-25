<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<?php
// #A052 — WebinarIgnition admin webinar list (tabs, hero, row partials, health/unlinked UX).
if ( ! function_exists( 'wi_admin_template_structure_suffix' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/lp/wi-router.php';
}

$wi_dashboard_row_partial = defined( 'WEBINARIGNITION_PATH' ) ? WEBINARIGNITION_PATH . 'UI/partials/webinar-dashboard-row.php' : '';

/**
 * Release one campaign's data from both caches after it has been used.
 *
 * The dashboard list needs every campaign twice (status classification + row render) but never
 * all of them at once: 247 campaigns × ~200 KB in the manager's static cache plus their
 * object-cache copies pushed the render to the 256 MB limit. Releasing after each row keeps the
 * peak flat instead of growing with the number of campaigns. It is safe: the option is re-read
 * on demand and nothing in the list relies on a warm cache between rows.
 *
 * @param int $campaign_id Campaign ID.
 * @return void
 */
$wi_release_campaign_data = static function ( $campaign_id ) {
	$campaign_id = (int) $campaign_id;
	if ( $campaign_id < 1 ) {
		return;
	}
	if ( class_exists( 'WebinarignitionManager' ) ) {
		WebinarignitionManager::webinarignition_flush_webinar_data_cache( 'webinarignition_campaign_' . $campaign_id );
	}
	wp_cache_delete( 'webinarignition_campaign_' . $campaign_id, 'options' );
};

$wi_view = isset( $_GET['wi_view'] ) ? sanitize_key( wp_unslash( $_GET['wi_view'] ) ) : 'all';
// Legacy bookmarks: removed Broken/Defekt tab — show main list so shortcode/link notices stay visible.
if ( 'legacy' === $wi_view || 'broken' === $wi_view ) {
	$wi_view = 'all';
}
$wi_allowed_views = array( 'all', 'active', 'paused', 'draft', 'unlinked', 'no_sc' );
if ( ! in_array( $wi_view, $wi_allowed_views, true ) ) {
	$wi_view = 'all';
}

global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
$results       = $wpdb->get_results( "SELECT * FROM {$table_db_name} ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

$published_rows = array();
$paused_rows    = array();
$draft_rows     = array();

foreach ( $results as $row ) {
	$campaign_id = isset( $row->ID ) ? (int) $row->ID : ( isset( $row->id ) ? (int) $row->id : 0 );
	if ( $campaign_id <= 0 ) {
		continue;
	}
	$wd     = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
	// Phantom guard (2026-09-12): a wp_webinarignition row without its data option is a leftover
	// of a create that aborted halfway — no term, no links, a webinar that cannot run. It must
	// never appear in the list as a real webinar. Display-only, the row itself stays untouched.
	if ( ! is_object( $wd ) ) {
		unset( $wd );
		$wi_release_campaign_data( $campaign_id );
		continue;
	}
	$health = function_exists( 'wi_campaign_health_assess' ) ? wi_campaign_health_assess( $campaign_id, $wd ) : array( 'broken' => false, 'reasons' => array() );

	$wi_pack = array(
		'row'     => $row,
		'health'  => $health,
		'is_auto' => ( is_object( $wd ) && function_exists( 'webinarignition_is_auto' ) ) ? (bool) webinarignition_is_auto( $wd ) : false,
	);

	if ( $wd && is_object( $wd ) && function_exists( 'wi_free_language_is_paused' ) && wi_free_language_is_paused( $wd ) ) {
		$paused_rows[] = $wi_pack;
	} elseif ( $wd && is_object( $wd ) && ! empty( $wd->webinar_status ) && 'draft' === $wd->webinar_status ) {
		$draft_rows[] = $wi_pack;
	} else {
		$published_rows[] = $wi_pack;
	}

	// Hand the campaign object back before the next one is loaded — the pack only keeps the
	// light values the list still needs (see $wi_release_campaign_data above).
	unset( $wd );
	$wi_release_campaign_data( $campaign_id );
}

$count_active  = count( $published_rows );
$count_paused  = count( $paused_rows );
$count_draft   = count( $draft_rows );
$count_all     = $count_active + $count_paused + $count_draft;
$count_unlinked = 0;
$count_no_sc    = 0;
if ( current_user_can( 'manage_options' ) && function_exists( 'wi_dashboard_intel_count_rows' ) ) {
	$count_unlinked = (int) wi_dashboard_intel_count_rows(
		array(
			'include_drafts' => true,
			'only_problem'   => 'not_linked',
		)
	);
	$count_no_sc = (int) wi_dashboard_intel_count_rows(
		array(
			'include_drafts' => true,
			'only_problems'  => array( 'no_shortcode', 'no_countdown' ),
		)
	);
} elseif ( function_exists( 'wi_sc_count_unlinked_rows' ) && current_user_can( 'manage_options' ) ) {
	$count_unlinked = (int) wi_sc_count_unlinked_rows( array() );
	if ( function_exists( 'wi_get_fallback_pages_without_sc' ) ) {
		$wi_no_sc_list = wi_get_fallback_pages_without_sc();
		$count_no_sc   = is_array( $wi_no_sc_list ) ? count( $wi_no_sc_list ) : 0;
	}
}

$wi_list_base = admin_url( 'admin.php?page=webinarignition-dashboard' );
$wi_create_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );
// #Create-Seite = KI-Agent (Tobias 2026-09-08): Der KI-Einstieg ist die Agent-Seite
// (webinarignition_agent). Wird der Agent nicht aktiviert, fällt er auf den klassischen
// Wizard zurück — der bleibt zusätzlich über die "step by step"-Links unten erreichbar.
$wi_create_agent_url = ( function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled() )
	? admin_url( 'admin.php?page=webinarignition_agent' )
	: $wi_create_url;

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

// #A1130 P4: batch funnel + lead counts once (avoid N× COUNT / wi_funnel_counts per row).
$wi_dashboard_funnel_counts = array();
$wi_dashboard_lead_counts   = array();
if ( function_exists( 'wi_funnel_counts_batch' ) ) {
	$wi_campaign_tables = array();
	foreach ( array_merge( $published_rows, $paused_rows, $draft_rows ) as $pack ) {
		$row_id = isset( $pack['row']->ID ) ? (int) $pack['row']->ID : ( isset( $pack['row']->id ) ? (int) $pack['row']->id : 0 );
		if ( $row_id < 1 ) {
			continue;
		}
		$wi_campaign_tables[ $row_id ] = ! empty( $pack['is_auto'] ) ? 'evergreen' : 'live';
	}
	$wi_dashboard_funnel_counts = wi_funnel_counts_batch( $wi_campaign_tables );
	// #A1471: raw lead count for the dashboard header (no admin-test filter),
	// separate from wi_funnel_counts_batch which excludes admin-test leads.
	$wi_by_table = array(
		'live'      => array(),
		'evergreen' => array(),
	);
	foreach ( $wi_campaign_tables as $cid => $kind ) {
		$cid = absint( $cid );
		if ( $cid < 1 ) {
			continue;
		}
		$bucket = ( 'evergreen' === $kind ) ? 'evergreen' : 'live';
		$wi_by_table[ $bucket ][] = $cid;
	}
	foreach ( array( 'live' => $wpdb->prefix . 'webinarignition_leads', 'evergreen' => $wpdb->prefix . 'webinarignition_leads_evergreen' ) as $kind => $tbl ) {
		$ids = array_values( array_unique( array_map( 'absint', $wi_by_table[ $kind ] ) ) );
		if ( empty( $ids ) ) {
			continue;
		}
		$ph = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$raw = $wpdb->get_results(
			$wpdb->prepare( "SELECT app_id, COUNT(*) AS c FROM `{$tbl}` WHERE app_id IN ({$ph}) GROUP BY app_id", $ids ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			ARRAY_A
		);
		if ( $raw ) {
			foreach ( $raw as $r ) {
				$wid = absint( $r['app_id'] );
				$wi_dashboard_lead_counts[ $wid ] = (int) $r['c'];
			}
		}
	}
	// Fallback: funnel registered count for campaigns without raw leads.
	foreach ( $wi_dashboard_funnel_counts as $cid => $fc ) {
		if ( ! isset( $wi_dashboard_lead_counts[ $cid ] ) ) {
			$wi_dashboard_lead_counts[ (int) $cid ] = isset( $fc['registered'] ) ? (int) $fc['registered'] : 0;
		}
	}
}
// "All" view: one flat list, newest work first — sort by last admin save timestamp
// (wi_campaign_admin_saved_at_*) with ID DESC as fallback for campaigns never re-saved.
$wi_all_sorted = array_merge( $published_rows, $paused_rows, $draft_rows );
usort(
	$wi_all_sorted,
	static function ( $a, $b ) {
		$aid = isset( $a['row']->ID ) ? (int) $a['row']->ID : ( isset( $a['row']->id ) ? (int) $a['row']->id : 0 );
		$bid = isset( $b['row']->ID ) ? (int) $b['row']->ID : ( isset( $b['row']->id ) ? (int) $b['row']->id : 0 );
		$at  = function_exists( 'wi_campaign_get_admin_saved_timestamp' ) ? (int) wi_campaign_get_admin_saved_timestamp( $aid ) : 0;
		$bt  = function_exists( 'wi_campaign_get_admin_saved_timestamp' ) ? (int) wi_campaign_get_admin_saved_timestamp( $bid ) : 0;
		if ( $at === $bt ) {
			return $bid <=> $aid;
		}
		return $bt <=> $at;
	}
);

if ( defined( 'WEBINARIGNITION_URL' ) && defined( 'WEBINARIGNITION_VERSION' ) && ! empty( $wi_dashboard_funnel_counts ) ) {
	wp_enqueue_style(
		'wi-funnel-chart',
		WEBINARIGNITION_URL . 'css/wi-funnel-chart.css',
		array(),
		WEBINARIGNITION_VERSION
	);
}
?>

<div class="wi-webinars-admin-toolbar">
	<div class="wi-webinars-admin-toolbar__row">
	<a href="<?php echo esc_url( $wi_create_agent_url ); ?>" class="button button-primary wi-webinars-admin-toolbar__add-new"><?php esc_html_e( 'Add New', 'webinar-ignition' ); ?></a>
	<?php if ( $show_tabs ) : ?>
	<ul class="subsubsub wi-webinars-admin-toolbar__tabs">
		<li class="all">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'all' ) ); ?>" class="<?php echo esc_attr( 'all' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'All', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_all ); ?>)</span>
			</a>
			<?php if ( $count_active > 0 || $count_paused > 0 || $count_draft > 0 || $count_unlinked > 0 || $count_no_sc > 0 ) : ?>
				|
			<?php endif; ?>
		</li>
		<?php if ( $count_active > 0 ) : ?>
		<li class="wi-view-active">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'active' ) ); ?>" class="<?php echo esc_attr( 'active' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'Active', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_active ); ?>)</span>
			</a>
			<?php if ( $count_paused > 0 || $count_draft > 0 || $count_unlinked > 0 || $count_no_sc > 0 ) : ?>|<?php endif; ?>
		</li>
		<?php endif; ?>
		<?php if ( $count_paused > 0 ) : ?>
		<li class="wi-view-paused">
			<a href="<?php echo esc_url( $wi_webinar_tab_url( 'paused' ) ); ?>" class="<?php echo esc_attr( 'paused' === $wi_view ? 'current' : '' ); ?>">
				<?php esc_html_e( 'Paused', 'webinar-ignition' ); ?>
				<span class="count">(<?php echo esc_html( (string) $count_paused ); ?>)</span>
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
	</div>
	</div>

<div class="wi-webinars-page-heading wi-webinars-page-heading--list-hero" role="region" aria-label="<?php esc_attr_e( 'Webinar list overview', 'webinar-ignition' ); ?>">
	<span class="wi-webinars-page-heading__icon"><i class="icon-globe"></i></span>
	<span class="wi-webinars-page-heading__text"><?php esc_html_e( 'MANAGE ALL OF YOUR WEBINARS:', 'webinar-ignition' ); ?></span>
</div>

<?php
/* KI-Hinweis fuer Betreiber, die schon Webinare haben (Tobias 2026-10-20).
 *
 * Der Leerzustand weiter unten hat laengst einen KI-Einstieg; wer aber Webinare hat, sieht ihn
 * nie — und genau die 140+ Freemius- und 80+ wp.org-Installationen sind die Zielgruppe: sie
 * kennen die Oberflaeche, ihre Daten liegen hier. Der Link traegt denselben UTM-Satz wie die
 * Seite "AI connection", zusaetzlich utm_content=dashboard, damit die Platzierung messbar ist.
 * Einmal ausblendbar (User-Meta), damit er nicht nervt.
 */
$wi_mcp_hint_hidden = (bool) get_user_meta( get_current_user_id(), 'wi_mcp_hint_dismissed', true );
if ( current_user_can( 'manage_options' ) && ! $wi_mcp_hint_hidden && (int) $count_all > 0 ) :
	$wi_mcp_hint_url = 'https://mcp.webinarignition.com/?utm_source=plugin&utm_medium=wp_admin&utm_campaign=mcp&src=plugin&utm_content=dashboard';
	?>
	<div class="notice notice-info inline wi-ai-hint" style="margin:12px 0 16px;padding:10px 12px">
		<p style="margin:0 0 6px">
			<strong><?php esc_html_e( 'Build your next webinar in your own AI chat.', 'webinar-ignition' ); ?></strong>
			<?php esc_html_e( 'The assistant asks, you answer — the webinar lands on this site. Claude and ChatGPT both work; no password is shared.', 'webinar-ignition' ); ?>
		</p>
		<p style="margin:0">
			<a class="button button-secondary" href="<?php echo esc_url( $wi_mcp_hint_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Connect Claude or ChatGPT', 'webinar-ignition' ); ?></a>
			<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wi_mcp_hint_dismiss' ), 'wi_mcp_hint_dismiss' ) ); ?>" style="margin-left:10px;vertical-align:middle"><?php esc_html_e( 'Don’t show again', 'webinar-ignition' ); ?></a>
		</p>
	</div>
<?php endif; ?>

<?php if ( function_exists( 'wi_free_language_is_free' ) && wi_free_language_is_free() ) : ?>
<?php
$wi_active_lang     = wi_free_language_get_active();
$wi_active_lang_name = wi_free_language_get_name( $wi_active_lang );
$wi_translations    = $wi_dashboard_translations;
if ( empty( $wi_translations ) && function_exists( 'wp_get_available_translations' ) ) {
	$wi_translations = wp_get_available_translations();
}
$wi_free_lang_options = array( 'en_US' => 'English' );
foreach ( $wi_translations as $wi_code => $wi_t ) {
	$wi_free_lang_options[ $wi_code ] = isset( $wi_t['native_name'] ) ? $wi_t['native_name'] : $wi_code;
}
$wi_lang_pending = function_exists( 'wi_free_language_decision_pending' ) && wi_free_language_decision_pending();
$wi_lang_counts  = $wi_lang_pending && function_exists( 'wi_free_language_published_locales' )
	? wi_free_language_published_locales()
	: array();
?>
<?php if ( $wi_lang_pending ) : ?>
<div class="wi-free-language-gate" style="background:#fff8e5;border:1px solid #dba617;border-left-width:4px;border-radius:4px;padding:16px 20px;margin:12px 0;">
	<p style="margin:0 0 6px;font-weight:600;font-size:14px;">
		<?php esc_html_e( 'Please choose the language first', 'webinar-ignition' ); ?>
	</p>
	<p style="margin:0 0 12px;font-size:13px;line-height:1.5;max-width:70ch;">
		<?php esc_html_e( 'You have published webinars in several languages. In the free version only one language is active. Choose the language you want to keep active — webinars in the other languages are paused and remain saved. Webinar settings stay locked until you choose.', 'webinar-ignition' ); ?>
	</p>
	<ul style="margin:0 0 12px;font-size:13px;list-style:disc;padding-left:20px;">
		<?php foreach ( $wi_lang_counts as $wi_code => $wi_count ) : ?>
		<li>
			<strong><?php echo esc_html( wi_free_language_get_name( $wi_code ) ); ?></strong>
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of published webinars in that language */
					_n( '%d published webinar', '%d published webinars', (int) $wi_count, 'webinar-ignition' ),
					(int) $wi_count
				)
			);
			?>
		</li>
		<?php endforeach; ?>
	</ul>
	<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
		<label for="wi-free-lang-gate-select" style="font-size:13px;font-weight:600;">
			<?php esc_html_e( 'Active language:', 'webinar-ignition' ); ?>
		</label>
		<select id="wi-free-lang-gate-select" style="font-size:13px;padding:4px 8px;max-width:240px;" autocomplete="off">
			<?php foreach ( $wi_lang_counts as $wi_code => $wi_count ) : ?>
			<option value="<?php echo esc_attr( $wi_code ); ?>"><?php echo esc_html( wi_free_language_get_name( $wi_code ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="button" class="button button-primary" id="wi-free-lang-gate-apply">
			<?php esc_html_e( 'Apply language and continue', 'webinar-ignition' ); ?>
		</button>
		<span id="wi-free-lang-gate-status" style="font-size:13px;color:#666;display:none;"></span>
	</div>
</div>
<script>
jQuery(function($){
	$('#wi-free-lang-gate-apply').on('click', function(){
		var $btn = $(this), $sel = $('#wi-free-lang-gate-select'), $status = $('#wi-free-lang-gate-status');
		var locale = $sel.val();
		if ( ! locale ) { return; }
		$btn.prop('disabled', true);
		$status.show().text('<?php echo esc_js( __( 'Applying…', 'webinar-ignition' ) ); ?>');
		$.post( ajaxurl, {
			action: 'wi_free_language_switch',
			locale: locale,
			security: '<?php echo esc_js( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>'
		}, function( resp ) {
			if ( resp && resp.success ) {
				$status.text( resp.data.message );
				location.reload();
			} else {
				$btn.prop('disabled', false);
				$status.text( ( resp && resp.data && resp.data.message ) || '<?php echo esc_js( __( 'Error', 'webinar-ignition' ) ); ?>' );
			}
		}).fail(function(){
			$btn.prop('disabled', false);
			$status.text('<?php echo esc_js( __( 'Error while saving.', 'webinar-ignition' ) ); ?>');
		});
	});
});
</script>
<?php else : ?>
<div class="wi-free-language-bar" style="background:#f0f6fc;border:1px solid #c3d9e8;border-radius:4px;padding:12px 16px;margin:12px 0;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
	<span style="font-weight:600;font-size:13px;">
		<?php esc_html_e( 'Free: Aktive Sprache', 'webinar-ignition' ); ?>:
		<strong id="wi-free-active-lang-name"><?php echo esc_html( $wi_active_lang_name ); ?></strong>
	</span>
	<select id="wi-free-active-lang-switch" style="font-size:12px;padding:2px 6px;max-width:200px;" autocomplete="off">
		<?php foreach ( $wi_free_lang_options as $wi_code => $wi_name ) : ?>
		<option value="<?php echo esc_attr( $wi_code ); ?>" <?php selected( $wi_active_lang, $wi_code ); ?>><?php echo esc_html( $wi_name ); ?></option>
		<?php endforeach; ?>
	</select>
	<button type="button" class="button button-small" id="wi-free-lang-apply" style="font-size:12px;min-height:28px;"><?php esc_html_e( 'Wechseln', 'webinar-ignition' ); ?></button>
	<span id="wi-free-lang-status" style="font-size:12px;color:#666;display:none;"></span>
	<span style="font-size:11px;color:#888;margin-left:auto;">
		<?php esc_html_e( 'Webinare in anderen Sprachen werden beim Wechsel pausiert. Upgrade auf Plus für unbegrenzte Sprachen.', 'webinar-ignition' ); ?>
	</span>
</div>
<script>
jQuery(function($){
	var $btn = $('#wi-free-lang-apply');
	var $sel = $('#wi-free-active-lang-switch');
	var $status = $('#wi-free-lang-status');
	$btn.on('click', function(){
		var locale = $sel.val();
		var name = $sel.find('option:selected').text();
		if ( ! confirm( '<?php echo esc_js( __( 'Aktive Sprache wechseln? Veröffentlichte Webinare in anderen Sprachen werden pausiert.', 'webinar-ignition' ) ); ?>' ) ) {
			return;
		}
		$status.show().text( '<?php echo esc_js( __( 'Wechsle…', 'webinar-ignition' ) ); ?>' );
		$.post( ajaxurl, {
			action: 'wi_free_language_switch',
			locale: locale,
			security: '<?php echo esc_js( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>'
		}, function( resp ) {
			if ( resp.success ) {
				$status.text( resp.data.message );
				$('#wi-free-active-lang-name').text( name );
				setTimeout( function(){ location.reload(); }, 1500 );
			} else {
				$status.text( resp.data.message || '<?php echo esc_js( __( 'Fehler', 'webinar-ignition' ) ); ?>' );
			}
		}).fail( function(){
			$status.text( '<?php echo esc_js( __( 'Fehler beim Speichern.', 'webinar-ignition' ) ); ?>' );
		});
	});
});
</script>
<?php endif; ?>
<?php endif; ?>

<?php if ( function_exists( 'wi_free_language_is_free' ) && ! wi_free_language_is_free() && $count_paused > 0 ) : ?>
<div class="wi-free-language-bar" style="background:#f0f6fc;border:1px solid #c3d9e8;border-radius:4px;padding:12px 16px;margin:12px 0;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
	<span style="font-weight:600;font-size:13px;">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: number of paused webinars */
				_n( '%d webinar is still paused from the free language limit.', '%d webinars are still paused from the free language limit.', (int) $count_paused, 'webinar-ignition' ),
				(int) $count_paused
			)
		);
		?>
	</span>
	<button type="button" class="button button-primary button-small" id="wi-free-lang-restore-all" style="font-size:12px;min-height:28px;"><?php esc_html_e( 'Restore all', 'webinar-ignition' ); ?></button>
	<span id="wi-free-lang-restore-status" style="font-size:12px;color:#666;display:none;"></span>
</div>
<script>
jQuery(function($){
	$('#wi-free-lang-restore-all').on('click', function(){
		var $btn = $(this), $status = $('#wi-free-lang-restore-status');
		$btn.prop('disabled', true);
		$status.show().text('<?php echo esc_js( __( 'Restoring…', 'webinar-ignition' ) ); ?>');
		$.post( ajaxurl, {
			action: 'wi_free_language_restore_paused',
			security: '<?php echo esc_js( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>'
		}, function( resp ) {
			if ( resp && resp.success ) {
				$status.text( resp.data.message );
				setTimeout( function(){ location.reload(); }, 1200 );
			} else {
				$btn.prop('disabled', false);
				$status.text( ( resp && resp.data && resp.data.message ) || '<?php echo esc_js( __( 'Error', 'webinar-ignition' ) ); ?>' );
			}
		}).fail(function(){
			$btn.prop('disabled', false);
			$status.text('<?php echo esc_js( __( 'Error while saving.', 'webinar-ignition' ) ); ?>');
		});
	});
});
</script>
<?php endif; ?>

<?php
if ( current_user_can( 'manage_options' ) && function_exists( 'wi_dashboard_intel_card' ) && in_array( $wi_view, array( 'all', 'unlinked', 'no_sc', 'draft' ), true ) ) :
	$wi_intel_args = array(
		'include_drafts' => ( 'all' !== $wi_view ),
	);
	if ( 'unlinked' === $wi_view ) {
		$wi_intel_args['only_problem'] = 'not_linked';
	} elseif ( 'no_sc' === $wi_view ) {
		$wi_intel_args['only_problems'] = array( 'no_shortcode', 'no_countdown' );
	} elseif ( 'draft' === $wi_view ) {
		$wi_intel_args['only_drafts'] = true;
	}
	wi_dashboard_intel_card( $wi_intel_args );
endif;

// While the language choice is still pending, the webinar rows are locked: the host
// must pick a language before he can open any webinar again. The row partial reads
// this flag and renders a non-clickable, greyed row with a lock instead of a link.
$wi_list_locked = function_exists( 'wi_free_language_decision_pending' ) && wi_free_language_decision_pending();
?>

<div id="listapps" class="dashList wi-list-apps">

	<div class="wi-webinar-wrap">
		<?php if ( 'all' === $wi_view ) : ?>
			<?php foreach ( $wi_all_sorted as $pack ) : ?>
				<?php
				$wi_list_row    = $pack['row'];
				$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
				$wi_list_data   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_campaign_id ) : false;
				if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
					include $wi_dashboard_row_partial;
				}
				unset( $wi_list_data );
				$wi_release_campaign_data( $wi_campaign_id );
				?>
			<?php endforeach; ?>

		<?php elseif ( 'active' === $wi_view ) : ?>
			<?php if ( ! empty( $published_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-ok-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Published webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $published_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					$wi_list_data   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_campaign_id ) : false;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
					unset( $wi_list_data );
					$wi_release_campaign_data( $wi_campaign_id );
				}
				?>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No published webinars in this view.', 'webinar-ignition' ); ?></p>
			<?php endif; ?>

		<?php elseif ( 'paused' === $wi_view ) : ?>
			<?php if ( ! empty( $paused_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-pause" style="margin-right: 5px;"></i><?php esc_html_e( 'Paused webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $paused_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					$wi_list_data   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_campaign_id ) : false;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
					unset( $wi_list_data );
					$wi_release_campaign_data( $wi_campaign_id );
				}
				?>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'No paused webinars in this view.', 'webinar-ignition' ); ?></p>
			<?php endif; ?>

		<?php elseif ( 'draft' === $wi_view ) : ?>
			<?php if ( ! empty( $draft_rows ) ) : ?>
			<div class="dashHeaderListing" style="margin-top:8px;">
				<span><i class="icon-edit-sign" style="margin-right: 5px;"></i><?php esc_html_e( 'Draft webinars', 'webinar-ignition' ); ?></span>
			</div>
				<?php
				foreach ( $draft_rows as $pack ) {
					$wi_list_row    = $pack['row'];
					$wi_campaign_id = isset( $wi_list_row->ID ) ? (int) $wi_list_row->ID : (int) $wi_list_row->id;
					$wi_list_data   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_campaign_id ) : false;
					if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
						include $wi_dashboard_row_partial;
					}
					unset( $wi_list_data );
					$wi_release_campaign_data( $wi_campaign_id );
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

	<?php if ( 0 === $count_all ) : ?>
	<?php // #D1: first-visitor hero — no webinars yet. The one-sentence idea goes into the AI Agent. ?>
	<?php $wi_hero_agent_enabled = ( ! function_exists( 'wi_agent_is_enabled' ) || wi_agent_is_enabled() ); ?>
	<div class="wi-onboarding-hero" role="region" aria-label="<?php esc_attr_e( 'Create your first webinar', 'webinar-ignition' ); ?>">
		<?php if ( $wi_hero_agent_enabled ) : ?>
		<h2 class="wi-onboarding-hero__title"><?php esc_html_e( 'Build your first webinar in one sentence', 'webinar-ignition' ); ?></h2>
		<p class="wi-onboarding-hero__lead">
			<?php esc_html_e( 'Tell us what your webinar is about — the AI Agent drafts the registration page, reminder emails and the live room around it. You can edit everything afterwards.', 'webinar-ignition' ); ?>
		</p>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wi-onboarding-hero__form">
			<input type="hidden" name="page" value="webinarignition_agent" />
			<input type="text" name="wi_idea" class="wi-onboarding-hero__field" placeholder="<?php esc_attr_e( 'Your webinar in one sentence…', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Your webinar in one sentence', 'webinar-ignition' ); ?>" maxlength="300" autocomplete="off" />
			<button type="submit" class="button button-primary wi-onboarding-hero__submit"><?php esc_html_e( 'Create with the AI Agent', 'webinar-ignition' ); ?></button>
		</form>
		<div class="wi-onboarding-hero__secondary">
			<a href="<?php echo esc_url( $wi_create_url ); ?>"><?php esc_html_e( 'Build it step by step yourself', 'webinar-ignition' ); ?></a>
			<button type="button" class="wi-onboarding-hero__mcp-toggle" aria-expanded="false" aria-controls="wi-onboarding-hero-mcp">
				<?php esc_html_e( 'Create it in your own AI chat (Claude / ChatGPT)', 'webinar-ignition' ); ?>
			</button>
		</div>
		<div class="wi-onboarding-hero__mcp" id="wi-onboarding-hero-mcp" hidden>
			<?php esc_html_e( 'You can also connect WebinarIgnition to your own AI chat over MCP: your site stays on WordPress, and the assistant builds and edits the webinar for you from your chat. Note on ChatGPT: MCP works only on paid plans, and write access there is not clearly available — Claude is the clean path.', 'webinar-ignition' ); ?>
			<a href="https://mcp.webinarignition.com/?utm_source=plugin&utm_medium=wp_admin&utm_campaign=mcp&src=plugin&utm_content=first-run" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See mcp.webinarignition.com for details', 'webinar-ignition' ); ?></a>
		</div>
		<script>
		(function () {
			var toggle = document.querySelector( '.wi-onboarding-hero__mcp-toggle' );
			var box = document.getElementById( 'wi-onboarding-hero-mcp' );
			if ( ! toggle || ! box ) { return; }
			toggle.addEventListener( 'click', function () {
				var open = box.hidden;
				box.hidden = ! open;
				toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			} );
		})();
		</script>
		<?php else : ?>
		<?php // AI Agent disabled on this site — the hero CTA must not point at a dead admin page. ?>
		<h2 class="wi-onboarding-hero__title"><?php esc_html_e( 'Create your webinar', 'webinar-ignition' ); ?></h2>
		<p class="wi-onboarding-hero__lead">
			<?php esc_html_e( 'Pick a type, add a title and date, we handle the rest.', 'webinar-ignition' ); ?>
		</p>
		<p class="wi-onboarding-hero__actions">
			<a class="button button-primary wi-onboarding-hero__submit" href="<?php echo esc_url( $wi_create_url ); ?>">
				<?php esc_html_e( 'Build it step by step yourself', 'webinar-ignition' ); ?>
			</a>
		</p>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>

<br clear="left">
