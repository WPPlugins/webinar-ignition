<?php
/**
 * WI Agent structure groups + campaign snapshot slice (#A1232 P0).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structure group ids the LLM may fill (v1 catalog).
 *
 * @return string[]
 */
function wi_agent_structure_group_ids() {
	return array(
		'identity',
		'title',
		'topic',
		'landing_copy',
		'mail_slot',
		'timing',
		'video',
		'commerce',
		'clarify',
		'content_replace',
	);
}

/**
 * Allowlisted campaign slice for structure planner prompts (#A1232).
 *
 * @param int $campaign_id Campaign id.
 * @return array<string,mixed>
 */
function wi_agent_snapshot_slice( $campaign_id ) {
	$campaign_id = absint( $campaign_id );
	if ( $campaign_id < 1 || ! class_exists( 'WebinarignitionManager' ) ) {
		return array();
	}
	$data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	if ( ! is_object( $data ) ) {
		return array();
	}
	$title = isset( $data->webinarURLName2 ) ? sanitize_text_field( (string) $data->webinarURLName2 ) : '';
	// #E-010 (2026-07-29): 'webinar_type' is never written onto a campaign object anywhere in
	// this codebase (confirmed live: isset() is always false) — this always fell back to the
	// 'live' default, so an evergreen campaign was silently misreported here. The real signal is
	// webinar_date === 'AUTO', same check wi_agent_target_campaign_state() already uses.
	$type  = ( isset( $data->webinar_date ) && 'AUTO' === strtoupper( trim( (string) $data->webinar_date ) ) ) ? 'evergreen' : 'live';
	$mails = array();
	if ( ! empty( $data->email_signup_sbj ) ) {
		$mails[] = array(
			'slot'    => 'signup',
			'subject' => sanitize_text_field( (string) $data->email_signup_sbj ),
		);
	}
	for ( $i = 1; $i <= 5; $i++ ) {
		$key = 'email_notiff_sbj_' . $i;
		if ( ! empty( $data->$key ) ) {
			$mails[] = array(
				'slot'    => $i,
				'subject' => sanitize_text_field( (string) $data->$key ),
			);
		}
	}
	$host        = isset( $data->webinar_host ) ? sanitize_text_field( (string) $data->webinar_host ) : '';
	// THREE SEPARATE VIDEOS — surface the current state of each so the improve planner never
	// conflates them or needlessly re-touches an already-set surface. Room video lives in the
	// live-video field; reg + TY have their own CTA video sources.
	$room_video_set = ! empty( $data->webinar_live_video )
		&& isset( $data->webinar_video_type_toggle )
		&& 'youtube' !== (string) $data->webinar_video_type_toggle;
	$videos = array(
		'reg_video'     => ! empty( $data->lp_cta_video_url ) ? 'set' : ( ! empty( $data->lp_cta_video_code ) ? 'embed' : 'none' ),
		'ty_video'      => ! empty( $data->ty_cta_video_url ) ? 'set' : ( ! empty( $data->ty_cta_video_code ) ? 'embed' : 'none' ),
		'webinar_video' => $room_video_set ? 'mp4_or_embed' : ( ! empty( $data->webinar_youtube_url ) ? 'youtube' : 'none' ),
	);
	$desc_excerpt = wi_agent_snapshot_text_excerpt( isset( $data->webinar_desc ) ? (string) $data->webinar_desc : '' );
	$topic_guess  = $desc_excerpt;
	if ( '' === $topic_guess ) {
		$topic_guess = wi_agent_snapshot_text_excerpt( $title, 120 );
	}
	return array(
		'id'          => $campaign_id,
		'title'       => $title,
		'type'        => $type,
		'host'        => $host,
		'topic_guess' => $topic_guess,
		'videos'      => $videos,
		'mails'       => $mails,
		'landing'     => array(
			'headline'    => wi_agent_snapshot_text_excerpt( isset( $data->lp_main_headline ) ? (string) $data->lp_main_headline : '' ),
			'description' => $desc_excerpt,
			'host_info'   => wi_agent_snapshot_text_excerpt( isset( $data->lp_host_info ) ? (string) $data->lp_host_info : '' ),
			'sales_copy'  => wi_agent_snapshot_text_excerpt( isset( $data->lp_sales_copy ) ? (string) $data->lp_sales_copy : '' ),
		),
		'countdown_headline' => wi_agent_snapshot_text_excerpt( isset( $data->cd_headline ) ? (string) $data->cd_headline : '' ),
	);
}

/**
 * Trim plain-text excerpt for structure planner snapshot (#A1232 P-next-1).
 *
 * @param string $text Raw field value.
 * @param int    $max  Max chars.
 * @return string
 */
function wi_agent_snapshot_text_excerpt( $text, $max = 160 ) {
	$text = trim( wp_strip_all_tags( (string) $text ) );
	$text = preg_replace( '/\s+/u', ' ', $text );
	if ( '' === $text ) {
		return '';
	}
	$max = max( 40, (int) $max );
	if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $max ) {
		return rtrim( mb_substr( $text, 0, $max - 1, 'UTF-8' ) ) . '…';
	}
	if ( strlen( $text ) > $max ) {
		return rtrim( substr( $text, 0, $max - 1 ) ) . '…';
	}
	return $text;
}

/**
 * Redact admin prompt before external LLM (#A1232).
 *
 * #E-078 (2026-08-05, gemessen): Hier laeuft der ARBEITS-Prompt des Gastgebers durch — die beiden
 * Aufrufer sind plan_from_structures() und die Lueckenreparatur im Kernel, kein Telemetrie-Pfad.
 * Bis heute lieh sich diese Funktion wi_agent_learn_redact_text(), und der ist der Lernbuch-Helfer:
 * er schneidet hart bei 500 Bytes ab. Der Auftrag einer Gastgeberin war rund 800 Bytes lang, der
 * Struktur-Planer sah davon 500 — der Text endete mitten im Wort auf `Participant goal: "treten`,
 * rund 300 Bytes fielen weg, und der Planer fragte zurueck, der Satz sei unvollstaendig. (Die
 * genaue Laenge ist nachgestellt, nicht mitgeschrieben: der Auftrag selbst wird nirgends
 * gespeichert. Nachgestellt aus ihren echten Fakten endet der 500er-Schnitt Wort fuer Wort so,
 * wie der Planer sich beschwert hat.) Da die vier Fakten-Saetze (Participant goal, Participant
 * result, Opening hook, Unique strength) als LETZTE angehaengt werden, sind sie bei jedem etwas
 * laengeren Auftrag die ersten Opfer.
 * Darum jetzt direkt der Schrubber mit seiner eigenen Vorgabe (8000 Bytes); der Dialogblock deckelt
 * ohnehin bei 12000. Die Schwaerzung (E-Mail, Telefon, Token, Karte, IBAN, Ausweis) bleibt
 * vollstaendig — nur der Telemetrie-Deckel faellt weg. wi_agent_learn_redact_text() selbst bleibt
 * fuer die Telemetrie unveraendert richtig.
 *
 * @param string $text Raw intent.
 * @return string
 */
function wi_agent_redact_admin_prompt( $text ) {
	if ( function_exists( 'wi_agent_learn_scrub_contact_data' ) ) {
		return wi_agent_learn_scrub_contact_data( $text, 8000 );
	}
	$text = wp_strip_all_tags( (string) $text );
	$text = preg_replace( '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text );
	return trim( preg_replace( '/\s+/', ' ', $text ) );
}

/**
 * Build MC confirm step when recurring copy appears in many fields (#A1235).
 *
 * @param string              $find    Needle.
 * @param string              $replace Replacement.
 * @param array<string,mixed> $scan    scan_journey_content_occurrences() result.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_build_content_replace_confirm_question( $find, $replace, $scan ) {
	$find    = trim( (string) $find );
	$replace = trim( (string) $replace );
	$total   = isset( $scan['total'] ) ? max( 0, (int) $scan['total'] ) : 0;
	if ( '' === $find || '' === $replace || $total < 2 ) {
		return array();
	}
	$hint_bits = array();
	if ( ! empty( $scan['fields'] ) && is_array( $scan['fields'] ) ) {
		$shown = 0;
		foreach ( $scan['fields'] as $row ) {
			if ( ! is_array( $row ) || empty( $row['label'] ) || empty( $row['count'] ) ) {
				continue;
			}
			$hint_bits[] = sprintf(
				/* translators: 1: field label, 2: occurrence count */
				__( '%1$s (%2$d×)', 'webinar-ignition' ),
				sanitize_text_field( (string) $row['label'] ),
				(int) $row['count']
			);
			$shown++;
			if ( $shown >= 4 ) {
				break;
			}
		}
	}
	if ( ! empty( $scan['ty_page'] ) ) {
		$hint_bits[] = sprintf(
			/* translators: %d: occurrence count */
			__( 'Thank-you page title (%d×)', 'webinar-ignition' ),
			(int) $scan['ty_page']
		);
	}
	$hint = ! empty( $hint_bits ) ? implode( ' · ', $hint_bits ) : '';
	return array(
		array(
			'id'      => 'content_replace_confirm',
			'prompt'  => sprintf(
				/* translators: 1: find text, 2: total count, 3: replace text */
				__( '“%1$s” appears %2$d times in emails, landing page, and countdown. Replace everywhere with “%3$s”?', 'webinar-ignition' ),
				$find,
				$total,
				$replace
			),
			'hint'    => $hint,
			'options' => array(
				array(
					'id'    => 'replace_all',
					'label' => sprintf(
						/* translators: %d: occurrence count */
						__( 'Yes, replace all %d occurrences', 'webinar-ignition' ),
						$total
					),
				),
				array(
					'id'    => 'skip_all',
					'label' => __( 'No, skip global replace', 'webinar-ignition' ),
				),
			),
		),
	);
}

/**
 * MC when mail_slot intent lacks a clear reminder slot (#A1232 P-next-2).
 *
 * @return array<int,array<string,mixed>>
 */
function wi_agent_build_mail_slot_confirm_question() {
	return array(
		array(
			'id'      => 'mail_slot_confirm',
			'prompt'  => __( 'Which email should this change apply to?', 'webinar-ignition' ),
			'hint'    => __( 'Confirmation goes to new registrants. Reminders 1–2 are usually before the live event.', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'signup',
					'label' => __( 'Confirmation (signup) email', 'webinar-ignition' ),
				),
				array(
					'id'    => '1',
					'label' => __( 'Reminder 1 (often 1 day before)', 'webinar-ignition' ),
				),
				array(
					'id'    => '2',
					'label' => __( 'Reminder 2 (often 1 hour before)', 'webinar-ignition' ),
				),
				array(
					'id'    => '3',
					'label' => __( 'Reminder 3 (live / after)', 'webinar-ignition' ),
				),
				array(
					'id'    => '4',
					'label' => __( 'Reminder 4 (replay / follow-up)', 'webinar-ignition' ),
				),
				array(
					'id'    => '5',
					'label' => __( 'Reminder 5 (extra follow-up)', 'webinar-ignition' ),
				),
			),
		),
	);
}

