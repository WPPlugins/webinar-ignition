<?php
/**
 * Live email template preview for admin settings (unsaved form values).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize form/AJAX payload into option overrides.
 *
 * @param array $source Raw POST-style array.
 * @return array
 */
function wi_email_template_preview_collect_overrides( $source ) {
	$source = is_array( $source ) ? $source : array();

	if ( empty( $source ) ) {
		return array();
	}

	$overrides = array();

	if ( isset( $source['webinarignition_show_email_header_img'] ) ) {
		$overrides['webinarignition_show_email_header_img'] = sanitize_text_field( wp_unslash( $source['webinarignition_show_email_header_img'] ) );
	}

	if ( isset( $source['webinarignition_email_logo_url'] ) ) {
		$overrides['webinarignition_email_logo_url'] = esc_url_raw( wp_unslash( $source['webinarignition_email_logo_url'] ) );
	}

	if ( isset( $source['header_img_algnmnt'] ) ) {
		$align = sanitize_text_field( wp_unslash( $source['header_img_algnmnt'] ) );
		if ( in_array( $align, array( 'left', 'none', 'right' ), true ) ) {
			$overrides['header_img_algnmnt'] = $align;
		}
	}

	if ( isset( $source['webinarignition_enable_header_img_max_width'] ) ) {
		$overrides['webinarignition_enable_header_img_max_width'] = sanitize_text_field( wp_unslash( $source['webinarignition_enable_header_img_max_width'] ) );
	} else {
		$overrides['webinarignition_enable_header_img_max_width'] = '';
	}

	if ( isset( $source['webinarignition_email_logo_max_width'] ) ) {
		$overrides['webinarignition_email_logo_max_width'] = absint( $source['webinarignition_email_logo_max_width'] );
	}

	$color_fields = array(
		'webinarignition_email_background_color',
		'webinarignition_headings_color',
		'webinarignition_heading_background_color',
		'webinarignition_heading_text_color',
		'webinarignition_email_body_background_color',
		'webinarignition_email_text_color',
	);

	foreach ( $color_fields as $field ) {
		if ( isset( $source[ $field ] ) ) {
			$overrides[ $field ] = sanitize_hex_color( wp_unslash( $source[ $field ] ) );
		}
	}

	if ( isset( $source['webinarignition_email_font_family'] ) ) {
		$overrides['webinarignition_email_font_family'] = sanitize_text_field( wp_unslash( $source['webinarignition_email_font_family'] ) );
	}

	if ( isset( $source['webinarignition_heading_font_size'] ) ) {
		$overrides['webinarignition_heading_font_size'] = sanitize_text_field( wp_unslash( $source['webinarignition_heading_font_size'] ) );
	}

	if ( isset( $source['webinarignition_email_font_size'] ) ) {
		$overrides['webinarignition_email_font_size'] = sanitize_text_field( wp_unslash( $source['webinarignition_email_font_size'] ) );
	}

	if ( isset( $source['webinarignition_body_text_line_height'] ) ) {
		$overrides['webinarignition_body_text_line_height'] = sanitize_text_field( wp_unslash( $source['webinarignition_body_text_line_height'] ) );
	}

	if ( isset( $source['webinarignition_email_signature'] ) ) {
		$overrides['webinarignition_email_signature'] = wp_kses_post( wp_unslash( $source['webinarignition_email_signature'] ) );
	}

	if ( isset( $source['webinarignition_unsubscribe_links'] ) ) {
		$overrides['webinarignition_unsubscribe_links'] = absint( $source['webinarignition_unsubscribe_links'] );
	} else {
		$overrides['webinarignition_unsubscribe_links'] = 0;
	}

	if ( isset( $source['webinarignition_email_templates_from_name'] ) ) {
		$overrides['webinarignition_email_templates_from_name'] = sanitize_text_field( wp_unslash( $source['webinarignition_email_templates_from_name'] ) );
	}

	if ( isset( $source['webinarignition_email_templates_from_email'] ) ) {
		$overrides['webinarignition_email_templates_from_email'] = sanitize_email( wp_unslash( $source['webinarignition_email_templates_from_email'] ) );
	}

	if ( isset( $source['webinarignition_email_templates_reply_to'] ) ) {
		$overrides['webinarignition_email_templates_reply_to'] = sanitize_email( wp_unslash( $source['webinarignition_email_templates_reply_to'] ) );
	}

	return $overrides;
}

