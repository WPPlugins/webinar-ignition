<?php
/**
 * Seiten- und Link-Prüfer je Kampagne (#Seiten-Pruefer, Tobias 2026-10-29).
 *
 * Warum es diese Datei gibt (gemessen auf webinarignition.com):
 * Eine Kampagne ist nicht nur ihre Registrierungs- und Danke-Seite. Auf der Live-Site trug eine
 * zweite Gutenberg-Seite weiterhin `[wi_webinar_block id="10"]`, der Navigationspunkt der Startseite
 * zeigte genau dorthin, und jeder Besucher von dort hat sich fünf Wochen nach dem Import noch für
 * das überholte Webinar angemeldet. Der Import hat die Seite nicht gesehen, das Dashboard hat sie
 * nicht gezeigt, und keine Prüfung hat sie beanstandet.
 *
 * Diese Datei beantwortet für eine Kampagne EINE Frage: welche Seiten und welche Links gehören
 * wirklich zu ihr, und welche gehören zu einer Kampagne, die überholt ist? Sie schreibt nichts.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_page_audit_pages_with_campaign_id' ) ) {
	/**
	 * Alle Seiten/Posts, die eine Kampagnen-ID tragen — Meta ODER [wi_webinar_block id="X"].
	 *
	 * @param int $campaign_id Kampagnen-ID.
	 * @return array<int,array{id:int,title:string,type:string,status:string,permalink:string,via:string}>
	 */
	function wi_page_audit_pages_with_campaign_id( $campaign_id ) {
		global $wpdb;

		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}

		$hits = array();

		// 1) Meta: der schnelle, exakte Weg.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				 WHERE m.meta_key = 'webinarignitionx_webinar_id' AND m.meta_value = %s
				   AND p.post_status IN ('publish','draft','private') AND p.post_type NOT IN ('revision','nav_menu_item')",
				(string) $campaign_id
			)
		);
		foreach ( (array) $meta_ids as $pid ) {
			$hits[ (int) $pid ] = 'meta';
		}

		// 2) Inhalt: ein Block kann eine Kampagne nennen, die die Seiten-Meta nicht kennt.
		$pattern = '/\[wi_webinar_block\b[^\]]*\bid\s*=\s*["\']?' . preg_quote( (string) $campaign_id, '/' ) . '["\']?(?:\s|\])/i';
		// esc_like(): `_` ist im LIKE-Muster ein Platzhalter, sonst trifft `wi_webinar_block` auch
		// `wiXwebinarXblock` (Fund 9).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				 WHERE post_content LIKE %s
				   AND post_status IN ('publish','draft','private') AND post_type NOT IN ('revision','nav_menu_item')",
				'%' . $wpdb->esc_like( 'wi_webinar_block' ) . '%'
			)
		);
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $hits[ (int) $row->ID ] ) && preg_match( $pattern, (string) $row->post_content ) ) {
				$hits[ (int) $row->ID ] = 'shortcode';
			}
		}

		// 3) Builder-Daten (Tobias 2026-11-10): eine Oxygen-, Elementor- oder Thrive-Seite trägt
		// den Shortcode in ihren eigenen Meta-Werten, nicht in post_content. Ohne diesen Schritt
		// blieb sie im Seiten-Prüfer unsichtbar, obwohl sie die Kampagne nennt. Der Treffer wird
		// gegen alle Quellen nachgeprüft (wi_page_source_blobs), damit ein Meta-Treffer ohne
		// passende Kampagnen-ID nicht als Befund durchgeht.
		$builder_keys = function_exists( 'webinarignition_layout_builder_markup_meta_keys' )
			? webinarignition_layout_builder_markup_meta_keys()
			: array();
		if ( ! empty( $builder_keys ) && function_exists( 'wi_page_source_blobs' ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $builder_keys ), '%s' ) );
			$query_args   = array_merge( array_map( 'strval', $builder_keys ), array( '%' . $wpdb->esc_like( 'wi_webinar_block' ) . '%' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$builder_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
					 WHERE m.meta_key IN ({$placeholders}) AND m.meta_value LIKE %s
					   AND p.post_status IN ('publish','draft','private') AND p.post_type NOT IN ('revision','nav_menu_item')",
					$query_args
				)
			);
			foreach ( (array) $builder_ids as $builder_pid ) {
				$builder_pid = (int) $builder_pid;
				if ( $builder_pid < 1 || isset( $hits[ $builder_pid ] ) ) {
					continue;
				}
				foreach ( wi_page_source_blobs( $builder_pid ) as $source_id => $blob ) {
					if ( 0 !== strpos( (string) $source_id, 'builder:' ) ) {
						continue;
					}
					if ( preg_match( $pattern, (string) $blob ) ) {
						$hits[ $builder_pid ] = 'builder';
						break;
					}
				}
			}
		}

		$out = array();
		foreach ( $hits as $pid => $via ) {
			$post = get_post( $pid );
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$out[] = array(
				'id'        => (int) $pid,
				'title'     => (string) get_the_title( $pid ),
				'type'      => (string) $post->post_type,
				'status'    => (string) $post->post_status,
				'permalink' => (string) get_permalink( $pid ),
				'via'       => (string) $via,
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_page_audit_path' ) ) {
	/**
	 * Pfad einer URL in der Form, in der er in Menüs und Inhalten vorkommt (mit Slash am Ende).
	 *
	 * @param string $url URL oder Pfad.
	 * @return string
	 */
	function wi_page_audit_path( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		return '/' . trim( $path, '/' ) . '/';
	}
}

if ( ! function_exists( 'wi_page_audit_nav_links_to_paths' ) ) {
	/**
	 * Menüpunkte, die auf einen der gegebenen Pfade zeigen.
	 *
	 * Der Navigationspunkt der Startseite war im Live-Fall der eigentliche Einstieg in die
	 * überholte Kampagne. Deshalb wird er hier namentlich gefunden und mit Menüname gemeldet.
	 *
	 * @param string[] $paths Normalisierte Pfade.
	 * @return array<int,array{menu:string,title:string,url:string}>`.
	 */
	function wi_page_audit_nav_links_to_paths( $paths ) {
		$paths = array_filter( (array) $paths );
		if ( empty( $paths ) || ! function_exists( 'wp_get_nav_menus' ) ) {
			return array();
		}
		$found = array();
		foreach ( wp_get_nav_menus() as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id );
			foreach ( (array) $items as $item ) {
				if ( empty( $item->url ) ) {
					continue;
				}
				$item_path = wi_page_audit_path( $item->url );
				if ( '' !== $item_path && in_array( $item_path, $paths, true ) ) {
					$found[] = array(
						'menu'  => (string) $menu->name,
						'title' => (string) $item->title,
						'url'   => (string) $item->url,
						'kind'  => 'classic_menu',
					);
				}
			}
		}

		// Block-Navigation: die Startseite auf webinarignition.com verlinkt das Webinar ueber einen
		// Navigation-Block, nicht ueber ein klassisches Menue. Ohne diesen Teil blieb der wichtigste
		// Befund unsichtbar (gemessen 2026-10-29: Menuepunkt der Startseite zeigte auf die Seite der
		// ueberholten Kampagne, wp_get_nav_menus() war leer).
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$nav_posts = $wpdb->get_results(
			"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
			 WHERE post_type IN ('wp_navigation','wp_template','wp_template_part')
			   AND post_status IN ('publish','draft','private')"
		);
		foreach ( (array) $nav_posts as $nav_post ) {
			$body = (string) $nav_post->post_content;
			if ( '' === $body ) {
				continue;
			}
			foreach ( $paths as $path ) {
				$needle = trim( (string) $path, '/' );
				if ( '' !== $needle && false !== strpos( $body, $needle ) ) {
					$found[] = array(
						'menu'  => (string) ( '' !== (string) $nav_post->post_title ? $nav_post->post_title : 'Block navigation' ),
						'title' => (string) $nav_post->post_title,
						'url'   => (string) $path,
						'kind'  => (string) $nav_post->post_type,
					);
					break;
				}
			}
		}
		return $found;
	}
}

