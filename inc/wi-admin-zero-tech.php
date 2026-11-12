<?php
/**
 * Admin zero-tech UX — setup checklist, advanced mode, body class.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the current admin user wants advanced technical UI visible.
 *
 * @param int $user_id User ID (0 = current).
 * @return bool
 */
function wi_admin_advanced_mode_enabled( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id ) {
		return false;
	}
	return 'yes' === get_user_meta( $user_id, 'wi_admin_advanced_mode', true );
}

/**
 * @param string $classes Space-separated admin body classes.
 * @return string
 */
function wi_admin_body_class_advanced_mode( $classes ) {
	if ( wi_admin_advanced_mode_enabled() ) {
		$classes .= ' wi-admin-advanced-mode-on';
	} else {
		$classes .= ' wi-admin-advanced-mode-off';
	}
	return $classes;
}
add_filter( 'admin_body_class', 'wi_admin_body_class_advanced_mode' );

/**
 * Creation timestamp for setup checklist eligibility (dashboard row or DB).
 *
 * @param int         $webinar_id Webinar ID.
 * @param object|null $data       Dashboard row object.
 * @return int Unix timestamp or 0 if unknown.
 */
function wi_setup_checklist_get_created_timestamp( $webinar_id, $data = null ) {
	$webinar_id  = absint( $webinar_id );
	$created_str = '';

	if ( is_object( $data ) && ! empty( $data->created ) ) {
		$created_str = (string) $data->created;
	}

	if ( '' === $created_str && $webinar_id > 0 ) {
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition';
		$row   = $wpdb->get_var( $wpdb->prepare( "SELECT created FROM {$table} WHERE ID = %d", $webinar_id ) );
		if ( is_string( $row ) && '' !== $row ) {
			$created_str = $row;
		}
	}

	if ( '' === $created_str ) {
		return 0;
	}

	$ts = strtotime( $created_str );
	return $ts ? (int) $ts : 0;
}

/**
 * Whether a campaign was created or last saved within the given number of days.
 *
 * @param int         $webinar_id Webinar ID.
 * @param object|null $data       Dashboard row object.
 * @param int         $max_days   Age limit in days; 0 or less means no limit.
 * @return bool
 */
function wi_setup_checklist_within_max_age( $webinar_id, $data, $max_days ) {
	$max_days = (int) $max_days;
	if ( $max_days <= 0 ) {
		return true;
	}

	$created_ts = wi_setup_checklist_get_created_timestamp( $webinar_id, $data );
	$last_saved = wi_campaign_get_admin_saved_timestamp( $webinar_id );
	$eligible_ts = max( $created_ts, $last_saved );
	if ( $eligible_ts <= 0 ) {
		return false;
	}

	$cutoff = time() - ( $max_days * DAY_IN_SECONDS );
	return $eligible_ts >= $cutoff;
}

/**
 * Whether the Tab1 setup checklist should appear.
 *
 * No age limit by default any more. The panel inside the "Registration pages reviewed" step is
 * the only place where a host can set the default registration page, switch a registration page
 * on or off, and attach or detach one. Hiding the checklist after 14 days took that setting away
 * from every campaign older than two weeks — on staging that was 193 of 213 campaigns.
 *
 * The filter stays, so a site that wants the old behaviour back can set it to 14 again. The
 * separate saving the age limit used to buy on the campaign LIST lives in
 * wi_setup_checklist_list_badge() now, under its own filter.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar data object.
 * @param object|null $data         Dashboard row object.
 * @return bool
 */
function wi_setup_checklist_should_show( $webinar_id, $webinar_data = null, $data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return false;
	}

	return wi_setup_checklist_within_max_age( $webinar_id, $data, (int) apply_filters( 'wi_setup_checklist_max_age_days', 0 ) );
}

/**
 * @param int $webinar_id Webinar ID.
 * @return int Unix timestamp of last campaign option save (0 if unknown).
 */
function wi_campaign_get_admin_saved_timestamp( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return 0;
	}
	return (int) get_option( 'wi_campaign_admin_saved_at_' . $webinar_id, 0 );
}

/**
 * @param int $webinar_id Webinar ID.
 */
function wi_campaign_touch_admin_saved_at( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return;
	}
	update_option( 'wi_campaign_admin_saved_at_' . $webinar_id, time(), false );
	// Dieser Zeitstempel ist das Sortierfeld der Webinar-Liste. Der Listen-Index
	// (inc/wi-campaign-index.php) haelt eine Kopie davon, also muss er danach neu gebaut
	// werden, sonst steht die eben gespeicherte Kampagne weiter an ihrer alten Stelle.
	if ( function_exists( 'wi_campaign_index_mark_dirty' ) ) {
		wi_campaign_index_mark_dirty();
	}
}

/**
 * Dashboard URL that opens Tab1 and scrolls to the setup checklist (page-builder return path).
 *
 * @param int    $webinar_id Webinar ID.
 * @param string $setup_step Optional checklist step id (e.g. registration).
 * @return string
 */
function wi_dashboard_setup_checklist_url( $webinar_id, $setup_step = 'registration' ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return admin_url( 'admin.php?page=webinarignition-dashboard' );
	}
	$args = array(
		'page'               => 'webinarignition-dashboard',
		'id'                 => $webinar_id,
		'wi_tab'             => 'tab1',
		'wi_setup_checklist' => '1',
	);
	$setup_step = sanitize_key( (string) $setup_step );
	if ( '' !== $setup_step ) {
		$args['wi_setup_step'] = $setup_step;
	}
	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * @param int $webinar_id Webinar ID.
 * @return array<string, bool>
 */
function wi_setup_checklist_get_manual_done( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return array();
	}
	$stored = get_option( 'wi_setup_checklist_manual_' . $webinar_id, array() );
	return is_array( $stored ) ? array_map( 'wp_validate_boolean', $stored ) : array();
}

/**
 * Checklist step IDs (single source).
 *
 * @return string[]
 */
function wi_setup_checklist_step_ids() {
	return array(
		'registration',
		'thankyou',
		'video',
		'emails',
		'lead_transfer',
		'preflight',
		'participant_journey',
	);
}

/**
 * Optional sub-step keys (manual checkboxes, not counted in required progress).
 *
 * @return string[]
 */
function wi_setup_checklist_sub_step_ids() {
	return array(
		'participant_journey_working',
		'lead_transfer_webhook',
		'lead_transfer_html',
		'lead_transfer_admin',
	);
}

/**
 * Step ids allowed for manual save (main + sub).
 *
 * @return string[]
 */
function wi_setup_checklist_allowed_manual_step_ids() {
	return array_merge( wi_setup_checklist_step_ids(), wi_setup_checklist_sub_step_ids(), wi_setup_checklist_dynamic_kind_ids() );
}

/**
 * Registry of checklist points that are not fixed steps — they appear only when
 * something we found *while running* calls for one, not at every build (AO follow-up,
 * 2026-07-30: a host's certificate had been dead for nine years and nobody, us included,
 * had ever said so). Each kind is checked, added and cleared on its own; `host_site_ssl`
 * is the first tenant, not the only one this list is meant to hold.
 *
 * Filterable so a later finding (for example "her site did not answer at all") can
 * register itself here without editing this file.
 *
 * @return string[]
 */
function wi_setup_checklist_dynamic_kind_ids() {
	return apply_filters( 'wi_setup_checklist_dynamic_kind_ids', array( 'host_site_ssl' ) );
}

/**
 * Checklist points that exist only because something was found while running, not
 * because every webinar has one — see wi_setup_checklist_dynamic_kind_ids() above.
 * A point that resolves itself (the site answers again) is left out here on its own,
 * without the host having to dismiss it; wi_agent_note_site_ssl_finding() is what clears
 * the underlying record the next time we happen to read that page.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object.
 * @return array<int, array<string, mixed>> Items in the same shape as the fixed ones above.
 */
function wi_setup_checklist_get_dynamic_items( $webinar_id, $webinar_data ) {
	$items = array();

	$ssl_url = wi_setup_checklist_host_site_ssl_url( $webinar_data );
	if ( '' !== $ssl_url ) {
	$items[] = array(
		'id'      => 'host_site_ssl',
		'dynamic' => true,
		// #J11 (Tobias A, 2026-08-30): the address may be the host's customer, a partner or a
		// reference site, not the host's own domain — so the text never claims ownership.
		// The site root is still shown, because a dead certificate is worth knowing either way.
		'label'   => __( 'This site needs a certificate check', 'webinar-ignition' ),
		'hint'    => _x( 'This site is currently only reachable without encryption. Visitors see a warning when they get there. Its web host can usually fix this within minutes.', 'admin_marketing', 'webinar-ignition' ),
		'group'   => 'required',
		'url'     => $ssl_url,
		'external'=> true,
		'cta'     => __( 'Open the site', 'webinar-ignition' ),
	);
	}

	return apply_filters( 'wi_setup_checklist_dynamic_items', $items, $webinar_id, $webinar_data );
}

/**
 * Which of the host's own pages currently carries an open "https is broken" finding —
 * '' when there is nothing to say.
 *
 * Two looks, because the two halves used to point at different things (E-136, measured
 * 2026-08-11 on staging): the finding is remembered by the HOSTNAME of an address the host
 * typed into the chat, while the campaign field wi_reference_url is filled by the AI create
 * path alone. On the test server that was 1 campaign of 209 with a reference url — and the
 * one host whose certificate has been dead since 2017 was not among them, so the point she
 * was built for could never have reached her.
 *
 * The order stays: the campaign field first (it is the host's own site as SHE attached it),
 * the conversation second. Reading the rolling turn log is only worth it when a finding
 * exists at all — the findings option is 166 bytes, the turn log 365 KB, so the small one
 * decides whether the big one is read.
 *
 * The conversation look asks for OWNERSHIP, not for a mention. Only the reference_url the
 * agent recorded as a fact counts — the page this webinar is being built from — never every
 * address in the host's messages. She also pastes tidycal.com, a webhook tester, a partner's
 * page; a required checklist line saying "Your site" about someone else's domain is a false
 * statement, and this text claims ownership twice ("Your site", "Open your site"). Measured
 * on staging 2026-08-11: 9 recorded reference_url facts, and the host whose certificate has
 * been dead since 2017 is among them three times — so asking for the fact keeps the reach
 * and drops the strangers.
 *
 * @param object|null $webinar_data Campaign object.
 * @return string Site root to show, '' when the checklist should stay silent.
 */
function wi_setup_checklist_host_site_ssl_url( $webinar_data ) {
	if ( ! function_exists( 'wi_agent_site_has_ssl_finding' ) ) {
		return '';
	}

	$reference_url = is_object( $webinar_data ) && ! empty( $webinar_data->wi_reference_url )
		? (string) $webinar_data->wi_reference_url
		: '';
	if ( '' !== $reference_url && wi_agent_site_has_ssl_finding( $reference_url ) ) {
		return wi_setup_checklist_site_root_url( $reference_url );
	}

	$findings = get_option( 'wi_agent_site_ssl_findings', array() );
	if ( ! is_array( $findings ) || empty( $findings ) ) {
		return '';
	}
	if ( ! function_exists( 'wi_agent_turn_log_get' ) ) {
		return '';
	}

	// Only what THIS host wrote himself. Another admin's conversation is not his site.
	$user_id = get_current_user_id();
	if ( $user_id < 1 ) {
		return '';
	}
	$limit = function_exists( 'wi_agent_turn_log_max' ) ? wi_agent_turn_log_max() : 300;
	$rows  = wi_agent_turn_log_get( $limit, 'chat_turn' );
	for ( $i = count( $rows ) - 1; $i >= 0; $i-- ) {
		$row = $rows[ $i ];
		if ( ! is_array( $row ) || ! isset( $row['user'] ) || (int) $row['user'] !== $user_id ) {
			continue;
		}
		$fact = isset( $row['data']['facts_diff']['reference_url'] )
			? (string) $row['data']['facts_diff']['reference_url']
			: '';
		if ( '' === $fact ) {
			continue;
		}
		if ( wi_agent_site_has_ssl_finding( $fact ) ) {
			return wi_setup_checklist_site_root_url( $fact );
		}
	}

	return '';
}

/**
 * Scheme and host of a URL, nothing else — '' when there is no host to show.
 *
 * The finding is remembered per HOST, so the button has to open the site, not the exact page
 * that happened to be read. Measured 2026-08-11: the recorded address carried a whole query
 * chain with unresolved placeholders (?email={EMAIL}&name={FIRSTNAME}), which is a confusing
 * thing to hand a host who was asked to check her certificate.
 *
 * @param string $url Any URL.
 * @return string scheme://host[:port], or '' when unparsable.
 */
function wi_setup_checklist_site_root_url( $url ) {
	$parts = wp_parse_url( (string) $url );
	if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
		return '';
	}
	$scheme = ! empty( $parts['scheme'] ) ? $parts['scheme'] : 'http';
	$port   = ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
	return $scheme . '://' . $parts['host'] . $port;
}

/**
 * Whether any site webhook is active.
 *
 * @return bool
 */
function wi_setup_checklist_has_active_webhooks() {
	global $wpdb;
	$table = $wpdb->prefix . 'webinarignition_webhooks';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE is_active = 1" ) > 0;
}

/**
 * Whether HTML/AR subscription URL is configured on the campaign.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_has_html_subscription( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$ar_url = isset( $webinar_data->ar_url ) ? trim( (string) $webinar_data->ar_url ) : '';
	return '' !== $ar_url;
}

/**
 * Whether admin registration notification email is enabled.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_has_admin_notification( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$show = isset( $webinar_data->get_registration_notices_state ) && 'show' === (string) $webinar_data->get_registration_notices_state;
	if ( ! $show ) {
		return false;
	}
	return wi_registration_notice_can_send( $webinar_data );
}

/**
 * Sub-checkboxes after incognito test (transfer paths configured on this site/campaign).
 *
 * @param object|null $webinar_data Campaign object.
 * @return array<int, array{id:string,label:string,group:string}>
 */
