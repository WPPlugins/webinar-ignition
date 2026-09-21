<?php
/**
 * Registration hero animation — a Gutenberg-native block pattern (Tobias 2026-09-17).
 *
 * Why a block pattern and not a shortcode: the Mini-Agent and the MCP change the
 * registration page through `wi_reg_page_blocks` / `wi_reg_page_edit`, which address
 * real Gutenberg blocks by path. A shortcode-rendered animation is invisible to them
 * (`core/shortcode` is read_only). So the animation's slides and texts are real
 * `core/group` / `core/heading` / `core/paragraph` / `core/list-item` / `core/image`
 * blocks; the behaviour (slider, progress, counters, Ken-Burns) lives in CSS/JS that
 * hangs off the wrapper class `.wi-reg-hero` and only loads when that class is on the
 * page. Editing a text never breaks the behaviour.
 *
 * The video block next to it takes no space while no video is set (no novideo.png,
 * no empty frame). The animation hides itself as soon as ANY video source is set
 * (lp_cta_video_url, lp_cta_video_code / YouTube embed, or the shortcode's
 * custom_video_url) — never both at once. The host can simply delete the animation.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'webinarignition_get_registration_video_block' ) ) {
	/**
	 * The `reg_video_area` block on a Gutenberg registration page.
	 *
	 * Unlike the legacy templates (which keep the novideo.png placeholder), the block
	 * takes NO space while no video is set — the hero animation stands there instead.
	 * A real video renders exactly as before (same function, same autoplay/mute path).
	 * The empty state keeps an invisible `.ctaArea.video` marker because 111 selectors
	 * in webinar-modern.css (`:has(.ctaArea.video)`) drive the registration row and the
	 * #signup column alignment off it.
	 *
	 * @param object $webinar_data Campaign.
	 * @return string
	 */
	function webinarignition_get_registration_video_block( $webinar_data ) {
		global $webinarignition_shortcode_params;

		$params = array();
		if ( is_object( $webinar_data ) && ! is_null( $webinarignition_shortcode_params ) && isset( $webinarignition_shortcode_params[ $webinar_data->id ] ) ) {
			$params = (array) $webinarignition_shortcode_params[ $webinar_data->id ];
		}

		$marker = '<div class="ctaArea video wi-cta-empty no-player-border" style="display:none" aria-hidden="true"></div>';

		$type = ( is_object( $webinar_data ) && isset( $webinar_data->lp_cta_type ) ) ? (string) $webinar_data->lp_cta_type : '';

		// `lp_cta_type = image`: an explicit host choice. With a real image the block shows
		// it (the animation hides itself, see wi_reg_hero_page_cta_has_content); without an
		// image it takes no space, so noctaimage.png never stands next to the animation.
		if ( 'image' === $type ) {
			if ( is_object( $webinar_data ) && ! empty( $webinar_data->lp_cta_image ) ) {
				return webinarignition_get_video_area( $webinar_data, false );
			}
			return $marker;
		}

		if ( ! wi_reg_cta_has_video_source( $webinar_data, $params ) ) {
			return $marker;
		}
		$html = webinarignition_get_video_area( $webinar_data, false );
		// Never leak a placeholder from the block: if the render still fell back to a
		// placeholder image, the video area is empty and must take no space.
		if ( '' === trim( (string) $html ) || false !== strpos( (string) $html, 'novideo.png' ) || false !== strpos( (string) $html, 'noctaimage.png' ) ) {
			return $marker;
		}
		return $html;
	}
}

if ( ! function_exists( 'wi_reg_hero_wrapper_class' ) ) {
	/**
	 * The wrapper class every consumer keys on (CSS, JS, self-hide, editor hint).
	 *
	 * @return string
	 */
	function wi_reg_hero_wrapper_class() {
		return 'wi-reg-hero';
	}
}

if ( ! function_exists( 'wi_reg_hero_block_attr' ) ) {
	/**
	 * Serialize one Gutenberg block comment.
	 *
	 * @param string $name  Block name (e.g. core/paragraph).
	 * @param array  $attrs Attributes (JSON-encoded; empty array => no JSON).
	 * @return string
	 */
	function wi_reg_hero_block_attr( $name, $attrs = array() ) {
		if ( empty( $attrs ) ) {
			return '<!-- wp:' . $name . ' -->';
		}
		return '<!-- wp:' . $name . ' ' . wp_json_encode( $attrs ) . ' -->';
	}
}