if ( ! function_exists( 'wi_page_audit_linked_from_pages' ) ) {
	/**
	 * Veröffentlichte Seiten, deren Inhalt auf einen der Pfade verlinkt (höchstens 20 Treffer).
	 *
	 * @param string[] $paths Normalisierte Pfade.
	 * @return array<int,array{id:int,title:string,permalink:string}>`.
	 */
	function wi_page_audit_linked_from_pages( $paths ) {
		global $wpdb;

		$paths = array_values( array_filter( (array) $paths ) );
		if ( empty( $paths ) ) {
			return array();
		}
		$out = array();
		foreach ( $paths as $path ) {
			$needle = trim( $path, '/' );
			if ( '' === $needle ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_status = 'publish' AND post_type IN ('page','post')
					   AND post_content LIKE %s LIMIT 20",
					'%' . $wpdb->esc_like( $needle ) . '%'
				)
			);
			foreach ( (array) $rows as $row ) {
				$out[ (int) $row->ID ] = array(
					'id'        => (int) $row->ID,
					'title'     => (string) get_the_title( (int) $row->ID ),
					'permalink' => (string) get_permalink( (int) $row->ID ),
				);
			}
		}
		return array_values( $out );
	}
}

if ( ! function_exists( 'wi_campaign_pages_audit' ) ) {
	/**
	 * Der Seiten- und Link-Befund einer Kampagne.
	 *
	 * Liefert Seiten, Menüpunkte und verlinkende Seiten samt Merkern. Schreibt NICHTS: der Host (oder
	 * der Agent) entscheidet, was passiert. Merker:
	 *   superseded_campaign     diese Kampagne wurde von einer anderen übernommen
	 *   took_over_campaigns     diese Kampagne hat andere übernommen (deren Reste sind interessant)
	 *   page_not_selected       eine Seite trägt die ID, ist aber nicht die gewählte Reg-/Danke-Seite
	 *   page_linked_from_nav    ein Menüpunkt zeigt auf so eine Seite
	 *   page_hijacked           ein Link-Plugin biegt den Permalink dieser Seite woandershin
	 *
	 * @param int $campaign_id Kampagnen-ID.
	 * @return array
	 */
	function wi_campaign_pages_audit( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'campaign_id'   => $campaign_id,
			'superseded_by' => 0,
			'took_over'     => array(),
			'registration'  => array(),
			'thank_you'     => array(),
			'pages'         => array(),
			'nav_links'     => array(),
			'linked_from'   => array(),
			'flags'         => array(),
		);
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return $out;
		}
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $data ) ) {
			return $out;
		}

		$out['superseded_by'] = function_exists( 'wi_hc_import_successor' ) ? (int) wi_hc_import_successor( $campaign_id ) : 0;
		$out['took_over']     = function_exists( 'wi_hc_import_sources' ) ? array_map( 'intval', (array) wi_hc_import_sources( $campaign_id ) ) : array();

		$reg_ids = array();
		$reg_raw = WebinarignitionManager::webinarignition_get_webinar_page_id( $data, 'registration' );
		foreach ( (array) $reg_raw as $rid ) {
			$rid = absint( $rid );
			if ( $rid > 0 ) {
				$reg_ids[] = $rid;
			}
		}
		$ty_id = function_exists( 'wi_resolve_campaign_thankyou_page_id' )
			? (int) wi_resolve_campaign_thankyou_page_id( $data )
			: (int) WebinarignitionManager::webinarignition_get_webinar_page_id( $data, 'thank_you' );

		$page_rows = wi_page_audit_pages_with_campaign_id( $campaign_id );
		$paths     = array();
		foreach ( $page_rows as $index => $row ) {
			$hijacked = (string) get_post_meta( (int) $row['id'], '_links_to', true );
			$page_rows[ $index ]['is_registration'] = in_array( (int) $row['id'], $reg_ids, true );
			$page_rows[ $index ]['is_thank_you']    = ( (int) $row['id'] === $ty_id && $ty_id > 0 );
			$page_rows[ $index ]['hijacked_to']     = (string) $hijacked;

			if ( '' !== $hijacked ) {
				$out['flags'][] = sprintf( 'page_hijacked:%d', (int) $row['id'] );
			}
			if ( ! $page_rows[ $index ]['is_registration'] && ! $page_rows[ $index ]['is_thank_you'] && 'page' === $row['type'] && 'publish' === $row['status'] ) {
				$out['flags'][] = sprintf( 'page_not_selected:%d', (int) $row['id'] );
			}
			$path = wi_page_audit_path( (string) $row['permalink'] );
			if ( '' !== $path ) {
				$paths[] = $path;
			}
		}
		$out['pages'] = $page_rows;

		foreach ( $reg_ids as $index => $rid ) {
			$out['registration'][ $index ] = array(
				'id'              => (int) $rid,
				'url'             => (string) get_permalink( $rid ),
				'hijacked_to'     => (string) get_post_meta( (int) $rid, '_links_to', true ),
				'meta_campaign_id' => (int) get_post_meta( (int) $rid, 'webinarignitionx_webinar_id', true ),
			);
		}
		$out['thank_you'] = array(
			'id'          => (int) $ty_id,
			'url'         => $ty_id > 0 ? (string) get_permalink( $ty_id ) : '',
			'hijacked_to' => $ty_id > 0 ? (string) get_post_meta( $ty_id, '_links_to', true ) : '',
		);

		$out['nav_links']   = wi_page_audit_nav_links_to_paths( $paths );
		$out['linked_from'] = wi_page_audit_linked_from_pages( $paths );
		if ( ! empty( $out['nav_links'] ) ) {
			$out['flags'][] = 'page_linked_from_nav';
		}
		if ( $out['superseded_by'] > 0 ) {
			$out['flags'][] = 'superseded_campaign';
		}
		$out['flags'] = array_values( array_unique( $out['flags'] ) );
		return $out;
	}
}

