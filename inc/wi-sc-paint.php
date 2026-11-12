<?php
/**
 * The colours of a registration block, and whether they can be read (Tobias 2026-11-08).
 *
 * A registration block carries its look in its own shortcode, not in a global setting:
 *
 *   [wi_webinar_block id="99571" block="reg_optin_section"
 *      background_color="#f6e7a8" contrast_color="#3a2c00"]
 *
 * `background_color` paints the block surface, `contrast_color` paints its text. Both are
 * ordinary shortcode attributes, so the host (and the agent) can change them per page, and a
 * second page may look different on purpose.
 *
 * This file holds the two things a plain attribute cannot do on its own:
 *
 * 1. The readability check. A dark yellow surface with pale yellow text is a valid colour pair
 *    for a browser and unreadable for a person. Nothing here guesses: the two colours are
 *    converted to sRGB, the WCAG ratio is computed and a pair below 4.5:1 is refused with the
 *    ink that would work instead. Values the browser cannot paint ("default", "example: #fff",
 *    "none") never reach a style attribute and are reported as "not a colour".
 *
 * 2. The write path. wi_sc_paint_write() rewrites exactly the two attributes inside one
 *    [wi_webinar_block] on one page, keeps every other attribute byte for byte, and reads the
 *    page back afterwards, so "it is set" is a statement about the stored page and not about
 *    the request.
 *
 * Nothing here paints. The render path keeps using wi_get_shortcode_background_color_style()
 * and wi_get_shortcode_contrast_color_style() (inc/wi-frontend-functions.php), so there is one
 * renderer and one place where a colour becomes CSS.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_sc_paint_named_colors' ) ) {
	/**
	 * The CSS colour names this build accepts, as hex.
	 *
	 * A deliberately small list: the ones a host or a model actually types. Everything else
	 * is refused by name, which is better than a style attribute the browser drops silently.
	 *
	 * @return array<string,string>
	 */
	function wi_sc_paint_named_colors() {
		return array(
			'black'      => '#000000',
			'white'      => '#ffffff',
			'red'        => '#ff0000',
			'maroon'     => '#800000',
			'green'      => '#008000',
			'lime'       => '#00ff00',
			'olive'      => '#808000',
			'yellow'     => '#ffff00',
			'navy'       => '#000080',
			'blue'       => '#0000ff',
			'teal'       => '#008080',
			'aqua'       => '#00ffff',
			'cyan'       => '#00ffff',
			'purple'     => '#800080',
			'fuchsia'    => '#ff00ff',
			'magenta'    => '#ff00ff',
			'gray'       => '#808080',
			'grey'       => '#808080',
			'silver'     => '#c0c0c0',
			'orange'     => '#ffa500',
			'gold'       => '#ffd700',
			'pink'       => '#ffc0cb',
			'brown'      => '#a52a2a',
			'beige'      => '#f5f5dc',
			'ivory'      => '#fffff0',
			'khaki'      => '#f0e68c',
			'coral'      => '#ff7f50',
			'crimson'    => '#dc143c',
			'indigo'     => '#4b0082',
			'violet'     => '#ee82ee',
			'turquoise'  => '#40e0d0',
			'salmon'     => '#fa8072',
			'tan'        => '#d2b48c',
			'plum'       => '#dda0dd',
			'orchid'     => '#da70d6',
			'whitesmoke' => '#f5f5f5',
		);
	}
}