if ( ! function_exists( 'wi_reg_hero_pattern_markup' ) ) {
	/**
	 * Build the animation as Gutenberg block markup.
	 *
	 * Every slot is optional: a slot without a value is left out instead of rendered
	 * blank, so a host never sees an empty frame. With no arguments the builder returns
	 * the standalone default pattern (used by the block-pattern inserter).
	 *
	 * @param array $args {
	 *     @type string $headline     Slide 1 hook headline.
	 *     @type string $subheadline  Slide 1 subline.
	 *     @type array  $benefits     Slide 1 numbered benefits (strings, max 3).
	 *     @type string $host_name    Host name.
	 *     @type string $host_role    Host role line.
	 *     @type string $host_line    Host credibility line.
	 *     @type string $host_photo   Host photo URL ('' = monogram).
	 *     @type array  $stats        Stats: list of array( 'num' => '200+', 'label' => '…' ).
	 *     @type string $cta_headline Slide 3 headline.
	 *     @type string $cta_sub      Slide 3 subline.
	 *     @type string $cta_label    Slide 3 button label.
	 *     @type array  $recap        Slide 3 recap chips (strings).
	 * }
	 * @return string
	 */
	function wi_reg_hero_pattern_markup( $args = array() ) {
		$defaults = array(
			'headline'     => __( 'Your first live webinar, mapped word for word.', 'webinar-ignition' ),
			'subheadline'  => __( 'No pitch. No tech stress. Just the words that work.', 'webinar-ignition' ),
			'benefits'     => array(
				__( 'Your opening five minutes — planned word for word, so people stay.', 'webinar-ignition' ),
				__( 'The one sentence that turns a viewer into a student.', 'webinar-ignition' ),
				__( 'A natural path into your course — without ever sounding like a pitch.', 'webinar-ignition' ),
			),
			// Placeholder host so the standalone pattern (pattern inserter) is complete
			// and carries a core/image the host can swap. The AI generator passes its own
			// values — an empty host_name there drops the whole slide, never a fake name.
			'host_name'    => __( 'Host name', 'webinar-ignition' ),
			'host_role'    => __( 'What this host does', 'webinar-ignition' ),
			'host_line'    => __( 'One sentence that makes people trust this host.', 'webinar-ignition' ),
			'host_photo'   => '',
			'stats'        => array(),
			'cta_headline' => __( "One hour from now, you'll know exactly what to say.", 'webinar-ignition' ),
			'cta_sub'      => '',
			'cta_label'    => __( 'Save my free seat', 'webinar-ignition' ),
			'recap'        => array(),
		);
		$args = wp_parse_args( is_array( $args ) ? $args : array(), $defaults );

		$benefits = array();
		foreach ( (array) $args['benefits'] as $benefit ) {
			$benefit = trim( wp_strip_all_tags( (string) $benefit ) );
			if ( '' !== $benefit ) {
				$benefits[] = $benefit;
			}
			if ( count( $benefits ) >= 3 ) {
				break;
			}
		}
		$recap = array();
		foreach ( (array) $args['recap'] as $chip ) {
			$chip = trim( wp_strip_all_tags( (string) $chip ) );
			if ( '' !== $chip ) {
				$recap[] = $chip;
			}
			if ( count( $recap ) >= 4 ) {
				break;
			}
		}
		if ( empty( $recap ) ) {
			$recap = $benefits;
		}

		$slides = array();

		/* ---- Slide 1 · the benefit ------------------------------------------------ */
		$s1 = '';
		if ( '' !== trim( (string) $args['headline'] ) || '' !== trim( (string) $args['subheadline'] ) || ! empty( $benefits ) ) {
			$s1 .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-eyebrow' ) ) . "\n";
			$s1 .= '<p class="wi-rh-eyebrow">' . esc_html__( 'In this live hour', 'webinar-ignition' ) . '</p>' . "\n";
			$s1 .= '<!-- /wp:paragraph -->' . "\n\n";
			if ( '' !== trim( (string) $args['headline'] ) ) {
				$s1 .= wi_reg_hero_block_attr( 'heading', array( 'className' => 'wi-rh-h', 'level' => 2 ) ) . "\n";
				$s1 .= '<h2 class="wp-block-heading wi-rh-h">' . esc_html( $args['headline'] ) . '</h2>' . "\n";
				$s1 .= '<!-- /wp:heading -->' . "\n\n";
			}
			if ( '' !== trim( (string) $args['subheadline'] ) ) {
				$s1 .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-sub' ) ) . "\n";
				$s1 .= '<p class="wi-rh-sub">' . esc_html( $args['subheadline'] ) . '</p>' . "\n";
				$s1 .= '<!-- /wp:paragraph -->' . "\n\n";
			}
			if ( ! empty( $benefits ) ) {
				$s1 .= wi_reg_hero_block_attr( 'list', array( 'className' => 'wi-rh-benefits' ) ) . "\n";
				$s1 .= '<ul class="wp-block-list wi-rh-benefits">';
				foreach ( $benefits as $benefit ) {
					$s1 .= '<!-- wp:list-item -->' . "\n";
					$s1 .= '<li>' . esc_html( $benefit ) . '</li>' . "\n";
					$s1 .= '<!-- /wp:list-item -->';
				}
				$s1 .= '</ul>' . "\n";
				$s1 .= '<!-- /wp:list -->' . "\n\n";
			}
			$slides[] = wi_reg_hero_wrap_group( 'wi-reg-hero__slide', trim( $s1 ) );
		}

		/* ---- Slide 2 · the person ------------------------------------------------- */
		$host_name = trim( wp_strip_all_tags( (string) $args['host_name'] ) );
		$host_role = trim( wp_strip_all_tags( (string) $args['host_role'] ) );
		$host_line = trim( wp_strip_all_tags( (string) $args['host_line'] ) );
		$host_img  = trim( (string) $args['host_photo'] );
		$stats     = is_array( $args['stats'] ) ? array_slice( $args['stats'], 0, 2 ) : array();

		if ( '' !== $host_name || '' !== $host_img || ! empty( $stats ) ) {
			$s2 = wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-eyebrow' ) ) . "\n";
			$s2 .= '<p class="wi-rh-eyebrow">' . esc_html__( 'Your host', 'webinar-ignition' ) . '</p>' . "\n";
			$s2 .= '<!-- /wp:paragraph -->' . "\n\n";

			$image = wi_reg_hero_block_attr( 'image', array( 'className' => 'wi-rh-host__photo' ) ) . "\n";
			$image .= '<figure class="wp-block-image wi-rh-host__photo"><img src="' . wi_reg_hero_img_src( '' !== $host_img ? $host_img : wi_reg_hero_placeholder_pixel() ) . '" alt=""/></figure>' . "\n";
			$image .= '<!-- /wp:image -->';
			$avatar = wi_reg_hero_wrap_group( 'wi-rh-host__avatar', $image );

			$body = '';
			if ( '' !== $host_name ) {
				$body .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-host__name' ) ) . "\n";
				$body .= '<p class="wi-rh-host__name">' . esc_html( $host_name ) . '</p>' . "\n";
				$body .= '<!-- /wp:paragraph -->' . "\n\n";
			}
			if ( '' !== $host_role ) {
				$body .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-host__role' ) ) . "\n";
				$body .= '<p class="wi-rh-host__role">' . esc_html( $host_role ) . '</p>' . "\n";
				$body .= '<!-- /wp:paragraph -->' . "\n\n";
			}
			if ( '' !== $host_line ) {
				$body .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-host__line' ) ) . "\n";
				$body .= '<p class="wi-rh-host__line">' . esc_html( $host_line ) . '</p>' . "\n";
				$body .= '<!-- /wp:paragraph -->' . "\n\n";
			}

			$host_body = '' !== trim( $body ) ? wi_reg_hero_wrap_group( 'wi-rh-host__body', trim( $body ) ) : '';
			$host_card = wi_reg_hero_wrap_group( 'wi-rh-host', trim( $avatar . ( '' !== $host_body ? "\n\n" . $host_body : '' ) ) );
			$s2       .= $host_card . "\n\n";

			if ( ! empty( $stats ) ) {
				$stats_inner = '';
				foreach ( $stats as $stat ) {
					if ( ! is_array( $stat ) ) {
						continue;
					}
					$num   = isset( $stat['num'] ) ? trim( wp_strip_all_tags( (string) $stat['num'] ) ) : '';
					$label = isset( $stat['label'] ) ? trim( wp_strip_all_tags( (string) $stat['label'] ) ) : '';
					if ( '' === $num || '' === $label ) {
						continue;
					}
					$one  = wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-stat__num' ) ) . "\n";
					$one .= '<p class="wi-rh-stat__num">' . esc_html( $num ) . '</p>' . "\n";
					$one .= '<!-- /wp:paragraph -->' . "\n\n";
					$one .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-stat__label' ) ) . "\n";
					$one .= '<p class="wi-rh-stat__label">' . esc_html( $label ) . '</p>' . "\n";
					$one .= '<!-- /wp:paragraph -->';
					$stats_inner .= wi_reg_hero_wrap_group( 'wi-rh-stat', trim( $one ) ) . "\n";
				}
				if ( '' !== trim( $stats_inner ) ) {
					$s2 .= wi_reg_hero_wrap_group( 'wi-rh-stats', trim( $stats_inner ) ) . "\n";
				}
			}
			$slides[] = wi_reg_hero_wrap_group( 'wi-reg-hero__slide', trim( $s2 ) );
		}

		/* ---- Slide 3 · the action ------------------------------------------------- */
		$cta_label = trim( wp_strip_all_tags( (string) $args['cta_label'] ) );
		if ( '' === $cta_label ) {
			$cta_label = __( 'Save my free seat', 'webinar-ignition' );
		}
		$s3 = wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-eyebrow' ) ) . "\n";
		$s3 .= '<p class="wi-rh-eyebrow">' . esc_html__( 'Free seat', 'webinar-ignition' ) . '</p>' . "\n";
		$s3 .= '<!-- /wp:paragraph -->' . "\n\n";
		if ( '' !== trim( (string) $args['cta_headline'] ) ) {
			$s3 .= wi_reg_hero_block_attr( 'heading', array( 'className' => 'wi-rh-h', 'level' => 2 ) ) . "\n";
			$s3 .= '<h2 class="wp-block-heading wi-rh-h">' . esc_html( $args['cta_headline'] ) . '</h2>' . "\n";
			$s3 .= '<!-- /wp:heading -->' . "\n\n";
		}
		if ( '' !== trim( (string) $args['cta_sub'] ) ) {
			$s3 .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-sub' ) ) . "\n";
			$s3 .= '<p class="wi-rh-sub">' . esc_html( $args['cta_sub'] ) . '</p>' . "\n";
			$s3 .= '<!-- /wp:paragraph -->' . "\n\n";
		}
		if ( ! empty( $recap ) ) {
			$s3 .= wi_reg_hero_block_attr( 'list', array( 'className' => 'wi-rh-recap' ) ) . "\n";
			$s3 .= '<ul class="wp-block-list wi-rh-recap">';
			foreach ( $recap as $chip ) {
				$s3 .= '<!-- wp:list-item -->' . "\n";
				$s3 .= '<li>' . esc_html( $chip ) . '</li>' . "\n";
				$s3 .= '<!-- /wp:list-item -->';
			}
			$s3 .= '</ul>' . "\n";
			$s3 .= '<!-- /wp:list -->' . "\n\n";
		}
		$s3 .= wi_reg_hero_block_attr( 'buttons', array( 'className' => 'wi-rh-cta-row' ) ) . "\n";
		$s3 .= '<div class="wp-block-buttons wi-rh-cta-row"><!-- wp:button {"className":"wi-rh-cta"} -->' . "\n";
		$s3 .= '<div class="wp-block-button wi-rh-cta"><a class="wp-block-button__link wp-element-button" href="#optEmail">' . esc_html( $cta_label ) . '</a></div>' . "\n";
		$s3 .= '<!-- /wp:button --></div>' . "\n";
		$s3 .= '<!-- /wp:buttons -->' . "\n\n";
		$s3 .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-hint' ) ) . "\n";
		$s3 .= '<p class="wi-rh-hint">' . esc_html__( 'Your email goes here', 'webinar-ignition' ) . '</p>' . "\n";
		$s3 .= '<!-- /wp:paragraph -->';
		$slides[] = wi_reg_hero_wrap_group( 'wi-reg-hero__slide', trim( $s3 ) );

		$viewport = wi_reg_hero_wrap_group( 'wi-reg-hero__viewport', implode( "\n\n", $slides ) );

		return wi_reg_hero_wrap_group( wi_reg_hero_wrapper_class(), $viewport );
	}
}

