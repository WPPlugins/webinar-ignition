<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function webinarignition_live_get_lead_by_email( $webinarId, $email, $is_protected = false ) {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads';

	if ( $is_protected ) {
		// B2 (2026-11-24): only a legacy, derived hash is resolved from a typed e-mail; a random
		// token never leaves by e-mail alone. Both old formulas count (with and without the lead
		// ID), but only for a row whose STORED hash really is that value (Nachpruefung 18:20).
		return $wpdb->get_row($wpdb->prepare( "SELECT hash_ID AS ID FROM {$table} WHERE email = %s AND app_id = %d AND ( hash_ID = SHA1(CONCAT(app_id, email)) OR hash_ID = SHA1(CONCAT(app_id, email, ID)) )", $email, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		return $wpdb->get_row( $wpdb->prepare( "SELECT ID FROM {$table} WHERE email = %s AND app_id = %d", $email, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

function webinarignition_get_lead( $webinarId, $leadId, $isAuto, $is_protected = false ) {

	global $wpdb;
	$leadTable = $wpdb->prefix . ( $isAuto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );

	if ( $is_protected ) {
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$leadTable} WHERE hash_ID = %s AND app_id = %d", $leadId, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	} else {
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$leadTable} WHERE id = %s AND app_id = %d", $leadId, $webinarId ), OBJECT );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

}

if ( ! function_exists( 'wi_lead_lookup_canonical' ) ) {
	/**
	 * Single-source-of-truth lid-to-lead-row lookup.
	 *
	 * Rules:
	 *   - 40-hex lid  -> hash_ID only (alias-table first, then direct, then SHA1 legacy). NEVER OR ID.
	 *   - numeric id  -> ID only. NEVER hash_ID.
	 *   - anything else -> null (no guess).
	 *
	 * This eliminates the absint(40-hex)-collision bug where e.g.
	 * absint('503c25d0...') = 503 wrongly matched a different lead's numeric ID.
	 *
	 * @param string|int  $lid_or_id    40-hex lid or numeric lead ID.
	 * @param object      $webinar_data Webinar campaign.
	 * @param bool        $allow_alias  Whether to try the hash-alias table first (default true).
	 * @return object|null Lead row or null.
	 */
	function wi_lead_lookup_canonical( $lid_or_id, $webinar_data, $allow_alias = true ) {
		if ( empty( $webinar_data ) || ! is_object( $webinar_data ) ) {
			return null;
		}
		global $wpdb;
		$webinar_id   = absint( $webinar_data->id );
		$is_evergreen = class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data );
		$table        = $wpdb->prefix . ( $is_evergreen ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		$raw          = trim( (string) $lid_or_id );
		if ( '' === $raw || $webinar_id < 1 ) {
			return null;
		}

		// Branch 1: 40-hex lid — hash_ID only, NEVER OR ID.
		if ( 40 === strlen( $raw ) && preg_match( '/^[a-f0-9]{40}$/i', $raw ) ) {
			if ( $allow_alias && function_exists( 'wi_lead_hash_alias_lookup_lead_row' ) ) {
				$row = wi_lead_hash_alias_lookup_lead_row( $raw, $webinar_id, $is_evergreen );
				if ( is_object( $row ) ) {
					return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row;
				}
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND hash_ID = %s LIMIT 1',
					$webinar_id,
					$raw
				),
				OBJECT
			);
			if ( is_object( $row ) ) {
				return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row;
			}
			// SHA1 legacy fallback (old registration path). B2 (2026-11-24): only a row whose
			// STORED hash is that legacy value. Otherwise anyone who knows an e-mail could compute
			// this value, open the page and read the real random token out of it.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND SHA1(CONCAT(app_id, email)) = %s AND hash_ID = SHA1(CONCAT(app_id, email)) LIMIT 1',
					$webinar_id,
					$raw
				),
				OBJECT
			);
			if ( is_object( $row ) ) {
				return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row;
			}
			// #Import-Bruecke (Tobias 2026-10-29, measured on webinarignition.com): a participant who
			// registered on the HARD-CODED campaign carries that campaign's lead hash forever, and
			// every mail of that campaign keeps sending it. After the HC -> GB import the page belongs
			// to the new campaign, so the hash was "unknown" here and the room turned into the
			// sign-up form ("This link is no longer valid"). The import memory knows which campaign
			// was taken over by which; the lookup follows that map ONE-DIRECTIONALLY (successor looks
			// into its sources, never the other way round) and only for an exact hash match.
			if ( function_exists( 'wi_hc_import_sources' ) && class_exists( 'WebinarignitionManager' ) ) {
				foreach ( wi_hc_import_sources( $webinar_id ) as $wi_src_id ) {
					$wi_src_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $wi_src_id );
					if ( ! is_object( $wi_src_data ) ) {
						continue;
					}
					$wi_src_auto  = WebinarignitionManager::webinarignition_is_auto_webinar( $wi_src_data );
					$wi_src_table = $wpdb->prefix . ( $wi_src_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$wi_src_row = $wpdb->get_row(
						$wpdb->prepare(
							'SELECT * FROM `' . $wi_src_table . '` WHERE app_id = %d AND hash_ID = %s LIMIT 1',
							(int) $wi_src_id,
							$raw
						),
						OBJECT
					);
					if ( is_object( $wi_src_row ) ) {
						$wi_src_row->wi_bridged_from = (int) $wi_src_id;
						return function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $wi_src_row, $webinar_data ) : $wi_src_row;
					}
				}
			}
			return null;
		}

		// Branch 2: numeric lead ID — ID only, NEVER hash_ID.
		if ( ctype_digit( $raw ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- WI lead table from fixed prefix slug.
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM `' . $table . '` WHERE app_id = %d AND ID = %d LIMIT 1',
					$webinar_id,
					(int) $raw
				),
				OBJECT
			);
			return is_object( $row ) ? ( function_exists( 'wi_hydrate_lead_row_for_display' ) ? wi_hydrate_lead_row_for_display( $row, $webinar_data ) : $row ) : null;
		}

		// Branch 3: unrecognised format — no guess.
		return null;
	}
}