if ( ! function_exists( 'wi_sc_paint_rgb' ) ) {
	/**
	 * Turn a stored colour into sRGB channels.
	 *
	 * @param string $value Raw attribute value.
	 * @return array{0:float,1:float,2:float}|null Null when the value is not a paint-able colour.
	 */
	function wi_sc_paint_rgb( $value ) {
		$value = strtolower( trim( (string) $value ) );
		if ( '' === $value || strlen( $value ) > 64 ) {
			return null;
		}

		$named = wi_sc_paint_named_colors();
		if ( isset( $named[ $value ] ) ) {
			$value = $named[ $value ];
		}

		if ( preg_match( '/^#([0-9a-f]{3,8})$/', $value, $m ) ) {
			$hex = $m[1];
			$len = strlen( $hex );
			if ( 3 === $len || 4 === $len ) {
				$r = hexdec( str_repeat( $hex[0], 2 ) );
				$g = hexdec( str_repeat( $hex[1], 2 ) );
				$b = hexdec( str_repeat( $hex[2], 2 ) );
				return array( (float) $r, (float) $g, (float) $b );
			}
			if ( 6 === $len || 8 === $len ) {
				return array(
					(float) hexdec( substr( $hex, 0, 2 ) ),
					(float) hexdec( substr( $hex, 2, 2 ) ),
					(float) hexdec( substr( $hex, 4, 2 ) ),
				);
			}
			return null;
		}

		// Full match, closing paren required: a prefix match let `rgb(0,0,0)" readonly="true`
		// pass as "a colour" and the writer put those quotes into the shortcode attribute
		// (found by the Opus counter-check on 2026-11-08).
		if ( preg_match( '/^rgba?\(\s*([0-9.]+%?)\s*[, ]\s*([0-9.]+%?)\s*[, ]\s*([0-9.]+%?)\s*(?:[, \/]\s*[0-9.]+%?\s*)?\)$/i', $value, $m ) ) {
			$out = array();
			for ( $i = 1; $i <= 3; $i++ ) {
				$part = $m[ $i ];
				$out[] = ( '%' === substr( $part, -1 ) )
					? ( (float) $part ) * 2.55
					: (float) $part;
			}
			return $out;
		}

		if ( preg_match( '/^hsla?\(\s*([0-9.]+)(?:deg)?\s*[, ]\s*([0-9.]+)%\s*[, ]\s*([0-9.]+)%\s*(?:[, \/]\s*[0-9.]+%?\s*)?\)$/i', $value, $m ) ) {
			return wi_sc_paint_hsl_to_rgb( (float) $m[1], (float) $m[2], (float) $m[3] );
		}

		return null;
	}
}

if ( ! function_exists( 'wi_sc_paint_hsl_to_rgb' ) ) {
	/**
	 * HSL to an sRGB triple, so the documented "rgb()/hsl() value" is really measurable.
	 *
	 * @param float $h Hue in degrees.
	 * @param float $s Saturation in percent.
	 * @param float $l Lightness in percent.
	 * @return array{0:float,1:float,2:float}
	 */
	function wi_sc_paint_hsl_to_rgb( $h, $s, $l ) {
		$h = fmod( ( ( $h % 360 ) + 360 ), 360 ) / 360;
		$s = max( 0.0, min( 100.0, $s ) ) / 100;
		$l = max( 0.0, min( 100.0, $l ) ) / 100;

		if ( $s <= 0 ) {
			$v = $l * 255;
			return array( $v, $v, $v );
		}

		$q = ( $l < 0.5 ) ? ( $l * ( 1 + $s ) ) : ( $l + $s - $l * $s );
		$p = 2 * $l - $q;

		$channel = static function ( $t ) use ( $p, $q ) {
			if ( $t < 0 ) {
				$t += 1;
			}
			if ( $t > 1 ) {
				$t -= 1;
			}
			if ( $t < 1 / 6 ) {
				return $p + ( $q - $p ) * 6 * $t;
			}
			if ( $t < 1 / 2 ) {
				return $q;
			}
			if ( $t < 2 / 3 ) {
				return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
			}
			return $p;
		};

		return array( $channel( $h + 1 / 3 ) * 255, $channel( $h ) * 255, $channel( $h - 1 / 3 ) * 255 );
	}
}

