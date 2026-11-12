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
 * Anonymous site id for the free AI allowance (Tobias 2026-11-09).
 *
 * WHY: a fresh install must be able to use the assistant BEFORE it connects itself. The
 * relay decides about money, so it still needs to tell one site from another; without a
 * Freemius installation it cannot verify anything, so the site presents an opaque local
 * id instead (`anon:<id>` in the token request). The relay counts the free turns against
 * that id and answers `free_allowance_used` when they are gone. The quota is its decision,
 * this plugin only carries the id.
 *
 * No personal data: no mail, no user, no licence, no call to the outside. The value is
 * generated once and stored in the option, so it survives reloads and cron runs. A real
 * Freemius installation id always wins over this one (see wi_ai_relay_token_get()).
 *
 * Shape: exactly 32 lowercase hex characters, so plugin and relay speak the same form.
 * A stored value that is not 32 hex (an older alphanumeric id, a truncated one) counts as
 * invalid and is replaced once, otherwise a broken id would sit there forever unnoticed.
 *
 * @return string 32 lowercase hex characters.
 */
function wi_ai_relay_anon_site_id() {
	$id = get_option( 'wi_ai_anon_site_id', '' );
	$id = is_string( $id ) ? strtolower( trim( $id ) ) : '';
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $id ) ) {
		$id = wi_ai_relay_anon_site_id_generate();
		update_option( 'wi_ai_anon_site_id', $id, false );
	}
	return $id;
}

/**
 * Build one anonymous site id: 32 lowercase hex characters, no personal data.
 *
 * random_bytes() is the normal path. Without it (very old PHP, no entropy source) the
 * WordPress generators step in; the result is hashed if it is not hex already, so the
 * option always holds a value that the check above accepts on the next call.
 *
 * @return string 32 lowercase hex characters.
 */
function wi_ai_relay_anon_site_id_generate() {
	if ( function_exists( 'random_bytes' ) ) {
		try {
			return bin2hex( random_bytes( 16 ) );
		} catch ( Exception $e ) {
			// No entropy: fall through to the WordPress generators.
		}
	}
	if ( function_exists( 'wp_generate_uuid4' ) ) {
		$uuid = strtolower( str_replace( '-', '', (string) wp_generate_uuid4() ) );
		if ( '' !== $uuid ) {
			return preg_match( '/^[a-f0-9]{32}$/', $uuid ) ? $uuid : md5( $uuid );
		}
	}
	$password = strtolower( (string) wp_generate_password( 32, false, false ) );
	return preg_match( '/^[a-f0-9]{32}$/', $password ) ? $password : md5( $password );
}

/**
 * Bauart dieses Plugins: Premium-Ordner oder wp.org-Free-Ordner. Das ist NICHT die Lizenz.
 *
 * Die Bauart sagt nur, welche Dateien installiert sind (Wrapper um $fs->is_premium(), das der
 * Freemius-Bootstrap aus dem Ordnernamen herleitet). Sie ist eine Behauptung des Clients,
 * also faelschbar, und entscheidet nie ueber Geld. Ueber Geld entscheidet allein die Lizenz,
 * die der Freemius-Server fuer genau diese Seite bestaetigt (Beweis, nicht Behauptung).
 *
 * Diese Funktion ist die EINE Tuer zu is_premium(): unsere Logik fragt hier, nie direkt.
 *
 * @return bool True = Premium-Bauart installiert, false = Free-Bauart (oder unbekannt).
 */
function wi_ai_relay_premium_build() {
	$premium = false;
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'is_premium' ) ) {
			$premium = (bool) $fs->is_premium();
		}
	}
	return $premium;
}

if ( ! function_exists( 'wi_ai_relay_token_identity' ) ) {
	/**
	 * How this site would identify itself if the token were fetched right now.
	 *
	 * A cached token is only usable while that answer stays the same. The two differ exactly
	 * when the site connected (Tobias 2026-11-12, measured on /lab): after the confirmation
	 * click the anonymous token stayed up to an hour in the transient, the relay kept counting
	 * the site as anonymous with its free turns used up, and the host read the connect card
	 * once more instead of an answer.
	 *
	 * @return string 'license' | 'install:<id>' | 'anon'
	 */
	function wi_ai_relay_token_identity() {
		if ( '' !== (string) wi_ai_relay_license_key() ) {
			return 'license';
		}
		$install_id = wi_ai_relay_install_id();
		if ( $install_id > 0 ) {
			return 'install:' . $install_id;
		}
		return 'anon';
	}
}

