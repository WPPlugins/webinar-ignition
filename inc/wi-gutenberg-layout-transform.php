<?php
if ( ! function_exists( 'wi_gb_layout_transform_family' ) ) {
	/**
	 * The block types one text block may become, and what travels with it.
	 *
	 * A type change is not "rebuild the block": the inline content has to survive it. The
	 * family is therefore small on purpose. Paragraph and heading both wrap inline content in
	 * one tag, so bold, italic and links stay exactly as they were.
	 *
	 * Quote stays out of the family until its markup form is measured against the editor: a real
	 * core/quote carries its text inside an extra <p>, and building it by hand would produce a
	 * block the editor rejects when it saves next. A list item lives inside a list, a button
	 * inside a buttons row, a separator carries no text: each has its own context.
	 *
	 * @return string[]
	 */
	function wi_gb_layout_transform_family() {
		return array( 'core/paragraph', 'core/heading' );
	}
}

if ( ! function_exists( 'wi_gb_layout_inline_text' ) ) {
	/**
	 * The inline content of one leaf block, without its own wrapper tag.
	 *
	 * "<p>Hallo <strong>Welt</strong></p>" becomes "Hallo <strong>Welt</strong>". Only the
	 * outermost tag pair is removed, so every inner tag the author wrote stays.
	 *
	 * @param array $node Parsed block.
	 * @return string
	 */
	function wi_gb_layout_inline_text( $node ) {
		$html = isset( $node['innerHTML'] ) ? (string) $node['innerHTML'] : '';
		$html = trim( $html );
		if ( '' === $html ) {
			return '';
		}
		$html = (string) preg_replace( '/^<[^>]+>/', '', $html );
		$html = (string) preg_replace( '/<\/[^>]+>$/', '', $html );
		return trim( $html );
	}
}

