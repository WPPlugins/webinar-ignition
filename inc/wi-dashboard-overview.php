<?php
/**
 * WP dashboard widget "WebinarIgnition Overview" — the compact overview card, modelled on
 * the Elementor Overview widget: brand header (logo, name, version, primary "New webinar"
 * button), a one-line teaser while collapsed, and — on hover-rest or pin — the last three
 * created campaigns, fresh-update notes with green NEW badges and the live/demo/support
 * links. It replaces the two blocks that used to live in the standalone Agent rail
 * ("What is new", "Live on Thursday"); the rail keeps only its Opt-in card and Support link.
 *
 * Honest by design: the campaigns table has no modified field, so the list says "created",
 * never "recently edited". A section with nothing to show is hidden, not rendered empty.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the WI "WebinarIgnition Overview" dashboard widget, top of the normal column.
 *
 * @return void
 */
function wi_dashboard_overview_register() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_add_dashboard_widget(
		'wi_dashboard_overview',
		__( 'WebinarIgnition Overview', 'webinar-ignition' ),
		'wi_dashboard_overview_render',
		null,
		null,
		'normal',
		'high'
	);
}
add_action( 'wp_dashboard_setup', 'wi_dashboard_overview_register' );

/**
 * One-time layout nudge after the release: place the overview card at the top of the
 * normal column once per admin. Sites with a saved dashboard order keep the card buried
 * otherwise. Remember-first: even when there is nothing to reorder the nudge never runs
 * again for this user, and no other widget is touched.
 *
 * @return void
 */
function wi_dashboard_overview_layout_once() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}

	if ( get_user_option( 'wi_dashboard_overview_layout_1', $user_id ) ) {
		return;
	}

	// Remember first: even if there is nothing to reorder, we never run again for this user.
	update_user_option( $user_id, 'wi_dashboard_overview_layout_1', 1, true );

	$order = get_user_option( 'meta-box-order_dashboard', $user_id );
	if ( ! is_array( $order ) ) {
		// No saved order — the registered 'normal' / 'high' default already places it.
		return;
	}

	foreach ( $order as $column => $ids ) {
		$list = array_filter( explode( ',', (string) $ids ) );
		if ( ! in_array( 'wi_dashboard_overview', $list, true ) ) {
			continue;
		}
		$order[ $column ] = implode( ',', array_diff( $list, array( 'wi_dashboard_overview' ) ) );
	}

	$normal          = isset( $order['normal'] ) ? array_filter( explode( ',', (string) $order['normal'] ) ) : array();
	$order['normal'] = implode( ',', array_merge( array( 'wi_dashboard_overview' ), $normal ) );

	update_user_option( $user_id, 'meta-box-order_dashboard', $order, true );
}
add_action( 'wp_dashboard_setup', 'wi_dashboard_overview_layout_once', 9 );

/**
 * Render the "WebinarIgnition Overview" dashboard widget.
 *
 * @return void
 */
