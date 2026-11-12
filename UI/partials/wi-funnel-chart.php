<?php
/**
 * P102 Funnel chart partial. Expects $wi_funnel_campaign_id in scope.
 * Optional: $wi_funnel_compact = true for list mini mode.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wi_funnel_campaign_id = isset( $wi_funnel_campaign_id ) ? (int) $wi_funnel_campaign_id : 0;
if ( $wi_funnel_campaign_id < 1 || ! function_exists( 'wi_funnel_counts' ) ) {
	return;
}

$wi_compact = ! empty( $wi_funnel_compact );
if (
	isset( $wi_dashboard_funnel_counts )
	&& is_array( $wi_dashboard_funnel_counts )
	&& isset( $wi_dashboard_funnel_counts[ $wi_funnel_campaign_id ] )
	&& is_array( $wi_dashboard_funnel_counts[ $wi_funnel_campaign_id ] )
) {
	$wi_fc = $wi_dashboard_funnel_counts[ $wi_funnel_campaign_id ];
} else {
	$wi_fc = wi_funnel_counts( $wi_funnel_campaign_id );
}

// Same single source as the AJAX refresh catalog (inc/wi-funnel-stats.php), so the server
// render and the refresh can never drift apart again.
$wi_stages = wi_funnel_stage_labels();

// Consent-gated visitor counting can be a lower bound (same helper as the dashboard + host
// strip) — mark it "≥" instead of presenting the clamped number as exact. Prefer the flag the
// batched counts already carry (campaign list: no per-row query); only a single chart without
// batch falls back to the one helper query.
if ( is_array( $wi_fc ) && array_key_exists( 'visitors_incomplete', $wi_fc ) ) {
	$wi_unique_incomplete = ! empty( $wi_fc['visitors_incomplete'] );
} else {
	$wi_unique_incomplete = function_exists( 'wi_funnel_reg_unique_incomplete' )
		&& wi_funnel_reg_unique_incomplete( $wi_funnel_campaign_id, (int) ( $wi_fc['registered'] ?? 0 ) );
}
$wi_incomplete_note = function_exists( 'wi_funnel_visitors_incomplete_note' )
	? wi_funnel_visitors_incomplete_note()
	: __( 'Visitor counting is incomplete (consent, JavaScript, or data retention) — registrations are exact.', 'webinar-ignition' );
$wi_sub_unique = $wi_unique_incomplete
	? ( '≥ ' . number_format_i18n( (int) ( $wi_fc['reg_unique'] ?? 0 ) ) )
	: number_format_i18n( (int) ( $wi_fc['reg_unique'] ?? 0 ) );

// Honest explanation behind "Unique visitors" (without JS / ad blocker / denied consent or DNT
// no count; cookie-free fingerprint; registrations come from the DB). No legal advice.
$wi_unique_info = __( 'Not every visitor is counted: without JavaScript, with an ad blocker, or when statistics consent or Do Not Track is set, no count is made. Counting is cookie-free and per browser (a fingerprint from IP address and user agent), so a full page cache does not distort the number. Registrations come from the database and are always exact.', 'webinar-ignition' );

// A chart with no numbers in it has nothing to show for the window or the admin-test overlay
// either: the window is a subset of lifetime, and an overlay needs rows in the same table.
// Measured 2026-11-09: the list renders 276 rows, and every row without a single number still
// paid five lead-table count queries plus a daily-table aggregate, 1.500 queries per page load
// for numbers that are provably zero.
$wi_fc_total = 0;
foreach ( (array) $wi_fc as $wi_fc_k => $wi_fc_v ) {
	if ( 'visitors_incomplete' === $wi_fc_k ) {
		continue;
	}
	$wi_fc_total += (int) $wi_fc_v;
}
$wi_fc_has_numbers = ( $wi_fc_total > 0 );

$wi_fc_window = ( ! $wi_compact && $wi_fc_has_numbers ) ? wi_funnel_counts( $wi_funnel_campaign_id, 'window' ) : array();
$wi_fc_admin  = ( ! $wi_compact && $wi_fc_has_numbers && function_exists( 'wi_funnel_counts_admin_test' ) )
	? wi_funnel_counts_admin_test( $wi_funnel_campaign_id, 'lifetime' )
	: array();
$wi_fc_admin_window = ( ! $wi_compact && $wi_fc_has_numbers && function_exists( 'wi_funnel_counts_admin_test' ) )
	? wi_funnel_counts_admin_test( $wi_funnel_campaign_id, 'window' )
	: array();
$wi_show_admin_overlay = ( ! $wi_compact && function_exists( 'wi_funnel_admin_test_counts_nonzero' ) && wi_funnel_admin_test_counts_nonzero( $wi_fc_admin ) );
$wi_purchase  = ( isset( $data ) && is_object( $data ) && isset( $data->purchase_thankyou_page ) ) ? (int) $data->purchase_thankyou_page : 0;
$wi_window_started = ( ! $wi_compact && $wi_fc_has_numbers && function_exists( 'wi_funnel_window_started_label' ) )
	? wi_funnel_window_started_label( $wi_funnel_campaign_id )
	: '';
$wi_window_btn = __( 'This show', 'webinar-ignition' );
if ( '' !== $wi_window_started ) {
	$wi_window_btn = sprintf(
		/* translators: %s: date when current show window started */
		__( 'This show (since %s)', 'webinar-ignition' ),
		$wi_window_started
	);
}

/**
 * Render the funnel rows for one counts set.
 * Stage counts stay independent (#A1206). #A1208: bar width + % label share one
 * baseline (registered, else unique) and cap at 100% so later steps taper.
 *
 * @param array<string,int> $fc       Step => count (real).
 * @param array<string,int> $fc_admin Optional admin-test overlay counts.
 * @return void
 */