if ( ! function_exists( 'wi_reg_hero_wrap_group' ) ) {
	/**
	 * Wrap inner block markup in a core/group with one extra class.
	 *
	 * @param string $class Extra class (space separated allowed).
	 * @param string $inner Inner block markup.
	 * @return string
	 */
	function wi_reg_hero_wrap_group( $class, $inner ) {
		$attrs = array( 'className' => $class, 'layout' => array( 'type' => 'default' ) );
		return wi_reg_hero_block_attr( 'group', $attrs ) . "\n"
			. '<div class="wp-block-group ' . esc_attr( $class ) . '">' . "\n"
			. $inner . "\n"
			. '</div>' . "\n"
			. '<!-- /wp:group -->';
	}
}

if ( ! function_exists( 'wi_reg_hero_replace_block' ) ) {
	/**
	 * Replace the existing animation group in page content with fresh markup.
	 *
	 * Works on the parsed block tree (never on raw HTML), so attribute order and
	 * whitespace can never make it miss.
	 *
	 * @param string $content Page post_content.
	 * @param string $markup  New animation markup.
	 * @return string
	 */
	function wi_reg_hero_replace_block( $content, $markup, &$found = null ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			$found = false;
			return $content;
		}
		$blocks = parse_blocks( (string) $content );
		$found  = false;
		wi_reg_hero_replace_block_recursive( $blocks, (string) $markup, $found );
		return $found ? serialize_blocks( $blocks ) : (string) $content;
	}
}

