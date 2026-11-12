<?php
/**
 * The third door: the abilities of the editor that owns a page (Tobias 2026-11-07).
 *
 * A participant page can be built by Elementor, Divi, Thrive, Oxygen, Beaver Builder,
 * OptimizePress or WPBakery. Until now the agent could only answer "I cannot change that,
 * open the page in Elementor". WordPress ships the Abilities API (wp_get_abilities(),
 * wp_get_ability()), and the editors register their own abilities there: the block editor
 * plugin alone registers a whole gutenberg/ namespace. So the honest answer is no longer a
 * refusal with a door closed, it is a named editor plus the list of what that editor can do
 * here, plus one call that runs one of those abilities.
 *
 * Measured on staging (WordPress 7.1.4, 2026-11-07): 178 abilities, 87 webinarignition/, 67
 * gutenberg/, 14 suremails/, 7 woocommerce/, 3 core/. Elementor 4.3.6 registers its 24 only
 * while it is active. core/ carries three info abilities and no block or style ability.
 *
 * This file only reads: it names the editor, lists its abilities and answers two guard
 * questions. Nothing here writes a post, an option or a meta value.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_editor_registry' ) ) {
	/**
	 * The editors this door knows, with the ability namespace that belongs to each.
	 *
	 * "namespaces" holds only namespaces that wi_ability_namespace_allowed() also accepts,
	 * so a listed namespace is always one that may be called. An editor without a namespace
	 * of its own (Beaver Builder, OptimizePress, an unknown builder) still sees core/.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	function wi_editor_registry() {
		return array(
			'gutenberg'     => array(
				'label'      => 'Block editor',
				'namespaces' => array( 'gutenberg', 'core' ),
			),
			'elementor'     => array(
				'label'      => 'Elementor',
				'namespaces' => array( 'elementor', 'core' ),
			),
			'divi'          => array(
				'label'      => 'Divi Builder',
				'namespaces' => array( 'divi', 'core' ),
			),
			'thrive'        => array(
				'label'      => 'Thrive Architect',
				'namespaces' => array( 'thrive', 'core' ),
			),
			'oxygen'        => array(
				'label'      => 'Oxygen',
				'namespaces' => array( 'oxygen', 'core' ),
			),
			'beaver'        => array(
				'label'      => 'Beaver Builder',
				'namespaces' => array( 'core' ),
			),
			'optimizepress' => array(
				'label'      => 'OptimizePress',
				'namespaces' => array( 'core' ),
			),
			'wpbakery'      => array(
				'label'      => 'WPBakery Page Builder',
				'namespaces' => array( 'wpbakery', 'core' ),
			),
			'unknown'       => array(
				'label'      => 'Unknown editor',
				'namespaces' => array( 'core' ),
			),
		);
	}
}

if ( ! function_exists( 'wi_editor_key_from_label' ) ) {
	/**
	 * Map the builder NAME the kernel already produces to this file's editor key.
	 *
	 * WI_Capability_Kernel::page_builder_name() answers a display name ("Elementor",
	 * "Thrive Architect"), because it exists to finish a sentence for the host. Here the same
	 * fact is needed as a key. One source, two spellings, no second detection list.
	 *
	 * @param string $label Builder name.
	 * @return string Editor key, or '' when the label has no key.
	 */
	function wi_editor_key_from_label( $label ) {
		$map = array(
			'Elementor'       => 'elementor',
			'Divi'            => 'divi',
			'Beaver Builder'  => 'beaver',
			'Thrive Architect' => 'thrive',
			'OptimizePress'   => 'optimizepress',
			'Oxygen'          => 'oxygen',
			'WPBakery Page Builder' => 'wpbakery',
		);
		$label = trim( (string) $label );
		return isset( $map[ $label ] ) ? $map[ $label ] : '';
	}
}