$wi_render_rows = function ( $fc, $fc_admin = array() ) use ( $wi_stages, $wi_unique_info, $wi_unique_incomplete, $wi_incomplete_note ) {
	// Baseline for visual funnel: registered; fall back to unique when none yet.
	$base = (int) ( $fc['registered'] ?? 0 );
	if ( $base < 1 ) {
		$base = (int) ( $fc['reg_unique'] ?? 0 );
	}
	foreach ( $wi_stages as $wi_key => $wi_label ) {
		$wi_val   = (int) ( $fc[ $wi_key ] ?? 0 );
		$wi_admin = (int) ( $fc_admin[ $wi_key ] ?? 0 );
		if ( $base > 0 && $wi_val > 0 ) {
			$wi_width    = (int) min( 100, (int) round( ( $wi_val / $base ) * 100 ) );
			$wi_step_pct = $wi_width;
		} else {
			$wi_width    = 0;
			$wi_step_pct = 0;
		}
		$wi_admin_w = ( $base > 0 && $wi_admin > 0 )
			? (int) min( 100, (int) round( ( $wi_admin / $base ) * 100 ) )
			: 0;
		?>
		<div class="wi-funnel-chart__row" data-step="<?php echo esc_attr( $wi_key ); ?>">
			<div class="wi-funnel-chart__label"><span class="wi-funnel-chart__label-text"><?php echo esc_html( $wi_label ); ?></span><?php if ( 'reg_unique' === $wi_key ) : ?><span class="wi-funnel-chart__info" tabindex="0" role="img" aria-label="<?php echo esc_attr( $wi_unique_info ); ?>" data-tip="<?php echo esc_attr( $wi_unique_info ); ?>">i</span><?php endif; ?></div>
			<div class="wi-funnel-chart__bar-track">
				<div class="wi-funnel-chart__bar" style="width: <?php echo esc_attr( $wi_width ); ?>%;">
					<span class="wi-funnel-chart__count"<?php if ( 'reg_unique' === $wi_key && $wi_unique_incomplete ) : ?> title="<?php echo esc_attr( $wi_incomplete_note ); ?>"<?php endif; ?>><?php
					if ( 'reg_unique' === $wi_key && $wi_unique_incomplete ) {
						echo '≥ ' . esc_html( number_format_i18n( $wi_val ) );
					} else {
						echo esc_html( number_format_i18n( $wi_val ) );
					}
					?></span>
				</div>
				<?php if ( $wi_admin > 0 ) : ?>
				<div class="wi-funnel-chart__bar wi-funnel-chart__bar--admin-test" style="width: <?php echo esc_attr( $wi_admin_w ); ?>%;" title="<?php esc_attr_e( 'Your test activity (not in totals)', 'webinar-ignition' ); ?>">
					<span class="wi-funnel-chart__count"><?php echo esc_html( number_format_i18n( $wi_admin ) ); ?></span>
				</div>
				<?php endif; ?>
			</div>
			<div class="wi-funnel-chart__step" title="<?php esc_attr_e( 'Share of registered (stages are independent; skipped steps do not block later ones)', 'webinar-ignition' ); ?>">
				<?php echo esc_html( $wi_step_pct ); ?>%
			</div>
		</div>
		<?php
	}
};

$wi_pixel_campaign = function_exists( 'wi_funnel_purchase_pixel_url' ) ? wi_funnel_purchase_pixel_url( $wi_funnel_campaign_id ) : '';
$wi_pixel_shared   = function_exists( 'wi_funnel_purchase_pixel_url' ) ? wi_funnel_purchase_pixel_url( 0 ) : '';
$wi_trk_status     = get_option( 'wi_order_trk_status', array() );
$wi_trk_row        = ( is_array( $wi_trk_status ) && isset( $wi_trk_status[ $wi_funnel_campaign_id ] ) ) ? $wi_trk_status[ $wi_funnel_campaign_id ] : null;
$wi_trk_badge      = 'never';
$wi_trk_label      = __( 'Pixel never fired', 'webinar-ignition' );
if ( is_array( $wi_trk_row ) && ! empty( $wi_trk_row['last'] ) ) {
	$wi_trk_badge = ( isset( $wi_trk_row['mode'] ) && 'attributed' === $wi_trk_row['mode'] ) ? 'ok' : 'partial';
	$wi_ago       = human_time_diff( (int) $wi_trk_row['last'], time() );
	$wi_trk_label = ( 'ok' === $wi_trk_badge )
		? sprintf( /* translators: %s: human time diff */ __( 'Active, last hit %s ago', 'webinar-ignition' ), $wi_ago )
		: sprintf( /* translators: %s: human time diff */ __( 'Firing without match, last hit %s ago', 'webinar-ignition' ), $wi_ago );
}

// #A1205: collapsed by default (list + Tab1); hover / Keep open expands.
$wi_mod_class = ( $wi_compact ? ' wi-funnel-chart--compact' : '' ) . ' is-collapsed';
?>
<?php if ( ! wp_style_is( 'wi-funnel-chart', 'enqueued' ) && ! wp_style_is( 'wi-funnel-chart', 'done' ) ) : ?>
<link rel="stylesheet" href="<?php echo esc_url( WEBINARIGNITION_URL . 'css/wi-funnel-chart.css' ); ?>?ver=<?php echo esc_attr( WEBINARIGNITION_VERSION ); ?>" />
<?php endif; ?>