/**
 * Resolve mail_slot_confirm MC into mail_edits on create/improve args (#A1232 P-next-2).
 *
 * @param array<string,mixed> $args    Tool args.
 * @param array<string,mixed> $answers MC answers.
 * @return array<string,mixed>
 */
function wi_agent_apply_mail_slot_clarify_answer( $args, $answers ) {
	if ( ! is_array( $args ) || ! is_array( $answers ) || empty( $args['_mail_slot_pending'] ) || ! is_array( $args['_mail_slot_pending'] ) ) {
		return $args;
	}
	if ( empty( $answers['mail_slot_confirm'] ) || ! is_array( $answers['mail_slot_confirm'] ) ) {
		return $args;
	}
	$answer = $answers['mail_slot_confirm'];
	$choice = '';
	if ( ! empty( $answer['choice'] ) ) {
		$choice = sanitize_key( (string) $answer['choice'] );
	} elseif ( ! empty( $answer['choices'] ) && is_array( $answer['choices'] ) && ! empty( $answer['choices'][0] ) ) {
		$choice = sanitize_key( (string) $answer['choices'][0] );
	}
	if ( '' === $choice ) {
		return $args;
	}
	$fields = array_merge( $args['_mail_slot_pending'], array( 'slot' => $choice ) );
	unset( $args['_mail_slot_pending'] );
	if ( ! class_exists( 'WI_Capability_Kernel' ) ) {
		return $args;
	}
	$mail_edit = WI_Capability_Kernel::mail_edit_from_structure_fields( $fields );
	if ( empty( $mail_edit ) ) {
		return $args;
	}
	if ( ! isset( $args['mail_edits'] ) || ! is_array( $args['mail_edits'] ) ) {
		$args['mail_edits'] = array();
	}
	$args['mail_edits'][] = $mail_edit;
	return $args;
}

/**
 * Merge improve-plan MC answers (content replace confirm) (#A1235).
 *
 * @param array<string,mixed> $args    wi_improve_webinar args.
 * @param array<string,mixed> $answers id => answer payload.
 * @return array<string,mixed>
 */
function wi_agent_apply_improve_clarify_answers( $args, $answers ) {
	if ( ! is_array( $args ) || ! is_array( $answers ) ) {
		return $args;
	}
	$args = wi_agent_apply_mail_slot_clarify_answer( $args, $answers );
	if ( empty( $answers['content_replace_confirm'] ) ) {
		return $args;
	}
	$answer = $answers['content_replace_confirm'];
	if ( ! is_array( $answer ) ) {
		return $args;
	}
	$choice = '';
	if ( ! empty( $answer['choice'] ) ) {
		$choice = sanitize_key( (string) $answer['choice'] );
	} elseif ( ! empty( $answer['choices'] ) && is_array( $answer['choices'] ) && ! empty( $answer['choices'][0] ) ) {
		$choice = sanitize_key( (string) $answer['choices'][0] );
	}
	if ( 'replace_all' === $choice ) {
		$args['_content_replace_all'] = true;
		unset( $args['_content_replace_pending'] );
	} elseif ( 'skip_all' === $choice ) {
		unset(
			$args['_content_find'],
			$args['_content_replace'],
			$args['_content_replace_pending'],
			$args['_content_replace_all'],
			$args['_content_scan_total']
		);
	}
	return $args;
}

/**
 * Participant-journey rules for KI-Agent / Sprachmagier prompts (#A1234).
 *
 * @return string
 */
function wi_agent_participant_journey_prompt_rules() {
	return 'PARTICIPANT JOURNEY (CRITICAL — email copy + clarifying questions): '
		. 'Confirmation, reminder, live, and replay emails go to people who ALREADY registered. '
		. 'Never ask whether those emails should link to registration or a generic landing page. '
		. 'Never write register/sign up/save your seat in those mails. '
		. '{WEBINARURL} is personalized per lead: before live it routes to thank-you/countdown or the live/evergreen room (master switch); after live to replay. '
		. '{SUBLINK} is the thank-you/countdown page for that lead. Registration pages are ONLY for visitors who have NOT opted in. '
		. 'Pre-webinar reminders: next step = show up, stay interested, add to calendar (ics is in the mail), not sign up again. '
		. 'Post-webinar no-show (condition/re-notification): acknowledge they missed it; link via {WEBINARURL} or one-click re-register, not a cold reg LP. '
		. 'Attended but no purchase: link to offer/checkout, not registration. '
		. 'Match copy to mail timing (before vs after live) and to what the host wants next (Melanie: one clear next step). '
		. 'Do not repeat add-to-calendar pleas when the intent is only preparation tips unless the host explicitly wants calendar emphasis. '
		. ' REPLAY / AFTER-LIVE MAILS (hard, 2026-09-12): a mail that sends AFTER the webinar and links the room via {WEBINARURL}/{LINK} only works when a replay recording exists — before the webinar there is never one, the host records during it. So when the plan has after-webinar mails, ASK whether a replay/recording is planned. If yes: keep them, and say to record with the built-in 100ms room, video only — a screen recorder burns the CTAs into the video so they can no longer be clicked. If no: keep those mails OFF, or have them link DIRECTLY (a real URL, never a placeholder) to the offer or to another webinar. Never write a replay mail that would land on the closed page.'
		. ' EVERGREEN FIRST (hard, 2026-09-12): the strongest recommendation is to end the live webinar and invite everyone to an EVERGREEN webinar afterwards — it runs always (with an optional fixed date) and carries the full automation and all CTAs, while a replay has only one CTA. Live once, then evergreen. '
		. 'Never add clarifying questions about landing page URL vs webinar registration for reminder/confirmation email requests.';
}

/**
 * Drop LLM clarify lines that treat post-reg mails like acquisition (#A1234).
 *
 * @param string[] $questions Raw LLM questions.
 * @return string[]
 */
function wi_agent_filter_journey_clarify_questions( $questions ) {
	$out = array();
	foreach ( (array) $questions as $q ) {
		if ( ! is_string( $q ) || '' === trim( $q ) ) {
			continue;
		}
		$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( $q, 'UTF-8' ) : strtolower( $q );
		if ( preg_match( '/\b(?:landing\s*page|landingpage|registrier(?:ung|ieren)|registration\s*page|sign[\s-]?up\s*page|nur\s+auf\s+die\s+webinarregistrierung)\b/u', $hay ) ) {
			continue;
		}
		$out[] = sanitize_text_field( $q );
	}
	return $out;
}

/**
 * Pareto MC catalog for create-webinar clarify flow (#A1233).
 *
 * @return array<string,array{prompt:string,options:array<int,array{id:string,label:string}>}>
 */