if ( ! function_exists( 'wi_editor_is_active' ) ) {
	/**
	 * Is the plugin behind an editor switched on right now?
	 *
	 * An editor that owns a page but is switched off cannot answer an ability call, and the
	 * host has to hear that before the agent offers the route. The block editor is core, so
	 * it is always on.
	 *
	 * @param string $editor_key Editor key from wi_page_editor().
	 * @return bool
	 */
	function wi_editor_is_active( $editor_key ) {
		$checks = array(
			'gutenberg'     => true,
			'elementor'     => ( defined( 'ELEMENTOR_VERSION' ) || class_exists( '\Elementor\Plugin' ) ),
			'divi'          => ( defined( 'ET_BUILDER_VERSION' ) || defined( 'ET_BUILDER_PLUGIN_VERSION' ) || function_exists( 'et_setup_theme' ) ),
			'thrive'        => ( defined( 'TVD_VERSION' ) || class_exists( 'Thrive_Architect' ) || function_exists( 'tve_editor_init' ) ),
			// Dieselbe Frage wie in der Registry (inc/wi-builder-context.php), dieselbe Antwort:
			// Oxygen 6 setzt CT_VERSION, OXYGEN_VSB_VERSION und OxyEl nicht und meldet sich über
			// BREAKDANCE_MODE. Eine zweite, eigene Kopie der Prüfung war die Ursache dafür, dass
			// Oxygen 6 hier als "aus" galt.
			'oxygen'        => ( function_exists( 'wi_page_builder_oxygen_is_active' )
				? wi_page_builder_oxygen_is_active()
				: ( defined( 'CT_VERSION' ) || defined( 'OXYGEN_VSB_VERSION' ) || class_exists( 'OxyEl' ) ) ),
			'beaver'        => ( class_exists( 'FLBuilder' ) || defined( 'FL_BUILDER_VERSION' ) ),
			'optimizepress' => ( defined( 'OP3_VERSION' ) || defined( 'OP2_VERSION' ) || class_exists( 'OptimizePress' ) ),
			'wpbakery'      => ( defined( 'WPB_VC_VERSION' ) || defined( 'VCV_VERSION' ) ),
			'unknown'       => false,
		);
		$key = (string) $editor_key;
		return isset( $checks[ $key ] ) ? (bool) $checks[ $key ] : false;
	}
}

if ( ! function_exists( 'wi_editor_namespaces' ) ) {
	/**
	 * Ability namespaces that belong to one editor.
	 *
	 * @param string $editor_key Editor key.
	 * @return string[]
	 */
	function wi_editor_namespaces( $editor_key ) {
		$registry = wi_editor_registry();
		$key      = (string) $editor_key;
		if ( isset( $registry[ $key ]['namespaces'] ) ) {
			return (array) $registry[ $key ]['namespaces'];
		}
		return array( 'core' );
	}
}