if ( ! function_exists( 'wi_lid_is_external_request_value' ) ) {
	/**
	 * Is $lid exactly a lid value supplied by THIS request (GET ?lid / ?lead_id, POST lead/lid/lead_id)?
	 *
	 * Used by the raw-lookup hash gate so an internal caller that hands over a DB-derived id
	 * (cron, import, mail, an email-derived numeric id) is never mistaken for an external link.
	 *
	 * @param string $lid Value about to be looked up.
	 * @return bool
	 */
	function wi_lid_is_external_request_value( $lid ) {
		$lid = trim( (string) $lid );
		if ( '' === $lid ) {
			return false;
		}
		$candidates = array();
		foreach ( array( 'lid', 'lead_id' ) as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ) {
				$candidates[] = (string) $_GET[ $key ];
			}
		}
		foreach ( array( 'lead', 'lid', 'lead_id' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ) {
				$candidates[] = (string) $_POST[ $key ];
			}
		}
		foreach ( $candidates as $raw ) {
			$raw = trim( rawurldecode( (string) $raw ) );
			if ( '' !== $raw && $raw === $lid ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lid_request_context_allows_numeric' ) ) {
	/**
	 * Contexts in which a NON-hash request lid may legitimately resolve (host preview).
	 *
	 * @return bool
	 */
	function wi_lid_request_context_allows_numeric() {
		if ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request() ) {
			return true;
		}
		if ( function_exists( 'wi_participant_request_is_host_preview' ) && wi_participant_request_is_host_preview() ) {
			return true;
		}
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active() ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lid_own_campaign_from_cookie' ) ) {
	/**
	 * Kampagne aus dem signierten Cookie des Besuchers, dessen Lead-Kennung genau $lid ist.
	 *
	 * Gegenpruefung 2026-11-03 (Patchstack 35263): die alte Pruefung verglich nur die Lead-Kennung.
	 * Damit las ein Teilnehmer, der in Kampagne A als Lead 7 angemeldet ist, mit ?lid=7 die Zeile 7
	 * einer fremden Kampagne. Die Kampagne steht im selben signierten Cookie, also wird sie hier
	 * mitgelesen und die Abfrage danach eingegrenzt.
	 *
	 * Liest die Nutzlast direkt (keine Lead-Abfrage), damit das Gate sich nicht selbst aufruft.
	 *
	 * @param string $lid Numerische Lead-Kennung.
	 * @return int Webinar-Kennung, 0 wenn kein eigenes Cookie passt.
	 */
	function wi_lid_own_campaign_from_cookie( $lid ) {
		if ( ! ctype_digit( (string) $lid ) || ! defined( 'WI_WEBINAR_COOKIE_NAME' ) || ! function_exists( 'wi_webinar_cookie_unpack' ) ) {
			return 0;
		}
		foreach ( (array) $_COOKIE as $name => $value ) {
			if ( 0 !== strpos( (string) $name, WI_WEBINAR_COOKIE_NAME . '_' ) ) {
				continue;
			}
			$payload = wi_webinar_cookie_unpack( (string) $value );
			if ( ! is_array( $payload ) || empty( $payload['lead_id'] ) || empty( $payload['webinar_id'] ) ) {
				continue;
			}
			if ( (string) absint( $payload['lead_id'] ) === (string) $lid ) {
				return absint( $payload['webinar_id'] );
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_lid_matches_current_participant_cookie' ) ) {
	/**
	 * Is $lid the numeric lead id of THIS visitor's OWN signed campaign cookie?
	 *
	 * Delegates to wi_lid_own_campaign_from_cookie(), so every caller keeps working unchanged and
	 * the campaign is part of the same answer.
	 *
	 * @param string $lid Numeric lead id.
	 * @return bool
	 */
	function wi_lid_matches_current_participant_cookie( $lid ) {
		return 0 < wi_lid_own_campaign_from_cookie( $lid );
	}
}

if ( ! function_exists( 'wi_lid_is_hash' ) ) {
	/**
	 * Is this value exactly a WI lead hash, the participant's own 40-hex link token?
	 *
	 * One implementation for the whole plugin. `wi_qa_lid_hash_is_valid()` delegates here, so a
	 * change to the rule can never apply to only one half of the code again.
	 *
	 * @param string $lid Candidate value.
	 * @return bool
	 */
	function wi_lid_is_hash( $lid ) {
		$lid = trim( (string) $lid );
		return 40 === strlen( $lid ) && (bool) preg_match( '/^[a-f0-9]{40}$/i', $lid );
	}
}

if ( ! function_exists( 'wi_lead_new_hash_id' ) ) {
	/**
	 * Random participant token for a NEW lead row (B2, 2026-11-24).
	 *
	 * Five places used sha1( campaign + email + lead id ): anyone who knew the email could
	 * recompute the token and write to a stranger's row. New rows draw 64 random characters
	 * from the CSPRNG behind wp_generate_password() and hash them to the 40-hex shape every
	 * existing reader expects.
	 *
	 * @return string 40 lowercase hex characters.
	 */
	function wi_lead_new_hash_id() {
		return sha1( wp_generate_password( 64, true, true ) );
	}
}

if ( ! function_exists( 'wi_lead_hash_is_derived' ) ) {
	/**
	 * Was this row's hash_ID computed from public and typed values instead of drawn at random?
	 *
	 * Old rows carry sha1( campaign + email + lead id ), or sha1( campaign + email ) from the
	 * 2.2.17 migration. Both are recomputable, so they must not count as proof for a WRITE.
	 * Reading and confirming stay allowed, which is why only the write callers use the flag.
	 *
	 * @param object $row Lead row with hash_ID, app_id, email and ID.
	 * @return bool
	 */
	function wi_lead_hash_is_derived( $row ) {
		if ( ! is_object( $row ) || empty( $row->hash_ID ) ) {
			return false;
		}
		$hash = strtolower( trim( (string) $row->hash_ID ) );
		if ( '' === $hash ) {
			return false;
		}
		$app_id = isset( $row->app_id ) ? (string) $row->app_id : '';
		$email  = isset( $row->email ) ? (string) $row->email : '';
		$row_id = isset( $row->ID ) ? (int) $row->ID : 0;

		$candidates = array();
		if ( '' !== $app_id && '' !== $email && $row_id > 0 ) {
			$candidates[] = sha1( $app_id . $email . $row_id );
		}
		if ( '' !== $app_id && '' !== $email ) {
			$candidates[] = sha1( $app_id . $email );
		}
		foreach ( $candidates as $candidate ) {
			if ( hash_equals( $candidate, $hash ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_lead_write_hash_is_allowed' ) ) {
	/**
	 * May this hash prove identity for a WRITE? (B2, 2026-11-24)
	 *
	 * A random token is proof on its own. A derived, recomputable hash is not, unless the
	 * request also carries this browser's own signed campaign cookie for the same row. An
	 * administrator may always write.
	 *
	 * @param object $row Lead row with ID, app_id, email and hash_ID.
	 * @return bool
	 */
	function wi_lead_write_hash_is_allowed( $row ) {
		if ( ! wi_lead_hash_is_derived( $row ) ) {
			return true;
		}
		if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
			return true;
		}
		return function_exists( 'wi_lead_row_matches_own_cookie' )
			&& wi_lead_row_matches_own_cookie(
				isset( $row->ID ) ? (int) $row->ID : 0,
				isset( $row->app_id ) ? (int) $row->app_id : 0
			);
	}
}

if ( ! function_exists( 'wi_lead_own_row_from_request_lid' ) ) {
	/**
	 * Resolve a lead row from a lid that arrived in a REQUEST, and only if it is the caller's own.
	 *
	 * Patchstack 35263 (2026-11-03). The reported hole was not one query, it was two values: the
	 * gate inspected the raw `?lid`, the query used a second, differently filtered copy of it.
	 * `FILTER_SANITIZE_NUMBER_INT` strips letters and `absint()` collapses a 40-hex string to a
	 * small number, so `aaaa...aaa1` passed the gate as a hash and then read lead 1.
	 *
	 * This function removes the second value. It takes the request string, decides ONCE what it
	 * is, and queries exactly that string:
	 *
	 *   - 40-hex  -> `WHERE hash_ID = %s`      (the participant's own secret link token)
	 *   - numeric -> `WHERE ID = %d AND app_id = %d` (own id plus the campaign from the own cookie)
	 *   - anything else, or a stranger's id -> null, no query at all.
	 *
	 * A hash is never turned into a number and a number is never padded into a hash.
	 *
	 * @param string $raw   Raw request value (already unslashed/sanitized, not re-filtered).
	 * @param string $table Full lead table name (prefix plus fixed slug).
	 * @param bool   $for_write True when the caller is about to change the row. A derived
	 *                          (recomputable) hash is not proof for a write, so the resolver
	 *                          returns null; the same value still reads and confirms.
	 * @return object|null Lead row or null.
	 */
	function wi_lead_own_row_from_request_lid( $raw, $table, $for_write = false ) {
		global $wpdb;

		$raw   = trim( (string) $raw );
		$table = (string) $table;
		if ( '' === $raw || '' === $table ) {
			return null;
		}

		// Die Kampagne kommt aus demselben signierten Cookie wie die Lead-Kennung, nie aus der
		// Anfrage. Ohne Cookie gibt es keine Zahl und damit keine Abfrage.
		$is_hash         = wi_lid_is_hash( $raw );
		$wi_own_campaign = ( ! $is_hash && function_exists( 'wi_lid_own_campaign_from_cookie' ) )
			? wi_lid_own_campaign_from_cookie( $raw )
			: 0;
		$is_own          = ! $is_hash
			&& ctype_digit( $raw )
			&& strlen( $raw ) <= 18
			&& 0 < $wi_own_campaign;

		if ( ! $is_hash && ! $is_own ) {
			return null;
		}
		if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $raw ) ) {
			return null;
		}

		// Der Tabellenname ist Plugin-Prefix plus fester Slug, kein Eingabewert.
		if ( $is_hash ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table is the plugin prefix plus a fixed slug.
			$wi_sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE hash_ID = %s LIMIT 1", strtolower( $raw ) );
		} else {
			// Kampagne mitgeschrieben: die Kennung allein ist je Kampagne vergeben.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table is the plugin prefix plus a fixed slug.
			$wi_sql = $wpdb->prepare( "SELECT * FROM `{$table}` WHERE ID = %d AND app_id = %d LIMIT 1", (int) $raw, $wi_own_campaign );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
		$wi_row = $wpdb->get_row( $wi_sql, OBJECT );

		// B2 (2026-11-24): a recomputable hash proves who someone is for reading, not for
		// writing. The own signed browser cookie stays a second proof, so a participant who
		// follows an old link in their own browser keeps full access. A stranger with only
		// the recomputable value gets null.
		if ( $for_write && $is_hash && ! wi_lead_write_hash_is_allowed( $wi_row ) ) {
			return null;
		}

		return $wi_row;
	}
}

if ( ! function_exists( 'wi_lead_request_lid_value' ) ) {
	/**
	 * The raw lid a registration request carried, exactly as it arrived.
	 *
	 * One place decides which request field is the identity, so the three anonymous
	 * registration handlers cannot drift apart again. The value is NOT filtered here: it goes
	 * into wi_lead_own_row_from_request_lid(), which decides once what it is (40-hex hash or
	 * numeric id) and then queries exactly that.
	 *
	 * @return string Raw request value, empty when the request carried none.
	 */
	function wi_lead_request_lid_value() {
		foreach ( array( 'lid', 'hash', 'lead_id' ) as $wi_field ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the calling handler verified its nonce.
			if ( isset( $_POST[ $wi_field ] ) && is_scalar( $_POST[ $wi_field ] ) ) {
				$wi_value = trim( (string) wp_unslash( $_POST[ $wi_field ] ) );
				if ( '' !== $wi_value ) {
					return $wi_value;
				}
			}
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the calling handler verified its nonce.
		if ( isset( $_GET['lid'] ) && is_scalar( $_GET['lid'] ) ) {
			return trim( (string) wp_unslash( $_GET['lid'] ) );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_lead_row_matches_own_cookie' ) ) {
	/**
	 * Does THIS browser's own signed campaign cookie point at the given lead row?
	 *
	 * The second proof next to the request lid: a participant who returns in the same browser
	 * carries a signed cookie with lead id plus campaign. The cookie is signed, so a typed
	 * e-mail alone can never produce this answer.
	 *
	 * @param int $lead_id    Numeric lead row id.
	 * @param int $webinar_id Campaign id of the row.
	 * @return bool
	 */
	function wi_lead_row_matches_own_cookie( $lead_id, $webinar_id ) {
		$lead_id    = absint( $lead_id );
		$webinar_id = absint( $webinar_id );
		if ( $lead_id < 1 || $webinar_id < 1 || ! function_exists( 'wi_lid_own_campaign_from_cookie' ) ) {
			return false;
		}
		return $webinar_id === (int) wi_lid_own_campaign_from_cookie( $lead_id );
	}
}

if ( ! function_exists( 'wi_external_lid_lookup_is_denied' ) ) {
	/**
	 * Hash gate for the RAW lookup path (FUND C follow-up, 2026-10-02).
	 *
	 * A personal participant link ALWAYS carries a 40-hex hash; a bare numeric/other lead id
	 * arriving as a request value (?lid=, POST lead=, ?lead_id=) is NEVER proof of identity.
	 * Many raw readers passed the request lid straight into webinarignition_get_lead_info(), so
	 * the gate lives here ONCE and denies exactly that case — a stranger's name/e-mail can no
	 * longer be resolved from a guessed numeric id.
	 *
	 * Allowed, by design:
	 *   - a 40-hex hash (identity) and the merge placeholder [lead_id],
	 *   - host preview (wi_is_host_preview_request / wi_participant_request_is_host_preview /
	 *     wi_live_room_host_preview_identity_active),
	 *   - the participant's OWN numeric id echoed from their own signed wi_wcx cookie.
	 *
	 * Internal callers hand over a DB-derived id, so wi_lid_is_external_request_value() is false
	 * and they are untouched (e.g. the DOI/email TY path resolves a numeric id it just looked up).
	 *
	 * @param string $lid Value about to be looked up.
	 * @return bool True when the raw lookup must be denied.
	 */
	function wi_external_lid_lookup_is_denied( $lid ) {
		$lid = trim( (string) $lid );
		if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return false;
		}
		if ( 40 === strlen( $lid ) && preg_match( '/^[a-f0-9]{40}$/i', $lid ) ) {
			return false;
		}
		if ( ! wi_lid_is_external_request_value( $lid ) ) {
			return false;
		}
		if ( wi_lid_request_context_allows_numeric() ) {
			return false;
		}
		if ( wi_lid_matches_current_participant_cookie( $lid ) ) {
			return false;
		}
		return true;
	}
}

function webinarignition_get_lead_info( $leadId, $webinar_data, $protected = true ) {
	if ( ! $webinar_data ) {
		return null;
	}
	if ( function_exists( 'wi_external_lid_lookup_is_denied' ) && wi_external_lid_lookup_is_denied( $leadId ) ) {
		return null;
	}
	return wi_lead_lookup_canonical( $leadId, $webinar_data, true );
}

if ( ! function_exists( 'wi_get_preview_fallback_lead_hash_for_campaign' ) ) {
	/**
	 * Latest lead hash for preview redirects when lid is missing or still the email placeholder.
	 *
	 * @param int      $webinar_id   Campaign id.
	 * @param object   $webinar_data Webinar object.
	 * @return string  hash_ID or empty.
	 */
	function wi_get_preview_fallback_lead_hash_for_campaign( $webinar_id, $webinar_data ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id < 1 || empty( $webinar_data ) || ! class_exists( 'WebinarignitionManager' ) ) {
			return '';
		}
		global $wpdb;
		$is_auto = WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data );
		$table   = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT hash_ID FROM `{$table}` WHERE app_id = %d AND hash_ID IS NOT NULL AND hash_ID != '' ORDER BY ID DESC LIMIT 1",
				$webinar_id
			),
			OBJECT
		);
		return ( $row && ! empty( $row->hash_ID ) ) ? (string) $row->hash_ID : '';
	}
}
