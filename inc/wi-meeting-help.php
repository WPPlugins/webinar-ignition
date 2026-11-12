<?php
/**
 * The built-in meeting and streaming room, explained by the chat (Tobias 2026-11-08).
 *
 * Until now the host was sent OUT of the admin, to a help article, from the live console
 * dashboard and from the "Live Console" settings. A link out costs him the page he was on,
 * and the article cannot know which plan he owns. The same button now opens the built-in
 * chat with the question already typed and already sent, and the answer names his plan.
 *
 * One source for three things:
 *   - the button label and the prepared question (below),
 *   - the URL the button opens (wi_meeting_help_url),
 *   - the facts the chat may state (wi_agent_chat_meeting_section() in inc/wi-agent-chat.php,
 *     appended to the backend prompt AND the mini chat).
 *
 * A host who brings his own room (Zoom, Teams) is untouched: his own live_dash_url and
 * live_dash_btn_text still win, and only an empty field or the OLD default falls through
 * to the chat. That is deliberately no migration: the stored value stays as the host left it.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The label of the button in the live console.
 *
 * Wording fixed by Tobias 2026-11-08 ("Built in: meetings and streaming"). The copywriter
 * argued for "Built-in meetings and streaming" (hyphen, no colon); the colon is kept because
 * it is the host's own wording and it reads as a statement, not as a menu item.
 *
 * @return string
 */
function wi_meeting_help_button_label() {
	return __( 'Built in: meetings and streaming', 'webinar-ignition' );
}

/**
 * The question the button types into the chat. One question, both halves in one answer:
 * why the built-in room fits a webinar, and what the host's own license includes.
 *
 * @return string
 */
function wi_meeting_help_question() {
	return __( 'Why is the built-in meeting room right for my webinar, and what does my license include?', 'webinar-ignition' );
}

/**
 * The article the button used to open. Recognised, not rewritten: a campaign that still
 * carries this value (or the old label) is treated as "nothing chosen yet".
 *
 * @return string
 */
function wi_meeting_help_legacy_url() {
	return 'https://webinarignition.tawk.help/article/integrated-meeting-and-streaming-solution';
}

/**
 * The label default before 2026-11-08.
 *
 * @return string
 */
function wi_meeting_help_legacy_text() {
	return 'Use the build in meeting and streaming solution';
}

/**
 * Open the built-in chat with the prepared question, asked immediately.
 *
 * wi_idea prefills the composer and wi_ask=1 sends it without starting a fresh webinar
 * session (wi_idea_send=1 would throw the host's running draft away; the help question
 * must not do that). Both parameters are consumed by the page, so F5 does not ask twice.
 *
 * @return string Empty when the AI agent is switched off on this site.
 */
function wi_meeting_help_chat_url() {
	if ( function_exists( 'wi_agent_is_enabled' ) && ! wi_agent_is_enabled() ) {
		return '';
	}
	$url = add_query_arg(
		array(
			'page'    => 'webinarignition_agent',
			'wi_idea' => rawurlencode( wi_meeting_help_question() ),
			'wi_ask'  => '1',
		),
		admin_url( 'admin.php' )
	);
	return $url;
}

/**
 * Where the button goes: the host's own link, or the built-in chat.
 *
 * @param object|null $webinar_data Campaign option object.
 * @return string
 */
function wi_meeting_help_url( $webinar_data = null ) {
	$stored = ( is_object( $webinar_data ) && ! empty( $webinar_data->live_dash_url ) )
		? trim( (string) $webinar_data->live_dash_url )
		: '';

	if ( '' !== $stored && wi_meeting_help_legacy_url() !== $stored ) {
		return $stored;
	}

	$chat = wi_meeting_help_chat_url();
	return ( '' !== $chat ) ? $chat : wi_meeting_help_legacy_url();
}

/**
 * What the button says: the host's own wording, or the new default.
 *
 * @param object|null $webinar_data Campaign option object.
 * @return string
 */
function wi_meeting_help_text( $webinar_data = null ) {
	$stored = ( is_object( $webinar_data ) && ! empty( $webinar_data->live_dash_btn_text ) )
		? trim( (string) $webinar_data->live_dash_btn_text )
		: '';

	if ( '' !== $stored && wi_meeting_help_legacy_text() !== $stored ) {
		return $stored;
	}

	return wi_meeting_help_button_label();
}

