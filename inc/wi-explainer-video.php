<?php
/**
 * WebinarIgnition — the clip ("Erklärvideo") a host can make in the campaign editor.
 *
 * WHAT THIS IS (Tobias 2026-10-14, re-aimed 2026-11-06): the host presses one button and gets a
 * short clip he can use where he would otherwise upload a video: on the registration page
 * (lp_cta_video_url) or on the thank-you page (ty_cta_video_url). It is NOT a recording of the
 * host and it shows no real screen of this site: it is a generated scene for mood, atmosphere
 * and a product in motion. On its own it changes NOTHING in the live room: no CTA, no coupon,
 * no checkout path is touched, and no campaign field is written by the clip itself.
 *
 * WHO MAKES THE CLIP: MiniMax-H3 through engy (Text → Clip). Video generation is not a chat
 * completion — it is an asynchronous task API in MiniMax's v2 shape on engy's own host:
 *
 *   POST {base}/v2/video_generation      {"model":"MiniMax-H3","content":[{"type":"text","text":"…"}],
 *                                         "duration":6,"ratio":"16:9"}   → {"task_id":"…","status":"queued"}
 *   GET  {base}/v2/query/video_generation/{task_id}
 *                                        → {"task":{"status":"queued|running|succeeded|failed", …,
 *                                                   "usage":{"video_seconds":6.0},
 *                                                   "content":{"url":"…","expires_at":…},
 *                                                   "error":null}}
 *   DELETE {base}/v2/video_generation/{task_id}   (a QUEUED task cancels at no charge; on a
 *                                                 finished task the SAME call deletes the task
 *                                                 AND its stored video file, so the link dies)
 *
 * Documented limits this file honours instead of guessing: duration is whole seconds, 4 to 15
 * (the API default is 5); resolution is 768P and the only one offered; the prompt may carry at
 * most 7,000 characters; a clip usually takes 10 to 20 minutes (MEASURED 2026-11-06 on three
 * clips: 12, 12 and 23 minutes, and two of the three needed a second attempt inside the
 * provider), so poll every 15 s; the download
 * link is signed, needs no key and works for 24 hours (polling the task again returns a fresh one);
 * the finished clip AND the text prompt are stored by the provider until the task is deleted —
 * video is explicitly NOT covered by zero data retention (see wi_explainer_video_privacy_notice()).
 *
 * THE KEY IS NEVER IN THIS FILE and never in a store we ship: it is read from the host's own
 * install (filter / wp-config constant / server environment / option) exactly like the other
 * provider keys in this plugin (wi_ai_get_wp_connector_api_key(), inc/wi-inclusive-tokens.php).
 * Without a key every function here degrades quietly: wi_explainer_video_provider_available()
 * answers false and the caller prints one honest sentence instead of calling anything.
 *
 * ONE SOURCE, ONE STEP: the panel in the campaign editor, the backend agent, the Mini agent and the MCP
 * connector all walk through the functions in this file — nobody builds a second request of
 * their own. The kernel tools are thin wrappers (inc/wi-capability-kernel.php), exactly like
 * wi_woo_offer_in_room → wi_woo_offer_setup().
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option holding the last tasks per campaign: array( campaign_id => state ).
 *
 * One option, written without autoload — the same shape the console already uses for per-host
 * side facts (WI_CTA_LINK_CHECKS_OPTION, inc/wi-cta-link-checks.php). It never touches the
 * campaign object itself: nothing existing is rewritten to remember a video.
 */
const WI_EXPLAINER_VIDEO_TASKS_OPTION = 'wi_explainer_video_tasks';

/** Provider host. Overridable with the option wi_explainer_video_api_base / the filter below. */
const WI_EXPLAINER_VIDEO_API_BASE = 'https://api.engy.ai';

/** The model that produces the clip (a task API, NOT a chat model). */
const WI_EXPLAINER_VIDEO_MODEL = 'MiniMax-H3';

/** Documented task limits (engy docs: duration 4 to 15 whole seconds). */
const WI_EXPLAINER_VIDEO_MIN_SECONDS = 4;
const WI_EXPLAINER_VIDEO_MAX_SECONDS = 15;
const WI_EXPLAINER_VIDEO_DEFAULT_SECONDS = 6;

/** Documented prompt limit (over it the provider answers 400). */
const WI_EXPLAINER_VIDEO_MAX_PROMPT_CHARS = 7000;

/** How long a stored task is kept before it is dropped from the option. */
const WI_EXPLAINER_VIDEO_TASK_TTL = 604800; // 7 days.

// ───────────────────────────────────────────────────────────────────────────────
// Key + availability — one source, read like every other provider key in WI.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_api_key' ) ) {
	/**
	 * The engy API key of THIS install, or '' when none is configured.
	 *
	 * Order (changed 2026-11-06, Tobias): filter → the key the host saved under WebinarIgnition,
	 * Settings, Video (AI) → wp-config constant → server/environment variable.
	 *
	 * The saved option comes FIRST because it is the only place a host without file access can
	 * reach, and it is the only place the admin screen writes. The constant and the environment
	 * variable stay behind it as a silent fallback for installs that already carry one; the admin
	 * screen no longer names either of them. The filter stays in front of everything for tests.
	 *
	 * @return string Never logged, never echoed, never sent anywhere but the provider host.
	 */
	function wi_explainer_video_api_key() {
		$key = trim( (string) apply_filters( 'wi_explainer_video_api_key', '' ) );
		if ( '' === $key ) {
			$key = trim( (string) get_option( 'wi_explainer_video_api_key', '' ) );
		}
		if ( '' === $key && defined( 'WI_ENGY_API_KEY' ) ) {
			$key = (string) WI_ENGY_API_KEY;
		}
		if ( '' === $key && defined( 'ENGY_API_KEY' ) ) {
			$key = (string) ENGY_API_KEY;
		}
		if ( '' === $key && function_exists( 'getenv' ) ) {
			// The provider's own documentation names ENGY_API_KEY; the WI_ prefix is accepted
			// too so one host can keep several providers apart in one environment.
			$key = (string) getenv( 'ENGY_API_KEY' );
			if ( '' === $key ) {
				$key = (string) getenv( 'WI_ENGY_API_KEY' );
			}
		}
		return trim( $key );
	}
}

if ( ! function_exists( 'wi_explainer_video_api_base' ) ) {
	/**
	 * Provider base URL without a trailing slash.
	 *
	 * @return string
	 */
	function wi_explainer_video_api_base() {
		$base = trim( (string) get_option( 'wi_explainer_video_api_base', '' ) );
		if ( '' === $base ) {
			$base = WI_EXPLAINER_VIDEO_API_BASE;
		}
		return rtrim( (string) apply_filters( 'wi_explainer_video_api_base', $base ), '/' );
	}
}

if ( ! function_exists( 'wi_explainer_video_provider_available' ) ) {
	/**
	 * Can this install create a clip at all? Answered from the key, nothing else.
	 *
	 * Deliberately NOT a network probe: a wrong answer here would show the host a button that
	 * cannot work, or hide a button that can. The first real call reports an unusable key
	 * honestly (401 → 'bad_key').
	 *
	 * @return bool
	 */
	function wi_explainer_video_provider_available() {
		return '' !== wi_explainer_video_api_key();
	}
}