if ( ! function_exists( 'wi_reg_hero_replace_block_recursive' ) ) {
	/**
	 * @param array  $blocks  Blocks (by ref).
	 * @param string $markup  New markup.
	 * @param bool   $changed Set true when something was replaced (by ref).
	 * @return void
	 */
	function wi_reg_hero_replace_block_recursive( &$blocks, $markup, &$changed ) {
		foreach ( $blocks as $i => &$b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				$parsed = parse_blocks( $markup );
				if ( ! empty( $parsed[0] ) && is_array( $parsed[0] ) ) {
					$blocks[ $i ] = $parsed[0];
					$changed      = true;
				}
				continue;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_replace_block_recursive( $b['innerBlocks'], $markup, $changed );
			}
		}
	}
}

if ( ! function_exists( 'wi_reg_hero_insert_after_video' ) ) {
	/**
	 * Insert the animation right after the wp:shortcode that holds the video block.
	 *
	 * @param string $content Page post_content.
	 * @param string $markup  Animation markup.
	 * @return string
	 */
	function wi_reg_hero_insert_after_video( $content, $markup ) {
		$content = (string) $content;
		if ( false === strpos( $content, 'reg_video_area' ) ) {
			return $content;
		}
		// Insert on the markup string, right after the closing comment of the shortcode
		// block that carries reg_video_area. A parsed-tree insert would need a matching
		// null placeholder in the parent's innerContent, otherwise serialize_blocks drops
		// the new sibling — the string insert has no such trap and is deterministic.
		$needle = '<!-- /wp:shortcode -->';
		$pos    = 0;
		while ( false !== ( $found = strpos( $content, $needle, $pos ) ) ) {
			$before = substr( $content, 0, $found );
			$open   = strrpos( $before, '<!-- wp:shortcode' );
			if ( false !== $open && false !== strpos( substr( $before, $open ), 'reg_video_area' ) ) {
				$at = $found + strlen( $needle );
				return substr( $content, 0, $at ) . "\n\n" . $markup . substr( $content, $at );
			}
			$pos = $found + strlen( $needle );
		}
		return $content;
	}
}

