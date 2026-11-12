<?php
/**
 * Short tracking links with automatic UTM.
 *
 * A short link (https://host/<code>) redirects to a campaign's registration page with UTM
 * parameters and counts the click server-side, so the click survives script blockers and DNT.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_short_link_table' ) ) {
	/**
	 * @return string
	 */
	function wi_short_link_table() {
		global $wpdb;
		return $wpdb->prefix . 'wi_short_links';
	}
}

if ( ! function_exists( 'wi_short_link_channel_map' ) ) {
	/**
	 * @return array<string,array<int,string>> channel key => array( source, medium, code ).
	 */
	function wi_short_link_channel_map() {
		return array(
			'list'      => array( 'email', 'email', 'em' ),
			'personal'  => array( 'personal', 'message', 'msg' ),
			'facebook'  => array( 'facebook', 'social', 'fb' ),
			'whatsapp'  => array( 'whatsapp', 'social', 'wa' ),
			'instagram' => array( 'instagram', 'social', 'ig' ),
			'linkedin'  => array( 'linkedin', 'social', 'li' ),
			'telegram'  => array( 'telegram', 'social', 'tg' ),
			'youtube'   => array( 'youtube', 'social', 'yt' ),
		);
	}
}

if ( ! function_exists( 'wi_short_link_channel_spec' ) ) {
	/**
	 * Resolve a channel (built-in key or custom name) to source/medium/code.
	 *
	 * @param string $channel Raw channel value.
	 * @return array{key:string,source:string,medium:string,code:string}
	 */
	function wi_short_link_channel_spec( $channel ) {
		$channel = is_string( $channel ) ? strtolower( trim( $channel ) ) : '';
		if ( '' === $channel ) {
			$channel = 'list';
		}

		$map = wi_short_link_channel_map();
		if ( isset( $map[ $channel ] ) ) {
			return array(
				'key'    => $channel,
				'source' => $map[ $channel ][0],
				'medium' => $map[ $channel ][1],
				'code'   => $map[ $channel ][2],
			);
		}

		$source  = sanitize_title( $channel );
		$letters = preg_replace( '/[^a-z0-9]/', '', $channel );
		return array(
			'key'    => $channel,
			'source' => '' !== (string) $source ? (string) $source : 'custom',
			'medium' => 'social',
			'code'   => '' !== (string) $letters ? substr( (string) $letters, 0, 3 ) : 'go',
		);
	}
}

if ( ! function_exists( 'wi_short_link_slug_word' ) ) {
	/**
	 * Lowercase a-z0-9 word, max 10 chars; falls back to the title's first meaningful word.
	 *
	 * @param string $raw            Host-supplied word.
	 * @param string $fallback_title Campaign title used when $raw is empty.
	 * @return string
	 */
	function wi_short_link_slug_word( $raw, $fallback_title = '' ) {
		$slug = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $raw ) );
		$slug = substr( (string) $slug, 0, 10 );

		if ( '' === $slug && '' !== (string) $fallback_title ) {
			$words = preg_split( '/[^a-z0-9]+/', strtolower( (string) $fallback_title ), -1, PREG_SPLIT_NO_EMPTY );
			if ( is_array( $words ) ) {
				foreach ( $words as $word ) {
					if ( strlen( $word ) >= 3 ) {
						$slug = substr( $word, 0, 10 );
						break;
					}
				}
				if ( '' === $slug && ! empty( $words[0] ) ) {
					$slug = substr( (string) $words[0], 0, 10 );
				}
			}
		}

		return '' !== $slug ? $slug : 'go';
	}
}

if ( ! function_exists( 'wi_short_link_reserved_codes' ) ) {
	/**
	 * Single-segment paths WordPress itself answers, so a link code never hijacks them.
	 *
	 * @return array<int,string>
	 */
	function wi_short_link_reserved_codes() {
		return array(
			'feed', 'rss', 'rdf', 'atom',
			'author', 'category', 'tag', 'search', 'embed', 'trackback', 'comments', 'comment',
			'wp', 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'wp-login', 'xmlrpc', 'sitemap',
		);
	}
}

if ( ! function_exists( 'wi_short_link_normalize_code' ) ) {
	/**
	 * Lowercase a-z0-9 only. Never truncates: the length gate decides, so nothing is reshaped
	 * silently beyond case and punctuation.
	 *
	 * @param string $raw Host-supplied code.
	 * @return string
	 */
	function wi_short_link_normalize_code( $raw ) {
		return (string) preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $raw ) );
	}
}

if ( ! function_exists( 'wi_short_link_code_problem' ) ) {
	/**
	 * Why a code cannot be used, or null when it is free.
	 *
	 * @param string $code        Normalised candidate.
	 * @param int    $campaign_id Campaign asking for it (same campaign = reusable).
	 * @return array{type:string,same?:bool,campaign_id?:int,title?:string}|null
	 */
	function wi_short_link_code_problem( $code, $campaign_id = 0 ) {
		$code = (string) $code;
		if ( '' === $code ) {
			return array( 'type' => 'empty' );
		}
		if ( strlen( $code ) < 3 ) {
			return array( 'type' => 'short' );
		}
		if ( strlen( $code ) > 32 ) {
			return array( 'type' => 'long' );
		}
		if ( in_array( $code, wi_short_link_reserved_codes(), true ) ) {
			return array( 'type' => 'reserved' );
		}

		$row = wi_short_link_resolve( $code );
		if ( $row ) {
			return array(
				'type'        => 'link',
				'campaign_id' => isset( $row->campaign_id ) ? (int) $row->campaign_id : 0,
				'same'        => isset( $row->campaign_id ) && (int) $row->campaign_id === (int) $campaign_id,
			);
		}

		$page = function_exists( 'get_page_by_path' ) ? get_page_by_path( $code, OBJECT, array( 'page', 'post' ) ) : null;
		if ( $page ) {
			return array(
				'type'  => 'page',
				'title' => function_exists( 'get_the_title' ) ? (string) get_the_title( $page ) : '',
			);
		}

		return null;
	}
}

if ( ! function_exists( 'wi_short_link_code_error' ) ) {
	/**
	 * One honest sentence the model can relay, never a silent rename.
	 *
	 * @param string $code    The code the host asked for.
	 * @param array  $problem Result of wi_short_link_code_problem().
	 * @return WP_Error
	 */
	function wi_short_link_code_error( $code, $problem ) {
		$type = isset( $problem['type'] ) ? (string) $problem['type'] : '';
		$msg  = '';
		if ( 'empty' === $type || 'short' === $type ) {
			$msg = sprintf( 'The code "%s" is too short. A short link needs at least 3 letters or digits, and nothing was created.', (string) $code );
		} elseif ( 'invalid' === $type ) {
			$msg = sprintf( 'The code "%s" has no letter or digit that can be used. A short link allows a-z and 0-9 only, and nothing was created.', (string) $code );
		} elseif ( 'long' === $type ) {
			$msg = sprintf( 'The code "%s" is longer than 32 characters, which is the limit for a short link. Nothing was created.', (string) $code );
		} elseif ( 'reserved' === $type ) {
			$msg = sprintf( 'The code "%s" is a path WordPress answers itself (feed, author, search and so on), so it cannot be a short link. Nothing was created; suggest another code.', (string) $code );
		} elseif ( 'page' === $type ) {
			$msg = sprintf( 'The code "%s" already belongs to a page on this site ("%s"), so nothing was created. Suggest another code.', (string) $code, isset( $problem['title'] ) ? (string) $problem['title'] : '' );
		} elseif ( 'link' === $type ) {
			$msg = sprintf( 'The code "%s" already belongs to webinar #%d, so nothing was created. Suggest another code or reuse that link.', (string) $code, isset( $problem['campaign_id'] ) ? (int) $problem['campaign_id'] : 0 );
		} else {
			$msg = sprintf( 'The code "%s" cannot be used, so nothing was created.', (string) $code );
		}

		return new WP_Error( 'wi_short_link_code_taken', $msg );
	}
}

