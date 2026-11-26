<?php
/**
 * Language on-demand (A, 2026-09-19).
 *
 * The plugin ships NO translation files any more: only English (the source strings) is bundled.
 * When WordPress resolves a locale that is not present, this loader downloads the matching .mo
 * from the relay once, verifies its SHA-256, caches it under uploads/wi-l10n/<version>/ and
 * returns the local path. Every send path (participant pages, e-mails, prompter) already goes
 * through `load_textdomain_mofile`, so one hook covers all of them.
 *
 * Fail-safe: if the relay is unreachable or the hash does not match, English is served and the
 * fetch is retried later (negative cache). Nothing here can fatal a page.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_L10N_RELAY_BASE' ) ) {
	define( 'WI_L10N_RELAY_BASE', 'https://wi-node-ai-relay.fly.dev' );
}

if ( ! function_exists( 'wi_l10n_version' ) ) {
	function wi_l10n_version() {
		return defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '0';
	}
}

if ( ! function_exists( 'wi_l10n_is_source_locale' ) ) {
	/** English (US) is the source language — no .mo needed. en_GB/en_AU etc. DO have files. */
	function wi_l10n_is_source_locale( $locale ) {
		$locale = strtolower( str_replace( '-', '_', (string) $locale ) );
		return ( '' === $locale || 'en' === $locale || 'en_us' === $locale );
	}
}

if ( ! function_exists( 'wi_l10n_cache_dir' ) ) {
	function wi_l10n_cache_dir( $version = '' ) {
		$u    = function_exists( 'wp_upload_dir' ) ? wp_upload_dir() : array();
		$base = ! empty( $u['basedir'] ) ? $u['basedir'] : ( defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR . '/uploads' : sys_get_temp_dir() );
		$dir  = $base . '/wi-l10n/' . ( $version ? $version : wi_l10n_version() );
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		return $dir;
	}
}

if ( ! function_exists( 'wi_l10n_cache_path' ) ) {
	function wi_l10n_cache_path( $domain, $locale, $version = '' ) {
		return wi_l10n_cache_dir( $version ) . '/' . $domain . '-' . $locale . '.mo';
	}
}

if ( ! function_exists( 'wi_l10n_sanitize' ) ) {
	function wi_l10n_sanitize( $value, $allow_dot = false ) {
		$re = $allow_dot ? '/[^A-Za-z0-9_\.\-]/' : '/[^A-Za-z0-9_\-]/';
		return preg_replace( $re, '', (string) $value );
	}
}

if ( ! function_exists( 'wi_l10n_version_key' ) ) {
	/** Option name remembering the relay SHA-256 of the cached .mo (for revalidation). */
	function wi_l10n_version_key( $domain, $locale ) {
		return 'wi_l10n_ver_' . md5( wi_l10n_sanitize( $domain ) . '|' . wi_l10n_sanitize( $locale ) );
	}
}

if ( ! function_exists( 'wi_l10n_relay_url' ) ) {
	/** The relay URL for one domain/locale .mo (single source for fetch + revalidate). */
	function wi_l10n_relay_url( $domain, $locale ) {
		$base = apply_filters( 'wi_l10n_relay_base', WI_L10N_RELAY_BASE, $domain, $locale );
		return trailingslashit( $base ) . 'l10n/' . rawurlencode( $domain ) . '/' . rawurlencode( $locale ) . '.mo';
	}
}

