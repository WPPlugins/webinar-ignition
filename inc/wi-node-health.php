<?php
/**
 * Node.js realtime-relay health alerts (Node -> WP, one admin e-mail).
 *
 * The relay POSTs to /wp-json/wi/v1/node-alert with the SAME shared secret the
 * existing watch-heartbeat-batch route already uses (`X-WI-Secret`, verified
 * against WI_NODE_HEARTBEAT_SECRET — with an optional scoped override
 * WI_NODE_ALERT_SECRET). The alert leaves through the plugin's existing mail
 * path — wi_mail_send_keep_native_emoji() + wi_mail_default_headers(), the same
 * helpers the invitation mails use — so it rides whatever delivery plugin the
 * site already has (Amazon SES / Groundhogg / FluentSMTP / wp_mail). No SMTP or
 * SES credential is added here or on the Node server.
 *
 * Payload: { service, severity, message, detail?, ts? } — plain text, bounded,
 * no participant PII. One mail per accepted request; the Node side rate-limits
 * its events (max 1 per event type per window) so this route never storms.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_NODE_ALERT_MAX_SERVICE' ) ) {
	define( 'WI_NODE_ALERT_MAX_SERVICE', 64 );
}
if ( ! defined( 'WI_NODE_ALERT_MAX_MESSAGE' ) ) {
	define( 'WI_NODE_ALERT_MAX_MESSAGE', 300 );
}
if ( ! defined( 'WI_NODE_ALERT_MAX_DETAIL' ) ) {
	define( 'WI_NODE_ALERT_MAX_DETAIL', 2000 );
}

/**
 * Allowed severity values. Anything else collapses to `error`.
 *
 * @return string[]
 */
function wi_node_health_severities() {
	return (array) apply_filters( 'wi_node_health_severities', array( 'info', 'warning', 'error', 'critical' ) );
}

/**
 * Shared secret for the Node -> WP alert route.
 *
 * Reuses the existing Node -> WP secret (WI_NODE_HEARTBEAT_SECRET) unless a scoped
 * override is defined. Empty means the route denies every request (fail closed) —
 * never fall back to a public/browser key.
 *
 * @return string
 */
function wi_node_health_alert_secret() {
	$secret = '';
	if ( defined( 'WI_NODE_ALERT_SECRET' ) && '' !== (string) WI_NODE_ALERT_SECRET ) {
		$secret = (string) WI_NODE_ALERT_SECRET;
	} elseif ( defined( 'WI_NODE_HEARTBEAT_SECRET' ) && '' !== (string) WI_NODE_HEARTBEAT_SECRET ) {
		$secret = (string) WI_NODE_HEARTBEAT_SECRET;
	}
	return (string) apply_filters( 'wi_node_health_alert_secret', $secret );
}

/**
 * REST permission callback: `X-WI-Secret` must match the shared node secret.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return bool
 */
function wi_node_health_verify_secret( $request ) {
	$expected = wi_node_health_alert_secret();
	if ( '' === $expected ) {
		return false;
	}
	if ( ! ( $request instanceof WP_REST_Request ) ) {
		return false;
	}
	$header = $request->get_header( 'X-WI-Secret' );
	return is_string( $header ) && '' !== $header && hash_equals( $expected, $header );
}

/**
 * Alert recipient: the site admin, filterable. One address (or none).
 *
 * @return string
 */
function wi_node_health_alert_recipient() {
	$to = sanitize_email( (string) get_option( 'admin_email' ) );
	$to = apply_filters( 'wi_node_health_alert_recipient', $to );
	$to = is_string( $to ) ? sanitize_email( $to ) : '';
	return is_email( $to ) ? $to : '';
}

/**
 * Normalise + bound one scalar text field (tags stripped, hard length cap).
 *
 * @param mixed $value Raw value.
 * @param int   $max   Maximum length.
 * @return string
 */
function wi_node_health_clean_text( $value, $max ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	$value = sanitize_text_field( $value );
	if ( function_exists( 'mb_substr' ) ) {
		$value = mb_substr( $value, 0, (int) $max );
	} else {
		$value = substr( $value, 0, (int) $max );
	}
	return trim( $value );
}

