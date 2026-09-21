<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class WebinarignitionPowerups {
	/**
	 * Every powerup is on, for everyone.
	 *
	 * This used to be followed by roughly fifty lines that built a licence object, threw it
	 * away, hard-coded it to "free" and then asked whether it was free — all of it after an
	 * unconditional `return true`, so none of it ever ran. Deleted 23.08.2026; behaviour is
	 * unchanged for all ~45 call sites.
	 *
	 * Note for anyone hunting the multi-CTA gate: it is NOT here. It lives in
	 * inc/callback.php (webinarignition_save_live_ctas_callback) and reads the Freemius plan.
	 *
	 * @param object $webinar_data Campaign object (unused; kept for the call sites).
	 * @return bool
	 */
	public static function webinarignition_is_powerups_enabled( $webinar_data ) {
		return true;
	}

	public static function webinarignition_is_shortcodes_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_multiple_cta_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_multiple_auto_time_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_too_late_lockout_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_modern_template_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_multiple_support_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_two_way_qa_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}

	public static function webinarignition_is_secure_access_enabled( $webinar_data ) {
		return self::webinarignition_is_powerups_enabled( $webinar_data );
	}
}
