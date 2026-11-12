<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
class WebinarignitionAjax {
    public static function webinarignition_add_lead_check_secure() {
        if ( !isset( $_POST['security'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( array(
                'message' => 'Invalid nonce',
            ) );
            wp_die();
            // terminate the script if nonce is invalid
        }
        $app_id = ( isset( $_POST['id'] ) ? sanitize_text_field( $_POST['id'] ) : null );
        $email = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : null );
        if ( empty( $email ) || empty( $app_id ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
        if ( empty( $webinar_data ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $user = get_user_by( 'email', $email );
        if ( !WebinarignitionPowerups::webinarignition_is_secure_access_enabled( $webinar_data ) ) {
            self::webinarignition_success_response( array(
                'message' => __( 'Success', 'webinar-ignition' ) . ': ' . __( 'Great lets register.', 'webinar-ignition' ),
            ) );
        }
        $secure_access_webinar_blacklisted = array();
        $secure_access_webinar_whitelisted = array();
        if ( !empty( $webinar_data->secure_access_webinar_blacklisted ) ) {
            $secure_access_webinar_blacklisted = explode( ',', $webinar_data->secure_access_webinar_blacklisted );
        }
        if ( !empty( $secure_access_webinar_blacklisted ) ) {
            foreach ( $secure_access_webinar_blacklisted as $blacklisted ) {
                $blacklisted = trim( $blacklisted );
                // #case-insensitive (2026-09-13): an email address is the same address no
                // matter how it is cased. The host writes "John@Example.com", the
                // participant types "john@example.com" — with a case-sensitive strpos the
                // blacklist missed it. Compare case-insensitively (stripos); the stored
                // original value is never changed by this.
                // An empty entry (a stray comma in the list) is skipped: strpos/stripos on
                // an empty needle matches EVERY address and would otherwise lock out (or
                // wrongly admit) everyone.
                if ( '' === $blacklisted ) {
                    continue;
                }
                if ( false !== stripos( $email, $blacklisted ) ) {
                    self::error_response( array(
                        'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'You are not authorized to register for the event.', 'webinar-ignition' ),
                    ) );
                }
            }
        }
        $is_whitelisted = true;
        if ( !empty( $webinar_data->secure_access_webinar_whitelisted ) ) {
            $is_whitelisted = false;
            $secure_access_webinar_whitelisted = explode( ',', $webinar_data->secure_access_webinar_whitelisted );
        }
        if ( !empty( $secure_access_webinar_whitelisted ) ) {
            foreach ( $secure_access_webinar_whitelisted as $whitelisted ) {
                $whitelisted = trim( $whitelisted );
                // Same case-insensitive rule as the blacklist above. An empty entry is
                // skipped for the same reason: it would match every address and silently
                // turn the whitelist into "everyone is allowed".
                if ( '' === $whitelisted ) {
                    continue;
                }
                if ( false !== stripos( $email, $whitelisted ) ) {
                    $is_whitelisted = true;
                    break;
                }
            }
        }
        if ( empty( $is_whitelisted ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'You are not authorized to register for the event.', 'webinar-ignition' ),
            ) );
        }
        self::webinarignition_success_response( array(
            'message' => __( 'Success', 'webinar-ignition' ) . ': ' . __( 'Great lets register.', 'webinar-ignition' ),
        ) );
    }

    public static function webinarignition_register_support() {
        $nonce = ( isset( $_POST['security'] ) ? $_POST['security'] : $_POST['nonce'] ?? '' );
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'webinarignition_ajax_nonce' ) && !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        $data = self::webinarignition_get_form_data();
        if ( empty( $data['app_id'] ) || empty( $data['support_stuff_url'] ) && empty( $data['host_presenters_url'] ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $app_id = sanitize_text_field( $data['app_id'] );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
        if ( empty( $webinar_data ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $host_presenters_url = sanitize_text_field( $data['host_presenters_url'] );
        $support_stuff_url = sanitize_text_field( $data['support_stuff_url'] );
        if ( !empty( $host_presenters_url ) && !empty( $support_stuff_url ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        if ( !empty( $host_presenters_url ) ) {
            if ( empty( $webinar_data->host_presenters_url ) || !hash_equals( (string) $webinar_data->host_presenters_url, (string) $host_presenters_url ) ) {
                self::error_response( array(
                    'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
                ) );
            }
        } elseif ( empty( $webinar_data->support_stuff_url ) || !hash_equals( (string) $webinar_data->support_stuff_url, (string) $support_stuff_url ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        unset($data['app_id']);
        unset($data['host_presenters_url']);
        unset($data['support_stuff_url']);
        $errors = array();
        foreach ( $data as $field => $value ) {
            if ( empty( $value ) ) {
                $errors[$field] = __( 'Field required', 'webinar-ignition' );
            } elseif ( 'email' === $field && empty( filter_var( $value, FILTER_VALIDATE_EMAIL ) ) ) {
                $errors[$field] = __( 'Wrong email', 'webinar-ignition' );
            } else {
                if ( 'email' === $field ) {
                    $value = filter_var( $value, FILTER_VALIDATE_EMAIL );
                } else {
                    $value = sanitize_text_field( $value );
                }
                $data[$field] = $value;
            }
        }
        if ( !empty( $errors ) ) {
            self::error_response( array(
                'errors' => $errors,
            ) );
        }
        $_wi_support_token = WebinarignitionManager::webinarignition_register_support(
            $app_id,
            $data,
            $host_presenters_url,
            $support_stuff_url
        );
        if ( empty( $_wi_support_token ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!', 'webinar-ignition' ),
            ) );
        }
        self::webinarignition_success_response( array(
            'data' => $data,
        ) );
    }

    public static function webinarignition_submit_chat_question() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Invalid security token.', 'webinar-ignition' ),
            ) );
        }
        $app_id = ( isset( $_POST['app_id'] ) ? sanitize_text_field( $_POST['app_id'] ) : null );
        $name = ( isset( $_POST['name'] ) ? sanitize_text_field( $_POST['name'] ) : null );
        $email = ( isset( $_POST['email'] ) ? sanitize_text_field( $_POST['email'] ) : null );
        $question = ( isset( $_POST['question'] ) ? htmlspecialchars( $_POST['question'], ENT_QUOTES, 'UTF-8' ) : null );
        $webinarTime = ( isset( $_POST['webinarTime'] ) ? sanitize_text_field( $_POST['webinarTime'] ) : null );
        $is_first_question = ( isset( $_POST['is_first_question'] ) ? $_POST['is_first_question'] : null );
        // last_message must be numeric only — it is interpolated into SQL in webinarignition_get_chat_messages().
        $last_message = ( isset( $_POST['last_message'] ) ? absint( wp_unslash( $_POST['last_message'] ) ) : 0 );
        $lead = ( isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( $_POST['lead'] ) ) : '' );
        if ( empty( $app_id ) || empty( $question ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
        if ( empty( $webinar_data ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null );
        if ( is_object( $wi_host_preview_lead ) && !empty( $wi_host_preview_lead->email ) && is_email( $wi_host_preview_lead->email ) ) {
            $email = sanitize_email( (string) $wi_host_preview_lead->email );
            if ( (empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name) && !empty( $wi_host_preview_lead->name ) ) {
                $name = sanitize_text_field( (string) $wi_host_preview_lead->name );
            }
        }
        // Stufe B FUND 3 (2026-10-02): a personal registration link ALWAYS carries a 40-hex hash
        // (?lid=<sha1>); a raw numeric lead id is NEVER a valid participant link. Without this gate
        // an anonymous guest could POST lead=<numeric id>, the raw lead lookup below returned that
        // stranger's real e-mail, and the chat filter then handed the guest the stranger's chat
        // rows. Identity resolution in this Q&A path therefore accepts ONLY a hash-valid lid.
        // Host preview already arrived above via wi_live_room_host_identity().
        $wi_lead_identity_lid = ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lead ) ? strtolower( trim( (string) $lead ) ) : '' );
        if ( ('' === $email || !is_email( $email )) && function_exists( 'wi_qa_participant_lid_from_request' ) && function_exists( 'wi_qa_chat_storage_email_for_lead' ) && !is_object( $wi_host_preview_lead ) ) {
            $wi_submit_lid = wi_qa_participant_lid_from_request( $lead );
            if ( '' !== $wi_submit_lid ) {
                $wi_submit_lead = null;
                if ( function_exists( 'wi_resolve_participant_lead' ) ) {
                    $wi_submit_lead = wi_resolve_participant_lead( $wi_submit_lid, $webinar_data, true );
                }
                $email = wi_qa_chat_storage_email_for_lead( $wi_submit_lid, $wi_submit_lead, $webinar_data );
            }
        }
        $wi_is_host_qa = function_exists( 'wi_chat_qa_host_should_load_all_messages' ) && wi_chat_qa_host_should_load_all_messages();
        if ( ('' === $email || !is_email( $email )) && $wi_is_host_qa ) {
            $wi_host_user = wp_get_current_user();
            if ( $wi_host_user && !empty( $wi_host_user->user_email ) && is_email( $wi_host_user->user_email ) ) {
                $email = sanitize_email( (string) $wi_host_user->user_email );
            }
            if ( (empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name) && $wi_host_user && !empty( $wi_host_user->display_name ) ) {
                $name = sanitize_text_field( (string) $wi_host_user->display_name );
            }
        }
        if ( ('' === $email || !is_email( $email )) && '' !== $wi_lead_identity_lid ) {
            // FUND 3: resolve through the ONE guarded resolver; a numeric lead never reaches here.
            $wi_lead_for_email = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $wi_lead_identity_lid, $webinar_data, false ) : (( function_exists( 'webinarignition_get_lead_info' ) ? webinarignition_get_lead_info( $wi_lead_identity_lid, $webinar_data, false ) : null )) );
            if ( is_object( $wi_lead_for_email ) && function_exists( 'wi_lead_resolve_email' ) ) {
                $wi_resolved_email = wi_lead_resolve_email( $wi_lead_for_email, $webinar_data );
                if ( '' !== $wi_resolved_email ) {
                    $email = $wi_resolved_email;
                }
            }
        }
        if ( ('' === $email || !is_email( $email )) && function_exists( 'wi_get_display_participant' ) ) {
            $wi_participant = null;
            if ( isset( $wi_lead_for_email ) && is_object( $wi_lead_for_email ) ) {
                $wi_participant = wi_get_display_participant( $wi_lead_for_email, absint( $app_id ) );
            } elseif ( '' !== $wi_lead_identity_lid ) {
                $wi_lead_for_email = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $wi_lead_identity_lid, $webinar_data, false ) : (( function_exists( 'webinarignition_get_lead_info' ) ? webinarignition_get_lead_info( $wi_lead_identity_lid, $webinar_data, false ) : null )) );
                if ( is_object( $wi_lead_for_email ) ) {
                    $wi_participant = wi_get_display_participant( $wi_lead_for_email, absint( $app_id ) );
                }
            }
            if ( is_object( $wi_participant ) && !empty( $wi_participant->user_email ) && is_email( $wi_participant->user_email ) ) {
                $email = sanitize_email( (string) $wi_participant->user_email );
            }
        }
        if ( empty( $question ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        if ( (empty( $email ) || !is_email( $email ) && (!function_exists( 'wi_qa_is_synthetic_attendee_email' ) || !wi_qa_is_synthetic_attendee_email( $email ))) && '' !== $wi_lead_identity_lid && function_exists( 'wi_resolve_participant_lead' ) ) {
            $wi_qa_attendee = wi_resolve_participant_lead( $wi_lead_identity_lid, $webinar_data, true );
            if ( is_object( $wi_qa_attendee ) && !empty( $wi_qa_attendee->email ) ) {
                $email = sanitize_email( (string) $wi_qa_attendee->email );
                if ( function_exists( 'wi_qa_is_synthetic_attendee_email' ) && wi_qa_is_synthetic_attendee_email( $email ) ) {
                    $email = wi_qa_synthetic_email_for_lid_hash( $lead );
                }
                if ( empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name ) {
                    if ( function_exists( 'wi_lead_regform_display_name' ) && !empty( $wi_qa_attendee->name ) ) {
                        $name = wi_lead_regform_display_name( $wi_qa_attendee, $webinar_data );
                    }
                    if ( empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name ) {
                        $name = __( 'Participant', 'webinar-ignition' );
                    }
                }
            }
        }
        if ( empty( $email ) || !is_email( $email ) && (!function_exists( 'wi_qa_is_synthetic_attendee_email' ) || !wi_qa_is_synthetic_attendee_email( $email )) ) {
            self::error_response( array(
                'message' => __( 'Please open the webinar from your personal registration link (check your confirmation email) or register again.', 'webinar-ignition' ),
            ) );
        }
        if ( empty( $name ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        if ( function_exists( 'wi_get_live_room_actor_display_name' ) && function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
            $wi_actor_lead = null;
            if ( isset( $wi_submit_lead ) && is_object( $wi_submit_lead ) ) {
                $wi_actor_lead = $wi_submit_lead;
            } elseif ( '' !== $wi_lead_identity_lid && function_exists( 'wi_resolve_participant_lead' ) ) {
                $wi_actor_lead = wi_resolve_participant_lead( $wi_lead_identity_lid, $webinar_data, true );
            }
            $wi_actor_name = wi_get_live_room_actor_display_name( $webinar_data, $wi_actor_lead );
            if ( '' !== $wi_actor_name && __( 'Guest', 'webinar-ignition' ) !== $wi_actor_name ) {
                $name = $wi_actor_name;
            }
        }
        if ( function_exists( 'wi_lead_regform_display_name' ) ) {
            $wi_submitter_name = '';
            $wi_lead_row = null;
            if ( '' !== $wi_lead_identity_lid && function_exists( 'wi_resolve_participant_lead' ) ) {
                $wi_lead_row = wi_resolve_participant_lead( $wi_lead_identity_lid, $webinar_data, true );
            } elseif ( '' !== $wi_lead_identity_lid && function_exists( 'wi_lead_lookup_canonical' ) ) {
                $wi_lead_row = wi_lead_lookup_canonical( $wi_lead_identity_lid, $webinar_data, true );
            }
            if ( is_object( $wi_lead_row ) ) {
                $wi_submitter_name = wi_lead_regform_display_name( $wi_lead_row, $webinar_data );
            }
            if ( '' === $wi_submitter_name && function_exists( 'wi_console_question_attendee_display_name' ) ) {
                $wi_q_hash = '';
                if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lead ) ) {
                    $wi_q_hash = strtolower( trim( (string) $lead ) );
                } elseif ( is_object( $wi_lead_row ) && !empty( $wi_lead_row->hash_ID ) ) {
                    $wi_q_hash = strtolower( trim( (string) $wi_lead_row->hash_ID ) );
                }
                $wi_q_stub = (object) array(
                    'name'   => $name,
                    'email'  => $email,
                    'app_id' => absint( $app_id ),
                    'attr1'  => $wi_q_hash,
                );
                $wi_submitter_name = wi_console_question_attendee_display_name( $wi_q_stub, $webinar_data );
            }
            if ( '' !== $wi_submitter_name && !(function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls()) ) {
                $name = $wi_submitter_name;
            }
        }
        $data = array(
            'app_id'   => $app_id,
            'name'     => $name,
            'email'    => $email,
            'question' => $question,
            'type'     => 'question',
            'status'   => 'live',
            'created'  => current_time( 'mysql' ),
        );
        if ( function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( $lead ) ) {
            $data['attr1'] = strtolower( trim( (string) $lead ) );
        } elseif ( function_exists( 'wi_host_preview_lid' ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && wi_host_preview_lid() === trim( (string) $lead ) ) {
            $data['attr1'] = wi_host_preview_lid();
        }
        $sanitized_webinar_time = ( function_exists( 'wi_sanitize_question_webinar_time_minutes' ) ? wi_sanitize_question_webinar_time_minutes( $webinarTime ) : null );
        if ( null !== $sanitized_webinar_time ) {
            $data['webinarTime'] = $sanitized_webinar_time;
        }
        $id = WebinarignitionQA::webinarignition_create_question( $data );
        $data['webinar_type'] = ( webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );
        $data['is_first_question'] = $is_first_question;
        do_action( 'webinarignition_question_asked', $data );
        if ( $last_message > 0 ) {
            $chat_messages = WebinarignitionQA::webinarignition_get_chat_messages(
                $app_id,
                $data['email'],
                null,
                sprintf( 'AND ID > %d', $last_message ),
                ( isset( $data['attr1'] ) ? $data['attr1'] : '' )
            );
        } else {
            $chat_messages = WebinarignitionQA::webinarignition_get_chat_messages(
                $app_id,
                $data['email'],
                null,
                '',
                ( isset( $data['attr1'] ) ? $data['attr1'] : '' )
            );
        }
        $chat_messages_deleted = WebinarignitionQA::webinarignition_get_chat_messages(
            $app_id,
            $data['email'],
            null,
            'AND status IN ("deleted")',
            ( isset( $data['attr1'] ) ? $data['attr1'] : '' )
        );
        if ( function_exists( 'wi_node_push_questions_signal' ) ) {
            $extra = array();
            if ( !empty( $data['attr1'] ) && function_exists( 'wi_qa_participant_lead_hash_for_node' ) ) {
                $lead_hash = wi_qa_participant_lead_hash_for_node( $data['attr1'] );
                if ( '' !== $lead_hash ) {
                    $extra['scope'] = 'lead';
                    $extra['lead_hash'] = $lead_hash;
                }
            }
            wi_node_push_questions_signal( $app_id, $extra );
        }
        self::webinarignition_success_response( array(
            'chat_messages'         => $chat_messages,
            'chat_messages_deleted' => $chat_messages_deleted,
        ) );
    }

    public static function webinarignition_load_chat_messages() {
        // ! TODO: Use nonce verification.
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        if ( empty( $_POST['app_id'] ) ) {
            $params = array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
                'reload'  => 0,
            );
            self::error_response( $params );
        }
        $app_id = sanitize_text_field( wp_unslash( $_POST['app_id'] ) );
        $email = ( isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );
        $wi_load_lead = ( isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( $_POST['lead'] ) ) : '' );
        $wi_load_lid = ( function_exists( 'wi_qa_participant_lid_from_request' ) ? wi_qa_participant_lid_from_request( $wi_load_lead ) : '' );
        $wi_load_wd = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
        $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $wi_load_wd ) : null );
        if ( is_object( $wi_host_preview_lead ) && !empty( $wi_host_preview_lead->email ) && is_email( $wi_host_preview_lead->email ) ) {
            $email = sanitize_email( (string) $wi_host_preview_lead->email );
        } elseif ( ('' === $email || !is_email( $email )) && function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
            $wi_host_user = wp_get_current_user();
            if ( $wi_host_user && !empty( $wi_host_user->user_email ) && is_email( $wi_host_user->user_email ) ) {
                $email = sanitize_email( (string) $wi_host_user->user_email );
            }
        }
        $host_all = false;
        if ( !$host_all && !is_object( $wi_host_preview_lead ) && '' !== $wi_load_lid && function_exists( 'wi_qa_chat_storage_email_for_lead' ) ) {
            $wi_load_lead_row = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $wi_load_lid, $wi_load_wd, true ) : null );
            $email = wi_qa_chat_storage_email_for_lead( $wi_load_lid, $wi_load_lead_row, $wi_load_wd );
        }
        if ( !$host_all && '' === $email ) {
            self::webinarignition_success_response( array(
                'chat_messages' => array(),
                'reload'        => 0,
            ) );
        }
        $params = array(
            'chat_messages' => WebinarignitionQA::webinarignition_get_chat_messages(
                $app_id,
                ( $host_all ? null : $email ),
                null,
                ' AND status NOT IN ("deleted")',
                ( $host_all ? '' : $wi_load_lid )
            ),
            'reload'        => 0,
        );
        self::webinarignition_success_response( $params );
    }

    public static function webinarignition_refresh_chat_messages() {
        // ! TODO: Use nonce verification
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        if ( empty( $_POST['app_id'] ) ) {
            $params = array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
                'reload'  => 0,
            );
            self::error_response( $params );
        }
        $app_id = sanitize_text_field( $_POST['app_id'] );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $app_id );
        if ( empty( $webinar_data ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $email = ( isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );
        $wi_refresh_lead = ( isset( $_POST['lead'] ) ? sanitize_text_field( wp_unslash( $_POST['lead'] ) ) : '' );
        $wi_refresh_lid = ( function_exists( 'wi_qa_participant_lid_from_request' ) ? wi_qa_participant_lid_from_request( $wi_refresh_lead ) : '' );
        $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null );
        if ( is_object( $wi_host_preview_lead ) && !empty( $wi_host_preview_lead->email ) && is_email( $wi_host_preview_lead->email ) ) {
            $email = sanitize_email( (string) $wi_host_preview_lead->email );
        } elseif ( ('' === $email || !is_email( $email )) && function_exists( 'wi_current_user_can_live_host_controls' ) && wi_current_user_can_live_host_controls() ) {
            $wi_host_user = wp_get_current_user();
            if ( $wi_host_user && !empty( $wi_host_user->user_email ) && is_email( $wi_host_user->user_email ) ) {
                $email = sanitize_email( (string) $wi_host_user->user_email );
            }
        }
        $host_all = false;
        if ( !$host_all && !is_object( $wi_host_preview_lead ) && '' !== $wi_refresh_lid && function_exists( 'wi_qa_chat_storage_email_for_lead' ) ) {
            $wi_refresh_lead_row = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $wi_refresh_lid, $webinar_data, true ) : null );
            $email = wi_qa_chat_storage_email_for_lead( $wi_refresh_lid, $wi_refresh_lead_row, $webinar_data );
        }
        if ( !$host_all && '' === $email ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        $last_message = ( !empty( $_POST['last_message'] ) ? intval( $_POST['last_message'] ) : 0 );
        // Single combined query: fetch new/active rows (ID > last_message) and any
        // newly-deleted rows in one round-trip. Previously this endpoint hit the
        // questions table twice per poll tick for every viewer (2 queries × every
        // 2s × 600 viewers = 600 queries/sec, all full-scans). The server collapses
        // both result sets in PHP below.
        $all_messages = WebinarignitionQA::webinarignition_get_chat_messages(
            $app_id,
            ( $host_all ? null : $email ),
            null,
            sprintf( 'AND ( ID > %d OR status = "deleted" )', $last_message ),
            ( $host_all ? '' : $wi_refresh_lid )
        );
        $chat_messages = array();
        $chat_messages_deleted = array();
        if ( !empty( $all_messages ) ) {
            foreach ( $all_messages as $msg ) {
                if ( !empty( $msg['status'] ) && 'deleted' === $msg['status'] ) {
                    $chat_messages_deleted[] = $msg;
                } else {
                    $chat_messages[] = $msg;
                }
            }
        }
        self::webinarignition_success_response( array(
            'chat_messages'         => $chat_messages,
            'chat_messages_deleted' => $chat_messages_deleted,
        ) );
    }

    public static function webinarignition_activate_freemius() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [
                'message' => 'Insufficient permissions',
            ], 403 );
            exit;
        }
        $is_active = get_option( 'webinarignition_activate_freemius' );
        if ( !empty( $is_active ) ) {
            delete_option( 'webinarignition_activate_freemius' );
            $message = __( 'Freemius disabled!!', 'webinar-ignition' );
        } else {
            update_option( 'webinarignition_activate_freemius', 1 );
            $message = __( "Here's what's available:", 'webinar-ignition' );
        }
        $params = array(
            'message' => $message,
            'reload'  => 1,
        );
        self::webinarignition_success_response( $params );
    }

    public static function webinarignition_deactivate_freemius() {
        $activate_freemius = get_option( 'webinarignition_activate_freemius' );
        $params = array(
            'message' => __( 'Hooray!!!', 'webinar-ignition' ) . ' ' . __( "Here's what's available:", 'webinar-ignition' ),
            'reload'  => 1,
        );
        self::webinarignition_success_response( $params );
    }

    public static function webinarignition_track_is_live() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        // ! TODO: Use nonce verification.
        if ( empty( sanitize_text_field( $_POST['action'] ) ) || empty( sanitize_text_field( $_POST['cookie'] ) ) || empty( sanitize_text_field( $_POST['page'] ) ) || empty( sanitize_text_field( $_POST['webinar_id'] ) ) || empty( sanitize_text_field( $_POST['webinar_type'] ) ) || empty( sanitize_text_field( $_POST['lead_id'] ) ) || empty( sanitize_text_field( $_POST['start'] ) ) || empty( sanitize_text_field( $_POST['current'] ) ) ) {
            $params = array(
                'return' => 'missing_args',
                'post'   => $_POST,
            );
            self::error_response( $params );
        }
        $status = sanitize_text_field( $_POST['status'] );
        unset($_POST['action']);
        unset($_POST['status']);
        $lead_id = sanitize_text_field( $_POST['lead_id'] );
        $cookie = sanitize_text_field( $_POST['cookie'] );
        $page = sanitize_text_field( $_POST['page'] );
        $webinar_id = sanitize_text_field( $_POST['webinar_id'] );
        $webinar_type = sanitize_text_field( $_POST['webinar_type'] );
        $post_start = ( isset( $_POST['start'] ) ? absint( $_POST['start'] ) : 0 );
        if ( $post_start > 0 ) {
            $post_start = $post_start / 1000;
        }
        $post_current = ( isset( $_POST['current'] ) ? absint( $_POST['current'] ) : 0 );
        if ( $post_current > 0 ) {
            $post_current = $post_current / 1000;
        }
        $start = get_gmt_from_date( gmdate( 'Y-m-d H:i:s', $post_start ), 'U' );
        $current = get_gmt_from_date( gmdate( 'Y-m-d H:i:s', $post_current ), 'U' );
        $now = get_gmt_from_date( gmdate( 'Y-m-d H:i:s', time() ), 'U' );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        $result = compact( array_keys( $_POST ) );
        $option_is_alive = get_transient( 'webinarignition_is_alive_' . $webinar_type . '_' . $lead_id );
        if ( empty( $option_is_alive ) ) {
            $option_is_alive = array();
        }
        if ( empty( $option_is_alive['cookie'] ) ) {
            set_transient( 'webinarignition_is_alive_' . $webinar_type . '_' . $lead_id, $result, 60 * 60 * 24 );
            self::webinarignition_success_response( array(
                'return' => 'first_join',
                'post'   => $_POST,
            ) );
        } elseif ( $option_is_alive['cookie'] === $cookie ) {
            set_transient( 'webinarignition_is_alive_' . $webinar_type . '_' . $lead_id, $result, 60 * 60 * 24 );
            self::webinarignition_success_response( array(
                'return' => 'rejoin',
                'post'   => $_POST,
            ) );
        } elseif ( $current - $option_is_alive['current'] > 25 ) {
            // update_option('webinarignition_is_alive_' . $webinar_type . '_' . $lead_id, $result);
            set_transient( 'webinarignition_is_alive_' . $webinar_type . '_' . $lead_id, $result, 60 * 60 * 24 );
            self::webinarignition_success_response( array(
                'return' => 'another_device_join',
                'reload' => 1,
                'post'   => $_POST,
            ) );
        } else {
            if ( 'initial' === $status ) {
                $timer = ( !empty( $webinar_data->limit_lead_timer ) ? (int) $webinar_data->limit_lead_timer : 30 );
                WebinarignitionManager::webinarignition_set_locale( $webinar_data );
                ob_start();
                ?>
					<p style="margin: 5px"><?php 
                echo esc_html__( 'Webinar already open on another device.', 'webinar-ignition' );
                ?></p>
					<p style="margin: 5px"><?php 
                echo esc_html__( 'To continue watching here you need to logout from another device.', 'webinar-ignition' );
                ?></p>
					<p style="margin: 5px">
				<?php 
                /* translators: %s: Number of seconds until redirection */
                printf( ' ' . esc_html__( 'Otherwise you will be redirected to registration page in %s seconds.', 'webinar-ignition' ), '<strong id="not_allowed_timer">' . absint( $timer ) . '</strong>' );
                ?>
					</p>
					<?php 
                WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                $message = ob_get_clean();
                $permalink = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
                $params = array(
                    'return'            => 'not_allowed',
                    'post'              => $_POST,
                    'pending_permalink' => $permalink,
                    'pending_message'   => $message,
                    'pending_timer'     => $timer,
                );
            } else {
                $params = array(
                    'return' => 'not_allowed',
                    'post'   => $_POST,
                );
            }
            //end if
            self::error_response( $params );
        }
        //end if
        self::webinarignition_success_response( $params );
    }

    public static function webinarignition_tracking_tags() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        // ! TODO: Use nonce verification.
        if ( empty( sanitize_text_field( $_POST['time'] ) ) || empty( sanitize_text_field( $_POST['name'] ) ) || empty( sanitize_text_field( $_POST['lead_id'] ) ) || empty( sanitize_text_field( $_POST['webinar_type'] ) ) || empty( sanitize_text_field( $_POST['webinar_id'] ) ) ) {
            $params = array(
                'return' => 'missing_args',
                'post'   => $_POST,
            );
            self::error_response( $params );
        }
        $time = sanitize_text_field( $_POST['time'] );
        $name = sanitize_text_field( $_POST['name'] );
        $lead_id = sanitize_text_field( $_POST['lead_id'] );
        $webinar_type = sanitize_text_field( $_POST['webinar_type'] );
        $webinar_id = sanitize_text_field( $_POST['webinar_id'] );
        $tracking_tags = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, 'tracking_tags', $webinar_type );
        if ( !empty( $tracking_tags['meta_value'] ) ) {
            $tracking_tags_array = explode( ',', $tracking_tags['meta_value'] );
            if ( !in_array( $name, $tracking_tags_array, true ) ) {
                $tracking_tags_array[] = $name;
            }
        } else {
            $tracking_tags_array = array($name);
        }
        $tracking_tags = implode( ',', $tracking_tags_array );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $lead_id,
            'tracking_tags',
            $tracking_tags,
            $webinar_type
        );
        WebinarignitionLeadsManager::webinarignition_update_lead_meta(
            $lead_id,
            'tracking_tags_last',
            $name,
            $webinar_type
        );
        if ( !empty( sanitize_text_field( $_POST['slug'] ) ) ) {
            $slug = sanitize_text_field( $_POST['slug'] );
            $tracking_tags = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $lead_id, $slug, $webinar_type );
            if ( !empty( $tracking_tags['meta_value'] ) ) {
                $tracking_tags_array = explode( ',', $tracking_tags['meta_value'] );
                if ( !in_array( $name, $tracking_tags_array, true ) ) {
                    $tracking_tags_array[] = $name;
                }
            } else {
                $tracking_tags_array = array($name);
            }
            $tracking_tags = implode( ',', $tracking_tags_array );
            WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                $lead_id,
                $slug,
                $tracking_tags,
                $webinar_type
            );
            WebinarignitionLeadsManager::webinarignition_update_lead_meta(
                $lead_id,
                $slug . '_last',
                $name,
                $webinar_type
            );
        }
        $params = array(
            'return' => 'tag_saved',
            'post'   => $_POST,
        );
        self::webinarignition_success_response( $params );
    }

    public static function webinarignition_get_form_data() {
        // ! TODO: Use nonce verification.
        if ( empty( $_POST['formData'] ) || !is_array( $_POST['formData'] ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!', 'webinar-ignition' ),
            ) );
        }
        $data = array();
        foreach ( $_POST['formData'] as $form_data ) {
            $data[sanitize_text_field( $form_data['name'] )] = $form_data['value'];
        }
        return $data;
    }

    public static function error_response( $params = array() ) {
        $response = array(
            'success' => 0,
            'error'   => 1,
        );
        if ( !empty( $params ) ) {
            $response = array_merge( $response, $params );
        }
        echo wp_json_encode( $response );
        wp_die();
    }

    public static function webinarignition_success_response( $params = array() ) {
        $response = array(
            'success' => 1,
            'error'   => 0,
        );
        if ( !empty( $params ) && is_array( $params ) ) {
            $response = array_merge( $response, $params );
        }
        echo wp_json_encode( $response );
        wp_die();
    }

    public static function webinarignition_save_reg_date() {
        // TODO: do something on saving registration date.
    }

    public static function webinarignition_track_video_time() {
        $nonce = ( isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : 0 );
        if ( !wp_verify_nonce( $nonce, 'limit-custom-video' ) ) {
            die( 'Security violated' );
        }
    }

    public static function webinarignition_track_video_time_iframe() {
        $nonce = ( isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : 0 );
        if ( !wp_verify_nonce( $nonce, 'limit-iframe-video' ) ) {
            die( 'Security violated' );
        }
    }

    public static function webinarignition_return_video_time_left() {
        $nonce = ( isset( $_POST['nonce'] ) ? sanitize_text_field( $_POST['nonce'] ) : 0 );
        if ( !wp_verify_nonce( $nonce, 'limit-custom-video' ) ) {
            die( 'Security violated' );
        }
    }

    public static function webinarignition_dismiss_admin_notice() {
        $security = ( isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '' );
        if ( !wp_verify_nonce( $security, 'webinarignition-notice' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            // Send error response
            wp_die();
            // Terminate the script
        }
        // ! TODO: Use nonce verification if possible.
        if ( current_user_can( 'edit_posts' ) ) {
            if ( isset( $_REQUEST['dismiss_wi_notice'] ) ) {
                update_user_meta( get_current_user_id(), 'notice-webinarignition-free', 1 );
                wp_die( 'success' );
            }
        }
        wp_die( 'failed' );
    }

    public static function webinarignition_check_email_is_of_non_subscriber() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        $webinar_id = absint( $_POST['id'] ?? 0 );
        if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            if ( !empty( $webinar_data ) ) {
                WebinarignitionManager::webinarignition_set_locale( $webinar_data );
            }
        } elseif ( !empty( $_POST['current_locale'] ) && function_exists( 'switch_to_locale' ) ) {
            switch_to_locale( sanitize_text_field( wp_unslash( $_POST['current_locale'] ) ) );
            if ( class_exists( 'WebinarignitionManager' ) ) {
                $mo_file = WebinarignitionManager::webinarignition_get_mofile_for_locale( determine_locale() );
                if ( '' !== $mo_file ) {
                    // Unreloadable on purpose — see WebinarignitionManager::webinarignition_set_locale().
                    unload_textdomain( 'webinar-ignition' );
                    load_textdomain( 'webinar-ignition', $mo_file );
                }
            }
        }
        $email = ( !empty( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : false );
        if ( !$email ) {
            wp_send_json( array(
                'status' => false,
            ) );
        }
        if ( function_exists( 'wi_mail_email_domain_check' ) ) {
            $wi_email_domain = wi_mail_email_domain_check( $email );
            if ( is_array( $wi_email_domain ) && empty( $wi_email_domain['valid'] ) ) {
                wp_send_json( array(
                    'status'      => false,
                    'email_valid' => false,
                    'reason'      => ( isset( $wi_email_domain['reason'] ) ? $wi_email_domain['reason'] : 'invalid_domain' ),
                    'message'     => ( isset( $wi_email_domain['message'] ) ? $wi_email_domain['message'] : __( 'Please use a real email address for your webinar access.', 'webinar-ignition' ) ),
                ) );
            }
        }
        wp_send_json( array(
            'status' => false,
        ) );
    }

    public static function webinarignition_send_email_verification_code() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        global $wpdb;
        $current_locale = ( isset( $_POST['current_locale'] ) ? sanitize_text_field( $_POST['current_locale'] ) : null );
        $input_email = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : null );
        $app_id = ( isset( $_POST['id'] ) ? sanitize_text_field( $_POST['id'] ) : null );
        $webinar_data = null;
        if ( $app_id && class_exists( 'WebinarignitionManager' ) ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( absint( $app_id ) );
            if ( !empty( $webinar_data ) ) {
                WebinarignitionManager::webinarignition_set_locale( $webinar_data );
            }
        } elseif ( $current_locale && class_exists( 'WebinarignitionManager' ) ) {
            $wi_locale_stub = (object) array(
                'webinar_lang'      => $current_locale,
                'settings_language' => 'no',
                'id'                => 0,
            );
            WebinarignitionManager::webinarignition_set_locale( $wi_locale_stub );
        }
        if ( empty( $input_email ) || empty( $app_id ) ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Cheating, huh!!!.', 'webinar-ignition' ),
            ) );
        }
        // The server decides whether this registration needs a code at all. No code needed means
        // no write to the verification table and no mail: the form goes straight through.
        $wi_verification_required = true;
        if ( is_object( $webinar_data ) && function_exists( 'wi_registration_email_verification_required' ) ) {
            $wi_verification_required = wi_registration_email_verification_required( $webinar_data, $input_email );
        }
        if ( !$wi_verification_required ) {
            $wi_no_code_message = __( 'No verification code needed.', 'webinar-ignition' );
            // Same unwind the mail path below does, so the request does not keep the campaign
            // language after this early return.
            restore_previous_locale();
            self::webinarignition_success_response( array(
                'message'               => $wi_no_code_message,
                'verification_required' => false,
            ) );
        }
        $table_db_name = $wpdb->prefix . 'webinarignition_verification';
        $code = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE email = %s", $input_email ), ARRAY_A );
        $gen_code = wp_rand( 100000, 999999 );
        if ( !isset( $code ) ) {
            $wpdb->query( $wpdb->prepare( "INSERT INTO {$table_db_name} (email, code) VALUES (%s, %d)", $input_email, $gen_code ) );
        } else {
            $id = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$table_db_name} WHERE email = %s", $input_email ), ARRAY_A );
            $wpdb->query( $wpdb->prepare( "UPDATE {$table_db_name} SET code = %d WHERE id = %d", $gen_code, $id['id'] ) );
        }
        // A fresh code invalidates any earlier confirmation for this address, so an old success
        // cannot keep counting for this registration.
        $wpdb->update( $table_db_name, array(
            'verified' => 0,
            'token'    => '',
        ), array(
            'email' => $input_email,
        ) );
        $to = $input_email;
        $headers = wi_mail_default_headers();
        $subj = __( 'Email Verification Code For New Registration', 'webinar-ignition' );
        $emailHead = WebinarignitionEmailManager::webinarignition_get_email_head();
        $emailBody = $emailHead;
        $emailBody .= WebinarignitionManager::webinarignition_get_webinarignition_email_verification_template();
        $emailBody .= '</html>';
        $emailBody = str_replace( '{VERIFICATION_CODE}', $gen_code, $emailBody );
        restore_previous_locale();
        try {
            wp_mail(
                $to,
                $subj,
                $emailBody,
                $headers
            );
        } catch ( Exception $e ) {
            self::error_response( array(
                'message' => __( 'Error', 'webinar-ignition' ) . ': ' . __( 'Error occurs in sending email!.', 'webinar-ignition' ),
            ) );
        }
        self::webinarignition_success_response( array(
            'message'               => __( 'Success', 'webinar-ignition' ) . ': ' . __( 'Great lets register.', 'webinar-ignition' ),
            'verification_required' => true,
        ) );
    }

    public static function webinarignition_verify_user_email() {
        if ( !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ?? '' ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( [
                'message' => 'Invalid security token',
            ], 403 );
            exit;
        }
        $input_email = ( isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : null );
        $get_code = ( isset( $_POST['code'] ) ? sanitize_text_field( $_POST['code'] ) : null );
        $webinar_id = ( isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0 );
        $webinar_data = ( $webinar_id > 0 ? WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id ) : null );
        $skipVerifyEmail = ( isset( $_POST['skipVerifyEmail'] ) ? wp_validate_boolean( wp_unslash( $_POST['skipVerifyEmail'] ) ) : false );
        if ( $skipVerifyEmail ) {
            $can_skip_email_verification = current_user_can( 'manage_options' );
            if ( !$can_skip_email_verification && is_object( $webinar_data ) && function_exists( 'wi_registration_email_verification_required' ) ) {
                $can_skip_email_verification = !wi_registration_email_verification_required( $webinar_data, $input_email );
            }
            if ( !$can_skip_email_verification ) {
                wp_send_json_error( [
                    'message' => 'Email verification is required',
                ], 403 );
                exit;
            }
            echo wp_json_encode( array(
                'verified' => 1,
                'status'   => 'success',
            ) );
            wp_die();
        }
        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition_verification';
        $code = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE email = %s", $input_email ), ARRAY_A );
        if ( isset( $code ) && $code['code'] === $get_code ) {
            // Mark this address as confirmed, so the skip gate and any later read see the proof.
            $wpdb->update( $table_db_name, array(
                'verified' => 1,
                'token'    => (string) time(),
            ), array(
                'email' => $input_email,
            ) );
            $response = array(
                'verified' => 1,
                'status'   => 'success',
            );
        } else {
            $response = array(
                'verified' => 0,
                'status'   => 'failed',
            );
        }
        echo wp_json_encode( $response );
        wp_die();
    }

    public static function webinarignition_check_webinar_before_date( $date ) {
        $webinar_created_timestamp = strtotime( $date );
        $plugin_updated_timestamp = strtotime( get_option( 'webinarignition_plugin_activation_date', gmdate( 'Y-m-d' ) ) );
        // Check if the post was created before the specified date
        return $webinar_created_timestamp < $plugin_updated_timestamp;
    }

    public static function webinarignition_hide_popup_for_free_plan_on_webinar_save() {
        if ( empty( $_POST['nonce'] ) || !wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'webinarignition_ajax_nonce' ) ) {
            wp_send_json_error( array(
                'message' => __( 'Invalid nonce', 'webinar-ignition' ),
            ) );
        }
        $webinar = ( !empty( $_POST['webinar'] ) ? json_decode( wp_unslash( sanitize_text_field( $_POST['webinar'] ) ), true ) : array() );
        if ( empty( $webinar ) ) {
            wp_send_json_success( [
                'popup' => false,
            ] );
        }
        $option_handle = 'webinarignition_webinar_' . absint( $webinar['ID'] ) . '_updated_after_popup';
        add_option( $option_handle, true );
    }

}

