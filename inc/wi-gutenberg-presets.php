<?php
/**
 * The reference book for block work: theme presets, block type schemas, editor abilities
 * (Tobias 2026-11-07, phase G1).
 *
 * A writer that invents a class name or an attribute produces a block the editor cannot render,
 * and the host then sees "this block contains unexpected or invalid content". So before any
 * change the agent reads what this site really offers: the palette, the font sizes, the font
 * families, the spacing steps and both layout widths out of the theme, the attribute schema of
 * every block type in use, the patterns, and which editor owns the page.
 *
 * Read-only. One payload per page, cached for an hour (wi_reg_page_presets, fresh:true bypasses).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_gb_preset_list' ) ) {
	/**
	 * Merge one preset list across the three origins WordPress keeps.
	 *
	 * `wp_get_global_settings()` answers default (core), theme and custom (the Site Editor and
	 * our own colour writer). The same order core resolves them in: default first, custom last,
	 * so a custom value wins over the theme and the theme over the default.
	 *
	 * @param array  $settings  Full global settings.
	 * @param string $group     Top level group, e.g. "color".
	 * @param string $list_key  List key inside the group, e.g. "palette".
	 * @param string $value_key Field that carries the value, e.g. "color" or "size".
	 * @return array<int,array{slug:string,name:string,value:string,origin:string}>
	 */
	function wi_gb_preset_list( $settings, $group, $list_key, $value_key ) {
		$merged = array();
		if ( ! is_array( $settings ) || empty( $settings[ $group ][ $list_key ] ) ) {
			return array();
		}
		$lists = $settings[ $group ][ $list_key ];
		if ( ! is_array( $lists ) ) {
			return array();
		}
		foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
			if ( empty( $lists[ $origin ] ) || ! is_array( $lists[ $origin ] ) ) {
				continue;
			}
			foreach ( $lists[ $origin ] as $item ) {
				if ( ! is_array( $item ) || empty( $item['slug'] ) ) {
					continue;
				}
				$value = isset( $item[ $value_key ] ) ? $item[ $value_key ] : '';
				if ( is_array( $value ) ) {
					$value = (string) wp_json_encode( $value );
				}
				$slug              = (string) $item['slug'];
				$merged[ $slug ]   = array(
					'slug'   => $slug,
					'name'   => isset( $item['name'] ) && '' !== (string) $item['name'] ? (string) $item['name'] : $slug,
					'value'  => (string) $value,
					'origin' => $origin,
				);
			}
		}
		return array_values( $merged );
	}
}