if ( ! function_exists( 'wi_sc_paint_clean_value' ) ) {
	/**
	 * A value that is safe to put inside a shortcode attribute, or '' when it is not.
	 *
	 * Two jobs in one place: only a paint-able colour (or the three keywords the page knows)
	 * may be stored, and the stored text can never carry a quote, a bracket or a newline that
	 * would end the attribute and start another one. Whatever comes back here is written as is.
	 *
	 * @param string $value Raw request value.
	 * @return string Clean value, '' when it must be refused.
	 */
	function wi_sc_paint_clean_value( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		$keyword = strtolower( $value );
		if ( in_array( $keyword, array( 'transparent', 'inherit', 'default' ), true ) ) {
			return $keyword;
		}

		// No quote, bracket, semicolon or line break can survive into the shortcode.
		if ( preg_match( '/["\'\[\]\r\n;<>\\\\]/', $value ) ) {
			return '';
		}

		if ( ! wi_sc_paint_is_paintable( $value ) ) {
			return '';
		}

		// One canonical spelling: hex stays as written, functions are re-serialised from the
		// measured channels so what is stored is exactly what was measured.
		if ( 0 === stripos( $value, 'rgb' ) || 0 === stripos( $value, 'hsl' ) ) {
			$rgb = wi_sc_paint_rgb( $value );
			if ( ! $rgb ) {
				return '';
			}
			return sprintf(
				'#%02x%02x%02x',
				(int) round( max( 0, min( 255, $rgb[0] ) ) ),
				(int) round( max( 0, min( 255, $rgb[1] ) ) ),
				(int) round( max( 0, min( 255, $rgb[2] ) ) )
			);
		}

		return $value;
	}
}

