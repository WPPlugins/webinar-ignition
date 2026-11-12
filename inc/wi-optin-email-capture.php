<?php
/**
 * Sandbox opt-in email capture.
 *
 * Sandbox installs (TasteWP, InstaWP, Playground) and dead profile mails used to hide the
 * opt-in card entirely. Instead we keep the card and offer a real email field so the
 * Freemius confirmation reaches an inbox the user can actually open.
 *
 * P90 #A1060 (diagnose), #A1062 (sandbox/capture helpers), #A1063 (admin_post handler).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_optin_str_ends_with' ) ) {
	/**
	 * PHP 7.4-safe suffix check (str_ends_with is PHP 8+).
	 */
	function wi_optin_str_ends_with( $haystack, $needle ) {
		$haystack = (string) $haystack;
		$needle   = (string) $needle;
		$len      = strlen( $needle );
		if ( 0 === $len ) {
			return true;
		}
		return substr( $haystack, - $len ) === $needle;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_enabled' ) ) {
	/**
	 * Feature flag. Option wi_optin_email_capture defaults on, filter allows mu-plugin override.
	 *
	 * @return bool
	 */
	function wi_optin_email_capture_enabled() {
		// String "0" must disable ( (bool) "0" is true in PHP ).
		$enabled = ( '0' !== (string) get_option( 'wi_optin_email_capture', '1' ) );
		return (bool) apply_filters( 'wi_optin_email_capture_enabled', $enabled );
	}
}

