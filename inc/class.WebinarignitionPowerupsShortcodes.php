<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class WebinarignitionPowerupsShortcodes {
	/**
	 * Guarded Font Awesome context probe.
	 *
	 * `wi_fa3_context_is_legacy_hc()` lives in wi-frontend-functions.php, which is not
	 * loaded on every surface (e.g. the admin shortcode preview runs without it). When the
	 * helper is absent the context is unknown, so behave as before (legacy = true) instead
	 * of fataling with an undefined function.
	 *
	 * @param int $webinar_id Campaign id.
	 * @return bool
	 */
	private static function fa3_is_legacy_hc( $webinar_id ) {
		if ( function_exists( 'wi_fa3_context_is_legacy_hc' ) ) {
			return (bool) wi_fa3_context_is_legacy_hc( (int) $webinar_id );
		}
		return true;
	}

	private static function webinarignition_get_renamed_shortcodes() {
		return array(
			'old_shortcode_block' => 'new_shortcode_block',
			'ty_message_area' => 'ty_video_area',
		);
	}

	public static function webinarignition_get_available_shortcodes() {
		return array(
			'global_webinar_title' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'global',
				'cb' => 'webinarignition_get_webinar_title',
				'description' => 'global-lead-name',
			),
			'global_webinar_giveaway' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'global',
				'cb' => 'webinarignition_get_webinar_giveaway_compact',
			),
			'global_host_name' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'global',
				'cb' => 'webinarignition_get_host_name',
			),
			'global_lead_name' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'global',
				'cb' => 'webinarignition_get_lead_name',
			),
			'global_lead_email' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'global',
				'cb' => 'webinarignition_get_lead_email',
			),
			'reg_banner' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_banner_short',
				'description' => 'reg-banner',
			),
			'reg_main_headline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_main_headline',
				'description' => 'reg-main-headline',
			),
			'reg_video_area' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				// Block context: takes no space while no video is set (the hero animation
				// stands there instead). The legacy templates call webinarignition_get_video_area()
				// directly and keep the novideo.png placeholder.
				'cb' => 'webinarignition_get_registration_video_block',
				'description' => 'reg-video-area',
			),
			'reg_host_info' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_host_info',
				'description' => 'reg-host-info',
			),
			'reg_sales_headline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_sales_headline',
				'description' => 'reg-sales-headline',
			),
			'reg_sales_copy' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_sales_copy',
				'description' => 'reg-sales-copy',
			),
			'reg_optin_headline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_optin_headline',
			),
			'reg_optin_dates' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_event_dates',
			),
			'reg_optin_dates_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_event_dates_compact',
			),
			'reg_countdown' => array(
				'type' => array( 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_reg_countdown',
				'description' => 'reg-countdown',
			),
			'reg_date_time_inline' => array(
				'type' => array( 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_date_time_inline',
			),
			'reg_date_inline' => array(
				'type' => array( 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_date_inline',
			),
			'reg_time_inline' => array(
				'type' => array( 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_time_inline',
			),
			'reg_timezone_inline' => array(
				'type' => array( 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_timezone_inline',
			),
			'reg_optin_form' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_optin_form',
				'description' => 'reg-optin-form',
			),
			'reg_optin_form_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_optin_form_compact',
			),
			'reg_optin_section' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'registration',
				'cb' => 'webinarignition_get_lp_optin_section',
			),

			// Thankyou page
			'ty_headline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_headline',
				'description' => 'ty-headline',
			),
			'ty_video_area' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_message_area',
				'description' => 'ty-message-area',
			),
			'ty_webinar_url' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_webinar_url',
				'description' => 'ty-webinar-url',
			),
			'ty_webinar_url_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_webinar_url_inline',
			),
			'ty_calendar_reminder' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_calendar_reminder',
				'description' => 'ty-calendar-reminder',
			),
			'ty_calendar_reminder_google_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_calendar_reminder_google',
			),
			'ty_calendar_reminder_outlook_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_calendar_reminder_outlook',
			),
			'ty_sms_reminder' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_sms_reminder',
				'description' => 'ty-sms-reminder',
			),
			'ty_sms_reminder_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_sms_reminder_compact',
			),
			'ty_share_gift' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_share_gift',
				'description' => 'ty-share-gift',
			),
			'ty_share_gift_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_share_gift_compact',
			),
			'ty_ticket_date' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_ticket_date',
				'description' => 'ty-ticket-date',
			),
			'ty_date_time_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_date_time_inline',
			),
			'ty_date_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_date_inline',
			),
			'ty_time_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_time_inline',
			),
			'ty_timezone_inline' => array(
				'type' => array( 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_timezone_inline',
			),
			'ty_ticket_webinar' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_ticket_webinar',
				'description' => 'ty-ticket-webinar',
			),
			'ty_ticket_webinar_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_ticket_webinar_inline',
			),
			'ty_ticket_host' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_ticket_host',
				'description' => 'ty-ticket-host',
			),
			'ty_ticket_host_inline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_ticket_host_inline',
			),
			'ty_countdown' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'thankyou',
				'cb' => 'webinarignition_get_ty_countdown',
				'description' => 'ty-countdown',
			),
			// 'ty_countdown_compact' => array(
			// 'type' => array('evergreen', 'live'),
			// 'page' => 'thankyou',
			// 'cb' => 'webinarignition_get_ty_countdown_compact',
			// ),

				// Replay page
				'replay_main_headline' => array(
					'type' => array( 'evergreen', 'live' ),
					'page' => 'replay',
					'cb' => 'webinarignition_get_replay_main_headline',
					'description' => 'replay-main-headline',
				),
			'replay_video' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'replay',
				'cb' => 'webinarignition_get_replay_video',
				'description' => 'replay-video',
			),
			'replay_cta' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'replay',
				'cb' => 'webinarignition_get_replay_video_under_cta',
				'description' => 'replay-cta',
			),
			'replay_info' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'replay',
				'cb' => 'webinarignition_get_replay_info',
				'description' => 'replay-info',
			),
			'replay_giveaway' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'replay',
				'cb' => 'webinarignition_get_replay_giveaway',
				'description' => 'replay-giveaway',
			),

			// Countdown page
			'countdown_headline' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'countdown',
				'cb' => 'webinarignition_get_countdown_headline',
				'description' => 'countdown-headline',
			),
			'countdown_counter' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'countdown',
				'cb' => 'webinarignition_get_countdown_counter',
				'description' => 'countdown-counter',
			),
			'countdown_signup' => array(
				'type' => array( 'live' ),
				'page' => 'countdown',
				'cb' => 'webinarignition_get_countdown_signup',
				'description' => 'countdown-signup',
			),

			// Webinar page
			'webinar_video_cta' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_video_cta_comb',
				'description' => 'webinar-video-cta-comb',
			),
			'webinar_sidebar' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_sidebar',
				'description' => 'sidebar',
			),
			// webinar video and sidebar together
			'webinar_video_cta_sidebar' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_video_cta_sidebar_combine',
				'description' => 'webinar-video-cta-sidebar',
			),
			'webinar_video' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_video_cta',
				'description' => 'webinar-video-cta',
			),
			'webinar_cta' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_video_under_cta',
				'description' => 'webinar-cta',
			),
			'webinar_info' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_info',
				'description' => 'webinar-info',
			),
			'webinar_giveaway' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_giveaway',
				'description' => 'webinar-giveaway',
			),
			'webinar_giveaway_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_giveaway_compact',
			),
			'webinar_qa' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_qa',
				'description' => 'webinar-qa',
			),
			'webinar_qa_compact' => array(
				'type' => array( 'evergreen', 'live' ),
				'page' => 'webinar',
				'cb' => 'webinarignition_get_webinar_qa_compact',
				'description' => 'webinar-qa-compact',
			),
		);
	}

	/**
	 * True when a `[wi_webinar_block]` host should flow inline (global_* and *_inline blocks).
	 *
	 * @param string $block Shortcode block key.
	 * @return bool
	 */
	public static function wi_sc_block_is_inline_host( $block ) {
		$block = sanitize_key( (string) $block );
		if ( '' === $block ) {
			return false;
		}
		if ( strlen( $block ) > 7 && '_inline' === substr( $block, -7 ) ) {
			return true;
		}
		$map = self::webinarignition_get_available_shortcodes();
		if ( ! empty( $map[ $block ]['page'] ) && 'global' === $map[ $block ]['page'] ) {
			return true;
		}
		return false;
	}

	public static function webinarignition_get_available_templates() {
		return array(
			'custom_registration_page' => array(
				'title' => __( 'Select Registration page template', 'webinar-ignition' ),
				'params' => '',
			),
			'custom_thankyou_page' => array(
				'title' => __( 'Select Thank You page template', 'webinar-ignition' ),
				'params' => 'thankyou&lid=[lead_id]',
			),
			'custom_webinar_page' => array(
				'title' => __( 'Select Webinar page template', 'webinar-ignition' ),
				'params' => 'webinar&lid=[lead_id]',
			),
			'custom_replay_page' => array(
				'title' => __( 'Select Webinar Replay page template', 'webinar-ignition' ),
				'params' => 'replay&lid=[lead_id]',
			),
		);
	}

	public static function webinarignition_is_enabled( $webinar_data ) {
		return WebinarignitionPowerups::webinarignition_is_shortcodes_enabled( $webinar_data );
	}

	public static function init() {
		add_filter( 'rest_pre_dispatch', array( 'WebinarignitionPowerupsShortcodes', 'maybe_limit_rest_page_collection_fields' ), 5, 3 );
		add_filter( 'rest_pre_dispatch', array( 'WebinarignitionPowerupsShortcodes', 'maybe_serve_cached_rest_page_collection' ), 6, 3 );
		add_filter( 'rest_post_dispatch', array( 'WebinarignitionPowerupsShortcodes', 'maybe_cache_rest_page_collection' ), 10, 3 );
		add_filter( 'the_content', array( 'WebinarignitionPowerupsShortcodes', 'maybe_skip_rest_collection_content' ), 0 );
		add_filter( 'pre_do_shortcode_tag', array( 'WebinarignitionPowerupsShortcodes', 'maybe_skip_rest_collection_shortcode' ), 5, 4 );
		add_shortcode( 'wi_webinar_block', array( 'WebinarignitionPowerupsShortcodes', 'webinarignition_shortcode' ) );
		add_shortcode( 'webinarignition_footer', array( 'WebinarignitionPowerupsShortcodes', 'webinar_ignition_footer_sc' ) );
		add_filter( 'widget_text', 'do_shortcode' );
	}

	public static function maybe_skip_rest_collection_shortcode( $return, $tag, $attr, $m ) {
		unset( $attr, $m );
		if ( false !== $return ) {
			return $return;
		}
		if ( ! self::is_rest_page_collection_preview() ) {
			return $return;
		}
		if ( 'wi_webinar_block' === $tag || 'wi_grid' === $tag || 'webinarignition_footer' === $tag || 0 === strpos( (string) $tag, 'webinarignition_ty_' ) || 'wi_ai_generator' === $tag ) {
			return '';
		}
		return $return;
	}

	public static function maybe_skip_rest_collection_content( $content ) {
		if ( ! self::is_rest_page_collection_preview() ) {
			return $content;
		}
		return '';
	}

	public static function maybe_limit_rest_page_collection_fields( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! self::is_editor_rest_page_collection_request( $request ) || $request->get_param( '_fields' ) ) {
			return $result;
		}
		$request->set_param( '_fields', 'id,title,parent,slug,status,type,link' );
		return $result;
	}

	public static function maybe_serve_cached_rest_page_collection( $result, $server, $request ) {
		unset( $server );
		if ( null !== $result || ! self::is_editor_rest_page_collection_request( $request ) ) {
			return $result;
		}
		$cached = get_transient( self::rest_page_collection_cache_key( $request ) );
		if ( ! is_array( $cached ) || ! isset( $cached['data'], $cached['status'], $cached['headers'] ) ) {
			return self::build_editor_rest_page_collection_response( $request );
		}
		$response = new WP_REST_Response( $cached['data'], (int) $cached['status'], (array) $cached['headers'] );
		$response->header( 'X-WI-Editor-Collection-Cache', 'hit' );
		return $response;
	}

	public static function maybe_cache_rest_page_collection( $response, $server, $request ) {
		unset( $server );
		if ( ! self::is_editor_rest_page_collection_request( $request ) || ! $response instanceof WP_REST_Response || $response->is_error() ) {
			return $response;
		}
		$data = $response->get_data();
		set_transient(
			self::rest_page_collection_cache_key( $request ),
			array(
				'data'    => $data,
				'status'  => $response->get_status(),
				'headers' => $response->get_headers(),
			),
			30
		);
		return $response;
	}

	private static function is_rest_page_collection_preview() {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'GET' !== $method ) {
			return false;
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		if ( false === strpos( $request_uri, '/wp-json/wp/v2/pages' ) && false === strpos( $request_uri, 'rest_route=/wp/v2/pages' ) ) {
			return false;
		}
		if ( false === strpos( $request_uri, '_locale=user' ) ) {
			return false;
		}
		return ! (bool) preg_match( '#/wp/v2/pages/\d+#', $request_uri );
	}

	private static function is_editor_rest_page_collection_request( $request ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return false;
		}
		return 'GET' === $request->get_method()
			&& '/wp/v2/pages' === $request->get_route()
			&& 'user' === (string) $request->get_param( '_locale' );
	}

	private static function rest_page_collection_cache_key( WP_REST_Request $request ) {
		$params = $request->get_query_params();
		ksort( $params );
		return 'wi_rest_pages_editor_' . md5( wp_json_encode( $params ) );
	}

	private static function build_editor_rest_page_collection_response( WP_REST_Request $request ) {
		global $wpdb;
		$per_page = max( 1, min( 100, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$parent   = $request->get_param( 'parent' );
		if ( is_array( $parent ) ) {
			$parent = reset( $parent );
		}
		$parent = null === $parent || '' === $parent ? 0 : (int) $parent;
		$posts = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'post_parent'      => $parent,
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'posts_per_page'   => $per_page,
				'paged'            => $page,
				'suppress_filters' => true,
			)
		);
		$data = array();
		foreach ( $posts as $post ) {
			$data[] = array(
				'id'     => (int) $post->ID,
				'slug'   => (string) $post->post_name,
				'status' => (string) $post->post_status,
				'type'   => 'page',
				'link'   => get_permalink( $post ),
				'title'  => array( 'rendered' => get_the_title( $post ) ),
				'parent' => (int) $post->post_parent,
			);
		}
		$statuses = array( 'publish', 'future', 'draft', 'pending', 'private' );
		$placeholders = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = 'page' AND post_parent = %d AND post_status IN ($placeholders)", array_merge( array( $parent ), $statuses ) ) );
		$total_pages = max( 1, (int) ceil( $total / $per_page ) );
		$response = new WP_REST_Response( $data, 200 );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) $total_pages );
		$response->header( 'X-WI-Editor-Collection-Direct', '1' );
		set_transient(
			self::rest_page_collection_cache_key( $request ),
			array(
				'data'    => $data,
				'status'  => 200,
				'headers' => $response->get_headers(),
			),
			30
		);
		return $response;
	}

	public static function webinarignition_show_shortcode_description( $block, $webinar_data, $display = true, $two_col = false ) {
		if ( ! self::webinarignition_is_enabled( $webinar_data ) ) {
			$html = '';
		} else {
			$renamed_shortcodes = self::webinarignition_get_renamed_shortcodes();

			if ( ! empty( $renamed_shortcodes[ $block ] ) ) {
				$block = $renamed_shortcodes[ $block ];
			}

			$template_array = self::webinarignition_get_available_shortcodes();

			$webinar_type = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
			$html = '';

			if (
				empty( $template_array[ $block ] ) ||
				! in_array( $webinar_type, $template_array[ $block ]['type'], true ) ||
				empty( $template_array[ $block ]['description'] )
			) {
				$html = '';
			} elseif ( $two_col ) {
					ob_start();
					webinarignition_display_two_col_info(
						__( 'Available shortcode', 'webinar-ignition' ),
						'',
						self::webinarignition_get_shortcode_description( $template_array[ $block ]['description'], $webinar_data )
					);
					$html = ob_get_clean();
			} else {
				$html = wpautop( self::webinarignition_get_shortcode_description( $template_array[ $block ]['description'], $webinar_data ) );
			}
		}//end if

		if ( ! $display ) {
			return $html;
		}
		echo wp_kses_post( $html );
	}

	public static function webinarignition_get_shortcode_description( $path, $webinar_data ) {//phpcs:ignore

		if ( ! file_exists( WEBINARIGNITION_PATH . "UI/shortcodes_descriptions/{$path}.php" ) ) {
			return '';
		}

		global $webinarignition_shortcodes_is_list;
		$is_list = $webinarignition_shortcodes_is_list;

		ob_start();
		include WEBINARIGNITION_PATH . "UI/shortcodes_descriptions/{$path}.php";
		return ob_get_clean();
	}

	public static function webinar_ignition_footer_sc() {
		$webinarignition_footer_text = get_option( 'webinarignition_footer_text', '' );
		if ( ! is_string( $webinarignition_footer_text ) || '' === trim( wp_strip_all_tags( $webinarignition_footer_text ) ) ) {
			$webinarignition_footer_text = '{site_title} | © ' . __( 'Copyright', 'webinar-ignition' ) . ' {year} ' . __( 'All rights reserved.', 'webinar-ignition' ) . ' {imprint} - {privacy_policy} {site_description}';
		}
		$footer_copy            = str_replace( '{site_title}', get_bloginfo( 'name' ), $webinarignition_footer_text );
		$footer_copy            = str_replace( '{year}', gmdate( 'Y' ), $footer_copy );
		$footer_copy            = str_replace( '{site_description}', get_bloginfo( 'description' ), $footer_copy );
		$legal_links            = wi_get_legal_footer_links();
		$footer_copy            = str_replace( '{privacy_policy}', $legal_links['privacy_policy'], $footer_copy );
		$footer_copy            = str_replace( '{imprint}', $legal_links['imprint'], $footer_copy );
		if ( function_exists( 'wi_force_footer_links_new_tab' ) ) {
			$footer_copy = wi_force_footer_links_new_tab( $footer_copy );
		}

		// #A1101 — Optional branding line shares the same readable colour as legal copy (one footer block).
		$branding_html = '';
		if ( get_option( 'webinarignition_show_footer_branding' ) ) {
			$branding_copy = get_option( 'webinarignition_branding_copy', '' );
			if ( class_exists( 'Webinar_Ignition_Helper' ) ) {
				$branding_copy = Webinar_Ignition_Helper::webinarignition_translated_branding_copy( $branding_copy );
			}
			if ( ! is_string( $branding_copy ) || '' === trim( $branding_copy ) ) {
				$branding_copy = __( 'Webinar powered by WebinarIgnition', 'webinar-ignition' );
			}
			$affiliate = get_option( 'webinarignition_affiliate_link', 'https://webinarignition.com/' );
			$affiliate = is_string( $affiliate ) && '' !== $affiliate ? $affiliate : 'https://webinarignition.com/';
			$branding_html = '<span class="wi-footer-branding" style="text-transform:capitalize;"> <span aria-hidden="true">&middot;</span> <a href="' . esc_url( $affiliate ) . '" target="_blank" rel="noopener noreferrer"><b>' . esc_html( $branding_copy ) . '</b></a></span>';
			if ( function_exists( 'wi_force_footer_links_new_tab' ) ) {
				$branding_html = wi_force_footer_links_new_tab( $branding_html );
			}
		}

		$fg = get_option( 'webinarignition_footer_text_color', '#3f3f3f' );
		if ( function_exists( 'wi_resolve_footer_text_color_for_current_page' ) ) {
			$fg = wi_resolve_footer_text_color_for_current_page( is_string( $fg ) ? $fg : '#3f3f3f' );
		}
		$style = is_string( $fg ) && '' !== $fg ? ' style="color:' . esc_attr( $fg ) . ';"' : '';

		// Inline styles once per request so the shortcode looks identical on every context (FSE theme, classic theme, sidebar widget, any template),
		// independent of the WordPress footer or whether webinar-modern.css is enqueued. Class-only selectors → no body class required.
		$inline_css = '';
		static $did_inline_css = false;
		if ( ! $did_inline_css ) {
			$did_inline_css = true;
			$inline_css     = '<style id="wi-webinarignition-footer-sc-inline">'
				. '.wi-webinarignition-footer.wi-registration-global-footer{'
				. 'display:block;text-align:center;'
				. 'font-size:clamp(12px,2.2vw,15px);line-height:1.5;'
				. 'padding:1rem 1.25rem 2rem;'
				. 'box-sizing:border-box;'
				. 'width:100%;max-width:100%;'
				. 'margin-left:auto;margin-right:auto;'
				. 'white-space:normal;overflow-wrap:anywhere;word-break:normal;'
				. 'overflow-x:visible}'
				// alignfull: break out of constrained content width (FSE / classic with alignfull support), fallback stays 100% where not supported.
				. '.wi-webinarignition-footer.wi-registration-global-footer.alignfull{'
				. 'width:100vw;max-width:100vw;'
				. 'position:relative;left:50%;right:auto;'
				. 'margin-left:-50vw;margin-right:-50vw}'
				// Narrow viewports: never force 100vw breakout (mobile Safari + some themes add scrollbars → horizontal scroll).
				. '@media (max-width:781px){'
				. '.wi-webinarignition-footer.wi-registration-global-footer.alignfull{'
				. 'width:100%;max-width:100%;position:static;left:auto;right:auto;margin-left:auto;margin-right:auto}'
				. '}'
				// #A1101 — Quiet links: inherit colour, no default underline (Krug / conversion); underline on hover/focus only.
				. '.wi-webinarignition-footer.wi-registration-global-footer a{color:inherit!important;text-decoration:none!important;text-underline-offset:.12em}'
				. '.wi-webinarignition-footer.wi-registration-global-footer a:hover,'
				. '.wi-webinarignition-footer.wi-registration-global-footer a:focus-visible{text-decoration:underline!important}'
				. '.wi-webinarignition-footer.wi-registration-global-footer .wi-footer-branding{margin-top:8px;text-transform:capitalize}'
				. '</style>';
		}

		return $inline_css . '<div class="wi-webinarignition-footer wi-registration-global-footer alignfull"' . $style . '><div style="display:flex !important;flex-wrap:nowrap;align-items:baseline;justify-content:center;gap:.45em;white-space:nowrap;overflow-x:auto;">' . wp_kses_post( $footer_copy ) . $branding_html . '</div></div>';
	}

	public static function webinarignition_sidebar_cta_static() {
		$Sidebar_settings = get_option( 'sidebar_cta', '' );
		return $Sidebar_settings;
	}

	public static function webinarignition_shortcode( $atts = array() ) {
		global $webinarignition_shortcodes_options;
		global $webinarignition_shortcode_page;
		global $webinarignition_shortcode_scripts;
		global $webinarignition_shortcode_params;

		if ( ! is_array( $atts ) ) {
			$atts = array();
		}
		$_wi_sc_block_early = isset( $atts['block'] ) ? (string) $atts['block'] : '';
		$_wi_sc_id_early    = isset( $atts['id'] ) ? (string) $atts['id'] : '';
		if ( function_exists( 'webinarignition_is_gutenberg_editor_preview_request' ) && webinarignition_is_gutenberg_editor_preview_request() ) {
			return function_exists( 'webinarignition_builder_shortcode_placeholder_html' )
				? webinarignition_builder_shortcode_placeholder_html( 'wi_webinar_block', $_wi_sc_id_early, $_wi_sc_block_early )
				: '';
		}

		try {

		if ( empty( $webinarignition_shortcodes_options ) ) {
			$webinarignition_shortcodes_options = array();
		}

		if ( empty( $webinarignition_shortcode_params ) ) {
			$webinarignition_shortcode_params = array();
		}

		$params = array(
			'id'               => '',
			'allowed_ids'      => '',
			'block'            => '',
			'readonly'         => 'false',
			'custom_video_url' => '',
			'border'           => 'false',
			'background_color' => 'default',
        	'contrast_color' => 'default',
			'layout'           => '',
		);

		$params = shortcode_atts( $params, $atts );

		// Block editor / docs often use content_color; internal pipeline uses contrast_color.
		if ( ! empty( $atts['content_color'] ) && is_string( $atts['content_color'] ) ) {
			$cc = trim( $atts['content_color'] );
			$co = isset( $params['contrast_color'] ) ? strtolower( trim( (string) $params['contrast_color'] ) ) : 'default';
			if ( '' !== $cc && ( '' === $co || 'default' === $co ) ) {
				$params['contrast_color'] = $cc;
			}
		}

		/**
		 * @var int    $id
		 * @var string $block
		 */
		extract( $params ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

		$webinarignition_shortcode_params[ $id ] = $params;

		$renamed_shortcodes = self::webinarignition_get_renamed_shortcodes();

		if ( ! empty( $renamed_shortcodes[ $block ] ) ) {
			$block = $renamed_shortcodes[ $block ];
		}

		$available_shortcodes = self::webinarignition_get_available_shortcodes();

		if ( empty( $block ) || empty( $available_shortcodes[ $block ] ) ) {
			return '';
		}

		$shortcode_settings = $available_shortcodes[ $block ];
		if(isset($params['id'])){
			$id                 = $params['id'];
		}else{
			$id                 = get_query_var( 'webinar_id' );
		}
		if ( empty( $id ) ) {
			$id = isset($atts['id']) ? $atts['id'] : '';
		}

		if ( function_exists( 'wi_sc_is_invalid_campaign_id_attr' ) && wi_sc_is_invalid_campaign_id_attr( $id ) ) {
			$_resolved_cid = function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ? wi_sc_resolve_campaign_id_from_page( 0 ) : 0;
			if ( $_resolved_cid > 0 ) {
				$id = (string) $_resolved_cid;
				$params['id'] = $id;
			}
		}

		if ( ! empty( $id ) ) {
			if ( ! empty( $allowed_ids ) ) {
				$allowed            = false;
				$allowed_ids_array  = explode( ',', $allowed_ids );

				foreach ( $allowed_ids_array as $allowed_id ) {
					if ( (int) $allowed_id === (int) $id ) {
						$allowed = true;
					}
				}

				if ( ! $allowed ) {
					return '';
				}
			}
		}

		if ( empty( $id ) ) {
			return '';
		}

		// [wi_webinar_block] is GB-only for HC campaigns — unless the admin has explicitly saved this page
		// as gb_sc_custom (_wi_page_mode=gb_sc_custom). In that case the admin chose a custom shortcode
		// layout for an HC campaign (e.g. Elementor page embedding [wi_webinar_block reg_optin_section])
		// and the shortcode must render so the opt-in form and ty-redirect hidden field are present.
		if ( function_exists( 'wi_is_hc' ) && wi_is_hc( (int) $id ) ) {
			$_sc_post_id = 0;
			if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'resolve_frontend_context_post_id' ) ) ) {
				$_sc_post_id = (int) WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
			}
			if ( $_sc_post_id <= 0 && is_singular() ) {
				$_sc_post_id = (int) get_the_ID();
			}
			if ( $_sc_post_id <= 0 ) {
				$_sc_post_id = (int) get_queried_object_id();
			}
			if ( ! function_exists( 'wi_should_allow_hc_webinar_block_shortcode' ) || ! wi_should_allow_hc_webinar_block_shortcode( $_sc_post_id ) ) {
				return '';
			}
		}

		if ( empty( $webinarignition_shortcodes_options[ $id ] ) ) {
			$results = WebinarignitionManager::webinarignition_get_webinar_data( $id );

			if ( empty( $results ) ) {
				return '';
			}

			$webinar_type = webinarignition_is_auto( $results ) ? 'evergreen' : 'live';

			if ( ! in_array( $webinar_type, $shortcode_settings['type'], true ) ) {
				return '';
			}

			$webinarignition_shortcodes_options[ $id ] = $results;
		} else {
			$results      = $webinarignition_shortcodes_options[ $id ];
			$webinar_type = webinarignition_is_auto( $results ) ? 'evergreen' : 'live';

			if ( ! in_array( $webinar_type, $shortcode_settings['type'], true ) ) {
				return '';
			}
		}

		if ( ! self::webinarignition_is_enabled( $results ) && 'evergreen' === $webinar_type ) {
			return '';
		}

		if ( empty( $webinarignition_shortcode_page ) ) {
			$webinarignition_shortcode_page = $shortcode_settings['page'];
		}

		// Enqueue once per shortcode *page* (thankyou | registration | webinar). A single global flag
		// skipped footer registration assets when the body already ran a thank-you SC (TY + footer reg).
		if ( false === strpos( $block, 'global' ) ) {
			$_wi_sc_scripts_page = $shortcode_settings['page'];
			if ( ! is_array( $webinarignition_shortcode_scripts ) ) {
				$webinarignition_shortcode_scripts = array();
			}
			if ( empty( $webinarignition_shortcode_scripts[ $_wi_sc_scripts_page ] ) ) {
				$webinarignition_shortcode_scripts[ $_wi_sc_scripts_page ] = true;
				self::webinarignition_enqueue_scripts( $id, $block );
			} elseif ( 'registration' === $_wi_sc_scripts_page ) {
				// First shortcode enqueues assets once; additional registration blocks still need their own
				// window.wiRegistrationCampaigns[id] payload (see registration-page.js applyRegistrationCampaign).
				self::webinarignition_append_registration_campaign_map_only( $results );
			}
		}
		// Canonical join URLs use lp/webinar-modern.php via wi_try_standalone_modern_room_funnel_for_post (template_redirect).
		// Never embed HCR shortcode shell on registration pages for ?live&webinar&lid.

		$html_ = (string) self::html( $id, $block );
		$buffer = preg_replace('/<!--(?!\[if).*?-->/', '', $html_);
		$buffer = preg_replace('/>\s+</', '><', $buffer);
		$buffer = preg_replace('/\s{2,}/', ' ', $buffer);

		// #zweispaltig (Tobias 2026-11-08): layout="two-col" puts the webinar media beside the form
		// instead of above it — one block, one attribute, no page builder and no second plugin.
		// The media is the campaign's own video area (the same renderer the reg_video_area block
		// uses), so there is one video and no copy of it.
		//
		// Two guards, both measured (Opus counter-check 2026-11-08): without a video the video
		// block still prints a 103-byte placeholder (`wi-cta-empty`, display:none), and an empty
		// track beside the form squeezed it to half the width on a page that had no video at all.
		// And every legacy template already renders reg_video_area as its own block, so wrapping
		// there printed the same video twice. Two columns only when a real player exists and the
		// page does not already place the video itself; every other case stays exactly as before.
		$_wi_sc_layout  = isset( $params['layout'] ) ? strtolower( trim( (string) $params['layout'] ) ) : '';
		$_wi_sc_two_col = false;
		if ( 'two-col' === $_wi_sc_layout && 'reg_optin_section' === $block ) {
			$_wi_sc_media  = (string) self::html( $id, 'reg_video_area' );
			$_wi_sc_player = ( false === strpos( $_wi_sc_media, 'wi-cta-empty' ) )
				&& (bool) preg_match( '/<(video|iframe)\b/i', $_wi_sc_media );

			$_wi_sc_page_content = '';
			$_wi_sc_page         = function_exists( 'get_post' ) ? get_post() : null;
			if ( is_object( $_wi_sc_page ) && ! empty( $_wi_sc_page->post_content ) ) {
				$_wi_sc_page_content = (string) $_wi_sc_page->post_content;
			}
			$_wi_sc_video_elsewhere = ( '' !== $_wi_sc_page_content )
				&& (bool) preg_match( '/\[wi_webinar_block\b[^\]]*\bblock\s*=\s*(["\']?)reg_video_area\1[^\]]*\]/i', $_wi_sc_page_content );

			if ( $_wi_sc_player && ! $_wi_sc_video_elsewhere ) {
				$buffer = '<div class="wi-sc-two-col">'
					. '<div class="wi-sc-two-col__media" data-wi-two-col="media">' . $_wi_sc_media . '</div>'
					. '<div class="wi-sc-two-col__form" data-wi-two-col="form">' . $buffer . '</div>'
					. '</div>';
				$_wi_sc_two_col = true;
			}
		}

		// SC Custom mode: wrap output for scoped CSS and inject admin hint for unlinked pages.
		$_sc_page_id = 0;
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'resolve_frontend_context_post_id' ) ) ) {
			$_sc_page_id = (int) WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
		}
		if ( $_sc_page_id <= 0 && is_singular() ) {
			$_sc_page_id = (int) get_the_ID();
		}
		// Oxygen frontend Shortcode elements often run with get_the_ID() === 0 (outside the loop).
		if ( $_sc_page_id <= 0 ) {
			$_sc_page_id = (int) get_queried_object_id();
		}
		if ( function_exists( 'wi_resolve_page_id_for_wi_page_mode_meta' ) ) {
			$_sc_page_id = wi_resolve_page_id_for_wi_page_mode_meta( $_sc_page_id );
		}
		$_sc_wrap = $_sc_page_id > 0
			&& class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_should_use_minimal_sc_form_assets' ) )
			&& WebinarIgnition_Theme_Manager::post_should_use_minimal_sc_form_assets( $_sc_page_id );
		if ( $_sc_wrap && ! self::wi_sc_block_is_inline_host( $block ) ) {
			if ( class_exists( 'WebinarIgnition_Theme_Manager' )
				&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'mark_gb_sc_custom_needs_footer_compact' ) ) ) {
				WebinarIgnition_Theme_Manager::mark_gb_sc_custom_needs_footer_compact();
			}
			$_wi_sc_wrap_class = 'wi-sc-form-wrap';
			$_wi_bg_attr       = isset( $params['background_color'] ) ? strtolower( trim( (string) $params['background_color'] ) ) : '';
			if ( in_array( $_wi_bg_attr, array( 'transparent', 'inherit' ), true ) ) {
				$_wi_sc_wrap_class .= ' wi-sc-form-wrap--bg-transparent';
			} else {
				// #wi_sc_colors (Tobias 2026-11-08): a painted surface decides how native controls
				// draw (a light surface on a dark page needs light checkboxes). Inline color-scheme
				// never reaches the page — wp_kses strips it — so the wrap carries a class and the
				// stylesheet answers.
				$_wi_bg_rgb = function_exists( 'wi_sc_paint_rgb' ) ? wi_sc_paint_rgb( $_wi_bg_attr ) : null;
				if ( $_wi_bg_rgb && function_exists( 'wi_sc_paint_luminance' ) ) {
					$_wi_sc_wrap_class .= ( wi_sc_paint_luminance( $_wi_bg_rgb ) >= 0.5 )
						? ' wi-sc-form-wrap--surface-light'
						: ' wi-sc-form-wrap--surface-dark';
				}
			}
			/* Flat wrap: no WI card padding/margin/surface — the host (Thrive column, Elementor section,
			 * or Thrive Lightbox "WordPress Content" block) owns spacing via Layout & Position. Without
			 * --flat, WI's clamp padding fights the lightbox editor's margin diagram (e.g. 20px top/bottom). */
			$_wi_sc_pt = get_post_type( (int) $_sc_page_id );
			if ( 'gb_sc_custom' === get_post_meta( (int) $_sc_page_id, '_wi_page_mode', true )
				|| in_array( $_wi_sc_pt, array( 'tcb_lightbox', 'tcb_symbol' ), true ) ) {
				$_wi_sc_wrap_class .= ' wi-sc-form-wrap--flat';
			}
			// SC-Custom card rail: ~560px readable column for registration stacks only (not TY/replay/webinar).
			if ( isset( $shortcode_settings['page'] ) && 'registration' === $shortcode_settings['page']
				&& false === strpos( $_wi_sc_wrap_class, 'wi-sc-form-wrap--flat' ) ) {
				$_wi_sc_wrap_class .= ' wi-sc-form-wrap--reg-rail';
				// #zweispaltig: the rail is a single readable column; two columns need the width.
				if ( $_wi_sc_two_col ) {
					$_wi_sc_wrap_class .= ' wi-sc-form-wrap--two-col';
				}
			}
			$buffer = '<div class="' . esc_attr( $_wi_sc_wrap_class ) . '">' . $buffer . '</div>';
		}

		// Admin hint: show for reg_* / ty_* when page is not yet linked to that campaign.
		// Do NOT skip on a per-request "already shown" flag: Oxygen (and some builders) run
		// do_shortcode twice and keep the second output. A first-pass-only flag made the final
		// HTML drop the Link box even for logged-in admins (#A1026).
		$_sc_block_page = $shortcode_settings['page'] ?? '';
		$_show_sc_link_hint = function_exists( 'wi_sc_block_triggers_link_campaign_hint' ) && wi_sc_block_triggers_link_campaign_hint( $block );
		// Oxygen/Breakdance may render shortcodes when is_singular() is still false; $_sc_page_id
		// must already be resolved (queried object / Theme_Manager) so the admin link box can show.
		if ( $_show_sc_link_hint && ! is_admin() && current_user_can( 'edit_posts' )
			&& ( is_singular() || (int) $_sc_page_id > 0 ) ) {
			$_hint_html = self::wi_sc_admin_hint_html( (int) $id, $results, $_sc_block_page, (int) $_sc_page_id );
			if ( $_hint_html ) {
				$buffer = $_hint_html . $buffer;
			}
		}

		return $buffer;

		} catch ( \Throwable $e ) {
			$_pid = '';
			$_pblock = '';
			if ( is_array( $atts ) ) {
				if ( isset( $atts['id'] ) ) {
					$_pid = (string) $atts['id'];
				}
				if ( isset( $atts['block'] ) ) {
					$_pblock = (string) $atts['block'];
				}
			}
			if ( function_exists( 'webinarignition_is_gutenberg_editor_preview_request' ) && webinarignition_is_gutenberg_editor_preview_request() ) {
				return function_exists( 'webinarignition_builder_shortcode_placeholder_html' )
					? webinarignition_builder_shortcode_placeholder_html( 'wi_webinar_block', $_pid, $_pblock )
					: '';
			}
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'error_log' ) ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'WI [wi_webinar_block]: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() );
			}
			return '';
		}
	}

	/**
	 * Build the admin-facing hint box shown when an SC page is not yet linked to the campaign.
	 * Returns empty string if the page is already properly linked.
	 *
	 * @param int|string $campaign_id Campaign / webinar ID.
	 * @param object     $webinar_data Campaign data object.
	 * @param string     $page_type   'registration' | 'thankyou'.
	 * @param int        $page_id     Current WP page ID (0 when not singular).
	 * @return string HTML or empty string.
	 */
	/**
	 * True when the shortcode runs in a context where linking this page ID is meaningful (post body,
	 * widgets, or third-party builder main canvas — not arbitrary template fragments).
	 *
	 * @param int $page_id Current singular page ID.
	 * @return bool
	 */
	private static function wi_sc_admin_hint_runs_in_linkable_context( $page_id ) {
		$page_id = (int) $page_id;
		if ( $page_id < 1 ) {
			return false;
		}
		if ( doing_filter( 'widget_text_content' )
			|| doing_filter( 'widget_block_content' )
			|| doing_filter( 'dynamic_sidebar' ) ) {
			return false;
		}
		if ( doing_filter( 'the_content' ) ) {
			return true;
		}
		if ( ! in_array( (string) get_post_type( $page_id ), array( 'page', 'wi_webinar' ), true ) ) {
			return false;
		}
		$queried = (int) get_queried_object_id();
		// Match the singular page being viewed (normal WP + most builders).
		if ( $queried > 0 && $queried === $page_id ) {
			return true;
		}
		// Oxygen/Breakdance Shortcode elements often run with get_queried_object_id() still 0
		// while the shortcode page id was resolved from the builder/document context.
		if ( $queried < 1
			&& function_exists( 'webinarignition_post_built_with_layout_builder' )
			&& webinarignition_post_built_with_layout_builder( $page_id ) ) {
			return true;
		}
		return false;
	}

	/**
	 * What is still open on a registration page that already belongs to this campaign.
	 *
	 * 'draft'       — the page is not public, so visitors are sent to the default page instead
	 *                 (wi_registration_page_offline_redirect(), inc/wi-participant-urls.php).
	 * 'not_default' — public, but a different page is the campaign's fallback.
	 * ''            — nothing left to say; the box stays away.
	 *
	 * @param int    $campaign_id  Campaign / webinar ID.
	 * @param object $webinar_data Campaign data object.
	 * @param int    $page_id      Current WP page ID.
	 * @return string
	 */
	private static function wi_sc_admin_hint_linked_state( $campaign_id, $webinar_data, $page_id ) {
		if ( ! in_array( (string) get_post_status( $page_id ), array( 'publish', 'future' ), true ) ) {
			return 'draft';
		}
		if ( ! function_exists( 'wi_admin_resolve_default_registration_page_id' ) ) {
			return '';
		}
		$default_id = (int) wi_admin_resolve_default_registration_page_id( (int) $campaign_id, $webinar_data );
		if ( $default_id < 1 || $default_id === (int) $page_id ) {
			return '';
		}
		return 'not_default';
	}

	private static function wi_sc_admin_hint_html( $campaign_id, $webinar_data, $page_type, $page_id ) {
		if ( $page_id <= 0 ) {
			return '';
		}

		$campaign_id = (int) $campaign_id;

		// Shortcodes in global areas (footer, sidebar, FSE template parts) still run in the main
		// query loop: get_the_ID() is the viewed post/page, not the TY/reg surface. Never show the
		// "link to campaign" hint for arbitrary singular types (blog posts, products, etc.).
		$_ptype = get_post_type( $page_id );
		if ( ! in_array( $_ptype, array( 'page', 'wi_webinar' ), true ) ) {
			return '';
		}

		// Footer/sidebar widgets and FSE template parts render outside `the_content`. In those
		// contexts get_the_ID() is still the main queried page (e.g. /2025-11-14/) so the hint
		// would wrongly claim that page needs linking. Only evaluate when the shortcode runs from
		// the singular object's post body (classic + block editor content).
		if ( ! self::wi_sc_admin_hint_runs_in_linkable_context( $page_id ) ) {
			return '';
		}

		if ( 'thankyou' === $page_type ) {
			if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id ) ) {
				return '';
			}
			if ( function_exists( 'wi_is_gb' ) && ! wi_is_gb( $campaign_id ) ) {
				return '';
			}
		}

		// Check if this page is already linked.
		$is_linked = false;
		if ( 'registration' === $page_type ) {
			$linked = isset( $webinar_data->custom_registration_page )
				? array_map( 'intval', (array) $webinar_data->custom_registration_page )
				: array();
			$is_linked = in_array( $page_id, $linked, true );
			// The dashboard panel collects a campaign's registration pages from three sources:
			// WI numbered templates, this selection, and the page meta webinarignitionx_webinar_id
			// (wi_get_campaign_registration_page_posts(), inc/wi-admin-zero-tech.php). Asking only
			// the selection told a host "not yet connected" about a page his own dashboard was
			// listing for that very campaign. One source for both screens.
			if ( ! $is_linked && function_exists( 'wi_get_campaign_registration_page_posts' ) ) {
				foreach ( wi_get_campaign_registration_page_posts( $campaign_id ) as $wi_linked_post ) {
					if ( $wi_linked_post instanceof WP_Post && (int) $wi_linked_post->ID === $page_id ) {
						$is_linked = true;
						break;
					}
				}
			}
		} elseif ( 'thankyou' === $page_type ) {
			if ( function_exists( 'wi_post_is_linked_thankyou_for_campaign' ) ) {
				$is_linked = wi_post_is_linked_thankyou_for_campaign( $page_id, $webinar_data );
			}
		}

		// Connected is not the same as finished. Two cases are still worth a word, and the box
		// disappears for the third — a page that is connected, public and the default has nothing
		// left to fix, so saying anything there would be noise.
		$linked_state = '';
		if ( $is_linked ) {
			if ( 'registration' !== $page_type ) {
				return '';
			}
			$linked_state = self::wi_sc_admin_hint_linked_state( $campaign_id, $webinar_data, $page_id );
			if ( '' === $linked_state ) {
				return '';
			}
		}

		if ( 'thankyou' === $page_type ) {
			if ( ! function_exists( 'wi_custom_thankyou_page_has_working_ty_countdown_shortcode' )
				|| ! wi_custom_thankyou_page_has_working_ty_countdown_shortcode( $page_id, $campaign_id, $webinar_data ) ) {
				return '';
			}
		}

		// Format: "Webinar #X (Title)" — use webinarURLName2 (the user-facing webinar name from Tab1).
		$webinar_name = '';
		foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $_nf ) {
			if ( isset( $webinar_data->$_nf ) && '' !== (string) $webinar_data->$_nf ) {
				$webinar_name = (string) $webinar_data->$_nf;
				break;
			}
		}
		$webinar_title_display = 'Webinar #' . $campaign_id . ( '' !== $webinar_name ? ' (' . $webinar_name . ')' : '' );
		$type_label            = 'registration' === $page_type
			? esc_html__( 'Registration', 'webinar-ignition' )
			: esc_html__( 'Thank You', 'webinar-ignition' );

		$nonce       = wp_create_nonce( 'wi_sc_link_page' );
		$ajax_url    = esc_url( admin_url( 'admin-ajax.php' ) );
		$campaign_url = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $campaign_id );
		$page_id_esc = esc_attr( $page_id );
		$cid_esc     = esc_attr( $campaign_id );
		$pt_esc      = esc_attr( $page_type );
		$page_status = get_post_status( $page_id );
		$publish_first = ! in_array( (string) $page_status, array( 'publish', 'future' ), true );
		$publish_first_esc = $publish_first ? '1' : '0';

		// IDs: page-level anchor (always wi-sc-hint-{page_id}) + campaign-level anchor for deep-links from wp-admin.
		// Inline styles + one-shot CSS: page builders (e.g. Thrive) often force light paragraph colours on coloured sections — keep this notice readable.
		$hint  = '<div class="wi-sc-admin-hint" id="wi-sc-hint-' . $page_id_esc . '" style="'
			. 'box-sizing:border-box;'
			. 'position:relative;'
			. 'z-index:var(--wi-z-notice,99900);'
			. 'padding:12px 16px;'
			. 'margin:0 52px 1em 0;'
			. 'background:#f0f6fc;'
			. 'border:1px solid #b6d4fe;'
			. 'border-left:4px solid #0d6efd;'
			. 'border-radius:4px;'
			. 'font-size:14px;'
			. 'line-height:1.55;'
			. 'color:#1e3a5f;'
			. 'scroll-margin-top:32px;'
			. '">';
		$hint .= '<a id="wi-sc-anchor-' . $cid_esc . '" style="display:block;height:0;visibility:hidden;" aria-hidden="true"></a>';
		$wi_hint_title = esc_html__( 'WebinarIgnition: Link this page to your webinar', 'webinar-ignition' );
		if ( 'draft' === $linked_state ) {
			$wi_hint_title = esc_html_x( 'WebinarIgnition: This page is not public', 'admin_ui', 'webinar-ignition' );
		} elseif ( 'not_default' === $linked_state ) {
			$wi_hint_title = esc_html_x( 'WebinarIgnition: This is not the default registration page', 'admin_ui', 'webinar-ignition' );
		}
		$hint .= '<strong style="display:block;color:#1e3a5f;font-size:15px;">' . $wi_hint_title . '</strong>';
		if ( 'draft' === $linked_state ) {
			/* translators: 1: campaign label e.g. "Webinar #2 (Name)" */
			$hint .= '<p style="margin:8px 0 10px;color:#1e3a5f;">' . sprintf(
				/* translators: %1$s: webinar name */
				esc_html_x( 'This page belongs to %1$s, but it is a draft. Visitors who open its link are sent to your default registration page instead. Publish it when the content is ready.', 'admin_ui', 'webinar-ignition' ),
				esc_html( $webinar_title_display )
			) . '</p>';
		} elseif ( 'not_default' === $linked_state ) {
			/* translators: 1: campaign label e.g. "Webinar #2 (Name)" */
			$hint .= '<p style="margin:8px 0 10px;color:#1e3a5f;">' . sprintf(
				/* translators: %1$s: webinar name */
				esc_html_x( 'This page belongs to %1$s and is public. A different page is set as the default. The default is where WebinarIgnition sends visitors when a link is wrong or expired.', 'admin_ui', 'webinar-ignition' ),
				esc_html( $webinar_title_display )
			) . '</p>';
		} elseif ( 'thankyou' === $page_type ) {
			/* translators: 1: campaign label e.g. "Webinar #2 (Name)" */
			$hint .= '<p style="margin:8px 0 10px;color:#1e3a5f;">' . sprintf(
				/* translators: %1$s: webinar name */
				esc_html__( 'This page is showing the Thank You page for %1$s, but it is not yet connected to that webinar in WebinarIgnition. Use the button below to link it as the thank-you page for this webinar.', 'webinar-ignition' ),
				esc_html( $webinar_title_display )
			) . '</p>';
		} else {
			/* translators: 1: campaign label e.g. "Webinar #2 (Name)", 2: "Registration" or "Thank You" */
			$hint .= '<p style="margin:8px 0 10px;color:#1e3a5f;">' . sprintf(
				/* translators: %2$s: page type, %1$s: webinar name */
				esc_html__( 'This page is showing the %2$s for %1$s, but the page is not yet connected to that webinar in WebinarIgnition. Use the buttons below, or in WordPress open WebinarIgnition, select this webinar, and add the page under the shortcode registration list.', 'webinar-ignition' ),
				esc_html( $webinar_title_display ),
				$type_label
			) . '</p>';
		}
		$hint .= '<p style="margin:0 0 10px;font-size:13px;">'
			. '<a href="' . esc_url( $campaign_url ) . '" target="_blank" rel="noopener noreferrer" style="color:#0a58ca;font-weight:600;text-decoration:underline;">'
			. esc_html__( 'Open this webinar in WordPress admin', 'webinar-ignition' )
			. '</a></p>';
		$hint .= '<div class="wi-sc-hint-actions">';
		if ( 'draft' === $linked_state || 'not_default' === $linked_state ) {
			// Both run through the endpoint that already exists (wi_ajax_sc_link_page_to_campaign,
			// inc/wi-page-mode-admin.php): publish_first publishes with a publish_pages capability
			// check, set_default sets the fallback. No second publish path is built here.
			$wi_state_is_draft = ( 'draft' === $linked_state );
			$hint .= '<button type="button" class="wi-sc-hint-btn wi-sc-do-link"'
				. ' data-ajax="' . $ajax_url . '"'
				. ' data-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-page-id="' . $page_id_esc . '"'
				. ' data-campaign-id="' . $cid_esc . '"'
				. ' data-page-type="' . $pt_esc . '"'
				. ' data-set-default="' . ( $wi_state_is_draft ? '0' : '1' ) . '"'
				. ' data-publish-first="' . ( $wi_state_is_draft ? '1' : '0' ) . '"'
				. ' data-done-msg="' . esc_attr_x( 'Saved. Reload to confirm.', 'admin_ui', 'webinar-ignition' ) . '">'
				. ( $wi_state_is_draft
					? esc_html_x( 'Publish this page', 'admin_ui', 'webinar-ignition' )
					: esc_html_x( 'Set as default', 'admin_ui', 'webinar-ignition' ) )
				. '</button>';
		} elseif ( 'thankyou' === $page_type ) {
			$hint .= '<button type="button" class="wi-sc-hint-btn wi-sc-do-link"'
				. ' data-ajax="' . $ajax_url . '"'
				. ' data-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-page-id="' . $page_id_esc . '"'
				. ' data-campaign-id="' . $cid_esc . '"'
				. ' data-page-type="' . $pt_esc . '"'
				. ' data-set-default="1"'
				. ' data-publish-first="' . esc_attr( $publish_first_esc ) . '">'
				. ( $publish_first ? esc_html__( 'Publish, link and set as thank-you page', 'webinar-ignition' ) : esc_html__( 'Link & set as thank-you page', 'webinar-ignition' ) )
				. '</button>';
		} else {
			$hint .= '<button type="button" class="wi-sc-hint-btn wi-sc-do-link"'
				. ' data-ajax="' . $ajax_url . '"'
				. ' data-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-page-id="' . $page_id_esc . '"'
				. ' data-campaign-id="' . $cid_esc . '"'
				. ' data-page-type="' . $pt_esc . '"'
				. ' data-set-default="0"'
				. ' data-publish-first="' . esc_attr( $publish_first_esc ) . '">'
				. ( $publish_first ? esc_html__( 'Publish and link to campaign', 'webinar-ignition' ) : esc_html__( 'Link to campaign', 'webinar-ignition' ) )
				. '</button>';
			$hint .= '<button type="button" class="wi-sc-hint-btn wi-sc-do-link"'
				. ' data-ajax="' . $ajax_url . '"'
				. ' data-nonce="' . esc_attr( $nonce ) . '"'
				. ' data-page-id="' . $page_id_esc . '"'
				. ' data-campaign-id="' . $cid_esc . '"'
				. ' data-page-type="' . $pt_esc . '"'
				. ' data-set-default="1"'
				. ' data-publish-first="' . esc_attr( $publish_first_esc ) . '">'
				. ( $publish_first ? esc_html__( 'Publish, link and set as default', 'webinar-ignition' ) : esc_html__( 'Link &amp; set as default', 'webinar-ignition' ) )
				. '</button>';
		}
		$hint .= '</div>';
		$hint .= '<p class="wi-sc-hint-msg"></p>';
		$hint .= '</div>';

		// Theme/builder-safe contrast (output once per request).
		static $wi_sc_hint_css_done = false;
		if ( ! $wi_sc_hint_css_done ) {
			$wi_sc_hint_css_done = true;
			$hint .= '<style id="wi-sc-admin-hint-base-css">'
				// #dunkel (Tobias 2026-11-08): a dark role palette paints -webkit-text-fill-color white on
				// every descendant, which no `color` rule can beat (measured 1.09:1 white on #f0f6fc).
				// The box therefore sets the painted ink itself, for itself and for all children,
				// and declares a light color-scheme so form controls inside stay light.
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint),.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) *{color:#1e3a5f!important;-webkit-text-fill-color:#1e3a5f!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint){background:#f0f6fc!important;border:1px solid #b6d4fe!important;border-left:4px solid #0d6efd!important;color-scheme:light!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) a{color:#0a58ca!important;-webkit-text-fill-color:#0a58ca!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) .wi-sc-hint-msg{color:#1e3a5f!important;-webkit-text-fill-color:#1e3a5f!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) .wi-sc-hint-btn{background:#0a58ca!important;border-color:#0a58ca!important;color:#fff!important;-webkit-text-fill-color:#fff!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) .wi-sc-hint-btn.is-saving{opacity:.78;cursor:progress;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) .wi-sc-hint-btn.is-saved{background:#198754!important;border-color:#198754!important;color:#fff!important;-webkit-text-fill-color:#fff!important;}'
				. '.wi-sc-admin-hint:not(.wi-sc-no-sc-hint) .wi-sc-hint-btn .icon-spin{display:inline-block;margin-right:4px;}'
				. '</style>';
		}

		// Inline JS to handle button clicks (output once per hint, tiny).
		static $wi_sc_hint_js_done = false;
		if ( ! $wi_sc_hint_js_done ) {
			$wi_sc_hint_js_done = true;
			$hint .= "<script>
(function(){
document.addEventListener('click',function(e){
	var btn=e.target.closest('.wi-sc-do-link');
	if(!btn)return;
	e.preventDefault();
	if(btn.classList.contains('is-saving'))return;
	var original=btn.getAttribute('data-original-html')||btn.innerHTML;
	btn.setAttribute('data-original-html',original);
	btn.disabled=true;
	btn.classList.add('is-saving');
	btn.setAttribute('aria-busy','true');
	btn.innerHTML='<i class=\"icon-refresh icon-spin\" aria-hidden=\"true\"></i> " . esc_js( __( 'Saving...', 'webinar-ignition' ) ) . "';
	var box=btn.closest('.wi-sc-admin-hint');
	var msg=box?box.querySelector('.wi-sc-hint-msg'):null;
	var fd=new FormData();
	fd.append('action','wi_sc_link_page_to_campaign');
	fd.append('nonce',btn.dataset.nonce);
	fd.append('page_id',btn.dataset.pageId);
	fd.append('campaign_id',btn.dataset.campaignId);
	fd.append('page_type',btn.dataset.pageType);
	fd.append('set_default',btn.dataset.setDefault);
	fd.append('publish_first',btn.dataset.publishFirst||'0');
	fetch(btn.dataset.ajax,{method:'POST',body:fd})
	.then(function(r){return r.json();})
	.then(function(d){
		if(d.success){
			if(box)box.style.borderColor='#198754';
			btn.classList.remove('is-saving');
			btn.classList.add('is-saved');
			btn.removeAttribute('aria-busy');
			btn.innerHTML='<i class=\"icon-ok\" aria-hidden=\"true\"></i> " . esc_js( __( 'Saved', 'webinar-ignition' ) ) . "';
			if(msg){msg.style.color='#198754';msg.textContent=btn.dataset.doneMsg||'" . esc_js( __( 'Linked! Reload to confirm.', 'webinar-ignition' ) ) . "';}
			try{window.dispatchEvent(new CustomEvent('wi-sc-page-linked',{detail:{pageId:parseInt(btn.dataset.pageId,10)||0,campaignId:parseInt(btn.dataset.campaignId,10)||0}}));}catch(ex){}
			try{localStorage.setItem('wi-sc-page-linked',JSON.stringify({pageId:parseInt(btn.dataset.pageId,10)||0,campaignId:parseInt(btn.dataset.campaignId,10)||0,t:Date.now()}));}catch(ex2){}
		}else{
			if(msg){msg.style.color='#c00';msg.textContent=(d.data&&d.data.message)||'" . esc_js( __( 'Error. Please try again.', 'webinar-ignition' ) ) . "';}
			btn.classList.remove('is-saving');
			btn.removeAttribute('aria-busy');
			btn.innerHTML=original;
			btn.disabled=false;
		}
	})
	.catch(function(){
		btn.classList.remove('is-saving');
		btn.removeAttribute('aria-busy');
		btn.innerHTML=original;
		btn.disabled=false;
	});
});
}());
</script>";
		}

		return $hint;
	}

	/**
	 * Public wrapper for admin link hint on TY/reg preview pages.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $page_type   registration|thankyou.
	 * @param int    $page_id     Page post id.
	 * @return string
	 */
	public static function wi_render_sc_admin_link_hint( $campaign_id, $page_type, $page_id ) {
		$campaign_id = (int) $campaign_id;
		$page_id     = (int) $page_id;
		if ( $campaign_id < 1 || $page_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return '';
		}
		return self::wi_sc_admin_hint_html( $campaign_id, $webinar_data, $page_type, $page_id );
	}

	public static function html( $webinarId, $block ) {
		global $webinarignition_shortcodes_options;

		if ( empty( $webinarignition_shortcodes_options[ $webinarId ] ) ) {
			return '';
		}

		$webinar_data = $webinarignition_shortcodes_options[ $webinarId ];
		$webinar_type = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';

		$template_cb_array = self::webinarignition_get_available_shortcodes();

		if ( empty( $template_cb_array[ $block ] ) || ! in_array( $webinar_type, $template_cb_array[ $block ]['type'], true ) ) {
			return '';
		}

		self::webinarignition_set_page_params( $webinarId, $template_cb_array[ $block ]['page'] );

		$template_cb = $template_cb_array[ $block ]['cb'];

		// Per-block locale isolation (THEMA-wi-mehrere-reg-formulare-sprache): every block
		// renders in the language of ITS campaign, no matter how many other blocks share the
		// page or which campaign the page itself is linked to. The block path owns its own
		// switch (webinarignition_enter_block_locale) and restores it right after the render,
		// so the page around the block keeps its own language and the next block starts clean.
		// This replaces the former set_locale()/restore_locale() wrap, whose foreign-block
		// branch never switched the request locale — a foreign block then rendered in the armed
		// page language (measured: page linked to de_DE, second/further reg blocks in German).
		$wi_block_locale_restore = WebinarignitionManager::webinarignition_enter_block_locale( $webinar_data );

		try {
			if ( is_callable( $template_cb ) ) {
				$html = $template_cb( $webinar_data );
			} elseif ( 'webinarignition_get_registration_video_block' === $template_cb && is_callable( 'webinarignition_get_video_area' ) ) {
				// Partial deploy: inc/wi-reg-hero.php did not load. Fall back to the plain video
				// area so a real CTA video still renders instead of an empty slot.
				$html = webinarignition_get_video_area( $webinar_data );
			} else {
				// Defensive: a block whose callback file did not load (partial deploy) must
				// render empty, never fatal the participant page.
				$html = '';
			}
		} finally {
			if ( is_callable( $wi_block_locale_restore ) ) {
				$wi_block_locale_restore();
			}
		}

		return $html;
	}

	public static function webinarignition_enqueue_scripts( $webinarId, $block ) {
		$template_cb_array = self::webinarignition_get_available_shortcodes();

		if ( empty( $template_cb_array[ $block ] ) ) {
			return '';
		}

		global $webinarignition_shortcodes_options;

		if ( empty( $webinarignition_shortcodes_options[ $webinarId ] ) ) {
			return '';
		}

		$page         = $template_cb_array[ $block ]['page'];
		$enqueue_cb   = 'enqueue_' . $page . '_page_script';
		$webinar_data = $webinarignition_shortcodes_options[ $webinarId ];
		$webinar_load_registration_scripts = 'load_webinarignition-scripts-on-registration';
		if ( method_exists( 'WebinarignitionPowerupsShortcodes', 'webinarignition_'.$enqueue_cb ) ) {
			self::{'webinarignition_'.$enqueue_cb}( $webinar_data );
		}
	}

	/**
	 * Append localized registration config for an extra campaign when scripts were already enqueued
	 * for another block on the same page (enqueue-once guard).
	 *
	 * @param object $webinar_data Webinar row object.
	 * @return void
	 */
	public static function webinarignition_append_registration_campaign_map_only( $webinar_data ) {
		if ( ! wp_script_is( 'webinarignition_registration_js', 'enqueued' ) ) {
			return;
		}
		$webinarId = $webinar_data->id;

		global $wpdb;
		$webinar_post_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d ORDER BY meta_id ASC;",
			'webinarignitionx_meta_box_select',
			$webinarId
		) );

		if ( ! empty( $webinar_post_id ) ) {
			$webinar_data->webinar_id = $webinar_post_id;
		}

		$wi_parsed = webinarignition_parse_registration_page_data( $webinarId, $webinar_data );

		$isSigningUpWithFB = false;
		$fbUserData        = array();
		$code              = filter_input( INPUT_GET, 'code', FILTER_UNSAFE_RAW );

		if ( ! empty( $webinar_data->fb_id ) && ! empty( $webinar_data->fb_secret ) && ! empty( $code ) ) {
			include_once 'lp/fbaccess.php';
			/**
			 * @var $user_info
			 */
			$isSigningUpWithFB   = true;
			$fbUserData['name']  = $user_info['name'];
			$fbUserData['email'] = $user_info['email'];
		}

		$wi_parsed['isSigningUpWithFB'] = $isSigningUpWithFB;
		$wi_parsed['fbUserData']        = $fbUserData;
		$wi_campaign_id                 = absint( $webinarId );
		$wi_json                        = wp_json_encode( $wi_parsed, JSON_HEX_APOS );
		$inline                         = 'window.wiRegistrationCampaigns=window.wiRegistrationCampaigns||{};window.wiRegistrationCampaigns["' . $wi_campaign_id . '"]=' . $wi_json . ';';
		wp_add_inline_script( 'webinarignition_registration_js', $inline, 'before' );

		// P102 funnel: an extra registration block is its own reg page → its own beacon.
		if ( function_exists( 'wi_funnel_enqueue_beacon' ) ) {
			wi_funnel_enqueue_beacon( $wi_campaign_id );
		}
	}

	public static function webinarignition_enqueue_registration_page_script( $webinar_data ) {
		$webinarId = $webinar_data->id;

		// #TEMPO-BEDINGT (2026-09-10): shared trigger for this registration page's phone field
		// (`.wi_phone_number`). Decides both the intl-tel-input CSS (below) and JS (further down).
		$wi_reg_needs_phone = function_exists( 'wi_registration_requires_phone_field' ) && wi_registration_requires_phone_field( $webinar_data );

		// SC Custom mode: load only the minimal self-contained form CSS (skip Bootstrap / main-template).
		$_sc_page_id = 0;
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'resolve_frontend_context_post_id' ) ) ) {
			$_sc_page_id = (int) WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
		}
		if ( $_sc_page_id <= 0 && is_singular() ) {
			$_sc_page_id = (int) get_the_ID();
		}
		// Oxygen frontend Shortcode elements often run with get_the_ID() === 0 (outside the loop).
		if ( $_sc_page_id <= 0 ) {
			$_sc_page_id = (int) get_queried_object_id();
		}
		if ( function_exists( 'wi_resolve_page_id_for_wi_page_mode_meta' ) ) {
			$_sc_page_id = wi_resolve_page_id_for_wi_page_mode_meta( $_sc_page_id );
		}
		$_sc_custom = $_sc_page_id > 0
			&& class_exists( 'WebinarIgnition_Theme_Manager' )
			&& is_callable( array( 'WebinarIgnition_Theme_Manager', 'post_should_use_minimal_sc_form_assets' ) )
			&& WebinarIgnition_Theme_Manager::post_should_use_minimal_sc_form_assets( $_sc_page_id );

		if ( $_sc_custom ) {
			if ( $wi_reg_needs_phone ) {
				wp_enqueue_style( 'webinarignition_intlTelInput' );
			}
			// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
			if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
				wp_enqueue_style( 'webinarignition_font-awesome' );
			}
			if ( ! wp_style_is( 'wi_sc_form', 'registered' ) ) {
				wp_register_style( 'wi_sc_form', WEBINARIGNITION_URL . 'inc/lp/css/wi-sc-form.css', array(), WEBINARIGNITION_VERSION );
			}
			wp_enqueue_style( 'wi_sc_form' );
			// Only override --wi-btn-bg when dashboard colour is effective (opaque); else Site Editor --wi-fse-cta-* only (same as GB).
			$_btn_color = isset( $webinar_data->lp_optin_btn_color ) ? trim( (string) $webinar_data->lp_optin_btn_color ) : '';
			if ( function_exists( 'webinarignition_lp_optin_btn_color_is_effective' )
				&& webinarignition_lp_optin_btn_color_is_effective( $_btn_color ) ) {
				wp_add_inline_style( 'wi_sc_form', '.wi-sc-form-wrap{--wi-btn-bg:' . esc_attr( $_btn_color ) . ';}' );
			}
		} else {
			// <head> css
			if ( $wi_reg_needs_phone ) {
				wp_enqueue_style( 'webinarignition_intlTelInput' );
			}
			// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
			if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
				wp_enqueue_style( 'webinarignition_font-awesome' );
			}

			// FSE/block theme: CTA styles live in webinar-modern.css (independent of custom_templates_styles).
			if ( function_exists( 'webinarignition_use_fse_theme_for_registration_shortcode_output' ) && webinarignition_use_fse_theme_for_registration_shortcode_output() ) {
				if ( ! wp_style_is( 'webinarignition_webinar_modern', 'registered' ) ) {
					wp_register_style(
						'webinarignition_webinar_modern',
						WEBINARIGNITION_URL . 'inc/lp/css/webinar-modern.css',
						array(),
						defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
					);
				}
				wp_enqueue_style( 'webinarignition_webinar_modern' );
			}

			// Stripe-Kassenkarte auf dem klassischen Weg (2026-10-17, Prüfer-Fund 2):
			// `wi-sc-form.css` läuft NUR im SC-Custom-Modus — hier (GB-Landing ohne SC-Custom usw.)
			// blieb das Kartenfeld bei Stripe-Standard (16.8px neben 52px Textfeldern). Eigene,
			// kleine Datei; nur für bezahlte Stripe-Kampagnen, damit kein anderer Participant sie zahlt.
			if ( 'paid' === ( isset( $webinar_data->paid_status ) ? $webinar_data->paid_status : '' )
				&& function_exists( 'webinarignition_usingStripePaymentOption' )
				&& webinarignition_usingStripePaymentOption( $webinar_data ) ) {
				if ( ! wp_style_is( 'wi_paid_checkout', 'registered' ) ) {
					wp_register_style( 'wi_paid_checkout', WEBINARIGNITION_URL . 'inc/lp/css/wi-paid-checkout.css', array(), WEBINARIGNITION_VERSION );
				}
				wp_enqueue_style( 'wi_paid_checkout' );
			}

			/**
			 * Change the or operator to and operator to avoid error
			 * Now first the property custom_templates_styles will be checked if isset then it will try to access
			 * its value and prevent the error from occuring
			 */
			if ( isset( $webinar_data->custom_templates_styles ) && 'off' !== $webinar_data->custom_templates_styles ) {
				// Enqueue based style directly, so that in-line style can be inserted
				wp_enqueue_style( 'webinarignition_main_template', WEBINARIGNITION_URL . 'inc/lp/css/main-template.css', array(), wi_asset_version( 'inc/lp/css/main-template.css' ) );
				wp_add_inline_style( 'webinarignition_main_template', wp_strip_all_tags( webinarignition_inline_css_file( WEBINARIGNITION_PATH . 'inc/lp/css/lp_css.php', $webinar_data ) ) ); // Used in shortcodes
			}

			// Load wi admin CSS on frontend to display modal properly, when registration shortcode has been used on a custom page
			// ! TODO: Use nonce verification if need or possible.
			if ( isset( $_GET['artest'] ) && 1 === (int) $_GET['artest'] ) {
				wp_enqueue_style( 'webinarignition-admin', WEBINARIGNITION_URL . 'css/webinarignition-admin.css', array(), '2.2.9' );
			}
		}

		// <head> js
		// #TEMPO-LADELAST 10: this is the actual [wi_webinar_block] registration-page enqueue path
		// (fires on GB pages too, via the shortcode) — moment() is never called by the registration
		// JS stack; see the matching note at wi-frontend-functions.php.
		wp_enqueue_script( 'webinarignition_js_utils' );

		// footer scripts
		wp_enqueue_script( 'webinarignition_cookie_js' );
		wp_enqueue_script( 'webinarignition_webinar_data_after_js', WEBINARIGNITION_URL . 'inc/lp/js/webinar-data-after.js', array('jquery'), WEBINARIGNITION_VERSION, true );
		// #TEMPO-BEDINGT (2026-09-10): load the heavy participant libs only when this campaign
		// actually renders the element that needs them. Before this, a live campaign with a
		// fixed slot and no phone field pulled intl-tel-input (~316 KB) and luxon (~81 KB) for
		// nothing (measured on befreiedeinpotential.com: 4.28 s mobile on Slow-4G, intlTelInput
		// alone ~2.8 s). frontend.js (typeof guard, line 21) and registration-page.js
		// (typeof guard in the evergreen date path) both degrade cleanly when they are absent.
		$wi_reg_needs_dates = function_exists( 'wi_registration_requires_evergreen_dates' ) && wi_registration_requires_evergreen_dates( $webinar_data );
		if ( $wi_reg_needs_phone ) {
			wp_enqueue_script( 'webinarignition_intlTelInput_js' );
		}
		wp_enqueue_script( 'webinarignition_frontend_js' );
		if ( $wi_reg_needs_dates ) {
			wp_enqueue_script( 'webinarignition_luxon_js' );
		}

		if ( ! empty( $webinar_data->custom_lp_js ) ) {
			wp_add_inline_script( 'wi_js_utils', $webinar_data->custom_lp_js );
		}

		if ( ! empty( $webinar_data->stripe_publishable_key ) ) {
			wp_enqueue_script( 'webinarignition_stripe_js', 'https://js.stripe.com/v3/', array(), WEBINARIGNITION_VERSION, array() );
			// Stripe.js v3 (PaymentIntents): the key is read by the page script as window.WI_STRIPE_PK.
			wp_add_inline_script( 'webinarignition_stripe_js', 'window.WI_STRIPE_PK=' . wp_json_encode( $webinar_data->stripe_publishable_key ) . ';' );
		}

		// JS-1: removed a dead `var paid_code = {code: <raw>}` inline script. The handle it hung on
		// (`wi_js_utils`) is registered nowhere, so it never reached the browser; unquoted it would
		// have thrown on every paid registration page, and quoted it would have put the access code
		// into a second public place (see AS-4). Nothing reads the variable — registration uses
		// `paidCode` from the localized data.

		global $wpdb;
		$webinar_post_id = $wpdb->get_var( $wpdb->prepare(
			"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %d ORDER BY meta_id ASC;",
			'webinarignitionx_meta_box_select',
			$webinarId
		) );

		if ( ! empty( $webinar_post_id ) ) {
			$webinar_data->webinar_id = $webinar_post_id;
		}

		$wi_parsed = webinarignition_parse_registration_page_data( $webinarId, $webinar_data );

		$isSigningUpWithFB = false;
		$fbUserData = array();
		$code = filter_input(INPUT_GET, 'code', FILTER_UNSAFE_RAW);

		if ( ! empty( $webinar_data->fb_id ) && ! empty( $webinar_data->fb_secret ) && ! empty( $code ) ) {
			include_once 'lp/fbaccess.php';
			/**
			 * @var $user_info;
			 */
			$isSigningUpWithFB                      = true;
			$fbUserData['name']                     = $user_info['name'];
			$fbUserData['email']                    = $user_info['email'];
		}

		$wi_parsed['isSigningUpWithFB'] = $isSigningUpWithFB;
		$wi_parsed['fbUserData']        = $fbUserData;
		$wi_campaign_id                 = absint( $webinarId );
		$wi_json                        = wp_json_encode( $wi_parsed, JSON_HEX_APOS );
		$window_webinarignition         = 'window.wiRegistrationCampaigns=window.wiRegistrationCampaigns||{};';
		if ( $wi_campaign_id > 0 ) {
			$window_webinarignition .= 'window.wiRegistrationCampaigns["' . $wi_campaign_id . '"]=' . $wi_json . ';';
		}
		$window_webinarignition        .= 'window.webinarignition = ' . $wi_json . ';';
		$window_security                = "window.wiRegJS.ajax_nonce = '" . wp_create_nonce( 'webinarignition_ajax_nonce' ) . "'";

		wp_enqueue_script( 'wi_registrant_tz_js', WEBINARIGNITION_URL . 'assets/wi-registrant-tz.js', array( 'jquery', 'jquery-ui-autocomplete' ), wi_asset_version( 'assets/wi-registrant-tz.js' ), true );
		if ( function_exists( 'wi_enqueue_registrant_tz_i18n' ) ) {
			wi_enqueue_registrant_tz_i18n( $webinar_data );
		}

		if ( $wi_reg_needs_dates ) {
			wp_enqueue_script( 'wi_evergreen_dates_js', WEBINARIGNITION_URL . 'assets/wi-evergreen-dates.js', array( 'webinarignition_luxon_js' ), wi_asset_version( 'assets/wi-evergreen-dates.js' ), true );
		}

		// #A1437 (measured 2026-08-01 on staging, from the delivered page): THIS is the dependency
		// list that is in effect on shortcode-built registration pages — the registrations in
		// inc/assets/class-common-scripts.php and inc/wi-frontend-functions.php do not win here.
		// It deliberately has no webinarignition_video_js: adding it would also switch the CTA
		// video resume memo in registration-page.js back on (myPlayer stops being null), and
		// whether that memo should exist at all is an open decision for Tobias
		// (plans/HAUSAUFGABE.md, VIDEO-MERKZETTEL / Fund 55-2). Until that is answered, the
		// "typeof videojs === 'function'" guard in registration-page.js is what keeps the submit
		// button alive here — do not remove that guard, and do not add this dependency casually.
		// #TEMPO-BEDINGT (2026-09-10): intl-tel-input / luxon / wi-evergreen-dates are listed only
		// when the campaign needs them (see $wi_reg_needs_* above), so the dependency list no
		// longer forces them onto pages without a phone field resp. without date selection.
		$wi_reg_script_deps = array(
			'jquery',
			'webinarignition_cookie_js',
			'webinarignition_webinar_data_after_js',
			'webinarignition_frontend_js',
			'wi_registrant_tz_js',
			'webinarignition-frontend',
		);
		if ( $wi_reg_needs_phone ) {
			$wi_reg_script_deps[] = 'webinarignition_intlTelInput_js';
		}
		if ( $wi_reg_needs_dates ) {
			$wi_reg_script_deps[] = 'webinarignition_luxon_js';
			$wi_reg_script_deps[] = 'wi_evergreen_dates_js';
		}
		wp_enqueue_script( 'webinarignition_registration_js', WEBINARIGNITION_URL . 'inc/lp/js/registration-page.js', $wi_reg_script_deps, wi_asset_version( 'inc/lp/js/registration-page.js' ), true );

		wp_localize_script('webinarignition_registration_js', 'wiRegJS', array(
			'ajax_nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
			// #A1UTMSRC: the one curated host→source map (wi_source_referrer_map()), so the
			// registration JS can derive a utm_source from document.referrer when the URL
			// carries none. Same list the funnel beacon gets via WI_FUNNEL_BEACON.
			'source_map' => function_exists( 'wi_source_referrer_map' ) ? wi_source_referrer_map() : array(),
		));

		wp_add_inline_script( 'webinarignition_registration_js', $window_webinarignition, 'before' );

		// P102 funnel: reg-page reach beacon — GB registration pages count reg_view/reg_unique
		// too. The helper enqueues exactly once even if the HC path also runs for this request.
		if ( function_exists( 'wi_funnel_enqueue_beacon' ) ) {
			wi_funnel_enqueue_beacon( absint( $webinar_data->id ) );
		}

		// A050: EU auto-checkbox enqueue removed (use admin hints + form visibility setting).

		// after-footer.js calls $.cookie at the top of its second block. The dependency on the
		// cookie shim used to live only in one registration, and "first registration wins", so a
		// path that registered it without the dependency (OptimizePress builder, 2026-10-21) left
		// $.cookie undefined. Register the shim here and name it as a dependency.
		if ( ! wp_script_is( 'webinarignition_cookie_js', 'registered' ) ) {
			wp_register_script( 'webinarignition_cookie_js', WEBINARIGNITION_URL . 'inc/lp/js/wi-cookie.js', array( 'jquery' ), WEBINARIGNITION_VERSION, false );
		}
		wp_enqueue_script( 'webinarignition_after_footer_js', WEBINARIGNITION_URL . 'inc/lp/js/after-footer.js', array( 'jquery', 'webinarignition_cookie_js' ), WEBINARIGNITION_VERSION, true );
		$ajax_url        = esc_url( admin_url( 'admin-ajax.php' ) );
		$tracking_cookie = 'we-trk-ty-' . esc_attr( $webinar_data->id );
		$nonce           = esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
		$webinar_id      = absint( $webinar_data->id );
		$lead_timezone   = isset($webinar_data->lead_timezone) ? $webinar_data->lead_timezone : '';
		$webinar_timezone= webinarignition_get_webinar_timezone($webinar_data, null);
		$expire  = gmdate( 'Y-m-d' );
		$time    = '00:00';
		$auto_tz = null;
		if ( isset( $lead ) && webinarignition_is_auto( $webinar_data ) && false !== $lead ) {
			$lead_date_parts = explode( ' ', (string) $lead->date_picked_and_live );
			$expire          = isset( $lead_date_parts[0] ) && '' !== $lead_date_parts[0] ? $lead_date_parts[0] : $expire;
			$time            = isset( $lead_date_parts[1] ) && '' !== $lead_date_parts[1] ? $lead_date_parts[1] : $time;
			$auto_tz         = webinarignition_get_tzOffset( $lead->lead_timezone );
		} elseif ( ! webinarignition_is_auto( $webinar_data ) ) {
			$raw_webinar_date = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
			$webinar_date     = false !== strpos( $raw_webinar_date, '-' ) ? explode( '-', $raw_webinar_date ) : explode( '/', $raw_webinar_date );
			if ( isset( $webinar_date[0], $webinar_date[1], $webinar_date[2] ) ) {
				$expire = "{$webinar_date[2]}-{$webinar_date[0]}-{$webinar_date[1]}";
			}
			$time = gmdate( 'H:i', strtotime( ! empty( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '00:00' ) );
		}

		$ex_date       = false !== strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire );
		$ex_time       = explode( ':', $time );
		$ex_year       = isset( $ex_date[0] ) && is_numeric( $ex_date[0] ) ? (int) $ex_date[0] : 0;
		$ex_month_raw  = isset( $ex_date[1] ) && is_numeric( $ex_date[1] ) ? (int) $ex_date[1] : 1;
		$ex_month      = max( 0, $ex_month_raw - 1 );
		$ex_day        = isset( $ex_date[2] ) && is_numeric( $ex_date[2] ) ? (int) $ex_date[2] : 0;
		$ex_hr         = isset( $ex_time[0] ) && is_numeric( $ex_time[0] ) ? (int) $ex_time[0] : 0;
		$ex_min_source = isset( $ex_time[1] ) ? str_replace( array( ' ', 'AM', 'PM' ), '', (string) $ex_time[1] ) : '0';
		$ex_min        = is_numeric( $ex_min_source ) ? (int) $ex_min_source : 0;
		$tz_offset     = esc_attr( $auto_tz );
		// Enqueue the JavaScript file and pass the variables
		wp_localize_script(
			'webinarignition_after_footer_js',
			'webinarData',
			array(
				'ajaxurl'           => $ajax_url,
				'trackingCookie'    => $tracking_cookie,
				'nonce'             => $nonce,
				'webinarId'         => $webinar_id,
				'exYear' => $ex_year,
				'exMonth' => $ex_month,
				'exDay' => $ex_day,
				'exHr' => $ex_hr,
				'exMin' => $ex_min,
				'tzOffset' => $tz_offset,
				'tycd_years'        => isset($webinar_data->tycd_years) ? $webinar_data->tycd_years : '',
				'tycd_months'       => isset($webinar_data->tycd_months) ? $webinar_data->tycd_months : '',
				'tycd_weeks'        => isset($webinar_data->tycd_weeks) ? $webinar_data->tycd_weeks : '',
				'tycd_days'         => isset($webinar_data->tycd_days) ? $webinar_data->tycd_days : '',
				'tycd_progress'     => isset($webinar_data->tycd_progress) ? $webinar_data->tycd_progress : '',
				'webinarInProgress' => __( 'Webinar Is In Progress', 'webinar-ignition' ),
				'isAuto'            => webinarignition_is_auto( $webinar_data ),
				'webinarDate'       => isset($webinar_data->webinar_date) ? $webinar_data->webinar_date : '',
			)
		);
	}

	public static function webinarignition_enqueue_thankyou_page_script( $webinar_data ) {
		// Native TY pages enqueue early; WiEventSchedule may not be autoloaded yet.
		if ( defined( 'WEBINARIGNITION_PATH' ) ) {
			$wi_ev_file = WEBINARIGNITION_PATH . 'inc/Helpers/class-wi-event-schedule.php';
			if ( is_readable( $wi_ev_file ) ) {
				require_once $wi_ev_file;
			}
		}

		$webinarId = $webinar_data->id;
		extract( function_exists( 'webinarignition_get_ty_templates_vars' ) ? webinarignition_get_ty_templates_vars( $webinar_data ) : array() );//phpcs:ignore

		// <head> css
		// #TEMPO-BEDINGT (2026-09-10): the intl-tel-input stylesheet (18.9 KB) only belongs on a
		// thank-you page whose SMS reminder renders the `.wi_phone_number` field (txt_area=on).
		if ( function_exists( 'wi_thankyou_requires_phone_field' ) && wi_thankyou_requires_phone_field( $webinar_data ) ) {
			wp_enqueue_style( 'webinarignition_intlTelInput' );
		}
		// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
		if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
			wp_enqueue_style( 'webinarignition_font-awesome' );
		}
		wp_enqueue_style( 'webinarignition_countdown_ty' );
		wp_enqueue_style( 'webinarignition_webinar_modern' );

		// Thank-you layout (countdown grid + widen .wi-sc-hosted vs webinar-modern 26rem cap). Must load after webinar-modern.
		if ( ! wp_style_is( 'webinarignition_ty_gutenberg', 'registered' ) && defined( 'WEBINARIGNITION_URL' ) ) {
			wp_register_style(
				'webinarignition_ty_gutenberg',
				WEBINARIGNITION_URL . 'inc/lp/css/ty-gutenberg.css',
				array(),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
			);
		}
		if ( ! wp_style_is( 'webinarignition_ty_countdown_grid', 'registered' ) && defined( 'WEBINARIGNITION_URL' ) ) {
			wp_register_style(
				'webinarignition_ty_countdown_grid',
				WEBINARIGNITION_URL . 'inc/lp/css/ty-countdown-grid.css',
				array( 'webinarignition_ty_gutenberg', 'webinarignition_countdown_ty' ),
				defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1'
			);
		}
		wp_enqueue_style( 'webinarignition_ty_gutenberg' );
		wp_enqueue_style( 'webinarignition_ty_countdown_grid' );
		if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'mark_gb_sc_custom_needs_footer_compact' ) ) ) {
			WebinarIgnition_Theme_Manager::mark_gb_sc_custom_needs_footer_compact();
		}

		if ( empty( $webinar_data->custom_templates_styles ) || 'off' !== $webinar_data->custom_templates_styles ) {
			wp_enqueue_style( 'webinarignition_main_template' );
		}

		$lp_banner_bg_style    = isset( $webinar_data->lp_banner_bg_style ) ? (string) $webinar_data->lp_banner_bg_style : '';
		$lp_banner_bg_color    = ! empty( $webinar_data->lp_banner_bg_color ) ? (string) $webinar_data->lp_banner_bg_color : '#FFF';
		$lp_banner_bg_repeater = ! empty( $webinar_data->lp_banner_bg_repeater ) ? (string) $webinar_data->lp_banner_bg_repeater : '';
		$ty_css                = '.topArea {';

		if ( 'hide' === $lp_banner_bg_style ) {
			$ty_css .= ' display: none;';
		}

		$ty_css .= ' background-color: ' . $lp_banner_bg_color . ';';

		if ( empty( $lp_banner_bg_repeater ) ) {
			$ty_css .= ' border-top: 3px solid rgba(0,0,0,0.20); border-bottom: 3px solid rgba(0,0,0,0.20);';
		} else {
			$ty_css .= ' background-image: url(' . esc_url( $lp_banner_bg_repeater ) . ');';
		}

		$ty_css .= '}';
		$ty_css .= ' .mainWrapper{ background-color: #f1f1f1; }';

		wp_enqueue_style( 'webinarignition_countdown_ty_inline' );
		wp_add_inline_style( 'webinarignition_countdown_ty_inline', $ty_css );

		if ( ! empty( $webinar_data->custom_ty_css ) ) {
			wp_add_inline_style( 'webinarignition_head_style', esc_html( $webinar_data->custom_ty_css ) );
		}

		if ( function_exists( 'wi_ty_should_use_light_bundle_only' ) && wi_ty_should_use_light_bundle_only() ) {
			return;
		}

		// <head> js
		wp_enqueue_script( 'moment' );
		wp_enqueue_script( 'webinarignition_cookie_js' );
		wp_enqueue_script( 'webinarignition_webinar_data_after_js' );
		// #TEMPO-BEDINGT (2026-09-10): the thank-you page renders a `.wi_phone_number`
		// field only when the SMS reminder is on (txt_area === 'on'); without it there is
		// nothing to enhance, so intl-tel-input stays off.
		if ( function_exists( 'wi_thankyou_requires_phone_field' ) && wi_thankyou_requires_phone_field( $webinar_data ) ) {
			wp_enqueue_script( 'webinarignition_intlTelInput_js' );
		}
		wp_enqueue_script( 'webinarignition_frontend_js' );

		$wi_ty_lead_for_cd_head = null;
		if ( is_object( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
			$wi_ty_lead_for_cd_head = $lead;
		} elseif ( is_object( $leadinfo ) && ! empty( $leadinfo->date_picked_and_live ) ) {
			$wi_ty_lead_for_cd_head = $leadinfo;
		}
		$wi_ty_cd_eg_head = ( webinarignition_is_auto( $webinar_data ) && $wi_ty_lead_for_cd_head && class_exists( 'WiEventSchedule' ) )
			? WiEventSchedule::to_countdown_parts_evergreen( $webinar_data, $wi_ty_lead_for_cd_head )
			: null;

		if ( $wi_ty_cd_eg_head ) {
			$livedate = explode( ' ', (string) $wi_ty_lead_for_cd_head->date_picked_and_live );
			$expire   = isset( $livedate[0] ) ? $livedate[0] : '';
			$ex_year  = (string) $wi_ty_cd_eg_head['exYear'];
			$ex_month = (string) ( (int) $wi_ty_cd_eg_head['exMonth'] - 1 );
			$ex_day   = (string) $wi_ty_cd_eg_head['exDay'];
		} elseif ( webinarignition_is_auto( $webinar_data ) && is_object( $leadinfo ) && ! empty( $leadinfo->date_picked_and_live ) ) {
			$livedate = explode( ' ', (string) $leadinfo->date_picked_and_live );
			$expire = isset( $livedate[0] ) ? $livedate[0] : '';
			$ex_date = false !== strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire );
			$ex_year = isset( $ex_date[0] ) ? $ex_date[0] : null;
			$ex_month = isset( $ex_date[1] ) ? (int) $ex_date[1] : 0;
			$ex_day = isset( $ex_date[2] ) ? $ex_date[2] : null;
		} else {
			$expire = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
			$ex_date = false !== strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire );
			$ex_year = isset($ex_date[2]) ? $ex_date[2] : null;
			$ex_month = isset( $ex_date[0] ) ? (int) $ex_date[0] : 0;
			$ex_day = isset($ex_date[1]) ? $ex_date[1] : null;
		}

		if ( $wi_ty_cd_eg_head ) {
			$time = sprintf( '%02d:%02d', (int) $wi_ty_cd_eg_head['exHr'], (int) $wi_ty_cd_eg_head['exMin'] );
		} else {
			$liverdate_first_key = isset( $livedate[1] ) ? $livedate[1] : null;
			$time                = webinarignition_is_auto( $webinar_data ) ? $liverdate_first_key : ( isset( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '' );
			$time                = ! empty( $time ) ? gmdate( 'H:i', strtotime( $time ) ) : '00:00';
		}
		$ex_time = explode( ':', $time );
		$ex_hr = isset( $ex_time[0] ) ? $ex_time[0] : '0';
		$ex_min = isset( $ex_time[1] ) ? $ex_time[1] : '0';
		$ex_sec = '00';
		// Empty webinar_timezone or missing lead (AUTO) makes DateTimeZone::__construct throw (PHP 8+).
		$tz_candidate = '';
		if ( webinarignition_is_auto( $webinar_data ) ) {
			if ( is_object( $leadinfo ) && ! empty( $leadinfo->lead_timezone ) ) {
				$tz_candidate = (string) $leadinfo->lead_timezone;
			} elseif ( function_exists( 'webinarignition_get_webinar_timezone' ) ) {
				$tz_candidate = (string) webinarignition_get_webinar_timezone( $webinar_data, null, is_object( $leadinfo ) ? $leadinfo : null );
			}
		} else {
			$tz_candidate = isset( $webinar_data->webinar_timezone ) ? trim( (string) $webinar_data->webinar_timezone ) : '';
			if ( '' === $tz_candidate && function_exists( 'webinarignition_get_webinar_timezone' ) ) {
				$tz_candidate = (string) webinarignition_get_webinar_timezone( $webinar_data, null, is_object( $leadinfo ) ? $leadinfo : null );
			}
		}
		if ( '' === trim( $tz_candidate ) && function_exists( 'wp_timezone_string' ) ) {
			$tz_candidate = (string) wp_timezone_string();
		}
		if ( '' === trim( $tz_candidate ) ) {
			$tz_candidate = 'UTC';
		}
		try {
			$tz = new DateTimeZone( $tz_candidate );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		$utc_offset = $tz->getOffset( new DateTime() ) / 3600;

		$webinar_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );

		$lead_id = isset($input_get['lid']) ? sanitize_text_field( $input_get['lid'] ) : 0;

		if ( function_exists( 'wi_build_room_query_args' ) ) {
			$_wi_room_cid = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
			$webinar_url  = add_query_arg( wi_build_room_query_args( $_wi_room_cid, 'live', (string) $lead_id, false ), $webinar_url );
		} else {
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$webinar_url = add_query_arg( array( 'live' => '', 'webinar' => '', 'lid' => $lead_id, 'watch_type' => 'live' ), $webinar_url );
		}
		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) ) {
			$webinar_url = add_query_arg( md5( $webinar_data->paid_code ), '', $webinar_url );
		}

		wp_enqueue_script( 'webinarignition_before_footer_js' );

		if ( ! empty( $webinar_data->custom_ty_js ) ) {
			wp_add_inline_script( 'moment', $webinar_data->custom_ty_js );
		}

		// Ensure after_footer_js is enqueued (it runs the TY master-switch logic; the old
		// jquery-countdown dependency was removed together with the plugin).
		// after-footer.js calls $.cookie at the top of its second block. The dependency on the
		// cookie shim used to live only in one registration, and "first registration wins", so a
		// path that registered it without the dependency (OptimizePress builder, 2026-10-21) left
		// $.cookie undefined. Register the shim here and name it as a dependency.
		if ( ! wp_script_is( 'webinarignition_cookie_js', 'registered' ) ) {
			wp_register_script( 'webinarignition_cookie_js', WEBINARIGNITION_URL . 'inc/lp/js/wi-cookie.js', array( 'jquery' ), WEBINARIGNITION_VERSION, false );
		}
		wp_enqueue_script( 'webinarignition_after_footer_js', WEBINARIGNITION_URL . 'inc/lp/js/after-footer.js', array( 'jquery', 'webinarignition_cookie_js' ), WEBINARIGNITION_VERSION, true );

		$after_footer_js = array(
		);
		

		wp_add_inline_script( 'webinarignition_after_footer_js',
			webinarignition_inline_js_file( $after_footer_js, $webinar_data ),
			'before'
		);
		
		// Initialize WEBINARIGNITION object for Thank You page countdown
		// This is required for the countdown timer to work
		$webinarignition_init = "if (typeof window.WEBINARIGNITION === 'undefined') { window.WEBINARIGNITION = {}; } window.WEBINARIGNITION.current_webinar_page = 'thank_you';";
		wp_add_inline_script( 'webinarignition_after_footer_js', $webinarignition_init, 'before' );
		extract( function_exists( 'webinarignition_get_ty_templates_vars' ) ? webinarignition_get_ty_templates_vars( $webinar_data ) : array() );//phpcs:ignore

			// Define variables to pass to the JavaScript file
			$ajax_url = esc_url( admin_url( 'admin-ajax.php' ) );
			$tracking_cookie = 'we-trk-ty-' . esc_attr( $webinar_data->id );
			$nonce = esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
			$webinar_id = absint( $webinar_data->id );

			$wi_ty_lead_for_cd = null;
			if ( is_object( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
				$wi_ty_lead_for_cd = $lead;
			} elseif ( is_object( $leadinfo ) && ! empty( $leadinfo->date_picked_and_live ) ) {
				$wi_ty_lead_for_cd = $leadinfo;
			}
			$wi_ty_cd_eg = ( webinarignition_is_auto( $webinar_data ) && $wi_ty_lead_for_cd && class_exists( 'WiEventSchedule' ) )
				? WiEventSchedule::to_countdown_parts_evergreen( $webinar_data, $wi_ty_lead_for_cd )
				: null;

			if ( $wi_ty_cd_eg ) {
				$parts  = explode( ' ', (string) $wi_ty_lead_for_cd->date_picked_and_live );
				$expire = isset( $parts[0] ) ? $parts[0] : '';
				$time   = sprintf( '%02d:%02d', (int) $wi_ty_cd_eg['exHr'], (int) $wi_ty_cd_eg['exMin'] );
				$auto_tz = (string) (int) $wi_ty_cd_eg['tzOffset'];
			} elseif ( webinarignition_is_auto( $webinar_data ) && is_object( $lead ) && ! empty( $lead->date_picked_and_live ) ) {
					$wi_lead_date_parts = explode( ' ', (string) $lead->date_picked_and_live );
					$expire = isset( $wi_lead_date_parts[0] ) ? $wi_lead_date_parts[0] : '';
					$time   = isset( $wi_lead_date_parts[1] ) ? $wi_lead_date_parts[1] : '00:00';
					$auto_tz = webinarignition_get_tzOffset( $lead->lead_timezone );
			} else {
					$expire = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
					$webinar_date = false !== strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire );
					$webinar_date_key_2 = isset($webinar_date[2]) ? $webinar_date[2] : null;
					$webinar_date_key_1 = isset($webinar_date[1]) ? $webinar_date[1] : null;
					$webinar_date_key_0 = isset($webinar_date[0]) ? $webinar_date[0] : null;
					$expire = "{$webinar_date_key_2}-{$webinar_date_key_0}-{$webinar_date_key_1}";
					$time = '00:00';
					$ty_tz_id = isset( $webinar_data->webinar_timezone ) ? trim( (string) $webinar_data->webinar_timezone ) : '';
					if ( '' === $ty_tz_id && function_exists( 'webinarignition_get_webinar_timezone' ) ) {
						$ty_tz_id = (string) webinarignition_get_webinar_timezone( $webinar_data, null, is_object( $lead ) ? $lead : null );
					}
					if ( '' === trim( $ty_tz_id ) && function_exists( 'wp_timezone_string' ) ) {
						$ty_tz_id = (string) wp_timezone_string();
					}
					if ( '' === trim( $ty_tz_id ) ) {
						$ty_tz_id = 'UTC';
					}
					try {
						$ty_dtz = new DateTimeZone( $ty_tz_id );
					} catch ( Exception $e ) {
						$ty_dtz = new DateTimeZone( 'UTC' );
					}
					$datetime   = null;
					$utc_offset = 0;
					if ( class_exists( 'WiEventSchedule' ) ) {
						$wi_dt_ty = WiEventSchedule::from_campaign_live( $webinar_data );
						if ( $wi_dt_ty ) {
							$datetime   = DateTime::createFromFormat( 'U', (string) $wi_dt_ty->getTimestamp() );
							$datetime->setTimezone( $ty_dtz );
							$utc_offset = $datetime->getOffset() / 3600;
						}
					}
					if ( ! $datetime ) {
						$webinar_start_time = ! empty( $webinar_data->webinar_start_time ) ? (string) $webinar_data->webinar_start_time : '00:00';
						$datetime = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->webinar_date . ' ' . $webinar_start_time, $ty_dtz );
						if ( ! $datetime ) {
							$datetime = DateTime::createFromFormat( 'm-d-Y H:i', $webinar_data->webinar_date . ' ' . $webinar_start_time, $ty_dtz );
						}
						$utc_offset = $datetime ? ( $datetime->getOffset() / 3600 ) : 0;
					} // Get the offset in hours
					$auto_tz = ($utc_offset >= 0 ? '+' : '') . $utc_offset;
					if ( ! empty( $webinar_data->webinar_start_time ) ) {
						$timestamp = strtotime( $webinar_data->webinar_start_time );
						if ( $timestamp !== false ) {
							$time = gmdate( 'H:i', $timestamp );
						}
					}
								}
			
			if ( $wi_ty_cd_eg ) {
				$ex_year   = esc_attr( (string) $wi_ty_cd_eg['exYear'] );
				$ex_month  = esc_attr( (string) ( (int) $wi_ty_cd_eg['exMonth'] - 1 ) );
				$ex_day    = esc_attr( (string) $wi_ty_cd_eg['exDay'] );
				$ex_hr     = esc_attr( (string) $wi_ty_cd_eg['exHr'] );
				$ex_min    = esc_attr( str_pad( (string) $wi_ty_cd_eg['exMin'], 2, '0', STR_PAD_LEFT ) );
				$tz_offset = esc_attr( (string) (int) $wi_ty_cd_eg['tzOffset'] );
			} else {
				$ex_date = strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire );
				$ex_time = explode( ':', $time );

				$ex_year = esc_attr( $ex_date[0] ) ?? '0';
				$ex_date_key_1 = isset($ex_date[1]) ? $ex_date[1] : null;
				$ex_month = esc_attr( $ex_date_key_1 - 1 ) ?? '0';
				$ex_date_key_2 = isset($ex_date[2]) ? $ex_date[2]: '0';
				$ex_day = esc_attr( $ex_date_key_2 ) ?? '0';
				$ex_hr = esc_attr( isset( $ex_time[0] ) ? $ex_time[0] : '0' );
				$ex_min = esc_attr( str_replace( array( ' ', 'AM', 'PM' ), '', isset( $ex_time[1] ) ? $ex_time[1] : '0' ) );
				$tz_offset = esc_attr( isset($auto_tz) ? $auto_tz : null );
			}
			$webinarignition_page   = ! empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' );

			// Enqueue the JavaScript file and pass the variables
			$_wi_sw_ty_sc = isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '';
			$_wi_sc_lead_id = isset( $leadId ) ? (string) $leadId : ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
			wp_localize_script(
				'webinarignition_after_footer_js',
				'webinarData',
				array_merge(
					function_exists( 'webinarignition_master_switch_realtime_data' )
						? webinarignition_master_switch_realtime_data( $webinar_data, $_wi_sc_lead_id, $webinarignition_page )
						: array(),
					array(
						'ajaxurl'           => $ajax_url,
						'trackingCookie'    => $tracking_cookie,
						'nonce'             => $nonce,
						'is_preview'        => ( isset( $_GET['preview'] ) && 'true' === (string) $_GET['preview'] ),
						'webinarId'         => $webinar_id,
						'exYear'            => $ex_year,
						'exMonth'           => $ex_month,
						'exDay'             => $ex_day,
						'exHr'              => $ex_hr,
						'exMin'             => $ex_min,
						'tzOffset'          => $tz_offset,
						'leadId'            => esc_attr( $leadId ),
						'tycd_years'        => $webinar_data->tycd_years,
						'tycd_months'       => $webinar_data->tycd_months,
						'tycd_weeks'        => $webinar_data->tycd_weeks,
						'tycd_days'         => $webinar_data->tycd_days,
						'currentPage'       => $webinarignition_page,
						'tycd_progress'     => $webinar_data->tycd_progress,
						'webinarInProgress' => __( 'Webinar Is In Progress', 'webinar-ignition' ),
						'isAuto'            => webinarignition_is_auto( $webinar_data ),
						'webinarDate'       => $webinar_data->webinar_date,
						'webinarSwitch'     => $_wi_sw_ty_sc,
					)
				)
			);
	}

	public static function webinarignition_enqueue_replay_page_script( $webinar_data ) {
		extract( webinarignition_get_replay_templates_vars( $webinar_data ) ); //phpcs:ignore

		// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
		if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
			wp_enqueue_style( 'webinarignition_font-awesome' );
		}

		if ( empty( $webinar_data->custom_templates_styles ) || 'off' !== $webinar_data->custom_templates_styles ) {
			wp_enqueue_style( 'webinarignition_main_template' );
		}

		if ( webinarignition_should_use_videojs( $webinar_data ) ) {
			wp_enqueue_style( 'webinarignition_video_css' );
		}

		wp_enqueue_style( 'webinarignition_head_style_after' );

		if ( isset($webinar_data->custom_replay_css) && ! empty( $webinar_data->custom_replay_css ) ) {
			wp_add_inline_style( 'webinarignition_head_style_after', esc_html( $webinar_data->custom_replay_css ) );
		}

		/** ====================================
		 *  HEAD JS
		 *  ==================================== */
		wp_enqueue_script( 'webinarignition_cookie_js' );
		wp_enqueue_script( 'webinarignition_webinar_data_after_js' );
		$is_auto_login_enabled = (absint(get_option('webinarignition_registration_auto_login', 1)) === 1);
		// Check if user is logged in
		$is_user_logged_in = is_user_logged_in();

		// Get query var
		$webinarignition_page = get_query_var('webinarignition_page');
		wp_localize_script(
				'webinarignition_webinar_data_after_js',
				'webinar_data',
				array(
						'ajax_url'               => admin_url('admin-ajax.php'),
						'security'               => wp_create_nonce('webinarignition_ajax_nonce'),
						'webinar_id'             => isset($webinar_id) ? $webinar_id : '',
						'input_get'              => isset($input_get) ? $input_get : '',
						'webinar_date'           => isset($webinar_data->webinar_date) ? $webinar_data->webinar_date : '',
						'lead_timezone'          => isset($leadinfo->lead_timezone) ? $leadinfo->lead_timezone : '',
						'webinar_timezone'       => isset($webinar_data->webinar_timezone) ? $webinar_data->webinar_timezone : '',
						'auto_replay'            => isset($webinar_data->auto_replay) ? $webinar_data->auto_replay : '',
						'date_picked_and_live'   => isset($leadinfo->date_picked_and_live) ? $leadinfo->date_picked_and_live : '',
						'replay_cd_date'         => isset($webinar_data->replay_cd_date) ? $webinar_data->replay_cd_date : '',
						'replay_optional'        => isset($webinar_data->replay_optional) ? $webinar_data->replay_optional : '',
						'cd_months'              => isset($webinar_data->cd_months) ? $webinar_data->cd_months : '',
						'cd_weeks'               => isset($webinar_data->cd_weeks) ? $webinar_data->cd_weeks : '',
						'cd_days'                => isset($webinar_data->cd_days) ? $webinar_data->cd_days : '',
						'cd_hours'               => isset($webinar_data->cd_hours) ? $webinar_data->cd_hours : '',
						'cd_minutes'             => isset($webinar_data->cd_minutes) ? $webinar_data->cd_minutes : '',
						'cd_seconds'             => isset($webinar_data->cd_seconds) ? $webinar_data->cd_seconds : '',
						'webinar_source_toggle'  => isset($webinar_data->webinar_source_toggle) ? $webinar_data->webinar_source_toggle : '',
						'webinar_iframe_source'  => isset($webinar_data->webinar_iframe_source) ? $webinar_data->webinar_iframe_source : '',
						'auto_action'            => isset($webinar_data->auto_action) ? $webinar_data->auto_action : '',
						'auto_action_time'       => isset($webinar_data->auto_action_time) ? $webinar_data->auto_action_time : '',
						'auto_action_time_end'   => isset($webinar_data->auto_action_time_end) ? $webinar_data->auto_action_time_end : '',
						'auto_action_max_width'	 => isset($webinar_data->auto_action_max_width) ? $webinar_data->auto_action_max_width : '',
						'auto_action_transparency'=> isset($webinar_data->auto_action_transparency) ? $webinar_data->auto_action_transparency : '0',
						'additional_autoactions' => isset($webinar_data->additional_autoactions) ? maybe_unserialize($webinar_data->additional_autoactions) : '',
						'replay_order_time'      => isset($webinar_data->replay_order_time) ? $webinar_data->replay_order_time : '',
						'is_auto_login_enabled'  => $is_auto_login_enabled,
						'is_user_logged_in'      => $is_user_logged_in,
						'webinarignition_page'   => $webinarignition_page,
						'wp_timezone_string'     => wp_timezone_string(),
						'current_time'           => current_time('mysql'),
						'webinar_timezone_offset'=> get_option('gmt_offset'),
						'webinar_is_multiple_cta_enabled'=>WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled($webinar_data)
				)
		);

		if ( isset($webinar_data->custom_replay_js) && ! empty( $webinar_data->custom_replay_js ) ) {
			wp_add_inline_script( 'webinarignition_cookie_js', '(function ($) {' . $webinar_data->custom_replay_js . '})(jQuery);' );
		}

		if ( webinarignition_should_use_videojs( $webinar_data ) ) {
			wp_enqueue_script( 'webinarignition_video_js' );
		}

		/** ====================================
		 *  FOOTER JS
			==================================== */
		wp_enqueue_script( 'webinarignition_before_footer_js' );

		if ( 'hide' !== trim($webinar_data->webinar_qa) ) {
			wp_add_inline_script( 'webinarignition_before_footer_js',
				webinarignition_inline_js_file( array(
					WEBINARIGNITION_PATH . 'inc/lp/partials/fb_share_js.php',
					WEBINARIGNITION_PATH . 'inc/lp/partials/tw_share_js.php',
				), $webinar_data),
				'before'
			);
		}

		wp_enqueue_script( 'webinarignition_after_footer_js' );

		$after_footer_js = array( );

		if ( webinarignition_is_auto( $webinar_data ) ) {
			wp_enqueue_script( 'webinarignition_auto_video_inline_js' );
			$lead_id = !empty($leadinfo->ID) ? $leadinfo->ID : '';
			$is_auto_login_enabled = absint(get_option('webinarignition_registration_auto_login', 1)) == 1;
			$is_user_logged_in = is_user_logged_in();
			$is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
			$nonce = wp_create_nonce('webinarignition_mark_lead_status');
			$webinar_id = $webinar_data->id;
			$auto_redirect_url = WebinarignitionManager::webinarignition_get_auto_redirect_url($webinar_data);
			$auto_redirect_delay = isset($webinar_data->auto_redirect_delay) ? absint($webinar_data->auto_redirect_delay) : 0;
			$individual_offset = !empty($individual_offset) ? $individual_offset : 0;
			$lid = !empty($_GET['lid']) ? $_GET['lid'] : '';
			$auto_video_length = function_exists( 'wi_live_room_evergreen_length_minutes' ) ? wi_live_room_evergreen_length_minutes( $webinar_data ) * 60 * 1000 : ( !empty($webinar_data->auto_video_length) ? (int) $webinar_data->auto_video_length * 60 * 1000 : 0 );
			$should_use_videojs = webinarignition_should_use_videojs($webinar_data);
			$languages = array(
					"Video Player" => esc_html__('Video Player', 'webinar-ignition'),
					"Play" => esc_html__('Play', 'webinar-ignition'),
					"Pause" => esc_html__('Pause', 'webinar-ignition'),
					"Replay" => esc_html__('Replay', 'webinar-ignition'),
					"Current Time" => esc_html__('Current Time', 'webinar-ignition'),
					"Duration" => esc_html__('Duration', 'webinar-ignition'),
					"Remaining Time" => esc_html__('Remaining Time', 'webinar-ignition'),
					"LIVE" => esc_html__('LIVE', 'webinar-ignition'),
					"Seek to live, currently behind live" => esc_html__('Seek to live, currently behind live', 'webinar-ignition'),
					"Seek to live, currently playing live" => esc_html__('Seek to live, currently playing live', 'webinar-ignition'),
					"Loaded" => esc_html__('Loaded', 'webinar-ignition'),
					"Progress" => esc_html__('Progress', 'webinar-ignition'),
					"Fullscreen" => esc_html__('Fullscreen', 'webinar-ignition'),
					"Non-Fullscreen" => esc_html__('Exit Fullscreen', 'webinar-ignition'),
					"Mute" => esc_html__('Mute', 'webinar-ignition'),
				"Unmute" => esc_html__('Audio On', 'webinar-ignition'),
				"Audio Player" => esc_html__('Audio Player', 'webinar-ignition'),
				"Caption Settings Dialog" => esc_html__('Caption Settings Dialog', 'webinar-ignition'),
				"Close" => esc_html__('Close', 'webinar-ignition'),
				"Descriptions" => esc_html__('Descriptions', 'webinar-ignition'),
				"Text" => esc_html__('Text', 'webinar-ignition'),
				"White" => esc_html__('White', 'webinar-ignition'),
				"Black" => esc_html__('Black', 'webinar-ignition'),
				"Red" => esc_html__('Red', 'webinar-ignition'),
				"Green" => esc_html__('Green', 'webinar-ignition'),
				"Blue" => esc_html__('Blue', 'webinar-ignition'),
				"Yellow" => esc_html__('Yellow', 'webinar-ignition'),
				"Magenta" => esc_html__('Magenta', 'webinar-ignition'),
				"Cyan" => esc_html__('Cyan', 'webinar-ignition'),
					"Background" => esc_html__('Background', 'webinar-ignition'),
					"Window" => esc_html__('Window', 'webinar-ignition'),
					"Opacity" => esc_html__('Opacity', 'webinar-ignition'),
					"Slider" => /* translators: Video player control — the seek/scrub slider of the player, not a rotating element. */ esc_html__('Slider', 'webinar-ignition'),
					"Volume Level" => esc_html__('Volume Level', 'webinar-ignition'),
					"Subtitles" => esc_html__('Subtitles', 'webinar-ignition'),
					"Captions" => esc_html__('Captions', 'webinar-ignition'),
					"Chapters" => esc_html__('Chapters', 'webinar-ignition'),
					"Close Modal Dialog" => esc_html__('Close Modal Dialog', 'webinar-ignition'),
					"Descriptions off" => esc_html__('Descriptions off', 'webinar-ignition'),
					"Captions off" => esc_html__('Captions off', 'webinar-ignition'),
					"Audio Track" => esc_html__('Audio Track', 'webinar-ignition'),
					"You aborted the media playback" => esc_html__('You aborted the media playback', 'webinar-ignition'),
					"A network error caused the media download to fail part-way." => esc_html__('A network error caused the media download to fail part-way.', 'webinar-ignition'),
					"The media could not be loaded, either because the server or network failed or because the format is not supported." => esc_html__('The media could not be loaded, either because the server or network failed or because the format is not supported.', 'webinar-ignition'),
					"No compatible source was found for this media." => esc_html__('No compatible source was found for this media.', 'webinar-ignition'),
					"The media is encrypted and we do not have the keys to decrypt it." => esc_html__('The media is encrypted and we do not have the keys to decrypt it.', 'webinar-ignition'),
					"Play Video" => esc_html__('Play Video', 'webinar-ignition'),
					"Close" => esc_html__('Close', 'webinar-ignition')
			);

			wp_localize_script('webinarignition_auto_video_inline_js', 'webinarParams', array(
					'ajaxurl' => admin_url('admin-ajax.php'),
					'is_auto_login_enabled' => $is_auto_login_enabled,
					'is_preview_page' => $is_preview_page,
					'lead_id' => $lead_id,
					'webinar_id' => $webinar_id,
					'nonce' => $nonce,
					'auto_redirect_url' => $auto_redirect_url,
					'auto_redirect_delay' => $auto_redirect_delay,
					'individual_offset' => $individual_offset,
					'lid' => $lid,
					'is_user_logged_in' => $is_user_logged_in,
					'auto_video_length' => $auto_video_length,
					'should_use_videojs' => $should_use_videojs,
					'languages' => $languages
			));
		}

		$webinar_data           = ! empty( $webinar_data ) ? $webinar_data : get_query_var( 'webinar_data' );
		$webinarignition_page   = ! empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' );
		$webinar_type           = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
		$tracking_tags_settings = isset( $webinar_data->tracking_tags ) ? $webinar_data->tracking_tags : array();
		$lead_id                = ! empty( $leadinfo->ID ) ? $leadinfo->ID : '';

		if ( function_exists( 'wi_enqueue_live_host_cta_frontend_assets' ) && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
			wi_enqueue_live_host_cta_frontend_assets( $webinar_data, $lead_id, 'webinar', ! empty( $leadinfo ) ? $leadinfo : null );
			if ( ! wp_script_is( 'webinarignition_webinar_modern_js', 'enqueued' ) ) {
				wp_enqueue_style( 'webinarignition_webinar_modern' );
				wp_enqueue_script( 'webinarignition_webinar_modern_js' );
				wp_enqueue_script( 'webinarignition_backup_js' );
			}
		}

		$is_replay_page = 'replay_custom' === $webinarignition_page || 'preview-replay' === $webinarignition_page || 'replay_page' === $webinarignition_page;

		$additional_autoactions_js = array();

		if ( 'evergreen' === $webinar_type ) {
			if ( 'time' === trim($webinar_data->auto_action) && ( ! empty( $webinar_data->webinar_iframe_source ) || ! empty( $webinar_data->auto_video_url ) || ! empty( $webinar_data->auto_video_url2 ) || ! empty( $webinar_data->webinar_youtube_url ) ) ) {
					
					$cta_position_default = 'outer';
					$cta_position_allowed = 'outer';
					$cta_position_overlay_allowed = 'overlay';

					$additional_autoactions = array();

				if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && ! empty( $webinar_data->additional_autoactions ) ) {
						$additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
				}

				if (
					!empty($webinar_data->auto_action_time)
					// && !empty($webinar_data->auto_action_time_end)
					&& (
						!empty($webinar_data->auto_action_copy)
						|| (!empty($webinar_data->auto_action_btn_copy) && !empty($webinar_data->auto_action_url))
					)
				) {
					$webinar_main_auto_action = [
						'auto_action_time' => $webinar_data->auto_action_time,
						'auto_action_time_end' => '',
						'auto_action_copy' => '',
						'auto_action_btn_copy' => '',
						'auto_action_url' => '',
						'replay_order_color' => '#6BBA40',
					];
		
					if (!empty($webinar_data->auto_action_time_end)) {
						$webinar_main_auto_action['auto_action_time_end'] = $webinar_data->auto_action_time_end;
					}
		
					if (!empty($webinar_data->replay_order_color)) {
						$webinar_main_auto_action['replay_order_color'] = $webinar_data->replay_order_color;
					}
		
					if (!empty($webinar_data->auto_action_copy)) {
						$webinar_main_auto_action['auto_action_copy'] = $webinar_data->auto_action_copy;
					}
		
					if (!empty($webinar_data->auto_action_btn_copy) && !empty($webinar_data->auto_action_url)) {
						$webinar_main_auto_action['auto_action_btn_copy'] = $webinar_data->auto_action_btn_copy;
						$webinar_main_auto_action['auto_action_url'] = $webinar_data->auto_action_url;
					}
		
					if (!empty($webinar_data->cta_position) ) {
						$cta_position_default = $webinar_data->cta_position;
					}
		
					if ($cta_position_default === $cta_position_allowed) {
						$webinar_main_auto_action['cta_position'] = 'outer';
					} else {
						$webinar_main_auto_action['cta_position'] = 'overlay';
					}
		
					if(is_array($additional_autoactions) && !empty($additional_autoactions)) {
						$additional_autoactions = array_merge([$webinar_main_auto_action], $additional_autoactions);
					} else {
						$additional_autoactions[] = $webinar_main_auto_action;
					}
		
				}
				ksort($additional_autoactions);

				foreach ($additional_autoactions as $index => $additional_autoaction) {
					$cta_position = $cta_position_default;

					if (!empty($additional_autoaction['cta_position'])) {
						$cta_position = $additional_autoaction['cta_position'];
					}

					if (!empty($additional_autoaction['auto_action_time'])) {
						$auto_action_time_array = explode(':', $additional_autoaction['auto_action_time']);
						$delay = 10;

						if (!empty($auto_action_time_array[0])) $delay = $delay + ($auto_action_time_array[0] * 60000);
						if (!empty($auto_action_time_array[1])) $delay = $delay + (absint($auto_action_time_array[1]) * 1000);
						$start_delay = $delay;
						if ($start_delay > 10) $start_delay = $start_delay + 1000;

						if (empty($additional_autoaction['auto_action_time_end'])) {
							$delay = 0;
						} else {
							$auto_action_time_array = explode(':', $additional_autoaction['auto_action_time_end']);
							$delay = 0;
							if (!empty($auto_action_time_array[0])) $delay = $delay + ($auto_action_time_array[0] * 60000);
							if (!empty($auto_action_time_array[1])) $delay = $delay + ($auto_action_time_array[1] * 1000);
						}

						$end_delay = $delay;
						if ($end_delay > 0) $end_delay = $end_delay + 1000;
						$cta_index = 'additional-' . $index;

						$additional_autoactions_js[] = [
							'index' => $index,
							'end_delay' => $end_delay,
							'start_delay' => $start_delay,
							'is_videojs' => webinarignition_should_use_videojs( $webinar_data ),
						];
					}
				}
			}
		}
		
		$globalOffset = 0;
		if ('evergreen' !== $webinar_type) { // live webinar
			$timeStampNow          = time();
			$date_picked_timestamp = 0;
			if ( class_exists( 'WiEventSchedule' ) ) {
				$wi_dt_sc1 = WiEventSchedule::from_campaign_live( $webinar_data );
				$date_picked_timestamp = $wi_dt_sc1 ? $wi_dt_sc1->getTimestamp() : 0;
			} else {
				$webinarDateTime   = $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time;
				$date_picked       = DateTime::createFromFormat( 'm-d-Y H:i', $webinarDateTime, new DateTimeZone( $webinar_data->webinar_timezone ) );
				$date_picked_timestamp = $date_picked ? $date_picked->getTimestamp() : 0;
			}
			$too_late_lockout_minutes   = !empty( $webinar_data->too_late_lockout_minutes ) ? (int) $webinar_data->too_late_lockout_minutes * 60 : 3600;
			$offset = $timeStampNow - $date_picked_timestamp;
	
			if (0 > $offset) $offset = 0;
	
			if (!empty($offset)) {
				$globalOffset = $offset * 1000;
			}
		}

		$tracking_tags_timeouts = array();

		if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && ! empty( $lead_id ) && ! empty( $tracking_tags_settings ) && ! $is_replay_page ) {
				foreach ( $tracking_tags_settings as $tracking_tag ) {
						if ( empty( $tracking_tag['time'] ) || empty( $tracking_tag['name'] ) ) {
								continue;
						}

						$time  = $tracking_tag['time'];
						$name  = $tracking_tag['name'];
						$slug  = empty( $tracking_tag['slug'] ) ? '' : $tracking_tag['slug'];
						$pixel = empty( $tracking_tag['pixel'] ) ? '' : $tracking_tag['pixel'];

						$timedActionArray = explode( ':', $time );
						$minutes          = $timedActionArray[0];

						if ( ! is_numeric( $minutes ) ) {
								$minutes = 0;
						} else {
								$minutes = (int) $minutes;
						}

						$seconds = 0;

						if ( ! empty( $timedActionArray[1] ) ) {
								$seconds = $timedActionArray[1];

								if ( ! is_numeric( $seconds ) ) {
										$seconds = 0;
								} else {
										$seconds = (int) $seconds;
								}
						}

						$timedAction = ( $minutes * 60 ) + $seconds;

						if ( empty( $timedAction ) ) {
								continue;
						}

						$timedAction = $timedAction * 1000;

						$time_array = array(
								'timeout' => $timedAction,
								'time'    => $time,
								'name'    => $name,
								'slug'    => $slug,
						);

						if ( ! empty( $pixel ) ) {
								$time_array['pixel'] = $pixel;
						}

						$tracking_tags_timeouts[] = $time_array;
				}
		}
		
		wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array(
			'autoVideoLength' 		=> isset( $webinar_data->auto_video_length ) ? absint( $webinar_data->auto_video_length ) : 0,
			'ajaxurl' 				=> admin_url( 'admin-ajax.php' ),
			'additionalAutoactions' => $additional_autoactions_js,
			'additionalCTA'         => maybe_unserialize($webinar_data->additional_autoactions),
			'trackingTags'			=> $tracking_tags_timeouts,
			'leadId' 				=> esc_html( $lead_id ),
			'webinarType' 			=> esc_html( $webinar_type ),
			'webinarId' 			=> absint( $webinar_id ),
			'webinar'               => function_exists( 'wi_strip_private_campaign_fields' ) ? wi_strip_private_campaign_fields( $webinar_data ) : $webinar_data,
			'globalOffset'          => $globalOffset,
            'nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
			'l10n'                  => array(
				'phoneInvalid' => esc_html__( 'Please check your phone number and try again.', 'webinar-ignition' ),
			),
		));
		wp_add_inline_script( 'webinarignition_after_footer_js',
			webinarignition_inline_js_file( $after_footer_js, $webinar_data ),
			'before'
		);
		wp_enqueue_script( 'webinarignition_webinar_shared_js' );

		// TODO: Investigate why following localize script not wokring on "webinarignition_webinar_shared_js" handle,
		// assignining it to "jquery" instead to make it work
		wp_localize_script( 'webinarignition_webinar_shared_js', 'wiJsObj', array(
			'ajaxurl'       => admin_url( 'admin-ajax.php' ),
			'someWrong'     => __( 'Something went wrong', 'webinar-ignition' ),
			'hideOffer'     => __( 'Hide offer', 'webinar-ignition' ),
		) );
	}

	public static function webinarignition_enqueue_countdown_page_script( $webinar_data ) {
		extract( webinarignition_get_countdown_templates_vars( $webinar_data ) );//phpcs:ignore

		// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
		if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
			wp_enqueue_style( 'webinarignition_font-awesome' );
		}

		if ( empty( $webinar_data->custom_templates_styles ) || 'off' !== $webinar_data->custom_templates_styles ) {
			wp_enqueue_style( 'webinarignition_countdown' );
			wp_enqueue_style( 'webinarignition_main_template' );
			wp_add_inline_style( 'webinarignition_main_template',
				webinarignition_inline_css_file( WEBINARIGNITION_PATH . 'inc/lp/css/webinar_css.php', $webinar_data )
			);
		}

		// <head> js 
		wp_enqueue_script( 'webinarignition_cookie_js' );
		if (webinarignition_is_auto( $webinar_data )) {
			if ($leadinfo && isset($leadinfo->date_picked_and_live)) {
				$livedate = explode(' ', (string) $leadinfo->date_picked_and_live);
				$expire = isset( $livedate[0] ) ? $livedate[0] : '';
				$ex_date = false !== strpos($expire, '-') ? explode('-', $expire) : explode('/', $expire);
				$ex_year = isset( $ex_date[0] ) ? $ex_date[0] : null;
				$ex_month = isset( $ex_date[1] ) ? (int) $ex_date[1] : null;
				$ex_day = isset( $ex_date[2] ) ? $ex_date[2] : null;
			} else {
				$ex_year = null;
				$ex_month = null;
				$ex_day = null;
			}
		} else {
			$expire = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
			$ex_date = false !== strpos($expire, '-') ? explode('-', $expire) : explode('/', $expire);
			$ex_year = isset( $ex_date[2] ) ? $ex_date[2] : null;
			$ex_month = isset( $ex_date[0] ) ? (int) $ex_date[0] : null;
			$ex_day = isset( $ex_date[1] ) ? $ex_date[1] : null;
		}
		

		$time = webinarignition_is_auto( $webinar_data ) && isset($livedate[1]) ? $livedate[1] : (isset($webinar_data->webinar_start_time) ? $webinar_data->webinar_start_time : 'default_value');
		$time = gmdate( 'H:i', strtotime( (string) $time ) );
		$ex_time = explode( ':', $time );
		$ex_hr = isset( $ex_time[0] ) ? $ex_time[0] : '0';
		$ex_min = isset( $ex_time[1] ) ? $ex_time[1] : '0';
		$ex_sec = '00';
		// Empty webinar_timezone or missing lead (AUTO) makes DateTimeZone::__construct throw (PHP 8+).
		$tz_candidate = '';
		if ( webinarignition_is_auto( $webinar_data ) ) {
			if ( is_object( $leadinfo ) && ! empty( $leadinfo->lead_timezone ) ) {
				$tz_candidate = (string) $leadinfo->lead_timezone;
			} elseif ( function_exists( 'webinarignition_get_webinar_timezone' ) ) {
				$tz_candidate = (string) webinarignition_get_webinar_timezone( $webinar_data, null, is_object( $leadinfo ) ? $leadinfo : null );
			}
		} else {
			$tz_candidate = isset( $webinar_data->webinar_timezone ) ? trim( (string) $webinar_data->webinar_timezone ) : '';
			if ( '' === $tz_candidate && function_exists( 'webinarignition_get_webinar_timezone' ) ) {
				$tz_candidate = (string) webinarignition_get_webinar_timezone( $webinar_data, null, is_object( $leadinfo ) ? $leadinfo : null );
			}
		}
		if ( '' === trim( $tz_candidate ) && function_exists( 'wp_timezone_string' ) ) {
			$tz_candidate = (string) wp_timezone_string();
		}
		if ( '' === trim( $tz_candidate ) ) {
			$tz_candidate = 'UTC';
		}
		try {
			$tz = new DateTimeZone( $tz_candidate );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		$utc_offset = $tz->getOffset( new DateTime() ) / 3600;

		$webinar_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
		if ( is_null( $webinar_url ) || '' === (string) $webinar_url ) {
			$webinar_url = 'default_url';
		}
		$lead_id = '';
		if ( is_array( $input_get ) && isset( $input_get['lid'] ) ) {
			$lead_id = sanitize_text_field( $input_get['lid'] );
		} else {
			$lead_id = 'default_value';
		}
		if ( function_exists( 'wi_build_room_query_args' ) && 'default_url' !== $webinar_url ) {
			$_wi_room_cid = ! empty( $webinar_data->id ) ? (int) $webinar_data->id : 0;
			$webinar_url  = add_query_arg( wi_build_room_query_args( $_wi_room_cid, 'live', (string) $lead_id, false ), $webinar_url );
		} else {
			// WI_LEGACY_ROOM_QUERY: accepted until WI_LEGACY_ROOM_QUERY_UNTIL — delete after.
			$webinar_url = add_query_arg( array( 'live' => '', 'lid' => $lead_id, 'watch_type' => 'live' ), $webinar_url );
		}
		if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) ) {
			$webinar_url = add_query_arg( md5( $webinar_data->paid_code ), '', $webinar_url );
		}
		$labels = array(
			__( 'Years', 'webinar-ignition' ),
			 __( 'Months', 'webinar-ignition' ),
			 __( 'Weeks', 'webinar-ignition' ),
			 __( 'Days', 'webinar-ignition' ),
			 __( 'Hours', 'webinar-ignition' ),
			 __( 'Minutes', 'webinar-ignition' ),
			 __( 'Seconds', 'webinar-ignition' ),
		);
	
	$labels1 = array(
			__( 'Year', 'webinar-ignition' ),
			 __( 'Month', 'webinar-ignition' ),
			 __( 'Week', 'webinar-ignition' ),
			 __( 'Day', 'webinar-ignition' ),
			 __( 'Hour', 'webinar-ignition' ),
			 __( 'Minute', 'webinar-ignition' ),
			 __( 'Second', 'webinar-ignition' ),
	);
	
	wp_localize_script(
			'webinarignition_after_footer_js',
			'webinarData',
			array(
					'webinar_date'      => $webinar_data->webinar_date,
					'utc_offset'        => $utc_offset,
					'ex_year'           => $ex_year,
					'ex_month'          => $ex_month,
					'ex_day'            => $ex_day,
					'ex_hr'             => $ex_hr,
					'ex_min'            => $ex_min,
					'ex_sec'            => $ex_sec,
					'is_preview'        => $is_preview,
					'webinar_url'       => $webinar_url,
					'admin_ajax_url'    => admin_url( 'admin-ajax.php' ),
					'ajax_nonce'        => wp_create_nonce( 'webinarignition_ajax_nonce' ),
					'webinar_id'        => $webinar_data->id,
					'paid_status'       => $webinar_data->paid_status,
					'paid_webinar_url'  => isset($webinar_data->paid_webinar_url) ? $webinar_data->paid_webinar_url : '',
					'labels'            => $labels,
					'labels1'           => $labels1,
			)
	);

		// Footer JS
		wp_enqueue_script( 'webinarignition_after_footer_js' );
		
	}

	public static function webinarignition_enqueue_webinar_page_script( $webinar_data ) {
		$template_vars = (array) webinarignition_get_webinar_templates_vars( $webinar_data );
		extract( $template_vars );//phpcs:ignore

		// #FAFREE: FA only on HC/legacy surfaces; GB/native + SC-custom pages render inline SVG.
		if ( self::fa3_is_legacy_hc( (int) $webinar_data->id ) ) {
			wp_enqueue_style( 'webinarignition_font-awesome' );
		}

		if ( empty( $webinar_data->custom_templates_styles ) || 'off' !== $webinar_data->custom_templates_styles ) {
			wp_enqueue_style( 'webinarignition_main_template' );
		}

		if ( webinarignition_should_use_videojs( $webinar_data ) ) {
			wp_enqueue_style( 'webinarignition_video_css' );
		}

		wp_enqueue_style( 'webinarignition_head_style_after' );

		if ( ! empty( $webinar_data->custom_webinar_css ) ) {
			wp_add_inline_style( 'webinarignition_head_style_after', esc_html( $webinar_data->custom_webinar_css ) );
		}
		if ( function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
			wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_head_style_after' );
		}

		wp_enqueue_style( 'webinarignition_webinar_shared' );
		
		wp_enqueue_script( 'webinarignition_cookie_js' );

		if ( ! empty( $webinar_data->custom_webinar_js ) ) {
			$custom_webinar_js = $webinar_data->custom_webinar_js;
			wp_add_inline_script( 'webinarignition_cookie_js', '(function ($) {' . $custom_webinar_js . '})(jQuery);' );
		}

		wp_enqueue_script( 'webinarignition_polling_js' );
		wp_enqueue_script( 'webinarignition_updater_js' );

		if ( webinarignition_should_use_videojs( $webinar_data ) ) {
			wp_enqueue_script( 'webinarignition_video_js' );
		}

		$webinar_cta_by_position = WebinarignitionManager::webinarignition_get_webinar_cta_by_position( $webinar_data );

		if ( ! empty( $webinar_cta_by_position['overlay'] ) ) {
			wp_enqueue_script( 'webinarignition_webinar_cta_js' );
			wp_enqueue_script( 'webinarignition_webinar_modern_js' );
			wp_enqueue_script( 'webinarignition_backup_js' );
			
		}

		wp_enqueue_script( 'webinarignition_after_footer_js' );

		$after_footer_js = array(
			WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/webinar_inline_js.php',
		);
		$webinar_data           = ! empty( $webinar_data ) ? $webinar_data : get_query_var( 'webinar_data' );
		$webinarignition_page   = ! empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' );
		$webinar_type           = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
		$tracking_tags_settings = isset( $webinar_data->tracking_tags ) ? $webinar_data->tracking_tags : array();
		$lead_id                = ! empty( $leadinfo->ID ) ? $leadinfo->ID : '';

		$is_replay_page = 'replay_custom' === $webinarignition_page || 'preview-replay' === $webinarignition_page || 'replay_page' === $webinarignition_page;

		$additional_autoactions_js = array();

		if ( 'evergreen' === $webinar_type ) {
			if ( 'time' === trim($webinar_data->auto_action) && ( ! empty( $webinar_data->webinar_iframe_source ) || ! empty( $webinar_data->auto_video_url ) || ! empty( $webinar_data->auto_video_url2 ) || ! empty( $webinar_data->webinar_youtube_url ) ) ) {
					
					$cta_position_default = 'outer';
					$cta_position_allowed = 'outer';
					$cta_position_overlay_allowed = 'overlay';

					$additional_autoactions = array();

				if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && ! empty( $webinar_data->additional_autoactions ) ) {
						$additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
				}

				if (
					!empty($webinar_data->auto_action_time)
					// && !empty($webinar_data->auto_action_time_end)
					&& (
						!empty($webinar_data->auto_action_copy)
						|| (!empty($webinar_data->auto_action_btn_copy) && !empty($webinar_data->auto_action_url))
					)
				) {
					$webinar_main_auto_action = [
						'auto_action_time' => $webinar_data->auto_action_time,
						'auto_action_time_end' => '',
						'auto_action_copy' => '',
						'auto_action_btn_copy' => '',
						'auto_action_url' => '',
						'replay_order_color' => '#6BBA40',
					];
		
					if (!empty($webinar_data->auto_action_time_end)) {
						$webinar_main_auto_action['auto_action_time_end'] = $webinar_data->auto_action_time_end;
					}
		
					if (!empty($webinar_data->replay_order_color)) {
						$webinar_main_auto_action['replay_order_color'] = $webinar_data->replay_order_color;
					}
		
					if (!empty($webinar_data->auto_action_copy)) {
						$webinar_main_auto_action['auto_action_copy'] = $webinar_data->auto_action_copy;
					}
		
					if (!empty($webinar_data->auto_action_btn_copy) && !empty($webinar_data->auto_action_url)) {
						$webinar_main_auto_action['auto_action_btn_copy'] = $webinar_data->auto_action_btn_copy;
						$webinar_main_auto_action['auto_action_url'] = $webinar_data->auto_action_url;
					}
		
					if (!empty($webinar_data->cta_position) ) {
						$cta_position_default = $webinar_data->cta_position;
					}
		
					if ($cta_position_default === $cta_position_allowed) {
						$webinar_main_auto_action['cta_position'] = 'outer';
					} else {
						$webinar_main_auto_action['cta_position'] = 'overlay';
					}
		
					if(is_array($additional_autoactions) && !empty($additional_autoactions)) {
						$additional_autoactions = array_merge([$webinar_main_auto_action], $additional_autoactions);
					} else {
						$additional_autoactions[] = $webinar_main_auto_action;
					}
		
				}
				ksort($additional_autoactions);

				foreach ($additional_autoactions as $index => $additional_autoaction) {
					$cta_position = $cta_position_default;

					if (!empty($additional_autoaction['cta_position'])) {
						$cta_position = $additional_autoaction['cta_position'];
					}

					if (!empty($additional_autoaction['auto_action_time'])) {
						$auto_action_time_array = explode(':', $additional_autoaction['auto_action_time']);
						$delay = 10;

						if (!empty($auto_action_time_array[0])) $delay = $delay + ($auto_action_time_array[0] * 60000);
						if (!empty($auto_action_time_array[1])) $delay = $delay + (absint($auto_action_time_array[1]) * 1000);
						$start_delay = $delay;
						if ($start_delay > 10) $start_delay = $start_delay + 1000;

						if (empty($additional_autoaction['auto_action_time_end'])) {
							$delay = 0;
						} else {
							$auto_action_time_array = explode(':', $additional_autoaction['auto_action_time_end']);
							$delay = 0;
							if (!empty($auto_action_time_array[0])) $delay = $delay + ($auto_action_time_array[0] * 60000);
							if (!empty($auto_action_time_array[1])) $delay = $delay + ($auto_action_time_array[1] * 1000);
						}

						$end_delay = $delay;
						if ($end_delay > 0) $end_delay = $end_delay + 1000;
						$cta_index = 'additional-' . $index;

						$additional_autoactions_js[] = [
							'index' => $index,
							'end_delay' => $end_delay,
							'start_delay' => $start_delay,
							'is_videojs' => webinarignition_should_use_videojs( $webinar_data ),
						];
					}
				}
			}
		}
		
		$globalOffset = 0;
		if ('evergreen' !== $webinar_type) { // live webinar
			$timeStampNow          = time();
			$date_picked_timestamp = 0;
			if ( class_exists( 'WiEventSchedule' ) ) {
				$wi_dt_sc2 = WiEventSchedule::from_campaign_live( $webinar_data );
				$date_picked_timestamp = $wi_dt_sc2 ? $wi_dt_sc2->getTimestamp() : 0;
			} else {
				$date_picked = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
				if ( ! $date_picked ) {
					$date_picked = DateTime::createFromFormat( 'm-d-Y H:i', $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time, new DateTimeZone( $webinar_data->webinar_timezone ) );
				}
				$date_picked_timestamp = $date_picked ? $date_picked->getTimestamp() : 0;
			}
			$too_late_lockout_minutes   = !empty( $webinar_data->too_late_lockout_minutes ) ? (int) $webinar_data->too_late_lockout_minutes * 60 : 3600;
			$offset = $timeStampNow - $date_picked_timestamp;
	
			if (0 > $offset) $offset = 0;
	
			if (!empty($offset)) {
				$globalOffset = $offset * 1000;
			}
		}

		$tracking_tags_timeouts = array();

		if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && ! empty( $lead_id ) && ! empty( $tracking_tags_settings ) && ! $is_replay_page ) {
				foreach ( $tracking_tags_settings as $tracking_tag ) {
						if ( empty( $tracking_tag['time'] ) || empty( $tracking_tag['name'] ) ) {
								continue;
						}

						$time  = $tracking_tag['time'];
						$name  = $tracking_tag['name'];
						$slug  = empty( $tracking_tag['slug'] ) ? '' : $tracking_tag['slug'];
						$pixel = empty( $tracking_tag['pixel'] ) ? '' : $tracking_tag['pixel'];

						$timedActionArray = explode( ':', $time );
						$minutes          = $timedActionArray[0];

						if ( ! is_numeric( $minutes ) ) {
								$minutes = 0;
						} else {
								$minutes = (int) $minutes;
						}

						$seconds = 0;

						if ( ! empty( $timedActionArray[1] ) ) {
								$seconds = $timedActionArray[1];

								if ( ! is_numeric( $seconds ) ) {
										$seconds = 0;
								} else {
										$seconds = (int) $seconds;
								}
						}

						$timedAction = ( $minutes * 60 ) + $seconds;

						if ( empty( $timedAction ) ) {
								continue;
						}

						$timedAction = $timedAction * 1000;

						$time_array = array(
								'timeout' => $timedAction,
								'time'    => $time,
								'name'    => $name,
								'slug'    => $slug,
						);

						if ( ! empty( $pixel ) ) {
								$time_array['pixel'] = $pixel;
						}

						$tracking_tags_timeouts[] = $time_array;
				}
		}
		wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array(
			'autoVideoLength' 		=> isset( $webinar_data->auto_video_length ) ? absint( $webinar_data->auto_video_length ) : 0,
			'ajaxurl' 				=> admin_url( 'admin-ajax.php' ),
			'additionalAutoactions' => $additional_autoactions_js,
			'additionalCTA'         => maybe_unserialize($webinar_data->additional_autoactions),
			'trackingTags'			=> $tracking_tags_timeouts,
			'leadId' 				=> esc_html( $lead_id ),
			'webinarType' 			=> esc_html( $webinar_type ),
			'webinarId' 			=> absint( $webinar_id ),
			'webinar'               => function_exists( 'wi_strip_private_campaign_fields' ) ? wi_strip_private_campaign_fields( $webinar_data ) : $webinar_data,
			'globalOffset'          => $globalOffset,
            'nonce' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
			'l10n'                  => array(
				'phoneInvalid' => esc_html__( 'Please check your phone number and try again.', 'webinar-ignition' ),
			),
		));

		if ( webinarignition_is_auto( $webinar_data ) ) {
			wp_enqueue_script( 'webinarignition_auto_video_inline_js' );
			$lead_id = !empty($leadinfo->ID) ? $leadinfo->ID : '';
			$is_auto_login_enabled = absint(get_option('webinarignition_registration_auto_login', 1)) == 1;
			$is_user_logged_in = is_user_logged_in();
			$is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
			$nonce = wp_create_nonce('webinarignition_mark_lead_status');
			$webinar_id = $webinar_data->id;
			$auto_redirect_url = WebinarignitionManager::webinarignition_get_auto_redirect_url($webinar_data);
			$auto_redirect_delay = isset($webinar_data->auto_redirect_delay) ? absint($webinar_data->auto_redirect_delay) : 0;
			$individual_offset = !empty($individual_offset) ? $individual_offset : 0;
			$lid = !empty($_GET['lid']) ? $_GET['lid'] : '';
			$auto_video_length = function_exists( 'wi_live_room_evergreen_length_minutes' ) ? wi_live_room_evergreen_length_minutes( $webinar_data ) * 60 * 1000 : ( !empty($webinar_data->auto_video_length) ? (int) $webinar_data->auto_video_length * 60 * 1000 : 0 );
			$should_use_videojs = webinarignition_should_use_videojs($webinar_data);
			$languages = array(
					"Video Player" => esc_html__('Video Player', 'webinar-ignition'),
					"Play" => esc_html__('Play', 'webinar-ignition'),
					"Pause" => esc_html__('Pause', 'webinar-ignition'),
					"Replay" => esc_html__('Replay', 'webinar-ignition'),
					"Current Time" => esc_html__('Current Time', 'webinar-ignition'),
					"Duration" => esc_html__('Duration', 'webinar-ignition'),
					"Remaining Time" => esc_html__('Remaining Time', 'webinar-ignition'),
					"LIVE" => esc_html__('LIVE', 'webinar-ignition'),
					"Seek to live, currently behind live" => esc_html__('Seek to live, currently behind live', 'webinar-ignition'),
					"Seek to live, currently playing live" => esc_html__('Seek to live, currently playing live', 'webinar-ignition'),
					"Loaded" => esc_html__('Loaded', 'webinar-ignition'),
					"Progress" => esc_html__('Progress', 'webinar-ignition'),
					"Fullscreen" => esc_html__('Fullscreen', 'webinar-ignition'),
					"Non-Fullscreen" => esc_html__('Exit Fullscreen', 'webinar-ignition'),
					"Mute" => esc_html__('Mute', 'webinar-ignition'),
				"Unmute" => esc_html__('Audio On', 'webinar-ignition'),
				"Audio Player" => esc_html__('Audio Player', 'webinar-ignition'),
				"Caption Settings Dialog" => esc_html__('Caption Settings Dialog', 'webinar-ignition'),
				"Close" => esc_html__('Close', 'webinar-ignition'),
				"Descriptions" => esc_html__('Descriptions', 'webinar-ignition'),
				"Text" => esc_html__('Text', 'webinar-ignition'),
				"White" => esc_html__('White', 'webinar-ignition'),
				"Black" => esc_html__('Black', 'webinar-ignition'),
				"Red" => esc_html__('Red', 'webinar-ignition'),
				"Green" => esc_html__('Green', 'webinar-ignition'),
				"Blue" => esc_html__('Blue', 'webinar-ignition'),
				"Yellow" => esc_html__('Yellow', 'webinar-ignition'),
				"Magenta" => esc_html__('Magenta', 'webinar-ignition'),
				"Cyan" => esc_html__('Cyan', 'webinar-ignition'),
					"Background" => esc_html__('Background', 'webinar-ignition'),
					"Window" => esc_html__('Window', 'webinar-ignition'),
					"Opacity" => esc_html__('Opacity', 'webinar-ignition'),
					"Slider" => /* translators: Video player control — the seek/scrub slider of the player, not a rotating element. */ esc_html__('Slider', 'webinar-ignition'),
					"Volume Level" => esc_html__('Volume Level', 'webinar-ignition'),
					"Subtitles" => esc_html__('Subtitles', 'webinar-ignition'),
					"Captions" => esc_html__('Captions', 'webinar-ignition'),
					"Chapters" => esc_html__('Chapters', 'webinar-ignition'),
					"Close Modal Dialog" => esc_html__('Close Modal Dialog', 'webinar-ignition'),
					"Descriptions off" => esc_html__('Descriptions off', 'webinar-ignition'),
					"Captions off" => esc_html__('Captions off', 'webinar-ignition'),
					"Audio Track" => esc_html__('Audio Track', 'webinar-ignition'),
					"You aborted the media playback" => esc_html__('You aborted the media playback', 'webinar-ignition'),
					"A network error caused the media download to fail part-way." => esc_html__('A network error caused the media download to fail part-way.', 'webinar-ignition'),
					"The media could not be loaded, either because the server or network failed or because the format is not supported." => esc_html__('The media could not be loaded, either because the server or network failed or because the format is not supported.', 'webinar-ignition'),
					"No compatible source was found for this media." => esc_html__('No compatible source was found for this media.', 'webinar-ignition'),
					"The media is encrypted and we do not have the keys to decrypt it." => esc_html__('The media is encrypted and we do not have the keys to decrypt it.', 'webinar-ignition'),
					"Play Video" => esc_html__('Play Video', 'webinar-ignition'),
					"Close" => esc_html__('Close', 'webinar-ignition')
			);

			wp_localize_script('webinarignition_auto_video_inline_js', 'webinarParams', array(
					'ajaxurl' => admin_url('admin-ajax.php'),
					'is_auto_login_enabled' => $is_auto_login_enabled,
					'is_preview_page' => $is_preview_page,
					'lead_id' => $lead_id,
					'webinar_id' => $webinar_id,
					'nonce' => $nonce,
					'auto_redirect_url' => $auto_redirect_url,
					'auto_redirect_delay' => $auto_redirect_delay,
					'individual_offset' => $individual_offset,
					'lid' => $lid,
					'is_user_logged_in' => $is_user_logged_in,
					'auto_video_length' => $auto_video_length,
					'should_use_videojs' => $should_use_videojs,
					'languages' => $languages
			));
		}

		wp_add_inline_script( 'webinarignition_after_footer_js',
			webinarignition_inline_js_file( $after_footer_js, $webinar_data ),
			'before'
		);

		wp_enqueue_script( 'webinarignition_webinar_shared_js' );

		wp_localize_script( 'webinarignition_webinar_shared_js', 'wiJsObj', array(
			'ajaxurl'       => admin_url( 'admin-ajax.php' ),
			'someWrong'     => __( 'Something went wrong', 'webinar-ignition' ),
			'hideOffer'     => __( 'Hide offer', 'webinar-ignition' ),
		) );
	}

	private static function webinarignition_set_page_params( $webinarId, $page ) {
		global $webinarignition_shortcodes_options;

		$webinarignition_shortcodes_options[ $webinarId ]->thankyou = array();
		$webinarignition_shortcodes_options[ $webinarId ]->registration = array();
		$webinarignition_shortcodes_options[ $webinarId ]->webinar = array();

		$params_array = array(
			'assets' => $assets = WEBINARIGNITION_URL . 'inc/lp/',
		);

		if ( 'thankyou' === $page ) {
			$webinarignition_shortcodes_options[ $webinarId ]->thankyou = $params_array;
		} elseif ( 'registration' === $page ) {
			$webinarignition_shortcodes_options[ $webinarId ]->registration = $params_array;
		}
	}

	public static function webinarignition_get_dummy_lead( $webinar_data ) {
		$webinar_type = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
		$webinarId = $webinar_data->id;
		$wi_preview_tz = class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'webinar_display_tz' )
			? WiEventSchedule::webinar_display_tz( $webinar_data )->getName()
			: ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : wp_timezone_string() );

		if ( 'evergreen' === $webinar_type ) {
			$lead = array(
				'ID' => '11111',
				'app_id' => $webinarId,
				'name' => __( 'John Smith', 'webinar-ignition' ),
				'email' => __( 'john.smith@gmail.com', 'webinar-ignition' ),
				'phone' => '',
				'skype' => null,
				'created' => gmdate( 'F j, Y', time() - ( 60 * 60 * 1 ) ),
				'date_picked_and_live' => gmdate( 'Y-m-d H:i', time() + ( 60 * 60 * 6 ) ),
				'date_picked_and_live_check' => 'sent',
				'date_1_day_before' => gmdate( 'Y-m-d H:i', time() + ( 60 * 60 * 6 ) - ( 60 * 60 * 24 ) ),
				'date_1_day_before_check' => 'sent',
				'date_1_hour_before' => gmdate( 'Y-m-d H:i', time() + ( 60 * 60 * 6 ) - ( 60 * 60 * 1 ) ),
				'date_1_hour_before_check' => 'sent',
				'date_after_live' => gmdate( 'Y-m-d H:i', time() + ( 60 * 60 * 7 ) ),
				'date_after_live_check' => 'sent',
				'date_1_day_after' => gmdate( 'Y-m-d H:i', time() + ( 60 * 60 * 31 ) ),
				'date_1_day_after_check' => 'sent',
				'lead_timezone' => $wi_preview_tz,
				'lead_status' => 'complete',
				'event' => 'Yes',
				'replay' => 'No',
				'trk1' => 'Optin',
				'trk2' => null,
				'trk3' => '127.0.0.1',
				'trk4' => null,
				'trk5' => null,
				'trk6' => null,
				'trk7' => null,
				'trk8' => 'no',
				'trk9' => null,
				'lead_timezone' => $wi_preview_tz,
				'lead_browser_and_os' => null,
				'gdpr_data' => '',
				'hash_ID' => '',
			);
		} else {
			$lead = array(
				'ID' => '11111',
				'app_id' => $webinarId,
				'name' => __( 'John Smith', 'webinar-ignition' ),
				'email' => __( 'john.smith@gmail.com', 'webinar-ignition' ),
				'phone' => '',
				'skype' => null,
				'event' => 'No',
				'replay' => 'No',
				'trk1' => 'Optin',
				'trk2' => null,
				'trk3' => '127.0.0.1',
				'trk4' => null,
				'trk5' => null,
				'trk6' => null,
				'trk7' => null,
				'trk8' => null,
				'trk9' => null,
				'lead_browser_and_os' => null,
				'gdpr_data' => '',
				'hash_ID' => '',
				'created' => gmdate( 'F j, Y', time() - ( 60 * 60 * 1 ) ),
			);
		}//end if

		$object = new stdClass();
		foreach ( $lead as $key => $value ) {
			$object->$key = $value;
		}

		return $object;
	}
}

WebinarignitionPowerupsShortcodes::init();
