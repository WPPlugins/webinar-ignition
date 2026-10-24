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
			'/(\[wi_webinar_block\b[^]]*?\bid=\\\\?")(\d+|\[WEBINAR_ID\])(\\\\?")/',
			'${1}' . $campaign_id . '${3}',
			$imported
		);
		if ( function_exists( 'webinarignition_replace_wi_webinar_id_placeholders_in_content' ) ) {
			$imported = webinarignition_replace_wi_webinar_id_placeholders_in_content( $imported, $campaign_id );
		} else {
			$imported = str_replace( '[WEBINAR_ID]', (string) $campaign_id, $imported );
		}
		$wi_repair_data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		$imported = wi_registration_content_apply_privacy_note(
			$imported,
			( is_object( $wi_repair_data ) && isset( $wi_repair_data->webinar_lang ) ) ? (string) $wi_repair_data->webinar_lang : ''
		);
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

if ( ! function_exists( 'wi_registration_content_apply_privacy_note' ) ) {
	/**
	 * Resolve the {PRIVACY_NOTE} token from the shipped base-template JSON.
	 *
	 * The JSON fixtures cannot run PHP, so the privacy line travels as a token and is
	 * translated here, under the campaign locale — the same way the PHP registration
	 * templates translate it while they are baked into a page. Without this a German
	 * campaign would carry one English line under its opt-in button.
	 *
	 * @param string $content      Gutenberg HTML about to become post_content.
	 * @param string $webinar_lang Campaign language (webinar_lang); empty = site default.
	 * @return string
	 */
	function wi_registration_content_apply_privacy_note( $content, $webinar_lang = '' ) {
		if ( ! is_string( $content ) || '' === $content || false === strpos( $content, '{PRIVACY_NOTE}' ) ) {
			return $content;
		}
		$wi_locale_data = (object) array( 'webinar_lang' => (string) $webinar_lang );
		$wi_switched    = false;
		if ( '' !== (string) $webinar_lang && class_exists( 'WebinarignitionManager' ) ) {
			WebinarignitionManager::webinarignition_set_locale( $wi_locale_data );
			$wi_switched = true;
		}
		$note = esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' );
		if ( $wi_switched ) {
			WebinarignitionManager::webinarignition_restore_locale( $wi_locale_data );
		}
		return str_replace( '{PRIVACY_NOTE}', $note, $content );
	}
}

