<?php
/**
 * WebinarIgnition Preflight Check — Option B (pragmatic check + visual Readiness-Tacho).
 *
 * Runs lightweight diagnostics:
 * - Email send rate (single test send measurement)
 * - Registered participant count vs. expected
 * - Server capacity vs. expected polling load
 * - Node relay reachability
 * - Auto-disables 15-min reminder when rate is insufficient
 *
 * Results available via AJAX for admin dashboard widget.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_mail_wave_get_campaign_stats' ) && defined( 'WEBINARIGNITION_PATH' ) ) {
	$wi_mail_wave_path = WEBINARIGNITION_PATH . 'inc/wi-mail-wave-stats.php';
	if ( is_readable( $wi_mail_wave_path ) ) {
		require_once $wi_mail_wave_path;
	}
}

/** Option key: site-wide mail speed benchmark (one test send, reused for all live webinars). */
const WI_PREFLIGHT_MAIL_BENCHMARK_OPTION = 'wi_preflight_mail_benchmark';

/** Option key: pending SureMail auto-verify test state. */
const WI_SUREMAIL_VERIFY_OPTION = 'wi_suremail_verify_test';

/** Seconds to wait after sending a test email before checking SureMail logs. */
const WI_SUREMAIL_VERIFY_WAIT = 30;

/**
 * Inline info icon for preflight rows (dashicons — avoids WP emoji img conversion).
 *
 * @param string $hint Tooltip text.
 * @return string
 */
function wi_preflight_info_tip_html( $hint ) {
	return ' <span class="wi-preflight-info-tip dashicons dashicons-info" title="' . esc_attr( $hint ) . '" aria-hidden="true"></span>';
}

/**
 * Build a fingerprint of mail-related WordPress configuration (admin email, mail plugins, known SMTP options).
 *
 * @return string MD5 hash; changes when SMTP stack likely changed.
 */
function wi_preflight_mail_fingerprint() {
	$components = array(
		'admin_email' => (string) get_option( 'admin_email' ),
	);

	$active = get_option( 'active_plugins', array() );
	if ( is_array( $active ) ) {
		$mail_plugins = array();
		foreach ( $active as $plugin_file ) {
			$lower = strtolower( (string) $plugin_file );
			if ( preg_match( '/(smtp|postman|mail|fluent|sendgrid|mailgun|ses|wp-mail|amazon|sparkpost|mailpoet|newsletter|yaymail|woocommerce|suremail)/i', $lower ) ) {
				$mail_plugins[] = $plugin_file;
			}
		}
		sort( $mail_plugins );
		$components['mail_plugins'] = $mail_plugins;
	}

	$smtp_option_keys = array(
		'wp_mail_smtp',
		'postman_options',
		'swpsmtp_options',
		'suremails_settings',
		'suremails_connections',
		'fluentmail-settings',
		'mail_bank_mail',
		'yaysmtp',
	);

	foreach ( $smtp_option_keys as $opt_key ) {
		$val = get_option( $opt_key, null );
		if ( null !== $val ) {
			$components[ 'opt_' . $opt_key ] = md5( wp_json_encode( $val ) );
		}
	}

	$hash = md5( wp_json_encode( $components ) );

	return (string) apply_filters( 'wi_preflight_mail_fingerprint', $hash, $components );
}

/**
 * @return array{measured_at:int,last_checked_human:string}
 */
function wi_preflight_mail_benchmark_ui_meta() {
	$measured_at = 0;
	$raw         = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
	if ( is_array( $raw ) && ! empty( $raw['measured_at'] ) ) {
		$measured_at = absint( $raw['measured_at'] );
	}

	if ( $measured_at < 1 ) {
		return array(
			'measured_at'        => 0,
			'last_checked_human' => wi_i18n_admin_marketing( 'Email speed not measured yet — click Refresh to run a one-time test (sends one test email to your administrator profile email when you are logged in as a site admin, otherwise to the site admin email).' ),
		);
	}

	$last_checked_human = sprintf(
		/* translators: %s: human-readable time span (webinar locale when armed). */
		__( 'Mail speed measured %s ago.', 'webinar-ignition' ),
		WebinarignitionManager::webinarignition_human_time_diff( $measured_at, time() )
	);

	return array(
		'measured_at'        => $measured_at,
		'last_checked_human' => $last_checked_human,
	);
}

/**
 * Persist site-wide mail benchmark after a real measurement.
 *
 * @param float  $rate         Emails per second.
 * @param string $fingerprint Fingerprint at measure time.
 * @param int    $measured_at Unix timestamp.
 * @param bool   $send_ok     Whether wp_mail reported success.
 */
function wi_preflight_store_mail_benchmark( $rate, $fingerprint, $measured_at, $send_ok ) {
	update_option(
		WI_PREFLIGHT_MAIL_BENCHMARK_OPTION,
		array(
			'version'     => 1,
			'rate'        => (float) $rate,
			'fingerprint' => (string) $fingerprint,
			'measured_at' => (int) $measured_at,
			'send_ok'     => (bool) $send_ok,
		),
		false
	);
}

/**
 * Run preflight diagnostics for a specific webinar.
 *
 * @param int  $webinar_id Webinar campaign ID.
 * @param bool $force      Skip transient cache.
 * @return array<string,mixed>
 */

/**
 * Admin URL for the Email Spammyness (spam-test) settings tab.
 *
 * @return string
 */
function wi_preflight_spam_test_admin_url() {
	return admin_url( 'admin.php?page=webinarignition_settings&tab=email-templates' );
}

/**
 * Detect an active third-party mail delivery plugin (SureMail, FluentSMTP, etc.).
 *
 * @return array{found:bool,label:string,slug:string}
 */

/**
 * Admin settings URL for a detected mail delivery plugin.
 *
 * @param string $slug Plugin basename or fuzzy slug.
 * @return string
 */
function wi_preflight_mail_delivery_settings_url( $slug ) {
	$slug = strtolower( (string) $slug );
	if ( false !== strpos( $slug, 'suremail' ) ) {
		return admin_url( 'options-general.php?page=suremail#/connections' );
	}
	if ( false !== strpos( $slug, 'wp-mail-smtp' ) ) {
		return admin_url( 'admin.php?page=wp-mail-smtp' );
	}
	if ( false !== strpos( $slug, 'fluent' ) ) {
		return admin_url( 'options-general.php?page=fluent-mail' );
	}
	if ( false !== strpos( $slug, 'post-smtp' ) || false !== strpos( $slug, 'postman' ) ) {
		return admin_url( 'admin.php?page=postman' );
	}
	return admin_url( 'options-general.php' );
}

function wi_preflight_plugin_active_by_slug( $slugs ) {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	foreach ( (array) $slugs as $slug ) {
		if ( is_plugin_active( $slug ) ) {
			return true;
		}
	}
	if ( is_multisite() ) {
		$network = get_site_option( 'active_sitewide_plugins', array() );
		foreach ( (array) $slugs as $slug ) {
			if ( is_array( $network ) && isset( $network[ $slug ] ) ) {
				return true;
			}
		}
	}
	return false;
}

function wi_preflight_detect_mail_delivery_plugin() {
	$map = array(
		'suremails/suremails.php'       => 'SureMail',
		'suremails/wp-suremails.php'   => 'SureMail',
		'fluent-smtp/fluent-smtp.php'  => 'FluentSMTP',
		'wp-mail-smtp/wp_mail_smtp.php' => 'WP Mail SMTP',
		'post-smtp/postman-smtp.php'   => 'Post SMTP',
		'wp-mail-smtp-pro/wp_mail_smtp.php' => 'WP Mail SMTP Pro',
		'mailin/mailin.php'            => 'Brevo (Sendinblue)',
	);

	$active = get_option( 'active_plugins', array() );
	if ( ! is_array( $active ) ) {
		$active = array();
	}

	if ( is_multisite() ) {
		$network = get_site_option( 'active_sitewide_plugins', array() );
		if ( is_array( $network ) ) {
			$active = array_merge( $active, array_keys( $network ) );
		}
	}

	foreach ( $map as $slug => $label ) {
		if ( in_array( $slug, $active, true ) ) {
			return array(
				'found'         => true,
				'label'         => $label,
				'slug'          => $slug,
				'settings_url'  => wi_preflight_mail_delivery_settings_url( $slug ),
			);
		}
	}

	// Fuzzy match on plugin basename when folder slug differs.
	foreach ( $active as $plugin_file ) {
		$lower = strtolower( (string) $plugin_file );
		if ( preg_match( '/suremail|fluent-smtp|wp-mail-smtp|post-smtp/i', $lower ) ) {
			return array(
				'found'        => true,
				'label'        => __( 'Mail delivery plugin', 'webinar-ignition' ),
				'slug'         => (string) $plugin_file,
				'settings_url' => wi_preflight_mail_delivery_settings_url( (string) $plugin_file ),
			);
		}
	}

	return array(
		'found' => false,
		'label' => '',
		'slug'  => '',
	);
}

/**
 * Look up a test email in the SureMail log table.
 *
 * @param string $subject  Subject line to match (fuzzy LIKE).
 * @param string $recipient Recipient email.
 * @param int    $since_ts Unix timestamp — only rows after this.
 * @return string 'sent'|'failed'|'blocked'|'not_found'
 */
function wi_preflight_suremail_log_lookup( $subject, $recipient, $since_ts ) {
	global $wpdb;
	$table = $wpdb->prefix . 'suremails_email_log';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return 'not_found';
	}
	$subject_l  = '%' . $wpdb->esc_like( $subject ) . '%';
	$recipient  = sanitize_email( $recipient );
	// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared — table name from $wpdb->prefix.
	$row = $wpdb->get_row(
		$wpdb->prepare(
			"SELECT status FROM `{$table}` WHERE `subject` LIKE %s AND `email_to` = %s ORDER BY `id` DESC LIMIT 1",
			$subject_l,
			$recipient
		)
	);
	if ( ! is_object( $row ) || empty( $row->status ) ) {
		return 'not_found';
	}
	$status = strtolower( (string) $row->status );
	if ( in_array( $status, array( 'sent', 'failed', 'blocked' ), true ) ) {
		return $status;
	}
	return 'not_found';
}

/**
 * Auto-verify mail sendability via SureMail log when 3+ recent failures are detected.
 *
 * Sends one test email to the admin and checks the SureMail log for delivery
 * confirmation. Used to distinguish between invalid recipient addresses (orange)
 * and a broken mail system (red).
 *
 * @return array{is_verifying:bool,status:string,message:string,action_url?:string,action_label?:string}
 */
function wi_preflight_suremail_verify() {
	$admin = function_exists( 'wi_preflight_benchmark_recipient_email' )
		? wi_preflight_benchmark_recipient_email()
		: (string) get_option( 'admin_email' );
	if ( '' === $admin || ! is_email( $admin ) ) {
		return array(
			'is_verifying' => false,
			'status'       => 'red',
			'message'      => __( 'No valid admin email to send a verification test.', 'webinar-ignition' ),
		);
	}

	$pending = get_option( WI_SUREMAIL_VERIFY_OPTION, array() );
	if ( ! is_array( $pending ) ) {
		$pending = array();
	}

	$now   = time();
	$test_id = ! empty( $pending['test_id'] ) ? (string) $pending['test_id'] : '';

	if ( ! empty( $pending['sent_at'] ) ) {
		$sent_at   = (int) $pending['sent_at'];
		$elapsed   = $now - $sent_at;

		if ( $elapsed < WI_SUREMAIL_VERIFY_WAIT ) {
			$left = WI_SUREMAIL_VERIFY_WAIT - $elapsed;
			return array(
				'is_verifying' => true,
				'status'       => 'yellow',
				'message'      => sprintf(
					/* translators: %d: seconds remaining */
					__( 'Verifying mail delivery... checking SureMail logs in %d seconds.', 'webinar-ignition' ),
					$left
				),
			);
		}

		$subject = '[WI Preflight SureMail Verify] ' . $test_id;
		$log_status = wi_preflight_suremail_log_lookup( $subject, $admin, $sent_at );
		delete_option( WI_SUREMAIL_VERIFY_OPTION );

		if ( 'sent' === $log_status ) {
			$logs_url = admin_url( 'options-general.php?page=suremail#/logs' );
			return array(
				'is_verifying' => false,
				'status'       => 'yellow',
				'message'      => __( 'Multiple recent SureMail send failures detected, but mail delivery is working. These were likely caused by invalid recipient addresses. Check SureMail logs for details.', 'webinar-ignition' ),
				'action_url'   => $logs_url,
				'action_label' => __( 'Open SureMail logs', 'webinar-ignition' ),
			);
		}

		return array(
			'is_verifying' => false,
			'status'       => 'red',
			'message'      => __( 'Multiple recent SureMail send failures detected and verification test also failed. Check your mail plugin settings and provider credentials before sending reminders.', 'webinar-ignition' ),
		);
	}

	// No pending test — send one now.
	$test_id   = uniqid( 'wi_sm_', true );
	$subject   = '[WI Preflight SureMail Verify] ' . $test_id;
	$body      = __( 'This is an automated verification email from WebinarIgnition. You can safely ignore it.', 'webinar-ignition' );
	$headers   = function_exists( 'wi_mail_default_headers' )
		? wi_mail_default_headers()
		: array( 'Content-Type: text/html; charset=UTF-8' );

	$sent = wp_mail( $admin, $subject, $body, $headers );
	$sent_at = time();

	if ( ! $sent ) {
		delete_option( WI_SUREMAIL_VERIFY_OPTION );
		return array(
			'is_verifying' => false,
			'status'       => 'red',
			'message'      => __( 'Multiple recent SureMail send failures detected, and a verification test could not be sent. Check your mail plugin settings.', 'webinar-ignition' ),
		);
	}

	update_option(
		WI_SUREMAIL_VERIFY_OPTION,
		array(
			'test_id' => $test_id,
			'sent_at' => $sent_at,
			'to'      => $admin,
		),
		false
	);

	return array(
		'is_verifying' => true,
		'status'       => 'yellow',
		'message'      => __( 'Test email sent. Verifying delivery...', 'webinar-ignition' ),
	);
}

function wi_preflight_detect_bounce_management() {
	$groundhogg_url = 'https://www.groundhogg.io/aff/487/';
	if ( function_exists( 'Groundhogg\\get_contactdata' ) || class_exists( 'Groundhogg\\Contact' ) || wi_preflight_plugin_active_by_slug( array( 'groundhogg/groundhogg.php' ) ) ) {
		$last_sync = get_option( 'wi_mail_groundhogg_bounce_last_sync', 0 );
		if ( $last_sync && ( time() - (int) $last_sync ) < DAY_IN_SECONDS ) {
			$sync_msg = sprintf(
				/* translators: %s: time since last sync */
				__( 'Bounce sync active — last sync: %s ago.', 'webinar-ignition' ),
				human_time_diff( (int) $last_sync )
			);
		} elseif ( $last_sync ) {
			$sync_msg = __( 'Bounce sync configured. Last sync was more than 24 hours ago.', 'webinar-ignition' );
		} else {
			$sync_msg = __( 'Bounce sync configured. First cron sync pending (runs within 5 minutes).', 'webinar-ignition' );
		}
		return array(
			'status'       => 'green',
			'label'        => 'Groundhogg',
			'message'      => __( 'Bounce management: Groundhogg detected.', 'webinar-ignition' ) . ' ' . $sync_msg,
			'action_url'   => admin_url( 'admin.php?page=gh_settings&tab=email' ),
			'action_label' => __( 'Open Groundhogg email settings', 'webinar-ignition' ),
		);
	}
	if ( class_exists( 'FluentCrm\App\App' ) || wi_preflight_plugin_active_by_slug( array( 'fluent-crm/fluent-crm.php', 'fluent-crm-pro/fluent-crm-pro.php' ) ) ) {
		return array(
			'status'  => 'green',
			'label'   => 'FluentCRM',
			'message' => __( 'CRM bounce management detected. WI can use this as the bounce source when an adapter is enabled.', 'webinar-ignition' ),
		);
	}

	$recent = get_option( 'wi_mail_suremail_recent_failure_signals', array() );
	if ( is_array( $recent ) ) {
		$cutoff = time() - HOUR_IN_SECONDS;
		$recent = array_values( array_filter( $recent, function ( $event ) use ( $cutoff ) {
			return is_array( $event ) && ! empty( $event['ts'] ) && (int) $event['ts'] >= $cutoff;
		} ) );
		if ( count( $recent ) >= 3 ) {
			$verify = wi_preflight_suremail_verify();
			if ( $verify['is_verifying'] ) {
				return array(
					'status'       => 'yellow',
					'label'        => 'SureMail',
					'message'      => $verify['message'],
					'is_verifying' => true,
				);
			}
			$out = array(
				'status'  => $verify['status'],
				'label'   => 'SureMail',
				'message' => $verify['message'],
			);
			if ( ! empty( $verify['action_url'] ) ) {
				$out['action_url']   = $verify['action_url'];
				$out['action_label'] = $verify['action_label'];
			}
			// After a successful verification, clear failure signals so the next
			// poll does not start a new cycle — those failures were bad addresses.
			if ( 'yellow' === $verify['status'] ) {
				delete_option( 'wi_mail_suremail_recent_failure_signals' );
			}
			return $out;
		}
	}

	if ( function_exists( 'wi_preflight_suremail_is_active' ) && wi_preflight_suremail_is_active() ) {
		return array(
			'status'         => 'yellow',
			'label'          => 'SureMail',
			'message'        => wi_i18n_admin_marketing( 'SureMail is active for sending. For bounce/reputation handling, connect a provider or CRM that receives bounce feedback, such as Groundhogg with AWS SES/SNS.' ),
			'action_url'     => admin_url( 'options-general.php?page=suremail#/connections' ),
			'action_label'   => __( 'Open SureMail connections', 'webinar-ignition' ),
			'action_url_2'   => $groundhogg_url,
			'action_label_2' => __( 'Learn about Groundhogg', 'webinar-ignition' ),
		);
	}

	return array(
		'status'         => 'yellow',
		'label'          => '',
		'message'        => wi_i18n_admin_marketing( 'No bounce-management source detected. Sending may work, but WI cannot confirm post-delivery bounces unless a CRM/provider feedback handler is connected.' ),
		'action_url'     => $groundhogg_url,
		'action_label'   => __( 'Learn about Groundhogg', 'webinar-ignition' ),
	);
}

