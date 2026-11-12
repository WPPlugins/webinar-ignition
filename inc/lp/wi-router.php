<?php
/**
 * Registration / Thank You dual-mode router (legacy hardcoded tpl vs Gutenberg block placeholders).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_gutenberg_placeholder_admin_message' ) ) {
	/**
	 * Exact admin-facing copy when Gutenberg templates are placeholders.
	 *
	 * @return string
	 */
	function wi_gutenberg_placeholder_admin_message() {
		return __( 'Gutenberg-Seitenmodus: mindestens ein Webinar nutzt noch Platzhalter statt fertiger Block-Templates. Das betrifft nur den Editor/Admin. Besucher sehen die Seite normal. Du kannst Seiten auf „SC Custom“ stellen oder die Vorlagen vervollständigen.', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_valid_page_modes' ) ) {
	/**
	 * All recognised _wi_page_mode values.
	 *
	 * @return string[]
	 */
	function wi_valid_page_modes() {
		return array( 'none', 'legacy', 'hc_sc_custom', 'gutenberg', 'gb_sc_custom', 'gb_high_capacity' );
	}
}

if ( ! function_exists( 'wi_is_gb_sc_mode' ) ) {
	/**
	 * True for any "GB SC …" mode — WI steps aside and lets WordPress render the page natively.
	 * The WI registration shortcode on the page is responsible for the form output.
	 *
	 * @param string $mode Value returned by wi_get_page_mode() or wi_get_page_mode_for_post().
	 * @return bool
	 */
	function wi_is_gb_sc_mode( $mode ) {
		return 'gb_sc_custom' === $mode;
	}
}

if ( ! function_exists( 'wi_gb_sc_mode_label' ) ) {
	/**
	 * Human-readable admin label for GB SC modes.
	 *
	 * @param string $mode Internal mode value.
	 * @return string Translated label or empty string when not a GB SC mode.
	 */
	function wi_gb_sc_mode_label( $mode ) {
		return 'gb_sc_custom' === $mode ? __( 'SC Custom', 'webinar-ignition' ) : '';
	}
}

if ( ! function_exists( 'wi_get_page_mode_for_post' ) ) {
	/**
	 * Page-level mode: checks the individual post's _wi_page_mode meta first (allows per-page
	 * GB SC variants on a campaign that is otherwise in "gutenberg" mode), then falls back to
	 * the campaign-level wi_get_page_mode().
	 *
	 * @param int $post_id    WordPress page post ID.
	 * @param int $campaign_id WebinarIgnition campaign id.
	 * @return string Mode value — one of wi_valid_page_modes().
	 */
	function wi_get_page_mode_for_post( $post_id, $campaign_id ) {
		$post_id = (int) $post_id;
		$is_dedicated_ty = $post_id > 0 && function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
		if ( $post_id > 0 ) {
			// _wi_page_mode has 'legacy' as its registered REST default. Use metadata_exists() to
			// distinguish a real DB row from the synthetic default so we never mistake
			// "unclassified" for "explicitly set to legacy".
			if ( metadata_exists( 'post', $post_id, '_wi_page_mode' ) ) {
				$meta = get_post_meta( $post_id, '_wi_page_mode', true );
				if ( is_string( $meta ) && in_array( $meta, wi_valid_page_modes(), true ) && '' !== $meta ) {
					// Explicit per-page mode wins — except stale "legacy" saved alongside block templates /
					// WI blocks (REST default / old saves). Those pages must use native rendering, not HC LP.
					if (
						'legacy' === $meta
						&& function_exists( 'wi_post_suggests_gutenberg_registration' )
						&& wi_post_suggests_gutenberg_registration( $post_id )
						&& ( ! function_exists( 'wi_campaign_is_hc' ) || ! wi_campaign_is_hc( (int) $campaign_id ) )
					) {
						return 'gutenberg';
					}
					// Thank-you pages must not use SC-only mode (no WI template / wrong shell).
					if ( $is_dedicated_ty && 'gb_sc_custom' === $meta ) {
						return function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( (int) $campaign_id ) : 'gutenberg';
					}
					// Thank-you pages must not reuse the HC live-room page mode marker.
					if ( $is_dedicated_ty && 'gb_high_capacity' === $meta ) {
						return function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( (int) $campaign_id ) : 'gutenberg';
					}
					// HC Bootstrap + mis-saved gb_sc_custom / gutenberg on a campaign-linked registration page with no SC/blocks:
					// treat as legacy so template_include renders the HC shell (no DB re-save required).
					if (
						in_array( $meta, array( 'gb_sc_custom', 'gutenberg' ), true )
						&& ! $is_dedicated_ty
						&& function_exists( 'wi_campaign_is_hc' )
						&& wi_campaign_is_hc( (int) $campaign_id )
					) {
						// Prefer raw campaign option — hydrated WI_WEBINAR_DATA_POST rows can omit funnel fields.
						$wd      = get_option( 'webinarignition_campaign_' . (int) $campaign_id );
						$reg_ids = function_exists( 'wi_campaign_registration_linked_page_ids' )
							? wi_campaign_registration_linked_page_ids( $wd )
							: array();
						$in_reg_selection = in_array( $post_id, $reg_ids, true );
						$builder          = function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' )
							&& webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id );
						// FSE seed markup often includes [webinarignition_footer] — Theme_Manager::post_has_wi_shortcode_markup()
						// would then block HC. Only a real registration block shortcode opts into native SC mode.
						$raw                 = (string) get_post_field( 'post_content', $post_id, 'raw' );
						$has_wi_reg_block_sc = (bool) preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw );
						// #A1224: a page attached to the reg list that already carries Gutenberg blocks (not just
						// the shortcode) must stay GB — otherwise a host who removed the legacy HC page and only
						// kept GB pages gets bounced back to the HC shell/preview.
						$looks_like_gb = function_exists( 'wi_post_suggests_gutenberg_registration' )
							&& wi_post_suggests_gutenberg_registration( $post_id );
						if ( $in_reg_selection && ! $builder && ! $has_wi_reg_block_sc && ! $looks_like_gb ) {
							return 'legacy';
						}
					}
					return $meta;
				}
			}
			// No explicit mode stored in the DB yet.
			// WI wizard pages have at least one of these markers:
			//   _wi_created_by_wi = '1'  OR  webinarignition_registration_page_number set.
			// Custom SC pages carry the webinarignition_has_sc_page flag (set on save).
			// Only HC Bootstrap LP pages have none of these → fall back to campaign mode.
			$is_wi_wizard = '1' === (string) get_post_meta( $post_id, '_wi_created_by_wi', true )
				|| '' !== get_post_meta( $post_id, 'webinarignition_registration_page_number', true );
			// Dedicated thank-you pages must follow campaign/template rules — not SC-only mode from has_sc_page.
			$is_dedicated_ty = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id );
			if ( ! $is_wi_wizard && ! $is_dedicated_ty ) {
				if ( '1' === (string) get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) {
					return 'gb_sc_custom';
				}
			}
		}
		return function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( (int) $campaign_id ) : 'legacy';
	}
}

if ( ! function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
	/**
	 * HC Bootstrap LP (fe_template=lp): if the page body has no [wi_webinar_block], coerce mode to legacy
	 * so template_include uses the standalone HC shell (FSE early-exit + gb_sc gate + LP math).
	 *
	 * @param int    $post_id     Page ID.
	 * @param int    $campaign_id Campaign id.
	 * @param string $mode        Value from wi_get_page_mode_for_post().
	 * @return string
	 */
	function wi_hc_lp_coerce_registration_context_mode( $post_id, $campaign_id, $mode ) {
		$post_id     = (int) $post_id;
		$campaign_id = (int) $campaign_id;
		$mode        = is_string( $mode ) ? $mode : '';
		if ( $post_id <= 0 || $campaign_id <= 0 ) {
			return $mode;
		}
		// Empty-FSE → HC-shell coercion applies only to HC-typed campaigns. GB / SC funnels must keep
		// gb_sc_custom / gutenberg so native theme + page builder (Oxygen, Elementor, …) still load.
		if ( function_exists( 'wi_campaign_uses_hc_bootstrap' ) && ! wi_campaign_uses_hc_bootstrap( $campaign_id ) ) {
			return $mode;
		}
		// Do not require webinarignition_campaign_{id} to exist as an object — mis-synced sites can have a valid
		// webinarignitionx_webinar_id post meta while the option row is missing or not yet loaded; leaving gb_sc_custom
		// / gutenberg in that case traps visitors on an empty native FSE registration layout.
		// fe_template=gb still coerces here when the saved Page has no [wi_webinar_block]: an empty FSE layout
		// is worse than rendering the HC registration shell; adding the shortcode opts back into native mode.
		$raw = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw ) ) {
			return $mode;
		}
		if ( function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( $post_id ) ) {
			return $mode;
		}
		// #A1224: a page with real Gutenberg blocks that is attached to this campaign's registration
		// list is GB, even without the [wi_webinar_block] shortcode in post_content. Only extends what
		// is clearly recognised as GB + linked — every other HC Bootstrap LP page still coerces to legacy.
		if ( function_exists( 'wi_post_suggests_gutenberg_registration' ) && wi_post_suggests_gutenberg_registration( $post_id ) ) {
			$wd      = get_option( 'webinarignition_campaign_' . $campaign_id );
			$reg_ids = function_exists( 'wi_campaign_registration_linked_page_ids' )
				? wi_campaign_registration_linked_page_ids( $wd )
				: array();
			if ( in_array( $post_id, $reg_ids, true ) ) {
				return $mode;
			}
		}
		return 'legacy';
	}
}