if ( ! function_exists( 'wi_reg_hero_ensure_block' ) ) {
	/**
	 * Make sure the animation block is on the page: replace it when present, insert
	 * it after the video block when it is missing.
	 *
	 * @param string $content Page post_content.
	 * @param string $markup  Animation markup.
	 * @return string
	 */
	function wi_reg_hero_ensure_block( $content, $markup ) {
		$content = (string) $content;
		$found   = false;
		$replaced = wi_reg_hero_replace_block( $content, $markup, $found );
		// Presence decides, not "content changed": a byte-identical replacement (same
		// markup re-applied) must not fall through and insert a second copy.
		if ( $found ) {
			return $replaced;
		}
		return wi_reg_hero_insert_after_video( $content, $markup );
	}
}

if ( ! function_exists( 'wi_reg_hero_img_src' ) ) {
	/**
	 * Escape an image src for an attribute.
	 *
	 * esc_url() strips the `data:` protocol, which would turn the transparent
	 * placeholder pixel into `src=""` (a broken image in the editor). A data URI is
	 * therefore attribute-escaped instead; every real URL keeps esc_url().
	 *
	 * @param string $url Image URL.
	 * @return string
	 */
	function wi_reg_hero_img_src( $url ) {
		$url = (string) $url;
		return ( 0 === strpos( $url, 'data:' ) ) ? esc_attr( $url ) : esc_url( $url );
	}
}

