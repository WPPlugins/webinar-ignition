<?php
/**
 * WebinarIgnition usage insights — admin product activity to Groundhogg webhook.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_USAGE_INSIGHTS_WEBHOOK_URL' ) ) {
	define( 'WI_USAGE_INSIGHTS_WEBHOOK_URL', 'https://webinarignition.com/wp-json/gh/v4/webhooks/758-webhook-listener?token=I1WC6sP' );
}

/**
 * Allowed usage insight events.
 *
 * @return string[]
 */
function wi_usage_insights_allowed_events() {
	return array(
		'dashboard_opened',
		'webinar_created',
		'live_started',
		'evergreen_activated',
		'checklist_step_done',
		'checklist_completed',
		'session_summary',
	);
}

/**
 * Builder signal for Groundhogg support segments.
 *
 * @param string $event Event name.
 * @return string
 */
function wi_usage_insights_builder_signal( $event ) {
	switch ( $event ) {
		case 'webinar_created':
			return 'strong';
		case 'live_started':
		case 'evergreen_activated':
			return 'launched';
		default:
			return 'weak';
	}
}

/**
 * Whether usage insights may be sent from this site.
 *
 * Tobias 2026-11-09: die Nutzungssignale sind Teil des Dienstes, nicht eine Werbe-Einwilligung.
 * Deshalb haengt hier kein zweiter Haken mehr (wi_usage_insights_newsletter_allowed), sondern
 * nur noch der lokale Ausschalter und das Verbundensein mit dem Dienst. Der Haken im
 * Freemius-Fenster meint WebinarIgnition-Themen (Hilfe, Produkt-Updates, Angebote).
 *
 * @return bool
 */
function wi_usage_insights_is_enabled() {
	if ( defined( 'WI_USAGE_INSIGHTS_DISABLED' ) && WI_USAGE_INSIGHTS_DISABLED ) {
		return false;
	}

	if ( (int) get_option( 'wi_usage_insights_opt_out', 0 ) ) {
		return false;
	}

	// Signale gehen nur von einer Seite, die mit dem Dienst verbunden ist: entweder ueber die
	// Freemius-Registrierung oder ueber einen vorhandenen Lizenzschluessel. Der frueher hier
	// stehende Zweig 'legacy_default' liess eine Seite allein wegen einer alten Migration
	// senden, und das ist kein Verbundensein (Tobias 2026-11-09).
	if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is_registered() ) {
		return true;
	}

	if ( function_exists( 'wi_ai_relay_license_key' ) && '' !== wi_ai_relay_license_key() ) {
		return true;
	}

	return false;
}

/**
 * License plan slug for payload (no license keys).
 *
 * @return string
 */
function wi_usage_insights_license_plan() {
	if ( class_exists( 'WebinarignitionLicense' ) ) {
		$level = WebinarignitionLicense::webinarignition_get_license_level();
		if ( is_object( $level ) && ! empty( $level->name ) ) {
			return sanitize_key( (string) $level->name );
		}
		if ( is_object( $level ) && ! empty( $level->switch ) ) {
			return sanitize_key( (string) $level->switch );
		}
	}

	if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is_registered() ) {
		return sanitize_key( (string) webinarignition_fs()->get_plan_name() );
	}

	return 'free';
}

/**
 * The channel this site was first reached through by the AI connector (Etappe 10).
 *
 * Set once, by inc/wi-mcp-server.php, from the `wi_channel` the connector sends with every
 * request (`?src=chatgpt`, `claude`, `smithery`, …). Stored with autoload=false, so it costs
 * nothing on ordinary page loads.
 *
 * This is the missing link between "someone found us in ChatGPT" and "someone bought":
 * without it the Groundhogg contact only ever shows csv, Portal or Email in `lead_source`.
 *
 * @return string Sanitised channel label, or '' when this site has never been reached that way.
 */
function wi_usage_insights_channel() {
	return sanitize_key( (string) get_option( 'wi_mcp_channel', '' ) );
}

/**
 * Webhook destination URL.
 *
 * @return string
 */