/**
 * Fetch + cache the signed relay token (transient, refresh before expiry).
 *
 * Paid installs send their licence key; FREE installs send their Freemius installation id
 * (Tobias 2026-09-12: free installs may use the AI assistant). An install that has NEITHER
 * still gets a token since 2026-11-09: it presents the anonymous local id instead, and the
 * relay grants a small free allowance on top of it. Without that, the opt-in was the wall
 * in front of every answer. The issuer returns `realtime ai` for free installs, so the same
 * token serves the realtime relay and the AI relay; a realtime-only token never unlocks the
 * AI budget.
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

	$identity = wi_ai_relay_token_identity();
	$cached   = get_transient( 'wi_ai_relay_token' );
	if ( is_array( $cached ) ) {
		// A token from an older version carries no identity. It fits only while the site is
		// still anonymous; everything else is fetched again.
		$cached_identity = isset( $cached['identity'] ) ? (string) $cached['identity'] : 'anon';
		if ( $cached_identity !== $identity ) {
			delete_transient( 'wi_ai_relay_token' );
			$cached = false;
		}
	}
	if ( ! $force_refresh && is_array( $cached ) ) {
		if ( ! empty( $cached['token'] ) && ! empty( $cached['exp'] ) && time() < ( (int) $cached['exp'] - 5 * MINUTE_IN_SECONDS ) ) {
			return (string) $cached['token'];
		}
		if ( ! empty( $cached['fail_until'] ) && time() < (int) $cached['fail_until'] ) {
			// Negative cache: issuer recently failed; keep grace token if still valid.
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
	// use the AI assistant and must not lose realtime).
	// Tobias 2026-11-09: an install with NEITHER now gets a token too. It presents the
	// anonymous local id, the relay verifies nothing and instead grants a free allowance
	// (two answered turns per site and day). The relay owns that number; when it is used up
	// the relay says `free_allowance_used` and the assistant shows the connect card. The
	// token itself is still needed, because the relay only accepts signed tokens.

	$body = array(
		'site_url'       => untrailingslashit( (string) home_url() ),
		'plugin_version' => defined( 'WEBINARIGNITION_VERSION' ) ? (string) WEBINARIGNITION_VERSION : '',
		// Bauart, nicht Lizenz: der Issuer verlangt bei gemeldeter Premium-Bauart eine
		// gepruefte Freemius-Lizenz (Fehlercode premium_build_license_required). Eine
		// falsche Behauptung hilft dem Client nicht, sie kostet ihn nur den Token.
		'premium_build'  => wi_ai_relay_premium_build(),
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
	} else {
		// The anonymous id travels in the same field, marked so the relay can never mistake
		// it for a verified Freemius id (and can never bill a licence to it).
		$body['install_id'] = 'anon:' . wi_ai_relay_anon_site_id();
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
			'token'    => (string) $cached['token'],
			'exp'      => (int) $cached['exp'],
			'identity' => $identity,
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
				'token'    => (string) $data['token'],
				'exp'      => $exp,
				'plan'     => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : '',
				// Kennung, mit der dieser Token geholt wurde: nur so lange ist er brauchbar.
				'identity' => $identity,
				// Versions-Gate (Tobias 2026-10-15): der Relay meldet additiv, ob diese
				// Plugin-Fassung zu alt fuer eine Funktion ist. Fehlt das Feld (alter
				// Relay), bleibt es false — der Banner erscheint dann einfach nicht.
				'needs_version' => ! empty( $data['needs_version'] ),
				'min_version'   => isset( $data['min_version'] ) ? sanitize_text_field( (string) $data['min_version'] ) : '',
			),
			$ttl
		);
		// Die Seite hat gerade einen Token bekommen, ist also verbunden: ein gemerkter
		// Verbinden-Hinweis ist damit ueberholt und muss nicht 5 Minuten nachleben.
		wi_ai_relay_notice_clear();
		// Ein Token fuer eine echte Install-ID oder eine Lizenz heisst: die Seite ist
		// verbunden. Die Verbinden-Sperre ist damit ueberholt. Ein anonymer Token raeumt sie
		// NICHT weg, sonst verschwaende die Karte beim naechsten Token-Refresh. Derselbe
		// Aufruf quittiert die zuletzt gezeigte Karte im Lernweg (optin_done_*, Tobias
		// 2026-11-09), und zwar genau einmal je Uebergang.
		wi_ai_relay_gate_clear_if_connected();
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
 * Remember that the relay refused this site (Tobias 2026-11-09).
 *
 * WHY a stored signal instead of "no install id": the assistant now answers BEFORE the
 * opt-in (free allowance, see wi_ai_relay_anon_site_id()). The connect card must therefore
 * hang on a real refusal, never on the missing connection. The relay says
 * `free_allowance_used` when the free turns are gone; that is the one moment the host has
 * to connect. A genuine auth refusal (site_not_activated, token_required, ...) counts the
 * same way, so an older relay that does not know the free path still ends at the card after
 * the first failed turn instead of at a blank screen.
 *
 * An option, not a transient: the card has to survive a reload and a cache flush, and it
 * is removed the moment the site is connected (see wi_ai_relay_gate_reason()).
 *
 * @param string $reason 'free_allowance_used' | 'connect'.
 * @return void
 */