if ( ! function_exists( 'wi_sync_host_photo_into_registration_pages' ) ) {
	/**
	 * Write the campaign's own host photo (lp_host_image) into the saved registration markup.
	 *
	 * #E-147: registration pages BAKE the host portrait into their content — nothing reads it
	 * again at render time. A photo the host stores after the pages were built therefore never
	 * reaches a visitor unless the saved markup is rewritten, which is what this does.
	 *
	 * Without a stored photo nothing happens at all: the Gravatar fallback (and "no photo",
	 * which is a deliberate answer, not a gap) stays exactly as it is. On an explicit clear
	 * ($clear = true, lp_host_image = '' AND no host WP user) the pages DO lose the baked portrait
	 * and fall back to the chain's monogram/placeholder pixel (Prüfer FUND 2).
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded campaign (fresh save path).
	 * @param bool        $clear        The host removed the photo — write the placeholder, not "do nothing".
	 * @return int Number of registration pages actually rewritten.
	 */
	function wi_sync_host_photo_into_registration_pages( $campaign_id, $webinar_data = null, $clear = false ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		if ( ! is_object( $webinar_data ) ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return 0;
			}
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return 0;
		}
		$host_photo  = '';
		$wi_explicit = ! empty( $webinar_data->lp_host_image );
		if ( $wi_explicit ) {
			$host_photo = esc_url_raw( (string) $webinar_data->lp_host_image );
		} elseif ( function_exists( 'webinarignition_get_host_image_url' ) ) {
			// #Host-Bild (Tobias 2026-09-18): Ohne eigenes Foto traegt die Kette das
			// Gravatar des Hosts (webinar_host_wp_user_id bzw. Host-Benachrichtigungs-
			// Adresse) — genau wie die Seiten-Erzeugung. Den Verdict vorher einmal
			// aufloesen, damit die Seite kein kaputtes Bild bekommt (default=404).
			if ( function_exists( 'webinarignition_prime_host_gravatar_verdict' ) ) {
				webinarignition_prime_host_gravatar_verdict( $webinar_data );
			}
			$host_photo = webinarignition_get_host_image_url( $webinar_data, true );
		}
		$host_photo = is_string( $host_photo ) ? esc_url_raw( $host_photo ) : '';
		if ( '' === $host_photo ) {
			if ( ! $clear ) {
				return 0;
			}
			// Explicit clear (Tobias 2026-09-27, Prüfer FUND 2): the chain resolved no photo, so
			// the pages fall back to the monogram/placeholder — that is a real write, not "nothing".
			$host_photo = function_exists( 'wi_reg_hero_placeholder_pixel' ) ? (string) wi_reg_hero_placeholder_pixel() : '';
			if ( '' === $host_photo ) {
				return 0;
			}
		}
		$page_ids = array();
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			foreach ( (array) $webinar_data->custom_registration_page as $wi_page_id ) {
				$page_ids[] = absint( $wi_page_id );
			}
		}
		if ( ! empty( $webinar_data->custom_registration_pages ) ) {
			foreach ( (array) $webinar_data->custom_registration_pages as $wi_slot ) {
				$wi_slot = (array) $wi_slot;
				if ( ! empty( $wi_slot['page_id'] ) ) {
					$page_ids[] = absint( $wi_slot['page_id'] );
				}
			}
		}
		// The DEFAULT registration page is a registration page too — it can carry the animation
		// (and the host portrait) exactly like the custom ones. Without it the campaign's main
		// page kept the monogram after a host photo was connected (measured 2026-09-25, #9403).
		if ( ! empty( $webinar_data->default_registration_page ) ) {
			$page_ids[] = absint( $webinar_data->default_registration_page );
		}
		$page_ids = array_values( array_unique( array_filter( $page_ids ) ) );
		if ( empty( $page_ids ) ) {
			return 0;
		}
		// The two addresses the AI builder falls back to when it finds no photo of its own:
		// a verified Gravatar of the host mail address, else a transparent 1x1 GIF. Pages built
		// before the portrait address was recorded are still reachable through them.
		$wi_builder_fallbacks = array( 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==' );
		if ( function_exists( 'webinarignition_get_host_image_url' ) ) {
			$wi_builder_gravatar = webinarignition_get_host_image_url(
				(object) array( 'lp_host_image' => '', 'host_questions_notifications_email' => '' ),
				true
			);
			if ( '' !== $wi_builder_gravatar ) {
				$wi_builder_fallbacks[] = $wi_builder_gravatar;
			}
		}
		$synced = 0;

		// #HostPhoto (Tobias 2026-09-25): the registration ANIMATION bakes its portrait in, too.
		// Refresh it BEFORE the scoped portrait swap below, so the no-clobber hash stays valid: for
		// an animation that is provably OURS the refresh re-renders it and re-baselines ITS hash.
		// A page the HOST changed by hand is NOT re-rendered (the guard skips it); the animation
		// portrait there is served by the campaign-scoped swap below, so the wording stays.
		if ( function_exists( 'wi_reg_hero_content_has_animation' )
			&& function_exists( 'wi_reg_hero_args_from_campaign' )
			&& function_exists( 'wi_reg_hero_apply_animation_to_page' ) ) {
			foreach ( $page_ids as $page_id ) {
				if ( 'page' !== get_post_type( $page_id ) ) {
					continue;
				}
				$fresh_content = (string) get_post_field( 'post_content', $page_id, 'raw' );
				if ( '' === $fresh_content || ! wi_reg_hero_content_has_animation( $fresh_content ) ) {
					continue;
				}
				$hero_args = wi_reg_hero_args_from_campaign( $campaign_id, $fresh_content );
				$res       = wi_reg_hero_apply_animation_to_page( (int) $page_id, $hero_args, $campaign_id, false );
				if ( ! empty( $res['ok'] ) && ! empty( $res['changed'] ) ) {
					$synced++;
				}
			}
		}

		foreach ( $page_ids as $page_id ) {
			if ( 'page' !== get_post_type( $page_id ) ) {
				continue;
			}
			$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
			if ( '' === $content ) {
				continue;
			}
			$stored     = (string) get_post_meta( $page_id, '_wi_host_portrait_src', true );
			$candidates = ( '' !== $stored ) ? array( $stored ) : $wi_builder_fallbacks;
			// Kommt das Host-Bild nur aus dem Gravatar-Fallback (kein eigenes lp_host_image),
			// darf es ein echtes, bereits eingebackenes Seitenfoto NIE ueberschreiben. Beim
			// ausdruecklichen Loeschen ($clear) gilt das Gegenteil: gerade das eingebackene Foto
			// soll weichen (Monogramm), also greift der Schutz dort nicht.
			if ( ! $clear && ! $wi_explicit && '' !== $stored
				&& 0 !== strpos( $stored, 'data:' )
				&& false === strpos( $stored, 'gravatar.com/avatar/' ) ) {
				continue;
			}
			// #Geltungsbereich (Tobias 2026-09-27, Prüfer FUND 3): never a blanket str_replace()
			// over the whole page — that would also rewrite a NEIGHBOUR campaign's animation on a
			// shared page and any visible text that happens to quote the old URL. Only two places
			// are touched, each through the helper the rest of the build uses, and both are gated
			// by the allowed current sources $old_srcs (never a picture the host chose himself):
			//   1) the animation portrait — marker-scoped to THIS campaign;
			//   2) the plain registration portrait (wi_reg_optin_profile_img) — block-scoped.
			// On an explicit CLEAR ($clear) the source allow-list is dropped: "remove the photo"
			// must reach the portrait even when the page never recorded its address
			// (_wi_host_portrait_src empty) — otherwise the old picture would silently survive.
			$updated   = $content;
			$host_src  = function_exists( 'wi_reg_hero_img_src' ) ? (string) wi_reg_hero_img_src( $host_photo ) : $host_photo;
			$old_srcs  = $clear ? array() : $candidates;
			if ( '' !== $host_src && function_exists( 'wi_reg_hero_swap_host_portrait' ) ) {
				$allow_placeholder = function_exists( 'wi_reg_hero_page_resolves_to' ) && wi_reg_hero_page_resolves_to( (int) $page_id, $campaign_id );
				$updated = wi_reg_hero_swap_host_portrait( $updated, $host_src, $campaign_id, $allow_placeholder, $old_srcs );
			}
			if ( function_exists( 'wi_reg_hero_swap_portrait_blocks' ) ) {
				$updated = wi_reg_hero_swap_portrait_blocks( $updated, $host_src, array( 'wi_reg_optin_profile_img' ), $old_srcs );
			}
			if ( $updated === $content ) {
				continue; // Nothing of ours in there — a page the host built himself stays untouched.
			}
			// #E-154 (Tobias A): this is the ONLY wp_update_post in the whole product that rewrites
			// content we did not create here. The updated markup is byte-for-byte the page's own
			// stored content plus a sanitized image URL — no foreign text enters. Running the normal
			// KSES sanitizer on it would strip the <svg> icon row that the AI templates ship with
			// (icons survive only because the building admin holds unfiltered_html). On hardened
			// servers (DISALLOW_UNFILTERED_HTML) every host would silently lose their icon row when
			// they store a photo. So we bypass KSES for exactly this one write, scoped and toggled
			// around the call — nothing else in the request is affected.
			$wi_had_kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
			if ( $wi_had_kses ) {
				remove_filter( 'content_save_pre', 'wp_filter_post_kses' );
			}
			$wi_written = wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $updated,
				),
				true
			);
			if ( $wi_had_kses ) {
				add_filter( 'content_save_pre', 'wp_filter_post_kses' );
			}
			// Prüfer FUND 5: evaluate the write instead of assuming it landed. A WP_Error, or a
			// read-back that differs, means THIS page did not take the photo — it is never counted
			// as synced (and never gets a fresh _wi_host_portrait_src memory that would lie).
			if ( is_wp_error( $wi_written ) ) {
				continue;
			}
			if ( (string) get_post_field( 'post_content', $page_id, 'raw' ) !== $updated ) {
				continue;
			}
			update_post_meta( $page_id, '_wi_host_portrait_src', $host_photo );
			$synced++;
		}
		return $synced;
	}
}

