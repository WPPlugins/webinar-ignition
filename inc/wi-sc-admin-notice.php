<?php
/**
 * Admin / editor notice when a page contains WI shortcodes but is not linked on any campaign (A088).
 *
 * Seit 2026-11-10 sagt die Meldung die Wahrheit in vier Fällen: verbunden und rendert (keine
 * Meldung), verbunden und Builder aus (Kampagne und Builder nennen), nicht verbunden und rendert
 * (der alte Hinweis), nicht verbunden und Builder aus (erst den Builder einschalten, dann
 * verknüpfen). Die Entscheidung kommt aus wi_page_render_verdict(), nicht aus post_content.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_sc_admin_notice_state' ) ) {
	/**
	 * Was die Meldung über diese Seite sagen muss.
	 *
	 * @param int $post_id Page ID.
	 * @return array{needed:bool,linked:bool,state:string,needs:string,campaign_id:int}
	 */
	function wi_sc_admin_notice_state( $post_id ) {
		$post_id = (int) $post_id;
		$out     = array(
			'needed'      => false,
			'linked'      => false,
			'state'       => '',
			'needs'       => '',
			'campaign_id' => 0,
		);
		if ( $post_id <= 0 ) {
			return $out;
		}
		if ( ! function_exists( 'wi_post_has_linkable_wi_shortcode_for_notice' ) || ! wi_post_has_linkable_wi_shortcode_for_notice( $post_id ) ) {
			return $out;
		}

		// Kampagnen-IDs aus allen Quellen: bei einer Builder-Seite steht der Shortcode nicht in
		// post_content, dort findet ihn nur wi_page_source_blobs().
		$blobs        = function_exists( 'wi_page_source_blobs' ) ? wi_page_source_blobs( $post_id ) : array();
		$candidates   = array();
		foreach ( $blobs as $blob ) {
			if ( ! function_exists( 'wi_collect_campaign_ids_from_post_content' ) ) {
				continue;
			}
			foreach ( (array) wi_collect_campaign_ids_from_post_content( (string) $blob ) as $cid ) {
				$candidates[] = (int) $cid;
			}
		}
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );

		$linked = function_exists( 'wi_post_is_linked_wi_campaign_page' )
			? (bool) wi_post_is_linked_wi_campaign_page( $post_id, $candidates )
			: false;

		$verdict = function_exists( 'wi_page_render_verdict' ) ? wi_page_render_verdict( $post_id ) : array();
		$state   = isset( $verdict['state'] ) ? (string) $verdict['state'] : '';
		$needs   = isset( $verdict['needs'] ) ? (string) $verdict['needs'] : '';

		$out['linked'] = $linked;
		$out['state']  = $state;
		$out['needs']  = $needs;

		if ( ! empty( $verdict['renders'] ) ) {
			// Die Seite zeigt ein Formular. Ist sie verbunden, gibt es nichts zu sagen.
			$out['needed'] = ! $linked;
		} elseif ( '' !== $needs ) {
			// `needs` ist nur gesetzt, wenn der Shortcode in einem ausgeschalteten Builder liegt.
			$out['needed'] = true;
		} else {
			// Kein Shortcode, keine Meldung: dafür gibt es die Shortcode-Hinweise im Panel.
			$out['needed'] = false;
		}

		// Die Kampagne, die die Seite führt (für den Satz „Kampagne #161").
		$campaign_id = 0;
		foreach ( $candidates as $cid ) {
			if ( function_exists( 'wi_page_link_state' ) ) {
				$link = wi_page_link_state( $post_id, $cid );
				if ( 'none' !== (string) ( $link['link'] ?? 'none' ) ) {
					$campaign_id = (int) $cid;
					break;
				}
			} elseif ( $linked ) {
				$campaign_id = (int) $cid;
				break;
			}
		}
		if ( $campaign_id < 1 ) {
			$campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		}
		$out['campaign_id'] = $campaign_id;

		return $out;
	}
}

