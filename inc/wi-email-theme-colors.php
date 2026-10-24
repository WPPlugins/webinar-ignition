<?php
/**
 * Site Editor / Gutenberg palette → E-Mail template color suggestions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return bool
 */
function wi_email_theme_colors_available() {
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return false;
	}
	$settings = wp_get_global_settings();
	foreach ( array( 'default', 'custom', 'theme' ) as $origin ) {
		$pal = $settings['color']['palette'][ $origin ] ?? array();
		if ( ! empty( $pal ) ) {
			return true;
		}
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		$vars = WebinarIgnition_Theme_Manager::get_wi_color_vars_cached();
		return ! empty( $vars['cta_fill'] );
	}
	return false;
}

/**
 * @param string $hex
 * @return float 0–1 relative luminance.
 */
function wi_email_hex_luminance( $hex ) {
	$hex = sanitize_hex_color( (string) $hex );
	if ( ! is_string( $hex ) || $hex === '' ) {
		return 0.5;
	}
	$hex = ltrim( $hex, '#' );
	if ( strlen( $hex ) === 3 ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$r = hexdec( substr( $hex, 0, 2 ) ) / 255;
	$g = hexdec( substr( $hex, 2, 2 ) ) / 255;
	$b = hexdec( substr( $hex, 4, 2 ) ) / 255;
	return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
}

/**
 * Outer email canvas (body wrapper) — slightly darker than the inner content card.
 *
 * @param string $surface_hex Site Editor surface/base color.
 * @return string
 */
function wi_email_resolve_outer_canvas_color( $surface_hex ) {
	$surface_hex = sanitize_hex_color( (string) $surface_hex );
	if ( ! is_string( $surface_hex ) || $surface_hex === '' ) {
		return '#ededed';
	}
	$lum = wi_email_hex_luminance( $surface_hex );
	if ( $lum < 0.35 ) {
		return '#ededed';
	}
	if ( function_exists( 'wi_hex_darker' ) ) {
		return wi_hex_darker( $surface_hex, 18 );
	}
	return '#ededed';
}

/**
 * Inner content card background (standard: white box on muted outer canvas).
 *
 * @param string $surface_hex Site Editor surface/base color.
 * @return string
 */
function wi_email_resolve_inner_card_color( $surface_hex ) {
	$surface_hex = sanitize_hex_color( (string) $surface_hex );
	if ( ! is_string( $surface_hex ) || $surface_hex === '' ) {
		return '#ffffff';
	}
	if ( wi_email_hex_luminance( $surface_hex ) > 0.92 ) {
		return $surface_hex;
	}
	return '#ffffff';
}

/**
 * Resolved WI color vars from active theme (CTA, surface, neutral, …).
 *
 * @return array<string,string>
 */
function wi_email_get_theme_color_vars() {
	if ( ! class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		return array();
	}
	$vars = WebinarIgnition_Theme_Manager::get_wi_color_vars_cached();
	return is_array( $vars ) ? $vars : array();
}

/**
 * Active style font presets (theme + custom only).
 *
 * @return array{families:array<string,string>,sizes:array<string,string>}
 */
function wi_email_get_fse_typography_presets() {
	$families = array();
	$sizes    = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return array( 'families' => $families, 'sizes' => $sizes );
	}
	$settings = wp_get_global_settings();
	foreach ( array( 'theme', 'custom' ) as $origin ) {
		$ff = $settings['typography']['fontFamilies'][ $origin ] ?? array();
		if ( is_array( $ff ) ) {
			foreach ( $ff as $item ) {
				if ( ! empty( $item['slug'] ) && ! empty( $item['fontFamily'] ) ) {
					$families[ (string) $item['slug'] ] = (string) $item['fontFamily'];
				}
			}
		}
		$fs = $settings['typography']['fontSizes'][ $origin ] ?? array();
		if ( is_array( $fs ) ) {
			foreach ( $fs as $item ) {
				if ( ! empty( $item['slug'] ) && isset( $item['size'] ) ) {
					$sizes[ (string) $item['slug'] ] = (string) $item['size'];
				}
			}
		}
	}
	return array( 'families' => $families, 'sizes' => $sizes );
}

/**
 * @param string               $token   CSS value or preset var().
 * @param array<string,string> $lookup  slug => value map.
 * @param string               $preset  font-family|font-size.
 * @return string
 */
