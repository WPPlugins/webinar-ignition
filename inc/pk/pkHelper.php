<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
/*
 * What it should do:
 * 1. get a list of webinars to return to paykickstart campaign
 * 2. verify that ipn request is valid
 * 3. register user for webinar and send them to thank you page.
 * */

class PK_HELPER {

	private $secret_key;
	private $post_data = array();
	private $plugin_dir = '';
	private $dbtable = '';
	private $results;
	private $test_mode;

	public function __construct( $post_data, $plugin_dir, $test_mode = false ) {
		global $wpdb;
		$table_db_name = $wpdb->prefix . 'webinarignition_wi';
		$this->secret_key = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM  %s LIMIT %d", $table_db_name, 1 ), OBJECT )->keyused;
		$this->post_data = $post_data;
		$this->plugin_dir = $plugin_dir;
		$this->test_mode = $test_mode;
	}

	// todo delete this
	public function webinarignition_for_testing_generate_verification_code() {
		$paramStrArr = array();
		$paramStr = null;

		foreach ( $this->post_data as $key => $value ) {
			// Ignore if it is encrypted key
			if ( $key == 'verification_code' ) {
				continue;
			}
			if ( ! $key || ! $value ) {
				continue;
			}
			$paramStrArr[] = trim( (string) $value );
		}

		ksort( $paramStrArr, SORT_STRING );
		$paramStr = implode( '|', $paramStrArr );
		$encKey = hash_hmac( 'sha1', $paramStr, $this->secret_key );
		return $encKey;
	}