function wi_agent_clarify_catalog() {
	return array(
		'audience_level' => array(
			'prompt'  => __( 'Who is the target audience?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'beginners',
					'label' => __( 'Complete beginners (first time)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'some_experience',
					'label' => __( 'Some experience (basics already known)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'mixed',
					'label' => __( 'Mixed levels (beginners + advanced)', 'webinar-ignition' ),
				),
			),
		),
		'webinar_format' => array(
			'prompt'  => __( 'One-time live event or evergreen auto-webinar?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'live',
					'label' => __( 'One-time live event (fixed date)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'evergreen',
					'label' => __( 'Evergreen auto-webinar (always on)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'live_preferred',
					'label' => __( 'Live first, evergreen later', 'webinar-ignition' ),
				),
			),
		),
		'live_schedule' => array(
			'prompt'  => __( 'When should the live session start?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'days_7',
					'label' => __( 'In about 7 days (quick launch)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'days_14',
					'label' => __( 'In about 14 days (standard prep time)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'days_30',
					'label' => __( 'In about 30 days (more promotion runway)', 'webinar-ignition' ),
				),
			),
		),
		'reminder_count' => array(
			'prompt'  => __( 'How many reminder emails before the webinar?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'reminders_3',
					'label' => __( '3 reminders: day before, 1 hour before, at start (recommended)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'reminders_5',
					'label' => __( '5 reminders: full pre-webinar sequence', 'webinar-ignition' ),
				),
				array(
					'id'    => 'reminders_1',
					'label' => __( '1 reminder: just before it starts', 'webinar-ignition' ),
				),
				array(
					'id'    => 'reminders_0',
					'label' => __( 'No reminder emails', 'webinar-ignition' ),
				),
			),
		),
		'video_integration' => array(
			'prompt'  => __( 'How will you stream the webinar?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => '100ms',
					'label' => wi_agent_100ms_option_label(),
				),
				array(
					'id'    => 'youtube_embed',
					'label' => __( 'YouTube / embed (external player)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'decide_later',
					'label' => __( 'Decide later (draft without video setup)', 'webinar-ignition' ),
				),
			),
		),
		'style_focus' => array(
			'prompt'  => __( 'Any style focus for content and visuals?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'seasonal',
					'label' => __( 'Seasonal / current trends', 'webinar-ignition' ),
				),
				array(
					'id'    => 'minimal',
					'label' => __( 'Minimalist / clean', 'webinar-ignition' ),
				),
				array(
					'id'    => 'rustic',
					'label' => __( 'Rustic / natural', 'webinar-ignition' ),
				),
				array(
					'id'    => 'festive',
					'label' => __( 'Festive / celebratory', 'webinar-ignition' ),
				),
				array(
					'id'    => 'neutral',
					'label' => __( 'No specific style (neutral)', 'webinar-ignition' ),
				),
			),
		),
		'email_style' => array(
			'prompt'  => __( 'Reminder and confirmation emails: tone?', 'webinar-ignition' ),
			'options' => array(
				array(
					'id'    => 'educational',
					'label' => __( 'Educational (tips and how-tos)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'story',
					'label' => __( 'Story-based (personal examples)', 'webinar-ignition' ),
				),
				array(
					'id'    => 'mix',
					'label' => __( 'Mix of both', 'webinar-ignition' ),
				),
			),
		),
	);
}

/**
 * Slot keyword hints for mapping free-text LLM questions to catalog ids.
 *
 * @return array<string,string[]>
 */
function wi_agent_clarify_slot_keywords() {
	return array(
		'audience_level' => array( 'zielgruppe', 'audience', 'target', 'erfahrung', 'experience', 'beginner', 'anfänger', 'anfaenger', 'neuling' ),
		'webinar_format' => array( 'live', 'evergreen', 'autowebinar', 'einmalig', 'dauerhaft', 'format', 'termin' ),
		'live_schedule'  => array( 'when', 'start', 'date', 'termin', 'wann', 'tage', 'days', 'week', 'woche', 'schedule' ),
		'video_integration' => array( '100ms', 'youtube', 'vimeo', 'stream', 'video', 'embed', 'streaming', 'anbieter' ),
		'style_focus'    => array( 'stil', 'style', 'saison', 'season', 'minimal', 'rustikal', 'rustic', 'festlich', 'festive', 'look' ),
		'email_style'    => array( 'mail', 'e-mail', 'email', 'erinnerung', 'reminder', 'bestätigung', 'confirmation', 'erzähl', 'story', 'bildend', 'educational', 'ton' ),
	);
}

/**
 * Score how well a free-text question matches a clarify slot.
 *
 * @param string $question Question text.
 * @param string $slot_id  Catalog slot id.
 * @return int
 */
function wi_agent_clarify_slot_score( $question, $slot_id ) {
	$keywords = wi_agent_clarify_slot_keywords();
	if ( empty( $keywords[ $slot_id ] ) ) {
		return 0;
	}
	$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $question, 'UTF-8' ) : strtolower( (string) $question );
	$score = 0;
	foreach ( $keywords[ $slot_id ] as $word ) {
		if ( '' === $word ) {
			continue;
		}
		if ( false !== strpos( $hay, $word ) ) {
			$score += 2;
		}
	}
	return $score;
}

/**
 * Debug log for agent clarify (#A1242, session 9edb14).
 *
 * @param string              $hypothesis_id Hypothesis id.
 * @param string              $location      Code location.
 * @param string              $message       Short message.
 * @param array<string,mixed> $data          Safe payload.
 */
function wi_agent_debug_session_log( $hypothesis_id, $location, $message, $data = array() ) {
	unset( $hypothesis_id, $location, $message, $data );
}

/**
 * Detect admin prompt language for clarify labels (#A1242).
 *
 * @param string $text Combined topic + intent.
 * @return string de|en
 */
function wi_agent_detect_prompt_language( $text ) {
	$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	// Only words that exist in German and NOT in English may go in this list. Words like
	// "webinar", "german", "mails", "tricks", "fur" or "uber" made ordinary English prompts
	// look German, which in a webinar plugin hit nearly every English host (#A1397).
	if ( preg_match( '/\b(deutsch|katze|katzen|hund|hunde|zusammen|für|über|und|wie|erstelle|erstellen|erstell|tipps|ich|mir|mich|mein|meine|meinen|meinem|nicht|bitte|möchte|moechte|soll|sollen|kannst|kann|schreib|schreibe|mach|mache|machen|ändere|ändern|aendere|aendern|ein|eine|einen|einem|das|dass|der|dem|ist|sind|haben|neue|neues|neuen|unser|unsere|dein|deine|auf|mit|zum|zur|vom|beim|nimm|thema|teilnehmer|anmeldung|überschrift|wir|du)\b/u', $hay ) ) {
		return 'de';
	}
	return 'en';
}

/**
 * Safety net behind the system-prompt rule: if the model still writes a long dash as a
 * connector ("—" em dash, "–" en dash) in a title/topic, replace it here — clean, not raw.
 * A short left side (<= 3 words, e.g. a two-part title) becomes a colon; anything longer
 * becomes two sentences. A plain hyphen inside one word ("Setup-Wizard") is left untouched
 * because it never matches " — " / " – " with spaces on both sides.
 *
 * @param string $text Raw text.
 * @return string
 */
function wi_agent_strip_connector_dashes( $text ) {
	$text = (string) $text;
	if ( '' === trim( $text ) || false === strpos( $text, "\xE2\x80\x94" ) && false === strpos( $text, "\xE2\x80\x93" ) ) {
		return $text;
	}
	// Only the "connector" shape: dash with a space on each side (or at line edges).
	$pattern = '/\s*[\x{2013}\x{2014}]\s*/u';
	$parts   = preg_split( $pattern, $text );
	if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
		return $text;
	}
	$result = trim( (string) array_shift( $parts ) );
	foreach ( $parts as $part ) {
		$part = trim( (string) $part );
		if ( '' === $part ) {
			continue;
		}
		$left_word_count = str_word_count( $result, 0, 'äöüÄÖÜß' );
		if ( $left_word_count > 0 && $left_word_count <= 3 && '' !== $result && ! preg_match( '/[.!?:]$/u', $result ) ) {
			$result .= ': ' . $part;
			continue;
		}
		if ( '' !== $result && ! preg_match( '/[.!?]$/u', $result ) ) {
			$result .= '.';
		}
		$result .= ' ' . ( function_exists( 'mb_strtoupper' )
			? mb_strtoupper( mb_substr( $part, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $part, 1, null, 'UTF-8' )
			: ucfirst( $part ) );
	}
	return trim( $result );
}

/**
 * Normalize obvious webinar-related typos in topic/title (#A1258 P0).
 *
 * @param string $text Raw text.
 * @return string
 */
function wi_agent_normalize_webinar_tokens( $text ) {
	$text = (string) $text;
	if ( '' === trim( $text ) ) {
		return $text;
	}
	$replacements = array(
		'/ibinar/iu'     => 'webinar',
		'/webbinar/iu'   => 'webinar',
		'/evergren/iu'   => 'evergreen',
		'/autowebinare/iu' => 'autowebinars',
	);
	foreach ( $replacements as $pattern => $replacement ) {
		$text = preg_replace( $pattern, $replacement, $text );
	}
	return $text;
}

/**
 * Whether text still looks like a webinar token typo after normalize (#A1258).
 *
 * @param string $text Text.
 * @return bool
 */
function wi_agent_text_has_suspicious_webinar_tokens( $text ) {
	$hay = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
	return (bool) preg_match( '/\b(?:ibinar|webbinar|evergren|webnar|webinor)\b/u', $hay );
}

/**
 * Apply typo shield to create args; returns hints for UI chips (#A1258 P0).
 *
 * @param array<string,mixed> $args Create args (by ref).
 * @return array<int,array<string,mixed>>
 */
function wi_agent_shield_create_text_fields( &$args ) {
	$hints = array();
	if ( ! is_array( $args ) ) {
		return $hints;
	}
	foreach ( array( 'topic', 'title' ) as $field ) {
		if ( empty( $args[ $field ] ) || ! is_string( $args[ $field ] ) ) {
			continue;
		}
		// Dash safety net first, silently (mechanical punctuation, not a "did you mean" hint).
		$args[ $field ] = wi_agent_strip_connector_dashes( $args[ $field ] );

		$original  = $args[ $field ];
		$normalized = wi_agent_normalize_webinar_tokens( $original );
		if ( $normalized !== $original ) {
			$args[ $field ] = $normalized;
			$hints[]        = array(
				'field'     => $field,
				'original'  => $original,
				'suggested' => $normalized,
				'applied'   => true,
			);
		} elseif ( wi_agent_text_has_suspicious_webinar_tokens( $original ) ) {
			$hints[] = array(
				'field'     => $field,
				'original'  => $original,
				'suggested' => $normalized,
				'applied'   => false,
			);
		}
	}
	return $hints;
}

/**
 * Build topic/title confirm clarify slot from typo hints (#A1254 / #A1258 P1).
 *
 * @param string              $topic Topic.
 * @param string              $title Title.
 * @param array<int,array>    $hints Typo hints.
 * @param array<string,mixed> $slot_override LLM slot payload.
 * @return array<string,mixed>|null
 */
function wi_agent_build_topic_confirm_slot( $topic, $title, $hints = array(), $slot_override = array() ) {
	$topic = trim( (string) $topic );
	$title = trim( (string) $title );
	$lang  = wi_agent_detect_prompt_language( $topic . ' ' . $title );
	if ( is_array( $slot_override ) && ! empty( $slot_override['options'] ) && is_array( $slot_override['options'] ) ) {
		$parsed = wi_agent_parse_clarify_slot_override( 'topic_confirm', $slot_override, array() );
		if ( ! empty( $parsed['options'] ) ) {
			return array(
				'id'             => 'topic_confirm',
				'prompt'         => $parsed['prompt'],
				'hint'           => $parsed['hint'],
				'options'        => $parsed['options'],
				'allow_other'    => true,
				'allow_multiple' => false,
			);
		}
	}
	if ( empty( $hints ) && '' === $topic && '' === $title ) {
		return null;
	}
	$focus = '' !== $topic ? $topic : $title;
	if ( ! empty( $hints ) && is_array( $hints[0] ) ) {
		$focus     = ! empty( $hints[0]['original'] ) ? (string) $hints[0]['original'] : $focus;
		$suggested = ! empty( $hints[0]['suggested'] ) ? (string) $hints[0]['suggested'] : wi_agent_normalize_webinar_tokens( $focus );
	} else {
		$suggested = wi_agent_normalize_webinar_tokens( $focus );
	}
	if ( $suggested === $focus && ! wi_agent_text_has_suspicious_webinar_tokens( $focus ) ) {
		return null;
	}
	if ( 'de' === $lang ) {
		$prompt = sprintf(
			/* translators: %s: topic or title text */
			__( 'Stimmt Thema/Titel so? (%s)', 'webinar-ignition' ),
			$focus
		);
		$hint = __( 'Tippfehler bei „Webinar“ oder „Live“? Wähle die passende Variante.', 'webinar-ignition' );
		$options = array(
			array( 'id' => 'use_suggested', 'label' => $suggested ),
			array( 'id' => 'keep_original', 'label' => $focus ),
		);
	} else {
		$prompt = sprintf(
			/* translators: %s: topic or title text */
			__( 'Is this topic/title correct? (%s)', 'webinar-ignition' ),
			$focus
		);
		$hint = __( 'Fix a typo in “webinar” or “live”? Pick the wording you want.', 'webinar-ignition' );
		$options = array(
			array( 'id' => 'use_suggested', 'label' => $suggested ),
			array( 'id' => 'keep_original', 'label' => $focus ),
		);
	}
	return array(
		'id'             => 'topic_confirm',
		'prompt'         => $prompt,
		'hint'           => $hint,
		'options'        => wi_agent_sanitize_clarify_options( $options ),
		'allow_other'    => true,
		'allow_multiple' => false,
	);
}

/**
 * Parse LLM/heuristic clarify slot override (#A1254 Option B).
 *
 * @param string              $slot_id Catalog slot id.
 * @param array<string,mixed> $raw     Raw override.
 * @param array<string,mixed> $catalog Catalog row.
 * @return array{prompt:string,hint:string,options:array}
 */
function wi_agent_parse_clarify_slot_override( $slot_id, $raw, $catalog ) {
	$default_prompt = isset( $catalog['prompt'] ) ? (string) $catalog['prompt'] : '';
	$default_hint   = '';
	if ( ! is_array( $raw ) ) {
		return array(
			'prompt'  => $default_prompt,
			'hint'    => $default_hint,
			'options' => array(),
		);
	}
	if ( isset( $raw['options'] ) && is_array( $raw['options'] ) ) {
		return array(
			'prompt'  => ! empty( $raw['prompt'] ) ? sanitize_text_field( (string) $raw['prompt'] ) : $default_prompt,
			'hint'    => ! empty( $raw['hint'] ) ? sanitize_text_field( (string) $raw['hint'] ) : $default_hint,
			'options' => wi_agent_sanitize_clarify_options( $raw['options'] ),
		);
	}
	return array(
		'prompt'  => $default_prompt,
		'hint'    => $default_hint,
		'options' => wi_agent_sanitize_clarify_options( $raw ),
	);
}

/**
 * Sanitize MC option rows from LLM/heuristic.
 *
 * @param array<int,mixed> $options Raw options.
 * @return array<int,array{id:string,label:string}>
 */
function wi_agent_sanitize_clarify_options( $options ) {
	$out = array();
	foreach ( (array) $options as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id = isset( $row['id'] ) ? sanitize_key( (string) $row['id'] ) : '';
		$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
		if ( '' === $id || '' === $label ) {
			continue;
		}
		$out[] = array(
			'id'    => $id,
			'label' => $label,
		);
		if ( count( $out ) >= 5 ) {
			break;
		}
	}
	return $out;
}

/**
 * Instant topic heuristics when LLM clarify is slow/unavailable (#A1242).
 *
 * @param string $topic  Webinar topic.
 * @param string $intent Admin prompt.
 * @return array<string,array<int,array{id:string,label:string}>>
 */
function wi_agent_intent_is_session_continue( $intent ) {
	return (bool) preg_match( '/^Continue drafting live webinar "/u', trim( (string) $intent ) );
}

/**
 * Topic string for clarify / mail-depth resolution (#A1267).
 *
 * @param string              $intent      User intent.
 * @param array<string,mixed> $create_args Plan args.
 * @return string
 */
function wi_agent_resolve_clarify_topic( $intent, $create_args ) {
	$topic = isset( $create_args['topic'] ) ? trim( (string) $create_args['topic'] ) : '';
	if ( '' === $topic && ! empty( $create_args['title'] ) ) {
		$topic = trim( (string) $create_args['title'] );
	}
	if ( '' === $topic && wi_agent_intent_is_session_continue( $intent ) ) {
		if ( preg_match( '/^Continue drafting live webinar "([^"]+)"/u', trim( (string) $intent ), $m ) ) {
			$topic = trim( $m[1] );
		}
	}
	return $topic;
}

/**
 * Topics where generic dog+cat household MC must not apply (#A1266).
 *
 * @param string $hay Lowercased topic + intent.
 * @return bool
 */
function wi_agent_clarify_skip_pet_household_heuristic( $hay ) {
	return (bool) preg_match(
		'/\b(?:mäuse|maus|mouse|mice|fisch|fische|fish|vogel|vögel|voegel|bird|birds|mond|moon|rakete|raketen|rocket|rockets|flug\s+zum)\b/u',
		$hay
	);
}

function wi_agent_heuristic_clarify_overrides( $topic, $intent = '' ) {
	$hay  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $topic . ' ' . $intent, 'UTF-8' ) : strtolower( $topic . ' ' . $intent );
	$lang = wi_agent_detect_prompt_language( $topic . ' ' . $intent );
	$out  = array();
	$pet_multi = preg_match( '/\b(?:hund|hunde|dog|dogs|welpe|welpen|puppy|puppies)\b/u', $hay )
		&& preg_match( '/\b(?:katze|katzen|cat|cats)\b/u', $hay )
		&& ! wi_agent_clarify_skip_pet_household_heuristic( $hay );
	if ( $pet_multi ) {
		if ( 'de' === $lang ) {
			$out['audience_level'] = array(
				array( 'id' => 'first_time_multi', 'label' => 'Erstbesitzer: Hund und Katze neu im Haushalt' ),
				array( 'id' => 'older_dog_young_cat', 'label' => 'Haushalt mit älterem Hund und junger Katze' ),
				array( 'id' => 'cat_home_new_puppy', 'label' => 'Katzenhaushalt, der einen Welpen aufnimmt' ),
				array( 'id' => 'rural_multi_pet', 'label' => 'Mehrere Tiere auf dem Land mit viel Platz' ),
				array( 'id' => 'urban_apartment', 'label' => 'Stadtwohnung: Hund und Katze eng beieinander' ),
			);
			$out['style_focus'] = array(
				array( 'id' => 'home_practical', 'label' => 'Alltag zuhause: Wohnung, Einführung, Ruhezonen' ),
				array( 'id' => 'outdoor_rural', 'label' => 'Land & Garten: Auslauf, Territorium, Draußen' ),
				array( 'id' => 'family_kids', 'label' => 'Familie mit Kindern: Sicherheit & Routinen' ),
				array( 'id' => 'senior_pets', 'label' => 'Ältere Tiere: langsamer, behutsamer Start' ),
			);
			if ( preg_match( '/\b(mail|mails|e-mail|email|tipps|tricks)\b/u', $hay ) ) {
				$out['email_style'] = array(
					array( 'id' => 'daily_tip', 'label' => 'Kurze Alltagstipps in jeder Mail vor dem Webinar' ),
					array( 'id' => 'story_case', 'label' => 'Echte Fälle: Was funktioniert, was nicht' ),
					array( 'id' => 'checklist', 'label' => 'Checklisten-Schritte zum Nachmachen' ),
				);
			}
		} else {
			$out['audience_level'] = array(
				array( 'id' => 'first_time_multi', 'label' => 'First-time cat or dog owners planning a multi-pet home' ),
				array( 'id' => 'older_dog_young_cat', 'label' => 'Homes with an older dog and a young cat' ),
				array( 'id' => 'cat_home_new_puppy', 'label' => 'Cat households adding a puppy' ),
				array( 'id' => 'rural_multi_pet', 'label' => 'Rural homes with outdoor space for dogs and cats' ),
				array( 'id' => 'urban_apartment', 'label' => 'City apartments balancing cats and dogs indoors' ),
			);
			$out['style_focus'] = array(
				array( 'id' => 'home_practical', 'label' => 'Home setup: rooms, crates, calm zones' ),
				array( 'id' => 'outdoor_rural', 'label' => 'Yard & outdoors: territory and routines' ),
				array( 'id' => 'family_kids', 'label' => 'Families with kids: safety and daily habits' ),
				array( 'id' => 'senior_pets', 'label' => 'Older pets: slower, gentle introductions' ),
			);
			if ( preg_match( '/\b(mail|mails|email|tips|tricks)\b/u', $hay ) ) {
				$out['email_style'] = array(
					array( 'id' => 'daily_tip', 'label' => 'Short practical tips in every pre-webinar email' ),
					array( 'id' => 'story_case', 'label' => 'Real stories: what worked and what failed' ),
					array( 'id' => 'checklist', 'label' => 'Step-by-step checklists to try at home' ),
				);
			}
		}
	}
	return $out;
}

/**
 * Topic-specific clarify overrides (LLM + heuristic, cached) (#A1242).
 *
 * @param string $topic  Webinar topic.
 * @param string $intent Admin prompt.
 * @return array<string,array<int,array{id:string,label:string}>>
 */
/**
 * Clarify transient cache generation (#A1267).
 *
 * @return string
 */
function wi_agent_clarify_cache_version() {
	return '3';
}

/**
 * Drop generic 0815 MC overrides from cached/LLM clarify data (#A1267).
 *
 * @param array<string,mixed> $overrides Slot overrides.
 * @return array<string,mixed>
 */
function wi_agent_filter_generic_clarify_overrides( $overrides ) {
	if ( ! is_array( $overrides ) ) {
		return array();
	}
	$generic_re = '/\b(?:complete beginners|some experience|mixed levels|beginner|anfänger|anfaenger|educational|story-based|mix of both|minimalist|seasonal|neutral)\b/ui';
	foreach ( $overrides as $slot => $raw ) {
		$options = array();
		if ( is_array( $raw ) && isset( $raw['options'] ) && is_array( $raw['options'] ) ) {
			$options = $raw['options'];
		} elseif ( is_array( $raw ) ) {
			$options = $raw;
		}
		$generic_hits = 0;
		foreach ( $options as $opt ) {
			$lbl = is_array( $opt ) && isset( $opt['label'] ) ? (string) $opt['label'] : '';
			if ( '' !== $lbl && preg_match( $generic_re, $lbl ) ) {
				$generic_hits++;
			}
		}
		if ( $generic_hits >= 2 ) {
			unset( $overrides[ $slot ] );
		}
	}
	return $overrides;
}

/**
 * Human label for a mail slot in clarify prompts (#A1267).
 *
 * @param string|int $slot signup|1-5.
 * @return string
 */
function wi_agent_mail_slot_display_label( $slot ) {
	if ( 'signup' === (string) $slot ) {
		return __( 'Confirmation email', 'webinar-ignition' );
	}
	$n = absint( $slot );
	if ( $n >= 1 && $n <= 5 ) {
		return sprintf(
			/* translators: %d: reminder slot number — a reminder email sent before or after the live start. */
			__( 'Reminder %d', 'webinar-ignition' ),
			$n
		);
	}
	return __( 'Email', 'webinar-ignition' );
}

/**
 * Collect unique mail slots from plan args + intent (#A1267).
 *
 * @param array<string,mixed> $create_args Create/improve args preview.
 * @param string              $intent      User intent.
 * @return array<int,string|int>
 */
function wi_agent_collect_mail_slots_for_depth( $create_args, $intent = '' ) {
	$slots = array();
	if ( ! empty( $create_args['mail_edits'] ) && is_array( $create_args['mail_edits'] ) ) {
		foreach ( $create_args['mail_edits'] as $edit ) {
			if ( ! is_array( $edit ) || empty( $edit['slot'] ) ) {
				continue;
			}
			$slots[] = is_numeric( $edit['slot'] ) ? (string) absint( $edit['slot'] ) : sanitize_key( (string) $edit['slot'] );
		}
	}
	$unique = array();
	foreach ( $slots as $slot ) {
		if ( '' === $slot ) {
			continue;
		}
		$unique[ (string) $slot ] = $slot;
	}
	return array_values( $unique );
}

/**
 * Sprachmagier depth MC — one question per mail slot (#A1267).
 *
 * @param string              $topic       Webinar topic/title.
 * @param string              $intent      User intent.
 * @param array<string,mixed> $create_args Plan args preview.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_build_mail_depth_clarify_questions( $topic, $intent, $create_args ) {
	$topic = trim( (string) $topic );
	if ( '' === $topic ) {
		return array();
	}
	$slots = wi_agent_collect_mail_slots_for_depth( $create_args, $intent );
	if ( empty( $slots ) ) {
		return array();
	}
	$context_by_slot = array();
	if ( ! empty( $create_args['mail_edits'] ) && is_array( $create_args['mail_edits'] ) ) {
		foreach ( $create_args['mail_edits'] as $edit ) {
			if ( ! is_array( $edit ) || empty( $edit['slot'] ) ) {
				continue;
			}
			$key = (string) $edit['slot'];
			if ( ! empty( $edit['value'] ) ) {
				$context_by_slot[ $key ] = sanitize_text_field( (string) $edit['value'] );
			}
		}
	}
	$out = array();
	if ( ! class_exists( 'WI_AI_Generator' ) ) {
		return $out;
	}
	$gen = WI_AI_Generator::get_instance();
	if ( ! method_exists( $gen, 'generate_mail_slot_depth_clarify' ) ) {
		return $out;
	}
	foreach ( $slots as $slot ) {
		$slot_key  = (string) $slot;
		$cache_key = 'wi_ag_mdepth_' . wi_agent_clarify_cache_version() . '_' . md5( $topic . '|' . $slot_key . '|' . md5( (string) $intent ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached['options'] ) ) {
			$row = $cached;
		} else {
			$ctx  = isset( $context_by_slot[ $slot_key ] ) ? $context_by_slot[ $slot_key ] : '';
			$llm  = $gen->generate_mail_slot_depth_clarify( $topic, $intent, $slot_key, $ctx );
			if ( empty( $llm['ok'] ) || empty( $llm['data'] ) || ! is_array( $llm['data'] ) ) {
				continue;
			}
			$row = $llm['data'];
			set_transient( $cache_key, $row, 15 * MINUTE_IN_SECONDS );
		}
		if ( empty( $row['options'] ) || count( $row['options'] ) < 3 ) {
			continue;
		}
		$prompt = ! empty( $row['prompt'] ) ? $row['prompt'] : sprintf(
			/* translators: 1: mail slot label, 2: topic */
			__( 'What should %1$s make registrants feel or understand? (Topic: %2$s)', 'webinar-ignition' ),
			wi_agent_mail_slot_display_label( $slot_key ),
			$topic
		);
		$hint = ! empty( $row['hint'] ) ? $row['hint'] : (
			'de' === wi_agent_detect_prompt_language( $topic . ' ' . $intent )
				? __( 'Wähle den AHA-Winkel. Die conversion-starken Texte werden darum herum gebaut.', 'webinar-ignition' )
				: __( 'Pick the AHA angle. The conversion copy is built around it.', 'webinar-ignition' )
		);
		$out[] = array(
			'id'             => 'mail_depth_' . $slot_key,
			'prompt'         => $prompt,
			'hint'           => $hint,
			'options'        => $row['options'],
			'allow_other'    => true,
			'allow_multiple' => false,
		);
	}
	return $out;
}