if ( ! function_exists( 'wi_gb_preset_attribute_spec' ) ) {
	/**
	 * One attribute of a block type, short enough to read in a chat turn.
	 *
	 * Type, enum values (capped) and default. `metadata` and `lock` are left out on purpose:
	 * every block carries them and nobody sets them by hand.
	 *
	 * @param array $spec Raw attribute definition from the block type.
	 * @return array
	 */
	function wi_gb_preset_attribute_spec( $spec ) {
		if ( ! is_array( $spec ) ) {
			return array( 'type' => 'unknown' );
		}
		// WordPress 7.1 declares some types as a union (array of type names), not a string.
		$type = isset( $spec['type'] ) ? $spec['type'] : 'unknown';
		if ( is_array( $type ) ) {
			$type = implode( '|', array_map( 'strval', $type ) );
		}
		$out = array( 'type' => (string) $type );
		if ( ! empty( $spec['enum'] ) && is_array( $spec['enum'] ) ) {
			$values = array();
			foreach ( array_values( $spec['enum'] ) as $value ) {
				if ( is_scalar( $value ) ) {
					$values[] = (string) $value;
				}
			}
			$out['enum'] = array_slice( $values, 0, 25 );
		}
		if ( isset( $spec['default'] ) && is_scalar( $spec['default'] ) ) {
			$out['default'] = $spec['default'];
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_preset_block_type_spec' ) ) {
	/**
	 * The readable schema of one registered block type.
	 *
	 * @param WP_Block_Type $type Registered block type.
	 * @return array{name:string,title:string,supports:string[],attributes:array<string,array>}
	 */
	function wi_gb_preset_block_type_spec( $type ) {
		$attributes = array();
		if ( is_object( $type ) && is_array( $type->attributes ) ) {
			foreach ( $type->attributes as $key => $spec ) {
				$key = (string) $key;
				if ( 'metadata' === $key || 'lock' === $key ) {
					continue;
				}
				$attributes[ $key ] = wi_gb_preset_attribute_spec( $spec );
			}
		}
		$name = ( is_object( $type ) && isset( $type->name ) ) ? (string) $type->name : '';
		return array(
			'name'       => $name,
			'title'      => ( is_object( $type ) && isset( $type->title ) ) ? (string) $type->title : '',
			'supports'   => wi_gb_block_supports_view( $name ),
			'attributes' => $attributes,
		);
	}
}

if ( ! function_exists( 'wi_gb_preset_block_types' ) ) {
	/**
	 * Block type schemas for the page's own types plus the usual layout set, or for all of them.
	 *
	 * @param string   $mode    page|all.
	 * @param string[] $in_use  Block names found on the page.
	 * @param string   $search  Only types whose name or title contains this.
	 * @return array{types:array<int,array>,total:int,capped:bool}
	 */
	function wi_gb_preset_block_types( $mode, $in_use = array(), $search = '' ) {
		$out = array(
			'types'  => array(),
			'total'  => 0,
			'capped' => false,
		);
		if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return $out;
		}
		$registry = WP_Block_Type_Registry::get_instance()->get_all_registered();
		if ( ! is_array( $registry ) ) {
			return $out;
		}

		$wanted = array();
		if ( 'all' === $mode ) {
			$wanted = array_keys( $registry );
		} else {
			// The page's own types first: they are the ones a change will touch. Then the set a
			// layout request normally needs, so "build a box with two columns" finds its types.
			$common = array(
				'core/paragraph',
				'core/heading',
				'core/list',
				'core/list-item',
				'core/quote',
				'core/image',
				'core/cover',
				'core/group',
				'core/columns',
				'core/column',
				'core/buttons',
				'core/button',
				'core/spacer',
				'core/separator',
				'core/details',
				'core/media-text',
				'core/table',
				'core/html',
				'core/shortcode',
				'core/block',
				'core/template-part',
				'core/pattern',
			);
			foreach ( array_merge( (array) $in_use, $common ) as $name ) {
				$name = (string) $name;
				if ( '' !== $name && isset( $registry[ $name ] ) && ! in_array( $name, $wanted, true ) ) {
					$wanted[] = $name;
				}
			}
		}

		$search = trim( (string) $search );
		$needle = '' !== $search ? ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $search, 'UTF-8' ) : strtolower( $search ) ) : '';
		$max    = ( 'all' === $mode ) ? 300 : 40;

		foreach ( $wanted as $name ) {
			$type = $registry[ $name ];
			if ( ! is_object( $type ) ) {
				continue;
			}
			$title = isset( $type->title ) ? (string) $type->title : '';
			if ( '' !== $needle ) {
				$hay = $name . ' ' . $title;
				$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $hay, 'UTF-8' ) : strtolower( $hay );
				if ( false === strpos( $hay, $needle ) ) {
					continue;
				}
			}
			$out['total']++;
			if ( count( $out['types'] ) >= $max ) {
				$out['capped'] = true;
				continue;
			}
			$out['types'][] = wi_gb_preset_block_type_spec( $type );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_gb_preset_patterns' ) ) {
	/**
	 * The patterns a host can drop in, name and title only.
	 *
	 * The pattern content itself is far too long for a chat turn and is not needed to name one:
	 * the block tools insert real blocks, a pattern is only a suggestion for the host.
	 *
	 * @param int $max How many to list.
	 * @return array{patterns:array<int,array>,total:int,capped:bool}
	 */
	function wi_gb_preset_patterns( $max = 60 ) {
		$out = array(
			'patterns' => array(),
			'total'    => 0,
			'capped'   => false,
		);
		if ( ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
			return $out;
		}
		$all = WP_Block_Patterns_Registry::get_instance()->get_all_registered();
		if ( ! is_array( $all ) ) {
			return $out;
		}
		$max = max( 1, (int) $max );
		foreach ( $all as $pattern ) {
			if ( ! is_array( $pattern ) || empty( $pattern['name'] ) ) {
				continue;
			}
			$out['total']++;
			if ( count( $out['patterns'] ) >= $max ) {
				$out['capped'] = true;
				continue;
			}
			$out['patterns'][] = array(
				'name'       => (string) $pattern['name'],
				'title'      => isset( $pattern['title'] ) ? (string) $pattern['title'] : '',
				'categories' => isset( $pattern['categories'] ) && is_array( $pattern['categories'] ) ? array_values( array_map( 'strval', $pattern['categories'] ) ) : array(),
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_page_presets' ) ) {
	/**
	 * Everything the block tools need to know about this site and this page, in one payload.
	 *
	 * @param int   $pid  Page id.
	 * @param array $opts block_types (page|all), search, fresh.
	 * @return array<string,mixed>
	 */
	function wi_gb_page_presets( $pid, $opts = array() ) {
		$pid  = (int) $pid;
		$opts = is_array( $opts ) ? $opts : array();
		$post = $pid > 0 ? get_post( $pid ) : null;
		if ( ! $post ) {
			return array( 'found' => false );
		}

		$mode   = ( isset( $opts['block_types'] ) && 'all' === (string) $opts['block_types'] ) ? 'all' : 'page';
		$search = isset( $opts['search'] ) ? (string) $opts['search'] : '';
		$fresh  = ! empty( $opts['fresh'] );

		$settings = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings() : array();
		$settings = is_array( $settings ) ? $settings : array();

		// One cache entry per page, theme, WordPress version and settings state. A changed palette
		// or a theme update makes a different key, so a stale payload is never served.
		$key = 'wi_gb_presets_' . md5(
			implode(
				'|',
				array(
					(string) $pid,
					(string) $post->post_modified_gmt,
					(string) get_stylesheet(),
					(string) wp_get_theme()->get( 'Version' ),
					(string) get_bloginfo( 'version' ),
					(string) get_locale(),
					$mode,
					$search,
					(string) md5( (string) wp_json_encode( $settings ) ),
				)
			)
		);

		if ( ! $fresh ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}
		// Only the plain reading is cached. A search term or "all" would create one transient row
		// per query, and an arbitrary term from a chat turn must not grow the options table.
		$cacheable = ( 'page' === $mode && '' === $search );

		$theme = wp_get_theme();
		$editor = array();
		if ( function_exists( 'wi_page_editor' ) ) {
			$editor = wi_page_editor( $pid );
		}
		$abilities = array();
		if ( function_exists( 'wi_editor_ability_list' ) && ! empty( $editor['key'] ) ) {
			$abilities = wi_editor_ability_list( (string) $editor['key'], $search );
		}

		// The types that stand on this page, so the page's own schemas come first.
		$in_use = array();
		if ( function_exists( 'wi_gb_flatten_blocks' ) ) {
			foreach ( (array) wi_gb_flatten_blocks( (string) $post->post_content, array( 'full' => true ) ) as $block ) {
				if ( is_array( $block ) && ! empty( $block['name'] ) ) {
					$in_use[] = (string) $block['name'];
				}
			}
			$in_use = array_values( array_unique( $in_use ) );
		}
		$types = wi_gb_preset_block_types( $mode, $in_use, $search );

		$layout = isset( $settings['layout'] ) && is_array( $settings['layout'] ) ? $settings['layout'] : array();

		$payload = array(
			'found'              => true,
			'page_id'            => $pid,
			'page_title'         => (string) $post->post_title,
			'page_url'           => (string) get_permalink( $pid ),
			'editor'             => $editor,
			'editor_abilities'   => $abilities,
			'theme'              => array(
				'name'       => (string) $theme->get( 'Name' ),
				'version'    => (string) $theme->get( 'Version' ),
				'stylesheet' => (string) get_stylesheet(),
				'block_theme' => function_exists( 'wp_is_block_theme' ) ? (bool) wp_is_block_theme() : false,
			),
			'layout'             => array(
				'contentSize' => isset( $layout['contentSize'] ) ? (string) $layout['contentSize'] : '',
				'wideSize'    => isset( $layout['wideSize'] ) ? (string) $layout['wideSize'] : '',
			),
			'colors'             => wi_gb_preset_list( $settings, 'color', 'palette', 'color' ),
			'font_sizes'         => wi_gb_preset_list( $settings, 'typography', 'fontSizes', 'size' ),
			'font_families'      => wi_gb_preset_list( $settings, 'typography', 'fontFamilies', 'fontFamily' ),
			'spacing_sizes'      => wi_gb_preset_list( $settings, 'spacing', 'spacingSizes', 'size' ),
			'block_types'        => $types['types'],
			'block_types_total'  => $types['total'],
			'block_types_capped' => $types['capped'],
			'patterns'           => array(),
			'patterns_total'     => 0,
			'patterns_capped'    => false,
			'block_types_in_use' => $in_use,
			'cached'             => false,
		);

		// Patterns are only patterns (a suggestion), so they ride along once and only in the
		// unfiltered reading; a search for block types would otherwise hide them silently.
		if ( '' === $search ) {
			$patterns                    = wi_gb_preset_patterns( 60 );
			$payload['patterns']         = $patterns['patterns'];
			$payload['patterns_total']   = $patterns['total'];
			$payload['patterns_capped']  = $patterns['capped'];
		}

		if ( $cacheable ) {
			set_transient( $key, $payload, HOUR_IN_SECONDS );
		}
		return $payload;
	}
}
