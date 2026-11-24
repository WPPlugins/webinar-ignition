<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'wi_optin_bullet' ) ) {
	/**
	 * Green check that opens a benefit line, from the icon set that ships with the plugin.
	 *
	 * This screen is the very first thing a new user sees, so it degrades to a plain
	 * bullet rather than risking a fatal if the icon helper is ever missing.
	 *
	 * @return string
	 */
	function wi_optin_bullet() {
		return function_exists( 'wi_icon_bullet' ) ? wi_icon_bullet() : '&bull; ';
	}
}

if ( ! function_exists( 'wi_optin_button_label' ) ) {
	/**
	 * Button labels still carry their historic emoji inside the translatable string —
	 * changing the msgid would orphan the translations in all bundled languages. The
	 * emoji is dropped here on the way out instead. Freemius' own stylesheet already
	 * appends an arrow to the primary button, so nothing is lost visually.
	 *
	 * @param string $label Translated label.
	 * @return string
	 */
	function wi_optin_button_label( $label ) {
		return function_exists( 'wi_strip_emoji' ) ? wi_strip_emoji( $label ) : (string) $label;
	}
}

if ( ! function_exists( 'wi_optin_ab_is_disabled' ) ) {
	function wi_optin_ab_is_disabled() {
		return defined( 'WI_OPTIN_AB_DISABLED' ) && WI_OPTIN_AB_DISABLED;
	}
}

if ( ! function_exists( 'wi_optin_ab_new_variants' ) ) {
	/**
	 * Die drei Einladungen A, B, C (20.11.2026).
	 *
	 * Kennung und Anzeige sind getrennt: `handlung` heisst im Test A, `nutzen` heisst B,
	 * `mini` heisst C. Der Empfaenger zeigt A, B, C vor der 1. Ziehung.
	 *
	 * @return string[]
	 */
	function wi_optin_ab_new_variants() {
		return array( 'handlung', 'nutzen', 'mini' );
	}
}

if ( ! function_exists( 'wi_optin_ab_live_variants' ) ) {
	/**
	 * Die 13 Fassungen 1 bis 13 in der Nummerierung des Empfaengers
	 * (`live-mu-plugins/wi-optin-ab-receiver.mu.php`).
	 *
	 * @return string[]
	 */
	function wi_optin_ab_live_variants() {
		return array( 'current', 'default', 'tobias', 'kreativ', 'proof', 'quick', 'anchor', 'coupon', 'suggestive', 'weiter', 'inklusive', 'sicherheit', 'success' );
	}
}

if ( ! function_exists( 'wi_optin_ab_variants' ) ) {
	function wi_optin_ab_variants() {
		// Die drei alten 4.27.4-Fassungen bleiben in der Liste, damit eine gespeicherte
		// Ziehung gueltig bleibt und eine bestehende Installation ihren Text behaelt.
		$variants = array_merge(
			wi_optin_ab_new_variants(),
			wi_optin_ab_live_variants(),
			array( 'dienst', 'gegenwert', 'kurz' )
		);
		return array_values( array_intersect( (array) apply_filters( 'wi_optin_ab_variants', $variants ), $variants ) );
	}
}

if ( ! function_exists( 'wi_optin_ab_draw_variant' ) ) {
	/**
	 * Die erste Ziehung: 60 Prozent A, B, C, 40 Prozent die 13 (20.11.2026).
	 *
	 * Gezogen wird nur beim ersten Aufruf je Installation. Eine gespeicherte Kennung wird
	 * nie neu gezogen, sonst wechselte der Text mitten im Test.
	 *
	 * @return string
	 */
	function wi_optin_ab_draw_variant() {
		$accepted = wi_optin_ab_variants();
		$new      = array_values( array_intersect( wi_optin_ab_new_variants(), $accepted ) );
		$live     = array_values( array_intersect( wi_optin_ab_live_variants(), $accepted ) );

		if ( empty( $new ) && empty( $live ) ) {
			return 'handlung';
		}
		if ( empty( $live ) ) {
			return $new[ wp_rand( 0, count( $new ) - 1 ) ];
		}
		if ( empty( $new ) ) {
			return $live[ wp_rand( 0, count( $live ) - 1 ) ];
		}

		$pool = wp_rand( 1, 100 ) <= 60 ? $new : $live;
		return $pool[ wp_rand( 0, count( $pool ) - 1 ) ];
	}
}

if ( ! function_exists( 'wi_optin_ab_preview_variant' ) ) {
	function wi_optin_ab_preview_variant() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || empty( $_GET['wi_optin_ab_variant'] ) ) {
			return '';
		}

		$variant = sanitize_key( wp_unslash( $_GET['wi_optin_ab_variant'] ) );
		return in_array( $variant, wi_optin_ab_variants(), true ) ? $variant : '';
	}
}

if ( ! function_exists( 'wi_optin_ab_get_variant' ) ) {
	function wi_optin_ab_get_variant() {
		$preview_variant = wi_optin_ab_preview_variant();
		if ( '' !== $preview_variant ) {
			return $preview_variant;
		}

		$variants = wi_optin_ab_variants();
		if ( empty( $variants ) ) {
			// 4.27.4 Nachbesserung: der Rueckfall traegt den Rechts-Absatz. Die alte Fassung
			// 'current' lieferte den Freemius-Text ohne ihn, deshalb ist 'dienst' der Rueckfall.
			return 'dienst';
		}

		$stored = sanitize_key( (string) get_option( 'wi_optin_ab_variant', '' ) );
		if ( in_array( $stored, $variants, true ) ) {
			return $stored;
		}

		$variant = wi_optin_ab_draw_variant();
		update_option( 'wi_optin_ab_variant', $variant, false );
		return $variant;
	}
}

if ( ! function_exists( 'wi_optin_ab_iid' ) ) {
	function wi_optin_ab_iid() {
		$iid = sanitize_text_field( (string) get_option( 'wi_optin_ab_iid', '' ) );
		if ( '' !== $iid ) {
			return $iid;
		}

		$iid = function_exists( 'wp_generate_uuid4' ) ? wp_generate_uuid4() : md5( wp_rand() . microtime( true ) );
		add_option( 'wi_optin_ab_iid', $iid, '', false );
		return $iid;
	}
}

if ( ! function_exists( 'wi_optin_ab_endpoint' ) ) {
	function wi_optin_ab_endpoint() {
		$endpoint = defined( 'WI_OPTIN_AB_ENDPOINT' ) ? WI_OPTIN_AB_ENDPOINT : 'https://webinarignition.com/wp-json/wi-ab/v1/hit';
		return esc_url_raw( (string) apply_filters( 'wi_optin_ab_endpoint', $endpoint ) );
	}
}

if ( ! function_exists( 'wi_optin_ab_token' ) ) {
	function wi_optin_ab_token( $variant, $outcome, $iid, $placement ) {
		$salt = defined( 'WI_OPTIN_AB_TOKEN_SALT' ) ? WI_OPTIN_AB_TOKEN_SALT : 'wi-optin-ab-v1';
		return hash_hmac( 'sha256', implode( '|', array( $variant, $outcome, $iid, $placement ) ), $salt );
	}
}

if ( ! function_exists( 'wi_optin_ab_mode' ) ) {
	function wi_optin_ab_mode() {
		if ( function_exists( 'wi_optin_preview_mode' ) ) {
			$preview = wi_optin_preview_mode();
			if ( $preview ) {
				return $preview;
			}
		}

		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'is_plugin_update' ) && $fs->is_plugin_update() ) {
				return 'update';
			}
		}

		return 'fresh';
	}
}