if ( ! function_exists( 'wi_l10n_ensure' ) ) {
	/**
	 * Make sure the .mo for $domain/$locale exists locally; fetch once from the relay if not.
	 *
	 * @return string Absolute local path to a readable .mo, or '' when unavailable.
	 */
	function wi_l10n_ensure( $domain, $locale, $version = '' ) {
		$domain = wi_l10n_sanitize( $domain );
		$locale = wi_l10n_sanitize( $locale );
		if ( '' === $domain || '' === $locale || wi_l10n_is_source_locale( $locale ) ) {
			return '';
		}
		if ( ! apply_filters( 'wi_l10n_enabled', true, $domain, $locale ) ) {
			return '';
		}

		$version = wi_l10n_sanitize( $version, true );
		$path    = wi_l10n_cache_path( $domain, $locale, $version );
		if ( file_exists( $path ) && filesize( $path ) > 0 ) {
			return $path;
		}

		$neg_key = 'wi_l10n_neg_' . md5( $domain . '|' . $locale . '|' . ( $version ? $version : wi_l10n_version() ) );
		if ( get_transient( $neg_key ) ) {
			return '';
		}
		// One lock per domain+locale so a burst of requests downloads once.
		$lock_key = 'wi_l10n_lock_' . md5( $domain . '|' . $locale );
		if ( get_transient( $lock_key ) ) {
			return '';
		}
		set_transient( $lock_key, 1, 20 );

		$url  = wi_l10n_relay_url( $domain, $locale );
		// Notbremse pro Anfrage: hoechstens zwei Netzversuche, egal wie viele Sprachen ein Aufrufer
		// durchprobiert. Ohne diese Grenze kostet die Vorwaerm-Schleife nach einem Versionswechsel
		// N mal die Wartezeit des Relays auf EINER Seite. Gemessen 2026-11-02 auf dem
		// OpenLiteSpeed-VPS: Startseite nach dem Update auf 4.26.14 lief in einen 90-Sekunden-
		// Timeout (HTTP 000), wp-json antwortete in 7 s, der Relay von dort in 5,1 s; mit warmem
		// Cache danach 0,99 s. Die Seite eines Teilnehmers darf nie an einer Sprachdatei haengen.
		static $net_budget = 2;
		if ( $net_budget <= 0 ) {
			return '';
		}
		$net_budget--;
		// Frist 8 s statt 5 s (gemessen 14.11.2026 auf dem OLS-VPS /lab): der Relay antwortete
		// dort in 5,18 s fuer 911 KB, das Plugin brach bei 5 s mit HTTP 000 ab und holte die
		// deutsche Datei nie. Die Notbremse bleibt (hoechstens zwei Netzversuche je Anfrage,
		// 20 s Sperre, 5 min negative Merkung), nur das eine Fenster ist gross genug fuer einen
		// kalten Relay. wp.org wird dabei nie gefragt.
		$resp = wp_remote_get( $url, array( 'timeout' => 8, 'redirection' => 3 ) );

		delete_transient( $lock_key );

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			// The relay is unreachable. Retry soon instead of keeping the miss for ten minutes:
			// the promise to the host is "your language is back in about 30 seconds" (Tobias
			// 2026-11-02). A hash mismatch below keeps the long pause, because that is a content
			// problem and retrying will not fix it.
			set_transient( $neg_key, 1, 30 );
			wi_l10n_mark_waiting( $domain, $locale );
			return '';
		}
		$body = (string) wp_remote_retrieve_body( $resp );
		if ( strlen( $body ) < 20 || strlen( $body ) > 5 * MB_IN_BYTES ) {
			set_transient( $neg_key, 1, 10 * MINUTE_IN_SECONDS );
			return '';
		}
		$expected = (string) wp_remote_retrieve_header( $resp, 'x-wi-sha256' );
		if ( '' === $expected || ! hash_equals( strtolower( $expected ), hash( 'sha256', $body ) ) ) {
			set_transient( $neg_key, 1, 10 * MINUTE_IN_SECONDS );
			return '';
		}

		$tmp = $path . '.tmp-' . wp_generate_password( 8, false, false );
		if ( false === file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return '';
		}
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return '';
		}
		// Remember the relay SHA so the periodic revalidation can ask "still current?"
		// without downloading the file again.
		update_option( wi_l10n_version_key( $domain, $locale ), strtolower( $expected ), false );
		wi_l10n_clear_waiting( $domain, $locale );
		return ( file_exists( $path ) && filesize( $path ) > 0 ) ? $path : '';
	}
}

