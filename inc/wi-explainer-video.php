<?php
/**
 * WebinarIgnition — the explainer video ("Erklärvideo") a host can create in the console.
 *
 * WHAT THIS IS (Tobias 2026-10-14): the host presses one button and gets a short clip that
 * SHOWS what the WooCommerce upsell CTA in the live webinar room looks like. It is a demo for
 * the host (and for sales/marketing) — "show instead of describing". It is NOT a participant
 * video and it changes NOTHING in the room: no CTA, no coupon, no checkout path is touched.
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
 * most 7,000 characters; a clip usually takes a few minutes, so poll every 10–30 s; the download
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
 * ONE SOURCE, ONE STEP: the console panel, the backend agent, the Mini agent and the MCP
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
	 * Order (the same order wi_ai_resolve_credentials() uses for a provider key):
	 * filter → wp-config constant → server/environment variable → stored option. The option
	 * exists so a host without wp-config access can still connect — it is read, never written,
	 * by this file; whoever ships the key decides where it lives.
	 *
	 * @return string Never logged, never echoed, never sent anywhere but the provider host.
	 */
	function wi_explainer_video_api_key() {
		$key = (string) apply_filters( 'wi_explainer_video_api_key', '' );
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
		if ( '' === $key ) {
			$key = (string) get_option( 'wi_explainer_video_api_key', '' );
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
	 * The ONE sentence a caller shows when there is no key — says why, and what to do.
	 *
	 * @return string
	 */
	function wi_explainer_video_unavailable_notice() {
		return __( 'No engy key is set on this site, so no clip can be created here. The clip is made by MiniMax-H3 through engy. Set the key once — as the environment variable ENGY_API_KEY on your server, as WI_ENGY_API_KEY in wp-config.php, or through the filter wi_explainer_video_api_key — and this button works without any further change.', 'webinar-ignition' );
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
		return __( 'Privacy: the clip and its description are stored by the provider (engy / MiniMax) until the task is deleted — this is NOT covered by zero data retention. Do not describe anything you may not hand over to a third party.', 'webinar-ignition' );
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
	 * The prefilled description of the clip: the WooCommerce upsell CTA in the live webinar room.
	 *
	 * Written in English because that is what the video model was trained on, and short enough
	 * to stay far under the 7,000-character limit. The host may edit every word of it in the
	 * console — this is a starting point, not a fixed text.
	 *
	 * Honest limit, and the panel says it too: a generated clip is a SCENE, not a recording of
	 * this site's real console. Prices, product names and labels in it are illustrative.
	 *
	 * @return string
	 */
	function wi_explainer_video_default_prompt() {
		$prompt = __( 'Screen-recording look of a live webinar room on a laptop screen: the host video runs in the main area, and on the right side an offer card slides in — product photo, a bold price, a discount badge and a green buy button labelled "Get it now". The card settles, a small coupon chip appears beside the price, and the buy button pulses once. Clean, modern, professional studio interface, soft depth of field, no captions, no speaking.', 'webinar-ignition' );
		return (string) apply_filters( 'wi_explainer_video_default_prompt', $prompt );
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
				$out['notice'] = __( 'The engy account has too little credit for this clip — the provider holds the full length up front. Top the account up and press again.', 'webinar-ignition' );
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
				$out['notice'] = __( 'The provider refuses another clip for now — usually because too many clips are already queued or running on this engy account. Cancelling a clip that is still queued costs nothing: open the webinar that holds it and press "Cancel clip" in its panel, or let the agent cancel it (wi_explainer_video_cancel) — then press again. Waiting until some have finished works too.', 'webinar-ignition' );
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
			__( 'The clip was handed to the video service (task %1$s, %2$d seconds). It is queued now and usually takes a few minutes; the state can be read again any time.', 'webinar-ignition' ),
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
				$out['notice'] = __( 'The clip is queued and waits for a free GPU. It is usually a few minutes; ask again shortly.', 'webinar-ignition' );
				break;
			case 'running':
				$out['notice'] = __( 'The clip is being produced now. It is usually a few minutes; ask again shortly.', 'webinar-ignition' );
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
				$out['notice'] = __( 'The task was deleted at the provider. If the clip was already being produced by then, the provider may still bill the seconds it produced — that is the provider\'s bill, not something this plugin can promise away.', 'webinar-ignition' );
				break;
			case 'succeeded':
				$out['notice'] = __( 'The clip and its task were deleted at the provider, so the video file and the stored description are gone. The old link does not work any more.', 'webinar-ignition' );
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
	 * ever ran when something was written. A host who opened the console the next day read the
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
			if ( $stamp > 0 && $stamp < $cutoff ) {
				continue;
			}
			if ( isset( $state['expires_at'] ) && (int) $state['expires_at'] > 0 && (int) $state['expires_at'] < $now ) {
				$state['url']        = '';
				$state['expires_at'] = 0;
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
	 * is-good | is-bad | is-info — the same three tones the console already uses.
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
// Console AJAX — the panel's two calls (submit + read state). Same guard as the
// WooCommerce panel next to it: manage_options + the console nonce.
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
							__( 'This webinar already has a clip that is %1$s (task %2$s) — nothing was started, and nothing was charged a second time. Wait until it is finished, or cancel it first if you do not want it.', 'webinar-ignition' ),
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

		$state = wi_explainer_video_state_put(
			$campaign_id,
			array(
				'task_id' => (string) $result['task_id'],
				'status'  => (string) $result['status'],
				'notice'  => (string) $result['notice'],
				'prompt'  => wi_explainer_video_clamp_prompt( $prompt ),
				'seconds' => (int) $result['seconds'],
				'url'     => '',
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
	 * queued or running (see the button in inc/lp/console/air.php), and it is the same one call
	 * the chat tool wi_explainer_video_cancel uses.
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

		$state = wi_explainer_video_state_put(
			$campaign_id,
			array(
				'task_id'    => '',
				'status'     => 'cancelled',
				'notice'     => (string) $result['notice'],
				'url'        => '',
				'expires_at' => 0,
				'code'       => '',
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

		$state = wi_explainer_video_state_put(
			$campaign_id,
			array(
				'task_id'    => (string) $result['task_id'],
				'status'     => (string) $result['status'],
				'notice'     => (string) $result['notice'],
				'url'        => (string) $result['url'],
				'expires_at' => (int) $result['expires_at'],
				'seconds'    => 0 === (int) $result['video_seconds'] ? 0 : (int) round( (float) $result['video_seconds'] ),
			)
		);

		wp_send_json_success( wi_explainer_video_ajax_payload( $campaign_id, $state ) );
	}
}
add_action( 'wp_ajax_wi_explainer_video_status', 'wi_explainer_video_ajax_status' );