function wi_agent_topic_clarify_overrides( $topic, $intent = '' ) {
	$topic = trim( (string) $topic );
	if ( '' === $topic ) {
		return array();
	}
	$cache_key = 'wi_ag_clfy_' . wi_agent_clarify_cache_version() . '_' . md5( $topic . '|' . md5( (string) $intent ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) && ! empty( $cached ) ) {
		return wi_agent_filter_generic_clarify_overrides( $cached );
	}
	$overrides = array();
	if ( class_exists( 'WI_AI_Generator' ) ) {
		$gen = WI_AI_Generator::get_instance();
		if ( method_exists( $gen, 'generate_topic_clarify_options' ) ) {
			$llm = $gen->generate_topic_clarify_options( $topic, $intent );
			if ( ! empty( $llm['ok'] ) && is_array( $llm['data'] ) ) {
				$overrides = $llm['data'];
			}
		}
	}
	$heuristic = wi_agent_heuristic_clarify_overrides( $topic, $intent );
	foreach ( $heuristic as $slot => $opts ) {
		if ( empty( $overrides[ $slot ] ) ) {
			$overrides[ $slot ] = $opts;
			continue;
		}
		$existing_opts = $overrides[ $slot ];
		if ( is_array( $existing_opts ) && isset( $existing_opts['options'] ) ) {
			$existing_opts = $existing_opts['options'];
		}
		if ( ! is_array( $existing_opts ) || count( $existing_opts ) < 3 ) {
			$overrides[ $slot ] = $opts;
		}
	}
	$overrides = wi_agent_filter_generic_clarify_overrides( $overrides );
	if ( ! empty( $overrides ) ) {
		set_transient( $cache_key, $overrides, 15 * MINUTE_IN_SECONDS );
	}
	wi_agent_debug_session_log(
		'H2',
		'wi_agent_topic_clarify_overrides',
		'built',
		array(
			'topic_len'      => strlen( $topic ),
			'slots'          => array_keys( $overrides ),
			'audience_count' => isset( $overrides['audience_level'] ) ? count( (array) $overrides['audience_level'] ) : 0,
			'lang'           => wi_agent_detect_prompt_language( $topic . ' ' . $intent ),
		)
	);
	return $overrides;
}

