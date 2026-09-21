<?php
/**
 * Freemius checkout deep-links: resolve plan slug + billing cycle to live plan_id/pricing_id.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return Freemius|null
 */
function wi_freemius_get_fs_instance() {
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return null;
	}
	$fs = webinarignition_fs();
	return is_object( $fs ) ? $fs : null;
}

/**
 * Whether trial=true belongs on pricing/checkout URLs for the current install.
 *
 * @return bool
 */
function wi_freemius_pricing_url_should_include_trial() {
	$fs = wi_freemius_get_fs_instance();
	if ( ! is_object( $fs ) ) {
		return false;
	}
	if ( method_exists( $fs, 'is_paying' ) && $fs->is_paying() ) {
		return false;
	}
	if ( method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
		return false;
	}
	if ( method_exists( $fs, 'is_trial_utilized' ) && $fs->is_trial_utilized() ) {
		return false;
	}
	if ( method_exists( $fs, 'has_trial_plan' ) && ! $fs->has_trial_plan() ) {
		return false;
	}
	if ( method_exists( $fs, 'apply_filters' ) && ! $fs->apply_filters( 'show_trial', true ) ) {
		return false;
	}
	return true;
}

/**
 * Generic upgrade/pricing admin URL (trial only when eligible).
 *
 * @param array $args plan_slug, billing_cycle, currency, trial (null=auto), checkout.
 * @return string
 */
function wi_get_upgrade_link( $args = array() ) {
	$defaults = array(
		'plan_slug'     => '',
		'billing_cycle' => 'annual',
		'currency'      => 'auto',
		'trial'         => null,
		'checkout'      => false,
	);
	$args = wp_parse_args( $args, $defaults );

	if ( ! empty( $args['plan_slug'] ) ) {
		$include_trial = null === $args['trial'] ? wi_freemius_pricing_url_should_include_trial() : ! empty( $args['trial'] );
		return wi_freemius_checkout_url_for_plan_slug(
			$args['plan_slug'],
			array(
				'checkout'      => ! empty( $args['checkout'] ),
				'trial'         => $include_trial,
				'billing_cycle' => $args['billing_cycle'],
				'currency'      => $args['currency'],
			)
		);
	}

	$params = array(
		'page'     => 'webinarignition-dashboard-pricing',
		'currency' => $args['currency'],
	);
	$include_trial = null === $args['trial'] ? wi_freemius_pricing_url_should_include_trial() : ! empty( $args['trial'] );
	if ( $include_trial ) {
		$params['trial'] = 'true';
	}
	return admin_url( add_query_arg( $params, 'admin.php' ) );
}

/**
 * @return FS_Plugin_Plan[]
 */
function wi_freemius_get_synced_plans() {
	$fs = wi_freemius_get_fs_instance();
	if ( ! is_object( $fs ) || ! method_exists( $fs, '_sync_plans' ) ) {
		return array();
	}
	$plans = $fs->_sync_plans();
	return is_array( $plans ) ? $plans : array();
}

/**
 * Enriched plans from Freemius pricing.json (includes pricing rows; cached 10 min).
 *
 * @return FS_Plugin_Plan[]
 */
function wi_freemius_get_enriched_plans() {
	$cached = get_transient( 'wi_freemius_enriched_plans' );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$fs = wi_freemius_get_fs_instance();
	if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_api_plugin_scope' ) ) {
		return array();
	}

	$api    = $fs->get_api_plugin_scope();
	$result = $api->get( 'pricing.json?is_enriched=true', true );
	if ( ! is_object( $result ) || empty( $result->plans ) || ! is_array( $result->plans ) ) {
		return array();
	}

	$plans = array();
	foreach ( $result->plans as $plan_data ) {
		if ( class_exists( 'FS_Plugin_Plan' ) ) {
			$plans[] = new FS_Plugin_Plan( $plan_data );
		} else {
			$plans[] = $plan_data;
		}
	}

	set_transient( 'wi_freemius_enriched_plans', $plans, 10 * MINUTE_IN_SECONDS );

	return $plans;
}

/**
 * Prefer enriched pricing.json plans; fall back to synced account plans.
 *
 * @return FS_Plugin_Plan[]
 */
function wi_freemius_get_checkout_plans() {
	$enriched = wi_freemius_get_enriched_plans();
	if ( ! empty( $enriched ) ) {
		return $enriched;
	}
	return wi_freemius_get_synced_plans();
}