add_action( 'wp_ajax_nopriv_webinarignition_add_lead_check_secure', array('WebinarignitionAjax', 'webinarignition_add_lead_check_secure') );
add_action( 'wp_ajax_webinarignition_add_lead_check_secure', array('WebinarignitionAjax', 'webinarignition_add_lead_check_secure') );
add_action( 'wp_ajax_nopriv_webinarignition_register_support', array('WebinarignitionAjax', 'webinarignition_register_support') );
add_action( 'wp_ajax_webinarignition_register_support', array('WebinarignitionAjax', 'webinarignition_register_support') );
add_action( 'wp_ajax_nopriv_webinarignition_submit_chat_question', array('WebinarignitionAjax', 'webinarignition_submit_chat_question') );
add_action( 'wp_ajax_webinarignition_submit_chat_question', array('WebinarignitionAjax', 'webinarignition_submit_chat_question') );
add_action( 'wp_ajax_nopriv_webinarignition_load_chat_messages', array('WebinarignitionAjax', 'webinarignition_load_chat_messages') );
add_action( 'wp_ajax_webinarignition_load_chat_messages', array('WebinarignitionAjax', 'webinarignition_load_chat_messages') );
add_action( 'wp_ajax_nopriv_webinarignition_refresh_chat_messages', array('WebinarignitionAjax', 'webinarignition_refresh_chat_messages') );
add_action( 'wp_ajax_webinarignition_refresh_chat_messages', array('WebinarignitionAjax', 'webinarignition_refresh_chat_messages') );
add_action( 'wp_ajax_webinarignition_activate_freemius', array('WebinarignitionAjax', 'webinarignition_activate_freemius') );
add_action( 'wp_ajax_nopriv_webinarignition_track_is_live', array('WebinarignitionAjax', 'webinarignition_track_is_live') );
add_action( 'wp_ajax_webinarignition_track_is_live', array('WebinarignitionAjax', 'webinarignition_track_is_live') );
add_action( 'wp_ajax_nopriv_webinarignition_tracking_tags', array('WebinarignitionAjax', 'webinarignition_tracking_tags') );
add_action( 'wp_ajax_webinarignition_tracking_tags', array('WebinarignitionAjax', 'webinarignition_tracking_tags') );
add_action( 'wp_ajax_nopriv_webinarignition_save_reg_date', array('WebinarignitionAjax', 'webinarignition_save_reg_date') );
add_action( 'wp_ajax_wi_track_self_hosted_videos_time', array('WebinarignitionAjax', 'webinarignition_track_video_time') );
add_action( 'wp_ajax_nopriv_wi_track_self_hosted_videos_time', array('WebinarignitionAjax', 'webinarignition_track_video_time') );
add_action( 'wp_ajax_wi_track_embeded_videos_time', array('WebinarignitionAjax', 'webinarignition_track_video_time_iframe') );
add_action( 'wp_ajax_nopriv_wi_track_embeded_videos_time', array('WebinarignitionAjax', 'webinarignition_track_video_time_iframe') );
add_action( 'wp_ajax_wi_get_self_hosted_videos_time_left', array('WebinarignitionAjax', 'webinarignition_return_video_time_left') );
add_action( 'wp_ajax_nopriv_wi_get_self_hosted_videos_time_left', array('WebinarignitionAjax', 'webinarignition_return_video_time_left') );
add_action( 'wp_ajax_webinarignition_dismiss_notice', array('WebinarignitionAjax', 'webinarignition_dismiss_admin_notice') );
add_action( 'wp_ajax_webinarignition_send_email_verification_code', array('WebinarignitionAjax', 'webinarignition_send_email_verification_code') );
add_action( 'wp_ajax_nopriv_webinarignition_send_email_verification_code', array('WebinarignitionAjax', 'webinarignition_send_email_verification_code') );
add_action( 'wp_ajax_webinarignition_check_email_is_of_non_subscriber', array('WebinarignitionAjax', 'webinarignition_check_email_is_of_non_subscriber') );
add_action( 'wp_ajax_nopriv_webinarignition_check_email_is_of_non_subscriber', array('WebinarignitionAjax', 'webinarignition_check_email_is_of_non_subscriber') );
add_action( 'wp_ajax_webinarignition_verify_user_email', array('WebinarignitionAjax', 'webinarignition_verify_user_email') );
add_action( 'wp_ajax_nopriv_webinarignition_verify_user_email', array('WebinarignitionAjax', 'webinarignition_verify_user_email') );
add_action( 'wp_ajax_webinarignition/hide_popup_for_free_plan', array('WebinarignitionAjax', 'webinarignition_hide_popup_for_free_plan_on_webinar_save') );