function wi_preflight_item_bounce_management() {
	$state = wi_preflight_detect_bounce_management();
	$item  = array(
		'key'     => 'bounce_management',
		'status'  => isset( $state['status'] ) ? $state['status'] : 'yellow',
		'message' => isset( $state['message'] ) ? $state['message'] : '',
		'value'   => isset( $state['label'] ) ? $state['label'] : '',
	);
	foreach ( array( 'action_url', 'action_label', 'action_url_2', 'action_label_2', 'is_verifying' ) as $key ) {
		if ( ! empty( $state[ $key ] ) ) {
			$item[ $key ] = $state[ $key ];
		}
	}
	return $item;
}

/**
 * Preflight row: evergreen lead table has GMT date columns (migration 21).
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_eg_gmt_columns() {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	if ( function_exists( 'wi_eg_leads_gmt_columns_ready' ) && wi_eg_leads_gmt_columns_ready( $table ) ) {
		return array(
			'key'     => 'eg_gmt_columns',
			'status'  => 'green',
			'message' => __( 'Evergreen lead GMT date columns present.', 'webinar-ignition' ),
		);
	}
	return array(
		'key'     => 'eg_gmt_columns',
		'status'  => 'yellow',
		'message' => __( 'Evergreen lead table is missing GMT date columns. Evergreen registration can fail until the database updates.', 'webinar-ignition' ),
	);
}

/**
 * Preflight row: this webinar owns the public identity behind its registration link (E-053).
 *
 * @param int $webinar_id Webinar campaign id.
 * @return array<string,mixed>
 */
function wi_preflight_item_public_link_identity( $webinar_id ) {
	$webinar_id = (int) $webinar_id;
	$id_to_hash = get_option( 'webinarignition_map_campaign_id_to_hash', array() );
	$hash_to_id = get_option( 'webinarignition_map_campaign_hash_to_id', array() );
	if ( ! is_array( $id_to_hash ) ) {
		$id_to_hash = array();
	}
	if ( ! is_array( $hash_to_id ) ) {
		$hash_to_id = array();
	}
	$hash = ! empty( $id_to_hash[ $webinar_id ] ) ? (string) $id_to_hash[ $webinar_id ] : '';

	if ( '' !== $hash ) {
		$owner = isset( $hash_to_id[ $hash ] ) ? (int) $hash_to_id[ $hash ] : 0;
		if ( $owner === $webinar_id ) {
			return array(
				'key'     => 'public_link_identity',
				'status'  => 'green',
				'message' => __( 'This webinar owns the public identity behind its registration link.', 'webinar-ignition' ),
			);
		}
		return array(
			'key'     => 'public_link_identity',
			'status'  => 'red',
			'message' => __( 'The public identity behind this registration link belongs to another webinar. Visitors can end up on the wrong registration page.', 'webinar-ignition' ),
		);
	}

	// No entry of its own. Only a stored identity that provably belongs to another webinar can
	// misroute visitors — a campaign that simply has none yet is merely unfinished, not broken.
	$stored      = get_option( 'webinarignition_campaign_' . $webinar_id );
	$stored_hash = ( is_object( $stored ) && ! empty( $stored->hash_id ) ) ? (string) $stored->hash_id : '';
	if ( '' !== $stored_hash && isset( $hash_to_id[ $stored_hash ] ) && (int) $hash_to_id[ $stored_hash ] !== $webinar_id ) {
		return array(
			'key'     => 'public_link_identity',
			'status'  => 'red',
			'message' => __( 'This webinar carries the public identity of another webinar. Its registration link can send visitors to that other webinar.', 'webinar-ignition' ),
		);
	}

	return array(
		'key'     => 'public_link_identity',
		'status'  => 'yellow',
		'message' => __( 'This webinar has no public identity of its own yet. Save the webinar once and it gets one.', 'webinar-ignition' ),
	);
}

/**
 * @see WiPluginVersion
 */
function wi_preflight_plugin_basename() {
	return WiPluginVersion::basename();
}

/**
 * @see WiPluginVersion
 */
function wi_preflight_plugin_current_version() {
	return WiPluginVersion::installed_version();
}

/**
 * @see WiPluginVersion
 */
function wi_preflight_plugin_edition_label() {
	$edition = WiPluginVersion::edition();
	unset( $edition['is_premium_build'] );
	return $edition;
}

/**
 * @see WiPluginVersion
 */
function wi_preflight_resolve_plugin_update( $force = false ) {
	return WiPluginVersion::resolve( true );
}


/**
 * Preflight row: WebinarIgnition version, edition, and update availability.
 *
 * @param bool $force Unused — remote refresh always runs (see WiPluginVersion::resolve).
 * @return array<string,mixed>
 */
function wi_preflight_item_plugin_version( $force = false ) {
	unset( $force );
	$info        = wi_preflight_resolve_plugin_update( true );
	$current     = isset( $info['current'] ) ? (string) $info['current'] : '';
	$latest      = isset( $info['latest'] ) ? (string) $info['latest'] : '';
	$edition     = isset( $info['edition'] ) && is_array( $info['edition'] ) ? $info['edition'] : WiPluginVersion::edition();
	$edition_str = $edition['tier'];
	if ( ! empty( $edition['plan'] ) ) {
		$edition_str .= ' (' . $edition['plan'] . ')';
	}

	$item = array(
		'key'   => 'plugin_version',
		'value' => array(
			'current'          => $current,
			'latest'           => $latest,
			'edition'          => $edition,
			'update_available' => ! empty( $info['update_available'] ),
		),
	);

	if ( ! empty( $info['update_available'] ) ) {
		$item['status']       = 'red';
		$item['message']      = sprintf(
			/* translators: %1$s: installed version, %2$s: status, %3$s: latest version */
			__( 'WebinarIgnition %1$s: %2$s. Update available: %3$s. Updating may fix bugs or improve deliverability.', 'webinar-ignition' ),
			$current,
			$edition_str,
			$latest
		);
		$item['action_url']   = isset( $info['update_url'] ) ? $info['update_url'] : admin_url( 'update-core.php' );
		$item['action_label'] = __( 'Update now', 'webinar-ignition' );
	} elseif ( ! empty( $info['latest_unknown'] ) ) {
		$item['status']       = 'yellow';
		$item['message']      = sprintf(
			/* translators: %1$s: installed version, %2$s: status */
			__( 'WebinarIgnition %1$s: %2$s. Could not verify the latest version. Open Plugins to check for updates.', 'webinar-ignition' ),
			$current,
			$edition_str
		);
		$item['action_url']   = admin_url( 'plugins.php' );
		$item['action_label'] = __( 'Open Plugins', 'webinar-ignition' );
	} else {
		$display_latest = ( '' !== $latest ) ? $latest : $current;
		$item['status']  = 'green';
		$item['message'] = sprintf(
			/* translators: %1$s: installed version, %2$s: status, %3$s: latest version */
			__( 'WebinarIgnition %1$s: %2$s. Latest %3$s (you are up to date).', 'webinar-ignition' ),
			$current,
			$edition_str,
			$display_latest
		);
	}

	return $item;
}

/**
 * P132/P1: tell an EXPIRED license apart from "never had one". Both mean the same thing for the
 * host — a premium copy that stopped receiving updates — but they need different wording, and
 * guessing between them would put the wrong sentence in front of a paying customer.
 *
 * Reads the bundled Freemius SDK directly (FS_Plugin_License::is_expired(), see
 * vendor/freemius/includes/entities/class-fs-plugin-license.php) instead of deriving the state
 * from is_paying(), which is already false for half a dozen unrelated reasons.
 *
 * @return array{build:string,state:string,expiration:string,plan:string}
 */
function wi_preflight_license_update_state() {
	$out = array(
		'build'      => 'premium',
		'state'      => 'unknown',
		'expiration' => '',
		'plan'       => '',
	);
	if ( ! function_exists( 'webinarignition_fs' ) ) {
		return $out;
	}
	$fs = webinarignition_fs();
	if ( ! is_object( $fs ) ) {
		return $out;
	}
	if ( ! method_exists( $fs, 'is__premium_only' ) || ! $fs->is__premium_only() ) {
		// wp.org build: it updates from WordPress.org and has no license to expire.
		$out['build'] = 'wporg';
		$out['state'] = 'free_build';
		return $out;
	}
	if ( method_exists( $fs, 'get_plan_title' ) ) {
		$out['plan'] = (string) $fs->get_plan_title();
	}
	if ( method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
		$out['state'] = 'trial';
		return $out;
	}
	if ( method_exists( $fs, 'has_active_valid_license' ) && $fs->has_active_valid_license() ) {
		$out['state'] = 'valid';
		return $out;
	}
	$license = method_exists( $fs, '_get_license' ) ? $fs->_get_license() : null;
	if ( is_object( $license ) ) {
		if ( ! empty( $license->expiration ) ) {
			$out['expiration'] = (string) $license->expiration;
		}
		if ( method_exists( $license, 'is_expired' ) && $license->is_expired() ) {
			$out['state'] = 'expired';
			return $out;
		}
		// A license record exists but is not usable here (site limit, cancellation, block).
		$out['state'] = 'inactive';
		return $out;
	}
	$out['state'] = 'none';
	return $out;
}

/**
 * P132/P2: a premium copy without a valid license never updates again — no security fixes, no
 * WordPress compatibility. The free wp.org version keeps updating. Say both ways and let the host
 * choose; recommending only the renewal would be the reflex this plan exists to avoid.
 *
 * Deliberately NOT keyed 'plugin_version': that key costs 30 readiness points
 * (wi_preflight_readiness_score()). A license question must not tell a host his webinar is not
 * ready to go live — it is honest information, not a gate.
 *
 * @return array<string,mixed> Empty array when there is nothing to say (no noise).
 */
function wi_preflight_item_license_updates() {
	$state = wi_preflight_license_update_state();
	if ( 'premium' !== $state['build'] ) {
		return array();
	}
	if ( ! in_array( $state['state'], array( 'expired', 'inactive', 'none' ), true ) ) {
		return array();
	}

	$free_url = 'https://wordpress.org/plugins/webinar-ignition/';
	$fs       = function_exists( 'webinarignition_fs' ) ? webinarignition_fs() : null;
	$renew    = admin_url( 'admin.php?page=webinarignition-dashboard' );
	if ( is_object( $fs ) ) {
		if ( 'none' === $state['state'] && method_exists( $fs, 'get_upgrade_url' ) ) {
			$renew = (string) $fs->get_upgrade_url();
		} elseif ( method_exists( $fs, 'get_account_url' ) ) {
			$renew = (string) $fs->get_account_url();
		}
	}

	if ( 'expired' === $state['state'] ) {
		$when = '';
		if ( '' !== $state['expiration'] ) {
			$ts = strtotime( $state['expiration'] );
			if ( $ts ) {
				$when = date_i18n( get_option( 'date_format' ), $ts );
			}
		}
		$message = ( '' !== $when )
			? sprintf(
				/* translators: %s: license expiry date */
				__( 'Your license expired on %s. This premium copy no longer receives updates, including security fixes. Two ways, and both are better than staying: renew the license, or switch to the free version, which keeps updating. Your webinars and registrations stay where they are either way.', 'webinar-ignition' ),
				$when
			)
			: __( 'Your license has expired. This premium copy no longer receives updates, including security fixes. Two ways, and both are better than staying: renew the license, or switch to the free version, which keeps updating. Your webinars and registrations stay where they are either way.', 'webinar-ignition' );
		$label = __( 'Renew license', 'webinar-ignition' );
	} elseif ( 'inactive' === $state['state'] ) {
		$message = __( 'Your license is not active on this site. Until it is, this premium copy receives no updates, including security fixes. Two ways, and both are better than staying: activate the license here, or switch to the free version, which keeps updating. Your webinars and registrations stay where they are either way.', 'webinar-ignition' );
		$label   = __( 'Check license', 'webinar-ignition' );
	} else {
		$message = __( 'This is the premium build, but no license is active. So it receives no updates, including security fixes. Two ways, and both are better than staying: activate a license, or switch to the free version, which keeps updating. Your webinars and registrations stay where they are either way.', 'webinar-ignition' );
		$label   = __( 'Activate license', 'webinar-ignition' );
	}

	return array(
		'key'            => 'plugin_license_updates',
		'status'         => 'red',
		'message'        => $message,
		'value'          => array(
			'state'      => $state['state'],
			'expiration' => $state['expiration'],
			'plan'       => $state['plan'],
		),
		'action_url'     => $renew,
		'action_label'   => $label,
		'action_url_2'   => $free_url,
		'action_label_2' => __( 'Free version on WordPress.org', 'webinar-ignition' ),
	);
}

/**
 * Preflight row: recommend a dedicated mail plugin (yellow when missing — does not block sending).
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_smtp_plugin_recommendation() {
	$detected = wi_preflight_detect_mail_delivery_plugin();

	if ( ! empty( $detected['found'] ) ) {
		return array(
			'key'     => 'smtp_plugin',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: mail plugin name */
				__( 'Mail delivery plugin active: %s', 'webinar-ignition' ),
				$detected['label']
			),
		);
	}

	$suremail_url        = 'https://wordpress.org/plugins/suremails/';
	$suremail_install_url = admin_url( 'plugin-install.php?s=suremails&tab=search&type=term' );

	return array(
		'key'          => 'smtp_plugin',
		'status'       => 'yellow',
		'message'      => wi_i18n_admin_marketing( 'No dedicated mail plugin detected — wp_mail() uses your host default. Emails will still be sent. For better deliverability with webinar blasts we recommend SureMail (Amazon SES / Brevo).' ),
		'action'       => __( 'Install SureMail', 'webinar-ignition' ),
		'action_url'   => $suremail_install_url,
		'action_label' => __( 'Install SureMail (free)', 'webinar-ignition' ),
		'action_url_2'  => $suremail_url,
		'action_label_2'=> __( 'SureMail on WordPress.org', 'webinar-ignition' ),
	);
}

/**
 * Preflight row: real mail-sendability status (resolved by wi-mail-health.php).
 * Adds a "Test mail sending" round-trip button (mail_test flag for the UI).
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_mail_sendability() {
	if ( ! function_exists( 'wi_mail_health_resolve' ) ) {
		return array(
			'key'     => 'mail_sendability',
			'status'  => 'green',
			'message' => __( 'Mail sendability: not evaluated.', 'webinar-ignition' ),
		);
	}

	$resolve = wi_mail_health_resolve();
	$status  = isset( $resolve['status'] ) ? $resolve['status'] : 'red';
	$text    = isset( $resolve['text'] ) ? $resolve['text'] : '';
	$key     = isset( $resolve['key'] ) ? $resolve['key'] : '';

	$item = array(
		'key'        => 'mail_sendability',
		'status'     => $status,
		'message'    => $text,
		'mail_test'  => true,
		'health_key' => $key,
	);

	$mail_delivery = wi_preflight_detect_mail_delivery_plugin();
	$retest_only_keys = array( 'needs_retest_from_changed', 'needs_retest_timing', 'needs_retest_infra' );
	if ( in_array( $key, $retest_only_keys, true ) ) {
		if ( is_array( $mail_delivery ) && ! empty( $mail_delivery['found'] ) && ! empty( $mail_delivery['settings_url'] ) ) {
			$item['action_url']   = (string) $mail_delivery['settings_url'];
			$item['action_label'] = sprintf(
				/* translators: %s: mail delivery plugin name */
				__( 'Open %s settings', 'webinar-ignition' ),
				(string) $mail_delivery['label']
			);
		}
	} elseif ( in_array( $key, array( 'needs_test', 'staging_unverified', 'mail_failed', 'benchmark_failed' ), true ) ) {
		if ( ! is_array( $mail_delivery ) || empty( $mail_delivery['found'] ) ) {
			$suremail_url         = 'https://wordpress.org/plugins/suremails/';
			$suremail_install_url = admin_url( 'plugin-install.php?s=suremails&tab=search&type=term' );
			$item['action']         = __( 'Install SureMail', 'webinar-ignition' );
			$item['action_url']     = $suremail_install_url;
			$item['action_label']   = __( 'Install SureMail (free)', 'webinar-ignition' );
			$item['action_url_2']   = $suremail_url;
			$item['action_label_2'] = __( 'SureMail on WordPress.org', 'webinar-ignition' );
		} elseif ( ! empty( $mail_delivery['settings_url'] ) ) {
			$item['action_url']   = (string) $mail_delivery['settings_url'];
			$item['action_label'] = sprintf(
				/* translators: %s: mail delivery plugin name */
				__( 'Open %s settings', 'webinar-ignition' ),
				(string) $mail_delivery['label']
			);
		}
	}

	return $item;
}

/**
 * Preflight row: Mail-Tester spam score (readiness blocker when not checked or below minimum).
 *
 * @param int $webinar_id Campaign ID.
 * @return array<string,mixed>
 */