if ( ! function_exists( 'wi_short_link_result_from_row' ) ) {
	/**
	 * One link in the shape the tools return, built from a stored row.
	 *
	 * @param object $row      Link row.
	 * @param bool   $existing Whether it was reused instead of created.
	 * @return array
	 */
	function wi_short_link_result_from_row( $row, $existing = true ) {
		$carried = array();
		if ( ! empty( $row->target_url ) && false !== strpos( (string) $row->target_url, '=' ) && false === strpos( (string) $row->target_url, '?' ) ) {
			wp_parse_str( (string) $row->target_url, $carried );
			unset( $carried['register-now'] );
		}

		return array(
			'id'         => isset( $row->id ) ? (int) $row->id : 0,
			'code'       => (string) $row->code,
			'short_url'  => home_url( '/' . $row->code ),
			'target_url' => wi_short_link_base_target( $row ),
			'full_url'   => wi_short_link_target_with_utm( $row ),
			'utm'        => array(
				'utm_source'   => isset( $row->utm_source ) ? (string) $row->utm_source : '',
				'utm_medium'   => isset( $row->utm_medium ) ? (string) $row->utm_medium : '',
				'utm_campaign' => isset( $row->utm_campaign ) ? (string) $row->utm_campaign : '',
				'utm_term'     => isset( $row->utm_term ) ? (string) $row->utm_term : '',
				'utm_content'  => isset( $row->utm_content ) ? (string) $row->utm_content : '',
			),
			'fields'     => $carried,
			'channel'    => isset( $row->channel ) ? (string) $row->channel : '',
			'label'      => isset( $row->utm_content ) ? (string) $row->utm_content : '',
			'existing'   => (bool) $existing,
		);
	}
}

if ( ! function_exists( 'wi_short_link_scheme_option_key' ) ) {
	/**
	 * The naming scheme a host agreed on for THIS webinar ("lp" plus its parts).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string
	 */
	function wi_short_link_scheme_option_key( $campaign_id ) {
		return 'wi_link_scheme_' . absint( $campaign_id );
	}
}

if ( ! function_exists( 'wi_short_link_scheme_get' ) ) {
	/**
	 * @param int $campaign_id Campaign id.
	 * @return array{prefix:string,note:string,updated:string}
	 */
	function wi_short_link_scheme_get( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$empty       = array(
			'prefix'  => '',
			'note'    => '',
			'updated' => '',
		);
		if ( $campaign_id < 1 ) {
			return $empty;
		}

		$stored = get_option( wi_short_link_scheme_option_key( $campaign_id ), array() );
		if ( ! is_array( $stored ) ) {
			return $empty;
		}

		return array(
			'prefix'  => isset( $stored['prefix'] ) ? (string) $stored['prefix'] : '',
			'note'    => isset( $stored['note'] ) ? (string) $stored['note'] : '',
			'updated' => isset( $stored['updated'] ) ? (string) $stored['updated'] : '',
		);
	}
}

if ( ! function_exists( 'wi_short_link_scheme_set' ) ) {
	/**
	 * Remember the scheme on the webinar, so the next link follows it without asking again.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $scheme      {prefix?:string, note?:string}.
	 * @return array
	 */
	function wi_short_link_scheme_set( $campaign_id, $scheme ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_array( $scheme ) ) {
			return wi_short_link_scheme_get( $campaign_id );
		}

		$current = wi_short_link_scheme_get( $campaign_id );
		$prefix  = array_key_exists( 'prefix', $scheme ) ? wi_short_link_normalize_code( $scheme['prefix'] ) : $current['prefix'];
		$note    = array_key_exists( 'note', $scheme ) ? sanitize_text_field( (string) $scheme['note'] ) : $current['note'];
		$next    = array(
			'prefix'  => substr( (string) $prefix, 0, 8 ),
			'note'    => substr( (string) $note, 0, 300 ),
			'updated' => current_time( 'mysql' ),
		);
		update_option( wi_short_link_scheme_option_key( $campaign_id ), $next, false );

		return $next;
	}
}

if ( ! function_exists( 'wi_short_link_label_map' ) ) {
	/**
	 * UTM value => the host's own source text, for the tooltip on the statistics chips.
	 *
	 * A chip carries one raw UTM value (source, medium, campaign/code, or content/label), so the
	 * map answers for the code AND for the long text: "lptggrevb" and "TG Gruppe Eva Bild" both
	 * lead to the same line.
	 *
	 * @param int $campaign_id Campaign id, or 0 for every campaign (the site-wide widget).
	 * @return array<string,string>
	 */
	function wi_short_link_label_map( $campaign_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		$map         = array();

		global $wpdb;
		$table = wi_short_link_table();
		if ( $campaign_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT code, channel, utm_content, clicks FROM `{$table}` WHERE campaign_id = %d ORDER BY id ASC", $campaign_id ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( "SELECT code, channel, utm_content, clicks FROM `{$table}` ORDER BY id ASC" );
		}
		if ( ! is_array( $rows ) ) {
			return $map;
		}

		foreach ( $rows as $row ) {
			$code    = (string) $row->code;
			$label   = isset( $row->utm_content ) ? trim( (string) $row->utm_content ) : '';
			$channel = isset( $row->channel ) ? (string) $row->channel : '';
			$line    = ( '' !== $label ) ? $label : $code;
			if ( '' !== $channel ) {
				$line .= ' · ' . $channel;
			}
			if ( '' !== $label ) {
				$line .= ' · ' . $code;
			}
			if ( ! empty( $row->clicks ) ) {
				/* translators: %d: click count */
				$line .= ' · ' . sprintf( _n( '%d click', '%d clicks', (int) $row->clicks, 'webinar-ignition' ), (int) $row->clicks );
			}
			if ( '' !== $code ) {
				$map[ strtolower( $code ) ] = $line;
			}
			if ( '' !== $label ) {
				$map[ strtolower( $label ) ] = $line;
			}
		}

		return $map;
	}
}

if ( ! function_exists( 'wi_short_link_resolve' ) ) {
	/**
	 * @param string $code Link code.
	 * @return object|null
	 */
	function wi_short_link_resolve( $code ) {
		$code = strtolower( (string) preg_replace( '/[^a-z0-9]/', '', (string) $code ) );
		if ( '' === $code ) {
			return null;
		}

		global $wpdb;
		$table = wi_short_link_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE code = %s LIMIT 1", $code ) );

		return is_object( $row ) ? $row : null;
	}
}

