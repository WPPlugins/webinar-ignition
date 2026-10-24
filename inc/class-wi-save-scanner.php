<?php
/**
 * Save-time scanner: detects WI shortcodes in post + builder storage, writes _wi_page_shortcodes meta,
 * refreshes wi_asset_page_index. Global widget/FSE scan refreshes wi_asset_global_bundle.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WI_Save_Scanner {

	/**
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'filter_local_private_urls' ), 25, 2 );
		add_filter( 'the_content', array( __CLASS__, 'filter_render_local_private_urls' ), 12 );
		wi_register_save_surface( array( 'surface' => 'any', 'priority' => 25, 'callback' => array( __CLASS__, 'on_save_post' ) ) );
		add_action( 'webinar_saved', array( __CLASS__, 'on_webinar_saved' ), 30, 2 );
		add_action( 'after_switch_theme', array( __CLASS__, 'on_theme_or_plugin_change' ), 20 );
		add_action( 'activated_plugin', array( __CLASS__, 'on_theme_or_plugin_change' ), 20 );
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_theme_or_plugin_change' ), 20 );
		add_action( 'update_option_sidebars_widgets', array( __CLASS__, 'on_widgets_changed' ), 20, 2 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_build_initial_index' ), 5 );
		add_action( 'wi_asset_index_rebuild_chunk', array( __CLASS__, 'rebuild_chunk_handler' ), 10, 1 );
	}

	/**
	 * First admin request after upgrade: schedule the index rebuild in the background.
	 *
	 * This must NOT do heavy work inline: a synchronous full scan inside an admin/admin-ajax
	 * request got killed (499) before it could set `wi_asset_index_built`, so every request
	 * re-started it → permanent CPU load. We only plan one background chain here and return.
	 *
	 * @return void
	 */
	public static function maybe_build_initial_index() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'wi_asset_index_built', false ) ) {
			return;
		}
		self::schedule_index_rebuild();
	}

	/**
	 * Plan the background rebuild chain exactly once (deduped) and return immediately.
	 *
	 * @return void
	 */
	public static function schedule_index_rebuild() {
		if ( get_option( 'wi_asset_index_built', false ) ) {
			return;
		}
		if ( get_transient( 'wi_asset_index_rebuild_scheduled' ) ) {
			return;
		}
		// An already pending chunk (any offset) means the chain is alive — do not plan a second one.
		if ( self::rebuild_chunk_is_scheduled() ) {
			return;
		}
		set_transient( 'wi_asset_index_rebuild_scheduled', 1, 10 * MINUTE_IN_SECONDS );
		$offset = (int) get_option( 'wi_asset_index_rebuild_offset', 0 );
		if ( $offset < 0 ) {
			$offset = 0;
		}
		self::schedule_rebuild_chunk( $offset );
	}

	/**
	 * Whether any chunk of the rebuild chain is already queued.
	 *
	 * @return bool
	 */
	private static function rebuild_chunk_is_scheduled() {
		$hook = 'wi_asset_index_rebuild_chunk';
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			$group = defined( 'WI_MAIL_BATCH_GROUP' ) ? WI_MAIL_BATCH_GROUP : 'webinarignition';
			if ( as_has_scheduled_action( $hook, null, $group ) ) {
				return true;
			}
		}
		if ( function_exists( 'wp_next_scheduled' ) ) {
			return (bool) wp_next_scheduled( $hook );
		}
		return false;
	}

	/**
	 * Queue one rebuild chunk through the shared scheduler wrapper (AS, else WP-Cron).
	 *
	 * @param int $offset Number of already-scanned posts in the ordered id list.
	 * @return void
	 */
	public static function schedule_rebuild_chunk( $offset ) {
		$offset = max( 0, (int) $offset );
		$hook   = 'wi_asset_index_rebuild_chunk';
		$args   = array( 'offset' => $offset );
		$when   = time() + 5;

		if ( function_exists( 'wi_mail_batch_schedule' ) ) {
			wi_mail_batch_schedule( $hook, $args, $when );
			return;
		}
		if ( function_exists( 'as_schedule_single_action' ) ) {
			$group = defined( 'WI_MAIL_BATCH_GROUP' ) ? WI_MAIL_BATCH_GROUP : 'webinarignition';
			if ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, $group ) ) {
				return;
			}
			as_schedule_single_action( $when, $hook, $args, $group );
			return;
		}
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( $when, $hook, array( $args ) );
		}
	}

	/**
	 * How many posts one rebuild chunk scans.
	 *
	 * @return int
	 */
	public static function rebuild_chunk_size() {
		return max( 1, (int) apply_filters( 'wi_asset_index_rebuild_chunk_size', 100 ) );
	}

	/**
	 * Ordered, unique list of every post that participates in the asset index.
	 *
	 * Same sources as {@see rescan_all_asset_pages()} (index keys + WI meta), ORDER BY post_id.
	 *
	 * @return int[]
	 */
	public static function asset_index_post_ids() {
		global $wpdb;

		$ids = array();
		$index = get_option( 'wi_asset_page_index', array() );
		if ( is_array( $index ) ) {
			foreach ( array_keys( $index ) as $k ) {
				$p = (int) $k;
				if ( $p > 0 ) {
					$ids[] = $p;
				}
			}
		}

		$sql_ids = $wpdb->get_col(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta}
			WHERE meta_key IN (
				'webinarignitionx_webinar_id',
				'webinarignitionx_meta_box_select',
				'webinarignition_thank_you_page',
				'_wi_page_mode',
				'webinarignition_has_sc_page',
				'webinarignition_registration_page_number',
				'_wi_page_shortcodes',
				'ct_builder_shortcodes',
				'ct_builder_json',
				'ct_other_template'
			)
			ORDER BY post_id ASC"
		);
		foreach ( (array) $sql_ids as $pid ) {
			$ids[] = (int) $pid;
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * Process one background chunk of the rebuild chain, then queue the next one.
	 *
	 * Stops at once when the index flag is already set. At the end of the chain it refreshes
	 * the global bundle, sets the flag and busts the gate cache.
	 *
	 * @param array<string,mixed>|int $args Action args (`offset`).
	 * @return void
	 */
	public static function rebuild_chunk_handler( $args ) {
		if ( ! is_array( $args ) ) {
			$args = array();
		}
		if ( get_option( 'wi_asset_index_built', false ) ) {
			delete_option( 'wi_asset_index_rebuild_offset' );
			delete_transient( 'wi_asset_index_rebuild_scheduled' );
			return;
		}

		$offset = isset( $args['offset'] ) ? (int) $args['offset'] : (int) get_option( 'wi_asset_index_rebuild_offset', 0 );
		if ( $offset < 0 ) {
			$offset = 0;
		}

		$ids   = self::asset_index_post_ids();
		$total = count( $ids );
		$chunk = array_slice( $ids, $offset, self::rebuild_chunk_size() );
		foreach ( $chunk as $pid ) {
			self::scan_post( (int) $pid, array( 'batch' => true ) );
		}

		$next = $offset + count( $chunk );
		if ( ! empty( $chunk ) && $next < $total ) {
			update_option( 'wi_asset_index_rebuild_offset', $next, false );
			self::schedule_rebuild_chunk( $next );
			return;
		}

		// Chain finished (or nothing to scan).
		delete_option( 'wi_asset_index_rebuild_offset' );
		delete_transient( 'wi_asset_index_rebuild_scheduled' );
		self::refresh_global_bundle();
		update_option( 'wi_asset_index_built', true, false );
		if ( class_exists( 'WI_Asset_Gate' ) ) {
			WI_Asset_Gate::bust_cache();
		}
	}


	/**
	 * Prevent WI-created participant pages from storing local/private asset URLs.
	 *
	 * @param array $data    Sanitized post data.
	 * @param array $postarr Raw post array.
	 * @return array
	 */
	public static function filter_local_private_urls( $data, $postarr ) {
		unset( $postarr );
		if ( empty( $data['post_content'] ) || empty( $data['post_type'] ) || ! in_array( $data['post_type'], array( 'page', 'post', 'wp_block' ), true ) ) {
			return $data;
		}
		$content = (string) $data['post_content'];
		if ( false === stripos( $content, 'webinarignition' ) && false === stripos( $content, 'wi_' ) ) {
			return $data;
		}
		$clean = self::strip_local_private_urls( $content );
		if ( $clean !== $content ) {
			$data['post_content'] = $clean;
			set_transient( 'wi_local_private_url_stripped_notice', time(), MINUTE_IN_SECONDS );
		}
		return $data;
	}


	/**
	 * Strip already-saved local/private URLs before WI participant content renders.
	 *
	 * @param string $content Rendered content.
	 * @return string
	 */
	public static function filter_render_local_private_urls( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		if ( false === stripos( $content, 'webinarignition' ) && false === stripos( $content, 'wi_' ) ) {
			return $content;
		}
		return self::strip_local_private_urls( $content );
	}

	/**
	 * @param string $content Raw content.
	 * @return string
	 */
	private static function strip_local_private_urls( $content ) {
		return preg_replace( '#https?://(?:localhost|127\.0\.0\.1|0\.0\.0\.0|10\.\d{1,3}\.\d{1,3}\.\d{1,3}|192\.168\.\d{1,3}\.\d{1,3}|172\.(?:1[6-9]|2\d|3[0-1])\.\d{1,3}\.\d{1,3}|[^/\s"\']+\.local)([^\s"\'<>)]*)?#i', '', (string) $content );
	}

	/**
	 * @param object      $webinar_data     New data.
	 * @param object|null $old_webinar_data Old data.
	 * @return void
	 */
	public static function on_webinar_saved( $webinar_data, $old_webinar_data = null ) {
		unset( $old_webinar_data );
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return;
		}
		$cid = (int) $webinar_data->id;
		$fresh = get_option( 'webinarignition_campaign_' . $cid );
		if ( ! is_object( $fresh ) ) {
			$fresh = $webinar_data;
		}
		$page_ids = array();
		if ( ! empty( $fresh->custom_registration_page ) && is_array( $fresh->custom_registration_page ) ) {
			foreach ( $fresh->custom_registration_page as $p ) {
				$page_ids[] = (int) $p;
			}
		}
		foreach ( array( 'custom_thankyou_page', 'custom_webinar_page', 'custom_replay_page', 'custom_countdown_page' ) as $prop ) {
			if ( ! empty( $fresh->$prop ) ) {
				$page_ids[] = (int) $fresh->$prop;
			}
		}
		$page_ids = array_values( array_unique( array_filter( $page_ids ) ) );
		foreach ( $page_ids as $pid ) {
			self::scan_post( $pid );
		}
		self::refresh_global_bundle();
		// Only nag admins when shortcode/link health is actually failing (not on every clean save).
		if ( function_exists( 'wi_unlinked_sc_invalidate_live_fresh' ) ) {
			wi_unlinked_sc_invalidate_live_fresh();
		}
		$wi_asset_gate_issues = function_exists( 'wi_campaign_asset_gate_has_issues' ) && wi_campaign_asset_gate_has_issues( $fresh );
		if ( $wi_asset_gate_issues ) {
			$pages_for_notice = ! empty( $page_ids ) ? count( $page_ids ) : 1;
			set_transient(
				'wi_webinar_saved_asset_scan_notice',
				array(
					'campaign_id' => $cid,
					'pages'       => (int) $pages_for_notice,
					'time'        => time(),
				),
				3 * MINUTE_IN_SECONDS
			);
		}
	}

	/**
	 * Rebuild the asset index for every participating post in the BACKGROUND.
	 *
	 * The heavy scan no longer runs inline (it killed admin/admin-ajax requests). This clears the
	 * readiness flag and plans one chunked background chain — the same chain admin_init uses after
	 * a plugin/theme change — then returns the number of posts that will be scanned.
	 *
	 * @return int Number of posts queued for the background rebuild.
	 */
	public static function rescan_all_asset_pages() {
		$count = count( self::asset_index_post_ids() );

		delete_option( 'wi_asset_index_rebuild_offset' );
		delete_transient( 'wi_asset_index_rebuild_scheduled' );
		delete_option( 'wi_asset_index_built' );

		self::schedule_index_rebuild();

		return $count;
	}

	/**
	 * @return void
	 */
	public static function on_theme_or_plugin_change() {
		delete_option( 'wi_asset_index_built' );
		if ( class_exists( 'WI_Asset_Gate' ) ) {
			WI_Asset_Gate::bust_cache();
		}
	}

	/**
	 * @param mixed $old Old option value.
	 * @param mixed $new New option value.
	 * @return void
	 */
	public static function on_widgets_changed( $old, $new ) {
		unset( $old, $new );
		self::refresh_global_bundle();
	}

	/**
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @return void
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$allowed = array( 'page', 'post', 'wp_template', 'wp_template_part', 'wp_block' );
		if ( ! in_array( $post->post_type, $allowed, true ) ) {
			return;
		}
		self::scan_post( (int) $post_id );
		self::refresh_global_bundle();
	}

	/**
	 * @param int   $post_id Post ID.
	 * @param array $args    Optional. `batch` => true skips busting static gate cache each row (caller busts once).
	 * @return void
	 */
	public static function scan_post( $post_id, $args = array() ) {
		$post_id = (int) $post_id;
		$batch   = ! empty( $args['batch'] );
		if ( $post_id <= 0 ) {
			return;
		}

		$blobs = array();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$blobs = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
		} else {
			$blobs[] = (string) get_post_field( 'post_content', $post_id );
		}
		$haystack = implode( "\n", array_map( 'strval', (array) $blobs ) );
		// #Builder-Escape: decode builder-escaped quotes so tag/block/id matchers see plain quotes.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$haystack = wi_normalize_shortcode_quotes( $haystack );
		}

		$tags = array();
		if ( preg_match( '/\[\s*wi_webinar_block\b/i', $haystack ) || strpos( $haystack, 'wi_webinar_block' ) !== false ) {
			$tags[] = 'wi_webinar_block';
		}
		if ( preg_match( '/\[\s*wi_grid\b/i', $haystack ) || strpos( $haystack, 'wi_grid' ) !== false ) {
			$tags[] = 'wi_grid';
		}
		if ( preg_match( '/\[\s*webinarignition_footer\b/i', $haystack ) ) {
			$tags[] = 'webinarignition_footer';
		}
		$tags = array_values( array_unique( $tags ) );

		update_post_meta( $post_id, '_wi_page_shortcodes', $tags );

		// If the page has no WI markup and no funnel markers, normalise mode to "none".
		$ty_meta = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
		$is_ty   = ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta );
		$funnel  = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) > 0
			|| (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) > 0
			|| $is_ty
			|| '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true )
			|| '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true );

		if ( empty( $tags ) && ! $funnel ) {
			update_post_meta( $post_id, '_wi_page_mode', 'none' );
		}

		// Auto-mark plain pages carrying the registration block shortcode as SC Custom so the router
		// renders them natively (theme untouched, shortcode outputs the form) — no campaign auto-link.
		// Skip WI-wizard pages (they keep their wizard mode) and dedicated TY pages.
		$builder_owned = function_exists( 'webinarignition_post_built_with_layout_builder' )
			&& webinarignition_post_built_with_layout_builder( $post_id );
		if (
			get_post_type( $post_id ) === 'page'
			&& in_array( 'wi_webinar_block', $tags, true )
			&& ! $is_ty
			&& (
				$builder_owned
				|| (
					'1' !== (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
					&& '' === (string) get_post_meta( $post_id, 'webinarignition_registration_page_number', true )
				)
			)
		) {
			$existing_mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
				? (string) get_post_meta( $post_id, '_wi_page_mode', true )
				: '';
			if ( 'gb_sc_custom' !== $existing_mode && ( $builder_owned || 'legacy' !== $existing_mode ) ) {
				update_post_meta( $post_id, '_wi_page_mode', 'gb_sc_custom' );
			}
			if ( '1' !== (string) get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) {
				update_post_meta( $post_id, 'webinarignition_has_sc_page', '1' );
			}
			// Derive webinarignitionx_webinar_id from the shortcode's id="…" attribute when unset,
			// so the router can resolve the campaign for the gb_sc_custom branch without a manual link.
			if ( '' === (string) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true )
				&& preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bid=\\\\?["\']?(\d+)\\\\?["\']?/i', $haystack, $m )
			) {
				update_post_meta( $post_id, 'webinarignitionx_webinar_id', (int) $m[1] );
			}
			// Preserve the saved page template. Custom-SC mode controls routing,
			// but the WordPress page-template dropdown remains the admin's source of truth.
		}

		if ( class_exists( 'WI_Asset_Gate' ) ) {
			WI_Asset_Gate::sync_index_for_post( $post_id );
			if ( ! $batch ) {
				WI_Asset_Gate::bust_cache();
			}
		}
	}

	/**
	 * Scan widgets + classic widget options for WI shortcodes; set wi_asset_global_bundle.
	 *
	 * @return void
	 */
	public static function refresh_global_bundle() {
		$tags = array();

		$sidebars = get_option( 'sidebars_widgets', array() );
		if ( is_array( $sidebars ) ) {
			foreach ( $sidebars as $widgets ) {
				if ( ! is_array( $widgets ) ) {
					continue;
				}
				foreach ( $widgets as $widget_id ) {
					if ( ! is_string( $widget_id ) || ! preg_match( '/^(.+)-(\d+)$/', $widget_id, $m ) ) {
						continue;
					}
					$option = 'widget_' . $m[1];
					$data   = get_option( $option, array() );
					if ( ! is_array( $data ) ) {
						continue;
					}
					$num = (int) $m[2];
					if ( empty( $data[ $num ] ) || ! is_array( $data[ $num ] ) ) {
						continue;
					}
					$instance = $data[ $num ];
					$text     = '';
					if ( isset( $instance['text'] ) ) {
						$text .= (string) $instance['text'];
					}
					if ( isset( $instance['content'] ) ) {
						$text .= (string) $instance['content'];
					}
					self::collect_tags_from_blob( $text, $tags );
				}
			}
		}

		$bundle = array(
			'active' => ! empty( $tags ),
			'tags'   => array_values( array_unique( $tags ) ),
			'v'      => 2,
		);
		update_option( 'wi_asset_global_bundle', $bundle, true );
		if ( class_exists( 'WI_Asset_Gate' ) ) {
			WI_Asset_Gate::bust_cache();
		}
	}

	/**
	 * @param string $blob Raw text.
	 * @param array  $tags Tags accumulator (by ref).
	 * @return void
	 */
	private static function collect_tags_from_blob( $blob, array &$tags ) {
		if ( ! is_string( $blob ) || '' === $blob ) {
			return;
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b/i', $blob ) ) {
			$tags[] = 'wi_webinar_block';
		}
		if ( preg_match( '/\[\s*wi_grid\b/i', $blob ) ) {
			$tags[] = 'wi_grid';
		}
		if ( preg_match( '/\[\s*webinarignition_footer\b/i', $blob ) ) {
			$tags[] = 'webinarignition_footer';
		}
	}
}
