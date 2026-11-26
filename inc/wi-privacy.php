<?php
/**
 * WebinarIgnition — WordPress privacy tools for participants.
 *
 * Participants are identified by the signed `wi_psn` cookie and a lead row, never by a
 * WordPress account (B2, 2026-11-24). WordPress therefore cannot find their data on its own,
 * so this file registers the exporter and the eraser under Tools > Export/Erase Personal Data,
 * adds the suggested privacy policy text and answers the WP Consent API for the cookie.
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wi_privacy_lead_tables' ) ) {
	/**
	 * Lead tables and their meta tables, keyed by webinar type.
	 *
	 * @return array<string,array{leads:string,meta:string}>
	 */
	function wi_privacy_lead_tables() {
		global $wpdb;

		return array(
			'live'      => array(
				'leads' => $wpdb->prefix . 'webinarignition_leads',
				'meta'  => $wpdb->prefix . 'webinarignition_leadmeta',
			),
			'evergreen' => array(
				'leads' => $wpdb->prefix . 'webinarignition_leads_evergreen',
				'meta'  => $wpdb->prefix . 'webinarignition_lead_evergreenmeta',
			),
		);
	}
}

if ( ! function_exists( 'wi_privacy_table_exists' ) ) {
	/**
	 * Table lookup by exact name (the name is built here, never from a request).
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	function wi_privacy_table_exists( $table ) {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
	}
}

if ( ! function_exists( 'wi_privacy_lead_rows' ) ) {
	/**
	 * Every lead row of one e-mail address, both tables.
	 *
	 * @param string $email E-mail address.
	 * @return array<int,array{type:string,id:int,row:object}>
	 */
	function wi_privacy_lead_rows( $email ) {
		global $wpdb;

		$email = sanitize_email( (string) $email );
		if ( '' === $email ) {
			return array();
		}

		$found = array();
		foreach ( wi_privacy_lead_tables() as $type => $tables ) {
			if ( ! wi_privacy_table_exists( $tables['leads'] ) ) {
				continue;
			}
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$tables['leads']} WHERE email = %s", $email )
			);
			foreach ( (array) $rows as $row ) {
				$found[] = array(
					'type' => $type,
					'id'   => (int) $row->ID,
					'row'  => $row,
				);
			}
		}

		return $found;
	}
}

if ( ! function_exists( 'wi_privacy_campaign_label' ) ) {
	/**
	 * Campaign name for an export row; falls back to the id.
	 *
	 * @param int $app_id Campaign id.
	 * @return string
	 */
	function wi_privacy_campaign_label( $app_id ) {
		$app_id = absint( $app_id );
		if ( $app_id < 1 ) {
			return '';
		}
		$data = get_option( 'webinarignition_campaign_' . $app_id );
		if ( is_object( $data ) && ! empty( $data->appname ) ) {
			return (string) $data->appname;
		}

		/* translators: %d: campaign id */
		return sprintf( __( 'Campaign %d', 'webinar-ignition' ), $app_id );
	}
}