function wi_setup_checklist_lead_transfer_verify_sub_steps( $webinar_data ) {
	$subs = array();
	if ( wi_setup_checklist_has_active_webhooks() ) {
		$subs[] = array(
			'id'    => 'lead_transfer_webhook',
			'label' => __( 'Webhook: lead received after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	if ( wi_setup_checklist_has_html_subscription( $webinar_data ) ) {
		$subs[] = array(
			'id'    => 'lead_transfer_html',
			'label' => __( 'HTML subscription: lead transferred after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	if ( wi_setup_checklist_has_admin_notification( $webinar_data ) ) {
		$subs[] = array(
			'id'    => 'lead_transfer_admin',
			'label' => __( 'Admin notification: email received after test signup', 'webinar-ignition' ),
			'group' => 'optional-sub',
		);
	}
	return $subs;
}

/**
 * Sub-checkboxes for participant journey (incognito test + transfer verify).
 *
 * @param object|null $webinar_data Campaign object.
 * @return array<int, array{id:string,label:string,group:string}>
 */
function wi_setup_checklist_participant_journey_sub_steps( $webinar_data ) {
	$subs = array(
		array(
			'id'    => 'participant_journey_working',
			'label' => __( 'User journey working', 'webinar-ignition' ),
			'group' => 'required-sub',
		),
	);
	return array_merge( $subs, wi_setup_checklist_lead_transfer_verify_sub_steps( $webinar_data ) );
}

/**
 * Step group: required (progress bar) vs optional.
 *
 * @param string $step_id Step key.
 * @return string required|optional
 */
function wi_setup_checklist_step_group( $step_id ) {
	$optional = array( 'lead_transfer' );
	return in_array( $step_id, $optional, true ) ? 'optional' : 'required';
}

/**
 * Whether campaign has a real video/live source (not starter placeholder only).
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_video_is_set( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$starter_urls = array(
		'https://demo.webinarignition.com/wp-content/uploads/wi-15-demo-woo-3-optim.mp4',
	);
	$integration = isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '';
	$embed       = isset( $webinar_data->webinar_live_video ) ? trim( (string) $webinar_data->webinar_live_video ) : '';
	$youtube     = isset( $webinar_data->webinar_youtube_url ) ? trim( (string) $webinar_data->webinar_youtube_url ) : '';
	$iframe      = isset( $webinar_data->webinar_iframe_source ) ? trim( (string) $webinar_data->webinar_iframe_source ) : '';
	$auto_url    = isset( $webinar_data->auto_video_url ) ? trim( (string) $webinar_data->auto_video_url ) : '';
	$auto_url2   = isset( $webinar_data->auto_video_url2 ) ? trim( (string) $webinar_data->auto_video_url2 ) : '';
	$hms_tmpl    = isset( $webinar_data->hunderedms_template ) ? trim( (string) $webinar_data->hunderedms_template ) : '';
	$hms_sub     = isset( $webinar_data->hundered_ms_template_subdomain ) ? trim( (string) $webinar_data->hundered_ms_template_subdomain ) : '';
	$hms_room    = isset( $webinar_data->hunderedms_template_room_id ) ? trim( (string) $webinar_data->hunderedms_template_room_id ) : '';
	$daily_room  = isset( $webinar_data->wi_daily_room_name ) ? trim( (string) $webinar_data->wi_daily_room_name ) : '';

	if ( '' !== $embed || '' !== $youtube || '' !== $iframe ) {
		return true;
	}
	if ( '' !== $auto_url && ! in_array( $auto_url, $starter_urls, true ) ) {
		return true;
	}
	if ( '' !== $auto_url2 && ! in_array( $auto_url2, $starter_urls, true ) ) {
		return true;
	}
	if ( '100_ms_integration' === $integration || '' !== $hms_tmpl || '' !== $hms_sub || '' !== $hms_room ) {
		return true;
	}
	if ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
		return true;
	}
	if ( 'daily_integration' === $integration || '' !== $daily_room ) {
		return true;
	}
	if ( function_exists( 'wi_webinar_uses_daily_video_integration' ) && wi_webinar_uses_daily_video_integration( $webinar_data ) ) {
		return true;
	}
	return false;
}

/**
 * Human-readable auto-detect result for the video checklist step.
 *
 * @param object|null $webinar_data Campaign object.
 * @return string Empty when video is not set.
 */
function wi_setup_checklist_video_auto_detect_label( $webinar_data ) {
	if ( ! wi_setup_checklist_video_is_set( $webinar_data ) ) {
		return '';
	}

	$starter_urls = array(
		'https://demo.webinarignition.com/wp-content/uploads/wi-15-demo-woo-3-optim.mp4',
	);
	$auto_url    = isset( $webinar_data->auto_video_url ) ? trim( (string) $webinar_data->auto_video_url ) : '';
	$auto_url2   = isset( $webinar_data->auto_video_url2 ) ? trim( (string) $webinar_data->auto_video_url2 ) : '';
	$has_real_auto = ( '' !== $auto_url && ! in_array( $auto_url, $starter_urls, true ) )
		|| ( '' !== $auto_url2 && ! in_array( $auto_url2, $starter_urls, true ) );

	$use_global = function_exists( 'wi_streaming_use_global_100ms' ) && wi_streaming_use_global_100ms( $webinar_data );
	$scope      = $use_global
		? __( 'global settings', 'webinar-ignition' )
		: __( 'individual settings', 'webinar-ignition' );

	$live_type = '';
	if ( function_exists( 'wi_infer_current_webinar_streaming_type' ) ) {
		$live_type = wi_infer_current_webinar_streaming_type( $webinar_data );
	} elseif ( function_exists( 'wi_get_effective_video_integration_for_display' ) ) {
		$live_type = wi_get_effective_video_integration_for_display( $webinar_data );
	} else {
		$live_type = isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '';
		if ( 'video_sdk' === $live_type ) {
			$live_type = '100_ms_integration';
		}
	}

	if ( '' === $live_type && $use_global && function_exists( 'wi_get_global_streaming_profile' ) ) {
		$global_profile = wi_get_global_streaming_profile();
		$live_type      = isset( $global_profile['video_integration'] ) ? (string) $global_profile['video_integration'] : '';
	}

	if ( '' === $live_type && function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
		$live_type = '100_ms_integration';
	}

	if ( '' === $live_type && $has_real_auto ) {
		return sprintf(
			/* translators: %s: individual settings */
			__( 'Recording from %s', 'webinar-ignition' ),
			__( 'individual settings', 'webinar-ignition' )
		);
	}

	$video_type = '';
	if ( $use_global && function_exists( 'wi_get_global_streaming_profile' ) ) {
		$global_profile = wi_get_global_streaming_profile();
		$video_type     = isset( $global_profile['webinar_video_type_toggle'] ) ? (string) $global_profile['webinar_video_type_toggle'] : '';
	} elseif ( function_exists( 'wi_resolve_webinar_video_type_toggle_for_display' ) ) {
		$video_type = wi_resolve_webinar_video_type_toggle_for_display( $webinar_data );
	} else {
		$video_type = isset( $webinar_data->webinar_video_type_toggle ) ? (string) $webinar_data->webinar_video_type_toggle : '';
	}

	if ( '100_ms_integration' === $live_type ) {
		return sprintf(
			/* translators: %s: global settings or individual settings */
			__( '100ms from %s', 'webinar-ignition' ),
			$scope
		);
	}

	if ( 'daily_integration' === $live_type ) {
		return sprintf(
			/* translators: %s: global settings or individual settings */
			__( 'Daily.co from %s', 'webinar-ignition' ),
			$scope
		);
	}

	if ( 'embeded_video' === $live_type ) {
		if ( 'youtube' === $video_type ) {
			return sprintf(
				/* translators: %s: global settings or individual settings */
				__( 'YT from %s', 'webinar-ignition' ),
				$scope
			);
		}
		return sprintf(
			/* translators: %s: global settings or individual settings */
			__( 'Embedded video from %s', 'webinar-ignition' ),
			$scope
		);
	}

	if ( $has_real_auto ) {
		return sprintf(
			/* translators: %s: individual settings */
			__( 'Recording from %s', 'webinar-ignition' ),
			__( 'individual settings', 'webinar-ignition' )
		);
	}

	return __( 'Detected automatically', 'webinar-ignition' );
}



/**
 * Whether the campaign is published (not draft).
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_webinar_is_published( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return false;
	}
	$status = isset( $webinar_data->webinar_status ) ? (string) $webinar_data->webinar_status : 'published';
	return 'draft' !== $status;
}

/**
 * Checklist label for participant journey (reflects publish state).
 *
 * @param object|null $webinar_data Campaign object.
 * @return string
 */
function wi_setup_checklist_participant_journey_label( $webinar_data ) {
	if ( wi_setup_checklist_webinar_is_published( $webinar_data ) ) {
		return __( 'Published webinar and Participant journey tested in incognito', 'webinar-ignition' );
	}
	return __( 'Publish webinar and Participant journey tested in incognito', 'webinar-ignition' );
}

/**
 * Headline when required setup steps are complete.
 *
 * @return string
 */
function wi_setup_checklist_complete_success_message() {
	return __( 'Share your webinar live and get first leads', 'webinar-ignition' );
}


/**
 * Preflight score threshold for setup checklist (strictly over this value).
 *
 * @return int
 */
function wi_setup_checklist_preflight_threshold() {
	return 90;
}

/**
 * Last known preflight score for a webinar (from history).
 *
 * @param int $webinar_id Webinar ID.
 * @return int|null Score 0–100, or null if never checked.
 */
function wi_setup_checklist_preflight_score( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return null;
	}
	$history = get_option( 'wi_preflight_history', array() );
	if ( ! is_array( $history ) || empty( $history ) ) {
		return null;
	}
	for ( $i = count( $history ) - 1; $i >= 0; $i-- ) {
		if ( ! isset( $history[ $i ]['webinar_id'], $history[ $i ]['score'] ) ) {
			continue;
		}
		if ( absint( $history[ $i ]['webinar_id'] ) === $webinar_id ) {
			return (int) $history[ $i ]['score'];
		}
	}
	return null;
}

/**
 * Whether preflight checklist step is auto-done.
 *
 * @param int $webinar_id Webinar ID.
 * @return bool
 */
function wi_setup_checklist_preflight_is_done( $webinar_id ) {
	if ( ! function_exists( 'wi_preflight_enabled' ) || ! wi_preflight_enabled() ) {
		return false;
	}
	$score = wi_setup_checklist_preflight_score( $webinar_id );
	return null !== $score && $score > wi_setup_checklist_preflight_threshold();
}

/**
 * Preflight auto-state for checklist JS (over|under).
 *
 * @param int      $webinar_id Webinar ID.
 * @param int|null $score      Optional score override.
 * @return string over|under
 */
function wi_setup_checklist_preflight_auto_state( $webinar_id, $score = null ) {
	if ( null === $score ) {
		$score = wi_setup_checklist_preflight_score( $webinar_id );
	}
	return ( null !== $score && (int) $score > wi_setup_checklist_preflight_threshold() ) ? 'over' : 'under';
}

/**
 * Sync preflight checklist manual done with score (check/uncheck once per state change).
 *
 * @param int      $webinar_id Webinar ID.
 * @param int|null $score      Optional score override.
 */
function wi_setup_checklist_sync_preflight_manual( $webinar_id, $score = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! function_exists( 'wi_preflight_enabled' ) || ! wi_preflight_enabled() ) {
		return;
	}
	if ( null === $score ) {
		$score = wi_setup_checklist_preflight_score( $webinar_id );
	}
	$should_done = null !== $score && (int) $score > wi_setup_checklist_preflight_threshold();
	$manual      = wi_setup_checklist_get_manual_done( $webinar_id );
	$current     = ! empty( $manual['preflight'] );
	if ( $should_done === $current ) {
		return;
	}
	wi_setup_checklist_set_manual_done( $webinar_id, 'preflight', $should_done );
}

/**
 * Dynamic hint HTML for preflight checklist step.
 *
 * @param int $webinar_id Webinar ID.
 * @return string
 */
function wi_setup_checklist_preflight_hint_html( $webinar_id ) {
	$score       = wi_setup_checklist_preflight_score( $webinar_id );
	$threshold   = wi_setup_checklist_preflight_threshold();
	$pct_display = null === $score ? '—' : ( (string) $score . '%' );
	$pct_span    = '<span id="wi-setup-preflight-pct" data-wi-preflight-threshold="' . esc_attr( (string) $threshold ) . '">' . esc_html( $pct_display ) . '</span>';
	return sprintf(
		/* translators: 1: preflight threshold (e.g. 90%), 2: current preflight percentage (may include HTML span). */
		_x( 'Get Preflight above %1$s so mail and reminders are ready. Right now it is %2$s.', 'admin_marketing', 'webinar-ignition' ),
		'90%',
		$pct_span
	);
}

/**
 * Auto-detected done state for a checklist step.
 *
 * @param string      $step_id      Step key.
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_item_auto_done( $step_id, $webinar_data ) {
	if ( 'video' === $step_id ) {
		return wi_setup_checklist_video_is_set( $webinar_data );
	}
	if ( 'lead_transfer' === $step_id && function_exists( 'wi_lead_transfer_is_webhooks_only_optimal' ) ) {
		return wi_lead_transfer_is_webhooks_only_optimal( $webinar_data );
	}
	if ( 'preflight' === $step_id ) {
		$wid = is_object( $webinar_data ) && ! empty( $webinar_data->id ) ? absint( $webinar_data->id ) : 0;
		return wi_setup_checklist_preflight_is_done( $wid );
	}
	return false;
}

/**
 * Effective done: manual checkbox OR auto-detect.
 *
 * @param string      $step_id      Step key.
 * @param array       $manual_done  Stored manual flags.
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_setup_checklist_item_is_done( $step_id, $manual_done, $webinar_data ) {
	if ( ! empty( $manual_done[ $step_id ] ) ) {
		return true;
	}
	return wi_setup_checklist_item_auto_done( $step_id, $webinar_data );
}

/**
 * Progress counts for required vs all items.
 *
 * @param array<int, array<string, mixed>> $items Checklist items.
 * @return array{required_done:int,required_total:int,required_pct:int,all_done:int,all_total:int}
 */
function wi_setup_checklist_progress_counts( $items, $manual_done = array() ) {
	$required_done  = 0;
	$required_total = 0;
	$all_done       = 0;
	$all_total      = count( $items );
	$manual_done    = is_array( $manual_done ) ? $manual_done : array();
	foreach ( $items as $item ) {
		$step_id = isset( $item['id'] ) ? $item['id'] : '';
		$group   = isset( $item['group'] ) ? $item['group'] : wi_setup_checklist_step_group( $step_id );
		$manual  = ! empty( $manual_done[ $step_id ] );
		if ( 'required' === $group ) {
			++$required_total;
			if ( $manual ) {
				++$required_done;
			}
		}
		if ( $manual ) {
			++$all_done;
		}
	}
	$required_pct = $required_total > 0 ? (int) round( ( $required_done / $required_total ) * 100 ) : 0;
	return array(
		'required_done'  => $required_done,
		'required_total' => $required_total,
		'required_pct'   => $required_pct,
		'all_done'       => $all_done,
		'all_total'      => $all_total,
	);
}

/**
 * Compact setup progress label for webinar list rows.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object.
 * @param object|null $data         Dashboard row object.
 * @return array{label:string,complete:bool}|null Null when checklist hidden for this webinar.
 */
function wi_setup_checklist_list_badge( $webinar_id, $webinar_data, $data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! is_object( $webinar_data ) ) {
		return null;
	}
	static $badge_memo = array();
	if ( array_key_exists( $webinar_id, $badge_memo ) ) {
		return $badge_memo[ $webinar_id ];
	}
	$should_show = wi_setup_checklist_should_show( $webinar_id, $webinar_data, $data )
		&& wi_setup_checklist_within_max_age( $webinar_id, $data, (int) apply_filters( 'wi_setup_checklist_list_badge_max_age_days', 14 ) );
	// #A1135: honour a 14-day gate on the LIST badge. Aged-out campaigns skip the heavy
	// page scan (was ignore_age=true → N×200 get_posts). Editor checklist UI unchanged.
	// The limit is this badge's own since the checklist itself stopped ageing out — the badge
	// runs once per row on the campaign list, the checklist once for one open campaign.
	if ( ! $should_show ) {
		$badge_memo[ $webinar_id ] = null;
		return null;
	}
	$items = wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data, false );
	if ( empty( $items ) ) {
		$badge_memo[ $webinar_id ] = null;
		return null;
	}
	$manual_done = wi_setup_checklist_get_manual_done( $webinar_id );
	$progress    = wi_setup_checklist_progress_counts( $items, $manual_done );
	if ( $progress['required_total'] <= 0 ) {
		$badge_memo[ $webinar_id ] = null;
		return null;
	}
	if ( $progress['required_done'] >= $progress['required_total'] ) {
		$badge_memo[ $webinar_id ] = array(
			'label'    => __( 'Share more', 'webinar-ignition' ),
			'complete' => true,
		);
		return $badge_memo[ $webinar_id ];
	}
	$badge_memo[ $webinar_id ] = array(
		'label'    => sprintf(
			'%d/%d',
			(int) $progress['required_done'],
			(int) $progress['required_total']
		),
		'complete' => false,
	);
	return $badge_memo[ $webinar_id ];
}

/**
 * Whether checklist body is collapsed for this user/webinar.
 *
 * The stored choice always wins. Only when the host has never opened or closed the checklist
 * for this campaign does the campaign age decide: a fresh campaign opens expanded as before,
 * an older one starts collapsed. The seven steps are confirmations that never tick themselves,
 * so a campaign that has been running for months would otherwise greet its host with an
 * expanded "0 of 7 done" — a setup prompt on a finished webinar. The panel stays reachable
 * either way; it just no longer pushes itself forward.
 *
 * @param int         $webinar_id Webinar ID.
 * @param int         $user_id    User ID (0 = current).
 * @param object|null $data       Dashboard row object (age lookup without an extra query).
 * @return bool
 */
function wi_setup_checklist_is_collapsed( $webinar_id, $user_id = 0, $data = null ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || $webinar_id <= 0 ) {
		return false;
	}
	$stored = get_user_meta( $user_id, 'wi_setup_checklist_collapsed_' . absint( $webinar_id ), true );
	if ( 'yes' === $stored || 'no' === $stored ) {
		return 'yes' === $stored;
	}
	return ! wi_setup_checklist_within_max_age( $webinar_id, $data, (int) apply_filters( 'wi_setup_checklist_collapsed_default_max_age_days', 14 ) );
}

/**
 * @param int  $webinar_id Webinar ID.
 * @param bool $collapsed  Collapsed state.
 * @param int  $user_id    User ID (0 = current).
 */
function wi_setup_checklist_set_collapsed( $webinar_id, $collapsed, $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || $webinar_id <= 0 ) {
		return;
	}
	update_user_meta( $user_id, 'wi_setup_checklist_collapsed_' . absint( $webinar_id ), $collapsed ? 'yes' : 'no' );
}

/**
 * Live demo links for 100% share block (Thursday EN, Thursday DE).
 *
 * @return array<int, array{label:string,url:string}>
 */
function wi_setup_checklist_live_demo_links() {
	return array(
		array(
			'label' => __( 'Thursday (English)', 'webinar-ignition' ),
			'url'   => 'https://webinarignition.com/the-webinar-driving-school/',
		),
		array(
			'label' => __( 'Thursday (German)', 'webinar-ignition' ),
			'url'   => 'https://webinar.campfiremarketing.de/webinar-fahrschule/',
		),
	);
}

/**
 * Hint copy with inline live-webinar links.
 *
 * @return string Safe HTML.
 */
function wi_setup_checklist_live_webinars_hint_html() {
	$links = wi_setup_checklist_live_demo_links();
	if ( count( $links ) < 2 ) {
		return esc_html_x( 'Ask questions, get solutions and ideas. Join our live webinars anytime.', 'admin_marketing', 'webinar-ignition' );
	}
	$en_link = '<a href="' . esc_url( $links[0]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[0]['label'] ) . '</a>';
	$de_link = '<a href="' . esc_url( $links[1]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[1]['label'] ) . '</a>';
	$html    = sprintf(
		/* translators: 1: Thursday English link, 2: Thursday German link */
		_x( 'Ask questions, get solutions and ideas. Join our live webinars anytime: %1$s, %2$s.', 'admin_marketing', 'webinar-ignition' ),
		$en_link,
		$de_link
	);
	return wp_kses(
		$html,
		array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	);
}

/**
 * 100% share block — live webinar links (no separate Experience heading).
 *
 * @return string Safe HTML.
 */
function wi_setup_checklist_complete_live_hint_html() {
	$links = wi_setup_checklist_live_demo_links();
	if ( count( $links ) < 2 ) {
		return esc_html_x( 'Share your webinar live and get first leads. Join our live webinars anytime.', 'admin_marketing', 'webinar-ignition' );
	}
	$en_link = '<a href="' . esc_url( $links[0]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[0]['label'] ) . '</a>';
	$de_link = '<a href="' . esc_url( $links[1]['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $links[1]['label'] ) . '</a>';
	$html    = sprintf(
		/* translators: 1: Thursday English link, 2: Thursday German link */
		_x( 'Share your webinar live and get first leads. Join our live webinars anytime: %1$s, %2$s.', 'admin_marketing', 'webinar-ignition' ),
		$en_link,
		$de_link
	);
	return wp_kses(
		$html,
		array(
			'a' => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
		)
	);
}

/**
 * @param int    $webinar_id Webinar ID.
 * @param string $step_id    Step key.
 * @param bool   $done       Checked state.
 */
function wi_setup_checklist_set_manual_done( $webinar_id, $step_id, $done ) {
	$webinar_id = absint( $webinar_id );
	$step_id    = sanitize_key( $step_id );
	if ( $webinar_id <= 0 || '' === $step_id ) {
		return;
	}
	$allowed = wi_setup_checklist_allowed_manual_step_ids();
	if ( ! in_array( $step_id, $allowed, true ) ) {
		return;
	}
	$stored              = wi_setup_checklist_get_manual_done( $webinar_id );
	$stored[ $step_id ]  = (bool) $done;
	update_option( 'wi_setup_checklist_manual_' . $webinar_id, $stored, false );

	if ( $done ) {
		$is_complete = false;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
			if ( is_object( $webinar_data ) ) {
				$items    = wi_setup_checklist_get_items( $webinar_id, $webinar_data, null, true );
				$manual   = wi_setup_checklist_get_manual_done( $webinar_id );
				$progress = wi_setup_checklist_progress_counts( $items, $manual );
				$is_complete = $progress['required_total'] > 0 && $progress['required_done'] >= $progress['required_total'];
			}
		}
		do_action( 'wi_usage_insights_checklist_changed', $webinar_id, $step_id, true, $is_complete );
	}
}

/**
 * wi_page_role() for admin panels, memoised per page for the current request.
 *
 * The collector below runs several times per campaign and the dashboard list renders many
 * campaigns, so the same page is asked repeatedly in one request. Same memo pattern as
 * wi_live_over_is_closed_wp_page() (inc/wi-live-over-native.php).
 *
 * @param int $page_id Page ID.
 * @return string registration|thankyou|room|closed|unknown
 */
function wi_admin_page_role_memo( $page_id ) {
	$page_id = absint( $page_id );
	if ( $page_id < 1 || ! function_exists( 'wi_page_role' ) ) {
		return 'unknown';
	}
	if ( ! isset( $GLOBALS['wi_admin_page_role_memo'] ) ) {
		$GLOBALS['wi_admin_page_role_memo'] = array();
	}
	$memo =& $GLOBALS['wi_admin_page_role_memo'];
	if ( ! array_key_exists( $page_id, $memo ) ) {
		$memo[ $page_id ] = (string) wi_page_role( $page_id );
	}
	return $memo[ $page_id ];
}

/**
 * Human label for a page role, translated server-side so both renderers (PHP markup and
 * the dashboard JS) print the same words. The JS has no i18n bridge, so a label built
 * there could never be translated.
 *
 * Registration returns an empty string on purpose: this list *is* the registration list,
 * so marking every normal row "Registration" would only add noise.
 *
 * @param string $role Role slug, plus the panel-only pseudo-role "mixed".
 * @return string
 */
function wi_page_role_admin_label( $role ) {
	switch ( (string) $role ) {
		case 'registration':
			return '';
		case 'mixed':
			return _x( 'Mixed', 'admin_ui', 'webinar-ignition' );
		case 'thankyou':
			// Context-free on purpose, like Live/Draft below: this exact msgid is already
			// translated in all 26 catalogs, an admin_ui context would show English until
			// the next Loco run.
			return __( 'Thank-you page', 'webinar-ignition' );
		case 'closed':
			return _x( 'Ended page', 'admin_ui', 'webinar-ignition' );
		case 'room':
			return _x( 'Room', 'admin_ui', 'webinar-ignition' );
	}
	return _x( 'Type not detected', 'admin_ui', 'webinar-ignition' );
}

/**
 * Pages collected for a campaign that turned out not to be registration pages.
 *
 * Filled by wi_get_campaign_registration_page_posts() so the panel can list them in a
 * visible "Not a registration page" block instead of dropping them without a trace.
 *
 * @param int $webinar_id Webinar ID.
 * @return array<int,array<string,mixed>>
 */
function wi_get_campaign_non_registration_page_posts( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 ) {
		return array();
	}
	if ( ! isset( $GLOBALS['wi_campaign_non_reg_pages'][ $webinar_id ] ) ) {
		// Populates $GLOBALS['wi_campaign_non_reg_pages'] as a side effect of the role guard.
		wi_get_campaign_registration_page_posts( $webinar_id );
	}
	if ( empty( $GLOBALS['wi_campaign_non_reg_pages'][ $webinar_id ] ) ) {
		return array();
	}
	return $GLOBALS['wi_campaign_non_reg_pages'][ $webinar_id ];
}

if ( ! function_exists( 'wi_gb_main_page_without_wi_surface' ) ) {
	/**
	 * Whether a GB campaign's main container page is a page WI does NOT render as any registration
	 * surface — the only case where it must not be listed as a registration page.
	 *
	 * Option B (Tobias 2026-09-13). The first version removed the GB main page unconditionally and
	 * measured on staging that it also took working surfaces out of the admin list: 5/68 and 6/76
	 * resolve to 'legacy' (WI serves the legacy registration shell there) and 238/4790 is
	 * 'gb_sc_custom' with its own shortcode — all three lost their panel row. The reported case
	 * (wp2leads.com campaign 27, page 2250, mode 'none', title-only, in custom_registration_page
	 * next to a separate default page 2255) looked like "WI renders nothing there" — the P1 note
	 * below shows that is not true, which is why only the shape with a separate page is hidden.
	 *
	 * P1 (Prüfer, 2026-09-13): mode 'none' is NOT "no WI surface" — the renderer falls back to the
	 * legacy HC template there (measured live: wp2leads 2250 and staging 3364 both serve
	 * registration-tpl-01). So a main page is only a leftover container when the campaign has a
	 * SEPARATE default registration page to send participants to.
	 *
	 * The page is therefore skipped only when ALL of this holds:
	 *   - the campaign has a default_registration_page that is NOT this page (def > 0, def !== it).
	 *     Measured: wp2leads 27 has def=2255 for page 2250 → leftover; staging 158 keeps
	 *     default_registration_page = '' (no separate page) → its main page 3364 IS the surface and
	 *     stays. This mirrors wi_router_gb_try_main_webinar_passthrough(), which redirects exactly
	 *     the pages this helper drops,
	 *   - the resolved page mode (wi_get_page_mode_for_post + HC/GB LP coerce) is none of
	 *     legacy | gb_sc_custom | hc_sc_custom,
	 *   - its raw post_content carries no [wi_webinar_block …],
	 *   - it is not owned by a layout builder.
	 * Anything else — no separate default page, legacy shell, GB/HC SC-custom, own shortcode,
	 * builder — keeps its row.
	 *
	 * Read-only. The helper repeats the wi_is_gb check itself so a future caller cannot use it for
	 * HC by accident. If the mode resolver is unavailable the page is kept (a missing dependency
	 * must never hide a row).
	 *
	 * @param int $post_id     Page ID.
	 * @param int $campaign_id Campaign ID.
	 * @return bool True only for a GB main page with no WI surface.
	 */
	function wi_gb_main_page_without_wi_surface( $post_id, $campaign_id ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id < 1 || $campaign_id < 1 ) {
			return false;
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_page_is_campaign_main_page' ) || ! wi_page_is_campaign_main_page( $post_id, $campaign_id ) ) {
			return false;
		}

		// P1: keep the page whenever it is the surface the funnel uses — no separate default page
		// configured (staging 158: default_registration_page = '') or the default is this very
		// page. Only a leftover container next to a separate default (wp2leads 2250 with def=2255)
		// may fall through to the checks below.
		$campaign_data = class_exists( 'WebinarignitionManager' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		$default_reg   = ( is_object( $campaign_data ) && isset( $campaign_data->default_registration_page ) )
			? absint( $campaign_data->default_registration_page )
			: 0;
		if ( $default_reg <= 0 || $default_reg === $post_id ) {
			return false;
		}

		// A page WI renders without a shortcode is a real registration surface.
		if ( ! function_exists( 'wi_get_page_mode_for_post' ) ) {
			return false;
		}
		$mode = (string) wi_get_page_mode_for_post( $post_id, $campaign_id );
		if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			$mode = (string) wi_hc_lp_coerce_registration_context_mode( $post_id, $campaign_id, $mode );
		}
		if ( in_array( $mode, array( 'legacy', 'gb_sc_custom', 'hc_sc_custom', 'gb_high_capacity' ), true ) ) {
			return false;
		}

		// Its own shortcode or a builder-owned page always stays.
		$raw = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw ) ) {
			return false;
		}
		if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
			return false;
		}

		return true;
	}
}

/**
 * WI registration pages linked to a campaign (Template 1–3 + custom / page-builder).
 *
 * @param int $webinar_id Webinar ID.
 * @return WP_Post[]
 */
