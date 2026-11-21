<?php
/**
 * Opt-in account sync — one opt-in (Freemius), then the mail flows onward.
 *
 * After a successful Freemius opt-in (account connected) the same address is created in
 * Groundhogg — no second opt-in, no Groundhogg-without-Freemius path. Groundhogg is the follow-up,
 * never the gate (Tobias 2026-09-11).
 *
 * The WordPress user email is the one truth: the opt-in card writes it (see
 * wi-optin-email-capture.php) and, when a connected host changes it later, the Freemius account is
 * kept in step through the SDK's public user API scope — the SDK's own update_email() is private.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_groundhogg_active' ) ) {
	/**
	 * Is Groundhogg available in this request?
	 *
	 * Modern namespaced API first, legacy gh_add_contact() helper second (it no longer exists in
	 * Groundhogg 4.x — see the groundhogg/groundhogg.php plugin), active-plugin check last.
	 *
	 * @return bool
	 */
	function wi_optin_groundhogg_active() {
		if ( function_exists( 'Groundhogg\\get_contactdata' ) || class_exists( 'Groundhogg\\Contact' ) ) {
			return true;
		}
		if ( function_exists( 'gh_add_contact' ) ) {
			return true;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'groundhogg/groundhogg.php' );
	}
}

if ( ! function_exists( 'wi_optin_sync_email_to_groundhogg' ) ) {
	/**
	 * Create a Groundhogg contact for an opted-in address. Idempotent: an existing contact is left
	 * untouched (never reset its opt-in status), a missing one is created.
	 *
	 * @param string $email Email address (the opted-in one).
	 * @param string $first Optional first name — only used when creating.
	 * @param string $last  Optional last name — only used when creating.
	 * @return bool True when the contact exists afterwards.
	 */
	function wi_optin_sync_email_to_groundhogg( $email, $first = '', $last = '' ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) || ! wi_optin_groundhogg_active() ) {
			return false;
		}

		$first = trim( (string) $first );
		$last  = trim( (string) $last );

		try {
			// Groundhogg 4.x: get_contactdata() + the Contact constructor are the canonical API
			// (the same path the form submission handler uses).
			if ( function_exists( 'Groundhogg\\get_contactdata' ) && class_exists( 'Groundhogg\\Contact' ) ) {
				$existing = \Groundhogg\get_contactdata( $email );
				if ( is_object( $existing ) && $existing->exists() ) {
					return true;
				}

				$data = array( 'email' => $email );
				if ( '' !== $first ) {
					$data['first_name'] = $first;
				}
				if ( '' !== $last ) {
					$data['last_name'] = $last;
				}

				// The constructor fetches by email and creates the contact when it is missing.
				$contact = new \Groundhogg\Contact( $data );

				return is_object( $contact ) && $contact->exists();
			}

			// Legacy helper for older Groundhogg versions.
			if ( function_exists( 'gh_add_contact' ) ) {
				$result = gh_add_contact( array(
					'email'      => $email,
					'first_name' => $first,
					'last_name'  => $last,
				) );

				return ! is_wp_error( $result ) && ! empty( $result );
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		return false;
	}
}

if ( ! function_exists( 'wi_optin_on_site_verified_sync_groundhogg' ) ) {
	/**
	 * Bestaetigte Adresse: den Kontakt genau einmal nach Groundhogg spiegeln (OPTIN-21).
	 *
	 * 2026-11-16, warum der Haken gewechselt hat: bis heute hing die Stelle an dem Haken, den
	 * Freemius beim Herstellen der Kontoverbindung feuert. Der laeuft beim Opt-in, also in
	 * dem Moment, in dem die Adresse eingetragen wird und die Bestaetigungsmail gerade
	 * rausgeht. Damit entstand ein Kontakt fuer eine Adresse, die noch niemand bestaetigt
	 * hatte, und die Liste fuellte sich mit halben Verbindungen. Jetzt haengt die Stelle am
	 * eigenen Uebergang `wi_agent_site_verified`, den wi_agent_site_mark_verified() erst beim
	 * bestaetigten Stand ausloest. Ein vorhandener Kontakt wird nie ueberschrieben.
	 *
	 * 2026-11-16, gemessen: eine frische Installation meldet die Seite als verbunden, obwohl
	 * die Adresse unbestaetigt ist. Deshalb faellt die Stelle nicht mehr auf die
	 * Profiladresse zurueck (die ist nicht bestaetigt), und der Riegel nimmt den gesetzten
	 * Merker, nicht nur den Zustand der Seite.
	 *
	 * @param string $email Die bestaetigte Adresse; leer heisst: aus dem Freemius-Konto.
	 * @return void
	 */
	function wi_optin_on_site_verified_sync_groundhogg( $email = '' ) {
		$email = sanitize_email( (string) $email );
		$first = '';
		$last  = '';

		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'get_user' ) ) {
				$account_user = $fs->get_user();
				if ( is_object( $account_user ) ) {
					if ( '' === $email && ! empty( $account_user->email ) ) {
						$email = sanitize_email( (string) $account_user->email );
					}
					if ( ! empty( $account_user->first ) ) {
						$first = (string) $account_user->first;
					}
					if ( ! empty( $account_user->last ) ) {
						$last = (string) $account_user->last;
					}
				}
			}
		}

		if ( '' === $email || ! is_email( $email ) ) {
			// Kein Rueckfall auf die Profiladresse (Tobias 2026-11-16): die ist nicht
			// bestaetigt. Bleibt die Adresse nach Aktion und Freemius-Konto leer oder
			// ungueltig, wird nichts geschrieben, statt einen fremden Kontakt anzulegen.
			return;
		}

		// Der Riegel nimmt den gesetzten Merker (Tobias 2026-11-16): der Zustand der Seite
		// liefert 'pending', solange Freemius lokal noch is_pending_activation() sagt, auch
		// wenn der Merker schon steht. Der Merker ist der Beweis, dass die Adresse bestaetigt
		// wurde, und gewinnt deshalb.
		if ( function_exists( 'wi_agent_site_verified_mark' ) && wi_agent_site_verified_mark() <= 0
			&& function_exists( 'wi_agent_site_is_verified' ) && ! wi_agent_site_is_verified() ) {
			return;
		}

		wi_optin_sync_email_to_groundhogg( $email, $first, $last );
	}
}

