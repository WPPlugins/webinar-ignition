<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

function webinarignition_installer() {
	if ( ! function_exists( 'wi_schema_apply_all' ) ) {
		require_once WEBINARIGNITION_PATH . 'inc/wi-schema-registry.php';
		require_once WEBINARIGNITION_PATH . 'inc/wi-schema-apply.php';
	}
	wi_schema_apply_all( true );
	update_option( 'webinarignition_installer_version', WEBINARIGNITION_DB_VERSION );
}
