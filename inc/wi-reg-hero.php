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
 * custom_video_url) — the host can simply delete the animation.
 *
 * THE ONE EXCEPTION (Tobias 2026-09-30, hart): `lp_cta_type = video_and_animation` is the
 * third CTA state — the video stands on top and the animation below it, BOTH at once. Only
 * that value lifts the self-hide (see wi_reg_hero_page_cta_has_content()); `video` and
 * `hero_animation` behave exactly as before. The value name lives in exactly one place:
 * wi_cta_type_is_video_and_animation() below.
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
		// image it takes no space, so noctaimage.png never stands next to the animation. That
		// self-hide exception does NOT apply to `video_and_animation`: there the animation must
		// stand below the video, so wi_reg_hero_page_cta_has_content() answers false.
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

if ( ! function_exists( 'wi_cta_type_is_video_and_animation' ) ) {
	/**
	 * Is this the THIRD registration CTA type — video on top, built-in animation below?
	 *
	 * (Tobias 2026-09-30, hart.) Until now `lp_cta_type` was either `video` or `hero_animation`,
	 * so the participant saw the host's clip OR the animation, never both. The new value
	 * `video_and_animation` renders both: the CTA video first, the animation underneath.
	 *
	 * This helper is the ONE home of the value name. Every reader keys on it, so the name cannot
	 * drift; the two places that cannot call it (the video_settings JSON enum in
	 * inc/wi-capability-kernel-part2.php and the wp-admin radio in UI/app/tab3.php) carry the
	 * same literal next to a pointer back here, and tests/wi-cta-video-and-animation-check.php
	 * pins all of them to this one string.
	 *
	 * Existing campaigns are untouched: `video` and `hero_animation` keep their exact former
	 * behaviour, and `lp_cta_video_url` is never rewritten by any of the three states.
	 *
	 * @param string $type Stored lp_cta_type value.
	 * @return bool
	 */
	function wi_cta_type_is_video_and_animation( $type ) {
		return 'video_and_animation' === (string) $type;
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
			'cta_label'    => __( 'Save my spot', 'webinar-ignition' ),
			'eyebrow'      => '',
			// Slide-2 kicker. Translatable by default; an explicit override (agent /
			// wi_reg_use_animation host_label) lets the host reword it.
			'host_label'   => _x( 'Your host', 'user_journey', 'webinar-ignition' ),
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
			// Kicker is language- and type-aware (live vs evergreen) via $args['eyebrow'];
			// only the standalone pattern (block inserter, no campaign) falls back to the
			// translatable live phrasing.
			$wi_eyebrow = trim( wp_strip_all_tags( (string) ( isset( $args['eyebrow'] ) ? $args['eyebrow'] : '' ) ) );
			if ( '' === $wi_eyebrow ) {
				// __() (not esc_html__): the single esc_html() below already escapes once.
				$wi_eyebrow = __( 'In this live hour', 'webinar-ignition' );
			}
			$s1 .= wi_reg_hero_block_attr( 'paragraph', array( 'className' => 'wi-rh-eyebrow' ) ) . "\n";
			$s1 .= '<p class="wi-rh-eyebrow">' . esc_html( $wi_eyebrow ) . '</p>' . "\n";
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
			$wi_host_label = trim( wp_strip_all_tags( (string) ( isset( $args['host_label'] ) ? $args['host_label'] : '' ) ) );
			if ( '' === $wi_host_label ) {
				$wi_host_label = _x( 'Your host', 'user_journey', 'webinar-ignition' );
			}
			$s2 .= '<p class="wi-rh-eyebrow">' . esc_html( $wi_host_label ) . '</p>' . "\n";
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
		$s3        = '';
		$cta_label = trim( wp_strip_all_tags( (string) $args['cta_label'] ) );
		if ( '' === $cta_label ) {
			// Neutral, honest fallback — never "free" (a paid webinar would be lied to).
			$cta_label = __( 'Save my spot', 'webinar-ignition' );
		}
		// No kicker line on slide 3 (Tobias 2026-09-24): "Free seat" was wrong for a PAID
		// webinar, and any kicker only repeats the button. The slide opens straight with the
		// headline / recap / button.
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
		$s3 .= '<!-- /wp:buttons -->';
		// No separate hand below the button (Tobias 2026-09-25): it pointed down while the
		// button chevron pointed right — two cues, two directions. The direction-aware hand now
		// lives ON the button itself (see wi-reg-hero-pointer.css), so there is nothing here.
		$slides[] = wi_reg_hero_wrap_group( 'wi-reg-hero__slide', trim( $s3 ) );

		$viewport = wi_reg_hero_wrap_group( 'wi-reg-hero__viewport', implode( "\n\n", $slides ) );

		// A campaign id stamps the wrapper with a marker class, so on a page shared by several
		// campaigns the on-demand switch replaces ONLY its own animation, never a neighbour's.
		$wrapper = wi_reg_hero_wrapper_class();
		if ( ! empty( $args['campaign_id'] ) ) {
			$wrapper .= ' ' . wi_reg_hero_campaign_class( absint( $args['campaign_id'] ) );
		}

		return wi_reg_hero_wrap_group( $wrapper, $viewport );
	}
}

if ( ! function_exists( 'wi_reg_hero_campaign_class' ) ) {
	/**
	 * The per-campaign marker class on the animation wrapper.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string
	 */
	function wi_reg_hero_campaign_class( $campaign_id ) {
		// Single hyphens only: WordPress escapes a double hyphen in block-comment JSON to
		// "u002d", so a "--" marker would not survive serialize_blocks() and a re-run could
		// no longer recognise its own animation.
		return 'wi-reg-hero-c' . absint( $campaign_id );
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
	 * @param string $content       Page post_content.
	 * @param string $markup        New animation markup.
	 * @param bool   $found         Set true when something was replaced (by ref).
	 * @param string $require_class Only replace an animation that carries this extra class.
	 * @return string
	 */
	function wi_reg_hero_replace_block( $content, $markup, &$found = null, $require_class = '' ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			$found = false;
			return $content;
		}
		$blocks = parse_blocks( (string) $content );
		$found  = false;
		wi_reg_hero_replace_block_recursive( $blocks, (string) $markup, $found, $require_class );
		return $found ? serialize_blocks( $blocks ) : (string) $content;
	}
}