if ( ! function_exists( 'wi_short_link_code_taken' ) ) {
	/**
	 * Whether a code is already used by a short link or a real page/post.
	 *
	 * @param string $code Candidate code.
	 * @return bool
	 */
	function wi_short_link_code_taken( $code ) {
		if ( wi_short_link_resolve( $code ) ) {
			return true;
		}
		return (bool) get_page_by_path( (string) $code, OBJECT, array( 'page', 'post' ) );
	}
}

if ( ! function_exists( 'wi_short_link_build_code' ) ) {
	/**
	 * Build a unique code from word + optional running number + channel code.
	 *
	 * @param string $word    Slug word.
	 * @param int    $index   Running number (0 = first).
	 * @param string $channel Channel code.
	 * @return string
	 */
	function wi_short_link_build_code( $word, $index, $channel ) {
		$index = absint( $index );
		$base  = (string) $word . ( $index > 0 ? (string) $index : '' ) . (string) $channel;

		$candidate = $base;
		$n         = 2;
		while ( wi_short_link_code_taken( $candidate ) && $n < 100 ) {
			$candidate = $base . $n;
			$n++;
		}

		return $candidate;
	}
}

if ( ! function_exists( 'wi_short_link_base_target' ) ) {
	/**
	 * Stored override, else the campaign's live registration permalink.
	 *
	 * @param object $row Link row.
	 * @return string
	 */
	function wi_short_link_base_target( $row ) {
		// A stored target that is ONLY a query string ("wi_8=Anna&register-now=1") is a field
		// carrier, not a page: it has no scheme, no leading slash and no "?" — the base stays the
		// campaign registration page (see wi_short_link_create). A real page URL or absolute path
		// (with "http", "//" or "/") is returned as-is.
		if ( is_object( $row ) && ! empty( $row->target_url ) ) {
			$t = (string) $row->target_url;
			$is_page = ( false !== strpos( $t, '?' ) )
				|| ( 0 === strpos( $t, '/' ) )
				|| ( false !== strpos( $t, '://' ) )
				|| ( 0 === strpos( $t, '//' ) );
			if ( $is_page ) {
				return $t;
			}
		}

		$campaign_id = is_object( $row ) ? absint( $row->campaign_id ) : 0;
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $data ) ) {
				$url = WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' );
				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			}
		}

		return home_url( '/' );
	}
}

if ( ! function_exists( 'wi_short_link_target_with_utm' ) ) {
	/**
	 * Final target URL: live/override base + the 5 stored UTM params (stored win over incoming).
	 *
	 * @param object $row Link row.
	 * @return string
	 */
	function wi_short_link_target_with_utm( $row ) {
		$base = wi_short_link_base_target( $row );
		$keys = array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'wi_go' );
		$url  = remove_query_arg( $keys, $base );

		// #wi_field: a query-only stored target carries the FIELD params for the hidden
		// registration field (e.g. "wi_8=Anna&register-now"). They are not a page — they ride
		// on top of the registration base and must survive every rebuild.
		if ( is_object( $row ) && ! empty( $row->target_url ) && false !== strpos( (string) $row->target_url, '=' ) && false === strpos( (string) $row->target_url, '?' ) ) {
			$carried = array();
			wp_parse_str( (string) $row->target_url, $carried );
			foreach ( $carried as $ck => $cv ) {
				if ( is_scalar( $cv ) ) {
					$url = add_query_arg( array( $ck => (string) $cv ), $url );
				}
			}
		}

		if ( is_object( $row ) ) {
			$utm = array();
			foreach ( $keys as $key ) {
				if ( isset( $row->$key ) && '' !== (string) $row->$key ) {
					$utm[ $key ] = (string) $row->$key;
				}
			}
			if ( $utm ) {
				$url = add_query_arg( $utm, $url );
			}
		}

		return $url;
	}
}

if ( ! function_exists( 'wi_short_link_logo_data_uri' ) ) {
	/**
	 * The site icon (favicon) as a self-contained data URI, for the centre of the QR SVG.
	 *
	 * Embedded (not linked) so a downloaded SVG stays intact in Canva and other design tools.
	 * Returns '' when there is no icon or it is too large to inline.
	 *
	 * @return string
	 */
	function wi_short_link_logo_data_uri() {
		$max = 51200;
		$id  = (int) get_option( 'site_icon' );
		if ( $id > 0 && function_exists( 'get_attached_file' ) ) {
			$path = get_attached_file( $id );
			if ( is_string( $path ) && '' !== $path && is_readable( $path ) && filesize( $path ) <= $max ) {
				$type = function_exists( 'wp_check_filetype' ) ? wp_check_filetype( $path ) : array();
				$mime = ( is_array( $type ) && ! empty( $type['type'] ) ) ? (string) $type['type'] : 'image/png';
				$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				if ( false !== $data ) {
					return 'data:' . $mime . ';base64,' . base64_encode( $data ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				}
			}
		}

		$url = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 64 ) : '';
		if ( '' !== $url && function_exists( 'wp_remote_get' ) ) {
			$resp = wp_remote_get( $url, array( 'timeout' => 5 ) );
			if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
				$body = wp_remote_retrieve_body( $resp );
				if ( '' !== $body && strlen( $body ) <= $max ) {
					$mime = (string) wp_remote_retrieve_header( $resp, 'content-type' );
					if ( '' === $mime ) {
						$mime = 'image/png';
					}
					return 'data:' . $mime . ';base64,' . base64_encode( $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				}
			}
		}

		return '';
	}
}

