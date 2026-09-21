<?php
/**
 * What each plan may do — one table, one question.
 *
 * Before this file, 72 places across 22 files spelled out plan slugs by hand
 * ( 'ultimate_powerup_tier3a' === $name ), each keeping its own idea of who counts as a
 * paying customer. That is how a limit ends up in two places with two different answers.
 *
 * The word "pro" was the worst of it. It meant three different things:
 *
 *   is_pro_slug()             the plugin folder is webinarignition-premium — not a plan at all
 *   is_pro()                  somebody is paying                           — Essential included
 *   only_pro_users_can_use()  a plan ABOVE Essential                       — Essential excluded
 *
 * Two functions with "pro" in the name, opposite answers for exactly one plan. When
 * Essential arrived, nobody straightened the meaning out — a $context switch was bolted on
 * to let Essential back in case by case. Measured on 23.08.2026, both of those contexts
 * ('lead', 'cta-alignment') return exactly what is_pro() returns, for all five plans.
 *
 * So: three honest names, and everything else answered from the table below.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Auf einer Seite koennen Free und Premium gleichzeitig aktiv sein — beide bringen diese
// Datei mit. Ein vorgezogenes `if ( function_exists( … ) ) return;` sähe nach Schutz aus,
// waere aber keiner: PHP bindet die Funktionsnamen dieser Datei schon beim Kompilieren, die
// Bedingung ist also bereits beim allerersten Laden wahr. Die Datei stiege sofort aus — bei
// reinen Funktionen bleibt das unbemerkt, doch sobald jemand hier eine Konstante oder ein
// add_action() ergaenzt, bliebe das fuer immer ungetan. Genau so brach inc/wi-plan-upgrade.php
// die Live-Konsole. Darum steht der ganze Rumpf in einem Block: darin sind die Deklarationen
// bedingt und entstehen erst zur Laufzeit, ein zweiter Include ist damit wirklich harmlos.
// Konstanten hier bitte per define() — `const` ist in einem Block nicht erlaubt.
if ( ! function_exists( 'wi_plan_matrix' ) ) :

/**
 * The table. One row per plan, one column per question.
 *
 * Read it top to bottom to see what a plan costs someone, left to right to see who has a
 * feature. Every number in here has a source in the product, noted next to it — a number
 * without a source is how 45 minutes once turned into 5.
 *
 * A note on 'grid': these are TODAY's values, written down as measured, not as sold. The
 * pricing page puts the webinar grid in Plus — but the old condition excluded exactly one
 * plan by name ('ultimate_powerup'), so Essential and the legacy Unlimited 2 Sites have it
 * and Unlimited does not. That is almost certainly not what anyone intended, and it is a
 * question about what a plan costs, not about code. Written down here so it is visible
 * instead of hidden in a boolean nobody could read.
 *
 * hms_available vs hms_seconds is deliberately two columns: 0 seconds means "no cap" for a
 * plan that HAS the 100ms room, and would mean "no room" for one that does not. One column
 * could not tell those apart, and the old code could not either.
 *
 * @return array<string,array<string,mixed>>
 */
