<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>

<?php
	$_wi_ar_action = function_exists( 'wi_normalize_autoresponder_url' )
		? wi_normalize_autoresponder_url( $webinar_data->ar_url ?? '' )
		: ( ! empty( $webinar_data->ar_url ) ? (string) $webinar_data->ar_url : 'none' );

	// A246: Server-mode = single-path lead transfer (AS-driven wp_remote_post on lead_added).
	// Do NOT render the iframe form — otherwise the lead would be delivered twice.
	// Auto-fallback (ar_fallback_activated=1) switches lead_transfer_mode back to 'iframe'
	// and we DO render the iframe form again from the next registration onward.
	$_wi_lead_transfer_mode = isset( $webinar_data->lead_transfer_mode ) ? (string) $webinar_data->lead_transfer_mode : 'iframe';
	$_wi_is_artest = isset( $_GET['artest'] ) && '1' === (string) wp_unslash( $_GET['artest'] );
	if ( 'server' === $_wi_lead_transfer_mode && ! $_wi_is_artest ) {
		return;
	}
	?>

<?php if ( ! empty( $webinar_data->ar_fields_order ) && is_array( $webinar_data->ar_fields_order ) ) : ?>

	<iframe id="ar_submit_iframe" name="ar_submit_iframe"></iframe>
	<form action="<?php echo ( 'none' === $_wi_ar_action ) ? '' : esc_url( $_wi_ar_action ); ?>" id="AR-INTEGRATION" method="<?php echo isset( $webinar_data->ar_method ) ? esc_attr( $webinar_data->ar_method ) : 'POST'; ?>"
			target="ar_submit_iframe">

		<?php

		if ( ! empty( $webinar_data->ar_fields_order ) && is_array( $webinar_data->ar_fields_order ) ) {
			$alreadyAddedFields = array();
			foreach ( $webinar_data->ar_fields_order as $_field ) {
				if ( in_array( $_field, $alreadyAddedFields, true ) ) {
					continue;
				}
				$alreadyAddedFields[] = $_field;

				if ( empty( $webinar_data->$_field ) ) {
					continue;
				}

				$arCustomDateFormat = isset( $webinar_data->ar_custom_date_format ) ? $webinar_data->ar_custom_date_format : 'not-set';
				if ( ! webinarignition_is_auto( $webinar_data ) ) {
					// A046: derive timestamp from kernel (webinar_event_start_gmt or legacy fallback).
					if ( class_exists( 'WiEventSchedule' ) ) {
						$wi_dt_ar = WiEventSchedule::from_campaign_live( $webinar_data );
						$webinarignition_webinar_timestamp = $wi_dt_ar ? $wi_dt_ar->getTimestamp() : 0;
					} else {
						$dateParts = explode( '-', $webinar_data->webinar_date );
						$wi_webinar_date = $dateParts[2] . '-' . $dateParts[0] . '-' . $dateParts[1];
						$wi_webinar_datetime = $wi_webinar_date . ' ' . $webinar_data->webinar_start_time;
						$webinarignition_webinar_timestamp = strtotime( $wi_webinar_datetime );
					}
				} else {
					$webinarignition_webinar_timestamp = 0;
				}

				switch ( $_field ) {
					case 'ar_name':
						?><input type="hidden" name="<?php echo esc_html( $webinar_data->ar_name ); ?>" id="ar-name" value="" /><?php
						break;
					case 'ar_lname':
						?><input type="hidden" name="<?php echo esc_html( $webinar_data->ar_lname ); ?>" id="ar-lname" value="" /><?php
						break;
					case 'ar_email':
						?><input type="hidden" name="<?php echo esc_html( $webinar_data->ar_email ); ?>" id="ar-email" value="" /><?php
						break;
					case 'ar_phone':
						?><input type="hidden" name="<?php echo esc_html( $webinar_data->ar_phone ); ?>" id="ar-phone" value="" /><?php
						break;
					case 'ar_custom_1':
					case 'ar_custom_2':
					case 'ar_custom_3':
					case 'ar_custom_4':
					case 'ar_custom_5':
					case 'ar_custom_6':
					case 'ar_custom_7':
					case 'ar_custom_8':
					case 'ar_custom_9':
					case 'ar_custom_10':
					case 'ar_custom_11':
					case 'ar_custom_12':
					case 'ar_custom_13':
					case 'ar_custom_14':
					case 'ar_custom_15':
					case 'ar_custom_16':
					case 'ar_custom_17':
					case 'ar_custom_18':
						$option_index = str_replace( 'ar_', 'lp_optin_', $_field );
						?>
						<input type="hidden" id="<?php echo esc_attr( $_field ); ?>" name="<?php echo esc_attr( $webinar_data->{$_field} ); ?>" value="<?php echo esc_html( $webinar_data->{$option_index} ); ?>" />
						<?php
						break;
					case 'ar_utm_source':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_utm_source ); ?>" id="ar_utm_source" value="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_GET['utm_source'] ?? '' ) ) ); ?>" /><?php
						break;
					case 'ar_privacy_policy':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_privacy_policy ); ?>" id="ar-privacy-policy" value="yes" /><?php
						break;
					case 'ar_terms_and_conditions':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_terms_and_conditions ); ?>" id="ar-terms-and-conditions" value="yes" /><?php
						break;
					case 'ar_mailing_list':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_mailing_list ); ?>" id="ar-mailing-list" value="yes" /><?php
						break;
					case 'ar_webinar_title':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_title ); ?>" id="ar-webinar-title" value="<?php echo esc_html( $webinar_data->webinarURLName2 ); ?>" /><?php
						break;
					case 'ar_webinar_host':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_host ); ?>"  id="ar-webinar-host" value="<?php echo esc_html( $webinar_data->webinar_host ); ?>" /><?php
						break;
					case 'ar_webinar_url':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_url ); ?>"  id="ar-webinar-url" value="" /><?php
						break;
					case 'ar_webinar_date':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_date ); ?>"  id="ar-webinar-date" value="<?php echo esc_html( webinarignition_format_date_for_ar_service( $arCustomDateFormat, $webinarignition_webinar_timestamp ) ); ?>" /><?php
						break;
					case 'ar_webinar_time':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_time ); ?>"  id="ar-webinar-time" value="<?php echo esc_html( gmdate( 'g:i A', $webinarignition_webinar_timestamp ) ); ?>" /><?php
						break;
					case 'ar_webinar_registration_date':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_registration_date ); ?>"  id="ar-webinar-registration-date" value="<?php echo esc_html( webinarignition_format_date_for_ar_service( $arCustomDateFormat, time() ) ); ?>" /><?php
						break;
					case 'ar_webinar_registration_time':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_registration_time ); ?>"  id="ar-webinar-registration-time" value="<?php echo esc_html( current_time( 'g:i A' ) ); ?>" /><?php
						break;
					case 'ar_webinar_timezone':
						$wi_formatted_timezone = empty( $webinar_data->webinar_timezone ) ? '' : $webinar_data->webinar_timezone . ' (UTC' . webinarignition_get_timezone_offset_by_name( $webinar_data->webinar_timezone ) . ')';
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_timezone ); ?>"  id="ar-webinar-timezone" value="<?php echo esc_html( $wi_formatted_timezone ); ?>" /><?php
						break;
					case 'ar_webinar_date_time':
						?><input type="hidden" name="<?php echo esc_attr( $webinar_data->ar_webinar_date_time ); ?>"  id="ar-webinar-date-time" value="<?php  ?>" /><?php
						break;
					default:
						break;
				}//end switch
			}//end foreach
		}//end if
		?>

		<?php
		if ( isset( $webinar_data->ar_hidden ) ) {
			echo esc_attr( stripcslashes( $webinar_data->ar_hidden ) );
		}?>
		<input type="submit" name="wi_ar_submit_button" value="send" />
	</form>

<?php endif; ?>