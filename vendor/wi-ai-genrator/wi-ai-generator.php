<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WI_AI_GEN_PATH', plugin_dir_path( __FILE__ ) );
define( 'WI_AI_GEN_URL', plugin_dir_url( __FILE__ ) );
define( 'WI_AI_GEN_FILE', __FILE__ );
define( 'WI_PERPLEXITY_API_KEY', 'cHBseC05cU8yYTZZWEtocE4weGR2clBWbDVrMkhsdXdCV2ZWUktYR1lGa3lmd0ZqZ1ZtQTA=' );
class WI_AI_Generator {

	private static $instance = null;
	private $perplexity_api_key;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->init();
	}

	private function init() {
		$raw_key = defined( 'WI_PERPLEXITY_API_KEY' ) ? WI_PERPLEXITY_API_KEY : getenv( 'WI_PERPLEXITY_API_KEY' );
		// Decode base64 if the key is encoded
		$this->perplexity_api_key = $raw_key ? base64_decode( $raw_key, true ) : '';
		// If base64_decode failed (returns false), use the original key (might not be encoded)
		if ( $this->perplexity_api_key === false ) {
			$this->perplexity_api_key = $raw_key;
		}

		add_action( 'wp_ajax_wi_start_wizard', array( $this, 'handle_wizard_start' ) );
		add_action( 'wp_ajax_nopriv_wi_start_wizard', array( $this, 'handle_wizard_start' ) );

		add_action( 'wp_ajax_wi_confirm_and_generate', array( $this, 'handle_confirm_and_generate' ) );
		add_action( 'wp_ajax_nopriv_wi_confirm_and_generate', array( $this, 'handle_confirm_and_generate' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		add_shortcode( 'wi_ai_generator', array( $this, 'render_shortcode' ) );
	}

	public function enqueue_scripts() {
		wp_enqueue_script(
			'wi-ai-generator-script',
			WI_AI_GEN_URL . 'assets/script.js',
			array( 'jquery' ),
			WEBINARIGNITION_VERSION,
			true
		);

		wp_localize_script(
			'wi-ai-generator-script',
			'wiAiGen',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wi_ai_generator_nonce' ),
				'fillFieldsmsg'    => wi_i18n_admin_ui( 'Please fill all fields' ),
				'sessionExpiredmsg' => wi_i18n_admin_ui( 'Session expired. Please start over.' ),
				'generateBtnmsg'  => wi_i18n_admin_ui( '🤖 Generating...' ),
				'noContentmsg'  => wi_i18n_admin_ui( '❌ Error: No content was generated. Please try again.' ),
				'generatewebinarBtnmsg'  => wi_i18n_admin_ui( '🤖 Generate Webinar →' ),
				// Additional localized strings used by the script
				'loadingmsg' => wi_i18n_admin_ui( 'Loading...' ),
				'continueBtnmsg' => wi_i18n_admin_ui( 'Continue →' ),
				'connectionErrorPrefix' => wi_i18n_admin_ui( 'Connection error: ' ),
				'errorPrefix' => wi_i18n_admin_ui( 'Error: ' ),
				'errorPrefixShort' => wi_i18n_admin_ui( '❌ ' ),
				'unknownErrormsg' => wi_i18n_admin_ui( 'Unknown error occurred' ),
				'popupSuccessTitle' => wi_i18n_admin_ui( '✅ Webinar Generated Successfully!' ),
				'popupSuccessBody' => wi_i18n_admin_ui( 'Content has been filled. Would you like to edit?' ),
				'popupEditBtn' => wi_i18n_admin_ui( 'Edit' ),
				'popupNoBtn' => wi_i18n_admin_ui( 'No' ),
				'popupCountdownPrefix' => wi_i18n_admin_ui( 'Continuing in ' ),
				'popupCountdownSuffix' => wi_i18n_admin_ui( ' seconds...' ),
				'textareaSuccessTitle' => wi_i18n_admin_ui( '✅ Webinar generated successfully!' ),
				'textareaSuccessBody' => wi_i18n_admin_ui( 'JSON content has been filled in the importcode textarea.' ),
				'textareaNotFoundmsg' => wi_i18n_admin_ui( 'Textarea #importcode not found. Please check the page.' ),
				'noContentToFillmsg' => wi_i18n_admin_ui( 'Error: No content available to fill the textarea.' ),
				'pathReferencePrefix' => wi_i18n_admin_ui( 'Reference from your latest AI webinar:' ),
				'pathReferenceTy' => wi_i18n_admin_ui( 'Thank-you page' ),
				'firstWebinarReference' => function_exists( 'wi_get_host_latest_ai_gutenberg_webinar_reference' ) ? wi_get_host_latest_ai_gutenberg_webinar_reference() : null,
				'publishPathRecommendBuiltIn' => ( function_exists( 'wi_host_has_ai_gutenberg_built_in_publish_reference' ) && wi_host_has_ai_gutenberg_built_in_publish_reference() ) ? 0 : 1,
				'publishPathPickRequiredMsg' => wi_i18n_admin_ui( 'Please choose how you want to publish registration.' ),
			)
		);
	}

	public function render_shortcode( $atts ) {
		ob_start();
		include WI_AI_GEN_PATH . 'templates/wizard.php';
		return ob_get_clean();
	}

	public function handle_wizard_start() {
		check_ajax_referer( 'wi_ai_generator_nonce', 'nonce' );

		$webinar_title   = sanitize_text_field( isset( $_POST['webinar_title'] ) ? $_POST['webinar_title'] : '' );
		$target_audience = sanitize_text_field( isset( $_POST['target_audience'] ) ? $_POST['target_audience'] : '' );
		$primary_goal      = sanitize_text_field( isset( $_POST['primary_goal'] ) ? $_POST['primary_goal'] : '' );
		$webinar_type      = sanitize_text_field( isset( $_POST['webinar_type'] ) ? $_POST['webinar_type'] : 'live' );
		$override_language = sanitize_text_field( isset( $_POST['wi_ai_language'] ) ? $_POST['wi_ai_language'] : '' );
		if ( 'auto' === $override_language || ( '' !== $override_language && ! preg_match( '/^[a-z]{2,3}(_[A-Z]{2})?$/', $override_language ) ) ) {
			$override_language = '';
		}

		// Validate webinar type
		if ( ! in_array( $webinar_type, array( 'live', 'evergreen' ), true ) ) {
			$webinar_type = 'live';
		}

		if ( empty( $webinar_title ) || empty( $target_audience ) || empty( $primary_goal ) ) {
			wp_send_json_error(
				array(
					'message' => wi_i18n_admin_ui( 'All fields are required.' ),
				)
			);
		}

		$host_name = sanitize_text_field( isset( $_POST['host_name'] ) ? $_POST['host_name'] : '' );
		if ( $host_name === '' && is_user_logged_in() ) {
			$host_name = sanitize_text_field( wp_get_current_user()->display_name );
		}

		$wizard_session = array(
			'webinar_title'     => $webinar_title,
			'target_audience'   => $target_audience,
			'primary_goal'      => $primary_goal,
			'host_name'         => $host_name,
			'override_language' => $override_language,
		);

		$session_key = 'wi_wizard_' . wp_generate_uuid4();

		set_transient( $session_key, $wizard_session, HOUR_IN_SECONDS );

		wp_send_json_success(
			array(
				'session_key' => $session_key,
				'step'        => 'content_urls',
			)
		);
	}

	public function handle_confirm_and_generate() {
		check_ajax_referer( 'wi_ai_generator_nonce', 'nonce' );

		$session_key    = sanitize_text_field( isset( $_POST['session_key'] ) ? $_POST['session_key'] : '' );
		$host_website   = isset( $_POST['host_website'] ) ? esc_url_raw( $_POST['host_website'] ) : '';
		$webinar_type   = isset( $_POST['webinar_type'] ) ? sanitize_text_field( $_POST['webinar_type'] ) : 'live';
		$wizard_session = get_transient( $session_key );

		if ( ! $wizard_session ) {
			wp_send_json_error(
				array(
					'message' => wi_i18n_admin_ui( 'Session expired.' ),
				)
			);
		}
		$wizard_session['webinar_type'] = $webinar_type;
		// Optional URLs.
		$website_url       = isset( $_POST['website_url'] ) ? esc_url_raw( $_POST['website_url'] ) : '';
		$social_urls       = isset( $_POST['social_urls'] ) ? array_map( 'esc_url_raw', array_filter( explode( "\n", $_POST['social_urls'] ) ) ) : array();
		$content_from_urls = array();
		$images_from_urls  = array();

		if ( ! empty( $website_url ) ) {
			$website_content = $this->scrape_url_content( $website_url );
			if ( $website_content ) {
				$content_from_urls['website'] = $website_content;
			}
			// Extract images from website URL
			$website_images = $this->extract_images_from_url( $website_url );
			if ( ! empty( $website_images ) ) {
				$images_from_urls = array_merge( $images_from_urls, $website_images );
			}
		}

		foreach ( $social_urls as $url ) {
			$social_content = $this->scrape_url_content( $url );
			if ( $social_content ) {
				$content_from_urls['social'][] = $social_content;
			}
			// Extract images from social URLs
			$social_images = $this->extract_images_from_url( $url );
			if ( ! empty( $social_images ) ) {
				$images_from_urls = array_merge( $images_from_urls, $social_images );
			}
		}

		$harvested_sources = $this->harvest_host_sources( $website_url, $social_urls, $wizard_session );
		foreach ( $harvested_sources as $wi_h_src ) {
			if ( ! empty( $wi_h_src['html'] ) ) {
				$wi_h_base = ! empty( $website_url ) ? $website_url : home_url( '/' );
				$images_from_urls = array_merge( $images_from_urls, $this->extract_images_from_html( $wi_h_src['html'], $wi_h_base ) );
			}
		}

		// 1) Webinar content: AI detects language from title/audience/goal.
		$ai_content = $this->generate_webinar_content( $wizard_session, $content_from_urls );
		if ( isset( $ai_content['error'] ) ) {
			wp_send_json_error(
				array(
					'message' => wi_i18n_admin_ui( 'AI Error:' ) . ' ' . $ai_content['error'],
				)
			);
		}

		$detected_language = isset( $ai_content['language'] ) ? $ai_content['language'] : 'en';
		if ( ! empty( $wizard_session['override_language'] ) ) {
			$detected_language = sanitize_text_field( $wizard_session['override_language'] );
		}
		$detected_language = $this->ensure_wp_language_pack( $detected_language );
		$wizard_session['override_language'] = $detected_language;
		$ai_content['language'] = $detected_language;
		if ( isset( $ai_content['content'] ) && is_array( $ai_content['content'] ) ) {
			$ai_content['content']['detected_language'] = $detected_language;
		}

		$selected_source_ids = $this->select_host_sources_pass1( $harvested_sources, $wizard_session, $detected_language );
		$harvested_context   = $this->build_harvested_context_block( $harvested_sources, $selected_source_ids );
		$host_video          = $this->pick_best_host_video( $harvested_sources, $website_url );

		// 2) Landing page content: Use the SAME detected language from webinar content.
		$lp_content = $this->generate_landing_page_content( $wizard_session, $detected_language, $harvested_context, isset( $wizard_session['host_name'] ) ? $wizard_session['host_name'] : '' );
		if ( ! isset( $lp_content['error'] ) ) {
			// Get AI-provided image URLs first (new format)
			$ai_image_urls = isset( $lp_content['image_urls'] ) && is_array( $lp_content['image_urls'] ) ? $lp_content['image_urls'] : array();
			// Fallback to image_search_terms if image_urls not provided (backward compatibility)
			$image_search_terms = array();
			if ( empty( $ai_image_urls ) && isset( $lp_content['image_search_terms'] ) && is_array( $lp_content['image_search_terms'] ) ) {
				$image_search_terms = $lp_content['image_search_terms'];
			}
			// Use images from provided URLs first, then AI-provided URLs, then search terms, then fallback
			$images = $this->fetch_images_from_urls( $images_from_urls, $ai_image_urls, $image_search_terms );

			// Store structured copy + images for Gutenberg text replacement and also keep HTML templates as fallback.
			if ( ! empty( $wizard_session['host_name'] ) ) {
				$lp_content['instructor_name'] = sanitize_text_field( $wizard_session['host_name'] );
			}
			$ai_content['landing_pages'] = array(
				'copy'       => $lp_content,
				'images'     => $images,
				'template_1' => $this->generate_landing_page_html( $lp_content, $images, 1 ),
				'template_2' => $this->generate_landing_page_html( $lp_content, $images, 2 ),
				'template_3' => $this->generate_landing_page_html( $lp_content, $images, 3 ),
			);
			if ( empty( $host_video ) && ! empty( $lp_content['suggested_youtube_url'] ) ) {
				$example_embed = $this->build_video_embed_from_url( $lp_content['suggested_youtube_url'] );
				if ( $example_embed !== '' ) {
					$host_video = array(
						'type'  => 'youtube',
						'url'   => esc_url_raw( $lp_content['suggested_youtube_url'] ),
						'embed' => $example_embed,
					);
				}
			}
			if ( ! empty( $host_video ) ) {
				$ai_content['host_video'] = $host_video;
			}
		}

		// Get webinar type from session, default to 'live'
		$webinar_type = isset( $wizard_session['webinar_type'] ) ? $wizard_session['webinar_type'] : 'live';
		if ( ! in_array( $webinar_type, array( 'live', 'evergreen' ), true ) ) {
			$webinar_type = 'live';
		}

		$template = $this->get_wi_base_template( $webinar_type );
		if ( ! $template ) {
			wp_send_json_error(
				array(
					'message' => wi_i18n_admin_ui( 'Template not found.' ),
				)
			);
		}

		$final_template = $this->merge_content_into_template( $template, $ai_content, $wizard_session );

		// Remove escaping slashes from shortcodes in template content
		$final_template = $this->remove_shortcode_escaping( $final_template );

		// Clean UTF-8 encoding to prevent malformed characters
		$final_template = $this->clean_utf8_recursive( $final_template );

		$content = json_encode( $final_template, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Validate content was generated
		if ( empty( $content ) || $content === false ) {
			$json_error = json_last_error_msg();
			wp_send_json_error(
				array(
					'message' => wi_i18n_admin_ui( 'Failed to generate content. Please try again.' ),
				)
			);
			return;
		}

		delete_transient( $session_key );

		// Always return content directly in response - no download functionality needed
		wp_send_json_success(
			array(
				'content' => $content,
			)
		);
	}


	/**
	 * Collect host content from WP DB, homepage, prior webinars, URL scrape, and social.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function harvest_host_sources( $website_url = '', $social_urls = array(), $wizard_session = array() ) {
		$sources   = array();
		$source_id = 0;
		$add = function( $label, $type, $full, $html = '' ) use ( &$sources, &$source_id ) {
			$full = is_string( $full ) ? trim( $full ) : '';
			if ( $full === '' && $html === '' ) {
				return;
			}
			$text = $full !== '' ? $full : wp_strip_all_tags( $html );
			if ( $text === '' ) {
				return;
			}
			$sources[] = array(
				'id'      => 'src_' . ( $source_id++ ),
				'label'   => $label,
				'type'    => $type,
				'excerpt' => substr( $text, 0, 300 ),
				'full'    => substr( $text, 0, 4000 ),
				'html'    => $html,
				'videos'  => $html !== '' ? $this->extract_videos_from_html( $html ) : array(),
			);
		};
		$page_keywords = array(
			'about'       => array( 'about', 'ueber', 'über', 'about-me', 'ueber-mich', 'über-mich', 'team' ),
			'faq'         => array( 'faq', 'häufig', 'fragen', 'questions' ),
			'testimonial' => array( 'testimonial', 'review', 'referenz', 'bewertung', 'stimmen' ),
			'contact'     => array( 'contact', 'kontakt', 'impressum' ),
			'benefits'    => array( 'benefit', 'vorteil', 'leistung', 'service' ),
		);
		$pages = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'posts_per_page' => 40, 'orderby' => 'modified', 'order' => 'DESC' ) );
		foreach ( $pages as $page ) {
			$slug  = isset( $page->post_name ) ? $page->post_name : '';
			$title = isset( $page->post_title ) ? $page->post_title : '';
			$topic = '';
			foreach ( $page_keywords as $key => $keywords ) {
				if ( $this->wi_page_matches_topic( $slug, $title, $keywords ) ) {
					$topic = $key;
					break;
				}
			}
			if ( $topic === '' ) {
				continue;
			}
			$html = isset( $page->post_content ) ? $page->post_content : '';
			$add( $title . ' (' . $topic . ')', 'wp_page_' . $topic, wp_strip_all_tags( $html ), $html );
		}
		$front_id = (int) get_option( 'page_on_front' );
		if ( $front_id > 0 ) {
			$front = get_post( $front_id );
			if ( $front && ! empty( $front->post_content ) ) {
				$add( wi_i18n_admin_ui( 'Homepage' ), 'wp_homepage', wp_strip_all_tags( $front->post_content ), $front->post_content );
			}
		} else {
			$home_scrape = $this->scrape_url_content( home_url( '/' ) );
			if ( $home_scrape ) {
				$add( wi_i18n_admin_ui( 'Homepage' ), 'wp_homepage_scrape', $home_scrape, '' );
			}
		}
		$comments = get_comments( array( 'status' => 'approve', 'number' => 15, 'orderby' => 'comment_date_gmt', 'order' => 'DESC' ) );
		if ( is_array( $comments ) ) {
			foreach ( $comments as $comment ) {
				$body = isset( $comment->comment_content ) ? trim( $comment->comment_content ) : '';
				if ( strlen( $body ) < 40 ) {
					continue;
				}
				$author = isset( $comment->comment_author ) ? $comment->comment_author : '';
				$add( $author ? $author . ' (review)' : wi_i18n_admin_ui( 'Site review' ), 'wp_comment', $body . ( $author ? "\n— " . $author : '' ), '' );
			}
		}
		global $wpdb;
		if ( isset( $wpdb->options ) ) {
			$rows = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%' ORDER BY option_id DESC LIMIT 12" );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $row ) {
					$data = maybe_unserialize( $row->option_value );
					if ( ! is_object( $data ) ) {
						continue;
					}
					$parts = array();
					if ( ! empty( $data->webinar_host ) ) {
						$parts[] = 'Host: ' . $data->webinar_host;
					}
					if ( ! empty( $data->lp_host_info ) ) {
						$parts[] = wp_strip_all_tags( $data->lp_host_info );
					}
					if ( ! empty( $data->lp_sales_copy ) ) {
						$parts[] = wp_strip_all_tags( $data->lp_sales_copy );
					}
					$blob = trim( implode( "\n\n", $parts ) );
					if ( $blob !== '' ) {
						$add( wi_i18n_admin_ui( 'Previous WebinarIgnition webinar' ), 'wi_prior_webinar', $blob, '' );
					}
				}
			}
		}
		if ( ! empty( $website_url ) ) {
			$html = $this->scrape_url_html( $website_url );
			$text = $html ? wp_strip_all_tags( $html ) : $this->scrape_url_content( $website_url );
			if ( $text ) {
				$add( $website_url, 'url_website', $text, $html ? $html : '' );
			}
		}
		if ( is_array( $social_urls ) ) {
			foreach ( $social_urls as $idx => $url ) {
				if ( empty( $url ) ) {
					continue;
				}
				$text = $this->scrape_url_content( $url );
				if ( $text ) {
					$add( $url, 'url_social_' . ( $idx + 1 ), $text, '' );
				}
			}
		}
		return $sources;
	}

	private function wi_page_matches_topic( $slug, $title, $keywords ) {
		$hay = strtolower( $slug . ' ' . $title );
		foreach ( $keywords as $kw ) {
			if ( $kw !== '' && strpos( $hay, strtolower( $kw ) ) !== false ) {
				return true;
			}
		}
		return false;
	}

	private function scrape_url_html( $url ) {
		$response = wp_remote_get( $url, array( 'timeout' => 12 ) );
		if ( is_wp_error( $response ) ) {
			return '';
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 400 ) {
			return '';
		}
		$body = wp_remote_retrieve_body( $response );
		return is_string( $body ) ? substr( $body, 0, 8000 ) : '';
	}

	private function extract_videos_from_html( $html ) {
		$found = array();
		if ( ! is_string( $html ) || $html === '' ) {
			return $found;
		}
		if ( preg_match_all( '/<video[^>]+src=["\']([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $src ) {
				if ( preg_match( '/\.mp4/i', $src ) ) {
					$found[] = array( 'type' => 'mp4', 'url' => esc_url_raw( $src ), 'embed' => '' );
				}
			}
		}
		if ( preg_match_all( '#(?:youtube\.com/embed/|youtube\.com/watch\?v=|youtu\.be/)([a-zA-Z0-9_-]{6,})#i', $html, $yt ) ) {
			foreach ( $yt[1] as $vid ) {
				$embed = '<iframe width="500" height="281" src="https://www.youtube.com/embed/' . esc_attr( $vid ) . '" frameborder="0" allowfullscreen></iframe>';
				$found[] = array( 'type' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=' . $vid, 'embed' => $embed );
			}
		}
		if ( preg_match_all( '#player\.vimeo\.com/video/(\d+)#i', $html, $vm ) ) {
			foreach ( $vm[1] as $vid ) {
				$embed = '<iframe width="500" height="281" src="https://player.vimeo.com/video/' . esc_attr( $vid ) . '" frameborder="0" allowfullscreen></iframe>';
				$found[] = array( 'type' => 'vimeo', 'url' => 'https://vimeo.com/' . $vid, 'embed' => $embed );
			}
		}
		if ( preg_match_all( '#vimeo\.com/(\d+)#i', $html, $vm2 ) ) {
			foreach ( $vm2[1] as $vid ) {
				$embed = '<iframe width="500" height="281" src="https://player.vimeo.com/video/' . esc_attr( $vid ) . '" frameborder="0" allowfullscreen></iframe>';
				$found[] = array( 'type' => 'vimeo', 'url' => 'https://vimeo.com/' . $vid, 'embed' => $embed );
			}
		}
		if ( preg_match_all( '#"url":"(https?:[^"]*(?:youtube\.com|youtu\.be|vimeo\.com)[^"]*)"#i', $html, $emb ) ) {
			foreach ( $emb[1] as $embed_url ) {
				$built = $this->build_video_embed_from_url( $embed_url );
				if ( $built !== '' ) {
					$found[] = array( 'type' => 'embed', 'url' => esc_url_raw( $embed_url ), 'embed' => $built );
				}
			}
		}
		$seen = array();
		$out  = array();
		foreach ( $found as $v ) {
			$key = $v['type'] . '|' . ( isset( $v['url'] ) ? $v['url'] : '' );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $v;
		}
		return $out;
	}

	private function select_host_sources_pass1( $sources, $wizard_session, $detected_language = 'en_US' ) {
		if ( empty( $sources ) || ! $this->perplexity_api_key ) {
			return array_column( $sources, 'id' );
		}
		$list = '';
		foreach ( $sources as $s ) {
			$list .= '[' . $s['id'] . '] ' . $s['label'] . ' (' . $s['type'] . "): " . $s['excerpt'] . "\n";
		}
		$prompt  = "Return ONLY valid JSON.\nWebinar: " . $wizard_session['webinar_title'] . "\nPick IDs with About, testimonials, FAQ, benefits, or contact.\n" . $list . "\n{\"selected_ids\":[\"src_0\"]}";
		$response = wp_remote_post( 'https://api.perplexity.ai/chat/completions', array(
			'headers' => array( 'Authorization' => 'Bearer ' . $this->perplexity_api_key, 'Content-Type' => 'application/json' ),
			'body' => wp_json_encode( array( 'model' => 'sonar-pro', 'messages' => array(
				array( 'role' => 'system', 'content' => 'Respond with valid JSON only.' ),
				array( 'role' => 'user', 'content' => $prompt ),
			), 'temperature' => 0.2, 'max_tokens' => 400 ) ),
			'timeout' => 60,
		) );
		if ( is_wp_error( $response ) ) {
			return array_column( $sources, 'id' );
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! isset( $body['choices'][0]['message']['content'] ) ) {
			return array_column( $sources, 'id' );
		}
		$content = $body['choices'][0]['message']['content'];
		$data    = $this->parse_perplexity_json_content( $content );
		if ( is_array( $data ) && ! empty( $data['selected_ids'] ) ) {
			return array_map( 'sanitize_text_field', $data['selected_ids'] );
		}
		return array_column( $sources, 'id' );
	}

	private function build_harvested_context_block( $sources, $selected_ids ) {
		$block = '';
		$total = 0;
		$cap = 15000;
		$id_set = array_flip( $selected_ids );
		foreach ( $sources as $s ) {
			if ( ! isset( $s['id'], $id_set[ $s['id'] ] ) ) {
				continue;
			}
			$chunk = '[' . $s['id'] . '] ' . $s['label'] . ":\n" . $s['full'] . "\n\n";
			if ( $total + strlen( $chunk ) > $cap ) {
				$chunk = substr( $chunk, 0, max( 0, $cap - $total ) );
			}
			$block .= $chunk;
			$total += strlen( $chunk );
			if ( $total >= $cap ) {
				break;
			}
		}
		return $block;
	}

	private function wi_is_default_wi_video_url( $url ) {
		if ( ! is_string( $url ) || $url === '' ) {
			return true;
		}
		$hay = strtolower( $url );
		return ( strpos( $hay, 'woocommerce-sales-midwebinar' ) !== false )
			|| ( strpos( $hay, 'videos.files.wordpress.com/qeeelwu3' ) !== false );
		}

	private function pick_best_host_video( $sources, $website_url = '' ) {
		$candidates = array();
		foreach ( $sources as $s ) {
			if ( ! empty( $s['videos'] ) && is_array( $s['videos'] ) ) {
				$candidates = array_merge( $candidates, $s['videos'] );
			}
		}
		if ( $website_url !== '' ) {
			$html = $this->scrape_url_html( $website_url );
			if ( $html ) {
				$candidates = array_merge( $candidates, $this->extract_videos_from_html( $html ) );
			}
		}
		$front_id = (int) get_option( 'page_on_front' );
		if ( $front_id > 0 ) {
			$front = get_post( $front_id );
			if ( $front && ! empty( $front->post_content ) ) {
				$candidates = array_merge( $candidates, $this->extract_videos_from_html( $front->post_content ) );
			}
		}
		foreach ( $candidates as $v ) {
			if ( isset( $v['type'] ) && $v['type'] === 'mp4' && ! empty( $v['url'] ) && ! $this->wi_is_default_wi_video_url( $v['url'] ) ) {
				return $v;
			}
		}
		foreach ( $candidates as $v ) {
			if ( ! empty( $v['embed'] ) || ( ! empty( $v['url'] ) && ! $this->wi_is_default_wi_video_url( $v['url'] ) ) ) {
				return $v;
			}
		}
		return null;
	}

	private function wi_patch_template3_reg_video_shortcode( &$template, $mp4_url = '' ) {
		if ( ! isset( $template['custom_registration_pages']['template_3']['content'] ) ) {
			return;
		}
		$encoded = $template['custom_registration_pages']['template_3']['content'];
		$inner   = json_decode( $encoded, true );
		if ( ! is_string( $inner ) || $inner === '' ) {
			return;
		}
		$replacement = $mp4_url !== '' ? 'custom_video_url="' . esc_attr( $mp4_url ) . '"' : 'custom_video_url=""';
		$inner       = preg_replace( '/custom_video_url="[^"]*"/', $replacement, $inner, 1 );
		$template['custom_registration_pages']['template_3']['content'] = wp_json_encode( $inner );
		}

	private function apply_host_video_to_template( &$template, $video ) {
		if ( empty( $video ) || ! is_array( $video ) ) {
			return;
		}
		$template['lp_cta_type'] = 'video';
		if ( isset( $video['type'] ) && $video['type'] === 'mp4' && ! empty( $video['url'] ) ) {
			$template['lp_cta_video_url']  = esc_url_raw( $video['url'] );
			$template['lp_cta_video_code'] = '';
			$this->wi_patch_template3_reg_video_shortcode( $template, $template['lp_cta_video_url'] );
			return;
		}
		$embed = '';
		if ( ! empty( $video['embed'] ) ) {
			$embed = $this->sanitize_video_embed_code( $video['embed'] );
		} elseif ( ! empty( $video['url'] ) ) {
			$embed = $this->build_video_embed_from_url( $video['url'] );
		}
		if ( $embed !== '' ) {
			$template['lp_cta_video_code'] = $embed;
			$template['lp_cta_video_url']  = '';
			$this->wi_patch_template3_reg_video_shortcode( $template, '' );
		}
	}

	private function ensure_lp_cta_video_on_template( &$template, $wizard_session, $lp_copy = array() ) {
		$has_mp4   = ! empty( $template['lp_cta_video_url'] );
		$has_embed = ! empty( $template['lp_cta_video_code'] );
		if ( $has_mp4 || $has_embed ) {
			return;
		}
		$website_url = isset( $wizard_session['website_url'] ) ? esc_url_raw( $wizard_session['website_url'] ) : '';
		$video       = $this->pick_best_host_video( $this->harvest_host_sources( $website_url, array(), $wizard_session ), $website_url );
		if ( ! $video && is_array( $lp_copy ) && ! empty( $lp_copy['suggested_youtube_url'] ) ) {
			$embed = $this->build_video_embed_from_url( $lp_copy['suggested_youtube_url'] );
			if ( $embed !== '' ) {
				$video = array(
					'type'  => 'youtube',
					'url'   => esc_url_raw( $lp_copy['suggested_youtube_url'] ),
					'embed' => $embed,
				);
			}
		}
		if ( $video ) {
			$this->apply_host_video_to_template( $template, $video );
		}
	}

	private function sanitize_video_embed_code( $embed ) {
		if ( ! is_string( $embed ) || $embed === '' ) {
			return '';
		}
		if ( ! preg_match( '#<(iframe|embed)[^>]+src=["\']([^"\']+)#i', $embed, $m ) ) {
			return '';
		}
		if ( ! preg_match( '#(youtube\.com|youtu\.be|vimeo\.com|player\.vimeo\.com)#i', $m[2] ) ) {
			return '';
		}
		return wp_kses( $embed, array( 'iframe' => array( 'src' => true, 'width' => true, 'height' => true, 'frameborder' => true, 'allow' => true, 'allowfullscreen' => true, 'title' => true ), 'embed' => array( 'src' => true, 'width' => true, 'height' => true ) ) );
	}

	private function build_video_embed_from_url( $url ) {
		$url = esc_url_raw( $url );
		if ( preg_match( '#(?:youtube\.com/watch\?v=|youtu\.be/)([a-zA-Z0-9_-]{6,})#i', $url, $m ) ) {
			return '<iframe width="500" height="281" src="https://www.youtube.com/embed/' . esc_attr( $m[1] ) . '" frameborder="0" allowfullscreen></iframe>';
		}
		if ( preg_match( '#vimeo\.com/(\d+)#i', $url, $m ) ) {
			return '<iframe width="500" height="281" src="https://player.vimeo.com/video/' . esc_attr( $m[1] ) . '" frameborder="0" allowfullscreen></iframe>';
		}
		return '';
	}

	private function wi_ai_example_suffix() {
		return ' ' . wi_i18n_admin_ui( '(Example — please replace)' );
	}


	private function wi_normalize_name_tokens( $name ) {
		$name = is_string( $name ) ? $name : '';
		$name = preg_replace( '/\s*\(Example.*$/i', '', $name );
		$name = strtolower( remove_accents( trim( $name ) ) );
		$name = preg_replace( '/[^a-z0-9\s-]/', ' ', $name );
		$parts = preg_split( '/[\s-]+/', $name, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( $parts as $part ) {
			if ( strlen( $part ) >= 2 ) {
				$out[] = $part;
			}
		}
		return array_values( array_unique( $out ) );
	}

	private function match_image_by_name( $images, $name, $exclude_urls = array() ) {
		if ( ! is_array( $images ) || $name === '' ) {
			return null;
		}
		$tokens = $this->wi_normalize_name_tokens( $name );
		if ( empty( $tokens ) ) {
			return null;
		}
		foreach ( $images as $img ) {
			$url = '';
			if ( is_array( $img ) && isset( $img['url'] ) ) {
				$url = $img['url'];
			} elseif ( is_string( $img ) ) {
				$url = $img;
			}
			if ( $url === '' || in_array( $url, $exclude_urls, true ) ) {
				continue;
			}
			$alt  = is_array( $img ) && isset( $img['alt'] ) ? strtolower( $img['alt'] ) : '';
			$base = strtolower( basename( parse_url( $url, PHP_URL_PATH ) ? parse_url( $url, PHP_URL_PATH ) : '' ) );
			$hay  = $base . ' ' . $alt;
			$hits = 0;
			foreach ( $tokens as $token ) {
				if ( strpos( $hay, $token ) !== false ) {
					$hits++;
				}
			}
			if ( $hits > 0 ) {
				return array(
					'url' => esc_url_raw( $url ),
					'alt' => is_array( $img ) && isset( $img['alt'] ) ? $img['alt'] : '',
				);
			}
		}
		return null;
	}

	private function wi_image_is_person_like( $img ) {
		if ( ! is_array( $img ) || empty( $img['url'] ) ) {
			return false;
		}
		$url = strtolower( $img['url'] );
		$alt = isset( $img['alt'] ) ? strtolower( $img['alt'] ) : '';
		$path = strtolower( basename( parse_url( $url, PHP_URL_PATH ) ? parse_url( $url, PHP_URL_PATH ) : '' ) );
		$hay = $path . ' ' . $alt;
		$signals = array( 'passbild', 'portrait', 'headshot', 'profile', 'team', 'author', 'testimonial', 'review' );
		foreach ( $signals as $sig ) {
			if ( $sig !== '' && strpos( $hay, $sig ) !== false ) {
				return true;
			}
		}
		return (bool) preg_match( '/\.(jpe?g|png|webp)(\?|$)/i', $url ) && strpos( $hay, 'star' ) === false && strpos( $hay, 'icon' ) === false;
	}

	private function assign_lp_role_images( $images, $host_name, $testimonials_list ) {
		$used = array();
		$host_profile = '';
		$host_match   = $host_name !== '' ? $this->match_image_by_name( $images, $host_name ) : null;
		if ( $host_match ) {
			$host_profile = $host_match['url'];
			$used[]       = $host_profile;
		} elseif ( is_user_logged_in() && function_exists( 'get_avatar_url' ) ) {
			$avatar = get_avatar_url( get_current_user_id(), array( 'size' => 300 ) );
			if ( $avatar && filter_var( $avatar, FILTER_VALIDATE_URL ) ) {
				$host_profile = esc_url_raw( $avatar );
				$used[]       = $host_profile;
			}
		}
		$content = '';
		$section = '';
		$bio     = '';
		$testimonial_images = array_fill( 0, 6, '' );
		for ( $ti = 0; $ti < 6; $ti++ ) {
			$auth = isset( $testimonials_list[ $ti ]['author'] ) ? $testimonials_list[ $ti ]['author'] : '';
			$auth = preg_replace( '/\s*\(Example.*$/i', '', $auth );
			$match = $auth !== '' ? $this->match_image_by_name( $images, $auth, $used ) : null;
			if ( $match ) {
				$testimonial_images[ $ti ] = $match['url'];
				$used[] = $match['url'];
			}
		}
		foreach ( $images as $img ) {
			$url = is_array( $img ) && isset( $img['url'] ) ? $img['url'] : ( is_string( $img ) ? $img : '' );
			if ( $url === '' || in_array( $url, $used, true ) ) {
				continue;
			}
			if ( $host_name !== '' && $this->match_image_by_name( array( $img ), $host_name ) ) {
				continue;
			}
			if ( ! $this->wi_image_is_person_like( is_array( $img ) ? $img : array( 'url' => $url ) ) ) {
				if ( $content === '' ) {
					$content = esc_url_raw( $url );
					$used[]  = $content;
				} elseif ( $section === '' ) {
					$section = esc_url_raw( $url );
					$used[]  = $section;
				} elseif ( $bio === '' ) {
					$bio = esc_url_raw( $url );
					$used[] = $bio;
				}
				continue;
			}
		}
		if ( $content === '' ) {
			foreach ( $images as $img ) {
				$url = is_array( $img ) && isset( $img['url'] ) ? $img['url'] : '';
				if ( $url !== '' && ! in_array( $url, $used, true ) && $url !== $host_profile ) {
					$content = esc_url_raw( $url );
					$used[]  = $content;
					break;
				}
			}
		}
		return array(
			'profile'             => $host_profile,
			'content'             => $content,
			'instructor_section'  => $section,
			'instructor_bio'      => $bio,
			'testimonial_images'  => $testimonial_images,
		);
	}

	private function extract_images_from_html( $body, $base_url = '' ) {
		$images = array();
		if ( ! is_string( $body ) || $body === '' ) {
			return $images;
		}
		if ( preg_match_all( '/<img\b[^>]*>/i', $body, $tag_matches ) ) {
			foreach ( $tag_matches[0] as $tag ) {
				$img_url = '';
				$alt     = '';
				if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $src_m ) ) {
					$img_url = $src_m[1];
				}
				if ( preg_match( '/\balt\s*=\s*["\']([^"\']*)["\']/i', $tag, $alt_m ) ) {
					$alt = $alt_m[1];
				}
				if ( $img_url === '' ) {
					continue;
				}
				if ( strpos( $img_url, 'http' ) !== 0 && $base_url !== '' ) {
					$parsed_url = parse_url( $base_url );
					$host_base  = $parsed_url['scheme'] . '://' . $parsed_url['host'];
					if ( isset( $parsed_url['port'] ) ) {
						$host_base .= ':' . $parsed_url['port'];
					}
					if ( strpos( $img_url, '/' ) === 0 ) {
						$img_url = $host_base . $img_url;
					} else {
						$path    = isset( $parsed_url['path'] ) ? dirname( $parsed_url['path'] ) : '';
						$img_url = $host_base . $path . '/' . $img_url;
					}
				}
				$excluded_patterns = array( 'icon', 'logo', 'favicon', 'sprite', 'button', 'badge', 'star.png', 'star-' );
				$is_excluded       = false;
				foreach ( $excluded_patterns as $pattern ) {
					if ( stripos( $img_url, $pattern ) !== false || stripos( $alt, $pattern ) !== false ) {
						$is_excluded = true;
						break;
					}
				}
				if ( ! $is_excluded && filter_var( $img_url, FILTER_VALIDATE_URL ) ) {
					$images[] = array(
						'url'    => esc_url_raw( $img_url ),
						'alt'    => sanitize_text_field( $alt ),
						'source' => 'url',
					);
				}
			}
		}
		if ( preg_match_all( '/background-image:\s*url\(["\']?([^"\']+)["\']?\)/i', $body, $bg_matches ) ) {
			foreach ( $bg_matches[1] as $img_url ) {
				if ( strpos( $img_url, 'http' ) !== 0 && $base_url !== '' ) {
					$parsed_url = parse_url( $base_url );
					$host_base  = $parsed_url['scheme'] . '://' . $parsed_url['host'];
					if ( isset( $parsed_url['port'] ) ) {
						$host_base .= ':' . $parsed_url['port'];
					}
					if ( strpos( $img_url, '/' ) === 0 ) {
						$img_url = $host_base . $img_url;
					} else {
						$path    = isset( $parsed_url['path'] ) ? dirname( $parsed_url['path'] ) : '';
						$img_url = $host_base . $path . '/' . $img_url;
					}
				}
				if ( filter_var( $img_url, FILTER_VALIDATE_URL ) ) {
					$images[] = array(
						'url'    => esc_url_raw( $img_url ),
						'alt'    => '',
						'source' => 'url',
					);
				}
			}
		}
		$unique_images = array();
		$seen_urls     = array();
		foreach ( $images as $img ) {
			if ( ! in_array( $img['url'], $seen_urls, true ) ) {
				$unique_images[] = $img;
				$seen_urls[]     = $img['url'];
			}
		}
		return array_slice( $unique_images, 0, 20 );
	}

	private function scrape_url_content( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$body = wp_remote_retrieve_body( $response );
		$text = wp_strip_all_tags( $body );

		return substr( $text, 0, 8000 );
	}

	/**
	 * Extract images from a URL's HTML content
	 */
	private function extract_images_from_url( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$body = wp_remote_retrieve_body( $response );
		return $this->extract_images_from_html( $body, $url );
	}

	/**
	 * Validate if an image URL is accessible (not 404)
	 * Uses HEAD request for efficiency
	 */
	private function validate_image_url( $url ) {
		if ( ! is_string( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		// Quick check: if it's a known reliable service, trust it (but still validate format)
		$reliable_domains = array( 'picsum.photos', 'via.placeholder.com' );
		foreach ( $reliable_domains as $domain ) {
			if ( strpos( $url, $domain ) !== false ) {
				return true; // Trust reliable services
			}
		}

		// For other URLs, do a HEAD request to check if accessible
		$response = wp_remote_head(
			$url,
			array(
				'timeout'   => 5,
				'sslverify' => true,
				'redirection' => 2,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		
		// Accept 200 (OK) and 301/302 (redirects that might work)
		return in_array( $response_code, array( 200, 301, 302, 303, 307, 308 ), true );
	}

	/**
	 * Fetch images from provided URLs first, then AI-provided URLs, then search terms, then fallback
	 * Returns 6 images: 2 for template 1, 2 for template 2, 2 for template 3
	 */
	private function fetch_images_from_urls( $images_from_urls, $ai_image_urls = array(), $image_search_terms = array() ) {
		$images = array();
		$needed = 6; // 2 images per template (profile + content/instructor)

		// Priority 1: Use images from user-provided URLs first (up to 6 needed)
		if ( ! empty( $images_from_urls ) && is_array( $images_from_urls ) ) {
			$images = array_slice( $images_from_urls, 0, $needed );
		}

		// Priority 2: Use AI-provided image URLs (these are content-related)
		// Validate each URL to ensure it's accessible (not 404)
		$remaining = $needed - count( $images );
		if ( $remaining > 0 && ! empty( $ai_image_urls ) && is_array( $ai_image_urls ) ) {
			foreach ( $ai_image_urls as $ai_url ) {
				if ( count( $images ) >= $needed ) {
					break;
				}
				// Validate URL format and accessibility
				if ( is_string( $ai_url ) && filter_var( $ai_url, FILTER_VALIDATE_URL ) ) {
					// Check if URL is accessible (not 404)
					if ( $this->validate_image_url( $ai_url ) ) {
						$images[] = array(
							'url'    => esc_url_raw( $ai_url ),
							'source' => 'ai',
						);
					} else {
						// Log invalid URL for debugging
						error_log( 'Invalid image URL (404 or inaccessible): ' . $ai_url );
					}
				}
			}
		}

		// Priority 3: Use image_search_terms to fetch images (backward compatibility)
		$remaining = $needed - count( $images );
		if ( $remaining > 0 && ! empty( $image_search_terms ) && is_array( $image_search_terms ) ) {
			$search_images = $this->fetch_images_pexels( $image_search_terms, $remaining );
			foreach ( $search_images as $search_img ) {
				if ( count( $images ) < $needed ) {
					$images[] = $search_img;
				}
			}
		}

		// Priority 4: Fill remaining slots with fallback images if needed
		$remaining = $needed - count( $images );
		if ( $remaining > 0 ) {
			// Use generic search terms if no specific terms provided
			$search_terms = ! empty( $image_search_terms ) ? $image_search_terms : array( 'business', 'professional', 'webinar', 'education', 'online learning', 'presentation' );
			$fallback_images = $this->fetch_images_pexels( $search_terms, $remaining );
			foreach ( $fallback_images as $fallback_img ) {
				if ( count( $images ) < $needed ) {
					$images[] = $fallback_img;
				}
			}
		}

		// Priority 5: Ensure we have at least 6 images (fill with Lorem Picsum if needed)
		$fallback_count = 0;
		while ( count( $images ) < $needed ) {
			// Use Lorem Picsum for final fallback images (very reliable, no rate limits)
			$fallback_id = abs( crc32( 'fallback' . $fallback_count . time() ) ) % 1000;
			$images[] = array(
				'url'    => 'https://picsum.photos/seed/' . $fallback_id . '/800/600',
				'source' => 'fallback',
			);
			$fallback_count++;
		}

		return $images;
	}


	private function strip_ai_json_fences( $raw_content ) {
		$content = preg_replace( '/^\xEF\xBB\xBF/', '', trim( (string) $raw_content ) );
		if ( strpos( $content, '```json' ) !== false ) {
			$content = preg_replace( '/^```json\n?/', '', $content );
			$content = preg_replace( '/\n?```$/', '', $content );
		} elseif ( strpos( $content, '```' ) !== false ) {
			$content = preg_replace( '/^```\n?/', '', $content );
			$content = preg_replace( '/\n?```$/', '', $content );
		}
		return trim( $content );
	}

	private function repair_ai_json_string_literals( $content ) {
		$len = strlen( $content );
		$out = '';
		$i   = 0;
		while ( $i < $len ) {
			$ch = $content[ $i ];
			if ( '"' !== $ch ) {
				$out .= $ch;
				$i++;
				continue;
			}
			$out .= '"';
			$i++;
			while ( $i < $len ) {
				$c = $content[ $i ];
				if ( '\\' === $c && $i + 1 < $len ) {
					$out .= $c . $content[ $i + 1 ];
					$i += 2;
					continue;
				}
				if ( '"' === $c ) {
					$out .= '"';
					$i++;
					break;
				}
				if ( "\r" === $c ) {
					if ( $i + 1 < $len && "\n" === $content[ $i + 1 ] ) {
						$out .= '\\n';
						$i += 2;
					} else {
						$out .= '\\n';
						$i++;
					}
					continue;
				}
				if ( "\n" === $c ) {
					$out .= '\\n';
					$i++;
					continue;
				}
				if ( "\t" === $c ) {
					$out .= '\\t';
					$i++;
					continue;
				}
				$ord = ord( $c );
				if ( $ord < 32 ) {
					$i++;
					continue;
				}
				$out .= $c;
				$i++;
			}
		}
		return $out;
	}

	private function repair_ai_json_string( $content ) {
		$fixed_content = $this->repair_ai_json_string_literals( $content );

		$fixed_content = preg_replace_callback(
			'/\"([^\"]+)\"\s+,\s*\"([^\"]+)\"\s*:\s*\"/',
			function ( $matches ) {
				if ( $matches[1] === $matches[2] ) {
					return '"' . $matches[2] . '": "';
				}
				return '"' . $matches[1] . '", "' . $matches[2] . '": "';
			},
			$fixed_content
		);

		$fixed_content = preg_replace_callback(
			'/\"([^\"]+)\"\s*:\s*\"[^\"]*\"\s*,\s*\"([^\"]+)\"\s*:\s*\"/',
			function ( $matches ) {
				if ( $matches[1] === $matches[2] ) {
					return '"' . $matches[2] . '": "';
				}
				return $matches[0];
			},
			$fixed_content
		);

		$fixed_content = preg_replace( '/,\s*([}\]])/', '$1', $fixed_content );
		$fixed_content = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $fixed_content );

		return $fixed_content;
	}

	/**
	 * Parse Perplexity model JSON content with repair fallback.
	 *
	 * @param string $raw_content Model message content.
	 * @param string $log_label   Optional log label on parse failure.
	 * @return array|null
	 */
	private function parse_perplexity_json_content( $raw_content, $log_label = '' ) {
		$content = $this->strip_ai_json_fences( $raw_content );
		$data    = json_decode( $content, true );
		if ( is_array( $data ) ) {
			return $data;
		}

		$fixed = $this->repair_ai_json_string( $content );
		$data  = json_decode( $fixed, true );
		if ( is_array( $data ) ) {
			return $data;
		}

		if ( '' !== $log_label ) {
			$this->log_ai_response( $log_label . '_parse_fail', substr( $fixed, -500 ) );
		}

		return null;
	}

	private function log_ai_response( $label, $raw_body ) {
		$upload_dir = wp_upload_dir();
		$log_file   = trailingslashit( $upload_dir['basedir'] ) . 'wi-ai-generator.log';
		$entry      = '[' . gmdate( 'Y-m-d H:i:s' ) . '] ' . $label . ":\n" . $raw_body . "\n\n";
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fwrite
		file_put_contents( $log_file, $entry, FILE_APPEND );
	}

	private function generate_webinar_content( $wizard_session, $content_from_urls = array() ) {
		if ( ! $this->perplexity_api_key ) {
			return array(
				'error' => wi_i18n_admin_ui( 'API key not configured.' ),
			);
		}

		$context = '';
		if ( isset( $content_from_urls['website'] ) ) {
			$context .= 'WEBSITE CONTENT: ' . substr( $content_from_urls['website'], 0, 6000 ) . "\n\n";
		}
		if ( isset( $content_from_urls['social'] ) && is_array( $content_from_urls['social'] ) ) {
			foreach ( $content_from_urls['social'] as $idx => $social_content ) {
				$context .= 'SOCIAL MEDIA ' . ( $idx + 1 ) . ': ' . substr( $social_content, 0, 300 ) . "\n\n";
			}
		}

		$override_language      = ! empty( $wizard_session['override_language'] ) ? sanitize_text_field( $wizard_session['override_language'] ) : '';
		$override_language_name = '' !== $override_language ? $this->get_language_name( $override_language ) : '';

		$prompt  = "Your job:\n";
		if ( '' !== $override_language ) {
			$prompt .= "- Use the selected webinar language: " . $override_language_name . " (" . $override_language . ").\n";
			$prompt .= "- Generate ALL content in that selected language.\n";
			$prompt .= "- Return detected_language exactly as " . $override_language . ".\n";
		} else {
			$prompt .= "- Detect the user's language ONLY from the webinar title, target audience, and goal.\n";
			$prompt .= "- Then generate ALL content in that same language.\n";
		}
		$prompt .= "- Return ONLY valid JSON, no markdown, no explanations, no code blocks.\n\n";

		$prompt .= "WEBINAR DETAILS:\n";
		$prompt .= 'Title: ' . addslashes( $wizard_session['webinar_title'] ) . "\n";
		$prompt .= 'Target Audience: ' . addslashes( $wizard_session['target_audience'] ) . "\n";
		$prompt .= 'Goal: ' . addslashes( $wizard_session['primary_goal'] ) . "\n\n";

		if ( ! empty( $context ) ) {
			$prompt .= "OPTIONAL CONTEXT (do NOT use for language detection):\n" . $context . "\n\n";
		}

		$prompt .= "JSON OUTPUT SCHEMA (example values are placeholders):\n";
		$prompt .= '{';
		$prompt .= '"detected_language":"de_DE",';
		$prompt .= '"detected_tone":"balanced",';
		$prompt .= '"webinar_compact_title":"Compact title (3-5 words max, based on webinar content)",';
		$prompt .= '"webinar_desc":"Write 200-300 word description",';
		$prompt .= '"countdown_headline":"Main headline",';
		$prompt .= '"countdown_subheadline":"Subheadline",';
		$prompt .= '"email_signup_subject":"Subject line",';
		$prompt .= '"email_signup_body_html":"HTML email body with {FULLNAME} {DATE} {TITLE} {HOST} {WEBINARURL} {WEBINARDESC} placeholders - MUST include a clickable button/link with {WEBINARURL} in href attribute",';
		$prompt .= '"email_signup_heading":"Email heading text",';
		$prompt .= '"email_signup_preview":"Email preview text",';
		$prompt .= '"email_reminder_1_subject":"1 day reminder subject",';
		$prompt .= '"email_reminder_1_body_html":"HTML email body with {FULLNAME} {DATE} {TITLE} {HOST} {WEBINARURL} {WEBINARDESC} placeholders - MUST include a clickable button/link with {WEBINARURL} in href attribute",';
		$prompt .= '"email_reminder_1_heading":"Reminder 1 heading",';
		$prompt .= '"email_reminder_1_preview":"Reminder 1 preview",';
		$prompt .= '"email_reminder_2_subject":"1 hour reminder subject",';
		$prompt .= '"email_reminder_2_body_html":"HTML email body with {FULLNAME} {DATE} {TITLE} {HOST} {WEBINARURL} {WEBINARDESC} placeholders - MUST include a clickable button/link with {WEBINARURL} in href attribute",';
		$prompt .= '"email_reminder_2_heading":"Reminder 2 heading",';
		$prompt .= '"email_reminder_2_preview":"Reminder 2 preview",';
		$prompt .= '"email_live_subject":"Live email subject",';
		$prompt .= '"email_live_body_html":"HTML email body with {FULLNAME} {DATE} {TITLE} {HOST} {WEBINARURL} {WEBINARDESC} placeholders - MUST include a clickable button/link with {WEBINARURL} in href attribute",';
		$prompt .= '"email_live_heading":"Live email heading",';
		$prompt .= '"email_live_preview":"Live email preview",';
		$prompt .= '"email_replay_subject":"Replay subject",';
		$prompt .= '"email_replay_body_html":"HTML email body with {FULLNAME} {DATE} {TITLE} {HOST} {WEBINARURL} {WEBINARDESC} placeholders - MUST include a clickable button/link with {WEBINARURL} in href attribute",';
		$prompt .= '"email_replay_heading":"Replay heading",';
		$prompt .= '"email_replay_preview":"Replay preview",';
		$prompt .= '"webinar_start_time":"Suggested start time (e.g., 09:30 AM) based on target audience timezone and availability",';
		$prompt .= '"webinar_start_time_submit":"Same as webinar_start_time (e.g., 09:30 AM)",';
		$prompt .= '"system_strings":{';
		$prompt .= '"lp_optin_name":"Form field label for first name",';
		$prompt .= '"lp_optin_email":"Form field label for email",';
		$prompt .= '"ar_name":"Form field label for full name",';
		$prompt .= '"ar_email":"Form field label for email address",';
		$prompt .= '"gdpr_heading":"GDPR consent heading text",';
		$prompt .= '"raw_optin_code":"Form field labels HTML (Name: <br>Email: <br>)",';
		$prompt .= '"live_dash_btn_text":"Dashboard button text",';
		$prompt .= '"live_console_footer_area_content":"Footer text with {{currentYear}} placeholder",';
		$prompt .= '"qstn_notification_email_sbj":"Question notification email subject with {webinarTitle}",';
		$prompt .= '"qstn_notification_email_body":"Question notification email body with {support} {attendee} {webinarTitle} {link}",';
		$prompt .= '"qstn_answer_email_body":"Question answer email body with {ATTENDEE} {QUESTION} {ANSWER} {SUPPORTNAME}",';
		$prompt .= '"qstn_answer_email_footer_powered_by":"Footer text: Powered by",';
		$prompt .= '"qstn_answer_email_footer_tagline":"Footer tagline text",';
		$prompt .= '"qstn_answer_email_footer_copyright":"Footer copyright with {YEAR}",';
		$prompt .= '"live_cta_tab_text":"Live CTA tab text",';
		$prompt .= '"email_notiff_5_heading":"Email notification 5 heading",';
		$prompt .= '"email_notiff_5_preview":"Email notification 5 preview",';
		$prompt .= '"email_notiff_sbj_5":"Email notification 5 subject with {TITLE}",';
		$prompt .= '"email_notiff_body_5":"Email notification 5 body with {FULLNAME} {TITLE} {HOST} {LINK}"';
		$prompt .= '}';
		$prompt .= "}\n\n";

		$prompt .= "REQUIREMENTS:\n";
		$prompt .= "- Use exactly one language, the language detected from title/audience/goal.\n";
		$prompt .= "- detected_language MUST be in WordPress locale format (e.g. de_DE, en_US, es_ES, fr_FR, zh_CN, ja_JP, ko_KR, ar_SA, ru_RU, pt_BR, it_IT, nl_NL).\n";
		$prompt .= "- All strings (description, countdown, emails, headings, previews, system_strings) must be in that language.\n";
		$prompt .= "- Return ONLY valid JSON with NO syntax errors.\n";
		$prompt .= "- CRITICAL: Each key must appear ONLY ONCE. Do NOT duplicate any keys.\n";
		$prompt .= "- CRITICAL: Every key must have a value. Format: \"key\":\"value\".\n";
		$prompt .= "- CRITICAL: No trailing commas before closing braces } or brackets ].\n";
		$prompt .= "- STRICT KEYS: Use EXACTLY these keys and DO NOT rename or add others:
		detected_language, detected_tone, webinar_compact_title, webinar_desc,
		countdown_headline, countdown_subheadline,
		email_signup_subject, email_signup_body_html, email_signup_heading, email_signup_preview,
		email_reminder_1_subject, email_reminder_1_body_html, email_reminder_1_heading, email_reminder_1_preview,
		email_reminder_2_subject, email_reminder_2_body_html, email_reminder_2_heading, email_reminder_2_preview,
		email_live_subject, email_live_body_html, email_live_heading, email_live_preview,
		email_replay_subject, email_replay_body_html, email_replay_heading, email_replay_preview,
		webinar_start_time, webinar_start_time_submit, system_strings.\n";

		$prompt .= "- webinar_compact_title: 3–5 word compact title based on the webinar topic.\n";

		$prompt .= "- CRITICAL CONTEXT: The user is ALREADY REGISTERED for the webinar.
		DO NOT write registration or signup copy.
		DO NOT say 'Register', 'Sign up', 'Save your seat', or similar.\n";

		$prompt .= "- EMAIL PURPOSE DEFINITIONS (VERY IMPORTANT):\n";
		$prompt .= "email_signup_body_html: Registration CONFIRMATION email. Confirm attendance and provide the webinar access link.\n";
		$prompt .= "email_reminder_1_body_html: Reminder email sent 1 DAY before the webinar.\n";
		$prompt .= "email_reminder_2_body_html: Reminder email sent 1 HOUR before the webinar.\n";
		$prompt .= "email_live_body_html: Notification email sent WHEN the webinar is LIVE.\n";
		$prompt .= "email_replay_body_html: Follow-up email sent AFTER the webinar with replay access.\n";

		$prompt .= "- CRITICAL LINK REQUIREMENT:
		ALL email bodies MUST include at least ONE clickable HTML link or button using {WEBINARURL} in the href attribute.
		Example:
		<a href=\"{WEBINARURL}\">Join the Webinar</a>
		or
		<a href=\"{WEBINARURL}\" style=\"background:#4CAF50;color:#fff;padding:14px 28px;text-decoration:none;border-radius:5px;display:inline-block;\">Watch Now</a>\n";

		$prompt .= "- DO NOT include the webinar description in any email body.
		DO NOT use {WEBINARDESC} in emails.\n";

		$prompt .= "- PLACEHOLDER RULES (STRICT):
		Use ONLY the following placeholders if needed:
		{FULLNAME}, {DATE}, {TITLE}, {HOST}, {WEBINARURL}
		DO NOT invent or use any other placeholders.\n";

		$prompt .= "- TONE RULES:
		Emails must match their purpose:
		• Confirmation: reassuring and clear
		• Reminders: short, time-focused
		• Live: urgent and action-oriented
		• Replay: friendly and informative
		Avoid hype or sales language.\n";

		$prompt .= "- Email bodies must be VALID HTML and formatted for email clients (no scripts, no forms).\n";

		$prompt .= "- webinar_start_time and webinar_start_time_submit: Suggest a suitable time formatted as \"09:30 AM\".\n";
		$prompt .= "- Do NOT include citations like [1] [2] in any text.\n";
		$prompt .= "- Before returning, validate your JSON is syntactically correct.\n";

		$messages = array(
			array(
				'role'    => 'system',
				'content' => 'You are a marketing and webinar copy assistant. '
						. 'You always respond with valid JSON only, following the user\'s schema.',
			),
			array(
				'role'    => 'user',
				'content' => $prompt,
			),
		);

		$response = wp_remote_post(
			'https://api.perplexity.ai/chat/completions',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->perplexity_api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => 'sonar-pro',
						'messages'   => $messages,
						'temperature'=> 0.5,
						'max_tokens' => 3000,
					)
				),
				'timeout' => 120,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'Network error:' ) . ' ' . $response->get_error_message(),
			);
		}

		$raw_body = wp_remote_retrieve_body( $response );
		$this->log_ai_response( 'webinar_content', $raw_body );

		$body = json_decode( $raw_body, true );
		if ( isset( $body['error'] ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'API Error:' ) . ' ' . ( isset( $body['error']['message'] ) ? $body['error']['message'] : wi_i18n_admin_ui( 'Unknown error' ) ),
			);
		}

		if ( ! isset( $body['choices'][0]['message']['content'] ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'Invalid API response.' ),
			);
		}

		$content = $body['choices'][0]['message']['content'];
		$ai_data = $this->parse_perplexity_json_content( $content, 'webinar_content' );
		if ( ! is_array( $ai_data ) ) {
			$json_error = json_last_error_msg();
			return array(
				'error' => wi_i18n_admin_ui( 'AI returned invalid JSON. Error:' ) . ' ' . $json_error . '. ' . wi_i18n_admin_ui( 'Please check the log file for details.' ),
			);
		}

		$detected_lang = isset( $ai_data['detected_language'] ) ? $ai_data['detected_language'] : 'en';

		return array(
			'content'  => $ai_data,
			'language' => $detected_lang,
		);
	}


	private function get_wi_base_template( $webinar_type = 'live' ) {
		// Validate webinar type
		if ( ! in_array( $webinar_type, array( 'live', 'evergreen' ), true ) ) {
			$webinar_type = 'live';
		}

		// Select template file based on webinar type
		if ( $webinar_type === 'evergreen' ) {
			$template_file = WI_AI_GEN_PATH . 'templates/wi-base-template-evergreen.json';
		} else {
		$template_file = WI_AI_GEN_PATH . 'templates/wi-base-template.json';
		}

		if ( ! file_exists( $template_file ) ) {
			return null;
		}

		$content = file_get_contents( $template_file );
		return json_decode( $content, true );
	}

	private function generate_landing_page_content( $wizard_session, $detected_language = 'en_US', $harvested_context = '', $host_name = '' ) {
		if ( ! $this->perplexity_api_key ) {
			return array(
				'error' => wi_i18n_admin_ui( 'API key not configured.' ),
			);
		}

		$lang_code = strtolower( substr( $detected_language, 0, 2 ) );
		$lang_name = $this->get_language_name( $detected_language );

		$prompt  = "CRITICAL: The webinar content was generated in " . $lang_name . " (language code: " . $detected_language . ").\n";
		$prompt .= "You MUST generate ALL content in the SAME language: " . $lang_name . ".\n";
		$prompt .= "Do NOT detect or change the language - use " . $lang_name . " for ALL text.\n";
		$prompt .= "Return ONLY valid JSON, no markdown, no explanations.\n\n";

		$prompt .= "WEBINAR DETAILS:\n";
		$prompt .= 'Title: ' . addslashes( $wizard_session['webinar_title'] ) . "\n";
		$prompt .= 'Target Audience: ' . addslashes( $wizard_session['target_audience'] ) . "\n";
		$prompt .= 'Goal: ' . addslashes( $wizard_session['primary_goal'] ) . "\n";
		$prompt .= 'Language: ' . $lang_name . " (" . $detected_language . ")\n";
		if ( $host_name !== '' ) {
			$prompt .= 'Host name (use verbatim for instructor_name): ' . addslashes( $host_name ) . "\n";
		}
		$prompt .= "\n";

		if ( $harvested_context !== '' ) {
			$prompt .= "EXISTING HOST CONTENT (source material — translate into " . $lang_name . " when the source language differs):\n";
			$prompt .= $harvested_context . "\n";
			$prompt .= "BOUNDARIES — what you may replace:\n";
			$prompt .= "- TEXT (About, FAQ, benefits, contact, testimonials): use the block above for facts and tone, but output ONLY in " . $lang_name . ". Translate if needed; never leave English on the page when the webinar language is " . $detected_language . ".\n";
			$prompt .= "- HOST NAME: use the provided host name verbatim for instructor_name. Do NOT invent a different host name.\n";
			$prompt .= "- IMAGES: you do NOT choose image URLs. The system maps host/testimonial photos from the site by name and alt text. Return image_search_terms for topic imagery only (not people).\n";
			$prompt .= "- VIDEO: do NOT invent a host video URL. Only suggest suggested_youtube_url if no host video exists (benchmark example).\n";
			$prompt .= "- TESTIMONIALS: only real quotes/names from the block above. If you must invent a missing slot, append exactly: (Example — please replace) to the author field.\n\n";
		} else {
			$prompt .= "BOUNDARIES: No harvested host content. You may generate copy, but mark every testimonial author with suffix (Example — please replace). Do NOT invent host video URLs.\n\n";
		}

		$prompt .= "IMPORTANT - TEMPLATE STRUCTURE PRESERVATION:\n";
		$prompt .= "- The landing page templates (template_1, template_2, template_3) will be generated with a fixed HTML/Gutenberg structure.\n";
		$prompt .= "- You are ONLY providing TEXT CONTENT and IMAGE SEARCH TERMS.\n";
		$prompt .= "- DO NOT generate HTML, Gutenberg blocks, or any template code.\n";
		$prompt .= "- DO NOT include any HTML tags, CSS, or structural elements in your response.\n";
		$prompt .= "- ONLY provide plain text content that will be inserted into existing template structures.\n";
		$prompt .= "- The template code (HTML divs, classes, Gutenberg blocks, shortcodes) will remain unchanged.\n\n";

		$prompt .= "PARTICIPANT COPY TONE (user_journey — required):\n";
		$prompt .= "- Warm, calm, trustworthy; one clear next step per section.\n";
		$prompt .= "- No ALL CAPS hype, no fake stats, no plugin marketing, no email-list growth spam.\n";
		$prompt .= "- FAQ answers: how to join, reminders, mobile, replay — not WordPress or plugin features.\n";
		$prompt .= "- Features bullets: what the attendee gets (link, reminder, calendar), not host admin tools.\n";
		$prompt .= "- Testimonials: believable attendee quotes; mark invented authors with (Example — please replace).\n";
		$prompt .= "- CTA buttons: sentence case, e.g. Register now — not Register Now.\n\n";

		$prompt .= "JSON OUTPUT SCHEMA (example values are placeholders - provide ONLY plain text, NO HTML):\n";
		$prompt .= '{';
		$prompt .= '"hero_headline":"Powerful benefit-driven headline",';
		$prompt .= '"hero_subheadline":"Supporting value statement (50 words max)",';
		$prompt .= '"about_title":"About This Webinar",';
		$prompt .= '"about_description":"2-3 sentences about learning outcomes",';
		$prompt .= '"key_learnings_label":"Key Learnings (or translated equivalent)",';
		$prompt .= '"key_learnings":["Learning point 1","Learning point 2","Learning point 3"],';
		$prompt .= '"instructor_label":"Instructor (or translated equivalent)",';
		$prompt .= '"instructor_name":"Instructor Name or Expert",';
		$prompt .= '"instructor_title":"Title/Role (e.g. Marketing Expert)",';
		$prompt .= '"instructor_bio":"1-2 sentences about expertise and experience",';
		$prompt .= '"instructor_achievements":["Achievement 1","Achievement 2"],';
		$prompt .= '"webinar_includes_label":"This webinar includes (or translated equivalent)",';
		$prompt .= '"webinar_includes":["Benefit 1","Benefit 2","Benefit 3","Benefit 4"],';
		$prompt .= '"cta_button_text":"Register now",';
		$prompt .= '"faq_section_title":"Frequently Asked Questions (or translated equivalent)",';
		$prompt .= '"faq_section_description":"Brief description of FAQ section",';
		$prompt .= '"faq_items":[{"question":"Question 1","answer":"Answer 1"},{"question":"Question 2","answer":"Answer 2"},{"question":"Question 3","answer":"Question 3"},{"question":"Question 4","answer":"Answer 4"}],';
		$prompt .= '"testimonials_section_title":"Testimonials section title",';
		$prompt .= '"testimonials_section_description":"Brief description of testimonials",';
		$prompt .= '"testimonials":[{"text":"Testimonial 1","author":"Name 1"},{"text":"Testimonial 2","author":"Name 2"},{"text":"Testimonial 3","author":"Name 3"},{"text":"Testimonial 4","author":"Name 4"},{"text":"Testimonial 5","author":"Name 5"},{"text":"Testimonial 6","author":"Name 6"}],';
		$prompt .= '"suggested_youtube_url":"REQUIRED if no host MP4/embed found: topic-related YouTube URL as benchmark example",';
		$prompt .= '"features_section_title":"Features section title",';
		$prompt .= '"features_section_description":"Brief description of features",';
		$prompt .= '"features":["Feature 1 description","Feature 2 description","Feature 3 description","Feature 4 description","Feature 5 description","Feature 6 description"],';
		$prompt .= '"final_cta_headline":"Final call-to-action headline",';
		$prompt .= '"final_cta_description":"Final call-to-action description",';
		$prompt .= '"final_cta_button_text":"Bottom CTA button label (jump to registration at top)",';
		$prompt .= '"template_1_title":"Page title for template 1 (based on webinar content)",';
		$prompt .= '"template_2_title":"Page title for template 2 (based on webinar content)",';
		$prompt .= '"template_3_title":"Page title for template 3 (based on webinar content)",';
		$prompt .= '"image_search_terms":["search term 1","search term 2","search term 3","search term 4","search term 5","search term 6"]';
		$prompt .= "}\n\n";

		$prompt .= "LANGUAGE REQUIREMENTS:\n";
		$prompt .= "- ALL text content MUST be in " . $lang_name . " (the same language as the webinar: " . $detected_language . ").\n";
		$prompt .= "- Do NOT use English for text content if the webinar is in another language.\n";
		$prompt .= "- Return ONLY valid JSON with plain text values (NO HTML tags, NO Gutenberg blocks, NO template code).\n";
		$prompt .= "- STRICT KEYS: Use EXACTLY these keys: hero_headline, hero_subheadline, about_title, about_description, key_learnings_label, key_learnings, instructor_label, instructor_name, instructor_title, instructor_bio, instructor_achievements, webinar_includes_label, webinar_includes, cta_button_text, faq_section_title, faq_section_description, faq_items, testimonials_section_title, testimonials_section_description, testimonials, suggested_youtube_url, features_section_title, features_section_description, features, final_cta_headline, final_cta_description, final_cta_button_text, template_1_title, template_2_title, template_3_title, image_search_terms.\n";
		$prompt .= "- IMAGE_SEARCH_TERMS: Provide 6 short phrases describing images that match the webinar topic '" . addslashes( $wizard_session['webinar_title'] ) . "'.\n";
		$prompt .= "- Do NOT return image URLs; only return descriptive search terms.\n";
		$prompt .= "- Do NOT include citations, references, or bracketed numbers like [1] [2] in any text.\n";

		$messages = array(
			array(
				'role'    => 'system',
				'content' => 'You are a landing page copy assistant for webinars. '
						. 'Write warm, trustworthy participant-facing copy (user_journey tone): clear next step, no hype, no fake urgency, no industry secrets clichés, no Lorem ipsum. '
						. 'FAQ and features must help attendees join and feel welcome — not describe the WebinarIgnition plugin. '
						. 'Use sentence case for buttons (e.g. Register now). '
						. 'Every string value must be in the webinar language requested in the user message — never default to English when another locale is specified. '
						. 'Always respond with valid JSON only.',
			),
			array(
				'role'    => 'user',
				'content' => $prompt,
			),
		);

		$response = wp_remote_post(
			'https://api.perplexity.ai/chat/completions',
			array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $this->perplexity_api_key,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'model'      => 'sonar-pro',
						'messages'   => $messages,
						'temperature'=> 0.7,
						'max_tokens' => 2000,
					)
				),
				'timeout' => 120,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'Network error:' ) . ' ' . $response->get_error_message(),
			);
		}

		$raw_body = wp_remote_retrieve_body( $response );
		$this->log_ai_response( 'landing_page', $raw_body );

		$body = json_decode( $raw_body, true );
		if ( isset( $body['error'] ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'API Error:' ) . ' ' . ( isset( $body['error']['message'] ) ? $body['error']['message'] : wi_i18n_admin_ui( 'Unknown error' ) ),
			);
		}

		if ( ! isset( $body['choices'][0]['message']['content'] ) ) {
			return array(
				'error' => wi_i18n_admin_ui( 'Invalid API response.' ),
			);
		}

		$content = $body['choices'][0]['message']['content'];
		$lp_data = $this->parse_perplexity_json_content( $content, 'landing_page' );
		if ( ! is_array( $lp_data ) ) {
			$json_error = json_last_error_msg();
			return array(
				'error' => wi_i18n_admin_ui( 'Landing page generation failed.' ) . ' ' . $json_error,
			);
		}

		// Ensure image_search_terms exists and is an array for your existing fetch_images_from_urls() flow.
		if ( ! isset( $lp_data['image_search_terms'] ) || ! is_array( $lp_data['image_search_terms'] ) ) {
			$lp_data['image_search_terms'] = array();
		}

		// Keep compatibility: no hard requirement for image_urls; your fetch_images_from_urls() already falls back.
		if ( ! isset( $lp_data['image_urls'] ) ) {
			$lp_data['image_urls'] = array();
		}

		return $lp_data;
	}


	/**
	 * Fetch images from Pexels based on search terms
	 * Returns different, content-related images for each search term
	 */
	private function fetch_images_pexels( $search_terms = array(), $count = 6 ) {
		$images = array();

		// If no search terms provided, use generic terms
		if ( empty( $search_terms ) ) {
			$search_terms = array( 'business', 'professional', 'webinar', 'education', 'online learning', 'presentation' );
		}

		// Clean and prepare search terms (remove special characters, use English keywords)
		$cleaned_terms = array();
		foreach ( $search_terms as $term ) {
			// Remove non-ASCII characters and convert to lowercase
			$cleaned = preg_replace( '/[^a-zA-Z0-9\s]/', '', $term );
			$cleaned = strtolower( trim( $cleaned ) );
			// If term is too long or contains multiple words, use first meaningful word
			$words = explode( ' ', $cleaned );
			$cleaned_term = ! empty( $words[0] ) ? $words[0] : 'business';
			// Map common non-English terms to English equivalents for image search
			$cleaned_term = $this->translate_search_term( $cleaned_term );
			$cleaned_terms[] = $cleaned_term;
		}
		
		// Remove duplicates while preserving order
		$cleaned_terms = array_values( array_unique( $cleaned_terms ) );
		
		// If we have fewer terms than needed, repeat them
		while ( count( $cleaned_terms ) < $count ) {
			$cleaned_terms = array_merge( $cleaned_terms, $cleaned_terms );
		}
		
		$used_seeds = array(); // Track used seeds to ensure variety
		
		for ( $i = 0; $i < $count; $i++ ) {
			$search_term = $cleaned_terms[ $i % count( $cleaned_terms ) ];
			
			// Create a unique seed for each image based on term and index
			$hash = md5( $search_term . $i . time() );
			$seed = abs( crc32( $hash ) ) % 10000;
			
			// Ensure unique seed
			while ( in_array( $seed, $used_seeds, true ) ) {
				$seed = ( $seed + 1 ) % 10000;
			}
			$used_seeds[] = $seed;
			
			// Use Pexels directly (topic-based photo IDs)
			$image_url = $this->get_pexels_image_by_topic( $search_term, $seed );
			
			$images[] = array(
				'url'    => $image_url,
				'source' => 'pexels',
			);
		}

		return $images;
	}

	/**
	 * Translate non-English search terms to English for image search APIs
	 */
	private function translate_search_term( $term ) {
		$translations = array(
			// German
			'pflanzen' => 'plants', 'kräuter' => 'herbs', 'medizin' => 'medicine', 'gesundheit' => 'health',
			'professionell' => 'professional', 'geschäft' => 'business', 'bildung' => 'education',
			// French
			'plantes' => 'plants', 'herbes' => 'herbs', 'médecine' => 'medicine', 'santé' => 'health',
			'professionnel' => 'professional', 'affaires' => 'business', 'éducation' => 'education',
			// Spanish
			'plantas' => 'plants', 'hierbas' => 'herbs', 'medicina' => 'medicine', 'salud' => 'health',
			'profesional' => 'professional', 'negocio' => 'business', 'educación' => 'education',
			// Common terms
			'medicinal' => 'medicine', 'remedy' => 'health', 'wellness' => 'health', 'therapy' => 'health',
			'expert' => 'professional', 'instructor' => 'teacher', 'teacher' => 'education',
		);
		
		$term_lower = strtolower( $term );
		return isset( $translations[ $term_lower ] ) ? $translations[ $term_lower ] : $term;
	}

	/**
	 * Get free image URL based on topic and seed
	 * Uses multiple reliable free image services as fallbacks
	 */
	private function get_pexels_image_by_topic( $topic, $seed ) {
		// Use Lorem Picsum (picsum.photos) - very reliable free image service
		// It provides random images with consistent seeds for the same ID
		// Format: https://picsum.photos/seed/{seed}/800/600
		
		// Create a unique image ID based on topic and seed
		$image_id = abs( crc32( $topic . $seed ) ) % 1000;
		
		// Use Lorem Picsum with seed for consistent images
		// This service is very reliable and doesn't have rate limits
		return 'https://picsum.photos/seed/' . $image_id . '/800/600';
	}

	private function generate_landing_page_html( $lp_content, $images, $template_number = 1 ) {
		$fallback_id_1 = abs( crc32( 'hero' . time() ) ) % 1000;
		$fallback_id_2 = abs( crc32( 'content' . time() ) ) % 1000;
		$fallback_id_3 = abs( crc32( 'instructor' . time() ) ) % 1000;
		
		$hero_img       = isset( $images[0] ) && isset( $images[0]['url'] ) ? $images[0]['url'] : 'https://picsum.photos/seed/' . $fallback_id_1 . '/800/600';
		$content_img    = isset( $images[1] ) && isset( $images[1]['url'] ) ? $images[1]['url'] : 'https://picsum.photos/seed/' . $fallback_id_2 . '/800/600';
		$instructor_img = isset( $images[2] ) && isset( $images[2]['url'] ) ? $images[2]['url'] : 'https://picsum.photos/seed/' . $fallback_id_3 . '/800/600';

		if ( $template_number === 1 ) {
			$html  = '<!-- Template 1: Content-focused layout with signup on right -->';
			$html .= '<div class="wi-ai-template-1">';
			$html .= '<h1>' . wp_kses_post( isset( $lp_content['hero_headline'] ) ? $lp_content['hero_headline'] : '' ) . '</h1>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['hero_subheadline'] ) ? $lp_content['hero_subheadline'] : '' ) . '</p>';
			$html .= '<img src="' . esc_url( $hero_img ) . '" alt="Webinar" style="max-width:100%;border-radius:10px;margin:20px 0;" />';
			$html .= '<h2>' . wp_kses_post( isset( $lp_content['about_title'] ) ? $lp_content['about_title'] : '' ) . '</h2>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['about_description'] ) ? $lp_content['about_description'] : '' ) . '</p>';

			$key_learnings_label = isset( $lp_content['key_learnings_label'] ) ? $lp_content['key_learnings_label'] : 'Key Learnings';
			$html .= '<h3>' . wp_kses_post( $key_learnings_label ) . '</h3><ul>';
			if ( isset( $lp_content['key_learnings'] ) && is_array( $lp_content['key_learnings'] ) ) {
				foreach ( $lp_content['key_learnings'] as $learning ) {
					$html .= '<li>' . wp_kses_post( $learning ) . '</li>';
				}
			}
			$html .= '</ul>';

			$instructor_label = isset( $lp_content['instructor_label'] ) ? $lp_content['instructor_label'] : 'Instructor';
			$html .= '<div class="wi-ai-instructor-box" style="margin-top:30px;padding:20px;background:#f9f9f9;border-radius:10px;">';
			$html .= '<h2>' . wp_kses_post( $instructor_label ) . '</h2>';
			$html .= '<img src="' . esc_url( $instructor_img ) . '" alt="Instructor" style="max-width:150px;border-radius:50%;margin-bottom:15px;" />';
			$html .= '<p><strong>' . wp_kses_post( isset( $lp_content['instructor_name'] ) ? $lp_content['instructor_name'] : '' ) . '</strong></p>';
			$html .= '<p><em>' . wp_kses_post( isset( $lp_content['instructor_title'] ) ? $lp_content['instructor_title'] : '' ) . '</em></p>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['instructor_bio'] ) ? $lp_content['instructor_bio'] : '' ) . '</p>';
			$html .= '</div>';

			$html .= '<div class="wi-ai-reg-block" style="margin-top:30px;">';
			$html .= '[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" backgroundcolor="transparent" readonly="false"]';
			$html .= '</div>';

			$html .= '</div>';

			return $html;
		}

		if ( $template_number === 2 ) {
			$html  = '<!-- Template 2: Signup first, content below -->';
			$html .= '<div class="wi-ai-template-2">';

			$html .= '<div class="wi-ai-reg-block" style="margin-bottom:40px;">';
			$html .= '[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" backgroundcolor="transparent" readonly="false"]';
			$html .= '</div>';

			$html .= '<h1>' . wp_kses_post( isset( $lp_content['hero_headline'] ) ? $lp_content['hero_headline'] : '' ) . '</h1>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['hero_subheadline'] ) ? $lp_content['hero_subheadline'] : '' ) . '</p>';

			$html .= '<h2>' . wp_kses_post( isset( $lp_content['about_title'] ) ? $lp_content['about_title'] : '' ) . '</h2>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['about_description'] ) ? $lp_content['about_description'] : '' ) . '</p>';

			$key_learnings_label = isset( $lp_content['key_learnings_label'] ) ? $lp_content['key_learnings_label'] : 'Key Learning Points';
			$html .= '<h3>' . wp_kses_post( $key_learnings_label ) . '</h3><ul>';
			if ( isset( $lp_content['key_learnings'] ) && is_array( $lp_content['key_learnings'] ) ) {
				foreach ( $lp_content['key_learnings'] as $learning ) {
					$html .= '<li>' . wp_kses_post( $learning ) . '</li>';
				}
			}
			$html .= '</ul>';

			$instructor_label = isset( $lp_content['instructor_label'] ) ? $lp_content['instructor_label'] : 'Instructor';
			$html .= '<div class="wi-ai-instructor-box" style="margin-top:30px;padding:20px;background:#f9f9f9;border-radius:10px;">';
			$html .= '<h2>' . wp_kses_post( $instructor_label ) . '</h2>';
			$html .= '<img src="' . esc_url( $instructor_img ) . '" alt="Instructor" style="max-width:150px;border-radius:50%;margin-bottom:15px;" />';
			$html .= '<p><strong>' . wp_kses_post( isset( $lp_content['instructor_name'] ) ? $lp_content['instructor_name'] : '' ) . '</strong></p>';
			$html .= '<p><em>' . wp_kses_post( isset( $lp_content['instructor_title'] ) ? $lp_content['instructor_title'] : '' ) . '</em></p>';
			$html .= '<p>' . wp_kses_post( isset( $lp_content['instructor_bio'] ) ? $lp_content['instructor_bio'] : '' ) . '</p>';
			$html .= '</div>';

			$html .= '</div>';

			return $html;
		}

		$html  = '<!-- Template 3: Hero image prominent, expert box, content-rich -->';
		$html .= '<div class="wi-ai-template-3" style="text-align:center;">';

		$html .= '<img src="' . esc_url( $hero_img ) . '" alt="Webinar" style="max-width:100%;border-radius:15px;margin-bottom:40px;" />';

		$html .= '<div style="text-align:left;">';
		$html .= '<h1>' . wp_kses_post( isset( $lp_content['hero_headline'] ) ? $lp_content['hero_headline'] : '' ) . '</h1>';
		$html .= '<p>' . wp_kses_post( isset( $lp_content['hero_subheadline'] ) ? $lp_content['hero_subheadline'] : '' ) . '</p>';

		$html .= '<h2>' . wp_kses_post( isset( $lp_content['about_title'] ) ? $lp_content['about_title'] : '' ) . '</h2>';
		$html .= '<p>' . wp_kses_post( isset( $lp_content['about_description'] ) ? $lp_content['about_description'] : '' ) . '</p>';

		$key_learnings_label = isset( $lp_content['key_learnings_label'] ) ? $lp_content['key_learnings_label'] : 'Key Learning Points';
		$html .= '<h3>' . wp_kses_post( $key_learnings_label ) . '</h3><ul>';
		if ( isset( $lp_content['key_learnings'] ) && is_array( $lp_content['key_learnings'] ) ) {
			foreach ( $lp_content['key_learnings'] as $learning ) {
				$html .= '<li>' . wp_kses_post( $learning ) . '</li>';
			}
		}
		$html .= '</ul>';

		$instructor_label = isset( $lp_content['instructor_label'] ) ? $lp_content['instructor_label'] : 'The Instructor';
		$html .= '<div style="margin-top:40px;padding:30px;background:#f9f9f9;border-radius:15px;text-align:center;">';
		$html .= '<h2>' . wp_kses_post( $instructor_label ) . '</h2>';
		$html .= '<img src="' . esc_url( $instructor_img ) . '" alt="Instructor" style="max-width:150px;border-radius:50%;margin:0 auto 15px;display:block;" />';
		$html .= '<p><strong>' . wp_kses_post( isset( $lp_content['instructor_name'] ) ? $lp_content['instructor_name'] : '' ) . '</strong></p>';
		$html .= '<p><em>' . wp_kses_post( isset( $lp_content['instructor_title'] ) ? $lp_content['instructor_title'] : '' ) . '</em></p>';
		$html .= '<p>' . wp_kses_post( isset( $lp_content['instructor_bio'] ) ? $lp_content['instructor_bio'] : '' ) . '</p>';
		$html .= '</div>';

		$html .= '<div class="wi-ai-reg-block" style="margin-top:40px;">';
		$html .= '[wi_webinar_block id="[WEBINAR_ID]" block="reg_optin_section" backgroundcolor="transparent" readonly="false"]';
		$html .= '</div>';

		$html .= '</div>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Remove escaping slashes from shortcodes in template content
	 * Recursively processes arrays and strings to fix shortcodes like \[wi_webinar_block to [wi_webinar_block
	 */
	private function remove_shortcode_escaping( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$data[ $key ] = $this->remove_shortcode_escaping( $value );
			}
		} elseif ( is_string( $data ) ) {
			// Remove backslashes before square brackets that start shortcodes
			// Pattern: \[wi_ or \[any_shortcode_name
			$data = preg_replace( '/\\\\(\[wi_[^\]]+\])/', '$1', $data );
			// Also handle any other shortcode patterns that might be escaped
			$data = preg_replace( '/\\\\(\[[a-z_]+[^\]]*\])/', '$1', $data );
		}
		return $data;
	}

	/**
	 * Recursively clean UTF-8 encoding in arrays and strings
	 * Fixes malformed UTF-8 characters that can cause json_encode to fail
	 */
	private function clean_utf8_recursive( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$data[ $key ] = $this->clean_utf8_recursive( $value );
			}
		} elseif ( is_string( $data ) ) {
			// First, try to fix encoding using mb_convert_encoding
			$cleaned = mb_convert_encoding( $data, 'UTF-8', 'UTF-8' );
			
			// If mb_convert_encoding didn't help, try iconv with IGNORE flag
			if ( function_exists( 'iconv' ) && ! mb_check_encoding( $cleaned, 'UTF-8' ) ) {
				$cleaned = @iconv( 'UTF-8', 'UTF-8//IGNORE', $data );
				if ( $cleaned === false ) {
					$cleaned = $data; // Fallback to original if iconv fails
				}
			}
			
			// Remove control characters except newlines, tabs, and carriage returns
			$cleaned = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $cleaned );
			
			// Final validation - ensure it's valid UTF-8
			if ( ! mb_check_encoding( $cleaned, 'UTF-8' ) ) {
				// Last resort: remove all non-UTF-8 characters
				$cleaned = mb_convert_encoding( $cleaned, 'UTF-8', 'UTF-8' );
			}
			
			$data = $cleaned;
		}
		return $data;
	}

	private function merge_content_into_template( $template, $ai_content, $wizard_session ) {
		// A046: WiEventSchedule lives in core; vendor AI merge may run before the class is autoloaded.
		if ( ! class_exists( 'WiEventSchedule', false ) && defined( 'WEBINARIGNITION_PATH' ) ) {
			$wi_ev_file = WEBINARIGNITION_PATH . 'inc/Helpers/class-wi-event-schedule.php';
			if ( is_readable( $wi_ev_file ) ) {
				require_once $wi_ev_file;
			}
		}

		if ( ! isset( $ai_content['content'] ) || ! is_array( $ai_content['content'] ) ) {
			return $template;
		}

		$ai_data = $ai_content['content'];

		// Core webinar content.
		$webinar_description = $this->get_first_non_empty(
			$ai_data,
			array( 'webinar_description', 'webinar_desc', 'description' )
		);
		if ( $webinar_description !== null ) {
			$template['webinar_desc'] = $webinar_description;
		}

		$headline    = $this->get_first_non_empty( $ai_data, array( 'countdown_headline', 'countdown_title', 'headline' ) );
		if ( $headline !== null ) {
			$headline    = wp_kses_post( $headline );
			$subheadline = $this->get_first_non_empty( $ai_data, array( 'countdown_subheadline', 'countdown_description', 'subheadline', 'subtitle' ) );
			$subheadline = $subheadline !== null ? wp_kses_post( $subheadline ) : '';
			$template['cd_headline'] = '<h2>' . $headline . '</h2><p>' . $subheadline . '</p>';
		}

		// Email templates from AI.
		$signup_subject = $this->get_first_non_empty( $ai_data, array( 'email_signup_subject', 'email_registration_subject', 'signup_email_subject' ) );
		if ( $signup_subject !== null ) {
			$template['email_signup_sbj'] = $signup_subject;
		}
		$signup_body = $this->get_first_non_empty( $ai_data, array( 'email_signup_body_html', 'email_signup_body', 'signup_email_body_html', 'signup_email_body' ) );
		if ( $signup_body !== null ) {
			$template['email_signup_body'] = $signup_body;
		}
		// Use AI-provided heading/preview, or derive from subject/body, or use translation.
		$signup_heading = $this->get_first_non_empty( $ai_data, array( 'email_signup_heading', 'signup_email_heading' ) );
		if ( $signup_heading !== null ) {
			$template['email_signup_heading'] = $signup_heading;
		} elseif ( $signup_subject && ( ! isset( $template['email_signup_heading'] ) || $template['email_signup_heading'] === '' ) ) {
			$template['email_signup_heading'] = $signup_subject;
		} elseif ( ! isset( $template['email_signup_heading'] ) || $template['email_signup_heading'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_signup_heading'] = isset( $translations['email_signup_heading'] ) ? $translations['email_signup_heading'] : 'Information On The Webinar';
		}
		$signup_preview = $this->get_first_non_empty( $ai_data, array( 'email_signup_preview', 'signup_email_preview' ) );
		if ( $signup_preview !== null ) {
			$template['email_signup_preview'] = $signup_preview;
		} elseif ( $signup_body && ( ! isset( $template['email_signup_preview'] ) || $template['email_signup_preview'] === '' ) ) {
			$template['email_signup_preview'] = $this->generate_preview_from_html( $signup_body );
		} elseif ( ! isset( $template['email_signup_preview'] ) || $template['email_signup_preview'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_signup_preview'] = isset( $translations['email_signup_preview'] ) ? $translations['email_signup_preview'] : "Here's info on the webinar you've signed up for...";
		}

		$rem1_subject = $this->get_first_non_empty( $ai_data, array( 'email_reminder_1_subject', 'email_reminder_subject_1', 'reminder_subject_1' ) );
		if ( $rem1_subject !== null ) {
			$template['email_notiff_sbj_1'] = $rem1_subject;
		}
		$rem1_body = $this->get_first_non_empty( $ai_data, array( 'email_reminder_1_body_html', 'email_reminder_1_body', 'reminder_body_html_1', 'reminder_body_1' ) );
		if ( $rem1_body !== null ) {
			$template['email_notiff_body_1'] = $rem1_body;
		}
		$rem1_heading = $this->get_first_non_empty( $ai_data, array( 'email_reminder_1_heading', 'reminder_1_heading' ) );
		if ( $rem1_heading !== null ) {
			$template['email_notiff_1_heading'] = $rem1_heading;
		} elseif ( $rem1_subject && ( ! isset( $template['email_notiff_1_heading'] ) || $template['email_notiff_1_heading'] === '' ) ) {
			$template['email_notiff_1_heading'] = $rem1_subject;
		} elseif ( ! isset( $template['email_notiff_1_heading'] ) || $template['email_notiff_1_heading'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_1_heading'] = isset( $translations['email_notiff_1_heading'] ) ? $translations['email_notiff_1_heading'] : "Information On Tomorrow's Webinar";
		}
		$rem1_preview = $this->get_first_non_empty( $ai_data, array( 'email_reminder_1_preview', 'reminder_1_preview' ) );
		if ( $rem1_preview !== null ) {
			$template['email_notiff_1_preview'] = $rem1_preview;
		} elseif ( $rem1_body && ( ! isset( $template['email_notiff_1_preview'] ) || $template['email_notiff_1_preview'] === '' ) ) {
			$template['email_notiff_1_preview'] = $this->generate_preview_from_html( $rem1_body );
		} elseif ( ! isset( $template['email_notiff_1_preview'] ) || $template['email_notiff_1_preview'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_1_preview'] = isset( $translations['email_notiff_1_preview'] ) ? $translations['email_notiff_1_preview'] : "Here's info on tomorrow's webinar...";
		}

		$rem2_subject = $this->get_first_non_empty( $ai_data, array( 'email_reminder_2_subject', 'email_reminder_subject_2', 'reminder_subject_2' ) );
		if ( $rem2_subject !== null ) {
			$template['email_notiff_sbj_2'] = $rem2_subject;
		}
		$rem2_body = $this->get_first_non_empty( $ai_data, array( 'email_reminder_2_body_html', 'email_reminder_2_body', 'reminder_body_html_2', 'reminder_body_2' ) );
		if ( $rem2_body !== null ) {
			$template['email_notiff_body_2'] = $rem2_body;
		}
		$rem2_heading = $this->get_first_non_empty( $ai_data, array( 'email_reminder_2_heading', 'reminder_2_heading' ) );
		if ( $rem2_heading !== null ) {
			$template['email_notiff_2_heading'] = $rem2_heading;
		} elseif ( $rem2_subject && ( ! isset( $template['email_notiff_2_heading'] ) || $template['email_notiff_2_heading'] === '' ) ) {
			$template['email_notiff_2_heading'] = $rem2_subject;
		} elseif ( ! isset( $template['email_notiff_2_heading'] ) || $template['email_notiff_2_heading'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_2_heading'] = isset( $translations['email_notiff_2_heading'] ) ? $translations['email_notiff_2_heading'] : 'Information On Your Webinar';
		}
		$rem2_preview = $this->get_first_non_empty( $ai_data, array( 'email_reminder_2_preview', 'reminder_2_preview' ) );
		if ( $rem2_preview !== null ) {
			$template['email_notiff_2_preview'] = $rem2_preview;
		} elseif ( $rem2_body && ( ! isset( $template['email_notiff_2_preview'] ) || $template['email_notiff_2_preview'] === '' ) ) {
			$template['email_notiff_2_preview'] = $this->generate_preview_from_html( $rem2_body );
		} elseif ( ! isset( $template['email_notiff_2_preview'] ) || $template['email_notiff_2_preview'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_2_preview'] = isset( $translations['email_notiff_2_preview'] ) ? $translations['email_notiff_2_preview'] : "Here's info on today's webinar...";
		}

		$live_subject = $this->get_first_non_empty( $ai_data, array( 'email_live_subject', 'live_email_subject' ) );
		if ( $live_subject !== null ) {
			$template['email_notiff_sbj_3'] = $live_subject;
		}
		$live_body = $this->get_first_non_empty( $ai_data, array( 'email_live_body_html', 'email_live_body', 'live_email_body_html', 'live_email_body' ) );
		if ( $live_body !== null ) {
			$template['email_notiff_body_3'] = $live_body;
		}
		$live_heading = $this->get_first_non_empty( $ai_data, array( 'email_live_heading', 'live_email_heading' ) );
		if ( $live_heading !== null ) {
			$template['email_notiff_3_heading'] = $live_heading;
		} elseif ( $live_subject && ( ! isset( $template['email_notiff_3_heading'] ) || $template['email_notiff_3_heading'] === '' ) ) {
			$template['email_notiff_3_heading'] = $live_subject;
		} elseif ( ! isset( $template['email_notiff_3_heading'] ) || $template['email_notiff_3_heading'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_3_heading'] = isset( $translations['email_notiff_3_heading'] ) ? $translations['email_notiff_3_heading'] : 'Information On Your Webinar';
		}
		$live_preview = $this->get_first_non_empty( $ai_data, array( 'email_live_preview', 'live_email_preview' ) );
		if ( $live_preview !== null ) {
			$template['email_notiff_3_preview'] = $live_preview;
		} elseif ( $live_body && ( ! isset( $template['email_notiff_3_preview'] ) || $template['email_notiff_3_preview'] === '' ) ) {
			$template['email_notiff_3_preview'] = $this->generate_preview_from_html( $live_body );
		} elseif ( ! isset( $template['email_notiff_3_preview'] ) || $template['email_notiff_3_preview'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_3_preview'] = isset( $translations['email_notiff_3_preview'] ) ? $translations['email_notiff_3_preview'] : 'The webinar is live...';
		}

		$replay_subject = $this->get_first_non_empty( $ai_data, array( 'email_replay_subject', 'replay_email_subject' ) );
		if ( $replay_subject !== null ) {
			$template['email_notiff_sbj_4'] = $replay_subject;
		}
		$replay_body = $this->get_first_non_empty( $ai_data, array( 'email_replay_body_html', 'email_replay_body', 'replay_email_body_html', 'replay_email_body' ) );
		if ( $replay_body !== null ) {
			$template['email_notiff_body_4'] = $replay_body;
		}
		$replay_heading = $this->get_first_non_empty( $ai_data, array( 'email_replay_heading', 'replay_email_heading' ) );
		if ( $replay_heading !== null ) {
			$template['email_notiff_4_heading'] = $replay_heading;
		} elseif ( $replay_subject && ( ! isset( $template['email_notiff_4_heading'] ) || $template['email_notiff_4_heading'] === '' ) ) {
			$template['email_notiff_4_heading'] = $replay_subject;
		} elseif ( ! isset( $template['email_notiff_4_heading'] ) || $template['email_notiff_4_heading'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_4_heading'] = isset( $translations['email_notiff_4_heading'] ) ? $translations['email_notiff_4_heading'] : 'Replay is live!';
		}
		$replay_preview = $this->get_first_non_empty( $ai_data, array( 'email_replay_preview', 'replay_email_preview' ) );
		if ( $replay_preview !== null ) {
			$template['email_notiff_4_preview'] = $replay_preview;
		} elseif ( $replay_body && ( ! isset( $template['email_notiff_4_preview'] ) || $template['email_notiff_4_preview'] === '' ) ) {
			$template['email_notiff_4_preview'] = $this->generate_preview_from_html( $replay_body );
		} elseif ( ! isset( $template['email_notiff_4_preview'] ) || $template['email_notiff_4_preview'] === '' ) {
			$translations = $this->get_language_translations( strtolower( substr( isset( $ai_content['language'] ) ? $ai_content['language'] : 'en', 0, 2 ) ) );
			$template['email_notiff_4_preview'] = isset( $translations['email_notiff_4_preview'] ) ? $translations['email_notiff_4_preview'] : 'The webinar replay is live...';
		}

		// Webinar URL name (use AI-generated compact title, fallback to form title)
		$compact_title = $this->get_first_non_empty( $ai_data, array( 'webinar_compact_title', 'compact_title' ) );
		if ( $compact_title !== null && ! empty( trim( $compact_title ) ) ) {
			$template['webinarURLName2'] = sanitize_text_field( trim( $compact_title ) );
		} else {
			// Fallback to form title if AI didn't provide compact title
			$template['webinarURLName2'] = sanitize_text_field( $wizard_session['webinar_title'] );
		}
		$host_name = isset( $wizard_session['host_name'] ) ? sanitize_text_field( $wizard_session['host_name'] ) : '';
		if ( $host_name === '' && is_user_logged_in() ) {
			$host_name = sanitize_text_field( wp_get_current_user()->display_name );
		}
		$template['webinar_host'] = $host_name !== '' ? $host_name : 'WebinarIgnition';

		// lp_metashare_title: Use webinar title (from wizard session)
		$template['lp_metashare_title'] = sanitize_text_field( $wizard_session['webinar_title'] );

		// lp_metashare_desc: Use webinar_desc (from AI content)
		if ( isset( $template['webinar_desc'] ) && ! empty( $template['webinar_desc'] ) ) {
			$template['lp_metashare_desc'] = wp_strip_all_tags( $template['webinar_desc'] );
			// Limit to reasonable length for meta description (around 160 characters)
			if ( strlen( $template['lp_metashare_desc'] ) > 160 ) {
				$template['lp_metashare_desc'] = substr( $template['lp_metashare_desc'], 0, 157 ) . '...';
			}
		} else {
			// Fallback to webinar title if description not available
			$template['lp_metashare_desc'] = sanitize_text_field( $wizard_session['webinar_title'] );
		}

		// Language: Use AI's detected_language directly if in WordPress format, otherwise convert.
		$detected_language = isset( $ai_content['language'] ) ? $ai_content['language'] : 'en_US';
		$short_lang        = strtolower( substr( $detected_language, 0, 2 ) );

		// If AI provided WordPress locale format (e.g., de_DE, zh_CN), use it directly
		if ( strpos( $detected_language, '_' ) !== false && strlen( $detected_language ) >= 5 ) {
			// Already in WordPress format (e.g., de_DE, en_US, zh_CN)
			$template['webinar_lang'] = $detected_language;
			$template['settings_language'] = $detected_language;
		} else {
			// Convert 2-letter code to WordPress format
			$lang_map = array(
				'de' => 'de_DE',
				'en' => 'en_US',
				'es' => 'es_ES',
				'fr' => 'fr_FR',
				'zh' => 'zh_CN',
				'ja' => 'ja_JP',
				'ko' => 'ko_KR',
				'ar' => 'ar_SA',
				'ru' => 'ru_RU',
				'pt' => 'pt_BR',
				'it' => 'it_IT',
				'nl' => 'nl_NL',
			);
			$lang_code = isset( $lang_map[ $short_lang ] ) ? $lang_map[ $short_lang ] : $short_lang . '_' . strtoupper( $short_lang );
			$template['webinar_lang'] = $lang_code;
			$template['settings_language'] = $lang_code;
		}

		// Apply AI-generated system strings first (if provided)
		// Exclude configuration properties that should not be changed
		$excluded_keys = array( 'lp_optin_button' ); // Configuration property, not translatable text
		if ( isset( $ai_data['system_strings'] ) && is_array( $ai_data['system_strings'] ) ) {
			foreach ( $ai_data['system_strings'] as $key => $value ) {
				if ( ! empty( $value ) && ! in_array( $key, $excluded_keys, true ) ) {
					$template[ $key ] = $value;
				}
			}
		}

		// Apply label/date translations as fallback only for known languages (if AI didn't provide them).
		// Exclude configuration properties that should not be changed
		$excluded_keys = array( 'lp_optin_button' ); // Configuration property, not translatable text
		$translations = $this->get_language_translations( $short_lang );
		if ( $translations ) {
			foreach ( $translations as $key => $value ) {
				// Only use fallback if AI didn't provide it or field is empty, and key is not excluded
				if ( ! in_array( $key, $excluded_keys, true ) && ( ! isset( $template[ $key ] ) || $template[ $key ] === '' ) ) {
					$template[ $key ] = $value;
				}
			}
		}

		// Apply AI-generated system strings for question notifications and footer (if provided)
		$system_strings = isset( $ai_data['system_strings'] ) && is_array( $ai_data['system_strings'] ) ? $ai_data['system_strings'] : array();
		
		// Question notification emails - use AI if provided, otherwise fallback
		if ( isset( $system_strings['qstn_notification_email_sbj'] ) && ! empty( $system_strings['qstn_notification_email_sbj'] ) ) {
			$template['qstn_notification_email_sbj'] = $system_strings['qstn_notification_email_sbj'];
		} elseif ( $short_lang !== 'en' && isset( $translations['qstn_notification_email_sbj'] ) ) {
			if ( ! isset( $template['qstn_notification_email_sbj'] ) || strpos( $template['qstn_notification_email_sbj'], 'You have new support questions' ) !== false ) {
				$template['qstn_notification_email_sbj'] = $translations['qstn_notification_email_sbj'];
			}
		}
		
		if ( isset( $system_strings['qstn_notification_email_body'] ) && ! empty( $system_strings['qstn_notification_email_body'] ) ) {
			$template['qstn_notification_email_body'] = $system_strings['qstn_notification_email_body'];
		} elseif ( $short_lang !== 'en' && isset( $translations['qstn_notification_email_body'] ) ) {
			if ( ! isset( $template['qstn_notification_email_body'] ) || strpos( $template['qstn_notification_email_body'], 'Hi {support}' ) !== false ) {
				$template['qstn_notification_email_body'] = $translations['qstn_notification_email_body'];
			}
		}
		
		if ( isset( $system_strings['qstn_answer_email_body'] ) && ! empty( $system_strings['qstn_answer_email_body'] ) ) {
			$template['qstn_answer_email_body'] = $system_strings['qstn_answer_email_body'];
		} elseif ( $short_lang !== 'en' && isset( $translations['qstn_answer_email_body'] ) ) {
			if ( ! isset( $template['qstn_answer_email_body'] ) || strpos( $template['qstn_answer_email_body'], 'Hi {ATTENDEE}' ) !== false ) {
				$template['qstn_answer_email_body'] = $translations['qstn_answer_email_body'];
			}
		}

		// Question answer email footer - use AI if provided, otherwise fallback
		if ( isset( $system_strings['qstn_answer_email_footer_powered_by'] ) && isset( $system_strings['qstn_answer_email_footer_tagline'] ) && isset( $system_strings['qstn_answer_email_footer_copyright'] ) ) {
			$footer = isset( $template['qstn_answer_email_footer'] ) ? $template['qstn_answer_email_footer'] : '';
			if ( ! empty( $footer ) ) {
				$footer = str_replace( 'Powered by', $system_strings['qstn_answer_email_footer_powered_by'], $footer );
				$footer = str_replace( 'WebinarIgnition | The Most Powerful Webinar Platform for Live & Automated Webinars', $system_strings['qstn_answer_email_footer_tagline'], $footer );
				$footer = str_replace( '©{YEAR}WebinarIgnition. All Rights Reserved', $system_strings['qstn_answer_email_footer_copyright'], $footer );
				$template['qstn_answer_email_footer'] = $footer;
			}
		} elseif ( $short_lang !== 'en' && isset( $translations['qstn_answer_email_footer_powered_by'] ) ) {
			$footer = isset( $template['qstn_answer_email_footer'] ) ? $template['qstn_answer_email_footer'] : '';
			if ( strpos( $footer, 'Powered by' ) !== false ) {
				$footer = str_replace( 'Powered by', $translations['qstn_answer_email_footer_powered_by'], $footer );
				$footer = str_replace( 'WebinarIgnition | The Most Powerful Webinar Platform for Live & Automated Webinars', $translations['qstn_answer_email_footer_tagline'], $footer );
				$footer = str_replace( '©{YEAR}WebinarIgnition. All Rights Reserved', $translations['qstn_answer_email_footer_copyright'], $footer );
				$template['qstn_answer_email_footer'] = $footer;
			}
		}

		// Live CTA tab text - use AI if provided, otherwise fallback
		if ( isset( $system_strings['live_cta_tab_text'] ) && ! empty( $system_strings['live_cta_tab_text'] ) && isset( $template['live_ctas'] ) && is_array( $template['live_ctas'] ) ) {
			foreach ( $template['live_ctas'] as $cta_key => $cta_data ) {
				if ( isset( $cta_data['tab_text'] ) && ( $cta_data['tab_text'] === 'Inside Webinar offer' || $cta_data['tab_text'] === '' ) ) {
					$template['live_ctas'][ $cta_key ]['tab_text'] = $system_strings['live_cta_tab_text'];
				}
			}
		} elseif ( $short_lang !== 'en' && isset( $translations['live_cta_tab_text'] ) && isset( $template['live_ctas'] ) && is_array( $template['live_ctas'] ) ) {
			foreach ( $template['live_ctas'] as $cta_key => $cta_data ) {
				if ( isset( $cta_data['tab_text'] ) && ( $cta_data['tab_text'] === 'Inside Webinar offer' || $cta_data['tab_text'] === '' ) ) {
					$template['live_ctas'][ $cta_key ]['tab_text'] = $translations['live_cta_tab_text'];
				}
			}
		}

		// Email notification 5 - use AI if provided, otherwise fallback
		if ( isset( $system_strings['email_notiff_sbj_5'] ) && ! empty( $system_strings['email_notiff_sbj_5'] ) ) {
			$template['email_notiff_sbj_5'] = str_replace( '{TITLE}', $wizard_session['webinar_title'], $system_strings['email_notiff_sbj_5'] );
		} elseif ( isset( $template['email_notiff_sbj_5'] ) && strpos( $template['email_notiff_sbj_5'], 'WEBINAR REPLAY COMING DOWN SOON' ) !== false && $short_lang !== 'en' && isset( $translations['email_notiff_sbj_5'] ) ) {
			$template['email_notiff_sbj_5'] = str_replace( '{TITLE}', $wizard_session['webinar_title'], $translations['email_notiff_sbj_5'] );
		}
		
		if ( isset( $system_strings['email_notiff_body_5'] ) && ! empty( $system_strings['email_notiff_body_5'] ) ) {
			$template['email_notiff_body_5'] = $system_strings['email_notiff_body_5'];
		} elseif ( isset( $template['email_notiff_sbj_5'] ) && strpos( $template['email_notiff_sbj_5'], 'WEBINAR REPLAY COMING DOWN SOON' ) !== false && $short_lang !== 'en' && isset( $translations['email_notiff_body_5'] ) ) {
			$template['email_notiff_body_5'] = $translations['email_notiff_body_5'];
		}
		
		if ( isset( $system_strings['email_notiff_5_heading'] ) && ! empty( $system_strings['email_notiff_5_heading'] ) ) {
			$template['email_notiff_5_heading'] = $system_strings['email_notiff_5_heading'];
		} elseif ( ( ! isset( $template['email_notiff_5_heading'] ) || $template['email_notiff_5_heading'] === 'Webinar replay is going down soon!' ) && $short_lang !== 'en' && isset( $translations['email_notiff_5_heading'] ) ) {
			$template['email_notiff_5_heading'] = $translations['email_notiff_5_heading'];
		}
		
		if ( isset( $system_strings['email_notiff_5_preview'] ) && ! empty( $system_strings['email_notiff_5_preview'] ) ) {
			$template['email_notiff_5_preview'] = $system_strings['email_notiff_5_preview'];
		} elseif ( ( ! isset( $template['email_notiff_5_preview'] ) || $template['email_notiff_5_preview'] === 'The webinar replay is going down soon...' ) && $short_lang !== 'en' && isset( $translations['email_notiff_5_preview'] ) ) {
			$template['email_notiff_5_preview'] = $translations['email_notiff_5_preview'];
		}

		// Update Gutenberg registration templates: replace only example text with AI copy, keep block structure.
		if ( isset( $template['custom_registration_pages'] ) && is_array( $template['custom_registration_pages'] ) && isset( $ai_content['landing_pages']['copy'] ) && is_array( $ai_content['landing_pages']['copy'] ) ) {
			$images = isset( $ai_content['landing_pages']['images'] ) ? $ai_content['landing_pages']['images'] : array();
			$lp_copy_for_pages = $ai_content['landing_pages']['copy'];
			if ( ! empty( $wizard_session['host_name'] ) ) {
				$lp_copy_for_pages['instructor_name'] = sanitize_text_field( $wizard_session['host_name'] );
			}
			$wi_host_for_images = isset( $wizard_session['host_name'] ) ? sanitize_text_field( $wizard_session['host_name'] ) : '';
			$template['custom_registration_pages'] = $this->update_registration_pages_text(
				$template['custom_registration_pages'],
				$lp_copy_for_pages,
				$images,
				$wi_host_for_images
			);
		}

		if ( isset( $ai_content['host_video'] ) && is_array( $ai_content['host_video'] ) ) {
			$this->apply_host_video_to_template( $template, $ai_content['host_video'] );
		}
		$lp_copy_video = isset( $ai_content['landing_pages']['copy'] ) && is_array( $ai_content['landing_pages']['copy'] ) ? $ai_content['landing_pages']['copy'] : array();
		$this->ensure_lp_cta_video_on_template( $template, $wizard_session, $lp_copy_video );

		// Update template titles from AI-generated content
		if ( isset( $ai_content['landing_pages']['copy'] ) && is_array( $ai_content['landing_pages']['copy'] ) ) {
			$lp_copy = $ai_content['landing_pages']['copy'];
			
			if ( isset( $template['custom_registration_pages']['template_1'] ) && isset( $lp_copy['template_1_title'] ) && ! empty( $lp_copy['template_1_title'] ) ) {
				$template['custom_registration_pages']['template_1']['title'] = sanitize_text_field( $lp_copy['template_1_title'] );
			}
			
			if ( isset( $template['custom_registration_pages']['template_2'] ) && isset( $lp_copy['template_2_title'] ) && ! empty( $lp_copy['template_2_title'] ) ) {
				$template['custom_registration_pages']['template_2']['title'] = sanitize_text_field( $lp_copy['template_2_title'] );
			}
			
			if ( isset( $template['custom_registration_pages']['template_3'] ) && isset( $lp_copy['template_3_title'] ) && ! empty( $lp_copy['template_3_title'] ) ) {
				$template['custom_registration_pages']['template_3']['title'] = sanitize_text_field( $lp_copy['template_3_title'] );
			}
		}

		// Preserve import_type field if it exists in the base template
		$webinar_type = isset( $wizard_session['webinar_type'] ) ? $wizard_session['webinar_type'] : 'live';
		if ( ! in_array( $webinar_type, array( 'live', 'evergreen' ), true ) ) {
			$webinar_type = 'live';
		}
		$base_template = $this->get_wi_base_template( $webinar_type );
		if ( $base_template && isset( $base_template['import_type'] ) ) {
			$template['import_type'] = $base_template['import_type'];
		}

		// For live webinars set date to 2 days from now in WP site timezone, not server UTC.
		if ( $webinar_type === 'live' ) {
			$wi_site_tz      = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
			$two_days_later  = ( new DateTimeImmutable( 'now', $wi_site_tz ) )->modify( '+2 days' );
			$date_formatted  = $two_days_later->format( 'm-d-Y' );
			$template['webinar_date']        = $date_formatted;
			$template['webinar_date_submit'] = $date_formatted;

			// Default timezone to site IANA identifier when template lacks one.
			if ( empty( $template['webinar_timezone'] ) && class_exists( 'WiEventSchedule' ) ) {
				$template['webinar_timezone'] = WiEventSchedule::normalize_tz( wp_timezone_string() );
			} elseif ( empty( $template['webinar_timezone'] ) ) {
				$template['webinar_timezone'] = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC';
			}
		}

		// Use AI-provided webinar start time if available.
		$ai_start_time = $this->get_first_non_empty( $ai_data, array( 'webinar_start_time', 'start_time' ) );
		if ( $ai_start_time !== null && ! empty( trim( $ai_start_time ) ) ) {
			$time_value = sanitize_text_field( trim( $ai_start_time ) );
			// Normalise to H:i via kernel for consistent storage (avoids "09:30 AM" format drift).
			if ( class_exists( 'WiEventSchedule' ) ) {
				$normalised_time = WiEventSchedule::normalize_time_string( $time_value );
				if ( ! empty( $normalised_time ) ) {
					$time_value = $normalised_time;
				}
			}
			$template['webinar_start_time']        = $time_value;
			$template['webinar_start_time_submit'] = $time_value;
		}

		// After all fields are assembled, compute and store the canonical UTC moment.
		if (
			$webinar_type === 'live' &&
			class_exists( 'WiEventSchedule' ) &&
			! empty( $template['webinar_date'] ) &&
			! empty( $template['webinar_start_time'] )
		) {
			$wi_tz_raw = isset( $template['webinar_timezone'] ) ? $template['webinar_timezone'] : wp_timezone_string();
			$wi_ev = WiEventSchedule::prepare_live_event(
				$template['webinar_date'],
				$template['webinar_start_time'],
				$wi_tz_raw,
				intval( $template['webinar_start_duration'] ?? 60 )
			);
			$template['webinar_event_start_gmt'] = $wi_ev['webinar_event_start_gmt'];
			$template['webinar_timezone']        = $wi_ev['webinar_timezone'];
		}

		return $template;
	}

	/**
	 * Update only the example text inside Gutenberg registration templates,
	 * preserving all Gutenberg block structure and attributes.
	 *
	 * We operate on known placeholder text from the base template
	 * (e.g. Lorem ipsum paragraphs) and swap them for AI copy.
	 * Also replaces image placeholders with fetched image URLs.
	 */
	private function update_registration_pages_text( $pages, $lp_copy, $images = array(), $host_name = '' ) {
		if ( ! is_array( $pages ) || ! is_array( $lp_copy ) ) {
			return $pages;
		}

		// Extract image URLs from images array
		// We need 6 images total:
		// Template 1: images[0] = profile
		// Template 2: images[1] = profile
		// Template 3: images[2] = content, images[3] = instructor section, images[4] = instructor profile, images[5] = instructor bio
		$image_profile_1 = '';
		$image_profile_2 = '';
		$image_content = '';
		$image_instructor_section = '';
		$image_instructor_profile = '';
		$image_instructor_bio = '';
		
		// Extract URLs from images array (handle both array format and direct URL format)
		if ( is_array( $images ) && count( $images ) > 0 ) {
			$image_profile_1 = isset( $images[0] ) ? ( is_array( $images[0] ) && isset( $images[0]['url'] ) ? esc_url_raw( $images[0]['url'] ) : ( is_string( $images[0] ) ? esc_url_raw( $images[0] ) : '' ) ) : '';
			$image_profile_2 = isset( $images[1] ) ? ( is_array( $images[1] ) && isset( $images[1]['url'] ) ? esc_url_raw( $images[1]['url'] ) : ( is_string( $images[1] ) ? esc_url_raw( $images[1] ) : '' ) ) : '';
			$image_content = isset( $images[2] ) ? ( is_array( $images[2] ) && isset( $images[2]['url'] ) ? esc_url_raw( $images[2]['url'] ) : ( is_string( $images[2] ) ? esc_url_raw( $images[2] ) : '' ) ) : '';
			$image_instructor_section = isset( $images[3] ) ? ( is_array( $images[3] ) && isset( $images[3]['url'] ) ? esc_url_raw( $images[3]['url'] ) : ( is_string( $images[3] ) ? esc_url_raw( $images[3] ) : '' ) ) : '';
			$image_instructor_profile = isset( $images[4] ) ? ( is_array( $images[4] ) && isset( $images[4]['url'] ) ? esc_url_raw( $images[4]['url'] ) : ( is_string( $images[4] ) ? esc_url_raw( $images[4] ) : '' ) ) : '';
			$image_instructor_bio = isset( $images[5] ) ? ( is_array( $images[5] ) && isset( $images[5]['url'] ) ? esc_url_raw( $images[5]['url'] ) : ( is_string( $images[5] ) ? esc_url_raw( $images[5] ) : '' ) ) : '';
		}

		// Extract all content fields from AI response
		$about_description   = isset( $lp_copy['about_description'] ) ? $lp_copy['about_description'] : '';
		$hero_headline       = isset( $lp_copy['hero_headline'] ) ? $lp_copy['hero_headline'] : '';
		$hero_subheadline    = isset( $lp_copy['hero_subheadline'] ) ? $lp_copy['hero_subheadline'] : '';
		$about_title         = isset( $lp_copy['about_title'] ) ? $lp_copy['about_title'] : '';
		$key_learnings_label = isset( $lp_copy['key_learnings_label'] ) ? $lp_copy['key_learnings_label'] : '';
		$key_learnings       = isset( $lp_copy['key_learnings'] ) && is_array( $lp_copy['key_learnings'] ) ? $lp_copy['key_learnings'] : array();
		$instructor_label    = isset( $lp_copy['instructor_label'] ) ? $lp_copy['instructor_label'] : '';
		$instructor_name     = isset( $lp_copy['instructor_name'] ) ? $lp_copy['instructor_name'] : '';
		$instructor_title     = isset( $lp_copy['instructor_title'] ) ? $lp_copy['instructor_title'] : '';
		$instructor_bio       = isset( $lp_copy['instructor_bio'] ) ? $lp_copy['instructor_bio'] : '';
		$instructor_achievements = isset( $lp_copy['instructor_achievements'] ) && is_array( $lp_copy['instructor_achievements'] ) ? $lp_copy['instructor_achievements'] : array();
		$webinar_includes_label = isset( $lp_copy['webinar_includes_label'] ) ? $lp_copy['webinar_includes_label'] : '';
		$webinar_includes    = isset( $lp_copy['webinar_includes'] ) && is_array( $lp_copy['webinar_includes'] ) ? $lp_copy['webinar_includes'] : array();
		$cta_button_text     = isset( $lp_copy['cta_button_text'] ) ? $lp_copy['cta_button_text'] : '';
		$faq_section_title   = isset( $lp_copy['faq_section_title'] ) ? $lp_copy['faq_section_title'] : '';
		$faq_section_description = isset( $lp_copy['faq_section_description'] ) ? $lp_copy['faq_section_description'] : '';
		$faq_items           = isset( $lp_copy['faq_items'] ) && is_array( $lp_copy['faq_items'] ) ? $lp_copy['faq_items'] : array();
		$testimonials_section_title = isset( $lp_copy['testimonials_section_title'] ) ? $lp_copy['testimonials_section_title'] : '';
		$testimonials_section_description = isset( $lp_copy['testimonials_section_description'] ) ? $lp_copy['testimonials_section_description'] : '';
		$testimonial_text    = isset( $lp_copy['testimonial_text'] ) ? $lp_copy['testimonial_text'] : '';
		$testimonial_author  = isset( $lp_copy['testimonial_author'] ) ? $lp_copy['testimonial_author'] : '';
		$testimonials_list   = array();
		if ( isset( $lp_copy['testimonials'] ) && is_array( $lp_copy['testimonials'] ) ) {
			$testimonials_list = $lp_copy['testimonials'];
		} elseif ( $testimonial_text !== '' ) {
			$testimonials_list[] = array(
				'text'   => $testimonial_text,
				'author' => $testimonial_author,
			);
		}
		$features_section_title = isset( $lp_copy['features_section_title'] ) ? $lp_copy['features_section_title'] : '';
		$features_section_description = isset( $lp_copy['features_section_description'] ) ? $lp_copy['features_section_description'] : '';
		$features            = isset( $lp_copy['features'] ) && is_array( $lp_copy['features'] ) ? $lp_copy['features'] : array();
		$final_cta_headline  = isset( $lp_copy['final_cta_headline'] ) ? $lp_copy['final_cta_headline'] : '';
		$final_cta_description = isset( $lp_copy['final_cta_description'] ) ? $lp_copy['final_cta_description'] : '';
		$final_cta_button_text = isset( $lp_copy['final_cta_button_text'] ) ? $lp_copy['final_cta_button_text'] : '';
		if ( $final_cta_button_text === '' && $cta_button_text !== '' ) {
			$final_cta_button_text = $cta_button_text;
		}
		if ( $final_cta_button_text === '' ) {
			$final_cta_button_text = _x( 'Register now', 'user_journey', 'webinar-ignition' );
		}

		$example_suffix = $this->wi_ai_example_suffix();
		for ( $ti = 0; $ti < 6; $ti++ ) {
			if ( ! isset( $testimonials_list[ $ti ] ) || ! is_array( $testimonials_list[ $ti ] ) ) {
				$testimonials_list[ $ti ] = array( 'text' => '', 'author' => '' );
			}
			$auth = isset( $testimonials_list[ $ti ]['author'] ) ? $testimonials_list[ $ti ]['author'] : '';
			$text_val = isset( $testimonials_list[ $ti ]['text'] ) ? $testimonials_list[ $ti ]['text'] : '';
			if ( $text_val !== '' && stripos( $auth, 'Example' ) === false && stripos( $auth, 'bitte ersetzen' ) === false && stripos( $auth, 'please replace' ) === false ) {
				$auth_match = preg_replace( '/\s*\(Example.*$/i', '', $auth );
				$has_img = $auth_match !== '' && $this->match_image_by_name( $images, $auth_match );
				if ( ! $has_img ) {
					$testimonials_list[ $ti ]['author'] = trim( $auth ) . $example_suffix;
				}
			}
		}

		$role_images = $this->assign_lp_role_images( $images, $host_name, $testimonials_list );
		if ( ! empty( $role_images['profile'] ) ) {
			$image_instructor_profile = $role_images['profile'];
		}
		if ( ! empty( $role_images['content'] ) ) {
			$image_content = $role_images['content'];
		}
		if ( ! empty( $role_images['instructor_section'] ) ) {
			$image_instructor_section = $role_images['instructor_section'];
		}
		if ( ! empty( $role_images['instructor_bio'] ) ) {
			$image_instructor_bio = $role_images['instructor_bio'];
		}
		$testimonial_role_images = isset( $role_images['testimonial_images'] ) ? $role_images['testimonial_images'] : array();

		// Template 1 & 2: replace placeholders unconditionally so no raw tokens leak to the frontend.
		// Empty AI values become empty strings; the final safety-net (see below) strips any LP token that might remain.
		foreach ( array( 'template_1', 'template_2' ) as $tpl_key ) {
			if ( isset( $pages[ $tpl_key ]['content'] ) ) {
				$c = $pages[ $tpl_key ]['content'];

				$c = str_replace( '{HERO_HEADLINE}',    esc_html( $hero_headline ),    $c );
				$c = str_replace( '{HERO_SUBHEADLINE}', esc_html( $hero_subheadline ), $c );
				$c = str_replace( '{ABOUT_DESCRIPTION}', esc_html( $about_description ), $c );

				if ( $tpl_key === 'template_1' ) {
					$fallback_id = abs( crc32( 'template1_profile' . time() ) ) % 1000;
					$fallback_url = 'https://picsum.photos/seed/' . $fallback_id . '/800/600';
					$c = str_replace( '{IMAGE_PROFILE_1}', $image_profile_1 ? $image_profile_1 : $fallback_url, $c );
				}
				if ( $tpl_key === 'template_2' ) {
					$fallback_id = abs( crc32( 'template2_profile' . time() ) ) % 1000;
					$fallback_url = 'https://picsum.photos/seed/' . $fallback_id . '/800/600';
					$c = str_replace( '{IMAGE_PROFILE_2}', $image_profile_2 ? $image_profile_2 : $fallback_url, $c );
				}

				$pages[ $tpl_key ]['content'] = $this->strip_unfilled_lp_tokens( $c );
			}
		}

		// Template 3: replace all LP placeholders with AI copy — always, even when empty.
		if ( isset( $pages['template_3']['content'] ) ) {
			$c = $pages['template_3']['content'];

			$c = str_replace( '{HERO_HEADLINE}',              esc_html( $hero_headline ),            $c );
			$c = str_replace( '{HERO_SUBHEADLINE}',           esc_html( $hero_subheadline ),         $c );
			$c = str_replace( '{ABOUT_TITLE}',                esc_html( $about_title ),              $c );
			$c = str_replace( '{ABOUT_DESCRIPTION}',          wp_kses_post( $about_description ),    $c );
			$c = str_replace( '{KEY_LEARNINGS_LABEL}',        esc_html( $key_learnings_label ),      $c );
			$c = str_replace( '{INSTRUCTOR_LABEL}',           esc_html( $instructor_label ),         $c );
			$c = str_replace( '{INSTRUCTOR_NAME}',            esc_html( $instructor_name ),          $c );
			$c = str_replace( '{INSTRUCTOR_TITLE}',           esc_html( $instructor_title ),         $c );
			$c = str_replace( '{INSTRUCTOR_BIO}',             wp_kses_post( $instructor_bio ),       $c );
			$c = str_replace( '{WEBINAR_INCLUDES_LABEL}',     esc_html( $webinar_includes_label ),   $c );
			$c = str_replace( '{CTA_BUTTON_TEXT}',            esc_html( $cta_button_text ),          $c );
			$c = str_replace( '{FAQ_SECTION_TITLE}',          esc_html( $faq_section_title ),        $c );
			$c = str_replace( '{FAQ_SECTION_DESCRIPTION}',    esc_html( $faq_section_description ),  $c );
			$c = str_replace( '{TESTIMONIALS_SECTION_TITLE}', esc_html( $testimonials_section_title ),       $c );
			$c = str_replace( '{TESTIMONIALS_SECTION_DESCRIPTION}', esc_html( $testimonials_section_description ), $c );
			for ( $ti = 0; $ti < 6; $ti++ ) {
				$t_text = isset( $testimonials_list[ $ti ]['text'] ) ? $testimonials_list[ $ti ]['text'] : '';
				$t_auth = isset( $testimonials_list[ $ti ]['author'] ) ? $testimonials_list[ $ti ]['author'] : '';
				$c = str_replace( '{TESTIMONIAL_TEXT_' . ( $ti + 1 ) . '}', esc_html( $t_text ), $c );
				$c = str_replace( '{TESTIMONIAL_AUTHOR_' . ( $ti + 1 ) . '}', esc_html( $t_auth ), $c );
				$t_img = isset( $testimonial_role_images[ $ti ] ) ? $testimonial_role_images[ $ti ] : '';
				if ( $t_img !== '' ) {
					$c = str_replace( '{TESTIMONIAL_IMAGE_' . ( $ti + 1 ) . '}', esc_url( $t_img ), $c );
				} else {
					$fb_id = abs( crc32( 'template3_testimonial_' . ( $ti + 1 ) . time() ) ) % 1000;
					$c = str_replace( '{TESTIMONIAL_IMAGE_' . ( $ti + 1 ) . '}', 'https://picsum.photos/seed/' . $fb_id . '/300/300', $c );
				}
			}
			$t_one_text = isset( $testimonials_list[0]['text'] ) ? $testimonials_list[0]['text'] : '';
			$t_one_auth = isset( $testimonials_list[0]['author'] ) ? $testimonials_list[0]['author'] : '';
			$c = str_replace( '{TESTIMONIAL_TEXT}', esc_html( $t_one_text ), $c );
			$c = str_replace( '{TESTIMONIAL_AUTHOR}', esc_html( $t_one_auth ), $c );
			$c = str_replace( '{FEATURES_SECTION_TITLE}',     esc_html( $features_section_title ),   $c );
			$c = str_replace( '{FEATURES_SECTION_DESCRIPTION}', esc_html( $features_section_description ), $c );
			$c = str_replace( '{FINAL_CTA_HEADLINE}',         esc_html( $final_cta_headline ),       $c );
			$c = str_replace( '{FINAL_CTA_DESCRIPTION}',      esc_html( $final_cta_description ),    $c );
			$c = str_replace( '{FINAL_CTA_BUTTON_TEXT}',      esc_html( $final_cta_button_text ),      $c );
			
			// Array replacements — always fill all slots so leftover indexes don't leak as raw tokens.
			for ( $i = 0; $i < 3; $i++ ) {
				$val = isset( $key_learnings[ $i ] ) ? $key_learnings[ $i ] : '';
				$c = str_replace( '{KEY_LEARNING_' . ( $i + 1 ) . '}', esc_html( $val ), $c );
			}
			for ( $i = 0; $i < 4; $i++ ) {
				$val = isset( $webinar_includes[ $i ] ) ? $webinar_includes[ $i ] : '';
				$c = str_replace( '{WEBINAR_INCLUDE_' . ( $i + 1 ) . '}', esc_html( $val ), $c );
			}
			for ( $i = 0; $i < 6; $i++ ) {
				$val = isset( $features[ $i ] ) ? $features[ $i ] : '';
				$c = str_replace( '{FEATURE_' . ( $i + 1 ) . '}', esc_html( $val ), $c );
			}
			
			// Instructor Achievements — always replace the three slots.
			$achievement_1 = isset( $instructor_achievements[0] ) ? $instructor_achievements[0] : '';
			if ( $achievement_1 && preg_match( '/^(.+?)[:–-]\s*(.+)$/', $achievement_1, $matches ) ) {
				$c = str_replace( '{INSTRUCTOR_ACHIEVEMENT_1_LABEL}', esc_html( trim( $matches[1] ) ), $c );
				$c = str_replace( '{INSTRUCTOR_ACHIEVEMENT_1_VALUE}', esc_html( trim( $matches[2] ) ), $c );
			} else {
				$c = str_replace( '{INSTRUCTOR_ACHIEVEMENT_1_LABEL}', esc_html( $achievement_1 ), $c );
				$c = str_replace( '{INSTRUCTOR_ACHIEVEMENT_1_VALUE}', '', $c );
			}
			$achievement_2 = isset( $instructor_achievements[1] ) ? $instructor_achievements[1] : '';
			$c = str_replace( '{INSTRUCTOR_ACHIEVEMENT_2_VALUE}', esc_html( $achievement_2 ), $c );

			// FAQ items — always replace all four slots.
			for ( $i = 0; $i < 4; $i++ ) {
				$question = isset( $faq_items[ $i ]['question'] ) ? $faq_items[ $i ]['question'] : '';
				$answer   = isset( $faq_items[ $i ]['answer'] )   ? $faq_items[ $i ]['answer']   : '';
				$c = str_replace( '{FAQ_QUESTION_' . ( $i + 1 ) . '}', esc_html( $question ), $c );
				$c = str_replace( '{FAQ_ANSWER_'   . ( $i + 1 ) . '}', esc_html( $answer ),   $c );
			}
			
			// Image replacements for template 3 - always replace placeholders, even if empty (to remove placeholder)
			// Use different fallback IDs for each image to ensure variety
			$fallback_content_id = abs( crc32( 'template3_content' . time() ) ) % 1000;
			$fallback_section_id = abs( crc32( 'template3_section' . time() ) ) % 1000;
			$fallback_profile_id = abs( crc32( 'template3_profile' . time() ) ) % 1000;
			$fallback_bio_id = abs( crc32( 'template3_bio' . time() ) ) % 1000;
			
			$c = str_replace( '{IMAGE_CONTENT}', $image_content ? $image_content : 'https://picsum.photos/seed/' . $fallback_content_id . '/800/600', $c );
			$c = str_replace( '{IMAGE_INSTRUCTOR_SECTION}', $image_instructor_section ? $image_instructor_section : 'https://picsum.photos/seed/' . $fallback_section_id . '/800/600', $c );
			$c = str_replace( '{IMAGE_INSTRUCTOR_PROFILE}', $image_instructor_profile ? $image_instructor_profile : 'https://picsum.photos/seed/' . $fallback_profile_id . '/800/600', $c );
			$c = str_replace( '{IMAGE_INSTRUCTOR_BIO}', $image_instructor_bio ? $image_instructor_bio : 'https://picsum.photos/seed/' . $fallback_bio_id . '/800/600', $c );

			$pages['template_3']['content'] = $this->strip_unfilled_lp_tokens( $c );
		}

		return $pages;
	}

	/**
	 * Safety net: remove any LP (landing-page) placeholder tokens that somehow survived the replacement loop.
	 *
	 * Runtime tokens the webinar room / emails rely on at render time (e.g. {FIRSTNAME}, {TITLE}, {DATE},
	 * {HOST}, {LINK}, {YEAR}, {FULLNAME}, {EMAIL}, {ATTENDEE}, {ANSWER}, {QUESTION}, {SUPPORTNAME},
	 * {AFFILIATE}) are deliberately left intact.
	 */
	private function strip_unfilled_lp_tokens( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return $content;
		}

		$lp_tokens = array(
			'{HERO_HEADLINE}', '{HERO_SUBHEADLINE}',
			'{ABOUT_TITLE}', '{ABOUT_DESCRIPTION}',
			'{KEY_LEARNINGS_LABEL}', '{KEY_LEARNING_1}', '{KEY_LEARNING_2}', '{KEY_LEARNING_3}',
			'{INSTRUCTOR_LABEL}', '{INSTRUCTOR_NAME}', '{INSTRUCTOR_TITLE}', '{INSTRUCTOR_BIO}',
			'{INSTRUCTOR_ACHIEVEMENT_1_LABEL}', '{INSTRUCTOR_ACHIEVEMENT_1_VALUE}', '{INSTRUCTOR_ACHIEVEMENT_2_VALUE}',
			'{WEBINAR_INCLUDES_LABEL}', '{WEBINAR_INCLUDE_1}', '{WEBINAR_INCLUDE_2}', '{WEBINAR_INCLUDE_3}', '{WEBINAR_INCLUDE_4}',
			'{CTA_BUTTON_TEXT}',
			'{FAQ_SECTION_TITLE}', '{FAQ_SECTION_DESCRIPTION}',
			'{FAQ_QUESTION_1}', '{FAQ_QUESTION_2}', '{FAQ_QUESTION_3}', '{FAQ_QUESTION_4}',
			'{FAQ_ANSWER_1}', '{FAQ_ANSWER_2}', '{FAQ_ANSWER_3}', '{FAQ_ANSWER_4}',
			'{TESTIMONIALS_SECTION_TITLE}', '{TESTIMONIALS_SECTION_DESCRIPTION}',
			'{TESTIMONIAL_TEXT}', '{TESTIMONIAL_AUTHOR}',
			'{TESTIMONIAL_TEXT_1}', '{TESTIMONIAL_TEXT_2}', '{TESTIMONIAL_TEXT_3}', '{TESTIMONIAL_TEXT_4}', '{TESTIMONIAL_TEXT_5}', '{TESTIMONIAL_TEXT_6}',
			'{TESTIMONIAL_AUTHOR_1}', '{TESTIMONIAL_AUTHOR_2}', '{TESTIMONIAL_AUTHOR_3}', '{TESTIMONIAL_AUTHOR_4}', '{TESTIMONIAL_AUTHOR_5}', '{TESTIMONIAL_AUTHOR_6}',
			'{TESTIMONIAL_IMAGE_1}', '{TESTIMONIAL_IMAGE_2}', '{TESTIMONIAL_IMAGE_3}', '{TESTIMONIAL_IMAGE_4}', '{TESTIMONIAL_IMAGE_5}', '{TESTIMONIAL_IMAGE_6}',
			'{FEATURES_SECTION_TITLE}', '{FEATURES_SECTION_DESCRIPTION}',
			'{FEATURE_1}', '{FEATURE_2}', '{FEATURE_3}', '{FEATURE_4}', '{FEATURE_5}', '{FEATURE_6}',
			'{FINAL_CTA_HEADLINE}', '{FINAL_CTA_DESCRIPTION}', '{FINAL_CTA_BUTTON_TEXT}',
			'{IMAGE_CONTENT}', '{IMAGE_INSTRUCTOR_SECTION}', '{IMAGE_INSTRUCTOR_PROFILE}', '{IMAGE_INSTRUCTOR_BIO}',
			'{IMAGE_PROFILE_1}', '{IMAGE_PROFILE_2}',
		);

		return str_replace( $lp_tokens, '', $content );
	}

	private function normalize_wp_locale( $locale ) {
		$locale = sanitize_text_field( (string) $locale );
		if ( '' === $locale ) {
			return '';
		}

		if ( 'en' === strtolower( $locale ) ) {
			return 'en_US';
		}

		$installed = function_exists( 'get_available_languages' ) ? get_available_languages() : array();
		if ( in_array( $locale, $installed, true ) ) {
			return $locale;
		}

		$translations = array();
		if ( function_exists( 'wp_get_available_translations' ) ) {
			$translations = wp_get_available_translations();
		} elseif ( defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
			if ( function_exists( 'wp_get_available_translations' ) ) {
				$translations = wp_get_available_translations();
			}
		}

		if ( isset( $translations[ $locale ] ) ) {
			return $locale;
		}

		$short_locale = strtolower( preg_replace( '/[_-].*$/', '', $locale ) );
		if ( '' !== $short_locale ) {
			if ( in_array( $short_locale, $installed, true ) || isset( $translations[ $short_locale ] ) ) {
				return $short_locale;
			}
			foreach ( array_keys( $translations ) as $wp_locale ) {
				if ( 0 === strpos( strtolower( $wp_locale ), $short_locale . '_' ) ) {
					return $wp_locale;
				}
			}
		}

		return $locale;
	}

	private function ensure_wp_language_pack( $locale ) {
		$locale = $this->normalize_wp_locale( $locale );
		if ( '' === $locale || 'en_US' === $locale || ! defined( 'ABSPATH' ) ) {
			return $locale;
		}

		$installed = function_exists( 'get_available_languages' ) ? get_available_languages() : array();
		if ( in_array( $locale, $installed, true ) ) {
			return $locale;
		}

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		if ( function_exists( 'wp_download_language_pack' ) ) {
			wp_download_language_pack( $locale );
		}

		return $locale;
	}

	/**
	 * Get language name from language code
	 */
	private function get_language_name( $language_code ) {
		$language_code = sanitize_text_field( (string) $language_code );
		if ( $language_code === '' ) {
			return 'English';
		}
		if ( ! function_exists( 'wp_get_available_translations' ) ) {
			require_once ABSPATH . 'wp-admin/includes/translation-install.php';
		}
		$wp_translations = wp_get_available_translations();
		if ( isset( $wp_translations[ $language_code ]['native_name'] ) && $wp_translations[ $language_code ]['native_name'] !== '' ) {
			return $wp_translations[ $language_code ]['native_name'];
		}
		$short_code = strtolower( substr( $language_code, 0, 2 ) );
		$lang_map = array(
			'en' => 'English',
			'de' => 'German',
			'es' => 'Spanish',
			'fr' => 'French',
			'zh' => 'Chinese',
			'ja' => 'Japanese',
			'ko' => 'Korean',
			'ar' => 'Arabic',
			'ru' => 'Russian',
			'pt' => 'Portuguese',
			'it' => 'Italian',
			'nl' => 'Dutch',
			'hu' => 'Hungarian',
			'pl' => 'Polish',
			'cs' => 'Czech',
			'sk' => 'Slovak',
			'ro' => 'Romanian',
			'tr' => 'Turkish',
			'sv' => 'Swedish',
			'da' => 'Danish',
			'nb' => 'Norwegian',
			'fi' => 'Finnish',
		);
		if ( isset( $lang_map[ $short_code ] ) ) {
			return $lang_map[ $short_code ];
		}
		return $language_code;
	}

	private function get_language_translations( $language_code ) {
		$translations = array(
			'de' => array(
				'lp_optin_name'   => 'Vorname eingeben',
				'lp_optin_email'  => 'E-Mail eingeben',
				'ar_name'         => 'Vollständiger Name',
				'ar_email'        => 'E-Mail-Adresse',
				'lp_optin_button' => 'Jetzt anmelden',
				'gdpr_heading'    => 'Bitte bestätigen Sie, dass Sie den Newsletter abonnieren möchten:',
				'date_format'     => 'd. F Y',
				'time_format'     => 'H:i',
				'raw_optin_code'  => 'Vollständiger Name: <br>E-Mail-Adresse: <br>',
				'live_dash_btn_text' => 'Nutzen Sie die integrierte Meeting- und Streaming-Lösung',
				'live_console_footer_area_content' => '<p>Live-Konsole für WebinarIgnition - Alle Rechte vorbehalten @ {{currentYear}}</p>',
				'email_signup_heading' => 'Informationen zum Webinar',
				'email_signup_preview' => 'Hier sind die Informationen zum Webinar, für das Sie sich angemeldet haben...',
				'email_notiff_1_heading' => 'Informationen zum morgigen Webinar',
				'email_notiff_1_preview' => 'Hier sind die Informationen zum morgigen Webinar...',
				'email_notiff_2_heading' => 'Informationen zu Ihrem Webinar',
				'email_notiff_2_preview' => 'Hier sind die Informationen zum heutigen Webinar...',
				'email_notiff_3_heading' => 'Informationen zu Ihrem Webinar',
				'email_notiff_3_preview' => 'Das Webinar läuft jetzt...',
				'email_notiff_4_heading' => 'Aufzeichnung verfügbar!',
				'email_notiff_4_preview' => 'Die Webinar-Aufzeichnung ist verfügbar...',
				'email_notiff_5_heading' => 'Webinar-Aufzeichnung wird bald entfernt!',
				'email_notiff_5_preview' => 'Die Webinar-Aufzeichnung wird bald entfernt...',
				'qstn_notification_email_sbj' => 'Sie haben neue Support-Fragen für das Webinar {webinarTitle}',
				'qstn_notification_email_body' => '<p>Hallo {support},</p><p>{attendee} hat im Webinar {webinarTitle} eine Frage gestellt und benötigt eine Antwort. Klicken Sie {link}, um diese Frage jetzt zu beantworten.</p>',
				'qstn_answer_email_body' => '<p>Hallo {ATTENDEE},</p><p>Die Antwort auf Ihre Frage:</p><p>"{QUESTION}"</p><p>{ANSWER}</p><p>Vielen Dank und beste Grüße,</p><p>{SUPPORTNAME}</p>',
				'qstn_answer_email_footer_powered_by' => 'Unterstützt von',
				'qstn_answer_email_footer_tagline' => 'WebinarIgnition | Die leistungsstärkste Webinar-Plattform für Live- und automatisierte Webinare',
				'qstn_answer_email_footer_copyright' => '©{YEAR} WebinarIgnition. Alle Rechte vorbehalten',
				'live_cta_tab_text' => 'Angebot im Webinar',
			),
			'en' => array(
				'lp_optin_name'   => 'Enter first name',
				'lp_optin_email'  => 'Enter email',
				'ar_name'         => 'Full Name',
				'ar_email'        => 'Email Address',
				'lp_optin_button' => 'Sign Up',
				'gdpr_heading'    => 'Please confirm that you agree to receive our newsletter',
				'date_format'     => 'l F j, Y',
				'time_format'     => 'g:i a',
				'raw_optin_code'  => 'Full Name: <br>Best Email: <br>',
				'live_dash_btn_text' => 'Use the build in meeting and streaming solution',
				'live_console_footer_area_content' => '<p>Live Console For WebinarIgnition - All Rights Reserved @ {{currentYear}}</p>',
				'email_signup_heading' => 'Information On The Webinar',
				'email_signup_preview' => "Here's info on the webinar you've signed up for...",
				'email_notiff_1_heading' => "Information On Tomorrow's Webinar",
				'email_notiff_1_preview' => "Here's info on tomorrow's webinar...",
				'email_notiff_2_heading' => 'Information On Your Webinar',
				'email_notiff_2_preview' => "Here's info on today's webinar...",
				'email_notiff_3_heading' => 'Information On Your Webinar',
				'email_notiff_3_preview' => 'The webinar is live...',
				'email_notiff_4_heading' => 'Replay is live!',
				'email_notiff_4_preview' => 'The webinar replay is live...',
				'email_notiff_5_heading' => 'Webinar replay is going down soon!',
				'email_notiff_5_preview' => 'The webinar replay is going down soon...',
				'qstn_notification_email_sbj' => 'You have new support questions for webinar {webinarTitle}',
				'qstn_notification_email_body' => '<p>Hi {support}, {attendee} has asked a question in the {webinarTitle} webinar and needs an answer. Click {link} to answer this question now.</p>',
				'qstn_answer_email_body' => '<p>Hi {ATTENDEE},</p> <p>The answer to your question:</p> <p>"{QUESTION}"</p> <p>{ANSWER}</p> <p>Thank you and best regards,</p> <p>{SUPPORTNAME}</p>',
				'qstn_answer_email_footer_powered_by' => 'Powered by',
				'qstn_answer_email_footer_tagline' => 'WebinarIgnition | The Most Powerful Webinar Platform for Live & Automated Webinars',
				'qstn_answer_email_footer_copyright' => '©{YEAR} WebinarIgnition. All Rights Reserved',
				'live_cta_tab_text' => 'Inside Webinar offer',
			),
			'es' => array(
				'lp_optin_name'   => 'Ingrese nombre',
				'lp_optin_email'  => 'Ingrese correo',
				'ar_name'         => 'Nombre completo',
				'ar_email'        => 'Correo electrónico',
				'lp_optin_button' => 'Registrarse',
				'gdpr_heading'    => 'Por favor confirme que desea recibir nuestro boletín',
				'date_format'     => 'd \\d\\e F \\d\\e Y',
				'time_format'     => 'H:i',
				'raw_optin_code'  => 'Nombre completo: <br>Correo electrónico: <br>',
				'live_dash_btn_text' => 'Use la solución integrada de reuniones y transmisión',
				'live_console_footer_area_content' => '<p>Consola en vivo para WebinarIgnition - Todos los derechos reservados @ {{currentYear}}</p>',
				'email_signup_heading' => 'Información sobre el webinar',
				'email_signup_preview' => 'Aquí está la información sobre el webinar para el que se registró...',
				'email_notiff_1_heading' => 'Información sobre el webinar de mañana',
				'email_notiff_1_preview' => 'Aquí está la información sobre el webinar de mañana...',
				'email_notiff_2_heading' => 'Información sobre su webinar',
				'email_notiff_2_preview' => 'Aquí está la información sobre el webinar de hoy...',
				'email_notiff_3_heading' => 'Información sobre su webinar',
				'email_notiff_3_preview' => 'El webinar está en vivo...',
				'email_notiff_4_heading' => '¡La repetición está disponible!',
				'email_notiff_4_preview' => 'La repetición del webinar está disponible...',
				'email_notiff_5_heading' => '¡La repetición del webinar se eliminará pronto!',
				'email_notiff_5_preview' => 'La repetición del webinar se eliminará pronto...',
				'email_notiff_sbj_5' => 'La repetición del webinar se eliminará pronto: {TITLE}',
				'email_notiff_body_5' => '<p>Hola {FULLNAME},</p><p>¿Tuviste la oportunidad de ver la repetición del webinar? ¡Se eliminará muy pronto!</p><p>Tema del webinar: {TITLE}</p><p>Anfitriones: {HOST}</p><p><strong>Cómo unirse al webinar</strong></p><p>Haga clic en el siguiente enlace para unirse.</p><p> </p><p style="text-align: center;">{LINK}</p><p> </p>',
				'qstn_notification_email_sbj' => 'Tiene nuevas preguntas de soporte para el webinar {webinarTitle}',
				'qstn_notification_email_body' => '<p>Hola {support},</p><p>{attendee} ha hecho una pregunta en el webinar {webinarTitle} y necesita una respuesta. Haga clic en {link} para responder esta pregunta ahora.</p>',
				'qstn_answer_email_body' => '<p>Hola {ATTENDEE},</p><p>La respuesta a su pregunta:</p><p>"{QUESTION}"</p><p>{ANSWER}</p><p>Gracias y saludos cordiales,</p><p>{SUPPORTNAME}</p>',
				'qstn_answer_email_footer_powered_by' => 'Desarrollado por',
				'qstn_answer_email_footer_tagline' => 'WebinarIgnition | La plataforma de webinars más potente para webinars en vivo y automatizados',
				'qstn_answer_email_footer_copyright' => '©{YEAR} WebinarIgnition. Todos los derechos reservados',
				'live_cta_tab_text' => 'Oferta dentro del webinar',
			),
			'fr' => array(
				'lp_optin_name'   => 'Entrez le prénom',
				'lp_optin_email'  => 'Entrez votre email',
				'ar_name'         => 'Nom complet',
				'ar_email'        => 'Adresse e-mail',
				'lp_optin_button' => 'S\'inscrire',
				'gdpr_heading'    => 'Veuillez confirmer que vous acceptez de recevoir notre newsletter',
				'date_format'     => 'd F Y',
				'time_format'     => 'H:i',
				'raw_optin_code'  => 'Nom complet : <br>Adresse e-mail : <br>',
				'live_dash_btn_text' => 'Utilisez la solution intégrée de réunion et de diffusion',
				'live_console_footer_area_content' => '<p>Console en direct pour WebinarIgnition - Tous droits réservés @ {{currentYear}}</p>',
				'email_signup_heading' => 'Informations sur le webinar',
				'email_signup_preview' => 'Voici les informations sur le webinar pour lequel vous vous êtes inscrit...',
				'email_notiff_1_heading' => 'Informations sur le webinar de demain',
				'email_notiff_1_preview' => 'Voici les informations sur le webinar de demain...',
				'email_notiff_2_heading' => 'Informations sur votre webinar',
				'email_notiff_2_preview' => 'Voici les informations sur le webinar d\'aujourd\'hui...',
				'email_notiff_3_heading' => 'Informations sur votre webinar',
				'email_notiff_3_preview' => 'Le webinar est en direct...',
				'email_notiff_4_heading' => 'Le replay est disponible !',
				'email_notiff_4_preview' => 'Le replay du webinar est disponible...',
				'email_notiff_5_heading' => 'Le replay du webinar sera bientôt supprimé !',
				'email_notiff_5_preview' => 'Le replay du webinar sera bientôt supprimé...',
				'email_notiff_sbj_5' => 'Le replay du webinar sera bientôt supprimé : {TITLE}',
				'email_notiff_body_5' => '<p>Bonjour {FULLNAME},</p><p>Avez-vous eu l\'occasion de regarder le replay du webinar ? Il sera très bientôt supprimé !</p><p>Sujet du webinar : {TITLE}</p><p>Animateurs : {HOST}</p><p><strong>Comment rejoindre le webinar</strong></p><p>Cliquez sur le lien suivant pour rejoindre.</p><p> </p><p style="text-align: center;">{LINK}</p><p> </p>',
				'qstn_notification_email_sbj' => 'Vous avez de nouvelles questions de support pour le webinar {webinarTitle}',
				'qstn_notification_email_body' => '<p>Bonjour {support},</p><p>{attendee} a posé une question dans le webinar {webinarTitle} et a besoin d\'une réponse. Cliquez sur {link} pour répondre à cette question maintenant.</p>',
				'qstn_answer_email_body' => '<p>Bonjour {ATTENDEE},</p><p>La réponse à votre question :</p><p>"{QUESTION}"</p><p>{ANSWER}</p><p>Merci et cordiales salutations,</p><p>{SUPPORTNAME}</p>',
				'qstn_answer_email_footer_powered_by' => 'Propulsé par',
				'qstn_answer_email_footer_tagline' => 'WebinarIgnition | La plateforme de webinars la plus puissante pour les webinars en direct et automatisés',
				'qstn_answer_email_footer_copyright' => '©{YEAR} WebinarIgnition. Tous droits réservés',
				'live_cta_tab_text' => 'Offre dans le webinar',
			),
			'zh' => array(
				'lp_optin_name'   => '请输入名字',
				'lp_optin_email'  => '请输入邮箱',
				'ar_name'         => '全名',
				'ar_email'        => '电子邮箱地址',
				'lp_optin_button' => '立即报名',
				'gdpr_heading'    => '请确认您同意接收我们的新闻通讯：',
				'date_format'     => 'Y年m月d日',
				'time_format'     => 'H:i',
				'raw_optin_code'  => '全名：<br>电子邮箱：<br>',
				'live_dash_btn_text' => '使用内置会议和流媒体解决方案',
				'live_console_footer_area_content' => '<p>WebinarIgnition 直播控制台 - 版权所有 @ {{currentYear}}</p>',
				'email_signup_heading' => '网络研讨会信息',
				'email_signup_preview' => '这是您已报名的网络研讨会信息...',
				'email_notiff_1_heading' => '明天的网络研讨会信息',
				'email_notiff_1_preview' => '这是明天的网络研讨会信息...',
				'email_notiff_2_heading' => '您的网络研讨会信息',
				'email_notiff_2_preview' => '这是今天的网络研讨会信息...',
				'email_notiff_3_heading' => '您的网络研讨会信息',
				'email_notiff_3_preview' => '网络研讨会正在进行中...',
				'email_notiff_4_heading' => '回放已上线！',
				'email_notiff_4_preview' => '网络研讨会回放已上线...',
				'email_notiff_5_heading' => '网络研讨会回放即将下线！',
				'email_notiff_5_preview' => '网络研讨会回放即将下线...',
				'email_notiff_sbj_5' => '网络研讨会回放即将下线：{TITLE}',
				'email_notiff_body_5' => '<p>您好 {FULLNAME}，</p><p>您是否已经观看了网络研讨会回放？回放即将很快下线！</p><p>网络研讨会主题：{TITLE}</p><p>主持人：{HOST}</p><p><strong>如何参加网络研讨会</strong></p><p>点击以下链接参加。</p><p> </p><p style="text-align: center;">{LINK}</p><p> </p>',
				'qstn_notification_email_sbj' => '您有新的网络研讨会 {webinarTitle} 支持问题',
				'qstn_notification_email_body' => '<p>您好 {support}，</p><p>{attendee} 在网络研讨会 {webinarTitle} 中提出了一个问题，需要回答。点击 {link} 立即回答此问题。</p>',
				'qstn_answer_email_body' => '<p>您好 {ATTENDEE}，</p><p>您的问题的答案：</p><p>"{QUESTION}"</p><p>{ANSWER}</p><p>谢谢，此致敬礼，</p><p>{SUPPORTNAME}</p>',
				'qstn_answer_email_footer_powered_by' => '技术支持',
				'qstn_answer_email_footer_tagline' => 'WebinarIgnition | 最强大的直播和自动化网络研讨会平台',
				'qstn_answer_email_footer_copyright' => '©{YEAR} WebinarIgnition. 版权所有',
				'live_cta_tab_text' => '网络研讨会内优惠',
			),
		);

		return isset( $translations[ $language_code ] ) ? $translations[ $language_code ] : array();
	}

	private function sanitize_slug( $title ) {
		return sanitize_title_with_dashes( strtolower( $title ) );
	}

	/**
	 * Helper: Return first non-empty string for a list of possible keys from an array.
	 *
	 * @param array $source
	 * @param array $keys
	 *
	 * @return string|null
	 */
	private function get_first_non_empty( $source, $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $source[ $key ] ) ) {
				$value = $source[ $key ];
				if ( is_string( $value ) && trim( $value ) !== '' ) {
					return $value;
				}
			}
		}
		return null;
	}

	/**
	 * Helper: Create a short preview from HTML by stripping tags and trimming.
	 *
	 * @param string $html
	 * @param int    $length
	 *
	 * @return string
	 */
	private function generate_preview_from_html( $html, $length = 140 ) {
		$text = wp_strip_all_tags( $html );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( mb_strlen( $text ) > $length ) {
			return mb_substr( $text, 0, $length - 1 ) . '…';
		}
		return $text;
	}
}

if ( class_exists( 'WI_AI_Generator' ) ) {
	WI_AI_Generator::get_instance();
}

/**
 * Frontend safety net: strip LP placeholder tokens from rendered content.
 *
 * Protects already-created AI-generated registration pages whose post_content
 * still contains literal tokens like {HERO_HEADLINE}, {ABOUT_DESCRIPTION},
 * {TESTIMONIAL_TEXT}, etc. because the AI response didn't cover those fields.
 *
 * Only LP (landing-page) tokens are stripped. Runtime tokens used by the
 * webinar room / emails (e.g. {FIRSTNAME}, {TITLE}, {DATE}, {HOST}, {LINK},
 * {YEAR}, {FULLNAME}, {EMAIL}, {ATTENDEE}, {ANSWER}, {QUESTION},
 * {SUPPORTNAME}, {AFFILIATE}) are left intact.
 */
if ( ! function_exists( 'wi_ai_strip_lp_tokens_from_content' ) ) {
	function wi_ai_strip_lp_tokens_from_content( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return $content;
		}
		// Quick bailout: avoid array replace on content without any curly-brace token.
		if ( strpos( $content, '{' ) === false ) {
			return $content;
		}
		static $lp_tokens = array(
			'{HERO_HEADLINE}', '{HERO_SUBHEADLINE}',
			'{ABOUT_TITLE}', '{ABOUT_DESCRIPTION}',
			'{KEY_LEARNINGS_LABEL}', '{KEY_LEARNING_1}', '{KEY_LEARNING_2}', '{KEY_LEARNING_3}',
			'{INSTRUCTOR_LABEL}', '{INSTRUCTOR_NAME}', '{INSTRUCTOR_TITLE}', '{INSTRUCTOR_BIO}',
			'{INSTRUCTOR_ACHIEVEMENT_1_LABEL}', '{INSTRUCTOR_ACHIEVEMENT_1_VALUE}', '{INSTRUCTOR_ACHIEVEMENT_2_VALUE}',
			'{WEBINAR_INCLUDES_LABEL}', '{WEBINAR_INCLUDE_1}', '{WEBINAR_INCLUDE_2}', '{WEBINAR_INCLUDE_3}', '{WEBINAR_INCLUDE_4}',
			'{CTA_BUTTON_TEXT}',
			'{FAQ_SECTION_TITLE}', '{FAQ_SECTION_DESCRIPTION}',
			'{FAQ_QUESTION_1}', '{FAQ_QUESTION_2}', '{FAQ_QUESTION_3}', '{FAQ_QUESTION_4}',
			'{FAQ_ANSWER_1}', '{FAQ_ANSWER_2}', '{FAQ_ANSWER_3}', '{FAQ_ANSWER_4}',
			'{TESTIMONIALS_SECTION_TITLE}', '{TESTIMONIALS_SECTION_DESCRIPTION}',
			'{TESTIMONIAL_TEXT}', '{TESTIMONIAL_AUTHOR}',
			'{FEATURES_SECTION_TITLE}', '{FEATURES_SECTION_DESCRIPTION}',
			'{FEATURE_1}', '{FEATURE_2}', '{FEATURE_3}', '{FEATURE_4}', '{FEATURE_5}', '{FEATURE_6}',
			'{FINAL_CTA_HEADLINE}', '{FINAL_CTA_DESCRIPTION}', '{FINAL_CTA_BUTTON_TEXT}',
			'{IMAGE_CONTENT}', '{IMAGE_INSTRUCTOR_SECTION}', '{IMAGE_INSTRUCTOR_PROFILE}', '{IMAGE_INSTRUCTOR_BIO}',
			'{IMAGE_PROFILE_1}', '{IMAGE_PROFILE_2}',
		);
		return str_replace( $lp_tokens, '', $content );
	}

	add_filter( 'the_content', 'wi_ai_strip_lp_tokens_from_content', 9999 );
	add_filter( 'the_excerpt', 'wi_ai_strip_lp_tokens_from_content', 9999 );
}