if ( ! function_exists( 'wi_reg_hero_placeholder_pixel' ) ) {
	/**
	 * Transparent 1x1 used when no host photo is known — the JS shows the monogram for it.
	 *
	 * @return string
	 */
	function wi_reg_hero_placeholder_pixel() {
		return 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==';
	}
}

if ( ! function_exists( 'wi_reg_hero_register_pattern' ) ) {
	/**
	 * Register the pattern category + pattern so the block is visible and insertable.
	 *
	 * @return void
	 */
	function wi_reg_hero_register_pattern() {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}
		if ( function_exists( 'register_block_pattern_category' ) ) {
			register_block_pattern_category(
				'webinarignition',
				array( 'label' => __( 'WebinarIgnition', 'webinar-ignition' ) )
			);
		}
		register_block_pattern(
			'wi/reg-hero-animation',
			array(
				'title'       => __( 'Webinar hero animation (video fallback)', 'webinar-ignition' ),
				'description' => __( 'A self-running benefit → host → sign-up animation that stands in for a missing CTA video. Every text is a normal block you can edit or delete.', 'webinar-ignition' ),
				'categories'  => array( 'webinarignition' ),
				'content'     => wi_reg_hero_pattern_markup(),
			)
		);
	}
}
add_action( 'init', 'wi_reg_hero_register_pattern' );

if ( ! function_exists( 'wi_reg_cta_has_video_source' ) ) {
	/**
	 * Does this campaign actually have a CTA video to show?
	 *
	 * Mirrors the resolution inside webinarignition_get_video_area() so the animation's
	 * self-hide and the video block can never drift apart: the shortcode override
	 * (custom_video_url), the campaign MP4/YouTube field (lp_cta_video_url) and the
	 * embed code (lp_cta_video_code, YouTube link or iframe/video markup) all count.
	 *
	 * @param object $webinar_data     Campaign.
	 * @param array  $shortcode_params Calling shortcode params (may carry custom_video_url).
	 * @return bool
	 */
	function wi_reg_cta_has_video_source( $webinar_data, $shortcode_params = array() ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		// #Animation-only (Tobias 2026-09-18): `hero_animation` ist die ausdrueckliche Wahl
		// der Animation. Sie darf nie von einem liegengebliebenen Video-Feld ueberstimmt
		// werden — sonst verschwindet die Animation und ein Alt-Video steht allein da. Ein
		// ausdruecklicher Shortcode-Override des Hosts (custom_video_url) gewinnt dagegen.
		$shortcode_params = is_array( $shortcode_params ) ? $shortcode_params : array();
		$wi_type          = isset( $webinar_data->lp_cta_type ) ? (string) $webinar_data->lp_cta_type : '';
		if ( 'hero_animation' === $wi_type ) {
			return ! empty( $shortcode_params['custom_video_url'] );
		}

		$video_source = ! empty( $shortcode_params['custom_video_url'] )
			? (string) $shortcode_params['custom_video_url']
			: ( isset( $webinar_data->lp_cta_video_url ) ? (string) $webinar_data->lp_cta_video_url : '' );

		if ( '' !== trim( $video_source ) ) {
			return true;
		}

		$code = isset( $webinar_data->lp_cta_video_code ) ? (string) $webinar_data->lp_cta_video_code : '';
		if ( '' === trim( $code ) ) {
			return false;
		}
		if ( function_exists( 'wi_cta_extract_youtube_video_id_from_any' ) && '' !== wi_cta_extract_youtube_video_id_from_any( $code ) ) {
			return true;
		}
		$html = function_exists( 'do_shortcode' ) ? do_shortcode( $code ) : $code;
		return (bool) preg_match( '/<(iframe|video|embed|source)\b/i', (string) $html );
	}
}