function wi_get_campaign_registration_page_posts( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return array();
	}
	// Einmal je Request und Kampagne rechnen (Fund 9): Panel-Payload, Checkliste und Hinweise
	// fragen dieselbe Liste, und der Aufbau kostet je Aufruf mehrere Abfragen. Der Speicher liegt
	// in $GLOBALS, damit wi_campaign_registration_pages_memo_flush() ihn nach einem echten
	// Schreibvorgang (Statuswechsel im Häkchen) leeren kann.
	if ( ! isset( $GLOBALS['wi_campaign_registration_pages_memo'] ) || ! is_array( $GLOBALS['wi_campaign_registration_pages_memo'] ) ) {
		$GLOBALS['wi_campaign_registration_pages_memo'] = array();
	}
	if ( isset( $GLOBALS['wi_campaign_registration_pages_memo'][ $webinar_id ] ) ) {
		return $GLOBALS['wi_campaign_registration_pages_memo'][ $webinar_id ];
	}
	$pages = array();
	$seen  = array();

	$template_pages = array();
	if ( function_exists( 'get_webinar_registration_pages' ) ) {
		$template_pages = get_webinar_registration_pages( $webinar_id );
	}
	if ( empty( $template_pages ) ) {
		$template_pages = get_posts(
			array(
				'post_type'      => 'page',
				'posts_per_page' => -1,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $webinar_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => 'webinarignition_registration_page_number',
						'compare' => 'EXISTS',
					),
				),
				'orderby'        => 'meta_value_num',
				'meta_key'       => 'webinarignition_registration_page_number',
				'order'          => 'ASC',
			)
		);
	}
	foreach ( (array) $template_pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( isset( $seen[ $pid ] ) ) {
			continue;
		}
		$pages[]       = $page;
		$seen[ $pid ] = true;
	}

	$custom_ids = array();
	if ( class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
			$custom_ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
		}
	}
	foreach ( $custom_ids as $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id < 1 || isset( $seen[ $page_id ] ) ) {
			continue;
		}
		$page = get_post( $page_id );
		if ( $page instanceof WP_Post && 'page' === $page->post_type ) {
			$pages[]            = $page;
			$seen[ $page_id ] = true;
		}
	}

	$linked_pages = get_posts(
		array(
			'post_type'      => 'page',
			'posts_per_page' => -1,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'meta_query'     => array(
				array(
					'key'   => 'webinarignitionx_webinar_id',
					'value' => $webinar_id,
					'type'  => 'NUMERIC',
				),
			),
		)
	);
	foreach ( (array) $linked_pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( isset( $seen[ $pid ] ) ) {
			continue;
		}
		if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_thank_you_page', true ) ) {
			continue;
		}
		if ( (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true ) > 0 ) {
			continue;
		}
		// Exclude the live-over / "webinar closed" Ended page. It shares the campaign
		// meta (webinarignitionx_webinar_id) but is not a registration page.
		if ( 'yes' === (string) get_post_meta( $pid, 'webinarignition_live_over_closed_page', true ) ) {
			continue;
		}
		if ( function_exists( 'wi_live_over_is_closed_wp_page' ) && wi_live_over_is_closed_wp_page( $pid, $webinar_id ) ) {
			continue;
		}
		$pages[]       = $page;
		$seen[ $pid ] = true;
	}

	// A GB campaign's main container page is not a registration *page* when WI does not render any
	// surface on it — measured wp2leads.com campaign 27: page 2250 in custom_registration_page
	// + _wi_primary_surface='reg', yet title-only, no shortcode, _wi_page_mode='none'. Only that
	// shape is dropped (wi_gb_main_page_without_wi_surface(), Option B 2026-09-13); a GB main page
	// that WI really renders (legacy shell, GB/HC SC-custom, own shortcode, builder) keeps its row,
	// and HC is never filtered.
	if ( function_exists( 'wi_gb_main_page_without_wi_surface' ) ) {
		$pages_without_main = array();
		foreach ( $pages as $page ) {
			if ( ! $page instanceof WP_Post ) {
				$pages_without_main[] = $page;
				continue;
			}
			$pid = (int) $page->ID;
			// A page the host explicitly picked as this campaign's registration page
			// (custom_registration_page / $custom_ids) keeps its row even without a shortcode:
			// the page-builder path ships a title-only page the host fills in afterwards.
			// Only unselected GB main containers with no WI surface are filtered.
			if ( in_array( $pid, $custom_ids, true ) ) {
				$pages_without_main[] = $page;
				continue;
			}
			if ( wi_gb_main_page_without_wi_surface( $pid, $webinar_id ) ) {
				continue;
			}
			$pages_without_main[] = $page;
		}
		$pages = $pages_without_main;
	}

	// One role guard behind all three sources above. Three separate filters (each source had
	// its own, or none) is how a thank-you page reached the registration list in the first
	// place. wi_page_role() is the single role source — this does not re-implement it.
	//
	// Only a positively proven thankyou/closed page is taken out. "unknown" means nothing was
	// found, never "not a registration page", and "room" is a real registration page on HC
	// one-pagers. Both stay visible; removing them would move the participant URL.
	//
	// "mixed" is checked first and beats the role: wi_page_role() reports reg+ty on one page
	// as thankyou because step 4 tests ty before reg, which is a missing decision, not a
	// verdict. Such a page must stay visible so it can be repaired.
	$kept    = array();
	$not_reg = array();
	foreach ( $pages as $page ) {
		$pid = (int) $page->ID;
		if ( wi_page_content_is_mixed_reg_ty( $pid ) ) {
			$kept[] = $page;
			continue;
		}
		$role = wi_admin_page_role_memo( $pid );
		if ( 'thankyou' !== $role && 'closed' !== $role ) {
			$kept[] = $page;
			continue;
		}
		$not_reg[] = array(
			'id'         => $pid,
			'title'      => get_the_title( $pid ),
			'role'       => $role,
			'role_label' => wi_page_role_admin_label( $role ),
			'edit_url'   => (string) get_edit_post_link( $pid, 'raw' ),
			// Detach only when there is something to detach: the page is in this campaign's
			// registration selection ($custom_ids above) and was not created by WI itself.
			'detachable' => in_array( $pid, $custom_ids, true )
				&& ! ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid ) ),
		);
	}
	if ( ! isset( $GLOBALS['wi_campaign_non_reg_pages'] ) ) {
		$GLOBALS['wi_campaign_non_reg_pages'] = array();
	}
	$GLOBALS['wi_campaign_non_reg_pages'][ $webinar_id ] = $not_reg;

	$GLOBALS['wi_campaign_registration_pages_memo'][ $webinar_id ] = $kept;
	return $kept;
}

/**
 * Liste der Registrierungsseiten einer Kampagne für diesen Request vergessen.
 *
 * @param int $webinar_id Kampagnen-ID, 0 für alle.
 * @return void
 */
function wi_campaign_registration_pages_memo_flush( $webinar_id = 0 ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id > 0 ) {
		unset( $GLOBALS['wi_campaign_registration_pages_memo'][ $webinar_id ] );
		return;
	}
	$GLOBALS['wi_campaign_registration_pages_memo'] = array();
}

/**
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @return int[]
 */
function wi_get_registration_template_page_ids( $webinar_id, $webinar_data = null ) {
	$pages = wi_get_campaign_registration_page_posts( $webinar_id );
	$ids   = array();
	foreach ( $pages as $page ) {
		if ( ! $page instanceof WP_Post ) {
			continue;
		}
		$pid = (int) $page->ID;
		// wi_get_campaign_registration_page_posts() now also lists a chosen custom page that
		// WI does not render (so the host can repair it). Such a page is NOT a functional
		// registration template: it must not take over active/default/participant-URL
		// resolution, so it is filtered back out here. This restores the prior behavior.
		if ( function_exists( 'wi_gb_main_page_without_wi_surface' ) && wi_gb_main_page_without_wi_surface( $pid, $webinar_id ) ) {
			continue;
		}
		$ids[] = $pid;
	}
	return array_values( array_filter( array_unique( $ids ) ) );
}

/**
 * Active WI template registration pages for a campaign.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @return int[]
 */
function wi_get_registration_template_active_ids( $webinar_id, $webinar_data = null ) {
	$webinar_id   = absint( $webinar_id );
	$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
	if ( empty( $template_ids ) ) {
		return array();
	}
	$selected = array();
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
		$selected = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
	}
	$active = array_values( array_intersect( $template_ids, $selected ) );
	if ( ! empty( $active ) ) {
		return $active;
	}
	foreach ( wi_get_campaign_registration_page_posts( $webinar_id ) as $page ) {
		if ( $page instanceof WP_Post && 'publish' === $page->post_status ) {
			$active[] = (int) $page->ID;
		}
	}
	$active = array_values( array_intersect( $template_ids, $active ) );
	if ( ! empty( $active ) ) {
		return $active;
	}
	return array( (int) end( $template_ids ) );
}

/**
 * Active registration page IDs for the admin panel (templates + custom/SC).
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @return int[]
 */
function wi_registration_pages_active_ids( $webinar_id, $webinar_data = null ) {
	return wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
}

/**
 * Whether page content has registration shortcodes for this campaign.
 *
 * @param int $page_id     Page ID.
 * @param int $campaign_id Campaign ID.
 * @return bool
 */
function wi_page_has_reg_shortcode_for_campaign( $page_id, $campaign_id ) {
	$page_id     = absint( $page_id );
	$campaign_id = absint( $campaign_id );
	if ( $page_id < 1 || $campaign_id < 1 ) {
		return false;
	}
	// Alle Quellen, nicht nur post_content (Tobias 2026-11-10): eine Oxygen-, Elementor- oder
	// Thrive-Seite trägt ihren Shortcode in ihren eigenen Daten. Vorher galt sie als „ohne
	// Shortcode", obwohl sie ihn hat, und ließ sich deshalb nicht anhängen.
	$blobs = function_exists( 'wi_page_source_blobs' ) ? wi_page_source_blobs( $page_id ) : array();
	if ( empty( $blobs ) ) {
		$blobs = array( 'post_content' => (string) get_post_field( 'post_content', $page_id, 'raw' ) );
	}
	$cid   = preg_quote( (string) $campaign_id, '/' );
	$found = false;
	foreach ( $blobs as $blob ) {
		$content = (string) $blob;
		if ( '' === $content ) {
			continue;
		}
		// #Builder-Escape: decode builder-escaped quotes before the id=/block= lookaheads.
		if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
			$content = wi_normalize_shortcode_quotes( $content );
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b(?=[^\]]*id=\\\\?["\']' . $cid . '\\\\?["\'])(?=[^\]]*block=\\\\?["\']reg_)/is', $content ) ) {
			$found = true;
			break;
		}
		if ( preg_match( '/\[\s*wi_webinar_block\b(?=[^\]]*block=\\\\?["\']reg_)(?=[^\]]*id=\\\\?["\']' . $cid . '\\\\?["\'])/is', $content ) ) {
			$found = true;
			break;
		}
	}
	if ( ! $found ) {
		return false;
	}
	// Ein Shortcode, den niemand sieht, ist kein Grund zum Anhängen: liegt er in einem
	// ausgeschalteten Builder, sagt das Urteil „editor_off" und die Seite bleibt draußen.
	if ( function_exists( 'wi_page_render_verdict' ) ) {
		$verdict = wi_page_render_verdict( $page_id );
		if ( empty( $verdict['renders'] ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Whether page content mixes reg_* and ty_* shortcodes.
 *
 * @param int $page_id Page ID.
 * @return bool
 */
function wi_page_content_is_mixed_reg_ty( $page_id ) {
	$page_id = absint( $page_id );
	if ( $page_id < 1 ) {
		return false;
	}
	if ( function_exists( 'wi_builder_panel_content_has_surface_shortcodes' ) ) {
		return wi_builder_panel_content_has_surface_shortcodes( $page_id, 'reg' )
			&& wi_builder_panel_content_has_surface_shortcodes( $page_id, 'ty' );
	}
	$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
	if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
		$content = wi_normalize_shortcode_quotes( $content ); // #Builder-Escape.
	}
	$has_reg = (bool) preg_match( '/\[\s*wi_webinar_block\b[^\]]*block=\\\\?["\']reg_/is', $content );
	$has_ty  = (bool) preg_match( '/\[\s*(?:webinarignition_ty_|wi_webinar_block\b[^\]]*block=\\\\?["\']ty_)/is', $content );
	return $has_reg && $has_ty;
}

function wi_registration_pages_attachable_list( $webinar_id, $exclude_ids = array() ) {
	$webinar_id  = absint( $webinar_id );
	$exclude_ids = array_values( array_filter( array_map( 'absint', (array) $exclude_ids ) ) );
	$out         = array();
	// #A1135: dashboard list calls this once per campaign; the page set is identical.
	static $base_pages = null;
	static $mixed_cache = array();
	if ( null === $base_pages ) {
		$base_pages = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => array( 'publish', 'future', 'draft' ),
				'posts_per_page'         => 200,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
		if ( ! is_array( $base_pages ) ) {
			$base_pages = array();
		}
	}
	foreach ( $base_pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( $pid < 1 || in_array( $pid, $exclude_ids, true ) ) {
			continue;
		}
		if ( ! isset( $mixed_cache[ $pid ] ) ) {
			$mixed_cache[ $pid ] = wi_page_content_is_mixed_reg_ty( $pid ) ? 1 : 0;
		}
		$is_mixed = (bool) $mixed_cache[ $pid ];
		$has_reg  = wi_page_has_reg_shortcode_for_campaign( $pid, $webinar_id );
		if ( ! $is_mixed && ! $has_reg ) {
			continue;
		}
		$st = (string) get_post_status( $pid );
		$out[] = array(
			'id'       => $pid,
			'title'    => get_the_title( $pid ),
			'mixed'    => $is_mixed ? 1 : 0,
			'attachable' => ( $is_mixed || ! $has_reg ) ? 0 : 1,
			'wp_status' => $st,
			'is_draft'  => in_array( $st, array( 'draft', 'pending' ), true ) ? 1 : 0,
		);
	}
	return $out;
}

/**
 * Collect page IDs to exclude from registration-page search:
 * already-linked registration pages plus thank-you / room / replay funnel surfaces.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object.
 * @return int[]
 */
function wi_registration_pages_search_exclude_ids( $webinar_id, $webinar_data = null ) {
	$webinar_id = absint( $webinar_id );
	$exclude    = array();
	if ( $webinar_id < 1 ) {
		return $exclude;
	}
	$linked = wi_get_campaign_registration_page_posts( $webinar_id );
	foreach ( (array) $linked as $linked_page ) {
		if ( $linked_page instanceof WP_Post ) {
			$exclude[] = (int) $linked_page->ID;
		}
	}
	if ( is_object( $webinar_data ) ) {
		// Scalar funnel-surface fields only; never call room-edit resolvers here — they can
		// create a Modern Room page as a side effect, which must not happen in a read-only search.
		foreach ( array( 'custom_thankyou_page', 'custom_webinar_page', 'custom_replay_page' ) as $field ) {
			if ( isset( $webinar_data->$field ) ) {
				$exclude[] = absint( $webinar_data->$field );
			}
		}
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $exclude ) ) ) );
}

/**
 * Search WP pages (by ID or title) as registration-page candidates for this campaign.
 * Loaded lazily from the dashboard only when the admin types in the Add-page search box.
 * Classifies each hit: attachable (has reg shortcode), mixed (reg+ty), or needs_insert (no shortcode yet).
 *
 * @param int    $webinar_id  Webinar ID.
 * @param string $search      Search term (page ID or title fragment).
 * @param int[]  $exclude_ids Page IDs to skip.
 * @return array<int,array<string,mixed>>
 */
function wi_registration_pages_search_candidates( $webinar_id, $search, $exclude_ids = array() ) {
	$webinar_id  = absint( $webinar_id );
	$search      = trim( (string) $search );
	$exclude_ids = array_values( array_filter( array_map( 'absint', (array) $exclude_ids ) ) );
	$out         = array();
	if ( $webinar_id < 1 || strlen( $search ) < 2 ) {
		return $out;
	}

	$found = array();
	if ( ctype_digit( $search ) ) {
		$by_id = get_post( (int) $search );
		if ( $by_id instanceof WP_Post && 'page' === $by_id->post_type ) {
			$found[] = $by_id;
		}
	}
	$by_title = get_posts(
		array(
			'post_type'              => 'page',
			'post_status'            => array( 'publish', 'future', 'draft' ),
			'posts_per_page'         => 30,
			's'                      => $search,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	if ( is_array( $by_title ) ) {
		$found = array_merge( $found, $by_title );
	}

	$seen = array();
	foreach ( $found as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid = (int) $page->ID;
		if ( $pid < 1 || isset( $seen[ $pid ] ) || in_array( $pid, $exclude_ids, true ) ) {
			continue;
		}
		$seen[ $pid ] = 1;

		$is_mixed = wi_page_content_is_mixed_reg_ty( $pid );
		$has_reg  = wi_page_has_reg_shortcode_for_campaign( $pid, $webinar_id );
		if ( $is_mixed ) {
			$state = 'mixed';
		} elseif ( $has_reg ) {
			$state = 'attachable';
		} else {
			// Thank-you / funnel page → not a registration target, skip it.
			// Primary: dedicated-TY meta marker (any campaign, always available).
			if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $pid ) ) {
				continue;
			}
			// Secondary: TY surface shortcode in content (admin context only).
			if ( function_exists( 'wi_builder_panel_content_has_surface_shortcodes' )
				&& wi_builder_panel_content_has_surface_shortcodes( $pid, 'ty' ) ) {
				continue;
			}
			$state = 'needs_insert';
		}

		$edit_url = get_edit_post_link( $pid, 'raw' );
		if ( $edit_url ) {
			$edit_url = add_query_arg(
				array(
					'wi_campaign_id' => $webinar_id,
					'wi_surface'     => 'reg',
				),
				$edit_url
			);
		}
		$st = (string) get_post_status( $pid );

		$out[] = array(
			'id'         => $pid,
			'title'      => get_the_title( $pid ),
			'state'      => $state,
			'mixed'      => $is_mixed ? 1 : 0,
			'attachable' => ( 'attachable' === $state ) ? 1 : 0,
			'edit_url'   => $edit_url ? $edit_url : '',
			'wp_status'  => $st,
			'is_draft'   => in_array( $st, array( 'draft', 'pending' ), true ) ? 1 : 0,
		);
		if ( count( $out ) >= 30 ) {
			break;
		}
	}
	return $out;
}