function wi_email_resolve_fse_typography_preset_token( $token, $lookup, $preset ) {
	$token = trim( (string) $token );
	if ( $token === '' ) {
		return '';
	}
	$slug = '';
	if ( 'font-family' === $preset && preg_match( '/var\(--wp--preset--font-family--([^)]+)\)/', $token, $m ) ) {
		$slug = (string) $m[1];
	} elseif ( 'font-size' === $preset && preg_match( '/var\(--wp--preset--font-size--([^)]+)\)/', $token, $m ) ) {
		$slug = (string) $m[1];
	}
	if ( $slug !== '' && ! empty( $lookup[ $slug ] ) ) {
		return (string) $lookup[ $slug ];
	}
	return $token;
}

/**
 * @param string $size CSS font-size (px/rem/em).
 * @return string Pixel size for WI email option.
 */
function wi_email_css_font_size_to_px_option( $size ) {
	$size = trim( (string) $size );
	if ( $size === '' ) {
		return '14';
	}
	if ( preg_match( '/^([\d.]+)px$/i', $size, $m ) ) {
		return (string) max( 10, (int) round( (float) $m[1] ) );
	}
	if ( preg_match( '/^([\d.]+)rem$/i', $size, $m ) ) {
		return (string) max( 10, (int) round( (float) $m[1] * 16 ) );
	}
	if ( preg_match( '/^([\d.]+)em$/i', $size, $m ) ) {
		return (string) max( 10, (int) round( (float) $m[1] * 16 ) );
	}
	if ( is_numeric( $size ) ) {
		return (string) max( 10, (int) round( (float) $size ) );
	}
	return '14';
}

/**
 * Typography from active Site Editor style — body uses normal size, heading uses display size.
 *
 * @return array<string,string>
 */
function wi_email_get_site_editor_typography_map() {
	if ( ! function_exists( 'wp_get_global_styles' ) ) {
		return array(
			'webinarignition_email_font_family'         => 'Arial, sans-serif',
			'webinarignition_email_font_size'           => '16',
			'webinarignition_heading_font_size'         => '22',
			'webinarignition_body_text_line_height'     => 'normal',
		);
	}
	$presets = wi_email_get_fse_typography_presets();
	$body    = array(
		'font_family' => '',
		'font_size'   => '',
		'line_height' => '',
	);
	$heading = array(
		'font_size' => '',
	);
	$body_blocks = array(
		wp_get_global_styles( array( 'elements', 'text' ) ),
		wp_get_global_styles( array( 'elements', 'body' ) ),
		wp_get_global_styles( array( 'typography' ) ),
	);
	foreach ( $body_blocks as $block ) {
		$typo = $block['typography'] ?? array();
		if ( ! is_array( $typo ) ) {
			continue;
		}
		if ( $body['font_family'] === '' && ! empty( $typo['fontFamily'] ) ) {
			$body['font_family'] = wi_email_resolve_fse_typography_preset_token( $typo['fontFamily'], $presets['families'], 'font-family' );
		}
		if ( $body['line_height'] === '' && ! empty( $typo['lineHeight'] ) ) {
			$body['line_height'] = (string) $typo['lineHeight'];
		}
	}
	$heading_block = wp_get_global_styles( array( 'elements', 'heading' ) );
	$heading_typo  = $heading_block['typography'] ?? array();
	if ( is_array( $heading_typo ) && ! empty( $heading_typo['fontSize'] ) ) {
		$heading['font_size'] = wi_email_resolve_fse_typography_preset_token( $heading_typo['fontSize'], $presets['sizes'], 'font-size' );
	}
	$text_block = wp_get_global_styles( array( 'elements', 'text' ) );
	$text_typo  = $text_block['typography'] ?? array();
	$text_size_raw = '';
	if ( is_array( $text_typo ) && ! empty( $text_typo['fontSize'] ) ) {
		$text_size_raw = wi_email_resolve_fse_typography_preset_token( $text_typo['fontSize'], $presets['sizes'], 'font-size' );
	}
	if ( $heading['font_size'] === '' && $text_size_raw !== '' ) {
		$heading['font_size'] = $text_size_raw;
	}
	if ( $heading['font_size'] === '' && ! empty( $presets['sizes']['large'] ) ) {
		$heading['font_size'] = (string) $presets['sizes']['large'];
	}
	if ( ! empty( $presets['sizes']['medium'] ) ) {
		$body['font_size'] = (string) $presets['sizes']['medium'];
	} elseif ( $text_size_raw !== '' ) {
		$body['font_size'] = $text_size_raw;
	}
	$font_family   = $body['font_family'] !== '' ? $body['font_family'] : 'Arial, sans-serif';
	$body_px       = wi_email_css_font_size_to_px_option( $body['font_size'] !== '' ? $body['font_size'] : '1rem' );
	$heading_px    = wi_email_css_font_size_to_px_option( $heading['font_size'] !== '' ? $heading['font_size'] : '1.38rem' );
	$line_height   = $body['line_height'] !== '' ? $body['line_height'] : 'normal';
	return array(
		'webinarignition_email_font_family'         => sanitize_text_field( $font_family ),
		'webinarignition_email_font_size'           => sanitize_text_field( $body_px ),
		'webinarignition_heading_font_size'         => sanitize_text_field( $heading_px ),
		'webinarignition_body_text_line_height'     => sanitize_text_field( $line_height ),
	);
}