function wi_ai_relay_gate_note( $reason ) {
	$reason = sanitize_key( (string) $reason );
	if ( '' === $reason ) {
		return;
	}
	update_option(
		'wi_ai_relay_gate',
		array(
			'reason' => $reason,
			'at'     => time(),
		),
		false
	);
}

/**
 * The stored refusal reason, or '' when the assistant is not gated.
 *
 * A connected site is past this gate: the free allowance only exists for an anonymous
 * site, so as soon as a Freemius installation id or a licence key is there the signal is
 * stale and gets removed here. That is the "delete after a successful connect" step, and
 * it needs no hook on the opt-in itself.
 *
 * @return string
 */
function wi_ai_relay_gate_reason() {
	$gate   = get_option( 'wi_ai_relay_gate', array() );
	$reason = ( is_array( $gate ) && ! empty( $gate['reason'] ) ) ? sanitize_key( (string) $gate['reason'] ) : '';
	if ( '' === $reason ) {
		return '';
	}
	if ( wi_ai_relay_gate_clear_if_connected() ) {
		return '';
	}
	return $reason;
}

/**
 * Die Sperre faellt nur, wenn die Seite sich wirklich ausweisen kann (Tobias 2026-11-09).
 *
 * EINE TUER fuer beide Stellen, an denen das bisher einzeln geprueft wurde (der frische Token
 * in wi_ai_relay_token_get() und der gemerkte Grund in wi_ai_relay_gate_reason()). Eine echte
 * Freemius-Install-ID oder ein Lizenzschluessel heisst: die Seite ist verbunden, das freie
 * Kontingent braucht sie nicht mehr, die Karte hat ihren Zweck erfuellt.
 *
 * Hier haengt auch die zweite Haelfte der Opt-in-Zaehlung: genau in diesem Uebergang wird die
 * zuletzt gezeigte Karte EINMAL als `optin_done_*` quittiert (inc/wi-agent-optin-funnel.php).
 * Nicht bei jedem Aufruf, denn die Merkung wird beim Quittieren geloescht.
 *
 * @return bool True, wenn die Seite verbunden ist und die Sperre damit gefallen ist.
 */
function wi_ai_relay_gate_clear_if_connected() {
	if ( function_exists( 'wi_agent_site_is_verified' ) && ! wi_agent_site_is_verified() ) {
		return false;
	}
	if ( ! function_exists( 'wi_agent_site_is_verified' ) && wi_ai_relay_install_id() <= 0 && '' === wi_ai_relay_license_key() ) {
		return false;
	}
	// Der Uebergang selbst (Tobias 2026-11-12): hier faellt die Karte zum ersten Mal, und genau
	// hier wird ein anonymer Token wertlos. Nur wenn wirklich eine Karte stand, denn derselbe
	// Aufruf laeuft direkt nach jedem frisch geholten Token und wuerde ihn sonst sofort loeschen.
	if ( ! empty( get_option( 'wi_ai_relay_gate', array() ) ) ) {
		wi_ai_relay_token_invalidate();
	}
	wi_ai_relay_gate_clear();
	if ( function_exists( 'wi_agent_optin_funnel_done' ) ) {
		wi_agent_optin_funnel_done();
	}
	return true;
}

/**
 * Drop the stored refusal (the site connected, or the host asked for a fresh start).
 *
 * @return void
 */