if ( ! function_exists( 'wi_page_render_state_label' ) ) {
	/**
	 * Menschenlesbares Etikett zum Urteil (wi_page_render_verdict) einer Seite.
	 *
	 * Der Server übersetzt, das Dashboard-JS zeigt nur an: eine Zeile sieht damit im ersten Aufbau
	 * und nach jedem AJAX-Rund gleich aus, und die 26 Sprachkataloge bleiben eine Quelle.
	 *
	 * @param string $state   Zustand aus dem Urteil (ok, editor_off, no_shortcode, draft, gone).
	 * @param array  $verdict Vollständiges Urteil (für `needs` und `renders`).
	 * @return string
	 */
	function wi_page_render_state_label( $state, $verdict = array() ) {
		$state   = (string) $state;
		$renders = ! empty( $verdict['renders'] );
		$needs   = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';
		if ( '' !== $needs ) {
			// `needs` ist nur bei editor_off gesetzt. Es bleibt auch dann die richtige Auskunft,
			// wenn der Zustand „draft" heißt: der Builder ist aus, nicht der Shortcode weg.
			if ( 'draft' === $state ) {
				return sprintf(
					/* translators: %s: page builder name, for example Oxygen Builder. */
					_x( 'Draft, paused: %s is off', 'admin_ui', 'webinar-ignition' ),
					$needs
				);
			}
			return sprintf(
				/* translators: %s: page builder name, for example Oxygen Builder. */
				_x( 'Paused: %s is switched off', 'admin_ui', 'webinar-ignition' ),
				$needs
			);
		}
		if ( 'draft' === $state ) {
			return $renders
				? _x( 'Draft, shows the form once published', 'admin_ui', 'webinar-ignition' )
				: _x( 'Draft, no form yet', 'admin_ui', 'webinar-ignition' );
		}
		if ( 'gone' === $state ) {
			return _x( 'Page no longer exists', 'admin_ui', 'webinar-ignition' );
		}
		if ( 'no_shortcode' === $state ) {
			return _x( 'No form on this page', 'admin_ui', 'webinar-ignition' );
		}
		if ( $renders ) {
			// Der Chip nennt den Renderer nur, wenn ein Builder die Seite ausgibt („Shows the form ·
			// Oxygen Builder"). Bei `post_content` wäre „ · Page content" ein Zusatz ohne Inhalt:
			// dort bleibt es beim kurzen Satz (dritter Durchgang).
			$label        = _x( 'Shows the form', 'admin_ui', 'webinar-ignition' );
			$source       = isset( $verdict['source'] ) ? (string) $verdict['source'] : '';
			$source_label = isset( $verdict['source_label'] ) ? trim( (string) $verdict['source_label'] ) : '';
			if ( '' !== $source_label && 0 === strpos( $source, 'builder:' ) ) {
				$label .= ' · ' . $source_label;
			}
			return $label;
		}
		return _x( 'No form on this page', 'admin_ui', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_page_render_chip_text' ) ) {
	/**
	 * Chip-Text für die Panel-Zeile, auf eine lesbare Länge gekürzt.
	 *
	 * Mit dem Renderer im Text wurde der Chip lang („Shows the form · Oxygen Builder" plus
	 * Seitenleiste). Er wird deshalb abgeschnitten; der volle Satz steht im `title`.
	 *
	 * @param string $label Vollständiges Etikett.
	 * @param int    $max   Höchstlänge in Zeichen.
	 * @return array{text:string,full:string,shortened:bool}
	 */
	function wi_page_render_chip_text( $label, $max = 44 ) {
		$full = trim( (string) $label );
		$max  = (int) $max > 8 ? (int) $max : 44;
		if ( '' === $full ) {
			return array(
				'text'      => '',
				'full'      => '',
				'shortened' => false,
			);
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $full ) : strlen( $full );
		if ( $length <= $max ) {
			return array(
				'text'      => $full,
				'full'      => $full,
				'shortened' => false,
			);
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $full, 0, $max - 1 ) : substr( $full, 0, $max - 1 );
		return array(
			'text'      => rtrim( $cut ) . '…',
			'full'      => $full,
			'shortened' => true,
		);
	}
}

if ( ! function_exists( 'wi_page_activation_blocked_reason' ) ) {
	/**
	 * Warum das Häkchen „Aktiv" für diese Seite gesperrt ist, in einem Satz für den Host.
	 *
	 * Leerer Text heißt: das Häkchen ist frei. Ein gesperrtes Häkchen ohne sichtbaren Grund ist ein
	 * stiller Klick, der nichts tut, und genau das war der Fehler.
	 *
	 * @param array $verdict  Urteil aus wi_page_render_verdict().
	 * @param bool  $is_mixed Seite mischt Registrierung und Danke.
	 * @return string
	 */
	function wi_page_activation_blocked_reason( $verdict, $is_mixed = false ) {
		if ( $is_mixed ) {
			return _x( 'This page mixes registration and thank-you shortcodes. Open it and choose one surface first.', 'admin_ui', 'webinar-ignition' );
		}
		if ( ! empty( $verdict['renders'] ) ) {
			return '';
		}
		$state = isset( $verdict['state'] ) ? (string) $verdict['state'] : '';
		$needs = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';
		if ( '' !== $needs ) {
			return sprintf(
				/* translators: %s: page builder name, for example Oxygen Builder. */
				_x( '%s is switched off, so this page shows no form. Switch the builder on first.', 'admin_ui', 'webinar-ignition' ),
				$needs
			);
		}
		if ( 'gone' === $state ) {
			return _x( 'This page no longer exists.', 'admin_ui', 'webinar-ignition' );
		}
		return _x( 'This page has no WebinarIgnition shortcode, so visitors would see no form.', 'admin_ui', 'webinar-ignition' );
	}
}

/**
 * Build panel/AJAX row payloads for linked registration pages.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object.
 * @return array{rows:array<int,array<string,mixed>>,stale:array<int,array<string,mixed>>,active:int[],default:int,attachable:array<int,array{id:int,title:string}>,not_reg:array<int,array<string,mixed>>,paused:array<int,array<string,mixed>>}
 */
function wi_registration_pages_panel_payload( $webinar_id, $webinar_data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	}
	$active  = wi_registration_pages_active_ids( $webinar_id, $webinar_data );
	$default = wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data );
	// Ausgeliefert wird nicht immer die gespeicherte Seite: zeigt der gespeicherte Standard kein
	// Formular, springt die nächste nutzbare Seite ein (Scheibe B, 2026-11-11). Das Panel muss das
	// sagen, sonst behauptet die Warnzeile „Teilnehmer sehen kein Formular", während sie eins sehen.
	// Beide Antworten kommen aus derselben Funktion, damit Anzeige und Adresse nicht auseinanderlaufen.
	//
	// Der Satz hängt an der Zeile, deren Radio wirklich gesperrt ist, also an `$default` (dem
	// gespeicherten Stand, den das Panel als Wahrheit zeigt), nicht an der Antwort des Resolvers
	// (Prüfbericht 2026-11-11, Fund 3). Sonst stünde er an einer Zeile, an der nichts zu erklären ist.
	$served_id       = 0;
	$served_note     = '';
	$served_note_for = 0;
	if ( $webinar_id > 0 && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
		$served_id = (int) wi_get_default_registration_page_id_for_campaign( $webinar_id );
		if ( (int) $default > 0 && $served_id > 0 && $served_id !== (int) $default ) {
			$served_note_for = (int) $default;
			// Der Satz muss wahr sein, egal warum die gespeicherte Seite nicht ausgeliefert wird
			// (gemessen 2026-11-11 an Kampagne 161: Seite 3616 hat keine Raum-Basis-URL, ist also
			// gar nicht erreichbar, rendert aber). „Zeigt kein Formular" steht deshalb nur da, wo
			// das Urteil es sagt; sonst nennt der Satz nur das Ziel.
			$wi_reg_stored_verdict = function_exists( 'wi_page_render_verdict' )
				? wi_page_render_verdict( (int) $default )
				: array( 'renders' => true );
			$served_note = sprintf(
				! empty( $wi_reg_stored_verdict['renders'] )
					/* translators: %s: title of the page participants are sent to. */
					? _x( 'Participants are sent to “%s”.', 'admin_ui', 'webinar-ignition' )
					/* translators: %s: title of the page participants are sent to. */
					: _x( 'This page shows no form, so participants are sent to “%s” instead.', 'admin_ui', 'webinar-ignition' ),
				(string) get_the_title( $served_id )
			);
		}
	}
	$pages   = wi_get_campaign_registration_page_posts( $webinar_id );
	$rows    = array();
	$stale   = array();
	$linked  = array();
	foreach ( $pages as $page ) {
		if ( ! ( $page instanceof WP_Post ) ) {
			continue;
		}
		$pid         = (int) $page->ID;
		$page_number = (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true );
		// A page without that meta is not a WI template. The old fallback to a position
		// counter made an attached Elementor page read "Template 3" although no template 3
		// exists — a false statement, so the badge is simply left out (has_number = 0).
		$has_number  = $page_number > 0;
		if ( ! $has_number ) {
			$page_number = count( $rows ) + 1;
		}
		$is_mixed   = wi_page_content_is_mixed_reg_ty( $pid );
		$role       = $is_mixed ? 'mixed' : wi_admin_page_role_memo( $pid );
		$is_active  = in_array( $pid, $active, true );
		$linked[]   = $pid;
		$wp_status  = (string) get_post_status( $pid );
		$is_wp_draft = in_array( $wp_status, array( 'draft', 'pending' ), true );

		// Eine Wahrheit für „zeigt diese Seite ein Formular?" und „wie hängt sie an dieser
		// Kampagne?". Beides stand bisher nirgends: das Häkchen hieß „aktiv", die Zeile sah
		// aus wie „läuft", und eine Seite mit abgeschaltetem Builder stand wie eine kaputte da.
		$verdict      = function_exists( 'wi_page_render_verdict' ) ? wi_page_render_verdict( $pid ) : array();
		$render_state = isset( $verdict['state'] ) ? (string) $verdict['state'] : '';
		$render_label = '' !== $render_state ? wi_page_render_state_label( $render_state, $verdict ) : '';
		$blocked      = '' !== $render_state ? wi_page_activation_blocked_reason( $verdict, $is_mixed ) : '';
		$can_activate = ( '' === $blocked );
		$link_state   = function_exists( 'wi_page_link_state' )
			? wi_page_link_state( $pid, $webinar_id, $webinar_data )
			: array( 'link' => 'none' );
		$detachable   = ! ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $pid ) );

		// Nur eine alte Kampagnen-Markierung, keine Auswahl: das ist keine Zeile in dieser
		// Kampagne, sondern ein Rest. Er kommt in den eigenen Block darunter, damit die
		// Hauptliste wieder sagt, was sie meint. WI-Vorlagen (has_number) und die
		// Kampagnen-Hauptseite bleiben, sie gehören zur Kampagne.
		//
		// Rest heißt seit Fund 1 (2026-11-10) dreierlei zusammen: nur Meta, die Seite rendert
		// nicht, und sie bedient keinen anderen Schritt. Auf Staging trugen acht Raum-Seiten
		// (1189, 1190, 1241, 1705 bis 1710) genau dieses Meta, und ein Detach hätte die
		// Raum-Bindung gelöscht: wi_try_standalone_modern_room_funnel_for_post liest es.
		$is_stale = ( 'meta_only' === (string) ( $link_state['link'] ?? '' ) )
			&& ! $has_number
			&& empty( $verdict['renders'] )
			&& ! ( function_exists( 'wi_page_serves_another_funnel_step' ) && wi_page_serves_another_funnel_step( $pid ) );
		if ( $is_stale && function_exists( 'wi_page_is_campaign_main_page' ) && wi_page_is_campaign_main_page( $pid, $webinar_id ) ) {
			$is_stale = false;
		}
		if ( $is_stale ) {
			$stale[] = array(
				'id'           => $pid,
				'title'        => get_the_title( $pid ),
				'edit_url'     => (string) get_edit_post_link( $pid, 'raw' ),
				'render_label' => $render_label,
				'detachable'   => $detachable,
			);
			continue;
		}

		$view_url   = get_permalink( $pid );
		if ( $view_url && $webinar_id > 0 ) {
			$view_url = untrailingslashit( preg_replace( '/#.*$/', '', $view_url ) ) . '#wi-sc-anchor-' . $webinar_id;
		}
		$row_is_active = $is_active && ! $is_wp_draft && ! $is_mixed;
		$rows[]     = array(
			'id'         => $pid,
			'number'     => $page_number,
			'has_number' => $has_number ? 1 : 0,
			'title'      => get_the_title( $pid ),
			// The WordPress status is the truth in this column. "Active" now publishes and
			// unpublishes the page (wi_sync_registration_templates_selection below), so a row
			// that reads Draft really is a draft in the editor. Before, a published page the
			// campaign simply did not use was labelled "draft" while WordPress kept serving it.
			'status'     => $is_wp_draft ? 'draft' : 'live',
			'wp_status'  => $wp_status,
			'is_draft'   => $is_wp_draft ? 1 : 0,
			'is_mixed'   => $is_mixed ? 1 : 0,
			// Role and both labels come from PHP so the server markup and the dashboard JS
			// render one and the same row — the JS has no translation bridge of its own.
			'role'         => $role,
			'role_label'   => wi_page_role_admin_label( $role ),
			// Deliberately the same msgids the markup below already used, so the 26 existing
			// catalogs keep translating this the moment the update lands — a new context
			// would have shown English until the next Loco run.
			'status_label' => $is_mixed
				? wi_page_role_admin_label( 'mixed' )
				: ( $is_wp_draft ? __( 'Draft', 'webinar-ignition' ) : __( 'Live', 'webinar-ignition' ) ),
			// Das Urteil: was ein Besucher sieht, und ob „Aktiv" überhaupt etwas bewirken kann.
			'render_state'            => $render_state,
			'render_label'            => $render_label,
			'render_needs'            => isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '',
			'can_render'              => ! empty( $verdict['renders'] ) ? 1 : 0,
			'link_state'              => (string) ( $link_state['link'] ?? 'none' ),
			'can_activate'            => $can_activate ? 1 : 0,
			'activate_blocked_reason' => $blocked,
			'edit_url'   => get_edit_post_link( $pid, 'raw' ),
			'view_url'   => $view_url,
			'is_default' => ( $pid === (int) $default ),
			// Der Satz steht nur an der Zeile der gespeicherten Seite: nur dort ist er wahr.
			'served_note' => ( $pid === (int) $served_note_for ) ? $served_note : '',
			'is_active'  => $row_is_active,
			'detachable' => $detachable,
		);
	}
	// Pausierte Seiten gehören in denselben Durchlauf: der Block unter der Liste muss nach einer
	// AJAX-Aktion neu gezeichnet werden, sonst steht er mit dem alten Stand da (Fund 7).
	$paused = array();
	if ( function_exists( 'wi_campaign_pages_needing_attention' ) ) {
		$attention = wi_campaign_pages_needing_attention( $webinar_id, $webinar_data );
		$paused    = isset( $attention['editor_off'] ) ? (array) $attention['editor_off'] : array();
	}

	return array(
		'rows'        => $rows,
		'stale'       => $stale,
		'active'      => $active,
		'default'     => (int) $default,
		// Die Seite, die wirklich ausgeliefert wird, und der Satz dazu (leer, wenn beide gleich sind).
		'served'      => (int) $served_id,
		'served_note' => $served_note,
		'attachable' => wi_registration_pages_attachable_list( $webinar_id, $linked ),
		'not_reg'    => wi_get_campaign_non_registration_page_posts( $webinar_id ),
		'paused'     => $paused,
	);
}

/**
 * Markup for the "Not a registration page" block below the panel list.
 *
 * One renderer for two callers: the panel markup below and the AJAX answer after a panel
 * action. A second copy of this markup in the dashboard JS is exactly how the block kept a
 * stale Detach button after a detach, so the answer carries the rendered HTML instead.
 *
 * @param array<int,array<string,mixed>> $not_reg Rows from wi_registration_pages_panel_payload().
 * @return string Escaped HTML, empty string when there is nothing to show.
 */
function wi_registration_pages_notreg_block_html( $not_reg ) {
	if ( empty( $not_reg ) || ! is_array( $not_reg ) ) {
		return '';
	}
	ob_start();
	?>
				<div class="wi-reg-pages-panel__notreg">
					<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Not a registration page', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-lead"><?php echo esc_html( _x( 'These pages belong to this webinar but serve another step, so they are not offered as registration pages.', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<ul class="wi-reg-pages-panel__notreg-list">
						<?php foreach ( $not_reg as $wi_reg_other ) : ?>
							<?php
							$wi_other_id = ! empty( $wi_reg_other['id'] ) ? (int) $wi_reg_other['id'] : 0;
							if ( $wi_other_id < 1 ) {
								continue;
							}
							$wi_other_title = ! empty( $wi_reg_other['title'] ) ? (string) $wi_reg_other['title'] : ( '#' . $wi_other_id );
							?>
							<li class="wi-reg-pages-panel__notreg-item" data-page-id="<?php echo esc_attr( (string) $wi_other_id ); ?>">
								<span class="wi-reg-pages-panel__notreg-name"><?php echo esc_html( $wi_other_title ); ?></span>
								<span class="wi-reg-page-type" data-role="<?php echo esc_attr( isset( $wi_reg_other['role'] ) ? (string) $wi_reg_other['role'] : '' ); ?>"><?php echo esc_html( ! empty( $wi_reg_other['role_label'] ) ? (string) $wi_reg_other['role_label'] : '' ); ?></span>
								<span class="wi-reg-pages-panel__notreg-id"><?php echo esc_html( sprintf( /* translators: %d: WordPress page ID. */ _x( 'Page ID %d', 'admin_ui', 'webinar-ignition' ), $wi_other_id ) ); ?></span>
								<span class="wi-reg-pages-panel__notreg-actions">
									<?php if ( ! empty( $wi_reg_other['edit_url'] ) ) : ?>
										<a class="button button-small" href="<?php echo esc_url( (string) $wi_reg_other['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
									<?php endif; ?>
									<?php if ( ! empty( $wi_reg_other['detachable'] ) ) : ?>
										<button type="button" class="button button-small wi-reg-pages-panel__detach" data-page-id="<?php echo esc_attr( (string) $wi_other_id ); ?>"><?php esc_html_e( 'Detach', 'webinar-ignition' ); ?></button>
									<?php endif; ?>
								</span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
	<?php
	return (string) ob_get_clean();
}

if ( ! function_exists( 'wi_registration_pages_stale_block_html' ) ) {
	/**
	 * Markup für den Block „Not part of this campaign" unter der Panel-Liste.
	 *
	 * Eine Seite, die nur noch `webinarignitionx_webinar_id` trägt, aber in keiner Auswahl der
	 * Kampagne steht, ist kein Teil dieser Kampagne. Sie verschwindet nicht (dann könnte niemand sie
	 * reparieren), sie steht hier mit einem eigenen Weg: „Detach" entfernt nur die Behauptung, Inhalt
	 * und Builder-Daten bleiben unangetastet.
	 *
	 * Welche Seite hier landet, entscheidet wi_registration_pages_panel_payload(): nur eine, die
	 * nicht rendert und keinen anderen Schritt bedient (Raum, Danke, Closed, Fund 1).
	 *
	 * @param array<int,array<string,mixed>> $stale       Zeilen aus wi_registration_pages_panel_payload().
	 * @param int                            $campaign_id Kampagnen-ID (für den Satz darunter).
	 * @return string Escaped HTML, leer wenn nichts da ist.
	 */
	function wi_registration_pages_stale_block_html( $stale, $campaign_id = 0 ) {
		$campaign_id = absint( $campaign_id );
		if ( empty( $stale ) || ! is_array( $stale ) ) {
			return '';
		}
		ob_start();
		?>
					<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--stale">
						<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Not part of this campaign', 'admin_ui', 'webinar-ignition' ) ); ?></p>
						<p class="wi-reg-pages-panel__notreg-lead">
							<?php
							echo esc_html(
								$campaign_id > 0
									/* translators: %d: campaign id. */
									? sprintf( _x( 'These pages only carry an old campaign mark for campaign #%d. Their content is untouched. Remove the mark to take a page out of this list.', 'admin_ui', 'webinar-ignition' ), $campaign_id )
									: _x( 'These pages only carry an old campaign mark. Their content is untouched. Remove the mark to take a page out of this list.', 'admin_ui', 'webinar-ignition' )
							);
							?>
						</p>
						<ul class="wi-reg-pages-panel__notreg-list">
							<?php foreach ( $stale as $wi_stale_row ) : ?>
								<?php
								$wi_stale_id = ! empty( $wi_stale_row['id'] ) ? (int) $wi_stale_row['id'] : 0;
								if ( $wi_stale_id < 1 ) {
									continue;
								}
								$wi_stale_title = ! empty( $wi_stale_row['title'] ) ? (string) $wi_stale_row['title'] : ( '#' . $wi_stale_id );
								?>
								<li class="wi-reg-pages-panel__notreg-item" data-page-id="<?php echo esc_attr( (string) $wi_stale_id ); ?>">
									<span class="wi-reg-pages-panel__notreg-name"><?php echo esc_html( $wi_stale_title ); ?></span>
									<?php if ( ! empty( $wi_stale_row['render_label'] ) ) : ?>
										<span class="wi-reg-page-render"><?php echo esc_html( (string) $wi_stale_row['render_label'] ); ?></span>
									<?php endif; ?>
									<span class="wi-reg-pages-panel__notreg-id"><?php echo esc_html( sprintf( /* translators: %d: WordPress page ID. */ _x( 'Page ID %d', 'admin_ui', 'webinar-ignition' ), $wi_stale_id ) ); ?></span>
									<span class="wi-reg-pages-panel__notreg-actions">
										<?php if ( ! empty( $wi_stale_row['edit_url'] ) ) : ?>
											<a class="button button-small" href="<?php echo esc_url( (string) $wi_stale_row['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
										<?php endif; ?>
										<?php if ( ! empty( $wi_stale_row['detachable'] ) ) : ?>
											<button type="button" class="button button-small wi-reg-pages-panel__detach" data-page-id="<?php echo esc_attr( (string) $wi_stale_id ); ?>"><?php esc_html_e( 'Detach', 'webinar-ignition' ); ?></button>
										<?php endif; ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
		<?php
		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'wi_registration_pages_paused_block_html' ) ) {
	/**
	 * Block „Paused pages" für die Checkliste: Builder aus, Seite unversehrt.
	 *
	 * Bewusst kein Problem: nichts ist kaputt, nichts muss repariert werden. Der Host soll nur sehen,
	 * dass diese Seite gerade nichts anzeigt, damit er sich nicht über eine leere Vorschau wundert.
	 *
	 * @param array<int,array<string,mixed>> $paused Zeilen mit id, title, builder, edit_url.
	 * @return string Escaped HTML, leer wenn nichts da ist.
	 */
	function wi_registration_pages_paused_block_html( $paused ) {
		if ( empty( $paused ) || ! is_array( $paused ) ) {
			return '';
		}
		ob_start();
		?>
					<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--paused">
						<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Paused pages', 'admin_ui', 'webinar-ignition' ) ); ?></p>
						<p class="wi-reg-pages-panel__notreg-lead"><?php echo esc_html( _x( 'These pages belong to this webinar, but the page builder that holds their content is switched off, so visitors see no form. Nothing is broken: switch the builder on when you need the page.', 'admin_ui', 'webinar-ignition' ) ); ?></p>
						<ul class="wi-reg-pages-panel__notreg-list">
							<?php foreach ( $paused as $wi_paused_row ) : ?>
								<?php
								$wi_paused_id = ! empty( $wi_paused_row['id'] ) ? (int) $wi_paused_row['id'] : 0;
								if ( $wi_paused_id < 1 ) {
									continue;
								}
								$wi_paused_title   = ! empty( $wi_paused_row['title'] ) ? (string) $wi_paused_row['title'] : ( '#' . $wi_paused_id );
								$wi_paused_builder = ! empty( $wi_paused_row['builder'] ) ? (string) $wi_paused_row['builder'] : _x( 'The page builder', 'admin_ui', 'webinar-ignition' );
								?>
								<li class="wi-reg-pages-panel__notreg-item" data-page-id="<?php echo esc_attr( (string) $wi_paused_id ); ?>">
									<span class="wi-reg-pages-panel__notreg-name"><?php echo esc_html( $wi_paused_title ); ?></span>
									<span class="wi-reg-page-render wi-reg-page-render--editor_off">
										<?php
										echo esc_html(
											sprintf(
												/* translators: %s: page builder name, for example Oxygen Builder. */
												_x( 'Paused: %s is switched off', 'admin_ui', 'webinar-ignition' ),
												$wi_paused_builder
											)
										);
										?>
									</span>
									<span class="wi-reg-pages-panel__notreg-id"><?php echo esc_html( sprintf( /* translators: %d: WordPress page ID. */ _x( 'Page ID %d', 'admin_ui', 'webinar-ignition' ), $wi_paused_id ) ); ?></span>
									<span class="wi-reg-pages-panel__notreg-actions">
										<?php if ( ! empty( $wi_paused_row['edit_url'] ) ) : ?>
											<a class="button button-small" href="<?php echo esc_url( (string) $wi_paused_row['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
										<?php endif; ?>
									</span>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
		<?php
		return (string) ob_get_clean();
	}
}

/**
 * Panel block for a campaign that has no registration page at all.
 *
 * Same place and same shape as wi_registration_pages_notreg_block_html() above, because it answers the
 * same kind of question: something about this campaign's registration pages needs the host's attention
 * and must not be swallowed. Here the panel list is empty AND no legacy campaign page stands in either,
 * so WebinarignitionManager::webinarignition_get_permalink() falls all the way through to home_url() and
 * the registration link opens the site home page. Staging campaigns 162, 163 and 164 are in that state.
 *
 * The test is deliberately "no page id at all", never "the URL equals the home page": using a home page
 * as the registration page is a legitimate setup, and it resolves to a real page id, so it never lands here.
 *
 * @param bool $is_missing Whether the campaign resolved to no registration page.
 * @return string
 */