function wi_preflight_item_spam_score( $webinar_id ) {
	$wid = absint( $webinar_id );

	$stored = function_exists( 'wi_mail_tester_get_stored_result' ) ? wi_mail_tester_get_stored_result( $wid ) : null;
	$score  = function_exists( 'wi_mail_tester_stored_display_score' ) ? wi_mail_tester_stored_display_score( $stored ) : null;

	if ( null === $score ) {
		if ( is_array( $stored ) && isset( $stored['valid_score'] ) && false === $stored['valid_score'] ) {
			$when_ts = ! empty( $stored['measured_at'] ) ? (int) $stored['measured_at'] : ( ! empty( $stored['stored_at'] ) ? (int) $stored['stored_at'] : 0 );
			$when    = $when_ts ? WebinarignitionManager::webinarignition_human_time_diff( $when_ts, time() ) : '';
			$msg     = __( 'Spam score: not available. The last check did not return a result.', 'webinar-ignition' );
			if ( $when ) {
				/* translators: %s: time since last attempt */
				$msg .= ' ' . sprintf( __( '(tried %s ago. Run Check spam score below to try again)', 'webinar-ignition' ), $when );
			}
			return array(
				'key'     => 'spam_score',
				'status'  => 'yellow',
				'message' => $msg,
			);
		}
		return array(
			'key'     => 'spam_score',
			'status'  => 'red',
			'message' => __( 'Spam score: not checked yet. Use Check spam score below.', 'webinar-ignition' ),
		);
	}

	$score = (float) $score;

	// If the stored score was from a different sender email config, override to red (from name ignored).
	$score_stale = function_exists( 'wi_mail_tester_stored_sender_stale' )
		? wi_mail_tester_stored_sender_stale( $stored )
		: false;

	if ( $score_stale ) {
		$status = 'red';
	} else {
		$status = isset( $stored['row_status'] ) ? $stored['row_status'] : wi_mail_tester_score_status( $score );
	}
	$when_ts  = ! empty( $stored['measured_at'] ) ? (int) $stored['measured_at'] : ( ! empty( $stored['stored_at'] ) ? (int) $stored['stored_at'] : 0 );
	$when     = $when_ts ? WebinarignitionManager::webinarignition_human_time_diff( $when_ts, time() ) : '';
	$view_url = function_exists( 'wi_mail_tester_stored_view_url' ) ? wi_mail_tester_stored_view_url( $stored ) : '';

	/* translators: %.1f: spam score */
	$score_label = sprintf( __( 'Spam score: %.1f/10', 'webinar-ignition' ), $score );
	$msg         = $score_label;
	$message_html = esc_html( $score_label );

	if ( $score_stale ) {
		$stale_note   = __( 'Sender address has changed. Please run a new spam test.', 'webinar-ignition' );
		$msg          = $score_label . ' — ' . $stale_note;
		$message_html = esc_html( $score_label ) . ' <span style="color:#c00;font-weight:600;">' . esc_html( $stale_note ) . '</span>';
	}

	$tested_label = '';
	if ( $when ) {
		/* translators: %s: time since test */
		$tested_label = sprintf( __( 'tested %s ago', 'webinar-ignition' ), $when );
		if ( $view_url ) {
			$report_lbl = __( 'Open live report', 'webinar-ignition' );
			$linked     = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( $view_url ),
				esc_html( $report_lbl )
			);
			$msg          .= ' — ' . $report_lbl;
			$message_html .= ' — ' . $linked;
			if ( $when ) {
				$msg          .= ' — ' . $tested_label;
				$message_html .= ' — ' . esc_html( $tested_label );
			}
		} else {
			$msg          .= ' — ' . $tested_label;
			$message_html .= ' — ' . esc_html( $tested_label );
		}
	}

	$item = array(
		'key'          => 'spam_score',
		'status'       => $status,
		'message'      => $msg,
		'message_html' => $message_html,
		'value'        => $score,
		'score_label'  => $score_label,
	);
	if ( $view_url ) {
		$item['view_url'] = $view_url;
	}
	if ( $when ) {
		$item['tested_label'] = $tested_label;
	}
	if ( function_exists( 'wi_mail_tester_attempts_remaining' ) ) {
		$item['tests_remaining'] = wi_mail_tester_attempts_remaining( absint( $webinar_id ) );
	}
	if ( isset( $item['status'] ) && in_array( $item['status'], array( 'yellow', 'red' ), true ) && ! empty( $item['tests_remaining'] ) ) {
		$item['bad_score_steps'] = array(
			wi_i18n_admin_marketing( 'Test 1: Open the report and fix issues (SPF, DKIM, From address, content).' ),
			wi_i18n_admin_marketing( 'Test 2: Run again to verify your fixes worked.' ),
			wi_i18n_admin_marketing( 'Test 3: Reserve test — DNS changes can take a few hours. Tip: use this test later today.' ),
		);
	}
	return wi_preflight_tag_item( $item );
}


function wi_preflight_compute( $webinar_id, $force = false ) {
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		$meta = wi_preflight_mail_benchmark_ui_meta();
		return array(
			'overall'                           => 'red',
			'items'                             => array(),
			'score'                             => 0,
			'ts'                                => time(),
			'mail_benchmark_measured_at'        => $meta['measured_at'],
			'mail_benchmark_last_checked_human' => $meta['last_checked_human'],
		);
	}

	$webinar_data   = null;
	$locale_active  = false;
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
		if ( is_object( $webinar_data ) ) {
			WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $webinar_data );
			$locale_active = true;
		}
	}
	$locale_key = ( is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) )
		? WebinarignitionManager::webinarignition_get_admin_webinar_locale( $webinar_data )
		: '';
	$cache_key = 'wi_preflight_' . $wid . ( '' !== $locale_key ? '_' . sanitize_key( $locale_key ) : '' );

	try {
	$use_preflight_transient = (bool) apply_filters( 'wi_preflight_use_transient', false );
	if ( ! $force && $use_preflight_transient ) {
		$cached = get_transient( $cache_key );
		if ( false !== $cached && is_array( $cached ) ) {
			$meta = wi_preflight_mail_benchmark_ui_meta();
			$cached['mail_benchmark_measured_at']        = $meta['measured_at'];
			$cached['mail_benchmark_last_checked_human'] = $meta['last_checked_human'];
			if ( function_exists( 'wi_mail_health_confirm_meta' ) ) {
				$cached = array_merge( $cached, wi_mail_health_confirm_meta() );
			}
			return $cached;
		}
	}

	$items = array();

	$items[] = wi_preflight_tag_item( wi_preflight_item_plugin_version( (bool) $force ) );

	// P132: right under the version line, because it explains WHY the version cannot move.
	$wi_license_item = wi_preflight_item_license_updates();
	if ( ! empty( $wi_license_item ) ) {
		$items[] = wi_preflight_tag_item( $wi_license_item );
	}

	$participants = wi_preflight_get_participant_count( $wid );
	$items[] = wi_preflight_item_participants( $participants );

	$email_rate = wi_preflight_estimate_email_rate( (bool) $force );
	if ( $force && function_exists( 'wi_mail_throughput_run_ladder' ) ) {
		wi_mail_throughput_run_ladder( true );
	}
	$items[] = wi_preflight_item_email_rate( $email_rate, $participants );

	$items[] = wi_preflight_tag_item( wi_preflight_item_mail_sendability() );
	$items[] = wi_preflight_tag_item( wi_preflight_item_bounce_management() );
	$items[] = wi_preflight_tag_item( wi_preflight_item_eg_gmt_columns() );
	$items[] = wi_preflight_tag_item( wi_preflight_item_public_link_identity( $wid ) );

	if ( function_exists( 'wi_preflight_item_mail_server_cron' ) ) {
		$items[] = wi_preflight_item_mail_server_cron();
	} elseif ( function_exists( 'wi_preflight_item_mail_impulse' ) ) {
		$items[] = wi_preflight_item_mail_impulse();
	} elseif ( function_exists( 'wi_preflight_item_mail_cron' ) ) {
		$items[] = wi_preflight_item_mail_cron();
	}
	if ( function_exists( 'wi_preflight_item_mail_wi_scope' ) ) {
		$items[] = wi_preflight_item_mail_wi_scope();
	}
	if ( function_exists( 'wi_preflight_item_mail_failed_queue' ) ) {
		$items[] = wi_preflight_item_mail_failed_queue();
	}
	if ( function_exists( 'wi_preflight_item_upcoming_wi_mail_load' ) ) {
		$items[] = wi_preflight_item_upcoming_wi_mail_load();
	}
	if ( function_exists( 'wi_preflight_item_mail_throughput_tier' ) ) {
		$items[] = wi_preflight_item_mail_throughput_tier();
	}
	$items[] = wi_preflight_tag_item( wi_preflight_item_mail_sender() );
	$items[] = wi_preflight_item_spam_score( $wid );

	$items[] = wi_preflight_item_15min_reminder( $email_rate, $participants, $wid, $webinar_data );

	// Confirmation mail (email_signup) — above the reminder slots.
	$items[] = wi_preflight_tag_item( wi_preflight_item_confirmation_mail( $wid, $webinar_data ) );

	// #A1041 Draft mail pause: informational yellow row while unpublished (does not fail the gauge).
	if ( function_exists( 'wi_preflight_item_draft_mail_pause' ) ) {
		$wi_draft_pause_item = wi_preflight_item_draft_mail_pause( $webinar_data );
		if ( is_array( $wi_draft_pause_item ) ) {
			$items[] = wi_preflight_tag_item( $wi_draft_pause_item );
		}
	}

	if ( is_object( $webinar_data ) && function_exists( 'wi_mail_notif_heal_slot_delivery_records' ) ) {
		for ( $_wi_heal_slot = 1; $_wi_heal_slot <= 5; $_wi_heal_slot++ ) {
			$webinar_data = wi_mail_notif_heal_slot_delivery_records( $webinar_data, $_wi_heal_slot );
		}
	}

	// Reminder slots: wave delivery stats folded into Reminder #1 and #2 labels.
	$_wi_wave_day  = function_exists( 'wi_preflight_item_mail_wave' )
		? wi_preflight_item_mail_wave( $wid, $webinar_data, 1, 'day_before', '' )
		: null;
	$_wi_wave_hour = function_exists( 'wi_preflight_item_mail_wave' )
		? wi_preflight_item_mail_wave( $wid, $webinar_data, 2, 'hour_before', '' )
		: null;
	for ( $_wi_notif_slot_num = 1; $_wi_notif_slot_num <= 5; $_wi_notif_slot_num++ ) {
		$_wi_slot_label = function_exists( 'wi_mail_notif_accordion_meta' )
			? wi_mail_notif_accordion_meta( $webinar_data, $_wi_notif_slot_num )['title']
			/* translators: %d: reminder number */
			: sprintf( __( 'Reminder #%d', 'webinar-ignition' ), $_wi_notif_slot_num );
		$_wi_wave_info = '';
		if ( 1 === $_wi_notif_slot_num && is_array( $_wi_wave_day ) && ! empty( $_wi_wave_day['message'] ) ) {
			$_wi_wave_info = $_wi_wave_day['message'];
		} elseif ( 2 === $_wi_notif_slot_num && is_array( $_wi_wave_hour ) && ! empty( $_wi_wave_hour['message'] ) ) {
			$_wi_wave_info = $_wi_wave_hour['message'];
		}
		$items[] = wi_preflight_tag_item( wi_preflight_item_notification_slot( $wid, $webinar_data, $_wi_notif_slot_num, $_wi_slot_label, $_wi_wave_info ) );
	}

	$items[] = wi_preflight_item_node_health();

	$items[] = wi_preflight_item_server_capacity( $participants );

	$items[] = wi_preflight_item_server_env();

	$items[] = wi_preflight_item_memory_for_object_cache();

	$items[] = wi_preflight_item_utm_param_flow( $wid, (bool) $force );

	$items[] = wi_preflight_tag_item( wi_preflight_item_cache_scaling() );

	$litespeed_delay_item = wi_preflight_item_litespeed_js_delay();
	if ( is_array( $litespeed_delay_item ) ) {
		$items[] = wi_preflight_tag_item( $litespeed_delay_item );
	}

	// Cache and live-page rows: what a cached page costs, and whether the host can see the
	// difference. Each one answers a question the host cannot answer himself.
	foreach ( array( 'live_channel', 'grid_fragment', 'server_fallback', 'live_js', 'cache_purge', 'builder_index', 'prompter' ) as $wi_cache_row_key ) {
		$wi_cache_row_fn = 'wi_preflight_item_' . $wi_cache_row_key;
		if ( ! function_exists( $wi_cache_row_fn ) ) {
			continue;
		}
		$wi_cache_row = $wi_cache_row_fn();
		if ( is_array( $wi_cache_row ) ) {
			$items[] = wi_preflight_tag_item( $wi_cache_row );
		}
	}

	$items[] = wi_preflight_item_historical( $wid, $participants );

	$extra = (array) apply_filters( 'wi_preflight_extra_items', array(), $wid, $webinar_data );
	foreach ( $extra as $extra_item ) {
		if ( is_array( $extra_item ) && ! empty( $extra_item['key'] ) ) {
			$items[] = $extra_item;
		}
	}

	$items = wi_preflight_apply_groups( $items );

	// Gray out mail_system items when mail sendability is red (mail base not confirmed).
	$wi_mail_health_red = false;
	foreach ( $items as $wi_chk_item ) {
		if ( isset( $wi_chk_item['key'], $wi_chk_item['status'] ) && 'mail_sendability' === $wi_chk_item['key'] && 'red' === $wi_chk_item['status'] ) {
			$wi_mail_health_red = true;
			break;
		}
	}
	if ( $wi_mail_health_red ) {
		foreach ( $items as $wi_gi => $wi_gitem ) {
			if ( isset( $wi_gitem['group'], $wi_gitem['key'] ) && 'mail_system' === $wi_gitem['group'] && 'mail_sendability' !== $wi_gitem['key'] ) {
				$items[ $wi_gi ]['grayed'] = true;
			}
		}
	}
	$score = wi_preflight_score( $items, $wid );
	$overall = 100 === $score ? 'green' : ( $score >= 50 ? 'yellow' : 'red' );

	$meta = wi_preflight_mail_benchmark_ui_meta();

	$result = array(
		'overall'                           => $overall,
		'items'                             => $items,
		'score'                             => $score,
		'ts'                                => time(),
		'mail_benchmark_measured_at'        => $meta['measured_at'],
		'mail_benchmark_last_checked_human' => $meta['last_checked_human'],
	);

	if ( $use_preflight_transient ) {
		set_transient( $cache_key, $result, 5 * MINUTE_IN_SECONDS );
	}
	if ( function_exists( 'wi_mail_health_confirm_meta' ) ) {
		$result = array_merge( $result, wi_mail_health_confirm_meta() );
	}
	return $result;
	} finally {
		if ( $locale_active && is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
		}
	}
}

function wi_preflight_get_participant_count( $webinar_id ) {
	global $wpdb;
	$wid = absint( $webinar_id );
	if ( $wid < 1 ) {
		return 0;
	}
	$live_table = $wpdb->prefix . 'webinarignition_leads';
	$live       = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$live_table} WHERE app_id = %d",
			$wid
		)
	);
	$webinar_data = null;
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
	}
	if ( ! is_object( $webinar_data ) || ! function_exists( 'webinarignition_is_auto' ) || ! webinarignition_is_auto( $webinar_data ) ) {
		return $live;
	}
	$eg_table = $wpdb->prefix . 'webinarignition_leads_evergreen';
	$eg       = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM {$eg_table} WHERE app_id = %d",
			$wid
		)
	);
	return $live + $eg;
}

/**
 * Build one Readiness row for day-before or hour-before mail waves (live bulk or evergreen daily bucket).
 *
 * @param int         $webinar_id   Campaign ID.
 * @param object|null $webinar_data Webinar option object.
 * @param int         $num          Notification index 1 or 2.
 * @param string      $wave         day_before|hour_before (stats key).
 * @param string      $label        Short human label for the row.
 * @return array<string,mixed>
 */
function wi_preflight_item_mail_wave( $webinar_id, $webinar_data, $num, $wave, $label ) {
	$key = ( 'day_before' === $wave ) ? 'day_before_wave' : 'hour_before_wave';
	$prop = 'email_notiff_' . (int) $num;
	if ( ! is_object( $webinar_data ) || ! property_exists( $webinar_data, $prop ) || 'off' === (string) $webinar_data->$prop ) {
		return array(
			'key'     => $key,
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: notification label. */
				__( '%s is disabled. No bulk send for this slot.', 'webinar-ignition' ),
				$label
			),
			'value'   => 'off',
		);
	}
	if ( ! function_exists( 'wi_mail_wave_get_campaign_stats' ) ) {
		return array(
			'key'     => $key,
			'status'  => 'yellow',
			'message' => sprintf(
				/* translators: %s: notification label. */
				__( '%s: mail stats module not loaded.', 'webinar-ignition' ),
				$label
			),
			'value'   => 'missing',
		);
	}
	$stats = wi_mail_wave_get_campaign_stats( absint( $webinar_id ) );
	$is_auto = is_object( $webinar_data ) && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	$row     = null;
	if ( is_array( $stats ) ) {
		if ( $is_auto && ! empty( $stats['evergreen'][ $wave ] ) && is_array( $stats['evergreen'][ $wave ] ) ) {
			$row = $stats['evergreen'][ $wave ];
		} elseif ( ! $is_auto && ! empty( $stats['live'][ $wave ] ) && is_array( $stats['live'][ $wave ] ) ) {
			$row = $stats['live'][ $wave ];
		}
	}
	if ( ! is_array( $row ) ) {
		return array(
			'key'     => $key,
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: notification label. */
				__( '%s: no delivery recorded yet (appears after sent).', 'webinar-ignition' ),
				$label
			),
			'value'   => 'none',
		);
	}
	$ok    = isset( $row['sent_ok'] ) ? (int) $row['sent_ok'] : 0;
	$fail  = isset( $row['sent_fail'] ) ? (int) $row['sent_fail'] : 0;
	$ended = isset( $row['ended_unix'] ) ? (int) $row['ended_unix'] : 0;
	$dur   = isset( $row['duration_sec'] ) ? (float) $row['duration_sec'] : 0;
	$last  = isset( $row['last_error'] ) ? (string) $row['last_error'] : '';
	$age   = $ended > 0 ? ( time() - $ended ) : 0;
	$stale = ( ! $is_auto && $age > 14 * DAY_IN_SECONDS );

	$msg = sprintf(
		/* translators: 1: label, 2: ok count, 3: fail count. */
		__( '%1$s: %2$d sent ok, %3$d failed.', 'webinar-ignition' ),
		$label,
		$ok,
		$fail
	);
	if ( $dur > 0 && ! $is_auto ) {
		$msg .= ' ' . sprintf(
			/* translators: %s: formatted duration. */
			__( 'Bulk duration ~%s.', 'webinar-ignition' ),
			wi_preflight_format_duration( $dur )
		);
	}
	if ( $ended > 0 ) {
		$msg .= ' ' . sprintf(
			/* translators: %s: human time diff. */
			__( 'Last activity %s ago.', 'webinar-ignition' ),
			WebinarignitionManager::webinarignition_human_time_diff( $ended, time() )
		);
	}
	$details_lines = array();
	if ( $dur > 0 ) {
		$details_lines[] = sprintf( 'duration_sec: %.2f', $dur );
	}
	if ( isset( $row['source'] ) ) {
		$details_lines[] = 'source: ' . (string) $row['source'];
	}
	if ( isset( $row['bucket_day'] ) ) {
		$details_lines[] = 'bucket_day: ' . (string) $row['bucket_day'];
	}
	if ( '' !== $last ) {
		$details_lines[] = __( 'Last SMTP / mail error (sanitized):', 'webinar-ignition' ) . ' ' . $last;
	}
	$details = implode( "\n", $details_lines );

	$status = 'green';
	if ( $fail > 0 ) {
		$status = 'red';
		$msg   .= ' ' . __( 'Fix SMTP or switch to a transactional provider (SES, Postmark, MailHawk).', 'webinar-ignition' );
	} elseif ( $stale ) {
		$status = 'yellow';
		$msg   .= ' ' . __( 'Last recorded send is older than 14 days. Run another webinar or send a test campaign to refresh this signal.', 'webinar-ignition' );
	} elseif ( $ok < 1 && $fail < 1 ) {
		$status = 'yellow';
		$msg   .= ' ' . __( 'No successful sends logged yet for this wave.', 'webinar-ignition' );
	}

	$out = array(
		'key'     => $key,
		'status'  => $status,
		'message' => $msg,
		'value'   => $ok + $fail,
	);
	if ( '' !== $details ) {
		$out['details'] = $details;
	}
	return $out;
}