if ( ! function_exists( 'wi_page_has_blocks' ) ) {
	/**
	 * Does this page's post_content hold a real block tree?
	 *
	 * One parsed block with a name is enough. Free text between blocks is not a block, and a
	 * page built by a shortcode or by another builder has no block name at all.
	 *
	 * @param int $post_id Page id.
	 * @return bool
	 */
	function wi_page_has_blocks( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id < 1 || ! function_exists( 'parse_blocks' ) ) {
			return false;
		}
		// Raw, not the display filter: the question is what stands in the post, not what a
		// filter would render out of it.
		$content = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( '' === trim( $content ) ) {
			return false;
		}
		$registry = class_exists( 'WP_Block_Type_Registry' ) ? WP_Block_Type_Registry::get_instance() : null;
		foreach ( (array) parse_blocks( $content ) as $block ) {
			if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
				continue;
			}
			// A leftover comment of an unregistered type is not a layout: only a type this site
			// really knows counts as a block.
			if ( $registry && ! $registry->is_registered( (string) $block['blockName'] ) ) {
				continue;
			}
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_page_editor' ) ) {
	/**
	 * Which editor owns the layout of a page.
	 *
	 * Returns key, label, active and the ability namespaces that belong to that editor. The
	 * builder detection is NOT re-invented here: the kernel already names Elementor, Divi,
	 * Beaver, Thrive, OptimizePress and Oxygen for its own honest message, and
	 * webinarignition_page_full_page_builder_meta() adds WPBakery, Bricks and Breakdance.
	 * A page with no builder meta belongs to the WordPress editor itself, so it answers
	 * "gutenberg": that is the page whose content is blocks.
	 *
	 * @param int $post_id Page id. 0 is allowed and answers "unknown".
	 * @return array<string,mixed>
	 */
	function wi_page_editor( $post_id ) {
		$post_id = (int) $post_id;
		$out     = array(
			'post_id'    => max( 0, $post_id ),
			'key'        => 'unknown',
			'label'      => 'Unknown editor',
			'active'     => false,
			'namespaces' => array( 'core' ),
			'owned_by'   => '',
		);
		if ( $post_id < 1 || ! get_post( $post_id ) ) {
			return $out;
		}

		$key           = '';
		$label         = '';
		$builder_named = false;

		$builder = '';
		if ( class_exists( 'WI_Capability_Kernel' ) && method_exists( 'WI_Capability_Kernel', 'page_builder_name' ) ) {
			$builder = (string) WI_Capability_Kernel::page_builder_name( $post_id );
		}
		if ( '' !== $builder ) {
			$builder_named = true;
			$label         = $builder;
			$key           = wi_editor_key_from_label( $builder );
		}

		// A named-but-unknown builder ("a page builder") leaves the key empty; the meta reader
		// below is the more precise of the two, so it gets the second word.
		if ( '' === $key && function_exists( 'webinarignition_page_full_page_builder_meta' ) ) {
			$meta_key = (string) webinarignition_page_full_page_builder_meta( $post_id );
			if ( '' !== $meta_key ) {
				$builder_named = true;
				$key           = $meta_key;
			}
		}

		$registry = wi_editor_registry();
		// #G1 (2026-11-07): a generic "some builder" answer must not beat the content itself. A page
		// whose post_content is a real block tree belongs to the block editor; only a NAMED builder
		// (Elementor, Divi, …) owns the layout over it. Measured on staging: the generic detector
		// answered "a page builder" for a 177-block campaign page, which sent the agent to a door
		// that does not exist while the blocks sat right there.
		if ( '' === $key && $builder_named && wi_page_has_blocks( $post_id ) ) {
			$key           = 'gutenberg';
			$label         = '';
			$builder_named = false;
		}
		if ( '' === $key || ! isset( $registry[ $key ] ) ) {
			if ( '' !== $key ) {
				// A real builder we have no key and no namespace for (Bricks, Breakdance).
				$label = ucfirst( $key );
				$key   = 'unknown';
			} elseif ( $builder_named ) {
				$key   = 'unknown';
				$label = '' !== $label ? $label : 'a page builder';
			} else {
				// No builder meta at all: the WordPress page content is the layout.
				$key   = 'gutenberg';
				$label = '';
			}
		}

		if ( isset( $registry[ $key ] ) && '' === $label ) {
			$label = (string) $registry[ $key ]['label'];
		}

		$out['key']        = $key;
		$out['label']      = ( '' !== $label ) ? $label : (string) $registry[ $key ]['label'];
		// A generic builder word never names the owner of a block page: the content itself does.
		$out['owned_by']   = ( 'gutenberg' !== $key && '' !== $builder ) ? $builder : $out['label'];
		$out['active']     = wi_editor_is_active( $key );
		$out['namespaces'] = wi_editor_namespaces( $key );
		return $out;
	}
}

if ( ! function_exists( 'wi_ability_namespace' ) ) {
	/**
	 * The namespace part of an ability name ("gutenberg/get-style-guide" -> "gutenberg").
	 *
	 * @param string $name Ability name.
	 * @return string
	 */
	function wi_ability_namespace( $name ) {
		$name = (string) $name;
		$pos  = strpos( $name, '/' );
		if ( false === $pos ) {
			return $name;
		}
		return substr( $name, 0, $pos );
	}
}

if ( ! function_exists( 'wi_ability_allowed_namespaces' ) ) {
	/**
	 * Every ability namespace this door may carry at all.
	 *
	 * One list, two readers: the refusal in wi_ability_namespace_allowed() and the site-wide
	 * listing when no page names an editor (#OhneSeite 2026-11-08). Keeping it in one place
	 * means a new namespace cannot open the door in one place and stay shut in the other.
	 *
	 * @return string[]
	 */
	function wi_ability_allowed_namespaces() {
		return array( 'elementor', 'gutenberg', 'oxygen', 'divi', 'thrive', 'wpbakery', 'core' );
	}
}