function wi_usage_insights_webhook_url() {
	$url = WI_USAGE_INSIGHTS_WEBHOOK_URL;
	if ( defined( 'WI_USAGE_INSIGHTS_WEBHOOK_URL_OVERRIDE' ) && WI_USAGE_INSIGHTS_WEBHOOK_URL_OVERRIDE ) {
		$url = WI_USAGE_INSIGHTS_WEBHOOK_URL_OVERRIDE;
	}

	return (string) apply_filters( 'wi_usage_insights_webhook_url', $url );
}

/**
 * Campaign profile for Groundhogg (last webinar state).
 *
 * @param int $campaign_id Campaign ID.
 * @return array<string, mixed>
 */
function wi_usage_insights_campaign_profile( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	$profile     = array(
		'wi_webinar_type'     => '',
		'wi_page_layout'      => 'unknown',
		'wi_site_has_builder' => ( function_exists( 'wi_site_has_third_party_page_builder' ) && wi_site_has_third_party_page_builder() ) ? 1 : 0,
	);

	if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return $profile;
	}

	$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	if ( ! is_object( $data ) ) {
		return $profile;
	}

	$is_evergreen = false;
	if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $data ) ) {
		$is_evergreen = true;
	} else {
		$camtype = isset( $data->camtype ) ? sanitize_key( (string) $data->camtype ) : '';
		$is_evergreen = in_array( $camtype, array( 'auto', 'aievergreen' ), true );
	}
	$profile['wi_webinar_type'] = $is_evergreen ? 'evergreen' : 'live';

	$page_ids = array();
	if ( ! empty( $data->custom_registration_page ) ) {
		$page_ids = array_merge( $page_ids, array_map( 'absint', (array) $data->custom_registration_page ) );
	}
	if ( ! empty( $data->custom_thankyou_page ) ) {
		$page_ids = array_merge( $page_ids, array_map( 'absint', (array) $data->custom_thankyou_page ) );
	}
	$page_ids = array_values( array_unique( array_filter( $page_ids ) ) );

	$modes = array();
	foreach ( $page_ids as $pid ) {
		$mode = sanitize_key( (string) get_post_meta( $pid, '_wi_page_mode', true ) );
		if ( '' === $mode ) {
			$mode = 'unknown';
		}
		$modes[] = $mode;
	}

	if ( empty( $modes ) ) {
		$profile['wi_page_layout'] = 'native_gb';
	} elseif ( 1 === count( array_unique( $modes ) ) ) {
		$mode = $modes[0];
		if ( 'gb_sc_custom' === $mode ) {
			$profile['wi_page_layout'] = 'shortcode_custom';
		} elseif ( in_array( $mode, array( 'gutenberg', 'gb_native' ), true ) ) {
			$profile['wi_page_layout'] = 'native_gb';
		} else {
			$profile['wi_page_layout'] = $mode;
		}
	} else {
		$profile['wi_page_layout'] = 'mixed';
	}

	return $profile;
}

/**
 * Send a usage insight event (queues into session batch by default).
 *
 * @param string $event Event name.
 * @param array  $props Optional extra payload fields.
 */
function wi_usage_insights_send( $event, array $props = array() ) {
	if ( ! wi_usage_insights_is_enabled() ) {
		return;
	}
	if ( ! in_array( $event, wi_usage_insights_allowed_events(), true ) ) {
		return;
	}

	if ( ! is_admin() && 'dashboard_opened' !== $event ) {
		return;
	}

	if ( function_exists( 'wi_usage_insights_queue_event' ) ) {
		wi_usage_insights_queue_event( $event, $props );
		return;
	}

	wi_usage_insights_send_immediate( $event, $props );
}

/**
 * Immediate single-event POST (legacy / batch disabled).
 *
 * @param string $event Event name.
 * @param array  $props Optional extra payload fields.
 */
