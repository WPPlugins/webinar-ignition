<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

add_action( 'wp_ajax_webinarignition_get_webinar', 'webinarignition_get_webinar' );

function webinarignition_get_webinar() {

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
		exit;
	}
	$webinar_id = sanitize_text_field( filter_input( INPUT_POST, 'id' ) );
	$webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );

	if ( isset( $webinar->air_html ) ) {
		$webinar->air_html = stripcslashes( $webinar->air_html );
	}

	if ( isset( $webinar->air_btn_copy ) ) {
		$webinar->air_btn_copy = stripcslashes( $webinar->air_btn_copy );
	}

	if ( isset( $webinar->air_tab_copy ) ) {
		$webinar->air_tab_copy = stripcslashes( $webinar->air_tab_copy );
	}

	if ( isset( $webinar->air_btn_url ) ) {
		$webinar->air_btn_url = stripcslashes( $webinar->air_btn_url );
	}

	// #AS-3: any logged-in account can reach this action — the nonce is public on every
	// registration page and there is no role check. Strip the provider secrets and the host's
	// agent conversation before answering; the console reads none of them.
	if ( function_exists( 'wi_strip_private_campaign_fields' ) ) {
		$webinar = wi_strip_private_campaign_fields( $webinar );
	}

	wp_send_json_success(array(
		'webinar' => $webinar,
	));
	wp_die();
}


add_action( 'wp_ajax_webinarignition_save_on_air_settings', 'webinarignition_save_on_air_settings' );
function webinarignition_save_on_air_settings() {
	// Check user capabilities
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
		wp_die();
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
		exit;
	}

	if ( ! isset( $_POST['id'] ) || ! is_numeric( $_POST['id'] ) ) {
		wp_send_json_error( array( 'error' => 'Invalid Webinar ID' ) );
		wp_die();
	}

	$id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : null;
	$optionName = 'webinarignition_campaign_' . $id;
	$option = WebinarignitionManager::webinarignition_get_webinar_data( $id );

	$onairStatus = sanitize_text_field( wp_unslash( $_POST['onair_status'] ) );
	if ( ! in_array( $onairStatus, array( 'on', 'off' ), true ) ) {
		wp_send_json_error( array( __( 'on air message could not be toggled', 'webinar-ignition' ) ) );
		wp_die();
	}

	$option->air_toggle = $onairStatus;

	if ( isset( $_POST['air_html'] ) ) {
		$option->air_html = wp_unslash( $_POST['air_html']) ;
	}

	$option->air_btn_copy   = sanitize_text_field( wp_unslash( $_POST['air_btn_copy'] ) );

	$option->air_tab_copy   = sanitize_text_field( wp_unslash( $_POST['air_tab_copy'] ) );

	$option->air_btn_url    = sanitize_text_field( wp_unslash( $_POST['air_btn_url'] ) );

	$option->air_btn_color  = sanitize_text_field( wp_unslash( $_POST['air_btn_color'] ) );

	update_option( $optionName, $option );

	wp_send_json_success();
	wp_die();
}


add_action( 'wp_ajax_webinarignition_toggle_on_air_message', 'webinarignition_toggle_on_air_message' );
function webinarignition_toggle_on_air_message() {
	// Check user capabilities
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
		wp_die();
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
		exit;
	}

	if ( ! isset( $_POST['id'] ) || ! is_numeric( $_POST['id'] ) ) {
		wp_send_json_error( array( 'error' => __( 'Invalid Webinar ID', 'webinar-ignition' ) ) );
		wp_die();
	}

	$webinar_id = sanitize_text_field( wp_unslash( $_POST['id'] ) );
	$optionName = 'webinarignition_campaign_' . $webinar_id;
	$option = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );

	if ( ! isset( $_POST['onair_status'] ) ) {
		wp_send_json_error( array( __( 'on air status is required', 'webinar-ignition' ) ) );
		wp_die();
	}

	$onairStatus = sanitize_text_field( wp_unslash( $_POST['onair_status'] ) );
	if ( ! in_array( $onairStatus, array( 'on', 'off' ), true ) ) {
		wp_send_json_error( array( __( 'on air message could not be toggled', 'webinar-ignition' ) ) );
		wp_die();
	}

	$option->air_toggle = $onairStatus;
	update_option( $optionName, $option );

	wp_send_json_success();
	wp_die();
}

