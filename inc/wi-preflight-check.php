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

function wi_preflight_detect_bounce_management() {
	$groundhogg_url = 'https://www.groundhogg.io/aff/487/';
	if ( function_exists( 'Groundhogg\\get_contactdata' ) || class_exists( 'Groundhogg\\Contact' ) || wi_preflight_plugin_active_by_slug( array( 'groundhogg/groundhogg.php' ) ) ) {
		return array(
			'status'       => 'green',
			'label'        => 'Groundhogg',
			'message'      => __( 'Bounce management detected: Groundhogg can receive provider feedback and WI can sync bounced contacts.', 'webinar-ignition' ),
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
			return array(
				'status'  => 'red',
				'label'   => 'SureMail',
				'message' => __( 'Multiple recent SureMail send failures detected. Check provider credentials, quota, and connection health before sending reminders.', 'webinar-ignition' ),
			);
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
	foreach ( array( 'action_url', 'action_label', 'action_url_2', 'action_label_2' ) as $key ) {
		if ( ! empty( $state[ $key ] ) ) {
			$item[ $key ] = $state[ $key ];
		}
	}
	return $item;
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
			__( 'WebinarIgnition %1$s — %2$s — update available: %3$s. Updating may fix bugs or improve deliverability.', 'webinar-ignition' ),
			$current,
			$edition_str,
			$latest
		);
		$item['action_url']   = isset( $info['update_url'] ) ? $info['update_url'] : admin_url( 'update-core.php' );
		$item['action_label'] = __( 'Update now', 'webinar-ignition' );
	} elseif ( ! empty( $info['latest_unknown'] ) ) {
		$item['status']       = 'yellow';
		$item['message']      = sprintf(
			__( 'WebinarIgnition %1$s — %2$s — could not verify the latest version. Open Plugins to check for updates.', 'webinar-ignition' ),
			$current,
			$edition_str
		);
		$item['action_url']   = admin_url( 'plugins.php' );
		$item['action_label'] = __( 'Open Plugins', 'webinar-ignition' );
	} else {
		$display_latest = ( '' !== $latest ) ? $latest : $current;
		$item['status']  = 'green';
		$item['message'] = sprintf(
			__( 'WebinarIgnition %1$s — %2$s — latest %3$s (you are up to date).', 'webinar-ignition' ),
			$current,
			$edition_str,
			$display_latest
		);
	}

	return $item;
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
			$msg     = __( 'Spam score: not available — the last check did not return a result.', 'webinar-ignition' );
			if ( $when ) {
				$msg .= ' ' . sprintf( __( '(tried %s ago — run Check spam score below to try again)', 'webinar-ignition' ), $when );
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
			'message' => __( 'Spam score: not checked yet — use Check spam score below.', 'webinar-ignition' ),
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

	$score_label = sprintf( __( 'Spam score: %.1f/10', 'webinar-ignition' ), $score );
	$msg         = $score_label;
	$message_html = esc_html( $score_label );

	if ( $score_stale ) {
		$stale_note   = __( 'Sender address has changed — please run a new spam test.', 'webinar-ignition' );
		$msg          = $score_label . ' — ' . $stale_note;
		$message_html = esc_html( $score_label ) . ' <span style="color:#c00;font-weight:600;">' . esc_html( $stale_note ) . '</span>';
	}

	$tested_label = '';
	if ( $when ) {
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

	$participants = wi_preflight_get_participant_count( $wid );
	$items[] = wi_preflight_item_participants( $participants );

	$email_rate = wi_preflight_estimate_email_rate( (bool) $force );
	if ( $force && function_exists( 'wi_mail_throughput_run_ladder' ) ) {
		wi_mail_throughput_run_ladder( true );
	}
	$items[] = wi_preflight_item_email_rate( $email_rate, $participants );

	$items[] = wi_preflight_tag_item( wi_preflight_item_mail_sendability() );
	$items[] = wi_preflight_tag_item( wi_preflight_item_bounce_management() );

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

	$items[] = wi_preflight_tag_item( wi_preflight_item_cache_scaling() );

	$litespeed_delay_item = wi_preflight_item_litespeed_js_delay();
	if ( is_array( $litespeed_delay_item ) ) {
		$items[] = wi_preflight_tag_item( $litespeed_delay_item );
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
				__( '%s is disabled — no bulk send for this slot.', 'webinar-ignition' ),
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
		$msg   .= ' ' . __( 'Last recorded send is older than 14 days — run another webinar or send a test campaign to refresh this signal.', 'webinar-ignition' );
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
			'message' => __( 'Email sending failed on the last Readiness refresh — check SMTP configuration.', 'webinar-ignition' ),
			'value'   => 0,
		);
	}

	$time_for_all = $participants > 0 ? $participants / $rate : 0;
	$status = 'green';
	$msg = sprintf(
		__( '%1$.1f emails/sec — all %2$d participants notified in ~%3$s', 'webinar-ignition' ),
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
			'message' => __( '15-min reminder is disabled — no timing concern', 'webinar-ignition' ),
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
				__( '15-min reminder: all %1$d emails sent in ~%2$s — fits within window', 'webinar-ignition' ),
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
			'message' => __( 'Node relay disabled — WordPress polling only (higher server load at scale)', 'webinar-ignition' ),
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
			'message' => sprintf( __( 'Node relay returned HTTP %d', 'webinar-ignition' ), $code ),
			'value'   => 'error',
			'details' => __( 'Live webinars need Node for real-time. Check relay URL and firewall.', 'webinar-ignition' ),
		);
	}

	return array(
		'key'     => 'node_relay',
		'status'  => 'green',
		'message' => __( 'Node relay is healthy — real-time updates active', 'webinar-ignition' ),
		'value'   => 'ok',
		'details' => __( 'Live infrastructure: chat, Q&A, and master switch use Node when enabled.', 'webinar-ignition' ),
	);
}