if ( ! function_exists( 'wi_resolve_page_mode_storage_post_id' ) ) {
	/**
	 * WordPress post ID where _wi_page_mode is stored for a campaign (wi_webinar CPT or main webinar page).
	 *
	 * @param int $campaign_id WebinarIgnition campaign id (same as webinarignition_get_webinar_data() key / DB row ID).
	 * @return int 0 if no suitable post exists yet.
	 */
	function wi_resolve_page_mode_storage_post_id( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}

		$wi_post = (int) get_option( 'wi_webinar_post_id_' . $campaign_id );
		if ( $wi_post > 0 && get_post( $wi_post ) instanceof WP_Post ) {
			return $wi_post;
		}

		if ( class_exists( 'WebinarignitionManager' ) ) {
			$main = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id );
			if ( $main > 0 && get_post( $main ) instanceof WP_Post ) {
				return $main;
			}
		}

		return 0;
	}
}

if ( ! function_exists( 'wi_campaign_has_registration_pages' ) ) {
	/**
	 * True when this campaign has WI registration Pages (same idea as get_webinar_registration_pages() in UI/ui-com2.php).
	 * Excludes thank-you pages (they share webinarignitionx_webinar_id but not webinarignition_registration_page_number).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_campaign_has_registration_pages( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		$posts = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $campaign_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => 'webinarignition_registration_page_number',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return ! empty( $posts[0] );
	}
}


if ( ! function_exists( 'wi_pick_last_campaign_registration_page_id' ) ) {
	/**
	 * Prefer highest webinarignition_registration_page_number (Template 3 / big landing), else last list item.
	 *
	 * @param int[] $page_ids     Candidate page IDs.
	 * @param int   $campaign_id  Optional campaign id (unused, reserved).
	 * @return int Post ID or 0.
	 */
	function wi_pick_last_campaign_registration_page_id( $page_ids, $campaign_id = 0 ) {
		$page_ids = array_values( array_filter( array_map( 'absint', (array) $page_ids ) ) );
		if ( empty( $page_ids ) ) {
			return 0;
		}
		if ( count( $page_ids ) === 1 ) {
			return (int) $page_ids[0];
		}
		$best_id  = 0;
		$best_num = -1;
		foreach ( $page_ids as $pid ) {
			$num = (int) get_post_meta( $pid, 'webinarignition_registration_page_number', true );
			if ( $num > $best_num ) {
				$best_num = $num;
				$best_id  = (int) $pid;
			}
		}
		if ( $best_id > 0 ) {
			return $best_id;
		}
		return (int) end( $page_ids );
	}
}

if ( ! function_exists( 'wi_registration_page_is_mixed_surfaces' ) ) {
	/**
	 * Trägt diese Seite Registrierungs- UND Danke-Shortcodes?
	 *
	 * Eine gemischte Seite zeigt einem Besucher zwei Oberflächen gleichzeitig. Sie darf deshalb
	 * nicht als Ersatz für eine kaputte Registrierungsseite ausgeliefert werden, auch wenn das
	 * Urteil sie als „rendert" führt.
	 *
	 * Im Admin gibt es das fertige Urteil samt Builder-Quellen
	 * (wi_page_content_is_mixed_reg_ty()); auf dem Frontend und in Cron/CLI wird dieselbe Frage
	 * über wi_page_source_blobs() beantwortet, damit ein Shortcode in Oxygen-, Elementor- oder
	 * Thrive-Daten genauso zählt wie einer im Seiteninhalt.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	function wi_registration_page_is_mixed_surfaces( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( function_exists( 'wi_page_content_is_mixed_reg_ty' ) ) {
			return (bool) wi_page_content_is_mixed_reg_ty( $post_id );
		}
		if ( ! function_exists( 'wi_page_source_blobs' ) ) {
			return false;
		}
		$has_reg = false;
		$has_ty  = false;
		foreach ( wi_page_source_blobs( $post_id ) as $blob ) {
			$blob = (string) $blob;
			if ( '' === $blob ) {
				continue;
			}
			if ( ! $has_ty && ( preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $blob )
				|| preg_match( '/\[\s*wi_webinar_block\b[^\]]*block=["\']ty_/is', $blob ) ) ) {
				$has_ty = true;
			}
			if ( ! $has_reg && preg_match( '/\[\s*wi_webinar_block\b[^\]]*block=["\']reg_/is', $blob ) ) {
				$has_reg = true;
			}
			if ( $has_reg && $has_ty ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_registration_page_serves_form' ) ) {
	/**
	 * Zeigt diese Seite einem Besucher ein Registrierungsformular?
	 *
	 * Die eine Frage, an der die Auslieferung hängt (Scheibe B): das Urteil aus Scheibe A
	 * (wi_page_render_verdict) plus zwei Ausschlüsse, die das Urteil nicht kennt, weil es keine
	 * Kampagne liest.
	 *
	 * - Ein anderer Funnel-Schritt dieser Kampagne (Raum, Danke, Closed) ist nie die
	 *   Registrierungsseite, auch wenn dort ein Formular steht.
	 * - Eine gemischte Seite (reg + ty) zeigt zwei Dinge gleichzeitig. Scheibe A sperrt sie schon
	 *   fürs Aktivieren und für das Standard-Radio; hier ist sie deshalb auch kein Ersatz, obwohl
	 *   sie ein Formular zeigt: eine Seite, die zwei Oberflächen mischt, ist keine
	 *   Registrierungsseite, und der Host bekommt sie repariert statt verdoppelt.
	 *
	 * @param int $post_id     Page ID.
	 * @param int $campaign_id Campaign id, 0 when only the page is known.
	 * @return bool
	 */
	function wi_registration_page_serves_form( $post_id, $campaign_id = 0 ) {
		$post_id = absint( $post_id );
		if ( $post_id < 1 ) {
			return false;
		}
		if ( $campaign_id > 0
			&& function_exists( 'wi_page_serves_another_funnel_step' )
			&& wi_page_serves_another_funnel_step( $post_id, (int) $campaign_id ) ) {
			return false;
		}
		if ( wi_registration_page_is_mixed_surfaces( $post_id ) ) {
			return false;
		}
		if ( function_exists( 'wi_page_render_verdict' ) ) {
			$verdict = wi_page_render_verdict( $post_id );
			return ! empty( $verdict['renders'] );
		}
		// Ohne Urteil bleibt es bei der alten Regel: die Seite gilt als brauchbar.
		return true;
	}
}