/**
 * Render full email HTML using WI_Emails pipeline with optional unsaved overrides.
 *
 * @param array $overrides Option overrides from form.
 * @return string
 */
function wi_email_template_preview_render( $overrides = array() ) {
	$filter_cb = null;

	if ( ! empty( $overrides ) ) {
		$filter_cb = function ( $pre, $option, $default ) use ( $overrides ) {
			if ( array_key_exists( $option, $overrides ) ) {
				return $overrides[ $option ];
			}
			return $pre;
		};
		add_filter( 'pre_option', $filter_cb, 10, 3 );
	}

	try {
		if ( ! class_exists( 'WI_Emails' ) ) {
			include_once WEBINARIGNITION_PATH . 'inc/class-wi-emails.php';
		}

		ob_start();
		include_once WEBINARIGNITION_PATH . 'templates/emails/html-email-template-preview.php';
		$body_content = ob_get_clean();

		$email_data                = new stdClass();
		$email_data->email_subject = __( 'Email Message Subject', 'webinar-ignition' );
		$email_data->emailheading  = __( 'Sign Up Email Heading Text', 'webinar-ignition' );
		$email_data->emailpreview  = __( 'Sign Up Email Preview Text...', 'webinar-ignition' );
		$email_data->bodyContent   = $body_content;

		$email = new WI_Emails();
		$html  = $email->webinarignition_style_inline( $email->webinarignition_wrap_email_content( $email_data ) );

		$unsubscribe_text = '<div class="wi-email-unsubscribe-footer" style="max-width:600px;width:94%;margin:8px auto 0;padding:0 3%;box-sizing:border-box;word-wrap:break-word;overflow-wrap:break-word;"><p style="text-align: center; font-size: 12px; color: #666; margin-top: 5px; max-width: 100%; word-wrap: break-word; overflow-wrap: break-word;">
			<a href="{SUBLINK}&unsubnextwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe next webinar', 'webinar-ignition' ) . '</a> | 
			<a href="{SUBLINK}&unsuballwebinar=true" style="color: #666; text-decoration: underline;">' . __( 'Unsubscribe all these webinars', 'webinar-ignition' ) . '</a>
			</p></div>';

		$unsubscribe_enabled = array_key_exists( 'webinarignition_unsubscribe_links', $overrides )
			? absint( $overrides['webinarignition_unsubscribe_links'] )
			: absint( get_option( 'webinarignition_unsubscribe_links', 1 ) );

		if ( 1 === $unsubscribe_enabled ) {
			$html .= $unsubscribe_text;
		}

		return $html;
	} finally {
		if ( null !== $filter_cb ) {
			remove_filter( 'pre_option', $filter_cb, 10 );
		}
	}
}

/**
 * AJAX: live preview from current form values.
 */
function wi_ajax_email_template_live_preview() {
	check_ajax_referer( 'wi-email-template-live-preview', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}

	$overrides = wi_email_template_preview_collect_overrides( wp_unslash( $_POST ) );
	ob_start();
	$html = wi_email_template_preview_render( $overrides );
	ob_end_clean();

	wp_send_json_success( array( 'html' => $html ) );
}

add_action( 'wp_ajax_wi_email_template_live_preview', 'wi_ajax_email_template_live_preview' );

/**
 * Build headers for template test mail (unsaved form overrides when set).
 *
 * @param array $overrides Option overrides from form.
 * @return array
 */