/**
 * Colors + typography for Site Editor sync/apply.
 *
 * @return array<string,string>
 */
function wi_email_get_site_editor_style_map() {
	return array_merge(
		wi_email_get_site_editor_color_map(),
		wi_email_get_site_editor_typography_map()
	);
}

/**
 * Map Site Editor roles → E-Mail option field values.
 *
 * @return array<string,string>
 */
function wi_email_get_site_editor_color_map() {
	$vars = wi_email_get_theme_color_vars();

	$cta_fill = ! empty( $vars['cta_fill'] ) ? sanitize_hex_color( $vars['cta_fill'] ) : '';
	$cta_text = ! empty( $vars['cta_text'] ) ? sanitize_hex_color( $vars['cta_text'] ) : '';
	$neutral  = ! empty( $vars['neutral'] ) ? sanitize_hex_color( $vars['neutral'] ) : '';
	$surface  = ! empty( $vars['surface'] ) ? sanitize_hex_color( $vars['surface'] ) : '';

	if ( $cta_fill === false ) {
		$cta_fill = '';
	}
	if ( $cta_text === false ) {
		$cta_text = '';
	}
	if ( $neutral === false ) {
		$neutral = '';
	}
	if ( $surface === false ) {
		$surface = '';
	}

	$outer_canvas = wi_email_resolve_outer_canvas_color( $surface );
	$inner_card   = wi_email_resolve_inner_card_color( $surface );

	return array(
		'webinarignition_heading_background_color'    => $cta_fill !== '' ? $cta_fill : '#000000',
		'webinarignition_heading_text_color'          => $cta_text !== '' ? $cta_text : '#ffffff',
		'webinarignition_headings_color'              => $cta_text !== '' ? $cta_text : '#ffffff',
		'webinarignition_email_text_color'            => $neutral !== '' ? $neutral : '#3f3f3f',
		'webinarignition_email_body_background_color' => $outer_canvas,
		'webinarignition_email_background_color'      => $inner_card,
	);
}

/**
 * Flat palette swatches for admin UI.
 *
 * @return array<int,array{slug:string,name:string,color:string}>
 */
function wi_email_get_site_editor_palette() {
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return wi_email_get_active_style_palette_fallback();
	}

	$settings = wp_get_global_settings();
	$items    = array();

	// Active style palette only (theme + user custom) — not WP core "default" swatches.
	foreach ( array( 'theme', 'custom' ) as $origin ) {
		$pal = $settings['color']['palette'][ $origin ] ?? array();
		if ( ! is_array( $pal ) ) {
			continue;
		}
		foreach ( $pal as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['color'] ) ) {
				continue;
			}
			$items[] = array(
				'slug'  => (string) $item['slug'],
				'name'  => ! empty( $item['name'] ) ? (string) $item['name'] : (string) $item['slug'],
				'color' => (string) $item['color'],
			);
		}
	}

	$out      = array();
	$seen_hex = array();
	foreach ( $items as $item ) {
		$raw = $item['color'];
		$hex = sanitize_hex_color( $raw );
		if ( ! is_string( $hex ) || $hex === '' ) {
			if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{8})$/i', $raw ) ) {
				$hex = strtolower( $raw );
			} else {
				continue;
			}
		}
		$hex_key = strtolower( $hex );
		if ( isset( $seen_hex[ $hex_key ] ) ) {
			continue;
		}
		$seen_hex[ $hex_key ] = true;
		$out[] = array(
			'slug'  => $item['slug'],
			'name'  => $item['name'],
			'color' => $hex,
		);
	}

	if ( empty( $out ) ) {
		return wi_email_get_active_style_palette_fallback();
	}

	return $out;
}

