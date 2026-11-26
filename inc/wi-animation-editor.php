<?php
/**
 * Registration animation editor — one animation state per campaign, editable in wp-admin.
 *
 * The animation itself stays what it always was: a Gutenberg block group on the
 * registration page (`inc/wi-reg-hero.php`). This file adds the ONE stored state the
 * backend, the Mini-Agent and every MCP agent read and write — `lp_animation_json` on the
 * campaign — plus the admin panel (three tabs, fields left, the same slide right) and a
 * surgical page writer that replaces ONLY the known slots and leaves every other block
 * inside the animation untouched.
 *
 * Decisions (Tobias 2026-11-26, plans/SITZUNG-html-animation-backend-editor-2026-11-26.md):
 * - one animation per campaign (a shortcode carries one information);
 * - the host photo is the campaign photo (`lp_host_image` / Gravatar), never a second image;
 * - the page stays the display, the field is the AI's state; a hand-edited page is reported,
 *   never silently overwritten;
 * - no style fields at all: colours and type come from the page's FSE roles
 *   (`inc/lp/css/wi-reg-hero.css`).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_animation_default_state' ) ) {
	/**
	 * The empty state, in the stored shape.
	 *
	 * @return array
	 */
	function wi_animation_default_state() {
		return array(
			'version' => 1,
			'slides'  => array(
				'benefit' => array(
					'kicker'   => '',
					'headline' => '',
					'sub'      => '',
					'benefits' => array( '', '', '' ),
				),
				'host'    => array(
					'kicker' => '',
					'name'   => '',
					'role'   => '',
					'line'   => '',
					'stats'  => array(
						array( 'num' => '', 'label' => '' ),
						array( 'num' => '', 'label' => '' ),
					),
				),
				'action'  => array(
					'headline' => '',
					'sub'      => '',
					'recap'    => array( '', '', '', '' ),
					'label'    => '',
				),
			),
			'source'  => array(
				'page_id'     => 0,
				'imported_at' => '',
				'hash'        => '',
			),
		);
	}
}

if ( ! function_exists( 'wi_animation_text' ) ) {
	/**
	 * One slot value as plain text.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	function wi_animation_text( $value ) {
		if ( is_array( $value ) || is_object( $value ) ) {
			return '';
		}
		$text = wp_strip_all_tags( (string) $value );
		$text = str_replace( array( "\r", "\n", "\t" ), ' ', $text );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $text ) > 500 ) {
			$text = mb_substr( $text, 0, 500 );
		}
		return $text;
	}
}

if ( ! function_exists( 'wi_animation_normalize_state' ) ) {
	/**
	 * Normalize any incoming shape (array, object or JSON string) into the stored state.
	 *
	 * Unknown keys are dropped, lists are cut to their slot count and padded with empty
	 * strings so the editor always has the same number of inputs.
	 *
	 * @param mixed $raw Raw state.
	 * @return array
	 */
	function wi_animation_normalize_state( $raw ) {
		if ( is_string( $raw ) ) {
			$decoded = json_decode( (string) $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : array();
		}
		if ( is_object( $raw ) ) {
			$raw = (array) $raw;
		}
		$raw  = is_array( $raw ) ? $raw : array();
		$out  = wi_animation_default_state();
		$in   = isset( $raw['slides'] ) && is_array( $raw['slides'] ) ? $raw['slides'] : array();

		$benefit = isset( $in['benefit'] ) && is_array( $in['benefit'] ) ? $in['benefit'] : array();
		$out['slides']['benefit']['kicker']   = wi_animation_text( isset( $benefit['kicker'] ) ? $benefit['kicker'] : '' );
		$out['slides']['benefit']['headline'] = wi_animation_text( isset( $benefit['headline'] ) ? $benefit['headline'] : '' );
		$out['slides']['benefit']['sub']      = wi_animation_text( isset( $benefit['sub'] ) ? $benefit['sub'] : '' );
		$benefits = isset( $benefit['benefits'] ) && is_array( $benefit['benefits'] ) ? array_values( $benefit['benefits'] ) : array();
		for ( $i = 0; $i < 3; $i++ ) {
			$out['slides']['benefit']['benefits'][ $i ] = wi_animation_text( isset( $benefits[ $i ] ) ? $benefits[ $i ] : '' );
		}

		$host = isset( $in['host'] ) && is_array( $in['host'] ) ? $in['host'] : array();
		$out['slides']['host']['kicker'] = wi_animation_text( isset( $host['kicker'] ) ? $host['kicker'] : '' );
		$out['slides']['host']['name']   = wi_animation_text( isset( $host['name'] ) ? $host['name'] : '' );
		$out['slides']['host']['role']   = wi_animation_text( isset( $host['role'] ) ? $host['role'] : '' );
		$out['slides']['host']['line']   = wi_animation_text( isset( $host['line'] ) ? $host['line'] : '' );
		$stats = isset( $host['stats'] ) && is_array( $host['stats'] ) ? array_values( $host['stats'] ) : array();
		for ( $i = 0; $i < 2; $i++ ) {
			$one = isset( $stats[ $i ] ) && is_array( $stats[ $i ] ) ? $stats[ $i ] : array();
			$out['slides']['host']['stats'][ $i ] = array(
				'num'   => wi_animation_text( isset( $one['num'] ) ? $one['num'] : '' ),
				'label' => wi_animation_text( isset( $one['label'] ) ? $one['label'] : '' ),
			);
		}

		$action = isset( $in['action'] ) && is_array( $in['action'] ) ? $in['action'] : array();
		$out['slides']['action']['headline'] = wi_animation_text( isset( $action['headline'] ) ? $action['headline'] : '' );
		$out['slides']['action']['sub']      = wi_animation_text( isset( $action['sub'] ) ? $action['sub'] : '' );
		$recap = isset( $action['recap'] ) && is_array( $action['recap'] ) ? array_values( $action['recap'] ) : array();
		for ( $i = 0; $i < 4; $i++ ) {
			$out['slides']['action']['recap'][ $i ] = wi_animation_text( isset( $recap[ $i ] ) ? $recap[ $i ] : '' );
		}
		$out['slides']['action']['label'] = wi_animation_text( isset( $action['label'] ) ? $action['label'] : '' );

		$source = isset( $raw['source'] ) && is_array( $raw['source'] ) ? $raw['source'] : array();
		$out['source']['page_id']     = isset( $source['page_id'] ) ? absint( $source['page_id'] ) : 0;
		$out['source']['imported_at'] = isset( $source['imported_at'] ) ? sanitize_text_field( (string) $source['imported_at'] ) : '';
		$out['source']['hash']        = isset( $source['hash'] ) ? sanitize_text_field( (string) $source['hash'] ) : '';
		return $out;
	}
}

if ( ! function_exists( 'wi_animation_get_stored' ) ) {
	/**
	 * The stored state of one campaign, or null when it never saved one.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array|null
	 */
	function wi_animation_get_stored( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return null;
		}
		$data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $data ) || ! isset( $data->lp_animation_json ) ) {
			return null;
		}
		$raw = $data->lp_animation_json;
		if ( is_string( $raw ) && '' === trim( $raw ) ) {
			return null;
		}
		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				return null;
			}
		}
		return wi_animation_normalize_state( $raw );
	}
}

if ( ! function_exists( 'wi_animation_slide_ranges' ) ) {
	/**
	 * Byte ranges of the three slide groups inside one animation span.
	 *
	 * @param string $span Animation block markup.
	 * @return array<int,array{0:int,1:int}> Ranges in slide order.
	 */
	function wi_animation_slide_ranges( $span ) {
		$ranges = array();
		if ( '' === (string) $span || ! function_exists( 'wi_reg_hero_group_span' ) ) {
			return $ranges;
		}
		$span = (string) $span;
		$open = '<!-- wp:group';
		$pos  = 0;
		while ( false !== ( $at = strpos( $span, $open, $pos ) ) ) {
			$comment_end = strpos( $span, '-->', $at );
			if ( false === $comment_end ) {
				break;
			}
			$json  = trim( substr( $span, $at + strlen( $open ), $comment_end - $at - strlen( $open ) ) );
			$attrs = ( '' !== $json ) ? json_decode( $json, true ) : array();
			$cls   = ( is_array( $attrs ) && isset( $attrs['className'] ) && is_string( $attrs['className'] ) ) ? $attrs['className'] : '';
			if ( false !== strpos( ' ' . $cls . ' ', ' wi-reg-hero__slide ' ) ) {
				$range = wi_reg_hero_group_span( $span, $at );
				if ( is_array( $range ) && isset( $range[0], $range[1] ) ) {
					$ranges[] = array( (int) $range[0], (int) $range[1] );
					$pos      = (int) $range[1];
					continue;
				}
			}
			$pos = $comment_end + 3;
		}
		return $ranges;
	}
}

