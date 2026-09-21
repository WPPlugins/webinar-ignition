<?php
/**
 * Frontend asset gate: skip WI script/style bundles when the request is not WI-relevant.
 *
 * Constants (frontend only, set on {@see 'wp'} priority 1):
 * - WI_ASSET_NEEDED (bool)
 * - WI_ASSET_MODE (string) legacy|gutenberg|gb_sc_custom|global_sc|none
 * - WI_ASSET_TAGS (string[]) short bundle keys detected at save time
 *
 * Kill-switch: define( 'WI_ASSET_GATE_DISABLED', true ); in wp-config.php — always loads WI assets.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WI_Asset_Gate {

	/** @var array<string, array>|null */
	private static $page_index;

	/** @var array<string, mixed>|null */
	private static $global_bundle;

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'wp', array( __CLASS__, 'resolve_frontend_flags' ), 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'remove_index_for_post' ) );
	}

	/**
	 * @return array<string, array>
	 */
	public static function get_page_index() {
		if ( null === self::$page_index ) {
			self::$page_index = (array) get_option( 'wi_asset_page_index', array() );
		}
		return self::$page_index;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get_global_bundle() {
		if ( null === self::$global_bundle ) {
			self::$global_bundle = (array) get_option(
				'wi_asset_global_bundle',
				array(
					'active' => false,
					'tags'   => array(),
					'v'      => 1,
				)
			);
		}
		return self::$global_bundle;
	}

	/**
	 * @return void
	 */
	public static function bust_cache() {
		self::$page_index   = null;
		self::$global_bundle = null;
	}

	/**
	 * @return void
	 */
	public static function resolve_frontend_flags() {
		if ( is_admin() ) {
			return;
		}

		if ( defined( 'WI_ASSET_GATE_DISABLED' ) && WI_ASSET_GATE_DISABLED ) {
			self::define_flags( true, 'legacy', array() );
			return;
		}

		// Until the scanner has built the index, stay permissive so existing sites do not break.
		if ( ! get_option( 'wi_asset_index_built', false ) ) {
			self::define_flags( true, 'legacy', array() );
			return;
		}

		$post_id = (int) get_queried_object_id();

		$page_index = self::get_page_index();
		$global     = self::get_global_bundle();
		$g_active   = ! empty( $global['active'] );
		$g_tags     = isset( $global['tags'] ) && is_array( $global['tags'] )
			? array_values( array_unique( array_map( 'strval', $global['tags'] ) ) )
			: array();

		if ( is_user_logged_in() && function_exists( 'wi_console_is_request' ) && wi_console_is_request() ) {
			$console_webinar_id = function_exists( 'wi_console_resolve_request' )
				? (int) wi_console_resolve_request()
				: 0;
			if ( $console_webinar_id > 0 ) {
				self::define_flags( true, 'legacy', array_merge( array( 'wi_console' ), $g_tags ) );
				return;
			}
		}

		$wi_page = get_query_var( 'webinarignition_page' );
		if ( '' !== (string) $wi_page && false !== $wi_page ) {
			self::define_flags( true, 'legacy', array_merge( array( 'wi_flow' ), $g_tags ) );
			return;
		}

		$key = (string) $post_id;
		if ( $post_id > 0 && isset( $page_index[ $key ] ) && is_array( $page_index[ $key ] ) ) {
			$entry = $page_index[ $key ];
			$mode  = isset( $entry['mode'] ) ? (string) $entry['mode'] : '';
			$tags  = isset( $entry['tags'] ) && is_array( $entry['tags'] ) ? $entry['tags'] : array();
			$tags  = array_values( array_unique( array_map( 'strval', $tags ) ) );
			if ( '' !== $mode && 'none' !== $mode ) {
				self::define_flags( true, $mode, array_values( array_unique( array_merge( $tags, $g_tags ) ) ) );
				return;
			}
		}

		if ( $g_active ) {
			self::define_flags( true, 'global_sc', $g_tags );
			return;
		}

		$grid_page = (int) get_option( 'wi_grid_page_id', 0 );
		if ( $grid_page > 0 && $post_id === $grid_page ) {
			self::define_flags( true, 'gb_sc_custom', array_merge( array( 'wi_grid' ), $g_tags ) );
			return;
		}

		self::define_flags( false, 'none', array() );
	}

	/**
	 * @param bool   $needed WI_ASSET_NEEDED.
	 * @param string $mode   WI_ASSET_MODE.
	 * @param array  $tags   WI_ASSET_TAGS.
	 * @return void
	 */
	private static function define_flags( $needed, $mode, $tags ) {
		if ( defined( 'WI_ASSET_NEEDED' ) ) {
			return;
		}
		define( 'WI_ASSET_NEEDED', (bool) $needed );
		define( 'WI_ASSET_MODE', (string) $mode );
		define( 'WI_ASSET_TAGS', array_values( array_unique( array_map( 'strval', (array) $tags ) ) ) );
	}

	/**
	 * Sync one row in wi_asset_page_index from post meta (SSOT).
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function sync_index_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}

		$index = (array) get_option( 'wi_asset_page_index', array() );
		$key   = (string) $post_id;

		$mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
			? (string) get_post_meta( $post_id, '_wi_page_mode', true )
			: '';

		$allowed = function_exists( 'wi_valid_page_modes' ) ? wi_valid_page_modes() : array( 'none', 'legacy', 'gutenberg', 'gb_sc_custom' );
		if ( ! in_array( $mode, $allowed, true ) ) {
			$mode = '';
		}

		$tags = get_post_meta( $post_id, '_wi_page_shortcodes', true );
		if ( ! is_array( $tags ) ) {
			$tags = array();
		}
		$tags = array_values( array_unique( array_map( 'strval', $tags ) ) );

		$ty_meta = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
		$is_ty   = ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta );
		$funnel  = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) > 0
			|| (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) > 0
			|| $is_ty
			|| '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true )
			|| '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true );

		$needs_wi = $funnel || ! empty( $tags );

		if ( ! $needs_wi ) {
			unset( $index[ $key ] );
			update_option( 'wi_asset_page_index', $index, false );
			self::$page_index = $index;
			return;
		}

		// Explicit "none" = page intentionally opted out of WI for this layer.
		if ( 'none' === $mode ) {
			unset( $index[ $key ] );
			update_option( 'wi_asset_page_index', $index, false );
			self::$page_index = $index;
			return;
		}

		// v4 HC webinars: main registration / funnel pages often have funnel meta but never received
		// a _wi_page_mode DB row — '' must NOT drop the index entry (that would skip all WI assets).
		if ( '' === $mode || ! in_array( $mode, $allowed, true ) ) {
			$mode = $funnel ? 'legacy' : 'gb_sc_custom';
		}

		$index[ $key ] = array(
			'mode' => $mode,
			'tags' => $tags,
			'v'    => 2,
		);
		update_option( 'wi_asset_page_index', $index, false );
		self::$page_index = $index;
	}

	/**
	 * Drop a page from wi_asset_page_index when it is permanently deleted.
	 *
	 * Every other route into the index runs through sync_index_for_post(), which reads the post's
	 * own meta — a deleted post can never be removed that way, and nothing else removed it either.
	 * The row simply stayed. Measured on staging: 442 of 1360 entries (32%) pointed at posts that
	 * no longer existed, and this index is read on every frontend request.
	 *
	 * Same shape as wi_sc_remove_deleted_page_from_unlinked_index() in inc/wi-page-mode-admin.php,
	 * which already does this for the sibling index. Only writes when there is really something to
	 * drop — this hook also fires for revisions and scheduled-action posts.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function remove_index_for_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}

		$index = (array) get_option( 'wi_asset_page_index', array() );
		$key   = (string) $post_id;
		if ( ! isset( $index[ $key ] ) ) {
			return;
		}

		unset( $index[ $key ] );
		update_option( 'wi_asset_page_index', $index, false );
		self::$page_index = $index;
	}
}