if ( ! function_exists( 'wi_l10n_filter_mofile' ) ) {
	/**
	 * Redirect a missing textdomain .mo to the relay cache. WP fires this for every domain
	 * (plugin textdomain, switch_to_locale reloads, mails). Returning the original path when
	 * we have nothing keeps English working exactly as today.
	 */
	function wi_l10n_filter_mofile( $mofile, $domain ) {
		if ( ! in_array( $domain, array( 'webinar-ignition', 'wi-prompter' ), true ) ) {
			return $mofile;
		}
		// A file the host edited himself (Loco Translate) or one the plugin ships itself is
		// HIS wording — the relay catalogue must never overwrite it (Grundregel 6 „Bestehendes
		// erhalten"; measured 2026-10-05: without this guard an explicit load in the same
		// request swapped a host Loco file for the relay copy, so a host edit silently
		// disappeared). Only the generic WordPress paths (WP_LANG_DIR, wp.org packages) are
		// redirected below.
		if ( is_string( $mofile ) && '' !== $mofile && wi_l10n_is_host_owned_mofile( $mofile ) ) {
			return $mofile;
		}
		$locale = '';
		// Parse the locale from the BASENAME after the known domain prefix. A greedy regex
		// on the full path used to capture "ignition-de_DE" (the domain's own hyphen!) and
		// asked the relay for a locale that does not exist — so the standard WP textdomain
		// path stayed English even when the relay had the file (found live 2026-09-25).
		$base   = ( is_string( $mofile ) && '' !== $mofile ) ? basename( $mofile ) : '';
		$prefix = $domain . '-';
		if ( '' !== $base && '.mo' === substr( $base, -3 ) && 0 === strpos( $base, $prefix ) ) {
			$locale = substr( $base, strlen( $prefix ), -3 );
		} elseif ( is_string( $mofile ) && preg_match( '/-([a-z]{2,3}(?:_[A-Za-z0-9]{2,6})?)\.mo$/', $mofile, $m ) ) {
			$locale = $m[1];
		}
		if ( '' === $locale ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		}
		$locale = apply_filters( 'plugin_locale', $locale, $domain );
		// Everything else is a WordPress-managed path: the wp.org language pack (which shares our
		// text domain and is stale/smaller — measured 1318 vs 6236 entries) or WP_LANG_DIR. The
		// relay-backed cache is AUTHORITATIVE there (Tobias 2026-09-25 "Updates fahren"): letting
		// the wp.org pack win would freeze the participant language forever. ensure() is a plain
		// file check while the cache exists and only hits the network when it does not. When the
		// relay has nothing (or is down) the original path is kept, so English / a still-working
		// local file is never lost.
		$alt = wi_l10n_ensure( $domain, $locale );
		if ( '' !== $alt ) {
			return $alt;
		}
		// Nothing from the relay and nothing cached. Never fall back to a WordPress-managed pack:
		// a wp.org translation that is 99 % untranslated mixes two languages on one page, which is
		// worse than plain English (Tobias 2026-11-02: "100 Prozent oder Englisch, nie ein fremder
		// Rest"). An unreadable path makes load_textdomain() return false and keeps the source
		// strings, so nothing breaks and the next request tries again after 30 seconds.
		wi_l10n_mark_waiting( $domain, $locale );
		return '';
	}

	/**
	 * Whether a .mo path is the host's own or the plugin's own — never to be swapped for the relay.
	 *
	 * TRUE for the Loco Translate locations (wp-content/languages/loco, plugin/languages/loco) and
	 * for the plugin's own languages/ directory. FALSE for everything WordPress manages: WP_LANG_DIR
	 * (wp-content/languages/plugins, wp-content/languages/themes) and any other path. Deliberately
	 * mirrors the first three entries of webinarignition_mofile_paths_for_locale_slug().
	 *
	 * @param string $mofile Absolute .mo path from load_textdomain_mofile.
	 * @return bool
	 */
	function wi_l10n_is_host_owned_mofile( $mofile ) {
		$mofile = wp_normalize_path( (string) $mofile );
		$plugin = defined( 'WEBINARIGNITION_PATH' ) ? wp_normalize_path( WEBINARIGNITION_PATH ) : '';
		if ( '' !== $plugin && 0 === strpos( $mofile, trailingslashit( $plugin ) . 'languages/' ) ) {
			return true;
		}
		$content = defined( 'WP_CONTENT_DIR' ) ? wp_normalize_path( WP_CONTENT_DIR ) : '';
		if ( '' !== $content ) {
			$content = trailingslashit( $content );
			if ( 0 === strpos( $mofile, $content . 'languages/loco/plugins/' ) ) {
				return true;
			}
			// The prompter keeps its own Loco/managed files inside the plugin folder — covered above.
		}
		return false;
	}
}
add_filter( 'load_textdomain_mofile', 'wi_l10n_filter_mofile', 20, 2 );