function wi_preflight_item_server_capacity( $participants ) {
	$server_rps = (int) apply_filters( 'wi_server_capacity_rps', 5 );
	$needed_rps = $participants > 0 ? $participants / 30.0 : 0;

	if ( function_exists( 'wi_node_third_party_enabled' ) && wi_node_third_party_enabled() ) {
		return array(
			'key'     => 'server_capacity',
			'status'  => 'green',
			'message' => sprintf(
				__( 'With Node relay active: near-zero WP polling load for %d participants', 'webinar-ignition' ),
				$participants
			),
			'value'   => 'node_active',
		);
	}

	$status = 'green';
	$msg = sprintf(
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
 * advisory when none is found (does not reduce readiness score). Never blocks readiness.
 *
 * @return array<string,mixed>
 */
function wi_preflight_item_cache_scaling() {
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

function wi_preflight_item_historical( $webinar_id, $current_participants ) {
	$history = get_option( 'wi_preflight_history', array() );
	if ( empty( $history ) || ! is_array( $history ) ) {
		return array(
			'key'     => 'historical',
			'status'  => 'green',
			'message' => __( 'First webinar checked — no historical comparison yet', 'webinar-ignition' ),
			'value'   => 'first_run',
		);
	}

	$last = end( $history );
	$last_count = isset( $last['participants'] ) ? (int) $last['participants'] : 0;
	$last_ok    = isset( $last['overall'] ) && 'green' === $last['overall'];

	$msg = sprintf(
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
		return sprintf( __( '%d sec', 'webinar-ignition' ), (int) $seconds );
	}
	$minutes = floor( $seconds / 60 );
	$secs    = (int) ( $seconds - $minutes * 60 );
	if ( $minutes < 60 ) {
		return sprintf( __( '%1$d min %2$d sec', 'webinar-ignition' ), $minutes, $secs );
	}
	$hours = floor( $minutes / 60 );
	$mins  = (int) ( $minutes - $hours * 60 );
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

function wi_preflight_item_group( $key ) {
	$map = array(
		'plugin_version'  => array( 'group' => 'software', 'group_order' => 0, 'group_label' => __( 'WebinarIgnition', 'webinar-ignition' ) ),
		'participants'    => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'historical'      => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'cache_scaling'   => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'litespeed_js_delay' => array( 'group' => 'participants', 'group_order' => 1, 'group_label' => __( 'Participants & capacity', 'webinar-ignition' ) ),
		'email_rate'      => array( 'group' => 'mail_speed', 'group_order' => 4, 'group_label' => __( 'Mail speed', 'webinar-ignition' ) ),
		'15min_reminder'  => array( 'group' => 'mail_speed', 'group_order' => 4, 'group_label' => __( 'Mail speed', 'webinar-ignition' ) ),
		'mail_sendability' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'bounce_management' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_server_cron' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_impulse'    => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_impulse_source' => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
		'mail_wi_scope'   => array( 'group' => 'mail_system', 'group_order' => 2, 'group_label' => __( 'Mail system', 'webinar-ignition' ) ),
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
		? sprintf( __( 'Reply-To: %s', 'webinar-ignition' ), $effective['reply_to'] )
		: __( '✓ No Reply-To set', 'webinar-ignition' );

	$msg = sprintf(
		__( 'Effective sender for participant emails: %1$s <%2$s>.', 'webinar-ignition' ),
		$effective['name'],
		$effective['email']
	);
	if ( '' === $wi_raw_email || '' === $wi_raw_name ) {
		$info_note = __( 'Empty template fields use your legacy sender settings when available, then WordPress defaults. A mail delivery plugin may override only when Force From is enabled.', 'webinar-ignition' );
	} else {
		$info_note = __( 'Reminders and the spam score test use this sender — the same as your participants receive.', 'webinar-ignition' );
	}

	$message_html = '<div class="wi-pf-from-single">'
		. '<strong>' . esc_html__( 'Effective sender', 'webinar-ignition' ) . '</strong>'
		. '<div>' . esc_html( sprintf( __( 'Name: %s', 'webinar-ignition' ), $effective['name'] ) ) . '</div>'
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
		return array( 'key' => 'confirm_mail', 'status' => 'yellow', 'message' => sprintf( __( '%s: disabled — registrants will not receive a confirmation.', 'webinar-ignition' ), $label ), 'value' => 'off' );
	}
	$subj = isset( $webinar_data->email_signup_sbj ) ? trim( (string) $webinar_data->email_signup_sbj ) : '';
	$body = isset( $webinar_data->email_signup_body ) ? trim( (string) $webinar_data->email_signup_body ) : '';
	if ( '' === $subj || '' === $body ) {
		return array( 'key' => 'confirm_mail', 'status' => 'yellow', 'message' => sprintf( __( '%s: subject or body is empty.', 'webinar-ignition' ), $label ), 'value' => 'empty' );
	}
	return array( 'key' => 'confirm_mail', 'status' => 'green', 'message' => sprintf( __( '%s: enabled', 'webinar-ignition' ), $label ), 'value' => 'on' );
}

function wi_preflight_item_notification_slot( $webinar_id, $webinar_data, $num, $label, $wave_info = '' ) {
	$num = (int) $num;
	if ( ! is_object( $webinar_data ) ) {
		return array( 'key' => 'notif_slot_' . $num, 'status' => 'green', 'message' => $label . ': n/a', 'value' => 'n/a' );
	}
	$is_eg = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( $is_eg ) {
		if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
			$msg = sprintf( __( '%s: disabled', 'webinar-ignition' ), $label );
			return array( 'key' => 'notif_slot_' . $num, 'status' => 'yellow', 'message' => $msg, 'value' => 'off' );
		}
		$due = function_exists( 'wi_mail_notif_eg_count_due_leads' )
			? wi_mail_notif_eg_count_due_leads( $webinar_id, $webinar_data, $num, 72 )
			: 0;
		$threshold = (int) apply_filters( 'wi_eg_bulk_mail_stagger_threshold', 200, absint( $webinar_id ), $num );
		$st = 'green';
		$msg = sprintf( __( '%1$s: enabled — %2$d lead(s) due in 72 h', 'webinar-ignition' ), $label, $due );
		if ( $due >= $threshold ) {
			$st = 'yellow';
			$msg .= ' — ' . sprintf( __( 'wave queue recommended (≥ %d)', 'webinar-ignition' ), $threshold );
		} elseif ( 0 === $due ) {
			$msg = sprintf( __( '%1$s: enabled — no leads due in 72 h', 'webinar-ignition' ), $label );
		}
		return array(
			'key'     => 'notif_slot_' . $num,
			'status'  => $st,
			'message' => $msg,
			'value'   => 'due:' . $due,
		);
	}
	if ( isset( $webinar_data->{"email_notiff_{$num}"} ) && 'off' === $webinar_data->{"email_notiff_{$num}"} ) {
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
		$head        = ! empty( $wi_delivery['lines'][0] ) ? $wi_delivery['lines'][0] : sprintf( __( 'Status: %s', 'webinar-ignition' ), ucfirst( $status ) );
		$msg         = sprintf( '%s [%s] — %s', $label, $wi_delivery['mode_label'], $head );
		if ( '' !== $wave_info ) { $msg .= ' | ' . $wave_info; }
		if ( 'warn' === $wi_delivery['phase'] || 'failed' === $wi_delivery['phase'] ) {
			$st = 'yellow';
		} elseif ( 'sent' === $wi_delivery['phase'] ) {
			$st = 'green';
		}
	} else {
		$msg = sprintf( '%s — %s', $label, ucfirst( $status ) );
		if ( '' !== $wave_info ) { $msg .= ' | ' . $wave_info; }
	}
	if ( $due > 0 ) {
		$msg .= ' — ' . sprintf( __( '%d lead(s) due in 72 h', 'webinar-ignition' ), $due );
		$value = 'due:' . $due;
		if ( $due >= $threshold ) {
			$st = 'yellow';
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