function wi_ai_relay_gate_clear() {
	delete_option( 'wi_ai_relay_gate' );
}

/**
 * Read a relay error code and store the gate when it means "this site cannot run the AI".
 *
 * One place for every door (chat, generator, prompter): the error string comes from the
 * relay, never from local guessing. Capacity errors are explicitly NOT a gate. A rate
 * limit or an overloaded provider is not the host's missing connection.
 *
 * @param string $error Relay error code/message.
 * @return void
 */
function wi_ai_relay_gate_note_from_error( $error ) {
	$error = strtolower( (string) $error );
	if ( '' === $error ) {
		return;
	}
	if ( false !== strpos( $error, 'free_allowance_used' ) ) {
		wi_ai_relay_gate_note( 'free_allowance_used' );
		return;
	}
	if ( wi_ai_relay_error_is_capacity( $error ) ) {
		return;
	}
	// Die Adresse ist noch nicht bestaetigt (Tobias 2026-11-11): der Relay gibt fuer den
	// KI-Weg keinen Token, bis der Link in der Mail geklickt ist. Eigener Grund, weil der
	// Hinweis dann den Satz der Bestaetigung traegt und nicht den des Verbindens.
	if ( false !== strpos( $error, 'email_unverified' ) ) {
		wi_ai_relay_gate_note( 'email_unverified' );
		return;
	}
	// Only the refusals that mean "this site has not identified itself". A rejected or
	// expired token can also come from a broken issuer or a clock skew, and a site that
	// never identified itself is exactly what the connect card is for.
	$needles = array( 'site_not_activated', 'not_connected', 'token_required', 'relay_auth_required', 'unauthorized' );
	foreach ( $needles as $needle ) {
		if ( false !== strpos( $error, $needle ) ) {
			wi_ai_relay_gate_note( 'connect' );
			return;
		}
	}
}

/**
 * Den Hinweis merken, den der Relay in einer 200-Antwort mitgeschickt hat (Teil 1d).
 *
 * Der Relay antwortet einem alten oder nicht verbundenen Client ohne Modellaufruf mit
 * ok+content und einem `notice`-Feld: `update` (Fassung zu alt), `connect` (die Seite hat
 * sich nicht ausgewiesen) oder `license` (Bauart gemeldet, Lizenz nicht bestaetigt). Der
 * Agent zeigt diesen content bereits als Blase; hier wird nur der Typ kurz gemerkt, damit
 * die Oberflaeche den passenden Chip anbieten kann. Kurz halten: 5 Minuten, denn der
 * naechste Agenten-Zug bringt ohnehin einen frischen Hinweis.
 *
 * @param array $data Rohe Relay-Antwort (nur `notice` und `min_version` werden gelesen).
 * @return void
 */
function wi_ai_relay_notice_remember( $data ) {
	if ( ! is_array( $data ) ) {
		return;
	}
	$notice = isset( $data['notice'] ) ? sanitize_key( (string) $data['notice'] ) : '';
	if ( '' === $notice ) {
		return;
	}
	set_transient(
		'wi_ai_relay_notice',
		array(
			'notice'      => $notice,
			'min_version' => isset( $data['min_version'] ) ? sanitize_text_field( (string) $data['min_version'] ) : '',
		),
		5 * MINUTE_IN_SECONDS
	);
}

/**
 * Den gemerkten Relay-Hinweis loeschen (z. B. wenn die Seite verbunden wurde).
 *
 * @return void
 */
function wi_ai_relay_notice_clear() {
	delete_transient( 'wi_ai_relay_notice' );
}

/**
 * Versions- und Verbindungs-Hinweis des Relays (Tobias 2026-10-15, erweitert Teil 1d).
 *
 * Der Relay meldet beim Token-Holen, ob die laufende Plugin-Fassung zu alt fuer eine
 * Funktion ist. Diese Funktion liest das aus dem zwischengespeicherten Token — sie
 * loest SELBST KEINEN Relay-Aufruf aus (der Token-Refresh passiert ohnehin bei jedem
 * Agenten-Zug). Fehlt das Feld, ist der Hinweis still.
 *
 * Zusaetzlich liest sie den zuletzt gemerkten `notice`-Typ aus wi_ai_relay_notice_remember().
 * Der ist frischer als der Token-Cache (ein Token lebt knapp eine Stunde, der Hinweis fuenf
 * Minuten) und sagt, welcher Chip passt: `update`, `connect` oder `license`. `kind` ist
 * leer, wenn nichts ansteht. `needs_version`/`min_version` bleiben unveraendert, damit alte
 * Aufrufer weiter funktionieren.
 *
 * Wichtig: Hier faellt KEINE Lizenz-Entscheidung. Ob „Premium-Code aktiv, aber keine
 * gueltige Lizenz" vorliegt, weiss das Plugin selbst — der Relay behandelt diesen Fall
 * bewusst als „free" (token/issuer.js). Der Aufrufer kombiniert beides (§ wi_agent_version_notice).
 *
 * @return array{needs_version:bool,min_version:string,kind:string}
 */
