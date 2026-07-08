<?php
/**
 * Decode JSON-wrapped Gutenberg registration page content (AI import / export).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_registration_content_is_gutenberg_html' ) ) {
	/**
	 * @param string $content Raw post_content or template slot.
	 */
	function wi_registration_content_is_gutenberg_html( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return false;
		}
		$trim = ltrim( $content );
		return 0 === strpos( $trim, '<!-- wp:' );
	}
}

if ( ! function_exists( 'wi_registration_content_looks_json_encoded' ) ) {
	/**
	 * @param string $content Raw post_content or template slot.
	 */
	function wi_registration_content_looks_json_encoded( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return false;
		}
		if ( wi_registration_content_is_gutenberg_html( $content ) ) {
			return false;
		}
		$trim = ltrim( $content );
		if ( 0 === strpos( $trim, '"<!-- wp:' ) || 0 === strpos( $trim, '"\\u003C!-- wp:' ) ) {
			return true;
		}
		if ( false !== strpos( $content, '\\u003C!-- wp:' ) ) {
			return true;
		}
		if ( false !== strpos( $content, '\\"align\\"' ) ) {
			return true;
		}
		if ( false !== strpos( $content, '[wi_webinar_block id=\\"' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_decode_registration_page_content' ) ) {
	/**
	 * Unwrap one or more JSON string layers to Gutenberg HTML.
	 *
	 * @param string $raw Encoded export slot or broken post_content.
	 * @return string Decoded HTML or original when decode fails.
	 */
	function wi_decode_registration_page_content( $raw ) {
		if ( ! is_string( $raw ) || $raw === '' ) {
			return '';
		}
		if ( wi_registration_content_is_gutenberg_html( $raw ) ) {
			return $raw;
		}
		$content = $raw;
		for ( $i = 0; $i < 3; $i++ ) {
			if ( wi_registration_content_is_gutenberg_html( $content ) ) {
				break;
			}
			$decoded = json_decode( $content, true );
			if ( ! is_string( $decoded ) || $decoded === '' ) {
				break;
			}
			$content = $decoded;
		}
		return wi_registration_content_is_gutenberg_html( $content ) ? $content : $raw;
	}
}

if ( ! function_exists( 'wi_url_host_is_private_or_local' ) ) {
	/**
	 * @param string $host Parsed URL host.
	 * @return bool
	 */
	function wi_url_host_is_private_or_local( $host ) {
		$host = strtolower( trim( (string) $host ) );
		if ( $host === '' ) {
			return false;
		}
		if ( in_array( $host, array( 'localhost', '0.0.0.0', '::1', '[::1]' ), true ) ) {
			return true;
		}
		if ( preg_match( '/\.local$/', $host ) ) {
			return true;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_is_private_or_local_url' ) ) {
	/**
	 * @param string $url Absolute or relative URL string.
	 * @return bool
	 */
	function wi_is_private_or_local_url( $url ) {
		$url = trim( (string) $url );
		if ( $url === '' || ! preg_match( '#^https?://#i', $url ) ) {
			return false;
		}
		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['host'] ) ) {
			return false;
		}
		return wi_url_host_is_private_or_local( $parsed['host'] );
	}
}

if ( ! function_exists( 'wi_strip_private_urls_from_content' ) ) {
	/**
	 * Neutralize localhost/private URLs in HTML/shortcode attributes (AI import save path).
	 *
	 * @param string $content Gutenberg HTML or shortcode markup.
	 * @return string
	 */
	function wi_strip_private_urls_from_content( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return (string) $content;
		}
		$content = preg_replace_callback(
			'#((?:src|href|custom_video_url)\s*=\s*["\'])(https?://[^"\']+)(["\'])#i',
			static function ( $matches ) {
				if ( wi_is_private_or_local_url( $matches[2] ) ) {
					return $matches[1] . $matches[3];
				}
				return $matches[0];
			},
			$content
		);
		return preg_replace_callback(
			'#https?://[^\s"\'<>]+#i',
			static function ( $matches ) {
				return wi_is_private_or_local_url( $matches[0] ) ? '' : $matches[0];
			},
			$content
		);
	}
}

if ( ! function_exists( 'wi_sanitize_import_payload_private_urls' ) ) {
	/**
	 * Recursively strip private/local URL strings from AI/import JSON payloads.
	 *
	 * @param mixed $data Import array tree.
	 * @return mixed
	 */
	function wi_sanitize_import_payload_private_urls( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$data[ $key ] = wi_sanitize_import_payload_private_urls( $value );
			}
			return $data;
		}
		if ( is_string( $data ) && preg_match( '#^https?://#i', $data ) && wi_is_private_or_local_url( $data ) ) {
			return '';
		}
		return $data;
	}
}

