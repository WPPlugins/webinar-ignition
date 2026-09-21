<?php
/**
 * Product-owner detection for Node Agent-Learn (#A1238, narrowed #A1240, marked not excluded #A1242).
 *
 * Participant funnel (TN) keeps admin/self-test in the orange bucket via wi_funnel_admin-test.php.
 *
 * Decision Tobias 2026-07-28 (0j): the product owner is no longer excluded from Agent-Learn —
 * he is the only one actually using the Agent right now, so excluding him meant nothing was
 * recorded at all. Instead he is marked so learn events can be told apart from real customers;
 * see wi_tracking_agent_learn_actor().
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email substrings that identify Tobias (filterable).
 *
 * @return string[]
 */
function wi_tracking_product_owner_email_needles() {
	$needles = array(
		'tobiasbconrad',
		'tobias.conrad',
		'tobias_conrad',
		'license@saleswonder.biz',
		'@webinarignition.com',
		'@saleswonder.biz',
	);

	/**
	 * @param string[] $needles Substrings matched case-insensitively inside the email.
	 */
	return (array) apply_filters( 'wi_tracking_product_owner_email_needles', $needles );
}

/**
 * Explicit WP user IDs to exclude from Agent-Learn (filterable).
 *
 * @return int[]
 */
function wi_tracking_product_owner_user_ids() {
	$ids = array();

	/**
	 * @param int[] $ids User IDs whose Agent prompts must not be sent to Node learn.
	 */
	return array_values( array_filter( array_map( 'absint', (array) apply_filters( 'wi_tracking_product_owner_user_ids', $ids ) ) ) );
}

/**
 * Substring match against the owner needles. Used for email and user_login alike.
 *
 * @param string $value Lowercased haystack.
 * @return bool
 */
function wi_tracking_string_has_owner_needle( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( '' === $value ) {
		return false;
	}
	foreach ( wi_tracking_product_owner_email_needles() as $needle ) {
		$needle = strtolower( trim( (string) $needle ) );
		if ( '' !== $needle && false !== strpos( $value, $needle ) ) {
			return true;
		}
	}

	return false;
}

/**
 * @param string $email Email address.
 * @return bool
 */
function wi_tracking_email_is_product_owner( $email ) {
	$email = strtolower( trim( (string) $email ) );
	if ( '' === $email || ! is_email( $email ) ) {
		return false;
	}
	if ( wi_tracking_string_has_owner_needle( $email ) ) {
		return true;
	}

	/**
	 * @param bool   $match Default false.
	 * @param string $email Email address.
	 */
	return (bool) apply_filters( 'wi_tracking_email_is_product_owner', false, $email );
}

/**
 * @param int $user_id User ID (0 = current).
 * @return bool
 */
function wi_tracking_wp_user_is_product_owner( $user_id = 0 ) {
	$user_id = $user_id > 0 ? absint( $user_id ) : get_current_user_id();
	if ( $user_id < 1 ) {
		return false;
	}
	if ( in_array( $user_id, wi_tracking_product_owner_user_ids(), true ) ) {
		return true;
	}
	$user = get_userdata( $user_id );
	if ( ! $user instanceof WP_User ) {
		return false;
	}
	// Match the login against the same needles as the email. A bare "tobias" prefix used to be
	// enough here — that also caught every customer whose WP login starts with the (common German)
	// first name, and their real Agent usage was then counted as owner in wi_tracking_agent_learn_actor().
	$login = strtolower( (string) $user->user_login );
	if ( wi_tracking_string_has_owner_needle( $login ) ) {
		return true;
	}
	if ( wi_tracking_email_is_product_owner( (string) $user->user_email ) ) {
		return true;
	}

	/**
	 * @param bool    $match   Default false.
	 * @param int     $user_id User ID.
	 * @param WP_User $user    User object.
	 */
	return (bool) apply_filters( 'wi_tracking_wp_user_is_product_owner', false, $user_id, $user );
}

/**
 * Skip Node Agent learn posts entirely. TN funnel unchanged.
 *
 * Decision Tobias 2026-07-28 (0j): the blanket product-owner exclusion is removed on purpose —
 * he is now marked as 'owner' via wi_tracking_agent_learn_actor() instead of being dropped, so
 * this only remains a hard kill switch via the filter. Do not re-add a product-owner check here;
 * that would silently stop recording his own Agent usage again.
 *
 * @return bool
 */
function wi_tracking_skip_agent_learn() {
	/**
	 * @param bool $skip Default false.
	 */
	return (bool) apply_filters( 'wi_tracking_skip_agent_learn', false );
}

/**
 * Classify the current Agent-Learn sender so events can be told apart without dropping them.
 *
 * @return string 'owner' for the product owner (Tobias), 'customer' otherwise.
 */
function wi_tracking_agent_learn_actor() {
	$actor = wi_tracking_wp_user_is_product_owner() ? 'owner' : 'customer';

	/**
	 * @param string $actor 'owner' or 'customer'.
	 */
	$actor = (string) apply_filters( 'wi_tracking_agent_learn_actor', $actor );

	return 'owner' === $actor ? 'owner' : 'customer';
}