if ( ! function_exists( 'wi_sc_admin_notice_message' ) ) {
	/**
	 * Der Satz, den der Host liest. Leer, wenn nichts zu sagen ist.
	 *
	 * @param array $state Rückgabe von wi_sc_admin_notice_state().
	 * @return string
	 */
	function wi_sc_admin_notice_message( $state ) {
		if ( empty( $state['needed'] ) ) {
			return '';
		}
		$builder = ! empty( $state['needs'] ) ? (string) $state['needs'] : '';
		$cid     = ! empty( $state['campaign_id'] ) ? (int) $state['campaign_id'] : 0;
		// `needs` ist nur gesetzt, wenn der Shortcode in einem ausgeschalteten Builder liegt.
		$builder_off = ( '' !== $builder );

		if ( $builder_off && ! empty( $state['linked'] ) ) {
			if ( $cid > 0 ) {
				return sprintf(
					/* translators: 1: campaign id, 2: page builder name. */
					_x( 'WebinarIgnition: This page belongs to campaign #%1$d, but its shortcode sits in %2$s, which is switched off. Visitors see no registration form until %2$s is on again.', 'admin_ui', 'webinar-ignition' ),
					$cid,
					$builder
				);
			}
			return sprintf(
				/* translators: %s: page builder name. */
				_x( 'WebinarIgnition: This page belongs to a campaign, but its shortcode sits in %s, which is switched off. Visitors see no registration form until it is on again.', 'admin_ui', 'webinar-ignition' ),
				$builder
			);
		}

		if ( $builder_off ) {
			return sprintf(
				/* translators: %s: page builder name. */
				_x( 'WebinarIgnition: This page keeps its WebinarIgnition shortcode in %s, which is switched off. Switch %s on first, then link the page to the campaign.', 'admin_ui', 'webinar-ignition' ),
				$builder,
				$builder
			);
		}

		// Nicht verbunden, rendert: der bisherige Hinweis.
		return __( 'This page contains WebinarIgnition shortcodes but is not linked as a registration or thank-you page on the campaign. Open the live page while logged in and use Link to campaign in the blue WebinarIgnition box above the form, or select this page in WebinarIgnition for the campaign under the shortcode registration list.', 'webinar-ignition' );
	}
}

/**
 * Enqueue block editor script that shows a dismissible core notice when the page needs one.
 */
function wi_sc_admin_notice_enqueue_block_editor() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'page' !== $screen->post_type || 'post' !== $screen->base ) {
		return;
	}
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( $post_id <= 0 ) {
		return;
	}
	if ( ! current_user_can( 'edit_page', $post_id ) ) {
		return;
	}
	$state   = wi_sc_admin_notice_state( $post_id );
	$message = wi_sc_admin_notice_message( $state );
	if ( '' === $message ) {
		return;
	}

	wp_add_inline_script(
		'wp-edit-post',
		sprintf(
			'wp.domReady(function(){if(!wp.data||!wp.data.dispatch)return;wp.data.dispatch("core/notices").createNotice("warning",%s,{isDismissible:true,id:"wi-sc-unlinked-notice"});});',
			wp_json_encode( $message )
		),
		'after'
	);
}
add_action( 'enqueue_block_editor_assets', 'wi_sc_admin_notice_enqueue_block_editor', 30 );

/**
 * Optional frontend banner for administrators on pages that need attention (debug aid).
 */
function wi_sc_admin_notice_frontend_banner() {
	if ( is_admin() || ! is_singular( 'page' ) ) {
		return;
	}
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$post_id = (int) get_queried_object_id();
	if ( $post_id <= 0 ) {
		return;
	}
	$state   = wi_sc_admin_notice_state( $post_id );
	$message = wi_sc_admin_notice_message( $state );
	if ( '' === $message ) {
		return;
	}
	echo '<div class="wi-sc-unlinked-admin-notice" style="position:fixed;bottom:0;left:0;right:0;z-index:var(--wi-z-notice,99900);background:#b45309;color:#fff;padding:10px 16px;font-size:14px;text-align:center;">'
		. esc_html( $message )
		. '</div>';
}
add_action( 'wp_footer', 'wi_sc_admin_notice_frontend_banner', 5 );