/**
 * Build step-by-step MC questions for the agent UI (#A1233).
 *
 * @param string[]              $raw_questions LLM plain-text questions (optional).
 * @param string                $intent        User intent.
 * @param array<string,mixed>   $create_args   wi_create_webinar args preview.
 * @return array<int,array<string,mixed>>
 */
function wi_agent_resolve_clarifying_questions( $raw_questions, $intent = '', $create_args = array() ) {
	$catalog   = wi_agent_clarify_catalog();
	$slot_ids  = array_keys( $catalog );
	$essential = wi_agent_clarify_essential_slot_ids();
	$slot_ids  = array_merge( $essential, array_values( array_diff( $slot_ids, $essential ) ) );
	$topic     = wi_agent_resolve_clarify_topic( $intent, $create_args );
	$topic_overrides = ( '' !== $topic ) ? wi_agent_topic_clarify_overrides( $topic, $intent ) : array();
	wi_agent_debug_session_log(
		'H1',
		'wi_agent_resolve_clarifying_questions',
		'resolve',
		array(
			'topic_len'      => strlen( $topic ),
			'override_slots' => array_keys( $topic_overrides ),
		)
	);
	$assigned  = array();
	$raw_clean = array();
	foreach ( (array) $raw_questions as $q ) {
		if ( ! is_string( $q ) || '' === trim( $q ) ) {
			continue;
		}
		$raw_clean[] = sanitize_text_field( $q );
	}

	foreach ( $raw_clean as $q ) {
		$best_id    = '';
		$best_score = 0;
		foreach ( $slot_ids as $slot_id ) {
			if ( isset( $assigned[ $slot_id ] ) ) {
				continue;
			}
			$score = wi_agent_clarify_slot_score( $q, $slot_id );
			if ( $score > $best_score ) {
				$best_score = $score;
				$best_id    = $slot_id;
			}
		}
		if ( '' === $best_id ) {
			foreach ( $slot_ids as $slot_id ) {
				if ( ! isset( $assigned[ $slot_id ] ) ) {
					$best_id = $slot_id;
					break;
				}
			}
		}
		if ( '' === $best_id ) {
			continue;
		}
		$assigned[ $best_id ] = $q;
	}

	$type = isset( $create_args['type'] ) ? sanitize_key( (string) $create_args['type'] ) : '';
	if ( in_array( $type, array( 'live', 'evergreen' ), true ) ) {
		unset( $assigned['webinar_format'] );
	}
	$fill_all = ! empty( $raw_clean );
	$continue = wi_agent_intent_is_session_continue( $intent );
	$mail_only = $continue && ! empty( $create_args['mail_edits'] ) && is_array( $create_args['mail_edits'] );
	if ( $continue && $mail_only ) {
		return wi_agent_build_mail_depth_clarify_questions( $topic, $intent, $create_args );
	}
	if ( $continue && empty( $create_args['_mail_slot_pending'] ) ) {
		return array();
	}
	$out      = array();
	$title    = isset( $create_args['title'] ) ? trim( (string) $create_args['title'] ) : '';
	$typo_hints = ! empty( $create_args['_typo_hints'] ) && is_array( $create_args['_typo_hints'] )
		? $create_args['_typo_hints']
		: array();
	unset( $create_args['_typo_hints'] );
	if ( empty( $typo_hints ) && function_exists( 'wi_agent_shield_create_text_fields' ) ) {
		$typo_hints = wi_agent_shield_create_text_fields( $create_args );
	}
	$topic_confirm = wi_agent_build_topic_confirm_slot(
		$topic,
		$title,
		$typo_hints,
		! empty( $topic_overrides['topic_confirm'] ) && is_array( $topic_overrides['topic_confirm'] )
			? $topic_overrides['topic_confirm']
			: array()
	);
	if ( null !== $topic_confirm ) {
		$out[] = $topic_confirm;
	}
	foreach ( $slot_ids as $slot_id ) {
		if ( 'live_schedule' === $slot_id ) {
			$wi_sched_type = isset( $create_args['type'] ) ? sanitize_key( (string) $create_args['type'] ) : '';
			if ( 'evergreen' === $wi_sched_type ) {
				continue;
			}
			if ( preg_match( '/\b(?:evergreen|autowebinar|dauerhaft)\b/u', $intent ) && ! preg_match( '/\blive\b/u', $intent ) ) {
				continue;
			}
		}
		// B (#A1291): only ask about reminders when the host hasn't already named a count.
		if ( 'reminder_count' === $slot_id && isset( $create_args['reminders'] ) ) {
			continue;
		}
		if ( isset( $assigned[ $slot_id ] ) ) {
			$prompt = $catalog[ $slot_id ]['prompt'];
		} elseif ( ! $fill_all && ! wi_agent_clarify_slot_ambiguous( $slot_id, $intent, $create_args ) ) {
			continue;
		} elseif ( '' !== $topic && empty( $topic_overrides[ $slot_id ] ) && ! isset( $assigned[ $slot_id ] ) ) {
			if ( ! wi_agent_clarify_is_essential_slot( $slot_id ) ) {
				continue;
			}
			if ( ! wi_agent_clarify_slot_ambiguous( $slot_id, $intent, $create_args ) ) {
				continue;
			}
			$prompt = $catalog[ $slot_id ]['prompt'];
		} else {
			if ( 'webinar_format' === $slot_id && in_array( $type, array( 'live', 'evergreen' ), true ) ) {
				continue;
			}
			$prompt = $catalog[ $slot_id ]['prompt'];
		}
		$options = $catalog[ $slot_id ]['options'];
		$hint    = '';
		// #A-14 format dependency: 100ms Studio is live-only. On an evergreen webinar it cannot
		// run — the room needs a recorded MP4 instead. Swap the streaming options accordingly so
		// the host is never offered an incompatible combo.
		if ( 'video_integration' === $slot_id && 'evergreen' === $type ) {
			$options = wi_agent_evergreen_video_options();
			$hint    = 'de' === wi_agent_detect_prompt_language( $topic . ' ' . $intent )
				? __( 'Evergreen spielt eine Aufzeichnung ab. Dafür brauchen wir dein Video als MP4 (das Live-Studio geht nur bei Live).', 'webinar-ignition' )
				: __( 'Evergreen plays a recording, so it needs your video as an MP4 (the live studio is live-only).', 'webinar-ignition' );
		}
		$used_topic_options = false;
		if ( ! empty( $topic_overrides[ $slot_id ] ) && is_array( $topic_overrides[ $slot_id ] ) ) {
			$parsed = wi_agent_parse_clarify_slot_override( $slot_id, $topic_overrides[ $slot_id ], $catalog[ $slot_id ] );
			if ( count( $parsed['options'] ) >= 3 ) {
				$options = $parsed['options'];
				if ( '' !== $parsed['prompt'] ) {
					$prompt = $parsed['prompt'];
				}
				if ( '' !== $parsed['hint'] ) {
					$hint = $parsed['hint'];
				}
				$used_topic_options = true;
			} else {
				$custom = wi_agent_sanitize_clarify_options( $topic_overrides[ $slot_id ] );
				if ( count( $custom ) >= 3 ) {
					$options = $custom;
					$used_topic_options = true;
				}
			}
		}
		if ( 'audience_level' === $slot_id && '' !== $topic && $used_topic_options && '' === $hint ) {
			$prompt = sprintf(
				/* translators: %s: webinar topic */
				__( 'Who should this webinar speak to? (Topic: %s)', 'webinar-ignition' ),
				$topic
			);
		} elseif ( 'email_style' === $slot_id && '' !== $topic && $used_topic_options && '' === $hint ) {
			$prompt = sprintf(
				/* translators: %s: webinar topic */
				__( 'What should confirmation and reminder emails emphasize? (Topic: %s)', 'webinar-ignition' ),
				$topic
			);
		} elseif ( 'style_focus' === $slot_id && '' !== $topic && $used_topic_options && '' === $hint ) {
			$prompt = sprintf(
				/* translators: %s: webinar topic */
				__( 'Which content angle fits this webinar best? (Topic: %s)', 'webinar-ignition' ),
				$topic
			);
		}
		if ( 'live_schedule' === $slot_id && '' === $hint ) {
			$hint = __( 'For one-time live events only. Skip if you chose evergreen.', 'webinar-ignition' );
		}
		if ( '' === $hint && $used_topic_options ) {
			if ( 'audience_level' === $slot_id ) {
				$hint = 'de' === wi_agent_detect_prompt_language( $topic . ' ' . $intent )
					? __( 'Wähle die Zielgruppe, die am ehesten zu deinem Thema passt.', 'webinar-ignition' )
					: __( 'Pick the audience segment that best matches your topic.', 'webinar-ignition' );
			} elseif ( 'email_style' === $slot_id ) {
				$hint = 'de' === wi_agent_detect_prompt_language( $topic . ' ' . $intent )
					? __( 'So klingen Bestätigung und Erinnerungen vor dem Webinar.', 'webinar-ignition' )
					: __( 'This shapes confirmation and reminder emails before the live session.', 'webinar-ignition' );
			} elseif ( 'style_focus' === $slot_id ) {
				$hint = 'de' === wi_agent_detect_prompt_language( $topic . ' ' . $intent )
					? __( 'Beeinflusst Ton und Bildsprache auf der Registrierungsseite.', 'webinar-ignition' )
					: __( 'Influences tone and visuals on your registration page.', 'webinar-ignition' );
			}
		}
		$allow_multiple = in_array( $slot_id, array( 'audience_level', 'email_style', 'style_focus' ), true );
		$row = array(
			'id'             => $slot_id,
			'prompt'         => $prompt,
			'options'        => $options,
			'allow_other'    => true,
			'allow_multiple' => $allow_multiple,
		);
		if ( '' !== $hint ) {
			$row['hint'] = $hint;
		}
		if ( wi_agent_clarify_is_essential_slot( $slot_id ) ) {
			wi_agent_mark_clarify_recommendations( $topic, $intent, $create_args, $row );
		}
		$out[] = $row;
		if ( count( $out ) >= 5 ) {
			break;
		}
	}
	$depth = wi_agent_build_mail_depth_clarify_questions( $topic, $intent, $create_args );
	foreach ( $depth as $depth_row ) {
		if ( count( $out ) >= 5 ) {
			break;
		}
		if ( empty( $depth_row['id'] ) ) {
			continue;
		}
		$exists = false;
		foreach ( $out as $existing ) {
			if ( ! empty( $existing['id'] ) && $existing['id'] === $depth_row['id'] ) {
				$exists = true;
				break;
			}
		}
		if ( ! $exists ) {
			$out[] = $depth_row;
		}
	}
	return $out;
}