add_action( 'wp_ajax_webinarignition_get_leads', 'webinarignition_get_leads' );

function webinarignition_get_leads() {
	// Check user capabilities
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_send_json_error( [ 'message' => 'Insufficient permissions' ], 403 );
		wp_die();
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
		wp_send_json_error( [ 'message' => 'Invalid security token' ], 403 );
		exit;
	}

	global $wpdb;

	// Only get the required values from INPUT_POST
	$webinar_id = isset( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : null;
	$webinar_type = isset( $_POST['webinar_type'] ) ? sanitize_text_field( wp_unslash( $_POST['webinar_type'] ) ) : null;
	$search_for = isset( $_POST['search_for'] ) ? sanitize_text_field( wp_unslash( $_POST['search_for'] ) ) : null;
	$limit = isset( $_POST['limit'] ) ? sanitize_text_field( wp_unslash( $_POST['limit'] ) ) : null;
	$offset = isset( $_POST['offset'] ) ? sanitize_text_field( wp_unslash( $_POST['offset'] ) ) : null;

	if ( ! isset( $webinar_id ) || ! is_numeric( $webinar_id ) ) {
		wp_send_json_error( array( 'error' => __( 'Invalid Webinar ID', 'webinar-ignition' ) ) );
	}

	if ( ! isset( $webinar_type ) || ! in_array( $webinar_type, array( 'evergreen', 'live' ), true ) ) {
		wp_send_json_error( array( 'error' => __( 'Invalid Webinar Type', 'webinar-ignition' ) ) );
	}

	$table_db_name = 'evergreen' === $webinar_type ? $wpdb->prefix . 'webinarignition_leads_evergreen' : $wpdb->prefix . 'webinarignition_leads';

	if ( ! empty( $search_for ) ) {
		if ( ! empty( $search_for ) ) {
			$leads = $wpdb->get_results( $wpdb->prepare( " SELECT * FROM {$table_db_name} WHERE app_id = %d AND email_bounced = 0 AND ( `name` LIKE %s OR `email` LIKE  %s ) LIMIT %d OFFSET %d",
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				$limit,
				$offset
			), OBJECT );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}else{
			$leads = $wpdb->get_results($wpdb->prepare( "SELECT *	FROM {$table_db_name} WHERE app_id = %d AND email_bounced = 0 LIMIT %d OFFSET %d" ,
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				$limit,
				$offset
			), OBJECT );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$totalQueryLeads = $wpdb->get_var(
			$wpdb->prepare(
				"
                  SELECT COUNT(*)
                  FROM {$table_db_name}
                  WHERE app_id = %d AND email_bounced = 0
                  AND `email` LIKE %s
                ",
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%'
			)
		);

	} else {
		if ( ! empty( $search_for ) ) {
			$leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %d AND email_bounced = 0 AND ( `name` LIKE %s OR `email` LIKE  %s ) LIMIT %d OFFSET %d",
				$webinar_id,
				$limit,
				$offset
			), OBJECT );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}else{
			$leads = $wpdb->get_results( $wpdb->prepare("SELECT * FROM {$table_db_name} WHERE app_id = %d AND email_bounced = 0 LIMIT %d OFFSET %d",
				$webinar_id,
				$limit,
				$offset
			), OBJECT );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}//end if


	// Sanitize input values
	$app_id = intval($webinar_id); // Assuming $webinar_id is an integer

	// Prepare and execute queries
		$totalLeads = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND email_bounced = 0",
			$app_id
		)
	);

	$totalQueryLeads = isset($totalQueryLeads) ? $totalQueryLeads : $totalLeads;

	$totalAttendedEvent = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND `event` = %s",
			$app_id,
			'Yes'
		)
	);

	$totalAttendedReplay = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND `replay` = %s",
			$app_id,
			'Yes'
		)
	);

	$totalOrdered = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND `trk2` = %s",
			$app_id,
			'Yes'
		)
	);
	$data = array(
		'leads'                     => $leads,
		'total_leads'               => $totalLeads,
		'total_query_leads'         => $totalQueryLeads,
		'total_attended_event'      => $totalAttendedEvent,
		'total_attended_replay'     => $totalAttendedReplay,
		'total_ordered'             => $totalOrdered,
		'number_of_pages'           => ceil( $totalQueryLeads / $limit ),
	);

	wp_send_json_success( $data );
}


