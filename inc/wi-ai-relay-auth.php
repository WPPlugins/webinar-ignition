<?php
/**
 * WI AI relay auth — short-lived server-signed token gate (client half).
 *
 * Security model: the client-side Freemius boolean is NEVER the gate. The
 * token issuer verifies the Freemius license key SERVER-SIDE and returns a
 * short-lived signed token; the AI relay only accepts signed tokens. This file
 * only fetches/caches/attaches the token — it holds no secrets and grants
 * nothing by itself. The issuer defaults to the WI AI relay (server half lives
 * in the AI relay repo), so a NEW install sends a signed token out of the box;
 * the option/filter still override it and an install that cannot obtain a token
 * keeps sending its key, which stays accepted through the legacy window.
 *
 * Interface contract (keep synced with the AI relay repo — canon:
 * .cursor/plans/relay-auth-token-gate-design.md §7):
 *   POST {issuer}/wi-ai/token {license_key, site_url, site_key, install_id?, plugin_version}
 *     → 200 {ok, token, exp, plan} | 401 {ok:false, error}
 *   Chat headers: Authorization: Bearer <token> + X-WI-Token-Version: 1
 *   Relay 401 errors: token_required|token_invalid|token_expired|site_mismatch|license_required|unauthorized
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Token issuer base URL (no trailing slash). Default: the WI AI relay.
 *
 * Same shape as wi_node_license_issuer_url() (wi-node-push.php): the option
 * wins, otherwise the relay URL. On by default since 2026-09-12 (Tobias) so NEW
 * versions send the signed AI token; the filter stays. An install that cannot
 * get a token simply keeps sending its key — accepted through the legacy window
 * (see the legacy cut-off in wi-node-push.php / the relay's cutoff.js).
 *
 * @return string
 */
function wi_ai_token_issuer_url() {
	$url = get_option( 'webinarignition_ai_token_issuer_url', '' );
	$url = is_string( $url ) ? trim( $url ) : '';
	if ( '' === $url ) {
		$url = 'https://wi-node-ai-relay.fly.dev';
	}
	return (string) apply_filters( 'wi_ai_token_issuer_url', rtrim( esc_url_raw( $url ), '/' ) );
}

/**
 * Whether the token gate is active (issuer URL configured).
 *
 * @return bool
 */
function wi_ai_relay_auth_enabled() {
	return '' !== wi_ai_token_issuer_url();
}

/**
 * Freemius license secret key — sent to the issuer for SERVER-SIDE
 * verification only. Never used as a local authority, never logged.
 *
 * @return string Empty when unlicensed (free / not registered).
 */
function wi_ai_relay_license_key() {
	$key = '';
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, '_get_license' ) ) {
			$license = $fs->_get_license();
			if ( is_object( $license ) && ! empty( $license->secret_key ) ) {
				$key = (string) $license->secret_key;
			}
		}
	}
	return (string) apply_filters( 'wi_ai_relay_license_key', $key );
}

/**
 * Freemius install id (site binding hint for the issuer).
 *
 * @return int 0 when unknown.
 */
function wi_ai_relay_install_id() {
	$id = 0;
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_site' ) ) {
			$site = $fs->get_site();
			if ( is_object( $site ) && ! empty( $site->id ) ) {
				$id = (int) $site->id;
			}
		}
	}
	return $id;
}

/**
 * Fetch + cache the signed relay token (transient, refresh before expiry).
 *
 * Paid installs send their licence key; FREE installs send their Freemius installation id
 * (Tobias 2026-09-12: free installs may use the AI assistant). The issuer returns
 * `realtime ai` for free installs, so the same token serves the realtime relay and the AI
 * relay; a realtime-only token never unlocks the AI budget.
 *
 * One issuer round-trip per ~55-minute window; every prompt only attaches the
 * cached token. On issuer failure: negative-cache 5 min (no hammering) and
 * keep any still-valid cached token (offline grace until exp).
 *
 * @param bool $force_refresh Skip cache and fetch fresh (after relay 401).
 * @return string Token, or '' when unavailable.
 */
