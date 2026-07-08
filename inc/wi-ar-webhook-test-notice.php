<?php
/**
 * WI — Admin notice when AR-URL and any webhook URL point to the same endpoint.
 *
 * Signals a test/development setup. In production, AR-URL should be a direct
 * autoresponder service (Mailchimp, AWeber, ActiveCampaign…) and webhook URLs
 * should be CRM/automation receivers (Zapier, Make, FluentCRM, webhook.site…).
 *
 * @package WebinarIgnition
 * @since   4.12.131
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_ar_webhook_normalize_endpoint' ) ) {
	function wi_ar_webhook_normalize_endpoint( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( (string) $parts['host'] );
		$path = isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
		return $host . $path;
	}
}

if ( ! function_exists( 'wi_ar_webhook_get_matching_webhook_urls' ) ) {
	function wi_ar_webhook_get_matching_webhook_urls( $ar_url ) {
		$ar_norm = wi_ar_webhook_normalize_endpoint( $ar_url );
		if ( '' === $ar_norm ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_webhooks';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_col( "SELECT url FROM `{$table}` WHERE is_active = 1" );
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return array();
		}
		$matches = array();
		foreach ( $rows as $row_url ) {
			if ( wi_ar_webhook_normalize_endpoint( $row_url ) === $ar_norm ) {
				$matches[] = (string) $row_url;
			}
		}
		return $matches;
	}
}

if ( ! function_exists( 'wi_ar_webhook_test_notice_html' ) ) {
	function wi_ar_webhook_test_notice_html( $webinar_data ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->ar_url ) ) {
			return;
		}
		$matches = wi_ar_webhook_get_matching_webhook_urls( (string) $webinar_data->ar_url );
		if ( empty( $matches ) ) {
			return;
		}
		$ar_url_display = esc_html( (string) $webinar_data->ar_url );
		$first_match    = esc_html( (string) $matches[0] );
		?>
		<div class="notice notice-warning wi-ar-webhook-test-notice" style="margin: 12px 0; padding: 10px 14px; border-left: 4px solid #ffba00;">
			<p style="margin: 0 0 6px 0;">
				<strong><?php esc_html_e( 'Test setup detected — AR-URL and webhook URL point to the same endpoint.', 'webinar-ignition' ); ?></strong>
			</p>
			<p style="margin: 0 0 6px 0;">
				<?php esc_html_e( 'In production, AR-URL should be a direct autoresponder service (Mailchimp, AWeber, ActiveCampaign), and webhook URLs should be CRM or automation receivers (Zapier, Make, FluentCRM, webhook.site). When both go to the same place, the lead is delivered twice and you cannot distinguish the transfer path.', 'webinar-ignition' ); ?>
			</p>
			<p style="margin: 0; font-size: 12px; color: #666;">
				<?php
				echo wp_kses_post( sprintf(
					/* translators: 1: AR-URL, 2: matched webhook URL */
					__( 'AR-URL: %1$s — matches webhook URL: %2$s', 'webinar-ignition' ),
					'<code>' . esc_html( $ar_url_display ) . '</code>',
					'<code>' . esc_html( $first_match ) . '</code>'
				) );
				?>
			</p>
		</div>
		<?php
	}
}

if ( ! function_exists( 'wi_lead_transfer_is_webhooks_only_optimal' ) ) {
	/**
	 * Whether lead transfer uses webhooks only (empty AR-URL + at least one active webhook).
	 *
	 * @param object|null $webinar_data Webinar data.
	 * @return bool
	 */
	function wi_lead_transfer_is_webhooks_only_optimal( $webinar_data ) {
		if ( ! is_object( $webinar_data ) || ! empty( $webinar_data->ar_url ) ) {
			return false;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'webinarignition_webhooks';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$active = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE is_active = 1" );
		return $active > 0;
	}
}

if ( ! function_exists( 'wi_ar_empty_webhook_only_notice_html' ) ) {
	/**
	 * Deprecated — copy moved to Tab1 setup checklist (lead_transfer step).
	 */
	function wi_ar_empty_webhook_only_notice_html( $webinar_data ) {
		unset( $webinar_data );
	}
}

if ( ! function_exists( 'wi_ar_hookshot_normalize_endpoint' ) ) {
	function wi_ar_hookshot_normalize_endpoint( $url ) {
		return wi_ar_webhook_normalize_endpoint( $url );
	}
}
if ( ! function_exists( 'wi_ar_hookshot_get_matching_webhook_urls' ) ) {
	function wi_ar_hookshot_get_matching_webhook_urls( $ar_url ) {
		return wi_ar_webhook_get_matching_webhook_urls( $ar_url );
	}
}
if ( ! function_exists( 'wi_ar_hookshot_test_notice_html' ) ) {
	function wi_ar_hookshot_test_notice_html( $webinar_data ) {
		wi_ar_webhook_test_notice_html( $webinar_data );
	}
}