function wi_plan_matrix() {
	static $matrix = null;
	if ( null !== $matrix ) {
		return $matrix;
	}

	$matrix = array(
		'free' => array(
			'label'            => 'Free',
			'rank'               => 0,
			'paid'             => false,
			'above_essential'  => false,
			'export_leads'     => false,
			'webhooks'         => false,
			'multi_cta'        => false,
			'grid'               => false,
			'webinar_quota'    => false,
			'registrations'    => 50,      // legacy free allowance, wi_backbone
			'room_seconds'     => 0,       // no room clock — the free version has no limit
			'hms_available'    => false,
			'hms_seconds'      => 0,
			'tokens'           => 50000,
			'ai_tier'          => 0,
		),
		'ultimate_powerup_tier1a' => array(
			'label'            => 'Essential',
			'rank'               => 1,
			'paid'             => true,
			'above_essential'  => false,
			'export_leads'     => false,  // decided 23.08.2026: Essential does not export. Full stop.
			'webhooks'         => false,
			'multi_cta'        => false,
			'grid'               => true,
			'webinar_quota'    => false,
			'registrations'    => 250,     // Freemius feature 8857
			'room_seconds'     => 2700,    // Freemius feature 15388 — 45 minutes per broadcast
			'hms_available'    => true,
			'hms_seconds'      => 300,     // 5 minutes: enough to try it, not to broadcast with
			'tokens'           => 50000,
			'ai_tier'          => 1,
		),
		'ultimate_powerup' => array(
			'label'            => 'Unlimited',
			'rank'               => 2,
			'paid'             => true,
			'above_essential'  => true,
			'export_leads'     => true,
			'webhooks'         => true,
			'multi_cta'        => true,
			'grid'               => false,
			'webinar_quota'    => true,
			'registrations'    => 0,       // 0 = no limit
			'room_seconds'     => 0,
			'hms_available'    => true,
			'hms_seconds'      => 2400,    // 40 minutes per attendee per day
			'tokens'           => 200000,
			'ai_tier'          => 2,
		),
		'ultimate_powerup_tier2a' => array(
			'label'            => 'Unlimited 2 Sites (legacy)',
			'rank'               => 2,
			'paid'             => true,
			'above_essential'  => true,
			'export_leads'     => true,
			'webhooks'         => true,
			'multi_cta'        => true,
			'grid'               => true,
			'webinar_quota'    => true,
			'registrations'    => 0,
			'room_seconds'     => 0,
			'hms_available'    => true,
			'hms_seconds'      => 2400,
			'tokens'           => 200000,
			'ai_tier'          => 2,
		),
		'ultimate_powerup_tier3a' => array(
			'label'            => 'Plus',
			'rank'               => 3,
			'paid'             => true,
			'above_essential'  => true,
			'export_leads'     => true,
			'webhooks'         => true,
			'multi_cta'        => true,
			'grid'               => true,
			'webinar_quota'    => true,
			'registrations'    => 0,
			'room_seconds'     => 0,
			'hms_available'    => true,
			'hms_seconds'      => 0,       // no cap
			'tokens'           => 500000,
			'ai_tier'          => 3,
		),
		'ultimate_powerup_tier4a' => array(
			'label'            => 'Plus VIP',
			'rank'               => 4,
			'paid'             => true,
			'above_essential'  => true,
			'export_leads'     => true,
			'webhooks'         => true,
			'multi_cta'        => true,
			'grid'               => true,
			'webinar_quota'    => true,
			'registrations'    => 0,
			'room_seconds'     => 0,
			'hms_available'    => true,
			'hms_seconds'      => 0,
			'tokens'           => 1000000,
			'ai_tier'          => 3,
		),
		'onetimepro' => array(
			'label'            => 'One-time Pro (legacy)',
			'rank'               => 0,
			'paid'             => true,
			'above_essential'  => false,
			'export_leads'     => false,
			'webhooks'         => false,
			'multi_cta'        => false,
			'grid'               => false,
			'webinar_quota'    => false,
			'registrations'    => 200,
			'room_seconds'     => 0,
			'hms_available'    => false,   // 100ms was never part of this one
			'hms_seconds'      => 0,
			'tokens'           => 50000,
			'ai_tier'          => 0,
		),
	);

	/**
	 * Old keys people still type. They point at a row, they are not rows themselves —
	 * otherwise the same plan would sit in the table twice and drift apart.
	 */
	$matrix['unlimited'] = $matrix['ultimate_powerup'];
	$matrix['plus']      = $matrix['ultimate_powerup_tier3a'];
	$matrix['tier3a']    = $matrix['ultimate_powerup_tier3a'];
	$matrix['vip']       = $matrix['ultimate_powerup_tier4a'];
	$matrix['tier4a']    = $matrix['ultimate_powerup_tier4a'];
	$matrix['essential'] = $matrix['ultimate_powerup_tier1a'];

	return $matrix;
}

/**
 * Which plan should we offer someone who wants a feature they do not have?
 *
 * The CHEAPEST one that has it — not the most expensive one we sell. Somebody on Essential
 * who wants the registrant export needs Unlimited; offering Plus asks him to pay twice for
 * the thing he came for, and that is how a wall stops selling. 'rank' is the price order,
 * not a quality order.
 *
 * @param string $feature Column name, e.g. 'export_leads'.
 * @return string Plan slug, empty when no plan offers it.
 */
function wi_plan_upgrade_target( $feature ) {
	$best = '';
	$best_rank = PHP_INT_MAX;
	foreach ( wi_plan_matrix() as $slug => $row ) {
		if ( empty( $row['paid'] ) || empty( $row[ $feature ] ) ) {
			continue;
		}
		// Alte Zeilen (onetimepro) und Kurzschreibweisen sind keine Kaufziele.
		if ( 'onetimepro' === $slug || 0 === (int) $row['rank'] || false === strpos( $slug, 'ultimate_powerup' ) ) {
			continue;
		}
		if ( (int) $row['rank'] < $best_rank ) {
			$best_rank = (int) $row['rank'];
			$best      = $slug;
		}
	}
	return $best;
}

/**
 * Every plan slug whose row passes a test.
 *
 * This is what replaced the hand-kept slug lists. Add a plan to the table and every list
 * that used to name it by hand picks it up — that is the whole point of the table.
 *
 * @param callable $test Receives a row, returns bool.
 * @return string[]
 */