function wi_usage_insights_send_immediate( $event, array $props = array() ) {
	if ( ! wi_usage_insights_is_enabled() ) {
		return;
	}
	if ( ! in_array( $event, wi_usage_insights_allowed_events(), true ) ) {
		return;
	}

	if ( ! is_admin() && 'dashboard_opened' !== $event ) {
		return;
	}

	if ( 'session_summary' === $event ) {
		return;
	}

	$url = wi_usage_insights_webhook_url();
	if ( '' === $url ) {
		return;
	}

	$meta = isset( $props['meta'] ) && is_array( $props['meta'] ) ? $props['meta'] : array();
	unset( $props['meta'] );

	$builder_signal = wi_usage_insights_builder_signal( $event );

	$event_at = gmdate( 'c' );
	$payload = array_merge(
		array(
			'email'                => sanitize_email( get_option( 'admin_email' ) ),
			'wi_event_type'        => sanitize_key( $event ),
			'wi_last_event'        => sanitize_key( $event ),
			'wi_last_activity_at'  => $event_at,
			'wi_site_url'          => home_url(),
			'wi_plugin_version'    => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'wi_license_plan'      => wi_usage_insights_license_plan(),
			'wi_highest_signal'    => $builder_signal,
			'wi_campaign_id'       => 0,
			'context'              => '',
			'camtype'              => '',
		),
		$props
	);

	if ( isset( $payload['campaign_id'] ) ) {
		$payload['wi_campaign_id'] = absint( $payload['campaign_id'] );
		unset( $payload['campaign_id'] );
	}
	if ( ! empty( $payload['wi_campaign_id'] ) && function_exists( 'wi_usage_insights_checklist_snapshot' ) ) {
		$checklist_row = wi_usage_insights_checklist_snapshot( (int) $payload['wi_campaign_id'] );
		if ( isset( $checklist_row['preflight_score'] ) && null !== $checklist_row['preflight_score'] ) {
			$payload['wi_preflight_score'] = absint( $checklist_row['preflight_score'] );
		}
	}
	if ( ! empty( $payload['wi_campaign_id'] ) && function_exists( 'wi_usage_insights_campaign_profile' ) ) {
		$payload = array_merge( $payload, wi_usage_insights_campaign_profile( (int) $payload['wi_campaign_id'] ) );
	}
	if ( ! empty( $payload['context'] ) ) {
		$payload['wi_context'] = sanitize_key( (string) $payload['context'] );
		unset( $payload['context'] );
	}
	if ( ! empty( $payload['camtype'] ) ) {
		$payload['wi_camtype'] = sanitize_key( (string) $payload['camtype'] );
		unset( $payload['camtype'] );
	}
	unset( $payload['meta'] );

	// Etappe 10: der Kanal, ueber den dieser Gastgeber gekommen ist. Nur wenn er bekannt ist —
	// sonst bliebe im Webhook ein leeres Feld stehen, das wie "unbekannt" aussieht und jede
	// Auswertung verzerrt. Der Wert ist ein Label (chatgpt, claude, …), kein Personenbezug.
	$wi_channel = wi_usage_insights_channel();
	if ( '' !== $wi_channel ) {
		$payload['wi_channel'] = $wi_channel;
	}

	wp_remote_post(
		$url,
		array(
			'timeout'  => 3,
			'blocking' => false,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode( $payload ),
		)
	);
}

/**
 * One-time schema migration for legacy sites.
 */
function wi_usage_insights_maybe_migrate() {
	if ( (int) get_option( 'wi_usage_insights_schema_version', 0 ) >= 1 ) {
		return;
	}

	if ( false === get_option( 'wi_usage_insights_consent', false ) ) {
		global $wpdb;

		$table         = $wpdb->prefix . 'webinarignition';
		$has_campaigns = 0;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			$has_campaigns = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		}

		if ( $has_campaigns > 0
			|| ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is_registered() ) ) {
			update_option( 'wi_usage_insights_consent', 'legacy_default', false );
		}
	}

	update_option( 'wi_usage_insights_schema_version', 1, false );
}

/**
 * Dashboard view context from admin URL.
 *
 * @return string
 */
function wi_usage_insights_dashboard_context() {
	if ( isset( $_GET['create'] ) ) {
		return 'create';
	}
	if ( isset( $_GET['id'] ) ) {
		return 'edit';
	}

	return 'list';
}

/**
 * Record dashboard_opened (debounced per user per 24h).
 */
function wi_usage_insights_on_dashboard_load() {
	if ( ! wi_usage_insights_is_enabled() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}

	$user_id = get_current_user_id();
	if ( $user_id < 1 ) {
		return;
	}

	wi_usage_insights_send(
		'dashboard_opened',
		array(
			'context' => wi_usage_insights_dashboard_context(),
			'meta'    => array(
				'context' => wi_usage_insights_dashboard_context(),
			),
		)
	);
}

/**
 * Record webinar_created and optional evergreen_activated.
 *
 * @param int|string $campaign_id Campaign ID.
 */