/**
 * Headers for the plain alert mail: the plugin's normal identity, minus the HTML
 * content type so wp_mail sends text/plain. Reuses wi_mail_default_headers(), so
 * From/Reply-To follow the same delivery-plugin detection the invitations use.
 *
 * @return string[]
 */
function wi_node_health_plain_headers() {
	$headers = function_exists( 'wi_mail_default_headers' ) ? wi_mail_default_headers() : array();

	if ( empty( $headers ) ) {
		$from_email = '';
		$from_name  = '';
		if ( function_exists( 'wi_mail_resolve_effective_from' ) ) {
			$from = wi_mail_resolve_effective_from();
			if ( is_array( $from ) ) {
				$from_email = isset( $from['email'] ) ? (string) $from['email'] : '';
				$from_name  = isset( $from['name'] ) ? (string) $from['name'] : '';
			}
		}
		if ( '' === $from_email ) {
			$from_email = sanitize_email( (string) get_option( 'admin_email' ) );
		}
		if ( '' !== $from_email ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name . ' ' : '' ) . '<' . $from_email . '>';
		}
	}

	$plain = array();
	foreach ( $headers as $header ) {
		if ( is_string( $header ) && 0 === stripos( $header, 'Content-Type:' ) ) {
			continue; // wp_mail defaults to text/plain — keep the alert plain.
		}
		$plain[] = $header;
	}
	return $plain;
}

/**
 * Build and send the single plain alert mail through the existing WI mailer.
 *
 * @param array<string,mixed> $alert Sanitised alert fields.
 * @return bool Whether the send call reported success.
 */
function wi_node_health_send_alert( $alert ) {
	$to = wi_node_health_alert_recipient();
	if ( '' === $to ) {
		return false;
	}

	$service  = isset( $alert['service'] ) ? (string) $alert['service'] : '';
	$severity = isset( $alert['severity'] ) ? (string) $alert['severity'] : 'error';
	$message  = isset( $alert['message'] ) ? (string) $alert['message'] : '';
	$detail   = isset( $alert['detail'] ) ? (string) $alert['detail'] : '';
	$ts       = isset( $alert['ts'] ) ? (int) $alert['ts'] : time();
	$subject  = '[WebinarIgnition] Node-Fehler: ' . $service;
	$subject  = (string) apply_filters( 'wi_node_health_alert_subject', $subject, $alert );

	$lines = array(
		'Service:  ' . $service,
		'Severity: ' . strtoupper( $severity ),
		'Message:  ' . $message,
	);
	if ( '' !== $detail ) {
		$lines[] = 'Detail:   ' . $detail;
	}
	$lines[] = 'Time:     ' . gmdate( 'c', $ts );
	$lines[] = 'Site:     ' . home_url( '/' );

	$body    = (string) apply_filters( 'wi_node_health_alert_body', implode( "\n", $lines ), $alert );
	$headers = wi_node_health_plain_headers();

	if ( function_exists( 'wi_mail_send_keep_native_emoji' ) ) {
		return (bool) wi_mail_send_keep_native_emoji( $to, $subject, $body, $headers );
	}
	return (bool) wp_mail( $to, $subject, $body, $headers );
}

/**
 * REST callback: validate, sanitise, send ONE plain admin mail.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response
 */