if ( ! function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
	/**
	 * Default registration Page ID from campaign options (fallback: first selected custom_registration_page).
	 *
	 * @param int  $campaign_id           Campaign id.
	 * @param bool $apply_render_fallback When true (default) a stored default that cannot show a
	 *                                    form is replaced by the next usable page of the campaign.
	 *                                    False answers "which page is stored", not "which page is
	 *                                    served" — mode/URL inference and identity questions use it.
	 * @return int Post ID or 0.
	 */
	function wi_get_default_registration_page_id_for_campaign( $campaign_id, $apply_render_fallback = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return 0;
		}
		// #A1133 P0: request memo (editor permalink fan-out). Kept in $GLOBALS, not a function-local
		// static, so wi_router_flush_default_registration_page_memo() below can clear a single
		// campaign's entry when its option is written — a save + read of default_registration_page
		// within the same request must see the new value, the same guarantee
		// WebinarignitionManager::webinarignition_flush_webinar_data_cache() already gives its own cache.
		if ( ! isset( $GLOBALS['wi_router_default_reg_page_memo'] ) ) {
			$GLOBALS['wi_router_default_reg_page_memo'] = array();
		}
		$memo =& $GLOBALS['wi_router_default_reg_page_memo'];
		// „Welche Seite wird ausgeliefert" und „welche Seite ist gespeichert" sind zwei Antworten
		// und brauchen zwei Memo-Einträge. Ohne den Zusatz im Schlüssel lieferte der erste Aufruf
		// dem zweiten seine Antwort.
		$memo_key = $campaign_id . ':' . ( $apply_render_fallback ? '1' : '0' );
		if ( array_key_exists( $memo_key, $memo ) ) {
			return (int) $memo[ $memo_key ];
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) ) {
			$memo[ $memo_key ] = 0;
			return 0;
		}
		// A thank-you page must never win as the default registration page — mirrors the guard
		// wi_resolve_campaign_thankyou_page_id() already has for the opposite direction
		// (inc/wi-thankyou-routing.php), which this resolver never had.
		$wi_reg_role_ok = static function ( $candidate_id ) {
			return ! ( function_exists( 'wi_page_role' ) && 'thankyou' === wi_page_role( $candidate_id ) );
		};
		// #A1428: a candidate a participant cannot open must not win here either. Same gate the canonical
		// permalink resolver already applies (WebinarignitionManager::webinarignition_get_permalink) — a
		// published post of a non-public type passes the status test and still canonical-redirects guests
		// to the front page, which is how campaigns 157/158 handed out the home page as their opt-in URL.
		$wi_reg_candidate_ok = static function ( $candidate_id ) use ( $wi_reg_role_ok ) {
			$candidate_id = absint( $candidate_id );
			if ( $candidate_id <= 0 || ! get_post( $candidate_id ) instanceof WP_Post ) {
				return false;
			}
			if ( in_array( (string) get_post_status( $candidate_id ), array( 'draft', 'pending', 'trash', 'auto-draft' ), true ) ) {
				return false;
			}
			if ( ! $wi_reg_role_ok( $candidate_id ) ) {
				return false;
			}
			return function_exists( 'wi_room_base_url_for_page_id' )
				? '' !== wi_room_base_url_for_page_id( $candidate_id )
				: true;
		};
		// #A1428: a page id is not ownership. Imported/copied campaigns carry funnel slots that still
		// point at the source campaign's pages (staging: 113, 150–158 all list campaign 13's / 96's
		// pages). Handing one of those out as this campaign's registration URL sends the registrant into
		// a foreign funnel, so only an unclaimed page or one claimed by this campaign may win here.
		// default_registration_page and custom_registration_page stay exempt — those are explicit picks.
		$wi_reg_owned_by_other = static function ( $candidate_id ) use ( $campaign_id ) {
			$owner = (int) get_post_meta( (int) $candidate_id, 'webinarignitionx_webinar_id', true );
			if ( $owner <= 0 ) {
				$owner = (int) get_post_meta( (int) $candidate_id, 'webinarignitionx_meta_box_select', true );
			}
			return $owner > 0 && $owner !== $campaign_id;
		};
		// Wo ein Auslieferungs-Routing hingehört (2026-11-11, Scheibe B): hier, hinter
		// `$wi_reg_candidate_ok()` und `$wi_reg_owned_by_other()`, und nirgends sonst. Ein zweiter
		// Umschwenk in WebinarignitionManager::webinarignition_get_permalink() war falsch, weil er
		// die Regeln dieser Funktion umging: er kannte weder den Besitz einer Seite durch eine
		// fremde Kampagne noch die Rolle (Danke- und Closed-Seite), und er entschied über die
		// Adresse, während das Panel weiter die gespeicherte Seite als Wahrheit zeigte.
		//
		// Die Regel: ist der GESPEICHERTE Standard erreichbar, zeigt aber kein Formular, liefert
		// die nächste nutzbare Seite dieser Kampagne aus. Nur dann, und nur unter vier Bedingungen:
		// erreichbar, nicht fremd besessen, zeigt ein Formular, bedient keinen anderen Funnel-Schritt
		// (Raum, Danke, Closed) und mischt nicht zwei Oberflächen. Findet sich keine, bleibt es beim
		// gespeicherten Standard: eine tote, aber echte Adresse ist besser als 0, denn 0 lässt den
		// Aufrufer auf die Kampagnen-Hauptseite ausweichen.
		//
		// Der Ersatz gilt NUR für den Fall „gespeicherter Standard nicht renderbar". Ist gar kein
		// Standard gespeichert (0, Entwurf, fremd), entscheidet die Kette unten wie bisher: dort
		// gibt es keine Zusage an einen Host, die gebrochen werden könnte.
		//
		// Rekursionsschutz: `wi_registration_page_serves_form()` fragt über
		// wi_page_serves_another_funnel_step() → wi_resolve_campaign_thankyou_page_id() wieder nach
		// der Registrierungsseite. In dieser zweiten Frage gilt der gespeicherte Stand, sonst
		// drehen sich beide Auflösungen im Kreis.
		$wi_reg_serves = static function ( $candidate_id ) use ( $campaign_id ) {
			// Riegel zu: dieselbe Kampagne wird gerade schon gefragt (über die Danke-Auflösung
			// oder den Modus). Die Frage ist noch nicht beantwortet, deshalb antwortet dieser Zweig
			// nicht „nein" (das würde eine unbekannte Seite verwerfen), sondern lässt sie stehen.
			// Erreichbar ist er nicht: der Resolver antwortet bei gesetztem Riegel vorher selbst
			// (siehe `:505`), und genau das hält den Kreis zu.
			if ( ! empty( $GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] ) ) {
				return true;
			}
			$GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] = true;
			$ok = function_exists( 'wi_registration_page_serves_form' )
				? wi_registration_page_serves_form( (int) $candidate_id, $campaign_id )
				: true;
			// Ein Ersatz ist nur eine Registrierungsseite. Raum-, Danke- und Closed-Seite können
			// in `custom_registration_page` stehen, und dort liefert
			// `wi_page_serves_another_funnel_step()` bewusst „nein" (die Auswahl gewinnt). Diese
			// zweite Frage beantwortet deshalb die Rolle selbst (Prüfbericht 2026-11-11, Fund 3).
			if ( $ok && function_exists( 'wi_page_role' ) ) {
				$ok = ! in_array( (string) wi_page_role( (int) $candidate_id ), array( 'thankyou', 'closed', 'room' ), true );
			}
			unset( $GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] );
			return $ok;
		};
		$wi_reg_broken_default = 0;
		$pid = isset( $wd->default_registration_page ) ? absint( $wd->default_registration_page ) : 0;
		if ( $pid > 0 && $wi_reg_candidate_ok( $pid ) ) {
			if ( ! $apply_render_fallback ) {
				$memo[ $memo_key ] = $pid;
				return $pid;
			}
			// Schon eine Frage dieser Kampagne in Arbeit (Verschachtelung über die Danke-Auflösung
			// oder über den Modus): hier antwortet der gespeicherte Stand, keine zweite Prüfung.
			// Ohne diesen Riegel drehen sich die drei Auflösungen im Kreis. Bewusst ohne Memo:
			// die äußere Frage schreibt die Antwort, hier ist sie noch nicht bekannt.
			if ( ! empty( $GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] ) ) {
				return $pid;
			}
			// Die Frage und die Zusatzregel laufen unter dem Rekursionsschutz: beide ziehen über
			// die Danke-Auflösung wieder an dieser Funktion. In dieser zweiten Frage gilt der
			// gespeicherte Stand.
			$GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] = true;
			$wi_reg_default_serves = wi_registration_page_serves_form( $pid, $campaign_id );
			if ( ! $wi_reg_default_serves ) {
				// Ein anderer Funnel-Schritt ist die Antwort, nicht der Fehler: wer die Raum-Seite
				// als Registrierung speichert, meint die Raum-Seite. Dort wird nie ersetzt.
				$wi_reg_default_serves = function_exists( 'wi_page_serves_another_funnel_step' )
					&& wi_page_serves_another_funnel_step( $pid, $campaign_id );
			}
			unset( $GLOBALS['wi_registration_page_serve_stack'][ $campaign_id ] );
			if ( $wi_reg_default_serves ) {
				$memo[ $memo_key ] = $pid;
				return $pid;
			}
			$wi_reg_broken_default = $pid;
		}
		// Bis hierher ist alles unverändert, wenn kein Ersatz nötig ist: `$wi_reg_serve_ok` sagt
		// dann immer ja, und `$wi_reg_pick` benutzt genau den einen Griff, den die Kette bisher
		// benutzte.
		$wi_reg_serve_ok = static function ( $candidate_id ) use ( $wi_reg_broken_default, $wi_reg_serves ) {
			return 0 === $wi_reg_broken_default ? true : $wi_reg_serves( $candidate_id );
		};
		$wi_reg_pick = static function ( $ids, $check_owner, $search_all = false ) use ( $campaign_id, $wi_reg_candidate_ok, $wi_reg_owned_by_other, $wi_reg_serve_ok ) {
			$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
			if ( empty( $ids ) ) {
				return 0;
			}
			$usable = static function ( $candidate_id ) use ( $wi_reg_candidate_ok, $wi_reg_owned_by_other, $wi_reg_serve_ok, $check_owner ) {
				$candidate_id = (int) $candidate_id;
				if ( ! $wi_reg_candidate_ok( $candidate_id ) ) {
					return false;
				}
				if ( $check_owner && $wi_reg_owned_by_other( $candidate_id ) ) {
					return false;
				}
				return $wi_reg_serve_ok( $candidate_id );
			};
			$preferred = function_exists( 'wi_pick_last_campaign_registration_page_id' )
				? (int) wi_pick_last_campaign_registration_page_id( $ids, $campaign_id )
				: (int) end( $ids );
			if ( $preferred > 0 && $usable( $preferred ) ) {
				return $preferred;
			}
			if ( ! $search_all ) {
				// Alte Regel unverändert: der eine Griff entscheidet.
				return 0;
			}
			// Erst beim Ersatz: die übrigen Seiten derselben Gruppe, in derselben Vorzugsreihenfolge
			// wie wi_pick_last_campaign_registration_page_id() sie liest (höchste Vorlagen-Nummer
			// zuerst, bei Gleichstand die frühere Position). Die schon geprüfte Vorzugsseite wird
			// nicht ein zweites Mal gefragt.
			$nums = array();
			foreach ( $ids as $index => $candidate_id ) {
				$nums[ $index ] = (int) get_post_meta( (int) $candidate_id, 'webinarignition_registration_page_number', true );
			}
			$order = array_keys( $ids );
			usort(
				$order,
				static function ( $a, $b ) use ( $nums ) {
					if ( $nums[ $a ] !== $nums[ $b ] ) {
						return (int) $nums[ $b ] <=> (int) $nums[ $a ];
					}
					return (int) $a <=> (int) $b;
				}
			);
			foreach ( $order as $index ) {
				if ( (int) $ids[ $index ] === $preferred ) {
					continue;
				}
				if ( $usable( (int) $ids[ $index ] ) ) {
					return (int) $ids[ $index ];
				}
			}
			return 0;
		};
		// #A1428: the host's visible pick in the registration pages panel (radio
		// wi_registration_template_default). Only wi_sync_registration_templates_selection() mirrors it into
		// default_registration_page, and only when the active[] array is posted — every other save path left
		// that field empty, so the funnel-slot fallback below handed out a page the host never chose.
		$wi_tpl_default = isset( $wd->wi_registration_template_default ) ? absint( $wd->wi_registration_template_default ) : 0;
		if ( $wi_tpl_default > 0 && $wi_tpl_default !== $wi_reg_broken_default
			&& $wi_reg_candidate_ok( $wi_tpl_default ) && ! $wi_reg_owned_by_other( $wi_tpl_default )
			&& $wi_reg_serve_ok( $wi_tpl_default ) ) {
			$memo[ $memo_key ] = $wi_tpl_default;
			return $wi_tpl_default;
		}
		// A page the host attached themselves beats one the wizard generated. custom_registration_page
		// holds what the registration pages panel offers as Active / Default fallback;
		// custom_registration_pages is the wizard's Template 1-3 slot list, and the slot list used to be
		// read first. So a campaign whose host had attached their own page still handed out Template 1 to
		// participants while the panel showed the attached page — staging campaign 28: panel 557, grid and
		// mail 548, which is exactly the divergence the page role guard reports as red.
		//
		// Only an attachment that is NOT itself one of the wizard slots counts as the host's own choice.
		// Most campaigns carry the same Template 1-3 ids in both fields (staging campaign 176: both lists
		// are 3838/3840/3842), and there nothing was ever attached by hand — those keep the old order,
		// first valid slot wins, so their address does not move.
		$_wi_slot_ids = array();
		if ( ! empty( $wd->custom_registration_pages ) ) {
			foreach ( (array) $wd->custom_registration_pages as $_wi_slot_probe ) {
				$_wi_slot_probe = (array) $_wi_slot_probe;
				if ( ! empty( $_wi_slot_probe['page_id'] ) ) {
					$_wi_slot_ids[] = absint( $_wi_slot_probe['page_id'] );
				}
			}
		}
		$_wi_attached = isset( $wd->custom_registration_page ) ? $wd->custom_registration_page : array();
		if ( is_object( $_wi_attached ) ) {
			$_wi_attached = (array) $_wi_attached;
		}
		$_wi_attached = array_values( array_filter( array_map( 'absint', (array) $_wi_attached ) ) );
		$_wi_own      = array_values( array_diff( $_wi_attached, $_wi_slot_ids ) );
		if ( ! empty( $_wi_own ) ) {
			// custom_registration_page ist die ausdrückliche Wahl des Hosts, deshalb prüft die
			// gewöhnliche Kette hier keinen Besitz (Scheibe A, Falle 2: sonst verschiebt sich die
			// Adresse gesunder Kampagnen). Im Ersatzfall gilt die Regel des Plans: ein Kandidat,
			// der einer fremden Kampagne gehört, darf nicht ausgeliefert werden (Kampagne 18 führt
			// 299 von Kampagne 17 und 249 von Kampagne 29 in dieser Liste). Prüfbericht
			// 2026-11-11, Fund 1.
			$_wi_own_pick = $wi_reg_pick( $_wi_own, $wi_reg_broken_default > 0, $wi_reg_broken_default > 0 );
			if ( $_wi_own_pick > 0 ) {
				$memo[ $memo_key ] = $_wi_own_pick;
				return $_wi_own_pick;
			}
		}
		// Funnel slots (HC/GB): when default is unset/trashed, use first valid page_id from custom_registration_pages.
		if ( ! empty( $wd->custom_registration_pages ) ) {
			foreach ( (array) $wd->custom_registration_pages as $_wi_crp_slot ) {
				$_wi_crp_slot = is_object( $_wi_crp_slot ) ? (array) $_wi_crp_slot : (array) $_wi_crp_slot;
				$_wi_crp_pid = isset( $_wi_crp_slot['page_id'] ) ? absint( $_wi_crp_slot['page_id'] ) : 0;
				if ( $_wi_crp_pid > 0 && $_wi_crp_pid !== $wi_reg_broken_default
					&& $wi_reg_candidate_ok( $_wi_crp_pid ) && ! $wi_reg_owned_by_other( $_wi_crp_pid )
					&& $wi_reg_serve_ok( $_wi_crp_pid ) ) {
					$memo[ $memo_key ] = $_wi_crp_pid;
					return $_wi_crp_pid;
				}
			}
		}
		$cr = isset( $wd->custom_registration_page ) ? $wd->custom_registration_page : array();
		if ( is_object( $cr ) ) {
			$cr = (array) $cr;
		}
		$cr = array_filter( array_map( 'absint', (array) $cr ) );
		if ( empty( $cr ) ) {
			$out = $wi_reg_broken_default > 0 ? (int) $wi_reg_broken_default : 0;
			$memo[ $memo_key ] = $out;
			return $out;
		}
		// Dieselbe Regel wie oben: in der gewöhnlichen Kette entscheidet der eine Griff (kein
		// Besitz-Test), im Ersatzfall wird der Besitz geprüft und die Suche geht über die übrigen
		// Seiten dieser Liste weiter (Prüfbericht 2026-11-11, Fund 1).
		$out = $wi_reg_pick( $cr, $wi_reg_broken_default > 0, $wi_reg_broken_default > 0 );
		if ( $out <= 0 ) {
			$out = (int) $wi_reg_broken_default;
		}
		$memo[ $memo_key ] = $out;
		return $out;
	}
}

