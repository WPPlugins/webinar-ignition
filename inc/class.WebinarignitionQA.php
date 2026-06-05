<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
class WebinarignitionQA {
	private static $table_name = 'webinarignition_questions';

	public static function webinarignition_get_table() {
		global $wpdb;

		$table_db_name = $wpdb->prefix . 'webinarignition_questions';


		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_db_name ) ) ) !== $table_db_name ) {
			$table_db_name = $wpdb->prefix . 'webinarignition_questions_new';
		}

		return $table_db_name;
	}

	public static function webinarignition_get_chat_messages( $app_id, $email = null, $status = null, $where = '', $lead_hash = '' ) {
		global $wpdb;
		$table = self::webinarignition_get_table();

		// Start with the basic query
		$sql = "";

		// Array to hold the values to prepare
		$query_values = [$app_id];

		$lead_hash = strtolower( trim( (string) $lead_hash ) );
		$wi_hash_ok = function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lead_hash );

		// Check if $email is provided and not empty
		if ( ! empty( $email ) || $wi_hash_ok ) {
			if ( $wi_hash_ok ) {
				$wi_qa_wd = class_exists( 'WebinarignitionManager' )
					? WebinarignitionManager::webinarignition_get_webinar_data( $app_id )
					: null;
				$wi_identity = function_exists( 'wi_qa_chat_identity_where_sql' )
					? wi_qa_chat_identity_where_sql( $lead_hash, $wi_qa_wd )
					: array( 'sql' => ' AND attr1 = %s AND email = %s', 'values' => array( $lead_hash, function_exists( 'wi_qa_synthetic_email_for_lid_hash' ) ? wi_qa_synthetic_email_for_lid_hash( $lead_hash ) : '' ) );
				$query_values = array_merge( $query_values, $wi_identity['values'] );
				$wi_identity_sql = $wi_identity['sql'];
			} else {
				$query_values[] = $email;
				$wi_identity_sql = ' AND email = %s';
			}
			if (!empty($where)) {
				$chat_messages = $wpdb->get_results($wpdb->prepare("SELECT ID, name, email, question, status, created, type, parent_id, answer_text, attr1, attr2, attr3, attr5 FROM {$table} WHERE app_id = %d {$where}{$wi_identity_sql} ORDER BY ID ASC", $query_values), ARRAY_A);// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}else{
				$chat_messages = $wpdb->get_results($wpdb->prepare("SELECT ID, name, email, question, status, created, type, parent_id, answer_text, attr1, attr2, attr3, attr5 FROM {$table} WHERE app_id = %d{$wi_identity_sql} ORDER BY ID ASC", $query_values), ARRAY_A);// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}else{
			if (!empty($where)) {
				$chat_messages = $wpdb->get_results($wpdb->prepare("SELECT ID, name, email, question, status, created, type, parent_id, answer_text, attr1, attr2, attr3, attr5 FROM {$table} WHERE app_id = %d {$where} ORDER BY ID ASC", $query_values), ARRAY_A);// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}else{
				$chat_messages = $wpdb->get_results($wpdb->prepare("SELECT ID, name, email, question, status, created, type, parent_id, answer_text, attr1, attr2, attr3, attr5 FROM {$table} WHERE app_id = %d ORDER BY ID ASC", $query_values), ARRAY_A);// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		if ( empty( $chat_messages ) ) {
			return array();
		}

		$wi_qa_webinar_data = null;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$wi_qa_webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
		}

		foreach ( $chat_messages as $i => $chat_message ) {
			$type = 'outgoing';

			if ( ! empty( $chat_message['type'] ) && 'answer' === $chat_message['type'] && ! empty( $chat_message['answer_text'] ) ) {
				$type = 'incoming';
				$chat_messages[ $i ]['question'] = $chat_message['answer_text'];

				$author = wi_resolve_qa_answer_author( $chat_message );
				if ( '' === $author ) {
					$author = __( 'Webinar Support', 'webinar-ignition' );
				}

				$chat_messages[ $i ]['author'] = $author;
			} elseif ( function_exists( 'wi_console_question_attendee_display_name' ) && is_object( $wi_qa_webinar_data ) ) {
				$wi_q_row = (object) $chat_message;
				$wi_q_name = wi_console_question_attendee_display_name( $wi_q_row, $wi_qa_webinar_data );
				if ( '' !== $wi_q_name ) {
					$chat_messages[ $i ]['author'] = $wi_q_name;
				}
			}

			$chat_messages[ $i ]['question'] = wpautop( $chat_messages[ $i ]['question'] );
			$chat_messages[ $i ]['question'] = strip_tags( $chat_messages[ $i ]['question'], '<h1><h2><h3><h4><h5><h6><p><a><span><ul><ol><li><br><strong><b>' );

			$chat_messages[ $i ]['type'] = $type;
			if ( ! empty( $chat_message['created'] ) ) {
				$wi_created_local = date_create( (string) $chat_message['created'], wp_timezone() );
				if ( $wi_created_local instanceof DateTime ) {
					$wi_created_local->setTimezone( new DateTimeZone( 'UTC' ) );
					$chat_messages[ $i ]['created_utc'] = $wi_created_local->format( 'c' );
				}
			}

		}//end foreach

		return $chat_messages;
	}

	public static function webinarigntion_get_question( $id ) {
		global $wpdb;
		$table = self::webinarignition_get_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE ID = %d", $id ), ARRAY_A );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function webinarignition_get_question_answers( $id ) {
		global $wpdb;
		$table = self::webinarignition_get_table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE parent_id = %d", $id ), ARRAY_A );// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function webinarignition_create_question( $data ) {
		global $wpdb;
		$table = self::webinarignition_get_table();

		if ( ! empty( $data['ID'] ) ) {
			$ID = $data['ID'];
			unset( $data['ID'] );
			$wpdb->update( 
				$table, 
				$data, 
				array( 'ID' => $ID ),
				array_fill( 0, count( $data ), '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert( 
				$table, 
				$data,
				array_fill(0, count($data), '%s')
			);
			$ID = $wpdb->insert_id;
		}

		return $ID;
	}

	public static function webinarignition_delete_answers( $question_id ) {
		$answers = self::webinarignition_get_question_answers( $question_id );

		if ( ! empty( $answers ) ) {
			foreach ( $answers as $answer ) {
				$data = array(
					'ID' => $answer['ID'],
					'status' => 'deleted',
				);

				self::webinarignition_create_question( $data );
			}
		}

		return true;
	}
}