function wi_ai_relay_version_notice() {
	$out = array(
		'needs_version' => false,
		'min_version'   => '',
		'kind'          => '',
	);
	$cached = get_transient( 'wi_ai_relay_token' );
	if ( is_array( $cached ) && ! empty( $cached['needs_version'] ) ) {
		$out['needs_version'] = true;
		$out['min_version']   = isset( $cached['min_version'] ) ? (string) $cached['min_version'] : '';
		$out['kind']          = 'update';
	}

	$remembered = get_transient( 'wi_ai_relay_notice' );
	if ( is_array( $remembered ) && ! empty( $remembered['notice'] ) ) {
		$notice = sanitize_key( (string) $remembered['notice'] );
		if ( 'update' === $notice ) {
			// Der Relay sagt ausdruecklich: diese Fassung ist zu alt.
			$out['needs_version'] = true;
			$out['kind']          = 'update';
			if ( '' === $out['min_version'] && ! empty( $remembered['min_version'] ) ) {
				$out['min_version'] = (string) $remembered['min_version'];
			}
		} elseif ( 'connect' === $notice || 'license' === $notice ) {
			// Der gemerkte Hinweis gewinnt ganz oder gar nicht (Gegenpruefung 07.11.2026):
			// ein frisches connect/license schliesst ein altes Update-Gate aus, sonst zeigte
			// die Oberflaeche den Verbinden-Chip und behielte needs_version daneben.
			$out['needs_version'] = false;
			$out['min_version']   = '';
			$out['kind']          = $notice;
		}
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
	// email_unverified (Tobias 2026-11-11): die Adresse ist nicht bestaetigt. Ohne diesen
	// Eintrag faellt der Chat auf den rohen Fehlertext zurueck und zeigt keine Karte.
	$needles = array( 'token_required', 'token_invalid', 'token_expired', 'token_wrong_scope', 'site_mismatch', 'license_invalid', 'license_expired', 'site_not_activated', 'relay_auth', 'license_required', 'unauthorized', 'email_unverified' );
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
	$notice = __( 'The AI Agent cannot confirm an active WebinarIgnition license right now. If yours is already active, try again in a minute. If not, activate or renew it here, your webinars and emails keep running as usual.', 'webinar-ignition' );
	return (string) apply_filters( 'wi_ai_relay_license_notice', $notice );
}

/**
 * Host-facing notice when the free answers of an unconnected site are used up
 * (Tobias 2026-11-09).
 *
 * The relay counts the free turns, this plugin only reports it. The sentence names the one
 * step that helps (connect) and says the webinar itself keeps running, exactly like the
 * other notices here. The connect card sits right below it.
 *
 * @return string
 */
function wi_ai_relay_free_allowance_notice() {
	/* translators: the free AI replies of a site that is not connected yet; the connect card sits right below this sentence. */
	$notice = __( 'The free AI replies for this site are used up. Connect the site to the AI relay on the card below, and the assistant continues right away. Your webinars, registrations and emails keep running as usual.', 'webinar-ignition' );
	return (string) apply_filters( 'wi_ai_relay_free_allowance_notice', $notice );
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

/**
 * Verbindungszustand der Seite fuer den Assistenten (Tobias 2026-11-11).
 *
 * 'verified' = Lizenzschluessel, oder eine Freemius-Installation, deren Nutzer die Adresse
 *              bestaetigt hat.
 * 'pending'  = Installation vorhanden, Adresse noch nicht bestaetigt.
 * 'none'     = weder Installation noch Lizenz.
 *
 * WARUM: bis heute galt die Seite als verbunden, sobald Freemius beim Opt-in eine Installation
 * anlegte. Das passiert fuer eine neue Adresse sofort, also noch vor dem Klick in der Mail.
 * Folge: der Hinweis im Assistenten verschwand ohne Bestaetigung, das Menue zeigte weiter
 * "Seite verbinden", und das Relay antwortete ohne Bestaetigung.
 *
 * @return string 'verified' | 'pending' | 'none'
 */
function wi_agent_site_connection_state() {
	// Eine Stelle fuer den Zustand, ein Filter fuer Sonderfaelle (Weisslabel-Haendler, die die
	// Bestaetigung woanders fuehren, und der Sandbox-Test ohne echtes Postfach).
	if ( apply_filters( 'wi_agent_site_connection_state', '' ) ) {
		return (string) apply_filters( 'wi_agent_site_connection_state', '' );
	}
	if ( '' !== (string) wi_ai_relay_license_key() ) {
		return 'verified';
	}
	if ( (int) wi_ai_relay_install_id() <= 0 ) {
		return 'none';
	}
	// Frisch bei Freemius gelesen (wi_agent_site_verification_refresh) schlaegt den lokalen
	// Stand: der lokale Stand springt nur, wenn der Klick auf DIESER Seite landet. Wer auf dem
	// Handy bestaetigt, hat hier sonst bis zum naechsten Abgleich 'pending'.
	// Eine Bestaetigung geht nie zurueck. Deshalb ist sie eine Option, kein Transient: sonst
	// stuende die Seite fuenf Minuten nach dem Klick wieder vor der Karte, wenn der Klick auf
	// einem anderen Geraet passiert ist und der lokale Freemius-Stand ihn nie gesehen hat.
	if ( wi_agent_site_verified_mark() > 0 ) {
		return 'verified';
	}
	$cache = get_transient( 'wi_agent_fs_verified' );
	if ( is_array( $cache ) && ! empty( $cache['verified'] ) ) {
		return 'verified';
	}
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs = webinarignition_fs();
		if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
			$user = $fs->get_user();
			if ( is_object( $user ) && method_exists( $user, 'is_verified' ) && $user->is_verified() ) {
				// Der lokale Freemius-Stand weiss es. Die Merkung setzt der Uebergang selbst
				// (wi_agent_site_mark_verified, ausgeloest vom SDK-Haken), damit Groundhogg
				// dabei nicht uebersprungen wird.
				return 'verified';
			}
		}
	}
	return 'pending';
}

