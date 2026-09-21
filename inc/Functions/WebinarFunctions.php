<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

if ( ! function_exists( 'webinarignition_write_log' ) ) {
	function webinarignition_write_log( $log ) {
		if ( ! defined( 'WI_DEBUG_LOG' ) || ! WI_DEBUG_LOG ) {
			return;
		}
		if ( is_array( $log ) || is_object( $log ) ) {
			error_log( 'WebinarIgnition: ' . print_r( $log, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log,WordPress.PHP.DevelopmentFunctions.error_log_print_r
		} else {
			error_log( 'WebinarIgnition: ' . $log ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}
}