function wi_email_template_test_mail_build_headers( $overrides = array() ) {
	$from_name = '';
	if ( ! empty( $overrides['webinarignition_email_templates_from_name'] ) ) {
		$from_name = $overrides['webinarignition_email_templates_from_name'];
	} elseif ( function_exists( 'wi_mail_get_from_name' ) ) {
		$from_name = wi_mail_get_from_name();
	} else {
		$from_name = get_bloginfo( 'name', 'display' );
	}

	$from_email = '';
	if ( ! empty( $overrides['webinarignition_email_templates_from_email'] ) && is_email( $overrides['webinarignition_email_templates_from_email'] ) ) {
		$from_email = $overrides['webinarignition_email_templates_from_email'];
	} elseif ( function_exists( 'wi_mail_get_from_email' ) ) {
		$from_email = wi_mail_get_from_email();
	} else {
		$from_email = sanitize_email( get_option( 'admin_email' ) );
	}

	$reply_to = '';
	if ( ! empty( $overrides['webinarignition_email_templates_reply_to'] ) && is_email( $overrides['webinarignition_email_templates_reply_to'] ) ) {
		$reply_to = $overrides['webinarignition_email_templates_reply_to'];
	} elseif ( function_exists( 'wi_mail_get_reply_to' ) ) {
		$reply_to = wi_mail_get_reply_to();
	}

	$headers = array(
		'Content-Type: text/html; charset=UTF-8',
		'From: ' . wp_specialchars_decode( (string) $from_name, ENT_QUOTES ) . ' <' . $from_email . '>',
	);
	if ( '' !== $reply_to ) {
		$headers[] = 'Reply-To: ' . $reply_to;
	}
	return $headers;
}

/**
 * AJAX: send template test mail to logged-in administrator.
 */
function wi_ajax_email_template_send_test_mail() {
	check_ajax_referer( 'wi-email-template-live-preview', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Forbidden', 'webinar-ignition' ) ), 403 );
	}

	$to = '';
	if ( ! empty( $_POST['wi_email_test_recipient'] ) ) {
		$to = sanitize_email( wp_unslash( $_POST['wi_email_test_recipient'] ) );
	}
	if ( ! is_email( $to ) ) {
		$to = function_exists( 'wi_preflight_benchmark_recipient_email' ) ? wi_preflight_benchmark_recipient_email() : (string) get_option( 'admin_email' );
	}
	if ( ! is_email( $to ) ) {
		wp_send_json_error( array( 'message' => __( 'No valid recipient email.', 'webinar-ignition' ) ) );
	}

	$overrides = wi_email_template_preview_collect_overrides( wp_unslash( $_POST ) );
	$html      = wi_email_template_preview_render( $overrides );

	// F3 (THEMA-ki-agent-vollausbau.md:75): die Test-Mail aus den globalen
	// Template-Einstellungen hat keinen Kampagnen-Kontext — der Vorschau-Body
	// traegt dann Platzhalter wie {DATE} bis in den Posteingang. Ehrlich ersetzen
	// statt rohen Tag senden: Datum/Zeit sind hier unbekannt (Hinweistext, kein
	// stiller Roh-Tag), der Kalender-Link ist ohne Webinar leer, Name/Titel/Host
	// auf die sichtbaren Werte dieser Seite.
	if ( function_exists( 'wi_mail_apply_datetime_tags' ) ) {
		$no_date = __( 'The date and time of your webinar appear here.', 'webinar-ignition' );
		$html    = str_replace( '{DATE}', $no_date, $html );
		$html    = wi_mail_apply_datetime_tags(
			$html,
			array(
				'date'     => $no_date,
				'time'     => $no_date,
				'tz'       => '',
				'calendar' => '',
			)
		);
	}
	$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$html      = str_replace(
		array( '{FULLNAME}', '{FIRSTNAME}', '{NAME}', '{TITLE}', '{HOST}' ),
		array( 'Test', 'Test', 'Test', $site_name, $site_name ),
		$html
	);

	$subject   = sprintf(
		/* translators: %s: site name */
		__( '[WebinarIgnition] Email template test, %s', 'webinar-ignition' ),
		wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES )
	);
	$headers = wi_email_template_test_mail_build_headers( $overrides );
	$sent    = wp_mail( $to, $subject, $html, $headers );

	if ( ! $sent ) {
		wp_send_json_error(
			array(
				'message' => __( 'Could not send the test email. Check your mail plugin or server settings.', 'webinar-ignition' ),
			)
		);
	}

	wp_send_json_success(
		array(
			'message' => sprintf(
				/* translators: %s: recipient email address */
				__( 'Test email sent to %s.', 'webinar-ignition' ),
				$to
			),
			'to'      => $to,
		)
	);
}

add_action( 'wp_ajax_wi_email_template_send_test_mail', 'wi_ajax_email_template_send_test_mail' );