if ( ! function_exists( 'wi_parse_campaign_import_json' ) ) {
	/**
	 * Parse AI/import JSON blob from create form (#importcode).
	 *
	 * @param string $importcode Raw POST importcode.
	 * @return array|null
	 */
	function wi_parse_campaign_import_json( $importcode ) {
		$clean = preg_replace( '/^\xEF\xBB\xBF/', '', trim( (string) $importcode ) );
		if ( $clean === '' ) {
			return null;
		}
		$clean = wp_unslash( $clean );
		$data  = json_decode( $clean, true );
		if ( is_array( $data ) ) {
			return wi_sanitize_import_payload_private_urls( $data );
		}
		if ( strlen( $clean ) >= 2 && $clean[0] === '"' && substr( $clean, -1 ) === '"' ) {
			$data = json_decode( substr( $clean, 1, -1 ), true );
			if ( is_array( $data ) ) {
				return wi_sanitize_import_payload_private_urls( $data );
			}
		}
		return null;
	}
}

if ( ! function_exists( 'wi_load_registration_php_template_content' ) ) {
	/**
	 * Load canonical PHP registration template markup (fallback when JSON decode fails).
	 *
	 * @param int $template_num 1–3.
	 * @return string
	 */
	function wi_load_registration_php_template_content( $template_num ) {
		$template_num = absint( $template_num );
		if ( $template_num < 1 || $template_num > 3 ) {
			return '';
		}
		$template_path = WEBINARIGNITION_PATH . 'templates/registration/template-' . $template_num . '.php';
		if ( ! file_exists( $template_path ) ) {
			return '';
		}
		ob_start();
		$webinar_id = '[WEBINAR_ID]';
		include $template_path;
		$template_content = ob_get_clean();
		$template_content = str_replace(
			'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_video_area" custom_video_url="" border="false"]\');',
			'[wi_webinar_block id="[WEBINAR_ID]" block="reg_video_area" custom_video_url="" border="false"]',
			$template_content
		);
		$template_content = str_replace(
			'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_main_headline"]\');',
			'[wi_webinar_block id="[WEBINAR_ID]" block="reg_main_headline"]',
			$template_content
		);
		$template_content = str_replace(
			'echo do_shortcode(\'[wi_webinar_block id="\' . [WEBINAR_ID] . \'" block="reg_optin_section" readonly="false"]\');',
			'[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" readonly="false"]',
			$template_content
		);
		$template_content = str_replace(
			'echo do_shortcode(\'[webinarignition_footer]\');',
			'[webinarignition_footer]',
			$template_content
		);
		return $template_content;
	}
}

if ( ! function_exists( 'wi_prepare_registration_page_content_for_save' ) ) {
	/**
	 * Decode import slot, replace webinar id placeholders, fallback to PHP template.
	 *
	 * @param string $encoded_content Export slot content.
	 * @param int    $campaign_id     Campaign id.
	 * @param int    $template_num    1–3.
	 * @return string Gutenberg HTML for post_content.
	 */
	function wi_prepare_registration_page_content_for_save( $encoded_content, $campaign_id, $template_num ) {
		$campaign_id = absint( $campaign_id );
		$imported    = wi_decode_registration_page_content( (string) $encoded_content );
		if ( ! wi_registration_content_is_gutenberg_html( $imported ) ) {
			$imported = wi_load_registration_php_template_content( $template_num );
		}
		if ( $imported === '' ) {
			return '';
		}
		$imported = preg_replace(
			'/(\[wi_webinar_block\b[^]]*?\bid=")(\d+)(")/',
			'${1}' . $campaign_id . '${3}',
			$imported
		);
		if ( function_exists( 'webinarignition_replace_wi_webinar_id_placeholders_in_content' ) ) {
			$imported = webinarignition_replace_wi_webinar_id_placeholders_in_content( $imported, $campaign_id );
		} else {
			$imported = str_replace( '[WEBINAR_ID]', (string) $campaign_id, $imported );
		}
		return wi_strip_private_urls_from_content( $imported );
	}
}

