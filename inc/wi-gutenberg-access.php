<?php
/**
 * Full Gutenberg access to the registration page for the MCP (Tobias 2026-08-31).
 *
 * Goal: a host who does not use Gutenberg can adjust the registration page over chat —
 * "change this image", "change this text" — and the AI helps regenerate text and find images.
 *
 * The registration page is a normal WordPress `page` whose `post_content` is Gutenberg block
 * markup. This file reads that markup into a flat, path-addressed block list (so the AI can see
 * and name every block) and edits a single block's text or image in place, then serializes the
 * blocks back. It reuses the same route the Gutenberg editor itself uses (parse_blocks /
 * serialize_blocks), so the round-trip is safe for every block type — including the
 * WebinarIgnition dynamic blocks (core/shortcode, [wi_webinar_block …]) which are surfaced
 * read-only and never rewritten.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_gb_reg_page_id' ) ) {
	/**
	 * Resolve the campaign's registration page id.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Page id, or 0.
	 */
	function wi_gb_reg_page_id( $campaign_id ) {
		return wi_gb_page_id( $campaign_id, 'registration' );
	}
}

if ( ! function_exists( 'wi_surface_post_id' ) ) {
	/**
	 * Resolve a campaign surface to the page a participant opens. ONE order, all five surfaces.
	 *
	 * Measured on staging 2026-11-07 over 275 campaigns: the two resolvers that existed named
	 * different pages for the same surface. wi_fea_surface_post() follows the campaign permalink,
	 * wi_gb_page_id() followed the linked registration page, and they disagreed for registration
	 * in five campaigns (4, 10, 85, 108, 161) and for thankyou in ten. wi_reg_page_edit resolved
	 * the page heading over the first and the blocks over the second, so a heading could land on
	 * a page nobody opens.
	 *
	 * The order is the same for every surface:
	 *   1. the campaign's own pointer for that surface. The canonical resolvers carry the role,
	 *      ownership and reachability guards, so they are asked first.
	 *   2. the permalink of that surface, resolved to its page: what a participant really opens.
	 *   3. the legacy columns (the webinarignition.postID column for registration).
	 * Registration adds one pointer between the permalink and the legacy column.
	 * wi_campaign_linked_registration_page_id() checks only that the target is a page, with no role,
	 * ownership or reachability guard, so it is the weakest of the live pointers and never outranks
	 * the page a participant really opens. The first candidate that survives wi_gb_page_id_usable()
	 * wins, and that gate now runs on every surface, not only on the room, replay and closed pages.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     registration|thankyou|webinar|replay|closed.
	 * @return int Page id, or 0 when the campaign has no usable page for that surface.
	 */
	function wi_surface_post_id( $campaign_id, $surface ) {
		$campaign_id = absint( $campaign_id );
		$surface     = (string) $surface;
		if ( $campaign_id < 1 || ! in_array( $surface, array( 'registration', 'thankyou', 'webinar', 'replay', 'closed' ), true ) ) {
			return 0;
		}
		$data = null;
		if ( class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			$surface_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $surface_data ) ) {
				$data = $surface_data;
			}
		}
		$pid = 0;
		// 1. the campaign's own pointer for this surface, with the role, ownership and
		// reachability guards inside the canonical resolvers.
		if ( 'registration' === $surface && function_exists( 'wi_get_campaign_registration_page_id' ) ) {
			$pid = (int) wi_get_campaign_registration_page_id( $campaign_id );
		} elseif ( 'thankyou' === $surface && null !== $data && function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
			$pid = (int) wi_resolve_campaign_thankyou_page_id( $data );
		}
		if ( $pid > 0 ) {
			$pid = function_exists( 'wi_gb_page_id_usable' ) ? (int) wi_gb_page_id_usable( $pid ) : $pid;
		}
		// 2. the permalink of that surface: the page a participant really opens.
		if ( $pid < 1 && function_exists( 'wi_fea_surface_post' ) ) {
			$pid = (int) wi_fea_surface_post( $campaign_id, $surface );
			$pid = function_exists( 'wi_gb_page_id_usable' ) ? (int) wi_gb_page_id_usable( $pid ) : $pid;
		}
		// 3. the linked registration page. It checks only that the target is a page, so it is
		// the weakest live pointer and comes after the permalink.
		if ( $pid < 1 && 'registration' === $surface && function_exists( 'wi_campaign_linked_registration_page_id' ) ) {
			$pid = (int) wi_campaign_linked_registration_page_id( $campaign_id, $data );
			$pid = function_exists( 'wi_gb_page_id_usable' ) ? (int) wi_gb_page_id_usable( $pid ) : $pid;
		}
		// 4. the legacy column, last.
		if ( $pid < 1 && 'registration' === $surface ) {
			global $wpdb;
			$pid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT postID FROM ' . $wpdb->prefix . 'webinarignition WHERE ID = %d', $campaign_id ) );
			$pid = function_exists( 'wi_gb_page_id_usable' ) ? (int) wi_gb_page_id_usable( $pid ) : $pid;
		}
		return $pid;
	}
}

if ( ! function_exists( 'wi_gb_page_id' ) ) {
	/**
	 * Resolve a campaign surface page id. The historical name, kept because many call sites use
	 * it; the work is done by wi_surface_post_id(), so reader, writers and agent name one page.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     registration|thankyou|webinar|replay|closed.
	 * @return int Page id, or 0.
	 */
	function wi_gb_page_id( $campaign_id, $surface ) {
		return wi_surface_post_id( $campaign_id, $surface );
	}
}

if ( ! function_exists( 'wi_gb_page_id_usable' ) ) {
	/**
	 * A resolved page that a host can actually work on.
	 *
	 * Measured on staging 2026-11-07: a campaign whose room/replay/closed pages were never
	 * created still answers with an auto-draft id (empty content, title "2285-2"). Writing there
	 * would fill a page nobody opens, so that counts as "no page". The gate runs on all five
	 * surfaces, registration and thankyou included, not only on the room, replay and closed page.
	 *
	 * @param int $pid Page id.
	 * @return int The id, or 0 when the page is not usable.
	 */
	function wi_gb_page_id_usable( $pid ) {
		$pid  = (int) $pid;
		$post = $pid > 0 ? get_post( $pid ) : null;
		if ( ! $post ) {
			return 0;
		}
		if ( in_array( (string) $post->post_status, array( 'auto-draft', 'trash' ), true ) ) {
			return 0;
		}
		return $pid;
	}
}

