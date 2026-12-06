<?php
/**
 * WebinarIgnition icon helper — every icon ships with the plugin.
 *
 * Background: WordPress rewrites emoji characters in the DOM into <img> tags served
 * from an external CDN. On WordPress 7.1 that URL is built without the "svg/" path
 * segment (…/twemoji@17.0.1/assets/2705.svg instead of …/assets/svg/2705.svg), so
 * every emoji image is a 404 and the browser paints a broken-image box next to the
 * alt text — two icons where one was meant. Rather than patch that URL and guess how
 * core fixes it later, WebinarIgnition emits no emoji characters in its own UI at all.
 * These icons are read from images/icons/, inlined into the markup, and never fetched
 * from any server.
 *
 * Icons: Lucide (ISC) — see images/icons/LICENSE.txt.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_icon_registry' ) ) {
	/**
	 * Icon slugs that ship with the plugin. Anything not listed here is refused,
	 * so a call site can never pull an arbitrary file into the page.
	 *
	 * @return array<string,string> Slug => short description (for developers).
	 */
	function wi_icon_registry() {
		return array(
			'check'          => 'Confirmation / done',
			'arrow-right'    => 'Forward, call to action',
			'chevron-left'   => 'One step back (offer navigation)',
			'chevron-right'  => 'One step forward (offer navigation)',
			'external-link'  => 'Opens in a new tab',
			'video'          => 'Video, recording',
			'lightbulb'      => 'Tip, hint',
			'rocket'         => 'Launch, upgrade',
			'target'         => 'Goal, next steps',
			'timer'          => 'Timing, schedule',
			'triangle-alert' => 'Warning',
			'bot'            => 'AI / automation',
			'circle-x'       => 'Error',
			'mic'            => 'Microphone, speech',
			'mic-off'        => 'Microphone switched off (crossed out)',
			'mic-active'     => 'Microphone listening (filled capsule)',
			'paperclip'      => 'Attach a file',
			'link'           => 'Insert a link, web address',
			'circle-pause'   => 'Paused',
			'book-open'      => 'Read, documentation',
			'pencil'         => 'Edit',
			'thumbs-up'      => 'Agree',
			'thumbs-down'    => 'Disagree',
		);
	}
}

if ( ! function_exists( 'wi_icon_exists' ) ) {
	/**
	 * @param string $name Icon slug.
	 * @return bool
	 */
	function wi_icon_exists( $name ) {
		return is_string( $name ) && isset( wi_icon_registry()[ $name ] );
	}
}

if ( ! function_exists( 'wi_icon_color' ) ) {
	/**
	 * Semantic colours, matching the WordPress admin palette so the icons sit
	 * naturally next to core UI.
	 *
	 * @param string $tone ok|warn|error|info|muted.
	 * @return string Hex colour, or '' for an unknown tone (icon then inherits the text colour).
	 */
	function wi_icon_color( $tone ) {
		$tones = array(
			'ok'    => '#00a32a',
			'warn'  => '#dba617',
			'error' => '#d63638',
			'info'  => '#2271b1',
			'muted' => '#646970',
		);

		return isset( $tones[ $tone ] ) ? $tones[ $tone ] : '';
	}
}

if ( ! function_exists( 'wi_icon_inner_markup' ) ) {
	/**
	 * Read the shipped SVG and return only its inner markup (the paths).
	 *
	 * The result is validated against the small element set Lucide uses; anything
	 * else yields '' so a tampered file cannot inject markup into the page.
	 * Cached per request — the same icon is often rendered many times on one screen.
	 *
	 * @param string $name Icon slug.
	 * @return string Inner SVG markup, or '' when unavailable.
	 */
	function wi_icon_inner_markup( $name ) {
		static $cache = array();

		if ( ! wi_icon_exists( $name ) ) {
			return '';
		}

		if ( isset( $cache[ $name ] ) ) {
			return $cache[ $name ];
		}

		$cache[ $name ] = '';

		if ( ! defined( 'WEBINARIGNITION_PATH' ) ) {
			return '';
		}

		$file = WEBINARIGNITION_PATH . 'images/icons/' . $name . '.svg';
		if ( ! is_readable( $file ) ) {
			return '';
		}

		$raw = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin asset, not a remote request.
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '';
		}

		if ( ! preg_match( '#<svg\b[^>]*>(.*)</svg>#si', $raw, $match ) ) {
			return '';
		}

		$inner = trim( $match[1] );

		// Only self-closing path/circle/rect/line/ellipse/polyline/polygon elements.
		if ( '' === $inner || ! preg_match( '#^(?:<(?:path|circle|rect|line|ellipse|polyline|polygon)\b[^<>]*/>\s*)+$#i', $inner ) ) {
			return '';
		}

		$cache[ $name ] = $inner;

		return $inner;
	}
}