<div class="wi-funnel-chart<?php echo esc_attr( $wi_mod_class ); ?>" data-webinar-id="<?php echo esc_attr( $wi_funnel_campaign_id ); ?>" data-compact="<?php echo $wi_compact ? '1' : '0'; ?>"<?php echo ! $wi_compact ? ' data-refresh-nonce="' . esc_attr( wp_create_nonce( 'wi_funnel_refresh_counts' ) ) . '"' : ''; ?>>
	<div class="wi-funnel-chart__head">
		<button type="button" class="wi-funnel-chart__toggle" aria-expanded="false" title="<?php esc_attr_e( 'Expand or collapse funnel', 'webinar-ignition' ); ?>">
			<span class="wi-funnel-chart__chev" aria-hidden="true">▾</span>
		</button>
		<h3 class="wi-funnel-chart__title"><?php echo $wi_compact ? esc_html__( 'Funnel', 'webinar-ignition' ) : esc_html__( 'Campaign funnel', 'webinar-ignition' ); ?></h3>
		<span class="wi-funnel-chart__sub"><?php
		echo esc_html(
			sprintf(
				/* translators: 1: unique 2: registered 3: purchased */
				__( '%1$s unique · %2$s reg · %3$s bought', 'webinar-ignition' ),
				$wi_sub_unique,
				number_format_i18n( (int) ( $wi_fc['registered'] ?? 0 ) ),
				number_format_i18n( (int) ( $wi_fc['purchased'] ?? 0 ) )
			)
		);
		?></span>
		<label class="wi-funnel-chart__pin">
			<input type="checkbox" class="wi-funnel-chart__pin-input" />
			<?php esc_html_e( 'Keep open', 'webinar-ignition' ); ?>
		</label>
	</div>

	<div class="wi-funnel-chart__body">
		<?php
		// Strang A: the campaign's money lines — ONE line per currency ("3 purchases · 447.00 €",
		// underneath "1 purchase · 199.00 $"), never two currencies added into one number
		// (inc/wi-bridge-sales.php, contract 5). Deliberately separate lines, not part of
		// .wi-funnel-chart__sub: that span is replaced by the 20-second AJAX refresh, which
		// would silently drop the amount again.
		$wi_bridge_sales_lines = function_exists( 'wi_bridge_sales_lines' ) ? wi_bridge_sales_lines( $wi_funnel_campaign_id ) : array();
		foreach ( (array) $wi_bridge_sales_lines as $wi_bridge_sales_text ) :
			if ( '' === (string) $wi_bridge_sales_text ) {
				continue;
			}
			?>
		<p class="wi-funnel-chart__sales" role="note" style="margin:0 0 4px;font-weight:600;"><?php echo esc_html( $wi_bridge_sales_text ); ?></p>
		<?php endforeach; ?>
		<?php
		// Angebots-Stufen + Diagnose (Tobias 2026-10-20): „welche Stufe hat verkauft" und
		// „was zuerst reparieren". Dieselbe Wahrheit wie wi_get_revenue/wi_funnel_stats.
		$wi_tiers = function_exists( 'wi_bridge_sales_by_product' ) ? wi_bridge_sales_by_product( $wi_funnel_campaign_id ) : array();
		if ( ! empty( $wi_tiers['rows'] ) ) :
			?>
		<ul class="wi-funnel-chart__tiers" role="list" style="margin:0 0 4px;padding:0;list-style:none;font-size:12px;line-height:1.5;">
			<?php foreach ( (array) $wi_tiers['rows'] as $wi_tier ) : ?>
			<li>
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: quantity, 2: product name, 3: formatted amount */
						__( '%1$s × %2$s · %3$s', 'webinar-ignition' ),
						number_format_i18n( (int) $wi_tier['count'] ),
						(string) $wi_tier['name'],
						function_exists( 'wi_bridge_sales_money' )
							? wi_bridge_sales_money( (float) $wi_tier['total'], (string) $wi_tier['currency'] )
							: number_format_i18n( (float) $wi_tier['total'], 2 ) . ' ' . (string) $wi_tier['currency']
					)
				);
				?>
			</li>
			<?php endforeach; ?>
			<?php if ( ! empty( $wi_tiers['unknown']['count'] ) ) : ?>
			<li class="wi-funnel-chart__tiers-unknown" style="opacity:.7;">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: count, 2: amount, 3: currency */
						__( '%1$s older orders without product data · %2$s %3$s', 'webinar-ignition' ),
						number_format_i18n( (int) $wi_tiers['unknown']['count'] ),
						number_format_i18n( (float) $wi_tiers['unknown']['total'], 2 ),
						(string) ( $wi_tiers['currency'] ? $wi_tiers['currency'] : '' )
					)
				);
				?>
			</li>
			<?php endif; ?>
		</ul>
		<?php endif; ?>
		<?php
		if ( $wi_fc_has_numbers && function_exists( 'wi_funnel_diagnosis' ) && function_exists( 'wi_agent_funnel_insight_state' ) ) {
			// Raten kommen aus derselben Quelle wie das Werkzeug; die Diagnose steht schon fertig
			// im Agent-Zustand (eine Wahrheit, keine zweite Rechnung).
			// Die Zahlen des Charts werden mitgegeben (Tobias 2026-11-10): der Zustand rechnete
			// sie bisher je Zeile neu, sechs Lead-Tabellen-Zaehlungen pro Zeile, obwohl sie hier
			// schon vorliegen (gemessen 10.11.: 105 Aufrufe x 6 = 630 Queries je Seitenaufbau).
			$wi_fx_state = wi_agent_funnel_insight_state(
				$wi_funnel_campaign_id,
				array(
					'counts'              => $wi_fc,
					'visitors_incomplete' => $wi_unique_incomplete,
				)
			);
			$wi_fx_diag  = isset( $wi_fx_state['diagnosis'] ) ? (array) $wi_fx_state['diagnosis'] : array();
			if ( ! empty( $wi_fx_diag['sentence'] ) ) :
				?>
		<p class="wi-funnel-chart__diagnosis" role="note" style="margin:0 0 6px;font-size:12px;">
			<strong><?php esc_html_e( 'Fix this first:', 'webinar-ignition' ); ?></strong>
			<?php echo esc_html( (string) $wi_fx_diag['sentence'] ); ?>
		</p>
				<?php
			endif;
		}
		?>
		<?php if ( ! $wi_compact ) : ?>
		<div class="wi-funnel-chart__modes" role="group" aria-label="<?php esc_attr_e( 'Funnel range', 'webinar-ignition' ); ?>">
			<button type="button" class="wi-funnel-chart__mode is-active" data-mode="lifetime" title="<?php esc_attr_e( 'All time for this campaign', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Lifetime', 'webinar-ignition' ); ?></button>
			<button type="button" class="wi-funnel-chart__mode" data-mode="window" title="<?php esc_attr_e( 'Only counts since the last webinar date/time change or manual reset', 'webinar-ignition' ); ?>"><?php echo esc_html( $wi_window_btn ); ?></button>
		</div>
		<p class="wi-funnel-chart__mode-hint"><?php
		if ( '' !== $wi_window_started ) {
			echo esc_html(
				sprintf(
					/* translators: %s: date */
					__( 'This show = activity since %s (last date/time change or reset). Lifetime is never deleted.', 'webinar-ignition' ),
					$wi_window_started
				)
			);
		} else {
			esc_html_e( 'This show starts when you change the webinar date/time (or use Reset below). Lifetime always stays.', 'webinar-ignition' );
		}
		?></p>
		<?php
		// #A1UTMF: clickable UTM filter chips (values found on this campaign's leads).
		$wi_utm_chips = ( ! $wi_compact && function_exists( 'wi_funnel_utm_values' ) ) ? wi_funnel_utm_values( $wi_funnel_campaign_id ) : array();
		// #LinkCode (Tobias 2026-11-09): the host's own source text for the tooltip. A chip that
		// belongs to a short link shows "TG Gruppe Eva Bild · telegram · lptggrevb" instead of
		// only the filter sentence, so a cryptic code is never the only thing on screen.
		$wi_utm_labels = ( ! $wi_compact && function_exists( 'wi_short_link_label_map' ) ) ? wi_short_link_label_map( $wi_funnel_campaign_id ) : array();
		if ( ! $wi_compact ) :
			?>
		<div class="wi-funnel-chart__utm" data-webinar-id="<?php echo esc_attr( $wi_funnel_campaign_id ); ?>" data-utm-all="<?php echo esc_attr( wp_json_encode( array_values( $wi_utm_chips ) ) ); ?>" data-utm-labels="<?php echo esc_attr( wp_json_encode( $wi_utm_labels ) ); ?>">
			<span class="wi-funnel-chart__utm-title"><?php esc_html_e( 'Filter by UTM', 'webinar-ignition' ); ?>:</span>
			<span class="wi-funnel-chart__utm-hint"><?php esc_html_e( 'Click one value — or several (all must match). Ideal to see how an email, Facebook or affiliate campaign performed.', 'webinar-ignition' ); ?><?php
			if ( function_exists( 'wi_agent_ask_link' ) ) {
				echo ' ';
				echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
					__( 'Compare my traffic sources: how did each UTM source (Facebook, Instagram, email, …) perform in this webinar\'s funnel — visitors, registrations, attendance and purchases? Tell me which source to scale and which to drop.', 'webinar-ignition' ),
					$wi_funnel_campaign_id,
					__( 'Ask which source performed best', 'webinar-ignition' )
				);
			}
			?></span>
			<div class="wi-funnel-chart__utm-chips"></div>
		</div>
		<?php endif; ?>
		<div class="wi-funnel-chart__refresh" role="group" aria-label="<?php esc_attr_e( 'Update funnel statistics', 'webinar-ignition' ); ?>">
			<button type="button" class="button wi-funnel-chart__refresh-btn"><?php esc_html_e( 'Update statistics', 'webinar-ignition' ); ?></button>
			<label class="wi-funnel-chart__auto">
				<input type="checkbox" class="wi-funnel-chart__auto-input" />
				<?php esc_html_e( 'Auto every 20 seconds', 'webinar-ignition' ); ?>
			</label>
			<span class="wi-funnel-chart__refresh-status" aria-live="polite"></span>
		</div>
		<?php endif; ?>

		<?php if ( $wi_show_admin_overlay ) : ?>
		<p class="wi-funnel-chart__legend" role="note">
			<span class="wi-funnel-chart__legend-swatch wi-funnel-chart__legend-swatch--real" aria-hidden="true"></span>
			<?php esc_html_e( 'Real visitors', 'webinar-ignition' ); ?>
			<span class="wi-funnel-chart__legend-swatch wi-funnel-chart__legend-swatch--admin" aria-hidden="true"></span>
			<?php esc_html_e( 'Your test activity (not in totals)', 'webinar-ignition' ); ?>
		</p>
		<?php endif; ?>

		<?php
		// #A1138 P2: campaign opt-in timeseries (shared helper with WP Dashboard widget).
		if ( ! $wi_compact && function_exists( 'wi_funnel_resolve_range' ) && function_exists( 'wi_funnel_site_series' ) && function_exists( 'wi_funnel_dashboard_svg' ) ) :
			$wi_ts_range = wi_funnel_resolve_range( '30' );
			$wi_ts_pack  = wi_funnel_site_series( $wi_ts_range['from'], $wi_ts_range['to'], array( 'registered' ), 0, $wi_funnel_campaign_id );
			$wi_ts_admin = wi_funnel_site_series( $wi_ts_range['from'], $wi_ts_range['to'], array( 'registered' ), 1, $wi_funnel_campaign_id );
			$wi_ts_vals  = isset( $wi_ts_pack['series']['registered'] ) ? $wi_ts_pack['series']['registered'] : array();
			$wi_ts_ov    = isset( $wi_ts_admin['series']['registered'] ) ? $wi_ts_admin['series']['registered'] : array();
			$wi_ts_sum   = is_array( $wi_ts_vals ) ? array_sum( $wi_ts_vals ) : 0;
			$wi_ts_has_a = false;
			if ( is_array( $wi_ts_ov ) ) {
				foreach ( $wi_ts_ov as $wi_ts_v ) {
					if ( (int) $wi_ts_v > 0 ) {
						$wi_ts_has_a = true;
						break;
					}
				}
			}
			?>
		<div class="wi-funnel-chart__timeseries" aria-label="<?php esc_attr_e( 'Registered last 30 days', 'webinar-ignition' ); ?>">
			<p class="wi-funnel-chart__timeseries-label"><?php esc_html_e( 'Registered · last 30 days', 'webinar-ignition' ); ?></p>
			<?php if ( $wi_ts_sum < 1 ) : ?>
				<p class="wi-funnel-chart__timeseries-empty"><?php esc_html_e( 'No opt-ins in the last 30 days yet.', 'webinar-ignition' ); ?></p>
			<?php else : ?>
				<div class="wi-funnel-chart__timeseries-svg">
					<?php echo wi_funnel_dashboard_svg( $wi_ts_pack['days'], $wi_ts_vals, $wi_ts_has_a ? $wi_ts_ov : array(), $wi_ts_has_a ? 'overlay' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>
		</div>
		<?php endif; ?>

		<?php if ( ! $wi_compact ) : ?>
		<p class="wi-funnel-chart__ai-hint" role="note">
			<?php
			if ( function_exists( 'wi_agent_ask_link' ) ) {
				echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
					__( 'Analyse this webinar\'s funnel and tell me which step loses the most people — and what I should change first.', 'webinar-ignition' ),
					$wi_funnel_campaign_id,
					__( 'Which step is losing the most people? Ask the assistant — it reads these numbers and names the weakest step, plus what to change.', 'webinar-ignition' )
				);
			} else {
				esc_html_e( 'Which step is losing the most people? Ask the assistant — it reads these numbers and names the weakest step, plus what to change.', 'webinar-ignition' );
			}
			?>
		</p>
		<?php
		if ( function_exists( 'wi_agent_ask_bootstrap' ) ) {
			wi_agent_ask_bootstrap();
		}
		?>
		<?php endif; ?>

		<div class="wi-funnel-chart__rows" data-mode="lifetime">
			<?php $wi_render_rows( $wi_fc, $wi_fc_admin ); ?>
		</div>

		<?php if ( ! $wi_compact ) : ?>
		<div class="wi-funnel-chart__rows wi-funnel-chart__rows--window" data-mode="window" hidden>
			<?php $wi_render_rows( $wi_fc_window, $wi_fc_admin_window ); ?>
		</div>
		<?php endif; ?>

		<?php if ( ! $wi_compact ) : ?>
		<?php
		$wi_purchase_label = '';
		if ( $wi_purchase > 0 ) {
			$wi_purchase_post = get_post( $wi_purchase );
			if ( $wi_purchase_post instanceof WP_Post ) {
				$wi_purchase_label = sprintf(
					/* translators: 1: page title, 2: page ID */
					__( '%1$s (#%2$d)', 'webinar-ignition' ),
					get_the_title( $wi_purchase_post ),
					(int) $wi_purchase_post->ID
				);
			}
		}
		?>
		<details class="wi-funnel-chart__settings">
			<summary class="wi-funnel-chart__settings-summary"><?php esc_html_e( 'Settings', 'webinar-ignition' ); ?></summary>
		<div class="wi-funnel-chart__cfg">
			<label class="wi-funnel-chart__cfg-label" for="wi_funnel_sale_page_query_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>">
				<?php esc_html_e( 'Sale completed page', 'webinar-ignition' ); ?>
			</label>
			<div
				class="wi-funnel-chart__page-picker"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_create_pages' ) ); ?>"
				data-selected="<?php echo esc_attr( (string) $wi_purchase ); ?>"
			>
				<input type="hidden" name="purchase_thankyou_page" id="wi_purchase_thankyou_page_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>" value="<?php echo esc_attr( (string) $wi_purchase ); ?>" />
				<input
					type="text"
					class="wi-funnel-chart__page-query inputField inputFieldDash2"
					id="wi_funnel_sale_page_query_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>"
					placeholder="<?php esc_attr_e( 'Search by page ID or title…', 'webinar-ignition' ); ?>"
					autocomplete="off"
				/>
				<select
					class="wi-funnel-chart__page-select"
					id="wi_funnel_sale_page_select_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>"
					size="6"
					aria-label="<?php esc_attr_e( 'Select a sale completed page', 'webinar-ignition' ); ?>"
				>
					<option value="0"><?php esc_html_e( '- Select a page -', 'webinar-ignition' ); ?></option>
					<?php if ( $wi_purchase > 0 && '' !== $wi_purchase_label ) : ?>
						<option value="<?php echo esc_attr( (string) $wi_purchase ); ?>" selected="selected"><?php echo esc_html( $wi_purchase_label ); ?></option>
					<?php endif; ?>
				</select>
			</div>
			<span class="wi-funnel-chart__cfg-note"><?php esc_html_e( 'Visits here count as purchases. Same page can be shared by several webinars.', 'webinar-ignition' ); ?></span>

			<div class="wi-funnel-chart__pixel">
				<span class="wi-funnel-chart__badge wi-funnel-chart__badge--<?php echo esc_attr( $wi_trk_badge ); ?>"><?php echo esc_html( $wi_trk_label ); ?></span>
				<label class="wi-funnel-chart__cfg-label" for="wi_funnel_pixel_campaign_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>"><?php esc_html_e( 'Campaign pixel (external checkout)', 'webinar-ignition' ); ?></label>
				<input type="text" readonly class="wi-funnel-chart__pixel-input" id="wi_funnel_pixel_campaign_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>" value="<?php echo esc_attr( $wi_pixel_campaign ? '<img src=\'' . $wi_pixel_campaign . '\' width=\'1\' height=\'1\' alt=\'\' style=\'display:none\'>' : '' ); ?>" onclick="this.select();" />
				<label class="wi-funnel-chart__cfg-label" for="wi_funnel_pixel_shared_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>"><?php esc_html_e( 'Shared site pixel (one product, all webinars; last webinar visited wins)', 'webinar-ignition' ); ?></label>
				<input type="text" readonly class="wi-funnel-chart__pixel-input" id="wi_funnel_pixel_shared_<?php echo esc_attr( $wi_funnel_campaign_id ); ?>" value="<?php echo esc_attr( $wi_pixel_shared ? '<img src=\'' . $wi_pixel_shared . '\' width=\'1\' height=\'1\' alt=\'\' style=\'display:none\'>' : '' ); ?>" onclick="this.select();" />
			</div>

			<div class="wi-funnel-chart__reset">
				<label class="wi-funnel-chart__cfg-label"><?php esc_html_e( 'Funnel counters', 'webinar-ignition' ); ?></label>
				<p class="wi-funnel-chart__cfg-note"><?php esc_html_e( 'Date/time changes and renotify never delete Lifetime. Use the buttons below only when you want a fresh count.', 'webinar-ignition' ); ?></p>
				<div class="wi-funnel-chart__reset-actions">
					<div class="wi-funnel-chart__reset-action" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_funnel_purge_admin_stats' ) ); ?>">
						<button type="button" class="button wi-funnel-chart__purge-admin-btn"><?php esc_html_e( 'Remove admin statistics', 'webinar-ignition' ); ?></button>
						<p class="wi-funnel-chart__cfg-note"><?php esc_html_e( 'Clears your self-test funnel numbers and tester seeds site-wide. Real visitor stats stay. Does not reset Lifetime.', 'webinar-ignition' ); ?></p>
					</div>
					<div class="wi-funnel-chart__reset-action" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_funnel_reset_window' ) ); ?>">
						<button type="button" class="button wi-funnel-chart__reset-btn" data-reset="window"><?php esc_html_e( 'Reset this show', 'webinar-ignition' ); ?></button>
						<p class="wi-funnel-chart__cfg-note"><?php esc_html_e( 'Starts a new This show period from now. Lifetime stays.', 'webinar-ignition' ); ?></p>
					</div>
					<div class="wi-funnel-chart__reset-action wi-funnel-chart__reset-action--danger" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_funnel_reset_lifetime' ) ); ?>">
						<button type="button" class="button wi-funnel-chart__reset-btn wi-funnel-chart__reset-btn--danger" data-reset="lifetime"><?php esc_html_e( 'Reset lifetime', 'webinar-ignition' ); ?></button>
						<p class="wi-funnel-chart__cfg-note wi-funnel-chart__cfg-note--danger"><?php esc_html_e( 'Deletes funnel chart stats for this campaign (Lifetime and This show). Does not delete registrants.', 'webinar-ignition' ); ?></p>
					</div>
				</div>
				<span class="wi-funnel-chart__reset-status" aria-live="polite"></span>
			</div>
		</div>
		</details>
		<?php endif; ?>
	</div>
