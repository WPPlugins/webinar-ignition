<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_mail_email_domain_check' ) ) {
	/**
	 * Validate email domain (disposable list + DNS MX/A/AAAA).
	 *
	 * @param string $email Email address.
	 * @return array{valid:bool,reason?:string,message?:string}
	 */
	function wi_mail_email_domain_check( $email ) {
		$email = sanitize_email( (string) $email );
		if ( ! is_email( $email ) ) {
			return wi_mail_email_domain_check_result( 'invalid_format' );
		}

		$parts  = explode( '@', $email );
		$domain = strtolower( trim( (string) end( $parts ) ) );
		if ( '' === $domain || false !== strpos( $domain, ' ' ) ) {
			return wi_mail_email_domain_check_result( 'invalid_domain' );
		}

		$blocked_domains = array(
			'example.com',
			'example.org',
			'example.net',
			'invalid',
			'test.com',
			'mailinator.com',
			'guerrillamail.com',
		);
		$localized_domains = get_option( 'wi_disposable_email_domains', array() );
		if ( is_string( $localized_domains ) ) {
			$localized_domains = array_filter( array_map( 'trim', explode( ',', $localized_domains ) ) );
		}
		if ( is_array( $localized_domains ) && ! empty( $localized_domains ) ) {
			$blocked_domains = array_merge( $blocked_domains, $localized_domains );
		}

		foreach ( $blocked_domains as $blocked_domain ) {
			$blocked_domain = strtolower( trim( (string) $blocked_domain ) );
			$blocked_domain = ltrim( $blocked_domain, '.' );
			if ( '' === $blocked_domain ) {
				continue;
			}
			if ( $domain === $blocked_domain || substr( $domain, - ( strlen( $blocked_domain ) + 1 ) ) === '.' . $blocked_domain ) {
				return wi_mail_email_domain_check_result( 'disposable_domain' );
			}
		}

		if ( ! function_exists( 'checkdnsrr' ) ) {
			return array( 'valid' => true );
		}

		$cache_key = 'wi_email_mx_' . md5( $domain );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && array_key_exists( 'valid', $cached ) ) {
			if ( ! empty( $cached['valid'] ) ) {
				return array( 'valid' => true );
			}
			return wi_mail_email_domain_check_result( $cached['reason'] ?? 'invalid_domain' );
		}

		$dns_lookup = wi_mail_email_domain_check_dns( $domain );
		if ( ! $dns_lookup['found'] ) {
			if ( $dns_lookup['timed_out'] ) {
				// The DNS server did not answer in time. That is our resolver being slow,
				// not proof the domain is fake — let the visitor through and note it happened.
				wi_mail_email_domain_check_log_dns_timeout( $domain );
				return array( 'valid' => true );
			}
			// A domain that does not resolve today may still start accepting mail
			// tomorrow, so this memory stays short — much shorter than the "it works"
			// memory below.
			set_transient( $cache_key, array( 'valid' => false, 'reason' => 'invalid_domain' ), 5 * MINUTE_IN_SECONDS );
			return wi_mail_email_domain_check_result( 'invalid_domain' );
		}

		// A domain that already accepts mail (gmail.com, the host's own domain, …) is
		// asked once and then trusted for a full day. This is what keeps a busy
		// registration window from re-checking the same handful of domains hundreds
		// of times right before a webinar goes live.
		set_transient( $cache_key, array( 'valid' => true ), DAY_IN_SECONDS );
		return array( 'valid' => true );
	}

	/**
	 * Check MX/A/AAAA with one hard wall-clock budget for the WHOLE lookup, so a
	 * non-responding DNS server can never stall the registration submit for long.
	 *
	 * checkdnsrr() itself cannot be told to stop early — once called it blocks
	 * until the resolver answers or gives up on its own (5s+ on some hosts), and
	 * neither putenv()/RES_OPTIONS nor pcntl_alarm() can shorten or interrupt
	 * that single call on every host (both are blocked or ineffective on some —
	 * measured, not assumed). A raw DNS query over our own UDP socket, timed
	 * with stream_set_timeout(), is the one method PHP itself always enforces.
	 *
	 * @param string $domain Domain to look up.
	 * @return array{found:bool,timed_out:bool}
	 */
	function wi_mail_email_domain_check_dns( $domain ) {
		$budget_seconds = 3.0; // hard wall-clock ceiling for the whole check, all record types together.

		if ( function_exists( 'stream_socket_client' ) && function_exists( 'stream_set_timeout' ) ) {
			$resolvers = wi_mail_email_domain_check_resolvers();
			if ( ! empty( $resolvers ) ) {
				// Do not trust a single resolver: if resolvers[0] does not answer within its
				// share of the budget, this must not silently pass every domain — try the
				// next configured resolver with whatever budget remains.
				$budget_start = microtime( true );
				$last_result  = array( 'found' => false, 'timed_out' => true );
				foreach ( $resolvers as $resolver ) {
					$remaining = $budget_seconds - ( microtime( true ) - $budget_start );
					if ( $remaining <= 0.1 ) {
						break;
					}
					$last_result = wi_mail_email_domain_check_dns_via_socket( $domain, $resolver, $remaining );
					if ( $last_result['found'] || ! $last_result['timed_out'] ) {
						// Either a real answer, or a real "no such record" from a resolver
						// that did respond — both are trustworthy, stop here.
						return $last_result;
					}
				}
				return $last_result;
			}
		}

		return wi_mail_email_domain_check_dns_via_checkdnsrr( $domain, $budget_seconds );
	}

	/**
	 * Ask the system's own DNS resolver directly over a UDP socket with a real,
	 * PHP-enforced timeout — the only way to guarantee the WHOLE lookup (MX, A,
	 * AAAA together) never runs longer than $budget_seconds.
	 *
	 * @param string $domain         Domain to look up.
	 * @param string $resolver       Resolver IP from /etc/resolv.conf.
	 * @param float  $budget_seconds Hard ceiling for all queries combined.
	 * @return array{found:bool,timed_out:bool}
	 */
	function wi_mail_email_domain_check_dns_via_socket( $domain, $resolver, $budget_seconds ) {
		$found        = false;
		$timed_out    = false;
		$budget_start = microtime( true );

		foreach ( array( 15, 1, 28 ) as $qtype ) { // MX, A, AAAA
			$remaining = $budget_seconds - ( microtime( true ) - $budget_start );
			if ( $remaining <= 0.1 ) {
				$timed_out = true;
				break;
			}
			$answer_count = wi_mail_email_domain_check_dns_socket_query( $domain, $qtype, $resolver, min( $remaining, 1.5 ) );
			if ( null === $answer_count ) {
				// No usable answer within the time we had — the resolver did not
				// respond properly. Stop here rather than trying the remaining
				// record types against the same broken resolver.
				$timed_out = true;
				break;
			}
			if ( $answer_count > 0 ) {
				$found = true;
				break;
			}
			// $answer_count === 0: a real, fast "no such record" — try the next type.
		}

		return array(
			'found'     => $found,
			'timed_out' => $timed_out,
		);
	}

	/**
	 * Single UDP DNS query with a hard read timeout.
	 *
	 * @param string $domain          Domain to look up.
	 * @param int    $qtype           DNS record type (1=A, 15=MX, 28=AAAA).
	 * @param string $resolver        Resolver IP.
	 * @param float  $timeout_seconds Timeout for this one query.
	 * @return int|null Answer count, or null when the query timed out / failed.
	 */
	function wi_mail_email_domain_check_dns_socket_query( $domain, $qtype, $resolver, $timeout_seconds ) {
		$built = wi_mail_email_domain_check_build_dns_query( $domain, $qtype );
		if ( false === $built ) {
			return null;
		}
		list( $id, $packet ) = $built;

		$target = ( false !== strpos( $resolver, ':' ) ) ? '[' . $resolver . ']' : $resolver;
		$errno  = 0;
		$errstr = '';
		$socket = @stream_socket_client( 'udp://' . $target . ':53', $errno, $errstr, $timeout_seconds );
		if ( ! $socket ) {
			return null;
		}
		stream_set_timeout( $socket, (int) floor( $timeout_seconds ), (int) round( ( $timeout_seconds - floor( $timeout_seconds ) ) * 1000000 ) );
		@fwrite( $socket, $packet );
		$response = @fread( $socket, 512 );
		$meta     = stream_get_meta_data( $socket );
		fclose( $socket );

		if ( ! empty( $meta['timed_out'] ) || false === $response || '' === $response ) {
			return null;
		}

		return wi_mail_email_domain_check_parse_dns_answer_count( $response, $id );
	}

	/**
	 * Build a minimal DNS query packet (RFC 1035) for one domain/type.
	 *
	 * @param string $domain Domain to query.
	 * @param int    $qtype  DNS record type.
	 * @return array{0:int,1:string}|false [query id, raw packet], or false on an unencodable domain.
	 */
	function wi_mail_email_domain_check_build_dns_query( $domain, $qtype ) {
		$id     = random_int( 0, 0xFFFF );
		$header = pack( 'nnnnnn', $id, 0x0100, 1, 0, 0, 0 );

		$qname = '';
		foreach ( explode( '.', $domain ) as $label ) {
			$len = strlen( $label );
			if ( $len < 1 || $len > 63 ) {
				return false;
			}
			$qname .= chr( $len ) . $label;
		}
		$qname .= "\0";

		return array( $id, $header . $qname . pack( 'nn', $qtype, 1 ) );
	}

	/**
	 * Read the answer count out of a raw DNS response, matching it to the query id.
	 *
	 * @param string $response    Raw UDP response.
	 * @param int    $expected_id Query id sent out.
	 * @return int|null Answer count, or null when the response is not usable.
	 */
	function wi_mail_email_domain_check_parse_dns_answer_count( $response, $expected_id ) {
		if ( strlen( $response ) < 12 ) {
			return null;
		}
		$header = unpack( 'nid/nflags/nqd/nan/nns/nar', substr( $response, 0, 12 ) );
		if ( ! is_array( $header ) || (int) $header['id'] !== (int) $expected_id ) {
			return null;
		}
		$rcode = $header['flags'] & 0x000F;
		if ( 0 !== $rcode ) {
			return 0; // NXDOMAIN / SERVFAIL / etc. — a real "no such record", not a timeout.
		}
		return (int) $header['an'];
	}

	/**
	 * Read nameserver IPs from /etc/resolv.conf — the same resolver checkdnsrr()
	 * would have asked, just with a timeout PHP actually enforces.
	 *
	 * @return string[] Resolver IPs, primary first.
	 */
	function wi_mail_email_domain_check_resolvers() {
		$resolvers = array();
		if ( is_readable( '/etc/resolv.conf' ) ) {
			$lines = @file( '/etc/resolv.conf', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );
			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					if ( preg_match( '/^\s*nameserver\s+([0-9a-fA-F:.]+)/', $line, $m ) ) {
						// Link-local IPv6 (fe80::…) needs a zone id we do not have here — skip it.
						if ( 0 === stripos( $m[1], 'fe80:' ) ) {
							continue;
						}
						$resolvers[] = $m[1];
					}
				}
			}
		}
		return $resolvers;
	}

	/**
	 * Fallback for hosts where a raw UDP socket to the resolver is not possible:
	 * the previous best-effort — checkdnsrr() with a between-query budget check.
	 * A single un-preemptible query can still exceed the budget here; that is
	 * the best this method can do without socket access.
	 *
	 * @param string $domain         Domain to look up.
	 * @param float  $budget_seconds Hard ceiling checked between queries.
	 * @return array{found:bool,timed_out:bool}
	 */
	function wi_mail_email_domain_check_dns_via_checkdnsrr( $domain, $budget_seconds ) {
		if ( ! function_exists( 'checkdnsrr' ) ) {
			return array(
				'found'     => true, // no way to check — do not block registration on it.
				'timed_out' => false,
			);
		}

		$timeout_seconds  = 1;
		$can_tune_resolver = function_exists( 'putenv' ) && function_exists( 'getenv' );
		if ( $can_tune_resolver ) {
			$previous_res_options = getenv( 'RES_OPTIONS' );
			putenv( 'RES_OPTIONS=timeout:' . $timeout_seconds . ' attempts:1' );
		}

		$found            = false;
		$timed_out        = false;
		$budget_start     = microtime( true );
		$slow_query_floor = $can_tune_resolver ? ( $timeout_seconds - 0.15 ) : 2.0;

		foreach ( array( 'MX', 'A', 'AAAA' ) as $record_type ) {
			if ( ( microtime( true ) - $budget_start ) >= $budget_seconds ) {
				$timed_out = true;
				break;
			}
			$started    = microtime( true );
			$has_record = checkdnsrr( $domain, $record_type );
			$elapsed    = microtime( true ) - $started;

			if ( $has_record ) {
				$found = true;
				break;
			}
			if ( $elapsed >= $slow_query_floor ) {
				$timed_out = true;
				break; // this resolver is not answering in time — do not try the rest.
			}
		}

		if ( $can_tune_resolver ) {
			if ( false === $previous_res_options ) {
				putenv( 'RES_OPTIONS' );
			} else {
				putenv( 'RES_OPTIONS=' . $previous_res_options );
			}
		}

		return array(
			'found'     => $found,
			'timed_out' => $timed_out,
		);
	}

	/**
	 * Keep a small rolling record of DNS timeouts so it is visible how often this happens.
	 *
	 * @param string $domain Domain that timed out.
	 */
	function wi_mail_email_domain_check_log_dns_timeout( $domain ) {
		$log = get_option( 'wi_email_domain_dns_timeout_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$log[] = array(
			'domain' => $domain,
			'time'   => time(),
		);
		if ( count( $log ) > 30 ) {
			$log = array_slice( $log, -30 );
		}
		update_option( 'wi_email_domain_dns_timeout_log', $log, false );
	}

	function wi_mail_email_domain_check_result( $reason ) {
		if ( 'invalid_format' === $reason ) {
			return array(
				'valid'   => false,
				'reason'  => 'invalid_format',
				'message' => esc_html__( 'Please enter a valid email address', 'webinar-ignition' ),
			);
		}
		if ( 'disposable_domain' === $reason ) {
			return array(
				'valid'   => false,
				'reason'  => 'disposable_domain',
				'message' => esc_html__( 'Please use a real email address. Temporary email services are not allowed.', 'webinar-ignition' ),
			);
		}
		return array(
			'valid'   => false,
			'reason'  => 'invalid_domain',
			'message' => esc_html__( 'Please use a real email address for your webinar access.', 'webinar-ignition' ),
		);
	}
}