if ( ! function_exists( 'wi_reg_hero_replace_block_recursive' ) ) {
	/**
	 * @param array  $blocks        Blocks (by ref).
	 * @param string $markup        New markup.
	 * @param bool   $changed       Set true when something was replaced (by ref).
	 * @param string $require_class Only replace an animation that carries this extra class.
	 * @return void
	 */
	function wi_reg_hero_replace_block_recursive( &$blocks, $markup, &$changed, $require_class = '' ) {
		foreach ( $blocks as $i => &$b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				// A foreign campaign's animation (different marker) is left untouched.
				if ( '' !== (string) $require_class && false === strpos( ' ' . $cls . ' ', ' ' . $require_class . ' ' ) ) {
					continue;
				}
				$parsed = parse_blocks( $markup );
				if ( ! empty( $parsed[0] ) && is_array( $parsed[0] ) ) {
					$blocks[ $i ] = $parsed[0];
					$changed      = true;
				}
				continue;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_replace_block_recursive( $b['innerBlocks'], $markup, $changed, $require_class );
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
	function wi_reg_hero_insert_after_video( $content, $markup, $campaign_id = 0, $allow_placeholder = false ) {
		$content     = (string) $content;
		$campaign_id = (int) $campaign_id;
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
			if ( false !== $open && false !== strpos( (string) substr( $before, $open ), 'reg_video_area' ) ) {
				// On a page shared by several campaigns, place the animation right after
				// THIS campaign's video block, never after another campaign's.
				if ( $campaign_id > 0 && ! wi_reg_hero_content_targets_campaign( substr( $before, $open ), $campaign_id, $allow_placeholder ) ) {
					$pos = $found + strlen( $needle );
					continue;
				}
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
	 * @param int    $campaign_id      Campaign id (marker scoping).
	 * @param bool   $allow_placeholder Treat a [WEBINAR_ID] video area as this campaign's.
	 * @param bool   $replace_existing Replace an existing animation (true) or keep the
	 *                                 host's own edited version (false).
	 * @return string
	 */
	function wi_reg_hero_ensure_block( $content, $markup, $campaign_id = 0, $allow_placeholder = false, $replace_existing = true ) {
		$content = (string) $content;
		$found   = false;
		// With a campaign id, only THIS campaign's animation (its marker class) may be
		// replaced — a shared page never loses a neighbour's animation.
		$require  = ( (int) $campaign_id > 0 ) ? wi_reg_hero_campaign_class( $campaign_id ) : '';
		$replaced = wi_reg_hero_replace_block( $content, $markup, $found, $require );
		// Presence decides, not "content changed": a byte-identical replacement (same
		// markup re-applied) must not fall through and insert a second copy.
		if ( $found ) {
			// No-clobber (Tobias 2026-09-25): without EXPLICIT copy the existing animation
			// is the host's own version (edited via wi_reg_page_edit) or the last generation.
			// Leave it untouched instead of overwriting the host's wording.
			if ( ! $replace_existing ) {
				return $content;
			}
			return $replaced;
		}
		// Migration of ONE legacy animation created before the marker existed. Safe only when
		// it carries no campaign marker at all (a marked foreign animation is left alone) and
		// the page has no reg_video_area of ANOTHER campaign (a shared page is never guessed).
		if ( $replace_existing
			&& (int) $campaign_id > 0
			&& 1 === wi_reg_hero_count_animations( $content )
			&& false === strpos( $content, 'wi-reg-hero-c' )
			&& ! wi_reg_hero_has_foreign_video_area( $content, $campaign_id, $allow_placeholder ) ) {
			$found_legacy = false;
			$legacy       = wi_reg_hero_replace_block( $content, $markup, $found_legacy, '' );
			if ( $found_legacy ) {
				return $legacy;
			}
		}
		// Otherwise place THIS campaign's animation next to its own video block. On a shared
		// page a second campaign legitimately gets its own animation beside it.
		return wi_reg_hero_insert_after_video( $content, $markup, $campaign_id, $allow_placeholder );
	}
}

if ( ! function_exists( 'wi_reg_hero_count_animations' ) ) {
	/**
	 * Count the animation groups (class wi-reg-hero) in page content.
	 *
	 * @param string $content Page post_content.
	 * @return int
	 */
	function wi_reg_hero_count_animations( $content ) {
		if ( ! function_exists( 'parse_blocks' ) ) {
			return 0;
		}
		$count = 0;
		wi_reg_hero_count_animations_recursive( parse_blocks( (string) $content ), $count );
		return (int) $count;
	}
}

if ( ! function_exists( 'wi_reg_hero_count_animations_recursive' ) ) {
	/**
	 * @param array $blocks Parsed blocks.
	 * @param int   $count  Counter (by ref).
	 * @return void
	 */
	function wi_reg_hero_count_animations_recursive( $blocks, &$count ) {
		foreach ( (array) $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				$count++;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_count_animations_recursive( $b['innerBlocks'], $count );
			}
		}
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
		//
		// #Video+Animation (Tobias 2026-09-30): `video_and_animation` faellt hier NICHT in diesen
		// Zweig, sondern laeuft bewusst durch die normale Video-Erkennung unten — fuer diesen Wert
		// IST das Video die obere Haelfte. Die Animation wird nicht mehr versteckt, sondern
		// separat in wi_reg_hero_page_cta_has_content() freigehalten.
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
	 * The wrapper class appears quoted in the block JSON ("className":"wi-reg-hero") and in
	 * the rendered div (class="wp-block-group wi-reg-hero"). With a campaign marker it is
	 * followed by a space instead ("wi-reg-hero wi-reg-hero--c123"). Both forms count; the
	 * trailing quote/space keeps the unrelated legacy class `wi-reg-hero-title` from matching.
	 *
	 * @param string $content Page post_content.
	 * @return bool
	 */
	function wi_reg_hero_content_has_animation( $content ) {
		$content = (string) $content;
		return ( false !== strpos( $content, wi_reg_hero_wrapper_class() . '"' )
			|| false !== strpos( $content, wi_reg_hero_wrapper_class() . ' ' ) );
	}
}

if ( ! function_exists( 'wi_reg_hero_content_has_marker' ) ) {
	/**
	 * Does this content's animation carry THIS campaign's marker class?
	 *
	 * The marker stands in the block JSON ("className":"wi-reg-hero wi-reg-hero-c7") and in the
	 * rendered div (class="… wi-reg-hero-c7"). The trailing quote/space keeps `wi-reg-hero-c7`
	 * from matching inside `wi-reg-hero-c77` — the same test the rest of the file uses when it
	 * blanks the video override.
	 *
	 * @param string $content     Page post_content.
	 * @param int    $campaign_id Campaign id (0 = no marker can match).
	 * @return bool
	 */
	function wi_reg_hero_content_has_marker( $content, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$content = (string) $content;
		$marker  = wi_reg_hero_campaign_class( $campaign_id );
		return ( false !== strpos( $content, $marker . '"' ) || false !== strpos( $content, $marker . ' ' ) );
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

		// #Builder-Escape: decode builder-escaped quotes so the id/block matchers below see plain quotes.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( $content );
		}

		$first_id  = 0;
		$cv_by_id  = array();
		if ( preg_match_all( '/\[wi_webinar_block\b([^\]]*)\]/i', $content, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $m ) {
				$raw = (string) $m[1];
				if ( ! preg_match( '/\bid=\\\\?["\']?([^"\'\s\]\\\\]*)/i', $raw, $id_m ) ) {
					continue;
				}
				$raw_id = trim( (string) $id_m[1] );
				if ( $first_id < 1 && preg_match( '/^\d+$/', $raw_id ) ) {
					$first_id = (int) $raw_id;
				}
				// Keep custom_video_url per shortcode id, so a page carrying several
				// campaigns never mixes one campaign's video into another's decision.
				if ( preg_match( '/\bblock=\\\\?["\']?reg_video_area\\\\?["\']?/i', $raw )
					&& preg_match( '/\bcustom_video_url=\\\\?["\']([^"\']*)\\\\?["\']/i', $raw, $cv_m )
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
	 * That is exactly the condition the animation hides itself on, so the animation and the
	 * video never stand in the same slot twice:
	 *   - video / empty type: a real video source (wi_reg_cta_has_video_source);
	 *   - image type: a real lp_cta_image (a stray video field is ignored by the image
	 *     branch, so it must not hide the animation).
	 *
	 * THE EXCEPTION (Tobias 2026-09-30): `video_and_animation` answers false on purpose. That
	 * state exists precisely to show the video AND the animation, so the video must never hide
	 * the animation. This one answer drives all three consumers in the right direction: the
	 * self-hide keeps the block, the asset enqueue loads the animation's CSS/JS, and the editor
	 * hint stops claiming the animation is hidden.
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
			if ( wi_cta_type_is_video_and_animation( $type ) ) {
				// Video on top, animation below — the animation is never "covered".
				$has = false;
			} else {
				$has = ( 'image' === $type )
					? ! empty( $ctx['data']->lp_cta_image )
					: wi_reg_cta_has_video_source( $ctx['data'], $ctx['params'] );
			}
		}
		$cache[ $post_id ] = $has;
		return $has;
	}
}

if ( ! function_exists( 'wi_reg_hero_maybe_hide_block' ) ) {
	/**
	 * Self-hide: drop the animation wrapper on the frontend while a CTA video is set.
	 *
	 * Not for `lp_cta_type = video_and_animation`: that state wants both, and
	 * wi_reg_hero_page_cta_has_content() answers false for it, so the block stays.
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
		// The animation hides itself while a video is set — no point loading its assets. With
		// `video_and_animation` it does NOT hide, so the helper answers false and its assets
		// load exactly like on an animation-only page.
		if ( wi_reg_hero_page_cta_has_content( $post_id ) ) {
			return;
		}

		$css_rel = 'inc/lp/css/wi-reg-hero.css';
		$js_rel  = 'assets/wi-reg-hero.js';
		// The slide-3 pointer (direction-aware hand on the button) lives in its own file so it
		// never entangles with the hero's tokens/colour work. Loaded after wi-reg-hero.css.
		$css_ptr_rel = 'inc/lp/css/wi-reg-hero-pointer.css';
		// wi_asset_version() only returns the plugin version, so a same-version redeploy left
		// the browser on the OLD animation CSS (measured: the old chevron survived a deploy).
		// These three files change often, so use the plugin's existing filemtime fingerprint —
		// any edit busts the cache without a release, one convention across the plugin.
		$wi_hero_ver = function ( $rel ) {
			if ( function_exists( 'wi_fingerprint_asset_version' ) ) {
				return wi_fingerprint_asset_version( $rel );
			}
			return function_exists( 'wi_asset_version' ) ? wi_asset_version( $rel ) : ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' );
		};
		$ver_css = $wi_hero_ver( $css_rel );
		$ver_js  = $wi_hero_ver( $js_rel );
		$ver_ptr = $wi_hero_ver( $css_ptr_rel );

		wp_enqueue_style( 'wi-reg-hero', WEBINARIGNITION_URL . $css_rel, array(), $ver_css );
		wp_enqueue_style( 'wi-reg-hero-pointer', WEBINARIGNITION_URL . $css_ptr_rel, array( 'wi-reg-hero' ), $ver_ptr );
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

/*
 * ---------------------------------------------------------------------------
 * On-demand switch: replace a campaign's CTA video with the built-in animation
 * (Tobias 2026-09-24). The AI builder inserts this animation at creation time;
 * these helpers let the Mini-Agent (capability kernel `wi_reg_use_animation`)
 * do the same on an EXISTING campaign: fill the slots from what the campaign
 * and its registration page already carry, insert the block on every page that
 * renders the campaign's reg_video_area, blank the shortcode video override so
 * the animation is not hidden, and keep the stored video field for a switch back.
 * ---------------------------------------------------------------------------
 */

if ( ! function_exists( 'wi_reg_hero_shorten' ) ) {
	/**
	 * Keep one animation line short: first sentence, capped at N words.
	 *
	 * Mirrors the builder's private wi_reg_hero_shorten_text() so the chat path and the
	 * creation path produce the same short slides.
	 *
	 * @param string $text      Raw text.
	 * @param int    $max_words Maximum word count (min 3).
	 * @return string
	 */
	function wi_reg_hero_shorten( $text, $max_words = 10 ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' === $text ) {
			return '';
		}
		// First sentence only.
		if ( preg_match( '/^(.+?[.!?…])(\s|$)/u', $text . ' ', $m ) ) {
			$text = trim( (string) $m[1] );
		}
		$text = (string) preg_replace( '/[\s.!?…]+$/u', '', $text );
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		$max_words = max( 3, (int) $max_words );
		$words     = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $words ) || count( $words ) <= $max_words ) {
			return $text;
		}
		return implode( ' ', array_slice( $words, 0, $max_words ) );
	}
}

if ( ! function_exists( 'wi_reg_hero_complete_line' ) ) {
	/**
	 * Turn raw copy into a COMPLETE animation line — never cut mid-sentence.
	 *
	 * The one job here is: do NOT cut. It strips tags, trims and removes the closing
	 * punctuation only — no word cap and NO split on sentence dots. Splitting would turn
	 * an ordinal or an abbreviation into a false sentence end ("Im 3. Quartal" -> "Im 3",
	 * "z. B. ..." -> "z"), storing exactly the half sentence we must prevent. The brevity
	 * is the AI prompt's job (short complete lines); this helper guarantees that whatever
	 * arrives stays whole. A longer line wraps onto a second line instead of ending
	 * half-way.
	 *
	 * @param string $text Raw text.
	 * @return string Complete line (empty when the input is empty).
	 */
	function wi_reg_hero_complete_line( $text ) {
		$text = trim( wp_strip_all_tags( (string) $text ) );
		if ( '' === $text ) {
			return '';
		}
		// Closing punctuation only, UTF-8-safely (rtrim would work bytewise).
		$text = preg_replace( '/[\s.!?…]+$/u', '', $text );
		return is_string( $text ) ? trim( $text ) : '';
	}
}

if ( ! function_exists( 'wi_reg_hero_collect_text_blocks' ) ) {
	/**
	 * Collect list-item, paragraph and heading texts from a parsed block tree.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $items  List-item texts (by ref).
	 * @param array $paras  Paragraph texts (by ref).
	 * @param array $heads  Heading texts (by ref).
	 * @return void
	 */
	function wi_reg_hero_collect_text_blocks( $blocks, &$items, &$paras, &$heads ) {
		foreach ( (array) $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$html = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			if ( 'core/list-item' === $name ) {
				$t = trim( wp_strip_all_tags( $html ) );
				if ( '' !== $t ) {
					$items[] = $t;
				}
			} elseif ( 'core/paragraph' === $name ) {
				$t = trim( wp_strip_all_tags( $html ) );
				if ( '' !== $t ) {
					$paras[] = $t;
				}
			} elseif ( 'core/heading' === $name ) {
				$t = trim( wp_strip_all_tags( $html ) );
				if ( '' !== $t ) {
					$heads[] = $t;
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_collect_text_blocks( $b['innerBlocks'], $items, $paras, $heads );
			}
		}
	}
}

if ( ! function_exists( 'wi_reg_hero_strip_animation' ) ) {
	/**
	 * Remove any existing animation group from page content.
	 *
	 * Needed before deriving benefit lines: on a re-run the page already carries the
	 * animation, and its own eyebrow lines ("In this live hour", "Free seat") must never be
	 * read back as benefits.
	 *
	 * @param string $content Page post_content.
	 * @return string
	 */
	function wi_reg_hero_strip_animation( $content ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return (string) $content;
		}
		return serialize_blocks( wi_reg_hero_strip_animation_recursive( parse_blocks( (string) $content ) ) );
	}
}

if ( ! function_exists( 'wi_reg_hero_strip_animation_recursive' ) ) {
	/**
	 * @param array $blocks Parsed blocks.
	 * @return array Blocks without the animation group.
	 */
	function wi_reg_hero_strip_animation_recursive( $blocks ) {
		$out = array();
		foreach ( (array) $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				continue;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$before = $b['innerBlocks'];
				$after  = wi_reg_hero_strip_animation_recursive( $before );
				if ( count( $after ) !== count( $before ) ) {
					// A child was removed: the parent's innerContent still holds a null
					// placeholder for it, and serialize_blocks() would emit a mismatched tree
					// (WordPress re-parses it with warnings). Rebuild the placeholders.
					$b = wi_reg_hero_rebuild_inner_content( $b, $after );
				} else {
					$b['innerBlocks'] = $after;
				}
			}
			$out[] = $b;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_reg_hero_rebuild_inner_content' ) ) {
	/**
	 * Re-emit a parent block's innerContent so its null placeholders match the remaining
	 * children 1:1 after a child was removed.
	 *
	 * @param array $block        Parent block.
	 * @param array $new_children Remaining innerBlocks, in order.
	 * @return array
	 */
	function wi_reg_hero_rebuild_inner_content( $block, $new_children ) {
		if ( empty( $block['innerContent'] ) || ! is_array( $block['innerContent'] ) ) {
			$block['innerBlocks'] = $new_children;
			return $block;
		}
		$ci  = 0;
		$out = array();
		foreach ( $block['innerContent'] as $seg ) {
			if ( null === $seg ) {
				if ( isset( $new_children[ $ci ] ) ) {
					$out[] = null;
					$ci++;
				}
				// A removed child's placeholder is dropped.
			} else {
				$out[] = $seg;
			}
		}
		$block['innerContent'] = $out;
		$block['innerBlocks']  = $new_children;
		return $block;
	}
}

if ( ! function_exists( 'wi_reg_hero_page_benefits' ) ) {
	/**
	 * Derive up to three benefit lines from an existing registration page.
	 *
	 * Prefers a real list (the "key learnings" list the builder writes). Only when there is
	 * none does it fall back to genuinely short, bullet-like paragraphs — never the page's
	 * own headline/subline (that would just repeat what stands above the animation), never a
	 * long body paragraph chopped into a fake bullet, never a junk line.
	 *
	 * @param string $content Page post_content.
	 * @return string[] Up to three short lines.
	 */
	function wi_reg_hero_page_benefits( $content ) {
		if ( ! function_exists( 'parse_blocks' ) || '' === trim( (string) $content ) ) {
			return array();
		}
		$items = array();
		$paras = array();
		$heads = array();
		wi_reg_hero_collect_text_blocks( parse_blocks( (string) $content ), $items, $paras, $heads );

		// The page's own intro (first heading + first paragraph) must not reappear as a bullet.
		$intro = array();
		if ( ! empty( $heads[0] ) ) {
			$intro[] = mb_strtolower( trim( (string) $heads[0] ) );
		}
		if ( ! empty( $paras[0] ) ) {
			$intro[] = mb_strtolower( trim( (string) $paras[0] ) );
		}

		$ok = static function ( $s ) {
			return ( '' !== $s && mb_strlen( $s ) >= 6 && preg_match( '/\p{L}/u', $s ) );
		};

		$out = array();
		foreach ( $items as $t ) {
			// VOLLSTAENDIG (#Animation, Tobias 2026-09-25): keine Wortkappung — der ganze
			// Listeneintrag bleibt stehen, auch wenn er auf zwei Zeilen umbricht. Nie ein
			// halber Satz.
			$s = wi_reg_hero_complete_line( $t );
			if ( $ok( $s ) && ! in_array( $s, $out, true ) ) {
				$out[] = $s;
			}
			if ( count( $out ) >= 3 ) {
				return $out;
			}
		}
		foreach ( $paras as $t ) {
			$plain = wp_strip_all_tags( (string) $t );
			// Only genuinely short, bullet-like lines; a full paragraph stays out.
			$words = preg_split( '/\s+/u', trim( $plain ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! is_array( $words ) || count( $words ) < 2 || count( $words ) > 12 ) {
				continue;
			}
			if ( in_array( mb_strtolower( trim( $plain ) ), $intro, true ) ) {
				continue;
			}
			$s = wi_reg_hero_complete_line( $t );
			if ( $ok( $s ) && ! in_array( $s, $out, true ) ) {
				$out[] = $s;
			}
			if ( count( $out ) >= 3 ) {
				break;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_reg_hero_labels_for_locale' ) ) {
	/**
	 * The two animation labels, resolved in the PARTICIPANT locale (not the admin locale).
	 *
	 * The label is frozen into the page at write time, so it must be translated in the
	 * webinar language regardless of the language the admin uses. switch_to_locale() around
	 * __() gives exactly that; the strings live in the plugin's .mo set.
	 *
	 * @param string $locale       Participant locale, e.g. de_DE ('' = leave as is).
	 * @param bool   $is_evergreen Evergreen/auto campaign.
	 * @return array{eyebrow:string,cta:string,host_label:string}
	 */
	function wi_reg_hero_labels_for_locale( $locale, $is_evergreen ) {
		$switched = false;
		if ( '' !== (string) $locale && function_exists( 'switch_to_locale' ) && get_locale() !== (string) $locale ) {
			$switched = switch_to_locale( (string) $locale );
		}
		$out = array(
			'eyebrow'    => $is_evergreen ? __( 'In this webinar', 'webinar-ignition' ) : __( 'In this live hour', 'webinar-ignition' ),
			'cta'        => __( 'Save my spot', 'webinar-ignition' ),
			// Slide-2 kicker: resolved in the participant locale too, so a de_DE page does not
			// show an English "Your host" (Tobias 2026-09-25). Uses the same context as the
			// participant pages (_x user_journey), where the .mo actually carries the translation.
			'host_label' => _x( 'Your host', 'user_journey', 'webinar-ignition' ),
		);
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_reg_hero_animation_markup_recursive' ) ) {
	/**
	 * Collect the serialized markup of the animation group that carries the required marker.
	 *
	 * @param array  $blocks  Parsed blocks.
	 * @param string $require Marker class an animation must carry ('' = any).
	 * @param string $found   Markup accumulator (by ref).
	 * @return void
	 */
	function wi_reg_hero_animation_markup_recursive( $blocks, $require, &$found ) {
		foreach ( (array) $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				if ( '' !== $require && false === strpos( ' ' . $cls . ' ', ' ' . $require . ' ' ) ) {
					continue;
				}
				$found = serialize_blocks( array( $b ) );
				return;
			}
			if ( '' === $found && ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_animation_markup_recursive( $b['innerBlocks'], $require, $found );
			}
		}
	}
}

if ( ! function_exists( 'wi_reg_hero_page_host_lines' ) ) {
	/**
	 * Read the host role / detail line back from an existing animation's markup.
	 *
	 * #HostPhoto (Tobias 2026-09-25): host_role has NO campaign field and host_line only falls
	 * back to lp_host_info / lp_offer_description. A photo-driven re-render
	 * (wi_sync_host_photo_into_registration_pages, wi_set_host_photo) rebuilds the animation from
	 * the campaign fields, so without this the host's own role/detail line silently vanished.
	 * This reads them from the page that is being re-rendered; an explicit override still wins.
	 *
	 * Scoped to THIS campaign's animation group (Prüfer FUND 2026-09-25): on a page shared by
	 * several campaigns a bare "first role on the page" would copy a neighbour's line into this
	 * animation. A single unmarked animation (seed / pre-marker build) still counts.
	 *
	 * @param string $content     Page content that may carry a wi-reg-hero animation.
	 * @param int    $campaign_id Campaign whose animation to read (0 = any/first).
	 * @return array{host_role:string,host_line:string}
	 */
	function wi_reg_hero_page_host_lines( $content, $campaign_id = 0 ) {
		$out     = array( 'host_role' => '', 'host_line' => '' );
		$content = (string) $content;
		if ( '' === $content ) {
			return $out;
		}
		$scope       = $content;
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id > 0
			&& function_exists( 'parse_blocks' )
			&& function_exists( 'serialize_blocks' )
			&& function_exists( 'wi_reg_hero_wrapper_class' )
			&& function_exists( 'wi_reg_hero_campaign_class' ) ) {
			$markup = '';
			wi_reg_hero_animation_markup_recursive( parse_blocks( $content ), wi_reg_hero_campaign_class( $campaign_id ), $markup );
			if ( '' === $markup
				&& false === strpos( $content, 'wi-reg-hero-c' )
				&& function_exists( 'wi_reg_hero_count_animations' )
				&& 1 === wi_reg_hero_count_animations( $content ) ) {
				wi_reg_hero_animation_markup_recursive( parse_blocks( $content ), '', $markup );
			}
			if ( '' === $markup ) {
				return $out; // a neighbour's animation is not ours to read
			}
			$scope = $markup;
		}
		$map = array(
			'host_role' => 'wi-rh-host__role',
			'host_line' => 'wi-rh-host__line',
		);
		foreach ( $map as $key => $class ) {
			$pattern = '/<p[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>(.*?)<\/p>/is';
			if ( preg_match( $pattern, $scope, $m ) ) {
				$val = trim( wp_strip_all_tags( html_entity_decode( (string) $m[1], ENT_QUOTES, 'UTF-8' ) ) );
				if ( '' !== $val ) {
					$out[ $key ] = $val;
				}
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_reg_hero_args_from_campaign' ) ) {
	/**
	 * Build animation args from a campaign and its existing registration page.
	 *
	 * The AI builder derives these from the fresh generation copy; an existing campaign has
	 * no such copy stored, so this reads the campaign's own fields (host, host info, offer,
	 * button) and the page's list/paragraph lines, then applies explicit overrides on top.
	 *
	 * @param int    $campaign_id  Campaign id.
	 * @param string $page_content Primary page post_content (for benefit lines).
	 * @param array  $overrides    Explicit values from the caller (win over derivation).
	 * @return array
	 */
	function wi_reg_hero_args_from_campaign( $campaign_id, $page_content = '', $overrides = array() ) {
		$args = array(
			'headline'     => '',
			'subheadline'  => '',
			'benefits'     => array(),
			'host_name'    => '',
			'host_role'    => '',
			'host_line'    => '',
			'host_photo'   => '',
			'stats'        => array(),
			'cta_headline' => '',
			'cta_sub'      => '',
			'cta_label'    => '',
			'host_label'   => '',
			'recap'        => array(),
		);

		$data = null;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		}
		if ( is_object( $data ) ) {
			$wi_is_eg = ( 'AUTO' === strtoupper( (string) ( isset( $data->webinar_date ) ? $data->webinar_date : '' ) ) );
			// Slide-1 kicker + neutral button: translated in the PARTICIPANT locale (not the
			// admin locale), because the label is frozen into the page right here.
			$wi_locale = '';
			if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_locale' ) ) {
				$wi_locale = (string) WebinarignitionManager::webinarignition_get_webinar_locale( $data );
			}
			$wi_labels       = wi_reg_hero_labels_for_locale( $wi_locale, $wi_is_eg );
			$args['eyebrow'] = $wi_labels['eyebrow'];
			// Slide-2 kicker in the participant locale (default only; an override wins below).
			$args['host_label'] = $wi_labels['host_label'];
			$wi_neutral_cta  = $wi_labels['cta'];
			$host = trim( (string) ( isset( $data->webinar_host ) ? $data->webinar_host : '' ) );
			// A test/placeholder host ("Test Host 1789…") must never stand in the animation.
			if ( '' !== $host && ! preg_match( '/^\s*(test\s*host|host)\b/i', $host ) && ! preg_match( '/\d{6,}/', $host ) ) {
				$args['host_name'] = $host;
			}
			$info = trim( (string) ( isset( $data->lp_host_info ) ? $data->lp_host_info : '' ) );
			if ( '' !== $info ) {
				$args['host_line'] = wi_reg_hero_shorten( $info, 12 );
			}
			if ( '' === $args['host_line'] ) {
				$offer = trim( (string) ( isset( $data->lp_offer_description ) ? $data->lp_offer_description : '' ) );
				if ( '' !== $offer ) {
					$args['host_line'] = wi_reg_hero_shorten( $offer, 12 );
				}
			}
			// Host portrait chain (Tobias 2026-09-25): the animation uses the SAME source as the
			// live room and the registration host block — own photo → VERIFIED Gravatar of the
			// assigned WP host user (webinar_host_wp_user_id) → Gravatar of the host notification
			// mail → nothing (monogram). Never a stock/foreign face. Only a verified Gravatar is
			// used, so a default=404 URL never bakes a broken image into the saved markup; the
			// verdict is primed first (one HEAD request, admin action). A larger size keeps the
			// portrait sharp in the slide.
			if ( function_exists( 'webinarignition_prime_host_gravatar_verdict' ) ) {
				webinarignition_prime_host_gravatar_verdict( $data );
			}
			$photo = function_exists( 'webinarignition_get_host_image_url' )
				? (string) webinarignition_get_host_image_url( $data, true, 256 )
				: trim( (string) ( isset( $data->lp_host_image ) ? $data->lp_host_image : '' ) );
			if ( '' !== $photo ) {
				$args['host_photo'] = $photo;
			}
			// The animation's button mirrors the REAL form button (see optin-form.php: a paid
			// button uses stripe_paid_btn_copy for "stripe", otherwise paypal_paid_btn_copy;
			// a "custom" button is raw code with no label). Free webinars use lp_optin_btn.
			// Empty stays empty so the pattern's neutral fallback applies — never "free".
			$wi_is_paid = ( 'paid' === (string) ( isset( $data->paid_status ) ? $data->paid_status : '' ) );
			$btn        = '';
			if ( $wi_is_paid ) {
				$wi_paid_type = (string) ( isset( $data->paid_button_type ) ? $data->paid_button_type : '' );
				if ( 'custom' !== $wi_paid_type ) {
					$wi_paid_src = ( 'stripe' === $wi_paid_type ) ? 'stripe_paid_btn_copy' : 'paypal_paid_btn_copy';
					$btn         = trim( (string) ( isset( $data->$wi_paid_src ) ? $data->$wi_paid_src : '' ) );
				}
			} else {
				$btn = trim( (string) ( isset( $data->lp_optin_btn ) ? $data->lp_optin_btn : '' ) );
			}
			if ( '' !== $btn && ! in_array( $btn, array( 'other', 'color' ), true ) ) {
				$args['cta_label'] = $btn;
			} elseif ( '' === trim( (string) $args['cta_label'] ) ) {
				// No real form button to mirror → a neutral label (never "free"), already
				// resolved in the participant locale above.
				$args['cta_label'] = $wi_neutral_cta;
			}
		}

		if ( '' !== (string) $page_content ) {
			// Strip a pre-existing animation first, so its own eyebrow lines are never read
			// back as benefits on a re-run.
			$benefits = wi_reg_hero_page_benefits( wi_reg_hero_strip_animation( $page_content ) );
			if ( ! empty( $benefits ) ) {
				$args['benefits'] = $benefits;
				$args['recap']    = $benefits;
			}
			// #HostPhoto (Tobias 2026-09-25): keep the host's own role/detail line when nothing
			// else resolved them (see wi_reg_hero_page_host_lines). Runs BEFORE the override
			// loop, so a caller that names a line still wins; a photo re-render that names none
			// no longer drops the host's wording.
			if ( function_exists( 'wi_reg_hero_page_host_lines' ) ) {
				$wi_kept_lines = wi_reg_hero_page_host_lines( $page_content, $campaign_id );
				if ( '' === trim( (string) $args['host_role'] ) && '' !== $wi_kept_lines['host_role'] ) {
					$args['host_role'] = $wi_kept_lines['host_role'];
				}
				if ( '' === trim( (string) $args['host_line'] ) && '' !== $wi_kept_lines['host_line'] ) {
					$args['host_line'] = $wi_kept_lines['host_line'];
				}
			}
		}

		$overrides = is_array( $overrides ) ? $overrides : array();
		foreach ( array( 'headline', 'subheadline', 'host_name', 'host_role', 'host_line', 'host_photo', 'cta_headline', 'cta_sub', 'cta_label', 'eyebrow', 'host_label' ) as $k ) {
			if ( isset( $overrides[ $k ] ) && is_scalar( $overrides[ $k ] ) && '' !== trim( (string) $overrides[ $k ] ) ) {
				$args[ $k ] = trim( (string) $overrides[ $k ] );
			}
		}
		if ( isset( $overrides['benefits'] ) && is_array( $overrides['benefits'] ) ) {
			$b = array();
			foreach ( $overrides['benefits'] as $x ) {
				$x = trim( wp_strip_all_tags( (string) $x ) );
				if ( '' !== $x ) {
					$b[] = $x;
				}
				if ( count( $b ) >= 3 ) {
					break;
				}
			}
			if ( ! empty( $b ) ) {
				$args['benefits'] = $b;
			}
		}
		if ( isset( $overrides['stats'] ) && is_array( $overrides['stats'] ) ) {
			$args['stats'] = $overrides['stats'];
		}
		if ( isset( $overrides['recap'] ) && is_array( $overrides['recap'] ) ) {
			$args['recap'] = $overrides['recap'];
		}

		return $args;
	}
}

if ( ! function_exists( 'wi_reg_hero_content_targets_campaign' ) ) {
	/**
	 * Does this page content carry a reg_video_area shortcode for this campaign?
	 *
	 * @param string $content           Page post_content.
	 * @param int    $campaign_id       Campaign id.
	 * @param bool   $allow_placeholder Also count a page whose reg_video_area uses
	 *                                  id="[WEBINAR_ID]" (only when the caller has already
	 *                                  resolved the page to THIS campaign).
	 * @return bool
	 */
	function wi_reg_hero_content_targets_campaign( $content, $campaign_id, $allow_placeholder = false ) {
		$campaign_id = (int) $campaign_id;
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( (string) $content ); // #Builder-Escape.
		}
		if ( $campaign_id < 1 || ! preg_match_all( '/\[wi_webinar_block\b([^\]]*)\]/i', (string) $content, $m, PREG_SET_ORDER ) ) {
			return false;
		}
		foreach ( $m as $tag ) {
			$raw = (string) $tag[1];
			if ( false === stripos( $raw, 'reg_video_area' ) ) {
				continue;
			}
			// Numeric id: unambiguous — always this campaign's.
			if ( preg_match( '/\bid\s*=\s*\\\\?["\']?(\d+)/i', $raw, $idm ) && (int) $idm[1] === $campaign_id ) {
				return true;
			}
			// The [WEBINAR_ID] placeholder belongs to whichever campaign renders the page, so it
			// only counts when the caller has resolved the page to this campaign already —
			// otherwise one switch could touch another campaign's page.
			if ( $allow_placeholder && preg_match( '/\bid\s*=\s*\\\\?["\']?\[WEBINAR_ID\]/i', $raw ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_has_foreign_video_area' ) ) {
	/**
	 * Does the page carry a reg_video_area for a DIFFERENT campaign (numeric id)?
	 *
	 * A shared page must never be migrated/replaced on a guess; this is the guard. A page
	 * with more than one reg_video_area is shared by definition and never migrated, and a
	 * [WEBINAR_ID] area counts as foreign unless the page resolves to this campaign.
	 *
	 * @param string $content           Page post_content.
	 * @param int    $campaign_id       Our campaign id.
	 * @param bool   $allow_placeholder The page resolved to this campaign (see page_resolves_to).
	 * @return bool
	 */
	function wi_reg_hero_has_foreign_video_area( $content, $campaign_id, $allow_placeholder = false ) {
		$campaign_id = (int) $campaign_id;
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( (string) $content ); // #Builder-Escape.
		}
		if ( ! preg_match_all( '/\[wi_webinar_block\b([^\]]*)\]/i', (string) $content, $m, PREG_SET_ORDER ) ) {
			return false;
		}
		$areas = array();
		foreach ( $m as $tag ) {
			$raw = (string) $tag[1];
			if ( false !== stripos( $raw, 'reg_video_area' ) ) {
				$areas[] = $raw;
			}
		}
		// More than one video area = a shared page; never migrate an animation on a guess.
		if ( count( $areas ) > 1 ) {
			return true;
		}
		foreach ( $areas as $raw ) {
			if ( preg_match( '/\bid\s*=\s*\\\\?["\']?(\d+)/i', $raw, $idm ) && (int) $idm[1] !== $campaign_id ) {
				return true;
			}
			if ( preg_match( '/\bid\s*=\s*\\\\?["\']?\[WEBINAR_ID\]/i', $raw ) && ! $allow_placeholder ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_page_resolves_to' ) ) {
	/**
	 * Does this page resolve to this campaign? Used to allow the [WEBINAR_ID] placeholder.
	 *
	 * @param int $page_id     Page id.
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_reg_hero_page_resolves_to( $page_id, $campaign_id ) {
		$ctx = wi_reg_hero_page_campaign( $page_id );
		if ( is_object( $ctx['data'] ) && isset( $ctx['data']->id ) ) {
			return ( (int) $ctx['data']->id === (int) $campaign_id );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_animation_target_pages' ) ) {
	/**
	 * Every page that should receive the animation for this campaign.
	 *
	 * The campaign's linked registration pages plus every page that really renders this
	 * campaign's reg_video_area shortcode (an unlinked page like the FEA page the host is on
	 * still counts — the builder never had a "linked" list for those).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int[] Page ids (unique, existing).
	 */
	function wi_reg_hero_animation_target_pages( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$ids = array();
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $data ) ) {
				if ( ! empty( $data->custom_registration_page ) && is_array( $data->custom_registration_page ) ) {
					foreach ( $data->custom_registration_page as $pid ) {
						$ids[] = (int) $pid;
					}
				}
				if ( ! empty( $data->default_registration_page ) ) {
					$ids[] = (int) $data->default_registration_page;
				}
			}
		}

		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','draft','private') AND post_content LIKE %s",
				'%' . $wpdb->esc_like( 'reg_video_area' ) . '%'
			)
		);
		foreach ( (array) $rows as $pid ) {
			$content = (string) get_post_field( 'post_content', $pid );
			if ( wi_reg_hero_content_targets_campaign( $content, $campaign_id ) ) {
				$ids[] = (int) $pid;
			} elseif ( wi_reg_hero_content_targets_campaign( $content, $campaign_id, true )
				&& wi_reg_hero_page_resolves_to( $pid, $campaign_id ) ) {
				// A [WEBINAR_ID] page only when it really resolves to this campaign.
				$ids[] = (int) $pid;
			}
		}

		$out = array();
		foreach ( array_values( array_unique( array_filter( $ids ) ) ) as $pid ) {
			if ( get_post( $pid ) ) {
				$out[] = (int) $pid;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_reg_hero_page_titled' ) ) {
	/**
	 * One target page as "id – title" (Tobias 2026-09-27).
	 *
	 * A host reading "the animation is on 2 pages" cannot tell WHICH pages that are. Every
	 * message about the animation therefore names them by id and title. A page without a
	 * title falls back to a readable placeholder instead of an empty gap.
	 *
	 * @param int $page_id Page id.
	 * @return string e.g. "123 – Registration"
	 */
	function wi_reg_hero_page_titled( $page_id ) {
		$page_id = absint( $page_id );
		$title   = ( $page_id > 0 ) ? trim( (string) get_the_title( $page_id ) ) : '';
		if ( '' === $title ) {
			$title = '(no title)';
		}
		return $page_id . ' – ' . $title;
	}
}

if ( ! function_exists( 'wi_reg_hero_scope_needs_confirm' ) ) {
	/**
	 * May EXPLICIT copy be written to every target page without the host naming a scope?
	 * (Tobias 2026-09-27)
	 *
	 * A webinar can render on several pages (linked registration pages plus every page that
	 * carries this campaign's reg_video_area). Explicit copy without any page named used to
	 * land on ALL of them at once — silently. That is the one case this refuses: several
	 * target pages, explicit copy, no page_id and no explicit apply_to_all. The caller then
	 * names the pages and asks; nothing is written. A single target page needs no question,
	 * and a blank re-run (no explicit copy) keeps its no-clobber behaviour unchanged.
	 *
	 * @param int[] $pages        Target page ids.
	 * @param bool  $explicit     Does the call carry explicit copy (benefits/headline/…)?
	 * @param int   $page_id      A named page, 0 = none.
	 * @param bool  $apply_to_all Did the caller explicitly confirm "all pages"?
	 * @return string '' when the run may proceed, else the host-readable refusal text.
	 */
	function wi_reg_hero_scope_needs_confirm( $pages, $explicit, $page_id = 0, $apply_to_all = false ) {
		if ( ! $explicit || (int) $page_id > 0 || $apply_to_all ) {
			return '';
		}
		$ids = array();
		foreach ( (array) $pages as $pid ) {
			$pid = absint( $pid );
			if ( $pid > 0 && ! in_array( $pid, $ids, true ) ) {
				$ids[] = $pid;
			}
		}
		if ( count( $ids ) < 2 ) {
			return '';
		}
		$lines = array();
		foreach ( $ids as $pid ) {
			$lines[] = wi_reg_hero_page_titled( $pid );
		}
		return sprintf(
			'This webinar renders on %d pages. The texts you gave would have replaced the animation on ALL of them at once, so nothing was written. Which page do you mean? Name one page_id, or confirm "all pages" with apply_to_all:true. Pages: %s',
			count( $lines ),
			implode( ' | ', $lines )
		);
	}
}

if ( ! function_exists( 'wi_reg_hero_blank_video_override' ) ) {
	/**
	 * Blank custom_video_url on THIS campaign's reg_video_area shortcode(s) only.
	 *
	 * That shortcode override outranks the campaign type, so while it is set the animation
	 * stays hidden. The campaign-level lp_cta_video_url is NOT touched, so switching the CTA
	 * type back to "video" restores the host's own video. Other campaigns that share the page
	 * keep their own video override untouched.
	 *
	 * @param string $content     Page post_content.
	 * @param int    $campaign_id Campaign id whose override to blank.
	 * @return string
	 */
	function wi_reg_hero_blank_video_override( $content, $campaign_id, $allow_placeholder = false ) {
		$campaign_id = (int) $campaign_id;
		return (string) preg_replace_callback(
			'/\[wi_webinar_block\b[^\]]*\bblock=\\\\?["\']?reg_video_area\\\\?["\']?[^\]]*\]/i',
			function ( $m ) use ( $campaign_id, $allow_placeholder ) {
				$tag = (string) $m[0];
				// Blank only THIS campaign's override. Numeric id must match; the [WEBINAR_ID]
				// placeholder only counts when the caller resolved the page to this campaign.
				$is_this = ( preg_match( '/\bid\s*=\s*\\\\?["\']?(\d+)/i', $tag, $idm ) && (int) $idm[1] === $campaign_id );
				if ( ! $is_this && $allow_placeholder
					&& preg_match( '/\bid\s*=\s*\\\\?["\']?\[WEBINAR_ID\]/i', $tag )
					&& ! preg_match( '/\bid\s*=\s*\\\\?["\']?(\d+)/i', $tag ) ) {
					$is_this = true;
				}
				if ( ! $is_this ) {
					return $tag;
				}
				// Tolerate quoted and unquoted custom_video_url, matching the rest of the parser.
				if ( preg_match( '/\bcustom_video_url=\\\\?["\']?[^"\'\]\s]*\\\\?["\']?/i', $tag ) ) {
					return preg_replace( '/\bcustom_video_url=\\\\?["\']?[^"\'\]\s]*\\\\?["\']?/i', 'custom_video_url=""', $tag, 1 );
				}
				return $tag;
			},
			(string) $content
		);
	}
}

if ( ! function_exists( 'wi_reg_hero_hash_meta_key' ) ) {
	/** Post meta on the page that remembers THIS campaign's last placed animation markup. */
	function wi_reg_hero_hash_meta_key( $campaign_id ) {
		return '_wi_reg_hero_hash_' . absint( $campaign_id );
	}
}

if ( ! function_exists( 'wi_reg_hero_content_animation_hash' ) ) {
	/**
	 * md5 of one animation group's block markup on the page ('' when none found).
	 *
	 * With $campaign_id > 0 only THIS campaign's marker animation counts; with 0 the
	 * first animation found (seed / pre-marker build) is taken.
	 *
	 * @param string $content     Page post_content.
	 * @param int    $campaign_id Campaign id (0 = any).
	 * @return string
	 */
	function wi_reg_hero_content_animation_hash( $content, $campaign_id = 0 ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return '';
		}
		$require = ( (int) $campaign_id > 0 ) ? wi_reg_hero_campaign_class( (int) $campaign_id ) : '';
		$found   = '';
		wi_reg_hero_animation_hash_recursive( parse_blocks( (string) $content ), $require, $found );
		return $found;
	}
}

if ( ! function_exists( 'wi_reg_hero_animation_hash_recursive' ) ) {
	/**
	 * @param array  $blocks  Blocks.
	 * @param string $require Marker class an animation must carry ('' = any).
	 * @param string $found   Hash accumulator (by ref).
	 * @return void
	 */
	function wi_reg_hero_animation_hash_recursive( $blocks, $require, &$found ) {
		foreach ( (array) $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$cls  = ( isset( $b['attrs']['className'] ) && is_string( $b['attrs']['className'] ) ) ? $b['attrs']['className'] : '';
			if ( 'core/group' === $name && false !== strpos( ' ' . $cls . ' ', ' ' . wi_reg_hero_wrapper_class() . ' ' ) ) {
				if ( '' !== $require && false === strpos( ' ' . $cls . ' ', ' ' . $require . ' ' ) ) {
					continue;
				}
				$found = md5( serialize_blocks( array( $b ) ) );
				return;
			}
			if ( '' === $found && ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_reg_hero_animation_hash_recursive( $b['innerBlocks'], $require, $found );
			}
		}
	}
}

if ( ! function_exists( 'wi_reg_hero_may_replace_animation' ) ) {
	/**
	 * No-clobber guard (Tobias 2026-09-25): may a re-run replace the animation on this page?
	 *
	 * Decided by comparing the animation markup on the page with the markup THIS campaign
	 * last placed (post meta). Equal or unknown (= seed / pre-feature build) -> replace;
	 * different -> the host changed a line (wi_reg_page_edit) and it must be kept.
	 *
	 * @param int    $page_id     Page id.
	 * @param string $content     Current page post_content.
	 * @param int    $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_reg_hero_may_replace_animation( $page_id, $content, $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return true;
		}
		$existing = wi_reg_hero_content_animation_hash( $content, $campaign_id );
		if ( '' === $existing
			&& false === strpos( $content, 'wi-reg-hero-c' )
			&& 1 === wi_reg_hero_count_animations( $content ) ) {
			// A single UNMARKED animation is a seed or a pre-marker build; a marked foreign
			// animation is never read as ours (same precondition as wi_reg_hero_ensure_block).
			$existing = wi_reg_hero_content_animation_hash( $content, 0 );
		}
		if ( '' === $existing ) {
			return true; // nothing to protect
		}
		$stored = get_post_meta( (int) $page_id, wi_reg_hero_hash_meta_key( $campaign_id ), true );
		$stored = is_string( $stored ) ? $stored : '';
		if ( '' === $stored ) {
			return true; // no proof of a host edit — migrate the seed once
		}
		return hash_equals( $stored, $existing );
	}
}

if ( ! function_exists( 'wi_reg_hero_swap_host_portrait' ) ) {
	/**
	 * Swap ONLY the host portrait inside this campaign's animation — every line stays as it is
	 * (#Hostfoto, Tobias 2026-09-27).
	 *
	 * A new host photo must never throw away wording the host changed by hand
	 * (wi_reg_hero_may_replace_animation). Instead of re-rendering the whole animation this
	 * finds THIS campaign's animation (marker class wi-reg-hero-c<id>), then its portrait
	 * core/image block (class wi-rh-host__photo), and swaps the picture in it: the <img src>,
	 * the block's url attribute and — when the URL can be resolved to a media item — its id.
	 * Everything outside that ONE block stays byte-identical: the page is rebuilt by replacing
	 * exactly the block's markup, never by re-serializing it.
	 *
	 * Nothing found, or the block already carries $new_src -> the content comes back EXACTLY as
	 * it went in. The stored hash (_wi_reg_hero_hash_*) is deliberately NOT re-baselined here:
	 * the page stays the host's own, so a later plain re-run can still not clobber his wording.
	 *
	 * @param string $content           Page post_content.
	 * @param string $new_src           The portrait URL as it must stand in the markup (escaped
	 *                                  the same way the renderer escapes it — see wi_reg_hero_img_src()).
	 * @param int    $campaign_id       Campaign id whose animation to look in (0 = the first one).
	 * @param bool   $allow_placeholder The page resolved to this campaign, so a reg_video_area
	 *                                  using id="[WEBINAR_ID]" counts as ours (same flag as
	 *                                  wi_reg_hero_content_targets_campaign()).
	 * @param array  $old_srcs          Optional allowed current sources: when non-empty, the
	 *                                  portrait is only swapped if it currently carries one of
	 *                                  these (never a picture the host chose himself). Empty =
	 *                                  swap whatever stands in the portrait slot (default).
	 * @return string
	 */
	function wi_reg_hero_swap_host_portrait( $content, $new_src, $campaign_id = 0, $allow_placeholder = false, $old_srcs = array() ) {
		$content = (string) $content;
		$new_src = trim( (string) $new_src );
		if ( '' === $content || '' === $new_src ) {
			return $content;
		}
		$span = wi_reg_hero_animation_span( $content, (int) $campaign_id, (bool) $allow_placeholder );
		if ( false === $span ) {
			return $content;
		}
		$segment = substr( $content, $span[0], $span[1] - $span[0] );
		$changed = false;
		$swapped = wi_reg_hero_swap_portrait_in_segment( $segment, $new_src, $changed, $old_srcs );
		if ( ! $changed || $swapped === $segment ) {
			return $content;
		}
		return substr_replace( $content, $swapped, $span[0], $span[1] - $span[0] );
	}
}

if ( ! function_exists( 'wi_reg_hero_animation_span' ) ) {
	/**
	 * Byte span (start inclusive, end exclusive) of one animation group in the RAW content.
	 *
	 * Found on the raw string, never through parse/serialize: that is what lets the portrait
	 * swap touch exactly one block and leave every other byte of the page as it was.
	 *
	 * @param string $content     Page post_content.
	 * @param int    $campaign_id Marker class the group must carry (0 = the first animation).
	 * @param bool   $allow_placeholder The page resolved to this campaign (see the marker-less
	 *                            fallback below and wi_reg_hero_content_targets_campaign()).
	 * @return array{0:int,1:int}|false
	 */
	function wi_reg_hero_animation_span( $content, $campaign_id = 0, $allow_placeholder = false ) {
		$content     = (string) $content;
		$campaign_id = (int) $campaign_id;
		$marker      = ( $campaign_id > 0 ) ? wi_reg_hero_campaign_class( $campaign_id ) : '';
		$wrapper     = wi_reg_hero_wrapper_class();
		$open        = '<!-- wp:group';
		$pos         = 0;
		$unmarked    = false; // span of a marker-less animation, remembered for the fallback below
		while ( false !== ( $at = strpos( $content, $open, $pos ) ) ) {
			$pos = $at + strlen( $open );
			$end = strpos( $content, '-->', $pos );
			if ( false === $end ) {
				return false;
			}
			$json  = trim( substr( $content, $pos, $end - $pos ) );
			$attrs = ( '' !== $json ) ? json_decode( $json, true ) : array();
			if ( ! is_array( $attrs ) ) {
				continue;
			}
			$cls = ( isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) ? $attrs['className'] : '';
			// The same class test the rest of the file uses (trailing space keeps the legacy
			// class `wi-reg-hero-title` out).
			if ( false === strpos( ' ' . $cls . ' ', ' ' . $wrapper . ' ' ) ) {
				continue;
			}
			if ( '' === $marker ) {
				return wi_reg_hero_group_span( $content, $at ); // 0 = the first animation
			}
			if ( false !== strpos( ' ' . $cls . ' ', ' ' . $marker . ' ' ) ) {
				return wi_reg_hero_group_span( $content, $at );
			}
			// A neighbour campaign's animation is never touched — but a SINGLE marker-less
			// animation may be an old/fresh build of THIS campaign (see the fallback below).
			if ( false === $unmarked ) {
				$unmarked = wi_reg_hero_group_span( $content, $at );
			}
		}
		// No animation carries our marker. One marker-less animation counts as ours when the
		// content really resolves to this campaign — the SAME precondition the seed migration in
		// wi_reg_hero_ensure_block() (~502-515) and wi_reg_hero_may_replace_animation() (~1735)
		// use: exactly one animation, no campaign marker anywhere, this campaign's video area and
		// no foreign one. A marked neighbour animation or a shared page is never guessed.
		if ( false !== $unmarked
			&& false === strpos( $content, 'wi-reg-hero-c' )
			&& 1 === wi_reg_hero_count_animations( $content )
			&& wi_reg_hero_content_targets_campaign( $content, $campaign_id, (bool) $allow_placeholder )
			&& ! wi_reg_hero_has_foreign_video_area( $content, $campaign_id, (bool) $allow_placeholder ) ) {
			return $unmarked;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_group_span' ) ) {
	/**
	 * Matching end of one group block, counted on the raw string (start inclusive, end exclusive).
	 *
	 * @param string $content Page post_content.
	 * @param int    $open_at Offset of the group's own '<!-- wp:group'.
	 * @return array{0:int,1:int}|false
	 */
	function wi_reg_hero_group_span( $content, $open_at ) {
		$open  = '<!-- wp:group';
		$close = '<!-- /wp:group -->';
		$depth = 1; // the opening comment itself
		$pos   = (int) $open_at + strlen( $open );
		$len   = strlen( (string) $content );
		while ( $pos < $len ) {
			$next_open  = strpos( $content, $open, $pos );
			$next_close = strpos( $content, $close, $pos );
			if ( false === $next_close ) {
				return false;
			}
			if ( false !== $next_open && $next_open < $next_close ) {
				$depth++;
				$pos = $next_open + strlen( $open );
				continue;
			}
			$depth--;
			$pos = $next_close + strlen( $close );
			if ( $depth < 1 ) {
				return array( (int) $open_at, $pos );
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_swap_portrait_in_segment' ) ) {
	/**
	 * Swap the host portrait inside one animation segment (raw markup).
	 *
	 * @param string $segment  Animation markup.
	 * @param string $new_src  New portrait URL (already escaped).
	 * @param bool   $changed  Set true when the image block really changed (by ref).
	 * @param array  $old_srcs Optional allowed current sources (see wi_reg_hero_swap_host_portrait).
	 * @return string
	 */
	function wi_reg_hero_swap_portrait_in_segment( $segment, $new_src, &$changed, $old_srcs = array() ) {
		$segment = (string) $segment;
		$open    = '<!-- wp:image';
		$close   = '<!-- /wp:image -->';
		$pos     = 0;
		while ( false !== ( $at = strpos( $segment, $open, $pos ) ) ) {
			$pos = $at + strlen( $open );
			$end = strpos( $segment, '-->', $pos );
			if ( false === $end ) {
				return $segment;
			}
			$json  = trim( substr( $segment, $pos, $end - $pos ) );
			$attrs = ( '' !== $json ) ? json_decode( $json, true ) : array();
			$cls   = ( is_array( $attrs ) && isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) ? $attrs['className'] : '';
			if ( false === strpos( ' ' . $cls . ' ', ' wi-rh-host__photo ' ) ) {
				continue; // not the portrait (e.g. a host's own picture elsewhere in the slide)
			}
			$block_end = strpos( $segment, $close, $end );
			if ( false === $block_end ) {
				return $segment;
			}
			$block_end += strlen( $close );
			$block      = substr( $segment, $at, $block_end - $at );
			$new_block  = wi_reg_hero_swap_portrait_block( $block, $new_src, $changed, $old_srcs );
			if ( ! $changed || $new_block === $block ) {
				return $segment; // one portrait per animation; nothing to write
			}
			return substr_replace( $segment, $new_block, $at, $block_end - $at );
		}
		return $segment;
	}
}

if ( ! function_exists( 'wi_reg_hero_src_is_allowed' ) ) {
	/**
	 * Does a current image src match one of the allowed old sources?
	 *
	 * The saved markup escapes "&" to "&#038;" the WordPress way, while the remembered sources are
	 * raw. A strict comparison never matches such a Gravatar URL (`…?s=96&#038;d=404&#038;r=g` vs
	 * `…?s=96&d=404&r=g`), which is exactly why the plain registration portrait was left old.
	 * Both sides are therefore compared with "&#038;" decoded to "&" — the SAME normalisation the
	 * portrait block itself uses, so inner and outer paths agree.
	 *
	 * @param string   $current  Image src exactly as it stands in the markup (may be escaped).
	 * @param string[] $old_srcs Allowed old sources (raw or escaped).
	 * @return bool True when the current source is one of the allowed ones.
	 */
	function wi_reg_hero_src_is_allowed( $current, $old_srcs ) {
		$current = (string) $current;
		$cur_raw = str_replace( '&#038;', '&', $current );
		foreach ( (array) $old_srcs as $old ) {
			$old = (string) $old;
			if ( '' === $old ) {
				continue;
			}
			if ( $old === $current || $old === $cur_raw || str_replace( '&#038;', '&', $old ) === $cur_raw ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_reg_hero_swap_portrait_block' ) ) {
	/**
	 * One core/image block of the host portrait, pointed at a new picture.
	 *
	 * Only three things in this block may change: the <img src>, the "url" attribute and — when
	 * the URL resolves to a media item — the "id". alt, caption, classes and everything else stay
	 * untouched, and a block that already carries $new_src as its src is returned unchanged.
	 *
	 * @param string $block   Raw block markup (comment … figure … closing comment).
	 * @param string $new_src New portrait URL (already escaped, as it must stand in the markup).
	 * @param bool   $changed Set true when anything was really replaced (by ref).
	 * @param array  $old_srcs Optional allowed current sources: when non-empty the block is only
	 *                        swapped if its current src is one of them (never a picture the host
	 *                        chose himself). Empty = swap whatever stands there (default).
	 * @return string
	 */
	function wi_reg_hero_swap_portrait_block( $block, $new_src, &$changed, $old_srcs = array() ) {
		$original = (string) $block;
		$new      = $original;

		// The visible portrait. Without an <img> there is nothing to swap — leave the block alone.
		if ( ! preg_match( '/(<img\b[^>]*?\bsrc=)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $new, $img_m ) ) {
			return $original;
		}
		$current = ( '' !== (string) $img_m[2] ) ? (string) $img_m[2] : ( ( '' !== (string) $img_m[3] ) ? (string) $img_m[3] : (string) $img_m[4] );
		// Optional allow-list of current sources (Prüfer FUND 3, decode path): a source we do not
		// recognise as ours is never replaced — the host's own picture stays. The comparison is
		// escape-normalised (FUND 2) so a Gravatar source saved as "&#038;" still matches its raw
		// remembered URL.
		if ( ! empty( $old_srcs ) && ! wi_reg_hero_src_is_allowed( $current, $old_srcs ) ) {
			return $original;
		}
		if ( $current === (string) $new_src ) {
			return $original; // already the right picture: nothing to do, byte for byte
		}
		$replaced = preg_replace(
			'/(<img\b[^>]*?\bsrc=)(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i',
			'$1"' . wi_reg_hero_preg_replacement( $new_src ) . '"',
			$new,
			1
		);
		$new = is_string( $replaced ) ? $replaced : $new;

		// The block attributes live in the opening comment. They are edited IN PLACE (never
		// re-encoded) so attributes we do not touch keep their exact bytes.
		$cstart = strpos( $new, '<!-- wp:image' );
		$cend   = ( false !== $cstart ) ? strpos( $new, '-->', $cstart ) : false;
		if ( false !== $cstart && false !== $cend ) {
			$head = substr( $new, 0, $cstart + strlen( '<!-- wp:image' ) );
			$json = substr( $new, $cstart + strlen( '<!-- wp:image' ), $cend - ( $cstart + strlen( '<!-- wp:image' ) ) );
			$tail = substr( $new, $cend );
			$val  = wi_reg_hero_preg_replacement( wi_reg_hero_json_string_value( $new_src ) );

			if ( preg_match( '/"url"\s*:/', $json ) ) {
				$json = (string) preg_replace( '/("url"\s*:\s*)"(?:[^"\\\\]|\\\\.)*"/', '${1}"' . $val . '"', $json, 1 );
			} else {
				$json = (string) preg_replace( '/\{/', '{"url":"' . $val . '",', $json, 1 );
			}

			$new_id = wi_reg_hero_media_id_from_url( $new_src );
			if ( preg_match( '/"id"\s*:/', $json ) ) {
				// A stale id is worse than none: 0 means "no media item known".
				$json = (string) preg_replace( '/(^|,)(\s*"id"\s*:\s*)\d+/', '${1}${2}' . (int) $new_id, $json, 1 );
			} elseif ( $new_id > 0 ) {
				$json = (string) preg_replace( '/\{/', '{"id":' . (int) $new_id . ',', $json, 1 );
			}
			$new = $head . $json . $tail;
		}

		$changed = ( $new !== $original );
		return $changed ? $new : $original;
	}
}

if ( ! function_exists( 'wi_reg_hero_preg_replacement' ) ) {
	/**
	 * A literal string made safe for a preg_replace() replacement (backrefs/$ untouched).
	 *
	 * @param string $value Literal replacement.
	 * @return string
	 */
	function wi_reg_hero_preg_replacement( $value ) {
		return str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), (string) $value );
	}
}

if ( ! function_exists( 'wi_reg_hero_json_string_value' ) ) {
	/**
	 * A literal string made safe as a JSON string VALUE inside a block comment.
	 *
	 * @param string $value Literal value.
	 * @return string
	 */
	function wi_reg_hero_json_string_value( $value ) {
		return str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), (string) $value );
	}
}

if ( ! function_exists( 'wi_reg_hero_media_id_from_url' ) ) {
	/**
	 * The media attachment id behind an image URL, 0 when it cannot be told.
	 *
	 * The URL may already be escaped the WordPress way ("&#038;"), so it is decoded first —
	 * attachment_url_to_postid() compares the raw URL.
	 *
	 * @param string $url Image URL.
	 * @return int
	 */
	function wi_reg_hero_media_id_from_url( $url ) {
		$url = (string) $url;
		if ( '' === $url || ! function_exists( 'attachment_url_to_postid' ) ) {
			return 0;
		}
		$raw   = str_replace( '&#038;', '&', $url );
		$maybe = (int) attachment_url_to_postid( $raw );
		return ( $maybe > 0 ) ? $maybe : 0;
	}
}

if ( ! function_exists( 'wi_reg_hero_apply_animation_to_page' ) ) {
	/**
	 * Insert/replace the animation group on one page and (unless $keep_video_override) blank the
	 * shortcode video override.
	 *
	 * @param int   $page_id     Page id.
	 * @param array $args        Animation args.
	 * @param int   $campaign_id Campaign id (scopes the video-override blanking).
	 * @param bool  $force_replace The caller passed EXPLICIT copy. Since 2026-09-27 this alone
	 *                             NO LONGER overrides the host-edit guard (kept for callers
	 *                             that still pass it); the host-edit guard is what keeps a page
	 *                             the host changed by hand, and both writers accept that.
	 * @param bool  $overwrite_edited The caller EXPLICITLY asked to replace a page the host
	 *                             changed by hand (kernel arg overwrite_edited:true). Only this
	 *                             bypasses the no-clobber guard; without it such a page is left
	 *                             alone and reported back as skipped ("host_edited").
	 * @param bool  $keep_video_override Keep the page's own custom_video_url instead of blanking it
	 *                             (Tobias 2026-09-30). Used by the `video_and_animation` state: there
	 *                             the page's video IS the top half, so blanking it would delete the
	 *                             video the host asked to keep. Default false = historic behaviour.
	 * @return array{ok:bool,changed:bool,placed:bool,reason?:string,skipped?:string}
	 */
	function wi_reg_hero_apply_animation_to_page( $page_id, $args, $campaign_id = 0, $force_replace = false, $overwrite_edited = false, $keep_video_override = false ) {
		$page = get_post( $page_id );
		if ( ! $page ) {
			return array( 'ok' => false, 'changed' => false, 'placed' => false, 'reason' => 'page_missing' );
		}
		$content = (string) $page->post_content;
		// A [WEBINAR_ID] page may only be treated as ours when it really resolves to this
		// campaign (otherwise the numeric-only rule stays in force).
		$allow_placeholder = ( (int) $campaign_id > 0 ) && wi_reg_hero_page_resolves_to( $page_id, $campaign_id );
		if ( $campaign_id > 0 ) {
			// Stamp the campaign marker so a re-run recognises its own animation.
			$args['campaign_id'] = (int) $campaign_id;
		}
		$replace = true;
		// No-clobber guard (Tobias 2026-09-25, sharpened 2026-09-27): the guard compares the
		// animation on the page with what THIS campaign last placed. Equal or unknown -> ours,
		// replace freely. Different -> the host changed a line by hand; that page is only
		// replaced when the caller explicitly asked for it (overwrite_edited:true). Explicit
		// copy alone is NOT that consent any more — it used to force every target page.
		$host_edited = false;
		if ( (int) $campaign_id > 0 && ! $overwrite_edited ) {
			$replace = wi_reg_hero_may_replace_animation( $page_id, $content, $campaign_id );
			$host_edited = ( ! $replace );
		}
		if ( $host_edited ) {
			// #Geltungsbereich (Tobias 2026-09-27, Prüfer FUND 1): a page the host changed by hand
			// is returned UNTOUCHED — byte for byte. That includes the video-override blanking
			// below: it used to run anyway (the campaign marker stands on the page), which wrote
			// the page and reported it as changed while the same run called it "skipped". A
			// skipped page is never written and never counts as changed; the animation stands
			// in the HOST's wording, which is what "placed" honestly means here.
			return array(
				'ok'      => true,
				'changed' => false,
				'placed'  => wi_reg_hero_content_has_animation( $content ),
				'skipped' => 'host_edited',
			);
		}
		$markup = wi_reg_hero_pattern_markup( $args );
		$new    = wi_reg_hero_ensure_block( $content, $markup, $campaign_id, $allow_placeholder, $replace );
		// Blank the shortcode video override ONLY when THIS campaign's animation really stands
		// on this page (its marker class is present) — otherwise the CTA area would go empty
		// (no video, no animation), which is exactly what left a blank top video on a page
		// shared by several campaigns. Never key on "some animation exists" (that could be a
		// neighbour campaign's) nor on the raw markerless string.
		//
		// NOT in the `video_and_animation` state ($keep_video_override): there the page's video is
		// the top half of the very state being built, so blanking it would delete the video. The
		// animation no longer needs the override gone — the self-hide is off for this type.
		$wi_marker = ( $campaign_id > 0 ) ? wi_reg_hero_campaign_class( $campaign_id ) : '';
		if ( ! $keep_video_override
			&& '' !== $wi_marker
			&& ( false !== strpos( (string) $new, $wi_marker . '"' ) || false !== strpos( (string) $new, $wi_marker . ' ' ) ) ) {
			$new = wi_reg_hero_blank_video_override( $new, $campaign_id, $allow_placeholder );
		}
		$changed = ( $new !== $content );
		if ( $changed ) {
			$res = wp_update_post( array( 'ID' => (int) $page_id, 'post_content' => $new ), true );
			if ( is_wp_error( $res ) ) {
				return array( 'ok' => false, 'changed' => false, 'placed' => false, 'reason' => $res->get_error_message() );
			}
		}
		// Read back the SAVED content: some filters may alter it, so "placed" must come from a
		// fresh read, never from the in-memory candidate (kernel standard).
		$fresh  = get_post( $page_id );
		$placed = $fresh ? wi_reg_hero_content_has_animation( (string) $fresh->post_content ) : false;
		// Remember what WE just placed, so a later re-run can tell a host edit (different
		// markup) from an untouched animation and never clobber the host's wording.
		// Only OUR placement re-baselines the memory. When the guard kept the host's own
		// version ($replace === false) the stored hash must stay exactly as it was —
		// otherwise the NEXT plain re-run would read "unchanged" and overwrite the edit
		// (Prüfer FUND 2026-09-25).
		if ( $placed && $replace && (int) $campaign_id > 0 ) {
			$placed_hash = wi_reg_hero_content_animation_hash( (string) $fresh->post_content, (int) $campaign_id );
			if ( '' === $placed_hash ) {
				$placed_hash = wi_reg_hero_content_animation_hash( (string) $fresh->post_content, 0 );
			}
			if ( '' !== $placed_hash ) {
				update_post_meta( (int) $page_id, wi_reg_hero_hash_meta_key( (int) $campaign_id ), $placed_hash );
			}
		}
		return array( 'ok' => true, 'changed' => $changed, 'placed' => $placed, 'skipped' => $host_edited ? 'host_edited' : '' );
	}
}

if ( ! function_exists( 'wi_reg_hero_stamp_campaign_marker' ) ) {
	/**
	 * Stamp THIS campaign's marker onto a single marker-less animation (Tobias 2026-09-27, Prüfer FUND 1).
	 *
	 * The builder writes the animation before the campaign exists, so it cannot carry the marker
	 * yet (wi_fill_reg_hero_animation). At the moment the markup meets its campaign (the builder's
	 * page write, the create/rebuild flows) the marker has to go on — otherwise a later host edit
	 * is undetectable and wi_reg_hero_swap_host_portrait() finds no portrait (both need the marker).
	 *
	 * Only ONE marker-less animation is stamped, and only when the page carries NO marker at all
	 * (a marked neighbour is never touched). Everything outside the wrapper's own class attribute
	 * stays byte-for-byte as it was — no re-serialization, no second block.
	 *
	 * @param string $content     Page post_content.
	 * @param int    $campaign_id Campaign id to stamp.
	 * @return string Content with the marker, or the content unchanged.
	 */
	function wi_reg_hero_stamp_campaign_marker( $content, $campaign_id ) {
		$content     = (string) $content;
		$campaign_id = absint( $campaign_id );
		if ( '' === $content || $campaign_id < 1 ) {
			return $content;
		}
		if ( false !== strpos( $content, 'wi-reg-hero-c' ) ) {
			return $content; // a marker is already there — ours or a neighbour's; never guess
		}
		if ( ! function_exists( 'wi_reg_hero_count_animations' ) || 1 !== wi_reg_hero_count_animations( $content ) ) {
			return $content;
		}
		$span = wi_reg_hero_animation_span( $content, 0 );
		if ( false === $span ) {
			return $content;
		}
		$segment = substr( $content, $span[0], $span[1] - $span[0] );
		$stamped = wi_reg_hero_stamp_marker_in_segment( $segment, wi_reg_hero_campaign_class( $campaign_id ) );
		if ( $stamped === $segment ) {
			return $content;
		}
		return substr_replace( $content, $stamped, $span[0], $span[1] - $span[0] );
	}
}

if ( ! function_exists( 'wi_reg_hero_stamp_marker_in_segment' ) ) {
	/**
	 * Add one class token to an animation group segment — in the block comment AND the rendered div.
	 *
	 * @param string $segment Animation group markup (raw).
	 * @param string $marker  Marker class, e.g. wi-reg-hero-c7.
	 * @return string
	 */
	function wi_reg_hero_stamp_marker_in_segment( $segment, $marker ) {
		$segment = (string) $segment;
		$marker  = trim( (string) $marker );
		if ( '' === $segment || '' === $marker ) {
			return $segment;
		}
		$open = strpos( $segment, '<!-- wp:group' );
		if ( false === $open ) {
			return $segment;
		}
		$head = substr( $segment, 0, $open + strlen( '<!-- wp:group' ) );
		$rest = substr( $segment, $open + strlen( '<!-- wp:group' ) );
		$end  = strpos( $rest, '-->' );
		if ( false === $end ) {
			return $segment;
		}
		$json = substr( $rest, 0, $end );
		if ( false === strpos( $json, '"className"' ) ) {
			return $segment;
		}
		$json_new = (string) preg_replace_callback(
			'/("className"\s*:\s*")((?:[^"\\\\]|\\\\.)*)(")/',
			static function ( $m ) use ( $marker ) {
				$cls = (string) $m[2];
				if ( false !== strpos( ' ' . $cls . ' ', ' ' . $marker . ' ' ) ) {
					return (string) $m[0];
				}
				return $m[1] . $cls . ' ' . $marker . $m[3];
			},
			$json,
			1
		);
		if ( $json_new === $json ) {
			return $segment;
		}
		$body = substr( $rest, $end );
		// The rendered div right after the comment carries the same class list.
		$body_new = (string) preg_replace_callback(
			'/<div\s+class="([^"]*)"/',
			static function ( $m ) use ( $marker ) {
				$cls = (string) $m[1];
				if ( false !== strpos( ' ' . $cls . ' ', ' ' . $marker . ' ' ) ) {
					return (string) $m[0];
				}
				return '<div class="' . $cls . ' ' . $marker . '"';
			},
			$body,
			1
		);
		return $head . $json_new . $body_new;
	}
}

if ( ! function_exists( 'wi_reg_hero_swap_portrait_blocks' ) ) {
	/**
	 * Swap the picture inside PORTRAIT core/image blocks only — never in a paragraph, never in a URL
	 * that merely stands in the visible text (Tobias 2026-09-27, Prüfer FUND 3).
	 *
	 * The saved registration markup bakes its portraits in (the animation's wi-rh-host__photo and
	 * the opt-in profile image). A blanket str_replace would also hit a neighbour campaign's
	 * portrait or a URL the host wrote in a paragraph. This walks the raw block markup and touches
	 * exactly the core/image blocks whose class matches one of $classes AND whose current src is
	 * listed in $old_srcs. Everything else is returned byte-identical.
	 *
	 * @param string   $content  Page post_content.
	 * @param string   $new_src  New portrait URL (already escaped as it must stand in the markup).
	 * @param string[] $classes  Portrait class names (e.g. wi-rh-host__photo, wi_reg_optin_profile_img).
	 * @param string[] $old_srcs Only a block currently carrying one of these sources is swapped.
	 * @param int      $limit    Max number of blocks to swap (0 = all matches).
	 * @return string
	 */
	function wi_reg_hero_swap_portrait_blocks( $content, $new_src, $classes = array(), $old_srcs = array(), $limit = 0 ) {
		$content = (string) $content;
		$new_src = trim( (string) $new_src );
		if ( '' === $content || '' === $new_src ) {
			return $content;
		}
		$wanted = array();
		foreach ( (array) $classes as $class ) {
			$class = trim( (string) $class );
			if ( '' !== $class ) {
				$wanted[] = $class;
			}
		}
		if ( empty( $wanted ) ) {
			return $content;
		}
		$olds = array();
		foreach ( (array) $old_srcs as $old ) {
			$old = trim( (string) $old );
			if ( '' !== $old ) {
				$olds[] = $old;
			}
		}
		$open = '<!-- wp:image';
		$close = '<!-- /wp:image -->';
		$out  = '';
		$pos  = 0;
		$done = 0;
		while ( false !== ( $at = strpos( $content, $open, $pos ) ) ) {
			$end = strpos( $content, '-->', $at + strlen( $open ) );
			if ( false === $end ) {
				break;
			}
			$block_end = strpos( $content, $close, $end );
			if ( false === $block_end ) {
				break;
			}
			$block_end += strlen( $close );
			$block = substr( $content, $at, $block_end - $at );
			$json  = trim( substr( $content, $at + strlen( $open ), $end - ( $at + strlen( $open ) ) ) );
			$attrs = ( '' !== $json ) ? json_decode( $json, true ) : array();
			$cls   = ( is_array( $attrs ) && isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) ? $attrs['className'] : '';
			$matches = false;
			foreach ( $wanted as $class ) {
				if ( false !== strpos( ' ' . $cls . ' ', ' ' . $class . ' ' ) ) {
					$matches = true;
					break;
				}
			}
			if ( $matches && ! empty( $olds ) ) {
				$matches = false;
				if ( preg_match( '/(<img\b[^>]*?\bsrc=)(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $block, $img_m ) ) {
					$current = ( '' !== (string) $img_m[2] ) ? (string) $img_m[2] : ( ( '' !== (string) $img_m[3] ) ? (string) $img_m[3] : (string) $img_m[4] );
					// FUND 2 (Prüfrunde 3): the markup stores "&#038;", the passed old sources are
					// raw — compare normalised, or a Gravatar source never matches and the plain
					// registration portrait is never swapped.
					$matches = wi_reg_hero_src_is_allowed( $current, $olds );
				}
			}
			if ( $matches && ( 0 === (int) $limit || $done < (int) $limit ) ) {
				$changed   = false;
				$new_block = wi_reg_hero_swap_portrait_block( $block, $new_src, $changed );
				if ( $changed && $new_block !== $block ) {
					$block = $new_block;
					$done++;
				}
			}
			$out .= substr( $content, $pos, $at - $pos ) . $block;
			$pos  = $block_end;
		}
		if ( 0 === $done ) {
			return $content;
		}
		return $out . substr( $content, $pos );
	}
}

if ( ! function_exists( 'wi_reg_hero_sync_host_photo_on_page' ) ) {
	/**
	 * Put a host photo onto ONE page — the one deciding place for every caller (Tobias 2026-09-27).
	 *
	 * Two things are touched, and nothing else:
	 *   - the ANIMATION portrait (class wi-rh-host__photo), scoped to THIS campaign's marker;
	 *   - the plain registration portrait core/image (class wi_reg_optin_profile_img), only when
	 *     the page really resolves to this campaign (a shared page is never guessed) and only
	 *     inside that block (never a URL that merely stands in a paragraph).
	 *
	 * The animation decision, in this order:
	 *   1. It already carries the (resolved) photo -> nothing, byte for byte.
	 *   2. It is OURS and provably untouched (marker + stored hash equal) -> full re-render, the
	 *      only case where wording may change.
	 *   3. Everything else (a page the host changed by hand, or a not-yet-marked legacy/fresh
	 *      animation) -> swap ONLY the portrait block: every line stays as the host wrote it.
	 *      A page with no portrait block is reported honestly ('no_portrait_block'), never
	 *      silently claimed as changed.
	 *
	 * A write that does not land (WP_Error or a read-back that differs) is reported as a reason —
	 * the caller must never claim a page changed that did not.
	 *
	 * @param int      $page_id     Page id.
	 * @param string   $new_src     Portrait URL as it must stand in the markup (wi_reg_hero_img_src()).
	 * @param string   $resolved    The raw resolved photo URL ('' = no photo; used for the carries-check).
	 * @param int      $campaign_id Campaign id.
	 * @param string[] $old_srcs    Portrait sources expected in the markup (the page's remembered
	 *                              `_wi_host_portrait_src`, plus the resolved one). They gate the
	 *                              PLAIN registration portrait only; the animation portrait is
	 *                              swapped deliberately un-gated (setting/clearing the photo is an
	 *                              explicit host wish and must reach the animation's own block).
	 * @return array{ok:bool,applied:bool,changed:bool,reason:string}
	 */
	function wi_reg_hero_sync_host_photo_on_page( $page_id, $new_src, $resolved = '', $campaign_id = 0, $old_srcs = array() ) {
		$page_id = absint( $page_id );
		$result  = array( 'ok' => false, 'applied' => false, 'changed' => false, 'reason' => '' );
		if ( $page_id < 1 || 'page' !== get_post_type( $page_id ) ) {
			$result['reason'] = 'page_missing';
			return $result;
		}
		$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
		if ( '' === $content ) {
			$result['ok']     = true;
			$result['reason'] = 'no_content';
			return $result;
		}
		$new_src     = trim( (string) $new_src );
		$resolved    = trim( (string) $resolved );
		$campaign_id = (int) $campaign_id;
		$allow_placeholder = ( $campaign_id > 0 ) && function_exists( 'wi_reg_hero_page_resolves_to' ) && wi_reg_hero_page_resolves_to( $page_id, $campaign_id );
		$olds = array();
		foreach ( (array) $old_srcs as $old ) {
			$old = trim( (string) $old );
			if ( '' !== $old ) {
				$olds[] = $old;
			}
		}
		if ( '' !== $resolved && ! in_array( $resolved, $olds, true ) ) {
			$olds[] = $resolved;
		}
		$has_animation = function_exists( 'wi_reg_hero_content_has_animation' ) && wi_reg_hero_content_has_animation( $content );
		$carries       = ( '' !== $new_src && false !== strpos( $content, $new_src ) )
			|| ( '' !== $resolved && false !== strpos( $content, $resolved ) );
		// #Formular-Portrait (Prüfer Prüfrunde 3, FUND 2): the "already" short-circuit looks at the
		// WHOLE page — once the ANIMATION carries the photo it returns before the plain
		// registration portrait (wi_reg_optin_profile_img) is ever reached. A stale Gravatar there
		// (now detectable through the escape-normalised gate) must NOT be left old. So only report
		// "already" when that portrait is fine too; otherwise the animation is already done and only
		// the plain portrait is swapped below.
		$plain_swap_pending = false;
		if ( '' !== $new_src && $allow_placeholder && ! empty( $olds ) && function_exists( 'wi_reg_hero_swap_portrait_blocks' ) ) {
			$plain_probe        = wi_reg_hero_swap_portrait_blocks( $content, $new_src, array( 'wi_reg_optin_profile_img' ), $olds, 1 );
			$plain_swap_pending = ( $plain_probe !== $content );
		}
		if ( $has_animation && $carries && ! $plain_swap_pending ) {
			$result['ok']      = true;
			$result['applied'] = true;
			$result['reason']  = 'already';
			return $result;
		}
		if ( '' === $new_src ) {
			$result['ok']     = true;
			$result['reason'] = 'no_src';
			return $result;
		}
		if ( $has_animation && ! $carries ) {
			$is_ours       = ( $campaign_id > 0 ) && wi_reg_hero_content_has_marker( $content, $campaign_id );
			$provably_ours = $is_ours
				&& function_exists( 'wi_reg_hero_may_replace_animation' )
				&& wi_reg_hero_may_replace_animation( $page_id, $content, $campaign_id );
			if ( $provably_ours
				&& function_exists( 'wi_reg_hero_args_from_campaign' )
				&& function_exists( 'wi_reg_hero_apply_animation_to_page' ) ) {
				$args = wi_reg_hero_args_from_campaign( $campaign_id, $content );
				$res  = wi_reg_hero_apply_animation_to_page( $page_id, $args, $campaign_id, false );
				if ( empty( $res['ok'] ) ) {
					$result['reason'] = isset( $res['reason'] ) ? (string) $res['reason'] : 'full_render_failed';
					return $result;
				}
				$result['ok']      = true;
				$result['applied'] = ! empty( $res['placed'] );
				$result['changed'] = ! empty( $res['changed'] );
				$result['reason']  = 'full_render';
			} else {
				// Host-edited page, or a not-yet-marked animation: ONLY the portrait is swapped.
				$swapped = wi_reg_hero_swap_host_portrait( $content, $new_src, $campaign_id, $allow_placeholder );
				if ( $swapped === $content ) {
					$result['ok']     = true;
					$result['reason'] = 'no_portrait_block';
					return $result;
				}
				$written = wp_update_post( array( 'ID' => $page_id, 'post_content' => $swapped ), true );
				if ( is_wp_error( $written ) ) {
					$result['reason'] = 'write_failed: ' . $written->get_error_message();
					return $result;
				}
				if ( (string) get_post_field( 'post_content', $page_id, 'raw' ) !== $swapped ) {
					$result['reason'] = 'write_mismatch';
					return $result;
				}
				$result['ok']      = true;
				$result['applied'] = true;
				$result['changed'] = true;
				$result['reason']  = 'portrait_swapped';
			}
		}
		// The plain registration portrait (the picture next to the form) — block-scoped, and only
		// on a page that really resolves to this campaign.
		if ( $allow_placeholder && ! empty( $olds ) && function_exists( 'wi_reg_hero_swap_portrait_blocks' ) ) {
			$after = (string) get_post_field( 'post_content', $page_id, 'raw' );
			$next  = wi_reg_hero_swap_portrait_blocks( $after, $new_src, array( 'wi_reg_optin_profile_img' ), $olds, 1 );
			if ( $next !== $after ) {
				$written = wp_update_post( array( 'ID' => $page_id, 'post_content' => $next ), true );
				if ( is_wp_error( $written ) ) {
					$result['ok']     = false;
					$result['reason'] = 'write_failed: ' . $written->get_error_message();
					return $result;
				}
				if ( (string) get_post_field( 'post_content', $page_id, 'raw' ) !== $next ) {
					$result['ok']     = false;
					$result['reason'] = 'write_mismatch';
					return $result;
				}
				$result['ok']      = true;
				$result['applied'] = true;
				$result['changed'] = true;
				$result['reason']  = ( '' !== $result['reason'] ) ? $result['reason'] . '+profile_portrait' : 'profile_portrait_swapped';
			}
		}
		if ( '' === $result['reason'] ) {
			$result['ok']     = true;
			$result['reason'] = 'nothing_to_do';
		}
		return $result;
	}
}