if ( ! function_exists( 'wi_l10n_revalidate' ) ) {
	/**
	 * Pick up a translation-only update (new .mo on the relay, same plugin version).
	 *
	 * A version bump already refetches (the cache dir is per version). This covers the
	 * other case: the Loco batch finished and republished, the plugin version stayed the
	 * same. It asks the relay conditionally (If-None-Match) so an unchanged file costs
	 * almost nothing. Fail-safe: any error/odd answer keeps the working cache.
	 *
	 * @param string $domain Textdomain.
	 * @param string $locale Locale.
	 * @return bool True when a newer .mo was written.
	 */
	function wi_l10n_revalidate( $domain, $locale ) {
		$domain = wi_l10n_sanitize( $domain );
		$locale = wi_l10n_sanitize( $locale );
		if ( '' === $domain || '' === $locale || wi_l10n_is_source_locale( $locale ) ) {
			return false;
		}
		if ( ! apply_filters( 'wi_l10n_enabled', true, $domain, $locale ) ) {
			return false;
		}
		$path = wi_l10n_cache_path( $domain, $locale );
		if ( ! file_exists( $path ) || filesize( $path ) <= 0 ) {
			// Nothing cached yet — the normal ensure() path fetches it.
			return false;
		}
		$etag = (string) get_option( wi_l10n_version_key( $domain, $locale ), '' );
		$args = array( 'timeout' => 2, 'redirection' => 3 );
		if ( '' !== $etag ) {
			$args['headers'] = array( 'If-None-Match' => '"' . $etag . '"' );
		}
		$resp = wp_remote_get( wi_l10n_relay_url( $domain, $locale ), $args );
		if ( is_wp_error( $resp ) ) {
			return false;
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		if ( 304 === $code ) {
			return false;
		}
		if ( 200 !== $code ) {
			return false;
		}
		$body = (string) wp_remote_retrieve_body( $resp );
		if ( strlen( $body ) < 20 || strlen( $body ) > 5 * MB_IN_BYTES ) {
			return false;
		}
		$expected = (string) wp_remote_retrieve_header( $resp, 'x-wi-sha256' );
		if ( '' === $expected || ! hash_equals( strtolower( $expected ), hash( 'sha256', $body ) ) ) {
			return false;
		}
		if ( is_string( $etag ) && '' !== $etag && hash_equals( strtolower( $expected ), $etag ) ) {
			return false; // unchanged
		}
		$tmp = $path . '.tmp-' . wp_generate_password( 8, false, false );
		if ( false === file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return false;
		}
		if ( ! @rename( $tmp, $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return false;
		}
		update_option( wi_l10n_version_key( $domain, $locale ), strtolower( $expected ), false );
		return true;
	}
}

if ( ! function_exists( 'wi_l10n_maybe_revalidate' ) ) {
	/**
	 * Cheap periodic check on admin requests (never on a participant page, so it adds
	 * no participant latency). At most once per locale every 6 hours.
	 */
	function wi_l10n_maybe_revalidate() {
		// Revalidate every language that is REALLY cached — participant locales too, not just
		// the admin locale. Otherwise a translation-only update would never reach a page that
		// runs in de_DE while the admin works in en_US.
		//
		// Throttling is PER PAIR, not a single global gate: a fixed "first N" cursor under one
		// 6h transient starved everything after the first few files (Prüfer 2026-09-25). Each
		// pair gets its own 6h transient, so a later admin request continues with the pairs
		// whose transient is still missing — every language is reached, none forever.
		$dir   = wi_l10n_cache_dir();
		$files = ( '' !== $dir && is_dir( $dir ) ) ? (array) glob( $dir . '/*.mo' ) : array();
		$seen  = array();
		// Bound the work per admin request: a broken relay must never stall wp-admin for
		// dozens of locales. Typical sites cache 1-3; the rest follow on the next request.
		$budget = 5;
		foreach ( $files as $file ) {
			if ( $budget <= 0 ) {
				break;
			}
			$base = basename( (string) $file, '.mo' );
			foreach ( array( 'webinar-ignition', 'wi-prompter' ) as $domain ) {
				$prefix = $domain . '-';
				if ( 0 !== strpos( $base, $prefix ) ) {
					continue;
				}
				$locale = substr( $base, strlen( $prefix ) );
				$pair   = $domain . '|' . $locale;
				if ( '' === $locale || isset( $seen[ $pair ] ) ) {
					continue;
				}
				$seen[ $pair ] = 1;
				$key = 'wi_l10n_recheck_' . md5( $pair . '|' . wi_l10n_version() );
				if ( get_transient( $key ) ) {
					continue;
				}
				set_transient( $key, 1, 6 * HOUR_IN_SECONDS );
				$budget--;
				wi_l10n_revalidate( $domain, $locale );
			}
		}
	}
}
add_action( 'admin_init', 'wi_l10n_maybe_revalidate', 6 );

if ( ! function_exists( 'wi_l10n_maybe_revalidate_public' ) ) {
	/**
	 * Frontend-Nachlauf (Gegenpruefung Sonnet 26.11.2026, Punkt 3): `admin_init` erreicht nur
	 * Hosts, die ins Backend gehen. Ein Host, der nie dort war, bekam eine neue .mo nie. Diese
	 * Pruefung laeuft deshalb einmal pro Tag und Sprache auch auf einer Teilnehmerseite, fragt
	 * bedingt nach (If-None-Match, ein 304 kostet fast nichts) und nimmt nur die Sprache dieser
	 * Anfrage, damit eine Seite nie mehrere Dateien abwartet. Zwei Netzanfragen je Sprache und
	 * Tag, 2 s Frist, danach bleibt der Cache stehen.
	 */
	function wi_l10n_maybe_revalidate_public() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== strtoupper( (string) $_SERVER['REQUEST_METHOD'] ) ) {
			return;
		}
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( '' === (string) $locale ) {
			return;
		}
		foreach ( array( 'webinar-ignition', 'wi-prompter' ) as $domain ) {
			$key = 'wi_l10n_feday_' . md5( $domain . '|' . $locale );
			if ( get_transient( $key ) ) {
				continue;
			}
			set_transient( $key, 1, DAY_IN_SECONDS );
			wi_l10n_revalidate( $domain, $locale );
		}
	}
}
add_action( 'wp', 'wi_l10n_maybe_revalidate_public', 30 );