if ( ! function_exists( 'wi_explainer_video_unavailable_notice' ) ) {
	/**
	 * The ONE sentence a caller shows when there is no key, says why, and where the key goes.
	 *
	 * Plain text on purpose: the agent (inc/wi-capability-kernel.php) and the chat put this into
	 * a JSON answer, where a link or markup would be noise. The panel uses the _html variant
	 * below, which says the same and makes the settings page a real link.
	 *
	 * Rewritten 2026-11-06 (Tobias): it used to send the host to an environment variable, to
	 * wp-config.php or to a filter, and a host without file access could reach none of them. The
	 * key is entered under WebinarIgnition, Settings now, so that is the only place named.
	 *
	 * @return string
	 */
	function wi_explainer_video_unavailable_notice() {
		return __( 'No engy key is set on this site, so no clip can be created here. The clip is made by MiniMax-H3 through engy, which needs its own key. Enter that key once in the Video (AI) group of WebinarIgnition, Settings, and this button works without any further change.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_explainer_video_unavailable_notice_html' ) ) {
	/**
	 * The same sentence as wi_explainer_video_unavailable_notice(), with the settings page as a
	 * link. Escapes its own output, so the caller echoes it as it is.
	 *
	 * @return string Safe HTML.
	 */
	function wi_explainer_video_unavailable_notice_html() {
		return sprintf(
			/* translators: %s: link to WebinarIgnition, Settings */
			__( 'No engy key is set on this site, so no clip can be created here. The clip is made by MiniMax-H3 through engy, which needs its own key. Enter that key once in the Video (AI) group of %s, and this button works without any further change.', 'webinar-ignition' ),
			'<a href="' . esc_url( admin_url( 'admin.php?page=webinarignition_settings' ) ) . '">' . esc_html__( 'WebinarIgnition, Settings', 'webinar-ignition' ) . '</a>'
		);
	}
}

if ( ! function_exists( 'wi_explainer_video_privacy_notice' ) ) {
	/**
	 * The privacy sentence that must stand next to the button (Tobias 2026-10-14).
	 *
	 * Not decoration: engy's own documentation says video is not covered by zero data retention —
	 * the finished clip and the text prompt stay stored with the task until it is deleted. A host
	 * who films customer material has to read this BEFORE he presses the button.
	 *
	 * @return string
	 */
	function wi_explainer_video_privacy_notice() {
		return __( 'Privacy: the clip and its description are stored by the provider (engy / MiniMax) until the task is deleted, this is NOT covered by zero data retention. Do not describe anything you may not hand over to a third party.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_explainer_video_price_per_second' ) ) {
	/**
	 * List price per second of produced video, in USD.
	 *
	 * The number is the one the host was shown (Tobias 2026-10-14: MiniMax-H3 at $0.03/second).
	 * It is only ever used to PRINT an estimate next to the button — the real charge comes from
	 * the provider. Filterable, so a price change needs no code change.
	 *
	 * @return float
	 */
	function wi_explainer_video_price_per_second() {
		return (float) apply_filters( 'wi_explainer_video_price_per_second', 0.03 );
	}
}

if ( ! function_exists( 'wi_explainer_video_ratio' ) ) {
	/**
	 * Aspect ratio of the clip. 16:9 is what a webinar room looks like; the API's own default
	 * is "adaptive". Only the seven documented values are ever sent.
	 *
	 * @return string
	 */
	function wi_explainer_video_ratio() {
		$allowed = array( 'adaptive', '21:9', '16:9', '4:3', '1:1', '3:4', '9:16' );
		$ratio   = (string) apply_filters( 'wi_explainer_video_ratio', '16:9' );
		return in_array( $ratio, $allowed, true ) ? $ratio : '16:9';
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// The description (prefilled) + the request body
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_default_prompt' ) ) {
	/**
	 * The prefilled description of the clip: a scene that can stand where the host would
	 * otherwise upload a video on the registration page or the thank-you page (Tobias 2026-11-06).
	 *
	 * Written in English because that is what the video model was trained on, and short enough
	 * to stay far under the 7,000-character limit. The host may edit every word of it in the
	 * panel, this is a starting point, not a fixed text.
	 *
	 * Chosen against the model's own weak spots. The scene started as a DARK auditorium and is now
	 * a BRIGHT one: measured on 2026-11-06, a dark room comes back almost black (82 to 86 percent
	 * of the pixels below code value 24), so a scene the host is meant to see must be lit. No
	 * faces, no hands and no small text, because those are what a generated clip breaks on, and
	 * nothing in it pretends to be this site.
	 *
	 * @return string
	 */
	function wi_explainer_video_default_prompt() {
		$prompt = __( 'Slow cinematic push through a bright, empty auditorium in daylight, sun through tall windows, warm light on the wooden stage, dust in the light, no people, no text in frame', 'webinar-ignition' );
		return (string) apply_filters( 'wi_explainer_video_default_prompt', $prompt );
	}
}

if ( ! function_exists( 'wi_explainer_video_suggest_context' ) ) {
	/**
	 * What the campaign itself says, as the raw material for three clip descriptions.
	 *
	 * Read SERVER side, out of the campaign (Tobias 2026-11-06): the browser only sends the id,
	 * so a text the host never saved cannot influence the suggestions, and no campaign text
	 * travels through the request.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,string> Field label => text (only the fields that have one).
	 */
	function wi_explainer_video_suggest_context( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$data = function_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $data ) ) {
			return array();
		}

		$map = array(
			'webinar title'        => 'appname',
			'headline'             => 'lp_main_headline',
			'sales copy'           => 'lp_sales_copy',
			'offer in one line'    => 'lp_offer_description',
			'webinar description'  => 'webinar_desc',
			'topic of the session' => 'webinar_subheadline',
		);
		$out = array();
		foreach ( $map as $label => $field ) {
			if ( ! isset( $data->$field ) || ! is_scalar( $data->$field ) ) {
				continue;
			}
			$text = trim( wp_strip_all_tags( (string) $data->$field ) );
			if ( '' === $text ) {
				continue;
			}
			// Enough for the model to catch the subject, short enough to stay cheap: one clip
			// description needs a theme, not the whole page.
			if ( function_exists( 'mb_substr' ) ) {
				$text = mb_substr( $text, 0, 600 );
			} else {
				$text = substr( $text, 0, 600 );
			}
			$out[ $label ] = $text;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_suggest' ) ) {
	/**
	 * Three clip descriptions written from THIS campaign's own texts (Tobias 2026-11-06).
	 *
	 * The model call goes through the ONE path the AI generator already walks:
	 * wi_ai_node_chat_request() (inc/wi-ai-node-client.php, called there at
	 * inc/wi-ai-genrator/wi-ai-generator.php:268) with task "webinar_content". No second
	 * provider, no second key, no own HTTP request.
	 *
	 * The rules in the prompt are the model's own weak spots, said plainly: no faces, no hands,
	 * no text in the frame, and never a claim to show the real interface or the host.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{ok:bool,suggestions:array<int,string>,error:string,notice:string}
	 */
	function wi_explainer_video_suggest( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		$out         = array(
			'ok'          => false,
			'suggestions' => array(),
			'error'       => '',
			'notice'      => '',
		);
		if ( $campaign_id < 1 ) {
			$out['error']  = 'no_campaign';
			$out['notice'] = __( 'No webinar was named, so no suggestions could be written.', 'webinar-ignition' );
			return $out;
		}
		if ( ! function_exists( 'wi_ai_node_chat_request' ) || ! function_exists( 'wi_ai_node_relay_enabled' ) || ! wi_ai_node_relay_enabled() ) {
			$out['error']  = 'no_ai';
			$out['notice'] = __( 'The assistant is not connected on this site, so it cannot write suggestions. Type the description yourself, the field works without it.', 'webinar-ignition' );
			return $out;
		}

		$context = wi_explainer_video_suggest_context( $campaign_id );
		if ( empty( $context ) ) {
			$out['error']  = 'no_texts';
			$out['notice'] = __( 'This webinar has no title or texts yet, so there is nothing to build a suggestion from. Write a headline or the sales copy first, or type the description yourself.', 'webinar-ignition' );
			return $out;
		}

		$lines = '';
		foreach ( $context as $label => $text ) {
			$lines .= $label . ': ' . $text . "\n";
		}

		$messages = array(
			array(
				'role'    => 'system',
				'content' => 'You write descriptions for a short AI generated video clip of 4 to 15 seconds. A webinar host uses that clip as the video on his registration page or his thank you page. Reply with ONLY a JSON array of exactly three strings. No markdown, no numbering, no explanation outside the array. Each string is ONE English sentence of 12 to 30 words that a video model can read as a scene. Hard rules for all three: no people, no faces, no hands, and no action performed by a person (never write "you", "he", "she", "someone"); no text, lettering or logos in the frame; never claim to show a real website, a real screen recording, the host himself or any interface. Describe instead what fits the topic: mood, atmosphere, light, material, a product in motion, a place. The three suggestions must differ from each other in scene, not just in wording. '
					. 'This model has measured weak spots (real test, 2026-11-06, three clips), so every one of the three suggestions must avoid them: choose BRIGHT, OPEN scenes, never a dark room (a dark room came back almost black, 82 to 86 percent of the pixels below code value 24). No screens and no screen content of any kind: a glowing screen does not glow, it comes back as a dark mirror. No lettering and no object that would have to be readable, such as a keyboard, a bottle or a sign, because those turn into featureless blocks. No detail that appears only at the edge of the frame, it disappears in the middle of the clip. One calm, slow camera move, not many movements. When in doubt choose matter, light, landscape or architecture instead of technology.',
			),
			array(
				'role'    => 'user',
				'content' => "This webinar:\n" . $lines . "\nWrite the three descriptions for it.",
			),
		);

		$answer = wi_ai_node_chat_request(
			$messages,
			array(
				'task'          => 'webinar_content',
				'max_tokens'    => 400,
				'timeout'       => 45,
				'units_estimate' => 5,
				'thinking'      => 'disabled',
			)
		);

		if ( ! is_array( $answer ) || empty( $answer['ok'] ) ) {
			$code = ( is_array( $answer ) && isset( $answer['error'] ) ) ? (string) $answer['error'] : '';
			$out['error'] = '' !== $code ? $code : 'failed';
			if ( 'quota_exceeded' === $code && function_exists( 'wi_inclusive_tokens_soft_stop_message' ) ) {
				$out['notice'] = wi_inclusive_tokens_soft_stop_message();
			} else {
				$out['notice'] = __( 'The assistant could not write suggestions right now. Nothing was started and nothing was charged. The description field still works, type the scene yourself or try again in a moment.', 'webinar-ignition' );
				if ( '' !== $code ) {
					$out['notice'] .= ' (' . $code . ')';
				}
			}
			return $out;
		}

		$suggestions = wi_explainer_video_parse_suggestions( isset( $answer['content'] ) ? (string) $answer['content'] : '' );
		if ( empty( $suggestions ) ) {
			$out['error']  = 'bad_answer';
			$out['notice'] = __( 'The assistant answered, but not with usable descriptions. Nothing was started. Try again, or type the scene yourself.', 'webinar-ignition' );
			return $out;
		}

		$out['ok']          = true;
		$out['suggestions'] = $suggestions;
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_parse_suggestions' ) ) {
	/**
	 * Turn the model's answer into up to three descriptions.
	 *
	 * Tolerant on purpose: the contract asks for a JSON array, but a model that wraps it in a
	 * code fence or writes a numbered list still answers with usable sentences, and throwing
	 * that away would only make the button look broken. Anything that is not a clean sentence
	 * is dropped, so nothing strange lands in the field.
	 *
	 * @param string $raw Model answer.
	 * @return array<int,string> At most three descriptions.
	 */
	function wi_explainer_video_parse_suggestions( $raw ) {
		$raw   = trim( (string) $raw );
		$items = array();
		if ( '' === $raw ) {
			return $items;
		}

		// 1) The asked-for shape: a JSON array somewhere in the answer.
		$start = strpos( $raw, '[' );
		$end   = strrpos( $raw, ']' );
		if ( false !== $start && false !== $end && $end > $start ) {
			$decoded = json_decode( substr( $raw, $start, $end - $start + 1 ), true );
			if ( is_array( $decoded ) ) {
				foreach ( $decoded as $entry ) {
					if ( is_string( $entry ) ) {
						$items[] = $entry;
					}
				}
			}
		}

		// 2) Fallback: one per line, with the numbering and bullets a model likes to add.
		if ( empty( $items ) ) {
			$lines = preg_split( '/\r\n|\r|\n/', $raw );
			foreach ( (array) $lines as $line ) {
				$line = trim( (string) $line );
				if ( '' === $line || '[' === $line || ']' === $line ) {
					continue;
				}
				// One pass is not enough: "3) - text" carries a number and a bullet.
				$line = (string) preg_replace( '/^(?:[-*\x{2022}\s]+|[0-9]{1,2}[.)]\s*)+/u', '', $line );
				$line = trim( $line, " \t\n\r\0\x0B\"'" );
				if ( '' !== $line ) {
					$items[] = $line;
				}
			}
		}

		$out = array();
		foreach ( $items as $item ) {
			$item = trim( (string) $item );
			$item = trim( $item, " \t\n\r\0\x0B\"'" );
			$item = (string) preg_replace( '/\s+/', ' ', $item );
			if ( strlen( $item ) < 20 ) {
				continue;
			}
			// A refusal is not a scene: the answer "I cannot help with that" would otherwise land
			// in the text field as if it were a description.
			if ( preg_match( '/^(i\s|sorry|as an ai\b|i cannot\b|i can\\\'t\b)/i', $item ) ) {
				continue;
			}
			if ( function_exists( 'mb_substr' ) ) {
				$item = mb_substr( $item, 0, 400 );
			} else {
				$item = substr( $item, 0, 400 );
			}
			$out[] = $item;
			if ( count( $out ) >= 3 ) {
				break;
			}
		}

		// The contract is three. One lonely sentence out of a confused answer is not a set of
		// suggestions, so it is not offered as one either.
		if ( count( $out ) < 2 ) {
			return array();
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_clamp_seconds' ) ) {
	/**
	 * Whole seconds inside the documented range. Empty/0/negative means "the default", not "4".
	 *
	 * @param mixed $seconds Requested length.
	 * @return int
	 */
	function wi_explainer_video_clamp_seconds( $seconds ) {
		$seconds = (int) $seconds;
		if ( $seconds < 1 ) {
			return WI_EXPLAINER_VIDEO_DEFAULT_SECONDS;
		}
		if ( $seconds < WI_EXPLAINER_VIDEO_MIN_SECONDS ) {
			return WI_EXPLAINER_VIDEO_MIN_SECONDS;
		}
		if ( $seconds > WI_EXPLAINER_VIDEO_MAX_SECONDS ) {
			return WI_EXPLAINER_VIDEO_MAX_SECONDS;
		}
		return $seconds;
	}
}

if ( ! function_exists( 'wi_explainer_video_clamp_prompt' ) ) {
	/**
	 * The description as it is really sent: trimmed, never empty, never over 7,000 characters.
	 *
	 * @param string $prompt Raw description from panel or agent.
	 * @return string
	 */
	function wi_explainer_video_clamp_prompt( $prompt ) {
		$prompt = trim( (string) $prompt );
		if ( '' === $prompt ) {
			$prompt = wi_explainer_video_default_prompt();
		}
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $prompt, 0, WI_EXPLAINER_VIDEO_MAX_PROMPT_CHARS );
		}
		return substr( $prompt, 0, WI_EXPLAINER_VIDEO_MAX_PROMPT_CHARS );
	}
}

if ( ! function_exists( 'wi_explainer_video_request_body' ) ) {
	/**
	 * The submit body, in exactly the shape the provider documents. Pure — no key, no network.
	 *
	 * Kept as its own function so the request can be checked without spending a cent: the keys
	 * and their values are the provider's contract, and a silent rename would only show up as a
	 * 400 minutes later in a host's console.
	 *
	 * @param string $prompt  Description.
	 * @param mixed  $seconds Requested length.
	 * @return array<string,mixed>
	 */
	function wi_explainer_video_request_body( $prompt, $seconds ) {
		return array(
			'model'    => WI_EXPLAINER_VIDEO_MODEL,
			'content'  => array(
				array(
					'type' => 'text',
					'text' => wi_explainer_video_clamp_prompt( $prompt ),
				),
			),
			'duration' => wi_explainer_video_clamp_seconds( $seconds ),
			'ratio'    => wi_explainer_video_ratio(),
		);
	}
}

if ( ! function_exists( 'wi_explainer_video_cost_estimate' ) ) {
	/**
	 * What the requested clip is expected to cost, in USD. An estimate for the host to read —
	 * never a claim about the bill (the provider holds the full duration up front and charges
	 * the seconds it really produced).
	 *
	 * @param mixed $seconds Requested length.
	 * @return float
	 */
	function wi_explainer_video_cost_estimate( $seconds ) {
		return round( wi_explainer_video_clamp_seconds( $seconds ) * wi_explainer_video_price_per_second(), 2 );
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// The three provider calls: submit → poll → cancel
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_http' ) ) {
	/**
	 * One place that talks to the provider. Returns a normalised envelope, never throws.
	 *
	 * @param string $method   GET|POST|DELETE.
	 * @param string $path     Path below the API base, e.g. '/v2/video_generation'.
	 * @param array  $body     Body for POST (already a PHP array), unused otherwise.
	 * @return array{ok:bool,code:string,status:int,data:array,error:string,notice:string}
	 */
	function wi_explainer_video_http( $method, $path, $body = array() ) {
		$out = array(
			'ok'     => false,
			'code'   => '',
			'status' => 0,
			'data'   => array(),
			'error'  => '',
			'notice' => '',
		);

		$key = wi_explainer_video_api_key();
		if ( '' === $key ) {
			$out['code']   = 'no_key';
			$out['error']  = 'no_key';
			$out['notice'] = wi_explainer_video_unavailable_notice();
			return $out;
		}
		if ( ! function_exists( 'wp_remote_request' ) ) {
			$out['code']   = 'no_http';
			$out['error']  = 'no_http';
			$out['notice'] = __( 'This site cannot reach the outside world from PHP (the WordPress HTTP API is missing), so no clip can be created here.', 'webinar-ignition' );
			return $out;
		}

		$args = array(
			'method'  => strtoupper( (string) $method ),
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
			),
		);
		if ( 'POST' === $args['method'] ) {
			$args['body'] = function_exists( 'wp_json_encode' ) ? wp_json_encode( $body ) : json_encode( $body ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- only reached when wp_json_encode() is missing.
		}

		$response = wp_remote_request( wi_explainer_video_api_base() . $path, $args );
		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			$out['code']   = 'http_error';
			$out['error']  = $response->get_error_message();
			$out['notice'] = __( 'The video service could not be reached from this site. Nothing was created and nothing was charged.', 'webinar-ignition' );
			return $out;
		}

		$status = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		$raw    = function_exists( 'wp_remote_retrieve_body' ) ? (string) wp_remote_retrieve_body( $response ) : '';
		$data   = json_decode( $raw, true );
		$data   = is_array( $data ) ? $data : array();

		$out['status'] = $status;
		$out['data']   = $data;

		// The provider's own message, when it sent one — that is what the host must read. Read it
		// BEFORE the status decides where we look: the provider also reports its own failures in
		// the BODY of a 200 (base_resp.status_code != 0), see the 2xx branch below.
		$api_msg = '';
		if ( isset( $data['error'] ) ) {
			$api_msg = is_array( $data['error'] )
				? (string) ( isset( $data['error']['message'] ) ? $data['error']['message'] : '' )
				: (string) $data['error'];
		}
		if ( '' === $api_msg && isset( $data['base_resp']['status_msg'] ) ) {
			$api_msg = (string) $data['base_resp']['status_msg'];
		}
		if ( '' === $api_msg && isset( $data['detail'] ) && is_string( $data['detail'] ) ) {
			$api_msg = (string) $data['detail'];
		}

		if ( $status >= 200 && $status < 300 ) {
			// #FUND2 (Prüfer 2026-10-14): HTTP 200 is NOT the same as "it worked". The provider puts
			// its own failure into the body and still answers 200 — e.g. {"error":…,
			// "base_resp":{"status_code":1004,"status_msg":…}}. That body used to fall through as a
			// success, so a submit without a task_id ended in "no_task_id" and a poll answered
			// status "unknown" with poll=false: the panel stopped asking, the host read "finished,
			// but no video" and never learned what the service had said. A non-zero status_code in
			// the body is an error like any other, and the honest answer is the service's own one.
			$base_code = isset( $data['base_resp']['status_code'] ) ? (int) $data['base_resp']['status_code'] : 0;
			if ( 0 === $base_code ) {
				$out['ok'] = true;
				return $out;
			}
			$out['code']   = 'api_error';
			$out['notice'] = sprintf(
				/* translators: %d: the provider's own error code from the response body */
				__( 'The video service reported an error for this request (its own code %d, sent with HTTP 200). Nothing was created.', 'webinar-ignition' ),
				$base_code
			);
			if ( '' !== $api_msg ) {
				$out['notice'] .= ' ' . sprintf(
					/* translators: %s: the provider's own error message */
					__( 'The service says: %s', 'webinar-ignition' ),
					$api_msg
				);
			}
			return $out;
		}

		switch ( $status ) {
			case 401:
			case 403:
				$out['code']   = 'bad_key';
				$out['notice'] = __( 'engy rejected the key of this site, so no clip could be created. Check the engy key and set it again.', 'webinar-ignition' );
				break;
			case 402:
				$out['code']   = 'no_credits';
				$out['notice'] = __( 'The engy account has too little credit for this clip, the provider holds the full length up front. Top the account up and press again.', 'webinar-ignition' );
				break;
			case 429:
				$out['code']   = 'too_many_open';
				// #FUND5 (Prüfer 2026-10-14): the way out of a full queue is cancelling a task that
				// is still WAITING — that is free of charge (the provider only charges produced
				// seconds, and a queued task has produced none). Saying only "wait" left the host
				// stuck with paid tasks and no move he could make himself.
				// #FUND-N1/N3 (Prüfer 2026-10-14): two things were wrong with the sentence itself.
				// (a) N3: a 429 does not prove a full queue — it can just as well be a plain rate
				// limit. The provider never told us a number, so we name none.
				// (b) N1: it pointed at THIS panel's "Cancel clip" button, and that button cannot
				// be there — whoever reads a 429 holds no clip in this webinar (the double-submit
				// guard refuses first) and state_put() stores no task, so the panel hides it. The
				// reachable doors are the panel of the webinar whose task is still queued and the
				// agent tool; both end in the same wi_explainer_video_cancel() call.
				$out['notice'] = __( 'The provider refuses another clip for now, usually because too many clips are already queued or running on this engy account. Cancelling a clip that is still queued costs nothing: open the webinar that holds it and press "Cancel clip" in its panel, or let the agent cancel it (wi_explainer_video_cancel), then press again. Waiting until some have finished works too.', 'webinar-ignition' );
				break;
			case 400:
				$out['code']   = 'bad_request';
				$out['notice'] = __( 'The provider refused the description or the length. Change the description (or the length) and press again.', 'webinar-ignition' );
				break;
			default:
				$out['code']   = 'provider_error';
				$out['notice'] = sprintf(
					/* translators: %d: HTTP status code returned by the video provider */
					__( 'The video service answered with an unexpected error (HTTP %d). Nothing was created.', 'webinar-ignition' ),
					$status
				);
				break;
		}
		if ( '' !== $api_msg ) {
			$out['notice'] .= ' ' . sprintf(
				/* translators: %s: the provider's own error message */
				__( 'The service says: %s', 'webinar-ignition' ),
				$api_msg
			);
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_submit' ) ) {
	/**
	 * Hand one clip to the provider. THE one submit step — panel, chat and MCP all come here.
	 *
	 * It writes NOTHING to a campaign and touches no CTA: it only starts a task and reports
	 * honestly whether it started. A failed submit is never charged by the provider.
	 *
	 * @param string $prompt  Description of the clip.
	 * @param mixed  $seconds Requested length in whole seconds (default 6).
	 * @return array{ok:bool,task_id:string,status:string,seconds:int,cost_estimate:float,model:string,code:string,notice:string,privacy:string}
	 */
	function wi_explainer_video_submit( $prompt, $seconds = WI_EXPLAINER_VIDEO_DEFAULT_SECONDS ) {
		$seconds = wi_explainer_video_clamp_seconds( $seconds );

		$out = array(
			'ok'            => false,
			'task_id'       => '',
			// queued | running | succeeded | failed — the provider's own words, unchanged.
			'status'        => '',
			'seconds'       => $seconds,
			'cost_estimate' => wi_explainer_video_cost_estimate( $seconds ),
			'model'         => WI_EXPLAINER_VIDEO_MODEL,
			'code'          => '',
			'notice'        => '',
			'privacy'       => wi_explainer_video_privacy_notice(),
		);

		$http = wi_explainer_video_http( 'POST', '/v2/video_generation', wi_explainer_video_request_body( $prompt, $seconds ) );
		if ( empty( $http['ok'] ) ) {
			$out['code']   = (string) $http['code'];
			$out['notice'] = (string) $http['notice'];
			return $out;
		}

		$data    = isset( $http['data'] ) && is_array( $http['data'] ) ? $http['data'] : array();
		$task_id = isset( $data['task_id'] ) ? trim( (string) $data['task_id'] ) : '';
		if ( '' === $task_id ) {
			$out['code']   = 'no_task_id';
			$out['notice'] = __( 'The video service accepted the request but sent no task id back, so this clip cannot be followed. Nothing was created.', 'webinar-ignition' );
			return $out;
		}

		$out['ok']      = true;
		$out['task_id'] = $task_id;
		$out['status']  = isset( $data['status'] ) ? (string) $data['status'] : 'queued';
		$out['notice']  = sprintf(
			/* translators: 1: the provider's task id, 2: length in seconds */
			__( 'The clip was handed to the video service (task %1$s, %2$d seconds). It is queued now and usually takes 10 to 20 minutes, sometimes longer, and the service sometimes repeats the job on its own. The state can be read again any time, and you do not have to keep this page open.', 'webinar-ignition' ),
			$task_id,
			$seconds
		);
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_poll' ) ) {
	/**
	 * Read the state of one task, and — once it is finished — the link to the MP4.
	 *
	 * Polling a finished task returns a FRESH download link, which matters: the signed link
	 * works for 24 hours only, so the panel asks again instead of storing an expired URL.
	 *
	 * @param string $task_id Task id from wi_explainer_video_submit().
	 * @return array{ok:bool,task_id:string,status:string,url:string,expires_at:int,video_seconds:float,code:string,notice:string}
	 */
	function wi_explainer_video_poll( $task_id ) {
		$task_id = trim( (string) $task_id );

		$out = array(
			'ok'            => false,
			'task_id'       => $task_id,
			'status'        => '',
			'url'           => '',
			'expires_at'    => 0,
			'video_seconds' => 0.0,
			'code'          => '',
			'notice'        => '',
		);

		if ( '' === $task_id ) {
			$out['code']   = 'no_task_id';
			$out['notice'] = __( 'No video task belongs to this webinar yet.', 'webinar-ignition' );
			return $out;
		}

		$http = wi_explainer_video_http( 'GET', '/v2/query/video_generation/' . rawurlencode( $task_id ) );
		if ( empty( $http['ok'] ) ) {
			$out['code']   = (string) $http['code'];
			$out['notice'] = (string) $http['notice'];
			return $out;
		}

		$data = isset( $http['data'] ) && is_array( $http['data'] ) ? $http['data'] : array();
		$task = isset( $data['task'] ) && is_array( $data['task'] ) ? $data['task'] : array();

		$out['ok']     = true;
		$out['status'] = isset( $task['status'] ) ? (string) $task['status'] : 'unknown';
		if ( isset( $task['task_id'] ) && '' !== trim( (string) $task['task_id'] ) ) {
			$out['task_id'] = trim( (string) $task['task_id'] );
		}
		if ( isset( $task['usage']['video_seconds'] ) ) {
			$out['video_seconds'] = (float) $task['usage']['video_seconds'];
		}
		if ( isset( $task['content']['url'] ) ) {
			$out['url'] = (string) $task['content']['url'];
		}
		if ( isset( $task['content']['expires_at'] ) ) {
			$out['expires_at'] = (int) $task['content']['expires_at'];
		}

		// One honest sentence per state — and for "failed" the provider's own reason, never a
		// guessed one. A failed or cancelled task is not charged.
		switch ( $out['status'] ) {
			case 'queued':
				$out['notice'] = __( 'The clip is queued and waits for a free GPU. It usually takes 10 to 20 minutes, sometimes longer, and the service sometimes repeats the job on its own. Ask again later, the page can be closed in the meantime.', 'webinar-ignition' );
				break;
			case 'running':
				$out['notice'] = __( 'The clip is being produced now. It usually takes 10 to 20 minutes, sometimes longer. Ask again later, the page can be closed in the meantime.', 'webinar-ignition' );
				break;
			case 'succeeded':
				$out['notice'] = __( 'The clip is finished. The link works for 24 hours; asking again returns a fresh one.', 'webinar-ignition' );
				break;
			case 'failed':
				$reason = '';
				if ( isset( $task['error'] ) ) {
					$reason = is_array( $task['error'] )
						? (string) ( isset( $task['error']['message'] ) ? $task['error']['message'] : '' )
						: (string) $task['error'];
				}
				$out['code']   = 'task_failed';
				$out['notice'] = __( 'The clip failed and was not charged.', 'webinar-ignition' );
				if ( '' !== $reason ) {
					$out['notice'] .= ' ' . sprintf(
						/* translators: %s: the provider's own reason for the failure */
						__( 'The service says: %s', 'webinar-ignition' ),
						$reason
					);
				}
				break;
			default:
				$out['notice'] = sprintf(
					/* translators: %s: the task status the provider reported */
					__( 'The video service reports the state "%s".', 'webinar-ignition' ),
					$out['status']
				);
				break;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_cancel' ) ) {
	/**
	 * Cancel a QUEUED task (free of charge) — or delete a task that is already done.
	 *
	 * The provider documents ONE call for both: DELETE on the task. On a task that is still
	 * waiting it cancels it at no charge (no second was ever produced); on a task that already
	 * produced a clip the SAME call deletes the task AND its stored video file — which is how a
	 * host gets the clip off the provider's storage again. The sentence therefore depends on the
	 * state, and it must not promise a free stop once production has begun: nobody here can see
	 * the provider's bill. That is why the caller passes what the state really is.
	 *
	 * @param string $task_id Task id.
	 * @param string $status  The state this task was in (queued|running|succeeded|failed|'').
	 *                        Decides the honest sentence; '' means "not known", and then the
	 *                        answer says only what the call itself did.
	 * @return array{ok:bool,code:string,notice:string}
	 */
	function wi_explainer_video_cancel( $task_id, $status = '' ) {
		$task_id = trim( (string) $task_id );

		$out = array(
			'ok'     => false,
			'code'   => '',
			'notice' => '',
		);
		if ( '' === $task_id ) {
			$out['code']   = 'no_task_id';
			$out['notice'] = __( 'No video task belongs to this webinar yet.', 'webinar-ignition' );
			return $out;
		}

		$http = wi_explainer_video_http( 'DELETE', '/v2/video_generation/' . rawurlencode( $task_id ) );
		if ( empty( $http['ok'] ) ) {
			$out['code']   = (string) $http['code'];
			$out['notice'] = (string) $http['notice'];
			return $out;
		}

		$out['ok'] = true;
		switch ( strtolower( trim( (string) $status ) ) ) {
			case 'queued':
				$out['notice'] = __( 'The queued task was cancelled at no charge.', 'webinar-ignition' );
				break;
			case 'running':
				// Honest limit: the call deletes the task, but the provider may already have
				// produced (and billed) seconds. Promising "no charge" here would be a lie.
				$out['notice'] = __( 'The task was deleted at the provider. If the clip was already being produced by then, the provider may still bill the seconds it produced. That is the provider\'s bill, not something this plugin can promise away.', 'webinar-ignition' );
				break;
			case 'succeeded':
				// #FUND-P5 (Prüfer 2026-11-02): the provider's copy goes, a kept copy stays. Saying
				// "the clip is gone" would be wrong since the media library holds its own file.
				$out['notice'] = __( 'The task and the provider\'s copy were deleted at the provider, so the signed link does not work any more and the stored description is gone. A clip that was saved in your own media library stays there.', 'webinar-ignition' );
				break;
			default:
				$out['notice'] = __( 'The task was deleted at the provider.', 'webinar-ignition' );
				break;
		}
		return $out;
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// State: the last task per campaign (so a reload does not lose it)
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_tasks_all' ) ) {
	/**
	 * Every stored task, oldest entries pruned and dead links dropped. Read-only.
	 *
	 * #FUND3 (Prüfer 2026-10-14): the expiry check used to live ONLY in state_put(), so it only
	 * ever ran when something was written. A host who opened the editor the next day read the
	 * stored row straight out of the option and got yesterday's signed link — a dead MP4 URL in
	 * the player. The same rule therefore stands at the READ gate every reader walks through
	 * (state_get → tasks_all): a link past its own expires_at is worthless, so it is emptied
	 * here, exactly like state_put does it. The task itself stays (its state and its sentence
	 * are still true); only the URL and its expiry go.
	 *
	 * @return array<int,array<string,mixed>> Keyed by campaign id.
	 */
	function wi_explainer_video_tasks_all() {
		$all = get_option( WI_EXPLAINER_VIDEO_TASKS_OPTION, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}
		$cutoff = time() - WI_EXPLAINER_VIDEO_TASK_TTL;
		$now    = time();
		$out    = array();
		foreach ( $all as $campaign_id => $state ) {
			$campaign_id = absint( $campaign_id );
			if ( $campaign_id < 1 || ! is_array( $state ) ) {
				continue;
			}
			$stamp = isset( $state['updated_at'] ) ? (int) $state['updated_at'] : 0;
			// #FUND-P3 (Prüfer 2026-11-02): a clip we keep in the media library is not "old news".
			// The 7-day TTL dropped the row while the file stayed, so the host lost his clip after
			// a week although it was still there. Kept rows stay as long as the file exists.
			$kept  = isset( $state['attachment_id'] ) ? absint( $state['attachment_id'] ) : 0;
			if ( $stamp > 0 && $stamp < $cutoff && $kept < 1 ) {
				continue;
			}
			if ( isset( $state['expires_at'] ) && (int) $state['expires_at'] > 0 && (int) $state['expires_at'] < $now ) {
				$state['url']        = '';
				$state['expires_at'] = 0;
			}
			// A clip we kept ourselves never expires, whatever the provider link did: read the
			// media-library URL back, so a host who opens the editor next month still sees it.
			// #FUND-P4 (Prüfer 2026-11-02): when the attachment was deleted in the media library,
			// the marker goes too — otherwise the panel and the chat claim a saved clip that is
			// not there any more.
			if ( $kept > 0 ) {
				$local = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $kept ) : '';
				if ( '' !== $local ) {
					$state['url']        = $local;
					$state['expires_at'] = 0;
				} else {
					// #FUND-P9: the attachment is gone, so the local URL is dead too. Leaving it
					// here gave the panel a 404 player and hid a fresh provider link behind it.
					$state['attachment_id'] = 0;
					if ( isset( $state['expires_at'] ) && 0 === (int) $state['expires_at'] ) {
						$state['url'] = '';
					}
				}
			}
			$out[ $campaign_id ] = $state;
		}
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_state_get' ) ) {
	/**
	 * The last clip of one campaign, or array() when there is none.
	 *
	 * Reads through wi_explainer_video_tasks_all(), so a link that is past its own expiry is
	 * already emptied here (#FUND3) — the host never gets a dead player out of this function.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed>
	 */
	function wi_explainer_video_state_get( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$all = wi_explainer_video_tasks_all();
		return isset( $all[ $campaign_id ] ) && is_array( $all[ $campaign_id ] ) ? $all[ $campaign_id ] : array();
	}
}

if ( ! function_exists( 'wi_explainer_video_running_task' ) ) {
	/**
	 * The clip of this campaign that is still on its way, or array() when there is none.
	 *
	 * #FUND1 (Prüfer 2026-10-14): one campaign remembers ONE task (that is the point — the host
	 * finds HIS clip again after a reload). A second submit therefore does not create a second
	 * clip beside the first; it OVERWRITES the stored task, and the first paid clip becomes
	 * unfindable — no status, no link, no cancel, nothing but the bill. The guard has to sit in
	 * front of every submit, and it has to ask the SAME question on both doors (panel and chat),
	 * so it lives here once and is read by wi_explainer_video_ajax_submit() and by the kernel
	 * tool wi_explainer_video.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed> The stored state while its status is queued|running, else array().
	 */
	function wi_explainer_video_running_task( $campaign_id ) {
		$state = wi_explainer_video_state_get( $campaign_id );
		$status = isset( $state['status'] ) ? (string) $state['status'] : '';
		return in_array( $status, array( 'queued', 'running' ), true ) ? $state : array();
	}
}

if ( ! function_exists( 'wi_explainer_video_state_put' ) ) {
	/**
	 * Remember the state of a campaign's last clip.
	 *
	 * Additive by construction: it writes ONE option of its own and never the campaign object —
	 * a video was made, so nothing of the host's setup may change because of it.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $state       Partial state; only the known keys are stored.
	 * @return array<string,mixed> The stored state.
	 */
	function wi_explainer_video_state_put( $campaign_id, $state ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! is_array( $state ) ) {
			return array();
		}

		$all     = wi_explainer_video_tasks_all();
		$current = isset( $all[ $campaign_id ] ) ? (array) $all[ $campaign_id ] : array();
		$stored  = array(
			'task_id'    => isset( $state['task_id'] ) ? (string) $state['task_id'] : (string) ( isset( $current['task_id'] ) ? $current['task_id'] : '' ),
			'status'     => isset( $state['status'] ) ? (string) $state['status'] : (string) ( isset( $current['status'] ) ? $current['status'] : '' ),
			'url'        => isset( $state['url'] ) ? (string) $state['url'] : (string) ( isset( $current['url'] ) ? $current['url'] : '' ),
			'expires_at' => isset( $state['expires_at'] ) ? (int) $state['expires_at'] : (int) ( isset( $current['expires_at'] ) ? $current['expires_at'] : 0 ),
			'prompt'     => isset( $state['prompt'] ) ? (string) $state['prompt'] : (string) ( isset( $current['prompt'] ) ? $current['prompt'] : '' ),
			'seconds'    => isset( $state['seconds'] ) ? (int) $state['seconds'] : (int) ( isset( $current['seconds'] ) ? $current['seconds'] : 0 ),
			'notice'     => isset( $state['notice'] ) ? (string) $state['notice'] : (string) ( isset( $current['notice'] ) ? $current['notice'] : '' ),
			'code'       => isset( $state['code'] ) ? (string) $state['code'] : '',
			// The media-library attachment of a finished clip (0 = not saved yet). It survives
			// every later poll: the signed provider link comes and goes, this one stays.
			'attachment_id' => isset( $state['attachment_id'] ) ? absint( $state['attachment_id'] ) : (int) ( isset( $current['attachment_id'] ) ? absint( $current['attachment_id'] ) : 0 ),
			'updated_at' => time(),
		);
		// A link that is older than its own expiry is worthless — drop it, so the host is never
		// offered a dead MP4 URL from yesterday.
		if ( '' !== $stored['url'] && $stored['expires_at'] > 0 && $stored['expires_at'] < time() ) {
			$stored['url']        = '';
			$stored['expires_at'] = 0;
		}

		$all[ $campaign_id ] = $stored;
		update_option( WI_EXPLAINER_VIDEO_TASKS_OPTION, $all, false );
		return $stored;
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// Keeping a finished clip: one download into the media library (Tobias 2026-11-02)
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_keep_clip' ) ) {
	/**
	 * Take a finished clip out of the provider's 24-hour link and into the site's own media library.
	 *
	 * WHY (Tobias 2026-11-02): the signed MP4 link dies after 24 hours. A host who wants to show
	 * the clip to sales or put it in a post would come back to a dead player. Saving the file once
	 * inside the media library makes it stay, and the panel then plays our OWN URL, which never
	 * expires. It costs the host nothing extra: the provider charges for producing, not for
	 * downloading.
	 *
	 * WHERE IT RUNS: at the one moment a clip is really finished — right after a successful
	 * poll, on both doors (the panel under the video field and the kernel tool). It never runs on
	 * submit, never on a
	 * queued or running task, and never twice: the attachment id in the state is the marker.
	 *
	 * HONEST LIMITS, and what happens instead of guessing:
	 * - No media functions (WP scaffolding missing, e.g. a bare harness): the provider link is
	 *   kept and the sentence stays the 24-hour one. Nothing breaks.
	 * - Download or sideload fails: the state keeps the provider link AND carries one extra
	 *   sentence saying the clip could not be kept, so the host knows he has to fetch it today.
	 * - The clip is a generated scene, so the file is stored as a normal attachment of the site,
	 *   owned by nobody in particular (post_parent 0). It changes nothing in the room.
	 *
	 * #FUND-P1 (Prüfer 2026-11-02): the two doors built their state from the PROVIDER answer only,
	 * so attachment_id was always 0 here and every poll downloaded the whole clip again (measured:
	 * three polls, three attachments, two orphans). The function now reads the stored state itself:
	 * a door cannot forget the marker, because the door does not have to know it.
	 *
	 * #FUND-P2: the media functions live in wp-admin/includes/*.php, which an admin-ajax request
	 * loads but a REST/MCP request does not. Both are loaded here, once, before they are needed.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $state       State as the poll wrote it (status, url, expires_at, notice).
	 * @return array The state to store: with attachment_id/local url when saved, unchanged besides
	 *               one sentence when it could not be saved.
	 */
	function wi_explainer_video_keep_clip( $campaign_id, $state ) {
		$campaign_id = absint( $campaign_id );
		$state       = is_array( $state ) ? $state : array();
		$status      = isset( $state['status'] ) ? (string) $state['status'] : '';

		// Only a finished clip has a file to keep — and only the host's own webinar may store it.
		if ( 'succeeded' !== $status || $campaign_id < 1 ) {
			return $state;
		}

		// The marker lives in the stored state, not in the answer of this one poll (#FUND-P1).
		// #FUND-1 (Prüfer 2026-11-06): an attachment belongs to EXACTLY ONE task. Before this
		// guard a campaign that had already kept clip A handed A back for clip B as well: the poll
		// of B wrote "succeeded", the fresh provider URL of B was thrown away, and "Use this clip"
		// put A on the participant page while the panel reported B as finished. The paid second
		// clip was gone without a trace. So the stored attachment is only ours when the stored
		// task is the task we are looking at right now.
		$asked_task = isset( $state['task_id'] ) ? trim( (string) $state['task_id'] ) : '';
		$have_id    = isset( $state['attachment_id'] ) ? absint( $state['attachment_id'] ) : 0;
		$stored     = array();
		if ( function_exists( 'wi_explainer_video_state_get' ) ) {
			$stored = wi_explainer_video_state_get( $campaign_id );
		}
		$stored_task = isset( $stored['task_id'] ) ? trim( (string) $stored['task_id'] ) : '';
		if ( $have_id < 1 && isset( $stored['attachment_id'] ) ) {
			$have_id = absint( $stored['attachment_id'] );
		}
		if ( $have_id > 0 && ( '' === $asked_task || $stored_task !== $asked_task ) ) {
			// Not this task's file. Leaving it out means the new task is downloaded and kept on
			// its own, which is the whole point.
			$have_id = 0;
		}
		if ( $have_id > 0 ) {
			// Already ours. The polling step writes a fresh signed link every time; ours must win,
			// because it is the one that survives tomorrow.
			$local = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $have_id ) : '';
			if ( '' !== $local ) {
				$state['attachment_id'] = $have_id;
				$state['url']           = $local;
				$state['expires_at']    = 0;
				return $state;
			}
			// The attachment is gone (deleted in the media library): fall through and store again,
			// as long as the provider link is still alive.
		}

		$source = isset( $state['url'] ) ? (string) $state['url'] : '';
		if ( '' === $source ) {
			return $state;
		}
		// A non-expiring URL is already a local one (some other install stored it): nothing to do.
		if ( 0 === (int) ( isset( $state['expires_at'] ) ? $state['expires_at'] : 0 ) ) {
			return $state;
		}

		// #FUND-P2: a REST or MCP request never loaded these, and without them the function
		// silently did nothing there while the prompt promised a saved clip.
		$includes_loaded = true;
		foreach ( array( 'file.php', 'image.php', 'media.php' ) as $wi_inc ) {
			$wi_inc_path = ABSPATH . 'wp-admin/includes/' . $wi_inc;
			if ( ! function_exists( 'media_handle_sideload' ) && file_exists( $wi_inc_path ) ) {
				require_once $wi_inc_path;
			}
		}
		unset( $wi_inc, $wi_inc_path );
		if ( ! function_exists( 'wp_tempnam' ) || ! function_exists( 'media_handle_sideload' ) || ! function_exists( 'wp_remote_get' ) ) {
			$includes_loaded = false;
		}
		if ( ! $includes_loaded ) {
			return $state;
		}

		$notice = isset( $state['notice'] ) ? (string) $state['notice'] : '';

		// #FUND-P7 (Prüfer 2026-11-02): one download per clip, even when the panel polls every 15
		// seconds and the chat asks at the same moment. A short lock in the database; whoever holds
		// it does the work, the other call returns what it has and the next poll finds the file.
		$lock = 'wi_explainer_video_keep_' . $campaign_id;
		if ( function_exists( 'get_transient' ) && false !== get_transient( $lock ) ) {
			return $state;
		}
		// 300 s, not 120: the lock has to outlive the download timeout (180 s) plus the sideload,
		// otherwise the next 15-second poll starts a second download mid-flight (#FUND-P8).
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $lock, 1, 300 );
		}

		// A long download inside an admin request: give PHP the room instead of dying halfway
		// through with a temp file on disk and a state that still says "running".
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- many hosts forbid it; a refusal is not an error here.
		}

		// Streamed straight into a temp file with a hard byte ceiling, so a wrong URL cannot fill
		// the disk: wp_remote_get stops writing at the limit instead of loading it all first.
		$tmp      = wp_tempnam( 'wi-explainer-clip.mp4' );
		$response = wp_remote_get(
			$source,
			array(
				'timeout'             => 180,
				'stream'              => true,
				'filename'            => $tmp,
				'limit_response_size' => 104857600, // 100 MB.
			)
		);
		$code    = ( function_exists( 'wp_remote_retrieve_response_code' ) && ! ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) )
			? (int) wp_remote_retrieve_response_code( $response )
			: 0;
		$bytes   = ( is_string( $tmp ) && file_exists( $tmp ) ) ? (int) filesize( $tmp ) : 0;
		// #FUND-P10: a stream that hit the byte ceiling is TRUNCATED, not saved. Before the limit
		// was enforced while streaming, such a file was rejected afterwards; now the check is here.
		$failed  = ( 200 !== $code || $bytes < 1024 || $bytes >= 104857600 );

		if ( $failed ) {
			if ( is_string( $tmp ) && file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $lock );
			}
			$state['notice'] = $notice . ' ' . __( 'The clip could not be saved into the media library, so the link above works for 24 hours only. Fetch the file today if you want to keep it.', 'webinar-ignition' );
			return $state;
		}

		$file_array = array(
			'name'     => 'wi-explainer-clip-' . $campaign_id . '-' . gmdate( 'Ymd-His' ) . '.mp4',
			'tmp_name' => $tmp,
		);
		$title      = sprintf(
			/* translators: %d: the webinar (campaign) id this clip belongs to */
			__( 'Explainer clip of webinar %d', 'webinar-ignition' ),
			$campaign_id
		);
		$attachment_id = media_handle_sideload( $file_array, 0, $title );

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $attachment_id ) ) {
			if ( is_string( $tmp ) && file_exists( $tmp ) ) {
				wp_delete_file( $tmp );
			}
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $lock );
			}
			$state['notice'] = $notice . ' ' . __( 'The clip could not be saved into the media library, so the link above works for 24 hours only. Fetch the file today if you want to keep it.', 'webinar-ignition' );
			return $state;
		}

		$local = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( (int) $attachment_id ) : '';
		if ( '' === $local ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( $lock );
			}
			$state['notice'] = $notice . ' ' . __( 'The clip could not be saved into the media library, so the link above works for 24 hours only. Fetch the file today if you want to keep it.', 'webinar-ignition' );
			return $state;
		}

		// The lock is deliberately NOT deleted here (#FUND-P8): between deleting it and the caller
		// storing the state there was a window in which a parallel poll saw neither lock nor
		// marker and downloaded again. It expires on its own, and the marker blocks after that.

		$state['attachment_id'] = (int) $attachment_id;
		$state['url']           = $local;
		$state['expires_at']    = 0;
		$state['notice']        = __( 'The clip is finished and saved in your media library, so this link does not expire. The generated description and the provider\'s copy can still be deleted with "Cancel clip"; your own file in the media library stays.', 'webinar-ignition' );

		return $state;
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// What the panel prints: state words, in one place
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_status_label' ) ) {
	/**
	 * One short, honest label for a task state — the same words in the panel and in a chat reply.
	 *
	 * @param string $status queued|running|succeeded|failed|''.
	 * @return string
	 */
	function wi_explainer_video_status_label( $status ) {
		switch ( (string) $status ) {
			case 'queued':
				return __( 'Queued', 'webinar-ignition' );
			case 'running':
				return __( 'Being produced', 'webinar-ignition' );
			case 'succeeded':
				return __( 'Finished', 'webinar-ignition' );
			case 'failed':
				return __( 'Failed', 'webinar-ignition' );
			case 'cancelled':
				// Our OWN word for our own state: the task was deleted here (queued at no charge,
				// finished = clip gone). It is never a status the provider reports back (#FUND5).
				return __( 'Cancelled', 'webinar-ignition' );
			case '':
				return __( 'No clip yet', 'webinar-ignition' );
			default:
				return (string) $status;
		}
	}
}