	/*
	|--------------------------------------------------------------------------
	| Fetch Webinars
	|--------------------------------------------------------------------------
	*/
	private function webinarignition_fetch_all_webinars() {
		global $wpdb;
		$table_db_name = $wpdb->prefix . 'webinarignition';
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM $table_db_name"
			),
			OBJECT
		);
		$allWebinars = array();
		foreach ( $results as $result ) {

			// Get Date // Date
			$ID = $result->ID;
			$allWebinars[ $ID ] = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
		}

		return $allWebinars;
	}

	private function webinarignition_filter_webinars( $allWebinars ) {
		$webinars = array();
		foreach ( $allWebinars as $key => $w ) {
			$id = ! empty( $w->id ) ? $w->id : $key;
			$webinar_type = webinarignition_is_auto( $w ) ? 'evergreen' : 'live';

			// initialize and overwrite variables at the start of each loop iteration
			$formatted_webinar_date = '';
			$webinar_timestamp = '';
			$formatted_current_time_z = '';
			$current_timestamp_z = '';

			$live_webinar_is_in_past = false;
			if ( $webinar_type === 'live' && ! empty( $w->webinar_timezone ) && ! empty( $w->webinar_date ) && ! empty( $w->webinar_start_time ) ) {

				// Use kernel for DST-correct UTC instant from local date+time+tz.
				$wi_dt_event = WiEventSchedule::from_campaign_live( $w );
				if ( $wi_dt_event instanceof DateTimeImmutable ) {
					$webinar_timestamp      = $wi_dt_event->getTimestamp();
					$formatted_webinar_date = gmdate( 'd-m-Y H:i:s', $webinar_timestamp );
				} else {
					$webinar_slashed_date   = str_replace( '-', '/', $w->webinar_date );
					$webinar_timestamp      = strtotime( $webinar_slashed_date . ' ' . $w->webinar_start_time );
					$formatted_webinar_date = gmdate( 'd-m-Y H:i:s', $webinar_timestamp );
				}

				// Compare against current UTC timestamp (was broken: new DateTime(strtotime(time()), ...)).
				$live_webinar_is_in_past = ( time() > $webinar_timestamp );
			}

			// Don't add live webinars that have a webinar_date that is in the past and has no replay video.
			if ( $webinar_type === 'live' && empty( $w->replay_video ) && $live_webinar_is_in_past ) {
				continue;
			}
			// only accept evergreen webinars with a fixed schedule type
			if ( $webinar_type === 'evergreen' && $w->lp_schedule_type !== 'fixed' ) {
				continue;
			}

			$webinars[ $id ] = array( 'webinar_id' => $id );
			$webinars[ $id ]['webinar_type'] = $webinar_type;

			if ( $webinar_type === 'live' ) {
				$webinars[ $id ]['in_past'] = $live_webinar_is_in_past;
				$webinars[ $id ]['has_replay_video'] = ! empty( $w->replay_video ) ? true : false;
				// not needed at this time
				// $webinars[$id]['current_datetime_by_timezone'] = $formatted_current_time_z;
				// $webinars[$id]['formatted_webinar_datetime'] = $formatted_webinar_date;
				// $webinars[$id]['current_timestamp_by_timezone'] = $current_timestamp_z;
				// $webinars[$id]['webinar_timestamp'] =  $webinar_timestamp;
			} else {
				$webinars[ $id ]['schedule_type'] = $w->lp_schedule_type;
				$webinars[ $id ]['fixed_timezone'] = $w->auto_timezone_fixed;
				$webinars[ $id ]['fixed_date'] = $w->auto_date_fixed;
				$webinars[ $id ]['fixed_time'] = $w->auto_time_fixed;
			}

			$select = array(
				'webinarURLName2',
				'webinar_date',
				'webinar_start_time',
				'webinar_timezone',
				'webinar_host',
			);
			foreach ( $select as $column ) {
				if ( isset( $w->{$column} ) ) {
					$columnName = $column === 'webinarURLName2' ? 'webinar_title' : $column;
					$webinars[ $id ][ $columnName ] = $w->{$column};
				}
			}
		}//end foreach

		return $webinars;
	}

	public function webinarignition_fetch_webinars() {
		if ( ! $this->webinarignition_is_valid_request() ) {
			return array(
				'status' => 'failed',
				'message' => 'invalid request',
			);
		}

		$allWebinars = $this->webinarignition_fetch_all_webinars();
		$webinars = $this->webinarignition_filter_webinars( $allWebinars );

		if ( ! empty( $webinars ) ) {
			return array(
				'message' => 'success',
				'webinars' => $webinars,
			// 'all' => $allWebinars, // for testing
			);
		}

		return array( 'message' => 'There are no webinars' );
	}

	/*
	|--------------------------------------------------------------------------
	| Register User For Webinar
	|--------------------------------------------------------------------------
	*/
	public function webinarignition_register_user_for_webinar() {
		if ( ! $this->webinarignition_is_valid_request() ) {
			return array(
				'status' => 'failed',
				'message' => 'invalid request',
			);
		}

		return $this->register();
	}

	private function webinarignition_user_is_registered( $webinar_id, $user_email ) {
		global $wpdb;
		$query = $wpdb->prepare(
			"SELECT ID FROM $table WHERE email = %s AND app_id = %d", 
			$user_email, 
			$webinar_id
		);	}

	/*
	|--------------------------------------------------------------------------
	| Register
	|--------------------------------------------------------------------------
	*/
	private function register() {
		global $wpdb;
		$this->dbtable = ( $this->post_data['webinar_type'] === 'live' ) ? $wpdb->prefix . 'webinarignition_leads' : $wpdb->prefix . 'webinarignition_leads_evergreen';
		$this->results = WebinarignitionManager::webinarignition_get_webinar_data( $this->post_data['webinar_id'] );

		$post = $this->post_data;
		$post['id'] = $post['webinar_id'];
		$post['name'] = ! empty( $post['name'] ) ? $post['name'] : '';
		$post['phone'] = ! empty( $post['phone'] ) ? $post['phone'] : '';
		$post['email'] = $post['buyer_email'];

		if ( $this->webinarignition_user_is_registered( $post['id'], $post['email'] ) ) {
			return array(
				'status' => 'failed',
				'message' => 'email address is already registered',
			);
		}

		if ( $post['webinar_type'] === 'live' ) {
			$status = $this->webinarignition_register_live( $post );
		} else {
			$status = $this->webinarignition_register_evergreen( $post );
		}

		if ( $status === false ) {
			return array(
				'status' => 'failed',
				'message' => 'user could not be registered',
			);
		} else {
			return array(
				'status' => 'success',
				'message' => 'user has been registered for webinar',
			);
		}
	}

	/*
	|--------------------------------------------------------------------------
	| Register Live
	|--------------------------------------------------------------------------
	*/
	private function webinarignition_register_live( $post ) {
		global $wpdb;
		$results = $this->results;
		$user_data = array(
			'app_id' => $post['webinar_id'],
			'name' => $post['name'],
			'email' => $post['email'],
			'phone' => $post['phone'],
			'event' => 'No',
			'replay' => 'No',
			'created' => gmdate( 'F j, Y' ),
		);

		$wpdb->insert(
			$this->dbtable,
			$user_data,
			array(
				'%s', // app_id
				'%s', // name
				'%s', // email
				'%s', // phone
				'%s', // event
				'%s', // replay
				'%s'  // created
			)
		);

		if ( ! $lid = $wpdb->insert_id ) {
			return false;
		}

		$lead_details_string = "Name: {$post['name']}\nEmail: {$post['email']}\n";
		if ( isset( $post['phone'] ) && $post['phone'] != 'undefined' ) {
			$lead_details_string .= "Phone: {$post['phone']}";
		}
		WebinarIgnition_Logs::add( "New Lead Added\n$lead_details_string\n\nFiring registration email", $post['id'], WebinarIgnition_Logs::LIVE_EMAIL );

		// TODO merge evergreen and live email templates into a single method
		// ADD TO MAILING LIST
		$emailBody = $results->email_signup_body;

		// Shortcode :: DATE
		$liveWebbyDate = explode( '-', isset( $results->webinar_date ) ? (string) $results->webinar_date : '' );
		$liveWebbyDate = array_pad( $liveWebbyDate, 3, '' );
		$autoDate = $liveWebbyDate[2] . '-' . $liveWebbyDate[0] . '-' . $liveWebbyDate[1];

		$date_format = get_option( 'date_format' );
		$autoDate_format = gmdate( $date_format, strtotime( $autoDate ) );

		// Final Step = Translate Months
		$months = $results->auto_translate_months;
		$days = $results->auto_translate_days;

		$autoDate_format = webinarignition_translate_dm( $months, $autoDate_format );
		$autoDate_format = webinarignition_translate_dm( $days, $autoDate_format, 'days' );

		// Replace
		$emailBody = str_replace( '{DATE}', $autoDate_format . ' ' . webinarignition_get_time_tz( $results->webinar_start_time, $results->time_format, $results->webinar_timezone, false, empty( $results->time_suffix ) ), $emailBody );
		// Additive datetime tags (2026-09-15): same pieces as {DATE}; tag stays byte-identical.
		$wi_pk_time = webinarignition_get_time_tz( $results->webinar_start_time, $results->time_format, $results->webinar_timezone, false, empty( $results->time_suffix ) );
		$wi_pk_ctx  = array(
			'date'     => $autoDate_format,
			'time'     => $wi_pk_time,
			'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $results, null ) : '',
			'calendar' => '',
		);
		$emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_pk_ctx );

		$emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $results, $lid, $emailBody );

		$wi_pk_date_plain = trim( wp_strip_all_tags( $autoDate_format . ' ' . webinarignition_get_time_tz( $results->webinar_start_time, $results->time_format, $results->webinar_timezone, false, empty( $results->time_suffix ) ) ) );
		$this->webinarignition_send_registration_email( $emailBody, $results, $post, $lid, $wi_pk_date_plain, $wi_pk_ctx );

		return true;
	}

	/*
	|--------------------------------------------------------------------------
	| Register Evergreen
	|--------------------------------------------------------------------------
	*/
	private function webinarignition_register_evergreen( $post ) {
		global $wpdb;
		$results = $this->results;

		$webinarLength = $results->auto_video_length;

		// don't know why this is set to empty string (copied code from callback.php leaving as is for now)
		$setCheckInstant = '';

		// this never gets set to yes so will remove it later
		$instant = 'no';

		$lead_timezone = new DateTimeZone( $post['timezone'] );

		if ( $post['evergreen_start_date'] == 'instant-access' ) {
			$dateTime = new DateTime( 'now', $lead_timezone );
			$instant = 'yes';
		} elseif ( ! empty( $post['evergreen_start_date'] ) && ! empty( $post['evergreen_start_time'] ) ) {
			$dateTime = DateTime::createFromFormat( 'm-d-Y H:i', $post['evergreen_start_date'] . ' ' . $post['evergreen_start_time'] );
		} else {
			return false;
		}

		$webinar_start_date   = $dateTime->format( 'Y-m-d' );
		$webinar_start_time   = $dateTime->format( 'H:i' );

		// They choose to watch replay
		// $webinar_start_time = date( 'H:i', strtotime( $webinar_start_time."+0 hours" ) );
		$webinar_start_datetime = $webinar_start_date . ' ' . $webinar_start_time;

		// Get & Set Dates For Emails...
		$format = 'Y-m-d H:i';
		$_pk_tz = $lead_timezone instanceof DateTimeZone ? $lead_timezone : new DateTimeZone( 'UTC' );
		$_pk_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $webinar_start_datetime, $_pk_tz );
		if ( ! $_pk_dt ) {
			$_pk_dt = new DateTimeImmutable( $webinar_start_datetime, $_pk_tz );
		}
		$wi_eg_lead_dates = function_exists( 'wi_mail_notif_eg_build_lead_date_columns' )
			? wi_mail_notif_eg_build_lead_date_columns( $_pk_dt, $results, $format )
			: array(
				'date_picked_and_live' => $_pk_dt->format( $format ),
				'date_1_day_before'    => gmdate( $format, strtotime( $webinar_start_datetime . ' -1 days' ) ),
				'date_1_hour_before'   => gmdate( $format, strtotime( $webinar_start_datetime . ' -1 hours' ) ),
				'date_after_live'      => gmdate( $format, strtotime( $webinar_start_datetime . " +$webinarLength minutes" ) ),
				'date_1_day_after'     => gmdate( $format, strtotime( $webinar_start_datetime . ' +1 days' ) ),
			);
		$date_picked_and_live = isset( $wi_eg_lead_dates['date_picked_and_live'] ) ? $wi_eg_lead_dates['date_picked_and_live'] : $_pk_dt->format( $format );
		$date_1_day_before = isset( $wi_eg_lead_dates['date_1_day_before'] ) ? $wi_eg_lead_dates['date_1_day_before'] : $date_picked_and_live;
		$date_1_hour_before = isset( $wi_eg_lead_dates['date_1_hour_before'] ) ? $wi_eg_lead_dates['date_1_hour_before'] : $date_picked_and_live;
		$date_after_live = isset( $wi_eg_lead_dates['date_after_live'] ) ? $wi_eg_lead_dates['date_after_live'] : $date_picked_and_live;
		$date_1_day_after = isset( $wi_eg_lead_dates['date_1_day_after'] ) ? $wi_eg_lead_dates['date_1_day_after'] : $date_picked_and_live;

		$wi_eg_check_picked  = $setCheckInstant;
		$wi_eg_check_day_bef = $setCheckInstant;
		$wi_eg_check_hour_bef = $setCheckInstant;
		$wi_eg_check_after   = $setCheckInstant;
		$wi_eg_check_day_aft = $setCheckInstant;
		if ( function_exists( 'wi_mail_notif_eg_lead_check_columns_at_registration' ) ) {
			$wi_eg_reg_checks = wi_mail_notif_eg_lead_check_columns_at_registration( $_pk_dt, $results );
			$wi_eg_check_day_bef  = $wi_eg_reg_checks['date_1_day_before_check'];
			$wi_eg_check_hour_bef = $wi_eg_reg_checks['date_1_hour_before_check'];
			$wi_eg_check_picked   = $wi_eg_reg_checks['date_picked_and_live_check'];
			$wi_eg_check_after    = $wi_eg_reg_checks['date_after_live_check'];
			$wi_eg_check_day_aft  = $wi_eg_reg_checks['date_1_day_after_check'];
		}

		$user_data = array(
			'app_id' => $post['id'],
			'name' => $post['name'],
			'email' => $post['email'],
			'phone' => $post['phone'],
			'lead_timezone' => $post['timezone'],
			'trk1' => 'Optin',
			'trk3' => ! empty( $post['ip'] ) ? $post['ip'] : '',
			'trk8' => $instant,
			'event' => 'No',
			'replay' => 'No',
			'created' => gmdate( 'F j, Y' ),
			'date_picked_and_live' => $date_picked_and_live,
			'date_1_day_before' => $date_1_day_before,
			'date_1_hour_before' => $date_1_hour_before,
			'date_after_live' => $date_after_live,
			'date_1_day_after' => $date_1_day_after,
			'date_picked_and_live_check' => $wi_eg_check_picked,
			'date_1_day_before_check' => $wi_eg_check_day_bef,
			'date_1_hour_before_check' => $wi_eg_check_hour_bef,
			'date_after_live_check' => $wi_eg_check_after,
			'date_1_day_after_check' => $wi_eg_check_day_aft,
		);

		$wpdb->insert( 
			$this->dbtable, 
			$user_data,
			array(
				'%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s',
				'%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s'
			)
		);

		if ( ! $lid = $wpdb->insert_id ) {
			return false;
		}

		// TODO merge evergreen and live email templates into a single method
		$emailBody = $results->email_signup_body;

		$date_format = get_option( 'date_format' );
		$autoDate_format = gmdate( $date_format, strtotime( $webinar_start_date ) );

		// Final Step = Translate Months
		$months = $results->auto_translate_months;
		$days = $results->auto_translate_days;

		$autoDate_format = webinarignition_translate_dm( $months, $autoDate_format );
		$autoDate_format = webinarignition_translate_dm( $days, $autoDate_format, 'days' );

		$email_template_date = $autoDate_format . ' ' . webinarignition_get_time_tz( $webinar_start_time, $results->time_format, $post['timezone'], false, empty( $results->time_suffix ) );
		$emailBody = str_replace( '{DATE}', $email_template_date, $emailBody );
		// Additive datetime tags (2026-09-15): same pieces as {DATE}; tag stays byte-identical.
		$wi_pk_eg_time = webinarignition_get_time_tz( $webinar_start_time, $results->time_format, $post['timezone'], false, empty( $results->time_suffix ) );
		$wi_pk_eg_ctx  = array(
			'date'     => $autoDate_format,
			'time'     => $wi_pk_eg_time,
			'tz'       => function_exists( 'wi_mail_datetime_tz_label' ) ? wi_mail_datetime_tz_label( $results, null ) : '',
			'calendar' => '',
		);
		$emailBody = wi_mail_apply_datetime_tags( $emailBody, $wi_pk_eg_ctx );

		$emailBody = WebinarignitionManager::webinarignition_replace_email_body_placeholders( $results, $lid, $emailBody );

		$wi_pk_date_plain = trim( wp_strip_all_tags( $email_template_date ) );
		$this->webinarignition_send_registration_email( $emailBody, $results, $post, $lid, $wi_pk_date_plain, $wi_pk_eg_ctx );

		return true;
	}

	private function webinarignition_send_registration_email( $emailBody, $results, $post, $lead_id = 0, $date_plain = '', $datetime_ctx = array() ) {
		$headers = function_exists( 'wi_mail_default_headers' ) ? wi_mail_default_headers() : array( 'Content-Type: text/html; charset=UTF-8' );
		$subject = isset( $results->email_signup_sbj ) ? $results->email_signup_sbj : '';
		if ( $lead_id > 0 && '' !== $subject ) {
			$wi_field_args = array();
			if ( '' !== $date_plain ) {
				$wi_field_args['date_plain'] = $date_plain;
			}
			if ( is_array( $datetime_ctx ) && ! empty( $datetime_ctx ) ) {
				$wi_field_args['datetime_ctx'] = $datetime_ctx;
			}
			$subject = WebinarignitionManager::webinarignition_replace_email_field_placeholders( $results, $lead_id, $subject, $wi_field_args );
		}
		if (!wp_mail($post['email'], $subject, $emailBody, $headers)) {
			WebinarIgnition_Logs::add("Registration email could not be sent to {$post['email']}", WebinarIgnition_Logs::LIVE_EMAIL);
		} else {
			WebinarIgnition_Logs::add('Registration email has been sent.', $post['id'], WebinarIgnition_Logs::LIVE_EMAIL);
		}
	}
	

	/*
	|--------------------------------------------------------------------------
	| Validate Request
	|--------------------------------------------------------------------------
	*/
	private function webinarignition_is_valid_request() {
		// return $this->secret_key;
		if ( $this->test_mode === true ) {
			return true;
		}

		$paramStrArr = array();
		$paramStr = null;

		foreach ( $this->post_data as $key => $value ) {
			// Ignore if it is encrypted key
			if ( $key == 'verification_code' ) {
				continue;
			}
			if ( ! $key || ! $value ) {
				continue;
			}
			$paramStrArr[] = trim( (string) $value );
		}

		ksort( $paramStrArr, SORT_STRING );
		$paramStr = implode( '|', $paramStrArr );
		$encKey = hash_hmac( 'sha1', $paramStr, trim( $this->secret_key ) );

		return $encKey == $this->post_data['verification_code'];
	}
}
