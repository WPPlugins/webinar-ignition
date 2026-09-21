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

		$base = apply_filters( 'wi_l10n_relay_base', WI_L10N_RELAY_BASE, $domain, $locale );
		$url  = trailingslashit( $base ) . 'l10n/' . rawurlencode( $domain ) . '/' . rawurlencode( $locale ) . '.mo';
		$resp = wp_remote_get( $url, array( 'timeout' => 5, 'redirection' => 3 ) );

		delete_transient( $lock_key );

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			set_transient( $neg_key, 1, 10 * MINUTE_IN_SECONDS );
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
		if ( is_string( $mofile ) && '' !== $mofile && file_exists( $mofile ) ) {
			return $mofile;
		}
		$locale = '';
		if ( is_string( $mofile ) && preg_match( '/-([A-Za-z0-9_\-]+)\.mo$/', $mofile, $m ) ) {
			$locale = $m[1];
		}
		if ( '' === $locale ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		}
		$locale = apply_filters( 'plugin_locale', $locale, $domain );
		$alt    = wi_l10n_ensure( $domain, $locale );
		return ( '' !== $alt ) ? $alt : $mofile;
	}
}
add_filter( 'load_textdomain_mofile', 'wi_l10n_filter_mofile', 20, 2 );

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