if ( ! function_exists( 'wi_agent_site_verified_mark' ) ) {
	/**
	 * Der dauerhafte Merker "diese Seite hat bestaetigt" (Tobias 2026-11-11).
	 *
	 * @param bool|string $set True = jetzt setzen, false = nur lesen.
	 * @return int Zeitpunkt, 0 = nicht gesetzt.
	 */
	function wi_agent_site_verified_mark( $set = false ) {
		if ( true === $set || 'set' === $set ) {
			$now = time();
			update_option( 'wi_agent_site_verified_at', $now, false );
			return $now;
		}
		return (int) get_option( 'wi_agent_site_verified_at', 0 );
	}
}

if ( ! function_exists( 'wi_agent_site_verification_refresh' ) ) {
	/**
	 * Fragt den Bestaetigungsstand bei Freemius selbst nach (Tobias 2026-11-11).
	 *
	 * WARUM: Der Browser kann nicht entscheiden, ob jemand bestaetigt hat, und der lokale
	 * Freemius-Stand springt nur, wenn der Bestaetigungslink auf DIESER Seite landet. Wer die
	 * Mail am Handy oeffnet, hat auf dem Rechner weiter 'pending'. Deshalb fragt die Seite bei
	 * der Quelle nach, sobald jemand auf die Sperre schaut.
	 *
	 * WIE OFT: hoechstens einmal je 15 Sekunden, solange nicht bestaetigt (Transient), nach
	 * einer Bestaetigung 5 Minuten. Ein Antwortfehler aendert nichts und wird nicht gemerkt,
	 * sonst wuerde ein kurzer Netzfehler die Sperre verlaengern.
	 *
	 * WAS BEI JA: das gemerkte Relay-Nein faellt, der 5-Minuten-Fehlerpuffer des Tokens wird
	 * verworfen (sonst bliebe die Frage stumm), der Funnel-Schritt wird quittiert und der
	 * Kontakt geht an Groundhogg. Damit haengt Groundhogg an der Bestaetigung, nicht am
	 * Eintragen der Adresse.
	 *
	 * @param bool $force Den Puffer uebergehen (nur fuer Tests und die Verwaltung).
	 * @return string 'verified' | 'pending' | 'none'
	 */
	function wi_agent_site_verification_refresh( $force = false ) {
		if ( '' !== (string) wi_ai_relay_license_key() ) {
			return 'verified';
		}
		if ( (int) wi_ai_relay_install_id() <= 0 ) {
			return 'none';
		}
		// Einmal bestaetigt, immer bestaetigt: kein Aufruf mehr noetig.
		if ( wi_agent_site_verified_mark() > 0 ) {
			return 'verified';
		}

		$cache = get_transient( 'wi_agent_fs_verified' );
		$known = ( is_array( $cache ) && isset( $cache['verified'] ) ) ? (bool) $cache['verified'] : null;
		if ( ! $force && null !== $known ) {
			return $known ? 'verified' : 'pending';
		}

		// Schloss VOR dem Aufruf (Gegenpruefung 11.11.): mehrere offene Karten fragen sonst
		// gleichzeitig bei Freemius und loesen den Uebergang mehrfach aus.
		if ( ! $force && get_transient( 'wi_agent_fs_verified_lock' ) ) {
			return ( true === $known ) ? 'verified' : 'pending';
		}
		if ( ! $force ) {
			set_transient( 'wi_agent_fs_verified_lock', 1, 15 );
		}

		$verified = null;
		$email    = '';
		$first    = '';
		$last     = '';
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
				$user = $fs->get_user();
				if ( is_object( $user ) ) {
					$email = isset( $user->email ) ? (string) $user->email : '';
					$first = isset( $user->first ) ? (string) $user->first : '';
					$last  = isset( $user->last ) ? (string) $user->last : '';
				}
			}
			if ( is_object( $fs ) && method_exists( $fs, 'get_api_user_scope' ) && method_exists( $fs, 'get_id' ) ) {
				try {
					$api = $fs->get_api_user_scope();
					if ( is_object( $api ) && method_exists( $api, 'get' ) ) {
						// Flush: die eigene Antwort darf nicht 24 Stunden im SDK-Cache liegen.
						$result = $api->get(
							'?plugin_id=' . absint( $fs->get_id() ) . '&fields=id,email,is_verified',
							true
						);
						if ( is_object( $result ) && ! isset( $result->error ) ) {
							$verified = ! empty( $result->is_verified );
							if ( ! empty( $result->email ) ) {
								$email = (string) $result->email;
							}
						}
					}
				} catch ( \Throwable $e ) {
					$verified = null;
				}
			}
		}

		// Keine Antwort: nichts raten, der letzte bekannte Stand bleibt stehen.
		if ( null === $verified ) {
			return ( true === $known ) ? 'verified' : 'pending';
		}

		set_transient(
			'wi_agent_fs_verified',
			array( 'verified' => $verified, 'at' => time() ),
			$verified ? 5 * MINUTE_IN_SECONDS : 15
		);

		if ( ! $verified ) {
			return 'pending';
		}

		wi_agent_site_mark_verified( $email, $first, $last );
		return 'verified';
	}
}

