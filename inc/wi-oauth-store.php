<?php
/**
 * WebinarIgnition — OAuth 2.1 storage layer (P1a).
 *
 * Three tables, one job each: the clients that registered themselves, the
 * short-lived authorization codes, and the access/refresh tokens. Nothing in
 * this file talks HTTP — inc/wi-oauth-server.php does that, and it is the only
 * caller. Keeping the two apart means the storage rules (hash before write,
 * single-use codes, refresh rotation, family revocation) live in one place and
 * cannot be worked around by a second endpoint added later.
 *
 * Two rules run through every function here and are not negotiable:
 *
 *   1. No secret is ever written in clear text. Client secrets, authorization
 *      codes, access tokens and refresh tokens are stored as sha256 hashes. The
 *      raw value exists exactly once, in the HTTP response that hands it out.
 *      A database dump therefore yields nothing that can be replayed.
 *   2. Every query goes through $wpdb->prepare().
 *
 * PHP 7.4 compatible: no match, no nullsafe, no named arguments, no enums.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema version. Bump when a column changes so dbDelta runs once more.
 */
if ( ! defined( 'WI_OAUTH_DB_VERSION' ) ) {
	define( 'WI_OAUTH_DB_VERSION', '1' );
}

/**
 * Cron hook that clears out expired codes and tokens.
 */
if ( ! defined( 'WI_OAUTH_CLEANUP_HOOK' ) ) {
	define( 'WI_OAUTH_CLEANUP_HOOK', 'wi_oauth_cleanup' );
}

/**
 * Full table name for one of the three OAuth tables.
 *
 * @param string $which clients|codes|tokens.
 * @return string
 */
function wi_oauth_table( $which ) {
	global $wpdb;

	$map = array(
		'clients' => 'wi_oauth_clients',
		'codes'   => 'wi_oauth_codes',
		'tokens'  => 'wi_oauth_tokens',
	);

	$slug = isset( $map[ $which ] ) ? $map[ $which ] : 'wi_oauth_clients';

	return $wpdb->prefix . $slug;
}

/**
 * How long an access token is valid, in seconds.
 *
 * Short on purpose: a leaked access token is only useful for an hour, and the
 * refresh token that replaces it is rotated on every use.
 *
 * @return int
 */
function wi_oauth_access_ttl() {
	$ttl = (int) apply_filters( 'wi_oauth_access_token_ttl', HOUR_IN_SECONDS );

	return ( $ttl > 60 ) ? $ttl : 60;
}

/**
 * How long a refresh token is valid, in seconds.
 *
 * @return int
 */
function wi_oauth_refresh_ttl() {
	$ttl = (int) apply_filters( 'wi_oauth_refresh_token_ttl', 30 * DAY_IN_SECONDS );

	return ( $ttl > HOUR_IN_SECONDS ) ? $ttl : HOUR_IN_SECONDS;
}

/**
 * How long an authorization code is valid, in seconds.
 *
 * The spec allows up to ten minutes; sixty seconds is enough for a browser
 * redirect and leaves a stolen code almost no window.
 *
 * @return int
 */
function wi_oauth_code_ttl() {
	$ttl = (int) apply_filters( 'wi_oauth_code_ttl', 60 );

	return ( $ttl > 10 && $ttl <= 600 ) ? $ttl : 60;
}

/**
 * Hash a secret for storage and comparison.
 *
 * @param string $secret Raw secret.
 * @return string 64 hex characters.
 */
function wi_oauth_hash( $secret ) {
	return hash( 'sha256', (string) $secret );
}

/**
 * A fresh random secret.
 *
 * wp_generate_password() draws from wp_rand(), which uses the platform CSPRNG.
 * rand()/mt_rand()/uniqid() are never used for anything in this file.
 *
 * @param int $length Characters.
 * @return string
 */
function wi_oauth_random_secret( $length = 64 ) {
	$length = (int) $length;
	if ( $length < 24 ) {
		$length = 24;
	}

	return wp_generate_password( $length, false, false );
}

/**
 * Current UTC timestamp in MySQL datetime format.
 *
 * @param int $offset Seconds to add.
 * @return string
 */