if ( ! function_exists( 'wi_l10n_prewarm_current' ) ) {
	/** Pull the current site/admin locale once per version so the first page is not delayed. */
	function wi_l10n_prewarm_current() {
		$flag = 'wi_l10n_prewarmed_' . wi_l10n_version();
		if ( get_option( $flag ) ) {
			return;
		}
		update_option( $flag, 1, false );

		$locales = array();
		$locales[] = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		if ( function_exists( 'get_user_locale' ) && is_user_logged_in() ) {
			$locales[] = get_user_locale();
		}
		foreach ( array_unique( array_filter( $locales ) ) as $loc ) {
			wi_l10n_ensure( 'webinar-ignition', $loc );
			wi_l10n_ensure( 'wi-prompter', $loc );
		}

		// Prune older version folders so uploads/wi-l10n does not grow forever.
		$u    = wp_upload_dir();
		$root = ! empty( $u['basedir'] ) ? $u['basedir'] . '/wi-l10n' : '';
		if ( '' !== $root && is_dir( $root ) ) {
			foreach ( (array) glob( $root . '/*', GLOB_ONLYDIR ) as $dir ) {
				if ( basename( $dir ) !== wi_l10n_version() ) {
					foreach ( (array) glob( $dir . '/*.mo' ) as $old ) {
						@unlink( $old ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
					}
					@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			}
		}
	}
}
add_action( 'admin_init', 'wi_l10n_prewarm_current', 5 );

if ( ! function_exists( 'wi_l10n_prompter_mofile' ) ) {
	/**
	 * The prompter loads its own textdomain only when the file already exists; give it the
	 * relay-backed path so a missing locale is fetched instead of silently staying English.
	 */
	function wi_l10n_prompter_mofile( $wp_locale ) {
		if ( '' === (string) $wp_locale ) {
			return '';
		}
		return wi_l10n_ensure( 'wi-prompter', $wp_locale );
	}
}

if ( ! function_exists( 'wi_l10n_mark_waiting' ) ) {
	/**
	 * Remember that a locale is waiting for its file, so the admin can be told calmly.
	 *
	 * Why this exists: while the relay is unreachable the page simply shows English, which looks
	 * like a broken translation. The host needs one calm sentence instead of a support ticket, and
	 * it must disappear by itself once the file arrives (Tobias 2026-11-02).
	 *
	 * @param string $domain Textdomain.
	 * @param string $locale Locale.
	 * @return void
	 */
	function wi_l10n_mark_waiting( $domain, $locale ) {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}
		$key  = 'wi_l10n_waiting_' . md5( (string) $domain . '|' . (string) $locale );
		$seen = (int) get_option( $key, 0 );
		if ( 0 === $seen ) {
			update_option( $key, time(), false );
		}
	}
}

if ( ! function_exists( 'wi_l10n_clear_waiting' ) ) {
	/**
	 * Drop the waiting marker once a file arrived.
	 *
	 * @param string $domain Textdomain.
	 * @param string $locale Locale.
	 * @return void
	 */
	function wi_l10n_clear_waiting( $domain, $locale ) {
		if ( ! function_exists( 'delete_option' ) ) {
			return;
		}
		$key = 'wi_l10n_waiting_' . md5( (string) $domain . '|' . (string) $locale );
		if ( '' !== (string) get_option( $key, '' ) ) {
			delete_option( $key );
		}
	}
}

if ( ! function_exists( 'wi_l10n_admin_notice' ) ) {
	/**
	 * One calm sentence while a language is on its way back.
	 *
	 * Text written by the texter (2026-11-02): short, no technical word, no blame, nothing to do.
	 * The source string is English like every other string in this plugin; while the relay is down
	 * there is no catalogue to translate it, so a German host reads it in English for those few
	 * seconds. That is the price of "100 % or English" and it is the cheaper one.
	 *
	 * @return void
	 */
	function wi_l10n_admin_notice() {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key = 'wi_l10n_waiting_' . md5( 'webinar-ignition|' . ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ) );
		$at  = (int) get_option( $key, 0 );
		if ( 0 === $at ) {
			return;
		}
		// Older than ten minutes: the relay is not coming back by itself, so stay quiet instead of
		// repeating a sentence that is no longer true.
		if ( ( time() - $at ) > 10 * MINUTE_IN_SECONDS ) {
			return;
		}
		echo '<div class="notice notice-info"><p>';
		echo esc_html__(
			'Your language is not here yet. It arrives by itself in about 30 seconds, and you do not need to do anything.',
			'webinar-ignition'
		);
		echo '</p></div>';
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'admin_notices', 'wi_l10n_admin_notice' );
}
