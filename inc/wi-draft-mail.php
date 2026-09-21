<?php
/**
 * Draft mail pause (#A1041 P81).
 *
 * While a campaign is in Draft, participant mail is delivered only to the site
 * admin_email allowlist and to addresses that belong to an administrator account of
 * this site (#A2157); every other recipient is paused (not terminal) until the
 * campaign is Published. Both gate sources are read from the recipient address, never
 * from the current session, so a reminder sent hours later by cron reaches the same
 * tester as the confirmation did.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_campaign_is_draft' ) ) {
	/**
	 * Whether a campaign is unpublished (Draft).
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return bool
	 */
	function wi_campaign_is_draft( $webinar_data ) {
		return is_object( $webinar_data )
			&& isset( $webinar_data->webinar_status )
			&& 'draft' === (string) $webinar_data->webinar_status;
	}
}

if ( ! function_exists( 'wi_draft_mail_allowlist_emails' ) ) {
	/**
	 * Normalized recipient allowlist used while a campaign is in Draft.
	 *
	 * @param int $webinar_id Campaign ID (context for the filter).
	 * @return string[] Lowercased, de-duplicated valid emails.
	 */
	function wi_draft_mail_allowlist_emails( $webinar_id = 0 ) {
		$emails = array();
		$admin  = get_option( 'admin_email' );
		if ( is_string( $admin ) && is_email( $admin ) ) {
			$emails[] = strtolower( trim( $admin ) );
		}
		$emails = (array) apply_filters( 'wi_draft_mail_allowlist_emails', $emails, (int) $webinar_id );

		$out = array();
		foreach ( $emails as $email ) {
			$email = strtolower( trim( (string) $email ) );
			if ( '' !== $email && is_email( $email ) ) {
				$out[] = $email;
			}
		}
		return array_values( array_unique( $out ) );
	}
}

if ( ! function_exists( 'wi_draft_mail_recipient_is_site_admin' ) ) {
	/**
	 * Whether an address belongs to an administrator account of this site (#A2157).
	 *
	 * The host who tests his own draft registers with his own address. Before this,
	 * only the single admin_email got through, so a second administrator testing his
	 * own webinar received nothing and was told to register as somebody else.
	 *
	 * Resolved from the address, not from the current session: the confirmation runs
	 * in the tester's request, the reminders run hours later in cron with no user at
	 * all, and both must reach the same person.
	 *
	 * @param string $email Recipient email.
	 * @return bool
	 */
	function wi_draft_mail_recipient_is_site_admin( $email ) {
		$email = trim( (string) $email );
		if ( '' === $email || ! is_email( $email ) ) {
			return false;
		}
		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			return false;
		}
		$cap = (string) apply_filters( 'wi_draft_mail_tester_capability', 'manage_options' );
		return user_can( $user, $cap );
	}
}

if ( ! function_exists( 'wi_campaign_mail_is_paused_for_recipient' ) ) {
	/**
	 * Whether a participant mail must be paused for this recipient.
	 *
	 * True when the campaign is Draft and the recipient is neither on the admin_email
	 * allowlist nor an administrator of this site. Case-insensitive.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @param string      $to_email     Recipient email.
	 * @return bool
	 */
	function wi_campaign_mail_is_paused_for_recipient( $webinar_data, $to_email ) {
		if ( ! wi_campaign_is_draft( $webinar_data ) ) {
			return false;
		}
		$to = strtolower( trim( (string) $to_email ) );
		if ( '' === $to ) {
			return true;
		}
		// An administrator of this site passes even when admin_email is unset or invalid:
		// that is exactly the broken state the host needs to be able to test his way out of.
		if ( wi_draft_mail_recipient_is_site_admin( $to ) ) {
			return false;
		}
		$webinar_id = ( is_object( $webinar_data ) && isset( $webinar_data->id ) ) ? (int) $webinar_data->id : 0;
		$allowlist  = wi_draft_mail_allowlist_emails( $webinar_id );
		if ( empty( $allowlist ) ) {
			return true; // admin_email invalid: deliver nothing else while in Draft.
		}
		return ! in_array( $to, $allowlist, true );
	}
}

if ( ! function_exists( 'wi_campaign_mail_is_paused_for_lead' ) ) {
	/**
	 * Pause check by lead ID. Resolves the campaign + lead email, then defers to
	 * wi_campaign_mail_is_paused_for_recipient(). Returns false when data is missing
	 * or the campaign is not Draft.
	 *
	 * @param int  $webinar_id Campaign ID.
	 * @param int  $lead_id    Lead ID.
	 * @param bool $is_auto    Read the evergreen lead table when true.
	 * @return bool
	 */
	function wi_campaign_mail_is_paused_for_lead( $webinar_id, $lead_id, $is_auto = false ) {
		$webinar_id = (int) $webinar_id;
		$lead_id    = (int) $lead_id;
		if ( $webinar_id < 1 || $lead_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( ! wi_campaign_is_draft( $webinar_data ) ) {
			return false;
		}
		$lead  = function_exists( 'webinarignition_get_lead_info' ) ? webinarignition_get_lead_info( $lead_id, $webinar_data, (bool) $is_auto ) : null;
		$email = ( is_object( $lead ) && isset( $lead->email ) ) ? (string) $lead->email : '';
		return wi_campaign_mail_is_paused_for_recipient( $webinar_data, $email );
	}
}

if ( ! function_exists( 'wi_draft_mail_filter_recipients_string' ) ) {
	/**
	 * Reduce a comma-separated recipient list to the Draft allowlist.
	 *
	 * Returns the input unchanged when the campaign is not Draft; when Draft returns
	 * only allowlisted recipients (possibly an empty string).
	 *
	 * @param object|null $webinar_data      Campaign row.
	 * @param string      $recipients_string Comma-separated emails.
	 * @return string
	 */
	function wi_draft_mail_filter_recipients_string( $webinar_data, $recipients_string ) {
		if ( ! wi_campaign_is_draft( $webinar_data ) ) {
			return (string) $recipients_string;
		}
		$parts = preg_split( '/\s*,\s*/', trim( (string) $recipients_string ) );
		$kept  = array();
		if ( is_array( $parts ) ) {
			foreach ( $parts as $part ) {
				$part = trim( (string) $part );
				if ( '' === $part ) {
					continue;
				}
				if ( ! wi_campaign_mail_is_paused_for_recipient( $webinar_data, $part ) ) {
					$kept[] = $part;
				}
			}
		}
		return implode( ', ', $kept );
	}
}