function wi_oauth_now( $offset = 0 ) {
	return gmdate( 'Y-m-d H:i:s', time() + (int) $offset );
}

/**
 * Create or upgrade the three tables. O(1) return once current.
 *
 * @return void
 */
function wi_oauth_maybe_create_tables() {
	if ( get_option( 'wi_oauth_db_version', '' ) === WI_OAUTH_DB_VERSION ) {
		return;
	}

	global $wpdb;

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$charset = $wpdb->get_charset_collate();
	$clients = wi_oauth_table( 'clients' );
	$codes   = wi_oauth_table( 'codes' );
	$tokens  = wi_oauth_table( 'tokens' );

	$sql_clients = "CREATE TABLE {$clients} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_id varchar(64) NOT NULL,
		client_secret_hash varchar(64) NOT NULL DEFAULT '',
		client_name varchar(191) NOT NULL DEFAULT '',
		redirect_uris text NOT NULL,
		grant_types varchar(191) NOT NULL DEFAULT '',
		response_types varchar(191) NOT NULL DEFAULT '',
		auth_method varchar(40) NOT NULL DEFAULT 'none',
		scope varchar(191) NOT NULL DEFAULT '',
		created_gmt datetime NOT NULL,
		created_ip varchar(100) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		UNIQUE KEY client_id (client_id),
		KEY created_gmt (created_gmt)
	) {$charset};";

	$sql_codes = "CREATE TABLE {$codes} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		code_hash varchar(64) NOT NULL,
		client_id varchar(64) NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		redirect_uri text NOT NULL,
		code_challenge varchar(191) NOT NULL DEFAULT '',
		challenge_method varchar(10) NOT NULL DEFAULT 'S256',
		scope varchar(191) NOT NULL DEFAULT '',
		resource varchar(255) NOT NULL DEFAULT '',
		created_gmt datetime NOT NULL,
		expires_gmt datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY code_hash (code_hash),
		KEY expires_gmt (expires_gmt)
	) {$charset};";

	$sql_tokens = "CREATE TABLE {$tokens} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		token_hash varchar(64) NOT NULL,
		token_type varchar(10) NOT NULL DEFAULT 'access',
		client_id varchar(64) NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		family_id varchar(64) NOT NULL DEFAULT '',
		scope varchar(191) NOT NULL DEFAULT '',
		resource varchar(255) NOT NULL DEFAULT '',
		used tinyint(1) NOT NULL DEFAULT 0,
		revoked tinyint(1) NOT NULL DEFAULT 0,
		created_gmt datetime NOT NULL,
		expires_gmt datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY token_hash (token_hash),
		KEY family_id (family_id),
		KEY expires_gmt (expires_gmt),
		KEY user_id (user_id)
	) {$charset};";

	dbDelta( $sql_clients );
	dbDelta( $sql_codes );
	dbDelta( $sql_tokens );

	update_option( 'wi_oauth_db_version', WI_OAUTH_DB_VERSION, false );
}

/**
 * Table creation plus the nightly cleanup schedule.
 *
 * Runs on init 0, the same place inc/wi-schema-apply.php sits, so a site that
 * updated the plugin instead of re-activating it still gets the tables.
 *
 * @return void
 */