function wi_agent_clarify_essential_slot_ids() {
	return array( 'webinar_format', 'live_schedule', 'reminder_count', 'video_integration' );
}

/**
 * Setup slots that must be asked when unset (#A1268), even if topic is known.
 *
 * @param string $slot_id Catalog slot id.
 * @return bool
 */
function wi_agent_clarify_is_essential_slot( $slot_id ) {
	return in_array( (string) $slot_id, wi_agent_clarify_essential_slot_ids(), true );
}

/**
 * W5 (#A1289): whether this site's license can actually use the 100ms built-in room.
 * If not, the agent must not recommend 100ms (upgrade wall) and labels it as Plus-only.
 * Filterable so QA and edge policies can force either state.
 *
 * @return bool
 */
function wi_agent_site_can_use_100ms() {
	$can = false;
	if ( function_exists( 'wi_license_is_freemius_trial' ) && wi_license_is_freemius_trial() ) {
		$can = true;
	} elseif ( function_exists( 'wi_license_includes_100ms_admin_ui' ) ) {
		$can = (bool) wi_license_includes_100ms_admin_ui();
	}
	return (bool) apply_filters( 'wi_agent_site_can_use_100ms', $can );
}

/**
 * W5 (#A1289): 100ms stream option label, tagged with its license requirement when
 * the current tier does not include it, so the host sees the cost before choosing.
 *
 * @return string
 */
function wi_agent_100ms_option_label() {
	$base = __( '100ms (built-in room, chat and Q&A)', 'webinar-ignition' );
	if ( wi_agent_site_can_use_100ms() ) {
		return $base;
	}
	/* translators: small price/license badge on the 100ms option when the site's plan does not include it yet — positive, trial-forward */
	return $base . ' — ' . _x( 'in Plus · free trial', 'admin_marketing', 'webinar-ignition' );
}

/**
 * #A-14 format dependency: streaming options for an EVERGREEN webinar. The live-only 100ms
 * Studio is removed; evergreen plays a recorded video, so it asks for an MP4 / hosted link.
 *
 * @return array<int,array<string,string>>
 */
function wi_agent_evergreen_video_options() {
	return array(
		array(
			'id'    => 'mp4',
			'label' => __( 'I have a recorded MP4 to upload', 'webinar-ignition' ),
		),
		array(
			'id'    => 'record_studio',
			'label' => __( 'Record it in the studio, then use it as MP4', 'webinar-ignition' ),
		),
		array(
			'id'    => 'youtube_embed',
			'label' => __( 'YouTube / Vimeo link', 'webinar-ignition' ),
		),
		array(
			'id'    => 'decide_later',
			'label' => __( 'Upload the video later (draft for now)', 'webinar-ignition' ),
		),
	);
}

/**
 * Topic-based default recommendation for essential clarify slots (#A1268).
 *
 * @param string              $topic       Webinar topic.
 * @param string              $intent      User intent.
 * @param string              $slot_id     Catalog slot id.
 * @param array<string,mixed> $create_args Create args preview.
 * @return string Option id or ''.
 */
function wi_agent_guess_essential_clarify_recommendation( $topic, $intent, $slot_id, $create_args = array() ) {
	$hay = function_exists( 'mb_strtolower' )
		? mb_strtolower( trim( (string) $topic . ' ' . (string) $intent ), 'UTF-8' )
		: strtolower( trim( (string) $topic . ' ' . (string) $intent ) );
	switch ( (string) $slot_id ) {
		case 'webinar_format':
			if ( preg_match( '/\b(?:evergreen|autowebinar|dauerhaft|always on|jederzeit)\b/u', $hay ) ) {
				return 'evergreen';
			}
			if ( preg_match( '/\b(?:live|einmalig|termin|launch|workshop)\b/u', $hay ) ) {
				return 'live';
			}
			return 'live';
		case 'live_schedule':
			if ( preg_match( '/\b(?:urgent|sofort|morgen|next week|nächste woche|naechste woche)\b/u', $hay ) ) {
				return 'days_7';
			}
			if ( preg_match( '/\b(?:launch|release|premiere|ankündigung|ankuendigung)\b/u', $hay ) ) {
				return 'days_14';
			}
			return 'days_14';
		case 'reminder_count':
			// B (#A1291): ask instead of prefabbing 5. Recommend a lean 3-reminder cadence,
			// unless the host's words hint at a full/daily sequence.
			if ( preg_match( '/\b(?:full|komplett|komplette|daily|täglich|taeglich|jeden tag|every day|5|five|fünf|funf)\b/u', $hay ) ) {
				return 'reminders_5';
			}
			return 'reminders_3';
		case 'video_integration':
			// W5 (#A1289): recommend the BEST fit for the host's goal, not the cheapest.
			// A license the site lacks only adds a transparent price / free-trial badge on the
			// label (wi_agent_100ms_option_label) — it never downgrades the recommendation.
			if ( preg_match( '/\b(?:100ms|q\s*&\s*a|chat|interaktiv|interactive|community|coaching|workshop)\b/u', $hay ) ) {
				return '100ms';
			}
			if ( preg_match( '/\b(?:youtube|vimeo|slide|folien|presentation|präsentation|praesentation|embed)\b/u', $hay ) ) {
				return 'youtube_embed';
			}
			return '100ms';
		default:
			return '';
	}
}