/**
 * @param string $slug Plan name slug (e.g. ultimate_powerup_tier3a).
 * @return FS_Plugin_Plan|false
 */
function wi_freemius_get_plan_by_slug( $slug ) {
	$slug = strtolower( sanitize_text_field( (string) $slug ) );
	if ( '' === $slug ) {
		return false;
	}
	foreach ( wi_freemius_get_checkout_plans() as $plan ) {
		if ( ! is_object( $plan ) ) {
			continue;
		}
		$name = isset( $plan->name ) ? strtolower( (string) $plan->name ) : '';
		if ( $slug === $name ) {
			return $plan;
		}
	}
	return false;
}

/**
 * @param int|string $plan_id Freemius plan ID.
 * @return FS_Plugin_Plan|false
 */
function wi_freemius_get_plan_by_id( $plan_id ) {
	$plan_id = absint( $plan_id );
	if ( ! $plan_id ) {
		return false;
	}
	foreach ( wi_freemius_get_checkout_plans() as $plan ) {
		if ( is_object( $plan ) && isset( $plan->id ) && (int) $plan->id === $plan_id ) {
			return $plan;
		}
	}
	$fs = wi_freemius_get_fs_instance();
	if ( ! is_object( $fs ) || ! method_exists( $fs, '_get_plan_by_id' ) ) {
		return false;
	}
	$plan = $fs->_get_plan_by_id( $plan_id );
	return is_object( $plan ) ? $plan : false;
}

/**
 * @param FS_Plugin_Plan $plan Plan entity.
 * @return string[]
 */
function wi_freemius_plan_pricing_ids( $plan ) {
	if ( ! is_object( $plan ) || empty( $plan->pricing ) || ! is_array( $plan->pricing ) ) {
		return array();
	}
	$ids = array();
	foreach ( $plan->pricing as $pricing ) {
		if ( is_object( $pricing ) && ! empty( $pricing->id ) ) {
			$ids[] = (string) absint( $pricing->id );
		}
	}
	return $ids;
}

/**
 * @param FS_Plugin_Plan $plan Plan entity.
 * @param int|string     $pricing_id Pricing row ID.
 * @return bool
 */
function wi_freemius_is_valid_pricing_id_for_plan( $plan, $pricing_id ) {
	$pricing_id = (string) absint( $pricing_id );
	if ( '' === $pricing_id || '0' === $pricing_id ) {
		return false;
	}
	return in_array( $pricing_id, wi_freemius_plan_pricing_ids( $plan ), true );
}

/**
 * @param FS_Plugin_Plan $plan Plan entity.
 * @param string         $billing_cycle monthly|annual|lifetime.
 * @param int            $licenses License count (default 1 site).
 * @return string|null
 */
function wi_freemius_resolve_pricing_id( $plan, $billing_cycle = 'annual', $licenses = 1, $currency = 'auto' ) {
	if ( ! is_object( $plan ) || empty( $plan->pricing ) || ! is_array( $plan->pricing ) ) {
		return null;
	}
	if ( function_exists( 'wi_freemius_sanitize_checkout_billing_cycle' ) ) {
		$billing_cycle = wi_freemius_sanitize_checkout_billing_cycle( $billing_cycle );
	}
	if ( null === $billing_cycle || '' === $billing_cycle ) {
		$billing_cycle = 'annual';
	}
	if ( function_exists( 'wi_freemius_sanitize_checkout_currency' ) ) {
		$currency = wi_freemius_sanitize_checkout_currency( $currency );
	}
	$licenses = max( 1, absint( $licenses ) );
	$fallback = null;

	foreach ( $plan->pricing as $pricing ) {
		if ( ! is_object( $pricing ) || empty( $pricing->id ) ) {
			continue;
		}
		if ( ! empty( $pricing->is_hidden ) ) {
			continue;
		}
		if ( isset( $pricing->licenses ) && (int) $pricing->licenses !== $licenses ) {
			continue;
		}
		if ( null !== $currency && 'auto' !== $currency && isset( $pricing->currency ) && strtolower( (string) $pricing->currency ) !== $currency ) {
			continue;
		}
		if ( null === $fallback ) {
			$fallback = (string) absint( $pricing->id );
		}
		$matches_cycle = false;
		if ( 'annual' === $billing_cycle && ( ( method_exists( $pricing, 'has_annual' ) && $pricing->has_annual() ) || ( isset( $pricing->annual_price ) && is_numeric( $pricing->annual_price ) && $pricing->annual_price > 0 ) ) ) {
			$matches_cycle = true;
		} elseif ( 'monthly' === $billing_cycle && ( ( method_exists( $pricing, 'has_monthly' ) && $pricing->has_monthly() ) || ( isset( $pricing->monthly_price ) && is_numeric( $pricing->monthly_price ) && $pricing->monthly_price > 0 ) ) ) {
			$matches_cycle = true;
		} elseif ( 'lifetime' === $billing_cycle && ( ( method_exists( $pricing, 'has_lifetime' ) && $pricing->has_lifetime() ) || ( isset( $pricing->lifetime_price ) && is_numeric( $pricing->lifetime_price ) && $pricing->lifetime_price > 0 ) ) ) {
			$matches_cycle = true;
		}
		if ( $matches_cycle ) {
			return (string) absint( $pricing->id );
		}
	}

	if ( null !== $fallback ) {
		return $fallback;
	}

	foreach ( $plan->pricing as $pricing ) {
		if ( is_object( $pricing ) && ! empty( $pricing->id ) ) {
			return (string) absint( $pricing->id );
		}
	}

	return null;
}