if ( ! function_exists( 'wi_optin_is_sandbox_host' ) ) {
	/**
	 * Is the current (or given) host a WordPress sandbox environment?
	 *
	 * Empty on purpose (Tobias 2026-11-12): a sandbox is the test bed for the host journey, so
	 * it has to behave exactly like a real host. No host name is special any more, neither a
	 * playground (TasteWP, InstaWP, Playground) nor localhost, and the opt-in card therefore no
	 * longer says "This site uses a temporary address" for them. What still asks for an address
	 * is the profile mail itself (wi_optin_profile_email_is_dead), on every host alike.
	 *
	 * The Freemius playground anonymous mode is switched off for the same reason in
	 * webinarignition.php (fs_playground_anonymous_mode_webinar-ignition).
	 *
	 * The filter stays, so a developer can put a host back on the list for a single test.
	 *
	 * @param string $host Optional host. Defaults to HTTP_HOST.
	 * @return bool
	 */
	function wi_optin_is_sandbox_host( $host = '' ) {
		if ( '' === $host ) {
			$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		}
		$host = strtolower( $host );
		if ( false !== strpos( $host, ':' ) ) {
			$host = substr( $host, 0, strpos( $host, ':' ) );
		}

		$is_sandbox = false;
		$sandbox_hosts = (array) apply_filters( 'wi_optin_sandbox_hosts', array() );
		if ( '' !== $host ) {
			foreach ( $sandbox_hosts as $domain ) {
				$domain = strtolower( trim( (string) $domain ) );
				if ( '' === $domain ) {
					continue;
				}
				// Exact and suffix matches only, no substring match on "local" (old yield-loss bug).
				if ( $host === $domain || wi_optin_str_ends_with( $host, '.' . $domain ) || wi_optin_str_ends_with( $host, '-' . $domain ) ) {
					$is_sandbox = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'wi_optin_is_sandbox_host', $is_sandbox, $host );
	}
}

if ( ! function_exists( 'wi_optin_email_is_sandbox_domain' ) ) {
	/**
	 * Does the email use a temporary sandbox domain? Never a valid capture target.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	function wi_optin_email_is_sandbox_domain( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return false;
		}
		$parts  = explode( '@', $email );
		$domain = strtolower( trim( (string) end( $parts ) ) );
		if ( '' === $domain ) {
			return false;
		}
		$deny = array( 'tastewp.com', 'instawp.co', 'instawp.link', 'instawp.xyz', 'playground.wordpress.net' );
		foreach ( $deny as $d ) {
			if ( $domain === $d || wi_optin_str_ends_with( $domain, '.' . $d ) ) {
				return true;
			}
		}
		if ( 'local' === $domain || wi_optin_str_ends_with( $domain, '.local' ) ) {
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'wi_optin_profile_email_is_dead' ) ) {
	/**
	 * Is the given profile email unreachable (empty, malformed, sandbox domain, or MX/A/AAAA fail)?
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	function wi_optin_profile_email_is_dead( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return true;
		}
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			return true;
		}
		if ( function_exists( 'wi_mail_email_domain_check' ) ) {
			$check = wi_mail_email_domain_check( $email );
			if ( is_array( $check ) && empty( $check['valid'] ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_optin_confirmation_email' ) ) {
	/**
	 * Die Adresse, an die die Freemius-Bestaetigung gegangen ist.
	 *
	 * Tobias 2026-11-12, gemessen auf einer TasteWP-Seite: Die Adresskarte trug
	 * catch@wp2leads.com ein, die Mail ging dorthin, die Karte im Zustand "Bestaetigung
	 * unterwegs" sagte aber license@saleswonder.biz, weil sie die Profiladresse druckte.
	 * Der Host suchte im falschen Postfach.
	 *
	 * Ohne Eintragen ueber die Karte ist die Profiladresse die richtige; dann bleibt es bei ihr.
	 *
	 * @return string Adresse, oder '' wenn keine bekannt ist.
	 */
	function wi_optin_confirmation_email() {
		$stored = sanitize_email( (string) get_option( 'wi_optin_confirmation_email', '' ) );
		if ( '' !== $stored && is_email( $stored ) ) {
			return $stored;
		}
		$user = wp_get_current_user();
		return ( $user instanceof WP_User ) ? (string) $user->user_email : '';
	}
}

if ( ! function_exists( 'wi_optin_needs_capture' ) ) {
	/**
	 * Should the opt-in card render the email capture field?
	 * True on sandbox hosts or when the WP profile email is dead, while the feature is enabled.
	 *
	 * @param string|null $profile_email Optional profile email; resolved from current user when null.
	 * @return bool
	 */
	function wi_optin_needs_capture( $profile_email = null ) {
		if ( ! wi_optin_email_capture_enabled() ) {
			return false;
		}
		if ( wi_optin_is_sandbox_host() ) {
			return true;
		}
		if ( null === $profile_email ) {
			$user          = wp_get_current_user();
			$profile_email = ( $user instanceof WP_User ) ? $user->user_email : '';
		}
		return wi_optin_profile_email_is_dead( $profile_email );
	}
}

if ( ! function_exists( 'wi_optin_needs_email_capture' ) ) {
	/**
	 * Alias for wi_optin_needs_capture() so both template naming variants resolve.
	 *
	 * @param string|null $profile_email Optional profile email.
	 * @return bool
	 */
	function wi_optin_needs_email_capture( $profile_email = null ) {
		return wi_optin_needs_capture( $profile_email );
	}
}

if ( ! function_exists( 'wi_optin_email_capture_diagnose' ) ) {
	/**
	 * P0 #A1060 staging diagnose. WP-CLI friendly:
	 *   wp eval 'print_r( wi_optin_email_capture_diagnose() );'
	 * Documents host / email / anonymous / pending state as a QA baseline.
	 *
	 * @return array
	 */
	function wi_optin_email_capture_diagnose() {
		$host  = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$user  = wp_get_current_user();
		$email = ( $user instanceof WP_User ) ? $user->user_email : '';

		$out = array(
			'host'               => $host,
			'is_sandbox_host'    => wi_optin_is_sandbox_host( $host ),
			'capture_enabled'    => wi_optin_email_capture_enabled(),
			'profile_email'      => $email,
			'profile_email_dead' => wi_optin_profile_email_is_dead( $email ),
			'domain_check'       => function_exists( 'wi_mail_email_domain_check' ) ? wi_mail_email_domain_check( $email ) : null,
			'needs_capture'      => wi_optin_needs_capture( $email ),
		);

		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) ) {
				$out['fs_is_anonymous']      = method_exists( $fs, 'is_anonymous' ) ? (bool) $fs->is_anonymous() : null;
				$out['fs_is_pending']        = method_exists( $fs, 'is_pending_activation' ) ? (bool) $fs->is_pending_activation() : null;
				$out['fs_is_registered']     = method_exists( $fs, 'is_registered' ) ? (bool) $fs->is_registered() : null;
				$out['fs_is_trial_utilized'] = method_exists( $fs, 'is_trial_utilized' ) ? (bool) $fs->is_trial_utilized() : null;
			}
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_optin_email_capture_redirect' ) ) {
	function wi_optin_email_capture_redirect( $status ) {
		// Zurueck auf die Seite, auf der das Formular stand (Karte im Assistenten, Karte auf der
		// Liste, Overlay): der Status gehoert dorthin, wo der Host ihn liest, statt ihn in ein
		// anderes Dashboard zu werfen (Tobias 2026-11-09, Karte im Assistenten). Ohne
		// brauchbaren Referer bleibt das Dashboard das Ziel wie bisher.
		$target = wp_get_referer();
		if ( ! $target ) {
			$target = admin_url( 'admin.php?page=webinarignition-dashboard' );
		}
		$target = remove_query_arg( 'wi_optin_capture', $target );
		return add_query_arg(
			'wi_optin_capture',
			rawurlencode( $status ),
			$target
		);
	}
}

if ( ! function_exists( 'wi_optin_handle_email_capture' ) ) {
	/**
	 * P3 #A1063 admin_post handler. Nonce + manage_options, no nopriv. Mirrors the resend flow (F8):
	 * validate, deny sandbox target domains, MX check, write the typed address to user_email (WP
	 * change-confirmation suppressed — see below), then $fs->opt_in( $email, ... ). The WP user
	 * email is the one truth (Tobias 2026-09-11), so it is written whenever it differs.
	 */
	function wi_optin_handle_email_capture() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to connect this email.', 'webinar-ignition' ) );
		}

		check_admin_referer( 'wi_optin_email_capture' );

		// Accept either template field name (wi_optin_capture_email or wi_optin_email).
		$email_raw = '';
		if ( isset( $_POST['wi_optin_capture_email'] ) ) {
			$email_raw = wp_unslash( $_POST['wi_optin_capture_email'] );
		} elseif ( isset( $_POST['wi_optin_email'] ) ) {
			$email_raw = wp_unslash( $_POST['wi_optin_email'] );
		}
		$email = sanitize_email( $email_raw );

		if ( ! is_email( $email ) ) {
			wp_safe_redirect( wi_optin_email_capture_redirect( 'invalid' ) );
			exit;
		}

		// Deny temporary sandbox addresses as the capture target.
		if ( wi_optin_email_is_sandbox_domain( $email ) ) {
			wp_safe_redirect( wi_optin_email_capture_redirect( 'sandbox_domain' ) );
			exit;
		}

		// Reuse the existing disposable + MX/A/AAAA validator.
		if ( function_exists( 'wi_mail_email_domain_check' ) ) {
			$check = wi_mail_email_domain_check( $email );
			if ( is_array( $check ) && empty( $check['valid'] ) ) {
				wp_safe_redirect( wi_optin_email_capture_redirect( 'invalid' ) );
				exit;
			}
		}

		// The typed address always drives the Freemius opt-in. It is written into the WP
		// profile ONLY when the OLD address is dead or a sandbox address (Tobias 2026-09-11,
		// safe option): on a healthy real site the admin's login address must not change just
		// because the opt-in card was filled in — a typo there would lock him out, and the
		// "email changed" warning to the old inbox is suppressed on this path. Sandbox/testwp
		// hosts are exactly the case where the profile address cannot receive mail, so writing
		// it through is safe and wanted there. Never attempt a write that Core would reject
		// because the address already belongs to another user (it would fail silently and the
		// opt-in would drift to a foreign inbox).
		$user      = wp_get_current_user();
		$old_email = ( $user instanceof WP_User ) ? $user->user_email : '';
		if ( $user instanceof WP_User
			&& $email !== $old_email
			&& wi_optin_profile_email_is_dead( $old_email )
			&& ! email_exists( $email ) ) {
			add_filter( 'send_email_change_email', '__return_false' );
			wp_update_user( array(
				'ID'         => $user->ID,
				'user_email' => $email,
			) );
			remove_filter( 'send_email_change_email', '__return_false' );
		}

		// Tobias 2026-11-09: das achte Argument von opt_in() ist der Werbe-Haken
		// (is_marketing_allowed). Es bekommt den gespeicherten Stand des Hakens und nicht fest
		// true, damit ein abgewaehlter Haken beim erneuten Senden nicht wieder angeht.
		$wi_marketing_ok = function_exists( 'wi_usage_insights_newsletter_allowed' ) ? wi_usage_insights_newsletter_allowed() : true;

		$status = 'error';
		if ( function_exists( 'webinarignition_fs' ) ) {
			$fs = webinarignition_fs();
			if ( is_object( $fs ) && method_exists( $fs, 'opt_in' ) ) {
				try {
					$result = $fs->opt_in( $email, false, false, false, false, false, false, $wi_marketing_ok, array(), false );
					if ( false !== $result && ! ( is_object( $result ) && isset( $result->error ) ) ) {
						$status = 'sent';
						// Die Adresse, an die die Bestaetigung ging, merken (Tobias 2026-11-12,
						// gemessen auf TasteWP): die Karte im Zustand "Bestaetigung unterwegs"
						// druckte die Profiladresse, waehrend die Mail an die hier eingetragene
						// Adresse ging. Der Host suchte im falschen Postfach.
						update_option( 'wi_optin_confirmation_email', $email, false );
						// Tobias 2026-11-09: der Opt-in ist der Moment, in dem die Verbindung
						// entsteht. Ein negativer Token-Cache aus der Zeit davor darf den ersten
						// Zug danach nicht 5 Minuten lang blockieren.
						if ( function_exists( 'wi_ai_relay_token_invalidate' ) ) {
							wi_ai_relay_token_invalidate();
						}
						if ( function_exists( 'wi_ai_relay_notice_clear' ) ) {
							wi_ai_relay_notice_clear();
						}
					}
				} catch ( Throwable $e ) {
					$status = 'error';
				}
			}
		}

		wp_safe_redirect( wi_optin_email_capture_redirect( $status ) );
		exit;
	}
	add_action( 'admin_post_wi_optin_email_capture', 'wi_optin_handle_email_capture' );
}

if ( ! function_exists( 'wi_optin_email_capture_message' ) ) {
	/**
	 * Status message shown in the opt-in card after a capture attempt. Returns unescaped text;
	 * the caller escapes on output.
	 *
	 * @return string
	 */
	function wi_optin_email_capture_message() {
		if ( empty( $_GET['wi_optin_capture'] ) ) {
			return '';
		}
		$status = sanitize_key( wp_unslash( $_GET['wi_optin_capture'] ) );
		switch ( $status ) {
			case 'sent':
				return __( 'Thanks. Check your inbox and confirm to connect your site.', 'webinar-ignition' );
			case 'sandbox_domain':
				return __( 'That looks like a temporary sandbox address. Please use your real inbox.', 'webinar-ignition' );
			case 'invalid':
				return __( 'Please enter a valid email address you can open.', 'webinar-ignition' );
			case 'error':
				return __( 'We could not connect that email right now. Please try again.', 'webinar-ignition' );
		}
		return '';
	}
}
