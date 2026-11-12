<?php
/**
 * HC-Import URL-Kontinuitaet (#HC-Import, Tobias 2026-09-17).
 *
 * Ein fester 301-Registry-Weg fuer die HC->GB-Migration: die alte HC-Registrierungs-URL leitet
 * dauerhaft (301) auf die neue GB-Registrierungs-URL weiter. Der Eintrag wird NUR fuer diese
 * Migration gesetzt (wi_import_hc_campaign, Modus replace_url) und serviert ueber
 * template_redirect mit Status 301 — kein Fremd-Plugin noetig, keine bestehende
 * auto_redirect_url/protected_webinar_redirection-Semantik beruehrt.
 *
 * Diese Datei wird IMMER geladen (Frontend fuer den template_redirect-Hook, Agent-Stack fuer
 * die Kernel-Tool-Aufrufe), damit Registry-Lesen/Schreiben und Ausliefern EINE Wahrheit sind
 * (§19). Option: wi_hc_import_redirects = Liste {from, to}.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_hc_import_redirects' ) ) {
	/**
	 * Alle HC-Import-301-Eintraege als Liste [['from'=>..,'to'=>..], ...].
	 *
	 * @return array<int,array<string,string>>
	 */
	function wi_hc_import_redirects() {
		$rows = get_option( 'wi_hc_import_redirects', array() );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['from'] ) || empty( $row['to'] ) ) {
				continue;
			}
			$entry = array(
				'from' => (string) $row['from'],
				'to'   => (string) $row['to'],
			);
			// Which campaign the target page belongs to. Needed by the front end: an old
			// participant link carries ?wi_id=<old campaign>&lid=<hash>, and a 301 that keeps
			// those arguments hands the NEW page the OLD campaign id (measured 2026-10-29 on
			// webinarignition.com: campaign #10 mails pointed at the page of #77 with wi_id=10,
			// the lead was not found, the participant got "This link is no longer valid").
			if ( isset( $row['to_id'] ) && absint( $row['to_id'] ) > 0 ) {
				$entry['to_id'] = absint( $row['to_id'] );
			}
			$clean[] = $entry;
		}
		return $clean;
	}
}

if ( ! function_exists( 'wi_hc_import_normalize_path' ) ) {
	/**
	 * Normalise a full URL to a canonical path used for matching (trailing slash kept).
	 *
	 * @param string $url Full URL or path.
	 * @return string Path like "/foo/" ("" when unreadable).
	 */
	function wi_hc_import_normalize_path( $url ) {
		$url  = trim( (string) $url );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		$path = '/' . ltrim( $path, '/' );
		$path = untrailingslashit( $path ) . '/';
		return $path;
	}
}

if ( ! function_exists( 'wi_hc_import_resolve_path_target' ) ) {
	/**
	 * Follow the registry from one path to its final target — loop-safe (Prüfer 2026-09-17).
	 *
	 * Used twice, one truth (§19): the register refuses an entry that would close a loop, and the
	 * front end serves the END of a chain instead of bouncing. Two entries "/a/ -> /b/" and
	 * "/b/ -> /a/" used to make the browser ping-pong until it gave up ("too many redirects").
	 *
	 * @param string     $from  Normalised path the chain starts at.
	 * @param array|null $rows  Registry rows (defaults to the stored ones).
	 * @param int        $limit Safety cap on chain length (a loop is reported, never run forever).
	 * @return array{target:string,url:string,loop:bool,steps:int,to_id:int} target/url empty when looping.
	 */
	function wi_hc_import_resolve_path_target( $from, $rows = null, $limit = 10 ) {
		$from = (string) $from;
		$rows = is_array( $rows ) ? $rows : wi_hc_import_redirects();
		$by   = array();
		$ids  = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && ! empty( $row['from'] ) ) {
				$by[ (string) $row['from'] ]  = (string) ( isset( $row['to'] ) ? $row['to'] : '' );
				$ids[ (string) $row['from'] ] = isset( $row['to_id'] ) ? absint( $row['to_id'] ) : 0;
			}
		}
		$seen   = array();
		$target = $from;
		$url    = '';
		$steps  = 0;
		$to_id  = 0;
		while ( isset( $by[ $target ] ) ) {
			if ( isset( $seen[ $target ] ) ) {
				return array( 'target' => '', 'url' => '', 'loop' => true, 'steps' => $steps, 'to_id' => 0 );
			}
			$seen[ $target ] = true;
			$raw             = $by[ $target ];
			$to_id           = (int) $ids[ $target ];
			$next            = wi_hc_import_normalize_path( $raw );
			if ( '' === $next ) {
				// The stored target is not readable as a path (legacy entry) — hand the raw
				// value back so the front end can still serve it instead of dropping the 301.
				return array( 'target' => $target, 'url' => $raw, 'loop' => false, 'steps' => $steps + 1, 'to_id' => $to_id );
			}
			$target = $next;
			$url    = $raw;
			++$steps;
			if ( $steps > $limit ) {
				return array( 'target' => '', 'url' => '', 'loop' => true, 'steps' => $steps, 'to_id' => 0 );
			}
		}
		return array( 'target' => $target, 'url' => ( '' !== $url ) ? $url : $target, 'loop' => false, 'steps' => $steps, 'to_id' => $to_id );
	}
}