/**
 * Build a Freemius checkout URL for a plan slug (Plus = ultimate_powerup_tier3a).
 *
 * @param string $plan_slug Freemius plan name.
 * @param array  $args billing_cycle, trial, currency, checkout, licenses.
 * @return string
 */
function wi_freemius_checkout_url_for_plan_slug( $plan_slug, $args = array() ) {
	$defaults = array(
		'billing_cycle' => 'annual',
		'trial'         => false,
		'currency'      => 'auto',
		'checkout'      => true,
		'licenses'      => 1,
	);
	$args     = wp_parse_args( $args, $defaults );

	$fs = wi_freemius_get_fs_instance();
	if ( ! is_object( $fs ) ) {
		return admin_url( 'admin.php?page=webinarignition-dashboard-pricing' );
	}

	$billing_cycle = function_exists( 'wi_freemius_sanitize_checkout_billing_cycle' )
		? wi_freemius_sanitize_checkout_billing_cycle( $args['billing_cycle'] )
		: 'annual';
	if ( null === $billing_cycle || '' === $billing_cycle ) {
		$billing_cycle = 'annual';
	}

	$is_trial = ! empty( $args['trial'] ) && wi_freemius_pricing_url_should_include_trial();
	$plan     = wi_freemius_get_plan_by_slug( $plan_slug );

	if ( ! is_object( $plan ) || empty( $plan->id ) ) {
		if ( ! empty( $args['checkout'] ) && method_exists( $fs, 'checkout_url' ) ) {
			return $fs->checkout_url( $billing_cycle, $is_trial );
		}
		if ( method_exists( $fs, 'pricing_url' ) ) {
			return $fs->pricing_url( $billing_cycle, $is_trial );
		}
		return admin_url( 'admin.php?page=webinarignition-dashboard-pricing' );
	}

	$extra = array(
		'plan_id' => (string) absint( $plan->id ),
	);

	$currency_arg = ! empty( $args['currency'] ) ? $args['currency'] : 'auto';
	$pricing_id   = wi_freemius_resolve_pricing_id( $plan, $billing_cycle, $args['licenses'], $currency_arg );
	if ( null !== $pricing_id && ! empty( $args['checkout'] ) ) {
		$extra['pricing_id'] = $pricing_id;
	}

	if ( ! empty( $args['currency'] ) && function_exists( 'wi_freemius_sanitize_checkout_currency' ) ) {
		$currency = wi_freemius_sanitize_checkout_currency( $args['currency'] );
		if ( null !== $currency ) {
			$extra['currency'] = $currency;
		}
	}

	if ( ! empty( $args['checkout'] ) && method_exists( $fs, 'checkout_url' ) ) {
		return $fs->checkout_url( $billing_cycle, $is_trial, $extra );
	}

	if ( method_exists( $fs, 'pricing_url' ) ) {
		return add_query_arg( $extra, $fs->pricing_url( $billing_cycle, $is_trial ) );
	}

	return add_query_arg(
		array_filter(
			array_merge(
				array(
					'page'          => 'webinarignition-dashboard-pricing',
					'checkout'      => ! empty( $args['checkout'] ) ? 'true' : null,
					'billing_cycle' => $billing_cycle,
					'trial'         => $is_trial ? 'true' : null,
				),
				$extra
			)
		),
		admin_url( 'admin.php' )
	);
}
