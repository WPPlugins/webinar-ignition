<?php
/**
 * WI — the WooCommerce EXAMPLE CTA that stands in every room (host and participant alike).
 *
 * Why it exists (Tobias 2026-09-29): "Dann machen wir ab jetzt in jedem Live- und
 * Evergreen-Webinar ein CTA mit WooCommerce — von der Demo-Seite. Dann kann man sich das
 * vorstellen. Und ja: nicht für die Teilnehmer, aber für den Admin." A host who has never sold
 * anything inside a webinar could not picture it, so every webinar now carries a ready-made
 * WooCommerce offer — taken from the vendor's own demo shop — and it simply STANDS in the room.
 *
 * #admin-gleich-teilnehmer (Tobias 2026-09-29): "Ich würde diese Beschränkungen aufheben und Admin
 * gleich Teilnehmer machen. … Jedem ist klar, dass das Beispiele sind und ein Affiliate-Checkout.
 * Zu viele Restriktionen." The example was host-preview-only for one day; it is not any more.
 *
 * HOUSE RULE (the whole point of this file): **the example stands in the room like an offer of
 * the host's own — EVERYONE sees it, the logged-in host exactly as the anonymous visitor, and
 * only an offer the host configured himself replaces it.** That is guaranteed STRUCTURALLY here,
 * not by a filter somebody could forget:
 *
 *   - The example is NEVER STORED. It is added to the render copy of the campaign, per request.
 *     There is no slot in the campaign option that could be edited, exported or inherited.
 *   - Every delivery path carries it through the SAME builder the participants already use
 *     (wi_build_live_ctas_payload_shared() in inc/callback.php) — so guest and host can never
 *     see two different rooms. Nothing here is written back into the campaign.
 *   - An already configured offer of the host's own silences the example (see
 *     wi_woo_cta_example_host_has_own_offer()): "was der Host selbst konfiguriert, sehen beide."
 *   - Nothing is ever overwritten, nothing is ever removed: the host's own CTA slots stay
 *     byte-identical, the example lives in its own slot id (wi_woo_cta_example_slot_id()).
 *
 * Who may see it: everyone in the room. Tobias 2026-09-29: "Ich würde diese Beschränkungen
 * aufheben und Admin gleich Teilnehmer machen." The former host-preview gate
 * (wi_woo_cta_example_is_host_preview()) is therefore NO longer a condition — it survives only
 * as the helper a preview request is still recognised by (inc/callback.php).
 *
 * Same plan, both engines:
 *   - LIVE      → wi_woo_cta_example_inject_live() adds the example to the render copy, called
 *                 from wi_build_live_ctas_payload_shared() and wi_build_live_ctas_payload()
 *                 (inc/callback.php) — the two builders every live-room request goes through.
 *   - EVERGREEN → wi_woo_cta_example_append_evergreen() appends the example row in
 *                 WebinarignitionManager::webinarignition_get_webinar_cta_by_position()
 *                 (inc/class.WebinarignitionManager.php) — the very list the renderer draws.
 *
 * Degrades silently like everything else here: no license for more than one CTA, or a host
 * offer already standing → the example simply does not appear.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_woo_cta_example_slot_id' ) ) {
	/**
	 * The live-CTA slot number the example lives in for the length of one request.
	 *
	 * High on purpose: it can never collide with a slot a host or the agent wrote (those start
	 * at 1 and grow by one), and the room's own tab sorting puts it last.
	 *
	 * @return string
	 */
	function wi_woo_cta_example_slot_id() {
		return '9999';
	}
}

if ( ! function_exists( 'wi_woo_cta_example_shop_url' ) ) {
	/**
	 * The demo shop's checkout — the one address this example points at.
	 *
	 * The vendor's own demo estate (demo.webinarignition.com, product 296 = "Course
	 * Membership", the same product the console's own copy-paste example names). Scheme and
	 * path are written out in full: this is a teaching example about ANOTHER site's shop, never
	 * something that resolves against the host's install.
	 *
	 * @return string
	 */
	function wi_woo_cta_example_shop_url() {
		return 'https://demo.webinarignition.com/checkout/?add-to-cart=296';
	}
}