if ( ! function_exists( 'wi_sc_paint_luminance' ) ) {
	/**
	 * WCAG relative luminance of an sRGB triple.
	 *
	 * @param array{0:float,1:float,2:float} $rgb Channels 0-255.
	 * @return float
	 */
	function wi_sc_paint_luminance( $rgb ) {
		$channels = array();
		foreach ( array( 0, 1, 2 ) as $i ) {
			$c = max( 0.0, min( 255.0, (float) $rgb[ $i ] ) ) / 255;
			$channels[ $i ] = ( $c <= 0.03928 ) ? ( $c / 12.92 ) : pow( ( $c + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}
}

if ( ! function_exists( 'wi_sc_paint_ratio' ) ) {
	/**
	 * WCAG contrast ratio between two colours, 1.0 (equal) to 21.0 (black on white).
	 *
	 * @param string $one Colour value.
	 * @param string $two Colour value.
	 * @return float 0.0 when either value is not a paint-able colour.
	 */
	function wi_sc_paint_ratio( $one, $two ) {
		$rgb_one = wi_sc_paint_rgb( $one );
		$rgb_two = wi_sc_paint_rgb( $two );
		if ( ! $rgb_one || ! $rgb_two ) {
			return 0.0;
		}
		$l1 = wi_sc_paint_luminance( $rgb_one );
		$l2 = wi_sc_paint_luminance( $rgb_two );
		$hi = max( $l1, $l2 );
		$lo = min( $l1, $l2 );
		return ( $hi + 0.05 ) / ( $lo + 0.05 );
	}
}

if ( ! function_exists( 'wi_sc_paint_suggest_ink' ) ) {
	/**
	 * The ink that reads better on this surface: near-black or white.
	 *
	 * @param string $background Colour value.
	 * @return string Hex colour, empty when the background is not measurable.
	 */
	function wi_sc_paint_suggest_ink( $background ) {
		$rgb = wi_sc_paint_rgb( $background );
		if ( ! $rgb ) {
			return '';
		}
		$dark  = wi_sc_paint_ratio( $background, '#111111' );
		$light = wi_sc_paint_ratio( $background, '#ffffff' );
		return ( $dark >= $light ) ? '#111111' : '#ffffff';
	}
}

if ( ! function_exists( 'wi_sc_paint_is_paintable' ) ) {
	/**
	 * Whether a stored value is a colour the browser paints (and the check can measure).
	 *
	 * @param string $value Raw attribute value.
	 * @return bool
	 */
	function wi_sc_paint_is_paintable( $value ) {
		return null !== wi_sc_paint_rgb( $value );
	}
}

if ( ! function_exists( 'wi_sc_paint_pair_report' ) ) {
	/**
	 * Measure one surface/ink pair, the way the answer to the host will describe it.
	 *
	 * A `transparent`/`inherit` surface is not measurable (the page behind it is unknown):
	 * the report says so instead of inventing a ratio.
	 *
	 * @param string $background Stored background value.
	 * @param string $ink        Stored contrast value.
	 * @param float  $min        Required ratio, 4.5 by default (WCAG AA, normal text).
	 * @return array
	 */
	function wi_sc_paint_pair_report( $background, $ink, $min = 4.5 ) {
		$background = trim( (string) $background );
		$ink        = trim( (string) $ink );
		$ink_lower  = strtolower( $ink );
		$bg_lower   = strtolower( $background );

		// Nothing is painted by us on an inherited ink, so there is no pair to measure. Saying
		// "passes" here would be a claim about the page's own colours, which this code cannot
		// see (Opus counter-check 2026-11-08: `contrast_color="inherit"` was reported as a pass).
		if ( '' === $ink || in_array( $ink_lower, array( 'inherit', 'default', 'initial', 'unset' ), true ) ) {
			return array(
				'background'      => $background,
				'ink'             => $ink,
				'measurable'      => false,
				'ratio'           => null,
				'min'             => $min,
				'passes'          => true,
				'verdict'         => 'ink_not_painted',
				'suggested_ink'   => '',
				'suggested_ratio' => null,
			);
		}

		$surface_read = wi_sc_paint_is_paintable( $background ) && ! in_array( $bg_lower, array( 'transparent', 'inherit', 'default' ), true );
		$ink_read     = wi_sc_paint_is_paintable( $ink );

		if ( ! $ink_read ) {
			return array(
				'background'      => $background,
				'ink'             => $ink,
				'measurable'      => false,
				'ratio'           => null,
				'min'             => $min,
				'passes'          => false,
				'verdict'         => 'ink_not_a_colour',
				'suggested_ink'   => '',
				'suggested_ratio' => null,
			);
		}

		// An ink on a surface the page owns: the pair cannot be measured, and claiming a ratio
		// would be invented. The answer says so instead (passes = null, never true).
		if ( ! $surface_read ) {
			return array(
				'background'      => $background,
				'ink'             => $ink,
				'measurable'      => false,
				'ratio'           => null,
				'min'             => $min,
				'passes'          => null,
				'verdict'         => 'surface_from_page',
				'suggested_ink'   => '',
				'suggested_ratio' => null,
			);
		}

		$ratio      = wi_sc_paint_ratio( $background, $ink );
		$suggestion = ( $ratio < $min ) ? wi_sc_paint_suggest_ink( $background ) : '';

		return array(
			'background'      => $background,
			'ink'             => $ink,
			'measurable'      => true,
			'ratio'           => round( $ratio, 2 ),
			'min'             => $min,
			'passes'          => ( $ratio >= $min ),
			'verdict'         => ( $ratio >= $min ) ? 'reads' : 'too_low',
			'suggested_ink'   => $suggestion,
			'suggested_ratio' => ( '' !== $suggestion ) ? round( wi_sc_paint_ratio( $background, $suggestion ), 2 ) : null,
		);
	}
}

if ( ! function_exists( 'wi_sc_paint_rewrite_block_attrs' ) ) {
	/**
	 * Rewrite chosen attributes inside ONE [wi_webinar_block] of a page's content.
	 *
	 * Every other attribute, the attribute order and the surrounding text stay as they are;
	 * a missing attribute is appended at the end of the shortcode's attribute list. When the
	 * page carries several blocks of the same kind, the first one for this campaign is the
	 * one that changes and the answer names how many were found.
	 *
	 * @param string               $content     Post content.
	 * @param int                  $campaign_id Campaign id inside the shortcode.
	 * @param string               $block       Block slug, e.g. reg_optin_section. Empty = any.
	 * @param array<string,string> $attrs       Attribute => value.
	 * @return array{content:string,changed:int,found:int}
	 */
	function wi_sc_paint_rewrite_block_attrs( $content, $campaign_id, $block, $attrs ) {
		$content     = (string) $content;
		$campaign_id = (int) $campaign_id;
		$block       = (string) $block;
		$changed     = 0;
		$found       = 0;

		$pattern = '/\[wi_webinar_block\b[^\]]*\]/i';
		$content = preg_replace_callback(
			$pattern,
			static function ( $match ) use ( $campaign_id, $block, $attrs, &$changed, &$found ) {
				$shortcode = $match[0];
				if ( $campaign_id > 0
					&& ! preg_match( '/\bid\s*=\s*["\']?\s*' . preg_quote( (string) $campaign_id, '/' ) . '\s*["\']?(?:\s|\])/i', $shortcode ) ) {
					return $shortcode;
				}
				if ( '' !== $block
					&& ! preg_match( '/\bblock\s*=\s*["\']?\s*' . preg_quote( $block, '/' ) . '\s*["\']?(?:\s|\])/i', $shortcode ) ) {
					return $shortcode;
				}
				$found++;
				if ( $changed > 0 ) {
					// One block per call: the second one is only counted, never silently edited.
					return $shortcode;
				}
				$out     = $shortcode;
				$touched = 0;
				foreach ( $attrs as $name => $value ) {
					$name  = (string) $name;
					$value = (string) $value;
					// Defence in depth: the write path already cleaned the value, and nothing that
					// can end an attribute may pass here either.
					if ( preg_match( '/["\'\[\]\r\n;<>\\\\]/', $value ) ) {
						continue;
					}
					$attr = '/' . preg_quote( $name, '/' ) . '\s*=\s*("[^"]*"|\'[^\']*\'|[^\s\]]+)/i';
					if ( preg_match( $attr, $out, $current ) ) {
						$now = trim( (string) $current[1], "\"'" );
						if ( $now === $value ) {
							continue;
						}
						$out = preg_replace_callback(
							$attr,
							static function ( $m ) use ( $name, $value ) {
								$quote = ( '' !== $m[1] && ( '"' === $m[1][0] || "'" === $m[1][0] ) ) ? $m[1][0] : '"';
								return $name . '=' . $quote . $value . $quote;
							},
							$out,
							1
						);
						$touched++;
					} else {
						$out = preg_replace( '/\]\s*$/', ' ' . $name . '="' . $value . '"]', $out, 1 );
						$touched++;
					}
				}
				if ( $touched > 0 ) {
					$changed++;
				}
				return $out;
			},
			$content
		);

		return array(
			'content' => is_string( $content ) ? $content : (string) $content,
			'changed' => $changed,
			'found'   => $found,
		);
	}
}

if ( ! function_exists( 'wi_sc_paint_resolve_page' ) ) {
	/**
	 * The page a surface means, resolved the same way the page editors resolve it.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     registration|thankyou|webinar.
	 * @return int Post id, 0 when nothing could be resolved.
	 */
	function wi_sc_paint_resolve_page( $campaign_id, $surface ) {
		$campaign_id = (int) $campaign_id;
		$surface     = in_array( (string) $surface, array( 'registration', 'thankyou', 'webinar' ), true ) ? (string) $surface : 'registration';
		if ( $campaign_id < 1 ) {
			return 0;
		}
		if ( function_exists( 'wi_fea_surface_post' ) ) {
			$pid = (int) wi_fea_surface_post( $campaign_id, $surface );
			if ( $pid > 0 ) {
				return $pid;
			}
		}
		if ( function_exists( 'wi_gb_page_id' ) ) {
			$pid = (int) wi_gb_page_id( $campaign_id, $surface );
			if ( $pid > 0 ) {
				return $pid;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_sc_paint_write' ) ) {
	/**
	 * Set the surface and ink of one registration block on one page.
	 *
	 * Refuses a pair that no one could read: below 4.5:1 nothing is written and the answer
	 * carries the ink that would work. Every other shortcode attribute stays untouched, and
	 * the answer reports the values read back from the stored page, not the request.
	 *
	 * @param array $args See the tool arguments in the kernel.
	 * @return array
	 */
	function wi_sc_paint_write( $args ) {
		$args        = is_array( $args ) ? $args : array();
		$campaign_id = isset( $args['id'] ) ? absint( $args['id'] ) : 0;
		$surface     = isset( $args['surface'] ) ? (string) $args['surface'] : 'registration';
		$block       = isset( $args['block'] ) ? (string) $args['block'] : 'reg_optin_section';
		$page_id     = isset( $args['page_id'] ) ? absint( $args['page_id'] ) : 0;
		$background  = isset( $args['background_color'] ) ? trim( (string) $args['background_color'] ) : '';
		$ink         = isset( $args['contrast_color'] ) ? trim( (string) $args['contrast_color'] ) : '';

		if ( $campaign_id < 1 ) {
			return array( 'ok' => false, 'error' => 'A campaign id is required.' );
		}
		if ( '' === $background && '' === $ink ) {
			return array( 'ok' => false, 'error' => 'Nothing to set: pass background_color, contrast_color or both.' );
		}
		if ( '' === $block ) {
			$block = 'reg_optin_section';
		}
		if ( $page_id < 1 ) {
			$page_id = wi_sc_paint_resolve_page( $campaign_id, $surface );
		}
		if ( $page_id < 1 ) {
			return array( 'ok' => false, 'error' => sprintf( 'Campaign %d has no %s page I can find.', $campaign_id, $surface ) );
		}
		$post = get_post( $page_id );
		if ( ! $post ) {
			return array( 'ok' => false, 'error' => sprintf( 'Page %d was not found.', $page_id ) );
		}

		$before = wi_sc_paint_read_attrs( $post->post_content, $campaign_id, $block );
		if ( ! $before ) {
			return array(
				'ok'    => false,
				'error' => sprintf( 'Page %d (%s) carries no [wi_webinar_block] for campaign %d with block "%s". Nothing was changed.', $page_id, $post->post_title, $campaign_id, $block ),
				'code'  => 'shortcode_missing',
			);
		}

		// Only what the caller asked for is written. Writing the unchanged half back would add an
		// empty `background_color=""` to a block that never carried the attribute, and the page
		// would no longer be byte-identical after set-then-revert (Opus counter-check 2026-11-08).
		$requested = array();
		foreach ( array( 'background_color' => $background, 'contrast_color' => $ink ) as $name => $value ) {
			if ( '' === $value ) {
				continue;
			}
			$clean = wi_sc_paint_clean_value( $value );
			if ( '' === $clean ) {
				return array(
					'ok'    => false,
					'error' => sprintf( '"%s" is not a colour a browser can paint for %s. Use a hex value like #3a2c00, an rgb() or hsl() value, or "transparent" / "inherit" to leave it to the page.', $value, $name ),
					'code'  => 'not_a_color',
				);
			}
			$requested[ $name ] = $clean;
		}

		$new_background = isset( $requested['background_color'] ) ? $requested['background_color'] : (string) $before['background_color'];
		$new_ink        = isset( $requested['contrast_color'] ) ? $requested['contrast_color'] : (string) $before['contrast_color'];

		$check = wi_sc_paint_pair_report( $new_background, $new_ink );
		if ( false === $check['passes'] ) {
			return array(
				'ok'         => false,
				'code'       => 'contrast_too_low',
				'error'      => sprintf(
					'%s on %s is only %.2f:1, below %.1f:1, so nobody could read the form. Nothing was changed. %s would give %.2f:1.',
					$new_ink,
					$new_background,
					(float) $check['ratio'],
					(float) $check['min'],
					'' !== $check['suggested_ink'] ? $check['suggested_ink'] : 'a lighter or darker ink',
					(float) $check['suggested_ratio']
				),
				'contrast'   => $check,
			);
		}

		$rewrite = wi_sc_paint_rewrite_block_attrs(
			$post->post_content,
			$campaign_id,
			$block,
			$requested
		);
		if ( $rewrite['changed'] < 1 && $rewrite['found'] < 1 ) {
			return array( 'ok' => false, 'error' => 'The shortcode was found but its attributes could not be rewritten. Nothing was changed.', 'code' => 'rewrite_failed' );
		}

		// Setting the pair that is already stored is a real answer, not a failed write: nothing
		// is touched and the reply reads back what the page carries (idempotent, as declared).
		$already = ( $rewrite['changed'] < 1 );

		$updated = true;
		if ( ! $already ) {
			$updated = wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => wp_slash( $rewrite['content'] ),
				),
				true
			);
		}
		if ( is_wp_error( $updated ) ) {
			return array( 'ok' => false, 'error' => 'Could not save the page: ' . $updated->get_error_message(), 'code' => 'save_failed' );
		}

		// Read-back from the stored row: the answer describes the page, not the request.
		clean_post_cache( $page_id );
		$fresh  = get_post( $page_id );
		$after  = $fresh ? wi_sc_paint_read_attrs( $fresh->post_content, $campaign_id, $block ) : null;
		$stored_background = $after ? (string) $after['background_color'] : '';
		$stored_ink        = $after ? (string) $after['contrast_color'] : '';
		$stored_check      = wi_sc_paint_pair_report( $stored_background, $stored_ink );

		return array(
			'ok'        => true,
			'written'   => ! $already,
			'page_id'   => $page_id,
			'page'      => $fresh ? (string) $fresh->post_title : '',
			'page_url'  => get_permalink( $page_id ),
			'block'     => $block,
			'before'    => array(
				'background_color' => (string) $before['background_color'],
				'contrast_color'   => (string) $before['contrast_color'],
			),
			'after'     => array(
				'background_color' => $stored_background,
				'contrast_color'   => $stored_ink,
			),
			'contrast'  => $stored_check,
			'note'      => ( 'surface_from_page' === (string) $stored_check['verdict'] )
				? sprintf( 'The surface comes from the page ("%s"), so this ink cannot be measured against it. The page colours decide whether it reads; check it in a browser.', $stored_background )
				: '',
			'shortcode' => $after ? (string) $after['raw'] : '',
			'blocks_on_page' => (int) $rewrite['found'],
		);
	}
}

if ( ! function_exists( 'wi_sc_paint_read_attrs' ) ) {
	/**
	 * Read the paint attributes a page's shortcode currently carries.
	 *
	 * @param string $content     Post content.
	 * @param int    $campaign_id Campaign id.
	 * @param string $block       Block slug.
	 * @return array{background_color:string,contrast_color:string,raw:string}|null
	 */
	function wi_sc_paint_read_attrs( $content, $campaign_id, $block ) {
		$content     = (string) $content;
		$campaign_id = (int) $campaign_id;
		if ( ! preg_match_all( '/\[wi_webinar_block\b[^\]]*\]/i', $content, $all ) ) {
			return null;
		}
		foreach ( $all[0] as $shortcode ) {
			if ( $campaign_id > 0
				&& ! preg_match( '/\bid\s*=\s*["\']?\s*' . preg_quote( (string) $campaign_id, '/' ) . '\s*["\']?(?:\s|\])/i', $shortcode ) ) {
				continue;
			}
			if ( '' !== (string) $block
				&& ! preg_match( '/\bblock\s*=\s*["\']?\s*' . preg_quote( (string) $block, '/' ) . '\s*["\']?(?:\s|\])/i', $shortcode ) ) {
				continue;
			}
			$read = array(
				'background_color' => '',
				'contrast_color'   => '',
				'raw'              => $shortcode,
			);
			foreach ( array( 'background_color', 'contrast_color' ) as $name ) {
				if ( preg_match( '/\b' . $name . '\s*=\s*"([^"]*)"|\b' . $name . '\s*=\s*\'([^\']*)\'/i', $shortcode, $m ) ) {
					$read[ $name ] = ( isset( $m[1] ) && '' !== $m[1] ) ? $m[1] : ( isset( $m[2] ) ? $m[2] : '' );
				}
			}
			return $read;
		}
		return null;
	}
}