add_action( 'wp_ajax_webinarignition_get_questions', 'webinarignition_get_questions' );
add_action( 'wp_ajax_nopriv_webinarignition_get_questions', 'webinarignition_get_questions');

function webinarignition_get_questions() {

	check_ajax_referer( 'webinarignition_ajax_nonce', 'security', false );

	global $wpdb;

	// Only get the required values from INPUT_POST
	$webinar_id = isset($_POST['id']) ? sanitize_text_field($_POST['id']) : null;
	$search_for = isset($_POST['search_for']) ? sanitize_text_field($_POST['search_for']) : null;
	$limit = isset( $_POST['limit'] ) ? max( 1, absint( $_POST['limit'] ) ) : 1000;
	$offset = isset( $_POST['offset'] ) ? max( 0, absint( $_POST['offset'] ) ) : 0;

	if ( ! isset( $webinar_id ) || ! is_numeric( $webinar_id ) ) {
		wp_send_json_error( array( 'error' => 'Invalid Webinar ID' ) );
	}

	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! ( function_exists( 'webinarignition_ajax_current_user_can_live_console' ) && webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions' ), 403 );
		exit;
	}

	$table_db_name = WebinarignitionQA::webinarignition_get_table();

	if ( ! empty( $search_for ) ) {
		
		if ( ! empty( $search_for ) ) {
			$questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %d  AND `email` LIKE %s LIMIT %d OFFSET %d",
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				$limit,
				$offset
			), OBJECT_K );

		}else{
			$questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %d LIMIT %d OFFSET %d",
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%',
				$limit,
				$offset
			), OBJECT_K );
		}
		$totalQueryQuestions = $wpdb->get_var(
			$wpdb->prepare(
				"
                  SELECT COUNT(*)
                  FROM {$table_db_name}
                  WHERE app_id = %d
                  AND `email` LIKE %s
                  AND `status` IN ('live', 'done')
                ",
				$webinar_id,
				'%%' . $wpdb->esc_like( $search_for ) . '%%'
			)
		);
	} else {
		if ( ! empty( $search_for ) ) {
			$questions = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %d  AND `email` LIKE %s ",
				$webinar_id,
				$limit,
				$offset
			), OBJECT_K );
		}else{
			$questions = $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$table_db_name} WHERE app_id = %d AND status NOT IN ('deleted', 'answer') AND (type IS NULL OR type = '' OR type = 'question') ORDER BY ID DESC LIMIT %d OFFSET %d",
				$webinar_id,
				$limit,
				$offset
			), OBJECT_K );
		}
	}//end if

	if ( ! is_array( $questions ) ) {
		$questions = array();
	}
	$questions              = array_reverse( $questions );
	if ( function_exists( 'wi_console_question_attendee_display_name' ) && ! empty( $questions ) ) {
		foreach ( $questions as $wi_q_row ) {
			$wi_q_row->name = wi_console_question_attendee_display_name( $wi_q_row, $webinar_data );
		}
	}
	$active_questions       = '';
	$current_user_id        = get_current_user_id();

	foreach ( $questions as $questionsActive ) {

		if ( 'live' === $questionsActive->status ) {

			$wi_q_minutes_cb = function_exists( 'wi_question_minutes_into_webinar_display' )
				? wi_question_minutes_into_webinar_display( $questionsActive, $webinar_data )
				: '';
			$wi_q_minutes_suffix = ( '' !== $wi_q_minutes_cb && is_numeric( $wi_q_minutes_cb ) )
				? ' (' . esc_html( $wi_q_minutes_cb ) . ' ' . esc_html__( 'minutes into the webinar)', 'webinar-ignition' )
				: '';

			$deleteQuestionHtml = ('true' !== (string) ( $_POST['is_support'] ?? '' )) ? "<div class='questionBlockIcons qbi-remove' qaID='" . $questionsActive->ID . "'><i class='icon-remove icon-large' data-toggle='tooltip' data-placement='top' title='Delete question'></i></div>" : '';
$answerAttendeeHtml = ( empty( $questionsActive->attr4 ) || $questionsActive->attr2 == $current_user_id ) ? "<div class='questionBlockIcons qbi-reply'><a class='answerAttendee' data-toggle='tooltip' data-placement='top' title='" . esc_attr__( 'Respond to attendee question', 'webinar-ignition' ) . "' data-questionid='" . esc_attr( $questionsActive->ID ) . "' data-attendee-email='" . esc_attr( $questionsActive->email ) . "' data-attendee-name='" . esc_attr( $questionsActive->name ) . "'><i class='icon-comments icon-large'></i></a></div>" : '';
			$hold_responder_name = wi_get_wp_user_public_display_name( $questionsActive->attr2, $questionsActive->attr5 );
			$message            = ( 'hold' === $questionsActive->attr4 && ! empty( $questionsActive->attr5 ) && $questionsActive->attr2 === $current_user_id ) ? __( "You're answering this question...", 'webinar-ignition' ) : $hold_responder_name . ' ' . __( 'is answering this question...', 'webinar-ignition' );
			$questionOnHoldHtml = ( 'hold' === $questionsActive->attr4 && ! empty( $questionsActive->attr5 ) ) ? '<span class="questionOnHold green bold"> ' . $message . '</span>' : '';

			$wi_show_q_email_cb = ! function_exists( 'wi_qa_is_synthetic_attendee_email' ) || ! wi_qa_is_synthetic_attendee_email( $questionsActive->email );
			$wi_q_email_html_cb = $wi_show_q_email_cb ? " - <span data-toggle='tooltip' data-placement='top' title='Search leads table' class='radius secondary label qa-lead-search'>" . esc_html( $questionsActive->email ) . '</span>' : '';
			$active_questions .= "<!-- QUESTION BLOCK -->
                                        <div class='questionBlockWrapper questionBlockWrapperActive' qa_lead='" . $questionsActive->ID . "' id='QA-BLOCK-" . $questionsActive->ID . "' >
                                                <div class='questionBlockQuestion'>
                                                <span class='questionTimestamp'> " . $questionsActive->created . $wi_q_minutes_suffix . " </span>
                                                    <p style='padding: 10px; background-color: #eee; width: 100%;border-radius: 7px;'>
                                                        <span class='questionBlockText' >" . $questionsActive->question . "</span>
                                                        <span class='questionBlockAuthor' >
                                                            " . esc_html( $questionsActive->name ) . $wi_q_email_html_cb . '
                                                        </span>
                                                    </p>
                                                            ' . $questionOnHoldHtml . "   
                                                </div>
                                                <div class='questionActions'>
                                                            " . $deleteQuestionHtml . '
                                                             ' . $answerAttendeeHtml . "   
                                                        <br clear='left' />
                                                </div>
                                                <br clear='all' />
                                        </div>
                    <!-- END OF QUESTION BLOCK -->";

		}//end if
	}//end foreach

	$answered_questions       = '';

	$questionsDone = array();

	foreach ( $questions as $question ) {
		if ( 'done' === $question->status ) {
			$questionsDone[] = $question;
		}
	}

	if ( ! empty( $questionsDone ) ) {
		usort(
			$questionsDone,
			function( $a, $b ) {
				return (int) $b->ID - (int) $a->ID;
			}
		);
	}

	foreach ( $questionsDone as $question ) {
		$is_support = ('true' === (string) ( $_POST['is_support'] ?? '' ));
		$questionDone = $question;

		ob_start();
		include WEBINARIGNITION_PATH . 'inc/lp/console/partials/answeredQuestion.php';
		$answered_questions .= ob_get_clean();
	}

	$totalActiveQuestions = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND `status` = %s",
			intval($webinar_id),
			'live'
		)
	);

	$totalDoneQuestions = $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND `status` = %s",
			intval($webinar_id),
			'done'
		)
	);

	$totalQuestions = (int) $totalActiveQuestions + (int) $totalDoneQuestions;

	$totalQueryQuestions = isset( $totalQueryQuestions ) ? $totalQueryQuestions : $totalQuestions;
	$wi_chat_status = function_exists( 'wi_get_live_chat_status_display' )
		? wi_get_live_chat_status_display( $webinar_data )
		: array(
			'state' => 'off',
			'label' => __( 'Chat: Off', 'webinar-ignition' ),
			'tip'   => '',
			'bg'    => 'rgba(158,158,158,0.55)',
		);
	$data = array(
		'chat_status'                   => $wi_chat_status,
		'active_questions'              => $active_questions,
		'answered_questions'            => $answered_questions,
		'total_questions'               => $totalQuestions,
		'total_query_questions'         => $totalQueryQuestions,
		'total_active_questions'        => $totalActiveQuestions,
		'total_done_questions'          => $totalDoneQuestions,
		'number_of_pages'               => $limit > 0 ? (int) ceil( $totalQueryQuestions / $limit ) : 0,
	);

	wp_send_json_success( $data );
}