/**
 * Fallback swatches from resolved active-style roles when theme palette is empty.
 *
 * @return array<int,array{slug:string,name:string,color:string}>
 */
function wi_email_get_active_style_palette_fallback() {
	$vars = wi_email_get_theme_color_vars();
	if ( empty( $vars ) ) {
		return array();
	}
	$roles = array(
		'cta_fill'   => __( 'Button', 'webinar-ignition' ),
		'cta_text'   => __( 'Button text', 'webinar-ignition' ),
		'neutral'    => __( 'Text', 'webinar-ignition' ),
		'surface'    => __( 'Background', 'webinar-ignition' ),
		'primary'    => __( 'Primary', 'webinar-ignition' ),
		'foreground' => __( 'Foreground', 'webinar-ignition' ),
	);
	$out      = array();
	$seen_hex = array();
	foreach ( $roles as $key => $label ) {
		if ( empty( $vars[ $key ] ) ) {
			continue;
		}
		$hex = sanitize_hex_color( (string) $vars[ $key ] );
		if ( ! is_string( $hex ) || $hex === '' ) {
			continue;
		}
		$hex_key = strtolower( $hex );
		if ( isset( $seen_hex[ $hex_key ] ) ) {
			continue;
		}
		$seen_hex[ $hex_key ] = true;
		$out[] = array(
			'slug'  => $key,
			'name'  => $label,
			'color' => $hex,
		);
	}
	return $out;
}

/**
 * @return bool
 */
function wi_email_sync_site_editor_colors_enabled() {
	$val = get_option( 'webinarignition_email_sync_site_editor_colors', null );
	if ( null === $val || '' === $val ) {
		return (bool) get_option( 'wi_email_theme_colors_bootstrapped', 0 );
	}
	return (bool) $val;
}

/**
 * Write mapped colors to WI options.
 *
 * @return array<string,string>
 */
function wi_email_apply_site_editor_colors_to_options() {
	$map = wi_email_get_site_editor_style_map();
	foreach ( $map as $option => $value ) {
		update_option( $option, sanitize_text_field( $value ), false );
	}
	return $map;
}

/**
 * @return void
 */
function wi_email_maybe_sync_on_global_styles_save( $post_id, $post, $update ) {
	if ( ! $update || ! wi_email_sync_site_editor_colors_enabled() ) {
		return;
	}
	if ( ! is_object( $post ) || 'wp_global_styles' !== $post->post_type ) {
		return;
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
	}
	wi_email_apply_site_editor_colors_to_options();
}

/**
 * @return void
 */
function wi_email_maybe_sync_on_theme_switch() {
	if ( ! wi_email_sync_site_editor_colors_enabled() ) {
		return;
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
	}
	wi_email_apply_site_editor_colors_to_options();
}

add_action( 'save_post_wp_global_styles', 'wi_email_maybe_sync_on_global_styles_save', 20, 3 );
add_action( 'after_switch_theme', 'wi_email_maybe_sync_on_theme_switch' );

/**
 * FSE-synced colors and typography for email join buttons.
 *
 * @return array{bg:string,color:string,font_family:string,font_size:string}
 */
