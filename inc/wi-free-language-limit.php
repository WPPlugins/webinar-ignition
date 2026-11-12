<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wi_free_language_is_free() {
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return true;
	}
	return ! webinarignition_fs()->can_use_premium_code();
}

/**
 * The active language, or the site language as a stand-in when nothing was picked yet.
 *
 * Deliberately does not write. It used to persist the site locale on first read, which
 * meant a downgrade silently answered the one question only the host can answer — and
 * because the answer looked like a decision, nothing ever asked him. Webinars in three
 * languages then stayed published side by side on a plan that allows one.
 */
function wi_free_language_get_active() {
	$locale = get_option( 'webinarignition_free_active_lang', '' );
	return ( '' === $locale ) ? get_locale() : $locale;
}

/**
 * Has the host actually picked a language?
 *
 * Kept as its own flag rather than "is the option set", so a value left behind by the
 * old read-time write does not pass as a decision.
 */
function wi_free_language_has_decision() {
	return '1' === (string) get_option( 'webinarignition_free_lang_decided', '' );
}

function wi_free_language_set_active( $locale ) {
	$locale = sanitize_text_field( $locale );
	if ( empty( $locale ) ) {
		$locale = get_locale();
	}
	update_option( 'webinarignition_free_active_lang', $locale );
	update_option( 'webinarignition_free_lang_decided', '1' );
}

function wi_free_language_disable() {
	delete_option( 'webinarignition_free_active_lang' );
	delete_option( 'webinarignition_free_lang_decided' );
}

/**
 * The language root of a locale — the part before the first underscore.
 *
 * Lets a short code like 'en' and a full WP locale like 'en_US' count as the same
 * language. Purely comparative, never writes.
 *
 * @param string $locale
 * @return string
 */
function wi_free_language_primary( $locale ) {
	$locale = (string) $locale;
	$pos    = strpos( $locale, '_' );
	return ( false === $pos ) ? $locale : substr( $locale, 0, $pos );
}

/**
 * Is this webinar one where participants can actively attend now or soon?
 *
 * Two axes decide: `webinar_status` says published vs. draft, `webinar_switch`
 * carries the live state (live/countdown/closed/replay). The ended states
 * (replay, closed, redirect) live in `webinar_switch`, never in
 * `webinar_status` — so both fields must be consulted, otherwise ended webinars
 * count as a language conflict and would be drafted by the language choice,
 * killing paid replay access for ended webinars in other languages.
 *
 * @param object $data Webinar data object.
 * @return bool
 */
function wi_free_language_is_active_status( $data ) {
	if ( ! is_object( $data ) ) {
		return false;
	}
	$status = isset( $data->webinar_status ) ? (string) $data->webinar_status : '';
	if ( '' === $status || 'draft' === $status ) {
		return false;
	}
	$switch = isset( $data->webinar_switch ) ? (string) $data->webinar_switch : '';
	$ended  = array( 'replay', 'closed', 'redirect', 'unsubscribe' );
	return ! in_array( $switch, $ended, true );
}

/**
 * Which languages currently have published webinars, and how many each.
 *
 * @return array<string,int> locale => count, highest count first.
 */