if ( ! function_exists( 'wi_agent_site_mark_verified' ) ) {
	/**
	 * Der Uebergang "Adresse ist jetzt bestaetigt": EINE Stelle, mehrfach aufrufbar
	 * (Tobias 2026-11-11).
	 *
	 * Drei Wege landen hier: der Klick auf der Seite (Freemius-Aktion account_email_verified),
	 * die Nachfrage bei Freemius (wi_agent_site_verification_refresh) und ein bereits
	 * bestaetigter lokaler Stand. Jeder Schritt ist wiederholbar, damit ein zweiter Aufruf
	 * nichts doppelt tut: die Merkung ist gesetzt, der Kontakt wird nur angelegt, wenn er fehlt.
	 *
	 * @param string $email Adresse (leer = aus dem Freemius-Stand nehmen).
	 * @param string $first Vorname, optional.
	 * @param string $last  Nachname, optional.
	 * @return void
	 */
	function wi_agent_site_mark_verified( $email = '', $first = '', $last = '' ) {
		$already = wi_agent_site_verified_mark() > 0;
		wi_agent_site_verified_mark( true );

		wi_ai_relay_gate_clear();
		wi_ai_relay_token_invalidate();
		// Die gemerkte Bestaetigungsadresse ist mit der Verbindung erledigt (Tobias 2026-11-12):
		// ein spaeterer Opt-in zeigt seine eigene Adresse, nicht die von vorher.
		delete_option( 'wi_optin_confirmation_email' );
		if ( function_exists( 'wi_agent_optin_funnel_done' ) ) {
			wi_agent_optin_funnel_done();
		}

		if ( ! function_exists( 'wi_optin_sync_email_to_groundhogg' ) ) {
			return;
		}
		if ( $already ) {
			// Schon einmal gelaufen: nur nachziehen, wenn der Kontakt fehlt.
			return;
		}
		if ( '' === $email && function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
				$user = $fs->get_user();
				if ( is_object( $user ) && ! empty( $user->email ) ) {
					$email = (string) $user->email;
					$first = isset( $user->first ) ? (string) $user->first : $first;
					$last  = isset( $user->last ) ? (string) $user->last : $last;
				}
			}
		}
		if ( '' === $email ) {
			$current = wp_get_current_user();
			$email   = ( $current instanceof WP_User ) ? (string) $current->user_email : '';
		}
		if ( '' !== $email ) {
			wi_optin_sync_email_to_groundhogg( $email, $first, $last );
		}
	}
}