add_action( 'wp_ajax_webinarignition_get_users_online', 'webinarignition_get_users_online' );

function webinarignition_get_users_online() {

	// E-033: the console already sends this key (inc/lp/console/assets/js/app.js
	// sends window.wiRegJS.ajax_nonce as "security"), so arming it costs no caller.
	check_ajax_referer( 'webinarignition_ajax_nonce', 'security' );

	$post_input                 = $_POST;
	$post_input['webinar_id']   = isset( $post_input['webinar_id'] ) ? sanitize_text_field( $post_input['webinar_id'] ) : null;
	$webinar_id = sanitize_text_field( $post_input['webinar_id'] );

	// E-033: NOT manage_options here. The live console is opened by support staff
	// and co-presenters through their own token (inc/wi-frontend-functions.php
	// 5529/5532), so a raw admin check would take their online counter away. This
	// is the same gate the five sibling console handlers already use.
	$wi_online_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
	if ( ! ( function_exists( 'webinarignition_ajax_current_user_can_live_console' ) && webinarignition_ajax_current_user_can_live_console( $wi_online_webinar ) ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}
	$webinar_type = isset( $post_input['webinar_type'] ) ? sanitize_text_field( $post_input['webinar_type'] ): '' ;

	global $wpdb;
	$table_db_name = $wpdb->prefix . 'webinarignition_users_online';
	// Purge everyone who has not ticked presence in the SAME 60 s window the room counter and the
	// REST route use (wi_get_webinar_users_online_count(), inc/wi-node-push.php). The window must
	// stay ABOVE the client's write interval: the room ticks presence at most every 25-30 s
	// (callback.php:>=25 s server throttle, a312.js presencePollIntervalMs=30000) and the room reads
	// every 15 s. A 10 s purge here therefore deleted live attendees that had simply not written yet:
	// the counter fell back to 0 for ~15 of every 25 seconds. Measured on live 2026-10-08:
	// wi_get_webinar_users_online_count()=60 s vs this handler=10 s on the same table.
	$currentTime = gmdate( 'Y-m-d H:i:s' );
	$currentTime = strtotime( $currentTime );
	$online_cutoff = gmdate( 'Y-m-d H:i:s', strtotime( '-60 seconds', $currentTime ) );
	$online_cutoff = esc_sql( $online_cutoff ); // properly formatted datetime string
	$webinar_id = intval($webinar_id); // Assuming $webinar_id is an integer

	// Prepare and execute queries
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$table_db_name}` WHERE dt < %s",
			$online_cutoff
		)
	);

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$table_db_name}` WHERE lead_id IS NULL OR lead_id = 0 OR lead_id = '0'"
		)
	);

	// Count All: the visitors list keeps every row, but the headline count comes from the ONE
	// shared function so the console, the room (REST /wi/v1/presence) and the socket all read the
	// same number (same 60 s window, same DISTINCT lead_id rule).
	$attendees = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT lead_id FROM `{$table_db_name}` WHERE app_id = %d",
			$webinar_id
		),
		ARRAY_A
	);

	$count = function_exists( 'wi_get_webinar_users_online_count' )
		? (int) wi_get_webinar_users_online_count( $webinar_id )
		: count( $attendees );
	$leads = array();

	if ('live' === $webinar_type) {
		$table_db_name = $wpdb->prefix . 'webinarignition_leads';
	} else {
		$table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
	}

	// Escape the table name again for dynamic table names
	$table_db_name = esc_sql($table_db_name);

	$leads = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT ID, email FROM `{$table_db_name}` WHERE app_id = %d",
			$webinar_id
		),
		ARRAY_A
	);

	wp_send_json(wp_json_encode(array(
		'count' => $count,
		'visitors' => $attendees,
		'webinar_id' => $webinar_id,
		'webinar_type' => $webinar_type,
		'leads' => $leads,
	)));
}

