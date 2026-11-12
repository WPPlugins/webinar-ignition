<?php
/**
 * Editor-Schutz: das Ausschalten eines Page Builders abfangen (Tobias 2026-11-11).
 *
 * Warum: eine Webinar-Seite, die ihren WebinarIgnition-Shortcode in den Daten eines Page
 * Builders trägt (Oxygen, Elementor, Thrive, Breakdance, OptimizePress, Divi, Beaver, WPBakery,
 * Bricks), zeigt ihr Formular nur, solange dieser Builder eingeschaltet ist. Gemessen auf Staging
 * am 2026-11-11: Seite 3613 (Kampagne 18, GB) trägt den Shortcode nur in `_oxygen_data`, und
 * Oxygen ist seit dem 2026-11-08 abgeschaltet. Die Seite ist damit leer, und kein Besucher sieht
 * ein Formular. Das Formular war nie in `post_content`, es ist mit dem Builder entstanden.
 *
 * Der Riegel sitzt deshalb VOR dem Abschalten: wer den Builder deaktiviert, bekommt die
 * betroffenen Seiten des ganzen Funnels zu sehen (Anmeldung, Danke, Raum, beendete Seite), je
 * Seite Titel, ID und Bearbeiten-Link. Ein zweiter, ausdrücklicher Klick deaktiviert trotzdem.
 * Nichts wird still abgeschaltet, und nichts wird still verweigert.
 *
 * Nur lesend. Kein Meta, kein Post, keine Option wird angefasst; geschrieben wird allein ein
 * transienter Hinweis für den nächsten Seitenaufbau.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_builder_guard_key' ) ) {
	/**
	 * Schlüssel des Hinweises: je Benutzer und Blog, damit zwei Hosts sich nicht überschreiben.
	 *
	 * @return string
	 */
	function wi_builder_guard_key() {
		$user = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		return 'wi_builder_off_' . $user . '_' . $blog;
	}
}

if ( ! function_exists( 'wi_builder_guard_plugin_builders' ) ) {
	/**
	 * Welche Builder gehören zu dieser Plugin-Datei?
	 *
	 * Zwei Wege, beide belegt: die Plugin-Datei steht in der Registry (`plugin_files`), oder die
	 * Klasse des Builders liegt in genau diesem Plugin-Ordner (`guard_classes`, oder
	 * `active_check['classes']`, solange das eine Liste ist, z. B. OxyEl für Oxygen). Der zweite
	 * Weg trägt auch, wenn ein Builder unter einem anderen
	 * Ordnernamen installiert ist. Geraten wird nichts.
	 *
	 * @param string $plugin_file Plugin-Datei relativ zu wp-content/plugins, z. B. oxygen/plugin.php.
	 * @return string[] Registry-Schlüssel, z. B. array( 'oxygen' ).
	 */
	function wi_builder_guard_plugin_builders( $plugin_file ) {
		$plugin_file = strtolower( trim( str_replace( '\\', '/', (string) $plugin_file ) ) );
		if ( '' === $plugin_file ) {
			return array();
		}
		if ( ! function_exists( 'webinarignition_builder_runtime_registry' ) ) {
			return array();
		}
		$registry = webinarignition_builder_runtime_registry();
		$out      = array();

		foreach ( $registry as $builder_id => $builder ) {
			foreach ( (array) ( $builder['plugin_files'] ?? array() ) as $known ) {
				if ( strtolower( (string) $known ) === $plugin_file ) {
					$out[] = (string) $builder_id;
					continue 2;
				}
			}
		}

		$dir = strtolower( (string) dirname( $plugin_file ) );
		if ( '.' === $dir || '' === $dir ) {
			$dir = strtolower( preg_replace( '/\.php$/i', '', $plugin_file ) );
		}
		if ( '' === $dir || ! class_exists( 'ReflectionClass' ) ) {
			return array_values( array_unique( $out ) );
		}
		$roots = array();
		if ( defined( 'WP_PLUGIN_DIR' ) ) {
			$roots[] = rtrim( str_replace( '\\', '/', (string) WP_PLUGIN_DIR ), '/' ) . '/' . $dir . '/';
		}
		if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
			$roots[] = rtrim( str_replace( '\\', '/', (string) WPMU_PLUGIN_DIR ), '/' ) . '/' . $dir . '/';
		}
		if ( empty( $roots ) ) {
			return array_values( array_unique( $out ) );
		}

		foreach ( $registry as $builder_id => $builder ) {
			if ( in_array( (string) $builder_id, $out, true ) ) {
				continue;
			}
			$check   = isset( $builder['active_check'] ) ? $builder['active_check'] : array();
			$classes = is_array( $check ) && isset( $check['classes'] ) ? (array) $check['classes'] : array();
			if ( isset( $builder['guard_classes'] ) ) {
				$classes = array_merge( $classes, (array) $builder['guard_classes'] );
			}
			foreach ( $classes as $class_name ) {
				$class_name = ltrim( (string) $class_name, '\\' );
				if ( '' === $class_name || ! class_exists( $class_name ) ) {
					continue;
				}
				try {
					$reflection = new ReflectionClass( $class_name );
					$file       = $reflection->getFileName();
				} catch ( Throwable $e ) {
					continue;
				}
				if ( ! is_string( $file ) || '' === $file ) {
					continue;
				}
				$file = str_replace( '\\', '/', $file );
				foreach ( $roots as $root ) {
					if ( 0 === strpos( $file, $root ) ) {
						$out[] = (string) $builder_id;
						continue 3;
					}
				}
			}
		}

		return array_values( array_unique( $out ) );
	}
}