if ( ! function_exists( 'wi_icon' ) ) {
	/**
	 * Inline SVG icon. No HTTP request, inherits the surrounding text colour,
	 * and scales with the font size.
	 *
	 * @param string $name Icon slug from wi_icon_registry().
	 * @param array  $args {
	 *     @type string $size   CSS length. Default '1em'.
	 *     @type string $color  CSS colour, or an wi_icon_color() tone. Default '' (inherit).
	 *     @type string $class  Extra CSS classes.
	 *     @type string $label  Accessible name. When empty the icon is decorative and hidden
	 *                          from assistive technology.
	 *     @type string $valign vertical-align value. Default '-0.125em'.
	 * }
	 * @return string SVG markup, or '' when the icon is unknown.
	 */
	function wi_icon( $name, $args = array() ) {
		$inner = wi_icon_inner_markup( $name );
		if ( '' === $inner ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'size'   => '1em',
				'color'  => '',
				'class'  => '',
				'label'  => '',
				'valign' => '-0.125em',
			)
		);

		$size = preg_match( '/^[0-9.]+(?:px|em|rem|%)$/', (string) $args['size'] ) ? (string) $args['size'] : '1em';

		$color = (string) $args['color'];
		if ( '' !== $color && '' !== wi_icon_color( $color ) ) {
			$color = wi_icon_color( $color );
		}
		if ( '' !== $color && ! preg_match( '/^#[0-9a-f]{3,8}$/i', $color ) && ! preg_match( '/^[a-z-]+$/i', $color ) ) {
			$color = '';
		}

		$valign = preg_match( '/^-?[0-9.]+(?:px|em|rem)$/', (string) $args['valign'] ) ? (string) $args['valign'] : '-0.125em';

		$style = 'vertical-align:' . $valign;
		if ( '' !== $color ) {
			$style .= ';color:' . $color;
		}

		$classes = trim( 'wi-icon wi-icon--' . $name . ' ' . (string) $args['class'] );

		$label = trim( (string) $args['label'] );
		if ( '' !== $label ) {
			$a11y  = ' role="img" aria-label="' . esc_attr( $label ) . '"';
		} else {
			$a11y = ' aria-hidden="true" focusable="false"';
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" class="' . esc_attr( $classes ) . '"'
			. ' width="' . esc_attr( $size ) . '" height="' . esc_attr( $size ) . '"'
			. ' viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
			. ' stroke-linecap="round" stroke-linejoin="round"'
			. ' style="' . esc_attr( $style ) . '"' . $a11y . '>'
			. $inner
			. '</svg>';
	}
}

if ( ! function_exists( 'wi_icon_bullet' ) ) {
	/**
	 * The green check that opens a benefit line, plus its trailing space. Replaces the
	 * "✅ " prefix that used to be concatenated in front of dozens of marketing lines.
	 *
	 * @return string
	 */
	function wi_icon_bullet() {
		return wi_icon( 'check', array( 'color' => 'ok', 'size' => '1.1em' ) ) . ' ';
	}
}

