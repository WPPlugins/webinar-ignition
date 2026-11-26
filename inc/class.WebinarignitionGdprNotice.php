<?php
/**
 * Contextual GDPR / privacy hints for hosts (admin only). No participant hard-blocks.
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin notices: webhook + custom JS reminders; dismiss per webinar.
 */
class WebinarignitionGdprNotice {

	const OPT_FLAG_WEBHOOK_GLOBAL = 'wi_gdpr_notice_webhook_global';

	/**
	 * @param int    $webinar_id Campaign id.
	 * @param string $type       reg_js|ty_js|webinar_js|replay_js.
	 */
	public static function flag_js( $webinar_id, $type ) {
		$webinar_id = absint( $webinar_id );
		$type       = sanitize_key( $type );
		if ( $webinar_id < 1 || '' === $type ) {
			return;
		}
		update_option( 'wi_gdpr_flag_' . $type . '_' . $webinar_id, 1, false );
	}

	public static function flag_webhook_global() {
		update_option( self::OPT_FLAG_WEBHOOK_GLOBAL, 1, false );
	}

	/**
	 * @param int    $webinar_id Campaign id.
	 * @param string $type       webhook|reg_js|ty_js|webinar_js|replay_js.
	 */
	public static function is_dismissed( $webinar_id, $type ) {
		$webinar_id = absint( $webinar_id );
		$type       = sanitize_key( $type );
		if ( $webinar_id < 1 || '' === $type ) {
			return true;
		}
		return (bool) get_option( 'wi_gdpr_dismiss_' . $type . '_' . $webinar_id, false );
	}

	/**
	 * @param int    $webinar_id Campaign id.
	 * @param string $type       webhook|reg_js|ty_js|webinar_js|replay_js.
	 */
	public static function dismiss( $webinar_id, $type ) {
		$webinar_id = absint( $webinar_id );
		$type       = sanitize_key( $type );
		if ( $webinar_id < 1 || '' === $type ) {
			return;
		}
		update_option( 'wi_gdpr_dismiss_' . $type . '_' . $webinar_id, 1, false );
	}

	/**
	 * @param int $webinar_id Campaign id.
	 */
	public static function has_privacy_field( $webinar_id ) {
		$w = WebinarignitionManager::webinarignition_get_webinar_data( absint( $webinar_id ) );
		if ( ! $w || ! is_object( $w ) ) {
			return false;
		}
		$wi_gv = isset( $w->gdpr_field_visibility ) ? sanitize_key( (string) $w->gdpr_field_visibility ) : 'eu_only';
		if ( ! in_array( $wi_gv, array( 'always', 'eu_only', 'never' ), true ) ) {
			$wi_gv = 'eu_only';
		}
		if ( 'never' !== $wi_gv ) {
			return true;
		}
		if ( ! isset( $w->ar_fields_order ) ) {
			return false;
		}
		$order = $w->ar_fields_order;
		if ( is_string( $order ) ) {
			$maybe = maybe_unserialize( $order );
			$order = is_array( $maybe ) ? $maybe : array();
		}
		return is_array( $order ) && in_array( 'ar_privacy_policy', $order, true );
	}