if ( ! function_exists( 'wi_short_link_create' ) ) {
	/**
	 * Create one short link for a campaign.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $args        channel, word, index, target, utm_source/medium/campaign/term/content.
	 * @return array|WP_Error
	 */
	function wi_short_link_create( $campaign_id, $args = array() ) {
		$campaign_id = absint( $campaign_id );
		$args        = is_array( $args ) ? $args : array();

		if ( $campaign_id < 1 ) {
			return new WP_Error( 'wi_short_link_no_campaign', 'A campaign id is required.' );
		}

		$data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id ) : null;
		if ( ! is_object( $data ) ) {
			return new WP_Error( 'wi_short_link_not_found', 'That webinar does not exist.' );
		}

		$spec = wi_short_link_channel_spec( isset( $args['channel'] ) ? $args['channel'] : 'list' );

		$title = '';
		if ( ! empty( $data->webinarURLName2 ) ) {
			$title = (string) $data->webinarURLName2;
		} elseif ( ! empty( $data->appname ) ) {
			$title = (string) $data->appname;
		}

		$word  = wi_short_link_slug_word( isset( $args['word'] ) ? $args['word'] : '', $title );
		$index = isset( $args['index'] ) ? absint( $args['index'] ) : 0;
		$code  = wi_short_link_build_code( $word, $index, $spec['code'] );

		// #LinkCode (Tobias 2026-11-09): a code the host dictated is used EXACTLY as given. It is
		// never renumbered and never silently reshaped, because "lptggrmi" turning into
		// "endlich1tg" is the failure this exists for. A code that is taken is refused with its
		// owner; the same campaign hands its existing link back instead of duplicating it.
		$wi_sl_code_raw  = isset( $args['code'] ) ? trim( (string) $args['code'] ) : '';
		$wi_sl_explicit  = ( '' !== $wi_sl_code_raw ) ? wi_short_link_normalize_code( $wi_sl_code_raw ) : '';
		// A code that loses every character ("тест", "!!!") must never fall back to the auto code:
		// that is the silent rename this feature exists to end.
		if ( '' !== $wi_sl_code_raw && '' === $wi_sl_explicit ) {
			return wi_short_link_code_error( $wi_sl_code_raw, array( 'type' => 'invalid' ) );
		}
		if ( '' !== $wi_sl_explicit ) {
			$wi_sl_problem = wi_short_link_code_problem( $wi_sl_explicit, $campaign_id );
			if ( is_array( $wi_sl_problem ) && 'link' === $wi_sl_problem['type'] && ! empty( $wi_sl_problem['same'] ) ) {
				// A link that carries a participant value must never be shared: two people would
				// inherit each other's field value. Refuse instead of handing the first one back.
				if ( ! empty( $args['fields'] ) ) {
					return new WP_Error(
						'wi_short_link_code_shared',
						sprintf( 'The code "%s" already belongs to another link of this webinar. A link that carries a participant value needs its own code, so nothing was created.', $wi_sl_explicit )
					);
				}
				$wi_sl_existing = wi_short_link_resolve( $wi_sl_explicit );
				if ( $wi_sl_existing ) {
					return wi_short_link_result_from_row( $wi_sl_existing, true );
				}
			}
			if ( is_array( $wi_sl_problem ) ) {
				return wi_short_link_code_error( $wi_sl_explicit, $wi_sl_problem );
			}
			$code = $wi_sl_explicit;
			$word = $wi_sl_explicit;
		}

		$target = '';
		if ( ! empty( $args['target'] ) ) {
			$target = esc_url_raw( (string) $args['target'] );
		}
		// #wi_field (Tobias 2026-10-08): a link can CARRY a form-field value that the participant
		// never types — e.g. "who referred this person" (affiliate/partner name). The pair is
		// stored ON the link, so the same generated link always fills the same field, whoever
		// clicks it. Two things travel together and must not be confused:
		//   * the UTM params  -> filter the registrant list in the statistics;
		//   * this FIELD value -> lands in the hidden registration field and can be handed on
		//     (e.g. to a shop). A UTM value is NOT recoverable as a field value, so both exist.
		// Values are query params (name => value) and are appended to the stored target_url, so
		// wi_short_link_target_with_utm() rebuilds the final URL with them (it only ever strips
		// the utm_*/wi_go keys). The prefill gate is satisfied by adding "register-now", the same
		// flag a normal prefill link uses — without it the hidden value would not be filled.
		$wi_sl_fields = array();
		if ( isset( $args['fields'] ) && is_array( $args['fields'] ) ) {
			foreach ( $args['fields'] as $wi_sl_fk => $wi_sl_fv ) {
				$wi_sl_fk = is_string( $wi_sl_fk ) ? trim( $wi_sl_fk ) : '';
				if ( '' === $wi_sl_fk || ! is_scalar( $wi_sl_fv ) ) {
					continue;
				}
				// Query-param shape only: letters/digits/underscore/dash, never utm_* or reserved.
				if ( ! preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $wi_sl_fk ) ) {
					continue;
				}
				if ( 0 === strpos( $wi_sl_fk, 'utm_' ) || in_array( $wi_sl_fk, array( 'wi_go', 'register-now' ), true ) ) {
					continue;
				}
				$wi_sl_fv = sanitize_text_field( (string) $wi_sl_fv );
				if ( '' === $wi_sl_fv ) {
					continue;
				}
				$wi_sl_fields[ $wi_sl_fk ] = $wi_sl_fv;
			}
		}

		$utm = array(
			'utm_source'   => ( isset( $args['utm_source'] ) && '' !== (string) $args['utm_source'] ) ? sanitize_text_field( (string) $args['utm_source'] ) : $spec['source'],
			'utm_medium'   => ( isset( $args['utm_medium'] ) && '' !== (string) $args['utm_medium'] ) ? sanitize_text_field( (string) $args['utm_medium'] ) : $spec['medium'],
			// #LinkCode: utm_campaign stays the code. wi_short_link_stats() and the funnel bucket a
			// link's events under its code, so a host-set campaign value would make per-link
			// numbers wrong. The host's own source text travels in utm_content (label) instead.
			'utm_campaign' => $code,
			'utm_term'     => isset( $args['utm_term'] ) ? sanitize_text_field( (string) $args['utm_term'] ) : '',
			'utm_content'  => isset( $args['utm_content'] ) ? sanitize_text_field( (string) $args['utm_content'] ) : '',
		);

		// Keep values inside their column widths (channel varchar(32), utm_* varchar(255)) so a long
		// custom channel cannot fail the strict-mode INSERT or silently truncate the stored row.
		$spec['key'] = substr( (string) $spec['key'], 0, 32 );
		foreach ( $utm as $wi_sl_utm_key => $wi_sl_utm_val ) {
			$utm[ $wi_sl_utm_key ] = substr( (string) $wi_sl_utm_val, 0, 255 );
		}

		global $wpdb;
		$table = wi_short_link_table();
		$now   = current_time( 'mysql' );
		$by    = get_current_user_id();

		// #wi_field: fold the hidden-field params into the stored target. A real target keeps its
		// page and gets the params appended; without a target the value is stored query-only, so
		// the base stays the campaign registration page (wi_short_link_base_target knows this).
		if ( ! empty( $wi_sl_fields ) ) {
			// The prefill gate ("register-now") must be part of the link, otherwise the hidden
			// value is not filled on the page. The link IS the prefill link, so set it here.
			$wi_sl_fields['register-now'] = '1';
			$wi_sl_qs = http_build_query( $wi_sl_fields, '', '&', PHP_QUERY_RFC3986 );
			if ( '' === $target ) {
				$target = $wi_sl_qs;
			} else {
				$sep    = ( false === strpos( $target, '?' ) ) ? '?' : '&';
				$target = $target . $sep . $wi_sl_qs;
			}
		}

		// #LinkCode: the preview builds the exact same row in memory and writes nothing. The
		// caller shows code, short URL and the final UTM URL before the host says yes.
		if ( ! empty( $args['dry_run'] ) ) {
			$wi_sl_preview = (object) array(
				'id'           => 0,
				'campaign_id'  => $campaign_id,
				'code'         => $code,
				'word'         => $word,
				'target_url'   => $target,
				'utm_source'   => $utm['utm_source'],
				'utm_medium'   => $utm['utm_medium'],
				'utm_campaign' => $utm['utm_campaign'],
				'utm_term'     => $utm['utm_term'],
				'utm_content'  => $utm['utm_content'],
				'channel'      => $spec['key'],
				'clicks'       => 0,
			);
			$wi_sl_out              = wi_short_link_result_from_row( $wi_sl_preview, false );
			$wi_sl_out['dry_run']   = true;
			$wi_sl_out['channel']   = $spec['key'];
			$wi_sl_out['label']     = $utm['utm_content'];
			return $wi_sl_out;
		}

		$inserted = $wpdb->insert(
			$table,
			array(
				'campaign_id'  => $campaign_id,
				'code'         => $code,
				'word'         => $word,
				'target_url'   => $target,
				'utm_source'   => $utm['utm_source'],
				'utm_medium'   => $utm['utm_medium'],
				'utm_campaign' => $utm['utm_campaign'],
				'utm_term'     => $utm['utm_term'],
				'utm_content'  => $utm['utm_content'],
				'channel'      => $spec['key'],
				'clicks'       => 0,
				'created_at'   => $now,
				'created_by'   => $by,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'wi_short_link_insert_failed', 'The short link could not be stored.' );
		}

		$row = (object) array(
			'id'           => (int) $wpdb->insert_id,
			'campaign_id'  => $campaign_id,
			'code'         => $code,
			'word'         => $word,
			'target_url'   => $target,
			'utm_source'   => $utm['utm_source'],
			'utm_medium'   => $utm['utm_medium'],
			'utm_campaign' => $utm['utm_campaign'],
			'utm_term'     => $utm['utm_term'],
			'utm_content'  => $utm['utm_content'],
			'channel'      => $spec['key'],
			'clicks'       => 0,
			'created_at'   => $now,
			'created_by'   => $by,
		);

		$wi_sl_created            = wi_short_link_result_from_row( $row, false );
		$wi_sl_created['channel'] = $spec['key'];
		$wi_sl_created['label']   = $utm['utm_content'];
		return $wi_sl_created;
	}
}