if ( ! function_exists( 'wi_reg_hero_content_has_animation' ) ) {
	/**
	 * Does this page content carry the animation wrapper class?
	 *
	 * @param string $content Page post_content.
	 * @return bool
	 */
	function wi_reg_hero_content_has_animation( $content ) {
		// The wrapper class always appears quoted — in the block JSON ("className":"wi-reg-hero")
		// and in the rendered div (class="wp-block-group wi-reg-hero"). The trailing quote keeps
		// the unrelated legacy class `wi-reg-hero-title` from matching.
		return ( false !== strpos( (string) $content, wi_reg_hero_wrapper_class() . '"' ) );
	}
}

if ( ! function_exists( 'wi_reg_hero_page_campaign' ) ) {
	/**
	 * Resolve the campaign of a page from the first WebinarIgnition shortcode on it,
	 * plus the shortcode params (custom_video_url) of its reg_video_area block.
	 *
	 * @param int $post_id Page id.
	 * @return array{data:object|null,params:array}
	 */
	function wi_reg_hero_page_campaign( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return array( 'data' => null, 'params' => array() );
		}
		$content = (string) get_post_field( 'post_content', $post_id );

		$first_id  = 0;
		$cv_by_id  = array();
		if ( preg_match_all( '/\[wi_webinar_block\b([^\]]*)\]/i', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$raw = (string) $m[1];
				if ( ! preg_match( '/\bid=["\']?([^"\'\s\]]*)["\']?/i', $raw, $id_m ) ) {
					continue;
				}
				$raw_id = trim( (string) $id_m[1] );
				if ( $first_id < 1 && preg_match( '/^\d+$/', $raw_id ) ) {
					$first_id = (int) $raw_id;
				}
				// Keep custom_video_url per shortcode id, so a page carrying several
				// campaigns never mixes one campaign's video into another's decision.
				if ( preg_match( '/\bblock=["\']?reg_video_area["\']?/i', $raw )
					&& preg_match( '/\bcustom_video_url=["\']([^"\']*)["\']/i', $raw, $cv_m )
					&& ! isset( $cv_by_id[ $raw_id ] ) ) {
					$cv_by_id[ $raw_id ] = (string) $cv_m[1];
				}
			}
		}

		// The plugin's own page→campaign resolver first (it also resolves a non-numeric
		// id / [WEBINAR_ID] placeholder); then the first numeric shortcode id.
		$cid = 0;
		if ( function_exists( 'wi_sc_resolve_campaign_id_from_page' ) ) {
			$cid = (int) wi_sc_resolve_campaign_id_from_page( $post_id );
		}
		if ( $cid < 1 ) {
			$cid = $first_id;
		}

		$data   = null;
		$params = array();
		if ( $cid > 0 ) {
			$maybe = WebinarignitionManager::webinarignition_get_webinar_data( $cid );
			if ( is_object( $maybe ) ) {
				$data = $maybe;
			}
			if ( isset( $cv_by_id[ (string) $cid ] ) ) {
				$params['custom_video_url'] = $cv_by_id[ (string) $cid ];
			}
		}
		return array( 'data' => $data, 'params' => $params );
	}
}

if ( ! function_exists( 'wi_reg_hero_page_cta_has_content' ) ) {
	/**
	 * Does the CTA slot of this page's campaign really render something?
	 *
	 * That is exactly the condition the animation hides itself on, so "never both at
	 * once" holds for every CTA type:
	 *   - video / empty type: a real video source (wi_reg_cta_has_video_source);
	 *   - image type: a real lp_cta_image (a stray video field is ignored by the image
	 *     branch, so it must not hide the animation).
	 *
	 * Cached per request.
	 *
	 * @param int $post_id Page id.
	 * @return bool
	 */
	function wi_reg_hero_page_cta_has_content( $post_id ) {
		static $cache = array();
		$post_id = absint( $post_id );
		if ( isset( $cache[ $post_id ] ) ) {
			return $cache[ $post_id ];
		}
		$ctx = wi_reg_hero_page_campaign( $post_id );
		$has = false;
		if ( is_object( $ctx['data'] ) ) {
			$type = isset( $ctx['data']->lp_cta_type ) ? (string) $ctx['data']->lp_cta_type : '';
			$has  = ( 'image' === $type )
				? ! empty( $ctx['data']->lp_cta_image )
				: wi_reg_cta_has_video_source( $ctx['data'], $ctx['params'] );
		}
		$cache[ $post_id ] = $has;
		return $has;
	}
}