function wi_ai_relay_token_get( $force_refresh = false ) {
	if ( ! wi_ai_relay_auth_enabled() ) {
		return '';
	}

	$cached = get_transient( 'wi_ai_relay_token' );
	if ( ! $force_refresh && is_array( $cached ) ) {
		if ( ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < ( (int) $cached['exp'] - 5 * MINUTE_IN_SECONDS ) ) {
			return (string) $cached['token'];
		}
		if ( ! empty( $cached['fail_until'] ) && time() < (int) $cached['fail_until'] ) {
			// Negative cache — issuer recently failed; keep grace token if still valid.
			if ( ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
				return (string) $cached['token'];
			}
			return '';
		}
	}

	$license_key = wi_ai_relay_license_key();
	$install_id  = wi_ai_relay_install_id();

	// A paid install proves itself with its Freemius licence key; a FREE install proves
	// itself with its Freemius installation id — the issuer verifies the install
	// server-side. Free tokens carry `realtime ai` (Tobias 2026-09-12: free installs may
	// use the AI assistant and must not lose realtime). Only an install with NEITHER key
	// nor install id is left without a token (never registered / crack) — the realtime
	// gate stays exactly as strict as before for those.
	if ( '' === $license_key && $install_id < 1 ) {
		set_transient(
			'wi_ai_relay_token',
			array(
				'fail_until' => time() + 5 * MINUTE_IN_SECONDS,
				'error'      => 'no_license',
			),
			5 * MINUTE_IN_SECONDS
		);
		return '';
	}

	$body = array(
		'site_url'       => untrailingslashit( (string) home_url() ),
		'plugin_version' => defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '',
	);
	if ( '' !== $license_key ) {
		$body['license_key'] = $license_key;
	}
	// Multisite parity (Prüfer-Befund M1): the issuer derives skey from the verified
	// site_url; wi_node_get_site_key() appends ':' . blog_id on Multisite, so the blog id
	// must travel along or every AI token would be site_mismatched on that install.
	if ( is_multisite() ) {
		$body['blog_id'] = (int) get_current_blog_id();
	}
	if ( function_exists( 'wi_node_get_site_key' ) ) {
		$body['site_key'] = wi_node_get_site_key();
	}
	if ( $install_id > 0 ) {
		$body['install_id'] = $install_id;
	}

	$response = wp_remote_post(
		wi_ai_token_issuer_url() . '/wi-ai/token',
		array(
			'timeout' => 15,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode( $body ),
		)
	);

	$grace = array();
	if ( is_array( $cached ) && ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < (int) $cached['exp'] ) {
		$grace = array(
			'token' => (string) $cached['token'],
			'exp'   => (int) $cached['exp'],
		);
	}

	if ( is_wp_error( $response ) ) {
		set_transient(
			'wi_ai_relay_token',
			array_merge( $grace, array( 'fail_until' => time() + 5 * MINUTE_IN_SECONDS, 'error' => 'issuer_unreachable' ) ),
			5 * MINUTE_IN_SECONDS
		);
		return isset( $grace['token'] ) ? $grace['token'] : '';
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( 200 === $code && is_array( $data ) && ! empty( $data['ok'] ) && ! empty( $data['token'] ) ) {
		$exp = isset( $data['exp'] ) ? (int) $data['exp'] : ( time() + HOUR_IN_SECONDS );
		$ttl = max( MINUTE_IN_SECONDS, $exp - time() - MINUTE_IN_SECONDS );
		set_transient(
			'wi_ai_relay_token',
			array(
				'token' => (string) $data['token'],
				'exp'   => $exp,
				'plan'  => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : '',
				// Versions-Gate (Tobias 2026-10-15): der Relay meldet additiv, ob diese
				// Plugin-Fassung zu alt fuer eine Funktion ist. Fehlt das Feld (alter
				// Relay), bleibt es false — der Banner erscheint dann einfach nicht.
				'needs_version' => ! empty( $data['needs_version'] ),
				'min_version'   => isset( $data['min_version'] ) ? sanitize_text_field( (string) $data['min_version'] ) : '',
			),
			$ttl
		);
		return (string) $data['token'];
	}

	$error = is_array( $data ) && ! empty( $data['error'] ) ? sanitize_key( (string) $data['error'] ) : 'issuer_http_' . $code;
	// License rejections are authoritative — drop any grace token; transient errors keep grace.
	$is_license_reject = ( 401 === $code );
	set_transient(
		'wi_ai_relay_token',
		array_merge(
			$is_license_reject ? array() : $grace,
			array(
				'fail_until' => time() + 5 * MINUTE_IN_SECONDS,
				'error'      => $error,
			)
		),
		5 * MINUTE_IN_SECONDS
	);
	return ( ! $is_license_reject && isset( $grace['token'] ) ) ? $grace['token'] : '';
}

/**
 * Invalidate the cached token (call after a relay 401).
 *
 * @return void
 */
function wi_ai_relay_token_invalidate() {
	delete_transient( 'wi_ai_relay_token' );
}

/**
 * Versions-Hinweis des Relays (Tobias 2026-10-15).
 *
 * Der Relay meldet beim Token-Holen, ob die laufende Plugin-Fassung zu alt fuer eine
 * Funktion ist. Diese Funktion liest das aus dem zwischengespeicherten Token — sie
 * loest SELBST KEINEN Relay-Aufruf aus (der Token-Refresh passiert ohnehin bei jedem
 * Agenten-Zug). Fehlt das Feld, ist der Hinweis still.
 *
 * Wichtig: Hier faellt KEINE Lizenz-Entscheidung. Ob „Premium-Code aktiv, aber keine
 * gueltige Lizenz" vorliegt, weiss das Plugin selbst — der Relay behandelt diesen Fall
 * bewusst als „free" (token/issuer.js). Der Aufrufer kombiniert beides (§ wi_agent_version_notice).
 *
 * @return array{needs_version:bool,min_version:string}
 */
function wi_ai_relay_version_notice() {
	$out = array(
		'needs_version' => false,
		'min_version'   => '',
	);
	$cached = get_transient( 'wi_ai_relay_token' );
	if ( is_array( $cached ) && ! empty( $cached['needs_version'] ) ) {
		$out['needs_version'] = true;
		$out['min_version']   = isset( $cached['min_version'] ) ? (string) $cached['min_version'] : '';
	}
	return $out;
}

/**
 * Auth headers to merge into AI relay requests. Empty array when the gate is
 * off or no token is available — callers stay unchanged (additive/optional).
 *
 * @param bool $force_refresh Fetch a fresh token first.
 * @return array<string,string>
 */
function wi_ai_relay_auth_headers( $force_refresh = false ) {
	if ( ! wi_ai_relay_auth_enabled() ) {
		return array();
	}
	$token = wi_ai_relay_token_get( $force_refresh );
	if ( '' === $token ) {
		return array();
	}
	return array(
		'Authorization'      => 'Bearer ' . $token,
		'X-WI-Token-Version' => '1',
	);
}

/**
 * Whether a relay/issuer error code means auth/licensing (graceful degrade UI).
 *
 * @param string $error Error code/message.
 * @return bool
 */
function wi_ai_relay_error_is_auth( $error ) {
	$error = strtolower( (string) $error );
	$needles = array( 'token_required', 'token_invalid', 'token_expired', 'token_wrong_scope', 'site_mismatch', 'license_invalid', 'license_expired', 'site_not_activated', 'no_license', 'relay_auth', 'license_required', 'unauthorized' );
	foreach ( $needles as $needle ) {
		if ( false !== strpos( $error, $needle ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Is this relay error a capacity / quota / rate-limit condition (not a license problem)?
 *
 * @param string $error Relay error string.
 * @return bool
 */
function wi_ai_relay_error_is_capacity( $error ) {
	$error   = strtolower( (string) $error );
	$needles = array( 'usage limit', 'usage_limit', 'rate limit', 'rate_limit', 'quota', 'overloaded', 'too many requests', '429', 'insufficient_quota', 'credit balance' );
	foreach ( $needles as $needle ) {
		if ( false !== strpos( $error, $needle ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Which kind of capacity limit was hit? #A1312: "at its usage limit" was shown for
 * every capacity-ish error, so a two-second provider overload read like "your budget
 * is used up". The host must be told WHICH limit, and only our own budget is his.
 *
 * own_quota           — our own included-AI budget for this site (relay 429 quota_exceeded)
 * provider_rate_limit — too many requests per minute upstream; nothing consumed
 * provider_busy       — upstream overloaded (HTTP 529 / overloaded_error); transient
 * provider_credit     — OUR billing/credit problem at the AI provider, never the host's
 * generic             — capacity-ish, but not identifiable
 *
 * @param string $error Relay error string.
 * @return string Kind, or '' when this is not a capacity error at all.
 */
function wi_ai_relay_capacity_kind( $error ) {
	$error = strtolower( (string) $error );
	if ( ! wi_ai_relay_error_is_capacity( $error ) ) {
		return '';
	}
	// Our own budget: the client normalizes the relay's 429 to exactly this code.
	if ( false !== strpos( $error, 'quota_exceeded' ) || false !== strpos( $error, 'inclusive_tokens' ) ) {
		return 'own_quota';
	}
	// Our account at the provider — the host can neither see nor fix this.
	if ( false !== strpos( $error, 'credit balance' ) || false !== strpos( $error, 'insufficient_quota' ) || false !== strpos( $error, 'billing' ) ) {
		return 'provider_credit';
	}
	if ( false !== strpos( $error, 'overloaded' ) || false !== strpos( $error, '529' ) ) {
		return 'provider_busy';
	}
	if ( false !== strpos( $error, 'rate limit' ) || false !== strpos( $error, 'rate_limit' ) || false !== strpos( $error, 'too many requests' ) || false !== strpos( $error, '429' ) ) {
		return 'provider_rate_limit';
	}
	return 'generic';
}

/**
 * Host-facing notice when the AI service is temporarily out of capacity.
 *
 * The no-argument call keeps the original sentence byte-identical, so the
 * translations that already exist for it stay valid.
 *
 * @param string $kind Kind from wi_ai_relay_capacity_kind(). Empty = generic.
 * @return string
 */
function wi_ai_relay_capacity_notice( $kind = '' ) {
	switch ( (string) $kind ) {
		case 'own_quota':
			$notice = __( 'The AI budget included with your licence is used up for this month. Your webinars, registrations and emails keep running as usual. The assistant is available again at the start of next month.', 'webinar-ignition' );
			break;
		case 'provider_rate_limit':
			$notice = __( 'Too many AI requests arrived at once, so I could not answer this one. None of your budget was used. Your webinars, registrations and emails keep running as usual. Please send the message again in a few seconds.', 'webinar-ignition' );
			break;
		case 'provider_busy':
			$notice = __( 'The AI service is briefly overloaded on its side, so I could not answer this one. This is not your licence and not your budget. Your webinars, registrations and emails keep running as usual. Please send the message again in a moment.', 'webinar-ignition' );
			break;
		case 'provider_credit':
			$notice = __( 'The AI assistant is temporarily unavailable. This is on our side, not yours, and it has been reported. Your webinars, registrations and emails keep running as usual. Please try again a little later.', 'webinar-ignition' );
			break;
		default:
			$notice = __( 'The AI assistant is at its usage limit right now, so I could not answer this one. Your webinars, registrations and emails keep running as usual. Please try again a little later.', 'webinar-ignition' );
			break;
	}
	return (string) apply_filters( 'wi_ai_relay_capacity_notice', $notice, (string) $kind );
}

/**
 * Host-facing licensing notice for the AI Agent (graceful degrade).
 * Core webinar features (registration, TY, live room, mails) are unaffected.
 *
 * @return string Empty when no notice is needed.
 */
function wi_ai_relay_license_notice() {
	if ( ! wi_ai_relay_auth_enabled() ) {
		return '';
	}
	$notice = __( 'The AI Agent needs an active WebinarIgnition license. Your webinars, registrations and emails keep running as usual. Activate or renew your license to use AI features.', 'webinar-ignition' );
	return (string) apply_filters( 'wi_ai_relay_license_notice', $notice );
}

/**
 * Host-facing notice when the AI service cannot be reached or is not set up yet.
 *
 * Measured 2026-07-30 in the learn store (staging, 4.17.37, event agent_text): a host was handed
 * "Claude is required for this step. Deploy the WI AI Node relay or add an Anthropic key under
 * Settings → Connectors." A host cannot deploy a relay, and #A1397 measured that a tool error is
 * returned to the model as a tool result and then echoed verbatim into the host's own answer, so
 * the developer half of that sentence reaches the reader in the one moment his trust is already
 * wobbling. Same shape as wi_ai_relay_capacity_notice() right above: name what happened, say the
 * webinar itself is unaffected, and give the one step the host actually has. The provider name is
 * dropped on purpose (a host does not choose between Claude and Perplexity), the actionable half
 * is kept, and the filter lets a developer put the old wording back.
 *
 * @param string $kind 'not_configured' | 'research' | '' for the general case.
 * @return string
 */
function wi_ai_relay_unavailable_notice( $kind = '' ) {
	switch ( (string) $kind ) {
		case 'not_configured':
			$notice = __( 'The AI assistant is not set up on this site yet. Your webinars, registrations and emails keep running as usual. Add a key under Settings → Connectors to switch it on.', 'webinar-ignition' );
			break;
		case 'research':
			$notice = __( 'The AI service could not be reached for this web research step. Your webinars, registrations and emails keep running as usual. Please try again in a moment, or add your own key under Settings → Connectors.', 'webinar-ignition' );
			break;
		default:
			$notice = __( 'The AI service could not be reached for this step. Your webinars, registrations and emails keep running as usual. Please try again in a moment, or add your own key under Settings → Connectors.', 'webinar-ignition' );
			break;
	}
	return (string) apply_filters( 'wi_ai_relay_unavailable_notice', $notice, (string) $kind );
}
