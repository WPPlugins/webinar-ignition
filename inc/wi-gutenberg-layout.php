<?php
/**
 * Atomic block work on one campaign page: the engine behind wi_reg_page_layout
 * (Tobias 2026-11-07, phase G2).
 *
 * Why one tool instead of many: a rebuild is a plan, not a conversation. Three changes in
 * three calls means three writes, three chances for a half-done page and three round trips
 * for the agent. Here every operation is applied to a in-memory copy of the block tree, the
 * whole plan is validated, and then the page is written exactly once.
 *
 * Rules this file keeps:
 *  - Nothing is written unless every operation succeeded. A failure names the operation
 *    index and the path, and the page stays untouched.
 *  - dry_run returns the same diff without writing.
 *  - After a write the page is read back from the database and the diff must still hold.
 *  - The old markup of every touched block travels in the answer, so a change can be undone.
 *  - Caps: 40 operations, 20000 characters of new markup.
 *  - An attribute is only written when this file knows how WordPress prints it. Everything
 *    else is refused with the reason and the door, never stored half valid.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_gb_layout_limits' ) ) {
	/**
	 * The hard caps of one call.
	 *
	 * @return array<string,int>
	 */
	function wi_gb_layout_limits() {
		return array(
			'operations'    => 40,
			'chars'         => 20000,
			'before_total'  => 20000,
			'before_each'   => 1500,
			'backup_keep'   => 3,
			'backup_chars'  => 100000,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_error' ) ) {
	/**
	 * The failure shape of this file: ok false, code, message, and where it happened.
	 *
	 * @param string $code    Machine readable reason.
	 * @param string $message Human readable sentence.
	 * @param array  $extra   Index and path of the failing operation.
	 * @return array
	 */
	function wi_gb_layout_error( $code, $message, $extra = array() ) {
		return array_merge(
			array(
				'ok'    => false,
				'code'  => (string) $code,
				'error' => (string) $message,
			),
			is_array( $extra ) ? $extra : array()
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_path' ) ) {
	/**
	 * Parse a dot path ("4.0.0.1") into indices. An empty string is the document root.
	 *
	 * @param mixed $path Raw path.
	 * @return array|null List of ints, or null when the path is not a path.
	 */
	function wi_gb_layout_path( $path ) {
		if ( ! is_scalar( $path ) ) {
			return null;
		}
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return array();
		}
		if ( ! preg_match( '/^\d+(?:\.\d+)*$/', $path ) ) {
			return null;
		}
		return array_map( 'intval', explode( '.', $path ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_node' ) ) {
	/**
	 * Block at a path, read only.
	 *
	 * @param array $blocks Parsed blocks.
	 * @param array $path   Indices.
	 * @return array|null
	 */
	function wi_gb_layout_node( $blocks, $path ) {
		if ( ! function_exists( 'wi_gb_block_at' ) ) {
			return null;
		}
		$node = wi_gb_block_at( $blocks, $path );
		return is_array( $node ) ? $node : null;
	}
}

if ( ! function_exists( 'wi_gb_layout_replace_at' ) ) {
	/**
	 * Replace the block at a path inside a tree, in place.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $node   New block.
	 * @param int   $depth  Recursion depth.
	 * @return bool True when the slot existed and was replaced.
	 */
	function wi_gb_layout_replace_at( &$blocks, $path, $node, $depth = 0 ) {
		if ( ! is_array( $blocks ) || empty( $path ) ) {
			return false;
		}
		$idx = (int) $path[ $depth ];
		if ( ! isset( $blocks[ $idx ] ) || ! is_array( $blocks[ $idx ] ) ) {
			return false;
		}
		if ( count( $path ) - 1 === $depth ) {
			$blocks[ $idx ] = $node;
			return true;
		}
		if ( empty( $blocks[ $idx ]['innerBlocks'] ) || ! is_array( $blocks[ $idx ]['innerBlocks'] ) ) {
			return false;
		}
		return wi_gb_layout_replace_at( $blocks[ $idx ]['innerBlocks'], $path, $node, $depth + 1 );
	}
}

if ( ! function_exists( 'wi_gb_layout_child_count' ) ) {
	/**
	 * Number of real child blocks (freeform whitespace does not count).
	 *
	 * @param array $block Block.
	 * @return int
	 */
	function wi_gb_layout_child_count( $block ) {
		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return 0;
		}
		$count = 0;
		foreach ( $block['innerBlocks'] as $child ) {
			if ( is_array( $child ) && ! empty( $child['blockName'] ) ) {
				$count++;
			}
		}
		return $count;
	}
}

if ( ! function_exists( 'wi_gb_layout_edges' ) ) {
	/**
	 * Split block markup into its outer tag, its body and its closing tag.
	 *
	 * @param string $html Block innerHTML.
	 * @return array{lead:string,open:string,tag:string,body:string,close:string,trail:string}|null
	 */
	function wi_gb_layout_edges( $html ) {
		$html = (string) $html;
		if ( ! preg_match( '/^(\s*)(<([a-zA-Z][a-zA-Z0-9]*)([^>]*)>)/', $html, $open ) ) {
			return null;
		}
		if ( ! preg_match( '/(<\/[a-zA-Z][a-zA-Z0-9]*>)(\s*)$/', $html, $close ) ) {
			return null;
		}
		$open_len  = strlen( $open[2] );
		$close_len = strlen( $close[1] );
		$lead_len  = strlen( $open[1] );
		$body_len  = strlen( $html ) - $lead_len - $open_len - $close_len - strlen( $close[2] );
		if ( $body_len < 0 || substr( $close[1], 2, -1 ) !== $open[3] ) {
			return null;
		}
		return array(
			'lead'  => $open[1],
			'open'  => $open[2],
			'tag'   => $open[3],
			'body'  => substr( $html, $lead_len + $open_len, $body_len ),
			'close' => $close[1],
			'trail' => $close[2],
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_set_markup' ) ) {
	/**
	 * Write new markup into a block, innerContent included.
	 *
	 * parse_blocks() puts the visible content into innerHTML, serialize_blocks() reads
	 * innerContent. Both must carry the change. For a container the change only lives in the
	 * first (opening tag) and last (closing tag) text piece, so exactly those are rewritten
	 * and every null placeholder (one per child) stays where it is.
	 *
	 * @param array  $block   Block (by ref).
	 * @param string $html    New innerHTML with the same outer structure.
	 * @param string $old_open  The current opening tag.
	 * @param string $new_open  The new opening tag.
	 * @param string $old_close The current closing tag.
	 * @param string $new_close The new closing tag.
	 * @return bool
	 */
	function wi_gb_layout_set_markup( &$block, $html, $old_open, $new_open, $old_close, $new_close ) {
		$block['innerHTML'] = (string) $html;
		$inner              = ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) ? $block['innerContent'] : null;
		if ( null === $inner ) {
			$block['innerContent'] = array( (string) $html );
			return true;
		}
		$has_null = false;
		foreach ( $inner as $piece ) {
			if ( null === $piece ) {
				$has_null = true;
				break;
			}
		}
		if ( ! $has_null ) {
			$block['innerContent'] = array( (string) $html );
			return true;
		}
		if ( wi_gb_layout_child_count( $block ) < 1 ) {
			// Placeholders without children: nothing this file can repair.
			return false;
		}
		$first = null;
		$last  = null;
		foreach ( $inner as $i => $piece ) {
			if ( null !== $piece ) {
				if ( null === $first ) {
					$first = $i;
				}
				$last = $i;
			}
		}
		if ( null === $first || null === $last ) {
			return false;
		}
		if ( $old_open !== $new_open ) {
			$inner[ $first ] = preg_replace_callback(
				'/^(\s*)<[a-zA-Z][a-zA-Z0-9]*[^>]*>/',
				static function ( $m ) use ( $new_open ) {
					return $m[1] . $new_open;
				},
				(string) $inner[ $first ],
				1
			);
		}
		if ( $old_close !== $new_close ) {
			$inner[ $last ] = preg_replace_callback(
				'/<\/[a-zA-Z][a-zA-Z0-9]*>(\s*)$/',
				static function ( $m ) use ( $new_close ) {
					return $new_close . $m[1];
				},
				(string) $inner[ $last ],
				1
			);
		}
		$block['innerContent'] = $inner;
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_tag_attr' ) ) {
	/**
	 * Set, replace or remove one attribute on ONE opening tag.
	 *
	 * A value of null removes the attribute. A new attribute is appended at the end, which is
	 * where WordPress itself prints `id` (measured on staging 2026-11-07: a saved column tag
	 * reads class, style, then id).
	 *
	 * @param string            $open  Opening tag, e.g. `<p class="x">`.
	 * @param string            $name  Attribute name.
	 * @param string|bool|null  $value Value, or null to remove.
	 * @return string|null Null when the tag cannot be parsed.
	 */
	function wi_gb_layout_tag_attr( $open, $name, $value ) {
		$open = (string) $open;
		$name = (string) $name;
		if ( '' === $name || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_:.-]*$/', $name ) ) {
			return null;
		}
		if ( ! preg_match( '/^\s*<[a-zA-Z][a-zA-Z0-9]*(\s[^>]*)?>$/', $open ) ) {
			return null;
		}
		$quoted = preg_quote( $name, '#' );
		if ( null === $value ) {
			$out = preg_replace( '#\s+' . $quoted . '\s*=\s*"[^"]*"#i', '', $open, 1, $count );
			if ( $count < 1 ) {
				$out = preg_replace( '#\s+' . $quoted . '\s*=\s*\'[^\']*\'#i', '', $open, 1, $count );
			}
			return (string) $out;
		}
		$esc  = esc_attr( (string) $value );
		$out  = preg_replace_callback(
			'#(\s' . $quoted . '\s*=\s*)("[^"]*"|\'[^\']*\')#i',
			static function () use ( $name, $esc ) {
				return ' ' . $name . '="' . $esc . '"';
			},
			$open,
			1,
			$count
		);
		if ( $count > 0 ) {
			return (string) $out;
		}
		// A self-closing tag takes the new attribute BEFORE the slash: `<img src="a"/>` becomes
		// `<img src="a" alt="Team"/>`, never `<img src="a"/ alt="Team">` (Gutenberg writes image
		// tags closed like that, and an attribute behind the slash is not the same markup).
		if ( preg_match( '#\s*/>$#', $open ) ) {
			$out = preg_replace( '#\s*/>$#', ' ' . $name . '="' . $esc . '"/>', $open, 1, $count );
			return (string) $out;
		}
		$out = preg_replace( '#\s*>$#', ' ' . $name . '="' . $esc . '">', $open, 1, $count );
		return (string) $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_tag_attr_value' ) ) {
	/**
	 * Read one attribute from one opening tag.
	 *
	 * @param string $open Opening tag.
	 * @param string $name Attribute name.
	 * @return string|null Null when absent.
	 */
	function wi_gb_layout_tag_attr_value( $open, $name ) {
		$quoted = preg_quote( (string) $name, '#' );
		if ( preg_match( '#\s' . $quoted . '\s*=\s*"([^"]*)"#i', (string) $open, $m ) ) {
			return html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		if ( preg_match( '#\s' . $quoted . '\s*=\s*\'([^\']*)\'#i', (string) $open, $m ) ) {
			return html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return null;
	}
}

if ( ! function_exists( 'wi_gb_layout_class_edit' ) ) {
	/**
	 * Add or remove one class on one opening tag, at the place WordPress prints it.
	 *
	 * WordPress prints a custom class after its own layout classes and before the classes the
	 * style supports add (measured on staging 2026-11-07: a saved paragraph reads
	 * `has-text-align-center wi-font-bold has-xx-large-font-size`). So the new class goes in
	 * front of the first `has-` class that is not an alignment class.
	 *
	 * @param string $open    Opening tag.
	 * @param string $class   Class name.
	 * @param bool   $remove  True removes it, false adds it.
	 * @return string|null
	 */
	function wi_gb_layout_class_edit( $open, $class, $remove = false ) {
		$class = trim( (string) $class );
		if ( '' === $class || ! preg_match( '/^[A-Za-z0-9_-]+$/', $class ) ) {
			return null;
		}
		$current = wi_gb_layout_tag_attr_value( $open, 'class' );
		$list    = ( null === $current || '' === trim( $current ) ) ? array() : preg_split( '/\s+/', trim( $current ) );
		$list    = is_array( $list ) ? array_values( array_filter( $list, 'strlen' ) ) : array();
		$at      = array_search( $class, $list, true );
		if ( $remove ) {
			if ( false === $at ) {
				return $open;
			}
			unset( $list[ $at ] );
			$list = array_values( $list );
			if ( empty( $list ) ) {
				return wi_gb_layout_tag_attr( $open, 'class', null );
			}
			return wi_gb_layout_tag_attr( $open, 'class', implode( ' ', $list ) );
		}
		if ( false !== $at ) {
			return $open;
		}
		$insert = count( $list );
		foreach ( $list as $i => $existing ) {
			if ( 0 === strpos( $existing, 'has-' ) && 0 !== strpos( $existing, 'has-text-align-' ) ) {
				$insert = $i;
				break;
			}
		}
		array_splice( $list, $insert, 0, array( $class ) );
		return wi_gb_layout_tag_attr( $open, 'class', implode( ' ', $list ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_patch_first_tag' ) ) {
	/**
	 * Rewrite the FIRST occurrence of one tag inside markup (a link inside a button, an image
	 * inside a figure).
	 *
	 * @param string $html  Markup.
	 * @param string $tag   Tag name, e.g. "a" or "img".
	 * @param array  $attrs Attribute name => value (null removes).
	 * @return string|null Null when the tag is absent.
	 */
	function wi_gb_layout_patch_first_tag( $html, $tag, $attrs ) {
		$pattern = '#<' . preg_quote( (string) $tag, '#' ) . '\b[^>]*>#i';
		if ( ! preg_match( $pattern, (string) $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$open = $m[0][0];
		foreach ( (array) $attrs as $name => $value ) {
			$next = wi_gb_layout_tag_attr( $open, (string) $name, $value );
			if ( null === $next ) {
				return null;
			}
			$open = $next;
		}
		return substr( (string) $html, 0, $m[0][1] ) . $open . substr( (string) $html, $m[0][1] + strlen( $m[0][0] ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_first_tag_open' ) ) {
	/**
	 * Read the first occurrence of one tag, with its offset.
	 *
	 * @param string $html Markup.
	 * @param string $tag  Tag name.
	 * @return array{0:string,1:int}|null Tag text and offset.
	 */
	function wi_gb_layout_first_tag_open( $html, $tag ) {
		$pattern = '#<' . preg_quote( (string) $tag, '#' ) . '\b[^>]*>#i';
		if ( ! preg_match( $pattern, (string) $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		return array( (string) $m[0][0], (int) $m[0][1] );
	}
}

if ( ! function_exists( 'wi_gb_layout_type_attributes' ) ) {
	/**
	 * The declared attribute schema of one registered block type.
	 *
	 * @param string $name Block name.
	 * @return array<string,mixed> Empty when the type is not registered.
	 */
	function wi_gb_layout_type_attributes( $name ) {
		if ( ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return array();
		}
		$type = WP_Block_Type_Registry::get_instance()->get_registered( (string) $name );
		if ( ! is_object( $type ) || ! is_array( $type->attributes ) ) {
			return array();
		}
		return $type->attributes;
	}
}

if ( ! function_exists( 'wi_gb_layout_attribute_writer' ) ) {
	/**
	 * How this file can write ONE attribute, and whether it can write it at all.
	 *
	 * The list is deliberately short. An attribute is only accepted when the markup WordPress
	 * would save for it is known here; everything else would open the block with "unexpected or
	 * invalid content", which is the one outcome this phase must never produce.
	 *
	 * @param string $name  Block name.
	 * @param string $key   Attribute key.
	 * @param array  $spec  Declared schema of the attribute (empty for global attributes).
	 * @return string One of: json, anchor, class, level, link, source, style, unknown.
	 */
	function wi_gb_layout_attribute_writer( $name, $key, $spec ) {
		$key = (string) $key;
		if ( in_array( $key, array( 'metadata', 'lock', 'templateLock' ), true ) ) {
			// Stored in the comment only, never printed into the markup.
			return 'json';
		}
		if ( 'anchor' === $key ) {
			return 'anchor';
		}
		if ( 'className' === $key ) {
			return 'class';
		}
		if ( 'level' === $key && 'core/heading' === (string) $name ) {
			return 'level';
		}
		if ( in_array( $key, array( 'url', 'linkTarget', 'rel' ), true ) && 'core/button' === (string) $name ) {
			return 'link';
		}
		if ( ! is_array( $spec ) || empty( $spec ) ) {
			return 'unknown';
		}
		if ( ! empty( $spec['source'] ) ) {
			return 'source';
		}
		return 'style';
	}
}

if ( ! function_exists( 'wi_gb_layout_validate_attributes' ) ) {
	/**
	 * Check an attribute map against the block type schema before anything is written.
	 *
	 * Unknown keys are refused (the whole call, nothing written), values are type checked and
	 * enums are honoured. A known key that this file cannot print is refused with the reason
	 * and the door, never stored.
	 *
	 * @param string $name  Block name.
	 * @param mixed  $attrs Attribute map from the operation.
	 * @return array{ok:bool,error?:string,code?:string,refused?:string[]}
	 */
	function wi_gb_layout_validate_attributes( $name, $attrs ) {
		$schema = wi_gb_layout_type_attributes( $name );
		if ( empty( $schema ) && ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return wi_gb_layout_error( 'no_registry', 'The block registry is not available on this site, so no attribute can be checked.' );
		}
		if ( empty( $schema ) ) {
			return wi_gb_layout_error( 'unknown_block', sprintf( '"%s" is not a registered block type on this site.', $name ) );
		}
		if ( ! is_array( $attrs ) || empty( $attrs ) ) {
			return wi_gb_layout_error( 'invalid_value', 'attributes: expected a non-empty object like {"anchor":"pricing"}.' );
		}
		$globals = array(
			'anchor'      => array( 'type' => 'string' ),
			'className'   => array( 'type' => 'string' ),
			'metadata'    => array( 'type' => 'object' ),
			'lock'        => array( 'type' => 'object' ),
			'templateLock' => array( 'type' => array( 'string', 'boolean' ) ),
		);
		$refused = array();
		foreach ( $attrs as $key => $value ) {
			$key  = (string) $key;
			$spec = isset( $schema[ $key ] ) ? $schema[ $key ] : ( isset( $globals[ $key ] ) ? $globals[ $key ] : null );
			if ( null === $spec ) {
				$known = array_keys( $schema );
				sort( $known );
				return wi_gb_layout_error(
					'unknown_attribute',
					sprintf(
						'attributes.%s: "%s" does not exist on %s. Known attributes: %s. Nothing was written.',
						$key,
						$key,
						$name,
						empty( $known ) ? '(none)' : implode( ', ', array_slice( $known, 0, 30 ) )
					)
				);
			}
			$writer = wi_gb_layout_attribute_writer( $name, $key, $spec );
			if ( 'unknown' === $writer ) {
				return wi_gb_layout_error(
					'unknown_attribute',
					sprintf( 'attributes.%s: "%s" is not an attribute of %s. Nothing was written.', $key, $key, $name )
				);
			}
			if ( 'source' === $writer ) {
				return wi_gb_layout_error(
					'source_attribute',
					sprintf(
						'attributes.%s: on %s this value is read from the block markup itself, not from an attribute. Use set_text or set_link for it. Nothing was written.',
						$key,
						$name
					)
				);
			}
			if ( 'style' === $writer ) {
				return wi_gb_layout_error(
					'needs_style_phase',
					sprintf(
						'attributes.%s: "%s" needs the classes WordPress prints for %s, so it is not merged as a raw attribute. Use the set_style operation for it (colour, background, font size, font family, alignment, spacing); preserved here: anchor, className, metadata, lock%s. Nothing was written.',
						$key,
						$key,
						$name,
						( 'core/heading' === $name ? ', level' : '' )
					)
				);
			}
			$type_error = wi_gb_layout_value_type_error( $key, $value, $spec );
			if ( '' !== $type_error ) {
				return wi_gb_layout_error( 'invalid_value', 'attributes.' . $key . ': ' . $type_error . ' Nothing was written.' );
			}
			if ( 'level' === $writer ) {
				$level = (int) $value;
				if ( $level < 1 || $level > 6 ) {
					return wi_gb_layout_error( 'invalid_value', 'attributes.level: expected 1 to 6 (the heading tag). Nothing was written.' );
				}
			}
			if ( ! empty( $spec['enum'] ) && is_array( $spec['enum'] ) ) {
				$allowed = array_map( 'strval', $spec['enum'] );
				$given   = is_scalar( $value ) ? (string) $value : '';
				if ( '' !== $given && ! in_array( $given, $allowed, true ) ) {
					return wi_gb_layout_error(
						'invalid_value',
						sprintf( 'attributes.%s: expected one of %s. Nothing was written.', $key, implode( ', ', array_slice( $allowed, 0, 25 ) ) )
					);
				}
			}
			$refused[ $key ] = $writer;
		}
		return array(
			'ok'      => true,
			'writers' => $refused,
			'schema'  => $schema,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_value_type_error' ) ) {
	/**
	 * Type check one attribute value against its declared type.
	 *
	 * @param string $key   Attribute key (for the message).
	 * @param mixed  $value Value.
	 * @param array  $spec  Declared schema.
	 * @return string Empty when the value fits, else the expected shape.
	 */
	function wi_gb_layout_value_type_error( $key, $value, $spec ) {
		$type = isset( $spec['type'] ) ? $spec['type'] : 'string';
		$list = is_array( $type ) ? array_map( 'strval', $type ) : array( (string) $type );
		$ok   = false;
		foreach ( $list as $one ) {
			switch ( $one ) {
				case 'string':
					$ok = is_string( $value ) || is_numeric( $value );
					break;
				case 'integer':
					$ok = is_int( $value ) || ( is_string( $value ) && preg_match( '/^-?\d+$/', $value ) );
					break;
				case 'number':
					$ok = is_int( $value ) || is_float( $value ) || ( is_string( $value ) && is_numeric( $value ) );
					break;
				case 'boolean':
					$ok = is_bool( $value ) || in_array( $value, array( 0, 1, '0', '1' ), true );
					break;
				case 'array':
					$ok = is_array( $value ) && ( array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) );
					break;
				case 'object':
					$ok = is_array( $value ) && ( array() === $value || array_keys( $value ) !== range( 0, count( $value ) - 1 ) );
					break;
				case 'null':
					$ok = ( null === $value || '' === $value );
					break;
			}
			if ( $ok ) {
				break;
			}
		}
		if ( $ok ) {
			return '';
		}
		return sprintf( 'expected %s (got %s).', implode( ' or ', $list ), is_scalar( $value ) ? gettype( $value ) : gettype( $value ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_set_root_markup' ) ) {
	/**
	 * Apply a new opening and closing tag to a block and keep innerContent in step.
	 *
	 * @param array  $block     Block (by ref).
	 * @param string $new_open  New opening tag.
	 * @param string $new_close New closing tag.
	 * @return bool
	 */
	function wi_gb_layout_set_root_markup( &$block, $new_open, $new_close ) {
		$html  = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$edges = wi_gb_layout_edges( $html );
		if ( null === $edges ) {
			return false;
		}
		$new_html = $edges['lead'] . $new_open . $edges['body'] . $new_close . $edges['trail'];
		return wi_gb_layout_set_markup( $block, $new_html, $edges['open'], $new_open, $edges['close'], $new_close );
	}
}

if ( ! function_exists( 'wi_gb_layout_op_set_text' ) ) {
	/**
	 * set_text: replace the visible text of one leaf block and keep its style wrapper.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_set_text( &$blocks, $path, $op ) {
		$block = wi_gb_layout_node( $blocks, $path );
		if ( null === $block ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path. Read the page again with wi_reg_page_blocks and use a path from that answer.' );
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( '' === $name ) {
			return wi_gb_layout_error( 'not_addressable', 'This path holds free whitespace, not a block.' );
		}
		if ( wi_gb_layout_child_count( $block ) > 0 ) {
			return wi_gb_layout_error(
				'container_path',
				sprintf( 'This block is a container (%s) holding %d block(s); its text lives in the children. Change one child path instead, or use wrap/insert for the container.', $name, wi_gb_layout_child_count( $block ) )
			);
		}
		if ( ! array_key_exists( 'text', $op ) || ! is_scalar( $op['text'] ) ) {
			return wi_gb_layout_error( 'invalid_value', 'set_text: text is required.' );
		}
		$text = trim( wp_kses_post( (string) $op['text'] ) );
		if ( '' === $text ) {
			return wi_gb_layout_error( 'invalid_value', 'set_text: after sanitizing nothing would remain. Nothing was written.' );
		}
		$text    = wi_gb_text_to_html( $text, 'core/code' !== $name );
		// A button keeps its label between <a> and </a>; wi_gb_apply_text replaces exactly those
		// bytes, so a bold or spanned label would be flattened without a word. The paragraph
		// route refuses that (wi_gb_retext_keep_style); this one must too.
		if ( 'core/button' === $name ) {
			$inner = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			if ( preg_match( '#<a\b[^>]*>([\s\S]*?)</a>#i', $inner, $label ) ) {
				$before_tags = preg_match_all( '#<(?!br\b)(strong|b|em|i|span|code|mark|u|sub|sup)\b#i', $label[1] );
				$after_tags  = preg_match_all( '#<(?!br\b)(strong|b|em|i|span|code|mark|u|sub|sup)\b#i', (string) $text );
				if ( $before_tags > $after_tags ) {
					return wi_gb_layout_error(
						'formatting_would_be_lost',
						'core/button: the label carries its own formatting and plain text would drop it, so nothing was written. Send the new label with that formatting, or change the button in the editor.'
					);
				}
			}
		}
		$changed = wi_gb_apply_text( $block, $name, $text );
		if ( ! $changed ) {
			return wi_gb_layout_error(
				'formatting_would_be_lost',
				sprintf(
					'%s: this line carries its own formatting (bold, link, several spans) and plain text would drop it, so nothing was written. Send the new text with that formatting, or change only this block in the editor.',
					$name
				)
			);
		}
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_set_image' ) ) {
	/**
	 * set_image: swap the picture of a core/image block (url, id, alt, size, link).
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_set_image( &$blocks, $path, $op ) {
		$block = wi_gb_layout_node( $blocks, $path );
		if ( null === $block ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path.' );
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( 'core/image' !== $name ) {
			return wi_gb_layout_error( 'wrong_block', sprintf( 'set_image works on core/image, this is %s. For a cover or a media-text block change the child image block.', '' === $name ? 'a non-block path' : $name ) );
		}
		$inner = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$img   = wi_gb_layout_first_tag_open( $inner, 'img' );
		if ( null === $img ) {
			return wi_gb_layout_error( 'not_an_image', 'This core/image block has no <img> tag this writer can read, so nothing was changed.' );
		}
		// src and alt live in the markup, not in the block comment: read the CURRENT ones from
		// the tag. Otherwise an url swap would drop the alt text silently (wordpress keeps it).
		$current_alt = (string) wi_gb_layout_tag_attr_value( $img[0], 'alt' );

		$url        = ( isset( $op['url'] ) && is_scalar( $op['url'] ) ) ? trim( (string) $op['url'] ) : '';
		$alt_given  = array_key_exists( 'alt', $op );
		$alt        = $alt_given ? sanitize_text_field( (string) ( is_scalar( $op['alt'] ) ? $op['alt'] : '' ) ) : $current_alt;
		$id         = ( isset( $op['id'] ) && is_scalar( $op['id'] ) ) ? absint( $op['id'] ) : 0;
		$size_given = ( isset( $op['size'] ) && is_scalar( $op['size'] ) && '' !== trim( (string) $op['size'] ) );
		$link_given = ( isset( $op['link'] ) && is_scalar( $op['link'] ) && '' !== trim( (string) $op['link'] ) );
		if ( '' === $url && ! $alt_given && $id < 1 && ! $size_given && ! $link_given ) {
			return wi_gb_layout_error( 'invalid_value', 'set_image: pass url, or id/alt/size/link for the picture already there.' );
		}
		// An attachment id WITHOUT an url means "use this picture from the media library".
		if ( '' === $url && $id > 0 ) {
			$mime = (string) get_post_mime_type( $id );
			if ( 0 !== strpos( $mime, 'image/' ) ) {
				return wi_gb_layout_error( 'invalid_value', sprintf( 'set_image.id: %d is not an image in the media library.', $id ) );
			}
			$resolved = (string) wp_get_attachment_url( $id );
			if ( '' === $resolved ) {
				return wi_gb_layout_error( 'invalid_value', sprintf( 'set_image.id: attachment %d has no file url.', $id ) );
			}
			$url = $resolved;
		}
		if ( '' !== $url ) {
			if ( ! preg_match( '#^(?:https?:)?//#i', $url ) && 0 !== strpos( $url, '/' ) ) {
				return wi_gb_layout_error( 'invalid_value', 'set_image.url: expected an http(s) URL or a site path.' );
			}
			$url = (string) esc_url_raw( $url );
			if ( '' === $url ) {
				return wi_gb_layout_error( 'invalid_value', 'set_image.url: expected an http(s) URL.' );
			}
			if ( ! wi_gb_apply_image( $block, $url, $alt, $id ) ) {
				return wi_gb_layout_error( 'not_an_image', 'This core/image block has no <img src>, so nothing was changed.' );
			}
		} elseif ( $alt_given ) {
			$patched = wi_gb_layout_patch_first_tag( (string) $block['innerHTML'], 'img', array( 'alt' => $alt ) );
			if ( null === $patched ) {
				return wi_gb_layout_error( 'not_an_image', 'This core/image block has no <img> tag this writer can read.' );
			}
			$block['innerHTML']    = $patched;
			$block['innerContent'] = array( $patched );
		}
		// The `wp-image-{id}` class belongs to the attachment, exactly like the editor writes it.
		if ( $id > 0 ) {
			$tag = wi_gb_layout_first_tag_open( (string) $block['innerHTML'], 'img' );
			if ( null !== $tag ) {
				$open = $tag[0];
				$new  = preg_replace( '#\bwp-image-\d+#', 'wp-image-' . $id, $open, 1, $count );
				if ( 0 === (int) $count ) {
					$new = wi_gb_layout_class_edit( $open, 'wp-image-' . $id );
				}
				if ( null !== $new && $new !== $open ) {
					$html                  = substr( (string) $block['innerHTML'], 0, $tag[1] ) . $new . substr( (string) $block['innerHTML'], $tag[1] + strlen( $open ) );
					$block['innerHTML']    = $html;
					$block['innerContent'] = array( $html );
				}
			}
			$block['attrs']['id'] = $id;
		}
		// Optional size: the classes on the figure and the sizeSlug attribute go together.
		if ( $size_given ) {
			$slug  = sanitize_key( (string) $op['size'] );
			$sizes = function_exists( 'get_intermediate_image_sizes' ) ? get_intermediate_image_sizes() : array();
			$sizes[] = 'full';
			if ( ! in_array( $slug, $sizes, true ) ) {
				return wi_gb_layout_error( 'invalid_value', sprintf( 'set_image.size: "%s" is not a size of this site. Available: %s.', $slug, implode( ', ', array_slice( $sizes, 0, 12 ) ) ) );
			}
			$figure = wi_gb_layout_first_tag_open( (string) $block['innerHTML'], 'figure' );
			if ( null === $figure ) {
				return wi_gb_layout_error( 'not_an_image', 'This core/image block has no <figure> tag, so the size cannot be set here.' );
			}
			$open = $figure[0];
			$new  = preg_replace( '#\bsize-[a-zA-Z0-9_-]+#', 'size-' . $slug, $open, 1, $count );
			if ( 0 === (int) $count ) {
				$new = wi_gb_layout_class_edit( $open, 'size-' . $slug );
			}
			$html = substr( (string) $block['innerHTML'], 0, $figure[1] ) . $new . substr( (string) $block['innerHTML'], $figure[1] + strlen( $open ) );
			// A stored srcset/sizes pair would still describe the old size. WordPress rebuilds
			// both on render (wp_filter_content_tags), so they are dropped here.
			$clean = wi_gb_layout_patch_first_tag( $html, 'img', array( 'srcset' => null, 'sizes' => null ) );
			if ( null !== $clean ) {
				$html = $clean;
			}
			$block['innerHTML']         = $html;
			$block['innerContent']      = array( $html );
			$block['attrs']['sizeSlug'] = $slug;
		}
		// Optional link around the picture.
		if ( $link_given ) {
			$linked = wi_gb_layout_image_link( $block, (string) $op['link'], '', '' );
			if ( true !== $linked ) {
				return $linked;
			}
		}
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_image_link' ) ) {
	/**
	 * Wrap or re-point the picture of an image block.
	 *
	 * @param array  $block  Image block (by ref).
	 * @param string $url    Target URL, empty removes the link.
	 * @param string $target _blank or empty.
	 * @param string $rel    rel value or empty.
	 * @return true|array
	 */
	function wi_gb_layout_image_link( &$block, $url, $target, $rel ) {
		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$fig  = wi_gb_layout_edges( $html );
		if ( null === $fig ) {
			return wi_gb_layout_error( 'not_an_image', 'This image block has no outer tag this writer can read.' );
		}
		$body = $fig['body'];
		if ( '' === $url ) {
			// Remove: unwrap an anchor that carries only the picture.
			$body = preg_replace( '#<a\b[^>]*>\s*(<img\b[^>]*>)\s*</a>#i', '$1', $body, 1, $count );
			if ( 0 === (int) $count ) {
				$body = preg_replace( '#<a\b[^>]*>\s*(<img\b[^>]*>)\s*</a>#is', '$1', $body, 1, $count );
			}
			$block['innerHTML']          = $fig['lead'] . $fig['open'] . $body . $fig['close'] . $fig['trail'];
			$block['innerContent']       = array( $block['innerHTML'] );
			$block['attrs']['linkDestination'] = 'none';
			return true;
		}
		$url = (string) esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return wi_gb_layout_error( 'invalid_value', 'set_link.url: expected an http(s) URL or a site path.' );
		}
		$attrs = array( 'href' => $url );
		$attrs['target'] = ( '_blank' === (string) $target ) ? '_blank' : null;
		$attrs['rel']    = ( '' === (string) $rel ) ? null : sanitize_text_field( $rel );
		if ( preg_match( '#^\s*<a\b[^>]*>#i', $body ) ) {
			$patched = wi_gb_layout_patch_first_tag( $body, 'a', $attrs );
			if ( null === $patched ) {
				return wi_gb_layout_error( 'link_conflict', 'The link around this picture could not be read.' );
			}
			$body = $patched;
		} else {
			$img = wi_gb_layout_first_tag_open( $body, 'img' );
			if ( null === $img ) {
				return wi_gb_layout_error( 'not_an_image', 'This image block has no <img> tag this writer can read.' );
			}
			$anchor = '<a href="' . esc_attr( $url ) . '"';
			if ( ! empty( $attrs['target'] ) ) {
				$anchor .= ' target="' . esc_attr( $attrs['target'] ) . '"';
			}
			if ( ! empty( $attrs['rel'] ) ) {
				$anchor .= ' rel="' . esc_attr( $attrs['rel'] ) . '"';
			}
			$anchor .= '>';
			$body    = substr( $body, 0, $img[1] ) . $anchor . $img[0] . '</a>' . substr( $body, $img[1] + strlen( $img[0] ) );
		}
		$block['innerHTML']                = $fig['lead'] . $fig['open'] . $body . $fig['close'] . $fig['trail'];
		$block['innerContent']             = array( $block['innerHTML'] );
		// linkDestination is a plain attribute (it drives what save() prints), href, linkTarget
		// and rel are source attributes and stay in the markup only.
		$block['attrs']['linkDestination'] = 'custom';
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_set_attributes' ) ) {
	/**
	 * set_attributes: merge attributes the writer can print, and print them.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_set_attributes( &$blocks, $path, $op ) {
		$block = wi_gb_layout_node( $blocks, $path );
		if ( null === $block ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path.' );
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( '' === $name ) {
			return wi_gb_layout_error( 'not_addressable', 'This path holds free whitespace, not a block.' );
		}
		$check = wi_gb_layout_validate_attributes( $name, isset( $op['attributes'] ) ? $op['attributes'] : array() );
		if ( empty( $check['ok'] ) ) {
			return $check;
		}
		$block['attrs'] = ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) ? $block['attrs'] : array();
		foreach ( (array) $op['attributes'] as $key => $value ) {
			$key    = (string) $key;
			$writer = isset( $check['writers'][ $key ] ) ? (string) $check['writers'][ $key ] : 'json';
			$remove = ( null === $value || '' === $value );
			if ( 'json' === $writer ) {
				if ( $remove ) {
					unset( $block['attrs'][ $key ] );
				} else {
					$block['attrs'][ $key ] = $value;
				}
				continue;
			}
			$edges = wi_gb_layout_edges( isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '' );
			if ( null === $edges ) {
				return wi_gb_layout_error( 'no_markup', sprintf( '%s: this block has no readable outer tag, so its %s cannot be printed.', $name, $key ) );
			}
			if ( 'anchor' === $writer ) {
				$slug = $remove ? '' : sanitize_title( (string) $value );
				$open = wi_gb_layout_tag_attr( $edges['open'], 'id', ( '' === $slug ) ? null : $slug );
				if ( null === $open ) {
					return wi_gb_layout_error( 'no_markup', sprintf( '%s: the outer tag could not be rebuilt for anchor.', $name ) );
				}
				if ( '' === $slug ) {
					unset( $block['attrs']['anchor'] );
				} else {
					$block['attrs']['anchor'] = $slug;
				}
				if ( ! wi_gb_layout_set_root_markup( $block, $open, $edges['close'] ) ) {
					return wi_gb_layout_error( 'no_markup', sprintf( '%s: anchor could not be printed into the markup.', $name ) );
				}
				continue;
			}
			if ( 'class' === $writer ) {
				$open  = $edges['open'];
				$old   = isset( $block['attrs']['className'] ) ? (string) $block['attrs']['className'] : '';
				$drop  = '' === trim( $old ) ? array() : array_values( array_filter( preg_split( '/\s+/', trim( $old ) ), 'strlen' ) );
				$wanted = $remove ? array() : array_values( array_filter( preg_split( '/\s+/', trim( (string) $value ) ), 'strlen' ) );
				foreach ( $drop as $one ) {
					$open = wi_gb_layout_class_edit( $open, $one, true );
				}
				foreach ( $wanted as $one ) {
					$open = wi_gb_layout_class_edit( $open, $one );
				}
				if ( null === $open ) {
					return wi_gb_layout_error( 'invalid_value', 'attributes.className: expected space separated class names made of letters, digits, - and _.' );
				}
				if ( $remove ) {
					unset( $block['attrs']['className'] );
				} else {
					$block['attrs']['className'] = trim( (string) $value );
				}
				if ( ! wi_gb_layout_set_root_markup( $block, $open, $edges['close'] ) ) {
					return wi_gb_layout_error( 'no_markup', sprintf( '%s: className could not be printed into the markup.', $name ) );
				}
				continue;
			}
			if ( 'level' === $writer ) {
				$level = (int) $value;
				$open  = preg_replace( '#^(\s*)<h[1-6]#', '${1}<h' . $level, $edges['open'], 1 );
				$close = preg_replace( '#</h[1-6]>(\s*)$#', '</h' . $level . '>${1}', $edges['close'], 1 );
				$block['attrs']['level'] = $level;
				if ( ! wi_gb_layout_set_root_markup( $block, $open, $close ) ) {
					return wi_gb_layout_error( 'no_markup', sprintf( '%s: the heading level could not be printed into the markup.', $name ) );
				}
				continue;
			}
			if ( 'link' === $writer ) {
				// The attribute key is NOT the markup attribute: url lives in `href`, linkTarget in
				// `target`. Writing `<a url="...">` would leave the link where it was and add an
				// attribute WordPress never writes (and the editor would report invalid content).
				$markup_attr = array(
					'url'        => 'href',
					'linkTarget' => 'target',
					'rel'        => 'rel',
				);
				$target_name = isset( $markup_attr[ $key ] ) ? $markup_attr[ $key ] : '';
				$markup_value = $remove ? null : $value;
				if ( 'href' === $target_name && ! $remove ) {
					$raw = (string) $value;
					if ( ! preg_match( '#^(?:https?:)?//#i', $raw ) && 0 !== strpos( $raw, '/' ) && 0 !== strpos( $raw, '#' ) && 0 !== strpos( $raw, 'mailto:' ) ) {
						return wi_gb_layout_error( 'invalid_value', 'attributes.url: expected an http(s) URL, a site path or an anchor like #pricing.' );
					}
					$markup_value = (string) esc_url_raw( $raw );
					if ( '' === $markup_value ) {
						return wi_gb_layout_error( 'invalid_value', 'attributes.url: expected an http(s) URL.' );
					}
				}
				if ( 'target' === $target_name && ! $remove ) {
					$markup_value = ( '_blank' === (string) $value ) ? '_blank' : null;
				}
				$patched = wi_gb_layout_patch_first_tag( (string) $block['innerHTML'], 'a', array( $target_name => $markup_value ) );
				if ( null === $patched ) {
					return wi_gb_layout_error( 'link_missing', sprintf( '%s has no link to set %s on. Use set_link to create one.', $name, $key ) );
				}
				$block['innerHTML']    = $patched;
				$block['innerContent'] = array( $patched );
			}
		}
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_set_link' ) ) {
	/**
	 * set_link: give a button, an image, or one line of text a real link.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_set_link( &$blocks, $path, $op ) {
		$block = wi_gb_layout_node( $blocks, $path );
		if ( null === $block ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path.' );
		}
		$name   = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$remove = ! empty( $op['remove'] );
		$url    = isset( $op['url'] ) && is_scalar( $op['url'] ) ? trim( (string) $op['url'] ) : '';
		$target = isset( $op['target'] ) && is_scalar( $op['target'] ) ? trim( (string) $op['target'] ) : '';
		$rel    = isset( $op['rel'] ) && is_scalar( $op['rel'] ) ? trim( (string) $op['rel'] ) : '';
		// target and rel are written as they come: "_blank" opens a new tab, an empty value takes
		// the attribute away. A link has exactly href, target and rel, so the op is the state.
		$link_attrs = array();
		if ( ! $remove ) {
			if ( '' === $url ) {
				return wi_gb_layout_error( 'invalid_value', 'set_link: url is required (or remove:true to take the link away).' );
			}
			if ( ! preg_match( '#^(?:https?:)?//#i', $url ) && 0 !== strpos( $url, '/' ) && 0 !== strpos( $url, '#' ) && 0 !== strpos( $url, 'mailto:' ) ) {
				return wi_gb_layout_error( 'invalid_value', 'set_link.url: expected an http(s) URL, a site path or an anchor like #pricing.' );
			}
			$url = (string) esc_url_raw( $url );
			if ( '' === $url ) {
				return wi_gb_layout_error( 'invalid_value', 'set_link.url: expected an http(s) URL.' );
			}
		}
		if ( 'core/image' === $name ) {
			$res = wi_gb_layout_image_link( $block, $remove ? '' : $url, $target, $rel );
			if ( true !== $res ) {
				return $res;
			}
			if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
				return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
			}
			return true;
		}
		if ( 'core/button' === $name ) {
			$html  = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			$attrs = $remove
				? array( 'href' => null, 'target' => null, 'rel' => null )
				: array(
					'href'   => $url,
					'target' => ( '_blank' === $target ) ? '_blank' : null,
					'rel'    => ( '' === $rel ) ? null : sanitize_text_field( $rel ),
				);
			$patched = wi_gb_layout_patch_first_tag( $html, 'a', $attrs );
			if ( null === $patched ) {
				return wi_gb_layout_error( 'link_missing', 'This button has no <a> tag this writer can read.' );
			}
			$block['innerHTML']    = $patched;
			$block['innerContent'] = array( $patched );
			// url, linkTarget and rel are `source: attribute` on core/button: their truth is the
			// <a> tag, and WordPress never prints them into the block comment. Only the markup is
			// written here; wi_gb_layout_attrs_canonical() keeps the comment clean afterwards.
			if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
				return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
			}
			return true;
		}
		// One line of text: the anchor sits inside the text block, the block itself stays.
		$text_blocks = array( 'core/paragraph', 'core/heading', 'core/list-item', 'core/quote' );
		if ( ! in_array( $name, $text_blocks, true ) ) {
			return wi_gb_layout_error(
				'wrong_block',
				sprintf( 'set_link works on core/button, core/image, %s. This is %s: use set_attributes for its own url field, or put the link on the text inside it.', implode( ', ', $text_blocks ), '' === $name ? 'a non-block path' : $name )
			);
		}
		if ( wi_gb_layout_child_count( $block ) > 0 ) {
			return wi_gb_layout_error( 'container_path', sprintf( 'This block is a container (%s); its text lives in the children. Put the link on a child path.', $name ) );
		}
		$edges = wi_gb_layout_edges( isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '' );
		if ( null === $edges ) {
			return wi_gb_layout_error( 'no_markup', sprintf( '%s: this line has no readable outer tag.', $name ) );
		}
		$body = $edges['body'];
		$links = preg_match_all( '#<a\b#i', $body );
		if ( $links > 1 ) {
			return wi_gb_layout_error(
				'link_conflict',
				sprintf( 'This line already carries %d links. set_link writes ONE link for the whole line, so nothing was written. Change the links one by one with their own path, or set the text with the links already in it.', $links )
			);
		}
		if ( $remove ) {
			$body = preg_replace( '#<a\b[^>]*>([\s\S]*?)</a>#i', '$1', $body, 1, $count );
			if ( 0 === (int) $count ) {
				return wi_gb_layout_error( 'link_missing', 'This line has no link to remove.' );
			}
		} elseif ( preg_match( '#^\s*<a\b[^>]*>[\s\S]*</a>\s*$#i', $body ) ) {
			$lead = '';
			$trail = '';
			if ( preg_match( '#^(\s*)<a\b#i', $body, $m ) ) {
				$lead = $m[1];
			}
			if ( preg_match( '#</a>(\s*)$#i', $body, $m ) ) {
				$trail = $m[1];
			}
			$core    = trim( $body );
			$patched = wi_gb_layout_patch_first_tag(
				$core,
				'a',
				array(
					'href'   => $url,
					'target' => ( '_blank' === $target ) ? '_blank' : null,
					'rel'    => ( '' === $rel ) ? null : sanitize_text_field( $rel ),
				)
			);
			if ( null === $patched ) {
				return wi_gb_layout_error( 'link_missing', 'The existing link could not be read.' );
			}
			$body = $lead . $patched . $trail;
		} else {
			if ( preg_match( '#<a\b#i', $body ) ) {
				return wi_gb_layout_error( 'link_conflict', 'This line already carries a link on part of the text. Point that link with "path" of the line and a URL, or change the text with the link already in it.' );
			}
			$anchor = '<a href="' . esc_attr( $url ) . '"';
			if ( '' !== $target ) {
				$anchor .= ' target="' . esc_attr( ( '_blank' === $target ) ? '_blank' : '' ) . '"';
			}
			if ( '' !== $rel ) {
				$anchor .= ' rel="' . esc_attr( sanitize_text_field( $rel ) ) . '"';
			}
			$anchor .= '>';
			$lead    = '';
			$trail   = '';
			if ( preg_match( '#^(\s*)#', $body, $m ) ) {
				$lead = $m[1];
			}
			if ( preg_match( '#(\s*)$#', $body, $m ) ) {
				$trail = $m[1];
			}
			$body = $lead . $anchor . trim( $body ) . '</a>' . $trail;
		}
		$block['innerHTML']    = $edges['lead'] . $edges['open'] . $body . $edges['close'] . $edges['trail'];
		$block['innerContent'] = array( $block['innerHTML'] );
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_presets' ) ) {
	/**
	 * The presets a style value may name, from the theme's global settings.
	 *
	 * @return array{colors:string[],font_sizes:string[],font_families:string[],spacing:string[]}
	 */
	function wi_gb_layout_style_presets() {
		$out      = array(
			'colors'        => array(),
			'font_sizes'    => array(),
			'font_families' => array(),
			'spacing'       => array(),
		);
		$settings = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings() : array();
		if ( ! is_array( $settings ) ) {
			return $out;
		}
		$read = static function ( $settings, $group, $list_key ) {
			$slugs = array();
			if ( empty( $settings[ $group ][ $list_key ] ) || ! is_array( $settings[ $group ][ $list_key ] ) ) {
				return $slugs;
			}
			foreach ( array( 'default', 'theme', 'custom' ) as $origin ) {
				if ( empty( $settings[ $group ][ $list_key ][ $origin ] ) || ! is_array( $settings[ $group ][ $list_key ][ $origin ] ) ) {
					continue;
				}
				foreach ( $settings[ $group ][ $list_key ][ $origin ] as $item ) {
					if ( is_array( $item ) && ! empty( $item['slug'] ) ) {
						$slugs[] = (string) $item['slug'];
					}
				}
			}
			return array_values( array_unique( $slugs ) );
		};
		$out['colors']        = $read( $settings, 'color', 'palette' );
		$out['font_sizes']    = $read( $settings, 'typography', 'fontSizes' );
		$out['font_families'] = $read( $settings, 'typography', 'fontFamilies' );
		$out['spacing']       = $read( $settings, 'spacing', 'spacingSizes' );
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_is_css_value' ) ) {
	/**
	 * Is this a plain CSS length (0, 24px, 1.5rem, 100%)?
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	function wi_gb_layout_style_is_css_value( $value ) {
		$value = trim( (string) $value );
		if ( '0' === $value ) {
			return true;
		}
		return (bool) preg_match( '/^-?\d+(?:\.\d+)?(?:px|rem|em|%|vw|vh)$/', $value );
	}
}

if ( ! function_exists( 'wi_gb_layout_style_var' ) ) {
	/**
	 * Turn a stored preset reference into the CSS WordPress prints.
	 *
	 * `var:preset|spacing|50` becomes `var(--wp--preset--spacing--50)`, which is exactly what
	 * the editor writes (measured on staging 2026-11-07).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	function wi_gb_layout_style_var( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^var:preset\|([a-z0-9-]+)\|([a-z0-9-]+)$/i', $value, $m ) ) {
			return 'var(--wp--preset--' . strtolower( $m[1] ) . '--' . strtolower( $m[2] ) . ')';
		}
		if ( preg_match( '/^var\(--wp--preset--([a-z0-9-]+)--([a-z0-9-]+)\)$/i', $value, $m ) ) {
			return $value;
		}
		return $value;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_validate' ) ) {
	/**
	 * Check one style map against this site's presets before anything is written.
	 *
	 * The keys are the words a host uses, the values are preset slugs of THIS theme or plain
	 * CSS lengths. A slug that is not in the theme is refused: the class would exist but the
	 * colour would not, and nobody would see why.
	 *
	 * @param string $name  Block name.
	 * @param mixed  $style Style map from the operation.
	 * @return array{ok:bool,error?:string,code?:string,classes?:array,decls?:array,attrs?:array}
	 */
	function wi_gb_layout_style_validate( $name, $style ) {
		if ( ! is_array( $style ) || empty( $style ) ) {
			return wi_gb_layout_error( 'invalid_value', 'set_style: style must be a non-empty object like {"color":"contrast","font_size":"large"}.' );
		}
		$presets = wi_gb_layout_style_presets();
		$classes = array();
		$decls   = array();
		$attrs   = array();

		$known = array( 'color', 'background', 'font_size', 'font_family', 'text_align', 'align', 'padding', 'margin' );
		foreach ( array_keys( $style ) as $key ) {
			if ( ! in_array( (string) $key, $known, true ) ) {
				return wi_gb_layout_error(
					'unknown_attribute',
					sprintf( 'style.%s: unknown style key. This writer knows: %s. Nothing was written.', (string) $key, implode( ', ', $known ) )
				);
			}
		}

		$colour_value = static function ( $value, $list, $what ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value ) {
				return array( 'remove' => true );
			}
			if ( preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
				return array( 'custom' => $value );
			}
			$slug = preg_replace( '/^var:preset\|color\|/', '', $value );
			if ( in_array( $slug, $list, true ) ) {
				return array( 'slug' => $slug );
			}
			return array( 'error' => sprintf( 'style.%s: "%s" is not in this theme. Available: %s.', $what, $value, empty( $list ) ? '(none)' : implode( ', ', array_slice( $list, 0, 20 ) ) ) );
		};

		if ( array_key_exists( 'color', $style ) ) {
			$res = $colour_value( $style['color'], $presets['colors'], 'color' );
			if ( isset( $res['error'] ) ) {
				return wi_gb_layout_error( 'invalid_value', $res['error'] . ' Nothing was written.' );
			}
			if ( ! empty( $res['remove'] ) ) {
				$attrs['__unset'][] = 'textColor';
				$attrs['__unset_style'][] = array( 'color', 'text' );
			} elseif ( isset( $res['custom'] ) ) {
				$attrs['style']['color']['text'] = $res['custom'];
				$attrs['__unset'][] = 'textColor';
			} else {
				$attrs['textColor'] = $res['slug'];
				$attrs['__unset_style'][] = array( 'color', 'text' );
			}
		}
		if ( array_key_exists( 'background', $style ) ) {
			$res = $colour_value( $style['background'], $presets['colors'], 'background' );
			if ( isset( $res['error'] ) ) {
				return wi_gb_layout_error( 'invalid_value', $res['error'] . ' Nothing was written.' );
			}
			if ( ! empty( $res['remove'] ) ) {
				$attrs['__unset'][] = 'backgroundColor';
				$attrs['__unset_style'][] = array( 'color', 'background' );
			} elseif ( isset( $res['custom'] ) ) {
				$attrs['style']['color']['background'] = $res['custom'];
				$attrs['__unset'][] = 'backgroundColor';
			} else {
				$attrs['backgroundColor'] = $res['slug'];
				$attrs['__unset_style'][] = array( 'color', 'background' );
			}
		}
		foreach ( array( 'font_size' => 'font_sizes', 'font_family' => 'font_families' ) as $key => $list_key ) {
			if ( ! array_key_exists( $key, $style ) ) {
				continue;
			}
			$value = is_scalar( $style[ $key ] ) ? trim( (string) $style[ $key ] ) : '';
			$attr  = ( 'font_size' === $key ) ? 'fontSize' : 'fontFamily';
			if ( '' === $value ) {
				$attrs['__unset'][] = $attr;
				continue;
			}
			if ( in_array( $value, $presets[ $list_key ], true ) ) {
				$attrs[ $attr ] = $value;
				continue;
			}
			return wi_gb_layout_error(
				'invalid_value',
				sprintf(
					'style.%s: "%s" is not a %s of this theme. Available: %s. Nothing was written.',
					$key,
					$value,
					( 'font_size' === $key ) ? 'font size' : 'font family',
					empty( $presets[ $list_key ] ) ? '(none)' : implode( ', ', array_slice( $presets[ $list_key ], 0, 20 ) )
				)
			);
		}
		if ( array_key_exists( 'text_align', $style ) ) {
			$value = is_scalar( $style['text_align'] ) ? strtolower( trim( (string) $style['text_align'] ) ) : '';
			if ( '' === $value ) {
				$attrs['__unset_style'][] = array( 'typography', 'textAlign' );
			} elseif ( in_array( $value, array( 'left', 'center', 'right' ), true ) ) {
				$attrs['style']['typography']['textAlign'] = $value;
			} else {
				return wi_gb_layout_error( 'invalid_value', 'style.text_align: expected left, center or right. Nothing was written.' );
			}
		}
		if ( array_key_exists( 'align', $style ) ) {
			$value = is_scalar( $style['align'] ) ? strtolower( trim( (string) $style['align'] ) ) : '';
			if ( 'core/button' === $name ) {
				return wi_gb_layout_error( 'invalid_value', 'style.align: a button has no block alignment. Use style.text_align or set the parent columns instead. Nothing was written.' );
			}
			if ( '' === $value ) {
				$attrs['__unset'][] = 'align';
			} elseif ( in_array( $value, array( 'wide', 'full', 'left', 'center', 'right' ), true ) ) {
				$supports = function_exists( 'wi_gb_block_supports_view' ) ? wi_gb_block_supports_view( (string) $name ) : array();
				$options  = ( isset( $supports['align'] ) && is_array( $supports['align'] ) ) ? $supports['align'] : array();
				if ( ! empty( $options ) && ! in_array( $value, $options, true ) ) {
					return wi_gb_layout_error(
						'invalid_value',
						sprintf( 'style.align: %s does not support "%s". Supported: %s. Nothing was written.', $name, $value, implode( ', ', $options ) )
					);
				}
				$attrs['align'] = $value;
			} else {
				return wi_gb_layout_error( 'invalid_value', 'style.align: expected wide, full, left, center or right. Nothing was written.' );
			}
		}
		foreach ( array( 'padding' => 'padding', 'margin' => 'margin' ) as $key => $prop ) {
			if ( ! array_key_exists( $key, $style ) ) {
				continue;
			}
			$sides = $style[ $key ];
			if ( ! is_array( $sides ) || empty( $sides ) ) {
				return wi_gb_layout_error( 'invalid_value', sprintf( 'style.%s: expected an object like {"top":"%s"}. Nothing was written.', $key, ( 'padding' === $key ) ? 'm' : 'm' ) );
			}
			foreach ( $sides as $side => $value ) {
				$side = strtolower( (string) $side );
				if ( ! in_array( $side, array( 'top', 'right', 'bottom', 'left' ), true ) ) {
					return wi_gb_layout_error( 'invalid_value', sprintf( 'style.%s: side "%s" is not top, right, bottom or left. Nothing was written.', $key, $side ) );
				}
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $value ) {
					// Four levels: style.spacing.padding.top. It goes through the style branch so
					// the unset never touches a top level attribute by mistake.
					$attrs['__unset_style'][] = array( 'spacing', $prop, $side );
					continue;
				}
				$slug = preg_replace( '/^var:preset\|spacing\|/', '', $value );
				if ( in_array( $slug, $presets['spacing'], true ) ) {
					$attrs['style']['spacing'][ $prop ][ $side ] = 'var:preset|spacing|' . $slug;
					continue;
				}
				if ( wi_gb_layout_style_is_css_value( $value ) ) {
					$attrs['style']['spacing'][ $prop ][ $side ] = $value;
					continue;
				}
				return wi_gb_layout_error(
					'invalid_value',
					sprintf(
						'style.%s.%s: "%s" is neither a spacing step of this theme nor a CSS length (0, 24px, 1rem). Available steps: %s. Nothing was written.',
						$key,
						$side,
						$value,
						empty( $presets['spacing'] ) ? '(none)' : implode( ', ', array_slice( $presets['spacing'], 0, 20 ) )
					)
				);
			}
		}

		return array(
			'ok'   => true,
			'attrs' => $attrs,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_style_classes' ) ) {
	/**
	 * The classes WordPress prints for a block, in its own order.
	 *
	 * Measured in the block editor on staging 2026-11-07 (`wp.blocks.getBlockContent`): the
	 * default class first, then the block alignment, then the text alignment, then the custom
	 * class, then colour, background, the two marker classes, font family and font size:
	 * `has-text-align-right eigene-klasse has-contrast-color has-base-background-color
	 *  has-text-color has-background has-large-font-size`.
	 *
	 * @param string $name     Block name (decides what `align` means).
	 * @param array  $attrs    Block attributes after the merge.
	 * @param string[] $default Classes that come first (wp-block-*, is-*, size-*).
	 * @param string[] $rest    Classes this writer does not model.
	 * @return string[]
	 */
	function wi_gb_layout_style_classes( $name, $attrs, $default = array(), $rest = array() ) {
		$attrs   = is_array( $attrs ) ? $attrs : array();
		$classes = $default;
		$align   = isset( $attrs['align'] ) ? (string) $attrs['align'] : '';
		// On a text block `align` means the TEXT alignment, not where the block stands. Measured
		// on a real page (2290, Kubio): a paragraph carries align:"center" and the editor shows
		// the class has-text-align-center. Mapping that to aligncenter would move the line.
		$media_align = array(
			'core/image',
			'core/cover',
			'core/group',
			'core/columns',
			'core/column',
			'core/media-text',
			'core/table',
			'core/video',
			'core/embed',
			'core/gallery',
			'core/details',
		);
		$text_block = ! in_array( (string) $name, $media_align, true );
		if ( in_array( $align, array( 'wide', 'full' ), true ) ) {
			$classes[] = 'align' . $align;
		} elseif ( in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$classes[] = $text_block ? 'has-text-align-' . $align : 'align' . $align;
		}
		$text_align = isset( $attrs['style']['typography']['textAlign'] ) ? (string) $attrs['style']['typography']['textAlign'] : '';
		if ( in_array( $text_align, array( 'left', 'center', 'right' ), true ) && ! in_array( 'has-text-align-' . $text_align, $classes, true ) ) {
			$classes[] = 'has-text-align-' . $text_align;
		}
		if ( ! empty( $attrs['className'] ) ) {
			foreach ( array_filter( preg_split( '/\s+/', trim( (string) $attrs['className'] ) ) ) as $one ) {
				$classes[] = $one;
			}
		}
		$text_color = isset( $attrs['textColor'] ) ? (string) $attrs['textColor'] : '';
		$bg_color   = isset( $attrs['backgroundColor'] ) ? (string) $attrs['backgroundColor'] : '';
		$custom_text = isset( $attrs['style']['color']['text'] ) ? (string) $attrs['style']['color']['text'] : '';
		$custom_bg   = isset( $attrs['style']['color']['background'] ) ? (string) $attrs['style']['color']['background'] : '';
		if ( '' !== $text_color ) {
			$classes[] = 'has-' . $text_color . '-color';
		}
		if ( '' !== $bg_color ) {
			$classes[] = 'has-' . $bg_color . '-background-color';
		}
		if ( '' !== $text_color || '' !== $custom_text ) {
			$classes[] = 'has-text-color';
		}
		if ( '' !== $bg_color || '' !== $custom_bg ) {
			$classes[] = 'has-background';
		}
		if ( ! empty( $attrs['fontFamily'] ) ) {
			$classes[] = 'has-' . (string) $attrs['fontFamily'] . '-font-family';
		}
		if ( ! empty( $attrs['fontSize'] ) ) {
			$classes[] = 'has-' . (string) $attrs['fontSize'] . '-font-size';
		}
		foreach ( $rest as $one ) {
			$classes[] = $one;
		}
		return array_values( array_unique( array_filter( $classes, 'strlen' ) ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_style_decls' ) ) {
	/**
	 * The inline declarations WordPress prints for a block, in its own order.
	 *
	 * Measured: colour first, then spacing (margin before padding), then typography
	 * (font family before font size). Anything this writer does not model (flex-basis,
	 * aspect-ratio) is kept and goes last, where WordPress also puts it.
	 *
	 * @param array    $attrs The block's style attribute.
	 * @param string[] $rest  Declarations this writer does not model, as "prop:value".
	 * @return string[]
	 */
	function wi_gb_layout_style_decls( $attrs, $rest = array() ) {
		$style = ( isset( $attrs['style'] ) && is_array( $attrs['style'] ) ) ? $attrs['style'] : array();
		$decls = array();
		$has = static function ( $value ) {
			// "0" is a real value here: padding-top:0 is what the editor writes for a zero step.
			return isset( $value ) && is_scalar( $value ) && '' !== trim( (string) $value );
		};
		if ( $has( isset( $style['color']['text'] ) ? $style['color']['text'] : null ) ) {
			$decls[] = 'color:' . wi_gb_layout_style_var( $style['color']['text'] );
		}
		if ( $has( isset( $style['color']['background'] ) ? $style['color']['background'] : null ) ) {
			$decls[] = 'background-color:' . wi_gb_layout_style_var( $style['color']['background'] );
		}
		foreach ( array( 'margin', 'padding' ) as $prop ) {
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$value = isset( $style['spacing'][ $prop ][ $side ] ) ? $style['spacing'][ $prop ][ $side ] : null;
				if ( $has( $value ) ) {
					$decls[] = $prop . '-' . $side . ':' . wi_gb_layout_style_var( $value );
				}
			}
		}
		if ( $has( isset( $style['typography']['fontFamily'] ) ? $style['typography']['fontFamily'] : null ) ) {
			$decls[] = 'font-family:' . $style['typography']['fontFamily'];
		}
		if ( $has( isset( $style['typography']['fontSize'] ) ? $style['typography']['fontSize'] : null ) ) {
			$decls[] = 'font-size:' . wi_gb_layout_style_var( $style['typography']['fontSize'] );
		}
		foreach ( $rest as $one ) {
			$decls[] = $one;
		}
		return $decls;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_owned' ) ) {
	/**
	 * Is this class one this writer generates (and may therefore replace)?
	 *
	 * @param string $class Class name.
	 * @return bool
	 */
	function wi_gb_layout_style_owned( $class ) {
		$class = (string) $class;
		// `has-link-color` and `has-border-color` look like a colour class but are markers of a
		// different support (the link colour, the border colour). They are never regenerated
		// here, so they must never be removed either. Measured on staging: dropping
		// has-link-color made the editor report the heading as invalid content.
		if ( in_array( $class, array( 'has-link-color', 'has-border-color', 'has-background-dim' ), true ) ) {
			return false;
		}
		if ( in_array( $class, array( 'has-text-color', 'has-background' ), true ) ) {
			return true;
		}
		if ( preg_match( '/^align(?:wide|full|left|center|right)$/', $class ) ) {
			return true;
		}
		if ( preg_match( '/^has-text-align-(?:left|center|right)$/', $class ) ) {
			return true;
		}
		if ( preg_match( '/^has-[a-z0-9-]+-color$/', $class ) ) {
			return true;
		}
		if ( preg_match( '/^has-[a-z0-9-]+-background-color$/', $class ) ) {
			return true;
		}
		if ( preg_match( '/^has-[a-z0-9-]+-font-(?:size|family)$/', $class ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_owned_decl' ) ) {
	/**
	 * Is this inline declaration one this writer generates?
	 *
	 * @param string $prop CSS property.
	 * @return bool
	 */
	function wi_gb_layout_style_owned_decl( $prop ) {
		$prop = (string) $prop;
		if ( in_array( $prop, array( 'color', 'background-color', 'font-family', 'font-size' ), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(?:margin|padding)-(?:top|right|bottom|left)$/', $prop );
	}
}

if ( ! function_exists( 'wi_gb_layout_op_set_style' ) ) {
	/**
	 * set_style: colour, background, font size, font family, alignment and spacing.
	 *
	 * The markup is never patched piecemeal. The style input is merged into the block's own
	 * attributes, and both the class list and the inline declarations are rebuilt from those
	 * attributes in the exact order WordPress prints them, so the editor sees the block it
	 * would have written itself.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_set_style( &$blocks, $path, $op ) {
		$block = wi_gb_layout_node( $blocks, $path );
		if ( null === $block ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path. Read the page again with wi_reg_page_blocks.' );
		}
		$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		if ( '' === $name ) {
			return wi_gb_layout_error( 'not_addressable', 'This path holds free whitespace, not a block.' );
		}
		$check = wi_gb_layout_style_validate( $name, isset( $op['style'] ) ? $op['style'] : array() );
		if ( empty( $check['ok'] ) ) {
			return $check;
		}
		$block['attrs'] = ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) ? $block['attrs'] : array();
		$apply          = $check['attrs'];

		// 1. Merge into the attributes. `__unset` removes a plain attribute, `__unset_style`
		//    removes one leaf of the style attribute so no empty nesting stays behind.
		foreach ( (array) ( isset( $apply['__unset'] ) ? $apply['__unset'] : array() ) as $key ) {
			if ( is_array( $key ) ) {
				unset( $block['attrs'][ $key[0] ][ $key[1] ][ $key[2] ] );
			} else {
				unset( $block['attrs'][ $key ] );
			}
		}
		foreach ( (array) ( isset( $apply['__unset_style'] ) ? $apply['__unset_style'] : array() ) as $leaf ) {
			if ( isset( $leaf[2] ) ) {
				unset( $block['attrs']['style'][ $leaf[0] ][ $leaf[1] ][ $leaf[2] ] );
			} else {
				unset( $block['attrs']['style'][ $leaf[0] ][ $leaf[1] ] );
			}
		}
		unset( $apply['__unset'], $apply['__unset_style'] );
		$block['attrs'] = array_replace_recursive( $block['attrs'], $apply );
		// Drop emptied style branches down to the leaf, so no `"padding":[]` stays in the block
		// comment (WordPress never prints an empty branch either).
		if ( isset( $block['attrs']['style'] ) && is_array( $block['attrs']['style'] ) ) {
			$wi_prune = static function ( $value ) use ( &$wi_prune ) {
				if ( ! is_array( $value ) ) {
					return $value;
				}
				foreach ( $value as $k => $v ) {
					$v = $wi_prune( $v );
					if ( is_array( $v ) && empty( $v ) ) {
						unset( $value[ $k ] );
						continue;
					}
					$value[ $k ] = $v;
				}
				return $value;
			};
			$block['attrs']['style'] = $wi_prune( $block['attrs']['style'] );
			if ( empty( $block['attrs']['style'] ) ) {
				unset( $block['attrs']['style'] );
			}
		}

		// 2. Which tag carries the classes? A button paints its link, everything else its own
		//    wrapper. The editor does exactly this (measured on staging 2026-11-07).
		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$target = null;
		if ( 'core/button' === $name ) {
			$target = wi_gb_layout_first_tag_open( $html, 'a' );
			if ( null === $target ) {
				return wi_gb_layout_error( 'no_markup', 'This button has no <a> tag this writer can read.' );
			}
			$outer = wi_gb_layout_first_tag_open( $html, 'div' );
			$open  = $target[0];
			$class_attr = (string) wi_gb_layout_tag_attr_value( $open, 'class' );
			$tokens     = array_values( array_filter( preg_split( '/\s+/', trim( $class_attr ) ), 'strlen' ) );
			$default    = array();
			$rest       = array();
			foreach ( $tokens as $one ) {
				if ( wi_gb_layout_style_owned( $one ) ) {
					continue;
				}
				if ( 0 === strpos( $one, 'wp-block-button__link' ) ) {
					$default[] = $one;
					continue;
				}
				if ( 'wp-element-button' === $one ) {
					// WordPress prints this marker last, after every colour class.
					continue;
				}
				$rest[] = $one;
			}
			$classes   = wi_gb_layout_style_classes( $name, $block['attrs'], $default, $rest );
			$classes[] = 'wp-element-button';
			$new_open  = wi_gb_layout_tag_attr( $open, 'class', implode( ' ', array_values( array_unique( array_filter( $classes, 'strlen' ) ) ) ) );
			$decls     = wi_gb_layout_style_decls( $block['attrs'], wi_gb_layout_style_rest_decls( $open ) );
			$new_open  = wi_gb_layout_tag_attr( $new_open, 'style', empty( $decls ) ? null : implode( ';', $decls ) );
			$patched   = substr( $html, 0, $target[1] ) . $new_open . substr( $html, $target[1] + strlen( $open ) );
			// The custom class of a button sits on the outer div.
			if ( null !== $outer ) {
				$div      = $outer[0];
				$divcls   = array_values( array_filter( preg_split( '/\s+/', trim( (string) wi_gb_layout_tag_attr_value( $div, 'class' ) ) ), 'strlen' ) );
				$divbase  = array();
				foreach ( $divcls as $one ) {
					if ( 0 === strpos( $one, 'wp-block-button' ) || in_array( $one, array( 'is-style-fill', 'is-style-outline' ), true ) ) {
						$divbase[] = $one;
					}
				}
				if ( ! empty( $block['attrs']['className'] ) ) {
					foreach ( array_filter( preg_split( '/\s+/', trim( (string) $block['attrs']['className'] ) ) ) as $one ) {
						$divbase[] = $one;
					}
				}
				$divbase   = array_values( array_unique( array_filter( $divbase, 'strlen' ) ) );
				$new_div   = wi_gb_layout_tag_attr( $div, 'class', implode( ' ', $divbase ) );
				$patched   = substr( $patched, 0, $outer[1] ) . $new_div . substr( $patched, $outer[1] + strlen( $div ) );
			}
			$block['innerHTML']    = $patched;
			$block['innerContent'] = array( $patched );
			if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
				return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
			}
			return true;
		}

		$edges = wi_gb_layout_edges( $html );
		if ( null === $edges ) {
			return wi_gb_layout_error( 'no_markup', sprintf( '%s: this block has no readable outer tag, so its style cannot be printed.', $name ) );
		}
		$tokens = array_values( array_filter( preg_split( '/\s+/', trim( (string) wi_gb_layout_tag_attr_value( $edges['open'], 'class' ) ) ), 'strlen' ) );
		$default = array();
		$rest    = array();
		foreach ( $tokens as $one ) {
			if ( wi_gb_layout_style_owned( $one ) ) {
				continue;
			}
			if ( 0 === strpos( $one, 'wp-block-' ) ) {
				$default[] = $one;
				continue;
			}
			$rest[] = $one;
		}
		$classes  = wi_gb_layout_style_classes( $name, $block['attrs'], $default, $rest );
		$new_open = wi_gb_layout_tag_attr( $edges['open'], 'class', empty( $classes ) ? null : implode( ' ', $classes ) );
		$decls    = wi_gb_layout_style_decls( $block['attrs'], wi_gb_layout_style_rest_decls( $edges['open'] ) );
		$new_open = wi_gb_layout_tag_attr( $new_open, 'style', empty( $decls ) ? null : implode( ';', $decls ) );
		if ( ! wi_gb_layout_set_root_markup( $block, $new_open, $edges['close'] ) ) {
			return wi_gb_layout_error( 'no_markup', sprintf( '%s: the outer tag could not be rebuilt, so nothing was written.', $name ) );
		}
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $block ) ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be put back at this path.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_style_rest_decls' ) ) {
	/**
	 * The declarations of a tag that this writer does not model, order kept.
	 *
	 * @param string $open Opening tag.
	 * @return string[]
	 */
	function wi_gb_layout_style_rest_decls( $open ) {
		$style = (string) wi_gb_layout_tag_attr_value( $open, 'style' );
		if ( '' === trim( $style ) ) {
			return array();
		}
		$out = array();
		foreach ( explode( ';', $style ) as $piece ) {
			$piece = trim( $piece );
			if ( '' === $piece || false === strpos( $piece, ':' ) ) {
				continue;
			}
			$prop = strtolower( trim( substr( $piece, 0, strpos( $piece, ':' ) ) ) );
			if ( wi_gb_layout_style_owned_decl( $prop ) ) {
				continue;
			}
			$out[] = $piece;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_page_fields' ) ) {
	/**
	 * set_page: title, template and featured image of the page itself.
	 *
	 * @param array $op     Operation.
	 * @param int   $pid    Page id.
	 * @param array $page   Collected page fields (by ref).
	 * @return true|array
	 */
	function wi_gb_layout_page_fields( $op, $pid, &$page ) {
		$touched = false;
		if ( isset( $op['title'] ) && is_scalar( $op['title'] ) ) {
			$title = trim( wp_strip_all_tags( (string) $op['title'] ) );
			if ( '' === $title ) {
				return wi_gb_layout_error( 'invalid_value', 'set_page.title: expected the new page heading as plain text.' );
			}
			$page['title'] = sanitize_text_field( $title );
			$touched       = true;
		}
		if ( isset( $op['template'] ) && is_scalar( $op['template'] ) ) {
			$wanted = trim( (string) $op['template'] );
			$theme  = wp_get_theme();
			$tpls   = $theme ? (array) $theme->get_page_templates( get_post( $pid ) ) : array();
			$files  = array_merge( array( 'default' ), array_keys( $tpls ) );
			if ( ! in_array( $wanted, $files, true ) ) {
				return wi_gb_layout_error(
					'invalid_value',
					sprintf( 'set_page.template: "%s" is not a page template of this theme. Available: %s. Nothing was written.', $wanted, implode( ', ', array_slice( $files, 0, 12 ) ) )
				);
			}
			$page['template'] = $wanted;
			$touched          = true;
		}
		if ( array_key_exists( 'featured_image', $op ) ) {
			$fid = absint( $op['featured_image'] );
			if ( $fid > 0 ) {
				$mime = (string) get_post_mime_type( $fid );
				if ( 0 !== strpos( $mime, 'image/' ) ) {
					return wi_gb_layout_error( 'invalid_value', sprintf( 'set_page.featured_image: %d is not an image in the media library. Nothing was written.', $fid ) );
				}
			}
			$page['featured_image'] = $fid;
			$touched                = true;
		}
		if ( ! $touched ) {
			return wi_gb_layout_error( 'invalid_value', 'set_page: pass title, template or featured_image.' );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_attrs_sig' ) ) {
	/**
	 * Order independent signature of an attribute map.
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	function wi_gb_layout_attrs_sig( $attrs ) {
		$attrs = is_array( $attrs ) ? $attrs : array();
		$sort  = static function ( $value ) use ( &$sort ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			ksort( $value );
			foreach ( $value as $k => $v ) {
				$value[ $k ] = $sort( $v );
			}
			return $value;
		};
		return md5( (string) wp_json_encode( $sort( $attrs ) ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_attrs_canonical' ) ) {
	/**
	 * Drop attributes whose value WordPress reads from the markup itself.
	 *
	 * `url`, `alt`, `href` and the rich-text `content` of paragraph and heading are declared
	 * with a `source`: their truth is the saved HTML. WordPress never prints them into the block
	 * comment, so keeping them in attrs after a markup change would write a comment WordPress
	 * itself would never produce. Measured on staging 2026-11-07: a saved button comment carries
	 * no url even though its <a href> does.
	 *
	 * @param array $block Block (by ref).
	 * @return int Number of attributes dropped.
	 */
	function wi_gb_layout_attrs_canonical( &$block ) {
		if ( empty( $block['attrs'] ) || ! is_array( $block['attrs'] ) ) {
			return 0;
		}
		$name   = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$schema = wi_gb_layout_type_attributes( $name );
		$dropped = 0;
		foreach ( array_keys( $block['attrs'] ) as $key ) {
			if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) && ! empty( $schema[ $key ]['source'] ) ) {
				unset( $block['attrs'][ $key ] );
				$dropped++;
			}
		}
		return $dropped;
	}
}

if ( ! function_exists( 'wi_gb_layout_map' ) ) {
	/**
	 * Flat path map of a block tree, for comparing before and after.
	 *
	 * @param array $blocks Tree.
	 * @param array $prefix Path prefix (recursion).
	 * @param array $out    Result (by ref).
	 * @return array path => {name, text, attrs, html}
	 */
	function wi_gb_layout_map( $blocks, $prefix = array(), &$out = array() ) {
		foreach ( (array) $blocks as $i => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$path = array_merge( $prefix, array( (int) $i ) );
			$key  = implode( '.', $path );
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
			if ( '' !== $name ) {
				$out[ $key ] = array(
					'name'  => $name,
					'text'  => function_exists( 'wi_gb_visible_text' ) ? wi_gb_visible_text( $html ) : trim( wp_strip_all_tags( $html ) ),
					'attrs' => wi_gb_layout_attrs_sig( isset( $block['attrs'] ) ? $block['attrs'] : array() ),
					'html'  => md5( $html ),
				);
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				wi_gb_layout_map( $block['innerBlocks'], $path, $out );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_diff' ) ) {
	/**
	 * What changed between two readings of the same page.
	 *
	 * @param array $before Map before.
	 * @param array $after  Map after.
	 * @return array{changed:array,added:array,removed:array}
	 */
	function wi_gb_layout_diff( $before, $after ) {
		$diff = array(
			'changed' => array(),
			'added'   => array(),
			'removed' => array(),
		);
		foreach ( $after as $path => $now ) {
			if ( ! isset( $before[ $path ] ) ) {
				$diff['added'][] = array(
					'path'       => $path,
					'name'       => $now['name'],
					'text_after' => mb_substr( (string) $now['text'], 0, 200 ),
				);
				continue;
			}
			$was    = $before[ $path ];
			$fields = array();
			if ( $was['text'] !== $now['text'] ) {
				$fields[] = 'text';
			}
			if ( $was['attrs'] !== $now['attrs'] ) {
				$fields[] = 'attributes';
			}
			if ( $was['html'] !== $now['html'] ) {
				$fields[] = 'markup';
			}
			if ( empty( $fields ) ) {
				continue;
			}
			$diff['changed'][] = array(
				'path'         => $path,
				'name'         => $now['name'],
				'fields'       => $fields,
				'text_before'  => mb_substr( (string) $was['text'], 0, 200 ),
				'text_after'   => mb_substr( (string) $now['text'], 0, 200 ),
			);
		}
		foreach ( $before as $path => $was ) {
			if ( ! isset( $after[ $path ] ) ) {
				$diff['removed'][] = array(
					'path'        => $path,
					'name'        => $was['name'],
					'text_before' => mb_substr( (string) $was['text'], 0, 200 ),
				);
			}
		}
		return $diff;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_names' ) ) {
	/**
	 * The operations this phase implements, and the fields each one takes.
	 *
	 * @return array<string,string[]>
	 */
	function wi_gb_layout_op_names() {
		return array(
			'set_text'       => array( 'path', 'text' ),
			'set_image'      => array( 'path', 'url', 'id', 'alt', 'size', 'link' ),
			'set_attributes' => array( 'path', 'attributes' ),
			'set_style'      => array( 'path', 'style' ),
			'set_link'       => array( 'path', 'url', 'target', 'rel', 'remove' ),
			'transform'      => array( 'path', 'name', 'attributes' ),
			'insert'         => array( 'parent', 'index', 'block' ),
			'delete'         => array( 'path' ),
			'move'           => array( 'from', 'to_parent', 'to_index' ),
			'duplicate'      => array( 'path', 'parent', 'index' ),
			'wrap'           => array( 'paths', 'wrapper' ),
			'set_page'       => array( 'title', 'template', 'featured_image' ),
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_apply' ) ) {
	/**
	 * Apply a whole plan to a copy of the block tree, then hand back the new content.
	 *
	 * Nothing outside this function changes: it returns the new post_content, the diff and the
	 * old markup. The caller decides whether to write.
	 *
	 * A dry run computes everything, render risks included, and never refuses: only a real write
	 * can end with code unsafe_markup.
	 *
	 * @param string $content    Current post_content.
	 * @param array  $operations Operation list.
	 * @param int    $pid        Page id (for set_page checks).
	 * @param bool   $dry_run    True when nothing will be written.
	 * @return array
	 */
	function wi_gb_layout_apply( $content, $operations, $pid, $dry_run = false ) {
		$limits = wi_gb_layout_limits();
		$ops    = is_array( $operations ) ? array_values( $operations ) : array();
		if ( empty( $ops ) ) {
			return wi_gb_layout_error( 'invalid_value', 'operations: expected at least one operation.' );
		}
		if ( count( $ops ) > $limits['operations'] ) {
			return wi_gb_layout_error(
				'too_many_operations',
				sprintf( '%d operations were sent, at most %d are allowed in one call. Split the plan into two calls, the page is untouched.', count( $ops ), $limits['operations'] )
			);
		}
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return wi_gb_layout_error( 'no_blocks', 'The Gutenberg block API is not available on this site.' );
		}
		$known = wi_gb_layout_op_names();
		$tree  = parse_blocks( (string) $content );
		$work  = $tree;
		$page  = array();
		$chars = 0;
		$log   = array();

		foreach ( $ops as $index => $op ) {
			$label = 'operation ' . ( $index + 1 );
			if ( ! is_array( $op ) ) {
				return wi_gb_layout_error( 'invalid_value', $label . ': expected an object like {"op":"set_text","path":"4.0.0.1","text":"…"}.', array( 'op_index' => $index + 1 ) );
			}
			$kind = isset( $op['op'] ) ? (string) $op['op'] : '';
			if ( '' === $kind || ! isset( $known[ $kind ] ) ) {
				return wi_gb_layout_error(
					'invalid_value',
					sprintf( '%s: unknown op "%s". This call supports: %s.', $label, $kind, implode( ', ', array_keys( $known ) ) ),
					array( 'op_index' => $index + 1 )
				);
			}
			$extra = array(
				'op_index' => $index + 1,
				'op'       => $kind,
			);
			if ( 'set_page' === $kind ) {
				$res = wi_gb_layout_page_fields( $op, (int) $pid, $page );
				if ( true !== $res ) {
					return array_merge( $res, $extra );
				}
				$log[] = array( 'index' => $index + 1, 'op' => $kind, 'path' => '' );
				continue;
			}
			if ( in_array( $kind, array( 'insert', 'delete', 'move', 'duplicate', 'wrap' ), true ) ) {
				// Structural operations address the tree themselves (parent, from, paths), so
				// they carry no single "path". They are logged with the old markup where there
				// was one, which is the undo path for delete.
				$label_path  = '';
				$before_html = '';
				$len_before  = strlen( serialize_blocks( $work ) );
				if ( 'insert' === $kind ) {
					$label_path = ( isset( $op['parent'] ) && is_scalar( $op['parent'] ) ) ? (string) $op['parent'] : '';
					$res        = wi_gb_layout_op_insert( $work, $op );
				} elseif ( 'move' === $kind ) {
					$label_path = ( isset( $op['from'] ) && is_scalar( $op['from'] ) ) ? (string) $op['from'] : '';
					$res        = wi_gb_layout_op_move( $work, $op );
				} elseif ( 'wrap' === $kind ) {
					$shown      = ( isset( $op['paths'] ) && is_array( $op['paths'] ) ) ? array_map( 'strval', $op['paths'] ) : array();
					$label_path = implode( ',', $shown );
					$res        = wi_gb_layout_op_wrap( $work, $op );
				} else {
					$target_path = wi_gb_layout_path( isset( $op['path'] ) ? $op['path'] : null );
					if ( null === $target_path || empty( $target_path ) ) {
						return wi_gb_layout_error( 'invalid_path', $label . ': path must look like "4.0.0.1".', array_merge( $extra, array( 'path' => '' ) ) );
					}
					$label_path = implode( '.', $target_path );
					$node       = wi_gb_layout_node( $work, $target_path );
					if ( null !== $node && function_exists( 'serialize_block' ) ) {
						$before_html = (string) serialize_block( $node );
					}
					$res = ( 'delete' === $kind ) ? wi_gb_layout_op_delete( $work, $target_path ) : wi_gb_layout_op_duplicate( $work, $op );
				}
				if ( true !== $res ) {
					return array_merge( $res, array_merge( $extra, array( 'path' => $label_path ) ) );
				}
				$chars += max( 0, strlen( serialize_blocks( $work ) ) - $len_before );
				if ( $chars > $limits['chars'] ) {
					return wi_gb_layout_error(
						'markup_too_large',
						sprintf( '%s would bring this call past %d characters of block markup. Nothing was written; split the plan.', $label, $limits['chars'] ),
						array_merge( $extra, array( 'path' => $label_path ) )
					);
				}
				$log[] = array(
					'index'       => $index + 1,
					'op'          => $kind,
					'path'        => $label_path,
					'before_html' => $before_html,
					'after_html'  => '',
				);
				continue;
			}

			$path = wi_gb_layout_path( isset( $op['path'] ) ? $op['path'] : null );
			if ( null === $path || empty( $path ) ) {
				$shown = ( isset( $op['path'] ) && is_scalar( $op['path'] ) ) ? (string) $op['path'] : wp_json_encode( isset( $op['path'] ) ? $op['path'] : null );
				return wi_gb_layout_error( 'invalid_path', $label . ': path must look like "4.0.0.1" (a path from wi_reg_page_blocks).', array_merge( $extra, array( 'path' => (string) $shown ) ) );
			}
			$extra['path'] = implode( '.', $path );
			$before_node   = wi_gb_layout_node( $work, $path );
			$before_html   = ( $before_node && isset( $before_node['innerHTML'] ) ) ? (string) $before_node['innerHTML'] : '';

			if ( 'set_text' === $kind ) {
				$res = wi_gb_layout_op_set_text( $work, $path, $op );
			} elseif ( 'set_image' === $kind ) {
				$res = wi_gb_layout_op_set_image( $work, $path, $op );
			} elseif ( 'set_attributes' === $kind ) {
				$res = wi_gb_layout_op_set_attributes( $work, $path, $op );
			} elseif ( 'set_style' === $kind ) {
				$res = wi_gb_layout_op_set_style( $work, $path, $op );
			} elseif ( 'set_link' === $kind ) {
				$res = wi_gb_layout_op_set_link( $work, $path, $op );
			} elseif ( 'transform' === $kind ) {
				$report = array();
				$res    = wi_gb_layout_op_transform( $work, $path, $op, $report );
			} else {
				$res = wi_gb_layout_error( 'invalid_value', $label . ': this operation is not part of this phase.' );
			}
			if ( true !== $res ) {
				return array_merge( $res, $extra );
			}
			$after_node = wi_gb_layout_node( $work, $path );
			$after_html = ( $after_node && isset( $after_node['innerHTML'] ) ) ? (string) $after_node['innerHTML'] : '';
			if ( null !== $after_node && wi_gb_layout_attrs_canonical( $after_node ) > 0 ) {
				// The comment must stay canonical: an attribute whose truth is the markup is
				// never written into it, whether the markup changed in this op or not.
				wi_gb_layout_replace_at( $work, $path, $after_node );
			}
			$chars     += strlen( $after_html );
			if ( $chars > $limits['chars'] ) {
				return wi_gb_layout_error(
					'markup_too_large',
					sprintf( '%s would bring this call past %d characters of block markup. Nothing was written; split the plan.', $label, $limits['chars'] ),
					$extra
				);
			}
			$log[] = array(
				'index'       => $index + 1,
				'op'          => $kind,
				'path'        => implode( '.', $path ),
				'before_html' => $before_html,
				'after_html'  => $after_html,
			);
			if ( 'transform' === $kind && ! empty( $report ) ) {
				// #Transform (2026-11-08): a type change reports what it became and what the
				// source carried that the target cannot hold, instead of losing it silently.
				$last = count( $log ) - 1;
				$log[ $last ]['from']    = (string) $report['from'];
				$log[ $last ]['to']      = (string) $report['to'];
				$log[ $last ]['dropped'] = isset( $report['dropped'] ) ? $report['dropped'] : array();
			}
		}

		$new_content = serialize_blocks( $work );
		$before_map  = wi_gb_layout_map( $tree );
		$after_map   = wi_gb_layout_map( $work );
		$diff        = wi_gb_layout_diff( $before_map, $after_map );
		if ( empty( $diff['changed'] ) && empty( $diff['added'] ) && empty( $diff['removed'] ) && empty( $page ) ) {
			return wi_gb_layout_error( 'nothing_changed', 'Every operation was already true: the page would read the same. Nothing was written.' );
		}

		// Render risk gate (2026-11-08): the old and the planned content are compared per warning
		// code and by count, never by path, because insert, delete, move and wrap shift indices.
		// Only unknown_block and roundtrip_unstable are hard. heading_jump, no_heading and
		// empty_content are hints: a page with four blocks and no heading must stay writable when
		// a paragraph is added, and a heading must stay removable. A dry run never refuses.
		$before_risk  = wi_gb_layout_check( (string) $content );
		$after_risk   = wi_gb_layout_check( (string) $new_content );
		$new_warnings = wi_gb_layout_new_warnings( (array) $after_risk['warnings'], wi_gb_layout_warning_counts( (array) $before_risk['warnings'] ) );
		$hard_codes   = wi_gb_layout_hard_warning_codes();
		$hard_new     = array();
		$hard_all     = array();
		foreach ( (array) $after_risk['warnings'] as $row ) {
			if ( in_array( (string) $row['code'], $hard_codes, true ) ) {
				$hard_all[] = $row;
			}
		}
		foreach ( $new_warnings as $row ) {
			if ( in_array( (string) $row['code'], $hard_codes, true ) ) {
				$hard_new[] = $row;
			}
		}
		if ( ! $dry_run && ! empty( $hard_new ) ) {
			$first = $hard_new[0];
			$where = ( '' === (string) $first['path'] ) ? 'the page itself' : 'path "' . (string) $first['path'] . '"';
			return wi_gb_layout_error(
				'unsafe_markup',
				sprintf(
					'The write was refused, nothing was written. %s would be new at %s: %s',
					(string) $first['code'],
					$where,
					(string) $first['message']
				),
				array(
					'path'         => (string) $first['path'],
					'warnings'     => (array) $after_risk['warnings'],
					'new_warnings' => $new_warnings,
				)
			);
		}

		return array(
			'ok'           => true,
			'content'      => $new_content,
			'diff'         => $diff,
			'page'         => $page,
			'log'          => $log,
			'chars'        => $chars,
			'ops'          => count( $ops ),
			// Honest flag: safe means the planned content carries no hard warning at all and its
			// markup survives a second reading, not merely that this call added nothing.
			'render_safe'  => ( empty( $hard_all ) && ! empty( $after_risk['roundtrip'] ) ),
			'warnings'     => (array) $after_risk['warnings'],
			'new_warnings' => $new_warnings,
			'maps'         => array(
				'before' => $before_map,
				'after'  => $after_map,
			),
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_verify' ) ) {
	/**
	 * Read-back gate: the stored content must carry exactly the planned diff.
	 *
	 * The text and the attributes of every planned path are compared with a fresh read; the
	 * markup hash is reported separately, because a save filter may normalize bytes without
	 * changing a word.
	 *
	 * @param array $planned Result of wi_gb_layout_apply().
	 * @param array $fresh   Map read from the database.
	 * @return array{ok:bool,problems:array<int,string>,markup_matches:bool}
	 */
	function wi_gb_layout_verify( $planned, $fresh ) {
		$problems     = array();
		$markup_ok    = true;
		$planned_map  = isset( $planned['maps']['after'] ) ? (array) $planned['maps']['after'] : array();
		foreach ( $planned_map as $path => $row ) {
			if ( ! isset( $fresh[ $path ] ) ) {
				$problems[] = sprintf( '%s: the block is gone after the write.', $path );
				continue;
			}
			if ( (string) $fresh[ $path ]['text'] !== (string) $row['text'] ) {
				$problems[] = sprintf( '%s: the stored text is not the planned text.', $path );
			}
			if ( (string) $fresh[ $path ]['attrs'] !== (string) $row['attrs'] ) {
				$problems[] = sprintf( '%s: the stored attributes are not the planned attributes.', $path );
			}
			if ( (string) $fresh[ $path ]['html'] !== (string) $row['html'] ) {
				$markup_ok = false;
			}
		}
		foreach ( array_keys( $fresh ) as $path ) {
			if ( ! isset( $planned_map[ $path ] ) ) {
				$problems[] = sprintf( '%s: a block appeared that the plan did not create.', $path );
			}
		}
		return array(
			'ok'             => empty( $problems ),
			'problems'       => $problems,
			'markup_matches' => $markup_ok,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_backup' ) ) {
	/**
	 * Keep the last few page states so a wrong plan can be undone.
	 *
	 * One line per call, capped: three entries, each at most 100000 characters. The option is
	 * not autoloaded, so it costs nothing on a normal page load.
	 *
	 * @param int    $pid     Page id.
	 * @param string $content Content before the write.
	 * @param string $token   Backup token to return.
	 * @return string The token stored.
	 */
	function wi_gb_layout_backup( $pid, $content, $token = '' ) {
		$limits = wi_gb_layout_limits();
		$token  = '' !== $token ? $token : substr( md5( (string) $pid . '|' . microtime( true ) . '|' . (string) $content ), 0, 12 );
		$all    = get_option( 'wi_gb_layout_backups', array() );
		$all    = is_array( $all ) ? $all : array();
		$all[ $token ] = array(
			'page_id' => (int) $pid,
			'time'    => time(),
			'user'    => get_current_user_id(),
			'md5'     => md5( (string) $content ),
			'chars'   => strlen( (string) $content ),
			'content' => substr( (string) $content, 0, $limits['backup_chars'] ),
		);
		if ( count( $all ) > $limits['backup_keep'] ) {
			$all = array_slice( $all, -$limits['backup_keep'], null, true );
		}
		update_option( 'wi_gb_layout_backups', $all, false );
		return $token;
	}
}

if ( ! function_exists( 'wi_gb_layout_before_markup' ) ) {
	/**
	 * The old markup of every touched block, capped so one answer stays readable.
	 *
	 * @param array $log Operation log with before_html.
	 * @return array{0:array,1:bool} Rows and whether the cap cut something.
	 */
	function wi_gb_layout_before_markup( $log ) {
		$limits = wi_gb_layout_limits();
		$rows   = array();
		$total  = 0;
		$capped = false;
		$seen   = array();
		foreach ( (array) $log as $entry ) {
			$path = isset( $entry['path'] ) ? (string) $entry['path'] : '';
			if ( '' === $path || isset( $seen[ $path ] ) ) {
				continue;
			}
			$seen[ $path ] = true;
			$html          = isset( $entry['before_html'] ) ? (string) $entry['before_html'] : '';
			if ( '' === $html ) {
				continue;
			}
			$cut = false;
			if ( strlen( $html ) > $limits['before_each'] ) {
				$capped = true;
				$cut    = true;
				$html   = substr( $html, 0, $limits['before_each'] );
			}
			if ( $total + strlen( $html ) > $limits['before_total'] ) {
				$capped = true;
				break;
			}
			$total += strlen( $html );
			$rows[] = array(
				'path'      => $path,
				'html'      => $html,
				'truncated' => $cut,
			);
		}
		return array( $rows, $capped );
	}
}

if ( ! function_exists( 'wi_gb_layout_resolve_page' ) ) {
	/**
	 * Which page a call addresses.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     registration|thankyou|webinar.
	 * @return array{pid:int,surface:string}
	 */
	function wi_gb_layout_resolve_page( $campaign_id, $surface ) {
		$known   = array( 'registration', 'thankyou', 'webinar', 'replay', 'closed' );
		$surface = in_array( (string) $surface, $known, true ) ? (string) $surface : 'registration';
		$pid     = function_exists( 'wi_gb_page_id' ) ? (int) wi_gb_page_id( (int) $campaign_id, $surface ) : 0;
		return array(
			'pid'     => $pid,
			'surface' => $surface,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_block_is_known' ) ) {
	/**
	 * Whether this site knows the block type.
	 *
	 * @param string $name Block name.
	 * @return bool True when the type is registered, and also when the registry cannot be asked.
	 */
	function wi_gb_layout_block_is_known( $name ) {
		$name = (string) $name;
		if ( '' === $name || ! class_exists( 'WP_Block_Type_Registry' ) ) {
			// Without the registry nothing can be verified, so no alarm is raised on a guess.
			return true;
		}
		return (bool) WP_Block_Type_Registry::get_instance()->is_registered( $name );
	}
}

if ( ! function_exists( 'wi_gb_layout_block_is_dynamic' ) ) {
	/**
	 * Whether a block type renders on the server and therefore stores no markup of its own.
	 *
	 * A dynamic block (render_callback set) writes no HTML into the page content, so its markup
	 * can never drift. Only static blocks are part of the roundtrip check.
	 *
	 * @param string $name Block name.
	 * @return bool
	 */
	function wi_gb_layout_block_is_dynamic( $name ) {
		$name = (string) $name;
		if ( '' === $name || ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return false;
		}
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		return ( is_object( $type ) && ! empty( $type->render_callback ) );
	}
}

if ( ! function_exists( 'wi_gb_layout_heading_level' ) ) {
	/**
	 * The heading level a core/heading block prints.
	 *
	 * The tag in the markup is the truth; the level attribute is only a fallback, because
	 * WordPress leaves it out for h2.
	 *
	 * @param array $block Parsed block.
	 * @return int 1 to 6, 2 when nothing can be read.
	 */
	function wi_gb_layout_heading_level( $block ) {
		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		if ( preg_match( '/<h([1-6])[\s>]/i', $html, $match ) ) {
			return (int) $match[1];
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		if ( isset( $attrs['level'] ) && (int) $attrs['level'] >= 1 && (int) $attrs['level'] <= 6 ) {
			return (int) $attrs['level'];
		}
		return 2;
	}
}

if ( ! function_exists( 'wi_gb_layout_risk_rows' ) ) {
	/**
	 * One row per named block, in document order, with the paths of wi_gb_flatten_blocks.
	 *
	 * Free text between blocks (blockName null) is not a block and is skipped, its children are
	 * still walked. The row keeps what the checks need: the markup, the attributes as written,
	 * the number of direct children, whether the type renders on the server and, for a heading,
	 * its level.
	 *
	 * @param array  $blocks Parsed blocks.
	 * @param string $path   Path of the parent (recursion).
	 * @param array  $out    Accumulator (by ref).
	 * @return array<string,array> path => {name, html, attrs, children, dynamic, level}
	 */
	function wi_gb_layout_risk_rows( $blocks, $path = '', &$out = array() ) {
		foreach ( (array) $blocks as $i => $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$here = ( '' === $path ) ? (string) (int) $i : $path . '.' . (int) $i;
			$name = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
			if ( '' !== $name ) {
				$out[ $here ] = array(
					'name'     => $name,
					'html'     => isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '',
					'attrs'    => ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) ? (string) wp_json_encode( $block['attrs'] ) : '',
					'children' => ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) ? count( $block['innerBlocks'] ) : 0,
					'dynamic'  => wi_gb_layout_block_is_dynamic( $name ),
					'level'    => ( 'core/heading' === $name ) ? wi_gb_layout_heading_level( $block ) : 0,
				);
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				wi_gb_layout_risk_rows( $block['innerBlocks'], $here, $out );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_hard_warning_codes' ) ) {
	/**
	 * The warning codes that stop a real write.
	 *
	 * Everything else is a hint: a heading jump, a page without a heading and empty content are
	 * reported and never block, so a page that already carries them stays editable.
	 *
	 * @return string[]
	 */
	function wi_gb_layout_hard_warning_codes() {
		return array( 'unknown_block', 'roundtrip_unstable' );
	}
}

if ( ! function_exists( 'wi_gb_layout_warning_counts' ) ) {
	/**
	 * How often each warning code stands in one reading.
	 *
	 * @param array $warnings Rows of wi_gb_layout_check().
	 * @return array<string,int> code => count
	 */
	function wi_gb_layout_warning_counts( $warnings ) {
		$counts = array();
		foreach ( (array) $warnings as $row ) {
			$code = isset( $row['code'] ) ? (string) $row['code'] : '';
			if ( '' === $code ) {
				continue;
			}
			$counts[ $code ] = isset( $counts[ $code ] ) ? (int) $counts[ $code ] + 1 : 1;
		}
		return $counts;
	}
}

if ( ! function_exists( 'wi_gb_layout_new_warnings' ) ) {
	/**
	 * The warnings that stand more often than in the earlier reading, counted per code.
	 *
	 * A path is not part of the identity: insert, delete, move and wrap shift indices, so the
	 * same warning would look new at a new path. Only the number per code decides; the path
	 * stays in the message.
	 *
	 * @param array $warnings Rows of the new reading.
	 * @param array $before   Counts per code of the old reading.
	 * @return array<int,array> Rows of the new reading that go beyond the old count.
	 */
	function wi_gb_layout_new_warnings( $warnings, $before ) {
		$seen = array();
		$out  = array();
		foreach ( (array) $warnings as $row ) {
			$code          = isset( $row['code'] ) ? (string) $row['code'] : '';
			$seen[ $code ] = isset( $seen[ $code ] ) ? (int) $seen[ $code ] + 1 : 1;
			$known         = isset( $before[ $code ] ) ? (int) $before[ $code ] : 0;
			if ( (int) $seen[ $code ] > $known ) {
				$out[] = $row;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_layout_check' ) ) {
	/**
	 * What could break when this block content is rendered, read only.
	 *
	 * Five checks, none of them writes a byte:
	 *  a) roundtrip: the content must read the same after being written and read again. A block
	 *     that changes on the second reading is named by its path, because a later save would
	 *     rewrite it silently; when no static block can be blamed the path is empty.
	 *  b) unknown_block: every block type must be registered on this site, otherwise the block
	 *     renders as its fallback or not at all.
	 *  c) dynamic blocks (render_callback set) store no markup, so they are never part of a).
	 *  d) heading_jump: a heading that skips more than one level, and no_heading: a page of five
	 *     or more content blocks without any heading.
	 *  e) empty_content: content that renders nothing.
	 *
	 * Only unknown_block and roundtrip_unstable are hard, see wi_gb_layout_hard_warning_codes();
	 * the other three are hints and never stop a write.
	 *
	 * "blocks" counts content blocks (blocks without children), which is the count the heading
	 * rule uses: a container adds structure, not a paragraph to read. "safe" is true when the
	 * content carries no warning and its markup survives a second reading; a writer compares two
	 * readings of the same page to see which warnings are new, because an old page may carry a
	 * warning and still be editable.
	 *
	 * @param string $content Block markup (post_content).
	 * @return array{safe:bool,blocks:int,roundtrip:bool,warnings:array<int,array{code:string,path:string,message:string}>}
	 */
	function wi_gb_layout_check( $content ) {
		$result = array(
			'safe'      => true,
			'blocks'    => 0,
			'roundtrip' => true,
			'warnings'  => array(),
		);
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return $result;
		}
		$content = (string) $content;
		if ( '' === trim( $content ) ) {
			$result['safe']       = false;
			$result['warnings'][] = array(
				'code'    => 'empty_content',
				'path'    => '',
				'message' => 'The content is empty, so the page would render nothing.',
			);
			return $result;
		}

		$tree = parse_blocks( $content );
		$rows = wi_gb_layout_risk_rows( $tree );

		// b) a block type this site does not know cannot render the way the plan expects.
		foreach ( $rows as $path => $row ) {
			if ( wi_gb_layout_block_is_known( $row['name'] ) ) {
				continue;
			}
			$result['warnings'][] = array(
				'code'    => 'unknown_block',
				'path'    => (string) $path,
				'message' => sprintf( 'The block type "%s" is not registered on this site, so it would not render as planned.', (string) $row['name'] ),
			);
		}

		// d) headings step by one level, and a page with enough content carries one.
		$content_blocks = 0;
		$headings       = array();
		foreach ( $rows as $path => $row ) {
			if ( 0 === (int) $row['children'] ) {
				$content_blocks++;
			}
			if ( (int) $row['level'] > 0 ) {
				$headings[] = array(
					'path'  => (string) $path,
					'level' => (int) $row['level'],
				);
			}
		}
		$result['blocks'] = $content_blocks;
		$previous         = null;
		foreach ( $headings as $heading ) {
			if ( null !== $previous && abs( (int) $heading['level'] - (int) $previous['level'] ) > 1 ) {
				$result['warnings'][] = array(
					'code'    => 'heading_jump',
					'path'    => (string) $heading['path'],
					'message' => sprintf( 'The heading jumps from h%d to h%d; one step at a time keeps the page readable.', (int) $previous['level'], (int) $heading['level'] ),
				);
			}
			$previous = $heading;
		}
		if ( empty( $headings ) && $content_blocks >= 5 ) {
			$result['warnings'][] = array(
				'code'    => 'no_heading',
				'path'    => '',
				'message' => sprintf( 'The page has %d content blocks and no heading, so a reader cannot see its structure.', $content_blocks ),
			);
		}

		// a) and c) the markup of every static block must survive one more reading unchanged.
		$once   = serialize_blocks( $tree );
		$second = parse_blocks( $once );
		$twice  = serialize_blocks( $second );
		$result['roundtrip'] = ( $twice === $once );
		if ( ! $result['roundtrip'] ) {
			$after    = wi_gb_layout_risk_rows( $second );
			$unstable = array();
			foreach ( $rows as $path => $row ) {
				if ( ! empty( $row['dynamic'] ) ) {
					continue;
				}
				$now = isset( $after[ $path ] ) ? $after[ $path ] : null;
				if ( null === $now
					|| (int) $now['children'] !== (int) $row['children']
					|| (string) $now['html'] !== (string) $row['html']
					|| (string) $now['attrs'] !== (string) $row['attrs'] ) {
					$unstable[ (string) $path ] = $row;
				}
			}
			if ( empty( $unstable ) ) {
				// No static block can be blamed (the difference sits in a block that renders on
				// the server, or in free text between blocks), so the path stays empty.
				$result['warnings'][] = array(
					'code'    => 'roundtrip_unstable',
					'path'    => '',
					'message' => 'The markup changes when it is read and written again outside any static block, so a later save would rewrite it.',
				);
			}
			foreach ( $unstable as $path => $row ) {
				$result['warnings'][] = array(
					'code'    => 'roundtrip_unstable',
					'path'    => (string) $path,
					'message' => sprintf( 'The block "%s" changes when it is read and written again, so a later save would rewrite it.', (string) $row['name'] ),
				);
			}
		}

		$result['safe'] = empty( $result['warnings'] ) && $result['roundtrip'];
		return $result;
	}
}