function wi_email_get_join_button_style_vars() {
	$bg = sanitize_hex_color( get_option( 'webinarignition_heading_background_color', '#000000' ) );
	if ( ! is_string( $bg ) || $bg === '' ) {
		$bg = '#32373c';
	}
	$color = sanitize_hex_color( get_option( 'webinarignition_heading_text_color', '#ffffff' ) );
	if ( ! is_string( $color ) || $color === '' ) {
		$color = '#ffffff';
	}
	$font_family = sanitize_text_field( get_option( 'webinarignition_email_font_family', 'Arial, sans-serif' ) );
	if ( $font_family === '' ) {
		$font_family = 'Arial, sans-serif';
	}
	$font_size_px = absint( get_option( 'webinarignition_email_font_size', '16' ) );
	if ( $font_size_px < 12 ) {
		$font_size_px = 16;
	}
	return array(
		'bg'          => $bg,
		'color'       => $color,
		'font_family' => $font_family,
		'font_size'   => $font_size_px . 'px',
	);
}

/**
 * Mail-client-safe join CTA (table + inline styles + Outlook VML).
 *
 * @param string $url   Absolute join URL.
 * @param string $label Button label; empty = default translatable string.
 * @return string
 */
function wi_email_render_join_button( $url, $label = '' ) {
	$raw = is_string( $url ) ? trim( $url ) : '';
	$url = '' !== $raw ? esc_url( $raw ) : '';
	if ( '' === $url && '' !== $raw ) {
		$url = esc_url( esc_url_raw( $raw ) );
	}
	// #A1136: never href="#" — Apple Mail maps fragments to x-webdoc://UUID#.
	if ( '' === $url || '#' === $url ) {
		$url = esc_url( home_url( '/' ) );
	}
	if ( $label === '' ) {
		$label = __( 'Join the webinar!', 'webinar-ignition' );
	}
	$label = esc_html( $label );
	$vars  = wi_email_get_join_button_style_vars();
	$bg    = $vars['bg'];
	$color = $vars['color'];
	$ff    = esc_attr( $vars['font_family'] );
	$fs    = esc_attr( $vars['font_size'] );
	$anchor_style = 'display:inline-block;padding:14px 28px;font-family:' . $ff . ';font-size:' . $fs . ';font-weight:600;line-height:1.25;color:' . esc_attr( $color ) . ';background-color:' . esc_attr( $bg ) . ';text-decoration:none;border-radius:4px;mso-padding-alt:0;';
	$html  = '<table role="presentation" border="0" cellspacing="0" cellpadding="0" align="center" style="margin:16px auto;"><tr><td align="center" bgcolor="' . esc_attr( $bg ) . '" style="border-radius:4px;mso-padding-alt:0;">';
	$html .= '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" style="' . esc_attr( $anchor_style ) . '">' . $label . '</a>';
	$html .= '</td></tr></table>';
	return $html;
}

/**
 * Whether a {LINK} token at $offset sits inside an HTML attribute value.
 *
 * The button markup must never land in an attribute. Scans back from the token, tracking quoted
 * sections so a '>' inside an attribute value ("A > B") is never mistaken for the tag end.
 * The token is in an attribute only when, inside the current open tag, an '=' is followed by an
 * opening quote that is still open at the token position ('= " … {LINK}'). A bare '=' in body
 * text after an unterminated '<' (e.g. "Kurs <= 100 EUR {LINK}") is NOT an attribute.
 *
 * @param string $html   Full template string.
 * @param int    $offset Byte offset of the {LINK} token.
 * @return bool
 */