if ( ! function_exists( 'wi_registration_privacy_note_page_id' ) ) {
	/**
	 * Default registration page of a campaign whose pages ALL carry the privacy line.
	 *
	 * Pages built from the current templates hold the line as an editable paragraph
	 * (`wi-reg-privacy-note`), and the opt-in form then stays silent on them. Only when
	 * EVERY linked registration page carries it is the dashboard field truly dead — a host
	 * who adds one page of his own still gets the built-in line from `lp_optin_spam` there,
	 * so the input has to stay reachable. Campaigns without the marker are untouched.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Default registration page id, or 0 when the field must stay visible.
	 */
	function wi_registration_privacy_note_page_id( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! $webinar_data || ! is_object( $webinar_data ) ) {
			return 0;
		}
		$default_id = ! empty( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
		$page_ids   = array( $default_id );
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			foreach ( (array) $webinar_data->custom_registration_page as $wi_page_id ) {
				$page_ids[] = absint( $wi_page_id );
			}
		}
		$page_ids = array_values( array_unique( array_filter( $page_ids ) ) );
		$verified = array();
		foreach ( $page_ids as $page_id ) {
			if ( 'page' !== get_post_type( $page_id ) ) {
				continue; // Stale id — say nothing about it either way.
			}
			$raw = (string) get_post_field( 'post_content', $page_id, 'raw' );
			if ( false === strpos( $raw, 'wi-reg-privacy-note' ) ) {
				return 0; // One page still prints the built-in line: keep the field.
			}
			$verified[] = (int) $page_id;
		}
		if ( empty( $verified ) ) {
			return 0;
		}
		// Link the host to his default registration page, not to whichever page came first.
		return in_array( $default_id, $verified, true ) ? (int) $default_id : (int) $verified[0];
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