if ( ! function_exists( 'wi_agent_site_verified_hook_register' ) ) {
	/**
	 * Freemius meldet die Bestaetigung selbst, wenn der Klick auf dieser Seite landet
	 * (`account_email_verified`). Damit haengt der Kontakt nicht daran, dass der Host danach
	 * noch den Assistenten oeffnet (Gegenpruefung 11.11., FUND 2).
	 *
	 * @return void
	 */
	function wi_agent_site_verified_hook_register() {
		static $registered = false;
		if ( $registered || ! function_exists( 'webinarignition_fs' ) ) {
			return;
		}
		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) || ! ( $fs instanceof \Freemius ) || ! method_exists( $fs, 'add_action' ) ) {
			return;
		}
		$registered = true;
		$fs->add_action( 'account_email_verified', 'wi_agent_site_verified_on_freemius', 20, 1 );
	}
}
add_action( 'webinarignition_fs_loaded', 'wi_agent_site_verified_hook_register' );
add_action( 'init', 'wi_agent_site_verified_hook_register', 26 );

if ( ! function_exists( 'wi_agent_site_verified_on_freemius' ) ) {
	/**
	 * Freemius hat die Adresse gerade als bestaetigt gemeldet.
	 *
	 * @param string $email Adresse.
	 * @return void
	 */
	function wi_agent_site_verified_on_freemius( $email = '' ) {
		wi_agent_site_mark_verified( (string) $email );
	}
}

/**
 * Kurzform fuer die Tore.
 *
 * @return bool
 */
function wi_agent_site_is_verified() {
	return 'verified' === wi_agent_site_connection_state();
}

if ( ! function_exists( 'wi_agent_unlock_signal_render' ) ) {
	/**
	 * Ein Zeichen im Browser, damit eine offene Assistenten-Seite sofort entsperrt
	 * (Tobias 2026-11-11).
	 *
	 * WARUM: Der Bestaetigungslink fuehrt am Ende auf diese Seite, mit dem Auftrag "Konto
	 * abgleichen". In genau dem Moment steht der neue Stand in der Datenbank, aber eine andere
	 * offene Karte im selben Browser merkt davon nichts. Ein `localStorage`-Schreiben ist das
	 * einzige Zeichen, das ohne Server und ohne Anfrage in allen Karten desselben Browsers
	 * ankommt; die Karte, die wartet, fragt daraufhin EINMAL nach und entsperrt.
	 *
	 * Kein Erlauben: das Zeichen ist faelschbar und entscheidet nichts. Die wartende Karte
	 * fragt danach die eigene Route, und die Seite fragt bei Freemius nach. Wer das Zeichen
	 * faelscht, bekommt eine Anfrage, keine Antwort.
	 *
	 * @return void
	 */
	function wi_agent_unlock_signal_render() {
		if ( ! function_exists( 'wi_agent_site_connection_state' ) ) {
			return;
		}
		if ( 'verified' !== wi_agent_site_connection_state() ) {
			return;
		}
		echo '<script>(function(){try{window.localStorage.setItem("wi-agent-unlocked",String(Date.now()));}catch(e){}})();</script>';
	}
	add_action( 'admin_footer', 'wi_agent_unlock_signal_render', 40 );
}
