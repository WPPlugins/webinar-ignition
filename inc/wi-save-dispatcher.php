<?php
/**
 * Central save dispatcher for WebinarIgnition page surfaces.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WI_Save_Dispatcher {
	private static $callbacks = array();
	private static $running   = array();

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'dispatch' ), 5, 3 );
	}

	/** Fuer Diagnose/Messung: alle angemeldeten Save-Callbacks (Reihenfolge = Anmeldung). */
	public static function callbacks() {
		return self::$callbacks;
	}

	/**
	 * Fuer GENAU einen Write abnehmen (Muster wie KSES-Guard / Status-Guard in
	 * wi_fea_apply_text_draft): gibt die abgenommenen Callbacks zurueck, damit der Aufrufer sie
	 * danach mit restore_callback() garantiert wieder anmeldet.
	 *
	 * WARUM (Staging 2026-10-17, Fatal Error gemessen): WI haengt sich in save_post und laesst in
	 * webinarignition_update_webinarignition_data() die Kampagnen-Option lesen. Liegt fuer eine
	 * Kampagne keine Option (Staging: 3 von 269 Zeilen), greift der Zugriff auf eine Eigenschaft
	 * von `false` und die Anfrage stirbt mitten im Speichern — der Text war schon geschrieben,
	 * die Antwort (und damit die Bestaetigung fuer den Host) kam nie. Der Host drueckt erneut und
	 * bekommt den Rueckfall-Satz. Ein reiner Text-Write braucht diese Seitenpflege nicht.
	 *
	 * @param callable $callback Zu entfernender Callback.
	 * @return array|null Position (null, wenn nicht angemeldet).
	 */
	public static function detach_callback( $callback ) {
		foreach ( self::$callbacks as $i => $cb ) {
			if ( $cb['callback'] == $callback ) { // phpcs:ignore WordPress.PHP.StrictComparisons.LooseComparison -- Callbacks sind Arrays/Closures, == ist hier richtig.
				$found = self::$callbacks[ $i ];
				array_splice( self::$callbacks, $i, 1 );
				return array( 'index' => $i, 'callback' => $found );
			}
		}
		return null;
	}

	/**
	 * @param array|null $detached Rueckgabe von detach_callback().
	 * @return void
	 */
	public static function restore_callback( $detached ) {
		if ( ! is_array( $detached ) || empty( $detached['callback'] ) ) {
			return;
		}
		$i = isset( $detached['index'] ) ? (int) $detached['index'] : count( self::$callbacks );
		array_splice( self::$callbacks, $i, 0, array( $detached['callback'] ) );
	}

	public static function register( $args ) {
		if ( empty( $args['callback'] ) || ! is_callable( $args['callback'] ) ) {
			return;
		}
		$args = wp_parse_args(
			$args,
			array(
				'surface'  => 'any',
				'priority' => 10,
				'accepted' => 3,
			)
		);
		$args['surfaces'] = isset( $args['surfaces'] ) && is_array( $args['surfaces'] )
			? array_map( 'sanitize_key', $args['surfaces'] )
			: array( sanitize_key( (string) $args['surface'] ) );
		self::$callbacks[] = $args;
	}

	public static function dispatch( $post_id, $post, $update ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || isset( self::$running[ $post_id ] ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		$allowed = array( 'page', 'post', 'wp_template', 'wp_template_part', 'wp_block' );
		if ( ! in_array( $post->post_type, $allowed, true ) ) {
			return;
		}

		self::$running[ $post_id ] = true;
		$context                  = self::build_context( $post_id, $post );
		if ( empty( $context['relevant'] ) ) {
			self::normalise_non_wi_post( $post_id );
			unset( self::$running[ $post_id ] );
			return;
		}

		update_post_meta( $post_id, '_wi_surfaces', $context['surfaces'] );
		$callbacks = self::$callbacks;
		usort(
			$callbacks,
			static function( $a, $b ) {
				return (int) $a['priority'] <=> (int) $b['priority'];
			}
		);
		foreach ( $callbacks as $cb ) {
			if ( ! self::callback_matches_context( $cb, $context ) ) {
				continue;
			}
			call_user_func( $cb['callback'], $post_id, $post, $update, $context );
		}
		unset( self::$running[ $post_id ] );
	}

	public static function post_is_relevant( $post_id, $post = null ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$context = self::build_context( $post_id, $post );
		return ! empty( $context['relevant'] );
	}

	private static function build_context( $post_id, WP_Post $post ) {
		$blobs = array();
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'collect_markup_source_strings' ) ) ) {
			$blobs = WebinarIgnition_Theme_Manager::collect_markup_source_strings( $post_id );
		} else {
			$blobs[] = (string) $post->post_content;
		}
		$haystack = implode( "\n", array_map( 'strval', (array) $blobs ) );
		$surfaces = self::detect_surfaces( $post_id, $post, $haystack );
		$funnel   = self::has_funnel_meta( $post_id );
		if ( $funnel ) {
			$surfaces[] = 'funnel';
		}
		$surfaces = array_values( array_unique( array_filter( $surfaces ) ) );
		return array(
			'post_id'  => $post_id,
			'post'     => $post,
			'haystack' => $haystack,
			'surfaces' => $surfaces,
			'relevant' => ! empty( $surfaces ) || $funnel,
		);
	}

	private static function detect_surfaces( $post_id, WP_Post $post, $haystack ) {
		unset( $post_id, $post );
		$surfaces = array();
		// #Builder-Escape: decode builder-escaped quotes once so the block= matchers below
		// (and any JSON/entity form) see plain quotes.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$haystack = wi_normalize_shortcode_quotes( (string) $haystack );
		}
		if ( false !== stripos( $haystack, 'wi_grid' ) || preg_match( '/\[\s*wi_grid\b/i', $haystack ) ) {
			$surfaces[] = 'grid';
		}
		if ( preg_match( '/\[\s*webinarignition_footer\b/i', $haystack ) ) {
			$surfaces[] = 'footer';
		}
		if ( false !== stripos( $haystack, 'wi_ai_generator' ) || preg_match( '/\[\s*wi_ai_generator\b/i', $haystack ) ) {
			$surfaces[] = 'ai';
		}
		if ( false !== stripos( $haystack, 'wi_webinar_block' ) || preg_match( '/\[\s*wi_webinar_block\b/i', $haystack ) ) {
			$surfaces[] = 'shortcode';
			if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\']reg_/i', $haystack ) ) {
				$surfaces[] = 'reg';
			}
			if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\']ty_/i', $haystack ) ) {
				$surfaces[] = 'ty';
			}
			if ( preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\'](?:webinar|live|replay)/i', $haystack ) ) {
				$surfaces[] = 'room';
			}
		}
		if ( preg_match( '/\[\s*webinarignition_ty_(?:all|[a-z0-9_]+)\b/i', $haystack ) ) {
			$surfaces[] = 'ty';
			$surfaces[] = 'shortcode';
		}
		return $surfaces;
	}

	private static function has_funnel_meta( $post_id ) {
		$ty_meta = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
		if ( (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) > 0
			|| (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) > 0
			|| 'yes' === (string) $ty_meta
			|| '1' === (string) $ty_meta
			|| 1 === (int) $ty_meta
			|| '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true )
			|| '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
			|| '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
			return true;
		}
		global $wpdb;
		$table_name = $wpdb->prefix . 'webinarignition';
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM $table_name WHERE postID = %d LIMIT 1", $post_id ) );
	}

	private static function normalise_non_wi_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		// #A1097: skip redundant meta writes on every non-WI page save.
		$mode = (string) get_post_meta( $post_id, '_wi_page_mode', true );
		$sc   = get_post_meta( $post_id, '_wi_page_shortcodes', true );
		$has_surfaces = metadata_exists( 'post', $post_id, '_wi_surfaces' );
		$sc_clean     = ( is_array( $sc ) && empty( $sc ) ) || '' === $sc || null === $sc;
		if ( 'none' === $mode && $sc_clean && ! $has_surfaces ) {
			return;
		}
		if ( ! $sc_clean ) {
			update_post_meta( $post_id, '_wi_page_shortcodes', array() );
		}
		if ( 'none' !== $mode ) {
			update_post_meta( $post_id, '_wi_page_mode', 'none' );
		}
		if ( $has_surfaces ) {
			delete_post_meta( $post_id, '_wi_surfaces' );
		}
	}

	private static function callback_matches_context( $callback, $context ) {
		if ( empty( $callback['surfaces'] ) || in_array( 'any', $callback['surfaces'], true ) ) {
			return true;
		}
		return (bool) array_intersect( $callback['surfaces'], $context['surfaces'] );
	}
}

function wi_register_save_surface( $args ) {
	WI_Save_Dispatcher::register( $args );
}

function wi_save_dispatcher_post_is_relevant( $post_id, $post = null ) {
	return WI_Save_Dispatcher::post_is_relevant( $post_id, $post );
}