if ( ! function_exists( 'wi_builder_guard_role_label' ) ) {
	/**
	 * Name der Oberfläche, die an dieser Seite hängt. Wiederverwendete Übersetzungen, wo es sie
	 * schon gibt: dieselben Worte wie im Panel, damit der Host dasselbe wiedererkennt.
	 *
	 * @param string $role registration|thankyou|room|closed|unknown.
	 * @return string
	 */
	function wi_builder_guard_role_label( $role ) {
		switch ( (string) $role ) {
			case 'registration':
				return __( 'Registration page', 'webinar-ignition' );
			case 'thankyou':
				return __( 'Thank-you page', 'webinar-ignition' );
			case 'room':
				return __( 'Webinar room', 'webinar-ignition' );
			case 'closed':
				return _x( 'Ended page', 'admin_ui', 'webinar-ignition' );
		}
		return _x( 'Webinar page', 'admin_ui', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_builder_guard_campaign_title' ) ) {
	/**
	 * Titel einer Kampagne, oder „Campaign <id>", wenn kein Titel gespeichert ist.
	 *
	 * @param int $campaign_id Kampagnen-ID.
	 * @return string
	 */
	function wi_builder_guard_campaign_title( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id < 1 ) {
			return _x( 'Not part of a campaign', 'admin_ui', 'webinar-ignition' );
		}
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $data ) ) {
				foreach ( array( 'webinarURLName2', 'webinar_title', 'name' ) as $key ) {
					if ( empty( $data->$key ) ) {
						continue;
					}
					$title = trim( wp_strip_all_tags( (string) $data->$key ) );
					if ( '' !== $title ) {
						return $title;
					}
				}
			}
		}
		/* translators: %d: campaign id. */
		return sprintf( _x( 'Campaign %d', 'admin_ui', 'webinar-ignition' ), $campaign_id );
	}
}