function wi_plan_slugs_where( $test ) {
	$out = array();
	foreach ( wi_plan_matrix() as $slug => $row ) {
		if ( $test( $row ) ) {
			$out[] = $slug;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * Which plan is this site on right now.
 *
 * Three places used to work this out, each slightly differently. This is the one.
 *
 * @return string A key of wi_plan_matrix(), never empty.
 */
function wi_plan_slug() {
	if ( ! function_exists( 'webinarignition_fs' ) || ! webinarignition_fs()->is__premium_only() ) {
		return 'free';
	}
	if ( ! class_exists( 'WebinarignitionLicense' ) ) {
		return 'free';
	}
	$level = WebinarignitionLicense::webinarignition_get_license_level();
	if ( ! is_object( $level ) ) {
		return 'free';
	}
	$slug = '';
	if ( ! empty( $level->name ) ) {
		$slug = (string) $level->name;
	} elseif ( ! empty( $level->slug ) && 'free' !== $level->slug ) {
		$slug = (string) $level->slug;
	}
	return isset( wi_plan_matrix()[ $slug ] ) ? $slug : 'free';
}

/**
 * Is this site inside the Freemius trial.
 *
 * @return bool
 */
function wi_plan_is_trial() {
	return function_exists( 'wi_license_is_freemius_trial' ) ? (bool) wi_license_is_freemius_trial() : false;
}

/**
 * The row that applies right now.
 *
 * The trial is not a plan of its own: it behaves like Plus, with the one documented
 * exception that the registrant CSV export stays locked. A trial can run a whole webinar,
 * so an open export would let someone take the list and cancel before the first payment.
 *
 * @param string|null $slug Ask about a specific plan instead of the active one.
 * @return array<string,mixed>
 */
function wi_plan_row( $slug = null ) {
	$matrix = wi_plan_matrix();
	if ( null === $slug ) {
		if ( wi_plan_is_trial() ) {
			$row                 = $matrix['ultimate_powerup_tier3a'];
			$row['label']        = 'Trial';
			$row['export_leads'] = false;
			return $row;
		}
		$slug = wi_plan_slug();
	}
	$slug = (string) $slug;
	return isset( $matrix[ $slug ] ) ? $matrix[ $slug ] : $matrix['free'];
}

/**
 * May this plan do X?
 *
 * @param string      $feature Column name, e.g. 'export_leads'.
 * @param string|null $slug    Ask about a specific plan instead of the active one.
 * @return bool
 */
function wi_plan_can( $feature, $slug = null ) {
	$row = wi_plan_row( $slug );
	return isset( $row[ $feature ] ) ? (bool) $row[ $feature ] : false;
}

/**
 * How much does this plan get of X?
 *
 * @param string      $key  Column name, e.g. 'room_seconds'.
 * @param string|null $slug Ask about a specific plan instead of the active one.
 * @return int
 */
function wi_plan_value( $key, $slug = null ) {
	$row = wi_plan_row( $slug );
	return isset( $row[ $key ] ) ? (int) $row[ $key ] : 0;
}

/**
 * Does Freemius let the premium code run right now?
 *
 * A licence that has expired still has a plan name, so the table alone would keep saying
 * "Plus". Every old gate carried this check alongside the plan check ($freemius_split), and
 * it has to stay carried — otherwise an expired licence quietly keeps everything.
 *
 * @return bool
 */
function wi_plan_premium_active() {
	$active = false;
	if ( function_exists( 'webinarignition_fs' ) ) {
		$fs     = webinarignition_fs();
		$active = is_object( $fs ) && $fs->is__premium_only() && $fs->can_use_premium_code();
	}
	/**
	 * Filters whether the premium code counts as active.
	 *
	 * Exists so the staging-only licence switcher (wi-staging-tools) can make a plan
	 * gate testable when the real Freemius licence cannot grant premium code. On any
	 * normal install nothing hooks this, so the answer stays exactly the Freemius one.
	 *
	 * @param bool $active
	 */
	return (bool) apply_filters( 'wi_plan_premium_active', $active );
}

/**
 * Is somebody paying at all? (Essential counts — it is a paid plan.)
 *
 * This is what only_pro_users_can_use('lead') and ('cta-alignment') meant. Measured on
 * 23.08.2026: identical answers for all five plans.
 *
 * @return bool
 */
function wi_plan_is_paid() {
	if ( wi_plan_is_trial() ) {
		return true;
	}
	return wi_plan_can( 'paid' ) && wi_plan_premium_active();
}

/**
 * Is this the entry tier?
 *
 * @return bool
 */
function wi_plan_is_essential() {
	return ! wi_plan_is_trial() && 'ultimate_powerup_tier1a' === wi_plan_slug();
}

/**
 * A paid plan above Essential. This is what only_pro_users_can_use() meant all along.
 *
 * @return bool
 */
function wi_plan_above_essential() {
	if ( wi_plan_is_trial() ) {
		return true;
	}
	return wi_plan_can( 'above_essential' ) && wi_plan_premium_active();
}

/**
 * Does the table still say exactly what the old functions say?
 *
 * Run it with every plan forced (WI Staging Tools licence switcher) before and after each
 * step of the migration. As long as this reports no disagreement, no customer has gained
 * or lost anything — which is the only thing that matters while moving paid gates around.
 *
 * @return array{checked:int,disagreements:array<int,string>}
 */
function wi_plan_matrix_selftest() {
	$out  = array( 'checked' => 0, 'disagreements' => array() );
	$slug = wi_plan_slug();
	$name = wi_plan_row()['label'];

	$cmp = static function ( $what, $old, $new ) use ( &$out, $name ) {
		$out['checked']++;
		if ( $old !== $new ) {
			$out['disagreements'][] = sprintf(
				'%s · %s: alt=%s neu=%s',
				$name,
				$what,
				var_export( $old, true ),
				var_export( $new, true )
			);
		}
	};

	if ( function_exists( 'wi_license_can_export_leads' ) ) {
		$cmp( 'export_leads', (bool) wi_license_can_export_leads(), wi_plan_can( 'export_leads' ) );
	}
	if ( function_exists( 'wi_license_has_multi_cta' ) ) {
		$cmp( 'multi_cta', (bool) wi_license_has_multi_cta(), wi_plan_can( 'multi_cta' ) );
	}
	if ( function_exists( 'wi_license_has_unlimited_webinar_quota' ) ) {
		$cmp( 'webinar_quota', (bool) wi_license_has_unlimited_webinar_quota(), wi_plan_can( 'webinar_quota' ) );
	}
	if ( function_exists( 'wi_live_room_time_limit_seconds' ) ) {
		$cmp( 'room_seconds', (int) wi_live_room_time_limit_seconds(), wi_plan_value( 'room_seconds' ) );
	}
	if ( function_exists( 'wi_live_watch_limit_seconds' ) ) {
		// The old function answers 0 both for "no cap" and for "no 100ms at all".
		$old_hms = (int) wi_live_watch_limit_seconds();
		$new_hms = wi_plan_can( 'hms_available' ) ? wi_plan_value( 'hms_seconds' ) : 0;
		$cmp( 'hms_seconds', $old_hms, $new_hms );
	}
	if ( class_exists( 'WebinarignitionLicense' ) && method_exists( 'WebinarignitionLicense', 'webinarignition_license_registrations_unlimited' ) ) {
		$o       = new stdClass();
		$o->name = $slug;
		$cmp( 'registrations_unlimited', (bool) WebinarignitionLicense::webinarignition_license_registrations_unlimited( $o ), 0 === wi_plan_value( 'registrations' ) );
	}
	if ( class_exists( 'Webinar_Ignition_Notices_Manager' ) ) {
		$cmp( 'is_paid', (bool) Webinar_Ignition_Notices_Manager::webinarignition_is_pro(), wi_plan_is_paid() );
		$cmp( 'is_essential', (bool) Webinar_Ignition_Notices_Manager::webinarignition_is_essential(), wi_plan_is_essential() );
		$cmp( 'above_essential', (bool) Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use(), wi_plan_above_essential() );
		// The two contexts should be nothing but "is somebody paying".
		// Nicht nur die Funktion, sondern der ganze Ausdruck, wie er an den Aufrufstellen steht:
		//   ( only_pro_users_can_use( X ) && can_use_premium_code() ) || is_trial()
		// Genau der wird ersetzt — also genau der muss uebereinstimmen.
		$fs_ok    = function_exists( 'webinarignition_fs' ) && webinarignition_fs()->can_use_premium_code();
		$fs_trial = function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is_trial();
		$old_lead = ( (bool) Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use( 'lead' ) && $fs_ok ) || $fs_trial;
		$old_cta  = ( (bool) Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use( 'cta-alignment' ) && $fs_ok ) || $fs_trial;
		$old_none = ( (bool) Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use() && $fs_ok ) || $fs_trial;
		$cmp( 'Aufrufstelle lead', $old_lead, wi_plan_is_paid() );
		$cmp( 'Aufrufstelle cta-alignment', $old_cta, wi_plan_is_paid() );
		$cmp( 'Aufrufstelle ohne Kontext', $old_none, wi_plan_above_essential() );
	}
	if ( function_exists( 'wi_inclusive_tokens_plan_budgets' ) ) {
		$budgets = wi_inclusive_tokens_plan_budgets();
		$old_tok = isset( $budgets[ $slug ] ) ? (int) $budgets[ $slug ] : 0;
		if ( $old_tok > 0 ) {
			$cmp( 'tokens', $old_tok, wi_plan_value( 'tokens' ) );
		}
	}

	return $out;
}

endif;