if ( ! function_exists( 'wi_hc_import_register_redirect' ) ) {
	/**
	 * Register a permanent 301 old->new redirect for an HC->GB migration.
	 *
	 * Idempotent: registering the same from-path again overwrites the target. Returns the
	 * normalised {from,to} pair ONLY after the entry was read back from the stored registry —
	 * "registered" is proven, never assumed (Prüfer 2026-09-17: the option write was fired and
	 * ok=true returned without reading it back; a failed write still deleted the old campaign,
	 * which left the old URL dead with no 301 at all).
	 *
	 * Refused (nothing written): a root entry (would redirect the WHOLE front end), a
	 * self-redirect, and any entry that would close a chain loop.
	 *
	 * @param string $from_url Old registration URL (or path).
	 * @param string $to_url   New registration URL (or path).
	 * @param int    $to_id    Campaign id the target page belongs to (0 = unknown).
	 * @return array{ok:bool,data?:array<string,string>,error?:string,code?:string}
	 */
	function wi_hc_import_register_redirect( $from_url, $to_url, $to_id = 0 ) {
		$from = wi_hc_import_normalize_path( $from_url );
		$to   = trim( (string) $to_url );
		if ( '' === $from || '' === $to ) {
			return array( 'ok' => false, 'code' => 'missing_url', 'error' => 'A usable old URL and new URL are required for the 301.' );
		}
		// '/' would send EVERY front-end request (home, blog, every page of the site) to the new
		// webinar. A campaign permalink is never the site root, so this is treated as a broken
		// address, not as a redirect to serve.
		if ( '/' === $from ) {
			return array( 'ok' => false, 'code' => 'root_path', 'error' => 'The old address is the site root ("/"); a 301 from there would redirect the entire front end. Nothing was registered.' );
		}
		$to_path = wi_hc_import_normalize_path( $to );
		if ( '' === $to_path ) {
			return array( 'ok' => false, 'code' => 'bad_target', 'error' => 'The new URL does not resolve to a page path; nothing was registered.' );
		}
		if ( $from === $to_path ) {
			return array( 'ok' => false, 'code' => 'same_url', 'error' => 'The old and new URL are the same; nothing to redirect.' );
		}
		$rows = wi_hc_import_redirects();
		// Loop check BEFORE the write: following the chain from the NEW path must never arrive
		// at the old path again (that is exactly the /a/ -> /b/ + /b/ -> /a/ browser loop).
		$existing = wi_hc_import_resolve_path_target( $to_path, $rows );
		if ( ! empty( $existing['loop'] ) ) {
			return array( 'ok' => false, 'code' => 'redirect_loop', 'error' => 'The new address is already part of a redirect loop in this registry; nothing was registered. Clean the registry first.' );
		}
		if ( $existing['target'] === $from ) {
			return array( 'ok' => false, 'code' => 'redirect_cycle', 'error' => 'This entry would close a redirect cycle (the new address already leads back to the old one); nothing was registered.' );
		}
		$kept = array();
		foreach ( $rows as $row ) {
			if ( $row['from'] === $from ) {
				continue; // replace this entry (idempotent).
			}
			$kept[] = $row;
		}
		$kept[] = array(
			'from'  => $from,
			'to'    => $to,
			'to_id' => absint( $to_id ),
		);
		update_option( 'wi_hc_import_redirects', $kept, false );
		// Proof, not assumption: the entry must be READ BACK from the stored registry. A failed
		// or filtered option write leaves ok=false, and the caller therefore deletes nothing.
		foreach ( wi_hc_import_redirects() as $row ) {
			if ( $row['from'] === $from && $row['to'] === $to ) {
				return array(
					'ok'   => true,
					'data' => array(
						'from'  => $from,
						'to'    => $to,
						'to_id' => isset( $row['to_id'] ) ? (int) $row['to_id'] : 0,
					),
				);
			}
		}
		return array( 'ok' => false, 'code' => 'not_stored', 'error' => 'The 301 entry did not reach the registry (the stored option does not contain it); nothing was registered.' );
	}
}

