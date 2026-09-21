<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

	global $wpdb;
// def :: define local vars
// -----------------------------------------------------------------------------------
	$rpl = array( 'new' => 'live', 'evergreen' => 'auto' );           // replace string values
	$table_name = $wpdb->prefix . 'webinarignition';
	$lst = $wpdb->get_results("SELECT id, camtype FROM `{$table_name}`");                        // job list
	$cmp = null;                                             // campaign

	require_once __DIR__ . '/wi-admin-functions.php';

if ( ! empty( $lst ) ) {

	require_once __DIR__ . '/schedule_email_live_fn.php';

	foreach ( $lst as $cmp ) {
		if ( is_numeric( $cmp->camtype ) || in_array( $cmp->camtype, array( 'import', 'aiimport', 'ailive', 'aievergreen' ), true ) ) {
			$sil = WebinarignitionManager::webinarignition_get_webinar_data( $cmp->id );
			$cmp->camtype       = 'live';
			if (isset($sil->webinar_date) && webinarignition_is_auto( $sil ) ) {
				$cmp->camtype    = 'auto';
			}
		}

		$cmp->camtype      = ( isset( $rpl[ $cmp->camtype ] ) ? $rpl[ $cmp->camtype ] : $cmp->camtype );

		if ( ! in_array( $cmp->camtype, array( 'live', 'auto' ), true ) ) {
			continue;
		}

		$fnBaseName        = __DIR__ . "/schedule_email_{$cmp->camtype}.php";
		$campaignID        = $cmp->id;
		if ( is_readable( $fnBaseName ) ) {
			include $fnBaseName;
		}
	}
}
