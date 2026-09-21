<?php
/**
 * P116 #A1212 "Hot but missed offer": leads who watched enough but never saw the offer CTA.
 *
 * Segment = (half_viewed OR online_secs/watch_time >= threshold) AND no cta_impression
 * for the target CTA index. Not "clicked without buying". Admin/self-test leads (#A1203)
 * are soft-excluded. The Tab1 card shows the count and a one-click follow-up send that
 * reuses the existing WI mail notification pattern (no new CRM, no new SMTP).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether the Hot-but-blind Tab1 card is enabled (default on for P2 UI).
 *
 * @return bool
 */
function wi_hot_blind_enabled() {
	return '0' !== (string) get_option( 'wi_hot_blind_enabled', '1' );
}

/**
 * Target CTA index token treated as "the offer" (default 2 = second additional overlay CTA).
 *
 * @return string
 */
function wi_hot_blind_cta_index() {
	$idx = substr( sanitize_key( (string) get_option( 'wi_hot_blind_cta_index', '2' ) ), 0, 16 );
	return '' === $idx ? '2' : $idx;
}

/**
 * Live notification slot used for the follow-up (default 3 = first replay slot).
 *
 * @return int
 */
function wi_hot_blind_mail_slot() {
	$slot = absint( get_option( 'wi_hot_blind_mail_slot', 3 ) );
	return ( $slot >= 1 && $slot <= 5 ) ? $slot : 3;
}

/**
 * Watched-enough threshold in seconds (mirrors the room watch threshold).
 *
 * @param int $webinar_id Campaign ID.
 * @return int
 */
function wi_hot_blind_threshold_secs( $webinar_id ) {
	$mins  = 5;
	$wdata = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	if ( $wdata && ! empty( $wdata->wi_funnel_watch_mins ) ) {
		$mins = max( 1, absint( $wdata->wi_funnel_watch_mins ) );
	}
	return $mins * 60;
}

/**
 * Build the shared FROM/WHERE for the segment (real flags + online_secs; never the chart stub).
 *
 * @param int $webinar_id Campaign ID.
 * @return array{sql:string,args:array<int,mixed>}|null
 */
function wi_hot_blind_query_parts( $webinar_id ) {
	global $wpdb;

	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return null;
	}
	$wdata   = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	$is_auto = ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) );
	$meta    = $is_auto ? $wpdb->prefix . 'webinarignition_lead_evergreenmeta' : $wpdb->prefix . 'webinarignition_leadmeta';
	$leads   = $is_auto ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads';

	$threshold = wi_hot_blind_threshold_secs( $webinar_id );
	$imp_key   = 'wi_funnel_cta_imp_' . wi_hot_blind_cta_index();

	// Honest online seconds from the Node watch table when present (preferred source).
	$watch_or   = '';
	$watch_args = array();
	$watch_tbl  = $wpdb->prefix . 'wi_watch_time';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $watch_tbl ) ) ) {
		$watch_or   = " OR EXISTS ( SELECT 1 FROM `{$watch_tbl}` w WHERE w.webinar_id = %d AND w.lead_id = l.ID AND w.seconds_watched >= %d )";
		$watch_args = array( $webinar_id, $threshold );
	}

	$sql =
		"FROM `{$leads}` l
		 WHERE l.app_id = %d
		   AND l.email <> ''
		   AND (
		       EXISTS ( SELECT 1 FROM `{$meta}` m WHERE m.lead_id = l.ID AND (
		           ( m.meta_key = 'wi_funnel_half_viewed' AND m.meta_value <> '' AND m.meta_value <> '0' )
		           OR ( m.meta_key = 'wi_funnel_online_secs' AND CAST( m.meta_value AS UNSIGNED ) >= %d )
		       ) )
		       {$watch_or}
		   )
		   AND NOT EXISTS ( SELECT 1 FROM `{$meta}` mi WHERE mi.lead_id = l.ID AND mi.meta_key = %s AND mi.meta_value <> '' AND mi.meta_value <> '0' )
		   AND NOT EXISTS ( SELECT 1 FROM `{$meta}` ma WHERE ma.lead_id = l.ID AND ma.meta_key = 'wi_funnel_is_admin_test' AND ma.meta_value <> '' AND ma.meta_value <> '0' )";

	$args = array_merge( array( $webinar_id, $threshold ), $watch_args, array( $imp_key ) );

	return array(
		'sql'  => $sql,
		'args' => $args,
	);
}