	/**
	 * After campaign save: flag per-webinar custom JS slots when non-empty.
	 *
	 * @param object $webinar_data     Passed by core hook (may be stale).
	 * @param object $old_webinar_data Previous snapshot.
	 */
	public static function on_webinar_saved_custom_js( $webinar_data, $old_webinar_data ) {
		unset( $old_webinar_data );
		$wid = 0;
		if ( is_object( $webinar_data ) && ! empty( $webinar_data->id ) ) {
			$wid = absint( $webinar_data->id );
		}
		if ( $wid < 1 ) {
			return;
		}
		$fresh = WebinarignitionManager::webinarignition_get_webinar_data( $wid );
		if ( ! $fresh || ! is_object( $fresh ) ) {
			return;
		}
		$slots = array(
			'custom_lp_js'      => 'reg_js',
			'custom_ty_js'      => 'ty_js',
			'custom_webinar_js' => 'webinar_js',
			'custom_replay_js'  => 'replay_js',
		);
		foreach ( $slots as $prop => $flag_type ) {
			if ( ! empty( $fresh->{$prop} ) && is_string( $fresh->{$prop} ) && '' !== trim( $fresh->{$prop} ) ) {
				self::flag_js( $wid, $flag_type );
			}
		}
	}

	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render_notices' ), 20 );
		add_action( 'admin_post_webinarignition_gdpr_notice_dismiss', array( __CLASS__, 'handle_dismiss' ) );
		add_action( 'webinar_saved', array( __CLASS__, 'on_webinar_saved_custom_js' ), 25, 2 );
	}

	public static function handle_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'webinar-ignition' ), '', array( 'response' => 403 ) );
		}
		$wid  = isset( $_GET['wi_id'] ) ? absint( $_GET['wi_id'] ) : 0;
		$type = isset( $_GET['wi_type'] ) ? sanitize_key( wp_unslash( $_GET['wi_type'] ) ) : '';
		check_admin_referer( 'wi_gdpr_notice_dismiss_' . $wid . '_' . $type );
		$allowed = array( 'webhook', 'reg_js', 'ty_js', 'webinar_js', 'replay_js' );
		if ( $wid > 0 && in_array( $type, $allowed, true ) ) {
			self::dismiss( $wid, $type );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wid ) );
		exit;
	}

	public static function render_notices() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( empty( $_GET['id'] ) ) {
			return;
		}
		$wid = absint( $_GET['id'] );
		if ( $wid < 1 ) {
			return;
		}
		if ( self::has_privacy_field( $wid ) ) {
			return;
		}

		$lines   = array();
		$dismiss = array();

		if ( (bool) get_option( self::OPT_FLAG_WEBHOOK_GLOBAL, false ) && ! self::is_dismissed( $wid, 'webhook' ) ) {
			$lines[]           = __( 'At least one webhook is active in WebinarIgnition settings. Data may be sent to third-party URLs.', 'webinar-ignition' );
			$dismiss['webhook'] = true;
		}
		$js_labels = array(
			'reg_js'     => __( 'Custom JavaScript on the Registration Page (Additional Settings).', 'webinar-ignition' ),
			'ty_js'      => __( 'Custom JavaScript on the Thank You page.', 'webinar-ignition' ),
			'webinar_js' => __( 'Custom JavaScript on the Live Webinar page.', 'webinar-ignition' ),
			'replay_js'  => __( 'Custom JavaScript on the Replay page.', 'webinar-ignition' ),
		);
		foreach ( $js_labels as $type => $label ) {
			if ( (bool) get_option( 'wi_gdpr_flag_' . $type . '_' . $wid, false ) && ! self::is_dismissed( $wid, $type ) ) {
				$lines[]          = $label;
				$dismiss[ $type ] = true;
			}
		}

		if ( empty( $lines ) ) {
			return;
		}

		$form_url = add_query_arg(
			array(
				'page'      => 'webinarignition-dashboard',
				'id'        => $wid,
				'wi_tab'    => 'tab3',
				'wi_section' => 'we_edit_lp_ar',
			),
			admin_url( 'admin.php' )
		);

		echo '<div class="notice notice-warning wi-gdpr-context-notice"><p><strong>' . esc_html__( 'Privacy / GDPR hint (WebinarIgnition)', 'webinar-ignition' ) . '</strong></p><ul style="list-style:disc;padding-left:1.25em;">';
		foreach ( $lines as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul><p>' . esc_html__( 'If you process personal data for marketing, tracking, or external services, you may need an explicit consent checkbox on your registration form (e.g. Art. 6(1)(a) GDPR). This is informal guidance only. Consult a qualified advisor for your jurisdiction.', 'webinar-ignition' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'WebinarIgnition data summary (copy into your privacy policy)', 'webinar-ignition' ) . '</strong></p>';
		echo '<textarea readonly rows="8" style="width:100%;font-family:monospace;font-size:12px;" onclick="this.select();">' . esc_textarea( self::privacy_summary_text() ) . '</textarea>';
		echo '<p><a class="button button-primary" href="' . esc_url( $form_url ) . '">' . esc_html__( 'Open Registration Page tab (form builder)', 'webinar-ignition' ) . '</a></p>';
		echo '<p class="wi-gdpr-dismiss-row" style="margin-top:10px;">';
		foreach ( $dismiss as $type => $_on ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action'  => 'webinarignition_gdpr_notice_dismiss',
						'wi_id'   => $wid,
						'wi_type' => $type,
					),
					admin_url( 'admin-post.php' )
				),
				'wi_gdpr_notice_dismiss_' . $wid . '_' . $type
			);
			$label = sprintf(
				/* translators: %s: internal notice key (webhook, reg_js, …) */
				__( 'Do not show again for this webinar (%s)', 'webinar-ignition' ),
				$type
			);
			echo '<a class="button" style="margin-right:6px;margin-bottom:6px;" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
		}
		echo '</p></div>';
	}

	/**
	 * Neutral, copyable summary of what WebinarIgnition stores, for the host's privacy policy.
	 * Describes the data, cookies, retention and deletion; contains no legal advice.
	 *
	 * @return string Plain text.
	 */
	public static function privacy_summary_text() {
		// 2026-11-26: je Satz ein eigener __()-Aufruf mit EINEM Literal. Vorher stand hier eine
		// Verkettung ueber mehrere Zeilen; Loco hat sie nicht in den Katalog gehoben (gemessen:
		// der Satz fehlte in .pot und .mo aller 26 Sprachen, waehrend wp i18n ihn fand). Der
		// sichtbare englische Text bleibt Zeichen fuer Zeichen gleich.
		return __( 'WebinarIgnition stores the following data:', 'webinar-ignition' ) . "\n"
			. __( '- Registration data you enter (for example name, email address and optional fields) to run the webinar you signed up for and to send its confirmation and reminder emails. The legal basis is the consent you give at registration or the performance of the event you signed up for.', 'webinar-ignition' ) . "\n"
			. __( '- A pseudonymous analytics identifier: a SHA-256 hash built from your IP address, your user-agent string and the campaign ID, together with the campaign and page you reached. It is used to count registration-page visits and is not used to identify you.', 'webinar-ignition' ) . "\n"
			. __( '- Cookies and storage: wi_utm_<campaign> stores UTM campaign parameters for 30 days; wi_vl_<id> (1 year) and wi_vl (30 days) link a registration to the campaign for delivery and purchase attribution; we-trk-* are first-party registration/visit markers. The registration-page statistics beacon runs in the browser only when consent allows it (or no consent tool is present) and Do Not Track is off.', 'webinar-ignition' ) . "\n"
			. __( '- Retention and deletion: the pseudonymous analytics rows are deleted automatically after 400 days (changeable with the wi_funnel_retention_days filter). Uninstalling WebinarIgnition removes its analytics tables and analytics options; you can delete a lead at any time.', 'webinar-ignition' );
	}
}