if ( ! function_exists( 'wi_router_flush_default_registration_page_memo' ) ) {
	/**
	 * Clear wi_get_default_registration_page_id_for_campaign()'s request memo when the matching
	 * campaign option is written — mirrors WebinarignitionManager::webinarignition_flush_webinar_data_cache(),
	 * which does the same for its own campaign-data cache on the same three hooks.
	 *
	 * @param string $option_name Option name from the triggering hook.
	 * @return void
	 */
	function wi_router_flush_default_registration_page_memo( $option_name ) {
		$option_name = (string) $option_name;
		if ( 0 !== strpos( $option_name, 'webinarignition_campaign_' ) ) {
			return;
		}
		$id = (int) substr( $option_name, strlen( 'webinarignition_campaign_' ) );
		if ( ! isset( $GLOBALS['wi_router_default_reg_page_memo'] ) || ! is_array( $GLOBALS['wi_router_default_reg_page_memo'] ) ) {
			return;
		}
		// Zwei Einträge je Kampagne (ausgeliefert / gespeichert), dazu alte Schlüssel ohne Zusatz.
		$prefix = $id . ':';
		foreach ( array_keys( $GLOBALS['wi_router_default_reg_page_memo'] ) as $key ) {
			if ( (int) $key === $id || 0 === strpos( (string) $key, $prefix ) ) {
				unset( $GLOBALS['wi_router_default_reg_page_memo'][ $key ] );
			}
		}
	}
}
add_action( 'updated_option', 'wi_router_flush_default_registration_page_memo' );
add_action( 'added_option', 'wi_router_flush_default_registration_page_memo' );
add_action( 'deleted_option', 'wi_router_flush_default_registration_page_memo' );

if ( ! function_exists( 'wi_campaign_custom_registration_pages_empty' ) ) {
	/**
	 * True when the serialized custom_registration_pages structure is empty (classic / pre–block-export webinars).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_campaign_custom_registration_pages_empty( $campaign_id ) {
		if ( ! class_exists( 'WebinarignitionManager' ) ) {
			return true;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( (int) $campaign_id );
		if ( empty( $wd ) || ! is_object( $wd ) || ! isset( $wd->custom_registration_pages ) ) {
			return true;
		}
		$crp = $wd->custom_registration_pages;
		if ( empty( $crp ) ) {
			return true;
		}
		if ( is_object( $crp ) ) {
			$crp = json_decode( wp_json_encode( $crp ), true );
		}
		if ( ! is_array( $crp ) ) {
			return true;
		}
		foreach ( $crp as $v ) {
			if ( ! empty( $v ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_get_any_registration_page_id_for_campaign' ) ) {
	/**
	 * First usable registration Page ID: default_registration_page / custom_registration_page, else any WI-numbered reg page.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Post ID or 0.
	 */
	function wi_get_any_registration_page_id_for_campaign( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		$pid = wi_get_default_registration_page_id_for_campaign( $campaign_id );
		if ( $pid > 0 ) {
			return $pid;
		}
		$posts = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $campaign_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => 'webinarignition_registration_page_number',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return ! empty( $posts[0] ) ? (int) $posts[0] : 0;
	}
}

if ( ! function_exists( 'wi_campaign_collected_page_ids_for_inference' ) ) {
	/**
	 * All WP posts tied to a campaign (storage, default reg, and meta-linked pages).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int[] Unique post IDs.
	 */
	function wi_campaign_collected_page_ids_for_inference( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		$ids         = array();
		if ( $campaign_id <= 0 ) {
			return $ids;
		}
		$storage = wi_resolve_page_mode_storage_post_id( $campaign_id );
		if ( $storage > 0 ) {
			$ids[] = $storage;
		}
		// Nur der gespeicherte Stand: diese Liste dient der Typ-/Modus-Erkennung, nicht der Auslieferung.
		$def = wi_get_default_registration_page_id_for_campaign( $campaign_id, false );
		if ( $def > 0 ) {
			$ids[] = $def;
		}
		$any = wi_get_any_registration_page_id_for_campaign( $campaign_id );
		if ( $any > 0 ) {
			$ids[] = $any;
		}
		$linked = get_posts(
			array(
				'post_type'              => array( 'page', 'wi_webinar' ),
				'post_status'            => 'any',
				'posts_per_page'         => 100,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'OR',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $campaign_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'   => 'webinarignitionx_meta_box_select',
						'value' => $campaign_id,
						'type'  => 'NUMERIC',
					),
				),
			)
		);
		foreach ( $linked as $p ) {
			$ids[] = (int) $p;
		}
		return array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	}
}