if ( ! function_exists( 'wi_campaign_pages_audit_summary' ) ) {
	/**
	 * Ein Satz für Menschen (Agent, Dashboard), aus demselben Befund.
	 *
	 * @param array $audit Rückgabe von wi_campaign_pages_audit().
	 * @return string
	 */
	function wi_campaign_pages_audit_summary( $audit ) {
		if ( ! is_array( $audit ) || empty( $audit['campaign_id'] ) ) {
			return '';
		}
		$parts = array();
		$pages = isset( $audit['pages'] ) ? (array) $audit['pages'] : array();
		$parts[] = sprintf(
			/* translators: %d = number of pages carrying the campaign id. */
			_n( '%d page carries this campaign', '%d pages carry this campaign', count( $pages ), 'webinar-ignition' ),
			count( $pages )
		);
		if ( ! empty( $audit['nav_links'] ) ) {
			$parts[] = sprintf(
				/* translators: %d = number of menu items. */
				_n( '%d menu item points at one of them', '%d menu items point at one of them', count( $audit['nav_links'] ), 'webinar-ignition' ),
				count( $audit['nav_links'] )
			);
		}
		$not_selected = 0;
		foreach ( (array) $audit['flags'] as $flag ) {
			if ( 0 === strpos( (string) $flag, 'page_not_selected:' ) ) {
				++$not_selected;
			}
		}
		if ( $not_selected > 0 ) {
			$parts[] = sprintf(
				/* translators: %d = number of extra pages. */
				_n( '%d more page is published but not the chosen registration page', '%d more pages are published but not the chosen registration page', $not_selected, 'webinar-ignition' ),
				$not_selected
			);
		}
		if ( ! empty( $audit['superseded_by'] ) ) {
			$parts[] = sprintf(
				/* translators: %d = campaign id. */
				__( 'this campaign was taken over by campaign #%d', 'webinar-ignition' ),
				(int) $audit['superseded_by']
			);
		}
		return implode( ', ', $parts ) . '.';
	}
}
