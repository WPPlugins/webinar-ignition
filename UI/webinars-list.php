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

// Der Listen-Index (inc/wi-campaign-index.php) entscheidet ueber Reihenfolge, Bucket, Suche
// und Zaehler, damit die Liste nicht mehr alle Kampagnen laden muss. Fehlt die Datei, wird
// sie hier nachgeladen (gleiches Muster wie der Router oben), statt die Seite mit einem
// fatalen Fehler zu beenden.
if ( ! function_exists( 'wi_campaign_index_query' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	require_once WEBINARIGNITION_PATH . 'inc/wi-campaign-index.php';
}

$wi_q        = isset( $_GET['wi_q'] ) && is_scalar( $_GET['wi_q'] ) ? sanitize_text_field( wp_unslash( $_GET['wi_q'] ) ) : '';
$wi_page_no  = isset( $_GET['wi_p'] ) && is_scalar( $_GET['wi_p'] ) ? max( 1, absint( wp_unslash( $_GET['wi_p'] ) ) ) : 1;
$wi_per_page = 20;

// Gezeichnet werden nur die Kampagnen dieser Seite. counts und lang_counts gelten fuer alle
// Kampagnen, damit die Reiter und die Sprachleiste ihre Gesamtzahlen behalten.
$wi_index_data = wi_campaign_index_query(
	array(
		'view'     => $wi_view,
		'q'        => $wi_q,
		'page'     => $wi_page_no,
		'per_page' => $wi_per_page,
	)
);

$wi_page_ids = isset( $wi_index_data['ids'] ) ? (array) $wi_index_data['ids'] : array();
$wi_entries  = isset( $wi_index_data['entries'] ) ? (array) $wi_index_data['entries'] : array();
$wi_total    = isset( $wi_index_data['total'] ) ? (int) $wi_index_data['total'] : 0;
$wi_counts   = isset( $wi_index_data['counts'] ) ? (array) $wi_index_data['counts'] : array();
// Die Abfrage begrenzt eine zu grosse Seitenzahl auf die letzte Seite mit Zeilen. Der
// tatsaechliche Wert kommt zurueck, damit Zurueck und Weiter dazu passen.
$wi_page_no = isset( $wi_index_data['page'] ) ? max( 1, (int) $wi_index_data['page'] ) : $wi_page_no;
// Pausierte Webinare je Sprache (Tobias 2026-11-09): die Leiste nennt die Zahl, die
// Erklaerung dahinter die Sprachen. Die Zaehlung kommt jetzt aus dem Index, dafuer muss kein
// Datenobjekt mehr geladen werden.
$wi_paused_lang_counts = isset( $wi_index_data['lang_counts'] ) ? (array) $wi_index_data['lang_counts'] : array();

$count_all    = isset( $wi_counts['all'] ) ? (int) $wi_counts['all'] : 0;
$count_active = isset( $wi_counts['active'] ) ? (int) $wi_counts['active'] : 0;
$count_paused = isset( $wi_counts['paused'] ) ? (int) $wi_counts['paused'] : 0;
$count_draft  = isset( $wi_counts['draft'] ) ? (int) $wi_counts['draft'] : 0;

// Die Ansichten unlinked und no_sc zeichnen ihre Zeilen aus der Intel-Karte, nicht aus dem
// Index. Fuer sie wird nichts geladen und nichts geblaettert.
if ( ! in_array( $wi_view, array( 'all', 'active', 'paused', 'draft' ), true ) ) {
	$wi_page_ids = array();
	$wi_entries  = array();
	$wi_total    = 0;
}

// Die Tabellenzeilen der sichtbaren Seite in EINEM Zug, nicht alle 277.
$wi_rows_by_id = function_exists( 'wi_campaign_index_rows' ) ? wi_campaign_index_rows( $wi_page_ids ) : array();

// Gezeichnet wird nur, was es noch gibt: verschwindet eine Kampagne zwischen Index und
// Abruf, fehlt ihre Tabellenzeile und die Schleife ueberspringt sie. Gezaehlt wird deshalb
// hier schon, was wirklich gezeichnet wird, damit der Fuss nicht "20 of 277 loaded" sagt,
// wenn 19 dastehen, und der Leertext an dieselbe Zahl haengt.
$wi_drawn_count = 0;
foreach ( $wi_page_ids as $wi_drawn_row_id ) {
	if ( isset( $wi_rows_by_id[ (int) $wi_drawn_row_id ] ) ) {
		$wi_drawn_count++;
	}
}
unset( $wi_drawn_row_id );

$count_unlinked = 0;
$count_no_sc    = 0;
if ( current_user_can( 'manage_options' ) && function_exists( 'wi_dashboard_intel_collect_rows' ) ) {
	// One collection for both counters (2026-11-09): two separate calls walked every campaign
	// page twice, and each walk costs seconds on a site with more than a thousand pages.
	$wi_intel_rows = wi_dashboard_intel_collect_rows(
		array(
			'include_drafts' => true,
		)
	);
	foreach ( (array) $wi_intel_rows as $wi_intel_row ) {
		$wi_intel_problem = isset( $wi_intel_row['problem'] ) ? (string) $wi_intel_row['problem'] : '';
		if ( 'not_linked' === $wi_intel_problem ) {
			$count_unlinked++;
		} elseif ( 'no_shortcode' === $wi_intel_problem || 'no_countdown' === $wi_intel_problem ) {
			$count_no_sc++;
		}
	}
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
$wi_webinar_tab_url = static function ( $view ) use ( $wi_list_base, $wi_q ) {
	// Die Suche geht mit (Tobias 2026-11-10): wer filtert und dann die Ansicht wechselt,
	// will denselben Filter sehen, nicht wieder alle Zeilen.
	$args = array();
	if ( 'all' !== $view ) {
		$args['wi_view'] = $view;
	}
	if ( '' !== $wi_q ) {
		$args['wi_q'] = $wi_q;
	}
	return esc_url( empty( $args ) ? $wi_list_base : add_query_arg( $args, $wi_list_base ) );
};

/**
 * Build a page link for the webinar list (Suche und Ansicht bleiben erhalten).
 *
 * @param int $page Zielseite, ab 1.
 * @return string Escaped admin URL.
 */
$wi_list_page_url = static function ( $page ) use ( $wi_list_base, $wi_view, $wi_q ) {
	$args = array( 'wi_p' => max( 1, (int) $page ) );
	if ( 'all' !== $wi_view ) {
		$args['wi_view'] = $wi_view;
	}
	if ( '' !== $wi_q ) {
		$args['wi_q'] = $wi_q;
	}
	return esc_url( add_query_arg( $args, $wi_list_base ) );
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
// Seit dem Listen-Index gilt das nur noch fuer die sichtbaren Zeilen dieser Seite, nicht fuer
// alle Kampagnen: die Zahlen der anderen Seiten werden nicht gezeichnet.
$wi_dashboard_funnel_counts = array();
$wi_dashboard_lead_counts   = array();
if ( function_exists( 'wi_funnel_counts_batch' ) && ! empty( $wi_page_ids ) ) {
	$wi_campaign_tables = array();
	foreach ( $wi_page_ids as $wi_page_row_id ) {
		$row_id = (int) $wi_page_row_id;
		if ( $row_id < 1 ) {
			continue;
		}
		$wi_kind = ( isset( $wi_entries[ $row_id ]['auto'] ) && ! empty( $wi_entries[ $row_id ]['auto'] ) ) ? 'evergreen' : 'live';
		$wi_campaign_tables[ $row_id ] = $wi_kind;
		// The chart partial addresses a campaign by its record id ($campaign_id), the list by
		// the post id. Both spaces point at the same numbers, so the batch must know both, or
		// every row recomputes its lifetime counts on its own (measured 2026-11-09: 105 of 276
		// rows fell back, each with six lead-table counts).
		if ( isset( $wi_rows_by_id[ $row_id ]->id ) && (int) $wi_rows_by_id[ $row_id ]->id > 0 && (int) $wi_rows_by_id[ $row_id ]->id !== $row_id ) {
			$wi_campaign_tables[ (int) $wi_rows_by_id[ $row_id ]->id ] = $wi_kind;
		}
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
// "All" view: one flat list, newest work first. Die Reihenfolge kommt jetzt aus dem Index
// (saved absteigend, ID absteigend als Gleichstand), damit sie ohne usort ueber alle
// Kampagnen auskommt.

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
	<?php // Zwei Wege statt "Neu hinzufuegen" (Tobias 2026-11-09): links der Schritt fuer
	// Schritt, rechts der Satz an die KI. Im leeren Zustand steht keine Taste hier, dort
	// ist die Satz-Karte der Einstieg, und zwei Wege oben waeren doppelt. ?>
	<?php if ( $count_all > 0 ) : ?>
	<span class="wi-webinars-admin-toolbar__create">
		<a href="<?php echo esc_url( $wi_create_url ); ?>" class="button wi-webinars-admin-toolbar__create-manual"><?php esc_html_e( 'Create manually', 'webinar-ignition' ); ?></a>
		<?php if ( function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled() ) : ?>
		<?php
		// "Create with AI" heisst: ein NEUES Webinar (Tobias 2026-11-10). Ohne wi_idea_new
		// oeffnete der Knopf den Agenten mit dem zuletzt angefangenen Entwurf, also passierte
		// scheinbar nichts. Derselbe Marker, den das Mikrofon der Ideen-Karte setzt.
		$wi_create_ai_url = add_query_arg( 'wi_idea_new', '1', $wi_create_agent_url );
		?>
		<a href="<?php echo esc_url( $wi_create_ai_url ); ?>" class="button button-primary wi-webinars-admin-toolbar__create-ai"><?php esc_html_e( 'Create with AI', 'webinar-ignition' ); ?></a>
		<?php endif; ?>
	</span>
	<?php endif; ?>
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
	<?php
	// ChatGPT-Einstieg in der Werkzeugzeile (Tobias 2026-11-10): er stand zugeklappt als Fuss
	// unter der Liste und rutschte mit jedem Nachladen weiter nach unten, also genau dorthin,
	// wo ihn niemand mehr sieht. Jetzt steht er oben in der Zeile neben der Suche, mit einem i
	// fuer den Nutzen: wer ChatGPT schon nutzt, bringt Stil und hinterlegte Informationen mit
	// und kommt schneller bei einem Entwurf an, der zu ihm passt. Jeder ausgehende Link traegt
	// Tracking (utm_* + src), damit die Platzierung in /api/stats/sources messbar ist.
	if ( $count_all > 0 ) :
		$wi_connect_track_bar   = array(
			'utm_source'   => 'plugin',
			'utm_medium'   => 'in_app',
			'utm_campaign' => 'chatgpt_connect',
			'src'          => 'webinars-list-toolbar-chatgpt',
		);
		$wi_connect_chatgpt_bar = add_query_arg( $wi_connect_track_bar, 'https://chatgpt.com/plugins/plugin_asdk_app_6ad54476e09c8191b4efbf5b9e0ff96c' );
		// Claude bekommt Name und Adresse vorausgefuellt: der Dialog "Add custom connector"
		// oeffnet sich fertig, der Host muss nur noch speichern (claude.com/docs gelesen 2026-10-19).
		$wi_connect_invite_bar  = add_query_arg(
			array(
				'utm_source'   => 'plugin',
				'utm_medium'   => 'in_app',
				'utm_campaign' => 'chatgpt_connect',
				'src'          => 'webinars-list-toolbar-claude',
			),
			'https://mcp.webinarignition.com/'
		);
		$wi_connect_claude_bar  = 'https://claude.ai/customize/connectors?modal=add-custom-connector'
			. '&connectorName=WebinarIgnition'
			. '&connectorUrl=' . rawurlencode( $wi_connect_invite_bar );
		// Der dritte Weg ohne Connector: der eingebaute Agent dieser Seite, frisches Webinar.
		$wi_connect_agent_bar   = function_exists( 'wi_agent_is_enabled' ) && wi_agent_is_enabled()
			? add_query_arg( 'wi_idea_new', '1', admin_url( 'admin.php?page=webinarignition_agent' ) )
			: '';
		?>
	<details class="wi-toolbar-connect" id="wi-toolbar-connect">
		<summary class="wi-toolbar-connect__summary">
			<span class="dashicons dashicons-format-chat wi-toolbar-connect__icon" aria-hidden="true"></span>
			<span class="wi-toolbar-connect__label"><?php esc_html_e( 'Connect your AI chat', 'webinar-ignition' ); ?></span>
			<span class="wi-toolbar-connect__info" aria-hidden="true">i</span>
		</summary>
		<div class="wi-toolbar-connect__panel">
			<p class="wi-toolbar-connect__lead"><?php esc_html_e( 'Your AI chat already holds your style, your audience and the details you gave it. WebinarIgnition comes in as one more instrument in that orchestra. The webinar draft lands closer to what you meant, and nothing is created without your OK.', 'webinar-ignition' ); ?></p>
			<p class="wi-toolbar-connect__links">
				<a class="button button-small" href="<?php echo esc_url( $wi_connect_chatgpt_bar ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Connect with ChatGPT', 'webinar-ignition' ); ?></a>
				<a class="button button-small" href="<?php echo esc_url( $wi_connect_claude_bar ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Connect with Claude', 'webinar-ignition' ); ?></a>
				<?php if ( '' !== $wi_connect_agent_bar ) : ?>
				<a href="<?php echo esc_url( $wi_connect_agent_bar ); ?>"><?php esc_html_e( 'Use the agent on this page', 'webinar-ignition' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
	</details>
	<?php endif; ?>
	<?php
	// Suche als echtes GET-Formular (Tobias 2026-11-10): sie funktioniert ohne JavaScript,
	// die Seite bleibt die Admin-Seite, und die Ansicht geht mit, damit die Suche nicht
	// stillschweigend auf "all" springt.
	// Das Feld steht nur in den vier Ansichten, deren Zeilen aus dem Index kommen: nur dort
	// filtert wi_campaign_index_query() nach Name und appname. In "Unlinked SC" und
	// "No shortcode" kommen die Zeilen aus der Intel-Karte, dort wuerde Tippen sichtbar
	// nichts tun.
	// Sie wird trotzdem immer gezeichnet und in den beiden Ansichten nur versteckt (Tobias
	// 2026-11-10): beim Wechsel ohne Neuladen gibt es sonst kein Feld, in das man zurueck
	// tippen koennte, sobald man wieder in All/Active/Draft steht.
	if ( $count_all > 0 ) :
		$wi_search_hidden = ! in_array( $wi_view, array( 'all', 'active', 'paused', 'draft' ), true );
		$wi_search_reset_url = remove_query_arg(
			'wi_q',
			'all' === $wi_view ? $wi_list_base : add_query_arg( 'wi_view', $wi_view, $wi_list_base )
		);
		?>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wi-webinars-admin-toolbar__search" role="search"<?php echo $wi_search_hidden ? ' hidden' : ''; ?>>
		<input type="hidden" name="page" value="webinarignition-dashboard" />
		<?php if ( 'all' !== $wi_view ) : ?>
		<input type="hidden" name="wi_view" value="<?php echo esc_attr( $wi_view ); ?>" />
		<?php endif; ?>
		<label class="screen-reader-text" for="wi-webinars-search-q"><?php esc_html_e( 'Search', 'webinar-ignition' ); ?></label>
		<input type="search" id="wi-webinars-search-q" name="wi_q" value="<?php echo esc_attr( $wi_q ); ?>" placeholder="<?php esc_attr_e( 'Search', 'webinar-ignition' ); ?>" autocomplete="off" maxlength="100" />
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'webinar-ignition' ); ?></button>
		<a class="wi-webinars-admin-toolbar__search-reset" href="<?php echo esc_url( $wi_search_reset_url ); ?>"<?php echo '' === $wi_q ? ' hidden' : ''; ?>><?php esc_html_e( 'Show all', 'webinar-ignition' ); ?></a>
	</form>
	<?php endif; ?>
	</div>
	</div>

<?php // Die Zeile "MANAGE ALL OF YOUR WEBINARS:" steht nur, wenn es etwas zu verwalten gibt
// (Tobias 2026-11-09). Im leeren Zustand war sie weiss auf Creme, also unsichtbar, und
// sagte ohne Webinar nichts. ?>
<?php if ( $count_all > 0 ) : ?>
<div class="wi-webinars-page-heading wi-webinars-page-heading--list-hero" role="region" aria-label="<?php esc_attr_e( 'Webinar list overview', 'webinar-ignition' ); ?>">
	<span class="wi-webinars-page-heading__icon"><i class="icon-globe"></i></span>
	<span class="wi-webinars-page-heading__text"><?php esc_html_e( 'MANAGE ALL OF YOUR WEBINARS:', 'webinar-ignition' ); ?></span>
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
		<?php esc_html_e( 'You have published webinars in several languages. In the free version only one language is active. Choose the language you want to keep active, webinars in the other languages are paused and remain saved. Webinar settings stay locked until you choose.', 'webinar-ignition' ); ?>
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
<?php elseif ( $count_paused > 0 ) : ?>
<?php
// Pausierte Webinare je Sprache, nur fuer die Erklaerung hinter dem i (Tobias 2026-11-09).
// Die Meldung selbst nennt keine Sprache, damit sie bei fuenf Sprachen nicht ausufert.
$wi_paused_lang_parts = array();
arsort( $wi_paused_lang_counts );
foreach ( $wi_paused_lang_counts as $wi_paused_locale => $wi_paused_n ) {
	// "English (2), Español (1)": Sprachname zuerst, Zahl in Klammern. Kein "auf Englisch",
	// weil der Sprachname der Eigenname ist (English, Español) und in keinem Satz etwas
	// anderes danach verlangt (Tobias 2026-11-09).
	$wi_paused_lang_parts[] = sprintf(
		/* translators: 1: language name, 2: number of paused webinars, e.g. "English (2)" */
		__( '%1$s (%2$d)', 'webinar-ignition' ),
		wi_free_language_get_name( $wi_paused_locale ),
		(int) $wi_paused_n
	);
}
?>
<div class="wi-free-language-bar">
	<span class="wi-free-language-bar__state">
		<span class="wi-free-language-bar__icon" aria-hidden="true"><i class="icon-globe"></i></span>
		<label for="wi-free-active-lang-switch"><?php esc_html_e( 'Active language:', 'webinar-ignition' ); ?></label>
		<select id="wi-free-active-lang-switch" autocomplete="off">
			<?php foreach ( $wi_free_lang_options as $wi_code => $wi_name ) : ?>
			<option value="<?php echo esc_attr( $wi_code ); ?>" <?php selected( $wi_active_lang, $wi_code ); ?>><?php echo esc_html( $wi_name ); ?></option>
			<?php endforeach; ?>
		</select>
		<button type="button" class="button button-small" id="wi-free-lang-apply"><?php esc_html_e( 'Switch', 'webinar-ignition' ); ?></button>
		<span id="wi-free-lang-status" class="wi-free-language-bar__status" style="display:none;"></span>
	</span>
	<span class="wi-free-language-bar__note">
		<?php
		echo esc_html(
			sprintf(
				/* translators: %d: number of paused webinars */
				_n( '%d webinar in another language is paused', '%d webinars in other languages are paused', (int) $count_paused, 'webinar-ignition' ),
				(int) $count_paused
			)
		);
		?>
		<button type="button" class="wi-free-language-bar__info" id="wi-free-lang-info-toggle" aria-expanded="false" aria-controls="wi-free-lang-info" aria-label="<?php esc_attr_e( 'Why is that so?', 'webinar-ignition' ); ?>">i</button>
	</span>
	<a class="wi-free-language-bar__upgrade" href="<?php echo esc_url( defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ? WEBINARIGNITION_UPGRADE_LINK : admin_url( 'admin.php?page=webinarignition-dashboard-pricing' ) ); ?>"><?php esc_html_e( 'Upgrade to Plus for unlimited languages', 'webinar-ignition' ); ?></a>
	<div class="wi-free-language-bar__pop" id="wi-free-lang-info" hidden>
		<p><?php esc_html_e( 'Every webinar has a language. In the free version only one language is active at a time: webinars in that language run as usual, webinars in any other language are paused.', 'webinar-ignition' ); ?></p>
		<?php if ( ! empty( $wi_paused_lang_parts ) ) : ?>
		<p class="wi-free-language-bar__pop-dim">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: comma separated list like "English (2), Español (1)" */
					__( 'Paused: %s.', 'webinar-ignition' ),
					implode( ', ', $wi_paused_lang_parts )
				)
			);
			?>
		</p>
		<?php endif; ?>
		<p><?php esc_html_e( 'To keep two languages active at the same time, you need Plus.', 'webinar-ignition' ); ?></p>
	</div>
</div>
<script>
jQuery(function($){
	var $btn = $('#wi-free-lang-apply');
	var $sel = $('#wi-free-active-lang-switch');
	var $status = $('#wi-free-lang-status');
	var $infoBtn = $('#wi-free-lang-info-toggle');
	var $info = $('#wi-free-lang-info');
	function wiFreeInfoSet( open ) {
		$info.prop( 'hidden', ! open );
		$infoBtn.attr( 'aria-expanded', open ? 'true' : 'false' );
	}
	$infoBtn.on( 'click', function( e ) {
		e.preventDefault();
		wiFreeInfoSet( $info.prop( 'hidden' ) );
	} );
	$( document ).on( 'keydown', function( e ) {
		if ( 'Escape' === e.key && ! $info.prop( 'hidden' ) ) {
			wiFreeInfoSet( false );
			$infoBtn.trigger( 'focus' );
		}
	} );
	$btn.on('click', function(){
		var locale = $sel.val();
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
// Eigener Rahmen (Tobias 2026-11-10): beim Wechsel der Ansicht ohne Neuladen wird nur diese
// Karte und die Liste ausgetauscht. Das Skript findet den Rahmen ueber #wi-list-intel, auch
// wenn die neue Ansicht keine Karte hat (dann wird er leer).
?>
<div id="wi-list-intel" class="wi-list-intel">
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
?>
</div>

<?php
// While the language choice is still pending, the webinar rows are locked: the host
// must pick a language before he can open any webinar again. The row partial reads
// this flag and renders a non-clickable, greyed row with a lock instead of a link.
$wi_list_locked = function_exists( 'wi_free_language_decision_pending' ) && wi_free_language_decision_pending();

// Nur zeichnen, wenn diese Ansicht wirklich Zeilen hat (Tobias 2026-11-09). Vorher stand
// der leere Kasten (.wi-webinar-wrap mit Rand und Schatten) auch ohne Webinar da: eine
// leere Zeile zwischen Sprachleiste und Satz-Karte, die wie ein Fehler aussah.
$wi_view_has_rows = false;
if ( 'all' === $wi_view ) {
	$wi_view_has_rows = $count_all > 0;
} elseif ( 'active' === $wi_view ) {
	$wi_view_has_rows = $count_active > 0;
} elseif ( 'paused' === $wi_view ) {
	$wi_view_has_rows = $count_paused > 0;
} elseif ( 'draft' === $wi_view ) {
	$wi_view_has_rows = $count_draft > 0;
}

// Kopfzeile und Leertext je Ansicht. Die "All"-Ansicht hat keine Kopfzeile, sie zeigt eine
// flache Liste. Die Texte sind dieselben wie vorher; sie stehen jetzt in Variablen, weil alle
// vier Ansichten durch dieselbe Schleife laufen (gezeichnet wird nur noch die aktuelle Seite).
$wi_view_heading_icon  = '';
$wi_view_heading_label = '';
$wi_view_empty_text    = '';
if ( 'active' === $wi_view ) {
	$wi_view_heading_icon  = 'icon-ok-sign';
	$wi_view_heading_label = __( 'Published webinars', 'webinar-ignition' );
	$wi_view_empty_text    = __( 'No published webinars in this view.', 'webinar-ignition' );
} elseif ( 'paused' === $wi_view ) {
	$wi_view_heading_icon  = 'icon-pause';
	$wi_view_heading_label = __( 'Paused webinars', 'webinar-ignition' );
	$wi_view_empty_text    = __( 'No paused webinars in this view.', 'webinar-ignition' );
} elseif ( 'draft' === $wi_view ) {
	$wi_view_heading_icon  = 'icon-edit-sign';
	$wi_view_heading_label = __( 'Draft webinars', 'webinar-ignition' );
	$wi_view_empty_text    = __( 'No draft webinars in this view.', 'webinar-ignition' );
}
?>

<div id="listapps" class="dashList wi-list-apps<?php echo 0 === $count_all ? ' wi-list-apps--empty' : ''; ?>" data-wi-webinars-list="1" data-wi-total="<?php echo esc_attr( (string) $wi_total ); ?>" data-wi-loaded="<?php echo esc_attr( (string) $wi_drawn_count ); ?>" data-wi-per-page="<?php echo esc_attr( (string) $wi_per_page ); ?>" data-wi-page="<?php echo esc_attr( (string) $wi_page_no ); ?>" data-wi-view="<?php echo esc_attr( $wi_view ); ?>" data-wi-q="<?php echo esc_attr( $wi_q ); ?>">

	<?php if ( $wi_view_has_rows ) : ?>
	<div class="wi-webinar-wrap">
		<?php if ( '' !== $wi_view_heading_label ) : ?>
		<div class="dashHeaderListing" style="margin-top:8px;">
			<span><i class="<?php echo esc_attr( $wi_view_heading_icon ); ?>" style="margin-right: 5px;"></i><?php echo esc_html( $wi_view_heading_label ); ?></span>
		</div>
		<?php endif; ?>
		<?php
		// Eine Schleife fuer alle vier Ansichten: die IDs kommen aus dem Index (schon nach
		// Ansicht gefiltert und auf diese Seite geschnitten), die Tabellenzeile aus dem einen
		// SELECT dieser Seite, das Datenobjekt nur fuer diese eine Zeile.
		// Vor der Schleife: beide Zeilen-Prefixe je sichtbarer Kampagne in einer Abfrage
		// vorholen, damit die Anzeige nicht je Zeile zweimal die Options-Tabelle absucht.
		if ( function_exists( 'wi_bridge_sales_prime' ) && ! empty( $wi_page_ids ) ) {
			$wi_bridge_prefixes = array();
			foreach ( $wi_page_ids as $wi_prime_row_id ) {
				$wi_prime_row_id      = (int) $wi_prime_row_id;
				$wi_bridge_prefixes[] = 'wi_bridge_sale_' . $wi_prime_row_id . '_';
				$wi_bridge_prefixes[] = 'wi_bridge_refund_' . $wi_prime_row_id . '_';
			}
			wi_bridge_sales_prime( $wi_bridge_prefixes );
			unset( $wi_bridge_prefixes, $wi_prime_row_id );
		}
		foreach ( $wi_page_ids as $wi_row_id ) :
			$wi_row_id = (int) $wi_row_id;
			if ( ! isset( $wi_rows_by_id[ $wi_row_id ] ) ) {
				continue;
			}
			$wi_list_row    = $wi_rows_by_id[ $wi_row_id ];
			$wi_campaign_id = $wi_row_id;
			$wi_list_data   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_campaign_id ) : false;
			if ( $wi_dashboard_row_partial && is_readable( $wi_dashboard_row_partial ) ) {
				include $wi_dashboard_row_partial;
			}
			unset( $wi_list_data );
			$wi_release_campaign_data( $wi_campaign_id );
		endforeach;
		?>
		<?php if ( 0 === $wi_drawn_count ) : ?>
			<?php if ( '' !== $wi_q ) : ?>
			<p class="description"><?php esc_html_e( 'No webinars match your search.', 'webinar-ignition' ); ?></p>
			<?php elseif ( '' !== $wi_view_empty_text ) : ?>
			<p class="description"><?php echo esc_html( $wi_view_empty_text ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( 'unlinked' === $wi_view && $count_unlinked <= 0 ) : ?>
			<p class="description"><?php esc_html_e( 'No unlinked shortcode pages.', 'webinar-ignition' ); ?></p>
		<?php elseif ( 'no_sc' === $wi_view && $count_no_sc <= 0 ) : ?>
			<p class="description"><?php esc_html_e( 'No registration pages missing a shortcode.', 'webinar-ignition' ); ?></p>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php
	// Fuss der Liste (Tobias 2026-11-10): wie viele der Treffer gerade geladen sind und die
	// beiden Blaetterlinks als echte Links. Kein JavaScript, damit die Liste auch ohne
	// Skript bedienbar bleibt. "Zurueck" fehlt auf Seite 1, "Weiter" auf der letzten Seite.
	if ( $wi_total > 0 ) :
		?>
	<div class="wi-webinars-list-footer">
		<span class="wi-webinars-list-footer__count" data-wi-count-template="<?php echo esc_attr( __( '%1$s of %2$s loaded', 'webinar-ignition' ) ); ?>">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of webinars loaded on this page, 2: total number of matches */
					__( '%1$s of %2$s loaded', 'webinar-ignition' ),
					number_format_i18n( $wi_drawn_count ),
					number_format_i18n( $wi_total )
				)
			);
			?>
		</span>
		<?php if ( $wi_page_no > 1 ) : ?>
		<a class="button wi-webinars-list-footer__prev" rel="prev" href="<?php echo $wi_list_page_url( $wi_page_no - 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes. ?>"><?php esc_html_e( 'Previous', 'webinar-ignition' ); ?></a>
		<?php endif; ?>
		<?php if ( ( $wi_page_no * $wi_per_page ) < $wi_total ) : ?>
		<a class="button wi-webinars-list-footer__next" rel="next" href="<?php echo $wi_list_page_url( $wi_page_no + 1 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes. ?>"><?php esc_html_e( 'Next', 'webinar-ignition' ); ?></a>
		<?php endif; ?>
	</div>
	<?php endif; ?>

	<?php
	// Nachladen beim Scrollen und Suche waehrend des Tippens (Tobias 2026-11-10): das Skript
	// holt die naechste Seite ueber die vorhandene Seiten-URL und haengt ihre Zeilen an, statt
	// einen zweiten AJAX-Endpunkt zu oeffnen. Ohne JavaScript bleiben die Links die Bedienung.
	if ( $wi_total > ( $wi_page_no * $wi_per_page ) ) :
		?>
	<div class="wi-webinars-list-sentinel" aria-hidden="true"></div>
	<?php endif; ?>

	<script>
	(function () {
		// Liste ohne Neuladen (Tobias 2026-11-10): die Suche filtert ab drei Buchstaben, "Show all"
		// leert sie, und jeder Wechsel zwischen All/Active/Paused/Draft/Unlinked/No shortcode holt
		// dieselbe Admin-Seite und tauscht nur die Liste und die Karte darueber aus. Kein zweiter
		// Renderpfad: die Seite, die PHP baut, ist die Antwort. Ohne JavaScript bleiben Formular
		// und Links die Bedienung, deshalb faengt das Skript nur ab, was es selbst kann.
		if ( ! window.fetch || ! window.DOMParser || ! window.history || ! window.history.replaceState ) { return; }

		var LIST_ID   = 'listapps';
		var INTEL_ID  = 'wi-list-intel';
		var MIN_CHARS = 3;
		var busy    = false;
		var run     = 0;
		var observer = null;
		var scrollBound = false;
		var pollTimer = null;
		var pendingTimer = null;

		function list() { return document.getElementById( LIST_ID ); }
		function intel() { return document.getElementById( INTEL_ID ); }
		function searchField() { return document.getElementById( 'wi-webinars-search-q' ); }

		function attr( el, name ) { return el ? ( el.getAttribute( name ) || '' ) : ''; }

		function num( el, name, fallback ) {
			var value = parseInt( attr( el, name ), 10 );
			return isNaN( value ) ? fallback : value;
		}

		// Alles, was das Skript ueber den Zustand der Liste wissen muss, steht am Element selbst.
		// Deshalb ueberlebt der Zustand jeden Austausch, ohne dass eine Kopie daneben laeuft.
		function state() {
			var el = list();
			return {
				el: el,
				total: num( el, 'data-wi-total', 0 ),
				loaded: num( el, 'data-wi-loaded', 0 ),
				perPage: num( el, 'data-wi-per-page', 20 ),
				page: num( el, 'data-wi-page', 1 ),
				view: attr( el, 'data-wi-view' ) || 'all',
				q: attr( el, 'data-wi-q' ) || ''
			};
		}

		// Genau die Parameter, die die Links in PHP bauen: wi_p, wi_view, wi_q.
		function pageUrl( pageNo, view, q ) {
			var url = 'admin.php?page=webinarignition-dashboard';
			if ( pageNo > 1 ) { url += '&wi_p=' + encodeURIComponent( pageNo ); }
			if ( view && view !== 'all' ) { url += '&wi_view=' + encodeURIComponent( view ); }
			if ( q ) { url += '&wi_q=' + encodeURIComponent( q ); }
			return url;
		}

		function setLoading( on ) {
			var el = list();
			if ( ! el ) { return; }
			if ( on ) { el.classList.add( 'wi-list-loading' ); } else { el.classList.remove( 'wi-list-loading' ); }
			el.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		}

		// Zaehler, Sentinel und Weiter-Link nachziehen; die Funnel-Kacheln binden sich neu.
		function paint() {
			var s = state();
			if ( ! s.el ) { return; }
			var loaded = s.el.querySelectorAll( '.wi-webinar-wrap > .wi-webinar' ).length;
			var countEl = s.el.querySelector( '.wi-webinars-list-footer__count' );
			if ( countEl ) {
				var tpl = attr( countEl, 'data-wi-count-template' ) || '%1$s of %2$s';
				countEl.textContent = tpl.replace( '%1$s', String( loaded ) ).replace( '%2$s', String( s.total ) );
			}
			var more = s.page * s.perPage < s.total && loaded < s.total;
			var sentinel = s.el.querySelector( '.wi-webinars-list-sentinel' );
			if ( sentinel ) { sentinel.style.display = more ? '' : 'none'; }
			var next = s.el.querySelector( '.wi-webinars-list-footer__next' );
			if ( next ) {
				next.style.display = more ? '' : 'none';
				if ( more ) { next.setAttribute( 'href', pageUrl( s.page + 1, s.view, s.q ) ); }
			}
			// Der Stand steht auch am Element, nicht nur auf dem Bildschirm: data-wi-loaded
			// ist damit die gezeichnete Zahl (vorher der Stand der ersten Seite) und
			// data-wi-more sagt, ob noch etwas offen ist. Beides ist ohne Blick in die
			// Konsole lesbar, auch von aussen.
			s.el.setAttribute( 'data-wi-loaded', String( loaded ) );
			s.el.setAttribute( 'data-wi-more', more ? 'more' : 'done' );
			if ( window.wiFunnelBindAll ) { window.wiFunnelBindAll(); }
		}

		function fetchDoc( url ) {
			return window.fetch( url, {
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' }
			} ).then( function ( response ) {
				// Fehlerseite (403, 500, Umleitung auf den Login) ist keine leere Liste.
				if ( ! response.ok ) { return null; }
				return response.text();
			} ).then( function ( html ) {
				if ( html === null ) { return null; }
				return new window.DOMParser().parseFromString( html, 'text/html' );
			} );
		}

		// Tauscht Liste und Karte gegen die frisch gebaute Seite. Die Werkzeugzeile bleibt stehen,
		// ihre Markierung (aktueller Tab, "Show all") wird danach nachgezogen.
		function apply( doc, url ) {
			var live = list();
			var fresh = doc.getElementById( LIST_ID );
			if ( ! live || ! fresh ) { return false; }
			var scripts = fresh.querySelectorAll( 'script' );
			for ( var i = 0; i < scripts.length; i++ ) { scripts[ i ].parentNode.removeChild( scripts[ i ] ); }
			live.parentNode.replaceChild( document.importNode( fresh, true ), live );
			var liveIntel = intel();
			var freshIntel = doc.getElementById( INTEL_ID );
			if ( liveIntel ) { liveIntel.innerHTML = freshIntel ? freshIntel.innerHTML : ''; }
			syncToolbar();
			paint();
			bindObserver();
			window.history.replaceState( null, '', url );
			return true;
		}

		function syncToolbar() {
			var s = state();
			var tabs = document.querySelectorAll( '.wi-webinars-admin-toolbar__tabs a' );
			for ( var i = 0; i < tabs.length; i++ ) {
				var href = tabs[ i ].getAttribute( 'href' ) || '';
				var hasView = href.indexOf( 'wi_view=' ) !== -1;
				var isCurrent = ( 'all' === s.view ) ? ! hasView : ( href.indexOf( 'wi_view=' + s.view ) !== -1 );
				if ( isCurrent ) { tabs[ i ].classList.add( 'current' ); } else { tabs[ i ].classList.remove( 'current' ); }
			}
			var reset = document.querySelector( '.wi-webinars-admin-toolbar__search-reset' );
			if ( reset ) { reset.hidden = ( '' === s.q ); }
			// Die Suche filtert nur die vier Ansichten aus dem Index (PHP blendet sie dort ein).
			// In "Unlinked SC" und "No shortcode" kaemen die Zeilen aus der Karte darueber, ein
			// Feld ohne Wirkung waere eine Luege im Formular.
			var bar = document.querySelector( '.wi-webinars-admin-toolbar__search' );
			if ( bar ) { bar.hidden = ( [ 'all', 'active', 'paused', 'draft' ].indexOf( s.view ) === -1 ); }
		}

		// Eine Ansicht oder einen Suchbegriff holen und austauschen.
		function navigate( view, q, force ) {
			var s = state();
			if ( ! force && view === s.view && q === s.q ) { return; }
			run += 1;
			var myRun = run;
			busy = true;
			setLoading( true );
			var url = pageUrl( 1, view, q );
			fetchDoc( url ).then( function ( doc ) {
				// Eine spaetere Anfrage gewinnt, die aeltere Antwort wird verworfen.
				if ( myRun !== run || ! doc ) { return; }
				apply( doc, url );
			} ).catch( function () {} ).then( function () {
				if ( myRun === run ) { busy = false; setLoading( false ); }
			} );
		}

		// Nachladen beim Scrollen: haengt die naechste Seite an, statt alles neu zu zeichnen.
		function more() {
			var s = state();
			if ( busy || ! s.el ) { return; }
			if ( ! ( s.page * s.perPage < s.total ) || s.loaded >= s.total ) { return; }
			run += 1;
			var myRun = run;
			busy = true;
			var targetPage = s.page + 1;
			fetchDoc( pageUrl( targetPage, s.view, s.q ) ).then( function ( doc ) {
				if ( myRun !== run || ! doc ) { return; }
				var fresh = doc.getElementById( LIST_ID );
				var wrap = s.el.querySelector( '.wi-webinar-wrap' );
				var rows = fresh ? fresh.querySelectorAll( '.wi-webinar-wrap > .wi-webinar' ) : null;
				if ( ! wrap || ! rows || ! rows.length ) { return; }
				for ( var i = 0; i < rows.length; i++ ) { wrap.appendChild( document.importNode( rows[ i ], true ) ); }
				s.el.setAttribute( 'data-wi-page', String( targetPage ) );
				paint();
			} ).catch( function () {} ).then( function () {
				if ( myRun === run ) { busy = false; }
			} );
		}

		// Ist die Marke im Bild, ist die naechste Seite faellig. Derselbe Test fuer Beobachter,
		// Scroll-Ereignis und Takt; more() prueft selbst, ob noch etwas offen ist, doppelt
		// ausgeloest passiert also nichts.
		function checkPosition() {
			var el = list();
			var sen = el ? el.querySelector( '.wi-webinars-list-sentinel' ) : null;
			if ( ! sen || sen.style.display === 'none' ) { return; }
			if ( sen.getBoundingClientRect().top < window.innerHeight + 300 ) { more(); }
		}

		function bindObserver() {
			var el = list();
			var sentinel = el ? el.querySelector( '.wi-webinars-list-sentinel' ) : null;
			if ( observer ) { observer.disconnect(); observer = null; }
			if ( ! sentinel ) { return; }
			if ( 'IntersectionObserver' in window ) {
				observer = new window.IntersectionObserver( function ( entries ) {
					for ( var i = 0; i < entries.length; i++ ) {
						if ( entries[ i ].isIntersecting ) { more(); }
					}
				}, { rootMargin: '200px' } );
				observer.observe( sentinel );
			}
			// Zusaetzlich immer am Scroll haengen (Tobias 2026-11-10): manche Umgebungen melden
			// dem Beobachter kein Sichtbarwerden, wenn die Seite programmatisch springt.
			if ( ! scrollBound ) {
				scrollBound = true;
				window.addEventListener( 'scroll', checkPosition, { passive: true } );
			}
			// Und zusaetzlich am Takt (Tobias 2026-11-10, gemessen): in manchen Fenstern werden
			// keine Bilder gezeichnet, dann kommt weder das Scroll-Ereignis noch der Beobachter
			// an, obwohl die Marke laengst im Bild steht. Der Takt fragt dieselbe Position ohne
			// Ereignis. Er kostet nichts, weil er ohne offene Marke sofort zurueckkehrt, und er
			// hoert auf, sobald nichts mehr offen ist (paint blendet die Marke dann aus).
			if ( ! pollTimer ) {
				pollTimer = window.setInterval( checkPosition, 1000 );
			}
		}

		// Tabs: Klick holt die Ansicht, Mittelklick und Tastatur bleiben echte Links.
		document.addEventListener( 'click', function ( event ) {
			if ( ! event.target || ! event.target.closest ) { return; }
			var tab = event.target.closest( '.wi-webinars-admin-toolbar__tabs a' );
			if ( tab ) {
				if ( event.metaKey || event.ctrlKey || event.shiftKey || 0 !== event.button ) { return; }
				event.preventDefault();
				var href = tab.getAttribute( 'href' ) || '';
				var match = href.match( /[?&]wi_view=([^&]+)/ );
				var view = match ? decodeURIComponent( match[ 1 ] ) : 'all';
				var field = searchField();
				// Ansichten ohne Trefferliste aus dem Index behalten keinen Suchbegriff: dort
				// wuerde er nichts filtern und beim Zurueckwechseln falsche Zeilen suggerieren.
				var keep = [ 'all', 'active', 'paused', 'draft' ].indexOf( view ) !== -1;
				if ( ! keep && field ) { field.value = ''; }
				navigate( view, keep && field ? field.value.trim() : '' );
				return;
			}
			var reset = event.target.closest( '.wi-webinars-admin-toolbar__search-reset' );
			if ( reset ) {
				event.preventDefault();
				var input = searchField();
				if ( input ) { input.value = ''; }
				navigate( state().view, '', true );
			}
		} );

		// Enter im Feld und der Search-Knopf: dieselbe Anfrage statt Neuladen.
		var form = document.querySelector( '.wi-webinars-admin-toolbar__search' );
		if ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				event.preventDefault();
				var input = searchField();
				navigate( state().view, input ? input.value.trim() : '', true );
			} );
		}

		// Tippen: ab drei Buchstaben filtern, ein leeres Feld zeigt wieder alle.
		var field = searchField();
		if ( field ) {
			field.addEventListener( 'input', function () {
				if ( pendingTimer ) { window.clearTimeout( pendingTimer ); }
				pendingTimer = window.setTimeout( function () {
					var value = field.value.trim();
					if ( value.length > 0 && value.length < MIN_CHARS ) { return; }
					navigate( state().view, value );
				}, 350 );
			} );
		}

		bindObserver();
	})();
	</script>

	<?php if ( 0 === $count_all ) : ?>
	<?php
	// #D1: erster Besuch, kein Webinar. Nicht "ein Satz" als Pflicht, sondern Material
	// (Tobias 2026-11-09): tippen, sprechen, Datei im Agenten, Link, eigene Seite, Beispiele.
	// Die eigene Seite steht als Liste hier, damit der Klick ohne Netzwerk auskommt.
	$wi_hero_agent_enabled = ( ! function_exists( 'wi_agent_is_enabled' ) || wi_agent_is_enabled() );
	$wi_hero_pages         = array();
	if ( function_exists( 'get_pages' ) ) {
		$wi_hero_pages = get_pages(
			array(
				'post_status' => 'publish',
				'number'      => 8,
				'sort_column' => 'post_modified',
				'sort_order'  => 'DESC',
			)
		);
		$wi_hero_pages = is_array( $wi_hero_pages ) ? $wi_hero_pages : array();
	}
	?>
	<div class="wi-onboarding-hero" role="region" aria-label="<?php esc_attr_e( 'Create your first webinar', 'webinar-ignition' ); ?>">
		<?php if ( $wi_hero_agent_enabled ) : ?>
		<h2 class="wi-onboarding-hero__title"><?php esc_html_e( 'Start your first webinar', 'webinar-ignition' ); ?></h2>
		<p class="wi-onboarding-hero__lead">
			<?php esc_html_e( 'Tell us what you have: topic, audience, offer. One sentence is enough, more is better.', 'webinar-ignition' ); ?>
		</p>
		<?php // Derselbe Composer wie die Karte "Webinar-Idee (KI-Chat)" im WP-Dashboard
		// (Tobias 2026-11-09): runde Leiste, Mikrofon, Pfeil. Der Text geht mit
		// wi_idea_send=1 hinueber und startet das Gespraech im Agenten sofort. ?>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wi-idea-composer" id="wi-onboarding-composer">
			<input type="hidden" name="page" value="webinarignition_agent" />
			<input type="hidden" name="wi_idea_send" value="1" />
			<label class="screen-reader-text" for="wi-onboarding-idea"><?php esc_html_e( 'Your webinar in one sentence', 'webinar-ignition' ); ?></label>
			<textarea id="wi-onboarding-idea" name="wi_idea" class="wi-idea-composer__input" rows="1" maxlength="1200" placeholder="<?php esc_attr_e( 'Topic, audience, offer. Or paste a link.', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Your webinar in one sentence', 'webinar-ignition' ); ?>" autocomplete="off"></textarea>
			<a class="wi-idea-composer__mic" id="wi-onboarding-mic" href="<?php echo esc_url( add_query_arg( array( 'page' => 'webinarignition_agent', 'wi_idea_new' => '1' ), admin_url( 'admin.php' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Speak: opens the AI Agent and starts recording', 'webinar-ignition' ); ?>" title="<?php esc_attr_e( 'Speak: opens the AI Agent and starts recording', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-microphone" aria-hidden="true"></span>
			</a>
			<button type="submit" class="wi-idea-composer__send" id="wi-onboarding-send" aria-label="<?php esc_attr_e( 'Build with the AI Agent', 'webinar-ignition' ); ?>" title="<?php esc_attr_e( 'Build with the AI Agent', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-arrow-up-alt" aria-hidden="true"></span>
			</button>
		</form>

		<div class="wi-idea-sources">
			<?php // Die Datei-Taste fuehrt nur in den Agenten (dort wird gezogen und eingefuegt),
			// NICHT mit wi_idea_new: das startet die Aufnahme, und die gehoert zum Mikrofon. ?>
			<a class="wi-idea-source" id="wi-onboarding-file" href="<?php echo esc_url( add_query_arg( array( 'page' => 'webinarignition_agent' ), admin_url( 'admin.php' ) ) ); ?>" title="<?php esc_attr_e( 'Opens the Agent, there you drag your file into the chat', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-paperclip" aria-hidden="true"></span>
				<?php esc_html_e( 'File', 'webinar-ignition' ); ?>
			</a>
			<button type="button" class="wi-idea-source" data-insert="https://" title="<?php esc_attr_e( 'Paste a link to your own page', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
				<?php esc_html_e( 'Link', 'webinar-ignition' ); ?>
			</button>
			<?php if ( ! empty( $wi_hero_pages ) ) : ?>
			<button type="button" class="wi-idea-source" id="wi-onboarding-pages-toggle" aria-expanded="false" aria-controls="wi-onboarding-pages" title="<?php esc_attr_e( 'Pick one of your pages and I read it with you', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
				<?php esc_html_e( 'Own page', 'webinar-ignition' ); ?>
			</button>
			<?php endif; ?>
		</div>

		<?php if ( ! empty( $wi_hero_pages ) ) : ?>
		<div class="wi-idea-pages" id="wi-onboarding-pages" hidden>
			<p class="wi-idea-pages__title"><?php esc_html_e( 'Pick a page, I read it with you:', 'webinar-ignition' ); ?></p>
			<?php foreach ( $wi_hero_pages as $wi_hero_page ) : ?>
				<?php
				$wi_hero_page_url = get_permalink( $wi_hero_page );
				if ( ! is_string( $wi_hero_page_url ) || '' === $wi_hero_page_url ) {
					continue;
				}
				?>
			<button type="button" class="wi-idea-pages__item" data-url="<?php echo esc_url( $wi_hero_page_url ); ?>"><?php echo esc_html( get_the_title( $wi_hero_page ) ); ?></button>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<div class="wi-idea-examples">
			<button type="button" class="wi-idea-example" data-fill="<?php esc_attr_e( 'A webinar for craftspeople: how quotes land.', 'webinar-ignition' ); ?>"><?php esc_html_e( 'A webinar for craftspeople: how quotes land.', 'webinar-ignition' ); ?></button>
			<button type="button" class="wi-idea-example" data-fill="<?php esc_attr_e( 'Coaches: the first three clients without ads.', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Coaches: the first three clients without ads.', 'webinar-ignition' ); ?></button>
			<button type="button" class="wi-idea-example" data-fill="<?php esc_attr_e( 'Software for beginners: the first week.', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Software for beginners: the first week.', 'webinar-ignition' ); ?></button>
		</div>

		<script>
		(function () {
			var form = document.getElementById( 'wi-onboarding-composer' );
			if ( ! form ) { return; }
			var input = form.querySelector( '.wi-idea-composer__input' );
			var send = form.querySelector( '.wi-idea-composer__send' );
			var mic = form.querySelector( '.wi-idea-composer__mic' );
			var file = document.getElementById( 'wi-onboarding-file' );
			if ( ! input || ! send ) { return; }
			// Mikrofon und Datei tragen den getippten Text mit, ohne im Klick umzuleiten:
			// der Link bleibt ein Link (Mittelklick, Tastatur, und kein Zeitrennen).
			var micBase = mic ? mic.getAttribute( 'href' ) : '';
			var fileBase = file ? file.getAttribute( 'href' ) : '';
			function withText( base ) {
				var text = input.value.trim();
				if ( base === '' ) { return base; }
				return ( text === '' ) ? base : base + '&wi_idea=' + encodeURIComponent( text );
			}
			function sync() {
				var filled = input.value.trim() !== '';
				send.hidden = ! filled;
				input.style.height = '';
				if ( filled ) {
					input.style.height = Math.min( input.scrollHeight, 160 ) + 'px';
				}
				if ( mic && micBase ) { mic.setAttribute( 'href', withText( micBase ) ); }
				if ( file && fileBase ) { file.setAttribute( 'href', withText( fileBase ) ); }
			}
			function fill( text ) {
				input.value = text;
				sync();
				input.focus();
			}
			input.addEventListener( 'input', sync );
			input.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' && ! e.shiftKey ) {
					e.preventDefault();
					if ( input.value.trim() !== '' ) { form.submit(); }
				}
			} );
			form.addEventListener( 'submit', function ( e ) {
				if ( input.value.trim() === '' ) {
					e.preventDefault();
					input.focus();
				}
			} );
			// Klick leitet ausdruecklich um (der Link bleibt zusaetzlich ein echter Link,
			// damit Mittelklick und Tastatur auch gehen).
			function go( link ) {
				if ( ! link ) { return; }
				link.addEventListener( 'click', function ( e ) {
					e.preventDefault();
					window.location.href = link.getAttribute( 'href' );
				} );
			}
			go( mic );
			go( file );
			var sources = document.querySelectorAll( '.wi-idea-source[data-insert]' );
			Array.prototype.forEach.call( sources, function ( btn ) {
				btn.addEventListener( 'click', function () {
					var add = btn.getAttribute( 'data-insert' ) || '';
					input.value = input.value.trim() === '' ? add : ( input.value.replace( /\s+$/, '' ) + ' ' + add );
					sync();
					input.focus();
					try { input.setSelectionRange( input.value.length, input.value.length ); } catch ( err ) {}
				} );
			} );
			var pagesToggle = document.getElementById( 'wi-onboarding-pages-toggle' );
			var pagesBox = document.getElementById( 'wi-onboarding-pages' );
			if ( pagesToggle && pagesBox ) {
				pagesToggle.addEventListener( 'click', function () {
					var open = pagesBox.hidden;
					pagesBox.hidden = ! open;
					pagesToggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
				} );
				Array.prototype.forEach.call( pagesBox.querySelectorAll( '.wi-idea-pages__item' ), function ( item ) {
					item.addEventListener( 'click', function () {
						var url = item.getAttribute( 'data-url' ) || '';
						fill( input.value.trim() === '' ? url : ( input.value.replace( /\s+$/, '' ) + ' ' + url ) );
						pagesBox.hidden = true;
						pagesToggle.setAttribute( 'aria-expanded', 'false' );
					} );
				} );
			}
			Array.prototype.forEach.call( document.querySelectorAll( '.wi-idea-example' ), function ( btn ) {
				btn.addEventListener( 'click', function () {
					fill( btn.getAttribute( 'data-fill' ) || '' );
				} );
			} );
			sync();
		})();
		</script>
		<div class="wi-onboarding-hero__secondary">
			<a href="<?php echo esc_url( $wi_create_url ); ?>"><?php esc_html_e( 'Build it step by step manually', 'webinar-ignition' ); ?></a>
		</div>
		<?php
		// E4 (Tobias 2026-11-09): die Karte fuer den eigenen KI-Chat gehoert UNTEN hin, mit EINEM
		// Satz Begruendung. Wer dort schon schreibt, hat Material; fuer alle anderen ist der Link
		// eine Ablenkung, deshalb steht er nicht oben neben dem Feld. Keine Behauptung zur
		// Anmeldung: die OAuth-/Connector-Huerde ist nicht gemessen, also wird sie nicht beworben.
		// Jeder ausgehende Link traegt Tracking (utm_source/medium/campaign + src), sonst ist der
		// Kanal in /api/stats/sources nicht messbar.
		$wi_connect_track = array(
			'utm_source'   => 'plugin',
			'utm_medium'   => 'in_app',
			'utm_campaign' => 'chatgpt_connect',
			'src'          => 'webinars-list-connect-card',
		);
		$wi_connect_chatgpt = add_query_arg( $wi_connect_track, 'https://chatgpt.com/plugins/plugin_asdk_app_6ad54476e09c8191b4efbf5b9e0ff96c' );
		$wi_connect_mcp     = add_query_arg( $wi_connect_track, 'https://mcp.webinarignition.com/' );
		?>
		<div class="wi-onboarding-hero__connect" id="wi-onboarding-connect">
			<p class="wi-onboarding-hero__connect-title"><?php esc_html_e( 'Connect your ChatGPT', 'webinar-ignition' ); ?></p>
			<p class="wi-onboarding-hero__connect-lead"><?php esc_html_e( 'If you already write your offers and ideas in ChatGPT or Claude, connect it, then it brings that material along; if you don\'t, the box above is enough.', 'webinar-ignition' ); ?></p>
			<p class="wi-onboarding-hero__connect-links">
				<a class="button" href="<?php echo esc_url( $wi_connect_chatgpt ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open WebinarIgnition in ChatGPT', 'webinar-ignition' ); ?></a>
				<a href="<?php echo esc_url( $wi_connect_mcp ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Add the connector at mcp.webinarignition.com', 'webinar-ignition' ); ?></a>
			</p>
			<p class="wi-onboarding-hero__connect-more">
				<a href="https://wordpress.org/plugins/webinar-ignition/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Plugin on WordPress.org', 'webinar-ignition' ); ?></a>
			</p>
		</div>
		<?php else : ?>
		<?php // AI Agent disabled on this site — the hero CTA must not point at a dead admin page. ?>
		<h2 class="wi-onboarding-hero__title"><?php esc_html_e( 'Create your webinar', 'webinar-ignition' ); ?></h2>
		<p class="wi-onboarding-hero__lead">
			<?php esc_html_e( 'Pick a type, add a title and date, we handle the rest.', 'webinar-ignition' ); ?>
		</p>
		<p class="wi-onboarding-hero__actions">
			<a class="button button-primary wi-onboarding-hero__submit" href="<?php echo esc_url( $wi_create_url ); ?>">
				<?php esc_html_e( 'Build it step by step manually', 'webinar-ignition' ); ?>
			</a>
		</p>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>

<?php
// Der fruehere Fuss "Connect your ChatGPT" ist nach oben in die Werkzeugzeile gewandert
// (Tobias 2026-11-10): unter der Liste rutschte er mit jedem Nachladen aus dem Bild.
?>

<br clear="left">