function wi_email_link_placeholder_is_in_attribute( $html, $offset ) {
	$head = substr( $html, 0, $offset );
	$len  = strlen( $head );
	$lt   = false; // offset of a real '<tag' that opened the current tag (false = in a text node)
	$open = false; // closing quote of the attribute value we are inside (false = outside)
	$eq   = false; // an '=' with a real attribute name before it was seen inside the open tag
	$bare = false; // an unquoted attribute value is open right now (a=b style)
	$prev = '';    // last non-space char inside the open tag (for the attribute name)
	for ( $i = 0; $i < $len; $i++ ) {
		$ch = $head[ $i ];
		if ( false !== $open ) {
			if ( $ch === $open ) { $open = false; } // value closed
			$eq = false;
			continue;
		}
		if ( '=' === $ch && false !== $lt && '' !== $prev && ( ctype_alnum( $prev ) || '-' === $prev || '_' === $prev || ':' === $prev ) ) {
			$eq = true; // '=' with an attribute-name char before it (spaces before '=' are fine)
			continue;
		}
		if ( $eq && ( '"' === $ch || "'" === $ch ) ) {
			$open = $ch; // a quoted attribute value opens after '='
			$eq   = false;
			continue;
		}
		if ( $eq && ! ctype_space( $ch ) && '>' !== $ch && '<' !== $ch ) {
			$bare = true; // unquoted value: '=' followed by a value char
			$eq   = false;
			continue;
		}
		if ( '<' === $ch ) {
			// A real tag starts with '<' + letter/slash; '<3' in body text is not a tag.
			$is_tag = ( $i + 1 < $len ) && ( ctype_alpha( $head[ $i + 1 ] ) || '/' === $head[ $i + 1 ] );
			$lt     = $is_tag ? $i : false;
			$bare   = false;
			$eq     = false;
			$prev   = '';
			continue;
		}
		if ( '>' === $ch ) { $lt = false; $bare = false; $eq = false; $prev = ''; continue; }
		if ( ctype_space( $ch ) ) {
			$bare = false; // an unquoted value ends at whitespace; the '=' (if any) stays pending
			continue;      // $prev survives spaces: "<a href = \"…\"" is valid HTML
		}
		$eq   = false;
		$prev = $ch;
	}
	// Attribute when a quoted value is still open at the token, an unquoted value runs there, or
	// the '=' (with its attribute name) sits directly before the token (whitespace allowed).
	return ( false !== $lt && ( false !== $open || $bare || $eq ) );
}

/**
 * Replace {LINK} and {LINK:Custom label} in email body.
 *
 * @param string $email_body      Template HTML.
 * @param string $join_url        Resolved participant join URL.
 * @param bool   $as_html_button  False for SMS (plain URL).
 * @return string
 */
function wi_email_replace_link_placeholders_in_body( $email_body, $join_url, $as_html_button = true ) {
	$join_url = (string) $join_url;
	if ( ! $as_html_button ) {
		return preg_replace( '/\{LINK(?::([^}]*))?\}/', $join_url, $email_body );
	}
	// #A-9403 (Tobias 2026-09-29): the generator wrote the join button as
	// "<a href=\"{LINK}\">{LINK}</a>". {LINK} is not a URL — it expands to a whole button
	// (table + anchor), so the href got torn apart and the client showed a doubled button with
	// a leaked '">' as visible text (measured on campaign 9403, screenshot from the real mail).
	// This idiom is collapsed FIRST to a single, correctly built button; the inner label wins
	// when the author wrote {LINK:Label}. Handled shapes — the anchor body is ALWAYS exactly a
	// button placeholder, so dropping the wrapper is unconditionally correct:
	//   <a href="{LINK}">{LINK}</a>                 (raw, from the generator)
	//   <a href="{WEBINARURL}">{LINK}</a>           (normalized by the kernel)
	//   <a href="https://…">{LINK}</a>              (the href tag already resolved by the Manager)
	// Only an anchor whose ENTIRE body is the placeholder is touched — a plain
	// <a href="…">text</a> is left to the attribute rule below.
	$wi_body_before_links = $email_body;
	$email_body = preg_replace_callback(
		'#<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>\s*\{LINK(?::([^}]*))?\}\s*</a>#i',
		function ( $m ) use ( $join_url ) {
			$label = '';
			if ( ! empty( $m[1] ) ) {
				$label = sanitize_text_field( wp_unslash( (string) $m[1] ) );
			}
			return wi_email_render_join_button( $join_url, $label );
		},
		$email_body
	);
	if ( null === $email_body ) {
		// preg_* can fail (backtrack/JIT limit) and return null — never continue with it.
		$email_body = $wi_body_before_links;
	}
	$out   = '';
	$pos   = 0;
	$len   = strlen( $email_body );
	while ( $pos < $len && preg_match( '/\{LINK(?::([^}]*))?\}/', $email_body, $matches, PREG_OFFSET_CAPTURE, $pos ) ) {
		$token    = (string) $matches[0][0];
		$offset   = (int) $matches[0][1];
		$out     .= substr( $email_body, $pos, $offset - $pos );
		// A button is block-level markup (table + anchor). Inserted into an attribute value it
		// tears the tag apart (see the #A-9403 note above). Inside an attribute — the only real
		// case left here is a hand-written href, a mailto-style link or the like — the plain URL
		// is the correct value, so the wrapping <a> keeps working and no markup is nested.
		if ( wi_email_link_placeholder_is_in_attribute( $email_body, $offset ) ) {
			// Escape for the attribute value — same rule the Manager documents for
			// href="{WEBINARURL}" (raw '&' breaks some clients / Roundcube).
			$out .= esc_url( $join_url );
		} else {
			$label = '';
			if ( ! empty( $matches[1][0] ) ) {
				$label = sanitize_text_field( wp_unslash( (string) $matches[1][0] ) );
			}
			$out .= wi_email_render_join_button( $join_url, $label );
		}
		$pos = $offset + strlen( $token );
	}
	$out .= substr( $email_body, $pos );
	return $out;
}