function wi_registration_pages_missing_block_html( $is_missing ) {
	if ( empty( $is_missing ) ) {
		return '';
	}
	ob_start();
	?>
				<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--missing">
					<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Your registration page is missing', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-lead"><?php echo esc_html( _x( 'This webinar has no registration page, so its registration link opens your site home page and visitors cannot sign up. Attach an existing page below, or create a new one.', 'admin_ui', 'webinar-ignition' ) ); ?></p>
				</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Panel block for the "HC artifact": a GB main page that is an empty container and a campaign that
 * has no registration page at all.
 *
 * Same place and shape as the other notreg blocks. The renderer no longer falls back to the legacy
 * HC registration template on this page (it would be the wrong engine), so without a registration
 * page the webinar link opens a page with no sign-up form. Two ways out, both one click: create the
 * WebinarIgnition default pages, or open the page-builder wizard for a custom page.
 *
 * @param int $campaign_id Campaign id.
 * @return string
 */
function wi_registration_pages_reg_artifact_block_html( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 ) {
		return '';
	}
	$wizard_url = function_exists( 'wi_page_builder_wizard_entry_url' )
		? wi_page_builder_wizard_entry_url( $campaign_id, 'reg' )
		: admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . $campaign_id );
	ob_start();
	?>
				<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--artifact">
					<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Your webinar page has no sign-up form', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-lead"><?php echo esc_html( _x( 'This webinar has no registration page yet, and its main page is an empty container, so visitors who open the webinar link cannot sign up. Create the standard pages now, or build your own page.', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-actions">
						<button type="button" class="button button-primary button-small wi-reg-pages-panel__provision-defaults" data-webinar-id="<?php echo esc_attr( (string) $campaign_id ); ?>"><?php echo esc_html( _x( 'Create default pages', 'admin_ui', 'webinar-ignition' ) ); ?></button>
						<a class="button button-small" href="<?php echo esc_url( $wizard_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( _x( 'Create your own page', 'admin_ui', 'webinar-ignition' ) ); ?></a>
					</p>
				</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Panel block for a custom registration page that is linked but has no WI shortcodes yet.
 *
 * The page-builder path deliberately links a title-only page the host finishes later. Until the
 * basic [wi_webinar_block] shortcodes are in it the registration form does not render, so the host
 * is told and sent straight to the block editor, where the WI shortcode wizard adds them.
 *
 * @param int $page_id     Linked registration page id.
 * @param int $campaign_id Campaign id (added to the editor URL so the wizard knows the webinar).
 * @return string
 */
function wi_registration_pages_shortcodes_missing_block_html( $page_id, $campaign_id = 0 ) {
	$page_id     = absint( $page_id );
	$campaign_id = absint( $campaign_id );
	if ( $page_id < 1 ) {
		return '';
	}
	$edit = get_edit_post_link( $page_id, 'raw' );
	if ( ! is_string( $edit ) || '' === $edit ) {
		return '';
	}
	if ( $campaign_id > 0 ) {
		$edit = add_query_arg( 'wi_campaign_id', $campaign_id, $edit );
	}
	// Liegt der Shortcode in einem ausgeschalteten Builder, ist „Shortcodes fehlen" die falsche
	// Auskunft: sie stehen da, nur das Plugin ist aus. Der Host bekommt den Builder-Namen.
	$verdict = function_exists( 'wi_page_render_verdict' ) ? wi_page_render_verdict( $page_id ) : array();
	$needs   = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';
	if ( 'editor_off' === (string) ( $verdict['state'] ?? '' ) && '' !== $needs ) {
		ob_start();
		?>
				<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--shortcodes wi-reg-pages-panel__notreg--editor-off">
					<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Your registration page is paused', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-lead">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: page builder name, for example Oxygen Builder. */
								_x( 'This page keeps its WebinarIgnition shortcodes in %s, and %s is switched off right now. Switch the builder on and the registration form appears again. Nothing on the page has been changed.', 'admin_ui', 'webinar-ignition' ),
								$needs,
								$needs
							)
						);
						?>
					</p>
				</div>
		<?php
		return (string) ob_get_clean();
	}
	ob_start();
	?>
				<div class="wi-reg-pages-panel__notreg wi-reg-pages-panel__notreg--shortcodes">
					<p class="wi-reg-pages-panel__notreg-title"><?php echo esc_html( _x( 'Your custom page is missing the basic shortcodes', 'admin_ui', 'webinar-ignition' ) ); ?></p>
					<p class="wi-reg-pages-panel__notreg-lead">
						<?php echo esc_html( _x( 'This page is linked as your registration page, but the WebinarIgnition shortcodes are not in it yet, so the registration form does not appear.', 'admin_ui', 'webinar-ignition' ) ); ?>
						<a class="button button-small" href="<?php echo esc_url( $edit ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( _x( 'Open the page and add the shortcodes', 'admin_ui', 'webinar-ignition' ) ); ?></a>
					</p>
				</div>
	<?php
	return (string) ob_get_clean();
}

if ( ! function_exists( 'wi_campaign_custom_page_missing_shortcodes' ) ) {
	/**
	 * First custom registration page of a campaign that shows no form.
	 *
	 * Bis 2026-11-10 hieß die Frage „enthält post_content einen Shortcode?". Für eine Builder-Seite
	 * war das die falsche Frage: sie trägt ihn in ihren eigenen Daten. Jetzt entscheidet das Urteil
	 * (wi_page_render_verdict): rendert die Seite, gibt es nichts zu melden; liegt der Shortcode in
	 * einem ausgeschalteten Builder, ist das ein eigener Hinweis (den der Renderer unten mit dem
	 * Builder-Namen ausspricht), und nur ohne Shortcode kommt der alte Hinweis.
	 *
	 * @param int         $webinar_id   Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded data.
	 * @return int Page id, 0 when every chosen page already carries the shortcode.
	 */
	function wi_campaign_custom_page_missing_shortcodes( $webinar_id, $webinar_data = null ) {
		$webinar_id = absint( $webinar_id );
		if ( $webinar_id < 1 ) {
			return 0;
		}
		if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->custom_registration_page ) ) {
			return 0;
		}
		$custom_ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
		foreach ( $custom_ids as $pid ) {
			if ( $pid < 1 || 'page' !== get_post_type( $pid ) ) {
				continue;
			}
			// WI template pages always ship the shortcodes; only host-built pages can lack them.
			if ( (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true ) > 0 ) {
				continue;
			}
			// A thank-you or ended page is not a registration page; it is shown in the
			// "Not a registration page" block, so it must not raise the shortcode warning.
			if ( function_exists( 'wi_page_role' ) && in_array( (string) wi_page_role( $pid ), array( 'thankyou', 'closed' ), true ) ) {
				continue;
			}
			if ( ! function_exists( 'wi_page_render_verdict' ) ) {
				$raw = (string) get_post_field( 'post_content', $pid, 'raw' );
				if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw ) ) {
					continue;
				}
				return $pid;
			}
			$verdict = wi_page_render_verdict( $pid );
			if ( ! empty( $verdict['renders'] ) ) {
				// Der Besucher sieht ein Formular, egal wo der Shortcode liegt.
				continue;
			}
			return $pid;
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_campaign_pages_needing_attention' ) ) {
	/**
	 * Was an den Registrierungsseiten einer Kampagne den Host braucht, nach Urteil getrennt.
	 *
	 * `no_shortcode` ist ein Problem (die Seite ist gewählt und zeigt nichts).
	 * `editor_off`  ist keines: der Builder ist aus, die Seite ist unversehrt. Getrennt, weil die
	 * Checkliste beides verschieden anspricht.
	 *
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded campaign object.
	 * @return array{no_shortcode:int,editor_off:array<int,array{id:int,title:string,builder:string,edit_url:string}>}
	 */
	function wi_campaign_pages_needing_attention( $campaign_id, $webinar_data = null ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'no_shortcode' => 0,
			'editor_off'   => array(),
		);
		if ( $campaign_id < 1 || ! function_exists( 'wi_page_render_verdict' ) ) {
			return $out;
		}
		$pages = wi_get_campaign_registration_page_posts( $campaign_id );
		foreach ( (array) $pages as $page ) {
			if ( ! ( $page instanceof WP_Post ) ) {
				continue;
			}
			$pid = (int) $page->ID;
			if ( $pid < 1 || 'page' !== get_post_type( $pid ) ) {
				continue;
			}
			// WI-Vorlagen bringen ihre Shortcodes mit; sie sind nie der Grund für einen Hinweis.
			if ( (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true ) > 0 ) {
				continue;
			}
			if ( function_exists( 'wi_page_is_campaign_main_page' ) && wi_page_is_campaign_main_page( $pid, $campaign_id ) ) {
				continue;
			}
			if ( function_exists( 'wi_page_role' ) && in_array( (string) wi_page_role( $pid ), array( 'thankyou', 'closed' ), true ) ) {
				continue;
			}
			// Eine Seite mit nur noch einer alten Kampagnen-Markierung ist nicht Teil dieser
			// Kampagne; sie steht im eigenen Block und gehört nicht in „Paused pages".
			if ( function_exists( 'wi_page_link_state' ) ) {
				$link = wi_page_link_state( $pid, $campaign_id, $webinar_data );
				if ( 'meta_only' === (string) ( $link['link'] ?? 'none' ) ) {
					continue;
				}
			}
			$verdict = wi_page_render_verdict( $pid );
			if ( ! empty( $verdict['renders'] ) ) {
				continue;
			}
			// `needs` setzt das Urteil nur bei editor_off, auch wenn der Zustand „draft" heißt.
			$needs_builder = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';
			if ( '' !== $needs_builder ) {
				$out['editor_off'][] = array(
					'id'       => $pid,
					'title'    => (string) get_the_title( $pid ),
					'builder'  => $needs_builder,
					'edit_url' => (string) get_edit_post_link( $pid, 'raw' ),
				);
				continue;
			}
			if ( 0 === $out['no_shortcode'] ) {
				$out['no_shortcode'] = $pid;
			}
		}
		return $out;
	}
}

/**
 * Admin UI: resolve default registration page ID (checklist + sidebar share one source).
 *
 * @param int         $webinar_id       Webinar ID.
 * @param object|null $webinar_data     Campaign object.
 * @param int[]|null  $allowed_page_ids Optional allowlist (e.g. custom_registration_page selection).
 * @return int Post ID or 0.
 */
function wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data = null, $allowed_page_ids = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 ) {
		return 0;
	}
	if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	}
	if ( ! is_object( $webinar_data ) ) {
		return 0;
	}

	$saved = 0;
	if ( isset( $webinar_data->default_registration_page ) ) {
		$saved = absint( $webinar_data->default_registration_page );
		if ( $saved > 0 && 'page' !== get_post_type( $saved ) ) {
			$saved = 0;
		}
		if ( $saved > 0 && in_array( (string) get_post_status( $saved ), array( 'draft', 'pending' ), true ) ) {
			$saved = 0;
		}
	} elseif ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
		// Gespeicherter Stand, nicht die ausgelieferte Ersatzseite: das Radio ist die Wahrheit des
		// Panels, und der Ersatz-Satz steht an genau dieser Zeile (Scheibe B, 2026-11-11).
		$saved = (int) wi_get_default_registration_page_id_for_campaign( $webinar_id, false );
	} else {
		$saved = 0;
	}
	// A thank-you page must never win as the default registration page — mirrors the guard
	// wi_resolve_campaign_thankyou_page_id() already has for the opposite direction
	// (inc/wi-thankyou-routing.php), which the registration side never had.
	if ( $saved > 0 && function_exists( 'wi_page_role' ) && 'thankyou' === wi_page_role( $saved ) ) {
		$saved = 0;
	}

	if ( null === $allowed_page_ids ) {
		$allowed_page_ids = array();
		if ( ! empty( $webinar_data->custom_registration_page ) ) {
			$allowed_page_ids = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
		}
		if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
			$allowed_page_ids = wi_campaign_filter_registration_selection_page_ids( $allowed_page_ids );
		}
		$template_active = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
		if ( ! empty( $template_active ) ) {
			if ( ! empty( $allowed_page_ids ) ) {
				$template_ids          = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
				$non_template_allowed = array_values( array_diff( $allowed_page_ids, $template_ids ) );
				$intersect = array_values( array_intersect( $allowed_page_ids, $template_active ) );
				$allowed_page_ids = ! empty( $intersect ) ? $intersect : $template_active;
				$allowed_page_ids = array_values( array_unique( array_merge( $allowed_page_ids, $non_template_allowed ) ) );
			} else {
				$allowed_page_ids = $template_active;
			}
		}
	} else {
		$allowed_page_ids = array_values( array_filter( array_map( 'absint', (array) $allowed_page_ids ) ) );
	}

	if ( $saved > 0 && ! empty( $allowed_page_ids ) && ! in_array( $saved, $allowed_page_ids, true ) ) {
		$saved = 0;
	}

	if ( $saved > 0 ) {
		return $saved;
	}

	if ( ! empty( $allowed_page_ids ) ) {
		if ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ) {
			return wi_pick_last_campaign_registration_page_id( $allowed_page_ids, $webinar_id );
		}
		return (int) end( $allowed_page_ids );
	}

	return 0;
}

/**
 * Publish checked templates; draft unchecked; set default fallback + custom_registration_page merge.
 *
 * @param int    $webinar_id       Webinar ID.
 * @param int[]  $active_ids       Template page IDs to keep live.
 * @param int    $default_page_id  Default fallback page ID.
 * @param object $webinar_data     Campaign object (mutated).
 * @param array  $toggle           Optional explicit switch: array( 'page_id' => int, 'active' => bool ),
 *                                 or a list of such switches when the host flipped several at once.
 *                                 Only the named pages may change their publication status. Without
 *                                 it no page goes on- or offline — see the block below for why.
 * @return object
 */
function wi_sync_registration_templates_selection( $webinar_id, $active_ids, $default_page_id, $webinar_data, $toggle = array() ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id <= 0 || ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}
	$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
	if ( empty( $template_ids ) ) {
		return $webinar_data;
	}
	$existing = isset( $webinar_data->custom_registration_page )
		? array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) )
		: array();
	$non_template = array_values( array_diff( $existing, $template_ids ) );
	if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
		$non_template = wi_campaign_filter_registration_selection_page_ids( $non_template );
	}
	$active_ids = array_values( array_intersect( array_map( 'absint', (array) $active_ids ), $template_ids ) );
	if ( empty( $active_ids ) ) {
		$active_ids = array( (int) end( $template_ids ) );
	}
	$default_page_id = absint( $default_page_id );
	if ( $default_page_id <= 0 || ( ! in_array( $default_page_id, $active_ids, true ) && ! in_array( $default_page_id, $non_template, true ) ) ) {
		$saved_default = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : 0;
		$default_page_id = ( $saved_default > 0 && ( in_array( $saved_default, $active_ids, true ) || in_array( $saved_default, $non_template, true ) ) ) ? $saved_default : ( function_exists( 'wi_pick_last_campaign_registration_page_id' ) ? wi_pick_last_campaign_registration_page_id( $active_ids, $webinar_id ) : (int) end( $active_ids ) );
	}
	// Active is the visibility switch for every registration page of this campaign, and switching
	// a page off really takes it off the internet. That makes it far too heavy a thing to derive
	// from a *list*: this used to walk every registration page of the campaign and draft each one
	// that was missing from $active_ids. The panel only ever sends the ticked boxes, so moving the
	// "Default fallback" radio — without touching a single tick — silently pulled every other page
	// offline. Measured on staging: 22 campaigns, 53 published pages one save away from going dark,
	// each one still labelled "Live" next to an empty box.
	//
	// So absence no longer means anything. Only a page the host explicitly switched changes its
	// status, and only that one. Several registration pages may be published at the same time —
	// a split test needs exactly that. The membership bookkeeping below is unaffected.
	//
	// The fallback page is exempt: a campaign whose default is offline has nowhere left to send a
	// visitor whose link is wrong. Statuses other than publish/draft/pending (private, future,
	// trash) are left untouched — they are the host's own decision, not ours.
	//
	// A save can carry several switches: the host ticks two boxes within the same breath and the
	// panel bundles them into one request. Reading only one of them left the other page offline.
	$toggle_list = isset( $toggle['page_id'] ) ? array( $toggle ) : (array) $toggle;
	foreach ( $toggle_list as $toggle_one ) {
		if ( ! is_array( $toggle_one ) ) {
			continue;
		}
		$toggle_page_id = isset( $toggle_one['page_id'] ) ? absint( $toggle_one['page_id'] ) : 0;
		if ( $toggle_page_id > 0 && in_array( $toggle_page_id, $template_ids, true ) ) {
			$toggle_active  = ! empty( $toggle_one['active'] ) || (int) $toggle_page_id === (int) $default_page_id;
			$current_status = (string) get_post_status( $toggle_page_id );
			// Eine Seite, die einem Besucher kein Formular zeigt, wird nicht NEU veröffentlicht
			// (dritter Durchgang, Fund 3): der Speicher-Handler filtert seine eigene Anfrage schon,
			// diese Sperre steht für jeden anderen Aufrufer. Eine Seite, die online ist, bleibt
			// online, und abwählen (auf Entwurf) ist immer erlaubt.
			if ( $toggle_active && 'publish' !== $current_status && function_exists( 'wi_page_render_verdict' ) ) {
				$wi_toggle_verdict = wi_page_render_verdict( $toggle_page_id );
				if ( empty( $wi_toggle_verdict['renders'] ) ) {
					$toggle_active = false;
				}
			}
			if ( in_array( $current_status, array( 'publish', 'draft', 'pending' ), true ) ) {
				$new_status = $toggle_active ? 'publish' : 'draft';
				if ( $current_status !== $new_status ) {
					wp_update_post(
						array(
							'ID'          => $toggle_page_id,
							'post_status' => $new_status,
						)
					);
					// Dieselbe Anfrage liest gleich wieder: das Urteil (renders hängt am Status),
					// die Quellen und die Kampagnenseiten-Liste. Ohne das Leeren zeigte die
					// Antwort den Stand von vor dem Klick (Fund 3).
					if ( function_exists( 'wi_page_source_flush' ) ) {
						wi_page_source_flush( $toggle_page_id );
					}
					if ( function_exists( 'wi_campaign_registration_pages_memo_flush' ) ) {
						wi_campaign_registration_pages_memo_flush( $webinar_id );
					}
				}
			}
		}
	}
	$webinar_data->custom_registration_page  = array_values( array_unique( array_merge( $non_template, $active_ids ) ) );
	$webinar_data->default_registration_page = (string) $default_page_id;
	return $webinar_data;
}

/**
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object.
 * @return int Registration page post ID.
 */
function wi_setup_checklist_registration_page_id( $webinar_id, $webinar_data, $data = null ) {
	if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
		$pid = wi_get_default_registration_page_id_for_campaign( (int) $webinar_id );
		if ( $pid > 0 ) {
			return $pid;
		}
	}
	if ( is_object( $data ) && ! empty( $data->postID ) ) {
		return (int) $data->postID;
	}
	if ( class_exists( 'WebinarignitionManager' ) ) {
		return (int) WebinarignitionManager::webinarignition_get_webinar_post_id( (int) $webinar_id );
	}
	return 0;
}

/**
 * The "HC artifact" alarm: a GB campaign whose main page is an empty container AND that has no
 * registration page at all.
 *
 * On such a campaign the renderer no longer falls back to the legacy HC registration template
 * (registration-tpl-01), because that page is an empty modern container, not a registration
 * surface. But with no registration page to send visitors to, the webinar link then opens a page
 * with no sign-up form. The dashboard must say so and offer the one-click repair.
 *
 * "No registration page at all" is wi_ai_campaign_lacks_registration_pages() — the same question
 * the repair (wi_ai_provision_standard_registration_pages) answers. Note that
 * wi_setup_checklist_registration_page_id() is NOT used here: it falls back to the campaign's own
 * main page (postID), so it would report a page for exactly this broken shape (staging 113 today;
 * 157 and 158 had the same shape before their repair) and the alarm would never show.
 *
 * Read-only.
 *
 * @param int         $webinar_id   Campaign id.
 * @param object|null $webinar_data Campaign object.
 * @param object|null $data         Dashboard row object (postID).
 * @return bool
 */
function wi_setup_checklist_registration_artifact( $webinar_id, $webinar_data, $data = null ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 || ! function_exists( 'wi_router_gb_main_page_without_wi_surface' ) ) {
		return false;
	}
	$main_id = ( is_object( $data ) && ! empty( $data->postID ) ) ? (int) $data->postID : 0;
	if ( $main_id < 1 && class_exists( 'WebinarignitionManager' ) ) {
		$main_id = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
	}
	if ( $main_id < 1 || ! wi_router_gb_main_page_without_wi_surface( $main_id, $webinar_id ) ) {
		return false;
	}
	if ( function_exists( 'wi_ai_campaign_lacks_registration_pages' ) ) {
		return (bool) wi_ai_campaign_lacks_registration_pages( $webinar_id, $webinar_data );
	}
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_registration_page ) ) {
		return false;
	}
	return true;
}

/**
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object.
 * @return int Thank-you page post ID (0 if legacy-only).
 */
function wi_setup_checklist_thankyou_page_id( $webinar_data, $data = null ) {
	if ( is_object( $webinar_data ) && ! empty( $webinar_data->custom_thankyou_page ) ) {
		$pid = absint( $webinar_data->custom_thankyou_page );
		if ( $pid > 0 && get_post( $pid ) ) {
			return $pid;
		}
	}
	return 0;
}

/**
 * Setup checklist steps — manual done only (default content does not auto-complete).
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar row object.
 * @param object|null $data         Dashboard row object (postID, etc.).
 * @return array<int, array<string, mixed>>
 */
function wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data = null, $ignore_age = false ) {
	$webinar_id = absint( $webinar_id );
	if ( ! $webinar_id || ! is_object( $webinar_data ) ) {
		return array();
	}
	if ( ! $ignore_age && ! wi_setup_checklist_should_show( $webinar_id, $webinar_data, $data ) ) {
		return array();
	}

	$manual_done = wi_setup_checklist_get_manual_done( $webinar_id );
	$base_admin  = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $webinar_id );

	$reg_payload    = wi_registration_pages_panel_payload( $webinar_id, $webinar_data );
	$reg_rows       = $reg_payload['rows'];
	$reg_active     = $reg_payload['active'];
	$reg_default    = $reg_payload['default'];
	$reg_attachable = $reg_payload['attachable'];
	$reg_not_reg    = isset( $reg_payload['not_reg'] ) ? $reg_payload['not_reg'] : array();
	$reg_stale      = isset( $reg_payload['stale'] ) ? $reg_payload['stale'] : array();
	// Pausiert ist kein Problem (Tobias 2026-11-10): der Builder ist aus, die Seite ist heil.
	// Der Block darunter sagt es, damit niemand eine leere Vorschau für einen Fehler hält.
	// Die Zeilen kommen aus dem Panel-Payload, damit Panel und Checkliste denselben Stand zeigen
	// (und die Kampagnenseiten nicht zweimal geladen werden).
	$reg_paused = isset( $reg_payload['paused'] ) ? (array) $reg_payload['paused'] : array();
	$reg_page_id = $reg_default;
	// An empty panel list alone does not mean "nothing there": the eight legacy campaigns on staging
	// (4, 9, 10, 11, 108, 113, 157, 158) show no rows and still hand out a working page through the
	// campaign post fallback. Only when that fallback is empty too does the registration link end up on
	// the site home page, so the resolver used by the share box is what decides here.
	$reg_missing = wi_setup_checklist_registration_page_id( $webinar_id, $webinar_data, $data ) < 1;
	// The "HC artifact": GB main page is an empty container and the campaign has no registration
	// page at all. Distinct from $reg_missing, which the postID fallback above reports as "found".
	$reg_artifact = function_exists( 'wi_setup_checklist_registration_artifact' )
		? wi_setup_checklist_registration_artifact( $webinar_id, $webinar_data, $data )
		: false;
	$reg_shortcodes_page = ( ! $reg_missing && function_exists( 'wi_campaign_custom_page_missing_shortcodes' ) )
		? (int) wi_campaign_custom_page_missing_shortcodes( $webinar_id, $webinar_data )
		: 0;
	$reg_edit    = $reg_page_id > 0 ? get_edit_post_link( $reg_page_id, 'raw' ) : '';
	$reg_view    = $reg_page_id > 0 ? get_permalink( $reg_page_id ) : '';

	$ty_page_id = wi_setup_checklist_thankyou_page_id( $webinar_data, $data );
	$ty_edit    = $ty_page_id > 0 ? get_edit_post_link( $ty_page_id, 'raw' ) : '';
	$ty_view    = $ty_page_id > 0 ? get_permalink( $ty_page_id ) : '';
	if ( '' === $ty_view && is_object( $data ) && ! empty( $data->postID ) && function_exists( 'wi_admin_safe_preview_url' ) ) {
		$ty_view = wi_admin_safe_preview_url( (int) $data->postID, array( 'thankyou' => '', 'lid' => '[lead_id]', 'preview' => 'true' ) );
	}

	$ty_actions = array(
		array(
			'label'   => __( 'Thank-you settings', 'webinar-ignition' ),
			'url'     => $base_admin . '&wi_tab=tab4',
			'tab'     => 'tab4',
			'section' => 'we_edit_ty_video',
		),
	);
	if ( '' !== $ty_edit ) {
		$ty_actions[] = array(
			'label'    => __( 'Edit', 'webinar-ignition' ),
			'url'      => $ty_edit,
			'external' => true,
		);
	}
	if ( '' !== $ty_view ) {
		$ty_actions[] = array(
			'label'    => __( 'Preview', 'webinar-ignition' ),
			'url'      => $ty_view,
			'external' => true,
		);
	}
	$ty_create = function_exists( 'wi_page_builder_wizard_entry_url' )
		? wi_page_builder_wizard_entry_url( $webinar_id, 'ty' )
		: admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . (int) $webinar_id . '&wi_surface=ty' );
	$ty_actions[] = array(
		'label'    => __( 'Create new', 'webinar-ignition' ),
		'url'      => $ty_create,
		'external' => true,
	);

	$reg_actions = array(
		array(
			'label'   => __( 'Registration settings', 'webinar-ignition' ),
			'url'     => $base_admin . '&wi_tab=tab1',
			'tab'     => 'tab1',
			'scroll'  => '#wi-reg-pages-panel',
		),
	);
	if ( '' !== $reg_edit ) {
		$reg_actions[] = array(
			'label'    => __( 'Edit', 'webinar-ignition' ),
			'url'      => $reg_edit,
			'external' => true,
		);
	}
	if ( '' !== $reg_view ) {
		$reg_actions[] = array(
			'label'    => __( 'Preview', 'webinar-ignition' ),
			'url'      => $reg_view,
			'external' => true,
		);
	}

	$items = array(
		array(
			'id'          => 'registration',
			'label'       => __( 'Registration pages reviewed', 'webinar-ignition' ),
			'hint'        => _x( 'Pick which registration pages stay live and one fallback for broken links. Tip: you can also paste the registration shortcode into a site-wide exit popup (Popup Maker or similar) to collect leads without a new page.', 'admin_marketing', 'webinar-ignition' ),
			'group'       => 'required',
			'done'        => ! empty( $manual_done['registration'] ),
			'auto_done'   => wi_setup_checklist_item_auto_done( 'registration', $webinar_data ),
			'tab'         => 'tab1',
			'url'         => $base_admin . '&wi_tab=tab1',
			'scroll'      => '#wi-reg-pages-panel',
			'edit_url'    => $reg_edit,
			'view_url'    => $reg_view,
			'edit_label'  => __( 'Edit page', 'webinar-ignition' ),
			'cta'         => __( 'Review registration pages', 'webinar-ignition' ),
			'actions'     => $reg_actions,
			'reg_pages'    => $reg_rows,
			'reg_active'   => $reg_active,
			'reg_default'  => $reg_default,
			'reg_attachable' => $reg_attachable,
			'reg_not_reg'    => $reg_not_reg,
			'reg_stale'      => $reg_stale,
			'reg_paused'     => $reg_paused,
			'reg_missing'    => $reg_missing,
			'reg_artifact'   => $reg_artifact,
			'reg_shortcodes_missing' => $reg_shortcodes_page,
		),
		array(
			'id'      => 'thankyou',
			'label'   => __( 'Thank-you page reviewed', 'webinar-ignition' ),
			'hint'    => _x( 'Open your thank-you page once as if you had just signed up. You will see whether the message and links feel clear and welcoming.', 'admin_marketing', 'webinar-ignition' ),
			'group'   => 'required',
			'done'    => ! empty( $manual_done['thankyou'] ),
			'auto_done' => wi_setup_checklist_item_auto_done( 'thankyou', $webinar_data ),
			'cta'     => __( 'Open the thank-you page', 'webinar-ignition' ),
			'actions' => $ty_actions,
		),
		array(
			'id'        => 'video',
			'label'     => __( 'Video or live room set up', 'webinar-ignition' ),
			'hint'      => _x( 'Upload your recording or connect your live stream. Placeholders do not count; your participants need real content to trust you.', 'admin_marketing', 'webinar-ignition' ),
			'group'     => 'required',
			'done'            => ! empty( $manual_done['video'] ),
			'auto_done'       => wi_setup_checklist_item_auto_done( 'video', $webinar_data ),
			'auto_done_label' => wi_setup_checklist_video_auto_detect_label( $webinar_data ),
			'tab'             => 'tab2',
			'url'       => $base_admin . '&wi_tab=tab2',
			'section'   => 'we_edit_webinar_video',
			'edit_url'  => '',
			'view_url'  => '',
			'edit_label'=> '',
			'cta'       => __( 'Add video', 'webinar-ignition' ),
		),
		array(
			'id'        => 'emails',
			'label'     => __( 'Reminder emails reviewed', 'webinar-ignition' ),
			'hint'      => _x( 'Skim each reminder email. A few personal words make them feel trustworthy before the first real sign-ups arrive.', 'admin_marketing', 'webinar-ignition' ),
			'group'     => 'required',
			'done'      => ! empty( $manual_done['emails'] ),
			'auto_done' => wi_setup_checklist_item_auto_done( 'emails', $webinar_data ),
			'tab'       => 'tab8',
			'url'       => $base_admin . '&wi_tab=tab8',
			'section'   => 'we_edit_email_signup',
			'edit_url'  => '',
			'view_url'  => '',
			'edit_label'=> '',
			'cta'       => __( 'Review emails', 'webinar-ignition' ),
		),
		array(
			'id'                   => 'lead_transfer',
			'label'                => __( 'Lead transfer setup and reviewed (optional)', 'webinar-ignition' ),
			'hint'                 => _x( 'Set up webhooks or HTML subscription first (buttons below). Webhooks-only is smoothest. Leave the AR redirect empty so participants never wait on a slow redirect.', 'admin_marketing', 'webinar-ignition' ),
			'group'                => 'optional',
			'done'                 => ! empty( $manual_done['lead_transfer'] ),
			'auto_done'            => wi_setup_checklist_item_auto_done( 'lead_transfer', $webinar_data ),
			'lead_transfer_optimal'=> function_exists( 'wi_lead_transfer_is_webhooks_only_optimal' ) && wi_lead_transfer_is_webhooks_only_optimal( $webinar_data ),
			'actions'              => array(
				array(
					'label'    => __( 'Webhooks', 'webinar-ignition' ),
					'url'      => admin_url( 'admin.php?page=webinarignition_settings&tab=webhooks' ),
					'external' => true,
				),
				array(
					'label'   => __( 'HTML subscription code', 'webinar-ignition' ),
					'url'     => $base_admin . '&wi_tab=tab3',
					'tab'     => 'tab3',
					'section' => 'we_edit_lp_ar',
					'scroll'  => '#ar_code',
				),
			),
		),
	);
	if ( function_exists( 'wi_preflight_enabled' ) && wi_preflight_enabled() ) {
		$items[] = array(
			'id'              => 'preflight',
			'label'           => __( 'Preflight', 'webinar-ignition' ),
			'hint_html'       => wi_setup_checklist_preflight_hint_html( $webinar_id ),
			'group'           => 'required',
			'done'            => ! empty( $manual_done['preflight'] ),
			'auto_done'       => wi_setup_checklist_preflight_is_done( $webinar_id ),
			'auto_done_label' => __( 'Preflight above 90%', 'webinar-ignition' ),
			'url'             => '#wi-preflight-widget',
			'cta'             => __( 'Preflight', 'webinar-ignition' ),
			'scroll'          => '#wi-preflight-widget',
		);
	}
	$items[] = array(
			'id'          => 'participant_journey',
			'label'       => wi_setup_checklist_participant_journey_label( $webinar_data ),
			'hint'        => _x( 'After lead transfer: open a private window, sign up with a test email, and walk sign-up → thank-you (and the join link if live). Five minutes now saves stress on launch day.', 'admin_marketing', 'webinar-ignition' ),
			'hint_tip'    => __( 'Right-click the button and select “Open link in private window”.', 'webinar-ignition' ),
			'group'       => 'required',
			'done'        => ! empty( $manual_done['participant_journey'] ),
			'auto_done'   => wi_setup_checklist_item_auto_done( 'participant_journey', $webinar_data ),
			'sub_heading' => __( 'After incognito test. Confirm:', 'webinar-ignition' ),
			'sub_steps'   => wi_setup_checklist_participant_journey_sub_steps( $webinar_data ),
			'tab'         => '',
			'url'         => $reg_view,
			'edit_url'    => '',
			'view_url'    => $reg_view,
			'edit_label'  => '',
			'cta'         => __( 'Open registration page', 'webinar-ignition' ),
			'external'    => true,
		);
	foreach ( wi_setup_checklist_get_dynamic_items( $webinar_id, $webinar_data ) as $dynamic_item ) {
		$items[] = $dynamic_item;
	}
	return $items;
}

/**
 * Render setup checklist panel for Tab1.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Webinar data.
 * @param object|null $data         Dashboard data.
 */