if ( ! function_exists( 'wi_ability_namespace_allowed' ) ) {
	/**
	 * May this ability be called from here at all?
	 *
	 * Only the editors of the page door are open: elementor/, gutenberg/, oxygen/, divi/,
	 * thrive/, wpbakery/ and core/. A shop ability (woocommerce/) belongs to the shop, and
	 * another plugin's ability (suremails/, …) belongs to that plugin: both are somebody
	 * else's door and are refused here, not silently run.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	function wi_ability_namespace_allowed( $name ) {
		$allowed = wi_ability_allowed_namespaces();
		$ns      = wi_ability_namespace( $name );
		if ( '' === $ns ) {
			return false;
		}
		return in_array( $ns, $allowed, true );
	}
}

if ( ! function_exists( 'wi_ability_is_destructive' ) ) {
	/**
	 * Does this ability remove or clear something?
	 *
	 * Two signals, the ability's own word first. The name check is the fallback for cores
	 * without the Abilities API; where the API exists its annotation decides, so an ability
	 * that removes something without saying so in its name is still destructive. The same
	 * meta the MCP surface reads (inc/wi-mcp-server.php) is used here.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	function wi_ability_is_destructive( $name ) {
		$raw = (string) $name;
		if ( function_exists( 'wp_get_ability' ) ) {
			$ability = wp_get_ability( $raw );
			if ( is_object( $ability ) && method_exists( $ability, 'get_meta' ) ) {
				$meta        = $ability->get_meta();
				$annotations = ( is_array( $meta ) && isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) )
					? $meta['annotations']
					: array();
				if ( ! empty( $annotations['destructive'] ) ) {
					return true;
				}
			}
		}
		$name   = strtolower( $raw );
		$needle = array( 'delete', 'trash', 'remove', 'drop', 'reset', 'purge' );
		foreach ( $needle as $word ) {
			if ( false !== strpos( $name, $word ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_ability_is_global_change' ) ) {
	/**
	 * Does this ability CHANGE something site-wide?
	 *
	 * A template, a template part, the navigation, the site parts or the global styles are
	 * not one page: a change there reaches every page of the site at once, so the host has to
	 * say yes before it runs. Reading them (gutenberg/get-style-guide, …) is not such a
	 * change, therefore a write verb in the name is required as well. An ability whose
	 * arguments name the target (template_id, part, navigation) counts too.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	function wi_ability_is_global_change( $name ) {
		$name = strtolower( (string) $name );
		// #GlobalMarker (2026-11-07): a reusable block, a synced pattern, a font and the site
		// editor reach every page as well, so they belong to the same wall. The verb check below
		// still has to match: get-synced-pattern and list-patterns are reads and stay free.
		$markers = array( 'template', 'site-part', 'site_part', 'navigation', 'global-style', 'global_style', 'style-guide', 'theme', 'reusable', 'pattern', 'font', 'site-editor', 'site_editor', 'style-book', 'style_book' );
		$verbs   = array( 'create', 'update', 'set-', 'set_', '-set', 'save', 'apply', 'edit', 'insert', 'replace', 'add-', 'add_', 'duplicate', 'reset' );
		$has_marker = false;
		foreach ( $markers as $marker ) {
			if ( false !== strpos( $name, $marker ) ) {
				$has_marker = true;
				break;
			}
		}
		if ( ! $has_marker ) {
			return false;
		}
		foreach ( $verbs as $verb ) {
			if ( false !== strpos( $name, $verb ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_editor_clip' ) ) {
	/**
	 * Shorten a text to a byte budget without cutting a multi-byte character in half.
	 *
	 * @param string $text Text.
	 * @param int    $max  Byte budget.
	 * @return string
	 */
	function wi_editor_clip( $text, $max ) {
		$text = (string) $text;
		$max  = (int) $max;
		if ( $max < 1 || strlen( $text ) <= $max ) {
			return $text;
		}
		if ( function_exists( 'mb_strcut' ) ) {
			return (string) mb_strcut( $text, 0, $max, 'UTF-8' );
		}
		return substr( $text, 0, $max );
	}
}