if ( ! function_exists( 'wi_gb_block_attribute_view' ) ) {
	/**
	 * The attributes of one block, thinned down for reading.
	 *
	 * A raw `attrs` array carries two kinds of noise: `metadata` can be long, and `content` on
	 * paragraph/heading repeats the visible text byte for byte. Everything a writer needs stays:
	 * presets (fontSize, backgroundColor, textColor), className, style, url, id, level, align,
	 * lock. Empty values are dropped, the key itself always exists.
	 *
	 * @param array  $attrs Raw block attributes.
	 * @param string $text  Visible text of the block (already decoded) to detect the duplicate.
	 * @return array
	 */
	function wi_gb_block_attribute_view( $attrs, $text = '' ) {
		if ( ! is_array( $attrs ) ) {
			return array();
		}
		$out = array();
		foreach ( $attrs as $key => $value ) {
			$key = (string) $key;
			if ( 'metadata' === $key ) {
				$meta = array();
				if ( is_array( $value ) ) {
					foreach ( array( 'name', 'patternName', 'categories' ) as $keep ) {
						if ( ! empty( $value[ $keep ] ) ) {
							$meta[ $keep ] = $value[ $keep ];
						}
					}
				}
				if ( ! empty( $meta ) ) {
					$out['metadata'] = $meta;
				}
				continue;
			}
			if ( null === $value || array() === $value || '' === $value ) {
				continue;
			}
			$out[ $key ] = $value;
		}
		// `content` holds the block's own text a second time (heading, paragraph): drop the copy.
		if ( isset( $out['content'] ) && is_string( $out['content'] ) && '' !== (string) $text ) {
			$flat = html_entity_decode(
				trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $out['content'] ) ) ),
				ENT_QUOTES | ENT_HTML5,
				'UTF-8'
			);
			if ( $flat === (string) $text ) {
				unset( $out['content'] );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_block_supports_view' ) ) {
	/**
	 * Which style families a block type supports: anchor, color, typography, spacing, layout, align.
	 *
	 * The full `supports` array of a block type mostly describes editing internals. These six are
	 * the families a writer can reach through attributes, and the reader names them so the agent
	 * does not offer a change the block type cannot take.
	 *
	 * @param string $name Block name.
	 * @return string[] Supported families, in a fixed order.
	 */
	function wi_gb_block_supports_view( $name ) {
		$wanted = array( 'anchor', 'color', 'typography', 'spacing', 'layout', 'align' );
		$name   = (string) $name;
		if ( '' === $name || ! class_exists( 'WP_Block_Type_Registry' ) ) {
			return array();
		}
		$type = WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( ! $type || ! is_array( $type->supports ) ) {
			return array();
		}
		$out = array();
		foreach ( $wanted as $key ) {
			if ( ! empty( $type->supports[ $key ] ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_read_only_door' ) ) {
	/**
	 * The door that stays open for a block the page writer must not rewrite.
	 *
	 * "not here" without "there" is not an answer. A WebinarIgnition shortcode is read-only as
	 * markup, but its content lives in the campaign fields; a reusable block or a template part
	 * is edited in the Site Editor; raw HTML and an embed are edited in the block editor itself.
	 *
	 * @param string $name       Block name.
	 * @param string $inner_html Raw inner HTML.
	 * @return array{door:string,hint:string}
	 */
	function wi_gb_read_only_door( $name, $inner_html = '' ) {
		$name = (string) $name;
		if ( 'core/shortcode' === $name ) {
			$html = (string) $inner_html;
			if ( false !== strpos( $html, 'wi_webinar_block' ) || false !== strpos( $html, 'webinarignition' ) ) {
				return array(
					'door' => 'wi_configure_webinar',
					'hint' => 'This is a WebinarIgnition block: its markup is generated from the campaign. Change the campaign (date, reminders, room CTAs, texts) with wi_configure_webinar; the block itself is never edited.',
				);
			}
			return array(
				'door' => 'shortcode_owner',
				'hint' => 'This shortcode belongs to another plugin, which renders it. Change its attributes in the block editor, or its settings in the plugin that owns it.',
			);
		}
		if ( 'core/block' === $name ) {
			return array(
				'door' => 'site_editor',
				'hint' => 'A reusable block: it is edited once in the Site Editor and then follows every page that uses it.',
			);
		}
		if ( 'core/template-part' === $name ) {
			return array(
				'door' => 'site_editor',
				'hint' => 'A template part (header, footer, sidebar): it belongs to the Site Editor and changes on every page that uses it.',
			);
		}
		if ( 'core/html' === $name || 'core/embed' === $name ) {
			return array(
				'door' => 'block_editor',
				'hint' => 'Raw HTML or an embed: the content in here is hand-written and is changed in the block editor of this page, not through the block tools.',
			);
		}
		return array( 'door' => '', 'hint' => '' );
	}
}

if ( ! function_exists( 'wi_gb_flatten_blocks' ) ) {
	/**
	 * Flatten Gutenberg block markup into a path-addressed list.
	 *
	 * Two readings of the same tree:
	 * - default (legacy): only blocks that carry something a host edits (text, image, a read-only
	 *   marker). Every older caller in the agent stack matches text or an image against this list,
	 *   and a container path would let it destroy the nested content, so this list stays as it is.
	 * - $opts['full']: every block of the tree, containers included, each with its attributes, the
	 *   style families its type supports, its direct children, and the door when it is read-only.
	 *   This is what wi_reg_page_blocks shows, so the agent plans on the real tree.
	 *
	 * Every node that carries visible text also carries `duplicate_of` when the same text stands
	 * at other paths of the page (#Doppelung, 2026-11-11): one page can hold a section twice, one
	 * copy rendered and one hidden by the page template, and a write into the hidden copy changes
	 * nothing the host can see.
	 *
	 * @param string $content Page post_content (block markup).
	 * @param array  $opts    full => true lists every node.
	 * @return array<int,array<string,mixed>>
	 */
	function wi_gb_flatten_blocks( $content, $opts = array() ) {
		if ( ! function_exists( 'parse_blocks' ) ) {
			return array();
		}
		$blocks = parse_blocks( (string) $content );
		$out    = array();
		wi_gb_flatten_recursive( $blocks, '', $out, is_array( $opts ) ? $opts : array() );
		// #Doppelung (2026-11-11): the same visible text at more than one path is not an accident
		// to hide. A page may carry a section twice, one copy rendered and one hidden by the page
		// template, so a write into the hidden copy answers "done" while the page shows nothing.
		// Read-only blocks are left out: their text is a fallback name, not visible content.
		$wi_by_text = array();
		foreach ( $out as $wi_row ) {
			$wi_text = isset( $wi_row['text'] ) ? (string) $wi_row['text'] : '';
			if ( '' === $wi_text || ! empty( $wi_row['read_only'] ) ) {
				continue;
			}
			$wi_by_text[ $wi_text ][] = (string) $wi_row['path'];
		}
		foreach ( $out as $wi_i => $wi_row ) {
			$wi_text = isset( $wi_row['text'] ) ? (string) $wi_row['text'] : '';
			if ( '' === $wi_text || ! empty( $wi_row['read_only'] ) || empty( $wi_by_text[ $wi_text ] ) ) {
				continue;
			}
			$wi_others = array_values( array_diff( $wi_by_text[ $wi_text ], array( (string) $wi_row['path'] ) ) );
			if ( ! empty( $wi_others ) ) {
				$out[ $wi_i ]['duplicate_of'] = $wi_others;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_flatten_recursive' ) ) {
	/**
	 * Walk the parsed tree and append one entry per block.
	 *
	 * @param array  $blocks Blocks.
	 * @param string $path   Dot-path of the parent.
	 * @param array  $out    Accumulator (by ref).
	 * @param array  $opts   full => true lists every node.
	 * @return void
	 */
	function wi_gb_flatten_recursive( $blocks, $path, &$out, $opts = array() ) {
		$full = ! empty( $opts['full'] );
		foreach ( $blocks as $i => $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$p    = ( '' === $path ) ? (string) $i : $path . '.' . $i;
			$name = isset( $b['blockName'] ) && $b['blockName'] ? (string) $b['blockName'] : '';
			if ( '' === $name ) {
				// Free text/whitespace between blocks, not a real block; keep walking.
				if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
					wi_gb_flatten_recursive( $b['innerBlocks'], $p, $out, $opts );
				}
				continue;
			}
			$inner_html = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			$attrs      = isset( $b['attrs'] ) && is_array( $b['attrs'] ) ? $b['attrs'] : array();
			$entry      = array(
				'path' => $p,
				'name' => $name,
				// #Zeilenumbruch (Tobias 2026-10-17): unveraendertes innerHTML, damit ein Aufrufer
				// "ist dieser Block byte-gleich geblieben?" belegen kann, statt zu raten.
				'raw'  => $inner_html,
			);
			$meaningful = false;
			$text       = '';
			if ( 'core/image' === $name ) {
				$src = '';
				if ( preg_match( '/<img[^>]+src="([^"]+)"/i', $inner_html, $m ) ) {
					$src = (string) $m[1];
				}
				$entry['image'] = array(
					'src' => $src,
					'id'  => isset( $attrs['id'] ) ? (int) $attrs['id'] : 0,
					'alt' => isset( $attrs['alt'] ) ? (string) $attrs['alt'] : '',
				);
				$meaningful = true;
			} elseif ( in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed', 'core/block', 'core/template-part' ), true ) ) {
				// WebinarIgnition dynamic blocks (core/shortcode), raw HTML/embeds, reusable blocks
				// and template parts are read-only here. The door names where the content lives.
				$entry['read_only'] = true;
				$door               = wi_gb_read_only_door( $name, $inner_html );
				$entry['door']      = $door['door'];
				$entry['door_hint'] = $door['hint'];
				$text               = function_exists( 'wi_gb_visible_text' ) ? wi_gb_visible_text( $inner_html ) : '';
				$entry['text']      = '' !== $text ? $text : $name;
				$meaningful         = true;
			} else {
				$text = function_exists( 'wi_gb_visible_text' ) ? wi_gb_visible_text( $inner_html ) : '';
				if ( '' !== $text ) {
					$entry['text'] = $text;
					$meaningful    = true;
				}
			}
			// Attributes and supported style families: the reader has to name what it sees, and it
			// has to know which families a block type can take before a change is offered.
			$entry['attributes'] = wi_gb_block_attribute_view( $attrs, $text );
			$supports            = wi_gb_block_supports_view( $name );
			if ( ! empty( $supports ) ) {
				$entry['supports'] = $supports;
			}
			// Direct children, so a container is visible as a container and not as a gap.
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$kids = array();
				foreach ( $b['innerBlocks'] as $ci => $child ) {
					if ( ! is_array( $child ) || empty( $child['blockName'] ) ) {
						continue;
					}
					$kids[] = array(
						'path' => $p . '.' . $ci,
						'name' => (string) $child['blockName'],
					);
				}
				if ( ! empty( $kids ) ) {
					$entry['children'] = array(
						'count' => count( $kids ),
						'items' => $kids,
					);
				}
			}
			// Legacy reading: only blocks a host can edit (text, image, read-only markers). Layout
			// containers (group/columns/column/buttons/list) carry no content of their own and would
			// only pad the list, and their path is not a safe write target for the text tools.
			if ( $meaningful || $full ) {
				$out[] = $entry;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_gb_flatten_recursive( $b['innerBlocks'], $p, $out, $opts );
			}
		}
	}
}

if ( ! function_exists( 'wi_gb_edit_block_in_content' ) ) {
	/**
	 * Apply an edit to one block addressed by path, returning the new serialized content.
	 *
	 * @param string $content Page post_content.
	 * @param string $path    Dot-path, e.g. "4.0.0.1".
	 * @param array  $changes Array with text and/or image_url (+ image_alt, image_id).
	 * @return array{ok:bool,content?:string,error?:string}
	 */
	function wi_gb_edit_block_in_content( $content, $path, $changes ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return array( 'ok' => false, 'error' => 'Gutenberg block API is not available.' );
		}
		$blocks = parse_blocks( (string) $content );
		$parts  = array_filter( explode( '.', (string) $path ), static function ( $p ) {
			return '' !== $p;
		} );
		$res    = wi_gb_edit_at( $blocks, array_values( $parts ), 0, $changes );
		if ( empty( $res['found'] ) ) {
			return array( 'ok' => false, 'error' => 'Block path not found: ' . $path );
		}
		if ( ! empty( $res['error'] ) ) {
			return array( 'ok' => false, 'error' => $res['error'] );
		}
		if ( empty( $res['changed'] ) ) {
			return array( 'ok' => false, 'error' => 'Nothing changed (pass text for a text block, or image_url for an image block).' );
		}
		return array( 'ok' => true, 'content' => serialize_blocks( $blocks ) );
	}
}

if ( ! function_exists( 'wi_gb_edit_at' ) ) {
	/**
	 * @param array $blocks Blocks (by ref).
	 * @param array $parts  Path parts (int strings).
	 * @param int   $depth  Current depth.
	 * @param array $changes Changes to apply.
	 * @return array{found:bool,changed:bool,error:string}
	 */
	function wi_gb_edit_at( &$blocks, $parts, $depth, $changes ) {
		$idx = isset( $parts[ $depth ] ) ? (int) $parts[ $depth ] : -1;
		if ( $idx < 0 || ! isset( $blocks[ $idx ] ) || ! is_array( $blocks[ $idx ] ) ) {
			return array( 'found' => false, 'changed' => false, 'error' => '' );
		}
		$is_last = ( $depth === count( $parts ) - 1 );
		if ( $is_last ) {
			return wi_gb_apply_changes( $blocks[ $idx ], $changes );
		}
		if ( empty( $blocks[ $idx ]['innerBlocks'] ) || ! is_array( $blocks[ $idx ]['innerBlocks'] ) ) {
			return array( 'found' => false, 'changed' => false, 'error' => '' );
		}
		return wi_gb_edit_at( $blocks[ $idx ]['innerBlocks'], $parts, $depth + 1, $changes );
	}
}

if ( ! function_exists( 'wi_gb_text_to_html' ) ) {
	/**
	 * Zeilenumbrueche eines Block-Textes in <br> wandeln — EINE Stelle fuer alle Schreibpfade.
	 *
	 * WARUM (Tobias 2026-10-17, Kunden-Stimme K2): Ein \n im Text eines core/paragraph kam
	 * ungewandelt in den Block; der Renderer der Seite wandelt es nicht (kein wpautop/nl2br),
	 * der Umbruch blieb unsichtbar. Bisher stand der Fix nur in wi_gb_new_paragraph_block().
	 *
	 * DREI GRENZEN, jede gemessen (Pruefer 2026-10-17):
	 *  - Pruefer-Fund HOCH-2: der fruehere globale `str_replace('\\n', "\n")` zerstoerte JEDEN
	 *    legitimen Backslash-vor-n — "C:\neu\test" wurde zu "C:<br>eu\test". Ein literales
	 *    Escape wird deshalb nur in PROSA gelesen; ein Text, der wie Code aussieht (JSON `{"`,
	 *    Regex `/\`, Windows-Pfad `C:\`), bleibt Zeichen fuer Zeichen stehen. Die Regel steht
	 *    vollstaendig in wi_gb_escaped_newlines_to_lf().
	 *  - Pruefer-Fund MITTEL-3: ein vorhandenes <br> plus Newline ergab ZWEI Umbrueche. Ein nacktes
	 *    "\n" DIREKT hinter "<br>" war der Modell-Doppelgriff, es faellt weg; sonst wird ein
	 *    vorhandenes <br> geschuetzt und nie verdoppelt.
	 *  - Ein Code-Block (core/code) traegt seine Umbrueche selbst richtig (Pre mit echter
	 *    Newline): dort passiert nichts, ausser der Aufrufer bittet ausdruecklich ($want_html).
	 *
	 * Ein einzeiliger Text ohne Escape bleibt byte-gleich.
	 *
	 * @param string $text      Roher Block-Text (plain oder mit etwas HTML).
	 * @param bool   $want_html true = auch nackte Newlines in <br> (Absatz/Headline/Button —
	 *                          der Ort, an dem der Renderer einen Umbruch NICHT zeigt).
	 *                          false (Standard) = nur Escapes lesen; fuer Aufrufer, die den
	 *                          Umbruch selbst brauchen (Code-Bloecke, Vergleichs-Text).
	 * @return string Text mit <br> an jeder Zeilengrenze.
	 */
	function wi_gb_text_to_html( $text, $want_html = true ) {
		$text = (string) $text;
		// 1) CRLF/CR -> LF, damit jede Zeilengrenze genau ein \n ist.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		// 2) Literales Escape aus der KI ("\n"), nur wo es eindeutig ein Umbruch ist.
		$text = wi_gb_escaped_newlines_to_lf( $text );
		return $want_html ? wi_gb_lf_to_br( $text ) : $text;
	}
}

if ( ! function_exists( 'wi_gb_escaped_newlines_to_lf' ) ) {
	/**
	 * Literale Escapes ("\n", "\r\n") in echte Zeilenumbrueche wandeln — pfad-sicher.
	 *
	 * DIE REGEL: ein literales Escape wird gelesen, AUSSER der Text ist erkennbar Code. Steht
	 * Zeichen fuer Zeichen so da bleibt ein Text, wenn er
	 *  - ein JSON-Schnipsel ist (enthaelt `{"` oder `":"`),
	 *  - ein Regex-/JS-Escape ist (enthaelt `/\` oder `\/`),
	 *  - ein Windows-Pfad ist (Laufwerk + Backslash, z. B. `C:\`).
	 * Sonst: ein Escape wird nicht gelesen, wenn unmittelbar davor ein Pfadtrenner (`/`, `\`)
	 * oder ein Wortzeichen steht — `C:\new` und `/\n/` bleiben also auch ohne Code-Erkennung
	 * stehen. Gelesen wird es am Zeilenrand oder mit Leerraum drumherum ("Erste\nZweite").
	 *
	 * WARUM so herum (Pruefer-Fund HOCH-2, gemessen): der fruehere globale `str_replace` zerstoerte
	 * JEDEN legitimen Backslash vor n — `C:\neu\test` wurde zu `C:<br>eu\test`, `{"a":"x\ny"}`
	 * verlor sein Escape. Ein falsch gelesenes Escape zerstoert Text; ein NICHT gelesenes laesst
	 * nur den Umbruch unsichtbar (der alte Zustand — es geht nichts kaputt). Darum die
	 * vorsichtige Richtung: Prosa gewinnt den Umbruch, Code bleibt byte-gleich.
	 *
	 * Gelesen wird in Prosa also: "Erste\nZweite" -> zwei Zeilen.
	 *
	 * @param string $text Text mit LF-Zeilen.
	 * @return string Text mit LF an den Escape-Stellen.
	 */
	function wi_gb_escaped_newlines_to_lf( $text ) {
		$text = (string) $text;
		if ( false === strpos( $text, '\\' ) ) {
			return $text;
		}
		// 1) Sieht der Text wie CODE aus? Dann bleibt er Zeichen fuer Zeichen stehen (JSON,
		//    Regex/JS-Escape, Windows-Pfad). Ein falsch gelesenes Escape ZERSTOERT Text
		//    ("C:\neu\test" -> "C:<br>eu\test"); ein nicht gelesenes laesst nur den Umbruch
		//    unsichtbar (der alte Zustand). Darum gewinnt hier der Code.
		$wi_is_code = ( false !== strpos( $text, '{"' ) )
			|| ( false !== strpos( $text, '":"' ) )
			|| ( false !== strpos( $text, '/\\' ) )
			|| ( false !== strpos( $text, '\\/' ) )
			|| 1 === preg_match( '#[A-Za-z]:\\\\#', $text );
		if ( $wi_is_code ) {
			return $text;
		}
		// 2) Prosa: "\n" und "\r\n" werden Zeilenumbrueche. NICHT gelesen wird ein Escape, das
		//    unmittelbar hinter einem Pfadtrenner oder Backslash steht ("/\n+/", "\\n").
		//    Ein Wort VOR dem Escape sperrt bewusst NICHT: "Zeile1\nZeile2" ist Prosa und muss
		//    ein Umbruch werden (Pfade sind durch Schritt 1 bereits erkannt).
		$out  = '';
		$len  = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			if ( '\\' !== $text[ $i ] ) {
				$out .= $text[ $i ];
				continue;
			}
			$j = $i + 1;
			if ( $j + 2 < $len && 'r' === $text[ $j ] && '\\' === $text[ $j + 1 ] && 'n' === $text[ $j + 2 ] ) {
				$j += 2;
			}
			if ( $j >= $len || 'n' !== $text[ $j ] ) {
				$out .= $text[ $i ];
				continue;
			}
			$before = ( $i > 0 ) ? $text[ $i - 1 ] : '';
			if ( '/' === $before || '\\' === $before ) {
				$out .= substr( $text, $i, $j - $i + 1 );
				$i    = $j;
				continue;
			}
			$out .= "\n";
			$i    = $j;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_lf_to_br' ) ) {
	/**
	 * Nackte Zeilenumbrueche in <br> wandeln, vorhandene <br> NIEMALS verdoppeln.
	 *
	 * @param string $text Text mit echten Zeilenumbruechen.
	 * @return string Text mit <br> an jeder Zeilengrenze.
	 */
	function wi_gb_lf_to_br( $text ) {
		$text = (string) $text;
		// Pruefer-Fund MITTEL-3: "<br>\n" (Modell schickt beides) ist EIN Umbruch — in BEIDE
		// Richtungen: ein echtes Newline direkt hinter ODER direkt vor einem vorhandenen <br>
		// faellt weg, statt einen zweiten <br> zu erzeugen.
		$text = (string) preg_replace( '#[ \t]*\n(?=<br\s*/?>)#i', '', $text );
		$text = (string) preg_replace( '#(<br\s*/?>)[ \t]*\n#i', '$1', $text );
		if ( false === strpos( $text, "\n" ) ) {
			return $text;
		}
		// Vorhandenes <br> schuetzen, dann nackte \n -> <br>; danach Platzhalter zurueck.
		$br   = "\x1AWI_BR\x1A";
		$text = (string) preg_replace( '#<br\s*/?>#i', $br, $text );
		$text = str_replace( "\n", '<br>', $text );
		return str_replace( $br, '<br>', $text );
	}
}

if ( ! function_exists( 'wi_gb_kid_offset' ) ) {
	/**
	 * Byte-Position im Kinder-Markup, hinter dem das $i-te Kind endet (fuer das Einsetzen danach).
	 * Liefert die Laenge, wenn nichts passt (dann haengt das neue Kind am Ende).
	 *
	 * @param string $inner Markup der Kinder.
	 * @param int    $i     Index des Kindes.
	 * @return int
	 */
	function wi_gb_kid_offset( $inner, $i ) {
		$inner = (string) $inner;
		$i     = (int) $i;
		$kids  = parse_blocks( $inner );
		$at    = 0;
		foreach ( $kids as $k => $kid ) {
			$len = strlen( serialize_block( $kid ) );
			$pos = strpos( $inner, serialize_block( $kid ), $at );
			if ( false === $pos ) {
				break;
			}
			$at = $pos + $len;
			if ( $k >= $i ) {
				return $at;
			}
		}
		return strlen( $inner );
	}
}

if ( ! function_exists( 'wi_gb_container_inner_source' ) ) {
	/**
	 * Wurzel und Kinder-Markup eines Containers — aus `innerBlocks`, nicht aus `innerHTML`.
	 *
	 * #gemessen (Staging, WP 7.1): in `innerHTML` steht bei einem Container NUR die leere Huelle;
	 * die Kinder liegen als Block-Struktur in `innerBlocks`. `innerContent` des Containers ist
	 * eine Liste aus Text-Stuecken und Platzhaltern — leere Text-Stuecke stehen dort als
	 * Leerstring (nicht als null), und genau daraus baut serialize_block() die Huelle.
	 *
	 * @param array $block Parsed block.
	 * @return array{open:string,inner:string,close:string,children:array}
	 */
	function wi_gb_container_inner_source( $block ) {
		if ( ! is_array( $block ) ) {
			return array( 'open' => '', 'inner' => '', 'close' => '', 'children' => array() );
		}
		$children = ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) ? $block['innerBlocks'] : array();
		$inner    = '';
		foreach ( $children as $child ) {
			if ( is_array( $child ) ) {
				$inner .= "\n" . serialize_block( $child );
			}
		}
		$open  = '';
		$close = '';
		$attr  = '';
		if ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) {
			$attr = $block['innerHTML'];
		} elseif ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			foreach ( $block['innerContent'] as $piece ) {
				if ( is_string( $piece ) && '' !== trim( $piece ) ) {
					$attr = $piece;
					break;
				}
			}
		}
		if ( '' !== $attr ) {
			$first = strpos( $attr, '>' );
			$last  = strrpos( $attr, '<' );
			if ( false !== $first ) {
				$open = substr( $attr, 0, $first + 1 );
			}
			if ( false !== $last ) {
				$close = substr( $attr, $last );
			}
		}
		return array( 'open' => $open, 'inner' => $inner, 'close' => $close, 'children' => $children );
	}
}

if ( ! function_exists( 'wi_gb_inner_holds_change' ) ) {
	/**
	 * Ein neues Kind hinter Kind $after in das MARKUP eines Containers setzen — und danach die
	 * Grenzen/Platzhalter genau so fuehren, wie WordPress sie speichert.
	 *
	 * WARUM (Pruefer-Fund HOCH, auf Staging 2026-10-17 gemessen): ein neues Kind nur in
	 * innerBlocks einzutragen reicht NICHT — serialize_block() schreibt nur Kinder, fuer die es
	 * eine Grenze im Markup findet; in einer Gruppe verschwand dadurch ein Absatz (oder das neue
	 * Kind), waehrend der Host "gespeichert" las. Auch ein selbst gebautes innerContent ist falsch
	 * (es verliert die Grenzen-Kommentare). Der einzige verlaessliche Weg: das neue Kind steht im
	 * Markup, dann liest parse_blocks() unser eigenes Zwischen-Ergebnis und wir uebernehmen seine
	 * Form. Genau dieses Muster ist in wi-reg-hero.php als Falle dokumentiert.
	 *
	 * @param string $inner_html Markup des Containers.
	 * @param int    $after      Index des Kindes (0-basiert), hinter dem eingefuegt wird.
	 * @param string $new_xml    Serialisiertes neues Kind.
	 * @return array{html:string,content:array}|null
	 */
	function wi_gb_inner_holds_change( $inner_mid, $after, $new_xml ) {
		$mid     = (string) $inner_mid;
		$new_xml = (string) $new_xml;
		$after   = (int) $after;
		if ( '' === $mid || '' === $new_xml ) {
			return null;
		}
		// Namen der Kind-Bloecke in Reihenfolge (aus dem Zwischen-Markup gelesen).
		$child_names = array();
		if ( preg_match_all( '/<!--\s+wp:([a-z0-9\-\/]+)/', $mid, $m ) ) {
			$depth = 0;
			foreach ( $m[1] as $nm ) {
				if ( 0 === $depth ) {
					$child_names[] = $nm;
				}
				$depth++;
			}
		}
		if ( empty( $child_names ) || ! isset( $child_names[ $after ] ) ) {
			return null;
		}
		$name  = $child_names[ $after ];
		$tag   = preg_replace( '#^[a-z]+/#', '', $name );
		$needle = '<!-- /wp:' . $tag . ' -->';
		// Die $after-te Oeffnung dieses Namens nehmen (Kinder koennen gleich heissen).
		$occ = -1;
		$from = 0;
		$at   = false;
		while ( false !== ( $cpos = strpos( $mid, '<!-- wp:' . $name, $from ) ) ) {
			$occ++;
			if ( $occ >= $after ) {
				$cend = strpos( $mid, $needle, $cpos );
				if ( false !== $cend ) {
					$at = $cend + strlen( $needle );
				}
				break;
			}
			$from = $cpos + 1;
		}
		if ( false === $at ) {
			return null;
		}
		$mid_new = substr( $mid, 0, $at ) . ' ' . $new_xml . ' ' . substr( $mid, $at );
		$html    = $mid_new;
		// Form von WordPress lesen: ein Wegwerf-Parse des Containers mit dem neuen Kind.
		$probe = parse_blocks( '<!-- wp:group -->' . $html . '<!-- /wp:group -->' );
		$holds = ( isset( $probe[0]['innerContent'] ) && is_array( $probe[0]['innerContent'] ) ) ? $probe[0]['innerContent'] : array();
		if ( empty( $holds ) ) {
			return null;
		}
		return array( 'html' => $html, 'content' => $holds );
	}
}

if ( ! function_exists( 'wi_gb_inner_hold' ) ) {
	/**
	 * Die inneren Stuecke eines Containers AUS SEINEM MARKUP lesen (zwischen dem ersten > und dem
	 * letzten <): Text ausserhalb, Kommentar-Grenzen der Kinder. Nur so kann ein Kind korrekt
	 * eingefuegt werden — ein eigenes innerContent (Text, null, null, Text) wuerde die
	 * Kommentar-Grenzen verlieren und serialize_blocks() haengt den Block dann FALSCH ein
	 * (Staging 2026-10-17 gemessen: "wp:paragraph" landete nach "</div></wp:group>").
	 *
	 * @param string $inner_html Markup des Containers.
	 * @return array Liste aus echten Strings (Text/Kommentar) und null (Platzhalter fuer ein Kind).
	 */
	function wi_gb_inner_hold( $inner_html ) {
		$inner_html = (string) $inner_html;
		$open       = strpos( $inner_html, '>' );
		$close      = strrpos( $inner_html, '<' );
		if ( false === $open || false === $close || $close <= $open ) {
			return array();
		}
		$inner = substr( $inner_html, $open + 1, $close - $open - 1 );
		$hold  = array();
		if ( '' === $inner ) {
			return $hold;
		}
		$parts = preg_split( '/(<!--\s*\/?wp:[^>]*-->)/s', $inner, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $parts as $part ) {
			if ( is_string( $part ) && preg_match( '/^<!--\s*\/?wp:/', $part ) ) {
				$hold[] = $part;
			} elseif ( '' !== trim( (string) $part ) ) {
				$hold[] = (string) $part;
			}
		}
		return $hold;
	}
}

if ( ! function_exists( 'wi_gb_inner_change_holds' ) ) {
	/**
	 * Die eingefuegten Grenzen im Markup nachziehen: Text-Stuecke loesen die null-Platzhalter ab.
	 *
	 * @param string $inner_html Markup des Containers VOR dem Einfuegen.
	 * @param array  $new_hold   Neue inneres Stueck-Liste (aus altem Hold + Grenze + null).
	 * @return string Markup mit nachgezogenen Grenzen.
	 */
	function wi_gb_inner_change_holds( $inner_html, $new_hold ) {
		$inner_html = (string) $inner_html;
		$open       = strpos( $inner_html, '>' );
		$close      = strrpos( $inner_html, '<' );
		if ( false === $open || false === $close || $close <= $open || ! is_array( $new_hold ) ) {
			return $inner_html;
		}
		$old  = wi_gb_inner_hold( $inner_html );
		$head = substr( $inner_html, 0, $open + 1 );
		$tail = substr( $inner_html, $close );
		$i    = 0;
		$n    = count( $new_hold );
		$out  = '';
		while ( $i < $n ) {
			// Lauf echter Strings UEBERNEHMEN, solange beide Listen gleich laufen.
			if ( isset( $old[ $i ] ) && null !== $new_hold[ $i ] && $old[ $i ] === $new_hold[ $i ] ) {
				$out .= $old[ $i ];
				$i++;
				continue;
			}
			if ( null === $new_hold[ $i ] ) {
				// Platzhalter: das naechste alte Stueck bleibt unveraendert stehen.
				if ( isset( $old[ $i ] ) ) {
					$out .= $old[ $i ];
				}
				$i++;
				continue;
			}
			// Neue Grenze/nachgezogener Text: direkt einsetzen, ohne alte Reste zu verbrauchen.
			$out .= $new_hold[ $i ];
			$i++;
		}
		return $head . $out . $tail;
	}
}

if ( ! function_exists( 'wi_gb_apply_changes' ) ) {
	/**
	 * @param array $block   Block (by ref).
	 * @param array $changes Changes.
	 * @return array{found:bool,changed:bool,error:string}
	 */
	function wi_gb_apply_changes( &$block, $changes ) {
		$name    = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$changed = false;

		// #G1-Container-Schutz (Prüfer-Fund 2026-11-07): a container path is a READ address, not a
		// write address. Its visible text only comes from its children, and serialize_blocks()
		// walks the null placeholders in innerContent — replacing both fields would silently drop
		// every nested block. The draft route already refuses this; the path route must too.
		if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
			$count = 0;
			foreach ( $block['innerBlocks'] as $child ) {
				if ( is_array( $child ) && ! empty( $child['blockName'] ) ) {
					$count++;
				}
			}
			return array(
				'found'   => true,
				'changed' => false,
				'error'   => 'This block is a container (' . $name . ') holding ' . $count . ' block(s). Its text lives in the children: address one child path instead. Changing the container itself would drop the nested blocks.',
			);
		}

		$has_text = array_key_exists( 'text', $changes ) && '' !== trim( (string) $changes['text'] );
		if ( $has_text ) {
			$text = wp_kses_post( (string) $changes['text'] );
			$text = trim( $text );
			// #Zeilenumbruch (Tobias 2026-10-17): \n bzw. literales "\n" -> <br>, damit der
			// Umbruch auf der gerenderten Seite sichtbar ist (der Renderer wandelt ihn nicht).
			// Pruefer-Fund NIEDRIG-7: ein Code-Block traegt Umbrueche im <pre> selbst richtig —
			// dort werden nur Escapes gelesen, keine neuen <br> eingebaut.
			$text = wi_gb_text_to_html( $text, 'core/code' !== $name );
			if ( '' !== $text && wi_gb_apply_text( $block, $name, $text ) ) {
				$changed = true;
			}
		}

		$has_image = array_key_exists( 'image_url', $changes ) && '' !== trim( (string) $changes['image_url'] );
		if ( $has_image ) {
			if ( 'core/image' !== $name ) {
				return array( 'found' => true, 'changed' => $changed, 'error' => 'This block is not an image (' . $name . '). Set the image on a core/image block.' );
			}
			$url = esc_url_raw( (string) $changes['image_url'] );
			$alt = isset( $changes['image_alt'] ) ? sanitize_text_field( (string) $changes['image_alt'] ) : ( isset( $block['attrs']['alt'] ) ? (string) $block['attrs']['alt'] : '' );
			$id  = isset( $changes['image_id'] ) ? absint( $changes['image_id'] ) : 0;
			if ( wi_gb_apply_image( $block, $url, $alt, $id ) ) {
				$changed = true;
			}
		}

		return array( 'found' => true, 'changed' => $changed, 'error' => '' );
	}
}

if ( ! function_exists( 'wi_gb_apply_text' ) ) {
	/**
	 * Replace the visible text of a block, keeping its outer tag.
	 *
	 * @param array  $block Block (by ref).
	 * @param string $name  Block name.
	 * @param string $text  New text (already kses-sanitized).
	 * @return bool True when applied.
	 */
 	function wi_gb_apply_text( &$block, $name, $text ) {
		$inner = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$html  = '';
		switch ( $name ) {
			case 'core/paragraph':
			case 'core/heading':
			case 'core/list-item':
			case 'core/quote':
				// FIX (Tobias 2026-09-06): NIE einen nackten <p>/<hN> bauen — das raubt dem Block
				// seine Klassen/Styles (grüner, fetter Hero-Titel wurde ungestylt). wi_gb_retext_
				// keep_style() behaelt das aeussere Tag MIT Attributen und, wenn der sichtbare Text
				// in genau einer Formatierungs-Huelle (<strong> o. ae.) liegt, auch diese Huelle.
				$html = wi_gb_retext_keep_style( $inner, $text );
				if ( '' === $html ) {
					return false;
				}
				break;
			case 'core/button':
				// Replace only the link label (text between <a …> and </a>), keeping the
				// wrapping <div class="wp-block-button"> and the <a href> intact.
				if ( preg_match( '/(<a[^>]*>)(.*?)(<\/a>)/is', $inner, $m ) ) {
					$inner = str_replace( $m[0], $m[1] . $text . $m[3], $inner );
					$block['innerHTML']    = $inner;
					$block['innerContent'] = array( $inner );
					return true;
				}
				return false;
			default:
				$html = wi_gb_rewrap( $inner, $text );
				if ( '' === $html ) {
					return false;
				}
				break;
		}
		$block['innerHTML']    = $html;
		$block['innerContent'] = array( $html );
		return true;
	}
}

if ( ! function_exists( 'wi_gb_retext_keep_style' ) ) {
	/**
	 * Setzt den sichtbaren Text eines Blocks neu, BEHAELT aber das aeussere Tag mitsamt allen
	 * Attributen (class/align/style — z. B. die Klassen des gruenen, fetten Hero-Titels) und,
	 * wenn der sichtbare Text in genau einer inneren Formatierungs-Huelle (<strong>, <em> …)
	 * liegt, auch diese Huelle. FIX 2026-09-06: vorher baute core/paragraph ein nacktes
	 * "<p>text</p>" und der Hero verlor Farbe/Groesse/Fett.
	 *
	 * @param string $inner_html Block-innerHTML.
	 * @param string $text       Neuer Klartext.
	 * @return string Neues innerHTML oder '' wenn kein Wrap ableitbar.
	 */
	function wi_gb_retext_keep_style( $inner_html, $text ) {
		$inner_html = (string) $inner_html;
		if ( ! preg_match( '#^(\s*<[a-zA-Z][a-zA-Z0-9]*[^>]*>)([\s\S]*?)(</[a-zA-Z][a-zA-Z0-9]*>\s*)$#', $inner_html, $outer ) ) {
			return '';
		}
		$open     = $outer[1];
		$body     = $outer[2];
		$close    = $outer[3];
		$full_vis = trim( wi_gb_visible_text( $inner_html ) );
		// #Format-Schutz (Tobias 2026-10-15): VERLUST-GENAU statt Muster-Raten. Wir bauen das
		// Ergebnis, das der Zweig unten liefern würde, und lehnen ab, wenn dabei weniger
		// Formatierungs-Tags übrig blieben als vorher. So bleibt der legitime Fall ("genau eine
		// Hülle um den ganzen Text", z. B. <p><strong>Alles fett</strong></p>) erlaubt, und die
		// echten Verluste (zwei Spans, Fett mitten im Satz) werden immer abgelehnt.
		$wi_tags = static function ( $html ) {
			return preg_match_all( '#<(?:strong|b|em|i|a|span|code|mark|u|sub|sup)\b#i', (string) $html );
		};
		$wi_before = $wi_tags( $body );
		$wi_after  = 0;
		if ( '' !== $full_vis && preg_match( '#^<([a-zA-Z][a-zA-Z0-9]*)([^>]*)>([\s\S]*)</\1>$#', trim( $body ), $wm0 ) ) {
			if ( trim( wi_gb_visible_text( (string) $wm0[3] ) ) === $full_vis && '' !== trim( (string) $wm0[1] ) ) {
				$wi_after = $wi_tags( '<' . $wm0[1] . $wm0[2] . '>' . $text . '</' . $wm0[1] . '>' );
			}
		}
		$wi_after_fallback = $wi_tags( $text );
		// Der bessere der beiden Wege zählt: die "eine Hülle"-Rückgabe ODER der Fallback.
		$wi_best_after = max( $wi_after, $wi_after_fallback );
		// Pruefer-Fund HOCH-1 (2026-10-17): die Sperre fragte "enthaelt der neue Text '<'?" —
		// seit der Umbruch-Wandlung hat JEDER mehrzeilige Text ein <br>, damit war der Schutz
		// blind und eine formatierte Zeile wurde still flachgemacht (gemessen: <strong> weg).
		// Entschieden wird am Verlust der FORMAT-Tags. Als "der Host bringt eigene Formatierung
		// mit" zaehlt nur ein Tag AUSSER <br> (das <br> hat der Umbruch-Helfer gesetzt, es ist
		// keine Entscheidung des Hosts) — sonst waere die Sperre fuer jeden mehrzeiligen Text weg.
		$wi_text_own_markup = (bool) preg_match( '#<(?!br\s*/?>)[a-zA-Z/]#', (string) $text );
		if ( ! $wi_text_own_markup && $wi_before > $wi_best_after ) {
			return '';
		}
		// Genau EINE innere Huelle, deren sichtbarer Text dem GESAMTEN sichtbaren Text entspricht
		// (Formatierungs-Wrapper ohne eigenen Text) -> Huelle behalten: <p class=…><strong>neu</strong></p>.
		if ( '' !== $full_vis && preg_match( '#^<([a-zA-Z][a-zA-Z0-9]*)([^>]*)>([\s\S]*)</\1>$#', trim( $body ), $wm ) ) {
			$inner_vis = trim( wi_gb_visible_text( (string) $wm[3] ) );
			if ( $inner_vis === $full_vis && '' !== trim( (string) $wm[1] ) ) {
				return $open . '<' . $wm[1] . $wm[2] . '>' . $text . '</' . $wm[1] . '>' . $close;
			}
		}
		// Pruefer-Fund MITTEL-2 (2026-10-17): ein Code-Block ist ein <pre>, kein Absatz — ein
		// <br> darin macht aus zwei Zeilen wieder eine (und das Kopieren liefert eine Zeile).
		// Der Aufrufer hat fuer core/code nichts gewandelt; hier wird vermieden, ein doch
		// vorhandenes <br> in den Code zu schreiben.
		if ( false !== stripos( trim( $open ), '<pre' ) || false !== stripos( trim( $open ), '<code' ) ) {
			$text = (string) preg_replace( '#\s*<br\s*/?>\s*#i', "\n", (string) $text );
			$text = rtrim( $text, "\n" );
		}
		return $open . $text . $close;
		// (Kommentar-Ende: der Fallback behaelt das aeussere Tag MIT Attributen und verwirft das
		// innere Markup — ein Verlust hat der Format-Schutz oben bereits abgelehnt.)
	}
}

if ( ! function_exists( 'wi_gb_rewrap' ) ) {
	/**
	 * Keep the block's outer tag (with attributes) and replace the text inside it.
	 *
	 * @param string $inner_html Block innerHTML.
	 * @param string $text       New text.
	 * @return string New innerHTML, or '' when no wrap could be inferred.
	 */
	function wi_gb_rewrap( $inner_html, $text ) {
		if ( preg_match( '/^\s*(<[a-z0-9]+[^>]*>)/i', $inner_html, $open ) ) {
			if ( preg_match( '/(<\/[a-z0-9]+>)\s*$/i', $inner_html, $close ) ) {
				return $open[1] . $text . $close[1];
			}
		}
		return '';
	}
}

if ( ! function_exists( 'wi_gb_apply_image' ) ) {
	/**
	 * Swap an image block's src/alt (and optional attachment id), keeping figure classes/caption.
	 *
	 * @param array  $block Block (by ref).
	 * @param string $url   New image URL.
	 * @param string $alt   New alt text.
	 * @param int    $id    Optional attachment id.
	 * @return bool True when applied.
	 */
	function wi_gb_apply_image( &$block, $url, $alt, $id ) {
		$inner = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		$new   = preg_replace( '/src="[^"]*"/i', 'src="' . esc_attr( $url ) . '"', $inner, 1, $count );
		if ( $count < 1 ) {
			return false;
		}
		$new = preg_replace( '/alt="[^"]*"/i', 'alt="' . esc_attr( $alt ) . '"', $new, 1 );
		$block['innerHTML']    = $new;
		$block['innerContent'] = array( $new );
		if ( isset( $block['attrs'] ) && is_array( $block['attrs'] ) ) {
			$block['attrs']['url'] = $url;
			$block['attrs']['alt'] = $alt;
			if ( $id > 0 ) {
				$block['attrs']['id'] = $id;
			}
		} else {
			$attrs       = array( 'url' => $url, 'alt' => $alt );
			$block['attrs'] = $attrs;
			if ( $id > 0 ) {
				$block['attrs']['id'] = $id;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_gb_media_search' ) ) {
	/**
	 * Search the local WordPress media library for images.
	 *
	 * @param string $search Keyword (empty = most recent).
	 * @param int    $limit  Max results (1-50).
	 * @return array<int,array{id:int,url:string,title:string,alt:string}>
	 */
	function wi_gb_media_search( $search, $limit = 20 ) {
		$args = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => max( 1, min( 50, (int) $limit ) ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== trim( (string) $search ) ) {
			$args['s'] = sanitize_text_field( (string) $search );
		}
		$posts = get_posts( $args );
		$out   = array();
		foreach ( $posts as $p ) {
			$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $p->ID ) : '';
			if ( '' === $url ) {
				continue;
			}
			$out[] = array(
				'id'    => (int) $p->ID,
				'url'   => $url,
				'title' => (string) $p->post_title,
				'alt'   => (string) get_post_meta( $p->ID, '_wp_attachment_image_alt', true ),
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_visible_text' ) ) {
	/**
	 * Sichtbarer Text eines Block-HTMLs: Tags entfernt, Leerzeichen auf je eines kollabiert.
	 *
	 * Dieselbe Normalisierung, mit der page_text im Frontend-Chat-Payload aufgebaut wird
	 * (wi_agent_frontend_page_text), damit ein vom Modell zitierter Anker wörtlich gegen den
	 * Text eines Blocks passt.
	 *
	 * @param string $html Block-innerHTML (oder roher Text).
	 * @return string
	 */
	function wi_gb_visible_text( $html ) {
		// #Zeilenumbruch (Tobias 2026-10-17): <br> ist ein Wortabstand, kein Nichts — sonst
		// liest der Agent "Druck undknapp", obwohl auf der Seite zwei Zeilen stehen.
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) preg_replace( '#<br\s*/?>#i', ' ', (string) $html ) ) ) );
		// #gemessen (Staging 2026-10-17): der Block traegt "Tipps &amp; Tricks" (so schreibt
		// wp_kses_post), der Host tippt "Tipps & Tricks" — ohne Dekodierung fand der Anker die
		// Zeile nicht ("steht nicht auf der Seite"). Vergleichstext, kein Schreibwert.
		// #G1 (Tobias 2026-11-07): ENT_HTML5 dekodiert auch das, was der Editor schreibt
		// (&nbsp;, &hellip;, &bdquo;); das geschuetzte Leerzeichen wird zum normalen, sonst
		// findet niemand die Zeile, die er auf dem Bildschirm liest.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return str_replace( "\xC2\xA0", ' ', $text );
	}
}

if ( ! function_exists( 'wi_gb_new_paragraph_block' ) ) {
	/**
	 * Einen frischen core/paragraph-Block aus Klartext bauen (ueber parse_blocks, damit der
	 * Block die identische Form hat, die serialize_blocks sonst erzeugen wuerde).
	 *
	 * @param string $text Klartext (plain, kein HTML).
	 * @return array|null Block oder null.
	 */
	function wi_gb_new_paragraph_block( $text ) {
		// #Bullets (Pruefer 2026-09-15): ein mehrzeiliger Draft (Stichpunkte) darf nicht von der
		// wpautop-Verfuegbarkeit des Renderers abhaengen. \n -> <br> im Absatz ist deterministisch
		// und sicher: laeuft der Renderer zusaetzlich wpautop, verdoppelt es nicht (es sieht nur
		// das <br>, kein nacktes \n). Ein einzeiliger Draft bleibt unveraendert.
		// #Zeilenumbruch global (Tobias 2026-10-17): derselbe Helfer wie die anderen Schreibpfade
		// — bisheriger Fall bleibt byte-gleich (einfacher mehrzeiliger Text -> dieselben <br>),
		// zusaetzlich wird ein vorhandenes <br> nicht verdoppelt.
		$text   = wi_gb_text_to_html( (string) $text );
		$html   = '<p>' . $text . '</p>';
		$parsed = function_exists( 'parse_blocks' ) ? parse_blocks( '<!-- wp:paragraph -->' . $html . '<!-- /wp:paragraph -->' ) : array();
		if ( is_array( $parsed ) && isset( $parsed[0] ) && is_array( $parsed[0] ) && ! empty( $parsed[0]['blockName'] ) ) {
			return $parsed[0];
		}
		return null;
	}
}

if ( ! function_exists( 'wi_gb_insert_parents' ) ) {
	/**
	 * Container, in die ein neuer Absatz als KIND darf.
	 *
	 * #gemessen (Kanon-Staging, WP 7.1, 2026-10-17): group/column/cover fuehren ihren Inhalt als
	 * innerBlocks mit GENAU einem null-Platzhalter je Kind; ein zusaetzliches Paar
	 * ("\n\n", null) hinter dem Kind ergibt nach serialize_blocks() genau ein Kind mehr, in der
	 * richtigen Reihenfolge, und render_block() zeigt dieselbe Reihenfolge.
	 *
	 * BEWUSST NICHT dabei (Text-/Fremd-Container, dort klettert der Ort eine Ebene hoeher):
	 * core/list und core/list-item (ein <p> in <ul> ist ungueltiges HTML), core/quote,
	 * core/pullquote, core/table, core/columns (nur core/column), core/buttons (nur core/button),
	 * core/media-text (eigene Huelle), core/block und core/template-part (fremder Inhalt).
	 *
	 * ACHTUNG core/group: der Name allein reicht NICHT — eine Gruppe mit layout.type
	 * flex|grid ordnet ihre Kinder horizontal (siehe wi_gb_insert_parent_ok()).
	 *
	 * @return string[]
	 */
	function wi_gb_insert_parents() {
		return array( 'core/group', 'core/column', 'core/cover' );
	}
}

if ( ! function_exists( 'wi_gb_insert_parent_ok' ) ) {
	/**
	 * Darf in DIESEN Block ein neuer Absatz als Kind? (Name erlaubt UND Layout vertikal.)
	 *
	 * #gemessen (Pruefer-Fund MITTEL 2026-10-17): core/group ist nicht automatisch vertikal.
	 * Mit "layout":{"type":"flex"} (Zeile) oder {"type":"grid"} (Kacheln) ordnet die Gruppe
	 * ihre Kinder HORIZONTAL — der neue Absatz landete dadurch in derselben Zeile wie der
	 * CTA-Knopf bzw. als zusaetzliche Kachel. Solche Gruppen sind kein Einfuege-Elter; der
	 * Suchweg klettert dann eine Ebene hoeher (Absatz als Geschwister hinter der Gruppe).
	 *
	 * vertical: type fehlt ODER default/constrained/flow/section.
	 * core/column und core/cover bleiben erlaubt (sie fuehren ihre Kinder vertikal).
	 *
	 * @param array $node Block.
	 * @return bool
	 */
	function wi_gb_insert_parent_ok( $node ) {
		if ( ! is_array( $node ) ) {
			return false;
		}
		$name = isset( $node['blockName'] ) ? (string) $node['blockName'] : '';
		if ( ! in_array( $name, wi_gb_insert_parents(), true ) ) {
			return false;
		}
		if ( 'core/group' !== $name ) {
			return true;
		}
		$type = '';
		if ( isset( $node['attrs']['layout']['type'] ) ) {
			$type = strtolower( trim( (string) $node['attrs']['layout']['type'] ) );
		}
		return ! in_array( $type, array( 'flex', 'grid' ), true );
	}
}

if ( ! function_exists( 'wi_gb_block_at' ) ) {
	/**
	 * Block an einem Pfad — nur lesend. Der Pfad ist eine Liste von Kind-Indizes
	 * ([0,1] = zweites Kind des ersten Blocks); null, wenn er nicht existiert.
	 *
	 * @param array $blocks Blockliste einer Ebene.
	 * @param array $path   Indizes.
	 * @return array|null
	 */
	function wi_gb_block_at( $blocks, $path ) {
		$node = $blocks;
		$last = count( (array) $path ) - 1;
		foreach ( (array) $path as $level => $idx ) {
			$idx = (int) $idx;
			if ( ! is_array( $node ) || ! isset( $node[ $idx ] ) ) {
				return null;
			}
			$node = $node[ $idx ];
			if ( $level < $last ) {
				if ( empty( $node['innerBlocks'] ) || ! is_array( $node['innerBlocks'] ) ) {
					return null;
				}
				$node = $node['innerBlocks'];
			}
		}
		return $node;
	}
}

if ( ! function_exists( 'wi_gb_anchor_path' ) ) {
	/**
	 * Pfad des ERSTEN Blocks, dessen sichtbarer Text den Anker traegt (Tiefensuche in
	 * Dokument-Reihenfolge, wie bisher; schreibgeschuetzte Bloecke werden uebersprungen).
	 *
	 * @param array  $blocks     Blockliste.
	 * @param string $anchor     Ankertext.
	 * @param bool   $exact_only Nur gleicher sichtbarer Text.
	 * @param array  $prefix     Bereits gelaufener Pfad (Rekursion).
	 * @return array|null
	 */
	function wi_gb_anchor_path( $blocks, $anchor, $exact_only, $prefix = array() ) {
		foreach ( $blocks as $i => $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name  = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$inner = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			if ( '' !== $name && ! in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed' ), true ) ) {
				$vis = '' !== $inner ? wi_gb_visible_text( $inner ) : '';
				if ( '' !== $vis ) {
					$matched = $exact_only ? ( $vis === $anchor ) : ( false !== strpos( $vis, $anchor ) );
					if ( $matched ) {
						return array_merge( $prefix, array( $i ) );
					}
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$deep = wi_gb_anchor_path( $b['innerBlocks'], $anchor, $exact_only, array_merge( $prefix, array( $i ) ) );
				if ( null !== $deep ) {
					return $deep;
				}
			}
		}
		return null;
	}
}

if ( ! function_exists( 'wi_gb_deep_text' ) ) {
	/**
	 * Sichtbarer Text eines Blocks MIT seinen Kindern.
	 *
	 * WARUM: core/list, core/quote und core/pullquote tragen ihren Text in den Kindern — bei
	 * core/list ist der eigene innerHTML die leere Huelle. Ohne diesen Text ist "fuege nach der
	 * Liste einen Absatz ein" nicht adressierbar (Anker = ganzer Listentext).
	 *
	 * Und bei core/quote steht ein Teil im EIGENEN innerHTML (Autor im klassischen <cite>),
	 * der Zitattext in den Kindern — beides wird deshalb zusammengefuehrt, nie nur eins.
	 *
	 * NUR fuer diese drei Typen gedacht — fuer group/columns wuerde der ganze Seitenbereich
	 * treffen und den Einfuege-Ort verschlucken.
	 *
	 * @param array $block Block.
	 * @return string
	 */
	function wi_gb_deep_text( $block ) {
		$kids = ( isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) ? $block['innerBlocks'] : array();
		$own  = ( isset( $block['innerHTML'] ) && is_string( $block['innerHTML'] ) ) ? wi_gb_visible_text( $block['innerHTML'] ) : '';
		if ( empty( $kids ) ) {
			return $own;
		}
		// #gemessen (Pruefer-Fund MITTEL 2026-10-17): eigener Text ist NICHT das Ende.
		// core/quote traegt bei klassischem <cite> den Autor im eigenen innerHTML und den
		// Zitattext in den Kindern — der fruehere Sofort-Return lieferte nur "Autor", der
		// Anker "Zitattext + Autor" fand nichts (anchor_not_found), obwohl das Zitat sichtbar ist.
		// Reihenfolge = Seitenreihenfolge: innerContent ist die geordnete Liste aus Text-Stuecken
		// und null-Platzhaltern (genau einer je Kind), also Autor hinter dem Zitattext.
		$hold  = ( isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) ? $block['innerContent'] : array();
		$nulls = 0;
		foreach ( $hold as $piece ) {
			if ( null === $piece ) {
				$nulls++;
			}
		}
		$parts = array();
		if ( $nulls === count( $kids ) ) {
			$child = 0;
			foreach ( $hold as $piece ) {
				if ( null === $piece ) {
					$t = wi_gb_deep_text( $kids[ $child ] );
					$child++;
				} else {
					$t = wi_gb_visible_text( (string) $piece );
				}
				if ( '' !== $t ) {
					$parts[] = $t;
				}
			}
			return implode( ' ', $parts );
		}
		// Markup nicht sicher lesbar (Platzhalterzahl weicht ab): eigener Text zuerst, dann die
		// Kinder — zusammenfuehren, nie still etwas verschlucken.
		if ( '' !== $own ) {
			$parts[] = $own;
		}
		foreach ( $kids as $kid ) {
			if ( ! is_array( $kid ) ) {
				continue;
			}
			$t = wi_gb_deep_text( $kid );
			if ( '' !== $t ) {
				$parts[] = $t;
			}
		}
		return implode( ' ', $parts );
	}
}

if ( ! function_exists( 'wi_gb_anchor_path_deep' ) ) {
	/**
	 * Letzter Suchdurchgang: Anker gegen den TIEFEN Text von list/quote/pullquote.
	 * Wird erst versucht, wenn kein Block mit eigenem Text passt — die Reihenfolge der bisherigen
	 * Treffer bleibt damit unveraendert.
	 *
	 * @param array  $blocks     Blockliste.
	 * @param string $anchor     Ankertext.
	 * @param bool   $exact_only Nur gleicher Text.
	 * @param array  $prefix     Bereits gelaufener Pfad.
	 * @return array|null
	 */
	function wi_gb_anchor_path_deep( $blocks, $anchor, $exact_only, $prefix = array() ) {
		$types = array( 'core/list', 'core/quote', 'core/pullquote' );
		foreach ( $blocks as $i => $b ) {
			if ( ! is_array( $b ) || empty( $b['blockName'] ) ) {
				continue;
			}
			if ( in_array( (string) $b['blockName'], $types, true ) ) {
				$text    = wi_gb_deep_text( $b );
				$matched = $exact_only ? ( $text === $anchor ) : ( '' !== $text && false !== strpos( $text, $anchor ) );
				if ( $matched ) {
					return array_merge( $prefix, array( $i ) );
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$deep = wi_gb_anchor_path_deep( $b['innerBlocks'], $anchor, $exact_only, array_merge( $prefix, array( $i ) ) );
				if ( null !== $deep ) {
					return $deep;
				}
			}
		}
		return null;
	}
}

if ( ! function_exists( 'wi_gb_insert_place' ) ) {
	/**
	 * Einfuege-Plan fuer einen Treffer: tiefster erlaubter Layout-Container auf dem Weg
	 * (dort hinter dem direkten Kind) — sonst die oberste Ebene hinter dem Treffer.
	 *
	 * @param array $blocks Blockliste.
	 * @param array $path   Trefferpfad.
	 * @return array{container:array,after:int,parent:string}
	 */
	function wi_gb_insert_place( $blocks, $path ) {
		$path = array_values( (array) $path );
		for ( $level = count( $path ) - 2; $level >= 0; $level-- ) {
			$node = wi_gb_block_at( $blocks, array_slice( $path, 0, $level + 1 ) );
			if ( wi_gb_insert_parent_ok( $node ) ) {
				return array(
					'container' => array_slice( $path, 0, $level + 1 ),
					'after'     => (int) $path[ $level + 1 ],
					'parent'    => (string) $node['blockName'],
				);
			}
		}
		return array( 'container' => array(), 'after' => (int) $path[0], 'parent' => '(root)' );
	}
}

if ( ! function_exists( 'wi_gb_insert_child_after' ) ) {
	/**
	 * Neues Kind hinter Kind $after in einen Container setzen — innerBlocks UND innerContent
	 * gemeinsam fuehren.
	 *
	 * #gemessen (Pruefer-Fund HOCH 2026-10-17): nur innerBlocks zu erweitern verliert ein Kind
	 * (serialize_block schreibt nur Platzhalter). Und: Text zwischen Kindern (z. B. "Roher Text")
	 * steht als STRING-Stueck in innerContent, nicht als eigener Block — die Zahl der
	 * null-Platzhalter ist deshalb immer genau die Zahl der Kinder. Weicht sie ab, ist das
	 * Markup nicht sicher verlaengerbar -> ehrlich ablehnen statt raten.
	 *
	 * @param array  $container Container-Block (by ref).
	 * @param int    $after     Index des Kindes davor.
	 * @param array  $block     Neuer Block.
	 * @param string $err       Fehlercode (by ref).
	 * @return bool
	 */
	function wi_gb_insert_child_after( &$container, $after, $block, &$err ) {
		$after = (int) $after;
		$kids  = ( isset( $container['innerBlocks'] ) && is_array( $container['innerBlocks'] ) ) ? $container['innerBlocks'] : array();
		$hold  = ( isset( $container['innerContent'] ) && is_array( $container['innerContent'] ) ) ? $container['innerContent'] : array();
		$nulls = 0;
		foreach ( $hold as $piece ) {
			if ( null === $piece ) {
				$nulls++;
			}
		}
		if ( ! isset( $kids[ $after ] ) || $nulls !== count( $kids ) ) {
			$err = 'insert_container_unsafe';
			return false;
		}
		array_splice( $container['innerBlocks'], $after + 1, 0, array( $block ) );
		$out   = array();
		$child = 0;
		foreach ( $hold as $piece ) {
			$out[] = $piece;
			if ( null === $piece ) {
				if ( $child === $after ) {
					$out[] = "\n\n";
					$out[] = null;
				}
				$child++;
			}
		}
		$container['innerContent'] = $out;
		return true;
	}
}

if ( ! function_exists( 'wi_gb_insert_after_path' ) ) {
	/**
	 * Einfuegen nach einem Plan (Container-Pfad + Index) — laeuft rekursiv bis zur richtigen
	 * Ebene und schreibt dort in die echte Struktur (Referenz auf das Array-Element).
	 *
	 * @param array  $blocks Blockliste (by ref).
	 * @param array  $plan   Aus wi_gb_insert_place().
	 * @param array  $block  Neuer Block.
	 * @param string $err    Fehlercode (by ref).
	 * @return bool
	 */
	function wi_gb_insert_after_path( &$blocks, $plan, $block, &$err ) {
		$container = isset( $plan['container'] ) ? (array) $plan['container'] : array();
		$after     = isset( $plan['after'] ) ? (int) $plan['after'] : -1;
		if ( empty( $container ) ) {
			if ( ! isset( $blocks[ $after ] ) || ! is_array( $blocks[ $after ] ) ) {
				$err = 'insert_container_unsafe';
				return false;
			}
			array_splice( $blocks, $after + 1, 0, array( $block ) );
			return true;
		}
		$idx = (int) array_shift( $container );
		if ( ! isset( $blocks[ $idx ] ) || ! is_array( $blocks[ $idx ] ) ) {
			$err = 'insert_container_unsafe';
			return false;
		}
		if ( empty( $container ) ) {
			return wi_gb_insert_child_after( $blocks[ $idx ], $after, $block, $err );
		}
		if ( empty( $blocks[ $idx ]['innerBlocks'] ) || ! is_array( $blocks[ $idx ]['innerBlocks'] ) ) {
			$err = 'insert_container_unsafe';
			return false;
		}
		return wi_gb_insert_after_path(
			$blocks[ $idx ]['innerBlocks'],
			array( 'container' => $container, 'after' => $after ),
			$block,
			$err
		);
	}
}

if ( ! function_exists( 'wi_gb_draft_insert_after' ) ) {
	/**
	 * Finde den Anker und setze einen neuen Absatz an den SICHEREN Ort: nie in einen
	 * Text-Container (list/quote/table/...), sondern in den tiefsten erlaubten Layout-Container
	 * oder auf die oberste Ebene direkt hinter den Treffer.
	 *
	 * #gemessen (Tobias 2026-10-17): der alte Weg setzte den Absatz als Kind einer core/list
	 * (Punkt war ein core/list-item) — <p> in <ul>, ungueltiges HTML, und der naechste Punkt
	 * verschwand, weil serialize_block nur Platzhalter schreibt.
	 *
	 * @param array  $blocks     Bloecke (by ref).
	 * @param string $anchor     Normalisierter Ankertext.
	 * @param string $text       Neuer Absatztext.
	 * @param bool   $exact_only Nur GLEICHER sichtbarer Text (nicht "enthaelt").
	 * @param string $err        Fehlergrund (by ref).
	 * @return bool
	 */
	function wi_gb_draft_insert_after( &$blocks, $anchor, $text, $exact_only, &$err ) {
		$path = wi_gb_anchor_path( $blocks, $anchor, $exact_only );
		if ( null === $path && ! $exact_only ) {
			// Letzter Durchgang: "die Liste/das Zitat selbst" als Anker (Text steckt in den Kindern).
			$path = wi_gb_anchor_path_deep( $blocks, $anchor, true );
			if ( null === $path ) {
				$path = wi_gb_anchor_path_deep( $blocks, $anchor, false );
			}
		}
		if ( null === $path ) {
			return false;
		}
		$nb = wi_gb_new_paragraph_block( $text );
		if ( ! is_array( $nb ) ) {
			$err = 'new_block_failed';
			return false;
		}
		return wi_gb_insert_after_path( $blocks, wi_gb_insert_place( $blocks, $path ), $nb, $err );
	}
}

if ( ! function_exists( 'wi_gb_draft_insert_top' ) ) {
	/**
	 * Setze einen neuen Absatz-Block VOR den ERSTEN Block des Seiteninhalts (Position 0).
	 *
	 * #Anfang (Tobias 2026-09-14): Auf einer aus WebinarIgnition-Shortcodes gebauten Seite ist
	 * der erste Block ein schreibgeschuetztes core/shortcode — der Anker-Insert kann ihn nie
	 * treffen. "Am Anfang/oben" heisst deshalb: einen neuen Block davor setzen, ohne den ersten
	 * (oder irgendeinen) bestehenden Block anzufassen. Genau das leistet diese Funktion.
	 *
	 * @param array  $blocks Bloecke (by ref).
	 * @param string $text   Neuer Absatztext.
	 * @param string $err    Fehlergrund (by ref).
	 * @return bool
	 */
	function wi_gb_draft_insert_top( &$blocks, $text, &$err ) {
		$nb = wi_gb_new_paragraph_block( $text );
		if ( ! is_array( $nb ) ) {
			$err = 'new_block_failed';
			return false;
		}
		array_splice( $blocks, 0, 0, array( $nb ) );
		return true;
	}
}

if ( ! function_exists( 'wi_gb_draft_replace_text' ) ) {
	/**
	 * Finde den Block, dessen sichtbarer Text dem Anker entspricht, und ersetze dessen
	 * sichtbaren Text komplett (aengere Schreibweise: wi_gb_apply_text behaelt die aeussere
	 * Struktur/Tag). Fuer Teil-Strings (Anker ist nur ein Satz im Block) wird versucht, die
	 * Fundstelle wörtlich im schlichten inneren Text zu ersetzen; Bloecke mit Markup im Text
	 * (nicht nur ein aeusseres Tag) werden ehrlich abgelehnt, nie stumm verfaelscht.
	 *
	 * @param array  $blocks     Bloecke (by ref).
	 * @param string $anchor     Normalisierter Ankertext.
	 * @param string $text       Neuer Text.
	 * @param bool   $exact_only Nur GLEICHER sichtbarer Text (nicht "enthaelt").
	 * @param string $err        Fehlergrund (by ref).
	 * @return bool
	 */
	function wi_gb_draft_replace_text( &$blocks, $anchor, $text, $exact_only, &$err ) {
		foreach ( $blocks as $i => &$b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			// #Container-Schutz (Prüfer-Fix 2026-09-25): NUR BLATT-Bloecke duerfen selbst ersetzt
			// werden. Ein Container (core/group/columns/…) traegt seinen Text nur aus den Kindern;
			// wi_gb_apply_text/wi_gb_replace_partial_block_text wuerden seinen innerContent auf
			// EINEN String setzen und die Kind-Bloecke aus dem serialisierten Inhalt verlieren.
			// Container werden uebersprungen und unten in ihre Kinder rekuriert.
			if ( '' !== $name && empty( $b['innerBlocks'] ) && ! in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed' ), true ) ) {
				$inner = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
				$vis   = '' !== $inner ? wi_gb_visible_text( $inner ) : '';
				if ( '' !== $vis && ! $exact_only && $vis !== $anchor && false !== strpos( $vis, $anchor ) ) {
					// #A1108 (Tobias 2026-09-25): a SUPERSET anchor used as a mere substring
					// ("… kein zusätzliches" inside "… kein zusätzliches Tool braucht") must NOT be
					// partial-replaced — that duplicated the tail ("… Tool braucht Tool braucht").
					// Only refuse when the visible text carries a REST after the anchor (that rest
					// is what would be duplicated); a plain word extension ("Montag" -> "Montag und
					// Dienstag") stays allowed.
					$wi_blocked = false;
					if ( false !== strpos( $text, $anchor ) ) {
						$wi_apos = strpos( $vis, $anchor );
						$wi_rest = ( false !== $wi_apos ) ? trim( substr( $vis, $wi_apos + strlen( $anchor ) ) ) : '';
						if ( '' !== $wi_rest ) {
							$err        = 'replace_text_ambiguous';
							$wi_blocked = true;
						}
					}
					if ( ! $wi_blocked ) {
						if ( ! wi_gb_replace_partial_block_text( $b, $anchor, $text ) ) {
							$err = 'replace_text_formatting';
							// Block enthaelt Markup/Entities — ehrlich weiter nach einem sauberen
							// Treffer suchen, auch in den Kindern (Prüfer-Fix 2026-09-25: ein
							// `continue` uebersprang hier die innerBlocks-Rekursion).
						} else {
							return true;
						}
					}
				} elseif ( $exact_only && $vis === $anchor ) {
					// #Zeilenumbruch (Tobias 2026-10-17): Dieser Zweig ruft wi_gb_apply_text()
					// DIREKT (nicht ueber wi_gb_apply_changes) — der Ersatztext muss deshalb hier
					// gewandelt werden, sonst bliebe ein \n als unsichtbarer Umbruch stehen.
					$wi_text_html = ( 'core/code' === $name ) ? (string) $text : wi_gb_text_to_html( (string) $text );
					if ( wi_gb_apply_text( $b, $name, $wi_text_html ) ) {
						return true;
					}
					// Dieser Block ist nicht ersetzbar (z. B. Sonderblock mit sichtbarem Text):
					// ehrlich weiter nach einem anderen exakten Treffer suchen, Grund merken.
					$err = 'replace_text_not_applicable';
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				if ( wi_gb_draft_replace_text( $b['innerBlocks'], $anchor, $text, $exact_only, $err ) ) {
					return true;
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_gb_replace_partial_block_text' ) ) {
	/**
	 * Teil-Ersetzung eines Ankers im inneren Text eines Blocks, NUR wenn dessen innerHTML aus
	 * genau einem aeusseren Tag mit Klartext besteht (kein inneres Markup, keine Entities im
	 * Anker noetig). Max. 1 Ersetzung (erste Fundstelle).
	 *
	 * @param array  $block  Block (by ref).
	 * @param string $anchor Anker.
	 * @param string $text   Neuer Text.
	 * @return bool True, wenn wörtlich ersetzt.
	 */
	function wi_gb_replace_partial_block_text( &$block, $anchor, $text ) {
		// #Zeilenumbruch (Tobias 2026-10-17): Ersatztext vor dem Einsetzen wandeln — der
		// Renderer der Seite macht aus \n kein <br>, der Umbruch bliebe sonst unsichtbar.
		// Ausnahme core/code (Pruefer-Fund MITTEL-2): im <pre> ist die nackte Newline richtig.
		$wi_partial_is_code = ( 'core/code' === ( isset( $block['blockName'] ) ? (string) $block['blockName'] : '' ) );
		$text  = $wi_partial_is_code ? (string) $text : wi_gb_text_to_html( (string) $text );
		$inner = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';
		if ( ! preg_match( '#^(\s*<[a-zA-Z][a-zA-Z0-9]*[^>]*>)(.*?)(</[a-zA-Z][a-zA-Z0-9]*>\s*)$#s', $inner, $m ) ) {
			return false;
		}
		$body = $m[2];
		$pos  = strpos( $body, $anchor );
		if ( false === $pos ) {
			return false;
		}
		$body              = substr_replace( $body, $text, $pos, strlen( $anchor ) );
		$new               = $m[1] . $body . $m[3];
		$block['innerHTML']    = $new;
		$block['innerContent'] = array( $new );
		return true;
	}
}

if ( ! function_exists( 'wi_gb_draft_scan' ) ) {
	/**
	 * Blockweise Vorschau auf einen Anker (Prüfer-Fixrunde MITTEL-5 + NIEDRIG-8, 2026-09-05).
	 *
	 * Laeuft VOR dem eigentlichen Insert/Replace einmal ueber den ganzen Baum und zaehlt
	 * ehrlich: (a) wie oft der Anker insgesamt in editierbaren Bloechen steht (matches — die
	 * Operation fasst nur die erste Fundstelle an, der Rest bleibt unberuehrt) und (b) ob der
	 * Anker NUR/ebenfalls in schreibgeschuetzten Bloechen (core/shortcode, core/html,
	 * core/embed) vorkommt (readonly — dann ist er NICHT automatisch aenderbar, nur anzeigbar).
	 *
	 * @param array  $blocks Bloecke (Baum aus parse_blocks).
	 * @param string $anchor Normalisierter Ankertext.
	 * @param string $mode   '' = sichtbarer Text (Standard). 'wk' = Wort-kollabiert mit
	 *                       <br> als Leerzeichen (Tobias 2026-10-17): fuer die Frage "steht der
	 *                       Anker NOCH da?" — ein eingefuegter Zeilenumbruch darf die Zeile nicht
	 *                       als unveraendert erscheinen lassen.
	 * @return array{matches:int,readonly:bool}
	 */
	function wi_gb_draft_scan( $blocks, $anchor, $mode = '' ) {
		$matches  = 0;
		$readonly = false;
		$wk       = ( 'wk' === (string) $mode );
		if ( $wk && function_exists( 'wi_fea_read_text_norm' ) ) {
			$anchor = wi_fea_read_text_norm( $anchor );
		}
		foreach ( $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name  = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$inner = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			$vis   = '' !== $inner ? wi_gb_visible_text( $inner ) : '';
			if ( $wk ) {
				$vis = '' !== $inner ? wi_fea_read_text_norm( $inner ) : '';
			}
			if ( '' !== $name && '' !== $vis ) {
				if ( in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed' ), true ) ) {
					if ( false !== strpos( $vis, $anchor ) ) {
						$readonly = true;
					}
				} else {
					// Substring-Vorkommen wie klein_edit: ein Block kann den Anker mehrfach tragen.
					$matches += substr_count( $vis, $anchor );
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				$sub          = wi_gb_draft_scan( $b['innerBlocks'], $anchor, $mode );
				$matches     += $sub['matches'];
				$readonly     = $readonly || $sub['readonly'];
			}
		}
		return array( 'matches' => $matches, 'readonly' => $readonly );
	}
}

if ( ! function_exists( 'wi_gb_apply_text_draft' ) ) {
	/**
	 * Wende einen KI-Textentwurf (DRAFT, noch nicht gespeichert) deterministisch auf den
	 * Seiteninhalt an: parse_blocks -> Block finden (Anker = sichtbarer Text) -> aendern bzw.
	 * Absatz dahinter einfuegen -> serialisieren. Kein wp_update_post hier — das macht der
	 * Aufrufer mit denselben Guards wie wi_fea_maybe_literal_edit.
	 *
	 * @param string $content Page post_content.
	 * @param string $kind    insert_after | replace_text.
	 * @param string $anchor  Verbatum sichtbarer Zieltext (normalisiert, ohne HTML).
	 * @param string $text    Neuer/gekürzter Text (plain, ohne HTML).
	 * @return array{ok:bool,content?:string,error?:string,mode?:string,matches?:int}
	 */
	function wi_gb_apply_text_draft( $content, $kind, $anchor, $text ) {
		if ( ! function_exists( 'parse_blocks' ) || ! function_exists( 'serialize_blocks' ) ) {
			return array( 'ok' => false, 'error' => 'Gutenberg block API is not available.' );
		}
		$anchor = trim( (string) $anchor );
		$text   = trim( (string) $text );
		// #Anfang (Tobias 2026-09-14): "insert_top" places a NEW block at position 0 of the page
		// content (above the first block) and needs NO anchor — that is exactly the case on a page
		// built from WebinarIgnition shortcodes, where the first block is read-only and could not
		// be anchored. Every other kind still requires a verbatim anchor.
		$is_top = ( 'insert_top' === $kind );
		if ( '' === $text || ( '' === $anchor && ! $is_top ) ) {
			return array( 'ok' => false, 'error' => 'anchor_or_text_empty' );
		}
		$blocks = parse_blocks( (string) $content );
		// Prüfer-Fixrunde (MITTEL-5 / NIEDRIG-8, 2026-09-05): einmal vorab blockweise zaehlen,
		// damit Erfolg und Fehler ehrlich berichten koennen (matches / anchor_readonly).
		// #Anfang (2026-09-14): insert_top traegt KEINEN Anker — der Scan mit leerem Needle
		// wuerde in PHP 8 einen ValueError werfen (substr_count mit ''). Nur die verankerten
		// Arten zaehlen; insert_top meldet matches 0 (es ist genau ein neuer Block oben).
		$scan = ( '' !== $anchor ) ? wi_gb_draft_scan( $blocks, $anchor ) : array( 'matches' => 0, 'readonly' => false );
		$err  = '';
		$done = false;
		if ( $is_top ) {
			// Neuer Absatz VOR den ersten Block — der (ggf. schreibgeschuetzte) erste Block bleibt
			// unveraendert, es wird nur ein neuer Block davor gesetzt.
			$done = wi_gb_draft_insert_top( $blocks, $text, $err );
			if ( $done ) {
				return array( 'ok' => true, 'content' => serialize_blocks( $blocks ), 'mode' => 'block_insert_top', 'matches' => 0 );
			}
		} elseif ( 'insert_after' === $kind ) {
			// Zuerst exakt (der ganze sichtbare Blocktext, z. B. die ganze Headline), dann —
			// nur wenn kein exakter Treffer — der erste Block, der den Anker enthaelt.
			$done = wi_gb_draft_insert_after( $blocks, $anchor, $text, true, $err );
			if ( ! $done ) {
				$done = wi_gb_draft_insert_after( $blocks, $anchor, $text, false, $err );
			}
			if ( $done ) {
				return array( 'ok' => true, 'content' => serialize_blocks( $blocks ), 'mode' => 'block_insert', 'matches' => $scan['matches'] );
			}
		} else {
			$done = wi_gb_draft_replace_text( $blocks, $anchor, $text, true, $err );
			if ( ! $done ) {
				$done = wi_gb_draft_replace_text( $blocks, $anchor, $text, false, $err );
			}
			if ( $done ) {
				return array( 'ok' => true, 'content' => serialize_blocks( $blocks ), 'mode' => 'block_replace', 'matches' => $scan['matches'] );
			}
		}
		// Prüfer-Fixrunde (NIEDRIG-8, 2026-09-05): NUR in schreibgeschuetzten Bloechen gefunden
		// (Shortcode/HTML/Embed)? Der Text steht da, aber er kann nicht automatisch geaendert
		// werden — eigener Fehlercode statt der irrefuehrenden "nicht gefunden"-Meldung.
		return array(
			'ok'    => false,
			'error' => ( '' !== $err ) ? $err : ( ! empty( $scan['readonly'] ) ? 'anchor_readonly' : 'anchor_not_found' ),
		);
	}
}