if ( ! function_exists( 'wi_campaign_any_linked_page_suggests_gutenberg' ) ) {
	/**
	 * True if any collected WI-linked post looks like Gutenberg / block-template flow.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_campaign_any_linked_page_suggests_gutenberg( $campaign_id ) {
		foreach ( wi_campaign_collected_page_ids_for_inference( $campaign_id ) as $pid ) {
			if ( wi_post_suggests_gutenberg_registration( $pid ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_post_suggests_gutenberg_registration' ) ) {
	/**
	 * True when a WI-linked post uses blocks, WI shortcodes, or webinar block theme templates.
	 *
	 * @param int $post_id Post ID (page or wi_webinar).
	 * @return bool
	 */
	function wi_post_suggests_gutenberg_registration( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		if ( ! in_array( $post->post_type, array( 'page', 'wi_webinar' ), true ) ) {
			return false;
		}
		$content = (string) $post->post_content;
		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
			return true;
		}
		if ( false !== strpos( $content, '[wi_webinar_block' ) ) {
			return true;
		}
		$tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
		if ( $tpl !== '' ) {
			if ( false !== stripos( $tpl, 'webinar-registration' ) || false !== stripos( $tpl, 'page-webinar-registration' ) ) {
				return true;
			}
			if ( false !== stripos( $tpl, 'thank' ) && false !== stripos( $tpl, 'webinar' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_get_normalized_page_path' ) ) {
	/**
	 * Lowercase path segment of a post permalink for stable comparisons (no query string).
	 *
	 * @param int $post_id Post ID.
	 * @return string Empty if not resolvable.
	 */
	function wi_get_normalized_page_path( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! get_post( $post_id ) instanceof WP_Post ) {
			return '';
		}
		$url = get_permalink( $post_id );
		if ( ! is_string( $url ) || $url === '' ) {
			return '';
		}
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! is_string( $path ) || $path === '' ) {
			return '';
		}
		return untrailingslashit( strtolower( $path ) );
	}
}

if ( ! function_exists( 'wi_campaign_reg_paths_look_like_classic_wi_numbered_set' ) ) {
	/**
	 * True when all registration permalinks follow the TRUE legacy WI pattern:
	 * /registration-{N}-for-webinar-{webinar_id}
	 *
	 * This is the auto-generated URL pattern from early WI versions.
	 * Modern GB webinars use custom slugs like /marketing-slug-register-now-1
	 * which should NOT be treated as classic legacy.
	 *
	 * @param int[] $reg_ids Registration page IDs.
	 * @return bool
	 */
	function wi_campaign_reg_paths_look_like_classic_wi_numbered_set( array $reg_ids ) {
		$paths = array();
		foreach ( $reg_ids as $pid ) {
			$p = wi_get_normalized_page_path( (int) $pid );
			if ( $p !== '' ) {
				$paths[] = $p;
			}
		}
		if ( count( $paths ) < 2 ) {
			return false;
		}
		foreach ( $paths as $p ) {
			// Only the true legacy pattern: /registration-N-for-webinar-M
			// Note: -register-now-N with custom slugs is GB, not legacy
			$classic_registration_n = (bool) preg_match( '#/registration-\d+-for-webinar-\d+$#', $p );
			if ( ! $classic_registration_n ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'wi_campaign_db_created_timestamp' ) ) {
	/**
	 * Created date from webinarignition list table (same source as admin “Created:” line).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int Unix timestamp or 0 if unknown.
	 */
	function wi_campaign_db_created_timestamp( $campaign_id ) {
		global $wpdb;

		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 0;
		}
		$created = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT created FROM {$wpdb->prefix}webinarignition WHERE ID = %d",
				$campaign_id
			)
		);
		if ( empty( $created ) || ! is_string( $created ) ) {
			return 0;
		}
		$ts = strtotime( $created );
		return ( $ts > 0 ) ? (int) $ts : 0;
	}
}

if ( ! function_exists( 'wi_campaign_has_explicit_gb_configuration' ) ) {
	/**
	 * True when campaign has explicit Gutenberg configuration:
	 * - fe_template = 'gb'
	 * - _wi_page_mode = 'gutenberg' explicitly stored
	 *
	 * This is the primary GB indicator.
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Pass-through to wi_get_campaign_type() (default true).
	 * @return bool
	 */
	function wi_campaign_has_explicit_gb_configuration( $campaign_id, $persist = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( function_exists( 'wi_get_campaign_type' ) ) {
			return 'gb' === wi_get_campaign_type( $campaign_id, $persist );
		}
		return false;
	}
}

if ( ! function_exists( 'wi_campaign_treated_as_modern_gb' ) ) {
	/**
	 * Content-based GB detection (replaces date-based heuristic).
	 *
	 * Returns true ONLY when explicit GB configuration exists:
	 * - fe_template = 'gb'
	 * - _wi_page_mode = 'gutenberg' explicitly stored
	 *
	 * Note: custom_registration_pages is NOT a reliable GB indicator.
	 * Classic multi-step registration URLs with custom_registration_pages
	 * should still be treated as Legacy if no explicit GB config exists.
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Pass-through to wi_get_campaign_type() (default true).
	 * @return bool
	 */
	function wi_campaign_treated_as_modern_gb( $campaign_id, $persist = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}

		// Only explicit GB configuration counts
		return wi_campaign_has_explicit_gb_configuration( $campaign_id, $persist );
	}
}

if ( ! function_exists( 'wi_campaign_numbered_registration_page_ids' ) ) {
	/**
	 * All Page IDs that are WI-numbered registration pages for this campaign.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int[]
	 */
	function wi_campaign_numbered_registration_page_ids( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'any',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => 'webinarignitionx_webinar_id',
						'value' => $campaign_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'     => 'webinarignition_registration_page_number',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		return array_map( 'absint', $posts );
	}
}

if ( ! function_exists( 'wi_campaign_registration_page_ids_for_url_inference' ) ) {
	/**
	 * Page IDs to inspect for “one base URL (legacy) vs multiple reg slugs (Gutenberg)” heuristics.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return int[]
	 */
	function wi_campaign_registration_page_ids_for_url_inference( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return array();
		}
		$ids = array();
		// Modus-/Typ-Erkennung liest den gespeicherten Stand, nicht die ausgelieferte Ersatzseite:
		// ein Ersatz für ein fehlendes Formular darf die Kampagnenart nicht umschreiben.
		$def = wi_get_default_registration_page_id_for_campaign( $campaign_id, false );
		if ( $def > 0 ) {
			$ids[] = $def;
		}
		$wd = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
		if ( ! empty( $wd ) && is_object( $wd ) && ! empty( $wd->custom_registration_page ) ) {
			$cr = $wd->custom_registration_page;
			if ( is_object( $cr ) ) {
				$cr = (array) $cr;
			}
			foreach ( array_map( 'absint', (array) $cr ) as $pid ) {
				if ( $pid > 0 ) {
					$ids[] = $pid;
				}
			}
		}
		foreach ( wi_campaign_numbered_registration_page_ids( $campaign_id ) as $pid ) {
			if ( $pid > 0 ) {
				$ids[] = $pid;
			}
		}
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		$valid = array();
		foreach ( $ids as $pid ) {
			if ( get_post( $pid ) instanceof WP_Post ) {
				$valid[] = $pid;
			}
		}
		return $valid;
	}
}

