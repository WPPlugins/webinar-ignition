<?php
/**
 * WebinarIgnition Capability Kernel — part 2 (HC import, plan apply, audit helpers).
 *
 * Split out of inc/wi-capability-kernel.php: Freemius' deployment preprocessor runs out of
 * memory on single files above ~1.15 MB. Loaded by the kernel before the class declaration,
 * so this is a pure file split — no method changed owner.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WI_Capability_Kernel_Part2 {

	/**
	 * #verifikation (Tobias 2026-09-03): did an OK write step actually change anything?
	 *
	 * A write tool answers ok:true even when nothing moved (the campaign already held exactly
	 * those values, or the intent carried no changeable instruction). The step result tells us
	 * via its real changed-list, so apply_plan() can tell a real success from a silent no-op
	 * instead of trusting the ok flag alone. Only ever consulted on ok:true steps.
	 *
	 * @param array $step_out Step result envelope ({ok, data, …}).
	 * @return bool True when the step was ok but reported an EMPTY change list.
	 */
	private static function step_result_reported_no_change( $step_out ) {
		if ( ! is_array( $step_out ) || empty( $step_out['ok'] ) ) {
			return false;
		}
		$data = ( isset( $step_out['data'] ) && is_array( $step_out['data'] ) ) ? $step_out['data'] : array();
		// The write tools that carry a real changed-list: improve ('improved'), configure
		// ('configured'), settings ('updated'), and the generic 'changed' label.
		foreach ( array( 'improved', 'configured', 'updated', 'changed' ) as $list_key ) {
			if ( array_key_exists( $list_key, $data ) ) {
				return empty( $data[ $list_key ] );
			}
		}
		// Some tools only report an explicit unchanged flag (no list at all).
		if ( array_key_exists( 'unchanged', $data ) ) {
			return ! empty( $data['unchanged'] );
		}
		// Unknown result shape: never invent a no-op we cannot see.
		return false;
	}

	/**
	 * #verifikation (Tobias 2026-09-03): does the plan intent ask for a CHANGE at all?
	 *
	 * The honest-no-op guard in apply_plan() must not turn a legitimate no-op into an error.
	 * A read-only plan never reaches it (read steps are skipped), and a "just check / just show
	 * me" intent (no change verb, no quoted edit target) stays a legitimate no-op. Only an
	 * intent that clearly wants something written counts as the error case.
	 *
	 * @param string $lower Lowercased plan intent.
	 * @return bool
	 */
	private static function intent_demands_change( $lower ) {
		$lower = trim( (string) $lower );
		if ( '' === $lower ) {
			return false;
		}
		// Strip the server's session-context prefix (apply_agent_session_context: "Improve webinar
		// <id>: …" / "Continue drafting …"), so the boilerplate "Improve" never makes a plain check
		// request look like a change command. The classification works on the host's own words.
		$core = preg_replace(
			'/^(?:improve\s+webinar\s+\d+\s*:\s*|continue\s+drafting[^:]*:\s*)/u',
			'',
			$lower
		);
		$core = trim( (string) $core );
		if ( '' === $core ) {
			return false;
		}
		// #verifikation/B3: a quoted edit target (the mini-chat's "> "…"" blockquote) is by
		// definition a change request and has PRIORITY over any check words — "check this and set
		// it to …" is still a change request.
		if ( false !== strpos( $core, '>' ) && false !== strpos( $core, '"' ) ) {
			return true;
		}
		// Clear change verbs also have priority over check words, so "check the status AND update
		// the title to X" / "prüf ob schon 3 Mails drin sind, sonst setz 3" still counts as a change
		// request instead of being misread as a pure read.
		if ( preg_match( '/\b(improve|update|change|set|add|remove|delete|edit|rename|move|shorten|extend|write|create|make|build|apply|verbesser|(?:ä|ae)nder|setz(?:e|en|t)?|erg(?:ä|ae)nz|entfern|l(?:ö|oe)sch|erstell|schreib|bau|korrigier)\b/u', $core ) ) {
			return true;
		}
		// No change signal at all: a pure check / read request is a legitimate no-op even when the
		// planner mapped it to a write step — never turn "nur prüfen", "zeig mir", "check the
		// status" into an error.
		if ( preg_match( '/\b(?:pr(?:ü|ue)f(?:e|en|ung)?|check(?:s)?|show|zeig(?:e|t)?|anschauen|ansehen|welche(?:r|s)?|wie\s+(?:steht|sieht|ist)|status|liste|list(?:ing)?s?|what\s+is|read|anzeigen|anzeige)\b/u', $core ) ) {
			return false;
		}
		return false;
	}

	/**
	 * #verifikation (Tobias 2026-09-03, Entscheid 1A): the final "nothing was changed" message.
	 *
	 * Short, actionable, in the host's language, DE primary with EN fallback, translated via
	 * __() so Loco Translate / the plugin's language packs can override it. Used BOTH for the
	 * silent-no-op error in apply_plan() and (via the same string) by the frontends.
	 *
	 * @return string
	 */
	private static function nothing_changed_message() {
		if ( function_exists( '__' ) ) {
			return __( 'Nothing was changed. Please tell me again more precisely what you want changed.', 'webinar-ignition' );
		}
		return 'Nothing was changed. Please tell me again more precisely what you want changed.';
	}

	/**
	 * #verifikation/Stufe 2 (Tobias 2026-09-03): may a plan be auto-retried?
	 *
	 * Control and destructive tools are the host's explicit call and never auto-retried — a
	 * retry would repeat a side effect (publish/toggle, delete webhook, delete campaign/leads,
	 * delete logs) the host did not ask to repeat. feaControlTools in the frontends names the
	 * same three, and the kernel marks destructive tools via annotations.destructive; both are
	 * checked here so the server-side guard is independent of the client.
	 *
	 * @param array<string,mixed> $plan Plan array with ['steps'].
	 * @return bool True when the plan is retry-safe (no control/destructive step).
	 */
	private static function plan_contains_control_or_destructive( $plan ) {
		if ( ! is_array( $plan ) || empty( $plan['steps'] ) || ! is_array( $plan['steps'] ) ) {
			return false;
		}
		// The three client-named control tools, plus the kernel's own destructive annotation.
		$control_tools = array( 'wi_master_switch' => 1, 'wi_room_switch' => 1, 'wi_delete_webhook' => 1 );
		foreach ( $plan['steps'] as $step ) {
			$tool = ( is_array( $step ) && ! empty( $step['tool'] ) ) ? sanitize_key( (string) $step['tool'] ) : '';
			if ( '' === $tool ) {
				continue;
			}
			if ( isset( $control_tools[ $tool ] ) ) {
				return true;
			}
			if ( isset( self::$tools[ $tool ]['annotations']['destructive'] ) && ! empty( self::$tools[ $tool ]['annotations']['destructive'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * #verifikation/Stufe 2 (Tobias 2026-09-03, Entscheid 2A): re-plan with a sharper intent and
	 * re-apply, exactly once, when the first apply changed nothing.
	 *
	 * The retry keeps the campaign context (the "Improve webinar <id>:" prefix that
	 * apply_agent_session_context() added when the plan was built) and wraps the host's OWN
	 * words in an explicit "change it for real now" instruction — the Root Cause was the planner
	 * reading a facts-restatement ("title …, video …, reminders …") instead of the host's
	 * command, so the sharper intent must carry that command unmistakably. Recursion is capped
	 * by self::$apply_retry_depth, so a retry that also no-ops returns the nothing_changed error
	 * instead of re-triggering.
	 *
	 * @param array<string,mixed> $plan        Original plan (already confirmed and applied as no-op).
	 * @param string              $plan_intent Sanitized plan intent.
	 * @param string              $plan_lower  Lowercased plan intent.
	 * @return array|null Apply/plan result, or null when no retry could be built.
	 */
	private static function auto_retry_noop( $plan, $plan_intent, $plan_lower ) {
		// Keep the campaign/draft context prefix and extract the host's own words after it.
		$prefix = '';
		$raw    = $plan_intent;
		if ( preg_match( '/^((?:improve\s+webinar\s+\d+\s*:\s*|continue\s+drafting[^:]*:\s*))/iu', $plan_intent, $m ) ) {
			$prefix = $m[1];
			$raw    = substr( $plan_intent, strlen( $m[1] ) );
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return null;
		}
		// Sharpener understood by the planner in either language: explicit "change it for real",
		// never a restatement of current facts. Kept bilingual because the host message can be DE
		// or EN and the directive must cut through regardless.
		$sharper = $prefix
			. __( 'Nothing was changed in the previous attempt. Change it now, really, exactly as requested — do not restate the current values: ', 'webinar-ignition' )
			. $raw;

		$preview = self::preview_plan( $sharper );
		if ( ! is_array( $preview ) || empty( $preview['ok'] ) || empty( $preview['data']['steps'] ) || ! is_array( $preview['data']['steps'] ) ) {
			// A failed re-plan is itself a signal: nothing to build, no retry to run.
			return null;
		}
		$retry_plan = $preview['data'];
		if ( ! is_array( $retry_plan['steps'] ) || 0 === count( $retry_plan['steps'] ) ) {
			return null;
		}
		// Refuse to auto-retry a re-plan that drifted into control/destructive territory.
		if ( self::plan_contains_control_or_destructive( $retry_plan ) ) {
			return null;
		}
		self::$apply_retry_depth++;
		try {
			$apply = self::apply_plan( $retry_plan, true );
		} finally {
			self::$apply_retry_depth--;
		}
		if ( ! is_array( $apply ) ) {
			return null;
		}
		// Mark the retry so callers can see the outcome came from an automatic second attempt.
		$apply['data'] = ( isset( $apply['data'] ) && is_array( $apply['data'] ) ) ? $apply['data'] : array();
		$apply['data']['retried'] = true;
		// Keep the retried plan's own results visible to the build log / UI readers.
		if ( ! isset( $apply['data']['retry_plan'] ) ) {
			$apply['data']['retry_plan'] = $retry_plan;
		}
		return $apply;
	}

	/**
	 * #A-dedupe (2026-07-28 incident): if this exact user asked for this exact
	 * (normalized) title within the dedupe window, reuse the webinar that was
	 * already created instead of creating another one. Returns a "create"
	 * result envelope shaped exactly like tool_create_webinar()'s success
	 * return (same top-level fields under `data`) so apply_plan()'s own
	 * $result['data']['id'] check and the JS findCreateResult() reader do not
	 * need to know the difference — plus `reused => true` so callers CAN tell
	 * when they care.
	 *
	 * Never blocks a legitimate create: only the same user + same normalized
	 * title inside the window is reused; anything else (different user,
	 * different title, window expired, no title at all) creates normally.
	 *
	 * @param array $args wi_create_webinar step args.
	 * @return array|null Reused "ok" envelope, or null to create normally.
	 */
	private static function maybe_reuse_recent_create( $args ) {
		if ( ! apply_filters( 'wi_agent_apply_plan_dedupe_enabled', true ) ) {
			return null;
		}
		$key = self::recent_create_dedupe_key( $args );
		if ( '' === $key ) {
			return null;
		}
		$existing_id = (int) wi_durable_mark_get( 'wi_agent_recent_create_' . $key );
		if ( $existing_id < 1 ) {
			return null;
		}
		$data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $existing_id ) : null;
		if ( ! is_object( $data ) ) {
			// The remembered webinar is gone (deleted, restore, etc.) — do not
			// block a real create on a stale pointer.
			wi_durable_mark_delete( 'wi_agent_recent_create_' . $key );
			return null;
		}
		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		return self::ok(
			array(
				'id'        => $existing_id,
				'status'    => ! empty( $data->webinar_status ) ? (string) $data->webinar_status : 'draft',
				'title'     => '' !== $title ? $title : self::webinar_title( $data, '' ),
				'type'      => ( isset( $data->camtype ) && in_array( (string) $data->camtype, array( 'auto', 'evergreen' ), true ) ) ? 'evergreen' : 'live',
				'reminders' => 0,
				'video'     => '',
				'edit_url'  => admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $existing_id ),
				'lp_url'    => ! empty( $data->default_registration_page ) ? (string) get_permalink( (int) $data->default_registration_page ) : '',
				'reused'    => true,
			)
		);
	}

	/**
	 * #A-dedupe: remember a just-created webinar id for the dedupe window so a
	 * resubmit of the identical create step reuses it (see maybe_reuse_recent_create()).
	 *
	 * @param array $args wi_create_webinar step args.
	 * @param int   $id   Newly created campaign id.
	 */
	private static function remember_recent_create( $args, $id ) {
		if ( ! apply_filters( 'wi_agent_apply_plan_dedupe_enabled', true ) ) {
			return;
		}
		$key = self::recent_create_dedupe_key( $args );
		$id  = (int) $id;
		if ( '' === $key || $id < 1 ) {
			return;
		}
		$window = (int) apply_filters( 'wi_agent_apply_plan_dedupe_window', 3 * MINUTE_IN_SECONDS );
		if ( $window < 1 ) {
			return;
		}
		// #A1451: durable mark, not a transient — with a persistent object cache a flush inside
		// the dedupe window dropped the pointer and a resubmit built the same webinar twice
		// (the 223/224/225 incident this guard exists for).
		wi_durable_mark_set( 'wi_agent_recent_create_' . $key, $id, $window );
	}

	/**
	 * #A-dedupe: idempotency key = current user + normalized title. Empty
	 * when no usable title is present — the guard only applies when a real
	 * title exists, exactly like tool_create_webinar()'s own title check.
	 *
	 * @param array $args wi_create_webinar step args.
	 * @return string Empty string when no key can be formed.
	 */
	private static function recent_create_dedupe_key( $args ) {
		$title = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		$title = trim( $title );
		if ( '' === $title ) {
			// #A1344: keep this guard in step with tool_create_webinar(). A step without a title
			// argument used to fail there anyway, so an empty key was harmless; now the title is
			// recovered from the host's own words, so such a step CAN succeed — and without the
			// same recovery here, a double-click would sail past the duplicate guard and build the
			// same webinar twice (the 223/224/225 incident this guard exists for).
			$ignored_source = '';
			$title          = trim( (string) self::create_title_from_host_words( $args, $ignored_source ) );
		}
		if ( '' === $title ) {
			return '';
		}
		$normalized = function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
		$normalized = trim( (string) preg_replace( '/\s+/u', ' ', $normalized ) );
		if ( '' === $normalized ) {
			return '';
		}
		return md5( get_current_user_id() . '|' . $normalized );
	}

	/* ------------------------------------------------------------------ *
	 * Snapshots + audit.
	 * ------------------------------------------------------------------ */

	/**
	 * Store the current webinar_data JSON before a write, as a ring buffer.
	 *
	 * @param int $campaign_id Campaign id.
	 */
	public static function snapshot( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return;
		}
		$prev = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( false === $prev ) {
			return;
		}
		$snaps = get_option( self::SNAPSHOT_OPTION, array() );
		if ( ! is_array( $snaps ) ) {
			$snaps = array();
		}
		$snaps[] = array(
			'campaign_id' => $campaign_id,
			'ts'          => time(),
			'data'        => wp_json_encode( $prev ),
		);
		if ( count( $snaps ) > self::SNAPSHOT_MAX ) {
			$snaps = array_slice( $snaps, -self::SNAPSHOT_MAX );
		}
		update_option( self::SNAPSHOT_OPTION, $snaps, false );
	}

	/**
	 * Append an audit entry (ring buffer, max AUDIT_MAX).
	 *
	 * @param string $event Event label.
	 * @param array  $meta  Small metadata payload.
	 */
	public static function record_audit( $event, $meta = array() ) {
		$log = get_option( self::AUDIT_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		$entry = array(
			'event' => sanitize_text_field( (string) $event ),
			'user'  => get_current_user_id(),
			'ts'    => time(),
			'meta'  => is_array( $meta ) ? $meta : array(),
		);
		$log[] = $entry;
		if ( count( $log ) > self::AUDIT_MAX ) {
			$log = array_slice( $log, -self::AUDIT_MAX );
		}
		update_option( self::AUDIT_OPTION, $log, false );

		// P11 — "WEBINAR GEBAUT" WIRD ENDLICH AUFGEZEICHNET.
		//
		// Gemessener Trichter vom 28.08.: 87 Texte -> 30 Uebergaben -> 8 angekommen. Der
		// entscheidende Schritt danach — wurde daraus wirklich ein Webinar? — stand
		// nirgends. Wir konnten also sehen, dass jemand ankommt, aber nicht, ob er
		// jemals etwas baut. Das ist die eine Zahl, an der sich das ganze Vorhaben
		// messen laesst.
		//
		// Hier und nicht an den zwei Aufrufstellen (KI-Weg und Vorlagen-Weg), damit der
		// naechste Bau-Weg ihn automatisch mitbringt, ohne dass jemand daran denkt.
		// Die Bau-Quittung reist mit, wenn es eine gibt: Sekunden, Rueckfaelle, Herkunft.
		if ( 'create_webinar' === $entry['event'] && function_exists( 'wi_agent_learn_emit' ) ) {
			$built = array(
				'feature' => 'wi-plugin',
				'summary' => 'webinar built',
			);
			// Kein 'entry_variant' hier: das Feld hat im Lernbuch bereits eine eigene
			// Bedeutung (wi_agent_entry_variant()) und wird von wi_agent_learn_emit()
			// ohnehin selbst gesetzt. Es mit dem Bau-Weg zu ueberschreiben haette zwei
			// Dinge in einem Feld vermischt — im Test kam prompt ein verstuemmeltes 'a'
			// heraus. Der Bau-Weg steht im Pruefprotokoll (record_audit), wo er hingehoert.
			if ( function_exists( 'wi_build_receipts_recent' ) ) {
				$recent = wi_build_receipts_recent( 1 );
				if ( ! empty( $recent[0] ) && is_array( $recent[0] ) ) {
					$r                    = $recent[0];
					$built['seconds']     = isset( $r['seconds'] ) ? (float) $r['seconds'] : 0;
					$built['degradings']  = isset( $r['degradings_n'] ) ? (int) $r['degradings_n'] : 0;
					$built['truncated']   = isset( $r['truncated'] ) ? (int) $r['truncated'] : 0;
					if ( ! empty( $r['origins'] ) && is_array( $r['origins'] ) ) {
						$built['texts_standard'] = isset( $r['origins']['template'] ) ? (int) $r['origins']['template'] : 0;
						$built['texts_written']  = ( isset( $r['origins']['written'] ) ? (int) $r['origins']['written'] : 0 )
							+ ( isset( $r['origins']['source'] ) ? (int) $r['origins']['source'] : 0 );
					}
				}
			}
			wi_agent_learn_emit( 'webinar_built', $built );
		}

		// #A1347: one gate for every caller, so no call site has to remember this.
		if ( self::audit_entry_is_failure( $entry ) ) {
			self::record_failure( $entry );
		} elseif ( self::audit_entry_built_something( $entry ) ) {
			// #A1373 (AF): the same gate, the other way round. A build that WORKED has to leave a
			// mark too, or the failure ring can only ever grow more wrong with time.
			update_option( self::BUILD_OK_OPTION, $entry['ts'], false );
		}
	}

	/**
	 * Is this audit event a BUILD of a webinar? (#A1373, narrowed by AI)
	 *
	 * Deliberately one shared answer for both directions: the reader that raises the "your build
	 * failed" warning and the writer that clears it must agree on what counts as a build, or the
	 * warning becomes unclearable by the very kind of success that should silence it. Kept as the
	 * literal condition the reader used inline before, so behaviour is unchanged where it already
	 * worked: 'apply_plan' (the plan summary) and anything naming create_webinar.
	 *
	 * AI (2026-07-30): 'invoke_refused:wi_create_webinar' used to count too — a REFUSED call never
	 * started a build; the model asked for an argument it made up or misnamed and the kernel said no
	 * before anything ran. That is a mistake of the assistant, not a build the host attempted and
	 * lost, and it is indistinguishable from a stray test line (measured live on staging: a leftover
	 * probe with 'id' as a made-up field opened every answer for an hour with "a build failed 38
	 * minutes ago"). A build that really started and failed — 'invoke:wi_create_webinar' with
	 * ok=false, or the bare 'create_webinar' — still counts; only the refusal prefix is excluded.
	 *
	 * @param string $event Audit event label.
	 * @return bool
	 */
	public static function audit_event_is_build( $event ) {
		$event = (string) $event;
		if ( 0 === strpos( $event, 'invoke_refused:' ) ) {
			return false;
		}
		return ( 'apply_plan' === $event || false !== strpos( $event, 'create_webinar' ) );
	}

	/**
	 * Did this audit entry actually BUILD something? (#A1454, E-015)
	 *
	 * audit_event_is_build() answers "is this the KIND of event a build arrives as", and both the
	 * reader and the writer need that same shared answer. But only the writer may clear the "your
	 * build failed" warning, and for that the kind is not enough. Measured on staging 2026-08-04:
	 * a host asking "which webinars do I have?" reaches apply_plan with one wi_list_webinars step,
	 * ok_steps 1, created_id 0 — nothing was built, yet the mark was set and two real build
	 * failures (03:27 and 04:48) fell silent. The host would never learn why his webinar did not
	 * appear, neither from the answer nor from the "Why did the build fail?" chip.
	 *
	 * Deliberately still decided by FORM, not by a list of tool names — the reasoning above
	 * audit_event_is_build() holds, it was only drawn too wide. The form here is the scope each
	 * tool declares at register(): a plan in which every step that succeeded was 'read' wrote
	 * nothing. Entries that are not plans (a bare create_webinar, invoke:wi_create_webinar with
	 * ok=true) carry no such meta and keep their previous answer, so #A1373 stays intact.
	 *
	 * @param array $entry Audit entry.
	 * @return bool
	 */
	public static function audit_entry_built_something( $entry ) {
		if ( ! is_array( $entry ) ) {
			return false;
		}
		if ( ! self::audit_event_is_build( isset( $entry['event'] ) ? $entry['event'] : '' ) ) {
			return false;
		}
		$meta = ( isset( $entry['meta'] ) && is_array( $entry['meta'] ) ) ? $entry['meta'] : array();
		// #A1513: a question is neither a failure nor a success. Without this it would land in the
		// wider answer just below ('invoke:wi_create_webinar' carries no write_steps/created_id) and
		// mark a build as having SUCCEEDED — which then silences real build failures for 24 hours,
		// the very mistake #A1454 removed from the read-only-plan case.
		if ( ! empty( $meta['question'] ) ) {
			return false;
		}
		// Only a plan carries these. Anything else keeps the old, wider answer.
		if ( ! array_key_exists( 'write_steps', $meta ) && ! array_key_exists( 'created_id', $meta ) ) {
			return true;
		}
		if ( isset( $meta['created_id'] ) && (int) $meta['created_id'] > 0 ) {
			return true;
		}
		return ( isset( $meta['write_steps'] ) && (int) $meta['write_steps'] > 0 );
	}

	/**
	 * When a build last succeeded, as a unix timestamp (#A1373). 0 when none is on record.
	 *
	 * #A1374: the option is only written from record_audit() onwards, so on every site that was
	 * already running before it existed it is simply absent — and the AF fix then stays asleep on
	 * exactly the sites that carry a stale warning right now. The customer site AF was measured on
	 * built its webinar successfully at 07:07 and 07:11, both BEFORE the fix arrived: nothing wrote
	 * a timestamp, so the failure of 07:04 would keep opening every answer for the rest of its 24h
	 * window. The evidence is already on disk — the audit ring holds those very build rows — so the
	 * first read seeds the mark from it instead of waiting for the next successful build.
	 * Seeded once (absent, not 0, is the trigger), and 0 is stored too so a site that genuinely
	 * never built does not rescan the ring on every chat turn.
	 *
	 * @return int
	 */
	public static function last_build_success_ts() {
		$stored = get_option( self::BUILD_OK_OPTION, null );
		if ( null !== $stored ) {
			return (int) $stored;
		}
		$seed = self::newest_build_success_ts_in_audit();
		update_option( self::BUILD_OK_OPTION, $seed, false );
		return $seed;
	}

	/**
	 * Newest successful build in the audit ring, as a unix timestamp (#A1374). 0 when there is none.
	 *
	 * Uses the same two answers the writer uses — audit_event_is_build() and its inverse
	 * audit_entry_is_failure() — so a seeded mark cannot mean anything different from one
	 * record_audit() would have written. The ring is short (AUDIT_MAX) and not autoloaded, which
	 * is why this runs once and the result is kept.
	 *
	 * @return int
	 */
	private static function newest_build_success_ts_in_audit() {
		$log = get_option( self::AUDIT_OPTION, array() );
		if ( ! is_array( $log ) ) {
			return 0;
		}
		$newest = 0;
		foreach ( $log as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['ts'] ) ) {
				continue;
			}
			// #A1454 (E-015): the same narrowed gate record_audit() uses. This path seeds the mark
			// from evidence already on disk, so the wide answer let a read-only plan in the ring
			// stand in for a successful build — and here it lands on EVERY site whose option is
			// still absent, on the first chat turn, without anyone building anything.
			if ( ! self::audit_entry_built_something( $entry ) || self::audit_entry_is_failure( $entry ) ) {
				continue;
			}
			$ts = (int) $entry['ts'];
			if ( $ts > $newest ) {
				$newest = $ts;
			}
		}
		return $newest;
	}

	/**
	 * Is this ok=false result a QUESTION to the host, not an attempt that failed? (#A1513)
	 *
	 * A refusal that only asks for something the host still has to say is not a broken build, and
	 * the difference is not cosmetic: an audit row that counts as a failed build opens EVERY later
	 * answer with "I tried and it did not work" for 24 hours (the FAILED BUILD rule in
	 * inc/wi-agent-chat.php, fed by wi_agent_recent_build_failures()). That is exactly the incident
	 * #A1373 removed once already, when a stray probe made every answer for an hour start with "a
	 * build failed 38 minutes ago".
	 *
	 * Measured after the host-name halt shipped (2026-08-05, commit 53f7348cb): one host asked
	 * nothing but a question and got two rows — 'invoke:wi_create_webinar' ok=false and the
	 * 'apply_plan' summary carrying the sentence as its error — count=1, minutes_ago=22.
	 *
	 * Deliberately NOT solved by routing the halt through refuse(): refuse() writes an EXTRA
	 * 'invoke_refused:' row (which audit_event_is_build() does exclude), but invoke() still records
	 * its own 'invoke:<tool>' row with ok=false afterwards, and apply_plan() still records the plan
	 * summary. Both of those would keep counting. So the marker has to travel on the audit meta,
	 * where both writers pass through the same gate in record_audit().
	 *
	 * A short, explicit list of codes rather than a shape, because the shape of a question and the
	 * shape of a failure are identical (ok=false with a sentence) — only the author of the call
	 * site knows which one it is. Every entry here must be a request for information that the host
	 * can answer in his next sentence.
	 *
	 * @param mixed $result Tool result array.
	 * @return bool
	 */
	public static function result_is_question( $result ) {
		if ( ! is_array( $result ) || ! empty( $result['ok'] ) ) {
			return false;
		}
		// A plan whose create step only ASKED something carries the answer up on its own result. Its
		// code deliberately stays 'create_failed' — panel, build log and quick_create all read that
		// one, so renaming it would break three readers — but without this flag the outer
		// 'invoke:wi_apply_plan' row still entered the failure ring for a question nobody had
		// answered yet. Measured on staging: one unanswered question left one such row behind.
		if ( ! empty( $result['question'] ) ) {
			return true;
		}
		$code = isset( $result['code'] ) ? (string) $result['code'] : '';
		// 'texts_approval_required' belongs here for the same reason as the presenter name: the build
		// stopped to ASK something the host answers in his next move ("ja, bau es"). Counting it as a
		// failed build would make the guard look like the damage the moment it starts working.
		// 'build_pending' (#A-async) is neither a question nor a failure: the texts are still being
		// written in the background, the client polls. It must not enter the failure ring either.
		// The live-date halts of required_create_fields_halt() (M2, 2026-09-08) ask the same way:
		// "on which day?", "which day do you mean?", "that date has passed" — each is a request for
		// information the host answers in his next sentence, not a failed build.
		return in_array( $code, array( 'host_name_required', 'texts_approval_required', 'build_pending', 'live_date_required', 'live_date_in_past', 'live_date_ambiguous', 'live_cannot_be_auto' ), true );
	}

	/**
	 * Does this audit entry describe something that went wrong? (#A1347)
	 *
	 * Judged by the SHAPE of the entry, never by a list of event names — every new tool and
	 * every future call site is covered without being added anywhere. Verified against the 100
	 * live entries on staging: 12 were recognised, all of them real failures.
	 *
	 * @param array $entry Audit entry as written by record_audit().
	 * @return bool
	 */
	public static function audit_entry_is_failure( $entry ) {
		if ( ! is_array( $entry ) ) {
			return false;
		}
		$event = isset( $entry['event'] ) ? (string) $entry['event'] : '';
		$meta  = ( isset( $entry['meta'] ) && is_array( $entry['meta'] ) ) ? $entry['meta'] : array();
		// #A1513: a question the host has not answered yet is not a failure — see
		// result_is_question(). Checked before every other signal, because a question carries all
		// of them (ok=false, create_failed, a sentence in 'error').
		if ( ! empty( $meta['question'] ) ) {
			return false;
		}
		// invoke:* always carries an explicit ok flag — false is the plainest signal there is.
		if ( array_key_exists( 'ok', $meta ) && empty( $meta['ok'] ) ) {
			return true;
		}
		if ( ! empty( $meta['create_failed'] ) ) {
			return true;
		}
		// A non-empty reason/error means somebody caught something. Both keys are written empty
		// on the happy path (apply_plan always sets 'error'), so emptiness must not count.
		foreach ( array( 'reason', 'error' ) as $key ) {
			if ( isset( $meta[ $key ] ) && is_scalar( $meta[ $key ] ) && '' !== trim( (string) $meta[ $key ] ) ) {
				return true;
			}
		}
		return (bool) preg_match( '/(_exception|error|failed|failure)/i', $event );
	}

	/**
	 * Append to the long-lived failure ring (#A1347). Only reached for failures, so the happy
	 * path pays nothing for it.
	 *
	 * @param array $entry Audit entry.
	 */
	private static function record_failure( $entry ) {
		$log = get_option( self::FAILURE_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		// This ring is meant to be long-lived, and the whole option is read and rewritten on
		// every failure — so a single very long reason must not be able to inflate it. The
		// longest real one measured (a refusal listing all 22 arguments of a tool) is ~260
		// characters; 500 keeps every real message whole and caps the pathological case.
		if ( isset( $entry['meta']['reason'] ) && is_scalar( $entry['meta']['reason'] ) ) {
			$entry['meta']['reason'] = substr( (string) $entry['meta']['reason'], 0, 500 );
		}
		if ( isset( $entry['meta']['error'] ) && is_scalar( $entry['meta']['error'] ) ) {
			$entry['meta']['error'] = substr( (string) $entry['meta']['error'], 0, 500 );
		}
		$log[] = $entry;
		if ( count( $log ) > self::FAILURE_MAX ) {
			$log = array_slice( $log, -self::FAILURE_MAX );
		}
		update_option( self::FAILURE_OPTION, $log, false );
	}

	/**
	 * Recent failures, newest first (#A1347).
	 *
	 * The reason a build broke is only worth writing down if somebody can still read it later —
	 * this is that reader. Used by the chat payload so the assistant can NAME a failed attempt
	 * instead of remembering it as "nothing has happened yet".
	 *
	 * @param int $limit           How many entries at most.
	 * @param int $max_age_seconds Ignore anything older than this (0 = no age limit).
	 * @return array[] Audit entries, newest first.
	 */
	public static function recent_failures( $limit = 5, $max_age_seconds = 0 ) {
		$log = get_option( self::FAILURE_OPTION, array() );
		if ( ! is_array( $log ) || empty( $log ) ) {
			return array();
		}
		$limit = max( 1, (int) $limit );
		$now   = time();
		$out   = array();
		for ( $i = count( $log ) - 1; $i >= 0; $i-- ) {
			$entry = $log[ $i ];
			if ( ! is_array( $entry ) ) {
				continue;
			}
			if ( $max_age_seconds > 0 && isset( $entry['ts'] ) && ( $now - (int) $entry['ts'] ) > (int) $max_age_seconds ) {
				break; // The ring is in time order, so everything before this is older still.
			}
			$out[] = $entry;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Deep, mutation-safe snapshot of a campaign data object (#P126/#P124 shared helper).
	 * A plain `clone` is shallow — nested stdClass/array properties would still be the
	 * same reference the apply_* methods mutate in place, hiding real diffs. Round-tripping
	 * through JSON gives an independent copy.
	 *
	 * @param object $data Campaign data object.
	 * @return object|null Deep copy, or null when $data is not usable.
	 */
	public static function campaign_field_snapshot( $data ) {
		if ( ! is_object( $data ) ) {
			return null;
		}
		$copy = json_decode( wp_json_encode( $data ) );
		return is_object( $copy ) ? $copy : null;
	}

	/**
	 * Field-level diff between two campaign datasets (#P126 improve, #P124 clone).
	 * Returns only the keys whose value actually differs — never the keys a caller
	 * merely attempted to set (that is the source of the "reported a change that
	 * did not happen" bug: reporting the intent's field list instead of the result).
	 *
	 * @param object|null $before      Campaign data before, from campaign_field_snapshot().
	 * @param object      $after       Campaign data after.
	 * @param string[]    $ignore_keys Keys to skip even if they differ (id, counters, …).
	 * @return string[] Changed field keys (raw campaign-data keys, e.g. 'webinarURLName2').
	 */
	public static function campaign_field_diff( $before, $after, $ignore_keys = array() ) {
		if ( ! is_object( $after ) ) {
			return array();
		}
		$before_vars = is_object( $before ) ? get_object_vars( $before ) : array();
		$after_vars  = get_object_vars( $after );
		$ignore      = array_flip( array_map( 'strval', (array) $ignore_keys ) );
		$keys        = array_unique( array_merge( array_keys( $before_vars ), array_keys( $after_vars ) ) );
		$changed     = array();
		foreach ( $keys as $key ) {
			if ( isset( $ignore[ $key ] ) ) {
				continue;
			}
			$b = array_key_exists( $key, $before_vars ) ? $before_vars[ $key ] : null;
			$a = array_key_exists( $key, $after_vars ) ? $after_vars[ $key ] : null;
			if ( is_array( $b ) || is_object( $b ) || is_array( $a ) || is_object( $a ) ) {
				if ( wp_json_encode( $b ) !== wp_json_encode( $a ) ) {
					$changed[] = $key;
				}
			} elseif ( (string) $b !== (string) $a ) {
				$changed[] = $key;
			}
		}
		return $changed;
	}

	/**
	 * Persist a campaign object and read it BACK FROM THE DATABASE to prove the write
	 * actually landed — never trust the in-memory object handed to update_option() as
	 * a stand-in for the truth. (#Axxx, 2026-07-28: five measured cases where the chat
	 * said "done" / "already stood that way" while the database kept the old value —
	 * e.g. duration staying 60 after "57 Minuten sind gesetzt", start_time landing at
	 * 08:32 after "12h Panama TZ". Every prior fix here still only re-read the SAME
	 * PHP object that was just written, so a save that silently failed to persist was
	 * impossible to catch.) This is field-agnostic on purpose — it reuses the same
	 * before/after diff every write already computes, so any field, including ones no
	 * one has thought to guard yet, gets the same guarantee for free.
	 *
	 * @param int         $id             Campaign id.
	 * @param object      $data           Mutated in-memory campaign object to persist.
	 * @param object|null $before         Snapshot from campaign_field_snapshot() taken BEFORE mutation.
	 * @param string[]    $attempted_keys Raw field keys campaign_field_diff() found changed in-memory
	 *                                    (the write intent this call must confirm actually persisted).
	 * @param string[]    $ignore_keys    Keys to exclude from the diff (id, counters, …).
	 * @return array {
	 *     @type bool     ok         True only if every attempted key is confirmed by a fresh DB read.
	 *     @type string[] mismatched Attempted keys NOT reflected in the fresh read — say this, don't hide it.
	 *     @type object   fresh      The freshly re-read campaign object. Use THIS, never $data, for any
	 *                               "*_written" field reported back to the host.
	 *     @type string[] schedule_gaps Empty, or the schedule fields the write would have left
	 *                               missing: 'webinar_date', 'webinar_start_time'.
	 * }
	 */
	private static function persist_and_verify_campaign( $id, $data, $before, $attempted_keys, $ignore_keys = array() ) {
		// Live-schedule rule (Tobias 2026-11-07): a live campaign is never written into a state
		// without a date and a start time. Checked on the object that is ABOUT TO BE WRITTEN and
		// before update_option(), for two reasons: the stored campaign then stays exactly as it
		// was, so the caller's "the old value is still there" sentence is true, and the
		// registration page never sits there without a term in the first place.
		//
		// Deliberately tied to the schedule fields: a text write on a legacy campaign that was
		// created without a term does land, and calling that a failed write would be its own lie.
		$wi_schedule_touched = (bool) array_intersect(
			array_values( (array) $attempted_keys ),
			array( 'webinar_date', 'webinar_start_time', 'webinar_timezone', 'webinar_event_start_gmt' )
		);
		$wi_schedule_gaps = $wi_schedule_touched ? self::live_schedule_gaps_of( $data ) : array();
		if ( ! empty( $wi_schedule_gaps ) ) {
			// Nothing was written, so the real state is the one still in the database. Read the
			// option itself: the manager hands back the very object that was just mutated here.
			$wi_stored = get_option( 'webinarignition_campaign_' . $id );
			if ( is_array( $wi_stored ) ) {
				$wi_stored = json_decode( wp_json_encode( $wi_stored ), false );
			}
			return array(
				'ok'            => false,
				'mismatched'    => array_values( array_unique( array_merge( array_values( (array) $attempted_keys ), $wi_schedule_gaps ) ) ),
				'fresh'         => is_object( $wi_stored ) ? $wi_stored : $data,
				'schedule_gaps' => $wi_schedule_gaps,
			);
		}

		update_option( 'webinarignition_campaign_' . $id, $data );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'webinarignition_campaign_' . $id, 'options' );
		}
		$fresh = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $id ) : null;
		if ( ! is_object( $fresh ) ) {
			// Cannot even vouch the campaign still reads back at all — never fall back to $data here.
			return array(
				'ok'         => false,
				'mismatched' => array_values( (array) $attempted_keys ),
				'fresh'      => $data,
			);
		}
		$persisted_changed = self::campaign_field_diff( $before, $fresh, $ignore_keys );
		$mismatched        = array_values( array_diff( array_values( (array) $attempted_keys ), $persisted_changed ) );
		$ok                = empty( $mismatched );

		if ( $ok ) {
			// Every write that actually landed broadcasts an "updated" push, so an open wp-admin
			// editor and connected live-room viewers reload the fresh state instead of showing stale
			// data (Ziel D "Admin lädt neu" — now for ALL settings, not just CTAs).
			self::notify_campaign_changed( $id, $fresh );
			// THEMA-wi-approved-texts (Tobias 2026-10-05): wurde in diesem Vorgang wirklich ein
			// Textfeld geschrieben, zieht der dauerhafte Besitz der freigegebenen Texte NUR die
			// angefassten Einheiten nach — die uebrigen bleiben Wort fuer Wort stehen. Ohne
			// Text-Achse passiert hier nichts (die Funktion steigt frueh aus).
			if ( function_exists( 'wi_approved_texts_sync_fields' ) ) {
				wi_approved_texts_sync_fields( $id, (array) $attempted_keys, $fresh );
			}
			// RÜCKGÄNGIG FÜR JEDEN KAMPAGNEN-SCHREIBVORGANG (Tobias 2026-11-22): bis heute legte
			// nur wi_update_settings einen Verlaufs-Schritt an. Ein Termin, ein Evergreen-Zeitplan
			// oder eine Blacklist laeuft ueber wi_configure_webinar — dort gab es keinen, also
			// antwortete der Chat auf "rückgängig" mit "nichts zum Rückgängigmachen". Hier ist die
			// eine Stelle, an der jeder gelandete Write vorbeikommt (configure, improve, settings,
			// Status): der VOR-Zustand der wirklich geaenderten Felder wird EIN Verlaufs-Schritt.
			self::push_campaign_field_history( $id, $before, $fresh, $persisted_changed );
			// The written data is only half of "saved": an anonymous visitor still gets the page
			// from a page cache. Nothing is done HERE on purpose — inc/wi-page-freshness.php
			// already hooks `updated_option` for every campaign write: it moves the generation
			// of our own page copy and purges the server cache (wi_fresh_bump() →
			// wi_purge_campaign_page_cache()). A second purge here made every save purge twice
			// (review 2026-11-08).
		}
		return array(
			'ok'            => $ok,
			'mismatched'    => $mismatched,
			'fresh'         => $fresh,
			'schedule_gaps' => array(),
		);
	}

	/**
	 * Sichert den VOR-Zustand geaenderter Kampagnen-Felder als EINEN Verlaufs-Schritt (20.11.2026).
	 *
	 * Eine Stelle fuer JEDEN gelandeten Write: persist_and_verify_campaign() ruft sie nach der
	 * bestaetigten Ruecklese. Der Stapel selbst liegt in wi-agent-chat.php (wi_fea_field_history_*),
	 * damit Chat-Ruecknahme und "Versionen"-Liste dieselbe Quelle lesen.
	 *
	 * Objekt-Werte (verschachtelte Kampagnenfelder) werden als Array gesichert und beim
	 * Zurueckschreiben wieder als Array geschrieben — kein Verlust, kein zweiter Speicher.
	 *
	 * @param int         $id          Kampagnen-ID.
	 * @param object|null $before      Zustand VOR dem Write.
	 * @param object      $after       Zustand NACH dem Write (frisch aus der DB gelesen).
	 * @param string[]    $changed_keys Die wirklich geaenderten Feldnamen.
	 * @return bool true, wenn ein Schritt angelegt wurde.
	 */
	private static function push_campaign_field_history( $id, $before, $after, $changed_keys ) {
		$id = absint( $id );
		if ( $id < 1 || ! is_object( $before ) || ! is_object( $after ) || ! function_exists( 'wi_fea_field_history_push' ) ) {
			return false;
		}
		// Zaehler und Zeitstempel sind keine Host-Aenderung: sie gehoeren in keinen Verlauf.
		$volatile = array( 'id', 'lead_count', 'webinar_lead_count', 'reg_count', 'total_registrants', 'last_updated', 'updated_at', 'modified' );
		$before_vars = get_object_vars( $before );
		$after_vars  = get_object_vars( $after );
		// Ein frisch angelegtes Webinar hat keinen VOR-Zustand: ein Verlaufs-Schritt daraus wuerde
		// beim Zuruecknehmen die halbe Kampagne leeren. Nur Aenderungen an einem BESTAND.
		if ( count( $before_vars ) < 3 || ! array_key_exists( 'webinarURLName2', $before_vars ) ) {
			return false;
		}
		$before_map  = array();
		$after_map   = array();
		$labels      = array();
		foreach ( (array) $changed_keys as $key ) {
			$key = (string) $key;
			if ( '' === $key || in_array( $key, $volatile, true ) ) {
				continue;
			}
			$b = array_key_exists( $key, $before_vars ) ? $before_vars[ $key ] : null;
			$a = array_key_exists( $key, $after_vars ) ? $after_vars[ $key ] : null;
			if ( is_object( $b ) ) {
				$b = json_decode( wp_json_encode( $b ), true );
			}
			if ( is_object( $a ) ) {
				$a = json_decode( wp_json_encode( $a ), true );
			}
			$before_map[ $key ] = $b;
			$after_map[ $key ]  = $a;
			$name   = self::humanize_changed_fields( array( $key ) );
			// Ein unbekanntes Feld heisst in humanize_changed_fields() nur "1 more setting" —
			// fuer den Rueckweg ist der echte Feldname ehrlicher als eine leere Zeile.
			$plain  = isset( $name[0] ) ? (string) $name[0] : '';
			if ( '' === $plain || preg_match( '/^\d+\s+more\s+settings?$/i', $plain ) || false !== strpos( $plain, 'weitere Einstellung' ) ) {
				$plain = self::campaign_field_label( $key );
				if ( '' === $plain ) {
					$plain = $key;
				}
			}
			$old    = is_scalar( $b ) ? trim( wp_strip_all_tags( (string) $b ) ) : ( is_array( $b ) ? '[' . count( $b ) . ']' : '' );
			$new    = is_scalar( $a ) ? trim( wp_strip_all_tags( (string) $a ) ) : ( is_array( $a ) ? '[' . count( $a ) . ']' : '' );
			$labels[] = $plain . ': ' . self::history_clip_text( $old, 40 ) . ' → ' . self::history_clip_text( $new, 40 );
		}
		if ( empty( $before_map ) ) {
			return false;
		}
		// Eine Zeile, kein Textberg: mehr als drei Felder werden zusammengefasst (der komplette
		// Satz steht in der Antwort; der Host braucht den Kern, nicht jede Reminder-Spalte).
		if ( count( $labels ) > 3 ) {
			$rest   = count( $labels ) - 2;
			$labels = array_slice( $labels, 0, 2 );
			$labels[] = sprintf(
				/* translators: %d: number of further changed settings in one undo step. */
				_n( '%d more change', '%d more changes', $rest, 'webinar-ignition' ),
				$rest
			);
		}
		return (bool) wi_fea_field_history_push( $id, $before_map, $after_map, implode( ' | ', $labels ) );
	}

	/**
	 * Setzt gespeicherte Kampagnenfelder auf einen frueheren Stand zurueck (Tobias 2026-11-22).
	 *
	 * Der Rueckweg fuer JEDEN Write, nicht nur fuer die Textfelder von wi_update_settings: ein
	 * Termin (webinar_date), ein Evergreen-Tag (auto_blacklisted_dates) oder ein Zeitplan liegt
	 * nicht auf dessen Allowlist. Geschrieben wird ueber DENSELBEN persist-and-verify-Pfad wie
	 * jeder andere Write, also mit Ruecklese und (durch persist_and_verify_campaign) wieder mit
	 * eigenem Verlaufs-Schritt — der Rueckgriff bleibt selbst rueckgaengig.
	 *
	 * Nur die Felder, die die Kampagne wirklich fuehrt, und nie ein Tabu-Feld. Die Werte kommen
	 * ausschliesslich aus dem serverseitigen Verlaufs-Stapel, nie aus einem Modell-Argument.
	 *
	 * @param int   $id     Kampagnen-ID.
	 * @param array $fields Map Feldname => Wert VOR dem Write.
	 * @return array{ok:bool,code?:string,changed?:bool}
	 */
	public static function restore_campaign_fields( $id, $fields ) {
		$id     = absint( $id );
		$fields = is_array( $fields ) ? $fields : array();
		if ( $id < 1 || empty( $fields ) ) {
			return array( 'ok' => false, 'code' => 'field_step_not_found' );
		}
		$data = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_webinar_data( $id ) : null;
		if ( ! is_object( $data ) ) {
			return array( 'ok' => false, 'code' => 'not_found' );
		}
		$taboo     = self::agent_taboo_field_keys();
		$available = get_object_vars( $data );
		// Zustand VOR der Aenderung: persist_and_verify_campaign vergleicht gegen DIESEN Stand,
		// sonst saehe es keinen Unterschied und meldete einen Write, der nicht landete.
		$before    = self::campaign_field_snapshot( $data );
		$attempted = array();
		$needs     = array();
		foreach ( $fields as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key || in_array( $key, $taboo, true ) || ! array_key_exists( $key, $available ) ) {
				continue;
			}
			$target       = is_array( $value ) ? $value : ( is_scalar( $value ) || null === $value ? (string) $value : '' );
			$current      = $available[ $key ];
			$attempted[]  = $key;
			$same         = is_array( $current ) || is_array( $target )
				? ( wp_json_encode( $current ) === wp_json_encode( $target ) )
				: ( (string) $current === (string) $target );
			if ( ! $same ) {
				$data->{$key} = $target;
				$needs[]      = $key;
			}
		}
		if ( empty( $attempted ) ) {
			return array( 'ok' => false, 'code' => 'field_step_not_found', 'restored' => array() );
		}
		if ( empty( $needs ) ) {
			// Stand schon so: kein Write, kein Verlaufs-Schritt, aber ehrlich "unveraendert".
			return array( 'ok' => true, 'changed' => false, 'unchanged' => true, 'restored' => $attempted );
		}
		self::snapshot( $id );
		$verify  = self::persist_and_verify_campaign( $id, $data, $before, $needs, array( 'id' ) );
		if ( empty( $verify['ok'] ) ) {
			return array( 'ok' => false, 'code' => 'persist_mismatch', 'restored' => array() );
		}
		self::record_audit( 'restore_campaign_fields', array( 'id' => $id, 'fields' => $attempted ) );
		return array( 'ok' => true, 'changed' => true, 'restored' => $attempted );
	}

	/**
	 * The one plain sentence for a refused schedule write, in the host's admin language.
	 *
	 * Same words as the wp-admin save (wi_create_live_schedule_message() in callback2.php):
	 * one rule, one wording, wherever the write comes from.
	 *
	 * @param string[] $gaps From persist_and_verify_campaign()['schedule_gaps'].
	 * @return string
	 */
	private static function live_schedule_refusal_message( $gaps ) {
		$has_date = in_array( 'webinar_date', (array) $gaps, true ) || in_array( 'date', (array) $gaps, true );
		$has_time = in_array( 'webinar_start_time', (array) $gaps, true ) || in_array( 'time', (array) $gaps, true );
		$short    = array();
		if ( $has_date ) {
			$short[] = 'date';
		}
		if ( $has_time ) {
			$short[] = 'time';
		}
		if ( ! empty( $short ) && function_exists( 'wi_create_live_schedule_message' ) ) {
			return wi_create_live_schedule_message( $short, 'save' );
		}
		return 'A live webinar needs a date and a start time, and this one has neither yet, so nothing was saved. Please pick the day and the time it starts.';
	}

	/**
	 * What a stored campaign is missing for a live schedule — read from the database object.
	 *
	 * An existing canonical instant counts as a complete schedule: the participant pages read
	 * that field first (WiEventSchedule::from_campaign_live()), so such a campaign does show
	 * its date even when the legacy fields are empty. Only a campaign with neither is broken.
	 *
	 * @param object $campaign Campaign data object.
	 * @return string[] 'webinar_date', 'webinar_start_time' — empty when nothing is missing.
	 */
	private static function live_schedule_gaps_of( $campaign ) {
		if ( ! is_object( $campaign ) || ! class_exists( 'WiEventSchedule' ) ) {
			return array();
		}
		if ( ! empty( $campaign->webinar_event_start_gmt ) ) {
			return array();
		}
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $campaign ) ) {
			return array();
		}
		if ( self::webinar_is_evergreen( $campaign ) ) {
			return array();
		}
		$gaps = WiEventSchedule::live_event_gaps(
			isset( $campaign->webinar_date ) ? (string) $campaign->webinar_date : '',
			isset( $campaign->webinar_start_time ) ? (string) $campaign->webinar_start_time : ''
		);
		$keys = array();
		if ( in_array( 'date', $gaps, true ) ) {
			$keys[] = 'webinar_date';
		}
		if ( in_array( 'time', $gaps, true ) ) {
			$keys[] = 'webinar_start_time';
		}
		return $keys;
	}

	/**
	 * Plain-language labels for the reminder/follow-up mail slots 1-5 (#0i). Wording follows
	 * the FACTORY DEFAULT timing from wi_mail_notif_offset_defaults() — a host who moved slot 3
	 * still sees "at the start", because the label names the slot's role, not whatever offset
	 * happens to be configured right now.
	 *
	 * @return array<int,string> Slot number (1-5) => label.
	 */
	private static function reminder_slot_labels() {
		return array(
			1 => __( 'Reminder email, one day before', 'webinar-ignition' ),
			2 => __( 'Reminder email, one hour before', 'webinar-ignition' ),
			3 => __( 'Reminder email, at the start', 'webinar-ignition' ),
			4 => __( 'Reminder email, after the webinar', 'webinar-ignition' ),
			5 => __( 'Follow-up email, one day after', 'webinar-ignition' ),
		);
	}

	/**
	 * Raw campaign-data field key => plain host label (#0i "Updated: webinarURLName2,
	 * appname" bug). campaign_field_diff() returns real get_object_vars() property names —
	 * database-shaped keys nobody outside this codebase should ever have to read. This is the
	 * one place that translates them for a host-facing message. A key missing here is NOT a
	 * bug: humanize_changed_fields() folds anything absent from this table into a "N more
	 * settings" count instead of ever printing the raw key (Regel 2 — a database field name in
	 * the host's face is worse than an imprecise one).
	 *
	 * @return array<string,string> Raw field key => translated label.
	 */
	public static function campaign_field_labels() {
		$labels = array(
			'webinarURLName2'                 => __( 'Webinar title', 'webinar-ignition' ),
			'appname'                          => __( 'Internal name', 'webinar-ignition' ),
			'webinar_permalink'                => __( 'Webinar URL', 'webinar-ignition' ),
			'webinar_template'                 => __( 'Webinar format', 'webinar-ignition' ),
			'camtype'                          => __( 'Webinar format', 'webinar-ignition' ),
			'webinar_lang'                     => __( 'Webinar language', 'webinar-ignition' ),
			'settings_language'                => __( 'Webinar language', 'webinar-ignition' ),
			// #Sprachwechsel (2026-10-02): die sichtbaren Standard-Beschriftungen des Formulars.
			'lp_optin_btn'                     => __( 'Registration button', 'webinar-ignition' ),
			'lp_optin_btn_short'               => __( 'Registration button (mobile)', 'webinar-ignition' ),
			'lp_optin_name'                    => __( 'Name field label', 'webinar-ignition' ),
			'lp_optin_email'                   => __( 'Email field label', 'webinar-ignition' ),
			'webinar_status'                   => __( 'Publish status', 'webinar-ignition' ),
			'webinar_switch'                   => __( 'Live status (countdown / live / replay)', 'webinar-ignition' ),
			'webinar_date'                     => __( 'Date and time', 'webinar-ignition' ),
			'webinar_start_time'               => __( 'Date and time', 'webinar-ignition' ),
			'webinar_start_time_submit'        => __( 'Date and time', 'webinar-ignition' ),
			'webinar_date_submit'              => __( 'Date and time', 'webinar-ignition' ),
			'webinar_timezone'                 => __( 'Time zone', 'webinar-ignition' ),
			'webinar_start_duration'           => __( 'Webinar duration', 'webinar-ignition' ),
			'auto_video_length'                => __( 'Webinar duration', 'webinar-ignition' ),
			'webinar_host'                     => __( 'Host name', 'webinar-ignition' ),
			'webinar_desc'                     => __( 'Registration copy', 'webinar-ignition' ),
			'lp_sales_copy'                    => __( 'Landing sales copy', 'webinar-ignition' ),
			'lp_host_info'                     => __( 'Host info block', 'webinar-ignition' ),
			'lp_offer_description'             => __( 'Offer description', 'webinar-ignition' ),
			'lp_main_headline'                 => __( 'Landing headline', 'webinar-ignition' ),
			'cd_headline'                      => __( 'Countdown headline', 'webinar-ignition' ),
			'ty_ticket_headline'               => __( 'Thank-you headline', 'webinar-ignition' ),
			'ty_ticket_subheadline'            => __( 'Thank-you sub-headline', 'webinar-ignition' ),
			'custom_registration_page'         => __( 'Registration page', 'webinar-ignition' ),
			'custom_registration_pages'        => __( 'Registration page variants', 'webinar-ignition' ),
			'default_registration_page'        => __( 'Registration page', 'webinar-ignition' ),
			'custom_thankyou_page'             => __( 'Thank-you page', 'webinar-ignition' ),
			'email_signup_sbj'                 => __( 'Confirmation email subject', 'webinar-ignition' ),
			'email_signup_body'                => __( 'Confirmation email', 'webinar-ignition' ),
			'email_signup_heading'             => __( 'Confirmation email heading', 'webinar-ignition' ),
			'email_signup_preview'             => __( 'Confirmation email preview text', 'webinar-ignition' ),
			'video_integration'                => __( 'Video source', 'webinar-ignition' ),
			'webinar_video_type_toggle'        => __( 'Video source', 'webinar-ignition' ),
			'webinar_iframe_source'            => __( 'Video source', 'webinar-ignition' ),
			'webinar_source_toggle'            => __( 'Video source', 'webinar-ignition' ),
			'webinar_live_video'               => __( 'Webinar room video', 'webinar-ignition' ),
			'webinar_youtube_url'              => __( 'YouTube video', 'webinar-ignition' ),
			'wi_agent_youtube_url'             => __( 'YouTube video', 'webinar-ignition' ),
			'wi_streaming_use_global'          => __( 'Video source', 'webinar-ignition' ),
			'lp_cta_type'                      => __( 'Registration teaser', 'webinar-ignition' ),
			'lp_cta_image'                     => __( 'Registration image', 'webinar-ignition' ),
			'lp_cta_video_code'                => __( 'Registration video', 'webinar-ignition' ),
			'lp_cta_video_url'                 => __( 'Registration video', 'webinar-ignition' ),
			'ty_cta_type'                      => __( 'Thank-you teaser', 'webinar-ignition' ),
			'ty_cta_image'                     => __( 'Thank-you image', 'webinar-ignition' ),
			'ty_cta_video_code'                => __( 'Thank-you video', 'webinar-ignition' ),
			'ty_cta_video_url'                 => __( 'Thank-you video', 'webinar-ignition' ),
			'additional_cta_html'              => __( 'Offer / CTA', 'webinar-ignition' ),
			'live_ctas'                        => __( 'Offer / CTA', 'webinar-ignition' ),
			'wi_commerce_provider'             => __( 'Offer / checkout provider', 'webinar-ignition' ),
			'wi_commerce_url'                  => __( 'Offer / checkout link', 'webinar-ignition' ),
			'wi_commerce_affiliate'            => __( 'Offer / affiliate ID', 'webinar-ignition' ),
			'auto_action_time'                 => __( 'Offer timing', 'webinar-ignition' ),
			'auto_today'                       => __( 'Instant access', 'webinar-ignition' ),
			'auto_action'                      => __( 'Evergreen offer trigger', 'webinar-ignition' ),
			'auto_video_url'                   => __( 'Replay video', 'webinar-ignition' ),
			'auto_video_url2'                  => __( 'Replay video (backup source)', 'webinar-ignition' ),
			'wi_agent_thread_json'             => __( 'Agent conversation notes', 'webinar-ignition' ),
			'wi_mail_notif_ai_offset_migrated' => __( 'Reminder timing (migrated)', 'webinar-ignition' ),
		);

		$slots = self::reminder_slot_labels();
		for ( $num = 1; $num <= 5; $num++ ) {
			$slot_label = $slots[ $num ];
			$labels[ "email_notiff_{$num}" ]               = $slot_label;
			$labels[ "email_notiff_enabled_{$num}" ]       = $slot_label;
			$labels[ "email_notiff_sbj_{$num}" ]           = $slot_label;
			$labels[ "email_notiff_body_{$num}" ]          = $slot_label;
			$labels[ "email_notiff_{$num}_heading" ]       = $slot_label;
			$labels[ "email_notiff_{$num}_preview" ]       = $slot_label;
			$labels[ "email_notiff_schedule_mode_{$num}" ] = $slot_label;
			$labels[ "email_notiff_offset_value_{$num}" ]  = $slot_label;
			$labels[ "email_notiff_offset_unit_{$num}" ]   = $slot_label;
			$labels[ "email_notiff_offset_dir_{$num}" ]    = $slot_label;
		}

		$evergreen_schedule_label = __( 'Evergreen schedule', 'webinar-ignition' );
		for ( $block = 1; $block <= 3; $block++ ) {
			$labels[ "auto_time_{$block}" ]     = $evergreen_schedule_label;
			$labels[ "auto_weekdays_{$block}" ] = $evergreen_schedule_label;
		}
		foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $weekday ) {
			$labels[ "auto_{$weekday}" ] = $evergreen_schedule_label;
		}

		// Fields that hold the host's own wording and were missing from this table. Measured
		// 2026-08-27: 22 of the 52 fields protected by wi_campaign_content_guard_keys() had no
		// label, and Regel 2 above forbids printing a raw key to a host — so a message about
		// them would have read "lp_optin_spam" instead of "Privacy note under the form".
		$labels['lp_optin_spam']                = __( 'Privacy note under the form', 'webinar-ignition' );
		$labels['lp_optin_closed']              = __( 'Text when registration is closed', 'webinar-ignition' );
		$labels['lp_webinar_subheadline']       = __( 'Landing sub-headline', 'webinar-ignition' );
		$labels['lp_metashare_title']           = __( 'Share title', 'webinar-ignition' );
		$labels['lp_metashare_desc']            = __( 'Share description', 'webinar-ignition' );
		$labels['webinar_info_block_desc']      = __( 'Webinar info block', 'webinar-ignition' );
		$labels['webinar_qa_thankyou']          = __( 'Q&A thank-you text', 'webinar-ignition' );
		$labels['replay_closed']                = __( 'Text when the replay is closed', 'webinar-ignition' );
		$labels['replay_order_html']            = __( 'Replay offer block', 'webinar-ignition' );
		$labels['ty_calendar_html']             = __( 'Thank-you calendar block', 'webinar-ignition' );
		$labels['ty_cta_html']                  = __( 'Thank-you call to action', 'webinar-ignition' );
		// #ty-felder (Tobias 2026-09-15): the thank-you page copy fields (tab4), the webinar
		// info block (tab2) and replay_closed (tab5) — labels so a host-facing confirmation
		// never prints a raw field key.
		$labels['ty_webinar_headline']          = __( 'Webinar URL title copy', 'webinar-ignition' );
		$labels['ty_webinar_subheadline']       = __( 'Webinar URL sub-title copy', 'webinar-ignition' );
		$labels['ty_webinar_url']               = __( 'Webinar URL choice', 'webinar-ignition' );
		$labels['ty_werbinar_custom_url']       = __( 'Custom webinar URL', 'webinar-ignition' );
		$labels['ty_ticket_webinar']            = __( 'Webinar ticket line', 'webinar-ignition' );
		$labels['ty_ticket_host']               = __( 'Webinar ticket host line', 'webinar-ignition' );
		$labels['ty_ticket_date_option']        = __( 'Webinar ticket date choice', 'webinar-ignition' );
		$labels['ty_ticket_date']               = __( 'Webinar ticket date line', 'webinar-ignition' );
		$labels['ty_ticket_time']               = __( 'Webinar ticket time line', 'webinar-ignition' );
		$labels['ty_add_to_calendar_option']    = __( 'Add-to-calendar choice', 'webinar-ignition' );
		$labels['ty_calendar_headline']         = __( 'Add-to-calendar headline', 'webinar-ignition' );
		$labels['ty_calendar_google']           = __( 'Google Calendar button label', 'webinar-ignition' );
		$labels['ty_calendar_ical']             = __( 'iCal/Outlook button label', 'webinar-ignition' );
		$labels['tycd_countdown']               = __( 'Countdown headline', 'webinar-ignition' );
		$labels['tycd_progress']                = __( 'View-webinar button copy', 'webinar-ignition' );
		$labels['tycd_years']                   = __( 'Countdown years label', 'webinar-ignition' );
		$labels['tycd_months']                  = __( 'Countdown months label', 'webinar-ignition' );
		$labels['tycd_weeks']                   = __( 'Countdown weeks label', 'webinar-ignition' );
		$labels['tycd_days']                    = __( 'Countdown days label', 'webinar-ignition' );
		$labels['webinar_info_block']           = __( 'Webinar info block choice', 'webinar-ignition' );
		$labels['webinar_info_block_title']     = __( 'Webinar info block title', 'webinar-ignition' );
		$labels['webinar_info_block_host']      = __( 'Webinar info block host label', 'webinar-ignition' );
		// #video-fields (2026-09-12): the video/room fields the video_settings map can write.
		$labels['lp_cta_bg_color']              = __( 'Registration CTA background', 'webinar-ignition' );
		$labels['ty_cta_bg_color']              = __( 'Thank-you CTA background', 'webinar-ignition' );
		$labels['auto_video_load']              = __( 'Video loading text', 'webinar-ignition' );
		$labels['webinar_live_overlay']         = __( 'Video click blocking', 'webinar-ignition' );
		$labels['webinar_show_videojs_controls'] = __( 'Video controls', 'webinar-ignition' );
		$labels['webinar_live_bgcolor']         = __( 'Video background colour', 'webinar-ignition' );
		$labels['wi_100ms_multilingual_enabled'] = __( '100ms language rooms', 'webinar-ignition' );
		$labels['wi_100ms_language_streams']    = __( '100ms language rooms', 'webinar-ignition' );
		$labels['wi_embed_multilingual_enabled'] = __( 'Embed language switcher', 'webinar-ignition' );
		$labels['wi_embed_language_streams']    = __( 'Embed language streams', 'webinar-ignition' );
		$labels['wi_youtube_multilingual_enabled'] = __( 'YouTube room switcher', 'webinar-ignition' );
		$labels['wi_youtube_streams']           = __( 'YouTube language rooms', 'webinar-ignition' );
		// #cta-fields (2026-09-12): the evergreen/Auto CTA fields the cta_settings map writes.
		$labels['auto_action_time_end']         = __( 'Offer hide time', 'webinar-ignition' );
		$labels['auto_action_copy']             = __( 'Offer CTA content', 'webinar-ignition' );
		$labels['auto_action_btn_copy']         = __( 'Offer button label', 'webinar-ignition' );
		$labels['auto_action_url']              = __( 'Offer button link', 'webinar-ignition' );
		$labels['replay_order_color']           = __( 'Offer button colour', 'webinar-ignition' );
		$labels['cta_position']                 = __( 'Offer CTA position', 'webinar-ignition' );
		$labels['cta_alignment']                = __( 'Offer CTA alignment', 'webinar-ignition' );
		$labels['cta_iframe']                   = __( 'Offer CTA in iFrame', 'webinar-ignition' );
		$labels['cta_iframe_sc']                = __( 'Offer CTA iFrame shortcode', 'webinar-ignition' );
		$labels['auto_action_max_width']        = __( 'Offer CTA max width', 'webinar-ignition' );
		$labels['auto_action_transparency']     = __( 'Offer CTA transparency', 'webinar-ignition' );
		$labels['additional_autoactions']       = __( 'Additional offers / CTAs', 'webinar-ignition' );
		$labels['qstn_notification_email_sbj']  = __( 'Question notification subject', 'webinar-ignition' );
		$labels['qstn_notification_email_body'] = __( 'Question notification email', 'webinar-ignition' );
		$labels['meta_desc_ty']                 = __( 'Thank-you page description', 'webinar-ignition' );
		$labels['meta_desc_webinar']            = __( 'Webinar page description', 'webinar-ignition' );
		$labels['meta_desc_replay']             = __( 'Replay page description', 'webinar-ignition' );
		$labels['templates_version']            = __( 'Email template version', 'webinar-ignition' );
		for ( $footer_slot = 1; $footer_slot <= 5; $footer_slot++ ) {
			$labels[ "local_notiff_{$footer_slot}_footer" ] = sprintf(
				/* translators: %d: reminder slot number */
				__( 'Reminder %d footer', 'webinar-ignition' ),
				$footer_slot
			);
		}

		// #tier3-fields (2026-09-12): the remaining tab6/tab8 fields, so a write through
		// wi_configure_webinar (live_console) or wi_update_advanced_settings is named in plain
		// words instead of folded into "N more settings".
		$labels['live_dash_url']                   = __( 'Streaming-dashboard link', 'webinar-ignition' );
		$labels['live_dash_btn_text']              = __( 'Streaming-dashboard button label', 'webinar-ignition' );
		$labels['live_console_logo']               = __( 'Live-console logo', 'webinar-ignition' );
		$labels['live_console_footer_area_content'] = __( 'Live-console footer content', 'webinar-ignition' );
		$labels['wp_head_footer']                  = __( 'WP head/footer integration', 'webinar-ignition' );
		$labels['asset_guard_allowed_plugins']     = __( 'Allowed plugin scripts in the room', 'webinar-ignition' );
		$labels['secure_access_webinar_blacklisted'] = __( 'Protected access blacklist', 'webinar-ignition' );
		$labels['secure_access_webinar_whitelisted'] = __( 'Protected access whitelist', 'webinar-ignition' );
		$labels['email_verification']              = __( 'Email verification', 'webinar-ignition' );
		$labels['limit_lead_visit']                = __( 'Single-device viewing', 'webinar-ignition' );
		$labels['limit_lead_timer']                = __( 'Single-device redirect timer', 'webinar-ignition' );
		$labels['enable_multiple_hosts']           = __( 'Additional hosts', 'webinar-ignition' );
		$labels['enable_support']                  = __( 'Support staff', 'webinar-ignition' );
		$labels['host_member_count']               = __( 'Additional-host list', 'webinar-ignition' );
		$labels['support_staff_count']             = __( 'Support-staff list', 'webinar-ignition' );

		// #Titel (Tobias 2026-09-14): the visible page heading (post_title) of a surface page —
		// wi_reg_page_edit reports this symbolic key so the confirmation names it in plain words.
		$labels['page_title']                      = __( 'Page heading', 'webinar-ignition' );

		return $labels;
	}

	/**
	 * Single-key lookup into campaign_field_labels() (#0i).
	 *
	 * @param string $key Raw campaign field key.
	 * @return string Translated label, or '' when the key is not mapped.
	 */
	public static function campaign_field_label( $key ) {
		$labels = self::campaign_field_labels();
		$key    = (string) $key;
		return isset( $labels[ $key ] ) ? $labels[ $key ] : '';
	}

	/**
	 * Raw changed-field keys (from campaign_field_diff()) => deduped plain-host labels (#0i).
	 * Regel 2 (hard): a key this table does not recognize is NEVER printed verbatim — it is
	 * folded into a trailing "N more settings" count instead.
	 *
	 * @param string[] $keys Raw field keys.
	 * @return string[] Deduped, human-readable labels.
	 */
	public static function humanize_changed_fields( $keys ) {
		$keys    = is_array( $keys ) ? $keys : array();
		$seen    = array();
		$out     = array();
		$unknown = 0;
		foreach ( $keys as $raw ) {
			$label = self::campaign_field_label( (string) $raw );
			if ( '' === $label ) {
				$unknown++;
				continue;
			}
			if ( isset( $seen[ $label ] ) ) {
				continue;
			}
			$seen[ $label ] = true;
			$out[]          = $label;
		}
		if ( $unknown > 0 ) {
			$out[] = sprintf(
				/* translators: %d: number of additional changed settings without a plain-language label yet. */
				_n( '%d more setting', '%d more settings', $unknown, 'webinar-ignition' ),
				$unknown
			);
		}
		return $out;
	}

	/**
	 * Read the campaign back from the database and report what is ACTUALLY there —
	 * never what a caller merely intended to set. Companion to campaign_field_diff():
	 * that guards edit intents against "reported a change that did not happen"; this
	 * guards create/agent replies against reporting the built request instead of the
	 * built result (e.g. "CTA added" when the campaign has no CTA at all).
	 *
	 * Always re-reads the option fresh — a caller-supplied object could still be the
	 * in-memory copy the apply_* methods mutated, which would just echo the intent back.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param array $requested   Optional map of field => truthy value/URL this run actually
	 *                           tried to apply, e.g. array( 'cta' => true, 'cta_timing' => true,
	 *                           'mail_cta' => 'https://…' ). Only requested keys can appear in
	 *                           'missing' — a webinar built without a CTA is never reported as
	 *                           missing one.
	 * @return array {
	 *     @type bool   cta         The offer WI placed still IS what the room shows: on an
	 *                              EVERGREEN campaign the Auto-Webinar offer box
	 *                              (auto_action_copy) still holds our recorded offer; on a LIVE
	 *                              one a live slot / button CTA stands — and the room can show
	 *                              it at all (live_stats !== 'disabled', #FUND4).
	 *     @type string cta_url     wi_commerce_url, or ''.
	 *     @type string cta_timing  auto_action_time as MM:SS, or '' if unset/malformed.
	 *     @type bool   mail_cta    At least one after-live reminder body carries the 1-click CTA.
	 *     @type int    reminders   Count of email_notiff_{1..5} === 'on'.
	 *     @type bool   reg_page    default_registration_page is a real, existing post.
	 *     @type bool   ty_page     custom_thankyou_page is a real, existing post.
	 *     @type array  missing     Requested keys whose readback value came back empty.
	 * }
	 */
	public static function campaign_readback( $campaign_id, $requested = array() ) {
		$requested   = is_array( $requested ) ? $requested : array();
		$campaign_id = absint( $campaign_id );
		$campaign    = ( $campaign_id > 0 ) ? get_option( 'webinarignition_campaign_' . $campaign_id ) : false;

		$result = array(
			'cta'        => false,
			'cta_url'    => '',
			'cta_timing' => '',
			'mail_cta'   => false,
			'reminders'  => 0,
			'reg_page'   => false,
			'ty_page'    => false,
			'missing'    => array(),
		);

		if ( is_object( $campaign ) ) {
			// Live-room CTA. A non-empty live_ctas['1']['response'] is NOT proof: every campaign
			// is created with wi_webinarignition_default_live_ctas_for_new_campaign() (inc/callback2.php),
			// whose slot '1' already carries a stock advanced_iframe shortcode — but switched OFF
			// (isAdvaceIframeActive === 'off'). Counting that as a CTA would report one on every
			// webinar ever built, i.e. exactly the "said it, never did it" lie this method exists
			// to prevent. Real CTA = the iframe slot actually switched on (apply_commerce_frame()
			// sets both isAdvaceIframeActive and additional_cta_html), or a filled-in button URL.
			// #0p Teil 4: isAdvaceIframeActive was historically written as ''/'on' (PHP) and '0'/'1'
			// (console) while this check only ever matched the literal string 'on' — read it through
			// the shared, backward-compatible helper instead of a bare '=== on' comparison.
			$additional_cta    = isset( $campaign->additional_cta_html ) ? (string) $campaign->additional_cta_html : '';
			$live_cta_1        = array();
			if ( isset( $campaign->live_ctas ) ) {
				$live_ctas = (array) $campaign->live_ctas;
				if ( isset( $live_ctas['1'] ) ) {
					$live_cta_1 = (array) $live_ctas['1'];
				}
			}
			$live_cta_response = isset( $live_cta_1['response'] ) ? (string) $live_cta_1['response'] : '';
			$live_cta_active   = isset( $live_cta_1['isAdvaceIframeActive'] ) && function_exists( 'wi_webinarignition_cta_iframe_is_active' )
				? wi_webinarignition_cta_iframe_is_active( $live_cta_1['isAdvaceIframeActive'] )
				: ( isset( $live_cta_1['isAdvaceIframeActive'] ) && 'on' === $live_cta_1['isAdvaceIframeActive'] );
			$live_cta_button   = isset( $live_cta_1['button_url'] ) ? trim( (string) $live_cta_1['button_url'] ) : '';
			// #FUND4 (2026-09-28): read the engine FIRST. Which field is the truth depends on it,
			// and reading the wrong one sold a stale record as "it stands":
			//   EVERGREEN — the room renders the Auto-Webinar offer box (auto_action_copy; see
			//     webinarignition_get_webinar_cta_by_position()). live_ctas AND a filled-in
			//     live_ctas['1']['button_url'] are NOT what a participant sees there. Our own
			//     record (additional_cta_html, the "last offer we placed") therefore counts only
			//     while it is still exactly what the box holds: a host who wrote his own text over
			//     it — or a run that was blocked and cleared the record — must NOT read as
			//     "the offer stands" (that was the "placed=false AND cta=true" envelope).
			//   LIVE — the room renders the live slots; the CTA core that brings them into view
			//     only runs while live_stats !== 'disabled' (assets/webinarignition-cta-live-frontend-a312.js,
			//     shouldInitialize()). With stats switched off nothing is shown at all, so no
			//     field can prove a CTA.
			$engine = self::commerce_engine( $campaign );
			if ( 'evergreen' === $engine ) {
				$evergreen_visible = isset( $campaign->auto_action_copy ) ? (string) $campaign->auto_action_copy : '';
				// #FUND4 (2026-09-28): an automated webinar has TWO places this file writes into,
				// and the read-back only ever looked at one of them:
				//   a) the Auto-Webinar offer box (auto_action_copy) — when the box was still our
				//      stock example, our own earlier offer, or the host confirmed the replacement;
				//   b) the Auto-Webinar CTA LIST (additional_autoactions) — one entry APPENDED next
				//      to the host's own offer text (#CTA-neu, the normal case when he wrote one).
				// Against (b) the old test compared additional_cta_html with the BOX, so it answered
				// cta=false / missing ['cta'] while the call itself had said placed=true (measured on
				// three evergreen campaigns). The same content markers decide both places now, and
				// the list counts only while the renderer really draws it.
				$our_markers = self::commerce_own_markers( $campaign );
				$result['cta'] = self::commerce_cta_html_is_our_offer( $evergreen_visible, $our_markers )
					|| ( self::commerce_evergreen_can_add_cta( $campaign )
						&& ! empty( self::commerce_evergreen_our_cta( $campaign, $our_markers )['position'] ) );
			} elseif ( self::campaign_live_stats_switched_off( $campaign ) ) {
				$result['cta'] = false;
			} else {
				$result['cta'] = ( '' !== $additional_cta )
					|| ( $live_cta_active && '' !== $live_cta_response )
					|| ( '' !== $live_cta_button );
			}
			$result['cta_url'] = isset( $campaign->wi_commerce_url ) ? (string) $campaign->wi_commerce_url : '';

			$timing               = isset( $campaign->auto_action_time ) ? trim( (string) $campaign->auto_action_time ) : '';
			$result['cta_timing'] = preg_match( '/^\d{1,3}:\d{2}$/', $timing ) ? $timing : '';

			// mail_cta_anchor_html() carries no stable CSS class/marker, only a translatable link
			// label — so a URL match (the same idempotency test apply_mail_cta() itself uses) is
			// the most reliable per-request signal. F2 (Prüfer 2026-09-12): the anchor stores the
			// href as esc_url() (`&` → `&#038;`), so compare esc_url-aware via mail_cta_body_has_url()
			// instead of a raw strpos() — otherwise a query-`&` URL (UTM) is never found and the
			// link is reported "Not applied yet" although it was written. Without a specific URL,
			// fall back to the untranslated 1-click query string the anchor always carries.
			$mail_cta_url = ( isset( $requested['mail_cta'] ) && is_string( $requested['mail_cta'] ) ) ? trim( $requested['mail_cta'] ) : '';
			for ( $num = 1; $num <= 5; $num++ ) {
				$body = isset( $campaign->{"email_notiff_body_{$num}"} ) ? (string) $campaign->{"email_notiff_body_{$num}"} : '';
				if ( '' === $body ) {
					continue;
				}
				if ( '' !== $mail_cta_url ) {
					if ( self::mail_cta_body_has_url( $body, $mail_cta_url ) ) {
						$result['mail_cta'] = true;
						break;
					}
				} elseif ( false !== strpos( $body, 'register-now&amp;login=true&amp;e={EMAIL}&amp;n={FULLNAME}' ) ) {
					$result['mail_cta'] = true;
					break;
				}
			}

			// #E-013 (2026-07-29): this used to demand exactly 'on', but tab8.php leaves a slot
			// the host never touched EMPTY, and on a LIVE campaign the cron sends an empty slot
			// (measured: empty slots carry status 'failed', 'off' slots sit on 'queued'). So on
			// the 18 live staging campaigns with empty flags this returned 0 and the open-task
			// list below still asked the host to "Write reminder emails" while three were already
			// going out. On EVERGREEN empty really is off, so the rule differs by type — one
			// reader mirrors both senders, see wi_mail_notif_slot_is_enabled().
			if ( function_exists( 'wi_mail_notif_enabled_slot_count' ) ) {
				$result['reminders'] = wi_mail_notif_enabled_slot_count( $campaign );
			} else {
				$reminders = 0;
				for ( $num = 1; $num <= 5; $num++ ) {
					if ( isset( $campaign->{"email_notiff_{$num}"} ) && 'on' === $campaign->{"email_notiff_{$num}"} ) {
						$reminders++;
					}
				}
				$result['reminders'] = $reminders;
			}

			$reg_id             = isset( $campaign->default_registration_page ) ? (int) $campaign->default_registration_page : 0;
			$result['reg_page'] = ( $reg_id > 0 && false !== get_post_status( $reg_id ) );
			$ty_id              = isset( $campaign->custom_thankyou_page ) ? (int) $campaign->custom_thankyou_page : 0;
			$result['ty_page']  = ( $ty_id > 0 && false !== get_post_status( $ty_id ) );
		}

		foreach ( $requested as $key => $value ) {
			if ( empty( $value ) || ! array_key_exists( $key, $result ) ) {
				continue;
			}
			if ( empty( $result[ $key ] ) ) {
				// Tobias 2026-09-12: the 1-click reminder link applies ONLY to leads that are not
				// registered. When no slot is left for an unidentified lead (every after-live body
				// already identifies its lead via {LINK}/{WEBINARURL}, or there is no after-live
				// slot at all), the link is not applicable — never report it as requested-but-
				// missing ("Not applied yet: Reminder mail link" in the chat).
				if ( 'mail_cta' === $key && ! self::mail_cta_has_eligible_slot( $campaign ) ) {
					continue;
				}
				$result['missing'][] = $key;
			}
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * Helpers.
	 * ------------------------------------------------------------------ */

	private static function webinar_title( $data, $fallback ) {
		if ( is_object( $data ) ) {
			if ( ! empty( $data->webinarURLName2 ) ) {
				return (string) $data->webinarURLName2;
			}
			if ( ! empty( $data->appname ) ) {
				return (string) $data->appname;
			}
		}
		return (string) $fallback;
	}

	/**
	 * The schedule values a host asks about — date, time, timezone, duration_minutes — plus the
	 * two flags that say how to READ them (type, schedule_kind), from an already-loaded campaign.
	 *
	 * ONE reader for both surfaces (Tobias 2026-09-12, AGENTS §47): tool_list_webinars() and the
	 * Mini payload's target_campaign (wi_agent_target_campaign_state() in inc/wi-agent-chat.php)
	 * both call this, so the Studio list and the Mini can never drift apart on the same campaign.
	 *
	 * Honest values, never normalised into something prettier:
	 * - Evergreen campaigns store the literal 'AUTO' in webinar_date — that IS the answer ("starts
	 *   automatically"), never re-interpreted as a calendar day.
	 * - Empty stays empty and duration stays 0 when nothing is set — the caller says "not set"
	 *   instead of inventing a plausible value.
	 * - The stored time is NEVER silently dropped, but an evergreen must not be read as ONE start:
	 *   type ('live'|'evergreen') and schedule_kind ('fixed'|'recurring') are the unambiguous
	 *   signal both consumers switch on (Prüfer F1/F2, 2026-09-12). An evergreen's time is at most
	 *   one recurring air-time — instant_access tells whether the participant starts right away.
	 *
	 * @param object|null $data Campaign object from webinarignition_get_webinar_data().
	 * @return array{type:string,schedule_kind:string,instant_access:string,date:string,time:string,timezone:string,duration_minutes:int}
	 */
	public static function campaign_schedule_state( $data ) {
		$date   = ( is_object( $data ) && isset( $data->webinar_date ) ) ? trim( (string) $data->webinar_date ) : '';
		$raw_tz = ( is_object( $data ) && isset( $data->webinar_timezone ) ) ? trim( (string) $data->webinar_timezone ) : '';
		$tz     = ( '' !== $raw_tz && class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'normalize_tz' ) )
			? (string) WiEventSchedule::normalize_tz( $raw_tz )
			: $raw_tz;

		// Same priority the mail sender already uses (wi_mail_notif_campaign_duration_minutes):
		// an Evergreen recording's length (auto_video_length) wins over the Live field
		// (webinar_start_duration) when both happen to be set.
		$duration = 0;
		if ( is_object( $data ) ) {
			if ( ! empty( $data->auto_video_length ) && (int) $data->auto_video_length > 0 ) {
				$duration = (int) $data->auto_video_length;
			} elseif ( ! empty( $data->webinar_start_duration ) && (int) $data->webinar_start_duration > 0 ) {
				$duration = (int) $data->webinar_start_duration;
			}
		}

		// Prüfer F1/F2 (2026-09-12): ONE normalised type for the Studio list AND the Mini, and an
		// explicit schedule_kind so neither surface can read an evergreen's stored time as a single
		// start. 'AUTO' in date is the authoritative evergreen marker (webinarignition_is_auto);
		// the camtype-based test is the same one campaign_readback() reports as is_evergreen. The
		// raw time/date stay in the payload — nothing is thrown away (§45), only made readable.
		$is_evergreen = ( 'AUTO' === strtoupper( $date ) ) || self::webinar_is_evergreen( $data );

		return array(
			'type'             => $is_evergreen ? 'evergreen' : 'live',
			'schedule_kind'    => $is_evergreen ? 'recurring' : 'fixed',
			'instant_access'   => ( is_object( $data ) && isset( $data->auto_today ) && 'yes' === (string) $data->auto_today ) ? 'yes' : 'no',
			'date'             => $date,
			'time'             => ( is_object( $data ) && isset( $data->webinar_start_time ) ) ? (string) $data->webinar_start_time : '',
			'timezone'         => $tz,
			'duration_minutes' => $duration,
			// #schedule-fields (2026-09-12): the EVERGREEN schedule detail, in the exact
			// vocabulary schedule_settings writes, so the agent can re-read its own schedule
			// write (times/days/blacklist/tz-mode/fixed/delayed). null on a live campaign.
			'schedule_settings' => $is_evergreen ? self::schedule_settings_readback( $data ) : null,
		);
	}

	private static function extract_quoted_title( $intent ) {
		if ( preg_match( '/["\x{201c}\x{201d}\']([^"\x{201c}\x{201d}\']{2,120})["\x{201c}\x{201d}\']/u', $intent, $m ) ) {
			return self::sanitize_title_candidate( $m[1] );
		}
		// "called Launch Night with …" / "titled Foo. More text"
		if ( preg_match( '/\b(?:titled|called|named)\s+(.+?)(?:\s+to\s+(?:create|make|build|erstelle)\b|\s*\.\s|\s+with\b|\s+and\b|\s+\d+\s*(?:mails?|reminders?|emails?)|\s+reminders?\b|\s+live\s+webinar\b|$)/iu', $intent, $m ) ) {
			$title = trim( $m[1], " \t\"'.,;" );
			if ( strlen( $title ) >= 2 ) {
				return self::sanitize_title_candidate( $title );
			}
		}
		return '';
	}

	/**
	 * Indexed mail edits for improve (#A1220): confirmation + reminder slots 1–5 (subject, offset, body #A1223).
	 *
	 * @param string $intent Raw intent.
	 * @param string $lower  Lowercased intent.
	 * @return array<int,array<string,mixed>>
	 */
	private static function extract_mail_edits( $intent, $lower ) {
		$edits = array();
		$slot  = self::extract_mail_slot( $lower );
		$subj  = '';
		// Capture full subject after delimiter. Avoid trim(..., "\x{…}") in double quotes (strips digits).
		if ( preg_match( '/\b(?:betreff|subject)\s*(?:auf|to|zu|:|=)\s*[\"\']?(.+?)\s*$/iu', $intent, $m ) ) {
			$subj = self::sanitize_mail_subject_value( $m[1] );
		} elseif ( preg_match( '/\b(?:betreff|subject)\b.{0,48}?\b(?:e-?mail|mail|erinnerung)\b(?:\s*(?:nummer|nr\.?|#)?\s*\d)?\s*(?:auf|to|zu|:|=)\s*(.+)$/iu', $intent, $m ) ) {
			$subj = self::sanitize_mail_subject_value( $m[1] );
		}
		if ( '' !== $subj && ( $slot || preg_match( '/\b(?:bestätig|confirm|anmelde|signup)\b/u', $lower ) ) ) {
			if ( ! $slot && preg_match( '/\b(?:bestätig|confirm|anmelde|signup)\b/u', $lower ) ) {
				$slot = 'signup';
			}
			if ( $slot ) {
				$edits[] = array(
					'slot'  => $slot,
					'field' => 'subject',
					'value' => $subj,
				);
			}
		}

		// Body (#A1223): only when no subject matched (subject values may contain "Text").
		$body = '';
		if ( '' === $subj ) {
			if ( preg_match( '/\b(?:body|inhalt|text)\s*(?:auf|to|zu|:|=)\s*[:=]?\s*[\"\']?(.+?)\s*$/isu', $intent, $m ) ) {
				$body = self::sanitize_mail_body_value( $m[1] );
			} elseif ( preg_match( '/\b(?:body|inhalt|text)\b.{0,48}?\b(?:e-?mail|mail|erinnerung|reminder|bestätigung\S*|confirmation)\b(?:\s*(?:nummer|nr\.?|#)?\s*\d)?\s*(?:auf|to|zu|:|=)\s*[:=]?\s*(.+)$/isu', $intent, $m ) ) {
				$body = self::sanitize_mail_body_value( $m[1] );
			} elseif ( preg_match( '/\b(?:erinnerung|reminder)\b.{0,40}?\b(?:geht über|handelt von|about|focus(?:es)? on|covers)\b\s*(.+)$/isu', $intent, $m ) ) {
				$body = self::sanitize_mail_body_value( $m[1] );
			} elseif ( preg_match( '/\b(?:die|the)\s+(?:erste|zweite|dritte|vierte|fünfte|fuenfte|first|second|third|fourth|fifth|\d+\.?)\s+(?:e-?mail|mail|erinnerung|reminder)\b.{0,24}?\b(?:geht über|handelt von|about|focus(?:es)? on|covers)\b\s*(.+)$/isu', $intent, $m ) ) {
				$body = self::sanitize_mail_body_value( $m[1] );
			} elseif ( preg_match( '/\bmit\s+(?:infos?\s+)?(?:zum|zu|über|ueber|about)\s+(.+)$/isu', $intent, $m ) ) {
				$body = self::sanitize_mail_body_value( $m[1] );
			}
		}
		if ( '' !== $body && ( $slot || preg_match( '/\b(?:bestätig|confirm|anmelde|signup|erinnerung|reminder|mails?|emails?|e-?mail)\b/u', $lower ) ) ) {
			if ( ! $slot && preg_match( '/\b(?:bestätig|confirm|anmelde|signup)\b/u', $lower ) ) {
				$slot = 'signup';
			}
			if ( $slot ) {
				$edits[] = array(
					'slot'  => $slot,
					'field' => 'body',
					'value' => $body,
				);
			} elseif ( preg_match( '/\b(?:mails?|emails?|reminders?|erinnerungen?)\b/u', $lower ) ) {
				$mail_count = self::extract_reminder_count( $lower );
				if ( $mail_count < 1 ) {
					$multi = self::extract_multi_reminder_offsets_from_intent( $lower );
					$mail_count = is_array( $multi ) ? count( $multi ) : 2;
				}
				for ( $wi_mail_i = 1; $wi_mail_i <= min( 5, $mail_count ); $wi_mail_i++ ) {
					$edits[] = array(
						'slot'  => $wi_mail_i,
						'field' => 'body',
						'value' => $body,
					);
				}
			}
		}

		$wants_week_before = (bool) preg_match( '/\b(?:(?:eine|1)\s+)?(?:woche|week|7\s*tage?s?)\s+(?:vorher|before)\b/u', $lower )
			|| (bool) preg_match( '/\b(?:vorher|before).{0,24}(?:(?:eine|1)\s+)?(?:woche|week)\b/u', $lower );
		if ( $wants_week_before ) {
			$off_slot = $slot && 'signup' !== $slot ? (int) $slot : 1;
			if ( $off_slot < 1 || $off_slot > 5 ) {
				$off_slot = 1;
			}
			$edits[] = array(
				'slot'   => $off_slot,
				'field'  => 'offset',
				'offset' => array(
					'value' => 7,
					'unit'  => 'day',
					'dir'   => 'before',
				),
			);
		}

		$thank_edits = self::extract_thank_you_mail_edits( $intent );
		if ( ! empty( $thank_edits ) ) {
			$edits = array_merge( $edits, $thank_edits );
		}

		return $edits;
	}

	/**
	 * Normalize AI-generated merge tags to WI's canonical single-brace UPPERCASE tags (#A-live A).
	 *
	 * The chat/copy models sometimes emit {{firstname}} (double braces) or lowercase/variant
	 * names ({webinar_title}, {join_link}, {time}) that WebinarIgnition never replaces — the
	 * placeholder then leaks verbatim into the sent email. This rewrites any recognized variant
	 * to the exact WI tag ({FIRSTNAME}, {TITLE}, {DATE}, {LINK}, {HOST}, ...) and collapses double
	 * braces. Unknown tokens are left untouched (never invent a tag).
	 *
	 * @param string $text Raw copy possibly containing model-emitted merge tags.
	 * @return string
	 */
	public static function normalize_merge_tags( $text ) {
		$text = (string) $text;
		if ( '' === $text || false === strpos( $text, '{' ) ) {
			return $text;
		}
		$map = array(
			'firstname'     => 'FIRSTNAME',
			'first_name'    => 'FIRSTNAME',
			'fname'         => 'FIRSTNAME',
			'vorname'       => 'FIRSTNAME',
			'lastname'      => 'LASTNAME',
			'last_name'     => 'LASTNAME',
			'lname'         => 'LASTNAME',
			'nachname'      => 'LASTNAME',
			'fullname'      => 'FULLNAME',
			'full_name'     => 'FULLNAME',
			'name'          => 'NAME',
			'title'         => 'TITLE',
			'titel'         => 'TITLE',
			'webinar_title' => 'TITLE',
			'webinartitle'  => 'TITLE',
			'date'          => 'DATE',
			'datum'         => 'DATE',
			'webinar_date'  => 'DATE',
			'webinardate'   => 'DATE',
			// P12/Pruefer (2026-09-15): Zeit-Synonyme mappen auf {TIME} (rendert nur die Uhrzeit),
			// nicht mehr auf {DATE} (rendert Datum+Uhrzeit) — ein AI-"um {time}" wirkt jetzt.
			// `datetime` bleibt {DATE}: es meint Datum UND Uhrzeit, {DATE} rendert beides.
			'time'          => 'TIME',
			'zeit'          => 'TIME',
			'uhrzeit'       => 'TIME',
			'webinar_time'  => 'TIME',
			'datetime'      => 'DATE',
			'link'          => 'LINK',
			'join_link'     => 'LINK',
			'joinlink'      => 'LINK',
			'webinar_link'  => 'LINK',
			'webinarlink'   => 'LINK',
			'join_url'      => 'LINK',
			'webinar_url'   => 'WEBINARURL',
			'webinarurl'    => 'WEBINARURL',
			'host'          => 'HOST',
			'moderator'     => 'HOST',
			'email'         => 'EMAIL',
			'e-mail'        => 'EMAIL',
			'mail'          => 'EMAIL',
			'year'          => 'YEAR',
			'jahr'          => 'YEAR',
		);
		$text = preg_replace_callback(
			'/\{{1,2}\s*([a-zA-Z][a-zA-Z0-9_\- ]*?)\s*\}{1,2}/u',
			function ( $m ) use ( $map ) {
				$key = strtolower( str_replace( array( ' ', '-' ), array( '_', '_' ), trim( $m[1] ) ) );
				$key = preg_replace( '/_+/', '_', $key );
				if ( isset( $map[ $key ] ) ) {
					return '{' . $map[ $key ] . '}';
				}
				// Already a valid uppercase WI tag emitted with double braces -> collapse to single.
				$upper = strtoupper( trim( $m[1] ) );
				$valid = array( 'FIRSTNAME', 'LASTNAME', 'FULLNAME', 'NAME', 'TITLE', 'DATE', 'DATE_ONLY', 'TIME', 'TZ', 'CALENDAR', 'LINK', 'WEBINARURL', 'HOST', 'EMAIL', 'YEAR', 'SALUTATION', 'PHONENUM', 'WEBINARDESC', 'SUBLINK', 'AFFILIATE', 'REASON', 'VERIFICATION_CODE', 'LEAD_NAME' );
				if ( in_array( $upper, $valid, true ) ) {
					return '{' . $upper . '}';
				}
				return $m[0];
			},
			$text
		);
		if ( null === $text ) {
			return ''; // invalid UTF-8: preg_* with /u returns null — never pass it on.
		}

		// #A-9403 (Tobias 2026-09-29): the model copied the join button as
		// "<a href=\"{LINK}\">{LINK}</a>". {LINK} is NOT a URL — it renders as a whole button
		// (table + anchor), so at send time the href was torn apart and the participant saw a
		// doubled button plus a leaked '">' as visible text (measured: campaign 9403, the
		// "Ruhiger Start für Solo-Berater" reminder mail). {WEBINARURL} is the URL tag, so the
		// href is repaired to it and the label stays. Narrow on purpose: only an anchor whose
		// href AND whose entire body are the placeholder.
		$text = preg_replace(
			'#(<a\b[^>]*\bhref\s*=\s*)(["\'])\{LINK\}(\2)([^>]*>\s*)\{LINK(:[^}]*)?\}</a>#i',
			'$1$2{WEBINARURL}$3$4{LINK$5}</a>',
			$text
		);

		return $text;
	}

	/**
	 * Sanitize a captured mail subject (no digit-stripping trim charlist).
	 *
	 * @param string $raw Raw capture.
	 * @return string
	 */
	private static function sanitize_mail_subject_value( $raw ) {
		$subj = sanitize_text_field( trim( (string) $raw ) );
		if ( preg_match( '/^[\"\'\x{201c}\x{201d}](.+)[\"\'\x{201c}\x{201d}]$/u', $subj, $qm ) ) {
			$subj = sanitize_text_field( trim( $qm[1] ) );
		}
		return self::normalize_merge_tags( $subj );
	}

	/**
	 * Sanitize a captured mail body (#A1223): unwrap quotes, keep safe HTML.
	 *
	 * @param string $raw Raw capture.
	 * @return string
	 */
	private static function sanitize_mail_body_value( $raw ) {
		$body = trim( (string) $raw );
		if ( preg_match( '/^[\"\'\x{201c}\x{201d}\x{201e}](.+)[\"\'\x{201c}\x{201d}]$/su', $body, $qm ) ) {
			$body = trim( $qm[1] );
		}
		return wp_kses_post( self::normalize_merge_tags( $body ) );
	}

	/**
	 * @param string $lower Lowercased intent.
	 * @return int|string 1–5, 'signup', or 0.
	 */
	private static function extract_mail_slot( $lower ) {
		if ( preg_match( '/\b(?:bestätig(?:ungs)?(?:mail|e-?mail)?|confirmation|anmeldebestätigung|signup|opt-?in)\b/u', $lower ) ) {
			return 'signup';
		}
		if ( preg_match( '/\b(?:e-?mail|mail|reminder|erinnerung)\s*(?:nummer|number|nr\.?|#)?\s*(\d)\b/u', $lower, $m ) ) {
			$n = (int) $m[1];
			return ( $n >= 1 && $n <= 5 ) ? $n : 0;
		}
		$map = array(
			1 => '/\b(?:erste[nr]?|1\.|first)\b/u',
			2 => '/\b(?:zweite[nr]?|2\.|second)\b/u',
			3 => '/\b(?:dritte[nr]?|3\.|third)\b/u',
			4 => '/\b(?:vierte[nr]?|4\.|fourth)\b/u',
			5 => '/\b(?:fünfte[nr]?|fuenfte[nr]?|5\.|fifth)\b/u',
		);
		foreach ( $map as $num => $re ) {
			if ( preg_match( $re, $lower ) && preg_match( '/\b(?:e-?mail|mail|reminder|erinnerung|betreff|subject|body|inhalt|text)\b/u', $lower ) ) {
				return $num;
			}
		}
		return 0;
	}

	/**
	 * Apply indexed mail_edits onto campaign object (#A1220).
	 *
	 * @param object $data  Campaign.
	 * @param array  $edits Sanitized-ish edits from plan.
	 * @return string[] Changed labels.
	 */
	private static function apply_mail_edits( $data, $edits ) {
		$changed = array();
		if ( ! is_object( $data ) || ! is_array( $edits ) ) {
			return $changed;
		}
		foreach ( $edits as $edit ) {
			if ( ! is_array( $edit ) ) {
				continue;
			}
			$slot  = isset( $edit['slot'] ) ? $edit['slot'] : 0;
			$field = isset( $edit['field'] ) ? sanitize_key( (string) $edit['field'] ) : '';
			if ( 'subject' === $field ) {
				$val = isset( $edit['value'] ) ? sanitize_text_field( (string) $edit['value'] ) : '';
				if ( '' === $val ) {
					continue;
				}
				if ( 'signup' === $slot ) {
					$data->email_signup_sbj = $val;
					$changed[]              = 'email_signup_subject';
				} else {
					$n = absint( $slot );
					if ( $n >= 1 && $n <= 5 ) {
						$data->{"email_notiff_sbj_{$n}"} = $val;
						$changed[]                         = 'email_' . $n . '_subject';
					}
				}
			} elseif ( 'body' === $field ) {
				$val = isset( $edit['value'] ) ? wp_kses_post( (string) $edit['value'] ) : '';
				if ( '' === trim( $val ) ) {
					continue;
				}
				if ( 'signup' === $slot ) {
					$data->email_signup_body = $val;
					$changed[]               = 'email_signup_body';
				} else {
					$n = absint( $slot );
					if ( $n >= 1 && $n <= 5 ) {
						$data->{"email_notiff_body_{$n}"} = $val;
						$changed[]                          = 'email_' . $n . '_body';
					}
				}
			} elseif ( 'heading' === $field ) {
				$val = isset( $edit['value'] ) ? sanitize_text_field( (string) $edit['value'] ) : '';
				if ( '' === $val ) {
					continue;
				}
				if ( 'signup' === $slot ) {
					$data->email_signup_heading = $val;
					$changed[]                  = 'email_signup_heading';
				} else {
					$n = absint( $slot );
					if ( $n >= 1 && $n <= 5 ) {
						$data->{"email_notiff_{$n}_heading"} = $val;
						$changed[]                            = 'email_' . $n . '_heading';
					}
				}
			} elseif ( 'preview' === $field ) {
				// #mail-preview (2026-09-12): the inbox preview line is editable — an empty
				// value CLEARS it (unlike subject/body, a preview may legitimately be blank).
				$val = isset( $edit['value'] ) ? sanitize_text_field( (string) $edit['value'] ) : '';
				if ( 'signup' === $slot ) {
					$data->email_signup_preview = $val;
					$changed[]                  = 'email_signup_preview';
				} else {
					$n = absint( $slot );
					if ( $n >= 1 && $n <= 5 ) {
						$data->{"email_notiff_{$n}_preview"} = $val;
						$changed[]                            = 'email_' . $n . '_preview';
					}
				}
			} elseif ( 'enabled' === $field ) {
				// #mail-enable (2026-09-12): switch ONE email on/off without touching the
				// reminder COUNT (the "reminders" arg enables slots 1..N in bulk). The signup
				// mail writes email_signup, a slot writes email_notiff_N plus the explicit
				// email_notiff_enabled_N the senders read. A missing/empty value is NOT read as
				// "off" (that would switch a mail off because the model forgot the value) — it
				// carries no instruction and is skipped.
				$raw_switch = array_key_exists( 'value', $edit ) ? $edit['value'] : ( array_key_exists( 'on', $edit ) ? $edit['on'] : null );
				if ( null === $raw_switch || ! is_scalar( $raw_switch ) || '' === trim( (string) $raw_switch ) ) {
					continue;
				}
				// A toggle must never be read as "off" just because the word was unusual: accept
				// the common on/off words explicitly and IGNORE anything else (no silent flip).
				// Same strict reader as wi_update_settings() (#F1).
				$on = self::wi_switch_word( $raw_switch );
				if ( null === $on ) {
					// Not a recognised switch word: change nothing rather than guessing "off".
					continue;
				}
				if ( 'signup' === $slot ) {
					$data->email_signup = $on;
					$changed[]          = 'email_signup';
				} else {
					$n = absint( $slot );
					if ( $n >= 1 && $n <= 5 ) {
						$data->{"email_notiff_{$n}"}         = $on;
						$data->{"email_notiff_enabled_{$n}"} = $on;
						$changed[]                            = 'email_' . $n . '_enabled';
					}
				}
			} elseif ( 'offset' === $field ) {
				$n = absint( $slot );
				if ( $n < 1 || $n > 5 ) {
					continue;
				}
				$off = isset( $edit['offset'] ) && is_array( $edit['offset'] ) ? $edit['offset'] : array();
				$val = isset( $off['value'] ) ? max( 1, min( 365, (int) $off['value'] ) ) : 7;
				$unit = isset( $off['unit'] ) ? sanitize_key( (string) $off['unit'] ) : 'day';
				if ( ! in_array( $unit, array( 'min', 'hour', 'day' ), true ) ) {
					$unit = 'day';
				}
				$dir = isset( $off['dir'] ) ? sanitize_key( (string) $off['dir'] ) : 'before';
				if ( ! in_array( $dir, array( 'before', 'after' ), true ) ) {
					$dir = 'before';
				}
				$data->{"email_notiff_{$n}"}               = 'on';
				$data->{"email_notiff_enabled_{$n}"}       = 'on';
				$data->{"email_notiff_schedule_mode_{$n}"} = 'offset';
				$data->{"email_notiff_offset_value_{$n}"}  = $val;
				$data->{"email_notiff_offset_unit_{$n}"}   = $unit;
				$data->{"email_notiff_offset_dir_{$n}"}    = $dir;
				if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
					$data = wi_mail_notif_sync_offset_mode_dates( $data );
				}
				$changed[] = 'email_' . $n . '_timing';
			} elseif ( 'schedule_mode' === $field ) {
				$n = absint( $slot );
				if ( $n < 1 || $n > 5 ) {
					continue;
				}
				$val = isset( $edit['value'] ) ? sanitize_key( (string) $edit['value'] ) : '';
				if ( ! in_array( $val, array( 'offset', 'manual' ), true ) ) {
					continue;
				}
				$data->{"email_notiff_schedule_mode_{$n}"} = $val;
				$changed[]                                 = 'email_' . $n . '_timing';
			} elseif ( 'fixed' === $field ) {
				$n = absint( $slot );
				if ( $n < 1 || $n > 5 ) {
					continue;
				}
				$fx   = isset( $edit['fixed'] ) && is_array( $edit['fixed'] ) ? $edit['fixed'] : array();
				$date = isset( $fx['date'] ) ? (string) $fx['date'] : '';
				$time = isset( $fx['time'] ) ? (string) $fx['time'] : '';
				// Sanitize: date only [0-9-], time only [0-9:].
				$date = preg_replace( '/[^0-9-]/', '', $date );
				$time = preg_replace( '/[^0-9:]/', '', $time );
				if ( '' === $date || '' === $time ) {
					continue;
				}
				// Convert ISO "Y-m-d" to the DB's "m-d-Y" (month-day-year) storage format.
				// NOTE: date is stored as m-d-Y in the DB (MONTH-DAY-YEAR), NOT ISO — this
				// conversion is required or the stored date would be misread.
				$p = explode( '-', $date );
				if ( 3 !== count( $p ) ) {
					continue;
				}
				$mdy = sprintf( '%02d-%02d-%04d', (int) $p[1], (int) $p[2], (int) $p[0] );
				// A fixed date and time implies manual scheduling.
				$data->{"email_notiff_{$n}"}               = 'on';
				$data->{"email_notiff_enabled_{$n}"}       = 'on';
				$data->{"email_notiff_date_{$n}"}          = $mdy;
				$data->{"email_notiff_time_{$n}"}          = $time;
				$data->{"email_notiff_schedule_mode_{$n}"} = 'manual';
				// Eine Zeit, die zum Slot nicht passt, wird nicht angenommen (Tobias 2026-11-14).
				// Derselbe Trichter wie im Admin-Formular, damit es nur eine Regel gibt.
				if ( function_exists( 'wi_mail_notif_reject_impossible_manual_slots' ) ) {
					list( $data, $wi_rejected_slots ) = wi_mail_notif_reject_impossible_manual_slots( $data );
					if ( ! empty( $wi_rejected_slots ) && function_exists( 'wi_mail_notif_notice_impossible_slots' ) ) {
						wi_mail_notif_notice_impossible_slots( $data, $wi_rejected_slots );
					}
				}
				$changed[]                                 = 'email_' . $n . '_timing';
			}
		}
		return $changed;
	}

	/**
	 * Improve-path title: quoted/set, or append to the end of the current campaign title (#A1216).
	 * Examples: 'titel am ende drei ### einfügen', 'append ### to the title', 'title: New Name'.
	 *
	 * @param string $intent Raw intent.
	 * @param int    $id     Campaign id (for append base title).
	 * @return string New title or empty.
	 */
	private static function extract_improve_title( $intent, $id ) {
		$quoted = self::extract_quoted_title( $intent );
		if ( '' !== $quoted ) {
			return $quoted;
		}
		if ( preg_match( '/\b(?:title|titel)\s*:\s*(.+?)(?:\s*[.\n]|$)/iu', $intent, $m ) ) {
			$t = self::sanitize_title_candidate( trim( $m[1] ) );
			if ( strlen( $t ) >= 1 ) {
				return $t;
			}
		}
		$suffix = '';
		if ( preg_match( '/\b(?:dem\s+)?(?:titel|title)\s+(?:am\s+ende|ans\s+ende|at\s+the\s+end)\s+(.+?)(?:\s+(?:einfügen|einfuegen|anfügen|anfuegen|hinzufügen|hinzufuegen)\b|$)/iu', $intent, $m ) ) {
			$suffix = trim( $m[1] );
		} elseif ( preg_match( '/\b(?:append|add)\s+(.+?)\s+(?:to\s+(?:the\s+)?(?:end\s+of\s+)?(?:the\s+)?(?:title|titel))\b/iu', $intent, $m ) ) {
			$suffix = trim( $m[1] );
		} elseif ( preg_match( '/\b(?:füge|fuege|add|append)\s+am\s+ende\s+(.+?)(?:\s+ein\b|$)/iu', $intent, $m ) ) {
			// Natural DE: "… Titel … und füge am Ende drei Punkte ein"
			$suffix = trim( $m[1] );
		} elseif ( preg_match( '/\b(?:titel|title)\s+(?:append|anfügen|anfuegen)\s+(.+)$/iu', $intent, $m ) ) {
			$suffix = trim( $m[1] );
		} elseif ( preg_match( '/\b(?:für|fuer|füge|fuege)\s+(?:(?:dem|den)\s+)?(?:titel|title)\s*[,:]?\s*(.+?)\s*,?\s*hinzu\b/iu', $intent, $m ) ) {
			// "Für den Titel, freie Punkte, hinzu" / "füge dem Titel, X, hinzu"
			$suffix = trim( $m[1], " \t," );
		} elseif ( preg_match( '/\b(?:titel|title)\s*[,:]?\s*(.+?)\s*,?\s*hinzu\b/iu', $intent, $m ) ) {
			$suffix = trim( $m[1], " \t," );
		}
		if ( '' === $suffix ) {
			return '';
		}
		$suffix = preg_replace( '/\s+(?:einfügen|einfuegen|anfügen|anfuegen|hinzufügen|hinzufuegen).*$/iu', '', $suffix );
		$suffix = trim( (string) $suffix );
		// "drei Punkte" / "three dots" → "..."
		if ( preg_match( '/^(?:drei|three|3)\s+punkte?s?$/iu', $suffix ) || preg_match( '/^(?:drei|three|3)\s+dots?$/iu', $suffix ) ) {
			$suffix = '...';
		} elseif ( preg_match( '/^(?:drei|three|3)\s+(.+)$/iu', $suffix, $sm ) ) {
			$suffix = trim( $sm[1] );
		}
		$suffix = sanitize_text_field( $suffix );
		if ( '' === $suffix ) {
			return '';
		}
		$base = '';
		if ( $id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$data = WebinarignitionManager::webinarignition_get_webinar_data( $id );
			$base = self::webinar_title( $data, '' );
			if ( '' === $base && is_object( $data ) && ! empty( $data->webinarURLName2 ) ) {
				$base = sanitize_text_field( (string) $data->webinarURLName2 );
			}
			if ( '' === $base && is_object( $data ) && ! empty( $data->appname ) ) {
				$base = sanitize_text_field( (string) $data->appname );
			}
		}
		if ( '' === $base ) {
			return '';
		}
		if ( substr( $base, -strlen( $suffix ) ) === $suffix ) {
			return $base;
		}
		return rtrim( $base ) . ' ' . $suffix;
	}

	/**
	 * Best-effort "about <topic>" extraction (#A1130) — feeds wi_create_webinar's
	 * `topic` arg so the AI content generator has more than just the title to work
	 * with. Absent, the tool falls back to using the title as the topic.
	 *
	 * @param string $intent Raw intent text.
	 * @return string
	 */
	private static function extract_topic( $intent ) {
		// #A1134/#A1135 "topic: …" — stop before mail counts, "in N days", "link to", or sentence end.
		// Do NOT stop on bare "in 7" (start-offset) or other non-mail numbers.
		if ( preg_match( '/\b(?:topic|thema)\s*:\s*(.+?)(?=\s*,?\s*in\s+\d{1,2}\s+days?\b|\s*,\s*\d{1,2}\s+(?:mails?|emails?|reminders?)\b|\s+\d{1,2}\s+(?:mails?|emails?|reminders?)(?:\s+\S+){0,4}\s+(?:before|after)\b|\s+link\s+to\b|[.\n]|$)/iu', $intent, $m ) ) {
			$topic = sanitize_text_field( trim( $m[1], " \t\"'.,;" ) );
			// Drop filler prefixes like "evergreen auto webinar about …".
			$topic = preg_replace( '/^(?:(?:live|evergreen)\s+)?(?:auto\s+)?webinar\s+about\s+/iu', '', $topic );
			$topic = sanitize_text_field( trim( (string) $topic ) );
			if ( strlen( $topic ) >= 2 ) {
				return $topic;
			}
		}
		if ( preg_match( '/\babout\s+(.+?)(?:\s+(?:called|titled|named)\b|\s+with\s+\d+\s*(?:mails?|reminders?|emails?)\b|\s*\.\s|$)/iu', $intent, $m ) ) {
			$topic = sanitize_text_field( trim( $m[1], " \t\"'.,;" ) );
			if ( strlen( $topic ) >= 2 ) {
				return $topic;
			}
		}
		return '';
	}

	/**
	 * Reject candidates that leak an action verb, and cap length. Never
	 * returns the raw, unbounded intent text (#A1127 harden).
	 *
	 * @param string $raw Candidate title text.
	 * @return string Sanitized title, or '' if rejected.
	 */
	private static function sanitize_title_candidate( $raw ) {
		$title = sanitize_text_field( $raw );
		if ( '' === $title ) {
			return '';
		}
		if ( preg_match( '/\b(create|make|build|erstelle)\b/iu', $title ) ) {
			return '';
		}
		// #A2149 cut on a word boundary, never mid-word. The old hard mb_substr()
		// produced fragments like "…zu dir p" whenever a quoted title reached the
		// 80-char cap, because this runs BEFORE intent_keeps_long_title().
		$title = self::truncate_title_at_word( $title, self::TITLE_MAX_LEN );
		return $title;
	}

	/**
	 * @param string $token Digit or DE/EN count word.
	 * @return int 0–5
	 */
	private static function extract_reminder_count_token( $token ) {
		$token = strtolower( trim( (string) $token ) );
		if ( '' === $token ) {
			return 0;
		}
		if ( is_numeric( $token ) ) {
			return max( 0, min( 5, (int) $token ) );
		}
		$words = array(
			'one'   => 1,
			'eine'  => 1,
			'ein'   => 1,
			'two'   => 2,
			'zwei'  => 2,
			'three' => 3,
			'drei'  => 3,
			'four'  => 4,
			'vier'  => 4,
			'five'  => 5,
			'funf'  => 5,
			'fünf'  => 5,
		);
		return isset( $words[ $token ] ) ? $words[ $token ] : 0;
	}

	/**
	 * Offset value for timing tokens (allows 15 min, 7 days, etc.) (#A1248).
	 *
	 * @param string $token Digit or DE/EN count word.
	 * @return int 0–90
	 */
	private static function extract_offset_value_token( $token ) {
		$token = strtolower( trim( (string) $token ) );
		if ( '' === $token ) {
			return 0;
		}
		if ( is_numeric( $token ) ) {
			return max( 1, min( 90, (int) $token ) );
		}
		return self::extract_reminder_count_token( $token );
	}

	/**
	 * Normalize offset unit token (#A1248).
	 *
	 * @param string $unit Raw unit.
	 * @return string min|hour|day
	 */
	private static function normalize_reminder_offset_unit( $unit ) {
		$unit = strtolower( trim( (string) $unit ) );
		if ( in_array( $unit, array( 'tag', 'tage', 'day', 'days' ), true ) ) {
			return 'day';
		}
		if ( in_array( $unit, array( 'stunde', 'stunden', 'hour', 'hours' ), true ) ) {
			return 'hour';
		}
		return 'min';
	}

	/**
	 * Minutes for sorting reminder offsets (#A1248).
	 *
	 * @param int    $value Offset value.
	 * @param string $unit  min|hour|day.
	 * @return int
	 */
	private static function reminder_offset_to_minutes( $value, $unit ) {
		$value = max( 1, (int) $value );
		if ( 'day' === $unit ) {
			return $value * 1440;
		}
		if ( 'hour' === $unit ) {
			return $value * 60;
		}
		return $value;
	}

	/**
	 * Parse multiple explicit offsets ("1 Tag und 15 Minuten vorher") (#A1248).
	 *
	 * @param string $lower Lowercased intent.
	 * @return array<int,array{value:int,unit:string,dir:string}>|null
	 */
	private static function extract_multi_reminder_offsets_from_intent( $lower ) {
		if ( ! preg_match( '/\b(?:mails?|emails?|reminders?|erinnerungen?)\b/u', $lower ) ) {
			return null;
		}
		$pattern = '/(\d{1,2}|eine|ein|zwei|drei|vier|funf|fünf|one|two|three|four|five)\s+(tag|tage|day|days|stunde|stunden|hour|hours|min|mins|minute|minuten)\b/u';
		if ( ! preg_match_all( $pattern, $lower, $matches, PREG_SET_ORDER ) ) {
			return null;
		}
		$offsets = array();
		foreach ( $matches as $m ) {
			$value = self::extract_offset_value_token( $m[1] );
			if ( $value < 1 ) {
				continue;
			}
			$unit = self::normalize_reminder_offset_unit( $m[2] );
			$dir  = ( preg_match( '/\b(?:nachher|after|nach\s+(?:dem\s+)?(?:webinar|termin|live))\b/u', $lower ) && ! preg_match( '/\b(?:vorher|before|vor\s+(?:dem\s+)?(?:webinar|termin|live))\b/u', $lower ) ) ? 'after' : 'before';
			$offsets[] = array(
				'value' => $value,
				'unit'  => $unit,
				'dir'   => $dir,
			);
		}
		if ( count( $offsets ) < 2 ) {
			return null;
		}
		usort(
			$offsets,
			function ( $a, $b ) {
				return self::reminder_offset_to_minutes( $b['value'], $b['unit'] ) - self::reminder_offset_to_minutes( $a['value'], $a['unit'] );
			}
		);
		return array_slice( $offsets, 0, 5 );
	}

	/**
	 * Custom frame with explicit per-slot offsets (#A1248).
	 *
	 * @param array<int,array{value:int,unit:string,dir:string}> $offsets Ordered offsets.
	 * @return array{preset:string,offsets:array}
	 */
	private static function build_multi_reminder_frame( array $offsets ) {
		$offsets = array_values( $offsets );
		$count   = min( 5, count( $offsets ) );
		$out     = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			if ( $i <= $count ) {
				$o        = $offsets[ $i - 1 ];
				$out[ $i ] = array(
					'value'   => max( 1, min( 90, (int) $o['value'] ) ),
					'unit'    => in_array( $o['unit'], array( 'min', 'hour', 'day' ), true ) ? $o['unit'] : 'day',
					'dir'     => in_array( $o['dir'], array( 'before', 'after' ), true ) ? $o['dir'] : 'before',
					'enabled' => true,
				);
			} else {
				$out[ $i ] = array(
					'value'   => 0,
					'unit'    => 'day',
					'dir'     => 'before',
					'enabled' => false,
				);
			}
		}
		return array(
			'preset'  => 'custom',
			'offsets' => $out,
		);
	}

	/**
	 * @param string $lower Lowercased intent.
	 * @return int 0–5
	 */
	private static function extract_reminder_count( $lower ) {
		// #A1287: reduction/change phrasing must take the TARGET number, not the first one.
		// "mach aus 5 erinnerungen 3" / "von 5 auf 3" / "erinnerungen auf 3" → 3.
		if ( preg_match( '/\baus\s+\d{1,2}\s+(?:mails?|emails?|reminders?|erinnerungen?)\s+(?:auf\s+|zu\s+|to\s+|on\s+)?(\d{1,2})\b/u', $lower, $m )
			|| preg_match( '/\bvon\s+\d{1,2}\s+(?:mails?|emails?|reminders?|erinnerungen?)?\s*(?:auf|zu|to|on)\s+(\d{1,2})\b/u', $lower, $m )
			|| preg_match( '/\b(?:mails?|emails?|reminders?|erinnerungen?)\s+(?:auf|zu|to|on)\s+(\d{1,2})\b/u', $lower, $m ) ) {
			return max( 0, min( 5, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(eine|ein|one|zwei|two|drei|three|vier|four|funf|fünf|five|\d{1,2})\s+(?:mails?|emails?|reminders?|erinnerungen?)\b/u', $lower, $m ) ) {
			$n = self::extract_reminder_count_token( $m[1] );
			if ( $n > 0 ) {
				return $n;
			}
		}
		if ( preg_match( '/\b(\d{1,2})\s*(?:mails?|emails?|reminders?)\b/', $lower, $m ) ) {
			return max( 0, min( 5, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(?:mails?|emails?|reminders?)\s*[:=]?\s*(\d{1,2})\b/', $lower, $m ) ) {
			return max( 0, min( 5, (int) $m[1] ) );
		}
		if ( false !== strpos( $lower, 'reminder' ) || false !== strpos( $lower, 'remind' ) || false !== strpos( $lower, 'erinnerung' ) ) {
			return 2;
		}
		return 0;
	}

	/**
	 * Strip the host's own prose out of an intent fragment before reminder parsing (#A1457).
	 *
	 * The facts panel appends the host's narrative to the build sentence — Goal: "…",
	 * Motivation: …, Host credibility: "…", Reference page: …, plus the quoted webinar
	 * title (assets/wi-agent-admin.js). Those blocks are a story, never a command. Left in
	 * place, one word inside them steered the whole schedule: a goal that merely mentioned
	 * "replay" pushed ALL five reminders behind the live date (all_after), so nobody was
	 * reminded before the webinar and the host saw an empty room without an error anywhere.
	 * "vorher" in a motivation did the mirror image (all_before).
	 *
	 * Only the narrative blocks go — a host who really writes "send all reminders after
	 * the webinar" is still heard, because that sentence is not one of these labels.
	 *
	 * @param string $lower Lowercased intent fragment.
	 * @return string Fragment without the host's narrative blocks.
	 */
	private static function strip_host_narrative_for_reminders( $lower ) {
		$patterns = array(
			// #A1458: two MORE free-text blocks of the host's ride along — the topic after "about"
			// and the audience after "for" (assets/wi-agent-admin.js ~6375). Both sit before the
			// labelled blocks below and carry no label, so #A1457 walked past them: a webinar ABOUT
			// replays ("Replay richtig nutzen") still pushed every reminder behind the live date,
			// and ", N reminder emails" is appended on every single build — so the gate stood open
			// on every create, not just an exotic one.
			//
			// Anchored to the WHOLE generated opener, not to the word "webinar": a host who types
			// "create a webinar for my list and remind them 2 days before" writes that word too,
			// and a looser anchor ate his instruction (measured — worse than the bug it fixed).
			// It also must end at a GENERATED tail, never at "$": if neither tail is there we do
			// not strip at all rather than guess where the host's prose begins. Runs first, while
			// the title is still in place — the pattern needs it as its left edge.
			'/\bcreate\s+an?\s+(?:live|evergreen)\s+webinar\s+titled\s+"[^"]*".*?(?=,\s*starting in\s|,\s*\d{1,2}\s+reminder\b)/us',
			// Motivation is unquoted free text; it ends where the next panel label starts.
			'/\bmotivation\s*:\s*.*?(?=\.\s*(?:reference page|language|host credibility|goal)\s*:|$)/us',
			'/\breference page\s*:\s*\S*/u',
			'/\b(?:goal|host credibility)\s*:\s*"[^"]*"/u',
			'/\btitled?\s+"[^"]*"/u',
		);
		$stripped = preg_replace( $patterns, ' ', (string) $lower );
		return is_string( $stripped ) ? $stripped : (string) $lower;
	}

	/**
	 * Merge reminder count + frame from free text into wi_create_webinar args (#A1241).
	 *
	 * @param array<string,mixed> $create_args Args (by ref).
	 * @param string              $lower       Lowercased intent fragment.
	 * @return void
	 */
	private static function merge_create_reminder_args( array &$create_args, $lower ) {
		$lower = self::strip_host_narrative_for_reminders( $lower );
		$multi = self::extract_multi_reminder_offsets_from_intent( $lower );
		if ( is_array( $multi ) && count( $multi ) >= 2 ) {
			$create_args['reminders']      = count( $multi );
			$create_args['reminder_frame'] = self::build_multi_reminder_frame( $multi );
			return;
		}
		$reminders = self::extract_reminder_count( $lower );
		$offset    = self::extract_reminder_offset_from_intent( $lower );

		// Explicit offset ("1 Tag notification", "2 days before") → settings, not UI copy only (#A1246).
		if ( is_array( $offset ) ) {
			if ( $reminders < 1 ) {
				$reminders = 1;
			}
			if ( $reminders <= 1 || ! preg_match( '/\b(?:mails?|emails?|erinnerungen?)\b/u', $lower ) ) {
				$create_args['reminders']      = 1;
				$create_args['reminder_frame'] = self::build_single_reminder_frame( $offset['value'], $offset['unit'], $offset['dir'] );
				return;
			}
		}

		if ( $reminders > 0 ) {
			$create_args['reminders'] = $reminders;
		}
		if ( $reminders >= 2 && preg_match( '/\b(?:jeden tag|jede[nr]?\s+tag|daily|each day|every day|täglich|taeglich)\b/u', $lower ) ) {
			$create_args['reminder_frame'] = self::build_daily_before_reminder_frame( $reminders );
			return;
		}
		$frame = self::extract_reminder_frame( $lower );
		if ( 'factory' === $frame && $reminders >= 2 ) {
			// Tobias hard default (live-test B): 2–3 reminders = 1 day before, 1 hour before, at live
			// (WI already auto-sends ~5 min before). Copy matches slot; no 15m/5m near-live pileup.
			// Only spread to one-per-day when the host explicitly asks for 4–5 reminders.
			$create_args['reminder_frame'] = ( $reminders <= 3 ) ? 'factory' : self::build_daily_before_reminder_frame( $reminders );
			return;
		}
		if ( '' !== $frame ) {
			$create_args['reminder_frame'] = $frame;
		} elseif ( $reminders >= 2 ) {
			$create_args['reminder_frame'] = ( $reminders <= 3 ) ? 'factory' : self::build_daily_before_reminder_frame( $reminders );
		} elseif ( 1 === $reminders ) {
			$create_args['reminders']      = 1;
			$create_args['reminder_frame'] = self::build_single_reminder_frame( 1, 'day', 'before' );
		}
	}

	/**
	 * Parse explicit reminder offset from host intent (#A1246).
	 *
	 * @param string $lower Lowercased intent.
	 * @return array{value:int,unit:string,dir:string}|null
	 */
	private static function extract_reminder_offset_from_intent( $lower ) {
		$patterns = array(
			'/\b(\d{1,2}|eine|ein|zwei|drei|vier|funf|fünf|one|two|three|four|five)\s+(tag|tage|day|days|stunde|stunden|hour|hours|min|mins|minute|minuten)\s+(?:vorher|before|vor\s+(?:dem\s+)?(?:webinar|termin|live)|notification|benachrichtigung|erinnerung|reminder)\b/u',
			'/\b(?:notification|benachrichtigung|erinnerung|reminder|mail|e-?mail)\s*(?:am|in|at|in\s+)?(\d{1,2}|eine|ein|zwei|drei|vier|funf|fünf|one|two|three|four|five)\s+(tag|tage|day|days|stunde|stunden|hour|hours|min|mins|minute|minuten)\s*(?:vorher|before|vor\s+(?:dem\s+)?(?:webinar|termin|live))?\b/u',
			'/\b(?:vorher|before|vor\s+(?:dem\s+)?(?:webinar|termin|live))\s+(\d{1,2}|eine|ein|zwei|drei|vier|funf|fünf|one|two|three|four|five)\s+(tag|tage|day|days|stunde|stunden|hour|hours|min|mins|minute|minuten)\b/u',
		);
		foreach ( $patterns as $re ) {
			if ( ! preg_match( $re, $lower, $m ) ) {
				continue;
			}
			$value = self::extract_offset_value_token( $m[1] );
			if ( $value < 1 ) {
				continue;
			}
			$unit = self::normalize_reminder_offset_unit( $m[2] );
			$dir = ( preg_match( '/\b(?:nachher|after|nach\s+(?:dem\s+)?(?:webinar|termin|live))\b/u', $lower ) && ! preg_match( '/\b(?:vorher|before|vor\s+(?:dem\s+)?(?:webinar|termin|live))\b/u', $lower ) ) ? 'after' : 'before';
			return array(
				'value' => max( 1, min( 90, $value ) ),
				'unit'  => $unit,
				'dir'   => $dir,
			);
		}
		return null;
	}

	/**
	 * One enabled reminder slot with explicit offset; slots 2–5 off (#A1246).
	 *
	 * @param int    $value Offset value.
	 * @param string $unit  min|hour|day.
	 * @param string $dir   before|after.
	 * @return array{preset:string,offsets:array}
	 */
	private static function build_single_reminder_frame( $value, $unit = 'day', $dir = 'before' ) {
		$value = max( 1, min( 90, (int) $value ) );
		$unit  = in_array( $unit, array( 'min', 'hour', 'day' ), true ) ? $unit : 'day';
		$dir   = in_array( $dir, array( 'before', 'after' ), true ) ? $dir : 'before';
		$offsets = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			if ( 1 === $i ) {
				$offsets[ $i ] = array(
					'value'   => $value,
					'unit'    => $unit,
					'dir'     => $dir,
					'enabled' => true,
				);
			} else {
				$offsets[ $i ] = array(
					'value'   => 0,
					'unit'    => 'day',
					'dir'     => 'before',
					'enabled' => false,
				);
			}
		}
		return array(
			'preset'  => 'custom',
			'offsets' => $offsets,
		);
	}

	/**
	 * Custom reminder frame: one mail per day before live (#A1246).
	 * Slot 1 = N days before, slot N = 1 day before (matches "5 mails, one topic each day").
	 *
	 * @param int $count Reminder count (2–5).
	 * @return array{preset:string,offsets:array}
	 */
	private static function build_daily_before_reminder_frame( $count ) {
		$count   = max( 2, min( 5, (int) $count ) );
		$offsets = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			if ( $i <= $count ) {
				$offsets[ $i ] = array(
					'value'   => $count - $i + 1,
					'unit'    => 'day',
					'dir'     => 'before',
					'enabled' => true,
				);
			} else {
				$offsets[ $i ] = array(
					'value'   => 0,
					'unit'    => 'day',
					'dir'     => 'before',
					'enabled' => false,
				);
			}
		}
		return array(
			'preset'  => 'custom',
			'offsets' => $offsets,
		);
	}

	/**
	 * Human label for daily-before custom frames (#A1246).
	 *
	 * @param array|string $frame Sanitized frame.
	 * @return string Empty if not a daily-before pattern.
	 */
	private static function describe_daily_before_reminder_frame( $frame ) {
		$frame = self::sanitize_reminder_frame( $frame );
		if ( ! is_array( $frame ) || empty( $frame['offsets'] ) || ! is_array( $frame['offsets'] ) ) {
			return '';
		}
		$days = array();
		foreach ( $frame['offsets'] as $off ) {
			if ( ! is_array( $off ) ) {
				return '';
			}
			if ( array_key_exists( 'enabled', $off ) && ! $off['enabled'] ) {
				continue;
			}
			if ( 'before' !== ( isset( $off['dir'] ) ? $off['dir'] : '' ) || 'day' !== ( isset( $off['unit'] ) ? $off['unit'] : '' ) ) {
				return '';
			}
			$days[] = (int) $off['value'];
		}
		if ( count( $days ) < 2 ) {
			return '';
		}
		rsort( $days );
		$expected = range( count( $days ), 1 );
		if ( $days !== $expected ) {
			return '';
		}
		return sprintf(
			/* translators: %s: comma-separated day counts, e.g. 5, 4, 3, 2, 1 */
			__( 'One email per day before live (%s day(s) before)', 'webinar-ignition' ),
			implode( ', ', $days )
		);
	}

	/**
	 * Human label for a single-slot custom frame (#A1246).
	 *
	 * @param array|string $frame Sanitized frame.
	 * @return string Empty if not a single enabled slot.
	 */
	private static function describe_single_reminder_frame( $frame ) {
		$frame = self::sanitize_reminder_frame( $frame );
		if ( ! is_array( $frame ) || empty( $frame['offsets'] ) || ! is_array( $frame['offsets'] ) ) {
			return '';
		}
		$enabled = 0;
		$slot    = null;
		foreach ( $frame['offsets'] as $off ) {
			if ( ! is_array( $off ) || ( array_key_exists( 'enabled', $off ) && ! $off['enabled'] ) ) {
				continue;
			}
			$enabled++;
			$slot = $off;
		}
		if ( 1 !== $enabled || ! is_array( $slot ) ) {
			return '';
		}
		$dir = isset( $slot['dir'] ) ? $slot['dir'] : 'before';
		$unit = isset( $slot['unit'] ) ? $slot['unit'] : 'day';
		$value = isset( $slot['value'] ) ? (int) $slot['value'] : 0;
		if ( $value < 1 ) {
			return '';
		}
		if ( 'after' === $dir ) {
			return sprintf(
				/* translators: 1: number, 2: min|hour|day */
				__( 'One reminder email %1$d %2$s after live', 'webinar-ignition' ),
				$value,
				$unit
			);
		}
		return sprintf(
			/* translators: 1: number, 2: min|hour|day */
			__( 'One reminder email %1$d %2$s before live', 'webinar-ignition' ),
			$value,
			$unit
		);
	}

	/**
	 * Apply reminder count/frame from the user intent onto wi_create_webinar steps (#A1241).
	 *
	 * @param array<int,array<string,mixed>> $steps  Plan steps (by ref).
	 * @param string                         $intent Raw intent.
	 * @return void
	 */
	private static function enrich_create_steps_reminders_from_intent( array &$steps, $intent ) {
		$fragment = strtolower( trim( wp_strip_all_tags( (string) $intent ) ) );
		if ( preg_match( '/^Continue drafting live webinar "[^"]+" \(same topic and title — add details only\):\s*(.+)$/us', $intent, $m ) ) {
			$fragment = strtolower( trim( wp_strip_all_tags( $m[1] ) ) );
		}
		foreach ( $steps as &$step ) {
			if ( empty( $step['tool'] ) || 'wi_create_webinar' !== $step['tool'] ) {
				continue;
			}
			if ( empty( $step['args'] ) || ! is_array( $step['args'] ) ) {
				$step['args'] = array();
			}
			self::merge_create_reminder_args( $step['args'], $fragment );
			if ( empty( $step['args']['topic'] ) && ! empty( $step['args']['title'] ) ) {
				$step['args']['topic'] = sanitize_text_field( (string) $step['args']['title'] );
			}
			if ( ! isset( $step['args']['text_conversion_booster'] ) && ! isset( $step['args']['sprachmagier'] ) ) {
				$step['args']['text_conversion_booster'] = self::text_conversion_booster_enabled( true );
			}
			if ( preg_match( '#https?://[^\s<>"\']+#i', (string) $intent, $url_m ) ) {
				$cta = esc_url_raw( $url_m[0] );
				if ( '' !== $cta ) {
					$step['args']['mail_cta'] = $cta;
				}
			}
		}
		unset( $step );
	}

	/**
	 * Carry clock time, timezone and webinar length from the intent onto create/improve steps (#AT).
	 *
	 * #AT (2026-07-28, guitar webinar): the host said "15 August, 19:00, 90 minutes", the agent
	 * confirmed it twice — and the built campaign showed 11 August, no time, 60 minutes. The panel
	 * hands its facts over as ONE sentence, and that sentence never mentioned the clock time or the
	 * length, so nothing downstream could write them. The sentence now says both (wi-agent-admin.js),
	 * and this pass reads them back deterministically, exactly like the reminder pass above does —
	 * so the fix does not depend on the LLM planner picking the new fields up. The planner always
	 * wins when it did fill them; this only fills what is still missing.
	 *
	 * Also turns the silent 14-day fallback into something the host can read: when no date was given
	 * the sentence carries "(no date given yet)", and that becomes a visible plan note instead of a
	 * date nobody ever asked for.
	 *
	 * @param array<int,array<string,mixed>> $steps  Plan steps (by ref).
	 * @param string                         $intent Raw intent.
	 * @param array<int,string>              $notes  Plan notes (by ref).
	 * @return void
	 */
	private static function enrich_steps_schedule_from_intent( array &$steps, $intent, array &$notes ) {
		$text = (string) $intent;
		$start_time_txt = '';
		$start_tz       = '';
		if ( preg_match( '/\bStart time\s+([^.(]{1,40}?)\s*(?:\(([^)]{1,64})\))?\s*(?:\.|$)/i', $text, $m ) ) {
			$candidate = trim( (string) $m[1] );
			$parsed    = self::parse_start_time_expression( $candidate );
			if ( 'ok' === $parsed['status'] ) {
				$start_time_txt = sanitize_text_field( $candidate );
			} elseif ( 'ambiguous' === $parsed['status'] ) {
				$notes[] = sprintf(
					/* translators: %s: the clock time the host wrote, e.g. "9" */
					__( 'The start time "%s" could mean morning or evening, so nothing was written. Say it once with am/pm or as 24h (e.g. 19:00).', 'webinar-ignition' ),
					sanitize_text_field( $candidate )
				);
			}
			if ( isset( $m[2] ) ) {
				$start_tz = self::sanitize_agent_timezone_arg( $m[2] );
				// STILL VERWERFEN IST DAS SCHLIMMSTE VON BEIDEM (Tobias 2026-08-05, Befund 6).
				// Ein Kuerzel ("MEZ", "CET") oder ein Versatz ("UTC+2") benennt keinen Ort und damit
				// keine Sommerzeit-Regel; er wird deshalb weiterhin nicht uebernommen. Aber der
				// Gastgeber erfaehrt es jetzt, statt seine Zeitzone unveraendert vorzufinden und zu
				// glauben, sie stehe.
				if ( '' === $start_tz && '' !== trim( (string) $m[2] ) ) {
					$notes[] = sprintf(
						/* translators: %s: the time zone the host wrote, e.g. "CET" */
						__( 'The time zone "%s" was not recognised, so the previous one stays. Write the city instead, for example Berlin or Europe/Berlin.', 'webinar-ignition' ),
						sanitize_text_field( (string) $m[2] )
					);
				}
			}
		}
		$duration_minutes = 0;
		if ( preg_match( '/\bwebinar itself runs\s+(\d{1,4})\s+minutes?\b/i', $text, $dm ) ) {
			$duration_minutes = self::sanitize_agent_duration_arg( $dm[1] );
		}
		$provisional_days = 0;
		if ( preg_match( '/\bstarting in\s+(\d{1,2})\s+days?\s*\(no date given yet\)/i', $text, $pm ) ) {
			$provisional_days = max( 0, min( 90, (int) $pm[1] ) );
		}
		// #E-055: the day the host NAMED. Read here so the plan preview already shows the right
		// date, not only the applied build. A named day and a day count can never both be true —
		// the day wins and the provisional guess is dropped, exactly as the tool description says.
		$start_date_txt = self::extract_start_date_from_intent( $text );
		if ( '' !== $start_date_txt ) {
			$provisional_days = 0;
		}
		$has_step = false;
		foreach ( $steps as &$step ) {
			if ( empty( $step['tool'] ) || ! in_array( $step['tool'], array( 'wi_create_webinar', 'wi_improve_webinar' ), true ) ) {
				continue;
			}
			if ( empty( $step['args'] ) || ! is_array( $step['args'] ) ) {
				$step['args'] = array();
			}
			$has_step = true;
			if ( '' !== $start_time_txt && empty( $step['args']['start_time'] ) ) {
				$step['args']['start_time'] = $start_time_txt;
			}
			if ( '' !== $start_tz && empty( $step['args']['start_timezone'] ) ) {
				$step['args']['start_timezone'] = $start_tz;
			}
			if ( $duration_minutes > 0 && empty( $step['args']['duration_minutes'] ) ) {
				$step['args']['duration_minutes'] = $duration_minutes;
			}
			if ( $provisional_days > 0 && empty( $step['args']['start_offset_days'] ) ) {
				$step['args']['start_offset_days'] = $provisional_days;
			}
			// #E-055: same carry as start_time above — the planner has no mapping for a date, so
			// without this line the named day never reaches the tool args.
			if ( '' !== $start_date_txt && empty( $step['args']['start_date'] ) ) {
				$step['args']['start_date'] = $start_date_txt;
			}
		}
		unset( $step );
		if ( $provisional_days > 0 && $has_step ) {
			// #0ü3: count AND show the provisional date on the host's clock, the same one
			// apply_start_offset_days() now writes on. Left on the server clock this line
			// would announce one day and store another — the "said it, did something else"
			// class from #0t/#0x, this time inside a single sentence.
			$tz = self::resolve_schedule_timezone( null, $start_tz );
			$dt = new DateTime( 'now', $tz );
			$dt->modify( '+' . $provisional_days . ' days' );
			$stamp = function_exists( 'wp_date' )
				? wp_date( get_option( 'date_format' ), $dt->getTimestamp(), $tz )
				: $dt->format( 'Y-m-d' );
			$notes[] = sprintf(
				/* translators: 1: provisional date, 2: number of days */
				__( 'No webinar date was given yet, so the live start is set provisionally to %1$s (%2$d days from now). Tell me a date and I will move it.', 'webinar-ignition' ),
				$stamp,
				$provisional_days
			);
		}
	}

	/**
	 * @param string $lower Lowercased intent.
	 * @return string ''|100ms|embed
	 */
	private static function extract_video_choice( $lower ) {
		if ( preg_match( '/\b100\s*ms\b/', $lower ) || false !== strpos( $lower, '100ms' ) || false !== strpos( $lower, 'video_sdk' ) ) {
			return '100ms';
		}
		if ( false !== strpos( $lower, 'youtube.com' ) || false !== strpos( $lower, 'youtu.be' ) || preg_match( '/\b(youtube|vimeo|iframe|embed)\b/', $lower ) ) {
			return 'youtube';
		}
		return '';
	}

	/**
	 * Best-effort reminder-frame preset extraction from free text (#A1132). Bare
	 * "reminders" with no before/after qualifier maps to 'factory' (the safe default);
	 * '' means the intent didn't mention reminders at all (leave create_args unset).
	 *
	 * @param string $lower Lowercased intent.
	 * @return string ''|factory|all_before|all_after|mixed_4_1
	 */
	private static function extract_reminder_frame( $lower ) {
		if ( ! preg_match( '/\b(?:reminders?|remind|mails?|emails?|erinnerungen?)\b/u', $lower ) ) {
			return '';
		}
		// #A1220 Vague "change the email" / subject-only must not snap to factory frame.
		$schedule_cue = (bool) preg_match( '/\b(?:before|after|vorher|nachher|mixed|factory|schedule|woche|week|offset|tage?s?|days?|hours?|stunden?|mins?|minuten?)\b/u', $lower )
			|| (bool) preg_match( '/\b(?:vor dem termin|vor dem webinar|nach dem termin|nach dem webinar|before the (?:event|webinar)|after the (?:event|webinar))\b/u', $lower )
			|| (bool) preg_match( '/\b(?:eine|ein|zwei|drei|vier|funf|fünf|\d{1,2})\s+(?:mails?|emails?|reminders?|erinnerungen?)\b/u', $lower )
			|| (bool) preg_match( '/\b(?:all\s+before|all\s+after)\b/', $lower );
		if ( ! $schedule_cue ) {
			return '';
		}
		// Single-slot timing ("erste E-Mail eine Woche vorher") → mail_edits, not whole frame.
		if ( preg_match( '/\b(?:erste[nr]?|zweite[nr]?|dritte[nr]?|vierte[nr]?|fünfte[nr]?|fuenfte[nr]?|1\.|2\.|3\.|4\.|5\.|first|second|third|fourth|fifth)\b/u', $lower )
			&& preg_match( '/\b(?:woche|week|tage?s?|days?|hours?|stunden?|mins?|minuten?)\b/u', $lower ) ) {
			return '';
		}
		// #A1134 mixed "N before + M after" (e.g. "2 mails before and 3 after") wins over
		// the fixed mixed_4_1 preset since it carries the caller's own counts.
		$mixed = self::extract_mixed_before_after_frame( $lower );
		if ( null !== $mixed ) {
			return $mixed;
		}
		if ( preg_match( '/\bmixed\b/', $lower ) || preg_match( '/\b4\b[^.]*\bbefore\b[^.]*\b1\b[^.]*\bafter\b/', $lower ) ) {
			return 'mixed_4_1';
		}
		if ( false !== strpos( $lower, 'before' ) && false === strpos( $lower, 'after' ) ) {
			return 'all_before';
		}
		if ( ( false !== strpos( $lower, 'after' ) || false !== strpos( $lower, 'replay' ) ) && false === strpos( $lower, 'before' ) ) {
			return 'all_after';
		}
		// German vorher without English before.
		if ( preg_match( '/\bvorher\b/u', $lower ) && ! preg_match( '/\b(?:nachher|after)\b/u', $lower ) ) {
			return 'all_before';
		}
		if ( preg_match( '/\b(?:vor dem termin|vor dem webinar|before the (?:event|webinar))\b/u', $lower ) && ! preg_match( '/\b(?:nach dem termin|nachher|after)\b/u', $lower ) ) {
			return 'all_before';
		}
		if ( preg_match( '/\b(?:nach dem termin|nach dem webinar|after the (?:event|webinar))\b/u', $lower ) && ! preg_match( '/\b(?:vor dem termin|vorher|before)\b/u', $lower ) ) {
			return 'all_after';
		}
		return 'factory';
	}

	/**
	 * Detect an explicit "N (mails/reminders) before … M (mails/reminders) after"
	 * clause (#A1134), independent of word order.
	 *
	 * @param string $lower Lowercased intent.
	 * @return array{0:int,1:int}|null [before_count, after_count], or null if absent.
	 */
	private static function detect_mixed_before_after_counts( $lower ) {
		$before = null;
		$after  = null;
		// Prefer mail/reminder counts so "in 7 days" never wins as before=7 (#A1135).
		if ( preg_match( '/\b(\d{1,2})\s+(?:mails?|emails?|reminders?)(?:\s+\S+){0,4}\s+before\b/', $lower, $m ) ) {
			$before = max( 0, min( 5, (int) $m[1] ) );
		} elseif ( preg_match( '/\b(\d{1,2})\s+(?!(?:days?|day|hours?|hour|mins?|minutes?)\b)(?:\S+\s+){0,3}before\b/', $lower, $m ) ) {
			$before = max( 0, min( 5, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(\d{1,2})\s+(?:mails?|emails?|reminders?)\s+after\b/', $lower, $m ) ) {
			$after = max( 0, min( 5, (int) $m[1] ) );
		} elseif ( preg_match( '/\band\s+(\d{1,2})\s+(?:mails?|emails?|reminders?\s+)?after\b/', $lower, $m ) ) {
			$after = max( 0, min( 5, (int) $m[1] ) );
		} elseif ( preg_match( '/\b(\d{1,2})\s+after\b/', $lower, $m ) ) {
			$after = max( 0, min( 5, (int) $m[1] ) );
		}
		if ( null === $before && preg_match( '/\b(eine|ein|zwei|drei|vier|funf|fünf|\d{1,2})\s+(?:mails?|emails?|reminders?|erinnerungen?).{0,40}?\b(?:before|vor(?:her| dem termin| dem webinar))\b/u', $lower, $m ) ) {
			$before = self::extract_reminder_count_token( $m[1] );
		}
		if ( null === $after && preg_match( '/\b(eine|ein|zwei|drei|vier|funf|fünf|\d{1,2})\s+(?:mails?|emails?|reminders?|erinnerungen?).{0,40}?\b(?:after|nach(?:her| dem termin| dem webinar))\b/u', $lower, $m ) ) {
			$after = self::extract_reminder_count_token( $m[1] );
		}
		if ( null === $before || null === $after ) {
			return null;
		}
		return array( $before, $after );
	}

	/**
	 * @param string $lower Lowercased intent.
	 * @return array|null Sanitized-shape custom reminder frame, or null if absent.
	 */
	private static function extract_mixed_before_after_frame( $lower ) {
		$counts = self::detect_mixed_before_after_counts( $lower );
		if ( null === $counts ) {
			return null;
		}
		return self::build_mixed_reminder_frame( $counts[0], $counts[1] );
	}

	/**
	 * Build a custom reminder frame from a before-count and an after-count (#A1134):
	 * before-slots take the tail (closest-to-live) of the all_before ladder, after-slots
	 * take the head (soonest-after-live) of the all_after ladder, so a short list still
	 * gets the most useful offsets rather than an arbitrary truncation.
	 *
	 * @param int $before 0–5 reminders before the live start.
	 * @param int $after  0–5 reminders after the live start.
	 * @return array|null {preset:'custom',offsets:{...}}, or null when both counts are 0.
	 */
	private static function build_mixed_reminder_frame( $before, $after ) {
		$before = max( 0, min( 5, (int) $before ) );
		$after  = max( 0, min( 5, (int) $after ) );
		if ( $before + $after > 5 ) {
			$after = max( 0, 5 - $before );
		}
		if ( 0 === $before && 0 === $after ) {
			return null;
		}

		$before_ladder = array(
			array( 'value' => 7, 'unit' => 'day' ),
			array( 'value' => 1, 'unit' => 'day' ),
			array( 'value' => 1, 'unit' => 'hour' ),
			array( 'value' => 15, 'unit' => 'min' ),
			array( 'value' => 5, 'unit' => 'min' ),
		);
		$after_ladder = array(
			array( 'value' => 1, 'unit' => 'hour' ),
			array( 'value' => 1, 'unit' => 'day' ),
			array( 'value' => 2, 'unit' => 'day' ),
			array( 'value' => 4, 'unit' => 'day' ),
			array( 'value' => 7, 'unit' => 'day' ),
		);

		$before_slots = array_slice( $before_ladder, 5 - $before, $before );
		$after_slots  = array_slice( $after_ladder, 0, $after );

		$offsets = array();
		$num     = 1;
		foreach ( $before_slots as $slot ) {
			$offsets[ $num ] = array( 'value' => $slot['value'], 'unit' => $slot['unit'], 'dir' => 'before', 'enabled' => true );
			$num++;
		}
		foreach ( $after_slots as $slot ) {
			$offsets[ $num ] = array( 'value' => $slot['value'], 'unit' => $slot['unit'], 'dir' => 'after', 'enabled' => true );
			$num++;
		}

		return array(
			'preset'  => 'custom',
			'offsets' => $offsets,
		);
	}

	/**
	 * Best-effort mail-CTA URL extraction (#A1134) — a "link to <url>" clause is a
	 * 1-click registration link for the reminder emails, not landing-page CTA media.
	 *
	 * @param string $intent Raw (not lowercased) intent text.
	 * @return string Sanitized URL, or '' if absent.
	 */
	private static function extract_mail_cta_url( $intent ) {
		if ( preg_match( '#\blink\s+to\s+(https?://[^\s"\'<>]+)#i', $intent, $m ) ) {
			return self::sanitize_mail_cta_url( rtrim( $m[1], '.,;)' ) );
		}
		return '';
	}

	/**
	 * @param string $raw Candidate URL.
	 * @return string Sanitized URL, or '' if invalid/absent.
	 */
	public static function sanitize_mail_cta_url( $raw ) {
		return is_string( $raw ) ? esc_url_raw( trim( $raw ) ) : '';
	}

	/**
	 * 1-click "Register now" anchor for after-live reminder mails (#A1134). Reuses the
	 * existing register-now/login/e/n prefill query params (see inc/lp/auto-register.php)
	 * — {EMAIL}/{FULLNAME} are mail-body merge tokens, substituted at send time.
	 *
	 * @param string $url Sanitized destination URL.
	 * @return string
	 */
	private static function mail_cta_anchor_html( $url ) {
		if ( '' === $url ) {
			return '';
		}
		$safe_url = esc_url( $url );
		$sep      = ( false === strpos( $safe_url, '?' ) ) ? '?' : '&amp;';
		$href     = $safe_url . $sep . 'register-now&amp;login=true&amp;e={EMAIL}&amp;n={FULLNAME}';
		return '<p><a href="' . $href . '">' . esc_html__( 'Register now: 1 click', 'webinar-ignition' ) . '</a></p>';
	}

	/**
	 * Append the 1-click CTA to every enabled after-live reminder slot (#A1134).
	 * Idempotent: skips a slot whose body already links to this URL.
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param string $url     Sanitized CTA URL.
	 */
	private static function apply_mail_cta( $webinar, $url ) {
		$url = self::sanitize_mail_cta_url( $url );
		if ( ! is_object( $webinar ) || '' === $url ) {
			return;
		}
		$anchor = self::mail_cta_anchor_html( $url );
		if ( '' === $anchor ) {
			return;
		}
		for ( $num = 1; $num <= 5; $num++ ) {
			// Same canonical reader as tool_get_emails(): on a live campaign '' means enabled,
			// on evergreen only 'on' does — so the CTA lands on every slot that really sends.
			$enabled = function_exists( 'wi_mail_notif_slot_is_enabled' ) ? wi_mail_notif_slot_is_enabled( $webinar, $num ) : ( isset( $webinar->{"email_notiff_{$num}"} ) && 'on' === $webinar->{"email_notiff_{$num}"} );
			// F1 (Prüfer 2026-09-12): the direction comes from the schedule's canonical reader
			// (slots 4/5 default to 'after'; the raw email_notiff_offset_dir_N column is UNSET on
			// most campaigns), never from the raw column with a 'before' fallback.
			if ( ! $enabled || ! self::mail_cta_slot_sends_after_live( $webinar, $num ) ) {
				continue;
			}
			$body = isset( $webinar->{"email_notiff_body_{$num}"} ) ? (string) $webinar->{"email_notiff_body_{$num}"} : '';
			// REGISTERED LEADS ONLY (Tobias 2026-09-12): a slot whose body already carries the
			// lead link ({LINK}/{WEBINARURL} → replaced at send time with the recipient's personal
			// join URL, which contains the lead hash) addresses a lead who IS registered. That
			// lead is identified by its lead id in the mail and needs no 1-click register link —
			// so the anchor is never appended there.
			if ( self::mail_cta_slot_identifies_lead( $webinar, $num ) ) {
				continue;
			}
			if ( self::mail_cta_body_has_url( $body, $url ) ) {
				continue;
			}
			$webinar->{"email_notiff_body_{$num}"} = $body . $anchor;
		}
	}

	/**
	 * Whether a reminder slot already identifies its recipient as a registered lead.
	 *
	 * A body carrying {LINK}/{WEBINARURL} is replaced at send time with the lead's personal
	 * join URL (it contains the lead hash), so that recipient is already registered and needs
	 * no 1-click "Register now" link (Tobias 2026-09-12). The canonical reader is
	 * wi_mail_notif_slot_body_uses_room_link(); the local fallback keeps both callers working
	 * when that file is not loaded.
	 *
	 * @param object $webinar Campaign.
	 * @param int    $num     Slot 1-5.
	 * @return bool
	 */
	private static function mail_cta_slot_identifies_lead( $webinar, $num ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		$num = (int) $num;
		if ( function_exists( 'wi_mail_notif_slot_body_uses_room_link' ) ) {
			return (bool) wi_mail_notif_slot_body_uses_room_link( $webinar, $num );
		}
		$body = isset( $webinar->{"email_notiff_body_{$num}"} ) ? (string) $webinar->{"email_notiff_body_{$num}"} : '';
		if ( '' === $body ) {
			return false;
		}
		if ( false !== strpos( $body, '{WEBINARURL}' ) ) {
			return true;
		}
		return (bool) preg_match( '/\{LINK(?::[^}]*)?\}/', $body );
	}

	/**
	 * Whether a reminder slot is scheduled AFTER the webinar, read through the schedule's
	 * canonical reader — never the raw `email_notiff_offset_dir_N` column.
	 *
	 * F1 (Prüfer 2026-09-12): the raw column is UNSET on most campaigns (measured 99031/99032/
	 * 99044/99048: dir_4/dir_5 unset) while wi_mail_notif_get_offset() correctly defaults slots
	 * 4/5 to 'after'. Reading the raw column with a 'before' fallback made an after-live slot
	 * look ineligible: the link was neither written nor reported missing — a silent success,
	 * exactly what this decision must prevent. The sender schedules through
	 * wi_mail_notif_slot_datetime() → wi_mail_notif_get_offset(), so this mirrors it.
	 *
	 * @param object $webinar Campaign.
	 * @param int    $num     Slot 1-5.
	 * @return bool
	 */
	private static function mail_cta_slot_sends_after_live( $webinar, $num ) {
		$num = (int) $num;
		if ( function_exists( 'wi_mail_notif_get_offset' ) ) {
			$off = wi_mail_notif_get_offset( $webinar, $num );
			return ( isset( $off['dir'] ) && 'after' === $off['dir'] );
		}
		$dir = isset( $webinar->{"email_notiff_offset_dir_{$num}"} ) ? (string) $webinar->{"email_notiff_offset_dir_{$num}"} : '';
		if ( '' === $dir && function_exists( 'wi_mail_notif_offset_defaults' ) ) {
			$defaults = wi_mail_notif_offset_defaults();
			$dir      = isset( $defaults[ $num ]['dir'] ) ? (string) $defaults[ $num ]['dir'] : '';
		}
		return 'after' === $dir;
	}

	/**
	 * Whether a reminder body already carries the given 1-click URL — esc_url-aware.
	 *
	 * F2 (Prüfer 2026-09-12): mail_cta_anchor_html() stores the href as esc_url(), which turns
	 * `&` into `&#038;`, so a plain strpos() against the raw (esc_url_raw) URL misses any URL
	 * with query `&` (UTM — the common case). Comparing both forms keeps writer and reader
	 * (idempotency in apply_mail_cta() AND the read-back check) in agreement.
	 *
	 * @param string $body Reminder body.
	 * @param string $url  Sanitized CTA URL (esc_url_raw form).
	 * @return bool
	 */
	private static function mail_cta_body_has_url( $body, $url ) {
		if ( ! is_string( $body ) || '' === $body || ! is_string( $url ) || '' === $url ) {
			return false;
		}
		if ( false !== strpos( $body, $url ) ) {
			return true;
		}
		$escaped = esc_url( $url );
		return ( '' !== $escaped && $escaped !== $url && false !== strpos( $body, $escaped ) );
	}

	/**
	 * Whether any reminder slot can take the 1-click CTA at all — enabled, sends after live, and
	 * does NOT already identify a registered lead. Mirrors apply_mail_cta()'s eligibility exactly.
	 *
	 * @param object $webinar Campaign.
	 * @return bool
	 */
	private static function mail_cta_has_eligible_slot( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		for ( $num = 1; $num <= 5; $num++ ) {
			$enabled = function_exists( 'wi_mail_notif_slot_is_enabled' ) ? wi_mail_notif_slot_is_enabled( $webinar, $num ) : ( isset( $webinar->{"email_notiff_{$num}"} ) && 'on' === $webinar->{"email_notiff_{$num}"} );
			if ( ! $enabled ) {
				continue;
			}
			// F1 (Prüfer 2026-09-12): canonical direction, same reader as apply_mail_cta().
			if ( ! self::mail_cta_slot_sends_after_live( $webinar, $num ) ) {
				continue;
			}
			if ( ! self::mail_cta_slot_identifies_lead( $webinar, $num ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Map a model-supplied boolean to the live-room CTA "on"/"off" switch value.
	 *
	 * The console stores air_toggle / isAdvaceIframeActive as 'on'/'off' (and
	 * isAdvaceIframeActive historically as '0'/'1' too). Accept any truthful reading.
	 *
	 * @param mixed $v Raw value.
	 * @return string 'on' or 'off'.
	 */
	private static function cta_arg_spec() {
		return array(
			'type'        => 'object',
			'description' => 'The live-room CTA (the offer/sidebar/overlay box in the webinar room) to create or update. THIS is how to create/edit the CTAs you see in the room — not the "commerce" field (that is only the checkout iframe preset). Merges into the existing slot — only the fields you name are changed. To remove the button, set button_text and button_url to "".',
			'properties'  => array(
				'slot'           => array( 'type' => 'integer', 'description' => 'Which CTA slot (1, 2, 3…). OMIT it to add a NEW CTA (it is appended at the end, after the existing slots). If you name a slot that already exists, only THAT slot is updated — all other slots stay untouched.' ),
				'delete'         => array( 'type' => 'boolean', 'description' => 'Remove this CTA slot entirely (delete it).' ),
				'copy_from'      => array( 'type' => 'integer', 'description' => 'Copy an existing CTA slot\'s full content (response, tab, button, position…) into this slot first, then apply any other fields you set on top. E.g. slot:3 + copy_from:2 makes CTA 3 a copy of CTA 2.' ),
				'on'             => array( 'type' => 'boolean', 'description' => 'Show this CTA in the live room (true) or hide it (false).' ),
				'position'       => array( 'type' => 'string', 'enum' => array( 'outer', 'overlay' ), 'description' => '"outer" = sidebar (tab on the right); "overlay" = over the video.' ),
				'tab_text'       => array( 'type' => 'string', 'description' => 'The sidebar tab name for this CTA.' ),
				'response'       => array( 'type' => 'string', 'description' => 'The CTA body — HTML or shortcodes (also accepted under the alias "content", which is what get-webinar returns). For an external booking/checkout page (TidyCal, Calendly, Stripe, …), embed it as an [advanced_iframe src="…"] shortcode, after checking with wi_check_iframe that the page allows embedding.' ),
				'content'        => array( 'type' => 'string', 'description' => 'Alias for "response" (the CTA body). Use whichever name you read back from get-webinar.' ),
				'button_text'    => array( 'type' => 'string', 'description' => 'Button label. Set to "" to remove the button text. Only use a button when the page cannot be embedded as an iFrame (see wi_check_iframe).' ),
				'button_url'     => array( 'type' => 'string', 'description' => 'Button link. Set to "" to remove the button link.' ),
				'button_color'   => array( 'type' => 'string', 'description' => 'Button hex color, e.g. "#6BBA40".' ),
				'iframe'         => array( 'type' => 'boolean', 'description' => 'Render the CTA content in an iFrame (true/false).' ),
				'width'          => array( 'type' => 'string', 'description' => 'Overlay box width, e.g. "60%" or "500px" (overlay only).' ),
				'bg_transparency' => array( 'type' => 'integer', 'description' => 'Overlay background transparency 0-100 (overlay only).' ),
				'alignment'      => array( 'type' => 'string', 'enum' => array( 'flex-start', 'center', 'flex-end' ), 'description' => 'Overlay alignment.' ),
			),
		);
	}

	/**
	 * The "may I replace the offer that is already visible?" switch (#FUND3-honest, #CTA-neu).
	 *
	 * ONE arg spec for the three tools that can write a commerce offer, so the wording cannot
	 * drift. It is the SAME knob the console's "Replace the visible offer" button presses, and
	 * since 2026-09-28 it is ONLY that: the special case. A normal offer write never needs it —
	 * a NEW offer becomes a NEW CTA (on LIVE a free/stock slot, on EVERGREEN a further entry in
	 * the Auto-Webinar CTA list) and our own earlier offer is updated in place. True here means
	 * "the host explicitly said his own visible offer may be replaced": then slot 1 on a LIVE
	 * campaign and the offer box on an EVERGREEN one are taken over. Never set it on the model's
	 * own initiative — the default (false) is the honest behaviour: nothing of the host's is
	 * touched.
	 *
	 * @return string
	 */
	private static function replace_visible_arg_spec() {
		return 'bool — the SPECIAL CASE only, never part of a normal offer write: true only after the HOST explicitly said the offer already standing in the room may be REPLACED (e.g. he answered "yes, replace it"). Without it a new offer gets a NEW CTA (LIVE: a free or stock CTA slot; EVERGREEN: an additional entry in the Auto-Webinar CTA list) and an offer of our own that is already there is updated in place — nothing of the host\'s is touched. TRUE means: take over live CTA slot 1 / the Auto-Webinar offer box even though the host wrote it himself. Same switch as the "Replace the visible offer" button in the console. Read strictly: "no", "false", "off" and "0" all mean NO.';
	}

	/**
	 * Structured arg spec for video_settings (#video-fields, 2026-09-12): every VIDEO/ROOM field
	 * the editor DISPLAYS, addressed by its canonical campaign field name. The short sugar args
	 * (reg_media/ty_media/room_media/video/video_source) stay as they are; this is the complete,
	 * per-field path for the settings they do not cover — raw reg/TY embed code, CTA background
	 * colours, the TY HTML copy, the room source toggles, and the multilingual stream lists.
	 * Because the keys ARE the DB field names, a read-back names the real field.
	 *
	 * @return array
	 */
	private static function video_settings_arg_spec() {
		return array(
			'type'        => 'object',
			'additionalProperties' => false,
			'description' => 'Set individual video/room fields by their real campaign field name (what the media args do not cover). Only passed keys change; an unreadable value returns in video_notices, never as silent success. Keys are grouped: REGISTRATION (lp_cta_type, lp_cta_video_url, lp_cta_video_code, lp_cta_image, lp_cta_bg_color), THANK-YOU (ty_cta_type, ty_cta_video_url, ty_cta_video_code, ty_cta_image, ty_cta_html, ty_cta_bg_color), ROOM (webinar_source_toggle, auto_video_url, auto_video_url2, auto_video_length, auto_video_load, webinar_youtube_url, webinar_iframe_source, webinar_video_type_toggle, webinar_live_video, webinar_live_overlay, webinar_show_videojs_controls, webinar_live_bgcolor, wi_streaming_use_global) and MULTILINGUAL streams (wi_100ms_/wi_embed_/wi_youtube_*_enabled + *_streams; each row: label, is_default, plus one of language_code/hms_role/embed_code/youtube_url). Evergreen-only room fields auto-select their source; exact value forms sit on each property below.',
			'properties'  => array(
				// Registrierung.
				// "video_and_animation" (Tobias 2026-09-30): the third state — video on top, the built-in
				// animation below. The value's ONE home is wi_cta_type_is_video_and_animation() in
				// inc/wi-reg-hero.php; this enum must carry the same literal (tests/wi-cta-video-and-animation-check.php
				// pins it there).
				'lp_cta_type'                      => array( 'type' => 'string', 'enum' => array( 'video', 'image', 'hero_animation', 'video_and_animation' ), 'description' => 'Registration CTA type. "hero_animation" = the built-in registration animation is the CTA (no video). "video_and_animation" = video first, the animation below it (both at once; needs a video).' ),
				'lp_cta_video_url'                 => array( 'type' => 'string', 'description' => 'Registration CTA video URL (MP4 or YouTube link).' ),
				'lp_cta_video_code'                => array( 'type' => 'string', 'description' => 'Registration CTA video embed/iframe code (YouTube, Vimeo, …).' ),
				'lp_cta_image'                     => array( 'type' => 'string', 'description' => 'Registration CTA image URL.' ),
				'lp_cta_bg_color'                  => array( 'type' => 'string', 'description' => 'Registration CTA area background colour: a hex value (e.g. "#000000"), "transparent" (the default), or empty to clear.' ),
				// Danke.
				'ty_cta_type'                      => array( 'type' => 'string', 'enum' => array( 'html', 'video', 'image' ), 'description' => 'Thank-you CTA type.' ),
				'ty_cta_video_url'                 => array( 'type' => 'string', 'description' => 'Thank-you CTA video URL (MP4).' ),
				'ty_cta_video_code'                => array( 'type' => 'string', 'description' => 'Thank-you CTA video embed/iframe code.' ),
				'ty_cta_image'                     => array( 'type' => 'string', 'description' => 'Thank-you CTA image URL.' ),
				'ty_cta_html'                      => array( 'type' => 'string', 'description' => 'Thank-you CTA HTML copy.' ),
				'ty_cta_bg_color'                  => array( 'type' => 'string', 'description' => 'Thank-you CTA area background colour: hex, "transparent" (the default), or empty to clear.' ),
				// Raum.
				'webinar_source_toggle'            => array( 'type' => 'string', 'enum' => array( 'default', 'youtube', 'iframe' ), 'description' => 'Evergreen room video source: default (MP4/WEBM) | youtube | iframe. Setting auto_video_url / webinar_youtube_url / webinar_iframe_source selects the matching source automatically; an explicit value here wins.' ),
				'auto_video_url'                   => array( 'type' => 'string', 'description' => 'Evergreen room video URL (MP4). Renders only on an evergreen campaign; setting it selects the default source.' ),
				'auto_video_url2'                  => array( 'type' => 'string', 'description' => 'Evergreen room backup video URL (WEBM).' ),
				'auto_video_length'                => array( 'type' => 'integer', 'description' => 'Evergreen video length in minutes.' ),
				'auto_video_load'                  => array( 'type' => 'string', 'description' => 'Loading text shown above the video while it loads.' ),
				'webinar_youtube_url'              => array( 'type' => 'string', 'description' => 'YouTube URL, used by BOTH formats: the live room\'s YouTube source (webinar_video_type_toggle "youtube") and the evergreen YouTube source. Not evergreen-only.' ),
				'webinar_iframe_source'            => array( 'type' => 'string', 'description' => 'Iframe/embed code for the evergreen room\'s "Embedded" source (shortcodes allowed). EVERGREEN only; setting it selects webinar_source_toggle="iframe". Note: an arbitrary iframe is not position-tracked, so evergreen CTAs may not fire — that is why room_media refuses it.' ),
				'webinar_video_type_toggle'        => array( 'type' => 'string', 'enum' => array( 'iframe', 'youtube' ), 'description' => 'Live-room video source type.' ),
				'webinar_live_video'               => array( 'type' => 'string', 'description' => 'Live-room video embed code.' ),
				'webinar_live_overlay'             => array( 'type' => 'string', 'enum' => array( '0', '1' ), 'description' => 'Block clicks on the player controls: 1 = block, 0 = allow.' ),
				'webinar_show_videojs_controls'    => array( 'type' => 'string', 'enum' => array( '0', '1' ), 'description' => 'Show video player controls: 1 = show, 0 = hide.' ),
				'webinar_live_bgcolor'             => array( 'type' => 'string', 'description' => 'Background colour of the area around the video: hex, "transparent", or empty to clear.' ),
				'wi_streaming_use_global'          => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Only "no" is writable here (use this campaign\'s own settings). "yes" is refused: it rewrites the install-wide streaming profile for every webinar, so it belongs on the streaming settings page.' ),
				// Mehrsprachige Streams.
				'wi_100ms_multilingual_enabled'    => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Enable the 100ms language rooms.' ),
				'wi_100ms_language_streams'        => array(
					'type'        => 'array',
					'description' => '100ms language rooms (one per language).',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'label'         => array( 'type' => 'string', 'description' => 'Room label, e.g. "Deutsch".' ),
							'language_code' => array( 'type' => 'string', 'description' => 'Language code, e.g. "de".' ),
							'hms_role'      => array( 'type' => 'string', 'description' => 'Optional template role, e.g. "viewer-deutsch".' ),
							'is_default'    => array( 'type' => 'boolean', 'description' => 'Mark this room as the default.' ),
						),
					),
				),
				'wi_embed_multilingual_enabled'    => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Enable the embed language switcher.' ),
				'wi_embed_language_streams'        => array(
					'type'        => 'array',
					'description' => 'Embed language streams (one iframe embed code per language). Only applied while webinar_video_type_toggle is "iframe"; otherwise left untouched and reported in video_notices.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'label'         => array( 'type' => 'string', 'description' => 'Button label, e.g. "Deutsch".' ),
							'language_code' => array( 'type' => 'string', 'description' => 'Optional language code.' ),
							'embed_code'    => array( 'type' => 'string', 'description' => 'Iframe embed code for this language.' ),
							'is_default'    => array( 'type' => 'boolean', 'description' => 'Mark this stream as the default.' ),
						),
					),
				),
				'wi_youtube_multilingual_enabled'  => array( 'type' => 'string', 'enum' => array( 'yes', 'no' ), 'description' => 'Enable the YouTube room switcher.' ),
				'wi_youtube_streams'               => array(
					'type'        => 'array',
					'description' => 'YouTube language rooms (one URL per language). Only applied while webinar_video_type_toggle is "youtube"; otherwise left untouched and reported in video_notices.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'label'       => array( 'type' => 'string', 'description' => 'Button label, e.g. "Deutsch".' ),
							'youtube_url' => array( 'type' => 'string', 'description' => 'YouTube video URL.' ),
							'is_default'  => array( 'type' => 'boolean', 'description' => 'Mark this stream as the default.' ),
						),
					),
				),
			),
		);
	}

	/**
	 * The field names of ONE evergreen/Auto CTA — shared by the Main CTA and every additional
	 * slot. These ARE the editor's own field names (UI/app/tab2.php), so the DB keys and the
	 * settings vocabulary are the same thing and a read-back names the real field. One list,
	 * one sanitizer per field class — nothing here is a second truth.
	 *
	 * @return string[]
	 */
	private static function cta_settings_main_keys() {
		return array(
			'auto_action',
			'auto_action_time',
			'auto_action_time_end',
			'auto_action_copy',
			'auto_action_btn_copy',
			'auto_action_url',
			'replay_order_color',
			'cta_position',
			'cta_alignment',
			'cta_iframe',
			'cta_iframe_sc',
			'auto_action_max_width',
			'auto_action_transparency',
		);
	}

	/**
	 * The nested JSON schema for the evergreen/Auto CTA fields, shared by cta_settings itself
	 * and by each entry of its "additional" list — so the Main CTA and a Zusatz-CTA accept
	 * exactly the same keys (one vocabulary, not two).
	 *
	 * @return array
	 */
	private static function cta_settings_main_properties() {
		return array(
			'auto_action'              => array( 'type' => 'string', 'enum' => array( 'time', 'start' ), 'description' => 'When the CTA appears: "time" = at auto_action_time in the video; "start" = from the beginning (permanent).' ),
			'auto_action_time'         => array( 'type' => 'string', 'description' => 'Reveal time as MM:SS (e.g. "20:00" = after 20 minutes). This is the same field the "cta_timing" arg writes.' ),
			'auto_action_time_end'     => array( 'type' => 'string', 'description' => 'Hide time as MM:SS (e.g. "25:00"). Empty = no end (it stays until the video ends).' ),
			'auto_action_copy'         => array( 'type' => 'string', 'description' => 'CTA headline/body — HTML or shortcodes (e.g. an [advanced_iframe …] checkout embed).' ),
			'auto_action_btn_copy'     => array( 'type' => 'string', 'description' => 'Button label. Empty means the CTA shows no button.' ),
			'auto_action_url'          => array( 'type' => 'string', 'description' => 'Button link. May carry WI merge tokens ({EMAIL}, {FIRSTNAME}, …). Empty removes the button.' ),
			'replay_order_color'       => array( 'type' => 'string', 'description' => 'Button colour as hex, e.g. "#6BBA40".' ),
			'cta_position'             => array( 'type' => 'string', 'enum' => array( 'outer', 'overlay' ), 'description' => '"outer" = sidebar/tab; "overlay" = over the video.' ),
			'cta_alignment'            => array( 'type' => 'string', 'enum' => array( 'Left', 'Center', 'Right' ), 'description' => 'Alignment of the overlay CTA (only used when cta_position is "overlay").' ),
			'cta_iframe'               => array( 'type' => 'string', 'enum' => array( 'no', 'yes' ), 'description' => 'Render the CTA content in an iFrame via the Advanced iFrame plugin.' ),
			'cta_iframe_sc'            => array( 'type' => 'string', 'description' => 'The Advanced iFrame shortcode used when cta_iframe is "yes", e.g. [advanced_iframe width="100%" height="100%"].' ),
			'auto_action_max_width'    => array( 'type' => 'string', 'description' => 'Maximum width of the CTA section, e.g. "500px" or "60%" (a bare number is read as px). Empty or "0" = default width.' ),
			'auto_action_transparency' => array( 'type' => 'integer', 'description' => 'Background transparency 0-100 for the overlay CTA (100 = fully transparent).' ),
		);
	}

	/**
	 * Structured arg spec for cta_settings (#cta-fields, 2026-09-12): every CTA field the
	 * editor DISPLAYS in the evergreen "Auto Webinar Actions" block, addressed by its real
	 * campaign field name — the Main CTA directly, the additional CTAs through "additional".
	 * The live-room CTA is the SEPARATE "cta" arg; this is the Evergreen side, plus the
	 * read/write vocabulary for it.
	 *
	 * @return array
	 */
	private static function cta_settings_arg_spec() {
		return array(
			'type'        => 'object',
			'additionalProperties' => false,
			'description' => 'Set the EVERGREEN/Auto webinar CTA fields (the "Auto Webinar Actions" block — the offer box a participant sees in the automated webinar room). Keys ARE the real campaign field names, so only the keys you pass change and a read-back names the field. The live-room CTA is the separate "cta" field, not this one. THE MAIN CTA takes the fields directly (e.g. {"auto_action_btn_copy":"Sichere dir deinen Platz"}). ADDITIONAL CTAs (Zusatz-CTAs) go in "additional": to APPEND a new one, OMIT the slot — [{"copy_from":0,"auto_action_time":"30:00","auto_action_btn_copy":"…"}]; to UPDATE an existing one, name its slot in the list as it stands now (1 = the first Zusatz-CTA after the Main CTA); delete:true with a slot removes it. copy_from 0 = seed from the Main CTA first (1.. = from an additional CTA). auto_action_time is the same field the "cta_timing" arg writes.',
			'properties'  => array_merge(
				self::cta_settings_main_properties(),
				array(
					'additional' => array(
						'type'        => 'array',
						'description' => 'The additional CTAs (Zusatz-CTAs) after the Main CTA, in order.',
						'items'       => array(
							'type'       => 'object',
							'properties' => array_merge(
								array(
									'slot'      => array( 'type' => 'integer', 'description' => 'Which additional CTA (1 = the first after the Main CTA). Omit to append a new one at the end.' ),
									'copy_from' => array( 'type' => 'integer', 'description' => 'Copy an existing CTA into this slot first: 0 = the Main CTA, 1.. = an additional CTA.' ),
									'delete'    => array( 'type' => 'boolean', 'description' => 'Remove this additional CTA entirely.' ),
								),
								self::cta_settings_main_properties()
							),
						),
					),
				)
			),
		);
	}

	/**
	 * Structured arg spec for schedule_settings (#schedule-fields, 2026-09-12): every EVERGREEN
	 * schedule field the editor DISPLAYS in the Registration → "Auto Webinar Dates & Times"
	 * block, addressed by its real campaign field name. The friendly "schedule" arg stays as it
	 * is (instant access + the three weekday/time blocks); this is the complete per-field path
	 * for the schedule MODES (customized/fixed/delayed), the day offset/limit, both blacklists,
	 * the fixed/delayed date-time-timezone fields and the Powerup "additional times". Because
	 * the keys ARE the DB field names, a read-back names the real field — one truth, no second
	 * vocabulary.
	 *
	 * @return array
	 */
	private static function schedule_settings_arg_spec() {
		return array(
			'type'        => 'object',
			'additionalProperties' => false,
			'description' => 'EVERGREEN only: set individual Auto-Webinar schedule fields by their real campaign field name (Registration → "Auto Webinar Dates & Times"). Keys ARE the DB field names, so a read-back names the field. Only the keys you pass change; an unknown key or an unreadable value refuses the WHOLE map (nothing is written) and comes back as a clear error, never as a silent success. REFUSED on a live campaign — a live webinar has one real start date, not a schedule. The weekday/time BLOCKS 1-3 and instant access stay on the "schedule" field; this is the modes/offsets/blacklists/fixed/delayed side.',
			'properties'  => array(
				'lp_schedule_type'          => array( 'type' => 'string', 'enum' => array( 'customized', 'fixed', 'delayed' ), 'description' => 'Which schedule mode is active: "customized" (weekday patterns + times, the "schedule" blocks), "fixed" (one fixed date/time: auto_date_fixed + auto_time_fixed) or "delayed" (N days after the visitor arrives: delayed_day_offset + auto_time_delayed).' ),
				'auto_day_offset'           => array( 'type' => 'integer', 'description' => 'Customized mode: delay the first offered registration date by N days (0 = none).' ),
				'auto_day_limit'            => array( 'type' => 'integer', 'description' => 'Customized mode: how many days of slots are offered (1-7, default 7).' ),
				'auto_blacklisted_dates'    => array( 'type' => 'string', 'description' => 'Customized mode: dates that must NEVER be offered, written as "Y-m-d, Y-m-d" (e.g. "2026-12-25, 2027-01-01"). Empty clears it.' ),
				'auto_timezone_type'        => array( 'type' => 'string', 'enum' => array( 'user_specific', 'fixed' ), 'description' => 'Customized mode: "user_specific" (each visitor\'s own timezone) or "fixed" (use auto_timezone_custom).' ),
				'auto_timezone_custom'      => array( 'type' => 'string', 'description' => 'IANA timezone id used when auto_timezone_type is "fixed" (e.g. "Europe/Berlin"). Empty clears it.' ),
				'auto_date_fixed'           => array( 'type' => 'string', 'description' => 'Fixed mode: the one fixed date as "Y-m-d" (e.g. "2026-10-01"). Empty clears it.' ),
				'auto_time_fixed'           => array( 'type' => 'string', 'description' => 'Fixed mode: the one fixed start time as "H:i" (e.g. "18:00"). Empty or "no" clears it.' ),
				'auto_timezone_fixed'       => array( 'type' => 'string', 'description' => 'Fixed mode: IANA timezone id (e.g. "Europe/Berlin"). Empty clears it.' ),
				'delayed_day_offset'        => array( 'type' => 'integer', 'description' => 'Delayed mode: how many days after the visitor arrives the webinar becomes available.' ),
				'auto_time_delayed'         => array( 'type' => 'string', 'description' => 'Delayed mode: start time as "H:i" (e.g. "18:00"). Empty or "no" clears it.' ),
				'delayed_timezone_type'     => array( 'type' => 'string', 'enum' => array( 'fixed', 'user_specific' ), 'description' => 'Delayed mode: "fixed" (use auto_timezone_delayed) or "user_specific" (each visitor\'s own timezone).' ),
				'auto_timezone_delayed'     => array( 'type' => 'string', 'description' => 'IANA timezone id used when delayed_timezone_type is "fixed". Empty clears it.' ),
				'delayed_blacklisted_dates' => array( 'type' => 'string', 'description' => 'Delayed mode: dates that must never be offered, as "Y-m-d, Y-m-d". Empty clears it.' ),
				'multiple__auto_time'       => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Powerup "additional times": extra start times as "H:i", row-parallel to multiple__auto_weekdays. An empty entry or "no" disables that row.' ),
				'multiple__auto_weekdays'   => array( 'type' => 'array', 'items' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ), 'description' => 'Powerup "additional times": weekday list per extra time (same index as multiple__auto_time), e.g. [["mon","wed"]]. Weekday names accepted in EN/DE, long or short.' ),
			),
		);
	}

	/**
	 * #tier2-fields (2026-09-12): the structured arg spec for one Tier-2 editor-field group.
	 * The registry, the per-field types and the read-back live in WI_Tier2_Settings (ONE
	 * truth, loaded before this kernel) — this is only the kernel-side handle the tool
	 * definitions use, so a group's schema and its writer can never drift apart.
	 *
	 * @param string $arg Group argument name.
	 * @return array
	 */
	private static function tier2_arg_spec( $arg ) {
		if ( class_exists( 'WI_Tier2_Settings' ) ) {
			return WI_Tier2_Settings::arg_spec( $arg );
		}
		return array( 'type' => 'object', 'description' => '', 'properties' => array() );
	}

	/**
	 * #ty-felder (Tobias 2026-09-15): Kernel-side EXTRA fields for the Tier-2 editor groups the
	 * WI_Tier2_Settings registry does not cover — the thank-you page copy (tab4, the hidden
	 * HC-Danke fields), the "replay closed" text (tab5) and the webinar info block (tab2, the
	 * "Show all settings" HC-Video-Info fields). The registry (wi-tier2-settings.php) stays the
	 * base truth for its own fields; these EXTEND it on the agent surface only, so the agent can
	 * read/write fields the GB UI hides (wi_settings_is_hidden). Same storage: the campaign
	 * option object, written through the kernel's own persist-and-verify path — never a second
	 * data store. Each entry is field => [rule, description]; rule is a sanitizer token
	 * ('text:N', 'safe_html:N', 'url', 'enum:...').
	 *
	 * @return array<string, array<string, array{rule:string, desc:string}>>
	 */
	private static function tier2_group_extras() {
		return array(
			// #ty-felder (Tobias 2026-09-15)
			'ty_settings' => array(
				'ty_webinar_headline'    => array( 'rule' => 'text:2000', 'desc' => 'Webinar URL title copy above the webinar URL field on the thank-you page (tab4).' ),
				'ty_webinar_subheadline' => array( 'rule' => 'text:2000', 'desc' => 'Webinar URL sub-title copy under the webinar URL field (tab4).' ),
				'ty_webinar_url'         => array( 'rule' => 'enum:we|custom', 'desc' => 'Webinar URL on the thank-you page: "we" (WebinarIgnition URL) or "custom".' ),
				'ty_werbinar_custom_url' => array( 'rule' => 'url_http', 'desc' => 'Custom webinar URL on the thank-you page (when ty_webinar_url is "custom").' ),
				'ty_ticket_webinar'      => array( 'rule' => 'text:2000', 'desc' => 'Webinar ticket line: the "Webinar" text (tab4, for translating).' ),
				'ty_ticket_host'         => array( 'rule' => 'text:2000', 'desc' => 'Webinar ticket line: the "Host" text (tab4, for translating).' ),
				'ty_ticket_date_option'  => array( 'rule' => 'enum:webinar|custom', 'desc' => 'Webinar ticket date title: "webinar" (use the webinar settings) or "custom".' ),
				'ty_ticket_date'         => array( 'rule' => 'text:2000', 'desc' => 'Webinar ticket date line: the "Date" text (tab4, for translating).' ),
				'ty_ticket_time'         => array( 'rule' => 'text:2000', 'desc' => 'Webinar ticket time line: the "Time" text (tab4, for translating).' ),
				'ty_add_to_calendar_option' => array( 'rule' => 'enum:enable|disable', 'desc' => 'Show the "Add to Calendar" block on the thank-you page: "enable" or "disable" (tab4).' ),
				'ty_calendar_headline'   => array( 'rule' => 'text:2000', 'desc' => 'Headline of the "Add to Calendar" block (tab4).' ),
				'ty_calendar_html'       => array( 'rule' => 'safe_html:20000', 'desc' => 'HTML copy of the "Add to Calendar" block (tab4).' ),
				// #ty-felder (Tobias 2026-10-05): the thank-you message area under the video (the
				// "Looking Forward To Seeing You" box, inc/lp/partials/thank_you_page/ty_message_area.php).
				// This line is NOT a participant label (a label override would only hit the English
				// source, not the freshly translated partial) — it is this campaign field. Empty shows
				// the default. Same storage as the video_settings path, only the write door differs.
				'ty_cta_html'            => array( 'rule' => 'safe_html:20000', 'desc' => 'Thank-you message area HTML (the \'Looking Forward To Seeing You\' box). Empty shows the default.' ),
				'ty_calendar_google'     => array( 'rule' => 'text:2000', 'desc' => 'Google Calendar button label (tab4).' ),
				'ty_calendar_ical'       => array( 'rule' => 'text:2000', 'desc' => 'iCal/Outlook button label (tab4).' ),
				'tycd_countdown'         => array( 'rule' => 'text:2000', 'desc' => 'Countdown headline copy, e.g. "Webinar Starts In:" (tab4).' ),
				'tycd_progress'          => array( 'rule' => 'text:2000', 'desc' => '"View Webinar" button copy when the countdown reaches zero (tab4).' ),
				'tycd_years'             => array( 'rule' => 'text:200', 'desc' => 'Countdown compact label for years (tab4, for translating).' ),
				'tycd_months'            => array( 'rule' => 'text:200', 'desc' => 'Countdown compact label for months (tab4, for translating).' ),
				'tycd_weeks'             => array( 'rule' => 'text:200', 'desc' => 'Countdown compact label for weeks (tab4, for translating).' ),
				'tycd_days'              => array( 'rule' => 'text:200', 'desc' => 'Countdown compact label for days (tab4, for translating).' ),
			),
			// #replay-closed (Tobias 2026-09-15): live-rendered on the closed / time-over /
			// unsubscribed pages (inc/lp/closed.php, timeover.php, unsubscribed.php).
			'replay_settings' => array(
				'replay_closed' => array( 'rule' => 'text:5000', 'desc' => 'Text when the webinar/replay is closed (closed page, tab5).' ),
			),
			// #ty-felder / show-all-settings (Tobias 2026-09-15): the tab2 "Webinar Info Copy"
			// block, rendered in the room and on the replay page (webinar-info.php partials) —
			// hidden on GB campaigns by wi_settings_is_hidden(), writable here for the agent.
			'webinar_info_settings' => array(
				'webinar_info_block'       => array( 'rule' => 'enum:default|custom', 'desc' => 'Webinar info block copy: "default" or "custom" (tab2).' ),
				'webinar_info_block_title' => array( 'rule' => 'text:2000', 'desc' => 'Title of the webinar info block ("About this session"), shown in the room and on the replay page (tab2).' ),
				'webinar_info_block_host'  => array( 'rule' => 'text:2000', 'desc' => '"Your host" label of the webinar info block (tab2).' ),
				'webinar_info_block_desc'  => array( 'rule' => 'text:2000', 'desc' => '"What you will take away" description label of the webinar info block (tab2).' ),
			),
		);
	}

	/**
	 * The JSON-schema property for ONE extra field, merged into the group's arg spec so the
	 * model/MCP sees the field and the value gate accepts it.
	 *
	 * @param string              $key  Field name.
	 * @param array{rule:string,desc:string} $meta Extra-field meta.
	 * @return array
	 */
	private static function tier2_extra_property( $key, $meta ) {
		$prop = array( 'description' => $meta['desc'] );
		if ( 0 === strpos( $meta['rule'], 'enum:' ) ) {
			$prop['type'] = 'string';
			$prop['enum'] = explode( '|', substr( $meta['rule'], 5 ) );
		} elseif ( 0 === strpos( $meta['rule'], 'int:' ) ) {
			$prop['type'] = 'integer';
		} else {
			$prop['type'] = 'string';
		}
		return $prop;
	}

	/**
	 * The arg spec of a Tier-2 group INCLUDING the kernel-side extras (#ty-felder). Used as the
	 * group whitelist in wi_configure_webinar / wi_improve_webinar, so the schema the model sees
	 * lists both the registry fields and the extended ones.
	 *
	 * @param string $arg Group argument name.
	 * @return array
	 */
	private static function tier2_merged_arg_spec( $arg ) {
		$base = self::tier2_arg_spec( $arg );
		if ( ! isset( $base['properties'] ) || ! is_array( $base['properties'] ) ) {
			$base['properties'] = array();
		}
		$extras = self::tier2_group_extras();
		if ( isset( $extras[ $arg ] ) ) {
			foreach ( $extras[ $arg ] as $key => $meta ) {
				$base['properties'][ $key ] = self::tier2_extra_property( $key, $meta );
			}
		}
		return $base;
	}

	/**
	 * Sanitize ONE extra field value for storage (the registry's own sanitizer is private; the
	 * value gate has already validated the shape, this is the storage-side clean).
	 *
	 * @param string $rule sanitizer token.
	 * @param mixed  $raw  Raw value.
	 * @return array{ok:bool,value?:mixed,expected?:string}
	 */
	private static function tier2_extra_sanitize( $rule, $raw ) {
		if ( 0 === strpos( $rule, 'enum:' ) ) {
			$candidate = strtolower( trim( (string) $raw ) );
			$allowed   = explode( '|', substr( $rule, 5 ) );
			if ( in_array( $candidate, $allowed, true ) ) {
				return array( 'ok' => true, 'value' => $candidate );
			}
			return array( 'ok' => false, 'expected' => 'expected one of: ' . implode( ', ', $allowed ) );
		}
		if ( 0 === strpos( $rule, 'safe_html:' ) ) {
			return array( 'ok' => true, 'value' => wp_kses_post( (string) $raw ) );
		}
		if ( 'url' === $rule || 'url_http' === $rule ) {
			$url = esc_url_raw( trim( (string) $raw ) );
			return array( 'ok' => true, 'value' => ( '' === $url && '' !== trim( (string) $raw ) ) ? $raw : $url );
		}
		return array( 'ok' => true, 'value' => sanitize_text_field( (string) $raw ) );
	}

	/**
	 * Read one extended Tier-2 group back from a campaign object (the extra fields only, in the
	 * same map shape the writer used).
	 *
	 * @param object $data Campaign object.
	 * @param string $arg  Group argument name.
	 * @return array<string,mixed>
	 */
	private static function tier2_group_extra_readback( $data, $arg ) {
		$extras = self::tier2_group_extras();
		if ( ! isset( $extras[ $arg ] ) || ! is_object( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( $extras[ $arg ] ) as $key ) {
			$out[ $key ] = isset( $data->{$key} ) ? $data->{$key} : null;
		}
		return $out;
	}

	/**
	 * Apply the kernel-side extra fields of the passed Tier-2 groups to the campaign object.
	 * Returns which extra keys were stripped (so the registry writer never sees them), the
	 * changed fields, the attempted groups and per-group read-backs. Validates everything of a
	 * group before the first write of that group.
	 *
	 * @param object              $data      Campaign object (mutated on success).
	 * @param array<string,mixed> $args      Full tool args.
	 * @param string              $type_hint 'live'|'evergreen'|'' (accepted, extras are copy).
	 * @param array               $extras    self::tier2_group_extras().
	 * @return array{error:array|null,changed:string[],attempted:string[],results:array<string,mixed>,stripped:array<string,string[]>}
	 */
	private static function apply_tier2_group_extras( $data, $args, $type_hint, $extras ) {
		$out = array(
			'error'     => null,
			'changed'   => array(),
			'attempted' => array(),
			'results'   => array(),
			'stripped'  => array(),
		);
		if ( ! is_object( $data ) ) {
			return $out;
		}
		foreach ( $extras as $arg => $fields ) {
			if ( ! isset( $args[ $arg ] ) || ! is_array( $args[ $arg ] ) || empty( $args[ $arg ] ) ) {
				continue;
			}
			$extra_keys = array_keys( $fields );
			$extra_map  = array();
			foreach ( $args[ $arg ] as $k => $v ) {
				if ( in_array( (string) $k, $extra_keys, true ) ) {
					$extra_map[ (string) $k ] = $v;
				}
			}
			if ( empty( $extra_map ) ) {
				continue;
			}
			$out['stripped'][ $arg ] = array_keys( $extra_map );
			$clean                   = array();
			foreach ( $extra_map as $key => $raw ) {
				$san = self::tier2_extra_sanitize( $fields[ $key ]['rule'], $raw );
				if ( empty( $san['ok'] ) ) {
					$out['error'] = self::error( sprintf( '"%s": %s', $key, $san['expected'] ), 'invalid_value' );
					return $out;
				}
				$clean[ $key ] = $san['value'];
			}
			$inner = array();
			foreach ( $clean as $key => $value ) {
				$before = isset( $data->{$key} ) ? $data->{$key} : null;
				$same   = ( is_array( $before ) || is_object( $before ) )
					? ( wp_json_encode( $before ) === wp_json_encode( $value ) )
					: ( (string) $before === (string) $value );
				if ( ! $same ) {
					$data->{$key} = $value;
					$inner[]      = $key;
				}
			}
			$out['attempted'][]           = $arg;
			$out['changed']               = array_merge( $out['changed'], $inner );
			$out['results'][ $arg ]       = self::tier2_group_extra_readback( $data, $arg );
		}
		return $out;
	}

	/**
	 * #tier3-fields (2026-09-12): the structured arg spec for one Tier-3 editor-field group or
	 * member list. The registry, the per-field types and the read-back live in WI_Tier3_Settings
	 * (ONE truth, loaded before this kernel) — this is only the kernel-side handle the tool
	 * definitions use, so a group's schema and its writer can never drift apart.
	 *
	 * @param string $arg Group argument name.
	 * @return array
	 */
	private static function tier3_arg_spec( $arg ) {
		if ( class_exists( 'WI_Tier3_Settings' ) ) {
			return WI_Tier3_Settings::arg_spec( $arg );
		}
		return array( 'type' => 'object', 'description' => '', 'properties' => array() );
	}

	/**
	 * Structured arg spec for mail_edits — the email text + timing edit interface.
	 *
	 * @return array
	 */
	private static function mail_edits_arg_spec() {
		return array(
			'type'        => 'array',
			'description' => 'Edit the email texts and their timing. Each entry changes ONE field of ONE email: the confirmation email (slot "signup") or a reminder/follow-up email (slot 1-5). Use wi_get_emails to read the current texts and timings first.',
			'items'       => array(
				'type'        => 'object',
				'description' => 'One email change.',
				'properties'  => array(
					'slot'   => array( 'type' => 'string', 'enum' => array( 'signup', '1', '2', '3', '4', '5' ), 'description' => 'Which email: "signup" = the confirmation email; 1-5 = the reminder/follow-up emails.' ),
					'field'  => array( 'type' => 'string', 'enum' => array( 'subject', 'body', 'heading', 'preview', 'enabled', 'offset', 'schedule_mode', 'fixed' ), 'description' => 'What to change: subject, body, heading, preview (the inbox preview line), enabled (switch THIS email on/off — signup writes email_signup, slots write email_notiff_1..5), offset (relative timing), schedule_mode (offset vs manual), or fixed (a specific date and time).' ),
					'value'  => array( 'type' => 'string', 'description' => 'New text for subject/body/heading/preview (used with those fields). For field "enabled" use 1/on/yes to switch the email ON and 0/off/no to switch it OFF.' ),
					'offset' => array(
						'type'        => 'object',
						'description' => 'New timing (used with field offset).',
						'properties'  => array(
							'value' => array( 'type' => 'integer', 'description' => 'How many units, e.g. 1 or 7.' ),
							'unit'  => array( 'type' => 'string', 'enum' => array( 'min', 'hour', 'day' ), 'description' => 'minute, hour or day.' ),
							'dir'   => array( 'type' => 'string', 'enum' => array( 'before', 'after', 'at' ), 'description' => 'before the start, after the start, or at the start.' ),
						),
					),
					'fixed'  => array(
						'type'        => 'object',
						'description' => 'A specific send date and time (used with field fixed). Implies schedule_mode "manual". Both are in the webinar timezone.',
						'properties'  => array(
							'date' => array( 'type' => 'string', 'description' => 'Date in ISO format "Y-m-d", e.g. 2026-09-14.' ),
							'time' => array( 'type' => 'string', 'description' => 'Time in "H:i", e.g. 08:55.' ),
						),
					),
				),
			),
		);
	}

	/**
	 * License wall for a feature the current plan cannot do. Returns a clear "needs X licence"
	 * response with the upgrade link to the host's own site — the same shape the AI reads for any
	 * other refusal, so it can tell the host plainly instead of silently downgrading.
	 *
	 * @param string $feature Plan-matrix column (e.g. 'multi_cta', 'hms_available', 'export_leads').
	 * @param string $label   Human label of the feature (e.g. 'Multiple live CTAs').
	 * @return array License-required error.
	 */
	private static function license_required_error( $feature, $label ) {
		$matrix       = function_exists( 'wi_plan_matrix' ) ? wi_plan_matrix() : array();
		$target       = function_exists( 'wi_plan_upgrade_target' ) ? wi_plan_upgrade_target( $feature ) : '';
		$target_label = ( '' !== $target && isset( $matrix[ $target ]['label'] ) ) ? (string) $matrix[ $target ]['label'] : __( 'paid', 'webinar-ignition' );
		$upgrade_url  = function_exists( 'wi_plan_upgrade_url' ) ? wi_plan_upgrade_url( $feature ) : '';
		if ( '' === $upgrade_url ) {
			$upgrade_url = admin_url( 'admin.php?page=webinarignition-dashboard-pricing' );
		}
		return array(
			'ok'            => false,
			'error'         => sprintf(
				/* translators: 1: feature label, 2: plan name. */
				__( '%1$s needs the %2$s licence — the current licence does not include it. Upgrade on your own site to unlock it, then try again.', 'webinar-ignition' ),
				$label,
				$target_label
			),
			'code'          => 'license_required',
			'required_plan' => $target_label,
			'feature'       => $feature,
			'upgrade_url'   => $upgrade_url,
		);
	}

	/**
	 * Generic plan-feature gate: refuse a request for a feature the current plan lacks.
	 * Returns the license error (with upgrade link), or null when allowed.
	 *
	 * @param string $feature Plan-matrix column (e.g. 'webhooks', 'export_leads').
	 * @param string $label   Human label of the feature.
	 * @return array|null
	 */
	private static function guard_plan_feature( $feature, $label ) {
		if ( function_exists( 'wi_plan_can' ) && ! wi_plan_can( $feature ) ) {
			return self::license_required_error( $feature, $label );
		}
		return null;
	}

	/**
	 * Webhook gate: premium code AND a plan that includes webhooks. Distinguishes the free
	 * version (no Webhooks tab at all) from a premium install whose license lapsed/downgraded —
	 * the latter gets the upgrade link, not a raw "premium only" refusal.
	 *
	 * @return array|null License/refusal error, or null when allowed.
	 */
	private static function guard_webhooks() {
		if ( ! self::webhooks_ui_available() ) {
			return self::refuse( 'webhooks', 'Webhooks are a Premium feature on this install — there is no Webhooks tab to write to.', 'premium_only' );
		}
		return self::guard_plan_feature( 'webhooks', __( 'Webhooks', 'webinar-ignition' ) );
	}

	/**
	 * 100ms license gate: refuse a request to switch onto the 100ms live room when the site's
	 * plan does not include it (free or downgraded/expired premium). Returns the license error,
	 * or null when the request is allowed.
	 *
	 * @param string $video Requested video choice.
	 * @return array|null
	 */
	private static function guard_100ms_license( $video ) {
		if ( '100ms' === $video && function_exists( 'wi_agent_site_can_use_100ms' ) && ! wi_agent_site_can_use_100ms() ) {
			return self::license_required_error( 'hms_available', __( 'The 100ms live room', 'webinar-ignition' ) );
		}
		return null;
	}

	/**
	 * FIX-RUNDE E2E (Tobias 2026-09-14, Datenverlust): wuerde ein Raum-/Video-Write die AKTIVE
	 * 100ms-Verbindung dieser Kampagne still deaktivieren?
	 *
	 * true, wenn die Kampagne gerade auf 100ms laeuft (video_integration = '100_ms_integration')
	 * UND ein echter 100ms-Raum aufgesetzt ist (Join-Codes / Room / live-join-ready). Genau diesen
	 * Zustand schuetzt der Kern: ein Wechsel zu YouTube/Embed/MP4 wuerde ihn still verlieren,
	 * deshalb verlangen tool_configure_webinar / tool_improve_webinar davor ein explizites
	 * video_switch_confirm:true (der Mini-Agent fragt den Host dann vorher, nie still). Eine
	 * 100ms-Markierung OHNE echte Verbindung (leere Keys, kein Raum, kein Code) ist kein
	 * Datenverlust und loest den Guard nicht aus — dort bleibt der Wechsel normal moeglich.
	 *
	 * @param object $webinar Kampagnen-Objekt.
	 * @return bool
	 */
	private static function video_switch_drops_active_100ms( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		if ( (string) ( isset( $webinar->video_integration ) ? $webinar->video_integration : '' ) !== '100_ms_integration' ) {
			return false;
		}
		if ( function_exists( 'wi_100ms_live_join_ready' ) && wi_100ms_live_join_ready( $webinar ) ) {
			return true;
		}
		if ( function_exists( 'wi_100ms_webinar_has_join_code' ) && wi_100ms_webinar_has_join_code( $webinar ) ) {
			return true;
		}
		// Fallback ohne Premium-Helfer: eine echte Raumbestellung (room id + attendee code) ist
		// sichtbar aufgesetzt — der Wechsel wuerde sie verlieren.
		$room = isset( $webinar->hunderedms_template_room_id ) ? (string) $webinar->hunderedms_template_room_id : '';
		$code = isset( $webinar->attendee_meeting_code ) ? (string) $webinar->attendee_meeting_code : '';
		return ( '' !== $room && '' !== $code );
	}

	/**
	 * FIX-RUNDE E2E (2026-09-14): traegt dieser tool-Call einen Raum-Quellen-Wechsel, der eine
	 * aktive 100ms-Verbindung deaktivieren wuerde? Verwendet von tool_configure_webinar und
	 * tool_improve_webinar, EINE Stelle fuer beide. Liefert den Refusal (error) oder null.
	 *
	 * @param object $webinar Kampagnen-Objekt.
	 * @param array  $args    Tool-Argumente.
	 * @return array|null Refusal, oder null wenn kein Schutz noetig.
	 */
	private static function guard_100ms_video_switch( $webinar, $args ) {
		$args = is_array( $args ) ? $args : array();
		$video = isset( $args['video'] ) ? sanitize_key( (string) $args['video'] ) : '';
		$video_to_embed = in_array( $video, array( 'embed', 'youtube' ), true )
			|| ( isset( $args['video_source'] ) && '' !== trim( (string) $args['video_source'] ) )
			|| isset( $args['room_media'] )
			// legacy "media" mit YouTube/Vimeo-Quelle setzt ueber apply_youtube_room_video auch
			// das Raum-Video (video_integration -> embeded_video) — derselbe stille Wechsel.
			|| ( isset( $args['media'] ) && is_array( $args['media'] )
				&& in_array( (string) ( isset( $args['media']['type'] ) ? $args['media']['type'] : '' ), array( 'youtube', 'external' ), true ) )
			|| ( isset( $args['video_settings'] ) && is_array( $args['video_settings'] )
				&& ! empty( array_intersect( array( 'webinar_live_video', 'webinar_iframe_source' ), array_keys( $args['video_settings'] ) ) ) );
		if ( ! $video_to_embed ) {
			return null;
		}
		$wi_switch_confirm = false;
		if ( isset( $args['video_switch_confirm'] ) ) {
			// Strenges Boolean-Lesen (Pruefer-Disziplin): "false" als String darf den Wechsel nie
			// freigeben — nur echte true/1/"true" gelten als Bestaetigung.
			$wi_switch_confirm = is_bool( $args['video_switch_confirm'] )
				? $args['video_switch_confirm']
				: (bool) filter_var( (string) $args['video_switch_confirm'], FILTER_VALIDATE_BOOLEAN );
		}
		if ( $wi_switch_confirm ) {
			return null; // Der Host hat den Wechsel ausdruecklich bestaetigt.
		}
		if ( ! self::video_switch_drops_active_100ms( $webinar ) ) {
			return null;
		}
		return self::error(
			__( 'This webinar is currently running the 100ms live room. Switching it to a YouTube/embed/MP4 room video would deactivate that 100ms connection. Confirm the switch first with "video_switch_confirm": true.', 'webinar-ignition' ),
			'video_100ms_switch_needs_confirm'
		);
	}

	/**
	 * Edit-lock guard (Ziel D): refuse a kernel/MCP write when the wp-admin editor currently has
	 * unsaved changes on this campaign. Names the person, and accepts confirm:true to overwrite.
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $confirm     Host confirmed the overwrite.
	 * @return array|null Refusal, or null when the write may proceed.
	 */
	private static function guard_admin_dirty( $campaign_id, $confirm ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || $confirm || ! function_exists( 'wi_edit_lock_get' ) ) {
			return null;
		}
		$dirty = wi_edit_lock_get( $campaign_id );
		if ( empty( $dirty ) ) {
			return null;
		}
		$name = isset( $dirty['user_name'] ) ? (string) $dirty['user_name'] : __( 'Someone', 'webinar-ignition' );
		return array(
			'ok'           => false,
			'error'        => sprintf(
				/* translators: %s: name of the person with unsaved changes. */
				__( '%1$s has unsaved changes on this campaign in wp-admin right now. Save there first, or pass confirm:true to overwrite.', 'webinar-ignition' ),
				$name
			),
			'code'         => 'admin_editing',
			'edited_by'    => $name,
			'edited_by_id' => isset( $dirty['user_id'] ) ? (int) $dirty['user_id'] : 0,
		);
	}

	/**
	 * Next free CTA slot number (highest existing key + 1), used when the model says
	 * "make a new CTA" without naming a slot — it must append, never overwrite.
	 *
	 * @param array $live_ctas Normalized live_ctas.
	 * @return int
	 */
	private static function cta_next_slot( $live_ctas ) {
		$max = 0;
		if ( is_array( $live_ctas ) ) {
			foreach ( array_keys( $live_ctas ) as $k ) {
				$n = absint( $k );
				if ( $n > $max ) {
					$max = $n;
				}
			}
		}
		return $max + 1;
	}

	/**
	 * @param mixed $v Raw value.
	 * @return string 'on' or 'off'.
	 */
	private static function wi_bool_switch( $v ) {
		if ( is_bool( $v ) || is_int( $v ) ) {
			return $v ? 'on' : 'off';
		}
		$s = strtolower( trim( (string) $v ) );
		return in_array( $s, array( 'on', '1', 'true', 'yes' ), true ) ? 'on' : 'off';
	}

	/**
	 * Parse a switch value strictly: a recognised on/off word yields 'on'/'off', everything else
	 * yields null.
	 *
	 * wi_bool_switch() is the permissive reader for raw editor payloads (unknown word = off).
	 * For a participant-mail or room toggle that is NOT acceptable: an unusual word must never
	 * switch a mail off, so a model-facing write refuses an unrecognised value instead of
	 * guessing. Shared by apply_mail_edits() (#A1220) and wi_update_settings() (#F1), so both
	 * paths accept exactly the same words.
	 *
	 * @param mixed $v Raw value.
	 * @return string|null 'on', 'off', or null when the value is not a switch.
	 */
	private static function wi_switch_word( $v ) {
		if ( is_bool( $v ) || is_int( $v ) ) {
			return $v ? 'on' : 'off';
		}
		if ( ! is_scalar( $v ) ) {
			return null;
		}
		$s = strtolower( trim( (string) $v ) );
		if ( in_array( $s, array( 'on', '1', 'true', 'yes', 'enable', 'enabled', 'an', 'aktiv', 'aktiviert' ), true ) ) {
			return 'on';
		}
		if ( in_array( $s, array( 'off', '0', 'false', 'no', 'disable', 'disabled', 'aus', 'inaktiv', 'none' ), true ) ) {
			return 'off';
		}
		return null;
	}

	/**
	 * Sanitize a CTA button URL, preserving WI merge tokens ({EMAIL}, {FIRSTNAME}, …).
	 *
	 * The button_url of a live CTA may carry prefill placeholders exactly like the commerce
	 * iframe (the console examples do). esc_url_raw() strips the braces of {EMAIL}→EMAIL, so
	 * protect the tokens before sanitizing and restore them afterwards.
	 *
	 * @param mixed $raw Raw URL.
	 * @return string Sanitized URL ('' when not a string or empty).
	 */
	public static function sanitize_cta_button_url( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return '';
		}
		$protected = array();
		$raw = preg_replace_callback(
			'/\{([A-Z0-9_]+)\}/i',
			function ( $m ) use ( &$protected ) {
				$k = 'WIURLTOKEN' . count( $protected ) . 'X';
				$protected[ $k ] = '{' . $m[1] . '}';
				return $k;
			},
			$raw
		);
		$raw = esc_url_raw( $raw );
		foreach ( $protected as $k => $v ) {
			$raw = str_replace( $k, $v, $raw );
		}
		return $raw;
	}

	/**
	 * Sanitize a hex button color; falls back to the stock green when malformed.
	 *
	 * @param mixed $raw Raw color.
	 * @return string '#rrggbb' or '#rgb', lowercased.
	 */
	private static function sanitize_cta_hex_color( $raw ) {
		$c = sanitize_text_field( (string) $raw );
		if ( preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $c ) ) {
			return strtolower( $c );
		}
		return '#6BBA40';
	}

	/**
	 * Write a live-room CTA slot from the model's readable 'cta' argument.
	 *
	 * The live-room CTA lives in $webinar->live_ctas, a map keyed by slot number (1, 2, …);
	 * each slot carries the fields the console (inc/lp/console/air.php) edits. This helper
	 * maps the 'cta' object the model sends onto that model, merging into the existing slot
	 * so any field the model did not name keeps its current value. A fresh slot is seeded
	 * from the stock defaults (wi_webinarignition_default_live_ctas_for_new_campaign()) so a
	 * model can write a single field (e.g. just the button) without rebuilding the CTA.
	 *
	 * Accepted keys (all optional): slot, on, position ("outer"|"overlay"), tab_text,
	 * button_text, button_url, button_color, iframe, response, width, bg_transparency,
	 * alignment ("flex-start"|"center"|"flex-end").
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param mixed  $raw     The 'cta' argument (array/object).
	 * @return string[] Changed slot sub-field names; empty when nothing was written.
	 */
	private static function apply_live_cta( $webinar, $raw ) {
		if ( ! is_object( $webinar ) || ! is_array( $raw ) ) {
			return array();
		}
		// Validate nested sub-keys up front: a made-up sub-key (e.g. "text", "url") must come back
		// as a clear "does not understand … expects …" instead of a silent "nothing changed".
		$cta_keys = array( 'slot', 'delete', 'copy_from', 'on', 'position', 'tab_text', 'response', 'content', 'button_text', 'button_url', 'button_color', 'iframe', 'width', 'bg_transparency', 'alignment' );
		$unknown  = array_values( array_diff( array_keys( $raw ), $cta_keys ) );
		if ( ! empty( $unknown ) ) {
			return array( 'changed' => array(), 'slot' => 0, 'created' => false, 'unknown_keys' => $unknown, 'expected_keys' => $cta_keys );
		}
		if ( ! function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
			return array();
		}
		$live_ctas = wi_webinarignition_normalize_live_ctas( isset( $webinar->live_ctas ) ? $webinar->live_ctas : array() );
		if ( ! is_array( $live_ctas ) ) {
			$live_ctas = array();
		}
		if ( isset( $raw['slot'] ) ) {
			$slot = absint( $raw['slot'] );
			if ( $slot < 1 ) {
				$slot = 1;
			}
		} else {
			// "make a NEW CTA" (no slot named) → append at the end. Never default to slot 1 —
			// that would silently overwrite the host's first CTA.
			$slot = self::cta_next_slot( $live_ctas );
		}
		$key = (string) $slot;

		// delete: remove the whole CTA slot (the console "delete" button does the same).
		if ( ! empty( $raw['delete'] ) ) {
			if ( isset( $live_ctas[ $key ] ) ) {
				unset( $live_ctas[ $key ] );
				$webinar->live_ctas = $live_ctas;
				return array( 'changed' => array( 'deleted' ), 'slot' => $slot, 'created' => false );
			}
			return array( 'changed' => array(), 'slot' => $slot, 'created' => false );
		}

		$was_new = ! isset( $live_ctas[ $key ] );

		// Multi-CTA license gate: a plan without multi_cta may only touch slot 1. Refuse clearly
		// instead of silently writing a second CTA the free/entry plan cannot display.
		if ( $slot > 1 && function_exists( 'wi_license_has_multi_cta' ) && ! wi_license_has_multi_cta() ) {
			return array( 'changed' => array(), 'slot' => $slot, 'created' => false, 'license_required' => 'multi_cta' );
		}

		$cta = isset( $live_ctas[ $key ] ) && is_array( $live_ctas[ $key ] ) ? $live_ctas[ $key ] : array();
		// copy_from: seed this slot from an existing one (e.g. slot:3, copy_from:2 for a second
		// booking tool that only differs by link), then the fields below override on top.
		$copy_from = isset( $raw['copy_from'] ) ? absint( $raw['copy_from'] ) : 0;
		$copied    = false;
		if ( $copy_from > 0 && $copy_from !== $slot && isset( $live_ctas[ (string) $copy_from ] ) && is_array( $live_ctas[ (string) $copy_from ] ) ) {
			$cta    = $live_ctas[ (string) $copy_from ];
			$copied = true;
		}
		if ( empty( $cta ) && function_exists( 'wi_webinarignition_default_live_ctas_for_new_campaign' ) ) {
			$defaults = wi_webinarignition_default_live_ctas_for_new_campaign();
			$cta      = isset( $defaults['1'] ) && is_array( $defaults['1'] ) ? $defaults['1'] : array();
		}
		$changed = array();
		if ( $copied ) {
			$changed[] = 'copy_from';
		}

		if ( array_key_exists( 'on', $raw ) ) {
			$cta['air_toggle'] = self::wi_bool_switch( $raw['on'] );
			$changed[]         = 'on';
		}
		if ( array_key_exists( 'position', $raw ) ) {
			$pos = strtolower( (string) $raw['position'] );
			$pos = in_array( $pos, array( 'overlay', 'outer' ), true ) ? $pos : ( isset( $cta['cta_position'] ) ? (string) $cta['cta_position'] : 'outer' );
			if ( $pos !== ( isset( $cta['cta_position'] ) ? (string) $cta['cta_position'] : '' ) ) {
				$cta['cta_position'] = $pos;
				$changed[]           = 'position';
			}
		}
		if ( array_key_exists( 'tab_text', $raw ) ) {
			$cta['tab_text'] = sanitize_text_field( (string) $raw['tab_text'] );
			$changed[]       = 'tab_text';
		}
		if ( array_key_exists( 'button_text', $raw ) ) {
			$cta['button_text'] = sanitize_text_field( (string) $raw['button_text'] );
			$changed[]          = 'button_text';
		}
		if ( array_key_exists( 'button_url', $raw ) ) {
			$cta['button_url'] = self::sanitize_cta_button_url( $raw['button_url'] );
			$changed[]         = 'button_url';
		}
		if ( array_key_exists( 'button_color', $raw ) ) {
			$cta['button_color'] = self::sanitize_cta_hex_color( $raw['button_color'] );
			$changed[]           = 'button_color';
		}
		if ( array_key_exists( 'iframe', $raw ) ) {
			$cta['isAdvaceIframeActive'] = self::wi_bool_switch( $raw['iframe'] );
			$changed[]                   = 'iframe';
		}
		if ( array_key_exists( 'response', $raw ) || array_key_exists( 'content', $raw ) ) {
			// "content" is the read-back name get-webinar uses for the CTA body — accept both so a
			// client that reads `content` and writes it back unchanged just works.
			$val = array_key_exists( 'response', $raw ) ? $raw['response'] : $raw['content'];
			// #Schreib-Harness: post-level HTML + shortcodes, <script>/<style>/on* stripped.
			$cta['response'] = self::sanitize_campaign_rich_html( $val );
			$changed[]       = 'response';
		}
		if ( array_key_exists( 'width', $raw ) ) {
			$w = sanitize_text_field( (string) $raw['width'] );
			$cta['box_width'] = '' !== $w ? $w : '60%';
			$changed[]        = 'width';
		}
		if ( array_key_exists( 'bg_transparency', $raw ) ) {
			$t = max( 0, min( 100, (int) $raw['bg_transparency'] ) );
			$cta['bg_transparency'] = (string) $t;
			$changed[]              = 'bg_transparency';
		}
		if ( array_key_exists( 'alignment', $raw ) ) {
			$a = (string) $raw['alignment'];
			$a = in_array( $a, array( 'flex-start', 'center', 'flex-end' ), true ) ? $a : 'center';
			$cta['box_alignment'] = $a;
			$changed[]            = 'alignment';
		}

		if ( $was_new && ! $copied && ! array_key_exists( 'on', $raw ) ) {
			// A brand-new slot created over the MCP/chat path starts OFF unless the caller
			// explicitly turns it on — same as the console, which forces new slots to 'off'.
			// A copy_from keeps the source slot's state (explicit "make one like that").
			// The campaign-create path keeps its own stock default (slot 1 on) and does not
			// come through here with $was_new.
			$cta['air_toggle'] = 'off';
		}

		if ( empty( $changed ) ) {
			return array( 'changed' => array(), 'slot' => $slot, 'created' => false );
		}
		$live_ctas[ $key ] = $cta;
		$webinar->live_ctas = $live_ctas;
		return array( 'changed' => $changed, 'slot' => $slot, 'created' => $was_new );
	}

	/**
	 * Turn a apply_live_cta() result into a refusal when it carries a license wall or unknown
	 * sub-keys — so the caller returns a clear, actionable error instead of a silent no-op.
	 *
	 * @param array $cta_res apply_live_cta() result.
	 * @return array|null Error, or null when the result is fine to proceed.
	 */
	private static function cta_result_error( $cta_res ) {
		if ( ! is_array( $cta_res ) ) {
			return null;
		}
		if ( ! empty( $cta_res['license_required'] ) ) {
			return self::license_required_error( $cta_res['license_required'], __( 'Multiple live CTAs', 'webinar-ignition' ) );
		}
		if ( ! empty( $cta_res['unknown_keys'] ) ) {
			return self::error(
				sprintf(
					'The "cta" field does not understand: %s. It expects only: %s.',
					implode( ', ', $cta_res['unknown_keys'] ),
					implode( ', ', $cta_res['expected_keys'] )
				),
				'unsupported_field'
			);
		}
		return null;
	}

	/**
	 * Refuse a cta_settings argument that is PRESENT but is not an object/map (F8, Prüfer
	 * 2026-09-12). Before this, a string/number was silently ignored, so a malformed request
	 * looked exactly like a successful no-op. An absent key or an array is fine here (an empty
	 * array stays a harmless no-op; the per-field validation lives in apply_cta_settings()).
	 *
	 * @param array $args Tool arguments.
	 * @return array|null Error, or null when cta_settings is absent or an array.
	 */
	private static function cta_settings_shape_error( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'cta_settings', $args ) ) {
			return null;
		}
		if ( is_array( $args['cta_settings'] ) ) {
			return null;
		}
		return self::error(
			sprintf(
				'The "cta_settings" field must be an object/map of CTA fields (e.g. {"auto_action_time":"20:00"}), got %s.',
				gettype( $args['cta_settings'] )
			),
			'invalid_value'
		);
	}

	/**
	 * Refuse the LIVE-room "cta" argument on an Evergreen/Auto campaign (MCP-Smoke-Test
	 * 2026-09-13). live_ctas is only ever rendered in the live room, so on an evergreen the
	 * write was invisible — the host read "set" while nothing would ever show. The evergreen
	 * side is the "cta_settings" timeline ("Auto Webinar Actions") — the exact mirror of the
	 * existing cta_settings-on-live guard. Called BEFORE any write, so nothing is touched.
	 *
	 * @param object $webinar Campaign object.
	 * @param array  $args    Tool args.
	 * @return array|null Kernel error, or null when the guard does not apply.
	 */
	private static function live_cta_on_evergreen_error( $webinar, $args ) {
		if ( ! is_array( $args ) || empty( $args['cta'] ) || ! is_array( $args['cta'] ) ) {
			return null;
		}
		if ( ! self::webinar_is_evergreen( $webinar ) ) {
			return null;
		}
		return self::error(
			__( 'This is an EVERGREEN/Auto webinar, so it has no live-room CTA — "cta" would be stored where nothing ever shows it. Use the "cta_settings" field instead: that is where the Evergreen/Auto CTAs live (the offer box on the video timeline). Nothing was written.', 'webinar-ignition' ),
			'cta_evergreen_campaign'
		);
	}

	/**
	 * Turn an apply_cta_settings() result into a refusal when it carries unknown keys or
	 * unreadable values — so the caller returns a clear, actionable error instead of a silent
	 * no-op (same discipline as cta_result_error()). NOTHING is written when this fires; the
	 * whole map is validated before the first field is touched.
	 *
	 * @param array $res apply_cta_settings() result.
	 * @return array|null Error, or null when the result is fine to proceed.
	 */
	private static function cta_settings_error( $res ) {
		if ( ! is_array( $res ) ) {
			return null;
		}
		if ( ! empty( $res['unknown_keys'] ) ) {
			return self::error(
				sprintf(
					'The "cta_settings" field does not understand: %s. It expects only: %s.',
					implode( ', ', $res['unknown_keys'] ),
					implode( ', ', $res['expected_keys'] )
				),
				'unsupported_field'
			);
		}
		if ( ! empty( $res['invalid'] ) ) {
			$parts = array();
			foreach ( $res['invalid'] as $field => $expected ) {
				$parts[] = sprintf( '%s (expected %s)', $field, $expected );
			}
			return self::error(
				sprintf(
					'These "cta_settings" values were not understood, so NOTHING was written: %s.',
					implode( '; ', $parts )
				),
				'invalid_value'
			);
		}
		return null;
	}

	/**
	 * Normalize one MM:SS time value for the evergreen CTA. Accepts "M:SS"/"MM:SS" (and a
	 * one-digit second count, zero-padded); an empty string is a deliberate "no time" and is
	 * allowed. Anything else returns null so the caller refuses instead of guessing.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null Normalized MM:SS, '' for an explicit clear, null when unreadable.
	 */
	private static function sanitize_cta_time_value( $value ) {
		$v = trim( (string) $value );
		if ( '' === $v ) {
			return '';
		}
		if ( preg_match( '/^(\d{1,3}):(\d{1,2})$/', $v, $m ) ) {
			$seconds = (int) $m[2];
			if ( $seconds > 59 ) {
				return null;
			}
			return (int) $m[1] . ':' . str_pad( (string) $seconds, 2, '0', STR_PAD_LEFT );
		}
		return null;
	}

	/**
	 * Sanitize ONE evergreen-CTA field value. Returns {ok, value, expected}: ok=true with the
	 * cleaned value, or ok=false with the human shape the field expects. The DB keys are the
	 * editor's own field names, so the sanitizer is the only place a type is decided.
	 *
	 * @param string $key   Canonical field name (one of cta_settings_main_keys()).
	 * @param mixed  $value Raw value.
	 * @return array{ok:bool,value:mixed,expected:string}
	 */
	private static function sanitize_cta_setting_value( $key, $value ) {
		$fail = static function ( $expected ) {
			return array( 'ok' => false, 'value' => null, 'expected' => $expected );
		};
		$pass = static function ( $clean ) {
			return array( 'ok' => true, 'value' => $clean, 'expected' => '' );
		};
		// F3 (Prüfer 2026-09-12): reject a non-scalar (an array/object) BEFORE any cast. The
		// branches below do (string) $value; on an array that raises a PHP warning and stores
		// the literal "Array" — reported as a real change. Nothing is written; the caller
		// refuses the whole map (see cta_settings_error()).
		if ( ! is_scalar( $value ) && null !== $value ) {
			return $fail( 'a single text value, not a list' );
		}
		switch ( $key ) {
			// #cta-empty (2026-09-12): the read-back of every optional field is "" when it was
			// never set. The agent reads a field and writes it back — an "" that the admin can
			// store (it empties the input and saves) must not come back as invalid_value. So ""
			// is accepted as "clear / fall back to the default" for EVERY optional field,
			// exactly as the wp-admin save stores it. The strict shapes still apply to any
			// non-empty value.
			case 'auto_action':
				$v = sanitize_key( (string) $value );
				if ( '' === $v ) {
					return $pass( '' );
				}
				return in_array( $v, array( 'time', 'start' ), true ) ? $pass( $v ) : $fail( '"time" or "start"' );
			case 'cta_position':
				$v = sanitize_key( (string) $value );
				if ( '' === $v ) {
					return $pass( '' );
				}
				return in_array( $v, array( 'outer', 'overlay' ), true ) ? $pass( $v ) : $fail( '"outer" or "overlay"' );
			case 'cta_alignment':
				$v = strtolower( sanitize_text_field( (string) $value ) );
				if ( '' === $v ) {
					return $pass( '' );
				}
				$map = array( 'left' => 'Left', 'center' => 'Center', 'right' => 'Right' );
				return isset( $map[ $v ] ) ? $pass( $map[ $v ] ) : $fail( '"Left", "Center" or "Right"' );
			case 'cta_iframe':
				$v = strtolower( sanitize_text_field( (string) $value ) );
				if ( '' === $v ) {
					return $pass( '' );
				}
				return in_array( $v, array( 'yes', 'no' ), true ) ? $pass( $v ) : $fail( '"yes" or "no"' );
			case 'auto_action_time':
			case 'auto_action_time_end':
				$time = self::sanitize_cta_time_value( $value );
				return ( null !== $time ) ? $pass( $time ) : $fail( 'a time as MM:SS, e.g. "20:00"' );
			case 'auto_action_transparency':
				// "" = the default transparency (the field was never set / cleared in wp-admin).
				if ( ! is_numeric( $value ) ) {
					return ( '' === trim( (string) $value ) ) ? $pass( '' ) : $fail( 'a number 0-100 or "" for the default' );
				}
				$t = (int) $value;
				return ( $t >= 0 && $t <= 100 ) ? $pass( (string) $t ) : $fail( 'a number 0-100' );
			case 'auto_action_url':
				$raw_url = trim( (string) $value );
				$url     = self::sanitize_cta_button_url( $raw_url );
				if ( '' !== $raw_url && '' === $url ) {
					return $fail( 'a URL (or "" to remove the button)' );
				}
				return $pass( $url );
			case 'replay_order_color':
				// "" = no colour set (the button falls back to its default), exactly what the
				// read-back returns for an untouched field and what wp-admin stores when cleared.
				$color = sanitize_text_field( (string) $value );
				if ( '' === $color ) {
					return $pass( '' );
				}
				return preg_match( '/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color ) ? $pass( strtolower( $color ) ) : $fail( 'a hex colour, e.g. "#6BBA40"' );
			case 'auto_action_max_width':
			case 'auto_action_btn_copy':
				return $pass( sanitize_text_field( (string) $value ) );
			case 'auto_action_copy':
			case 'cta_iframe_sc':
				// Rich text / shortcode — shortcodes and an [advanced_iframe …] embed must survive
				// word for word, but <script>/<style>/on* must not (another door than the kernel
				// gate, #Schreib-Harness 2026-09-13).
				return $pass( self::sanitize_campaign_rich_html( $value ) );
		}
		return $fail( 'a known field' );
	}

	/**
	 * The stored additional_autoactions list, normalized to a plain 0-based row list. The
	 * stored shape is the serialized admin array (maybe_serialize), whose keys the editor's
	 * JS reindexes; nothing here depends on the stored key base.
	 *
	 * @param object $webinar Campaign object.
	 * @return array<int,array>
	 */
	private static function cta_additional_list( $webinar ) {
		$out = array();
		if ( is_object( $webinar ) && isset( $webinar->additional_autoactions ) && '' !== (string) $webinar->additional_autoactions ) {
			$unserialized = maybe_unserialize( $webinar->additional_autoactions );
			if ( is_array( $unserialized ) ) {
				foreach ( $unserialized as $row ) {
					if ( is_array( $row ) ) {
						$out[] = $row;
					}
				}
			}
		}
		return $out;
	}

	/**
	 * The seed for a new/updated additional CTA: copy_from 0 = the Main CTA's own fields,
	 * 1.. = an existing additional CTA. null when the named source does not exist.
	 *
	 * @param object $webinar   Campaign object.
	 * @param array  $list      0-based additional rows.
	 * @param int    $copy_from Source selector.
	 * @return array|null
	 */
	private static function cta_additional_seed( $webinar, $list, $copy_from ) {
		if ( $copy_from <= 0 ) {
			$seed = array();
			foreach ( self::cta_settings_main_keys() as $key ) {
				$seed[ $key ] = isset( $webinar->{$key} ) ? $webinar->{$key} : '';
			}
			return $seed;
		}
		$idx = $copy_from - 1;
		return ( isset( $list[ $idx ] ) && is_array( $list[ $idx ] ) ) ? $list[ $idx ] : null;
	}

	/**
	 * Write the additional_autoactions list back in the SAME stored shape as the wp-admin save
	 * path (inc/callback2.php): normalize the newlines with wi_normalize_data(), then
	 * maybe_serialize(). Re-keyed to a stable 1..N order, matching the editor's reindex.
	 *
	 * @param object $webinar Campaign object (mutation by object handle).
	 * @param array  $list    0-based additional rows.
	 */
	private static function cta_additional_store( $webinar, $list ) {
		$out = array();
		$i   = 1;
		foreach ( (array) $list as $row ) {
			$out[ $i ] = is_array( $row ) ? $row : array();
			$i++;
		}
		$out                             = function_exists( 'wi_normalize_data' ) ? wi_normalize_data( $out ) : $out;
		$webinar->additional_autoactions = maybe_serialize( $out );
	}

	/**
	 * #cta-fields (2026-09-12): apply the canonical cta_settings map onto a campaign object.
	 * The Main CTA is written field by field; the additional CTAs live in the serialized
	 * additional_autoactions list and are addressed by a 1-based slot (1 = the first
	 * Zusatz-CTA). Mirrors apply_video_settings() and apply_live_cta(): whitelist first, type
	 * check second, DB keys ARE the editor's field names. Unreadable values are NEVER written —
	 * the result carries them under "invalid" so the caller refuses instead of reporting a
	 * silent success.
	 *
	 * @param object $webinar Campaign object (mutation by object handle).
	 * @param mixed  $raw     Raw cta_settings map.
	 * @return array {
	 *     @type string[] changed       Canonical campaign property names that changed.
	 *     @type int[]    slots         Additional slots whose row was updated.
	 *     @type int[]    created       Newly created additional slots (1-based).
	 *     @type int[]    deleted       Deleted additional slots (1-based).
	 *     @type string[] unknown_keys  Requested keys this field does not understand.
	 *     @type array    invalid       field => expected shape for every unreadable value.
	 *     @type string[] expected_keys The keys cta_settings does understand.
	 * }
	 */
	private static function apply_cta_settings( $webinar, $raw ) {
		$main_keys = self::cta_settings_main_keys();
		$expected  = array_merge( $main_keys, array( 'additional' ) );
		$empty     = array(
			'changed'       => array(),
			'slots'         => array(),
			'created'       => array(),
			'deleted'       => array(),
			'unknown_keys'  => array(),
			'invalid'       => array(),
			'expected_keys' => $expected,
		);
		if ( ! is_object( $webinar ) || ! is_array( $raw ) || empty( $raw ) ) {
			return $empty;
		}

		$unknown = array_values( array_diff( array_keys( $raw ), $expected ) );
		$invalid = array();

		// --- Validate the Main CTA fields (nothing is written yet). ---
		$main = array();
		foreach ( $main_keys as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$value = self::sanitize_cta_setting_value( $key, $raw[ $key ] );
			if ( $value['ok'] ) {
				$main[ $key ] = $value['value'];
			} else {
				$invalid[ $key ] = $value['expected'];
			}
		}

		// --- Validate every additional entry (nothing is written yet). ---
		$additional = array();
		if ( array_key_exists( 'additional', $raw ) ) {
			if ( ! is_array( $raw['additional'] ) ) {
				$invalid['additional'] = 'a list of objects';
			} else {
				$pos = 0;
				foreach ( $raw['additional'] as $entry ) {
					$pos++;
					if ( ! is_array( $entry ) ) {
						$invalid[ 'additional[' . $pos . ']' ] = 'an object';
						continue;
					}
					$extra = array_values( array_diff( array_keys( $entry ), array_merge( array( 'slot', 'copy_from', 'delete' ), $main_keys ) ) );
					foreach ( $extra as $bad ) {
						$invalid[ 'additional[' . $pos . '].' . $bad ] = 'a known field';
					}
					$norm = array( 'fields' => array() );
					if ( array_key_exists( 'slot', $entry ) ) {
						if ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) {
							$invalid[ 'additional[' . $pos . '].slot' ] = 'an integer >= 1';
						} else {
							$norm['slot'] = (int) $entry['slot'];
						}
					}
					if ( array_key_exists( 'copy_from', $entry ) ) {
						if ( ! is_numeric( $entry['copy_from'] ) || (int) $entry['copy_from'] < 0 ) {
							$invalid[ 'additional[' . $pos . '].copy_from' ] = 'an integer >= 0 (0 = the Main CTA)';
						} else {
							$norm['copy_from'] = (int) $entry['copy_from'];
						}
					}
					if ( ! empty( $entry['delete'] ) ) {
						$norm['delete'] = true;
						if ( empty( $norm['slot'] ) ) {
							$invalid[ 'additional[' . $pos . '].slot' ] = 'required together with delete';
						}
					}
					foreach ( $main_keys as $key ) {
						if ( ! array_key_exists( $key, $entry ) ) {
							continue;
						}
						$value = self::sanitize_cta_setting_value( $key, $entry[ $key ] );
						if ( $value['ok'] ) {
							$norm['fields'][ $key ] = $value['value'];
						} else {
							$invalid[ 'additional[' . $pos . '].' . $key ] = $value['expected'];
						}
					}
					$additional[] = $norm;
				}
			}
		}

		if ( ! empty( $unknown ) || ! empty( $invalid ) ) {
			$empty['unknown_keys'] = $unknown;
			$empty['invalid']      = $invalid;
			return $empty;
		}

		// F1/F2 (Prüfer 2026-09-12): a slot is an ADDRESS into the list as it stands NOW, never
		// a side effect of an earlier entry in the same call. Every slot/copy_from is therefore
		// checked against the ORIGINAL list BEFORE the first field is written: an out-of-range
		// address is refused (invalid_value) instead of silently appending a new CTA, quietly
		// doing nothing or hitting the wrong row after a delete shifted the indices. Only an
		// omitted slot appends a new CTA.
		$orig_list  = self::cta_additional_list( $webinar );
		$slot_count = count( $orig_list );
		foreach ( $additional as $pos => $entry ) {
			$entry_no = $pos + 1;
			if ( isset( $entry['slot'] ) ) {
				$slot = (int) $entry['slot'];
				if ( $slot < 1 || $slot > $slot_count ) {
					$invalid[ 'additional[' . $entry_no . '].slot' ] = ( $slot_count > 0 )
						? sprintf( 'an existing slot 1-%d (omit the slot to append a new CTA)', $slot_count )
						: 'no existing CTA to address (omit the slot to append a new one)';
				}
			}
			if ( isset( $entry['copy_from'] ) && (int) $entry['copy_from'] > $slot_count ) {
				$invalid[ 'additional[' . $entry_no . '].copy_from' ] = ( $slot_count > 0 )
					? sprintf( '0 (the Main CTA) or an existing slot 1-%d', $slot_count )
					: '0 (the Main CTA) — no additional CTA exists yet';
			}
		}
		if ( ! empty( $invalid ) ) {
			$empty['unknown_keys'] = array();
			$empty['invalid']      = $invalid;
			return $empty;
		}

		// --- Apply the Main CTA. ---
		$changed = array();
		foreach ( $main as $key => $value ) {
			$before = isset( $webinar->{$key} ) ? (string) $webinar->{$key} : '';
			if ( $before !== (string) $value ) {
				$webinar->{$key} = $value;
				$changed[]       = $key;
			}
		}

		// --- Apply the additional CTAs, resolved against the ORIGINAL list. ---
		$created  = array();
		$deleted  = array();
		$slots    = array();
		$appended = array();
		if ( ! empty( $additional ) ) {
			$working     = array();
			$deleted_idx = array();
			foreach ( $orig_list as $i => $row ) {
				$working[ $i ] = is_array( $row ) ? $row : array();
			}
			$store = false;
			foreach ( $additional as $entry ) {
				$slot = isset( $entry['slot'] ) ? (int) $entry['slot'] : 0;
				$idx  = $slot - 1;
				if ( ! empty( $entry['delete'] ) ) {
					// Slot range already guaranteed above (>= 1 and inside the original list).
					if ( ! isset( $deleted_idx[ $idx ] ) ) {
						$deleted_idx[ $idx ] = true;
						$deleted[]           = $slot;
					}
					$store = true;
					continue;
				}
				if ( $slot >= 1 ) {
					// Update an existing row. Read FROM THE ORIGINAL list, never from state an
					// earlier entry mutated — that is the F1 data-loss bug (a delete used to
					// shift a later slot onto the wrong CTA).
					$row = isset( $working[ $idx ] ) ? $working[ $idx ] : array();
					if ( isset( $entry['copy_from'] ) ) {
						$seed = self::cta_additional_seed( $webinar, $orig_list, (int) $entry['copy_from'] );
						if ( null !== $seed ) {
							$row = $seed;
						}
					}
					$row = array_merge( $row, $entry['fields'] );
					if ( $row !== $working[ $idx ] ) {
						$working[ $idx ] = $row;
						$slots[]         = $slot;
						$store           = true;
					}
				} else {
					// A brand-new Zusatz-CTA — reachable ONLY by omitting the slot — starts from
					// the editor's own empty-template defaults (the Main CTA's position, iFrame
					// off); copy_from seeds a copy.
					$seed = array(
						'cta_position' => ( isset( $webinar->cta_position ) && '' !== (string) $webinar->cta_position ) ? (string) $webinar->cta_position : 'outer',
						'cta_iframe'   => 'no',
					);
					if ( isset( $entry['copy_from'] ) ) {
						$seed_copy = self::cta_additional_seed( $webinar, $orig_list, (int) $entry['copy_from'] );
						if ( null !== $seed_copy ) {
							$seed = $seed_copy;
						}
					}
					$appended[] = array_merge( $seed, $entry['fields'] );
					$store      = true;
				}
			}
			if ( $store ) {
				$final = array();
				foreach ( $working as $i => $row ) {
					if ( isset( $deleted_idx[ $i ] ) ) {
						continue;
					}
					$final[] = $row;
				}
				foreach ( $appended as $row ) {
					$final[] = $row;
				}
				self::cta_additional_store( $webinar, $final );
				// Appended rows land at the END of the final list, so report their FINAL slot
				// (deletions above shifted the positions).
				$base = count( $final ) - count( $appended );
				foreach ( $appended as $k => $row ) {
					$created[] = $base + $k + 1;
				}
				$changed[] = 'additional_autoactions';
			}
		}

		$empty['changed'] = array_values( array_unique( $changed ) );
		$empty['slots']   = $slots;
		$empty['created'] = $created;
		$empty['deleted'] = $deleted;
		return $empty;
	}

	/**
	 * Read the evergreen CTA settings back from a FRESH campaign object in the same vocabulary
	 * cta_settings writes (Main CTA fields + "additional" rows with their slot number). Used
	 * for the write read-back and for wi_get_webinar, so a client can describe every CTA field.
	 *
	 * @param object $webinar Campaign object.
	 * @return array
	 */
	private static function cta_settings_readback( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return array();
		}
		$out = array();
		foreach ( self::cta_settings_main_keys() as $key ) {
			$out[ $key ] = isset( $webinar->{$key} ) ? (string) $webinar->{$key} : '';
		}
		$additional = array();
		foreach ( self::cta_additional_list( $webinar ) as $i => $row ) {
			$entry = array( 'slot' => $i + 1 );
			foreach ( self::cta_settings_main_keys() as $key ) {
				$entry[ $key ] = isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
			}
			$additional[] = $entry;
		}
		$out['additional'] = $additional;
		return $out;
	}

	/**
	 * #Schreib-Harness (2026-09-13): sanitize campaign RICH content the AI writes — CTA bodies
	 * (live-room "response"/"content", evergreen auto_action_copy, the Advanced-iFrame shortcode)
	 * and the host's accepted invitation text.
	 *
	 * Post-level HTML plus shortcodes, with <script>/<style> and on* handlers stripped, and an
	 * <iframe> explicitly allowed (so an embedded booking/checkout page and an [advanced_iframe …]
	 * shortcode both survive word for word).
	 *
	 * Deliberately NOT wi_sanitize_live_video_embed_code() or wi_sanitize_raw_admin_snippet():
	 * both hand the value through UNCHANGED for a user with unfiltered_html, and the AI path always
	 * runs as an admin — so a <script> the model wrote would be stored verbatim. This wrapper always
	 * applies the kses branch, for every caller.
	 *
	 * @param mixed $value Raw HTML/shortcode value.
	 * @return string
	 */
	public static function sanitize_campaign_rich_html( $value ) {
		$allowed = wp_kses_allowed_html( 'post' );
		// The promise is "post-level HTML + shortcodes, but never a <style> element" — so the
		// style TAG is removed from the allow-list explicitly, regardless of what core ships in
		// $allowedposttags. An inline style="" ATTRIBUTE on a kept element is not a <style>
		// block and stays allowed.
		unset( $allowed['style'] );
		$allowed['iframe'] = array(
			'src'             => array(),
			'width'           => array(),
			'height'          => array(),
			'frameborder'     => array(),
			'allowfullscreen' => array(),
			'allow'           => array(),
			'loading'         => array(),
			'title'           => array(),
			'id'              => array(),
			'class'           => array(),
			'style'           => array(),
			'name'            => array(),
			'scrolling'       => array(),
			'sandbox'         => array(),
		);
		return wp_kses( (string) $value, $allowed );
	}

	/**
	 * Read the LIVE-room CTAs back from a campaign object in a readable, detail-rich shape that
	 * maps the stored live_ctas model onto the same vocabulary apply_live_cta() writes
	 * (slot => on/position/tab_text/button_text/button_url/button_color/iframe/width/
	 * bg_transparency/alignment/has_content/content), so read and write cannot drift. One reader
	 * used by wi_get_webinar, wi_status and the Mini agent payload (2026-09-13). Empty array
	 * when the campaign holds no live CTAs.
	 *
	 * @param object $webinar Campaign object.
	 * @return array
	 */
	private static function live_ctas_readback( $webinar ) {
		if ( ! is_object( $webinar ) || ! isset( $webinar->live_ctas ) ) {
			return array();
		}
		$raw_lc    = ( function_exists( 'wi_webinarignition_normalize_live_ctas' ) )
			? wi_webinarignition_normalize_live_ctas( $webinar->live_ctas )
			: (array) $webinar->live_ctas;
		$live_ctas = array();
		foreach ( (array) $raw_lc as $slot => $cta ) {
			if ( ! is_array( $cta ) ) {
				continue;
			}
			$response                    = isset( $cta['response'] ) ? (string) $cta['response'] : '';
			$live_ctas[ (string) $slot ] = array(
				'on'              => isset( $cta['air_toggle'] ) ? ( 'on' === (string) $cta['air_toggle'] ) : false,
				'position'        => isset( $cta['cta_position'] ) ? (string) $cta['cta_position'] : 'outer',
				'tab_text'        => isset( $cta['tab_text'] ) ? (string) $cta['tab_text'] : '',
				'button_text'     => isset( $cta['button_text'] ) ? (string) $cta['button_text'] : '',
				'button_url'      => isset( $cta['button_url'] ) ? (string) $cta['button_url'] : '',
				'button_color'    => isset( $cta['button_color'] ) ? (string) $cta['button_color'] : '',
				'iframe'          => ( isset( $cta['isAdvaceIframeActive'] ) && function_exists( 'wi_webinarignition_cta_iframe_is_active' ) )
					? wi_webinarignition_cta_iframe_is_active( $cta['isAdvaceIframeActive'] )
					: false,
				'width'           => isset( $cta['box_width'] ) ? (string) $cta['box_width'] : '',
				'bg_transparency' => isset( $cta['bg_transparency'] ) ? (string) $cta['bg_transparency'] : '',
				'alignment'       => isset( $cta['box_alignment'] ) ? (string) $cta['box_alignment'] : 'center',
				'has_content'     => ( '' !== trim( $response ) ),
				'content'         => $response,
			);
		}
		return $live_ctas;
	}

	/**
	 * The live-room CTA read-back for one campaign id in the live_ctas vocabulary, or an empty
	 * array when there are none. One reader shared by wi_get_webinar/wi_status and the Mini agent
	 * payload, so "target_campaign.live_ctas" is always the same truth (F6/2026-09-13: the
	 * frontend prompt told the model to read target_campaign.cta_settings, but that is null on a
	 * live campaign and the payload never carried the live list — a dead end).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array
	 */
	public static function live_ctas_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return array();
		}
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) ) {
			return array();
		}
		return self::live_ctas_readback( $campaign );
	}

	/**
	 * The evergreen/Auto CTA read-back for one campaign id in the cta_settings vocabulary, or
	 * null on a live campaign (there the CTA is live_ctas, not this block). One reader shared by
	 * wi_get_webinar/wi_status and the Mini agent payload, so "target_campaign.cta_settings" is
	 * always the same truth. F6 (Prüfer 2026-09-12): the frontend prompt told the model to read
	 * target_campaign.cta_settings, but the payload never carried it.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array|null
	 */
	public static function cta_settings_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return null;
		}
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) || ! self::campaign_is_auto_cta( $campaign ) ) {
			return null;
		}
		return self::cta_settings_readback( $campaign );
	}

	/**
	 * Publish a live-CTA change to the webinar room the same way the console "Save" button does:
	 * broadcast an "updated" push to the Node realtime service so viewers already in the room and
	 * an open wp-admin editor see the new state immediately. The poll-cache invalidation already
	 * happens automatically via the `updated_option` hook on the campaign option; this adds the
	 * realtime broadcast on top.
	 *
	 * @param int    $id   Campaign id.
	 * @param object $data Campaign object (for the broadcast title).
	 * @return void
	 */
	private static function notify_campaign_changed( $id, $data ) {
		if ( $id < 1 ) {
			return;
		}
		if ( function_exists( 'wi_node_third_party_enabled' ) && ! wi_node_third_party_enabled() ) {
			return;
		}
		if ( ! function_exists( 'wi_node_get_cta_updated_url' ) || ! function_exists( 'wi_node_cta_broadcast_body' ) ) {
			return;
		}
		$title = is_object( $data ) && ! empty( $data->webinarURLName2 ) ? (string) $data->webinarURLName2 : '';
		// 2026-10-08: the same BUILT CTA shape the console save (webinarignition_save_air_callback)
		// and the poll endpoints deliver — not the raw DB row. This is the agent/MCP door's own
		// broadcast (Mini agent, Backend agent, MCP connector all persist CTA changes through the
		// kernel), so it must carry the very same shape or viewers get an EMPTY offer card
		// (handleCTAsUpdate reads cta.hash / cta.showHTML; the raw row has neither). `$fresh` is the
		// already committed campaign object (see the caller), so it is safe to build from it.
		$wi_extra = array( 'action' => 'updated', 'title' => $title );
		if ( function_exists( 'wi_build_live_ctas_payload_shared' ) ) {
			$wi_built = wi_build_live_ctas_payload_shared(
				$id,
				$data,
				function_exists( 'wi_get_cta_toggle_revision' ) ? wi_get_cta_toggle_revision( $id ) : (int) get_option( 'webinarignition_cta_toggle_revision_' . $id, 0 ),
				( 1 === (int) get_option( 'webinarignition_100ms_language_switch_visible_' . (int) $id, 1 ) ),
				( 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $id, 0 ) )
			);
			if ( is_array( $wi_built ) && ! empty( $wi_built['live_ctas'] ) && is_array( $wi_built['live_ctas'] ) ) {
				$wi_extra['ctas'] = $wi_built['live_ctas'];
			}
		}
		$body  = wi_node_cta_broadcast_body( $id, $wi_extra );
		$url   = wi_node_get_cta_updated_url();
		$args  = array(
			'method'   => 'POST',
			'headers'  => function_exists( 'wi_node_realtime_json_headers' ) ? wi_node_realtime_json_headers() : array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode( $body ),
			'timeout'  => 15,
			'blocking' => false,
		);
		if ( function_exists( 'wi_node_wp_remote_post_json_logged' ) ) {
			wi_node_wp_remote_post_json_logged( $url, $args );
		} else {
			wp_remote_post( $url, $args );
		}
	}

	/**
	 * Best-effort landing-page CTA media extraction from a URL in the free text (#A1132).
	 * Type is inferred from the URL (youtube/mp4/image/other embeddable host).
	 *
	 * @param string $intent Raw (not lowercased) intent text, to preserve URL casing.
	 * @return array Sanitized-shape media frame ({type,url}), or empty array if no URL found.
	 */
	private static function extract_media_frame( $intent ) {
		// #A1136: Prefer an explicit YouTube URL when several links appear (mail CTA vs video).
		$urls = self::extract_urls_from_intent( $intent );
		if ( empty( $urls ) ) {
			return array();
		}
		foreach ( $urls as $url ) {
			$lower_url = strtolower( $url );
			if ( false !== strpos( $lower_url, 'youtube.com' ) || false !== strpos( $lower_url, 'youtu.be' ) ) {
				return array( 'type' => 'youtube', 'url' => $url );
			}
		}
		foreach ( $urls as $url ) {
			$lower_url = strtolower( $url );
			if ( preg_match( '/\.mp4(?:\?.*)?$/i', $url ) ) {
				return array( 'type' => 'mp4', 'url' => $url );
			}
			if ( preg_match( '/\.(?:png|jpe?g|gif|webp)(?:\?.*)?$/i', $url ) ) {
				return array( 'type' => 'image', 'url' => $url );
			}
			if ( false !== strpos( $lower_url, 'vimeo.com' ) ) {
				return array( 'type' => 'external', 'url' => $url );
			}
		}
		return array();
	}

	/**
	 * Collect http(s) URLs from free text (#A1136).
	 *
	 * @param string $intent Raw intent.
	 * @return string[]
	 */
	private static function extract_urls_from_intent( $intent ) {
		if ( ! preg_match_all( '#https?://[^\s"\'<>]+#i', (string) $intent, $m ) ) {
			return array();
		}
		$out = array();
		foreach ( $m[0] as $raw ) {
			$url = esc_url_raw( rtrim( $raw, '.,;)' ) );
			if ( '' !== $url ) {
				$out[] = $url;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Best-effort page-output-path extraction from free text (#A1132).
	 *
	 * @param string $lower Lowercased intent.
	 * @return string ''|page_builder
	 */
	private static function extract_page_path( $lower ) {
		if ( preg_match( '/\b(?:page builder|elementor|divi|beaver builder|oxygen|bricks|my own (?:page|builder))\b/', $lower ) ) {
			return 'page_builder';
		}
		return '';
	}

	/**
	 * Enable email_notiff_1..N; turn the rest off. Sets both the legacy on/off
	 * flag and the offset-schedule "enabled" flag so the two reminder systems
	 * (tab8 legacy checks vs. wi_mail_notif_get_offset()) never disagree (#A1132).
	 *
	 * @param object    $webinar      Campaign object (by ref).
	 * @param int|array $count_or_map 0–5 count (slots 1..N on), or a [num => bool] map.
	 */
	private static function apply_reminder_slots( $webinar, $count_or_map ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		if ( is_array( $count_or_map ) ) {
			for ( $i = 1; $i <= 5; $i++ ) {
				$on = ! empty( $count_or_map[ $i ] );
				$webinar->{"email_notiff_{$i}"}         = $on ? 'on' : 'off';
				$webinar->{"email_notiff_enabled_{$i}"} = $on ? 'on' : 'off';
			}
			return;
		}
		$count = max( 0, min( 5, (int) $count_or_map ) );
		for ( $i = 1; $i <= 5; $i++ ) {
			$on = ( $i <= $count );
			$webinar->{"email_notiff_{$i}"}         = $on ? 'on' : 'off';
			$webinar->{"email_notiff_enabled_{$i}"} = $on ? 'on' : 'off';
		}
	}

	/**
	 * Valid reminder frame preset ids (#A1132).
	 *
	 * @return array<int, string>
	 */
	public static function reminder_frame_presets() {
		return array( 'factory', 'all_before', 'all_after', 'mixed_4_1', 'custom' );
	}

	/**
	 * Sanitize a raw reminder-frame request into a preset id, or a clamped
	 * custom-offsets structure. Unknown/empty input falls back to 'factory'
	 * (the "prompt was silent" default — #A1132).
	 *
	 * @param string|array|object $raw Preset id, or {preset:'custom', offsets:{1:{value,unit,dir},...}}.
	 * @return string|array
	 */
	public static function sanitize_reminder_frame( $raw ) {
		if ( is_object( $raw ) ) {
			$raw = json_decode( wp_json_encode( $raw ), true );
		}
		if ( is_array( $raw ) ) {
			$preset = isset( $raw['preset'] ) ? sanitize_key( (string) $raw['preset'] ) : 'custom';
			if ( 'custom' !== $preset && in_array( $preset, self::reminder_frame_presets(), true ) ) {
				return $preset;
			}
			$offsets = isset( $raw['offsets'] ) && is_array( $raw['offsets'] ) ? $raw['offsets'] : array();
			return array(
				'preset'  => 'custom',
				'offsets' => self::sanitize_custom_reminder_offsets( $offsets ),
			);
		}
		$frame = sanitize_key( (string) $raw );
		return in_array( $frame, self::reminder_frame_presets(), true ) && 'custom' !== $frame ? $frame : 'factory';
	}

	/**
	 * Clamp a raw custom reminder-offsets map (slot 1–5) to safe values.
	 *
	 * @param array $offsets Raw [num => {value,unit,dir}] map.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sanitize_custom_reminder_offsets( $offsets ) {
		$out = array();
		for ( $num = 1; $num <= 5; $num++ ) {
			$raw   = isset( $offsets[ $num ] ) && is_array( $offsets[ $num ] ) ? $offsets[ $num ] : array();
			$unit  = isset( $raw['unit'] ) ? sanitize_key( (string) $raw['unit'] ) : 'hour';
			$dir   = isset( $raw['dir'] ) ? sanitize_key( (string) $raw['dir'] ) : 'before';
			$value = isset( $raw['value'] ) ? (int) $raw['value'] : 0;
			if ( ! in_array( $unit, array( 'min', 'hour', 'day' ), true ) ) {
				$unit = 'hour';
			}
			if ( ! in_array( $dir, array( 'before', 'after' ), true ) ) {
				$dir = 'before';
			}
			$out[ $num ] = array(
				'value'   => max( 0, min( 90, $value ) ),
				'unit'    => $unit,
				'dir'     => $dir,
				'enabled' => ! isset( $raw['enabled'] ) || filter_var( $raw['enabled'], FILTER_VALIDATE_BOOLEAN ),
			);
		}
		return $out;
	}

	/**
	 * Human-readable label for a sanitized reminder frame (admin JS + plan notes, #A1132).
	 *
	 * @param string|array $frame Sanitized frame (from sanitize_reminder_frame()).
	 * @return string
	 */
	public static function reminder_frame_label( $frame ) {
		if ( is_array( $frame ) ) {
			$daily = self::describe_daily_before_reminder_frame( $frame );
			if ( '' !== $daily ) {
				return $daily;
			}
			$single = self::describe_single_reminder_frame( $frame );
			if ( '' !== $single ) {
				return $single;
			}
			return __( 'Custom reminder schedule', 'webinar-ignition' );
		}
		$labels = array(
			'factory'    => __( 'Factory reminder schedule (WI defaults)', 'webinar-ignition' ),
			'all_before' => __( 'All 5 reminders before the webinar (7d/1d/1h/15m/5m)', 'webinar-ignition' ),
			'all_after'  => __( 'All 5 reminders after the webinar (replay follow-up)', 'webinar-ignition' ),
			'mixed_4_1'  => __( '4 reminders before the webinar + 1 replay reminder after', 'webinar-ignition' ),
		);
		return isset( $labels[ $frame ] ) ? $labels[ $frame ] : $labels['factory'];
	}

	/**
	 * Apply a reminder frame to a webinar (#A1132). Dispatches to the preset
	 * implementation; 'factory' only enables slots per wi_mail_notif_offset_defaults()
	 * without touching AI-generated copy/offsets that are already present.
	 *
	 * @param object       $webinar Campaign object.
	 * @param string|array $frame  Sanitized frame (see sanitize_reminder_frame()).
	 * @return object
	 */
	public static function apply_reminder_frame( $webinar, $frame = 'factory' ) {
		if ( ! is_object( $webinar ) ) {
			return $webinar;
		}
		$frame = self::sanitize_reminder_frame( $frame );

		if ( is_array( $frame ) ) {
			return self::apply_reminder_frame_custom( $webinar, $frame['offsets'] );
		}
		if ( 'all_before' === $frame ) {
			return self::apply_reminder_frame_all_before( $webinar );
		}
		if ( 'all_after' === $frame ) {
			return self::apply_reminder_frame_all_after( $webinar );
		}
		if ( 'mixed_4_1' === $frame ) {
			return self::apply_reminder_frame_mixed_4_1( $webinar );
		}
		return self::apply_reminder_frame_factory( $webinar );
	}

	/**
	 * factory preset: enable slots per wi_mail_notif_offset_defaults(); seed the
	 * default offset only where none is set yet — never overwrite AI-generated
	 * copy or an offset the wizard/AI already wrote (#A1132).
	 *
	 * @param object $webinar Campaign object.
	 * @return object
	 */
	private static function apply_reminder_frame_factory( $webinar ) {
		$defaults = function_exists( 'wi_mail_notif_offset_defaults' ) ? wi_mail_notif_offset_defaults() : array();
		$enabled_map = array();
		foreach ( $defaults as $num => $def ) {
			$enabled_map[ $num ] = ( 'on' === $def['enabled'] );
		}
		if ( ! empty( $enabled_map ) ) {
			self::apply_reminder_slots( $webinar, $enabled_map );
		}
		foreach ( $defaults as $num => $def ) {
			if ( ! isset( $webinar->{"email_notiff_offset_value_{$num}"} ) ) {
				$webinar->{"email_notiff_offset_value_{$num}"} = $def['value'];
			}
			if ( ! isset( $webinar->{"email_notiff_offset_unit_{$num}"} ) ) {
				$webinar->{"email_notiff_offset_unit_{$num}"} = $def['unit'];
			}
			if ( ! isset( $webinar->{"email_notiff_offset_dir_{$num}"} ) ) {
				$webinar->{"email_notiff_offset_dir_{$num}"} = $def['dir'];
			}
			if ( ! isset( $webinar->{"email_notiff_schedule_mode_{$num}"} ) ) {
				$webinar->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			}
		}
		return $webinar;
	}

	/**
	 * Apply the "5 mails before" reminder frame (#A1130 locked decision, #A1132 renamed):
	 * all 5 reminder slots scheduled relative to live start, offsets 7 days / 1 day /
	 * 1 hour / 15 minutes / 5 minutes before — no "after live" replay reminders. Reuses
	 * AI-generated 1-day / 1-hour reminder copy where present (shifted into their new
	 * slot numbers, since the shared AI prompt still only generates those two pre-live
	 * reminders) and fills the new 7-day / 15-minute / 5-minute slots with solid generic copy.
	 *
	 * @param object $webinar Campaign object.
	 * @return object
	 */
	private static function apply_reminder_frame_all_before( $webinar ) {
		// Old slot 1 (AI "1 day before" copy) → new slot 2. Old slot 2 (AI "1 hour
		// before" copy) → new slot 3. Both fall back to generic copy if unset.
		$carry_2 = array(
			'sbj'     => isset( $webinar->email_notiff_sbj_1 ) ? (string) $webinar->email_notiff_sbj_1 : '',
			'body'    => isset( $webinar->email_notiff_body_1 ) ? (string) $webinar->email_notiff_body_1 : '',
			'heading' => isset( $webinar->email_notiff_1_heading ) ? (string) $webinar->email_notiff_1_heading : '',
			'preview' => isset( $webinar->email_notiff_1_preview ) ? (string) $webinar->email_notiff_1_preview : '',
		);
		$carry_3 = array(
			'sbj'     => isset( $webinar->email_notiff_sbj_2 ) ? (string) $webinar->email_notiff_sbj_2 : '',
			'body'    => isset( $webinar->email_notiff_body_2 ) ? (string) $webinar->email_notiff_body_2 : '',
			'heading' => isset( $webinar->email_notiff_2_heading ) ? (string) $webinar->email_notiff_2_heading : '',
			'preview' => isset( $webinar->email_notiff_2_preview ) ? (string) $webinar->email_notiff_2_preview : '',
		);

		$join_link = '<p><a href="{WEBINARURL}">' . esc_html__( 'View webinar details', 'webinar-ignition' ) . '</a></p>';
		$copy      = array(
			1 => array(
				'sbj'     => __( '1 week to go: {TITLE}', 'webinar-ignition' ),
				'body'    => '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . __( 'Just one week until {TITLE} with {HOST}, on {DATE}.', 'webinar-ignition' ) . '</p>' . $join_link,
				'heading' => __( '1 week to go!', 'webinar-ignition' ),
				'preview' => __( 'Save the date. Your webinar is coming up...', 'webinar-ignition' ),
			),
			2 => array(
				'sbj'     => '' !== $carry_2['sbj'] ? $carry_2['sbj'] : __( 'Tomorrow: {TITLE}', 'webinar-ignition' ),
				'body'    => '' !== $carry_2['body'] ? $carry_2['body'] : ( '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . __( '{TITLE} with {HOST} is tomorrow.', 'webinar-ignition' ) . '</p>' . $join_link ),
				'heading' => '' !== $carry_2['heading'] ? $carry_2['heading'] : __( "Information On Tomorrow's Webinar", 'webinar-ignition' ),
				'preview' => '' !== $carry_2['preview'] ? $carry_2['preview'] : __( "Here's info on tomorrow's webinar...", 'webinar-ignition' ),
			),
			3 => array(
				'sbj'     => '' !== $carry_3['sbj'] ? $carry_3['sbj'] : __( 'Starting in 1 hour: {TITLE}', 'webinar-ignition' ),
				'body'    => '' !== $carry_3['body'] ? $carry_3['body'] : ( '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . __( '{TITLE} with {HOST} starts in 1 hour.', 'webinar-ignition' ) . '</p>' . $join_link ),
				'heading' => '' !== $carry_3['heading'] ? $carry_3['heading'] : __( 'Information On Your Webinar', 'webinar-ignition' ),
				'preview' => '' !== $carry_3['preview'] ? $carry_3['preview'] : __( "Here's info on today's webinar...", 'webinar-ignition' ),
			),
			4 => array(
				'sbj'     => __( '15 minutes to go: {TITLE}', 'webinar-ignition' ),
				'body'    => '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . __( '{TITLE} with {HOST} starts in 15 minutes.', 'webinar-ignition' ) . '</p>' . $join_link,
				'heading' => __( '15 minutes to go!', 'webinar-ignition' ),
				'preview' => __( 'Almost time: get ready to join...', 'webinar-ignition' ),
			),
			5 => array(
				'sbj'     => __( "We're live in 5 minutes: {TITLE}", 'webinar-ignition' ),
				'body'    => '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . __( '{TITLE} with {HOST} starts in 5 minutes.', 'webinar-ignition' ) . '</p>' . $join_link,
				'heading' => __( 'Starting in 5 minutes!', 'webinar-ignition' ),
				'preview' => __( "We're about to go live...", 'webinar-ignition' ),
			),
		);

		$offsets = array(
			1 => array( 'value' => 7, 'unit' => 'day' ),
			2 => array( 'value' => 1, 'unit' => 'day' ),
			3 => array( 'value' => 1, 'unit' => 'hour' ),
			4 => array( 'value' => 15, 'unit' => 'min' ),
			5 => array( 'value' => 5, 'unit' => 'min' ),
		);

		self::apply_reminder_slots( $webinar, array( 1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1 ) );
		for ( $num = 1; $num <= 5; $num++ ) {
			$webinar->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar->{"email_notiff_offset_dir_{$num}"}    = 'before';
			$webinar->{"email_notiff_offset_value_{$num}"}  = $offsets[ $num ]['value'];
			$webinar->{"email_notiff_offset_unit_{$num}"}   = $offsets[ $num ]['unit'];
			$webinar->{"email_notiff_sbj_{$num}"}           = $copy[ $num ]['sbj'];
			$webinar->{"email_notiff_body_{$num}"}          = $copy[ $num ]['body'];
			$webinar->{"email_notiff_{$num}_heading"}       = $copy[ $num ]['heading'];
			$webinar->{"email_notiff_{$num}_preview"}       = $copy[ $num ]['preview'];
		}

		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar = wi_mail_notif_sync_offset_mode_dates( $webinar );
		}
		$webinar->wi_mail_notif_ai_offset_migrated = 1;

		return $webinar;
	}

	/**
	 * all_after preset (#A1132): all 5 reminders scheduled after the live start —
	 * a replay/follow-up sequence for hosts who want zero pre-live nagging.
	 *
	 * @param object $webinar Campaign object.
	 * @return object
	 */
	private static function apply_reminder_frame_all_after( $webinar ) {
		$join_link = '<p><a href="{WEBINARURL}">' . esc_html__( 'Watch the replay', 'webinar-ignition' ) . '</a></p>';
		$copy      = array(
			1 => array( 'sbj' => __( 'Your replay is ready: {TITLE}', 'webinar-ignition' ), 'heading' => __( 'Your replay is ready!', 'webinar-ignition' ), 'preview' => __( "In case you missed it: here's the replay...", 'webinar-ignition' ) ),
			2 => array( 'sbj' => __( "Did you catch {TITLE}?", 'webinar-ignition' ), 'heading' => __( 'Still available: the replay', 'webinar-ignition' ), 'preview' => __( 'The replay of {TITLE} is still up...', 'webinar-ignition' ) ),
			3 => array( 'sbj' => __( 'Last chance soon: {TITLE} replay', 'webinar-ignition' ), 'heading' => __( 'Replay closing soon', 'webinar-ignition' ), 'preview' => __( "Don't miss the replay before it's gone...", 'webinar-ignition' ) ),
			4 => array( 'sbj' => __( 'Reminder: {TITLE} replay', 'webinar-ignition' ), 'heading' => __( 'A quick reminder', 'webinar-ignition' ), 'preview' => __( 'Still time to watch the replay...', 'webinar-ignition' ) ),
			5 => array( 'sbj' => __( 'Final call: {TITLE} replay closes today', 'webinar-ignition' ), 'heading' => __( 'Final call', 'webinar-ignition' ), 'preview' => __( 'The replay closes today...', 'webinar-ignition' ) ),
		);
		$offsets = array(
			1 => array( 'value' => 1, 'unit' => 'hour' ),
			2 => array( 'value' => 1, 'unit' => 'day' ),
			3 => array( 'value' => 2, 'unit' => 'day' ),
			4 => array( 'value' => 4, 'unit' => 'day' ),
			5 => array( 'value' => 7, 'unit' => 'day' ),
		);
		self::apply_reminder_slots( $webinar, array( 1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1 ) );
		for ( $num = 1; $num <= 5; $num++ ) {
			$webinar->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar->{"email_notiff_offset_dir_{$num}"}    = 'after';
			$webinar->{"email_notiff_offset_value_{$num}"}  = $offsets[ $num ]['value'];
			$webinar->{"email_notiff_offset_unit_{$num}"}   = $offsets[ $num ]['unit'];
			$webinar->{"email_notiff_sbj_{$num}"}           = $copy[ $num ]['sbj'];
			$webinar->{"email_notiff_body_{$num}"}          = '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . $copy[ $num ]['heading'] . '</p>' . $join_link;
			$webinar->{"email_notiff_{$num}_heading"}       = $copy[ $num ]['heading'];
			$webinar->{"email_notiff_{$num}_preview"}       = $copy[ $num ]['preview'];
		}
		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar = wi_mail_notif_sync_offset_mode_dates( $webinar );
		}
		$webinar->wi_mail_notif_ai_offset_migrated = 1;
		return $webinar;
	}

	/**
	 * mixed_4_1 preset (#A1132): 4 pre-live reminders (1 day/1 hour/15 min/5 min before)
	 * plus 1 post-live replay reminder (1 day after).
	 *
	 * @param object $webinar Campaign object.
	 * @return object
	 */
	private static function apply_reminder_frame_mixed_4_1( $webinar ) {
		$join_link = '<p><a href="{WEBINARURL}">' . esc_html__( 'View webinar details', 'webinar-ignition' ) . '</a></p>';
		$copy      = array(
			1 => array( 'sbj' => __( 'Tomorrow: {TITLE}', 'webinar-ignition' ), 'heading' => __( "Information On Tomorrow's Webinar", 'webinar-ignition' ), 'preview' => __( "Here's info on tomorrow's webinar...", 'webinar-ignition' ), 'link' => $join_link ),
			2 => array( 'sbj' => __( 'Starting in 1 hour: {TITLE}', 'webinar-ignition' ), 'heading' => __( 'Information On Your Webinar', 'webinar-ignition' ), 'preview' => __( "Here's info on today's webinar...", 'webinar-ignition' ), 'link' => $join_link ),
			3 => array( 'sbj' => __( '15 minutes to go: {TITLE}', 'webinar-ignition' ), 'heading' => __( '15 minutes to go!', 'webinar-ignition' ), 'preview' => __( 'Almost time: get ready to join...', 'webinar-ignition' ), 'link' => $join_link ),
			4 => array( 'sbj' => __( "We're live in 5 minutes: {TITLE}", 'webinar-ignition' ), 'heading' => __( 'Starting in 5 minutes!', 'webinar-ignition' ), 'preview' => __( "We're about to go live...", 'webinar-ignition' ), 'link' => $join_link ),
			5 => array( 'sbj' => __( 'Your replay is ready: {TITLE}', 'webinar-ignition' ), 'heading' => __( 'Your replay is ready!', 'webinar-ignition' ), 'preview' => __( "In case you missed it: here's the replay...", 'webinar-ignition' ), 'link' => '<p><a href="{WEBINARURL}">' . esc_html__( 'Watch the replay', 'webinar-ignition' ) . '</a></p>' ),
		);
		$offsets = array(
			1 => array( 'value' => 1, 'unit' => 'day', 'dir' => 'before' ),
			2 => array( 'value' => 1, 'unit' => 'hour', 'dir' => 'before' ),
			3 => array( 'value' => 15, 'unit' => 'min', 'dir' => 'before' ),
			4 => array( 'value' => 5, 'unit' => 'min', 'dir' => 'before' ),
			5 => array( 'value' => 1, 'unit' => 'day', 'dir' => 'after' ),
		);
		self::apply_reminder_slots( $webinar, array( 1 => 1, 2 => 1, 3 => 1, 4 => 1, 5 => 1 ) );
		for ( $num = 1; $num <= 5; $num++ ) {
			$webinar->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar->{"email_notiff_offset_dir_{$num}"}    = $offsets[ $num ]['dir'];
			$webinar->{"email_notiff_offset_value_{$num}"}  = $offsets[ $num ]['value'];
			$webinar->{"email_notiff_offset_unit_{$num}"}   = $offsets[ $num ]['unit'];
			$webinar->{"email_notiff_sbj_{$num}"}           = $copy[ $num ]['sbj'];
			$webinar->{"email_notiff_body_{$num}"}          = '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . $copy[ $num ]['heading'] . '</p>' . $copy[ $num ]['link'];
			$webinar->{"email_notiff_{$num}_heading"}       = $copy[ $num ]['heading'];
			$webinar->{"email_notiff_{$num}_preview"}       = $copy[ $num ]['preview'];
		}
		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar = wi_mail_notif_sync_offset_mode_dates( $webinar );
		}
		$webinar->wi_mail_notif_ai_offset_migrated = 1;
		return $webinar;
	}

	/**
	 * custom preset (#A1132, copy injection #A1134): caller-supplied, clamped per-slot
	 * offsets. Pre-live slot copy is left untouched (whatever the AI/wizard already
	 * wrote); enabled after-live slots get replay-style copy injected, since the shared
	 * AI prompt only ever generates pre-live (1 day/1 hour) reminder copy and an "after"
	 * slot left alone would otherwise carry blank or pre-live-worded copy.
	 *
	 * @param object $webinar Campaign object.
	 * @param array  $offsets Sanitized [num => {value,unit,dir,enabled}] map.
	 * @return object
	 */
	private static function apply_reminder_frame_custom( $webinar, $offsets ) {
		$enabled_map = array();
		foreach ( $offsets as $num => $off ) {
			$enabled_map[ $num ] = ! empty( $off['enabled'] );
		}
		self::apply_reminder_slots( $webinar, $enabled_map );

		$after_index = 0;
		foreach ( $offsets as $num => $off ) {
			$webinar->{"email_notiff_schedule_mode_{$num}"} = 'offset';
			$webinar->{"email_notiff_offset_dir_{$num}"}    = $off['dir'];
			$webinar->{"email_notiff_offset_value_{$num}"}  = $off['value'];
			$webinar->{"email_notiff_offset_unit_{$num}"}   = $off['unit'];

			if ( 'after' === $off['dir'] && ! empty( $off['enabled'] ) ) {
				$after_index++;
				$copy = self::replay_reminder_copy( $after_index );
				$webinar->{"email_notiff_sbj_{$num}"}     = $copy['sbj'];
				$webinar->{"email_notiff_body_{$num}"}    = $copy['body'];
				$webinar->{"email_notiff_{$num}_heading"} = $copy['heading'];
				$webinar->{"email_notiff_{$num}_preview"} = $copy['preview'];
			}
		}
		if ( function_exists( 'wi_mail_notif_sync_offset_mode_dates' ) ) {
			$webinar = wi_mail_notif_sync_offset_mode_dates( $webinar );
		}
		$webinar->wi_mail_notif_ai_offset_migrated = 1;
		return $webinar;
	}

	/**
	 * Replay-style copy for an after-live reminder slot, by chronological position
	 * among the enabled after-slots (1st, 2nd, …) — same wording ladder as the
	 * all_after preset (#A1134, shared so the two presets read consistently).
	 *
	 * @param int $position 1-based position among enabled after-live slots.
	 * @return array{sbj:string,body:string,heading:string,preview:string}
	 */
	private static function replay_reminder_copy( $position ) {
		$join_link = '<p><a href="{WEBINARURL}">' . esc_html__( 'Watch the replay', 'webinar-ignition' ) . '</a></p>';
		$ladder    = array(
			1 => array( 'sbj' => __( 'Your replay is ready: {TITLE}', 'webinar-ignition' ), 'heading' => __( 'Your replay is ready!', 'webinar-ignition' ), 'preview' => __( "In case you missed it: here's the replay...", 'webinar-ignition' ) ),
			2 => array( 'sbj' => __( 'Did you catch {TITLE}?', 'webinar-ignition' ), 'heading' => __( 'Still available: the replay', 'webinar-ignition' ), 'preview' => __( 'The replay of {TITLE} is still up...', 'webinar-ignition' ) ),
			3 => array( 'sbj' => __( 'Last chance soon: {TITLE} replay', 'webinar-ignition' ), 'heading' => __( 'Replay closing soon', 'webinar-ignition' ), 'preview' => __( "Don't miss the replay before it's gone...", 'webinar-ignition' ) ),
			4 => array( 'sbj' => __( 'Reminder: {TITLE} replay', 'webinar-ignition' ), 'heading' => __( 'A quick reminder', 'webinar-ignition' ), 'preview' => __( 'Still time to watch the replay...', 'webinar-ignition' ) ),
			5 => array( 'sbj' => __( 'Final call: {TITLE} replay closes today', 'webinar-ignition' ), 'heading' => __( 'Final call', 'webinar-ignition' ), 'preview' => __( 'The replay closes today...', 'webinar-ignition' ) ),
		);
		$position = max( 1, min( 5, (int) $position ) );
		$slot     = $ladder[ $position ];
		return array(
			'sbj'     => $slot['sbj'],
			'body'    => '<p>' . __( 'Hi {FULLNAME},', 'webinar-ignition' ) . '</p><p>' . $slot['heading'] . '</p>' . $join_link,
			'heading' => $slot['heading'],
			'preview' => $slot['preview'],
		);
	}

	/**
	 * Sanitize a raw AI/agent media-frame request for the landing-page CTA (#A1132).
	 *
	 * @param mixed $raw {type: mp4|attachment|youtube|external|image, url|attachment_id}.
	 * @return array Sanitized frame, or empty array if invalid/absent.
	 */
	public static function sanitize_media_frame( $raw ) {
		if ( is_object( $raw ) ) {
			$raw = json_decode( wp_json_encode( $raw ), true );
		}
		if ( ! is_array( $raw ) || empty( $raw['type'] ) ) {
			return array();
		}
		$type = sanitize_key( (string) $raw['type'] );
		if ( ! in_array( $type, array( 'mp4', 'attachment', 'youtube', 'external', 'image' ), true ) ) {
			return array();
		}
		if ( 'attachment' === $type ) {
			$attachment_id = isset( $raw['attachment_id'] ) ? absint( $raw['attachment_id'] ) : 0;
			if ( $attachment_id < 1 ) {
				return array();
			}
			return array( 'type' => $type, 'attachment_id' => $attachment_id );
		}
		$url = isset( $raw['url'] ) ? esc_url_raw( (string) $raw['url'] ) : '';
		if ( '' === $url ) {
			return array();
		}
		return array( 'type' => $type, 'url' => $url );
	}

	/**
	 * Human-readable label for a sanitized media frame (admin JS + plan notes, #A1132).
	 *
	 * @param array $media Sanitized media frame (from sanitize_media_frame()).
	 * @return string Empty when no media frame is set.
	 */
	public static function media_frame_label( $media ) {
		if ( empty( $media['type'] ) ) {
			return '';
		}
		$labels = array(
			'mp4'        => __( 'MP4 video URL as CTA', 'webinar-ignition' ),
			'attachment' => __( 'Uploaded media-library video as CTA', 'webinar-ignition' ),
			'youtube'    => __( 'YouTube video as CTA', 'webinar-ignition' ),
			'external'   => __( 'External video embed as CTA', 'webinar-ignition' ),
			'image'      => __( 'Image as CTA', 'webinar-ignition' ),
		);
		return isset( $labels[ $media['type'] ] ) ? $labels[ $media['type'] ] : '';
	}

	/**
	 * Apply a sanitized media frame onto the landing-page CTA fields (#A1132). Maps
	 * onto the existing lp_cta_* fields the wizard/tab3 UI already reads and writes —
	 * mp4/attachment become an html5 CTA video, youtube/external become an iframe
	 * embed (via WI_AI_Generator::build_video_embed_from_url(), made public for this),
	 * image sets the CTA image.
	 *
	 * @param object $webinar Campaign object.
	 * @param array  $frame   Sanitized frame (from sanitize_media_frame()).
	 * @return object
	 */
	public static function apply_media_frame( $webinar, $frame ) {
		if ( ! is_object( $webinar ) || empty( $frame['type'] ) ) {
			return $webinar;
		}
		if ( 'mp4' === $frame['type'] && ! empty( $frame['url'] ) ) {
			$webinar->lp_cta_type       = 'video';
			$webinar->lp_cta_video_url  = $frame['url'];
			$webinar->lp_cta_video_code = '';
			return $webinar;
		}
		if ( 'attachment' === $frame['type'] && ! empty( $frame['attachment_id'] ) ) {
			$url = wp_get_attachment_url( (int) $frame['attachment_id'] );
			if ( $url ) {
				$webinar->lp_cta_type       = 'video';
				$webinar->lp_cta_video_url  = esc_url_raw( $url );
				$webinar->lp_cta_video_code = '';
			}
			return $webinar;
		}
		if ( in_array( $frame['type'], array( 'youtube', 'external' ), true ) && ! empty( $frame['url'] ) ) {
			$embed = class_exists( 'WI_AI_Generator' ) ? WI_AI_Generator::get_instance()->build_video_embed_from_url( $frame['url'] ) : '';
			if ( '' !== $embed ) {
				$webinar->lp_cta_type       = 'video';
				$webinar->lp_cta_video_code = $embed;
				$webinar->lp_cta_video_url  = '';
			}
			return $webinar;
		}
		if ( 'image' === $frame['type'] && ! empty( $frame['url'] ) ) {
			$webinar->lp_cta_type  = 'image';
			$webinar->lp_cta_image = $frame['url'];
		}
		return $webinar;
	}

	/**
	 * Sanitize the AI-create page-output path with a capability clamp: only a
	 * manage_options user may choose "page_builder" (agent create can otherwise
	 * only ever produce what a privileged admin could do by hand — #A1132, mirrors
	 * the kernel's own admin-only invoke gate).
	 *
	 * @param string $raw Requested path.
	 * @return string 'standard'|'page_builder'
	 */
	public static function sanitize_page_path( $raw ) {
		$path = function_exists( 'wi_sanitize_ai_page_output_path' ) ? wi_sanitize_ai_page_output_path( $raw ) : 'standard';
		if ( 'page_builder' === $path && ! current_user_can( 'manage_options' ) ) {
			return 'standard';
		}
		return $path;
	}

	/**
	 * Whether a campaign object is an evergreen/auto webinar (camtype "auto"/"evergreen"
	 * or webinar_type "evergreen"). Used for format-dependency guards.
	 *
	 * @param object $webinar Campaign object.
	 * @return bool
	 */
	private static function webinar_is_evergreen( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		// camtype covers 'auto', 'evergreen', and the AI clone forms ('aievergreen', 'autowebinar').
		// 'ailive'/'new' (live) never match /auto|evergreen/.
		$camtype = isset( $webinar->camtype ) ? strtolower( (string) $webinar->camtype ) : '';
		if ( '' !== $camtype && preg_match( '/auto|evergreen/', $camtype ) ) {
			return true;
		}
		$wtype = isset( $webinar->webinar_type ) ? strtolower( (string) $webinar->webinar_type ) : '';
		if ( 'evergreen' === $wtype ) {
			return true;
		}
		// The campaign OBJECT (option) often carries no camtype — the authoritative value lives on
		// the wp_webinarignition table row. Fall back to it when the object is ambiguous.
		if ( '' === $camtype && ! empty( $webinar->id ) ) {
			global $wpdb;
			$db_type = $wpdb->get_var( $wpdb->prepare( "SELECT camtype FROM {$wpdb->prefix}webinarignition WHERE id = %d", (int) $webinar->id ) );
			if ( is_string( $db_type ) && preg_match( '/auto|evergreen/', strtolower( $db_type ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether this campaign carries the evergreen/Auto CTA block cta_settings writes ("Auto
	 * Webinar Actions", tab2). Reads the SAME gate the editor uses (webinarignition_is_auto:
	 * webinar_date === 'AUTO') plus the camtype-based evergreen test, so the agent never writes
	 * the evergreen CTA fields onto a live campaign where nobody would ever see them.
	 *
	 * @param object $webinar Campaign object.
	 * @return bool
	 */
	private static function campaign_is_auto_cta( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		// F5 (Prüfer 2026-09-12): align with the editor's OWN display gate for the whole
		// "Auto Webinar Actions" section (UI/app/tab2.php: `if ( webinarignition_is_auto(...) )`),
		// i.e. webinar_date === 'AUTO'. The previous broader camtype test also matched
		// evergreen-classified campaigns whose editor never shows this block — writing there
		// would be a change nobody can ever see. Only the exact gate may be written.
		if ( function_exists( 'webinarignition_is_auto' ) ) {
			return (bool) webinarignition_is_auto( $webinar );
		}
		return self::webinar_is_evergreen( $webinar );
	}

	/**
	 * #evergreen-date (2026-09-07): an evergreen/auto webinar must carry the literal marker
	 * 'AUTO' in webinar_date — webinarignition_is_auto() is nothing but that comparison. A
	 * fixed calendar day on an evergreen would (a) hide the "Instant Access" option on the
	 * registration page (is_auto false) and (b) land new leads in the live lead table instead
	 * of the evergreen one. This is the central safety net: enforced at the END of every
	 * evergreen build, so neither the AI generator's "+2 days" live stamp nor a start_date /
	 * start_offset_days arg can leave a fixed date on an evergreen. Leaves the schedule
	 * (auto_today/blocks) untouched.
	 *
	 * @param object $webinar Campaign object.
	 * @return bool True when the AUTO marker was (re)written.
	 */
	private static function ensure_evergreen_auto_marker( $webinar ) {
		if ( ! is_object( $webinar ) || ! self::webinar_is_evergreen( $webinar ) ) {
			return false;
		}
		$changed = false;
		// Defensive: an older campaign may not carry these properties at all — reading a
		// missing one raised a PHP warning on the schedule_settings path (2026-09-12).
		if ( ! isset( $webinar->webinar_date ) || (string) $webinar->webinar_date !== 'AUTO' ) {
			$webinar->webinar_date = 'AUTO';
			$changed               = true;
		}
		if ( ! isset( $webinar->webinar_date_submit ) || (string) $webinar->webinar_date_submit !== 'AUTO' ) {
			$webinar->webinar_date_submit = 'AUTO';
			$changed                      = true;
		}
		return $changed;
	}

	/**
	 * @param object $webinar Campaign object.
	 * @param string $video   100ms|daily|daily_integration|embed|youtube|'' (daily* → Daily live room,
	 *                        evergreen downgrades to the recorded path, exactly like 100ms).
	 */
	private static function apply_video_choice( $webinar, $video ) {
		if ( ! is_object( $webinar ) || '' === $video ) {
			return;
		}
		if ( '100ms' === $video ) {
			// #A-14 format dependency (hard guard): the 100ms Studio is a LIVE-only room. An
			// evergreen/auto webinar plays a recorded video on a schedule — 100ms cannot run there.
			// Refuse the incompatible combo and fall through to the recorded/embed video path so the
			// evergreen webinar still has a valid player instead of a broken live-room integration.
			if ( self::webinar_is_evergreen( $webinar ) ) {
				self::agent_debug_log( 'H14', 'apply_video_choice', 'evergreen_100ms_downgraded', array( 'id' => isset( $webinar->id ) ? (int) $webinar->id : 0 ) );
				$webinar->video_integration         = 'embeded_video';
				$webinar->webinar_video_type_toggle = 'iframe';
				return;
			}
			// #A-license guard: 100ms is a paid room; a site whose license does not include it
			// cannot actually run the integration. Refuse the incompatible combo and fall through
			// to the recorded/embed video path so the webinar still has a valid player instead of
			// a broken/upgrade-walled 100ms room.
			$license_allows_100ms = true;
			if ( function_exists( 'wi_agent_site_can_use_100ms' ) ) {
				$license_allows_100ms = (bool) wi_agent_site_can_use_100ms();
			} elseif ( function_exists( 'wi_license_includes_100ms_admin_ui' ) ) {
				$license_allows_100ms = (bool) wi_license_includes_100ms_admin_ui();
			}
			if ( false === $license_allows_100ms ) {
				self::agent_debug_log( 'H14', 'apply_video_choice', 'license_100ms_downgraded', array( 'id' => isset( $webinar->id ) ? (int) $webinar->id : 0 ) );
				$webinar->video_integration         = 'embeded_video';
				$webinar->webinar_video_type_toggle = 'iframe';
				return;
			}
			// #A1130: '100_ms_integration' is the canonical value the UI and the strict-equality
			// provisioning checks in callback2.php expect; 'video_sdk' is a legacy DB value only
			// recognized by a handful of normalization/inference helpers.
			$webinar->video_integration         = '100_ms_integration';
			$webinar->webinar_video_type_toggle = 'iframe';
			$webinar->wi_streaming_use_global   = 'no';
			return;
		}
		if ( 'daily' === $video || 'daily_integration' === $video ) {
			// Daily is a LIVE-only room, exactly like 100ms: an evergreen/auto webinar plays a
			// recorded video on a schedule, so a Daily room cannot run there. Same guard, same
			// fall-through to the recorded/embed path so the evergreen webinar keeps a valid player.
			if ( self::webinar_is_evergreen( $webinar ) ) {
				self::agent_debug_log( 'H14', 'apply_video_choice', 'evergreen_daily_downgraded', array( 'id' => isset( $webinar->id ) ? (int) $webinar->id : 0 ) );
				$webinar->video_integration         = 'embeded_video';
				$webinar->webinar_video_type_toggle = 'iframe';
				return;
			}
			// Same licence gate as 100ms (Daily is a second live-room provider on the same plans):
			// a site whose licence does not include Daily cannot actually run the room.
			$license_allows_daily = true;
			if ( function_exists( 'wi_license_includes_daily_live_player' ) ) {
				$license_allows_daily = (bool) wi_license_includes_daily_live_player();
			}
			if ( false === $license_allows_daily ) {
				self::agent_debug_log( 'H14', 'apply_video_choice', 'license_daily_downgraded', array( 'id' => isset( $webinar->id ) ? (int) $webinar->id : 0 ) );
				$webinar->video_integration         = 'embeded_video';
				$webinar->webinar_video_type_toggle = 'iframe';
				return;
			}
			$webinar->video_integration         = 'daily_integration';
			$webinar->webinar_video_type_toggle = 'iframe';
			// Same as the 100ms branch: pin the campaign to its own source, so the site-wide
			// streaming profile cannot overwrite Daily at render time (wi-100ms-streaming reads
			// wi_streaming_use_global === 'yes' and would swap the room back to the global type).
			$webinar->wi_streaming_use_global   = 'no';
			return;
		}
		if ( 'embed' === $video || 'youtube' === $video ) {
			$webinar->video_integration         = 'embeded_video';
			$webinar->webinar_video_type_toggle = 'iframe';
		}
	}

	/**
	 * Apply an embedded-video source to the live room: EITHER a full iframe embed code
	 * (the customer pastes "<iframe …>") OR a YouTube/Vimeo link (watch?v=, youtu.be/, vimeo.com/).
	 * Works for the FREE licence too — unlike 100ms. The embed is stored in webinar_live_video
	 * and the source type is set to embedded/iframe.
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param mixed  $raw     Embed code or YouTube/Vimeo link.
	 * @return bool True when a source was applied.
	 */
	private static function apply_embed_source( $webinar, $raw ) {
		if ( ! is_object( $webinar ) || ! is_string( $raw ) ) {
			return false;
		}
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return false;
		}

		// Full iframe embed code pasted directly.
		if ( preg_match( '/<iframe\b/i', $raw ) ) {
			$embed = function_exists( 'wi_sanitize_live_video_embed_code' ) ? wi_sanitize_live_video_embed_code( $raw ) : wp_kses( $raw, wp_kses_allowed_html( 'post' ) );
			// An iframe has no text content, so check the tag survived sanitization — not strip_tags.
			if ( false === stripos( $embed, '<iframe' ) ) {
				return false;
			}
			$webinar->webinar_live_video        = $embed;
			$webinar->video_integration         = 'embeded_video';
			$webinar->webinar_video_type_toggle = 'iframe';
			return true;
		}

		// Otherwise treat it as a URL (YouTube/Vimeo) and build the embed.
		$url   = esc_url_raw( $raw );
		$embed = ( '' !== $url && class_exists( 'WI_AI_Generator' ) ) ? WI_AI_Generator::get_instance()->build_video_embed_from_url( $url ) : '';
		if ( '' === $embed ) {
			return false;
		}
		$webinar->webinar_live_video        = $embed;
		$webinar->video_integration         = 'embeded_video';
		$webinar->webinar_video_type_toggle = 'iframe';
		$webinar->wi_agent_youtube_url      = $url;
		return true;
	}

	/**
	 * Normalize a weekday token to the 3-letter lowercase short form WI stores in
	 * auto_weekdays_{n} ('mon'..'sun'). Accepts EN/DE long+short names and numbers (1=Mon).
	 *
	 * @param string $raw Weekday token.
	 * @return string 'mon'..'sun' or '' when unrecognized.
	 */
	private static function normalize_weekday_short( $raw ) {
		$k = strtolower( trim( (string) $raw ) );
		if ( '' === $k ) {
			return '';
		}
		$map = array(
			'mon' => 'mon', 'monday' => 'mon', 'montag' => 'mon', 'mo' => 'mon', '1' => 'mon',
			'tue' => 'tue', 'tues' => 'tue', 'tuesday' => 'tue', 'dienstag' => 'tue', 'di' => 'tue', '2' => 'tue',
			'wed' => 'wed', 'wednesday' => 'wed', 'mittwoch' => 'wed', 'mi' => 'wed', '3' => 'wed',
			'thu' => 'thu', 'thur' => 'thu', 'thurs' => 'thu', 'thursday' => 'thu', 'donnerstag' => 'thu', 'do' => 'thu', '4' => 'thu',
			'fri' => 'fri', 'friday' => 'fri', 'freitag' => 'fri', 'fr' => 'fri', '5' => 'fri',
			'sat' => 'sat', 'saturday' => 'sat', 'samstag' => 'sat', 'sonnabend' => 'sat', 'sa' => 'sat', '6' => 'sat',
			'sun' => 'sun', 'sunday' => 'sun', 'sonntag' => 'sun', 'so' => 'sun', '7' => 'sun', '0' => 'sun',
		);
		return isset( $map[ $k ] ) ? $map[ $k ] : '';
	}

	/**
	 * Normalize a time token to the 24h H:i form WI stores in auto_time_{n}.
	 * Accepts "10", "10:00", "10.30", "18:00 Uhr", "6 pm". Returns '' when unusable.
	 *
	 * @param string $raw Time token.
	 * @return string 'H:i' or ''.
	 */
	private static function sanitize_schedule_time( $raw ) {
		$s = strtolower( trim( (string) $raw ) );
		if ( '' === $s || 'no' === $s ) {
			return '';
		}
		$pm = ( false !== strpos( $s, 'pm' ) );
		$am = ( false !== strpos( $s, 'am' ) );
		if ( ! preg_match( '/(\d{1,2})(?:[:.h](\d{1,2}))?/', $s, $m ) ) {
			return '';
		}
		$h = (int) $m[1];
		$min = isset( $m[2] ) ? (int) $m[2] : 0;
		if ( $pm && $h < 12 ) {
			$h += 12;
		}
		if ( $am && 12 === $h ) {
			$h = 0;
		}
		if ( $h < 0 || $h > 23 || $min < 0 || $min > 59 ) {
			return '';
		}
		return sprintf( '%02d:%02d', $h, $min );
	}

	/**
	 * #A-17 Evergreen schedule: set the Registration → Auto-Webinar-Termine fields programmatically.
	 *
	 * Fields (per the real campaign object): auto_today ('yes'/'no' instant access), the three fixed
	 * time-blocks auto_time_1..3 ('H:i' or 'no' = off), per-block days auto_weekdays_1..3 (array of
	 * 'mon'..'sun'), and the global weekday gate auto_monday..auto_sunday ('yes'/'no'). A block is
	 * disabled by setting its time to 'no' AND emptying its weekday array (the "reject all weekdays
	 * disables the block" mechanism). The global toggle gates every block, so it is set to the UNION
	 * of all per-block days — a per-block day only fires when its global toggle is 'yes'.
	 *
	 * Only applies to evergreen/auto webinars (a no-op on live campaigns).
	 *
	 * @param object $webinar  Campaign object.
	 * @param array  $schedule {instant_access?:bool, blocks?:[{time:string, weekdays:string[]}, ...]}.
	 * @return array Change log tokens (empty when nothing applied).
	 */
	private static function apply_evergreen_schedule( $webinar, $schedule ) {
		if ( ! is_object( $webinar ) || ! self::webinar_is_evergreen( $webinar ) ) {
			return array();
		}
		// #evergreen-date: an evergreen schedule must never keep a fixed start date. The AUTO
		// marker is what webinarignition_is_auto() reads, and a schedule only makes sense on an
		// evergreen — so applying one always (re)states the marker.
		$webinar->webinar_date        = 'AUTO';
		$webinar->webinar_date_submit = 'AUTO';
		$schedule = is_array( $schedule ) ? $schedule : array();
		$changed  = array();

		if ( array_key_exists( 'instant_access', $schedule ) ) {
			$webinar->auto_today = ! empty( $schedule['instant_access'] ) ? 'yes' : 'no';
			$changed[]           = 'instant_access:' . $webinar->auto_today;
		}

		// #evergreen-tz (2026-09-13): the recurring air-times' own timezone. Applied BEFORE the
		// empty-blocks early return below on purpose: a host may only correct the zone of an
		// existing schedule, without repeating every block. sanitize_evergreen_schedule_arg()
		// already validated it (invalid -> key absent), so only a real IANA id reaches here.
		if ( isset( $schedule['timezone'] ) && '' !== (string) $schedule['timezone'] ) {
			$webinar->webinar_timezone = (string) $schedule['timezone'];
			$changed[]                 = 'timezone:' . $webinar->webinar_timezone;
		}

		$blocks = ( isset( $schedule['blocks'] ) && is_array( $schedule['blocks'] ) ) ? array_values( $schedule['blocks'] ) : array();
		if ( empty( $blocks ) ) {
			return $changed;
		}

		$valid = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
		$union = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$time_key = 'auto_time_' . $i;
			$days_key = 'auto_weekdays_' . $i;
			$block    = ( isset( $blocks[ $i - 1 ] ) && is_array( $blocks[ $i - 1 ] ) ) ? $blocks[ $i - 1 ] : null;

			$time = ( null !== $block && isset( $block['time'] ) ) ? self::sanitize_schedule_time( (string) $block['time'] ) : '';
			$days = array();
			if ( null !== $block && isset( $block['weekdays'] ) && is_array( $block['weekdays'] ) ) {
				foreach ( $block['weekdays'] as $d ) {
					$short = self::normalize_weekday_short( (string) $d );
					if ( '' !== $short && in_array( $short, $valid, true ) && ! in_array( $short, $days, true ) ) {
						$days[] = $short;
					}
				}
			}

			// No block, no time, or rejecting all weekdays => block OFF.
			if ( null === $block || '' === $time || empty( $days ) ) {
				$webinar->{$time_key} = 'no';
				$webinar->{$days_key} = array();
				$changed[]            = 'block' . $i . ':off';
				continue;
			}

			$webinar->{$time_key} = $time;
			$webinar->{$days_key} = $days;
			$union                = array_merge( $union, $days );
			$changed[]            = 'block' . $i . ':' . $time . '[' . implode( ',', $days ) . ']';
		}

		// Global weekday gate = union of all active per-block days AND the Powerup extra times'
		// days — ONE derivation (evergreen_refresh_weekday_gate), so a day that any block or
		// extra time lists always fires.
		self::evergreen_refresh_weekday_gate( $webinar );

		return $changed;
	}

	/**
	 * Sanitize a schedule tool arg into {instant_access?:bool, timezone?:string, blocks:[{time,weekdays[]}]}.
	 *
	 * @param mixed $raw Raw schedule arg.
	 * @return array Empty array when nothing usable.
	 */
	private static function sanitize_evergreen_schedule_arg( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$out = array();
		if ( array_key_exists( 'instant_access', $raw ) ) {
			$out['instant_access'] = filter_var( $raw['instant_access'], FILTER_VALIDATE_BOOLEAN );
		}
		// #evergreen-tz (2026-09-13): the recurring air-times carry their own IANA timezone — the
		// missing field that left an evergreen schedule in the SITE default whenever the host
		// named the participant zone (measured: apache #22, "18:00 Europe/Berlin" stored as
		// America/Panama). Validated with the SAME helper start_timezone uses; an invalid value is
		// ignored here (never written, never a crash), so start_timezone/previous value survives.
		if ( isset( $raw['timezone'] ) && is_scalar( $raw['timezone'] ) ) {
			$wi_sched_tz = self::sanitize_agent_timezone_arg( $raw['timezone'] );
			if ( '' !== $wi_sched_tz ) {
				$out['timezone'] = $wi_sched_tz;
			}
		}
		if ( isset( $raw['blocks'] ) && is_array( $raw['blocks'] ) ) {
			$blocks = array();
			foreach ( array_values( $raw['blocks'] ) as $b ) {
				if ( ! is_array( $b ) ) {
					$blocks[] = null;
					continue;
				}
				$wk = array();
				if ( isset( $b['weekdays'] ) && is_array( $b['weekdays'] ) ) {
					foreach ( $b['weekdays'] as $d ) {
						$wk[] = sanitize_text_field( (string) $d );
					}
				}
				$blocks[] = array(
					'time'     => isset( $b['time'] ) ? sanitize_text_field( (string) $b['time'] ) : '',
					'weekdays' => $wk,
				);
			}
			$out['blocks'] = array_slice( $blocks, 0, 3 );
		}
		return $out;
	}

	/**
	 * Honest refusal for an unreadable "schedule" argument (MCP-Smoke-Test 2026-09-13).
	 *
	 * A weekday the scheduler does not know ("funday") used to fall through
	 * normalize_weekday_short() to '' and the whole block was silently switched OFF — the
	 * host read "saved" while nothing ever ran. A block that is OMITTED or EMPTY stays a
	 * valid way to switch it off; only a value that is PRESENT and unreadable is refused,
	 * and it is refused BEFORE anything is written (the whole call then writes nothing).
	 *
	 * @param array $args Tool args.
	 * @return array|null Kernel error, or null when the schedule arg is usable.
	 */
	private static function evergreen_schedule_arg_error( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'schedule', $args ) ) {
			return null;
		}
		$raw = $args['schedule'];
		if ( ! is_array( $raw ) ) {
			return self::error(
				sprintf( 'The "schedule" field must be an object like {"instant_access":false,"blocks":[{"time":"18:00","weekdays":["mon","wed"]}]}, got %s.', gettype( $raw ) ),
				'invalid_value'
			);
		}
		if ( array_key_exists( 'blocks', $raw ) && ! is_array( $raw['blocks'] ) ) {
			return self::error( 'The "schedule.blocks" field must be a list of objects.', 'invalid_value' );
		}
		if ( array_key_exists( 'instant_access', $raw ) && null !== $raw['instant_access'] && ! is_scalar( $raw['instant_access'] ) ) {
			return self::error( sprintf( 'The "schedule.instant_access" field must be true or false, not %s.', gettype( $raw['instant_access'] ) ), 'invalid_value' );
		}
		$blocks = ( isset( $raw['blocks'] ) && is_array( $raw['blocks'] ) ) ? array_values( $raw['blocks'] ) : array();
		foreach ( $blocks as $idx => $block ) {
			$no = $idx + 1;
			if ( ! is_array( $block ) ) {
				return self::error(
					sprintf( 'schedule.blocks[%d] must be an object like {"time":"18:00","weekdays":["mon","wed"]}. Nothing was written.', $no ),
					'invalid_value'
				);
			}
			if ( array_key_exists( 'time', $block ) && null !== $block['time'] && ! is_scalar( $block['time'] ) ) {
				return self::error(
					sprintf( 'schedule.blocks[%d].time must be a clock time like "18:00", not %s. Nothing was written.', $no, gettype( $block['time'] ) ),
					'invalid_value'
				);
			}
			if ( array_key_exists( 'time', $block ) && is_scalar( $block['time'] ) ) {
				$time_raw = trim( (string) $block['time'] );
				if ( '' !== $time_raw && 'no' !== strtolower( $time_raw ) && '' === self::sanitize_schedule_time( $time_raw ) ) {
					return self::error(
						sprintf( 'schedule.blocks[%d].time is not a clock time I know ("%s"). Give it as "18:00", or "no" to switch the block off. Nothing was written.', $no, $time_raw ),
						'invalid_value'
					);
				}
			}
			if ( ! array_key_exists( 'weekdays', $block ) ) {
				continue;
			}
			if ( ! is_array( $block['weekdays'] ) ) {
				return self::error(
					sprintf( 'schedule.blocks[%d].weekdays must be a list like ["mon","wed"]. Nothing was written.', $no ),
					'invalid_value'
				);
			}
			foreach ( $block['weekdays'] as $day ) {
				if ( ! is_scalar( $day ) || '' === self::normalize_weekday_short( (string) $day ) ) {
					return self::error(
						sprintf(
							'"%s" is not a weekday I know. schedule.blocks[%d].weekdays takes mon-sun (English or German, long or short, or 1-7). Nothing was written.',
							is_scalar( $day ) ? (string) $day : gettype( $day ),
							$no
						),
						'invalid_value'
					);
				}
			}
		}
		return null;
	}

	/**
	 * Canonical field list for schedule_settings — shared by the validator, the apply and the
	 * read-back, so read and write can never name two different fields.
	 *
	 * @return string[]
	 */
	private static function schedule_settings_keys() {
		return array(
			'lp_schedule_type',
			'auto_day_offset',
			'auto_day_limit',
			'auto_blacklisted_dates',
			'auto_timezone_type',
			'auto_timezone_custom',
			'auto_date_fixed',
			'auto_time_fixed',
			'auto_timezone_fixed',
			'delayed_day_offset',
			'auto_time_delayed',
			'delayed_timezone_type',
			'auto_timezone_delayed',
			'delayed_blacklisted_dates',
			'multiple__auto_time',
			'multiple__auto_weekdays',
		);
	}

	/**
	 * Validate one IANA timezone id. '' is an explicit "clear"; null means unreadable (the
	 * caller refuses the whole map rather than storing a value the scheduler cannot resolve).
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	private static function sanitize_schedule_timezone( $value ) {
		$tz = trim( (string) $value );
		if ( '' === $tz ) {
			return '';
		}
		if ( function_exists( 'timezone_identifiers_list' ) && in_array( $tz, timezone_identifiers_list(), true ) ) {
			return $tz;
		}
		return null;
	}

	/**
	 * Normalise a blacklist string ("Y-m-d, Y-m-d"). '' clears; null means a token was not a
	 * real date (refuse the map). Mirrors the editor's format exactly so the stored value and a
	 * hand-typed one are the same thing.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	private static function sanitize_blacklisted_dates( $value ) {
		$raw = trim( (string) $value );
		if ( '' === $raw ) {
			return '';
		}
		$out = array();
		foreach ( explode( ',', $raw ) as $token ) {
			$token = trim( $token );
			if ( '' === $token ) {
				continue;
			}
			$dt = DateTime::createFromFormat( 'Y-m-d', $token );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $token ) {
				return null;
			}
			$out[] = $token;
		}
		sort( $out );
		return implode( ', ', array_values( array_unique( $out ) ) );
	}

	/**
	 * Validate ONE schedule_settings value. Same {ok,value,expected} shape cta_settings uses, so
	 * one refusal style covers both per-field maps.
	 *
	 * @param string $key   Canonical field name (schedule_settings_keys()).
	 * @param mixed  $value Raw value.
	 * @return array{ok:bool,value:mixed,expected:string}
	 */
	private static function sanitize_schedule_setting_value( $key, $value ) {
		$fail = static function ( $expected ) {
			return array( 'ok' => false, 'value' => null, 'expected' => $expected );
		};
		$pass = static function ( $clean ) {
			return array( 'ok' => true, 'value' => $clean, 'expected' => '' );
		};
		switch ( $key ) {
			case 'lp_schedule_type':
				$v = sanitize_key( (string) $value );
				return in_array( $v, array( 'customized', 'fixed', 'delayed' ), true ) ? $pass( $v ) : $fail( '"customized", "fixed" or "delayed"' );
			case 'auto_timezone_type':
				$v = sanitize_key( (string) $value );
				return in_array( $v, array( 'user_specific', 'fixed' ), true ) ? $pass( $v ) : $fail( '"user_specific" or "fixed"' );
			case 'delayed_timezone_type':
				$v = sanitize_key( (string) $value );
				return in_array( $v, array( 'fixed', 'user_specific' ), true ) ? $pass( $v ) : $fail( '"fixed" or "user_specific"' );
			case 'auto_day_offset':
			case 'delayed_day_offset':
				if ( ! is_numeric( $value ) ) {
					return $fail( 'a number of days 0-365' );
				}
				$n = (int) $value;
				return ( $n >= 0 && $n <= 365 ) ? $pass( (string) $n ) : $fail( 'a number of days 0-365' );
			case 'auto_day_limit':
				if ( ! is_numeric( $value ) ) {
					return $fail( 'a number 1-7' );
				}
				$n = (int) $value;
				return ( $n >= 1 && $n <= 7 ) ? $pass( (string) $n ) : $fail( 'a number 1-7' );
			case 'auto_blacklisted_dates':
			case 'delayed_blacklisted_dates':
				$clean = self::sanitize_blacklisted_dates( $value );
				return ( null !== $clean ) ? $pass( $clean ) : $fail( 'dates as "Y-m-d, Y-m-d"' );
			case 'auto_timezone_custom':
			case 'auto_timezone_fixed':
			case 'auto_timezone_delayed':
				$tz = self::sanitize_schedule_timezone( $value );
				return ( null !== $tz ) ? $pass( $tz ) : $fail( 'an IANA timezone id, e.g. "Europe/Berlin"' );
			case 'auto_date_fixed':
				$raw = trim( (string) $value );
				if ( '' === $raw ) {
					return $pass( '' );
				}
				$dt = DateTime::createFromFormat( 'Y-m-d', $raw );
				if ( $dt && $dt->format( 'Y-m-d' ) === $raw ) {
					return $pass( $raw );
				}
				$dt2 = DateTime::createFromFormat( 'm-d-Y', $raw );
				if ( $dt2 ) {
					// createFromFormat rolls "02-30-2026" over into March and reports a WARNING,
					// not an error — so a rolled-over day must be rejected here (the same rig
					// parse_start_date_expression() uses at #E-056), or a typo silently becomes a
					// real wrong fixed date.
					$errors2 = DateTime::getLastErrors();
					if ( ! is_array( $errors2 ) || ( empty( $errors2['warning_count'] ) && empty( $errors2['error_count'] ) ) ) {
						return $pass( $dt2->format( 'Y-m-d' ) );
					}
				}
				return $fail( 'a date as "Y-m-d"' );
			case 'auto_time_fixed':
			case 'auto_time_delayed':
				$raw = trim( (string) $value );
				if ( '' === $raw || 'no' === strtolower( $raw ) ) {
					return $pass( '' );
				}
				$time = self::sanitize_schedule_time( $raw );
				return ( '' !== $time ) ? $pass( $time ) : $fail( 'a time as "H:i", e.g. "18:00"' );
			case 'multiple__auto_time':
				if ( ! is_array( $value ) ) {
					return $fail( 'a list of times "H:i"' );
				}
				$out = array();
				foreach ( array_values( $value ) as $t ) {
					if ( ! is_scalar( $t ) ) {
						return $fail( 'a list of times "H:i"' );
					}
					$raw = trim( (string) $t );
					if ( '' === $raw || 'no' === strtolower( $raw ) ) {
						$out[] = '';
						continue;
					}
					$time = self::sanitize_schedule_time( $raw );
					if ( '' === $time ) {
						return $fail( 'a list of times "H:i"' );
					}
					$out[] = $time;
				}
				return $pass( $out );
			case 'multiple__auto_weekdays':
				if ( ! is_array( $value ) ) {
					return $fail( 'a list of weekday lists' );
				}
				$out = array();
				foreach ( array_values( $value ) as $row ) {
					if ( ! is_array( $row ) ) {
						return $fail( 'a list of weekday lists' );
					}
					$days = array();
					foreach ( $row as $d ) {
						if ( ! is_scalar( $d ) ) {
							return $fail( 'weekday names' );
						}
						$short = self::normalize_weekday_short( (string) $d );
						if ( '' === $short ) {
							return $fail( 'weekday names (mon..sun or Montag..Sonntag)' );
						}
						if ( ! in_array( $short, $days, true ) ) {
							$days[] = $short;
						}
					}
					$out[] = $days;
				}
				return $pass( $out );
		}
		return $fail( 'a known field' );
	}

	/**
	 * Recompute the global weekday gate (auto_monday..auto_sunday) as the UNION of every active
	 * per-block day AND the Powerup "additional times" days. The reader
	 * (webinarignition_get_time_slots_by_weekdays) gates EVERY block by this gate, so a weekday
	 * that is not in the union never fires — this is the one place the gate is derived.
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @return void
	 */
	private static function evergreen_refresh_weekday_gate( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$union = array();
		// A block only opens the gate while it is ACTIVE (its time is set, not "no") — a stored
		// weekday of a switched-off block must not switch the global gate on (measured
		// 2026-09-12: a disabled block left thu=yes and opened the gate for other blocks).
		for ( $i = 1; $i <= 3; $i++ ) {
			$time = isset( $webinar->{"auto_time_{$i}"} ) ? strtolower( trim( (string) $webinar->{"auto_time_{$i}"} ) ) : '';
			if ( '' === $time || 'no' === $time ) {
				continue;
			}
			$days = isset( $webinar->{"auto_weekdays_{$i}"} ) ? $webinar->{"auto_weekdays_{$i}"} : array();
			if ( is_array( $days ) ) {
				foreach ( $days as $d ) {
					$short = self::normalize_weekday_short( (string) $d );
					if ( '' !== $short ) {
						$union[ $short ] = true;
					}
				}
			}
		}
		$multi = isset( $webinar->multiple__auto_weekdays ) ? $webinar->multiple__auto_weekdays : array();
		$mtimes = ( isset( $webinar->multiple__auto_time ) && is_array( $webinar->multiple__auto_time ) ) ? $webinar->multiple__auto_time : array();
		if ( is_array( $multi ) ) {
			foreach ( $multi as $idx => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$mtime = isset( $mtimes[ $idx ] ) ? strtolower( trim( (string) $mtimes[ $idx ] ) ) : '';
				if ( '' === $mtime || 'no' === $mtime ) {
					continue;
				}
				foreach ( $row as $d ) {
					$short = self::normalize_weekday_short( (string) $d );
					if ( '' !== $short ) {
						$union[ $short ] = true;
					}
				}
			}
		}
		$gate = array(
			'mon' => 'auto_monday',
			'tue' => 'auto_tuesday',
			'wed' => 'auto_wednesday',
			'thu' => 'auto_thursday',
			'fri' => 'auto_friday',
			'sat' => 'auto_saturday',
			'sun' => 'auto_sunday',
		);
		foreach ( $gate as $short => $gkey ) {
			$webinar->{$gkey} = isset( $union[ $short ] ) ? 'yes' : 'no';
		}
	}

	/**
	 * Apply schedule_settings — the WHOLE map is validated before the first field is written, so
	 * an unknown key or an unreadable value refuses everything and nothing is half-written
	 * (same discipline as apply_cta_settings).
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param array  $raw     Raw schedule_settings map.
	 * @return array{changed:string[],unknown_keys:string[],invalid:array<string,string>,expected_keys:string[]}
	 */
	private static function apply_schedule_settings( $webinar, $raw ) {
		$keys     = self::schedule_settings_keys();
		$empty    = array(
			'changed'       => array(),
			'unknown_keys'  => array(),
			'invalid'       => array(),
			'expected_keys' => $keys,
		);
		if ( ! is_object( $webinar ) || ! is_array( $raw ) || empty( $raw ) ) {
			return $empty;
		}
		// The block only exists on an evergreen/auto campaign — a live webinar has one real
		// start date. Refused as a whole (never a silent no-op).
		if ( ! self::webinar_is_evergreen( $webinar ) ) {
			$empty['invalid'] = array( 'lp_schedule_type' => 'an evergreen/auto campaign (this is a live campaign)' );
			return $empty;
		}
		$unknown = array();
		foreach ( array_keys( $raw ) as $k ) {
			if ( ! in_array( (string) $k, $keys, true ) ) {
				$unknown[] = (string) $k;
			}
		}
		$invalid = array();
		$clean   = array();
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			$res = self::sanitize_schedule_setting_value( $key, $raw[ $key ] );
			if ( $res['ok'] ) {
				$clean[ $key ] = $res['value'];
			} else {
				$invalid[ $key ] = $res['expected'];
			}
		}
		if ( ! empty( $unknown ) || ! empty( $invalid ) ) {
			$empty['unknown_keys'] = $unknown;
			$empty['invalid']      = $invalid;
			return $empty;
		}
		// An evergreen schedule always (re)states the AUTO marker — webinarignition_is_auto()
		// reads exactly that, and without it new leads land in the live table.
		self::ensure_evergreen_auto_marker( $webinar );
		$changed = array();
		foreach ( $clean as $key => $value ) {
			$before = isset( $webinar->{$key} ) ? $webinar->{$key} : null;
			// The array test must be symmetric: an array-valued field (multiple__auto_time /
			// weekdays) that is still UNSET has $before = null, and casting an array $value to
			// string raised "Array to string conversion" on the first write (found by the F2
			// server test 2026-09-12). Compare via JSON as soon as EITHER side is an array.
			$same = ( is_array( $before ) || is_array( $value ) )
				? ( wp_json_encode( $before ) === wp_json_encode( $value ) )
				: ( (string) $before === (string) $value );
			if ( ! $same ) {
				$webinar->{$key} = $value;
				$changed[]       = $key;
			}
		}
		// The gateway to the extra times must follow them, or the new weekday never fires. In
		// evergreen_refresh_weekday_gate() a row's TIME is what makes it active, so switching a
		// time back on (only "multiple__auto_time" changed, weekdays already stored) must
		// re-derive the gate too — otherwise auto_$tag stays "no" and the reader
		// (webinarignition_get_time_slots_by_weekdays) silently drops the slot (#F2).
		if ( in_array( 'multiple__auto_weekdays', $changed, true ) || in_array( 'multiple__auto_time', $changed, true ) ) {
			self::evergreen_refresh_weekday_gate( $webinar );
		}
		$empty['changed'] = $changed;
		return $empty;
	}

	/**
	 * Turn an apply_schedule_settings() result into a refusal when it carries unknown keys or
	 * unreadable values — a clear error instead of a silent no-op. NOTHING is written when this
	 * fires.
	 *
	 * @param array $res apply_schedule_settings() result.
	 * @return array|null
	 */
	private static function schedule_settings_error( $res ) {
		if ( ! is_array( $res ) ) {
			return null;
		}
		if ( ! empty( $res['unknown_keys'] ) ) {
			return self::error(
				sprintf(
					'The "schedule_settings" field does not understand: %s. It expects only: %s.',
					implode( ', ', $res['unknown_keys'] ),
					implode( ', ', $res['expected_keys'] )
				),
				'unsupported_field'
			);
		}
		if ( ! empty( $res['invalid'] ) ) {
			$parts = array();
			foreach ( $res['invalid'] as $field => $expected ) {
				$parts[] = sprintf( '%s (expected %s)', $field, $expected );
			}
			return self::error(
				sprintf( 'The "schedule_settings" field could not be read: %s. Nothing was written.', implode( '; ', $parts ) ),
				'invalid_value'
			);
		}
		return null;
	}

	/**
	 * A present-but-non-object schedule_settings is refused, never ignored (same as
	 * cta_settings_shape_error).
	 *
	 * @param array $args Tool args.
	 * @return array|null
	 */
	private static function schedule_settings_shape_error( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'schedule_settings', $args ) ) {
			return null;
		}
		if ( is_array( $args['schedule_settings'] ) ) {
			return null;
		}
		return self::error(
			sprintf(
				'The "schedule_settings" field must be an object/map of schedule fields (e.g. {"lp_schedule_type":"fixed","auto_date_fixed":"2026-10-01"}), got %s.',
				gettype( $args['schedule_settings'] )
			),
			'invalid_value'
		);
	}

	/**
	 * Read the evergreen schedule fields back in the same vocabulary schedule_settings writes
	 * (canonical DB keys + the three weekday/time blocks + the global weekday gate). One reader
	 * shared by the write read-back and wi_get_webinar/wi_status, so a client can check every
	 * field it may set.
	 *
	 * @param object $webinar Campaign object.
	 * @return array
	 */
	private static function schedule_settings_readback( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return array();
		}
		$out = array();
		foreach ( self::schedule_settings_keys() as $key ) {
			if ( ! isset( $webinar->{$key} ) ) {
				$out[ $key ] = in_array( $key, array( 'multiple__auto_time', 'multiple__auto_weekdays' ), true ) ? array() : '';
				continue;
			}
			$out[ $key ] = $webinar->{$key};
		}
		$blocks = array();
		for ( $i = 1; $i <= 3; $i++ ) {
			$blocks[] = array(
				'time'     => isset( $webinar->{"auto_time_{$i}"} ) ? (string) $webinar->{"auto_time_{$i}"} : '',
				'weekdays' => ( isset( $webinar->{"auto_weekdays_{$i}"} ) && is_array( $webinar->{"auto_weekdays_{$i}"} ) ) ? array_values( $webinar->{"auto_weekdays_{$i}"} ) : array(),
			);
		}
		$out['blocks']         = $blocks;
		$out['instant_access'] = ( isset( $webinar->auto_today ) && 'yes' === (string) $webinar->auto_today ) ? 'yes' : 'no';
		$gate                  = array();
		foreach ( array( 'mon' => 'auto_monday', 'tue' => 'auto_tuesday', 'wed' => 'auto_wednesday', 'thu' => 'auto_thursday', 'fri' => 'auto_friday', 'sat' => 'auto_saturday', 'sun' => 'auto_sunday' ) as $short => $gkey ) {
			$gate[ $short ] = ( isset( $webinar->{$gkey} ) && 'yes' === (string) $webinar->{$gkey} ) ? 'yes' : 'no';
		}
		$out['weekday_gate'] = $gate;
		return $out;
	}

	/**
	 * #tier2-fields (2026-09-12): apply every Tier-2 editor-field argument present in $args to
	 * the campaign object through the ONE registry in WI_Tier2_Settings. Validation happens
	 * before the first write; an unknown key or an unreadable value refuses the WHOLE call
	 * (nothing is written) and comes back as a plain host-facing error.
	 *
	 * @param object              $data      Campaign object (mutated on success).
	 * @param array<string,mixed> $args      Full tool args.
	 * @param string              $type_hint 'live'|'evergreen'|''.
	 * @return array{error:array|null,changed:string[],attempted:string[],results:array<string,mixed>}
	 */
	private static function apply_tier2_groups( $data, $args, $type_hint = '' ) {
		$res = array(
			'error'     => null,
			'changed'   => array(),
			'attempted' => array(),
			'results'   => array(),
		);
		// #ty-felder (Tobias 2026-09-15): the kernel-side extras (#ty-felder fields,
		// replay_closed, webinar-info block) are applied FIRST and their keys are stripped from
		// the maps before the registry writer runs, so the registry never sees an unknown key
		// (which would refuse the whole group). Same campaign object, same persist path.
		$extras    = self::tier2_group_extras();
		$extra_res = self::apply_tier2_group_extras( $data, $args, $type_hint, $extras );
		if ( null !== $extra_res['error'] ) {
			$res['error'] = $extra_res['error'];
			return $res;
		}
		foreach ( $extra_res['stripped'] as $wi_extra_arg => $wi_extra_keys ) {
			if ( isset( $args[ $wi_extra_arg ] ) && is_array( $args[ $wi_extra_arg ] ) ) {
				$args[ $wi_extra_arg ] = array_diff_key( $args[ $wi_extra_arg ], array_flip( $wi_extra_keys ) );
				if ( empty( $args[ $wi_extra_arg ] ) ) {
					unset( $args[ $wi_extra_arg ] );
				}
			}
		}
		if ( ! class_exists( 'WI_Tier2_Settings' ) ) {
			$res['changed']   = $extra_res['changed'];
			$res['attempted'] = $extra_res['attempted'];
			$res['results']   = $extra_res['results'];
			return $res;
		}
		$out = WI_Tier2_Settings::apply_all( $data, $args, $type_hint );
		if ( ! empty( $out['error'] ) ) {
			$res['error'] = self::error( (string) $out['error']['message'], (string) $out['error']['code'] );
			return $res;
		}
		$res['changed']   = array_merge( ( isset( $out['changed'] ) ? (array) $out['changed'] : array() ), $extra_res['changed'] );
		$res['attempted'] = array_merge( ( isset( $out['attempted'] ) ? (array) $out['attempted'] : array() ), $extra_res['attempted'] );
		$wi_results       = ( isset( $out['results'] ) && is_array( $out['results'] ) ) ? $out['results'] : array();
		foreach ( $extra_res['results'] as $wi_arg => $wi_map ) {
			$wi_results[ $wi_arg ] = array_merge( ( isset( $wi_results[ $wi_arg ] ) ? (array) $wi_results[ $wi_arg ] : array() ), (array) $wi_map );
		}
		$res['results']   = $wi_results;
		return $res;
	}

	/**
	 * Read the passed Tier-2 groups back from a FRESH campaign object, in the same vocabulary
	 * the writer used (arg name => group map). Only the groups that were part of the call are
	 * returned, so the response stays focused.
	 *
	 * @param object   $data      Campaign object (ideally the freshly re-read one).
	 * @param string[] $arg_names Group argument names to read back.
	 * @return array<string,mixed>
	 */
	private static function tier2_groups_readback( $data, $arg_names ) {
		if ( ! is_object( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) $arg_names as $arg ) {
			if ( class_exists( 'WI_Tier2_Settings' ) ) {
				$out[ (string) $arg ] = WI_Tier2_Settings::readback( $data, (string) $arg );
			} else {
				$out[ (string) $arg ] = array();
			}
			// #ty-felder (Tobias 2026-09-15): merge the kernel-side extras into the read-back,
			// so the confirmation names the same fields the writer accepted.
			if ( is_array( $out[ (string) $arg ] ) ) {
				$extra = self::tier2_group_extra_readback( $data, (string) $arg );
				if ( ! empty( $extra ) ) {
					$out[ (string) $arg ] = array_merge( $out[ (string) $arg ], $extra );
				}
			}
		}
		return $out;
	}

	/**
	 * The complete Tier-2 read-back for one campaign, keyed by group argument name. Used by
	 * wi_get_webinar and wi_status so a client can describe every field it may also set.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed>
	 */
	private static function tier2_groups_state( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$out         = array();
		if ( class_exists( 'WI_Tier2_Settings' ) ) {
			$out = WI_Tier2_Settings::state( $campaign_id );
		}
		// #ty-felder (Tobias 2026-09-15): include the extended groups/fields, so the full state
		// (wi_get_webinar / wi_status / Mini payload) shows what the agent may also set.
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) ) {
			$campaign = null;
		}
		foreach ( array_keys( self::tier2_group_extras() ) as $arg ) {
			if ( ! isset( $out[ $arg ] ) || ! is_array( $out[ $arg ] ) ) {
				$out[ $arg ] = array();
			}
			$extra = self::tier2_group_extra_readback( $campaign, $arg );
			if ( ! empty( $extra ) ) {
				$out[ $arg ] = array_merge( $out[ $arg ], $extra );
			}
		}
		return $out;
	}

	/**
	 * #tier3-fields (2026-09-12): apply every Tier-3 argument present in $args (limited to
	 * $only, which separates the OPEN live-console group on configure/improve from the GATED
	 * access/host groups on wi_update_advanced_settings) to the campaign object through the ONE
	 * registry in WI_Tier3_Settings. Validation happens before the first write; an unknown key
	 * or an unreadable value refuses the WHOLE group and comes back as a host-facing error.
	 *
	 * @param object              $data      Campaign object (mutated on success).
	 * @param array<string,mixed> $args      Full tool args.
	 * @param string              $type_hint 'live'|'evergreen'|''.
	 * @param string[]|null       $only      Restrict to these argument names (null = all).
	 * @return array{error:array|null,changed:string[],attempted:string[],results:array<string,mixed>,touched_lists:string[],switches:array<string,bool>}
	 */
	private static function apply_tier3_groups( $data, $args, $type_hint = '', $only = null ) {
		$res = array(
			'error'         => null,
			'changed'       => array(),
			'attempted'     => array(),
			'results'       => array(),
			'touched_lists' => array(),
		);
		if ( ! class_exists( 'WI_Tier3_Settings' ) ) {
			return $res;
		}
		$out = WI_Tier3_Settings::apply_all( $data, $args, $type_hint, $only );
		if ( ! empty( $out['error'] ) ) {
			$res['error'] = self::error( (string) $out['error']['message'], (string) $out['error']['code'] );
			return $res;
		}
		$res['changed']       = isset( $out['changed'] ) ? (array) $out['changed'] : array();
		$res['attempted']     = isset( $out['attempted'] ) ? (array) $out['attempted'] : array();
		$res['results']       = isset( $out['results'] ) ? (array) $out['results'] : array();
		$res['touched_lists'] = isset( $out['touched_lists'] ) ? (array) $out['touched_lists'] : array();
		return $res;
	}

	/**
	 * Read the passed Tier-3 groups back from a FRESH campaign object, in the same vocabulary
	 * the writer used (arg name => group map).
	 *
	 * @param object   $data      Campaign object (ideally the freshly re-read one).
	 * @param string[] $arg_names Group argument names to read back.
	 * @return array<string,mixed>
	 */
	private static function tier3_groups_readback( $data, $arg_names ) {
		if ( ! class_exists( 'WI_Tier3_Settings' ) || ! is_object( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) $arg_names as $arg ) {
			$out[ (string) $arg ] = WI_Tier3_Settings::readback( $data, (string) $arg );
		}
		return $out;
	}

	/**
	 * The complete Tier-3 read-back for one campaign, keyed by group argument name. Used by
	 * wi_get_webinar and wi_status so a client can describe every field it may also set.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed>
	 */
	private static function tier3_groups_state( $campaign_id ) {
		if ( ! class_exists( 'WI_Tier3_Settings' ) ) {
			return array();
		}
		return WI_Tier3_Settings::state( $campaign_id );
	}

	/**
	 * #A-video-apply: write a video URL into the registration page(s) so it actually renders and
	 * is editable on the shortcode page. Sets the data-level source (lp_cta_video_url — the render
	 * fallback used by reg + TY) AND injects custom_video_url into each linked reg-page
	 * reg_video_area shortcode. Idempotent; returns change tokens.
	 *
	 * @param object $webinar     Campaign object.
	 * @param int    $campaign_id Campaign id.
	 * @param string $url         Video URL.
	 * @return array
	 */
	private static function apply_registration_video( $webinar, $campaign_id, $url ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || ! is_object( $webinar ) ) {
			return array();
		}
		$changed = array();

		// Data-level source: reg + TY render use this when the shortcode has no custom_video_url.
		if ( ( ! isset( $webinar->lp_cta_video_url ) ) || (string) $webinar->lp_cta_video_url !== $url ) {
			$webinar->lp_cta_video_url = $url;
			$changed[]                 = 'reg_video_data';
		}
		if ( empty( $webinar->lp_cta_type ) ) {
			$webinar->lp_cta_type = 'video';
		}

		// Inject into the linked registration page shortcode(s).
		$page_ids = array();
		if ( ! empty( $webinar->custom_registration_page ) && is_array( $webinar->custom_registration_page ) ) {
			$page_ids = array_map( 'intval', $webinar->custom_registration_page );
		}
		if ( ! empty( $webinar->default_registration_page ) ) {
			$page_ids[] = (int) $webinar->default_registration_page;
		}
		foreach ( array_unique( array_filter( $page_ids ) ) as $pid ) {
			$post = get_post( $pid );
			if ( ! $post || false === strpos( (string) $post->post_content, 'reg_video_area' ) ) {
				continue;
			}
			$new = self::set_reg_video_shortcode_url( (string) $post->post_content, $url );
			if ( $new !== (string) $post->post_content ) {
				wp_update_post( array( 'ID' => $pid, 'post_content' => $new ) );
				$changed[] = 'reg_page_video:' . $pid;
			}
		}
		return $changed;
	}

	/**
	 * Set custom_video_url on every reg_video_area [wi_webinar_block] shortcode in the content.
	 * Adds the attribute when missing. Leaves other blocks untouched.
	 *
	 * @param string $content Post content.
	 * @param string $url     Video URL.
	 * @return string
	 */
	private static function set_reg_video_shortcode_url( $content, $url ) {
		$url = esc_url_raw( (string) $url );
		return (string) preg_replace_callback(
			'/\[wi_webinar_block\b[^\]]*\bblock=\\\\?(["\'])reg_video_area\\\\?\1[^\]]*\]/i',
			function ( $m ) use ( $url ) {
				$tag = $m[0];
				// Preserve the quote escaping of the matched tag: a block builder keeps the
				// shortcode inside a JSON attribute, so its quotes may be escaped (\"). Writing
				// a plain "..." next to an escaped block would corrupt that JSON.
				if ( preg_match( '/\bcustom_video_url=(\\\\?)(["\'])(?:(?!\\\\?\2).)*(\\\\?)\2/i', $tag ) ) {
					return preg_replace_callback(
						'/\bcustom_video_url=(\\\\?)(["\'])(?:(?!\\\\?\2).)*(\\\\?)\2/i',
						function ( $vm ) use ( $url ) {
							$esc_open  = isset( $vm[1] ) ? $vm[1] : '';
							$quote     = isset( $vm[2] ) ? $vm[2] : '"';
							$esc_close = isset( $vm[3] ) ? $vm[3] : $esc_open;
							return 'custom_video_url=' . $esc_open . $quote . $url . $esc_close . $quote;
						},
						$tag,
						1
					);
				}
				$q       = isset( $m[1] ) ? $m[1] : '"';
				$escaped = (bool) preg_match( '/\bblock=\\\\' . preg_quote( $q, '/' ) . '/i', $tag );
				$bs      = $escaped ? '\\' : '';
				return preg_replace( '/\]$/', ' custom_video_url=' . $bs . $q . $url . $bs . $q . ']', $tag, 1 );
			},
			$content
		);
	}

	/**
	 * Set custom_video_url on every [wi_webinar_block] shortcode of a given block name.
	 * Generic sibling of set_reg_video_shortcode_url() reused for the thank-you page's
	 * ty_video_area block (three-separate-videos). Adds the attribute when missing.
	 *
	 * @param string $content Post content.
	 * @param string $block   Block name (e.g. 'ty_video_area').
	 * @param string $url     Video URL.
	 * @return string
	 */
	private static function set_block_video_shortcode_url( $content, $block, $url ) {
		$url   = esc_url_raw( (string) $url );
		$block = preg_quote( (string) $block, '/' );
		return (string) preg_replace_callback(
			'/\[wi_webinar_block\b[^\]]*\bblock=\\\\?(["\'])' . $block . '\\\\?\1[^\]]*\]/i',
			function ( $m ) use ( $url ) {
				$tag = $m[0];
				// Preserve the quote escaping of the matched tag: a block builder keeps the
				// shortcode inside a JSON attribute, so its quotes may be escaped (\"). Writing
				// a plain "..." next to an escaped block would corrupt that JSON.
				if ( preg_match( '/\bcustom_video_url=(\\\\?)(["\'])(?:(?!\\\\?\2).)*(\\\\?)\2/i', $tag ) ) {
					return preg_replace_callback(
						'/\bcustom_video_url=(\\\\?)(["\'])(?:(?!\\\\?\2).)*(\\\\?)\2/i',
						function ( $vm ) use ( $url ) {
							$esc_open  = isset( $vm[1] ) ? $vm[1] : '';
							$quote     = isset( $vm[2] ) ? $vm[2] : '"';
							$esc_close = isset( $vm[3] ) ? $vm[3] : $esc_open;
							return 'custom_video_url=' . $esc_open . $quote . $url . $esc_close . $quote;
						},
						$tag,
						1
					);
				}
				$q       = isset( $m[1] ) ? $m[1] : '"';
				$escaped = (bool) preg_match( '/\bblock=\\\\' . preg_quote( $q, '/' ) . '/i', $tag );
				$bs      = $escaped ? '\\' : '';
				return preg_replace( '/\]$/', ' custom_video_url=' . $bs . $q . $url . $bs . $q . ']', $tag, 1 );
			},
			$content
		);
	}

	/**
	 * THREE SEPARATE VIDEOS — sanitize the WEBINAR-ROOM media request. The room is MP4-ONLY:
	 * an embed (youtube/vimeo/iframe) makes the room reload and restarts the player + the CTAs,
	 * and it breaks the live/watch tracking. So youtube/external/image are REFUSED for the room
	 * (returned as ['__reject' => reason]) rather than silently downgraded — the chat should ask
	 * the host for a real MP4. Accepts mp4 (url) and attachment (attachment_id → resolved to url).
	 *
	 * @param mixed $raw {type, url|attachment_id}.
	 * @return array Sanitized {type:mp4, url} | ['__reject'=>string] | [].
	 */
	public static function sanitize_room_media_frame( $raw ) {
		if ( is_object( $raw ) ) {
			$raw = json_decode( wp_json_encode( $raw ), true );
		}
		if ( ! is_array( $raw ) || empty( $raw['type'] ) ) {
			return array();
		}
		$type = sanitize_key( (string) $raw['type'] );
		if ( in_array( $type, array( 'youtube', 'external', 'image', 'embed', 'iframe' ), true ) ) {
			return array( '__reject' => __( 'The webinar room needs a self-hosted MP4, not an embed. An embed reloads the room and restarts the video and CTAs, and it breaks the watch tracking. Please give me an MP4 link (or record one in the studio and save it as MP4).', 'webinar-ignition' ) );
		}
		if ( 'attachment' === $type ) {
			$attachment_id = isset( $raw['attachment_id'] ) ? absint( $raw['attachment_id'] ) : 0;
			if ( $attachment_id < 1 ) {
				return array();
			}
			$url = wp_get_attachment_url( $attachment_id );
			if ( ! $url ) {
				return array();
			}
			return array( 'type' => 'mp4', 'url' => esc_url_raw( (string) $url ) );
		}
		if ( 'mp4' !== $type ) {
			return array();
		}
		$url = isset( $raw['url'] ) ? esc_url_raw( (string) $raw['url'] ) : '';
		if ( '' === $url ) {
			return array();
		}
		return array( 'type' => 'mp4', 'url' => $url );
	}

	/**
	 * Build a self-hosted HTML5 <video> element for the webinar room (mirrors the CTA video-js
	 * markup WI already renders). Stored in webinar_live_video, rendered via do_shortcode().
	 *
	 * @param string $url MP4 URL.
	 * @return string
	 */
	private static function build_room_mp4_embed( $url ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		return '<video class="video-js vjs-default-skin wi_videoPlayer skip-lazy no-lazy" controls playsinline preload="auto" src="'
			. esc_url( $url ) . '" data-no-lazy="1" loading="eager" type="video/mp4" style="width:100%;height:auto;"></video>';
	}

	/**
	 * THREE SEPARATE VIDEOS — apply the WEBINAR-ROOM MP4. Writes the self-hosted player into
	 * webinar_live_video (the field the room renders), forces the embedded-video integration
	 * (not 100ms, not youtube) and pins the campaign to its own streaming data so the global
	 * profile does not overwrite it. Room video is intentionally SEPARATE from the reg/TY CTA.
	 *
	 * @param object $webinar Campaign object (by ref-like; PHP objects are handles).
	 * @param array  $frame   Sanitized room frame {type:mp4, url}.
	 * @return array Change tokens (empty when nothing applied).
	 */
	private static function apply_room_video( $webinar, $frame ) {
		if ( ! is_object( $webinar ) || empty( $frame['url'] ) ) {
			return array();
		}
		$embed = self::build_room_mp4_embed( (string) $frame['url'] );
		if ( '' === $embed ) {
			return array();
		}
		$webinar->video_integration         = 'embeded_video';
		$webinar->webinar_video_type_toggle = 'iframe';
		$webinar->wi_streaming_use_global   = 'no';
		$webinar->webinar_live_video        = $embed;
		$changed                            = array( 'room_video' );
		// EVERGREEN room seam (Deep-Flow #2 / Evergreen+MP4): an auto webinar does NOT render
		// webinar_live_video — the room plays auto_video_url (inc/lp/partials/auto-video.php). Without
		// this the host's MP4 landed only on the live field while the room kept playing the factory
		// demo video. Write the same MP4 to the evergreen source and drop competing sources.
		if ( self::webinar_is_evergreen( $webinar ) ) {
			$webinar->auto_video_url         = esc_url_raw( (string) $frame['url'] );
			$webinar->auto_video_url2       = '';
			$webinar->auto_action           = 'time';
			$webinar->webinar_source_toggle = 'default'; // 'default' = play auto_video_url (MP4).
			if ( isset( $webinar->webinar_iframe_source ) ) {
				$webinar->webinar_iframe_source = '';
			}
			if ( isset( $webinar->webinar_youtube_url ) ) {
				$webinar->webinar_youtube_url = '';
			}
			$changed[] = 'room_video_evergreen';
		}
		return $changed;
	}

	/**
	 * THREE SEPARATE VIDEOS — apply the THANK-YOU page video (optional surface). Sets the TY
	 * data source (ty_cta_video_url / ty_cta_type) AND injects custom_video_url into each linked
	 * thank-you page ty_video_area shortcode, so it renders on the TY page and stays editable
	 * there. Kept separate from the reg-page and room videos.
	 *
	 * @param object $webinar     Campaign object.
	 * @param int    $campaign_id Campaign id.
	 * @param array  $frame       Sanitized media frame {type, url}.
	 * @return array Change tokens.
	 */
	private static function apply_thankyou_video( $webinar, $campaign_id, $frame ) {
		if ( ! is_object( $webinar ) || empty( $frame['type'] ) ) {
			return array();
		}
		$changed = array();

		// youtube/external -> iframe embed; mp4/attachment/image -> direct URL source.
		if ( in_array( $frame['type'], array( 'youtube', 'external' ), true ) && ! empty( $frame['url'] ) ) {
			$embed = class_exists( 'WI_AI_Generator' ) ? WI_AI_Generator::get_instance()->build_video_embed_from_url( (string) $frame['url'] ) : '';
			if ( '' !== $embed ) {
				$webinar->ty_cta_type       = 'video';
				$webinar->ty_cta_video_code = $embed;
				$webinar->ty_cta_video_url  = '';
				$changed[]                  = 'ty_video_data';
			}
		} elseif ( 'image' === $frame['type'] && ! empty( $frame['url'] ) ) {
			$webinar->ty_cta_type  = 'image';
			$webinar->ty_cta_image = esc_url_raw( (string) $frame['url'] );
			$changed[]             = 'ty_image';
			return $changed;
		} elseif ( ! empty( $frame['url'] ) ) {
			$url = esc_url_raw( (string) $frame['url'] );
			if ( ( ! isset( $webinar->ty_cta_video_url ) ) || (string) $webinar->ty_cta_video_url !== $url ) {
				$webinar->ty_cta_video_url = $url;
				$changed[]                 = 'ty_video_data';
			}
			$webinar->ty_cta_type = 'video';
		}

		// Inject into the linked thank-you page ty_video_area shortcode(s).
		$url = ! empty( $frame['url'] ) ? esc_url_raw( (string) $frame['url'] ) : '';
		if ( '' !== $url && in_array( $frame['type'], array( 'mp4', 'attachment', 'external', 'youtube' ), true ) ) {
			$ty_pid = ! empty( $webinar->custom_thankyou_page ) ? (int) $webinar->custom_thankyou_page : 0;
			if ( $ty_pid > 0 ) {
				$post = get_post( $ty_pid );
				if ( $post && false !== strpos( (string) $post->post_content, 'ty_video_area' ) ) {
					$new = self::set_block_video_shortcode_url( (string) $post->post_content, 'ty_video_area', $url );
					if ( $new !== (string) $post->post_content ) {
						wp_update_post( array( 'ID' => $ty_pid, 'post_content' => $new ) );
						$changed[] = 'ty_page_video:' . $ty_pid;
					}
				}
			}
		}
		return $changed;
	}

	/**
	 * THREE SEPARATE VIDEOS — apply a reg / thank-you / room media surface, each wrapped so one
	 * failing surface never aborts the whole create/improve turn (#A-robust). Collects change
	 * tokens and per-surface failures. Room refuses embeds (mp4-only).
	 *
	 * @param object $webinar     Campaign object.
	 * @param int    $campaign_id Campaign id.
	 * @param string $surface     'reg'|'ty'|'room'.
	 * @param mixed  $raw         Raw media arg.
	 * @param array  $changed     Change tokens (by ref).
	 * @param array  $failures    Per-surface failures (by ref).
	 * @return void
	 */
	private static function apply_video_surface( $webinar, $campaign_id, $surface, $raw, &$changed, &$failures ) {
		try {
			if ( 'room' === $surface ) {
				$frame = self::sanitize_room_media_frame( $raw );
				if ( isset( $frame['__reject'] ) ) {
					$failures[] = array( 'surface' => 'room', 'reason' => (string) $frame['__reject'] );
					return;
				}
				if ( empty( $frame ) ) {
					return;
				}
				$rv = self::apply_room_video( $webinar, $frame );
				if ( ! empty( $rv ) ) {
					$changed = array_merge( $changed, $rv );
				}
				return;
			}
			$frame = self::sanitize_media_frame( $raw );
			if ( empty( $frame ) ) {
				return;
			}
			if ( 'ty' === $surface ) {
				$rv = self::apply_thankyou_video( $webinar, $campaign_id, $frame );
				if ( ! empty( $rv ) ) {
					$changed = array_merge( $changed, $rv );
				}
				return;
			}
			// reg surface: landing CTA fields + reg_video_area shortcode.
			self::apply_media_frame( $webinar, $frame );
			if ( ! empty( $frame['url'] ) && in_array( $frame['type'], array( 'mp4', 'attachment', 'external', 'youtube' ), true ) ) {
				$rv = self::apply_registration_video( $webinar, $campaign_id, $frame['url'] );
				if ( ! empty( $rv ) ) {
					$changed = array_merge( $changed, $rv );
				}
			}
			$changed[] = 'reg_video:' . $frame['type'];
		} catch ( \Throwable $e ) {
			// #A1343: second place where a caught reason was handed to the no-op logger and lost.
			// The host-facing 'reason' stays the same slug the chat message builder expects; the
			// technical text goes to the audit trail only.
			self::record_audit(
				'video_surface_exception',
				array(
					'surface' => $surface,
					'reason'  => $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine(),
				)
			);
			$failures[] = array( 'surface' => $surface, 'reason' => 'apply_error' );
		}
	}

	/**
	 * Normalize a boolean-ish admin flag to the '1'/'0' form the video UI stores.
	 *
	 * @param mixed $raw Raw value (bool, int, "yes"/"0"/…).
	 * @return string '1' or '0'.
	 */
	private static function sanitize_video_flag_01( $raw ) {
		if ( is_bool( $raw ) ) {
			return $raw ? '1' : '0';
		}
		$v = strtolower( trim( (string) $raw ) );
		return in_array( $v, array( '1', 'yes', 'on', 'true', 'enabled' ), true ) ? '1' : '0';
	}

	/**
	 * Normalize a boolean-ish admin flag to the 'yes'/'no' form the video UI stores.
	 *
	 * @param mixed $raw Raw value.
	 * @return string 'yes' or 'no'.
	 */
	private static function sanitize_video_flag_yesno( $raw ) {
		if ( is_bool( $raw ) ) {
			return $raw ? 'yes' : 'no';
		}
		$v = strtolower( trim( (string) $raw ) );
		return in_array( $v, array( '1', 'yes', 'on', 'true' ), true ) ? 'yes' : 'no';
	}

	/**
	 * Index of the stream row flagged is_default (0 when none is flagged).
	 *
	 * @param array $rows Stream rows (list).
	 * @return int
	 */
	private static function language_streams_default_index( $rows ) {
		if ( ! is_array( $rows ) ) {
			return 0;
		}
		foreach ( array_values( $rows ) as $i => $row ) {
			if ( is_array( $row ) && ! empty( $row['is_default'] ) ) {
				return (int) $i;
			}
		}
		return 0;
	}

	/**
	 * Fallback 100ms room list (used only when the premium parser is unavailable): mirrors the
	 * admin save's label/language_code/hms_role normalization, without touching room codes.
	 *
	 * @param array $rows          Stream rows (list).
	 * @param int   $default_index Default row index.
	 * @return array
	 */
	private static function fallback_language_rooms( $rows, $default_index ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		foreach ( array_values( $rows ) as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
			$lang  = isset( $row['language_code'] ) ? sanitize_key( (string) $row['language_code'] ) : '';
			$role  = isset( $row['hms_role'] ) ? sanitize_key( str_replace( '_', '-', (string) $row['hms_role'] ) ) : '';
			if ( '' === $label && '' === $role ) {
				continue;
			}
			if ( '' === $lang ) {
				$lang = sanitize_key( $label );
			}
			if ( '' === $role && '' !== $lang ) {
				$role = 'viewer-' . $lang;
			}
			$out[] = array(
				'label'             => $label,
				'language_code'     => $lang,
				'hms_role'          => $role,
				'hms_room_id'       => '',
				'hms_attendee_code' => '',
				'hms_admin_code'    => '',
				'is_default'        => ( (int) $i === (int) $default_index ),
			);
		}
		if ( ! empty( $out ) && ! array_filter( wp_list_pluck( $out, 'is_default' ) ) ) {
			$out[0]['is_default'] = true;
		}
		return $out;
	}

	/**
	 * #video-fields (2026-09-12): apply the canonical video_settings map onto a campaign object.
	 * One whitelist, one sanitizer per field class — the DB keys are the UI's own field names, so
	 * nothing here is a second truth. Reuses the admin parsers for the multilingual stream lists
	 * (wi_parse_embed_language_streams_from_post / wi_parse_youtube_streams_from_post) and mirrors
	 * the manual save's own 100ms row matching (parse_100ms_streams_like_admin) so the stored row
	 * shape matches a manual save.
	 *
	 * Prüfer-Fix F1/F2/F3/F5/F6/F7 (2026-09-12), no silent partial write:
	 *  - every value this map cannot store is reported through $notices (key + host sentence)
	 *    instead of vanishing;
	 *  - the room-source seams the editor writes (video_integration, webinar_video_type_toggle,
	 *    webinar_source_toggle) are set alongside the source field, so the write is not dead;
	 *  - "transparent"/CSS keywords survive (they are real stored product values);
	 *  - wi_streaming_use_global="yes" is refused with a pointer to the streaming page (it would
	 *    rewrite the install-wide profile for every webinar);
	 *  - the embed/YouTube stream lists only parse in their own video-type mode.
	 *
	 * @param object $webinar Campaign object (mutation by object handle).
	 * @param mixed  $raw     Raw video_settings map (field => value).
	 * @param array  $notices Out: [{key, reason, message}] for every rejected/failed value.
	 * @return array Canonical field keys that actually changed (empty when nothing changed).
	 */
	private static function apply_video_settings( $webinar, $raw, &$notices = null ) {
		if ( ! is_array( $notices ) ) {
			$notices = array();
		}
		if ( ! is_object( $webinar ) || ! is_array( $raw ) || empty( $raw ) ) {
			return array();
		}
		$changed = array();
		$set     = static function ( $key, $value ) use ( $webinar, &$changed ) {
			$before = isset( $webinar->{$key} ) ? $webinar->{$key} : null;
			if ( is_array( $before ) || is_array( $value ) ) {
				if ( wp_json_encode( $before ) === wp_json_encode( $value ) ) {
					return;
				}
			} elseif ( (string) $before === (string) $value ) {
				return;
			}
			$webinar->{$key} = $value;
			$changed[]       = $key;
		};
		$reject  = static function ( $key, $reason, $message ) use ( &$notices ) {
			$notices[] = array(
				'key'     => (string) $key,
				'reason'  => (string) $reason,
				'message' => (string) $message,
			);
		};
		$evergreen = self::webinar_is_evergreen( $webinar );
		// "Explicit" means present AND valid — an invalid explicit value must not block the seam
		// that makes the source field actually play (the invalid value is reported separately).
		// F1 (Prüfer 2026-09-12): an explicit webinar_video_type_toggle is REFUSED on an evergreen
		// campaign (it is the LIVE room's tab), so it must not count as explicit and steer the
		// evergreen iframe seam.
		$explicit_toggle = ! $evergreen
			&& array_key_exists( 'webinar_video_type_toggle', $raw )
			&& in_array( sanitize_key( (string) $raw['webinar_video_type_toggle'] ), array( 'iframe', 'youtube' ), true );
		$explicit_source = array_key_exists( 'webinar_source_toggle', $raw )
			&& in_array( sanitize_key( (string) $raw['webinar_source_toggle'] ), array( 'default', 'youtube', 'iframe' ), true );

		// Prüfer-Fix F5: a key that is not a video_settings field at all used to vanish without
		// a word. Name it, so the caller can correct the field name instead of believing it was set.
		$known_keys = array(
			'lp_cta_type', 'lp_cta_video_url', 'lp_cta_video_code', 'lp_cta_image', 'lp_cta_bg_color',
			'ty_cta_type', 'ty_cta_video_url', 'ty_cta_video_code', 'ty_cta_image', 'ty_cta_html', 'ty_cta_bg_color',
			'webinar_source_toggle', 'auto_video_url', 'auto_video_url2', 'auto_video_length', 'auto_video_load',
			'webinar_youtube_url', 'webinar_iframe_source', 'webinar_video_type_toggle', 'webinar_live_video',
			'webinar_live_overlay', 'webinar_show_videojs_controls', 'webinar_live_bgcolor', 'wi_streaming_use_global',
			'wi_100ms_multilingual_enabled', 'wi_100ms_language_streams',
			'wi_embed_multilingual_enabled', 'wi_embed_language_streams',
			'wi_youtube_multilingual_enabled', 'wi_youtube_streams',
		);
		foreach ( array_keys( $raw ) as $raw_key ) {
			if ( ! in_array( (string) $raw_key, $known_keys, true ) ) {
				$reject(
					(string) $raw_key,
					'unknown_key',
					sprintf(
						/* translators: %s: the unrecognised field name */
						__( '"%s" is not a video field I can set — check the field name.', 'webinar-ignition' ),
						(string) $raw_key
					)
				);
			}
		}

		// URLs (reg/TY + room sources). A non-empty value that does not survive esc_url_raw()
		// is reported, never stored as an empty field in silence (F5). The EVERGREEN-ONLY room
		// sources are gated HERE, before any write, so a live campaign never stores a value it
		// cannot render (F4). webinar_youtube_url is deliberately NOT in this list: it feeds the
		// LIVE room's YouTube player (inc/lp/partials/webinar_page/partials/webinar-live-video-content.php:68/151)
		// as well as the evergreen YouTube source (UI/app/tab2.php:285, live branch
		// UI/app/parts/tab2-youtube_video_settings.php:314), so both formats may set it
		// (Über-Korrektur-Fix 2026-09-12).
		$evergreen_url_keys = array( 'auto_video_url', 'auto_video_url2' );
		foreach ( array( 'lp_cta_video_url', 'lp_cta_image', 'ty_cta_video_url', 'ty_cta_image', 'auto_video_url', 'auto_video_url2', 'webinar_youtube_url' ) as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			if ( in_array( $key, $evergreen_url_keys, true ) && ! $evergreen ) {
				$reject(
					$key,
					'evergreen_only',
					sprintf(
						/* translators: %s: field label */
						__( '"%s" is an evergreen room source — this is a LIVE webinar, whose room plays "webinar_live_video".', 'webinar-ignition' ),
						self::video_settings_field_label( $key )
					)
				);
				continue;
			}
			$in        = (string) $raw[ $key ];
			$sanitized = esc_url_raw( $in );
			if ( '' !== trim( $in ) && '' === $sanitized ) {
				$reject(
					$key,
					'invalid_url',
					sprintf(
						/* translators: 1: given value, 2: field label */
						__( '"%1$s" is not a link I can store for %2$s — check the address and send it again.', 'webinar-ignition' ),
						$in,
						self::video_settings_field_label( $key )
					)
				);
				continue;
			}
			$set( $key, $sanitized );
		}
		// Embed/iframe codes (reg/TY CTA + live room + evergreen iframe source).
		foreach ( array( 'lp_cta_video_code', 'ty_cta_video_code', 'webinar_live_video', 'webinar_iframe_source' ) as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			// F1 (Prüfer 2026-09-12): the format gate runs BEFORE the write, exactly like the URL
			// loop above. "webinar_live_video" is the LIVE room's embed, "webinar_iframe_source" the
			// EVERGREEN room's Embedded source. Previously the value was stored first and the
			// cross-format notice only appended afterwards, so the DB carried a value the room can
			// never play while the reply claimed it was refused.
			if ( 'webinar_live_video' === $key && $evergreen ) {
				$reject(
					$key,
					'evergreen_uses_source',
					__( 'An evergreen webinar room plays auto_video_url / webinar_youtube_url / webinar_iframe_source — "webinar_live_video" is only shown in a LIVE room. Set the evergreen source fields instead.', 'webinar-ignition' )
				);
				continue;
			}
			if ( 'webinar_iframe_source' === $key && ! $evergreen ) {
				$reject(
					$key,
					'evergreen_only',
					__( '"webinar_iframe_source" is the evergreen room\'s Embedded source — this is a LIVE webinar, whose room plays "webinar_live_video" (or use the "video_source" field).', 'webinar-ignition' )
				);
				continue;
			}
			$raw_value = (string) $raw[ $key ];
			$value     = function_exists( 'wi_sanitize_live_video_embed_code' ) ? wi_sanitize_live_video_embed_code( $raw_value ) : wp_kses_post( $raw_value );
			if ( '' !== trim( $raw_value ) && '' === trim( (string) $value ) ) {
				$reject(
					$key,
					'invalid_embed',
					sprintf(
						/* translators: %s: field label */
						__( 'I could not read that as embed code for %s — send the full <iframe …> snippet or a YouTube/Vimeo link.', 'webinar-ignition' ),
						self::video_settings_field_label( $key )
					)
				);
				continue;
			}
			$set( $key, $value );
		}
		// Thank-you HTML copy (rich text).
		if ( array_key_exists( 'ty_cta_html', $raw ) ) {
			$set( 'ty_cta_html', wp_kses_post( (string) $raw['ty_cta_html'] ) );
		}
		// Colours (Prüfer-Fix F2): "transparent" is the product default for the reg/TY CTA
		// backgrounds and the value inc/lp/css/lp_css.php + ty_css.php branch on, so it MUST
		// survive — sanitize_hex_color('transparent') returns null and used to drop the write in
		// silence. The CSS-wide keywords and a cleared field are accepted too; only a value that
		// is really unreadable is reported.
		foreach ( array( 'lp_cta_bg_color', 'ty_cta_bg_color', 'webinar_live_bgcolor' ) as $key ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			// Über-Korrektur-Fix 2026-09-12: webinar_live_bgcolor is shown in BOTH editor branches
			// (UI/app/tab2.php:371-378 is_auto AND the live embedded part
			// UI/app/parts/tab2-embedded_video_settings.php:363-369) and is read by live renderers
			// (inc/lp/css/webinar_css.php:26-36, inc/lp/webinar-modern.php:178/272/299/433), so both
			// formats may set it — no format gate here.
			$in  = trim( (string) $raw[ $key ] );
			$low = strtolower( $in );
			if ( '' === $in ) {
				$set( $key, '' );
				continue;
			}
			if ( in_array( $low, array( 'transparent', 'inherit', 'initial', 'unset' ), true ) ) {
				$set( $key, $low );
				continue;
			}
			$color = sanitize_hex_color( $in );
			if ( null !== $color ) {
				$set( $key, $color );
				continue;
			}
			$reject(
				$key,
				'invalid_color',
				sprintf(
					/* translators: 1: given value, 2: field label */
					__( '"%1$s" is not a colour I can store for %2$s — give me a hex value like #6BBA40, or "transparent".', 'webinar-ignition' ),
					$in,
					self::video_settings_field_label( $key )
				)
			);
		}
		// Enums.
		$enums = array(
			// "video_and_animation": same literal as in video_settings_arg_spec() above and in
			// wi_cta_type_is_video_and_animation() (inc/wi-reg-hero.php) — the one home of the name.
			'lp_cta_type'               => array( 'video', 'image', 'hero_animation', 'video_and_animation' ),
			'ty_cta_type'               => array( 'html', 'video', 'image' ),
			'webinar_source_toggle'     => array( 'default', 'youtube', 'iframe' ),
			'webinar_video_type_toggle' => array( 'iframe', 'youtube' ),
		);
		foreach ( $enums as $key => $allowed ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				continue;
			}
			// F1 (Prüfer 2026-09-12): webinar_video_type_toggle is the LIVE room's Embedded/YouTube
			// tab. An evergreen room picks its source with webinar_source_toggle and its embed code
			// with webinar_iframe_source, so an explicit write here is a dead value — refuse it
			// BEFORE storing (the evergreen iframe seam below still sets it internally when needed).
			if ( 'webinar_video_type_toggle' === $key && $evergreen ) {
				$reject(
					$key,
					'live_only',
					__( '"webinar_video_type_toggle" is the LIVE room\'s Embedded/YouTube tab — an evergreen room chooses its source with "webinar_source_toggle" and its embed code with "webinar_iframe_source".', 'webinar-ignition' )
				);
				continue;
			}
			$value = sanitize_key( (string) $raw[ $key ] );
			if ( in_array( $value, $allowed, true ) ) {
				$set( $key, $value );
				continue;
			}
			$reject(
				$key,
				'invalid_enum',
				sprintf(
					/* translators: 1: given value, 2: allowed values, 3: field label */
					__( '"%1$s" is not one of the allowed values (%2$s) for %3$s.', 'webinar-ignition' ),
					(string) $raw[ $key ],
					implode( ' | ', $allowed ),
					self::video_settings_field_label( $key )
				)
			);
		}
		// '0'/'1' flags. Both are shown in the Auto/Evergreen branch (UI/app/tab2.php:256-270,
		// "Video/Stream left and right click" + the MP4/WEBM "Video Controls") AND are
		// live-effective: webinar_live_overlay is read by the LIVE player
		// (wi_webinar_live_video_controls_blocked(), inc/wi-frontend-functions.php:6381, used at
		// inc/lp/partials/webinar_page/partials/webinar-live-video-content.php:108) and is also
		// shown in the live embedded part (UI/app/parts/tab2-embedded_video_settings.php:353-359);
		// webinar_show_videojs_controls is read by the evergreen MP4 player
		// (inc/lp/partials/auto-video.php:46) AND by the modern live room
		// (inc/lp/webinar-modern.php:552), so both formats may set them (Über-Korrektur-Fix 2026-09-12).
		foreach ( array( 'webinar_live_overlay', 'webinar_show_videojs_controls' ) as $key ) {
			if ( array_key_exists( $key, $raw ) ) {
				$set( $key, self::sanitize_video_flag_01( $raw[ $key ] ) );
			}
		}
		// 'yes'/'no' flags. Prüfer-Fix F1: "yes" for wi_streaming_use_global is REFUSED here.
		// The admin save does not merely set the flag — it pushes this campaign's video fields into
		// the INSTALL-WIDE profile (callback2.php ~3765: global integration, type, YouTube URL,
		// live-video embed and the 100ms template/streams), which silently rewrites every other
		// webinar on the site. A per-campaign AI write must not do that in the background; the
		// install-wide switch stays on the streaming settings page. "no" (use this campaign's own
		// settings) is the safe local write and is applied.
		if ( array_key_exists( 'wi_streaming_use_global', $raw ) ) {
			$want = self::sanitize_video_flag_yesno( $raw['wi_streaming_use_global'] );
			if ( 'yes' === $want ) {
				$current = isset( $webinar->wi_streaming_use_global ) ? self::sanitize_video_flag_yesno( $webinar->wi_streaming_use_global ) : 'no';
				if ( 'yes' !== $current ) {
					$reject(
						'wi_streaming_use_global',
						'global_profile_needs_page',
						__( 'I cannot switch this webinar onto the install-wide streaming defaults from here, because that rewrites the shared profile for every webinar on this site (video integration, source and 100ms template). Do it on the streaming settings page, or set this webinar\'s own video fields.', 'webinar-ignition' )
					);
				}
			} else {
				$set( 'wi_streaming_use_global', 'no' );
			}
		}
		// Video length (minutes) + loading copy.
		if ( array_key_exists( 'auto_video_length', $raw ) ) {
			$set( 'auto_video_length', (string) absint( $raw['auto_video_length'] ) );
		}
		if ( array_key_exists( 'auto_video_load', $raw ) ) {
			$set( 'auto_video_load', sanitize_text_field( (string) $raw['auto_video_load'] ) );
		}

		// --- Room-source seams (Prüfer-Fix F3/F4). Writing only the source field leaves the
		// campaign switched to another source, so the stored value never plays. The seam the
		// editor writes alongside is set here too, exactly like apply_embed_source() /
		// apply_room_video(). The cross-format reject for the two source fields already happened
		// BEFORE the write in the embed loop above (F1, Prüfer 2026-09-12) — here only the seam is
		// set, so a refused value can no longer be persisted and then reported.
		if ( ! $evergreen && array_key_exists( 'webinar_live_video', $raw ) ) {
			$set( 'video_integration', 'embeded_video' );
			$set( 'webinar_video_type_toggle', 'iframe' );
		}
		if ( $evergreen && array_key_exists( 'webinar_iframe_source', $raw ) ) {
			$set( 'video_integration', 'embeded_video' );
			if ( ! $explicit_toggle ) {
				$set( 'webinar_video_type_toggle', 'iframe' );
			}
			if ( ! $explicit_source ) {
				$set( 'webinar_source_toggle', 'iframe' );
			}
		}
		if ( $evergreen ) {
			// Setting the MP4/YouTube source makes it the room's active source when no explicit
			// toggle and no iframe source was given — otherwise it is stored and never played (F3).
			if ( ! $explicit_source && ! array_key_exists( 'webinar_iframe_source', $raw ) ) {
				if ( array_key_exists( 'webinar_youtube_url', $raw ) && '' !== trim( (string) $webinar->webinar_youtube_url ) ) {
					$set( 'webinar_source_toggle', 'youtube' );
				} elseif ( array_key_exists( 'auto_video_url', $raw ) && '' !== trim( (string) $webinar->auto_video_url ) ) {
					$set( 'webinar_source_toggle', 'default' );
				}
			}
		}
		// NOTE: the evergreen-only URL fields on a LIVE campaign were already rejected before the
		// write in the URL loop above — no second rejection here.

		// --- Multilingual stream lists (structured rows; parsers from the admin save path). ---
		// Prüfer-Fix F7: the manual save only parses the list of the ACTIVE video-type tab
		// (callback2.php ~3681 iframe / ~3708 youtube) — the other list is preserved, because
		// storing it would leave rows that never render. Mirror that gate here.
		$effective_toggle = ( isset( $webinar->webinar_video_type_toggle ) && in_array( (string) $webinar->webinar_video_type_toggle, array( 'iframe', 'youtube' ), true ) )
			? (string) $webinar->webinar_video_type_toggle
			: 'iframe';

		if ( array_key_exists( 'wi_100ms_language_streams', $raw ) && is_array( $raw['wi_100ms_language_streams'] ) ) {
			$rows     = array_values( array_filter( $raw['wi_100ms_language_streams'], 'is_array' ) );
			$default  = self::language_streams_default_index( $rows );
			$existing = ( ! empty( $webinar->wi_100ms_language_streams ) && is_array( $webinar->wi_100ms_language_streams ) ) ? $webinar->wi_100ms_language_streams : array();
			// F6: same match logic as the manual save (role-keyed), not the AJAX helper's
			// language-keyed lookup — see parse_100ms_streams_like_admin().
			$streams  = self::parse_100ms_streams_like_admin( $rows, $default, $existing );
			$set( 'wi_100ms_language_streams', $streams );
		}
		if ( array_key_exists( 'wi_100ms_multilingual_enabled', $raw ) ) {
			$set( 'wi_100ms_multilingual_enabled', self::sanitize_video_flag_yesno( $raw['wi_100ms_multilingual_enabled'] ) );
		}

		$wants_embed   = array_key_exists( 'wi_embed_language_streams', $raw ) || array_key_exists( 'wi_embed_multilingual_enabled', $raw );
		$wants_youtube = array_key_exists( 'wi_youtube_streams', $raw ) || array_key_exists( 'wi_youtube_multilingual_enabled', $raw );

		if ( $wants_embed && 'iframe' !== $effective_toggle ) {
			$reject(
				array_key_exists( 'wi_embed_language_streams', $raw ) ? 'wi_embed_language_streams' : 'wi_embed_multilingual_enabled',
				'wrong_video_mode',
				__( 'The embed language streams belong to the live room\'s "Embedded" source, and this webinar is set to YouTube — I left them untouched. Set webinar_video_type_toggle to "iframe" first.', 'webinar-ignition' )
			);
		} elseif ( array_key_exists( 'wi_embed_language_streams', $raw ) && is_array( $raw['wi_embed_language_streams'] ) && function_exists( 'wi_parse_embed_language_streams_from_post' ) ) {
			$post_input = array(
				'wi_embed_language_streams' => array_values( array_filter( $raw['wi_embed_language_streams'], 'is_array' ) ),
				'wi_embed_language_default' => self::language_streams_default_index( $raw['wi_embed_language_streams'] ),
			);
			$post_input['wi_embed_multilingual_enabled'] = array_key_exists( 'wi_embed_multilingual_enabled', $raw )
				? ( self::sanitize_video_flag_yesno( $raw['wi_embed_multilingual_enabled'] ) )
				: ( isset( $webinar->wi_embed_multilingual_enabled ) ? (string) $webinar->wi_embed_multilingual_enabled : 'no' );
			$parsed = wi_parse_embed_language_streams_from_post( $post_input );
			$set( 'wi_embed_language_streams', $parsed['streams'] );
			$set( 'wi_embed_multilingual_enabled', ! empty( $parsed['enabled'] ) ? 'yes' : 'no' );
		} elseif ( array_key_exists( 'wi_embed_multilingual_enabled', $raw ) ) {
			$set( 'wi_embed_multilingual_enabled', self::sanitize_video_flag_yesno( $raw['wi_embed_multilingual_enabled'] ) );
		}

		if ( $wants_youtube && 'youtube' !== $effective_toggle ) {
			$reject(
				array_key_exists( 'wi_youtube_streams', $raw ) ? 'wi_youtube_streams' : 'wi_youtube_multilingual_enabled',
				'wrong_video_mode',
				__( 'The YouTube language rooms belong to the live room\'s YouTube source, and this webinar is set to Embedded — I left them untouched. Set webinar_video_type_toggle to "youtube" first.', 'webinar-ignition' )
			);
		} elseif ( array_key_exists( 'wi_youtube_streams', $raw ) && is_array( $raw['wi_youtube_streams'] ) && function_exists( 'wi_parse_youtube_streams_from_post' ) ) {
			$post_input = array(
				'wi_youtube_streams' => array_values( array_filter( $raw['wi_youtube_streams'], 'is_array' ) ),
				'wi_youtube_default' => self::language_streams_default_index( $raw['wi_youtube_streams'] ),
			);
			$post_input['wi_youtube_multilingual_enabled'] = array_key_exists( 'wi_youtube_multilingual_enabled', $raw )
				? ( self::sanitize_video_flag_yesno( $raw['wi_youtube_multilingual_enabled'] ) )
				: ( isset( $webinar->wi_youtube_multilingual_enabled ) ? (string) $webinar->wi_youtube_multilingual_enabled : 'no' );
			$parsed = wi_parse_youtube_streams_from_post( $post_input );
			$set( 'wi_youtube_streams', $parsed['streams'] );
			$set( 'wi_youtube_multilingual_enabled', ! empty( $parsed['enabled'] ) ? 'yes' : 'no' );
		} elseif ( array_key_exists( 'wi_youtube_multilingual_enabled', $raw ) ) {
			$set( 'wi_youtube_multilingual_enabled', self::sanitize_video_flag_yesno( $raw['wi_youtube_multilingual_enabled'] ) );
		}

		return array_values( array_unique( $changed ) );
	}

	/**
	 * Read every video/room field apply_video_settings() writes back from a campaign object, in
	 * the same real campaign field names, so a client can confirm its own write with ONE read
	 * (F2, Prüfer 2026-09-12). Used by wi_get_webinar and wi_status via video_settings_state().
	 * The registration/thank-you CTA and room fields are flat scalars; the multilingual stream
	 * lists stay arrays (their rows are passed through untouched).
	 *
	 * @param object $webinar Campaign object.
	 * @return array
	 */
	private static function video_settings_readback( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return array();
		}
		$scalar_keys = array(
			// Registration CTA.
			'lp_cta_type', 'lp_cta_video_url', 'lp_cta_video_code', 'lp_cta_image', 'lp_cta_bg_color',
			// Thank-you CTA.
			'ty_cta_type', 'ty_cta_video_url', 'ty_cta_video_code', 'ty_cta_image', 'ty_cta_html', 'ty_cta_bg_color',
			// Room sources + live-room settings. video_integration is the room-source SEAM
			// apply_video_settings() sets alongside webinar_live_video / webinar_iframe_source
			// (D1, 2026-09-12): it was written but missing from this read-back, so a client could
			// not confirm it with one read.
			'auto_video_url', 'auto_video_url2', 'auto_video_length', 'auto_video_load',
			'webinar_youtube_url', 'webinar_iframe_source', 'webinar_video_type_toggle', 'webinar_live_video',
			'webinar_source_toggle', 'webinar_live_overlay', 'webinar_show_videojs_controls', 'webinar_live_bgcolor',
			'video_integration',
			// Streaming profile flag + multilingual switches.
			'wi_streaming_use_global', 'wi_100ms_multilingual_enabled', 'wi_embed_multilingual_enabled', 'wi_youtube_multilingual_enabled',
		);
		$out = array();
		foreach ( $scalar_keys as $key ) {
			$out[ $key ] = isset( $webinar->{$key} ) ? (string) $webinar->{$key} : '';
		}
		foreach ( array( 'wi_100ms_language_streams', 'wi_embed_language_streams', 'wi_youtube_streams' ) as $key ) {
			$out[ $key ] = ( isset( $webinar->{$key} ) && is_array( $webinar->{$key} ) ) ? array_values( $webinar->{$key} ) : array();
		}
		return $out;
	}

	/**
	 * #video-inherited (Tobias 2026-10-05): describe the video a freshly created or imported
	 * campaign carries, so a create/import answer NAMES it instead of taking it over silently.
	 * Reads the REAL campaign fields through the same read-back the video_settings path uses,
	 * so there is one vocabulary. Only a surface that actually holds a video is named; an image
	 * CTA is not a video. Returns summary '' when the campaign carries no video at all.
	 *
	 * @param object $webinar Campaign object.
	 * @return array{summary:string,surfaces:array<string,string>}
	 */
	private static function inherited_video_state( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return array( 'summary' => '', 'surfaces' => array() );
		}
		$vs       = self::video_settings_readback( $webinar );
		$surfaces = array();

		if ( 'image' !== (string) $vs['lp_cta_type'] ) {
			if ( '' !== (string) $vs['lp_cta_video_url'] ) {
				$surfaces['registration_teaser'] = 'registration page teaser video (MP4): ' . (string) $vs['lp_cta_video_url'];
			} elseif ( '' !== (string) $vs['lp_cta_video_code'] ) {
				$surfaces['registration_teaser'] = 'registration page teaser video (embed code)';
			}
		}
		if ( 'image' !== (string) $vs['ty_cta_type'] ) {
			if ( '' !== (string) $vs['ty_cta_video_url'] ) {
				$surfaces['thank_you'] = 'thank-you page video (MP4): ' . (string) $vs['ty_cta_video_url'];
			} elseif ( '' !== (string) $vs['ty_cta_video_code'] ) {
				$surfaces['thank_you'] = 'thank-you page video (embed code)';
			}
		}
		if ( '' !== (string) $vs['auto_video_url'] ) {
			$surfaces['room'] = 'webinar room video (MP4): ' . (string) $vs['auto_video_url'];
		} elseif ( '' !== (string) $vs['webinar_youtube_url'] ) {
			$surfaces['room'] = 'webinar room YouTube video: ' . (string) $vs['webinar_youtube_url'];
		} elseif ( '' !== (string) $vs['webinar_iframe_source'] ) {
			$surfaces['room'] = 'webinar room embedded video (iframe code)';
		} elseif ( '' !== (string) $vs['webinar_live_video'] ) {
			$surfaces['room'] = 'live-room video embed code';
		}

		return array(
			'summary'  => implode( '; ', $surfaces ),
			'surfaces' => $surfaces,
		);
	}

	/**
	 * #video-inherited (Tobias 2026-10-05): the ONE clarify block a create/import result carries
	 * when it must ask about the video ONCE. It is result data, not a prompt block: the agent
	 * reads it and can answer in the same or the next turn. Two shapes — a source that brought a
	 * video may keep it or be replaced, a campaign without any video asks whether to set one now.
	 *
	 * @param bool $has_video Whether the campaign carries a video after the create/import.
	 * @return array<string,mixed>
	 */
	private static function inherited_video_question( $has_video ) {
		if ( $has_video ) {
			return array(
				'id'             => 'video_inherited_confirm',
				'prompt'         => __( 'The source brought a video along. Keep it as it is, or set a different one?', 'webinar-ignition' ),
				'hint'           => '',
				'options'        => array(
					array( 'id' => 'keep', 'label' => __( 'Keep the inherited video', 'webinar-ignition' ), 'recommended' => true ),
					array( 'id' => 'replace', 'label' => __( 'Set a different video', 'webinar-ignition' ) ),
					array( 'id' => 'later', 'label' => __( 'Decide later', 'webinar-ignition' ) ),
				),
				'allow_other'    => true,
				'allow_multiple' => false,
			);
		}
		return array(
			'id'             => 'video_setup',
			'prompt'         => __( 'Should I set a video for this webinar now, or later?', 'webinar-ignition' ),
			'hint'           => __( 'This is about the video shown on the registration page, the thank-you page and in the webinar room.', 'webinar-ignition' ),
			'options'        => array(
				array( 'id' => 'set_now', 'label' => __( 'Set a video now', 'webinar-ignition' ) ),
				array( 'id' => 'later', 'label' => __( 'Later, skip for now', 'webinar-ignition' ) ),
			),
			'allow_other'    => true,
			'allow_multiple' => false,
		);
	}

	/**
	 * The video/room read-back for one campaign id in the real field vocabulary, shared by
	 * wi_get_webinar and wi_status so both always report the same truth. Returns null for an
	 * unknown campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array|null
	 */
	public static function video_settings_state( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return null;
		}
		$campaign = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $campaign ) ) {
			return null;
		}
		return self::video_settings_readback( $campaign );
	}

	/**
	 * Plain-language label for one video_settings key, for a host-facing rejection sentence.
	 * Reuses the campaign field labels so the same field reads the same way everywhere; falls
	 * back to a generic phrase rather than ever printing a raw field key to the host.
	 *
	 * @param string $key Canonical campaign field name.
	 * @return string
	 */
	private static function video_settings_field_label( $key ) {
		$label = self::campaign_field_label( (string) $key );
		return ( '' !== $label ) ? $label : __( 'that setting', 'webinar-ignition' );
	}

	/**
	 * Normalize a 100ms stream role exactly like the manual save does (callback2.php): lowercase,
	 * every run of non-alphanumeric characters to "-", trimmed.
	 *
	 * @param mixed $role Raw role.
	 * @return string
	 */
	private static function normalize_stream_role_key( $role ) {
		$role = strtolower( trim( (string) $role ) );
		$role = preg_replace( '/[^a-z0-9]+/', '-', $role );
		return trim( (string) $role, '-' );
	}

	/**
	 * #video-fields F6 (2026-09-12): parse 100ms language-stream rows with the SAME match logic
	 * the manual save uses (callback2.php ~3621-3651): the existing row — and with it the saved
	 * room id and join codes — is looked up by the normalized hms_role. The premium helper
	 * wi_100ms_parse_posted_language_streams() (used by the create-room AJAX) matches by
	 * language_code instead, so the same POST stored a different row depending on the path. This
	 * mirrors the save path, so a video_settings write lands exactly as a manual save would.
	 *
	 * TODO(one-truth): the inline loop in callback2.php should be replaced by THIS function (or
	 * the helper), so the two cannot drift apart again. Left as a restposten because that loop is
	 * on the live admin save path and changing it is a separate, riskier step.
	 *
	 * @param array $rows          Posted rows (list).
	 * @param int   $default_index Default row index.
	 * @param array $existing      Saved campaign rows (list).
	 * @return array
	 */
	private static function parse_100ms_streams_like_admin( $rows, $default_index, $existing ) {
		$out = array();
		if ( ! is_array( $rows ) ) {
			return $out;
		}
		$default_index = absint( $default_index );
		$max           = function_exists( 'wi_100ms_max_language_rooms' ) ? wi_100ms_max_language_rooms() : 24;

		$by_role = array();
		foreach ( (array) $existing as $row ) {
			if ( ! is_array( $row ) || empty( $row['hms_role'] ) ) {
				continue;
			}
			$role_key = self::normalize_stream_role_key( $row['hms_role'] );
			if ( '' !== $role_key ) {
				$by_role[ $role_key ] = $row;
			}
		}

		foreach ( array_slice( $rows, 0, $max, true ) as $index => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) ? sanitize_text_field( (string) $row['label'] ) : '';
			$lang  = isset( $row['language_code'] ) ? sanitize_key( (string) $row['language_code'] ) : '';
			$role  = isset( $row['hms_role'] ) ? self::normalize_stream_role_key( $row['hms_role'] ) : '';
			if ( '' === $label && '' === $role ) {
				continue;
			}
			if ( '' === $lang ) {
				$lang = sanitize_key( $label );
			}
			if ( '' === $role && '' !== $lang ) {
				$role = 'viewer-' . $lang;
			}
			$existing_row = isset( $by_role[ $role ] ) ? $by_role[ $role ] : array();
			$posted_room  = isset( $row['hms_room_id'] ) ? sanitize_text_field( (string) $row['hms_room_id'] ) : '';
			$room_id      = '' !== $posted_room
				? $posted_room
				: ( isset( $existing_row['hms_room_id'] ) ? sanitize_text_field( (string) $existing_row['hms_room_id'] ) : '' );
			$out[]        = array(
				'label'             => $label,
				'language_code'     => $lang,
				'hms_role'          => $role,
				'hms_room_id'       => $room_id,
				'hms_attendee_code' => isset( $existing_row['hms_attendee_code'] ) ? sanitize_text_field( (string) $existing_row['hms_attendee_code'] ) : '',
				'hms_admin_code'    => isset( $existing_row['hms_admin_code'] ) ? sanitize_text_field( (string) $existing_row['hms_admin_code'] ) : '',
				'is_default'        => ( (int) $index === $default_index ),
			);
		}
		if ( ! empty( $out ) && ! array_filter( wp_list_pluck( $out, 'is_default' ) ) ) {
			$out[0]['is_default'] = true;
		}
		return $out;
	}

	/**
	 * Human message for refused/failed video surfaces (used when nothing else applied so the chat
	 * asks the host for a real MP4 instead of showing a bare "nothing changed").
	 *
	 * @param array $failures [{surface, reason}].
	 * @return string
	 */
	private static function video_failures_message( $failures ) {
		foreach ( (array) $failures as $f ) {
			// #video-fields F5 (2026-09-12): a rejected video_settings value carries its own
			// host sentence — name it first, so an invalid colour/URL does not end as a generic
			// "give me an MP4".
			if ( ! empty( $f['message'] ) ) {
				return (string) $f['message'];
			}
			if ( isset( $f['surface'] ) && 'room' === $f['surface'] && ! empty( $f['reason'] ) && 'apply_error' !== $f['reason'] ) {
				return (string) $f['reason'];
			}
		}
		return __( 'That video could not be applied. Give me a self-hosted MP4 for the webinar room and I will set it.', 'webinar-ignition' );
	}

	/**
	 * Machine code for the "only failures happened, nothing changed" return. A refused room
	 * embed stays 'room_needs_mp4'; a rejected video_settings value (F5) gets its own code so a
	 * wrong colour is not answered with "room needs an MP4".
	 *
	 * @param array $failures [{surface?, reason?, message?}].
	 * @return string
	 */
	private static function video_failures_code( $failures ) {
		foreach ( (array) $failures as $f ) {
			if ( isset( $f['surface'] ) && 'room' === $f['surface'] ) {
				return 'room_needs_mp4';
			}
		}
		return 'video_settings_rejected';
	}

	/**
	 * #A-live applied==narrated: the fluid chat spells the evergreen schedule + MP4 into the
	 * canonical intent (and apply_plan copies plan intent into every step's args). Parse them here
	 * so create/improve/configure emit the real schedule/media args even when the structured planner
	 * did not carry them. Structured args already present are never overwritten.
	 *
	 * @param array $args Tool args (may contain 'intent').
	 * @return array
	 */
	private static function augment_agent_args_from_intent( $args ) {
		if ( ! is_array( $args ) ) {
			return $args;
		}
		$intent = isset( $args['intent'] ) ? (string) $args['intent'] : '';
		if ( '' === $intent ) {
			return $args;
		}
		// WEBINAR language (facts.language) — never guessed, only this explicit "Language: xx"
		// marker. Explicit structured args (already-resolved $args['language']) always win.
		if ( empty( $args['language'] ) ) {
			$lang = self::parse_language_from_intent( $intent );
			if ( '' !== $lang ) {
				$args['language'] = $lang;
			}
		}
		if ( empty( $args['schedule'] ) ) {
			$sched = self::parse_evergreen_schedule_from_intent( $intent );
			if ( ! empty( $sched ) ) {
				$args['schedule'] = $sched;
			}
		} elseif ( is_array( $args['schedule'] ) && empty( $args['schedule']['timezone'] ) ) {
			// #evergreen-tz (2026-09-13): the structured planner can hand a schedule WITHOUT the
			// zone while the canonical intent carries it. Take over ONLY the zone — the blocks
			// stay exactly what the caller resolved.
			$wi_sched_tz = self::parse_evergreen_schedule_from_intent( $intent );
			if ( ! empty( $wi_sched_tz['timezone'] ) ) {
				$args['schedule']['timezone'] = $wi_sched_tz['timezone'];
			}
		}
		// #E-055: the absolute day, carried the same mechanical way as the language and schedule
		// above instead of hoping a rule-based planner passes it as an argument. This runs in all
		// three write tools (create/configure/improve), so the named day survives even when the
		// step that reached apply_plan() carries no timing args at all. A date the CALLER already
		// resolved always wins. A day count sitting beside it is left alone on purpose: the ONE
		// place that decides between the two stays apply_start_offset_days(), where the named day
		// beats the count — two rules in two files is how they drift apart.
		if ( empty( $args['start_date'] ) ) {
			$start_date_txt = self::extract_start_date_from_intent( $intent );
			if ( '' !== $start_date_txt ) {
				$args['start_date'] = $start_date_txt;
			}
		}
		// DIE UHRZEIT UND IHRE ZONE (Tobias 2026-12-02, Befund B7): mit der Pflicht-Uhrzeit
		// reicht es nicht mehr, dass nur der Plan-Schritt sie aus dem Satz liest. Der Anlege-Weg
		// (tool_create_webinar) bekommt die Args und muss die genannte Zeit selbst sehen, sonst
		// haelt die Sperre ein Webinar an, dessen Uhrzeit der Gastgeber laengst genannt hat.
		if ( empty( $args['start_time'] ) || empty( $args['start_timezone'] ) ) {
			$wi_time_from_intent = self::parse_start_time_from_intent( $intent );
			if ( '' !== $wi_time_from_intent['time'] && empty( $args['start_time'] ) ) {
				$args['start_time'] = $wi_time_from_intent['time'];
			}
			if ( '' !== $wi_time_from_intent['timezone'] && empty( $args['start_timezone'] ) ) {
				$args['start_timezone'] = $wi_time_from_intent['timezone'];
			}
		}
		// #A1371: the credibility line the host gave about himself, carried the same mechanical way
		// as the language above instead of hoping the model passes it as an argument.
		if ( empty( $args['host_info'] ) ) {
			$host_info = self::parse_host_info_from_intent( $intent );
			if ( '' !== $host_info ) {
				$args['host_info'] = $host_info;
			}
		}
		// WER HÄLT DAS WEBINAR (Befund 1d): the presenter's NAME, carried the same mechanical way
		// as the credibility line above — the panel spells it into the intent, so it survives even
		// when the step that reached apply_plan() carries no host argument at all.
		if ( empty( $args['host'] ) ) {
			$host_name = self::parse_host_name_from_intent( $intent );
			if ( '' !== $host_name ) {
				$args['host'] = $host_name;
			}
		}
		// #A1377: the host's own answer to "what should be different afterwards" — carried the same
		// mechanical way as the credibility line above. Without it the AI writer is handed
		// "Goal: <the topic>" (measured through build_wizard_session_for_agent() on staging), i.e.
		// the subject of the webinar in place of its purpose.
		if ( empty( $args['primary_goal'] ) ) {
			$primary_goal = self::parse_primary_goal_from_intent( $intent );
			if ( '' !== $primary_goal ) {
				$args['primary_goal'] = $primary_goal;
			}
		}
		// DIE FUENF LERNFAKTEN (Tobias 2026-12-02, Befund B7/B8): sie stehen im Auftragssatz als
		// ausdrueckliche Marken ('. Host offering: "…"' usw., geschrieben von
		// wiP6FactClauses() in assets/wi-agent-admin.js). Bis eben las nur der Goal-Parser
		// daraus; die anderen vier kamen im Anlege-Weg nie an und konnten deshalb auch nicht
		// als Pflicht geprueft werden. Dieselbe Marke, dieselbe Regel: nur was ausdruecklich
		// dasteht, wird uebernommen, nie geraten.
		foreach ( self::learning_fact_markers() as $wi_lf_arg => $wi_lf_marker ) {
			if ( ! empty( $args[ $wi_lf_arg ] ) ) {
				continue;
			}
			$wi_lf_value = self::parse_quoted_marker_from_intent( $intent, $wi_lf_marker );
			if ( '' !== $wi_lf_value ) {
				$args[ $wi_lf_arg ] = $wi_lf_value;
			}
		}
		// THREE SEPARATE VIDEOS from the canonical intent: route a surface-labelled URL to the right
		// arg so the UI-spelled path (facts.reg_video / facts.webinar_video / facts.ty_video ->
		// intent text) lands each video on its own surface. Explicit structured args always win.
		$surfaces = self::parse_video_surfaces_from_intent( $intent );
		foreach ( array( 'reg_media', 'ty_media', 'room_media' ) as $arg_key ) {
			if ( empty( $args[ $arg_key ] ) && ! empty( $surfaces[ $arg_key ] ) ) {
				$args[ $arg_key ] = $surfaces[ $arg_key ];
			}
		}
		// Legacy generic media grab (first .mp4 in the intent) ONLY when no explicit surface was
		// detected — otherwise a room-only MP4 would leak onto the reg page (the exact conflation
		// the three-surface split fixes). Explicit surfaces are authoritative.
		if ( empty( $args['media'] ) && empty( $surfaces ) ) {
			$media = self::parse_media_from_intent( $intent );
			if ( ! empty( $media ) ) {
				$args['media'] = $media;
			}
		}
		return $args;
	}

	/**
	 * Parse surface-labelled video URLs out of the canonical intent text so each of the three
	 * separate videos (registration teaser / thank-you clip / webinar-room MP4) lands on the RIGHT
	 * surface. Recognizes clauses like "registration teaser video: <url>", "thank-you video: <url>",
	 * "webinar room video (MP4): <url>". Returns {reg_media?, ty_media?, room_media?}.
	 *
	 * @param string $intent Intent text.
	 * @return array
	 */
	private static function parse_video_surfaces_from_intent( $intent ) {
		$intent = (string) $intent;
		$out    = array();
		// Registration teaser.
		if ( preg_match( '/(?:registration|reg(?:istrierung)?s?[- ]?(?:page|seite)?)[^.;\n]*?(?:teaser|video|clip)[^.;\n:]*:\s*(https?:\/\/\S+)/iu', $intent, $m ) ) {
			$out['reg_media'] = self::media_frame_from_url( $m[1] );
		}
		// Thank-you clip.
		if ( preg_match( '/(?:thank[- ]?you|thankyou|danke|ty)[^.;\n]*?(?:video|clip)[^.;\n:]*:\s*(https?:\/\/\S+)/iu', $intent, $m ) ) {
			$out['ty_media'] = self::media_frame_from_url( $m[1] );
		}
		// Webinar-room recording (MP4).
		if ( preg_match( '/(?:webinar[- ]?room|room|live[- ]?room|webinarraum|webinar[- ]?(?:recording|video|mp4)|raum)[^.;\n]*?(?:video|recording|mp4)?[^.;\n:]*:\s*(https?:\/\/\S+)/iu', $intent, $m ) ) {
			$frame = self::media_frame_from_url( $m[1] );
			if ( ! empty( $frame ) && 'mp4' === $frame['type'] ) {
				$out['room_media'] = $frame;
			}
		}
		return array_filter( $out );
	}

	/**
	 * Build a media frame {type,url} from a bare URL: .mp4 -> mp4; youtube/vimeo -> youtube;
	 * else external. Trailing punctuation trimmed.
	 *
	 * @param string $url URL token.
	 * @return array
	 */
	private static function media_frame_from_url( $url ) {
		$url = rtrim( trim( (string) $url ), '.,);\'"' );
		if ( '' === $url ) {
			return array();
		}
		if ( preg_match( '/\.mp4(?:\?\S*)?$/i', $url ) ) {
			return array( 'type' => 'mp4', 'url' => $url );
		}
		if ( preg_match( '#youtube\.com|youtu\.be|vimeo\.com#i', $url ) ) {
			return array( 'type' => 'youtube', 'url' => $url );
		}
		return array( 'type' => 'external', 'url' => $url );
	}

	/**
	 * Parse an evergreen recurring schedule out of the canonical intent text produced by the fluid
	 * chat: "Evergreen recurring schedule: turn OFF same-day instant access …; a session at 10:00 on
	 * mon/wed/fri; a session at 18:00 on mon/wed. …". Returns the raw schedule shape that
	 * sanitize_evergreen_schedule_arg()/apply_evergreen_schedule() consume, or [].
	 *
	 * @param string $intent Intent text.
	 * @return array
	 */
	private static function parse_evergreen_schedule_from_intent( $intent ) {
		$intent = (string) $intent;
		$has = ( false !== stripos( $intent, 'recurring schedule' ) )
			|| ( false !== stripos( $intent, 'session at' ) )
			|| ( false !== stripos( $intent, 'instant access' ) )
			|| ( false !== stripos( $intent, 'sofortzugang' ) );
		if ( ! $has ) {
			return array();
		}
		$out = array();
		if ( preg_match( '/(?:turn\s+off|no|kein|deaktiv|disable)[^.;]*(?:instant\s+access|sofortzugang)/iu', $intent )
			|| preg_match( '/(?:instant\s+access|sofortzugang)[^.;]*(?:\boff\b|\baus\b|deaktiv)/iu', $intent ) ) {
			$out['instant_access'] = false;
		} elseif ( preg_match( '/keep[^.;]*(?:instant\s+access|sofortzugang)[^.;]*\bon\b/iu', $intent )
			|| preg_match( '/(?:instant\s+access|sofortzugang)[^.;]*\b(?:on|an|aktiv)\b/iu', $intent ) ) {
			$out['instant_access'] = true;
		}
		// #evergreen-tz (2026-09-13): the recurring air-times' own IANA zone, carried in the same
		// canonical intent ("… timezone Europe/Berlin …"). Only an IANA-looking token is taken;
		// sanitize_evergreen_schedule_arg() validates it afterwards (invalid -> ignored).
		if ( preg_match( '/(?:timezone|zeitzone)\s*[:=]?\s*([A-Za-z]+\/[A-Za-z_+0-9-]+)/iu', $intent, $tzm ) ) {
			$out['timezone'] = trim( $tzm[1] );
		}
		$blocks = array();
		if ( preg_match_all(
			'/(?:session|termin)\s+(?:at|um)\s*(\d{1,2}(?:[:.]\d{2})?\s*(?:am|pm|uhr)?)\s+(?:on|am|an)\s+([a-zäöü0-9\/,\s\.]+?)(?=\s*(?:;|\.|$|,?\s*(?:a\s+session|and\b|und\b|ein\s+termin)))/iu',
			$intent,
			$mm,
			PREG_SET_ORDER
		) ) {
			foreach ( $mm as $m ) {
				$time = trim( $m[1] );
				$days = array_filter( preg_split( '/[\/,\s]+/u', trim( $m[2] ) ) );
				if ( '' !== $time && ! empty( $days ) ) {
					$blocks[] = array( 'time' => $time, 'weekdays' => array_values( $days ) );
				}
			}
		}
		if ( ! empty( $blocks ) ) {
			$out['blocks'] = $blocks;
		}
		return $out;
	}

	/**
	 * Parse a recorded-video URL from the canonical intent ("… put it on the registration page:
	 * https://…mp4"). Returns a media frame {type:mp4,url} or [].
	 *
	 * @param string $intent Intent text.
	 * @return array
	 */
	private static function parse_media_from_intent( $intent ) {
		$intent = (string) $intent;
		if ( preg_match( '/https?:\/\/\S+\.mp4(?:\?\S*)?/i', $intent, $m ) ) {
			return array( 'type' => 'mp4', 'url' => rtrim( $m[0], '.,);' ) );
		}
		if ( preg_match( '/registration page:\s*(https?:\/\/\S+)/i', $intent, $m ) ) {
			return array( 'type' => 'mp4', 'url' => rtrim( $m[1], '.,);' ) );
		}
		return array();
	}

	private static function extract_id( $text ) {
		$id = self::extract_webinar_id( $text );
		if ( $id > 0 ) {
			return $id;
		}
		if ( preg_match( '/\b(\d{1,10})\b/', $text, $m ) ) {
			return (int) $m[1];
		}
		return 0;
	}

	/**
	 * Prefer explicit webinar/campaign id forms over the first bare digit (#A1217).
	 * Handles: "webinar 8", "webinars Nummer 8", "Nummer 8", "#8".
	 *
	 * @param string $text Intent text.
	 * @return int
	 */
	private static function extract_webinar_id( $text ) {
		$text = (string) $text;
		if ( preg_match( '/\b(?:webinar|campaign|kampagne)s?\s*(?:nummer|number|nr\.?|#)?\s*(\d{1,10})\b/iu', $text, $m ) ) {
			return absint( $m[1] );
		}
		if ( preg_match( '/\b(?:nummer|number|nr\.?)\s*(\d{1,10})\b/iu', $text, $m ) ) {
			return absint( $m[1] );
		}
		if ( preg_match( '/#(\d{1,10})\b/', $text, $m ) ) {
			return absint( $m[1] );
		}
		return 0;
	}

	private static function preview_plan_control_fast_path( $intent, $lower ) {
		$steps        = array();
		$notes        = array();
		$wants_create = (bool) preg_match( '/\b(create|new|add|generate|build|make|erstelle|verbesser|improve|update|change)\b/u', $lower );

		if ( preg_match( '/\b(publish|go live|activate)\b/', $lower ) && ! $wants_create ) {
			$steps[] = array(
				'tool'  => 'wi_master_switch',
				'scope' => 'control',
				'args'  => array( 'id' => self::extract_id( $lower ), 'status' => 'publish' ),
				'label' => __( 'Publish a webinar (confirmation required)', 'webinar-ignition' ),
			);
		} elseif ( preg_match( '/\b(unpublish|pause|draft|disable)\b/', $lower ) && ! $wants_create ) {
			$steps[] = array(
				'tool'  => 'wi_master_switch',
				'scope' => 'control',
				'args'  => array( 'id' => self::extract_id( $lower ), 'status' => 'draft' ),
				'label' => __( 'Unpublish a webinar (confirmation required)', 'webinar-ignition' ),
			);
		} elseif ( ! $wants_create
			&& preg_match( '/\b(countdown|live|replay|closed)\b/', $lower, $rm )
			&& preg_match( '/\b(?:room|webinar_switch|phase|switch(?:\s+room)?|set\s+(?:room|webinar))\b/', $lower ) ) {
			$room = sanitize_key( $rm[1] );
			if ( in_array( $room, array( 'countdown', 'live', 'replay', 'closed' ), true ) ) {
				$steps[] = array(
					'tool'  => 'wi_room_switch',
					'scope' => 'control',
					'args'  => array(
						'id'     => self::extract_id( $lower ),
						'status' => $room,
					),
					'label' => sprintf(
						/* translators: %s: room phase */
						__( 'Set room phase to %s (confirmation required; draft stays draft)', 'webinar-ignition' ),
						$room
					),
				);
				$notes[] = __( 'Room switch does not publish. Draft webinars stay unpublished until you publish.', 'webinar-ignition' );
			}
		} elseif ( preg_match( '/\b(list|show|which|what|welche|zeige|liste)\b/u', $lower )
			&& ! preg_match( '/\b(improve|update|change|create|new|erstelle|erstell|verbesser|(?:ä|ae)nder|topic|thema)\b/u', $lower ) ) {
			$steps[] = array(
				'tool'  => 'wi_list_webinars',
				'scope' => 'read',
				'args'  => array( 'limit' => 50 ),
				'label' => __( 'List your webinars', 'webinar-ignition' ),
			);
		}

		if ( empty( $steps ) ) {
			return null;
		}

		$needs_confirm = false;
		foreach ( $steps as $s ) {
			if ( in_array( $s['scope'], array( 'content', 'control' ), true ) ) {
				$needs_confirm = true;
			}
		}
		self::record_audit( 'preview_plan_control', array( 'steps' => count( $steps ) ) );
		$payload = self::pack_plan_response(
			array(
				'intent'         => $intent,
				'steps'          => $steps,
				'notes'          => $notes,
				'needs_confirm'  => $needs_confirm,
				'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			),
			array(),
			$intent
		);
		return self::ok( $payload );
	}

	/**
	 * #A1232: detect create/improve write intents (read/list/room excluded).
	 *
	 * @param string $intent Raw intent.
	 * @param string $lower  Lowercased intent.
	 * @return bool
	 */
	private static function agent_is_write_intent( $intent, $lower ) {
		$room_only = (bool) preg_match( '/\b(countdown|live|replay|closed)\b/', $lower )
			&& (bool) preg_match( '/\b(?:room|webinar_switch|phase|switch(?:\s+room)?|set\s+(?:room|webinar))\b/', $lower );
		if ( $room_only ) {
			return false;
		}
		$read_only = (bool) preg_match( '/\b(list|show|which|what|welche|zeige|liste)\b/u', $lower )
			&& ! preg_match( '/\b(improve|update|change|create|new|verbesser|(?:ä|ae)nder|topic|thema)\b/u', $lower );
		if ( $read_only ) {
			return false;
		}
		if ( preg_match( '/\b(?:topic|thema)\s*:/', $lower ) ) {
			return true;
		}
		if ( preg_match( '/\b(create|new|add|generate|build|make|erstelle|erstell|improve|update|change|verbesser|aktualisier|(?:ä|ae)nder)\b/u', $lower ) ) {
			return true;
		}
		if ( preg_match( '/\b(?:titel|title)\b/u', $lower ) && preg_match( '/\b(?:statt|schreibe|replace|append|einfüg|füge|fuege)\b/u', $lower ) ) {
			return true;
		}
		if ( self::extract_webinar_id( $intent ) > 0 && preg_match( '/\b(?:webinar|campaign|kampagne)\b/u', $lower ) ) {
			return (bool) preg_match( '/\b(improve|update|change|verbesser|(?:ä|ae)nder|statt|schreibe|titel|title|mail|reminder)\b/u', $lower );
		}
		return false;
	}

	/**
	 * #A1241 debug session log (staging uploads, removed after verify).
	 *
	 * @param string               $hypothesis_id Hypothesis id.
	 * @param string               $location      Code location.
	 * @param string               $message       Short message.
	 * @param array<string,mixed>  $data          Safe payload.
	 */
	private static function agent_debug_log( $hypothesis_id, $location, $message, $data = array() ) {
		unset( $hypothesis_id, $location, $message, $data );
	}

	/**
	 * Whether create title is still the generic default (#A1242).
	 *
	 * @param string $title Title candidate.
	 * @return bool
	 */
	private static function is_generic_create_title( $title ) {
		$t = trim( (string) $title );
		if ( '' === $t ) {
			return true;
		}
		$defaults = array(
			__( 'New live webinar', 'webinar-ignition' ),
			__( 'New evergreen webinar', 'webinar-ignition' ),
		);
		return in_array( $t, $defaults, true );
	}

	/**
	 * Derive a readable webinar title from topic text (#A1242).
	 *
	 * @param string $topic Topic string.
	 * @return string
	 */
	private static function suggest_title_from_topic( $topic ) {
		$topic = trim( wp_strip_all_tags( (string) $topic ) );
		if ( strlen( $topic ) < 4 ) {
			return '';
		}
		$pref = self::TITLE_PREFERRED_LEN;
		$re   = '/^(.{10,' . (int) $pref . '}?)(?:[.:!?]\s|$)/u';
		if ( preg_match( $re, $topic, $m ) ) {
			return sanitize_text_field( trim( $m[1] ) );
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $topic, 0, $pref ) : substr( $topic, 0, $pref );
		return sanitize_text_field( trim( (string) self::truncate_title_at_word( (string) $cut, $pref ) ) );
	}

	/**
	 * Host explicitly wants the long title (quoted or "exact title") (#A1247).
	 *
	 * @param string $intent Raw intent.
	 * @return bool
	 */
	private static function intent_keeps_long_title( $intent ) {
		$intent = trim( (string) $intent );
		if ( '' === $intent ) {
			return false;
		}
		$quoted = self::extract_quoted_title( $intent );
		if ( '' !== $quoted ) {
			$qlen = function_exists( 'mb_strlen' ) ? mb_strlen( $quoted ) : strlen( $quoted );
			if ( $qlen > self::TITLE_PREFERRED_LEN ) {
				return true;
			}
		}
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $intent, 'UTF-8' ) : strtolower( $intent );
		if ( preg_match( '/\b(?:exact|genau|voll(?:ständig|staendig|standig)?|unver(?:ändert|andert)|long|lang(?:en|er)?)\s+(?:title|titel)\b/u', $lower ) ) {
			return true;
		}
		if ( preg_match( '/\b(?:title|titel)\s+(?:exact|genau|unver(?:ändert|andert)|so\s+lassen|as\s+is|unchanged)\b/u', $lower ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Parse max title length from improve/create intent (#A1253).
	 *
	 * @param string $intent Raw intent.
	 * @return int 0 when no explicit or implicit shorten cap.
	 */
	private static function extract_title_max_len_from_intent( $intent ) {
		$intent = trim( (string) $intent );
		if ( '' === $intent ) {
			return 0;
		}
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $intent, 'UTF-8' ) : strtolower( $intent );
		if ( preg_match( '/\b(?:under|below|max(?:imum)?|at most|up to|unter|h(?:oe|ö)chstens|maximal)\s+(\d{2,3})\s*(?:chars?|characters?|zeichen)?\b/u', $lower, $m ) ) {
			return max( 12, min( self::TITLE_MAX_LEN, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(\d{2,3})\s*(?:chars?|characters?|zeichen)\b/u', $lower, $m ) && preg_match( '/\b(?:shorten|shorter|k(?:ue|ü)rz|k(?:ue|ü)rzer)\b/u', $lower ) ) {
			return max( 12, min( self::TITLE_MAX_LEN, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(?:shorten|shorter|make.*title.*short|k(?:ue|ü)rz(?:en|er)?(?:er)?(?:en)?)\s+(?:the\s+)?(?:title|titel)\b/u', $lower ) ) {
			return self::TITLE_PREFERRED_LEN;
		}
		return 0;
	}

	/**
	 * Trim title at word boundary for room header + mail subject (#A1247).
	 *
	 * @param string $title   Title text.
	 * @param int    $max_len Max characters.
	 * @return string
	 */
	private static function truncate_title_at_word( $title, $max_len ) {
		$title = trim( (string) $title );
		if ( '' === $title ) {
			return '';
		}
		$max_len = max( 12, (int) $max_len );
		$len     = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
		if ( $len <= $max_len ) {
			return $title;
		}
		$cut = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, $max_len ) : substr( $title, 0, $max_len );
		if ( preg_match( '/^(.+)\s+\S*$/u', $cut, $m ) ) {
			$cut = rtrim( $m[1] );
		}
		$cut = rtrim( $cut, '.,;:-' );
		// #TITLE-FIX (2026-08-31): re-attach one closing "!"/"?" when the original title ended
		// with it and the word-boundary cut above dropped it — so a confirmed ~80-char title
		// keeps its exclamation mark instead of silently ending on a mid-word fragment.
		$last_orig = function_exists( 'mb_substr' ) ? mb_substr( $title, -1 ) : substr( $title, -1 );
		if ( ( '!' === $last_orig || '?' === $last_orig )
			&& '!' !== ( function_exists( 'mb_substr' ) ? mb_substr( $cut, -1 ) : substr( $cut, -1 ) )
			&& '?' !== ( function_exists( 'mb_substr' ) ? mb_substr( $cut, -1 ) : substr( $cut, -1 ) ) ) {
			$cut .= $last_orig;
		}
		return $cut;
	}

	/**
	 * Prefer a short title unless the host asked to keep the long one (#A1247).
	 *
	 * @param string $title  Candidate title.
	 * @param string $intent Raw intent (optional).
	 * @return array{title:string,shortened:bool}
	 */
	private static function finalize_agent_webinar_title( $title, $intent = '' ) {
		$title = self::sanitize_title_candidate( $title );
		if ( '' === $title ) {
			return array(
				'title'     => '',
				'shortened' => false,
			);
		}
		if ( self::intent_keeps_long_title( $intent ) ) {
			return array(
				'title'     => $title,
				'shortened' => false,
			);
		}
		// #TITLE-FIX (2026-08-31): truncate only above the hard cap TITLE_MAX_LEN (80), not at
		// the soft TITLE_PREFERRED_LEN (55) — a host-confirmed title up to 80 chars stays
		// untouched instead of being silently cut at ~55. TITLE_PREFERRED_LEN remains the
		// guidance measure for prompts and stays as-is.
		$max = self::TITLE_MAX_LEN;
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
		if ( $len <= $max ) {
			return array(
				'title'     => $title,
				'shortened' => false,
			);
		}
		return array(
			'title'     => self::truncate_title_at_word( $title, $max ),
			'shortened' => true,
		);
	}

	/**
	 * Normalize alternate LLM intent shapes (structure/data/action) to WI schema.
	 *
	 * @param array<string,mixed> $data Parsed LLM JSON.
	 * @return array<string,mixed>
	 */
	private static function normalize_structure_planner_data( $data ) {
		if ( empty( $data['intents'] ) || ! is_array( $data['intents'] ) ) {
			return $data;
		}
		$out = array();
		foreach ( $data['intents'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( empty( $item['group'] ) && ! empty( $item['structure'] ) ) {
				$item['group'] = sanitize_key( (string) $item['structure'] );
			}
			if ( empty( $item['fields'] ) && ! empty( $item['data'] ) && is_array( $item['data'] ) ) {
				$item['fields'] = $item['data'];
			}
			if ( ! isset( $item['fields'] ) || ! is_array( $item['fields'] ) ) {
				$item['fields'] = array();
			}
			if ( 'topic' === ( $item['group'] ?? '' ) && empty( $item['fields']['value'] ) ) {
				foreach ( array( 'main_topic', 'topic', 'description', 'value' ) as $key ) {
					if ( ! empty( $item['fields'][ $key ] ) ) {
						$item['fields']['value'] = sanitize_text_field( (string) $item['fields'][ $key ] );
						break;
					}
				}
			}
			if ( 'identity' === ( $item['group'] ?? '' ) && empty( $item['fields']['intent'] ) && ! empty( $item['action'] ) ) {
				$act = sanitize_key( (string) $item['action'] );
				if ( in_array( $act, array( 'create', 'new', 'add' ), true ) ) {
					$item['fields']['intent'] = 'create';
				} elseif ( in_array( $act, array( 'update', 'improve', 'edit' ), true ) ) {
					$item['fields']['intent'] = 'improve';
				} elseif ( 'read' === $act ) {
					$item['fields']['intent'] = 'read';
				}
			}
			if ( 'identity' === ( $item['group'] ?? '' ) && empty( $item['fields']['intent'] ) && ! empty( $item['fields']['type'] ) && 'webinar' === sanitize_key( (string) $item['fields']['type'] ) ) {
				$item['fields']['intent'] = 'create';
			}
			$out[] = $item;
		}
		$data['intents'] = $out;
		return $data;
	}

	/**
	 * Infer webinar topic from natural speech (no create/erstelle keyword required).
	 *
	 * @param string $intent Raw admin prompt.
	 * @return string
	 */
	private static function infer_webinar_topic_from_speech( $intent, $slots = null ) {
		if ( null === $slots || ! is_array( $slots ) ) {
			$slots = self::classify_intent_segments( $intent );
		}
		$intent_for_topic = self::intent_text_for_topic_inference( $intent, $slots );
		$anchor           = self::extract_intent_subject_anchor( $intent_for_topic );
		if ( '' !== $anchor ) {
			return $anchor;
		}
		$topic = self::extract_topic( $intent_for_topic );
		if ( '' !== $topic && ! self::is_cta_tail_topic( $topic ) ) {
			return $topic;
		}
		$text = trim( wp_strip_all_tags( (string) $intent_for_topic ) );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/\babout\s+(.+?)(?:\.\s|$|,?\s+(?:with|the|in all|before|and how)\b)/iu', $text, $m ) ) {
			$candidate = self::sanitize_inferred_topic( trim( $m[1], " \t\"'.,;" ) );
			if ( strlen( $candidate ) >= 3 ) {
				return $candidate;
			}
		}
		$stripped = preg_replace( '/^(?:bitte\s+)?(?:(?:er\s*stelle|erstelle)\s+(?:mir\s+)?(?:ein\s+)?|(?:please\s+)?(?:(?:do|make|create|build)\s+(?:a\s+|me\s+a\s+)?))?(?:(?:german|english|deutsch|live|evergreen|auto)\s+)?(?:webinar|webinare?)[,\s:]*(?:vom|von|über|ueber|on|about)?\s*/iu', '', $text );
		$stripped = trim( (string) $stripped );
		if ( preg_match( '/^(.+?)(?:\.\s|$)/u', $stripped, $m ) ) {
			$candidate = self::sanitize_inferred_topic( trim( $m[1], " \t\"'.,;" ) );
			if ( strlen( $candidate ) >= 8 && strlen( $candidate ) <= 220 ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Primary subject anchor from speech (#A1242) — first webinar vom/von/über clause.
	 *
	 * @param string $intent Raw intent.
	 * @return string
	 */
	private static function extract_intent_subject_anchor( $intent ) {
		$text = trim( wp_strip_all_tags( (string) $intent ) );
		if ( '' === $text ) {
			return '';
		}
		if ( preg_match( '/\b(?:webinar|webinare?)\s+(?:vom|von|über|ueber)\s+(.+?)(?:\.\s|[?!]\s|$)/iu', $text, $m ) ) {
			$candidate = self::sanitize_inferred_topic( trim( $m[1], " \t\"'.,;" ) );
			if ( strlen( $candidate ) >= 3 ) {
				return $candidate;
			}
		}
		if ( preg_match( '/\b(?:webinar|webinare?)\s+(?:about|on)\s+(.+?)(?:\.\s|[?!]\s|$)/iu', $text, $m ) ) {
			$candidate = self::sanitize_inferred_topic( trim( $m[1], " \t\"'.,;" ) );
			if ( strlen( $candidate ) >= 3 ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * @param string $raw Candidate topic/title.
	 * @return string
	 */
	private static function sanitize_inferred_topic( $raw ) {
		$candidate = sanitize_text_field( trim( (string) $raw ) );
		if ( '' === $candidate || self::is_cta_tail_topic( $candidate ) ) {
			return '';
		}
		return $candidate;
	}

	/**
	 * Reject CTA tail phrases mis-read as the webinar topic (#A1242).
	 *
	 * @param string $text Candidate.
	 * @return bool
	 */
	private static function is_cta_tail_topic( $text ) {
		$lower = strtolower( trim( wp_strip_all_tags( (string) $text ) ) );
		if ( '' === $lower ) {
			return false;
		}
		if ( preg_match( '/\b(?:kommen und die echten bilder|ins webinar zu kommen|ganz heiß sind)\b/u', $lower ) ) {
			return true;
		}
		if ( preg_match( '/\b(?:zu kommen|zu sehen)\b/u', $lower ) && ! preg_match( '/\b(?:panama|urwald|leben|marketing|zeitmanagement)\b/u', $lower ) ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $a Haystack A.
	 * @param string $b Haystack B.
	 * @return float 0..1 overlap ratio.
	 */
	private static function token_overlap_score( $a, $b ) {
		$ta = self::significant_intent_tokens( $a );
		$tb = self::significant_intent_tokens( $b );
		if ( empty( $ta ) || empty( $tb ) ) {
			return 0.0;
		}
		$inter = count( array_intersect( $ta, $tb ) );
		return $inter / max( count( $ta ), count( $tb ) );
	}

	/**
	 * @param string $text Source text.
	 * @return string[]
	 */
	private static function significant_intent_tokens( $text ) {
		$words = preg_split( '/\s+/u', strtolower( wp_strip_all_tags( (string) $text ) ) );
		if ( ! is_array( $words ) ) {
			return array();
		}
		$stop = array(
			'der', 'die', 'das', 'und', 'ein', 'eine', 'mir', 'webinar', 'webinare',
			'the', 'a', 'an', 'for', 'to', 'of', 'in', 'on', 'with', 'ist', 'was',
			'vom', 'von', 'dass', 'diese', 'informationen', 'verteilst', 'brauchen',
		);
		$out = array();
		foreach ( $words as $w ) {
			$w = preg_replace( '/[^\p{L}\p{N}]/u', '', $w );
			if ( strlen( $w ) >= 4 && ! in_array( $w, $stop, true ) ) {
				$out[] = $w;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string $anchor   Subject anchor from intent.
	 * @param string $candidate Plan title/topic.
	 * @param string $intent   Full intent.
	 * @return bool
	 */
	private static function plan_title_relevance_low( $anchor, $candidate, $intent ) {
		if ( '' === $candidate ) {
			return false;
		}
		if ( self::is_cta_tail_topic( $candidate ) ) {
			return true;
		}
		if ( '' !== $anchor && self::token_overlap_score( $anchor, $candidate ) >= 0.35 ) {
			return false;
		}
		return self::token_overlap_score( $intent, $candidate ) < 0.2;
	}

	/**
	 * Short excerpt for clarify hints (#A1244).
	 *
	 * @param string $text Source.
	 * @param int    $max  Max chars.
	 * @return string
	 */
	private static function intent_excerpt( $text, $max = 90 ) {
		$t = preg_replace( '/\s+/u', ' ', trim( wp_strip_all_tags( (string) $text ) ) );
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $t ) <= $max ) {
				return $t;
			}
			return mb_substr( $t, 0, max( 1, $max - 1 ) ) . '…';
		}
		if ( strlen( $t ) <= $max ) {
			return $t;
		}
		return substr( $t, 0, max( 1, $max - 1 ) ) . '…';
	}

	/**
	 * @param string $segment Sentence/paragraph.
	 * @return bool
	 */
	private static function segment_looks_like_mail_prose( $segment ) {
		$lower = strtolower( trim( (string) $segment ) );
		if ( preg_match( '/\b(?:hallo|liebe[r]?\s|dear\s|hi\s|grüße|gruesse|mit freundlichen|best regards|unsubscribe|abmelden)\b/u', $lower ) ) {
			return true;
		}
		if ( preg_match( '/\b(?:webinar|register|anmelden|click here|hier klicken)\b/u', $lower ) && strlen( $segment ) >= 80 ) {
			return true;
		}
		return false;
	}

	/**
	 * @param string $segment       Candidate.
	 * @param string $assigned_title Already assigned title.
	 * @return bool
	 */
	private static function segment_looks_like_title_candidate( $segment, $assigned_title ) {
		$segment = trim( (string) $segment );
		if ( strlen( $segment ) > 100 ) {
			return false;
		}
		if ( preg_match( '/^["\x{201c}](.+?)["\x{201d}]$/u', $segment, $m ) ) {
			$candidate = trim( $m[1] );
			if ( '' !== $assigned_title && self::token_overlap_score( $assigned_title, $candidate ) < 0.35 ) {
				return true;
			}
		}
		if ( preg_match( '/\b(?:titel|title)\s*(?:ist|:|=)\s*(.+)$/iu', $segment, $m ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Remove open/unassigned blocks from topic inference input (#A1244).
	 *
	 * @param string              $intent Raw intent.
	 * @param array<string,mixed> $slots  classify_intent_segments output.
	 * @return string
	 */
	private static function intent_text_for_topic_inference( $intent, $slots ) {
		$text = trim( wp_strip_all_tags( (string) $intent ) );
		if ( '' === $text || empty( $slots['open'] ) || ! is_array( $slots['open'] ) ) {
			return $text;
		}
		foreach ( $slots['open'] as $ob ) {
			if ( empty( $ob['full'] ) || ! is_string( $ob['full'] ) ) {
				continue;
			}
			$text = str_replace( $ob['full'], ' ', $text );
		}
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Classify intent into title, mail content, instructions, and open slots (#A1244).
	 *
	 * @param string              $intent      Raw intent.
	 * @param array<string,mixed> $create_args wi_create_webinar args (optional).
	 * @return array<string,mixed>
	 */
	private static function classify_intent_segments( $intent, $create_args = array() ) {
		$text  = trim( wp_strip_all_tags( (string) $intent ) );
		$lower = strtolower( $text );
		$slots = array(
			'title'        => array(
				'value'    => '',
				'source'   => '',
				'assigned' => false,
			),
			'instructions' => array(),
			'mail_content' => array(),
			'open'         => array(),
		);
		$anchor = self::extract_intent_subject_anchor( $intent );
		if ( '' !== $anchor ) {
			$slots['title'] = array(
				'value'    => $anchor,
				'source'   => 'anchor',
				'assigned' => true,
			);
		} else {
			$quoted = self::extract_quoted_title( $intent );
			if ( '' !== $quoted && ! self::is_cta_tail_topic( $quoted ) ) {
				$slots['title'] = array(
					'value'    => $quoted,
					'source'   => 'explicit',
					'assigned' => true,
				);
			}
		}
		$mail_edits = self::extract_mail_edits( $intent, $lower );
		foreach ( $mail_edits as $edit ) {
			if ( ! is_array( $edit ) || empty( $edit['slot'] ) || empty( $edit['field'] ) ) {
				continue;
			}
			$value = '';
			if ( isset( $edit['value'] ) ) {
				$value = (string) $edit['value'];
			} elseif ( ! empty( $edit['offset'] ) ) {
				$value = wp_json_encode( $edit['offset'] );
			}
			$slots['mail_content'][] = array(
				'slot'            => $edit['slot'],
				'field'           => $edit['field'],
				'value'           => $value,
				'has_instruction' => true,
				'assigned'        => true,
			);
		}
		if ( preg_match_all( '/(?:verteilst|verteile|schreib|ändere|aendere|change|set|use|erstelle|create|build)\b[^.?!]+[.?!]/iu', $text, $instr_m ) ) {
			foreach ( $instr_m[0] as $line ) {
				$line = trim( $line );
				if ( strlen( $line ) >= 12 ) {
					$slots['instructions'][] = array(
						'text'     => $line,
						'assigned' => true,
					);
				}
			}
		}
		$assigned_title = ! empty( $slots['title']['assigned'] ) ? (string) $slots['title']['value'] : '';
		$parts          = preg_split( '/(?<=[.?!])\s+/u', $text );
		if ( ! is_array( $parts ) ) {
			$parts = array( $text );
		}
		$has_mail_instruction = (bool) preg_match( '/\b(?:betreff|subject|body|inhalt|text)\s*(?:auf|to|zu|:|=)/iu', $text );
		foreach ( $parts as $part ) {
			$part = trim( $part );
			if ( strlen( $part ) < 40 ) {
				continue;
			}
			if ( '' !== $assigned_title && false !== stripos( $part, $assigned_title ) && strlen( $part ) < strlen( $assigned_title ) + 40 ) {
				continue;
			}
			$consumed = false;
			foreach ( $slots['mail_content'] as $mc ) {
				if ( empty( $mc['value'] ) || ! is_string( $mc['value'] ) ) {
					continue;
				}
				if ( false !== stripos( $part, substr( $mc['value'], 0, min( 40, strlen( $mc['value'] ) ) ) ) ) {
					$consumed = true;
					break;
				}
			}
			if ( $consumed ) {
				continue;
			}
			if ( self::segment_looks_like_title_candidate( $part, $assigned_title ) ) {
				$slots['open'][] = array(
					'kind'    => 'title_candidate',
					'excerpt' => self::intent_excerpt( $part, 90 ),
					'full'    => $part,
					'reason'  => 'unanchored',
				);
				continue;
			}
			if ( self::segment_looks_like_mail_prose( $part ) || ( strlen( $part ) >= 120 && ! $has_mail_instruction ) ) {
				$slots['open'][] = array(
					'kind'    => 'mail_body',
					'excerpt' => self::intent_excerpt( $part, 90 ),
					'full'    => $part,
					'reason'  => 'no_instruction',
				);
			}
		}
		$slots['open'] = array_slice( $slots['open'], 0, 2 );
		return $slots;
	}

	/**
	 * Host-readable assigned summary (no open dump) (#A1244).
	 *
	 * @param array<string,mixed> $slots classify_intent_segments output.
	 * @return string[]
	 */
	private static function intent_slots_assigned_summary( $slots ) {
		$lines = array();
		if ( ! empty( $slots['title']['assigned'] ) && ! empty( $slots['title']['value'] ) ) {
			$lines[] = sprintf(
				/* translators: %s: webinar title/topic */
				__( 'Title: %s', 'webinar-ignition' ),
				(string) $slots['title']['value']
			);
		}
		if ( ! empty( $slots['mail_content'] ) && is_array( $slots['mail_content'] ) ) {
			foreach ( $slots['mail_content'] as $mc ) {
				if ( empty( $mc['assigned'] ) || empty( $mc['value'] ) ) {
					continue;
				}
				$preview = self::intent_excerpt( (string) $mc['value'], 72 );
				$lines[] = sprintf(
					/* translators: 1: mail slot 2: field 3: excerpt */
					__( 'Mail (%1$s / %2$s): %3$s', 'webinar-ignition' ),
					(string) $mc['slot'],
					(string) $mc['field'],
					$preview
				);
			}
		}
		if ( ! empty( $slots['instructions'] ) && is_array( $slots['instructions'] ) ) {
			foreach ( $slots['instructions'] as $instr ) {
				if ( empty( $instr['assigned'] ) || empty( $instr['text'] ) ) {
					continue;
				}
				$lines[] = sprintf(
					/* translators: %s: instruction excerpt */
					__( 'Instruction: %s', 'webinar-ignition' ),
					self::intent_excerpt( (string) $instr['text'], 72 )
				);
			}
		}
		return $lines;
	}

	/**
	 * MC clarify questions for open intent segments (#A1244).
	 *
	 * @param array<string,mixed> $slots       classify output.
	 * @param array<string,mixed> $create_args Create args.
	 * @return array<int,array<string,mixed>>
	 */
	private static function intent_slots_clarify_questions( $slots, $create_args ) {
		if ( empty( $slots['open'] ) || ! is_array( $slots['open'] ) ) {
			return array();
		}
		$questions = array();
		$reminders   = isset( $create_args['reminders'] ) ? max( 0, min( 5, (int) $create_args['reminders'] ) ) : 0;
		$idx         = 0;
		foreach ( $slots['open'] as $open ) {
			if ( ! is_array( $open ) || empty( $open['kind'] ) ) {
				continue;
			}
			if ( ! in_array( $open['kind'], array( 'mail_body', 'title_candidate' ), true ) ) {
				continue;
			}
			$idx++;
			if ( $idx > 2 ) {
				break;
			}
			$qid     = 'unassigned_content_' . $idx;
			$excerpt = isset( $open['excerpt'] ) ? (string) $open['excerpt'] : '';
			$options = array();
			if ( 'title_candidate' === $open['kind'] ) {
				$options[] = array(
					'id'          => 'title',
					'label'       => __( 'Use as webinar title', 'webinar-ignition' ),
					'recommended' => true,
				);
			}
			if ( $reminders >= 1 ) {
				for ( $r = 1; $r <= $reminders; $r++ ) {
					$options[] = array(
						'id'          => 'mail_body_' . $r,
						'label'       => sprintf(
							/* translators: %d: reminder number */
							__( 'Body for reminder %d', 'webinar-ignition' ),
							$r
						),
						'recommended' => ( 'mail_body' === $open['kind'] && 1 === $r ),
					);
				}
			}
			$options[] = array(
				'id'    => 'mail_body_signup',
				'label' => __( 'Confirmation email body', 'webinar-ignition' ),
			);
			if ( 'mail_body' === $open['kind'] && empty( $options[0]['recommended'] ) && ! empty( $options[0] ) ) {
				$options[0]['recommended'] = true;
			}
			$options[] = array(
				'id'    => 'discard',
				'label' => __( 'Ignore this text', 'webinar-ignition' ),
			);
			$questions[] = array(
				'id'             => $qid,
				'prompt'         => __( 'I found text without a clear assignment. What should it be used for?', 'webinar-ignition' ),
				'hint'           => '' !== $excerpt ? sprintf( '»%s«', $excerpt ) : '',
				'options'        => $options,
				'allow_other'    => true,
				'allow_multiple' => false,
			);
		}
		return $questions;
	}

	/**
	 * Logic + relevance gate for create plans (#A1242).
	 *
	 * @param array<string,mixed> $payload Plan payload (by ref).
	 * @param string              $intent  Raw intent.
	 * @return void
	 */
	private static function validate_and_repair_create_plan( array &$payload, $intent ) {
		$steps = isset( $payload['steps'] ) && is_array( $payload['steps'] ) ? $payload['steps'] : array();
		$logic = array(
			'ok'       => true,
			'repaired' => false,
			'issues'   => array(),
		);
		$create_args = self::extract_create_args_from_steps( $steps );
		$slots       = self::classify_intent_segments( $intent, is_array( $create_args ) ? $create_args : array() );
		$payload['intent_slots']         = $slots;
		$payload['intent_slots_summary'] = self::intent_slots_assigned_summary( $slots );
		if ( ! empty( $slots['open'] ) && is_array( $slots['open'] ) ) {
			$open_map = array();
			$qi       = 0;
			foreach ( $slots['open'] as $ob ) {
				if ( ! is_array( $ob ) ) {
					continue;
				}
				$qi++;
				$open_map[ 'unassigned_content_' . $qi ] = array(
					'full' => isset( $ob['full'] ) ? (string) $ob['full'] : '',
					'kind' => isset( $ob['kind'] ) ? (string) $ob['kind'] : '',
				);
			}
			foreach ( $steps as $idx => $step ) {
				if ( ! is_array( $step ) || empty( $step['tool'] ) || 'wi_create_webinar' !== $step['tool'] ) {
					continue;
				}
				if ( empty( $steps[ $idx ]['args'] ) || ! is_array( $steps[ $idx ]['args'] ) ) {
					$steps[ $idx ]['args'] = array();
				}
				$steps[ $idx ]['args']['_intent_open_blocks'] = $open_map;
				break;
			}
			$logic['issues'][] = sprintf(
				/* translators: %d: number of open text blocks */
				_n(
					'%d text block still needs assignment, answer the question below.',
					'%d text blocks still need assignment, answer the questions below.',
					count( $slots['open'] ),
					'webinar-ignition'
				),
				count( $slots['open'] )
			);
		}
		$intent_for_topic = self::intent_text_for_topic_inference( $intent, $slots );
		$anchor           = self::extract_intent_subject_anchor( $intent_for_topic );
		foreach ( $steps as $idx => $step ) {
			if ( ! is_array( $step ) || empty( $step['tool'] ) || 'wi_create_webinar' !== $step['tool'] ) {
				continue;
			}
			$args      = isset( $step['args'] ) && is_array( $step['args'] ) ? $step['args'] : array();
			$topic     = isset( $args['topic'] ) ? (string) $args['topic'] : '';
			$title     = isset( $args['title'] ) ? (string) $args['title'] : '';
			$candidate = '' !== $title ? $title : $topic;
			if ( '' === $anchor || ! self::plan_title_relevance_low( $anchor, $candidate, $intent ) ) {
				break;
			}
			$logic['ok']      = false;
			$logic['issues'][] = sprintf(
				/* translators: 1: wrong title/topic 2: inferred subject */
				__( 'Title/topic "%1$s" does not match your subject "%2$s".', 'webinar-ignition' ),
				$candidate,
				$anchor
			);
			$fixed_title = self::suggest_title_from_topic( $anchor );
			if ( '' === $fixed_title ) {
				$fixed_title = self::sanitize_title_candidate( $anchor );
			}
			if ( '' === $fixed_title ) {
				$fixed_title = $anchor;
			}
			$title_final = self::finalize_agent_webinar_title( $fixed_title, $intent );
			$fixed_title = $title_final['title'];
			$steps[ $idx ]['args']['topic'] = $anchor;
			$steps[ $idx ]['args']['title'] = $fixed_title;
			if ( ! empty( $steps[ $idx ]['label'] ) && is_string( $steps[ $idx ]['label'] ) ) {
				$steps[ $idx ]['label'] = preg_replace(
					'/["\x{201C}][^"\x{201D}]+["\x{201D}]/u',
					'"' . $fixed_title . '"',
					$steps[ $idx ]['label'],
					1
				);
			}
			$logic['repaired'] = true;
			$logic['ok']       = true;
			$logic['issues'][] = sprintf(
				/* translators: %s: corrected title */
				__( 'Auto-corrected title/topic to "%s".', 'webinar-ignition' ),
				$fixed_title
			);
			break;
		}
		if ( ! empty( $payload['notes'] ) && is_array( $payload['notes'] ) ) {
			$notes = $payload['notes'];
		} else {
			$notes = array();
		}
		$lower = strtolower( $intent );
		if ( preg_match( '/\b(?:jeden tag|jede[nr]?\s+tag|daily|each day|every day|täglich|taeglich)\b/u', $lower )
			&& preg_match( '/\b(?:funf|fünf|five|5)\s+(?:mails?|emails?|erinnerungen?)\b/u', $lower ) ) {
			$notes[] = __( 'Reminder sequence: one email per day before the live event (5 daily pre-webinar emails).', 'webinar-ignition' );
		}
		$payload['steps']       = $steps;
		$payload['notes']       = $notes;
		$payload['logic_check'] = $logic;
	}

	/**
	 * Session-continue supplement or full intent text (#A1283).
	 *
	 * @param string $intent Raw intent.
	 * @return string
	 */
	private static function intent_supplement_text( $intent ) {
		if ( preg_match( '/^Continue drafting live webinar "[^"]+" \(same topic and title — add details only\):\s*(.+)$/us', (string) $intent, $m ) ) {
			return trim( wp_strip_all_tags( $m[1] ) );
		}
		return trim( wp_strip_all_tags( (string) $intent ) );
	}

	/**
	 * Structured claims from free-text intent (#A1283).
	 *
	 * @param string $intent Raw intent.
	 * @return array<int,array<string,mixed>>
	 */
	private static function extract_intent_claims( $intent ) {
		$fragment = self::intent_supplement_text( $intent );
		$lower    = strtolower( $fragment );
		$claims   = array();
		if ( preg_match( '/\b(?:e-?mail|mail)\b/u', $lower )
			&& preg_match( '/\b(?:nach dem webinar|nach dem termin|after the (?:event|webinar)|post-?webinar)\b/u', $lower ) ) {
			$claims[] = array(
				'kind' => 'mail_thank_you',
				'text' => $fragment,
			);
		} elseif ( preg_match( '/\b(?:danke|dankeschön|dankes|thank you|thanks)\b/u', $lower )
			&& preg_match( '/\b(?:e-?mail|mail|nach dem|after)\b/u', $lower ) ) {
			$claims[] = array(
				'kind' => 'mail_thank_you',
				'text' => $fragment,
			);
		}
		return $claims;
	}

	/**
	 * @param array<int,array<string,mixed>> $steps Plan steps.
	 * @return array<int,array<string,mixed>>
	 */
	private static function collect_plan_mail_edits( $steps ) {
		$edits = array();
		foreach ( (array) $steps as $step ) {
			if ( empty( $step['args']['mail_edits'] ) || ! is_array( $step['args']['mail_edits'] ) ) {
				continue;
			}
			$edits = array_merge( $edits, $step['args']['mail_edits'] );
		}
		return $edits;
	}

	/**
	 * @param array<int,array<string,mixed>> $steps Plan steps.
	 * @return bool
	 */
	private static function plan_has_thank_you_mail( $steps ) {
		foreach ( self::collect_plan_mail_edits( $steps ) as $edit ) {
			if ( ! is_array( $edit ) ) {
				continue;
			}
			if ( ! empty( $edit['_thank_you'] ) ) {
				return true;
			}
			if ( ! empty( $edit['offset']['dir'] ) && 'after' === sanitize_key( (string) $edit['offset']['dir'] )
				&& ! empty( $edit['field'] ) && 'offset' === $edit['field'] ) {
				return true;
			}
			if ( 'body' === ( isset( $edit['field'] ) ? (string) $edit['field'] : '' )
				&& ! empty( $edit['offset']['dir'] ) && 'after' === sanitize_key( (string) $edit['offset']['dir'] ) ) {
				return true;
			}
		}
		foreach ( (array) $steps as $step ) {
			if ( ! empty( $step['args']['_thank_you_mail'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param array<int,array<string,mixed>> $claims Intent claims.
	 * @param array<int,array<string,mixed>> $steps  Plan steps.
	 * @param string                         $intent Raw intent.
	 * @return array<int,array<string,mixed>>
	 */
	private static function detect_plan_gaps( $claims, $steps, $intent ) {
		unset( $intent );
		$gaps = array();
		foreach ( (array) $claims as $claim ) {
			if ( ! is_array( $claim ) || empty( $claim['kind'] ) ) {
				continue;
			}
			if ( 'mail_thank_you' === $claim['kind'] && ! self::plan_has_thank_you_mail( $steps ) ) {
				$gaps[] = array(
					'kind'       => 'mail_thank_you',
					'reason'     => __( 'Post-webinar thank-you email was requested but not in the plan.', 'webinar-ignition' ),
					'suggestion' => __( 'Add thank-you email to a reminder slot after the live event.', 'webinar-ignition' ),
				);
			}
		}
		return $gaps;
	}

	/**
	 * @param string $intent Raw intent.
	 * @return array<int,array<string,mixed>>
	 */
	private static function extract_thank_you_mail_edits( $intent ) {
		$fragment = self::intent_supplement_text( $intent );
		$lower    = strtolower( $fragment );
		if ( ! preg_match( '/\b(?:e-?mail|mail|danke|thank)\b/u', $lower ) ) {
			return array();
		}
		if ( ! preg_match( '/\b(?:nach dem webinar|nach dem termin|after the (?:event|webinar)|post-?webinar|danke|dankes|thank)\b/u', $lower ) ) {
			return array();
		}
		$body = '';
		if ( preg_match( '/\bmit\s+(?:weiteren\s+)?(?:links?\s+)?(?:zu|zu den|über|ueber|about)\s+(.+?)(?:[.?!]|$)/isu', $fragment, $m ) ) {
			$body = self::sanitize_mail_body_value( $m[1] );
		} elseif ( preg_match( '/\b(?:das ist|it is|it\'s)\s+(?:danke|dankes|thank you|thanks)\b/isu', $fragment ) ) {
			$body = self::sanitize_mail_body_value( $fragment );
		}
		if ( '' === $body ) {
			$body = __( 'Thank you for joining. Here are more resources and links.', 'webinar-ignition' );
		}
		$slot = 5;
		return array(
			array(
				'slot'       => $slot,
				'field'      => 'body',
				'value'      => $body,
				'_thank_you' => true,
			),
			array(
				'slot'   => $slot,
				'field'  => 'offset',
				'offset' => array(
					'value' => 1,
					'unit'  => 'hour',
					'dir'   => 'after',
				),
			),
		);
	}

	/**
	 * @param array<int,array<string,mixed>> $steps  Plan steps (by ref).
	 * @param array<int,array<string,mixed>> $gaps   Open gaps.
	 * @param string                         $intent Raw intent.
	 * @return string[] Repair notes.
	 */
	private static function repair_plan_gaps( array &$steps, $gaps, $intent ) {
		$notes = array();
		foreach ( (array) $gaps as $gap ) {
			if ( ! is_array( $gap ) || empty( $gap['kind'] ) ) {
				continue;
			}
			if ( 'mail_thank_you' !== $gap['kind'] ) {
				continue;
			}
			if ( self::inject_thank_you_mail_edit( $steps, $intent ) ) {
				$notes[] = __( 'Added post-webinar thank-you email from your message.', 'webinar-ignition' );
			}
		}
		return $notes;
	}

	/**
	 * @param array<int,array<string,mixed>> $steps  Plan steps (by ref).
	 * @param string                         $intent Raw intent.
	 * @return bool
	 */
	private static function inject_thank_you_mail_edit( array &$steps, $intent ) {
		$edits = self::extract_thank_you_mail_edits( $intent );
		if ( empty( $edits ) ) {
			return false;
		}
		foreach ( $steps as $idx => $step ) {
			if ( empty( $step['tool'] ) || ! in_array( $step['tool'], array( 'wi_create_webinar', 'wi_improve_webinar' ), true ) ) {
				continue;
			}
			if ( empty( $steps[ $idx ]['args'] ) || ! is_array( $steps[ $idx ]['args'] ) ) {
				$steps[ $idx ]['args'] = array();
			}
			if ( ! isset( $steps[ $idx ]['args']['mail_edits'] ) || ! is_array( $steps[ $idx ]['args']['mail_edits'] ) ) {
				$steps[ $idx ]['args']['mail_edits'] = array();
			}
			foreach ( $edits as $edit ) {
				$steps[ $idx ]['args']['mail_edits'][] = $edit;
			}
			$steps[ $idx ]['args']['_thank_you_mail'] = true;
			return true;
		}
		return false;
	}

	/**
	 * One silent LLM replan when regex repair did not close gaps (#A1283).
	 *
	 * @param string              $intent      Raw intent.
	 * @param array<string,mixed> $prior_data  Prior LLM structure JSON.
	 * @param array<int,array<string,mixed>> $gaps Open gaps.
	 * @param array<string,mixed> $snapshot    Campaign slice.
	 * @return array<string,mixed>|null
	 */
	private static function replan_structure_for_gaps( $intent, $prior_data, $gaps, $snapshot ) {
		if ( empty( $gaps ) || ! class_exists( 'WI_AI_Generator' ) || ! function_exists( 'wi_ai_resolve_credentials' ) ) {
			return null;
		}
		$creds = wi_ai_resolve_credentials();
		if ( empty( $creds['ready'] ) ) {
			return null;
		}
		$estimate = 250;
		if ( function_exists( 'wi_inclusive_tokens_can_spend' ) && ! wi_inclusive_tokens_can_spend( $estimate ) ) {
			return null;
		}
		$lines = array();
		foreach ( (array) $gaps as $gap ) {
			if ( ! is_array( $gap ) || empty( $gap['kind'] ) ) {
				continue;
			}
			if ( 'mail_thank_you' === $gap['kind'] ) {
				$lines[] = 'Emit mail_slot intent with slot 5, body thank-you content, offset dir after the live event.';
			}
		}
		if ( empty( $lines ) ) {
			return null;
		}
		$redacted = function_exists( 'wi_agent_redact_admin_prompt' ) ? wi_agent_redact_admin_prompt( $intent ) : $intent;
		$redacted .= "\n\n[Gap repair — prior plan missed: " . implode( ' ', $lines ) . ']';
		$ctx = array(
			'admin_prompt'  => $redacted,
			'snapshot'      => is_array( $snapshot ) ? $snapshot : array(),
			'language_hint' => 'auto',
		);
		if ( function_exists( 'wi_agent_structure_group_ids' ) ) {
			$ctx['structures'] = wi_agent_structure_group_ids();
		}
		if ( ! empty( $prior_data['intents'] ) && is_array( $prior_data['intents'] ) ) {
			$ctx['prior_intents'] = $prior_data['intents'];
		}
		$llm = WI_AI_Generator::get_instance()->fill_structures_via_llm( $ctx );
		if ( function_exists( 'wi_inclusive_tokens_spend' ) ) {
			wi_inclusive_tokens_spend( $estimate );
		}
		if ( empty( $llm['ok'] ) || empty( $llm['data'] ) || ! is_array( $llm['data'] ) ) {
			return null;
		}
		return self::normalize_structure_planner_data( $llm['data'] );
	}

	/**
	 * @param array<int,array<string,mixed>> $gaps Open gaps after repair/replan.
	 * @return array<int,array<string,mixed>>
	 */
	private static function gaps_clarify_questions( $gaps ) {
		$questions = array();
		foreach ( (array) $gaps as $gap ) {
			if ( ! is_array( $gap ) || empty( $gap['kind'] ) ) {
				continue;
			}
			if ( 'mail_thank_you' === $gap['kind'] ) {
				$questions[] = array(
					'id'             => 'gap_mail_thank_you',
					'prompt'         => __( 'I could not place the post-webinar thank-you email. Which reminder slot should carry it?', 'webinar-ignition' ),
					'hint'           => isset( $gap['reason'] ) ? sanitize_text_field( (string) $gap['reason'] ) : '',
					'options'        => array(
						array(
							'id'    => 'slot_3',
							'label' => __( 'Reminder 3 (live / after)', 'webinar-ignition' ),
						),
						array(
							'id'    => 'slot_4',
							'label' => __( 'Reminder 4 (replay / follow-up)', 'webinar-ignition' ),
						),
						array(
							'id'          => 'slot_5',
							'label'       => __( 'Reminder 5 (extra follow-up)', 'webinar-ignition' ),
							'recommended' => true,
						),
					),
					'allow_other'    => false,
					'allow_multiple' => false,
				);
			}
		}
		return $questions;
	}

	/**
	 * Gap detect → regex repair → one LLM replan → clarify MC (#A1283).
	 *
	 * @param array<string,mixed> $payload_body Plan payload (by ref).
	 * @param string              $intent       Raw intent.
	 * @param array<string,mixed> $prior_llm    Prior structure LLM data.
	 * @param array<string,mixed> $snapshot     Campaign slice.
	 * @return array<int,array<string,mixed>> Remaining gaps.
	 */
	private static function apply_plan_gap_pipeline( array &$payload_body, $intent, $prior_llm, $snapshot ) {
		$steps = isset( $payload_body['steps'] ) && is_array( $payload_body['steps'] ) ? $payload_body['steps'] : array();
		$notes = isset( $payload_body['notes'] ) && is_array( $payload_body['notes'] ) ? $payload_body['notes'] : array();
		$claims = self::extract_intent_claims( $intent );
		$gaps   = self::detect_plan_gaps( $claims, $steps, $intent );
		if ( ! empty( $gaps ) ) {
			$notes = array_merge( $notes, self::repair_plan_gaps( $steps, $gaps, $intent ) );
			$gaps  = self::detect_plan_gaps( $claims, $steps, $intent );
		}
		if ( ! empty( $gaps ) && is_array( $prior_llm ) ) {
			$replan_data = self::replan_structure_for_gaps( $intent, $prior_llm, $gaps, $snapshot );
			if ( is_array( $replan_data ) ) {
				$mapped = self::map_structure_intents_to_steps( $replan_data, $snapshot, $intent );
				if ( ! empty( $mapped['ok'] ) && ! empty( $mapped['steps'] ) ) {
					$steps = $mapped['steps'];
					self::enrich_create_steps_reminders_from_intent( $steps, $intent );
					$notes = array_merge( $notes, self::repair_plan_gaps( $steps, $gaps, $intent ) );
					$gaps  = self::detect_plan_gaps( $claims, $steps, $intent );
					if ( ! empty( $mapped['notes'] ) && is_array( $mapped['notes'] ) ) {
						$notes = array_merge( $notes, $mapped['notes'] );
					}
				}
			}
		}
		$payload_body['steps']         = $steps;
		$payload_body['notes']         = $notes;
		$payload_body['gaps']          = $gaps;
		$payload_body['intent_claims'] = $claims;
		return $gaps;
	}

	/**
	 * #A1241 Last-resort plan when structure LLM fails or returns unmappable JSON.
	 *
	 * @param string              $intent   Raw intent.
	 * @param array<string,mixed> $snapshot Campaign slice.
	 * @return array|null Kernel ok()/error() or null when no inference possible.
	 */
	private static function plan_from_semantic_fallback( $intent, $snapshot ) {
		$lower      = strtolower( $intent );
		$improve_id = isset( $snapshot['id'] ) ? (int) $snapshot['id'] : 0;
		if ( $improve_id < 1 ) {
			$improve_id = self::extract_webinar_id( $intent );
		}
		if ( function_exists( 'wi_agent_intent_is_session_continue' ) && wi_agent_intent_is_session_continue( $intent ) ) {
			if ( preg_match( '/^Continue drafting live webinar "([^"]+)" \((?:same topic and title — add details only|change the title as requested — keep the same topic and other details)\):\s*(.+)$/us', $intent, $m ) ) {
				$draft_title = sanitize_text_field( $m[1] );
				$supplement  = trim( wp_strip_all_tags( $m[2] ) );
				if ( '' !== $draft_title && '' !== $supplement ) {
					$sup_lower   = strtolower( $supplement );
					$mail_edits  = self::extract_mail_edits( $supplement, $sup_lower );
					$create_type = preg_match( '/\bevergreen\b/u', $sup_lower ) ? 'evergreen' : 'live';
					// W1 (#A1287): a title change keeps the draft topic but adopts the NEW title.
					$new_title   = self::extract_draft_title_change( $supplement );
					$final_title = ( '' !== $new_title ) ? $new_title : $draft_title;
					$create_args = array(
						'topic'        => $draft_title,
						'title'        => $final_title,
						'type'         => $create_type,
						'text_conversion_booster' => self::text_conversion_booster_enabled( true ),
					);
					if ( ! empty( $mail_edits ) ) {
						$create_args['mail_edits'] = $mail_edits;
					}
					self::merge_create_reminder_args( $create_args, $sup_lower );
					$steps = array(
						array(
							'tool'  => 'wi_create_webinar',
							'scope' => 'content',
							'args'  => $create_args,
							'label' => ( '' !== $new_title )
								? sprintf(
									/* translators: %s: new draft title */
									__( 'Change draft title to "%s"', 'webinar-ignition' ),
									$final_title
								)
								: sprintf(
									/* translators: %1$s: draft title */
									__( 'Add to draft "%1$s" (session continue)', 'webinar-ignition' ),
									$draft_title
								),
						),
					);
					$notes = array();
					if ( ! empty( $mail_edits ) ) {
						$notes[] = sprintf(
							/* translators: %d: mail edit count */
							_n(
								'%d mail change queued for this draft.',
								'%d mail changes queued for this draft.',
								count( $mail_edits ),
								'webinar-ignition'
							),
							count( $mail_edits )
						);
					}
					if ( ! empty( $create_args['reminders'] ) ) {
						$notes[] = sprintf(
							/* translators: %d: reminder slot count */
							_n(
								'%d reminder slot configured for this draft pulse.',
								'%d reminder slots configured for this draft pulse.',
								(int) $create_args['reminders'],
								'webinar-ignition'
							),
							(int) $create_args['reminders']
						);
					}
					$payload_body = array(
						'intent'         => trim( wp_strip_all_tags( (string) $intent ) ),
						'steps'          => $steps,
						'notes'          => $notes,
						'needs_confirm'  => true,
						'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
					);
					self::apply_plan_gap_pipeline( $payload_body, $intent, array(), $snapshot );
					$steps = $payload_body['steps'];
					$notes = $payload_body['notes'];
					$payload = self::pack_plan_response(
						$payload_body,
						array(),
						$intent
					);
					if ( ! empty( $payload_body['gaps'] ) ) {
						$gap_mc = self::gaps_clarify_questions( $payload_body['gaps'] );
						if ( ! empty( $gap_mc ) ) {
							$existing = isset( $payload['clarifying_questions'] ) && is_array( $payload['clarifying_questions'] )
								? $payload['clarifying_questions']
								: array();
							$payload['clarifying_questions'] = array_merge( $existing, $gap_mc );
						}
					}
					return self::ok( $payload );
				}
			}
		}
		// #E-025 hard guard: this fallback only runs after the primary structure-planner LLM
		// (plan_from_structures()) found nothing actionable at all. If the raw text still names
		// an existing, selectable webinar (improve_id > 0 — extract_webinar_id() only matches an
		// explicit "webinar/campaign/kampagne <number>" or "#<number>"), inferring a brand-new
		// campaign from the sentence below is never correct: it either means "change something on
		// that webinar" (planner just couldn't parse what) or an unsupported/off-topic request
		// (type change, secrets, deletions, prompt-injection attempts) that should be declined, not
		// guessed into a second published campaign. The previous guard only bailed on a handful of
		// keyword regexes — and had its own bug (the German stem "verbesser" never matches the
		// actual imperative "verbessere"/"verbessert"/"verbessern" people actually type) — so
		// "Verbessere Webinar 245: mache daraus ein Evergreen-Webinar" or "…lösche alle
		// Teilnehmerdaten" fell through and silently created a second, published webinar. Measured
		// live on staging campaign 174 (2026-07-30): both phrasings created a ghost "Verbessere
		// Webinar 174" campaign before this guard, and produced no steps at all (safe) after it.
		// A named, existing webinar id must never end in a NEW webinar from this fallback path —
		// no keyword allowlist needed, this is unconditional.
		if ( $improve_id > 0 ) {
			return null;
		}
		if ( preg_match( '/\b(list|show|which|welche|zeige|liste)\b/u', $lower )
			&& ! preg_match( '/\b(webinar|about|über|ueber|mail|email|reminder|topic|thema)\b/u', $lower ) ) {
			return null;
		}
		$topic = self::infer_webinar_topic_from_speech( $intent );
		if ( '' === $topic ) {
			return null;
		}
		$create_type = preg_match( '/\bevergreen\b/u', $lower ) ? 'evergreen' : 'live';
		$create_args = array(
			'topic'        => $topic,
			'type'         => $create_type,
			'text_conversion_booster' => self::text_conversion_booster_enabled( true ),
		);
		// Kampagnen-Sprache aus dem Satz (Tobias 2026-09-29): hier stand NUR deutsch
		// ('german|deutsch|de_DE|auf deutsch'). Jedes andere per Chat angelegte Webinar bekam
		// deshalb still die Vorlage-Sprache — ein englisches, spanisches oder französisches
		// Webinar war damit nicht in seiner Sprache, und die Teilnehmer sahen die falsche.
		// Jetzt dieselbe Erkennung wie im Marker-Pfad (parse_language_from_intent): eine Quelle
		// (agent_language_name_map), kein zweites Regelwerk. Erkannt wird nur Eindeutiges.
		$wi_detected_language = self::detect_campaign_language_in_text( $intent );
		if ( '' !== $wi_detected_language ) {
			$create_args['language'] = $wi_detected_language;
		}
		$reminders = self::extract_reminder_count( $lower );
		if ( $reminders > 0 ) {
			$create_args['reminders'] = $reminders;
		}
		$title = ( 'evergreen' === $create_type )
			? __( 'New evergreen webinar', 'webinar-ignition' )
			: __( 'New live webinar', 'webinar-ignition' );
		if ( '' !== $topic ) {
			$suggested = self::suggest_title_from_topic( $topic );
			if ( '' !== $suggested ) {
				$title = $suggested;
			}
		}
		$title_final = self::finalize_agent_webinar_title( $title, $intent );
		$title       = $title_final['title'];
		$create_args['title'] = $title;
		$fallback_notes       = array();
		if ( ! empty( $title_final['shortened'] ) ) {
			$fallback_notes[] = __( 'We shortened the webinar title so it fits the room header and emails. Put the exact title in quotes if you need every word.', 'webinar-ignition' );
		}
		$steps                = array(
			array(
				'tool'  => 'wi_create_webinar',
				'scope' => 'content',
				'args'  => $create_args,
				'label' => sprintf(
					/* translators: %1$s: webinar type, %2$s: webinar title */
					__( 'Create a draft %1$s webinar "%2$s" (inferred from your description)', 'webinar-ignition' ),
					$create_type,
					$title
				),
			),
		);
		self::agent_debug_log(
			'H4',
			'plan_from_semantic_fallback',
			'create_inferred',
			array(
				'topic_len' => strlen( $topic ),
				'type'      => $create_type,
			)
		);
		$payload_body = array(
			'intent'         => trim( wp_strip_all_tags( (string) $intent ) ),
			'steps'          => $steps,
			'notes'          => array_merge(
				array(
					__( 'Plan inferred from your description when the structure planner had no JSON output. Preview and confirm before applying.', 'webinar-ignition' ),
				),
				$fallback_notes
			),
			'needs_confirm'  => true,
			'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
		);
		self::enrich_create_steps_reminders_from_intent( $payload_body['steps'], $intent );
		self::validate_and_repair_create_plan( $payload_body, $intent );
		$payload = self::pack_plan_response(
			$payload_body,
			array(),
			$intent
		);
		return self::ok( $payload );
	}

	/**
	 * #A1232 P1: structure planner entry (LLM required for write intents).
	 *
	 * @param string $intent Raw intent.
	 * @return array
	 */
	private static function plan_from_structures( $intent ) {
		if ( ! class_exists( 'WI_AI_Generator' ) || ! function_exists( 'wi_ai_resolve_credentials' ) ) {
			return self::structure_planner_unavailable_error( 'no_credentials' );
		}
		$creds = wi_ai_resolve_credentials();
		if ( empty( $creds['ready'] ) ) {
			return self::structure_planner_unavailable_error( 'no_credentials' );
		}
		$estimate = 250;
		if ( function_exists( 'wi_inclusive_tokens_can_spend' ) && ! wi_inclusive_tokens_can_spend( $estimate ) ) {
			return self::structure_planner_unavailable_error( 'no_tokens' );
		}
		$lower      = strtolower( $intent );
		$improve_id = self::extract_webinar_id( $intent );
		if ( $improve_id < 1 ) {
			$improve_id = self::extract_webinar_id( $lower );
		}
		if ( $improve_id > 0 && ! self::campaign_agent_selectable( $improve_id ) ) {
			return self::hc_agent_block_error( $improve_id );
		}
		$snapshot = ( $improve_id > 0 && function_exists( 'wi_agent_snapshot_slice' ) ) ? wi_agent_snapshot_slice( $improve_id ) : array();
		$redacted = function_exists( 'wi_agent_redact_admin_prompt' ) ? wi_agent_redact_admin_prompt( $intent ) : $intent;
		$lang     = 'auto';
		$ctx      = array(
			'admin_prompt'  => $redacted,
			'snapshot'      => $snapshot,
			'language_hint' => $lang,
		);
		if ( function_exists( 'wi_agent_structure_group_ids' ) ) {
			$ctx['structures'] = wi_agent_structure_group_ids();
		}
		$llm = WI_AI_Generator::get_instance()->fill_structures_via_llm( $ctx );
		if ( function_exists( 'wi_inclusive_tokens_spend' ) ) {
			wi_inclusive_tokens_spend( $estimate );
		}
		if ( empty( $llm['ok'] ) || empty( $llm['data'] ) || ! is_array( $llm['data'] ) ) {
			$detail = isset( $llm['error'] ) ? (string) $llm['error'] : '';
			self::agent_debug_log( 'H1', 'plan_from_structures', 'llm_fail', array( 'error' => $detail ) );
			$fallback = self::plan_from_semantic_fallback( $intent, $snapshot );
			if ( null !== $fallback ) {
				return $fallback;
			}
			return self::structure_planner_unavailable_error( 'api_error', $detail );
		}
		$llm['data'] = self::normalize_structure_planner_data( $llm['data'] );
		self::agent_debug_log(
			'H2',
			'plan_from_structures',
			'llm_ok',
			array(
				'intents' => isset( $llm['data']['intents'] ) && is_array( $llm['data']['intents'] ) ? count( $llm['data']['intents'] ) : 0,
			)
		);
		$mapped = self::map_structure_intents_to_steps( $llm['data'], $snapshot, $intent );
		if ( empty( $mapped['ok'] ) ) {
			self::agent_debug_log( 'H2', 'plan_from_structures', 'map_fail', array( 'message' => $mapped['message'] ?? '' ) );
			$fallback = self::plan_from_semantic_fallback( $intent, $snapshot );
			if ( null !== $fallback ) {
				return $fallback;
			}
			$msg = isset( $mapped['message'] ) ? (string) $mapped['message'] : __( 'Could not map structure intents.', 'webinar-ignition' );
			return self::error( $msg, 'structure_map' );
		}
		self::record_audit( 'preview_plan_structures', array( 'steps' => count( $mapped['steps'] ) ) );
		$steps_for_plan = $mapped['steps'];
		self::enrich_create_steps_reminders_from_intent( $steps_for_plan, $intent );
		// #AT: clock time / length / provisional-date note, read straight back out of the intent
		// so a planner that ignores the new timing fields cannot drop them a second time.
		$mapped_notes = isset( $mapped['notes'] ) && is_array( $mapped['notes'] ) ? $mapped['notes'] : array();
		self::enrich_steps_schedule_from_intent( $steps_for_plan, $intent, $mapped_notes );
		$mapped['notes']    = $mapped_notes;
		$understanding_card = isset( $mapped['understanding_card'] ) ? $mapped['understanding_card'] : null;
		$raw_clarify        = isset( $mapped['raw_clarifying_questions'] ) ? $mapped['raw_clarifying_questions'] : array();
		$payload_body       = array(
			'intent'             => trim( wp_strip_all_tags( (string) $intent ) ),
			'steps'              => $steps_for_plan,
			'notes'              => $mapped['notes'],
			'needs_confirm'      => ! empty( $mapped['needs_confirm'] ),
			'kernel_version'     => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			'understanding_card' => $understanding_card,
		);
		self::validate_and_repair_create_plan( $payload_body, $intent );
		$remaining_gaps = self::apply_plan_gap_pipeline( $payload_body, $intent, $llm['data'], $snapshot );
		$steps_for_plan = $payload_body['steps'];
		$payload            = self::pack_plan_response(
			$payload_body,
			$raw_clarify,
			$intent
		);
		if ( ! empty( $remaining_gaps ) ) {
			$gap_mc = self::gaps_clarify_questions( $remaining_gaps );
			if ( ! empty( $gap_mc ) ) {
				$existing = isset( $payload['clarifying_questions'] ) && is_array( $payload['clarifying_questions'] )
					? $payload['clarifying_questions']
					: array();
				$payload['clarifying_questions'] = array_merge( $existing, $gap_mc );
			}
		}
		if ( ! empty( $mapped['improve_clarify'] ) && is_array( $mapped['improve_clarify'] ) ) {
			$existing = isset( $payload['clarifying_questions'] ) && is_array( $payload['clarifying_questions'] )
				? $payload['clarifying_questions']
				: array();
			$payload['clarifying_questions'] = array_merge( $existing, $mapped['improve_clarify'] );
		}
		return self::ok( $payload );
	}

	/**
	 * @param string $reason  no_credentials|no_tokens|api_error
	 * @param string $detail  Optional provider error.
	 * @return array
	 */
	private static function structure_planner_unavailable_error( $reason, $detail = '' ) {
		if ( 'no_tokens' === $reason ) {
			return self::error(
				__( 'Inclusive token budget exhausted. Try again after reset or add usage credits.', 'webinar-ignition' ),
				'planner_unavailable'
			);
		}
		if ( 'api_error' === $reason && '' !== trim( $detail ) ) {
			return self::error( sanitize_text_field( $detail ), 'planner_unavailable' );
		}
		return self::error(
			__( 'AI planner unavailable. Add an Anthropic key under Settings → Connectors or enable WI Inclusive, then try Preview again.', 'webinar-ignition' ),
			'planner_unavailable'
		);
	}

	/**
	 * @param array<string,mixed> $data     LLM structure response.
	 * @param array<string,mixed> $snapshot Campaign slice.
	 * @param string              $intent   Raw intent.
	 * @return array{ok:bool,steps?:array,notes?:array,needs_confirm?:bool,understanding_card?:mixed,message?:string}
	 */
	private static function map_structure_intents_to_steps( $data, $snapshot, $intent ) {
		$intents   = isset( $data['intents'] ) && is_array( $data['intents'] ) ? $data['intents'] : array();
		$notes     = array();
		$questions = isset( $data['clarifying_questions'] ) && is_array( $data['clarifying_questions'] ) ? $data['clarifying_questions'] : array();
		if ( function_exists( 'wi_agent_filter_journey_clarify_questions' ) ) {
			$questions = wi_agent_filter_journey_clarify_questions( $questions );
		}
		foreach ( $questions as $q ) {
			if ( is_string( $q ) && '' !== trim( $q ) ) {
				$notes[] = sanitize_text_field( $q );
			}
		}
		$improve_id  = isset( $snapshot['id'] ) ? (int) $snapshot['id'] : 0;
		if ( $improve_id < 1 ) {
			$improve_id = self::extract_webinar_id( $intent );
		}
		$action       = '';
		$create_type  = 'live';
		$improve_args = array();
		$create_args  = array();
		$base_title   = isset( $snapshot['title'] ) ? (string) $snapshot['title'] : '';
		$landing_fields = array();
		$improve_clarify = array();
		$campaign_data   = null;
		foreach ( $intents as $item ) {
			if ( ! is_array( $item ) || empty( $item['group'] ) ) {
				continue;
			}
			$group  = sanitize_key( (string) $item['group'] );
			$fields = isset( $item['fields'] ) && is_array( $item['fields'] ) ? $item['fields'] : array();
			if ( 'identity' === $group ) {
				if ( ! empty( $fields['intent'] ) ) {
					$action = sanitize_key( (string) $fields['intent'] );
				}
				if ( ! empty( $fields['target_id'] ) ) {
					$improve_id = max( $improve_id, absint( $fields['target_id'] ) );
				}
				if ( ! empty( $fields['webinar_type'] ) && 'evergreen' === sanitize_key( (string) $fields['webinar_type'] ) ) {
					$create_type = 'evergreen';
				}
				continue;
			}
			if ( 'title' === $group ) {
				$new_title = self::apply_title_structure_fields( $fields, $base_title );
				if ( '' !== $new_title ) {
					if ( $improve_id > 0 ) {
						$improve_args['title'] = $new_title;
						if ( 'replace' === ( isset( $fields['mode'] ) ? sanitize_key( (string) $fields['mode'] ) : '' ) ) {
							if ( ! empty( $fields['find'] ) ) {
								$improve_args['_title_find'] = sanitize_text_field( (string) $fields['find'] );
							}
							if ( ! empty( $fields['value'] ) ) {
								$improve_args['_title_replace'] = sanitize_text_field( (string) $fields['value'] );
							}
						}
					} else {
						$create_args['title'] = $new_title;
					}
				} elseif ( 'replace' === ( isset( $fields['mode'] ) ? sanitize_key( (string) $fields['mode'] ) : '' ) ) {
					$notes[] = __( 'Could not find the text to replace in the current title. Check spelling or quote the exact phrase.', 'webinar-ignition' );
				}
				continue;
			}
			if ( 'topic' === $group && ! empty( $fields['value'] ) ) {
				$topic = sanitize_text_field( (string) $fields['value'] );
				if ( '' !== $topic ) {
					if ( $improve_id > 0 ) {
						$improve_args['topic']        = $topic;
						$improve_args['text_conversion_booster'] = self::text_conversion_booster_enabled( self::tc_booster_arg( $fields, true ) );
					} else {
						$create_args['topic'] = $topic;
					}
				}
				continue;
			}
			// #E-015: "audience" and "language" groups (see wi-ai-generator.php system prompt) had no
			// mapping here at all — the LLM could now, in principle, emit them, but nothing carried
			// the fields into create_args/improve_args, so the write path from tool_create_webinar /
			// tool_improve_webinar (which already read args['target_audience'] / args['language'])
			// stayed unreachable from an actual prompt. Same pattern as the 'topic' group above.
			if ( 'audience' === $group && ! empty( $fields['value'] ) ) {
				$audience_val = sanitize_text_field( (string) $fields['value'] );
				if ( '' !== $audience_val ) {
					if ( $improve_id > 0 ) {
						$improve_args['target_audience'] = $audience_val;
						$improve_args['text_conversion_booster'] = self::text_conversion_booster_enabled( self::tc_booster_arg( $fields, true ) );
					} else {
						$create_args['target_audience'] = $audience_val;
					}
				}
				continue;
			}
			if ( 'language' === $group && ! empty( $fields['value'] ) ) {
				$lang_val = sanitize_text_field( (string) $fields['value'] );
				if ( '' !== $lang_val ) {
					if ( $improve_id > 0 ) {
						$improve_args['language'] = $lang_val;
					} else {
						$create_args['language'] = $lang_val;
					}
				}
				continue;
			}
			if ( 'mail_slot' === $group ) {
				$mail_edit = self::structure_mail_slot_fields_to_edit( $fields );
				if ( ! empty( $mail_edit ) ) {
					if ( $improve_id > 0 ) {
						if ( ! isset( $improve_args['mail_edits'] ) || ! is_array( $improve_args['mail_edits'] ) ) {
							$improve_args['mail_edits'] = array();
						}
						$improve_args['mail_edits'][] = $mail_edit;
					} else {
						if ( ! isset( $create_args['mail_edits'] ) || ! is_array( $create_args['mail_edits'] ) ) {
							$create_args['mail_edits'] = array();
						}
						$create_args['mail_edits'][] = $mail_edit;
					}
				} elseif ( self::structure_mail_slot_has_pending_fields( $fields ) ) {
					$pending = self::structure_mail_slot_pending_fields( $fields );
					if ( $improve_id > 0 ) {
						$improve_args['_mail_slot_pending'] = $pending;
					} else {
						$create_args['_mail_slot_pending'] = $pending;
					}
					if ( function_exists( 'wi_agent_build_mail_slot_confirm_question' ) ) {
						$slot_mc = wi_agent_build_mail_slot_confirm_question();
						if ( ! empty( $slot_mc ) ) {
							$improve_clarify = array_merge( $improve_clarify, $slot_mc );
						}
					}
				}
				continue;
			}
			if ( 'timing' === $group ) {
				if ( ! empty( $fields['start_offset_days'] ) ) {
					$days = max( 0, min( 90, (int) $fields['start_offset_days'] ) );
					if ( $days > 0 ) {
						if ( $improve_id > 0 ) {
							$improve_args['start_offset_days'] = $days;
						} else {
							$create_args['start_offset_days'] = $days;
						}
					}
				}
				// #E-054 + §47 (Tobias 2026-09-12): a NAMED day has to reach the write path too.
				// The tools (wi_configure_webinar / wi_improve_webinar / wi_create_webinar) already
				// read args['start_date'] and write it, but this planner group never carried it —
				// so "verschiebe den Termin auf den 22.09.2026" never moved the date. The date flows
				// STRUCTURED through timing.start_date (ISO YYYY-MM-DD); the intent sentence is not
				// relied on. parse_start_date_expression() stays the ONE judge of a real calendar day
				// (an unreadable spelling is dropped here, never guessed).
				if ( ! empty( $fields['start_date'] ) ) {
					$start_date_parsed = self::parse_start_date_expression( (string) $fields['start_date'] );
					if ( 'ok' === $start_date_parsed['status'] && '' !== $start_date_parsed['value'] ) {
						if ( $improve_id > 0 ) {
							$improve_args['start_date'] = $start_date_parsed['value'];
						} else {
							$create_args['start_date'] = $start_date_parsed['value'];
						}
					}
				}
				// #AT (2026-07-28, guitar webinar): clock time and length were named in the chat and
				// confirmed out loud by the agent — and then had nowhere to land on this path. Both
				// tool args exist already (start_time #0t, duration_minutes #0x); only this planner
				// group never carried them, so every panel build silently kept 60 minutes and no time.
				if ( ! empty( $fields['start_time'] ) ) {
					$start_time_txt = sanitize_text_field( (string) $fields['start_time'] );
					if ( '' !== $start_time_txt ) {
						if ( $improve_id > 0 ) {
							$improve_args['start_time'] = $start_time_txt;
						} else {
							$create_args['start_time'] = $start_time_txt;
						}
					}
				}
				if ( ! empty( $fields['start_timezone'] ) ) {
					$start_tz = self::sanitize_agent_timezone_arg( $fields['start_timezone'] );
					if ( '' !== $start_tz ) {
						if ( $improve_id > 0 ) {
							$improve_args['start_timezone'] = $start_tz;
						} else {
							$create_args['start_timezone'] = $start_tz;
						}
					}
				}
				if ( ! empty( $fields['duration_minutes'] ) ) {
					$dur_minutes = self::sanitize_agent_duration_arg( $fields['duration_minutes'] );
					if ( $dur_minutes > 0 ) {
						if ( $improve_id > 0 ) {
							$improve_args['duration_minutes'] = $dur_minutes;
						} else {
							$create_args['duration_minutes'] = $dur_minutes;
						}
					}
				}
				if ( ! empty( $fields['reminder_frame'] ) ) {
					$frame = self::sanitize_reminder_frame( $fields['reminder_frame'] );
					if ( ! empty( $frame ) ) {
						if ( $improve_id > 0 ) {
							$improve_args['reminder_frame'] = $frame;
							$improve_args['reminders']      = count( $frame['offsets'] );
						} else {
							$create_args['reminder_frame'] = $frame;
							$create_args['reminders']      = count( $frame['offsets'] );
						}
					}
				} elseif ( isset( $fields['reminders_before'] ) || isset( $fields['reminders_after'] ) ) {
					$frame = self::build_mixed_reminder_frame(
						isset( $fields['reminders_before'] ) ? (int) $fields['reminders_before'] : 0,
						isset( $fields['reminders_after'] ) ? (int) $fields['reminders_after'] : 0
					);
					if ( null !== $frame ) {
						if ( $improve_id > 0 ) {
							$improve_args['reminder_frame'] = $frame;
							$improve_args['reminders']      = count( $frame['offsets'] );
						} else {
							$create_args['reminder_frame'] = $frame;
							$create_args['reminders']      = count( $frame['offsets'] );
						}
					}
				}
				continue;
			}
			if ( 'video' === $group ) {
				$mode = isset( $fields['mode'] ) ? sanitize_key( (string) $fields['mode'] ) : '';
				if ( in_array( $mode, array( '100ms', 'embed' ), true ) ) {
					if ( $improve_id > 0 ) {
						$improve_args['video'] = $mode;
					} else {
						$create_args['video'] = $mode;
					}
				}
				continue;
			}
			if ( 'commerce' === $group ) {
				$commerce = self::sanitize_commerce_frame(
					array(
						'provider' => isset( $fields['provider'] ) ? $fields['provider'] : 'url',
						'url'      => isset( $fields['url'] ) ? $fields['url'] : '',
					)
				);
				if ( ! empty( $commerce ) ) {
					if ( $improve_id > 0 ) {
						$improve_args['commerce'] = $commerce;
					} else {
						$create_args['commerce'] = $commerce;
					}
				}
				if ( ! empty( $fields['cta_timing'] ) ) {
					$timing = sanitize_text_field( (string) $fields['cta_timing'] );
					if ( $improve_id > 0 ) {
						$improve_args['cta_timing'] = $timing;
					} else {
						$create_args['cta_timing'] = $timing;
					}
				}
				continue;
			}
			if ( 'landing_copy' === $group ) {
				$mapped_fields = self::structure_landing_copy_fields( $fields );
				if ( ! empty( $mapped_fields ) ) {
					$landing_fields = array_merge( $landing_fields, $mapped_fields );
				}
				continue;
			}
			if ( 'content_replace' === $group ) {
				$find  = ! empty( $fields['find'] ) ? sanitize_text_field( (string) $fields['find'] ) : '';
				$value = ! empty( $fields['value'] ) ? sanitize_text_field( (string) $fields['value'] ) : '';
				if ( '' === $find || '' === $value || $find === $value ) {
					continue;
				}
				if ( $improve_id < 1 ) {
					$notes[] = __( 'Content replace requires an existing webinar.', 'webinar-ignition' );
					continue;
				}
				if ( null === $campaign_data && class_exists( 'WebinarignitionManager' ) ) {
					$campaign_data = WebinarignitionManager::webinarignition_get_webinar_data( $improve_id );
				}
				$scan = self::scan_journey_content_occurrences( $campaign_data, $find );
				if ( empty( $scan['total'] ) ) {
					$notes[] = sprintf(
						/* translators: %s: text that was not found */
						__( '“%s” was not found in webinar copy.', 'webinar-ignition' ),
						$find
					);
					continue;
				}
				$improve_args['_content_find']       = $find;
				$improve_args['_content_replace']    = $value;
				$improve_args['_content_scan_total'] = (int) $scan['total'];
				$notes[]                             = sprintf(
					/* translators: 1: find text, 2: occurrence count */
					__( 'Found “%1$s” %2$d times in emails, landing page, and countdown.', 'webinar-ignition' ),
					$find,
					(int) $scan['total']
				);
				if ( 1 === (int) $scan['total'] ) {
					$improve_args['_content_replace_all'] = true;
				} else {
					$improve_args['_content_replace_pending'] = true;
					if ( function_exists( 'wi_agent_build_content_replace_confirm_question' ) ) {
						$improve_clarify = wi_agent_build_content_replace_confirm_question( $find, $value, $scan );
					}
				}
				continue;
			}
		}
		if ( '' === $action ) {
			if ( $improve_id > 0 && ( ! empty( $improve_args ) || ! empty( $landing_fields ) ) ) {
				$action = 'improve';
			} elseif ( preg_match( '/\b(?:create|new|generate|erstelle|build|make)\b/u', strtolower( $intent ) ) || ! empty( $create_args['topic'] ) ) {
				$action = 'create';
			} elseif ( $improve_id > 0 ) {
				$action = 'improve';
			} else {
				$topic_from_intent = self::extract_topic( $intent );
				if ( '' !== $topic_from_intent ) {
					$action = 'create';
					if ( empty( $create_args['topic'] ) ) {
						$create_args['topic'] = $topic_from_intent;
					}
				}
			}
		}
		// #E-025 hard guard (second line of defense, next to the one in
		// plan_from_semantic_fallback()): $improve_id was already resolved above, before this
		// loop ever ran, straight from an explicit "webinar/campaign/kampagne <number>" (or
		// "#<number>") in the admin's own text — a very deliberate, unambiguous reference to an
		// EXISTING campaign. If the structure-planner LLM still emitted identity.intent="create"
		// for such a prompt (misreading an unusual continuation after "Verbessere Webinar N: …" as
		// a new topic — see E-015/E-025), do not let that alone spin up a second, publicly-visible
		// campaign. Prefer improve (when concrete fields were already captured for this id) or an
		// honest "not sure what to change" note over guessing and creating — even if the detection
		// above got it wrong, the execution path here must not be able to create.
		if ( 'create' === $action && $improve_id > 0 ) {
			if ( ! empty( $improve_args ) || ! empty( $landing_fields ) ) {
				$action = 'improve';
			} else {
				return array(
					'ok'                        => true,
					'steps'                     => array(),
					'notes'                     => array(
						sprintf(
							/* translators: %d: webinar id */
							__( 'I could not tell what to change on webinar %d from that message, so nothing was created or changed. Please rephrase what you want updated on this webinar.', 'webinar-ignition' ),
							$improve_id
						),
					),
					'needs_confirm'             => false,
					'understanding_card'        => null,
					'raw_clarifying_questions'  => $questions,
				);
			}
		}
		$steps             = array();
		$needs_confirm     = false;
		$understanding_card = null;
		if ( 'improve' === $action && $improve_id > 0 ) {
			if ( empty( $improve_args ) && empty( $landing_fields ) ) {
				return array(
					'ok'      => false,
					'message' => __( 'No concrete changes detected for this webinar.', 'webinar-ignition' ),
				);
			}
			if ( ! empty( $improve_args ) ) {
				$improve_args['id'] = $improve_id;
				if ( ! isset( $improve_args['text_conversion_booster'] ) && ! isset( $improve_args['sprachmagier'] ) ) {
					$improve_args['text_conversion_booster'] = ! empty( $improve_args['topic'] ) && self::text_conversion_booster_enabled( true );
				}
				$steps[] = array(
					'tool'  => 'wi_get_webinar',
					'scope' => 'read',
					'args'  => array( 'id' => $improve_id ),
					/* translators: %d: webinar ID */
					'label' => sprintf( __( 'Load webinar %d before improving', 'webinar-ignition' ), $improve_id ),
				);
				$steps[] = array(
					'tool'  => 'wi_improve_webinar',
					'scope' => 'content',
					'args'  => $improve_args,
					/* translators: %d: webinar ID */
					'label' => sprintf( __( 'Improve existing webinar %d in place (no new campaign)', 'webinar-ignition' ), $improve_id ),
				);
				$needs_confirm = true;
			}
			if ( ! empty( $improve_args['topic'] ) && self::text_conversion_booster_enabled( self::tc_booster_arg( $improve_args, true ) ) && class_exists( 'WI_AI_Generator' ) ) {
				$new_topic   = sanitize_text_field( (string) $improve_args['topic'] );
				$prior_topic = isset( $snapshot['topic_guess'] ) ? trim( (string) $snapshot['topic_guess'] ) : '';
				if ( '' === $prior_topic ) {
					$prior_topic = trim( $base_title );
				}
				$topic_changed = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $new_topic, 'UTF-8' ) : strtolower( $new_topic ) )
					!== ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $prior_topic, 'UTF-8' ) : strtolower( $prior_topic ) );
				if ( $topic_changed ) {
					$card_title = ! empty( $improve_args['title'] ) ? sanitize_text_field( (string) $improve_args['title'] ) : $base_title;
					$wi_uc_ws   = self::wizard_session_from_improve_args( $improve_args, $card_title, $snapshot );
					$wi_uc_brief = WI_AI_Generator::get_instance()->fetch_audience_brief( $wi_uc_ws );
					if ( ! empty( $wi_uc_brief['ok'] ) && ! empty( $wi_uc_brief['brief'] ) && is_array( $wi_uc_brief['brief'] ) ) {
						$brief_clean = self::sanitize_audience_brief( $wi_uc_brief['brief'] );
						foreach ( $steps as $wi_step_idx => $wi_step ) {
							if ( ! is_array( $wi_step ) || empty( $wi_step['tool'] ) || 'wi_improve_webinar' !== $wi_step['tool'] ) {
								continue;
							}
							$steps[ $wi_step_idx ]['args']['_audience_brief'] = $brief_clean;
						}
						$improve_card_args = array(
							'topic' => $new_topic,
							'type'  => isset( $snapshot['type'] ) ? sanitize_key( (string) $snapshot['type'] ) : 'live',
						);
						$understanding_card = self::build_understanding_card( $improve_card_args, $wi_uc_brief['brief'], $card_title );
					}
				}
			}
			if ( ! empty( $landing_fields ) ) {
				if ( empty( $steps ) ) {
					$steps[] = array(
						'tool'  => 'wi_get_webinar',
						'scope' => 'read',
						'args'  => array( 'id' => $improve_id ),
						/* translators: %d: webinar ID */
						'label' => sprintf( __( 'Load webinar %d before updating copy', 'webinar-ignition' ), $improve_id ),
					);
				}
				$steps[] = array(
					'tool'  => 'wi_update_settings',
					'scope' => 'content',
					'args'  => array(
						'id'     => $improve_id,
						'fields' => $landing_fields,
					),
					/* translators: %d: webinar ID */
					'label' => sprintf( __( 'Update registration landing copy for webinar %d', 'webinar-ignition' ), $improve_id ),
				);
				$needs_confirm = true;
			}
		} elseif ( 'read' === $action ) {
			if ( $improve_id > 0 ) {
				$steps[] = array(
					'tool'  => 'wi_get_webinar',
					'scope' => 'read',
					'args'  => array( 'id' => $improve_id ),
					/* translators: %d: webinar ID */
					'label' => sprintf( __( 'Show webinar %d', 'webinar-ignition' ), $improve_id ),
				);
			} else {
				$steps[] = array(
					'tool'  => 'wi_list_webinars',
					'scope' => 'read',
					'args'  => array( 'limit' => 50 ),
					'label' => __( 'List your webinars', 'webinar-ignition' ),
				);
			}
		} elseif ( 'create' === $action ) {
			$title = isset( $create_args['title'] ) ? $create_args['title'] : '';
			if ( '' === $title || self::is_generic_create_title( $title ) ) {
				if ( ! empty( $create_args['topic'] ) ) {
					$suggested = self::suggest_title_from_topic( $create_args['topic'] );
					if ( '' !== $suggested ) {
						$title = $suggested;
					}
				}
			}
			if ( '' === $title ) {
				$title = ( 'evergreen' === $create_type )
					? __( 'New evergreen webinar', 'webinar-ignition' )
					: __( 'New live webinar', 'webinar-ignition' );
			}
			$title_final = self::finalize_agent_webinar_title( $title, $intent );
			$title       = $title_final['title'];
			if ( ! empty( $title_final['shortened'] ) ) {
				$notes[] = __( 'We shortened the webinar title so it fits the room header and emails. Put the exact title in quotes if you need every word.', 'webinar-ignition' );
			}
			$create_args['title'] = $title;
			$create_args['type']  = $create_type;
			if ( ! empty( $create_args['topic'] ) ) {
				$create_args['text_conversion_booster'] = self::text_conversion_booster_enabled( true );
			}
			$steps[] = array(
				'tool'  => 'wi_create_webinar',
				'scope' => 'content',
				'args'  => $create_args,
				'label' => sprintf(
					/* translators: %1$s: webinar type, %2$s: webinar title */
					__( 'Create a draft %1$s webinar "%2$s" (AI structure planner)', 'webinar-ignition' ),
					$create_type,
					$title
				),
			);
			$needs_confirm = true;
			if ( self::text_conversion_booster_enabled( self::tc_booster_arg( $create_args, true ) ) && class_exists( 'WI_AI_Generator' ) && ! empty( $create_args['topic'] ) ) {
				$wi_uc_ws    = self::wizard_session_from_create_args( $create_args, $title );
				$wi_uc_brief = WI_AI_Generator::get_instance()->fetch_audience_brief( $wi_uc_ws );
				if ( ! empty( $wi_uc_brief['ok'] ) && ! empty( $wi_uc_brief['brief'] ) && is_array( $wi_uc_brief['brief'] ) ) {
					$steps[0]['args']['_audience_brief'] = self::sanitize_audience_brief( $wi_uc_brief['brief'] );
					$understanding_card                  = self::build_understanding_card( $create_args, $wi_uc_brief['brief'], $title );
				}
			}
			if ( ! empty( $landing_fields ) ) {
				$steps[] = array(
					'tool'  => 'wi_update_settings',
					'scope' => 'content',
					'args'  => array(
						'id'     => '$created',
						'fields' => $landing_fields,
					),
					'label' => __( 'Apply landing copy to the new webinar', 'webinar-ignition' ),
				);
				$needs_confirm = true;
			}
			if ( ! empty( $create_args['mail_edits'] ) && is_array( $create_args['mail_edits'] ) ) {
				$notes[] = sprintf(
					/* translators: %d: number of mail edits */
					_n(
						'%d mail edit will apply right after the webinar is created.',
						'%d mail edits will apply right after the webinar is created.',
						count( $create_args['mail_edits'] ),
						'webinar-ignition'
					),
					count( $create_args['mail_edits'] )
				);
			}
		}
		if ( empty( $steps ) ) {
			if ( ! empty( $notes ) ) {
				return array(
					'ok'                       => true,
					'steps'                    => array(),
					'notes'                    => $notes,
					'needs_confirm'            => false,
					'understanding_card'       => null,
					'raw_clarifying_questions' => $questions,
				);
			}
			return array(
				'ok'      => false,
				'message' => __( 'No actionable steps from the AI planner.', 'webinar-ignition' ),
			);
		}
		if ( function_exists( 'wi_agent_filter_journey_clarify_questions' ) && ! empty( $notes ) ) {
			$notes = wi_agent_filter_journey_clarify_questions( $notes );
		}
		return array(
			'ok'                         => true,
			'steps'                      => $steps,
			'notes'                      => $notes,
			'needs_confirm'              => $needs_confirm,
			'understanding_card'         => $understanding_card,
			'raw_clarifying_questions'   => $questions,
			'improve_clarify'            => $improve_clarify,
		);
	}

	/**
	 * Apply title structure fields server-side (#A1232).
	 *
	 * @param array<string,mixed> $fields     LLM fields.
	 * @param string              $base_title Stored campaign title.
	 * @return string Sanitized title or empty when replace find missing.
	 */
	private static function apply_title_structure_fields( $fields, $base_title ) {
		$mode  = isset( $fields['mode'] ) ? sanitize_key( (string) $fields['mode'] ) : 'set';
		$find  = isset( $fields['find'] ) ? sanitize_text_field( (string) $fields['find'] ) : '';
		$value = isset( $fields['value'] ) ? sanitize_text_field( (string) $fields['value'] ) : '';
		$base_title = (string) $base_title;
		if ( 'replace' === $mode && '' !== $find && '' !== $value ) {
			if ( '' === $base_title ) {
				return self::sanitize_title_candidate( $value );
			}
			if ( false === stripos( $base_title, $find ) ) {
				return '';
			}
			return self::sanitize_title_candidate( str_ireplace( $find, $value, $base_title ) );
		}
		if ( 'append' === $mode && '' !== $value ) {
			if ( '' === $base_title ) {
				return self::sanitize_title_candidate( $value );
			}
			return self::sanitize_title_candidate( $base_title . $value );
		}
		if ( '' !== $value ) {
			return self::sanitize_title_candidate( $value );
		}
		return '';
	}

	/**
	 * Public wrapper for structure planner + MC resolution (#A1232 P-next-2).
	 *
	 * @param array<string,mixed> $fields LLM fields.
	 * @return array<string,mixed>
	 */
	public static function mail_edit_from_structure_fields( $fields ) {
		return self::structure_mail_slot_fields_to_edit( $fields );
	}

	/**
	 * Map mail_slot structure fields to mail_edits entry (#A1232 P2).
	 *
	 * @param array<string,mixed> $fields LLM fields.
	 * @return array<string,mixed>
	 */
	private static function structure_mail_slot_fields_to_edit( $fields ) {
		$slot_raw = isset( $fields['slot'] ) ? $fields['slot'] : 0;
		if ( 'signup' === $slot_raw || 'confirmation' === $slot_raw ) {
			$slot = 'signup';
		} else {
			$slot = absint( $slot_raw );
			if ( $slot < 1 || $slot > 5 ) {
				return array();
			}
		}
		if ( ! empty( $fields['subject'] ) && is_string( $fields['subject'] ) ) {
			return array(
				'slot'  => $slot,
				'field' => 'subject',
				'value' => self::sanitize_mail_subject_value( $fields['subject'] ),
			);
		}
		if ( ! empty( $fields['body'] ) && is_string( $fields['body'] ) ) {
			return array(
				'slot'  => $slot,
				'field' => 'body',
				'value' => self::sanitize_mail_body_value( $fields['body'] ),
			);
		}
		if ( ! empty( $fields['offset'] ) && is_array( $fields['offset'] ) ) {
			$val  = isset( $fields['offset']['value'] ) ? max( 1, min( 365, (int) $fields['offset']['value'] ) ) : 7;
			$unit = isset( $fields['offset']['unit'] ) ? sanitize_key( (string) $fields['offset']['unit'] ) : 'day';
			if ( ! in_array( $unit, array( 'min', 'hour', 'day' ), true ) ) {
				$unit = 'day';
			}
			$dir = isset( $fields['offset']['dir'] ) ? sanitize_key( (string) $fields['offset']['dir'] ) : 'before';
			if ( ! in_array( $dir, array( 'before', 'after' ), true ) ) {
				$dir = 'before';
			}
			return array(
				'slot'   => $slot,
				'field'  => 'offset',
				'offset' => array(
					'value' => $val,
					'unit'  => $unit,
					'dir'   => $dir,
				),
			);
		}
		return array();
	}

	/**
	 * mail_slot fields with content but no resolvable slot (#A1232 P-next-2).
	 *
	 * @param array<string,mixed> $fields LLM fields.
	 * @return bool
	 */
	private static function structure_mail_slot_has_pending_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return false;
		}
		if ( ! empty( $fields['subject'] ) || ! empty( $fields['body'] ) ) {
			return true;
		}
		return ! empty( $fields['offset'] ) && is_array( $fields['offset'] );
	}

	/**
	 * Pending mail_slot payload awaiting MC slot choice (#A1232 P-next-2).
	 *
	 * @param array<string,mixed> $fields LLM fields.
	 * @return array<string,mixed>
	 */
	private static function structure_mail_slot_pending_fields( $fields ) {
		$out = array();
		if ( ! empty( $fields['subject'] ) && is_string( $fields['subject'] ) ) {
			$out['subject'] = sanitize_text_field( $fields['subject'] );
		}
		if ( ! empty( $fields['body'] ) && is_string( $fields['body'] ) ) {
			$out['body'] = sanitize_textarea_field( $fields['body'] );
		}
		if ( ! empty( $fields['offset'] ) && is_array( $fields['offset'] ) ) {
			$out['offset'] = $fields['offset'];
		}
		return $out;
	}

	/**
	 * Map landing_copy structure fields onto journey allowlist keys (#A1232 P2).
	 *
	 * @param array<string,mixed> $fields LLM fields.
	 * @return array<string,string>
	 */
	private static function structure_landing_copy_fields( $fields ) {
		if ( ! is_array( $fields ) ) {
			return array();
		}
		$map = array(
			'headline'    => 'lp_main_headline',
			'sales_copy'  => 'lp_sales_copy',
			'host_info'   => 'lp_host_info',
			'offer_description' => 'lp_offer_description',
			'host_name'   => 'webinar_host',
			'description' => 'webinar_desc',
		);
		$allowed_text = self::journey_copy_text_keys();
		$allowed_html = self::journey_copy_html_keys();
		$taboo        = self::agent_taboo_field_keys();
		$out          = array();
		foreach ( $map as $from => $key ) {
			if ( empty( $fields[ $from ] ) || ! is_string( $fields[ $from ] ) ) {
				continue;
			}
			if ( in_array( $key, $taboo, true ) ) {
				continue;
			}
			if ( in_array( $key, $allowed_html, true ) ) {
				$out[ $key ] = wp_kses_post( $fields[ $from ] );
			} elseif ( in_array( $key, $allowed_text, true ) ) {
				// F2 (Tobias 2026-09-13): paragraph fields keep their line breaks.
				$out[ $key ] = in_array( $key, self::journey_copy_multiline_keys(), true )
					? self::sanitize_paragraph_text( $fields[ $from ] )
					: sanitize_text_field( $fields[ $from ] );
			}
		}
		return $out;
	}

	/**
	 * Hybrid LLM planner fallback (#A1134 S5). Used when regex found nothing actionable.
	 *
	 * @param string $intent Raw intent text.
	 * @return array|null Full preview_plan()-shaped result, or null to defer to regex fallback.
	 */
	private static function try_llm_plan( $intent ) {
		if ( ! class_exists( 'WI_AI_Generator' ) || ! function_exists( 'wi_ai_resolve_credentials' ) ) {
			return null;
		}
		$creds = wi_ai_resolve_credentials();
		if ( empty( $creds['ready'] ) ) {
			return null;
		}
		$estimate = 200;
		if ( function_exists( 'wi_inclusive_tokens_can_spend' ) && ! wi_inclusive_tokens_can_spend( $estimate ) ) {
			return null;
		}

		$llm = WI_AI_Generator::get_instance()->plan_intent_via_llm( $intent );
		if ( function_exists( 'wi_inclusive_tokens_spend' ) ) {
			wi_inclusive_tokens_spend( $estimate );
		}
		if ( empty( $llm['ok'] ) || empty( $llm['data'] ) || ! is_array( $llm['data'] ) ) {
			return null;
		}
		$data = $llm['data'];

		$notes = array();
		$questions = isset( $data['clarifying_questions'] ) && is_array( $data['clarifying_questions'] ) ? $data['clarifying_questions'] : array();
		foreach ( $questions as $q ) {
			if ( is_string( $q ) && '' !== trim( $q ) ) {
				$notes[] = sanitize_text_field( $q );
			}
		}

		$steps = array();
		if ( ! empty( $data['wants_create'] ) ) {
			$type  = ( isset( $data['type'] ) && 'evergreen' === $data['type'] ) ? 'evergreen' : 'live';
			$title = isset( $data['title'] ) ? self::sanitize_title_candidate( (string) $data['title'] ) : '';
			if ( '' === $title || self::is_generic_create_title( $title ) ) {
				$topic_for_title = isset( $data['topic'] ) ? sanitize_text_field( (string) $data['topic'] ) : '';
				if ( '' !== $topic_for_title ) {
					$suggested = self::suggest_title_from_topic( $topic_for_title );
					if ( '' !== $suggested ) {
						$title = $suggested;
					}
				}
			}
			if ( '' === $title ) {
				$title = ( 'evergreen' === $type )
					? __( 'New evergreen webinar', 'webinar-ignition' )
					: __( 'New live webinar', 'webinar-ignition' );
			}
			$topic    = isset( $data['topic'] ) ? sanitize_text_field( (string) $data['topic'] ) : '';
			$before   = isset( $data['reminders_before'] ) ? (int) $data['reminders_before'] : 0;
			$after    = isset( $data['reminders_after'] ) ? (int) $data['reminders_after'] : 0;
			$video    = isset( $data['video'] ) ? sanitize_key( (string) $data['video'] ) : '';
			$mail_cta = isset( $data['mail_cta_url'] ) ? self::sanitize_mail_cta_url( (string) $data['mail_cta_url'] ) : '';
			if ( ! in_array( $video, array( '100ms', 'embed' ), true ) ) {
				$video = '';
			}

			$create_args = array(
				'title' => $title,
				'type'  => $type,
			);
			if ( '' !== $topic ) {
				$create_args['topic'] = $topic;
			}
			if ( '' !== $video ) {
				$create_args['video'] = $video;
			}
			if ( '' !== $mail_cta ) {
				$create_args['mail_cta'] = $mail_cta;
			}
			$reminder_frame = self::build_mixed_reminder_frame( $before, $after );
			if ( null !== $reminder_frame ) {
				$create_args['reminder_frame'] = $reminder_frame;
				$create_args['reminders']      = count( $reminder_frame['offsets'] );
			}

			$steps[] = array(
				'tool'  => 'wi_create_webinar',
				'scope' => 'content',
				'args'  => $create_args,
				'label' => sprintf(
					/* translators: 1: webinar type, 2: title */
					__( 'Create a draft %1$s webinar “%2$s” (AI-parsed intent)', 'webinar-ignition' ),
					$type,
					$title
				),
			);
			$notes[] = __( 'Parsed by the AI planner. Regex heuristics found no clear create instructions in your wording. Draft only; confirm & apply writes the campaign.', 'webinar-ignition' );
		}

		if ( empty( $steps ) ) {
			return null;
		}

		self::record_audit( 'preview_plan_llm', array( 'steps' => count( $steps ) ) );

		$payload = self::pack_plan_response(
			array(
				'intent'         => trim( wp_strip_all_tags( (string) $intent ) ),
				'steps'          => $steps,
				'notes'          => $notes,
				'needs_confirm'  => true,
				'kernel_version' => defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '',
			),
			$questions,
			$intent
		);
		return self::ok( $payload );
	}


	/**
	 * #A1135 Text Conversion Booster gate (free now; later Freemius can filter false).
	 *
	 * @param mixed $flag Requested flag.
	 * @return bool
	 */
	public static function text_conversion_booster_enabled( $flag = true ) {
		$on = ! empty( $flag ) && false !== $flag && '0' !== (string) $flag && 'off' !== (string) $flag;
		/**
		 * Whether Text Conversion Booster journey-copy mode is available.
		 * Default true (free). Later: return false for free-tier hosts.
		 *
		 * @param bool $on Enabled.
		 */
		$on = (bool) apply_filters( 'wi_text_conversion_booster_enabled', $on );
		// Bridge (2026-08-27): an existing wi_sprachmagier_enabled hook must keep working after
		// the rename. This old filter name is now only a backwards-compat alias — the new name is
		// the canon, hooks added on either name take effect, new code writes the new name only.
		$on = (bool) apply_filters( 'wi_sprachmagier_enabled', $on );
		return $on;
	}

	/**
	 * Read the Text Conversion Booster flag from a tool-args / fields array, accepting both
	 * spellings — the canonical new key wins, the old "sprachmagier" (still present in stored
	 * sessions, plans and model payloads) falls back. Nothing is written here; writes use the
	 * new key only.
	 *
	 * @param array $args    Args array.
	 * @param mixed $default Default when neither key is present.
	 * @return mixed
	 */
	private static function tc_booster_arg( $args, $default = true ) {
		if ( isset( $args['text_conversion_booster'] ) ) {
			return $args['text_conversion_booster'];
		}
		if ( isset( $args['sprachmagier'] ) ) {
			return $args['sprachmagier'];
		}
		return $default;
	}

	/**
	 * Normalize audience_brief from plan/apply (#A1231 P4b).
	 *
	 * @param mixed $raw Brief from client or LLM.
	 * @return array|null
	 */
	private static function sanitize_audience_brief( $raw ) {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$out = array();
		foreach ( array( 'pain', 'desire', 'language', 'objections' ) as $key ) {
			if ( ! empty( $raw[ $key ] ) && is_string( $raw[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( $raw[ $key ] );
			}
		}
		foreach ( array( 'scenes', 'open_loops', 'aha_tips' ) as $list_key ) {
			if ( empty( $raw[ $list_key ] ) || ! is_array( $raw[ $list_key ] ) ) {
				continue;
			}
			$out[ $list_key ] = array();
			foreach ( $raw[ $list_key ] as $item ) {
				if ( is_string( $item ) && '' !== trim( $item ) ) {
					$out[ $list_key ][] = sanitize_text_field( $item );
				}
			}
		}
		if ( empty( $out['pain'] ) || empty( $out['desire'] ) ) {
			return null;
		}
		return $out;
	}

	/**
	 * Wizard session array for Sprachmagier preview/generate from create args.
	 *
	 * @param array  $args  wi_create_webinar args.
	 * @param string $title Sanitized title.
	 * @return array
	 */
	private static function wizard_session_from_create_args( $args, $title ) {
		$topic = isset( $args['topic'] ) ? sanitize_text_field( (string) $args['topic'] ) : '';
		// #A1377: an explicitly given goal wins over the topic-as-goal fallback the preview
		// shared with every other caller — otherwise the Sprachmagier preview shows copy written
		// against a different goal than the build that follows it.
		$goal  = isset( $args['primary_goal'] ) ? self::sanitize_agent_primary_goal_arg( $args['primary_goal'] ) : '';
		return array(
			'webinar_title'     => $title,
			'target_audience'   => '' !== $topic ? $topic : $title,
			'primary_goal'      => '' !== $goal ? $goal : ( '' !== $topic ? $topic : $title ),
			// Same source of truth as build_wizard_session_for_agent() above — otherwise the
			// Sprachmagier PREVIEW shows copy in the technician's name and the build that follows
			// it uses the real presenter's, which is the worst of both.
			'host_name'         => self::resolve_agent_host_name( $args ),
			'override_language' => self::sanitize_agent_language_arg( isset( $args['language'] ) ? $args['language'] : '' ),
			'text_conversion_booster' => self::text_conversion_booster_enabled( self::tc_booster_arg( $args, true ) ),
		);
	}

	/**
	 * Wizard session for Sprachmagier improve preview (#A1232 P-next-1).
	 *
	 * @param array<string,mixed> $args     wi_improve_webinar args.
	 * @param string              $title    Campaign title.
	 * @param array<string,mixed> $snapshot wi_agent_snapshot_slice().
	 * @return array<string,mixed>
	 */
	private static function wizard_session_from_improve_args( $args, $title, $snapshot ) {
		$topic = isset( $args['topic'] ) ? sanitize_text_field( (string) $args['topic'] ) : '';
		// WER HÄLT DAS WEBINAR (Tobias 2026-08-05, Befund 1d — #A1514): dieselbe Rangfolge wie im
		// Verbessern-Weg selbst. 1. der Name aus DIESEM Gespräch, 2. der Name, der schon an der
		// Kampagne steht, 3. gar keiner.
		//
		// Hier stand als Stufe 3 bis #A1514 der Anzeigename des eingeloggten Kontos — also sah der
		// Gastgeber in der Sprachmagier-VORSCHAU den Techniker als Trainerin, obwohl #A1511 genau
		// das an den anderen Stellen schon geheilt hatte. Nicht zurückbauen: ein Rückfall auf das
		// Konto ist hier keine Höflichkeit, sondern eine Behauptung über einen Menschen.
		$host = self::resolve_agent_host_name( $args );
		if ( '' === $host && isset( $snapshot['host'] ) ) {
			$host = self::sanitize_agent_host_name_arg( $snapshot['host'] );
		}
		$goal = isset( $args['primary_goal'] ) ? self::sanitize_agent_primary_goal_arg( $args['primary_goal'] ) : '';
		return array(
			'webinar_title'     => $title,
			'target_audience'   => '' !== $topic ? $topic : $title,
			'primary_goal'      => '' !== $goal ? $goal : ( '' !== $topic ? $topic : $title ),
			'host_name'         => $host,
			'override_language' => self::sanitize_agent_language_arg( isset( $args['language'] ) ? $args['language'] : '' ),
			'text_conversion_booster' => self::text_conversion_booster_enabled( self::tc_booster_arg( $args, true ) ),
		);
	}

	/**
	 * First wi_create_webinar args from a plan step list (#A1233).
	 *
	 * @param array<int,array<string,mixed>> $steps Plan steps.
	 * @return array<string,mixed>
	 */
	private static function extract_create_args_from_steps( $steps ) {
		foreach ( (array) $steps as $step ) {
			if ( ! is_array( $step ) || empty( $step['tool'] ) || 'wi_create_webinar' !== $step['tool'] ) {
				continue;
			}
			return isset( $step['args'] ) && is_array( $step['args'] ) ? $step['args'] : array();
		}
		return array();
	}

	/**
	 * Attach MC clarify wizard payload + trim duplicate note lines (#A1233).
	 *
	 * @param array<string,mixed> $payload       Plan payload.
	 * @param string[]            $raw_questions LLM plain-text questions.
	 * @param string              $intent        User intent.
	 * @return array<string,mixed>
	 */
	private static function pack_plan_response( $payload, $raw_questions, $intent ) {
		if ( ! function_exists( 'wi_agent_resolve_clarifying_questions' ) ) {
			return $payload;
		}
		if ( function_exists( 'wi_agent_filter_journey_clarify_questions' ) ) {
			$raw_questions = wi_agent_filter_journey_clarify_questions( $raw_questions );
		}
		if ( ! empty( $payload['notes'] ) && is_array( $payload['notes'] ) ) {
			if ( function_exists( 'wi_agent_filter_journey_clarify_questions' ) ) {
				$payload['notes'] = wi_agent_filter_journey_clarify_questions( $payload['notes'] );
			}
			if ( function_exists( 'wi_agent_filter_clarify_notes' ) ) {
				$payload['notes'] = wi_agent_filter_clarify_notes( $payload['notes'] );
			}
		}
		$steps = isset( $payload['steps'] ) && is_array( $payload['steps'] ) ? $payload['steps'] : array();
		$create_args = self::extract_create_args_from_steps( $steps );
		if ( empty( $create_args ) ) {
			return $payload;
		}
		if ( function_exists( 'wi_agent_shield_create_text_fields' ) ) {
			$typo_hints = wi_agent_shield_create_text_fields( $create_args );
			if ( ! empty( $typo_hints ) ) {
				$payload['typo_hints'] = $typo_hints;
				foreach ( $steps as $wi_step_idx => $wi_step ) {
					if ( ! is_array( $wi_step ) || empty( $wi_step['tool'] ) || 'wi_create_webinar' !== $wi_step['tool'] ) {
						continue;
					}
					$steps[ $wi_step_idx ]['args'] = $create_args;
					if ( ! empty( $create_args['title'] ) && ! empty( $wi_step['label'] ) && is_string( $wi_step['label'] ) ) {
						$steps[ $wi_step_idx ]['label'] = preg_replace(
							'/“[^”]+”/',
							'“' . $create_args['title'] . '”',
							$wi_step['label'],
							1
						);
					}
				}
				$payload['steps'] = $steps;
			}
			$create_args['_typo_hints'] = $typo_hints;
		}
		$structured = wi_agent_resolve_clarifying_questions( $raw_questions, (string) $intent, $create_args );
		if ( ! empty( $create_args['_typo_hints'] ) ) {
			unset( $create_args['_typo_hints'] );
			foreach ( $steps as $wi_step_idx => $wi_step ) {
				if ( ! is_array( $wi_step ) || empty( $wi_step['tool'] ) || 'wi_create_webinar' !== $wi_step['tool'] ) {
					continue;
				}
				$steps[ $wi_step_idx ]['args'] = $create_args;
			}
			$payload['steps'] = $steps;
		}
		$open_qs = array();
		if ( ! empty( $payload['intent_slots'] ) && is_array( $payload['intent_slots'] ) ) {
			$open_qs = self::intent_slots_clarify_questions( $payload['intent_slots'], $create_args );
		}
		$merged = array_merge( $open_qs, is_array( $structured ) ? $structured : array() );
		if ( ! empty( $merged ) ) {
			$payload['clarifying_questions'] = $merged;
		}
		if ( function_exists( 'wi_agent_filter_clarify_notes' ) && ! empty( $payload['notes'] ) && is_array( $payload['notes'] ) ) {
			$payload['notes'] = wi_agent_filter_clarify_notes( $payload['notes'] );
		}
		return $payload;
	}

	/**
	 * Host-readable Codable-style card before generate (#A1231 P4b).
	 *
	 * @param array  $create_args    wi_create_webinar args.
	 * @param array  $audience_brief Sanitized brief.
	 * @param string $title          Webinar title.
	 * @return array|null
	 */
	private static function build_understanding_card( $create_args, $audience_brief, $title ) {
		if ( ! is_array( $audience_brief ) || empty( $audience_brief['pain'] ) ) {
			return null;
		}
		$type      = ( isset( $create_args['type'] ) && 'evergreen' === $create_args['type'] ) ? 'evergreen' : 'live';
		$reminders = isset( $create_args['reminders'] ) ? max( 0, min( 5, (int) $create_args['reminders'] ) ) : 0;
		if ( $reminders < 1 && ! empty( $create_args['reminder_frame'] ) && is_array( $create_args['reminder_frame'] ) ) {
			$reminders = count( $create_args['reminder_frame']['offsets'] );
		}
		if ( $reminders < 1 && 'live' === $type ) {
			$reminders = 5;
		}

		$audience_lines = array();
		$audience_lines[] = sprintf(
			/* translators: %s: pain point sentence */
			__( 'Who: %s', 'webinar-ignition' ),
			$audience_brief['pain']
		);
		if ( ! empty( $audience_brief['scenes'] ) && is_array( $audience_brief['scenes'] ) ) {
			$wi_scene_n = 0;
			foreach ( $audience_brief['scenes'] as $scene ) {
				if ( ! is_string( $scene ) || '' === $scene ) {
					continue;
				}
				$wi_scene_n++;
				if ( $wi_scene_n > 2 ) {
					break;
				}
				$audience_lines[] = sprintf(
					/* translators: 1: scene number, 2: scene text */
					__( 'Scene %1$d: %2$s', 'webinar-ignition' ),
					$wi_scene_n,
					$scene
				);
			}
		}
		if ( ! empty( $audience_brief['language'] ) ) {
			$wi_language_line = is_array( $audience_brief['language'] )
				? implode( ', ', array_map( 'strval', $audience_brief['language'] ) )
				: (string) $audience_brief['language'];
			if ( '' !== trim( $wi_language_line ) ) {
				$audience_lines[] = sprintf(
					/* translators: %s: audience phrases */
					__( 'Their words: %s', 'webinar-ignition' ),
					sanitize_text_field( $wi_language_line )
				);
			}
		}

		$content_lines = array();
		if ( ! empty( $audience_brief['desire'] ) ) {
			$content_lines[] = sprintf(
				/* translators: %s: desired outcome */
				__( 'Promise: %s', 'webinar-ignition' ),
				$audience_brief['desire']
			);
		}
		if ( ! empty( $audience_brief['aha_tips'] ) && is_array( $audience_brief['aha_tips'] ) ) {
			$tips = array_filter( array_map( 'strval', $audience_brief['aha_tips'] ) );
			if ( ! empty( $tips ) ) {
				$content_lines[] = sprintf(
					/* translators: %s: comma-separated micro-tips */
					__( 'Reminder mails: preparation tips: %s', 'webinar-ignition' ),
					implode( '; ', array_slice( $tips, 0, 2 ) )
				);
			}
		}
		$content_lines[] = __( 'Each mail gets its own angle; buttons themed to the topic (not generic “Join now”).', 'webinar-ignition' );

		$tech_lines   = array();
		$tech_lines[] = sprintf(
			/* translators: 1: live or evergreen, 2: webinar title */
			__( 'Format: %1$s webinar “%2$s”.', 'webinar-ignition' ),
			$type,
			$title
		);
		if ( $reminders > 0 ) {
			$tech_lines[] = sprintf(
				/* translators: %d: number of reminder emails */
				_n( '%d reminder email enabled.', '%d reminder emails enabled.', $reminders, 'webinar-ignition' ),
				$reminders
			);
		}
		if ( ! empty( $create_args['reminder_frame'] ) ) {
			$frame_label = self::reminder_frame_label( $create_args['reminder_frame'] );
			if ( '' !== $frame_label ) {
				$tech_lines[] = sprintf(
					/* translators: %s: reminder schedule label */
					__( 'Reminder timing: %s', 'webinar-ignition' ),
					$frame_label
				);
			}
		}
		if ( ! empty( $create_args['video'] ) ) {
			$tech_lines[] = sprintf(
				/* translators: %s: video integration slug */
				__( 'Live video: %s.', 'webinar-ignition' ),
				sanitize_key( (string) $create_args['video'] )
			);
		}
		if ( ! empty( $create_args['start_offset_days'] ) && (int) $create_args['start_offset_days'] > 0 ) {
			$tech_lines[] = sprintf(
				/* translators: %d: days until webinar start */
				__( 'Starts in %d day(s).', 'webinar-ignition' ),
				(int) $create_args['start_offset_days']
			);
		}
		$tech_lines[] = __( 'Conversion journey copy: on.', 'webinar-ignition' );

		return array(
			'intro'    => sprintf(
				/* translators: %s: webinar title */
				__( 'Before we generate: this is what we understood about "%s".', 'webinar-ignition' ),
				$title
			),
			'sections' => array(
				array(
					'id'      => 'audience',
					'heading' => __( 'Your audience', 'webinar-ignition' ),
					'lines'   => $audience_lines,
				),
				array(
					'id'      => 'content',
					'heading' => __( 'Content & journey', 'webinar-ignition' ),
					'lines'   => $content_lines,
				),
				array(
					'id'      => 'technical',
					'heading' => __( 'Technical setup', 'webinar-ignition' ),
					'lines'   => $tech_lines,
				),
			),
		);
	}

	/**
	 * Host-readable 3-line audience profile summary from an AI-generated audience_brief
	 * (#A1230 P4a) — pain, scene, and audience language, in the brief's own language.
	 *
	 * @param array|null $audience_brief Brief from WI_AI_Generator (pain/desire/language/scenes/...).
	 * @param string     $language       Detected content locale (e.g. de_DE), used only to pick label language.
	 * @return string Empty string if no usable brief.
	 */
	private static function build_audience_profile_summary( $audience_brief, $language = '' ) {
		if ( ! is_array( $audience_brief ) || empty( $audience_brief['pain'] ) ) {
			return '';
		}
		$is_de  = ( 0 === strpos( (string) $language, 'de' ) );
		$labels = $is_de
			? array( 'Schmerzpunkt', 'Szene', 'Sprache der Zielgruppe' )
			: array( 'Pain point', 'Scene', 'Audience language' );

		$lines   = array();
		$lines[] = $labels[0] . ': ' . sanitize_text_field( (string) $audience_brief['pain'] );
		if ( ! empty( $audience_brief['scenes'] ) && is_array( $audience_brief['scenes'] ) ) {
			$scene = reset( $audience_brief['scenes'] );
			if ( is_string( $scene ) && '' !== $scene ) {
				$lines[] = $labels[1] . ': ' . sanitize_text_field( $scene );
			}
		}
		if ( ! empty( $audience_brief['language'] ) && is_string( $audience_brief['language'] ) ) {
			$lines[] = $labels[2] . ': ' . sanitize_text_field( $audience_brief['language'] );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Journey-copy text fields the agent may update (#A1135).
	 *
	 * @return string[]
	 */
	public static function journey_copy_text_keys() {
		$keys = array(
			'webinarURLName2',
			'webinar_host',
			// Prüfer-Fund MITTEL (2026-10-15): lp_sales_copy is a RICH-TEXT field (wpeditor in
			// tab3), it moved to journey_copy_html_keys() so a write goes through wp_kses_post
			// instead of sanitize_text_field() stripping its tags. Left here would silently
			// destroy the host's formatted sales copy.
			'lp_host_info',
			'lp_offer_description',
			// #0h: the thank-you headline/sub-headline are finished text too, but were in no
			// allowlist at all — so neither the title sync nor an explicit "fix the thank-you
			// page" request could ever reach them, and a renamed webinar kept the old promise
			// on the page the host sees right after signing up.
			'ty_ticket_headline',
			'ty_ticket_subheadline',
			'webinar_desc',
			'email_signup_sbj',
			'email_signup_heading',
			'email_signup_preview',
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$keys[] = 'email_notiff_sbj_' . $i;
			$keys[] = 'email_notiff_' . $i . '_heading';
			$keys[] = 'email_notiff_' . $i . '_preview';
		}
		return $keys;
	}

	/**
	 * Journey-copy text fields that must survive as REAL paragraphs (F2, Tobias 2026-09-13).
	 *
	 * These fields are long, multi-part copy. The generic `sanitize_text_field()` collapses every
	 * whitespace run to a single space, so a blank line between paragraphs was destroyed on every
	 * write — and `WebinarignitionManager::webinarignition_trimObject()` destroyed it again on
	 * every read (measured 13.09.2026: `webinar_desc` came back with 0 line breaks even though the
	 * stored option held `\n\n`). Writers use `sanitize_paragraph_text()` for these keys; the read
	 * path in the Manager has the matching key list.
	 *
	 * @return string[]
	 */
	public static function journey_copy_multiline_keys() {
		return array( 'webinar_desc' );
	}

	/**
	 * Keep real paragraphs in a long text field: strip tags, keep `\n`, cap at one blank line.
	 *
	 * Deliberately NOT `sanitize_text_field()` — that is the measured cause of the missing
	 * paragraphs. `sanitize_textarea_field()` is WordPress' own plain-textarea sanitizer: it
	 * removes tags and invalid UTF-8 while KEEPING line breaks.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_paragraph_text( $value ) {
		$value = str_replace( array( "\r\n", "\r" ), "\n", (string) $value );
		$value = function_exists( 'sanitize_textarea_field' ) ? sanitize_textarea_field( $value ) : wp_strip_all_tags( $value );
		// Collapse 3+ blank lines to at most one empty line, and trim each line (no trailing
		// spaces around a break) — the same shape the read path applies.
		$value = preg_replace( '/ *\n */', "\n", (string) $value );
		$value = preg_replace( '/\n{3,}/', "\n\n", (string) $value );
		return trim( (string) $value );
	}

	/**
	 * Journey-copy HTML fields (#A1135).
	 *
	 * @return string[]
	 */
	public static function journey_copy_html_keys() {
		$keys = array( 'cd_headline', 'lp_main_headline', 'lp_sales_copy', 'email_signup_body' );
		for ( $i = 1; $i <= 5; $i++ ) {
			$keys[] = 'email_notiff_body_' . $i;
		}
		return $keys;
	}

	/**
	 * Count case-insensitive substring occurrences.
	 *
	 * @param string $haystack Haystack.
	 * @param string $needle   Needle.
	 * @return int
	 */
	private static function substr_count_insensitive( $haystack, $needle ) {
		$haystack = (string) $haystack;
		$needle   = (string) $needle;
		if ( '' === $needle || '' === $haystack ) {
			return 0;
		}
		if ( function_exists( 'mb_stripos' ) ) {
			$count = 0;
			$off   = 0;
			$len   = mb_strlen( $needle, 'UTF-8' );
			while ( false !== mb_stripos( $haystack, $needle, $off, 'UTF-8' ) ) {
				$count++;
				$pos = mb_stripos( $haystack, $needle, $off, 'UTF-8' );
				$off = $pos + max( 1, $len );
			}
			return $count;
		}
		return substr_count( strtolower( $haystack ), strtolower( $needle ) );
	}

	/**
	 * Human label for a journey copy field key (#A1235).
	 *
	 * @param string $key Campaign field key.
	 * @return string
	 */
	private static function journey_copy_field_label( $key ) {
		$labels = array(
			'webinarURLName2'       => __( 'Webinar title', 'webinar-ignition' ),
			'webinar_host'          => __( 'Host name', 'webinar-ignition' ),
			'webinar_desc'          => __( 'Registration description', 'webinar-ignition' ),
			'lp_sales_copy'         => __( 'Landing sales copy', 'webinar-ignition' ),
			'lp_host_info'          => __( 'Host info block', 'webinar-ignition' ),
			'lp_offer_description'  => __( 'Offer description', 'webinar-ignition' ),
			'lp_main_headline'      => __( 'Landing headline', 'webinar-ignition' ),
			'cd_headline'           => __( 'Countdown headline', 'webinar-ignition' ),
			'email_signup_sbj'      => __( 'Confirmation subject', 'webinar-ignition' ),
			'email_signup_body'     => __( 'Confirmation body', 'webinar-ignition' ),
			'email_signup_heading'  => __( 'Confirmation heading', 'webinar-ignition' ),
			'email_signup_preview'  => __( 'Confirmation preview', 'webinar-ignition' ),
		);
		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}
		if ( preg_match( '/^email_notiff_sbj_(\d+)$/', $key, $m ) ) {
			return sprintf(
				/* translators: %d: reminder slot number */
				__( 'Reminder %d subject', 'webinar-ignition' ),
				(int) $m[1]
			);
		}
		if ( preg_match( '/^email_notiff_body_(\d+)$/', $key, $m ) ) {
			return sprintf(
				/* translators: %d: reminder slot number */
				__( 'Reminder %d body', 'webinar-ignition' ),
				(int) $m[1]
			);
		}
		if ( preg_match( '/^email_notiff_(\d+)_(heading|preview)$/', $key, $m ) ) {
			return sprintf(
				/* translators: 1: reminder slot number, 2: heading or preview */
				__( 'Reminder %1$d %2$s', 'webinar-ignition' ),
				(int) $m[1],
				'heading' === $m[2] ? __( 'heading', 'webinar-ignition' ) : __( 'preview', 'webinar-ignition' )
			);
		}
		return $key;
	}

	/**
	 * The ONE content-unit register (#THEMA-inhalte-einzeln-generieren, Tobias 2026-09-12).
	 *
	 * "Inhalte einzeln generieren": the journey content is split into single, addressable units.
	 * A unit is exactly ONE field (or one visible page block) the host can have generated or
	 * re-generated on its own — "nur den Titel", "nur den Betreff der Bestätigungsmail".
	 *
	 * EINE QUELLE, KEINE ZWEITE LISTE: which keys exist, whether a unit is text or html, and the
	 * human label all come from journey_copy_text_keys() / journey_copy_html_keys() /
	 * journey_copy_field_label(). Only the SURFACE grouping (registration|thankyou|email) and the
	 * unit names are defined here. A field key that is in none of the journey lists is skipped
	 * (drift guard), so this register can never point at a field the write path does not allow.
	 *
	 * `kind` is one of:
	 * - text       — plain journey text field (written by the field/write path).
	 * - html       — journey HTML field (written by the field/write path).
	 * - page_block — a visible block on the registration/thank-you page, changed by anchor through
	 *                the text_draft path (no campaign DB key).
	 *
	 * @return array<string,array{surface:string,key:string,kind:string,label:string}> unit-id => unit.
	 */
	public static function content_units() {
		$text = array_flip( self::journey_copy_text_keys() );
		$html = array_flip( self::journey_copy_html_keys() );
		$units = array();

		// Registration page — one explicit unit name per field key.
		$registration = array(
			'title'              => 'webinarURLName2',
			'headline'           => 'lp_main_headline',
			'description'        => 'webinar_desc',
			'sales_copy'         => 'lp_sales_copy',
			'host_info'          => 'lp_host_info',
			'offer_description'  => 'lp_offer_description',
			'countdown_headline' => 'cd_headline',
		);
		foreach ( $registration as $name => $key ) {
			$kind = isset( $html[ $key ] ) ? 'html' : ( isset( $text[ $key ] ) ? 'text' : '' );
			if ( '' === $kind ) {
				continue;
			}
			$units[ 'registration.' . $name ] = array(
				'surface' => 'registration',
				'key'     => $key,
				'kind'    => $kind,
				'label'   => self::content_unit_label( $key ),
			);
		}
		$units['registration.block'] = array(
			'surface' => 'registration',
			'key'     => '',
			'kind'    => 'page_block',
			'label'   => __( 'Visible block on the registration page', 'webinar-ignition' ),
		);

		// Thank-you page.
		$thankyou = array(
			'headline'    => 'ty_ticket_headline',
			'subheadline' => 'ty_ticket_subheadline',
		);
		foreach ( $thankyou as $name => $key ) {
			$kind = isset( $html[ $key ] ) ? 'html' : ( isset( $text[ $key ] ) ? 'text' : '' );
			if ( '' === $kind ) {
				continue;
			}
			$units[ 'thankyou.' . $name ] = array(
				'surface' => 'thankyou',
				'key'     => $key,
				'kind'    => $kind,
				'label'   => self::content_unit_label( $key ),
			);
		}
		$units['thankyou.block'] = array(
			'surface' => 'thankyou',
			'key'     => '',
			'kind'    => 'page_block',
			'label'   => __( 'Visible block on the thank-you page', 'webinar-ignition' ),
		);

		// Emails — generated from the journey key lists (no second key list to drift).
		$email_slots = array(
			'signup' => array(
				'subject' => 'email_signup_sbj',
				'heading' => 'email_signup_heading',
				'preview' => 'email_signup_preview',
				'body'    => 'email_signup_body',
			),
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			$email_slots[ (string) $i ] = array(
				'subject' => 'email_notiff_sbj_' . $i,
				'heading' => 'email_notiff_' . $i . '_heading',
				'preview' => 'email_notiff_' . $i . '_preview',
				'body'    => 'email_notiff_body_' . $i,
			);
		}
		foreach ( $email_slots as $slot => $fields ) {
			foreach ( $fields as $name => $key ) {
				$kind = isset( $html[ $key ] ) ? 'html' : ( isset( $text[ $key ] ) ? 'text' : '' );
				if ( '' === $kind ) {
					continue;
				}
				$prefix = ( 'signup' === $slot ) ? 'email.signup.' : 'email.reminder' . (int) $slot . '.';
				$units[ $prefix . $name ] = array(
					'surface' => 'email',
					'key'     => $key,
					'kind'    => $kind,
					'label'   => self::content_unit_label( $key ),
				);
			}
		}

		return $units;
	}

	/**
	 * Human label for a content unit (#THEMA-inhalte-einzeln-generieren).
	 *
	 * journey_copy_field_label() is the journey-copy source, but it does not map every journey key
	 * (the two thank-you fields had no entry there and fell back to the raw key). Before a raw key
	 * ever reaches the host/prompt, fall back to the canonical campaign field label table
	 * campaign_field_labels() — one label source, no duplicate strings to drift.
	 *
	 * @param string $key Campaign field key.
	 * @return string Translated label, or the key itself when no source maps it.
	 */
	private static function content_unit_label( $key ) {
		$label = self::journey_copy_field_label( $key );
		if ( $label === (string) $key ) {
			$fallback = self::campaign_field_label( $key );
			if ( '' !== $fallback ) {
				return $fallback;
			}
		}
		return $label;
	}

	/**
	 * Scan journey copy + TY page title for a recurring phrase (#A1235).
	 *
	 * @param object|null $data Campaign object.
	 * @param string      $find Needle.
	 * @return array{total:int,fields:array<int,array{key:string,label:string,count:int}>,ty_page:int}
	 */
	public static function scan_journey_content_occurrences( $data, $find ) {
		$find = trim( (string) $find );
		if ( ! is_object( $data ) || '' === $find ) {
			return array(
				'total'   => 0,
				'fields'  => array(),
				'ty_page' => 0,
			);
		}
		$keys    = array_unique( array_merge( self::journey_copy_text_keys(), self::journey_copy_html_keys() ) );
		$taboo   = self::agent_taboo_field_keys();
		$fields  = array();
		$total   = 0;
		foreach ( $keys as $key ) {
			if ( in_array( $key, $taboo, true ) ) {
				continue;
			}
			if ( ! isset( $data->$key ) || ! is_string( $data->$key ) || '' === trim( $data->$key ) ) {
				continue;
			}
			$count = self::substr_count_insensitive( $data->$key, $find );
			if ( $count < 1 ) {
				continue;
			}
			$fields[] = array(
				'key'   => $key,
				'label' => self::journey_copy_field_label( $key ),
				'count' => $count,
			);
			$total   += $count;
		}
		$ty_count = 0;
		$ty_id    = ! empty( $data->custom_thankyou_page ) ? (int) $data->custom_thankyou_page : 0;
		if ( $ty_id > 0 && 'page' === get_post_type( $ty_id ) ) {
			$post = get_post( $ty_id );
			if ( $post instanceof WP_Post ) {
				$ty_count = self::substr_count_insensitive( $post->post_title, $find );
				if ( $ty_count > 0 ) {
					$total += $ty_count;
				}
			}
		}
		return array(
			'total'   => $total,
			'fields'  => $fields,
			'ty_page' => $ty_count,
		);
	}

	/**
	 * Replace a recurring phrase across journey copy (+ optional TY page title) (#A1235).
	 *
	 * @param object $data         Campaign object (mutated).
	 * @param string $find         Needle.
	 * @param string $replace      Replacement.
	 * @param bool   $sync_ty_page Also replace in linked thank-you page title.
	 * @param string[] $exclude_keys Field keys to skip.
	 * @param bool   $ambiguity_guard true = ein find-Text, der MEHRFACH im selben Feld steht, wird
	 *                                NICHT ersetzt, sondern als 'ambiguous:<key>' gemeldet — nur
	 *                                der Text-Replace des Hosts, wo "genau diese Stelle" gemeint
	 *                                ist. false (Default) = bewährtes Verhalten (alle Fundstellen),
	 *                                damit improve/apply_plan und der Titel-Fragment-Weg unverändert
	 *                                bleiben (Prüfer-Fund MITTEL 2026-10-14: der Riegel saß in der
	 *                                geteilten Funktion und hätte fremde Flüsse still verändert).
	 * @return string[] Changed field labels.
	 */
	public static function apply_journey_content_replace( $data, $find, $replace, $sync_ty_page = true, $exclude_keys = array(), $ambiguity_guard = false ) {
		$find    = trim( (string) $find );
		$replace = trim( (string) $replace );
		if ( ! is_object( $data ) || '' === $find || '' === $replace || $find === $replace ) {
			return array();
		}
		$exclude_keys = array_flip( array_map( 'strval', (array) $exclude_keys ) );
		$keys    = array_unique( array_merge( self::journey_copy_text_keys(), self::journey_copy_html_keys() ) );
		$taboo   = self::agent_taboo_field_keys();
		$changed = array();
		foreach ( $keys as $key ) {
			if ( isset( $exclude_keys[ $key ] ) || in_array( $key, $taboo, true ) ) {
				continue;
			}
			if ( ! isset( $data->$key ) || ! is_string( $data->$key ) || '' === trim( $data->$key ) ) {
				continue;
			}
			if ( false === stripos( $data->$key, $find ) ) {
				continue;
			}
			// #Teilsatz (Tobias 2026-10-14): str_ireplace ersetzt JEDE Fundstelle und schreibt
			// damit das ganze Feld neu — steht der find-Text MEHRFACH im selben Feld, ist nicht
			// bestimmbar, welche Stelle der Host meinte. Gemessener Fall (Michael): ein markierter
			// Teilsatz riss den Rest des Feldes mit.
			// Nur wenn der AUFRUFER diesen Riegel einschaltet ($ambiguity_guard): der Text-Replace
			// des Hosts meint "genau diese Stelle", während improve/apply_plan ausdrücklich
			// "ersetze das überall in den Texten" wollen und weiter ALLE Fundstellen ersetzen
			// (Prüfer-Fund MITTEL 2026-10-14).
			if ( $ambiguity_guard && substr_count( strtolower( $data->$key ), strtolower( $find ) ) > 1 ) {
				$changed[] = 'ambiguous:' . $key;
				continue;
			}
			$data->$key = str_ireplace( $find, $replace, $data->$key );
			$changed[]  = 'content_replace:' . $key;
		}
		// Prüfer-Fund MITTEL (2026-10-14): steht der find-Text mehrdeutig in einem Feld und der
		// Aufrufer hat den Riegel eingeschaltet, darf der Danke-Seiten-Titel NICHT nebenher
		// geschrieben werden — sonst meldet der Aufrufer "Nothing was changed", während die
		// Teilnehmer-Überschrift schon geändert ist (und in keiner Rücklese auftaucht).
		$wi_ambiguity_seen = false;
		foreach ( $changed as $wi_ch_probe ) {
			if ( 0 === strpos( (string) $wi_ch_probe, 'ambiguous:' ) ) {
				$wi_ambiguity_seen = true;
				break;
			}
		}
		if ( $sync_ty_page && ! $wi_ambiguity_seen ) {
			$ty_id = ! empty( $data->custom_thankyou_page ) ? (int) $data->custom_thankyou_page : 0;
			if ( $ty_id > 0 && 'page' === get_post_type( $ty_id ) ) {
				$post = get_post( $ty_id );
				if ( $post instanceof WP_Post && false !== stripos( $post->post_title, $find ) ) {
					wp_update_post(
						array(
							'ID'         => $ty_id,
							'post_title' => str_ireplace( $find, $replace, $post->post_title ),
						)
					);
					$changed[] = 'content_replace:ty_page_title';
				}
			}
		}
		return $changed;
	}

	/**
	 * Replace old webinar title in journey copy when the campaign title changes (#A1232).
	 *
	 * @param object $data      Campaign object (mutated).
	 * @param string $old_title Previous title.
	 * @param string $new_title New title.
	 * @return string[] Changed field labels.
	 */
	private static function sync_title_in_journey_copy( $data, $old_title, $new_title ) {
		$old_title = trim( (string) $old_title );
		$new_title = trim( (string) $new_title );
		if ( ! is_object( $data ) || '' === $old_title || '' === $new_title || $old_title === $new_title ) {
			return array();
		}
		$keys    = array_unique( array_merge( self::journey_copy_text_keys(), self::journey_copy_html_keys() ) );
		$taboo   = self::agent_taboo_field_keys();
		$changed = array();
		foreach ( $keys as $key ) {
			if ( 'webinarURLName2' === $key || in_array( $key, $taboo, true ) ) {
				continue;
			}
			if ( ! isset( $data->$key ) || ! is_string( $data->$key ) || '' === trim( $data->$key ) ) {
				continue;
			}
			if ( false === stripos( $data->$key, $old_title ) ) {
				continue;
			}
			$data->$key = str_ireplace( $old_title, $new_title, $data->$key );
			$changed[]  = 'title_sync:' . $key;
		}
		return $changed;
	}

	/**
	 * Replace a title fragment (e.g. founders → business owners) in journey copy (#A1232).
	 *
	 * @param object $data    Campaign object (mutated).
	 * @param string $find    Needle.
	 * @param string $replace Replacement.
	 * @return string[] Changed field labels.
	 */
	private static function sync_title_fragment_in_journey_copy( $data, $find, $replace ) {
		$changed = self::apply_journey_content_replace( $data, $find, $replace, false, array( 'webinarURLName2' ) );
		$out     = array();
		foreach ( $changed as $label ) {
			$out[] = str_replace( 'content_replace:', 'title_frag_sync:', $label );
		}
		return $out;
	}

	/**
	 * Sync linked WP page titles that embed the webinar title (#A1232).
	 *
	 * @param object $data      Campaign object.
	 * @param string $old_title Previous title.
	 * @param string $new_title New title.
	 * @return string[] Changed labels.
	 */
	private static function sync_title_in_linked_pages( $data, $old_title, $new_title ) {
		$old_title = trim( (string) $old_title );
		$new_title = trim( (string) $new_title );
		if ( ! is_object( $data ) || '' === $old_title || '' === $new_title || $old_title === $new_title ) {
			return array();
		}
		$changed = array();
		$ty_id   = ! empty( $data->custom_thankyou_page ) ? (int) $data->custom_thankyou_page : 0;
		if ( $ty_id > 0 && 'page' === get_post_type( $ty_id ) ) {
			$post = get_post( $ty_id );
			if ( $post instanceof WP_Post && false !== stripos( $post->post_title, $old_title ) ) {
				wp_update_post(
					array(
						'ID'         => $ty_id,
						'post_title' => str_ireplace( $old_title, $new_title, $post->post_title ),
					)
				);
				$changed[] = 'ty_page_title';
			}
		}
		return $changed;
	}

	/**
	 * Fields the agent must never write (#A1135 GDPR + paid taboo).
	 *
	 * @return string[]
	 */
	public static function agent_taboo_field_keys() {
		return array(
			'gdpr_heading',
			'gdpr_tip',
			'gdpr_checkbox',
			'privacy_policy',
			'paid_webinar',
			'stripe',
			'woo_paid',
			'payment_form',
		);
	}

	/**
	 * @param string $lower Lowercased intent.
	 * @return int Days 0–90.
	 */
	private static function extract_start_offset_days( $lower ) {
		if ( preg_match( '/\bin\s+(\d{1,2})\s+days?\b/', $lower, $m ) ) {
			return max( 1, min( 90, (int) $m[1] ) );
		}
		if ( preg_match( '/\b(\d{1,2})\s+days?\s+from\s+now\b/', $lower, $m ) ) {
			return max( 1, min( 90, (int) $m[1] ) );
		}
		return 0;
	}

	/**
	 * The absolute day the host named, read back out of the canonical intent sentence (#E-055).
	 *
	 * #E-054 gave the whole stack a 'start_date' argument and told the model to use it — but
	 * measured on 2026-08-04 there were ZERO places in the plugin that ever wrote
	 * $args['start_date'] (control: 'start_offset_days' had four). The admin chat does not hand
	 * facts through as an object at all; wiCanonicalIntentFromFacts() in assets/wi-agent-admin.js
	 * folds them into one sentence, and that sentence carried the day count but never the day. So
	 * a host who said "8 September 2026" reached the builder with nothing, and the generator's
	 * hardcoded "+2 days" stayed on his registration page, in webinar_event_start_gmt, in the three
	 * reminder mails and in the four invitations he sends to his own list.
	 *
	 * Two spellings on purpose, because the sentence has two shapes: the create branch says it
	 * inline ("starting on 2026-09-08", next to "starting in 14 days" it replaces), the improve
	 * branch says it as its own clause ("Start date 2026-09-08", like "Start time" beside it).
	 * parse_start_date_expression() stays the ONE judge of what is a real calendar day.
	 *
	 * @param string $text Intent text (any case).
	 * @return string "Y-m-d", or '' when the sentence names no readable day.
	 */
	private static function extract_start_date_from_intent( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		if ( ! preg_match( '/\b(?:starting\s+on|start\s+date)\s+(\d{4}-\d{2}-\d{2})\b/i', $text, $m ) ) {
			return '';
		}
		$parsed = self::parse_start_date_expression( $m[1] );
		return ( 'ok' === $parsed['status'] ) ? $parsed['value'] : '';
	}

	/**
	 * Parse a free-text clock-time expression into a canonical "h:i A" value.
	 *
	 * Understands 24h ("15:30", "14.30"), 12h with am/pm ("3:30 pm", "3.30pm", "9 am"),
	 * German "Uhr" phrasing ("15 Uhr", "12 Uhr 30", "12:00 Uhr"), the shorthand "12h" /
	 * "12 h", the fixed phrases "mittags" (noon) / "mitternacht" (midnight), German
	 * "halb X" (half past X-1, e.g. "halb drei" = 2:30), and the German time-of-day
	 * words that disambiguate a bare hour ("morgens"/"vormittags"/"früh" => AM,
	 * "nachmittags"/"abends"/"nachts" => PM).
	 *
	 * #0t (2026-07-28, webinar #222 + guitar webinar): the agent had NO tool for "set
	 * the clock time" at all — apply_start_offset_days() only ever stamped the moment
	 * it happened to run at, while telling the host "I set that". The Eindeutigkeits-
	 * Regel this implements, in priority order: an explicit am/pm wins; hour >= 13 is an
	 * unambiguous 24h reading; hour 0 is always 12:00 AM; hour 12 with no am/pm is always
	 * 12:00 PM; anything else in the 1-11 range with no am/pm and no time-of-day word is
	 * ambiguous — status 'ambiguous' and nothing is written. NEVER guess.
	 *
	 * @param string $raw Raw host/agent text, e.g. "15:30", "3 pm", "halb drei".
	 * @return array{status:string,value:string} status: ok|ambiguous|none. value: "h:i A" when ok.
	 */
	public static function parse_start_time_expression( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return array(
				'status' => 'none',
				'value'  => '',
			);
		}
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $raw, 'UTF-8' ) : strtolower( $raw );

		// Fixed, self-contained German phrases — no numeric ambiguity at all.
		if ( preg_match( '/\bmitternacht\b/u', $text ) ) {
			return array(
				'status' => 'ok',
				'value'  => '12:00 AM',
			);
		}
		if ( preg_match( '/\bmittags\b/u', $text ) ) {
			return array(
				'status' => 'ok',
				'value'  => '12:00 PM',
			);
		}

		$hour     = null;
		$minute   = 0;
		$meridiem = '';
		// "HH:MM" (mit Doppelpunkt/Punkt) oder ein "uhr"-Wort sind eine KONKRETE Zeitangabe,
		// kein nackter Stundenwert wie "9" — die sind als 24h-Lesart eindeutig (Stunde 1-11 = AM).
		$explicit = false;

		// German "halb X" = half past (X-1), e.g. "halb drei" = 2:30, "halb eins" = 12:30.
		$de_number_words = array(
			'eins'  => 1,
			'ein'   => 1,
			'zwei'  => 2,
			'drei'  => 3,
			'vier'  => 4,
			'fünf'  => 5,
			'fuenf' => 5,
			'sechs' => 6,
			'sieben' => 7,
			'acht'  => 8,
			'neun'  => 9,
			'zehn'  => 10,
			'elf'   => 11,
			'zwölf' => 12,
			'zwoelf' => 12,
		);
		if ( preg_match( '/\bhalb\s+(\d{1,2}|' . implode( '|', array_keys( $de_number_words ) ) . ')\b/u', $text, $m ) ) {
			$target = is_numeric( $m[1] ) ? (int) $m[1] : $de_number_words[ $m[1] ];
			if ( $target >= 1 && $target <= 12 ) {
				$hour   = ( 1 === $target ) ? 12 : $target - 1;
				$minute = 30;
			}
		}

		if ( null === $hour ) {
			if ( preg_match( '/(\d{1,2})[:.](\d{2})\s*(am|pm|uhr)?/u', $text, $m ) ) {
				// "15:30", "14.30", "9:05", "3:30 pm", "3.30pm", "12:00 uhr".
				$hour     = (int) $m[1];
				$minute   = (int) $m[2];
				$explicit = true;
				if ( isset( $m[3] ) && ( 'am' === $m[3] || 'pm' === $m[3] ) ) {
					$meridiem = strtoupper( $m[3] );
				}
			} elseif ( preg_match( '/\b(\d{1,2})\s*(am|pm)\b/u', $text, $m ) ) {
				// "3 pm", "3pm", "9 am".
				$hour     = (int) $m[1];
				$meridiem = strtoupper( $m[2] );
			} elseif ( preg_match( '/\b(\d{1,2})\s*uhr\s*(\d{1,2})?\b/u', $text, $m ) ) {
				// "15 uhr", "12 uhr 30". "uhr" ist ein 24h-Marker — eindeutig.
				$hour     = (int) $m[1];
				$minute   = ( isset( $m[2] ) && '' !== $m[2] ) ? (int) $m[2] : 0;
				$explicit = true;
			} elseif ( preg_match( '/\b(\d{1,2})\s*h\b/u', $text, $m ) ) {
				// "12h", "12 h".
				$hour = (int) $m[1];
			} elseif ( preg_match( '/\b(\d{1,2})\b/u', $text, $m ) ) {
				// A bare number anywhere in the text (alone, or alongside a time-of-day word
				// like "morgens" — handled below). Ambiguous unless disambiguated further down.
				$hour = (int) $m[1];
			}
		}

		if ( null === $hour || $hour > 23 || $minute > 59 ) {
			return array(
				'status' => 'none',
				'value'  => '',
			);
		}

		if ( '' === $meridiem ) {
			if ( preg_match( '/\b(?:morgens|vormittags|fr(?:ü|ue)h)\b/u', $text ) ) {
				$meridiem = 'AM';
			} elseif ( preg_match( '/\b(?:nachmittags|abends|nachts)\b/u', $text ) ) {
				$meridiem = 'PM';
			}
		}

		if ( $hour >= 13 ) {
			// Unambiguous 24h reading — always PM in 12h display, regardless of any (nonsensical
			// for this range) am/pm text that might also be present.
			return array(
				'status' => 'ok',
				'value'  => sprintf( '%02d:%02d PM', $hour - 12, $minute ),
			);
		}
		if ( 0 === $hour ) {
			return array(
				'status' => 'ok',
				'value'  => sprintf( '12:%02d AM', $minute ),
			);
		}
		if ( '' !== $meridiem ) {
			return array(
				'status' => 'ok',
				'value'  => sprintf( '%02d:%02d %s', $hour, $minute, $meridiem ),
			);
		}
		if ( 12 === $hour ) {
			return array(
				'status' => 'ok',
				'value'  => sprintf( '12:%02d PM', $minute ),
			);
		}
		// "10:00" oder "10 uhr" sind EINDEUTIG (24h-Lesart: Stunde 1-11 = AM) — nur ein nackter
		// Stundenwert ohne Minuten und ohne am/pm ("9") bleibt mehrdeutig und wird erfragt.
		if ( $explicit ) {
			return array(
				'status' => 'ok',
				'value'  => sprintf( '%02d:%02d AM', $hour, $minute ),
			);
		}

		// Hour 1-11, no am/pm, no time-of-day word — do not guess.
		return array(
			'status' => 'ambiguous',
			'value'  => '',
		);
	}

	/**
	 * Parse an absolute start date into a canonical "Y-m-d" value.
	 *
	 * #E-054 (2026-08-04, campaign 288): there was no way to hand a DATE through this stack at
	 * all — only start_offset_days ("in N days"), so the model itself had to turn "8 September
	 * 2026" into the number 35. When it did not, NOTHING happened and the generator's hardcoded
	 * "+2 days" stayed standing: the host got a webinar two days from now, and that wrong day
	 * travelled on into webinar_event_start_gmt, the three reminder mails and the four
	 * invitation emails he sends to his own list in his own name.
	 *
	 * Two readings, both unambiguous: ISO YYYY-MM-DD, and a spelled-out month in German or
	 * English (see parse_start_date_month_name()). Everything else that is not empty comes back
	 * 'ambiguous' so the chat ASKS — the same rule parse_start_time_expression() follows for a
	 * bare hour. Never guess a date.
	 *
	 * @param string $raw Raw date text, e.g. "2026-09-08" or "8. September 2026".
	 * @return array{status:string,value:string} status: ok|ambiguous|none. value: "Y-m-d" when ok.
	 */
	public static function parse_start_date_expression( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return array(
				'status' => 'none',
				'value'  => '',
			);
		}
		$ambiguous = array(
			'status' => 'ambiguous',
			'value'  => '',
		);
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
			return self::parse_start_date_month_name( $raw );
		}
		$year = (int) $m[1];
		if ( $year < 2000 || $year > 2100 ) {
			return $ambiguous;
		}
		$dt = DateTime::createFromFormat( '!Y-m-d', $raw, new DateTimeZone( 'UTC' ) );
		if ( ! $dt ) {
			return $ambiguous;
		}
		// createFromFormat happily rolls "2026-02-31" over into March and reports it as a
		// warning, not an error — so a rolled-over day must be rejected here, or a typo would
		// silently become a real (wrong) webinar date.
		$errors = DateTime::getLastErrors();
		if ( is_array( $errors ) && ( ! empty( $errors['warning_count'] ) || ! empty( $errors['error_count'] ) ) ) {
			return $ambiguous;
		}
		return array(
			'status' => 'ok',
			'value'  => $dt->format( 'Y-m-d' ),
		);
	}

	/**
	 * Second reading for a spelled-out month: "8. September 2026", "September 8, 2026", "8 Sep 2026".
	 *
	 * #E-056: parse_start_date_expression() understood ISO and nothing else, and measured on
	 * staging every HUMAN spelling of the same day came back 'ambiguous' — so the value the model
	 * wrote was thrown away and the generator's hardcoded "+2 days" stayed standing. A host who
	 * ordered "8. September 2026" got a webinar two days from now, and that wrong day travelled on
	 * into his registration page, webinar_event_start_gmt, the three reminder mails and the four
	 * invitations he sends to his own list in his own name.
	 *
	 * A month NAME is the only reason this is allowed to resolve at all: German and English agree
	 * on every month number, so "September" is the 9th in both and there is nothing to guess.
	 *
	 * Deliberately still 'ambiguous', because these cannot be read without guessing:
	 *   - the purely numeric spellings — "8.9.2026" is 8 September in Germany and 9 August in the
	 *     US, and no code can know which one the host meant;
	 *   - a missing year ("8. September") — "this year or next" is a decision, not a reading;
	 *   - a word that is not a month, an impossible day ("31. Februar"), a year outside 2000-2100.
	 *
	 * @param string $raw Trimmed raw date text.
	 * @return array{status:string,value:string} status: ok|ambiguous. value: "Y-m-d" when ok.
	 */
	private static function parse_start_date_month_name( $raw ) {
		$ambiguous = array(
			'status' => 'ambiguous',
			'value'  => '',
		);
		// Day first ("8. September 2026", "8.September 2026", "8 Sep 2026", "8. Sept. 2026") or
		// month first ("September 8, 2026", "Sept 8 2026"). The month group is letters only, which
		// is what keeps "08.09.2026" and "8/9/2026" out of both patterns.
		if ( preg_match( '/^(\d{1,2})\.?\s*(\p{L}+)\.?\s*,?\s*(\d{4})$/u', $raw, $m ) ) {
			$day   = (int) $m[1];
			$word  = $m[2];
			$year  = (int) $m[3];
		} elseif ( preg_match( '/^(\p{L}+)\.?\s*(\d{1,2})\.?\s*,?\s*(\d{4})$/u', $raw, $m ) ) {
			$word = $m[1];
			$day  = (int) $m[2];
			$year = (int) $m[3];
		} else {
			return $ambiguous;
		}
		$month = self::month_number_from_name( $word );
		if ( $month < 1 ) {
			return $ambiguous;
		}
		// Same year window and same "a typo must never become a real webinar date" rule the ISO
		// branch above applies; checkdate() rejects the roll-over cases directly.
		if ( $year < 2000 || $year > 2100 || ! checkdate( $month, $day, $year ) ) {
			return $ambiguous;
		}
		return array(
			'status' => 'ok',
			'value'  => sprintf( '%04d-%02d-%02d', $year, $month, $day ),
		);
	}

	/**
	 * Month number for a German or English month name or its usual abbreviation, 0 when unknown.
	 *
	 * These are wire tokens, not user-facing copy: they are what a host or a model TYPES, so they
	 * are matched literally and are deliberately NOT translatable. Both languages map to the same
	 * numbers, so there is no collision to resolve.
	 *
	 * @param string $word Single word, any case.
	 * @return int 1-12, or 0 when the word is not a month.
	 */
	private static function month_number_from_name( $word ) {
		$word   = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $word, 'UTF-8' ) : strtolower( (string) $word );
		$months = array(
			'januar'    => 1,
			'january'   => 1,
			'jan'       => 1,
			'februar'   => 2,
			'february'  => 2,
			'feb'       => 2,
			'märz'      => 3,
			'maerz'     => 3,
			'march'     => 3,
			'mär'       => 3,
			'mar'       => 3,
			'mrz'       => 3,
			'april'     => 4,
			'apr'       => 4,
			'mai'       => 5,
			'may'       => 5,
			'juni'      => 6,
			'june'      => 6,
			'jun'       => 6,
			'juli'      => 7,
			'july'      => 7,
			'jul'       => 7,
			'august'    => 8,
			'aug'       => 8,
			'september' => 9,
			'sept'      => 9,
			'sep'       => 9,
			'oktober'   => 10,
			'october'   => 10,
			'okt'       => 10,
			'oct'       => 10,
			'november'  => 11,
			'nov'       => 11,
			'dezember'  => 12,
			'december'  => 12,
			'dez'       => 12,
			'dec'       => 12,
		);
		return isset( $months[ $word ] ) ? (int) $months[ $word ] : 0;
	}

	/**
	 * The stored start date, spelled out (#E-054 point 3).
	 *
	 * start_date_written hands the raw stored value back and the campaign stores it US-style
	 * as "m-d-Y" — a format that has already been read once as "June 8" when it said the 6th
	 * of August. The spelled-out twin next to it makes a wrong day visible at a glance, to the
	 * model and to the host. The raw field stays exactly as it was.
	 *
	 * @param object $webinar Campaign.
	 * @return string e.g. "September 8, 2026", or '' when no plausible date is stored.
	 */
	public static function start_date_written_human( $webinar ) {
		if ( ! is_object( $webinar ) || empty( $webinar->webinar_date ) ) {
			return '';
		}
		$raw = trim( (string) $webinar->webinar_date );
		$dt  = DateTime::createFromFormat( '!m-d-Y', $raw, new DateTimeZone( 'UTC' ) );
		if ( ! $dt ) {
			return '';
		}
		// #E-055: the same roll-over guard parse_start_date_expression() has. Without it a stored
		// "13-45-2026" came back spelled out as "February 14, 2027" and "00-00-0000" as
		// "November 30, -0001" — an invented day read aloud to the host as if it were his. No such
		// value was found among the 202 campaigns on staging (146 valid, 51 AUTO, 5 empty), so this
		// is a guard, not a repair: when the stored value is not a real day, say nothing.
		$errors = DateTime::getLastErrors();
		if ( is_array( $errors ) && ( ! empty( $errors['warning_count'] ) || ! empty( $errors['error_count'] ) ) ) {
			return '';
		}
		if ( function_exists( 'wp_date' ) ) {
			// Formatted in UTC on purpose: the value is a bare calendar day, so shifting it into
			// any other zone could move it by one — the very bug this whole entry is about.
			$human = wp_date( 'F j, Y', $dt->getTimestamp(), new DateTimeZone( 'UTC' ) );
			if ( ! empty( $human ) ) {
				return (string) $human;
			}
		}
		return $dt->format( 'F j, Y' );
	}

	/**
	 * Whether a campaign already carries a plausible "h:i A" / "H:i" start time, so
	 * apply_start_offset_days() knows it must NOT overwrite it with a neutral default
	 * when no (valid) new start_time was given (#0t).
	 *
	 * @param object $webinar Campaign.
	 * @return bool
	 */
	private static function has_plausible_start_time( $webinar ) {
		if ( ! is_object( $webinar ) || empty( $webinar->webinar_start_time ) ) {
			return false;
		}
		return (bool) preg_match( '/^\d{1,2}:\d{2}(\s*[AaPp][Mm])?$/', trim( (string) $webinar->webinar_start_time ) );
	}

	/**
	 * Validate an agent-supplied IANA timezone id (#0t start_timezone arg). Invalid
	 * values are ignored rather than guessed or coerced.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Valid IANA id, or '' when not recognised.
	 */
	public static function sanitize_agent_timezone_arg( $raw ) {
		$tz = trim( (string) $raw );
		if ( '' === $tz ) {
			return '';
		}
		static $wi_valid_tz_ids = null;
		if ( null === $wi_valid_tz_ids ) {
			$wi_valid_tz_ids = timezone_identifiers_list();
		}
		if ( in_array( $tz, $wi_valid_tz_ids, true ) ) {
			return $tz;
		}
		// WAS DER GASTGEBER SIEHT, MUSS ER ZURUECKTIPPEN DUERFEN (Tobias 2026-08-05, Befund 6).
		//
		// Gespeichert steht "Europe/Berlin", angezeigt wird "Berlin" — mit Bearbeiten-Stift daneben.
		// Wer den Stift benutzt, tippt genau das, was dort steht, und bis eben fiel das hier still
		// durch: kein Treffer in der Liste, Rueckgabe '', Zeitzone unveraendert, kein Wort dazu.
		//
		// Aufgeloest wird nur, was EINDEUTIG ist — kein Raten:
		//   - Gross-/Kleinschreibung und Leerzeichen statt Unterstrich ("europe/berlin", "New York")
		//   - der blosse Ortsname, aber nur wenn er in der ganzen Liste genau EINMAL vorkommt
		//
		// Kuerzel (CET, MEZ) und Versaetze (UTC+2) werden bewusst NICHT aufgeloest: sie benennen
		// keinen Ort und damit keine Sommerzeit-Regel. Welche Stadt aus "CET" wird, entscheidet die
		// Uhrzeit auf der Anmeldeseite — das ist eine Entscheidung, keine Umrechnung. Sie kommen
		// weiterhin als '' zurueck; der Aufrufer sagt es jetzt aber laut, statt zu schweigen
		// (siehe enrich_steps_schedule_from_intent()).
		$needle    = strtolower( str_replace( ' ', '_', $tz ) );
		$bare_city = ( false === strpos( $needle, '/' ) );
		$city      = '';
		$city_n    = 0;
		foreach ( $wi_valid_tz_ids as $id ) {
			$id_l = strtolower( $id );
			if ( $id_l === $needle ) {
				return $id;
			}
			if ( $bare_city ) {
				$pos  = strrpos( $id_l, '/' );
				$last = ( false === $pos ) ? $id_l : substr( $id_l, $pos + 1 );
				if ( $last === $needle ) {
					$city = $id;
					$city_n++;
				}
			}
		}
		return ( 1 === $city_n ) ? $city : '';
	}

	/**
	 * Sanitize a PHP date/time format string (the webinar's date_format / time_format fields).
	 * No injection risk — it only ever lands in date()/wp_date() — but a whitelist keeps junk and
	 * overlong strings out of the stored campaign field.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Clean format, or '' when invalid.
	 */
	public static function sanitize_php_date_format( $raw ) {
		$format = trim( (string) $raw );
		if ( '' === $format || strlen( $format ) > 60 ) {
			return '';
		}
		// Permissiv, aber sauber: nur druckbare ASCII (Format-Buchstaben + Interpunktion).
		// Kein Control-/Non-ASCII-Zeichen — es landet nur in date()/wp_date(), kein Injection-Weg.
		if ( preg_match( '/[^\x20-\x7E]/', $format ) ) {
			return '';
		}
		// Jeder Alphabet-Buchstabe muss ein gueltiger date()/wp_date()-Token sein, damit ein
		// "kreativer" Agent-Wert nicht spaeter still falsch rendert. '\' + Zeichen bleibt als
		// escaptes Literal erlaubt. Spitze Klammern sind kein Datei-Teil eines Datumsformats und
		// werden zusaetzlich abgelehnt (sonst waere "F j, Y <script>" durchgekommen — s/c/r/i/p/t
		// sind naemlich selbst alle gueltige Tokens).
		$valid_tokens = 'dDjlNSwzWFmMntLoYyaABgGhHisuveIOPpTZcrU';
		$length       = strlen( $format );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $format[ $i ];
			if ( '\\' === $char ) {
				$i++; // Escaptes Literal: das folgende Zeichen wird nicht als Token geprueft.
				continue;
			}
			if ( '<' === $char || '>' === $char ) {
				return '';
			}
			if ( preg_match( '/[A-Za-z]/', $char ) && false === strpos( $valid_tokens, $char ) ) {
				return '';
			}
		}
		return $format;
	}

	/**
	 * Validate an agent-supplied WEBINAR language arg (facts.language from the chat panel,
	 * or an explicit "switch the language to X" edit). This is the language the PARTICIPANTS
	 * see on registration/thank-you/live-room and read in the mails — never the language the
	 * agent talks to the host, and never the site/admin locale. Kept deliberately narrow (never
	 * guess): accepts an ISO 639-1/639-2 code with optional region ("de", "es_ES", "pt-BR") or
	 * one of the exact language names the facts-panel language-switcher offers. Anything else
	 * returns '' so the caller writes nothing rather than a wrong guess.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Locale-shaped code ("de", "es_ES", …), or '' when not recognised.
	 */
	public static function sanitize_agent_language_arg( $raw ) {
		$lang = trim( (string) $raw );
		if ( '' === $lang ) {
			return '';
		}
		// DIE NAMENSTABELLE ZUERST (Tobias 2026-08-05, Befund 3 Nebenfund).
		//
		// Sie stand bis eben UNTER der Code-Regex, und die Regex frisst jeden vier- bis
		// sechsbuchstabigen Namen, bevor die Tabelle je erreicht wird: "German" wurde zu 'ger_MAN',
		// "french" zu 'fre_NCH', "dutch" zu 'dut_CH'. Ausgerechnet "Spanish" kam durch — es ist zu
		// lang fuer die Regex — und steht deshalb als Beispiel in der Feldbeschreibung, wo es den
		// Fehler verdeckt hat. Kein Schluessel dieser Tabelle sieht aus wie ein Sprachcode, also
		// nimmt ihr Vorrang der Regex nichts weg.
		//
		// Seit 2026-09-29 liegt die Tabelle in agent_language_name_map() — EINE Quelle für beide
		// Wege: hier (ausdrücklich genannter Sprachwert) und in
		// detect_campaign_language_in_text() (Sprache im Satz). Zwei Kopien würden auseinanderlaufen,
		// sobald eine Sprache dazukommt.
		$name_map = self::agent_language_name_map();
		$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $lang, 'UTF-8' ) : strtolower( $lang );
		if ( isset( $name_map[ $key ] ) ) {
			return self::agent_language_arg_with_region( $name_map[ $key ] );
		}
		if ( preg_match( '/^([a-zA-Z]{2,3})[-_]?([a-zA-Z]{2,3})?$/', $lang, $m ) ) {
			$code = strtolower( $m[1] );
			if ( ! empty( $m[2] ) ) {
				$code .= '_' . strtoupper( $m[2] );
				return $code;
			}
			return self::agent_language_arg_with_region( $code );
		}
		return '';
	}

	/**
	 * Die eine Sprach-Namenstabelle: Menschennamen → Sprach-Slug (de, en, es …).
	 *
	 * "same set the facts-panel languageChoices edit pencil offers, plus the other locales WI
	 * ships translations for (languages/webinar-ignition-*.mo)" — so stand die Tabelle vorher als
	 * lokale Kopie in sanitize_agent_language_arg(). Seit 2026-09-29 ist sie hier, weil
	 * detect_campaign_language_in_text() dieselben Namen im Satz erkennen muss: zwei Kopien
	 * laufen auseinander, sobald eine Sprache dazukommt.
	 *
	 * Die deutschen Eigennamen (englisch, spanisch, französisch, italienisch, niederländisch,
	 * portugiesisch) sind 2026-09-29 dazugekommen — "create an english webinar" ist die Form, in
	 * der ein Host die Sprache tatsächlich nennt; ohne sie fiel sie durch und die Kampagne bekam
	 * die Vorlage-Sprache. Reine Ergänzung: kein bestehender Schlüssel hat seinen Wert geändert.
	 *
	 * @return array<string,string> Name (klein) => Sprach-Slug.
	 */
	private static function agent_language_name_map() {
		return array(
			'english'        => 'en',
			'englisch'       => 'en',
			'german'         => 'de',
			'deutsch'        => 'de',
			'spanish'        => 'es',
			'spanisch'       => 'es',
			'español'        => 'es',
			'espanol'        => 'es',
			'french'         => 'fr',
			'französisch'    => 'fr',
			'français'       => 'fr',
			'francais'       => 'fr',
			'italian'        => 'it',
			'italienisch'    => 'it',
			'italiano'       => 'it',
			'dutch'          => 'nl',
			'niederländisch' => 'nl',
			'nederlands'     => 'nl',
			'portuguese'     => 'pt',
			'portugiesisch'  => 'pt',
			'polish'         => 'pl',
			'russian'        => 'ru',
			'turkish'        => 'tr',
			'chinese'        => 'zh',
			'japanese'       => 'ja',
			'arabic'         => 'ar',
			'dutch (nl)'     => 'nl',
		);
	}

	/**
	 * Eine erkannte Sprache in den Wert bringen, den webinar_lang tragen kann.
	 *
	 * Der EINE Ort für die zwei Regeln, die ein blosser Sprach-Slug allein nicht erfüllt:
	 *
	 *  1. Englisch wird 'en_US'. WordPress hat keinen Locale 'en': switch_to_locale('en') findet
	 *     keinen Katalog und gibt false zurück — die Kampagne hätte damit keinen Schalter, der
	 *     greift. en_US ist die Quellsprache jeder Zeichenkette und der eine immer vorhandene
	 *     Kern-Katalog. Das ist KEIN Regionalwechsel — en_GB wäre einer, deshalb bleibt die
	 *     Sonderregel in agent_language_arg_with_region() unangetastet; en_US ist derselbe
	 *     Sprachstand wie die Quelltexte. Derselbe Wert entsteht in §"Englisch" des KI-Generators
	 *     (inc/wi-ai-genrator/wi-ai-generator.php, $lang_map: 'en' => 'en_US').
	 *
	 *  2. Blosser Slug → seine Landesfassung, aus der EINEN Map im Manager
	 *     (webinarignition_locale_regional_fallbacks(): de→de_DE, es→es_ES, fr→fr_FR …).
	 *     Absichtlich OHNE .mo-Probe: die Reparatur darf nicht davon abhängen, ob eine
	 *     Übersetzungsdatei gerade lokal liegt. Sonst bekäme "german" in einer Installation ohne
	 *     lokale Datei plötzlich 'de', und switch_to_locale('de') fiele wieder aus — genau der
	 *     Fehler, den agent_language_arg_with_region() behebt (Befund 3). Sprachen, die WI als
	 *     blosser Slug ausliefert (ja, el, hr, uk, ur …), haben keine Landesfassung in der Map und
	 *     bleiben unverändert.
	 *
	 * @param string $lang Sprachwert (Slug oder Locale).
	 * @return string Locale-förmiger Kampagnen-Wert, oder '' wenn nichts kam.
	 */
	private static function normalize_agent_campaign_language( $lang ) {
		$lang = trim( (string) $lang );
		if ( '' === $lang ) {
			return '';
		}
		$lang = str_replace( '-', '_', $lang );
		if ( 'en' === strtolower( $lang ) ) {
			return 'en_US';
		}
		if ( false !== strpos( $lang, '_' ) ) {
			// Schon eine Locale (de_DE, es_MX, de_DE_formal) — unverändert.
			return $lang;
		}
		if ( class_exists( 'WebinarignitionManager' )
			&& is_callable( array( 'WebinarignitionManager', 'webinarignition_locale_regional_fallbacks' ) ) ) {
			$candidates = (array) WebinarignitionManager::webinarignition_locale_regional_fallbacks( strtolower( $lang ) );
			if ( ! empty( $candidates[0] ) && is_string( $candidates[0] ) ) {
				return (string) $candidates[0];
			}
		}
		return $lang;
	}

	/**
	 * Die Kampagnen-Sprache aus einem Satz lesen ("create an english webinar").
	 *
	 * Der zweite Kanal neben dem ausdrücklichen "Language: xx"-Marker: nennt der Host die Sprache
	 * im Satz selbst, muss sie in webinar_lang landen — sonst bekommt ein englisches Webinar die
	 * Sprache der Vorlage und die Teilnehmer sehen die falsche Sprache. Genau dieselbe Erkennung,
	 * die vorher NUR das Wort "german" konnte.
	 *
	 * NIE RATEN (dieselbe Regel wie alle Sanitizer daneben):
	 *  - Genau EINE Sprache im Satz. Stehen zwei ("translate my German webinar into English"),
	 *    kommt '' zurück und der Aufrufer schreibt nichts.
	 *  - Sprachnamen nur aus der EINEN Tabelle (agent_language_name_map()), als ganzes Wort.
	 *  - Explizite Locale-Codes nur MIT Region (en_US, de_DE, pt-BR) und nur mit bekanntem
	 *    Sprachteil. Ein blosser Zwei-Buchstaben-Code im Fliesstext wäre keine Sprache, sondern
	 *    Zufall: "the", "for", "an" sind selbst Kandidaten für die Code-Regex, und "wi_state"
	 *    sähe wie "wi_ST" aus. Deshalb wird hier kein blosser Code gelesen.
	 *
	 * @param string $text Satz/Intent (Gross-/Kleinschreibung egal).
	 * @return string Locale-förmige Kampagnen-Sprache, oder '' wenn nicht eindeutig.
	 */
	private static function detect_campaign_language_in_text( $text ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return '';
		}
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$found = array();

		$name_map    = self::agent_language_name_map();
		$known_slugs = array();
		foreach ( $name_map as $slug ) {
			$known_slugs[ (string) $slug ] = true;
		}

		// 1. Explizite Locale-Codes xx_YY / xx-YY, im Originaltext (der Landesteil ist dort
		//    gross geschrieben — in $lower wäre er es nicht mehr).
		if ( preg_match_all( '/\b([a-z]{2,3})[_-]([A-Z]{2})\b/', $text, $matches, PREG_SET_ORDER ) ) {
			foreach ( $matches as $match ) {
				if ( ! isset( $known_slugs[ strtolower( $match[1] ) ] ) ) {
					continue; // "wi_ST" aus "wi_state" ist keine Sprache.
				}
				$found[ self::normalize_agent_campaign_language( $match[1] . '_' . $match[2] ) ] = true;
			}
		}

		// 2. Sprachnamen, als ganzes Wort (deutschsprachig zählt damit NICHT als "deutsch").
		foreach ( $name_map as $name => $slug ) {
			if ( '' === (string) $name ) {
				continue;
			}
			if ( preg_match( '/\b' . preg_quote( (string) $name, '/' ) . '\b/u', $lower ) ) {
				$found[ self::normalize_agent_campaign_language( $slug ) ] = true;
			}
		}

		if ( 1 !== count( $found ) ) {
			return '';
		}

		return (string) key( $found );
	}

	/**
	 * Turn a bare language slug into a locale WI actually ships a translation for (Befund 3).
	 *
	 * Gemessen 2026-08-05: sanitize_agent_language_arg('de') gab 'de' durch,
	 * webinarignition_resolve_participant_locale('de') fand keine .mo und gab 'de' zurueck, und
	 * switch_to_locale('de') ist dann schlicht false — die Oberflaeche blieb englisch. Die
	 * Uebergabe von der oeffentlichen Planungsseite liefert genau solche Zwei-Buchstaben-Codes,
	 * also traf das 22 der 23 Sprachen.
	 *
	 * webinarignition_locale_variants() kann das nicht leisten: ihre Regex verlangt ein '_' oder
	 * '-', ein blosses 'de' laeuft daran vorbei und bekommt nie eine Landesfassung angeboten.
	 *
	 * Der Ort ist seit 2026-10-03 die EINE Normalisierung im Manager
	 * (WebinarignitionManager::webinarignition_normalize_language_slug): sie baut auf der EINEN
	 * Map auf (webinarignition_locale_regional_fallbacks), laesst bestehende Locales (de_DE,
	 * es_MX) unveraendert und laesst Sprachen, die WI als blosser Slug ausliefert (af, el, hr,
	 * ja, uk, ur …), ebenfalls unveraendert. Vorher stand hier eine eigene, dateibasierte Suche,
	 * die 'en' bewusst als 'en' zurueckgab ("English bleibt English", damit kein en_GB entsteht).
	 * Genau dieses 'en' ist aber keine Locale: WordPress kennt nur 'en_US', switch_to_locale('en')
	 * faellt aus und die Teilnehmer-Seite mischt Sprachen (live gemessen 2026-10-03). en_US ist
	 * die Quellsprache jeder Zeichenkette — kein Regionalwechsel wie en_GB —, deshalb ist die
	 * Normalform hier richtig.
	 *
	 * @param string $code Language code, e.g. "de" or "es_ES".
	 * @return string Locale code.
	 */
	private static function agent_language_arg_with_region( $code ) {
		$code = (string) $code;
		if ( '' === $code ) {
			return $code;
		}
		if ( ! class_exists( 'WebinarignitionManager' )
			|| ! is_callable( array( 'WebinarignitionManager', 'webinarignition_normalize_language_slug' ) ) ) {
			return $code;
		}

		return (string) WebinarignitionManager::webinarignition_normalize_language_slug( $code );
	}

	/**
	 * Die WEBINAR-Sprache aus dem kanonischen Intent lesen — ausdrücklicher Marker zuerst.
	 *
	 * Marker: wiCanonicalIntentFromFacts() in assets/wi-agent-admin.js schreibt '. Language: xx'
	 * für create UND improve, sobald im Fakten-Panel eine Sprache gewählt wurde, damit die
	 * host-gewählte Sprache wi_create_webinar/wi_improve_webinar wirklich erreicht und nicht nur
	 * im Panel steht. Er gewinnt immer.
	 *
	 * Ohne Marker durfte der Satz die Sprache bisher NICHT nennen — sie blieb leer und die
	 * Kampagne bekam die Sprache der Vorlage (en_US). Genau der Fall "create an english webinar":
	 * der Host nennt die Sprache, das Feld bekommt sie nicht. Deshalb liest diese Funktion jetzt
	 * zusätzlich den Satz selbst, über detect_campaign_language_in_text() — das nur eine
	 * EINDEUTIGE Sprache akzeptiert (genau eine im Satz, kein blosser Zwei-Buchstaben-Code) und
	 * sonst '' zurückgibt. Damit gilt weiter: geraten wird nie, geschrieben wird nur Eindeutiges.
	 *
	 * Der Rückgabewert ist die KAMPAGNEN-Sprache (also 'en_US', 'de_DE', 'es_ES' …) und nicht der
	 * rohe Slug — switch_to_locale() braucht eine Locale, keinen Slug (siehe
	 * normalize_agent_campaign_language()).
	 *
	 * @param string $intent Canonical intent text.
	 * @return string Locale-förmige Kampagnen-Sprache, oder '' wenn keine erkennbar ist.
	 */
	/**
	 * Read the host's credibility line out of the canonical intent (#A1371).
	 *
	 * Same channel and same never-guess rule as parse_language_from_intent(): only the explicit
	 * quoted marker the panel writes ('. Host credibility: "…"') counts, never prose the model
	 * happened to phrase that way. Quoted, so a later clause appended behind it can never be
	 * swallowed into the text that ends up on the registration page.
	 *
	 * @param string $intent Canonical intent text.
	 * @return string Credibility line, or '' when the marker is absent.
	 */
	private static function parse_host_info_from_intent( $intent ) {
		$intent = (string) $intent;
		if ( '' === $intent || false === stripos( $intent, 'Host credibility:' ) ) {
			return '';
		}
		if ( preg_match( '/\bHost credibility:\s*"([^"]{2,400})"/u', $intent, $m ) ) {
			return self::sanitize_agent_host_info_arg( $m[1] );
		}
		return '';
	}

	/**
	 * Read the host's goal out of the canonical intent (#A1377).
	 *
	 * Same channel, same quoted marker and same never-guess rule as
	 * parse_host_info_from_intent() above: only the explicit '. Goal: "…"' the panel writes
	 * counts. Quoted for the same reason — a clause appended behind it must not be swallowed
	 * into the sentence that steers the whole generated copy.
	 *
	 * @param string $intent Canonical intent text.
	 * @return string Goal in the host's own words, or '' when the marker is absent.
	 */
	private static function parse_primary_goal_from_intent( $intent ) {
		$intent = (string) $intent;
		if ( '' === $intent || false === stripos( $intent, 'Goal:' ) ) {
			return '';
		}
		if ( preg_match( '/(?<![A-Za-z])Goal:\s*"([^"]{2,400})"/u', $intent, $m ) ) {
			return self::sanitize_agent_primary_goal_arg( $m[1] );
		}
		return '';
	}

	/**
	 * Validate an agent-supplied primary_goal value (#A1377). Identical rule to the
	 * credibility line — one line, capped, empty means write nothing — so the two short
	 * host-authored sentences are cleaned in exactly one place rather than two that drift.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Single-line text, or ''.
	 */
	public static function sanitize_agent_primary_goal_arg( $raw ) {
		return self::sanitize_agent_host_info_arg( $raw );
	}

	/**
	 * Read the NAME of the person holding the webinar out of the canonical intent (Befund 1d).
	 *
	 * Same channel, same quoted marker and same never-guess rule as the two parsers above: only
	 * the explicit '. Host name: "…"' the panel writes counts. Deliberately a different marker
	 * from 'Host credibility:' — one is a name, the other a sentence about a career, and mixing
	 * them would print a CV where a name belongs.
	 *
	 * @param string $intent Canonical intent text.
	 * @return string The presenter's name, or '' when the marker is absent.
	 */
	private static function parse_host_name_from_intent( $intent ) {
		$intent = (string) $intent;
		if ( '' === $intent || false === stripos( $intent, 'Host name:' ) ) {
			return '';
		}
		if ( preg_match( '/\bHost name:\s*"([^"]{1,120})"/u', $intent, $m ) ) {
			return self::sanitize_agent_host_name_arg( $m[1] );
		}
		return '';
	}

	/**
	 * Welche Namen sind KEIN Gastgeber, sondern ein Platzhalter (Punkt 4, Entscheidung B, gemessen
	 * 2026-11-23)?
	 *
	 * Gemessen auf :8100: der Halt schlug „host (this WordPress account)" vor, weil der
	 * WP-Anzeigename „host" lautet, und wi_agent_chat_host_name_for_build() meldete für facts.host
	 * „host" ein `ready:true`. Beides sind zwei Leser derselben Luecke: „nicht leer" galt als Name.
	 * Die Folge war die Namensfrage erst NACH „ich lege es jetzt an".
	 *
	 * Die Liste ist absichtlich kurz und exakt: WordPress-Rollen und die Namen, die ein Testkonto
	 * traegt. Verglichen wird der ganze Wert (Kleinschreibung, Trenner zu Leerzeichen) und der Wert
	 * ohne angehaengte Ziffern ("host1", "User 42") — „Anna Admin" bleibt ein Name, „admin" nicht.
	 *
	 * @return string[] Kleingeschriebene Platzhalter.
	 */
	public static function placeholder_host_names() {
		return array(
			'host',
			'admin',
			'administrator',
			'user',
			'login',
			'author',
			'editor',
			'contributor',
			'subscriber',
			'moderator',
			'support',
			'test',
			'demo',
			'example',
			'gastgeber',
			'gast',
			'trainer',
			'webinar',
			'wordpress',
		);
	}

	/**
	 * Ist dieser Wert ein Platzhalter statt eines Gastgeber-Namens?
	 *
	 * EINE Quelle fuer beide Leser: der Bau-Riegel (resolve_agent_host_name) und die Anzeige
	 * (`ready` in inc/wi-agent-chat.php). Die beiden duerfen nie auseinanderlaufen, sonst steht das
	 * Panel auf „bereit" und der Bau haelt danach an.
	 *
	 * @param mixed $name Roh- oder bereits bereinigter Name.
	 * @return bool True, wenn daraus kein Gastgeber wird.
	 */
	public static function host_name_is_placeholder( $name ) {
		if ( ! is_string( $name ) && ! is_numeric( $name ) ) {
			return true;
		}
		$plain = trim( (string) preg_replace( '/[\s._\-]+/u', ' ', (string) $name ) );
		if ( '' === $plain ) {
			return true;
		}
		$plain = function_exists( 'mb_strtolower' ) ? mb_strtolower( $plain, 'UTF-8' ) : strtolower( $plain );
		$names = self::placeholder_host_names();
		if ( in_array( $plain, $names, true ) ) {
			return true;
		}
		// "host1", "User 42", "admin_2": derselbe Platzhalter mit einer Nummer dahinter.
		$core = trim( (string) preg_replace( '/\s*\d+$/u', '', $plain ) );
		return '' !== $core && in_array( $core, $names, true );
	}

	/**
	 * The one place that answers "whose name goes on this webinar?" for the create path.
	 *
	 * WER HÄLT DAS WEBINAR (Tobias 2026-08-05, Befund 1d): only a name somebody actually GAVE is
	 * written. Measured on a real registration page before this existed: "Deine Trainerin — Tobias",
	 * where the webinar was held by a woman and Tobias was the technician who built it.
	 *
	 * WARUM DER EINGELOGGTE BENUTZER HIER NICHT MEHR EINSPRINGT — und das ist die eine Stelle, an
	 * der zwei Sätze von Tobias auseinandergehen, deshalb steht die Begründung hier und im Bericht:
	 *
	 *   „Der eingeloggte Benutzer ist nur Rückfall, wenn nichts bekannt ist."
	 *   „Ist gar nichts bekannt: KEIN Name statt des falschen."
	 *   „Im Plugin fragen, nicht annehmen: ‚Ist [Anzeigename] der Gastgeber?'"
	 *   Gegenprobe, die er als Beweis verlangt hat: „steht KEIN Name dort — nicht der des Bearbeiters."
	 *
	 * Drei der vier Sätze zeigen in dieselbe Richtung, und der dritte erklärt den ersten: der
	 * Anzeigename ist der Kandidat, den der Agent ANBIETET — er ist nicht das, was still eingesetzt
	 * wird. Ihn ohne Frage einzusetzen ist genau das „Annehmen", das Satz 3 verbietet. Sagt der
	 * Gastgeber „ja, das bin ich", steht der Name danach in facts.host und kommt hier oben an; das
	 * ist der Rückfall aus Satz 1, nur mit einer Zustimmung dazwischen.
	 *
	 * Das Anmeldeformular (UI/create.php) füllt den Anzeigenamen weiterhin vor — dort SIEHT ein
	 * Mensch das Feld und kann es überschreiben. Auf diesem Weg sieht er es nie.
	 *
	 * @param array<string,mixed> $args Tool args (may carry 'host').
	 * @return string Presenter name, or '' when nobody named anyone.
	 */
	private static function resolve_agent_host_name( $args ) {
		if ( ! is_array( $args ) || ! isset( $args['host'] ) ) {
			return '';
		}
		$name = self::sanitize_agent_host_name_arg( $args['host'] );
		// Punkt 4 (Entscheidung B): ein Platzhalter ist kein Gastgeber. Sonst baut "host" durch
		// und die Frage kommt erst nach dem Bau-Versprechen.
		return self::host_name_is_placeholder( $name ) ? '' : $name;
	}

	/**
	 * Validate an agent-supplied host NAME (Befund 1d). Same shape as the sanitizers above, but
	 * capped much shorter: a name is a name. A value longer than that is almost always a job
	 * description or a topic summary that the model put in the wrong field.
	 *
	 * #A1513: over the cap the value is now CUT, not thrown away. Until the halt above existed, ''
	 * meant "no name" and dropping a 400-character job description was the kinder answer. Since
	 * 2026-08-05 '' means "no webinar": measured on the shipped file, 120 characters passed the
	 * guard and 121 refused the whole build, so a caller that sets 'host' directly (an MCP client,
	 * /agent/invoke, a plan step argument) turned one long line into "tell me the name" for a host
	 * who had just given one — and would keep going in circles. A cut name is imperfect and
	 * visible; a refused build is neither.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Single-line name, or ''.
	 */
	public static function sanitize_agent_host_name_arg( $raw ) {
		if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) {
			return '';
		}
		$text = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $raw ) ) );
		if ( '' === $text ) {
			return '';
		}
		return self::extract_host_person_name( $text );
	}

	/**
	 * A host name is a NAME — not the person's bio (Tobias 2026-09-13). The model used to write a
	 * whole description into `webinar_host` ("Anna Berger, Diplom-Musikpaedagogin, seit 15 Jahren
	 * im Studio, 400 veroeffentlichte Titel, …"); the old guard only cut that at 120 characters, so
	 * the room header still showed a paragraph. This pulls the actual name out of such a value:
	 * everything from the first comma / parenthesis / pipe / semicolon / colon / spaced dash is a
	 * description and is dropped, and the result is capped to a name-sized number of words and
	 * characters. A plain name ("Tobias Conrad", "Dr. Anouk Vermeer-Ståhl") is returned unchanged.
	 *
	 * @param string $text Whitespace-normalised, sanitised value.
	 * @return string
	 */
	private static function extract_host_person_name( $text ) {
		// A line break ends the name; whatever follows is a bio.
		$text = (string) preg_replace( '/[\r\n].*$/s', '', $text );

		if ( ! function_exists( 'mb_strpos' ) || ! function_exists( 'mb_substr' ) || ! function_exists( 'mb_strlen' ) ) {
			// No mbstring: keep the previous plain 120-char cap rather than risk a byte cut.
			return ( strlen( $text ) > 120 ) ? trim( substr( $text, 0, 120 ) ) : $text;
		}

		// Comma: only a separator when what follows is clearly a description, so a
		// "Lastname, Firstname" value keeps both parts while "Anna Berger, Diplom-…, seit …"
		// loses the tail.
		$comma = mb_strpos( $text, ',' );
		if ( false !== $comma ) {
			$before      = trim( mb_substr( $text, 0, $comma ) );
			$after       = trim( mb_substr( $text, $comma + 1 ) );
			$after_words = preg_split( '/\s+/', $after, -1, PREG_SPLIT_NO_EMPTY );
			if ( '' !== $after && ( count( $after_words ) >= 3 || mb_strlen( $after ) > mb_strlen( $before ) ) ) {
				$text = $before;
			}
		}

		foreach ( array( '(', ')', '|', ';', ':', ' – ', ' — ', ' - ' ) as $sep ) {
			$pos = mb_strpos( $text, $sep );
			if ( false !== $pos && $pos > 0 ) {
				$text = mb_substr( $text, 0, $pos );
			}
		}

		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		// Honorifics included, a name is at most ~6 words; more is a description.
		$words = preg_split( '/\s+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( is_array( $words ) && count( $words ) > 6 ) {
			$text = implode( ' ', array_slice( $words, 0, 6 ) );
		}
		if ( mb_strlen( $text ) > 70 ) {
			$text = trim( mb_substr( $text, 0, 70 ) );
		}
		return $text;
	}

	/**
	 * The display name of the logged-in WordPress account, for the host-name QUESTION only (#A1513).
	 *
	 * Never a value that gets written anywhere: it exists so the halt above can NAME the candidate
	 * instead of asking into the void ("Shall I put down Tobias Conrad?"). Only the host's yes,
	 * arriving as 'host' on a later call, passes the guard. Cleaned through the same sanitizer as a
	 * real name, so a bio-length display name is cut rather than pasted whole into the sentence.
	 *
	 * @return string Display name, or '' when there is no user or no name.
	 */
	private static function current_user_display_name_for_host_question() {
		if ( ! function_exists( 'wp_get_current_user' ) ) {
			return '';
		}
		$user = wp_get_current_user();
		if ( ! $user || empty( $user->display_name ) ) {
			return '';
		}
		$name = self::sanitize_agent_host_name_arg( $user->display_name );
		// Punkt 4 (Entscheidung B): der Anzeigename eines Testkontos ("host", "admin") ist kein
		// Vorschlag, den man antippen kann. Dann bleibt nur das Freitextfeld.
		return self::host_name_is_placeholder( $name ) ? '' : $name;
	}

	/**
	 * Ein Halt, der FRAGT: derselbe Fehler-Rahmen wie self::error(), plus die Karte (Punkt 3,
	 * gemessen 2026-11-23).
	 *
	 * Gemessen am laufenden Stand: required_create_fields_halt() gab nur { ok:false, error, code }
	 * zurueck. Der Satz war das Einzige, was das Modell bekam, also wiederholte es ihn woertlich,
	 * und der Host sah eine englische Prosa statt einer Antwort zum Antippen. Hier reist die Frage
	 * zusaetzlich als 'ask' mit (dieselbe Form wie der Chat sie zeichnet: groups/options/submit),
	 * und 'question' markiert sie fuer den Fehler-Ring (result_is_question()).
	 *
	 * Der Satz bleibt fuer Tueren ohne Karte (MCP, Textprotokoll) und ist dort die ganze Auskunft.
	 * Die Optionen tragen die Host-Sprache, weil __() im Host-Sprach-Scope der Agent-Route laeuft
	 * (inc/wi-agent-rest.php, wi_agent_rest_apply_host_language).
	 *
	 * @param string $message Kurzer Host-Satz (eine Frage, kein Absatz).
	 * @param string $code    Maschinen-Code wie bisher.
	 * @param array  $ask     Karte aus halt_ask_single(), leer wenn keine Option sinnvoll ist.
	 * @return array<string,mixed>
	 */
	private static function halt_question( $message, $code, $ask = array() ) {
		$result             = self::error( $message, $code );
		$result['question'] = true;
		if ( is_array( $ask ) && ! empty( $ask['groups'] ) ) {
			$result['ask'] = $ask;
		}
		return $result;
	}

	/**
	 * Die kleinste Karte fuer einen Halt: EINE Gruppe, eine Frage, hoechstens ein Freitextfeld.
	 *
	 * Bewusst nur eine Gruppe: ein Halt fragt genau einen fehlenden Pflichtwert. Die Grenzen sind
	 * die des Chat-Sanitizers (wi_agent_chat_sanitize_ask): hoechstens ein 'input' je Karte, eine
	 * Gruppe mit nur einer Option ohne Freitext wird verworfen, also immer mindestens zwei
	 * Antworten oder ein Feld anbieten.
	 *
	 * @param string $group_id Kurzer Schluessel der Gruppe (sanitize_key).
	 * @param string $label    Die Frage, Host-Sprache.
	 * @param array  $options  Je Eintrag: id, label, optional input=true und placeholder.
	 * @return array<string,mixed> Karte, leer wenn keine brauchbare Option uebrig bleibt.
	 */
	private static function halt_ask_single( $group_id, $label, $options ) {
		$opts = array();
		foreach ( (array) $options as $opt ) {
			if ( ! is_array( $opt ) || ! isset( $opt['label'] ) || '' === trim( (string) $opt['label'] ) ) {
				continue;
			}
			$id    = isset( $opt['id'] ) && '' !== (string) $opt['id'] ? (string) $opt['id'] : (string) $opt['label'];
			$item  = array(
				'id'    => sanitize_key( $id ),
				'label' => (string) $opt['label'],
			);
			if ( ! empty( $opt['input'] ) ) {
				$item['input']       = 'text';
				$item['placeholder'] = isset( $opt['placeholder'] ) ? (string) $opt['placeholder'] : '';
			}
			$opts[] = $item;
		}
		if ( empty( $opts ) ) {
			return array();
		}
		return array(
			'groups' => array(
				array(
					'id'      => sanitize_key( (string) $group_id ),
					'label'   => (string) $label,
					'type'    => 'radio',
					'multi'   => false,
					'options' => $opts,
				),
			),
			'submit' => __( 'Continue', 'webinar-ignition' ),
		);
	}

	/**
	 * The name question as a card: the account name as the one tap, any other name as free text.
	 *
	 * @param string $suggestion Display name of the logged-in account, '' when there is none.
	 * @return array<string,mixed> Ask card.
	 */
	private static function halt_ask_host_name( $suggestion ) {
		$options = array();
		if ( '' !== (string) $suggestion ) {
			$options[] = array(
				'id'    => 'this_account',
				'label' => sprintf(
					/* translators: %s: display name of the WordPress account that is logged in. */
					__( '%s (this WordPress account)', 'webinar-ignition' ),
					(string) $suggestion
				),
			);
		}
		$options[] = array(
			'id'          => 'other_name',
			'label'       => __( 'A different name', 'webinar-ignition' ),
			'input'       => true,
			'placeholder' => __( 'First and last name', 'webinar-ignition' ),
		);
		return self::halt_ask_single( 'host', __( 'Who is holding this webinar?', 'webinar-ignition' ), $options );
	}

	/**
	 * The day question as a card: two relative answers to tap, plus the host's own date.
	 *
	 * Relative labels only ("tomorrow", "in a week") — no invented calendar date. The parser
	 * behind start_date understands both, and the free field takes everything else.
	 *
	 * @param string $label The question, already in the host's language.
	 * @return array<string,mixed> Ask card.
	 */
	private static function halt_ask_start_date( $label ) {
		return self::halt_ask_single(
			'start_date',
			(string) $label,
			array(
				array(
					'id'    => 'tomorrow',
					'label' => __( 'Tomorrow', 'webinar-ignition' ),
				),
				array(
					'id'    => 'next_week',
					'label' => __( 'In a week', 'webinar-ignition' ),
				),
				array(
					'id'          => 'other_day',
					'label'       => __( 'A different day', 'webinar-ignition' ),
					'input'       => true,
					'placeholder' => __( 'For example 2026-09-15', 'webinar-ignition' ),
				),
			)
		);
	}

	/**
	 * Uhrzeit und Zeitzone aus dem Auftragssatz lesen (Befund B7, 02.12.2026).
	 *
	 * Dieselbe Marke, die das Panel schreibt ("Start time 11:00 (Europe/Berlin)"), und derselbe
	 * Pruefer wie ueberall (parse_start_time_expression): eine mehrdeutige Zeit ("9") wird NICHT
	 * uebernommen — sie wird gefragt. Die Zone ist optional; ohne sie gilt die Zone der Seite.
	 *
	 * @param string $intent Auftragssatz.
	 * @return array{time:string,timezone:string}
	 */
	private static function parse_start_time_from_intent( $intent ) {
		$out = array( 'time' => '', 'timezone' => '' );
		if ( ! preg_match( '/\bStart time\s+([^.(]{1,40}?)\s*(?:\(([^)]{1,64})\))?\s*(?:\.|$)/i', (string) $intent, $m ) ) {
			return $out;
		}
		$candidate = trim( (string) $m[1] );
		$parsed    = self::parse_start_time_expression( $candidate );
		if ( 'ok' === $parsed['status'] && '' !== (string) $parsed['value'] ) {
			$out['time'] = sanitize_text_field( $candidate );
		}
		if ( isset( $m[2] ) ) {
			$out['timezone'] = self::sanitize_agent_timezone_arg( $m[2] );
		}
		return $out;
	}

	/**
	 * DIE FUENF LERNFAKTEN — Marke im Auftragssatz und Arg-Name, an dem sie ankommen.
	 *
	 * Die Reihenfolge ist die Frage-Reihenfolge: erst das Ziel (was hinterher anders ist), dann
	 * das Angebot, dann was nur dieser Host hat, dann der Einstiegssatz, dann der Satz, den ein
	 * Teilnehmer einem Freund sagt. Tobias' Entscheidung vom 02.12.2026: diese fuenf werden nach
	 * der Uebergabe gefragt, und ohne sie wird nicht gebaut.
	 *
	 * Die Marken sind die aus wiP6FactClauses() (assets/wi-agent-admin.js) und
	 * parse_primary_goal_from_intent() — EINE Schreibweise, sonst reist der Fakt nicht.
	 *
	 * @return array<string,string> Arg-Name => Marke im Auftragssatz.
	 */
	private static function learning_fact_markers() {
		return array(
			'primary_goal'     => 'Goal',
			'offer_description' => 'Host offering',
			'usp'              => 'Unique strength',
			'opening_hook'     => 'Opening hook',
			'testimonial_line' => 'Participant result',
		);
	}

	/**
	 * Eine ausdrueckliche Marke mit Anfuehrungszeichen aus dem Auftragssatz lesen.
	 *
	 * Dieselbe Regel wie parse_primary_goal_from_intent(): nur `Marke: "…"` zaehlt, nie eine
	 * freie Erwaehnung irgendwo im Satz. Ein fehlender Wert bleibt leer und wird gefragt.
	 *
	 * @param string $intent Auftragssatz.
	 * @param string $marker Marke ohne Doppelpunkt, z. B. "Opening hook".
	 * @return string Bereinigter Wert oder ''.
	 */
	private static function parse_quoted_marker_from_intent( $intent, $marker ) {
		$intent = (string) $intent;
		$marker = (string) $marker;
		if ( '' === $intent || '' === $marker || false === stripos( $intent, $marker . ':' ) ) {
			return '';
		}
		if ( preg_match( '/(?<![A-Za-z])' . preg_quote( $marker, '/' ) . ':\s*"([^"]{1,600})"/u', $intent, $m ) ) {
			return self::sanitize_agent_host_info_arg( $m[1] );
		}
		return '';
	}

	/**
	 * REQUIRED-FIELDS-POLICY (M2, Tobias 2026-09-08) — die eine zentrale Stelle, an der die
	 * Pflichtfeld-Rahmenbedingungen der manuellen Erstellung auch fuer die KI-Erstellung gelten.
	 *
	 * Der Aufrufer ist tool_create_webinar(), der gemeinsame Engpass aller Anlege-Wege (Agent,
	 * MCP, Backend, apply_plan) — siehe den Kommentar dort. Diese Funktion haelt eine Kampagne
	 * nur an, wenn sie strukturell unbrauchbar ist; die freie Text-Erzeugung wird nie blockiert.
	 * Der Halt ist immer eine verstaendliche Frage an den Gastgeber (derselbe Stil wie der
	 * Host-Name-Riegel, den diese Policy mit einschliesst), kein Fehlertext.
	 *
	 * Reihenfolge der Checks:
	 * 1. Gastgeber (webinar_host) muss genannt sein — kein stiller Platzhalter-Name, kein leerer
	 *    Name auf Teilnehmer-Seiten. (Bestehender Riegel, hierher gezogen.)
	 * 2. Evergreen: es gibt hier nichts zu erfragen — die AUTO-Invariante ("nie ein fixes Datum")
	 *    erzwingt ensure_evergreen_auto_marker() am Ende jedes Evergreen-Baus.
	 * 3. Live: das Datum muss der Gastgeber GENANNT haben und muss in der Zukunft liegen.
	 *    Der Generator-Default "+2 Tage" ist kein Ersatz fuer eine Antwort (M2/#99): ohne
	 *    benanntes Datum wird gefragt, ein unlesbares/mehrdeutiges Datum wird erfragt statt
	 *    geraten, ein vergangenes Datum wird zurueckgewiesen.
	 *
	 * @param array<string,mixed> $args Create args, wie tool_create_webinar() sie nach
	 *                                  augment_agent_args_from_intent() sieht.
	 * @return array|string '' wenn der Create passieren darf, sonst ein Fehler-Array wie self::error().
	 */
	private static function required_create_fields_halt( $args ) {
		if ( ! is_array( $args ) ) {
			return '';
		}

		// 1. WER HAELT DAS WEBINAR (Tobias 2026-08-05): der Name ist Pflicht. Kein stiller
		// Rueckfall auf den Anzeigenamen — der wird nur als FRAGE angeboten (siehe oben).
		if ( '' === self::resolve_agent_host_name( $args ) ) {
			$suggestion = self::current_user_display_name_for_host_question();
			if ( '' !== $suggestion ) {
				return self::halt_question(
					sprintf(
						/* translators: %s: display name of the WordPress account that is logged in. */
						__( 'Before I build: who is holding this webinar? Shall I put down %s?', 'webinar-ignition' ),
						$suggestion
					),
					'host_name_required',
					self::halt_ask_host_name( $suggestion )
				);
			}
			return self::halt_question(
				__( 'Before I build: who is holding this webinar?', 'webinar-ignition' ),
				'host_name_required',
				self::halt_ask_host_name( '' )
			);
		}

		// 2. LIVE: Datum und Uhrzeit. Evergreen traegt nie ein fixes Datum — dort kommen die
		// Zeiten aus dem Zeitplan (schedule), deshalb wird nur beim Live-Webinar gefragt.
		$type = ( isset( $args['type'] ) && 'evergreen' === $args['type'] ) ? 'evergreen' : 'live';
		if ( 'live' === $type ) {
			$wi_rf_schedule_halt = self::live_schedule_halt( $args );
			if ( is_array( $wi_rf_schedule_halt ) ) {
				return $wi_rf_schedule_halt;
			}
		}

		// 3. DIE FUENF LERNFAKTEN (Tobias 2026-12-02, Entscheidung): ohne Ziel, Angebot, dem was
		// nur dieser Host hat, seinen Einstiegssatz und den Satz eines Teilnehmers an einen Freund
		// wird nichts angelegt.
		$wi_rf_facts_halt = self::learning_facts_halt( $args );
		if ( is_array( $wi_rf_facts_halt ) ) {
			return $wi_rf_facts_halt;
		}
		return '';
	}

	/**
	 * Der Riegel der fuenf Lernfakten (Tobias 2026-12-02, Befund B7/B8).
	 *
	 * Der Grund steht im Satz, gefragt wird EINER — die Karte kann nur ein Freitextfeld tragen
	 * (wi_agent_chat_sanitize_ask), und fuenf Fragen in einer Karte waeren ein Verhoer, kein
	 * Gespraech. Die uebrigen fehlenden Fakten stehen im selben Satz, damit der Agent sie
	 * gleich mitnehmen kann.
	 *
	 * @param array<string,mixed> $args Create-Args.
	 * @return array|string '' wenn alle fuenf stehen, sonst ein Halt wie self::error().
	 */
	private static function learning_facts_halt( $args ) {
		$learning_labels = array(
			'primary_goal'      => 'goal',
			'offer_description' => 'offer',
			'usp'               => 'usp',
			'opening_hook'      => 'opening_hook',
			'testimonial_line'  => 'testimonial_line',
		);
		$registry     = function_exists( 'wi_agent_fact_registry' ) ? wi_agent_fact_registry() : array();
		$missing      = array();
		$missing_keys = array();
		foreach ( self::learning_fact_markers() as $arg_key => $marker ) {
			if ( '' !== trim( (string) ( isset( $args[ $arg_key ] ) ? $args[ $arg_key ] : '' ) ) ) {
				continue;
			}
			$fact_key       = isset( $learning_labels[ $arg_key ] ) ? $learning_labels[ $arg_key ] : $arg_key;
			$missing_keys[] = $fact_key;
			$missing[]      = isset( $registry[ $fact_key ]['label'] )
				? (string) $registry[ $fact_key ]['label']
				: $marker;
		}
		if ( empty( $missing ) ) {
			return '';
		}
		$first_label = $missing[0];
		return self::halt_question(
			sprintf(
				/* translators: 1: comma-separated list of missing facts, 2: the one fact asked now. */
				__( 'Before I build, these are still missing: %1$s. What should I put down for “%2$s”?', 'webinar-ignition' ),
				implode( ', ', $missing ),
				$first_label
			),
			'learning_facts_required',
			self::halt_ask_single(
				'fact_' . ( isset( $missing_keys[0] ) ? $missing_keys[0] : 'fact' ),
				sprintf(
					/* translators: %s: name of the missing webinar fact. */
					__( 'What should I put down for “%s”?', 'webinar-ignition' ),
					$first_label
				),
				array(
					array(
						'id'          => 'answer',
						'label'       => __( 'I will write it', 'webinar-ignition' ),
						'input'       => true,
						'placeholder' => $first_label,
					),
				)
			)
		);
	}

	/**
	 * Der Termin-Riegel eines LIVE-Webinars: Tag, Uhrzeit, und kein vorlaeufiger Abstand.
	 *
	 * Herausgezogen aus required_create_fields_halt(), damit die Pflichtliste dort lesbar bleibt
	 * und dieser eine Grund (Befund B7, 02.12.2026: "Kein Webinar ohne Datum und Zeit") EINE
	 * Stelle hat.
	 *
	 * @param array<string,mixed> $args Create-Args.
	 * @return array|string '' wenn Tag und Zeit stehen, sonst ein Halt wie self::error().
	 */
	private static function live_schedule_halt( $args ) {
		// Tag: benannt, eindeutig lesbar, in der Zukunft.
		$date_raw = isset( $args['start_date'] ) ? trim( (string) $args['start_date'] ) : '';
		if ( '' === $date_raw ) {
			$offset = isset( $args['start_offset_days'] ) ? (int) $args['start_offset_days'] : 0;
			// EIN VORLAEUFIGER ABSTAND IST KEIN TERMIN (Befund B7). Der Assistent stempelte ohne
			// Datum still "+14 Tage" und markierte das im Auftragssatz als "(no date given yet)".
			// Genau dieser Satz wird jetzt zum Halt: ein Webinar ohne genannten Tag ist kein
			// Webinar, auch wenn rechnerisch ein Datum daneben steht.
			$provisional = ( isset( $args['intent'] ) && false !== stripos( (string) $args['intent'], '(no date given yet)' ) );
			if ( $offset < 1 || $provisional ) {
				return self::halt_question(
					__( 'Before I build this live webinar: on which day should it take place?', 'webinar-ignition' ),
					'live_date_required',
					self::halt_ask_start_date( __( 'On which day should this live webinar take place?', 'webinar-ignition' ) )
				);
			}
			// "in N Tagen" ist eine benannte Distanz und damit eine Antwort des Gastgebers.
			$date_raw = '';
		}
		if ( 'AUTO' === strtoupper( $date_raw ) ) {
			// Ein Live-Webinar laeuft auf einem festen Datum, nie auf dem AUTO-Marker.
			return self::halt_question(
				__( 'A live webinar needs one fixed day. On which day should it take place?', 'webinar-ignition' ),
				'live_cannot_be_auto',
				self::halt_ask_start_date( __( 'On which day should this live webinar take place?', 'webinar-ignition' ) )
			);
		}
		if ( '' !== $date_raw ) {
			$date_info = self::parse_start_date_expression( $date_raw );
			if ( 'ok' !== $date_info['status'] ) {
				// Mehrdeutig (z. B. "8.9.2026" ohne Monatsnamen) oder unlesbar: nachfragen statt raten.
				return self::halt_question(
					sprintf(
						/* translators: %s: the raw date text the host gave, e.g. "8.9.2026". */
						__( 'I could not tell which day "%s" means. Please name the date again.', 'webinar-ignition' ),
						self::intent_excerpt( $date_raw, 40 )
					),
					'live_date_ambiguous',
					self::halt_ask_single(
						'start_date',
						__( 'Which day do you mean?', 'webinar-ignition' ),
						array(
							array(
								'id'          => 'other_day',
								'label'       => __( 'Name the date', 'webinar-ignition' ),
								'input'       => true,
								'placeholder' => __( 'For example 2026-09-15', 'webinar-ignition' ),
							),
						)
					)
				);
			}
			if ( self::agent_live_date_is_past(
				$date_info['value'],
				isset( $args['start_time'] ) ? (string) $args['start_time'] : '',
				isset( $args['start_timezone'] ) ? (string) $args['start_timezone'] : ''
			) ) {
				return self::halt_question(
					__( 'That day is already past. On which day in the future should the webinar take place?', 'webinar-ignition' ),
					'live_date_in_past',
					self::halt_ask_start_date( __( 'On which day in the future should it take place?', 'webinar-ignition' ) )
				);
			}
		}

		// Uhrzeit: Pflicht (Befund B7). Bis eben fiel eine fehlende Uhrzeit still auf die Vorgabe
		// des Generators zurueck, und der Host fand auf seiner Anmeldeseite eine Zeit, die
		// niemand gesagt hatte.
		$time_raw = isset( $args['start_time'] ) ? trim( (string) $args['start_time'] ) : '';
		if ( '' === $time_raw ) {
			return self::halt_question(
				__( 'Before I build this live webinar: at what time does it start?', 'webinar-ignition' ),
				'live_time_required',
				self::halt_ask_single(
					'start_time',
					__( 'What time does the webinar start?', 'webinar-ignition' ),
					array(
						array(
							'id'    => 'late_morning',
							'label' => __( '11:00 in the morning', 'webinar-ignition' ),
						),
						array(
							'id'    => 'evening',
							'label' => __( '19:00 in the evening', 'webinar-ignition' ),
						),
						array(
							'id'          => 'other_time',
							'label'       => __( 'A different time', 'webinar-ignition' ),
							'input'       => true,
							'placeholder' => __( 'For example 19:30', 'webinar-ignition' ),
						),
					)
				)
			);
		}
		return '';
	}

	/**
	 * Is a parsed live start moment already in the past? (M2/#E-054 — die Zeitrechnung hinter
	 * dem Live-Datum-Riegel von required_create_fields_halt().)
	 *
	 * Rechnet im Zeitfenster des Gastgebers (start_timezone-Arg, sonst Site-Zeitzone), damit
	 * "heute" nicht dadurch kippt, dass der Server in einer anderen Zeitzone sitzt. Eine genannte
	 * Uhrzeit wird einbezogen; nennt der Gastgeber nur einen Tag, gilt er bis zum Ende seines
	 * Tages als offen (die Uhrzeit darf er danach waehlen). Ein Parse-Fehler antwortet mit
	 * false ("nicht nachweislich vergangen"), damit ein kaputtes Datum nie als Vorwand dient.
	 *
	 * @param string $date_ymd Canonical "Y-m-d" (Ausgabe von parse_start_date_expression()).
	 * @param string $time_raw Roher Uhrzeit-Text, optional (parse_start_time_expression()).
	 * @param string $tz_raw   IANA-Zeitzone, optional.
	 * @return bool
	 */
	private static function agent_live_date_is_past( $date_ymd, $time_raw = '', $tz_raw = '' ) {
		// #E-054 / M2: resolve through the codebase timezone normaliser
		// (resolve_schedule_timezone() → WiEventSchedule::make_dtz()) instead of a raw
		// new DateTimeZone(). A raw constructor threw on legacy numeric offsets ("-5",
		// "UTC+2") and silently fell back to UTC, drifting the host's "today" by the
		// server's clock. Empty falls back to the site timezone inside the normaliser;
		// the return value stays a valid DateTimeZone and never throws.
		$tz = self::resolve_schedule_timezone( null, $tz_raw );
		try {
			$parsed_time = self::parse_start_time_expression( $time_raw );
			$clock       = ( 'ok' === $parsed_time['status'] ) ? (string) $parsed_time['value'] : '23:59:59';
			$start       = new DateTime( $date_ymd . ' ' . $clock, $tz );
			$now         = new DateTime( 'now', $tz );
			return $start < $now;
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Validate an agent-supplied host_info value (#A1371). Same rule as the other agent
	 * sanitizers: nothing to write is answered with '' so the caller writes nothing at all.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Single-line text, or ''.
	 */
	public static function sanitize_agent_host_info_arg( $raw ) {
		if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) {
			return '';
		}
		$text = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $raw ) ) );
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 300 ) {
			$text = rtrim( mb_substr( $text, 0, 300 ) );
		}
		return $text;
	}

	/**
	 * Write the host's credibility line into the host block of the registration page (#A1371).
	 *
	 * The field, the allowlist and three render paths already existed (lp_host_info: the three
	 * classic registration templates and the reg_host_info block/shortcode) — only the value
	 * never arrived. Measured on staging: 0 of 194 campaigns carried one, while the chat asks
	 * every host for it and ticks it off in the facts panel.
	 *
	 * Never overwrites text the host wrote himself.
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param string $text    Raw credibility line.
	 * @return bool True when something was written.
	 */
	private static function apply_host_info( $webinar, $text ) {
		$text = self::sanitize_agent_host_info_arg( $text );
		if ( ! is_object( $webinar ) || '' === $text ) {
			return false;
		}
		if ( ! in_array( 'lp_host_info', self::journey_copy_text_keys(), true ) ) {
			return false;
		}
		$current = isset( $webinar->lp_host_info ) ? trim( wp_strip_all_tags( (string) $webinar->lp_host_info ) ) : '';
		if ( '' !== $current ) {
			return false;
		}
		$webinar->lp_host_info = $text;
		return true;
	}

	/**
	 * Write the host's offer line ("Dein Angebot in einem Satz") onto the campaign.
	 *
	 * Same rules as apply_host_info(): nothing to write answers with false, the value is
	 * single-line plain text (tags stripped, 300 chars max) and never overwrites text the
	 * host wrote himself.
	 *
	 * @param object $webinar Campaign object (by ref).
	 * @param string $text    Raw offer line.
	 * @return bool True when something was written.
	 */
	private static function apply_offer_description( $webinar, $text ) {
		$text = self::sanitize_agent_offer_description_arg( $text );
		if ( ! is_object( $webinar ) || '' === $text ) {
			return false;
		}
		if ( ! in_array( 'lp_offer_description', self::journey_copy_text_keys(), true ) ) {
			return false;
		}
		$current = isset( $webinar->lp_offer_description ) ? trim( wp_strip_all_tags( (string) $webinar->lp_offer_description ) ) : '';
		if ( '' !== $current ) {
			return false;
		}
		$webinar->lp_offer_description = $text;
		return true;
	}

	/**
	 * Validate an agent-supplied offer_description value. Nothing to write is answered
	 * with '' so the caller writes nothing at all.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return string Single-line text, or ''.
	 */
	private static function sanitize_agent_offer_description_arg( $raw ) {
		if ( ! is_string( $raw ) && ! is_numeric( $raw ) ) {
			return '';
		}
		$text = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $raw ) ) );
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > 300 ) {
			$text = rtrim( mb_substr( $text, 0, 300 ) );
		}
		return $text;
	}

	private static function parse_language_from_intent( $intent ) {
		$intent = (string) $intent;
		if ( '' === $intent ) {
			return '';
		}
		// 1. Ausdrücklicher Marker gewinnt (Fakten-Panel-Wahl).
		if ( false !== stripos( $intent, 'Language:' )
			&& preg_match( '/\bLanguage:\s*([A-Za-zÀ-ÿ_-]{2,20})/u', $intent, $m ) ) {
			$lang = self::sanitize_agent_language_arg( $m[1] );
			if ( '' !== $lang ) {
				return self::normalize_agent_campaign_language( $lang );
			}
		}
		// 2. Kein (lesbarer) Marker: der Satz selbst darf die Sprache nennen — nur wenn genau
		//    eine Sprache darin steht.
		return self::detect_campaign_language_in_text( $intent );
	}

	/**
	 * Validate an agent-supplied duration_minutes arg (#0x, 2026-07-28, campaign #229:
	 * "57 Minuten" was confirmed in chat but webinar_start_duration stayed '60' —
	 * duration_minutes was a recognised "fact" and shown in the facts column, but no
	 * write path for it existed anywhere in the capability kernel). Same never-guess
	 * rule as sanitize_agent_timezone_arg(): empty/zero/non-numeric writes nothing,
	 * and an out-of-range value is rejected outright rather than clamped into range.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return int Whole minutes 1-1440, or 0 when absent/invalid (caller must not write).
	 */
	public static function sanitize_agent_duration_arg( $raw ) {
		if ( null === $raw || '' === $raw ) {
			return 0;
		}
		if ( ! is_numeric( $raw ) ) {
			// MIT EINHEIT GESCHRIEBEN IST NICHT UNGUELTIG (Tobias 2026-08-05, Befund 7).
			//
			// Hier stand nur is_numeric(). "60 Minuten" wurde damit zu 0, "1,5 Stunden" zu 0,
			// "eine Stunde" zu 0 — der Gastgeber hat geantwortet, und die Laenge blieb still auf
			// der 60-Minuten-Vorgabe stehen. Genau so schreiben Menschen eine Dauer auf.
			//
			// Gelesen wird nur, was eindeutig ist: eine Zahl mit einer erkennbaren Einheit, oder
			// eine der wenigen ausgeschriebenen Formen. Komma und Punkt gelten beide als
			// Dezimaltrennung ("1,5 Stunden" = "1.5 hours"). Was danach immer noch nicht als Zahl
			// dasteht, kommt weiterhin als 0 zurueck — der Aufrufer schreibt dann nichts, statt zu
			// raten.
			$minutes = self::parse_duration_expression( $raw );
			return ( $minutes > 0 ) ? $minutes : 0;
		}
		$minutes = (int) round( (float) $raw );
		if ( $minutes < 1 || $minutes > 1440 ) {
			return 0;
		}
		return $minutes;
	}

	/**
	 * Read a written-out duration ("60 Minuten", "1,5 Stunden", "eine Stunde") into whole minutes.
	 *
	 * Same never-guess rule as the sanitizers around it: only shapes that carry their own unit or
	 * are a fixed phrase count. A bare word without a unit ("lang", "kurz") stays 0.
	 *
	 * @param mixed $raw Raw arg value.
	 * @return int Whole minutes 1-1440, or 0 when the text names no readable length.
	 */
	private static function parse_duration_expression( $raw ) {
		if ( ! is_string( $raw ) ) {
			return 0;
		}
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $raw ), 'UTF-8' ) : strtolower( trim( $raw ) );
		if ( '' === $text ) {
			return 0;
		}
		// Fixed phrases people actually type, in both languages of the assistant.
		$phrases = array(
			'eine stunde'         => 60,
			'1 stunde'            => 60,
			'one hour'            => 60,
			'an hour'             => 60,
			'eine halbe stunde'   => 30,
			'halbe stunde'        => 30,
			'half an hour'        => 30,
			'anderthalb stunden'  => 90,
			'eineinhalb stunden'  => 90,
			'zwei stunden'        => 120,
			'two hours'           => 120,
		);
		foreach ( $phrases as $phrase => $mins ) {
			if ( false !== strpos( $text, $phrase ) ) {
				return $mins;
			}
		}
		// "1:30 h" / "1:30 Stunden" — a clock-shaped length.
		if ( preg_match( '/(?<!\d)(\d{1,2}):([0-5]\d)\s*(?:h|std|stunden?|hours?|hrs?)\b/u', $text, $m ) ) {
			$mins = ( (int) $m[1] * 60 ) + (int) $m[2];
			return ( $mins >= 1 && $mins <= 1440 ) ? $mins : 0;
		}
		// A number plus a unit. Comma and dot both mean the decimal point here.
		if ( preg_match( '/(\d{1,4}(?:[.,]\d{1,2})?)\s*(minuten|minute[ns]?|minutes?|mins?|min|stunden|stunde|std\.?|hours?|hrs?|h)\b/u', $text, $m ) ) {
			$value = (float) str_replace( ',', '.', $m[1] );
			$unit  = $m[2];
			$mins  = ( 0 === strpos( $unit, 'm' ) ) ? $value : ( $value * 60 );
			$mins  = (int) round( $mins );
			return ( $mins >= 1 && $mins <= 1440 ) ? $mins : 0;
		}
		return 0;
	}

	/**
	 * Read the ACTUAL stored webinar duration back off a campaign object, never the
	 * intent (#0x, same rule as start_time_written/start_timezone_written). Mirrors the
	 * priority wi_mail_notif_campaign_duration_minutes() already uses at send time —
	 * auto_video_length (Evergreen recorded length) wins over webinar_start_duration
	 * (Live) — so this reports exactly the value every reminder/ICS/thank-you reader
	 * will actually use, not merely whichever field this call happened to touch.
	 *
	 * @param object|null $webinar Campaign data object.
	 * @return int Minutes, or 0 when neither field is set.
	 */
	private static function agent_duration_written( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return 0;
		}
		if ( ! empty( $webinar->auto_video_length ) && (int) $webinar->auto_video_length > 0 ) {
			return (int) $webinar->auto_video_length;
		}
		if ( ! empty( $webinar->webinar_start_duration ) && (int) $webinar->webinar_start_duration > 0 ) {
			return (int) $webinar->webinar_start_duration;
		}
		return 0;
	}

	/**
	 * Which clock a relative "in N days" request is counted on (#0ü3, 2026-07-29).
	 *
	 * apply_start_offset_days() counted from wp_timezone() — the SERVER's clock — while
	 * the host means his own. On staging both happen to be America/Panama, which is why
	 * this stayed invisible next to #0t/#0ü2. Measured on the deployed 4.16.738 at
	 * 02:42 Panama: a campaign in Pacific/Honolulu was still on the 28th, yet "in 5 days"
	 * was written as 08-03 instead of 08-02 — a full day late for the host, and the
	 * public registration page shows that date.
	 *
	 * Priority: timezone given in THIS call (create, where it is written afterwards) >
	 * timezone already stored on the campaign (configure/improve) > site timezone, which
	 * is exactly the previous behaviour when neither is known.
	 *
	 * Goes through WiEventSchedule::make_dtz(), the same normaliser every other date
	 * reader uses (legacy numeric offsets like "-5", "UTC+2", city aliases) — no second
	 * timezone logic, same rule as sync_event_start_gmt().
	 *
	 * @param object $webinar  Campaign.
	 * @param string $timezone Raw timezone from the current call, may be empty.
	 * @return DateTimeZone
	 */
	private static function resolve_schedule_timezone( $webinar, $timezone = '' ) {
		$raw = trim( (string) $timezone );
		if ( '' === $raw && is_object( $webinar ) && ! empty( $webinar->webinar_timezone ) ) {
			$raw = trim( (string) $webinar->webinar_timezone );
		}
		if ( class_exists( 'WiEventSchedule' ) ) {
			return WiEventSchedule::make_dtz( $raw );
		}
		if ( '' !== $raw ) {
			try {
				return new DateTimeZone( $raw );
			} catch ( Throwable $e ) {
				// fall through to the site timezone
			}
		}
		return function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	}

	/**
	 * @param object $webinar  Campaign.
	 * @param int    $days     Offset days from now (0 = leave webinar_date untouched).
	 * @param string $time     Optional raw clock-time expression, see parse_start_time_expression().
	 *                         A status "ok" parse always wins and is written; otherwise an existing
	 *                         plausible stored time is left untouched, and only a campaign with no
	 *                         time on record yet gets a neutral default.
	 * @param string $timezone Optional IANA id from THIS call (#0ü3) — the campaign timezone is
	 *                         written a few lines after every call site, so it has to be handed in
	 *                         to be counted on. Empty = fall back to the stored one, then the site.
	 * @param string $date     Optional absolute date, see parse_start_date_expression() (#E-054).
	 *                         A date the host NAMED beats a day count the model had to invent, so
	 *                         a status "ok" parse wins over $days. Last parameter on purpose: every
	 *                         existing four-argument call stays valid, unchanged.
	 */
	public static function apply_start_offset_days( $webinar, $days, $time = '', $timezone = '', $date = '' ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$days        = max( 0, min( 90, (int) $days ) );
		$parsed_date = self::parse_start_date_expression( $date );
		// #E-055 (2026-08-04): an EVERGREEN campaign carries the literal marker 'AUTO' in
		// webinar_date, and webinarignition_is_auto() is nothing but that comparison — read in 249
		// places (registration form, lead table, reminders, funnel, room, grid). Writing a calendar
		// day here stopped a campaign from being evergreen in one step: measured in memory on
		// staging campaign 10, is_auto yes -> no and the lead table flipping from
		// webinarignition_leads_evergreen to webinarignition_leads, so new sign-ups would land in a
		// different table than the people already registered. Guarding BOTH write branches on
		// purpose: the same damage was already reachable through improve + start_offset_days long
		// before a date argument existed. Same bail-out shape as sync_event_start_gmt() below and
		// the "'auto' !== $type" guard in the create branch above — no new kind of check.
		$keeps_auto_date = ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar ) )
			|| self::webinar_is_evergreen( $webinar );
		if ( ! $keeps_auto_date && 'ok' === $parsed_date['status'] ) {
			// #E-054: counted on the campaign's own clock, the same one the relative branch below
			// uses — a bare calendar day must not drift by one because the server sits elsewhere.
			$tz = self::resolve_schedule_timezone( $webinar, $timezone );
			$dt = new DateTime( $parsed_date['value'] . ' 00:00:00', $tz );
			$webinar->webinar_date        = $dt->format( 'm-d-Y' );
			$webinar->webinar_date_submit = $dt->format( 'm-d-Y' );
		} elseif ( ! $keeps_auto_date && $days > 0 ) {
			$tz = self::resolve_schedule_timezone( $webinar, $timezone );
			$dt = new DateTime( 'now', $tz );
			$dt->modify( '+' . $days . ' days' );
			$webinar->webinar_date = $dt->format( 'm-d-Y' );
			// #0t (2026-07-28, webinar #222): webinar_date_submit is the field the schedule
			// parser and admin form actually read (WiEventSchedule / the "m-d-Y h:i A" POST
			// parsing in class.WebinarignitionPowerupsShortcodes.php) — leaving it stale produced
			// two different dates for the same campaign (webinar_date 07-29-2026 vs
			// webinar_date_submit 07-30-2026, one day apart, for the very same "in 1 day" request).
			$webinar->webinar_date_submit = $dt->format( 'm-d-Y' );
		}

		// #0t (2026-07-28, webinar #222 "12h panama TZ" -> stored 08:32 AM; guitar webinar
		// "in 14 days" -> correct date but 12:08 PM): this used to always stamp
		// DateTime('now')->format('h:i A') here — whatever moment the agent happened to run
		// at — even when the host asked for a specific clock time, while the agent told the
		// host "I set that". A resolved start_time now always wins; otherwise an already-
		// plausible stored time is left untouched; only a campaign with no time on record yet
		// gets a neutral default. Never the wall clock.
		$parsed = self::parse_start_time_expression( $time );
		if ( 'ok' === $parsed['status'] ) {
			$webinar->webinar_start_time        = $parsed['value'];
			$webinar->webinar_start_time_submit = $parsed['value'];
		} elseif ( ! self::has_plausible_start_time( $webinar ) ) {
			$webinar->webinar_start_time        = '10:00 AM';
			$webinar->webinar_start_time_submit = '10:00 AM';
		}

		if ( empty( $webinar->webinar_switch ) ) {
			$webinar->webinar_switch = 'countdown';
		}
	}

	/**
	 * Keep the canonical UTC instant in step with the legacy date/time fields (#0ü2).
	 *
	 * apply_start_offset_days() writes webinar_date / webinar_start_time and the
	 * start_timezone arg writes webinar_timezone — but nothing in this class ever
	 * touched webinar_event_start_gmt, which only the admin save path in callback2.php
	 * recomputed. The reminder gate reads that GMT field (wi_mail_notif_live_start_ts())
	 * while the reminder planner parses the legacy fields, so an agent-set date left the
	 * two clocks apart: measured 2026-07-29 on staging, 10 live campaigns diverged by up
	 * to 12 days (#234 was built the same day, so this is not a legacy-only leftover).
	 * Uses the same WiEventSchedule kernel the admin save uses — no second date logic.
	 *
	 * Deliberately NOT run on every save: only after this call actually changed the
	 * date, time or timezone. Existing campaigns keep their stored moment until the
	 * host (or a decided one-off repair) moves it — participants are attached to it.
	 *
	 * @param object $webinar Campaign data object (mutated in place).
	 * @return bool True when the canonical instant was written.
	 */
	public static function sync_event_start_gmt( $webinar ) {
		if ( ! is_object( $webinar ) || ! class_exists( 'WiEventSchedule' ) ) {
			return false;
		}
		if ( self::webinar_is_evergreen( $webinar ) ) {
			return false;
		}
		$date = isset( $webinar->webinar_date ) ? (string) $webinar->webinar_date : '';
		$time = isset( $webinar->webinar_start_time ) ? (string) $webinar->webinar_start_time : '';
		if ( '' === $date || '' === $time || 'AUTO' === $date ) {
			return false;
		}
		$duration = isset( $webinar->webinar_start_duration ) ? (int) $webinar->webinar_start_duration : 60;
		$tz       = isset( $webinar->webinar_timezone ) ? (string) $webinar->webinar_timezone : '';
		$event    = WiEventSchedule::prepare_live_event( $date, $time, $tz, $duration );
		// Since 2026-11-07 the kernel refuses an unreadable date or time and returns null:
		// report "no instant" instead of reaching into null.
		if ( ! is_array( $event ) || empty( $event['webinar_event_start_gmt'] ) ) {
			return false;
		}
		$webinar->webinar_event_start_gmt = $event['webinar_event_start_gmt'];
		$webinar->webinar_timezone        = $event['webinar_timezone'];
		return true;
	}

	/**
	 * Move the reminder schedule with the event the agent just changed (#A1301).
	 *
	 * sync_event_start_gmt() above keeps the canonical instant in step, but the five
	 * reminder slots store their OWN absolute date/time fields and nothing in this class
	 * ever recomputed them. Only the admin save in callback2.php did, through
	 * wi_mail_notif_on_event_schedule_sync(). Measured 2026-07-29 on staging campaign 233:
	 * the agent moved the start from 10:00 to 16:00 — "one hour before" stayed at 09:00 and
	 * "we are live" stayed at 10:00, i.e. the live mail would have gone out six hours before
	 * the webinar. Same function as the admin save, no second scheduling logic.
	 *
	 * The function skips evergreen campaigns, slots that are off, and slots the host set to
	 * a manual time. Where registrants exist it also raises the re-notification flag that
	 * Tab 1 already reads — which is how the host gets the "reminders are not yet re-sent"
	 * banner after an agent change, without a second banner being built.
	 *
	 * @param object $webinar Campaign data object.
	 * @return object Campaign data (the reschedule helper may hand back a new object).
	 */
	public static function sync_reminder_schedule_to_event( $webinar ) {
		if ( ! is_object( $webinar ) || ! function_exists( 'wi_mail_notif_on_event_schedule_sync' ) ) {
			return $webinar;
		}
		$synced = wi_mail_notif_on_event_schedule_sync( $webinar, null );
		return is_object( $synced ) ? $synced : $webinar;
	}

	/**
	 * The reminder slot fields sync_reminder_schedule_to_event() rewrites (#A1301).
	 *
	 * They are a CONSEQUENCE of a date change, not something the host asked for, so they
	 * stay out of the reported change list (P126: report the result, not a field dump) and
	 * are stated in one plain sentence instead — see reminder_schedule_readback().
	 *
	 * @return string[]
	 */
	public static function reminder_slot_schedule_keys() {
		$keys = array();
		for ( $num = 1; $num <= 5; $num++ ) {
			$keys[] = 'email_notiff_date_' . $num;
			$keys[] = 'email_notiff_time_' . $num;
		}
		return $keys;
	}

	/**
	 * Snapshot of the reminder slot date/time fields, for before/after comparison (#A1310).
	 *
	 * sync_reminder_schedule_to_event() is a no-op on evergreen campaigns, on slots that are
	 * off and on slots the host timed by hand. Calling it is therefore no proof that anything
	 * moved — only this comparison is. Used so the chat says "moved" only when it did.
	 *
	 * @param object $webinar Campaign data object.
	 * @return array<string,string> Field name => stored value.
	 */
	public static function reminder_schedule_signature( $webinar ) {
		$sig = array();
		if ( ! is_object( $webinar ) ) {
			return $sig;
		}
		foreach ( self::reminder_slot_schedule_keys() as $key ) {
			$sig[ $key ] = isset( $webinar->{$key} ) ? (string) $webinar->{$key} : '';
		}
		return $sig;
	}

	/**
	 * Read the reminder schedule back from the stored campaign (#A1301).
	 *
	 * Never the intent: this reads what is actually saved, so the chat can name the new
	 * reminder times instead of claiming the reminders "were adjusted".
	 *
	 * @param object $webinar Campaign data object (fresh read).
	 * @return array<int,string> Slot number => "MM-DD-YYYY HH:MM", only for slots that are on.
	 */
	public static function reminder_schedule_readback( $webinar ) {
		$out = array();
		if ( ! is_object( $webinar ) ) {
			return $out;
		}
		for ( $num = 1; $num <= 5; $num++ ) {
			$on = isset( $webinar->{"email_notiff_{$num}"} ) ? (string) $webinar->{"email_notiff_{$num}"} : 'off';
			if ( 'on' !== $on ) {
				continue;
			}
			$date = isset( $webinar->{"email_notiff_date_{$num}"} ) ? (string) $webinar->{"email_notiff_date_{$num}"} : '';
			$time = isset( $webinar->{"email_notiff_time_{$num}"} ) ? (string) $webinar->{"email_notiff_time_{$num}"} : '';
			if ( '' === $date || '' === $time ) {
				continue;
			}
			$out[ $num ] = $date . ' ' . $time;
		}
		return $out;
	}

	/**
	 * How many registrants still hold the OLD event time (#A1301, P134 step 5).
	 *
	 * Reuses the count Tab 1 uses for its re-notification banner, so the chat and the
	 * button the host would press cannot disagree.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return int
	 */
	public static function registrants_awaiting_renotify( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! function_exists( 'wi_mail_notif_renotify_ui_lead_count' ) ) {
			return 0;
		}
		return (int) wi_mail_notif_renotify_ui_lead_count( $campaign_id );
	}

	/**
	 * Does this site serve its pages over https? (#FUND-http-frame, 2026-09-29)
	 *
	 * The room page is what frames the checkout, so the site's own scheme decides whether an
	 * http frame is even allowed. home_url() is read first (the canonical address, also true in
	 * CLI/cron where is_ssl() cannot see a request), is_ssl() afterwards for a site that is
	 * reached over https while its configured address still says http.
	 *
	 * @return bool
	 */
	private static function commerce_site_is_https() {
		$home = strtolower( (string) home_url( '/' ) );
		if ( 0 === strpos( $home, 'https://' ) ) {
			return true;
		}
		return function_exists( 'is_ssl' ) ? (bool) is_ssl() : false;
	}

	/**
	 * THE one normalizer for a checkout address the host typed (#FUND-http-frame, 2026-09-29).
	 *
	 * A host types "shop.example.com/checkout" without a scheme; WordPress' own esc_url_raw()
	 * then completes it to "http://…", while the console's analysis (wi_woo_cta_coupon_analyze_url())
	 * completes it to "https://…". Analysis and write therefore disagreed, and the room carried an
	 * http address on an https site — an http frame is blocked by the browser as mixed content, so
	 * the participant saw an empty offer.
	 *
	 * The rule (unchanged, just now in ONE place): only a value that really looks like a host
	 * (it contains a dot and carries no scheme) is completed, and it is completed to https —
	 * never to http. Everything else (empty, a bare word, a relative "/checkout/") stays as it
	 * is and is judged by the caller. esc_url_raw() still runs last, so the value keeps exactly
	 * the filtering it had.
	 *
	 * wi_woo_cta_coupon_analyze_url() (inc/wi-woo-cta-coupon.php) delegates here, so console and
	 * kernel cannot drift apart again.
	 *
	 * @param string $url Raw value from a field.
	 * @return string
	 */
	public static function commerce_normalize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) && false !== strpos( $url, '.' ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}
		return esc_url_raw( $url );
	}

	/**
	 * Digistore / Woo / URL commerce preset (#A1135 ★ A · #woo-cta-coupon 2026-09-28).
	 *
	 * Required: provider + url. Every further key is OMITTED when empty, so a legacy
	 * {provider,url} frame sanitizes to exactly the same array as before — no migration,
	 * no shape churn on campaigns that already carry one.
	 *
	 *   provider  digistore|woo|url
	 *   url       checkout URL
	 *   window    {start:"Y-m-d H:i", end:"Y-m-d H:i"} — how long the webinar price holds
	 *   products  [int, …] — ordered, UNBOUNDED list of WooCommerce product ids
	 *   coupon    {code, amount, type, mode, codes} — the voucher, valid only in the webinar
	 *
	 * @param mixed $raw Raw frame.
	 * @return array
	 */
	public static function sanitize_commerce_frame( $raw ) {
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$provider = isset( $raw['provider'] ) ? sanitize_key( (string) $raw['provider'] ) : '';
		// #FUND-http-frame (2026-09-29): the address is normalized HERE, in the one sanitizer
		// every write path goes through — the SAME rule the console's analysis uses
		// (wi_woo_cta_coupon_analyze_url() delegates to commerce_normalize_url()). Before, the
		// analysis completed a scheme-less "shop.example.com/checkout" to https:// while the
		// stored field went through esc_url_raw() alone, which completes it to http:// — the
		// room then carried an http address on an https page (a frame would be blocked as
		// mixed content, the participant saw an empty offer). What is analyzed is what is
		// written.
		$url      = isset( $raw['url'] ) ? self::commerce_normalize_url( (string) $raw['url'] ) : '';
		if ( ! in_array( $provider, array( 'digistore', 'woo', 'url' ), true ) || '' === $url ) {
			return array();
		}
		$frame = array(
			'provider' => $provider,
			'url'      => $url,
		);

		$window = self::sanitize_commerce_window( isset( $raw['window'] ) ? $raw['window'] : null );
		if ( ! empty( $window ) ) {
			$frame['window'] = $window;
		}
		$products = self::sanitize_commerce_products( isset( $raw['products'] ) ? $raw['products'] : null );
		if ( ! empty( $products ) ) {
			$frame['products'] = $products;
		}
		$coupon = self::sanitize_commerce_coupon( isset( $raw['coupon'] ) ? $raw['coupon'] : null );
		if ( ! empty( $coupon ) ) {
			$frame['coupon'] = $coupon;
		}
		// #affiliate (2026-09-29, Tobias): the host's affiliate ID travels with the preset. The key
		// is copied ONLY when the caller really carries it — a caller that does not ask about the ID
		// (a chat turn changing the price, a stored preset re-applied) must not be able to delete
		// the host's answer, and an EMPTY value is a real answer ("no affiliate ID"), so the key
		// being present is what counts, not its content.
		if ( array_key_exists( 'affiliate', $raw ) ) {
			$frame['affiliate'] = self::commerce_affiliate_id( isset( $raw['affiliate'] ) ? $raw['affiliate'] : '' );
		}
		// #K2-offer-card (2026-09-30, Tobias): "Da auf jeden Fall mal die Option, die lange
		// Beschreibung auszublenden, damit diese Offer kompakt in einem Bild bleibt." The host's
		// answer travels with the preset by the SAME rule as the affiliate ID: the key being present
		// is what counts, so a caller that does not ask about it (a chat turn changing the price, a
		// stored preset re-applied) can never turn his chosen card back into the long one.
		if ( array_key_exists( 'card', $raw ) ) {
			$frame['card'] = self::commerce_card_mode( isset( $raw['card'] ) ? $raw['card'] : '' );
		}
		// #CTA-zwei Teil 2 (2026-10-02, Tobias): "Knopf auch unten fest anzeigen, während der
		// Besucher das Angebot sieht." Same rule as the card/affiliate keys: the key being present is
		// what counts, so a caller that does not ask about it (a chat turn changing the price, a
		// stored preset re-applied) can never turn his chosen switch back off.
		if ( array_key_exists( 'sticky', $raw ) ) {
			$frame['sticky'] = self::commerce_sticky_mode( isset( $raw['sticky'] ) ? $raw['sticky'] : '' );
		}
		// #einspaltig-notizen (Tobias 2026-10-16, Prüfer-Fund 4): "Ich habe sie nicht gebraucht. Aus
		// meiner Sicht können sie jetzt erstmal weg … aber natürlich nicht programmatisch weg,
		// sondern über irgendeine Einstellung, dass der Admin sie wieder zurückstellen kann."
		//
		// Die zwei Notiz-Kästen im Same-Page-Checkout sind standardmäßig AUS. Damit der Host sie
		// wirklich zurückholen kann, muss der Schalter einen SETZER haben — ein Leser ohne Schreiber
		// ist keine Einstellung, sondern eine Behauptung. Genau dieselbe Reise-Regel wie bei
		// card/sticky/affiliate: der Schlüssel wandert nur, wenn der Aufrufer ihn wirklich nennt.
		if ( array_key_exists( 'same_page_notes', $raw ) ) {
			$frame['same_page_notes'] = self::wi_switch_word( isset( $raw['same_page_notes'] ) ? $raw['same_page_notes'] : '' );
		}
		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends): "Keine Leiter ... Die kannst du optional
		// machen. Machst du auch wieder ein kleines Bildchen hin." Die STUFEN-ANSICHT wird damit eine
		// ausdrueckliche Option. Dieselbe Reise-Regel wie bei allen Schaltern: der Schluessel wandert
		// nur, wenn der Aufrufer ihn wirklich nennt — fehlt er, gilt die sichere Richtung (einzeln).
		if ( array_key_exists( 'ladder', $raw ) ) {
			$frame['ladder'] = self::wi_switch_word( isset( $raw['ladder'] ) ? $raw['ladder'] : '' );
		}
		// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "Aber es sollte einfach am Ende einen
		// NEUEN CTA anlegen." Das Flag entscheidet, ob ein früherer WI-CTA in place aktualisiert
		// werden darf. Es reist wie die Schlüssel oben nur, wenn der Aufrufer es wirklich nennt —
		// und die Abwesenheit bedeutet NEUER CTA, nie "aktualisieren" (die sichere Richtung).
		if ( array_key_exists( 'update_current', $raw ) ) {
			$raw_flag = isset( $raw['update_current'] ) ? $raw['update_current'] : '';
			// Der Switch-Leser ist eine globale Funktion des Geschwister-Files; fehlt er in einem
			// verkrüppelten Build, gilt die sichere Richtung "neuer CTA" statt eines Fatals.
			$is_on = function_exists( 'wi_woo_cta_coupon_switch_is_on' )
				? wi_woo_cta_coupon_switch_is_on( $raw_flag )
				: ( ! in_array( (string) $raw_flag, array( '', '0', 'false', 'no', 'off' ), true ) );
			$frame['update_current'] = $is_on ? '1' : '';
		}
		// #email-readonly (2026-10-08, Tobias): "option read-only email, default ON." Gleiche Regel
		// wie card/sticky/update_current: der Schluessel reist nur, wenn der Aufrufer ihn nennt.
		if ( array_key_exists( 'email_readonly', $raw ) ) {
			$raw_flag = isset( $raw['email_readonly'] ) ? $raw['email_readonly'] : '';
			$is_on = function_exists( 'wi_woo_cta_coupon_switch_is_on' )
				? wi_woo_cta_coupon_switch_is_on( $raw_flag )
				: ( ! in_array( (string) $raw_flag, array( '', '0', 'false', 'no', 'off' ), true ) );
			$frame['email_readonly'] = $is_on ? '1' : '';
		}
		// #CTA-frage (Tobias 2026-10-14): "dann muss es fragen welchen überschreiben und bei nicht
		// angehakt einen neuen CTA anlegen." The console ASKS which CTA may be overwritten and
		// hands the host's answer along as a plain slot number:
		//
		//   1..50  a live CTA slot (the panel lists them with tab name, content and state),
		//   0      the ONE offer box an Auto-Webinar campaign shows (auto_action_copy).
		//
		// The key being PRESENT is what counts — a caller that never asks this question (the agent,
		// an older panel, a stored preset) leaves the run planning its own slot exactly as before.
		// A value that is not a number, or names no slot, is dropped (the safe direction: no choice).
		if ( array_key_exists( 'target_slot', $raw ) ) {
			$target_slot = self::commerce_target_slot_int( $raw['target_slot'] );
			if ( null !== $target_slot ) {
				$frame['target_slot'] = $target_slot;
			}
		}
		return $frame;
	}

	/**
	 * One slot number as the host may name it (#CTA-frage, Tobias 2026-10-14), or null.
	 *
	 * Only a plain number between 0 and 50 can name a slot: 0 is the Auto-Webinar offer box, and 50
	 * is the same ceiling the slot planner walks (commerce_live_slot_plan()). Everything else —
	 * a word, an array, a negative number, a number past the ceiling — is not a choice and returns
	 * null, so the caller keeps today's behaviour instead of writing into a made-up slot.
	 *
	 * @param mixed $raw Raw value (frame key or request field).
	 * @return int|null
	 */
	private static function commerce_target_slot_int( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return null;
		}
		$value = trim( (string) $raw );
		if ( '' === $value || ! preg_match( '/^\d+$/', $value ) ) {
			return null;
		}
		$slot = (int) $value;
		return ( $slot >= 0 && $slot <= 50 ) ? $slot : null;
	}

	/**
	 * Which slot the host picked in the console, read from the ONE place that really carries it
	 * (#CTA-frage, Tobias 2026-10-14).
	 *
	 * Two doors, in this order:
	 *
	 *   1. the frame key `target_slot` — the clean one. Every caller that can name a slot (the
	 *      agent, a future tool, a test) sets it in the frame it hands to apply_commerce_frame().
	 *   2. the console's own build request: `target_slot` in the POST of the admin-ajax call.
	 *      WHY it is read here: the panel's POST → frame bridge is
	 *      wi_woo_cta_coupon_request_frame() (inc/wi-woo-cta-coupon.php) and it copies a FIXED
	 *      list of fields — a new panel field reaches the frame only if that file is edited. This
	 *      package does not own that file, so the console's answer is read here instead, behind
	 *      the narrowest gate that still works:
	 *
	 *        · only inside an admin-ajax request (`wp_doing_ajax()`) — a REST/MCP/CLI caller that
	 *          happens to carry a POST field can never steer a write through this door;
	 *        · only together with the host's own explicit tick (`update_current` = '1'), which the
	 *          panel sends for exactly this run — without it the answer is ignored, and the run
	 *          keeps the safe direction "a NEW CTA";
	 *        · only a plain slot number (see commerce_target_slot_int()).
	 *
	 * Nothing else changes: no field, no tick or no number = null = the plan picks its own slot,
	 * byte-identical to before this existed.
	 *
	 * @param array $frame Sanitized frame (apply_commerce_frame()).
	 * @return int|null
	 */
	private static function commerce_request_target_slot( $frame ) {
		if ( is_array( $frame ) && array_key_exists( 'target_slot', $frame ) ) {
			return self::commerce_target_slot_int( $frame['target_slot'] );
		}
		if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
			return null;
		}
		$ticked = is_array( $frame ) && array_key_exists( 'update_current', $frame ) && '1' === (string) $frame['update_current'];
		if ( ! $ticked ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller (wi_woo_cta_coupon_ajax_build) verified the one-time key in wi_woo_cta_coupon_ajax_guard() before the kernel was reached.
		if ( ! isset( $_POST['target_slot'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- see above.
		return self::commerce_target_slot_int( wp_unslash( $_POST['target_slot'] ) );
	}

	/**
	 * The shape of the offer card the room shows (#K2-offer-card, 2026-09-30, Tobias).
	 *
	 * `short` = the framed product page keeps the picture, the short text, the price and the button
	 * — and hides the long description (and with it the reviews tab, which lives in the same block).
	 * EVERYTHING else — an empty value, an older caller, a word nobody defined — is `full`: the
	 * product page goes out exactly as it always did, so every campaign that never answered this
	 * question is untouched. The safe direction is the old behaviour, never the new one.
	 *
	 * @param mixed $raw Raw value from the frame / the panel / the agent.
	 * @return string 'short'|'full'
	 */
	private static function commerce_card_mode( $raw ) {
		$raw = is_scalar( $raw ) ? strtolower( trim( (string) $raw ) ) : '';
		if ( in_array( $raw, array( 'short', 'compact', 'kurz', '1', 'on', 'yes', 'true' ), true ) ) {
			return 'short';
		}
		return 'full';
	}

	/**
	 * Does the offer's buy button stay pinned under the frame while the participant looks at the
	 * offer? (#CTA-zwei Teil 2, 2026-10-02, Tobias: "Knopf auch unten fest anzeigen, während der
	 * Besucher das Angebot sieht.")
	 *
	 * `1` = yes (the button box sticks to the bottom of the visible area while the offer block is in
	 * view); EVERYTHING else — empty, an older caller, an unknown word — is `''` = no, which is
	 * exactly what the room did before this switch existed. The safe direction is the old behaviour.
	 *
	 * @param mixed $raw Raw value from the frame / the panel / the agent.
	 * @return string '1' when pinned, '' otherwise.
	 */
	private static function commerce_sticky_mode( $raw ) {
		$raw = is_scalar( $raw ) ? strtolower( trim( (string) $raw ) ) : '';
		if ( in_array( $raw, array( '1', 'on', 'yes', 'true', 'sticky', 'fest' ), true ) ) {
			return '1';
		}
		return '';
	}

	/**
	 * The host's affiliate ID, as far as it can be one (#affiliate, 2026-09-29).
	 *
	 * It becomes exactly ONE query parameter of an order URL (see
	 * wi_agent_checkout_apply_affiliate_param()), so what cannot stand in a query parameter has no
	 * business here: tags/control characters are stripped (sanitize_text_field) and whitespace is
	 * removed — every documented spelling (Digistore24's numeric IDs, Freemius' user ids,
	 * CopeCart's usernames) is a single word. The value is NOT restricted to a character set: an
	 * affiliate ID is the host's data, providers spell them differently, and percent-encoding on
	 * the URL is what keeps an unusual one harmless. 100 characters is the cap — no provider
	 * documents a longer one, and this field must never become a place to store something else.
	 *
	 * @param mixed $raw Raw value from the frame / the panel / the agent.
	 * @return string Sanitized ID ('' = none).
	 */
	private static function commerce_affiliate_id( $raw ) {
		$raw = is_scalar( $raw ) ? (string) $raw : '';
		if ( '' === trim( $raw ) ) {
			return '';
		}
		$id = sanitize_text_field( $raw );
		$id = preg_replace( '/\s+/', '', (string) $id );
		$id = trim( (string) $id );
		if ( strlen( $id ) > 100 ) {
			$id = substr( $id, 0, 100 );
		}
		return $id;
	}

	/**
	 * The window in which the webinar price holds (#woo-cta-coupon).
	 *
	 * Accepts {start,end} / {from,to}, or ONE string ("2026-10-01 20:00 - 2026-10-01 21:00").
	 * Only ABSOLUTE dates are accepted — "in 2 hours" is never guessed into a deadline.
	 * Both ends are stored as "Y-m-d H:i" in the SITE timezone, the clock the host set the
	 * webinar to; the S-side check compares on the minute (§5 of the preset).
	 *
	 * @param mixed $raw Raw window.
	 * @return array{start?:string,end?:string}
	 */
	private static function sanitize_commerce_window( $raw ) {
		$start = '';
		$end   = '';
		if ( is_object( $raw ) ) {
			// The stored field may come back as an object (#FUND1) — a caller re-applying the
			// stored preset must not lose its window over the storage shape.
			$raw = self::commerce_field_to_array( $raw );
		}
		if ( is_array( $raw ) ) {
			$start = self::sanitize_commerce_datetime( isset( $raw['start'] ) ? $raw['start'] : ( isset( $raw['from'] ) ? $raw['from'] : '' ) );
			$end   = self::sanitize_commerce_datetime( isset( $raw['end'] ) ? $raw['end'] : ( isset( $raw['to'] ) ? $raw['to'] : '' ) );
		} elseif ( is_string( $raw ) ) {
			// Split only on a separator with whitespace around it, or on ',' / '|'. A bare '-'
			// sits INSIDE a date ("2026-10-01"), so it must never tear the string apart.
			$parts = preg_split( '/\s*(?:,|\|)\s*/', $raw );
			if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
				$parts = preg_split( '/\s+(?:-|–|—|bis|to|until)\s+/i', $raw );
			}
			if ( is_array( $parts ) && count( $parts ) >= 2 ) {
				$start = self::sanitize_commerce_datetime( $parts[0] );
				$end   = self::sanitize_commerce_datetime( $parts[1] );
			}
		}
		$out = array();
		if ( '' !== $start ) {
			$out['start'] = $start;
		}
		if ( '' !== $end ) {
			$out['end'] = $end;
		}
		return $out;
	}

	/**
	 * @param mixed $value Raw "YYYY-MM-DD[ HH:MM]".
	 * @return string '' when it is not an absolute, real date.
	 */
	private static function sanitize_commerce_datetime( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?$/', $value, $m ) ) {
			return '';
		}
		$hour   = ( isset( $m[4] ) && '' !== $m[4] ) ? (int) $m[4] : 0;
		$minute = ( isset( $m[5] ) && '' !== $m[5] ) ? (int) $m[5] : 0;
		if ( $hour > 23 || $minute > 59 ) {
			return '';
		}
		$normalized = sprintf( '%04d-%02d-%02d %02d:%02d', (int) $m[1], (int) $m[2], (int) $m[3], $hour, $minute );
		$tz         = function_exists( 'wp_timezone' ) ? wp_timezone() : null;
		if ( $tz instanceof DateTimeZone ) {
			$date = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $normalized, $tz );
			// createFromFormat ROLLS an impossible date (2026-02-30) into March instead of
			// failing — so compare the rendered value back, not just the object.
			if ( ! ( $date instanceof DateTimeImmutable ) || $date->format( 'Y-m-d H:i' ) !== $normalized ) {
				return '';
			}
		}
		return $normalized;
	}

	/**
	 * Ordered, UNBOUNDED list of WooCommerce product ids (#woo-cta-coupon).
	 *
	 * Deliberately a LIST — never a product_1 / product_2 / product_3 field schema. The
	 * data model has no upper bound, so the picker can grow without a migration; how many
	 * the console SHOWS is an interface question, not a storage one.
	 *
	 * @param mixed $raw Array of ids / objects with id, or a comma/space separated string.
	 * @return int[]
	 */
	private static function sanitize_commerce_products( $raw ) {
		$list = array();
		if ( is_object( $raw ) ) {
			// Stored preset re-applied (#FUND1): an object is the same list of ids.
			$raw = self::commerce_field_to_array( $raw );
		}
		if ( is_string( $raw ) ) {
			$list = preg_split( '/[^0-9]+/', $raw );
		} elseif ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				if ( is_array( $item ) ) {
					$item = isset( $item['id'] ) ? $item['id'] : ( isset( $item['product_id'] ) ? $item['product_id'] : 0 );
				}
				$list[] = $item;
			}
		}
		if ( empty( $list ) || ! is_array( $list ) ) {
			return array();
		}
		$out = array();
		foreach ( $list as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$id = absint( (string) $item );
			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * The voucher description of the webinar offer. Nothing is created here — this is
	 * only the shape handed along (to the CTA URL and to the shop-side bridge call).
	 *
	 * @param mixed $raw Raw coupon.
	 * @return array
	 */
	private static function sanitize_commerce_coupon( $raw ) {
		if ( is_object( $raw ) ) {
			// Stored preset re-applied (#FUND1): object or array, the same voucher.
			$raw = self::commerce_field_to_array( $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$amount = isset( $raw['amount'] ) ? (float) str_replace( ',', '.', (string) $raw['amount'] ) : 0.0;
		if ( $amount < 0 ) {
			$amount = 0.0;
		}
		$type  = isset( $raw['type'] ) ? sanitize_key( (string) $raw['type'] ) : '';
		$mode  = isset( $raw['mode'] ) ? sanitize_key( (string) $raw['mode'] ) : '';
		$code  = self::sanitize_coupon_code( isset( $raw['code'] ) ? $raw['code'] : '' );
		$codes = array();
		if ( isset( $raw['codes'] ) ) {
			// The stored code map is a map of product id => code, and it came back as an object on
			// the demo (#FUND1) — same reader, both shapes.
			foreach ( self::commerce_field_to_array( $raw['codes'] ) as $product_id => $one_code ) {
				if ( ! is_scalar( $one_code ) ) {
					continue;
				}
				$product_id = absint( (string) $product_id );
				$one_code   = self::sanitize_coupon_code( $one_code );
				if ( $product_id > 0 && '' !== $one_code ) {
					$codes[ $product_id ] = $one_code;
				}
			}
		}
		if ( '' === $code && $amount <= 0 && empty( $codes ) ) {
			return array();
		}
		$coupon = array(
			'code'   => $code,
			'amount' => round( $amount, 4 ),
			'type'   => in_array( $type, array( 'percent', 'fixed' ), true ) ? $type : 'percent',
			'mode'   => ( 'per_product' === $mode ) ? 'per_product' : 'all',
			'codes'  => $codes,
		);
		// #FUND1: "yes, WebinarIgnition may take my existing coupon with this code over" — a
		// switch, read strictly (an unknown word is never a takeover). Only passed on when it is
		// really ON, so an ordinary preset does not travel with a takeover flag.
		if ( 'on' === self::wi_switch_word( isset( $raw['takeover'] ) ? $raw['takeover'] : null ) ) {
			$coupon['takeover'] = true;
		}
		return $coupon;
	}

	/**
	 * @param mixed $value Raw coupon code.
	 * @return string
	 */
	private static function sanitize_coupon_code( $value ) {
		$value = trim( sanitize_text_field( (string) $value ) );
		if ( '' === $value ) {
			return '';
		}
		$value = (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', $value );
		if ( '' === $value ) {
			return '';
		}
		return ( strlen( $value ) > 50 ) ? substr( $value, 0, 50 ) : $value;
	}

	/**
	 * Window strings ("Y-m-d H:i", site time) → absolute Unix timestamps, so the shop side
	 * compares the minute without needing our timezone.
	 *
	 * @param mixed $window Sanitized window array.
	 * @return array{start_ts?:int,end_ts?:int}
	 */
	public static function commerce_window_timestamps( $window ) {
		$out = array();
		if ( ! is_array( $window ) ) {
			return $out;
		}
		if ( ! empty( $window['start'] ) ) {
			$ts = self::commerce_local_string_to_ts( (string) $window['start'] );
			if ( $ts > 0 ) {
				$out['start_ts'] = $ts;
			}
		}
		if ( ! empty( $window['end'] ) ) {
			$ts = self::commerce_local_string_to_ts( (string) $window['end'] );
			if ( $ts > 0 ) {
				$out['end_ts'] = $ts;
			}
		}
		return $out;
	}

	/**
	 * @param string $value "Y-m-d H:i" in site time.
	 * @return int 0 when unreadable.
	 */
	private static function commerce_local_string_to_ts( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})$/', (string) $value ) ) {
			return 0;
		}
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : null;
		if ( $tz instanceof DateTimeZone ) {
			$date = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', (string) $value, $tz );
			if ( $date instanceof DateTimeImmutable ) {
				return (int) $date->getTimestamp();
			}
		}
		$ts = strtotime( (string) $value );
		return ( false === $ts ) ? 0 : (int) $ts;
	}

	/**
	 * @param string $intent Raw intent.
	 * @return array
	 */
	private static function extract_commerce_frame( $intent ) {
		$lower = strtolower( $intent );
		$urls  = self::extract_urls_from_intent( $intent );
		$url   = '';
		foreach ( $urls as $candidate ) {
			$lu = strtolower( $candidate );
			if ( false !== strpos( $lu, 'digistore24.com' ) || false !== strpos( $lu, 'digistore.com' ) ) {
				$url = $candidate;
				break;
			}
		}
		if ( '' === $url ) {
			foreach ( $urls as $candidate ) {
				$lu = strtolower( $candidate );
				if ( false !== strpos( $lu, 'youtube.com' ) || false !== strpos( $lu, 'youtu.be' ) ) {
					continue;
				}
				if ( preg_match( '/\b(?:sell|selling|product|checkout|offer|upsell|commerce|digistore|woocommerce|woo)\b/', $lower ) ) {
					$url = $candidate;
					break;
				}
			}
		}
		if ( '' === $url ) {
			return array();
		}
		$provider = 'url';
		$lu       = strtolower( $url );
		if ( false !== strpos( $lower, 'digistore' ) || false !== strpos( $lu, 'digistore' ) ) {
			$provider = 'digistore';
		} elseif ( false !== strpos( $lower, 'woocommerce' ) || preg_match( '/\bwoo\b/', $lower ) ) {
			$provider = 'woo';
		} elseif ( ! preg_match( '/\b(?:sell|selling|product|checkout|offer|upsell|commerce)\b/', $lower ) && false === strpos( $lu, 'digistore' ) ) {
			return array();
		}
		return self::sanitize_commerce_frame(
			array(
				'provider' => $provider,
				'url'      => $url,
			)
		);
	}

	/**
	 * @param array $frame Sanitized commerce frame.
	 * @return string
	 */
	public static function commerce_frame_label( $frame ) {
		if ( empty( $frame['provider'] ) || empty( $frame['url'] ) ) {
			return '';
		}
		// 'woo' never carries prefill parameters (see wi_agent_checkout_build_url()) — a label
		// promising prefill would describe the opposite of what the CTA does.
		if ( 'woo' === $frame['provider'] ) {
			$base = sprintf(
				/* translators: 1: provider, 2: url */
				__( 'Commerce CTA preset (%1$s) → %2$s', 'webinar-ignition' ),
				$frame['provider'],
				$frame['url']
			);
		} else {
			$base = sprintf(
				/* translators: 1: provider, 2: url */
				__( 'Commerce CTA preset (%1$s) with name/email prefill → %2$s', 'webinar-ignition' ),
				$frame['provider'],
				$frame['url']
			);
		}
		$extras = array();
		if ( ! empty( $frame['products'] ) && is_array( $frame['products'] ) ) {
			$extras[] = sprintf(
				/* translators: %d: number of products */
				_n( '%d product', '%d products', count( $frame['products'] ), 'webinar-ignition' ),
				count( $frame['products'] )
			);
		}
		if ( ! empty( $frame['coupon']['code'] ) ) {
			$extras[] = sprintf(
				/* translators: %s: coupon code */
				__( 'voucher %s', 'webinar-ignition' ),
				(string) $frame['coupon']['code']
			);
		}
		if ( ! empty( $frame['window']['end'] ) ) {
			$extras[] = sprintf(
				/* translators: %s: date and time the webinar price stops being valid */
				__( 'valid until %s', 'webinar-ignition' ),
				(string) $frame['window']['end']
			);
		}
		if ( empty( $extras ) ) {
			return $base;
		}
		return $base . ' — ' . implode( ', ', $extras );
	}

	/**
	 * Apply commerce as live-room additional CTA HTML — an iframe shortcode with WI
	 * placeholders, or a plain link when the target cannot be embedded (#P122).
	 *
	 * #woo-cta-coupon (2026-09-28): the frame may now carry products, a voucher and a
	 * validity window. The voucher is handed to the shop side OVER THE BRIDGE first, so the
	 * URL carries a code that actually exists there; the token is written into the URL as
	 * the LITERAL '{WI_AT}' (Strang A resolves it while rendering — this file never builds
	 * or signs a token). Everything degrades silently: no bridge, no shop, no Woo → no
	 * voucher on the URL, and the CTA still stands.
	 *
	 * #FUND3 (2026-09-28): the offer is written where the participant actually looks — the
	 * live-room slot on a LIVE campaign, the Auto-Webinar offer box (auto_action_copy) on an
	 * EVERGREEN one. On evergreen, a host's own offer box is NEVER overwritten: the report
	 * says blocked_by_host and the console asks before replacing ($replace_visible).
	 *
	 * #woo-cta-coupon-place (2026-09-28): the voucher is handed to the shop only AFTER that
	 * placement decision. An offer that was not placed (blocked_by_host, room_cta_off) creates
	 * NO coupon in the shop and carries NO code on any URL; 'coupon.reason' says why, and the
	 * notice tells the host in the same words.
	 *
	 * @param object $webinar         Campaign.
	 * @param array  $frame           Commerce preset (raw or sanitized).
	 * @param int    $campaign_id     Campaign id; falls back to $webinar->id.
	 * @param bool   $replace_visible Explicit confirmation to replace a host's own evergreen
	 *                                offer box (the console's "replace" click, or the host's own
	 *                                "yes, replace it" in the chat). Ignored on live.
	 * @return array Report of what was written (empty array when the frame was unusable). The
	 *               keys a caller must branch on are 'placed' (bool — the offer really stands
	 *               where the participant looks), 'status' ('placed'|'blocked_by_host'|'no_slot'),
	 *               'notice' (the honest sentence for the host) and 'next_step' (what he has to
	 *               do when it is NOT placed). A caller must never report the write as done on
	 *               anything but 'placed' === true.
	 */
	public static function apply_commerce_frame( $webinar, $frame, $campaign_id = 0, $replace_visible = false ) {
		$timing = '';
		if ( is_array( $frame ) && isset( $frame['timing'] ) ) {
			$timing = sanitize_text_field( (string) $frame['timing'] );
		}
		$frame = self::sanitize_commerce_frame( $frame );
		if ( empty( $frame ) || ! is_object( $webinar ) ) {
			return array();
		}
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 && isset( $webinar->id ) && is_numeric( $webinar->id ) ) {
			$campaign_id = absint( $webinar->id );
		}
		$url      = $frame['url'];
		$provider = $frame['provider'];
		$products = ( isset( $frame['products'] ) && is_array( $frame['products'] ) ) ? $frame['products'] : array();

		// #affiliate (2026-09-29, Tobias): the host's affiliate ID for this offer. A caller that
		// really carries the key (the console's own field, the agent naming it) sets it — an EMPTY
		// value is his answer "no affiliate ID" and clears it. A caller that does not ask about it
		// (a chat turn changing the price, a stored preset re-applied) keeps what the campaign
		// already holds, so nothing of his is lost on the way.
		$affiliate = '';
		if ( array_key_exists( 'affiliate', $frame ) ) {
			$affiliate = (string) $frame['affiliate'];
		} elseif ( isset( $webinar->wi_commerce_affiliate ) ) {
			$affiliate = (string) $webinar->wi_commerce_affiliate;
		}

		// #K2-offer-card (2026-09-30, Tobias): which shape of card the offer shows — the same rule
		// as the affiliate ID above. A caller that really carries the key sets it; a caller that does
		// not ask (a chat turn changing the price, a stored preset re-applied) keeps the campaign's
		// own answer; and no answer at all means the FULL card, i.e. exactly what the room showed
		// before this option existed.
		$card = '';
		if ( array_key_exists( 'card', $frame ) ) {
			$card = (string) $frame['card'];
		} elseif ( isset( $webinar->wi_commerce_card ) ) {
			$card = self::commerce_card_mode( $webinar->wi_commerce_card );
		}
		$offer_card_short = ( 'short' === $card );

		// #CTA-zwei Teil 2 (2026-10-02, Tobias): the same rule for the pinned button — a caller that
		// really carries the key sets it, a caller that does not keeps the campaign's own answer, and
		// no answer at all means "not pinned" (the behaviour from before this switch).
		$sticky = '';
		if ( array_key_exists( 'sticky', $frame ) ) {
			$sticky = self::commerce_sticky_mode( $frame['sticky'] );
		} elseif ( isset( $webinar->wi_commerce_sticky ) ) {
			$sticky = self::commerce_sticky_mode( $webinar->wi_commerce_sticky );
		}
		$offer_sticky = ( '1' === $sticky );

		// #einspaltig-notizen (Tobias 2026-10-16): the host's answer about the two note boxes in the
		// SAME-PAGE checkout. 'on' = the boxes stay, 'off' = they are left out, and NO answer at all
		// keeps the default this file's reader already has (off). Exactly the travel rule of
		// card/sticky/affiliate above: a caller that never names the key cannot change the answer.
		$same_page_notes = '';
		if ( array_key_exists( 'same_page_notes', $frame ) ) {
			$same_page_notes = ( 'on' === $frame['same_page_notes'] ) ? 'on' : 'off';
		} elseif ( isset( $webinar->wi_commerce_same_page_notes ) ) {
			$same_page_notes = ( 'on' === self::wi_switch_word( $webinar->wi_commerce_same_page_notes ) ) ? 'on' : 'off';
		}

		// #email-readonly (2026-10-08, Tobias): "ziel immer nur eine email addresse im webinar und
		// beim kauf. ADD: option read-only email, default ON. ziel automatisierbarkeit."
		//
		// Dieselbe Reise-Regel wie card/sticky: wer den Schluessel nennt, setzt ihn; wer ihn nicht
		// kennt (ein Chat-Turn, ein gespeichertes Preset), laesst die Antwort des Hosts stehen.
		// KEINE Antwort auf der Kampagne heisst: an — das ist der Default ON, den der Host verlangt
		// hat ('null' = Schutz an, weil eine still ungeschuetzte Kasse genau der Zustand ist, den
		// er abschaffen will).
		$email_readonly = '1';
		if ( array_key_exists( 'email_readonly', $frame ) ) {
			$email_readonly = ( '1' === (string) $frame['email_readonly'] ) ? '1' : '';
		} elseif ( isset( $webinar->wi_commerce_email_readonly ) && '' !== trim( (string) $webinar->wi_commerce_email_readonly ) ) {
			$email_readonly = ( '1' === trim( (string) $webinar->wi_commerce_email_readonly ) ) ? '1' : '';
		}
		$offer_email_readonly = ( '1' === $email_readonly );

		// #P122: ask the checkout-links helper (if present) what this URL actually
		// supports instead of guessing. Prefill params are only ever added when the
		// provider is documented to read them AND the license allows it — never for
		// an unrecognised third party, and `woo` keeps its long-standing "no params,
		// ever" behaviour regardless of what the analyzer reports.
		$has_analyzer = function_exists( 'wi_agent_checkout_analyze' );
		$analysis     = array();
		if ( $has_analyzer ) {
			// The provider is handed in as a hint: an elopage/ablefy checkout on the HOST'S OWN
			// domain (`…/s/<shop>/<product>/payment`, measured 2026-10-02) is invisible to the
			// host lookup, so without the hint the analysis would report "unknown" and the offer
			// would lose the prefill parameters it uses to fill the buyer's name and e-mail.
			$analysis = wi_agent_checkout_analyze( $url, $provider );
			$analysis = is_array( $analysis ) ? $analysis : array();
		}

		$embeddable       = isset( $analysis['embeddable'] ) ? (string) $analysis['embeddable'] : 'unknown';
		$recommend_button = ( 'no' === $embeddable ) || ( isset( $analysis['recommend'] ) && 'button' === $analysis['recommend'] );

		if ( $has_analyzer ) {
			$with_prefill = ( 'woo' !== $provider )
				&& ! empty( $analysis['prefill_supported'] )
				&& ! empty( $analysis['prefill_allowed_by_license'] );
		} else {
			// Helper file absent (e.g. free build): keep today's one documented literal
			// case (digistore). The former catch-all `url` behaviour — appending the same
			// params onto any unrecognised link — was the bug this task fixes, so it is
			// deliberately not reproduced here: an unknown provider now goes out untouched.
			$with_prefill = ( 'digistore' === $provider );
		}

		if ( function_exists( 'wi_agent_checkout_build_url' ) ) {
			$src = wi_agent_checkout_build_url( $url, $provider, $with_prefill );
		} elseif ( $with_prefill ) {
			$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
			$src = $url . $sep . 'email={EMAIL}&first_name={FIRSTNAME}&last_name={LASTNAME}';
		} else {
			$src = $url;
		}

		// #markt (2026-09-29, Tobias): "a German webinar has to get a German checkout … with
		// EUR." The campaign's own language and store currency travel with the offer URL — but
		// ONLY on the providers whose documentation names the parameter
		// (wi_agent_checkout_provider_table(): 'currency' / 'language'), and only with a value
		// that provider really accepts. An unlisted or empty campaign value adds NOTHING: a
		// guessed parameter is worse than none, because it breaks the order form the participant
		// is standing in front of. Everything unrecognised therefore goes out byte-identical.
		//
		// The currency is the campaign's payment currency field (stripe_currency, the store's
		// code such as 'eur'; empty = the host never chose one, so nothing is invented). It is the
		// campaign's currency, not a Stripe setting, and it stands ONCE in the host UI: since
		// 2026-09-30 in the live console's offer panel (inc/lp/console/air.php, `wiwcc-currency`,
		// the provider-neutral "Currency of your webinar"), no longer in the editor's paid-webinar
		// block, which a host without paid webinars never saw. The language
		// is the participant-facing campaign language (webinar_lang, e.g. 'de_DE').
		if ( function_exists( 'wi_agent_checkout_apply_market_params' ) ) {
			$src = wi_agent_checkout_apply_market_params(
				$src,
				$provider,
				isset( $webinar->webinar_lang ) ? (string) $webinar->webinar_lang : '',
				isset( $webinar->stripe_currency ) ? (string) $webinar->stripe_currency : ''
			);
		}

		// #affiliate (2026-09-29, Tobias): "Und wenn jemand WI als Affiliate im Webinar verkaufen
		// möchte … Er kann als Parameter eine Affiliate-ID eingeben." The host's ID is set into the
		// ONE parameter his provider documents (wi_agent_checkout_provider_table(): 'affiliate') —
		// and where the URL already carries that parameter it is REPLACED, never appended a second
		// time: our own Freemius checkout link ships with `affiliate_user_id=0`, and the real ID
		// belongs IN it. Providers that document no such parameter (Stripe, ThriveCart, PayPal,
		// a foreign WooCommerce shop, an unrecognised link) come back BYTE-IDENTICAL — a guessed
		// parameter would look like attribution and credit nobody.
		if ( '' !== $affiliate && function_exists( 'wi_agent_checkout_apply_affiliate_param' ) ) {
			$src = wi_agent_checkout_apply_affiliate_param( $src, $provider, $affiliate );
		}

		// #FUND-http-frame (2026-09-29): an http address may never become a FRAME on an https
		// page — the browser blocks it as mixed content and the participant looks at an empty
		// offer, at the moment he wants to pay. A plain link still renders and still navigates,
		// so that is what goes into the room in that case; nothing is silently dropped and
		// nothing is silently upgraded to a different protocol. (The address itself is already
		// normalized to https when the host typed it without a scheme — this guard is for the
		// explicit "http://…" the analysis really measured as http.)
		$src_scheme = strtolower( (string) wp_parse_url( $src, PHP_URL_SCHEME ) );
		if ( 'http' === $src_scheme && self::commerce_site_is_https() ) {
			$recommend_button = true;
		}

		// #kein-fremder-rahmen (Tobias 2026-10-16 abends, belegt mit Zahlen): ein WooCommerce-Shop
		// auf einer ANDEREN Seite darf NICHT in einen Rahmen.
		//
		// Warum, gemessen und bei den Browser-Herstellern nachgelesen: ein Rahmen von einer anderen
		// Seite ist ein Dritt-Kontext. Damit der Warenkorb darin überlebt, muessen die
		// WooCommerce-Cookies cross-site gelesen werden (unsere Datei inc/wi-iframe-checkout.php setzt
		// dafuer ausdruecklich SameSite=None; Secure). Genau das blockt Safari (Intelligent Tracking
		// Prevention) seit Safari 13.1 von sich aus — und Apple sagt selbst, dass SameSite=None
		// KEIN Ausweg daraus ist. Der Teilnehmer sieht dann einen LEEREN Warenkorb und kann nicht
		// kaufen. Firefox macht es anders (es trennt Dritt-Cookies in einen eigenen Speicher je
		// Seite), aber darauf zu bauen hiesse, sich auf das Verhalten eines einzelnen Browsers zu
		// verlassen.
		//
		// Der Anteil ist zu gross, um ihn zu ignorieren (StatCounter, September 2026): Safari ist
		// 18,27 % aller Seitenaufrufe und 25,87 % der mobilen. Auf dem iPhone ist praktisch JEDER
		// Browser Safari-Technik (Chrome, Firefox und Edge auf iOS duerfen nur WebKit benutzen) —
		// dort trifft es also nicht 26 %, sondern alle.
		//
		// Die Antwort ist deshalb EINE generelle Regel statt einer Browser-Erkennung: ein Shop auf
		// einer anderen Seite geht als KNAPPE VERKNÜPFUNG ins Angebot (der Kauf passiert auf einer
		// eigenen Seite) — das funktioniert in JEDEM Browser, auch in denen, die es 2027 gibt. Der
		// Platz dafuer ist genau hier: dieselbe Stelle, an der schon der http-Fall und „nicht
		// einbettbar" auf den Knopf umschalten.
		//
		// Eine UNTERDOMAIN derselben Seite (shop.meineseite.de neben www.meineseite.de) ist KEIN
		// fremder Kontext — dort gehoeren die Cookies weiter zur selben Seite und der Rahmen bleibt
		// erlaubt. Die Pruefung fragt deshalb nach der Seite, nicht nach dem genauen Namen.
		//
		// Ein Shop AUF DIESER Seite ist der beste Weg und bleibt voellig unberuehrt: dort steht die
		// Kasse direkt im Raum, ohne Rahmen, und funktioniert in jedem Browser
		// (inc/wi-woo-same-page.php).
		if ( 'woo' === $provider ) {
			$shop_host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
			$own_host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
			$shop_base = preg_replace( '/^www\./', '', $shop_host );
			$own_base  = preg_replace( '/^www\./', '', $own_host );
			$is_own_site = ( '' !== $own_base ) && ( '' !== $shop_base ) && (
				$shop_base === $own_base
				|| substr( $shop_base, - ( strlen( $own_base ) + 1 ) ) === '.' . $own_base
			);
			if ( ! $is_own_site ) {
				$recommend_button = true;
			}
		}

		// --- #woo-cta-coupon-place (2026-09-28): decide FIRST whether the offer really stands,
		// THEN touch the shop. A coupon is a real object in the host's WooCommerce and outlives
		// this request: created before the room was asked, it stayed behind for offers that
		// never reached the participant (the slot is the host's own, or the live room's CTA
		// core is switched off). Such a coupon belongs to no offer in the room — the host finds
		// it in his shop and cannot tell where it came from. The placement decision below is
		// therefore taken before anything is created; the voucher is handed over afterwards,
		// and ONLY when the offer is really there.

		// ---------------------------------------------------------------- #FUND3: engine
		// Write where the participant actually looks. A live webinar shows the live-room CTA
		// (live_ctas); an EVERGREEN/Auto webinar shows the "Auto Webinar Actions" offer box,
		// whose content is auto_action_copy (inc/lp/partials/print_cta.php + main-cta.php /
		// main-overlay-cta.php, decided by WebinarignitionManager::webinarignition_get_webinar_cta_by_position()).
		// Writing the live slot on an evergreen campaign put the offer where nobody looks —
		// measured on demo campaign 15 (webinar_date = AUTO, live_ctas = null).
		$engine = self::commerce_engine( $webinar );

		// The record of the offer THIS path placed last ("additional_cta_html"). Read BEFORE this
		// run touches it: it is what tells our own earlier write apart from the host's own text
		// (see commerce_cta_html_is_our_offer()).
		$previous_cta_html = isset( $webinar->additional_cta_html ) ? (string) $webinar->additional_cta_html : '';

		// #CTA-neu (2026-09-28, Tobias): our OWN offer is recognised by its CONTENT, never by a
		// slot number — and only by content that is OURS (the {WI_AT} token, the markup we
		// recorded as ours). Neither a slot number nor a stray voucher code in the host's own text
		// makes his CTA ours (#FUND3). That is what keeps a second click from adding a second CTA.
		$our_markers = self::commerce_own_markers( $webinar );

		// #FUND3-honest (2026-09-28, Prüfer-Befund): decide FIRST whether the offer can really
		// stand where the participant looks, THEN record it. These fields used to be written
		// BEFORE the engine branch, so campaign_readback()['cta'] read true for an offer that
		// was never placed — the agent reported "done" while the participant still saw the
		// host's own box. Nothing here may claim a placement that did not happen.
		$evergreen_visible  = ( 'evergreen' === $engine )
			? ( isset( $webinar->auto_action_copy ) ? (string) $webinar->auto_action_copy : '' )
			: '';
		$evergreen_is_stock = ( 'evergreen' !== $engine )
			|| ! function_exists( 'wi_webinarignition_auto_action_copy_is_stock_example' )
			|| wi_webinarignition_auto_action_copy_is_stock_example( $evergreen_visible );
		// Our own earlier offer in the box the participant sees (same content test as a live slot).
		$evergreen_is_ours  = ( 'evergreen' === $engine )
			&& ! $evergreen_is_stock
			&& self::commerce_cta_html_is_our_offer( $evergreen_visible, $our_markers );
		// The host's own content in the field the participant really sees: the Auto-Webinar offer
		// box on an evergreen campaign, live CTA slots on a live one (#FUND1-slot1: slot 1 was the
		// canonical commerce slot, but the host's own CTA there is his — never overwritten silently).
		$live_ctas_preview  = ( 'live' === $engine && ! empty( $webinar->live_ctas ) )
			? ( function_exists( 'wi_webinarignition_normalize_live_ctas' )
				? wi_webinarignition_normalize_live_ctas( $webinar->live_ctas )
				: (array) $webinar->live_ctas )
			: array();

		// How many CTAs the offer needs: one per product, one without a product list.
		$needed_blocks = ! empty( $products ) ? count( $products ) : 1;

		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends, bindend): die STUFEN-ANSICHT (alle Stufen
		// gleichzeitig sichtbar) ist ab jetzt eine AUSDRUECKLICHE OPTION und standardmaessig AUS.
		//
		// Belege fuer diese Richtung (nicht meine Erfindung, alles im Haus notiert):
		//   - Tobias 2026-10-02 (bindend, plans/_themen/TEIL1-angebotsleiste-host-steuert-stufe.md):
		//     "Der HOST steuert, welche Stufe der Teilnehmer sieht. Der TEILNEHMER sieht nur EIN
		//     Angebot (den Rahmen + Kauf-Knopf) — keine Pfeile, keine Chips. Grund: er soll nicht
		//     schon Stufe 3 (10.000 $) sehen, bevor er aufgebaut ist."
		//   - Tobias 2026-10-16: "wenn er sieht, das kostet am Schluss 20.000, dann macht er das Baby
		//     zu ... es ist wichtig, dass er immer nur sagt: ja wow, jetzt ist es frei ... und dann
		//     geht es weiter und weiter, aber NICHT auf einmal. Das ist bei Default ganz schlecht."
		//   - Frage 37 (plans/OFFENE-FRAGEN-AN-DICH.md) ist am 2026-09-30 als "A — Klick-Korb"
		//     entschieden: der Teilnehmer klickt jede Stufe SELBST. Kein Auto-Korb.
		//   - Wissensbasis "free-product-first.md" nennt die Idee ausdruecklich "an idea, not a rule"
		//     und beschreibt den Upsell ueber den EINEN Korb, den der Kaeufer Stueck fuer Stueck fuellt.
		//
		// Der Schalter reist nach der Haus-Regel: er zaehlt nur, wenn der Aufrufer ihn WIRKLICH nennt
		// (array_key_exists), und ein fehlender Wert heisst die sichere Richtung — hier: einzeln, nicht
		// gestapelt. Ein Bestandsangebot ohne diese Antwort bekommt damit den Einzel-Weg; wer die
		// gestapelte Ansicht wirklich will (z. B. fuer T-Shirts, wo der Kaeufer selbst waehlen soll),
		// schaltet sie ausdruecklich ein.
		$ladder_on = array_key_exists( 'ladder', $frame ) && ( 'on' === self::wi_switch_word( $frame['ladder'] ) );
		// Ohne Antwort im Frame gilt die auf der KAMPAGNE gespeicherte Antwort — aber nur, wenn sie
		// wirklich 'on' lautet. Jeder andere Wert (auch ein fehlender) heisst "einzeln".
		if ( ! array_key_exists( 'ladder', $frame ) && isset( $webinar->wi_commerce_ladder ) ) {
			$ladder_on = ( 'on' === self::wi_switch_word( $webinar->wi_commerce_ladder ) );
		}

		// #A-STUFEN (2026-09-29, Tobias): with MORE than one WooCommerce product the offer must not
		// become one frame per product. Three products meant three frames — each one loading its own
		// product page the moment the room opened — and three separate "Go to checkout" buttons,
		// which reads like three different webinars. His decision, word for word: "Ein Iframe, ein
		// Warenkorb, mehrere Stufen. Stufen füllen denselben Korb; der Korb bleibt leer bis zum
		// Klick." So: ONE frame shows stage 1, a stage button loads the next product into the SAME
		// frame element (never a re-inserted one, so the cart the participant already filled
		// survives), and the block's own button always buys the stage that is on screen.
		//
		// Only the FRAME path can stage: a plain button has no frame to load into, and a provider
		// other than 'woo' carries no add-to-cart at all (commerce_offer_url() returns the URL
		// untouched), so there is nothing to defer and nothing to switch. Both keep today's
		// one-block-per-product output, byte for byte.
		$offer_is_staged = $ladder_on && ( $needed_blocks > 1 ) && ! $recommend_button && ( 'woo' === $provider );
		if ( $offer_is_staged ) {
			$needed_blocks = 1;
		}

		// #FUND3 (2026-09-28): a live room whose CTA core is switched off (live_stats =
		// 'disabled') never brings a slot into view — the participant sees no CTA at all. The
		// assistant still said "it stands in the room" because the LIVE branch was never checked
		// like the evergreen one. Nothing is written into the room then, and the report says why.
		$room_cta_off = ( 'live' === $engine ) && self::campaign_live_stats_switched_off( $webinar );

		// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "Jedes Mal wieder. Machte irgendein
		// CTA auf und möchte den ersetzen … Aber es sollte einfach am Ende einen NEUEN CTA
		// anlegen." Ohne das ausdrückliche Häkchen darf ein früherer WI-Cta NICHT in place
		// aktualisiert werden — der Lauf nimmt dann einen freien Slot und legt einen neuen CTA
		// daneben. Das Flag reist wie affiliate/card/sticky: fehlt es, gilt die sichere Richtung
		// "neuer CTA".
		$update_current = array_key_exists( 'update_current', $frame )
			&& ( function_exists( 'wi_woo_cta_coupon_switch_is_on' )
				? wi_woo_cta_coupon_switch_is_on( $frame['update_current'] )
				: ( '1' === (string) $frame['update_current'] ) );

		// #CTA-frage (Tobias 2026-10-14): "dann muss es fragen welchen überschreiben." The console
		// asks WHICH CTA the run may overwrite and the host's answer travels with this run (the
		// frame key, or the panel's own POST — see commerce_request_target_slot()). null = nobody
		// named a slot, and then everything below behaves exactly as it did before.
		$target_slot = self::commerce_request_target_slot( $frame );

		// #CTA-neu: on LIVE the offer gets a NEW CTA — the host's own slots stay untouched, our
		// own earlier offer is UPDATED in place instead of duplicated. 'replace_visible' survives
		// only as the explicit special case (see commerce_live_slot_plan()).
		$live_plan = array( 'slots' => array(), 'reused' => array(), 'replace_slot1' => false, 'forced' => 0 );
		if ( 'live' === $engine && ! $room_cta_off ) {
			$live_plan = self::commerce_live_slot_plan( $live_ctas_preview, $our_markers, $needed_blocks, $replace_visible, $update_current, $frame, (int) $target_slot );
		}

		// EVERGREEN has ONE box the participant sees (auto_action_copy). It may be written while it
		// is still our stock example, while it is our own earlier offer (an UPDATE, not a second
		// CTA) or when the host said "replace it". Otherwise the offer becomes a NEW CTA in the
		// Auto-Webinar list — his own text stays byte-identical (commerce_evergreen_append_cta()).
		$evergreen_write_main = ( 'evergreen' === $engine )
			&& ( $evergreen_is_stock || $evergreen_is_ours || $replace_visible
				// #CTA-frage (Tobias 2026-10-14): the host NAMED the Auto-Webinar offer box itself
				// (slot 0 in the console's list) — that IS his explicit "put it here", so it counts
				// exactly like the replace click and the box is written. Named, never assumed.
				|| ( null !== $target_slot && 0 === (int) $target_slot ) );
		// Our own earlier offer may already sit in the Auto-Webinar CTA list (a previous run added
		// it there): then THAT entry is updated — a second click must not grow the list.
		$evergreen_our_cta    = ( 'evergreen' === $engine )
			? self::commerce_evergreen_our_cta( $webinar, $our_markers, $frame )
			: array( 'position' => 0, 'key' => null );
		// #CTA-frage (Tobias 2026-10-14): the host picked a LIST entry by its number instead
		// (position 1..n of the Auto-Webinar CTA list). The number names the entry he saw in the
		// list — resolved to the stored key here, and only if that entry really exists.
		$evergreen_forced_cta = ( 'evergreen' === $engine && null !== $target_slot && (int) $target_slot > 0 )
			? self::commerce_evergreen_cta_at_position( $webinar, (int) $target_slot )
			: array( 'position' => 0, 'key' => null );
		// #CTA-frage: on an Auto-Webinar campaign the host picks a NUMBER IN THE LIST, not an
		// identity — if the list changed between "he read it" and "the run writes" (an entry was
		// deleted in the editor, another panel saved), position 3 is now a DIFFERENT entry. Writing
		// there would hit the wrong CTA, so a named position that no longer exists writes NOTHING
		// and says so (see commerce_notice()) — never a fallback into some other slot.
		$evergreen_target_missing = ( 'evergreen' === $engine && null !== $target_slot && (int) $target_slot > 0
			&& empty( $evergreen_forced_cta['position'] ) );
		// #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): dieselbe Regel wie live — ein
		// früherer WI-Cta wird nur mit ausdrücklichem Häkchen in place aktualisiert. Ohne es
		// fällt der Lauf auf den Anlege-Weg durch und die Liste wächst um einen NEUEN CTA.
		// #CTA-frage: ein vom Host GENANNTER Eintrag ist dieselbe Tür und braucht das Häkchen
		// nicht — er hat in der Liste gelesen, was dort steht, und genau den angeklickt.
		$evergreen_update_cta = ( 'evergreen' === $engine )
			&& ! $evergreen_write_main
			&& ! $evergreen_target_missing
			&& ( ! empty( $evergreen_forced_cta['position'] )
				|| ( $update_current && ! empty( $evergreen_our_cta['position'] ) ) );
		// Which entry the write branch uses: the one the host named wins over the one the
		// content test found (his choice is the more precise answer).
		$evergreen_cta_target = ! empty( $evergreen_forced_cta['position'] ) ? $evergreen_forced_cta : $evergreen_our_cta;
		$evergreen_add_cta    = ( 'evergreen' === $engine )
			&& ! $evergreen_write_main
			&& ! $evergreen_update_cta
			&& ! $evergreen_target_missing
			&& self::commerce_evergreen_can_add_cta( $webinar );

		if ( 'evergreen' === $engine ) {
			$placed = $evergreen_write_main || $evergreen_update_cta || $evergreen_add_cta;
		} else {
			$placed = ! $room_cta_off && ! empty( $live_plan['slots'] );
		}
		// 'blocked_by_host' is no longer "his text exists" but "his text exists AND there is
		// nowhere else to put ours" — only then is the explicit replace click the way forward.
		// #CTA-frage: a named position that no longer exists is a THIRD thing — the console must
		// not offer its replace click for it (that would be advice to overwrite his own box).
		$blocked_by_host = ( ! $placed ) && ( ! $room_cta_off ) && ! $evergreen_target_missing && (
			( 'evergreen' === $engine )
				? ( ! $evergreen_is_stock && ! $evergreen_is_ours )
				: true
		);

		// --- The voucher goes to the shop only NOW, with the placement already decided
		// (#woo-cta-coupon-place). No placement means no coupon: an offer that never stood where
		// the participant looks must never leave a code in the shop that belongs to nothing.
		// The report keeps the shape of sync_commerce_coupon() (empty codes/usable_codes and the
		// honest reason) so every caller and every surface reads the same answer — and no code
		// can reach a URL. The host's own coupon in the shop is never touched either way.
		$coupon_report = $placed
			? self::sync_commerce_coupon( $campaign_id, $frame )
			: self::commerce_coupon_not_placed( $frame, $room_cta_off, $blocked_by_host );

		// 'codes' = what the preset ASKED for (kept for the read-back and for the host's own
		// bookkeeping). Only the code the shop CONFIRMED may reach the URL: a code that does
		// not exist there turns the buyer's discount into a coupon error, and the host would
		// be told "the offer works" while no price ever moves (#woo-cta-coupon).
		$codes         = ( isset( $coupon_report['codes'] ) && is_array( $coupon_report['codes'] ) ) ? $coupon_report['codes'] : array();
		$usable_codes  = ( isset( $coupon_report['usable_codes'] ) && is_array( $coupon_report['usable_codes'] ) ) ? $coupon_report['usable_codes'] : array();

		// #Zweifel-1 (2026-09-28): a run that did NOT place must not wipe the codes this campaign
		// already holds. The shop KEEPS the coupon it created earlier — only the URL may not carry
		// a code this run never confirmed, and that is what 'usable_codes' is for. Wiping 'codes'
		// made the next run ask the shop for a NEW code: ONE blocked run between two successful
		// ones left TWO coupons in the host's shop, and switching the provider to Digistore/URL
		// did the same (that path returns before any code is prepared). 'codes' is what the preset
		// KNOWS; 'usable_codes' is what may reach a URL today.
		if ( empty( $codes ) ) {
			$known_codes = self::commerce_stored_codes_map( $webinar );
			if ( ! empty( $known_codes ) ) {
				$codes = $known_codes;
			}
		}

		// One offer URL per product (unbounded list). Without a product list the host's own
		// URL is used as-is — exactly the previous behaviour plus voucher/token when present.
		// No code is ever re-taken from the frame here: what was not confirmed is not attached.
		// The product id travels with every URL: an EMBEDDED offer uses it to name the frame its
		// own button buys into (#A-ADD2CART) — the visible offer must not buy by itself.
		$offer_urls = array();  // the report's own shape stays a plain URL list (see $report below).
		$offer_plan = array();  // URL + product id, the pair the CTA builder needs.
		if ( ! empty( $products ) ) {
			foreach ( $products as $product_id ) {
				$product_id = (int) $product_id;
				$one_code   = isset( $usable_codes[ $product_id ] ) ? (string) $usable_codes[ $product_id ] : '';
				$one_url    = self::commerce_offer_url( $src, $provider, $product_id, $one_code );
				$offer_urls[] = $one_url;
				$offer_plan[] = array(
					'url'        => $one_url,
					'product_id' => $product_id,
				);
			}
		} else {
			$one_code     = isset( $usable_codes[0] ) ? (string) $usable_codes[0] : '';
			$one_url      = self::commerce_offer_url( $src, $provider, 0, $one_code );
			$offer_urls[] = $one_url;
			$offer_plan[] = array(
				'url'        => $one_url,
				'product_id' => 0,
			);
		}

		$blocks = array();
		// #A-STUFEN: one frame, several stages (see $offer_is_staged above). Falls back to one
		// block per product — the long-standing shape — whenever a stageable pair did not come
		// out of this run (a host URL without add-to-cart, a duplicate product id list, …).
		$staged = $offer_is_staged ? self::commerce_stages_html( $offer_plan, $provider, $offer_card_short, $offer_sticky ) : '';
		if ( '' !== $staged ) {
			$blocks[] = $staged;
		} else {
			foreach ( $offer_plan as $one_offer ) {
				$blocks[] = self::commerce_cta_html_for_src( $one_offer['url'], $recommend_button, $one_offer['product_id'], $provider, $offer_card_short, $offer_sticky );
			}
		}
		// Evergreen holds the whole offer copy in ONE field (auto_action_copy) — join so a
		// multi-product offer is complete there too rather than losing all but the first.
		$cta_html = implode( ' ', $blocks );

		$webinar->wi_commerce_provider = $frame['provider'];
		$webinar->wi_commerce_url      = $frame['url'];
		// #affiliate: the host's answer is stored like the rest of the preset, so the panel shows
		// it again on the next load. Written ONLY when the caller carried the key — see above.
		if ( array_key_exists( 'affiliate', $frame ) ) {
			$webinar->wi_commerce_affiliate = $affiliate;
		}
		// #K2-offer-card (2026-09-30, Tobias): the host's answer about the card's shape is stored
		// like the rest of the preset — and ONLY when the caller really carried the key, so a caller
		// that never asked about it cannot overwrite his choice with a default.
		if ( array_key_exists( 'card', $frame ) ) {
			$webinar->wi_commerce_card = $card;
		}
		// #CTA-zwei Teil 2: the host's answer about the pinned button is stored like the rest of the
		// preset — and ONLY when the caller really carried the key (same rule as the card above).
		if ( array_key_exists( 'sticky', $frame ) ) {
			$webinar->wi_commerce_sticky = $sticky;
		}
		// #einspaltig-notizen (Tobias 2026-10-16): the host's answer about the note boxes is stored
		// like the rest of the preset — and ONLY when the caller really carried the key. This is the
		// SETTER behind wi_woo_same_page_notes_hidden() (inc/wi-woo-same-page.php); without it the
		// switch was a reader nobody could reach.
		if ( array_key_exists( 'same_page_notes', $frame ) ) {
			$webinar->wi_commerce_same_page_notes = $same_page_notes;
		}
		// #eins-nach-dem-anderen (Tobias 2026-10-16 abends): die Antwort des Hosts zur
		// Stufen-Ansicht wird wie die anderen Schalter gespeichert — und NUR, wenn der Aufrufer den
		// Schluessel wirklich genannt hat. Fehlt er, bleibt es bei "einzeln" (der neuen sicheren
		// Richtung), ohne dass ein spaeterer Turn die Antwort des Hosts still umdreht.
		if ( array_key_exists( 'ladder', $frame ) ) {
			$webinar->wi_commerce_ladder = ( 'on' === $frame['ladder'] ) ? 'on' : 'off';
		}
		// #email-readonly (2026-10-08, Tobias): the host's answer about the fixed e-mail is stored
		// like the rest of the preset — and ONLY when the caller really carried the key.
		if ( array_key_exists( 'email_readonly', $frame ) ) {
			$webinar->wi_commerce_email_readonly = $email_readonly;
		}
		// 'additional_cta_html' is the "last built offer" record the read-back and the agent
		// payload read (campaign_readback()['cta']) — a data field, not a rendered slot, but the
		// read-back treats it as proof of a CTA. It is therefore only written when the offer
		// really went where the participant looks; otherwise the read-back would report an offer
		// that is not in the room, which is exactly the "said it, never did it" lie this file
		// exists to prevent.
		// #FUND4 (2026-09-28): and when nothing is placed, a record left over from an earlier
		// run is CLEARED — it is no longer the visible truth (the host wrote his own text over
		// it, or the room cannot show it), and a stale field must never keep claiming "it
		// stands". No template renders this field (grep: only campaign_readback() reads it), so
		// clearing it removes a claim, not something the participant sees.
		$stale_cta_cleared = false;
		if ( $placed ) {
			$webinar->additional_cta_html = $cta_html;
			// #FUND2 (2026-09-28): the recognition record is written by the run that really placed.
			// For an offer without a token (digistore / url) additional_cta_html used to be the only
			// marker there was, so the field could not be the only place we know our CTA from.
			self::commerce_record_own_cta( $webinar, $blocks );
		} elseif ( '' !== trim( $previous_cta_html ) ) {
			// #FUND2: the CLAIM goes — the read-back must never keep saying "it stands" — but what
			// the field told us stays: its content moves into the recognition record FIRST, so a CTA
			// placed before that record existed is still recognised after the clearing. Without this
			// move, the next run held our own CTA for the host's and placed a SECOND one beside it
			// (live: a second slot, evergreen: a second list entry).
			self::commerce_record_own_cta( $webinar, array( $previous_cta_html ) );
			$webinar->additional_cta_html = '';
			$stale_cta_cleared            = true;
		}
		if ( ! empty( $frame['window'] ) ) {
			$webinar->wi_commerce_window = $frame['window'];
		}
		if ( ! empty( $products ) ) {
			$webinar->wi_commerce_products = $products;
		}
		if ( ! empty( $frame['coupon'] ) ) {
			// 'codes' is the list actually handed to the shop (product id => code) — the truth
			// the URL was built from, kept next to the host's own voucher setting.
			// 'handled'/'ok'/'sent' = the shop CONFIRMED the code was created (§3b) — never
			// "the request went out".
			$coupon_setting = $frame['coupon'];
			// #FUND-KLON (2026-09-28): when the code the preset asked for belonged to ANOTHER
			// webinar, it was not reused — a new one was created for THIS campaign. The stored
			// setting then has to show the code that is really in use; otherwise the next page load
			// prefills the foreign code again and every click would mint another coupon.
			if ( ! empty( $coupon_report['code_replaced'] ) ) {
				$used = array_values( array_unique( array_map( 'strval', array_values( $codes ) ) ) );
				$coupon_setting['code'] = ( 1 === count( $used ) ) ? (string) $used[0] : '';
			}
			// #FUND-KLON (2): a REFUSED voucher must not throw away the code this campaign already
			// owns. The shop still carries it, and it is this campaign's — keeping it is what stops
			// the shop growing one coupon per refused click ("my existing coupon" ticked on a code
			// that belongs elsewhere, a code of the host's that WI may not touch, …). Nothing of the
			// refused code is claimed: 'usable_codes' stays empty (it is not in TODAY's URL), only the
			// knowledge of the campaign's own code survives, next to the marker that says whose it is.
			$stored_preset = self::commerce_field_to_array( isset( $webinar->wi_commerce_coupon ) ? $webinar->wi_commerce_coupon : array() );
			$stored_usable = self::commerce_field_to_array( isset( $stored_preset['usable_codes'] ) ? $stored_preset['usable_codes'] : array() );
			$stored_owner  = function_exists( 'wi_commerce_stored_code_owner' )
				? wi_commerce_stored_code_owner( $stored_preset )
				: (int) ( $stored_preset['code_campaign'] ?? 0 );
			// Whose code does the stored preset hold? The marker answers it once it exists; a preset
			// written before the marker is trusted only while it carries a usable code (that is what
			// the shop confirmed when it was written).
			$stored_is_mine = ( $stored_owner > 0 ) ? ( $stored_owner === $campaign_id ) : ! empty( $stored_usable );
			$kept_owner    = null;
			if ( '' !== (string) ( isset( $coupon_report['error_code'] ) ? $coupon_report['error_code'] : '' )
				&& empty( $usable_codes )
				&& $stored_is_mine ) {
				$keep = self::commerce_field_to_array( isset( $stored_preset['codes'] ) ? $stored_preset['codes'] : array() );
				if ( empty( $keep ) ) {
					$keep = $stored_usable;
				}
				if ( ! empty( $keep ) ) {
					$codes = $keep;
					$stored_code = ( isset( $stored_preset['code'] ) && is_scalar( $stored_preset['code'] ) ) ? (string) $stored_preset['code'] : '';
					if ( '' !== $stored_code ) {
						$coupon_setting['code'] = $stored_code;
					}
					$kept_owner = $stored_owner;
				}
			}
			$webinar->wi_commerce_coupon = array_merge(
				$coupon_setting,
				array(
					'codes'   => $codes,
					// 'usable_codes' is the list that actually went into the URL — empty when
					// the shop did not confirm the code (or when there is no window to hold
					// the price in). 'applied' is the one-line answer for the host.
					'usable_codes'   => $usable_codes,
					'applied'        => ! empty( $usable_codes ),
					'window_source'  => isset( $coupon_report['window_source'] ) ? (string) $coupon_report['window_source'] : '',
					'window_start_ts' => isset( $coupon_report['window_start_ts'] ) ? (int) $coupon_report['window_start_ts'] : 0,
					'window_end_ts'  => isset( $coupon_report['window_end_ts'] ) ? (int) $coupon_report['window_end_ts'] : 0,
					'sent'    => ! empty( $coupon_report['sent'] ),
					'handled' => ! empty( $coupon_report['handled'] ),
					'ok'      => ! empty( $coupon_report['ok'] ),
					'reason'  => isset( $coupon_report['reason'] ) ? (string) $coupon_report['reason'] : '',
					// #FUND1: the shop's machine-readable verdict when it refused (e.g.
					// 'code_not_ours' = an existing coupon of the host's with that code was left
					// exactly as it is). '' when the shop said nothing.
					'error_code' => isset( $coupon_report['error_code'] ) ? (string) $coupon_report['error_code'] : '',
					// #FUND-KLON: which campaign the codes above were created for. The next run
					// reuses them ONLY when this is the campaign it is running for — that is how a
					// KLONE (which inherits the parent's whole preset) stops handing over the
					// parent's code. Written only when the shop confirmed a code for THIS campaign
					// (or when a refused run kept the campaign's own, already confirmed code);
					// otherwise the shop's own verdict ('code_foreign_campaign') still guards.
					'code_campaign' => ! empty( $coupon_report['sent'] )
						? (int) $campaign_id
						: ( null !== $kept_owner ? (int) $kept_owner : 0 ),
					// The code that was stored here but belongs to ANOTHER webinar and was therefore
					// not reused ('' = nothing was replaced) — the notice names it in one sentence.
					'code_replaced' => isset( $coupon_report['code_replaced'] ) ? (string) $coupon_report['code_replaced'] : '',
					'foreign_owner' => isset( $coupon_report['foreign_owner'] ) ? (int) $coupon_report['foreign_owner'] : 0,
				)
			);
		}

		$report = array(
			'provider'          => $provider,
			'products'          => $products,
			'engine'            => $engine,
			'target'            => '',
			'slots'             => array(),
			'offers'            => $offer_urls,
			'written'           => 0,
			'skipped'           => 0,
			'blocked_by_host'   => $blocked_by_host,
			// #FUND3: the room itself cannot show a CTA (live_stats = 'disabled'), so nothing was
			// written into live_ctas. Separate from blocked_by_host on purpose: the host's way
			// forward is a different one (switch the stats back on), and the console must not
			// offer its "replace the visible offer" click for it.
			'room_cta_off'      => $room_cta_off,
			// #FUND4: an earlier run's record was cleared because it no longer is what the room
			// shows. The callers name it instead of counting it as an "offer" change.
			'stale_cta_cleared' => $stale_cta_cleared,
			'offer_excerpt'     => '',
			'reveal_time_added' => false,
			'replaced_host_offer' => false,
			// #CTA-frage (Tobias 2026-10-14): which CTA the host NAMED in the console's list, or
			// null when he named none (then the run planned its own slot as it always did). The
			// console names the written slot from this, instead of a vague "CTAs updated".
			'forced_slot'       => ( null === $target_slot ) ? null : (int) $target_slot,
			// #CTA-frage: he named an Auto-Webinar list position that is not there any more —
			// nothing was written, and the notice says exactly that instead of guessing.
			'target_missing'    => $evergreen_target_missing,
			// #CTA-neu: what now really stands where the participant looks — the offer html of
			// THIS run, or '' when nothing was placed. The callers read it instead of re-guessing
			// from a slot number.
			'cta_html'          => '',
			// Was an offer of OURS (recognised by its content) UPDATED instead of a second one
			// being added? The notice says "updated", not "placed", then.
			'reused_existing'   => false,
			// LIVE only: the slots that already carried our own offer and were updated.
			'reused_slots'      => array(),
			// EVERGREEN only: the offer went into the Auto-Webinar CTA list as a NEW CTA, so the
			// host's own offer box is untouched. 'cta_index' is the CTA's number in that list,
			// 'cta_reveal_time' the time it shows from.
			'new_cta'           => false,
			'cta_index'         => 0,
			'cta_reveal_time'   => '',
			'write_report'      => array(),
			'coupon'            => $coupon_report,
			// Did a voucher code really go into the URL? The console says the honest sentence
			// from this, never from "a voucher was configured".
			'voucher_applied'   => ! empty( $usable_codes ),
			// Did the offer really land where the participant looks? The kernel's callers put
			// 'commerce' into their changed-list from THIS, never from "a frame was passed".
			'placed'            => $placed,
			// placed | blocked_by_host | room_cta_off | no_slot — one word the callers and the
			// surfaces can branch on instead of re-reading four booleans.
			'status'            => $placed
				? 'placed'
				: ( $room_cta_off ? 'room_cta_off' : ( $blocked_by_host ? 'blocked_by_host' : 'no_slot' ) ),
			// The honest sentence for the host, and the one thing he has to do next. Both are
			// filled in below.
			'notice'            => '',
			'next_step'         => '',
		);

		if ( 'evergreen' === $engine ) {
			if ( $evergreen_write_main ) {
				$settings = array( 'auto_action_copy' => $cta_html );
				// A timed offer with no reveal time is never rendered (the row is not even
				// built — see webinarignition_get_webinar_cta_by_position()). An EMPTY time is
				// "never configured", not a choice, so it is filled like the stock copy is —
				// and it is named in the report, never hidden.
				$reveal_added = false;
				if ( 'time' === ( isset( $webinar->auto_action ) ? (string) $webinar->auto_action : '' )
					&& '' === trim( isset( $webinar->auto_action_time ) ? (string) $webinar->auto_action_time : '' ) ) {
					$settings['auto_action_time'] = '0:00';
					$reveal_added                  = true;
				}
				$write = self::apply_cta_settings( $webinar, $settings );
				$report['write_report'] = $write;
				$report['target']       = 'auto_action_copy';
				$report['written']      = in_array( 'auto_action_copy', (array) $write['changed'], true ) ? 1 : 0;
				$report['reveal_time_added']  = $reveal_added && in_array( 'auto_action_time', (array) $write['changed'], true );
				// The host confirmed the replacement of HIS text and it happened — say it. An
				// update of OUR OWN earlier box is a different thing and says so.
				$report['replaced_host_offer'] = ( ( ! $evergreen_is_stock && ! $evergreen_is_ours && $replace_visible )
					// #CTA-frage: the host NAMED this box — that is his confirmation of the same
					// thing the replace click says, so the notice may name it as confirmed.
					|| ( null !== $target_slot && 0 === (int) $target_slot ) );
				$report['reused_existing']     = ( $evergreen_is_ours && in_array( 'auto_action_copy', (array) $write['changed'], true ) );
			} elseif ( $evergreen_update_cta ) {
				// Our own earlier CTA in the list: update THAT entry (its copy only) — the host's
				// box and every other entry stay byte-identical, and the list does not grow.
				// #CTA-frage: exactly the entry the host named, when he named one.
				self::commerce_evergreen_update_cta( $webinar, $evergreen_cta_target['key'], $cta_html );
				$report['target']          = 'additional_autoactions';
				$report['written']         = 1;
				// #CTA-frage: "reused" keeps its meaning — an offer of OURS was updated. An entry
				// the host wrote himself was OVERWRITTEN on his word, and the notice says where.
				$report['reused_existing'] = ! empty( $evergreen_forced_cta['position'] )
					? ( $evergreen_our_cta['position'] === $evergreen_forced_cta['position'] )
					: true;
				$report['cta_index']       = (int) $evergreen_cta_target['position'];
				$report['cta_reveal_time'] = self::commerce_evergreen_reveal_time( $webinar );
			} elseif ( $evergreen_add_cta ) {
				// #CTA-neu: the box the participant sees is the host's own text, and it STAYS as
				// it is. The offer becomes a NEW CTA in the Auto-Webinar list right next to it —
				// the same list the host edits himself ("Additional CTA Settings").
				$cta_index = self::commerce_evergreen_append_cta( $webinar, $cta_html );
				$report['target']          = 'additional_autoactions';
				$report['written']         = 1;
				$report['new_cta']         = true;
				$report['cta_index']       = (int) $cta_index;
				$report['cta_reveal_time'] = self::commerce_evergreen_reveal_time( $webinar );
			} else {
				// The host wrote this offer box himself AND a further CTA would not be rendered —
				// never overwrite it silently. The console gets the reason and an explicit
				// "replace" click instead.
				$report['target']        = 'auto_action_copy';
				// #CTA-frage: unless the reason is the named position that vanished — then the
				// box is not the subject at all and its excerpt would point at the wrong thing.
				if ( ! $evergreen_target_missing ) {
					$report['offer_excerpt'] = self::commerce_excerpt( $evergreen_visible );
				}
			}
		} elseif ( ! $placed ) {
			// LIVE, and the offer may not go into the room: either the room cannot show a CTA at
			// all (#FUND3: live_stats = 'disabled' switches its CTA core off) or EVERY slot
			// carries the host's own CTA (#CTA-neu). Writing a slot anyway would change the
			// campaign without the participant ever seeing it — so nothing is written, and the
			// report names the true place it did not reach.
			$report['target'] = 'live_ctas.1';
			if ( $blocked_by_host && isset( $live_ctas_preview['1'] ) && is_array( $live_ctas_preview['1'] ) ) {
				$report['offer_excerpt'] = self::commerce_excerpt( isset( $live_ctas_preview['1']['response'] ) ? $live_ctas_preview['1']['response'] : '' );
			}
		} else {
			// LIVE: write the planned slot(s) (#CTA-neu). A slot that already carries OUR OWN
			// offer is UPDATED (no second CTA grows on every click); a free/stock slot becomes
			// the NEW CTA; the host's own CTAs are never touched — the plan skipped them.
			$live_ctas = $live_ctas_preview;
			$slot_ids  = $live_plan['slots'];
			foreach ( $slot_ids as $index => $slot_id ) {
				$slot_key = (string) $slot_id;
				if ( empty( $live_ctas[ $slot_key ] ) || ! is_array( $live_ctas[ $slot_key ] ) ) {
					$slot_defaults = function_exists( 'wi_webinarignition_default_live_ctas_for_new_campaign' )
						? wi_webinarignition_default_live_ctas_for_new_campaign()
						: array();
					$live_ctas[ $slot_key ] = ( isset( $slot_defaults['1'] ) && is_array( $slot_defaults['1'] ) )
						? $slot_defaults['1']
						: array(
							'air_toggle'   => 'on',
							'cta_position' => 'outer',
							'tab_text'     => 'Inside Webinar offer',
						);
				}
				// A sidebar CTA without a tab name is refused by the console's own validator, so a
				// product landing in a fresh slot gets a plain, non-invented label.
				if ( 1 !== (int) $slot_id && empty( $live_ctas[ $slot_key ]['tab_text'] ) ) {
					$live_ctas[ $slot_key ]['tab_text'] = sprintf(
						/* translators: %d: CTA slot number */
						__( 'Offer %d', 'webinar-ignition' ),
						(int) $slot_id
					);
				}
				$live_ctas[ $slot_key ]['air_toggle']           = 'on';
				$live_ctas[ $slot_key ]['isAdvaceIframeActive'] = 'on';
				$live_ctas[ $slot_key ]['response']             = isset( $blocks[ $index ] ) ? $blocks[ $index ] : '';
			}
			$webinar->live_ctas = $live_ctas;

			$report['slots']   = $slot_ids;
			$report['target']  = 'live_ctas.' . ( isset( $slot_ids[0] ) ? (int) $slot_ids[0] : 1 );
			$report['written'] = count( $slot_ids );
			// Products that found no free slot keep living in wi_commerce_products; say so
			// instead of quietly overwriting a CTA the host wrote himself.
			$report['skipped'] = max( 0, count( $blocks ) - count( $slot_ids ) );
			// Our own earlier offer was found and updated — the notice says "updated", and the
			// host is told WHERE, so a second click is visibly not a second CTA.
			$report['reused_existing'] = ! empty( $live_plan['reused'] );
			$report['reused_slots']    = $live_plan['reused'];
			// The host confirmed the replacement and it happened — say it in the notice.
			$report['replaced_host_offer'] = ( ! empty( $live_plan['replace_slot1'] ) && $replace_visible );
		}

		// #CTA-neu: what now really stands where the participant looks. Only a placed run has it —
		// every caller reads this instead of re-deriving it from a slot number.
		$report['cta_html'] = $placed ? $cta_html : '';

		if ( '' !== $timing ) {
			self::apply_cta_timing( $webinar, $timing );
		}

		// #FUND3-honest: the sentence and the next step are part of the RESULT, not of the
		// caller — the console (admin-ajax) and the agent (kernel tool) read the same report, so
		// the two surfaces cannot describe two different outcomes.
		$report['notice']    = self::commerce_notice( $report );
		$report['next_step'] = self::commerce_next_step( $report );

		return $report;
	}

	/**
	 * The honest one-line result of an offer write: what stands in the room now, and the REAL
	 * state of the voucher (§3b). One builder for both surfaces.
	 *
	 * The sentence itself is the console's own (wi_woo_cta_coupon_build_notice(), inc/wi-woo-cta-coupon.php)
	 * so console and chat can never drift apart; the plain fallback below only runs on a build
	 * where that file is missing (partial deploy) — it says the same two things, in short.
	 *
	 * @param array $report Report built above.
	 * @return string
	 */
	private static function commerce_notice( $report ) {
		// #CTA-frage (Tobias 2026-10-14): the host named an Auto-Webinar CTA by its number and the
		// list no longer carries it — nothing was written. Said HERE, before the shared sentence
		// builder, because that one has no branch for it and would fall through to its
		// "Offer is in the room." (the evergreen not-placed case only knows 'blocked').
		if ( ! empty( $report['target_missing'] ) ) {
			return __( 'The offer was NOT placed: the CTA you picked is not in the Auto-Webinar list any more — nothing was written and nothing else was touched.', 'webinar-ignition' );
		}
		if ( function_exists( 'wi_woo_cta_coupon_build_notice' ) ) {
			$sentence = trim( (string) wi_woo_cta_coupon_build_notice( $report ) );
			if ( '' !== $sentence ) {
				return $sentence;
			}
		}
		if ( ! empty( $report['room_cta_off'] ) ) {
			return __( 'The live room never shows an offer right now ("Live participant statistics" is set to "disabled"), so the WooCommerce offer was NOT placed — nothing in the room was changed.', 'webinar-ignition' );
		}
		if ( ! empty( $report['blocked_by_host'] ) ) {
			return ( 'evergreen' === ( isset( $report['engine'] ) ? $report['engine'] : 'live' ) )
				? __( 'Your Auto-Webinar offer box is already written by you, so the WooCommerce offer was NOT placed — nothing of yours was overwritten.', 'webinar-ignition' )
				: __( 'Every CTA slot already carries a CTA of your own, so the WooCommerce offer was NOT placed — nothing of yours was overwritten.', 'webinar-ignition' );
		}
		$products = ( isset( $report['products'] ) && is_array( $report['products'] ) ) ? count( $report['products'] ) : 0;
		return ( $products > 0 )
			? sprintf(
				/* translators: %d: number of products in the offer */
				_n( 'Offer is in the room (%d product).', 'Offer is in the room (%d products).', $products, 'webinar-ignition' ),
				$products
			)
			: __( 'Offer is in the room.', 'webinar-ignition' );
	}

	/**
	 * What the host has to do next, as a plain sentence.
	 *
	 * Empty when the offer is placed — there is nothing to do. When the visible slot belongs to
	 * the host, this names the ONE way forward (the "Replace the visible offer" click that the
	 * console already carries, or replace_visible on the tool call) instead of leaving him with
	 * a "did not work".
	 *
	 * @param array $report Report built above.
	 * @return string
	 */
	private static function commerce_next_step( $report ) {
		// #CTA-frage (Tobias 2026-10-14): the one way forward after a vanished named CTA — reopen
		// the panel (its list is read fresh from the campaign) and pick again.
		if ( ! empty( $report['target_missing'] ) ) {
			return __( 'Next step: open the offer panel again and pick the CTA once more — the list is read fresh from your campaign.', 'webinar-ignition' );
		}
		if ( ! empty( $report['room_cta_off'] ) ) {
			// #FUND3: the way forward is NOT the console's replace click (there is no visible
			// offer to replace) but the setting that switches the room's CTA slots off.
			return __( 'Next step: set "Live participant statistics" back to "enabled" (the live console settings) — or run this offer on an Auto/Evergreen webinar, whose offer box does not depend on that switch — and press again.', 'webinar-ignition' );
		}
		if ( empty( $report['blocked_by_host'] ) ) {
			return '';
		}
		return ( 'evergreen' === ( isset( $report['engine'] ) ? $report['engine'] : 'live' ) )
			? __( 'Next step: the Auto-Webinar offer box is yours — press "Replace the visible offer" in the console (or confirm it in the chat) to put the WooCommerce offer there instead.', 'webinar-ignition' )
			: __( 'Next step: every CTA slot carries a CTA of your own — delete a CTA you no longer need in the CTA list below, or press "Replace the visible offer" to put the WooCommerce offer into CTA 1 instead.', 'webinar-ignition' );
	}

	/**
	 * The "replace the visible offer" switch as the tools pass it (#FUND2, 2026-09-28).
	 *
	 * The same knob the console's button presses and the arg spec declares — read STRICTLY, like
	 * every other switch in this kernel (wi_switch_word()). Before, each call site tested
	 * `! empty( $args['replace_visible'] )`, which made "no", "false" and "off" a YES: a plain
	 * re-run replaced a text the host had written himself, and the notice then said
	 * "as you confirmed". Only a recognised ON word counts; everything else (including an
	 * unknown word) means "do not touch anything of the host's".
	 *
	 * @param array $args Tool args.
	 * @return bool
	 */
	private static function commerce_replace_requested( $args ) {
		if ( ! is_array( $args ) || ! array_key_exists( 'replace_visible', $args ) ) {
			return false;
		}
		return 'on' === self::wi_switch_word( $args['replace_visible'] );
	}

	/**
	 * "Which CTA should be overwritten?" — the list the console asks with (#CTA-frage, Tobias
	 * 2026-10-14, word for word: "dann muss es fragen welchen überschreiben und bei nicht angehakt
	 * einen neuen CTA anlegen").
	 *
	 * One row per place an offer can stand, read from the CAMPAIGN (never from the DOM):
	 *
	 *   LIVE          every CTA slot that carries content, with its tab name, the visible beginning
	 *                 of what stands in it, its switch and its position in the room.
	 *   EVERGREEN     the one offer box the participant sees (slot 0) and every entry of the
	 *                 Auto-Webinar CTA list (1..n).
	 *
	 * Every row names its ORIGIN, and it does so in the kernel's own terms (never a re-guess in
	 * the browser):
	 *
	 *   ours    our class marker / recorded markup: an offer this way wrote. Overwriting it is an
	 *           update and the console says so.
	 *   his     anything else with content — including an OLD WI block from before the class
	 *           existed. It counts as the host's today and a plain run NEVER touches it, which is
	 *           exactly what the row says.
	 *
	 * And it names DOUBLES honestly: two or more switched-on places showing the same offer (same
	 * visible text) get one sentence — the participant sees it twice. Nothing is switched off or
	 * deleted because of it (Grundregel 6); the console only says it.
	 *
	 * @param object $webinar Campaign.
	 * @return array{engine:string,rows:array,dupes:string,note:string}
	 */
	public static function commerce_cta_choices( $webinar ) {
		$out = array(
			'engine' => self::commerce_engine( $webinar ),
			'rows'   => array(),
			'dupes'  => '',
			'note'   => '',
		);
		if ( ! is_object( $webinar ) ) {
			return $out;
		}
		$markers = self::commerce_own_markers( $webinar );
		// What every listed place shows, for the double check — built alongside the rows so the
		// browser never has to strip markup itself.
		$shows = array();

		if ( 'evergreen' === $out['engine'] ) {
			$box = isset( $webinar->auto_action_copy ) ? (string) $webinar->auto_action_copy : '';
			if ( '' !== trim( $box ) ) {
				$out['rows'][] = self::commerce_choice_row( 0, $box, $markers, array(
					'label'    => __( 'The offer box a participant sees (Auto-Webinar)', 'webinar-ignition' ),
					'tab'      => '',
					'toggle'   => 'on',
					'position' => '',
					'engine'   => $out['engine'],
				) );
				$shows[0] = self::commerce_offer_identity( $box );
			}
			$list     = maybe_unserialize( isset( $webinar->additional_autoactions ) ? $webinar->additional_autoactions : array() );
			$position = 0;
			if ( is_array( $list ) ) {
				foreach ( $list as $entry ) {
					++$position;
					if ( ! is_array( $entry ) ) {
						continue;
					}
					$copy = isset( $entry['auto_action_copy'] ) ? (string) $entry['auto_action_copy'] : '';
					if ( '' === trim( $copy ) ) {
						continue;
					}
					$out['rows'][] = self::commerce_choice_row( $position, $copy, $markers, array(
						/* translators: %d: number of the CTA in the Auto-Webinar CTA list */
						'label'    => sprintf( __( 'Auto-Webinar CTA %d (in the list)', 'webinar-ignition' ), $position ),
						'tab'      => isset( $entry['auto_action_btn_copy'] ) ? (string) $entry['auto_action_btn_copy'] : '',
						'toggle'   => 'on',
						'position' => isset( $entry['cta_position'] ) ? (string) $entry['cta_position'] : '',
						'engine'   => $out['engine'],
					) );
					$shows[ $position ] = self::commerce_offer_identity( $copy );
				}
			}
			$out['note'] = __( 'Only places that carry content are listed — an empty one has nothing to overwrite. A plain run (box unticked) never writes into any of them: it adds a NEW CTA.', 'webinar-ignition' );
		} else {
			$live = ( ! empty( $webinar->live_ctas ) )
				? ( function_exists( 'wi_webinarignition_normalize_live_ctas' )
					? wi_webinarignition_normalize_live_ctas( $webinar->live_ctas )
					: (array) $webinar->live_ctas )
				: array();
			for ( $slot = 1; $slot <= 50; $slot++ ) {
				$key = (string) $slot;
				if ( ! isset( $live[ $key ] ) || ! is_array( $live[ $key ] ) ) {
					continue;
				}
				$content = isset( $live[ $key ]['response'] ) ? (string) $live[ $key ]['response'] : '';
				if ( '' === trim( $content ) ) {
					continue;
				}
				$toggle = ( isset( $live[ $key ]['air_toggle'] ) && 'on' === strtolower( trim( (string) $live[ $key ]['air_toggle'] ) ) ) ? 'on' : 'off';
				$out['rows'][] = self::commerce_choice_row( $slot, $content, $markers, array(
					/* translators: %d: number of the live CTA slot */
					'label'    => sprintf( __( 'CTA %d', 'webinar-ignition' ), $slot ),
					'tab'      => isset( $live[ $key ]['tab_text'] ) ? (string) $live[ $key ]['tab_text'] : '',
					'toggle'   => $toggle,
					'position' => isset( $live[ $key ]['cta_position'] ) ? (string) $live[ $key ]['cta_position'] : '',
					'engine'   => $out['engine'],
				) );
				$shows[ $slot ] = self::commerce_offer_identity( $content );
			}
			$out['note'] = __( 'Only slots that carry content are listed — an empty slot has nothing to overwrite. A plain run (box unticked) never writes into any of them: it takes a free slot and adds a NEW CTA.', 'webinar-ignition' );
		}

		// #CTA-frage: "der Teilnehmer sieht es zweimal" — say it, change nothing. Only places that
		// are really ON (a switched-off slot shows the participant nothing) part with the same
		// offer IDENTITY (same visible words AND the same loaded/linked pages — see
		// commerce_offer_identity()) count as a double.
		$groups = array();
		foreach ( $out['rows'] as $index => $row ) {
			if ( 'on' !== $row['toggle'] ) {
				continue;
			}
			$text = isset( $shows[ $row['slot'] ] ) ? $shows[ $row['slot'] ] : '';
			if ( '' === $text ) {
				continue;
			}
			$groups[ $text ][] = (string) $row['label'];
		}
		$dupes = array();
		foreach ( $groups as $text => $labels ) {
			if ( count( $labels ) < 2 ) {
				continue;
			}
			$dupes[] = sprintf(
				/* translators: %s: the CTAs that show the same offer, e.g. "CTA 5, CTA 16" */
				_n( '%s shows the same offer — the participant sees it twice.', '%s show the same offer — the participant sees it twice.', count( $labels ), 'webinar-ignition' ),
				implode( ', ', $labels )
			);
		}
		$out['dupes'] = implode( ' ', $dupes );

		return $out;
	}

	/**
	 * One row of the "which CTA?" list (#CTA-frage, 2026-10-14) — the shape the console draws.
	 *
	 * `excerpt` is the VISIBLE beginning of what stands there (wp_strip_all_tags + one line), so
	 * the host recognises the CTA he means without reading markup. `origin_text` is the honest
	 * sentence about who wrote it: an offer of OURS may be updated, everything else counts as the
	 * host's and is only written when HE named it in this list.
	 *
	 * @param int    $slot     Slot number (0 = the Auto-Webinar offer box).
	 * @param string $content  The stored CTA html.
	 * @param array  $markers  Markup blocks recorded as ours (commerce_own_markers()).
	 * @param array  $meta     {label, tab, toggle, position, engine}.
	 * @return array
	 */
	private static function commerce_choice_row( $slot, $content, $our_markers, $meta ) {
		$ours = self::commerce_cta_html_is_our_offer( $content, $our_markers );
		// #CTA-frage: an OLD WI block (written before our class existed, e.g. the Freemius example
		// a campaign shipped with) carries our fingerprints without being ours today. Named as
		// such — it is a LOOK, not an ownership test (the write decision above never uses it).
		$looks_like_old_wi = ( ! $ours ) && self::commerce_cta_html_looks_like_wi_offer( $content );
		$toggle   = ( 'on' === ( isset( $meta['toggle'] ) ? (string) $meta['toggle'] : '' ) ) ? 'on' : 'off';
		$position = isset( $meta['position'] ) ? (string) $meta['position'] : '';
		$position_text = '';
		if ( 'live' === ( isset( $meta['engine'] ) ? (string) $meta['engine'] : '' ) ) {
			$position_text = ( 'overlay' === $position )
				? __( 'shown on top of the video', 'webinar-ignition' )
				: __( 'shown as a tab beside the video', 'webinar-ignition' );
		}
		return array(
			'slot'        => (int) $slot,
			'label'       => (string) ( isset( $meta['label'] ) ? $meta['label'] : '' ),
			'tab'         => (string) ( isset( $meta['tab'] ) ? $meta['tab'] : '' ),
			'excerpt'     => self::commerce_excerpt( $content, 120 ),
			'toggle'      => $toggle,
			'state_text'  => ( 'on' === $toggle )
				? trim( __( 'switched on', 'webinar-ignition' ) . ( '' !== $position_text ? ', ' . $position_text : '' ) )
				: __( 'switched off — the participant does not see it', 'webinar-ignition' ),
			'origin'      => $ours ? 'ours' : 'his',
			'origin_text' => $ours
				? __( 'an offer written by WebinarIgnition — it may be updated', 'webinar-ignition' )
				: ( $looks_like_old_wi
					? __( 'an older WI offer — it counts as yours today, a plain run never touches it', 'webinar-ignition' )
					: __( 'yours — a plain run never touches it', 'webinar-ignition' ) ),
		);
	}

	/**
	 * The VISIBLE text of a CTA, reduced to what a participant really reads (#CTA-frage, 2026-10-14).
	 *
	 * Used together with commerce_offer_identity(): two places only count as "the same offer twice"
	 * when the WORDS match — markup, entities and whitespace differ between two copies, the words do
	 * not.
	 *
	 * @param string $html Stored CTA html.
	 * @return string Lower-case, space-collapsed visible text.
	 */
	private static function commerce_visible_text( $html ) {
		$text = wp_strip_all_tags( (string) $html );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = trim( preg_replace( '/\s+/u', ' ', $text ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * WHAT a CTA really shows — the identity two places must share to be "the same offer twice"
	 * (#CTA-frage, 2026-10-14).
	 *
	 * Deliberately TWO things, never one:
	 *
	 *   1. the visible words (commerce_visible_text()), and
	 *   2. every address the block loads or links, reduced to host + path + query WITHOUT the
	 *      per-run parameters (the WebinarIgnition token and the voucher code are different in
	 *      every copy of the same offer — the PRODUCT is not).
	 *
	 * The words alone would call two DIFFERENT products the same offer when the labels around
	 * their frames happen to read alike; the addresses alone would miss the double when two runs
	 * wrote the same offer with different tokens. Only both together make the sentence
	 * "the participant sees it twice" something we have really measured — and this kernel only
	 * ever says what it measured.
	 *
	 * @param string $html Stored CTA html.
	 * @return string Identity string ('' when there is nothing to compare).
	 */
	private static function commerce_offer_identity( $html ) {
		$html = (string) $html;
		$urls = array();
		if ( preg_match_all( '/\b(?:src|href)\s*=\s*"([^"]*)"/i', $html, $matches ) ) {
			foreach ( $matches[1] as $one ) {
				$id = self::commerce_url_identity( $one );
				if ( '' !== $id ) {
					$urls[] = $id;
				}
			}
		}
		$urls = array_values( array_unique( $urls ) );
		sort( $urls );
		$text = self::commerce_visible_text( $html );
		if ( '' === $text && empty( $urls ) ) {
			return '';
		}
		return $text . '|' . implode( ',', $urls );
	}

	/**
	 * One address as part of an offer's identity (see commerce_offer_identity()).
	 *
	 * The voucher code and the WebinarIgnition token are dropped: both are supposed to differ
	 * between two copies of the SAME offer (a code is per campaign, a token is per view). Every
	 * other parameter stays — that is where a shop names its product (`?add-to-cart=296`).
	 *
	 * @param string $url Raw address.
	 * @return string Host + path + the remaining parameters, lower-case and ordered.
	 */
	private static function commerce_url_identity( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || 0 === strpos( $url, '#' ) || 0 === strpos( $url, '{' ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '';
		$keep  = array();
		if ( ! empty( $parts['query'] ) ) {
			$query = array();
			parse_str( (string) $parts['query'], $query );
			// The two per-run values (see the docblock). 'wi_at' is the token parameter this way
			// writes for WooCommerce; 'alg_apply_coupon' is the voucher parameter.
			$drop = array( 'wi_at', 'alg_apply_coupon' );
			foreach ( $query as $name => $value ) {
				if ( in_array( strtolower( (string) $name ), $drop, true ) ) {
					continue;
				}
				$keep[] = strtolower( (string) $name ) . '=' . ( is_array( $value ) ? wp_json_encode( $value ) : (string) $value );
			}
			sort( $keep );
		}
		$out = $host . $path;
		if ( ! empty( $keep ) ) {
			$out .= '?' . implode( '&', $keep );
		}
		return $out;
	}

	/**
	 * Does this markup LOOK like an offer this way wrote, even without our class? (#CTA-frage.)
	 *
	 * Only used to LABEL a row in the console's list ("an older WI offer — it counts as yours
	 * today"), never to decide a write: the ownership question is answered by
	 * commerce_cta_html_is_our_offer(), and #CTA-herkunft (2026-10-07) removed every content test
	 * from THAT decision for good reason. A false "looks like" here costs one misleading word in a
	 * list; a false "is ours" there cost the host his own CTA.
	 *
	 * @param string $html Stored CTA html.
	 * @return bool
	 */
	private static function commerce_cta_html_looks_like_wi_offer( $html ) {
		$html = (string) $html;
		foreach ( array( '{WI_AT}', 'wi_at=', 'wi-commerce-cta-btn', 'wi-commerce-cta-ours', 'advanced_iframe', 'advanced-iframe' ) as $needle ) {
			if ( false !== strpos( $html, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The campaign fields that only hold the OFFER PRESET (provider/link/products/window/coupon)
	 * — what a run stores so a later "replace the visible offer" click can reuse it. They are
	 * written even when the offer was NOT placed (deliberately: the preset is what the console's
	 * replace step needs), but they must never be reported as "the offer changed" (#FUND5).
	 *
	 * @return string[]
	 */
	private static function commerce_preset_field_keys() {
		return array(
			'wi_commerce_provider',
			'wi_commerce_url',
			'wi_commerce_affiliate',
			'wi_commerce_card',
			'wi_commerce_sticky',
			// #einspaltig-notizen (Tobias 2026-10-16): the note-box answer belongs to the preset —
			// a chat turn about the price must not silently switch the host's boxes back on.
			'wi_commerce_same_page_notes',
			// #eins-nach-dem-anderen (Tobias 2026-10-16 abends): die Antwort zur Stufen-Ansicht
			// gehoert zum Preset — ein Chat-Turn ueber den Preis darf sie nicht still umdrehen.
			'wi_commerce_ladder',
			// #email-readonly (2026-10-08, Tobias): the fixed-e-mail answer belongs to the preset —
			// a chat turn about the price must not silently turn it off.
			'wi_commerce_email_readonly',
			'wi_commerce_products',
			'wi_commerce_window',
			'wi_commerce_coupon',
			// #FUND2: the recognition record (which CTA is ours) is bookkeeping, not a setting — it
			// is never named as a change next to a "NOT placed" (see commerce_reported_changes()).
			'wi_commerce_own_cta',
		);
	}

	/**
	 * The changed-field list as it may be REPORTED (configured/improved, #FUND5) — the real diff
	 * minus anything that would claim an offer change that did not happen.
	 *
	 * A blocked or unshowable run still stores the preset and may clear an earlier run's offer
	 * record (#FUND4). Neither is an "offer is in the room": the caller reports the honest
	 * 'commerce_notice' + 'commerce_next_step' instead, and this list must not name
	 * "Offer / checkout provider" next to a "NOT placed".
	 *
	 * @param string[] $changed        Real changed keys (kept for the persist step).
	 * @param bool     $placed         Did the offer really land where the participant looks?
	 * @param bool     $stale_cleared  Was an earlier run's offer record cleared?
	 * @return string[]
	 */
	private static function commerce_reported_changes( $changed, $placed, $stale_cleared ) {
		$changed = is_array( $changed ) ? $changed : array();
		// #FUND2: the recognition record is our own bookkeeping, never a setting the host set —
		// it is not named in the "what changed" list (and only a placed run writes it at all).
		$changed = array_values( array_diff( $changed, array( 'wi_commerce_own_cta' ) ) );
		if ( ! empty( $placed ) ) {
			return $changed;
		}
		$drop = self::commerce_preset_field_keys();
		if ( ! empty( $stale_cleared ) ) {
			$drop[] = 'additional_cta_html';
		}
		return array_values( array_diff( $changed, $drop ) );
	}

	/**
	 * Which engine this campaign runs (#FUND3). The plugin's own answer, never a re-guess:
	 * webinarignition_is_auto() is what the room renderer and the console already use
	 * (class.WebinarignitionManager.php, inc/lp/console/air.php).
	 *
	 * @param object $webinar Campaign.
	 * @return string 'evergreen'|'live'
	 */
	private static function commerce_engine( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return 'live';
		}
		if ( function_exists( 'webinarignition_is_auto' ) ) {
			return webinarignition_is_auto( $webinar ) ? 'evergreen' : 'live';
		}
		return ( isset( $webinar->webinar_date ) && 'AUTO' === strtoupper( trim( (string) $webinar->webinar_date ) ) ) ? 'evergreen' : 'live';
	}

	/**
	 * Is the live room's CTA core switched off (#FUND3)?
	 *
	 * The room's own reader is assets/webinarignition-cta-live-frontend-a312.js, shouldInitialize():
	 * it only runs while `webinar_date !== 'AUTO'` AND `live_stats !== 'disabled'`. Without it
	 * no live CTA slot is ever brought into view, so NOTHING we write into live_ctas is shown to
	 * a participant — the exact same comparison is used here, on purpose: a second, more
	 * forgiving reading would claim a placement the room cannot make.
	 *
	 * Only 'disabled' switches it off (the editor's own options are 'enabled'/'hide' — see
	 * inc/wi-tier3-settings.php); an unrecognised value keeps the core running, like the JS.
	 *
	 * @param object $webinar Campaign.
	 * @return bool
	 */
	private static function campaign_live_stats_switched_off( $webinar ) {
		return is_object( $webinar )
			&& isset( $webinar->live_stats )
			&& 'disabled' === (string) $webinar->live_stats;
	}

	/**
	 * Does a LIVE campaign's slot carry the HOST's own CTA (#FUND1-slot1, #CTA-neu)?
	 *
	 * Slot 1 was the canonical commerce slot and was taken unconditionally — a CTA the host
	 * wrote there (a poll, his own booking page, anything that is not WI's stock example and not
	 * our own offer) was overwritten without a word. Here EVERY slot is treated the same way: the
	 * host's own content is never touched. Stock (our shipped example / WI's own checkout) and an
	 * empty slot count as free. Our OWN earlier write still counts as ours, recognised by its
	 * CONTENT (see commerce_cta_html_is_our_offer()) — never by the slot number.
	 *
	 * @param array  $live_ctas   Normalized live CTAs.
	 * @param string $slot_key    Slot key ('1', '2', …).
	 * @param string[] $our_markers Markup blocks recorded as ours (commerce_own_markers()).
	 * @return bool
	 */
	private static function commerce_live_slot_is_host_owned( $live_ctas, $slot_key, $our_markers = array() ) {
		$slot_key = (string) $slot_key;
		if ( ! is_array( $live_ctas ) || ! isset( $live_ctas[ $slot_key ] ) || ! is_array( $live_ctas[ $slot_key ] ) ) {
			return false;
		}
		$slot = $live_ctas[ $slot_key ];
		if ( self::commerce_live_slot_is_free( $slot ) ) {
			return false;
		}
		$response = isset( $slot['response'] ) ? trim( (string) $slot['response'] ) : '';
		if ( '' === $response ) {
			return false;
		}
		// Our own offer from an earlier run is ours, not his.
		return ! self::commerce_cta_html_is_our_offer( $response, $our_markers );
	}

	/**
	/**
	 * Trägt dieser Slot eine eigene Handschrift des Hosts (#CTA-nie-ueberschreiben, 2026-10-08)?
	 *
	 * Die Gegenprobe zum zu weiten „stock"-Begriff. Ein Slot ist NICHT frei, wenn irgendetwas an
	 * ihm verrät, dass der Host ihn angefasst hat — unabhängig davon, ob sein Inhalt zufällig
	 * einen Substring der ausgelieferten Vorlage trägt:
	 *
	 *   - ein eigener Tab-Name (tab_text), der nicht der der Vorlage ist,
	 *   - ein eigener Button (button_text/button_url),
	 *   - eine eigene Position/Währung/Höhe, die vom Standard abweicht.
	 *
	 * Der Test ist bewusst GROSSZÜGIG gegenüber dem Host: im Zweifel gilt der CTA als seiner. Ein
	 * Lauf legt dann einen neuen daneben statt seinen zu überschreiben — genau die Richtung, die
	 * Tobias verlangt hat ("das nie wieder passiert").
	 *
	 * @param array $slot Slot data.
	 * @return bool
	 */
	private static function commerce_slot_carries_host_mark( $slot ) {
		if ( ! is_array( $slot ) ) {
			return false;
		}
		// Ein eigener Name: die Vorlage trägt 'Inside Webinar offer' bzw. gar keinen.
		$tab = isset( $slot['tab_text'] ) ? trim( (string) $slot['tab_text'] ) : '';
		if ( '' !== $tab && ! in_array( $tab, array( 'Inside Webinar offer', 'Offer', 'Webinar Offer' ), true ) ) {
			return true;
		}
		// Ein eigener Button: die Vorlage hat keinen.
		$btn_text = isset( $slot['button_text'] ) ? trim( (string) $slot['button_text'] ) : '';
		$btn_url  = isset( $slot['button_url'] ) ? trim( (string) $slot['button_url'] ) : '';
		if ( '' !== $btn_text && '#' !== $btn_url && '' !== $btn_url ) {
			return true;
		}
		return false;
	}

	/**
	 * A CTA slot that is EMPTY or still holds a stock example — a place a new CTA may go.
	 *
	 * The check is the plugin's own (wi_webinarignition_live_cta_slot_is_stock_example(): empty
	 * response, our shipped Freemius example, WI's own checkout). Slot 2's shipped Democracy-Poll
	 * example only counts while the host has not switched it on — a poll he turned on is his.
	 *
	 * @param mixed $slot Slot data.
	 * @return bool
	 */
	private static function commerce_live_slot_is_free( $slot ) {
		if ( ! is_array( $slot ) ) {
			return true;
		}
		// #CTA-nie-ueberschreiben (2026-10-08, Tobias): "dann hast du mir einen CTA
		// überschrieben!! das nie wieder passiert. besonders wenn 'Update current CTA instead of
		// adding a new one' NICHT angehakt ist."
		//
		// Gemessen (Kampagne 9403): CTA 1 hieß "Nächster Schritt" und trug einen Freemius-Checkout
		// des Hosts. wi_webinarignition_live_cta_slot_is_stock_example() hält JEDEN Slot für die
		// ausgelieferte Vorlage, dessen response den Substring 'checkout.freemius.com/plugin/7606'
		// enthält (inc/callback2.php) — auch einen, den der Host selbst gebaut, umbenannt und
		// verändert hat. Damit galt CTA 1 als FREI, der Plan nahm ihn, und der Woo-Inhalt
		// überschrieb den Host-Cta. Das Häkchen spielte dabei keine Rolle.
		//
		// Deshalb reicht der Substring nicht mehr. Ein Slot, der einen EIGENEN Namen trägt
		// (tab_text) oder in dem der Host etwas ANGEHÄNGT/VERÄNDERT hat, ist nie frei — er ist
		// seiner, und ein Lauf darf ihn nur mit ausdrücklichem replace_visible anfassen.
		$own_mark = self::commerce_slot_carries_host_mark( $slot );
		if ( $own_mark ) {
			return false;
		}
		if ( function_exists( 'wi_webinarignition_live_cta_slot_is_stock_example' )
			&& wi_webinarignition_live_cta_slot_is_stock_example( $slot ) ) {
			return true;
		}
		if ( function_exists( 'wi_webinarignition_default_live_cta_poll_example' ) ) {
			$poll    = wi_webinarignition_default_live_cta_poll_example();
			$stock   = isset( $poll['2']['response'] ) ? trim( (string) $poll['2']['response'] ) : '';
			$toggle  = isset( $slot['air_toggle'] ) ? strtolower( trim( (string) $slot['air_toggle'] ) ) : '';
			$content = isset( $slot['response'] ) ? trim( (string) $slot['response'] ) : '';
			if ( '' !== $stock && $content === $stock && 'on' !== $toggle ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The one form reader for a stored commerce field (#FUND1).
	 *
	 * #Z6 (2026-09-28): this method DELEGATES and holds no rule of its own. The rule lived here a
	 * second and a third time (this method's stand-in and the panel's closure in air.php), so the
	 * three could drift apart — exactly the kind of copy that made the panel show empty fields
	 * while the kernel read the same stored value. There is ONE implementation now
	 * (wi_commerce_field_to_array(), inc/wi-woo-cta-coupon.php), called from behind
	 * function_exists() here and in the panel. Only a build where that file is missing reads as
	 * "nothing stored" — the safe direction (no voucher, no claim), and the same file also carries
	 * every function that could act on the value.
	 *
	 * @param mixed $value Stored field value.
	 * @return array
	 */
	private static function commerce_field_to_array( $value ) {
		return function_exists( 'wi_commerce_field_to_array' )
			? wi_commerce_field_to_array( $value )
			: array();
	}

	/**
	 * The code map this campaign already stores (product id => code), in the one readable shape
	 * (#FUND1 form reader).
	 *
	 * Read through the shared reader, so the map is found whether the stored field came back as
	 * an array or as an object — measured: demo campaign 15 stores both as stdClass.
	 *
	 * @param mixed $webinar Campaign.
	 * @return array<int,string>
	 */
	private static function commerce_stored_codes_map( $webinar ) {
		if ( ! is_object( $webinar ) || empty( $webinar->wi_commerce_coupon ) ) {
			return array();
		}
		$coupon = self::commerce_field_to_array( $webinar->wi_commerce_coupon );
		if ( empty( $coupon['codes'] ) ) {
			return array();
		}
		$out = array();
		foreach ( self::commerce_field_to_array( $coupon['codes'] ) as $product_id => $one_code ) {
			if ( ! is_scalar( $one_code ) ) {
				continue;
			}
			$one_code = trim( (string) $one_code );
			if ( '' === $one_code ) {
				continue;
			}
			$out[ absint( (string) $product_id ) ] = $one_code;
		}
		return $out;
	}

	/**
	 * The markup THIS plugin wrote into this campaign — the marker that makes a CTA OUR offer.
	 *
	 * #FUND2 (2026-09-28): until today "ours" hung on ONE field, additional_cta_html. A run that
	 * was NOT placed clears that field (it has to: the read-back reads it as the proof of what the
	 * room really shows), and for an offer WITHOUT a token (digistore / url) it was the only marker
	 * there was — the next run then took our own CTA for the host's and placed a SECOND one beside
	 * it, so the participant saw the offer twice. The record of what we wrote therefore lives in
	 * its own campaign field now (wi_commerce_own_cta): a placed run writes the markup it wrote, a
	 * blocked run MOVES the record's content in before clearing the field, and nothing is ever
	 * removed from it. additional_cta_html is still read as a marker, so campaigns written before
	 * this field existed — including ones whose record a blocked run already left empty — keep
	 * being recognised.
	 *
	 * @param object $webinar Campaign.
	 * @return string[] Raw markup blocks we wrote (deduped).
	 */
	private static function commerce_own_markers( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return array();
		}
		$markers = array();
		foreach ( self::commerce_field_to_array( isset( $webinar->wi_commerce_own_cta ) ? $webinar->wi_commerce_own_cta : array() ) as $one ) {
			if ( ! is_scalar( $one ) ) {
				continue;
			}
			$one = trim( (string) $one );
			if ( '' !== $one ) {
				$markers[] = $one;
			}
		}
		$record = isset( $webinar->additional_cta_html ) ? trim( (string) $webinar->additional_cta_html ) : '';
		if ( '' !== $record ) {
			$markers[] = $record;
		}
		return array_values( array_unique( $markers ) );
	}

	/**
	 * Remember the markup a PLACED run wrote, so a later run still knows it as its own (#FUND2).
	 *
	 * Merged, never replaced: an earlier run's block may still stand in a slot this run did not
	 * rewrite (fewer products than last time), and dropping it would turn our own CTA into "the
	 * host's" for the next click. Bounded to the newest entries — this is a recognition record,
	 * not a history.
	 *
	 * @param object   $webinar Campaign.
	 * @param string[] $blocks  Markup blocks this run wrote.
	 * @return void
	 */
	private static function commerce_record_own_cta( $webinar, $blocks ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$markers = array();
		foreach ( self::commerce_field_to_array( isset( $webinar->wi_commerce_own_cta ) ? $webinar->wi_commerce_own_cta : array() ) as $one ) {
			if ( ! is_scalar( $one ) ) {
				continue;
			}
			$one = trim( (string) $one );
			if ( '' !== $one ) {
				$markers[] = $one;
			}
		}
		foreach ( (array) $blocks as $one ) {
			$one = trim( (string) $one );
			if ( '' === $one || in_array( $one, $markers, true ) ) {
				continue;
			}
			$markers[] = $one;
		}
		if ( count( $markers ) > 20 ) {
			$markers = array_slice( $markers, -20 );
		}
		$webinar->wi_commerce_own_cta = array_values( array_unique( $markers ) );
	}

	/**
	 * Is this piece of CTA html an offer of OURS (#CTA-neu, #FUND3)?
	 *
	 * Content, never a slot number — but ONLY our own marker content:
	 *
	 *   1. the token ({WI_AT} literal, or a resolved ?wi_at= parameter). This file writes it, the
	 *      renderer resolves it; a CTA the host wrote himself never carries it.
	 *   1b. our own generated button markup (the 'wi-commerce-cta-btn' class, written by
	 *      build_commerce_button_html() and by nothing else in the plugin) — the marker an offer
	 *      WITHOUT a token (digistore / url) carries.
	 *   2. the markup we recorded as ours (wi_commerce_own_cta, plus the older additional_cta_html
	 *      record), byte-identical or identical after the sanitizer the write path applies.
	 *
	 * #FUND3 (2026-09-28): a mere CODE MATCH used to count as "ours" — any entry of the campaign's
	 * voucher codes, from 4 characters on, appearing ANYWHERE in the CTA html. The offer panel
	 * prints exactly that code, so a host who advertised the voucher code in a CTA of his OWN (a
	 * text, a broadcast) lost that CTA: on LIVE its slot response was replaced, on EVERGREEN the
	 * first matching list entry. `strpos( $record, $html )` did the same for any fragment of an
	 * old record. Both are gone: only the markers above make a CTA ours. The direction is
	 * deliberate — a CTA too FEW updated beats a host's CTA overwritten; what he wrote is the
	 * valuable thing.
	 *
	 * @param mixed    $html       Slot response / auto_action_copy to test.
	 * @param string[] $our_markers Markup blocks recorded as ours (commerce_own_markers()).
	 * @return bool
	 */
	private static function commerce_cta_html_is_our_offer( $html, $our_markers = array() ) {
		$html = trim( (string) $html );
		if ( '' === $html ) {
			return false;
		}

		// #CTA-herkunft (2026-10-07, Tobias): "Ich fand deine Idee gut, den Inhalt zu analysieren.
		// […] wenn wir was updaten, dann muss es ja auch ÄHNLICH sein. Und Freemius ist eben nicht
		// ähnlich zu WooCommerce. Wenn wir jetzt ein Freemius haben, wo wir nur die Affiliate-ID
		// und den Coupon geändert haben, dann finde ich das schon schön."
		//
		// Zwei Fragen, zwei Antworten — getrennt gehalten, damit keine die andere verwischt:
		//
		//   1. HERKUNFT — darf dieser CTA überhaupt angefasst werden? Nur wenn WIR ihn gebaut
		//      haben: die Klasse 'wi-commerce-cta-ours' (geschrieben ausschließlich von
		//      commerce_cta_html_for_src() und commerce_stages_html()). Ein CTA, den der Host in
		//      der Konsole getippt hat, trägt sie nicht — er ist seiner, Punkt.
		//
		//   2. ÄHNLICHKEIT — passt die neue Offerte zu dem, was dort steht? Das prüft
		//      commerce_cta_matches_frame() über die ZIEL-ADRESSE (gleicher Provider, gleiche
		//      Domain). Ein Freemius-Checkout ist kein Woo-Checkout: unähnlich, also neuer CTA.
		//      Freemius → Freemius (nur Affiliate/Coupon geändert) ist ähnlich: update in place.
		//
		// Die Klasse überlebt das Speichern: sanitize_campaign_rich_html() erlaubt 'class' auf
		// jedem Element (data-* würde wp_kses dagegen strippen).
		if ( preg_match( '/\bwi-commerce-cta-ours\b/', $html ) ) {
			return true;
		}

		// #CTA-herkunft (2026-10-07, Tobias): die früheren INHALTLICHEN Erkennungen sind hier
		// ENTFERNT. Sie machten aus einem CTA, der bloß wie unserer AUSSIEHT, unseren — genau der
		// Fehler, den der Host gemessen hat: sein Freemius-Checkout-CTA (mit iframe und
		// `wi_at`-Token, weil er ihn aus der Konsole kopiert hatte) galt als "unsere Offerte" und
		// wurde überschrieben. Der Token allein beweist nichts: er steht in JEDEM CTA, den dieser
		// Weg einmal geschrieben hat — auch in einem, den der Host danach selbst umgebaut hat.
		//
		// Was bleibt, ist die IDENTITÄT, nicht die Ähnlichkeit:
		//   - die Klasse 'wi-commerce-cta-ours' oben (wer den CTA gebaut hat), und
		//   - das Byte-/Kses-identische Markup, das DIESER Weg in wi_commerce_own_cta protokolliert
		//     hat. Nur was wir wirklich geschrieben haben, ist unser.
		// Was der CTA ZEIGT (Woo-Shop oder Freemius-Checkout), entscheidet diese Funktion bewusst
		// NICHT — das ist die zweite Frage und steht in commerce_cta_matches_frame().
		//
		// Die frühere Token-Erkennung ({WI_AT}, 'wi_at=', Button-Signatur) ist hier ENTFERNT: sie
		// machte aus einem CTA, der bloß wie unserer AUSSIEHT, unseren — genau der Fehler, den der
		// Host gemessen hat (sein Freemius-CTA mit kopiertem Token galt als unsere Offerte).

		$markers = is_array( $our_markers ) ? $our_markers : array();
		// 2a. Byte-identical to a block we wrote.
		foreach ( $markers as $marker ) {
			if ( $html === trim( (string) $marker ) ) {
				return true;
			}
		}
		// 2b. The same markup after the sanitizer the write path applies: the Auto-Webinar offer
		//     box (auto_action_copy) is stored kses-filtered (apply_cta_settings()) while the record
		//     holds the raw markup — measured on demo campaign 15, where the store dropped
		//     'box-sizing' from the inline style. kses-equality means the two ARE the same markup;
		//     it cannot adopt a host's own CTA.
		$html_clean = null;
		foreach ( $markers as $marker ) {
			$marker = trim( (string) $marker );
			if ( '' === $marker ) {
				continue;
			}
			if ( null === $html_clean ) {
				$html_clean = self::sanitize_campaign_rich_html( $html );
			}
			if ( '' !== $html_clean && $html_clean === self::sanitize_campaign_rich_html( $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Zeigt dieser CTA dieselbe Ziel-Adresse wie die neue Offerte (#CTA-herkunft, 2026-10-07)?
	 *
	 * Tobias' Regel, wörtlich: "wenn wir was updaten, dann muss es ja auch ÄHNLICH sein. Und
	 * Freemius ist eben nicht ähnlich zu WooCommerce. Wenn wir jetzt ein Freemius haben, wo wir
	 * nur die Affiliate-ID und den Coupon geändert haben, dann finde ich das schon schön."
	 *
	 * Verglichen wird deshalb die ZIEL-ADRESSE, nicht das Drumherum:
	 *
	 *   - die Domain muss dieselbe sein (checkout.freemius.com ≠ mein-shop.de ≠ digistore24.com),
	 *   - und der Provider muss zusammenpassen (woo | digistore | url).
	 *
	 * Was NICHT zählt: Affiliate-ID, Coupon-Code, Preis, Fenster, Kartengröße, Produktliste. Genau
	 * die dürfen sich ändern, ohne dass daraus ein zweiter CTA wird — das ist der Fall, den der Host
	 * ausdrücklich behalten wollte.
	 *
	 * Nur eine ANTWORT, kein Schreibvorgang: der Aufrufer entscheidet, was er damit tut.
	 *
	 * @param string $html  Der bestehende CTA (Slot-response / auto_action_copy).
	 * @param array  $frame Die neue Offerte (braucht 'url' und optional 'provider').
	 * @return bool true = dieselbe Ziel-Adresse, ein Update ist sinnvoll.
	 */
	private static function commerce_cta_matches_frame( $html, $frame ) {
		$html = (string) $html;
		if ( '' === trim( $html ) || ! is_array( $frame ) ) {
			return false;
		}
		$new_url = isset( $frame['url'] ) ? trim( (string) $frame['url'] ) : '';
		$new_host = self::commerce_url_host( self::commerce_strip_url_placeholders( $new_url ) );
		if ( '' === $new_host ) {
			return false;
		}

		// Die Adressen, die der bestehende CTA nennt: unsere Blöcke tragen sie in data-wi-buy-src /
		// data-wi-view-src und im iframe-src. Alle werden gelesen — welche davon die "Ziel"-Adresse
		// ist, muss diese Funktion nicht wissen.
		$hosts = array();
		if ( preg_match_all( '/data-wi-(?:buy|view)-src="([^"]+)"/i', $html, $m ) ) {
			foreach ( $m[1] as $one ) {
				$hosts[] = self::commerce_url_host( self::commerce_strip_url_placeholders( $one ) );
			}
		}
		if ( preg_match_all( '/src="([^"]+)"/i', $html, $m2 ) ) {
			foreach ( $m2[1] as $one ) {
				$hosts[] = self::commerce_url_host( self::commerce_strip_url_placeholders( $one ) );
			}
		}
		$hosts = array_values( array_filter( array_unique( $hosts ) ) );
		if ( empty( $hosts ) ) {
			return false;
		}
		// Die Domain der neuen Offerte muss darunter sein. Teil-Domains zählen nicht als Treffer:
		// "freemius.com" und "checkout.freemius.com" sind verschiedene Ziele.
		return in_array( $new_host, $hosts, true );
	}

	/**
	 * Aus einer CTA-Adresse die Platzhalter und HTML-Entities entfernen, bevor ihr Host gelesen wird.
	 *
	 * Unsere Blöcke tragen Adressen wie
	 *   https://shop.example.com/checkout/?p=296&#038;wi_at={WI_AT}&amp;user_email={EMAIL}
	 * commerce_url_host() würde an `{WI_AT}` nicht scheitern, aber das HTML-kodierte Und und die
	 * geschweiften Klammern machen den Vergleich unnötig fragil. Beides hier weg — der Host bleibt.
	 * Ausdrücklich KEIN esc_url(): das würde die Platzhalter zerstören, bevor verglichen wird.
	 *
	 * @param string $url Roh-Adresse aus einem Attribut oder dem Frame.
	 * @return string Adresse mit entfernten Platzhaltern/Entities.
	 */
	private static function commerce_strip_url_placeholders( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return '';
		}
		$url = html_entity_decode( $url, ENT_QUOTES );
		return (string) preg_replace( '/\{[A-Za-z0-9_]+\}/', '', $url );
	}

	/**
	 * Is this html NOTHING BUT our own generated buttons (#Z1)?
	 *
	 * #CTA-herkunft (2026-10-07, Tobias): NICHT MEHR AUFGERUFEN. Der Herkunfts-Schnitt läuft jetzt
	 * über die Klasse 'wi-commerce-cta-ours' (siehe commerce_cta_html_is_our_offer()); die
	 * Button-Signatur allein durfte einen fremden CTA nicht mehr zu unserem machen. Bleibt als
	 * Referenz stehen, wird aber von keiner Stelle mehr befragt.
	 *
	 * The positive half of the button marker: every anchor in the html must be a button of ours
	 * (commerce_anchor_is_our_button()) and nothing may stand beside them but whitespace. A host who
	 * copies our button into his own CTA field and writes his own text around it therefore leaves a
	 * remainder — his html is his, and it is never touched.
	 *
	 * @param string $html CTA html to test.
	 * @return bool
	 */
	private static function commerce_html_is_only_our_buttons( $html ) {
		$html = trim( (string) $html );
		if ( '' === $html || ! preg_match_all( '/<a\b[^>]*>.*?<\/a>/is', $html, $matches ) || empty( $matches[0] ) ) {
			return false;
		}
		foreach ( $matches[0] as $anchor ) {
			if ( ! self::commerce_anchor_is_our_button( $anchor ) ) {
				return false;
			}
		}
		$rest = trim( (string) preg_replace( '/<a\b[^>]*>.*?<\/a>/is', ' ', $html ) );
		return '' === $rest;
	}

	/**
	 * Does ONE anchor carry the complete button signature of build_commerce_button_html() (#Z1)?
	 *
	 * Not the class alone: the class together with the two link attributes that only our generator
	 * writes (<a … target="_blank" rel="noopener noreferrer" class="wi-commerce-cta-btn" …> with an
	 * href). A host's own button therefore never matches by accident — and if he pasted ours, the
	 * composition test above still decides whether the field is his or ours.
	 *
	 * @param string $anchor One <a …>…</a> block.
	 * @return bool
	 */
	private static function commerce_anchor_is_our_button( $anchor ) {
		$anchor = (string) $anchor;
		foreach ( array( 'class="wi-commerce-cta-btn"', 'target="_blank"', 'rel="noopener noreferrer"' ) as $needle ) {
			if ( false === strpos( $anchor, $needle ) ) {
				return false;
			}
		}
		return (bool) preg_match( '/<a\b[^>]*\bhref\s*=/i', $anchor );
	}

	/**
	 * The voucher codes this campaign already carries (#CTA-neu, #FUND1).
	 *
	 * Read through the ONE form reader, so a campaign whose stored voucher came back as an object
	 * (measured: demo campaign 15 — 'codes' with it) does not look like a campaign without a
	 * voucher. Used where a code really answers a question: which code a new run has to REUSE
	 * instead of minting a second coupon (commerce_stored_coupon_code()).
	 *
	 * @param object $webinar Campaign.
	 * @return string[]
	 */
	private static function commerce_own_codes( $webinar ) {
		if ( ! is_object( $webinar ) || empty( $webinar->wi_commerce_coupon ) ) {
			return array();
		}
		$coupon = self::commerce_field_to_array( $webinar->wi_commerce_coupon );
		$codes  = array();
		foreach ( array( 'codes', 'usable_codes' ) as $key ) {
			if ( empty( $coupon[ $key ] ) ) {
				continue;
			}
			foreach ( self::commerce_field_to_array( $coupon[ $key ] ) as $one ) {
				if ( ! is_scalar( $one ) ) {
					continue;
				}
				$one = trim( (string) $one );
				if ( '' !== $one && ! in_array( $one, $codes, true ) ) {
					$codes[] = $one;
				}
			}
		}
		$single = ( isset( $coupon['code'] ) && is_scalar( $coupon['code'] ) ) ? trim( (string) $coupon['code'] ) : '';
		if ( '' !== $single && ! in_array( $single, $codes, true ) ) {
			$codes[] = $single;
		}
		return $codes;
	}

	/**
	 * Where a LIVE offer goes (#CTA-neu, 2026-09-28).
	 *
	 * The order is the whole point of the change: a NEW offer gets a NEW CTA. Our own earlier
	 * offer (recognised by its content) is UPDATED in place instead of duplicated, and a free or
	 * stock slot takes the new one. A CTA the host wrote himself is skipped, never taken — not
	 * even slot 1. Only the host's EXPLICIT "replace the visible offer" ($replace_visible) may
	 * take slot 1 from his own CTA; that stays the special case, never the normal way.
	 *
	 * #CTA-neu-entscheidet-der-host (2026-10-07, Tobias): "ein alter CTA öffnet sich", und dann
	 * war der Woo-Inhalt darin statt in einem neuen CTA. Der Grund war die AUTOMATISCHE
	 * In-place-Aktualisierung unserer eigenen früheren Offerte. Sie ist jetzt an $update_current
	 * gebunden: nur wenn der Host das Häkchen setzt, darf ein eigener Slot aktualisiert werden.
	 * Sonst wird unser eigener früherer CTA wie jeder andere bestehende behandelt — der Lauf
	 * nimmt einen FREIEN Slot und legt einen neuen CTA an.
	 *
	 * @param array  $live_ctas       Normalized live CTAs.
	 * @param array  $our_markers     Markup blocks recorded as ours (commerce_own_markers()).
	 * @param int    $needed          How many CTAs the offer needs.
	 * @param bool   $replace_visible The host explicitly allowed replacing the visible CTA.
	 * @param bool   $update_current  The host explicitly allowed updating his current CTA.
	 * @param array  $frame           The new offer (for the similarity test). With it, "update"
	 *                                means "update the CTA that shows the SAME target"; a CTA
	 *                                pointing somewhere else (Freemius vs. Woo shop) is never taken.
	 * @param int    $forced_slot     #CTA-frage (Tobias 2026-10-14): the slot the host NAMED in
	 *                                the console (0 = none named). See the branch below.
	 * @return array{slots:int[],reused:int[],replace_slot1:bool,forced:int}
	 */
	private static function commerce_live_slot_plan( $live_ctas, $our_markers, $needed, $replace_visible, $update_current = false, $frame = array(), $forced_slot = 0 ) {
		$needed    = max( 1, (int) $needed );
		$live_ctas = is_array( $live_ctas ) ? $live_ctas : array();
		$out       = array( 'slots' => array(), 'reused' => array(), 'replace_slot1' => false, 'forced' => 0 );

		// #CTA-frage (Tobias 2026-10-14): "dann muss es fragen welchen überschreiben". The host
		// NAMED the CTA — the console listed the slot with its tab name, the visible beginning of
		// its content and its state, and he picked it. That choice needs NEITHER the similarity
		// test NOR the ownership test above: both exist to protect him from a slot he did NOT
		// name. So the first block goes into his slot; a plain multi-product run (a STAGED offer
		// needs one block only) puts the further products into free slots as it always did.
		if ( (int) $forced_slot > 0 ) {
			$forced_slot = min( 50, max( 1, (int) $forced_slot ) );
			$key         = (string) $forced_slot;
			$existing    = ( isset( $live_ctas[ $key ] ) && is_array( $live_ctas[ $key ] ) && isset( $live_ctas[ $key ]['response'] ) )
				? (string) $live_ctas[ $key ]['response']
				: '';
			$rest        = self::commerce_free_slot_ids( $live_ctas, max( 0, $needed - 1 ) );
			$plan        = array_values( array_unique( array_merge( array( $forced_slot ), $rest ) ) );
			$out['slots']  = array_slice( $plan, 0, $needed );
			$out['forced'] = $forced_slot;
			// "reused" keeps its exact meaning: the run updated an offer of OURS. A slot the host
			// wrote himself — or an older WI block without our class, which counts as his — is not
			// "ours", so the notice then says WHERE it went instead of claiming an update.
			if ( self::commerce_cta_html_is_our_offer( $existing, $our_markers ) ) {
				$out['reused'] = array( $forced_slot );
			}
			return $out;
		}

		if ( $replace_visible && self::commerce_live_slot_is_host_owned( $live_ctas, '1', $our_markers ) ) {
			$slots              = array_merge( array( 1 ), self::commerce_free_slot_ids( $live_ctas, $needed - 1 ) );
			$out['slots']       = array_slice( $slots, 0, $needed );
			$out['replace_slot1'] = true;
			return $out;
		}

		$our_slots  = array();
		$free_slots = array();
		for ( $candidate = 1; $candidate <= 50; $candidate++ ) {
			$key = (string) $candidate;
			if ( ! isset( $live_ctas[ $key ] ) || ! is_array( $live_ctas[ $key ] ) ) {
				$free_slots[] = $candidate;
				continue;
			}
			$response = isset( $live_ctas[ $key ]['response'] ) ? (string) $live_ctas[ $key ]['response'] : '';
			if ( self::commerce_cta_html_is_our_offer( $response, $our_markers ) ) {
				// #CTA-herkunft (2026-10-07, Tobias): unser früherer CTA wird nur aktualisiert,
				// wenn BEIDES stimmt —
				//   1. der Host hat es ausdrücklich erlaubt ($update_current), UND
				//   2. der CTA zeigt dasselbe Ziel wie die neue Offerte ($frame).
				// Punkt 2 ist die Ähnlichkeit: ein Freemius-Checkout ist kein Woo-Checkout, also
				// wird er nicht angefasst — Freemius → Freemius (Affiliate/Coupon geändert) schon.
				// Ohne beide Bedingungen zählt der Slot wie jeder bestehende: der Lauf nimmt einen
				// freien und legt einen NEUEN CTA daneben.
				if ( $update_current && self::commerce_cta_matches_frame( $response, $frame ) ) {
					$our_slots[] = $candidate;
				}
				continue;
			}
			if ( self::commerce_live_slot_is_host_owned( $live_ctas, $key, $our_markers ) ) {
				continue; // His CTA — never taken.
			}
			$free_slots[] = $candidate;
		}

		// Without the tick only FREE slots count: our own earlier offer keeps standing and the
		// new offer lands beside it. With the tick our slots keep their old priority (update in
		// place), exactly as before.
		//
		// #CTA-darunter (Tobias 15.10.2026): "wenn checkbox nicht angehackt ist dann neuen cta
		// darunter". Gemessen: ohne Häkchen nahm der Plan den ERSTEN freien Slot (die Lücke) — der
		// neue CTA konnte mitten in der eigenen Liste landen (Kampagne 10: Slot 13, ein Slot des
		// Hosts). Ohne Häkchen wird deshalb IMMER unterhalb der bestehenden Liste angelegt (höchster
		// belegter Slot + 1), niemals in einer Lücke. Mit Häkchen bleibt alles wie bisher.
		if ( ! $update_current && ! empty( $free_slots ) ) {
			$free_slots = array( self::commerce_slot_below_list( $live_ctas ) );
		}
		$plan          = $update_current ? array_merge( $our_slots, $free_slots ) : $free_slots;
		$out['slots']  = array_slice( $plan, 0, $needed );
		$out['reused'] = array_slice( $our_slots, 0, count( $out['slots'] ) );
		return $out;
	}

	/**
	 * The first slot BELOW the campaign's own CTA list — where a new CTA goes (#CTA-darunter).
	 *
	 * Tobias 15.10.2026: "wenn checkbox nicht angehackt ist dann neuen cta darunter". Read as the
	 * highest occupied slot + 1 (at least 2 — slot 1 belongs to the host's own offer box), so a
	 * new offer never lands in a GAP of the host's list and never in his slot.
	 *
	 * @param array $live_ctas Normalized live CTAs.
	 * @return int Slot id for the first new CTA.
	 */
	private static function commerce_slot_below_list( $live_ctas ) {
		$highest = 1;
		foreach ( (array) $live_ctas as $key => $slot ) {
			$id = (int) $key;
			if ( $id > $highest ) {
				$highest = $id;
			}
		}
		return min( 50, $highest + 1 );
	}

	/**
	 * Slot ids from 2 upwards that are empty or stock — the overflow for a multi-product offer.
	 *
	 * @param array $live_ctas Normalized live CTAs.
	 * @param int   $needed    How many further slots are wanted.
	 * @return int[]
	 */
	private static function commerce_free_slot_ids( $live_ctas, $needed ) {
		$needed = max( 0, (int) $needed );
		$out    = array();
		if ( $needed < 1 ) {
			return $out;
		}
		for ( $candidate = 2; $candidate <= 50 && count( $out ) < $needed; $candidate++ ) {
			$key = (string) $candidate;
			$slot = isset( $live_ctas[ $key ] ) ? $live_ctas[ $key ] : null;
			if ( self::commerce_live_slot_is_free( $slot ) ) {
				$out[] = $candidate;
			}
		}
		return $out;
	}

	/**
	 * May a NEW CTA be added to an EVERGREEN campaign's Auto-Webinar list (#CTA-neu)?
	 *
	 * Mirrors the renderer's own gate exactly (WebinarignitionManager::webinarignition_get_webinar_cta_by_position()):
	 * the additional CTAs are only merged while the offer is TIMED ('time' === auto_action) and
	 * the multiple-CTA feature is on. Anything else would write a CTA into a list nobody draws —
	 * a placement we would then have to call "placed" while the participant sees nothing. When
	 * this returns false, the caller reports blocked_by_host (the explicit "replace" click) instead.
	 *
	 * @param object $webinar Campaign.
	 * @return bool
	 */
	private static function commerce_evergreen_can_add_cta( $webinar ) {
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		// The renderer gates the list on 'time' === auto_action …
		if ( 'time' !== ( isset( $webinar->auto_action ) ? (string) $webinar->auto_action : '' ) ) {
			return false;
		}
		// … and on the multiple-CTA feature, asked through the SAME class the renderer asks.
		if ( class_exists( 'WebinarignitionPowerups' ) && method_exists( 'WebinarignitionPowerups', 'webinarignition_is_multiple_cta_enabled' ) ) {
			return (bool) WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar );
		}
		return true;
	}

	/**
	 * One entry of the Auto-Webinar CTA list by the NUMBER the host read (#CTA-frage, 2026-10-14).
	 *
	 * The console lists the box and every list entry with its number (1 = first entry). This
	 * resolves such a number back to the stored key — and ONLY when the entry really exists: the
	 * list is what the host edits himself, so it may have changed between his click and the write.
	 * A number nobody answers returns position 0 / key null, and the caller writes nothing.
	 *
	 * @param object $webinar  Campaign.
	 * @param int    $position 1-based number in the list.
	 * @return array{position:int,key:mixed}
	 */
	private static function commerce_evergreen_cta_at_position( $webinar, $position ) {
		$out = array( 'position' => 0, 'key' => null );
		$position = (int) $position;
		if ( ! is_object( $webinar ) || $position < 1 || empty( $webinar->additional_autoactions ) ) {
			return $out;
		}
		$list = maybe_unserialize( $webinar->additional_autoactions );
		if ( ! is_array( $list ) ) {
			return $out;
		}
		$seen = 0;
		foreach ( $list as $key => $entry ) {
			++$seen;
			if ( $seen !== $position ) {
				continue;
			}
			$copy = ( is_array( $entry ) && isset( $entry['auto_action_copy'] ) ) ? (string) $entry['auto_action_copy'] : '';
			// An EMPTY entry is not an offer the host could have read in the list — the console does
			// not list it either, so it cannot be the one he named.
			if ( '' === trim( $copy ) ) {
				continue;
			}
			$out['position'] = $position;
			$out['key']      = $key;
			return $out;
		}
		return $out;
	}

	/**
	 * Our own earlier offer inside an EVERGREEN campaign's Auto-Webinar CTA list (#CTA-neu).
	 *
	 * The counterpart of the live slot reuse: a second "put the offer in the room" must update
	 * the CTA this path added before, not add another one. Recognised by CONTENT again (see
	 * commerce_cta_html_is_our_offer()).
	 *
	 * @param object $webinar      Campaign.
	 * @param array  $our_markers  Markup blocks recorded as ours (commerce_own_markers()).
	 * @param array  $frame        The new offer (for the similarity test, #CTA-herkunft). Given,
	 *                             only an entry showing the SAME target is returned — a Freemius
	 *                             entry is never the match for a Woo offer.
	 * @return array{position:int,key:mixed} position 0 = none found (1-based number in the list).
	 */
	private static function commerce_evergreen_our_cta( $webinar, $our_markers, $frame = array() ) {
		$out = array( 'position' => 0, 'key' => null );
		if ( ! is_object( $webinar ) || empty( $webinar->additional_autoactions ) ) {
			return $out;
		}
		$list = maybe_unserialize( $webinar->additional_autoactions );
		if ( ! is_array( $list ) ) {
			return $out;
		}
		$position = 0;
		foreach ( $list as $key => $entry ) {
			++$position;
			$copy = ( is_array( $entry ) && isset( $entry['auto_action_copy'] ) ) ? (string) $entry['auto_action_copy'] : '';
			if ( '' === trim( $copy ) || ! self::commerce_cta_html_is_our_offer( $copy, $our_markers ) ) {
				continue;
			}
			// #CTA-herkunft: ohne das Frame ist die Ähnlichkeit nicht prüfbar — dann gilt der
			// Eintrag als Treffer (Alt-Verhalten, kein Regress für Aufrufer ohne Frame). MIT Frame
			// muss die Ziel-Adresse übereinstimmen, sonst ist es ein anderer CTA.
			if ( empty( $frame ) || self::commerce_cta_matches_frame( $copy, $frame ) ) {
				$out['position'] = $position;
				$out['key']      = $key;
				return $out;
			}
		}
		return $out;
	}

	/**
	 * Write the new offer copy into one entry of the Auto-Webinar CTA list, nothing else (#CTA-neu).
	 *
	 * @param object $webinar  Campaign.
	 * @param mixed  $key      The entry's key in the stored list.
	 * @param string $cta_html The offer html.
	 * @return bool
	 */
	private static function commerce_evergreen_update_cta( $webinar, $key, $cta_html ) {
		if ( ! is_object( $webinar ) || null === $key || '' === trim( (string) $cta_html ) || empty( $webinar->additional_autoactions ) ) {
			return false;
		}
		$list = maybe_unserialize( $webinar->additional_autoactions );
		if ( ! is_array( $list ) || ! isset( $list[ $key ] ) || ! is_array( $list[ $key ] ) ) {
			return false;
		}
		$list[ $key ]['auto_action_copy'] = (string) $cta_html;
		$webinar->additional_autoactions  = serialize( $list );
		return true;
	}

	/**
	 * The reveal time a NEW evergreen CTA shows from — the campaign's own.
	 *
	 * @param object $webinar Campaign.
	 * @return string
	 */
	private static function commerce_evergreen_reveal_time( $webinar ) {
		$time = ( is_object( $webinar ) && ! empty( $webinar->auto_action_time ) ) ? (string) $webinar->auto_action_time : '';
		return ( '' !== trim( $time ) ) ? $time : '0:00';
	}

	/**
	 * Add the offer as a NEW CTA to an EVERGREEN campaign's Auto-Webinar list (#CTA-neu).
	 *
	 * The list the host edits himself ("Additional CTA Settings", campaign field
	 * additional_autoactions — read by WebinarignitionManager::webinarignition_get_webinar_cta_by_position()).
	 * One entry is APPENDED, with the same key shape the editor writes; the host's own offer box
	 * (auto_action_copy) and every entry already in the list stay byte-identical — that is the
	 * whole point: "a new CTA, not the existing one overwritten".
	 *
	 * @param object $webinar  Campaign.
	 * @param string $cta_html The offer html to place.
	 * @return int The CTA's number in the rendered list (0 = nothing was added).
	 */
	private static function commerce_evergreen_append_cta( $webinar, $cta_html ) {
		if ( ! is_object( $webinar ) || '' === trim( (string) $cta_html ) ) {
			return 0;
		}
		$list = array();
		if ( ! empty( $webinar->additional_autoactions ) ) {
			$list = maybe_unserialize( $webinar->additional_autoactions );
		}
		if ( ! is_array( $list ) ) {
			$list = array();
		}
		$position = ! empty( $webinar->cta_position ) ? (string) $webinar->cta_position : 'outer';
		if ( ! in_array( $position, array( 'outer', 'overlay' ), true ) ) {
			$position = 'outer';
		}
		$list[] = array(
			'cta_position'             => $position,
			'cta_alignment'            => ! empty( $webinar->cta_alignment ) ? (string) $webinar->cta_alignment : 'Center',
			'auto_action_time'         => self::commerce_evergreen_reveal_time( $webinar ),
			'auto_action_time_end'     => ! empty( $webinar->auto_action_time_end ) ? (string) $webinar->auto_action_time_end : '',
			'auto_action_copy'         => (string) $cta_html,
			'cta_iframe'               => 'no',
			'cta_iframe_sc'            => '',
			'auto_action_btn_copy'     => __( 'Webinar offer', 'webinar-ignition' ),
			'auto_action_url'          => '',
			'replay_order_color'       => ! empty( $webinar->replay_order_color ) ? (string) $webinar->replay_order_color : '',
			'auto_action_max_width'    => ! empty( $webinar->auto_action_max_width ) ? (string) $webinar->auto_action_max_width : '60%',
			'auto_action_transparency' => isset( $webinar->auto_action_transparency ) ? (string) $webinar->auto_action_transparency : '0',
		);
		// Stored the same way the editor stores it (a serialized list in its own campaign field).
		$webinar->additional_autoactions = serialize( $list );
		// The rendered number: the main CTA is index 0, our appended entry is the last one.
		return count( $list );
	}

	/**
	 * A short, tag-free preview of an offer the host wrote himself, for the console notice.
	 *
	 * @param mixed $value Stored field value.
	 * @param int   $max   Maximum length.
	 * @return string
	 */
	private static function commerce_excerpt( $value, $max = 90 ) {
		$text = trim( preg_replace( '/\s+/', ' ', (string) wp_strip_all_tags( (string) $value ) ) );
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_substr' ) ) {
			return ( mb_strlen( $text ) > $max ) ? mb_substr( $text, 0, $max ) . '…' : $text;
		}
		return ( strlen( $text ) > $max ) ? substr( $text, 0, $max ) . '…' : $text;
	}

	/**
	 * Put the webinar's own parameters onto a checkout URL — product, voucher, token.
	 *
	 * Only 'woo' gets them: the voucher lives in a WooCommerce shop and the token is what
	 * lets that shop tell "buyer from webinar X" from a stranger with the link. The token's
	 * VALUE is the literal '{WI_AT}' — this method never signs anything (Strang A builds and
	 * resolves the token); it only records where it goes.
	 *
	 * A parameter the host already put in his URL is never duplicated or overwritten (same
	 * rule as wi_agent_checkout_build_url()).
	 *
	 * @param string $src        Checkout URL (may already carry placeholders).
	 * @param string $provider   Provider tag.
	 * @param int    $product_id Product id, 0 = none.
	 * @param string $code       Voucher code, '' = none.
	 * @return string
	 */
	private static function commerce_offer_url( $src, $provider, $product_id, $code ) {
		if ( 'woo' !== $provider ) {
			return $src;
		}
		$params = array();
		if ( $product_id > 0 ) {
			$params['add-to-cart'] = (string) $product_id;
		}
		if ( '' !== (string) $code ) {
			// 'alg_apply_coupon' is the parameter the shop's URL-coupon extension reads — the
			// same one the console's own WooCommerce example (inc/lp/console/air.php) uses.
			$params['alg_apply_coupon'] = (string) $code;
		}
		$token_param = function_exists( 'wi_agent_checkout_token_param' ) ? (string) wi_agent_checkout_token_param( $provider ) : '';
		if ( '' === $token_param ) {
			$token_param = 'wi_at';
		}
		$params[ $token_param ] = '{WI_AT}';

		if ( function_exists( 'wi_agent_checkout_append_query_args' ) ) {
			return wi_agent_checkout_append_query_args( $src, $params );
		}
		return self::append_commerce_query_args( $src, $params );
	}

	/**
	 * Minimal stand-in for wi_agent_checkout_append_query_args() for a build where the
	 * checkout-links file was not loaded: same rules (fragment kept, right glue, values
	 * never escaped — a rawurlencode() would destroy '{WI_AT}').
	 *
	 * @param string $url  URL.
	 * @param array  $args key => raw value.
	 * @return string
	 */
	private static function append_commerce_query_args( $url, $args ) {
		$url = trim( (string) $url );
		if ( '' === $url || ! is_array( $args ) || empty( $args ) ) {
			return $url;
		}
		$fragment = '';
		$hash_pos = strpos( $url, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $url, $hash_pos );
			$url      = substr( $url, 0, $hash_pos );
		}
		$existing  = array();
		$q_pos     = strpos( $url, '?' );
		$has_query = false !== $q_pos;
		if ( $has_query ) {
			wp_parse_str( substr( $url, $q_pos + 1 ), $existing );
		}
		$additions = array();
		foreach ( $args as $key => $value ) {
			$key = (string) $key;
			if ( '' === $key || array_key_exists( $key, $existing ) ) {
				continue;
			}
			$additions[] = rawurlencode( $key ) . '=' . (string) $value;
		}
		if ( empty( $additions ) ) {
			return $url . $fragment;
		}
		$glue = ( ! $has_query ) ? '?' : ( ( '?' === substr( $url, -1 ) || '&' === substr( $url, -1 ) ) ? '' : '&' );
		return $url . $glue . implode( '&', $additions ) . $fragment;
	}

	/**
	 * Split an offer URL into "what the frame may load at once" and "what really buys" (#A-ADD2CART).
	 *
	 * An iFrame loads its `src` the moment it is inserted into the document — a hidden one too.
	 * A `?add-to-cart=` in that src therefore puts the product into the participant's shop cart
	 * BEFORE he clicked anything, and without a single word: measured on the demo (campaign 15,
	 * replay page, shop = same site) the page shipped three such frames and the cart held two
	 * products within 30 s of opening it, no click at all. With three offer stages every visitor
	 * of the room collects three products he never asked for, and the host reads "3 in the cart".
	 *
	 * The parameter is therefore taken OUT of the URL the frame is allowed to preload and kept
	 * beside it (the wrapper's data-wi-buy-src, see commerce_cta_html_for_src()); it travels into
	 * the frame only when the participant really clicks the offer. Every other parameter — the
	 * voucher (`alg_apply_coupon`) and the sign-in token (`wi_at`) — stays in the shown URL
	 * character for character.
	 *
	 * Nothing is re-encoded: `{WI_AT}` must survive the button href and the frame src, so the
	 * query is edited as plain text — the same rule append_commerce_query_args() follows.
	 *
	 * @param string $src Final offer URL.
	 * @return array{view:string,buy:string,keep:string,frag:string} view: URL without the
	 *               add-to-cart parameter (what the frame loads at once); buy: the full URL behind
	 *               the click, '' when there is nothing to defer (then today's markup goes out
	 *               unchanged); keep: the remaining query, raw, without the '?'; frag: the
	 *               fragment, '#' included. view and buy are what the markup needs — keep/frag
	 *               exist so the SHOWN address can be rebuilt on a different page
	 *               (commerce_product_view_url()) without losing voucher or token.
	 */
	private static function commerce_split_buy_src( $src ) {
		$src = trim( (string) $src );
		$out = array( 'view' => $src, 'buy' => '', 'keep' => '', 'frag' => '' );
		// WooCommerce's URL shortcut is spelled `add-to-cart` (WC_Form_Handler reads
		// $_REQUEST['add-to-cart']). The underscore spelling is a form/action NAME, not a
		// cart-add parameter — it is deliberately not touched here: a host's own URL must not
		// lose a parameter just because a word looks similar.
		if ( '' === $src || false === stripos( $src, 'add-to-cart' ) ) {
			return $out;
		}

		$full     = $src;
		$fragment = '';
		$hash_pos = strpos( $src, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $src, $hash_pos );
			$src      = substr( $src, 0, $hash_pos );
		}
		$q_pos = strpos( $src, '?' );
		if ( false === $q_pos ) {
			return $out; // The word only stands in the path — not WooCommerce's parameter.
		}

		$base  = substr( $src, 0, $q_pos );
		$keep  = array();
		$found = false;
		foreach ( explode( '&', substr( $src, $q_pos + 1 ) ) as $part ) {
			$eq    = strpos( $part, '=' );
			$name  = ( false === $eq ) ? $part : substr( $part, 0, $eq );
			$name  = strtolower( trim( rawurldecode( $name ) ) );
			if ( 'add-to-cart' === $name ) {
				$found = true;
				continue;
			}
			$keep[] = $part;
		}
		if ( ! $found ) {
			return $out;
		}

		return array(
			'view' => $base . ( empty( $keep ) ? '' : '?' . implode( '&', $keep ) ) . $fragment,
			'buy'  => $full,
			'keep' => implode( '&', $keep ),
			'frag' => $fragment,
		);
	}

	/**
	 * The address the offer frame is allowed to SHOW (#A-PRODUKTSEITE, Tobias 2026-09-29).
	 *
	 * #A-ADD2CART took `add-to-cart` out of the shown URL — and left the participant looking at a
	 * bare checkout page ("Your cart is currently empty"), which reads like a broken shop at the
	 * very moment he is supposed to buy. A frame that shows the PRODUCT answers every question the
	 * visitor has before he clicks (what is it, what does it cost, picture, "Add to cart") and the
	 * cart stays empty, because nothing is added by looking.
	 *
	 * Two honest ways to the product's own address, never a guess:
	 *
	 *   1. The shop IS this WordPress (the host's own shop): get_permalink() knows the canonical
	 *      address. It is used only when its HOST is the host of the offer URL — on the room's site
	 *      a post id may well exist and mean something entirely different.
	 *   2. The shop is another site (measured set-up: the room on webinarignition.com, the shop on
	 *      demo.webinarignition.com): the base of the offer URL already carries the shop's own
	 *      prefix, and WordPress itself resolves `?p=<id>` to the product's canonical address
	 *      (measured: 301 → /product/course-membership/, 200). No product id means no product page:
	 *      the caller keeps what was there before.
	 *
	 * The parameters that must not get lost — the voucher (`alg_apply_coupon`) and the sign-in
	 * token (`wi_at`, `{WI_AT}` unresolved) — travel along onto the product page, character for
	 * character: the shop reads them into its session there just as it did on the checkout page.
	 *
	 * @param string $src         Final offer URL (the buy URL; the scheme/host/path is borrowed).
	 * @param string $provider    Provider tag ('woo' only is served here).
	 * @param int    $product_id  Product id of this offer block (0 = nothing to show).
	 * @param string $keep_query  Query the split kept, raw, without the '?'.
	 * @param string $fragment    Fragment, '#' included.
	 * @return string Product page URL, '' when there is nothing to change.
	 */
	private static function commerce_product_view_url( $src, $provider, $product_id, $keep_query = '', $fragment = '' ) {
		$product_id = (int) $product_id;
		if ( 'woo' !== $provider || $product_id < 1 ) {
			return '';
		}
		$base = self::commerce_url_base( $src );
		if ( '' === $base ) {
			return '';
		}

		$product    = '';
		$base_host  = strtolower( (string) wp_parse_url( $base, PHP_URL_HOST ) );
		// Only a real product of THIS shop: an id that names a page or a post here would show
		// something else entirely. The post-type test needs WooCommerce's 'product' to be
		// registered — where it is not, the `?p=` form below answers with the same post anyway.
		if ( 'product' === get_post_type( $product_id ) ) {
			$permalink = get_permalink( $product_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$link_host = strtolower( (string) wp_parse_url( $permalink, PHP_URL_HOST ) );
				if ( '' !== $link_host && $link_host === $base_host ) {
					$product = $permalink;
				}
			}
		}
		if ( '' === $product ) {
			// A foreign shop keeps its own prefix (a subdirectory install included); `?p=` is
			// WordPress' own address form, not an invention of this file.
			$product = $base . '?p=' . $product_id;
		}

		$keep_query = trim( (string) $keep_query );
		if ( '' !== $keep_query ) {
			$product .= ( false === strpos( $product, '?' ) ) ? '?' : '&';
			$product .= $keep_query;
		}
		return $product . (string) $fragment;
	}

	/**
	 * Scheme, host and path of a URL — everything the query and the fragment are not.
	 *
	 * @param string $url URL.
	 * @return string '' when the URL carries no scheme/host.
	 */
	private static function commerce_url_base( $url ) {
		$url   = trim( (string) $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' )
			. ( isset( $parts['path'] ) ? (string) $parts['path'] : '' );
	}

	/**
	 * The frame name one offer block buys into (#A-ADD2CART).
	 *
	 * Deterministic and per product, so the button of a block always names its own frame — also
	 * when the same stored offer is rendered twice on one page (overlay + sidebar). Plain
	 * alphanumerics only: the Advanced iFrame shortcode runs its own sanitiser over `name` and
	 * would turn a dash into an underscore.
	 *
	 * @param int $product_id Product id of this block (0 = no product list).
	 * @return string
	 */
	private static function commerce_buy_frame_name( $product_id ) {
		return 'wibuy' . absint( $product_id );
	}

	/**
	 * Live-room CTA markup for one ready checkout URL — an iframe shortcode, or a plain link
	 * when the target cannot be embedded (#P122).
	 *
	 * @param string $src              Final checkout URL (may still carry WI placeholders).
	 * @param bool   $recommend_button True = plain link.
	 * @param int    $product_id       Product id of this block (0 = none), only used to name the
	 *                                 frame the offer's own button buys into (#A-ADD2CART) and to
	 *                                 build the PRODUCT page the frame shows (#A-PRODUKTSEITE).
	 * @param string $provider         Provider tag ('woo' gets the product page as the shown
	 *                                 address; every other provider keeps today's behaviour).
	 * @param bool   $offer_card_short True = the host asked for the compact card (#K2-offer-card):
	 *                                 the shown address carries the marker the shop reads.
	 * @return string
	 */
	private static function commerce_cta_html_for_src( $src, $recommend_button, $product_id = 0, $provider = '', $offer_card_short = false, $offer_sticky = false ) {
		if ( $recommend_button ) {
			// Provider is known to send X-Frame-Options: DENY (or equivalent) — an
			// iframe would leave the participant looking at an empty box, so a plain
			// link goes into the live room instead.
			return self::build_commerce_button_html( $src );
		}

		// #A-ADD2CART (2026-09-29, Tobias): the frame must never BUY by itself. The add-to-cart
		// parameter is therefore stripped out of the shipped src and carried by the block's own
		// button, whose `target` is the frame's own name — one click, no JavaScript, and it works
		// the same in the live room, on the replay page and in an evergreen offer box. An offer
		// URL without the parameter (a provider that carries no product id) goes out exactly as
		// it always did.
		$parts = self::commerce_offer_view_buy( $src, $product_id, $provider, $offer_card_short );
		if ( '' === $parts['buy'] ) {
			return sprintf(
				'[advanced_iframe src="%s" width="100%%" height="100%%" transparency="true" scrolling="auto"]',
				// Do not esc_url() the full src — it strips {EMAIL}/{FIRSTNAME}/{LASTNAME}/{WI_AT}.
				esc_attr( $src )
			);
		}

		$frame = self::commerce_buy_frame_name( $product_id );
		// §9 (Tobias 2026-09-29): the green "Go to checkout" button was written BEFORE the frame,
		// so it sat ABOVE the product/checkout the participant is looking at — the click target
		// belongs where the decision happens, at the BOTTOM. Same block, same z-index lift (the
		// room's loading shell lies over the whole box, and in the overlay it keeps pointer-events
		// — measured on the demo replay page: the shell (z-index 1) lay over the button and
		// swallowed every click. The block therefore lifts itself above that layer: one click
		// target the participant really has), only the order inside it changed.
		return sprintf(
			'<div class="wi-commerce-cta-embed wi-commerce-cta-ours%5$s" data-wi-buy-src="%1$s" data-wi-view-src="%2$s" style="position:relative;z-index:6;">[advanced_iframe src="%2$s" name="%4$s" width="100%%" height="100%%" transparency="true" scrolling="auto"]%3$s</div>',
			// The buy URL is a data attribute here (never a preloaded src) and the button href is
			// the same string — esc_attr() leaves {WI_AT} intact in both, esc_url() would not.
			esc_attr( $parts['buy'] ),
			esc_attr( $parts['view'] ),
			self::build_commerce_button_html( $parts['buy'], $frame ),
			esc_attr( $frame ),
			// #CTA-zwei Teil 2: the pinned-button switch (empty = today's behaviour).
			$offer_sticky ? ' wi-commerce-cta-sticky' : ''
		);
	}

	/**
	 * What the frame may show and what really buys, for one offer URL (#A-ADD2CART/#A-PRODUKTSEITE).
	 *
	 * One reader for both shapes: the plain block (commerce_cta_html_for_src) and the staged block
	 * (commerce_stages_html). Kept apart so the two can never drift into different addresses.
	 *
	 * @param string $src        Final offer URL (may still carry WI placeholders).
	 * @param int    $product_id Product id of this offer block.
	 * @param string $provider   Provider tag.
	 * @param bool   $offer_card_short True = compact card (#K2-offer-card) — the shown address then
	 *                                 carries the marker the shop reads.
	 * @return array{view:string,buy:string} buy: '' when there is nothing to defer (then the
	 *               caller keeps today's behaviour: the src goes out as it is).
	 */
	private static function commerce_offer_view_buy( $src, $product_id, $provider, $offer_card_short = false ) {
		$split = self::commerce_split_buy_src( $src );
		if ( '' === $split['buy'] ) {
			return array( 'view' => (string) $src, 'buy' => '' );
		}

		// #A-PRODUKTSEITE (2026-09-29, Tobias): the shown address is the PRODUCT, not the bare
		// checkout the stripped parameter left behind ("Your cart is currently empty" — measured
		// on the demo shop). The frame shows what can be bought and the cart stays empty; the
		// click still buys into this same frame. Without a product id nothing changes.
		$view         = $split['view'];
		$product_view = self::commerce_product_view_url( $src, $provider, $product_id, $split['keep'], $split['frag'] );
		if ( '' !== $product_view ) {
			$view = $product_view;
		}

		// #K1/#K2-offer-card (2026-09-30, Tobias): the SHOWN address carries the two markers the
		// shop reads — "this page stands inside an offer frame" (wi_offer, K1: no "Related
		// products" below the offer) and, only when the host asked for it, "show the short card"
		// (wi_card, K2: the long description stays hidden). They belong to the shown address ONLY:
		// the buy URL goes out byte-identical, because that is the address the voucher gate and the
		// order are built from, and a marker there could reach a URL the shop compares.
		$view = self::commerce_offer_view_marker( $view, $offer_card_short );

		return array( 'view' => $view, 'buy' => $split['buy'] );
	}

	/**
	 * The offer-frame markers on the SHOWN address (#K1/#K2-offer-card, 2026-09-30, Tobias).
	 *
	 * The shop (`inc/wi-woo-cta-coupon.php`, wi_offer_card_*) reads them back and does exactly two
	 * things with them: inside an offer frame the product page shows no "Related products" block,
	 * and with `wi_card=short` it also hides the long description. A shop WITHOUT WebinarIgnition
	 * ignores both parameters — the offer then looks exactly as it did before, nothing breaks.
	 *
	 * The fragment stays LAST (a `#tab-description` deep link would otherwise become part of a query
	 * value and the browser would never scroll): the markers are inserted before it, never after.
	 *
	 * @param string $url          The address the frame shows.
	 * @param bool   $card_short   Add the compact marker too?
	 * @return string
	 */
	private static function commerce_offer_view_marker( $url, $card_short = false ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return $url;
		}

		$fragment = '';
		$hash     = strpos( $url, '#' );
		if ( false !== $hash ) {
			$fragment = substr( $url, $hash );
			$url      = substr( $url, 0, $hash );
		}

		$url .= ( false === strpos( $url, '?' ) ) ? '?' : '&';
		$url .= 'wi_offer=1';
		if ( ! empty( $card_short ) ) {
			$url .= '&wi_card=short';
		}

		return $url . $fragment;
	}

	/**
	 * One frame, several stages — the sales ladder in the room (#A-STUFEN, Tobias 2026-09-29).
	 *
	 * Built only for the frame path of a multi-product WooCommerce offer (see $offer_is_staged in
	 * apply_commerce_frame()). The shape, and why it is this shape:
	 *
	 *   • ONE [advanced_iframe] carries every stage. The stage buttons are plain links whose
	 *     `target` is that frame's name, so a click loads the next product INTO the frame the
	 *     participant already has — the element is never replaced, and the cart he filled stays
	 *     filled. (A hidden second frame per stage was the other candidate; it loads N product
	 *     pages at once and Tobias decided against it: "Ein Iframe, ein Warenkorb, mehrere Stufen.")
	 *   • The stage links work WITHOUT JavaScript — the target attribute alone navigates the frame.
	 *     JavaScript only keeps the block's own "Go to checkout" button in step with the stage on
	 *     screen (assets/webinarignition-cta-live-frontend-a312.js, wiCommerceStages) and shows the
	 *     veil while a stage loads.
	 *   • The button comes LAST, after the frame — the §9 rule (where the decision happens) holds
	 *     for a staged block exactly as it does for a single one.
	 *   • Stage labels come from the product's own title, and only from THIS site's product: a
	 *     foreign shop's id may name anything here, so the host of the shown address has to be this
	 *     site's host (same guard as commerce_product_view_url()). Otherwise "Offer N".
	 *
	 * @param array  $offer_plan array of array{url:string,product_id:int}.
	 * @param string $provider   Provider tag.
	 * @param bool   $offer_card_short True = compact card (#K2-offer-card); every stage's shown
	 *                                 address then carries the shop's marker.
	 * @return string Markup, '' when fewer than two stages really defer a buy (caller falls back).
	 */
	private static function commerce_stages_html( $offer_plan, $provider, $offer_card_short = false, $offer_sticky = false ) {
		$stages = array();
		foreach ( (array) $offer_plan as $index => $one_offer ) {
			$product_id = isset( $one_offer['product_id'] ) ? (int) $one_offer['product_id'] : 0;
			$parts      = self::commerce_offer_view_buy( isset( $one_offer['url'] ) ? $one_offer['url'] : '', $product_id, $provider, $offer_card_short );
			if ( '' === $parts['buy'] ) {
				continue;
			}
			$stages[] = array(
				'view'       => $parts['view'],
				'buy'        => $parts['buy'],
				'product_id' => $product_id,
				'label'      => self::commerce_stage_label( $product_id, (int) $index, $parts['view'] ),
			);
		}
		if ( count( $stages ) < 2 ) {
			return '';
		}

		$frame = self::commerce_buy_frame_name( $stages[0]['product_id'] );

		// #CTA-zwei (2026-10-02, Tobias): "Der Teilnehmer sieht NUR den einen Angebotsrahmen + den
		// Warenkorb darunter — keine Pfeile, keine Chips im Angebotsblock. Pfeile UND Chips leben in
		// der HOST-Werkstatt (#cta-controls-bar)." The CHIP RING therefore leaves the participant's
		// row: he gets the shown stage's plain LABEL between the two arrows. The chips are NOT
		// deleted — they ride in a separate, host-only copy ($host_nav below) whose visibility is
		// decided at RENDER time by the room's own role signal (#is-user-admin), never here (§FUND1).
		//
		// The middle of the row is a LABEL, never an <a>: commerce_html_is_only_our_buttons()
		// (part2.php:14289) fails a block whose anchors are not ALL our button signature, and a
		// green "Go to checkout" anchor in the middle would make the CTA unrecognisable on the next
		// run. A <span> carries no such risk and needs no wp_kses whitelist entry.
		// #Stufe-weg (Tobias 21.10.2026, im Teilnehmer-Bild gemessen): ueber dem Angebot stand
		// "Angebot 1", obwohl der Teilnehmer nur das Angebot braucht. Die Beschriftung ist
		// Host-Werkzeug wie der Chip-Ring und die Pfeile: sie traegt denselben Marker und wird
		// vom Raum beim Teilnehmer entfernt, beim Host eingeblendet.
		$nav = sprintf(
			'<span class="wi-commerce-stage-label" data-wi-host-nav="1" hidden>%s</span>',
			esc_html( $stages[0]['label'] )
		);

		// #K3-pfeile (2026-09-30, Tobias): "von einem Offer zum nächsten durchschalten, statt dem
		// Neuladen. Einfach ein Next — und vielleicht auch ein Zurück. Zwei Pfeile, einer links,
		// einer rechts." The two arrows step ONE offer forward/backward through the SAME frame
		// (their `target` is the frame's name) — so a click on them never reloads the room and never
		// adds anything to the cart; the participant's cart stays filled.
		//
		// #CTA-zwei (2026-10-02, Tobias): "Beide Nachbarn stehen zur Bauzeit fest, kein
		// Zwischenspeicher, kein Kettenschlüssel nötig." Each arrow therefore carries the stage it
		// really steps to — data-wi-stage-view (its address) AND data-wi-stage-buy (its buy URL).
		// The first stage's "back" arrow has no neighbour and the last stage's "forward" arrow none:
		// both attributes stay PRESENT but EMPTY (same principle as `target`), so the structure is
		// identical wherever the role cut lands and the script has a stable home for its data.
		// #CTA-zwei Teil 1b (2026-10-02, Tobias): the arrows are HOST tooling too. The participant
		// sees ONLY the offer (label + frame + green button); the arrows ride in the same
		// render-time role cut as the chip ring. Both are emitted once and carry data-wi-host-nav="1"
		// + hidden — the room's front script reveals them for the host and REMOVES them for everyone
		// else (js: applyHostNavVisibility). Same string for both roles (the result is SAVED).
		$arrow_prev = self::commerce_stage_arrow_html( 'prev', $frame, '', '', '', true );
		$arrow_next = self::commerce_stage_arrow_html( 'next', $frame, (string) $stages[1]['view'], (string) $stages[1]['view'], (string) $stages[1]['buy'], true );
		$nav        = $arrow_prev . $nav . $arrow_next;

		// #CTA-zwei: the chip ring in its own nav, built exactly as it always was (class names,
		// href, target, data-wi-stage-buy) — it lives on ONLY inside the host-only copy below, so a
		// CTA saved through the console keeps its object and the host keeps his jump-to-stage ring.
		$host_nav = '';
		foreach ( $stages as $index => $stage ) {
			$is_active = ( 0 === $index );
			// #Stufen-Farben (Tobias 2026-10-17): die Stufe selbst steht jetzt AUCH im Markup
			// (data-wi-stage-index) — nicht abgeleitet aus der Position. Die Position war die falsche
			// Auskunft: alte, gespeicherte CTAs tragen die Pfeile in DERSELBEN Reihe wie die Chips
			// (Form B, 30.09.–02.10.2026), dort traf ein n-th-Selector jede Stufe um eins verschoben.
			// Der Index ist 1-basiert wie die sichtbare Nummer daneben.
			// Die Zahl in Klammern (Tobias 2026-10-18: „nur für den admin … inkl der freien Stufe"):
			// der gespeicherte Text trägt den Platzhalter, der Server ersetzt ihn beim Ausliefern durch
			// „(41)". Sie steht NUR im Host-Ring — der Teilnehmer bekommt den Ring nicht zu sehen.
			$wi_click_span = '<span class="wi-commerce-stage-clicks" data-wi-stage-product="' . (int) $stage['product_id'] . '">' . esc_html__( '({WI_STAGE_CLICKS})', 'webinar-ignition' ) . '</span>';
			$host_nav .= sprintf(
				'<a class="wi-commerce-stage-btn%1$s" href="%2$s" target="%3$s" rel="noopener noreferrer" role="tab" aria-selected="%4$s" data-wi-stage-buy="%5$s" data-wi-stage-index="%8$d" data-wi-stage-product="%9$d"><span class="wi-commerce-stage-num">%6$d</span><span class="wi-commerce-stage-name">%7$s</span>%10$s</a>',
				$is_active ? ' is-active' : '',
				esc_attr( $stage['view'] ),
				esc_attr( $frame ),
				$is_active ? 'true' : 'false',
				// The stage's own buy URL travels with the chip: it is what the block's button has
				// to point at once this stage is the one on screen. esc_attr() keeps {WI_AT} whole.
				esc_attr( $stage['buy'] ),
				(int) $index + 1,
				esc_html( $stage['label'] ),
				(int) $index + 1,
				(int) ( isset( $stage['product_id'] ) ? $stage['product_id'] : 0 ),
				$wi_click_span
			);
		}
		$host_copy = '';
		// #CTA-zwei (2026-10-02, Tobias): the participant gets the ONE offer + its button and
		// nothing else — no chip ring, no jump-to-stage. The chips live in the HOST's view only.
		//
		// #FUND1 (2026-10-02): the role is NOT decided here. This method runs on the WRITE path (a
		// console/AJAX build by an admin) and its result is SAVED (additional_cta_html,
		// auto_action_copy, live_ctas[slot]['response']) — a current_user_can() test here would bake
		// the host's chips into the string and serve them to every participant. The role is therefore
		// decided at RENDER time by the room itself: the chip ring is emitted ONCE, inside the block,
		// and carries data-wi-host-nav="1" + hidden. The room's own front script (which already knows
		// #is-user-admin, inc/lp/webinar-modern.php:563) reveals it for the host and drops it for
		// everyone else. Same string for both roles; the viewer's role decides.
		// #Fix17 (Tobias 2026-10-14): "Only admin sees the steps" — the host has to SEE that the
		// chip ring and the two arrows are HIS tooling, not something the participant gets. The
		// note rides INSIDE the host-only container, so it is revealed with the ring and
		// REMOVED with it for everyone else (assets/webinarignition-cta-live-frontend-a312.js:
		// applyHostNavVisibility() removes every [data-wi-host-nav] node for a non-host — the note
		// never survives into a participant's DOM, it is not merely invisible). Inline styles:
		// this string is saved into the campaign and rendered outside the console's stylesheet.
		//
		// #Hinweis-oben (Tobias 15.10.2026): "Das muss ganz sicher ganz oben stehen. Sonst
		// uebersieht das der Admin. Und dann denkt er sich, es funktioniert irgendwas nicht."
		// Der Satz stand UNTER dem Stufen-Ring — jetzt steht er darueber, mit einer feinen Linie
		// darunter, damit er als Hinweis auf den Ring gelesen wird und nicht als Fussnote.
		$host_note = sprintf(
			'<span class="wi-commerce-stage-hostnote" style="display:block;margin:0 0 6px;padding:0 0 6px;border-bottom:1px solid rgba(15,23,42,.12);font-size:11px;line-height:1.4;font-weight:600;letter-spacing:.02em;opacity:.9" title="%1$s">%2$s</span>',
			esc_attr__( 'Only admin sees the steps', 'webinar-ignition' ),
			esc_html__( 'Only admin sees the steps', 'webinar-ignition' )
		);
		$host_copy = sprintf(
			'<div class="wi-commerce-stage-hostnav" data-wi-host-nav="1" hidden>%s<div class="wi-commerce-stage-nav" role="tablist" aria-label="%s">%s</div></div>',
			$host_note,
			esc_attr__( 'Offers in this webinar', 'webinar-ignition' ),
			$host_nav
		);

		// #CTA-zwei: the label of the shown stage travels with the block, one "view|label" line per
		// stage. The participant's row carries ONE label, so the script needs to know what every
		// other stage is called once its arrow is followed — the arrows themselves only name the
		// address, not the human title. Newlines separate the pairs; a label never contains one
		// (wp_strip_all_tags + trim in commerce_stage_label()).
		$label_map = array();
		// #CTA-zwei Teil 1b (2026-10-02, Tobias): the participant's block carries NO arrows any more,
		// so the script can no longer read "the next stage's address" off an arrow. The ordered stage
		// chain therefore travels with the block: one "view|buy" line per stage (the labels already
		// travel in data-wi-stage-labels). With both maps the front script can apply ANY stage the
		// host sets over the live connection — label, buy URL and the address the frame loads — for a
		// participant block that has neither chips nor arrows of its own. esc_attr() keeps {WI_AT}
		// whole.
		//
		// #Stufen-Trenner (Tobias 15.10.2026, gemessen): die Zeilen wurden mit "\n" getrennt — und
		// `wp_kses_post()` (inc/callback2.php:5217, läuft über jedes gespeicherte `response`-Feld)
		// macht daraus LEERZEICHEN. Gemessen im Raum 9403: `data-wi-stages` hatte 3 Stufen, aber
		// NULL Zeilenumbrüche → der Client las nur die erste Zeile → `stageIndexOfView()` fand die
		// Chip-Adresse nicht → Index -1 → der Host-Klick schrieb NICHTS und der Teilnehmer blieb
		// auf Angebot 1 stehen ("Das Produkt wechselt nicht").
		//
		// Der Trenner ist deshalb kein Whitespace mehr, sondern `;;` — das überlebt wp_kses_post
		// unverändert. Der Client liest beide Formen (siehe readStages()/labelForView()), damit
		// Angebote, die VOR dieser Änderung gespeichert wurden, nicht neu gebaut werden müssen.
		$stage_map = array();
		foreach ( $stages as $stage ) {
			$label_map[] = $stage['view'] . '|' . $stage['label'];
			$stage_map[] = $stage['view'] . '|' . $stage['buy'];
		}
		$stage_sep = ';;';

		return sprintf(
			'<div class="wi-commerce-cta-embed wi-commerce-cta-ours wi-commerce-cta-stages%10$s" data-wi-buy-src="%1$s" data-wi-view-src="%2$s" data-wi-stage-labels="%3$s" data-wi-stages="%9$s" style="position:relative;z-index:6;"><div class="wi-commerce-stage-nav" role="group" aria-label="%4$s">%5$s</div>[advanced_iframe src="%2$s" name="%6$s" width="100%%" height="100%%" transparency="true" scrolling="auto"]%7$s%8$s</div>',
			esc_attr( $stages[0]['buy'] ),
			esc_attr( $stages[0]['view'] ),
			esc_attr( implode( $stage_sep, $label_map ) ),
			esc_attr__( 'Offers in this webinar', 'webinar-ignition' ),
			$nav,
			esc_attr( $frame ),
			// The same green button as a single offer carries — it buys the stage on screen.
			// #Knopf-Beschriftung (14.10.2026): mit dem Stufennamen, damit der Käufer sieht, WAS
			// dieser Knopf kauft ("Go to checkout — Course | Membership Level 1"). Ein einzelnes
			// Angebot ohne Stufenliste bleibt beim alten Wortlaut.
			self::build_commerce_button_html( $stages[0]['buy'], $frame, (string) $stages[0]['label'] ),
			// #CTA-zwei / #FUND2: the host-only chip ring lives INSIDE the block (so the front
			// script binds it) and is hidden until the room reveals it for the host role.
			$host_copy,
			// #CTA-zwei Teil 1b: the ordered stage chain (view|buy per line) — see $stage_map above.
			esc_attr( implode( $stage_sep, $stage_map ) ),
			// #CTA-zwei Teil 2: the pinned-button switch (empty = today's behaviour).
			$offer_sticky ? ' wi-commerce-cta-sticky' : ''
		);
	}

	/**
	 * One arrow of the staged offer block (#K3-pfeile, 2026-09-30, Tobias).
	 *
	 * Always an `<a>` element, even while it has no neighbour: the script has to be able to give it
	 * a target later (moving from the first stage back), and a dead click must never go anywhere —
	 * an arrow without a neighbour is therefore rendered WITHOUT `href` and marked `is-disabled`.
	 * Its `target` is the offer frame's name, so a click loads the neighbouring product INTO the
	 * frame the participant already has: no page reload, no second frame, nothing added to the cart.
	 *
	 * @param string $direction  'prev'|'next'.
	 * @param string $frame_name The offer frame's name.
	 * @param string $href       Address of the neighbouring stage ('' = none yet).
	 * @param string $stage_view Address the arrow steps to — written into data-wi-stage-view.
	 * @param string $stage_buy  Buy URL of the stage the arrow steps to — data-wi-stage-buy.
	 * @param bool   $host_only  #CTA-zwei Teil 1b: true = the arrow carries data-wi-host-nav="1" +
	 *                           hidden, so the room's front script reveals it for the host and
	 *                           REMOVES it for a participant (an arrow never controls a participant).
	 * @return string
	 */
	private static function commerce_stage_arrow_html( $direction, $frame_name, $href = '', $stage_view = '', $stage_buy = '', $host_only = false ) {
		$is_prev = ( 'prev' === $direction );
		$label   = $is_prev
			? __( 'Previous offer', 'webinar-ignition' )
			: __( 'Next offer', 'webinar-ignition' );
		// The glyphs are entities on purpose: they belong to the markup, not to a translation file.
		$glyph   = $is_prev ? '&#8249;' : '&#8250;';
		$class   = 'wi-commerce-stage-arrow ' . ( $is_prev ? 'wi-commerce-stage-prev' : 'wi-commerce-stage-next' );
		$href    = (string) $href;

		// #CTA-zwei Teil 1b: the same host-only marker the chip ring uses (data-wi-host-nav + hidden),
		// so ONE render-time role cut covers both. empty string when the arrow is for everyone (the
		// pre-Teil-1b shape is never produced any more, but the parameter keeps the function honest).
		$host_attr = $host_only ? ' data-wi-host-nav="1" hidden' : '';

		// #CTA-zwei (2026-10-02, Tobias): the arrow carries the neighbour's TWO addresses itself —
		// data-wi-stage-view (where it loads) and data-wi-stage-buy (what the participant buys once
		// it is there). Both are written for a dead arrow too, only empty: the structure never
		// changes with the role, and the button no longer has to wait for a click to know its stage.
		$stage_view = (string) $stage_view;
		$stage_buy  = (string) $stage_buy;

		if ( '' === $href ) {
			// The arrow carries its `target` even while it cannot step anywhere: the script turns a
			// dead arrow into a live one by giving it the neighbour's `href`, and a link that lost
			// its `target` would open in the ROOM itself — the participant would be navigated out
			// of the webinar by a "back" click (measured on the demo room, 2026-09-30).
			return sprintf(
				'<a class="%1$s is-disabled" target="%2$s" role="button" aria-disabled="true"%7$s data-wi-stage-view="%3$s" data-wi-stage-buy="%4$s" aria-label="%5$s" title="%5$s"><span aria-hidden="true">%6$s</span></a>',
				esc_attr( $class ),
				esc_attr( $frame_name ),
				esc_attr( $stage_view ),
				esc_attr( $stage_buy ),
				esc_attr( $label ),
				$glyph,
				$host_attr
			);
		}

		return sprintf(
			'<a class="%1$s" href="%2$s" target="%3$s" rel="noopener noreferrer" role="button"%8$s data-wi-stage-view="%4$s" data-wi-stage-buy="%5$s" aria-label="%6$s" title="%6$s"><span aria-hidden="true">%7$s</span></a>',
			esc_attr( $class ),
			esc_attr( $href ),
			esc_attr( $frame_name ),
			esc_attr( $stage_view ),
			esc_attr( $stage_buy ),
			esc_attr( $label ),
			$glyph,
			$host_attr
		);
	}

	/**
	 * The human label of one offer stage (#A-STUFEN).
	 *
	 * The product's own title, but only when that title really belongs to the product being shown:
	 * the id must be a 'product' HERE and the shown address must live on THIS site's host. A foreign
	 * shop's product id 1321 may well name a page of a completely different subject here — a chip
	 * reading that wrong title would be worse than no title at all, so the honest fallback is the
	 * plain stage number.
	 *
	 * @param int    $product_id Product id of this stage.
	 * @param int    $index      Zero-based stage index.
	 * @param string $view_url   The address this stage shows.
	 * @return string
	 */
	private static function commerce_stage_label( $product_id, $index, $view_url = '' ) {
		$product_id = (int) $product_id;
		$view_host  = strtolower( (string) wp_parse_url( (string) $view_url, PHP_URL_HOST ) );
		$own_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( $product_id > 0 && '' !== $view_host && $view_host === $own_host && 'product' === get_post_type( $product_id ) ) {
			$title = trim( wp_strip_all_tags( (string) get_the_title( $product_id ) ) );
			if ( '' !== $title ) {
				return $title;
			}
		}
		return sprintf(
			/* translators: %d: offer stage number in the webinar room */
			__( 'Offer %d', 'webinar-ignition' ),
			(int) $index + 1
		);
	}

	/**
	 * The window a webinar voucher is actually held to (#woo-cta-window).
	 *
	 * The host's own window wins, field by field. What he left empty is filled from the
	 * campaign's own live run — that IS the promise ("the webinar price holds while the
	 * webinar runs") and it needs no extra step from the host. An evergreen campaign has no
	 * wall-clock run, so nothing is invented for it: the END stays 0 and the caller refuses
	 * the voucher instead of letting it live as long as the token does (30 days).
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param mixed $window      Sanitized frame window ('start'/'end' in site time).
	 * @return array{start_ts:int,end_ts:int,source:string} source: host|webinar|host+webinar|''
	 */
	private static function commerce_coupon_window( $campaign_id, $window ) {
		// The window may arrive as the stored field too (object on demo campaign 15) — read it
		// through the one form reader, never through a bare `is_array` that would drop it.
		$window    = self::commerce_field_to_array( $window );
		$host      = self::commerce_window_timestamps( $window );
		$start     = isset( $host['start_ts'] ) ? (int) $host['start_ts'] : 0;
		$end       = isset( $host['end_ts'] ) ? (int) $host['end_ts'] : 0;
		$host_set  = ( $start > 0 || $end > 0 );
		$filled    = false;

		if ( $start < 1 || $end < 1 ) {
			$run = self::commerce_coupon_campaign_run( $campaign_id );
			if ( $start < 1 && $run['start_ts'] > 0 ) {
				$start  = (int) $run['start_ts'];
				$filled = true;
			}
			if ( $end < 1 && $run['end_ts'] > 0 ) {
				$end    = (int) $run['end_ts'];
				$filled = true;
			}
		}

		if ( $host_set ) {
			$source = $filled ? 'host+webinar' : 'host';
		} else {
			$source = $filled ? 'webinar' : '';
		}

		return array(
			'start_ts' => $start,
			'end_ts'   => $end,
			'source'   => $source,
		);
	}

	/**
	 * The voucher code this campaign already carries for these products (#CTA-neu).
	 *
	 * wi_woo_cta_coupon_generate_code() promises "re-applying the same preset reuses the code
	 * already stored on the campaign" — but the generator itself can only invent a NEW one. The
	 * reuse therefore happens here, where the stored preset is readable: without it every single
	 * "put the offer in the room" click left another coupon in the host's shop (a list that grows
	 * per click is exactly what this round removes on the CTA side too).
	 *
	 * Only a code the campaign itself holds is returned: the map written by the last run
	 * ('codes' = product id => code) and the host's own code, if he named one.
	 *
	 * #FUND-KLON (2026-09-28): "the campaign itself holds" was read as "the campaign's option
	 * contains it" — and a KLONE inherits the parent's whole object, so the clone handed the
	 * PARENT's code over while naming ITSELF as the campaign. The shop refuses that code
	 * ('code_not_ours': it belongs to the parent) and the clone's CTA carried no voucher at all.
	 * The stored voucher therefore carries which campaign it was created for
	 * ('code_campaign', written by apply_commerce_frame()) and it is checked here: a code that
	 * belongs to ANOTHER campaign is not reused — the caller mints a new one instead, and the
	 * report says so in one sentence. Without the marker (presets written before this field
	 * existed) the shop's own verdict catches it: see the retry in sync_commerce_coupon().
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param int[] $products    Product ids the code would belong to.
	 * @return array{code:string,foreign:string,owner:int} code: reusable code or ''; foreign: the
	 *               stored code that belongs to ANOTHER campaign ('' otherwise); owner: the campaign
	 *               the stored codes were created for (0 = not recorded).
	 */
	private static function commerce_stored_coupon_code_for_run( $campaign_id, $products ) {
		$out         = array( 'code' => '', 'foreign' => '', 'owner' => 0 );
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return $out;
		}
		$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $webinar ) || empty( $webinar->wi_commerce_coupon ) ) {
			return $out;
		}
		// #FUND1 (2026-09-28): through the ONE form reader. The stored voucher came back as an
		// object on the demo (stdClass, 'codes' with it) while this method demanded an array — so
		// it answered '' for a campaign that carried FUND3WOO50, and the next run minted a SECOND
		// coupon in the shop. Both forms are the same field.
		$coupon = self::commerce_field_to_array( $webinar->wi_commerce_coupon );
		// #FUND-KLON: the ONE question "does this preset belong to THIS campaign?" — the same
		// reader the console panel asks (wi_commerce_stored_code_may_be_reused()).
		$owner = function_exists( 'wi_commerce_stored_code_owner' ) ? wi_commerce_stored_code_owner( $coupon ) : 0;
		$out['owner'] = $owner;
		$may_reuse = function_exists( 'wi_commerce_stored_code_may_be_reused' )
			? wi_commerce_stored_code_may_be_reused( $coupon, $campaign_id )
			: ( $owner < 1 || $owner === $campaign_id );
		$map    = self::commerce_field_to_array( isset( $coupon['codes'] ) ? $coupon['codes'] : array() );
		$reuse  = '';
		foreach ( (array) $products as $product_id ) {
			$product_id = (int) $product_id;
			if ( isset( $map[ $product_id ] ) && is_scalar( $map[ $product_id ] ) && '' !== trim( (string) $map[ $product_id ] ) ) {
				$reuse = trim( (string) $map[ $product_id ] );
				break;
			}
		}
		if ( '' === $reuse && empty( $products ) && isset( $map[0] ) && is_scalar( $map[0] ) && '' !== trim( (string) $map[0] ) ) {
			$reuse = trim( (string) $map[0] );
		}
		if ( '' === $reuse ) {
			$single = ( isset( $coupon['code'] ) && is_scalar( $coupon['code'] ) ) ? trim( (string) $coupon['code'] ) : '';
			if ( '' !== $single ) {
				$reuse = $single;
			}
		}
		if ( '' === $reuse ) {
			// Last resort, and the reason commerce_own_codes() exists at all: ANY code this campaign
			// already carries (a code map keyed differently, a code the host keeps in his shop). Reuse
			// beats a new code — a new code means a new coupon in the host's shop.
			$own   = self::commerce_own_codes( $webinar );
			$reuse = empty( $own ) ? '' : (string) reset( $own );
		}
		if ( '' === $reuse ) {
			return $out;
		}
		if ( ! $may_reuse ) {
			// Stored here, but created for another webinar (the parent of a clone). Never reuse.
			$out['foreign'] = $reuse;
			return $out;
		}
		$out['code'] = $reuse;
		return $out;
	}

	/**
	 * The stored code this campaign may reuse — the code half of
	 * commerce_stored_coupon_code_for_run().
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param int[] $products    Product ids the code would belong to.
	 * @return string '' when this campaign has no code of its own to reuse.
	 */
	private static function commerce_stored_coupon_code( $campaign_id, $products ) {
		$found = self::commerce_stored_coupon_code_for_run( $campaign_id, $products );
		return (string) $found['code'];
	}

	/**
	 * Is this campaign an automated (evergreen) webinar? Used only to name the reason a voucher
	 * could not be held to a window — the same reader the placement uses (commerce_engine()).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	private static function commerce_campaign_is_evergreen( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $webinar ) ) {
			return false;
		}
		return 'evergreen' === self::commerce_engine( $webinar );
	}

	/**
	 * The campaign's own live run as unix timestamps: planned start → planned end.
	 *
	 * Same authorities as the countdown and the room auto-close (WiEventSchedule +
	 * wi_auto_close_live_end_unix), never a second date parser. A run that is already over is not
	 * a window for today, so it comes back as 0 — the caller then refuses rather than inventing a
	 * deadline.
	 *
	 * #Recurring-Voucher (2026-10-08, Tobias): "Ich habe ja Recurring Live Webinare, wo der Coupon
	 * immer wieder gültig sein soll."
	 *
	 * Gemessen: der Lauf eines WIEDERKEHRENDEN Webinars ist nach dem ersten Termin vorbei. Der
	 * alte Code machte daraus "kein Fenster" — der Gutschein galt danach NIE wieder, und die Kasse
	 * sagte dem Käufer "This coupon is only valid during the webinar window." Genau das ist die
	 * Meldung aus dem Screenshot.
	 *
	 * Ein wiederkehrendes Webinar hat keinen EINEN Lauf: es hat einen nächsten. Deshalb wird hier
	 * nicht mehr aufgegeben, sondern der NAECHSTE Termin gesucht (WiEventSchedule kennt die
	 * Serien-Zeiten; ein Evergreen liefert sie über seine Blöcke). Erst wenn wirklich kein
	 * kommender Termin existiert, bleibt es bei 0.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return array{start_ts:int,end_ts:int}
	 */
	private static function commerce_coupon_campaign_run( $campaign_id ) {
		$out         = array( 'start_ts' => 0, 'end_ts' => 0 );
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 || ! class_exists( 'WiEventSchedule' ) ) {
			return $out;
		}
		$webinar = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( ! is_object( $webinar ) ) {
			return $out;
		}
		$start = WiEventSchedule::from_campaign_live( $webinar );
		if ( $start instanceof DateTimeImmutable ) {
			$out['start_ts'] = (int) $start->getTimestamp();
		}
		if ( function_exists( 'wi_auto_close_live_end_unix' ) ) {
			$out['end_ts'] = (int) wi_auto_close_live_end_unix( $webinar );
		}
		if ( $out['end_ts'] < 1 && $out['start_ts'] > 0 ) {
			// A live run with no stored duration: the room's own minimum (60 min, the same
			// default prepare_live_event() uses) keeps the fallback from becoming "forever".
			$duration = isset( $webinar->webinar_start_duration ) ? absint( $webinar->webinar_start_duration ) : 0;
			if ( $duration < 1 ) {
				$duration = 60;
			}
			$out['end_ts'] = $out['start_ts'] + ( $duration * 60 );
		}
		if ( $out['end_ts'] < 1 || $out['end_ts'] < time() ) {
			// Der Lauf ist vorbei (oder es gab keinen). Bei einem WIEDERKEHRENDEN Webinar ist das
			// kein Grund aufzugeben: es gibt einen NAECHSTEN Termin, und der ist das Fenster.
			$next = self::commerce_coupon_next_recurring_run( $webinar );
			if ( $next['end_ts'] > time() ) {
				return $next;
			}
			// Kein kommender Termin: nie einen erfundenen Stichtag setzen.
			return array( 'start_ts' => 0, 'end_ts' => 0 );
		}
		return $out;
	}

	/**
	 * Der NAECHSTE Termin eines wiederkehrenden Webinars als Fenster (#Recurring-Voucher, 2026-10-08).
	 *
	 * Liest die Serien-Zeiten, die das Webinar selbst schon kennt — nie eine zweite Zeitrechnung.
	 * Zwei Quellen, in dieser Reihenfolge:
	 *
	 *   1. WiEventSchedule: die Serien-Bloecke (`schedule`-Feld der Kampagne). Das ist die
	 *      Autoritaet, die auch die Anmeldeseite und der Countdown lesen.
	 *   2. Der naechste Air-Time-Block aus den Blöcken der Kampagne, wenn WiEventSchedule keine
	 *      Antwort hat (aeltere Kampagne, fremder Aufbau).
	 *
	 * Ein kommender Termin wird als start→end geliefert. Findet sich keiner, bleibt es bei 0/0 —
	 * der Aufrufer verweigert dann, statt einen Stichtag zu erfinden.
	 *
	 * @param object $webinar Campaign.
	 * @return array{start_ts:int,end_ts:int}
	 */
	private static function commerce_coupon_next_recurring_run( $webinar ) {
		$none = array( 'start_ts' => 0, 'end_ts' => 0 );
		if ( ! is_object( $webinar ) ) {
			return $none;
		}
		// Nur wiederkehrende Webinare haben einen "naechsten" Lauf. Ein einmaliger Termin, der
		// vorbei ist, ist wirklich vorbei — dann gilt weiterhin: kein Fenster.
		//
		// #Recurring-Voucher (2026-10-08): WI kennt zwei Schreibweisen fuer "wiederkehrend":
		//   - ein EVERGREEN/Auto-Webinar (webinar_date = 'AUTO'): es laeuft immer wieder, das ist
		//     seine Natur. Gemessen: 74 solche Kampagnen auf der QA, keine einzige trug
		//     schedule_kind.
		//   - ein festes Webinar mit schedule_kind = 'recurring'.
		// Beide bekommen hier den naechsten Termin — sonst waere der Gutschein nach dem ersten
		// Lauf fuer immer tot, und die Kasse sagte "only valid during the webinar window".
		$kind = '';
		if ( isset( $webinar->schedule_kind ) ) {
			$kind = strtolower( trim( (string) $webinar->schedule_kind ) );
		}
		if ( '' === $kind && 'evergreen' === self::commerce_engine( $webinar ) ) {
			$kind = 'recurring';
		}
		if ( 'recurring' !== $kind ) {
			return $none;
		}

		$tz_name = '';
		if ( isset( $webinar->webinar_timezone ) && '' !== trim( (string) $webinar->webinar_timezone ) ) {
			$tz_name = trim( (string) $webinar->webinar_timezone );
		} elseif ( isset( $webinar->timezone ) && '' !== trim( (string) $webinar->timezone ) ) {
			$tz_name = trim( (string) $webinar->timezone );
		}
		try {
			$tz = ( '' !== $tz_name ) ? new DateTimeZone( $tz_name ) : new DateTimeZone( 'UTC' );
		} catch ( Exception $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}

		// Die Bloecke: WebinarIgnition speichert sie als Liste mit 'time' und 'weekdays'.
		$blocks = array();
		if ( isset( $webinar->schedule ) ) {
			$blocks = maybe_unserialize( $webinar->schedule );
		}
		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			// Die aeltere Ablage: die Bloecke stehen als JSON in einem Feld.
			foreach ( array( 'webinar_recurring_schedule', 'schedule_blocks', 'auto_action_schedule' ) as $key ) {
				if ( isset( $webinar->$key ) && '' !== trim( (string) $webinar->$key ) ) {
					$try = json_decode( (string) $webinar->$key, true );
					if ( is_array( $try ) && ! empty( $try ) ) {
						$blocks = $try;
						break;
					}
				}
			}
		}
		// #Recurring-Voucher: die WI-eigene Ablage wiederkehrender Air-Times. Gemessen auf
		// Kampagne 10 (Evergreen): auto_time_1/2/3 = "16:00", "18:00", "20:00" — taeglich, ohne
		// Wochentage. Das ist die Form, die die Anmeldeseite selbst anbietet, also die Autoritaet.
		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			$times = array();
			for ( $i = 1; $i <= 10; $i++ ) {
				$key = 'auto_time_' . $i;
				if ( isset( $webinar->$key ) && '' !== trim( (string) $webinar->$key ) ) {
					$times[] = array( 'time' => trim( (string) $webinar->$key ), 'weekdays' => array() );
				}
			}
			if ( ! empty( $times ) ) {
				$blocks = $times;
			}
		}
		if ( ! is_array( $blocks ) || empty( $blocks ) ) {
			return $none;
		}

		$duration = isset( $webinar->webinar_start_duration ) ? absint( $webinar->webinar_start_duration ) : 0;
		if ( $duration < 1 ) {
			$duration = 60;
		}

		$now  = time();
		$best = 0;
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}
			$time = isset( $block['time'] ) ? trim( (string) $block['time'] ) : '';
			if ( '' === $time || ! preg_match( '/^(\d{1,2}):(\d{2})$/', $time, $m ) ) {
				continue;
			}
			$hour   = min( 23, (int) $m[1] );
			$minute = min( 59, (int) $m[2] );
			$days   = isset( $block['weekdays'] ) && is_array( $block['weekdays'] ) ? $block['weekdays'] : array();
			$map    = array( 'sun' => 0, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6 );

			// Die naechsten 8 Tage ab heute pruefen: deckt jeden Wochentag genau einmal ab.
			for ( $add = 0; $add <= 7; $add++ ) {
				$candidate = new DateTimeImmutable( 'now', $tz );
				$candidate = $candidate->modify( '+' . $add . ' day' )->setTime( $hour, $minute );
				$dow       = (int) $candidate->format( 'w' );
				if ( ! empty( $days ) ) {
					$ok = false;
					foreach ( $days as $d ) {
						$key = strtolower( substr( trim( (string) $d ), 0, 3 ) );
						if ( isset( $map[ $key ] ) && $map[ $key ] === $dow ) {
							$ok = true;
							break;
						}
						// Numerische Wochentage (0-6) ebenfalls akzeptieren.
						if ( is_numeric( $d ) && (int) $d === $dow ) {
							$ok = true;
							break;
						}
					}
					if ( ! $ok ) {
						continue;
					}
				}
				$ts = (int) $candidate->getTimestamp();
				// Der Lauf muss noch kommen (oder gerade laufen) — sonst ist er kein Fenster.
				if ( $ts + ( $duration * 60 ) > $now && ( 0 === $best || $ts < $best ) ) {
					$best = $ts;
				}
				break; // pro Block nur der naechste passende Tag
			}
		}

		if ( $best < 1 ) {
			return $none;
		}
		return array( 'start_ts' => $best, 'end_ts' => $best + ( $duration * 60 ) );
	}

	/**
	 * The voucher part of the report when the offer was NOT placed (#woo-cta-coupon-place).
	 *
	 * Nothing was sent to the shop and nothing was created there — that is the whole point: a
	 * coupon in the host's WooCommerce is a real object, and an offer that never reached the
	 * participant must not leave one behind. The report keeps the SAME shape as
	 * sync_commerce_coupon(), so every caller and every surface reads it identically: empty
	 * 'codes'/'usable_codes' (no code may reach a URL) and the honest reason why none exists.
	 *
	 * A preset that asked for no voucher keeps the untouched answer ('no voucher in the preset'),
	 * so no notice ever talks about a voucher nobody wanted.
	 *
	 * @param array $frame           Sanitized commerce frame.
	 * @param bool  $room_cta_off    The live room's CTA core is off (live_stats = 'disabled').
	 * @param bool  $blocked_by_host The visible slot belongs to the host.
	 * @return array Same shape as sync_commerce_coupon().
	 */
	private static function commerce_coupon_not_placed( $frame, $room_cta_off, $blocked_by_host ) {
		$out = array(
			'attempted'     => false,
			'sent'          => false,
			'ok'            => false,
			'handled'       => false,
			'bridge_ok'     => false,
			'error_code'    => '',
			'codes'         => array(),
			'usable_codes'  => array(),
			'window_source' => '',
			'window_start_ts' => 0,
			'window_end_ts' => 0,
			// #FUND-KLON: nothing was sent, so no code of another webinar was touched — the shape
			// stays the same as sync_commerce_coupon()'s for every caller and every surface.
			'code_replaced' => '',
			'foreign_owner' => 0,
			// Deliberately '': sync_commerce_coupon() uses this field for its OWN refusals
			// ('no_window' / 'foreign_shop'), and the surfaces map those to their own sentences.
			// Here the placement IS the reason, and the notice already names it — 'reason' below
			// carries it into the voucher sentence.
			'refused'       => '',
			'results'       => array(),
			'payloads'      => array(),
			'reason'        => 'no voucher in the preset',
		);
		if ( ! is_array( $frame ) || empty( $frame['coupon'] ) || ! is_array( $frame['coupon'] ) ) {
			return $out;
		}
		if ( $room_cta_off ) {
			$out['reason'] = 'the offer was NOT placed: the live room shows no CTA while "Live participant statistics" is set to "disabled"';
		} elseif ( $blocked_by_host ) {
			$out['reason'] = 'the offer was NOT placed because the visible offer is your own';
		} else {
			$out['reason'] = 'the offer was NOT placed, so no voucher was created';
		}
		return $out;
	}

	/**
	 * Hand the webinar voucher(s) to the shop side (S) over the bridge and report back the
	 * code(s) the CTA URL must carry (#woo-cta-coupon).
	 *
	 * Never blocks, never fatals. Every missing piece — no bridge at all, bridge not
	 * connected, a transport that refuses to hand the request over — degrades to "nothing
	 * created", and the CTA still stands (simply without a voucher parameter). Coupons are
	 * never deleted anywhere here; only created or refreshed.
	 *
	 * The report carries a real verdict per coupon (contract §3b): 'handled' is true only
	 * when the shop confirmed that a receiver created the code, 'sent' means the same thing
	 * now. A dispatched-but-unanswered request never sets either — the console must be able
	 * to say "the shop did not create the code" instead of claiming it did.
	 *
	 * Two lists come back, and they mean different things:
	 *   'codes'        — what the preset asked for (the pairing product → code as configured).
	 *   'usable_codes' — the subset that may go into the CTA URL: confirmed by the shop
	 *                    (ok + handled), or a code the host keeps in his own shop (no value
	 *                    set, so nothing was ever created here).
	 * A code that is not in 'usable_codes' is never written into a URL — that is the whole
	 * point: no silent voucher that only fails at the checkout.
	 *
	 * #woo-cta-window: a coupon needs a bounded window. The host's own window wins; what he
	 * left empty is filled from the campaign's live run (start → planned end). If no END can
	 * be determined (an evergreen campaign with no window), nothing is created at all: a code
	 * without an end would stay valid for as long as the token, which is the opposite of "the
	 * webinar price".
	 *
	 * #FUND-KLON (2026-09-28): the code that is handed over must be THIS campaign's. A clone
	 * inherits the parent's stored voucher, so the stored code is checked against its recorded
	 * campaign ('code_campaign') before it is reused — and for presets written before that field
	 * existed, the shop's own answer ('code_foreign_campaign' plus the owner it names) triggers ONE
	 * retry with a freshly minted code. 'code_replaced' carries the code that was not reused, so the
	 * surfaces can say it in one sentence. A coupon of the HOST's own (no campaign on it) and an
	 * explicit takeover are never repaired this way.
	 *
	 * @param int   $campaign_id Campaign id (payload field 'campaign_id').
	 * @param array $frame       Sanitized commerce frame.
	 * @return array{attempted:bool,sent:bool,ok:bool,handled:bool,reason:string,codes:array<int,string>,usable_codes:array<int,string>,results:array,payloads:array,window_source:string,window_start_ts:int,window_end_ts:int,refused:string,code_replaced:string,foreign_owner:int}
	 *               refused: '' | 'no_window' (no end to hold the price) | 'foreign_shop' |
 *                        'no_shop_configured' (no paired shop, so no voucher anywhere) |
 *                        'invalid_shop_url' (no host name at all — a relative address such as
 *                        "/checkout/" cannot be checked out anywhere)
	 *               (the offer points at a shop this site cannot create a voucher in).
	 *               code_replaced: the stored code that belongs to ANOTHER webinar and was therefore
	 *               not reused ('' otherwise); foreign_owner: that campaign's id, as the shop named it.
	 */
	public static function sync_commerce_coupon( $campaign_id, $frame ) {
		$out = array(
			'attempted' => false,
			'sent'      => false,
			'ok'        => false,
			'handled'   => false,
			'bridge_ok' => false,
			'reason'    => '',
			'error_code' => '',
			'codes'     => array(),
			'usable_codes' => array(),
			'window_source' => '',
			'window_start_ts' => 0,
			'window_end_ts' => 0,
			'refused'   => '',
			// #FUND-KLON: the code that was stored here but belongs to ANOTHER webinar and was
			// therefore not reused ('' = nothing was replaced). The notice tells the host in one
			// sentence; 'foreign_owner' names the campaign the shop reported.
			'code_replaced' => '',
			'foreign_owner' => 0,
			'results'   => array(),
			'payloads'  => array(),
		);
		if ( ! is_array( $frame ) || empty( $frame['coupon'] ) || ! is_array( $frame['coupon'] ) ) {
			$out['reason'] = 'no voucher in the preset';
			return $out;
		}
		// A voucher is only handled for WooCommerce: this file creates a Woo coupon, and only
		// the 'woo' URL knows the parameter that applies it. A Digistore/URL preset carrying a
		// coupon would otherwise mint a shop coupon nothing ever uses.
		if ( ! empty( $frame['provider'] ) && 'woo' !== $frame['provider'] ) {
			$out['reason'] = 'voucher is only handled for WooCommerce';
			return $out;
		}
		$coupon   = $frame['coupon'];
		$products = ( isset( $frame['products'] ) && is_array( $frame['products'] ) ) ? $frame['products'] : array();
		$amount   = isset( $coupon['amount'] ) ? (float) $coupon['amount'] : 0.0;
		$type     = isset( $coupon['type'] ) ? (string) $coupon['type'] : 'percent';
		$mode     = isset( $coupon['mode'] ) ? (string) $coupon['mode'] : 'all';
		$code     = isset( $coupon['code'] ) ? (string) $coupon['code'] : '';
		$given    = ( isset( $coupon['codes'] ) && is_array( $coupon['codes'] ) ) ? $coupon['codes'] : array();

		// Which code sits on which product? ('all' → the same code everywhere; 'per_product'
		// → one per product, so a leaked code cannot discount the whole shop.)
		$by_product = array();
		if ( 'per_product' === $mode && ! empty( $products ) ) {
			foreach ( $products as $product_id ) {
				$product_id = (int) $product_id;
				$one        = isset( $given[ $product_id ] ) ? (string) $given[ $product_id ] : '';
				if ( '' === $one && '' !== $code ) {
					$one = $code . '-' . $product_id;
				}
				if ( '' === $one ) {
					// #CTA-neu: the code this campaign already created for this product is reused —
					// a second run must not mint a second coupon in the host's shop. #FUND-KLON: only
					// when it really belongs to THIS campaign; otherwise a new one is minted below.
					$stored = self::commerce_stored_coupon_code_for_run( $campaign_id, array( $product_id ) );
					$one    = (string) $stored['code'];
					if ( '' !== $stored['foreign'] ) {
						$out['code_replaced'] = (string) $stored['foreign'];
						$out['foreign_owner'] = (int) $stored['owner'];
					}
				}
				if ( '' === $one && function_exists( 'wi_woo_cta_coupon_generate_code' ) ) {
					$one = (string) wi_woo_cta_coupon_generate_code( $campaign_id, array( $product_id ) );
				}
				if ( '' !== $one ) {
					$by_product[ $product_id ] = $one;
				}
			}
		} else {
			$one = $code;
			if ( '' === $one && $amount > 0 ) {
				// #CTA-neu: same rule for the one-code preset — the campaign's own code is reused.
				// #FUND-KLON: a code stored here that belongs to ANOTHER campaign is not reused; the
				// new code is minted just below, and the report names the one that was not reused.
				$stored = self::commerce_stored_coupon_code_for_run( $campaign_id, $products );
				$one    = (string) $stored['code'];
				if ( '' !== $stored['foreign'] ) {
					$out['code_replaced'] = (string) $stored['foreign'];
					$out['foreign_owner'] = (int) $stored['owner'];
				}
			}
			if ( '' === $one && $amount > 0 && function_exists( 'wi_woo_cta_coupon_generate_code' ) ) {
				$one = (string) wi_woo_cta_coupon_generate_code( $campaign_id, $products );
			}
			if ( '' !== $one ) {
				if ( empty( $products ) ) {
					$by_product[0] = $one; // no product list → one code for the whole shop
				} else {
					foreach ( $products as $product_id ) {
						$by_product[ (int) $product_id ] = $one;
					}
				}
			}
		}
		$out['codes'] = $by_product;
		if ( empty( $by_product ) ) {
			$out['reason'] = 'no voucher code';
			return $out;
		}
		if ( $amount <= 0 ) {
			// A code without a value is a coupon the host manages himself in the shop —
			// reference it in the URL, but never invent one on the far side.
			$out['reason']       = 'code only (host-managed) — nothing created';
			$out['usable_codes'] = $by_product;
			$out['window_source'] = 'host-managed';
			return $out;
		}

		// #FUND3-honest (2026-09-28): the bridge reaches exactly ONE shop — the configured
		// origin (wi_bridge_origin_shop(): WI_BRIDGE_SHOP_URL or the `wi_bridge_shop_url` option).
		// There is deliberately NO factory default any more (a site that only set the secret must
		// not silently trust a third-party domain), so the origin can be empty. That case must be
		// said out loud instead of falling through: with '' the comparison below would never match
		// and the host would get a misleading "created" path for a voucher this site cannot issue.
		// An offer that points at a FOREIGN shop must therefore not send anything: the coupon would
		// be created in OUR shop while the buyer checks out in his — a voucher that does not
		// exist where it is needed, reported as "created". Refuse it and say so; the offer still
		// stands, simply without a voucher. (A code the host keeps in his own shop never reaches
		// this point — that path returned above and sends nothing either way.)
		$frame_host  = self::commerce_url_host( isset( $frame['url'] ) ? (string) $frame['url'] : '' );
		$bridge_host = function_exists( 'wi_bridge_origin_shop' )
			? self::commerce_url_host( (string) wi_bridge_origin_shop() )
			: '';
		// #FUND-ohne-host (2026-09-29): an address WITHOUT a host is not a shop. The two guards
		// below used to hang on `'' !== $frame_host`, so a relative value such as "/checkout/"
		// (esc_url_raw() leaves it untouched — wp_parse_url() then finds no host) slipped past
		// BOTH of them: no 'foreign_shop', no 'no_shop_configured', and a voucher was created in
		// the paired shop although the link can never apply it — while the console's own
		// conditioning block said "without a voucher". A missing or relative address now grips
		// exactly as hard as a foreign one, and it says WHY.
		if ( '' === $frame_host ) {
			$out['refused'] = 'invalid_shop_url';
			$out['reason']  = __( 'the offer does not name a shop address with a host name — a relative address such as "/checkout/" cannot be checked out anywhere, so no voucher was created for it', 'webinar-ignition' );
			return $out;
		}
		if ( '' === $bridge_host ) {
			// No paired shop configured: no voucher can be created anywhere. name it.
			$out['refused'] = 'no_shop_configured';
			$out['reason']  = __( 'this site has no paired shop configured, so no voucher can be created for this offer', 'webinar-ignition' );
			return $out;
		}
		if ( $frame_host !== $bridge_host ) {
			$out['refused'] = 'foreign_shop';
			$out['reason']  = sprintf(
				/* translators: 1: the shop the offer points at, 2: the shop this site can create vouchers in */
				__( 'the offer points at %1$s, but this site can only create vouchers in %2$s', 'webinar-ignition' ),
				$frame_host,
				$bridge_host
			);
			return $out;
		}

		// #woo-cta-window: the price is held by a window, never by the token alone. Host window
		// first; the campaign's own run fills what he left empty.
		$window_ts = self::commerce_coupon_window( $campaign_id, isset( $frame['window'] ) ? $frame['window'] : array() );
		$out['window_source']   = (string) $window_ts['source'];
		$out['window_start_ts'] = (int) $window_ts['start_ts'];
		$out['window_end_ts']   = (int) $window_ts['end_ts'];
		if ( $out['window_end_ts'] < 1 ) {
			// No end = the code would stay usable for as long as the token (30 days). Refuse to
			// create it and say why: the offer goes out without a voucher, and the host is told
			// that no discount applies instead of being told the offer "still works".
			// #woo-cta-window (2026-09-28, Tobias): this is the ONLY case left in which no
			// voucher appears — an automated webinar has no end of its own. The sentence says
			// WHY (and names the one thing that would change it) instead of blaming the host.
			$out['refused'] = 'no_window';
			$out['reason']  = self::commerce_campaign_is_evergreen( $campaign_id )
				? 'this is an automated webinar: it has no end of its own to hold the price to — enter a "Valid until" on the offer if the webinar price should stay valid'
				: 'this campaign has no webinar end to fall back to and no "Valid until" was given';
			return $out;
		}
		$expires_ts = (int) $window_ts['end_ts'];

		$grouped = array();
		foreach ( $by_product as $product_id => $one_code ) {
			if ( ! isset( $grouped[ $one_code ] ) ) {
				$grouped[ $one_code ] = array();
			}
			if ( (int) $product_id > 0 ) {
				$grouped[ $one_code ][] = (int) $product_id;
			}
		}
		foreach ( $grouped as $one_code => $product_ids ) {
			$out['payloads'][] = self::commerce_coupon_payload( $campaign_id, $one_code, $product_ids, $amount, $type, $window_ts, $frame, $mode, ! empty( $coupon['takeover'] ) );
		}

		$out['attempted'] = true;
		if ( ! function_exists( 'wi_bridge_send' ) ) {
			$out['reason'] = 'bridge not loaded';
			return $out;
		}
		if ( function_exists( 'wi_bridge_is_connected' ) && ! wi_bridge_is_connected() ) {
			$out['reason'] = 'bridge not connected';
			return $out;
		}

		// One call per coupon (mode 'all' → exactly one) and a PER-COUPON verdict, because
		// "the request went out" is not "the shop created the code" (contract §3b).
		foreach ( $out['payloads'] as $payload ) {
			$answer = self::commerce_coupon_send( $payload );
			$out['results'][] = array(
				'code'    => (string) $payload['code'],
				'ok'      => ! empty( $answer['ok'] ),
				'handled' => ! empty( $answer['handled'] ),
				'transport_ok' => ! empty( $answer['transport_ok'] ),
				'result'  => isset( $answer['result'] ) ? $answer['result'] : null,
				'error'   => (string) $answer['error'],
				// The shop's own verdict word (#FUND1: 'code_not_ours' = the code belongs to the
				// host's own coupon and was left untouched). Kept apart from the human 'error'
				// text so the surfaces can name the state instead of parsing a sentence.
				'error_code' => (string) $answer['error_code'],
				// #FUND-KLON: the campaign the existing coupon belongs to, as the shop named it
				// (0 = no campaign on it, i.e. a coupon of the host's own).
				'owner_campaign' => (int) $answer['owner_campaign'],
				'replaced_code'  => '',
			);
		}

		// #FUND-KLON (2026-09-28): a code that lives in the shop as ANOTHER webinar's voucher is
		// NOT reused. The shop names the owner ('owner_campaign'), so a NEW code for THIS campaign
		// is created and sent once instead — the clone gets its own voucher, and the parent's
		// coupon stays exactly as it is. Two things are deliberately NOT repaired here:
		//   · a coupon of the HOST's own (no campaign on it, owner 0) — his verdict stands, his
		//     coupon is never rewritten, and the offer goes out without a voucher as before;
		//   · an explicit "Use my existing coupon with this code" (takeover): a foreign campaign's
		//     voucher is refused, not silently exchanged for a new code.
		if ( empty( $coupon['takeover'] ) && function_exists( 'wi_woo_cta_coupon_generate_code' ) ) {
			foreach ( $out['results'] as $index => $one_result ) {
				$word = (string) $one_result['error_code'];
				if ( 'code_not_ours' !== $word && 'code_foreign_campaign' !== $word ) {
					continue;
				}
				if ( (int) $one_result['owner_campaign'] < 1 ) {
					continue; // a coupon of the host's own: not ours to replace
				}
				$old_code = (string) $one_result['code'];
				$new_code = (string) wi_woo_cta_coupon_generate_code(
					$campaign_id,
					isset( $grouped[ $old_code ] ) ? $grouped[ $old_code ] : array()
				);
				if ( '' === $new_code || $new_code === $old_code ) {
					continue;
				}
				$product_ids = isset( $grouped[ $old_code ] ) ? $grouped[ $old_code ] : array();
				$retry_payload = self::commerce_coupon_payload( $campaign_id, $new_code, $product_ids, $amount, $type, $window_ts, $frame, $mode, false );
				$out['payloads'][] = $retry_payload;
				$answer = self::commerce_coupon_send( $retry_payload );
				$out['results'][ $index ] = array(
					'code'    => $new_code,
					'ok'      => ! empty( $answer['ok'] ),
					'handled' => ! empty( $answer['handled'] ),
					'transport_ok' => ! empty( $answer['transport_ok'] ),
					'result'  => isset( $answer['result'] ) ? $answer['result'] : null,
					'error'   => (string) $answer['error'],
					'error_code' => (string) $answer['error_code'],
					'owner_campaign' => (int) $answer['owner_campaign'],
					'replaced_code'  => $old_code,
				);
				// The one sentence for the host, and the code the URL has to carry: both follow the
				// NEW code — the old one exists in the shop, just for a different webinar.
				$out['code_replaced'] = $old_code;
				$out['foreign_owner'] = (int) $one_result['owner_campaign'];
				foreach ( $by_product as $one_product_id => $one_product_code ) {
					if ( (string) $one_product_code === $old_code ) {
						$by_product[ (int) $one_product_id ] = $new_code;
					}
				}
				$grouped[ $new_code ] = $product_ids;
				unset( $grouped[ $old_code ] );
			}
			$out['codes'] = $by_product;
		}

		// The verdicts are read AFTER the retry: a replaced result must not leave its old refusal
		// standing (that would report 'code_taken' for a voucher that now exists).
		$ok_all      = true;
		$handled_all = true;
		$bridge_all  = true;
		$first_error = '';
		$first_error_code = '';
		foreach ( $out['results'] as $one_result ) {
			if ( empty( $one_result['ok'] ) ) {
				$ok_all = false;
			}
			if ( empty( $one_result['handled'] ) ) {
				$handled_all = false;
			}
			if ( empty( $one_result['transport_ok'] ) ) {
				$bridge_all = false;
			}
			if ( '' === $first_error && '' !== (string) $one_result['error'] ) {
				$first_error = (string) $one_result['error'];
			}
			if ( '' === $first_error_code && '' !== (string) $one_result['error_code'] ) {
				$first_error_code = (string) $one_result['error_code'];
			}
		}

		$out['ok']       = $ok_all;
		$out['handled']  = $handled_all;
		// Machine-readable reason of the FIRST refusal — 'code_not_ours' lets the console and
		// the agent tell "your own coupon was left alone" from every other failure (#FUND1).
		$out['error_code'] = $first_error_code;
		// Did the bridge reach a shop that answered? Separates "nobody created it" from
		// "we could not even ask" — two different sentences in front of the host.
		$out['bridge_ok'] = $bridge_all;
		// 'sent' keeps its old name but now means exactly what it always should have meant:
		// the shop CONFIRMED that the code was created. Never set from "request dispatched".
		$out['sent'] = $ok_all && $handled_all;

		// Only a code the shop confirmed reaches the URL (#woo-cta-coupon). Per code, not
		// all-or-nothing: in a per-product preset the shop may have answered for one code and
		// failed the other — the confirmed one still applies.
		$usable = array();
		foreach ( $out['results'] as $one_result ) {
			if ( empty( $one_result['ok'] ) || empty( $one_result['handled'] ) ) {
				continue;
			}
			foreach ( $by_product as $one_product_id => $one_code ) {
				if ( (string) $one_code === (string) $one_result['code'] ) {
					$usable[ (int) $one_product_id ] = $one_code;
				}
			}
		}
		$out['usable_codes'] = $usable;

		if ( $out['sent'] ) {
			$out['reason'] = 'the shop created the code';
		} elseif ( ! $handled_all ) {
			$out['reason'] = ( '' !== $first_error )
				? $first_error
				: 'no receiver on the shop answered (nothing created it)';
		} elseif ( ! $ok_all ) {
			$out['reason'] = ( '' !== $first_error ) ? $first_error : 'the shop reported a failure';
		}
		return $out;
	}

	/**
	 * The bare host of a URL, for the one comparison that decides whether the bridge may send
	 * anything at all (see the foreign-shop guard in sync_commerce_coupon()).
	 *
	 * Only the host is compared: the same shop may serve its checkout under any path
	 * (/checkout/, /shop/checkout/, …), and a scheme difference (http vs https) says nothing
	 * about WHICH shop it is. 'www.' is ignored for the same reason. '' when the URL carries no
	 * readable host — the caller then makes no claim either way.
	 *
	 * @param string $url URL.
	 * @return string lowercase host without a leading 'www.', or ''.
	 */
	private static function commerce_url_host( $url ) {
		$url  = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$host = function_exists( 'wp_parse_url' )
			? wp_parse_url( $url, PHP_URL_HOST )
			: parse_url( $url, PHP_URL_HOST );
		$host = strtolower( trim( (string) $host ) );
		if ( 0 === strpos( $host, 'www.' ) ) {
			$host = substr( $host, 4 );
		}
		return $host;
	}

	/**
	 * ONE create_coupon payload for the shop (contract keys + the additive window keys).
	 *
	 * The ONE place a payload is built: the first call and the #FUND-KLON retry with a new code
	 * therefore cannot describe two different vouchers (same amount, same window, same products).
	 *
	 * @param int    $campaign_id Campaign id.
	 * @param string $code        Coupon code.
	 * @param int[]  $product_ids Product ids the code applies to (empty = any cart).
	 * @param float  $amount      Discount value.
	 * @param string $type        'percent' | 'fixed'.
	 * @param array  $window_ts   {start_ts,end_ts,source} from commerce_coupon_window().
	 * @param array  $frame       Commerce frame (its 'window' travels along for the far side).
	 * @param string $mode        'all' | 'per_product'.
	 * @param bool   $takeover    The host's explicit "take my existing coupon" switch.
	 * @return array
	 */
	private static function commerce_coupon_payload( $campaign_id, $code, $product_ids, $amount, $type, $window_ts, $frame, $mode, $takeover ) {
		return array(
			'campaign_id' => (int) $campaign_id,
			'code'        => (string) $code,
			'amount'      => $amount,
			'type'        => ( 'fixed' === $type ) ? 'fixed' : 'percent',
			'product_ids' => array_values( array_map( 'intval', (array) $product_ids ) ),
			'expires_ts'  => (int) $window_ts['end_ts'],
			// Additive keys: Strang B's own shop-side executor reads them to hold the
			// window on the minute; a handler that ignores them still gets the contract
			// fields above and works.
			'starts_ts'   => (int) $window_ts['start_ts'],
			'window'      => isset( $frame['window'] ) ? $frame['window'] : array(),
			// Additive: says where the window came from ('host' / 'webinar' / 'host+webinar')
			// so the far side can log why a price is held — the shop itself only needs the
			// two timestamps.
			'window_source' => (string) $window_ts['source'],
			'mode'        => (string) $mode,
			// #FUND1: the host's explicit confirmation that a coupon of HIS with this code
			// may be taken over. Without it the shop leaves his coupon exactly as it is and
			// answers 'code_not_ours'.
			'takeover'    => ! empty( $takeover ),
		);
	}

	/**
	 * Hand ONE create_coupon payload to the shop and bring back a verdict.
	 *
	 * Contract §3b makes wi_bridge_send() synchronous for create_coupon and gives it
	 * {ok, handled, result, error} — that is the primary path and it carries the real
	 * verdict. Only a bridge that still answers the old bool shape (a mixed-version window
	 * during a deploy) has no verdict to give; then the blocking variant A provides
	 * (wi_bridge_post_signed, which returns the receiver's JSON) is asked once. create_coupon
	 * is idempotent by code (create-or-update, never delete), so that second call cannot
	 * produce a second coupon. If neither answer carries a verdict, this reports "the bridge
	 * cannot report a result" — never a claim that the code exists.
	 *
	 * @param array $payload create_coupon payload (contract keys + Strang B's additive ones).
	 * @return array{ok:bool,handled:bool,result:mixed,error:string,error_code:string,owner_campaign:int,mode:string}
	 */
	private static function commerce_coupon_send( $payload ) {
		$out = array(
			'ok'      => false,
			'handled' => false,
			'result'  => null,
			'error'   => '',
			// The shop's own machine-readable verdict word (e.g. 'code_not_ours', #FUND1), kept
			// apart from the human sentence in 'error' so a caller can name the state.
			'error_code' => '',
			// #FUND-KLON: the campaign the existing coupon belongs to, as the shop reported it
			// (0 = the coupon carries no campaign, i.e. it is the host's own).
			'owner_campaign' => 0,
			'mode'    => 'send',
			// Did the bridge get an answer at all? Only the blocking fallback can know.
			'transport_ok' => false,
		);

		$sent = null;
		try {
			$sent = wi_bridge_send( 'create_coupon', $payload );
		} catch ( Throwable $e ) {
			// A transport that throws must not take the CTA down with it.
			$out['error'] = 'bridge threw';
			return $out;
		}

		// §3b shape: {ok, handled, result, error} — the verdict is right here.
		if ( is_array( $sent ) && ( array_key_exists( 'handled', $sent ) || array_key_exists( 'result', $sent ) ) ) {
			$result  = array_key_exists( 'result', $sent ) ? $sent['result'] : null;
			$error   = isset( $sent['error'] ) ? (string) $sent['error'] : '';
			$created = ! empty( $sent['handled'] );
			// 'handled' says a receiver ANSWERED; the receiver's own 'ok' says whether it
			// could create the code (a shop without WooCommerce answers handled:true,
			// ok:false). Only both together mean "the code exists".
			if ( is_array( $result ) && array_key_exists( 'ok', $result ) && empty( $result['ok'] ) ) {
				$created = false;
				if ( '' === $error && ! empty( $result['error'] ) ) {
					$error = (string) $result['error'];
				}
			}
			return array(
				'ok'          => ! empty( $sent['ok'] ) && $created,
				'handled'     => $created,
				// The bridge's OWN verdict: did the request get an answer at all? Kept
				// separately, because "nobody created it" and "we could not even ask" need
				// different words in front of the host.
				'transport_ok' => ! empty( $sent['ok'] ),
				'result'      => $result,
				'error'       => $error,
				'error_code'  => ( is_array( $result ) && ! empty( $result['error'] ) ) ? (string) $result['error'] : '',
				// #FUND-KLON: the campaign the existing coupon belongs to (0 = the host's own).
				'owner_campaign' => ( is_array( $result ) && ! empty( $result['owner_campaign'] ) ) ? absint( (string) $result['owner_campaign'] ) : 0,
				'mode'        => 'send',
			);
		}
		if ( is_wp_error( $sent ) ) {
			$out['error'] = 'transport failed';
			return $out;
		}
		if ( false === $sent ) {
			$out['error'] = 'the bridge refused to send';
			return $out;
		}

		// Pre-§3b bridge (mixed-version window): the bool answer carried no verdict. Ask the
		// blocking variant once — the coupon is idempotent by code, so nothing doubles.
		if ( ! function_exists( 'wi_bridge_post_signed' ) ) {
			$out['error'] = 'the bridge cannot report a result';
			return $out;
		}
		try {
			// Same timeout §3b uses for a synchronous action, so the fallback cannot block
			// longer than the primary path would.
			$timeout  = function_exists( 'wi_bridge_sync_timeout' ) ? (int) wi_bridge_sync_timeout() : null;
			$blocking = wi_bridge_post_signed( 'create_coupon', $payload, $timeout );
		} catch ( Throwable $e ) {
			$out['error'] = 'bridge threw';
			return $out;
		}
		if ( ! is_array( $blocking ) ) {
			$out['error'] = 'the bridge cannot report a result';
			return $out;
		}
		$body = ( isset( $blocking['response'] ) && is_array( $blocking['response'] ) ) ? $blocking['response'] : array();
		$out['mode']         = 'post_signed';
		$out['result']       = isset( $body['result'] ) ? $body['result'] : null;
		$out['transport_ok'] = ! empty( $blocking['ok'] );
		// 'handled' is only true when the shop itself says a receiver filled the result AND
		// that receiver reported success — handled:true + ok:false means "answered, could not
		// create it" (e.g. no WooCommerce on the shop).
		$out['handled'] = ! empty( $body['handled'] );
		if ( $out['handled'] && is_array( $out['result'] ) && array_key_exists( 'ok', $out['result'] ) && empty( $out['result']['ok'] ) ) {
			$out['handled'] = false;
		}
		$out['ok'] = $out['transport_ok'] && ! empty( $out['handled'] );
		if ( ! empty( $blocking['error'] ) ) {
			$out['error'] = (string) $blocking['error'];
		} elseif ( ! empty( $body['error'] ) ) {
			$out['error'] = (string) $body['error'];
		} elseif ( ! $out['handled'] && empty( $body['handled'] ) ) {
			$out['error'] = 'no receiver on the shop answered (nothing created it)';
		} elseif ( ! $out['handled'] && is_array( $out['result'] ) ) {
			// The receiver answered but could not create the coupon (e.g. no WooCommerce).
			$out['error'] = ! empty( $out['result']['error'] ) ? (string) $out['result']['error'] : 'the receiver reported a failure';
		}
		if ( is_array( $out['result'] ) && ! empty( $out['result']['error'] ) ) {
			$out['error_code'] = (string) $out['result']['error'];
		}
		if ( is_array( $out['result'] ) && ! empty( $out['result']['owner_campaign'] ) ) {
			// #FUND-KLON: the campaign the existing coupon belongs to (0 = the host's own).
			$out['owner_campaign'] = absint( (string) $out['result']['owner_campaign'] );
		}
		return $out;
	}

	/**
	 * Plain-link fallback for a commerce CTA that cannot be embedded in an iframe
	 * (#P122 — a provider sending X-Frame-Options: DENY would otherwise leave the
	 * participant looking at an empty box in the live room).
	 *
	 * @param string $url    Final checkout URL (may still carry WI placeholders).
	 * @param string $target Browsing context the click goes to. '_blank' (the default) is the
	 *                       plain button; an iFrame NAME loads the URL INTO that frame instead,
	 *                       so the one-click checkout happens inside the room (see
	 *                       commerce_cta_html_for_src()). An unknown name — an older Advanced
	 *                       iFrame that ignores the shortcode's name attribute — falls back to
	 *                       the browser's own "open it in a new window", exactly as today.
	 * @return string HTML anchor markup.
	 */
	private static function build_commerce_button_html( $url, $target = '_blank', $label = '' ) {
		// {WI_AT} belongs in this list for the same reason as the name/email placeholders:
		// esc_url() runs the URL through a character allowlist that does NOT contain '{' or
		// '}', so a button CTA silently turned the token into the literal "WI_AT" and every
		// attributed purchase was lost without a single error (FUND Tor-1, 2026-09-28 —
		// measured on demo: offers[] carried '{WI_AT}', the rendered <a href> carried 'WI_AT').
		// #FUND3: rather than growing that name list every time a token is added, ask the
		// general question — "does this URL still carry ANY {PLACEHOLDER}?" A Woo checkout URL
		// carries no e-mail placeholder at all, so a list-only test is exactly how the trap
		// stays reachable for the next token.
		$has_placeholder = (bool) preg_match( '/\{[A-Z0-9_:]+\}/', (string) $url )
			|| false !== strpos( $url, '{EMAIL}' )
			|| false !== strpos( $url, '{FIRSTNAME}' )
			|| false !== strpos( $url, '{LASTNAME}' );
		// Same reasoning as the iframe src above — esc_url() would strip the placeholders.
		$href = $has_placeholder ? esc_attr( $url ) : esc_url( $url );
		// The plan asks for a button, not a bare link, and no stylesheet carries this class
		// yet — so the look travels with the markup. Inline styles survive the live-room
		// wp_kses pass (the CTA allowlist permits 'style') and keep this self-contained.
		$style = 'display:inline-block;padding:14px 28px;background:#6BBA40;color:#fff;'
			. 'font-weight:600;font-size:16px;line-height:1.3;text-decoration:none;'
			. 'border-radius:6px;text-align:center;max-width:100%;box-sizing:border-box;';
		$target = trim( (string) $target );
		if ( '' === $target ) {
			$target = '_blank';
		}
		/* #Knopf-Beschriftung (Tobias 14.10.2026, notierte Woo-Aufgabe L1/K1): "Der Käufer muss am
		 * Knopf sehen, welche Stufe er kauft." Gemessen standen in der Knopf-Form (drei Produkte,
		 * kein Rahmen) DREI wortgleiche "Go to checkout" untereinander — der Käufer rät, welchen
		 * Schritt er gerade kauft. Der Aufrufer kann jetzt den Stufen-/Produktnamen mitgeben; ohne
		 * Namen bleibt es Wort für Wort der alte Text (jede Ein-Knopf-Form ist damit unberührt).
		 *
		 * #Mischsprache (Tobias 15.10.2026, im Bild gemessen: "Go to checkout — Angebot 1"):
		 * Die Vorsilbe kommt aus __() (im Katalog "Go to checkout" → "Zur Kasse"), der Stufenname
		 * wird ANGEHÄNGT — kein neuer Übersetzungsschlüssel, damit der Text in jeder Sprache aus
		 * dem vorhandenen Katalog kommt statt halb englisch zu bleiben. */
		$label = trim( wp_strip_all_tags( (string) $label ) );
		$text  = esc_html__( 'Go to checkout', 'webinar-ignition' );
		if ( '' !== $label ) {
			$text .= ' — ' . esc_html( $label );
		}
		return sprintf(
			'<a href="%1$s" target="%2$s" rel="noopener noreferrer" class="wi-commerce-cta-btn" style="%3$s">%4$s</a>',
			$href,
			esc_attr( $target ),
			esc_attr( $style ),
			$text
		);
	}

	/**
	 * "show offer after N minutes" → auto_action_time MM:SS (#A1136).
	 *
	 * @param string $lower Lowercased intent.
	 * @return string '' or "MM:SS".
	 */
	private static function extract_cta_timing( $lower ) {
		if ( preg_match( '/\b(?:show|reveal|offer|cta)\b[^.]{0,40}?\bafter\s+(\d{1,3})\s*(?:min(?:ute)?s?)\b/', $lower, $m ) ) {
			return self::sanitize_cta_timing_minutes( (int) $m[1] );
		}
		if ( preg_match( '/\bafter\s+(\d{1,3})\s*(?:min(?:ute)?s?)\b[^.]{0,30}?\b(?:offer|cta|checkout)\b/', $lower, $m ) ) {
			return self::sanitize_cta_timing_minutes( (int) $m[1] );
		}
		if ( preg_match( '/\b(?:at|@)\s+(\d{1,3})\s*(?:min(?:ute)?s?)\b/', $lower, $m ) ) {
			return self::sanitize_cta_timing_minutes( (int) $m[1] );
		}
		// Natural language presets (#A1207 Dauerpuls).
		if ( preg_match( '/\bcta\s+timing\s+(early|mid|middle|late)\b/', $lower, $m )
			|| preg_match( '/\b(?:early|mid|middle|late)\s+(?:webinar\s+)?(?:cta|offer)\b/', $lower, $m )
			|| preg_match( '/\b(?:cta|offer)\s+(?:timing\s+)?(?:early|mid|middle|late)\b/', $lower, $m ) ) {
			$word = $m[1];
			if ( 'early' === $word ) {
				return self::sanitize_cta_timing_minutes( 8 );
			}
			if ( 'late' === $word ) {
				return self::sanitize_cta_timing_minutes( 35 );
			}
			return self::sanitize_cta_timing_minutes( 18 );
		}
		return '';
	}

	/**
	 * @param int $minutes Minutes into live.
	 * @return string MM:SS
	 */
	public static function sanitize_cta_timing_minutes( $minutes ) {
		$minutes = max( 0, min( 180, (int) $minutes ) );
		return sprintf( '%d:00', $minutes );
	}

	/**
	 * @param object $webinar Campaign.
	 * @param string $timing  MM:SS.
	 */
	public static function apply_cta_timing( $webinar, $timing ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$timing = trim( (string) $timing );
		if ( ! preg_match( '/^\d{1,3}:\d{2}$/', $timing ) ) {
			return;
		}
		$webinar->auto_action_time = $timing;
	}

	/**
	 * Set live-room embed to a YouTube URL (#A1136 video frame).
	 *
	 * @param object $webinar Campaign.
	 * @param string $url     YouTube URL.
	 */
	public static function apply_youtube_room_video( $webinar, $url ) {
		if ( ! is_object( $webinar ) ) {
			return;
		}
		$url = esc_url_raw( (string) $url );
		if ( '' === $url ) {
			return;
		}
		$embed = class_exists( 'WI_AI_Generator' ) ? WI_AI_Generator::get_instance()->build_video_embed_from_url( $url ) : '';
		$webinar->video_integration         = 'embeded_video';
		$webinar->webinar_video_type_toggle = 'iframe';
		if ( '' !== $embed ) {
			$webinar->webinar_live_video = $embed;
		}
		$webinar->wi_agent_youtube_url = $url;
	}

	/**
	 * Campaign page engine for agent eligibility (#A1255).
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Whether to persist the classified type on first read.
	 *                          Default true keeps every existing caller unchanged. Read-only
	 *                          tool paths (wi_list_webinars, wi_get_webinar) pass false so a
	 *                          read never writes (§29).
	 * @return string hc|gb
	 */
	private static function campaign_engine( $campaign_id, $persist = true ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return 'gb';
		}
		if ( function_exists( 'wi_get_campaign_type' ) ) {
			$type = wi_get_campaign_type( $campaign_id, $persist );
			return ( 'gb' === $type ) ? 'gb' : 'hc';
		}
		return 'hc';
	}

	/**
	 * Whether a campaign row actually carries its stored webinar data (2026-09-12).
	 *
	 * A create writes the db row first and the data option (webinarignition_campaign_<id>)
	 * after it. If the request dies in between, the row survives without a data option — a
	 * "phantom": no term, no registration link, a webinar that cannot run. The option becomes
	 * an empty string when a placeholder was written and never filled. Both count as no data.
	 *
	 * Display/select guard only — it never changes the row (§45, Tom/Prüfer: nur Anzeige filtern).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool True when a usable data set exists.
	 */
	private static function campaign_has_data( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$stored = get_option( 'webinarignition_campaign_' . $campaign_id );
		if ( is_object( $stored ) ) {
			return true;
		}
		return is_array( $stored ) && ! empty( $stored );
	}

	/**
	 * Turn a wp_insert_post()-style result into a real post id — never into "1" (F1, 2026-09-12).
	 *
	 * wp_insert_post() returns WP_Error on failure, and (int) WP_Error === 1, so a blind cast
	 * makes the rollback delete WordPress' post ID 1 (usually the front page). WP_Error, arrays,
	 * objects, false, null, non-numeric and <= 0 all become 0.
	 *
	 * @param mixed $value Raw result (int|WP_Error|false|null|numeric string).
	 * @return int Post id > 0, or 0 when the value is not a usable id.
	 */
	private static function created_post_id( $value ) {
		if ( is_wp_error( $value ) || is_array( $value ) || is_object( $value ) ) {
			return 0;
		}
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( is_string( $value ) && is_numeric( $value ) ) {
			$value = (int) $value;
			return $value > 0 ? $value : 0;
		}
		return 0;
	}

	/**
	 * Strictly reduce a helper result to the post ids it really created (F1, 2026-09-12).
	 *
	 * A WP_Error inside the array drops out as 0 instead of being flattened to post ID 1 by
	 * intval(). Used before every rollback and every stored id list.
	 *
	 * @param mixed $value Array of ids, a single id, or mixed leftovers.
	 * @return int[] Positive, unique ids.
	 */
	private static function created_post_ids( $value ) {
		$ids = array();
		foreach ( (array) $value as $candidate ) {
			$id = self::created_post_id( $candidate );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Store a campaign's data option and prove it was stored (2026-09-12).
	 *
	 * update_option() is used on purpose instead of add_option(): add_option() silently fails
	 * when the option name already exists, and that is exactly how a row without data was born.
	 * The write is verified by reading the option back, so "stored" is never only assumed. F3
	 * (2026-09-12): when $expected is given, the stored object must also carry those fields and
	 * values — "some object exists" is not proof that THIS create landed.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param mixed $data        Campaign object/array.
	 * @param array $expected    Optional map field => value|list of values that must be stored.
	 * @return bool True when the usable data set (and, if given, the expected fields) is stored.
	 */
	private static function write_campaign_dataset( $campaign_id, $data, $expected = array() ) {
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$key = 'webinarignition_campaign_' . $campaign_id;
		update_option( $key, $data );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $key, 'options' );
		}
		if ( ! self::campaign_has_data( $campaign_id ) ) {
			return false;
		}
		// The shared callback2.php checker is the one authority for the comparison (it reads the
		// option fresh). Missing helper must not block a create — it only skips the extra check.
		if ( ! empty( $expected ) && function_exists( 'wi_campaign_dataset_matches' )
			&& ! wi_campaign_dataset_matches( $campaign_id, $expected ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Undo a half-finished create: row, data option and the pages it already made (2026-09-12).
	 *
	 * Only used when a create's own write step failed, so a dangling row never survives as a
	 * phantom. Pages are only removed when they really exist (and only by id, never by guess).
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param int   $post_id     Linked page id (0 when none).
	 * @param array $page_ids    Extra pages created for this campaign.
	 * @return void
	 */
	private static function rollback_created_campaign( $campaign_id, $post_id = 0, $page_ids = array() ) {
		global $wpdb;
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return;
		}
		$table = $wpdb->prefix . 'webinarignition';
		// F1: only ids this create really produced may enter the rollback. WP_Error / 0 /
		// non-numeric leftovers drop out here instead of being flattened to post ID 1.
		$ids   = self::created_post_ids( array_merge( array( $post_id ), (array) $page_ids ) );
		// The campaign-created hook may already have made the wi_webinar CPT twin (post meta
		// wi_id maps it back to this campaign). Collect it, and the post the shared option points
		// at, before the options are deleted — otherwise a rolled-back create leaves an orphan post.
		$cpt_ids = get_posts(
			array(
				'post_type'   => 'wi_webinar',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 10,
				'meta_key'    => 'wi_id',
				'meta_value'  => $campaign_id,
			)
		);
		$ids = array_merge( $ids, self::created_post_ids( $cpt_ids ) );
		$opted_cpt = self::created_post_id( get_option( 'wi_webinar_post_id_' . $campaign_id, 0 ) );
		if ( $opted_cpt > 0 && 'wi_webinar' === get_post_type( $opted_cpt ) ) {
			$ids[] = $opted_cpt;
		}
		$wpdb->delete( $table, array( 'id' => $campaign_id ), array( '%d' ) );
		delete_option( 'webinarignition_campaign_' . $campaign_id );
		delete_option( 'wi_webinar_post_id_' . $campaign_id );
		$ids = self::created_post_ids( $ids );
		// The admin guard (extra_functions.php: webinarignition_protect_webinar_page) reads a
		// global campaign-page list that may already be cached from earlier in THIS request
		// (page creation), so it would still consider a page "in use" after its row was deleted
		// and wp_die() in the middle of the rollback. Drop the cache so it re-queries; the row is
		// already gone, so the guard lets the rollback through.
		unset( $GLOBALS['webinarignition_webinars_list'] );
		foreach ( array_unique( $ids ) as $pid ) {
			// Post ID 1 is the classic front page / "Hello world". A create never produces it, so
			// it can only arrive through a bad cast — never delete it (irreversible, §45).
			if ( $pid > 1 && get_post( $pid ) ) {
				wp_delete_post( $pid, true );
			}
		}
	}

	/**
	 * Whether the AI agent may read/write this campaign (#A1255).
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Whether to persist the classified type on first read. Read-only
	 *                          tool paths pass false so a read never writes (§29).
	 * @return bool
	 */
	private static function campaign_agent_selectable( $campaign_id, $persist = true ) {
		// A phantom row (no stored data) is never selectable, whatever engine the classifier
		// would guess for it. Without this, a dangling id fell through as a plain HC block.
		if ( ! self::campaign_has_data( $campaign_id ) ) {
			return false;
		}
		return 'gb' === self::campaign_engine( $campaign_id, $persist );
	}

	/**
	 * Tools that must not run against legacy HC campaigns (#A1255).
	 *
	 * @return array<string,bool>
	 */
	private static function hc_agent_blocked_tools() {
		return array(
			'wi_get_webinar'       => true,
			'wi_update_settings'   => true,
			'wi_configure_webinar' => true,
			'wi_improve_webinar'   => true,
			'wi_master_switch'     => true,
			'wi_room_switch'       => true,
			// #FUND3-honest: the one-step offer writes campaign fields like the two configure
			// tools do, so it must not run against a legacy HardCoded campaign either.
			'wi_woo_offer_in_room' => true,
		);
	}

	/**
	 * @param int $campaign_id Campaign id.
	 * @return array<string,mixed>
	 */
	private static function hc_agent_block_error( $campaign_id ) {
		$campaign_id = absint( $campaign_id );
		// #A1355: campaign_engine() answers 'hc' for every id it cannot resolve — including ids that
		// have no row at all. Measured on staging 2026-07-30: id 999999 has 0 rows, yet
		// wi_get_campaign_type() returns 'hc', so a webinar that does not exist was described to the
		// host as "uses the legacy HardCoded editor" and sent to a dashboard that cannot open it.
		// Since this run also lifts a failing step's reason to the top level, that wrong sentence is
		// now something the host actually reads. Say the true thing instead. A real HC campaign
		// (staging #8, 1 row, type 'hc') still gets the HardCoded wording.
		// Prüfer Runde 3, FUND 2 (2026-09-29, niedrig): existence is "object OR non-empty array",
		// the SAME definition the tool guard (campaign_has_data) and the prompt gate use — one
		// meaning of "exists" in one message. An array-stored campaign must not read as "does not
		// exist" while the same turn's system prompt offers its migration.
		$wi_hc_exists = false;
		if ( class_exists( 'WebinarignitionManager' ) ) {
			$wi_hc_data  = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			$wi_hc_exists = ( is_object( $wi_hc_data ) || ( is_array( $wi_hc_data ) && ! empty( $wi_hc_data ) ) );
		}
		if ( ! $wi_hc_exists ) {
			return self::error(
				sprintf(
					/* translators: %d: webinar campaign id */
					__( 'Webinar #%1$d does not exist. Nothing was changed.', 'webinar-ignition' ),
					$campaign_id
				),
				'not_found'
			);
		}
		// #HC-Migration-Angebot (Tobias 2026-09-29): the block message used to end at "open the
		// classic dashboard" — the host was sent away from the agent that could actually help.
		// The campaign is unambiguous here (the editor/settings context names it, and the error
		// carries its id). The migration tool wi_import_hc_campaign exists and is NOT part of
		// hc_agent_blocked_tools().
		//
		// Prüfer FUND 1 (2026-09-29, hoch): THIS TEXT IS HOST-VISIBLE, verbatim — invoke() returns
		// this envelope (wi-capability-kernel.php ~2190) and wi-agent-chat.php:9706-9714 pastes
		// $res['error'] into the host's speech bubble ("I could not do that… Reason: …"). So this
		// string carries HOST LANGUAGE ONLY: what happened, and the question the host may answer.
		// The model-side directions (ask ONE question, never import before the answer, call
		// wi_import_hc_campaign with mode …) live in the system-prompt block
		// wi_agent_chat_hc_migration_section() and must NEVER be repeated here.
		//
		// Whether way (c) adopt_pages can be offered is read from the ONE truth
		// (campaign_has_adoptable_pages()) — a hard-coded legacy page carries nothing over and the
		// server refuses that mode, so promising it would be a hollow question.
		/* translators: %1$d: webinar campaign id. Replaced below, never used as a sprintf format string. */
		$offer = __( 'Webinar #%1$d uses the legacy HardCoded editor, so I cannot change its settings or pages. I can migrate it to a Gutenberg webinar instead — that makes it AI-editable and future-proof.', 'webinar-ignition' );
		$ways  = array(
			__( 'a) Delete the old HardCoded webinar and reuse its URL — its old registration link redirects permanently to the new webinar, and nothing stops working.', 'webinar-ignition' ),
			__( 'b) Keep both — the new Gutenberg webinar is created and the old HardCoded one stays as it is.', 'webinar-ignition' ),
		);
		// Same check the migration question uses in wi-agent-chat.php and the adopt step itself —
		// ONE truth, never re-implemented here (§19). The part2 file is a trait used by
		// WI_Capability_Kernel; the method is public static there (method_exists guards load order).
		$adoptable = ( method_exists( 'WI_Capability_Kernel', 'campaign_has_adoptable_pages' ) )
			? (bool) WI_Capability_Kernel::campaign_has_adoptable_pages( $campaign_id )
			: false;
		if ( $adoptable ) {
			$ways[] = __( 'c) Adopt my existing pages — the new webinar uses this campaign\'s own registration and thank-you pages instead of fresh base templates.', 'webinar-ignition' );
		} else {
			$ways[] = __( 'Adopting this campaign\'s own pages is not possible: they carry no WebinarIgnition shortcode, so there is nothing to carry over.', 'webinar-ignition' );
		}
		// Prüfer FUND 4 (2026-09-29, niedrig): the format string is now assembled from FIVE
		// translations. A bare "%" in any of them would turn a valid message into a ValueError
		// (or silently corrupt the text). The only real placeholder is added AFTER the join, on
		// the id we control, so no translated string is ever used as a format string.
		$message = $offer . "\n" . implode( "\n", $ways ) . "\n"
			. __( 'Which way do you want it?', 'webinar-ignition' );
		$message = str_replace( '%1$d', (string) $campaign_id, $message );
		return self::error(
			$message,
			'hc_not_supported'
		);
	}

	/**
	 * Block invoke on HC campaigns before tool callbacks (#A1255).
	 *
	 * @param string              $name Tool name.
	 * @param array<string,mixed> $args Tool args.
	 * @return array<string,mixed>|null
	 */
	private static function invoke_hc_agent_guard( $name, $args ) {
		$blocked = self::hc_agent_blocked_tools();
		if ( empty( $blocked[ $name ] ) ) {
			return null;
		}
		// #HC-Import-Fix (Prüfer 2026-09-17): the campaign can also arrive as source_id — the
		// adopt tool names it that way, and a model that fills source_id instead of id used to slip
		// past the HC gate entirely (id read as 0 => no check at all). Both keys are read; the
		// placeholder marker '$created' still means "not created yet" and stays allowed.
		$id      = 0;
		$id_keys = array( 'id', 'source_id' );
		foreach ( $id_keys as $id_key ) {
			if ( ! isset( $args[ $id_key ] ) ) {
				continue;
			}
			$id_raw = $args[ $id_key ];
			if ( '$created' === $id_raw || '$CREATED' === $id_raw ) {
				return null;
			}
			$id = absint( $id_raw );
			if ( $id > 0 ) {
				break;
			}
		}
		// #Read-never-writes (§29): the HC guard runs before EVERY tool callback, including the
		// read tool wi_get_webinar. For a read-scope tool the selectability check must not
		// persist the classified type; write tools keep the default (true). The decision the
		// guard makes is identical either way — only the write is dropped.
		$read_scope = isset( self::$tools[ $name ]['scope'] ) && 'read' === self::$tools[ $name ]['scope'];
		if ( $id < 1 || self::campaign_agent_selectable( $id, ! $read_scope ) ) {
			return null;
		}
		return self::hc_agent_block_error( $id );
	}

	/**
	 * Block preview/plan LLM spend on HC campaigns (#A1255).
	 *
	 * @param string              $intent  Intent after session merge.
	 * @param array<string,mixed> $session UI session.
	 * @return array<string,mixed>|null
	 */
	private static function preview_plan_hc_guard( $intent, $session ) {
		$lower = strtolower( $intent );
		if ( preg_match( '/\b(?:new webinar|neues webinar|create new|neu erstellen|from scratch|von vorne)\b/u', $lower ) ) {
			return null;
		}
		$id = self::extract_webinar_id( $intent );
		if ( $id < 1 && is_array( $session ) && ! empty( $session['webinar_id'] ) ) {
			$id = absint( $session['webinar_id'] );
		}
		if ( $id < 1 || self::campaign_agent_selectable( $id ) ) {
			return null;
		}
		$list_only = (bool) preg_match( '/\b(list|show|which|what|welche|zeige|liste)\b/u', $lower )
			&& ! preg_match( '/\b(improve|update|change|create|new|erstelle|verbesser|publish|unpublish|countdown|live|replay|closed)\b/u', $lower );
		if ( $list_only ) {
			return null;
		}
		return self::hc_agent_block_error( $id );
	}

	/**
	 * "Erst nachlesen, dann melden" (#Axxx orphan-campaign fix): read the campaign back from
	 * the DB row + linked page before a create tool is allowed to report success. A create can
	 * abort partway (fatal error, timeout, hook failure) after the DB row exists but before the
	 * page/options finish writing; without this check the tool would still say "Webinar erstellt".
	 *
	 * @param int $campaign_id Campaign id returned by the insert.
	 * @return bool True only when the campaign row AND its linked page both exist.
	 */
	private static function campaign_fully_created( $campaign_id ) {
		global $wpdb;
		$campaign_id = absint( $campaign_id );
		if ( $campaign_id < 1 ) {
			return false;
		}
		$table = $wpdb->prefix . 'webinarignition';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id, postID FROM {$table} WHERE id = %d", $campaign_id ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.QuotedDynamicPlaceholderGeneration
		if ( ! $row ) {
			return false;
		}
		if ( empty( $row->postID ) || ! get_post_status( (int) $row->postID ) ) {
			return false;
		}
		return true;
	}

	private static function ok( $data ) {
		return array( 'ok' => true, 'data' => $data );
	}

	private static function error( $message, $code = 'error' ) {
		return array( 'ok' => false, 'error' => $message, 'code' => $code );
	}

	/**
	 * THE value gate (#Schreib-Harness, Tobias 2026-09-13).
	 *
	 * Validate the VALUE of every provided, non-empty argument of a tool call before the callback
	 * runs. Returns true, or the refusal text for the FIRST bad value — the caller wraps it in
	 * self::refuse( …, 'invalid_value' ), so nothing is written and the caller learns the expected
	 * shape. Optional/empty values are never rejected here; the callbacks keep enforcing what is
	 * required. Nested maps delegate to the existing tier sanitizers (WI_Tier2_Settings /
	 * WI_Tier3_Settings), so the per-field type rules are not duplicated.
	 *
	 * @param string               $name Tool name.
	 * @param array<string,mixed>  $tool Registered tool spec.
	 * @param array<string,mixed>  $args Requested call args (already remapped).
	 * @return true|string True when every value is readable, else refusal text.
	 */
	private static function validate_args( $name, $tool, $args ) {
		if ( ! is_array( $args ) || empty( $args ) ) {
			return true;
		}
		// The campaign the call is about, when it names one — page-id fields inside nested
		// groups are checked against real pages with it.
		$campaign_id = 0;
		foreach ( array( 'id', 'webinar_id', 'campaign_id' ) as $id_key ) {
			if ( isset( $args[ $id_key ] ) && is_numeric( $args[ $id_key ] ) ) {
				$campaign_id = (int) $args[ $id_key ];
				break;
			}
		}
		foreach ( $args as $arg => $value ) {
			$arg = (string) $arg;
			if ( 'intent' === $arg || 0 === strpos( $arg, '_' ) ) {
				continue;
			}
			if ( is_array( $value ) && ! empty( $value ) ) {
				$nested = self::validate_nested_arg( $arg, $value, $campaign_id );
				if ( true !== $nested ) {
					return self::invalid_value_text( $arg, $nested );
				}
				continue;
			}
			$rule = self::value_rule_for( $name, $arg );
			if ( null === $rule ) {
				continue;
			}
			$expected = self::validate_value( $rule, $value );
			if ( true !== $expected ) {
				return self::invalid_value_text( $arg, $expected );
			}
		}
		return true;
	}

	/**
	 * The one-message shape the invoke() gate returns: "<arg>: expected …".
	 *
	 * @param string $arg      Argument name.
	 * @param string $expected Expected shape (already starts with "expected").
	 * @return string
	 */
	private static function invalid_value_text( $arg, $expected ) {
		return sprintf( '%s: %s', $arg, (string) $expected );
	}

	/**
	 * Which value rule (if any) applies to one argument. Per-tool overrides win; everything else
	 * comes from the global rule map keyed by argument NAME (the same name means the same value
	 * across tools: "webinar_id" is always a campaign id, "confirm" always a switch …).
	 *
	 * @param string $name Tool name.
	 * @param string $arg  Argument name.
	 * @return string|null Rule token, or null when the value is not gated here.
	 */
	private static function value_rule_for( $name, $arg ) {
		static $tool_rules = null;
		if ( null === $tool_rules ) {
			$tool_rules = array(
				'wi_master_switch'       => array( 'status' => 'enum:publish|draft' ),
				'wi_room_switch'         => array( 'status' => 'enum:countdown|live|replay|closed' ),
				'wi_set_qa_status'       => array( 'status' => 'enum:show|hide' ),
				'wi_reset_funnel'        => array( 'scope' => 'enum:window|lifetime' ),
				'wi_upsert_webhook'      => array( 'id' => 'int:0:*' ),
				// #Log-Scope (2026-09-20): "id" ist hier OPTIONAL — 0/fehlend heisst "alle
				// Kampagnen" (der bisherige, install-weite Weg). Die globale id-Regel (int:1:*)
				// wuerde 0 ablehnen, obwohl der Writer 0 bewusst als "alle" liest.
				'wi_delete_logs'         => array( 'id' => 'int:0:*' ),
				// target is deliberately lenient (Tobias 2026-09-14): it is an OPTIONAL override and
				// the registration page is the default, so a junk value must never block creating
				// the link. The callback keeps only a real http(s) URL or an absolute path and
				// ignores anything else (the strict global 'url' rule refused the whole call).
				'wi_create_short_link'   => array( 'channel' => 'free_channel', 'target' => 'text:255', 'code' => 'text:64', 'label' => 'text:255', 'dry_run' => 'bool', 'mode' => 'enum:add|replace', 'utm_source' => 'text:255', 'utm_medium' => 'text:255', 'utm_term' => 'text:255', 'utm_content' => 'text:255' ),
				// #LinkCode (Tobias 2026-11-09): the improve path takes the current code and an
				// optional new one; the source text is the label (utm_content).
				'wi_update_short_link'   => array( 'code' => 'text:64', 'new_code' => 'text:64', 'label' => 'text:255', 'utm_source' => 'text:255', 'utm_medium' => 'text:255', 'utm_term' => 'text:255', 'utm_content' => 'text:255' ),
				'wi_send_test_email'     => array( 'which' => 'enum:confirmation|reminder_1|reminder_2|reminder_3|reminder_4|reminder_5' ),
				'wi_sample_brand_colors' => array( 'kind' => 'enum:logo|icon' ),
				'wi_configure_webinar'   => array( 'id' => 'id_or_created' ),
				'wi_reg_page_edit'       => array( 'path' => 'block_path', 'text' => 'html:20000', 'surface' => 'enum:registration|thankyou|webinar|replay|closed', 'page_title' => 'text:300' ),
				// #G2 (Tobias 2026-11-07): the atomic plan writer. "operations" is a LIST of objects
				// and cannot be judged by a single-value rule, so it carries none here: the callback
				// validates every operation, its path, its text and its attributes before anything is
				// written. surface is the same pair the block reader uses.
				'wi_reg_page_layout'     => array( 'surface' => 'enum:registration|thankyou|webinar|replay|closed' ),
				// #G1 (Tobias 2026-11-07): a read-only reference book. Its surface is the same pair
				// the block reader uses, block_types is the two-word mode and search is a plain word.
				'wi_reg_page_blocks'     => array( 'surface' => 'enum:registration|thankyou|webinar|replay|closed' ),
				'wi_reg_page_presets'    => array( 'surface' => 'enum:registration|thankyou|webinar|replay|closed', 'block_types' => 'enum:page|all', 'search' => 'text:200' ),
				// #Editor-Abilities (Tobias 2026-11-07): the reader and editor door resolve all five
				// surfaces through wi_surface_post_id(), so its surface list is the same five-value
				// enum wi_reg_page_edit uses. Without this entry the global rule
				// (registration|thankyou) would refuse "webinar", "replay" and "closed".
				'wi_list_abilities'      => array( 'surface' => 'enum:registration|thankyou|webinar|replay|closed' ),
				// #wi_replace_text (Tobias 2026-10-03): "target" would otherwise fall to the GLOBAL
				// 'url' rule ("page_block" is no URL) and refuse every call; "surface" is the same
				// five-value enum wi_reg_page_edit already uses, because the reader and editor door
				// resolve all five surfaces through wi_surface_post_id. find/value carry no rule,
				// they are free text, sanitized per field inside the callback (no new restriction
				// at the gate).
				'wi_replace_text'        => array( 'target' => 'enum:page_block|page_code|journey_field|page_heading|notes', 'surface' => 'enum:registration|thankyou|webinar|replay|closed' ),
				// #Editor-Abilities (Tobias 2026-11-07): the write side of the editor door runs an
				// ability on the page the host means, so its surface list is the same five-value
				// enum as wi_list_abilities above. Without this entry the global rule
				// (registration|thankyou) would refuse "replay" and "closed".
				'wi_apply_ability'       => array( 'surface' => 'enum:registration|thankyou|webinar|replay|closed' ),
				// #Animationstexte (Tobias 2026-09-25): the two kicker labels are plain text;
				// without a rule the generic gate would still pass them, but an explicit rule
				// keeps the refusal message honest about the expected shape. host_name/host_role/
				// host_line deliberately carry NO per-tool rule here: the global text gate already
				// accepts them, and a length rule added with #Geltungsbereich (2026-09-27) would
				// have been a NEW restriction on texts that previously passed (Prüfer FUND 6d).
				// #Geltungsbereich (Tobias 2026-09-27): apply_to_all und overwrite_edited sind
				// KEINE Textfelder — sie laufen ueber die globalen bool-Regeln (Schalter-Wortliste),
				// damit "alle Seiten"/"geaenderte Seite auch" nie aus einem beliebigen String
				// gelesen wird.
				'wi_reg_use_animation'   => array( 'eyebrow' => 'text:200', 'host_label' => 'text:200' ),
				// 0 is a real value for these: "no campaign named" falls back to the latest one.
				'wi_100ms_status'        => array( 'id' => 'int:0:*' ),
				// #Daily (2026-09-23): the global 'video' rule is the 100ms|embed|youtube enum, which
				// would refuse the very "video: daily" this tool documents. Kept to the Daily values
				// only — the gate stays no wider than what this tool actually writes (other sources
				// belong to wi_configure_webinar).
				'wi_configure_daily'     => array( 'video' => 'enum:daily|daily_integration' ),
				'wi_daily_status'        => array( 'id' => 'int:0:*' ),
				// #funnel-stats (Prüfer 2026-09-14): id 0 means "compare all of the host's webinars"
				// — the tool's documented comparison mode. Without this entry the global rule
				// (id => int:1:*) refused the very call the description promises.
				'wi_funnel_stats'        => array( 'id' => 'int:0:*' ),
				// #read-tools (2026-09-16): wi_get_reports reuses the funnel compare-all id 0,
				// and its own 'type'/'range' enums (the GLOBAL 'type' rule is the campaign-type
				// enum live|evergreen|auto, which would wrongly refuse "leads"/"mail_waves").
				'wi_get_reports'         => array( 'id' => 'int:0:*', 'type' => 'enum:funnel|mail_waves|leads', 'range' => 'enum:7_days|30_days|this_month|all' ),
				'wi_media_search'        => array( 'limit' => 'int:1:50' ),
				// #Hostfoto (Tobias 2026-09-25): the ONE user tool both searches and lists, so it
				// documents the higher cap (max 100); the global 'limit' rule (int:1:200) would
				// accept more than the tool returns. An empty 'term' needs no value rule (the
				// global gate allows plain text) and lists the users alphabetically.
				'wi_wp_user_search'      => array( 'limit' => 'int:1:100' ),
				// #Hostfoto (Tobias 2026-09-25): 'media_url' is the same shape the
				// wi_update_settings writer keeps (http(s), protocol-relative or an absolute
				// path) — the global 'url' rule, not 'url_http'. media_id/wp_user_id allow 0
				// (0 = none / resolve from URL). clear is a switch.
				'wi_set_host_photo'      => array( 'media_url' => 'url', 'media_id' => 'int:0:*', 'wp_user_id' => 'int:0:*', 'clear' => 'bool' ),
				// #HC-Import-Dropdown (2026-09-17): the Studio target dropdown loads the FULL
				// campaign list in one call, and a legacy HC campaign can sit far below the newest
				// 200 (staging: 261 campaigns, HC #8 fell out of `LIMIT 200`, so it was not
				// pickable at all). This tool — and only this tool — therefore gets a higher
				// ceiling. The GLOBAL 'limit' rule stays 200 on purpose: wi_list_leads (callback
				// clamps to 200) and wi_funnel_stats (clamps to 50) document their own caps, and a
				// global 2000 would make the value gate accept a number those tools then silently
				// cut down — two truths on the same arg (measured 2026-09-17: both clamps exceed
				// nothing, they CAP the value, so the gate would have lied).
				'wi_list_webinars'       => array( 'limit' => 'int:1:2000' ),
				// #leads-count (2026-10-27): the registrant list pages with offset so more than
				// 200 registrants are reachable (a live site reported 72 counted, 0 listed). 0 is
				// a real value (first page); anything that is not a number is refused here
				// instead of quietly becoming page one.
				'wi_list_leads'          => array( 'offset' => 'int:0:*' ),
				// wi_update_colors uses "text" as a colour role (not the block text of wi_reg_page_edit),
				// so the four colour roles need their own per-tool rules. "target" (site|email) would
				// otherwise fall to the global 'url' rule and refuse the default "site".
				'wi_update_colors'       => array( 'background' => 'color', 'text' => 'color', 'button_fill' => 'color', 'button_text' => 'color', 'target' => 'enum:site|email' ),
				// wi_sc_colors paints the shortcode of one page, and its two arguments are
				// documented as hex, rgb()/hsl() or a CSS colour name. The plain 'color' rule
				// would refuse rgb() and every name, so it gets its own token, checked with the
				// same cleaner the writer uses (the gate and the writer cannot disagree).
				'wi_sc_colors'           => array( 'background_color' => 'css_colour', 'contrast_color' => 'css_colour' ),
			);
		}
		if ( isset( $tool_rules[ $name ][ $arg ] ) ) {
			return $tool_rules[ $name ][ $arg ];
		}
		$global = self::global_value_rules();
		return isset( $global[ $arg ] ) ? $global[ $arg ] : null;
	}

	/**
	 * The global value rules, keyed by argument name. Deliberately data, not code: adding a new
	 * scalar field is one line here, and the type vocabulary is one validate_value() switch.
	 *
	 * @return array<string,string>
	 */
	private static function global_value_rules() {
		static $rules = null;
		if ( null !== $rules ) {
			return $rules;
		}
		$rules = array(
			// Ids and counts. webinar_id/campaign_id accept 0 deliberately: several tools read 0
			// as "no campaign named — use the latest / repair all", and the callbacks still refuse
			// 0 wherever a concrete id is required.
			'id'                      => 'int:1:*',
			'webinar_id'              => 'int:0:*',
			'campaign_id'             => 'int:0:*',
			'source_id'               => 'int:1:*',
			'target_id'               => 'int:1:*',
			'limit'                   => 'int:1:200',
			'reminders'               => 'int:0:5',
			'count'                   => 'int:1:10',
			'start_offset_days'       => 'int:1:90',
			'duration_minutes'        => 'duration',
			// Switches.
			'confirm'                 => 'bool',
			'force'                   => 'bool',
			'run'                     => 'bool',
			'create_room'             => 'bool',
			'use_global'              => 'bool',
			'is_active'               => 'bool',
			'delete'                  => 'bool',
			'mirror_to_site_palette'  => 'bool',
			'instant_access'          => 'bool',
			'text_conversion_booster' => 'bool',
			// #Fakten-und-Neugenerieren (Tobias 2026-10-14): the explicit yes for re-writing the
			// campaign's existing copy on wi_improve_webinar. A switch, so the same strict word
			// list as confirm/force — an unknown word is refused, never read as "yes".
			'confirm_copy'            => 'bool',
			'video_switch_confirm'    => 'bool',
			// #Geltungsbereich (Tobias 2026-09-27): zwei Zusagen auf wi_reg_use_animation —
			// "wirklich ALLE Seiten" und "auch die vom Host selbst geaenderte Seite". Beide sind
			// Schalter, also dieselbe strenge Wortliste wie confirm/force; ein unbekanntes Wort
			// wird abgelehnt statt als "an" geraten.
			'apply_to_all'            => 'bool',
			'overwrite_edited'        => 'bool',
			// #FUND2 (2026-09-28): the "Replace the visible offer" switch was NOT gated at all,
			// and every reader tested it with `! empty()` — so "no", "false" and "off" were a
			// YES and a plain re-run overwrote a text the host had written himself. As a switch
			// it now gets the same strict word list as confirm/force: on/off, yes/no, true/false,
			// 1/0, enable/disable (an unknown word is refused instead of guessed).
			'replace_visible'         => 'bool',
			// Schedule / language / format.
			'language'                => 'language',
			'start_timezone'          => 'timezone',
			'timezone'                => 'timezone',
			'start_date'              => 'date_ymd',
			'start_time'              => 'clock_time',
			'date_format'             => 'php_date_format',
			'time_format'             => 'php_date_format',
			'type'                    => 'enum:live|evergreen|auto',
			'video'                   => 'enum:100ms|embed|youtube',
			'reminder_frame'          => 'reminder_frame',
			'page_path'               => 'enum:standard|page_builder',
			// Per-tool strings.
			'surface'                 => 'enum:registration|thankyou',
			// channel_key mirrors wi_invite_texts_normalize_channel(): the 8 keys plus the email
			// synonyms and the "contains a known key" form ("facebook group" → facebook). The
			// create path normalizes BEFORE this gate, so every synonym simply arrives as a key.
			'channel'                 => 'channel_key',
			'main_channel'            => 'channel_key',
			'url'                     => 'url_http',
			'mirror_url'              => 'url_http',
			'target'                  => 'url',
			'mail_cta'                => 'url',
			'image_url'               => 'url',
			'image_alt'               => 'text:300',
			'image_id'                => 'int:0:*',
			// #Farb-/Kernel-Fund 1 (Pruefer 2026-09-20): video_source is NOT generic safe_html.
			// The writer (apply_embed_source → wi_sanitize_live_video_embed_code) KEEPS a real
			// iframe embed VERBATIM for an admin with unfiltered_html (onload=/<style> included),
			// so safe_html's blanket <script>/<style>/on*= ban refused values the writer stores.
			// The 'embed' rule mirrors the writer exactly: length + the conditions under which
			// apply_embed_source really discards (no <iframe> AND no YouTube/Vimeo URL to build from).
			'video_source'            => 'embed:20000',
			'question_id'             => 'token',
			// Copy.
			'topic'                   => 'text:2000',
			'target_audience'         => 'text:2000',
			'primary_goal'            => 'text:2000',
			'title'                   => 'text:500',
			'host'                    => 'text:200',
			'host_info'               => 'text:2000',
			'offer_description'       => 'text:2000',
			'style_sample'            => 'text:20000',
			'accepted_invitation'     => 'safe_html:20000',
			'answer'                  => 'safe_html:20000',
			'question'                => 'text:5000',
			'subject'                 => 'text:500',
			'attendee_email'          => 'email',
			'email'                   => 'email',
			'csv'                     => 'text:2000000',
			// Webhooks.
			'trigger'                 => 'enum:registered|attended|purchased',
			'request_method'          => 'enum:post|get',
			'request_format'          => 'enum:json|form',
			'name'                    => 'text:200',
			'secret'                  => 'token',
			'word'                    => 'text:20',
			'search'                  => 'text:200',
			'kind'                    => 'enum:logo|icon',
			// Autoresponder field names.
			'email_field'             => 'field_token',
			'name_field'              => 'field_token',
			'lastname_field'          => 'field_token',
			'phone_field'             => 'field_token',
			// 100ms.
			'template_id'             => 'token',
			'subdomain'               => 'subdomain',
			'app_access_key'          => 'token',
			'app_secret'              => 'token',
			'management_token'        => 'token',
		);
		return $rules;
	}

	/**
	 * Validate one scalar value against a rule token. Returns true, or the expected shape. An
	 * omitted/empty value is always allowed; only a PROVIDED, non-empty value can be refused.
	 *
	 * @param string $rule  Rule token from value_rule_for().
	 * @param mixed  $value Raw value.
	 * @return true|string
	 */
	private static function validate_value( $rule, $value ) {
		if ( null === $value || '' === $value ) {
			return true;
		}
		if ( is_array( $value ) || is_object( $value ) ) {
			return 'expected a single value, not a list';
		}
		if ( 'bool' === $rule ) {
			return ( null !== self::wi_switch_word( $value ) ) ? true : 'expected true or false (on/off, yes/no, 1/0)';
		}
		if ( 0 === strpos( $rule, 'int:' ) ) {
			$parts = explode( ':', $rule );
			$min   = isset( $parts[1] ) ? (int) $parts[1] : 0;
			$max   = ( isset( $parts[2] ) && '*' !== $parts[2] ) ? (int) $parts[2] : null;
			if ( ! is_numeric( $value ) ) {
				return 'expected a whole number' . self::int_range_text( $min, $max );
			}
			$number = (int) $value;
			if ( $number < $min || ( null !== $max && $number > $max ) ) {
				return 'expected a whole number' . self::int_range_text( $min, $max ) . sprintf( ' (got %d)', $number );
			}
			return true;
		}
		if ( 0 === strpos( $rule, 'enum:' ) ) {
			$allowed   = explode( '|', substr( $rule, 5 ) );
			$candidate = strtolower( trim( (string) $value ) );
			if ( in_array( $candidate, $allowed, true ) ) {
				return true;
			}
			return 'expected one of: ' . implode( ', ', $allowed );
		}
		if ( 'text:' === substr( $rule, 0, 5 ) || 'textarea:' === substr( $rule, 0, 9 ) || 'html:' === substr( $rule, 0, 5 ) ) {
			$max     = (int) substr( $rule, strpos( $rule, ':' ) + 1 );
			$length  = strlen( (string) $value );
			if ( $length > $max ) {
				return sprintf( 'expected at most %d characters (got %d)', $max, $length );
			}
			return true;
		}
		if ( 0 === strpos( $rule, 'safe_html:' ) ) {
			$max    = (int) substr( $rule, 10 );
			$raw    = (string) $value;
			$length = strlen( $raw );
			if ( $length > $max ) {
				return sprintf( 'expected at most %d characters (got %d)', $max, $length );
			}
			if ( preg_match( '/<\s*(script|style)\b/i', $raw ) || preg_match( '/\son[a-z]+\s*=/i', $raw ) ) {
				return 'expected HTML or shortcodes without <script>, <style> or on* handlers';
			}
			return true;
		}
		if ( 0 === strpos( $rule, 'embed:' ) ) {
			// #Farb-/Kernel-Fund 1 (Pruefer 2026-09-20): the writer's acceptance, never more
			// than it can store. apply_embed_source() (part2) keeps a value when it holds an
			// <iframe> — the iframe branch runs wi_sanitize_live_video_embed_code(), which returns the raw value
			// for unfiltered_html admins and wp_kses (iframe + style allowed) otherwise, and then
			// only checks that "<iframe" survived. Without an <iframe> the writer treats the value
			// as a URL and stores the result of build_video_embed_from_url(), which returns '' for
			// anything that is not a YouTube (youtube.com/watch?v=, youtu.be/) or Vimeo
			// (vimeo.com/<id>) link — such a value is discarded. So: length, iframe OR provider
			// link, else refuse. The dangerous <script> case without an <iframe> is discarded by
			// the writer and stays refused here (the writer is the truth).
			$max    = (int) substr( $rule, 6 );
			$raw    = (string) $value;
			$length = strlen( $raw );
			if ( $length > $max ) {
				return sprintf( 'expected at most %d characters (got %d)', $max, $length );
			}
			$trimmed = trim( $raw );
			if ( '' === $trimmed ) {
				return true;
			}
			if ( preg_match( '/<iframe\b/i', $trimmed ) ) {
				return true;
			}
			// #Farb-/Kernel-Fund 1a/1b (Pruefer-Runde 2, 2026-09-20): the URL branch mirrors
			// esc_url_raw() + build_video_embed_from_url() exactly instead of pre-judging
			// characters. esc_url() (formatting.php) ltrims, turns a space into %20, drops every
			// char outside [a-z0-9-~+_.?#=!&;,/:%@$|*'()[]] and \x80-\xff, prepends "http://"
			// when there is no colon, and then wp_kses_bad_protocol() tests the part before the
			// FIRST colon; a scheme outside the allowed list makes esc_url() return ''.
			//   Fund 1a: a value that only CONTAINS a provider link but carries a foreign scheme
			//   ("javascript:youtube.com/watch?v=…") passes the provider regex yet esc_url_raw()
			//   returns '' — the writer discards it and the caller saw a silent no-op. So a
			//   present scheme must be http/https; a value with NO colon is fine (esc_url_raw()
			//   prepends http://) and a protocol-relative "//…" is fine (esc_url() keeps it).
			//   Fund 1b: whitespace and angle brackets are NOT a reason to refuse — esc_url_raw()
			//   turns a space into %20 and strips <>/quotes, and the provider id is still found,
			//   so the writer embeds it. Refusing those made the gate stricter than the writer.
			$probe  = str_replace( ' ', '%20', ltrim( $trimmed ) );
			$probe  = preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\\x80-\xff]|i', '', $probe );
			$colon  = strpos( (string) $probe, ':' );
			$scheme = ( false === $colon ) ? '' : strtolower( substr( (string) $probe, 0, $colon ) );
			if ( ( '' === $scheme || 'http' === $scheme || 'https' === $scheme )
				&& ( preg_match( '#(?:youtube\.com/watch\?v=|youtu\.be/)[a-zA-Z0-9_-]{6,}#i', (string) $probe )
					|| preg_match( '#vimeo\.com/\d+#i', (string) $probe ) ) ) {
				return true;
			}
			return 'expected an <iframe …> embed code or a YouTube/Vimeo link (youtube.com/watch?v=…, youtu.be/…, vimeo.com/…)';
		}
		if ( 'url_http' === $rule ) {
			$raw = self::strip_url_merge_tokens( (string) $value );
			if ( ! preg_match( '#^(?:https?:)?//#i', $raw ) ) {
				return 'expected a http(s) URL, e.g. "https://example.com/form"';
			}
			return true;
		}
		if ( 'url' === $rule ) {
			$raw = self::strip_url_merge_tokens( (string) $value );
			if ( preg_match( '#^https?://#i', $raw ) || 0 === strpos( $raw, '/' ) ) {
				return true;
			}
			return 'expected a http(s) URL or an absolute path starting with "/"';
		}
		if ( 'cta_url' === $rule ) {
			// The live-room CTA button accepts more than a plain URL: the console and
			// sanitize_cta_button_url() also allow "/…", "mailto:", "tel:" and a "#fragment"
			// (and WI merge tokens). Two conditions, both required (Prüfer 2026-09-13):
			//   1. the WRITER keeps it (sanitize_cta_button_url() — never refuse what it keeps),
			//   2. it is one of the documented shapes (esc_url alone would also keep a bare
			//      relative phrase like "not a url" as "not%20a%20url", which is not a link).
			$expected_text = 'expected a http(s) URL, an absolute path ("/…"), "mailto:", "tel:" or a "#fragment"';
			$raw           = trim( (string) $value );
			if ( '' === $raw ) {
				return true;
			}
			if ( '' === self::sanitize_cta_button_url( $raw ) ) {
				return $expected_text;
			}
			$shape = (string) preg_replace( '/\{[A-Z0-9_]+\}/i', '', $raw );
			if ( preg_match( '#^(?:https?:)?//#i', $shape ) || 0 === strpos( $shape, '/' ) || preg_match( '#^(?:mailto|tel):#i', $shape ) || 0 === strpos( $shape, '#' ) ) {
				return true;
			}
			return $expected_text;
		}
		if ( 'channel_key' === $rule ) {
			$c     = strtolower( trim( (string) $value ) );
			$known = array( 'list', 'personal', 'facebook', 'whatsapp', 'instagram', 'linkedin', 'telegram', 'youtube' );
			if ( in_array( $c, $known, true ) ) {
				return true;
			}
			if ( in_array( $c, array( 'email', 'emails', 'e-mail', 'mail', 'liste', 'newsletter' ), true ) ) {
				return true;
			}
			foreach ( $known as $key ) {
				if ( false !== strpos( $c, $key ) ) {
					return true;
				}
			}
			return 'expected a channel key (list, personal, facebook, whatsapp, instagram, linkedin, telegram, youtube)';
		}
		if ( 'color' === $rule ) {
			$raw = trim( (string) $value );
			if ( in_array( strtolower( $raw ), array( 'transparent', 'inherit', 'initial', 'unset' ), true ) ) {
				return true;
			}
			return ( null !== sanitize_hex_color( $raw ) ) ? true : 'expected a hex colour like "#6BBA40"';
		}
		if ( 'css_colour' === $rule ) {
			$raw = trim( (string) $value );
			if ( '' === $raw ) {
				return 'expected a colour, not an empty value';
			}
			if ( function_exists( 'wi_sc_paint_clean_value' ) ) {
				return ( '' !== wi_sc_paint_clean_value( $raw ) ) ? true : 'expected a hex value like "#3a2c00", an rgb()/hsl() value, a CSS colour name, or "transparent"/"inherit"';
			}
			if ( in_array( strtolower( $raw ), array( 'transparent', 'inherit', 'default' ), true ) ) {
				return true;
			}
			return ( null !== sanitize_hex_color( $raw ) ) ? true : 'expected a hex value like "#3a2c00"';
		}
		if ( 'email' === $rule ) {
			$email = sanitize_email( trim( (string) $value ) );
			return ( '' !== $email && is_email( $email ) ) ? true : 'expected an email address like "name@example.com"';
		}
		if ( 'date_ymd' === $rule ) {
			$raw = trim( (string) $value );
			if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) ) {
				return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
					? true
					: 'expected a real calendar date as YYYY-MM-DD, e.g. "2026-09-30"';
			}
			// A spelled-out date ("8. September 2026") is a value the create path already parses;
			// keep it working. Everything else is refused with the expected shape.
			$info = self::parse_start_date_expression( $raw );
			if ( is_array( $info ) && 'ok' === $info['status'] ) {
				return true;
			}
			return 'expected a date as YYYY-MM-DD (e.g. "2026-09-30") or a spelled-out date like "8. September 2026"';
		}
		if ( 'clock_time' === $rule ) {
			$info = self::parse_start_time_expression( $value );
			if ( is_array( $info ) && in_array( $info['status'], array( 'ok', 'ambiguous' ), true ) ) {
				return true;
			}
			return 'expected a clock time like "15:30", "3pm" or "12 Uhr"';
		}
		if ( 'timezone' === $rule ) {
			return ( '' !== self::sanitize_agent_timezone_arg( $value ) ) ? true : 'expected a valid timezone like "Europe/Berlin"';
		}
		if ( 'language' === $rule ) {
			return ( '' !== self::sanitize_agent_language_arg( $value ) ) ? true : 'expected a language like "de", "es_ES" or "Spanish"';
		}
		if ( 'php_date_format' === $rule ) {
			return ( '' !== self::sanitize_php_date_format( $value ) ) ? true : 'expected a PHP date/time format like "D, j. F Y"';
		}
		if ( 'duration' === $rule ) {
			return ( self::sanitize_agent_duration_arg( $value ) > 0 ) ? true : 'expected a length in minutes (1-1440), e.g. 60 or "90 Minuten"';
		}
		if ( 'block_path' === $rule ) {
			return preg_match( '/^\d+(\.\d+)*$/', trim( (string) $value ) ) ? true : 'expected a block path like "4.0.0.1"';
		}
		if ( 'token' === $rule ) {
			$raw = trim( (string) $value );
			if ( '' === $raw ) {
				return true;
			}
			// 4000, not 500: a 100ms management token is a JWT and comfortably longer than 500
			// chars (Prüfer 2026-09-13). The bound still stops a megabyte payload.
			if ( strlen( $raw ) > 4000 || preg_match( '/[\s<>]/', $raw ) || preg_match( '/[\x00-\x1F]/', $raw ) ) {
				return 'expected a single token without spaces or angle brackets';
			}
			return true;
		}
		if ( 'field_token' === $rule ) {
			$raw = trim( (string) $value );
			if ( '' === $raw ) {
				return true;
			}
			return preg_match( '/^[A-Za-z0-9_.\-]+$/', $raw ) ? true : 'expected a field name (letters, digits, dot, dash, underscore) like "EMAIL"';
		}
		if ( 'subdomain' === $rule ) {
			$raw = trim( (string) $value );
			if ( preg_match( '/^[A-Za-z0-9][A-Za-z0-9.\-]*\.[A-Za-z]{2,}$/', $raw ) ) {
				return true;
			}
			return 'expected a host like "2-conferencing.app.100ms.live"';
		}
		if ( 'id_or_created' === $rule ) {
			$raw = (string) $value;
			if ( '$created' === $raw || ( is_numeric( $raw ) && (int) $raw >= 1 ) ) {
				return true;
			}
			return 'expected a campaign id or the string "$created"';
		}
		if ( 'free_channel' === $rule ) {
			$raw       = trim( (string) $value );
			$candidate = strtolower( $raw );
			if ( in_array( $candidate, explode( '|', 'list|personal|facebook|whatsapp|instagram|linkedin|telegram|youtube' ), true ) ) {
				return true;
			}
			// A short custom channel name (short links allow one) — words and spaces, no punctuation
			// that would break the UTM/short-link path.
			return ( preg_match( '/^[A-Za-z0-9_.\- ]+$/', $raw ) && strlen( $raw ) <= 40 )
				? true
				: 'expected a channel key (list, whatsapp, …) or a short custom channel name';
		}
		if ( 'reminder_frame' === $rule ) {
			$candidate = strtolower( trim( (string) $value ) );
			return in_array( $candidate, array( 'factory', 'all_before', 'all_after', 'mixed_4_1' ), true )
				? true
				: 'expected one of: factory, all_before, all_after, mixed_4_1';
		}
		return true;
	}

	/**
	 * A human range clause for the int rule text.
	 *
	 * @param int      $min Minimum.
	 * @param int|null $max Maximum, or null for open.
	 * @return string
	 */
	private static function int_range_text( $min, $max ) {
		return ( null === $max ) ? ' >= ' . $min : sprintf( ' between %d and %d', $min, $max );
	}

	/**
	 * Strip {EMAIL}/{FIRSTNAME}-style merge tokens before testing a URL, so a legitimate prefill
	 * link never fails the shape check (the same tokens sanitize_cta_button_url() protects).
	 *
	 * @param string $raw Raw URL.
	 * @return string
	 */
	private static function strip_url_merge_tokens( $raw ) {
		return (string) preg_replace( '/\{[A-Z0-9_]+\}/i', '', trim( $raw ) );
	}

	/**
	 * Validate a nested group argument. Tier2/Tier3 maps go to their own sanitizers (the single
	 * source of the per-field type rules); the kernel's own raw groups get the checks the inventory
	 * says are missing (CTA bodies, media frames, invite kinds). Everything else (schedule,
	 * schedule_settings, video_settings, commerce, mail_edits, webhook conditions) is already
	 * refused field-by-field by its own apply path inside the callback, so it is deliberately left
	 * to that path rather than judged twice.
	 *
	 * @param string $arg         Argument name.
	 * @param array  $value       Provided map/list.
	 * @param int    $campaign_id Campaign the call is about (0 when unknown).
	 * @return true|string
	 */
	private static function validate_nested_arg( $arg, $value, $campaign_id ) {
		if ( class_exists( 'WI_Tier2_Settings' ) && WI_Tier2_Settings::is_arg( $arg ) ) {
			// #ty-felder / Pruefer-Fund 2026-09-20: the MERGED spec (tier2_merged_arg_spec) publishes
			// the kernel-side extras (20 thank-you fields on ty_settings, replay_closed on
			// replay_settings) and apply_tier2_group_extras() WRITES them — it strips them before the
			// registry writer runs precisely so the group is never refused. The gate alone did not
			// know them: WI_Tier2_Settings::validate_map() only permits its own registry keys, so a
			// client following the published schema got "expected only these fields: …" (invalid_value)
			// for a field the writer accepts and stores. Judge the extras here with the SAME rules the
			// writer's sanitizer uses (tier2_group_extras() rules), then hand the REST of the map to
			// the registry — one truth, no second vocabulary, and never stricter than the writer.
			$extras = self::tier2_group_extras();
			if ( isset( $extras[ $arg ] ) && is_array( $value ) ) {
				$extra_keys = array_keys( $extras[ $arg ] );
				foreach ( $extra_keys as $extra_key ) {
					if ( ! array_key_exists( $extra_key, $value ) ) {
						continue;
					}
					$expected = self::validate_value( $extras[ $arg ][ $extra_key ]['rule'], $value[ $extra_key ] );
					if ( true !== $expected ) {
						return $extra_key . ': ' . $expected;
					}
				}
				$value = array_diff_key( $value, array_flip( $extra_keys ) );
			}
			return WI_Tier2_Settings::validate_map( $arg, $value, $campaign_id );
		}
		if ( class_exists( 'WI_Tier3_Settings' ) && WI_Tier3_Settings::is_arg( $arg ) ) {
			return WI_Tier3_Settings::validate_map( $arg, $value, $campaign_id );
		}
		if ( in_array( $arg, array( 'media', 'reg_media', 'ty_media' ), true ) ) {
			return ( array() !== self::sanitize_media_frame( $value ) )
				? true
				: 'expected an object like {type:"mp4"|"attachment"|"youtube"|"external"|"image", url|attachment_id}';
		}
		if ( 'room_media' === $arg ) {
			$frame = self::sanitize_room_media_frame( $value );
			if ( isset( $frame['__reject'] ) ) {
				return 'expected a self-hosted MP4 ({type:"mp4", url} or {type:"attachment", attachment_id}) — an embed is refused in the room';
			}
			return ( array() !== $frame )
				? true
				: 'expected a self-hosted MP4 ({type:"mp4", url} or {type:"attachment", attachment_id})';
		}
		if ( 'cta' === $arg ) {
			return self::validate_nested_cta( $value );
		}
		if ( 'cta_settings' === $arg ) {
			return self::validate_nested_cta_settings( $value );
		}
		if ( 'kinds' === $arg ) {
			return self::validate_nested_kinds( $value );
		}
		if ( 'sources' === $arg ) {
			return self::validate_nested_sources( $value );
		}
		return true;
	}

	/**
	 * The wi_create_short_link "sources" list: a list of maps {channel, label?, word?, count?}.
	 *
	 * Each entry must be a map with only these keys; channel goes through the same lenient
	 * free_channel rule as the single-link path (a junk channel must never block creating the
	 * other links), label/word are short text, count an int 1-10.
	 *
	 * @param array $value Provided list of sources.
	 * @return true|string
	 */
	private static function validate_nested_sources( $value ) {
		if ( ! is_array( $value ) ) {
			return 'expected a list of sources';
		}
		$allowed = array( 'channel', 'label', 'word', 'code', 'count', 'fields', 'utm_source', 'utm_medium', 'utm_term', 'utm_content' );
		foreach ( $value as $src ) {
			if ( ! is_array( $src ) ) {
				return 'expected each source to be an object like {channel, label?, word?, code?, count?, fields?}';
			}
			$unknown = array_values( array_diff( array_keys( $src ), $allowed ) );
			if ( ! empty( $unknown ) ) {
				return 'expected only these source fields: ' . implode( ', ', $allowed );
			}
			// #wi_field: optional form-field values this source's link carries. Must be a flat
			// map of scalars (query params); the create path validates each key/value itself.
			if ( isset( $src['fields'] ) ) {
				if ( ! is_array( $src['fields'] ) ) {
					return 'fields: expected an object of {param: value}';
				}
				foreach ( $src['fields'] as $wi_vs_fv ) {
					if ( ! is_scalar( $wi_vs_fv ) ) {
						return 'fields: every field value must be plain text';
					}
				}
			}
			if ( isset( $src['channel'] ) && '' !== (string) $src['channel'] ) {
				$check = self::validate_value( 'free_channel', $src['channel'] );
				if ( true !== $check ) {
					return 'channel: ' . (string) $check;
				}
			}
			if ( isset( $src['label'] ) && strlen( (string) $src['label'] ) > 255 ) {
				return 'label: expected at most 255 characters';
			}
			if ( isset( $src['word'] ) && strlen( (string) $src['word'] ) > 20 ) {
				return 'word: expected at most 20 characters';
			}
			if ( isset( $src['code'] ) && strlen( (string) $src['code'] ) > 64 ) {
				return 'code: expected at most 64 characters';
			}
			foreach ( array( 'utm_source', 'utm_medium', 'utm_term', 'utm_content' ) as $wi_vs_utm ) {
				if ( isset( $src[ $wi_vs_utm ] ) && strlen( (string) $src[ $wi_vs_utm ] ) > 255 ) {
					return $wi_vs_utm . ': expected at most 255 characters';
				}
			}
			if ( isset( $src['count'] ) && '' !== (string) $src['count'] ) {
				$check = self::validate_value( 'int:1:10', $src['count'] );
				if ( true !== $check ) {
					return 'count: ' . (string) $check;
				}
			}
		}
		return true;
	}

	/**
	 * The kernel's own live-room CTA map (the "cta" arg). Same key vocabulary as apply_live_cta(),
	 * with the value shapes the console itself uses.
	 *
	 * @param array $value CTA map.
	 * @return true|string
	 */
	private static function validate_nested_cta( $value ) {
		$allowed = array( 'slot', 'delete', 'copy_from', 'on', 'position', 'tab_text', 'response', 'content', 'button_text', 'button_url', 'button_color', 'iframe', 'width', 'bg_transparency', 'alignment' );
		$unknown = array_values( array_diff( array_keys( $value ), $allowed ) );
		if ( ! empty( $unknown ) ) {
			return 'expected only these fields: ' . implode( ', ', $allowed );
		}
		$checks = array(
			'slot'            => 'int:0:*',
			'copy_from'       => 'int:0:*',
			'bg_transparency' => 'int:0:100',
			'on'              => 'bool',
			'delete'          => 'bool',
			'iframe'          => 'bool',
			'position'        => 'enum:overlay|outer',
			'alignment'       => 'enum:flex-start|center|flex-end|left|right',
			'button_url'      => 'cta_url',
			'button_color'    => 'color',
			'response'        => 'safe_html:20000',
			'content'         => 'safe_html:20000',
			'tab_text'        => 'text:200',
			'button_text'     => 'text:200',
			'width'           => 'text:20',
		);
		foreach ( $checks as $field => $rule ) {
			if ( ! array_key_exists( $field, $value ) ) {
				continue;
			}
			$expected = self::validate_value( $rule, $value[ $field ] );
			if ( true !== $expected ) {
				return $field . ': ' . $expected;
			}
		}
		return true;
	}

	/**
	 * The evergreen CTA map ("cta_settings"). Main fields are judged by the SAME
	 * sanitize_cta_setting_value() the writer uses; the rich fields get the extra
	 * script/style/handler check. Every "additional" row carries the same fields and goes
	 * through the same checks, so script/style/on* cannot enter through that path either.
	 * Only slot existence stays with the writer (it needs the campaign's current list).
	 *
	 * @param array $value cta_settings map.
	 * @return true|string
	 */
	private static function validate_nested_cta_settings( $value ) {
		$allowed = array_merge( self::cta_settings_main_keys(), array( 'additional' ) );
		$unknown = array_values( array_diff( array_keys( $value ), $allowed ) );
		if ( ! empty( $unknown ) ) {
			return 'expected only these fields: ' . implode( ', ', $allowed );
		}
		$main = self::validate_cta_settings_fields( $value );
		if ( true !== $main ) {
			return $main;
		}
		if ( ! array_key_exists( 'additional', $value ) ) {
			return true;
		}
		if ( ! is_array( $value['additional'] ) ) {
			return 'additional: expected a list of CTA row operations';
		}
		// The additional rows were never validated (Prüfer 2026-09-13): a <script>/<style>/on*
		// in additional[].auto_action_copy could slip past the top-level check. They carry the
		// SAME fields as the Main CTA plus slot/copy_from/delete → run the same validator.
		$row_allowed = array_merge( array( 'slot', 'copy_from', 'delete' ), self::cta_settings_main_keys() );
		$position    = 0;
		foreach ( $value['additional'] as $entry ) {
			$position++;
			if ( ! is_array( $entry ) ) {
				return 'additional[' . $position . ']: expected an object';
			}
			$bad = array_values( array_diff( array_keys( $entry ), $row_allowed ) );
			if ( ! empty( $bad ) ) {
				return 'additional[' . $position . ']: expected only these fields: ' . implode( ', ', $row_allowed );
			}
			if ( array_key_exists( 'slot', $entry ) && ( ! is_numeric( $entry['slot'] ) || (int) $entry['slot'] < 1 ) ) {
				return 'additional[' . $position . '].slot: expected an integer >= 1';
			}
			if ( array_key_exists( 'copy_from', $entry ) && ( ! is_numeric( $entry['copy_from'] ) || (int) $entry['copy_from'] < 0 ) ) {
				return 'additional[' . $position . '].copy_from: expected an integer >= 0 (0 = the Main CTA)';
			}
			$row = self::validate_cta_settings_fields( $entry );
			if ( true !== $row ) {
				return 'additional[' . $position . ']: ' . $row;
			}
		}
		return true;
	}

	/**
	 * The value checks for one cta_settings map (the Main CTA or an additional row): the two rich
	 * fields get the script/style/handler guard, every other main field goes through the SAME
	 * sanitize_cta_setting_value() the writer uses.
	 *
	 * @param array $value cta_settings map (or one additional row).
	 * @return true|string
	 */
	private static function validate_cta_settings_fields( $value ) {
		foreach ( array( 'auto_action_copy', 'cta_iframe_sc' ) as $rich ) {
			if ( ! array_key_exists( $rich, $value ) ) {
				continue;
			}
			$expected = self::validate_value( 'safe_html:20000', $value[ $rich ] );
			if ( true !== $expected ) {
				return $rich . ': ' . $expected;
			}
		}
		foreach ( self::cta_settings_main_keys() as $key ) {
			if ( ! array_key_exists( $key, $value ) ) {
				continue;
			}
			$res = self::sanitize_cta_setting_value( $key, $value[ $key ] );
			if ( empty( $res['ok'] ) ) {
				return $key . ': expected ' . $res['expected'];
			}
		}
		return true;
	}

	/**
	 * The invitation-text "kinds" keys, derived from the store's own registry so a filtered/added
	 * kind can never be refused by the gate (Hinweis 4, Pruefer 2026-09-20). Preferred source is
	 * wi_invite_texts_kinds() (it already falls back to wi_launch_kit_invitation_kinds()); the
	 * plain array is the last resort, identical to wi_launch_kit_invitation_kinds()'s own default.
	 *
	 * @return string[]
	 */
	private static function invitation_kind_keys() {
		foreach ( array( 'wi_invite_texts_kinds', 'wi_launch_kit_invitation_kinds' ) as $fn ) {
			if ( ! function_exists( $fn ) ) {
				continue;
			}
			$kinds = $fn();
			if ( is_array( $kinds ) && ! empty( $kinds ) ) {
				return array_values( array_map( 'strval', array_keys( $kinds ) ) );
			}
		}
		return array( 'announcement', 'curiosity', 'last_call', 'missed_it' );
	}

	/**
	 * The invitation-text map ("kinds") of wi_write_invite_texts: the known kinds (derived from
	 * wi_invite_texts_kinds()/wi_launch_kit_invitation_kinds(), never hardcoded — Hinweis 4), each
	 * {subject, body} — plain text in the store (wi_invite_texts_sanitize_kinds uses
	 * sanitize_textarea_field), never raw HTML.
	 *
	 * @param array $value kinds map.
	 * @return true|string
	 */
	private static function validate_nested_kinds( $value ) {
		$allowed = self::invitation_kind_keys();
		$unknown = array_values( array_diff( array_keys( $value ), $allowed ) );
		if ( ! empty( $unknown ) ) {
			return 'expected only these kinds: ' . implode( ', ', $allowed );
		}
		foreach ( $value as $kind => $row ) {
			if ( ! is_array( $row ) ) {
				return $kind . ': expected an object {subject, body}';
			}
			foreach ( array_keys( $row ) as $rk ) {
				if ( ! in_array( (string) $rk, array( 'subject', 'body' ), true ) ) {
					return $kind . ': expected only subject and body';
				}
			}
			if ( array_key_exists( 'subject', $row ) ) {
				$expected = self::validate_value( 'text:500', $row['subject'] );
				if ( true !== $expected ) {
					return $kind . '.subject: ' . $expected;
				}
			}
			if ( array_key_exists( 'body', $row ) ) {
				$expected = self::validate_value( 'textarea:20000', $row['body'] );
				if ( true !== $expected ) {
					return $kind . '.body: ' . $expected;
				}
			}
		}
		return true;
	}

	/**
	 * Refuse a call AND write down that it was refused (#A1347).
	 *
	 * Measured on staging while building the failure ring: invoke() turns away an unknown tool, a
	 * denied scope and a made-up argument name with a plain `return self::error(...)` BEFORE the
	 * audit line at the end of the method — so those refusals left no trace whatsoever. A real
	 * refused build ("No capability exists yet for: webinar_hms_token") produced an empty audit
	 * book, which is the one case where the reason matters most. Failures that came through the
	 * plan applier were recorded (apply_plan carries its own error), which is why this hole was
	 * invisible until now. The permission refusal above is deliberately NOT routed through here:
	 * any logged-in non-admin could trigger it repeatedly and each one would cost an option write.
	 *
	 * @param string $name    Tool name.
	 * @param string $message Error text (technical, for the audit trail and the caller).
	 * @param string $code    Machine code.
	 * @return array Error result, unchanged in shape from error().
	 */
	private static function refuse( $name, $message, $code = 'error' ) {
		self::record_audit(
			'invoke_refused:' . sanitize_key( (string) $name ),
			array(
				'ok'     => false,
				'code'   => (string) $code,
				'reason' => (string) $message,
			)
		);
		return self::error( $message, $code );
	}
}

/* -----------------------------------------------------------------------------------------
 * The console's ONE read-only question (Tobias 2026-10-14)
 *
 * An ANSWER, not a write: "which CTA may I overwrite?" (#CTA-frage). It lives here because this
 * file is loaded on every admin-ajax request (the agent stack) — and because it reads the SAME
 * kernel methods the write path uses, so the panel can never show a list the writer would not
 * accept. (The other console question — "which version does the shop run?" (#Fix14) — is already
 * answered by wi_bridge_shop_box_line(), read at render time; ONE rule, not two.)
 *
 * The door is the console's own (wi_woo_cta_coupon_ajax_guard() in inc/wi-woo-cta-coupon.php):
 * manage_options + the one-time key the panel prints.
 * -------------------------------------------------------------------------------------- */

if ( ! function_exists( 'wi_woo_cta_panel_ajax_guard' ) ) {
	/**
	 * Allow only an admin who carried the console's one-time key — the same gate the panel's
	 * build call goes through (wi_woo_cta_coupon_ajax_guard()).
	 *
	 * @return void
	 */
	function wi_woo_cta_panel_ajax_guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden' ), 403 );
		}
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'webinarignition_ajax_nonce' ) ) {
			wp_send_json_error( array( 'message' => 'Invalid security token' ), 403 );
		}
	}
}

if ( ! function_exists( 'wi_woo_cta_panel_ajax_choices' ) ) {
	/**
	 * AJAX: the CTA list the console asks with (#CTA-frage) — read from the campaign, never from
	 * the browser. Answered in the shape commerce_cta_choices() returns.
	 *
	 * @return void
	 */
	function wi_woo_cta_panel_ajax_choices() {
		wi_woo_cta_panel_ajax_guard();
		$campaign_id = isset( $_POST['campaign_id'] ) ? absint( wp_unslash( (string) $_POST['campaign_id'] ) ) : 0;
		$webinar     = ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) && method_exists( 'WebinarignitionManager', 'webinarignition_get_webinar_data' ) )
			? WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id )
			: null;
		if ( ! class_exists( 'WI_Capability_Kernel' ) || ! method_exists( 'WI_Capability_Kernel', 'commerce_cta_choices' ) ) {
			wp_send_json_error( array( 'message' => 'Not available in this build.' ), 501 );
		}
		wp_send_json_success( WI_Capability_Kernel::commerce_cta_choices( $webinar ) );
	}
}

// The callback is resolved at REQUEST time, long after the class exists: this file is loaded
// before the class declaration on purpose (Freemius' deploy preprocessor cannot chew one file
// above ~1.15 MB — see the file header), so nothing may be instantiated here.
add_action( 'wp_ajax_wi_woo_cta_panel_choices', 'wi_woo_cta_panel_ajax_choices' );