function wi_oauth_boot_storage() {
	wi_oauth_maybe_create_tables();

	if ( ! wp_next_scheduled( WI_OAUTH_CLEANUP_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', WI_OAUTH_CLEANUP_HOOK );
	}
}

/*
 * Measured on staging 2026-08-26, and it is the reason this is not a plain add_action:
 * WebinarIgnition pulls its includes from inside its own `init` callback, so by the time
 * this file is read, `init` is already running and priority 0 is long past. The hook was
 * registered correctly and never fired once — the three tables were simply never created,
 * on any request, and the first client registration would have died on a missing table.
 *
 * So: if init has already happened, do the work now; otherwise hook it as intended. Both
 * paths are cheap — maybe_create_tables() returns on a single option read once the
 * schema is current.
 */
if ( did_action( 'init' ) ) {
	wi_oauth_boot_storage();
} else {
	add_action( 'init', 'wi_oauth_boot_storage', 0 );
}

/**
 * Delete what has expired.
 *
 * Codes die a minute after they are issued, so anything expired is rubbish.
 * Tokens are kept for a grace week after expiry — long enough that a support
 * question about "it stopped working yesterday" can still be answered from the
 * row, short enough that the table does not grow forever.
 *
 * @return void
 */
function wi_oauth_cleanup() {
	global $wpdb;

	$codes  = wi_oauth_table( 'codes' );
	$tokens = wi_oauth_table( 'tokens' );

	$clients = wi_oauth_table( 'clients' );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$codes}` WHERE `expires_gmt` < %s", wi_oauth_now() ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM `{$tokens}` WHERE `expires_gmt` < %s", wi_oauth_now( -7 * DAY_IN_SECONDS ) ) );

	// Registration is open to anyone, so every abandoned "add this connector" attempt
	// leaves a client row behind that nothing ever deletes. Only rows that never reached
	// a token are swept, and only after thirty days: a client that completed an
	// authorisation once has a token row and is left alone, however old it is. That way
	// a connection the host set up months ago and uses rarely can never be swept out
	// from under them.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$clients}`
			 WHERE `created_gmt` < %s
			   AND `client_id` NOT IN ( SELECT DISTINCT `client_id` FROM `{$tokens}` )",
			wi_oauth_now( -30 * DAY_IN_SECONDS )
		)
	);
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
}
add_action( WI_OAUTH_CLEANUP_HOOK, 'wi_oauth_cleanup' );

/**
 * The requesting IP address.
 *
 * REMOTE_ADDR only. X-Forwarded-For is deliberately NOT read: it is a header
 * the caller controls, so trusting it would turn the rate limits below into a
 * suggestion. Behind a reverse proxy this makes the limit shared rather than
 * per-visitor — the safe direction of that trade.
 *
 * @return string
 */
function wi_oauth_client_ip() {
	if ( ! isset( $_SERVER['REMOTE_ADDR'] ) ) {
		return 'unknown';
	}

	return substr( sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ), 0, 100 );
}

/**
 * Rolling rate limit per IP address.
 *
 * Same shape as wi_abilities_rate_floor() in inc/wi-abilities.php — a list of
 * timestamps in a transient, older entries dropped — but keyed per caller,
 * because these endpoints are reachable without any login at all.
 *
 * @param string $bucket    What is being limited.
 * @param int    $max_calls Calls allowed inside the window.
 * @param int    $window    Window length in seconds.
 * @return bool True when allowed.
 */
function wi_oauth_rate_floor( $bucket, $max_calls, $window ) {
	$key    = 'wi_oauth_floor_' . substr( md5( $bucket . '|' . wi_oauth_client_ip() ), 0, 32 );
	$calls  = get_transient( $key );
	$calls  = is_array( $calls ) ? $calls : array();
	$cutoff = time() - (int) $window;

	foreach ( $calls as $i => $stamp ) {
		if ( (int) $stamp < $cutoff ) {
			unset( $calls[ $i ] );
		}
	}
	$calls = array_values( $calls );

	if ( count( $calls ) >= (int) $max_calls ) {
		return false;
	}

	$calls[] = time();
	set_transient( $key, $calls, (int) $window );

	return true;
}

/* -------------------------------------------------------------------------
 * Clients
 * ---------------------------------------------------------------------- */

/**
 * Store a newly registered client.
 *
 * @param array<string,mixed> $data client_name, redirect_uris (array), auth_method,
 *                                  grant_types (array), response_types (array), scope.
 * @return array<string,mixed>|WP_Error Row data plus the raw secret when confidential.
 */