function wi_free_language_published_locales() {
	static $wi_published_cache = null;
	if ( null !== $wi_published_cache ) {
		return $wi_published_cache;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition';
	$rows  = $wpdb->get_results( "SELECT ID FROM {$table} ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB
	$out   = array();
	if ( ! is_array( $rows ) ) {
		$wi_published_cache = $out;
		return $out;
	}
	$roots = array();
	$rep   = array();
	foreach ( $rows as $row ) {
		$data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $row->ID );
		if ( ! $data || ! is_object( $data ) ) {
			continue;
		}
		if ( ! wi_free_language_is_active_status( $data ) ) {
			continue;
		}
		$lang = isset( $data->webinar_lang ) && '' !== (string) $data->webinar_lang
			? (string) $data->webinar_lang
			: 'en_US';
		$root = wi_free_language_primary( $lang );
		if ( ! isset( $rep[ $root ] ) ) {
			$rep[ $root ] = $lang;
		}
		$roots[ $root ] = isset( $roots[ $root ] ) ? $roots[ $root ] + 1 : 1;
	}
	foreach ( $roots as $root => $count ) {
		$out[ $rep[ $root ] ] = $count;
	}
	arsort( $out );
	$wi_published_cache = $out;
	return $out;
}

/**
 * Answer the question ourselves when there is only one possible answer.
 *
 * One published language (or none) leaves nothing to choose and nothing to lose, so
 * asking would be noise. Only a real conflict — published webinars in more than one
 * language — is worth stopping the host for.
 *
 * @return bool True when the decision is now settled.
 */
function wi_free_language_settle_if_unambiguous() {
	if ( wi_free_language_has_decision() ) {
		return true;
	}
	$locales = wi_free_language_published_locales();
	if ( count( $locales ) > 1 ) {
		return false;
	}
	$only = ( 1 === count( $locales ) ) ? (string) key( $locales ) : get_locale();
	wi_free_language_set_active( $only );
	return true;
}

/**
 * Must the host pick a language before he may touch webinar settings again?
 *
 * The gate is armed by the real conflict itself — published webinars spanning several
 * languages — not by a stored decision flag. A decision flag set earlier must not
 * survive an upgrade→downgrade cycle and silently keep several languages published
 * on a plan that allows one: the conflict is the truth, the flag is only a memory of
 * an unambiguous state.
 */
function wi_free_language_decision_pending() {
	if ( ! wi_free_language_is_free() ) {
		return false;
	}
	if ( wi_free_language_has_decision() ) {
		return count( wi_free_language_published_locales() ) > 1;
	}
	return ! wi_free_language_settle_if_unambiguous();
}

function wi_free_language_get_name( $locale ) {
	if ( 'en_US' === $locale ) {
		return 'English';
	}
	// Offline first (inc/wi-locale-names.php): wp_get_available_translations() asks
	// api.wordpress.org and caches only a success — on a server whose DNS blocks that host the
	// language list cost 5 s per call (measured 2026-11-02 on the OpenLiteSpeed VPS).
	if ( function_exists( 'wi_locale_native_name' ) ) {
		$native = wi_locale_native_name( $locale );
		if ( '' !== $native ) {
			return $native;
		}
	}
	if ( ! function_exists( 'wp_get_available_translations' ) ) {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';
	}
	$translations = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();
	return isset( $translations[ $locale ] ) ? $translations[ $locale ]['native_name'] : $locale;
}

function wi_free_language_can_publish( $webinar_id, $webinar_lang ) {
	if ( ! wi_free_language_is_free() ) {
		return array( 'can' => true );
	}
	$active_lang = wi_free_language_get_active();
	$webinar_root = wi_free_language_primary( $webinar_lang );
	$active_root  = wi_free_language_primary( $active_lang );
	if ( '' !== $webinar_root && '' !== $active_root && $webinar_root === $active_root ) {
		return array( 'can' => true );
	}
	$active_name = wi_free_language_get_name( $active_lang );
	return array(
		'can'     => false,
		'message' => sprintf(
			/* translators: %1$s: active language, %2$s: webinar language */
			__( 'Deine aktive Sprache ist "%1$s". Dieses Webinar ist auf "%2$s". Um Webinare in verschiedenen Sprachen zu veröffentlichen, upgrade auf Plus. Du kannst die aktive Sprache in der Übersicht wechseln.', 'webinar-ignition' ),
			$active_name,
			wi_free_language_get_name( $webinar_lang )
		),
	);
}

/**
 * Apply a language choice: pause active webinars in the other languages and
 * restore paused webinars in the chosen language.
 *
 * "Paused" (`wi_webinar_paused`) is deliberately separate from a real draft: a
 * paused webinar is finished and was published, but is temporarily off because
 * the free tier allows only one language. Real drafts (unfinished) are never
 * touched. Pausing is reversible — choosing the language again restores them.
 *
 * The webinar stays `webinar_status = draft` underneath so that all
 * participant-facing code (registration, mail, replay) keeps blocking it without
 * any change there; the `wi_webinar_paused` flag is what lets the admin list
 * tell "paused" apart from a genuine draft.
 *
 * @param string $keep_locale Locale the host chose to keep active.
 * @return array{paused:int,restored:int}
 */
function wi_free_language_apply_language_choice( $keep_locale ) {
	global $wpdb;
	$table    = $wpdb->prefix . 'webinarignition';
	$rows     = $wpdb->get_results( "SELECT ID FROM {$table} ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB
	$paused   = 0;
	$restored = 0;
	foreach ( $rows as $row ) {
		$id   = (int) $row->ID;
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		if ( ! $data || ! is_object( $data ) ) {
			continue;
		}
		$lang       = isset( $data->webinar_lang ) ? (string) $data->webinar_lang : 'en_US';
		$lang_root  = wi_free_language_primary( $lang );
		$keep_root  = wi_free_language_primary( $keep_locale );
		$same_lang  = ( '' !== $lang_root && '' !== $keep_root && $lang_root === $keep_root );
		$raw  = get_option( 'webinarignition_campaign_' . $id );
		if ( $raw && is_object( $raw ) ) {
			// Clone before mutating: get_option() may return the object-cache handle,
			// and update_option() skips the write when old and new compare equal.
			$raw = clone $raw;
		} else {
			$raw = $data;
		}

		if ( ! $same_lang ) {
			// Pause active webinars in the other languages.
			if ( wi_free_language_is_active_status( $data ) ) {
				$raw->webinar_status    = 'draft';
				$raw->wi_webinar_paused = 1;
				update_option( 'webinarignition_campaign_' . $id, $raw );
				++$paused;
			}
		} elseif ( ! empty( $raw->wi_webinar_paused ) ) {
			// Restore webinars paused by a previous language choice.
			if ( ! isset( $raw->webinar_status ) || 'draft' === (string) $raw->webinar_status ) {
				$raw->webinar_status = 'published';
			}
			unset( $raw->wi_webinar_paused );
			update_option( 'webinarignition_campaign_' . $id, $raw );
			++$restored;
		}
	}
	return array(
		'paused'   => $paused,
		'restored' => $restored,
	);
}

/**
 * Restore every webinar paused by the free-tier language limit.
 *
 * The premium tier has no language switch, so a host who upgraded after hitting the
 * free limit would otherwise have no way back: the paused webinars stay draft forever.
 * This is the single button that undoes the pause — it never pauses anything and never
 * touches a real draft (one without the `wi_webinar_paused` flag).
 *
 * @return int Number of webinars restored.
 */
function wi_free_language_restore_all_paused() {
	global $wpdb;
	$table    = $wpdb->prefix . 'webinarignition';
	$rows     = $wpdb->get_results( "SELECT ID FROM {$table} ORDER BY ID DESC", OBJECT ); // phpcs:ignore WordPress.DB
	$restored = 0;
	foreach ( $rows as $row ) {
		$id  = (int) $row->ID;
		$raw = get_option( 'webinarignition_campaign_' . $id );
		if ( $raw && is_object( $raw ) ) {
			// Clone before mutating: get_option() may return the object-cache handle,
			// and update_option() skips the write when old and new compare equal.
			$raw = clone $raw;
		} else {
			continue;
		}
		if ( empty( $raw->wi_webinar_paused ) ) {
			// A genuine draft is never touched — only webinars flagged as paused are restored.
			continue;
		}
		if ( ! isset( $raw->webinar_status ) || 'draft' === (string) $raw->webinar_status ) {
			$raw->webinar_status = 'published';
		}
		unset( $raw->wi_webinar_paused );
		update_option( 'webinarignition_campaign_' . $id, $raw );
		++$restored;
	}
	return $restored;
}

/**
 * Is this webinar paused by the free-tier language limit?
 *
 * @param object $data Webinar data object.
 * @return bool
 */
function wi_free_language_is_paused( $data ) {
	return ( is_object( $data ) && ! empty( $data->wi_webinar_paused ) );
}