function wi_preflight_item_mail_wave_day_before( $webinar_id, $webinar_data ) {
	return wi_preflight_item_mail_wave(
		$webinar_id,
		$webinar_data,
		1,
		'day_before',
		__( 'Day-before email', 'webinar-ignition' )
	);
}

function wi_preflight_item_mail_wave_hour_before( $webinar_id, $webinar_data ) {
	return wi_preflight_item_mail_wave(
		$webinar_id,
		$webinar_data,
		2,
		'hour_before',
		__( 'Hour-before email', 'webinar-ignition' )
	);
}

function wi_preflight_item_participants( $count ) {
	$status = 'green';
	/* translators: %d: number of participants */
	$msg    = sprintf( __( '%d registered participants', 'webinar-ignition' ), $count );
	if ( $count > 600 ) {
		$status = 'yellow';
		$msg   .= ' — ' . __( 'high load expected, ensure Node relay is active', 'webinar-ignition' );
	}
	if ( $count > 1000 ) {
		$status = 'red';
		$msg   .= ' — ' . __( 'consider scaling server or using CDN/cache', 'webinar-ignition' );
	}
	return array( 'key' => 'participants', 'status' => $status, 'message' => $msg, 'value' => $count );
}

/**
 * Recipient for WI operator/diagnostic test mail (preflight benchmark, manual mail test, SMTP probe).
 *
 * Uses the logged-in site administrator's profile email when current_user_can( 'manage_options' )
 * is true and the address is valid. Otherwise falls back to get_option( 'admin_email' ) (WP-CLI, cron,
 * non-admin sessions, or missing user email).
 *
 * @return string
 */
function wi_preflight_benchmark_recipient_email() {
	$user = wp_get_current_user();
	if (
		$user instanceof WP_User
		&& $user->exists()
		&& current_user_can( 'manage_options' )
		&& is_email( $user->user_email )
	) {
		$email = (string) $user->user_email;
		return (string) apply_filters( 'wi_preflight_benchmark_recipient_email', $email, $user );
	}
	$fallback = (string) get_option( 'admin_email' );
	return (string) apply_filters( 'wi_preflight_benchmark_recipient_email', $fallback, $user );
}

/**
 * Site-wide email send rate (emails/sec) from one benchmark send, reused for all webinars until config changes or force.
 *
 * @param bool $force When true, send a new test email and overwrite the stored benchmark (e.g. Readiness Refresh).
 * @return float
 */
/**
 * Whether a mail speed benchmark has been measured at least once.
 *
 * @return bool
 */
function wi_preflight_mail_benchmark_measured() {
	$bench = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
	return is_array( $bench ) && ! empty( $bench['measured_at'] );
}

function wi_preflight_estimate_email_rate( $force = false ) {
	$fp_now = wi_preflight_mail_fingerprint();

	// One-time migration from legacy 10-minute transient (avoid duplicate test mail if benchmark already stored).
	$legacy = get_transient( 'wi_preflight_email_rate' );
	if ( false !== $legacy ) {
		delete_transient( 'wi_preflight_email_rate' );
		$existing = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
		if ( ! is_array( $existing ) || ! isset( $existing['measured_at'] ) ) {
			wi_preflight_store_mail_benchmark( (float) $legacy, $fp_now, time(), (float) $legacy > 0 );
		}
	}

	$bench = get_option( WI_PREFLIGHT_MAIL_BENCHMARK_OPTION, array() );
	if ( ! $force && is_array( $bench ) && isset( $bench['rate'] ) && isset( $bench['fingerprint'] )
		&& (string) $bench['fingerprint'] === $fp_now ) {
		return (float) $bench['rate'];
	}

	// Dashboard load: never send benchmark mail — only measure on explicit Refresh (force).
	if ( ! $force ) {
		return 0.0;
	}

	$start = microtime( true );
	$sent  = wp_mail(
		wi_preflight_benchmark_recipient_email(),
		'[WI Preflight] Email Rate Test — ' . gmdate( 'Y-m-d H:i:s' ),
		__( 'This is an automated test email from WebinarIgnition Preflight Check to measure your email sending speed. You can safely ignore this message.', 'webinar-ignition' ),
		function_exists( 'wi_mail_default_headers' ) ? wi_mail_default_headers() : array( 'Content-Type: text/plain; charset=UTF-8' )
	);
	$elapsed = microtime( true ) - $start;

	if ( function_exists( 'wi_mail_health_record_send_timing' ) ) {
		wi_mail_health_record_send_timing( $elapsed );
	}

	if ( ! $sent || $elapsed < 0.001 ) {
		if ( $force && function_exists( 'wi_mail_health_mark_delivery_failed' ) ) {
			wi_mail_health_mark_delivery_failed(
				wi_i18n_admin_marketing( 'Mail sending failed on Readiness refresh — your server could not send the benchmark test email. Install SureMail (or another SMTP plugin) and connect real SMTP before webinar reminders go out.' )
			);
		}
		wi_preflight_store_mail_benchmark( 0.0, $fp_now, time(), false );
		return 0.0;
	}

	$rate = 1.0 / $elapsed;
	wi_preflight_store_mail_benchmark( $rate, $fp_now, time(), true );
	return $rate;
}

function wi_preflight_item_email_rate( $rate, $participants ) {
	if ( $rate <= 0 ) {
		if ( ! wi_preflight_mail_benchmark_measured() ) {
			return array(
				'key'     => 'email_rate',
				'status'  => 'red',
				'message' => wi_i18n_admin_marketing( 'Email speed not measured — click Refresh to run a one-time test.' ),
				'value'   => 0,
			);
		}
		return array(
			'key'     => 'email_rate',
			'status'  => 'red',
			'message' => __( 'Email sending failed on the last Readiness refresh. Check SMTP configuration.', 'webinar-ignition' ),
			'value'   => 0,
		);
	}

	$time_for_all = $participants > 0 ? $participants / $rate : 0;
	$status = 'green';
	$msg = sprintf(
		/* translators: %1$.1f: emails per second, %2$d: number of participants, %3$s: time estimate */
		__( '%1$.1f emails/sec. All %2$d participants notified in ~%3$s', 'webinar-ignition' ),
		$rate,
		$participants,
		wi_preflight_format_duration( $time_for_all )
	);

	if ( $time_for_all > 600 ) {
		$status = 'yellow';
		$msg .= ' — ' . wi_i18n_admin_marketing( 'consider a faster mail service for large audiences' );
	}
	if ( $time_for_all > 900 ) {
		$status = 'red';
		$msg .= ' — ' . wi_i18n_admin_marketing( 'recommend MailHawk, Postmark, or Amazon SES' );
	}

	return array( 'key' => 'email_rate', 'status' => $status, 'message' => $msg, 'value' => round( $rate, 2 ) );
}

function wi_preflight_item_15min_reminder( $email_rate, $participants, $webinar_id, $webinar_data ) {
	$enabled = is_object( $webinar_data ) && property_exists( $webinar_data, 'email_notiff_3' )
		&& 'on' === (string) $webinar_data->email_notiff_3;

	if ( ! $enabled ) {
		return array(
			'key'     => '15min_reminder',
			'status'  => 'green',
			'message' => __( '15-min reminder is disabled, no timing concern', 'webinar-ignition' ),
			'value'   => 'off',
		);
	}

	if ( $email_rate <= 0 ) {
		if ( ! wi_preflight_mail_benchmark_measured() ) {
			return array(
				'key'     => '15min_reminder',
				'status'  => 'yellow',
				'message' => wi_i18n_admin_marketing( '15-min reminder enabled — email speed not measured yet. Click Refresh to measure.' ),
				'value'   => 'unmeasured',
			);
		}
		return array(
			'key'     => '15min_reminder',
			'status'  => 'red',
			'message' => __( '15-min reminder enabled but email sending is broken', 'webinar-ignition' ),
			'value'   => 'broken',
		);
	}

	$time_needed = $participants > 0 ? $participants / $email_rate : 0;
	$fits = $time_needed <= 840;

	if ( $fits ) {
		return array(
			'key'     => '15min_reminder',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %1$d: email count, %2$s: time estimate */
				__( '15-min reminder: all %1$d emails sent in ~%2$s, fits within window', 'webinar-ignition' ),
				$participants,
				wi_preflight_format_duration( $time_needed )
			),
			'value'   => 'ok',
		);
	}

	if ( apply_filters( 'wi_preflight_auto_disable_15min', true ) ) {
		$campaign = get_option( 'webinarignition_campaign_' . $webinar_id );
		if ( is_object( $campaign ) ) {
			$campaign->email_notiff_3 = 'off';
			update_option( 'webinarignition_campaign_' . $webinar_id, $campaign );
		}
	}

	return array(
		'key'     => '15min_reminder',
		'status'  => 'red',
		'message' => sprintf(
			/* translators: %1$d: email count, %2$s: time estimate */
			__( '15-min reminder auto-disabled: sending %1$d emails would take ~%2$s (exceeds 14-min window). Use MailHawk/Postmark/SES for faster delivery.', 'webinar-ignition' ),
			$participants,
			wi_preflight_format_duration( $time_needed )
		),
		'value'   => 'auto_disabled',
		'action'  => wi_i18n_admin_marketing( 'Switch to a mass-mail service like MailHawk, Postmark, or Amazon SES for reliable delivery at scale.' ),
	);
}

function wi_preflight_item_node_health() {
	if ( ! function_exists( 'wi_node_get_base_url' ) || ! function_exists( 'wi_node_third_party_enabled' ) ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'yellow',
			'message' => __( 'Node relay module not loaded', 'webinar-ignition' ),
			'value'   => 'missing',
		);
	}

	if ( ! wi_node_third_party_enabled() ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'yellow',
			'message' => __( 'Node relay disabled. WordPress polling only (higher server load at scale)', 'webinar-ignition' ),
			'value'   => 'disabled',
			'details' => __( 'Live webinars need Node for real-time chat and master switch.', 'webinar-ignition' ),
		);
	}

	$response = function_exists( 'wi_node_remote_health_get' )
		? wi_node_remote_health_get( 5 )
		: wp_remote_get( wi_node_get_base_url() . '/health', array( 'timeout' => 5 ) );

	if ( is_wp_error( $response ) ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'red',
			/* translators: %s: error message */
			'message' => sprintf( __( 'Node relay unreachable: %s', 'webinar-ignition' ), $response->get_error_message() ),
			'value'   => 'unreachable',
			'details' => __( 'Live webinars need Node for real-time. Check relay URL and firewall.', 'webinar-ignition' ),
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( 200 !== $code ) {
		return array(
			'key'     => 'node_relay',
			'status'  => 'red',
			/* translators: %d: HTTP status code */
			'message' => sprintf( __( 'Node relay returned HTTP %d', 'webinar-ignition' ), $code ),
			'value'   => 'error',
			'details' => __( 'Live webinars need Node for real-time. Check relay URL and firewall.', 'webinar-ignition' ),
		);
	}

	return array(
		'key'     => 'node_relay',
		'status'  => 'green',
		'message' => __( 'Node relay is healthy, real-time updates active', 'webinar-ignition' ),
		'value'   => 'ok',
		'details' => __( 'Live infrastructure: chat, Q&A, and master switch use Node when enabled.', 'webinar-ignition' ),
	);
}

/**
 * Parse a PHP ini memory value ('256M', '1G', '-1' = unlimited) into bytes.
 *
 * Reuses the sibling hosting-capacity parser when it is loaded; the small
 * inline parse below is only a fallback so this row never depends on file
 * include order.
 *
 * @param string $val Raw ini value.
 * @return int Bytes, or -1 for unlimited / undetermined.
 */
function wi_preflight_server_env_parse_bytes( $val ) {
	if ( function_exists( 'wi_preflight_hosting_parse_bytes' ) ) {
		return (int) wi_preflight_hosting_parse_bytes( $val );
	}
	$val = trim( (string) $val );
	if ( '' === $val || '-1' === $val || '0' === $val ) {
		return -1;
	}
	$last = strtolower( substr( $val, -1 ) );
	$num  = (float) $val;
	switch ( $last ) {
		case 'g':
			$num *= 1024 * 1024 * 1024;
			break;
		case 'm':
			$num *= 1024 * 1024;
			break;
		case 'k':
			$num *= 1024;
			break;
	}
	return (int) $num;
}

/**
 * Detect the host environment facts for the "Server environment" preflight row.
 *
 * Reads CPU cores and total memory from /proc (no shell_exec, silent reads),
 * the PHP memory limit, max execution time, the measured request speed and
 * whether WP-Cron is disabled. Defensive: never throws. Values that cannot be
 * measured stay null/0 — we never invent a number (no fabricated "1 core", no
 * default requests-per-second), so unknown capacity is never judged.
 *
 * @return array{cores:int|null,mem_total_mb:int,memory_limit_mb:int,max_exec_sec:int,rps:int|null,wp_cron_disabled:bool}
 */
function wi_preflight_detect_server_env() {
	// CPU cores: known only when /proc/cpuinfo is actually readable on a
	// non-Windows box. Windows, managed hosts, containers and open_basedir
	// restrictions leave it null — never an invented "1 core".
	$cores = null;
	if ( 'Windows' !== PHP_OS_FAMILY ) {
		$cpuinfo = @file_get_contents( '/proc/cpuinfo' );
		if ( is_string( $cpuinfo ) && '' !== $cpuinfo ) {
			$matches = array();
			if ( preg_match_all( '/^processor\s*:/m', $cpuinfo, $matches ) > 0 ) {
				$count = count( $matches[0] );
				if ( $count >= 1 ) {
					$cores = $count;
				}
			}
		}
	}

	$mem_total_mb = 0;
	if ( 'Windows' !== PHP_OS_FAMILY ) {
		$meminfo = @file_get_contents( '/proc/meminfo' );
		if ( is_string( $meminfo ) && preg_match( '/^MemTotal:\s+(\d+)\s*kB/m', $meminfo, $m ) ) {
			$mem_total_mb = (int) round( (int) $m[1] / 1024 );
		}
	}

	$raw_mem = (string) ini_get( 'memory_limit' );
	if ( '' !== $raw_mem ) {
		$mem_bytes = wi_preflight_server_env_parse_bytes( $raw_mem );
		// -1 = unlimited, positive = MB, 0 = not determinable.
		$memory_limit_mb = ( $mem_bytes > 0 ) ? (int) round( $mem_bytes / 1048576 ) : $mem_bytes;
	} else {
		$memory_limit_mb = 0;
	}

	$max_exec_sec = (int) ini_get( 'max_execution_time' );
	if ( $max_exec_sec < 0 ) {
		$max_exec_sec = 0;
	}

	// Requests per second: only a value measured from real benchmark history is
	// a fact. The estimate helper falls back to a default of 5 when there is no
	// history yet — that default is an invention, not a measurement — so with no
	// usable history we stay at null instead.
	$rps = null;
	if ( function_exists( 'wi_preflight_hosting_bench_stats' ) && function_exists( 'wi_preflight_hosting_estimate_rps' ) ) {
		$history = defined( 'WI_PREFLIGHT_HOSTING_HISTORY_OPTION' ) ? get_option( WI_PREFLIGHT_HOSTING_HISTORY_OPTION, array() ) : array();
		$stats   = wi_preflight_hosting_bench_stats( is_array( $history ) ? $history : array() );
		if ( is_array( $stats ) ) {
			$rps = (int) wi_preflight_hosting_estimate_rps();
		}
	}

	$wp_cron_disabled = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;

	return array(
		'cores'            => $cores,
		'mem_total_mb'     => $mem_total_mb,
		'memory_limit_mb'  => $memory_limit_mb,
		'max_exec_sec'     => $max_exec_sec,
		'rps'              => $rps,
		'wp_cron_disabled' => $wp_cron_disabled,
	);
}