if ( ! function_exists( 'wi_builder_guard_affected_pages' ) ) {
	/**
	 * Welche veröffentlichten Seiten verlieren ihr Webinar-Formular, wenn dieser Builder ausgeht?
	 *
	 * Gesucht wird über die Meta-Schlüssel des Builders nach dem Shortcode-Namen, geprüft wird
	 * dann am echten Text: der Shortcode liegt in den Builder-Daten, NICHT im Seiteninhalt, und
	 * der Builder hält das Layout der Seite. Trägt der Seiteninhalt denselben Shortcode, bleibt
	 * das Formular sichtbar und die Seite ist nicht betroffen.
	 *
	 * Jede Seite des Funnels zählt mit (Anmeldung, Danke, Raum, beendete Seite): die Frage ist
	 * nicht "ist das die Anmeldeseite", sondern "verschwindet hier WebinarIgnition-Inhalt".
	 *
	 * @param string $builder_id Registry-Schlüssel.
	 * @return array{pages:array<int,array<int,array{id:int,title:string,role:string,role_label:string}>>,total:int,capped:bool}
	 */
	function wi_builder_guard_affected_pages( $builder_id ) {
		global $wpdb;
		$builder_id = (string) $builder_id;
		$empty      = array(
			'pages'  => array(),
			'total'  => 0,
			'capped' => false,
		);
		if ( ! function_exists( 'webinarignition_builder_runtime_registry' ) || ! function_exists( 'wi_page_source_blobs' ) ) {
			return $empty;
		}
		$registry = webinarignition_builder_runtime_registry();
		if ( ! isset( $registry[ $builder_id ] ) ) {
			return $empty;
		}
		$keys = array();
		foreach ( (array) ( $registry[ $builder_id ]['meta_keys'] ?? array() ) as $key ) {
			if ( '' !== (string) $key ) {
				$keys[] = (string) $key;
			}
		}
		if ( empty( $keys ) || ! is_object( $wpdb ) ) {
			return $empty;
		}

		$limit = 300;
		$in    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$args  = array_merge( $keys, array( '%wi_webinar_block%', '%wi_grid%' ) );
		$sql   = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID"
			. " WHERE p.post_type = 'page' AND p.post_status = 'publish' AND m.meta_key IN ($in)"
			. ' AND (m.meta_value LIKE %s OR m.meta_value LIKE %s)'
			. ' ORDER BY p.ID DESC LIMIT ' . (int) $limit;
		$ids   = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
		$ids   = is_array( $ids ) ? $ids : array();

		$pages = array();
		$total = 0;
		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( $post_id < 1 ) {
				continue;
			}
			$blobs = wi_page_source_blobs( $post_id );
			$blob  = isset( $blobs[ 'builder:' . $builder_id ] ) ? (string) $blobs[ 'builder:' . $builder_id ] : '';
			if ( '' === $blob || ! wi_page_source_has_wi_marker( $blob ) ) {
				continue;
			}
			// Der Seiteninhalt trägt denselben Shortcode: das Formular bleibt sichtbar.
			if ( wi_page_source_has_wi_marker( (string) ( $blobs['post_content'] ?? '' ) ) ) {
				continue;
			}
			if ( function_exists( 'wi_page_builder_owns_post' ) && ! wi_page_builder_owns_post( $builder_id, $post_id ) ) {
				continue;
			}
			$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
			if ( $campaign_id < 1 ) {
				$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
			}
			$title = trim( wp_strip_all_tags( (string) get_the_title( $post_id ) ) );
			if ( '' === $title ) {
				$title = _x( 'Untitled page', 'admin_ui', 'webinar-ignition' );
			}
			$role        = function_exists( 'wi_page_role' ) ? (string) wi_page_role( $post_id ) : 'unknown';
			$pages[ $campaign_id ][] = array(
				'id'         => $post_id,
				'title'      => $title,
				'role'       => $role,
				'role_label' => wi_builder_guard_role_label( $role ),
			);
			++$total;
		}

		ksort( $pages );

		return array(
			'pages'  => $pages,
			'total'  => $total,
			'capped' => count( $ids ) >= $limit,
		);
	}
}