function wi_node_health_alert_callback( $request ) {
	$service  = wi_node_health_clean_text( $request->get_param( 'service' ), WI_NODE_ALERT_MAX_SERVICE );
	$severity = strtolower( wi_node_health_clean_text( $request->get_param( 'severity' ), 16 ) );
	$message  = wi_node_health_clean_text( $request->get_param( 'message' ), WI_NODE_ALERT_MAX_MESSAGE );
	$detail   = wi_node_health_clean_text( $request->get_param( 'detail' ), WI_NODE_ALERT_MAX_DETAIL );
	$ts       = absint( $request->get_param( 'ts' ) );

	if ( '' === $service || '' === $message ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'service_and_message_required' ), 400 );
	}
	if ( ! in_array( $severity, wi_node_health_severities(), true ) ) {
		$severity = 'error';
	}
	if ( $ts > 20000000000 ) {
		$ts = (int) floor( $ts / 1000 ); // Accept epoch milliseconds too.
	}
	if ( $ts < 1 ) {
		$ts = time();
	}

	$alert = array(
		'service'  => $service,
		'severity' => $severity,
		'message'  => $message,
		'detail'   => $detail,
		'ts'       => $ts,
	);

	// Keep a bounded, PII-free copy for the Node-status panel (does not affect the mail path).
	wi_node_health_record_alert( $alert );

	if ( ! wi_node_health_send_alert( $alert ) ) {
		return new WP_REST_Response( array( 'ok' => false, 'error' => 'mail_failed' ), 500 );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/**
 * Register the Node -> WP alert route.
 */
function wi_node_health_register_route() {
	register_rest_route(
		'wi/v1',
		'/node-alert',
		array(
			'methods'             => 'POST',
			'permission_callback' => 'wi_node_health_verify_secret',
			'callback'            => 'wi_node_health_alert_callback',
			'args'                => array(
				'service' => array( 'required' => true ),
				'message' => array( 'required' => true ),
			),
		)
	);
}
add_action( 'rest_api_init', 'wi_node_health_register_route' );

/* =========================================================================
 * Recent alerts store — bounded (max 20), no PII, autoload off.
 *
 * The alert route only mailed before. The Node-status panel needs the last few
 * errors read back, so every accepted alert is also appended to one option.
 * Only scalar, already-sanitised fields are stored (service/severity/message/ts)
 * — the long `detail` field is intentionally dropped.
 * ====================================================================== */

if ( ! defined( 'WI_NODE_HEALTH_ALERTS_OPTION' ) ) {
	define( 'WI_NODE_HEALTH_ALERTS_OPTION', 'wi_node_health_recent_alerts' );
}
if ( ! defined( 'WI_NODE_HEALTH_ALERTS_MAX' ) ) {
	define( 'WI_NODE_HEALTH_ALERTS_MAX', 20 );
}

/**
 * Append one accepted alert to the bounded recent-alerts option (newest first).
 *
 * @param array<string,mixed> $alert Sanitised alert fields.
 * @return void
 */
function wi_node_health_record_alert( $alert ) {
	if ( ! is_array( $alert ) ) {
		return;
	}

	$entry = array(
		'service'  => wi_node_health_clean_text( isset( $alert['service'] ) ? $alert['service'] : '', WI_NODE_ALERT_MAX_SERVICE ),
		'severity' => strtolower( wi_node_health_clean_text( isset( $alert['severity'] ) ? $alert['severity'] : 'error', 16 ) ),
		'message'  => wi_node_health_clean_text( isset( $alert['message'] ) ? $alert['message'] : '', WI_NODE_ALERT_MAX_MESSAGE ),
		'ts'       => isset( $alert['ts'] ) ? (int) $alert['ts'] : time(),
	);
	if ( ! in_array( $entry['severity'], wi_node_health_severities(), true ) ) {
		$entry['severity'] = 'error';
	}
	if ( $entry['ts'] < 1 ) {
		$entry['ts'] = time();
	}

	$alerts = get_option( WI_NODE_HEALTH_ALERTS_OPTION, array() );
	if ( ! is_array( $alerts ) ) {
		$alerts = array();
	}
	array_unshift( $alerts, $entry );
	$alerts = array_slice( $alerts, 0, (int) WI_NODE_HEALTH_ALERTS_MAX );

	update_option( WI_NODE_HEALTH_ALERTS_OPTION, $alerts, false );
}

/**
 * Recent alerts, newest first.
 *
 * @param int $limit Maximum entries (capped at the stored bound).
 * @return array<int,array<string,mixed>>
 */
function wi_node_health_get_recent_alerts( $limit = 5 ) {
	$limit  = max( 1, min( (int) $limit, (int) WI_NODE_HEALTH_ALERTS_MAX ) );
	$alerts = get_option( WI_NODE_HEALTH_ALERTS_OPTION, array() );
	if ( ! is_array( $alerts ) ) {
		return array();
	}
	return array_slice( array_values( $alerts ), 0, $limit );
}

/* =========================================================================
 * Node-status panel: traffic-light probe of the three public services,
 * cached in a short transient so the WP dashboard never hammers them.
 * ====================================================================== */

/**
 * The three public Node services and the JSON key each /health response must carry.
 *
 * Live paths verified 2026-09-12: all three answer HTTP 200 JSON at /health.
 *   rt    -> {"success":true,...}
 *   relay -> {"ok":true,...}
 *   mcp   -> {"ok":true,...}
 *
 * @return array<string,array<string,string>>
 */
function wi_node_health_services() {
	$services = array(
		'realtime' => array(
			'label'      => __( 'Realtime (rt)', 'webinar-ignition' ),
			'url'        => 'https://rt.webinarignition.com/health',
			'expect_key' => 'success',
		),
		'relay'    => array(
			'label'      => __( 'AI Relay', 'webinar-ignition' ),
			'url'        => 'https://relay.webinarignition.com/health',
			'expect_key' => 'ok',
		),
		'mcp'      => array(
			'label'      => __( 'MCP Connector', 'webinar-ignition' ),
			'url'        => 'https://mcp.webinarignition.com/health',
			'expect_key' => 'ok',
		),
	);

	foreach ( $services as $id => $svc ) {
		$services[ $id ]['url'] = (string) apply_filters( 'wi_node_health_service_url_' . $id, $svc['url'] );
	}

	return (array) apply_filters( 'wi_node_health_services', $services );
}

/**
 * Map one HTTP response onto a traffic light. Pure — no WP_Error involved, so
 * this is the piece the throwaway test exercises directly.
 *
 * green: HTTP 200 and the expected JSON key is present/truthy
 * amber: HTTP 200 but the body is not the expected JSON (reachable, but bad)
 * red:   any non-200 code (or 0 = no HTTP response)
 *
 * @param int    $code       HTTP status code.
 * @param string $body       Raw response body.
 * @param string $expect_key JSON key the service must report.
 * @return array<string,mixed> { state, http_code, detail }
 */
function wi_node_health_classify_http( $code, $body, $expect_key = '' ) {
	$code = (int) $code;

	if ( 200 !== $code ) {
		return array(
			'state'     => 'red',
			'http_code' => $code,
			'detail'    => $code > 0
				? sprintf(
					/* translators: %d: HTTP status code. */
					__( 'HTTP %d', 'webinar-ignition' ),
					$code
				)
				: __( 'No HTTP response', 'webinar-ignition' ),
		);
	}

	$data = json_decode( (string) $body, true );
	if ( ! is_array( $data ) ) {
		return array(
			'state'     => 'amber',
			'http_code' => 200,
			'detail'    => __( 'Reachable, but the response is not JSON', 'webinar-ignition' ),
		);
	}

	if ( '' !== (string) $expect_key && empty( $data[ $expect_key ] ) ) {
		return array(
			'state'     => 'amber',
			'http_code' => 200,
			'detail'    => sprintf(
				/* translators: %s: expected JSON key. */
				__( 'Reachable, but "%s" is missing', 'webinar-ignition' ),
				$expect_key
			),
		);
	}

	return array(
		'state'     => 'green',
		'http_code' => 200,
		'detail'    => __( 'OK', 'webinar-ignition' ),
	);
}

/**
 * Probe one service (server-side, short timeout) and classify the reply.
 *
 * @param string $service_id Service key from wi_node_health_services().
 * @return array<string,mixed>|null
 */
function wi_node_health_probe_service( $service_id ) {
	$services = wi_node_health_services();
	if ( empty( $services[ $service_id ] ) ) {
		return null;
	}
	$svc = $services[ $service_id ];

	$response = wp_remote_get(
		$svc['url'],
		array(
			'timeout'     => (int) apply_filters( 'wi_node_health_probe_timeout', 4 ),
			'redirection' => 1,
			'headers'     => array( 'Accept' => 'application/json' ),
		)
	);

	$base = array(
		'id'    => $service_id,
		'label' => $svc['label'],
		'url'   => $svc['url'],
	);

	if ( is_wp_error( $response ) ) {
		return array_merge(
			$base,
			array(
				'state'     => 'red',
				'http_code' => 0,
				'detail'    => $response->get_error_message(),
			)
		);
	}

	$code  = (int) wp_remote_retrieve_response_code( $response );
	$body  = (string) wp_remote_retrieve_body( $response );
	$state = wi_node_health_classify_http( $code, $body, $svc['expect_key'] );

	return array_merge( $base, $state );
}

/**
 * Cached status of all three services (transient, default 30 s).
 *
 * @param bool $force Bypass the transient cache.
 * @return array<string,mixed>
 */
function wi_node_health_get_status( $force = false ) {
	$key = 'wi_node_health_panel_status_v1';
	$ttl = (int) apply_filters( 'wi_node_health_panel_cache_ttl', 30 );

	if ( ! $force ) {
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['services'] ) ) {
			$cached['cached'] = true;
			return $cached;
		}
	}

	$services = array();
	foreach ( wi_node_health_services() as $id => $svc ) {
		$probe = wi_node_health_probe_service( $id );
		if ( is_array( $probe ) ) {
			$services[ $id ] = $probe;
		}
	}

	$status = array(
		'checked_at' => time(),
		'cached'     => false,
		'ttl'        => $ttl,
		'services'   => $services,
	);

	set_transient( $key, $status, max( 5, $ttl ) );
	return $status;
}