/**
 * Render palette swatch row for one color field.
 *
 * @param string $field_name Option / input name.
 * @param array  $palette    From wi_email_get_site_editor_palette().
 * @return void
 */
function wi_email_render_palette_swatches_for_field( $field_name, $palette ) {
	if ( empty( $palette ) || ! is_array( $palette ) ) {
		return;
	}
	echo '<div class="wi-email-palette-swatches" data-wi-email-field="' . esc_attr( $field_name ) . '">';
	foreach ( $palette as $swatch ) {
		if ( empty( $swatch['color'] ) ) {
			continue;
		}
		$label = ! empty( $swatch['name'] ) ? $swatch['name'] : ( $swatch['slug'] ?? '' );
		echo '<button type="button" class="wi-email-palette-swatch" data-color="' . esc_attr( $swatch['color'] ) . '" title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '" style="background-color:' . esc_attr( $swatch['color'] ) . ';"></button>';
	}
	echo '</div>';
}

/**
 * One-time bootstrap: enable sync + apply Site Editor colors (replaces legacy black/white defaults).
 *
 * @return void
 */
function wi_email_theme_colors_bootstrap() {
	if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	if ( get_option( 'wi_email_theme_colors_bootstrapped', 0 ) ) {
		return;
	}
	if ( ! wi_email_theme_colors_available() ) {
		update_option( 'wi_email_theme_colors_bootstrapped', 1, false );
		return;
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
	}
	update_option( 'webinarignition_email_sync_site_editor_colors', 1, false );
	wi_email_apply_site_editor_colors_to_options();
	update_option( 'wi_email_theme_colors_bootstrapped', 1, false );
}

/**
 * Track upgrades from < 4.07 (pre-GB) for the one-time admin notice.
 *
 * @return void
 */
function wi_email_theme_colors_on_version_change() {
	if ( ! defined( 'WEBINARIGNITION_VERSION' ) || wp_installing() ) {
		return;
	}
	$key  = 'webinarignition_last_known_version';
	$prev = (string) get_option( $key, '' );
	$cur  = (string) WEBINARIGNITION_VERSION;
	if ( $prev !== '' && version_compare( $prev, '4.07.0', '<' ) && version_compare( $cur, '4.07.0', '>=' ) ) {
		update_option( 'wi_global_colors_notice_pending', 1, false );
	} elseif ( $prev !== '' && version_compare( $prev, '4.07.0', '>=' ) ) {
		delete_option( 'wi_global_colors_notice_pending' );
	}
	if ( $prev !== $cur ) {
		update_option( $key, $cur, false );
	}
}

/**
 * Persist one email color option from POST (hex only; skip invalid/empty).
 *
 * @param string $option_name Option key.
 * @return void
 */
function wi_email_update_color_option_from_post( $option_name ) {
	$raw = filter_input( INPUT_POST, $option_name );
	if ( null === $raw || false === $raw ) {
		return;
	}
	$hex = sanitize_hex_color( wp_unslash( $raw ) );
	if ( is_string( $hex ) && $hex !== '' ) {
		update_option( $option_name, $hex, false );
	}
}

/**
 * True when submitted color fields differ from the active Site Editor map.
 *
 * @return bool
 */
function wi_email_posted_color_map_differs_from_site_editor() {
	if ( ! wi_email_theme_colors_available() ) {
		return false;
	}
	$map = wi_email_get_site_editor_color_map();
	foreach ( $map as $option => $map_val ) {
		$raw = filter_input( INPUT_POST, $option );
		if ( null === $raw || false === $raw ) {
			continue;
		}
		$posted = sanitize_hex_color( wp_unslash( $raw ) );
		if ( ! is_string( $posted ) || $posted === '' ) {
			continue;
		}
		if ( strtolower( $posted ) !== strtolower( (string) $map_val ) ) {
			return true;
		}
	}
	return false;
}