if ( ! function_exists( 'wi_hc_import_clear_redirect' ) ) {
	/**
	 * Remove a 301 entry by its from-path.
	 *
	 * @param string $from_url Old URL/path.
	 * @return void
	 */
	function wi_hc_import_clear_redirect( $from_url ) {
		$from = wi_hc_import_normalize_path( $from_url );
		if ( '' === $from ) {
			return;
		}
		$kept = array();
		foreach ( wi_hc_import_redirects() as $row ) {
			if ( $row['from'] !== $from ) {
				$kept[] = $row;
			}
		}
		update_option( 'wi_hc_import_redirects', $kept, false );
	}
}

if ( ! function_exists( 'wi_hc_import_redirects_reset' ) ) {
	/**
	 * Remove ALL HC-import 301 entries (cleanup after a test).
	 *
	 * @return void
	 */
	function wi_hc_import_redirects_reset() {
		update_option( 'wi_hc_import_redirects', array(), false );
	}
}

if ( ! function_exists( 'wi_hc_import_serve_redirects' ) ) {
	/**
	 * Serve the registered 301s on the front end. Runs early on template_redirect so it wins
	 * over the webinar renderer; only redirects paths this migration explicitly registered.
	 *
	 * @return void
	 */
	function wi_hc_import_serve_redirects() {
		if ( is_admin() ) {
			return;
		}
		$rows = wi_hc_import_redirects();
		if ( empty( $rows ) ) {
			return;
		}
		$request_path = wi_hc_import_normalize_path( isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '' );
		if ( '' === $request_path ) {
			return;
		}
		foreach ( $rows as $row ) {
			$from = $row['from'];
			// A root entry would swallow the whole front end — never served, whatever put it
			// into the option (Prüfer 2026-09-17). Registering one is refused too.
			if ( '/' === $from ) {
				continue;
			}
			// Exact page match or any path beneath the old page (trailing segments / pagination).
			if ( $request_path !== $from && 0 !== strpos( $request_path, $from ) ) {
				continue;
			}
			// Follow the chain to its end instead of bouncing: with two entries pointing at each
			// other the browser used to loop until it gave up ("too many redirects"). A loop is
			// detected and NOT served — the page renders normally instead.
			$resolved = wi_hc_import_resolve_path_target( $from );
			if ( ! empty( $resolved['loop'] ) ) {
				return;
			}
			$to = (string) $resolved['url'];
			if ( '' === $to ) {
				// No entry chain at all (defensive): fall back to this row's own target.
				$to = (string) $row['to'];
			}
			if ( '' === $to ) {
				continue;
			}
			// A participant link is not just a page: it carries ?wi_id=<campaign>&lid=<hash>.
			// The old 301 dropped the whole query, so every already-mailed link landed on the new
			// page WITHOUT the lead and ended in "This link is no longer valid" (measured
			// 2026-10-29). The query now rides along, and wi_id is rewritten to the campaign the
			// target page really belongs to — otherwise the new page gets the OLD campaign id
			// and cannot resolve the lead.
			$wi_q = array();
			if ( ! empty( $_SERVER['QUERY_STRING'] ) ) {
				parse_str( (string) wp_unslash( $_SERVER['QUERY_STRING'] ), $wi_q ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			$wi_q = is_array( $wi_q ) ? $wi_q : array();
			$wi_to_id = isset( $resolved['to_id'] ) ? (int) $resolved['to_id'] : 0;
			if ( $wi_to_id < 1 && isset( $row['to_id'] ) ) {
				$wi_to_id = (int) $row['to_id'];
			}
			if ( $wi_to_id > 0 && isset( $wi_q['wi_id'] ) ) {
				$wi_q['wi_id'] = $wi_to_id;
			}
			if ( ! empty( $wi_q ) ) {
				$wi_keep = array();
				foreach ( $wi_q as $wi_k => $wi_v ) {
					if ( ! is_string( $wi_k ) || ! is_scalar( $wi_v ) ) {
						continue;
					}
					$wi_keep[ $wi_k ] = sanitize_text_field( (string) $wi_v );
				}
				if ( ! empty( $wi_keep ) ) {
					$to = add_query_arg( $wi_keep, $to );
				}
			}
			wp_redirect( $to, 301 ); // phpcs:ignore WordPress.Security.SafeRedirect
			exit;
		}
	}
}

add_action( 'template_redirect', 'wi_hc_import_serve_redirects', 0 );

if ( ! function_exists( 'wi_hc_import_successor' ) ) {
	/**
	 * Which campaign took over this one? (HC -> GB migration memory.)
	 *
	 * Read from the SAME option the kernel tool writes (`wi_hc_import_last`), so import, 301 and
	 * front end share one truth (§19). Only a target that still EXISTS counts: a memory entry that
	 * points at a deleted campaign must never send a participant into nothing.
	 *
	 * @param int $campaign_id Campaign that may have been superseded.
	 * @return int Successor campaign id, 0 when there is none.
	 */
	function wi_hc_import_successor( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 0;
		}
		$map = get_option( 'wi_hc_import_last', array() );
		if ( ! is_array( $map ) || empty( $map[ $campaign_id ] ) || ! is_array( $map[ $campaign_id ] ) ) {
			return 0;
		}
		$best_id = 0;
		$best_t  = -1;
		foreach ( $map[ $campaign_id ] as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['new_id'] ) ) {
				continue;
			}
			$new_id = absint( $entry['new_id'] );
			$time   = isset( $entry['time'] ) ? (int) $entry['time'] : 0;
			if ( $new_id < 1 || $new_id === $campaign_id ) {
				continue;
			}
			if ( $time > $best_t ) {
				$best_t  = $time;
				$best_id = $new_id;
			}
		}
		if ( $best_id < 1 ) {
			return 0;
		}
		// The successor must still be readable, otherwise "superseded" would be a dead end.
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$row = WebinarignitionManager::webinarignition_get_webinar_data( $best_id );
			if ( ! is_object( $row ) ) {
				return 0;
			}
		}
		return $best_id;
	}
}

if ( ! function_exists( 'wi_hc_import_sources' ) ) {
	/**
	 * Which campaigns were taken over BY this one? (reverse of wi_hc_import_successor())
	 *
	 * Used by the lead lookup: a participant who registered BEFORE the migration still carries the
	 * old lead hash, so the new campaign has to know where to look for it.
	 *
	 * @param int $campaign_id Successor campaign id.
	 * @return int[] Source campaign ids, newest first.
	 */
	function wi_hc_import_sources( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$map = get_option( 'wi_hc_import_last', array() );
		if ( ! is_array( $map ) || empty( $map ) ) {
			return array();
		}
		$found = array();
		foreach ( $map as $source_id => $entries ) {
			$source_id = absint( $source_id );
			if ( $source_id < 1 || $source_id === $campaign_id || ! is_array( $entries ) ) {
				continue;
			}
			foreach ( $entries as $entry ) {
				if ( is_array( $entry ) && ! empty( $entry['new_id'] ) && (int) $entry['new_id'] === $campaign_id ) {
					$found[] = $source_id;
					break;
				}
			}
		}
		return $found;
	}
}