/**
 * Mark recommended option + hint for essential clarify rows (#A1268).
 *
 * @param string              $topic       Webinar topic.
 * @param string              $intent      User intent.
 * @param array<string,mixed> $create_args Create args preview.
 * @param array<string,mixed> $row         Clarify row (by ref).
 */
function wi_agent_mark_clarify_recommendations( $topic, $intent, $create_args, &$row ) {
	$slot_id = isset( $row['id'] ) ? (string) $row['id'] : '';
	if ( '' === $slot_id || empty( $row['options'] ) || ! is_array( $row['options'] ) ) {
		return;
	}
	$rec = wi_agent_guess_essential_clarify_recommendation( $topic, $intent, $slot_id, $create_args );
	if ( '' === $rec ) {
		return;
	}
	$rec_label = '';
	foreach ( $row['options'] as $wi_opt_idx => $opt ) {
		if ( ! is_array( $opt ) || empty( $opt['id'] ) ) {
			continue;
		}
		if ( $opt['id'] === $rec ) {
			$row['options'][ $wi_opt_idx ]['recommended'] = true;
			$rec_label = isset( $opt['label'] ) ? (string) $opt['label'] : $rec;
		}
	}
	if ( '' !== $rec_label && '' !== trim( (string) $topic ) ) {
		$topic_hint = sprintf(
			/* translators: 1: webinar topic, 2: suggested option label */
			__( 'Suggested for "%1$s": %2$s', 'webinar-ignition' ),
			$topic,
			$rec_label
		);
		$row['hint'] = ! empty( $row['hint'] ) ? trim( (string) $row['hint'] . ' ' . $topic_hint ) : $topic_hint;
	}
}

/**
 * Whether a catalog slot still needs a host answer.
 *
 * @param string              $slot_id     Slot id.
 * @param string              $intent      User intent.
 * @param array<string,mixed> $create_args Create args.
 * @return bool
 */
function wi_agent_clarify_slot_ambiguous( $slot_id, $intent, $create_args ) {
	$intent = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $intent, 'UTF-8' ) : strtolower( (string) $intent );
	switch ( $slot_id ) {
		case 'audience_level':
			return ! preg_match( '/\b(?:beginner|anfänger|anfaenger|erfahren|experienced|mixed|gemischt)\b/u', $intent );
		case 'webinar_format':
			$type = isset( $create_args['type'] ) ? sanitize_key( (string) $create_args['type'] ) : '';
			if ( in_array( $type, array( 'live', 'evergreen' ), true ) ) {
				return false;
			}
			return ! preg_match( '/\b(?:evergreen|autowebinar|live|einmalig|dauerhaft)\b/u', $intent );
		case 'live_schedule':
			$type = isset( $create_args['type'] ) ? sanitize_key( (string) $create_args['type'] ) : '';
			if ( 'evergreen' === $type ) {
				return false;
			}
			if ( preg_match( '/\b(?:evergreen|autowebinar|dauerhaft)\b/u', $intent ) && ! preg_match( '/\blive\b/u', $intent ) ) {
				return false;
			}
			if ( ! empty( $create_args['start_offset_days'] ) && (int) $create_args['start_offset_days'] > 0 ) {
				return false;
			}
			// #E-055: a named day answers "when does it start?" just as well as a day count. Without
			// these two lines the host was asked for his date again although he had already said it.
			if ( ! empty( $create_args['start_date'] ) && class_exists( 'WI_Capability_Kernel' ) ) {
				$wi_date_info = WI_Capability_Kernel::parse_start_date_expression( $create_args['start_date'] );
				if ( 'ok' === $wi_date_info['status'] ) {
					return false;
				}
			}
			if ( preg_match( '/\b(?:starting\s+on|start\s+date)\s+\d{4}-\d{2}-\d{2}\b/u', $intent ) ) {
				return false;
			}
			if ( preg_match( '/\bin\s+(\d{1,2})\s+days?\b/u', $intent ) || preg_match( '/\b(\d{1,2})\s+days?\s+from\s+now\b/u', $intent ) ) {
				return false;
			}
			return true;
		case 'video_integration':
			if ( ! empty( $create_args['video'] ) ) {
				return false;
			}
			if ( preg_match( '/\b(?:100\s*ms|100ms|youtube|vimeo|embed|video_sdk)\b/u', $intent ) ) {
				return false;
			}
			return true;
		case 'style_focus':
			return wi_agent_clarify_slot_score( $intent, 'style_focus' ) < 2;
		case 'email_style':
			return wi_agent_clarify_slot_score( $intent, 'email_style' ) < 2;
		default:
			return true;
	}
}

/**
 * Merge host MC answers into wi_create_webinar args before apply (#A1233).
 *
 * @param array<string,mixed> $args    Create args.
 * @param array<string,mixed> $answers id => {choice,other}.
 * @return array<string,mixed>
 */
function wi_agent_apply_clarify_answers( $args, $answers ) {
	if ( ! is_array( $args ) || ! is_array( $answers ) || empty( $answers ) ) {
		return $args;
	}
	$args       = wi_agent_apply_mail_slot_clarify_answer( $args, $answers );
	$topic_bits = array();
	if ( ! empty( $args['topic'] ) ) {
		$topic_bits[] = sanitize_text_field( (string) $args['topic'] );
	}
	foreach ( $answers as $slot_id => $answer ) {
		if ( ! is_array( $answer ) ) {
			continue;
		}
		if ( ! empty( $answer['skipped'] ) ) {
			continue;
		}
		$other    = isset( $answer['other'] ) ? sanitize_text_field( (string) $answer['other'] ) : '';
		$choices  = array();
		if ( ! empty( $answer['choices'] ) && is_array( $answer['choices'] ) ) {
			foreach ( $answer['choices'] as $c ) {
				$choices[] = sanitize_key( (string) $c );
			}
		} elseif ( ! empty( $answer['choice'] ) ) {
			$choices[] = sanitize_key( (string) $answer['choice'] );
		}
		$choices = array_values( array_unique( array_filter( $choices ) ) );
		if ( empty( $choices ) && '' === $other ) {
			continue;
		}
		$labels = array();
		if ( ! empty( $answer['labels'] ) && is_array( $answer['labels'] ) ) {
			foreach ( $answer['labels'] as $lbl ) {
				$lbl = sanitize_text_field( (string) $lbl );
				if ( '' !== $lbl ) {
					$labels[] = $lbl;
				}
			}
		}
		if ( empty( $labels ) ) {
			foreach ( $choices as $choice ) {
				if ( 'other' === $choice && '' !== $other ) {
					$labels[] = $other;
					continue;
				}
				$lbl = wi_agent_clarify_choice_label( $slot_id, $choice );
				if ( '' !== $lbl ) {
					$labels[] = $lbl;
				}
			}
			if ( '' !== $other && ! in_array( $other, $labels, true ) && in_array( 'other', $choices, true ) ) {
				$labels[] = $other;
			}
		}
		$label = implode( '; ', array_unique( array_filter( $labels ) ) );
		if ( '' === $label ) {
			continue;
		}
		switch ( $slot_id ) {
			case 'topic_confirm':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				if ( 'use_suggested' === $choice && '' !== $label ) {
					if ( ! empty( $args['topic'] ) ) {
						$args['topic'] = $label;
					}
					if ( ! empty( $args['title'] ) ) {
						$args['title'] = $label;
					}
				} elseif ( '' !== $other ) {
					if ( ! empty( $args['topic'] ) ) {
						$args['topic'] = $other;
					} elseif ( ! empty( $args['title'] ) ) {
						$args['title'] = $other;
					}
				}
				break;
			case 'audience_level':
				$topic_bits[] = sprintf(
					/* translators: %s: audience level label */
					__( 'Audience: %s', 'webinar-ignition' ),
					$label
				);
				break;
			case 'webinar_format':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				if ( 'evergreen' === $choice ) {
					$args['type'] = 'evergreen';
				} elseif ( 'live' === $choice || 'live_preferred' === $choice ) {
					$args['type'] = 'live';
				}
				break;
			case 'live_schedule':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				$days   = 0;
				if ( 'days_7' === $choice ) {
					$days = 7;
				} elseif ( 'days_14' === $choice ) {
					$days = 14;
				} elseif ( 'days_30' === $choice ) {
					$days = 30;
				} elseif ( 'other' === $choice && '' !== $other && preg_match( '/(\d{1,2})/', $other, $m ) ) {
					$days = max( 1, min( 90, (int) $m[1] ) );
				}
				if ( $days > 0 ) {
					$args['start_offset_days'] = $days;
				}
				// #0t (2026-07-28): the free-text "other" answer can carry a clock time
				// alongside the day count (e.g. "in 10 days at 3pm") — pass it through the
				// same way start_offset_days is, instead of silently dropping it.
				if ( 'other' === $choice && '' !== $other && class_exists( 'WI_Capability_Kernel' ) ) {
					$time_info = WI_Capability_Kernel::parse_start_time_expression( $other );
					if ( 'ok' === $time_info['status'] ) {
						$args['start_time'] = $other;
					}
				}
				break;
			case 'reminder_count':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				if ( preg_match( '/^reminders_(\d+)$/', $choice, $rm ) ) {
					$args['reminders'] = max( 0, min( 5, (int) $rm[1] ) );
				}
				break;
			case 'video_integration':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				if ( '100ms' === $choice ) {
					$args['video'] = '100ms';
				} elseif ( 'youtube_embed' === $choice ) {
					$args['video'] = 'embed';
				}
				break;
			case 'style_focus':
				if ( ! in_array( 'neutral', $choices, true ) ) {
					$topic_bits[] = sprintf(
						/* translators: %s: style label */
						__( 'Style: %s', 'webinar-ignition' ),
						$label
					);
				}
				break;
			case 'email_style':
				$args['_email_style'] = implode( ',', $choices );
				$topic_bits[]         = sprintf(
					/* translators: %s: email tone label */
					__( 'Email tone: %s', 'webinar-ignition' ),
					$label
				);
				break;
			case 'landing_link':
				$choice = isset( $choices[0] ) ? $choices[0] : '';
				if ( 'existing_lp' === $choice && '' !== $other && class_exists( 'WI_Capability_Kernel' ) ) {
					$url = WI_Capability_Kernel::sanitize_mail_cta_url( $other );
					if ( '' !== $url ) {
						$args['mail_cta'] = $url;
					}
				}
				break;
			default:
				if ( 0 === strpos( (string) $slot_id, 'unassigned_content_' ) ) {
					$blocks = isset( $args['_intent_open_blocks'] ) && is_array( $args['_intent_open_blocks'] ) ? $args['_intent_open_blocks'] : array();
					$block  = isset( $blocks[ $slot_id ] ) && is_array( $blocks[ $slot_id ] ) ? $blocks[ $slot_id ] : array();
					$full   = isset( $block['full'] ) ? trim( (string) $block['full'] ) : '';
					$choice = isset( $choices[0] ) ? $choices[0] : '';
					if ( 'discard' === $choice ) {
						break;
					}
					if ( '' === $full && '' !== $other ) {
						$full = $other;
					} elseif ( '' !== $other && 'other' === $choice ) {
						$full = $other;
					}
					if ( '' === $full ) {
						break;
					}
					if ( 'title' === $choice ) {
						$t = sanitize_text_field( $full );
						if ( '' !== $t ) {
							$args['title'] = $t;
							$args['topic'] = $t;
						}
						break;
					}
					$mail_slot = 'signup';
					if ( 0 === strpos( $choice, 'mail_body_' ) ) {
						$tail = substr( $choice, 10 );
						if ( 'signup' === $tail ) {
							$mail_slot = 'signup';
						} else {
							$num = (int) $tail;
							if ( $num >= 1 && $num <= 5 ) {
								$mail_slot = $num;
							}
						}
					}
					if ( ! isset( $args['mail_edits'] ) || ! is_array( $args['mail_edits'] ) ) {
						$args['mail_edits'] = array();
					}
					$args['mail_edits'][] = array(
						'slot'  => $mail_slot,
						'field' => 'body',
						'value' => $full,
					);
					break;
				}
				if ( 0 === strpos( (string) $slot_id, 'mail_depth_' ) && '' !== $label ) {
					$mail_slot = sanitize_key( substr( (string) $slot_id, 11 ) );
					if ( '' !== $mail_slot ) {
						if ( ! isset( $args['_mail_slot_depth'] ) || ! is_array( $args['_mail_slot_depth'] ) ) {
							$args['_mail_slot_depth'] = array();
						}
						$args['_mail_slot_depth'][ $mail_slot ] = $label;
						if ( ! empty( $args['mail_edits'] ) && is_array( $args['mail_edits'] ) ) {
							foreach ( $args['mail_edits'] as $wi_me_idx => $edit ) {
								if ( ! is_array( $edit ) || (string) $edit['slot'] !== $mail_slot ) {
									continue;
								}
								if ( 'body' === ( isset( $edit['field'] ) ? sanitize_key( (string) $edit['field'] ) : '' ) ) {
									$prev = isset( $edit['value'] ) ? trim( (string) $edit['value'] ) : '';
									$args['mail_edits'][ $wi_me_idx ]['value'] = trim( $prev . ( '' !== $prev ? ' - ' : '' ) . $label );
								}
							}
						}
					}
				}
				break;
		}
	}
	if ( ! empty( $topic_bits ) ) {
		$args['topic'] = implode( '. ', array_unique( array_filter( $topic_bits ) ) );
		if ( ! isset( $args['text_conversion_booster'] ) && ! isset( $args['sprachmagier'] ) ) {
			$args['text_conversion_booster'] = true;
		}
	}
	if ( function_exists( 'wi_agent_build_clarify_dialog_block' ) ) {
		$dialog = wi_agent_build_clarify_dialog_block( array(), $answers );
		if ( '' !== $dialog ) {
			$args['_clarify_dialog'] = $dialog;
		}
	}
	return $args;
}