if ( ! function_exists( 'wi_campaign_url_corroborates_gutenberg_pages' ) ) {
	/**
	 * True when block/template/meta signals indicate Gutenberg (not URL layout alone).
	 * Non-empty custom_registration_pages alone corroborates GB only when wi_get_campaign_type() is gb.
	 *
	 * @param int   $campaign_id Campaign id.
	 * @param int[] $reg_ids     Registration page IDs to scan first.
	 * @param bool  $persist     Pass-through to wi_get_campaign_type() (default true).
	 * @return bool
	 */
	function wi_campaign_url_corroborates_gutenberg_pages( $campaign_id, array $reg_ids, $persist = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		// Plural slots are also used for HC external registration pages — do not count as GB
		// corroboration unless the persisted campaign family is GB (same as wi_get_page_mode()).
		if (
			! wi_campaign_custom_registration_pages_empty( $campaign_id )
			&& function_exists( 'wi_get_campaign_type' )
			&& 'gb' === wi_get_campaign_type( $campaign_id, $persist )
		) {
			return true;
		}
		$check_pid = static function ( $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 || ! get_post( $pid ) instanceof WP_Post ) {
				return false;
			}
			if ( 'gutenberg' === get_post_meta( $pid, '_wi_page_mode', true ) ) {
				return true;
			}
			$content = (string) get_post( $pid )->post_content;
			if ( function_exists( 'has_blocks' ) && has_blocks( $content ) ) {
				return true;
			}
			if ( false !== strpos( $content, '[wi_webinar_block' ) ) {
				return true;
			}
			return false;
		};
		foreach ( $reg_ids as $pid ) {
			if ( $check_pid( (int) $pid ) ) {
				return true;
			}
		}
		foreach ( wi_campaign_collected_page_ids_for_inference( $campaign_id ) as $pid ) {
			if ( $check_pid( (int) $pid ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'wi_campaign_url_structure_suggests_legacy' ) ) {
	/**
	 * Classic single-base URL: one registration slug matches storage (or storage is the reg page), and nothing looks like GB blocks.
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Pass-through to wi_campaign_treated_as_modern_gb() (default true).
	 * @return bool
	 */
	function wi_campaign_url_structure_suggests_legacy( $campaign_id, $persist = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( wi_campaign_treated_as_modern_gb( $campaign_id, $persist ) ) {
			return false;
		}
		$reg_ids = wi_campaign_registration_page_ids_for_url_inference( $campaign_id );
		if ( empty( $reg_ids ) ) {
			return false;
		}
		$paths = array();
		foreach ( $reg_ids as $pid ) {
			$p = wi_get_normalized_page_path( $pid );
			if ( $p !== '' ) {
				$paths[ $p ] = true;
			}
		}
		$unique = array_keys( $paths );
		if ( count( $unique ) !== 1 ) {
			return false;
		}
		$storage_id = wi_resolve_page_mode_storage_post_id( $campaign_id );
		$reg_path   = $unique[0];
		if ( $storage_id > 0 ) {
			if ( in_array( (int) $storage_id, $reg_ids, true ) ) {
				// Storage post is one of the registration pages (shared base).
			} else {
				$storage_path = wi_get_normalized_page_path( $storage_id );
				if ( $storage_path === '' || $reg_path !== $storage_path ) {
					return false;
				}
			}
		}
		if ( wi_campaign_url_corroborates_gutenberg_pages( $campaign_id, $reg_ids, $persist ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_campaign_url_structure_suggests_gutenberg' ) ) {
	/**
	 * Permalink layout for flexible GB sites, only when URL signals agree with block/template/meta (or block-export map).
	 *
	 * - Multiple distinct registration paths **and** corroboration (blocks / _wi_page_mode / custom_registration_pages / linked scan).
	 * - Or one reg path that differs from storage path **and** same corroboration (avoids “wi_webinar + shortcode LP” false positives).
	 *
	 * @param int  $campaign_id Campaign id.
	 * @param bool $persist     Pass-through to wi_campaign_url_corroborates_gutenberg_pages() (default true).
	 * @return bool
	 */
	function wi_campaign_url_structure_suggests_gutenberg( $campaign_id, $persist = true ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		$reg_ids = wi_campaign_registration_page_ids_for_url_inference( $campaign_id );
		if ( empty( $reg_ids ) ) {
			return false;
		}
		$paths = array();
		foreach ( $reg_ids as $pid ) {
			$p = wi_get_normalized_page_path( $pid );
			if ( $p !== '' ) {
				$paths[ $p ] = true;
			}
		}
		$unique = array_keys( $paths );
		if ( count( $unique ) >= 2 ) {
			return wi_campaign_url_corroborates_gutenberg_pages( $campaign_id, $reg_ids, $persist );
		}
		if ( count( $unique ) !== 1 ) {
			return false;
		}
		$storage_id = wi_resolve_page_mode_storage_post_id( $campaign_id );
		if ( $storage_id <= 0 ) {
			return false;
		}
		$storage_path = wi_get_normalized_page_path( $storage_id );
		if ( $storage_path === '' ) {
			return false;
		}
		if ( $unique[0] === $storage_path ) {
			return false;
		}
		return wi_campaign_url_corroborates_gutenberg_pages( $campaign_id, $reg_ids, $persist );
	}
}

if ( ! function_exists( 'wi_get_page_mode' ) ) {
	/**
	 * Page mode for a webinar campaign.
	 * Reads _wi_page_mode from wi_webinar / main webinar storage, then from the default registration Page only (not arbitrary linked Pages).
	 * Legacy when there is no linked registration WP page and no custom_registration_pages map (tab3-only / hardcoded LP).
	 *
	 * @param int  $campaign_id WebinarIgnition campaign id (not necessarily a WP post id).
	 * @param bool $persist     Pass-through: when false, wi_get_campaign_type() reads without
	 *                          persisting (§29) — used by the read-only export payload.
	 * @return string 'legacy'|'gutenberg'|'gb_sc_custom'
	 */
	function wi_get_page_mode( $campaign_id, $persist = true ) {
		static $wi_page_mode_request_cache = array();

		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return 'legacy';
		}
		if ( isset( $wi_page_mode_request_cache[ $campaign_id ] ) ) {
			return $wi_page_mode_request_cache[ $campaign_id ];
		}

		// True tab3-only: no campaign storage post, no default reg id, no numbered reg pages, no block-export map.
		// Must NOT treat "default_registration_page unset" as tab3-only when wi_webinar_post_id_* still points at a Page.
		$has_numbered_reg = wi_campaign_has_registration_pages( $campaign_id );
		// Gespeicherter Stand: der Modus einer Kampagne hängt nicht daran, welche Seite gerade
		// ausgeliefert wird (Scheibe B, 2026-11-11).
		$default_reg_id   = wi_get_default_registration_page_id_for_campaign( $campaign_id, false );
		$storage_id       = wi_resolve_page_mode_storage_post_id( $campaign_id );
		if ( ! $has_numbered_reg && $default_reg_id <= 0 && $storage_id <= 0 && wi_campaign_custom_registration_pages_empty( $campaign_id ) ) {
			$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
			return 'legacy';
		}

		$storage_post_id = wi_resolve_page_mode_storage_post_id( $campaign_id );
		$mode            = '';
		if ( $storage_post_id > 0 && metadata_exists( 'post', $storage_post_id, '_wi_page_mode' ) ) {
			$mode = get_post_meta( $storage_post_id, '_wi_page_mode', true );
		}
		if ( '' === $mode || false === $mode ) {
			$default_reg_page = wi_get_default_registration_page_id_for_campaign( $campaign_id, false );
			if ( $default_reg_page > 0 && metadata_exists( 'post', $default_reg_page, '_wi_page_mode' ) ) {
				$mode = get_post_meta( $default_reg_page, '_wi_page_mode', true );
			}
		}

		if ( 'gb_sc_custom' === $mode ) {
			// Runtime: HC Bootstrap campaigns can carry stale gb_sc_custom on wi_webinar / default reg page
			// (e.g. Classic→Gutenberg migration + webinarignition_has_sc_page) — that breaks HC LP field merge
			// and tab3 reduced-settings UI. HC campaigns must use legacy at campaign scope.
			if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $campaign_id, $persist ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
				return 'legacy';
			}
			$wi_page_mode_request_cache[ $campaign_id ] = 'gb_sc_custom';
			return 'gb_sc_custom';
		}

		if ( 'gutenberg' === $mode ) {
			$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
			return 'gutenberg';
		}

		if ( 'legacy' === $mode ) {
			$reg_ids_meta = wi_campaign_registration_page_ids_for_url_inference( $campaign_id );
			// Classic multi-step URLs + old campaigns: keep stored legacy. Recent webinars skip this (GB uses same URL pattern).
			if ( ! wi_campaign_treated_as_modern_gb( $campaign_id, $persist ) && wi_campaign_reg_paths_look_like_classic_wi_numbered_set( $reg_ids_meta ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
				return 'legacy';
			}
			// Stale legacy on wi_webinar while tab3 uses distinct marketing reg slugs + GB signals — upgrade to gutenberg.
			if ( wi_campaign_url_structure_suggests_gutenberg( $campaign_id, $persist ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
				return 'gutenberg';
			}
			$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
			return 'legacy';
		}

		// No / unknown meta: infer GB for existing campaigns (meta was added later; many GB sites never stored _wi_page_mode).
		if ( '' === $mode || false === $mode ) {
			$reg_ids_empty = wi_campaign_registration_page_ids_for_url_inference( $campaign_id );
			if ( ! wi_campaign_treated_as_modern_gb( $campaign_id, $persist ) && wi_campaign_reg_paths_look_like_classic_wi_numbered_set( $reg_ids_empty ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
				return 'legacy';
			}
			if ( wi_campaign_url_structure_suggests_legacy( $campaign_id, $persist ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
				return 'legacy';
			}
			if ( wi_campaign_url_structure_suggests_gutenberg( $campaign_id, $persist ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
				return 'gutenberg';
			}
			// Non-empty custom_registration_pages alone is valid for HC; only treat as GB campaign mode
			// when persisted campaign type is GB (matches wi_campaign_treated_as_modern_gb + admin suffix).
			if (
				! wi_campaign_custom_registration_pages_empty( $campaign_id )
				&& function_exists( 'wi_get_campaign_type' )
				&& 'gb' === wi_get_campaign_type( $campaign_id, $persist )
			) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
				return 'gutenberg';
			}
			$any_reg = wi_get_any_registration_page_id_for_campaign( $campaign_id );
			if ( $any_reg > 0 && wi_post_suggests_gutenberg_registration( $any_reg ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
				return 'gutenberg';
			}
			if ( wi_campaign_any_linked_page_suggests_gutenberg( $campaign_id ) ) {
				$wi_page_mode_request_cache[ $campaign_id ] = 'gutenberg';
				return 'gutenberg';
			}
			$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
			return 'legacy';
		}

		$wi_page_mode_request_cache[ $campaign_id ] = 'legacy';
		return 'legacy';
	}
}

if ( ! function_exists( 'wi_apply_campaign_page_mode' ) ) {
	/**
	 * Persist template mode on the campaign storage post (wi_webinar) and avoid wrong fallback from linked pages.
	 *
	 * @param int    $campaign_id     WebinarIgnition campaign id.
	 * @param string $mode            'legacy' or 'gutenberg'.
	 * @param int[]  $linked_page_ids Registration / thank-you page IDs — _wi_page_mode removed when $mode is legacy so stray page meta cannot force GB.
	 * @return void
	 */
	function wi_apply_campaign_page_mode( $campaign_id, $mode, array $linked_page_ids = array() ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return;
		}
		if ( ! in_array( $mode, wi_valid_page_modes(), true ) ) {
			$mode = 'legacy';
		}
		$storage = wi_resolve_page_mode_storage_post_id( $campaign_id );
		if ( $storage > 0 ) {
			update_post_meta( $storage, '_wi_page_mode', $mode );
		}
		if ( 'legacy' !== $mode ) {
			return;
		}
		foreach ( $linked_page_ids as $pid ) {
			$pid = (int) $pid;
			if ( $pid > 0 ) {
				delete_post_meta( $pid, '_wi_page_mode' );
			}
		}
	}
}

if ( ! function_exists( 'wi_page_mode_from_import_object' ) ) {
	/**
	 * Read wi_page_mode from exported JSON; default legacy for old exports without the key.
	 *
	 * @param object|null $webinar Decoded import object.
	 * @return string 'legacy'|'gutenberg'
	 */
	function wi_page_mode_from_import_object( $webinar ) {
		if ( is_object( $webinar ) && isset( $webinar->wi_page_mode ) ) {
			$m = sanitize_text_field( (string) $webinar->wi_page_mode );
			if ( in_array( $m, wi_valid_page_modes(), true ) ) {
				return $m;
			}
		}
		return 'legacy';
	}
}

if ( ! function_exists( 'wi_admin_gutenberg_asset_profile_label' ) ) {
	/**
	 * For Gutenberg-mode campaigns: distinguish native block-theme rendering vs TT25/classic asset bridge.
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string Translated short label (no leading space).
	 */
	function wi_admin_gutenberg_asset_profile_label( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return __( 'GB TT25 & content', 'webinar-ignition' );
		}

		$fse = class_exists( 'WebinarIgnition_Theme_Manager' ) && WebinarIgnition_Theme_Manager::active_theme_is_fse();
		if ( ! $fse ) {
			return __( 'GB TT25 & content', 'webinar-ignition' );
		}

		$reg_id = 0;
		if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			$reg_id = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
		}

		if ( $reg_id > 0 && function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $reg_id ) ) {
			return __( 'GB TT25 & content', 'webinar-ignition' );
		}

		return __( 'GB content only', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_campaign_gutenberg_has_flexible_registration_urls' ) ) {
	/**
	 * True when mode is gutenberg and registration uses several distinct marketing slugs (not classic WI …-register-now-N / registration-N-for-webinar).
	 *
	 * @param int $campaign_id Campaign id.
	 * @return bool
	 */
	function wi_campaign_gutenberg_has_flexible_registration_urls( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! function_exists( 'wi_get_page_mode' ) || 'gutenberg' !== wi_get_page_mode( $campaign_id ) ) {
			return false;
		}
		$reg_ids = wi_campaign_registration_page_ids_for_url_inference( $campaign_id );
		if ( empty( $reg_ids ) ) {
			return false;
		}
		if ( wi_campaign_reg_paths_look_like_classic_wi_numbered_set( $reg_ids ) ) {
			return false;
		}
		$paths = array();
		foreach ( $reg_ids as $pid ) {
			$p = wi_get_normalized_page_path( (int) $pid );
			if ( $p !== '' ) {
				$paths[ $p ] = true;
			}
		}
		return count( $paths ) >= 2;
	}
}

if ( ! function_exists( 'wi_admin_template_structure_suffix' ) ) {
	/**
	 * Admin-only compact label after "Created: ...".
	 *
	 * @param int $campaign_id Campaign id.
	 * @return string e.g. " (HC)", " (HC + Custom SC)", " (GB)" or " (GB + Custom SC)".
	 */
	function wi_admin_template_structure_suffix( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return ' (' . __( 'HC', 'webinar-ignition' ) . ')';
		}
		if ( function_exists( 'wi_admin_campaign_type_badge_label' ) ) {
			return ' (' . wi_admin_campaign_type_badge_label( $campaign_id ) . ')';
		}
		if ( ! function_exists( 'wi_get_page_mode' ) ) {
			return ' (' . __( 'HC', 'webinar-ignition' ) . ')';
		}

		$_campaign_mode = wi_get_page_mode( $campaign_id );
		return ' (' . ( 'gutenberg' === $_campaign_mode ? __( 'GB', 'webinar-ignition' ) : __( 'HC', 'webinar-ignition' ) ) . ')';
	}
}

if ( ! function_exists( 'wi_router_gb_main_page_without_wi_surface' ) ) {
	/**
	 * Whether a GB campaign's MAIN page is an empty container WI renders no surface on.
	 *
	 * This is the "HC artifact" shape: a modern (GB) campaign whose main page is mode
	 * none/'' — no [wi_webinar_block], no layout builder. The legacy HC registration
	 * fallback (registration-tpl-01) must never run on it, whether or not the campaign
	 * has a separate registration page to send visitors to.
	 *
	 * Lives here, in always-loaded wi-router.php, because THREE callers need it in different
	 * request contexts: the frontend renderer (inc/lp/class-wi-router-gb.php, frontend only),
	 * wi_render_registration() (safety net) and the admin dashboard alarm
	 * (wi_setup_checklist_registration_artifact(), wp-admin — where class-wi-router-gb.php is
	 * NOT loaded). Read-only, repeats the wi_is_gb check itself.
	 *
	 * @param int $post_id     Page ID.
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	function wi_router_gb_main_page_without_wi_surface( $post_id, $campaign_id ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id < 1 || $campaign_id < 1 ) {
			return false;
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_page_is_campaign_main_page' ) || ! wi_page_is_campaign_main_page( $post_id, $campaign_id ) ) {
			return false;
		}
		if ( ! function_exists( 'wi_get_page_mode_for_post' ) ) {
			return false;
		}
		$mode = (string) wi_get_page_mode_for_post( $post_id, $campaign_id );
		if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			$mode = (string) wi_hc_lp_coerce_registration_context_mode( $post_id, $campaign_id, $mode );
		}
		if ( ! in_array( $mode, array( 'none', '' ), true ) ) {
			return false;
		}
		$raw = (string) get_post_field( 'post_content', $post_id, 'raw' );
		if ( preg_match( '/\\[\\s*wi_webinar_block\\b/i', $raw ) ) {
			return false;
		}
		if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
			return false;
		}
		return true;
	}
}

if ( ! function_exists( 'wi_router_gb_main_page_registration_target' ) ) {
	/**
	 * Where a GB main container without any WI surface should send the participant (0 = nowhere).
	 *
	 * Same resolution order the rest of the system already uses for the opt-in URL, so the main
	 * page can never disagree with the link the host shares:
	 *   1. the explicitly stored default_registration_page (98 of 99 staging GB main pages),
	 *   2. wi_get_default_registration_page_id_for_campaign() (gated: role, status, ownership),
	 *   3. wi_campaign_linked_registration_page_id() (first selected custom page).
	 *
	 * A candidate that IS the main page itself, is not a page, or does not exist is skipped, so
	 * this can never redirect a page to itself. Read-only.
	 *
	 * @param int         $post_id      Main page id.
	 * @param int         $campaign_id  Campaign id.
	 * @param object|null $webinar_data Optional pre-loaded campaign object.
	 * @return int Target page id, 0 when there is nothing to send the participant to.
	 */
	function wi_router_gb_main_page_registration_target( $post_id, $campaign_id, $webinar_data = null ) {
		$post_id     = absint( $post_id );
		$campaign_id = absint( $campaign_id );
		if ( $post_id < 1 || $campaign_id < 1 ) {
			return 0;
		}
		$is_separate_page = static function ( $candidate_id ) use ( $post_id ) {
			$candidate_id = absint( $candidate_id );
			return $candidate_id > 0 && $candidate_id !== $post_id && 'page' === get_post_type( $candidate_id );
		};

		$def = ( is_object( $webinar_data ) && isset( $webinar_data->default_registration_page ) )
			? absint( $webinar_data->default_registration_page )
			: 0;
		if ( $is_separate_page( $def ) ) {
			return $def;
		}
		if ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			$resolved = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
			if ( $is_separate_page( $resolved ) ) {
				return $resolved;
			}
		}
		if ( function_exists( 'wi_campaign_linked_registration_page_id' ) ) {
			$linked = (int) wi_campaign_linked_registration_page_id( $campaign_id, $webinar_data );
			if ( $is_separate_page( $linked ) ) {
				return $linked;
			}
		}
		return 0;
	}
}

if ( ! function_exists( 'wi_render_registration' ) ) {
	/**
	 * Include registration body template. Call from webinarignition_display_registration_page() only.
	 * Uses caller scope via $scope so legacy tpl-01/02/03 keep working.
	 *
	 * Gutenberg: always loads inc/lp/blocks/registration-gutenberg.php (placeholder until blocks exist).
	 *
	 * @param array  $scope                  Use get_defined_vars() from the caller.
	 * @param int    $webinar_id             Webinar id.
	 * @param string $legacy_template_number '01'|'02'|'03' from existing fe_template map.
	 * @return void
	 */
	function wi_render_registration( array $scope, $webinar_id, $legacy_template_number ) {
		$webinar_id             = (int) $webinar_id;
		$legacy_template_number = is_string( $legacy_template_number ) ? $legacy_template_number : '01';

		extract( $scope, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract

		// Safety net: the legacy registration body (tpl-01/02/03) belongs to the HC special path
		// only — HC-typed campaign with the legacy pipeline on (same truth as the body and asset
		// gate). A GB/native page must never receive it, even when a caller reaches this renderer
		// directly.
		if ( function_exists( 'wi_hc_legacy_should_render' ) && ! wi_hc_legacy_should_render( $webinar_id ) ) {
			return;
		}

		$_wi_render_mode = wi_get_page_mode_for_post( (int) get_the_ID(), $webinar_id );
		if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
			$_wi_render_mode = wi_hc_lp_coerce_registration_context_mode( (int) get_the_ID(), $webinar_id, $_wi_render_mode );
		}
		// Match template_include: gb_sc_custom with no [wi_webinar_block] and no layout builder → HC shell (HC campaigns only).
		if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_render_mode ) ) {
			$_wi_rraw = (string) get_post_field( 'post_content', (int) get_the_ID(), 'raw' );
			if (
				function_exists( 'wi_campaign_uses_hc_bootstrap' )
				&& wi_campaign_uses_hc_bootstrap( $webinar_id )
				&& ! preg_match( '/\\[\\s*wi_webinar_block\\b/i', $_wi_rraw )
				&& ! ( function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( (int) get_the_ID() ) )
			) {
				$_wi_render_mode = 'legacy';
			}
		}

		if ( wi_is_gb_sc_mode( $_wi_render_mode ) ) {
			// GB SC modes: WI does not render anything — the shortcode on the page handles output.
			return;
		}

		if ( 'gutenberg' === $_wi_render_mode ) {
			include WEBINARIGNITION_PATH . 'inc/lp/blocks/registration-gutenberg.php';
			return;
		}

		// Safety net for the HC artifact: a GB main container that is an empty page (mode
		// none/'') must never receive the legacy HC registration body, even when a caller
		// reaches this renderer directly. The router already stops it; this is the second gate.
		if ( function_exists( 'wi_router_gb_main_page_without_wi_surface' )
			&& wi_router_gb_main_page_without_wi_surface( (int) get_the_ID(), $webinar_id ) ) {
			return;
		}

		$tpl_file = WEBINARIGNITION_PATH . 'inc/lp/registration-tpl-' . $legacy_template_number . '.php';
		if ( ! is_readable( $tpl_file ) ) {
			foreach ( array( '01', '02', '03' ) as $fallback_num ) {
				$candidate = WEBINARIGNITION_PATH . 'inc/lp/registration-tpl-' . $fallback_num . '.php';
				if ( is_readable( $candidate ) ) {
					include $candidate;
					return;
				}
			}
			return;
		}

		include $tpl_file;
	}
}

if ( ! function_exists( 'wi_get_thankyou_shell_page_mode' ) ) {
	/**
	 * Resolve page mode for thank-you shell (HC thankyou_cp vs block thankyou-gutenberg).
	 * Uses explicit GB config, per-post mode when the viewed page belongs to the campaign,
	 * URL heuristics, and — on dedicated TY permalinks — any linked page that looks GB.
	 *
	 * @param int $webinar_id Campaign / webinar id.
	 * @return string Mode: gutenberg|legacy|gb_sc_custom|…
	 */
	function wi_get_thankyou_shell_page_mode( $webinar_id ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 ) {
			return 'legacy';
		}

		if ( function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $webinar_id ) ) {
			return 'legacy';
		}

		if ( function_exists( 'wi_campaign_has_explicit_gb_configuration' ) && wi_campaign_has_explicit_gb_configuration( $webinar_id ) ) {
			return 'gutenberg';
		}

		$mode = wi_get_page_mode( $webinar_id );

		if ( is_singular() ) {
			$post_id = (int) get_queried_object_id();
			if ( $post_id > 0 ) {
				$cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
				if ( ! $cid ) {
					$cid = (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true );
				}
				if ( $cid === $webinar_id ) {
					$mode = wi_get_page_mode_for_post( $post_id, $webinar_id );
				}
			}
		}

		if ( 'gutenberg' !== $mode && function_exists( 'wi_campaign_url_structure_suggests_gutenberg' ) && wi_campaign_url_structure_suggests_gutenberg( $webinar_id ) ) {
			return 'gutenberg';
		}

		if (
			'gutenberg' !== $mode
			&& is_singular()
			&& function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' )
			&& wi_is_wi_dedicated_thank_you_wp_page( (int) get_queried_object_id() )
			&& function_exists( 'wi_campaign_any_linked_page_suggests_gutenberg' )
			&& wi_campaign_any_linked_page_suggests_gutenberg( $webinar_id )
		) {
			return 'gutenberg';
		}

		return $mode;
	}
}

