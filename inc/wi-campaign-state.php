<?php
/**
 * Campaign state for participants.
 *
 * One place decides what a visitor sees: upcoming (countdown), live, replay,
 * too late, closed. The grid card, the registration page and the webinar room
 * read the same values, so they can never tell two different stories.
 *
 * Two rules carry the whole module (Tobias 2026-11-12):
 *
 * 1. The grace period never locks out a faithful participant. Whoever signed up
 *    before the cutoff keeps his seat, however late he opens the room. "Too
 *    late" only means "a NEW registration is no longer possible", therefore the
 *    lead is part of the arithmetic and not only the clock.
 * 2. A replay exists only while the campaign has a replay video and the replay
 *    window is open. Without video, or after the closing date, the campaign is
 *    closed, not "replay".
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/* -------------------------------------------------------------------------
 * Texts. They live in inc/ on purpose: the POT run reads inc/ and does not
 * read vendor/, so a string printed from vendor/ can never be translated.
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_campaign_text_starts_in' ) ) {
	/**
	 * Countdown label before the start (grid card, registration page).
	 *
	 * @return string
	 */
	function wi_campaign_text_starts_in() {
		return _x( 'starts in', 'user_journey', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_text_started' ) ) {
	/**
	 * Shown in place of the countdown once the start has passed.
	 *
	 * @return string
	 */
	function wi_campaign_text_started() {
		return _x( 'started', 'user_journey', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_text_date_open' ) ) {
	/**
	 * Evergreen card: the visitor picks a date after signing up.
	 *
	 * @return string
	 */
	function wi_campaign_text_date_open() {
		return _x( 'Date to be chosen', 'user_journey', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_text_no_dates' ) ) {
	/**
	 * Shown instead of an empty grid when no card is left to show.
	 *
	 * @return string
	 */
	function wi_campaign_text_no_dates() {
		return _x( 'No dates are online right now.', 'empty webinar grid', 'webinar-ignition' );
	}
}

/* -------------------------------------------------------------------------
 * State and cutoff.
 * ---------------------------------------------------------------------- */

if ( ! function_exists( 'wi_campaign_late_cutoff' ) ) {
	/**
	 * Unix timestamp after which a NEW registration is no longer possible.
	 *
	 * Mirrors the host setting exactly: late lockout must be on, the campaign
	 * must be set to "show" the lockout, and the grace period must be above
	 * zero. Returns 0 when there is no cutoff at all.
	 *
	 * @param object      $webinar_data Campaign row.
	 * @param object|null $lead         Lead row, needed for evergreen slots.
	 * @return int Unix seconds UTC, 0 for "no cutoff".
	 */
	function wi_campaign_late_cutoff( $webinar_data, $lead = null ) {
		if ( ! is_object( $webinar_data ) ) {
			return 0;
		}
		if ( ! class_exists( 'WebinarignitionPowerups' ) ) {
			return 0;
		}
		if ( ! WebinarignitionPowerups::webinarignition_is_too_late_lockout_enabled( $webinar_data ) ) {
			return 0;
		}
		if ( empty( $webinar_data->too_late_lockout ) || 'show' !== trim( (string) $webinar_data->too_late_lockout ) ) {
			return 0;
		}
		$grace_minutes = isset( $webinar_data->too_late_lockout_minutes ) ? absint( $webinar_data->too_late_lockout_minutes ) : 0;
		if ( $grace_minutes < 1 ) {
			return 0;
		}
		$anchor = function_exists( 'webinarignition_wi_event_countdown_anchor' )
			? webinarignition_wi_event_countdown_anchor( $webinar_data, $lead )
			: null;
		if ( empty( $anchor['target'] ) ) {
			return 0;
		}
		return (int) $anchor['target'] + ( $grace_minutes * MINUTE_IN_SECONDS );
	}
}

if ( ! function_exists( 'wi_campaign_lead_registered_in_time' ) ) {
	/**
	 * Did this participant sign up before the cutoff?
	 *
	 * The lead table stores `created` as current_time('mysql'), which is the
	 * SITE timezone, not UTC (inc/wi-schema-registry.php:91, written in
	 * inc/class.WebinarignitionAjax.php:342). Parsing it with wp_timezone()
	 * keeps the comparison against the UTC cutoff correct through DST.
	 *
	 * A lead we cannot date is treated as "in time": locking out a faithful
	 * participant is worse than letting one latecomer in.
	 *
	 * @param object|null $lead   Lead row.
	 * @param int         $cutoff Unix seconds UTC.
	 * @return bool
	 */
	function wi_campaign_lead_registered_in_time( $lead, $cutoff ) {
		if ( ! is_object( $lead ) ) {
			return false;
		}
		$created = isset( $lead->created ) ? trim( (string) $lead->created ) : '';
		if ( '' === $created ) {
			// A lead without a date is a broken row, not a latecomer: participant
			// first, so he keeps the seat he demonstrably has.
			return true;
		}
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		foreach ( array( 'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d' ) as $format ) {
			$dt = DateTimeImmutable::createFromFormat( $format, $created, $tz );
			if ( $dt instanceof DateTimeImmutable ) {
				if ( $cutoff < 1 ) {
					return true;
				}
				return $dt->getTimestamp() <= $cutoff;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_campaign_replay_window_end' ) ) {
	/**
	 * When the replay of a live campaign closes, 0 when no close date is set.
	 *
	 * The host fills replay_cd_date (stored as MM-DD-YYYY) and replay_cd_time
	 * (24h HH:MM), both in the campaign timezone (inc/wi-tier2-settings.php).
	 *
	 * @param object $webinar_data Campaign row.
	 * @return int Unix seconds UTC, 0 for "no end date".
	 */
	function wi_campaign_replay_window_end( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return 0;
		}
		$date = isset( $webinar_data->replay_cd_date ) ? trim( (string) $webinar_data->replay_cd_date ) : '';
		if ( '' === $date ) {
			return 0;
		}
		$time = isset( $webinar_data->replay_cd_time ) ? trim( (string) $webinar_data->replay_cd_time ) : '';
		if ( '' === $time ) {
			$time = '23:59';
		}
		$tz_name = ! empty( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : wp_timezone_string();
		try {
			$tz = new DateTimeZone( $tz_name );
		} catch ( Exception $e ) {
			$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
		}

		$stamp = 0;
		foreach ( array( '!m-d-Y H:i', '!m-d-Y h:i A', '!d-m-Y H:i', '!Y-m-d H:i', '!m/d/Y H:i' ) as $format ) {
			$dt = DateTimeImmutable::createFromFormat( $format, $date . ' ' . $time, $tz );
			if ( $dt instanceof DateTimeImmutable && $dt->format( 'Y' ) > 2000 ) {
				$stamp = (int) $dt->getTimestamp();
				break;
			}
		}

		/**
		 * Replay close moment for a live campaign.
		 *
		 * @param int    $stamp        Unix seconds UTC, 0 for "no end date".
		 * @param object $webinar_data Campaign row.
		 */
		return (int) apply_filters( 'wi_campaign_replay_window_end', $stamp, $webinar_data );
	}
}

if ( ! function_exists( 'wi_campaign_has_replay' ) ) {
	/**
	 * Is there a replay to watch at all?
	 *
	 * @param object $webinar_data Campaign row.
	 * @return bool
	 */
	function wi_campaign_has_replay( $webinar_data ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}
		if ( function_exists( 'wi_room_replay_has_video' ) ) {
			return (bool) wi_room_replay_has_video( $webinar_data );
		}
		return '' !== trim( (string) ( isset( $webinar_data->replay_video ) ? $webinar_data->replay_video : '' ) );
	}
}

if ( ! function_exists( 'wi_campaign_state' ) ) {
	/**
	 * What state this campaign is in for this participant.
	 *
	 * @param object      $webinar_data Campaign row.
	 * @param object|null $lead         Lead row of the visitor, when he has one.
	 * @return array{state:string,base:string,cutoff:int,ended:bool,is_live:bool,replay_end:int,registered:bool}
	 *         state: countdown|live|replay|too_late|closed|evergreen|''
	 *         ended: true for "too late" and "closed" (a new seat is impossible)
	 */
	function wi_campaign_state( $webinar_data, $lead = null ) {
		$empty = array(
			'state'      => '',
			'base'       => '',
			'cutoff'     => 0,
			'ended'      => false,
			'is_live'    => false,
			'replay_end' => 0,
			'registered' => false,
		);
		if ( ! is_object( $webinar_data ) ) {
			return $empty;
		}

		// Evergreen campaigns have no single start and no late lockout: their
		// state comes from the lead, not from this module.
		if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
			return array(
				'state'      => 'evergreen',
				'base'       => 'evergreen',
				'cutoff'     => 0,
				'ended'      => false,
				'is_live'    => false,
				'replay_end' => 0,
				'registered' => false,
			);
		}

		$switch = isset( $webinar_data->webinar_switch ) ? trim( (string) $webinar_data->webinar_switch ) : '';
		$base   = in_array( $switch, array( 'live', 'replay', 'closed', 'countdown' ), true ) ? $switch : 'countdown';
		$state  = $base;

		$cutoff     = wi_campaign_late_cutoff( $webinar_data, $lead );
		$is_late    = ( $cutoff > 0 && time() > $cutoff );
		$registered = wi_campaign_lead_registered_in_time( $lead, $cutoff );
		$replay_end = wi_campaign_replay_window_end( $webinar_data );

		// The host switch wins for live, replay and closed. "Too late" only
		// replaces "coming soon", and only for someone who has no seat: a
		// participant who signed up in time keeps his.
		if ( 'countdown' === $state && $is_late && ! $registered ) {
			$state = 'too_late';
		}

		// A replay without a video, or after its closing date, is not a replay.
		if ( 'replay' === $state ) {
			if ( ! wi_campaign_has_replay( $webinar_data ) ) {
				$state = 'closed';
			} elseif ( $replay_end > 0 && time() >= $replay_end ) {
				$state = 'closed';
			}
		}

		return array(
			'state'      => $state,
			'base'       => $base,
			'cutoff'     => $cutoff,
			'ended'      => in_array( $state, array( 'too_late', 'closed' ), true ),
			'is_live'    => true,
			'replay_end' => $replay_end,
			'registered' => $registered,
		);
	}
}

if ( ! function_exists( 'wi_campaign_is_host_preview' ) ) {
	/**
	 * May this visitor see cards that participants no longer get?
	 *
	 * Host and editors must never wonder why a webinar is missing from the
	 * grid, so they see every card, dimmed and labelled.
	 *
	 * @return bool
	 */
	function wi_campaign_is_host_preview() {
		return function_exists( 'current_user_can' ) && current_user_can( 'edit_posts' );
	}
}

if ( ! function_exists( 'wi_campaign_state_label' ) ) {
	/**
	 * Participant-facing label for a state. Reuses existing msgids where one
	 * exists, so nothing new has to be translated for the common cases.
	 *
	 * @param string $state State from wi_campaign_state().
	 * @return string
	 */
	function wi_campaign_state_label( $state ) {
		switch ( $state ) {
			case 'live':
				return __( 'Currently live', 'webinar-ignition' );
			case 'replay':
				return __( 'Replay', 'webinar-ignition' );
			case 'too_late':
				return _x( 'Too late', 'campaign state', 'webinar-ignition' );
			case 'ended':
				return _x( 'Ended', 'campaign state', 'webinar-ignition' );
			case 'closed':
				return __( 'Closed', 'webinar-ignition' );
			case 'countdown':
			default:
				return __( 'Coming soon', 'webinar-ignition' );
		}
	}
}

if ( ! function_exists( 'wi_campaign_next_webinars_label' ) ) {
	/**
	 * The way forward: the list of further webinars.
	 *
	 * @return string
	 */
	function wi_campaign_next_webinars_label() {
		return _x( 'Next webinars', 'link to the webinar overview', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_over_text' ) ) {
	/**
	 * Line above the way forward when the webinar is over for this visitor.
	 *
	 * @return string
	 */
	function wi_campaign_over_text() {
		return _x( 'This webinar is over.', 'campaign state', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_hidden_hint' ) ) {
	/**
	 * Host-only hint on a card that participants do not see.
	 *
	 * @return string
	 */
	function wi_campaign_hidden_hint() {
		return _x( 'Hidden for visitors', 'admin hint on a webinar card', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_late_redirect' ) ) {
	/**
	 * Where a visitor goes when the seat is gone, and after how many seconds.
	 *
	 * Target is the published webinar overview page the plugin creates itself
	 * (wi_grid_page_id), otherwise the site home. Never invents a destination.
	 *
	 * @return array{url:string,seconds:int,is_overview:bool}
	 */
	function wi_campaign_late_redirect() {
		$target = function_exists( 'wi_draft_visitor_overview_url' )
			? wi_draft_visitor_overview_url()
			: array( 'url' => home_url( '/' ), 'is_overview' => false );

		/**
		 * Seconds before the visitor is taken to the next dates.
		 *
		 * @param int   $seconds Default 10.
		 * @param array $target  Redirect target from wi_draft_visitor_overview_url().
		 */
		$seconds = (int) apply_filters( 'wi_campaign_late_redirect_seconds', 10, $target );
		if ( $seconds < 3 ) {
			$seconds = 3;
		}

		return array(
			'url'         => (string) $target['url'],
			'seconds'     => $seconds,
			'is_overview' => ! empty( $target['is_overview'] ),
		);
	}
}

if ( ! function_exists( 'wi_campaign_state_notice_html' ) ) {
	/**
	 * The one notice a visitor sees when the webinar is over for him.
	 *
	 * Status line, the host note if he wrote one, and the way forward with a
	 * visible counter inside the button ("Closed · 10 s"). A meta refresh
	 * covers visitors without JavaScript.
	 *
	 * @param string $state too_late|closed.
	 * @param string $note  Optional host note (his own closed message).
	 * @param bool   $echo  True to print, false to return.
	 * @return string
	 */
	function wi_campaign_state_notice_html( $state = 'closed', $note = '', $echo = false ) {
		$state = in_array( $state, array( 'too_late', 'closed' ), true ) ? $state : 'closed';
		$note  = is_string( $note ) ? trim( wp_strip_all_tags( $note ) ) : '';

		$line   = ( 'too_late' === $state ) ? wi_campaign_over_text() : wi_campaign_state_label( 'closed' );
		$label  = wi_campaign_next_webinars_label();
		$target = wi_campaign_late_redirect();
		$aria   = $line . ' · ' . $label;

		$html  = '<div class="wi-campaign-state wi-campaign-state--' . esc_attr( $state ) . '" data-wi-state="' . esc_attr( $state ) . '" style="margin:0 auto 14px;padding:14px 16px;max-width:34rem;text-align:center;border:1px solid rgba(249,105,53,.35);border-radius:12px;background:rgba(249,105,53,.08);">';
		$html .= '<p class="wi-campaign-state__line" style="margin:0 0 10px;font-weight:700;font-size:1.05em;color:#c2410c;">' . esc_html( $line ) . '</p>';
		if ( '' !== $note ) {
			// The host's own closed message stays visible, the state line only leads.
			$html .= '<p class="wi-campaign-state__note" style="margin:0 0 12px;opacity:.85;">' . esc_html( $note ) . '</p>';
		}
		$html .= '<a class="wi-campaign-state__cta" href="' . esc_url( $target['url'] ) . '"'
			. ' aria-label="' . esc_attr( $aria ) . '"'
			. ' data-wi-redirect-url="' . esc_url( $target['url'] ) . '"'
			. ' data-wi-redirect-seconds="' . esc_attr( (string) $target['seconds'] ) . '"'
			. ' style="display:inline-block;padding:11px 18px;border-radius:9px;background:#f96935;color:#fff;font-weight:700;text-decoration:none;">';
		$html .= '<span class="wi-campaign-state__cta-label">' . esc_html( $label ) . '</span>';
		$html .= '<span class="wi-campaign-state__cta-count" aria-hidden="true" style="white-space:nowrap;"> · ' . esc_html( (string) $target['seconds'] ) . ' s</span>';
		$html .= '</a>';
		$html .= '<noscript><meta http-equiv="refresh" content="' . esc_attr( (string) $target['seconds'] ) . ';url=' . esc_url( $target['url'] ) . '"></noscript>';
		$html .= '</div>';

		// One tiny ticker per page: it only counts down and then navigates.
		static $wi_state_notice_script_done = false;
		if ( ! $wi_state_notice_script_done ) {
			$wi_state_notice_script_done = true;
			$html .= '<script>(function(){var n=document.querySelectorAll("[data-wi-redirect-seconds]");if(!n.length){return;}var left={},i;for(i=0;i<n.length;i++){left[i]=(parseInt(n[i].getAttribute("data-wi-redirect-seconds"),10)||0);}var x=window.setInterval(function(){var k,c;for(k=0;k<n.length;k++){left[k]--;c=n[k].querySelector(".wi-campaign-state__cta-count");if(c&&left[k]>0){c.textContent=" · "+left[k]+" s";}if(left[k]<=0){window.clearInterval(x);window.location.assign(n[k].getAttribute("data-wi-redirect-url"));return;}}},1000);}());</script>';
		}

		if ( $echo ) {
			echo $html; //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
		}
		return $html;
	}
}

if ( ! function_exists( 'wi_campaign_state_for_notice' ) ) {
	/**
	 * State of a campaign for the registration page notice.
	 *
	 * Looks up the visitor's own lead first: a participant who signed up in
	 * time must never read "too late" about his own webinar.
	 *
	 * @param object      $webinar_data Campaign row.
	 * @param object|null $lead         Known lead, looked up when empty.
	 * @return string too_late|closed|'' (empty when the seat is still possible).
	 */
	function wi_campaign_state_for_notice( $webinar_data, $lead = null ) {
		if ( ! is_object( $lead ) && function_exists( 'wi_participant_lead_for_webinar' ) ) {
			$lead = wi_participant_lead_for_webinar( $webinar_data );
		}
		$state = wi_campaign_state( $webinar_data, $lead );
		return ! empty( $state['ended'] ) ? (string) $state['state'] : '';
	}
}