/**
 * Resolve a stored choice id to a human label.
 *
 * @param string $slot_id Slot id.
 * @param string $choice  Option id or "other".
 * @return string
 */
function wi_agent_clarify_choice_label( $slot_id, $choice ) {
	if ( 'other' === $choice ) {
		return '';
	}
	$catalog = wi_agent_clarify_catalog();
	if ( empty( $catalog[ $slot_id ]['options'] ) ) {
		return '';
	}
	foreach ( $catalog[ $slot_id ]['options'] as $opt ) {
		if ( ! empty( $opt['id'] ) && $opt['id'] === $choice ) {
			return isset( $opt['label'] ) ? (string) $opt['label'] : '';
		}
	}
	return '';
}

/**
 * Strip plain-text clarify lines from plan notes once MC UI carries them (#A1233).
 *
 * @param string[] $notes Plan notes.
 * @return string[]
 */
function wi_agent_filter_clarify_notes( $notes ) {
	$out = array();
	foreach ( (array) $notes as $note ) {
		if ( ! is_string( $note ) || '' === trim( $note ) ) {
			continue;
		}
		$score = 0;
		foreach ( array_keys( wi_agent_clarify_catalog() ) as $slot_id ) {
			$score = max( $score, wi_agent_clarify_slot_score( $note, $slot_id ) );
		}
		if ( $score >= 2 && ! preg_match( '/\b(?:parsed|regex|heuristic|dauerpuls|next pulse|best webinar)\b/i', $note ) ) {
			continue;
		}
		$out[] = $note;
	}
	return $out;
}

/**
 * Pull http(s) URLs from free text for agent/wizard harvest (#A1245).
 *
 * @param string $text Blob to scan.
 * @return array{website_url:string,social_urls:array<int,string>}
 */
function wi_agent_extract_urls_from_text( $text ) {
	$text         = (string) $text;
	$website_url  = '';
	$social_urls  = array();
	$social_hosts = '#(?:facebook|instagram|linkedin|twitter|x\.com|youtube|youtu\.be|tiktok|pinterest|threads\.net)#i';

	if ( preg_match_all( '#https?://[^\s<>"\'\)\]]+#i', $text, $matches ) ) {
		foreach ( $matches[0] as $raw_url ) {
			$url = esc_url_raw( rtrim( (string) $raw_url, '.,;:!?)' ) );
			if ( '' === $url ) {
				continue;
			}
			if ( preg_match( $social_hosts, $url ) ) {
				$social_urls[] = $url;
			} elseif ( '' === $website_url ) {
				$website_url = $url;
			} else {
				$social_urls[] = $url;
			}
		}
	}

	return array(
		'website_url' => $website_url,
		'social_urls'   => array_values( array_unique( array_filter( $social_urls ) ) ),
	);
}

/**
 * Format clarify MC answers as Q&A dialog for the shared AI engine (#A1245).
 *
 * @param array<int,array<string,mixed>> $questions Structured clarify questions.
 * @param array<string,mixed>           $answers   slot id => answer payload.
 * @return string
 */
function wi_agent_build_clarify_dialog_block( $questions, $answers ) {
	if ( ! is_array( $answers ) || empty( $answers ) ) {
		return '';
	}
	$lines = array();
	foreach ( (array) $questions as $q ) {
		if ( ! is_array( $q ) || empty( $q['id'] ) ) {
			continue;
		}
		$slot_id = sanitize_key( (string) $q['id'] );
		if ( empty( $answers[ $slot_id ] ) || ! is_array( $answers[ $slot_id ] ) ) {
			continue;
		}
		$answer = $answers[ $slot_id ];
		$labels = array();
		if ( ! empty( $answer['labels'] ) && is_array( $answer['labels'] ) ) {
			foreach ( $answer['labels'] as $lbl ) {
				$lbl = sanitize_text_field( (string) $lbl );
				if ( '' !== $lbl ) {
					$labels[] = $lbl;
				}
			}
		}
		if ( empty( $labels ) && ! empty( $answer['other'] ) ) {
			$labels[] = sanitize_text_field( (string) $answer['other'] );
		}
		if ( empty( $labels ) ) {
			continue;
		}
		$prompt = isset( $q['prompt'] ) ? sanitize_text_field( (string) $q['prompt'] ) : $slot_id;
		$lines[] = 'Q: ' . $prompt;
		$lines[] = 'A: ' . implode( '; ', array_unique( $labels ) );
	}
	if ( empty( $lines ) ) {
		foreach ( $answers as $slot_id => $answer ) {
			if ( ! is_array( $answer ) ) {
				continue;
			}
			$labels = array();
			if ( ! empty( $answer['labels'] ) && is_array( $answer['labels'] ) ) {
				foreach ( $answer['labels'] as $lbl ) {
					$lbl = sanitize_text_field( (string) $lbl );
					if ( '' !== $lbl ) {
						$labels[] = $lbl;
					}
				}
			}
			if ( ! empty( $answer['other'] ) ) {
				$labels[] = sanitize_text_field( (string) $answer['other'] );
			}
			if ( empty( $labels ) ) {
				continue;
			}
			$lines[] = 'Q: ' . sanitize_key( (string) $slot_id );
			$lines[] = 'A: ' . implode( '; ', array_unique( $labels ) );
		}
	}
	return implode( "\n", $lines );
}

/**
 * Format agent chat thread as dialog for generate_campaign_json (#A1245).
 *
 * @param array<int,array<string,mixed>> $thread Thread log from wi-agent-admin.js.
 * @return string
 */
function wi_agent_build_thread_dialog_block( $thread ) {
	if ( ! is_array( $thread ) || empty( $thread ) ) {
		return '';
	}
	$lines = array();
	foreach ( $thread as $entry ) {
		if ( ! is_array( $entry ) || empty( $entry['kind'] ) || 'chat' !== $entry['kind'] ) {
			continue;
		}
		$role = isset( $entry['role'] ) ? sanitize_key( (string) $entry['role'] ) : 'user';
		$text = isset( $entry['text'] ) ? sanitize_textarea_field( (string) $entry['text'] ) : '';
		if ( '' === $text ) {
			continue;
		}
		if ( 'user' === $role ) {
			$lines[] = 'Host: ' . $text;
		} else {
			$lines[] = 'Agent: ' . $text;
		}
	}
	return implode( "\n", $lines );
}