if ( ! function_exists( 'wi_ability_arg_names' ) ) {
	/**
	 * The argument NAMES an ability expects (from its input schema).
	 *
	 * Only the keys: the agent needs to know what to pass, and the full JSON schema of a
	 * block ability is far too long for a chat turn.
	 *
	 * @param mixed $ability Ability object.
	 * @return string[]
	 */
	function wi_ability_arg_names( $ability ) {
		if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_input_schema' ) ) {
			return array();
		}
		$schema = $ability->get_input_schema();
		if ( ! is_array( $schema ) || empty( $schema['properties'] ) || ! is_array( $schema['properties'] ) ) {
			return array();
		}
		return array_values( array_map( 'strval', array_keys( $schema['properties'] ) ) );
	}
}

if ( ! function_exists( 'wi_editor_ability_list' ) ) {
	/**
	 * The abilities of one editor, ready to show.
	 *
	 * Filters the site's ability registry to the namespaces that belong to the editor and
	 * answers name, label, description (300 bytes), argument names and whether the name is
	 * destructive. 60 entries at most: a chat turn cannot read 67 schemas, and the search
	 * argument is there for the rest. Without the Abilities API the answer is an empty list
	 * with api false, never a fatal error.
	 *
	 * @param string $editor_key Editor key from wi_page_editor().
	 * @param string $search     Only abilities whose name, label or description contains this.
	 * @param bool   $all        True when no page names an editor: use every namespace this
	 *                           door may carry. Only namespaces of ACTIVE plugins appear, so
	 *                           the answer never promises a door that is switched off.
	 * @return array<string,mixed>
	 */
	function wi_editor_ability_list( $editor_key, $search = '', $all = false ) {
		$out = array(
			'api'       => function_exists( 'wp_get_abilities' ),
			'abilities' => array(),
			'total'     => 0,
			'capped'    => false,
			'scope'     => $all ? 'site' : 'page',
		);
		if ( ! $out['api'] ) {
			return $out;
		}

		$namespaces = $all ? wi_ability_allowed_namespaces() : wi_editor_namespaces( $editor_key );
		$search     = trim( (string) $search );
		$search_lc  = ( '' !== $search && function_exists( 'mb_strtolower' ) ) ? mb_strtolower( $search, 'UTF-8' ) : strtolower( $search );
		$max        = 60;
		$registry   = wp_get_abilities();
		if ( ! is_array( $registry ) ) {
			return $out;
		}

		foreach ( $registry as $registry_key => $ability ) {
			if ( ! is_object( $ability ) || ! method_exists( $ability, 'get_name' ) ) {
				continue;
			}
			$name = (string) $ability->get_name();
			if ( '' === $name ) {
				$name = (string) $registry_key;
			}
			if ( ! in_array( wi_ability_namespace( $name ), $namespaces, true ) ) {
				continue;
			}

			$label       = method_exists( $ability, 'get_label' ) ? (string) $ability->get_label() : '';
			$description = method_exists( $ability, 'get_description' ) ? (string) $ability->get_description() : '';

			if ( '' !== $search_lc ) {
				$haystack = $name . ' ' . $label . ' ' . $description;
				if ( function_exists( 'mb_strtolower' ) ) {
					$haystack = mb_strtolower( $haystack, 'UTF-8' );
				} else {
					$haystack = strtolower( $haystack );
				}
				if ( false === strpos( $haystack, $search_lc ) ) {
					continue;
				}
			}

			$out['total']++;
			if ( count( $out['abilities'] ) >= $max ) {
				$out['capped'] = true;
				continue;
			}

			$out['abilities'][] = array(
				'name'        => $name,
				'label'       => $label,
				'description' => wi_editor_clip( $description, 300 ),
				'args'        => wi_ability_arg_names( $ability ),
				'destructive' => wi_ability_is_destructive( $name ),
			);
		}

		return $out;
	}
}