if ( ! function_exists( 'wi_render_thankyou' ) ) {
	/**
	 * Include thank-you template (live or preview).
	 *
	 * Gutenberg: inc/lp/blocks/thankyou/thankyou-gutenberg.php or thankyou-gutenberg-preview.php (preview).
	 *
	 * @param int  $webinar_id Webinar id.
	 * @param bool $preview    True => preview template.
	 * @return bool True when a TY shell template was included.
	 */
	function wi_render_thankyou( $webinar_id, $preview = false ) {
		$webinar_id = (int) $webinar_id;
		if ( $webinar_id <= 0 || ! class_exists( 'WebinarignitionManager' ) ) {
			return false;
		}
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		if ( empty( $webinar_data ) ) {
			return false;
		}

		// DANKE-FLÄCHE IN DER KAMPAGNEN-SPRACHE (Tobias 2026-10-02): dieser Renderer wird von
		// mehreren Stellen gerufen, von denen nicht jede die Sprache vorher setzt. Der vorhandene,
		// idempotente Arm garantiert, dass jede Danke-Fläche (HC-Shell wie Gutenberg-Shell) in der
		// Webinar-Sprache rendert — unabhängig vom Aufrufer und ohne URL-Parameter. Ist bereits
		// eine Teilnehmer-Sprache gesetzt, bleibt sie unverändert.
		WebinarignitionManager::webinarignition_arm_participant_campaign_locale( $webinar_data );

		if ( is_singular( 'page' ) && function_exists( 'wi_ty_redirect_to_admin_custom_thankyou_if_needed' ) ) {
			wi_ty_redirect_to_admin_custom_thankyou_if_needed( $webinar_data, $webinar_id );
			$_wi_custom_ty = ! empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0;
			if ( $_wi_custom_ty > 0 && (int) get_queried_object_id() !== $_wi_custom_ty ) {
				if ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
					$_wi_ty_lid = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '';
					$_wi_ty_target = webinarignition_get_thankyou_confirmed_url( $webinar_data, $_wi_ty_lid );
					if ( '' !== (string) $_wi_ty_target ) {
						wp_safe_redirect( $_wi_ty_target );
						exit;
					}
				}
				return false;
			}
		}
		$_wi_dbg_gb_native = function_exists( 'wi_ty_should_render_native_gb_page' ) ? (bool) wi_ty_should_render_native_gb_page( $webinar_id, $webinar_data ) : false;
		if ( $_wi_dbg_gb_native ) {
			return false;
		}
		$_wi_ty_page_id = function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ? (int) wi_resolve_campaign_thankyou_page_id( $webinar_data ) : 0;
		if ( $_wi_ty_page_id > 0 && function_exists( 'wi_ty_is_native_render_mode' ) && function_exists( 'wi_get_page_mode_for_post' ) ) {
			$_wi_ty_mode = wi_get_page_mode_for_post( $_wi_ty_page_id, $webinar_id );
			$_wi_dbg_is_native = (bool) wi_ty_is_native_render_mode( $_wi_ty_mode );
			$_wi_dbg_qid       = is_singular( 'page' ) ? (int) get_queried_object_id() : 0;
			$_wi_dbg_queried_is_ty = ( $_wi_dbg_qid > 0 && $_wi_dbg_qid === $_wi_ty_page_id );
			// Only bail when the queried page IS the resolved native TY page.
			// Otherwise (e.g. alternate registration slug for the same campaign)
			// the active theme has no TY blocks for this URL, so render the WI shell.
			if ( $_wi_dbg_is_native && $_wi_dbg_queried_is_ty ) {
				return false;
			}
		}

		$shell_mode = function_exists( 'wi_get_thankyou_shell_page_mode' )
			? wi_get_thankyou_shell_page_mode( $webinar_id )
			: wi_get_page_mode( $webinar_id );

		$use_gutenberg_ty = ( 'gutenberg' === $shell_mode )
			|| ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $shell_mode ) );
		if ( $use_gutenberg_ty ) {
			if ( $preview ) {
				include WEBINARIGNITION_PATH . 'inc/lp/blocks/thankyou-gutenberg-preview.php';
			} else {
				include WEBINARIGNITION_PATH . 'inc/lp/blocks/thankyou/thankyou-gutenberg.php';
			}
			return true;
		}

		if ( $preview ) {
			include WEBINARIGNITION_PATH . 'inc/lp/thankyou_cp_preview.php';
		} else {
			include WEBINARIGNITION_PATH . 'inc/lp/thankyou_cp.php';
		}
		return true;
	}
}