/**
 * Count of "watched but missed the offer" leads for a campaign.
 *
 * @param int $webinar_id Campaign ID.
 * @return int
 */
function wi_hot_blind_count( $webinar_id ) {
	global $wpdb;
	$parts = wi_hot_blind_query_parts( $webinar_id );
	if ( null === $parts ) {
		return 0;
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $parts['sql'], ...$parts['args'] ) );
}

/**
 * Fetch segment leads (id + email) up to a cap.
 *
 * @param int $webinar_id Campaign ID.
 * @param int $limit      Max rows.
 * @return array<int,array{id:int,email:string}>
 */
function wi_hot_blind_leads( $webinar_id, $limit = 300 ) {
	global $wpdb;
	$parts = wi_hot_blind_query_parts( $webinar_id );
	if ( null === $parts ) {
		return array();
	}
	$limit = max( 1, min( 1000, absint( $limit ) ) );
	$args  = array_merge( $parts['args'], array( $limit ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT l.ID AS id, l.email AS email ' . $parts['sql'] . ' ORDER BY l.ID DESC LIMIT %d', ...$args ), ARRAY_A );
	$out  = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'    => (int) $r['id'],
				'email' => (string) $r['email'],
			);
		}
	}
	return $out;
}

/**
 * Render the Tab1 "Hot but blind" insight card beside the funnel.
 *
 * @param int $webinar_id Campaign ID.
 * @return void
 */