/**
 * Teilnehmer-Zentrale: eine Seite der Registranten-Liste.
 *
 * Filter, Sortierung und Nachladen laufen in SQL (inc/wi-console-leads.php); der
 * Browser bekommt nur die Zeilen, die er gerade zeigt. Dieselbe Funktion rendert
 * die Zeilen wie lead.php, damit Erstseite und Nachladen nie auseinanderlaufen.
 *
 * Rechte wie bei webinarignition_get_users_online: die Live-Konsole wird auch von
 * Support und Co-Presentern ueber ihren eigenen Token geoeffnet, ein roher
 * manage_options-Check wuerde ihnen die Liste nehmen.
 */
add_action( 'wp_ajax_webinarignition_console_leads', 'webinarignition_console_leads' );

function webinarignition_console_leads() {
	check_ajax_referer( 'webinarignition_ajax_nonce', 'security' );

	$webinar_id   = isset( $_POST['webinar_id'] ) ? absint( $_POST['webinar_id'] ) : 0;
	$webinar_data = $webinar_id ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : false;

	if ( empty( $webinar_data ) || ! ( function_exists( 'webinarignition_ajax_current_user_can_live_console' ) && webinarignition_ajax_current_user_can_live_console( $webinar_data ) ) ) {
		wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
	}

	if ( ! function_exists( 'wi_console_leads_page' ) || ! function_exists( 'wi_console_leads_rows_html' ) ) {
		wp_send_json_error( array( 'message' => 'Not available' ), 500 );
	}

	// admin-ajax is an admin request, so the frontend stack is not loaded there — and with it
	// neither wi_fa3_icon(), which the row markup renders. Without this the second page dies
	// with "Call to undefined function wi_fa3_icon". Same include inc/callback2.php already does
	// for a function that lives in the same file.
	if ( ! function_exists( 'wi_fa3_icon' ) ) {
		$wi_leads_frontend_file = WEBINARIGNITION_PATH . 'inc/wi-frontend-functions.php';
		if ( is_readable( $wi_leads_frontend_file ) ) {
			include_once $wi_leads_frontend_file;
		}
	}

	$raw = array(
		'sort'   => isset( $_POST['sort'] ) ? sanitize_text_field( wp_unslash( $_POST['sort'] ) ) : '',
		'dir'    => isset( $_POST['dir'] ) ? sanitize_text_field( wp_unslash( $_POST['dir'] ) ) : '',
		'filter' => isset( $_POST['filter'] ) ? sanitize_text_field( wp_unslash( $_POST['filter'] ) ) : '',
		'q'      => isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '',
		'utm'    => isset( $_POST['utm'] ) ? (array) wp_unslash( $_POST['utm'] ) : array(),
		'limit'  => isset( $_POST['limit'] ) ? absint( $_POST['limit'] ) : 10,
		'offset' => isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0,
		'all'    => ! empty( $_POST['all'] ),
	);

	$args = wi_console_leads_args( $raw );
	$page = wi_console_leads_page( $webinar_data, $args );

	$loaded = ! empty( $args['all'] ) ? count( $page['rows'] ) : ( (int) $args['offset'] + count( $page['rows'] ) );

	wp_send_json_success(
		array(
			'html'     => wi_console_leads_rows_html( $page['rows'], $webinar_data ),
			'total'    => (int) $page['total'],
			'loaded'   => $loaded,
			'has_more' => $loaded < (int) $page['total'],
			'all'      => ! empty( $args['all'] ),
			'filter'   => $args['filter'],
			'sort'     => $args['sort'],
			'dir'      => $args['dir'],
			'q'        => $args['q'],
			'utm'      => $args['utm'],
		)
	);
}