function wi_preflight_item_server_env() {
	$env     = wi_preflight_detect_server_env();
	$cores   = $env['cores'];
	$rps     = $env['rps'];
	$mem_lim = $env['memory_limit_mb'];
	$mem_tot = $env['mem_total_mb'];

	// Facts line: only known values. Never "unknown" as a number, never an
	// invented core count or requests-per-second.
	$fact_parts = array();
	if ( null !== $cores ) {
		/* translators: %d: number of CPU cores */
		$fact_parts[] = sprintf( _n( '%d CPU core', '%d CPU cores', $cores, 'webinar-ignition' ), $cores );
	}
	if ( $mem_lim < 0 ) {
		$fact_parts[] = __( 'unlimited PHP memory', 'webinar-ignition' );
	} elseif ( 0 === $mem_lim ) {
		$fact_parts[] = __( 'PHP memory unknown', 'webinar-ignition' );
	} else {
		/* translators: %d: PHP memory limit in megabytes */
		$fact_parts[] = sprintf( __( '%d MB PHP memory', 'webinar-ignition' ), $mem_lim );
	}
	if ( null !== $rps ) {
		/* translators: %d: requests per second */
		$fact_parts[] = sprintf( __( 'about %d requests/second', 'webinar-ignition' ), $rps );
	}

	if ( empty( $fact_parts ) ) {
		$facts = __( 'Could not measure your server\'s speed automatically.', 'webinar-ignition' );
		$value = __( 'not measured', 'webinar-ignition' );
	} else {
		/* translators: %s: separator-joined list of known facts */
		$facts = sprintf( __( 'Facts: %s.', 'webinar-ignition' ), implode( ' · ', $fact_parts ) );
		$value = implode( ', ', $fact_parts );
	}

	$status  = 'green';
	$reasons = array();

	if ( $mem_lim > 0 && $mem_lim < 96 ) {
		$status = 'red';
		/* translators: %d: PHP memory limit in megabytes */
		$reasons[] = sprintf( __( 'Your host allows only %d MB of memory per request — generated pages and emails can crash mid-way.', 'webinar-ignition' ), $mem_lim );
	}
	if ( $env['max_exec_sec'] > 0 && $env['max_exec_sec'] < 10 ) {
		$status = 'red';
		/* translators: %d: max execution time in seconds */
		$reasons[] = sprintf( __( 'Your host allows only %d seconds per request — longer tasks are cut off before they finish.', 'webinar-ignition' ), $env['max_exec_sec'] );
	}
	if ( $env['wp_cron_disabled'] && null !== $rps && $rps < 1 ) {
		$status    = 'red';
		$reasons[] = __( 'Background jobs are switched off and the server is too slow to compensate.', 'webinar-ignition' );
	}

	// Colour decision on known values only. Unknown cores/rps/memory trigger
	// nothing — no yellow recommendation from "we could not measure".
	if ( 'green' === $status ) {
		if ( ( null !== $cores && $cores <= 1 )
			|| ( $mem_lim > 0 && $mem_lim <= 256 )
			|| ( null !== $rps && $rps > 0 && $rps < 8 )
			|| ( $mem_tot > 0 && $mem_tot < 1536 ) ) {
			$status = 'yellow';
		}
	}

	// Nothing measurable at all: stay green with a neutral message and tell the
	// admin how to check himself — never a yellow recommendation from unknown.
	$nothing_known = ( null === $cores && null === $rps && 0 === $mem_lim && 0 === $mem_tot );

	if ( $nothing_known && 'green' === $status ) {
		$message = $facts;
		$details = $message . "\n" . __( 'If pages and the AI build feel slow, ask your host how many CPU cores and how much memory your plan has — a regular managed plan with 2+ cores and 512 MB is enough.', 'webinar-ignition' );
	} else {
		switch ( $status ) {
			case 'red':
				$message = __( 'Your server is too limited — WebinarIgnition can fail here.', 'webinar-ignition' );
				break;
			case 'yellow':
				$message = __( 'Your server is entry-level — the slow moments you notice are your hosting, not WebinarIgnition.', 'webinar-ignition' );
				break;
			default:
				$message = __( 'This server is solid for WebinarIgnition.', 'webinar-ignition' );
		}

		$details = $facts;
		if ( 'red' === $status ) {
			if ( ! empty( $reasons ) ) {
				$details .= "\n" . implode( "\n", $reasons );
			}
			$details .= "\n" . __( 'Fix: raise the PHP memory limit to at least 256 MB (ask your host) or move to a managed WordPress host — WebinarIgnition itself is fine.', 'webinar-ignition' );
		} elseif ( 'yellow' === $status ) {
			$details .= "\n" . __( 'Where you feel it: building a webinar with AI takes minutes instead of seconds, saving pages feels slower, and scheduled reminder emails can run a little late.', 'webinar-ignition' );
			$details .= "\n" . __( 'Your participants feel it too: the registration page loads slower, the confirmation email arrives later, and at peak moments the live room can lag.', 'webinar-ignition' );
			$details .= "\n" . __( 'Fix: move to a regular managed WordPress host with at least 2 CPU cores and 512 MB of memory — this entry-level server is the bottleneck, not the plugin.', 'webinar-ignition' );
			$details .= "\n" . __( 'Good news: everything still works here, it just takes longer.', 'webinar-ignition' );
		} else {
			$details .= "\n" . __( 'Caveat: at very high numbers of simultaneous participants every server reaches its limits — WebinarIgnition offloads the heavy live traffic to its own relay so a normal webinar runs fine here.', 'webinar-ignition' );
		}
	}

	return array(
		'key'     => 'server_env_speed',
		'status'  => $status,
		'message' => $message,
		'details' => $details,
		'value'   => $value,
	);
}

function wi_preflight_item_server_capacity( $participants ) {
	// #A-hosting-perf: default comes from this site's own measured PHP+DB round trip
	// (wi-preflight-hosting-capacity.php) instead of a fixed guess; still overridable.
	$measured_rps_default = function_exists( 'wi_preflight_hosting_estimate_rps' ) ? wi_preflight_hosting_estimate_rps() : 5;
	$server_rps = (int) apply_filters( 'wi_server_capacity_rps', $measured_rps_default );
	$needed_rps = $participants > 0 ? $participants / 30.0 : 0;

	if ( function_exists( 'wi_node_third_party_enabled' ) && wi_node_third_party_enabled() ) {
		return array(
			'key'     => 'server_capacity',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %d: number of participants */
				__( 'With Node relay active: near-zero WP polling load for %d participants', 'webinar-ignition' ),
				$participants
			),
			'value'   => 'node_active',
		);
	}

	$status = 'green';
	$msg = sprintf(
		/* translators: %1$d: requests per second, %2$d: number of participants, %3$.1f: needed requests per second */
		__( 'Server capacity: ~%1$d req/s, needed for %2$d participants: ~%3$.1f req/s', 'webinar-ignition' ),
		$server_rps,
		$participants,
		$needed_rps
	);

	if ( $needed_rps > $server_rps * 0.7 ) {
		$status = 'yellow';
		$msg .= ' — ' . __( 'approaching server limit', 'webinar-ignition' );
	}
	if ( $needed_rps > $server_rps ) {
		$status = 'red';
		$msg .= ' — ' . __( 'server will be overloaded, enable Node relay or upgrade server', 'webinar-ignition' );
	}

	return array( 'key' => 'server_capacity', 'status' => $status, 'message' => $msg, 'value' => round( $needed_rps, 1 ) );
}

/**
 * Detect an active full-page cache plugin (page caching, not JS optimizers).
 *
 * @return array{found:bool,label:string,slug:string}
 */
function wi_preflight_detect_page_cache_plugin() {
	$map = array(
		'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
		'wp-rocket/wp-rocket.php'             => 'WP Rocket',
		'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
		'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
		'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
		'cache-enabler/cache-enabler.php'     => 'Cache Enabler',
		'breeze/breeze.php'                   => 'Breeze',
		'sg-cachepress/sg-cachepress.php'     => 'SiteGround Optimizer',
		'nitropack/main.php'                  => 'NitroPack',
		'wp-optimize/wp-optimize.php'         => 'WP-Optimize',
	);
	foreach ( $map as $slug => $label ) {
		if ( wi_preflight_plugin_active_by_slug( array( $slug ) ) ) {
			return array(
				'found' => true,
				'label' => $label,
				'slug'  => $slug,
			);
		}
	}
	return array(
		'found' => false,
		'label' => '',
		'slug'  => '',
	);
}

/**
 * Detect every active full-page cache plugin, not just the first match.
 *
 * Two full-page cache plugins active at the same time can fight over the
 * shared wp-content/advanced-cache.php drop-in — deactivating one while the
 * other is still active can delete that file and leave both plugins serving
 * no cache at all until an admin notices and re-saves one of them. This is
 * a distinct, more serious condition than "no cache plugin" or "one cache
 * plugin", so it gets its own detector and its own red preflight row.
 *
 * @return array<int,array{label:string,slug:string}>
 */
function wi_preflight_detect_all_active_page_cache_plugins() {
	$map = array(
		'litespeed-cache/litespeed-cache.php' => 'LiteSpeed Cache',
		'wp-rocket/wp-rocket.php'             => 'WP Rocket',
		'w3-total-cache/w3-total-cache.php'   => 'W3 Total Cache',
		'wp-super-cache/wp-cache.php'         => 'WP Super Cache',
		'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
		'cache-enabler/cache-enabler.php'     => 'Cache Enabler',
		'breeze/breeze.php'                   => 'Breeze',
		'sg-cachepress/sg-cachepress.php'     => 'SiteGround Optimizer',
		'nitropack/main.php'                  => 'NitroPack',
		'wp-optimize/wp-optimize.php'         => 'WP-Optimize',
	);
	$active = array();
	foreach ( $map as $slug => $label ) {
		if ( wi_preflight_plugin_active_by_slug( array( $slug ) ) ) {
			$active[] = array( 'label' => $label, 'slug' => $slug );
		}
	}
	return $active;
}

/**
 * Best-effort web server stack for page-cache plugin recommendations.
 *
 * LiteSpeed Cache is tuned for LiteSpeed/OpenLiteSpeed; other stacks get a
 * broadly compatible plugin suggestion (WP Fastest Cache).
 *
 * @return string litespeed|iis|generic
 */
function wi_preflight_detect_web_server_stack() {
	$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( (string) wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
	if ( '' !== $software ) {
		if ( false !== strpos( $software, 'litespeed' ) || false !== strpos( $software, 'openlitespeed' ) ) {
			return 'litespeed';
		}
		if ( false !== strpos( $software, 'microsoft-iis' ) || preg_match( '/\biis\b/', $software ) ) {
			return 'iis';
		}
	}
	foreach ( array( 'X-LSCACHE', 'HTTP_X_LSCACHE' ) as $header ) {
		if ( ! empty( $_SERVER[ $header ] ) ) {
			return 'litespeed';
		}
	}
	return 'generic';
}

/**
 * Recommended free page-cache plugin for this server stack.
 *
 * @return array{slug:string,name:string,install_search:string,wporg_url:string}
 */
function wi_preflight_recommend_page_cache_plugin() {
	if ( 'litespeed' === wi_preflight_detect_web_server_stack() ) {
		return array(
			'slug'           => 'litespeed-cache/litespeed-cache.php',
			'name'           => 'LiteSpeed Cache',
			'install_search' => 'litespeed cache',
			'wporg_url'      => 'https://wordpress.org/plugins/litespeed-cache/',
		);
	}
	return array(
		'slug'           => 'wp-fastest-cache/wpFastestCache.php',
		'name'           => 'WP Fastest Cache',
		'install_search' => 'wp fastest cache',
		'wporg_url'      => 'https://wordpress.org/plugins/wp-fastest-cache/',
	);
}

/**
 * Preflight row: page-cache scaling status. Positive when a cache plugin is
 * active (WebinarIgnition is cache-friendly — good for large audiences); yellow
 * advisory when none is found (does not reduce readiness score); red when two
 * or more full-page cache plugins are active at once, since they can delete
 * each other's shared advanced-cache.php drop-in and leave the site without
 * any cache until an admin notices.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_cache_scaling() {
	$active_cache_plugins = wi_preflight_detect_all_active_page_cache_plugins();
	if ( count( $active_cache_plugins ) >= 2 ) {
		$labels = wp_list_pluck( $active_cache_plugins, 'label' );
		return array(
			'key'     => 'cache_scaling',
			'status'  => 'red',
			'message' => sprintf(
				/* translators: %s: comma-separated list of active page cache plugin names */
				wi_i18n_admin_marketing( 'Two full-page cache plugins are active at the same time (%s). They can overwrite or delete each other\'s shared cache file, and the site can end up with no working cache until someone notices. Please deactivate all but one page cache plugin.' ),
				implode( ', ', $labels )
			),
			'value'   => implode( ', ', $labels ),
		);
	}

	$detected = wi_preflight_detect_page_cache_plugin();

	if ( ! empty( $detected['found'] ) ) {
		return array(
			'key'     => 'cache_scaling',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: page cache plugin name */
				wi_i18n_admin_marketing( 'Page cache active (%s). WebinarIgnition registration and grid pages are cache-friendly, so hundreds to thousands of visitors can open them with almost no server load. Personalized pages (thank-you, live room, replay) and returning participants bypass the cache automatically, and the page cache is refreshed for you whenever you change a webinar\'s date, time, timezone, or status.' ),
				$detected['label']
			),
			'value'   => $detected['label'],
		);
	}

	$rec = wi_preflight_recommend_page_cache_plugin();
	$stack = wi_preflight_detect_web_server_stack();
	if ( 'litespeed' === $stack ) {
		$message = wi_i18n_admin_marketing( 'No full-page cache plugin detected. WebinarIgnition runs fine without one today. Your server uses LiteSpeed — for larger audiences or modest hosting, LiteSpeed Cache keeps registration and grid pages fast under load, and WebinarIgnition is built to work with it safely.' );
	} elseif ( 'iis' === $stack ) {
		$message = wi_i18n_admin_marketing( 'No full-page cache plugin detected. WebinarIgnition runs fine without one today. On IIS hosting, a full-page cache helps when more people register at once — WP Fastest Cache is a widely compatible free option, and WebinarIgnition is built to work with it safely.' );
	} else {
		$message = wi_i18n_admin_marketing( 'No full-page cache plugin detected. WebinarIgnition runs fine without one today. If your audience grows or your host is modest, a full-page cache keeps registration and grid pages fast under load — WP Fastest Cache is a widely compatible free option, and WebinarIgnition is built to work with it safely.' );
	}
	$install_url = admin_url( 'plugin-install.php?s=' . rawurlencode( $rec['install_search'] ) . '&tab=search&type=term' );

	return array(
		'key'            => 'cache_scaling',
		'status'         => 'yellow',
		'message'        => $message,
		'value'          => 'none',
		'action_url'     => $install_url,
		'action_label'   => sprintf(
			/* translators: %s: page cache plugin name */
			__( 'Install %s (free)', 'webinar-ignition' ),
			$rec['name']
		),
		'action_url_2'   => $rec['wporg_url'],
		'action_label_2' => sprintf(
			/* translators: %s: page cache plugin name */
			__( '%s on WordPress.org', 'webinar-ignition' ),
			$rec['name']
		),
	);
}

/**
 * Preflight row: PHP memory limit vs. an active object cache.
 *
 * Measured case (2026-10-05, Cloudways QA): with WooCommerce plus an external object-cache
 * drop-in (Redis/Breeze), a 256 MB `WP_MEMORY_LIMIT` let requests die with
 * "Allowed memory size of 268435456 bytes exhausted" inside the object-cache drop-in. The
 * symptom only shows as a half-finished action (a checkout/opt-in request that never
 * completes), which is far harder to trace than a plain crash. This row names the combination
 * before it bites.
 *
 * Advisory (yellow), never blocks readiness. Silent when there is no external object cache,
 * when memory is unlimited, or when the limit is comfortably high.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_memory_for_object_cache() {
	$env      = wi_preflight_detect_server_env();
	$mem_mb   = (int) $env['memory_limit_mb'];
	$objcache = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
	$woo      = wi_preflight_plugin_active_by_slug( array( 'woocommerce/woocommerce.php' ) );

	// Unknown (0) memory: 0 = not measurable; -1 = unlimited (never a risk). Stay quiet —
	// never claim a memory state we did not measure (same rule as wi_preflight_item_server_env()).
	if ( $mem_mb <= 0 ) {
		return array(
			'key'     => 'memory_object_cache',
			'status'  => 'green',
			'message' => __( 'PHP memory is not limited (or could not be measured) — no memory risk here.', 'webinar-ignition' ),
			'value'   => ( $mem_mb < 0 ? 'unlimited' : 'unknown' ),
		);
	}

	// No external object cache: nothing to warn about. This row only exists for the measured
	// combination (object cache + low memory); the memory limit itself is judged by the
	// "Server environment" row, so we make no claim about it here.
	if ( ! $objcache ) {
		return array(
			'key'     => 'memory_object_cache',
			'status'  => 'green',
			'message' => __( 'No external object cache in use — this memory check does not apply.', 'webinar-ignition' ),
			'value'   => 'no_object_cache',
		);
	}

	// Object cache active. Warn only below the measured crash zone; above it, stay green
	// without repeating the memory judgement (the "Server environment" row already does that).
	$risk = ( $mem_mb < 256 ) || ( $mem_mb < 384 && $woo );
	if ( ! $risk ) {
		return array(
			'key'     => 'memory_object_cache',
			'status'  => 'green',
			'message' => __( 'Object cache active with enough PHP memory — no memory risk.', 'webinar-ignition' ),
			'value'   => 'object_cache_memory_ok',
		);
	}

	return array(
		'key'     => 'memory_object_cache',
		'status'  => 'yellow',
		'message' => sprintf(
			/* translators: %d: PHP memory limit in megabytes */
			wi_i18n_admin_marketing( 'An object cache is active and PHP is limited to %d MB per request. In this combination a request can run out of memory and stop half-way — a checkout or confirmation step can end without finishing, while everything looks normal afterwards. Raise the PHP memory limit to at least 512 MB (or switch the object cache off).' ),
			$mem_mb
		),
		'value'   => $mem_mb . 'MB',
	);
}