/**
 * Render the "WebinarIgnition Node-Status" dashboard widget.
 *
 * Placed beside the WI Funnel widget (which shows the opt-in stats). Admins only.
 *
 * @return void
 */
function wi_node_health_render_dashboard_widget() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$status  = wi_node_health_get_status();
	$alerts  = wi_node_health_get_recent_alerts( 5 );
	$checked = isset( $status['checked_at'] ) ? (int) $status['checked_at'] : 0;
	$datefmt = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

	$state_color = array(
		'green' => '#2e7d32',
		'amber' => '#dba617',
		'red'   => '#d63638',
	);
	$state_label = array(
		'green' => __( 'Online', 'webinar-ignition' ),
		'amber' => __( 'Degraded', 'webinar-ignition' ),
		'red'   => /* translators: Node health status — the node is offline / not reachable. Not a direction. */ __( 'Down', 'webinar-ignition' ),
	);
	?>
	<div class="wi-node-health">
		<style>
			.wi-node-health__table{width:100%;border-collapse:collapse;margin:0 0 8px;}
			.wi-node-health__table th{text-align:left;font-weight:600;padding:4px 6px;border-bottom:1px solid #dcdcde;}
			.wi-node-health__table td{padding:5px 6px;border-bottom:1px solid #f0f0f1;vertical-align:top;}
			.wi-node-health__dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;vertical-align:middle;}
			.wi-node-health__state{font-weight:600;}
			.wi-node-health__code{color:#646970;font-variant-numeric:tabular-nums;}
			.wi-node-health__detail{color:#646970;font-size:12px;word-break:break-word;}
			.wi-node-health__meta{color:#646970;font-size:12px;margin:2px 0 10px;}
			.wi-node-health__h{font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:#646970;margin:10px 0 4px;}
			.wi-node-health__alerts{margin:0;padding:0;list-style:none;}
			.wi-node-health__alerts li{padding:5px 0;border-bottom:1px solid #f0f0f1;font-size:12px;}
			.wi-node-health__sev{display:inline-block;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;margin-right:6px;color:#fff;vertical-align:middle;}
			.wi-node-health__sev--critical,.wi-node-health__sev--error{background:#d63638;}
			.wi-node-health__sev--warning{background:#dba617;}
			.wi-node-health__sev--info{background:#2271b1;}
			.wi-node-health__time{color:#646970;}
		</style>

		<table class="wi-node-health__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Service', 'webinar-ignition' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'webinar-ignition' ); ?></th>
					<th scope="col"><?php esc_html_e( 'HTTP', 'webinar-ignition' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php
			$wi_services = isset( $status['services'] ) && is_array( $status['services'] ) ? $status['services'] : array();
			if ( empty( $wi_services ) ) :
				?>
				<tr><td colspan="3"><?php esc_html_e( 'No services configured.', 'webinar-ignition' ); ?></td></tr>
				<?php
			else :
				foreach ( $wi_services as $svc ) :
					$state = isset( $svc['state'] ) && isset( $state_color[ $svc['state'] ] ) ? $svc['state'] : 'red';
					$color = $state_color[ $state ];
					?>
					<tr>
						<td>
							<span class="wi-node-health__dot" style="background:<?php echo esc_attr( $color ); ?>;"></span>
							<a href="<?php echo esc_url( isset( $svc['url'] ) ? $svc['url'] : '' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( isset( $svc['label'] ) ? $svc['label'] : $svc['id'] ); ?></a>
						</td>
						<td>
							<span class="wi-node-health__state" style="color:<?php echo esc_attr( $color ); ?>;"><?php echo esc_html( $state_label[ $state ] ); ?></span>
							<?php if ( ! empty( $svc['detail'] ) ) : ?>
								<div class="wi-node-health__detail"><?php echo esc_html( $svc['detail'] ); ?></div>
							<?php endif; ?>
						</td>
						<td class="wi-node-health__code"><?php echo esc_html( isset( $svc['http_code'] ) ? (string) $svc['http_code'] : '0' ); ?></td>
					</tr>
					<?php
				endforeach;
			endif;
			?>
			</tbody>
		</table>

		<p class="wi-node-health__meta">
			<?php
			printf(
				/* translators: %s: date/time of the last check. */
				esc_html__( 'Last checked: %s', 'webinar-ignition' ),
				esc_html( $checked > 0 ? wp_date( $datefmt, $checked ) : __( 'never', 'webinar-ignition' ) )
			);
			echo ! empty( $status['cached'] ) ? ' (' . esc_html__( 'cached', 'webinar-ignition' ) . ')' : '';
			?>
		</p>

		<p class="wi-node-health__h"><?php esc_html_e( 'Last errors', 'webinar-ignition' ); ?></p>
		<?php if ( empty( $alerts ) ) : ?>
			<p class="wi-node-health__detail"><?php esc_html_e( 'No errors reported by the Node services yet.', 'webinar-ignition' ); ?></p>
		<?php else : ?>
			<ul class="wi-node-health__alerts">
				<?php foreach ( $alerts as $alert ) : ?>
					<?php
					$sev = isset( $alert['severity'] ) ? sanitize_html_class( (string) $alert['severity'] ) : 'error';
					if ( ! in_array( $sev, array( 'info', 'warning', 'error', 'critical' ), true ) ) {
						$sev = 'error';
					}
					$ts    = isset( $alert['ts'] ) ? (int) $alert['ts'] : 0;
					$stamp = $ts > 0 ? wp_date( $datefmt, $ts ) : '';
					?>
					<li>
						<span class="wi-node-health__sev wi-node-health__sev--<?php echo esc_attr( $sev ); ?>"><?php echo esc_html( strtoupper( $sev ) ); ?></span>
						<strong><?php echo esc_html( isset( $alert['service'] ) ? (string) $alert['service'] : '' ); ?></strong>
						<?php if ( '' !== $stamp ) : ?>
							<span class="wi-node-health__time">· <?php echo esc_html( $stamp ); ?></span>
						<?php endif; ?>
						<div><?php echo esc_html( isset( $alert['message'] ) ? (string) $alert['message'] : '' ); ?></div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Register the Node-status widget on the WP dashboard, beside the WI Funnel
 * widget (which carries the opt-in stats). Admins only.
 *
 * @return void
 */
function wi_node_health_register_dashboard_widget() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	wp_add_dashboard_widget(
		'wi_node_health_status',
		__( 'WebinarIgnition Node-Status', 'webinar-ignition' ),
		'wi_node_health_render_dashboard_widget',
		null,
		null,
		'side',
		'default'
	);
}
add_action( 'wp_dashboard_setup', 'wi_node_health_register_dashboard_widget' );
