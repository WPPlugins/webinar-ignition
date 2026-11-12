<?php
/**
 * G4 of the block layout writer: structure.
 *
 * insert, delete, move, duplicate and wrap change the shape of a page, not its words. Every
 * change happens on the in-memory copy, and only the containers a change really touched are
 * resynced before serializing, so an untouched container keeps its bytes and a touched one
 * never loses a child.
 *
 * The markup of a new block comes from a small explicit table: these are the shapes WordPress
 * saves for the block types this writer offers (measured in the block editor on staging
 * 2026-11-07). A type without a shape is refused, never approximated.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_gb_layout_build_shapes' ) ) {
	/**
	 * The block types insert and wrap can build.
	 *
	 * @return array<string,array>
	 */
	function wi_gb_layout_build_shapes() {
		return array(
			'core/paragraph' => array( 'tag' => 'p', 'class' => '' ),
			'core/heading'   => array( 'tag' => 'h2', 'class' => 'wp-block-heading' ),
			'core/list'      => array( 'tag' => 'ul', 'class' => 'wp-block-list' ),
			'core/list-item' => array( 'tag' => 'li', 'class' => '' ),
			'core/quote'     => array( 'tag' => 'blockquote', 'class' => 'wp-block-quote' ),
			'core/button'    => array( 'tag' => 'div', 'class' => 'wp-block-button', 'special' => 'button' ),
			'core/buttons'   => array( 'tag' => 'div', 'class' => 'wp-block-buttons' ),
			'core/image'     => array( 'tag' => 'figure', 'class' => 'wp-block-image', 'special' => 'image' ),
			'core/separator' => array( 'tag' => 'hr', 'class' => 'wp-block-separator has-alpha-channel-opacity', 'special' => 'separator' ),
			'core/spacer'    => array( 'tag' => 'div', 'class' => 'wp-block-spacer', 'special' => 'spacer' ),
			'core/group'     => array( 'tag' => 'div', 'class' => 'wp-block-group' ),
			'core/columns'   => array( 'tag' => 'div', 'class' => 'wp-block-columns' ),
			'core/column'    => array( 'tag' => 'div', 'class' => 'wp-block-column' ),
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_build_block' ) ) {
	/**
	 * Build one block (recursively) from a plan: { name, attributes, text, inner_blocks[] }.
	 *
	 * @param mixed $spec  Spec.
	 * @param int   $depth Recursion depth.
	 * @return array|WP_Error
	 */
	function wi_gb_layout_build_block( $spec, $depth = 0 ) {
		if ( $depth > 6 ) {
			return new WP_Error( 'too_deep', 'insert: the block tree is deeper than 6 levels.' );
		}
		if ( ! is_array( $spec ) ) {
			return new WP_Error( 'invalid_value', 'insert.block: expected an object like {"name":"core/paragraph","text":"…"}.' );
		}
		$name = isset( $spec['name'] ) ? (string) $spec['name'] : '';
		if ( '' === $name ) {
			return new WP_Error( 'invalid_value', 'insert.block.name: a registered block name is required, for example core/paragraph.' );
		}
		$shapes = wi_gb_layout_build_shapes();
		if ( ! isset( $shapes[ $name ] ) ) {
			return new WP_Error(
				'unsupported_block',
				sprintf( 'insert: "%s" cannot be built safely by this writer yet. Supported: %s. Nothing was written.', $name, implode( ', ', array_keys( $shapes ) ) )
			);
		}
		$registry = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance()->get_registered( $name ) : null;
		if ( ! $registry ) {
			return new WP_Error( 'unknown_block', sprintf( 'insert: "%s" is not a registered block type on this site.', $name ) );
		}
		$shape = $shapes[ $name ];
		// Attributes whose truth is the markup (url, alt, href, rel) are printed into the new
		// block and never stored in the comment, exactly like WordPress does. Everything else is
		// checked against the block type schema.
		$given  = ( isset( $spec['attributes'] ) && is_array( $spec['attributes'] ) ) ? $spec['attributes'] : array();
		$schema = wi_gb_layout_type_attributes( $name );
		$print  = array();
		$stored = array();
		foreach ( $given as $key => $value ) {
			if ( isset( $schema[ $key ] ) && is_array( $schema[ $key ] ) && ! empty( $schema[ $key ]['source'] ) ) {
				$print[ (string) $key ] = $value;
			} else {
				$stored[ (string) $key ] = $value;
			}
		}
		if ( ! empty( $stored ) ) {
			$check = wi_gb_layout_validate_attributes( $name, $stored );
			if ( empty( $check['ok'] ) ) {
				return new WP_Error( (string) $check['code'], (string) $check['error'] );
			}
		}
		$attrs = array_merge( $stored, $print );
		$text = isset( $spec['text'] ) ? trim( wp_kses_post( (string) $spec['text'] ) ) : '';
		$kids = array();
		if ( isset( $spec['inner_blocks'] ) && is_array( $spec['inner_blocks'] ) ) {
			foreach ( $spec['inner_blocks'] as $child ) {
				$built = wi_gb_layout_build_block( $child, $depth + 1 );
				if ( is_wp_error( $built ) ) {
					return $built;
				}
				$kids[] = $built;
			}
		}

		$tag   = $shape['tag'];
		$class = $shape['class'];
		if ( 'core/heading' === $name ) {
			$level           = isset( $attrs['level'] ) ? max( 1, min( 6, (int) $attrs['level'] ) ) : 2;
			$attrs['level']  = $level;
			$stored['level'] = $level;
			$tag             = 'h' . $level;
		}
		$open  = '<' . $tag . ( '' !== $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>';
		$close = '</' . $tag . '>';

		if ( isset( $shape['special'] ) ) {
			if ( 'button' === $shape['special'] ) {
				$url   = isset( $attrs['url'] ) ? (string) esc_url_raw( (string) $attrs['url'] ) : '';
				$open  = '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"' . ( '' !== $url ? ' href="' . esc_attr( $url ) . '"' : '' ) . '>';
				$close = '</a></div>';
			} elseif ( 'image' === $shape['special'] ) {
				$url = isset( $attrs['url'] ) ? (string) esc_url_raw( (string) $attrs['url'] ) : '';
				if ( '' === $url ) {
					return new WP_Error( 'invalid_value', 'insert: a core/image needs attributes.url (the picture URL). Nothing was written.' );
				}
				$alt   = isset( $attrs['alt'] ) ? (string) $attrs['alt'] : '';
				$id    = isset( $attrs['id'] ) ? absint( $attrs['id'] ) : 0;
				$size  = isset( $attrs['sizeSlug'] ) ? sanitize_key( (string) $attrs['sizeSlug'] ) : 'large';
				$open  = '<figure class="wp-block-image size-' . esc_attr( $size ) . '"><img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $alt ) . '"' . ( $id > 0 ? ' class="wp-image-' . (int) $id . '"' : '' ) . '/>';
				$close = '</figure>';
				$text  = '';
			} elseif ( 'separator' === $shape['special'] ) {
				$open  = '<hr class="wp-block-separator has-alpha-channel-opacity"/>';
				$close = '';
				$text  = '';
			} elseif ( 'spacer' === $shape['special'] ) {
				$height = isset( $attrs['height'] ) ? (string) $attrs['height'] : '40px';
				$open   = '<div style="height:' . esc_attr( $height ) . '" aria-hidden="true" class="wp-block-spacer">';
				$close  = '</div>';
				$text   = '';
			}
		}

		if ( ! empty( $kids ) ) {
			// A container's innerHTML is only its own wrapper text (open tag, the separators
			// between children, close tag). The children travel in innerContent placeholders and
			// in innerBlocks; parse_blocks() reads it exactly this way.
			$inner = array( $open );
			foreach ( $kids as $i => $kid ) {
				if ( $i > 0 ) {
					$inner[] = "\n\n";
				}
				$inner[] = null;
			}
			$inner[]    = $close;
			$inner_html = $open . str_repeat( "\n\n", max( 0, count( $kids ) - 1 ) ) . $close;
		} else {
			$inner      = array( $open . $text . $close );
			$inner_html = $open . $text . $close;
		}

		return array(
			'blockName'    => $name,
			'attrs'        => $stored,
			'innerBlocks'  => $kids,
			'innerHTML'    => $inner_html,
			'innerContent' => $inner,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_wrap_nodes' ) ) {
	/**
	 * One container around already built child blocks.
	 *
	 * @param string $name  core/group, core/columns or core/column.
	 * @param array  $nodes Child blocks.
	 * @return array|WP_Error
	 */
	function wi_gb_layout_wrap_nodes( $name, $nodes ) {
		$shapes = wi_gb_layout_build_shapes();
		if ( ! isset( $shapes[ $name ] ) ) {
			return new WP_Error( 'unsupported_block', 'wrap: ' . $name . ' cannot be built.' );
		}
		$shape = $shapes[ $name ];
		$attrs = ( 'core/group' === $name ) ? array( 'layout' => array( 'type' => 'constrained' ) ) : array();
		$open  = '<' . $shape['tag'] . ' class="' . $shape['class'] . '">';
		$close = '</' . $shape['tag'] . '>';
		$inner = array( $open );
		foreach ( $nodes as $i => $node ) {
			if ( $i > 0 ) {
				$inner[] = "\n\n";
			}
			$inner[] = null;
		}
		$inner[] = $close;
		return array(
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => array_values( $nodes ),
			'innerHTML'    => $open . str_repeat( "\n\n", max( 0, count( $nodes ) - 1 ) ) . $close,
			'innerContent' => $inner,
		);
	}
}

if ( ! function_exists( 'wi_gb_layout_sync_container' ) ) {
	/**
	 * Rebuild a container's markup from its children, keeping its own outer tag.
	 *
	 * @param array $block Block (by ref).
	 * @return bool
	 */
	function wi_gb_layout_sync_container( &$block ) {
		if ( empty( $block['innerBlocks'] ) || ! is_array( $block['innerBlocks'] ) ) {
			return true;
		}
		$kids = array();
		foreach ( $block['innerBlocks'] as $kid ) {
			if ( is_array( $kid ) && ! empty( $kid['blockName'] ) ) {
				$kids[] = $kid;
			}
		}
		if ( empty( $kids ) ) {
			return true;
		}
		$edges = wi_gb_layout_edges( isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '' );
		if ( null === $edges ) {
			return false;
		}
		$gaps = str_repeat( "\n\n", max( 0, count( $kids ) - 1 ) );
		$block['innerHTML'] = $edges['lead'] . $edges['open'] . $gaps . $edges['close'] . $edges['trail'];
		$inner              = array( $edges['lead'] . $edges['open'] );
		foreach ( $kids as $i => $kid ) {
			if ( $i > 0 ) {
				$inner[] = "\n\n";
			}
			$inner[] = null;
		}
		$inner[]               = $edges['close'] . $edges['trail'];
		$block['innerContent'] = $inner;
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_children_ref' ) ) {
	/**
	 * A reference to the child list of a parent path (empty path = the top level).
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $parent Parent path.
	 * @return array Reference to the child list.
	 */
	function &wi_gb_layout_children_ref( &$blocks, $parent ) {
		$node = &$blocks;
		foreach ( (array) $parent as $idx ) {
			$idx = (int) $idx;
			if ( ! isset( $node[ $idx ]['innerBlocks'] ) ) {
				return $node;
			}
			$node = &$node[ $idx ]['innerBlocks'];
		}
		return $node;
	}
}

if ( ! function_exists( 'wi_gb_layout_remove_at' ) ) {
	/**
	 * Take the block at a path out of the tree and hand it back.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @param int   $depth  Recursion depth.
	 * @return array|null The removed block.
	 */
	function wi_gb_layout_remove_at( &$blocks, $path, $depth = 0 ) {
		$idx = (int) $path[ $depth ];
		if ( ! isset( $blocks[ $idx ] ) || ! is_array( $blocks[ $idx ] ) ) {
			return null;
		}
		if ( count( $path ) - 1 === $depth ) {
			$node = $blocks[ $idx ];
			array_splice( $blocks, $idx, 1 );
			return $node;
		}
		if ( empty( $blocks[ $idx ]['innerBlocks'] ) || ! is_array( $blocks[ $idx ]['innerBlocks'] ) ) {
			return null;
		}
		$removed = wi_gb_layout_remove_at( $blocks[ $idx ]['innerBlocks'], $path, $depth + 1 );
		if ( null !== $removed ) {
			wi_gb_layout_sync_container( $blocks[ $idx ] );
		}
		return $removed;
	}
}

if ( ! function_exists( 'wi_gb_layout_insert_at' ) ) {
	/**
	 * Put a block at a position: parent "" is the top level, index null appends.
	 *
	 * @param array    $blocks Tree (by ref).
	 * @param array    $parent Parent path.
	 * @param int|null $index  Position, null appends.
	 * @param array    $node   Block to insert.
	 * @return true|WP_Error
	 */
	function wi_gb_layout_insert_at( &$blocks, $parent, $index, $node ) {
		if ( ! empty( $parent ) ) {
			$target = wi_gb_layout_node( $blocks, $parent );
			if ( null === $target ) {
				return new WP_Error( 'path_not_found', 'insert: the parent path does not exist. Read the page again with wi_reg_page_blocks.' );
			}
			if ( empty( $target['innerBlocks'] ) ) {
				return new WP_Error( 'not_a_container', 'insert: this parent block holds no children, so nothing can go inside it. Use a group, column, cover, columns or buttons, or insert next to it.' );
			}
			$list = &wi_gb_layout_children_ref( $blocks, $parent );
		} else {
			$list = &$blocks;
		}
		$count = count( $list );
		$at    = ( null === $index ) ? $count : (int) $index;
		if ( $at < 0 || $at > $count ) {
			return new WP_Error( 'invalid_value', sprintf( 'index: expected 0 to %d for this place. Nothing was written.', $count ) );
		}
		array_splice( $list, $at, 0, array( $node ) );
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_touch_parent' ) ) {
	/**
	 * Resync the containers above a structural change, deepest first.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Path of the changed block.
	 * @return void
	 */
	function wi_gb_layout_touch_parent( &$blocks, $path ) {
		$parent = array_slice( (array) $path, 0, -1 );
		while ( ! empty( $parent ) ) {
			$node = wi_gb_layout_node( $blocks, $parent );
			if ( null === $node ) {
				return;
			}
			if ( ! empty( $node['innerBlocks'] ) ) {
				wi_gb_layout_sync_container( $node );
				wi_gb_layout_replace_at( $blocks, $parent, $node );
			}
			$parent = array_slice( $parent, 0, -1 );
		}
	}
}

if ( ! function_exists( 'wi_gb_layout_op_insert' ) ) {
	/**
	 * insert: a new block at a position, built from the spec.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_insert( &$blocks, $op ) {
		$parent = wi_gb_layout_path( isset( $op['parent'] ) ? $op['parent'] : '' );
		if ( null === $parent ) {
			return wi_gb_layout_error( 'invalid_path', 'insert.parent: expected a path like "4.0" or "" for the top of the page.' );
		}
		if ( ! empty( $parent ) ) {
			$target = wi_gb_layout_node( $blocks, $parent );
			if ( null === $target ) {
				return wi_gb_layout_error( 'path_not_found', 'insert.parent: no block exists at this path.' );
			}
			if ( empty( $target['innerBlocks'] ) ) {
				return wi_gb_layout_error( 'not_a_container', 'insert.parent: this block holds no children. Use a group, column, cover, columns or buttons, or insert next to it.' );
			}
		}
		$node = wi_gb_layout_build_block( isset( $op['block'] ) ? $op['block'] : null );
		if ( is_wp_error( $node ) ) {
			return wi_gb_layout_error( $node->get_error_code(), $node->get_error_message() );
		}
		$index = ( isset( $op['index'] ) && is_scalar( $op['index'] ) && '' !== (string) $op['index'] ) ? (int) $op['index'] : null;
		$res   = wi_gb_layout_insert_at( $blocks, $parent, $index, $node );
		if ( is_wp_error( $res ) ) {
			return wi_gb_layout_error( $res->get_error_code(), $res->get_error_message() );
		}
		if ( ! empty( $parent ) ) {
			wi_gb_layout_touch_parent( $blocks, array_merge( $parent, array( 0 ) ) );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_delete' ) ) {
	/**
	 * delete: take a block out. Its markup travels back in the answer, so it can be inserted again.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Indices.
	 * @return true|array
	 */
	function wi_gb_layout_op_delete( &$blocks, $path ) {
		$node = wi_gb_layout_node( $blocks, $path );
		if ( null === $node ) {
			return wi_gb_layout_error( 'path_not_found', 'No block exists at this path.' );
		}
		if ( empty( $node['blockName'] ) ) {
			return wi_gb_layout_error( 'not_addressable', 'This path holds free whitespace, not a block.' );
		}
		$removed = wi_gb_layout_remove_at( $blocks, $path );
		if ( null === $removed ) {
			return wi_gb_layout_error( 'path_not_found', 'The block could not be taken out at this path.' );
		}
		wi_gb_layout_touch_parent( $blocks, $path );
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_move' ) ) {
	/**
	 * move: from one place to another (to_parent plus to_index).
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_move( &$blocks, $op ) {
		$from = wi_gb_layout_path( isset( $op['from'] ) ? $op['from'] : null );
		if ( null === $from || empty( $from ) ) {
			return wi_gb_layout_error( 'invalid_path', 'move.from: expected a block path like "4.0.0.1".' );
		}
		$node = wi_gb_layout_node( $blocks, $from );
		if ( null === $node || empty( $node['blockName'] ) ) {
			return wi_gb_layout_error( 'path_not_found', 'move.from: no block exists at this path.' );
		}
		$to_parent = wi_gb_layout_path( isset( $op['to_parent'] ) ? $op['to_parent'] : '' );
		if ( null === $to_parent ) {
			return wi_gb_layout_error( 'invalid_path', 'move.to_parent: expected a path or "" for the top of the page.' );
		}
		// A block cannot be moved into itself or into its own child.
		$from_key = implode( '.', $from ) . '.';
		$to_key   = implode( '.', $to_parent ) . '.';
		if ( 0 === strpos( $to_key, $from_key ) ) {
			return wi_gb_layout_error( 'invalid_value', 'move: a block cannot be moved inside itself. Nothing was written.' );
		}
		$taken = wi_gb_layout_remove_at( $blocks, $from );
		if ( null === $taken ) {
			return wi_gb_layout_error( 'path_not_found', 'move: the block could not be taken out.' );
		}
		wi_gb_layout_touch_parent( $blocks, $from );
		$index = ( isset( $op['to_index'] ) && is_scalar( $op['to_index'] ) && '' !== (string) $op['to_index'] ) ? (int) $op['to_index'] : null;
		$res   = wi_gb_layout_insert_at( $blocks, $to_parent, $index, $taken );
		if ( is_wp_error( $res ) ) {
			return wi_gb_layout_error( $res->get_error_code(), $res->get_error_message() );
		}
		if ( ! empty( $to_parent ) ) {
			wi_gb_layout_touch_parent( $blocks, array_merge( $to_parent, array( 0 ) ) );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_duplicate' ) ) {
	/**
	 * duplicate: a deep copy of a block, right behind it unless a place is named.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_duplicate( &$blocks, $op ) {
		$path = wi_gb_layout_path( isset( $op['path'] ) ? $op['path'] : null );
		if ( null === $path || empty( $path ) ) {
			return wi_gb_layout_error( 'invalid_path', 'duplicate.path: expected a block path like "4.0.0".' );
		}
		$node = wi_gb_layout_node( $blocks, $path );
		if ( null === $node || empty( $node['blockName'] ) ) {
			return wi_gb_layout_error( 'path_not_found', 'duplicate: no block exists at this path.' );
		}
		$parent = isset( $op['parent'] ) ? wi_gb_layout_path( $op['parent'] ) : array_slice( $path, 0, -1 );
		if ( null === $parent ) {
			return wi_gb_layout_error( 'invalid_path', 'duplicate.parent: expected a path or "" for the top of the page.' );
		}
		$index = null;
		if ( isset( $op['index'] ) && is_scalar( $op['index'] ) && '' !== trim( (string) $op['index'] ) ) {
			$index = (int) $op['index'];
		} elseif ( array_slice( $path, 0, -1 ) === $parent ) {
			$index = (int) end( $path ) + 1;
		}
		$res = wi_gb_layout_insert_at( $blocks, $parent, $index, $node );
		if ( is_wp_error( $res ) ) {
			return wi_gb_layout_error( $res->get_error_code(), $res->get_error_message() );
		}
		if ( ! empty( $parent ) ) {
			wi_gb_layout_touch_parent( $blocks, array_merge( $parent, array( 0 ) ) );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_layout_op_wrap' ) ) {
	/**
	 * wrap: put sibling blocks into one new group or into columns.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $op     Operation.
	 * @return true|array
	 */
	function wi_gb_layout_op_wrap( &$blocks, $op ) {
		$paths = ( isset( $op['paths'] ) && is_array( $op['paths'] ) ) ? array_values( $op['paths'] ) : array();
		if ( empty( $paths ) ) {
			return wi_gb_layout_error( 'invalid_value', 'wrap.paths: expected a list of block paths.' );
		}
		$kind = isset( $op['wrapper'] ) ? strtolower( (string) $op['wrapper'] ) : 'group';
		if ( ! in_array( $kind, array( 'group', 'columns' ), true ) ) {
			return wi_gb_layout_error( 'invalid_value', 'wrap.wrapper: expected "group" or "columns".' );
		}
		$parsed = array();
		foreach ( $paths as $one ) {
			$p = wi_gb_layout_path( $one );
			if ( null === $p || empty( $p ) ) {
				return wi_gb_layout_error( 'invalid_path', sprintf( 'wrap.paths: "%s" is not a block path.', is_scalar( $one ) ? (string) $one : 'object' ) );
			}
			$node = wi_gb_layout_node( $blocks, $p );
			if ( null === $node || empty( $node['blockName'] ) ) {
				return wi_gb_layout_error( 'path_not_found', 'wrap.paths: no block exists at ' . implode( '.', $p ) . '.' );
			}
			$parsed[] = $p;
		}
		$parent = array_slice( $parsed[0], 0, -1 );
		foreach ( $parsed as $p ) {
			if ( array_slice( $p, 0, -1 ) !== $parent ) {
				return wi_gb_layout_error( 'invalid_value', 'wrap.paths: all blocks must sit at the same level, otherwise they cannot go into one box. Nothing was written.' );
			}
		}
		usort(
			$parsed,
			static function ( $a, $b ) {
				return (int) end( $a ) <=> (int) end( $b );
			}
		);
		$index = (int) end( $parsed[0] );

		// Take them out last first, so the earlier indices stay valid.
		$taken = array();
		foreach ( array_reverse( $parsed ) as $p ) {
			$node = wi_gb_layout_remove_at( $blocks, $p );
			if ( null === $node ) {
				return wi_gb_layout_error( 'path_not_found', 'wrap: a block could not be taken out; nothing was written.' );
			}
			$taken[ implode( '.', $p ) ] = $node;
		}
		$ordered = array();
		foreach ( $parsed as $p ) {
			$key = implode( '.', $p );
			if ( isset( $taken[ $key ] ) ) {
				$ordered[] = $taken[ $key ];
			}
		}
		if ( 'group' === $kind ) {
			$wrapper = wi_gb_layout_wrap_nodes( 'core/group', $ordered );
		} else {
			$columns = array();
			foreach ( $ordered as $node ) {
				$columns[] = wi_gb_layout_wrap_nodes( 'core/column', array( $node ) );
			}
			$wrapper = wi_gb_layout_wrap_nodes( 'core/columns', $columns );
		}
		if ( is_wp_error( $wrapper ) ) {
			return wi_gb_layout_error( $wrapper->get_error_code(), $wrapper->get_error_message() );
		}
		$res = wi_gb_layout_insert_at( $blocks, $parent, $index, $wrapper );
		if ( is_wp_error( $res ) ) {
			return wi_gb_layout_error( $res->get_error_code(), $res->get_error_message() );
		}
		wi_gb_layout_touch_parent( $blocks, array_merge( $parent, array( $index ) ) );
		return true;
	}
}