if ( ! function_exists( 'wi_animation_segment_kinds' ) ) {
	/**
	 * Which slide is which, decided by its content and NOT by its position.
	 *
	 * Real pages carry two slides (AI builds often drop the benefit slide) or three; the
	 * host card and the button are unmistakable markers, everything else is the benefit.
	 *
	 * @param string[] $segments Slide markup, in page order.
	 * @return array<string,int> kind => segment index.
	 */
	function wi_animation_segment_kinds( $segments ) {
		$map = array();
		foreach ( (array) $segments as $i => $segment ) {
			$segment = (string) $segment;
			if ( false !== strpos( $segment, 'wi-rh-host' ) ) {
				$map['host'] = (int) $i;
			} elseif ( false !== strpos( $segment, 'wi-rh-cta-row' ) || false !== strpos( $segment, 'wp-block-button' ) ) {
				$map['action'] = (int) $i;
			} else {
				$map['benefit'] = (int) $i;
			}
		}
		return $map;
	}
}

if ( ! function_exists( 'wi_animation_text_by_class' ) ) {
	/**
	 * Read the text of the first element carrying one class token.
	 *
	 * @param string $segment Markup.
	 * @param string $class   Class token.
	 * @param string $tag     Tag name (p, h2, a, span).
	 * @return string
	 */
	function wi_animation_text_by_class( $segment, $class, $tag = 'p' ) {
		$pattern = '/<' . preg_quote( $tag, '/' ) . '\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>(.*?)<\/' . preg_quote( $tag, '/' ) . '>/is';
		if ( preg_match( $pattern, (string) $segment, $m ) ) {
			$text = html_entity_decode( wp_strip_all_tags( (string) $m[1] ), ENT_QUOTES, 'UTF-8' );
			return wi_animation_text( $text );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_animation_items_by_class' ) ) {
	/**
	 * Read the list items of the first <ul> carrying one class token.
	 *
	 * @param string $segment Markup.
	 * @param string $class   Class token.
	 * @return string[]
	 */
	function wi_animation_items_by_class( $segment, $class ) {
		$pattern = '/<ul\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>(.*?)<\/ul>/is';
		if ( ! preg_match( $pattern, (string) $segment, $m ) ) {
			return array();
		}
		$items = array();
		if ( preg_match_all( '/<li\b[^>]*>(.*?)<\/li>/is', (string) $m[1], $all ) ) {
			foreach ( $all[1] as $raw ) {
				$items[] = wi_animation_text( html_entity_decode( wp_strip_all_tags( (string) $raw ), ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return $items;
	}
}

if ( ! function_exists( 'wi_animation_photo_by_class' ) ) {
	/**
	 * Read the img src inside the host avatar.
	 *
	 * @param string $segment Host slide markup.
	 * @return string
	 */
	function wi_animation_photo_by_class( $segment ) {
		$pattern = '/\bclass="[^"]*\bwi-rh-host__photo\b[^"]*"[^>]*>.*?<img\b[^>]*\bsrc="([^"]*)"/is';
		if ( preg_match( $pattern, (string) $segment, $m ) ) {
			return (string) $m[1];
		}
		return '';
	}
}

if ( ! function_exists( 'wi_animation_state_from_markup' ) ) {
	/**
	 * Read the three slides of an existing animation back into the stored field shape.
	 *
	 * @param string $markup Animation block markup.
	 * @return array
	 */
	function wi_animation_state_from_markup( $markup ) {
		$state  = wi_animation_default_state();
		$markup = (string) $markup;
		if ( '' === trim( $markup ) ) {
			return $state;
		}
		$ranges = wi_animation_slide_ranges( $markup );
		if ( empty( $ranges ) ) {
			return $state;
		}
		$segments = array();
		foreach ( $ranges as $i => $range ) {
			$segments[ $i ] = substr( $markup, $range[0], $range[1] - $range[0] );
		}
		$kinds = wi_animation_segment_kinds( $segments );

		if ( isset( $kinds['benefit'] ) ) {
			$s = $segments[ $kinds['benefit'] ];
			$state['slides']['benefit']['kicker']   = wi_animation_text_by_class( $s, 'wi-rh-eyebrow' );
			$state['slides']['benefit']['headline'] = wi_animation_text_by_class( $s, 'wi-rh-h', 'h2' );
			$state['slides']['benefit']['sub']      = wi_animation_text_by_class( $s, 'wi-rh-sub' );
			$benefits = wi_animation_items_by_class( $s, 'wi-rh-benefits' );
			for ( $i = 0; $i < 3; $i++ ) {
				$state['slides']['benefit']['benefits'][ $i ] = isset( $benefits[ $i ] ) ? $benefits[ $i ] : '';
			}
		}
		if ( isset( $kinds['host'] ) ) {
			$s = $segments[ $kinds['host'] ];
			$state['slides']['host']['kicker'] = wi_animation_text_by_class( $s, 'wi-rh-eyebrow' );
			$state['slides']['host']['name']   = wi_animation_text_by_class( $s, 'wi-rh-host__name' );
			$state['slides']['host']['role']   = wi_animation_text_by_class( $s, 'wi-rh-host__role' );
			$state['slides']['host']['line']   = wi_animation_text_by_class( $s, 'wi-rh-host__line' );
			$nums   = array();
			$labels = array();
			if ( preg_match_all( '/<p\b[^>]*\bclass="[^"]*\bwi-rh-stat__num\b[^"]*"[^>]*>(.*?)<\/p>/is', $s, $m ) ) {
				foreach ( $m[1] as $raw ) {
					$nums[] = wi_animation_text( html_entity_decode( wp_strip_all_tags( (string) $raw ), ENT_QUOTES, 'UTF-8' ) );
				}
			}
			if ( preg_match_all( '/<p\b[^>]*\bclass="[^"]*\bwi-rh-stat__label\b[^"]*"[^>]*>(.*?)<\/p>/is', $s, $m ) ) {
				foreach ( $m[1] as $raw ) {
					$labels[] = wi_animation_text( html_entity_decode( wp_strip_all_tags( (string) $raw ), ENT_QUOTES, 'UTF-8' ) );
				}
			}
			for ( $i = 0; $i < 2; $i++ ) {
				$state['slides']['host']['stats'][ $i ] = array(
					'num'   => isset( $nums[ $i ] ) ? $nums[ $i ] : '',
					'label' => isset( $labels[ $i ] ) ? $labels[ $i ] : '',
				);
			}
		}
		if ( isset( $kinds['action'] ) ) {
			$s = $segments[ $kinds['action'] ];
			$state['slides']['action']['headline'] = wi_animation_text_by_class( $s, 'wi-rh-h', 'h2' );
			$state['slides']['action']['sub']      = wi_animation_text_by_class( $s, 'wi-rh-sub' );
			$recap = wi_animation_items_by_class( $s, 'wi-rh-recap' );
			for ( $i = 0; $i < 4; $i++ ) {
				$state['slides']['action']['recap'][ $i ] = isset( $recap[ $i ] ) ? $recap[ $i ] : '';
			}
			$state['slides']['action']['label'] = wi_animation_text_by_class( $s, 'wp-block-button__link', 'a' );
		}
		return $state;
	}
}

if ( ! function_exists( 'wi_animation_primary_page' ) ) {
	/**
	 * The page whose animation is read first, and every page that shows this campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{0:int,1:int[]} Primary page id (0 = none) and all target page ids.
	 */
	function wi_animation_primary_page( $campaign_id ) {
		$pages = function_exists( 'wi_reg_hero_animation_target_pages' ) ? wi_reg_hero_animation_target_pages( $campaign_id ) : array();
		$pages = array_values( array_filter( array_map( 'absint', (array) $pages ) ) );
		$primary = 0;
		if ( ! empty( $pages ) ) {
			$primary = (int) $pages[0];
			if ( function_exists( 'wi_reg_hero_animation_span' ) ) {
				foreach ( $pages as $pid ) {
					$content = (string) get_post_field( 'post_content', $pid );
					if ( false !== wi_reg_hero_animation_span( $content, (int) $campaign_id, true ) ) {
						$primary = (int) $pid;
						break;
					}
				}
			}
		}
		if ( $primary < 1 && function_exists( 'wi_surface_post_id' ) ) {
			$primary = (int) wi_surface_post_id( $campaign_id, 'registration' );
		}
		return array( $primary, $pages );
	}
}

if ( ! function_exists( 'wi_animation_page_state' ) ) {
	/**
	 * The state the PAGE currently shows, read without writing anything.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{page_id:int,found:bool,state:array,hash:string}
	 */
	function wi_animation_page_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'page_id' => 0,
			'found'   => false,
			'state'   => wi_animation_default_state(),
			'hash'    => '',
		);
		list( $page_id ) = wi_animation_primary_page( $campaign_id );
		$out['page_id']   = (int) $page_id;
		if ( $page_id < 1 || ! function_exists( 'wi_reg_hero_animation_span' ) ) {
			return $out;
		}
		$content = (string) get_post_field( 'post_content', $page_id );
		$span    = wi_reg_hero_animation_span( $content, $campaign_id, true );
		if ( false === $span || ! is_array( $span ) ) {
			return $out;
		}
		$markup         = substr( $content, (int) $span[0], (int) $span[1] - (int) $span[0] );
		$out['found']   = true;
		$out['state']   = wi_animation_state_from_markup( $markup );
		$out['hash']    = function_exists( 'wi_reg_hero_content_animation_hash' ) ? (string) wi_reg_hero_content_animation_hash( $content, $campaign_id ) : md5( $markup );
		return $out;
	}
}

if ( ! function_exists( 'wi_animation_read' ) ) {
	/**
	 * Everything the panel and the tools need: stored state, page state and whether they match.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array
	 */
	function wi_animation_read( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$stored      = wi_animation_get_stored( $campaign_id );
		$page        = wi_animation_page_state( $campaign_id );
		$match       = false;
		if ( null !== $stored ) {
			$match = ( '' !== $page['hash'] && isset( $stored['source']['hash'] ) && $stored['source']['hash'] === $page['hash'] );
		}
		$effective = ( null !== $stored ) ? $stored : $page['state'];
		return array(
			'id'         => $campaign_id,
			'stored'     => $stored,
			'page'       => $page['state'],
			'page_found' => (bool) $page['found'],
			'page_id'    => (int) $page['page_id'],
			'page_hash'  => (string) $page['hash'],
			'match'      => (bool) $match,
			'slides'     => isset( $effective['slides'] ) ? $effective['slides'] : wi_animation_default_state()['slides'],
			'source'     => isset( $effective['source'] ) ? $effective['source'] : array(),
			'has_stored' => ( null !== $stored ),
		);
	}
}

if ( ! function_exists( 'wi_animation_merge_patch' ) ) {
	/**
	 * Merge a partial patch into a full state. Only provided keys change.
	 *
	 * @param array $state Full state.
	 * @param array $patch Partial state (same shape).
	 * @return array
	 */
	function wi_animation_merge_patch( $state, $patch ) {
		$state = wi_animation_normalize_state( $state );
		if ( ! is_array( $patch ) ) {
			return $state;
		}
		$merge = static function ( $base, $next ) use ( &$merge ) {
			foreach ( $next as $key => $value ) {
				if ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && ! array_key_exists( 0, $value ) ) {
					$base[ $key ] = $merge( $base[ $key ], $value );
				} elseif ( is_array( $value ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) && array_key_exists( 0, $value ) ) {
					$base[ $key ] = $value;
				} elseif ( ! is_array( $value ) ) {
					$base[ $key ] = $value;
				}
			}
			return $base;
		};
		if ( isset( $patch['slides'] ) && is_array( $patch['slides'] ) ) {
			$state['slides'] = $merge( $state['slides'], $patch['slides'] );
		}
		return wi_animation_normalize_state( $state );
	}
}

if ( ! function_exists( 'wi_animation_args' ) ) {
	/**
	 * Map the stored state onto the arguments of the page builder.
	 *
	 * @param array $state  Full state.
	 * @param int   $campaign_id Campaign id (stamps the marker).
	 * @return array
	 */
	function wi_animation_args( $state, $campaign_id = 0 ) {
		$state = wi_animation_normalize_state( $state );
		$b     = $state['slides']['benefit'];
		$h     = $state['slides']['host'];
		$a     = $state['slides']['action'];
		$args  = array(
			'eyebrow'      => $b['kicker'],
			'headline'     => $b['headline'],
			'subheadline'  => $b['sub'],
			'benefits'     => array_values( array_filter( $b['benefits'], 'strlen' ) ),
			'host_label'   => $h['kicker'],
			'host_name'    => $h['name'],
			'host_role'    => $h['role'],
			'host_line'    => $h['line'],
			'stats'        => array_values( array_filter( $h['stats'], static function ( $s ) {
				return '' !== trim( (string) $s['num'] ) && '' !== trim( (string) $s['label'] );
			} ) ),
			'cta_headline' => $a['headline'],
			'cta_sub'      => $a['sub'],
			'recap'        => array_values( array_filter( $a['recap'], 'strlen' ) ),
			'cta_label'    => $a['label'],
		);
		if ( $campaign_id > 0 ) {
			$args['campaign_id'] = absint( $campaign_id );
		}
		return $args;
	}
}

if ( ! function_exists( 'wi_animation_replace_text' ) ) {
	/**
	 * Replace the inner text of the first element with one class token.
	 *
	 * @param string $segment Markup.
	 * @param string $class   Class token.
	 * @param string $text    New text.
	 * @param string $tag     Tag name.
	 * @return array{0:string,1:bool} Markup and whether a slot was found.
	 */
	function wi_animation_replace_text( $segment, $class, $text, $tag = 'p' ) {
		$pattern = '/(<' . preg_quote( $tag, '/' ) . '\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>)(.*?)(<\/' . preg_quote( $tag, '/' ) . '>)/is';
		$found   = false;
		// A cleared slot leaves no empty line behind: the element and its block comments go.
		// The button is the one exception — the page always keeps an action, and an empty anchor
		// is an INVISIBLE button for the participant. So a cleared label keeps the page's text;
		// wi_animation_save() then takes that text over into the state (one truth).
		if ( '' === trim( (string) $text ) && 'a' === $tag ) {
			return array( (string) $segment, true );
		}
		if ( '' === trim( (string) $text ) && 'a' !== $tag ) {
			$remove = '/(?:<!--\s*wp:(?:paragraph|heading)\b[^>]*-->\s*)?<' . preg_quote( $tag, '/' ) . '\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>.*?<\/' . preg_quote( $tag, '/' ) . '>(?:\s*<!--\s*\/wp:(?:paragraph|heading)\s*-->)?/is';
			if ( preg_match( $remove, (string) $segment ) ) {
				$new = preg_replace( $remove, '', (string) $segment, 1 );
				return array( ( null === $new ) ? (string) $segment : $new, true );
			}
		}
		$done = preg_replace_callback(
			$pattern,
			static function ( $m ) use ( $text, &$found ) {
				if ( $found ) {
					return $m[0];
				}
				$found = true;
				return $m[1] . esc_html( $text ) . $m[3];
			},
			(string) $segment,
			1
		);
		return array( ( null === $done ) ? (string) $segment : $done, $found );
	}
}

if ( ! function_exists( 'wi_animation_replace_list' ) ) {
	/**
	 * Replace the items of the first <ul> with one class token, keeping the list shell.
	 *
	 * Empty values drop the item; an empty list drops the whole list block so no empty
	 * frame stays on the page.
	 *
	 * @param string   $segment Markup.
	 * @param string   $class   Class token.
	 * @param string[] $items   New item texts.
	 * @return array{0:string,1:bool}
	 */
	function wi_animation_replace_list( $segment, $class, $items ) {
		$pattern = '/(<!--\s*wp:list\b[^>]*-->\s*)?(<ul\b[^>]*\bclass="[^"]*\b' . preg_quote( $class, '/' ) . '\b[^"]*"[^>]*>)(.*?)(<\/ul>)(\s*<!--\s*\/wp:list\s*-->)?/is';
		if ( ! preg_match( $pattern, (string) $segment, $m, PREG_OFFSET_CAPTURE ) ) {
			return array( (string) $segment, false );
		}
		$items = array_values( array_filter( array_map( 'wi_animation_text', (array) $items ), 'strlen' ) );
		$inner = '';
		foreach ( $items as $item ) {
			$inner .= "<!-- wp:list-item -->\n<li>" . esc_html( $item ) . "</li>\n<!-- /wp:list-item -->\n";
		}
		if ( '' === $inner ) {
			// Remove the whole list (block comments included).
			$new = preg_replace( $pattern, '', (string) $segment, 1 );
			return array( ( null === $new ) ? (string) $segment : $new, true );
		}
		$full  = $m[0][0];
		$open  = $m[2][0];
		$close = $m[4][0];
		$block = $m[1][0] . $open . "\n" . $inner . $close . ( isset( $m[5] ) ? $m[5][0] : '' );
		$new   = substr_replace( (string) $segment, $block, (int) $m[0][1], strlen( $full ) );
		return array( $new, true );
	}
}

if ( ! function_exists( 'wi_animation_replace_stats' ) ) {
	/**
	 * Patch the two stat groups of the host slide; an empty pair drops its group.
	 *
	 * @param string $segment Host slide markup.
	 * @param array  $stats   Two {num,label} pairs.
	 * @return array{0:string,1:bool}
	 */
	function wi_animation_replace_stats( $segment, $stats ) {
		$segment = (string) $segment;
		$ranges  = array();
		$pos     = 0;
		$needle  = 'wi-rh-stat__num';
		while ( false !== ( $at = strpos( $segment, $needle, $pos ) ) ) {
			$pos = $at + strlen( $needle );
			// Walk back to the opening group comment of this stat card.
			$open = strrpos( substr( $segment, 0, $at ), '<!-- wp:group' );
			if ( false === $open ) {
				continue;
			}
			$range = wi_reg_hero_group_span( $segment, $open );
			if ( ! is_array( $range ) ) {
				continue;
			}
			$ranges[] = array( (int) $range[0], (int) $range[1] );
			$pos      = (int) $range[1];
		}
		if ( empty( $ranges ) ) {
			return array( $segment, false );
		}
		$found = true;
		// The page may carry FEWER stat cards than the state fills (a host removed one by hand).
		// Writing the first pair and silently dropping the second is not allowed: report the
		// second slot as missing, so the caller rebuilds or lists the page instead of claiming a
		// match it does not have (Prüfer 2026-11-26).
		$filled = 0;
		foreach ( (array) $stats as $pair ) {
			if ( is_array( $pair ) && '' !== trim( (string) $pair['num'] ) && '' !== trim( (string) $pair['label'] ) ) {
				$filled++;
			}
		}
		// Patch from the last range backwards, so offsets stay valid.
		for ( $i = count( $ranges ) - 1; $i >= 0; $i-- ) {
			$range = $ranges[ $i ];
			$card  = substr( $segment, $range[0], $range[1] - $range[0] );
			$pair  = isset( $stats[ $i ] ) && is_array( $stats[ $i ] ) ? $stats[ $i ] : array( 'num' => '', 'label' => '' );
			$num   = trim( (string) $pair['num'] );
			$label = trim( (string) $pair['label'] );
			if ( '' === $num || '' === $label ) {
				$segment = substr_replace( $segment, '', $range[0], $range[1] - $range[0] );
				continue;
			}
			$card = wi_animation_replace_text( $card, 'wi-rh-stat__num', $num )[0];
			$card = wi_animation_replace_text( $card, 'wi-rh-stat__label', $label )[0];
			$segment = substr_replace( $segment, $card, $range[0], $range[1] - $range[0] );
		}
		if ( $filled > count( $ranges ) ) {
			return array( $segment, false );
		}
		return array( $segment, $found );
	}
}

if ( ! function_exists( 'wi_animation_patch_markup' ) ) {
	/**
	 * Replace ONLY the known slots inside one animation span.
	 *
	 * Everything else in the animation (a paragraph the host added by hand, an extra image,
	 * a block the plugin does not know) stays byte for byte. Missing slots are reported to
	 * the caller, which then rebuilds the animation instead of writing a half slide.
	 *
	 * @param string $markup Animation block markup.
	 * @param array  $state  Full state.
	 * @return array{markup:string,missing:int}
	 */
	function wi_animation_patch_markup( $markup, $state ) {
		$markup = (string) $markup;
		$state  = wi_animation_normalize_state( $state );
		$ranges = wi_animation_slide_ranges( $markup );
		if ( empty( $ranges ) ) {
			return array( 'markup' => $markup, 'missing' => 1 );
		}
		$segments = array();
		foreach ( $ranges as $i => $range ) {
			$segments[ $i ] = substr( $markup, $range[0], $range[1] - $range[0] );
		}
		$kinds   = wi_animation_segment_kinds( $segments );
		$missing = 0;

		/* Slide 1, benefits (may be missing on an AI-built page). */
		$b   = $state['slides']['benefit'];
		$has = ( '' !== $b['kicker'] || '' !== $b['headline'] || '' !== $b['sub'] || ! empty( array_filter( $b['benefits'], 'strlen' ) ) );
		if ( isset( $kinds['benefit'] ) ) {
			$ix = $kinds['benefit'];
			foreach ( array(
				'kicker'   => array( 'wi-rh-eyebrow', 'p' ),
				'headline' => array( 'wi-rh-h', 'h2' ),
				'sub'      => array( 'wi-rh-sub', 'p' ),
			) as $key => $slot ) {
				list( $segments[ $ix ], $found ) = wi_animation_replace_text( $segments[ $ix ], $slot[0], $b[ $key ], $slot[1] );
				if ( ! $found && '' !== $b[ $key ] ) {
					$missing++;
				}
			}
			list( $segments[ $ix ], $found ) = wi_animation_replace_list( $segments[ $ix ], 'wi-rh-benefits', $b['benefits'] );
			if ( ! $found && ! empty( array_filter( $b['benefits'], 'strlen' ) ) ) {
				$missing++;
			}
		} elseif ( $has ) {
			$missing++;
		}

		/* Slide 2, host. */
		$h   = $state['slides']['host'];
		$has = ( '' !== $h['kicker'] || '' !== $h['name'] || '' !== $h['role'] || '' !== $h['line'] );
		foreach ( $h['stats'] as $pair ) {
			if ( '' !== $pair['num'] && '' !== $pair['label'] ) {
				$has = true;
			}
		}
		if ( isset( $kinds['host'] ) ) {
			$ix = $kinds['host'];
			foreach ( array(
				'kicker' => array( 'wi-rh-eyebrow', 'p' ),
				'name'   => array( 'wi-rh-host__name', 'p' ),
				'role'   => array( 'wi-rh-host__role', 'p' ),
				'line'   => array( 'wi-rh-host__line', 'p' ),
			) as $key => $slot ) {
				list( $segments[ $ix ], $found ) = wi_animation_replace_text( $segments[ $ix ], $slot[0], $h[ $key ], $slot[1] );
				if ( ! $found && '' !== $h[ $key ] ) {
					$missing++;
				}
			}
			list( $segments[ $ix ], $found ) = wi_animation_replace_stats( $segments[ $ix ], $h['stats'] );
			if ( ! $found ) {
				foreach ( $h['stats'] as $pair ) {
					if ( '' !== $pair['num'] && '' !== $pair['label'] ) {
						$missing++;
						break;
					}
				}
			}
		} elseif ( $has ) {
			$missing++;
		}

		/* Slide 3, action. */
		$a   = $state['slides']['action'];
		$has = ( '' !== $a['headline'] || '' !== $a['sub'] || '' !== $a['label'] || ! empty( array_filter( $a['recap'], 'strlen' ) ) );
		if ( isset( $kinds['action'] ) ) {
			$ix = $kinds['action'];
			foreach ( array(
				'headline' => array( 'wi-rh-h', 'h2' ),
				'sub'      => array( 'wi-rh-sub', 'p' ),
				'label'    => array( 'wp-block-button__link', 'a' ),
			) as $key => $slot ) {
				list( $segments[ $ix ], $found ) = wi_animation_replace_text( $segments[ $ix ], $slot[0], $a[ $key ], $slot[1] );
				if ( ! $found && '' !== $a[ $key ] ) {
					$missing++;
				}
			}
			list( $segments[ $ix ], $found ) = wi_animation_replace_list( $segments[ $ix ], 'wi-rh-recap', $a['recap'] );
			if ( ! $found && ! empty( array_filter( $a['recap'], 'strlen' ) ) ) {
				$missing++;
			}
		} elseif ( $has ) {
			$missing++;
		}

		// Reassemble from the end so earlier offsets stay valid.
		for ( $i = count( $ranges ) - 1; $i >= 0; $i-- ) {
			if ( ! isset( $ranges[ $i ] ) ) {
				continue;
			}
			$markup = substr_replace( $markup, $segments[ $i ], $ranges[ $i ][0], $ranges[ $i ][1] - $ranges[ $i ][0] );
		}
		return array( 'markup' => $markup, 'missing' => $missing );
	}
}

if ( ! function_exists( 'wi_animation_swap_photo' ) ) {
	/**
	 * Point the host portrait on the page at the campaign photo (never a second image).
	 *
	 * @param string $markup Animation markup.
	 * @param string $photo  Photo URL ('' = leave as is).
	 * @return string
	 */
	function wi_animation_swap_photo( $markup, $photo ) {
		$photo = trim( (string) $photo );
		if ( '' === $photo ) {
			return (string) $markup;
		}
		$ranges = wi_animation_slide_ranges( $markup );
		if ( empty( $ranges ) ) {
			return (string) $markup;
		}
		$segments = array();
		foreach ( $ranges as $i => $range ) {
			$segments[ $i ] = substr( $markup, $range[0], $range[1] - $range[0] );
		}
		$kinds = wi_animation_segment_kinds( $segments );
		if ( ! isset( $kinds['host'] ) ) {
			return (string) $markup;
		}
		$ix      = $kinds['host'];
		$segment = $segments[ $ix ];
		$changed = false;
		$pattern = '/(\bclass="[^"]*\bwi-rh-host__photo\b[^"]*"[^>]*>.*?<img\b[^>]*\bsrc=")([^"]*)(")/is';
		$new     = preg_replace_callback(
			$pattern,
			static function ( $m ) use ( $photo, &$changed ) {
				$changed = true;
				return $m[1] . esc_url( $photo ) . $m[3];
			},
			$segment,
			1
		);
		if ( ! $changed || null === $new ) {
			return (string) $markup;
		}
		return substr_replace( $markup, $new, $ranges[ $ix ][0], $ranges[ $ix ][1] - $ranges[ $ix ][0] );
	}
}

if ( ! function_exists( 'wi_animation_patch_page' ) ) {
	/**
	 * Write one state onto one page.
	 *
	 * @param int   $page_id     Page id.
	 * @param int   $campaign_id Campaign id.
	 * @param array $state       Full state.
	 * @param array $args        {photo:string, keep_video:bool}
	 * @return array{ok:bool,changed:bool,skipped:string,reason:string}
	 */
	function wi_animation_patch_page( $page_id, $campaign_id, $state, $args = array() ) {
		$page_id     = absint( $page_id );
		$campaign_id = absint( $campaign_id );
		$args        = is_array( $args ) ? $args : array();
		$out         = array( 'ok' => true, 'changed' => false, 'skipped' => '', 'reason' => '', 'placed' => false );
		$page        = get_post( $page_id );
		if ( ! $page ) {
			$out['ok']      = false;
			$out['reason']  = 'page_missing';
			return $out;
		}
		if ( ! function_exists( 'wi_reg_hero_animation_span' ) ) {
			$out['ok']      = false;
			$out['reason']  = 'animation_unavailable';
			return $out;
		}
		$content = (string) $page->post_content;
		$span    = wi_reg_hero_animation_span( $content, $campaign_id, true );

		// A page that carries an animation we cannot claim (no marker, or several animations)
		// is LISTED, never overwritten (Tobias 2026-11-26, step 5).
		if ( false === $span ) {
			if ( function_exists( 'wi_reg_hero_content_has_animation' ) && wi_reg_hero_content_has_animation( $content ) ) {
				$out['skipped'] = 'foreign_animation';
				return $out;
			}
			$hero = wi_animation_args( $state, $campaign_id );
			$keep = ! empty( $args['keep_video'] );
			$res  = wi_reg_hero_apply_animation_to_page( $page_id, $hero, $campaign_id, true, true, $keep );
			$out['ok']      = ! empty( $res['ok'] );
			$out['changed'] = ! empty( $res['changed'] );
			$out['placed']  = ! empty( $res['placed'] );
			// A re-render the no-clobber guard refused ("host_edited") must reach the caller as a
			// skip, not vanish as "ok, nothing changed" (Prüfer 2026-11-26). Otherwise a page the
			// host edited by hand is neither written nor LISTED, which is half the contract.
			if ( ! empty( $res['skipped'] ) ) {
				$out['skipped'] = (string) $res['skipped'];
			}
			if ( ! empty( $res['reason'] ) ) {
				$out['reason'] = (string) $res['reason'];
			}
			return $out;
		}

		$markup = substr( $content, (int) $span[0], (int) $span[1] - (int) $span[0] );
		$patch  = wi_animation_patch_markup( $markup, $state );
		if ( $patch['missing'] > 0 ) {
			// A known slot the page does not carry yet: rebuild the animation. Unknown blocks
			// can only be kept when every slot exists; a half slide would be worse. The rebuild
			// respects the no-clobber guard (overwrite_edited = false): a page the host changed by
			// hand is then LISTED as skipped instead of being flattened (decision 3, Prüfer
			// 2026-11-26 — the old call passed true and overwrote the host's edit here).
			$hero = wi_animation_args( $state, $campaign_id );
			$keep = ! empty( $args['keep_video'] );
			$res  = wi_reg_hero_apply_animation_to_page( $page_id, $hero, $campaign_id, true, false, $keep );
			$out['ok']      = ! empty( $res['ok'] );
			$out['changed'] = ! empty( $res['changed'] );
			$out['placed']  = ! empty( $res['placed'] );
			// A re-render the no-clobber guard refused ("host_edited") must reach the caller as a
			// skip, not vanish as "ok, nothing changed" (Prüfer 2026-11-26). Otherwise a page the
			// host edited by hand is neither written nor LISTED, which is half the contract.
			if ( ! empty( $res['skipped'] ) ) {
				$out['skipped'] = (string) $res['skipped'];
			}
			if ( ! empty( $res['reason'] ) ) {
				$out['reason'] = (string) $res['reason'];
			}
			return $out;
		}

		$new_markup = wi_animation_swap_photo( $patch['markup'], isset( $args['photo'] ) ? (string) $args['photo'] : '' );
		$new        = substr_replace( $content, $new_markup, (int) $span[0], (int) $span[1] - (int) $span[0] );
		$out['placed'] = true;
		if ( $new !== $content ) {
			$res = wp_update_post( array( 'ID' => $page_id, 'post_content' => $new ), true );
			if ( is_wp_error( $res ) ) {
				$out['ok']      = false;
				$out['reason']  = $res->get_error_message();
				return $out;
			}
			$out['changed'] = true;
		}
		$fresh = get_post( $page_id );
		if ( $fresh && function_exists( 'wi_reg_hero_content_animation_hash' ) ) {
			$hash = (string) wi_reg_hero_content_animation_hash( (string) $fresh->post_content, $campaign_id );
			if ( '' !== $hash && function_exists( 'wi_reg_hero_hash_meta_key' ) ) {
				update_post_meta( $page_id, wi_reg_hero_hash_meta_key( $campaign_id ), $hash );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_animation_store_state' ) ) {
	/**
	 * Persist one state on the campaign (the ONE write of `lp_animation_json`).
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $state       Full state.
	 * @return bool
	 */
	function wi_animation_store_state( $campaign_id, $state ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $data ) ) {
			return false;
		}
		$data->lp_animation_json = wp_json_encode( wi_animation_normalize_state( $state ) );
		update_option( 'webinarignition_campaign_' . $campaign_id, $data );
		return true;
	}
}

if ( ! function_exists( 'wi_animation_save' ) ) {
	/**
	 * Save a state (or a patch) and write it onto every page that shows this campaign.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $incoming    Full state or partial patch.
	 * @param bool  $is_patch    True = merge only the provided keys.
	 * @param array $args        {photo:string, keep_video:bool}
	 * @return array{ok:bool,state:array,pages:array,skipped:array,match:bool}
	 */
	function wi_animation_save( $campaign_id, $incoming, $is_patch = true, $args = array() ) {
		$campaign_id = absint( $campaign_id );
		$out         = array( 'ok' => false, 'state' => wi_animation_default_state(), 'pages' => array(), 'skipped' => array(), 'match' => false );
		if ( $campaign_id < 1 ) {
			return $out;
		}
		$current = wi_animation_get_stored( $campaign_id );
		if ( null === $current ) {
			$current = wi_animation_page_state( $campaign_id );
			$current = $current['state'];
		}
		$state = $is_patch ? wi_animation_merge_patch( $current, $incoming ) : wi_animation_normalize_state( $incoming );

		list( , $pages ) = wi_animation_primary_page( $campaign_id );
		if ( empty( $pages ) ) {
			$out['state'] = $state;
			return $out;
		}
		$args = is_array( $args ) ? $args : array();
		$photo = isset( $args['photo'] ) ? (string) $args['photo'] : '';
		if ( '' === $photo && function_exists( 'webinarignition_get_host_image_url' ) ) {
			$data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
			if ( is_object( $data ) ) {
				$photo = (string) webinarignition_get_host_image_url( $data, true, 256 );
			}
		}

		$out['state'] = $state;
		$changed_pages = array();
		foreach ( $pages as $pid ) {
			$res = wi_animation_patch_page( $pid, $campaign_id, $state, array( 'photo' => $photo, 'keep_video' => ! empty( $args['keep_video'] ) ) );
			if ( ! empty( $res['skipped'] ) ) {
				$out['skipped'][] = array( 'page_id' => (int) $pid, 'reason' => (string) $res['skipped'] );
				continue;
			}
			if ( ! empty( $res['changed'] ) ) {
				$changed_pages[] = (int) $pid;
			}
			if ( empty( $res['ok'] ) ) {
				$out['skipped'][] = array( 'page_id' => (int) $pid, 'reason' => (string) $res['reason'] );
			}
		}
		$out['pages'] = $changed_pages;

		// Remember the page state we just produced, so "did someone edit the page by hand?"
		// can be answered on the next open.
		$page = wi_animation_page_state( $campaign_id );
		// A cleared button label keeps the page's text (see wi_animation_replace_text). Take that
		// text over into the state, so the field shows the same label the participant sees instead
		// of an empty input over a working button. Only when the primary page took the state.
		$wi_skip_ids = array();
		foreach ( (array) $out['skipped'] as $wi_skip ) {
			$wi_skip_ids[] = (int) $wi_skip['page_id'];
		}
		if ( '' === trim( (string) $state['slides']['action']['label'] )
			&& ! in_array( (int) $page['page_id'], $wi_skip_ids, true )
			&& isset( $page['state']['slides']['action']['label'] ) ) {
			$wi_shown_label = (string) $page['state']['slides']['action']['label'];
			if ( '' !== $wi_shown_label ) {
				$state['slides']['action']['label'] = $wi_shown_label;
			}
		}
		$state['source'] = array(
			'page_id'     => (int) $page['page_id'],
			'imported_at' => gmdate( 'c' ),
			'hash'        => (string) $page['hash'],
		);
		$out['state'] = $state;
		$out['ok']    = wi_animation_store_state( $campaign_id, $state );
		// "match" answers the question a SAVE has to answer: did every page take the state?
		// It used to be true as soon as any hash existed, so a run whose page write failed or
		// skipped still reported a match (Prüfer 2026-11-26). Whether the PRIMARY page shows the
		// stored state is a different question and is answered by wi_animation_read().
		$out['match'] = ( ! empty( $out['ok'] ) && empty( $out['skipped'] ) );
		return $out;
	}
}

if ( ! function_exists( 'wi_animation_editor_did_save' ) ) {
	/**
	 * Did the animation editor write in this request?
	 *
	 * The campaign save uses this to skip the host-photo re-render: that re-render rebuilds
	 * the whole animation from the campaign fields and would drop every block the editor
	 * does not know (measured on staging, 2026-11-26).
	 *
	 * @return bool
	 */
	function wi_animation_editor_did_save() {
		return ! empty( $GLOBALS['wi_animation_editor_saved'] );
	}
}

if ( ! function_exists( 'wi_animation_maybe_save_from_request' ) ) {
	/**
	 * Called from the ONE campaign save (webinarignition_edit_callback).
	 *
	 * The panel posts the whole state as one hidden JSON field, so only this field is
	 * normalized and the pages are written. A save from another tab leaves everything
	 * untouched: no state is invented, no page is rewritten.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param object $campaign    Campaign object that was just stored.
	 * @return void
	 */
	function wi_animation_maybe_save_from_request( $campaign_id, $campaign = null ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the campaign save verified its nonce.
		if ( ! isset( $_POST['lp_animation_json'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the campaign save verified its nonce.
		if ( empty( $_POST['wi_animation_edited'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is normalized field by field below.
		$raw = wp_unslash( $_POST['lp_animation_json'] );
		$state = wi_animation_normalize_state( $raw );
		$data  = is_object( $campaign ) ? $campaign : WebinarignitionManager::webinarignition_get_webinar_data( absint( $campaign_id ) );
		$type  = is_object( $data ) && isset( $data->lp_cta_type ) ? (string) $data->lp_cta_type : '';
		$res = wi_animation_save(
			absint( $campaign_id ),
			$state,
			false,
			array(
				'photo'      => ( is_object( $data ) && ! empty( $data->lp_host_image ) ) ? (string) $data->lp_host_image : '',
				'keep_video' => function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $type ),
			)
		);
		if ( ! empty( $res['ok'] ) ) {
			$GLOBALS['wi_animation_editor_saved'] = true;
		}
	}
}

if ( ! function_exists( 'wi_animation_field_html' ) ) {
	/**
	 * One labelled input in the editor column.
	 *
	 * @param string $field Field key, e.g. benefit.headline.
	 * @param string $label Visible label.
	 * @param string $value Current value.
	 * @param string $chip  Field-name chip (the mockup shows the stored path).
	 * @param string $help  One line of help.
	 * @param string $type  text|url.
	 * @return string
	 */
	function wi_animation_field_html( $field, $label, $value, $chip = '', $help = '', $type = 'text' ) {
		$id = 'wi-anim-f-' . str_replace( array( '.', '[', ']' ), '-', $field );
		$html  = '<label class="wi-anim__field" for="' . esc_attr( $id ) . '">';
		$html .= '<span class="wi-anim__label">' . esc_html( $label );
		if ( '' !== $chip ) {
			$html .= '<code class="wi-anim__chip">' . esc_html( $chip ) . '</code>';
		}
		$html .= '</span>';
		$html .= '<input class="wi-anim__input" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" data-wi-field="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '" autocomplete="off">';
		if ( '' !== $help ) {
			$html .= '<span class="wi-anim__help">' . esc_html( $help ) . '</span>';
		}
		$html .= '</label>';
		return $html;
	}
}

if ( ! function_exists( 'wi_animation_preview_slide_html' ) ) {
	/**
	 * One preview slide, built from the same classes the page uses.
	 *
	 * The preview is markup only: the page's stylesheet does the look, the editor script
	 * mirrors every keystroke into the matching data-wi-out slot.
	 *
	 * @param string $slide benefit|host|action.
	 * @param array  $state Full state.
	 * @param string $photo Host photo URL.
	 * @return string
	 */
	function wi_animation_preview_slide_html( $slide, $state, $photo = '' ) {
		$b = $state['slides']['benefit'];
		$h = $state['slides']['host'];
		$a = $state['slides']['action'];

		$out = static function ( $key, $text, $tag = 'span', $class = '' ) {
			$attr = ' data-wi-out="' . esc_attr( $key ) . '"';
			if ( '' === trim( (string) $text ) ) {
				$attr .= ' data-wi-empty="1"';
			}
			$cls = ( '' !== $class ) ? ' class="' . esc_attr( $class ) . '"' : '';
			return '<' . $tag . $cls . $attr . '>' . esc_html( (string) $text ) . '</' . $tag . '>';
		};

		if ( 'benefit' === $slide ) {
			$html  = '<div class="wi-reg-hero__slide ' . ( 'benefit' === $slide ? 'is-active' : '' ) . '" data-wi-preview="benefit">';
			$html .= $out( 'benefit.kicker', $b['kicker'], 'p', 'wi-rh-eyebrow' );
			$html .= $out( 'benefit.headline', $b['headline'], 'h2', 'wp-block-heading wi-rh-h' );
			$html .= $out( 'benefit.sub', $b['sub'], 'p', 'wi-rh-sub' );
			$html .= '<ul class="wp-block-list wi-rh-benefits">';
			foreach ( $b['benefits'] as $i => $item ) {
				$html .= '<li' . ( '' === trim( (string) $item ) ? ' data-wi-empty="1"' : '' ) . ' data-wi-out="benefit.benefits.' . (int) $i . '">' . esc_html( (string) $item ) . '</li>';
			}
			$html .= '</ul>';
			$html .= '</div>';
			return $html;
		}

		if ( 'host' === $slide ) {
			$html  = '<div class="wi-reg-hero__slide" data-wi-preview="host">';
			$html .= $out( 'host.kicker', $h['kicker'], 'p', 'wi-rh-eyebrow' );
			$html .= '<div class="wi-rh-host">';
			$html .= '<div class="wi-rh-host__avatar' . ( '' !== (string) $photo ? ' has-photo' : '' ) . '"><img data-wi-photo="1" data-wi-fallback="' . esc_url( (string) $photo ) . '" src="' . esc_url( (string) $photo ) . '" alt=""></div>';
			$html .= '<div class="wi-rh-host__body">';
			$html .= $out( 'host.name', $h['name'], 'p', 'wi-rh-host__name' );
			$html .= $out( 'host.role', $h['role'], 'p', 'wi-rh-host__role' );
			$html .= $out( 'host.line', $h['line'], 'p', 'wi-rh-host__line' );
			$html .= '</div></div>';
			$html .= '<div class="wi-rh-stats">';
			foreach ( $h['stats'] as $i => $pair ) {
				$empty = ( '' === trim( (string) $pair['num'] ) || '' === trim( (string) $pair['label'] ) );
				$html .= '<div class="wi-rh-stat"' . ( $empty ? ' data-wi-empty="1"' : '' ) . '>';
				$html .= $out( 'host.stats.' . (int) $i . '.num', $pair['num'], 'p', 'wi-rh-stat__num' );
				$html .= $out( 'host.stats.' . (int) $i . '.label', $pair['label'], 'p', 'wi-rh-stat__label' );
				$html .= '</div>';
			}
			$html .= '</div>';
			$html .= '</div>';
			return $html;
		}

		$html  = '<div class="wi-reg-hero__slide" data-wi-preview="action">';
		$html .= $out( 'action.headline', $a['headline'], 'h2', 'wp-block-heading wi-rh-h' );
		$html .= $out( 'action.sub', $a['sub'], 'p', 'wi-rh-sub' );
		$html .= '<ul class="wp-block-list wi-rh-recap">';
		foreach ( $a['recap'] as $i => $item ) {
			$html .= '<li' . ( '' === trim( (string) $item ) ? ' data-wi-empty="1"' : '' ) . ' data-wi-out="action.recap.' . (int) $i . '">' . esc_html( (string) $item ) . '</li>';
		}
		$html .= '</ul>';
		$html .= '<div class="wp-block-buttons wi-rh-cta-row"><div class="wp-block-button wi-rh-cta">' . $out( 'action.label', $a['label'], 'a', 'wp-block-button__link wp-element-button' ) . '</div></div>';
		$html .= '</div>';
		return $html;
	}
}

if ( ! function_exists( 'wi_animation_panel_html' ) ) {
	/**
	 * The whole editor: three tabs, fields left, the same slide right.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param object $webinar_data Campaign.
	 * @return string
	 */
	function wi_animation_panel_html( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return '';
		}
		$read  = wi_animation_read( $campaign_id );
		$state = ( null !== $read['stored'] ) ? $read['stored'] : $read['page'];
		$state = wi_animation_normalize_state( $state );
		$b     = $state['slides']['benefit'];
		$h     = $state['slides']['host'];
		$a     = $state['slides']['action'];

		$photo = '';
		if ( is_object( $webinar_data ) && function_exists( 'webinarignition_get_host_image_url' ) ) {
			$photo = (string) webinarignition_get_host_image_url( $webinar_data, true, 256 );
		}
		if ( '' === $photo && is_object( $webinar_data ) && ! empty( $webinar_data->lp_host_image ) ) {
			$photo = (string) $webinar_data->lp_host_image;
		}

		$notice   = '';
		$takeover = false;
		if ( null !== $read['stored'] && $read['page_found'] && ! $read['match'] ) {
			$notice   = __( 'The page shows different texts than this editor. Nothing is overwritten. If the page is the newer version, take it over:', 'webinar-ignition' );
			$takeover = true;
		} elseif ( null === $read['stored'] && $read['page_found'] ) {
			$notice = __( 'These fields were read from the registration page. They are stored with this webinar only when you save.', 'webinar-ignition' );
		} elseif ( null === $read['stored'] && ! $read['page_found'] ) {
			$notice = __( 'This webinar has no animation on its registration page yet. The texts below build it on the next save.', 'webinar-ignition' );
		}

		$slides = array(
			'benefit' => __( 'Benefits', 'webinar-ignition' ),
			'host'    => __( 'Host', 'webinar-ignition' ),
			'action'  => __( 'Action', 'webinar-ignition' ),
		);

		// Open the first slide that has text, so a page whose AI build dropped the benefit
		// slide does not open on an empty frame.
		$first_pane = 'benefit';
		$has_benefit = ( '' !== $b['kicker'] || '' !== $b['headline'] || '' !== $b['sub'] || ! empty( array_filter( $b['benefits'], 'strlen' ) ) );
		$has_host    = ( '' !== $h['kicker'] || '' !== $h['name'] || '' !== $h['role'] || '' !== $h['line'] );
		foreach ( $h['stats'] as $pair ) {
			if ( '' !== $pair['num'] || '' !== $pair['label'] ) {
				$has_host = true;
			}
		}
		if ( ! $has_benefit && $has_host ) {
			$first_pane = 'host';
		} elseif ( ! $has_benefit && ! $has_host ) {
			$first_pane = 'action';
		}

		$html  = '<div class="wi-anim" data-wi-anim data-wi-active="' . esc_attr( $first_pane ) . '" data-wi-campaign="' . esc_attr( (string) $campaign_id ) . '" data-wi-page-state="' . esc_attr( wp_json_encode( $read['page'] ) ) . '">';
		$html .= '<div class="wi-anim__head"><div class="wi-anim__tabs" role="tablist">';
		foreach ( $slides as $key => $label ) {
			$on    = ( $key === $first_pane );
			$html .= '<button type="button" role="tab" class="wi-anim__tab' . ( $on ? ' is-active' : '' ) . '" data-wi-tab="' . esc_attr( $key ) . '" aria-selected="' . ( $on ? 'true' : 'false' ) . '">' . esc_html( $label ) . '</button>';
		}
		$html .= '</div>';
		if ( '' !== $notice ) {
			$html .= '<p class="wi-anim__notice">' . esc_html( $notice );
			if ( $takeover ) {
				$html .= ' <button type="button" class="button button-small wi-anim__takeover" data-wi-takeover="1">' . esc_html__( 'Take over from the page', 'webinar-ignition' ) . '</button>';
			}
			$html .= '</p>';
		}
		$html .= '</div>';

		$html .= '<div class="wi-anim__body">';
		$html .= '<div class="wi-anim__fields">';

		/* Benefits. */
		$html .= '<div class="wi-anim__pane' . ( 'benefit' === $first_pane ? ' is-active' : '' ) . '" data-wi-pane="benefit">';
		$html .= wi_animation_field_html( 'benefit.kicker', __( 'Kicker line (top left, smallest line)', 'webinar-ignition' ), $b['kicker'], 'slides.benefit.kicker' );
		$html .= wi_animation_field_html( 'benefit.headline', __( 'Headline (the first focus)', 'webinar-ignition' ), $b['headline'], 'slides.benefit.headline' );
		$html .= wi_animation_field_html( 'benefit.sub', __( 'Subline (the second focus)', 'webinar-ignition' ), $b['sub'], 'slides.benefit.sub' );
		for ( $i = 0; $i < 3; $i++ ) {
			$html .= wi_animation_field_html( 'benefit.benefits.' . $i, sprintf( /* translators: %d benefit number */ __( 'Benefit %d', 'webinar-ignition' ), $i + 1 ), $b['benefits'][ $i ], 'slides.benefit.benefits[' . $i . ']' );
		}
		$html .= '</div>';

		/* Host. */
		$html .= '<div class="wi-anim__pane' . ( 'host' === $first_pane ? ' is-active' : '' ) . '" data-wi-pane="host">';
		$html .= wi_animation_field_html( 'host.kicker', __( 'Kicker line above the host', 'webinar-ignition' ), $h['kicker'], 'slides.host.kicker' );
		$html .= wi_animation_field_html( 'host.name', __( 'Host name', 'webinar-ignition' ), $h['name'], 'slides.host.name' );
		$html .= wi_animation_field_html( 'host.role', __( 'Role', 'webinar-ignition' ), $h['role'], 'slides.host.role' );
		$html .= wi_animation_field_html( 'host.line', __( 'Host line (one sentence that builds trust)', 'webinar-ignition' ), $h['line'], 'slides.host.line' );
		// The photo is the campaign photo (decision 2, Tobias 2026-11-26). It is shown here so the
		// host sees what the slide will use, but it is NOT a second form field: the one field
		// `lp_host_image` lives in the Host tab, and a copy here would post a stale value.
		$html .= '<div class="wi-anim__field"><span class="wi-anim__label">' . esc_html__( 'Host photo (the webinar photo)', 'webinar-ignition' ) . '<code class="wi-anim__chip">lp_host_image</code></span>';
		$html .= '<div class="wi-anim__photo">';
		if ( '' !== (string) $photo ) {
			$html .= '<img src="' . esc_url( (string) $photo ) . '" alt="">';
		}
		$html .= '<span class="wi-anim__help">' . esc_html__( 'Taken from the webinar host photo (Host tab) or the host Gravatar. There is no second image in the animation.', 'webinar-ignition' ) . '</span></div></div>';
		for ( $i = 0; $i < 2; $i++ ) {
			$html .= wi_animation_field_html( 'host.stats.' . $i . '.num', sprintf( /* translators: %d stat number */ __( 'Stat %d: number', 'webinar-ignition' ), $i + 1 ), $h['stats'][ $i ]['num'], 'slides.host.stats[' . $i . '].num' );
			$html .= wi_animation_field_html( 'host.stats.' . $i . '.label', sprintf( /* translators: %d stat number */ __( 'Stat %d: label', 'webinar-ignition' ), $i + 1 ), $h['stats'][ $i ]['label'], 'slides.host.stats[' . $i . '].label' );
		}
		$html .= '</div>';

		/* Action. */
		$html .= '<div class="wi-anim__pane' . ( 'action' === $first_pane ? ' is-active' : '' ) . '" data-wi-pane="action">';
		$html .= wi_animation_field_html( 'action.headline', __( 'Headline', 'webinar-ignition' ), $a['headline'], 'slides.action.headline' );
		$html .= wi_animation_field_html( 'action.sub', __( 'Subline', 'webinar-ignition' ), $a['sub'], 'slides.action.sub' );
		for ( $i = 0; $i < 4; $i++ ) {
			$html .= wi_animation_field_html( 'action.recap.' . $i, sprintf( /* translators: %d recap number */ __( 'Recap %d', 'webinar-ignition' ), $i + 1 ), $a['recap'][ $i ], 'slides.action.recap[' . $i . ']' );
		}
		$html .= wi_animation_field_html( 'action.label', __( 'Button label', 'webinar-ignition' ), $a['label'], 'slides.action.label' );
		$html .= '</div>';

		$html .= '</div>';

		$html .= '<div class="wi-anim__preview" aria-hidden="true">';
		$html .= '<div class="wi-reg-hero wi-rh-ready wi-anim__hero"><div class="wi-reg-hero__viewport">';
		$html .= wi_animation_preview_slide_html( 'benefit', $state, $photo );
		$html .= wi_animation_preview_slide_html( 'host', $state, $photo );
		$html .= wi_animation_preview_slide_html( 'action', $state, $photo );
		$html .= '</div><div class="wi-reg-hero__bars"><span class="wi-rh-bar is-done"><span></span></span><span class="wi-rh-bar is-done"><span></span></span><span class="wi-rh-bar"><span></span></span></div></div>';
		$html .= '</div></div>';

		$html .= '<input type="hidden" name="lp_animation_json" id="lp_animation_json" value="' . esc_attr( wp_json_encode( $state ) ) . '">';
		// This save only touches the animation when the host really edited it. Saving another tab
		// must never rewrite a page whose animation was changed by hand (decision 3).
		$html .= '<input type="hidden" name="wi_animation_edited" id="wi_animation_edited" value="0">';
		$html .= '</div>';
		return $html;
	}
}

if ( ! function_exists( 'wi_animation_enqueue_admin' ) ) {
	/**
	 * Editor styles and script on the campaign screen only.
	 *
	 * @param string $hook Admin page hook.
	 * @return void
	 */
	function wi_animation_enqueue_admin( $hook ) {
		unset( $hook );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'webinarignition-dashboard' !== $page && 'webinarignition' !== $page ) {
			return;
		}
		$ver = function_exists( 'wi_fingerprint_asset_version' ) ? wi_fingerprint_asset_version( 'assets/wi-animation-editor.js' ) : WEBINARIGNITION_VERSION;
		wp_enqueue_style(
			'wi-animation-editor',
			WEBINARIGNITION_URL . 'assets/wi-animation-editor.css',
			array(),
			$ver
		);
		wp_enqueue_style(
			'wi-reg-hero',
			WEBINARIGNITION_URL . 'inc/lp/css/wi-reg-hero.css',
			array( 'wi-animation-editor' ),
			$ver
		);
		wp_enqueue_script(
			'wi-animation-editor',
			WEBINARIGNITION_URL . 'assets/wi-animation-editor.js',
			array( 'jquery' ),
			$ver,
			true
		);
	}
	add_action( 'admin_enqueue_scripts', 'wi_animation_enqueue_admin' );
}
