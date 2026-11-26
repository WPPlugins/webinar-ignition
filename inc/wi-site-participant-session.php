<?php
/**
 * WebinarIgnition — Site-wide participant identity (wi_psn cookie).
 *
 * Remembers name/email across all WI pages after any registration, without
 * creating WordPress subscriber accounts. Per-campaign wi_wcx_* cookies remain
 * for room access; wi_psn is identity + grid/reg prefill only.
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WI_SITE_PARTICIPANT_COOKIE_NAME' ) ) {
	define( 'WI_SITE_PARTICIPANT_COOKIE_NAME', 'wi_psn' );
}

if ( ! defined( 'WI_SITE_PARTICIPANT_TTL' ) ) {
	define( 'WI_SITE_PARTICIPANT_TTL', 30 * DAY_IN_SECONDS );
}

if ( ! function_exists( 'wi_site_participant_session_enabled' ) ) {
	/**
	 * Site-wide participant session is always on; filter for dev override only.
	 *
	 * @return bool
	 */
	function wi_site_participant_session_enabled() {
		return (bool) apply_filters( 'webinarignition_site_participant_session', true );
	}
}

if ( ! function_exists( 'wi_site_participant_key' ) ) {
	/**
	 * HMAC secret for wi_psn (distinct salt from wi_wcx).
	 *
	 * @return string
	 */
	function wi_site_participant_key() {
		if ( function_exists( 'wi_webinar_cookie_key' ) ) {
			return hash( 'sha256', 'wi-site-participant|' . wi_webinar_cookie_key() );
		}
		return hash( 'sha256', 'wi-site-participant|' . wp_salt( 'auth' ) );
	}
}

if ( ! function_exists( 'wi_site_participant_pack' ) ) {
	/**
	 * @param string $email        Participant email.
	 * @param string $display_name Display name.
	 * @param int    $exp          Expiry unix timestamp.
	 * @return string
	 */
	function wi_site_participant_pack( $email, $display_name, $exp ) {
		$email        = sanitize_email( (string) $email );
		$display_name = sanitize_text_field( (string) $display_name );
		$name_b64     = rtrim( strtr( base64_encode( $display_name ), '+/', '-_' ), '=' );
		$body         = $email . '|' . $name_b64 . '|' . (int) $exp;
		$sig          = hash_hmac( 'sha256', $body, wi_site_participant_key() );
		return $body . '.' . $sig;
	}
}

if ( ! function_exists( 'wi_site_participant_unpack' ) ) {
	/**
	 * @param string $raw Cookie value.
	 * @return array|false
	 */
	function wi_site_participant_unpack( $raw ) {
		if ( ! is_string( $raw ) ) {
			return false;
		}
		// The signature is separated by the LAST dot, not the first: the body starts with
		// the e-mail address, and every real address contains a dot ("name@example.com").
		// Splitting at the first dot (the old code) cut the address in half, so the HMAC
		// never matched and the cookie was unreadable for every real participant. The HMAC
		// itself is hex, so it holds no dot and the last one is always the separator.
		$pos = strrpos( $raw, '.' );
		if ( false === $pos ) {
			return false;
		}
		$body               = substr( $raw, 0, $pos );
		$sig                = substr( $raw, $pos + 1 );
		$expected           = hash_hmac( 'sha256', $body, wi_site_participant_key() );
		if ( ! hash_equals( $expected, (string) $sig ) ) {
			return false;
		}
		$parts = explode( '|', $body, 3 );
		if ( 3 !== count( $parts ) ) {
			return false;
		}
		$exp = (int) $parts[2];
		if ( $exp < time() ) {
			return false;
		}
		$email = sanitize_email( (string) $parts[0] );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}
		$name_raw = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
		$name     = false !== $name_raw ? sanitize_text_field( (string) $name_raw ) : '';
		$chunks   = preg_split( '/\s+/', $name, 2 );
		return array(
			'email'        => $email,
			'display_name' => $name,
			'first_name'   => isset( $chunks[0] ) ? $chunks[0] : '',
			'last_name'    => isset( $chunks[1] ) ? $chunks[1] : '',
			'exp'          => $exp,
		);
	}
}