if ( ! function_exists( 'wi_reg_hero_maybe_hide_block' ) ) {
	/**
	 * Self-hide: drop the animation wrapper on the frontend while a CTA video is set.
	 *
	 * Runs for the frontend render only (static core blocks are rendered client-side in
	 * the editor, so the editor keeps showing the animation and its hint).
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	function wi_reg_hero_maybe_hide_block( $block_content, $block ) {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $block_content;
		}
		if ( empty( $block['blockName'] ) || 'core/group' !== $block['blockName'] ) {
			return $block_content;
		}
		$class = isset( $block['attrs']['className'] ) ? (string) $block['attrs']['className'] : '';
		if ( false === strpos( ' ' . $class . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
			return $block_content;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			$post = get_post();
			$post_id = $post ? (int) $post->ID : 0;
		}
		if ( $post_id > 0 && wi_reg_hero_page_cta_has_content( $post_id ) ) {
			return '';
		}
		return $block_content;
	}
}
add_filter( 'render_block', 'wi_reg_hero_maybe_hide_block', 10, 2 );

if ( ! function_exists( 'wi_reg_hero_maybe_enqueue_assets' ) ) {
	/**
	 * Load the animation CSS/JS only on a singular page that really carries the block.
	 *
	 * @return void
	 */
	function wi_reg_hero_maybe_enqueue_assets() {
		if ( is_admin() || ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( $post_id < 1 ) {
			return;
		}
		if ( ! wi_reg_hero_content_has_animation( (string) get_post_field( 'post_content', $post_id ) ) ) {
			return;
		}
		// The animation hides itself while a video is set — no point loading its assets.
		if ( wi_reg_hero_page_cta_has_content( $post_id ) ) {
			return;
		}

		$css_rel = 'inc/lp/css/wi-reg-hero.css';
		$js_rel  = 'assets/wi-reg-hero.js';
		$ver_css = function_exists( 'wi_asset_version' ) ? wi_asset_version( $css_rel ) : WEBINARIGNITION_VERSION;
		$ver_js  = function_exists( 'wi_asset_version' ) ? wi_asset_version( $js_rel ) : WEBINARIGNITION_VERSION;

		wp_enqueue_style( 'wi-reg-hero', WEBINARIGNITION_URL . $css_rel, array(), $ver_css );
		wp_enqueue_script( 'wi-reg-hero', WEBINARIGNITION_URL . $js_rel, array(), $ver_js, true );
		wp_localize_script(
			'wi-reg-hero',
			'wiRegHeroL10n',
			array(
				'slide'  => __( 'Slide', 'webinar-ignition' ),
				'slides' => __( 'Slides', 'webinar-ignition' ),
				'play'   => __( 'Play animation', 'webinar-ignition' ),
				'pause'  => __( 'Pause animation', 'webinar-ignition' ),
				'prev'   => __( 'Previous slide', 'webinar-ignition' ),
				'next'   => __( 'Next slide', 'webinar-ignition' ),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_reg_hero_maybe_enqueue_assets', 20 );

if ( ! function_exists( 'wi_reg_hero_editor_hint_enqueue' ) ) {
	/**
	 * Editor-only hint at the animation / video block. Never touches the frontend.
	 *
	 * @return void
	 */
	function wi_reg_hero_editor_hint_enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! isset( $screen->post_type ) || 'page' !== $screen->post_type ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $post_id < 1 ) {
			return;
		}
		$content = (string) get_post_field( 'post_content', $post_id );
		if ( ! wi_reg_hero_content_has_animation( $content ) && false === strpos( $content, 'reg_video_area' ) ) {
			return;
		}

		wp_enqueue_script(
			'wi-reg-hero-editor',
			WEBINARIGNITION_URL . 'assets/wi-reg-hero-editor.js',
			array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1.0',
			true
		);
		wp_localize_script(
			'wi-reg-hero-editor',
			'wiRegHeroEditor',
			array(
				'videoSet'  => wi_reg_hero_page_cta_has_content( $post_id ) ? 1 : 0,
				'hasAnim'   => wi_reg_hero_content_has_animation( $content ) ? 1 : 0,
				'hasVideo'  => ( false !== strpos( $content, 'reg_video_area' ) ) ? 1 : 0,
				'hintVideoSet'   => __( 'A CTA video or image is set — this animation is hidden on the page.', 'webinar-ignition' ),
				'hintNoVideo'    => __( 'No CTA video or image set — this area currently takes no space.', 'webinar-ignition' ),
			)
		);
	}
}
add_action( 'enqueue_block_editor_assets', 'wi_reg_hero_editor_hint_enqueue', 40 );