if ( ! function_exists( 'wi_privacy_registration_answers' ) ) {
	/**
	 * The registration form answers stored for one lead, as readable key => value pairs.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $type    live|evergreen.
	 * @return array<string,string>
	 */
	function wi_privacy_registration_answers( $lead_id, $type ) {
		global $wpdb;

		$tables = wi_privacy_lead_tables();
		if ( empty( $tables[ $type ] ) || ! wi_privacy_table_exists( $tables[ $type ]['meta'] ) ) {
			return array();
		}

		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT meta_key, meta_value FROM {$tables[ $type ]['meta']} WHERE lead_id = %d", absint( $lead_id ) ),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $meta ) {
			$value = maybe_unserialize( $meta['meta_value'] );
			if ( is_array( $value ) ) {
				foreach ( $value as $field_key => $field ) {
					if ( is_array( $field ) && isset( $field['value'] ) ) {
						$out[ (string) $field_key ] = (string) $field['value'];
					} elseif ( is_scalar( $field ) ) {
						$out[ (string) $field_key ] = (string) $field;
					}
				}
				continue;
			}
			if ( is_scalar( $value ) ) {
				$out[ (string) $meta['meta_key'] ] = (string) $value;
			}
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_privacy_export_participant' ) ) {
	/**
	 * Exporter callback: everything WebinarIgnition stores for one e-mail address.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page number (one page is enough: the data is small).
	 * @return array{data:array,done:bool}
	 */
	function wi_privacy_export_participant( $email, $page = 1 ) {
		$email = sanitize_email( (string) $email );
		$data  = array();
		if ( '' === $email ) {
			return array(
				'data' => $data,
				'done' => true,
			);
		}

		$labels = array(
			'name'        => __( 'Name', 'webinar-ignition' ),
			'email'       => __( 'E-mail', 'webinar-ignition' ),
			'phone'       => __( 'Phone', 'webinar-ignition' ),
			'skype'       => __( 'Skype', 'webinar-ignition' ),
			'created'     => __( 'Registered', 'webinar-ignition' ),
			'lead_status' => __( 'Status', 'webinar-ignition' ),
			'event'       => __( 'Attended', 'webinar-ignition' ),
			'replay'      => __( 'Replay viewed', 'webinar-ignition' ),
			'lead_timezone' => __( 'Time zone', 'webinar-ignition' ),
			'lead_browser_and_os' => __( 'Browser and operating system', 'webinar-ignition' ),
			'gdpr_data'   => __( 'Consent note', 'webinar-ignition' ),
		);

		foreach ( wi_privacy_lead_rows( $email ) as $found ) {
			$row        = $found['row'];
			$export_row = array(
				array(
					'name'  => __( 'Campaign', 'webinar-ignition' ),
					'value' => wi_privacy_campaign_label( $row->app_id ),
				),
				array(
					'name'  => __( 'Registration type', 'webinar-ignition' ),
					'value' => 'evergreen' === $found['type'] ? __( 'Evergreen webinar', 'webinar-ignition' ) : __( 'Live webinar', 'webinar-ignition' ),
				),
			);

			foreach ( $labels as $column => $label ) {
				if ( isset( $row->{$column} ) && '' !== (string) $row->{$column} ) {
					$export_row[] = array(
						'name'  => $label,
						'value' => (string) $row->{$column},
					);
				}
			}

			foreach ( wi_privacy_registration_answers( $found['id'], $found['type'] ) as $key => $value ) {
				if ( '' === $value ) {
					continue;
				}
				$export_row[] = array(
					/* translators: %s: registration form field key */
					'name'  => sprintf( __( 'Registration answer: %s', 'webinar-ignition' ), $key ),
					'value' => $value,
				);
			}

			$data[] = array(
				'group_id'    => 'webinar-ignition-leads',
				'group_label' => __( 'Webinar registrations', 'webinar-ignition' ),
				'item_id'     => 'wi-lead-' . $found['type'] . '-' . $found['id'],
				'data'        => $export_row,
			);
		}

		// Questions asked in the room are participant data too.
		global $wpdb;
		$questions_table = $wpdb->prefix . 'webinarignition_questions';
		if ( wi_privacy_table_exists( $questions_table ) ) {
			$questions = $wpdb->get_results(
				$wpdb->prepare( "SELECT ID, app_id, name, question, answer, created FROM {$questions_table} WHERE email = %s", $email )
			);
			foreach ( (array) $questions as $question ) {
				$data[] = array(
					'group_id'    => 'webinar-ignition-questions',
					'group_label' => __( 'Webinar questions', 'webinar-ignition' ),
					'item_id'     => 'wi-question-' . (int) $question->ID,
					'data'        => array(
						array(
							'name'  => __( 'Campaign', 'webinar-ignition' ),
							'value' => wi_privacy_campaign_label( $question->app_id ),
						),
						array(
							'name'  => __( 'Question', 'webinar-ignition' ),
							'value' => (string) $question->question,
						),
						array(
							'name'  => __( 'Answer', 'webinar-ignition' ),
							'value' => (string) $question->answer,
						),
						array(
							'name'  => __( 'Asked', 'webinar-ignition' ),
							'value' => (string) $question->created,
						),
					),
				);
			}
		}

		$verification_table = $wpdb->prefix . 'webinarignition_verification';
		if ( wi_privacy_table_exists( $verification_table ) ) {
			$verification = $wpdb->get_row(
				$wpdb->prepare( "SELECT email, verified FROM {$verification_table} WHERE email = %s", $email )
			);
			if ( $verification ) {
				$data[] = array(
					'group_id'    => 'webinar-ignition-verification',
					'group_label' => __( 'E-mail verification', 'webinar-ignition' ),
					'item_id'     => 'wi-verification',
					'data'        => array(
						array(
							'name'  => __( 'E-mail', 'webinar-ignition' ),
							'value' => (string) $verification->email,
						),
						array(
							'name'  => __( 'Verified', 'webinar-ignition' ),
							'value' => empty( $verification->verified ) ? __( 'No', 'webinar-ignition' ) : __( 'Yes', 'webinar-ignition' ),
						),
					),
				);
			}
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}
}

if ( ! function_exists( 'wi_privacy_erase_mark_email' ) ) {
	/**
	 * Remember an erased address so the participant cookie dies on that browser's next visit.
	 *
	 * The eraser runs in wp-admin and cannot reach the participant's browser. The cookie is
	 * HMAC-signed and cannot be forged, so a short list of erased addresses is what lets the
	 * frontend drop the cookie the next time it is presented.
	 *
	 * @param string $email E-mail address.
	 * @return void
	 */
	function wi_privacy_erase_mark_email( $email ) {
		$hash = sha1( strtolower( trim( (string) $email ) ) );
		if ( '' === $hash ) {
			return;
		}

		$list = get_option( 'wi_privacy_erased_email_hashes', array() );
		if ( ! is_array( $list ) ) {
			$list = array();
		}

		$now = time();
		foreach ( $list as $key => $stamp ) {
			// Keep the list small: a cookie lives 30 days, so older marks stop mattering.
			if ( (int) $stamp < ( $now - 90 * DAY_IN_SECONDS ) ) {
				unset( $list[ $key ] );
			}
		}
		$list[ $hash ] = $now;

		update_option( 'wi_privacy_erased_email_hashes', $list, false );
	}
}

if ( ! function_exists( 'wi_privacy_email_is_erased' ) ) {
	/**
	 * @param string $email E-mail address.
	 * @return bool
	 */
	function wi_privacy_email_is_erased( $email ) {
		$hash = sha1( strtolower( trim( (string) $email ) ) );
		if ( '' === $hash ) {
			return false;
		}
		$list = get_option( 'wi_privacy_erased_email_hashes', array() );

		return is_array( $list ) && isset( $list[ $hash ] );
	}
}

if ( ! function_exists( 'wi_privacy_erase_participant' ) ) {
	/**
	 * Eraser callback: removes every lead row, its meta, its aliases and the side records.
	 *
	 * @param string $email E-mail address.
	 * @param int    $page  Page number (one page removes everything: the data is small).
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	function wi_privacy_erase_participant( $email, $page = 1 ) {
		global $wpdb;

		$email     = sanitize_email( (string) $email );
		$removed   = false;
		$retained  = false;
		$messages  = array();
		$aliases   = $wpdb->prefix . 'wi_lead_hash_alias';
		$has_alias = wi_privacy_table_exists( $aliases );

		if ( '' === $email ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		foreach ( wi_privacy_lead_rows( $email ) as $found ) {
			$tables = wi_privacy_lead_tables();
			$lead   = $found['id'];

			if ( wi_privacy_table_exists( $tables[ $found['type'] ]['meta'] ) ) {
				$wpdb->delete( $tables[ $found['type'] ]['meta'], array( 'lead_id' => $lead ), array( '%d' ) );
			}
			if ( $has_alias ) {
				$wpdb->delete(
					$aliases,
					array(
						'app_id'  => (int) $found['row']->app_id,
						'lead_id' => $lead,
					),
					array( '%d', '%d' )
				);
			}

			$deleted = $wpdb->delete( $tables[ $found['type'] ]['leads'], array( 'ID' => $lead ), array( '%d' ) );
			if ( false === $deleted ) {
				$retained = true;
				$messages[] = __( 'One webinar registration could not be removed. Please try again.', 'webinar-ignition' );
				continue;
			}

			delete_option( 'webinarignition_lead_confirmed_' . $lead );
			$removed = true;
		}

		delete_option( 'lead_data_restricted_mails' . $email );

		$questions_table = $wpdb->prefix . 'webinarignition_questions';
		if ( wi_privacy_table_exists( $questions_table ) ) {
			if ( $wpdb->delete( $questions_table, array( 'email' => $email ), array( '%s' ) ) ) {
				$removed = true;
			}
		}

		$verification_table = $wpdb->prefix . 'webinarignition_verification';
		if ( wi_privacy_table_exists( $verification_table ) ) {
			if ( $wpdb->delete( $verification_table, array( 'email' => $email ), array( '%s' ) ) ) {
				$removed = true;
			}
		}

		// The unsubscribe flag is an option per address; remove it even if no lead row is left.
		if ( get_option( 'lead_data_restricted_mails' . $email, null ) !== null ) {
			$removed = true;
		}

		wi_privacy_erase_mark_email( $email );
		$messages[] = __( 'The participant cookie for this address is removed on that browser’s next visit. It expires by itself after 30 days.', 'webinar-ignition' );

		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}

if ( ! function_exists( 'wi_privacy_register_exporter' ) ) {
	/**
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	function wi_privacy_register_exporter( $exporters ) {
		$exporters['webinar-ignition'] = array(
			'exporter_friendly_name' => __( 'WebinarIgnition', 'webinar-ignition' ),
			'callback'               => 'wi_privacy_export_participant',
		);

		return $exporters;
	}
}
add_filter( 'wp_privacy_personal_data_exporters', 'wi_privacy_register_exporter' );

if ( ! function_exists( 'wi_privacy_register_eraser' ) ) {
	/**
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	function wi_privacy_register_eraser( $erasers ) {
		$erasers['webinar-ignition'] = array(
			'eraser_friendly_name' => __( 'WebinarIgnition', 'webinar-ignition' ),
			'callback'             => 'wi_privacy_erase_participant',
		);

		return $erasers;
	}
}
add_filter( 'wp_privacy_personal_data_erasers', 'wi_privacy_register_eraser' );

if ( ! function_exists( 'wi_privacy_add_policy_content' ) ) {
	/**
	 * Suggested text for the site's privacy policy (Settings > Privacy).
	 *
	 * @return void
	 */
	function wi_privacy_add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$intro = __( 'WebinarIgnition runs webinars on this site. Visitors register with their name and e-mail address, optionally with further fields the host asks for. No WordPress account is created for a participant.', 'webinar-ignition' );
		$fields = __( 'Stored for a registration: name, e-mail address, the answers of the registration form, optional phone number, the campaign, the time zone, the browser and operating system string, the consent note and the times of attendance, replay and purchase attribution.', 'webinar-ignition' );
		$cookies = __( 'Two cookies identify a participant without an account: wi_psn (name and e-mail, signed, 30 days, renewed on every visit) and a campaign cookie for room access. Both are functional cookies. A consent banner can switch them off; without them a participant has to enter name and e-mail again on each page.', 'webinar-ignition' );
		$rights = __( 'A participant can have this data exported or erased under Tools > Export Personal Data and Tools > Erase Personal Data by entering the e-mail address. Erasing removes the registration, the answers, the questions asked in the room and the verification record, and ends the participant cookie on that browser’s next visit. Unsubscribing from all e-mails is preserved as a suppression flag only when the host keeps it for legal reasons.', 'webinar-ignition' );
		$retention = __( 'The host decides how long registrations are kept. WebinarIgnition deletes them on request through the eraser above or when the host removes a registration.', 'webinar-ignition' );

		$content = '<h2>' . esc_html__( 'Webinars', 'webinar-ignition' ) . '</h2>';
		$content .= '<p>' . esc_html( $intro ) . '</p>';
		$content .= '<p>' . esc_html( $fields ) . '</p>';
		$content .= '<p>' . esc_html( $cookies ) . '</p>';
		$content .= '<p>' . esc_html( $rights ) . '</p>';
		$content .= '<p>' . esc_html( $retention ) . '</p>';

		wp_add_privacy_policy_content( 'WebinarIgnition', wp_kses_post( $content ) );
	}
}
add_action( 'admin_init', 'wi_privacy_add_policy_content' );

if ( ! function_exists( 'wi_site_participant_consent_allows' ) ) {
	/**
	 * Does the visitor consent to the functional participant cookie?
	 *
	 * Without the WP Consent API plugin there is no banner to ask, so the answer is yes.
	 * The filter lets a host keep the cookie unconditional while a banner is configured.
	 *
	 * @return bool
	 */
	function wi_site_participant_consent_allows() {
		$required = (bool) apply_filters( 'webinarignition_site_participant_require_consent', true );
		if ( ! $required || ! function_exists( 'wp_has_consent' ) ) {
			return true;
		}

		return (bool) wp_has_consent( 'functional' );
	}
}