if ( ! function_exists( 'wi_builder_guard_requested_plugins' ) ) {
	/**
	 * Welche Plugin-Dateien will diese Anfrage abschalten? Nur mit gültigem Nonce, also nur ein
	 * echter Klick im Admin, nie ein programmatischer Aufruf (der ohnehin ohne $_GET läuft).
	 *
	 * @param string $action deactivate|deactivate-selected.
	 * @return string[]
	 */
	function wi_builder_guard_requested_plugins( $action ) {
		$nonce = isset( $_GET['_wpnonce'] ) ? (string) wp_unslash( (string) $_GET['_wpnonce'] ) : '';
		if ( 'deactivate' === (string) $action ) {
			$plugin = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['plugin'] ) ) : '';
			if ( '' === $plugin || ! wp_verify_nonce( $nonce, 'deactivate-plugin_' . $plugin ) ) {
				return array();
			}
			return array( function_exists( 'plugin_basename' ) ? plugin_basename( $plugin ) : $plugin );
		}
		$checked = isset( $_GET['checked'] ) ? (array) wp_unslash( $_GET['checked'] ) : array();
		$out     = array();
		foreach ( $checked as $candidate ) {
			$candidate = sanitize_text_field( (string) $candidate );
			if ( '' !== $candidate ) {
				$out[] = function_exists( 'plugin_basename' ) ? plugin_basename( $candidate ) : $candidate;
			}
		}
		if ( empty( $out ) || ! wp_verify_nonce( $nonce, 'bulk-plugins' ) ) {
			return array();
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_builder_guard_request_query' ) ) {
	/**
	 * Der ursprüngliche Abschalt-Aufruf, damit der zweite Klick genau denselben Vorgang wiederholt.
	 *
	 * @return array<string,mixed>
	 */
	function wi_builder_guard_request_query() {
		$keep = array( 'action', 'plugin', 'checked', '_wpnonce', 'plugin_status', 'paged', 's', 'networkwide' );
		$out  = array();
		foreach ( $keep as $key ) {
			if ( ! isset( $_GET[ $key ] ) ) {
				continue;
			}
			$value = wp_unslash( $_GET[ $key ] );
			if ( is_array( $value ) ) {
				$out[ $key ] = array_map( 'sanitize_text_field', array_map( 'strval', $value ) );
				continue;
			}
			$out[ $key ] = sanitize_text_field( (string) $value );
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_builder_guard_list_state' ) ) {
	/**
	 * Ansicht der Plugin-Liste erhalten (Tab, Suchbegriff, Seite), damit der Host dort
	 * weitersteht, wo er geklickt hat.
	 *
	 * @return array<string,string>
	 */
	function wi_builder_guard_list_state() {
		$out = array();
		foreach ( array( 'plugin_status', 'paged', 's' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && '' !== (string) $_GET[ $key ] ) {
				$out[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_builder_guard_maybe_block' ) ) {
	/**
	 * Der Riegel: läuft auf der Plugin-Liste, bevor WordPress abschaltet.
	 *
	 * Erst nach einem ausdrücklichen zweiten Klick (`wi_builder_off_ok=1`) geht die Anfrage durch.
	 * Sonst wird nur hingesehen: welche betroffenen Seiten gibt es, und wenn es welche gibt, wird
	 * nichts abgeschaltet und der Hinweis vorbereitet.
	 *
	 * @return void
	 */
	function wi_builder_guard_maybe_block() {
		if ( ! is_admin() || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( ! in_array( $pagenow, array( 'plugins.php', 'plugins-network.php' ), true ) ) {
			return;
		}
		if ( isset( $_GET['wi_builder_off_ok'] ) ) {
			return;
		}
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		if ( ! in_array( $action, array( 'deactivate', 'deactivate-selected' ), true ) ) {
			return;
		}
		$plugins = wi_builder_guard_requested_plugins( $action );
		if ( empty( $plugins ) ) {
			return;
		}

		$report = array();
		foreach ( $plugins as $plugin_file ) {
			foreach ( wi_builder_guard_plugin_builders( $plugin_file ) as $builder_id ) {
				if ( isset( $report[ $builder_id ] ) ) {
					continue;
				}
				$found = wi_builder_guard_affected_pages( $builder_id );
				if ( (int) $found['total'] > 0 ) {
					$report[ $builder_id ] = $found;
				}
			}
		}
		if ( empty( $report ) ) {
			return;
		}

		set_transient(
			wi_builder_guard_key(),
			array(
				'report' => $report,
				'query'  => wi_builder_guard_request_query(),
			),
			15 * MINUTE_IN_SECONDS
		);
		$target = add_query_arg(
			array_merge( wi_builder_guard_list_state(), array( 'wi_builder_off' => '1' ) ),
			self_admin_url( 'plugins.php' )
		);
		wp_safe_redirect( $target );
		exit;
	}
}

if ( ! function_exists( 'wi_builder_guard_anyway_url' ) ) {
	/**
	 * Der zweite Klick: derselbe Abschalt-Aufruf, plus die ausdrückliche Bestätigung.
	 *
	 * @param array<string,mixed> $data Gemerkter Hinweis.
	 * @return string
	 */
	function wi_builder_guard_anyway_url( $data ) {
		$query = isset( $data['query'] ) && is_array( $data['query'] ) ? $data['query'] : array();
		unset( $query['wi_builder_off'] );
		$query['wi_builder_off_ok'] = '1';
		return add_query_arg( $query, self_admin_url( 'plugins.php' ) );
	}
}

if ( ! function_exists( 'wi_builder_guard_notice' ) ) {
	/**
	 * Der Hinweis nach dem Riegel: je betroffener Seite Titel, ID und Bearbeiten-Link, dazu der
	 * ausdrückliche zweite Klick.
	 *
	 * @return void
	 */
	function wi_builder_guard_notice() {
		if ( empty( $_GET['wi_builder_off'] ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( ! in_array( $pagenow, array( 'plugins.php', 'plugins-network.php' ), true ) ) {
			return;
		}
		$data = get_transient( wi_builder_guard_key() );
		if ( ! is_array( $data ) || empty( $data['report'] ) || ! is_array( $data['report'] ) ) {
			return;
		}
		delete_transient( wi_builder_guard_key() );

		$registry = function_exists( 'webinarignition_builder_runtime_registry' ) ? webinarignition_builder_runtime_registry() : array();

		echo '<div class="notice notice-warning">';
		foreach ( $data['report'] as $builder_id => $found ) {
			$builder_id = (string) $builder_id;
			$label      = isset( $registry[ $builder_id ]['label'] ) ? (string) $registry[ $builder_id ]['label'] : $builder_id;
			$groups     = isset( $found['pages'] ) && is_array( $found['pages'] ) ? $found['pages'] : array();

			echo '<p><strong>';
			echo esc_html(
				sprintf(
					/* translators: %s: page builder name, e.g. Oxygen Builder. */
					_x( 'WebinarIgnition: %s also carries webinar pages.', 'admin_ui', 'webinar-ignition' ),
					$label
				)
			);
			echo '</strong></p>';

			echo '<p>';
			echo esc_html(
				sprintf(
					/* translators: %s: page builder name, e.g. Oxygen Builder. */
					_x(
						'These webinar pages keep their webinar form in %s, not in their own content:',
						'admin_ui',
						'webinar-ignition'
					),
					$label
				)
			);
			echo '</p>';

			echo '<ul style="list-style:disc;margin-left:1.8em">';
			foreach ( $groups as $campaign_id => $pages ) {
				echo '<li><strong>' . esc_html( wi_builder_guard_campaign_title( (int) $campaign_id ) ) . '</strong>';
				echo '<ul style="list-style:circle;margin-left:1.4em">';
				foreach ( (array) $pages as $page ) {
					$page_id = isset( $page['id'] ) ? (int) $page['id'] : 0;
					$edit    = $page_id > 0 ? get_edit_post_link( $page_id, 'raw' ) : '';
					echo '<li>';
					echo esc_html( (string) ( $page['role_label'] ?? '' ) . ': ' . (string) ( $page['title'] ?? '' ) . ' (ID ' . $page_id . ')' );
					if ( '' !== (string) $edit ) {
						echo ' <a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit page', 'webinar-ignition' ) . '</a>';
					}
					echo '</li>';
				}
				echo '</ul></li>';
			}
			echo '</ul>';

			if ( ! empty( $found['capped'] ) ) {
				echo '<p>' . esc_html( _x( 'There are more pages than listed here.', 'admin_ui', 'webinar-ignition' ) ) . '</p>';
			}

			echo '<p>' . esc_html( _x( 'Nothing has been switched off.', 'admin_ui', 'webinar-ignition' ) ) . ' ';

			echo '<a class="button" href="' . esc_url( wi_builder_guard_anyway_url( $data ) ) . '">';
			echo esc_html(
				sprintf(
					/* translators: %s: page builder name, e.g. Oxygen Builder. */
					_x( 'Deactivate %s anyway', 'admin_ui', 'webinar-ignition' ),
					$label
				)
			);
			echo '</a></p>';
		}
		echo '</div>';
	}
}

add_action( 'admin_init', 'wi_builder_guard_maybe_block', 1 );
add_action( 'admin_notices', 'wi_builder_guard_notice' );
add_action( 'network_admin_notices', 'wi_builder_guard_notice' );