function wi_usage_insights_on_campaign_created( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}

	$clone   = isset( $_POST['cloneapp'] ) ? sanitize_key( wp_unslash( $_POST['cloneapp'] ) ) : '';
	$camtype = $clone;

	wi_usage_insights_send(
		'webinar_created',
		array(
			'campaign_id' => $campaign_id,
			'camtype'       => $camtype,
			'meta'          => array(
				'camtype' => $camtype,
			),
		)
	);

	$is_evergreen = in_array( $clone, array( 'auto', 'aievergreen' ), true );
	if ( ! $is_evergreen && class_exists( 'WebinarignitionManager' ) ) {
		$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( is_object( $data ) && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $data ) ) {
			$is_evergreen = true;
			$camtype      = isset( $data->camtype ) ? sanitize_key( (string) $data->camtype ) : 'auto';
		}
	}

	if ( $is_evergreen ) {
		wi_usage_insights_send(
			'evergreen_activated',
			array(
				'campaign_id' => $campaign_id,
				'camtype'       => $camtype,
				'meta'          => array(
					'camtype' => $camtype,
				),
			)
		);
	}
}

/**
 * Record live_started transition.
 *
 * @param int    $campaign_id Campaign ID.
 * @param string $old_switch  Previous switch value.
 */
function wi_usage_insights_on_live_started( $campaign_id, $old_switch = '' ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return;
	}

	wi_usage_insights_send(
		'live_started',
		array(
			'campaign_id' => $campaign_id,
			'meta'          => array(
				'old_switch' => sanitize_key( (string) $old_switch ),
			),
		)
	);
}


/**
 * Record checklist step or completion into session queue.
 *
 * @param int    $campaign_id Campaign ID.
 * @param string $step_id     Step key.
 * @param bool   $done        Done state.
 * @param bool   $is_complete All required steps done.
 */
function wi_usage_insights_on_checklist_changed( $campaign_id, $step_id, $done, $is_complete = false ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! $done ) {
		return;
	}

	$step_number = function_exists( 'wi_usage_insights_checklist_step_number' )
		? wi_usage_insights_checklist_step_number( $step_id )
		: 0;

	wi_usage_insights_send(
		'checklist_step_done',
		array(
			'campaign_id'  => $campaign_id,
			'step_id'      => sanitize_key( (string) $step_id ),
			'step_number'  => $step_number,
		)
	);

	if ( $is_complete ) {
		wi_usage_insights_send(
			'checklist_completed',
			array(
				'campaign_id' => $campaign_id,
			)
		);
	}
}

/**
 * Freemius connect, link consent to opt-in.
 *
 * Tobias 2026-11-09 (Uebergabe Abschnitt 17): das Verbinden setzt keinen Ausstieg zurueck.
 * Wer die Nutzungssignale abgeschaltet hat, bleibt abgeschaltet, auch wenn sich die Seite
 * spaeter neu verbindet. Der Ausstieg wird nur noch durch den Gastgeber selbst aufgehoben,
 * mit dem Schalter auf der Einstellungsseite.
 */
function wi_usage_insights_on_freemius_connected() {
	update_option( 'wi_usage_insights_consent', 'freemius', false );
}

/**
 * Register Freemius after_account_connection hook (FS loads on init).
 */
function wi_usage_insights_register_freemius_hooks() {
	if ( function_exists( 'webinarignition_fs' ) ) {
		webinarignition_fs()->add_action( 'after_account_connection', 'wi_usage_insights_on_freemius_connected' );
	}
}

/**
 * Register hooks.
 */
function wi_usage_insights_init() {
	if ( is_admin() ) {
		add_action( 'admin_init', 'wi_usage_insights_maybe_migrate', 5 );
		add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_usage_insights_on_dashboard_load', 20 );
	}

	add_action( 'webinarignition_campaign_created', 'wi_usage_insights_on_campaign_created', 50, 1 );
	add_action( 'wi_usage_insights_checklist_changed', 'wi_usage_insights_on_checklist_changed', 10, 4 );
}

add_action( 'plugins_loaded', 'wi_usage_insights_init', 25 );
add_action( 'webinarignition_fs_loaded', 'wi_usage_insights_register_freemius_hooks' );
add_action( 'init', 'wi_usage_insights_register_freemius_hooks', 25 );
