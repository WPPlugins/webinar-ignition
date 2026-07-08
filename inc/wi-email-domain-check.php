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

		$has_mx   = checkdnsrr( $domain, 'MX' );
		$has_a    = checkdnsrr( $domain, 'A' );
		$has_aaaa = checkdnsrr( $domain, 'AAAA' );
		if ( ! $has_mx && ! $has_a && ! $has_aaaa ) {
			set_transient( $cache_key, array( 'valid' => false, 'reason' => 'invalid_domain' ), 5 * MINUTE_IN_SECONDS );
			return wi_mail_email_domain_check_result( 'invalid_domain' );
		}

		set_transient( $cache_key, array( 'valid' => true ), 5 * MINUTE_IN_SECONDS );
		return array( 'valid' => true );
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