function wi_hot_blind_render_card( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 || ! wi_hot_blind_enabled() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$wdata   = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null;
	$is_auto = ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) );
	$count   = wi_hot_blind_count( $webinar_id );
	$nonce   = wp_create_nonce( 'webinarignition_ajax_nonce' );
	$ajax    = admin_url( 'admin-ajax.php' );
	$tip_id  = 'wi-hot-blind-tip-' . $webinar_id;
	$tip     = __( 'These people stayed long enough in the room but never saw your offer CTA (it did not appear on screen for them). Not the same as "saw it and did not click" or "did not buy".', 'webinar-ignition' );
	?>
	<div class="wi-hot-blind" data-webinar-id="<?php echo esc_attr( (string) $webinar_id ); ?>">
		<style>
			.wi-hot-blind{border:1px solid #e4e7ec;border-radius:8px;padding:14px 16px;margin:10px 0;background:#fff;max-width:420px}
			.wi-hot-blind__title{margin:0 0 2px;font-size:14px;font-weight:600;color:#101828;display:flex;align-items:center;gap:4px;position:relative}
			.wi-hot-blind__info{display:inline-flex;align-items:center;justify-content:center;margin:0;padding:0;border:0;background:transparent;color:#98a2b3;cursor:help;line-height:1;border-radius:50%}
			.wi-hot-blind__info .dashicons{width:16px;height:16px;font-size:16px}
			.wi-hot-blind__info:hover,.wi-hot-blind__info:focus-visible{color:#475467;outline:none}
			.wi-hot-blind__info:focus-visible{box-shadow:0 0 0 2px #fff,0 0 0 4px #98a2b3}
			.wi-hot-blind__tip{display:none;position:absolute;left:0;top:calc(100% + 6px);z-index:20;width:min(320px,100%);padding:8px 10px;border-radius:6px;background:#101828;color:#fff;font-size:12px;font-weight:400;line-height:1.45;box-shadow:0 4px 12px rgba(16,24,40,.18)}
			.wi-hot-blind__info:hover+.wi-hot-blind__tip,.wi-hot-blind__info:focus+.wi-hot-blind__tip,.wi-hot-blind__info:focus-visible+.wi-hot-blind__tip{display:block}
			.wi-hot-blind__sub{margin:0 0 10px;font-size:12px;color:#667085}
			.wi-hot-blind__count{font-size:28px;font-weight:700;color:#b54708;line-height:1.1}
			.wi-hot-blind__count-label{font-size:12px;color:#667085;margin-left:6px}
			.wi-hot-blind__btn{margin-top:10px}
			.wi-hot-blind__status{display:block;margin-top:8px;font-size:12px;color:#475467;min-height:16px}
		</style>
		<p class="wi-hot-blind__title">
			<span><?php esc_html_e( 'Hot but missed offer', 'webinar-ignition' ); ?></span>
			<button type="button" class="wi-hot-blind__info" aria-describedby="<?php echo esc_attr( $tip_id ); ?>" aria-label="<?php echo esc_attr__( 'What this means', 'webinar-ignition' ); ?>">
				<span class="dashicons dashicons-info" aria-hidden="true"></span>
			</button>
			<span id="<?php echo esc_attr( $tip_id ); ?>" class="wi-hot-blind__tip" role="tooltip"><?php echo esc_html( $tip ); ?></span>
		</p>
		<p class="wi-hot-blind__sub"><?php esc_html_e( 'Watched, never saw the offer CTA.', 'webinar-ignition' ); ?></p>
		<div>
			<span class="wi-hot-blind__count"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
			<span class="wi-hot-blind__count-label"><?php esc_html_e( 'leads', 'webinar-ignition' ); ?></span>
		</div>
		<?php if ( $is_auto ) : ?>
			<p class="wi-hot-blind__status"><?php esc_html_e( 'Follow-up send is available for live campaigns.', 'webinar-ignition' ); ?></p>
		<?php else : ?>
			<button type="button" class="button button-primary wi-hot-blind__btn"<?php echo $count < 1 ? ' disabled' : ''; ?>><?php esc_html_e( 'Send replay/offer follow-up', 'webinar-ignition' ); ?></button>
			<span class="wi-hot-blind__status" aria-live="polite"></span>
		<?php endif; ?>
		<script>
		(function(){
			var root = document.currentScript && document.currentScript.parentNode;
			if (!root || root.getAttribute('data-wi-hb-bound')) return;
			root.setAttribute('data-wi-hb-bound', '1');
			var btn = root.querySelector('.wi-hot-blind__btn');
			var status = root.querySelector('.wi-hot-blind__status');
			if (!btn) return;
			var ajaxUrl = <?php echo wp_json_encode( $ajax ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var confirmMsg = <?php echo wp_json_encode( __( 'Send a replay/offer follow-up to these leads now?', 'webinar-ignition' ) ); ?>;
			btn.addEventListener('click', function(ev){
				ev.preventDefault();
				if (!window.confirm(confirmMsg)) return;
				btn.disabled = true;
				if (status) status.textContent = <?php echo wp_json_encode( __( 'Sending…', 'webinar-ignition' ) ); ?>;
				var body = new FormData();
				body.append('action', 'wi_hot_blind_send_followup');
				body.append('security', nonce);
				body.append('campaign_id', root.getAttribute('data-webinar-id') || '');
				fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
					.then(function(r){ return r.json(); })
					.then(function(json){
						btn.disabled = false;
						if (!json || !json.success) {
							if (status) status.textContent = (json && json.data && json.data.message) ? json.data.message : <?php echo wp_json_encode( __( 'Could not send follow-up.', 'webinar-ignition' ) ); ?>;
							return;
						}
						if (status) status.textContent = json.data && json.data.message ? json.data.message : <?php echo wp_json_encode( __( 'Follow-up sent.', 'webinar-ignition' ) ); ?>;
					})
					.catch(function(){
						btn.disabled = false;
						if (status) status.textContent = <?php echo wp_json_encode( __( 'Could not send follow-up.', 'webinar-ignition' ) ); ?>;
					});
			});
		})();
		</script>
	</div>
	<?php
}

/**
 * AJAX: send the replay/offer follow-up to the Hot-but-blind segment (live campaigns).
 *
 * @return void
 */
function wi_hot_blind_send_followup_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Forbidden.', 'webinar-ignition' ) ), 403 );
	}
	if ( ! isset( $_POST['security'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid security token.', 'webinar-ignition' ) ), 403 );
	}
	$webinar_id = isset( $_POST['campaign_id'] ) ? absint( $_POST['campaign_id'] ) : 0;

	$result = wi_hot_blind_send_followup( $webinar_id );

	if ( ! empty( $result['__error'] ) ) {
		wp_send_json_error( array( 'message' => $result['__error'] ), $result['__status'] );
	}

	unset( $result['__error'], $result['__status'] );
	wp_send_json_success( $result );
}

/**
 * Send the replay/offer follow-up email to the Hot-but-blind segment (live campaigns, up to 200
 * leads, guarded against re-sending the same lead within 12h).
 *
 * Shared by the wp-admin "Send follow-up" button (wi_hot_blind_send_followup_ajax) and the capability
 * kernel tool wi_send_followup_hot_blind. The logic is byte-for-byte the old inline block. On a
 * validation failure it carries the synthetic keys __error / __status for the AJAX wrapper.
 *
 * @param int $webinar_id Campaign id.
 * @return array<string,mixed>
 */
function wi_hot_blind_send_followup( $webinar_id ) {
	$webinar_id = absint( $webinar_id );
	if ( $webinar_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return array( '__error' => __( 'Missing campaign.', 'webinar-ignition' ), '__status' => 400 );
	}
	$wdata = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( $wdata && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $wdata ) ) {
		return array( '__error' => __( 'Follow-up send is available for live campaigns.', 'webinar-ignition' ), '__status' => 400 );
	}
	if ( ! function_exists( 'webinarignition_send_email' ) && file_exists( __DIR__ . '/schedule_email_live_fn.php' ) ) {
		require_once __DIR__ . '/schedule_email_live_fn.php';
	}
	if ( ! function_exists( 'webinarignition_send_email' ) ) {
		return array( '__error' => __( 'Mail sender unavailable.', 'webinar-ignition' ), '__status' => 500 );
	}

	$slot = wi_hot_blind_mail_slot();
	// The reused sender silently no-ops when the notification slot is off, so verify it is on first.
	$slot_state = ( $wdata && isset( $wdata->{'email_notiff_' . $slot} ) ) ? (string) $wdata->{'email_notiff_' . $slot} : 'off';
	if ( 'off' === $slot_state ) {
		return array(
			/* translators: %d: notification slot number */
			'__error' => sprintf( __( 'Enable notification email %d (replay) to send this follow-up.', 'webinar-ignition' ), $slot ),
			'__status' => 400,
		);
	}

	$leads = wi_hot_blind_leads( $webinar_id, 200 );
	$sent  = 0;
	foreach ( $leads as $lead ) {
		$lead_id = (int) $lead['id'];
		if ( $lead_id < 1 ) {
			continue;
		}
		// Do not re-send to the same lead within 12h (double-click / re-open safe).
		// #A1451: durable mark, not a transient — with a persistent object cache a transient with
		// an expiry lives only in that cache, so any flush inside the 12h window let this same
		// follow-up go out to every lead a second time. This guard is the only thing between a
		// second click and a duplicate mail.
		$guard = 'wi_hb_sent_' . $webinar_id . '_' . $lead_id;
		if ( wi_durable_mark_get( $guard ) ) {
			continue;
		}
		wi_durable_mark_set( $guard, 1, 12 * HOUR_IN_SECONDS );
		webinarignition_send_email( $webinar_id, $slot, $wdata, 0, false, $lead_id );
		++$sent;
	}

	$message = sprintf(
		/* translators: %d: number of leads the follow-up was sent to */
		_n( 'Follow-up sent to %d lead.', 'Follow-up sent to %d leads.', $sent, 'webinar-ignition' ),
		$sent
	);
	return array(
		'sent'    => $sent,
		'message' => $message,
	);
}
add_action( 'wp_ajax_wi_hot_blind_send_followup', 'wi_hot_blind_send_followup_ajax' );