if ( ! function_exists( 'wi_short_link_find_for_campaign' ) ) {
	/**
	 * First (oldest) link of a campaign, optionally for one channel — used to reuse a link.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $channel     Optional channel key/name.
	 * @return object|null
	 */
	function wi_short_link_find_for_campaign( $campaign_id, $channel = '' ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return null;
		}

		global $wpdb;
		$table = wi_short_link_table();

		if ( '' !== (string) $channel ) {
			$spec = wi_short_link_channel_spec( $channel );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d AND channel = %s ORDER BY id ASC LIMIT 1", $campaign_id, $spec['key'] ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d ORDER BY id ASC LIMIT 1", $campaign_id ) );
		}

		return is_object( $row ) ? $row : null;
	}
}

// TOCTOU bewusst offen (Prüfer-NOTE 2): der Reuse-Check und der INSERT unten sind nicht atomar —
// zwei parallele Aufrufe derselben Kampagne könnten denselben Link wiederverwenden oder kollidieren.
// Beim Einzel-Agent-Turn (EIN Tool-Aufruf pro Turn) akzeptiert; wi_short_link_build_code() sichert
// die Code-Eindeutigkeit (hängt eine Nummer an), nur die schöne Nummerierung (tier1, tier2 …) ist
// unter echtem Parallel-Insert nicht garantiert.