if ( ! function_exists( 'wi_woo_cta_example_content' ) ) {
	/**
	 * The example offer itself — an embedded WooCommerce checkout, exactly the shape the
	 * console's own "External services examples" block hands out.
	 *
	 * `[advanced_iframe]` is the house form for an embeddable checkout; without the Advanced
	 * iFrame plugin the plugin's own native fallback turns the same shortcode into a real
	 * iframe (webinarignition_cta_native_iframe_fallback_html()), so the example renders either
	 * way and never lands in front of a participant as raw shortcode text.
	 *
	 * Filterable so a site can point the example at its own demo shop.
	 *
	 * @return string
	 */
	function wi_woo_cta_example_content() {
		$src = (string) apply_filters( 'wi_woo_cta_example_shop_url', wi_woo_cta_example_shop_url() );

		return '<p>[advanced_iframe src="' . esc_url( $src ) . '" width="100%" height="100%" transparency="true" use_shortcode_attributes_only="true" scrolling="auto"]</p>';
	}
}

if ( ! function_exists( 'wi_woo_cta_example_label' ) ) {
	/**
	 * The example's tab / list label. Says out loud what it is, so nobody mistakes it for the
	 * host's own offer (the same discipline as the console's stock-example hints).
	 *
	 * @return string
	 */
	function wi_woo_cta_example_label() {
		return __( 'Example: WooCommerce offer (demo shop)', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_woo_cta_example_live_row' ) ) {
	/**
	 * The example as a LIVE CTA row — the same key shape the shipped stock examples use
	 * (wi_webinarignition_default_live_ctas_for_new_campaign()), so the existing render path
	 * draws it without a single special case.
	 *
	 * @return array<string,string>
	 */
	function wi_woo_cta_example_live_row() {
		return array(
			'wi_woo_cta_example'   => 'on',
			'air_toggle'           => 'on',
			'isAdvaceIframeActive' => 'off',
			'air_amelia_toggle'    => 'off',
			'response'             => wi_woo_cta_example_content(),
			'cta_position'         => 'outer',
			'isTabNameAvailable'   => '',
			'tab_text'             => wi_woo_cta_example_label(),
			'button_text'          => '',
			'button_url'           => '',
			'button_color'         => '#6BBA40',
			'box_width'            => '60%',
			'bg_transparency'      => '0',
			'box_alignment'        => 'center',
		);
	}
}

if ( ! function_exists( 'wi_woo_cta_example_evergreen_row' ) ) {
	/**
	 * The example as an EVERGREEN CTA row — the exact key shape
	 * WI_Capability_Kernel::commerce_evergreen_append_cta() writes for a real new evergreen
	 * CTA, so the renderer cannot tell the difference.
	 *
	 * @param object|null $webinar_data Campaign row (for the campaign's own reveal time/width).
	 * @return array<string,mixed>
	 */
	function wi_woo_cta_example_evergreen_row( $webinar_data = null ) {
		$is_object = is_object( $webinar_data );
		$time      = ( $is_object && ! empty( $webinar_data->auto_action_time ) ) ? (string) $webinar_data->auto_action_time : '';

		return array(
			'wi_woo_cta_example'       => true,
			'cta_position'             => 'outer',
			'cta_alignment'            => ( $is_object && ! empty( $webinar_data->cta_alignment ) ) ? (string) $webinar_data->cta_alignment : 'Center',
			'auto_action_time'         => ( '' !== trim( $time ) ) ? $time : '0:00',
			'auto_action_time_end'     => ( $is_object && ! empty( $webinar_data->auto_action_time_end ) ) ? (string) $webinar_data->auto_action_time_end : '',
			'auto_action_copy'         => wi_woo_cta_example_content(),
			'cta_iframe'               => 'no',
			'cta_iframe_sc'            => '',
			'auto_action_title'        => wi_woo_cta_example_label(),
			'auto_action_btn_copy'     => '',
			'auto_action_url'          => '',
			'replay_order_color'       => ( $is_object && ! empty( $webinar_data->replay_order_color ) ) ? (string) $webinar_data->replay_order_color : '',
			'auto_action_max_width'    => ( $is_object && ! empty( $webinar_data->auto_action_max_width ) ) ? (string) $webinar_data->auto_action_max_width : '60%',
			'auto_action_transparency' => ( $is_object && isset( $webinar_data->auto_action_transparency ) ) ? (string) $webinar_data->auto_action_transparency : '0',
		);
	}
}

if ( ! function_exists( 'wi_woo_cta_example_row_is_ours' ) ) {
	/**
	 * Is this CTA row the shipped example? Recognised by its own marker — never by a toggle,
	 * never by a slot number, exactly like the house's other stock-example checks.
	 *
	 * #fund-34 (2026-09-29, found while proving "an already configured offer replaces the
	 * example"): the second net (the demo shop address as the example's fingerprint) used to
	 * swallow a REAL offer of the host's. On the demo, campaign 34 carries an offer this very
	 * plugin built for him — `<a class="wi-commerce-cta-btn" href="…/checkout/?add-to-cart=296&
	 * alg_apply_coupon=WI34-…&wi_at={WI_AT}">`. It points at the SAME demo product the example
	 * points at, so the fingerprint matched, the row counted as "not the host's", and the example
	 * would have stood NEXT TO his own offer — for every participant.
	 *
	 * An offer placed by the panel/agent is therefore never the example, whatever address it
	 * carries: it is recognised by the signed webinar token or the commerce button class it is
	 * built with. The example itself carries neither.
	 *
	 * @param mixed $row CTA row (array or object).
	 * @return bool
	 */
	function wi_woo_cta_example_row_is_ours( $row ) {
		if ( is_object( $row ) ) {
			$row = json_decode( wp_json_encode( $row ), true );
		}
		if ( ! is_array( $row ) ) {
			return false;
		}
		if ( ! empty( $row['wi_woo_cta_example'] ) ) {
			return true;
		}
		// Second net for a stored/imported copy of the same text: the demo shop address is the
		// example's fingerprint (a host's own offer points at his own shop).
		$copy = isset( $row['response'] ) ? (string) $row['response'] : '';
		if ( '' === $copy && isset( $row['auto_action_copy'] ) ) {
			$copy = (string) $row['auto_action_copy'];
		}
		if ( '' === $copy || false === strpos( $copy, wi_woo_cta_example_shop_url() ) ) {
			return false;
		}
		// …but an offer WI itself placed for this host is HIS offer, not the example (#fund-34).
		foreach ( array( 'wi_at=', 'wi-commerce-cta-btn', 'wi_commerce' ) as $marker ) {
			if ( false !== strpos( $copy, $marker ) ) {
				return false;
			}
		}

		return true;
	}
}

if ( ! function_exists( 'wi_woo_cta_example_host_has_own_offer' ) ) {
	/**
	 * True when the host already has an offer of his OWN standing in this campaign.
	 *
	 * Then the example steps aside — "was der Host selbst konfiguriert, sehen beide", and a
	 * teaching example next to a real offer would only be noise. The shipped stock examples
	 * (WI's own checkout, the poll) count as NOT own, so a fresh campaign keeps showing the
	 * example until the host writes something himself.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return bool
	 */
	function wi_woo_cta_example_host_has_own_offer( $webinar_data = null ) {
		if ( ! is_object( $webinar_data ) ) {
			return false;
		}

		$is_auto = false;
		if ( function_exists( 'webinarignition_is_auto' ) ) {
			$is_auto = (bool) webinarignition_is_auto( $webinar_data );
		} elseif ( isset( $webinar_data->webinar_date ) ) {
			$is_auto = ( 'AUTO' === strtoupper( trim( (string) $webinar_data->webinar_date ) ) );
		}

		if ( $is_auto ) {
			// Evergreen: the offer box the participant sees.
			$copy = isset( $webinar_data->auto_action_copy ) ? trim( (string) $webinar_data->auto_action_copy ) : '';
			if ( '' !== $copy ) {
				$is_stock = function_exists( 'wi_webinarignition_auto_action_copy_is_stock_example' )
					? wi_webinarignition_auto_action_copy_is_stock_example( $copy )
					: false;
				if ( ! $is_stock ) {
					return true;
				}
			}
			// Evergreen: the host's own additional CTAs.
			if ( ! empty( $webinar_data->additional_autoactions ) ) {
				$list = maybe_unserialize( $webinar_data->additional_autoactions );
				if ( is_array( $list ) ) {
					foreach ( $list as $row ) {
						if ( wi_woo_cta_example_row_is_ours( $row ) ) {
							continue;
						}
						$row_copy = ( is_array( $row ) && isset( $row['auto_action_copy'] ) ) ? trim( (string) $row['auto_action_copy'] ) : '';
						if ( '' !== $row_copy ) {
							return true;
						}
					}
				}
			}

			return false;
		}

		// Live: any slot of the host's own that is switched ON and carries real content.
		$live = array();
		if ( function_exists( 'wi_webinarignition_normalize_live_ctas' ) ) {
			$live = wi_webinarignition_normalize_live_ctas( isset( $webinar_data->live_ctas ) ? $webinar_data->live_ctas : null );
		} elseif ( isset( $webinar_data->live_ctas ) && is_array( $webinar_data->live_ctas ) ) {
			$live = $webinar_data->live_ctas;
		}

		$poll_stock = '';
		if ( function_exists( 'wi_webinarignition_default_live_cta_poll_example' ) ) {
			$poll       = wi_webinarignition_default_live_cta_poll_example();
			$poll_stock = isset( $poll['2']['response'] ) ? (string) $poll['2']['response'] : '';
		}

		foreach ( $live as $slot => $cta ) {
			if ( (string) $slot === wi_woo_cta_example_slot_id() || ! is_array( $cta ) ) {
				continue;
			}
			if ( wi_woo_cta_example_row_is_ours( $cta ) ) {
				continue;
			}
			$toggle = isset( $cta['air_toggle'] ) ? (string) $cta['air_toggle'] : 'off';
			if ( 'on' !== $toggle ) {
				continue;
			}
			$response = isset( $cta['response'] ) ? trim( (string) $cta['response'] ) : '';
			if ( '' === $response ) {
				continue;
			}
			$is_stock = function_exists( 'wi_webinarignition_live_cta_slot_is_stock_example' )
				? wi_webinarignition_live_cta_slot_is_stock_example( $cta, $poll_stock )
				: false;
			if ( ! $is_stock ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'wi_woo_cta_example_is_host_preview' ) ) {
	/**
	 * Is THIS request the host's own preview? Two ways, both existing house paths:
	 *
	 * #admin-gleich-teilnehmer (2026-09-29): this is NO longer a visibility condition for the
	 * example — everyone in the room sees it (see wi_woo_cta_example_available()). The helper
	 * stays because a host preview still has its own delivery branch in inc/callback.php, and
	 * that branch must keep asking the same question it always asked.
	 *
	 * 1. The house gate itself (wi_live_room_host_preview_identity_active()): a logged-in
	 *    admin/editor on a preview surface. It is available on every RENDERED frontend request —
	 *    the room page, the evergreen room, the registration page.
	 * 2. The same preview, one request LATER. `admin-ajax.php` never loads
	 *    inc/wi-frontend-functions.php (Webinarignition::frontend_includes() runs only when
	 *    `! is_admin()`), so the house gate cannot even be asked there — measured 2026-09-29 on
	 *    the demo: `function_exists('wi_current_user_can_live_host_controls')` is false inside the
	 *    CTA poll, so the live-room AJAX path can never satisfy gate 1. What the poll DOES carry is
	 *    the preview key the page render handed out — `wi_store_host_preview_lead_for_poll()`
	 *    stores a 15-minute `wi_hp_<key>` transient and only a preview page ever receives the key
	 *    (it is printed as `host_preview_key` and sent back with every poll). Resolving it with the
	 *    house's own `wi_resolve_host_preview_lead_from_poll_key()` is the same proof the poll
	 *    already uses to give the host his real lead data: a participant never holds such a key,
	 *    and a guessed one finds nothing.
	 *
	 * No third way is invented: the plain `?preview=1` / `?lid=11111` markers are NOT enough on
	 * their own here, because in a request without the house gate there is no capability check
	 * left to pair them with.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return bool
	 */
	function wi_woo_cta_example_is_host_preview( $webinar_data = null ) {
		if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
			return true;
		}

		$preview_key = '';
		if ( isset( $_GET['host_preview_key'] ) ) {
			$preview_key = sanitize_text_field( wp_unslash( $_GET['host_preview_key'] ) );
		} elseif ( isset( $_POST['host_preview_key'] ) ) {
			$preview_key = sanitize_text_field( wp_unslash( $_POST['host_preview_key'] ) );
		}
		if ( '' === $preview_key || ! function_exists( 'wi_resolve_host_preview_lead_from_poll_key' ) ) {
			return false;
		}

		return is_object( wi_resolve_host_preview_lead_from_poll_key( $preview_key, $webinar_data ) );
	}
}

if ( ! function_exists( 'wi_woo_cta_example_available' ) ) {
	/**
	 * May THIS request show the example?
	 *
	 * All conditions have to hold, in this order:
	 *   1. the license allows more than one CTA (same gate as the shipped poll example: on a
	 *      single-CTA plan there is no second slot to teach with, and the example must never
	 *      become a back door to a paid feature),
	 *   2. the host has not configured an offer of his own yet.
	 *
	 * #admin-gleich-teilnehmer (Tobias 2026-09-29): "Ich würde diese Beschränkungen aufheben und
	 * Admin gleich Teilnehmer machen. … Jedem ist klar, dass das Beispiele sind und ein
	 * Affiliate-Checkout. Zu viele Restriktionen." The former FIRST condition — "this request is
	 * the host's own preview" — is therefore gone: the example stands in the room for the
	 * logged-in host and for the anonymous visitor (incognito) exactly alike. What still bounds
	 * it is the CTA budget and the host's own offer; nothing else.
	 *
	 * @param object|null $webinar_data Campaign row.
	 * @return bool
	 */
	function wi_woo_cta_example_available( $webinar_data = null ) {
		$available = true;

		if ( function_exists( 'wi_license_has_multi_cta' ) && ! wi_license_has_multi_cta() ) {
			$available = false;
		}
		if ( $available && wi_woo_cta_example_host_has_own_offer( $webinar_data ) ) {
			$available = false;
		}

		return (bool) apply_filters( 'wi_woo_cta_example_available', $available, $webinar_data );
	}
}

if ( ! function_exists( 'wi_woo_cta_example_inject_live' ) ) {
	/**
	 * Add the example to a LIVE campaign's render copy — request-local, never stored.
	 *
	 * Returned as a CLONE: WebinarignitionManager::webinarignition_get_webinar_data() hands the
	 * same object to every caller in a request (and some of them write it back), so the example
	 * may only ever live on a copy that dies with this request. Arrays are value types in PHP,
	 * so assigning live_ctas on the clone leaves the cached campaign untouched.
	 *
	 * @param object $results Campaign row as the CTA builder received it.
	 * @return object Same campaign, with the example slot added when it may be shown.
	 */
	function wi_woo_cta_example_inject_live( $results ) {
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return $results;
		}
		$slot = wi_woo_cta_example_slot_id();
		if ( isset( $results->live_ctas[ $slot ] ) ) {
			return $results;
		}
		if ( wi_woo_cta_example_host_has_own_offer( $results ) || ! wi_woo_cta_example_available( $results ) ) {
			return $results;
		}

		$copy                       = clone $results;
		$copy->live_ctas[ $slot ]   = wi_woo_cta_example_live_row();

		return $copy;
	}
}

if ( ! function_exists( 'wi_woo_cta_example_shared_preview_payload' ) ) {
	/**
	 * The host-preview answer for the SHARED CTA poll (`…_broadcast_msg_poll_shared_callback`).
	 *
	 * Why this exists (measured on the demo, 2026-09-29): the live room's manager does NOT always
	 * take the lead-aware route. On a preview page the client asked the SHARED endpoint (its
	 * settings carried no admin/host-preview marker, so shouldUseSharedCtaFetch() stayed true) —
	 * and with the former host-preview-only visibility the shared transient could not carry the
	 * example, so without this branch the example would never have reached the live preview.
	 *
	 * #admin-gleich-teilnehmer (2026-09-29): the example is visible to everyone now, so the
	 * regular shared build carries it too (wi_build_live_ctas_payload_shared()). This branch keeps
	 * doing exactly what it always did — a request-local build through the SAME builder, nothing
	 * stored — and is therefore byte-for-byte what the regular path produces.
	 *
	 * @param int    $ID              Campaign id.
	 * @param object $results         Campaign row (normalized live_ctas).
	 * @param int    $toggle_revision CTA toggle revision.
	 * @param bool   $lang_vis        Language-switch visibility.
	 * @param bool   $qa_vis          Live-QA visibility.
	 * @return array|null Preview payload, or null when this request is not a host preview (the
	 *                    caller then keeps today's behaviour byte for byte).
	 */
	function wi_woo_cta_example_shared_preview_payload( $ID, $results, $toggle_revision, $lang_vis, $qa_vis ) {
		if ( ! function_exists( 'wi_build_live_ctas_payload_shared' ) ) {
			return null;
		}
		if ( ! is_object( $results ) || ! property_exists( $results, 'live_ctas' ) || ! is_array( $results->live_ctas ) ) {
			return null;
		}
		$injected = wi_woo_cta_example_inject_live( $results );
		if ( $injected === $results ) {
			return null;
		}

		return wi_build_live_ctas_payload_shared( $ID, $injected, $toggle_revision, $lang_vis, $qa_vis );
	}
}

if ( ! function_exists( 'wi_woo_cta_example_append_evergreen' ) ) {
	/**
	 * Append the example to an EVERGREEN campaign's rendered CTA list (render copy only).
	 *
	 * @param array       $additional   The list the renderer is about to draw.
	 * @param object|null $webinar_data Campaign row.
	 * @return array
	 */
	function wi_woo_cta_example_append_evergreen( $additional, $webinar_data = null ) {
		if ( ! is_array( $additional ) ) {
			$additional = array();
		}
		foreach ( $additional as $row ) {
			if ( wi_woo_cta_example_row_is_ours( $row ) ) {
				return $additional;
			}
		}
		if ( ! wi_woo_cta_example_available( $webinar_data ) ) {
			return $additional;
		}

		$additional[] = wi_woo_cta_example_evergreen_row( $webinar_data );

		return $additional;
	}
}