function wi_oauth_create_client( array $data ) {
	global $wpdb;

	$client_id   = 'wi_' . wi_oauth_random_secret( 32 );
	$auth_method = isset( $data['auth_method'] ) ? (string) $data['auth_method'] : 'none';
	$raw_secret  = '';
	$secret_hash = '';

	if ( 'none' !== $auth_method ) {
		$raw_secret  = wi_oauth_random_secret( 64 );
		$secret_hash = wi_oauth_hash( $raw_secret );
	}

	$redirect_uris = isset( $data['redirect_uris'] ) && is_array( $data['redirect_uris'] ) ? array_values( $data['redirect_uris'] ) : array();
	$grant_types   = isset( $data['grant_types'] ) && is_array( $data['grant_types'] ) ? array_values( $data['grant_types'] ) : array( 'authorization_code', 'refresh_token' );
	$resp_types    = isset( $data['response_types'] ) && is_array( $data['response_types'] ) ? array_values( $data['response_types'] ) : array( 'code' );

	$row = array(
		'client_id'          => $client_id,
		'client_secret_hash' => $secret_hash,
		'client_name'        => isset( $data['client_name'] ) ? substr( (string) $data['client_name'], 0, 191 ) : '',
		'redirect_uris'      => (string) wp_json_encode( $redirect_uris ),
		'grant_types'        => substr( implode( ' ', $grant_types ), 0, 191 ),
		'response_types'     => substr( implode( ' ', $resp_types ), 0, 191 ),
		'auth_method'        => substr( $auth_method, 0, 40 ),
		'scope'              => isset( $data['scope'] ) ? substr( (string) $data['scope'], 0, 191 ) : '',
		'created_gmt'        => wi_oauth_now(),
		'created_ip'         => wi_oauth_client_ip(),
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ok = $wpdb->insert( wi_oauth_table( 'clients' ), $row );
	if ( ! $ok ) {
		return new WP_Error(
			'wi_oauth_store',
			__( 'The connection could not be saved on this site. Please try again in a moment.', 'webinar-ignition' )
		);
	}

	$row['redirect_uris'] = $redirect_uris;
	$row['raw_secret']    = $raw_secret;

	return $row;
}

/**
 * Look one client up by its public id.
 *
 * @param string $client_id Client id.
 * @return array<string,mixed>|null
 */
function wi_oauth_get_client( $client_id ) {
	global $wpdb;

	$client_id = (string) $client_id;
	if ( '' === $client_id || strlen( $client_id ) > 64 ) {
		return null;
	}

	$table = wi_oauth_table( 'clients' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE `client_id` = %s LIMIT 1", $client_id ), ARRAY_A );
	if ( ! is_array( $row ) ) {
		return null;
	}

	$uris                 = json_decode( (string) $row['redirect_uris'], true );
	$row['redirect_uris'] = is_array( $uris ) ? $uris : array();

	return $row;
}

/**
 * Does the presented secret match the stored one?
 *
 * @param array<string,mixed> $client Client row.
 * @param string              $secret Presented secret.
 * @return bool
 */
function wi_oauth_client_secret_matches( array $client, $secret ) {
	$stored = isset( $client['client_secret_hash'] ) ? (string) $client['client_secret_hash'] : '';
	if ( '' === $stored ) {
		return false;
	}

	return hash_equals( $stored, wi_oauth_hash( (string) $secret ) );
}

/**
 * Is this a public client (no secret, PKCE only)?
 *
 * @param array<string,mixed> $client Client row.
 * @return bool
 */
function wi_oauth_client_is_public( array $client ) {
	return 'none' === ( isset( $client['auth_method'] ) ? (string) $client['auth_method'] : 'none' );
}

/* -------------------------------------------------------------------------
 * Authorization codes
 * ---------------------------------------------------------------------- */

/**
 * Store one authorization code and return the raw value.
 *
 * @param array<string,mixed> $data client_id, user_id, redirect_uri, code_challenge,
 *                                  challenge_method, scope, resource.
 * @return string|WP_Error Raw code.
 */
function wi_oauth_issue_code( array $data ) {
	global $wpdb;

	$code = wi_oauth_random_secret( 64 );

	$row = array(
		'code_hash'        => wi_oauth_hash( $code ),
		'client_id'        => isset( $data['client_id'] ) ? substr( (string) $data['client_id'], 0, 64 ) : '',
		'user_id'          => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
		'redirect_uri'     => isset( $data['redirect_uri'] ) ? (string) $data['redirect_uri'] : '',
		'code_challenge'   => isset( $data['code_challenge'] ) ? substr( (string) $data['code_challenge'], 0, 191 ) : '',
		'challenge_method' => 'S256',
		'scope'            => isset( $data['scope'] ) ? substr( (string) $data['scope'], 0, 191 ) : '',
		'resource'         => isset( $data['resource'] ) ? substr( (string) $data['resource'], 0, 255 ) : '',
		'created_gmt'      => wi_oauth_now(),
		'expires_gmt'      => wi_oauth_now( wi_oauth_code_ttl() ),
	);

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ok = $wpdb->insert( wi_oauth_table( 'codes' ), $row );
	if ( ! $ok ) {
		return new WP_Error(
			'wi_oauth_store',
			__( 'This site could not finish the connection. Please try again in a moment.', 'webinar-ignition' )
		);
	}

	return $code;
}

/**
 * Redeem a code: read it and delete it in the same breath.
 *
 * The DELETE is what makes the code single-use, and it is what decides a race:
 * two simultaneous redemptions both read the row, but only one DELETE reports a
 * removed row. The loser gets null and the caller refuses it.
 *
 * @param string $code Raw code.
 * @return array<string,mixed>|null
 */
function wi_oauth_consume_code( $code ) {
	global $wpdb;

	$code = (string) $code;
	if ( '' === $code ) {
		return null;
	}

	$table = wi_oauth_table( 'codes' );
	$hash  = wi_oauth_hash( $code );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE `code_hash` = %s LIMIT 1", $hash ), ARRAY_A );
	if ( ! is_array( $row ) || ! hash_equals( (string) $row['code_hash'], $hash ) ) {
		return null;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$deleted = $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) );
	if ( ! $deleted ) {
		return null;
	}

	if ( strtotime( (string) $row['expires_gmt'] . ' UTC' ) < time() ) {
		return null;
	}

	return $row;
}

/* -------------------------------------------------------------------------
 * Tokens
 * ---------------------------------------------------------------------- */

/**
 * Issue an access token and a refresh token belonging to one family.
 *
 * The family id is what makes stolen-refresh-token detection possible: every
 * rotation keeps the id, so revoking the family kills the whole chain at once.
 *
 * @param array<string,mixed> $data client_id, user_id, scope, resource, family_id.
 * @return array<string,mixed>|WP_Error access_token, refresh_token, expires_in, family_id.
 */
function wi_oauth_issue_token_pair( array $data ) {
	global $wpdb;

	$table  = wi_oauth_table( 'tokens' );
	$family = isset( $data['family_id'] ) && '' !== (string) $data['family_id']
		? substr( (string) $data['family_id'], 0, 64 )
		: wi_oauth_random_secret( 32 );

	$access  = wi_oauth_random_secret( 64 );
	$refresh = wi_oauth_random_secret( 64 );

	$common = array(
		'client_id' => isset( $data['client_id'] ) ? substr( (string) $data['client_id'], 0, 64 ) : '',
		'user_id'   => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
		'family_id' => $family,
		'scope'     => isset( $data['scope'] ) ? substr( (string) $data['scope'], 0, 191 ) : '',
		'resource'  => isset( $data['resource'] ) ? substr( (string) $data['resource'], 0, 255 ) : '',
		'used'      => 0,
		'revoked'   => 0,
	);

	$access_row               = $common;
	$access_row['token_hash'] = wi_oauth_hash( $access );
	$access_row['token_type'] = 'access';
	$access_row['created_gmt'] = wi_oauth_now();
	$access_row['expires_gmt'] = wi_oauth_now( wi_oauth_access_ttl() );

	$refresh_row               = $common;
	$refresh_row['token_hash'] = wi_oauth_hash( $refresh );
	$refresh_row['token_type'] = 'refresh';
	$refresh_row['created_gmt'] = wi_oauth_now();
	$refresh_row['expires_gmt'] = wi_oauth_now( wi_oauth_refresh_ttl() );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery
	$ok_a = $wpdb->insert( $table, $access_row );
	$ok_r = $wpdb->insert( $table, $refresh_row );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery

	if ( ! $ok_a || ! $ok_r ) {
		return new WP_Error(
			'wi_oauth_store',
			__( 'This site could not store the new connection. Please try connecting again.', 'webinar-ignition' )
		);
	}

	return array(
		'access_token'  => $access,
		'refresh_token' => $refresh,
		'expires_in'    => wi_oauth_access_ttl(),
		'family_id'     => $family,
		'scope'         => $common['scope'],
	);
}

/**
 * Find a token row by its raw value.
 *
 * Returns the row whatever its state — expired, used, revoked. The caller
 * decides, because "revoked refresh token presented again" has to be told apart
 * from "no such token".
 *
 * @param string $token Raw token.
 * @param string $type  access|refresh.
 * @return array<string,mixed>|null
 */
function wi_oauth_find_token( $token, $type ) {
	global $wpdb;

	$token = (string) $token;
	if ( '' === $token ) {
		return null;
	}

	$table = wi_oauth_table( 'tokens' );
	$hash  = wi_oauth_hash( $token );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT * FROM `{$table}` WHERE `token_hash` = %s AND `token_type` = %s LIMIT 1", $hash, (string) $type ),
		ARRAY_A
	);

	if ( ! is_array( $row ) || ! hash_equals( (string) $row['token_hash'], $hash ) ) {
		return null;
	}

	return $row;
}

