<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_journey_get_email_device_requirements_html' ) ) {
	function wi_journey_get_email_device_requirements_html() {
		$html  = '<p style="font-size: 14px;">';
		$html .= 'You will join in your browser. A headset helps you hear clearly.';
		$html .= '</p><p style="font-size: 14px;"><strong>';
		$html .= 'Before you join';
		$html .= '</strong></p><p style="font-size: 14px;">';
		$html .= 'Desktop or tablet gives you the best experience. Phone works in a pinch, but a larger screen makes chat and slides easier to follow.';
		$html .= '</p>';
		return $html;
	}
}

if ( ! function_exists( 'wi_journey_strip_legacy_email_device_blocks' ) ) {
	function wi_journey_strip_legacy_email_device_blocks( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return $html;
		}
		$markers = array(
			'You will be connected to video',
			'Webinar Requirements',
			'Use a recent version of Firefox',
			'Mobile, tablet, and desktop all work',
			'Te unirás desde tu navegador',
			'You will join through your browser',
			'You will join in your browser',
		);
		foreach ( $markers as $marker ) {
			$pos = stripos( $html, $marker );
			if ( false !== $pos ) {
				$start = strrpos( substr( $html, 0, $pos ), '<p' );
				if ( false !== $start ) {
					$html = substr( $html, 0, $start );
				}
				break;
			}
		}
		return $html;
	}
}

if ( ! function_exists( 'wi_journey_resync_campaign_email_device_blocks' ) ) {
	function wi_journey_resync_campaign_email_device_blocks( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		$fields = array( 'email_signup_body' );
		for ( $i = 1; $i <= 5; $i++ ) {
			$fields[] = 'email_notiff_body_' . $i;
		}
		$device_html = wi_journey_get_email_device_requirements_html();
		$changed     = false;
		foreach ( $fields as $key ) {
			if ( ! property_exists( $webinar_data, $key ) || ! is_string( $webinar_data->$key ) ) {
				continue;
			}
			$old = $webinar_data->$key;
			if ( '' === trim( $old ) ) {
				continue;
			}
			$needs_device = in_array( $key, array( 'email_signup_body', 'email_notiff_body_2', 'email_notiff_body_3' ), true );
			$has_legacy   = ( false !== stripos( $old, 'Firefox' ) || false !== stripos( $old, 'Mozilla' ) || false !== stripos( $old, 'Webinar Requirements' ) || false !== stripos( $old, 'join the webinar on mobile' ) || false !== stripos( $old, 'You will be connected to video' ) || false !== stripos( $old, 'Te unirás desde tu navegador' ) || false !== stripos( $old, 'You will join in your browser' ) );
			if ( ! $needs_device && ! $has_legacy ) {
				continue;
			}
			$clean = wi_journey_strip_legacy_email_device_blocks( $old );
			if ( $needs_device ) {
				$clean .= $device_html;
			}
			if ( $clean !== $old ) {
				$webinar_data->$key = $clean;
				$changed            = true;
			}
		}
		if ( $changed ) {
			update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
		}
		return $changed;
	}
}

if ( ! function_exists( 'wi_journey_resync_all_campaign_email_device_blocks' ) ) {
	function wi_journey_resync_all_campaign_email_device_blocks() {
		global $wpdb;
		$rows    = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition_campaign_%'" );
		$updated = array();
		foreach ( (array) $rows as $option_name ) {
			if ( ! preg_match( '/^webinarignition_campaign_(\d+)$/', $option_name, $m ) ) {
				continue;
			}
			$id = absint( $m[1] );
			if ( wi_journey_resync_campaign_email_device_blocks( $id ) ) {
				$updated[] = $id;
			}
		}
		return $updated;
	}
}

if ( ! function_exists( 'wi_journey_write_campaign_email_preview_html' ) ) {
	function wi_journey_write_campaign_email_preview_html( $campaign_id, $preview_basename = '' ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) || ! class_exists( 'WI_Emails' ) ) {
			return '';
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->email_signup_body ) ) {
			return '';
		}
		WebinarignitionManager::webinarignition_set_locale( $webinar_data );
		$localized_date = webinarignition_get_localized_date( $webinar_data );
		if ( empty( $localized_date ) && class_exists( 'WiEventSchedule' ) && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			$localized_date = WiEventSchedule::get_fixed_evergreen_date_formatted( $webinar_data );
		}
		if ( empty( $localized_date ) ) {
			$localized_date = wp_date( get_option( 'date_format', 'F j, Y' ), time(), wp_timezone() );
		}
		$webinar_data->emailheading  = property_exists( $webinar_data, 'email_signup_heading' ) ? $webinar_data->email_signup_heading : 'Preview';
		$webinar_data->emailpreview  = property_exists( $webinar_data, 'email_signup_preview' ) ? $webinar_data->email_signup_preview : '';
		$webinar_data->bodyContent   = $webinar_data->email_signup_body;
		$webinar_data->footerContent = ( property_exists( $webinar_data, 'show_or_hide_local_email_signup_footer' ) && 'show' === $webinar_data->show_or_hide_local_email_signup_footer && property_exists( $webinar_data, 'local_email_signup_footer' ) ) ? $webinar_data->local_email_signup_footer : '';
		$email                       = new WI_Emails();
		$html                        = $email->webinarignition_build_email( $webinar_data );
		// {CALENDAR:Label} mit beliebigem Label vorab entfernen (Pruefer 2026-09-15): die
		// Label-Form ist kein literaler Tag, eine reine str_replace-Liste wuerde sie stehen lassen.
		$html                        = (string) preg_replace( '/\{CALENDAR\s*:\s*[^{}]*\}/u', '', $html );
		$html                        = str_replace(
			array( '{FULLNAME}', '{DATE}', '{DATE_ONLY}', '{TIME}', '{TZ}', '{CALENDAR}', '{TITLE}', '{HOST}', '{LINK}' ),
			array(
				'I18n Smoke',
				$localized_date,
				$localized_date,
				'',
				'',
				'',
				isset( $webinar_data->webinarURLName2 ) ? $webinar_data->webinarURLName2 : 'Preview',
				isset( $webinar_data->webinar_host ) ? $webinar_data->webinar_host : '',
				'<a href="#">Join live</a>',
			),
			$html
		);
		if ( '' === (string) $preview_basename ) {
			$preview_basename = 'wi-email-resync-preview-' . $campaign_id . '.html';
		}
		$dir  = wp_upload_dir();
		$path = trailingslashit( $dir['basedir'] ) . sanitize_file_name( $preview_basename );
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents
		file_put_contents( $path, $html );
		return trailingslashit( $dir['baseurl'] ) . sanitize_file_name( $preview_basename );
	}
}