/**
 * When sync is on, keep stored email colors aligned with the active Site Editor palette.
 *
 * @return bool True when options were updated.
 */
function wi_email_maybe_reconcile_synced_colors() {
	if ( ! wi_email_sync_site_editor_colors_enabled() || ! wi_email_theme_colors_available() ) {
		return false;
	}
	$map = wi_email_get_site_editor_style_map();
	foreach ( $map as $option => $value ) {
		$stored = (string) get_option( $option, '' );
		if ( $stored !== (string) $value ) {
			wi_email_apply_site_editor_colors_to_options();
			return true;
		}
	}
	return false;
}

/**
 * AJAX: bust cache, apply Site Editor colors to options, enable sync.
 *
 * @return void
 */
function wi_ajax_email_apply_site_editor_colors() {
	check_ajax_referer( 'wi-email-template-live-preview', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
		WebinarIgnition_Theme_Manager::bust_fse_active_color_cache();
	}
	update_option( 'webinarignition_email_sync_site_editor_colors', 1, false );
	$map = wi_email_apply_site_editor_colors_to_options();
	wp_send_json_success(
		array(
			'map'          => $map,
			'sync_enabled' => true,
		)
	);
}

/**
 * One-time admin notice for legacy upgrades (< 4.07) on FSE block themes only.
 *
 * @return void
 */
function wi_global_colors_admin_notice_maybe_show() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! get_option( 'wi_global_colors_notice_pending', 0 ) ) {
		return;
	}
	if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
		return;
	}
	if ( get_user_meta( get_current_user_id(), 'wi_global_colors_notice_dismissed', true ) ) {
		return;
	}
	if ( isset( $_GET['wi_global_colors_notice_dismiss'] ) && check_admin_referer( 'wi_global_colors_notice_dismiss' ) ) {
		update_user_meta( get_current_user_id(), 'wi_global_colors_notice_dismissed', 1 );
		wp_safe_redirect( remove_query_arg( array( 'wi_global_colors_notice_dismiss', '_wpnonce' ) ) );
		exit;
	}

	$styles_url = function_exists( 'wi_get_site_editor_global_styles_url' )
		? wi_get_site_editor_global_styles_url()
		: admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
	$email_url  = admin_url( 'admin.php?page=webinarignition_settings&tab=email-templates' );
	$dismiss    = wp_nonce_url( add_query_arg( 'wi_global_colors_notice_dismiss', '1' ), 'wi_global_colors_notice_dismiss' );

	echo '<div class="notice notice-info" style="padding-bottom:8px">';
	echo '<p><strong>' . esc_html__( 'WebinarIgnition: your colors live in one place now', 'webinar-ignition' ) . '</strong></p>';
	echo '<p>' . esc_html__( 'From version 4.07, shortcodes and emails use the same palette as your site: WordPress → Design → Styles. Change a color once. Registration pages, grids, and email templates follow.', 'webinar-ignition' ) . '</p>';
	echo '<p>' . esc_html__( 'Good to know: Styles works even when the page block editor is turned off. That is your new color home.', 'webinar-ignition' ) . '</p>';
	echo '<p>';
	echo '<a class="button button-primary" href="' . esc_url( $styles_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open Styles', 'webinar-ignition' ) . '</a> ';
	echo '<a class="button button-secondary" href="' . esc_url( $email_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Email colors', 'webinar-ignition' ) . '</a> ';
	echo '<a href="' . esc_url( $dismiss ) . '" style="margin-left:8px">' . esc_html__( 'Got it: hide this', 'webinar-ignition' ) . '</a>';
	echo '</p></div>';
}

add_action( 'plugins_loaded', 'wi_email_theme_colors_on_version_change', 997 );
add_action( 'admin_init', 'wi_email_theme_colors_bootstrap', 4 );
add_action( 'wp_ajax_wi_email_apply_site_editor_colors', 'wi_ajax_email_apply_site_editor_colors' );
add_action( 'admin_notices', 'wi_global_colors_admin_notice_maybe_show', 12 );