if ( ! function_exists( 'wi_apply_imported_registration_pages_content' ) ) {
	/**
	 * Write decoded Gutenberg HTML to registration pages and normalize option slots.
	 *
	 * @param int   $campaign_id                  Campaign id.
	 * @param array $imported_custom_pages        template_N arrays (by ref).
	 * @param int[] $created_registration_page_ids Page ids in template order.
	 */
	function wi_apply_imported_registration_pages_content( $campaign_id, &$imported_custom_pages, $created_registration_page_ids ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_array( $imported_custom_pages ) || ! is_array( $created_registration_page_ids ) ) {
			return;
		}
		foreach ( $created_registration_page_ids as $index => $page_id ) {
			$page_id      = absint( $page_id );
			$template_key = 'template_' . ( $index + 1 );
			$template_num = $index + 1;
			if ( $page_id < 1 || ! isset( $imported_custom_pages[ $template_key ] ) ) {
				continue;
			}
			$encoded = isset( $imported_custom_pages[ $template_key ]['content'] ) ? (string) $imported_custom_pages[ $template_key ]['content'] : '';
			$content = wi_prepare_registration_page_content_for_save( $encoded, $campaign_id, $template_num );
			if ( $content !== '' ) {
				$update = array(
					'ID'           => $page_id,
					'post_content' => $content,
				);
				if ( ! empty( $imported_custom_pages[ $template_key ]['title'] ) ) {
					$update['post_title'] = wp_strip_all_tags( (string) $imported_custom_pages[ $template_key ]['title'] );
				}
				wp_update_post( $update );
			}
			$imported_custom_pages[ $template_key ]['page_id'] = $page_id;
			if ( $content !== '' ) {
				$imported_custom_pages[ $template_key ]['content'] = wp_json_encode( $content );
			}
		}
	}
}

if ( ! function_exists( 'wi_repair_campaign_registration_pages' ) ) {
	/**
	 * Repair pages whose post_content is still JSON-encoded (AI import bug).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Number of pages fixed.
	 */
	function wi_repair_campaign_registration_pages( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return 0;
		}
		$slots = isset( $webinar_data->custom_registration_pages ) ? $webinar_data->custom_registration_pages : null;
		if ( is_object( $slots ) ) {
			$slots = json_decode( wp_json_encode( $slots ), true );
		}
		if ( ! is_array( $slots ) ) {
			$slots = array();
		}
		$page_ids = array();
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			$page_ids = array_map( 'absint', (array) $webinar_data->custom_registration_page );
		}
		$fixed = 0;
		foreach ( $page_ids as $idx => $page_id ) {
			$page_id = absint( $page_id );
			if ( $page_id < 1 ) {
				continue;
			}
			$post = get_post( $page_id );
			if ( ! $post || $post->post_type !== 'page' ) {
				continue;
			}
			if ( ! wi_registration_content_looks_json_encoded( $post->post_content ) ) {
				continue;
			}
			$template_key = 'template_' . ( $idx + 1 );
			$encoded      = isset( $slots[ $template_key ]['content'] ) ? (string) $slots[ $template_key ]['content'] : $post->post_content;
			$content      = wi_prepare_registration_page_content_for_save( $encoded, $campaign_id, $idx + 1 );
			if ( $content === '' || ! wi_registration_content_is_gutenberg_html( $content ) ) {
				continue;
			}
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $content,
				)
			);
			if ( isset( $slots[ $template_key ] ) ) {
				$slots[ $template_key ]['content'] = wp_json_encode( $content );
				$slots[ $template_key ]['page_id'] = $page_id;
			}
			$fixed++;
		}
		if ( $fixed > 0 ) {
			$webinar_data->custom_registration_pages = webinarignition_array_to_object( $slots );
			update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		}
		return $fixed;
	}
}

if ( ! function_exists( 'wi_campaign_has_json_encoded_registration_page' ) ) {
	/**
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 */
	function wi_campaign_has_json_encoded_registration_page( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return false;
		}
		$page_ids = ! empty( $webinar_data->custom_registration_page ) ? (array) $webinar_data->custom_registration_page : array();
		foreach ( $page_ids as $page_id ) {
			$page_id = absint( $page_id );
			if ( $page_id < 1 ) {
				continue;
			}
			$raw = (string) get_post_field( 'post_content', $page_id, 'raw' );
			if ( wi_registration_content_looks_json_encoded( $raw ) ) {
				return true;
			}
		}
		return false;
	}
}

add_action( 'wp_ajax_wi_repair_registration_pages', 'wi_repair_registration_pages_ajax_callback' );
if ( ! function_exists( 'wi_repair_registration_pages_ajax_callback' ) ) {
	function wi_repair_registration_pages_ajax_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'webinar-ignition' ) ) );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ) );
		}
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid campaign id.', 'webinar-ignition' ) ) );
		}
		$fixed = wi_repair_campaign_registration_pages( $campaign_id );
		wp_send_json_success(
			array(
				'message'     => sprintf(
					/* translators: %d: number of registration pages repaired */
					_n( 'Repaired %d registration page.', 'Repaired %d registration pages.', $fixed, 'webinar-ignition' ),
					$fixed
				),
				'fixed_count' => $fixed,
			)
		);
	}
}