if ( ! function_exists( 'wi_explainer_video_status_tone' ) ) {
	/**
	 * is-good | is-bad | is-info — the same three tones the other admin panels use.
	 *
	 * @param string $status Task state.
	 * @return string
	 */
	function wi_explainer_video_status_tone( $status ) {
		if ( 'succeeded' === (string) $status ) {
			return 'is-good';
		}
		if ( 'failed' === (string) $status ) {
			return 'is-bad';
		}
		return 'is-info';
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// The panel (Tobias 2026-11-06): it stands where the host picks a page video
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_panel_html' ) ) {
	/**
	 * Prints the clip panel under a video field of the campaign editor.
	 *
	 * WHERE IT BELONGS (Tobias 2026-11-06): not in the live console. The clip is a possible video
	 * for PARTICIPANTS now, so the panel sits under the field that fills the registration page
	 * (lp_cta_video_url) and under the one that fills the thank-you page (ty_cta_video_url). Both
	 * pages render their own copy of it, so the function is written to be callable TWICE on one
	 * screen: every id carries the target field as its suffix, the styles and the script are
	 * printed once, and the script works on all panels present instead of on one fixed id.
	 *
	 * WHAT IT DOES: "Use this clip" writes the URL of the finished clip into the campaign field of
	 * this page and SAVES the campaign, because the host asked for the whole way from the text to
	 * the running video without a second save (Tobias 2026-11-06). On the registration page it also
	 * sets lp_cta_type to "video", or the page would keep showing whatever type it had. It never
	 * creates a clip by itself and it never spends money.
	 *
	 * Args:
	 * - target_field (string, required): id of the input that receives the URL. Also the id suffix.
	 * - heading (string, optional): the summary line.
	 * - intro (string, optional): the honest paragraph about what the clip is and is not.
	 *
	 * @param int   $campaign_id Campaign id (the task is remembered per campaign).
	 * @param array $args        See above.
	 * @return void
	 */
	function wi_explainer_video_panel_html( $campaign_id, $args = array() ) {
		$campaign_id = absint( $campaign_id );
		$args        = is_array( $args ) ? $args : array();

		// The target field is the one thing this panel cannot guess: it decides which input
		// receives the URL and it is the suffix of every id below. A caller that passes nothing
		// usable gets no panel at all instead of a panel that writes nowhere.
		$target = isset( $args['target_field'] ) ? strtolower( trim( (string) $args['target_field'] ) ) : '';
		$target = (string) preg_replace( '/[^a-z0-9_]/', '', $target );
		if ( $campaign_id < 1 || '' === $target ) {
			return;
		}

		$heading = ( isset( $args['heading'] ) && '' !== trim( (string) $args['heading'] ) )
			? (string) $args['heading']
			: __( 'Make a short clip (AI)', 'webinar-ignition' );
		$intro   = ( isset( $args['intro'] ) && '' !== trim( (string) $args['intro'] ) )
			? (string) $args['intro']
			: __( 'Creates a 4 to 15 second clip from a description, made by MiniMax-H3 via engy. This is not an evergreen video generator, and it is not a recording of you. It works best for mood, atmosphere and a product in motion. Faces, hands and small text are where it breaks, and it cannot show your pages the way they really look. For a real presenter video use the upload above.', 'webinar-ignition' );

		$available = ( function_exists( 'wi_explainer_video_provider_available' ) && wi_explainer_video_provider_available() );
		$state     = function_exists( 'wi_explainer_video_state_get' ) ? wi_explainer_video_state_get( $campaign_id ) : array();
		$status    = isset( $state['status'] ) ? (string) $state['status'] : '';
		$notice    = isset( $state['notice'] ) ? (string) $state['notice'] : '';
		$url       = isset( $state['url'] ) ? (string) $state['url'] : '';
		$task      = isset( $state['task_id'] ) ? (string) $state['task_id'] : '';
		$prompt    = ( isset( $state['prompt'] ) && '' !== trim( (string) $state['prompt'] ) )
			? (string) $state['prompt']
			: ( function_exists( 'wi_explainer_video_default_prompt' ) ? wi_explainer_video_default_prompt() : '' );
		$seconds   = ( isset( $state['seconds'] ) && (int) $state['seconds'] > 0 )
			? (int) $state['seconds']
			: ( defined( 'WI_EXPLAINER_VIDEO_DEFAULT_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_DEFAULT_SECONDS : 6 );
		$rate      = function_exists( 'wi_explainer_video_price_per_second' ) ? (float) wi_explainer_video_price_per_second() : 0.03;
		$min       = defined( 'WI_EXPLAINER_VIDEO_MIN_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_MIN_SECONDS : 4;
		$max       = defined( 'WI_EXPLAINER_VIDEO_MAX_SECONDS' ) ? (int) WI_EXPLAINER_VIDEO_MAX_SECONDS : 15;
		$pending   = in_array( $status, array( 'queued', 'running' ), true );
		$tone      = function_exists( 'wi_explainer_video_status_tone' ) ? wi_explainer_video_status_tone( $status ) : 'is-info';
		$label     = function_exists( 'wi_explainer_video_status_label' ) ? wi_explainer_video_status_label( $status ) : '';
		// A kept clip lives in the media library, so its link never expires. "Use this clip" is
		// offered exactly then: a provider link would show a dead player on a participant page
		// tomorrow, and this panel must not hand that out.
		// #FUND-1: while a clip is still on its way, the file in the library belongs to an earlier
		// task, so it is not offered for the page at that moment.
		$kept    = ( isset( $state['attachment_id'] ) && absint( $state['attachment_id'] ) > 0 && '' !== $url && ! $pending );
		$use_url = $kept ? $url : '';

		$msg_kept   = __( 'Saved in your media library, so this link does not expire. Deleting the task at the provider does not remove your own copy.', 'webinar-ignition' );
		$msg_expiry = __( 'This link works for 24 hours. Checking the state again returns a fresh one.', 'webinar-ignition' );
		// What "Use this clip" does, said BEFORE the host presses it: it replaces the video of
		// this page and it saves the campaign (Tobias 2026-11-06).
		$msg_replace = __( 'This replaces the video this page shows now.', 'webinar-ignition' );
		$msg_live    = ( 'ty_cta_video_url' === $target )
			? __( 'Live on the thank you page', 'webinar-ignition' )
			: __( 'Live on the registration page', 'webinar-ignition' );
		// One sentence, filled with the rate this install really reports, so the printed numbers
		// cannot drift away from wi_explainer_video_price_per_second().
		$msg_cost   = __( 'About $%1$s per second at the provider. A %2$d second clip is about $%3$s.', 'webinar-ignition' );
		$cost_now   = sprintf( $msg_cost, number_format( $rate, 2 ), (int) $seconds, number_format( $rate * max( 1, (int) $seconds ), 2 ) );

		$prompt_id  = 'wiev-prompt-' . $target;
		$seconds_id = 'wiev-seconds-' . $target;

		// The page this field feeds, and whether the kept clip already stands in it. Read server
		// side out of the campaign, so the panel says the truth about the stored state and not
		// just about what the browser shows.
		$campaign_obj = function_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: get_option( 'webinarignition_campaign_' . $campaign_id );
		$page_url     = '';
		if ( is_object( $campaign_obj ) && class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
			$page_url = (string) WebinarignitionManager::webinarignition_get_permalink( $campaign_obj, ( 'ty_cta_video_url' === $target ) ? 'thankyou' : 'registration' );
		}
		$stored_value = ( is_object( $campaign_obj ) && isset( $campaign_obj->$target ) ) ? (string) $campaign_obj->$target : '';
		$already_live = ( '' !== $use_url && $stored_value === $use_url );

		// #FUND-3 (Prüfer 2026-11-06): the file can be deleted in the media library after it was put
		// on a page. Nothing in the plugin hooks delete_attachment, so the page would keep pointing
		// at a file that is gone: a black player for every visitor. The panel can see that without a
		// hook, because every clip we keep carries this campaign's own name in its file name
		// (wi_explainer_video_keep_clip()). The line only appears while the state has no clip any
		// more and the field still holds such a name.
		$orphan_clip = ( '' === $use_url
			&& '' !== $stored_value
			&& false !== strpos( $stored_value, 'wi-explainer-clip-' . $campaign_id . '-' ) );


		// The stylesheet describes the panel, not an instance of it: printing it twice would only
		// add bytes to the same page.
		static $wi_panel_style_done = false;
		if ( ! $wi_panel_style_done ) {
			$wi_panel_style_done = true;
			?>
			<style>
				.wi-explainer{background:#fdfbf6;border:1px solid rgba(230,79,29,.16);border-radius:8px;padding:12px 16px;margin:12px 0 18px;}
				.wi-explainer-summary{cursor:pointer;list-style:none;outline:none;}
				.wi-explainer-summary::-webkit-details-marker{display:none;}
				.wi-explainer-summary::before{content:"\25B8";display:inline-block;width:14px;color:#e64f1d;}
				.wi-explainer[open]>.wi-explainer-summary::before{content:"\25BE";}
				.wi-explainer .wi-explainer-title{display:inline;margin:0;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6b5c50;}
				.wi-explainer-body{padding:10px 0 4px 14px;max-width:760px;}
				.wi-explainer-intro{margin:0 0 8px;color:#3c2f26;}
				.wi-explainer-cost-line{margin:0 0 12px;color:#6b5c50;font-size:12px;}
				.wi-explainer-wait{margin:0 0 12px;padding:8px 10px;background:#f9f6ee;border-left:3px solid #e64f1d;color:#3c2f26;font-size:12px;}
				.wi-explainer-hint{margin:0 0 12px;color:#6b5c50;}
				.wi-explainer-line{margin:0 0 12px;}
				.wi-explainer-label{display:block;font-weight:600;margin-bottom:4px;}
				.wi-explainer-prompt{width:100%;max-width:720px;font-family:inherit;}
				.wi-explainer-suggest{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin:0 0 8px;}
				.wi-explainer-suggest-btn{font-size:12px;}
				.wi-explainer-ask{font-size:12px;margin-left:4px;}
				.wi-explainer-suggestions{display:flex;flex-direction:column;gap:6px;margin:0 0 12px;}
				.wi-explainer-suggestion{display:block;width:100%;height:auto;white-space:normal;text-align:left;font-size:12px;line-height:1.4;padding:6px 10px;cursor:pointer;}
				.wi-explainer-actions{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 10px;}
				.wi-explainer-status{color:#50575e;font-size:12px;}
				.wi-explainer-confirm{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 12px;padding:8px 10px;background:#fcf0f0;border-left:3px solid #b32d2e;}
				.wi-explainer-confirm-text{flex:1 1 320px;color:#1d2327;font-size:13px;}
				.wi-explainer-state{display:flex;gap:8px;align-items:baseline;margin:0 0 10px;padding:8px 10px;background:#f9f6ee;border:1px solid rgba(230,79,29,.16);border-radius:6px;}
				.wi-explainer-dot{flex:0 0 auto;display:inline-block;width:8px;height:8px;border-radius:50%;background:#c3c4c7;transform:translateY(-1px);}
				.wi-explainer-state.is-good .wi-explainer-dot{background:#00844a;}
				.wi-explainer-state.is-bad .wi-explainer-dot{background:#b32d2e;}
				.wi-explainer-state.is-good .wi-explainer-state-text{color:#00844a;font-weight:600;}
				.wi-explainer-state.is-bad .wi-explainer-state-text{color:#b32d2e;font-weight:600;}
				.wi-explainer-state-text{font-size:13px;}
				.wi-explainer-video{margin:0 0 12px;}
				.wi-explainer-video video{display:block;width:100%;max-width:520px;height:auto;background:#000;border-radius:6px;}
				.wi-explainer-link{margin:6px 0 0;font-size:12px;}
				.wi-explainer-expiry{display:block;color:#6b5c50;}
				.wi-explainer-use{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:0 0 6px;}
				.wi-explainer-replace{margin:0 0 12px;color:#6b5c50;font-size:12px;}
				.wi-explainer-live{margin:0 0 12px;font-weight:600;color:#00844a;font-size:13px;}
				.wi-explainer-live a{color:#00844a;}
				.wi-explainer-orphan{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 12px;padding:8px 10px;background:#fcf0f0;border-left:3px solid #b32d2e;}
				.wi-explainer-orphan-text{flex:1 1 320px;color:#1d2327;font-size:12px;}
				.wi-explainer-orphan.is-done{background:#f0f7f0;border-left-color:#00844a;}
				.wi-explainer-privacy{margin:10px 0 4px;padding:8px 10px;background:#f9f6ee;border-left:3px solid #e64f1d;color:#3c2f26;font-size:12px;}
			</style>
			<?php
		}
		?>
		<details class="wi-explainer" id="wi-explainer-panel-<?php echo esc_attr( $target ); ?>"
			data-wi-explainer="1"
			data-target="<?php echo esc_attr( $target ); ?>"
			data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>"
			data-campaign="<?php echo esc_attr( (string) $campaign_id ); ?>"
			data-rate="<?php echo esc_attr( (string) $rate ); ?>"
			data-task="<?php echo esc_attr( $task ); ?>"
			data-cost-tpl="<?php echo esc_attr( $msg_cost ); ?>"
			data-msg-expiry="<?php echo esc_attr( $msg_expiry ); ?>"
			data-msg-kept="<?php echo esc_attr( $msg_kept ); ?>"
			data-msg-cleared="<?php echo esc_attr__( 'Cleared. This page no longer points at a missing file. Choose a new video.', 'webinar-ignition' ); ?>"
			data-pending="<?php echo esc_attr( $pending ? '1' : '0' ); ?>">
			<summary class="wi-explainer-summary">
				<span class="wi-explainer-title"><?php echo esc_html( $heading ); ?></span>
			</summary>
			<div class="wi-explainer-body">
				<p class="wi-explainer-intro"><?php echo esc_html( $intro ); ?></p>
				<p class="wi-explainer-cost-line"><span data-wi-role="cost"><?php echo esc_html( $cost_now ); ?></span></p>

				<?php if ( ! $available ) : ?>
					<?php
					// No key: say it once, plainly, and offer nothing that cannot work. The
					// sentence names where the key goes and links the settings page
					// (wi_explainer_video_unavailable_notice_html(), rewritten 2026-11-06).
					?>
					<div class="wi-explainer-state is-info">
						<span class="wi-explainer-dot"></span>
						<span class="wi-explainer-state-text"><?php echo function_exists( 'wi_explainer_video_unavailable_notice_html' ) ? wi_explainer_video_unavailable_notice_html() : esc_html__( 'This install has no engy key, so no clip can be created here.', 'webinar-ignition' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes its own output. ?></span>
					</div>
				<?php else : ?>
					<?php
					// The measured waiting time (Tobias 2026-11-06, three real clips: 12, 12 and 23
					// minutes, two of them needed a second attempt inside the provider). Said BEFORE
					// the button, together with the one thing that takes the pressure off the host:
					// he does not have to sit and watch. The clip is fetched into his media library
					// on the next state read (this tab on load), and the provider link lasts 24 hours,
					// which is why "the same day" belongs in the sentence.
					?>
					<p class="wi-explainer-wait" data-wi-role="wait"><?php esc_html_e( 'Making it takes 10 to 20 minutes in most cases, sometimes longer, and the service sometimes repeats the job on its own. You do not have to keep this page open: come back later the same day and open this tab again, the clip is then fetched into your media library.', 'webinar-ignition' ); ?></p>
					<div class="wi-explainer-line">
						<label for="<?php echo esc_attr( $prompt_id ); ?>" class="wi-explainer-label"><?php esc_html_e( 'What the clip should show', 'webinar-ignition' ); ?></label>
						<textarea id="<?php echo esc_attr( $prompt_id ); ?>" rows="4" class="wi-explainer-prompt" data-wi-role="prompt"><?php echo esc_textarea( $prompt ); ?></textarea>
					</div>

					<div class="wi-explainer-suggest">
						<?php
						// No prefilled examples in the markup (Tobias 2026-11-06): three suggestions
						// are written on the click, out of THIS campaign's own texts, and they are
						// only ever offered, never started.
						?>
						<button type="button" class="button wi-explainer-suggest-btn" id="wiev-suggest-<?php echo esc_attr( $target ); ?>" data-wi-role="suggest"><?php esc_html_e( 'Let the assistant suggest three clips', 'webinar-ignition' ); ?></button>
						<?php
						// The assistant can also write the description in a conversation. The link is
						// the house's own wi_agent_ask_link(): it opens the Mini on this screen when
						// the Mini is here, and otherwise carries the same text to the overview.
						if ( function_exists( 'wi_agent_ask_link' ) ) {
							echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the helper escapes its own output.
								__( 'Write me one description for a short AI clip. I want to use it as the video on my registration page or my thank you page. One paragraph, mood and atmosphere, a product in motion if that fits, and no faces, no hands and no text in the frame.', 'webinar-ignition' ),
								$campaign_id,
								__( 'Let the assistant write the prompt', 'webinar-ignition' ),
								'wi-explainer-ask'
							);
						}
						?>
					</div>
					<div class="wi-explainer-suggestions" id="wiev-suggestions-<?php echo esc_attr( $target ); ?>" data-wi-role="suggestions"></div>
					<p class="wi-explainer-status" id="wiev-suggest-hint-<?php echo esc_attr( $target ); ?>" data-wi-role="suggest-hint"></p>

					<div class="wi-explainer-line">
						<label for="<?php echo esc_attr( $seconds_id ); ?>" class="wi-explainer-label"><?php esc_html_e( 'Length', 'webinar-ignition' ); ?></label>
						<select id="<?php echo esc_attr( $seconds_id ); ?>" data-wi-role="seconds">
							<?php
							foreach ( array( 4, 5, 6, 8, 10, 12, 15 ) as $wi_len ) {
								if ( $wi_len < $min || $wi_len > $max ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( (string) $wi_len ); ?>" <?php selected( $seconds, $wi_len ); ?>><?php echo esc_html( sprintf( /* translators: %d: number of seconds */ __( '%d seconds', 'webinar-ignition' ), $wi_len ) ); ?></option>
								<?php
							}
							unset( $wi_len );
							?>
						</select>
					</div>

					<div class="wi-explainer-actions">
						<button type="button" class="button button-primary" id="wiev-create-<?php echo esc_attr( $target ); ?>" data-wi-role="create"><?php esc_html_e( 'Create the clip', 'webinar-ignition' ); ?></button>
						<button type="button" class="button" id="wiev-cancel-<?php echo esc_attr( $target ); ?>" data-wi-role="cancel" <?php echo $pending ? '' : ' style="display:none;"'; ?>><?php esc_html_e( 'Cancel clip', 'webinar-ignition' ); ?></button>
						<button type="button" class="button" id="wiev-refresh-<?php echo esc_attr( $target ); ?>" data-wi-role="refresh" <?php echo ( '' === $task ) ? ' style="display:none;"' : ''; ?>><?php esc_html_e( 'Check state', 'webinar-ignition' ); ?></button>
						<span class="wi-explainer-status" id="wiev-hint-<?php echo esc_attr( $target ); ?>" data-wi-role="hint"></span>
					</div>

					<?php
					// The confirmation, inline and in the house's own words, never a browser
					// dialog. Money leaves the host's provider account, so he reads the price and
					// the storage fact at the moment he decides.
					?>
					<div class="wi-explainer-confirm" id="wiev-confirm-<?php echo esc_attr( $target ); ?>" data-wi-role="confirm" style="display:none;">
						<span class="wi-explainer-confirm-text" id="wiev-confirm-text-<?php echo esc_attr( $target ); ?>" data-wi-role="confirm-text"></span>
						<button type="button" class="button button-primary" id="wiev-confirm-yes-<?php echo esc_attr( $target ); ?>" data-wi-role="confirm-yes"><?php esc_html_e( 'Yes, create it', 'webinar-ignition' ); ?></button>
						<button type="button" class="button" id="wiev-confirm-no-<?php echo esc_attr( $target ); ?>" data-wi-role="confirm-no"><?php esc_html_e( 'Cancel', 'webinar-ignition' ); ?></button>
					</div>

					<div class="wi-explainer-state <?php echo esc_attr( $tone ); ?>" id="wiev-state-<?php echo esc_attr( $target ); ?>" data-wi-role="state">
						<span class="wi-explainer-dot"></span>
						<span class="wi-explainer-state-text">
							<strong id="wiev-state-label-<?php echo esc_attr( $target ); ?>" data-wi-role="state-label"><?php echo esc_html( $label ); ?></strong>
							<span id="wiev-state-notice-<?php echo esc_attr( $target ); ?>" data-wi-role="state-notice"><?php echo esc_html( $notice ); ?></span>
						</span>
					</div>

					<?php
					// The finished clip. Tone by CLICK only, no autoplay, ever: the editor is often
					// open next to a live room. preload="metadata" so nothing is fetched until the
					// host really looks at it.
					?>
					<div class="wi-explainer-video" id="wiev-video-wrap-<?php echo esc_attr( $target ); ?>" data-wi-role="video-wrap" <?php echo ( '' === $url ) ? ' style="display:none;"' : ''; ?>>
						<video id="wiev-video-<?php echo esc_attr( $target ); ?>" data-wi-role="video" controls preload="metadata" width="520">
							<?php if ( '' !== $url ) : ?>
								<source src="<?php echo esc_url( $url ); ?>" type="video/mp4">
							<?php endif; ?>
							<?php esc_html_e( 'Your browser cannot play this clip. The link below opens it directly.', 'webinar-ignition' ); ?>
						</video>
						<p class="wi-explainer-link">
							<a href="<?php echo esc_url( '' !== $url ? $url : '#' ); ?>" id="wiev-download-<?php echo esc_attr( $target ); ?>" data-wi-role="download" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the clip in a new tab', 'webinar-ignition' ); ?></a>
							<span class="wi-explainer-expiry" id="wiev-expiry-<?php echo esc_attr( $target ); ?>" data-wi-role="expiry"><?php echo esc_html( $kept ? $msg_kept : $msg_expiry ); ?></span>
						</p>
					</div>

					<div class="wi-explainer-use">
						<button type="button" class="button button-secondary" id="wiev-use-<?php echo esc_attr( $target ); ?>" data-wi-role="use" data-url="<?php echo esc_attr( $use_url ); ?>" <?php echo ( '' === $use_url || $already_live ) ? ' style="display:none;"' : ''; ?>><?php esc_html_e( 'Use this clip', 'webinar-ignition' ); ?></button>
						<span class="wi-explainer-status" id="wiev-use-hint-<?php echo esc_attr( $target ); ?>" data-wi-role="use-hint"></span>
					</div>
					<?php
					// Said before the press, not after it: the clip does not join the page, it takes
					// the place of the video that is there now.
					?>
					<p class="wi-explainer-replace" id="wiev-replace-<?php echo esc_attr( $target ); ?>" data-wi-role="replace" <?php echo ( '' === $use_url || $already_live ) ? ' style="display:none;"' : ''; ?>><?php echo esc_html( $msg_replace ); ?></p>
					<?php
					// The state the host asked to SEE, not to guess: the clip stands in the campaign
					// field of this page, with the link to the page itself.
					?>
					<p class="wi-explainer-live" id="wiev-live-<?php echo esc_attr( $target ); ?>" data-wi-role="live" <?php echo $already_live ? '' : ' style="display:none;"'; ?>>
						<?php echo esc_html( $msg_live ); ?>
						<?php if ( '' !== $page_url ) : ?>
							<a href="<?php echo esc_url( $page_url ); ?>" id="wiev-live-link-<?php echo esc_attr( $target ); ?>" data-wi-role="live-link" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open the page', 'webinar-ignition' ); ?></a>
						<?php endif; ?>
					</p>
				<?php endif; ?>

				<?php
				// #FUND-3: a page that points at a file that is gone. Shown with and without a
				// provider key, because the broken page has nothing to do with the key.
				?>
				<div class="wi-explainer-orphan" id="wiev-orphan-<?php echo esc_attr( $target ); ?>" data-wi-role="orphan" <?php echo $orphan_clip ? '' : ' style="display:none;"'; ?>>
					<span class="wi-explainer-orphan-text" id="wiev-orphan-text-<?php echo esc_attr( $target ); ?>" data-wi-role="orphan-text"><?php esc_html_e( 'This page still points at a clip that is no longer in your media library, so visitors would see a black player. Clear the field, then choose a new video above.', 'webinar-ignition' ); ?></span>
					<button type="button" class="button" id="wiev-orphan-clear-<?php echo esc_attr( $target ); ?>" data-wi-role="orphan-clear"><?php esc_html_e( 'Clear the video field', 'webinar-ignition' ); ?></button>
				</div>

				<?php
				// The privacy fact stands in the panel, not only in a prompt rule: the clip and its
				// description are stored by the provider, and engy's own documentation says video
				// is NOT covered by zero data retention (Tobias 2026-10-14).
				// The three suggestions are a second path with a second recipient (our relay), and the
				// host reads it here, where the button is, not in a help page somewhere else.
				?>
				<p class="wi-explainer-privacy"><?php echo esc_html( function_exists( 'wi_explainer_video_privacy_notice' ) ? wi_explainer_video_privacy_notice() : '' ); ?> <?php esc_html_e( 'For the three suggestions the webinar texts you already saved are sent to our relay, the same service the assistant uses.', 'webinar-ignition' ); ?></p>
			</div>
		</details>
		<?php

		// ONE script for ALL panels: it walks every .wi-explainer on the page instead of binding to
		// one id, so two panels never collide and the code is not printed twice. It waits for
		// DOMContentLoaded because the second panel may stand further down the same document.
		static $wi_panel_script_done = false;
		if ( $wi_panel_script_done ) {
			return;
		}
		$wi_panel_script_done = true;
		?>
		<script>
		( function () {
			function ready( fn ) {
				if ( 'loading' === document.readyState ) {
					document.addEventListener( 'DOMContentLoaded', fn );
				} else {
					fn();
				}
			}

			function initPanel( panel ) {
				if ( ! panel || '1' === panel.getAttribute( 'data-wi-init' ) ) { return; }
				if ( ! window.jQuery ) { return; }
				panel.setAttribute( 'data-wi-init', '1' );

				var $ = window.jQuery;
				var ajaxUrl  = panel.getAttribute( 'data-ajax-url' );
				var nonce    = panel.getAttribute( 'data-nonce' );
				var campaign = panel.getAttribute( 'data-campaign' );
				var rate     = parseFloat( panel.getAttribute( 'data-rate' ) ) || 0.03;
				var targetId = panel.getAttribute( 'data-target' );
				var timer    = null;

				function role( name ) {
					return panel.querySelector( '[data-wi-role="' + name + '"]' );
				}

				function hint( text ) {
					var node = role( 'hint' );
					if ( node ) { node.textContent = text || ''; }
				}

				function money( value ) {
					return ( Math.round( value * 100 ) / 100 ).toFixed( 2 );
				}

				// The cost sentence is one string from the server; only its three numbers change
				// with the length, so it can never say something different in two places.
				function setCost( seconds ) {
					var node = role( 'cost' );
					var tpl  = panel.getAttribute( 'data-cost-tpl' ) || '';
					if ( ! node || ! tpl ) { return; }
					var len  = parseInt( seconds, 10 ) || 6;
					var text = tpl
						.replace( '%1$s', function () { return money( rate ); } )
						.replace( '%2$d', function () { return String( len ); } )
						.replace( '%3$s', function () { return money( rate * len ); } );
					node.textContent = text;
				}

				// One renderer for every answer (submit and read): the server sends ONE shape, so
				// the panel never has to guess which of two payloads it got.
				function render( data ) {
					data = data || {};
					var state  = role( 'state' );
					var label  = role( 'state-label' );
					var notice = role( 'state-notice' );
					if ( label ) { label.textContent = data.label || ''; }
					if ( notice ) { notice.textContent = data.notice || ''; }
					if ( state ) { state.className = 'wi-explainer-state ' + ( data.tone || 'is-info' ); }

					// #FUND-N2: the button follows the task_id BOTH ways. After a cancel the state
					// carries no task, so a "Check state" would only ask about nothing.
					var refresh = role( 'refresh' );
					if ( refresh ) { refresh.style.display = data.task_id ? '' : 'none'; }

					// "Cancel clip" only while the clip is really on its way.
					var cancelBtn = role( 'cancel' );
					if ( cancelBtn ) { cancelBtn.style.display = data.poll ? '' : 'none'; }

					var wrap  = role( 'video-wrap' );
					var video = role( 'video' );
					var link  = role( 'download' );
					if ( data.url ) {
						if ( video && video.getAttribute( 'data-src' ) !== data.url ) {
							video.setAttribute( 'data-src', data.url );
							var source = video.querySelector( 'source' );
							if ( ! source ) {
								source = document.createElement( 'source' );
								source.setAttribute( 'type', 'video/mp4' );
								video.appendChild( source );
							}
							source.setAttribute( 'src', data.url );
							try { video.load(); } catch ( e ) {}
						}
						if ( link ) { link.setAttribute( 'href', data.url ); }
						if ( wrap ) { wrap.style.display = ''; }
					}

					// "Use this clip" only while the file really lives in the media library
					// (data.local): a signed provider link would be dead on the participant page
					// tomorrow, and this button must not hand that out. The line that says it
					// replaces the current video goes with it.
					var useBtn  = role( 'use' );
					var replace = role( 'replace' );
					var live    = role( 'live' );
					var isLive  = live && 'none' !== live.style.display;
					if ( useBtn ) {
						if ( data.local && data.url && ! isLive ) {
							useBtn.style.display = '';
							useBtn.setAttribute( 'data-url', data.url );
							if ( replace ) { replace.style.display = ''; }
						} else {
							useBtn.style.display = 'none';
							useBtn.setAttribute( 'data-url', '' );
							if ( replace ) { replace.style.display = 'none'; }
						}
					}

					if ( data.poll ) {
						// Queued or running: ask again every 15 seconds while this panel is open.
						// Nothing is spent by looking.
						schedule( 15000 );
					} else {
						stop();
					}

					var expiry = role( 'expiry' );
					if ( expiry && data.finished ) {
						expiry.textContent = data.local
							? ( panel.getAttribute( 'data-msg-kept' ) || '' )
							: ( panel.getAttribute( 'data-msg-expiry' ) || '' );
					}
				}

				function stop() {
					if ( timer ) { window.clearTimeout( timer ); timer = null; }
				}

				function schedule( ms ) {
					stop();
					timer = window.setTimeout( function () { read(); }, ms );
				}

				function failure( xhr ) {
					var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
					var data = body && body.data ? body.data : {};
					// "A clip is still running" is NOT a broken panel: when the server answers an
					// error WITH a running state (poll true), that state is drawn as it is and the
					// loop keeps asking, so the cancel button stays reachable.
					if ( data.poll === true ) {
						render( data );
						hint( '' );
						return;
					}
					if ( data.notice || data.message ) {
						render( { label: '', notice: data.notice || data.message, tone: 'is-bad', task_id: data.task_id || '', url: data.url || '', poll: false } );
					} else {
						render( { label: '', notice: 'The request failed. Nothing was created.', tone: 'is-bad', poll: false } );
					}
					hint( '' );
				}

				function post( action, extra ) {
					return $.post( ajaxUrl, $.extend( { action: action, nonce: nonce, campaign_id: campaign }, extra || {} ) );
				}

				function read() {
					post( 'wi_explainer_video_status', {} )
						.done( function ( res ) { if ( res && res.success ) { render( res.data ); } } )
						.fail( failure );
				}

				function cost( seconds ) {
					return '$' + money( rate * seconds );
				}

				// lp_cta_video_url -> lp_cta_type, ty_cta_video_url -> ty_cta_type: the field that
				// carries the CTA type of THIS page. Derived from the panel's own target field, so
				// the same code serves both tabs.
				function typeFieldId() {
					return String( targetId || '' ).replace( '_video_url', '_type' );
				}

				function syncCtaType( value ) {
					value = value || '';
					var typeId = typeFieldId();
					var hidden = document.getElementById( typeId );
					if ( ! value || ! hidden || hidden.value === value ) {
						if ( hidden && value ) { hidden.value = value; }
						return;
					}
					hidden.value = value;
					// The house's own selector switches the block visibility and the icons. It only
					// exists on the editor screen; without it the value alone is still right.
					var selector = document.querySelector( '.opts-grp-' + typeId + '[data-value="' + value + '"]' );
					if ( selector && window.jQuery ) {
						window.jQuery( selector ).trigger( 'click' );
					}
				}

				var seconds     = role( 'seconds' );
				var create      = role( 'create' );
				var confirm     = role( 'confirm' );
				var confirmText = role( 'confirm-text' );

				// Three suggestions are WRITTEN ON THE CLICK, out of this campaign's own texts
				// (server side, see wi_explainer_video_suggest()). Nothing sits in the markup, so a
				// host who never presses the button never sees an example that pretends to be his.
				// Every suggestion only fills the text field; nothing is started, nothing is spent.
				var suggest     = role( 'suggest' );
				var suggestHint = role( 'suggest-hint' );
				var suggestBox  = role( 'suggestions' );

				function setSuggestHint( text ) {
					if ( suggestHint ) { suggestHint.textContent = text || ''; }
				}

				function drawSuggestions( list ) {
					if ( ! suggestBox ) { return; }
					while ( suggestBox.firstChild ) { suggestBox.removeChild( suggestBox.firstChild ); }
					if ( ! list || ! list.length ) { return; }
					for ( var n = 0; n < list.length; n++ ) {
						var chip = document.createElement( 'button' );
						chip.type = 'button';
						chip.className = 'button wi-explainer-suggestion';
						// textContent, never innerHTML: the sentence comes from a model and stays text.
						chip.textContent = list[ n ];
						chip.setAttribute( 'data-wi-prompt', list[ n ] );
						chip.addEventListener( 'click', function () {
							var field = role( 'prompt' );
							if ( ! field ) { return; }
							field.value = this.getAttribute( 'data-wi-prompt' ) || '';
							field.focus();
						} );
						suggestBox.appendChild( chip );
					}
				}

				if ( suggest ) {
					suggest.addEventListener( 'click', function () {
						suggest.disabled = true;
						setSuggestHint( 'writing…' );
						post( 'wi_explainer_video_suggest', {} )
							.done( function ( res ) {
								var data = ( res && res.data ) ? res.data : {};
								if ( res && res.success && data.suggestions && data.suggestions.length ) {
									drawSuggestions( data.suggestions );
									setSuggestHint( '' );
									return;
								}
								// Honest line, and the text field above stays exactly as usable as before.
								drawSuggestions( [] );
								setSuggestHint( data.notice || 'The suggestions could not be written.' );
							} )
							.fail( function ( xhr ) {
								var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
								var data = body && body.data ? body.data : {};
								drawSuggestions( [] );
								setSuggestHint( data.notice || data.message || 'The suggestions could not be written.' );
							} )
							.always( function () { suggest.disabled = false; } );
					} );
				}

				if ( seconds ) {
					seconds.addEventListener( 'change', function () {
						setCost( seconds.value );
					} );
				}

				if ( create ) {
					create.addEventListener( 'click', function () {
						var len = parseInt( seconds ? seconds.value : '6', 10 ) || 6;
						if ( confirmText ) {
							confirmText.textContent = 'Create a ' + len + '-second clip now? engy will be charged about ' + cost( len ) + ', and the clip and its description stay stored there until the task is deleted. It usually takes 10 to 20 minutes, sometimes longer.';
						}
						if ( confirm ) { confirm.style.display = ''; }
					} );
				}

				var confirmNo = role( 'confirm-no' );
				if ( confirmNo ) {
					confirmNo.addEventListener( 'click', function () { if ( confirm ) { confirm.style.display = 'none'; } } );
				}

				var confirmYes = role( 'confirm-yes' );
				if ( confirmYes ) {
					confirmYes.addEventListener( 'click', function () {
						// One press of "yes" = one clip. A second click while the first request is
						// in flight must not spend twice, so the button is locked right here.
						confirmYes.disabled = true;
						if ( confirm ) { confirm.style.display = 'none'; }
						hint( 'starting…' );
						post( 'wi_explainer_video_submit', {
							prompt: role( 'prompt' ) ? role( 'prompt' ).value : '',
							seconds: parseInt( seconds ? seconds.value : '6', 10 ) || 6
						} )
							.done( function ( res ) {
								hint( '' );
								if ( res && res.success ) { render( res.data ); }
							} )
							.fail( failure )
							.always( function () { confirmYes.disabled = false; } );
					} );
				}

				var refresh = role( 'refresh' );
				if ( refresh ) {
					refresh.addEventListener( 'click', function () { hint( 'reading…' ); read(); hint( '' ); } );
				}

				// #FUND5: stop the clip and get the money back, a task that is still queued costs
				// nothing to cancel (the provider only bills produced seconds). One press is one
				// call, the same one the chat tool wi_explainer_video_cancel uses.
				var cancelBtn = role( 'cancel' );
				if ( cancelBtn ) {
					cancelBtn.addEventListener( 'click', function () {
						cancelBtn.disabled = true;
						hint( 'cancelling…' );
						post( 'wi_explainer_video_cancel', {} )
							.done( function ( res ) { hint( '' ); if ( res && res.success ) { render( res.data ); } } )
							.fail( failure )
							.always( function () { cancelBtn.disabled = false; } );
					} );
				}

				// "Use this clip" does the whole way in ONE press (Tobias 2026-11-06): the server
				// writes the URL into the campaign field of THIS page, switches the registration
				// page to lp_cta_type "video", saves the campaign and reads the stored value back.
				// The field in the browser follows, so the editor shows what is now stored.
				var useBtn = role( 'use' );
				if ( useBtn ) {
					useBtn.addEventListener( 'click', function () {
						var clip  = useBtn.getAttribute( 'data-url' ) || '';
						var useHint = role( 'use-hint' );
						if ( ! clip ) { return; }
						useBtn.disabled = true;
						if ( useHint ) { useHint.textContent = 'saving…'; }
						post( 'wi_explainer_video_use_clip', { field: targetId } )
							.done( function ( res ) {
								var data = ( res && res.data ) ? res.data : {};
								if ( ! ( res && res.success ) ) {
									if ( useHint ) { useHint.textContent = data.notice || data.message || 'The clip could not be saved.'; }
									return;
								}
								// The browser field mirrors what the server really stored. Deliberately NO
								// change event here: the campaign is already saved, and firing it would
								// make the editor claim "unsaved changes" right after a successful
								// save. Nothing in this plugin listens on these two fields (checked in
								// assets/, only a comment mentions them), so no handler misses its turn.
								var field = document.getElementById( targetId );
								if ( field ) { field.value = data.value; }
								// #FUND-2 (Prüfer 2026-11-06): the type is a hidden input that WINS on the
								// next save, and the CTA blocks of this editor are shown by type. The server
								// sets "video"; the form has to follow, or the next save writes the old type
								// back and the field would be hidden again. One click on the plugin's own
								// option selector does all of it (input, icons, block visibility).
								syncCtaType( data.cta_type );
								if ( useHint ) { useHint.textContent = ''; }
								useBtn.style.display = 'none';
								var replace = role( 'replace' );
								if ( replace ) { replace.style.display = 'none'; }
								var liveLink = role( 'live-link' );
								if ( liveLink && data.live_url ) { liveLink.setAttribute( 'href', data.live_url ); }
								var live = role( 'live' );
								if ( live ) { live.style.display = ''; }
							} )
							.fail( function ( xhr ) {
								var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
								var data = body && body.data ? body.data : {};
								if ( useHint ) { useHint.textContent = data.notice || data.message || 'The clip could not be saved.'; }
							} )
							.always( function () { useBtn.disabled = false; } );
					} );
				}

				// #FUND-3: the file behind the stored URL was deleted. Clearing is one call, it
				// saves the campaign like "Use this clip" does, and the line turns green.
				var orphanClear = role( 'orphan-clear' );
				if ( orphanClear ) {
					orphanClear.addEventListener( 'click', function () {
						orphanClear.disabled = true;
						var note = role( 'orphan-text' );
						post( 'wi_explainer_video_clear_video', { field: targetId } )
							.done( function ( res ) {
								var data = ( res && res.data ) ? res.data : {};
								if ( ! ( res && res.success ) ) {
									if ( note ) { note.textContent = data.notice || data.message || 'The field could not be cleared.'; }
									return;
								}
								var field = document.getElementById( targetId );
								if ( field ) { field.value = ''; }
								var box = role( 'orphan' );
								if ( box ) { box.classList.add( 'is-done' ); }
								if ( note ) { note.textContent = panel.getAttribute( 'data-msg-cleared' ) || ''; }
								orphanClear.style.display = 'none';
							} )
							.fail( function ( xhr ) {
								var body = xhr && xhr.responseJSON ? xhr.responseJSON : null;
								var data = body && body.data ? body.data : {};
								if ( note ) { note.textContent = data.notice || data.message || 'The field could not be cleared.'; }
							} )
							.always( function () { orphanClear.disabled = false; } );
					} );
				}

				// A clip that was still queued or running when the editor was last open keeps going
				// here: one read on load, then the loop above.
				if ( '1' === panel.getAttribute( 'data-pending' ) ) {
					read();
				}
			}

			ready( function () {
				var panels = document.querySelectorAll( '.wi-explainer[data-wi-explainer]' );
				for ( var i = 0; i < panels.length; i++ ) {
					initPanel( panels[ i ] );
				}
			} );
		} )();
		</script>
		<?php

		// §62: an ask-link needs its bootstrap once per page; the function guards itself.
		if ( function_exists( 'wi_agent_ask_bootstrap' ) ) {
			wi_agent_ask_bootstrap();
		}
	}
}

// ───────────────────────────────────────────────────────────────────────────────
// AJAX: the panel's calls (submit, cancel, read state, suggest, use the clip, clear the
// field). Same guard the panel uses: manage_options + the shared admin nonce
// (webinarignition_ajax_nonce). Registered globally, so the panels in the registration and
// thank-you tabs use them too.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_ajax_guard' ) ) {
	/**
	 * @return void Never returns when the caller may not do this.
	 */
	function wi_explainer_video_ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
		}
	}
}

if ( ! function_exists( 'wi_explainer_video_ajax_payload' ) ) {
	/**
	 * The one payload the panel renders after every call — success or failure. One shape, so the
	 * JS never has to guess which of two answers it got.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $state       State as stored (may be empty).
	 * @return array<string,mixed>
	 */
	function wi_explainer_video_ajax_payload( $campaign_id, $state ) {
		$state  = is_array( $state ) ? $state : array();
		$status = isset( $state['status'] ) ? (string) $state['status'] : '';

		return array(
			'campaign_id' => absint( $campaign_id ),
			'task_id'     => isset( $state['task_id'] ) ? (string) $state['task_id'] : '',
			'status'      => $status,
			'label'       => wi_explainer_video_status_label( $status ),
			'tone'        => wi_explainer_video_status_tone( $status ),
			'notice'      => isset( $state['notice'] ) ? (string) $state['notice'] : '',
			'url'         => isset( $state['url'] ) ? (string) $state['url'] : '',
			'expires_at'  => isset( $state['expires_at'] ) ? (int) $state['expires_at'] : 0,
			'seconds'     => isset( $state['seconds'] ) ? (int) $state['seconds'] : 0,
			// What the panel should do next: keep asking (poll), or stop and let the host decide.
			'poll'        => in_array( $status, array( 'queued', 'running' ), true ),
			'finished'    => ( 'succeeded' === $status ),
			// true: this clip lives in the site's media library, so its link does not expire.
			// #FUND-P4 (Prüfer 2026-11-02): only while a link to the saved file really exists.
			'local'       => ( isset( $state['attachment_id'] ) && absint( $state['attachment_id'] ) > 0 && '' !== (string) ( isset( $state['url'] ) ? $state['url'] : '' ) ),
		);
	}
}

if ( ! function_exists( 'wi_explainer_video_ajax_submit' ) ) {
	/**
	 * AJAX: create one clip (wp_ajax_wi_explainer_video_submit).
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_submit() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$prompt      = isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['prompt'] ) ) : '';
		$seconds     = isset( $_POST['seconds'] ) ? absint( wp_unslash( (string) $_POST['seconds'] ) ) : WI_EXPLAINER_VIDEO_DEFAULT_SECONDS;

		// #FUND1 (Prüfer 2026-10-14): ONE campaign, ONE clip. Without this look at the stored
		// state a second click (reloaded tab, second window, impatient double press) started a
		// SECOND paid task and then overwrote the first one in the option — the first clip was
		// still running and being billed, but unfindable: no status, no link, no cancel. Refuse
		// before the HTTP call, name the running task, and leave the stored state untouched so
		// the panel still shows the clip that really runs.
		$running = wi_explainer_video_running_task( $campaign_id );
		if ( ! empty( $running ) ) {
			$running_id = isset( $running['task_id'] ) ? (string) $running['task_id'] : '';
			$label      = wi_explainer_video_status_label( isset( $running['status'] ) ? (string) $running['status'] : '' );
			wp_send_json_error(
				array_merge(
					wi_explainer_video_ajax_payload( $campaign_id, $running ),
					array(
						'code'    => 'task_still_running',
						'notice'  => sprintf(
							/* translators: 1: state word of the running clip, 2: the provider's task id */
							__( 'This webinar already has a clip that is %1$s (task %2$s), nothing was started, and nothing was charged a second time. Wait until it is finished, or cancel it first if you do not want it.', 'webinar-ignition' ),
							$label,
							'' !== $running_id ? $running_id : __( 'unknown', 'webinar-ignition' )
						),
					)
				),
				409
			);
		}

		$result = wi_explainer_video_submit( $prompt, $seconds );

		if ( empty( $result['ok'] ) ) {
			// A refusal is stored too, so a reload shows the same honest sentence instead of a
			// blank panel — and so the agent can read what happened.
			$state = wi_explainer_video_state_put(
				$campaign_id,
				array(
					'status' => '',
					'code'   => isset( $result['code'] ) ? (string) $result['code'] : '',
					'notice' => isset( $result['notice'] ) ? (string) $result['notice'] : '',
					'prompt' => wi_explainer_video_clamp_prompt( $prompt ),
					'seconds' => wi_explainer_video_clamp_seconds( $seconds ),
				)
			);
			wp_send_json_error(
				array_merge(
					wi_explainer_video_ajax_payload( $campaign_id, $state ),
					array( 'code' => isset( $result['code'] ) ? (string) $result['code'] : 'error' )
				),
				400
			);
		}

		// #FUND-1 (Prüfer 2026-11-06): a NEW task starts without a file. Its attachment id and its
		// local URL are cleared here, so the clip of the previous task can never be mistaken for
		// this one (keep_clip() checks the task id as well, this is the second belt).
		$state = wi_explainer_video_state_put(
			$campaign_id,
			array(
				'task_id'       => (string) $result['task_id'],
				'status'        => (string) $result['status'],
				'notice'        => (string) $result['notice'],
				'prompt'        => wi_explainer_video_clamp_prompt( $prompt ),
				'seconds'       => (int) $result['seconds'],
				'url'           => '',
				'expires_at'    => 0,
				'attachment_id' => 0,
			)
		);

		wp_send_json_success(
			array_merge(
				wi_explainer_video_ajax_payload( $campaign_id, $state ),
				array(
					'cost_estimate' => (float) $result['cost_estimate'],
					'model'         => (string) $result['model'],
					'privacy'       => (string) $result['privacy'],
				)
			)
		);
	}
}
add_action( 'wp_ajax_wi_explainer_video_submit', 'wi_explainer_video_ajax_submit' );

if ( ! function_exists( 'wi_explainer_video_ajax_cancel' ) ) {
	/**
	 * AJAX: stop the clip of this campaign (wp_ajax_wi_explainer_video_cancel).
	 *
	 * #FUND5 (Prüfer 2026-10-14): wi_explainer_video_cancel() existed but had no caller at all —
	 * dead code. The panel could start a paid clip and had no way to stop one, and the 429 answer
	 * sent the host to "wait". This is the panel's way out: it is offered only while the task is
	 * queued or running (see the button in wi_explainer_video_panel_html()), and it is the same
	 * one call the chat tool wi_explainer_video_cancel uses.
	 *
	 * The state after a cancel is OUR word, not the provider's: the task is gone at the provider,
	 * so keeping its id would only produce a 404 on the next poll. Status 'cancelled', no task id,
	 * no URL — the sentence that came back says what really happened.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_cancel() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$task_id     = isset( $_POST['task_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['task_id'] ) ) : '';

		$known = wi_explainer_video_state_get( $campaign_id );
		if ( '' === $task_id && isset( $known['task_id'] ) ) {
			$task_id = (string) $known['task_id'];
		}
		if ( '' === $task_id ) {
			wp_send_json_error( array( 'message' => __( 'No clip was started for this webinar yet.', 'webinar-ignition' ), 'code' => 'no_task_id' ), 404 );
		}

		$status = isset( $known['status'] ) ? (string) $known['status'] : '';
		$result = wi_explainer_video_cancel( $task_id, $status );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) $result['notice'],
					'code'    => (string) $result['code'],
				),
				400
			);
		}

		// #FUND-1: the task is gone at the provider, so the file no longer belongs to a task. The
		// attachment marker goes with it (the file itself stays in the media library, and the
		// notice that came back says exactly that).
		$state = wi_explainer_video_state_put(
			$campaign_id,
			array(
				'task_id'       => '',
				'status'        => 'cancelled',
				'notice'        => (string) $result['notice'],
				'url'           => '',
				'expires_at'    => 0,
				'attachment_id' => 0,
				'code'          => '',
			)
		);

		wp_send_json_success( wi_explainer_video_ajax_payload( $campaign_id, $state ) );
	}
}
add_action( 'wp_ajax_wi_explainer_video_cancel', 'wi_explainer_video_ajax_cancel' );

if ( ! function_exists( 'wi_explainer_video_ajax_status' ) ) {
	/**
	 * AJAX: read the state of the clip (wp_ajax_wi_explainer_video_status).
	 *
	 * Without a task_id in the request the stored one of the campaign is used — that is how the
	 * panel finds its clip again after a reload.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_status() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$task_id     = isset( $_POST['task_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['task_id'] ) ) : '';

		$known = wi_explainer_video_state_get( $campaign_id );
		if ( '' === $task_id && isset( $known['task_id'] ) ) {
			$task_id = (string) $known['task_id'];
		}
		if ( '' === $task_id ) {
			wp_send_json_error( array( 'message' => __( 'No clip was started for this webinar yet.', 'webinar-ignition' ), 'code' => 'no_task_id' ), 404 );
		}

		$result = wi_explainer_video_poll( $task_id );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) $result['notice'],
					'code'    => (string) $result['code'],
				),
				400
			);
		}

		$incoming = array(
			'task_id'    => (string) $result['task_id'],
			'status'     => (string) $result['status'],
			'notice'     => (string) $result['notice'],
			'url'        => (string) $result['url'],
			'expires_at' => (int) $result['expires_at'],
			'seconds'    => 0 === (int) $result['video_seconds'] ? 0 : (int) round( (float) $result['video_seconds'] ),
		);
		// A finished clip is fetched once into the media library here, so the panel can play a
		// link that does not die after 24 hours (Tobias 2026-11-02).
		if ( function_exists( 'wi_explainer_video_keep_clip' ) ) {
			$incoming = wi_explainer_video_keep_clip( $campaign_id, $incoming );
		}

		$state = wi_explainer_video_state_put( $campaign_id, $incoming );

		wp_send_json_success( wi_explainer_video_ajax_payload( $campaign_id, $state ) );
	}
}
add_action( 'wp_ajax_wi_explainer_video_status', 'wi_explainer_video_ajax_status' );

// ───────────────────────────────────────────────────────────────────────────────
// AJAX: three suggestions from the campaign's own texts, and the one press that
// puts a finished clip on the page and saves the campaign (Tobias 2026-11-06)
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_ajax_suggest' ) ) {
	/**
	 * AJAX: write three clip descriptions out of this campaign (wp_ajax_wi_explainer_video_suggest).
	 *
	 * Reads the campaign texts SERVER side (wi_explainer_video_suggest_context()), so the browser
	 * only ever sends the id. Nothing is stored and nothing is charged on the video side: this is
	 * a text step, and its failure leaves the description field exactly as usable as it was.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_suggest() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		if ( $campaign_id < 1 ) {
			wp_send_json_error( array( 'message' => __( 'No webinar was named.', 'webinar-ignition' ), 'code' => 'no_campaign' ), 400 );
		}
		if ( ! function_exists( 'wi_explainer_video_suggest' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This install cannot write suggestions. Type the description yourself, the field works without it.', 'webinar-ignition' ),
					'code'    => 'unavailable',
				),
				400
			);
		}

		// #FUND (Prüfer 2026-11-06): every press is a paid model call through the relay. The same
		// kind of brake the kernel puts in front of the clip tools (rate_floor, see
		// inc/wi-capability-kernel.php, wi_explainer_video): a fixed window, six in ten minutes,
		// and an honest line instead of a seventh call.
		$limit  = 6;
		$window = 600;
		$key    = 'wi_explainer_suggest_' . (int) get_current_user_id() . '_' . $campaign_id;
		$bucket = get_transient( $key );
		$now    = time();
		if ( ! is_array( $bucket ) || ! isset( $bucket['start'], $bucket['count'] ) || (int) $bucket['start'] < ( $now - $window ) ) {
			$bucket = array(
				'start' => $now,
				'count' => 0,
			);
		}
		if ( (int) $bucket['count'] >= $limit ) {
			wp_send_json_error(
				array(
					'message' => __( 'You have asked for suggestions six times in the last ten minutes, and every one of them is a paid model call. Nothing was sent this time. The description field above still works, and the button works again once those ten minutes are over.', 'webinar-ignition' ),
					'notice'  => __( 'You have asked for suggestions six times in the last ten minutes, and every one of them is a paid model call. Nothing was sent this time. The description field above still works, and the button works again once those ten minutes are over.', 'webinar-ignition' ),
					'code'    => 'rate_limited',
				),
				429
			);
		}
		$bucket['count'] = (int) $bucket['count'] + 1;
		set_transient( $key, $bucket, $window );

		$result = wi_explainer_video_suggest( $campaign_id );
		if ( empty( $result['ok'] ) ) {
			wp_send_json_error(
				array(
					'message' => (string) $result['notice'],
					'notice'  => (string) $result['notice'],
					'code'    => (string) $result['error'],
				),
				400
			);
		}

		wp_send_json_success( array( 'suggestions' => $result['suggestions'] ) );
	}
}
add_action( 'wp_ajax_wi_explainer_video_suggest', 'wi_explainer_video_ajax_suggest' );

if ( ! function_exists( 'wi_explainer_video_ajax_use_clip' ) ) {
	/**
	 * AJAX: put the finished clip on THIS page and save the campaign (wp_ajax_wi_explainer_video_use_clip).
	 *
	 * WHAT IT WRITES, and nothing else:
	 * - the media-library URL of the kept clip into the field the panel belongs to
	 *   (lp_cta_video_url for the registration page, ty_cta_video_url for the thank-you page),
	 * - on the registration page also lp_cta_type = 'video', because the page only shows a video
	 *   when its CTA type says so. Without that step the field would be filled and the page would
	 *   still show the old image or animation.
	 *
	 * HOW IT SAVES: through wi_ai_texts_write_campaign_fields() (inc/wi-ai-texts-async.php), the
	 * place this plugin already uses to set campaign fields server side. It writes the campaign
	 * option `webinarignition_campaign_<id>` as the object WebinarignitionManager hands out, with a
	 * byte-exact guard against a parallel write and with the campaign caches cleared afterwards.
	 * Nothing here serialises the campaign itself and nothing invents a second store.
	 *
	 * THE PROOF is the read-back at the end: the answer carries the value that is REALLY stored,
	 * not the value we meant to write. The panel mirrors exactly that.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_use_clip() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$field       = isset( $_POST['field'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_POST['field'] ) ) ) : '';
		$field       = (string) preg_replace( '/[^a-z0-9_]/', '', $field );
		$allowed     = array( 'lp_cta_video_url', 'ty_cta_video_url' );

		if ( $campaign_id < 1 || ! in_array( $field, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => __( 'This field cannot receive a clip.', 'webinar-ignition' ), 'code' => 'bad_field' ), 400 );
		}
		if ( ! function_exists( 'wi_explainer_video_state_get' ) ) {
			wp_send_json_error( array( 'message' => __( 'The clip path is not available on this install.', 'webinar-ignition' ), 'code' => 'unavailable' ), 400 );
		}

		// Only a clip that lives in OUR media library may go on a page: the provider link dies
		// after 24 hours, and the participant page must not show a dead player tomorrow.
		//
		// #FUND-1 (Prüfer 2026-11-06): and the file must belong to the task this webinar remembers
		// RIGHT NOW. A kept clip belongs to exactly one task; never hand out the file of an earlier
		// clip while a newer one is still being made.
		$state         = wi_explainer_video_state_get( $campaign_id );
		$state_task    = isset( $state['task_id'] ) ? trim( (string) $state['task_id'] ) : '';
		$state_status  = isset( $state['status'] ) ? (string) $state['status'] : '';
		$attachment_id = isset( $state['attachment_id'] ) ? absint( $state['attachment_id'] ) : 0;

		if ( in_array( $state_status, array( 'queued', 'running' ), true ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'This webinar has a clip that is still being made, and the clip in your media library belongs to an earlier one. Nothing was written. Wait until the new clip is finished, then use that one.', 'webinar-ignition' ),
					'code'    => 'clip_still_running',
				),
				409
			);
		}
		if ( $attachment_id < 1 || '' === $state_task ) {
			wp_send_json_error(
				array(
					'message' => __( 'There is no finished clip in your media library for this webinar yet, so nothing was written.', 'webinar-ignition' ),
					'code'    => 'no_kept_clip',
				),
				400
			);
		}
		$url = function_exists( 'wp_get_attachment_url' ) ? (string) wp_get_attachment_url( $attachment_id ) : '';
		if ( '' === $url ) {
			wp_send_json_error(
				array(
					'message' => __( 'The saved clip could not be found in your media library, so nothing was written.', 'webinar-ignition' ),
					'code'    => 'no_local_url',
				),
				400
			);
		}
		$mime = function_exists( 'get_post_mime_type' ) ? (string) get_post_mime_type( $attachment_id ) : '';
		if ( '' !== $mime && 0 !== strpos( $mime, 'video/' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'The saved file is not a video, so nothing was written.', 'webinar-ignition' ),
					'code'    => 'not_a_video',
				),
				400
			);
		}

		$is_registration = ( 'lp_cta_video_url' === $field );
		$type_field      = $is_registration ? 'lp_cta_type' : 'ty_cta_type';
		$fields          = array( $field => $url );
		if ( $is_registration ) {
			// The registration page renders its CTA by type. "video" is the stored value of
			// "Show Video" (UI/app/tab3.php); without it the new URL would never be shown. The
			// embed code goes too: the plugin's own video path clears it for the same reason
			// (WI_Capability_Kernel::apply_media_frame(), inc/wi-capability-kernel-part2.php:5230),
			// so an old embed cannot compete with the new MP4.
			$fields['lp_cta_type']       = 'video';
			$fields['lp_cta_video_code'] = '';
		} else {
			// Same for the thank-you page: its CTA area also switches by type, and the field
			// wins over a shortcode parameter (inc/lp/partials/thank_you_page/ty_message_area.php).
			$fields['ty_cta_type'] = 'video';
		}

		$written = false;
		if ( function_exists( 'wi_ai_texts_write_campaign_fields' ) ) {
			$written = (bool) wi_ai_texts_write_campaign_fields( $campaign_id, $fields );
		} else {
			// The same pattern the plugin uses elsewhere for one campaign field
			// (inc/wi-cta-link-checks.php, the demo purchase switch): read the object, set the
			// property, write it back.
			$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
			if ( is_object( $campaign ) ) {
				foreach ( $fields as $wi_field => $wi_value ) {
					$campaign->$wi_field = $wi_value;
				}
				unset( $wi_field, $wi_value );
				$written = (bool) update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
			}
		}

		if ( ! $written ) {
			wp_send_json_error(
				array(
					'message' => __( 'The campaign could not be saved, so the clip is not on the page yet. Nothing else was changed.', 'webinar-ignition' ),
					'code'    => 'save_failed',
				),
				500
			);
		}

		// THE proof: read the saved option back, not our intention. Only what stands there is
		// reported to the panel.
		$stored       = get_option( 'webinarignition_campaign_' . $campaign_id );
		$stored_value = ( is_object( $stored ) && isset( $stored->$field ) ) ? (string) $stored->$field : '';
		if ( $stored_value !== $url ) {
			wp_send_json_error(
				array(
					'message' => __( 'The saved campaign does not carry the clip, so nothing is promised here. Reload the page and try again.', 'webinar-ignition' ),
					'code'    => 'not_saved',
				),
				500
			);
		}

		$page_url = '';
		if ( is_object( $stored ) && class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_permalink' ) ) {
			$page_url = (string) WebinarignitionManager::webinarignition_get_permalink( $stored, $is_registration ? 'registration' : 'thankyou' );
		}

		wp_send_json_success(
			array(
				'saved'       => true,
				'field'       => $field,
				'value'       => $stored_value,
				'cta_type'    => ( isset( $stored->{$type_field} ) ? (string) $stored->{$type_field} : '' ),
				'type_field'  => $type_field,
				'live_label'  => $is_registration
					? __( 'Live on the registration page', 'webinar-ignition' )
					: __( 'Live on the thank you page', 'webinar-ignition' ),
				'live_url'    => $page_url,
			)
		);
	}
}
add_action( 'wp_ajax_wi_explainer_video_use_clip', 'wi_explainer_video_ajax_use_clip' );

if ( ! function_exists( 'wi_explainer_video_ajax_clear_video' ) ) {
	/**
	 * AJAX: empty the video field of this page and save (wp_ajax_wi_explainer_video_clear_video).
	 *
	 * #FUND-3 (Prüfer 2026-11-06): the smallest honest answer to a clip whose file was deleted in
	 * the media library. No hook on delete_attachment, no automatic rewrite of a campaign while
	 * the host is not looking: the panel shows the fact and the host clears the field in one press,
	 * with the same writer "Use this clip" uses and the same read-back as proof.
	 *
	 * It clears the FIELD only. The CTA type stays as it is, because what the page should show
	 * instead (an image, the animation, the built-in fallback) is the host's choice, not ours.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_clear_video() {
		wi_explainer_video_ajax_guard();

		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$field       = isset( $_POST['field'] ) ? strtolower( sanitize_text_field( wp_unslash( (string) $_POST['field'] ) ) ) : '';
		$field       = (string) preg_replace( '/[^a-z0-9_]/', '', $field );
		$allowed     = array( 'lp_cta_video_url', 'ty_cta_video_url' );

		if ( $campaign_id < 1 || ! in_array( $field, $allowed, true ) ) {
			wp_send_json_error( array( 'message' => __( 'This field cannot be cleared.', 'webinar-ignition' ), 'code' => 'bad_field' ), 400 );
		}

		$fields  = array( $field => '' );
		$written = false;
		if ( function_exists( 'wi_ai_texts_write_campaign_fields' ) ) {
			$written = (bool) wi_ai_texts_write_campaign_fields( $campaign_id, $fields );
		} else {
			$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
			if ( is_object( $campaign ) ) {
				$campaign->$field = '';
				$written          = (bool) update_option( 'webinarignition_campaign_' . $campaign_id, $campaign );
			}
		}

		if ( ! $written ) {
			wp_send_json_error(
				array(
					'message' => __( 'The campaign could not be saved, so the field still points at the missing file. Nothing else was changed.', 'webinar-ignition' ),
					'code'    => 'save_failed',
				),
				500
			);
		}

		// Proof, not intention: what stands in the option now.
		$stored       = get_option( 'webinarignition_campaign_' . $campaign_id );
		$stored_value = ( is_object( $stored ) && isset( $stored->$field ) ) ? (string) $stored->$field : '';
		if ( '' !== $stored_value ) {
			wp_send_json_error(
				array(
					'message' => __( 'The field still carries the old address, so nothing is promised here. Reload the page and try again.', 'webinar-ignition' ),
					'code'    => 'not_cleared',
				),
				500
			);
		}

		wp_send_json_success(
			array(
				'cleared' => true,
				'field'   => $field,
				'value'   => '',
			)
		);
	}
}
add_action( 'wp_ajax_wi_explainer_video_clear_video', 'wi_explainer_video_ajax_clear_video' );

// ───────────────────────────────────────────────────────────────────────────────
// The key in the admin: the field in WebinarIgnition, Settings (Tobias 2026-11-06)
//
// "Der Schlüssel wird in den globalen Einstellungen eingetragen. Nicht in wp-config.php,
// nicht als Umgebungsvariable, nicht über einen Filter. Für den Host ist der Code-Weg Quatsch,
// weil er ihn nicht erreichen kann."
//
// So the key lives in the general settings tab, next to the footer and the Turnstile fields:
// one password field that is always rendered empty, a masked state while a key is stored, one
// button that tests the key against the provider without creating anything, and one button that
// removes it. Nothing here ever prints the key.
// ───────────────────────────────────────────────────────────────────────────────

if ( ! function_exists( 'wi_explainer_video_key_tail' ) ) {
	/**
	 * The masked state of a key: what the admin may show of it, never the key itself.
	 *
	 * Four characters from the END are enough for a host to tell two keys apart, and they say
	 * nothing about the part that matters. A key too short to be real gets two characters, so a
	 * short test value is not printed almost completely.
	 *
	 * @param string $key Key in use.
	 * @return string Tail only, e.g. 'a1b2'. Empty string for an empty key.
	 */
	function wi_explainer_video_key_tail( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return '';
		}
		return substr( $key, strlen( $key ) > 8 ? -4 : -2 );
	}
}

if ( ! function_exists( 'wi_explainer_video_key_probe' ) ) {
	/**
	 * Ask the provider whether a key is accepted, without creating and without paying.
	 *
	 * Reads the task LIST (GET /v2/query/video_generation). A list call creates no task, so it
	 * cannot cost anything, and 401/403 is the provider's own answer about the key. The key does
	 * not appear in the returned text, in no part: the sentence is always ours.
	 *
	 * @param string $key Key to test.
	 * @return array{ok:bool,code:string,status:int,message:string}
	 */
	function wi_explainer_video_key_probe( $key ) {
		$out = array(
			'ok'      => false,
			'code'    => '',
			'status'  => 0,
			'message' => '',
		);

		$key = trim( (string) $key );
		if ( '' === $key ) {
			$out['code']    = 'no_key';
			$out['message'] = __( 'No key is entered and none is saved, so there is nothing to test. Paste the engy key first, then press Test key.', 'webinar-ignition' );
			return $out;
		}
		if ( ! function_exists( 'wp_remote_request' ) ) {
			$out['code']    = 'no_http';
			$out['message'] = __( 'This site cannot reach the outside world from PHP, so the key cannot be tested here.', 'webinar-ignition' );
			return $out;
		}

		$response = wp_remote_request(
			wi_explainer_video_api_base() . '/v2/query/video_generation',
			array(
				'method'  => 'GET',
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( function_exists( 'is_wp_error' ) && is_wp_error( $response ) ) {
			$out['code']    = 'unreachable';
			$out['message'] = __( 'The video service could not be reached from this site. That says nothing about the key, so try again in a moment.', 'webinar-ignition' );
			return $out;
		}

		$status        = function_exists( 'wp_remote_retrieve_response_code' ) ? (int) wp_remote_retrieve_response_code( $response ) : 0;
		$out['status'] = $status;

		if ( 401 === $status || 403 === $status ) {
			$out['code']    = 'bad_key';
			$out['message'] = __( 'Key not accepted. The video service rejected it, so check the key and enter it again.', 'webinar-ignition' );
			return $out;
		}
		if ( $status >= 200 && $status < 300 ) {
			$out['ok']      = true;
			$out['code']    = 'ok';
			$out['message'] = __( 'Key works. The video service accepted it and answered the task list.', 'webinar-ignition' );
			return $out;
		}

		$out['code']    = 'unexpected';
		$out['message'] = sprintf(
			/* translators: %d: HTTP status code returned by the video service */
			__( 'The video service answered with HTTP %d. That is neither a yes nor a no about the key, so try again in a moment.', 'webinar-ignition' ),
			$status
		);
		return $out;
	}
}

if ( ! function_exists( 'wi_explainer_video_settings_section' ) ) {
	/**
	 * The "Video (AI)" block of WebinarIgnition, Settings, general tab.
	 *
	 * Printed from admin/views/tabs/general.php INSIDE the general settings form, so the field is
	 * saved by the normal Save button (webinarignition_display_general_settings_tab()). The two
	 * buttons work through admin-ajax, because one of them must ask before it deletes anything.
	 *
	 * The stored key never reaches the markup: the input is always empty and the state line
	 * carries only its last four characters.
	 *
	 * @return void
	 */
	function wi_explainer_video_settings_section() {
		$saved  = trim( (string) get_option( 'wi_explainer_video_api_key', '' ) );
		$in_use = wi_explainer_video_api_key();
		$has    = ( '' !== $in_use );
		$tail   = wi_explainer_video_key_tail( $in_use );

		if ( '' !== $saved ) {
			// translators: %s: the last four characters of the stored key.
			$state_line = sprintf( __( 'Saved, ends in …%s', 'webinar-ignition' ), $tail );
		} elseif ( $has ) {
			// A key is in use but not this site's saved one. Name no mechanism, just the fact.
			// translators: %s: the last four characters of the key in use.
			$state_line = sprintf( __( 'A key is in use, ends in …%s', 'webinar-ignition' ), $tail );
		} else {
			$state_line = '';
		}
		?>
		<div class="form-group" id="wi-engy-key-group">
			<label class="col-sm-3 control-label" for="wi_explainer_video_api_key_field"><?php esc_html_e( 'Video (AI)', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
				<p class="help-block" style="margin-top:0;">
					<?php esc_html_e( 'Clips for your registration page and your thank you page are made by the video service engy (model MiniMax-H3). Enter the engy key here. Without a key no clip can be created.', 'webinar-ignition' ); ?>
				</p>
				<p class="help-block" style="margin:0 0 8px;">
					<?php
					// Where the key comes from. Without this line the host reads "engy key" and has to
					// search the provider's site himself (Tobias 2026-12-03).
					printf(
						/* translators: 1: link to the engy dashboard where the API key is created, 2: link to create an engy account */
						esc_html__( 'You create the key in the engy dashboard under API keys. It starts with sk-engy-. A key alone is not enough, because engy bills every second of video against your account balance. %1$s. No account yet? %2$s.', 'webinar-ignition' ),
						'<a href="' . esc_url( 'https://engy.ai/dashboard' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the dashboard', 'webinar-ignition' ) . '</a>',
						'<a href="' . esc_url( 'https://engy.ai/signup' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Create an account', 'webinar-ignition' ) . '</a>'
					);
					?>
				</p>
				<?php if ( '' !== $state_line ) : ?>
					<p id="wi-engy-key-state" style="margin:0 0 6px;color:#00844a;font-weight:600;">
						<span class="dashicons dashicons-yes-alt" style="color:#00844a;"></span>
						<?php echo esc_html( $state_line ); ?>
					</p>
				<?php else : ?>
					<p id="wi-engy-key-state" style="margin:0 0 6px;color:#b32d2e;font-weight:600;">
						<?php esc_html_e( 'No key saved yet.', 'webinar-ignition' ); ?>
					</p>
				<?php endif; ?>
				<input type="password" class="form-control" id="wi_explainer_video_api_key_field"
					name="wi_explainer_video_api_key" value="" autocomplete="new-password" spellcheck="false"
					placeholder="<?php echo esc_attr( $has ? __( 'Replace', 'webinar-ignition' ) : __( 'sk-engy-…', 'webinar-ignition' ) ); ?>"
					style="max-width:520px;">
				<span class="help-block">
					<?php esc_html_e( 'Paste the key and press Save. It is stored once and never shown again, only its last four characters stay visible. Leave this field empty to keep the saved key.', 'webinar-ignition' ); ?>
				</span>
				<p style="margin:8px 0 0;">
					<button type="button" class="button" id="wi-engy-key-test"><?php esc_html_e( 'Test key', 'webinar-ignition' ); ?></button>
					<?php if ( '' !== $saved ) : ?>
						<button type="button" class="button" id="wi-engy-key-remove"><?php esc_html_e( 'Remove key', 'webinar-ignition' ); ?></button>
					<?php endif; ?>
					<span id="wi-engy-key-result" style="margin-left:10px;font-weight:600;"></span>
				</p>
			</div>
		</div>
		<script>
		( function () {
			var group = document.getElementById( 'wi-engy-key-group' );
			if ( ! group ) {
				return;
			}
			var ajaxUrl  = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce    = <?php echo wp_json_encode( wp_create_nonce( 'webinarignition_ajax_nonce' ) ); ?>;
			var field    = document.getElementById( 'wi_explainer_video_api_key_field' );
			var result   = document.getElementById( 'wi-engy-key-result' );
			var testBtn  = document.getElementById( 'wi-engy-key-test' );
			var removeBtn = document.getElementById( 'wi-engy-key-remove' );
			var msgFail  = <?php echo wp_json_encode( __( 'The site answered with something that is not a reply. Reload the page and try again.', 'webinar-ignition' ) ); ?>;
			var msgNet   = <?php echo wp_json_encode( __( 'Your browser could not reach this site. Nothing was changed.', 'webinar-ignition' ) ); ?>;
			var msgSure  = <?php echo wp_json_encode( __( 'Remove the saved engy key from this site? No clip can be created until a key is entered again.', 'webinar-ignition' ) ); ?>;

			function say( text, bad ) {
				if ( ! result ) {
					return;
				}
				result.textContent = text || '';
				result.style.color = bad ? '#b32d2e' : '#00844a';
			}

			function post( action, extra, done ) {
				var body = new FormData();
				body.append( 'action', action );
				body.append( 'nonce', nonce );
				Object.keys( extra || {} ).forEach( function ( k ) {
					body.append( k, extra[ k ] );
				} );
				if ( testBtn ) {
					testBtn.disabled = true;
				}
				if ( removeBtn ) {
					removeBtn.disabled = true;
				}
				fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
					.then( function ( r ) {
						return r.json().then( function ( j ) {
							return { ok: !! ( j && j.success ), data: ( j && j.data ) || {} };
						}, function () {
							return { ok: false, data: { message: msgFail } };
						} );
					} )
					.catch( function () {
						return { ok: false, data: { message: msgNet } };
					} )
					.then( function ( answer ) {
						done( answer.ok, answer.data );
					} )
					.then( function () {
						if ( testBtn ) {
							testBtn.disabled = false;
						}
						if ( removeBtn ) {
							removeBtn.disabled = false;
						}
					} );
			}

			if ( testBtn ) {
				testBtn.addEventListener( 'click', function () {
					say( <?php echo wp_json_encode( __( 'Checking the key …', 'webinar-ignition' ) ); ?>, false );
					var typed = field ? field.value.trim() : '';
					post( 'wi_explainer_video_key_test', { key: typed }, function ( ok, data ) {
						say( ( data && data.message ) || msgFail, ! ok );
					} );
				} );
			}

			if ( removeBtn ) {
				removeBtn.addEventListener( 'click', function () {
					if ( ! window.confirm( msgSure ) ) {
						return;
					}
					post( 'wi_explainer_video_key_remove', {}, function ( ok, data ) {
						say( ( data && data.message ) || msgFail, ! ok );
						if ( ok ) {
							window.setTimeout( function () {
								window.location.reload();
							}, 1500 );
						}
					} );
				} );
			}
		}() );
		</script>
		<?php
	}
}

if ( ! function_exists( 'wi_explainer_video_ajax_key_test' ) ) {
	/**
	 * AJAX: test the key the host typed, or the one that is saved
	 * (wp_ajax_wi_explainer_video_key_test). Reads the task list, creates nothing, costs nothing.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_key_test() {
		wi_explainer_video_ajax_guard();

		$typed = isset( $_POST['key'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['key'] ) ) ) : '';
		$key   = ( '' !== $typed ) ? $typed : wi_explainer_video_api_key();

		$probe = wi_explainer_video_key_probe( $key );

		if ( empty( $probe['ok'] ) ) {
			wp_send_json_error(
				array(
					'code'    => (string) $probe['code'],
					'status'  => (int) $probe['status'],
					// What was tested, never the key: 'typed' or 'saved'.
					'source'  => ( '' !== $typed ) ? 'typed' : 'saved',
					'message' => (string) $probe['message'],
				),
				400
			);
		}

		wp_send_json_success(
			array(
				'code'    => 'ok',
				'status'  => (int) $probe['status'],
				// A typed key is not stored yet, and the answer says so, so the host does not
				// believe a Save happened that never did.
				'source'  => ( '' !== $typed ) ? 'typed' : 'saved',
				'message' => ( '' !== $typed )
					? __( 'Key works. The video service accepted it. Press Save so this site keeps it.', 'webinar-ignition' )
					: (string) $probe['message'],
			)
		);
	}
}
add_action( 'wp_ajax_wi_explainer_video_key_test', 'wi_explainer_video_ajax_key_test' );

if ( ! function_exists( 'wi_explainer_video_ajax_key_remove' ) ) {
	/**
	 * AJAX: remove the saved key (wp_ajax_wi_explainer_video_key_remove).
	 *
	 * Sets the option to an empty string, which is what "removed" means here: no second option,
	 * no flag, nothing about the request. The answer is read back from the option, not promised.
	 *
	 * @return void
	 */
	function wi_explainer_video_ajax_key_remove() {
		wi_explainer_video_ajax_guard();

		$had = trim( (string) get_option( 'wi_explainer_video_api_key', '' ) );
		update_option( 'wi_explainer_video_api_key', '' );

		// Proof, not intention: what the option carries now.
		$now = trim( (string) get_option( 'wi_explainer_video_api_key', '' ) );
		if ( '' !== $now ) {
			wp_send_json_error(
				array(
					'code'    => 'not_removed',
					'message' => __( 'The key is still stored, so nothing is promised here. Reload the page and press Remove key again.', 'webinar-ignition' ),
				),
				500
			);
		}

		if ( '' === $had ) {
			wp_send_json_success(
				array(
					'code'    => 'nothing_to_remove',
					'message' => __( 'No key was saved on this site, so there was nothing to remove.', 'webinar-ignition' ),
				)
			);
		}

		// A key that still answers afterwards comes from the site's own configuration, not from
		// this field. Said as a fact, without naming the mechanism (Tobias 2026-11-06).
		$still = ( '' !== wi_explainer_video_api_key() );

		wp_send_json_success(
			array(
				'code'    => 'removed',
				'message' => $still
					? __( 'The saved key was removed. This site still holds a key in its own configuration, so clips keep working.', 'webinar-ignition' )
					: __( 'The saved key was removed. No clip can be created until a key is entered again.', 'webinar-ignition' ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_explainer_video_key_remove', 'wi_explainer_video_ajax_key_remove' );