if ( ! function_exists( 'wi_participant_host_listed_in_campaign' ) ) {
	/**
	 * AJAX-safe "is this e-mail an additional host (Tab 8) of this campaign?" check.
	 *
	 * Built on WordPress core plus the campaign row only — deliberately NOT on
	 * wi_user_is_listed_console_host() (inc/wi-frontend-functions.php:748). admin-ajax, where the
	 * real auto-registration runs, never loads that file; a dependency on it would make this
	 * guard fail OPEN in exactly the request that matters (the FUND 1 trap). The raw
	 * host_member_email_1..host_member_count fields carry the same information and exist on every
	 * WebinarignitionManager::webinarignition_get_webinar_data() row.
	 *
	 * Difference to wi_user_is_listed_console_host(): that one additionally requires the
	 * multiple-hosts option/powerup. Here a listed host is a host — the guard is deliberately
	 * fail-closed, so it may block where the console would merely not grant access.
	 *
	 * @param int    $webinar_id Campaign id.
	 * @param string $email      E-mail to look up.
	 * @return bool
	 */
	function wi_participant_host_listed_in_campaign( $webinar_id, $email ) {
		$webinar_id = absint( $webinar_id );
		$email      = sanitize_email( (string) $email );
		if ( $webinar_id < 1 || '' === $email ) {
			return false;
		}
		if ( ! class_exists( 'WebinarignitionManager' ) || ! method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$count = isset( $webinar_data->host_member_count ) ? (int) $webinar_data->host_member_count : 0;
		if ( $count < 1 ) {
			return false;
		}
		$needle = strtolower( $email );
		for ( $x = 1; $x <= $count; $x++ ) {
			$key = 'host_member_email_' . $x;
			if ( empty( $webinar_data->{$key} ) ) {
				continue;
			}
			if ( strtolower( sanitize_email( (string) $webinar_data->{$key} ) ) === $needle ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_participant_cookie_block_foreign_host' ) ) {
	/**
	 * Stufe A guard: must this request be stopped from receiving a participant cookie?
	 *
	 * A logged-in host/admin must never be handed a FOREIGN participant identity — not by an
	 * import, not by opening a link like ?register-now&login=true&e=… , not by opening a
	 * participant's room lid. He may still test himself: when the e-mail is his own, the cookie
	 * is issued exactly as before. Anonymous visitors (the normal participant) are never touched
	 * — for them this returns false, so the participant journey is byte-for-byte unchanged.
	 *
	 * Host detection is computed HERE from WordPress core only, because the real live
	 * registrations run through admin-ajax: admin-ajax sets WP_ADMIN, so the front-end includes
	 * (and with them wi_current_user_can_live_host_controls()) are never loaded there. The old
	 * function_exists() gate therefore failed OPEN in exactly the request that matters most
	 * (callback.php:1821 auto-registration). is_user_logged_in(), wp_get_current_user(),
	 * user_can() and the WP_User role list exist in every context — front end, admin, AJAX,
	 * cron, REST — so this guard can no longer fail open.
	 *
	 * "Host" here is deliberately NOT the broad front-end "live host controls" set. That one
	 * (inc/wi-frontend-functions.php:707) is `manage_options || edit_published_pages`; a plain
	 * editor/redakteur registering as a participant must keep his own participant identity
	 * (§15 — real participants with an edit right lose nothing). We therefore block only:
	 *   - site administrators: user_can( $user, 'manage_options' );
	 *   - the WebinarIgnition host role `webinarignition_host` (registered in
	 *     inc/callback2.php:5949-5962). The host role carries edit_published_pages but never
	 *     manage_options, so a pure capability check would miss it and a pure "editor" check
	 *     would wrongly catch editors — the role list is what separates a real host from a
	 *     normal editor.
	 * NOT included: `webinarignition_support` — that role is a subscriber clone
	 * (inc/callback2.php:5972) and a support person is as likely a viewer; blocking him would
	 * take a real participant's identity. `webinarignition_admin` is listed nowhere as an
	 * add_role() in this codebase and is therefore not blocked here either.
	 * Everything else (anonymous participant, logged-in editor without the WI host role) passes.
	 *
	 * Second host signal (Tobias 2026-10-02): a logged-in user who is listed as an additional host
	 * in the campaign's Tab 8 list (host_member_email_1..host_member_count) counts as host for
	 * THAT campaign even without a WI role — a foreign identity is blocked for him too. This check
	 * runs only when the caller knows the campaign id ($webinar_id > 0); it reads the raw fields
	 * through wi_participant_host_listed_in_campaign(), which needs WordPress core and the campaign
	 * row only and therefore also works in admin-ajax. The administrator / webinarignition_host
	 * checks above stay active with or without $webinar_id, so existing callers are unchanged
	 * (the parameter defaults to 0 = skip the list check).
	 *
	 * wi_current_user_can_live_host_controls() is intentionally not consulted even when it is
	 * loaded: it returns true for edit_published_pages, which would strip a participant editor's
	 * identity and violate that same §15 rule.
	 *
	 * Known boundary (Stufe B FUND 1d, 2026-10-02): foreignness is decided by comparing the
	 * RESOLVED e-mail against the host address. A lead row that carries only a name and no e-mail
	 * cannot be compared, so it is not blocked — deliberately, not by oversight. The Tab-8 host
	 * list (host_member_email_1..N) holds e-mails only, so a name-based match is not possible.
	 *
	 * @param string $email      E-mail the cookie would carry. Empty = unknown → never blocked.
	 * @param int    $webinar_id Optional campaign id for the Tab 8 additional-host check (0 = skip).
	 * @return bool True when the cookie must NOT be set.
	 */
	function wi_participant_cookie_block_foreign_host( $email, $webinar_id = 0 ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return false;
		}
		$user = wp_get_current_user();
		if ( ! is_object( $user ) || empty( $user->ID ) ) {
			return false;
		}
		$email = sanitize_email( (string) $email );
		if ( '' === $email ) {
			return false;
		}
		// Self-test is always allowed, whatever the host signal: own e-mail → never blocked.
		$own = ! empty( $user->user_email ) ? sanitize_email( (string) $user->user_email ) : '';
		if ( '' !== $own && strtolower( $own ) === strtolower( $email ) ) {
			return false;
		}
		$is_host = function_exists( 'user_can' ) && user_can( $user, 'manage_options' );
		if ( ! $is_host && ! empty( $user->roles ) ) {
			$roles   = (array) $user->roles;
			$is_host = in_array( 'webinarignition_host', $roles, true );
		}
		if ( ! $is_host && absint( $webinar_id ) > 0 && function_exists( 'wi_participant_host_listed_in_campaign' ) ) {
			// The list holds HOST e-mails, so the logged-in user's own address is the needle —
			// not the foreign target address the cookie would carry.
			$is_host = wi_participant_host_listed_in_campaign( absint( $webinar_id ), $own );
		}
		return (bool) $is_host;
	}
}

if ( ! function_exists( 'wi_participant_identity_is_foreign_for_current_host' ) ) {
	/**
	 * Stufe B FUND 1 (2026-10-02): the Stufe-A guard also has to cover READING.
	 *
	 * A logged-in host/admin may open a participant link with ?wi_ptab=… (or an old campaign
	 * cookie). Stufe A only stopped the WRITE, so the readers happily handed him the foreign
	 * name + address for the form / room. This wrapper calls the same, already-verified guard
	 * with the RESOLVED (foreign) address — his own identity stays readable (self-test),
	 * anonymous visitors and real participants are untouched.
	 *
	 * @param array|null $identity   Resolved identity (needs an 'email').
	 * @param int        $webinar_id Optional campaign id for the Tab 8 additional-host check.
	 * @return bool True when this identity must NOT be handed out to the current host.
	 */
	function wi_participant_identity_is_foreign_for_current_host( $identity, $webinar_id = 0 ) {
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_participant_cookie_block_foreign_host' ) ) {
			return false;
		}
		return (bool) wi_participant_cookie_block_foreign_host( (string) $identity['email'], absint( $webinar_id ) );
	}
}

if ( ! function_exists( 'wi_participant_lead_is_foreign_for_current_host' ) ) {
	/**
	 * Stufe B FUND 1 (2026-10-02) — the guard for a RESOLVED lead ROW, used by the one central
	 * resolver wi_resolve_participant_lead() (inc/Functions/extra_functions.php) and by the
	 * calendar export that resolves through wi_lead_lookup_canonical() first. It runs the same
	 * already-verified e-mail guard (wi_participant_identity_is_foreign_for_current_host()).
	 *
	 * Host preview is EXEMPT and is checked HERE so every caller agrees: while
	 * wi_is_host_preview_request() / wi_live_room_host_preview_identity_active() is true the host
	 * deliberately wants to see the participant's data (preview page, ?preview, host_view,
	 * ?lid=11111). The normal host visit without a preview is blocked.
	 *
	 * Known boundary (documented, not guessed): a lead with a name but no e-mail cannot be
	 * compared against the host address, so it is not classified as foreign and passes. There is
	 * no name-based Tab-8 list in the campaign row to match against (the list holds e-mails only).
	 *
	 * @param object      $lead         Resolved lead row (may carry an e-mail).
	 * @param object|null $webinar_data Campaign row.
	 * @return bool True when this lead must NOT be handed to the current user.
	 */
	function wi_participant_lead_is_foreign_for_current_host( $lead, $webinar_data = null ) {
		if ( ! is_object( $lead ) ) {
			return false;
		}
		// Preview first: this is the one case where the host is meant to see the foreign lead.
		if ( function_exists( 'wi_is_host_preview_request' ) && wi_is_host_preview_request( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
			return false;
		}
		$email = isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '';
		if ( '' === $email && function_exists( 'wi_lead_resolve_email' ) && is_object( $webinar_data ) ) {
			$email = sanitize_email( (string) wi_lead_resolve_email( $lead, $webinar_data ) );
		}
		if ( '' === $email ) {
			// Name-only lead: no comparable address — cannot prove it foreign, so never block.
			return false;
		}
		$webinar_id = is_object( $webinar_data ) && ! empty( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		// Host-Test (2026-11-03): der Seiten-Administrator klickt einen echten Teilnehmerlink und
		// will den Raum sehen. Er liest dieselbe Zeile ohnehin in der Registranten-Konsole, das
		// Lesen ist für ihn also kein Geheimnis; gezählt wird sein Besuch trotzdem nicht
		// (wi_ajax_skip_lead_status_write + wi_funnel_event_ajax). Die Ausnahme hängt an der Lid
		// aus dem AUFRUF, nicht am Hash dieser Zeile: der ist nach dem Auflösen immer 40-hex und
		// würde jeden Aufrufer freischalten, der eine fremde Zeile auflöst (Kalender-Export,
		// inc/wi-frontend-functions.php). Sein eigener Lead bleibt ein echter Teilnehmer-Besuch,
		// deshalb die E-Mail-Prüfung. Redakteure und die Rolle `webinarignition_host` bleiben
		// gesperrt, und wi_participant_cookie_block_foreign_host() bleibt unverändert.
		if ( function_exists( 'wi_request_is_admin_participant_test' )
			&& wi_request_is_admin_participant_test()
			&& ! ( function_exists( 'wi_lead_row_belongs_to_current_user' ) && wi_lead_row_belongs_to_current_user( $lead, $email ) ) ) {
			return false;
		}
		return function_exists( 'wi_participant_identity_is_foreign_for_current_host' )
			&& wi_participant_identity_is_foreign_for_current_host( array( 'email' => $email ), $webinar_id );
	}
}

/*
 * ---------------------------------------------------------------------------------------------
 * Stufe B (2026-10-02): the TAB-BOUND participant handle (Gabelung 1 + 3, Tobias).
 *
 * The registration must NOT make the visitor known browser-wide. Instead it hands out a random
 * handle that travels in the ADDRESS (`?wi_ptab=`), never in a cookie and never in a transient
 * key that carries PII. The identity itself (e-mail + name) lives server-side under
 * `wi_ptab_<handle>`; the handle is worthless without the transient and holds no PII.
 *
 * Naming: NEVER `wi_tab` — that name is taken in the admin (extra_functions host-preview), so the
 * prefix is always `wi_ptab`. Pattern (format check on every read — same shape the host-preview
 * key already uses, extra_functions.php:3380): /^[A-Za-z0-9]{10,32}$/.
 *
 * This mirrors wi_store_host_preview_lead_for_poll (extra_functions.php:3357): wp_generate_password
 * + set_transient. Nothing of the guard logic is duplicated — opening still runs the Stufe-A
 * host guard, so an admin/host never gets even a tab-bound foreign identity.
 * ---------------------------------------------------------------------------------------------
 */
if ( ! defined( 'WI_PARTICIPANT_TAB_TRANSIENT_PREFIX' ) ) {
	define( 'WI_PARTICIPANT_TAB_TRANSIENT_PREFIX', 'wi_ptab_' );
}

if ( ! defined( 'WI_PARTICIPANT_TAB_TTL' ) ) {
	// The handle only has to survive the same tab across TY -> room. 24h matches the room cookie
	// (WI_WEBINAR_COOKIE_TTL) and keeps a URL bearer token short-lived. Reloading the TY after it
	// expired is harmless: the page then carries ?lid and the normal mail-click rule applies.
	define( 'WI_PARTICIPANT_TAB_TTL', 24 * HOUR_IN_SECONDS );
}

if ( ! function_exists( 'wi_participant_tab_token_is_well_formed' ) ) {
	/**
	 * Format check for a tab handle — matches the host-preview key shape.
	 *
	 * @param string $token Candidate handle.
	 * @return bool
	 */
	function wi_participant_tab_token_is_well_formed( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[A-Za-z0-9]{10,32}$/', $token );
	}
}

if ( ! function_exists( 'wi_participant_tab_transient_key' ) ) {
	/**
	 * @param string $token Tab handle.
	 * @return string
	 */
	function wi_participant_tab_transient_key( $token ) {
		return WI_PARTICIPANT_TAB_TRANSIENT_PREFIX . (string) $token;
	}
}

if ( ! function_exists( 'wi_participant_tab_request_token' ) ) {
	/**
	 * Valid tab handle from the current request address (?wi_ptab), '' when absent/malformed.
	 *
	 * No PII ever lives in this param — only the random handle.
	 *
	 * @return string
	 */
	function wi_participant_tab_request_token() {
		if ( ! isset( $_GET['wi_ptab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return '';
		}
		$raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['wi_ptab'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return wi_participant_tab_token_is_well_formed( $raw ) ? $raw : '';
	}
}

if ( ! function_exists( 'wi_participant_tab_token_open' ) ) {
	/**
	 * Open a tab-bound handle for a just-registered visitor.
	 *
	 * Returns the handle (to be put into the redirect / AJAX response) or '' when nothing may be
	 * opened: no usable e-mail, or the Stufe-A host guard blocks this foreign identity.
	 *
	 * @param string $email        Participant e-mail.
	 * @param string $display_name Display name.
	 * @param int    $webinar_id   Campaign id.
	 * @param int    $lead_id      Lead row id.
	 * @return string
	 */
	function wi_participant_tab_token_open( $email, $display_name, $webinar_id = 0, $lead_id = 0 ) {
		if ( ! function_exists( 'set_transient' ) || ! function_exists( 'wp_generate_password' ) ) {
			return '';
		}
		$email = sanitize_email( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return '';
		}
		$webinar_id = absint( $webinar_id );
		// Stufe A carries into the new channel: a logged-in host/admin never receives a foreign
		// participant identity — not even the tab-bound handle that would show it in his tab.
		if ( wi_participant_cookie_block_foreign_host( $email, $webinar_id ) ) {
			return '';
		}
		$token = wp_generate_password( 20, false, false );
		if ( ! wi_participant_tab_token_is_well_formed( $token ) ) {
			return '';
		}
		$ttl = (int) apply_filters( 'webinarignition_participant_tab_token_ttl', WI_PARTICIPANT_TAB_TTL, $email, $webinar_id );
		$ttl = max( 60, $ttl );
		$payload = array(
			'email'        => $email,
			'display_name' => sanitize_text_field( (string) $display_name ),
			'lead_id'      => absint( $lead_id ),
			'webinar_id'   => $webinar_id,
			'exp'          => time() + $ttl,
		);
		set_transient( wi_participant_tab_transient_key( $token ), $payload, $ttl );
		$GLOBALS['wi_participant_tab_token_current'] = $token;
		return $token;
	}
}

if ( ! function_exists( 'wi_participant_tab_token_current' ) ) {
	/**
	 * Handle opened earlier in THIS request (registration wrote it, the response reads it).
	 *
	 * @return string
	 */
	function wi_participant_tab_token_current() {
		$token = isset( $GLOBALS['wi_participant_tab_token_current'] ) ? (string) $GLOBALS['wi_participant_tab_token_current'] : '';
		return wi_participant_tab_token_is_well_formed( $token ) ? $token : '';
	}
}

if ( ! function_exists( 'wi_participant_tab_token_resolve' ) ) {
	/**
	 * Resolve a handle to its identity payload (server-side only), or null.
	 *
	 * @param string $token Tab handle.
	 * @return array|null Keys: email, display_name, first_name, last_name, lead_id, webinar_id.
	 */
	function wi_participant_tab_token_resolve( $token ) {
		if ( ! wi_participant_tab_token_is_well_formed( $token ) || ! function_exists( 'get_transient' ) ) {
			return null;
		}
		$payload = get_transient( wi_participant_tab_transient_key( $token ) );
		if ( ! is_array( $payload ) || empty( $payload['email'] ) ) {
			return null;
		}
		if ( ! empty( $payload['exp'] ) && (int) $payload['exp'] < time() ) {
			return null;
		}
		$email = sanitize_email( (string) $payload['email'] );
		if ( '' === $email || ! is_email( $email ) ) {
			return null;
		}
		$name  = isset( $payload['display_name'] ) ? sanitize_text_field( (string) $payload['display_name'] ) : '';
		$parts = preg_split( '/\s+/', $name, 2 );
		return array(
			'email'        => $email,
			'display_name' => $name,
			'first_name'   => isset( $parts[0] ) ? $parts[0] : '',
			'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
			'lead_id'      => isset( $payload['lead_id'] ) ? absint( $payload['lead_id'] ) : 0,
			'webinar_id'   => isset( $payload['webinar_id'] ) ? absint( $payload['webinar_id'] ) : 0,
		);
	}
}

if ( ! function_exists( 'wi_participant_tab_identity' ) ) {
	/**
	 * Identity from the tab handle — request address first, this-request handle second.
	 *
	 * @param object|null $webinar_data Optional campaign row; a handle of another campaign is ignored.
	 * @return array|null
	 */
	function wi_participant_tab_identity( $webinar_data = null ) {
		$token = wi_participant_tab_request_token();
		if ( '' === $token ) {
			$token = wi_participant_tab_token_current();
		}
		if ( '' === $token ) {
			return null;
		}
		$identity = wi_participant_tab_token_resolve( $token );
		if ( ! is_array( $identity ) ) {
			return null;
		}
		$webinar_id = is_object( $webinar_data ) && ! empty( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		if ( $webinar_id > 0 && $identity['webinar_id'] > 0 && $identity['webinar_id'] !== $webinar_id ) {
			return null;
		}
		// Stufe B FUND 1: the Stufe-A guard also covers READING the tab handle. A logged-in
		// host/admin who opens a foreign ?wi_ptab link must not get that foreign identity in his
		// form/room. Called with the RESOLVED address, so his own handle still resolves (self-test).
		if ( wi_participant_identity_is_foreign_for_current_host( $identity, $webinar_id ) ) {
			return null;
		}
		return $identity;
	}
}

if ( ! function_exists( 'wi_participant_tab_token_forget' ) ) {
	/**
	 * Delete a tab handle (sign-out). Never touches anything browser-wide.
	 *
	 * @param string $token Tab handle.
	 * @return bool
	 */
	function wi_participant_tab_token_forget( $token ) {
		if ( ! wi_participant_tab_token_is_well_formed( $token ) || ! function_exists( 'delete_transient' ) ) {
			return false;
		}
		delete_transient( wi_participant_tab_transient_key( $token ) );
		if ( isset( $GLOBALS['wi_participant_tab_token_current'] ) && $GLOBALS['wi_participant_tab_token_current'] === $token ) {
			unset( $GLOBALS['wi_participant_tab_token_current'] );
		}
		return true;
	}
}

if ( ! function_exists( 'wi_participant_strip_tab_token' ) ) {
	/**
	 * Remove ?wi_ptab from a URL that goes to a participant surface.
	 *
	 * C-1: the tab handle must never leak into a join / room / mail link. If it did, the room
	 * would be entered tab-bound instead of becoming browser-wide, and a forwarded link would
	 * carry the handle. $url may be '' (then '' is returned).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	function wi_participant_strip_tab_token( $url ) {
		$url = (string) $url;
		if ( '' === $url || false === strpos( $url, 'wi_ptab' ) ) {
			return $url;
		}
		return function_exists( 'remove_query_arg' ) ? remove_query_arg( 'wi_ptab', $url ) : $url;
	}
}

if ( ! function_exists( 'wi_participant_lead_identity' ) ) {
	/**
	 * E-mail + display name from a lead row, resolved exactly like the cookie paths do.
	 *
	 * @param object|null $lead         Lead row.
	 * @param object|null $webinar_data Campaign row.
	 * @return array|null Keys: email, name.
	 */
	function wi_participant_lead_identity( $lead, $webinar_data = null ) {
		if ( ! is_object( $lead ) ) {
			return null;
		}
		$email = isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '';
		$name  = isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '';
		if ( function_exists( 'wi_lead_resolve_email' ) && is_object( $webinar_data ) ) {
			$resolved = wi_lead_resolve_email( $lead, $webinar_data );
			if ( '' !== $resolved ) {
				$email = sanitize_email( (string) $resolved );
			}
		}
		if ( function_exists( 'wi_lead_regform_display_name' ) && is_object( $webinar_data ) ) {
			$reg_name = wi_lead_regform_display_name( $lead, $webinar_data );
			if ( '' !== $reg_name ) {
				$name = sanitize_text_field( (string) $reg_name );
			}
		}
		if ( '' === $email || ! is_email( $email ) ) {
			return null;
		}
		return array(
			'email' => $email,
			'name'  => $name,
		);
	}
}

if ( ! function_exists( 'wi_site_participant_set' ) ) {
	/**
	 * Issue or refresh the site-wide participant identity cookie.
	 *
	 * @param string $email        Email.
	 * @param string $display_name Display name.
	 * @param int    $webinar_id   Optional campaign id for the Tab 8 additional-host guard.
	 * @return bool
	 */
	function wi_site_participant_set( $email, $display_name, $webinar_id = 0 ) {
		if ( ! wi_site_participant_session_enabled() ) {
			return false;
		}
		// B2: with a consent banner (WP Consent API) the functional cookie needs a yes.
		if ( function_exists( 'wi_site_participant_consent_allows' ) && ! wi_site_participant_consent_allows() ) {
			return false;
		}
		$email = sanitize_email( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}
		// Stufe A: a logged-in host/admin never gets a foreign participant identity.
		if ( wi_participant_cookie_block_foreign_host( $email, absint( $webinar_id ) ) ) {
			return false;
		}
		if ( headers_sent() ) {
			return false;
		}
		$exp    = time() + (int) apply_filters( 'webinarignition_site_participant_cookie_ttl', WI_SITE_PARTICIPANT_TTL, $email );
		$value  = wi_site_participant_pack( $email, $display_name, $exp );
		$name   = WI_SITE_PARTICIPANT_COOKIE_NAME;
		$secure = is_ssl();
		setcookie(
			$name,
			$value,
			array(
				'expires'  => $exp,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => $secure,
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wi_site_participant_clear' ) ) {
	/**
	 * Clear site participant cookie.
	 *
	 * @return void
	 */
	function wi_site_participant_clear() {
		if ( headers_sent() ) {
			return;
		}
		$name = WI_SITE_PARTICIPANT_COOKIE_NAME;
		setcookie(
			$name,
			'',
			array(
				'expires'  => time() - HOUR_IN_SECONDS,
				'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		unset( $_COOKIE[ $name ] );
	}
}

if ( ! function_exists( 'wi_site_participant_get' ) ) {
	/**
	 * @return array|null Keys: email, display_name, first_name, last_name.
	 */
	function wi_site_participant_get() {
		if ( ! wi_site_participant_session_enabled() ) {
			return null;
		}
		$raw = isset( $_COOKIE[ WI_SITE_PARTICIPANT_COOKIE_NAME ] ) ? (string) $_COOKIE[ WI_SITE_PARTICIPANT_COOKIE_NAME ] : '';
		if ( '' === $raw ) {
			return null;
		}
		$data = wi_site_participant_unpack( $raw );
		if ( ! is_array( $data ) ) {
			return null;
		}
		// B2: an erased participant is gone. The signature still matches, the stored data does
		// not, so the cookie is dropped here instead of being read once more.
		if ( isset( $data['email'] ) && function_exists( 'wi_privacy_email_is_erased' ) && wi_privacy_email_is_erased( $data['email'] ) ) {
			wi_site_participant_clear();
			return null;
		}
		unset( $data['exp'] );
		return $data;
	}
}

if ( ! function_exists( 'wi_site_participant_refresh' ) ) {
	/**
	 * Sliding expiry: re-issue the site participant cookie with a fresh 30-day window.
	 *
	 * Called whenever an existing identity is read on an active visit (grid, registration,
	 * identity lookup). Without this the cookie is fixed at registration time, so a
	 * participant who keeps browsing is silently forgotten after 30 days and the grid
	 * shows "Register" again. Only refreshes an identity that is already there — it never
	 * creates one for a stranger.
	 *
	 * @return bool True when the cookie was re-issued.
	 */
	function wi_site_participant_refresh() {
		static $done = false;
		if ( $done || headers_sent() ) {
			return false;
		}
		$identity = wi_site_participant_get();
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return false;
		}
		$done = true;
		return wi_site_participant_set(
			$identity['email'],
			isset( $identity['display_name'] ) ? $identity['display_name'] : ''
		);
	}
}

if ( ! function_exists( 'wi_participant_identity_from_wp_user' ) ) {
	/**
	 * Logged-in WP user as participant identity when no real TN session.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return array|null
	 */
	function wi_participant_identity_from_wp_user( $webinar_data = null ) {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		if ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) {
			return null;
		}
		if ( ! function_exists( 'wi_synthetic_lead_from_current_wp_user' ) ) {
			return null;
		}
		$lead = wi_synthetic_lead_from_current_wp_user();
		if ( ! is_object( $lead ) || empty( $lead->email ) || ! is_email( $lead->email ) ) {
			return null;
		}
		return array(
			'email'        => sanitize_email( (string) $lead->email ),
			'display_name' => isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '',
			'first_name'   => '',
			'last_name'    => '',
		);
	}
}

if ( ! function_exists( 'wi_participant_identity_get' ) ) {
	/**
	 * Best site-wide identity: wi_psn cookie, then logged-in WP profile.
	 *
	 * @param object|null $webinar_data Campaign row for TN-session guard.
	 * @return array|null
	 */
	function wi_participant_identity_get( $webinar_data = null ) {
		$site = wi_site_participant_get();
		if ( is_array( $site ) && ! empty( $site['email'] ) ) {
			// Active participant recognized — slide the 30-day window forward so he is
			// never forgotten while he keeps using the grid / registration pages.
			if ( function_exists( 'wi_site_participant_refresh' ) ) {
				wi_site_participant_refresh();
			}
			$identity = $site;
		} else {
			// Stufe B: registration is tab-bound — the handle in the address is a real identity for
			// THIS tab, so prefill / grid / host preview agree with the cookie paths. Nothing gets
			// written browser-wide here (no refresh): that only happens on the real mail click or
			// on room entry.
			$tab = wi_participant_tab_identity( $webinar_data );
			if ( is_array( $tab ) && ! empty( $tab['email'] ) ) {
				$identity = $tab;
			} else {
				$identity = wi_participant_identity_from_wp_user( $webinar_data );
			}
		}
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return null;
		}
		// Stufe B FUND 1: never hand a foreign identity to a host — not from the site cookie either.
		$wi_identity_webinar_id = is_object( $webinar_data ) && ! empty( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		if ( wi_participant_identity_is_foreign_for_current_host( $identity, $wi_identity_webinar_id ) ) {
			return null;
		}
		return apply_filters( 'webinarignition_grid_participant_identity', $identity, $webinar_data );
	}
}

if ( ! function_exists( 'wi_participant_lead_for_webinar' ) ) {
	/**
	 * Lead row for a campaign when site identity email is registered there.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return object|null
	 */
	function wi_participant_lead_for_webinar( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return null;
		}
		$identity = wi_participant_identity_get( $webinar_data );
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return null;
		}
		if ( function_exists( 'wi_lead_identity_find_lead_by_email_for_campaign' ) ) {
			$found = wi_lead_identity_find_lead_by_email_for_campaign( absint( $webinar_data->id ), $identity['email'] );
			if ( is_array( $found ) && ! empty( $found['row'] ) && is_object( $found['row'] ) ) {
				return $found['row'];
			}
		}
		global $wpdb;
		$app_id = absint( $webinar_data->id );
		$email  = sanitize_email( $identity['email'] );
		$table  = ( isset( $webinar_data->webinar_date ) && 'AUTO' === strtoupper( (string) $webinar_data->webinar_date ) )
			? $wpdb->prefix . 'webinarignition_leads_evergreen'
			: $wpdb->prefix . 'webinarignition_leads';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM `{$table}` WHERE app_id = %d AND LOWER(email) = LOWER(%s) LIMIT 1",
				$app_id,
				$email
			)
		);
		return is_object( $row ) ? $row : null;
	}
}

if ( ! function_exists( 'wi_participant_grid_register_url' ) ) {
	/**
	 * One-click registration URL for grid CTA when identity is known.
	 *
	 * @param object      $webinar_data Campaign row.
	 * @param array|null  $identity     Optional identity array.
	 * @return string
	 */
	function wi_participant_grid_register_url( $webinar_data, $identity = null ) {
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return '';
		}
		if ( ! is_array( $identity ) ) {
			$identity = wi_participant_identity_get( $webinar_data );
		}
		// Canonical resolver (status check, reachability, funnel slots, role check) instead of
		// a local postID fallback — the local fallback used to hand out whatever page was
		// created first for the campaign, thank-you page included, once default_registration_page
		// was unset or pointed at a non-page.
		$reg_url = function_exists( 'wi_url_registration' ) ? wi_url_registration( $webinar_data ) : '';
		if ( ! is_array( $identity ) || empty( $identity['email'] ) ) {
			return function_exists( 'wi_participant_strip_tab_token' ) ? wi_participant_strip_tab_token( (string) $reg_url ) : (string) $reg_url;
		}
		$args = array(
			'register-now' => '',
			'login'          => 'true',
			'e'              => $identity['email'],
			'readonly'       => 'true',
		);
		if ( ! empty( $identity['display_name'] ) ) {
			$args['n'] = $identity['display_name'];
		}
		$wi_reg_url = add_query_arg( $args, $reg_url );
		return function_exists( 'wi_participant_strip_tab_token' ) ? wi_participant_strip_tab_token( $wi_reg_url ) : $wi_reg_url;
	}
}

if ( ! function_exists( 'wi_participant_session_issue_from_lead' ) ) {
	/**
	 * Settle identity for a freshly created / freshly opened lead.
	 *
	 * Stufe B (Gabelung 1, Tobias 2026-10-02): a REGISTRATION opens only the tab-bound handle and
	 * sets nothing browser-wide. Callers that pass 'tab' (the lead_added hook, the auto-reg core)
	 * get the handle back and put it into their redirect/response.
	 *
	 *   'tab'    — open only ?wi_ptab (no cookie). Returns the handle, '' on refusal.
	 *   'global' — the earlier behaviour: set wi_wcx + wi_psn browser-wide.
	 *   'auto'   — decide from the request: a valid ?wi_ptab means "still in this tab" (tab mode,
	 *              nothing browser-wide); otherwise the classic global set. This is the TY render
	 *              path: registration-TY carries the handle, the mail-link TY does not.
	 *
	 * Gabelung 2 (Tobias): the mail click becomes browser-wide independent of the
	 * webinarignition_registration_auto_login option — that is enforced by
	 * wi_participant_maybe_settle_identity() on `wp`, not by this switch.
	 *
	 * @param int    $webinar_id Webinar id.
	 * @param int    $lead_id    Lead id.
	 * @param string $email      Email.
	 * @param string $name       Display name.
	 * @param string $mode       tab|global|auto.
	 * @return string Tab handle in 'tab'/'auto'-tab mode, '' otherwise.
	 */
	function wi_participant_session_issue_from_lead( $webinar_id, $lead_id, $email, $name, $mode = 'auto' ) {
		// B2: the filter `webinarignition_site_participant_session` is the off switch. When it is
		// false the session is neither stored nor handed out, not even as a tab handle.
		if ( ! wi_site_participant_session_enabled() ) {
			return '';
		}
		// Stufe A: a CSV/console import is host work, not a visit — it must never set a cookie.
		global $wi_csv_bulk_import_active;
		if ( ! empty( $wi_csv_bulk_import_active ) ) {
			return '';
		}
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		$email      = sanitize_email( (string) $email );
		$name       = sanitize_text_field( (string) $name );
		$mode       = in_array( (string) $mode, array( 'tab', 'global', 'auto' ), true ) ? (string) $mode : 'auto';
		if ( 'auto' === $mode ) {
			$mode = ( '' !== wi_participant_tab_request_token() ) ? 'tab' : 'global';
		}
		if ( 'tab' === $mode ) {
			// Registration: tab-bound only. The handle is the caller's response value.
			// If the request already carries this visitor's handle, reuse it (no churn) instead of
			// minting a second transient for the same identity.
			$existing = wi_participant_tab_request_token();
			if ( '' !== $existing ) {
				$resolved = wi_participant_tab_token_resolve( $existing );
				if ( is_array( $resolved ) && isset( $resolved['email'] ) && strtolower( (string) $resolved['email'] ) === strtolower( $email ) ) {
					$GLOBALS['wi_participant_tab_token_current'] = $existing;
					return $existing;
				}
			}
			return wi_participant_tab_token_open( $email, $name, $webinar_id, $lead_id );
		}
		if ( function_exists( 'wi_webinar_cookie_set' ) && $webinar_id > 0 && $lead_id > 0 ) {
			// Pass the e-mail so the host guard inside can compare it with the current user.
			wi_webinar_cookie_set( $webinar_id, $lead_id, $email );
		}
		if ( '' !== $email && is_email( $email ) ) {
			// Stufe A (2026-10-02): pass the campaign id so a Tab 8 additional host is blocked here
			// too — this is the admin-ajax auto-registration path (FUND 1).
			wi_site_participant_set( $email, $name, $webinar_id );
		}
		return '';
	}
}

if ( ! function_exists( 'wi_participant_session_on_webinar_cookie_issued' ) ) {
	/**
	 * Sync wi_psn when per-campaign cookie is issued.
	 *
	 * @param int $webinar_id Webinar id.
	 * @param int $lead_id    Lead id.
	 * @return void
	 */
	function wi_participant_session_on_webinar_cookie_issued( $webinar_id, $lead_id ) {
		// Stufe A (Pruefer FUND 4): a cookie-issued event can also fire while a CSV/console
		// import runs. An import is host work, never a visit — it must no more set a cookie
		// here than in issue_from_lead(). Checked before any lookup so the identity is not
		// even resolved during import.
		global $wi_csv_bulk_import_active;
		if ( ! empty( $wi_csv_bulk_import_active ) ) {
			return;
		}
		// Stufe B: when the request carries a tab handle, the identity stays tab-bound — this sync
		// would otherwise write wi_psn browser-wide right after the tab-only registration.
		if ( function_exists( 'wi_participant_tab_identity' ) && null !== wi_participant_tab_identity() ) {
			return;
		}
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return;
		}
		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $lead_id, $webinar_data, true )
			: null;
		if ( ! is_object( $lead ) ) {
			return;
		}
		$email = isset( $lead->email ) ? sanitize_email( (string) $lead->email ) : '';
		$name  = isset( $lead->name ) ? sanitize_text_field( (string) $lead->name ) : '';
		if ( function_exists( 'wi_lead_resolve_email' ) ) {
			$resolved = wi_lead_resolve_email( $lead, $webinar_data );
			if ( '' !== $resolved ) {
				$email = $resolved;
			}
		}
		if ( function_exists( 'wi_lead_regform_display_name' ) ) {
			$reg_name = wi_lead_regform_display_name( $lead, $webinar_data );
			if ( '' !== $reg_name ) {
				$name = $reg_name;
			}
		}
		if ( '' !== $email && is_email( $email ) ) {
			// Stufe A (2026-10-02): pass the campaign id so a Tab 8 additional host is blocked here
			// too — this is the admin-ajax auto-registration path (FUND 1).
			wi_site_participant_set( $email, $name, $webinar_id );
		}
	}
}
add_action( 'webinarignition_after_webinar_cookie_issued', 'wi_participant_session_on_webinar_cookie_issued', 10, 2 );

if ( ! function_exists( 'wi_participant_session_on_lead_added' ) ) {
	/**
	 * A lead was created (normal form, 1-click, evergreen, fallback): open the TAB handle only.
	 *
	 * Stufe B (Satz 1): registration must not make the visitor known browser-wide. The handle is
	 * returned in the response header `X-WI-Ptab` so the client can append it to the TY redirect —
	 * the transport stays the address (Gabelung 3), never a cookie. The Stufe-A import/host guards
	 * live inside wi_participant_session_issue_from_lead()/wi_participant_tab_token_open().
	 *
	 * @param int   $webinar_id Webinar id.
	 * @param int   $lead_id    Lead id.
	 * @param array $lead_meta  Metadata.
	 * @return void
	 */
	function wi_participant_session_on_lead_added( $webinar_id, $lead_id, $lead_meta ) {
		unset( $lead_meta );
		// Stufe A: skip the whole identity lookup + cookie on a CSV/console import.
		global $wi_csv_bulk_import_active;
		if ( ! empty( $wi_csv_bulk_import_active ) ) {
			return;
		}
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return;
		}
		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $lead_id, $webinar_data, true )
			: null;
		$identity = wi_participant_lead_identity( $lead, $webinar_data );
		if ( ! is_array( $identity ) ) {
			return;
		}
		$token = wi_participant_session_issue_from_lead( $webinar_id, $lead_id, $identity['email'], $identity['name'], 'tab' );
		// Hand the handle to the client through the AJAX/JSON response header. The plain-text
		// response body (lead id/hash) stays byte-identical for the registration JS.
		if ( '' !== $token && ! headers_sent() ) {
			header( 'X-WI-Ptab: ' . $token );
		}
	}
}
add_action( 'webinarignition_lead_added', 'wi_participant_session_on_lead_added', 20, 3 );

if ( ! function_exists( 'wi_participant_registration_wants_json' ) ) {
	/**
	 * Stufe B FUND 2: did the client ask for the structured registration response?
	 *
	 * The legacy registration AJAX answers with a bare lead id / hash body and the tab handle
	 * only in the X-WI-Ptab header. A proxy can drop a custom header, and then the TY silently
	 * falls back to the browser-wide behaviour. A client that sends `wi_ptab_json=1` gets the
	 * same envelope the 1-click path already uses (callback.php:1846) — the handle arrives in
	 * the body. Absent flag = byte-identical legacy behaviour.
	 *
	 * @return bool
	 */
	function wi_participant_registration_wants_json() {
		if ( ! isset( $_POST['wi_ptab_json'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return false;
		}
		$flag = wp_unslash( (string) $_POST['wi_ptab_json'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		return in_array( strtolower( trim( $flag ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}

if ( ! function_exists( 'wi_participant_registration_response_payload' ) ) {
	/**
	 * Structured registration payload: lead id/hash plus the tab handle (no PII, random token).
	 *
	 * The shape matches wi_add_lead_auto_reg_core() (callback.php:1833-1847) on purpose:
	 * `success` + `lid` + optional `wi_ptab`. The handle is read from the value the lead_added
	 * hook opened earlier in this request.
	 *
	 * @param int|string $lead_id Lead id or protected hash.
	 * @return array
	 */
	function wi_participant_registration_response_payload( $lead_id ) {
		$payload = array(
			'success' => 1,
			'lid'     => $lead_id,
		);
		$token   = function_exists( 'wi_participant_tab_token_current' ) ? wi_participant_tab_token_current() : '';
		if ( '' !== (string) $token ) {
			$payload['wi_ptab'] = $token;
		}
		return $payload;
	}
}

if ( ! function_exists( 'wi_participant_registration_emit_lead' ) ) {
	/**
	 * Echo the registration AJAX body (legacy plain id/hash, or the JSON envelope on request).
	 *
	 * @param int|string $lead_id      Lead id or protected hash.
	 * @param bool       $is_protected True when $lead_id is a protected hash (esc_html), else numeric (esc_attr).
	 * @return void
	 */
	function wi_participant_registration_emit_lead( $lead_id, $is_protected ) {
		if ( wi_participant_registration_wants_json() ) {
			if ( ! headers_sent() ) {
				header( 'Content-Type: application/json; charset=utf-8' );
			}
			echo wp_json_encode( wi_participant_registration_response_payload( $lead_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		if ( $is_protected ) {
			echo esc_html( (string) $lead_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		echo esc_attr( (string) $lead_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

if ( ! function_exists( 'wi_participant_registration_ensure_tab_token' ) ) {
	/**
	 * Stufe B FUND 2: guarantee a tab handle exists before a registration response is built.
	 *
	 * The lead_added hook normally opens it. If that hook did not fire (e.g. WP2Leads defers the
	 * signup hook until confirmation), the plain endpoints would answer without a handle and the
	 * TY would fall back to browser-wide behaviour. Opening it here makes the plain path exactly
	 * as robust as the 1-click path (wi_add_lead_auto_reg_core).
	 *
	 * @param int    $webinar_id Campaign id.
	 * @param int    $lead_id    Lead row id (numeric, not the protected hash).
	 * @param string $email      Participant e-mail.
	 * @param string $name       Display name.
	 * @return string The tab handle ('', when opening is refused).
	 */
	function wi_participant_registration_ensure_tab_token( $webinar_id, $lead_id, $email, $name ) {
		$token = function_exists( 'wi_participant_tab_token_current' ) ? wi_participant_tab_token_current() : '';
		if ( '' !== $token ) {
			return $token;
		}
		if ( ! function_exists( 'wi_participant_session_issue_from_lead' ) ) {
			return '';
		}
		return (string) wi_participant_session_issue_from_lead( absint( $webinar_id ), absint( $lead_id ), $email, $name, 'tab' );
	}
}

if ( ! function_exists( 'wi_participant_session_on_lead_attended' ) ) {
	/**
	 * Stufe C (Satz 3): the moment the participant is really in the room, the identity becomes
	 * browser-wide — the latest, honest gate (Tobias 2026-10-02).
	 *
	 * Both room entries land here: the room page view is covered by
	 * wi_participant_maybe_settle_identity() on `wp`, and the AJAX "attended" hook by this handler.
	 * The Stufe-A import marker and the host guard inside the setters stay in force.
	 *
	 * @param string $status     New lead status ('attended', 'watched_replay', …).
	 * @param int    $lead_id    Lead id.
	 * @param int    $webinar_id Campaign id.
	 * @return void
	 */
	function wi_participant_session_on_lead_attended( $status, $lead_id, $webinar_id ) {
		if ( 'attended' !== (string) $status ) {
			return;
		}
		global $wi_csv_bulk_import_active;
		if ( ! empty( $wi_csv_bulk_import_active ) ) {
			return;
		}
		$webinar_id = absint( $webinar_id );
		$lead_id    = absint( $lead_id );
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return;
		}
		$lead = function_exists( 'wi_lead_lookup_canonical' )
			? wi_lead_lookup_canonical( (string) $lead_id, $webinar_data, true )
			: null;
		$identity = wi_participant_lead_identity( $lead, $webinar_data );
		if ( ! is_array( $identity ) ) {
			return;
		}
		if ( function_exists( 'wi_webinar_cookie_set' ) ) {
			wi_webinar_cookie_set( $webinar_id, $lead_id, $identity['email'] );
		}
		wi_site_participant_set( $identity['email'], $identity['name'], $webinar_id );
	}
}
add_action( 'webinarignition_lead_status_changed', 'wi_participant_session_on_lead_attended', 10, 3 );

if ( ! function_exists( 'wi_participant_grid_bridge_enqueue' ) ) {
	/**
	 * Enqueue grid participant bridge on pages with [wi_grid].
	 *
	 * @return void
	 */
	function wi_participant_grid_bridge_enqueue() {
		if ( ! class_exists( 'WI_GRID' ) || ! defined( 'WEBINARIGNITION_URL' ) || ! defined( 'WEBINARIGNITION_VERSION' ) ) {
			return;
		}
		if ( ! is_singular() ) {
			return;
		}
		global $post;
		if ( ! $post instanceof WP_Post || false === strpos( (string) $post->post_content, 'wi_grid' ) ) {
			return;
		}
		wp_enqueue_script(
			'wi-grid-participant-bridge',
			WEBINARIGNITION_URL . 'assets/wi-grid-participant-bridge.js',
			array( 'jquery', 'wi-grid-js' ),
			WEBINARIGNITION_VERSION,
			true
		);
		wp_localize_script(
			'wi-grid-participant-bridge',
			'WI_PARTICIPANT_GRID',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'security' => wp_create_nonce( 'webinarignition_ajax_nonce' ),
				'logoutUrl' => function_exists( 'wi_site_participant_logout_url' ) ? wi_site_participant_logout_url() : '',
				'labels'   => array(
					'registered' => __( "You're Registered!", 'webinar-ignition' ),
					'register'   => __( 'Register', 'webinar-ignition' ),
					'signedInAs' => __( 'Signed in as', 'webinar-ignition' ),
					'logout'     => __( 'Not you? Sign out', 'webinar-ignition' ),
				),
			)
		);
	}
}
add_action( 'wp_enqueue_scripts', 'wi_participant_grid_bridge_enqueue', 25 );

if ( ! function_exists( 'wi_participant_maybe_settle_identity' ) ) {
	/**
	 * Satz 2 + 3 (Tobias 2026-10-02): a real click on a lead link — the thank-you/calendar link
	 * from the mail, or the room join link — settles the identity BROWSER-WIDE.
	 *
	 * This is deliberately independent of the `webinarignition_registration_auto_login` option
	 * (Gabelung 2): the mail click must always work, even with the auto-login feature switched off.
	 *
	 * A request that still carries a valid tab handle (?wi_ptab) is the registration's own hop in
	 * the same tab and must NOT widen the identity (Satz 1) — it returns early.
	 *
	 * Runs on `wp` before the legacy auto-login action (priority 5 vs 10). The Stufe-A host guard
	 * and the import marker inside the setters stay in force; nothing here is a new write channel.
	 *
	 * @return bool True when the identity was settled browser-wide.
	 */
	function wi_participant_maybe_settle_identity() {
		if ( ! wi_site_participant_session_enabled() || is_admin() ) {
			return false;
		}
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active() ) {
			return false;
		}
		// Satz 1: still in the registration's own tab — nothing becomes global here.
		if ( null !== wi_participant_tab_identity() ) {
			return false;
		}
		if ( isset( $_GET['register-now'] ) || isset( $_GET['artest'] ) || isset( $_GET['preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}
		$lid = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $lid || '11111' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
			return false;
		}
		$is_hash = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lid );
		if ( ! $is_hash && ! ctype_digit( $lid ) ) {
			return false;
		}
		$webinar_id = isset( $_GET['wi_id'] ) ? absint( wp_unslash( (string) $_GET['wi_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $webinar_id < 1 && function_exists( 'webinarignition_post_has_webinar_id' ) ) {
			$webinar_id = absint( webinarignition_post_has_webinar_id() );
		}
		if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_resolve_participant_lead' ) ) {
			$lead = wi_resolve_participant_lead( $lid, $webinar_data, true );
		} elseif ( function_exists( 'webinarignition_get_lead_info' ) ) {
			$lead = webinarignition_get_lead_info( $lid, $webinar_data, false );
		} else {
			$lead = null;
		}
		$identity = wi_participant_lead_identity( $lead, $webinar_data );
		if ( ! is_array( $identity ) ) {
			return false;
		}
		$lead_id = is_object( $lead ) && ! empty( $lead->ID ) ? absint( $lead->ID ) : 0;
		if ( function_exists( 'wi_webinar_cookie_set' ) && $lead_id > 0 ) {
			wi_webinar_cookie_set( $webinar_id, $lead_id, $identity['email'] );
		}
		wi_site_participant_set( $identity['email'], $identity['name'], $webinar_id );
		return true;
	}
}
add_action( 'wp', 'wi_participant_maybe_settle_identity', 5 );

if ( ! function_exists( 'wi_site_participant_logout_clear_all' ) ) {
	/**
	 * Forget the participant everywhere: the browser-wide identity, every per-campaign room cookie
	 * AND the tab handle of the current request (Satz 2: "Abmelden löscht.").
	 *
	 * Split out of wi_site_participant_maybe_logout() so it is testable without the redirect/exit.
	 *
	 * @param string $tab_token Optional tab handle; defaults to ?wi_ptab of the current request.
	 * @return void
	 */
	function wi_site_participant_logout_clear_all( $tab_token = '' ) {
		wi_site_participant_clear();
		if ( '' === (string) $tab_token && function_exists( 'wi_participant_tab_request_token' ) ) {
			$tab_token = wi_participant_tab_request_token();
		}
		if ( '' !== (string) $tab_token && function_exists( 'wi_participant_tab_token_forget' ) ) {
			wi_participant_tab_token_forget( $tab_token );
		}
		if ( function_exists( 'wi_webinar_cookie_clear' ) && defined( 'WI_WEBINAR_COOKIE_NAME' ) ) {
			foreach ( array_keys( (array) $_COOKIE ) as $wi_cookie_name ) {
				$wi_cookie_name = (string) $wi_cookie_name;
				if ( 0 !== strpos( $wi_cookie_name, WI_WEBINAR_COOKIE_NAME . '_' ) ) {
					continue;
				}
				$wi_cookie_id = absint( substr( $wi_cookie_name, strlen( WI_WEBINAR_COOKIE_NAME . '_' ) ) );
				if ( $wi_cookie_id > 0 ) {
					wi_webinar_cookie_clear( $wi_cookie_id );
				}
			}
		}
	}
}

if ( ! function_exists( 'wi_site_participant_logout_url' ) ) {
	/**
	 * Current-page "not you? sign out" link for the participant identity cookie.
	 *
	 * @return string
	 */
	function wi_site_participant_logout_url() {
		$current = home_url( add_query_arg( array() ) );
		// Deliberately KEEP ?wi_ptab here: the handler must see the handle to delete the transient.
		// It removes the handle from the redirect target afterwards, so the tab ends up clean.
		return add_query_arg( 'wi_participant_logout', '1', $current );
	}
}

if ( ! function_exists( 'wi_site_participant_maybe_logout' ) ) {
	/**
	 * Handle ?wi_participant_logout=1: clear the site-wide identity and every
	 * per-campaign room cookie, then return to the same page, clean.
	 *
	 * A participant has no credentials and cannot "log out" like a WP user; this is
	 * the one honest way to forget him on a shared device. Clearing a functional
	 * cookie is harmless, so no nonce is required (and a nonce would break the page
	 * cache on the public grid).
	 *
	 * @return void
	 */
	function wi_site_participant_maybe_logout() {
		if ( empty( $_GET['wi_participant_logout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( headers_sent() ) {
			return;
		}
		// Satz 2: sign-out deletes the browser-wide identity (wi_psn), every room cookie and the
		// tab handle of this request. Additive to the previous behaviour, which already cleared
		// wi_psn + wi_wcx.
		wi_site_participant_logout_clear_all();
		$target = remove_query_arg( array( 'wi_participant_logout', 'wi_ptab' ), home_url( add_query_arg( array() ) ) );
		wp_safe_redirect( $target );
		exit;
	}
	add_action( 'template_redirect', 'wi_site_participant_maybe_logout', 0 );
}