if ( ! function_exists( 'wi_icon_url' ) ) {
	/**
	 * URL of the shipped SVG file — for CSS mask-image, or an <img> src.
	 *
	 * @param string $name Icon slug.
	 * @return string URL, or '' when the icon is unknown.
	 */
	function wi_icon_url( $name ) {
		if ( ! wi_icon_exists( $name ) || ! defined( 'WEBINARIGNITION_URL' ) ) {
			return '';
		}

		return WEBINARIGNITION_URL . 'images/icons/' . $name . '.svg';
	}
}

if ( ! function_exists( 'wi_icon_js_map' ) ) {
	/**
	 * Icon markup keyed by slug, ready for wp_localize_script(), so scripts can
	 * inject icons without a request of their own.
	 *
	 * @param string[] $names Icon slugs.
	 * @param array    $args  Passed through to wi_icon().
	 * @return array<string,string>
	 */
	function wi_icon_js_map( $names, $args = array() ) {
		$map = array();
		foreach ( (array) $names as $name ) {
			$svg = wi_icon( $name, $args );
			if ( '' !== $svg ) {
				$map[ $name ] = $svg;
			}
		}

		return $map;
	}
}

if ( ! function_exists( 'wi_status_dot' ) ) {
	/**
	 * Coloured status dot, replacing the red/amber/green circle emoji. Pure CSS,
	 * no file and no stylesheet needed.
	 *
	 * @param string $tone  ok|warn|error|info|muted.
	 * @param string $label Accessible name. Empty means decorative.
	 * @return string
	 */
	function wi_status_dot( $tone, $label = '' ) {
		$color = wi_icon_color( $tone );
		if ( '' === $color ) {
			$color = wi_icon_color( 'muted' );
		}

		$style = 'display:inline-block;width:.7em;height:.7em;border-radius:50%;background:' . $color . ';vertical-align:baseline';

		$label = trim( (string) $label );
		$a11y  = '' !== $label
			? ' role="img" aria-label="' . esc_attr( $label ) . '"'
			: ' aria-hidden="true"';

		return '<span class="wi-status-dot wi-status-dot--' . esc_attr( $tone ) . '" style="' . esc_attr( $style ) . '"' . $a11y . '></span>';
	}
}

if ( ! function_exists( 'wi_icon_allowed_html' ) ) {
	/**
	 * wp_kses() allowlist that lets wi_icon() markup through.
	 *
	 * kses matches attribute names case-insensitively but echoes them back in their
	 * original case, so "viewbox" here keeps "viewBox" in the output — which SVG needs.
	 *
	 * @param string $context Context for wp_kses_allowed_html(). Default 'post'.
	 * @return array
	 */
	function wi_icon_allowed_html( $context = 'post' ) {
		$shared = array(
			'class'            => true,
			'style'            => true,
			'fill'             => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-linejoin'  => true,
			'aria-hidden'      => true,
			'aria-label'       => true,
			'role'             => true,
			'focusable'        => true,
		);

		$svg = array(
			'svg'      => array_merge(
				$shared,
				array(
					'xmlns'   => true,
					'width'   => true,
					'height'  => true,
					'viewbox' => true,
				)
			),
			'path'     => array_merge( $shared, array( 'd' => true ) ),
			'circle'   => array_merge( $shared, array( 'cx' => true, 'cy' => true, 'r' => true ) ),
			'ellipse'  => array_merge( $shared, array( 'cx' => true, 'cy' => true, 'rx' => true, 'ry' => true ) ),
			'rect'     => array_merge( $shared, array( 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true ) ),
			'line'     => array_merge( $shared, array( 'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true ) ),
			'polyline' => array_merge( $shared, array( 'points' => true ) ),
			'polygon'  => array_merge( $shared, array( 'points' => true ) ),
		);

		return array_merge( wp_kses_allowed_html( $context ), $svg );
	}
}

if ( ! function_exists( 'wi_kses_icons' ) ) {
	/**
	 * wp_kses_post() that additionally permits wi_icon() markup.
	 *
	 * @param string $html HTML to filter.
	 * @return string
	 */
	function wi_kses_icons( $html ) {
		return wp_kses( (string) $html, wi_icon_allowed_html( 'post' ) );
	}
}