/**
 * Preflight row: LiteSpeed "Delay JS" advisory (yellow, never blocks readiness).
 *
 * LiteSpeed Cache can delay all JS until the first user interaction. That would
 * leave the registration button, countdown and live CTAs dead for several
 * seconds for real participants. WebinarIgnition automatically excludes its
 * participant scripts from LiteSpeed delay/defer/combine (see wi-cache-compat.php).
 * This row only reminds the host to verify on a real registration page.
 *
 * Returns null on non-LiteSpeed stacks so the row simply does not appear.
 *
 * @return array<string,mixed>|null
 */
function wi_preflight_item_litespeed_js_delay() {
	$litespeed_active = wi_preflight_plugin_active_by_slug( array( 'litespeed-cache/litespeed-cache.php' ) )
		|| 'litespeed' === wi_preflight_detect_web_server_stack();

	if ( ! $litespeed_active ) {
		return null;
	}

	return array(
		'key'     => 'litespeed_js_delay',
		'status'  => 'yellow',
		'message' => __( 'LiteSpeed detected. If "Delay JS Until User Interaction" is on, WebinarIgnition automatically keeps its participant scripts (registration button, countdown, live CTAs) out of the delay so they work immediately. Please open a real registration page and confirm the register button and countdown respond right away.', 'webinar-ignition' ),
		'value'   => 'auto_excluded',
	);
}

/**
 * Preflight row: is the live channel reachable?
 *
 * The row answers one question the host cannot answer himself: does his host serve a JSON file
 * from uploads? If yes, a cached page corrects its own date, time, countdown and guest button
 * with no PHP. If no, the REST fallback answers the same bytes but costs one WordPress start per
 * visitor who needs fresh data.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_live_channel() {
	if ( ! function_exists( 'wi_live_channel_probe' ) ) {
		return array(
			'key'     => 'live_channel',
			'status'  => 'yellow',
			'message' => __( 'The live data module is not loaded. A cached page keeps the date, time and countdown from the moment it was written.', 'webinar-ignition' ),
			'value'   => 'missing',
		);
	}

	$probe = wi_live_channel_probe();

	if ( ! empty( $probe['static'] ) ) {
		return array(
			'key'     => 'live_channel',
			'status'  => 'green',
			'message' => __( 'Live data is served as a static file. A cached registration page or grid shows the current date, time, timezone, countdown and guest button on the first view, without a single PHP request. The file is rewritten whenever you save a webinar.', 'webinar-ignition' ),
			'value'   => 'static',
		);
	}

	if ( ! empty( $probe['rest'] ) ) {
		return array(
			'key'     => 'live_channel',
			'status'  => 'yellow',
			'message' => __( 'Your host does not serve files from the uploads folder, so live data comes through the REST route. It is correct, but each visitor who needs fresh data costs one PHP request. Ask your host to allow .json files in wp-content/uploads, then check this row again.', 'webinar-ignition' ),
			'value'   => 'rest',
		);
	}

	if ( ! empty( $probe['loopback'] ) ) {
		return array(
			'key'     => 'live_channel',
			'status'  => 'yellow',
			'message' => __( 'Your server does not answer requests to its own address, so this check cannot measure the live data from here. Open one registration page in a private window and look at the date and the countdown: if they are right, the channel works.', 'webinar-ignition' ),
			'value'   => 'unmeasured',
		);
	}

	return array(
		'key'     => 'live_channel',
		'status'  => 'red',
		'message' => __( 'Neither the static file nor the REST route answered. A cached page keeps the date, time and countdown from the moment it was written: a moved webinar stays invisible until the page cache is cleared. Check that wp-content/uploads is writable and reachable, then reload this page.', 'webinar-ignition' ),
		'value'   => 'unreachable',
	);
}

/**
 * Preflight row: a cached grid page adds and removes cards without a purge.
 *
 * The data file can only patch a card that is already on the page. A campaign created after
 * the page was cached has no card there, and a deleted one leaves a card that still links
 * somewhere. The fragment answers both; this row says whether the pages have one.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_grid_fragment() {
	if ( ! function_exists( 'wi_live_channel_grid_pages' ) || ! function_exists( 'wi_live_channel_read_manifest' ) ) {
		return array(
			'key'     => 'grid_fragment',
			'status'  => 'yellow',
			'message' => __( 'The live data module is not loaded, so a cached grid page keeps the cards it had when it was written: a new webinar does not appear and a deleted one stays clickable until the cache is cleared.', 'webinar-ignition' ),
			'value'   => 'missing',
		);
	}

	$pages = wi_live_channel_grid_pages();
	if ( empty( $pages ) ) {
		return array(
			'key'     => 'grid_fragment',
			'status'  => 'green',
			'message' => __( 'No page shows a webinar grid, so there is no card list to keep in step.', 'webinar-ignition' ),
			'value'   => 'none',
		);
	}

	$paths    = wi_live_channel_paths();
	$manifest = is_array( $paths ) ? wi_live_channel_read_manifest( $paths['dir'] ) : array( 'grids' => array() );
	$missing  = 0;
	foreach ( $pages as $page_id ) {
		if ( empty( $manifest['grids'][ (string) $page_id ] ) ) {
			$missing++;
		}
	}

	if ( 0 === $missing ) {
		return array(
			'key'     => 'grid_fragment',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %d: number of grid pages */
				__( 'Every grid page has a card list (%d). A webinar created after the page was cached appears on the first view, and a deleted one disappears, without clearing the cache.', 'webinar-ignition' ),
				count( $pages )
			),
			'value'   => 'written',
		);
	}

	return array(
		'key'     => 'grid_fragment',
		'status'  => 'yellow',
		'message' => sprintf(
			/* translators: 1: pages without a card list, 2: total grid pages */
			__( '%1$d of %2$d grid pages have no card list yet. It is written on the next view of the page or the next save of a webinar; until then a card created after the page was cached does not appear, and a deleted one stays clickable.', 'webinar-ignition' ),
			$missing,
			count( $pages )
		),
		'value'   => 'pending',
	);
}

/**
 * Preflight row: what a page cache costs per visitor.
 *
 * The measured case (2026-12-05, wp2leads.com): the countdown in the cached HTML was 442 seconds
 * behind the response's own Date header. The repair path was one WordPress start per visitor.
 * This row says which of the two worlds the host is in.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_server_fallback() {
	$detected = function_exists( 'wi_preflight_detect_page_cache_plugin' ) ? wi_preflight_detect_page_cache_plugin() : array( 'found' => false, 'label' => '' );

	if ( empty( $detected['found'] ) ) {
		return array(
			'key'     => 'server_fallback',
			'status'  => 'green',
			'message' => __( 'No full-page cache is active, so nothing can serve an old date. Every page is built fresh. The live channel is ready for the day you add a cache.', 'webinar-ignition' ),
			'value'   => 'no_page_cache',
		);
	}

	$probe = function_exists( 'wi_live_channel_probe' ) ? wi_live_channel_probe() : array( 'static' => false, 'rest' => false );

	if ( ! empty( $probe['static'] ) ) {
		return array(
			'key'     => 'server_fallback',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: page cache plugin name */
				__( '%s serves your pages, and the live channel answers from a static file. A cached page costs 0 PHP requests: the browser reads one small manifest and one data file. No visitor triggers a WordPress start for a date or a countdown.', 'webinar-ignition' ),
				$detected['label']
			),
			'value'   => 'static',
		);
	}

	if ( ! empty( $probe['rest'] ) ) {
		return array(
			'key'     => 'server_fallback',
			'status'  => 'yellow',
			'message' => sprintf(
				/* translators: %s: page cache plugin name */
				__( '%s serves your pages. Live data comes through the REST fallback, which means one PHP request per visitor who needs a fresh date. At 1,000 visitors that is 1,000 WordPress starts for data that changed once. Allow .json in uploads to remove them.', 'webinar-ignition' ),
				$detected['label']
			),
			'value'   => 'rest',
		);
	}

	if ( ! empty( $probe['loopback'] ) ) {
		return array(
			'key'     => 'server_fallback',
			'status'  => 'yellow',
			'message' => sprintf(
				/* translators: %s: page cache plugin name */
				__( '%s serves your pages. Whether the live data file is reachable cannot be checked from your server, because it does not answer requests to its own address. Open a registration page in a private window: if the date and countdown are right, the channel works.', 'webinar-ignition' ),
				$detected['label']
			),
			'value'   => 'unmeasured',
		);
	}

	return array(
		'key'     => 'server_fallback',
		'status'  => 'red',
		'message' => __( 'A page cache is active and the live channel cannot be reached. Visitors see the date, time and countdown of the moment the page was cached, and nothing corrects them.', 'webinar-ignition' ),
		'value'   => 'unreachable',
	);
}

/**
 * Preflight row: the live data needs JavaScript.
 *
 * Not a fault, a fact the host has to know: with JavaScript switched off (or a script blocker)
 * the visitor reads the values the page was cached with. Everything the server renders stays
 * readable, so the page is never empty, only old.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_live_js() {
	return array(
		'key'     => 'live_js',
		'status'  => 'yellow',
		'message' => __( 'The live correction runs in the browser. With JavaScript switched off or blocked, a cached page shows the date, time and countdown it was cached with. The page itself stays readable, it is only as old as the cache.', 'webinar-ignition' ),
		'value'   => 'js_required',
	);
}

/**
 * Preflight row: can a save clear the cached page, or only everything?
 *
 * A per-URL purge keeps a big site fast; a cache that only knows "delete all" empties every
 * page on every save. Both work, one is cheaper, and the host should know which one he has.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_cache_purge() {
	$detected = function_exists( 'wi_preflight_detect_page_cache_plugin' ) ? wi_preflight_detect_page_cache_plugin() : array( 'found' => false, 'label' => '' );

	if ( empty( $detected['found'] ) ) {
		return array(
			'key'     => 'cache_purge',
			'status'  => 'green',
			'message' => __( 'No page cache is active, so there is nothing to purge when you save.', 'webinar-ignition' ),
			'value'   => 'none',
		);
	}

	$per_url = has_action( 'litespeed_purge_url' )
		|| function_exists( 'rocket_clean_files' )
		|| function_exists( 'breeze_purge_local_cache_for_urls' )
		|| function_exists( 'sg_cachepress_purge_cache' );

	if ( $per_url ) {
		return array(
			'key'     => 'cache_purge',
			'status'  => 'green',
			'message' => sprintf(
				/* translators: %s: page cache plugin name */
				__( '%s can be cleared per URL. Saving a webinar clears exactly that campaign\'s registration page, thank-you page and every grid page that shows it, not the whole site.', 'webinar-ignition' ),
				$detected['label']
			),
			'value'   => 'per_url',
		);
	}

	return array(
		'key'     => 'cache_purge',
		'status'  => 'yellow',
		'message' => sprintf(
			/* translators: %s: page cache plugin name */
			__( '%s only knows "clear everything". Saving a webinar empties the whole page cache once, never per visitor. On a large site that is slower than a per-URL purge, but it is correct.', 'webinar-ignition' ),
			$detected['label']
		),
		'value'   => 'all',
	);
}

/**
 * Preflight row: a page builder may keep the grid shortcode out of the post content.
 *
 * The purge list finds grid pages through the content and through a small set of builder
 * fields. A builder that stores its page somewhere else would keep a cached card after a save.
 * This row names the builder in use and whether its field is read.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_builder_index() {
	$builders = array(
		'elementor' => array( 'label' => 'Elementor', 'active' => defined( 'ELEMENTOR_VERSION' ), 'keys' => array( '_elementor_data' ) ),
		'oxygen'    => array( 'label' => 'Oxygen', 'active' => defined( 'CT_VERSION' ), 'keys' => array( 'ct_builder_shortcodes', 'ct_builder_json' ) ),
		'bricks'    => array( 'label' => 'Bricks', 'active' => defined( 'BRICKS_VERSION' ), 'keys' => array( '_bricks_page_content_2' ) ),
		'divi'      => array( 'label' => 'Divi', 'active' => defined( 'ET_BUILDER_VERSION' ), 'keys' => array( 'post_content' ) ),
		'beaver'    => array( 'label' => 'Beaver Builder', 'active' => class_exists( 'FLBuilder' ), 'keys' => array( '_fl_builder_data' ) ),
		'wpbakery'  => array( 'label' => 'WPBakery', 'active' => defined( 'WPB_VC_VERSION' ), 'keys' => array( 'post_content' ) ),
		'thrive'    => array( 'label' => 'Thrive Architect', 'active' => defined( 'TVE_ARCHITECT_VERSION' ) || defined( 'TVE_DASH_VERSION' ), 'keys' => array( 'tve_content_before_more' ) ),
	);

	$scanned = function_exists( 'wi_grid_shortcode_meta_keys' ) ? wi_grid_shortcode_meta_keys() : array();

	foreach ( $builders as $builder ) {
		if ( empty( $builder['active'] ) ) {
			continue;
		}
		$covered = false;
		foreach ( $builder['keys'] as $key ) {
			if ( 'post_content' === $key || in_array( $key, $scanned, true ) ) {
				$covered = true;
				break;
			}
		}
		return array(
			'key'     => 'builder_index',
			'status'  => $covered ? 'green' : 'yellow',
			'message' => $covered
				? sprintf(
					/* translators: %s: page builder name */
					__( '%s is active. The purge list reads the field %s keeps the page in, so a grid page you build there is found and cleared when a webinar changes.', 'webinar-ignition' ),
					$builder['label'],
					$builder['label']
				)
				: sprintf(
					/* translators: %s: page builder name */
					__( '%s is active. Its page data is not in the fields the purge list reads, so a grid page built there may keep a cached card after you save. Use the shortcode block or the post content for grids on this site.', 'webinar-ignition' ),
					$builder['label']
				),
			'value'   => $covered ? 'covered' : 'uncovered',
		);
	}

	return array(
		'key'     => 'builder_index',
		'status'  => 'green',
		'message' => __( 'No page builder detected: grid pages live in the post content, which the purge list always reads.', 'webinar-ignition' ),
		'value'   => 'content',
	);
}

/**
 * Preflight row: the frontend agent page stays cacheable.
 *
 * Measured 2026-12-05 on page 6259 (303 KB, `cf-cache-status: DYNAMIC`): the page carries no
 * personal data, renews its nonce on load and on a 403, and keeps its state in the browser. It
 * can be cached like any other page; this row says so, so nobody adds it to a cache exclusion
 * list out of caution and pays for a PHP start on every visit.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_prompter() {
	$renews = function_exists( 'wi_prompter_ajax_nonce' ) || has_action( 'wp_ajax_nopriv_wi_prompter_nonce' );

	if ( ! $renews ) {
		return array(
			'key'     => 'prompter',
			'status'  => 'yellow',
			'message' => __( 'The AI writer page is not loaded on this site. Nothing to check.', 'webinar-ignition' ),
			'value'   => 'absent',
		);
	}

	return array(
		'key'     => 'prompter',
		'status'  => 'green',
		'message' => __( 'The AI writer page is cacheable. It carries no personal data, renews its security token by itself when it expires, and keeps what the visitor typed in the browser. You can leave it in the page cache; it does not need an exclusion.', 'webinar-ignition' ),
		'value'   => 'cacheable',
	);
}

function wi_preflight_item_historical( $webinar_id, $current_participants ) {
	$history = get_option( 'wi_preflight_history', array() );
	if ( empty( $history ) || ! is_array( $history ) ) {
		return array(
			'key'     => 'historical',
			'status'  => 'green',
			'message' => __( 'First webinar checked: no historical comparison yet', 'webinar-ignition' ),
			'value'   => 'first_run',
		);
	}

	$last = end( $history );
	$last_count = isset( $last['participants'] ) ? (int) $last['participants'] : 0;
	$last_ok    = isset( $last['overall'] ) && 'green' === $last['overall'];

	$msg = sprintf(
		/* translators: %1$d: last webinar participant count, %2$s: last webinar date, %3$d: current participant count */
		__( 'Last webinar: %1$d participants (%2$s). Current: %3$d participants.', 'webinar-ignition' ),
		$last_count,
		$last_ok ? __( 'all green', 'webinar-ignition' ) : __( 'had issues', 'webinar-ignition' ),
		$current_participants
	);

	$status = 'green';
	if ( $current_participants > $last_count * 1.5 && ! $last_ok ) {
		$status = 'yellow';
		$msg .= ' — ' . __( 'significant growth since last checked webinar', 'webinar-ignition' );
	}

	return array( 'key' => 'historical', 'status' => $status, 'message' => $msg, 'value' => $last_count );
}

function wi_preflight_save_history( $webinar_id, $result ) {
	$history = get_option( 'wi_preflight_history', array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}
	$participants_value = 0;
	if ( ! empty( $result['items'] ) && is_array( $result['items'] ) ) {
		foreach ( $result['items'] as $wi_pf_item ) {
			if ( isset( $wi_pf_item['key'] ) && 'participants' === $wi_pf_item['key'] && isset( $wi_pf_item['value'] ) ) {
				$participants_value = (int) $wi_pf_item['value'];
				break;
			}
		}
	}
	$history[] = array(
		'webinar_id'   => absint( $webinar_id ),
		'participants' => $participants_value,
		'overall'      => $result['overall'],
		'score'        => $result['score'],
		'ts'           => time(),
	);
	if ( count( $history ) > 20 ) {
		$history = array_slice( $history, -20 );
	}
	update_option( 'wi_preflight_history', $history, false );
}

/**
 * @param array<int,array<string,mixed>> $items Preflight items.
 * @param string                         $key   Item key.
 * @return array<string,mixed>|null
 */