/**
 * Does this campaign's button open the built-in chat (and not a room somewhere else)?
 *
 * @param object|null $webinar_data Campaign option object.
 * @return bool
 */
function wi_meeting_help_points_at_chat( $webinar_data = null ) {
	$chat = wi_meeting_help_chat_url();
	return ( '' !== $chat && wi_meeting_help_url( $webinar_data ) === $chat );
}

/**
 * MEETINGS AND STREAMING, WHAT IS BUILT IN (Tobias 2026-11-08).
 *
 * The console button "Built in: meetings and streaming" opens this chat with the question
 * already asked ("why is the built-in room right for my webinar, and what does my license
 * include?"). Without this section the agent would have to improvise about Zoom, and every
 * improvised sentence here is either a wrong plan claim or a claim about a competitor we
 * cannot keep. So: one section, both doors (backend prompt AND mini chat), facts only.
 *
 * The plan numbers come from inc/wi-plan-matrix.php (hms_seconds per plan), the Zoom numbers
 * from Zoom Support (checked 2026-11-08, quality B: provider source, rule named, method not
 * published). Two things are deliberately marked as NOT sayable: that Zoom works only as an
 * app (it has a browser client), and that an extra step costs attendance (no reliable figure).
 *
 * @return string
 */
function wi_agent_chat_meeting_section() {
	return "\n\n"
		. "MEETINGS AND STREAMING, WHAT IS BUILT IN (hard, Tobias 2026-11-08). The console button \"Built in: meetings and streaming\" opened this chat, so this message is usually the prepared question \"why is the built-in room right for my webinar, and what does my license include?\". Answer it in ONE answer, in his language, with the facts below and nothing else.\n"
		. "- THE ROOM IS A PAGE, NOT AN APP: the built-in room runs inside the webinar page itself, so the participant opens his link and is in, with no account and no installation, and the offer, the questions, the chat, the countdown and the checkout stay in that one window. If the campaign has an embedded video (YouTube, Vimeo, any iframe player) that works in every version including the free one, and for a host who only shows a recording it is the honest answer.\n"
		. "- WHAT HIS PLAN INCLUDES, read from the plan, never guessed: the free version on WordPress.org has NO built-in room (that spot shows an upgrade note). Essential includes the room with 5 minutes. Unlimited and the legacy Unlimited 2 Sites give 40 minutes per attendee per day. Plus and Plus VIP have no cap. Take the plan from the payload or from wi_status and name exactly that; never promise unlimited on Essential or Unlimited, and never invent a cap. These numbers come from the plan table (inc/wi-plan-matrix.php), not from a price list, so do not talk about money per plan.\n"
		. "- HE MAY KEEP HIS OWN ROOM: live_dash_url and live_dash_btn_text point that console button at his Zoom or Teams link, and his own values always win. Change them with the settings tool only when he asks, and never tell him Zoom or Teams is impossible here.\n"
		. "- WHAT YOU MAY SAY ABOUT ZOOM (Zoom Support, plan limits, checked 2026-11-08): a free Zoom meeting stops at 40 minutes and 100 participants; paid Zoom allows 100 (Pro), 300 (Business) and 500 (Enterprise) participants, and more needs a plan change or the Large Meeting add-on. Zoom also lets people join in the browser (Zoom Web App). So NEVER say Zoom works only as an app, and NEVER say that one extra step costs him participants: there is no reliable figure for that, and it would be a claim you cannot keep. What you CAN say is what our room does: everything in one window, no account, no download.\n"
		. "- ONE SENTENCE THAT CARRIES: our room keeps the participant on the page that sells, and the numbers above are what his plan opens. Do not compare prices with other tools, do not name a competitor's price, and do not talk about the technology behind the room (no provider names); the name of the feature is the built-in meeting and streaming room.\n"
		. "- IF HE WANTS TO TRY IT: the room is switched on in the campaign's video settings (the video integration choice), and a 5-minute cap on Essential is enough for one test with one participant, not for a broadcast. Say that plainly instead of letting him find out on the day.";
}