if ( ! function_exists( 'wi_short_link_create_batch' ) ) {
	/**
	 * Create (or reuse) several short links for a campaign in ONE turn.
	 *
	 * A single agent turn can run only one tool call, so a host who wants "1 WhatsApp +
	 * 3 Telegram groups" must hand over all sources at once — otherwise the model calls the
	 * tool several times with the same channel and duplicates (the Live-Fall that built this).
	 * Each source entry {channel, label?, word?, count?} becomes one link.
	 *
	 * Reuse (never the same link twice in one batch, tracked via $used_codes):
	 * - label set   → reuse only the link of this campaign + channel + same utm_content (label).
	 * - label empty → reuse AT MOST ONE existing label-less link of this channel per batch; every
	 *   further label-less entry gets a NEW link (own code), so N label-less entries yield N
	 *   distinct codes instead of collapsing onto one link.
	 * Repeated channels get distinct running-number codes (tier, tier1, tier2 …).
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $sources     List of {channel, label?, word?, count?} maps.
	 * @return array|WP_Error
	 */
	function wi_short_link_create_batch( $campaign_id, $sources, $opts = array() ) {
		$campaign_id = absint( $campaign_id );
		$sources     = is_array( $sources ) ? array_values( $sources ) : array();
		$opts        = is_array( $opts ) ? $opts : array();
		$wi_sl_dry   = ! empty( $opts['dry_run'] );
		$wi_sl_mode  = ( isset( $opts['mode'] ) && 'replace' === (string) $opts['mode'] ) ? 'replace' : 'add';

		if ( $campaign_id < 1 || empty( $sources ) ) {
			return new WP_Error( 'wi_short_link_batch_no_input', 'A campaign id and at least one source are required.' );
		}

		// Obergrenze pro Aufruf: nie mehr als 12 Quellen und nie mehr als 20 Links auf einmal —
		// deckt sich mit dem Rate-Floor (20 Links / 10 min). Meldung in einem Satz, kein Code.
		if ( count( $sources ) > 12 ) {
			return new WP_Error( 'wi_short_link_batch_too_many_sources', 'That is a lot of sources for one call — send at most 12 sources and I will create their links in one go.' );
		}
		$total_requested = 0;
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$cnt = isset( $source['count'] ) ? (int) $source['count'] : 1;
			if ( $cnt < 1 ) {
				$cnt = 1;
			}
			if ( $cnt > 10 ) {
				$cnt = 10;
			}
			$total_requested += $cnt;
		}
		if ( $total_requested > 20 ) {
			return new WP_Error( 'wi_short_link_batch_too_many_links', 'That is more than 20 links in one call — I will create up to 20 links per turn, so nothing gets lost.' );
		}

		global $wpdb;
		$table = wi_short_link_table();

		// Next free running number per channel, so two entries of the same channel never collide:
		// a channel that already has 2 links starts at index 2 (tier2), not at 0 (tiertg).
		$index_by_channel = array();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$channel_counts = $wpdb->get_results( $wpdb->prepare( "SELECT channel, COUNT(*) AS c FROM `{$table}` WHERE campaign_id = %d GROUP BY channel", $campaign_id ) );
		if ( is_array( $channel_counts ) ) {
			foreach ( $channel_counts as $cc ) {
				$index_by_channel[ (string) $cc->channel ] = (int) $cc->c;
			}
		}

		$links          = array();
		$errors         = array();
		$count          = 0;
		$existing_count = 0;
		// Codes, die dieser Aufruf bereits ausgegeben hat (wiederverwendet ODER neu angelegt) —
		// damit nie derselbe Link zweimal zurückkommt (label-los: höchstens EIN vorhandener
		// label-loser Link je Kanal pro Batch).
		$used_codes = array();

		foreach ( $sources as $wi_src_i => $source ) {
			if ( ! is_array( $source ) ) {
				$errors[ $wi_src_i ] = 'expected a source map {channel, label?, word?, count?}';
				continue;
			}
			$channel = isset( $source['channel'] ) ? (string) $source['channel'] : 'list';
			$spec    = wi_short_link_channel_spec( $channel );
			$chan    = $spec['key'];
			$label   = isset( $source['label'] ) ? trim( (string) $source['label'] ) : '';
			$word    = isset( $source['word'] ) ? (string) $source['word'] : '';
			$cnt     = isset( $source['count'] ) ? (int) $source['count'] : 1;
			// #LinkCode: a dictated code per source. Same rules as the single path; the source's own
			// UTM values travel with it, utm_campaign stays the code. A raw code that normalises to
			// nothing is refused instead of falling back to the auto code.
			$src_code_raw = isset( $source['code'] ) ? trim( (string) $source['code'] ) : '';
			$src_code     = ( '' !== $src_code_raw ) ? wi_short_link_normalize_code( $src_code_raw ) : '';
			$src_utm      = array(
				'utm_source'  => isset( $source['utm_source'] ) ? (string) $source['utm_source'] : '',
				'utm_medium'  => isset( $source['utm_medium'] ) ? (string) $source['utm_medium'] : '',
				'utm_term'    => isset( $source['utm_term'] ) ? (string) $source['utm_term'] : '',
				'utm_content' => isset( $source['utm_content'] ) ? (string) $source['utm_content'] : '',
			);
			// The stored column is utm_content; "label" and "utm_content" are the same slot, so the
			// reuse lookup and the write must use the SAME value or a repeat call creates duplicates.
			$src_label = ( '' !== trim( $src_utm['utm_content'] ) ) ? trim( $src_utm['utm_content'] ) : $label;
			if ( '' !== $src_code_raw && '' === $src_code ) {
				$errors[ $wi_src_i ] = sprintf( 'The code "%s" has no letter or digit that can be used (a-z and 0-9 only), so nothing was created for this source.', $src_code_raw );
				continue;
			}
			// #wi_field: each source may carry its OWN field values (e.g. one link per person,
			// each with a different "who referred this person"). When fields ARE set, the reuse
			// path must NOT be taken — two persons must never end up on the same link.
			$src_fields = ( isset( $source['fields'] ) && is_array( $source['fields'] ) ) ? $source['fields'] : array();
			if ( $cnt < 1 ) {
				$cnt = 1;
			}
			if ( $cnt > 10 ) {
				$cnt = 10;
			}
			$requested_count = $cnt;
			$entry_count     = 0;

			// Reuse instead of duplicating — but never the same link twice in this batch:
			// - label set   → only the link with the same campaign + channel + utm_content.
			// - label empty → only an EXISTING label-less link (utm_content = '') of this channel.
			$existing = null;
			if ( '' !== $src_label ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d AND channel = %s AND utm_content = %s ORDER BY id ASC LIMIT 1", $campaign_id, $chan, $src_label ) );
				$existing = is_object( $row ) ? $row : null;
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$row      = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d AND channel = %s AND utm_content = '' ORDER BY id ASC LIMIT 1", $campaign_id, $chan ) );
				$existing = is_object( $row ) ? $row : null;
			}
			// A source with its OWN field values is always a fresh link (per-person), never reused.
			// A dictated code is handled by wi_short_link_create() itself (same campaign = reuse,
			// anywhere else = refusal), and "replace" never reuses the old link either.
			if ( ! empty( $src_fields ) || '' !== $src_code || 'replace' === $wi_sl_mode ) {
				$existing = null;
			}

			// Bereits in diesem Batch ausgegeben (wiederverwendet oder gerade neu angelegt)?
			// Dann nicht erneut zurückgeben — einen NEUEN Link anlegen.
			if ( $existing && isset( $used_codes[ (string) $existing->code ] ) ) {
				$existing = null;
			}

			if ( $existing ) {
				$used_codes[ (string) $existing->code ] = true;
				$entry_count++;
				$wi_sl_reuse                 = wi_short_link_result_from_row( $existing, true );
				$wi_sl_reuse['channel']      = (string) $existing->channel;
				$wi_sl_reuse['label']        = isset( $existing->utm_content ) ? (string) $existing->utm_content : $label;
				$wi_sl_reuse['count']        = $entry_count;
				$wi_sl_reuse['requested_count'] = $requested_count;
				$links[]                     = $wi_sl_reuse;
				$count++;
				$existing_count++;
				continue;
			}

			if ( ! isset( $index_by_channel[ $chan ] ) ) {
				$index_by_channel[ $chan ] = 0;
			}

			if ( '' !== $src_code && $cnt > 1 ) {
				$errors[ $wi_src_i ] = sprintf( 'The code "%s" names exactly one link, so nothing was created for this source. Ask for one link or give %d different codes.', $src_code, $cnt );
				continue;
			}

			for ( $k = 0; $k < $cnt; $k++ ) {
				$index = $index_by_channel[ $chan ]++;
				$created = wi_short_link_create(
					$campaign_id,
					array(
						'channel'     => $chan,
						'word'        => $word,
						'index'       => $index,
						'code'        => $src_code,
						// gleiches Label nur beim ersten Link des Eintrags; weitere ohne Label,
						// damit nichts kollidiert und jeder Link einen eigenen Code bekommt.
						'utm_source'  => $src_utm['utm_source'],
						'utm_medium'  => $src_utm['utm_medium'],
						'utm_term'    => $src_utm['utm_term'],
						'utm_content' => ( 0 === $k ) ? $src_label : '',
						'fields'      => $src_fields,
						'dry_run'     => $wi_sl_dry,
					)
				);
				if ( is_wp_error( $created ) ) {
					// Auch Folgefehler ab dem zweiten Link sammeln — nie still abbrechen.
					$errors[ $wi_src_i ] = $created->get_error_message();
					break;
				}
				$used_codes[ (string) $created['code'] ] = true;
				$entry_count++;
				if ( ! empty( $created['existing'] ) ) {
					$existing_count++;
				}
				$links[] = array(
					'code'            => (string) $created['code'],
					'short_url'       => (string) $created['short_url'],
					'full_url'        => (string) ( isset( $created['full_url'] ) ? $created['full_url'] : '' ),
					'channel'         => $chan,
					'label'           => isset( $created['label'] ) ? (string) $created['label'] : ( ( 0 === $k ) ? $label : '' ),
					'utm'             => (array) $created['utm'],
					'fields'          => (array) ( $created['fields'] ?? array() ),
					'existing'        => ! empty( $created['existing'] ),
					'dry_run'         => $wi_sl_dry,
					'count'           => $entry_count,
					'requested_count' => $requested_count,
				);
				$count++;
			}
		}

		// Ein fehlgeschlagener Eintrag darf die übrigen nicht verwerfen — nur wenn gar nichts
		// angelegt werden konnte, wird ein Fehler geworfen.
		if ( empty( $links ) && ! empty( $errors ) ) {
			return new WP_Error( 'wi_short_link_batch_failed', implode( '; ', array_values( $errors ) ) );
		}

		// "replace" never deletes: the old links keep working, because a host may already have
		// sent them. They are reported as `previous` so the model can say plainly that only the
		// new set is handed out from now on.
		$wi_sl_previous = array();
		if ( 'replace' === $wi_sl_mode && ! empty( $links ) ) {
			$wi_sl_channels = array();
			foreach ( $sources as $wi_sl_src ) {
				if ( is_array( $wi_sl_src ) && isset( $wi_sl_src['channel'] ) ) {
					$wi_sl_channels[ wi_short_link_channel_spec( $wi_sl_src['channel'] )['key'] ] = true;
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wi_sl_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d ORDER BY id ASC", $campaign_id ) );
			if ( is_array( $wi_sl_rows ) ) {
				foreach ( $wi_sl_rows as $wi_sl_row ) {
					$wi_sl_row_code = (string) $wi_sl_row->code;
					if ( isset( $used_codes[ $wi_sl_row_code ] ) ) {
						continue;
					}
					if ( ! isset( $wi_sl_channels[ (string) $wi_sl_row->channel ] ) ) {
						continue;
					}
					$wi_sl_prev                 = wi_short_link_result_from_row( $wi_sl_row, true );
					$wi_sl_prev['channel']      = (string) $wi_sl_row->channel;
					$wi_sl_prev['label']        = isset( $wi_sl_row->utm_content ) ? (string) $wi_sl_row->utm_content : '';
					$wi_sl_prev['clicks']       = isset( $wi_sl_row->clicks ) ? (int) $wi_sl_row->clicks : 0;
					$wi_sl_previous[]           = $wi_sl_prev;
				}
			}
		}

		return array(
			'links'          => $links,
			'count'          => $count,
			'existing_count' => $existing_count,
			'errors'         => $errors,
			'mode'           => $wi_sl_mode,
			'dry_run'        => $wi_sl_dry,
			'previous'       => $wi_sl_previous,
		);
	}
}

if ( ! function_exists( 'wi_short_link_update' ) ) {
	/**
	 * Improve one link: its source text (label) and its UTM values, and its code while it has
	 * never been clicked. A code change on a used link is refused on purpose: the old code is in
	 * somebody's chat, and deleting it would make that message point nowhere.
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $code        Current code.
	 * @param array  $args        label, utm_source/medium/term/content, code (rename).
	 * @return array|WP_Error
	 */
	function wi_short_link_update( $campaign_id, $code, $args = array() ) {
		$campaign_id = absint( $campaign_id );
		$args        = is_array( $args ) ? $args : array();
		$row         = wi_short_link_resolve( $code );
		if ( ! $row || (int) $row->campaign_id !== $campaign_id ) {
			return new WP_Error( 'wi_short_link_not_found', sprintf( 'No short link "%s" belongs to this webinar, so nothing was changed.', (string) $code ) );
		}

		$data = array();
		if ( array_key_exists( 'label', $args ) ) {
			$data['utm_content'] = substr( sanitize_text_field( (string) $args['label'] ), 0, 255 );
		} elseif ( array_key_exists( 'utm_content', $args ) ) {
			// The tool documents utm_content as "same as label"; without this branch it was a
			// silent no-op that still reported "changed".
			$data['utm_content'] = substr( sanitize_text_field( (string) $args['utm_content'] ), 0, 255 );
		}
		foreach ( array( 'utm_source', 'utm_medium', 'utm_term' ) as $wi_sl_key ) {
			if ( array_key_exists( $wi_sl_key, $args ) ) {
				$data[ $wi_sl_key ] = substr( sanitize_text_field( (string) $args[ $wi_sl_key ] ), 0, 255 );
			}
		}

		$wi_sl_new_raw = isset( $args['code'] ) ? trim( (string) $args['code'] ) : '';
		$new_code      = ( '' !== $wi_sl_new_raw ) ? wi_short_link_normalize_code( $wi_sl_new_raw ) : '';
		if ( '' !== $wi_sl_new_raw && '' === $new_code ) {
			return wi_short_link_code_error( $wi_sl_new_raw, array( 'type' => 'invalid' ) );
		}
		if ( '' !== $new_code && $new_code !== (string) $row->code ) {
			$clicks = isset( $row->clicks ) ? (int) $row->clicks : 0;
			if ( $clicks > 0 ) {
				return new WP_Error(
					'wi_short_link_clicked',
					sprintf(
						'The code "%s" was already clicked %d times, so it keeps working and is not renamed. Nothing was changed. Create a new link with the new code instead; tell the host the old one still works.',
						(string) $row->code,
						$clicks
					)
				);
			}
			$problem = wi_short_link_code_problem( $new_code, $campaign_id );
			if ( is_array( $problem ) ) {
				if ( 'link' === $problem['type'] && ! empty( $problem['same'] ) ) {
					$other = wi_short_link_resolve( $new_code );
					if ( ! $other || (int) $other->id !== (int) $row->id ) {
						return wi_short_link_code_error( $new_code, $problem );
					}
				} else {
					return wi_short_link_code_error( $new_code, $problem );
				}
			}
			$data['code']         = $new_code;
			$data['word']         = $new_code;
			// utm_campaign IS the code (the funnel buckets a link's events by it), so a rename
			// that leaves the old value would count the new code's clicks under the old one.
			$data['utm_campaign'] = $new_code;
		}

		if ( empty( $data ) ) {
			return wi_short_link_result_from_row( $row, false );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$updated = $wpdb->update( wi_short_link_table(), $data, array( 'id' => (int) $row->id ) );
		if ( false === $updated ) {
			return new WP_Error( 'wi_short_link_update_failed', 'The short link could not be updated, so nothing was changed.' );
		}

		$fresh = wi_short_link_resolve( isset( $data['code'] ) ? $data['code'] : (string) $row->code );
		if ( ! $fresh ) {
			return new WP_Error( 'wi_short_link_update_failed', 'The short link could not be read back after the change.' );
		}

		$out            = wi_short_link_result_from_row( $fresh, false );
		$out['channel'] = (string) $fresh->channel;
		$out['label']   = isset( $fresh->utm_content ) ? (string) $fresh->utm_content : '';
		return $out;
	}
}

if ( ! function_exists( 'wi_short_link_stats' ) ) {
	/**
	 * Per-link stats: stored click count plus funnel-attributed registrations / reg-views.
	 *
	 * The funnel buckets a link's events under its code (utm_campaign = code), so
	 * wi_funnel_counts( $campaign_id, 'lifetime', array( $code ) ) yields that link's share.
	 * reg_view is bumped but not exposed by wi_funnel_counts() (it is not in wi_funnel_steps()),
	 * so it is read directly from the daily table. When the funnel is unavailable,
	 * registrations/reg_views stay null (never an invented 0) and stats_available is false.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{links:array,stats_available:bool}
	 */
	function wi_short_link_stats( $campaign_id ) {
		$campaign_id     = absint( $campaign_id );
		$stats_available = function_exists( 'wi_funnel_counts' );

		$links = array();
		if ( $campaign_id < 1 ) {
			return array( 'links' => $links, 'stats_available' => $stats_available );
		}

		global $wpdb;
		$table = wi_short_link_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE campaign_id = %d ORDER BY id ASC", $campaign_id ) );

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$code          = (string) $row->code;
				$registrations = null;
				$reg_views     = null;

				if ( $stats_available ) {
					$counts        = wi_funnel_counts( $campaign_id, 'lifetime', array( $code ) );
					$registrations = isset( $counts['registered'] ) ? (int) $counts['registered'] : null;
					if ( function_exists( 'wi_funnel_daily_table' ) && function_exists( 'wi_funnel_daily_has_utm_col' ) && wi_funnel_daily_has_utm_col() ) {
						$daily = wi_funnel_daily_table();
						$admin = ( function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col() ) ? ' AND is_admin_test = 0' : '';
						$like  = '% ' . $wpdb->esc_like( $code ) . ' %';
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$reg_views = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(count),0) FROM `{$daily}` WHERE webinar_id = %d AND step = %s{$admin} AND CONCAT(' ', utm_key, ' ') LIKE %s", $campaign_id, 'reg_view', $like ) );
					}
				}

				// #wi_field: show which form-field value a link carries (query-only stored target),
				// so the host can tell the per-person links apart.
				$wi_sl_carried = array();
				if ( ! empty( $row->target_url ) && false !== strpos( (string) $row->target_url, '=' ) && false === strpos( (string) $row->target_url, '?' ) ) {
					wp_parse_str( (string) $row->target_url, $wi_sl_carried );
					unset( $wi_sl_carried['register-now'] );
				}

				$links[] = array(
					'id'              => (int) $row->id,
					'code'            => $code,
					'short_url'       => home_url( '/' . $code ),
					'channel'         => (string) $row->channel,
					'label'           => isset( $row->utm_content ) ? (string) $row->utm_content : '',
					'fields'          => $wi_sl_carried,
					'utm'             => array(
						'utm_source'   => isset( $row->utm_source ) ? (string) $row->utm_source : '',
						'utm_medium'   => isset( $row->utm_medium ) ? (string) $row->utm_medium : '',
						'utm_campaign' => isset( $row->utm_campaign ) ? (string) $row->utm_campaign : '',
						'utm_term'     => isset( $row->utm_term ) ? (string) $row->utm_term : '',
						'utm_content'  => isset( $row->utm_content ) ? (string) $row->utm_content : '',
					),
					'clicks'          => (int) $row->clicks,
					'created_at'      => isset( $row->created_at ) ? (string) $row->created_at : '',
					'registrations'   => $registrations,
					'reg_views'       => $reg_views,
					'stats_available' => $stats_available,
				);
			}
		}

		// Deterministic sort: clicks descending, id ascending as a stable tiebreak, so the order
		// is reproducible (two links with the same click count never swap between runs).
		usort(
			$links,
			function ( $a, $b ) {
				$by_clicks = (int) $b['clicks'] - (int) $a['clicks'];
				if ( 0 !== $by_clicks ) {
					return $by_clicks;
				}
				return (int) $a['id'] - (int) $b['id'];
			}
		);

		return array( 'links' => $links, 'stats_available' => $stats_available );
	}
}