if ( ! function_exists( 'wi_gb_layout_op_transform' ) ) {
	/**
	 * transform: change the type of one text block and keep its content.
	 *
	 * The source must be a leaf of the text family, the target must be buildable by
	 * wi_gb_layout_build_block(), and the inline content is rebuilt inside the new wrapper.
	 * Anchor and a custom class travel along; a heading takes its level from "attributes.level".
	 * Everything else on the source would be lost silently, so it is named under
	 * "dropped" in the answer instead of disappearing.
	 *
	 * @param array $blocks Tree (by ref).
	 * @param array $path   Target path.
	 * @param array $op     Operation.
	 * @param array $report Filled with from, to and dropped on success.
	 * @return true|array
	 */
	function wi_gb_layout_op_transform( &$blocks, $path, $op, &$report = null ) {
		$name = isset( $op['name'] ) ? trim( (string) $op['name'] ) : '';
		if ( '' === $name ) {
			return wi_gb_layout_error( 'invalid_value', 'transform.name: the block type it should become is required, for example "core/heading".' );
		}
		$node = wi_gb_layout_node( $blocks, $path );
		if ( null === $node || empty( $node['blockName'] ) ) {
			return wi_gb_layout_error( 'path_not_found', 'transform: no block exists at this path.' );
		}
		$from = (string) $node['blockName'];
		$family = wi_gb_layout_transform_family();
		if ( ! in_array( $from, $family, true ) ) {
			return wi_gb_layout_error(
				'not_a_text_block',
				sprintf(
					'transform: a block of type "%1$s" cannot change its type here. This writer changes the type of a text block only (%2$s). A list item belongs to its list, a button to its buttons row and an image carries no text: replace one of those with delete plus insert, which keeps the wrapper around it. Nothing was written.',
					$from,
					implode( ', ', $family )
				)
			);
		}
		if ( wi_gb_layout_child_count( $node ) > 0 ) {
			return wi_gb_layout_error( 'is_container', 'transform: this block holds other blocks, so it is a container and has no text of its own. Address one of its children instead. Nothing was written.' );
		}
		if ( $name === $from ) {
			return wi_gb_layout_error( 'same_type', sprintf( 'transform: the block is already "%s". To change only its level or its attributes use set_attributes. Nothing was written.', $from ) );
		}
		if ( ! in_array( $name, $family, true ) ) {
			return wi_gb_layout_error(
				'unsupported_block',
				sprintf( 'transform: "%1$s" is not a type this writer can build from a text block. Supported: %2$s. Nothing was written.', $name, implode( ', ', $family ) )
			);
		}
		$registry = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance()->get_registered( $name ) : null;
		if ( ! $registry ) {
			return wi_gb_layout_error( 'unknown_block', sprintf( 'transform: "%s" is not a registered block type on this site. Nothing was written.', $name ) );
		}

		// What travels: the inline text itself, the anchor and a custom class. Alignment does not:
		// WordPress prints it as generated classes, and this writer only merges attributes it can
		// print itself (the same rule set_attributes follows). It is reported under "dropped" and
		// set_style is the operation that brings it back.
		$source_attrs = ( isset( $node['attrs'] ) && is_array( $node['attrs'] ) ) ? $node['attrs'] : array();
		$carry        = array();
		foreach ( array( 'anchor', 'className' ) as $key ) {
			if ( isset( $source_attrs[ $key ] ) && '' !== (string) $source_attrs[ $key ] ) {
				$carry[ $key ] = $source_attrs[ $key ];
			}
		}
		$given = ( isset( $op['attributes'] ) && is_array( $op['attributes'] ) ) ? $op['attributes'] : array();
		$attrs = array_merge( $carry, $given );
		if ( 'core/heading' === $name ) {
			if ( isset( $attrs['level'] ) ) {
				$attrs['level'] = max( 1, min( 6, (int) $attrs['level'] ) );
			} elseif ( 'core/heading' === $from && isset( $source_attrs['level'] ) ) {
				$attrs['level'] = (int) $source_attrs['level'];
			} else {
				$attrs['level'] = 2;
			}
		} else {
			// A quote and a paragraph carry no level; sending one would be refused by the schema.
			unset( $attrs['level'] );
		}

		$dropped = array();
		foreach ( array_keys( $source_attrs ) as $key ) {
			if ( ! isset( $attrs[ $key ] ) ) {
				$dropped[] = (string) $key;
			}
		}

		$text  = wi_gb_layout_inline_text( $node );
		$built = wi_gb_layout_build_block(
			array(
				'name'       => $name,
				'attributes' => $attrs,
				'text'       => $text,
			)
		);
		if ( is_wp_error( $built ) ) {
			return wi_gb_layout_error( $built->get_error_code(), 'transform: ' . $built->get_error_message() );
		}
		// Attributes whose truth is the markup (anchor, class) go through the same writer
		// set_attributes uses, so an id really lands in the new outer tag instead of sitting
		// in the comment only.
		if ( ! empty( $carry ) && function_exists( 'wi_gb_layout_op_set_attributes' ) ) {
			$single = array( $built );
			$printed = wi_gb_layout_op_set_attributes( $single, array( 0 ), array( 'attributes' => $carry ) );
			if ( true !== $printed ) {
				$msg = is_array( $printed ) && isset( $printed['error'] ) ? (string) $printed['error'] : 'the attributes could not be printed into the new markup.';
				return wi_gb_layout_error( 'no_markup', 'transform: ' . $msg . ' Nothing was written.' );
			}
			$built = $single[0];
		}
		if ( ! wi_gb_layout_replace_at( $blocks, $path, $built ) ) {
			return wi_gb_layout_error( 'path_not_found', 'transform: the block could not be replaced in place. Nothing was written.' );
		}
		if ( count( $path ) > 1 ) {
			// The parent's innerContent still carries the old separator text: resync it.
			$parent_path = array_slice( $path, 0, -1 );
			$parent      = wi_gb_layout_node( $blocks, $parent_path );
			if ( null !== $parent && function_exists( 'wi_gb_layout_sync_container' ) ) {
				wi_gb_layout_sync_container( $parent );
				wi_gb_layout_replace_at( $blocks, $parent_path, $parent );
			}
		}
		$report = array(
			'from'    => $from,
			'to'      => $name,
			'dropped' => $dropped,
		);
		return true;
	}
}