if ( ! function_exists( 'wi_optin_ab_placement' ) ) {
	function wi_optin_ab_placement() {
		if ( ! empty( $_GET['wi_optin_preview'] ) ) {
			return 'preview';
		}

		$fs_action = isset( $_GET['fs_action'] ) ? sanitize_key( wp_unslash( $_GET['fs_action'] ) ) : '';
		if ( false !== strpos( $fs_action, '_reconnect' ) ) {
			return 'menu_reask';
		}

		return 'update' === wi_optin_ab_mode() ? 'update' : 'activation';
	}
}

if ( ! function_exists( 'wi_optin_ab_first_source_read' ) ) {
	/**
	 * Die gespeicherte erste Herkunft dieser Installation (Teil B, 2026-10-02).
	 *
	 * Zwei Quellen, in dieser Reihenfolge:
	 *   1. `wi_first_source` — wurde lokal gemerkt, weil das Opt-in zuerst kam und der Handoff
	 *      (aus dem Chat) danach: der erste Opt-in wird damit RÜCKWIRKEND zuordenbar (Tobias
	 *      2026-10-02).
	 *   2. sonst: noch einmal beim Server fragen — der führt die Herkunft je Installations-Abdruck
	 *      (sha256 der Home-URL) und kann sie auch dann nennen, wenn die Site neu aufgesetzt wurde
	 *      oder die Option verloren ging. Damit steht die Zuordnung auch dann, wenn sie lokal nie
	 *      ankam, und der SERVER ist die eine Quelle (kein zweites Gedächtnis auf der Site).
	 *
	 * @return array{via:string,sk:string} leere Werte = nichts bekannt.
	 */
	function wi_optin_ab_first_source_read() {
		$via = (string) get_option( 'wi_first_source', '' );
		$sk  = (string) get_option( 'wi_first_source_site_key', '' );
		if ( function_exists( 'wi_node_get_site_key' ) ) {
			$derived = (string) wi_node_get_site_key();
			if ( '' !== $derived && '' === $sk ) {
				$sk = $derived;
			}
		}
		if ( '' !== $via ) {
			return array( 'via' => $via, 'sk' => $sk );
		}
		if ( '' === $sk ) {
			return array( 'via' => '', 'sk' => '' );
		}
		$server = (string) apply_filters( 'wi_optin_ab_first_source_server', 'https://mcp.webinarignition.com' );
		if ( '' === $server || 0 !== strpos( $server, 'https://' ) ) {
			return array( 'via' => '', 'sk' => $sk );
		}
		$res = wp_remote_get(
			trailingslashit( $server ) . 'api/funnel/source?sk=' . rawurlencode( $sk ),
			array( 'timeout' => 2 )
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $body ) && ! empty( $body['ok'] ) && ! empty( $body['via'] ) ) {
				$via = sanitize_key( (string) $body['via'] );
			}
		}
		return array( 'via' => $via, 'sk' => $sk );
	}
}

if ( ! function_exists( 'wi_optin_ab_should_track' ) ) {
	function wi_optin_ab_should_track() {
		if ( wi_optin_ab_is_disabled() || ! is_admin() ) {
			return false;
		}

		if ( ! empty( $_GET['wi_optin_preview'] ) && empty( $_GET['wi_optin_ab_track_preview'] ) ) {
			return false;
		}

		return true;
	}
}

if ( ! function_exists( 'wi_optin_ab_payload' ) ) {
	function wi_optin_ab_payload( $outcome, $decision_ms = 0 ) {
		$variant   = wi_optin_ab_get_variant();
		$iid       = wi_optin_ab_iid();
		$placement = wi_optin_ab_placement();
		$outcome   = sanitize_key( $outcome );

		$payload = array(
			'v'   => $variant,
			'o'   => $outcome,
			'm'   => wi_optin_ab_mode(),
			'p'   => $placement,
			'pv'  => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'iid' => $iid,
			'lc'  => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
			't'   => wi_optin_ab_token( $variant, $outcome, $iid, $placement ),
		);

		if ( $decision_ms > 0 ) {
			$payload['dt'] = absint( $decision_ms );
		}

		// Teil B (Tobias 2026-10-02, „Token + Abgleich"): die ERSTE Herkunft mitgeben, wenn diese
		// Installation über die KI (Handoff vom MCP-Server) angekommen ist. Rein additiv — ist
		// nichts gemerkt, bleibt der Aufruf Zeichen für Zeichen wie vorher (kein neues Feld).
		// `via` = Grund („mcp"), `sk` = Installations-Abdruck (sha256 der Home-URL), derselbe Wert
		// wie serverseitig — so ist der Abgleich installationsscharf, ohne Personenbezug.
		if ( function_exists( 'wi_optin_ab_first_source_read' ) ) {
			$first = wi_optin_ab_first_source_read();
			if ( ! empty( $first['via'] ) ) {
				$payload['via'] = sanitize_key( (string) $first['via'] );
				$sk             = preg_replace( '/[^a-z0-9:]/', '', strtolower( (string) $first['sk'] ) );
				if ( '' !== (string) $sk ) {
					$payload['sk'] = substr( (string) $sk, 0, 40 );
				}
			}
		}

		return $payload;
	}
}

if ( ! function_exists( 'wi_optin_ab_first_source_sync' ) ) {
	/**
	 * Diesen Opt-in an den MCP-Server melden (nur Installation + Ereignis, keine Person).
	 *
	 * Warum: der erste Opt-in passiert VOR jeder MCP-Berührung. Erst wenn der Gastgeber danach
	 * im Chat auftaucht und den Handoff öffnet, weiß der Server „diese Installation kam über die
	 * KI". Über den geteilten Installations-Abdruck (`sk`) kann er dann GENAU dieses frühere
	 * Opt-in nachträglich zuordnen — ohne dass die Site etwas über Personen verrät.
	 *
	 * Es wird nur gesendet, wenn ein Abdruck da ist; scheitert es, passiert nichts (§45-Stil:
	 * nichts wird durch ein Scheitern schlechter).
	 *
	 * @param string $outcome impression|skip|connect.
	 * @return void
	 */
	function wi_optin_ab_first_source_sync( $outcome ) {
		$outcome = sanitize_key( (string) $outcome );
		if ( ! in_array( $outcome, array( 'impression', 'skip', 'connect' ), true ) ) {
			return;
		}
		if ( ! function_exists( 'wi_node_get_site_key' ) ) {
			return;
		}
		$sk = preg_replace( '/[^a-z0-9:]/', '', strtolower( (string) wi_node_get_site_key() ) );
		if ( '' === (string) $sk ) {
			return;
		}
		$iid = function_exists( 'wi_optin_ab_iid' ) ? (string) wi_optin_ab_iid() : '';
		$server = (string) apply_filters( 'wi_optin_ab_first_source_server', 'https://mcp.webinarignition.com' );
		if ( '' === $server || 0 !== strpos( $server, 'https://' ) ) {
			return;
		}
		wp_remote_post(
			trailingslashit( $server ) . 'api/funnel/source',
			array(
				'timeout'  => 2,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'sk'      => substr( (string) $sk, 0, 40 ),
						'event'   => 'optin_' . $outcome,
						'iid_hash' => '' !== $iid ? substr( hash( 'sha256', $iid ), 0, 16 ) : '',
						'version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
						'locale'  => function_exists( 'determine_locale' ) ? determine_locale() : get_locale(),
					)
				),
			)
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_count_local' ) ) {
	/**
	 * Increment local Connect/Skip/Impression counter per A/B variant (#A1074).
	 *
	 * @param string $outcome impression|skip|connect.
	 * @return void
	 */
	function wi_optin_ab_count_local( $outcome ) {
		$outcome = sanitize_key( $outcome );
		if ( ! in_array( $outcome, array( 'impression', 'skip', 'connect' ), true ) ) {
			return;
		}

		$variant    = wi_optin_ab_get_variant();
		$iid        = wi_optin_ab_iid();
		$dedupe_key = 'wi_optin_ab_lc_' . md5( $variant . '|' . $outcome . '|' . $iid );
		if ( get_transient( $dedupe_key ) ) {
			return;
		}
		set_transient( $dedupe_key, 1, 120 );

		$stats = get_option( 'wi_optin_ab_local_stats', array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}
		if ( ! isset( $stats[ $variant ] ) || ! is_array( $stats[ $variant ] ) ) {
			$stats[ $variant ] = array(
				'impression' => 0,
				'skip'       => 0,
				'connect'    => 0,
			);
		}
		if ( ! isset( $stats[ $variant ][ $outcome ] ) ) {
			$stats[ $variant ][ $outcome ] = 0;
		}
		$stats[ $variant ][ $outcome ] = absint( $stats[ $variant ][ $outcome ] ) + 1;
		update_option( 'wi_optin_ab_local_stats', $stats, false );
	}
}