</div>
<?php
// The binding script is identical for every chart on the page — all per-campaign values are read
// from the DOM (data-webinar-id, data-refresh-nonce, inputs). So it is printed exactly once and
// binds every .wi-funnel-chart[data-webinar-id] after DOM ready. Printing it per row made the
// dashboard list ~6.5 MB of duplicate <script>. $GLOBALS marker, not `static`: this partial is
// included from the list rows AND the editor tab within the same request.
if ( empty( $GLOBALS['wi_funnel_chart_script_printed'] ) ) :
	$GLOBALS['wi_funnel_chart_script_printed'] = true;
	?>
<script>
(function(){
	function wiBindFunnel(root){
	if (!root || root.getAttribute('data-wi-funnel-bound')) return;
	root.setAttribute('data-wi-funnel-bound', '1');
	var key = 'wi_funnel_pin_' + root.getAttribute('data-webinar-id');
	var pin = root.querySelector('.wi-funnel-chart__pin-input');
	var toggle = root.querySelector('.wi-funnel-chart__toggle');
	var head = root.querySelector('.wi-funnel-chart__head');
	var coarse = false;
	var mobileUi = false;
	try {
		coarse = !!(window.matchMedia && window.matchMedia('(hover: none), (pointer: coarse)').matches);
		mobileUi = !!(window.matchMedia && window.matchMedia('(max-width: 782px)').matches);
	} catch (e) {}
	var clickOnly = coarse || mobileUi;
	try {
		if (!clickOnly && localStorage.getItem(key) === '1') {
			root.classList.remove('is-collapsed');
			if (pin) pin.checked = true;
			if (toggle) toggle.setAttribute('aria-expanded', 'true');
		}
	} catch (e) {}
	function setOpen(open) {
		root.classList.toggle('is-collapsed', !open);
		if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
	}
	/* Hover expand waits for the pointer to rest, so scrolling the list past the
	 * funnel (which fires mouseenter under a still pointer) never opens it. */
	var dwellMs = 600;
	var moveTolerance = 8;
	var dwellTimer = null;
	var dwellBlocked = false;
	var lastX = 0;
	var lastY = 0;
	function cancelDwell() {
		if (dwellTimer) {
			window.clearTimeout(dwellTimer);
			dwellTimer = null;
		}
	}
	function armDwell() {
		cancelDwell();
		if (clickOnly || dwellBlocked) return;
		if (pin && pin.checked) return;
		if (!root.classList.contains('is-collapsed')) return;
		dwellTimer = window.setTimeout(function(){
			dwellTimer = null;
			setOpen(true);
		}, dwellMs);
	}
	function manualSet(open) {
		cancelDwell();
		/* Stay as chosen until the pointer really moves again. */
		dwellBlocked = !open;
		setOpen(open);
	}
	/* One scroll listener for the whole list, not one per funnel row. */
	var dwellRegistry = window.wiFunnelDwellRegistry;
	if (!dwellRegistry) {
		dwellRegistry = window.wiFunnelDwellRegistry = { onScroll: [] };
		window.addEventListener('scroll', function(){
			for (var i = 0; i < dwellRegistry.onScroll.length; i++) {
				dwellRegistry.onScroll[i]();
			}
		}, { passive: true });
	}
	dwellRegistry.onScroll.push(function(){
		cancelDwell();
		dwellBlocked = true;
	});
	if (toggle) {
		toggle.addEventListener('click', function(ev){
			ev.preventDefault();
			ev.stopPropagation();
			manualSet(root.classList.contains('is-collapsed'));
		});
	}
	if (head && root.getAttribute('data-compact') === '1') {
		head.addEventListener('click', function(ev){
			if (ev.target && ev.target.closest && ev.target.closest('.wi-funnel-chart__pin')) return;
			ev.preventDefault();
			ev.stopPropagation();
			manualSet(root.classList.contains('is-collapsed'));
		});
	}
	root.addEventListener('mouseenter', function(ev){
		if (clickOnly) return;
		lastX = ev.clientX;
		lastY = ev.clientY;
		armDwell();
	});
	root.addEventListener('mousemove', function(ev){
		if (clickOnly) return;
		if (Math.abs(ev.clientX - lastX) < moveTolerance && Math.abs(ev.clientY - lastY) < moveTolerance) return;
		lastX = ev.clientX;
		lastY = ev.clientY;
		dwellBlocked = false;
		armDwell();
	});
	root.addEventListener('wheel', function(){
		cancelDwell();
		dwellBlocked = true;
	}, { passive: true });
	root.addEventListener('mouseleave', function(){
		cancelDwell();
		dwellBlocked = false;
		if (clickOnly) return;
		if (pin && pin.checked) return;
		setOpen(false);
	});
	root.addEventListener('focusin', function(){
		if (pin && pin.checked) return;
		setOpen(true);
	});
	root.addEventListener('focusout', function(ev){
		if (pin && pin.checked) return;
		if (ev.relatedTarget && root.contains(ev.relatedTarget)) return;
		if (clickOnly) return;
		setOpen(false);
	});
	if (pin) {
		pin.addEventListener('change', function(){
			cancelDwell();
			try { localStorage.setItem(key, pin.checked ? '1' : '0'); } catch (e) {}
			if (pin.checked) {
				setOpen(true);
			} else if (!root.matches(':hover') && !(document.activeElement && root.contains(document.activeElement))) {
				setOpen(false);
			}
		});
	}

	var modeBtns = root.querySelectorAll('.wi-funnel-chart__mode');
	if (modeBtns.length) {
		Array.prototype.forEach.call(modeBtns, function (btn) {
			btn.addEventListener('click', function (ev) {
				ev.preventDefault();
				var mode = btn.getAttribute('data-mode');
				Array.prototype.forEach.call(modeBtns, function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				Array.prototype.forEach.call(root.querySelectorAll('.wi-funnel-chart__rows[data-mode]'), function (rows) {
					rows.hidden = (rows.getAttribute('data-mode') !== mode);
				});
			});
		});
	}

	// #A1206: AJAX refresh + optional auto every 20s (localStorage per webinar).
	(function bindFunnelRefresh() {
		var refreshBtn = root.querySelector('.wi-funnel-chart__refresh-btn');
		var autoInput = root.querySelector('.wi-funnel-chart__auto-input');
		var refreshStatus = root.querySelector('.wi-funnel-chart__refresh-status');
		if (!refreshBtn || root.getAttribute('data-compact') === '1') {
			return;
		}
		var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
		var autoKey = 'wi_funnel_auto_' + (root.getAttribute('data-webinar-id') || '0');
		var timer = null;
		var busy = false;
		var stageTitle = <?php echo wp_json_encode( __( 'Share of registered (stages are independent; skipped steps do not block later ones)', 'webinar-ignition' ) ); ?>;
		var adminTitle = <?php echo wp_json_encode( __( 'Your test activity (not in totals)', 'webinar-ignition' ) ); ?>;
		var uniqueInfo = <?php echo wp_json_encode( $wi_unique_info ); ?>;

		// #A1UTMF: clickable UTM chips — click one or several (AND). Values come from the
		// campaign's leads (server), refreshed together with the counts.
		var utmRoot = root.querySelector('.wi-funnel-chart__utm');
		var utmChipsBox = utmRoot ? utmRoot.querySelector('.wi-funnel-chart__utm-chips') : null;
		var utmAll = [];
		if (utmRoot) {
			try {
				utmAll = JSON.parse(utmRoot.getAttribute('data-utm-all') || '[]') || [];
			} catch (e) {
				utmAll = [];
			}
		}
		// #LinkCode: value => host's own source text, for the chip tooltip.
		var utmLabels = {};
		if (utmRoot) {
			try {
				utmLabels = JSON.parse(utmRoot.getAttribute('data-utm-labels') || '{}') || {};
			} catch (e) {
				utmLabels = {};
			}
		}
		var utmActive = [];
		function utmLower(s) { return String(s == null ? '' : s).toLowerCase(); }
		function utmIsActive(v) {
			var lv = utmLower(v);
			for (var i = 0; i < utmActive.length; i++) {
				if (utmLower(utmActive[i]) === lv) {
					return true;
				}
			}
			return false;
		}
		function renderUtmChips() {
			if (!utmRoot || !utmChipsBox) {
				return;
			}
			root.classList.toggle('wi-funnel-chart--filtered', utmActive.length > 0);
			var chipTitle = <?php echo wp_json_encode( __( 'Filter the funnel to registrations whose UTM matches this value. Several chips = all must match.', 'webinar-ignition' ) ); ?>;
			var wanted = [];
			utmAll.forEach(function (v) {
				if (typeof v === 'string' && String(v).trim()) {
					wanted.push(v);
				}
			});
			// Incremental render: keep the existing <button> nodes and only toggle their active
			// class. Rebuilding them on every click would drop the focused element → the accordion's
			// focusout handler closes the funnel. Keep the node the host just clicked alive.
			var existing = Array.prototype.slice.call(utmChipsBox.children);
			var byVal = {};
			existing.forEach(function (b) {
				var dv = (b.getAttribute('data-value') || '').toLowerCase();
				if (dv) {
					byVal[dv] = b;
				}
			});
			existing.forEach(function (b) {
				var dv = (b.getAttribute('data-value') || '').toLowerCase();
				var keep = false;
				for (var wi = 0; wi < wanted.length; wi++) {
					if (utmLower(wanted[wi]) === dv) {
						keep = true;
						break;
					}
				}
				if (!keep && b.parentNode) {
					b.parentNode.removeChild(b);
				}
			});
			function makeChip(v) {
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'wi-funnel-chart__chip';
				btn.textContent = String(v).trim();
				var wiLabel = utmLabels[String(v).trim().toLowerCase()] || '';
				btn.title = wiLabel ? (wiLabel + '\n' + chipTitle) : chipTitle;
				btn.setAttribute('data-value', String(v).trim());
				btn.addEventListener('click', function () {
					var i = -1;
					var lv = utmLower(v);
					for (var k = 0; k < utmActive.length; k++) {
						if (utmLower(utmActive[k]) === lv) {
							i = k;
							break;
						}
					}
					if (i === -1) {
						utmActive.push(String(v).trim());
					} else {
						utmActive.splice(i, 1);
					}
					renderUtmChips();
					refresh();
				});
				return btn;
			}
			wanted.forEach(function (v) {
				var lv = utmLower(v);
				var b = byVal[lv];
				if (!b || !b.parentNode) {
					b = makeChip(v);
					utmChipsBox.appendChild(b);
				}
				b.classList.toggle('is-active', utmIsActive(v));
			});
		}
		renderUtmChips();

		function fmt(n) {
			try {
				return Number(n || 0).toLocaleString();
			} catch (e) {
				return String(n || 0);
			}
		}

		function buildRowsHtml(fc, fcAdmin, stages, visitorsIncomplete, visitorsNote) {
			fc = fc || {};
			fcAdmin = fcAdmin || {};
			stages = stages || {};
			// #A1208: same baseline as PHP (registered, else unique); width + % capped at 100.
			var base = parseInt(fc.registered, 10) || 0;
			if (base < 1) {
				base = parseInt(fc.reg_unique, 10) || 0;
			}
			var html = '';
			Object.keys(stages).forEach(function (key) {
				var val = parseInt(fc[key], 10) || 0;
				var admin = parseInt(fcAdmin[key], 10) || 0;
				var width = 0;
				var pct = 0;
				if (base > 0 && val > 0) {
					width = Math.min(100, Math.round((val / base) * 100));
					pct = width;
				}
				var adminW = (base > 0 && admin > 0) ? Math.min(100, Math.round((admin / base) * 100)) : 0;
				html += '<div class="wi-funnel-chart__row" data-step="' + key + '">';
				html += '<div class="wi-funnel-chart__label"><span class="wi-funnel-chart__label-text">' + String(stages[key]).replace(/</g, '&lt;') + '</span>';
				// Keep the "Unique visitors" info icon (same markup as the server render) across
				// refresh / auto-refresh; text comes from PHP via wp_json_encode above.
				if (key === 'reg_unique') {
					var tip = String(uniqueInfo).replace(/"/g, '&quot;');
					html += '<span class="wi-funnel-chart__info" tabindex="0" role="img" aria-label="' + tip + '" data-tip="' + tip + '">i</span>';
				}
				html += '</div>';
				html += '<div class="wi-funnel-chart__bar-track">';
				var countTxt = fmt(val);
				var countTitle = '';
				// Same lower-bound marker as the server render; survives refresh / auto-refresh.
				if (key === 'reg_unique' && visitorsIncomplete) {
					countTxt = '≥ ' + countTxt;
					countTitle = ' title="' + String(visitorsNote || '').replace(/"/g, '&quot;') + '"';
				}
				html += '<div class="wi-funnel-chart__bar" style="width: ' + width + '%;"><span class="wi-funnel-chart__count"' + countTitle + '>' + countTxt + '</span></div>';
				if (admin > 0) {
					html += '<div class="wi-funnel-chart__bar wi-funnel-chart__bar--admin-test" style="width: ' + adminW + '%;" title="' + String(adminTitle).replace(/"/g, '&quot;') + '"><span class="wi-funnel-chart__count">' + fmt(admin) + '</span></div>';
				}
				html += '</div>';
				html += '<div class="wi-funnel-chart__step" title="' + String(stageTitle).replace(/"/g, '&quot;') + '">' + pct + '%</div>';
				html += '</div>';
			});
			return html;
		}

		function applyPayload(data) {
			if (!data) {
				return;
			}
			var stages = data.stages || {};
			var lifeRows = root.querySelector('.wi-funnel-chart__rows[data-mode="lifetime"]');
			var winRows = root.querySelector('.wi-funnel-chart__rows[data-mode="window"]');
			if (lifeRows) {
				lifeRows.innerHTML = buildRowsHtml(data.counts, data.admin_counts, stages, !!data.visitors_incomplete, data.visitors_note || '');
			}
			if (winRows) {
				winRows.innerHTML = buildRowsHtml(data.window_counts, data.admin_window_counts, stages, !!data.visitors_incomplete, data.visitors_note || '');
			}
			var sub = root.querySelector('.wi-funnel-chart__sub');
			if (sub && data.sub) {
				sub.textContent = data.sub;
			}
			var winBtn = root.querySelector('.wi-funnel-chart__mode[data-mode="window"]');
			if (winBtn && data.window_btn) {
				winBtn.textContent = data.window_btn;
			}
			// Refresh the available UTM chips from the server (new leads can add values).
			if (utmRoot && Array.isArray(data.utm_filters)) {
				utmAll = data.utm_filters.slice();
				renderUtmChips();
			}
		}

		function refresh() {
			if (busy) {
				return;
			}
			var nonce = root.getAttribute('data-refresh-nonce') || '';
			if (!nonce) {
				return;
			}
			busy = true;
			refreshBtn.disabled = true;
			if (refreshStatus) {
				refreshStatus.textContent = <?php echo wp_json_encode( __( 'Updating…', 'webinar-ignition' ) ); ?>;
			}
			var body = new FormData();
			body.append('action', 'wi_funnel_refresh_counts');
			body.append('nonce', nonce);
			body.append('webinar_id', root.getAttribute('data-webinar-id') || '');
			for (var ui = 0; ui < utmActive.length; ui++) {
				body.append('utm', utmLower(utmActive[ui]));
			}
			fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) { return r.json(); })
				.then(function (json) {
					busy = false;
					refreshBtn.disabled = false;
					if (!json || !json.success) {
						if (refreshStatus) {
							refreshStatus.textContent = <?php echo wp_json_encode( __( 'Could not update statistics.', 'webinar-ignition' ) ); ?>;
						}
						return;
					}
					applyPayload(json.data || {});
					if (refreshStatus) {
						var t = new Date();
						refreshStatus.textContent = <?php echo wp_json_encode( __( 'Updated', 'webinar-ignition' ) ); ?> + ' ' + t.toLocaleTimeString();
					}
				})
				.catch(function () {
					busy = false;
					refreshBtn.disabled = false;
					if (refreshStatus) {
						refreshStatus.textContent = <?php echo wp_json_encode( __( 'Could not update statistics.', 'webinar-ignition' ) ); ?>;
					}
				});
		}

		function stopAuto() {
			if (timer) {
				clearInterval(timer);
				timer = null;
			}
		}

		function startAuto() {
			stopAuto();
			timer = setInterval(refresh, 20000);
		}

		refreshBtn.addEventListener('click', function (ev) {
			ev.preventDefault();
			refresh();
		});

		try {
			if (autoInput && localStorage.getItem(autoKey) === '1') {
				autoInput.checked = true;
				startAuto();
			}
		} catch (e) {}

		if (autoInput) {
			autoInput.addEventListener('change', function () {
				try {
					localStorage.setItem(autoKey, autoInput.checked ? '1' : '0');
				} catch (e) {}
				if (autoInput.checked) {
					refresh();
					startAuto();
				} else {
					stopAuto();
				}
			});
		}
	})();

	var resetWrap = root.querySelector('.wi-funnel-chart__reset');
	if (resetWrap) {
		var resetStatus = resetWrap.querySelector('.wi-funnel-chart__reset-status');
		var purgeBtn = resetWrap.querySelector('.wi-funnel-chart__purge-admin-btn');
		if (purgeBtn) {
			purgeBtn.addEventListener('click', function (ev) {
				ev.preventDefault();
				var actionWrap = purgeBtn.closest('.wi-funnel-chart__reset-action');
				var nonce = actionWrap ? (actionWrap.getAttribute('data-nonce') || '') : '';
				if (!window.confirm(<?php echo wp_json_encode( __( 'Remove admin/self-test funnel statistics and tester seeds? Real visitor numbers stay.', 'webinar-ignition' ) ); ?>)) {
					return;
				}
				purgeBtn.disabled = true;
				if (resetStatus) resetStatus.textContent = '';
				var body = new FormData();
				body.append('action', 'wi_funnel_purge_admin_stats');
				body.append('nonce', nonce);
				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					body: body
				}).then(function (r) { return r.json(); }).then(function (json) {
					purgeBtn.disabled = false;
					if (!json || !json.success) {
						if (resetStatus) resetStatus.textContent = <?php echo wp_json_encode( __( 'Could not remove admin statistics.', 'webinar-ignition' ) ); ?>;
						return;
					}
					if (resetStatus) resetStatus.textContent = <?php echo wp_json_encode( __( 'Admin statistics removed. Reloading…', 'webinar-ignition' ) ); ?>;
					window.setTimeout(function () { window.location.reload(); }, 500);
				}).catch(function () {
					purgeBtn.disabled = false;
					if (resetStatus) resetStatus.textContent = <?php echo wp_json_encode( __( 'Could not remove admin statistics.', 'webinar-ignition' ) ); ?>;
				});
			});
		}
		var confirmWindow = <?php echo wp_json_encode( __( 'Start a new This show period from now? Lifetime funnel numbers stay.', 'webinar-ignition' ) ); ?>;
		var confirmLifetime = <?php echo wp_json_encode( __( 'Delete Lifetime funnel chart stats for this campaign? This cannot be undone. Registrants are NOT deleted.', 'webinar-ignition' ) ); ?>;
		Array.prototype.forEach.call(resetWrap.querySelectorAll('.wi-funnel-chart__reset-btn'), function (resetBtn) {
			resetBtn.addEventListener('click', function (ev) {
				ev.preventDefault();
				var kind = resetBtn.getAttribute('data-reset') || 'window';
				var actionWrap = resetBtn.closest('.wi-funnel-chart__reset-action');
				var nonce = actionWrap ? (actionWrap.getAttribute('data-nonce') || '') : '';
				var isLifetime = (kind === 'lifetime');
				if (!window.confirm(isLifetime ? confirmLifetime : confirmWindow)) {
					return;
				}
				resetBtn.disabled = true;
				if (resetStatus) resetStatus.textContent = '';
				var body = new FormData();
				body.append('action', isLifetime ? 'wi_funnel_reset_lifetime' : 'wi_funnel_reset_window');
				body.append('nonce', nonce);
				body.append('webinar_id', root.getAttribute('data-webinar-id') || '');
				fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
					method: 'POST',
					credentials: 'same-origin',
					body: body
				}).then(function (r) { return r.json(); }).then(function (json) {
					resetBtn.disabled = false;
					if (!json || !json.success) {
						if (resetStatus) resetStatus.textContent = <?php echo wp_json_encode( __( 'Reset failed.', 'webinar-ignition' ) ); ?>;
						return;
					}
					var label = (json.data && json.data.started_label) ? json.data.started_label : '';
					if (resetStatus) {
						if (isLifetime) {
							resetStatus.textContent = <?php echo wp_json_encode( __( 'Lifetime funnel stats cleared. Reload to refresh bars.', 'webinar-ignition' ) ); ?>;
						} else {
							resetStatus.textContent = label
								? (<?php echo wp_json_encode( __( 'Reset. This show since', 'webinar-ignition' ) ); ?> + ' ' + label)
								: <?php echo wp_json_encode( __( 'Reset done. Reload to refresh bars.', 'webinar-ignition' ) ); ?>;
						}
					}
					window.setTimeout(function () { window.location.reload(); }, 600);
				}).catch(function () {
					resetBtn.disabled = false;
					if (resetStatus) resetStatus.textContent = <?php echo wp_json_encode( __( 'Reset failed.', 'webinar-ignition' ) ); ?>;
				});
			});
		});
	}

	var picker = root.querySelector('.wi-funnel-chart__page-picker');
	if (!picker) return;

	function wiBindSalePagePicker() {
		if (typeof window.jQuery === 'undefined') {
			return false;
		}
		(function ($wrap) {
			var $ = window.jQuery;
			var $query = $wrap.find('.wi-funnel-chart__page-query');
			var $select = $wrap.find('.wi-funnel-chart__page-select');
			var $hidden = $wrap.find('input[name="purchase_thankyou_page"]');
			var nonce = $wrap.data('nonce') || '';
			var timer = null;
			var selected = String($wrap.data('selected') || $hidden.val() || '0');
			var bootstrapped = false;

			function renderItems(items) {
				var keep = selected && selected !== '0' ? selected : '';
				var keepLabel = '';
				if (keep) {
					var $cur = $select.find('option[value="' + keep + '"]');
					if ($cur.length) {
						keepLabel = $cur.text();
					}
				}
				$select.empty();
				$select.append($('<option></option>').val('0').text(<?php echo wp_json_encode( __( '- Select a page -', 'webinar-ignition' ) ); ?>));
				if (keep && keepLabel) {
					$select.append($('<option></option>').val(keep).text(keepLabel));
				}
				$.each(items || [], function (i, item) {
					var id = String(item.id || '');
					if (!id || id === keep) {
						return;
					}
					$select.append($('<option></option>').val(id).text(item.label || item.title || ('#' + id)));
				});
				if (keep) {
					$select.val(keep);
				}
			}

			function searchPages(q) {
				if (typeof window.ajaxurl === 'undefined' || !window.ajaxurl || !nonce) {
					return;
				}
				$.post(window.ajaxurl, {
					action: 'wi_create_search_pages',
					security: nonce,
					q: q || ''
				}, function (response) {
					if (response && response.success && response.data) {
						renderItems(response.data.items);
					}
				});
			}

			$query.on('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					searchPages($query.val());
				}, 300);
			});
			$query.on('focus', function () {
				searchPages($query.val());
			});
			$select.on('change', function () {
				selected = String($select.val() || '0');
				$hidden.val(selected === '0' ? '0' : selected);
			});
			if (!bootstrapped) {
				bootstrapped = true;
				searchPages('');
			}
		})(window.jQuery(picker));
		return true;
	}

	if (!wiBindSalePagePicker()) {
		var tries = 0;
		var waitJq = setInterval(function () {
			tries += 1;
			if (wiBindSalePagePicker() || tries > 40) {
				clearInterval(waitJq);
			}
		}, 250);
	}
	} /* wiBindFunnel */

	function wiBindAllFunnels(){
		var roots = document.querySelectorAll('.wi-funnel-chart[data-webinar-id]');
		for (var i = 0; i < roots.length; i++) {
			wiBindFunnel(roots[i]);
		}
	}
	// Die Liste laedt Zeilen nach, die Funnel-Kacheln darin muessen danach gebunden werden,
	// sonst bleiben sie tot. Deshalb haengt die Funktion am Fenster.
	window.wiFunnelBindAll = wiBindAllFunnels;
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', wiBindAllFunnels);
	} else {
		wiBindAllFunnels();
	}
})();
</script>
<?php endif; ?>