function wi_dashboard_overview_render() {
	$version = ( defined( 'WEBINARIGNITION_VERSION' ) && '' !== (string) WEBINARIGNITION_VERSION )
		? (string) WEBINARIGNITION_VERSION
		: '';

	$agent_enabled = ( ! function_exists( 'wi_agent_is_enabled' ) || wi_agent_is_enabled() );
	$create_url    = $agent_enabled
		? admin_url( 'admin.php?page=webinarignition_agent' )
		: admin_url( 'admin.php?page=webinarignition-dashboard&create' );

	$news = $version
		? get_option( 'wi_whats_new_' . sanitize_key( $version ), array() )
		: array();
	$news = is_array( $news ) ? array_values( array_filter( array_map( 'strval', $news ), 'strlen' ) ) : array();

	$teaser = ! empty( $news )
		? (string) $news[0]
		: __( 'What is new and your webinars', 'webinar-ignition' );

	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition';
	// Fetch a few more than shown, then drop phantom rows (a row without its data option, left
	// behind by an aborted create) before taking the 3 most recent. Display-only (2026-09-12).
	$rows  = $wpdb->get_results( "SELECT ID, appname, created FROM {$table} ORDER BY ID DESC LIMIT 6" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows  = is_array( $rows )
		? array_values(
			array_filter(
				$rows,
				static function ( $wi_row ) {
					$wi_cid = isset( $wi_row->ID ) ? (int) $wi_row->ID : 0;
					if ( $wi_cid < 1 ) {
						return false;
					}
					$wi_data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $wi_cid ) : null;
					return is_object( $wi_data );
				}
			)
		)
		: array();
	$rows  = array_slice( $rows, 0, 3 );

	$links = array(
		array(
			'url'      => 'https://webinar.campfiremarketing.de/webinar-fahrschule/',
			'label'    => __( 'Thursday (German)', 'webinar-ignition' ),
			'external' => true,
		),
		array(
			'url'      => 'https://webinarignition.com/the-webinar-driving-school/',
			'label'    => __( 'Thursday (English)', 'webinar-ignition' ),
			'external' => true,
		),
		array(
			'url'      => 'https://demo.webinarignition.com/',
			'label'    => __( 'On-demand demo', 'webinar-ignition' ),
			'external' => true,
		),
		array(
			'url'      => admin_url( 'admin.php?page=webinarignition-dashboard#wi-support' ),
			'label'    => __( 'Support', 'webinar-ignition' ),
			'external' => false,
		),
	);
	?>
	<div class="wi-dbo">
		<div class="wi-dbo-head">
			<span class="wi-dbo-brand">
				<?php if ( defined( 'WEBINARIGNITION_URL' ) ) : ?>
					<img class="wi-dbo-logo" src="<?php echo esc_url( WEBINARIGNITION_URL . 'images/logo-avatar.png' ); ?>" alt="" width="22" height="22" />
				<?php endif; ?>
				<span class="wi-dbo-title">WebinarIgnition</span>
				<?php if ( '' !== $version ) : ?>
					<span class="wi-dbo-version">v<?php echo esc_html( $version ); ?></span>
				<?php endif; ?>
			</span>
			<a class="button button-primary wi-dbo-cta" href="<?php echo esc_url( $create_url ); ?>"><?php esc_html_e( 'New webinar', 'webinar-ignition' ); ?></a>
		</div>

		<button type="button" class="wi-dbo-peek" aria-expanded="false" aria-controls="wi-dbo-body">
			<span class="wi-dbo-peek-text"><?php echo esc_html( $teaser ); ?></span>
			<span class="wi-dbo-peek-label"><?php esc_html_e( 'Show more', 'webinar-ignition' ); ?></span>
		</button>

		<div class="wi-dbo-body" id="wi-dbo-body">
			<section class="wi-dbo-section wi-dbo-section--recent">
				<h4 class="wi-dbo-h"><?php esc_html_e( 'Recently created', 'webinar-ignition' ); ?></h4>
				<?php if ( empty( $rows ) ) : ?>
					<p class="wi-dbo-empty"><?php esc_html_e( 'No webinars yet.', 'webinar-ignition' ); ?></p>
					<p class="wi-dbo-actions"><a class="button button-primary" href="<?php echo esc_url( $create_url ); ?>"><?php esc_html_e( 'Create your first webinar', 'webinar-ignition' ); ?></a></p>
				<?php else : ?>
					<ul class="wi-dbo-recent">
						<?php
						foreach ( $rows as $row ) :
							$wi_id   = isset( $row->ID ) ? (int) $row->ID : 0;
							$wi_name = isset( $row->appname ) ? trim( (string) $row->appname ) : '';
							if ( '' === $wi_name ) {
								/* translators: %d: campaign ID */
								$wi_name = sprintf( __( 'Webinar #%d', 'webinar-ignition' ), $wi_id );
							}
							$wi_edit  = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wi_id );
							$wi_raw   = isset( $row->created ) ? (string) $row->created : '';
							$wi_date  = '' !== $wi_raw ? mysql2date( get_option( 'date_format' ), $wi_raw ) : '';
							$wi_icon  = function_exists( 'wi_icon' ) ? wi_icon( 'pencil', array( 'size' => '0.95em' ) ) : '';
							?>
							<li class="wi-dbo-recent-row">
								<a class="wi-dbo-recent-title" href="<?php echo esc_url( $wi_edit ); ?>"><?php echo esc_html( $wi_name ); ?></a>
								<span class="wi-dbo-recent-meta">
									<?php if ( '' !== $wi_date ) : ?>
										<time class="wi-dbo-recent-date" datetime="<?php echo esc_attr( $wi_raw ); ?>"><?php echo esc_html( $wi_date ); ?></time>
									<?php endif; ?>
									<a class="wi-dbo-recent-edit" href="<?php echo esc_url( $wi_edit ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: campaign name */ __( 'Edit %s', 'webinar-ignition' ), $wi_name ) ); ?>"><?php echo $wi_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wi_icon() returns sanitized SVG markup. ?></a>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>

			<?php if ( ! empty( $news ) ) : ?>
				<section class="wi-dbo-section wi-dbo-section--news">
					<h4 class="wi-dbo-h"><?php esc_html_e( 'News & updates', 'webinar-ignition' ); ?></h4>
					<ul class="wi-dbo-news">
						<?php foreach ( $news as $wi_item ) : ?>
							<li><span class="wi-dbo-badge"><?php esc_html_e( 'NEW', 'webinar-ignition' ); ?></span><span><?php echo esc_html( $wi_item ); ?></span></li>
						<?php endforeach; ?>
					</ul>
					<p class="wi-dbo-more"><a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition_changelog' ) ); ?>"><?php esc_html_e( 'Details in the changelog', 'webinar-ignition' ); ?></a></p>
				</section>
			<?php endif; ?>

			<p class="wi-dbo-links">
				<?php foreach ( $links as $wi_link ) : ?>
					<a href="<?php echo esc_url( $wi_link['url'] ); ?>"<?php echo $wi_link['external'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
						<?php echo esc_html( $wi_link['label'] ); ?>
						<?php
						if ( $wi_link['external'] && function_exists( 'wi_icon' ) ) {
							echo wi_icon( 'external-link', array( 'size' => '0.85em', 'class' => 'wi-dbo-ext' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wi_icon() returns sanitized SVG markup.
						}
						?>
					</a>
				<?php endforeach; ?>
			</p>
		</div>
	</div>
	<style>
	#wi_dashboard_overview .wi-dbo-head {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 12px;
		padding: 2px 0 12px;
		border-bottom: 1px solid #f0f0f1;
	}
	#wi_dashboard_overview .wi-dbo-brand {
		display: flex;
		align-items: center;
		gap: 8px;
		min-width: 0;
	}
	#wi_dashboard_overview .wi-dbo-logo {
		width: 22px;
		height: 22px;
		border-radius: 5px;
		display: block;
	}
	#wi_dashboard_overview .wi-dbo-title {
		font-size: 14px;
		font-weight: 600;
		color: #1d2327;
		white-space: nowrap;
	}
	#wi_dashboard_overview .wi-dbo-version {
		font-size: 12px;
		color: #646970;
		white-space: nowrap;
	}
	#wi_dashboard_overview .wi-dbo-cta {
		flex: 0 0 auto;
	}
	#wi_dashboard_overview .wi-dbo-peek {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 10px;
		width: 100%;
		margin: 0;
		padding: 10px 0 2px;
		border: 0;
		background: transparent;
		color: #50575e;
		font-size: 12px;
		text-align: left;
		cursor: pointer;
	}
	#wi_dashboard_overview .wi-dbo-peek:hover,
	#wi_dashboard_overview .wi-dbo-peek:focus {
		color: #1d2327;
	}
	#wi_dashboard_overview .wi-dbo-peek-text {
		min-width: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
	#wi_dashboard_overview .wi-dbo-peek-label {
		flex: 0 0 auto;
		color: #2271b1;
		font-weight: 600;
	}
	#wi_dashboard_overview .wi-dbo-body {
		display: none;
	}
	#wi_dashboard_overview.is-expanded .wi-dbo-body {
		display: block;
	}
	@media (hover: hover) and (pointer: fine) {
		#wi_dashboard_overview.is-hover-open .wi-dbo-body {
			display: block;
		}
	}
	#wi_dashboard_overview .wi-dbo-section {
		padding: 12px 0;
		border-bottom: 1px solid #f0f0f1;
	}
	#wi_dashboard_overview .wi-dbo-h {
		margin: 0 0 8px;
		font-size: 12px;
		font-weight: 600;
		letter-spacing: 0.04em;
		text-transform: uppercase;
		color: #646970;
	}
	#wi_dashboard_overview .wi-dbo-recent {
		margin: 0;
		padding: 0;
		list-style: none;
	}
	#wi_dashboard_overview .wi-dbo-recent-row {
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 10px;
		padding: 6px 0;
	}
	#wi_dashboard_overview .wi-dbo-recent-row + .wi-dbo-recent-row {
		border-top: 1px solid #f6f7f7;
	}
	#wi_dashboard_overview .wi-dbo-recent-title {
		min-width: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		font-weight: 500;
		text-decoration: none;
	}
	#wi_dashboard_overview .wi-dbo-recent-meta {
		flex: 0 0 auto;
		display: inline-flex;
		align-items: center;
		gap: 8px;
		font-size: 12px;
		color: #646970;
	}
	#wi_dashboard_overview .wi-dbo-recent-edit {
		display: inline-flex;
		align-items: center;
		color: #646970;
		text-decoration: none;
	}
	#wi_dashboard_overview .wi-dbo-recent-edit:hover {
		color: #2271b1;
	}
	#wi_dashboard_overview .wi-dbo-news {
		margin: 0;
		padding: 0;
		list-style: none;
	}
	#wi_dashboard_overview .wi-dbo-news li {
		display: flex;
		align-items: flex-start;
		gap: 8px;
		padding: 4px 0;
		line-height: 1.45;
	}
	#wi_dashboard_overview .wi-dbo-badge {
		flex: 0 0 auto;
		margin-top: 1px;
		padding: 1px 6px;
		border-radius: 999px;
		background: #00a32a;
		color: #fff;
		font-size: 10px;
		font-weight: 700;
		letter-spacing: 0.04em;
		line-height: 1.5;
	}
	#wi_dashboard_overview .wi-dbo-more {
		margin: 8px 0 0;
	}
	#wi_dashboard_overview .wi-dbo-links {
		display: flex;
		flex-wrap: wrap;
		gap: 6px 14px;
		margin: 12px 0 0;
		padding: 0;
		font-size: 12px;
	}
	#wi_dashboard_overview .wi-dbo-links a {
		display: inline-flex;
		align-items: center;
		gap: 4px;
		text-decoration: none;
	}
	#wi_dashboard_overview .wi-dbo-ext {
		color: #8c8f94;
	}
	#wi_dashboard_overview .wi-dbo-empty {
		margin: 0 0 8px;
		color: #646970;
	}
	#wi_dashboard_overview .wi-dbo-actions {
		margin: 0;
	}
	</style>
	<script>
	(function () {
		var root = document.getElementById( 'wi_dashboard_overview' );
		if ( ! root ) { return; }
		var btn = root.querySelector( '.wi-dbo-peek' );
		var label = root.querySelector( '.wi-dbo-peek-label' );
		var labelMore = <?php echo wp_json_encode( __( 'Show more', 'webinar-ignition' ) ); ?>;
		var labelLess = <?php echo wp_json_encode( __( 'Show less', 'webinar-ignition' ) ); ?>;
		var pinned = false;
		var dwellMs = 600;
		var moveTolerance = 8;
		var hoverTimer = null;
		var suppressed = false;
		var lastX = 0;
		var lastY = 0;
		function setOpen( open ) {
			root.classList.toggle( 'is-expanded', !! open );
			if ( btn ) {
				btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			}
			if ( label ) {
				label.textContent = open ? labelLess : labelMore;
			}
		}
		function clearDwell() {
			if ( hoverTimer ) {
				window.clearTimeout( hoverTimer );
				hoverTimer = null;
			}
		}
		function restartDwell() {
			clearDwell();
			if ( suppressed || root.classList.contains( 'is-hover-open' ) ) {
				return;
			}
			hoverTimer = window.setTimeout( function () {
				hoverTimer = null;
				root.classList.add( 'is-hover-open' );
			}, dwellMs );
		}
		setOpen( false );
		if ( btn ) {
			btn.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				pinned = ! pinned;
				setOpen( pinned );
				clearDwell();
				if ( ! pinned ) {
					suppressed = true;
					root.classList.remove( 'is-hover-open' );
				}
			} );
		}
		if ( ! window.matchMedia || ! window.matchMedia( '(hover: hover) and (pointer: fine)' ).matches ) {
			return;
		}
		root.addEventListener( 'mouseenter', function ( e ) {
			suppressed = false;
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		root.addEventListener( 'mousemove', function ( e ) {
			if ( Math.abs( e.clientX - lastX ) < moveTolerance && Math.abs( e.clientY - lastY ) < moveTolerance ) {
				return;
			}
			lastX = e.clientX;
			lastY = e.clientY;
			restartDwell();
		} );
		root.addEventListener( 'wheel', function () {
			restartDwell();
		}, { passive: true } );
		root.addEventListener( 'mouseleave', function () {
			clearDwell();
			suppressed = false;
			root.classList.remove( 'is-hover-open' );
		} );
	})();
	</script>
	<?php
}
