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

if ( ! function_exists( 'wi_gb_page_id' ) ) {
	/**
	 * Resolve a campaign surface page id: "registration" or "thankyou".
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     registration|thankyou.
	 * @return int Page id, or 0.
	 */
	function wi_gb_page_id( $campaign_id, $surface ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		if ( 'thankyou' === $surface ) {
			if ( ! class_exists( 'WebinarignitionManager' ) ) {
				return 0;
			}
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( ! is_object( $data ) ) {
				return 0;
			}
			if ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
				return (int) wi_resolve_campaign_thankyou_page_id( $data );
			}
			return 0;
		}
		if ( function_exists( 'wi_campaign_linked_registration_page_id' ) ) {
			$pid = (int) wi_campaign_linked_registration_page_id( $campaign_id );
			if ( $pid > 0 ) {
				return $pid;
			}
		}
		if ( function_exists( 'wi_get_campaign_registration_page_id' ) ) {
			return (int) wi_get_campaign_registration_page_id( $campaign_id );
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_gb_flatten_blocks' ) ) {
	/**
	 * Flatten Gutenberg block markup into a flat, path-addressed list.
	 *
	 * @param string $content Page post_content (block markup).
	 * @return array<int,array{path:string,name:string,text?:string,image?:array,read_only?:bool}>
	 */
	function wi_gb_flatten_blocks( $content ) {
		if ( ! function_exists( 'parse_blocks' ) ) {
			return array();
		}
		$blocks = parse_blocks( (string) $content );
		$out    = array();
		wi_gb_flatten_recursive( $blocks, '', $out );
		return $out;
	}
}

if ( ! function_exists( 'wi_gb_flatten_recursive' ) ) {
	/**
	 * @param array  $blocks Blocks.
	 * @param string $path   Dot-path of the parent.
	 * @param array  $out    Accumulator (by ref).
	 * @return void
	 */
	function wi_gb_flatten_recursive( $blocks, $path, &$out ) {
		foreach ( $blocks as $i => $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$p    = ( '' === $path ) ? (string) $i : $path . '.' . $i;
			$name = isset( $b['blockName'] ) && $b['blockName'] ? (string) $b['blockName'] : '';
			if ( '' === $name ) {
				// Free text/whitespace between blocks — not a real block; keep walking.
				if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
					wi_gb_flatten_recursive( $b['innerBlocks'], $p, $out );
				}
				continue;
			}
			$inner_html = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			$attrs      = isset( $b['attrs'] ) && is_array( $b['attrs'] ) ? $b['attrs'] : array();
			$entry      = array(
				'path' => $p,
				'name' => $name,
			);
			$meaningful = false;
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
			} elseif ( in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed' ), true ) ) {
				// WebinarIgnition dynamic blocks (core/shortcode) and raw HTML/embeds: read-only.
				$entry['read_only'] = true;
				$text               = trim( wp_strip_all_tags( $inner_html ) );
				$entry['text']      = '' !== $text ? $text : $name;
				$meaningful         = true;
			} else {
				$text = trim( wp_strip_all_tags( $inner_html ) );
				if ( '' !== $text ) {
					$entry['text'] = $text;
					$meaningful    = true;
				}
			}
			// Only list blocks a host can actually edit (text, image, read-only markers). Layout
			// containers (group/columns/column/buttons/list) carry no content of their own and would
			// only pad the list — they still stay in the tree so inner paths stay correct.
			if ( $meaningful ) {
				$out[] = $entry;
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				wi_gb_flatten_recursive( $b['innerBlocks'], $p, $out );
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

if ( ! function_exists( 'wi_gb_apply_changes' ) ) {
	/**
	 * @param array $block   Block (by ref).
	 * @param array $changes Changes.
	 * @return array{found:bool,changed:bool,error:string}
	 */
	function wi_gb_apply_changes( &$block, $changes ) {
		$name    = isset( $block['blockName'] ) ? (string) $block['blockName'] : '';
		$changed = false;

		$has_text = array_key_exists( 'text', $changes ) && '' !== trim( (string) $changes['text'] );
		if ( $has_text ) {
			$text = wp_kses_post( (string) $changes['text'] );
			$text = trim( $text );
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
		// Genau EINE innere Huelle, deren sichtbarer Text dem GESAMTEN sichtbaren Text entspricht
		// (Formatierungs-Wrapper ohne eigenen Text) -> Huelle behalten: <p class=…><strong>neu</strong></p>.
		if ( '' !== $full_vis && preg_match( '#^<([a-zA-Z][a-zA-Z0-9]*)([^>]*)>([\s\S]*)</\1>$#', trim( $body ), $wm ) ) {
			$inner_vis = trim( wi_gb_visible_text( (string) $wm[3] ) );
			if ( $inner_vis === $full_vis && '' !== trim( (string) $wm[1] ) ) {
				return $open . '<' . $wm[1] . $wm[2] . '>' . $text . '</' . $wm[1] . '>' . $close;
			}
		}
		// Fallback: aeusseres Tag MIT Attributen behalten, inneres Markup verwerfen.
		return $open . $text . $close;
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
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $html ) ) );
		return $text;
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
		$text = (string) preg_replace( "/\r\n|\r|\n/", '<br>', (string) $text );
		$html   = '<p>' . $text . '</p>';
		$parsed = function_exists( 'parse_blocks' ) ? parse_blocks( '<!-- wp:paragraph -->' . $html . '<!-- /wp:paragraph -->' ) : array();
		if ( is_array( $parsed ) && isset( $parsed[0] ) && is_array( $parsed[0] ) && ! empty( $parsed[0]['blockName'] ) ) {
			return $parsed[0];
		}
		return null;
	}
}

if ( ! function_exists( 'wi_gb_draft_insert_after' ) ) {
	/**
	 * Finde den Block, dessen sichtbarer Text den Anker traegt, und fuege direkt DANACH einen
	 * neuen Absatz-Block ein (als Geschwister im selben Container). Rekursion ueber innere
	 * Bloecke, damit auch verschachtelte Layouts (group/columns) korrekt bleiben.
	 *
	 * @param array  $blocks     Bloecke (by ref).
	 * @param string $anchor     Normalisierter Ankertext.
	 * @param string $text       Neuer Absatztext.
	 * @param bool   $exact_only Nur GLEICHER sichtbarer Text (nicht "enthaelt").
	 * @param string $err        Fehlergrund (by ref).
	 * @return bool
	 */
	function wi_gb_draft_insert_after( &$blocks, $anchor, $text, $exact_only, &$err ) {
		foreach ( $blocks as $i => &$b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			if ( '' !== $name && ! in_array( $name, array( 'core/shortcode', 'core/html', 'core/embed' ), true ) ) {
				$inner = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
				$vis   = '' !== $inner ? wi_gb_visible_text( $inner ) : '';
				if ( '' !== $vis ) {
					$matched = $exact_only ? ( $vis === $anchor ) : ( false !== strpos( $vis, $anchor ) );
					if ( $matched ) {
						$nb = wi_gb_new_paragraph_block( $text );
						if ( ! is_array( $nb ) ) {
							$err = 'new_block_failed';
							return false;
						}
						// Geschwister direkt NACH dem gefundenen Block einfuegen und sofort
						// zurueck — nie waehrend der laufenden Iteration weitersuchen.
						array_splice( $blocks, $i + 1, 0, array( $nb ) );
						return true;
					}
				}
			}
			if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
				if ( wi_gb_draft_insert_after( $b['innerBlocks'], $anchor, $text, $exact_only, $err ) ) {
					return true;
				}
			}
		}
		return false;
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
					if ( wi_gb_apply_text( $b, $name, $text ) ) {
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
	 * @return array{matches:int,readonly:bool}
	 */
	function wi_gb_draft_scan( $blocks, $anchor ) {
		$matches  = 0;
		$readonly = false;
		foreach ( $blocks as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$name  = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
			$inner = isset( $b['innerHTML'] ) ? (string) $b['innerHTML'] : '';
			$vis   = '' !== $inner ? wi_gb_visible_text( $inner ) : '';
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
				$sub          = wi_gb_draft_scan( $b['innerBlocks'], $anchor );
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
