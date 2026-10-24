<?php
/**
 * Registration form fields — the participant-facing field set on the sign-up page.
 *
 * Why this file exists (#wi_set_registration_fields, Tobias 2026-10-08, Michael Blömeke):
 * the agent could set the autoresponder FIELD NAMES (ar_settings) but not the form field
 * ITSELF. Michael asked for a field titled "Eingeladen von" and nothing happened, twice,
 * because the field's visible title (lp_optin_custom_N) and its place in ar_fields_order
 * were not writable anywhere. The write path is wi_set_registration_fields (kernel); the
 * renderer lives in inc/lp/partials/registration_page/optin-form-generate.php.
 *
 * A hidden slot (ar_custom_8..ar_custom_14) draws a real hidden <input> only while it has
 * a title AND a source that can fill it. This file answers "can this slot carry a value
 * right now?" for the tool's honest read-back (rendered / not_rendered), so the agent
 * never claims a dead slot is live. Later work (link parameters / referral) plugs in here.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_registration_field_type_for_slot' ) ) {
	/**
	 * The form-field type a slot renders as. The renderer fixes this mapping; a title alone
	 * never changes the type. Kept here as the single truth shared by the tool and any
	 * future reader.
	 *
	 * @param string $slot e.g. "ar_custom_8".
	 * @return string text|checkbox|textarea|dropdown|hidden|email|tel|'' ('' = unknown slot).
	 */
	function wi_registration_field_type_for_slot( $slot ) {
		$slot = (string) $slot;
		$core = array(
			'ar_name'   => 'text',
			'ar_lname'  => 'text',
			'ar_email'  => 'email',
			'ar_phone'  => 'tel',
			'ar_reason' => 'textarea',
		);
		if ( isset( $core[ $slot ] ) ) {
			return $core[ $slot ];
		}
		if ( ! preg_match( '/^ar_custom_(\d{1,2})$/', $slot, $m ) ) {
			return '';
		}
		$n = (int) $m[1];
		if ( $n >= 1 && $n <= 4 ) {
			return 'text';
		}
		if ( $n >= 5 && $n <= 6 ) {
			return 'checkbox';
		}
		if ( 7 === $n ) {
			return 'textarea';
		}
		if ( $n >= 8 && $n <= 14 ) {
			return 'hidden';
		}
		if ( $n >= 15 && $n <= 18 ) {
			return 'dropdown';
		}
		return '';
	}
}

if ( ! function_exists( 'wi_registration_hidden_slot_is_live' ) ) {
	/**
	 * Whether a hidden slot (ar_custom_8..ar_custom_14) can carry a value on the participant
	 * side right now. The renderer draws a hidden <input> whenever the slot has a title, so a
	 * titled hidden slot is live; an untitled one draws nothing and stays inert.
	 *
	 * Filterable so a future referral/link-parameter feature can tighten or extend this
	 * without touching the tool. $slot is passed as sentinel (no per-slot logic yet) so the
	 * answer stays identical for every hidden slot — never invent a per-slot difference.
	 *
	 * @param int    $campaign_id Campaign id (informational).
	 * @param string $slot        e.g. "ar_custom_8".
	 * @return bool
	 */
	function wi_registration_hidden_slot_is_live( $campaign_id, $slot ) {
		/**
		 * Filter whether a hidden registration slot is live.
		 *
		 * @param bool   $live        Default false here; the caller may already have a verdict.
		 * @param int    $campaign_id Campaign id.
		 * @param string $slot        Slot name.
		 */
		return (bool) apply_filters( 'wi_registration_hidden_slot_is_live', false, (int) $campaign_id, (string) $slot );
	}
}