/**
 * Has this token run out or been withdrawn?
 *
 * @param array<string,mixed> $row Token row.
 * @return bool
 */
function wi_oauth_token_is_live( array $row ) {
	if ( ! empty( $row['revoked'] ) ) {
		return false;
	}

	return strtotime( (string) $row['expires_gmt'] . ' UTC' ) >= time();
}

/**
 * Claim a refresh token for exactly one rotation.
 *
 * The UPDATE carries `used` = 0 in its WHERE clause, so the database decides the
 * winner. Two clients replaying the same refresh token cannot both proceed.
 *
 * @param int $token_row_id Row id.
 * @return bool True when this caller won the claim.
 */
function wi_oauth_claim_refresh_token( $token_row_id ) {
	global $wpdb;

	$table = wi_oauth_table( 'tokens' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->query(
		$wpdb->prepare( "UPDATE `{$table}` SET `used` = 1, `revoked` = 1 WHERE `id` = %d AND `used` = 0 AND `revoked` = 0", (int) $token_row_id )
	);

	return 1 === (int) $rows;
}

/**
 * Withdraw every token in one family.
 *
 * Called when a refresh token that was already rotated shows up again. That
 * means one of the two holders is not the client we gave it to, and there is no
 * way to tell which — so both lose access and the host reconnects once.
 *
 * @param string $family_id Family id.
 * @return int Rows changed.
 */
function wi_oauth_revoke_family( $family_id ) {
	global $wpdb;

	$family_id = (string) $family_id;
	if ( '' === $family_id ) {
		return 0;
	}

	$table = wi_oauth_table( 'tokens' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->query(
		$wpdb->prepare( "UPDATE `{$table}` SET `revoked` = 1 WHERE `family_id` = %s AND `revoked` = 0", $family_id )
	);
}

/**
 * Withdraw one single token.
 *
 * @param int $token_row_id Row id.
 * @return bool
 */
function wi_oauth_revoke_token_row( $token_row_id ) {
	global $wpdb;

	$table = wi_oauth_table( 'tokens' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (bool) $wpdb->query(
		$wpdb->prepare( "UPDATE `{$table}` SET `revoked` = 1 WHERE `id` = %d", (int) $token_row_id )
	);
}

/**
 * Withdraw every token a user holds.
 *
 * Hooked to user deletion below, and available to any future "disconnect all
 * AI clients" button.
 *
 * @param int $user_id User id.
 * @return int Rows changed.
 */
function wi_oauth_revoke_user_tokens( $user_id ) {
	global $wpdb;

	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return 0;
	}

	$table = wi_oauth_table( 'tokens' );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->query(
		$wpdb->prepare( "UPDATE `{$table}` SET `revoked` = 1 WHERE `user_id` = %d AND `revoked` = 0", $user_id )
	);
}
add_action( 'deleted_user', 'wi_oauth_revoke_user_tokens' );