if ( ! function_exists( 'wi_optin_ab_get_local_stats' ) ) {
	/**
	 * @return array<string,array<string,int>>
	 */
	function wi_optin_ab_get_local_stats() {
		$stats = get_option( 'wi_optin_ab_local_stats', array() );
		return is_array( $stats ) ? $stats : array();
	}
}

if ( ! function_exists( 'wi_optin_ab_ajax_local' ) ) {
	/**
	 * Admin-AJAX mirror for Freemius connect template beacon (#A1074).
	 *
	 * @return void
	 */
	function wi_optin_ab_ajax_local() {
		check_ajax_referer( 'wi_optin_ab_local', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		$outcome = isset( $_POST['outcome'] ) ? sanitize_key( wp_unslash( $_POST['outcome'] ) ) : '';
		if ( ! in_array( $outcome, array( 'impression', 'skip', 'connect' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		wi_optin_ab_count_local( $outcome );
		if ( 'skip' === $outcome && function_exists( 'wi_optin_momentum_mark_skipped' ) ) {
			wi_optin_momentum_mark_skipped();
		}
		wp_send_json_success();
	}
	add_action( 'wp_ajax_wi_optin_ab_local', 'wi_optin_ab_ajax_local' );
}

if ( ! function_exists( 'wi_optin_ab_send_server' ) ) {
	function wi_optin_ab_send_server( $outcome ) {
		if ( ! wi_optin_ab_should_track() ) {
			return;
		}

		wi_optin_ab_count_local( $outcome );

		// Teil B (2026-10-02): den eigenen Opt-in-Zähler UND die anonyme Kennung (iid) hierher
		// melden. Kommt der Handoff (aus dem Chat) später, findet die Site das Opt-in-Ereignis
		// über den geteilten Installations-Abdruck wieder und trägt die Herkunft RÜCKWIRKEND nach.
		// Fire-and-forget, blockiert nichts; scheitert es, ist alles wie vorher.
		if ( function_exists( 'wi_optin_ab_first_source_sync' ) ) {
			wi_optin_ab_first_source_sync( $outcome );
		}

		$endpoint = wi_optin_ab_endpoint();
		if ( '' === $endpoint ) {
			return;
		}

		wp_remote_post(
			$endpoint,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( wi_optin_ab_payload( $outcome ) ),
			)
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_shell' ) ) {
	function wi_optin_ab_build_shell( $headline_line_1, $headline_line_2, $body ) {
		$head_html = esc_html( $headline_line_1 );
		if ( '' !== (string) $headline_line_2 ) {
			$head_html .= '<br>' . esc_html( $headline_line_2 );
		}
		return
			'<span class="wp-exclude-emoji" style="font-size:1.0em; line-height:1.8; color:#2c3338; display:block;">'
				. '<strong style="font-size:1.25em; display:block; margin-bottom:10px;">'
					. $head_html
				. '</strong>'
				. $body
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_shell_quote' ) ) {
	function wi_optin_ab_build_shell_quote( $quote, $attribution, $body ) {
		return
			'<span class="wp-exclude-emoji" style="font-size:1.0em; line-height:1.8; color:#2c3338; display:block;">'
				. '<strong style="font-size:1.25em; display:block; margin-bottom:10px;">'
					. '<span class="wi-optin-quote" style="display:block;font-weight:700;">' . esc_html( $quote ) . '</span>'
					. '<span class="wi-optin-attribution" style="display:block;margin-top:8px;font-size:13px;line-height:1.5;font-weight:400;color:#646970;">' . esc_html( $attribution ) . '</span>'
				. '</strong>'
				. $body
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_tobias_body' ) ) {
	function wi_optin_ab_build_tobias_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'Say yes, and someone who has built on WordPress since 2014 stands quietly behind you:', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'A clear first step, so you never wonder where to begin', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Your whole setup walked through together, built exactly the way you need it', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Live every week, bring your screen, we go through the tech side by side', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Quiet updates in the background, so your big day never breaks', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Honest tips and tricks, and an offer only when it truly moves you forward', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, and the right help reaches you at the right moment. You can walk away whenever you want.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so every tip fits the way you really work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_tobias_message' ) ) {
	function wi_optin_ab_build_tobias_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'With the WebinarIgnition update, you now have a strong partner at your side.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Your webinar, your creativity.', 'admin_marketing', 'webinar-ignition' ),
			'update' === $mode ? _x( 'You design your webinar, we sit beside you if something snags.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Our part: everything that brings you live.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_tobias_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_kreativ_body' ) ) {
	function wi_optin_ab_build_kreativ_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'One yes, and someone who has worked with WordPress since 2014 is on your side, whether you are just starting out or leveling up something creative.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, shares a little anonymous usage data, and you can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_kreativ_message' ) ) {
	function wi_optin_ab_build_kreativ_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'New tools, your way. We sit beside you if something snags.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Your webinar, your way. We sit beside you if something snags.', 'admin_marketing', 'webinar-ignition' ),
			'',
			wi_optin_ab_build_kreativ_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_proof_body' ) ) {
	function wi_optin_ab_build_proof_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( "I have built on WordPress since 2014, so you don't have to learn it the hard way:", 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'Felix went live to 600 people in German and English at once, we built it together', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( "Viktor in Spain has run press-launch webinars in eight languages for over four years, presenting a bike maker's new models season after season", 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Your webinar can run just as smoothly, whatever the size, whatever the language', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Live help every week, plus quiet updates so nothing breaks on the day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'Say yes, and you put that experience on your side.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, and the right help reaches you at the right moment. Leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so every tip fits how you really work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_proof_message' ) ) {
	function wi_optin_ab_build_proof_message( $mode ) {
		if ( 'update' === $mode ) {
			return wi_optin_ab_build_shell(
				_x( 'WebinarIgnition is now easier and faster.', 'admin_marketing', 'webinar-ignition' ),
				_x( 'That experience is now on your side.', 'admin_marketing', 'webinar-ignition' ),
				wi_optin_ab_build_proof_body()
			);
		}

		return wi_optin_ab_build_shell_quote(
			_x( '600 people. Two languages. 100 live questions, and finally I could stay calm, because it just works.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'Felix from Hamburg', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_proof_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_quick_body' ) ) {
	function wi_optin_ab_build_quick_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'One yes, and someone who has worked with WordPress since 2014 walks the setup through with you, step by step, so you go live without the tech getting in the way.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, shares a little anonymous usage data, you can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_quick_message' ) ) {
	function wi_optin_ab_build_quick_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'Your next webinar goes live this week.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Your first webinar goes live this week.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'I am your safety anchor.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_quick_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_anchor_body' ) ) {
	function wi_optin_ab_build_anchor_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( "I've worked with WordPress since 2014, and behind everything I do is a weekly live masterclass. Say yes, and you are in:", 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'A weekly live session, beginner or pro, strong on content or shaky on tech, every level is welcome', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Come with a half-finished idea and a dozen questions, or just watch quietly until you are ready', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'When your webinar finally stands, we look at it together, what works and what to fix in twenty minutes', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Content, tech, and the nerves before you go live, we get there as a community, not a sales call', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Security and feature updates, so nothing quietly breaks before your big day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'Say yes, and you get the help, not just the plugin.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, so the right help reaches you at the right moment. You can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so the help really fits how you work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_anchor_message' ) ) {
	function wi_optin_ab_build_anchor_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'WebinarIgnition is now easier and faster.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Your webinar goes live on your own site, with your name on it.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'Each week you sit with other hosts at the same stage as you.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_anchor_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_coupon_body' ) ) {
	function wi_optin_ab_build_coupon_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( "I've worked with WordPress since 2014, and I'd rather help you than push you. Say yes, and you get:", 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'A fair starter discount, just reply and ask, I hand it to you personally, no hoops', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'A weekly live masterclass, beginner or pro, content, tech, and the nerves before you go live', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Your setup walked through with you, the way you actually need it', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Security and feature updates, so nothing quietly breaks before your big day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'Say yes, and the discount is one short message away.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, so the right help reaches you at the right moment. You can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so the help really fits how you work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_coupon_message' ) ) {
	function wi_optin_ab_build_coupon_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'WebinarIgnition is now easier and faster.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Your webinar goes live on your own site.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'Say yes, and just ask me for a fair starter discount.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_coupon_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_suggestive_body' ) ) {
	function wi_optin_ab_build_suggestive_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'Say yes, and someone who has built on WordPress since 2014 helps your webinar turn visitors into customers:', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'Faster, from idea to a finished webinar in minutes, not weeks', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Easier, the tech runs in the background, you persuade and it sells', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Better results, more sign-ups, more people stay until the offer, more customers at the end', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'A weekly live session whenever you need help', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Security and feature updates, so nothing breaks quietly on the big day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, so the right help reaches you at the right moment. You can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so the help really fits how you work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_suggestive_message' ) ) {
	function wi_optin_ab_build_suggestive_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'WebinarIgnition is now easier and faster.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Turn website visitors into customers, faster, easier, and with better results, using webinars.', 'admin_marketing', 'webinar-ignition' ),
			'update' === $mode ? _x( 'Say yes, and get the most out of your visitors.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Say yes, and the right help reaches you exactly when you need it.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_suggestive_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_inklusive_body' ) ) {
	function wi_optin_ab_build_inklusive_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'Say yes, and someone who has built on WordPress since 2014 stands behind you:', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'Weekly live sessions, bring your questions, we set it up together', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Your setup walked through with you, built the way you actually need it', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Short, well-timed tips, exactly what matters before your next webinar', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Security and feature updates, so nothing quietly breaks on the big day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Honest offers, only when they truly move you forward', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'One click connects your site, so the right help reaches you at the right moment. You can leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:4px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'A little anonymous usage data comes along, so the help really fits how you work. Opt out anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_inklusive_message' ) ) {
	function wi_optin_ab_build_inklusive_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'WebinarIgnition is now easier and faster.', 'admin_marketing', 'webinar-ignition' ) : _x( 'If you want to use WebinarIgnition more easily and more successfully, use my included support.', 'admin_marketing', 'webinar-ignition' ),
			'update' === $mode ? _x( 'Use my included support.', 'admin_marketing', 'webinar-ignition' ) : '',
			wi_optin_ab_build_inklusive_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_success_body' ) ) {
	function wi_optin_ab_build_success_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'Turn visitors into customers faster, with AI help that shows up when you need it:', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-left:4px; line-height:2;">'
				. wi_optin_bullet() . esc_html_x( 'Finished webinar in minutes, not weeks', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Tech runs in the background while you persuade and sell', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Weekly live help whenever you get stuck', 'admin_marketing', 'webinar-ignition' ) . '<br>'
				. wi_optin_bullet() . esc_html_x( 'Security and feature updates before the big day', 'admin_marketing', 'webinar-ignition' ) . '<br>'
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'Usage insights = product activity only, no participant data. Leave anytime.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_success_message' ) ) {
	function wi_optin_ab_build_success_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'Your next webinar can convert more visitors.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Unlock your webinar success path.', 'admin_marketing', 'webinar-ignition' ),
			'update' === $mode ? _x( 'Opt in and get help timed to how you build.', 'admin_marketing', 'webinar-ignition' ) : _x( 'Say yes, and the right help reaches you exactly when you need it.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_success_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_sicherheit_body' ) ) {
	function wi_optin_ab_build_sicherheit_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'You might wonder why we ask for that one confirmation: your account, your invoices, your license — that is your space. We open it only once you confirm it is really you.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
				. esc_html_x( 'Without it: license key, yes — account, no. One click in your inbox, and it is all there. Your call.', 'admin_marketing', 'webinar-ignition' )
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_sicherheit_message' ) ) {
	function wi_optin_ab_build_sicherheit_message( $mode ) {
		return wi_optin_ab_build_shell(
			'update' === $mode ? _x( 'Your account, now in one place.', 'admin_marketing', 'webinar-ignition' ) : _x( 'One click, and your account is yours.', 'admin_marketing', 'webinar-ignition' ),
			'',
			wi_optin_ab_build_sicherheit_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_legal_line' ) ) {
	/**
	 * The one legal paragraph every live opt-in version carries (Tobias 2026-11-09).
	 *
	 * Own paragraph, two links: terms and privacy policy. Both addresses were checked
	 * on 2026-11-09 and answer with 200.
	 *
	 * @return string HTML span, already escaped except the two link tags.
	 */
	function wi_optin_ab_build_legal_line() {
		$terms = '<a href="https://webinarignition.com/terms" target="_blank" rel="noopener noreferrer">'
			. esc_html_x( 'terms', 'admin_marketing', 'webinar-ignition' )
			. '</a>';
		$privacy = '<a href="https://webinarignition.com/privacy-policy-agreement/" target="_blank" rel="noopener noreferrer">'
			. esc_html_x( 'privacy policy', 'admin_marketing', 'webinar-ignition' )
			. '</a>';

		// 20.11.2026: wer Freemius ist, steht einmal davor, mit derselben Fassung wie im Satz
		// bei `site_pending` (wi_optin_freemius_note). Danach der Rechtsabsatz ohne das alte
		// "(USA)", damit dieselbe Tatsache nicht zweimal dasteht.
		$freemius_note = function_exists( 'wi_optin_freemius_note' ) ? wi_optin_freemius_note() : '';
		// 20.11.2026 (Tobias): was mitreist, ist eine Rechtsangabe und gilt fuer jede Fassung.
		// Der Satz stand nur in der Punktliste von C und wird hier unveraendert verschoben,
		// damit A und B ihn auch tragen.
		$text          = '' !== $freemius_note ? esc_html( $freemius_note ) . ' ' : '';
		$text         .= esc_html( __( 'Your site address, the plugin version and your installation number go to our service. With a licence, its key travels too, for the licence check.', 'webinar-ignition' ) ) . ' ';
		$text         .= sprintf(
			/* translators: 1: link to terms, 2: link to privacy policy */
			esc_html_x( 'The connection runs through Freemius and our service, and what you write in the assistant goes to an AI provider to be answered. You can disconnect your site anytime in your account. Our %1$s and %2$s apply.', 'admin_marketing', 'webinar-ignition' ),
			$terms,
			$privacy
		);

		return '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">' . $text . '</span>';
	}
}

if ( ! function_exists( 'wi_optin_connect_legal_line' ) ) {
	/**
	 * Die eine Stelle fuer den Rechtsabsatz der Verbinden-Karte (Tobias 2026-11-21).
	 *
	 * Karte, Panel, Leiste und Popup ziehen denselben Satz von hier, damit der Host nicht
	 * zwei Fassungen derselben Rechtsangabe liest. Kein Kasten, kein Stil: der Aufrufer
	 * setzt das Element drumherum. Zwei Links, beide Adressen am 2026-11-09 mit 200 geprueft.
	 *
	 * @return string Unescaped text mit zwei fertigen Link-Tags, der Aufrufer escaped oder
	 *                setzt ihn als HTML in seinen Kasten.
	 */
	function wi_optin_connect_legal_line() {
		$terms = '<a href="https://webinarignition.com/terms" target="_blank" rel="noopener noreferrer">'
			. esc_html_x( 'terms', 'admin_marketing', 'webinar-ignition' )
			. '</a>';
		$privacy = '<a href="https://webinarignition.com/privacy-policy-agreement/" target="_blank" rel="noopener noreferrer">'
			. esc_html_x( 'privacy policy', 'admin_marketing', 'webinar-ignition' )
			. '</a>';

		return sprintf(
			/* translators: 1: link to terms, 2: link to privacy policy */
			esc_html__( 'Our %1$s and %2$s apply. Your site address, the plugin version and the installation number go to our service; with a licence, the key travels too. What you write in the assistant goes to an AI provider.', 'webinar-ignition' ),
			$terms,
			$privacy
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_dienst_body' ) ) {
	function wi_optin_ab_build_dienst_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'The assistant helps you build, it suggests, you decide.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'It runs on our servers for that, your site connects once. We send you a note when we fixed something or a step is stuck, plus usage signals from this site, never participant data.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. wi_optin_ab_build_legal_line();
	}
}

if ( ! function_exists( 'wi_optin_ab_build_dienst_message' ) ) {
	function wi_optin_ab_build_dienst_message( $mode ) {
		return wi_optin_ab_build_shell(
			_x( 'Your assistant needs one connection.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'Then it gets to work for you.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_dienst_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_gegenwert_body' ) ) {
	function wi_optin_ab_build_gegenwert_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'Tell the assistant what you want, it builds with you, faster than alone.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'Here is what that connection buys you: it runs on our servers, your site connects once. We send you a note when we fixed something or a step is stuck, plus usage signals from this site, never participant data.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. wi_optin_ab_build_legal_line();
	}
}

if ( ! function_exists( 'wi_optin_ab_build_gegenwert_message' ) ) {
	function wi_optin_ab_build_gegenwert_message( $mode ) {
		return wi_optin_ab_build_shell(
			_x( 'More speed for your webinar.', 'admin_marketing', 'webinar-ignition' ),
			_x( 'One connection, a lot of result.', 'admin_marketing', 'webinar-ignition' ),
			wi_optin_ab_build_gegenwert_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_kurz_body' ) ) {
	function wi_optin_ab_build_kurz_body() {
		return
			'<span style="display:block; margin-bottom:6px;">'
				. esc_html_x( 'The assistant helps you build.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. '<span style="display:block; margin-top:10px;">'
				. esc_html_x( 'You decide, it suggests and sets things up. It runs on our servers for that, your site connects once. We send a note for fixes or stuck steps, plus usage signals from this site, never participant data.', 'admin_marketing', 'webinar-ignition' )
			. '</span>'
			. wi_optin_ab_build_legal_line();
	}
}

if ( ! function_exists( 'wi_optin_ab_build_kurz_message' ) ) {
	function wi_optin_ab_build_kurz_message( $mode ) {
		return wi_optin_ab_build_shell(
			_x( 'Connect the assistant?', 'admin_marketing', 'webinar-ignition' ),
			'',
			wi_optin_ab_build_kurz_body()
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_build_point_list' ) ) {
	/**
	 * Eine Liste mit Haken, eine Zeile je Punkt (A, B, C, 20.11.2026).
	 *
	 * @param string[] $points Bereits uebersetzte Texte.
	 * @return string HTML, escaped bis auf den Haken.
	 */
	function wi_optin_ab_build_point_list( $points ) {
		$html = '<span style="display:block; margin-left:4px; line-height:2;">';
		foreach ( (array) $points as $point ) {
			$html .= wi_optin_bullet() . esc_html( (string) $point ) . '<br>';
		}
		return $html . '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_build_abc_body' ) ) {
	/**
	 * Rumpf der drei neuen Einladungen: ein Satz, die Punkte, der Rechtsabsatz.
	 *
	 * @param string   $sentence Leer, wenn die Fassung ohne Satz beginnt (C).
	 * @param string[] $points   Bereits uebersetzte Texte.
	 * @return string
	 */
	function wi_optin_ab_build_abc_body( $sentence, $points ) {
		$html = '';
		if ( '' !== (string) $sentence ) {
			$html .= '<span style="display:block; margin-bottom:6px;">' . esc_html( (string) $sentence ) . '</span>';
		}
		$html .= wi_optin_ab_build_point_list( $points );
		return $html . wi_optin_ab_build_legal_line();
	}
}

if ( ! function_exists( 'wi_optin_ab_build_abc_message' ) ) {
	/**
	 * Die sechs Fassungen von A, B und C: je eine fuer Neuinstallation und Update.
	 *
	 * Quelle ist der Abschnitt "Endfassung A, B, C nach Lektor" in
	 * `~/.opencode/plan/opt-in.md`. Englisch ist der Schluessel, die Uebersetzung kommt
	 * ueber POT und die `.mo`.
	 *
	 * @param string $variant handlung | nutzen | mini.
	 * @param string $mode    fresh | update.
	 * @return string
	 */
	function wi_optin_ab_build_abc_message( $variant, $mode ) {
		$update = 'update' === $mode;

		if ( 'handlung' === $variant ) {
			$title    = $update
				? __( 'The update is in place. Here is what the click sets off.', 'webinar-ignition' )
				: __( 'Three answers first. Then the card, the mail, the click.', 'webinar-ignition' );
			$sentence = $update
				? __( 'After the update the card appears once. This is the order:', 'webinar-ignition' )
				: __( 'You have three answers in the chat before this card, free and without an account.', 'webinar-ignition' );
			$points   = $update
				? array(
					__( 'You fill in your first name and your address on this card.', 'webinar-ignition' ),
					__( 'Connect hands both to Freemius and opens the account.', 'webinar-ignition' ),
					__( 'Freemius sends a mail, one click in it confirms the address.', 'webinar-ignition' ),
					__( 'After that the assistant answers as often as you ask.', 'webinar-ignition' ),
				)
				: array(
					__( 'You type your first name and your address into the card.', 'webinar-ignition' ),
					__( 'The click on connect hands both to Freemius.', 'webinar-ignition' ),
					__( 'Freemius sends a mail, one click in it confirms the address.', 'webinar-ignition' ),
					__( 'From then on the assistant answers without a limit.', 'webinar-ignition' ),
				);
			return wi_optin_ab_build_shell( $title, '', wi_optin_ab_build_abc_body( $sentence, $points ) );
		}

		if ( 'nutzen' === $variant ) {
			$title    = $update
				? __( 'After the update: one card is all you fill in.', 'webinar-ignition' )
				: __( 'The chat asks. One card is all you fill in.', 'webinar-ignition' );
			$sentence = $update
				? __( 'The update brings the card once. The order in short:', 'webinar-ignition' )
				: __( 'The first three answers need no account. After that, the card asks for what the chat cannot hold.', 'webinar-ignition' );
			$points   = $update
				? array(
					__( 'You enter first name and address in the card, nothing else.', 'webinar-ignition' ),
					__( 'Connect sends both to Freemius.', 'webinar-ignition' ),
					__( 'A mail arrives at that address.', 'webinar-ignition' ),
					__( 'One click in it confirms the address.', 'webinar-ignition' ),
					__( 'The account is open, and the assistant answers as often as you ask.', 'webinar-ignition' ),
				)
				: array(
					__( 'You answer in your own words, or take a suggestion next to the question.', 'webinar-ignition' ),
					__( 'If an answer leaves something open, it asks again, right there.', 'webinar-ignition' ),
					__( 'Your answers go into the setup. The card asks only first name and address.', 'webinar-ignition' ),
					__( 'One click on connect sends both to Freemius, and a mail arrives.', 'webinar-ignition' ),
					__( 'One click in the mail confirms the address, and the assistant answers as often as you ask.', 'webinar-ignition' ),
				);
			return wi_optin_ab_build_shell( $title, '', wi_optin_ab_build_abc_body( $sentence, $points ) );
		}

		// 'mini' traegt den Text von C.
		$title  = $update
			? __( 'After the update: what the assistant does, and what travels.', 'webinar-ignition' )
			: __( 'What the assistant does for you, and what travels for it.', 'webinar-ignition' );
		$points = array(
			__( 'It builds the webinar with you in the chat, one question at a time.', 'webinar-ignition' ),
			__( 'You ask what you want to know, and it answers right there.', 'webinar-ignition' ),
			__( 'It writes the texts for your page and your invitation mails.', 'webinar-ignition' ),
			__( 'No form that you fill in field by field.', 'webinar-ignition' ),
			__( 'What you write in the assistant goes to an AI provider, to be answered.', 'webinar-ignition' ),
			__( 'No participant data leaves your site: no lead names, no addresses, no answers from your participants.', 'webinar-ignition' ),
			__( 'In your account you disconnect the site at any time, and the connection stops.', 'webinar-ignition' ),
		);
		return wi_optin_ab_build_shell( $title, '', wi_optin_ab_build_abc_body( '', $points ) );
	}
}

if ( ! function_exists( 'wi_optin_ab_render_connect_message' ) ) {
	function wi_optin_ab_render_connect_message( $message, $mode ) {
		if ( wi_optin_ab_is_disabled() ) {
			return 'update' === $mode && function_exists( 'wi_build_connect_message_on_update' )
				? wi_build_connect_message_on_update()
				: ( function_exists( 'wi_build_connect_message' ) ? wi_build_connect_message() : $message );
		}

		$variant = wi_optin_ab_get_variant();
		// 20.11.2026: die drei neuen Einladungen A, B, C.
		if ( in_array( $variant, wi_optin_ab_new_variants(), true ) ) {
			return wi_optin_ab_build_abc_message( $variant, $mode );
		}
		// 4.27.4 Nachbesserung: 'current' und 'default' bleiben als Namen erhalten, zeigen aber
		// die dienst-Fassung samt Rechts-Absatz. Vorher fiel 'default' auf den Freemius-Text
		// zurueck, und der traegt keinen Rechts-Absatz.
		if ( 'dienst' === $variant || 'current' === $variant || 'default' === $variant ) {
			return wi_optin_ab_build_dienst_message( $mode );
		}
		if ( 'gegenwert' === $variant ) {
			return wi_optin_ab_build_gegenwert_message( $mode );
		}
		if ( 'kurz' === $variant ) {
			return wi_optin_ab_build_kurz_message( $mode );
		}
		if ( 'tobias' === $variant ) {
			return wi_optin_ab_build_tobias_message( $mode );
		}
		if ( 'kreativ' === $variant ) {
			return wi_optin_ab_build_kreativ_message( $mode );
		}
		if ( 'proof' === $variant ) {
			return wi_optin_ab_build_proof_message( $mode );
		}
		if ( 'quick' === $variant ) {
			return wi_optin_ab_build_quick_message( $mode );
		}
		if ( 'anchor' === $variant ) {
			return wi_optin_ab_build_anchor_message( $mode );
		}
		if ( 'coupon' === $variant ) {
			return wi_optin_ab_build_coupon_message( $mode );
		}
		if ( 'suggestive' === $variant ) {
			return wi_optin_ab_build_suggestive_message( $mode );
		}
		// 'weiter' reuses the suggestive copy; only the connect button changes (low-friction "Weiter").
		if ( 'weiter' === $variant ) {
			return wi_optin_ab_build_suggestive_message( $mode );
		}
		if ( 'inklusive' === $variant ) {
			return wi_optin_ab_build_inklusive_message( $mode );
		}
		if ( 'success' === $variant ) {
			return wi_optin_ab_build_success_message( $mode );
		}
		if ( 'sicherheit' === $variant ) {
			return wi_optin_ab_build_sicherheit_message( $mode );
		}

		// Letzter Rueckfall: nie ein Text ohne Rechts-Absatz.
		return wi_optin_ab_build_dienst_message( $mode );
	}
}

if ( ! function_exists( 'wi_optin_ab_buttons' ) ) {
	function wi_optin_ab_buttons( $variant = null ) {
		if ( null === $variant ) {
			$variant = wi_optin_ab_get_variant();
		}

		$map = array(
			'handlung' => array(
				'connect' => __( 'Yes, connect my site', 'webinar-ignition' ),
				'skip'    => __( 'Not now, I\'ll stay without the assistant', 'webinar-ignition' ),
			),
			'nutzen'  => array(
				'connect' => __( 'Yes, take me to the card', 'webinar-ignition' ),
				'skip'    => __( 'Not now, I stay without the assistant', 'webinar-ignition' ),
			),
			'mini'    => array(
				'connect' => __( 'Yes, I read it, connect my site', 'webinar-ignition' ),
				'skip'    => __( 'No thanks, leave my site unconnected', 'webinar-ignition' ),
			),
			'current' => array(
				'connect' => _x( '👉 Yes, I\'m in', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll figure the tech out alone', 'admin_marketing', 'webinar-ignition' ),
			),
			'tobias'  => array(
				'connect' => _x( '👉 Yes, take the tech off my plate', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll handle the tech alone', 'admin_marketing', 'webinar-ignition' ),
			),
			'kreativ' => array(
				'connect' => _x( '👉 Yes, please', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll do the tech myself', 'admin_marketing', 'webinar-ignition' ),
			),
			'proof'   => array(
				'connect' => _x( '👉 Yes, put that experience on my side', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll learn it the hard way', 'admin_marketing', 'webinar-ignition' ),
			),
			'quick'   => array(
				'connect' => _x( '👉 Yes, I\'ll take the anchor', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, maybe later', 'admin_marketing', 'webinar-ignition' ),
			),
			'anchor'  => array(
				'connect' => _x( '👉 Yes, let me into the masterclass', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll go it alone', 'admin_marketing', 'webinar-ignition' ),
			),
			'coupon'  => array(
				'connect' => _x( '👉 Yes, and send my discount', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll skip the discount', 'admin_marketing', 'webinar-ignition' ),
			),
			'suggestive' => array(
				'connect' => _x( '👉 Yes, turn visitors into customers', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, not right now', 'admin_marketing', 'webinar-ignition' ),
			),
			'weiter'  => array(
				'connect' => _x( '👉 Continue', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, not right now', 'admin_marketing', 'webinar-ignition' ),
			),
			'inklusive' => array(
				'connect' => _x( '👉 Yes, I\'ll use the included support', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, I\'ll do it alone', 'admin_marketing', 'webinar-ignition' ),
			),
			'success' => array(
				'connect' => _x( '👉 Yes, unlock my success path', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'Not right now', 'admin_marketing', 'webinar-ignition' ),
			),
			'sicherheit' => array(
				'connect' => _x( '👉 Yes, open my account', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'No thanks, not right now', 'admin_marketing', 'webinar-ignition' ),
			),
			'dienst'  => array(
				'connect' => _x( 'Connect now', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'Without the assistant for now, I can add it anytime', 'admin_marketing', 'webinar-ignition' ),
			),
			'gegenwert' => array(
				'connect' => _x( 'Yes, connect', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'Without the assistant for now, I can add it anytime', 'admin_marketing', 'webinar-ignition' ),
			),
			'kurz'    => array(
				'connect' => _x( 'Connect', 'admin_marketing', 'webinar-ignition' ),
				'skip'    => _x( 'Without the assistant for now, I can add it anytime', 'admin_marketing', 'webinar-ignition' ),
			),
		);

		if ( ! isset( $map[ $variant ] ) ) {
			return array();
		}

		return array_map( 'wi_optin_button_label', $map[ $variant ] );
	}
}

if ( ! function_exists( 'wi_optin_ab_template_config' ) ) {
	function wi_optin_ab_template_config() {
		$base   = wi_optin_ab_payload( 'impression' );
		$tokens = array();
		foreach ( array( 'impression', 'skip', 'connect' ) as $outcome ) {
			$tokens[ $outcome ] = wi_optin_ab_token( $base['v'], $outcome, $base['iid'], $base['p'] );
		}

		unset( $base['o'], $base['t'] );

		return array(
			'endpoint' => wi_optin_ab_endpoint(),
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'wi_optin_ab_local' ),
			'action'   => 'wi_optin_ab_local',
			'base'     => $base,
			'tokens'   => $tokens,
			'delay'    => defined( 'WI_OPTIN_AB_IMPRESSION_DELAY_MS' ) ? absint( WI_OPTIN_AB_IMPRESSION_DELAY_MS ) : 30000,
		);
	}
}

if ( ! function_exists( 'wi_optin_ab_inject_connect_template' ) ) {
	function wi_optin_ab_inject_connect_template( $html ) {
		if ( ! wi_optin_ab_should_track() ) {
			return $html;
		}

		$config = wi_optin_ab_template_config();
		if ( empty( $config['endpoint'] ) && empty( $config['ajaxUrl'] ) ) {
			return $html;
		}

		$script = '<script id="wi-optin-ab-beacon">(function(){'
			. 'var cfg=' . wp_json_encode( $config ) . ';'
			. 'if(!cfg||!cfg.base||!cfg.tokens){return;}'
			. 'var root=document.getElementById("fs_connect");'
			. 'if(!root||root.className.indexOf("require-license-key")!==-1){return;}'
			. 'var opened=Date.now(),sent={},delay=parseInt(cfg.delay,10)||30000,remaining=delay,timer=null,visibleSince=Date.now();'
			. 'function payload(outcome){var p={};Object.keys(cfg.base).forEach(function(k){p[k]=cfg.base[k];});p.o=outcome;p.t=cfg.tokens[outcome]||"";if(outcome==="skip"||outcome==="connect"){p.dt=Math.max(0,Date.now()-opened);}return p;}'
			. 'function sendLocal(outcome){if(!cfg.ajaxUrl||!cfg.nonce){return;}var fd=new FormData();fd.append("action",cfg.action||"wi_optin_ab_local");fd.append("nonce",cfg.nonce);fd.append("outcome",outcome);if(navigator.sendBeacon){try{navigator.sendBeacon(cfg.ajaxUrl,fd);return;}catch(e){}}if(window.fetch){try{fetch(cfg.ajaxUrl,{method:"POST",body:fd,credentials:"same-origin",keepalive:true});}catch(e){}}}'
			. 'function send(outcome){if(sent[outcome]){return;}sent[outcome]=true;sendLocal(outcome);if(!cfg.endpoint){return;}var body=JSON.stringify(payload(outcome));if(navigator.sendBeacon){try{navigator.sendBeacon(cfg.endpoint,new Blob([body],{type:"application/json"}));return;}catch(e){}}if(window.fetch){try{fetch(cfg.endpoint,{method:"POST",headers:{"Content-Type":"application/json"},body:body,keepalive:true,credentials:"omit"});}catch(e){}}}'
			. 'function impression(){send("impression");}'
			. 'function startTimer(){if(sent.impression){return;}visibleSince=Date.now();timer=window.setTimeout(impression,remaining);}'
			. 'function stopTimer(){if(timer){window.clearTimeout(timer);timer=null;}remaining=Math.max(0,remaining-(Date.now()-visibleSince));}'
			. 'document.addEventListener("visibilitychange",function(){if(document.hidden){stopTimer();}else{startTimer();}});'
			. 'root.addEventListener("click",function(e){var skip=e.target&&e.target.closest?e.target.closest("#skip_activation"):null;if(skip){impression();send("skip");}},true);'
			. 'root.addEventListener("submit",function(e){var form=e.target;if(form&&form.closest&&form.closest("#fs_connect .fs-actions")){impression();send("connect");}},true);'
			. 'startTimer();'
		. '})();</script>';

		return $html . $script;
	}
}

if ( ! function_exists( 'wi_optin_ab_track_freemius_connected' ) ) {
	function wi_optin_ab_track_freemius_connected() {
		wi_optin_ab_send_server( 'connect' );
	}
}

if ( ! function_exists( 'wi_optin_ab_register_freemius_hooks' ) ) {
	function wi_optin_ab_register_freemius_hooks() {
		static $registered = false;
		if ( $registered || ! function_exists( 'webinarignition_fs' ) ) {
			return;
		}

		$registered = true;
		webinarignition_fs()->add_filter( 'templates/connect.php', 'wi_optin_ab_inject_connect_template', 10, 1 );
		webinarignition_fs()->add_action( 'after_account_connection', 'wi_optin_ab_track_freemius_connected', 20, 2 );
	}
}

add_action( 'webinarignition_fs_loaded', 'wi_optin_ab_register_freemius_hooks' );
add_action( 'init', 'wi_optin_ab_register_freemius_hooks', 25 );

if ( ! function_exists( 'wi_optin_ab_preview_box_request' ) ) {
	function wi_optin_ab_preview_box_request() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) || empty( $_GET['wi_optin_preview_box'] ) ) {
			return false;
		}

		return function_exists( 'wi_optin_preview_mode' ) ? wi_optin_preview_mode() : false;
	}
}

if ( ! function_exists( 'wi_optin_ab_freemius_default_message' ) ) {
	/**
	 * Reproduces the genuine Freemius default opt-in message that ships in every SDK
	 * (see vendor/freemius/templates/connect.php). Returns '' if the SDK text helpers
	 * are unavailable, so the caller can fall back.
	 */
	function wi_optin_ab_freemius_default_message( $mode ) {
		if ( ! function_exists( 'fs_text_inline' ) || ! function_exists( 'webinarignition_fs' ) ) {
			return '';
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) ) {
			return '';
		}
		$slug   = 'webinar-ignition';
		$module = method_exists( $fs, 'get_module_label' ) ? $fs->get_module_label( true ) : 'plugin';

		if ( 'update' === $mode ) {
			$body  = esc_html( sprintf( fs_text_inline( 'We have introduced this opt-in so you never miss an important update and help us make the %s more compatible with your site and better at doing what you need it to.', 'connect-message_on-update_why' ), $module ) );
			$body .= '<br><br>' . esc_html( fs_text_inline( 'Opt in to get email notifications for security & feature updates, educational content, and occasional offers, and to share some basic WordPress environment info.', 'connect-message_on-update', $slug ) );
		} else {
			$body = esc_html( sprintf( fs_text_inline( 'Opt in to get email notifications for security & feature updates, educational content, and occasional offers, and to share some basic WordPress environment info. This will help us make the %s more compatible with your site and better at doing what you need it to.', 'connect-message', $slug ), $module ) );
		}

		return $body;
	}
}

if ( ! function_exists( 'wi_optin_ab_default_preview_message' ) ) {
	function wi_optin_ab_default_preview_message( $mode ) {
		$greeting = '';
		if ( function_exists( 'fs_text_x_inline' ) ) {
			$user       = wp_get_current_user();
			$first_name = $user ? ( $user->first_name ? $user->first_name : $user->display_name ) : '';
			$greeting   = sprintf( fs_text_x_inline( 'Hey %s,', 'greeting', 'hey-x', 'webinar-ignition' ), $first_name );
		}
		if ( '' === $greeting ) {
			$greeting = 'update' === $mode ? __( 'Thanks for updating WebinarIgnition.', 'webinar-ignition' ) : __( 'Hey there,', 'webinar-ignition' );
		}

		$freemius_body = wi_optin_ab_freemius_default_message( $mode );
		if ( '' === $freemius_body ) {
			if ( 'update' === $mode ) {
				$freemius_body = esc_html_x( 'We introduced this opt-in so you never miss an important update and can help us improve WebinarIgnition. Opt in to get email notifications for security and feature updates, educational content, and occasional offers, and to share some basic WordPress environment info. This will help you improve compatibility with your website and focus on what you need for a successful webinar.', 'admin_marketing', 'webinar-ignition' );
			} else {
				$freemius_body = esc_html_x( 'Opt in to get email notifications for security and feature updates, educational content, and occasional offers, and to share some basic WordPress environment info. This will help you improve compatibility with your website and focus on what you need for a successful webinar.', 'admin_marketing', 'webinar-ignition' );
			}
		}

		return
			'<span class="wp-exclude-emoji" style="font-size:1.0em; line-height:1.8; color:#2c3338; display:block;">'
				. '<strong style="font-size:1.25em; display:block; margin-bottom:10px;">' . esc_html( $greeting ) . '</strong>'
				. '<span style="display:block;">' . $freemius_body . '</span>'
				. '<span style="display:block; margin-top:10px; font-size:0.9em; color:#666;">'
					. esc_html__( 'This is the genuine Freemius default text, shown here as the neutral control. On the real connect screen Freemius also lists the standard permissions (security & feature updates, non-sensitive diagnostic data).', 'webinar-ignition' )
				. '</span>'
			. '</span>';
	}
}

if ( ! function_exists( 'wi_optin_ab_render_preview_box' ) ) {
	function wi_optin_ab_render_preview_box() {
		$mode = wi_optin_ab_preview_box_request();
		if ( ! $mode ) {
			return;
		}

		$variant = wi_optin_ab_get_variant();
		$message = 'default' === $variant ? wi_optin_ab_default_preview_message( $mode ) : wi_optin_ab_render_connect_message( '', $mode );
		$buttons = wi_optin_ab_buttons( $variant );
		if ( empty( $buttons ) ) {
			$buttons = array(
				'connect' => __( 'Allow & Continue', 'webinar-ignition' ),
				'skip'    => __( 'Skip', 'webinar-ignition' ),
			);
		}

		global $title, $hook_suffix, $parent_file;
		$title       = __( 'WI Opt-in Preview', 'webinar-ignition' );
		$hook_suffix = 'toplevel_page_webinarignition-dashboard';
		$parent_file = 'webinarignition-dashboard';
		require_once ABSPATH . 'wp-admin/admin-header.php';
		?>
		<div class="wrap wi-optin-preview-box-wrap">
			<h1><?php esc_html_e( 'WI Opt-in Preview', 'webinar-ignition' ); ?></h1>
			<p><?php esc_html_e( 'Safe preview only. No Freemius status is changed, no opt-in is sent, and preview tracking stays off.', 'webinar-ignition' ); ?></p>
			<div id="fs_connect" class="wi-optin-preview-box">
				<div class="wi-optin-preview-card">
					<div class="wi-optin-preview-icon">WI</div>
					<?php echo wi_kses_icons( $message ); ?>
					<div class="wi-optin-preview-actions">
						<a class="wi-optin-preview-skip" href="#" onclick="return false;"><?php echo esc_html( $buttons['skip'] ); ?></a>
						<a class="button button-primary button-hero wi-optin-preview-connect" href="#" onclick="return false;"><?php echo esc_html( $buttons['connect'] ); ?></a>
					</div>
					<p class="description wi-optin-preview-note"><?php esc_html_e( 'Preview buttons are disabled on purpose.', 'webinar-ignition' ); ?></p>
				</div>
			</div>
		</div>
		<style>
			.wi-optin-preview-box{max-width:760px;margin:24px 0 0;background:#f0f0f1;padding:30px}
			.wi-optin-preview-card{background:#fff;border:1px solid #dcdcde;box-shadow:0 1px 2px rgba(0,0,0,.08);padding:34px 38px;text-align:left}
			.wi-optin-preview-icon{width:72px;height:72px;border-radius:50%;background:#2271b1;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;margin:-68px auto 24px;border:4px solid #fff;box-shadow:0 1px 2px rgba(0,0,0,.15)}
			.wi-optin-preview-actions{display:flex;gap:16px;align-items:center;justify-content:flex-end;border-top:1px solid #dcdcde;margin:28px -38px 0;padding:18px 38px 0}
			.wi-optin-preview-actions .wi-optin-preview-skip{color:#999;font-size:.9em;text-decoration:underline}
			.wi-optin-preview-actions .wi-optin-preview-connect{font-weight:700;background:#1a7f37;border-color:#15692e;color:#fff;text-shadow:none}
			.wi-optin-preview-actions .wi-optin-preview-connect:hover,.wi-optin-preview-actions .wi-optin-preview-connect:focus{background:#15692e;border-color:#115424;color:#fff}
			.wi-optin-preview-note{text-align:center;margin:12px 0 0}
			@media (max-width:600px){.wi-optin-preview-box{padding:18px}.wi-optin-preview-card{padding:28px 20px}.wi-optin-preview-actions{margin-left:-20px;margin-right:-20px;padding-left:20px;padding-right:20px;flex-direction:column-reverse;align-items:stretch}.wi-optin-preview-actions .wi-optin-preview-connect{display:block;text-align:center}.wi-optin-preview-actions .wi-optin-preview-skip{text-align:center}}
		</style>
		<?php
		require_once ABSPATH . 'wp-admin/admin-footer.php';
		exit;
	}
}
add_action( 'admin_init', 'wi_optin_ab_render_preview_box', 1 );
