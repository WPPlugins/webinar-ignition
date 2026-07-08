<?php
/**
 * REST: wi_scan_result field + optional POST rescan for editor feedback after saves.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WI_Asset_Rest {

	/**
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes_and_fields' ) );
		add_action( 'rest_after_insert_page', array( __CLASS__, 'after_rest_insert' ), 20, 3 );
		add_action( 'rest_after_insert_post', array( __CLASS__, 'after_rest_insert' ), 20, 3 );
		add_action( 'rest_after_insert_wp_template', array( __CLASS__, 'after_rest_insert' ), 20, 3 );
		add_action( 'rest_after_insert_wp_template_part', array( __CLASS__, 'after_rest_insert' ), 20, 3 );
		add_action( 'rest_after_insert_wp_block', array( __CLASS__, 'after_rest_insert' ), 20, 3 );
	}

	/**
	 * Gutenberg / app saves: refresh shortcode meta + page index (save_post also runs, this covers edge cases).
	 *
	 * @param WP_Post         $post     Inserted post.
	 * @param WP_REST_Request $request  Request.
	 * @param bool            $creating Whether this is a new post.
	 * @return void
	 */
	public static function after_rest_insert( $post, $request, $creating ) {
		unset( $request, $creating );
		if ( $post instanceof WP_Post && class_exists( 'WI_Save_Scanner' ) && ( ! function_exists( 'wi_save_dispatcher_post_is_relevant' ) || wi_save_dispatcher_post_is_relevant( (int) $post->ID, $post ) ) ) {
			WI_Save_Scanner::scan_post( (int) $post->ID );
		}
	}

	/**
	 * @return void
	 */
	public static function register_routes_and_fields() {
		$schema = array(
			'description' => __( 'WebinarIgnition asset scanner snapshot for this post.', 'webinar-ignition' ),
			'type'        => 'object',
			'context'     => array( 'view', 'edit' ),
			'properties'  => array(
				'post_meta_mode' => array(
					'type' => 'string',
				),
				'post_meta_tags' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
				'page_index_row' => array(
					'type' => 'object',
				),
			),
		);

		register_rest_field(
			array( 'page', 'post' ),
			'wi_scan_result',
			array(
				'schema'       => $schema,
				'get_callback' => array( __CLASS__, 'rest_get_wi_scan_result' ),
			)
		);

		register_rest_route(
			'webinarignition/v1',
			'/wi-asset-rescan/(?P<id>\\d+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can_edit_post_id_param' ),
				'callback'            => array( __CLASS__, 'rest_post_rescan' ),
				'args'                => array(
					'id' => array(
						'description' => __( 'Post ID.', 'webinar-ignition' ),
						'type'        => 'integer',
						'required'    => true,
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return bool|WP_Error
	 */
	public static function can_edit_post_id_param( $request ) {
		$id = (int) $request['id'];
		if ( $id <= 0 ) {
			return false;
		}
		return current_user_can( 'edit_post', $id );
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_post_rescan( $request ) {
		$id = (int) $request['id'];
		if ( $id <= 0 || ! get_post( $id ) ) {
			return new WP_Error( 'wi_invalid_post', __( 'Invalid post.', 'webinar-ignition' ), array( 'status' => 404 ) );
		}
		if ( class_exists( 'WI_Save_Scanner' ) ) {
			WI_Save_Scanner::scan_post( $id );
		}
		$payload = self::build_scan_payload_for_post( $id );
		return rest_ensure_response( $payload );
	}

	/**
	 * @param array<string,mixed> $obj Post array as in REST response.
	 * @return array<string,mixed>|null
	 */
	public static function rest_get_wi_scan_result( $obj ) {
		$post_id = isset( $obj['id'] ) ? (int) $obj['id'] : 0;
		if ( $post_id <= 0 ) {
			return null;
		}
		return self::build_scan_payload_for_post( $post_id );
	}

	/**
	 * @param int $post_id Post ID.
	 * @return array<string,mixed>
	 */
	private static function build_scan_payload_for_post( $post_id ) {
		$post_id = (int) $post_id;
		$tags    = get_post_meta( $post_id, '_wi_page_shortcodes', true );
		if ( ! is_array( $tags ) ) {
			$tags = array();
		}
		$tags = array_values( array_unique( array_map( 'strval', $tags ) ) );
		$mode = metadata_exists( 'post', $post_id, '_wi_page_mode' )
			? (string) get_post_meta( $post_id, '_wi_page_mode', true )
			: '';
		$row = array();
		if ( class_exists( 'WI_Asset_Gate' ) ) {
			$idx = WI_Asset_Gate::get_page_index();
			$key = (string) $post_id;
			if ( isset( $idx[ $key ] ) && is_array( $idx[ $key ] ) ) {
				$row = $idx[ $key ];
			}
		}
		return array(
			'post_meta_mode' => $mode,
			'post_meta_tags' => $tags,
			'page_index_row' => $row,
		);
	}
}