if ( ! function_exists( 'wi_short_link_register_query_var' ) ) {
	/**
	 * @param array $vars Query vars.
	 * @return array
	 */
	function wi_short_link_register_query_var( $vars ) {
		$vars[] = 'wi_go';
		return $vars;
	}
}

if ( ! function_exists( 'wi_short_link_handle_request' ) ) {
	/**
	 * Click handler: counts the click, beacons the funnel, then redirects with UTM.
	 *
	 * @param object|null $wp WP object (passed by parse_request).
	 * @return void
	 */
	function wi_short_link_handle_request( $wp = null ) {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}

		$code = '';
		if ( isset( $_GET['wi_go'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$code = sanitize_text_field( wp_unslash( $_GET['wi_go'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}

		if ( '' === $code ) {
			$wp_obj  = is_object( $wp ) ? $wp : ( isset( $GLOBALS['wp'] ) ? $GLOBALS['wp'] : null );
			$request = is_object( $wp_obj ) ? trim( (string) $wp_obj->request, '/' ) : '';
			if ( '' !== $request && false === strpos( $request, '/' ) && preg_match( '/^[a-z0-9]{3,32}$/', $request ) ) {
				$code = $request;
			}
		}

		$code = strtolower( (string) preg_replace( '/[^a-z0-9]/', '', (string) $code ) );
		if ( '' === $code ) {
			return;
		}

		$row = wi_short_link_resolve( $code );
		if ( ! $row ) {
			return;
		}

		// A real page/post with this slug wins (creation-time guard plus a request-time re-check,
		// so a page created AFTER the link is never shadowed).
		if ( function_exists( 'get_page_by_path' ) && get_page_by_path( $code ) ) {
			return;
		}

		global $wpdb;
		$table = wi_short_link_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET clicks = clicks + 1 WHERE id = %d", (int) $row->id ) );

		$campaign_id = absint( $row->campaign_id );
		$reg_page_id = 0;
		$reg_url     = '';
		if ( $campaign_id > 0 ) {
			if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
				$reg_page_id = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
			}
			if ( class_exists( 'WebinarignitionManager' ) ) {
				$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
				if ( is_object( $data ) ) {
					$url = WebinarignitionManager::webinarignition_get_permalink( $data, 'registration' );
					if ( is_string( $url ) && '' !== $url ) {
						$reg_url = $url;
					}
				}
			}
		}

		// #A1UTMSHORT: count EITHER the full or the anonymous stage, never both — the same
		// either/or wi_funnel_beacon_ajax() uses. And bucket the click under the link's own UTM:
		// this handler runs before the landing page, so $_REQUEST does not carry them yet.
		if ( $campaign_id > 0 && function_exists( 'wi_funnel_reg_anon_beacon' ) ) {
			foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $wi_sl_utm ) {
				if ( isset( $row->$wi_sl_utm ) && '' !== (string) $row->$wi_sl_utm ) {
					$_REQUEST[ $wi_sl_utm ] = (string) $row->$wi_sl_utm; // phpcs:ignore WordPress.Security.NonceVerification
				}
			}
			if ( function_exists( 'wp_has_consent' ) && wp_has_consent( 'statistics' ) && function_exists( 'wi_funnel_reg_unique_beacon' ) ) {
				wi_funnel_reg_unique_beacon( $campaign_id, $reg_page_id );
			} else {
				wi_funnel_reg_anon_beacon( $campaign_id, $reg_page_id );
			}
		}

		$url = wi_short_link_target_with_utm( $row );

		$incoming = array();
		foreach ( $_GET as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification
			$key = is_string( $key ) ? $key : '';
			if ( '' === $key || 'wi_go' === $key || 0 === strpos( $key, 'utm_' ) || ! is_scalar( $value ) ) {
				continue;
			}
			$incoming[ $key ] = sanitize_text_field( wp_unslash( (string) $value ) );
		}
		if ( $incoming ) {
			$url = add_query_arg( $incoming, $url );
		}

		// Self-reference guard: a stored target that points back at this short link (or at any
		// single-segment /<code> path) would loop. Fall back to the registration page.
		$final_path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' !== $final_path && false === strpos( $final_path, '/' ) && preg_match( '/^[a-z0-9]{3,32}$/', $final_path ) && wi_short_link_resolve( $final_path ) ) {
			$url = '' !== $reg_url ? $reg_url : home_url( '/' );
		}

		$final_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$site_host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$reg_host   = strtolower( (string) wp_parse_url( $reg_url, PHP_URL_HOST ) );

		if ( '' === $final_host || ( $final_host !== $site_host && ( '' === $reg_host || $final_host !== $reg_host ) ) ) {
			$url = '' !== $reg_url ? $reg_url : home_url( '/' );
		}

		nocache_headers();
		wp_redirect( $url, 302 );
		exit;
	}
}

add_filter( 'query_vars', 'wi_short_link_register_query_var' );
add_action( 'parse_request', 'wi_short_link_handle_request', 10 );
add_action( 'template_redirect', 'wi_short_link_handle_request', 1 );