function wi_render_setup_checklist_item( $item, $webinar_id, $manual_done ) {
	$wi_item_class = 'wi-setup-checklist__item';
	if ( ! empty( $manual_done[ $item['id'] ] ) ) {
		$wi_item_class .= ' is-done';
	}
	$group = isset( $item['group'] ) ? $item['group'] : wi_setup_checklist_step_group( $item['id'] );
	$wi_item_class .= ' wi-setup-checklist__item--' . sanitize_html_class( $group );
	if ( ! empty( $item['auto_done'] ) && empty( $manual_done[ $item['id'] ] ) ) {
		$wi_item_class .= ' is-auto-done';
	}
	if ( 'registration' === $item['id'] && ! empty( $item['reg_pages'] ) ) {
		$wi_item_class .= ' wi-setup-checklist__item--registration';
	}
	$wi_setup_preflight_auto_state = '';
	if ( 'preflight' === $item['id'] ) {
		$wi_setup_preflight_auto_state = wi_setup_checklist_preflight_auto_state( $webinar_id );
	}
	?>
	<li class="<?php echo esc_attr( $wi_item_class ); ?>" data-wi-setup-step="<?php echo esc_attr( $item['id'] ); ?>" data-wi-setup-group="<?php echo esc_attr( $group ); ?>"<?php echo '' !== $wi_setup_preflight_auto_state ? ' data-wi-preflight-auto-state="' . esc_attr( $wi_setup_preflight_auto_state ) . '"' : ''; ?>>
		<?php
		$wi_preflight_cb_disabled = ( 'preflight' === $item['id'] && empty( $manual_done['preflight'] ) && ! wi_setup_checklist_preflight_is_done( $webinar_id ) );
		?>
		<label class="wi-setup-checklist__check">
			<input type="checkbox" class="wi-setup-checklist__checkbox" data-wi-setup-step="<?php echo esc_attr( $item['id'] ); ?>" data-wi-setup-group="<?php echo esc_attr( $group ); ?>" <?php checked( ! empty( $manual_done[ $item['id'] ] ) ); ?> <?php disabled( $wi_preflight_cb_disabled ); ?> />
			<span class="screen-reader-text"><?php echo esc_html( $item['label'] ); ?></span>
		</label>
		<span class="wi-setup-checklist__body">
			<span class="wi-setup-checklist__label"><?php echo esc_html( $item['label'] ); ?></span>
			<?php if ( ! empty( $item['hint_html'] ) ) : ?>
			<span class="wi-setup-checklist__hint"><?php echo wp_kses_post( $item['hint_html'] ); ?></span>
			<?php elseif ( ! empty( $item['hint'] ) ) : ?>
			<span class="wi-setup-checklist__hint"><?php echo esc_html( $item['hint'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $item['hint_tip'] ) ) : ?>
				<span class="wi-setup-checklist__tip"><?php echo esc_html( $item['hint_tip'] ); ?></span>
			<?php endif; ?>
			<?php if ( ! empty( $item['auto_done'] ) && empty( $manual_done[ $item['id'] ] ) ) : ?>
				<?php
				$wi_auto_done_label = ! empty( $item['auto_done_label'] )
					? (string) $item['auto_done_label']
					: __( 'Detected automatically', 'webinar-ignition' );
				?>
				<span class="wi-setup-checklist__badge wi-setup-checklist__badge--auto"><?php echo esc_html( $wi_auto_done_label ); ?></span>
			<?php endif; ?>
			<?php if ( 'lead_transfer' === $item['id'] && ! empty( $item['lead_transfer_optimal'] ) ) : ?>
				<span class="wi-setup-checklist__badge wi-setup-checklist__badge--ok"><?php esc_html_e( 'Webhooks only: no redirect delay', 'webinar-ignition' ); ?></span>
			<?php endif; ?>
		</span>
		<span class="wi-setup-checklist__actions">
			<?php
			$wi_checklist_actions = array();
			if ( ! empty( $item['actions'] ) && is_array( $item['actions'] ) ) {
				$wi_checklist_actions = $item['actions'];
			} elseif ( ! empty( $item['url'] ) && ! empty( $item['cta'] ) ) {
				$wi_checklist_actions[] = array(
					'label'    => $item['cta'],
					'url'      => $item['url'],
					'tab'      => isset( $item['tab'] ) ? $item['tab'] : '',
					'section'  => isset( $item['section'] ) ? $item['section'] : '',
					'scroll'   => isset( $item['scroll'] ) ? $item['scroll'] : '',
					'external' => ! empty( $item['external'] ),
				);
			}
			foreach ( $wi_checklist_actions as $wi_checklist_action ) :
				if ( empty( $wi_checklist_action['label'] ) || empty( $wi_checklist_action['url'] ) ) {
					continue;
				}
				?>
				<a class="button button-small wi-setup-checklist__cta" href="<?php echo esc_url( $wi_checklist_action['url'] ); ?>"<?php echo ! empty( $wi_checklist_action['tab'] ) ? ' data-wi-setup-tab="' . esc_attr( $wi_checklist_action['tab'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['section'] ) ? ' data-wi-setup-section="' . esc_attr( $wi_checklist_action['section'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['scroll'] ) ? ' data-wi-setup-scroll="' . esc_attr( $wi_checklist_action['scroll'] ) . '"' : ''; ?><?php echo ! empty( $wi_checklist_action['external'] ) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>><?php echo esc_html( $wi_checklist_action['label'] ); ?></a>
				<?php
			endforeach;
			?>
		</span>
		<?php if ( 'registration' === $item['id'] ) : ?>
			<?php
			$wi_reg_mode_nonce = wp_create_nonce( 'wi_registration_pages_mode_' . $webinar_id );
			$wi_reg_default    = ! empty( $item['reg_default'] ) ? (int) $item['reg_default'] : 0;
			$wi_reg_pages_list = ! empty( $item['reg_pages'] ) && is_array( $item['reg_pages'] ) ? $item['reg_pages'] : array();
			?>
			<div class="wi-reg-pages-panel" id="wi-reg-pages-panel" data-webinar-id="<?php echo esc_attr( (string) $webinar_id ); ?>" data-nonce="<?php echo esc_attr( $wi_reg_mode_nonce ); ?>" data-wi-radio-hint="<?php echo esc_attr( _x( 'Turn Active on first. Only an active page can be the fallback.', 'admin_ui', 'webinar-ignition' ) ); ?>">
				<p class="wi-reg-pages-panel__lead"><?php echo esc_html_x( 'Active publishes the page. Turn Active off and the page becomes a draft, so visitors who open its link land on your default registration page instead. Default = fallback when a link is wrong or expired. Detach removes a custom page from this webinar.', 'admin_ui', 'webinar-ignition' ); ?></p>
				<ul class="wi-reg-pages-panel__list">
					<?php foreach ( $wi_reg_pages_list as $wi_reg_page ) : ?>
						<?php
						// is-mixed was set by the dashboard JS but never here, so a mixed page
						// looked normal until the first AJAX round repainted the list.
						$wi_reg_row_class = 'wi-reg-pages-panel__row';
						if ( ! empty( $wi_reg_page['is_mixed'] ) ) {
							$wi_reg_row_class .= ' is-mixed';
						} elseif ( ! empty( $wi_reg_page['is_active'] ) ) {
							$wi_reg_row_class .= ' is-active';
						} else {
							$wi_reg_row_class .= ' is-draft';
						}
						if ( 'editor_off' === (string) ( $wi_reg_page['render_state'] ?? '' ) ) {
							$wi_reg_row_class .= ' is-paused';
						}
						if ( (int) $wi_reg_page['id'] === (int) $wi_reg_default ) {
							$wi_reg_row_class .= ' is-default';
						}
						// Das Häkchen ist gesperrt, wenn die Seite nichts anzeigen kann. Ein
						// gesperrtes Häkchen ohne Grund ist ein stiller Klick, der nichts tut.
						// Gesperrt wird nur das EINSCHALTEN (Fund 2): eine Seite, die gerade aktiv
						// ist und nicht mehr rendert, muss der Host abwählen können, sonst bleibt
						// eine leere Seite für Teilnehmer aktiv und es gibt keinen Ausweg.
						$wi_reg_can_activate  = ! isset( $wi_reg_page['can_activate'] ) || ! empty( $wi_reg_page['can_activate'] );
						$wi_reg_blocked        = isset( $wi_reg_page['activate_blocked_reason'] ) ? (string) $wi_reg_page['activate_blocked_reason'] : '';
						$wi_reg_render_state   = isset( $wi_reg_page['render_state'] ) ? (string) $wi_reg_page['render_state'] : '';
						$wi_reg_render_label   = isset( $wi_reg_page['render_label'] ) ? (string) $wi_reg_page['render_label'] : '';
						$wi_reg_page_is_active = ! empty( $wi_reg_page['is_active'] );
						$wi_reg_lock_active    = ( ! $wi_reg_page_is_active && ! $wi_reg_can_activate );
						$wi_reg_why_id         = 'wi-reg-page-why-' . (int) $wi_reg_page['id'];
						// Der Grund am Häkchen steht da, wo das Häkchen wirklich gesperrt ist.
						$wi_reg_show_why       = ( $wi_reg_lock_active && '' !== $wi_reg_blocked );
						// Das Standard-Radio bleibt bei einer gesunden Seite bedienbar; eine Seite, die
						// nichts anzeigt, ist dort gesperrt (vierter Durchgang, Fund 4). Die sichtbare
						// Zeile darunter sagt, was ein Teilnehmer sieht, und seit Scheibe B auch, an
						// welche Seite er stattdessen kommt.
						$wi_reg_radio_why_id   = 'wi-reg-page-radio-why-' . (int) $wi_reg_page['id'];
						// Der Ersatz-Satz (Scheibe B) ersetzt die Warnzeile, wenn eine andere Seite
						// ausgeliefert wird: er nennt beide Wahrheiten, diese Seite und die Adresse.
						$wi_reg_served_note    = isset( $wi_reg_page['served_note'] ) ? (string) $wi_reg_page['served_note'] : '';
						$wi_reg_show_radio_why = ( $wi_reg_page_is_active && ! $wi_reg_can_activate );
						$wi_reg_radio_reason   = ( $wi_reg_show_radio_why || '' !== $wi_reg_served_note );
						$wi_reg_chip           = '' !== $wi_reg_render_label ? wi_page_render_chip_text( $wi_reg_render_label ) : array( 'text' => '', 'full' => '', 'shortened' => false );
						?>
						<li class="<?php echo esc_attr( $wi_reg_row_class ); ?>" data-page-id="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>" data-detachable="<?php echo ! empty( $wi_reg_page['detachable'] ) ? '1' : '0'; ?>" data-can-activate="<?php echo $wi_reg_can_activate ? '1' : '0'; ?>">
							<span class="wi-reg-pages-panel__active">
								<label>
									<input type="checkbox" class="wi-reg-pages-panel__active-cb" value="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>" <?php checked( ! empty( $wi_reg_page['is_active'] ) ); ?> <?php disabled( $wi_reg_lock_active ); ?><?php echo ( $wi_reg_show_why ) ? ' title="' . esc_attr( $wi_reg_blocked ) . '" aria-describedby="' . esc_attr( $wi_reg_why_id ) . '"' : ''; ?> />
									<?php esc_html_e( 'Active', 'webinar-ignition' ); ?>
								</label>
							</span>
							<?php
							$wi_reg_title_raw = ! empty( $wi_reg_page['title'] ) ? (string) $wi_reg_page['title'] : '';
							if ( '' === $wi_reg_title_raw ) {
								/* translators: %d: template number */
								$wi_reg_title_raw = sprintf( __( 'Template %d', 'webinar-ignition' ), (int) $wi_reg_page['number'] );
							}
							?>
							<span class="wi-reg-pages-panel__title">
								<span class="wi-reg-page-title-clip" title="<?php echo esc_attr( $wi_reg_title_raw ); ?>">
									<strong class="wi-reg-page-title-text"><?php echo esc_html( $wi_reg_title_raw ); ?></strong>
								</span>
								<?php if ( ! empty( $wi_reg_page['has_number'] ) ) : ?>
										<span class="wi-reg-page-template-num"><?php echo esc_html( sprintf( /* translators: %d: template number */ __( 'Template %d', 'webinar-ignition' ), (int) $wi_reg_page['number'] ) ); ?></span>
									<?php endif; ?>
									<?php if ( ! empty( $wi_reg_page['role_label'] ) ) : ?>
										<span class="wi-reg-page-type" data-role="<?php echo esc_attr( isset( $wi_reg_page['role'] ) ? (string) $wi_reg_page['role'] : '' ); ?>"><?php echo esc_html( (string) $wi_reg_page['role_label'] ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $wi_reg_render_label ) : ?>
										<span class="wi-reg-page-render wi-reg-page-render--<?php echo esc_attr( '' !== $wi_reg_render_state ? $wi_reg_render_state : 'ok' ); ?>" title="<?php echo esc_attr( $wi_reg_chip['full'] ); ?>"><?php echo esc_html( $wi_reg_chip['text'] ); ?></span>
									<?php endif; ?>
									<span class="wi-reg-pages-panel__status"><?php echo esc_html( ! empty( $wi_reg_page['status_label'] ) ? (string) $wi_reg_page['status_label'] : ( ! empty( $wi_reg_page['is_active'] ) ? __( 'Live', 'webinar-ignition' ) : __( 'Draft', 'webinar-ignition' ) ) ); ?></span>
							</span>
							<span class="wi-reg-pages-panel__pick">
								<label>
									<?php
									// Gesperrt, wenn die Seite nicht aktiv ist, und wieder gesperrt, wenn
									// sie nichts anzeigt (vierter Durchgang, Fund 4). Die Fälle-Tabelle,
									// die der Host abgesegnet hat, sagt für eine Seite ohne Formular
									// „Default gesperrt". Der Ausweg bleibt: eine gesunde Seite wählen
									// oder die kaputte abwählen/detachen, ihr Radio ist nie mitgesperrt.
									$wi_reg_radio_disabled = empty( $wi_reg_page['is_active'] ) || ! $wi_reg_can_activate;
									// Der Grund steht als sichtbare Warnzeile darunter, nicht als Tooltip:
									// auf dem Handy gibt es keinen Tooltip (dritter Durchgang).
									$wi_reg_radio_hint     = empty( $wi_reg_page['is_active'] )
										? _x( 'Turn Active on first. Only an active page can be the fallback.', 'admin_ui', 'webinar-ignition' )
										: '';
									?>
									<input type="radio" name="wi_registration_template_default" class="wi-reg-pages-panel__default-pick wi-reg-default-input" value="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>" <?php checked( (int) $wi_reg_page['id'], $wi_reg_default ); ?> <?php disabled( $wi_reg_radio_disabled ); ?><?php echo ( $wi_reg_radio_disabled && '' !== $wi_reg_radio_hint ) ? ' title="' . esc_attr( $wi_reg_radio_hint ) . '"' : ''; ?><?php echo ( $wi_reg_radio_reason ) ? ' aria-describedby="' . esc_attr( $wi_reg_radio_why_id ) . '"' : ''; ?> />
									<?php esc_html_e( 'Default fallback', 'webinar-ignition' ); ?>
								</label>
							</span>
							<span class="wi-reg-pages-panel__actions">
								<?php if ( ! empty( $wi_reg_page['edit_url'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $wi_reg_page['edit_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit', 'webinar-ignition' ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $wi_reg_page['view_url'] ) ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $wi_reg_page['view_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Preview', 'webinar-ignition' ); ?></a>
								<?php endif; ?>
								<?php if ( ! empty( $wi_reg_page['detachable'] ) ) : ?>
									<button type="button" class="button button-small wi-reg-pages-panel__detach" data-page-id="<?php echo esc_attr( (string) $wi_reg_page['id'] ); ?>"><?php esc_html_e( 'Detach', 'webinar-ignition' ); ?></button>
								<?php endif; ?>
							</span>
							<?php if ( $wi_reg_show_why ) : ?>
								<span class="wi-reg-pages-panel__why" id="<?php echo esc_attr( $wi_reg_why_id ); ?>"><?php echo esc_html( $wi_reg_blocked ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $wi_reg_served_note ) : ?>
								<span class="wi-reg-pages-panel__why wi-reg-pages-panel__why--radio" id="<?php echo esc_attr( $wi_reg_radio_why_id ); ?>"><?php echo esc_html( $wi_reg_served_note ); ?></span>
							<?php elseif ( $wi_reg_show_radio_why ) : ?>
								<span class="wi-reg-pages-panel__why wi-reg-pages-panel__why--radio" id="<?php echo esc_attr( $wi_reg_radio_why_id ); ?>"><?php echo esc_html( _x( 'Participants do not see a form on this page. Pick a page that shows it.', 'admin_ui', 'webinar-ignition' ) ); ?></span>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php
				// Pages the role guard took out of the list above. They are shown, not
				// dropped: a page that silently disappears cannot be repaired by anyone.
				$wi_reg_not_reg = ! empty( $item['reg_not_reg'] ) && is_array( $item['reg_not_reg'] ) ? $item['reg_not_reg'] : array();
				echo wi_registration_pages_notreg_block_html( $wi_reg_not_reg ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				// Seiten, die nur noch eine alte Kampagnen-Markierung tragen: eigener Block,
				// eigener Weg (nur die Behauptung entfernen).
				$wi_reg_stale_rows = ! empty( $item['reg_stale'] ) && is_array( $item['reg_stale'] ) ? $item['reg_stale'] : array();
				echo wi_registration_pages_stale_block_html( $wi_reg_stale_rows, $webinar_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				// Pausierte Seiten: Builder aus, Seite heil. Kein Problem, nur eine Auskunft.
				$wi_reg_paused_rows = ! empty( $item['reg_paused'] ) && is_array( $item['reg_paused'] ) ? $item['reg_paused'] : array();
				echo wi_registration_pages_paused_block_html( $wi_reg_paused_rows ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				echo wi_registration_pages_missing_block_html( ! empty( $item['reg_missing'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				echo wi_registration_pages_reg_artifact_block_html( ! empty( $item['reg_artifact'] ) ? (int) $webinar_id : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
				echo wi_registration_pages_shortcodes_missing_block_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
					! empty( $item['reg_shortcodes_missing'] ) ? (int) $item['reg_shortcodes_missing'] : 0,
					$webinar_id
				);
				?>
				<?php
				$wi_reg_attachable = ! empty( $item['reg_attachable'] ) && is_array( $item['reg_attachable'] ) ? $item['reg_attachable'] : array();
				?>
				<div class="wi-reg-pages-panel__attach">
					<label class="wi-reg-pages-panel__attach-label" for="wi-reg-pages-attach-query"><?php esc_html_e( 'Add page', 'webinar-ignition' ); ?></label>
					<div class="wi-reg-pages-panel__attach-search">
						<input type="search" class="inputField inputFieldDash2 wi-reg-pages-panel__attach-query" id="wi-reg-pages-attach-query" placeholder="<?php esc_attr_e( 'Search by page ID or title…', 'webinar-ignition' ); ?>" autocomplete="off" />
						<select id="wi-reg-pages-attach-select" class="wi-reg-pages-panel__attach-select" size="6" aria-label="<?php esc_attr_e( 'Select a page with registration shortcodes', 'webinar-ignition' ); ?>">
							<option value=""><?php esc_html_e( '-- Pages with this webinar registration shortcode --', 'webinar-ignition' ); ?></option>
							<?php foreach ( $wi_reg_attachable as $wi_att ) : ?>
								<?php
								$wi_att_id    = ! empty( $wi_att['id'] ) ? (int) $wi_att['id'] : 0;
								$wi_att_title = ! empty( $wi_att['title'] ) ? (string) $wi_att['title'] : '';
								$wi_att_mixed = ! empty( $wi_att['mixed'] );
								$wi_att_ok    = ! isset( $wi_att['attachable'] ) || ! empty( $wi_att['attachable'] );
								if ( $wi_att_id < 1 ) {
									continue;
								}
								$wi_att_label = $wi_att_id . ' - ' . $wi_att_title;
								if ( $wi_att_mixed ) {
									$wi_att_label .= ' (' . __( 'mixed shortcodes: fix in editor', 'webinar-ignition' ) . ')';
								} elseif ( ! empty( $wi_att['is_draft'] ) ) {
									$wi_att_label .= ' (' . __( 'Draft', 'webinar-ignition' ) . ')';
								}
								?>
								<option value="<?php echo esc_attr( (string) $wi_att_id ); ?>"<?php echo ( $wi_att_mixed || ! $wi_att_ok ) ? ' disabled data-mixed="1"' : ''; ?><?php echo ! empty( $wi_att['is_draft'] ) ? ' data-draft="1"' : ''; ?>><?php echo esc_html( $wi_att_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<button type="button" class="button button-small wi-reg-pages-panel__attach-btn"><?php esc_html_e( 'Attach', 'webinar-ignition' ); ?></button>
					<button type="button" class="button button-small wi-reg-pages-panel__open-insert-btn" style="display:none;"><?php esc_html_e( 'Open & insert shortcode', 'webinar-ignition' ); ?> &#8599;</button>
					<?php
					$wi_create_reg_url = admin_url( 'post-new.php?post_type=page&wi_campaign_id=' . (int) $webinar_id );
					?>
					<a class="button button-small wi-reg-pages-panel__create-new" href="<?php echo esc_url( $wi_create_reg_url ); ?>"><?php esc_html_e( 'Create new', 'webinar-ignition' ); ?></a>
					<span class="wi-reg-pages-panel__attach-info" title="<?php esc_attr_e( 'Search any page by ID or title. Pages that already contain this webinar\'s registration shortcode can be attached; pages without it open in a new tab so you can insert the shortcode, then come back. Mixed registration + thank-you pages appear in red and cannot be attached until fixed.', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Search any page by ID or title. Pages with the shortcode can be attached; pages without it can be opened to insert it first.', 'webinar-ignition' ); ?>">i</span>
				</div>
				<p class="wi-reg-pages-panel__note" aria-live="polite"></p>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $item['sub_steps'] ) && is_array( $item['sub_steps'] ) ) : ?>
			<div class="wi-setup-checklist__subs">
			<?php if ( ! empty( $item['sub_heading'] ) ) : ?>
				<p class="wi-setup-checklist__sub-heading"><?php echo esc_html( $item['sub_heading'] ); ?></p>
			<?php endif; ?>
			<ul class="wi-setup-checklist__sublist">
				<?php foreach ( $item['sub_steps'] as $wi_sub_step ) : ?>
					<?php
					$wi_sub_id = isset( $wi_sub_step['id'] ) ? (string) $wi_sub_step['id'] : '';
					if ( '' === $wi_sub_id ) {
						continue;
					}
					$wi_sub_group = isset( $wi_sub_step['group'] ) ? (string) $wi_sub_step['group'] : 'optional-sub';
					?>
					<li class="wi-setup-checklist__subitem<?php echo ! empty( $manual_done[ $wi_sub_id ] ) ? ' is-done' : ''; ?>">
						<label class="wi-setup-checklist__subcheck">
							<input type="checkbox" class="wi-setup-checklist__checkbox wi-setup-checklist__checkbox--sub" data-wi-setup-step="<?php echo esc_attr( $wi_sub_id ); ?>" data-wi-setup-group="<?php echo esc_attr( $wi_sub_group ); ?>" data-wi-setup-sub="1" <?php checked( ! empty( $manual_done[ $wi_sub_id ] ) ); ?> />
							<span><?php echo esc_html( $wi_sub_step['label'] ); ?></span>
						</label>
					</li>
				<?php endforeach; ?>
			</ul>
			</div>
		<?php endif; ?>
	</li>
	<?php
}

function wi_render_setup_checklist( $webinar_id, $webinar_data, $data = null ) {
	$webinar_id = absint( $webinar_id );
	$items      = wi_setup_checklist_get_items( $webinar_id, $webinar_data, $data );
	if ( empty( $items ) ) {
		return;
	}

	wi_setup_checklist_sync_preflight_manual( $webinar_id );
	$manual_done    = wi_setup_checklist_get_manual_done( $webinar_id );
	$progress       = wi_setup_checklist_progress_counts( $items, $manual_done );
	$required_done  = $progress['required_done'];
	$required_total = $progress['required_total'];
	$required_pct   = $progress['required_pct'];
	$is_complete    = $required_total > 0 && $required_done >= $required_total;

	if ( $is_complete && ! wi_setup_checklist_is_collapsed( $webinar_id, 0, $data ) ) {
		wi_setup_checklist_set_collapsed( $webinar_id, true );
	}

	$is_collapsed = wi_setup_checklist_is_collapsed( $webinar_id, 0, $data );
	$reg_page_id  = wi_setup_checklist_registration_page_id( $webinar_id, $webinar_data, $data );
	$reg_share_url = $reg_page_id > 0 ? get_permalink( $reg_page_id ) : '';
	$nonce        = wp_create_nonce( 'wi_setup_checklist_' . $webinar_id );
	$collapse_nonce = wp_create_nonce( 'wi_setup_checklist_collapse_' . $webinar_id );
	?>
	<div class="wi-setup-checklist wi-admin-simple<?php echo $is_complete ? ' is-complete' : ''; ?><?php echo $is_collapsed ? ' is-collapsed' : ''; ?>" id="wi-setup-checklist" data-webinar-id="<?php echo esc_attr( (string) $webinar_id ); ?>" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-collapse-nonce="<?php echo esc_attr( $collapse_nonce ); ?>" data-required-total="<?php echo esc_attr( (string) $required_total ); ?>" data-reg-url="<?php echo esc_attr( $reg_share_url ); ?>" data-complete-message="<?php echo esc_attr( wi_setup_checklist_complete_success_message() ); ?>">
		<div class="wi-setup-checklist__head">
			<button type="button" class="wi-setup-checklist__toggle button-link" aria-expanded="<?php echo $is_collapsed ? 'false' : 'true'; ?>" aria-controls="wi-setup-checklist-body">
				<strong><?php esc_html_e( 'Your setup steps', 'webinar-ignition' ); ?></strong>
			</button>
			<span class="wi-setup-checklist__progress"><?php
			echo esc_html(
				$is_complete
					? wi_setup_checklist_complete_success_message()
					/* translators: %1$d: completed steps, %2$d: total steps */
					: sprintf( __( '%1$d of %2$d done', 'webinar-ignition' ), $required_done, $required_total )
			);
			?></span>
		</div>
		<div class="wi-setup-checklist__bar" role="progressbar" aria-valuenow="<?php echo esc_attr( (string) $required_done ); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $required_total ); ?>" aria-label="<?php esc_attr_e( 'Setup progress', 'webinar-ignition' ); ?>">
			<span class="wi-setup-checklist__bar-fill" style="width: <?php echo esc_attr( (string) $required_pct ); ?>%;"></span>
		</div>
		<div class="wi-setup-checklist__body-wrap" id="wi-setup-checklist-body">
			<p class="wi-setup-checklist__intro"><?php esc_html_e( 'Review each step yourself. We only mark done when you confirm. Starter content is a draft, not ready to share yet.', 'webinar-ignition' ); ?></p>
			<ol class="wi-setup-checklist__list">
				<?php
				foreach ( $items as $item ) :
					wi_render_setup_checklist_item( $item, $webinar_id, $manual_done );
				endforeach;
				?>
			</ol>
			<div class="wi-setup-checklist__spread-tease"<?php echo $is_complete ? ' hidden' : ''; ?>>
				<p class="wi-setup-checklist__spread-tease-lead"><?php echo esc_html_x( 'Option to spread your webinar when you reach 100%.', 'admin_marketing', 'webinar-ignition' ); ?></p>
				<h4 class="wi-setup-checklist__spread-title"><?php esc_html_e( 'Experience WebinarIgnition live', 'webinar-ignition' ); ?></h4>
				<p class="wi-setup-checklist__spread-tease-hint"><?php echo wp_kses_post( wi_setup_checklist_live_webinars_hint_html() ); ?></p>
			</div>
		</div>
		<div class="wi-setup-checklist__spread-complete"<?php echo $is_complete ? '' : ' hidden'; ?>>
			<p class="wi-setup-checklist__spread-success"><?php echo esc_html( wi_setup_checklist_complete_success_message() ); ?></p>
			<h4 class="wi-setup-checklist__spread-title"><?php esc_html_e( 'Share your registration link', 'webinar-ignition' ); ?></h4>
			<p class="wi-setup-checklist__spread-hint"><?php echo esc_html_x( 'Share it on social media, in your email marketing, from your mail program, or link it on your website.', 'admin_marketing', 'webinar-ignition' ); ?></p>
			<?php if ( '' !== $reg_share_url ) : ?>
				<div class="wi-setup-checklist__spread-url-row">
					<input type="text" class="wi-setup-checklist__spread-url regular-text" readonly value="<?php echo esc_attr( $reg_share_url ); ?>" />
					<button type="button" class="button wi-setup-checklist__spread-copy"><?php esc_html_e( 'Copy link', 'webinar-ignition' ); ?></button>
				</div>
			<?php endif; ?>
			<p class="wi-setup-checklist__spread-hint wi-setup-checklist__spread-hint--links wi-setup-checklist__spread-hint--complete-live"><?php echo wp_kses_post( wi_setup_checklist_complete_live_hint_html() ); ?></p>
		</div>
	</div>
	<?php
}

/**
 * AJAX: save manual checklist checkbox.
 */
function wi_setup_checklist_ajax_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$step_id    = isset( $_POST['step_id'] ) ? sanitize_key( wp_unslash( $_POST['step_id'] ) ) : '';
	$done       = isset( $_POST['done'] ) ? wp_validate_boolean( wp_unslash( $_POST['done'] ) ) : false;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	if ( $webinar_id <= 0 || '' === $step_id || ! wp_verify_nonce( $nonce, 'wi_setup_checklist_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( ! wi_setup_checklist_should_show( $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( 'preflight' === $step_id && $done && ! wi_setup_checklist_preflight_is_done( $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Preflight must be above 90% before you can mark this step done.', 'webinar-ignition' ) ), 400 );
	}

	wi_setup_checklist_set_manual_done( $webinar_id, $step_id, $done );

	$manual       = wi_setup_checklist_get_manual_done( $webinar_id );
	$webinar_data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	$items        = ( is_object( $webinar_data ) ) ? wi_setup_checklist_get_items( $webinar_id, $webinar_data ) : array();
	$progress     = wi_setup_checklist_progress_counts( $items, $manual );
	$required_done  = $progress['required_done'];
	$required_total = $progress['required_total'];
	$required_pct   = $progress['required_pct'];
	$is_complete    = $required_total > 0 && $required_done >= $required_total;

	if ( $is_complete ) {
		wi_setup_checklist_set_collapsed( $webinar_id, true );
	}

	wp_send_json_success(
		array(
			'done'           => (bool) $done,
			'progress'       => $is_complete
				? wi_setup_checklist_complete_success_message()
				: sprintf(
					/* translators: 1: completed steps, 2: total steps */
					__( '%1$d of %2$d done', 'webinar-ignition' ),
					$required_done,
					$required_total
				),
			'done_count'     => $required_done,
			'total'          => $required_total,
			'progress_pct'   => $required_pct,
			'is_complete'    => $is_complete,
			'auto_collapse'  => $is_complete,
		)
	);
}
add_action( 'wp_ajax_wi_setup_checklist_save', 'wi_setup_checklist_ajax_save' );

/**
 * AJAX: toggle checklist collapsed state.
 */
function wi_setup_checklist_ajax_collapse() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$collapsed  = isset( $_POST['collapsed'] ) ? wp_validate_boolean( wp_unslash( $_POST['collapsed'] ) ) : false;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_setup_checklist_collapse_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	wi_setup_checklist_set_collapsed( $webinar_id, $collapsed );

	wp_send_json_success( array( 'collapsed' => $collapsed ) );
}
add_action( 'wp_ajax_wi_setup_checklist_collapse', 'wi_setup_checklist_ajax_collapse' );

/**
 * Refuse a panel change and hand the unchanged rows back.
 *
 * Without the rows the panel would keep the checkbox the host just moved while the server did
 * nothing — the box would claim a page is offline that is still perfectly public. Ends the request.
 *
 * @param int         $webinar_id   Webinar ID.
 * @param object|null $webinar_data Campaign object (unchanged).
 * @param string      $message      Why this was refused, in the host's language.
 * @param array       $extra        Additional answer fields, e.g. the refused pages with their reason.
 * @return void
 */
function wi_registration_pages_reject( $webinar_id, $webinar_data, $message, $extra = array() ) {
	$payload = wi_registration_pages_panel_payload( $webinar_id, $webinar_data );
	$data    = array(
		'message'    => $message,
		'pages'      => $payload['rows'],
		'active'     => $payload['active'],
		'default'    => $payload['default'],
		'attachable' => $payload['attachable'],
	);
	if ( is_array( $extra ) && ! empty( $extra ) ) {
		$data = array_merge( $data, $extra );
	}
	wp_send_json_error( $data, 400 );
}

/**
 * AJAX: registration pages sync / attach / detach (single panel source of truth).
 */
function wi_registration_pages_usage_ajax_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$default_id = isset( $_POST['default_page_id'] ) ? absint( $_POST['default_page_id'] ) : 0;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	$op         = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : 'sync';
	$page_id    = isset( $_POST['page_id'] ) ? absint( $_POST['page_id'] ) : 0;
	$active_raw = isset( $_POST['active_page_ids'] ) ? wp_unslash( $_POST['active_page_ids'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	// The one page the host just switched, named outright. Saving anything else in the panel —
	// moving the default radio, attaching, renaming — leaves every publication status alone.
	// Several at once when the host clicked twice in quick succession — the panel bundles them so
	// none is lost. The single field below stays for a panel script still sitting in a browser cache.
	$toggle_page  = isset( $_POST['toggle_page_id'] ) ? absint( $_POST['toggle_page_id'] ) : 0;
	$toggles_raw  = isset( $_POST['toggles'] ) ? (array) wp_unslash( $_POST['toggles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$toggle_by_id = array();
	foreach ( $toggles_raw as $toggle_row ) {
		if ( ! is_array( $toggle_row ) || empty( $toggle_row['page_id'] ) ) {
			continue;
		}
		$row_page_id = absint( $toggle_row['page_id'] );
		if ( $row_page_id > 0 ) {
			$toggle_by_id[ $row_page_id ] = array(
				'page_id' => $row_page_id,
				'active'  => ! empty( $toggle_row['active'] ) && '0' !== (string) $toggle_row['active'],
			);
		}
	}
	if ( empty( $toggle_by_id ) && $toggle_page > 0 ) {
		$toggle_by_id[ $toggle_page ] = array(
			'page_id' => $toggle_page,
			'active'  => ! empty( $_POST['toggle_active'] ) && '0' !== (string) $_POST['toggle_active'],
		);
	}
	$toggle = array_values( $toggle_by_id );

	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_registration_pages_mode_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	if ( ! in_array( $op, array( 'sync', 'attach', 'detach', 'publish' ), true ) ) {
		$op = 'sync';
	}

	$active_ids = array_values( array_filter( array_map( 'absint', (array) $active_raw ) ) );

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	// Seiten, deren Aktivieren der Server abgelehnt hat (dritter Durchgang, Fund 3). Steht vor den
	// Zweigen, damit jede Antwort das Feld trägt und das JS es immer lesen kann.
	$wi_blocked_activations = array();

	if ( 'attach' === $op ) {
		if ( $page_id < 1 || 'page' !== get_post_type( $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page.', 'webinar-ignition' ) ), 400 );
		}
		$st = (string) get_post_status( $page_id );
		if ( ! in_array( $st, array( 'publish', 'future', 'draft', 'pending' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page status.', 'webinar-ignition' ) ), 400 );
		}
		if ( wi_page_content_is_mixed_reg_ty( $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This page mixes registration and thank-you shortcodes. Open it and choose one surface first.', 'webinar-ignition' ) ), 400 );
		}
		if ( ! wi_page_has_reg_shortcode_for_campaign( $page_id, $webinar_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has no registration shortcode for this webinar.', 'webinar-ignition' ) ), 400 );
		}
		if ( ! function_exists( 'wi_sc_link_page_to_campaign_core' ) ) {
			wp_send_json_error( array( 'message' => __( 'Attach is not available.', 'webinar-ignition' ) ), 400 );
		}
		$set_default = in_array( $st, array( 'publish', 'future' ), true );
		$linked = wi_sc_link_page_to_campaign_core( $page_id, $webinar_id, 'registration', false );
		if ( is_wp_error( $linked ) ) {
			wp_send_json_error( array( 'message' => $linked->get_error_message() ), 400 );
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( is_object( $webinar_data ) ) {
			$active_now = wi_registration_pages_active_ids( $webinar_id, $webinar_data );
			if ( $set_default && ! in_array( $page_id, $active_now, true ) ) {
				$active_now[] = $page_id;
			}
			if ( $set_default && $default_id < 1 ) {
				$default_id = isset( $webinar_data->default_registration_page ) ? absint( $webinar_data->default_registration_page ) : $page_id;
			}
			if ( ! $set_default ) {
				// Draft attach: keep listed but not active/default.
				$webinar_data = wi_sync_registration_templates_selection( $webinar_id, $active_now, $default_id, $webinar_data );
			} else {
				$webinar_data = wi_sync_registration_templates_selection( $webinar_id, $active_now, $default_id, $webinar_data );
			}
			update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
		}
	} elseif ( 'publish' === $op ) {
		if ( $page_id < 1 || 'page' !== get_post_type( $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page.', 'webinar-ignition' ) ), 400 );
		}
		if ( ! current_user_can( 'publish_pages' ) && ! current_user_can( 'edit_post', $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot publish this page.', 'webinar-ignition' ) ), 403 );
		}
		// Dieselbe Sperre wie am Häkchen (vierter Durchgang, Fund 5): der Publish-Knopf stand
		// neben einer Entwurfszeile, deren Aktivieren der Server schon verweigert, und
		// veröffentlichte ohne Urteil. Eine Seite, die nichts anzeigt oder Registrierung und
		// Danke mischt, bleibt Entwurf, und die Antwort nennt den Grund.
		$wi_pub_verdict = function_exists( 'wi_page_render_verdict' ) ? wi_page_render_verdict( $page_id ) : array();
		$wi_pub_mixed   = wi_page_content_is_mixed_reg_ty( $page_id );
		$wi_pub_reason  = function_exists( 'wi_page_activation_blocked_reason' )
			? (string) wi_page_activation_blocked_reason( $wi_pub_verdict, $wi_pub_mixed )
			: '';
		if ( '' !== $wi_pub_reason ) {
			$wi_blocked_activations[] = array(
				'page_id' => (int) $page_id,
				'title'   => (string) get_the_title( $page_id ),
				'reason'  => $wi_pub_reason,
			);
			wi_registration_pages_reject(
				$webinar_id,
				$webinar_data,
				$wi_pub_reason,
				array(
					'blocked' => $wi_blocked_activations,
					'op'      => $op,
				)
			);
		}
		$result = wp_update_post(
			array(
				'ID'          => $page_id,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		// Dieselbe Anfrage liest gleich wieder: das Urteil hing am alten Status. Ohne das Leeren
		// zeigte die Antwort die Zeile weiter als Entwurf, obwohl sie gerade online ging.
		if ( function_exists( 'wi_page_source_flush' ) ) {
			wi_page_source_flush( $page_id );
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	} elseif ( 'detach' === $op ) {
		if ( $page_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid page.', 'webinar-ignition' ) ), 400 );
		}
		if ( function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $page_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Wizard-created pages cannot be detached. Turn Active off instead.', 'webinar-ignition' ) ), 400 );
		}
		$active_now = wi_registration_pages_active_ids( $webinar_id, $webinar_data );
		if ( count( $active_now ) <= 1 && in_array( $page_id, $active_now, true ) ) {
			wp_send_json_error( array( 'message' => __( 'Keep at least one registration page active.', 'webinar-ignition' ) ), 400 );
		}
		if ( ! function_exists( 'wi_sc_detach_registration_from_campaign' ) ) {
			wp_send_json_error( array( 'message' => __( 'Detach is not available.', 'webinar-ignition' ) ), 400 );
		}
		$detached = wi_sc_detach_registration_from_campaign( $page_id, $webinar_id );
		if ( is_wp_error( $detached ) ) {
			wp_send_json_error( array( 'message' => $detached->get_error_message() ), 400 );
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	} else {
		$template_ids = wi_get_registration_template_page_ids( $webinar_id, $webinar_data );
		if ( empty( $template_ids ) ) {
			if ( $default_id > 0 ) {
				$allowed = array();
				if ( ! empty( $webinar_data->custom_registration_page ) ) {
					$allowed = array_values( array_filter( array_map( 'absint', (array) $webinar_data->custom_registration_page ) ) );
				}
				if ( function_exists( 'wi_campaign_filter_registration_selection_page_ids' ) ) {
					$allowed = wi_campaign_filter_registration_selection_page_ids( $allowed );
				}
				if ( empty( $allowed ) || in_array( $default_id, $allowed, true ) ) {
					$webinar_data->default_registration_page = (string) $default_id;
				}
			}
		} else {
			if ( empty( $active_ids ) ) {
				$active_ids = wi_get_registration_template_active_ids( $webinar_id, $webinar_data );
			}
			// Active now takes a real page offline, so two things are refused here instead of
			// silently carried out. Both were client-side only before, and a client-side rule
			// protects nobody once a page can disappear from the internet.
			$wi_active_in_panel = array_values( array_intersect( array_map( 'absint', $active_ids ), $template_ids ) );
			if ( empty( $wi_active_in_panel ) ) {
				wi_registration_pages_reject( $webinar_id, $webinar_data, _x( 'Keep at least one registration page active. An inactive page goes offline, so this webinar would have no page left for visitors.', 'admin_ui', 'webinar-ignition' ) );
			}
			$wi_active_before  = wi_registration_pages_active_ids( $webinar_id, $webinar_data );
			// Eine Seite, die nichts anzeigt, wird nicht NEU aktiviert (dritter Durchgang, Fund 3).
			// Die Oberfläche sperrt das Häkchen, aber ein POST kommt an ihr vorbei, und dann würde
			// die Seite veröffentlicht und in die Auswahl genommen, obwohl kein Teilnehmer ein
			// Formular sieht. Der Rest der Anfrage läuft normal weiter; die Antwort nennt die
			// abgelehnten Seiten, damit das JS es in der Notizzeile sagt.
			$wi_kept_active = array();
			foreach ( $wi_active_in_panel as $wi_candidate_id ) {
				// „Neu aktiviert" hängt am WordPress-Status, nicht an der Auswahl (vierter
				// Durchgang, Fund 2). Der alte Test fragte custom_registration_page, nicht das
				// Häkchen: eine Seite, die in der Auswahl steht, aber Entwurf ist, zeigte ein
				// leeres Häkchen und galt hier als „schon aktiv". Sie wurde ohne Urteil
				// durchgewinkt, also still veröffentlicht, und der Host sah keinen Grund.
				if ( 'publish' === (string) get_post_status( $wi_candidate_id ) ) {
					// Schon veröffentlicht: ein Häkchen ist keine neue Aktivierung. Bestehende
					// Seiten bleiben abwählbar und werden nicht erneut geprüft, auch wenn sie
					// gerade nichts anzeigen.
					$wi_kept_active[] = $wi_candidate_id;
					continue;
				}
				$wi_candidate_verdict = function_exists( 'wi_page_render_verdict' ) ? wi_page_render_verdict( $wi_candidate_id ) : array();
				// Gemischt heißt: Registrierung und Danke auf einer Seite. Das Urteil sagt dort
				// renders = true, die Oberfläche sperrt die Seite aber trotzdem (Fund 3), also
				// muss der Server denselben Wert kennen wie das Panel.
				$wi_candidate_mixed = wi_page_content_is_mixed_reg_ty( $wi_candidate_id );
				if ( empty( $wi_candidate_mixed ) && ! empty( $wi_candidate_verdict['renders'] ) ) {
					$wi_kept_active[] = $wi_candidate_id;
					continue;
				}
				$wi_blocked_activations[] = array(
					'page_id' => (int) $wi_candidate_id,
					'title'   => (string) get_the_title( $wi_candidate_id ),
					'reason'  => function_exists( 'wi_page_activation_blocked_reason' )
						? (string) wi_page_activation_blocked_reason( $wi_candidate_verdict, $wi_candidate_mixed )
						: '',
				);
			}
			if ( ! empty( $wi_blocked_activations ) ) {
				$wi_blocked_ids = array();
				foreach ( $wi_blocked_activations as $wi_blocked_row ) {
					$wi_blocked_ids[] = (int) $wi_blocked_row['page_id'];
				}
				// $wi_kept_active ist die Wahrheit (vierter Durchgang, Fund 1). Der alte Stand darf
				// keine Seite zurückholen, die der Host in derselben Anfrage abgehakt hat: ihr
				// Toggle bleibt gültig, sie würde also zum Entwurf und stünde trotzdem wieder in
				// der Auswahl. Nur wenn die Anfrage gar keinen Schalter trägt (Sidebar-Speichern,
				// Radio ohne Häkchen), bleibt der gespeicherte Stand stehen.
				if ( empty( $wi_kept_active ) && empty( $toggle ) ) {
					$wi_kept_active = array_values( array_intersect( $wi_active_before, $template_ids ) );
				}
				if ( empty( $wi_kept_active ) ) {
					// Nichts von dem, was der Host angehakt hat, darf online gehen, und der alte
					// Stand wird nicht wiederhergestellt: die Anfrage wird ganz abgelehnt, die
					// Antwort trägt die unveränderten Zeilen und die abgelehnten Seiten mit Grund.
					wi_registration_pages_reject(
						$webinar_id,
						$webinar_data,
						_x( 'Keep at least one registration page active. An inactive page goes offline, so this webinar would have no page left for visitors.', 'admin_ui', 'webinar-ignition' ),
						array(
							'blocked' => $wi_blocked_activations,
							'op'      => $op,
						)
					);
				}
				$wi_active_in_panel = $wi_kept_active;
				// Auswahl und Schalter: beide ohne die abgelehnte Seite. Ohne das würde der
				// Toggle-Zweig von wi_sync_registration_templates_selection() genau die Seite
				// veröffentlichen, die das Häkchen gerade nicht bekommen hat.
				$active_ids     = $wi_active_in_panel;
				$wi_toggle_kept = array();
				foreach ( $toggle as $wi_toggle_row ) {
					$wi_toggle_kept_id = isset( $wi_toggle_row['page_id'] ) ? (int) $wi_toggle_row['page_id'] : 0;
					if ( in_array( $wi_toggle_kept_id, $wi_blocked_ids, true ) ) {
						continue;
					}
					$wi_toggle_kept[] = $wi_toggle_row;
				}
				$toggle = $wi_toggle_kept;
				// Eine Seite, die nicht aktiv werden darf, kann auch nicht der Standard sein.
				if ( in_array( (int) $default_id, $wi_blocked_ids, true ) ) {
					$default_id = 0;
				}
			}
			$wi_wanted_default = $default_id > 0
				? $default_id
				: (int) wi_admin_resolve_default_registration_page_id( $webinar_id, $webinar_data );
			if ( $wi_wanted_default > 0
				&& in_array( $wi_wanted_default, $wi_active_before, true )
				&& ! in_array( $wi_wanted_default, $wi_active_in_panel, true ) ) {
				wi_registration_pages_reject( $webinar_id, $webinar_data, _x( 'The default registration page has to stay active, because it is where visitors land when a link is wrong or expired. Pick another page as the default first.', 'admin_ui', 'webinar-ignition' ) );
			}
			// A page that is the webinar page of a campaign may not leave publish: the guard on
			// pre_post_update (webinarignition_protect_update_webinar_page) stops that with
			// wp_die(). That kills this request mid-answer, so the panel gets plain text where it
			// expects JSON and can only show its own catch-all line — the host never learns why.
			// Refused here instead, with the reason. The guard stays as the last line of defence.
			foreach ( $toggle as $wi_toggle_row ) {
				$wi_toggle_id = isset( $wi_toggle_row['page_id'] ) ? absint( $wi_toggle_row['page_id'] ) : 0;
				if ( $wi_toggle_id < 1 || ! empty( $wi_toggle_row['active'] ) ) {
					continue;
				}
				if ( (int) $wi_toggle_id === (int) $default_id ) {
					continue;
				}
				if ( 'publish' !== (string) get_post_status( $wi_toggle_id ) ) {
					continue;
				}
				if ( ! function_exists( 'webinarignition_admin_is_webinar_page' ) ) {
					break;
				}
				$wi_owner = webinarignition_admin_is_webinar_page( $wi_toggle_id );
				if ( ! $wi_owner ) {
					continue;
				}
				$wi_owner_name = isset( $wi_owner['appname'] ) ? trim( (string) $wi_owner['appname'] ) : '';
				if ( '' !== $wi_owner_name ) {
					wi_registration_pages_reject(
						$webinar_id,
						$webinar_data,
						sprintf(
							/* translators: %s: webinar name */
							_x( 'This page is the webinar page of %s. It has to stay online, because the live room and the replay open on it. Switch a different registration page off instead.', 'admin_ui', 'webinar-ignition' ),
							$wi_owner_name
						)
					);
				}
				wi_registration_pages_reject(
					$webinar_id,
					$webinar_data,
					_x( 'This page is the webinar page of one of your webinars. It has to stay online, because the live room and the replay open on it. Switch a different registration page off instead.', 'admin_ui', 'webinar-ignition' )
				);
			}
			$webinar_data = wi_sync_registration_templates_selection( $webinar_id, $active_ids, $default_id, $webinar_data, $toggle );
		}
		update_option( 'webinarignition_campaign_' . $webinar_id, $webinar_data );
	}

	wi_campaign_touch_admin_saved_at( $webinar_id );
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	$payload      = wi_registration_pages_panel_payload( $webinar_id, $webinar_data );
	$share_url    = $payload['default'] > 0 ? get_permalink( $payload['default'] ) : '';
	// #A1386: the public spread URL must stay parameter-free, so the admin preview gets its own
	// address here — otherwise the JS below re-points the preview link and drops ?preview=true.
	$preview_url  = ( $payload['default'] > 0 && function_exists( 'wi_admin_safe_preview_url' ) )
		? wi_admin_safe_preview_url( $payload['default'], array( 'preview' => 'true' ) )
		: '';

	wp_send_json_success(
		array(
			'default'      => $payload['default'],
			'share_url'    => $share_url ? $share_url : '',
			'preview_url'  => $preview_url ? $preview_url : '',
			'active'       => $payload['active'],
			'pages'        => $payload['rows'],
			'attachable'   => $payload['attachable'],
			// Rendered here, not in the JS: the "Not a registration page" block is a sibling of
			// the row list, so a JS that only refreshes the list would leave this block — and its
			// Detach button — showing a page that was just detached.
			'not_reg_html' => wi_registration_pages_notreg_block_html( $payload['not_reg'] ),
			// Der Stale-Block ist ein Geschwister der Liste, also gilt hier dasselbe: der Server
			// rendert ihn, damit nach einem Detach kein Knopf für eine gelöste Seite stehen bleibt.
			'stale_html'   => wi_registration_pages_stale_block_html( isset( $payload['stale'] ) ? $payload['stale'] : array(), $webinar_id ),
			// Derselbe Grund für den Paused-Block (Fund 7): ohne ihn zeigt er nach dem Abschalten
			// einer Seite weiter den alten Stand, und dieselbe Seite steht zweimal da, einmal alt.
			'paused_html'  => wi_registration_pages_paused_block_html( isset( $payload['paused'] ) ? $payload['paused'] : array() ),
			// Seiten, deren Aktivieren der Server abgelehnt hat (dritter Durchgang): sie sind
			// nicht veröffentlicht und nicht in der Auswahl, der Host muss es erfahren.
			'blocked'      => $wi_blocked_activations,
			'op'           => $op,
		)
	);
}
add_action( 'wp_ajax_wi_registration_pages_usage_save', 'wi_registration_pages_usage_ajax_save' );

/**
 * AJAX: create the standard registration pages for a campaign — the host's explicit click.
 *
 * Repairs the "HC artifact" (wi_setup_checklist_registration_artifact): a GB main page that is an
 * empty container and a campaign with no registration page at all. This is a host action, not the
 * AI auto-path, so it opens the AI gate in wi_ai_provision_standard_registration_pages() with
 * $force_standard = true — otherwise a non-AI campaign (staging 113, 157) would get 0 pages and the
 * button would look broken (#113).
 */
function wi_registration_pages_provision_defaults_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_registration_pages_mode_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}
	if ( ! class_exists( 'WebinarignitionManager' ) || ! function_exists( 'wi_ai_provision_standard_registration_pages' ) ) {
		// The host HAS the capability — say what is actually missing, not "Permission denied".
		wp_send_json_error( array( 'message' => __( 'The page creator is not available on this site.', 'webinar-ignition' ) ), 400 );
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! is_object( $webinar_data ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}

	$created = (int) wi_ai_provision_standard_registration_pages( $webinar_id, true );
	if ( function_exists( 'wi_campaign_touch_admin_saved_at' ) ) {
		wi_campaign_touch_admin_saved_at( $webinar_id );
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	$payload      = wi_registration_pages_panel_payload( $webinar_id, $webinar_data );
	$share_url    = $payload['default'] > 0 ? get_permalink( $payload['default'] ) : '';
	$preview_url  = ( $payload['default'] > 0 && function_exists( 'wi_admin_safe_preview_url' ) )
		? wi_admin_safe_preview_url( $payload['default'], array( 'preview' => 'true' ) )
		: '';

	wp_send_json_success(
		array(
			'created'      => $created,
			'default'      => $payload['default'],
			'share_url'    => $share_url ? $share_url : '',
			'preview_url'  => $preview_url ? $preview_url : '',
			'active'       => $payload['active'],
			'pages'        => $payload['rows'],
			'attachable'   => $payload['attachable'],
			'not_reg_html' => wi_registration_pages_notreg_block_html( $payload['not_reg'] ),
			'stale_html'   => wi_registration_pages_stale_block_html( isset( $payload['stale'] ) ? $payload['stale'] : array(), $webinar_id ),
			'paused_html'  => wi_registration_pages_paused_block_html( isset( $payload['paused'] ) ? $payload['paused'] : array() ),
			'message'      => $created > 0
				? _x( 'Standard pages created. The registration page is live.', 'admin_ui', 'webinar-ignition' )
				: _x( 'No page was created. Please build your page with the wizard instead.', 'admin_ui', 'webinar-ignition' ),
		)
	);
}
add_action( 'wp_ajax_wi_registration_pages_provision_defaults', 'wi_registration_pages_provision_defaults_ajax' );

/**
 * AJAX: lazy search for registration-page candidates (typed in the Add-page box).
 * Returns any WP page matching by ID/title, classified attachable | mixed | needs_insert,
 * with an editor URL that pre-selects this webinar in the WI Shortcodes panel.
 */
function wi_registration_pages_search_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$webinar_id = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$nonce      = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
	$search     = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';

	if ( $webinar_id <= 0 || ! wp_verify_nonce( $nonce, 'wi_registration_pages_mode_' . $webinar_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid request.', 'webinar-ignition' ) ), 400 );
	}
	if ( ! class_exists( 'WebinarignitionManager' ) ) {
		wp_send_json_error( array( 'message' => __( 'Permission denied.', 'webinar-ignition' ) ), 403 );
	}

	$search = trim( $search );
	if ( strlen( $search ) < 2 ) {
		wp_send_json_success( array( 'results' => array() ) );
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	$exclude      = wi_registration_pages_search_exclude_ids( $webinar_id, $webinar_data );
	$results      = wi_registration_pages_search_candidates( $webinar_id, $search, $exclude );

	wp_send_json_success( array( 'results' => $results ) );
}
add_action( 'wp_ajax_wi_registration_pages_search', 'wi_registration_pages_search_ajax' );