function wi_preflight_find_item( $items, $key ) {
	foreach ( $items as $item ) {
		if ( isset( $item['key'] ) && $key === $item['key'] ) {
			return $item;
		}
	}
	return null;
}

/**
 * Penalty per failed core readiness blocker (mail, spam, speed).
 *
 * @return int
 */
function wi_preflight_readiness_penalty_step() {
	return max( 1, min( 33, (int) apply_filters( 'wi_preflight_readiness_penalty_step', 17 ) ) );
}

/**
 * Minimum spam score (0–10) required for readiness.
 *
 * @return float
 */
function wi_preflight_readiness_spam_min_score() {
	return (float) apply_filters( 'wi_preflight_readiness_spam_min_score', 5.0 );
}

/**
 * Mail sending confirmed via round-trip test.
 *
 * @param array<int,array<string,mixed>> $items Preflight items.
 * @return bool
 */
function wi_preflight_readiness_mail_passes( $items ) {
	$item = wi_preflight_find_item( $items, 'mail_sendability' );
	if ( ! is_array( $item ) ) {
		return false;
	}
	return 'green' === ( $item['status'] ?? '' ) && 'verified' === (string) ( $item['health_key'] ?? '' );
}

/**
 * Spam quality check done and score at or above minimum.
 *
 * @param array<int,array<string,mixed>> $items Preflight items.
 * @return bool
 */
function wi_preflight_readiness_spam_passes( $items, $webinar_id = 0 ) {
	$item = wi_preflight_find_item( $items, 'spam_score' );
	if ( ! is_array( $item ) ) {
		return false;
	}
	if ( ! empty( $item['grayed'] ) ) {
		return false;
	}
	if ( ! isset( $item['value'] ) || null === $item['value'] || '' === $item['value'] ) {
		return false;
	}
	$stored = function_exists( 'wi_mail_tester_get_stored_result' )
		? wi_mail_tester_get_stored_result( absint( $webinar_id ) )
		: null;
	if ( is_array( $stored ) && function_exists( 'wi_mail_tester_stored_sender_stale' ) && wi_mail_tester_stored_sender_stale( $stored ) ) {
		return false;
	}
	return (float) $item['value'] >= wi_preflight_readiness_spam_min_score();
}

/**
 * Mail speed benchmark measured and fast enough for reminders.
 *
 * @param array<int,array<string,mixed>> $items Preflight items.
 * @return bool
 */
function wi_preflight_readiness_speed_passes( $items ) {
	if ( ! wi_preflight_mail_benchmark_measured() ) {
		return false;
	}
	$rate_item = wi_preflight_find_item( $items, 'email_rate' );
	if ( ! is_array( $rate_item ) ) {
		return false;
	}
	$rate = isset( $rate_item['value'] ) ? (float) $rate_item['value'] : 0.0;
	if ( $rate <= 0 || 'red' === ( $rate_item['status'] ?? '' ) ) {
		return false;
	}
	$reminder = wi_preflight_find_item( $items, '15min_reminder' );
	if ( is_array( $reminder ) && 'off' !== (string) ( $reminder['value'] ?? '' ) && 'red' === ( $reminder['status'] ?? '' ) ) {
		return false;
	}
	return true;
}

/**
 * Sales path: the campaign's offer links really sell.
 *
 * Why this costs points (Tobias 2026-09-29, "soll Punkte kosten"): an evergreen webinar runs
 * UNOBSERVED. If the offer link is dead, nobody notices — no host, no dashboard — the PARTICIPANT
 * does, at the moment he wants to buy. That is a sales failure, not a hint, so it weighs like a
 * missing mandatory field. A link that answers but refuses framing ('noframe') costs the same
 * single step: the offer still appears, but only behind an extra click.
 *
 * One row, one step. The row is per CAMPAIGN (inc/wi-cta-link-preflight.php reduces all offer
 * addresses to domains), so a campaign with three broken domains loses one step, not three —
 * deduplicating is the row's job, not the score's.
 *
 * 'unchecked' does NOT count: "could not be checked from this server" is not proof of a fault
 * (a negative finding only counts when it is positively proven). A campaign without any offer
 * link has no row at all — no offer is not a fault.
 *
 * @param array<int,array<string,mixed>> $items Preflight items.
 * @return bool
 */
function wi_preflight_readiness_sales_path_passes( $items ) {
	$item = wi_preflight_find_item( $items, 'cta_links' );
	if ( ! is_array( $item ) ) {
		return true;
	}
	$state = isset( $item['link_state'] ) ? (string) $item['link_state'] : '';
	return ! in_array( $state, array( 'dead', 'noframe' ), true );
}

function wi_preflight_score( $items, $webinar_id = 0 ) {
	if ( empty( $items ) ) {
		return 100;
	}
	$step   = wi_preflight_readiness_penalty_step();
	$penalty = 0;
	if ( ! wi_preflight_readiness_mail_passes( $items ) ) {
		$penalty += $step;
	}
	if ( ! wi_preflight_readiness_spam_passes( $items, $webinar_id ) ) {
		$penalty += $step;
	}
	if ( ! wi_preflight_readiness_speed_passes( $items ) ) {
		$penalty += $step;
	}
	// Sales path: a dead or un-framable offer link costs the same step as a failed core blocker.
	if ( ! wi_preflight_readiness_sales_path_passes( $items ) ) {
		$penalty += $step;
	}
	$score = max( 0, 100 - $penalty );
	foreach ( $items as $item ) {
		if ( isset( $item['key'], $item['status'] ) && 'plugin_version' === $item['key'] && 'red' === $item['status'] ) {
			$score = max( 0, $score - 30 );
			break;
		}
	}
	return (int) $score;
}

function wi_preflight_format_duration( $seconds ) {
	$seconds = abs( $seconds );
	if ( $seconds < 60 ) {
		/* translators: %d: seconds */
		return sprintf( __( '%d sec', 'webinar-ignition' ), (int) $seconds );
	}
	$minutes = floor( $seconds / 60 );
	$secs    = (int) ( $seconds - $minutes * 60 );
	if ( $minutes < 60 ) {
		/* translators: %1$d: minutes, %2$d: seconds */
		return sprintf( __( '%1$d min %2$d sec', 'webinar-ignition' ), $minutes, $secs );
	}
	$hours = floor( $minutes / 60 );
	$mins  = (int) ( $minutes - $hours * 60 );
	/* translators: %1$d: hours, %2$d: minutes */
	return sprintf( __( '%1$d h %2$d min', 'webinar-ignition' ), $hours, $mins );
}

function wi_ajax_preflight_check_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( wp_unslash( $_POST['webinar_id'] ) ) : 0;
	if ( $webinar_id < 1 ) {
		wp_send_json_error( array( 'message' => 'Missing webinar_id' ), 400 );
	}

	$force  = ! empty( $_POST['force'] );
	$result = wi_preflight_compute( $webinar_id, $force );
	wi_preflight_save_history( $webinar_id, $result );

	if ( function_exists( 'wi_setup_checklist_sync_preflight_manual' ) ) {
		wi_setup_checklist_sync_preflight_manual( $webinar_id, isset( $result['score'] ) ? (int) $result['score'] : null );
	}

	wp_send_json_success( $result );
}
add_action( 'wp_ajax_wi_preflight_check', 'wi_ajax_preflight_check_callback' );

/**
 * AJAX handler for Groundhogg bounce sync.
 */
function wi_ajax_groundhogg_bounce_sync_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
	}

	if ( ! function_exists( 'wi_mail_groundhogg_active' ) || ! wi_mail_groundhogg_active() ) {
		wp_send_json_error( array( 'message' => 'Groundhogg not active' ), 400 );
	}

	$start = microtime( true );
	$count = 0;
	try {
		$count = (int) wi_cron_sync_groundhogg_bounces();
	} catch ( Exception $e ) {
		wp_send_json_error( array( 'message' => $e->getMessage() ), 500 );
	}

	$elapsed = round( microtime( true ) - $start, 2 );
	$last_sync = get_option( 'wi_mail_groundhogg_bounce_last_sync', 0 );
	$cursor = get_option( 'wi_mail_groundhogg_bounce_sync_cursor', 0 );

	wp_send_json_success( array(
		'last_sync'   => $last_sync ? (int) $last_sync : 0,
		'cursor'      => (int) $cursor,
		'elapsed'     => $elapsed,
		'updated'     => $count,
	) );
}
add_action( 'wp_ajax_wi_groundhogg_bounce_sync', 'wi_ajax_groundhogg_bounce_sync_callback' );

function wi_preflight_enabled() {
	return (bool) apply_filters( 'wi_preflight_enabled', true );
}

/**
 * Calculate optimal email send timing based on participant count and email rate.
 *
 * @param int $webinar_id Webinar campaign ID.
 * @return array{minutes_before:int,mode:string,time_needed_sec:float,rate:float,participants:int}
 */
function wi_preflight_adaptive_email_timing( $webinar_id ) {
	$wid = absint( $webinar_id );
	$participants = wi_preflight_get_participant_count( $wid );
	$rate = wi_preflight_estimate_email_rate();

	if ( $rate <= 0 ) {
		return array(
			'minutes_before' => 5,
			'mode'           => 'broken',
			'time_needed_sec' => 0,
			'rate'           => 0,
			'participants'   => $participants,
		);
	}

	$time_needed = $participants > 0 ? $participants / $rate : 0;

	// 4 min = comfortable buffer within a 5-min window
	if ( $time_needed <= 240 ) {
		return array(
			'minutes_before'  => 5,
			'mode'            => 'fast',
			'time_needed_sec' => $time_needed,
			'rate'            => $rate,
			'participants'    => $participants,
		);
	}

	return array(
		'minutes_before'  => 15,
		'mode'            => 'early',
		'time_needed_sec' => $time_needed,
		'rate'            => $rate,
		'participants'    => $participants,
	);
}

/**
 * Filter: adjust the live notification email send offset based on measured capacity.
 * Hooks into the scheduling logic to shift notification #3 earlier when needed.
 *
 * @param int $minutes_before Default minutes before webinar start.
 * @param int $webinar_id     Webinar campaign ID.
 * @return int Adjusted minutes.
 */
function wi_preflight_filter_live_email_offset( $minutes_before, $webinar_id ) {
	if ( ! wi_preflight_enabled() ) {
		return $minutes_before;
	}
	$timing = wi_preflight_adaptive_email_timing( $webinar_id );
	return $timing['minutes_before'];
}
add_filter( 'wi_live_email_minutes_before', 'wi_preflight_filter_live_email_offset', 10, 2 );

/**
 * Return the adaptive send offset in seconds for the live email (notification #3).
 * Used by schedule_email_live.php cron trigger.
 *
 * - Fast mail (all sent in <=4 min): 300 sec (5 min) — traditional behaviour
 * - Slow mail (needs >4 min):        900 sec (15 min) — early start so everyone gets the mail before go-live
 *
 * @param int $webinar_id Webinar campaign ID.
 * @return int Offset in seconds (300 or 900).
 */
function wi_live_email_adaptive_offset_sec( $webinar_id ) {
	if ( ! wi_preflight_enabled() ) {
		return 300;
	}
	$timing = wi_preflight_adaptive_email_timing( absint( $webinar_id ) );
	return $timing['minutes_before'] * 60;
}

/**
 * Public probe endpoint: echoes back a signed utm_source test token.
 *
 * The preflight "Server-Umgebung" check fires a loopback request WITH a utm_source token; if the
 * hosting/edge strips utm_* query parameters before WordPress (nginx/WAF/cache rule), this endpoint
 * never sees them — the check turns yellow and tells the host how to fix it. Only echoes the token
 * the caller just sent, so there is nothing sensitive to leak. Requires the wi_probe=1 marker and a
 * token shaped like wiprobe_<hex>.
 *
 * @return void
 */
function wi_preflight_utm_probe_ajax() {
	$wi_probe = isset( $_GET['wi_probe'] ) ? sanitize_key( wp_unslash( $_GET['wi_probe'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$src      = isset( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '1' !== $wi_probe || ! preg_match( '/^wiprobe_[a-f0-9]{8,40}$/', $src ) ) {
		wp_send_json_error( array( 'message' => 'bad_probe' ), 400 );
	}
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	wp_send_json_success(
		array(
			'utm_source' => $src,
			'uri'        => $uri,
		)
	);
}
add_action( 'wp_ajax_nopriv_wi_preflight_utm_probe', 'wi_preflight_utm_probe_ajax' );
add_action( 'wp_ajax_wi_preflight_utm_probe', 'wi_preflight_utm_probe_ajax' );

/**
 * Preflight item: does this server pass utm_* query parameters through to WordPress?
 *
 * A hosting rule that strips utm_* before the origin silently breaks UTM tracking on the pure
 * server-side 1-click registration path (no browser JS, no cookie, no referrer). WebinarIgnition
 * already falls back to cookie/referrer capture, so this only matters for the cold 1-click click.
 * The loopback probe detects the rule so the host can fix it (disable the rule / whitelist utm_*).
 *
 * @param int  $webinar_id Campaign id used to pick a real front page to probe.
 * @param bool $force      Re-probe instead of serving the 6 h cached verdict.
 * @return array<string,mixed> Preflight item (green ok / yellow rule detected / gray not measurable).
 */
function wi_preflight_item_utm_param_flow( $webinar_id = 0, $force = false ) {
	$key   = 'utm_param_flow';
	$token = 'wiprobe_' . substr( md5( uniqid( '', true ) ), 0, 12 );

	// The probe is one extra self-HTTP request — cache the verdict (6 h) so routine preflight
	// refreshes stay cheap; only a real "check now" ($force) re-probes. Preflight itself is
	// deferred (loaded after the page), so this never slows the backend page load.
	if ( ! $force ) {
		$cached = get_transient( 'wi_preflight_utm_flow_v1' );
		if ( is_array( $cached ) && ! empty( $cached['status'] ) ) {
			return array_merge(
				array( 'key' => $key ),
				array(
					'status'  => (string) $cached['status'],
					'value'   => isset( $cached['value'] ) ? (string) $cached['value'] : '',
					'message' => isset( $cached['message'] ) ? (string) $cached['message'] : '',
				)
			);
		}
	}

	// Probe a real FRONT page of this campaign (the surface a 1-click registration link uses) —
	// a hosting rule may strip utm_* on front pages while /wp-admin/admin-ajax.php stays untouched.
	$webinar_id = absint( $webinar_id );
	$target     = home_url( '/' );
	if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
		$wi_probe_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( is_object( $wi_probe_webinar ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
			$wi_probe_cand = (string) WebinarignitionManager::webinarignition_get_permalink( $wi_probe_webinar, 'registration' );
			if ( '' !== trim( $wi_probe_cand ) && false !== strpos( $wi_probe_cand, '://' ) ) {
				$target = $wi_probe_cand;
			}
		}
	}

	$probe_url = add_query_arg(
		array(
			'wi_probe'   => '1',
			'utm_source' => $token,
			'wp_rand'    => wp_rand( 1000, 9999 ),
		),
		$target
	);

	$resp = wp_remote_get(
		esc_url_raw( $probe_url ),
		array(
			'timeout'     => 8,
			'redirection' => 0,
			'sslverify'   => false,
			'blocking'    => true,
		)
	);

	if ( is_wp_error( $resp ) ) {
		return array(
			'key'     => $key,
			'status'  => 'gray',
			/* translators: %s: WP error message */
			'message' => sprintf( __( 'UTM parameter check: could not reach the server (%s).', 'webinar-ignition' ), $resp->get_error_message() ),
			'value'   => 'unmeasurable',
		);
	}

	$code = (int) wp_remote_retrieve_response_code( $resp );
	$body = wp_remote_retrieve_body( $resp );
	$json = json_decode( $body, true );
	$got  = ( is_array( $json ) && ! empty( $json['success'] ) && is_array( $json['data'] ) && isset( $json['data']['utm_source'] ) )
		? (string) $json['data']['utm_source']
		: '';

	if ( $got === $token ) {
		set_transient( 'wi_preflight_utm_flow_v1', array( 'status' => 'green', 'value' => 'ok', 'message' => __( 'UTM parameters reach the server: 1-click registration links keep utm_source/utm_campaign (utm_source + friends are not stripped).', 'webinar-ignition' ) ), 6 * HOUR_IN_SECONDS );
		return array(
			'key'     => $key,
			'status'  => 'green',
			'message' => __( 'UTM parameters reach the server: 1-click registration links keep utm_source/utm_campaign (utm_source + friends are not stripped).', 'webinar-ignition' ),
			'value'   => 'ok',
		);
	}

	// Detected: the host/edge strips utm_* query parameters before WordPress.
	$wi_detect_message = __( 'UTM parameters are stripped before they reach WordPress (hosting/CDN/WAF or a cache rule removes utm_source etc.). A pure 1-click cold registration link loses them — cookie and referrer tracking still cover returning visitors. Ask your host to disable the rule or whitelist utm_* parameters.', 'webinar-ignition' );
	set_transient( 'wi_preflight_utm_flow_v1', array( 'status' => 'yellow', 'value' => 'stripped (HTTP ' . $code . ')', 'message' => $wi_detect_message ), 6 * HOUR_IN_SECONDS );
	return array(
		'key'     => $key,
		'status'  => 'yellow',
		'message' => $wi_detect_message,
		'value'   => 'stripped (HTTP ' . $code . ')',
	);
}

function wi_preflight_item_group( $key ) {
	$map = array(
		'plugin_version'  => array( 'group' => 'software', 'group_order' => 0, 'group_label' => __( 'WebinarIgnition', 'webinar-ignition' ) ),
		'plugin_license_updates' => array( 'group' => 'software', 'group_order' => 0, 'group_label' => __( 'WebinarIgnition', 'webinar-ignition' ) ),
		'public_link_identity' => array( 'group' => 'software', 'group_order' => 0, 'group_label' => __( 'WebinarIgnition', 'webinar-ignition' ) ),
		'participants'    => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'historical'      => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'cache_scaling'   => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'live_channel'    => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'grid_fragment'   => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'server_fallback' => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'live_js'         => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'cache_purge'     => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'builder_index'   => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'prompter'        => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'litespeed_js_delay' => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'email_rate'      => array( 'group' => 'mail_speed', 'group_order' => 4, 'group_label' => __( 'Mail speed', 'webinar-ignition' ) ),
		'15min_reminder'  => array( 'group' => 'mail_speed', 'group_order' => 4, 'group_label' => __( 'Mail speed', 'webinar-ignition' ) ),
		'mail_sendability' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'bounce_management' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_server_cron' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_impulse'    => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_impulse_source' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_wi_scope'   => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_failed_queue' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_upcoming_load' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_throughput_tier' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_cron'       => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'spam_score'      => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_wave_day'   => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_wave_hour'  => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_sender'     => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'node_relay'      => array( 'group' => 'live_infra', 'group_order' => 3, 'group_label' => __( 'Live infrastructure', 'webinar-ignition' ) ),
		'node_health'     => array( 'group' => 'live_infra', 'group_order' => 3, 'group_label' => __( 'Live infrastructure', 'webinar-ignition' ) ),
		'server_capacity' => array( 'group' => 'live_infra', 'group_order' => 3, 'group_label' => __( 'Live infrastructure', 'webinar-ignition' ) ),
		'hosting_capacity' => array( 'group' => 'live_infra', 'group_order' => 3, 'group_label' => __( 'Live infrastructure', 'webinar-ignition' ) ),
		'utm_param_flow' => array( 'group' => 'live_infra', 'group_order' => 3, 'group_label' => __( 'Live infrastructure', 'webinar-ignition' ) ),
		// #link-check (2026-09-29): own group — a dead offer link is a sales fault, not a mail or
		// server one. Without this entry the row would land in "Mail system" and read wrong.
		'cta_links' => array( 'group' => 'sales', 'group_order' => 6, 'group_label' => __( 'Sales path', 'webinar-ignition' ) ),
		'server_env_speed' => array( 'group' => 'server_env', 'group_order' => 5, 'group_label' => __( 'Server environment', 'webinar-ignition' ) ),
		'memory_object_cache' => array( 'group' => 'server_env', 'group_order' => 5, 'group_label' => __( 'Server environment', 'webinar-ignition' ) ),
	);
	if ( 0 === strpos( (string) $key, 'notif_slot_' ) ) {
		return array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ), 'group_collapsed_default' => true );
	}
	$base = isset( $map[ $key ] ) ? $map[ $key ] : array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) );
	$base['group_collapsed_default'] = true;
	return $base;
}