// Der eigene Uebergang der Seite, nicht mehr der Haken des SDK (OPTIN-21, 2026-11-16).
add_action( 'wi_agent_site_verified', 'wi_optin_on_site_verified_sync_groundhogg', 10, 1 );

if ( ! function_exists( 'wi_optin_push_email_to_freemius' ) ) {
	/**
	 * Push a new account email to Freemius.
	 *
	 * Freemius ships no public wrapper for this: its own update_email() is private. We therefore
	 * make the exact same request through the public user API scope (FS_Api::call) — no
	 * reflection, no private method. Freemius sends a verification mail to the new address; the
	 * change only completes once it is confirmed (Freemius' own flow, it cannot be skipped).
	 *
	 * @param Freemius $fs               Connected Freemius instance.
	 * @param string   $new_email        New address.
	 * @param bool     $allow_disposable Der Host hat im selben Absenden ausdruecklich fortgesetzt.
	 * @return bool
	 */
	function wi_optin_push_email_to_freemius( $fs, $new_email, $allow_disposable = false ) {
		$new_email = sanitize_email( (string) $new_email );
		if ( ! is_email( $new_email ) || ! is_object( $fs ) ) {
			return false;
		}

		// Gegenpruefung 21.11.2026 (ROT 1): derselbe Tor wie auf der Karte. Bis hierher ging
		// "Erneut senden" an einer Wegwerf-Adresse ungeprueft zu Freemius, weil nur
		// `wi_optin_request_confirmation()` prueft und dieser Push einen eigenen Weg nimmt.
		// Der Riegel sitzt deshalb in DIESER Funktion: sie ist die einzige Stelle, die eine
		// Adresse an Freemius schickt, also deckt der Riegel auch den Haken an
		// `profile_update` ab. Ohne ausdrueckliches Fortsetzen (Merker je Adresse, nur
		// Admins) und ohne Sandbox-Adresse geht nichts raus.
		// Fail-closed (Gegenpruefung 21.11.2026): fehlt der Helfer, geht nichts raus. Vorher liess
		// ein `function_exists()` die Adresse ungeprueft durch, wenn der Include fehlte.
		if ( ! function_exists( 'wi_optin_disposable_may_pass' ) || ! wi_optin_disposable_may_pass( $new_email, $allow_disposable ) ) {
			return false;
		}
		if ( function_exists( 'wi_optin_email_is_sandbox_domain' ) && wi_optin_email_is_sandbox_domain( $new_email ) ) {
			return false;
		}
		if ( ! method_exists( $fs, 'get_api_user_scope' ) || ! method_exists( $fs, 'get_id' ) ) {
			return false;
		}

		$after_confirm_url = method_exists( $fs, 'get_account_url' )
			? $fs->get_account_url( false, array( 'fs_action' => 'sync_user' ) )
			: admin_url( 'admin.php?page=webinarignition-dashboard-account' );

		try {
			$api = $fs->get_api_user_scope();
			if ( ! is_object( $api ) || ! method_exists( $api, 'call' ) ) {
				return false;
			}

			$result = $api->call(
				'?plugin_id=' . absint( $fs->get_id() ) . '&fields=id,email,is_verified',
				'put',
				array(
					'email'                   => $new_email,
					'after_email_confirm_url' => $after_confirm_url,
				)
			);

			return is_object( $result ) && empty( $result->error );
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}

if ( ! function_exists( 'wi_optin_sync_freemius_account_email' ) ) {
	/**
	 * WP profile email changed — carry it over to the connected Freemius account.
	 *
	 * Guard: only when the site is connected AND the changed WP user really is the Freemius account
	 * owner (their OLD address matched the Freemius account). So an unrelated admin editing their
	 * own profile never silently renames the site account.
	 *
	 * @param int          $user_id       Updated user ID.
	 * @param WP_User|null $old_user_data User object before the update.
	 * @return void
	 */
	function wi_optin_sync_freemius_account_email( $user_id, $old_user_data = null ) {
		if ( ! function_exists( 'webinarignition_fs' ) ) {
			return;
		}

		$fs = webinarignition_fs();
		if ( ! is_object( $fs ) || ! method_exists( $fs, 'is_registered' ) || ! $fs->is_registered() ) {
			return;
		}
		if ( ! method_exists( $fs, 'get_user' ) ) {
			return;
		}

		$fs_user = $fs->get_user();
		if ( ! is_object( $fs_user ) || empty( $fs_user->email ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! ( $user instanceof WP_User ) ) {
			return;
		}

		$new_email = (string) $user->user_email;
		$old_email = ( is_object( $old_user_data ) && isset( $old_user_data->user_email ) )
			? (string) $old_user_data->user_email
			: '';

		if ( ! is_email( $new_email ) || $new_email === $old_email ) {
			return;
		}

		// Follow only the account owner, never another admin's own address.
		if ( 0 !== strcasecmp( $old_email, (string) $fs_user->email ) ) {
			return;
		}
		if ( 0 === strcasecmp( $new_email, (string) $fs_user->email ) ) {
			return;
		}

		wi_optin_push_email_to_freemius( $fs, $new_email );
	}
}

add_action( 'profile_update', 'wi_optin_sync_freemius_account_email', 20, 2 );