function wi_preflight_tag_item( $item ) {
	if ( ! is_array( $item ) || empty( $item['key'] ) ) {
		return $item;
	}
	$g = wi_preflight_item_group( $item['key'] );
	foreach ( $g as $k => $v ) {
		$item[ $k ] = $v;
	}
	if ( 'red' === $item['status'] ) {
		$item['group_collapsed_default'] = false;
	}
	return $item;
}

/**
 * Whether SureMail plugin is active on this site.
 *
 * @return bool
 */
function wi_preflight_suremail_is_active() {
	if ( ! function_exists( 'is_plugin_active' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return is_plugin_active( 'suremails/suremails.php' ) || is_plugin_active( 'suremails/wp-suremails.php' );
}


function wi_preflight_item_mail_sender() {
	$wi_settings_url = function_exists( 'wi_preflight_spam_test_admin_url' )
		? wi_preflight_spam_test_admin_url()
		: admin_url( 'admin.php?page=webinarignition_settings&tab=email-templates' );

	$effective = function_exists( 'wi_mail_resolve_effective_from' )
		? wi_mail_resolve_effective_from()
		: array( 'email' => '', 'name' => '', 'reply_to' => '' );
	$wi_raw_email = function_exists( 'wi_mail_get_stored_from_email' )
		? wi_mail_get_stored_from_email()
		: trim( (string) get_option( 'webinarignition_email_templates_from_email', '' ) );
	$wi_raw_name = function_exists( 'wi_mail_get_stored_from_name' )
		? wi_mail_get_stored_from_name()
		: trim( (string) get_option( 'webinarignition_email_templates_from_name', '' ) );

	$reply_plain = '' !== $effective['reply_to']
		/* translators: %s: reply-to address */
		? sprintf( __( 'Reply-To: %s', 'webinar-ignition' ), $effective['reply_to'] )
		: __( 'No Reply-To set', 'webinar-ignition' );

	$msg = sprintf(
		/* translators: %1$s: sender name, %2$s: sender email */
		__( 'Effective sender for participant emails: %1$s <%2$s>.', 'webinar-ignition' ),
		$effective['name'],
		$effective['email']
	);
	if ( '' === $wi_raw_email || '' === $wi_raw_name ) {
		$info_note = __( 'Empty template fields use your legacy sender settings when available, then WordPress defaults. A mail delivery plugin may override only when Force From is enabled.', 'webinar-ignition' );
	} else {
		$info_note = __( 'Reminders and the spam score test use this sender. The same as your participants receive.', 'webinar-ignition' );
	}

	$message_html = '<div class="wi-pf-from-single">'
		. '<strong>' . esc_html__( 'Effective sender', 'webinar-ignition' ) . '</strong>'
		/* translators: %s: sender name */
		. '<div>' . esc_html( sprintf( __( 'Name: %s', 'webinar-ignition' ), $effective['name'] ) ) . '</div>'
		/* translators: %s: sender email */
		. '<div>' . esc_html( sprintf( __( 'Email: %s', 'webinar-ignition' ), $effective['email'] ) ) . '</div>'
		. '<div>' . esc_html( $reply_plain ) . '</div>'
		. '<p style="margin:6px 0 0;">' . esc_html( $info_note ) . '</p>'
		. '</div>';

	$item = array(
		'key'          => 'mail_sender',
		'status'       => 'green',
		'message'      => $msg . ' ' . $reply_plain,
		'message_html' => $message_html,
		'value'        => 'ok',
		'action_url'   => $wi_settings_url,
		'action_label' => __( 'Open WebinarIgnition email settings', 'webinar-ignition' ),
		'action_url_2' => admin_url( 'options-general.php' ),
		'action_label_2' => __( 'Open mail plugin settings', 'webinar-ignition' ),
	);

	// PARETO-PRUEFUNG (Tobias 2026-09-18): nur melden, wenn der Absender WIRKLICH nicht passt.
	// Ziel ist die beste Oeffnungsrate. Ein Impuls, kein Blocker: gelb statt rot, denn wichtiger
	// als die Adresse ist der Spamscore. Fehlt der Absender ganz, bleibt es beim bisherigen Bild.
	$email_l = strtolower( trim( (string) $effective['email'] ) );
	$at      = strpos( $email_l, '@' );
	$local   = ( false !== $at ) ? substr( $email_l, 0, $at ) : $email_l;
	$domain  = ( false !== $at ) ? substr( $email_l, $at + 1 ) : '';
	$free    = array( 'gmail.com', 'googlemail.com', 'gmx.de', 'gmx.net', 'web.de', 'yahoo.com', 'yahoo.de', 'outlook.com', 'hotmail.com', 'hotmail.de', 'live.com', 'aol.com', 'icloud.com', 'me.com', 't-online.de', 'freenet.de' );
	$generic = array( 'admin', 'info', 'noreply', 'no-reply', 'mail', 'kontakt', 'office', 'webmaster', 'support' );
	$problems = array();
	if ( '' !== $domain && in_array( $domain, $free, true ) ) { $problems[] = sprintf( __( 'free address (@%s)', 'webinar-ignition' ), $domain ); }
	if ( in_array( $local, $generic, true ) ) { $problems[] = sprintf( __( 'impersonal address (%s@)', 'webinar-ignition' ), $local ); }
	if ( '' === trim( (string) $effective['name'] ) ) { $problems[] = __( 'no sender name', 'webinar-ignition' ); }

	if ( ! empty( $problems ) ) {
		$item['status'] = 'yellow';
		$item['value']  = 'fit_warn';
		$item['message'] = sprintf(
			/* translators: %s: list of sender problems */
			__( 'The sender does not fit yet: %s. A personal address on your own domain (e.g. "Tobias @WebinarIgnition" <tobias@webinarignition.com>) earns more opens than admin@, info@ or a free mailbox. Best open rates, not a blocker — the spam score matters more.', 'webinar-ignition' ),
			implode( ', ', $problems )
		);
		$item['message_html'] .= '<p style="margin:8px 0 0;padding:8px 10px;border-left:3px solid #dba617;background:#fff8e1;">'
			. esc_html__( 'Sender check (impulse): a personal address on your own domain earns more opens. Avoid admin@, info@ and free mailboxes. If a mail plugin forces its own From, either change it there or switch Force From off so this setting applies.', 'webinar-ignition' )
			. '</p>';
	}

	$mail_delivery = wi_preflight_detect_mail_delivery_plugin();
	if ( is_array( $mail_delivery ) && ! empty( $mail_delivery['settings_url'] ) ) {
		$item['action_url_2']    = (string) $mail_delivery['settings_url'];
		$item['action_label_2'] = sprintf(
			/* translators: %s: mail delivery plugin name */
			__( 'Open %s settings', 'webinar-ignition' ),
			(string) ( $mail_delivery['label'] ?? __( 'mail plugin', 'webinar-ignition' ) )
		);
	}

	return $item;
}



function wi_preflight_item_confirmation_mail( $webinar_id, $webinar_data ) {
	$label = __( 'Confirmation email', 'webinar-ignition' );
	if ( ! is_object( $webinar_data ) ) {
		return array( 'key' => 'confirm_mail', 'status' => 'green', 'message' => $label . ': n/a', 'value' => 'n/a' );
	}
	$toggle = isset( $webinar_data->email_signup ) ? (string) $webinar_data->email_signup : 'on';
	if ( 'off' === $toggle ) {
		/* translators: %s: email label */
		return array( 'key' => 'confirm_mail', 'status' => 'yellow', 'message' => sprintf( __( '%s: disabled: registrants will not receive a confirmation.', 'webinar-ignition' ), $label ), 'value' => 'off' );
	}
	$subj = isset( $webinar_data->email_signup_sbj ) ? trim( (string) $webinar_data->email_signup_sbj ) : '';
	$body = isset( $webinar_data->email_signup_body ) ? trim( (string) $webinar_data->email_signup_body ) : '';
	if ( '' === $subj || '' === $body ) {
		/* translators: %s: email label */
		return array( 'key' => 'confirm_mail', 'status' => 'yellow', 'message' => sprintf( __( '%s: subject or body is empty.', 'webinar-ignition' ), $label ), 'value' => 'empty' );
	}
	/* translators: %s: email label */
	return array( 'key' => 'confirm_mail', 'status' => 'green', 'message' => sprintf( __( '%s: enabled', 'webinar-ignition' ), $label ), 'value' => 'on' );
}

/**
 * #A1041 Draft mail pause preflight row. Yellow (informational) while the campaign
 * is unpublished; returns null otherwise so it is omitted for live campaigns.
 *
 * @param object|null $webinar_data Campaign row.
 * @return array|null
 */
function wi_preflight_item_draft_mail_pause( $webinar_data ) {
	if ( ! function_exists( 'wi_campaign_is_draft' ) || ! wi_campaign_is_draft( $webinar_data ) ) {
		return null;
	}
	$admin = get_option( 'admin_email' );
	$admin = ( is_string( $admin ) && is_email( $admin ) ) ? trim( $admin ) : '';
	if ( '' === $admin ) {
		return array(
			'key'     => 'draft_mail_pause',
			'status'  => 'yellow',
			'message' => __( 'Draft mail pause: campaign is unpublished and the site admin email is invalid, so only administrators of this site receive mail. Publish to resume all sends.', 'webinar-ignition' ),
			'value'   => 'draft',
		);
	}
	return array(
		'key'     => 'draft_mail_pause',
		'status'  => 'yellow',
		/* translators: %s: admin email */
		'message' => sprintf( __( 'Draft mail pause: while unpublished, mail goes only to %s and to administrators of this site. Publish to resume all sends.', 'webinar-ignition' ), $admin ),
		'value'   => 'draft',
	);
}

function wi_preflight_item_notification_slot( $webinar_id, $webinar_data, $num, $label, $wave_info = '' ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) ) {
		return array( 'key' => 'notif_slot_' . $num, 'status' => 'green', 'message' => $label . ': n/a', 'value' => 'n/a' );
	}
	$is_eg = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( $is_eg ) {
		if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
			/* translators: %s: feature label */
			$msg = sprintf( __( '%s: disabled', 'webinar-ignition' ), $label );
			return array( 'key' => 'notif_slot_' . $num, 'status' => 'yellow', 'message' => $msg, 'value' => 'off' );
		}
		$due = function_exists( 'wi_mail_notif_eg_count_due_leads' )
			? wi_mail_notif_eg_count_due_leads( $webinar_id, $webinar_data, $num, 72 )
			: 0;
		$threshold = (int) apply_filters( 'wi_eg_bulk_mail_stagger_threshold', 200, absint( $webinar_id ), $num );
		$st = 'green';
		/* translators: %1$s: feature label, %2$d: number of leads */
		$msg = sprintf( __( '%1$s: enabled: %2$d lead(s) due in 72 h', 'webinar-ignition' ), $label, $due );
		if ( $due >= $threshold ) {
			$st = 'yellow';
			/* translators: %d: threshold */
			$msg .= ' — ' . sprintf( __( 'wave queue recommended (≥ %d)', 'webinar-ignition' ), $threshold );
		} elseif ( 0 === $due ) {
			/* translators: %1$s: feature label */
			$msg = sprintf( __( '%1$s: enabled: no leads due in 72 h', 'webinar-ignition' ), $label );
		}
		return array(
			'key'     => 'notif_slot_' . $num,
			'status'  => $st,
			'message' => $msg,
			'value'   => 'due:' . $due,
		);
	}
	if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
		/* translators: %s: feature label */
		$_wi_slot_disabled_msg = sprintf( __( '%s: disabled', 'webinar-ignition' ), $label );
	if ( '' !== $wave_info ) { $_wi_slot_disabled_msg .= ' — ' . $wave_info; }
	return array( 'key' => 'notif_slot_' . $num, 'status' => 'green', 'message' => $_wi_slot_disabled_msg, 'value' => 'off' );
	}
	$raw_status = isset( $webinar_data->{"email_notiff_status_{$num}"} ) ? (string) $webinar_data->{"email_notiff_status_{$num}"} : 'queued';
	$status = function_exists( 'wi_mail_notif_normalize_stored_status' ) ? wi_mail_notif_normalize_stored_status( $raw_status ) : $raw_status;
	if ( function_exists( 'wi_mail_notif_slot_has_delivery' ) && wi_mail_notif_slot_has_delivery( $webinar_data, $num ) ) {
		$status = 'sent';
	}
	$due    = function_exists( 'wi_mail_notif_live_count_due_leads' )
		? wi_mail_notif_live_count_due_leads( $webinar_id, $webinar_data, $num, 72 )
		: 0;
	$threshold = (int) apply_filters( 'wi_live_bulk_mail_stagger_threshold', 80, absint( $webinar_id ), $num );
	$st     = 'green';
	$value  = $status;
	if ( '' !== $wave_info && 'sent' !== $status ) {
		$wave_info = '';
	}
	if ( function_exists( 'wi_mail_notif_admin_delivery_status' ) ) {
		$wi_delivery = wi_mail_notif_admin_delivery_status( $webinar_data, $num );
		/* translators: %s: status */
		$head        = ! empty( $wi_delivery['lines'][0] ) ? $wi_delivery['lines'][0] : sprintf( __( 'Status: %s', 'webinar-ignition' ), ucfirst( $status ) );
		$msg         = sprintf( '%s [%s] — %s', $label, $wi_delivery['mode_label'], $head );
		if ( '' !== $wave_info ) { $msg .= ' | ' . $wave_info; }
		if ( 'gap' === $wi_delivery['phase'] ) {
			// #A1463: the wave ran and finished, but registrants it meant to reach have no
			// delivery record. Nothing else in the panel would ever tell the host.
			$st = 'red';
			if ( ! empty( $wi_delivery['gap_message'] ) ) {
				$msg .= ' — ' . $wi_delivery['gap_message'];
			}
		} elseif ( 'warn' === $wi_delivery['phase'] || 'failed' === $wi_delivery['phase'] ) {
			$st = 'yellow';
		} elseif ( 'sent' === $wi_delivery['phase'] ) {
			$st = 'green';
		}
	} else {
		$msg = sprintf( '%s — %s', $label, ucfirst( $status ) );
		if ( '' !== $wave_info ) { $msg .= ' | ' . $wave_info; }
	}
	if ( $due > 0 ) {
		/* translators: %d: number of leads */
		$msg .= ' — ' . sprintf( __( '%d lead(s) due in 72 h', 'webinar-ignition' ), $due );
		$value = 'due:' . $due;
		if ( $due >= $threshold ) {
			$st = 'yellow';
			/* translators: %d: threshold */
			$msg .= ' — ' . sprintf( __( 'wave queue recommended (≥ %d)', 'webinar-ignition' ), $threshold );
		}
	} elseif ( function_exists( 'wi_mail_notif_live_slot_in_lookahead' ) && wi_mail_notif_live_slot_in_lookahead( $webinar_data, $num, 72 ) && ! in_array( $status, array( 'sent', 'failed' ), true ) ) {
		$msg .= ' — ' . __( 'no leads due in 72 h', 'webinar-ignition' );
		$value = 'due:0';
	}
	return array(
		'key'     => 'notif_slot_' . $num,
		'status'  => $st,
		'message' => trim( $msg ),
		'value'   => $value,
	);
}

function wi_preflight_apply_groups( $items ) {
	$out = array();
	foreach ( $items as $item ) {
		$out[] = wi_preflight_tag_item( $item );
	}
	return $out;
}
