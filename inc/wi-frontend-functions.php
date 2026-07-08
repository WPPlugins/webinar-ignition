<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
if ( !function_exists( 'wi_webinar_giveaway_is_visible' ) ) {
    /**
     * Giveaway sidebar/block is visible only when the host explicitly set toggle to show.
     *
     * @param object $webinar_data Campaign row.
     * @return bool
     */
    function wi_webinar_giveaway_is_visible(  $webinar_data  ) {
        if ( !is_object( $webinar_data ) ) {
            return false;
        }
        return 'show' === trim( (string) $webinar_data->webinar_giveaway_toggle );
    }

}
/**
 * True when ?live and ?webinar should participate in live-room routing (HCR, redirects, TY vs watch).
 * TY/DOI URLs may carry empty live=&webinar= from merges; isset() alone is true for those and must not
 * trigger live-room mode (same-page ?live&webinar&lid without confirmed still counts as live-room).
 *
 * @return bool
 */
if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) ) {
    function wi_request_live_webinar_query_flags_active() {
        if ( !isset( $_GET['live'], $_GET['webinar'] ) ) {
            return false;
        }
        $live = ( isset( $_GET['live'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['live'] ) ) : '' );
        $web = ( isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '' );
        if ( '' !== $live || '' !== $web ) {
            return true;
        }
        if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'wi_resolve_live_join_funnel_status' ) ) {
    /**
     * Funnel branch for canonical join URLs (?live&webinar&lid on room base).
     *
     * @param object      $webinar_data Campaign row.
     * @param string      $lead_id      Lead hash.
     * @param object|null $lead         Lead row.
     * @return string live|replay|countdown|closed|''
     */
    function wi_resolve_live_join_funnel_status(  $webinar_data, $lead_id = '', $lead = null  ) {
        if ( !is_object( $webinar_data ) ) {
            return '';
        }
        $input_get = array();
        foreach ( array(
            'live',
            'webinar',
            'lid',
            'preview',
            'replay',
            'watch_type'
        ) as $_wi_get_key ) {
            if ( isset( $_GET[$_wi_get_key] ) ) {
                $input_get[$_wi_get_key] = sanitize_text_field( wp_unslash( (string) $_GET[$_wi_get_key] ) );
            }
        }
        if ( isset( $input_get['watch_type'] ) && 'replay' === (string) $input_get['watch_type'] || isset( $input_get['replay'] ) ) {
            return 'replay';
        }
        $webinar_status = '';
        $wi_auto_status_resolved = false;
        if ( isset( $input_get['webinar'] ) && '' !== (string) $input_get['webinar'] ) {
            $webinar_status = 'live';
        }
        if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) && class_exists( 'WebinarignitionManager' ) && !WebinarignitionManager::webinarignition_url_is_preview_page() && '' !== $lead_id && !empty( $lead ) && function_exists( 'webinarignition_get_lead_status' ) ) {
            $canonical_auto_status = webinarignition_get_lead_status( $webinar_data, $lead );
            if ( in_array( $canonical_auto_status, array(
                'countdown',
                'live',
                'replay',
                'closed'
            ), true ) ) {
                $webinar_status = $canonical_auto_status;
                $wi_auto_status_resolved = true;
            }
        }
        if ( !$wi_auto_status_resolved && property_exists( $webinar_data, 'webinar_switch' ) && 'countdown' === (string) $webinar_data->webinar_switch ) {
            $webinar_status = 'countdown';
        }
        if ( property_exists( $webinar_data, 'webinar_switch' ) && 'closed' === (string) $webinar_data->webinar_switch ) {
            $webinar_status = 'closed';
        }
        if ( '' !== $lead_id && isset( $input_get['live'], $input_get['webinar'] ) && property_exists( $webinar_data, 'webinar_switch' ) && 'live' === (string) $webinar_data->webinar_switch ) {
            $webinar_status = 'live';
        }
        if ( isset( $input_get['live'], $input_get['webinar'], $input_get['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
            $webinar_status = 'live';
        }
        if ( property_exists( $webinar_data, 'webinar_switch' ) && 'replay' === (string) $webinar_data->webinar_switch && '' !== $lead_id ) {
            $webinar_status = 'replay';
        }
        return $webinar_status;
    }

}
if ( !function_exists( 'wi_should_render_standalone_modern_room' ) ) {
    /**
     * GB live-join on a flow page should use lp/webinar-modern.php (full shell), not native theme + shortcode swap.
     *
     * @param object $webinar_data Campaign row.
     * @param int    $webinar_id   Campaign id.
     * @param int    $post_id      Current WP page id.
     * @return bool
     */
    function wi_should_render_standalone_modern_room(  $webinar_data, $webinar_id, $post_id  ) {
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return false;
        }
        if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
            return false;
        }
        if ( !is_object( $webinar_data ) || (int) $webinar_id < 1 || (int) $post_id < 1 ) {
            return false;
        }
        if ( !class_exists( 'WebinarignitionManager' ) ) {
            return false;
        }
        $webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
        $wi_on_flow_page = (int) $post_id === (int) $webinar_post_id;
        $wi_reg_page_ids = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'registration' );
        if ( is_array( $wi_reg_page_ids ) ) {
            $wi_on_flow_page = $wi_on_flow_page || in_array( (int) $post_id, array_map( 'absint', $wi_reg_page_ids ), true );
        } elseif ( !empty( $wi_reg_page_ids ) ) {
            $wi_on_flow_page = $wi_on_flow_page || (int) $post_id === (int) $wi_reg_page_ids;
        }
        if ( !$wi_on_flow_page && function_exists( 'wi_post_is_wi_registration_page' ) ) {
            $wi_on_flow_page = wi_post_is_wi_registration_page( (int) $post_id, $webinar_data );
        }
        if ( !$wi_on_flow_page && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
            $_wi_room_base = wi_resolve_webinar_room_base_url( $webinar_data );
            if ( '' !== (string) $_wi_room_base ) {
                $_wi_room_pid = (int) url_to_postid( (string) $_wi_room_base );
                if ( $_wi_room_pid > 0 && $_wi_room_pid === (int) $post_id ) {
                    $wi_on_flow_page = true;
                }
            }
        }
        if ( !$wi_on_flow_page ) {
            return false;
        }
        $_wi_raw_lid = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_norm_lid = trim( rawurldecode( (string) $_wi_raw_lid ) );
        $_wi_bad_lid = '' !== $_wi_norm_lid && ('0' === $_wi_norm_lid || 0 === strcasecmp( $_wi_norm_lid, '[lead_id]' ));
        $lead_id = ( '' !== $_wi_norm_lid && !$_wi_bad_lid ? $_wi_raw_lid : '' );
        $_wi_preview_flag = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        $_wi_host_lid = '11111' === $_wi_norm_lid;
        if ( ($_wi_preview_flag || $_wi_host_lid) && (!function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) || !wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post_id )) ) {
            return false;
        }
        $has_host_preview = isset( $_GET['live'], $_GET['webinar'], $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data );
        if ( '' === $lead_id && !$has_host_preview ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
    /**
     * Resolve WP page id for live-join routing (template_redirect may run before is_singular is reliable on Atomic).
     *
     * @return int
     */
    function wi_resolve_live_join_flow_post_id() {
        $post_id = (int) get_queried_object_id();
        if ( $post_id < 1 ) {
            $post_id = (int) get_the_ID();
        }
        if ( $post_id < 1 && isset( $GLOBALS['wp'] ) && $GLOBALS['wp'] instanceof WP ) {
            if ( !empty( $GLOBALS['wp']->query_vars['page_id'] ) ) {
                $post_id = (int) $GLOBALS['wp']->query_vars['page_id'];
            } elseif ( !empty( $GLOBALS['wp']->query_vars['pagename'] ) ) {
                $page = get_page_by_path( (string) $GLOBALS['wp']->query_vars['pagename'] );
                if ( $page instanceof WP_Post ) {
                    $post_id = (int) $page->ID;
                }
            }
        }
        if ( $post_id < 1 && isset( $_SERVER['REQUEST_URI'] ) ) {
            $_wi_req_path = trim( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ), '/' );
            if ( '' !== $_wi_req_path ) {
                $_wi_page = get_page_by_path( $_wi_req_path );
                if ( !$_wi_page instanceof WP_Post ) {
                    $_wi_page = get_page_by_path( basename( $_wi_req_path ) );
                }
                if ( $_wi_page instanceof WP_Post ) {
                    $post_id = (int) $_wi_page->ID;
                }
            }
        }
        if ( $post_id < 1 || 'page' !== get_post_type( $post_id ) ) {
            return 0;
        }
        return $post_id;
    }

}
if ( !function_exists( 'wi_try_standalone_modern_room_funnel_for_post' ) ) {
    /**
     * Render lp/webinar-modern.php and exit when GB live join criteria match.
     *
     * @param int $post_id WP page id.
     * @return void
     */
    function wi_try_standalone_modern_room_funnel_for_post(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id < 1 ) {
            return;
        }
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return;
        }
        if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
            return;
        }
        $webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
        if ( $webinar_id < 1 ) {
            $webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
        }
        if ( $webinar_id < 1 && function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
            $webinar_id = (int) wi_lookup_campaign_id_for_registration_page( $post_id );
        }
        if ( $webinar_id < 1 || !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = get_option( 'webinarignition_campaign_' . (int) $webinar_id );
        }
        if ( !is_object( $webinar_data ) || !function_exists( 'wi_maybe_render_standalone_modern_room_funnel_exit' ) ) {
            return;
        }
        if ( function_exists( 'wi_maybe_redirect_guest_unauthorized_live_room_preview' ) ) {
            wi_maybe_redirect_guest_unauthorized_live_room_preview( $webinar_data );
        }
        if ( !wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, $post_id ) ) {
            return;
        }
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        wi_maybe_render_standalone_modern_room_funnel_exit( $webinar_data, $webinar_id, $post_id );
        if ( !empty( $GLOBALS['wi_wi_standalone_full_html_emitted'] ) ) {
            exit;
        }
    }

}
if ( !function_exists( 'wi_maybe_render_standalone_modern_room_funnel_exit' ) ) {
    /**
     * GB SC / layout-builder pages skip template_cb — render Modern Room before native handoff (console pattern).
     *
     * @param object $webinar_data Campaign row.
     * @param int    $webinar_id   Campaign id.
     * @param int    $post_id      Current WP page id.
     * @return void
     */
    function wi_maybe_render_standalone_modern_room_funnel_exit(  $webinar_data, $webinar_id, $post_id  ) {
        if ( !function_exists( 'wi_should_render_standalone_modern_room' ) || !wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, (int) $post_id ) ) {
            return;
        }
        if ( !function_exists( 'wi_router_funnel_handle_flow_page' ) || !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $webinar_id = (int) $webinar_id;
        set_query_var( 'webinar_data', $webinar_data );
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'wi_webinar_id', $webinar_id );
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        $_wi_raw_lid = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_norm_lid = trim( rawurldecode( (string) $_wi_raw_lid ) );
        $_wi_bad_lid = '' !== $_wi_norm_lid && ('0' === $_wi_norm_lid || 0 === strcasecmp( $_wi_norm_lid, '[lead_id]' ));
        $lead_id = ( '' !== $_wi_norm_lid && !$_wi_bad_lid ? $_wi_raw_lid : '' );
        $lead = null;
        if ( '' !== $lead_id && function_exists( 'webinarignition_get_lead_info' ) ) {
            $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
        }
        if ( isset( $_GET['live'], $_GET['webinar'], $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && function_exists( 'wi_live_room_host_identity' ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
            $lead = wi_live_room_host_identity( $webinar_data );
            $lead_id = '11111';
        }
        $input_get = array();
        foreach ( array(
            'live',
            'webinar',
            'lid',
            'preview',
            'thankyou',
            'countdown',
            'replay',
            'confirmed',
            'watch_type'
        ) as $_wi_get_key ) {
            if ( isset( $_GET[$_wi_get_key] ) ) {
                $input_get[$_wi_get_key] = sanitize_text_field( wp_unslash( (string) $_GET[$_wi_get_key] ) );
            }
        }
        $_wi_funnel_status = ( function_exists( 'wi_resolve_live_join_funnel_status' ) ? wi_resolve_live_join_funnel_status( $webinar_data, $lead_id, $lead ) : 'live' );
        if ( '' === $_wi_funnel_status ) {
            $_wi_funnel_status = 'live';
        }
        if ( 'live' === $_wi_funnel_status || 'replay' === $_wi_funnel_status ) {
            set_query_var( 'webinarignition_page', 'webinar' );
        }
        wi_router_funnel_handle_flow_page(
            $webinar_data,
            $webinar_id,
            $_wi_funnel_status,
            $input_get,
            false,
            $lead
        );
        if ( !empty( $GLOBALS['wi_wi_standalone_full_html_emitted'] ) ) {
            exit;
        }
    }

}
if ( !function_exists( 'wi_template_redirect_standalone_modern_room_early' ) ) {
    /**
     * Priority-0 live join: render Modern Room before GB SC / page-cache handoff.
     *
     * @return void
     */
    function wi_template_redirect_standalone_modern_room_early() {
        if ( is_admin() ) {
            return;
        }
        if ( !function_exists( 'wi_try_standalone_modern_room_funnel_for_post' ) ) {
            return;
        }
        wi_try_standalone_modern_room_funnel_for_post( wi_resolve_live_join_flow_post_id() );
    }

    add_action( 'template_redirect', 'wi_template_redirect_standalone_modern_room_early', 0 );
}
if ( !function_exists( 'wi_is_hc_ty_wait_on_live_deep_link' ) ) {
    /**
     * HC hardcoded webinar slug: ?live=1&webinar=1&lid= while master switch is countdown (TY wait shell).
     * Must not load live-room CTA/polling (reload loop); GB dedicated TY uses thank_you_page_scripts only.
     *
     * @param object|null $webinar_data Optional campaign row.
     * @return bool
     */
    function wi_is_hc_ty_wait_on_live_deep_link(  $webinar_data = null  ) {
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return false;
        }
        // Admin preview must always load the webinar room (Modern shell), regardless of master switch countdown/live.
        if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( ( function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0 ) ) ) {
            return false;
        }
        if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) {
            return false;
        }
        $lid = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : '' );
        if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
            return false;
        }
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = get_query_var( 'webinar_data' );
        }
        if ( !is_object( $webinar_data ) || !isset( $webinar_data->webinar_switch ) ) {
            return false;
        }
        if ( 'live' === (string) $webinar_data->webinar_switch ) {
            return false;
        }
        // Evergreen: lead-slot determines access, not the host master switch (always "countdown").
        if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
            return false;
        }
        return 'countdown' === (string) $webinar_data->webinar_switch;
    }

}
if ( !function_exists( 'wi_is_gb_dedicated_ty_page' ) ) {
    /**
     * GB campaign with a dedicated custom_thankyou_page (not HC funnel slug).
     *
     * @param int         $post_id      Page ID; defaults to queried object.
     * @param object|null $webinar_data Optional campaign row.
     * @return bool
     */
    function wi_is_gb_dedicated_ty_page(  $post_id = 0, $webinar_data = null  ) {
        if ( is_admin() ) {
            return false;
        }
        $post_id = ( $post_id > 0 ? (int) $post_id : (int) get_queried_object_id() );
        if ( $post_id < 1 ) {
            return false;
        }
        if ( !is_object( $webinar_data ) ) {
            $webinar_data = get_query_var( 'webinar_data' );
        }
        if ( !is_object( $webinar_data ) && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
            $_wi_ty_cid = (int) wi_ty_resolve_campaign_id_for_post( $post_id );
            if ( $_wi_ty_cid > 0 && class_exists( 'WebinarignitionManager' ) ) {
                $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_wi_ty_cid );
            }
        }
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return false;
        }
        if ( !function_exists( 'wi_is_gb' ) || !wi_is_gb( (int) $webinar_data->id ) ) {
            return false;
        }
        $_wi_custom_ty = ( !empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0 );
        return $_wi_custom_ty > 0 && $post_id === $_wi_custom_ty;
    }

}
if ( !function_exists( 'wi_is_gb_ty_wait_on_live_deep_link' ) ) {
    /**
     * GB dedicated TY page hit with live-room query flags (?live&webinar&lid&watch_type).
     * Must keep thank_you_page_scripts — not live-room CTA/polling (same class of bug as HC TY wait).
     *
     * @param object|null $webinar_data Optional campaign row.
     * @return bool
     */
    function wi_is_gb_ty_wait_on_live_deep_link(  $webinar_data = null  ) {
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return false;
        }
        if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( ( function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0 ) ) ) {
            return false;
        }
        if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) ) {
            return false;
        }
        $lid = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : '' );
        if ( '' === $lid || 0 === strcasecmp( $lid, '[lead_id]' ) ) {
            return false;
        }
        return function_exists( 'wi_is_gb_dedicated_ty_page' ) && wi_is_gb_dedicated_ty_page( 0, $webinar_data );
    }

}
if ( !function_exists( 'wi_is_ty_wait_on_live_deep_link' ) ) {
    /**
     * TY wait shell: HC countdown master switch or GB dedicated custom TY — live deep-link params stay on TY.
     *
     * @param object|null $webinar_data Optional campaign row.
     * @return bool
     */
    function wi_is_ty_wait_on_live_deep_link(  $webinar_data = null  ) {
        if ( function_exists( 'wi_is_hc_ty_wait_on_live_deep_link' ) && wi_is_hc_ty_wait_on_live_deep_link( $webinar_data ) ) {
            return true;
        }
        if ( function_exists( 'wi_is_gb_ty_wait_on_live_deep_link' ) && wi_is_gb_ty_wait_on_live_deep_link( $webinar_data ) ) {
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'wi_current_user_can_live_host_controls' ) ) {
    /**
     * Live-room host tools: CTA admin bar, preview controls, 100ms host context.
     * Site administrators and users who can edit published pages always qualify.
     *
     * @param int $user_id Optional user ID; default current user.
     * @return bool
     */
    function wi_current_user_can_live_host_controls(  $user_id = 0  ) {
        $user_id = ( $user_id ? (int) $user_id : get_current_user_id() );
        if ( $user_id < 1 ) {
            return false;
        }
        return user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_published_pages' );
    }

}
if ( !function_exists( 'wi_console_get_requested_return_url' ) ) {
    /**
     * Full front-end URL for ?console requests (used as login redirect_to).
     *
     * @return string
     */
    function wi_console_get_requested_return_url() {
        if ( function_exists( 'wp_get_referer' ) ) {
            $referer = wp_get_referer();
            if ( is_string( $referer ) && '' !== $referer && false !== strpos( $referer, 'console' ) ) {
                return esc_url_raw( $referer );
            }
        }
        $scheme = ( is_ssl() ? 'https://' : 'http://' );
        $host = ( isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '' );
        $uri = ( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
        if ( '' === $host || '' === $uri ) {
            return home_url( '/' );
        }
        return esc_url_raw( $scheme . $host . $uri );
    }

}
if ( !function_exists( 'wi_user_is_listed_console_host' ) ) {
    /**
     * Host console access: listed e-mail on the campaign (Tab 8 hosts).
     *
     * @param object $webinar_data Campaign row.
     * @param string $user_email   User e-mail.
     * @return bool
     */
    function wi_user_is_listed_console_host(  $webinar_data, $user_email  ) {
        if ( !is_object( $webinar_data ) || !WebinarignitionManager::webinarignition_is_support_enabled( $webinar_data, 'host' ) ) {
            return false;
        }
        $user_email = sanitize_email( $user_email );
        if ( '' === $user_email ) {
            return false;
        }
        $count = ( isset( $webinar_data->host_member_count ) ? (int) $webinar_data->host_member_count : 0 );
        for ($x = 1; $x <= $count; $x++) {
            $host_member_email_str = 'host_member_email_' . $x;
            if ( !empty( $webinar_data->{$host_member_email_str} ) && $user_email === $webinar_data->{$host_member_email_str} ) {
                return true;
            }
        }
        return false;
    }

}
if ( !function_exists( 'wi_console_resolve_access_flags' ) ) {
    /**
     * Console access flags for the current (or given) user.
     *
     * @param object       $webinar_data Campaign row.
     * @param WP_User|null $user         Optional user.
     * @return array{is_support:bool,is_host:bool,is_admin:bool}
     */
    function wi_console_resolve_access_flags(  $webinar_data, $user = null  ) {
        $flags = array(
            'is_support' => false,
            'is_host'    => false,
            'is_admin'   => false,
        );
        if ( !is_object( $webinar_data ) ) {
            return $flags;
        }
        $user = ( $user instanceof WP_User ? $user : wp_get_current_user() );
        if ( !$user || !$user->exists() ) {
            return $flags;
        }
        $roles = (array) $user->roles;
        if ( user_can( $user, 'manage_options' ) ) {
            $flags['is_admin'] = true;
            return $flags;
        }
        if ( in_array( 'webinarignition_support', $roles, true ) ) {
            $flags['is_support'] = true;
        }
        if ( in_array( 'webinarignition_host', $roles, true ) && wi_user_is_listed_console_host( $webinar_data, $user->user_email ) ) {
            $flags['is_host'] = true;
        }
        return $flags;
    }

}
if ( !function_exists( 'wi_user_can_access_live_console' ) ) {
    /**
     * Whether the user may open the live console for this campaign.
     *
     * @param object       $webinar_data Campaign row.
     * @param WP_User|null $user         Optional user.
     * @return bool
     */
    function wi_user_can_access_live_console(  $webinar_data, $user = null  ) {
        $flags = wi_console_resolve_access_flags( $webinar_data, $user );
        return $flags['is_support'] || $flags['is_host'] || $flags['is_admin'];
    }

}
if ( !function_exists( 'wi_resolve_page_id_from_console_request' ) ) {
    /**
     * Page ID for ?console when the main query did not load the post (cap-restricted pages).
     *
     * @return int
     */
    function wi_resolve_page_id_from_console_request() {
        if ( isset( $_GET['page_id'] ) ) {
            $wi_page_id = absint( $_GET['page_id'] );
            if ( $wi_page_id > 0 ) {
                return $wi_page_id;
            }
        }
        if ( is_singular() ) {
            $cur_id = (int) get_queried_object_id();
            if ( $cur_id > 0 ) {
                return $cur_id;
            }
        }
        if ( !isset( $_SERVER['REQUEST_URI'] ) ) {
            return 0;
        }
        $path = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' );
        if ( '' === $path ) {
            return 0;
        }
        $page = get_page_by_path( $path );
        if ( $page && isset( $page->ID ) ) {
            return (int) $page->ID;
        }
        $slug = basename( $path );
        if ( '' === $slug ) {
            return 0;
        }
        $page = get_page_by_path( $slug );
        if ( $page && isset( $page->ID ) ) {
            return (int) $page->ID;
        }
        return 0;
    }

}
if ( !function_exists( 'wi_resolve_hcr_room_campaign_id' ) ) {
    /**
     * Campaign id for HC room pages (console on HCR slug without read cap).
     *
     * @return int
     */
    function wi_resolve_hcr_room_campaign_id() {
        $cur_id = wi_resolve_page_id_from_console_request();
        if ( $cur_id < 1 ) {
            return 0;
        }
        $webinar_id = wi_resolve_webinar_id_from_post_id( $cur_id );
        return ( $webinar_id > 0 ? $webinar_id : 0 );
    }

}
if ( !function_exists( 'wi_resolve_webinar_id_for_console_request' ) ) {
    /**
     * Campaign id for ?console on standard WI pages.
     *
     * @return int
     */
    function wi_resolve_webinar_id_from_post_id(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id < 1 ) {
            return 0;
        }
        $webinar_id = absint( get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true ) );
        if ( $webinar_id > 0 ) {
            return $webinar_id;
        }
        $webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
        if ( $webinar_id > 0 ) {
            return $webinar_id;
        }
        $webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) );
        if ( $webinar_id > 0 ) {
            return $webinar_id;
        }
        if ( function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
            $webinar_id = (int) wi_lookup_campaign_id_for_custom_thankyou_page( $post_id );
            if ( $webinar_id > 0 ) {
                return $webinar_id;
            }
        }
        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition';
        $webinar_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM `{$table_db_name}` WHERE postID = %d LIMIT 1", $post_id ) );
        return ( $webinar_id > 0 ? $webinar_id : 0 );
    }

    function wi_resolve_webinar_id_for_console_request() {
        if ( isset( $_GET['webinar'] ) && '' !== (string) $_GET['webinar'] ) {
            $wi_q = absint( $_GET['webinar'] );
            if ( $wi_q > 0 ) {
                return $wi_q;
            }
        }
        if ( isset( $_GET['wi_webinar_id'] ) ) {
            $wi_q = absint( $_GET['wi_webinar_id'] );
            if ( $wi_q > 0 ) {
                return $wi_q;
            }
        }
        $webinar_id = 0;
        if ( function_exists( 'webinarignition_post_has_webinar_id' ) ) {
            $webinar_id = (int) webinarignition_post_has_webinar_id();
        }
        if ( $webinar_id > 0 ) {
            return $webinar_id;
        }
        $cur_id = wi_resolve_page_id_from_console_request();
        if ( $cur_id < 1 ) {
            return 0;
        }
        return wi_resolve_webinar_id_from_post_id( $cur_id );
    }

}
if ( !function_exists( 'wi_console_template_redirect_early' ) ) {
    /**
     * Route ?console before theme/page capability gates (support role on private HCR pages).
     */
    function wi_console_template_redirect_early() {
        if ( is_admin() || !isset( $_GET['console'] ) || !function_exists( 'webinarignition_display_console_page' ) ) {
            return;
        }
        if ( !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $webinar_id = wi_resolve_hcr_room_campaign_id();
        if ( $webinar_id < 1 ) {
            $webinar_id = wi_resolve_webinar_id_for_console_request();
        }
        if ( $webinar_id < 1 ) {
            return;
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( empty( $webinar_data ) ) {
            return;
        }
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'webinar_data', $webinar_data );
        set_query_var( 'webinarignition_page', 'console' );
        if ( is_user_logged_in() && function_exists( 'wi_user_can_access_live_console' ) && !wi_user_can_access_live_console( $webinar_data ) ) {
            exit( esc_html__( 'You need to have the correct privileges to access this page.', 'webinar-ignition' ) );
        }
        webinarignition_display_console_page( $webinar_data, $webinar_id );
        exit;
    }

}
add_action( 'init', 'wi_console_template_redirect_early', 99 );
add_action( 'template_redirect', 'wi_console_template_redirect_early', 1 );
if ( !function_exists( 'wi_user_is_listed_video_sdk_host' ) ) {
    /**
     * Additional moderators from Tab2 "Moderators (hosts)" (video_sdk_hosts), pipe-separated user IDs.
     *
     * @param int         $user_id      User ID.
     * @param object|null $webinar_data Campaign row.
     * @return bool
     */
    function wi_user_is_listed_video_sdk_host(  $user_id, $webinar_data = null  ) {
        $user_id = (int) $user_id;
        if ( $user_id < 1 || !is_object( $webinar_data ) || empty( $webinar_data->video_sdk_hosts ) ) {
            return false;
        }
        $ids = array_filter( array_map( 'trim', explode( '|', (string) $webinar_data->video_sdk_hosts ) ) );
        return in_array( (string) $user_id, $ids, true );
    }

}
if ( !function_exists( 'wi_user_is_live_stream_moderator' ) ) {
    /**
     * True when user may act as live-stream host/moderator (implicit WP caps or listed in video_sdk_hosts).
     *
     * @param int         $user_id      Optional user ID.
     * @param object|null $webinar_data Optional campaign row.
     * @return bool
     */
    function wi_user_is_live_stream_moderator(  $user_id = 0, $webinar_data = null  ) {
        if ( wi_current_user_can_live_host_controls( $user_id ) ) {
            return true;
        }
        $user_id = ( $user_id ? (int) $user_id : get_current_user_id() );
        return wi_user_is_listed_video_sdk_host( $user_id, $webinar_data );
    }

}
if ( !function_exists( 'wi_get_live_admin_fab_localize' ) ) {
    /**
     * Style + settings FAB URLs for live-room admin icon row.
     *
     * @param object|null $webinar_data Campaign row.
     * @return array<string,string>
     */
    function wi_get_live_admin_fab_localize(  $webinar_data  ) {
        $fabs = array();
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return $fabs;
        }
        if ( current_user_can( 'edit_theme_options' ) && class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
            $fabs['styles_url'] = WebinarIgnition_Theme_Manager::get_wi_site_editor_styles_url();
            $fabs['styles_label'] = __( 'Edit colours (Site Editor → Styles)', 'webinar-ignition' );
        }
        if ( current_user_can( 'manage_options' ) ) {
            $fabs['settings_url'] = admin_url( 'admin.php?page=webinarignition-dashboard&id=' . absint( $webinar_data->id ) );
            $fabs['settings_label'] = __( 'Webinar settings', 'webinar-ignition' );
        }
        return $fabs;
    }

}
if ( !function_exists( 'wi_enqueue_live_host_cta_frontend_assets' ) ) {
    /**
     * Host CTA admin bar + live CTA polling (shortcode / block pages without webinarignition_page query var at enqueue time).
     *
     * @param object      $webinar_data        Campaign row.
     * @param string|int  $lead_id             Lead row ID when known.
     * @param string      $webinarignition_page Page context for realtime (default webinar).
     * @param object|null $leadinfo            Optional lead object for localize.
     * @return void
     */
    function wi_enqueue_live_host_cta_frontend_assets(
        $webinar_data,
        $lead_id = '',
        $webinarignition_page = 'webinar',
        $leadinfo = null
    ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return;
        }
        if ( function_exists( 'wi_is_ty_wait_on_live_deep_link' ) && wi_is_ty_wait_on_live_deep_link( $webinar_data ) ) {
            return;
        }
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return;
        }
        if ( is_object( $leadinfo ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
            $leadinfo = wi_hydrate_lead_row_for_display( $leadinfo, $webinar_data );
        }
        if ( '' === trim( (string) $lead_id ) && isset( $_GET['lid'] ) ) {
            $_wi_enqueue_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
            if ( '' !== $_wi_enqueue_lid && '0' !== $_wi_enqueue_lid && 0 !== strcasecmp( $_wi_enqueue_lid, '[lead_id]' ) ) {
                $lead_id = $_wi_enqueue_lid;
            }
        }
        if ( (empty( $leadinfo ) || !is_object( $leadinfo )) && function_exists( 'wi_live_room_host_identity' ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
            $leadinfo = wi_live_room_host_identity( $webinar_data );
            if ( '' === trim( (string) $lead_id ) ) {
                $lead_id = '11111';
            }
        }
        if ( !wp_script_is( 'webinarignition_webinar_cta_live_frontend_js', 'registered' ) && function_exists( 'webinarignition_register_frontend_scripts' ) ) {
            webinarignition_register_frontend_scripts();
        }
        wp_enqueue_script( 'socket-io' );
        wp_enqueue_script( 'webinarignition_webinar_cta_js' );
        wp_enqueue_script( 'webinarignition_webinar_cta_live_frontend_js' );
        if ( function_exists( 'wi_enqueue_advanced_iframe_parent_assets' ) ) {
            wi_enqueue_advanced_iframe_parent_assets();
        }
        $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $webinar_data->id, 0 );
        $wi_can_use_multi_cta = false;
        if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only() ) {
            $status_check = WebinarignitionLicense::webinarignition_get_license_level();
            $wi_can_use_multi_cta = $status_check && function_exists( 'wi_license_has_multi_cta' ) && wi_license_has_multi_cta( $status_check->name ?? '' ) && webinarignition_fs()->can_use_premium_code() || webinarignition_fs()->is_trial();
        }
        $wi_host_preview_poll_key = '';
        if ( function_exists( 'wi_store_host_preview_lead_for_poll' ) ) {
            $wi_host_preview_poll_key = wi_store_host_preview_lead_for_poll( $webinar_data, $leadinfo );
        }
        $wi_live_admin_fabs = wi_get_live_admin_fab_localize( $webinar_data );
        wp_localize_script( 'webinarignition_webinar_cta_live_frontend_js', 'WEBINARIGNITION', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, $lead_id, $webinarignition_page ), array(
            'webinar'                   => $webinar_data,
            'ajax_url'                  => admin_url( 'admin-ajax.php' ),
            'nonce'                     => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            'lead_id'                   => esc_html( $lead_id ),
            'lead_info'                 => ( !empty( $leadinfo ) ? $leadinfo : null ),
            'host_preview_key'          => $wi_host_preview_poll_key,
            'lid'                       => ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' ),
            'ip'                        => ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ),
            'webinar_page'              => 'webinar',
            'is_webinar_page'           => true,
            'is_alt_webinar_page'       => true,
            'can_use_multi_cta'         => (bool) $wi_can_use_multi_cta,
            'enable_third_party_server' => absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
            'node_socket_base_url'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://nodejs-small-wildflower-8030.fly.dev' ) ) ),
            'node_socket_token'         => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
            'wi_global_hash'            => ( function_exists( 'wi_compute_global_hash' ) ? wi_compute_global_hash( (int) $webinar_data->id ) : '' ),
            'wi_safe_poll_interval_ms'  => ( function_exists( 'wi_get_safe_polling_interval_ms' ) ? wi_get_safe_polling_interval_ms() : 30000 ),
            'wi_live_qa_visibility_set' => '1',
            'wi_live_qa_visible'        => ( $wi_live_qa_visible ? '1' : '0' ),
            'wi_socket_cta_toast_admin' => '0',
            'wi_live_admin_fabs'        => $wi_live_admin_fabs,
            'translations'              => array(
                'premium_feature'               => esc_html__( 'Higher Plan Needed!', 'webinar-ignition' ),
                'multiple_cta_premium_message'  => esc_html__( 'Multiple CTA controls are available in higher plan. Upgrade to unlock all CTA features and enhance your webinar experience.', 'webinar-ignition' ),
                'upgrade_to_premium'            => esc_html__( 'Upgrade', 'webinar-ignition' ),
                'maybe_later'                   => esc_html__( 'Maybe Later', 'webinar-ignition' ),
                'live_room_chat_toggle'         => esc_html__( 'Room chat', 'webinar-ignition' ),
                'live_room_chat_on'             => esc_html__( 'Chat: on', 'webinar-ignition' ),
                'live_room_chat_off'            => esc_html__( 'Chat: off', 'webinar-ignition' ),
                'live_room_chat_status_off'     => esc_html__( 'Chat: Off', 'webinar-ignition' ),
                'live_room_chat_status_on'      => esc_html__( 'Chat: ON', 'webinar-ignition' ),
                'live_room_chat_status_on_show' => esc_html__( 'Chat: ON&Show', 'webinar-ignition' ),
                'live_room_chat_tip_off'        => esc_html__( 'Chat Q&A not selected', 'webinar-ignition' ),
                'live_room_chat_tip_on'         => esc_html__( 'Chat Q&A selected', 'webinar-ignition' ),
                'live_room_chat_tip_on_show'    => esc_html__( 'Chat enabled in room', 'webinar-ignition' ),
            ),
        ) ) );
    }

}
if ( !function_exists( 'wi_maybe_enqueue_live_host_cta_for_sc_live_room' ) ) {
    /**
     * Enqueue host CTA bar on block/shortcode live rooms before wp_footer (WPBakery may render shortcodes late).
     */
    function wi_maybe_enqueue_live_host_cta_for_sc_live_room() {
        if ( is_admin() || !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return;
        }
        if ( wp_script_is( 'webinarignition_webinar_cta_live_frontend_js', 'enqueued' ) || wp_script_is( 'webinarignition_webinar_cta_live_frontend_js', 'done' ) ) {
            return;
        }
        $webinar_id = absint( get_query_var( 'webinar_id' ) );
        $post_id = ( function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0 );
        if ( $webinar_id < 1 && $post_id > 0 ) {
            $webinar_id = absint( get_post_meta( $post_id, '_wi_high_capacity_gb_campaign_id', true ) );
        }
        if ( $webinar_id < 1 && $post_id > 0 ) {
            $webinar_id = absint( get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) );
        }
        if ( $webinar_id < 1 && $post_id > 0 ) {
            $post = get_post( $post_id );
            if ( $post instanceof WP_Post ) {
                $content = (string) $post->post_content;
                if ( '' !== $content && preg_match( '/\\[wi_webinar_block[^\\]]*?\\bid\\s*=\\s*["\']?(\\d+)/i', $content, $matches ) ) {
                    $webinar_id = absint( $matches[1] );
                }
                if ( $webinar_id < 1 ) {
                    $vc_raw = (string) get_post_meta( $post_id, '_wpb_post_content', true );
                    if ( '' !== $vc_raw && preg_match( '/\\[wi_webinar_block[^\\]]*?\\bid\\s*=\\s*["\']?(\\d+)/i', $vc_raw, $matches ) ) {
                        $webinar_id = absint( $matches[1] );
                    }
                }
            }
        }
        if ( $webinar_id < 1 || !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( empty( $webinar_data ) ) {
            return;
        }
        $lead_id = '';
        $leadinfo = null;
        $lid_raw = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '' );
        if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && function_exists( 'wi_live_room_host_identity' ) ) {
            $leadinfo = wi_live_room_host_identity( $webinar_data );
            $lead_id = ( '' !== trim( $lid_raw ) ? $lid_raw : '11111' );
        } elseif ( '' !== $lid_raw && function_exists( 'wi_resolve_participant_lead' ) ) {
            $leadinfo = wi_resolve_participant_lead( $lid_raw, $webinar_data, true );
            if ( is_object( $leadinfo ) && !empty( $leadinfo->ID ) ) {
                $lead_id = $leadinfo->ID;
            } elseif ( is_object( $leadinfo ) && !empty( $leadinfo->hash_ID ) ) {
                $lead_id = (string) $leadinfo->hash_ID;
            } elseif ( '' !== trim( $lid_raw ) ) {
                $lead_id = $lid_raw;
            }
        }
        if ( function_exists( 'wi_enqueue_live_host_cta_frontend_assets' ) ) {
            wi_enqueue_live_host_cta_frontend_assets(
                $webinar_data,
                $lead_id,
                'webinar',
                $leadinfo
            );
        }
        if ( !wp_script_is( 'webinarignition_webinar_modern_js', 'enqueued' ) ) {
            wp_enqueue_style( 'webinarignition_webinar_modern' );
            wp_enqueue_script( 'webinarignition_webinar_modern_js' );
            wp_enqueue_script( 'webinarignition_backup_js' );
        }
    }

}
add_action( 'wp_enqueue_scripts', 'wi_maybe_enqueue_live_host_cta_for_sc_live_room', 99 );
add_action( 'wp_footer', 'wi_maybe_enqueue_live_host_cta_for_sc_live_room', 1 );
// Include Block Editor & Site Editor Theme Override Manager
$theme_override_file = __DIR__ . '/block-editor-theme-override.php';
if ( file_exists( $theme_override_file ) ) {
    require_once $theme_override_file;
}
// webinarignition_post_built_with_layout_builder — see inc/wi-builder-context.php (always loaded).
/**
 * Register the minimal SC-form stylesheet once so it can be enqueued from any hook.
 *
 * @return void
 */
if ( !function_exists( 'webinarignition_register_minimal_sc_form_style' ) ) {
    function webinarignition_register_minimal_sc_form_style() {
        if ( wp_style_is( 'wi_sc_form', 'registered' ) ) {
            return;
        }
        $ver = ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : '1' );
        $url = ( defined( 'WEBINARIGNITION_URL' ) ? WEBINARIGNITION_URL : plugins_url( '/', dirname( __FILE__ ) ) );
        wp_register_style(
            'wi_sc_form',
            $url . 'inc/lp/css/wi-sc-form.css',
            array(),
            $ver
        );
    }

    add_action( 'wp_enqueue_scripts', 'webinarignition_register_minimal_sc_form_style', 1 );
}
/**
 * True on the frontend when the active theme is FSE/block and the current singular page is WI-managed.
 * Used to skip legacy landing-page CSS (purple/green TT5-era stack) so theme.json + companion styles apply.
 */
if ( !function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) ) {
    function webinarignition_wi_page_use_native_theme_assets() {
        if ( !class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
            return false;
        }
        if ( !WebinarIgnition_Theme_Manager::active_theme_is_fse() ) {
            return false;
        }
        if ( is_singular() && function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( get_the_ID() ) ) {
            return false;
        }
        if ( is_singular() && function_exists( 'webinarignition_post_built_with_layout_builder' ) && !function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder( get_the_ID() ) ) {
            return false;
        }
        // Old webinars (pre-GB, no custom_registration_pages, or fe_template='lp') use standalone
        // Bootstrap-based CP templates. They need Bootstrap/Foundation/WI CSS on the webinar main
        // post or in a TY URL context.
        // Custom registration pages of old webinars use Blocksy + shortcode (no Bootstrap needed).
        $_native_wi_id = (int) get_query_var( 'wi_webinar_id' );
        if ( !$_native_wi_id ) {
            $_native_wi_id = absint( get_post_meta( get_the_ID(), 'webinarignitionx_meta_box_select', true ) );
        }
        if ( $_native_wi_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
            $_native_wd = WebinarignitionManager::webinarignition_get_webinar_data( $_native_wi_id );
            // Old = no custom_registration_pages. fe_template='lp' does NOT make a new GB webinar "old".
            // New GB webinars use Blocksy CSS; Bootstrap only needed for truly old standalone templates.
            $_native_is_old = !empty( $_native_wd ) && empty( $_native_wd->custom_registration_pages );
            if ( $_native_is_old ) {
                $_native_wp_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $_native_wi_id );
                $_is_ty_url = isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] );
                $_is_main_post = (int) get_the_ID() === (int) $_native_wp_post_id;
                if ( $_is_main_post || $_is_ty_url ) {
                    return false;
                    // Old CP standalone template: needs Bootstrap/Foundation/WI CSS.
                }
            }
        }
        // Live / replay watch: webinarignition_page may be unset during early hooks; still use FSE CTAs.
        if ( isset( $_GET['webinar'] ) && (wi_request_live_webinar_query_flags_active() || isset( $_GET['replay'] ) || !empty( $_GET['watch_type'] )) ) {
            $post_id_watch = WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
            $wid_watch = (int) get_query_var( 'webinar_id' );
            if ( !$wid_watch && $post_id_watch > 0 ) {
                $wid_watch = absint( get_post_meta( $post_id_watch, 'webinarignitionx_meta_box_select', true ) );
            }
            if ( $wid_watch > 0 && class_exists( 'WebinarignitionManager' ) ) {
                $_wd_w = WebinarignitionManager::webinarignition_get_webinar_data( $wid_watch );
                $_old_w = !empty( $_wd_w ) && empty( $_wd_w->custom_registration_pages );
                $_main_w = $post_id_watch > 0 && (int) $post_id_watch === (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $wid_watch );
                if ( !($_old_w && $_main_w) ) {
                    return true;
                }
            } elseif ( $post_id_watch > 0 ) {
                return true;
            }
        }
        if ( WebinarIgnition_Theme_Manager::current_page_has_wi_content() ) {
            return true;
        }
        $post_id = WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
        // Gutenberg may store WI shortcodes inside block markup; meta flags are sometimes missing on hybrid pages.
        if ( $post_id > 0 ) {
            $content = (string) get_post_field( 'post_content', $post_id );
            if ( $content !== '' && strpos( $content, 'wi_webinar_block' ) !== false ) {
                return true;
            }
        }
        // Thank-you URL may target a user-picked page that lacks WI meta keys.
        $webinar_data = get_query_var( 'webinar_data' );
        if ( is_object( $webinar_data ) && $post_id > 0 && !empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $post_id ) {
            return true;
        }
        // Registration / funnel query var (set early on some URLs; absent on FSE pretty permalinks until template runs).
        $wi_page = get_query_var( 'webinarignition_page' );
        if ( $wi_page && in_array( (string) $wi_page, [
            'registration',
            'thank_you',
            'preview_auto_thankyou',
            'countdown',
            'webinar',
            'live',
            'closed',
            'replay_page',
            'replay_custom',
            'preview-replay'
        ], true ) ) {
            return $post_id > 0 || (bool) get_query_var( 'webinar_id' );
        }
        return false;
    }

}
/**
 * Block-theme registration pages that render via [wi_webinar_block]: use theme palette for CTAs
 * (enqueue webinar-modern + skip dashboard opt-in button colors). Broader than
 * webinarignition_wi_page_use_native_theme_assets() so shortcode output still matches after late query setup.
 */
if ( !function_exists( 'webinarignition_use_fse_theme_for_registration_shortcode_output' ) ) {
    function webinarignition_use_fse_theme_for_registration_shortcode_output() {
        $wi_tt25_bridge = class_exists( 'WebinarIgnition_Theme_Manager' ) && WebinarIgnition_Theme_Manager::wi_request_needs_scoped_color_bridge();
        $is_block_theme = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
        // Hello Elementor + Elementor-built WI pages: not a block theme, but TT25 colour bridge still loads — use FSE CTA + webinar-modern.css.
        if ( !$is_block_theme && !$wi_tt25_bridge ) {
            return false;
        }
        // Layout builders: allow FSE opt-in styling when this request loads the TT25/FSE colour bridge (same URLs as Site Editor colours).
        if ( is_singular() && !$wi_tt25_bridge ) {
            $_wi_lb_pid = (int) get_queried_object_id();
            if ( $_wi_lb_pid && webinarignition_post_built_with_layout_builder( $_wi_lb_pid ) ) {
                return false;
            }
        }
        if ( function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets() ) {
            return true;
        }
        if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && WebinarIgnition_Theme_Manager::current_page_has_wi_content() ) {
            return true;
        }
        /**
         * Gutenberg / regular pages that embed [wi_webinar_block] are often not "WI-managed" in post meta.
         * During shortcode render, global $post is reliable; get_queried_object_id() can still be 0 in edge cases.
         */
        global $post;
        if ( $post instanceof WP_Post && $post->ID > 0 ) {
            $host_content = (string) $post->post_content;
            if ( $host_content !== '' ) {
                if ( strpos( $host_content, 'wi_webinar_block' ) !== false || strpos( $host_content, 'wi_grid' ) !== false ) {
                    return true;
                }
                if ( function_exists( 'has_shortcode' ) && (has_shortcode( $host_content, 'wi_webinar_block' ) || has_shortcode( $host_content, 'wi_grid' )) ) {
                    return true;
                }
            }
            if ( $wi_tt25_bridge ) {
                $el = get_post_meta( $post->ID, '_elementor_data', true );
                if ( is_string( $el ) && $el !== '' && (strpos( $el, 'wi_webinar_block' ) !== false || strpos( $el, 'wi_grid' ) !== false) ) {
                    return true;
                }
            }
        }
        $post_id = (int) get_queried_object_id();
        if ( $post_id <= 0 && class_exists( 'WebinarIgnition_Theme_Manager' ) ) {
            $post_id = WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
        }
        if ( $post_id > 0 ) {
            $content = (string) get_post_field( 'post_content', $post_id );
            if ( $content !== '' && (strpos( $content, 'wi_webinar_block' ) !== false || strpos( $content, 'wi_grid' ) !== false) ) {
                return true;
            }
            if ( $wi_tt25_bridge ) {
                $el = get_post_meta( $post_id, '_elementor_data', true );
                if ( is_string( $el ) && $el !== '' && (strpos( $el, 'wi_webinar_block' ) !== false || strpos( $el, 'wi_grid' ) !== false) ) {
                    return true;
                }
            }
        }
        return (bool) $wi_tt25_bridge;
    }

}
/**
 * True when lp_optin_btn_color should drive button fill (non-empty and visibly opaque).
 * Empty, transparent, or fully transparent rgba are treated as unset so HC Legacy can fall back to default green.
 *
 * @param mixed $raw Value from webinar data lp_optin_btn_color.
 * @return bool
 */
if ( !function_exists( 'webinarignition_lp_optin_btn_color_is_effective' ) ) {
    function webinarignition_lp_optin_btn_color_is_effective(  $raw  ) {
        $s = strtolower( trim( (string) $raw ) );
        if ( '' === $s ) {
            return false;
        }
        if ( 'transparent' === $s ) {
            return false;
        }
        if ( preg_match( '/^rgba?\\(\\s*0\\s*,\\s*0\\s*,\\s*0\\s*,\\s*0\\s*\\)$/i', $s ) ) {
            return false;
        }
        return true;
    }

}
/**
 * Whether registration opt-in should use FSE/block-theme CTA styling (theme palette, wi-fse-primary-cta).
 * HC Legacy (hardcoded LP tpl-01/02/03) always uses dashboard Registration settings + LP inline CSS only.
 *
 * @param int $campaign_id WebinarIgnition campaign id.
 * @return bool
 */
if ( !function_exists( 'webinarignition_use_fse_native_cta_for_registration_optin' ) ) {
    function webinarignition_use_fse_native_cta_for_registration_optin(  $campaign_id  ) {
        $campaign_id = (int) $campaign_id;
        // Native FSE/block registration pages should always use the shared theme CTA so the
        // webinar opt-in matches sibling buttons (hero CTAs, media overlays, block buttons), even
        // when an older webinar still carries a stored dashboard button colour or legacy page mode.
        if ( function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets() ) {
            return true;
        }
        if ( function_exists( 'webinarignition_storefront_renders_wi_funnel_in_native_theme' ) && webinarignition_storefront_renders_wi_funnel_in_native_theme() && class_exists( 'WebinarIgnition_Theme_Manager' ) && WebinarIgnition_Theme_Manager::current_page_has_wi_content() ) {
            return true;
        }
        if ( $campaign_id > 0 && function_exists( 'wi_get_page_mode' ) && 'legacy' === wi_get_page_mode( $campaign_id ) ) {
            return false;
        }
        return function_exists( 'webinarignition_use_fse_theme_for_registration_shortcode_output' ) && webinarignition_use_fse_theme_for_registration_shortcode_output();
    }

}
// Ensure proper Site Editor flow for registration pages
if ( !function_exists( 'webinarignition_setup_site_editor_flow' ) ) {
    function webinarignition_setup_site_editor_flow() {
        // Only run in Site Editor context
        if ( !webinarignition_is_site_editor_request() ) {
            return;
        }
        // Block theme or Blocksy (native WI funnel): use the active theme in Site Editor.
        // Do not use active_theme_is_fse() here — Hello (etc.) can have theme.json / palette
        // without being a usable block theme for core Site Editor; those need the TT25 shim.
        if ( function_exists( 'webinarignition_storefront_renders_wi_funnel_in_native_theme' ) && webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
            return;
        }
        // Classic / page-builder storefront: emulate a block theme in Site Editor via Twenty Twenty-Five
        add_filter( 'stylesheet', function () {
            return 'twentytwentyfive';
        }, PHP_INT_MAX );
        add_filter( 'template', function () {
            return 'twentytwentyfive';
        }, PHP_INT_MAX );
        // Ensure block theme support
        add_theme_support( 'block-templates' );
        add_theme_support( 'block-template-parts' );
        add_theme_support( 'editor-styles' );
        add_theme_support( 'wp-block-styles' );
        // Override theme support checks for Site Editor
        add_filter(
            'current_theme_supports',
            function ( $supports, $feature ) {
                if ( in_array( $feature, [
                    'block-templates',
                    'block-template-parts',
                    'editor-styles',
                    'wp-block-styles'
                ] ) ) {
                    return true;
                }
                return $supports;
            },
            10,
            2
        );
    }

    // Hook early to set up Site Editor flow
    add_action( 'init', 'webinarignition_setup_site_editor_flow', 1 );
}
// Helper function to detect Site Editor requests
if ( !function_exists( 'webinarignition_is_site_editor_request' ) ) {
    function webinarignition_is_site_editor_request() {
        // Check if this is a Site Editor request
        $is_site_editor = false;
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            $request_uri = $_SERVER['REQUEST_URI'];
            // Check for Site Editor URLs
            if ( strpos( $request_uri, 'site-editor.php' ) !== false ) {
                $is_site_editor = true;
            }
            // Check for Site Editor canvas parameter
            if ( isset( $_GET['canvas'] ) && $_GET['canvas'] === 'edit' ) {
                $is_site_editor = true;
            }
            // Check for Site Editor postId parameter (editing specific page)
            if ( isset( $_GET['postId'] ) && is_admin() ) {
                $is_site_editor = true;
            }
        }
        // Check for REST API requests from Site Editor
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            if ( isset( $_SERVER['HTTP_REFERER'] ) && strpos( $_SERVER['HTTP_REFERER'], 'site-editor' ) !== false ) {
                $is_site_editor = true;
            }
        }
        // Check if we're in admin context with Site Editor indicators
        if ( is_admin() && (isset( $_GET['postId'] ) && isset( $_GET['postType'] ) || isset( $_GET['canvas'] ) && $_GET['canvas'] === 'edit' || isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) !== false) ) {
            $is_site_editor = true;
        }
        if ( $is_site_editor ) {
        }
        return $is_site_editor;
    }

}
// Helper function to check if Site Editor is being used for a registration page
if ( !function_exists( 'webinarignition_is_site_editor_for_registration_page' ) ) {
    function webinarignition_is_site_editor_for_registration_page() {
        $post_id = null;
        // Check if we're editing a Twenty Twenty-Five template (allow this)
        if ( isset( $_GET['p'] ) && strpos( $_GET['p'], '/wp_template/' ) !== false ) {
            $template_path = $_GET['p'];
            if ( strpos( $template_path, 'twentytwentyfive' ) !== false ) {
                return true;
            }
        }
        // Try to get post ID from various Site Editor parameters
        if ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
        } elseif ( isset( $_GET['p'] ) ) {
            // Handle encoded post parameter for specific pages
            $post_path = urldecode( $_GET['p'] );
            if ( strpos( $post_path, '/wp_template/' ) === false ) {
                // This is a page, not a template
                if ( strpos( $post_path, '/' ) !== false ) {
                    $path_parts = explode( '/', trim( $post_path, '/' ) );
                    $slug = end( $path_parts );
                    $post = get_page_by_path( $slug );
                    if ( $post ) {
                        $post_id = $post->ID;
                    }
                }
            }
        }
        // If no post ID found, return false (unless it was a template)
        if ( !$post_id ) {
            return false;
        }
        // Check if this post is a registration page
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        $is_registration_page = !empty( $webinar_id );
        return $is_registration_page;
    }

}
// Minimal safe theme switching - only when absolutely necessary
if ( !function_exists( 'webinarignition_minimal_theme_switch' ) ) {
    function webinarignition_minimal_theme_switch(  $target_theme  ) {
        // Ensure target theme is a valid string
        if ( !is_string( $target_theme ) || empty( $target_theme ) ) {
            return false;
        }
        static $wi_minimal_theme_switch_applied = false;
        if ( $wi_minimal_theme_switch_applied ) {
            return true;
        }
        $wi_minimal_theme_switch_applied = true;
        // Only apply the most essential filters with extra safety
        add_filter( 'stylesheet', function ( $stylesheet ) use($target_theme) {
            // Extra safety check
            if ( !is_string( $target_theme ) || empty( $target_theme ) ) {
                return $stylesheet;
            }
            return $target_theme;
        }, 999 );
        // Lower priority to avoid conflicts
        add_filter( 'template', function ( $template ) use($target_theme) {
            // Extra safety check
            if ( !is_string( $target_theme ) || empty( $target_theme ) ) {
                return $template;
            }
            return $target_theme;
        }, 999 );
        // Lower priority to avoid conflicts
        // Core caches wp_is_block_theme() in $GLOBALS['_wp_is_block_theme'] on first call (often while the
        // storefront theme is still active). Bust so admin bar, enqueue, and WI landing CSS see the switched theme.
        if ( array_key_exists( '_wp_is_block_theme', $GLOBALS ) ) {
            unset($GLOBALS['_wp_is_block_theme']);
        }
        return true;
    }

}
// DISABLED - Aggressive theme switching was causing conflicts
// We'll use a simpler approach that doesn't interfere with WordPress core
// DISABLED - Ultra-early theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_ultra_early_theme_switch' ) ) {
    function webinarignition_ultra_early_theme_switch() {
        // Check if WordPress functions are available
        if ( !function_exists( 'get_option' ) || !function_exists( 'get_post_meta' ) || !function_exists( 'is_admin' ) ) {
            return;
        }
        // Only run on frontend or Site Editor
        if ( is_admin() && !(isset( $_GET['postId'] ) || strpos( $_SERVER['REQUEST_URI'], 'site-editor' ) !== false) ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        $post_id = null;
        $is_registration_page = false;
        // Multiple methods to detect registration page
        if ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
        } elseif ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( !is_admin() && isset( $_SERVER['REQUEST_URI'] ) ) {
            // Parse URL to find the page
            $request_uri = trim( wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
            // Try different methods to get the post
            if ( $request_uri ) {
                // Method 1: Direct page lookup
                $post = get_page_by_path( $request_uri );
                if ( !$post ) {
                    // Method 2: Try with trailing slash removed
                    $post = get_page_by_path( rtrim( $request_uri, '/' ) );
                }
                if ( !$post ) {
                    // Method 3: Try to get from URL segments
                    $segments = explode( '/', $request_uri );
                    foreach ( $segments as $segment ) {
                        if ( $segment ) {
                            $post = get_page_by_path( $segment );
                            if ( $post ) {
                                break;
                            }
                        }
                    }
                }
                $post_id = ( $post ? $post->ID : null );
            }
        }
        // Check if this is a registration page
        if ( $post_id ) {
            if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
                return;
            }
            $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        }
        if ( !$is_registration_page ) {
            return;
        }
        // Force theme switch immediately
        $target_theme = 'twentytwentyfive';
        // Apply theme switch safely
        webinarignition_apply_safe_theme_filters( $target_theme );
        // Also override current theme name
        add_filter( 'pre_option_current_theme', function ( $pre_option ) use($target_theme) {
            if ( is_string( $target_theme ) && !empty( $target_theme ) && function_exists( 'wp_get_theme' ) ) {
                $theme = wp_get_theme( $target_theme );
                return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
            }
            return $pre_option;
        }, PHP_INT_MAX );
        // Ensure theme directory is updated
        add_filter( 'theme_root', function ( $theme_root ) use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get_theme_root() : $theme_root );
        }, PHP_INT_MAX );
    }

    // Hook into the earliest possible WordPress action
    add_action( 'muplugins_loaded', 'webinarignition_ultra_early_theme_switch', 1 );
    add_action( 'plugins_loaded', 'webinarignition_ultra_early_theme_switch', 1 );
}
// DISABLED - Immediate theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_immediate_theme_switch' ) ) {
    function webinarignition_immediate_theme_switch() {
        // Skip if in admin (except for Site Editor)
        if ( is_admin() && !(isset( $_GET['postId'] ) && strpos( $_SERVER['REQUEST_URI'], 'site-editor' ) !== false) ) {
            return;
        }
        // Check if WordPress functions are available
        if ( !function_exists( 'get_option' ) || !function_exists( 'get_post_meta' ) ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        $post_id = null;
        $is_registration_page = false;
        // Try to detect registration page from URL
        if ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
        } elseif ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( !is_admin() && isset( $_SERVER['REQUEST_URI'] ) ) {
            // Parse URL to find the page
            $request_uri = trim( wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
            if ( $request_uri && function_exists( 'get_page_by_path' ) ) {
                // Try to get post by path
                $post = get_page_by_path( $request_uri );
                if ( !$post ) {
                    // Try without trailing slash
                    $post = get_page_by_path( rtrim( $request_uri, '/' ) );
                }
                if ( !$post ) {
                    // Try URL segments
                    $segments = explode( '/', $request_uri );
                    foreach ( $segments as $segment ) {
                        if ( $segment ) {
                            $post = get_page_by_path( $segment );
                            if ( $post ) {
                                break;
                            }
                        }
                    }
                }
                $post_id = ( $post ? $post->ID : null );
            }
        }
        // Check if this is a registration page
        if ( $post_id ) {
            $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        }
        if ( $is_registration_page ) {
            $target_theme = 'twentytwentyfive';
            $current_theme = get_option( 'stylesheet' );
            if ( $current_theme !== $target_theme ) {
                // Apply immediate theme override safely
                webinarignition_apply_safe_theme_filters( $target_theme );
            }
        }
    }

    // Hook this function to run early but safely
    add_action( 'plugins_loaded', 'webinarignition_immediate_theme_switch', 1 );
}
if ( !function_exists( 'webinarignition_disable_admin_bar' ) ) {
    add_action( 'template_redirect', 'webinarignition_disable_admin_bar' );
    function webinarignition_disable_admin_bar() {
        // Check if the user is logged in and does not have 'manage_options' (non-admin users)
        if ( is_user_logged_in() && !current_user_can( 'manage_options' ) ) {
            // Fetch the option for hiding the admin bar
            $hide_admin_bar = absint( get_option( 'webinarignition_hide_top_admin_bar', 1 ) );
            // If the option is set to 1, hide the admin bar
            if ( $hide_admin_bar === 1 ) {
                add_filter( 'show_admin_bar', '__return_false' );
            }
        }
    }

}
if ( !function_exists( 'webinarignition_get_shortcode_attributes' ) ) {
    function webinarignition_get_shortcode_attributes(  $shortcode_tag  ) {
        global $post;
        $contents = array();
        // 1. Page / Post content
        if ( isset( $post->post_content ) ) {
            $contents[] = $post->post_content;
        }
        if ( isset( $post->ID ) && class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array('WebinarIgnition_Theme_Manager', 'collect_markup_source_strings') ) ) {
            foreach ( WebinarIgnition_Theme_Manager::collect_markup_source_strings( (int) $post->ID ) as $chunk ) {
                if ( is_string( $chunk ) && '' !== $chunk ) {
                    $contents[] = $chunk;
                }
            }
        }
        // 2. Classic widgets (text widgets: sidebar & footer)
        $sidebars = wp_get_sidebars_widgets();
        foreach ( $sidebars as $widgets ) {
            if ( empty( $widgets ) ) {
                continue;
            }
            foreach ( $widgets as $widget_id ) {
                $base = _get_widget_id_base( $widget_id );
                $option = get_option( 'widget_' . $base );
                if ( empty( $option ) ) {
                    continue;
                }
                foreach ( $option as $instance ) {
                    if ( is_array( $instance ) && !empty( $instance['text'] ) ) {
                        $contents[] = $instance['text'];
                    }
                }
            }
        }
        // 3. Block widgets (Gutenberg)
        $block_widgets = get_option( 'widget_block' );
        if ( !empty( $block_widgets ) ) {
            foreach ( $block_widgets as $widget ) {
                if ( !empty( $widget['content'] ) ) {
                    $contents[] = $widget['content'];
                }
            }
        }
        // 4. FSE header / footer template parts
        $template_parts = get_posts( array(
            'post_type'   => 'wp_template_part',
            'numberposts' => -1,
        ) );
        foreach ( $template_parts as $part ) {
            if ( !empty( $part->post_content ) ) {
                $contents[] = $part->post_content;
            }
        }
        // ---------- SHORTCODE PARSING (same logic as before) ----------
        $output = array();
        $pattern = get_shortcode_regex( array($shortcode_tag) );
        foreach ( array_unique( array_map( 'strval', $contents ) ) as $content ) {
            $content = html_entity_decode( wp_unslash( $content ), ENT_QUOTES, get_bloginfo( 'charset' ) );
            if ( !has_shortcode( $content, $shortcode_tag ) ) {
                continue;
            }
            if ( preg_match_all( '/' . $pattern . '/s', $content, $matches ) ) {
                $keys = array();
                foreach ( $matches[0] as $key => $value ) {
                    $get = str_replace( ' ', '&', trim( $matches[3][$key] ) );
                    $get = str_replace( '"', '', $get );
                    parse_str( $get, $sub_output );
                    $keys = array_unique( array_merge( $keys, array_keys( $sub_output ) ) );
                    $output[] = $sub_output;
                }
                if ( $keys && $output ) {
                    foreach ( $output as $i => $value ) {
                        foreach ( $keys as $attr_key ) {
                            $output[$i][$attr_key] = ( isset( $output[$i][$attr_key] ) ? $output[$i][$attr_key] : null );
                        }
                        ksort( $output[$i] );
                    }
                }
            }
        }
        return ( !empty( $output ) ? $output : false );
    }

}
//end if
if ( !function_exists( 'webinarignition_post_has_webinar_id' ) ) {
    /**
     * Check if current $post has webinar_id in meta, or in shortcodes used in it.
     *
     * @return int|void
     */
    function webinarignition_post_has_webinar_id() {
        $webinar_id = 0;
        if ( is_singular( 'page' ) ) {
            global $post;
            $webinar_id = absint( get_post_meta( $post->ID, 'webinarignitionx_meta_box_select', true ) );
            // Check if webinar page
            if ( empty( $webinar_id ) ) {
                $webinar_id = absint( get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) );
            }
            if ( empty( $webinar_id ) && function_exists( 'wi_lookup_campaign_id_for_custom_thankyou_page' ) ) {
                $webinar_id = wi_lookup_campaign_id_for_custom_thankyou_page( (int) $post->ID );
            }
            if ( empty( $webinar_id ) ) {
                // Check if custom page has WI registration shortcodes
                $page_shortcodes = webinarignition_get_shortcode_attributes( 'wi_webinar_block' );
                if ( !empty( $page_shortcodes ) && is_array( $page_shortcodes ) ) {
                    foreach ( $page_shortcodes as $page_shortcode ) {
                        if ( isset( $page_shortcode['id'] ) && !empty( $page_shortcode['id'] ) ) {
                            $webinar_id = absint( $page_shortcode['id'] );
                            if ( !empty( $webinar_id ) ) {
                                break;
                            }
                        }
                    }
                }
            }
        }
        //end if
        return $webinar_id;
    }

}
//end if
if ( !function_exists( 'wi_bootstrap_console_query_vars_early' ) ) {
    /**
     * Console runs at template_redirect; query vars must exist before wp_enqueue_scripts.
     */
    function wi_bootstrap_console_query_vars_early() {
        if ( is_admin() || !isset( $_GET['console'] ) ) {
            return;
        }
        if ( !is_user_logged_in() ) {
            return;
        }
        if ( !function_exists( 'webinarignition_post_has_webinar_id' ) ) {
            return;
        }
        $webinar_id = (int) webinarignition_post_has_webinar_id();
        if ( $webinar_id < 1 ) {
            return;
        }
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'webinarignition_page', 'console' );
    }

    add_action( 'wp', 'wi_bootstrap_console_query_vars_early', 0 );
}
if ( !function_exists( 'wi_bootstrap_hc_ty_wait_query_vars_early' ) ) {
    /**
     * HC live deep-link TY wait must set query vars before wp_enqueue_scripts (runs on wp).
     */
    function wi_bootstrap_hc_ty_wait_query_vars_early() {
        if ( is_admin() || !is_singular( 'page' ) ) {
            return;
        }
        $post_id = (int) get_queried_object_id();
        $webinar_id = ( function_exists( 'webinarignition_post_has_webinar_id' ) ? (int) webinarignition_post_has_webinar_id() : 0 );
        if ( $webinar_id < 1 && $post_id > 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
            $webinar_id = (int) wi_ty_resolve_campaign_id_for_post( $post_id );
        }
        if ( $webinar_id < 1 || !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        if ( !function_exists( 'wi_is_ty_wait_on_live_deep_link' ) || !wi_is_ty_wait_on_live_deep_link( $webinar_data ) ) {
            return;
        }
        set_query_var( 'wi_webinar_id', $webinar_id );
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'webinar_data', $webinar_data );
        set_query_var( 'webinarignition_page', 'thank_you' );
    }

}
add_action( 'wp', 'wi_bootstrap_hc_ty_wait_query_vars_early', 0 );
if ( !function_exists( 'wi_calendar_export_maybe_redirect' ) ) {
    /**
     * Early calendar export (Google redirect / ICS download) before theme output.
     *
     * @param object $webinar_data Webinar row.
     * @param int    $webinar_id   Campaign id.
     * @return bool True when handled (script exited).
     */
    function wi_calendar_export_maybe_redirect(  $webinar_data, $webinar_id  ) {
        if ( !class_exists( 'WebinarignitionManager' ) || !WebinarignitionManager::webinarignition_url_is_calendar_page() ) {
            return false;
        }
        if ( function_exists( 'nocache_headers' ) ) {
            nocache_headers();
        }
        while ( ob_get_level() > 0 ) {
            ob_end_clean();
        }
        $webinar_id = (int) $webinar_id;
        set_query_var( 'wi_webinar_id', $webinar_id );
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'webinar_data', $webinar_data );
        /**
         * @var $leadId
         * @var $lead
         * @var $leadinfo
         */
        extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
        // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
        $_wi_lid_get = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_lid_norm = trim( rawurldecode( $_wi_lid_get ) );
        if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && function_exists( 'wi_live_room_host_identity' ) ) {
            $wi_host_preview_lead = wi_live_room_host_identity( $webinar_data );
            if ( is_object( $wi_host_preview_lead ) ) {
                $leadId = ( !empty( $wi_host_preview_lead->hash_ID ) ? (string) $wi_host_preview_lead->hash_ID : '11111' );
                $leadinfo = $wi_host_preview_lead;
                $lead = $wi_host_preview_lead;
            }
        } elseif ( '' !== $_wi_lid_norm && 0 !== strcasecmp( $_wi_lid_norm, '[lead_id]' ) ) {
            $leadId = $_wi_lid_get;
            $leadinfo = ( function_exists( 'wi_lead_lookup_canonical' ) ? wi_lead_lookup_canonical( $leadId, $webinar_data, true ) : null );
            if ( !is_object( $leadinfo ) && function_exists( 'wi_resolve_participant_lead' ) ) {
                $leadinfo = wi_resolve_participant_lead( $leadId, $webinar_data, true );
            }
            $lead = $leadinfo;
        }
        $inc_dir = __DIR__;
        if ( isset( $_GET['googlecalendar'] ) ) {
            include $inc_dir . '/lp/google.php';
            exit;
        }
        if ( isset( $_GET['ics'] ) ) {
            include $inc_dir . '/lp/ics.php';
            exit;
        }
        if ( isset( $_GET['googlecalendarA'] ) ) {
            include $inc_dir . '/lp/googleA.php';
            exit;
        }
        if ( isset( $_GET['icsA'] ) ) {
            include $inc_dir . '/lp/icsA.php';
            exit;
        }
        return false;
    }

}
if ( !function_exists( 'webinarignition_template_redirect' ) ) {
    function webinarignition_template_redirect() {
        $webinar_id = webinarignition_post_has_webinar_id();
        if ( empty( $webinar_id ) && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
            $_wi_tr_fallback_pid = wi_resolve_live_join_flow_post_id();
            if ( $_wi_tr_fallback_pid > 0 ) {
                $webinar_id = absint( get_post_meta( $_wi_tr_fallback_pid, 'webinarignitionx_webinar_id', true ) );
                if ( empty( $webinar_id ) ) {
                    $webinar_id = absint( get_post_meta( $_wi_tr_fallback_pid, 'webinarignitionx_meta_box_select', true ) );
                }
            }
        }
        if ( !empty( $webinar_id ) ) {
            $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            if ( !empty( $webinar_data ) ) {
                set_query_var( 'wi_webinar_id', $webinar_id );
                // Robust early console route. Handles ?console on ANY page that resolved to a
                // valid webinar via post-meta — no permalink-equality drift, no lead/status
                // branch fall-through. nocache_headers() prevents Breeze/Varnish from serving
                // cached anonymous responses to logged-in admins/hosts.
                if ( isset( $_GET['console'] ) && function_exists( 'webinarignition_display_console_page' ) ) {
                    if ( function_exists( 'nocache_headers' ) ) {
                        nocache_headers();
                    }
                    while ( ob_get_level() > 0 ) {
                        ob_end_clean();
                    }
                    // These two query vars let class-frontend-scripts.php find $webinar and
                    // emit WEBINARIGNITION.webinar + webinar_user_roles into the JS bootstrap.
                    set_query_var( 'webinar_id', $webinar_id );
                    set_query_var( 'webinar_data', $webinar_data );
                    set_query_var( 'webinarignition_page', 'console' );
                    webinarignition_display_console_page( $webinar_data, $webinar_id );
                    return;
                }
                if ( function_exists( 'wi_calendar_export_maybe_redirect' ) && wi_calendar_export_maybe_redirect( $webinar_data, $webinar_id ) ) {
                    return;
                }
                // 1-click / register-now: must run before GB SC template_include handoff (template_cb never runs there).
                if ( isset( $_GET['register-now'] ) && function_exists( 'webinarignition_display_auto_register_page' ) ) {
                    set_query_var( 'webinar_id', $webinar_id );
                    set_query_var( 'webinar_data', $webinar_data );
                    set_query_var( 'webinarignition_page', 'auto_register' );
                    webinarignition_display_auto_register_page( $webinar_data, $webinar_id );
                    return;
                }
                // GB live join: standalone Modern Room before GB SC / layout-builder handoff (template_cb skipped there).
                if ( function_exists( 'wi_try_standalone_modern_room_funnel_for_post' ) ) {
                    wi_try_standalone_modern_room_funnel_for_post( wi_resolve_live_join_flow_post_id() );
                }
                do_action( 'webinarignition_template_redirect', $webinar_data );
            }
        }
    }

    add_action( 'template_redirect', 'webinarignition_template_redirect' );
}
// Check if URL has any WI dashboard parameters, and current user has access
if ( !function_exists( 'webinarignition_is_dashboard_url' ) ) {
    function webinarignition_is_dashboard_url() {
        $has_dashboard_url_params = false;
        $dashboard_get_params = array(
            'console',
            'csv_key',
            'trkorder',
            'register-now'
        );
        foreach ( $dashboard_get_params as $dashboard_get_param ) {
            if ( isset( $_GET[$dashboard_get_param] ) ) {
                $has_dashboard_url_params = true;
                break;
            }
        }
        // If parameters found, then check if user has access
        if ( $has_dashboard_url_params ) {
            if ( current_user_can( 'edit_posts' ) ) {
                return true;
            }
            if ( isset( $_GET['console'] ) && is_user_logged_in() ) {
                $wi_console_id = 0;
                if ( function_exists( 'wi_resolve_hcr_room_campaign_id' ) ) {
                    $wi_console_id = wi_resolve_hcr_room_campaign_id();
                }
                if ( $wi_console_id < 1 && function_exists( 'wi_resolve_webinar_id_for_console_request' ) ) {
                    $wi_console_id = wi_resolve_webinar_id_for_console_request();
                }
                if ( $wi_console_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
                    $wi_console_data = WebinarignitionManager::webinarignition_get_webinar_data( $wi_console_id );
                    if ( !empty( $wi_console_data ) && function_exists( 'wi_user_can_access_live_console' ) && wi_user_can_access_live_console( $wi_console_data ) ) {
                        return true;
                    }
                }
            }
            return false;
        }
        return $has_dashboard_url_params;
    }

}
//end if
if ( !function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) ) {
    /**
     * True when a logged-in funnel editor or WI preview request should not be redirected like a guest.
     *
     * @param int $post_id Current singular post ID (0 when unknown).
     * @return bool
     */
    function wi_user_can_bypass_wi_funnel_guest_redirects(  $post_id = 0  ) {
        $post_id = (int) $post_id;
        if ( !is_user_logged_in() ) {
            return false;
        }
        if ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) ) {
            return true;
        }
        if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
            return true;
        }
        // Dashboard / editor TY links: ?preview=true without WP core is_preview().
        if ( isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && current_user_can( 'edit_posts' ) ) {
            return true;
        }
        return false;
    }

}
//end if
if ( !function_exists( 'webinarignition_wp' ) ) {
    function webinarignition_wp() {
        $webinar_id = webinarignition_post_has_webinar_id();
        if ( !empty( $webinar_id ) ) {
            global $post;
            $is_confirmed_set = WebinarignitionManager::webinarignition_url_is_confirmed_set();
            $lead_id = WebinarignitionManager::webinarignition_url_has_valid_lead_id();
            $is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
            $is_calendar_page = WebinarignitionManager::webinarignition_url_is_calendar_page();
            $is_auto_login_enabled = wp_validate_boolean( absint( get_option( 'webinarignition_registration_auto_login', 1 ) ) );
            $do_auto_login = apply_filters( 'webinarignition_do_auto_login', $is_auto_login_enabled, $webinar_id );
            if ( $do_auto_login && $lead_id && !$is_preview_page ) {
                do_action( 'webinarignition_auto_login', $webinar_id, $lead_id );
            }
        }
    }

    add_action( 'wp', 'webinarignition_wp' );
}
//end if
if ( !function_exists( 'webinarignition_after_user_auto_log_in_cb' ) ) {
    function webinarignition_after_user_auto_log_in_cb(  $user_id, $webinar_id, $lead_id  ) {
        if ( is_single() ) {
            $redirect_params = array(
                'live'       => '1',
                'lid'        => $lead_id,
                'watch_type' => 'live',
            );
            $watch_type = sanitize_text_field( filter_input( INPUT_GET, 'watch_type', FILTER_SANITIZE_SPECIAL_CHARS ) );
            if ( !empty( $watch_type ) ) {
                $redirect_params['watch_type'] = $watch_type;
            }
            wp_safe_redirect( add_query_arg( $redirect_params, get_the_permalink() ) );
            exit;
        }
    }

    // add_action('webinarignition_after_user_auto_log_in', 'webinarignition_after_user_auto_log_in_cb', 10, 3);
}
//end if
if ( !function_exists( 'wi_ty_redirect_mask_email_for_log' ) ) {
    /**
     * Mask email for debug logs (no full PII). Used only when WI_DOI_DEBUG is true.
     *
     * @param string $email Raw or partial email string.
     * @return string Masked value or empty.
     */
    function wi_ty_redirect_mask_email_for_log(  $email  ) {
        $email = sanitize_email( (string) $email );
        if ( '' === $email || !is_email( $email ) ) {
            return '';
        }
        $parts = explode( '@', $email, 2 );
        if ( count( $parts ) !== 2 ) {
            return '';
        }
        $local = $parts[0];
        $domain = $parts[1];
        $prefix = ( strlen( $local ) > 2 ? substr( $local, 0, 2 ) : (( strlen( $local ) > 0 ? substr( $local, 0, 1 ) : '' )) );
        return $prefix . '...@' . $domain;
    }

}
if ( !function_exists( 'wi_ty_redirect_debug_log' ) ) {
    /**
     * Temporary TY / DOI funnel debug. Enable in wp-config.php: define( 'WI_DOI_DEBUG', true );
     *
     * @param string $event   Short event id.
     * @param array  $payload Context (no raw emails - use wi_ty_redirect_mask_email_for_log()).
     * @return void
     */
    function wi_ty_redirect_debug_log(  $event, $payload = array()  ) {
        if ( !defined( 'WI_DOI_DEBUG' ) || !WI_DOI_DEBUG ) {
            return;
        }
        if ( !is_array( $payload ) ) {
            $payload = array();
        }
        $payload['event'] = (string) $event;
        $payload['ts'] = gmdate( 'c' );
        $payload['req_uri'] = ( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '' );
        $payload['get_keys'] = ( is_array( $_GET ) ? array_keys( $_GET ) : array() );
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log( '[WI_DOI_TY] ' . wp_json_encode( $payload ) );
    }

}
if ( !function_exists( 'wi_doi_find_latest_lead_context_by_email' ) ) {
    /**
     * Find latest WI lead context for ESP/DOI bridge pages that only receive an email parameter.
     *
     * @param string $email Email address from the DOI return URL.
     * @return array{webinar_id:int,lead_id:string}|array{}
     */
    function wi_doi_find_latest_lead_context_by_email(  $email  ) {
        global $wpdb;
        $email = sanitize_email( (string) $email );
        if ( '' === $email || !is_email( $email ) ) {
            return array();
        }
        $is_protected = function_exists( 'wi_is_lead_id_protected' ) && wi_is_lead_id_protected();
        $tables = array($wpdb->prefix . 'webinarignition_leads', $wpdb->prefix . 'webinarignition_leads_evergreen');
        foreach ( $tables as $table ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT app_id, ID, hash_ID FROM `{$table}` WHERE email = %s ORDER BY ID DESC LIMIT 1", $email ), ARRAY_A );
            if ( empty( $row['app_id'] ) ) {
                continue;
            }
            $lead_id = ( $is_protected && !empty( $row['hash_ID'] ) ? (string) $row['hash_ID'] : (string) $row['ID'] );
            if ( '' === $lead_id || '0' === $lead_id ) {
                continue;
            }
            return array(
                'webinar_id' => (int) $row['app_id'],
                'lead_id'    => $lead_id,
            );
        }
        return array();
    }

}
if ( !function_exists( 'wi_doi_email_bridge_redirect_to_ty' ) ) {
    /**
     * Repair DOI bridge URLs that arrive with only an email parameter, before legacy helpers emit lid=0/plain IDs.
     *
     * @return void
     */
    function wi_doi_email_bridge_redirect_to_ty() {
        if ( is_admin() || !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $email = '';
        if ( !empty( $_GET['email'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['email'] ) );
        } elseif ( !empty( $_GET['mail'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['mail'] ) );
        } elseif ( !empty( $_GET['e'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['e'] ) );
        }
        if ( '' === $email || !is_email( $email ) ) {
            return;
        }
        $raw_lid = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['lid'] ) ) ) : '' );
        $norm_lid = trim( rawurldecode( $raw_lid ) );
        $bad_lid = '' === $norm_lid || '0' === $norm_lid || 0 === strcasecmp( $norm_lid, '[lead_id]' );
        $request = ( isset( $_SERVER['REQUEST_URI'] ) ? strtolower( (string) wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
        $is_bridge_like = false !== strpos( $request, 'thank' ) || false !== strpos( $request, 'danke' ) || isset( $_GET['thankyou'], $_GET['confirmed'] );
        if ( !$bad_lid || !$is_bridge_like ) {
            return;
        }
        $context = wi_doi_find_latest_lead_context_by_email( $email );
        if ( empty( $context['webinar_id'] ) || empty( $context['lead_id'] ) ) {
            wi_ty_redirect_debug_log( 'doi_bridge_lead_not_found', array(
                'email_masked' => wi_ty_redirect_mask_email_for_log( $email ),
            ) );
            return;
        }
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $context['webinar_id'] );
        if ( empty( $webinar_data ) || empty( $webinar_data->webinar_permalink ) ) {
            return;
        }
        $target = add_query_arg( array(
            'confirmed' => '',
            'lid'       => (string) $context['lead_id'],
        ), untrailingslashit( $webinar_data->webinar_permalink ) );
        wi_ty_redirect_debug_log( 'doi_bridge_email_to_ty', array(
            'webinar_id'   => (int) $context['webinar_id'],
            'email_masked' => wi_ty_redirect_mask_email_for_log( $email ),
        ) );
        nocache_headers();
        wp_safe_redirect( $target );
        exit;
    }

    add_action( 'template_redirect', 'wi_doi_email_bridge_redirect_to_ty', 0 );
}
if ( !function_exists( 'wi_maybe_redirect_guest_unauthorized_live_room_preview' ) ) {
    /**
     * Block incognito/guest access to admin live-room preview URLs (?preview=true / lid=11111).
     *
     * @param object $webinar_data Campaign row.
     * @return void
     */
    function wi_maybe_redirect_guest_unauthorized_live_room_preview(  $webinar_data  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return;
        }
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return;
        }
        if ( !isset( $_GET['live'], $_GET['webinar'] ) ) {
            return;
        }
        global $post;
        $_wi_post_id = ( $post instanceof WP_Post ? (int) $post->ID : 0 );
        if ( $_wi_post_id < 1 && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
            $_wi_post_id = (int) wi_resolve_live_join_flow_post_id();
        }
        if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( $_wi_post_id ) ) {
            return;
        }
        $_wi_preview_flag = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        $_wi_lid_raw = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : '' );
        $_wi_host_lid = '11111' === $_wi_lid_raw;
        if ( !$_wi_preview_flag && !$_wi_host_lid ) {
            return;
        }
        if ( !class_exists( 'WebinarignitionManager' ) ) {
            return;
        }
        $_wi_reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
        if ( empty( $_wi_reg_url ) ) {
            return;
        }
        nocache_headers();
        wp_safe_redirect( esc_url_raw( $_wi_reg_url ) );
        exit;
    }

}
if ( !function_exists( 'wi_maybe_redirect_guest_unauthorized_orphan_funnel_surface' ) ) {
    /**
     * Block guest access to unlinked GB funnel builder surfaces (orphan custom TY with ty_countdown SC).
     * Same allow pattern as HCR access gate: admin, participant cookie, or resolvable lead id.
     *
     * @param object $webinar_data Campaign row.
     * @return void
     */
    function wi_maybe_redirect_guest_unauthorized_orphan_funnel_surface(  $webinar_data  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return;
        }
        if ( !is_singular( 'page' ) ) {
            return;
        }
        $cid = (int) $webinar_data->id;
        if ( $cid <= 0 || !function_exists( 'wi_is_gb' ) || !wi_is_gb( $cid ) ) {
            return;
        }
        global $post;
        $post_id = ( $post instanceof WP_Post ? (int) $post->ID : (int) get_queried_object_id() );
        if ( $post_id <= 0 ) {
            return;
        }
        if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( $post_id ) ) {
            return;
        }
        if ( !function_exists( 'wi_ty_post_is_admin_preview_surface' ) ) {
            return;
        }
        $preview_cid = (int) wi_ty_post_is_admin_preview_surface( $post_id );
        if ( $preview_cid <= 0 || $preview_cid !== $cid ) {
            return;
        }
        $custom_ty = ( !empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0 );
        if ( $custom_ty > 0 && $post_id === $custom_ty ) {
            return;
        }
        if ( function_exists( 'wi_webinar_cookie_get_participant' ) ) {
            $_wi_orphan_cp = wi_webinar_cookie_get_participant( $cid );
            if ( !empty( $_wi_orphan_cp ) && !empty( $_wi_orphan_cp->ID ) ) {
                return;
            }
        }
        $_wi_orphan_lid_raw = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $_wi_orphan_lid_norm = trim( rawurldecode( $_wi_orphan_lid_raw ) );
        if ( '' !== $_wi_orphan_lid_norm && 0 !== strcasecmp( $_wi_orphan_lid_norm, '[lead_id]' ) ) {
            $_wi_orphan_lead = ( function_exists( 'webinarignition_get_lead_info' ) ? webinarignition_get_lead_info( $_wi_orphan_lid_raw, $webinar_data, false ) : null );
            if ( !empty( $_wi_orphan_lead ) && is_object( $_wi_orphan_lead ) ) {
                return;
            }
        }
        $_wi_reg_url = '';
        if ( function_exists( 'wi_get_campaign_registration_page_id' ) ) {
            $_wi_reg_pid = (int) wi_get_campaign_registration_page_id( $cid );
            if ( $_wi_reg_pid > 0 ) {
                $_wi_reg_url = get_permalink( $_wi_reg_pid );
            }
        }
        if ( empty( $_wi_reg_url ) && class_exists( 'WebinarignitionManager' ) ) {
            $_wi_reg_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
        }
        if ( empty( $_wi_reg_url ) ) {
            return;
        }
        nocache_headers();
        wp_safe_redirect( esc_url_raw( $_wi_reg_url ) );
        exit;
    }

}
if ( !function_exists( 'wi_maybe_redirect_dashboard_webinar_room_preview' ) ) {
    /**
     * Dashboard / console webinar-room preview entry (?webinar&preview) → canonical live room URL.
     *
     * @param object $webinar_data Campaign row.
     * @return void
     */
    function wi_maybe_redirect_dashboard_webinar_room_preview(  $webinar_data  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return;
        }
        if ( !isset( $_GET['webinar'] ) || isset( $_GET['live'] ) || !isset( $_GET['preview'] ) || !wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) || !class_exists( 'WebinarignitionManager' ) || !WebinarignitionManager::webinarignition_url_is_preview_page() ) {
            return;
        }
        // Resolver first: stored webinar_permalink can be stale (saved before a page swap) and used to
        // silently send hosts back to an old/registration URL. Only fall back to it when the resolver
        // itself has nothing (e.g. campaign has no post at all).
        $room_url = ( function_exists( 'wi_resolve_webinar_room_base_url' ) ? wi_resolve_webinar_room_base_url( $webinar_data ) : '' );
        if ( empty( $room_url ) ) {
            $room_url = ( !empty( $webinar_data->webinar_permalink ) ? (string) $webinar_data->webinar_permalink : WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) );
        }
        if ( empty( $room_url ) ) {
            return;
        }
        $webinar_id = (int) $webinar_data->id;
        $use_lid = '';
        if ( isset( $_GET['lid'] ) ) {
            $raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
            if ( '' !== $raw && 0 !== strcasecmp( $raw, '[lead_id]' ) ) {
                $use_lid = $raw;
            }
        }
        if ( '' === $use_lid ) {
            $use_lid = '11111';
        }
        $target = add_query_arg( array(
            'live'       => '1',
            'webinar'    => '1',
            'lid'        => $use_lid,
            'watch_type' => 'live',
            'preview'    => 'true',
        ), untrailingslashit( $room_url ) );
        nocache_headers();
        wp_safe_redirect( $target );
        exit;
    }

}
if ( !function_exists( 'webinarignition_template_redirect_cb' ) ) {
    function webinarignition_template_redirect_cb(  $webinar_data  ) {
        global $post;
        // Early unsubscribe handling — must run before TY/live/GB-SC routing so the
        // ?confirmed and ?webinar params in {SUBLINK} cannot hijack to the TY page.
        if ( isset( $_GET['unsubnextwebinar'] ) || isset( $_GET['unsuballwebinar'] ) ) {
            $_wi_unsub_wid = ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
            if ( $_wi_unsub_wid > 0 ) {
                set_query_var( 'webinar_data', $webinar_data );
                set_query_var( 'webinar_id', $_wi_unsub_wid );
                set_query_var( 'webinarignition_page', 'closed' );
                webinarignition_display_unsubscribed_page( $webinar_data, $_wi_unsub_wid );
                exit;
            }
        }
        // Legacy mail links: registration slug + ?confirmed&lid= → dedicated/custom thank-you permalink when set.
        if ( is_object( $webinar_data ) && !empty( $webinar_data->id ) && !WebinarignitionManager::webinarignition_url_is_preview_page() && (isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] )) && !empty( $_GET['lid'] ) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) && function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
            $_wi_ty_lid_raw = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
            if ( '' !== $_wi_ty_lid_raw && '[lead_id]' !== strtolower( $_wi_ty_lid_raw ) ) {
                $_wi_on_ty_page = false;
                if ( $post instanceof WP_Post ) {
                    $_wi_on_ty_page = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID ) || !empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === (int) $post->ID;
                }
                if ( !$_wi_on_ty_page ) {
                    if ( $post instanceof WP_Post && function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_data->id ) && function_exists( 'wi_resolve_campaign_thankyou_page_id' ) && function_exists( 'wi_post_is_wi_registration_page' ) ) {
                        $_wi_gb_ty_pid = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
                        if ( $_wi_gb_ty_pid > 0 && wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data ) && (int) $post->ID !== $_wi_gb_ty_pid ) {
                            $_wi_on_ty_page = false;
                        }
                    }
                    $_wi_canon_ty = webinarignition_get_thankyou_confirmed_url( $webinar_data, $_wi_ty_lid_raw );
                    if ( '' !== (string) $_wi_canon_ty && isset( $_SERVER['REQUEST_URI'] ) ) {
                        $_wi_req_path = untrailingslashit( (string) wp_parse_url( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) );
                        $_wi_can_path = untrailingslashit( (string) wp_parse_url( $_wi_canon_ty, PHP_URL_PATH ) );
                        if ( $_wi_req_path !== '' && $_wi_can_path !== '' && $_wi_req_path !== $_wi_can_path ) {
                            wp_safe_redirect( $_wi_canon_ty );
                            exit;
                        }
                    }
                }
            }
        }
        if ( function_exists( 'wi_maybe_redirect_guest_unauthorized_live_room_preview' ) ) {
            wi_maybe_redirect_guest_unauthorized_live_room_preview( $webinar_data );
        }
        if ( function_exists( 'wi_maybe_redirect_guest_unauthorized_orphan_funnel_surface' ) ) {
            wi_maybe_redirect_guest_unauthorized_orphan_funnel_surface( $webinar_data );
        }
        if ( function_exists( 'wi_maybe_redirect_dashboard_webinar_room_preview' ) ) {
            wi_maybe_redirect_dashboard_webinar_room_preview( $webinar_data );
        }
        if ( is_object( $webinar_data ) && !empty( $webinar_data->id ) && function_exists( 'wi_ty_redirect_to_admin_custom_thankyou_if_needed' ) ) {
            wi_ty_redirect_to_admin_custom_thankyou_if_needed( $webinar_data, (int) $webinar_data->id );
        }
        // GB live join on SC/layout-builder pages: funnel + webinar-modern.php before native theme handoff.
        if ( is_object( $webinar_data ) && !empty( $webinar_data->id ) && function_exists( 'wi_maybe_render_standalone_modern_room_funnel_exit' ) ) {
            $_wi_flow_pid = ( $post instanceof WP_Post ? (int) $post->ID : 0 );
            if ( $_wi_flow_pid < 1 && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
                $_wi_flow_pid = (int) wi_resolve_live_join_flow_post_id();
            }
            if ( $_wi_flow_pid > 0 ) {
                wi_maybe_render_standalone_modern_room_funnel_exit( $webinar_data, (int) $webinar_data->id, $_wi_flow_pid );
            }
        }
        // GB SC modes: WI never hijacks the page — except confirmed custom TY (need master redirect + TY bundle).
        if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
            $_wi_cb_webinar_id = ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
            $_wi_cb_post_id = ( $post instanceof WP_Post ? (int) $post->ID : 0 );
            if ( $_wi_cb_post_id < 1 && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
                $_wi_cb_post_id = (int) wi_resolve_live_join_flow_post_id();
            }
            if ( $_wi_cb_post_id > 0 && $_wi_cb_webinar_id > 0 && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $_wi_cb_post_id, $_wi_cb_webinar_id ) ) ) {
                $_wi_gb_sc_skip_ty = function_exists( 'wi_request_is_confirmed_custom_thankyou_page' ) && wi_request_is_confirmed_custom_thankyou_page( $_wi_cb_post_id, $webinar_data );
                if ( !$_wi_gb_sc_skip_ty ) {
                    if ( !function_exists( 'wi_should_render_standalone_modern_room' ) || !wi_should_render_standalone_modern_room( $webinar_data, $_wi_cb_webinar_id, $_wi_cb_post_id ) ) {
                        return;
                    }
                }
                if ( function_exists( 'wi_ty_bootstrap_confirmed_query_vars' ) ) {
                    wi_ty_bootstrap_confirmed_query_vars( $_wi_cb_post_id, $webinar_data );
                }
            }
        }
        // Plain registration page (no funnel query flags): skip guest redirect logic (HC reg reload loop).
        if ( $post instanceof WP_Post ) {
            $_wi_plain_reg = true;
            if ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) ) {
                $_wi_plain_reg = false;
            }
            if ( $_wi_plain_reg && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
                $_wi_plain_reg = false;
            }
            if ( $_wi_plain_reg && isset( $_GET['live'] ) && '' !== trim( sanitize_text_field( wp_unslash( (string) $_GET['live'] ) ) ) ) {
                $_wi_plain_reg = false;
            }
            if ( $_wi_plain_reg && function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data ) ) {
                return;
            }
        }
        $live = sanitize_text_field( filter_input( INPUT_GET, 'live' ) );
        $googlecalendarA = sanitize_text_field( filter_input( INPUT_GET, 'googlecalendarA' ) );
        $confirmed = sanitize_text_field( filter_input( INPUT_GET, 'confirmed' ) );
        /**
         * @var $webinar_id
         * @var $webinarId
         * @var $is_preview
         * @var $leadId
         * @var $lead
         * @var $leadinfo
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         * @var $webinar_status string ( live | countdown | replay | closed )
         */
        extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        // Keep leadId/lead from global vars (includes ?email -> lid for DOI / ESP links). Only override when
        // the request has a non-placeholder ?lid=.
        $_wi_lid_get = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_lid_norm = trim( rawurldecode( $_wi_lid_get ) );
        $_wi_lid_ph = '' !== $_wi_lid_norm && 0 === strcasecmp( $_wi_lid_norm, '[lead_id]' );
        if ( function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) && function_exists( 'wi_live_room_host_identity' ) ) {
            $wi_host_preview_lead = wi_live_room_host_identity( $webinar_data );
            if ( is_object( $wi_host_preview_lead ) ) {
                $leadId = ( !empty( $wi_host_preview_lead->hash_ID ) ? (string) $wi_host_preview_lead->hash_ID : '11111' );
                $leadinfo = $wi_host_preview_lead;
                $lead = $wi_host_preview_lead;
            }
        } elseif ( '' !== trim( (string) $_wi_lid_get ) && !$_wi_lid_ph ) {
            $leadId = $_wi_lid_get;
            if ( function_exists( 'wi_resolve_participant_lead' ) && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( trim( (string) $leadId ) ) ) {
                $lead = wi_resolve_participant_lead( $leadId, $webinar_data, true );
            } else {
                $lead = webinarignition_get_lead_info( $leadId, $webinar_data, false );
            }
            if ( is_object( $lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                $lead = wi_hydrate_lead_row_for_display( $lead, $webinar_data );
            }
            $leadinfo = ( is_object( $lead ) ? $lead : $leadinfo );
        } elseif ( !empty( $leadId ) && (empty( $lead ) || !is_object( $lead )) ) {
            $lead = webinarignition_get_lead_info( $leadId, $webinar_data, false );
            if ( is_object( $lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                $lead = wi_hydrate_lead_row_for_display( $lead, $webinar_data );
            }
            $leadinfo = ( is_object( $lead ) ? $lead : $leadinfo );
        }
        $ty_web_id = get_query_var( 'wi_webinar_id' );
        $custom_ty_page = '';
        if ( is_object( $webinar_data ) && !empty( $webinar_data->custom_thankyou_page ) ) {
            $custom_ty_page = (int) $webinar_data->custom_thankyou_page;
        } elseif ( !empty( $ty_web_id ) ) {
            $ty_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $ty_web_id );
            $custom_ty_page = ( is_object( $ty_webinar ) && !empty( $ty_webinar->custom_thankyou_page ) ? (int) $ty_webinar->custom_thankyou_page : 0 );
        }
        // Check if current user has editor access for this particular post/page
        $has_editor_access = current_user_can( 'edit_published_pages' );
        // if ( $has_editor_access ) {
        // 	return; // bail here
        // }
        $webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
        // Canonical webinar page for frontend routing (custom_webinar_page preferred, fallback to webinar post).
        $wi_webinar_page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
        if ( empty( $wi_webinar_page_id ) ) {
            $wi_webinar_page_id = $webinar_post_id;
        }
        // Match template_cb: TY / countdown URLs on linked GB registration pages are still this webinar's flow.
        $wi_reg_page_ids_redirect = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'registration' );
        $wi_on_flow_page_redirect = (int) $post->ID === (int) $wi_webinar_page_id || (int) $post->ID === (int) $webinar_post_id;
        if ( is_array( $wi_reg_page_ids_redirect ) ) {
            $wi_on_flow_page_redirect = $wi_on_flow_page_redirect || in_array( (int) $post->ID, array_map( 'absint', $wi_reg_page_ids_redirect ), true );
        } elseif ( !empty( $wi_reg_page_ids_redirect ) ) {
            $wi_on_flow_page_redirect = $wi_on_flow_page_redirect || (int) $post->ID === (int) $wi_reg_page_ids_redirect;
        }
        $timeover = false;
        $site_url = get_site_url();
        $statusCheck = new stdClass();
        $statusCheck->switch = 'free';
        $statusCheck->slug = 'free';
        $statusCheck->licensor = '';
        $statusCheck->is_free = 1;
        $statusCheck->is_dev = '';
        $statusCheck->is_registered = '';
        $statusCheck->title = 'Free';
        $statusCheck->member_area = '';
        $statusCheck->is_pending_activation = 1;
        $statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
        $statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
        $statusCheck->reconnect_url = $site_url . '/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
        $statusCheck->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
        $statusCheck->name = '';
        // Check if current page is a Thank You page
        $is_thank_you_page = get_post_meta( $post->ID, 'webinarignition_thank_you_page', true );
        $page_post_id = (int) $wi_webinar_page_id;
        $is_thank_you_url_param = !empty( $_GET['thankyou'] ) || !empty( $_GET['confirmed'] );
        $is_thank_you_view = $is_thank_you_page || (int) get_the_ID() === (int) $page_post_id && $is_thank_you_url_param || (int) get_the_ID() === (int) $custom_ty_page || $wi_on_flow_page_redirect && $is_thank_you_url_param;
        if ( $is_thank_you_view && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() && is_object( $webinar_data ) && isset( $webinar_data->webinar_switch ) && 'live' === (string) $webinar_data->webinar_switch && !(function_exists( 'wi_is_gb_dedicated_ty_page' ) && wi_is_gb_dedicated_ty_page( (int) $post->ID, $webinar_data )) ) {
            $is_thank_you_view = false;
            set_query_var( 'webinarignition_page', 'webinar' );
        }
        // Thank you view requires a valid lead_id in the URL; otherwise redirect to registration.
        if ( $is_thank_you_view ) {
            set_query_var( 'webinarignition_page', 'thank_you' );
            // Make webinar_data available via query var so wp_enqueue_scripts callbacks
            // (e.g. webinarignition_thank_you_page_scripts) can localize TY JS correctly.
            if ( !get_query_var( 'webinar_data' ) ) {
                set_query_var( 'webinar_data', $webinar_data );
            }
        }
        $_wi_is_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        // Master Switch "Live": server-side jump into the room only for non-confirmed TY hits (GB-style: ?confirmed/?thankyou stays on TY countdown).
        if ( $is_thank_you_view && !(function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active()) && !(function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request()) && !$_wi_is_ty_preview && !WebinarignitionManager::webinarignition_url_is_preview_page() && !empty( $leadId ) && !empty( $lead ) && is_object( $lead ) && (!function_exists( 'webinarignition_is_auto' ) || !webinarignition_is_auto( $webinar_data )) && isset( $webinar_data->webinar_switch ) && 'live' === (string) $webinar_data->webinar_switch ) {
            $_wi_room = ( function_exists( 'wi_ty_build_live_join_url' ) ? wi_ty_build_live_join_url( $webinar_data, (string) $leadId ) : '' );
            if ( '' !== $_wi_room ) {
                $_wi_ty_skip_live_join = false;
                if ( isset( $webinar_data->webinar_switch ) && 'countdown' === (string) $webinar_data->webinar_switch ) {
                    $_wi_reg_for_loop = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
                    if ( '' !== (string) $_wi_reg_for_loop ) {
                        $_wi_reg_path = untrailingslashit( (string) wp_parse_url( $_wi_reg_for_loop, PHP_URL_PATH ) );
                        $_wi_room_path = untrailingslashit( (string) wp_parse_url( $_wi_room, PHP_URL_PATH ) );
                        if ( '' !== $_wi_reg_path && $_wi_reg_path === $_wi_room_path ) {
                            $_wi_ty_skip_live_join = true;
                        }
                    }
                }
                if ( function_exists( 'wi_ty_request_is_on_live_join_url' ) && wi_ty_request_is_on_live_join_url( $webinar_data, (string) $leadId, (string) $_wi_room ) ) {
                    $_wi_ty_skip_live_join = true;
                } elseif ( isset( $_SERVER['REQUEST_URI'] ) ) {
                    $_wi_ty_req = untrailingslashit( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
                    if ( untrailingslashit( (string) $_wi_room ) === $_wi_ty_req ) {
                        $_wi_ty_skip_live_join = true;
                    }
                }
                if ( !$_wi_ty_skip_live_join ) {
                    wi_ty_redirect_debug_log( 'ty_master_live_redirect', array(
                        'webinar_id' => ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ),
                        'post_id'    => (int) $post->ID,
                        'editor'     => ( wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ? 1 : 0 ),
                    ) );
                    wp_safe_redirect( $_wi_room );
                    exit;
                }
            }
        }
        if ( $is_thank_you_view && !$_wi_is_ty_preview && !WebinarignitionManager::webinarignition_url_is_preview_page() && !wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ) {
            $lead_ready = !empty( $lead ) && is_object( $lead );
            // Only require a resolvable lead for TY — do not send confirmed guests back to registration
            // just because the campaign is still in draft (common on staging / pre-publish tests).
            if ( !$lead_ready ) {
                $_wi_em_raw = '';
                if ( isset( $_GET['email'] ) ) {
                    $_wi_em_raw = wp_unslash( $_GET['email'] );
                } elseif ( isset( $_GET['mail'] ) ) {
                    $_wi_em_raw = wp_unslash( $_GET['mail'] );
                } elseif ( isset( $_GET['e'] ) ) {
                    $_wi_em_raw = wp_unslash( $_GET['e'] );
                }
                $_wi_ty_stay_on_page = false;
                if ( $post instanceof WP_Post ) {
                    $_wi_ty_stay_on_page = function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID ) || !empty( $custom_ty_page ) && (int) $custom_ty_page === (int) $post->ID;
                }
                $_wi_ty_has_lid = isset( $_GET['lid'] ) && '' !== trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
                if ( !$_wi_ty_stay_on_page || !$_wi_ty_has_lid ) {
                    $_wi_ty_stay_on_page = false;
                }
                wi_ty_redirect_debug_log( 'ty_guest_redirect_registration', array(
                    'webinar_id'       => ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ),
                    'post_id'          => (int) $post->ID,
                    'reason'           => 'no_lead_context',
                    'has_raw_lid'      => isset( $_GET['lid'] ) && trim( (string) wp_unslash( $_GET['lid'] ) ) !== '',
                    'resolved_lid_set' => isset( $leadId ) && trim( (string) $leadId ) !== '',
                    'email_masked'     => ( function_exists( 'wi_ty_redirect_mask_email_for_log' ) ? wi_ty_redirect_mask_email_for_log( $_wi_em_raw ) : '' ),
                    'stayed_on_ty'     => ( $_wi_ty_stay_on_page ? 1 : 0 ),
                ) );
                if ( !$_wi_ty_stay_on_page ) {
                    $permalink = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'registration' );
                    if ( !empty( $permalink ) ) {
                        wp_safe_redirect( $permalink );
                        exit;
                    }
                }
            }
        }
        $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'registration' );
        // Registration page
        // Linked GB registration pages (default_registration_page / custom_registration_pages slots) share
        // this campaign's flow but are not the raw webinar_post_id — same allowance webinarignition_template
        // already uses (~4222) so host live-room preview links on those pages are not bailed out silently.
        if ( (int) get_the_ID() !== (int) $page_post_id && !$wi_on_flow_page_redirect ) {
            return;
            // bail here
        }
        $wi_preview_loose = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        // Admin/host live-room preview only — guests must not bypass funnel redirects.
        $wi_live_room_preview = $wi_preview_loose && isset( $_GET['live'], $_GET['webinar'] ) && wi_request_live_webinar_query_flags_active() && wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID );
        // Guest + ?preview=true on the webinar page used to always redirect to the default registration URL (stripping params).
        // Shareable live/100ms preview links use ?live / ?webinar — do not strip those for incognito testers.
        $wi_guest_preview_strip = $wi_preview_loose && !$wi_live_room_preview && !wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) && !isset( $_GET['live'] ) && !isset( $_GET['webinar'] );
        if ( function_exists( 'wi_ty_should_bypass_funnel_redirect' ) && $post instanceof WP_Post && wi_ty_should_bypass_funnel_redirect( (int) $post->ID, $webinar_data ) ) {
            $wi_guest_preview_strip = false;
        }
        if ( $wi_guest_preview_strip || !array_key_exists( 'preview', $_GET ) && $leadId != '' && !isset( $lead ) ) {
            $resolved = ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ? wi_get_default_registration_page_id_for_campaign( (int) $webinar_data->id ) : 0 );
            if ( $resolved <= 0 ) {
                $resolved = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_data->id );
            }
            $page_id = $resolved;
            $permalink = get_permalink( $page_id );
            wp_safe_redirect( $permalink );
            exit;
        }
        if ( $leadId && isset( $webinar_status ) ) {
            if ( $timeover ) {
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'closed' );
            } elseif ( 'countdown' === $webinar_status && $live ) {
                // Countdown page
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'countdown' );
            } elseif ( 'countdown' === $webinar_status ) {
                // Thankyou page
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'thank_you' );
            } elseif ( 'closed' === $webinar_status ) {
                // Closed page
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'closed' );
            } elseif ( 'replay' === $webinar_status ) {
                // Replay page
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'replay' );
            } elseif ( 'live' === $webinar_status ) {
                // Webinar page
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
            }
        }
        $is_dashboard_url = webinarignition_is_dashboard_url();
        // Check if current page is a Thank You page - if so, get Thank You page ID for comparison
        if ( $is_thank_you_page ) {
            $thank_you_page_id = ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ? (int) wi_resolve_campaign_thankyou_page_id( $webinar_data ) : WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'thank_you' ) );
            // If admin or preview, allow direct access to Thank You page
            // Allow access if: user is admin/preview AND (page IDs match OR thank you page ID is not set yet)
            if ( wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) && ($thank_you_page_id == $post->ID || empty( $thank_you_page_id )) ) {
                // Allow editors/admins (and WI preview URLs) on Thank You pages — skip guest redirect logic.
                return;
            }
            // For non-admins, use Thank You page ID for comparison instead of registration page
            if ( $thank_you_page_id > 0 ) {
                $page_id = $thank_you_page_id;
            }
        }
        if ( is_array( $page_id ) ) {
            // Treat default_registration_page as an allowed surface even when not in custom_registration_page (shortcode list).
            $reg_candidates = array_filter( array_map( 'absint', (array) $page_id ) );
            $resolved_default = ( function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ? wi_get_default_registration_page_id_for_campaign( (int) $webinar_data->id ) : 0 );
            $allowed_reg_ids = $reg_candidates;
            if ( $resolved_default > 0 ) {
                $allowed_reg_ids[] = $resolved_default;
            }
            $allowed_reg_ids = array_values( array_unique( array_filter( $allowed_reg_ids ) ) );
            // Redirect only if non WI dashboard
            if ( !in_array( (int) $post->ID, $allowed_reg_ids, true ) && !$is_dashboard_url && !$is_preview && !$wi_live_room_preview ) {
                $page_id = ( $resolved_default > 0 ? $resolved_default : (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_data->id ) );
                $permalink = get_permalink( $page_id );
                // URL parameters to keep before redirect
                $keep_get_params = array(
                    'live',
                    'googlecalendarA',
                    'confirmed',
                    'webinar',
                    'preview',
                    'watch_type'
                );
                foreach ( $keep_get_params as $keep_get_param ) {
                    if ( !isset( $_GET[$keep_get_param] ) ) {
                        continue;
                    }
                    if ( in_array( $keep_get_param, array('live', 'webinar'), true ) && !wi_request_live_webinar_query_flags_active() ) {
                        continue;
                    }
                    $sanitized_value = sanitize_text_field( wp_unslash( $_GET[$keep_get_param] ) );
                    $permalink = add_query_arg( $keep_get_param, $sanitized_value, $permalink );
                }
                if ( isset( $webinar_status ) && $leadId && $webinar_status ) {
                    $permalink = add_query_arg( 'lid', $leadId, $permalink );
                }
                if ( (int) $page_id !== $post->ID && !empty( $permalink ) ) {
                    wp_safe_redirect( $permalink );
                    exit;
                }
            }
            //end if
        } else {
            // Redirect only if non WI dashboard
            // Skip redirect for Thank You pages when accessed by admins
            if ( $post->ID !== $page_id && !$is_dashboard_url && !$is_preview && !$wi_live_room_preview && !($is_thank_you_page && wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID )) ) {
                $permalink = get_permalink( $page_id );
                // URL parameters to keep before redirect
                $keep_get_params = array(
                    'live',
                    'googlecalendarA',
                    'confirmed',
                    'webinar',
                    'preview',
                    'watch_type'
                );
                foreach ( $keep_get_params as $keep_get_param ) {
                    if ( !isset( $_GET[$keep_get_param] ) ) {
                        continue;
                    }
                    if ( in_array( $keep_get_param, array('live', 'webinar'), true ) && !wi_request_live_webinar_query_flags_active() ) {
                        continue;
                    }
                    $sanitized_value = sanitize_text_field( wp_unslash( $_GET[$keep_get_param] ) );
                    $permalink = add_query_arg( $keep_get_param, $sanitized_value, $permalink );
                }
                if ( $leadId && $webinar_status ) {
                    $permalink = add_query_arg( 'lid', $leadId, $permalink );
                }
                wp_safe_redirect( $permalink );
                exit;
            }
        }
        //end if
    }

    add_action( 'webinarignition_template_redirect', 'webinarignition_template_redirect_cb' );
}
//end if
/**
 * True when this post is a dedicated WI thank-you WordPress page (meta), not only ?confirmed on the main webinar URL.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
if ( !function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) ) {
    function wi_is_wi_dedicated_thank_you_wp_page(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) {
            return false;
        }
        $flag = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
        return 'yes' === (string) $flag || 1 === (int) $flag || '1' === (string) $flag;
    }

}
/**
 * True when the given WP page is a WI registration page for this campaign.
 * Checks custom_registration_pages list, default registration page, and main webinar post.
 *
 * @param int    $post_id      WordPress page ID to test.
 * @param object $webinar_data Webinar data object.
 * @return bool
 */
if ( !function_exists( 'wi_post_is_wi_registration_page' ) ) {
    function wi_post_is_wi_registration_page(  $post_id, $webinar_data  ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 || empty( $webinar_data ) ) {
            return false;
        }
        // 1. custom_registration_pages list (option may store array, JSON string, or stdClass).
        if ( !empty( $webinar_data->custom_registration_pages ) ) {
            $_wi_crp_raw = $webinar_data->custom_registration_pages;
            $_wi_crp_list = null;
            if ( is_array( $_wi_crp_raw ) ) {
                $_wi_crp_list = $_wi_crp_raw;
            } elseif ( is_object( $_wi_crp_raw ) ) {
                $_wi_crp_list = array_values( (array) $_wi_crp_raw );
            } elseif ( is_string( $_wi_crp_raw ) ) {
                $_wi_crp_decoded = json_decode( $_wi_crp_raw, true );
                $_wi_crp_list = ( is_array( $_wi_crp_decoded ) ? $_wi_crp_decoded : null );
            }
            if ( is_array( $_wi_crp_list ) ) {
                foreach ( $_wi_crp_list as $item ) {
                    $pid = 0;
                    if ( is_array( $item ) ) {
                        $pid = (int) ($item['id'] ?? 0);
                    } elseif ( is_object( $item ) ) {
                        $pid = (int) ($item->id ?? 0);
                    } else {
                        $pid = (int) $item;
                    }
                    if ( $pid > 0 && $pid === $post_id ) {
                        return true;
                    }
                }
            }
        }
        // 2. Default registration page for campaign.
        $campaign_id = ( !empty( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
        if ( $campaign_id > 0 && function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
            $def = (int) wi_get_default_registration_page_id_for_campaign( $campaign_id );
            if ( $def > 0 && $def === $post_id ) {
                return true;
            }
        }
        // 3. Main webinar post (legacy: registration on main webinar permalink).
        if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
            $main = (int) WebinarignitionManager::webinarignition_get_webinar_post_id( $campaign_id );
            if ( $main > 0 && $main === $post_id ) {
                return true;
            }
        }
        return false;
    }

}
/**
 * True when admin Block Editor (and the early frontend TT25 bridge) should force Twenty Twenty-Five for WI-linked pages.
 * Dedicated thank-you pages use the site theme + native TY shell — skipping avoids fatals and duplicate theme hooks.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
if ( !function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' ) ) {
    function wi_should_enforce_tt25_in_block_editor_for_post_id(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) {
            return false;
        }
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( empty( $webinar_id ) ) {
            $webinar_id = get_post_meta( $post_id, 'webinarignition_webinar_id', true );
        }
        if ( empty( $webinar_id ) ) {
            return false;
        }
        if ( function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( $post_id ) ) {
            return false;
        }
        // gb_sc_custom pages: admin picks the theme/template. Forcing TT25 in the block editor
        // rewrites $settings['theme'], swaps stylesheet/template via option filters and removes the
        // native Page → Template selector from the sidebar. Respect the admin's template choice.
        if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
            if ( wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, (int) $webinar_id ) ) ) {
                return false;
            }
        }
        // Thrive Architect / Elementor / Divi / … — layout is stored in builder meta, not the WI
        // registration template shell. Forcing TT25 in the block editor (and matching REST loads)
        // prevents the builder from mounting its canvas chrome (e.g. "Edit with Thrive" in the grey area).
        if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
            return false;
        }
        $cat = ( function_exists( 'wi_theme_can_render_gb_content' ) ? wi_theme_can_render_gb_content() : 'classic_no_gb' );
        if ( 'fse' === $cat || 'classic_gb' === $cat ) {
            return false;
        }
        // classic_no_gb: TT25 editor bridge only when the admin picked WI's registration block template.
        $page_tpl = (string) get_post_meta( $post_id, '_wp_page_template', true );
        if ( '' === $page_tpl && function_exists( 'get_page_template_slug' ) ) {
            $page_tpl = (string) get_page_template_slug( $post_id );
        }
        if ( '' === $page_tpl || false === strpos( $page_tpl, 'page-webinar-registration' ) ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'webinarignition_wi_template_sentinel_path' ) ) {
    /**
     * Path to a no-output PHP file used when WI has already sent the full HTML response.
     *
     * @return string
     */
    function webinarignition_wi_template_sentinel_path() {
        return WEBINARIGNITION_PATH . 'inc/lp/wi-template-already-rendered.php';
    }

}
if ( !function_exists( 'webinarignition_wi_mark_standalone_full_html_emitted' ) ) {
    /**
     * WI printed a full standalone HTML document (live/replay/TY shell, etc.).
     * Stop the request so late template_include filters (e.g. Oxygen) cannot append a second document.
     *
     * @return void
     */
    function webinarignition_wi_mark_standalone_full_html_emitted() {
        $GLOBALS['wi_wi_standalone_full_html_emitted'] = true;
        exit;
    }

}
if ( !function_exists( 'webinarignition_template_include' ) ) {
    function webinarignition_template_include(  $template  ) {
        $_wi_tpl_original_template = $template;
        if ( function_exists( 'wi_try_standalone_modern_room_funnel_for_post' ) && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
            wi_try_standalone_modern_room_funnel_for_post( wi_resolve_live_join_flow_post_id() );
        }
        if ( is_singular() ) {
            $__wi_tpl_pid = (int) get_the_ID();
            if ( $__wi_tpl_pid > 0 && function_exists( 'wi_sync_webinar_id_meta_for_linked_registration_page' ) ) {
                wi_sync_webinar_id_meta_for_linked_registration_page( $__wi_tpl_pid );
                // Sync writes webinarignitionx_webinar_id; refresh meta cache so the reads below see it in the same request.
                wp_cache_delete( $__wi_tpl_pid, 'post_meta' );
                clean_post_cache( $__wi_tpl_pid );
            }
            // Check if this is a webinar registration page or Thank You page
            $is_registration_page = get_post_meta( get_the_ID(), 'webinarignitionx_webinar_id', true );
            if ( is_array( $is_registration_page ) ) {
                $is_registration_page = reset( $is_registration_page );
            }
            $is_registration_page = ( is_scalar( $is_registration_page ) ? trim( (string) $is_registration_page ) : '' );
            if ( $is_registration_page === '' ) {
                $_wi_alt_reg_meta = get_post_meta( get_the_ID(), 'webinarignition_webinar_id', true );
                $is_registration_page = ( is_scalar( $_wi_alt_reg_meta ) ? trim( (string) $_wi_alt_reg_meta ) : '' );
            }
            // If meta is still empty (e.g. array-shaped campaign options before sync, or stale object cache), resolve from options.
            if ( $is_registration_page === '' && $__wi_tpl_pid > 0 && function_exists( 'wi_lookup_campaign_id_for_registration_page' ) ) {
                $_wi_resolved_c = wi_lookup_campaign_id_for_registration_page( $__wi_tpl_pid );
                if ( $_wi_resolved_c > 0 ) {
                    if ( '' === (string) get_post_meta( $__wi_tpl_pid, 'webinarignitionx_webinar_id', true ) ) {
                        update_post_meta( $__wi_tpl_pid, 'webinarignitionx_webinar_id', $_wi_resolved_c );
                        wp_cache_delete( $__wi_tpl_pid, 'post_meta' );
                        clean_post_cache( $__wi_tpl_pid );
                    }
                    $is_registration_page = (string) $_wi_resolved_c;
                }
            }
            // Numeric campaign id or protected hash — used everywhere below; do not rely on is_numeric( $meta )
            // alone (hashed IDs break HC / gb_sc coercion and leave FSE pages empty).
            $_wi_tpl_meta_campaign_id = 0;
            if ( $is_registration_page !== '' ) {
                $_v_mid = filter_var( $is_registration_page, FILTER_VALIDATE_INT );
                if ( false !== $_v_mid && $_v_mid > 0 ) {
                    $_wi_tpl_meta_campaign_id = (int) $_v_mid;
                } elseif ( class_exists( 'WebinarignitionManager' ) ) {
                    $_wi_hprot_mid = WebinarignitionManager::webinarignition_is_webinar_id_protected( $is_registration_page );
                    if ( !empty( $_wi_hprot_mid ) ) {
                        $_wi_tpl_meta_campaign_id = (int) $_wi_hprot_mid;
                    }
                }
            }
            $is_thank_you_page = get_post_meta( get_the_ID(), 'webinarignition_thank_you_page', true );
            // Confirmed TY deep-link on campaign-linked page: native theme render (FSE/GB SC), never null-template funnel.
            if ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && $_wi_tpl_meta_campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
                $_wi_early_ty_data = WebinarignitionManager::webinarignition_get_webinar_data( $_wi_tpl_meta_campaign_id );
                if ( is_object( $_wi_early_ty_data ) ) {
                    $_wi_router_ty = wi_router_try_handle_confirmed_ty( $_wi_early_ty_data, (int) $_wi_tpl_meta_campaign_id, $template );
                    if ( !empty( $_wi_router_ty['handled'] ) ) {
                        $GLOBALS['wi_router_template_handled'] = true;
                        return (string) $_wi_router_ty['template'];
                    }
                }
            }
            // Use explicit '' check — campaign id "0" is falsy in PHP and would skip all registration routing.
            if ( $is_registration_page !== '' || $is_thank_you_page ) {
                // IMPORTANT: Don't override template for Site Editor requests
                // This allows Site Editor to work with proper block templates
                if ( webinarignition_is_site_editor_request() ) {
                    // Let WordPress handle template selection for Site Editor
                    return $template;
                }
                // Third-party page builder takeover (Thrive Architect, OptimizePress, Elementor,
                // Divi, Beaver, Bricks): the builder renders natively, WI shortcodes run inside
                // the builder's content. Works even if legacy _wi_page_mode=gutenberg is still
                // stored on pages that the admin rebuilt with a builder — acts as a safety net
                // until the next save flips them to gb_sc_custom (see wi_auto_classify_*).
                // Dedicated WI thank-you pages keep their WI shell.
                // Use excluding_sc_link_meta: Custom-SC link flags alone must not skip WI TY (same as registration HC coercion).
                if ( function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( (int) get_the_ID() ) && !(function_exists( 'wi_is_wi_dedicated_thank_you_wp_page' ) && wi_is_wi_dedicated_thank_you_wp_page( (int) get_the_ID() )) ) {
                    // TY inline: layout-builder page + ?confirmed&lid= without dedicated TY page -> render TY instead of passing through to builder.
                    if ( !empty( $_wi_tpl_meta_campaign_id ) && !empty( $_GET['lid'] ) && (isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] )) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) ) {
                        $_wi_lb_ty_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
                        if ( '' !== $_wi_lb_ty_lid && '[lead_id]' !== strtolower( $_wi_lb_ty_lid ) ) {
                            $_wi_lb_wd = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_tpl_meta_campaign_id );
                            if ( !empty( $_wi_lb_wd ) && empty( $_wi_lb_wd->custom_thankyou_page ) ) {
                                set_query_var( 'webinar_data', $_wi_lb_wd );
                                set_query_var( 'webinar_id', (int) $_wi_tpl_meta_campaign_id );
                                $_wi_lb_ty_result = webinarignition_display_thank_you_page( $_wi_lb_wd, (int) $_wi_tpl_meta_campaign_id );
                                if ( true === $_wi_lb_ty_result ) {
                                    return $template;
                                }
                                set_query_var( 'webinarignition_page', 'thank_you' );
                                if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
                                    wi_mark_lead_confirmed_once( $_wi_lb_wd );
                                }
                                return $template;
                            }
                        }
                    }
                    // Dashboard TY preview on layout-builder registration pages (?preview=true / lid=[lead_id]).
                    $_wi_lb_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
                    if ( !$_wi_lb_ty_preview && class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
                        $_wi_lb_ty_preview = true;
                    }
                    if ( $_wi_lb_ty_preview && !empty( $_wi_tpl_meta_campaign_id ) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) ) {
                        $_wi_lb_ty_wd = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_tpl_meta_campaign_id );
                        if ( !empty( $_wi_lb_ty_wd ) && empty( $_wi_lb_ty_wd->custom_thankyou_page ) ) {
                            set_query_var( 'webinar_data', $_wi_lb_ty_wd );
                            set_query_var( 'webinar_id', (int) $_wi_tpl_meta_campaign_id );
                            $_wi_lb_ty_preview_result = webinarignition_display_thank_you_page( $_wi_lb_ty_wd, (int) $_wi_tpl_meta_campaign_id );
                            if ( true === $_wi_lb_ty_preview_result ) {
                                return $template;
                            }
                            set_query_var( 'webinarignition_page', 'thank_you' );
                            return $template;
                        }
                    }
                    if ( !empty( $_wi_tpl_meta_campaign_id ) && class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_should_render_standalone_modern_room' ) ) {
                        $_wi_lb_room_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_tpl_meta_campaign_id );
                        if ( !is_object( $_wi_lb_room_data ) ) {
                            $_wi_lb_room_data = get_option( 'webinarignition_campaign_' . (int) $_wi_tpl_meta_campaign_id );
                        }
                        if ( is_object( $_wi_lb_room_data ) && wi_should_render_standalone_modern_room( $_wi_lb_room_data, (int) $_wi_tpl_meta_campaign_id, (int) get_the_ID() ) ) {
                            // Fall through to funnel + webinar-modern.php.
                        } else {
                            return $template;
                        }
                    } else {
                        return $template;
                    }
                }
                // Orphan post meta: e.g. "WebinarIgnition Grid" / other UI can set webinarignitionx_webinar_id
                // without adding this page to the campaign funnel (custom_registration_page, TY slot, …).
                // Those pages must render as normal WP pages — not TT25 shell or HC Bootstrap LP.
                $_wi_guard_pid = (int) get_the_ID();
                $_wi_guard_campaign_id = 0;
                if ( $_wi_tpl_meta_campaign_id > 0 ) {
                    $_wi_guard_campaign_id = $_wi_tpl_meta_campaign_id;
                }
                if ( $_wi_guard_campaign_id <= 0 && !empty( $is_thank_you_page ) && $_wi_guard_pid > 0 ) {
                    $_wi_guard_ty_cid = (int) get_post_meta( $_wi_guard_pid, 'webinarignitionx_webinar_id', true );
                    if ( $_wi_guard_ty_cid > 0 ) {
                        $_wi_guard_campaign_id = $_wi_guard_ty_cid;
                    }
                }
                if ( $_wi_guard_campaign_id > 0 && function_exists( 'wi_campaign_data_links_post_id' ) ) {
                    $_wi_guard_linked = false;
                    if ( class_exists( 'WebinarignitionManager' ) ) {
                        $_wi_guard_data = WebinarignitionManager::webinarignition_get_webinar_data( $_wi_guard_campaign_id );
                        if ( !empty( $_wi_guard_data ) ) {
                            $_wi_guard_linked = wi_campaign_data_links_post_id( $_wi_guard_data, $_wi_guard_pid );
                        }
                    }
                    // Hydrated WI_WEBINAR_DATA_POST rows can omit funnel page IDs — fall back to the raw option blob.
                    if ( !$_wi_guard_linked ) {
                        $_wi_guard_opt = get_option( 'webinarignition_campaign_' . (int) $_wi_guard_campaign_id );
                        if ( is_object( $_wi_guard_opt ) ) {
                            $_wi_guard_linked = wi_campaign_data_links_post_id( $_wi_guard_opt, $_wi_guard_pid );
                        }
                    }
                    $_wi_guard_wizard = function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $_wi_guard_pid );
                    if ( !$_wi_guard_linked && !$_wi_guard_wizard ) {
                        return $template;
                    }
                }
                // GB SC modes: always pass through native template — works with any page builder
                // (Gutenberg/Otter, Elementor, OptimizePress, Divi, etc.) regardless of active theme.
                // Applies to registration AND thank-you URLs (?confirmed / ?thankyou) — the shortcode handles output.
                if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) && $_wi_tpl_meta_campaign_id > 0 && !wi_is_wi_dedicated_thank_you_wp_page( (int) get_the_ID() ) ) {
                    $_wi_ti_cid = $_wi_tpl_meta_campaign_id;
                    if ( $_wi_ti_cid <= 0 ) {
                        $_wi_ti_cid = (int) get_query_var( 'wi_webinar_id' );
                    }
                    if ( $_wi_ti_cid > 0 ) {
                        $_wi_ti_mode = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) get_the_ID(), $_wi_ti_cid ) : 'legacy' );
                        $_wi_ti_mode = ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ? wi_hc_lp_coerce_registration_context_mode( (int) get_the_ID(), $_wi_ti_cid, $_wi_ti_mode ) : $_wi_ti_mode );
                        if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_ti_mode ) ) {
                            // gb_sc_custom renders natively via the theme + shortcode. If WP picked our
                            // page-webinar-registration.php (via _wp_page_template meta left over from
                            // a previous HC setup) it would still produce the legacy HC shell. Substitute
                            // the active theme's default page template so the shortcode flows through
                            // the_content() in the theme's layout.
                            $_wi_ti_is_wi_reg_tpl = is_string( $template ) && function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) && webinarignition_is_wi_registration_page_template_meta_value( basename( $template ) );
                            if ( $_wi_ti_is_wi_reg_tpl ) {
                                $_wi_ti_theme_tpl = locate_template( array('page.php', 'singular.php', 'index.php') );
                                if ( is_string( $_wi_ti_theme_tpl ) && '' !== $_wi_ti_theme_tpl ) {
                                    if ( !(class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_should_render_standalone_modern_room' )) ) {
                                        return $_wi_ti_theme_tpl;
                                    }
                                    $_wi_ti_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_ti_cid );
                                    if ( !is_object( $_wi_ti_data ) ) {
                                        $_wi_ti_data = get_option( 'webinarignition_campaign_' . (int) $_wi_ti_cid );
                                    }
                                    if ( !is_object( $_wi_ti_data ) || !wi_should_render_standalone_modern_room( $_wi_ti_data, (int) $_wi_ti_cid, (int) get_the_ID() ) ) {
                                        return $_wi_ti_theme_tpl;
                                    }
                                }
                            }
                            if ( class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_should_render_standalone_modern_room' ) ) {
                                $_wi_ti_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_ti_cid );
                                if ( !is_object( $_wi_ti_data ) ) {
                                    $_wi_ti_data = get_option( 'webinarignition_campaign_' . (int) $_wi_ti_cid );
                                }
                                if ( is_object( $_wi_ti_data ) && wi_should_render_standalone_modern_room( $_wi_ti_data, (int) $_wi_ti_cid, (int) get_the_ID() ) ) {
                                    // Fall through to funnel + webinar-modern.php.
                                } else {
                                    return $template;
                                }
                            } else {
                                return $template;
                            }
                        }
                    }
                }
                // FSE or classic+GB => native theme funnel; classic_no_gb => TT25 + WI PHP registration shell here.
                $wi_render_cat = ( function_exists( 'wi_theme_can_render_gb_content' ) ? wi_theme_can_render_gb_content() : 'classic_no_gb' );
                if ( 'fse' === $wi_render_cat || 'classic_gb' === $wi_render_cat ) {
                    // Dedicated TY permalinks use ?lid=… (and often &webinar=) without ?confirmed — still TY, not native theme reg view.
                    $is_ty_url_context = isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) || wi_is_wi_dedicated_thank_you_wp_page( (int) get_the_ID() );
                    if ( !$is_ty_url_context ) {
                        $_fse_wi_id = (int) get_query_var( 'wi_webinar_id' );
                        if ( !$_fse_wi_id && $_wi_tpl_meta_campaign_id > 0 ) {
                            $_fse_wi_id = $_wi_tpl_meta_campaign_id;
                        }
                        $_fse_page_mode = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) get_the_ID(), $_fse_wi_id ) : (( function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( $_fse_wi_id ) : 'legacy' )) );
                        if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
                            $_fse_page_mode = wi_hc_lp_coerce_registration_context_mode( (int) get_the_ID(), $_fse_wi_id, $_fse_page_mode );
                        }
                        $_fse_render_native_blocks = $_fse_wi_id > 0 && ('gutenberg' === $_fse_page_mode || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_fse_page_mode )) && !webinarignition_post_built_with_layout_builder( get_the_ID() );
                        if ( $_fse_render_native_blocks ) {
                            $_wi_fse_standalone_room = false;
                            if ( class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_should_render_standalone_modern_room' ) ) {
                                $_wi_fse_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_fse_wi_id );
                                if ( !is_object( $_wi_fse_data ) ) {
                                    $_wi_fse_data = get_option( 'webinarignition_campaign_' . (int) $_fse_wi_id );
                                }
                                if ( is_object( $_wi_fse_data ) ) {
                                    $_wi_fse_standalone_room = wi_should_render_standalone_modern_room( $_wi_fse_data, (int) $_fse_wi_id, (int) get_the_ID() );
                                }
                            }
                            if ( !$_wi_fse_standalone_room ) {
                                return $template;
                            }
                        }
                    }
                } else {
                    // classic_no_gb: registration shell unless live/replay/console funnel must run (HC + GB Modern Room).
                    $_wi_skip_reg_shell = isset( $_GET['replay'] ) || isset( $_GET['console'] );
                    if ( !$_wi_skip_reg_shell && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
                        $_wi_skip_reg_shell = true;
                    }
                    if ( !$_wi_skip_reg_shell && $_wi_tpl_meta_campaign_id > 0 && class_exists( 'WebinarignitionManager' ) && function_exists( 'wi_should_render_standalone_modern_room' ) ) {
                        $_wi_classic_room_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $_wi_tpl_meta_campaign_id );
                        if ( !is_object( $_wi_classic_room_data ) ) {
                            $_wi_classic_room_data = get_option( 'webinarignition_campaign_' . (int) $_wi_tpl_meta_campaign_id );
                        }
                        if ( is_object( $_wi_classic_room_data ) && wi_should_render_standalone_modern_room( $_wi_classic_room_data, (int) $_wi_tpl_meta_campaign_id, (int) get_the_ID() ) ) {
                            $_wi_skip_reg_shell = true;
                        }
                    }
                    if ( !$_wi_skip_reg_shell ) {
                        if ( function_exists( 'webinarignition_switch_theme_for_registration' ) ) {
                            webinarignition_switch_theme_for_registration();
                        }
                        $custom_template = WEBINARIGNITION_PATH . 'templates/registration/page-webinar-registration.php';
                        if ( file_exists( $custom_template ) ) {
                            return $custom_template;
                        }
                    }
                }
            }
            $webinar_id = (int) get_query_var( 'wi_webinar_id' );
            // Linked registration pages store the campaign id in webinarignitionx_webinar_id; template_redirect may not set the query var.
            if ( !$webinar_id ) {
                $webinar_id = $_wi_tpl_meta_campaign_id;
            }
            if ( !empty( $webinar_id ) ) {
                // template_redirect sets wi_webinar_id when webinarignition_post_has_webinar_id() finds
                // [wi_webinar_block] in theme-wide areas (footer, FSE parts). That must not turn a normal
                // Page with no WI body meta into the full HC / LP shell.
                $_wi_tid_pid = (int) get_the_ID();
                if ( $_wi_tid_pid > 0 && empty( $is_registration_page ) && empty( $is_thank_you_page ) ) {
                    $_wi_tid_main = (int) get_post_meta( $_wi_tid_pid, 'webinarignitionx_meta_box_select', true ) === (int) $webinar_id;
                    $_wi_tid_sc = function_exists( 'wi_post_has_wi_shortcode_for_notice' ) && wi_post_has_wi_shortcode_for_notice( $_wi_tid_pid );
                    $_wi_tid_link = false;
                    if ( function_exists( 'wi_post_is_linked_wi_campaign_page' ) ) {
                        $_wi_tid_link = wi_post_is_linked_wi_campaign_page( $_wi_tid_pid, array((int) $webinar_id) );
                    }
                    $_wi_tid_wiz = function_exists( 'wi_page_is_truly_wi_created' ) && wi_page_is_truly_wi_created( $_wi_tid_pid );
                    if ( !$_wi_tid_main && !$_wi_tid_sc && !$_wi_tid_link && !$_wi_tid_wiz ) {
                        return $template;
                    }
                }
                $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
                if ( empty( $webinar_data ) || !is_object( $webinar_data ) ) {
                    $webinar_data = get_option( 'webinarignition_campaign_' . (int) $webinar_id );
                } elseif ( defined( 'WI_WEBINAR_DATA_POST' ) && WI_WEBINAR_DATA_POST ) {
                    // Post-meta hydration often omits fe_template / funnel page IDs that still exist on the campaign option.
                    $_wi_campaign_opt = get_option( 'webinarignition_campaign_' . (int) $webinar_id );
                    if ( is_object( $_wi_campaign_opt ) ) {
                        foreach ( get_object_vars( $_wi_campaign_opt ) as $_wi_ck => $_wi_cv ) {
                            if ( !property_exists( $webinar_data, $_wi_ck ) || null === $webinar_data->{$_wi_ck} || '' === $webinar_data->{$_wi_ck} ) {
                                $webinar_data->{$_wi_ck} = $_wi_cv;
                            }
                        }
                    }
                }
                if ( !empty( $webinar_data ) ) {
                    // Switch to webinar language before template include
                    WebinarignitionManager::webinarignition_set_locale( $webinar_data );
                    // Universal fe_template='lp' handler: renders the standalone hardcoded CP template
                    // for ALL theme types (FSE + classic) and ALL user states (logged-in / anonymous).
                    // Skip LP registration override for TY display and calendar action URLs.
                    // Skip standalone LP registration output: TY/calendar plus lead deep-links (live/replay/countdown).
                    // Otherwise fe_template=lp always calls webinarignition_display_registration_page and ignores webinarignition_template_cb.
                    $_lp_is_ty = isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) || isset( $_GET['googlecalendar'] ) || isset( $_GET['googlecalendarA'] ) || isset( $_GET['ics'] ) || isset( $_GET['icsA'] ) || !empty( $_GET['lid'] ) && (isset( $_GET['webinar'] ) || isset( $_GET['replay'] ) || isset( $_GET['countdown'] )) || isset( $_GET['console'] ) || isset( $_GET['csv_key'] ) || isset( $_GET['register-now'] ) || isset( $_GET['trkorder'] );
                    $_wi_tmpl_post_mode = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) get_the_ID(), $webinar_id ) : (( function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( $webinar_id ) : 'legacy' )) );
                    if ( function_exists( 'wi_hc_lp_coerce_registration_context_mode' ) ) {
                        $_wi_tmpl_post_mode = wi_hc_lp_coerce_registration_context_mode( (int) get_the_ID(), (int) $webinar_id, $_wi_tmpl_post_mode );
                    }
                    // SC Custom: native theme + shortcode. If the saved body has no [wi_webinar_block], FSE renders a blank
                    // registration shell — treat as legacy HC for this request instead of returning $template early.
                    $_wi_reg_body_raw = (string) get_post_field( 'post_content', (int) get_the_ID(), 'raw' );
                    $_wi_body_has_wi_sc = (bool) preg_match( '/\\[\\s*wi_webinar_block\\b/i', $_wi_reg_body_raw );
                    if ( function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_tmpl_post_mode ) ) {
                        if ( !wi_is_wi_dedicated_thank_you_wp_page( (int) get_the_ID() ) ) {
                            if ( $_wi_body_has_wi_sc || function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder_excluding_sc_link_meta( (int) get_the_ID() ) || function_exists( 'webinarignition_post_built_with_layout_builder' ) && !function_exists( 'webinarignition_post_built_with_layout_builder_excluding_sc_link_meta' ) && webinarignition_post_built_with_layout_builder( (int) get_the_ID() ) ) {
                                // TY inline: ?confirmed&lid= on SC / linked TY page — native theme or standalone shell.
                                if ( !empty( $_GET['lid'] ) && (isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] )) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) ) {
                                    $_wi_sc_ty_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
                                    if ( '' !== $_wi_sc_ty_lid && '[lead_id]' !== strtolower( $_wi_sc_ty_lid ) ) {
                                        set_query_var( 'webinarignition_page', 'thank_you' );
                                        set_query_var( 'webinar_data', $webinar_data );
                                        set_query_var( 'webinar_id', $webinar_id );
                                        $_wi_sc_linked_ty = (int) absint( get_post_meta( (int) get_the_ID(), 'webinarignitionx_webinar_id', true ) ) === (int) $webinar_id;
                                        if ( $_wi_sc_linked_ty || !empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === (int) get_the_ID() || function_exists( 'wi_ty_should_render_native_gb_page' ) && wi_ty_should_render_native_gb_page( (int) $webinar_id, $webinar_data ) ) {
                                            if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
                                                wi_mark_lead_confirmed_once( $webinar_data );
                                            }
                                            WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                                            return $template;
                                        }
                                        if ( empty( $webinar_data->custom_thankyou_page ) ) {
                                            $_wi_sc_ty_result = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
                                            WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                                            if ( true === $_wi_sc_ty_result ) {
                                                return $template;
                                            }
                                            return $template;
                                        }
                                    }
                                }
                                // Dashboard TY preview on SC pages: ?preview=true and/or lid=[lead_id] (dedicated TY URLs omit thankyou).
                                $_wi_sc_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
                                if ( !$_wi_sc_ty_preview && class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
                                    $_wi_sc_ty_preview = true;
                                }
                                $_wi_sc_ty_page_id = (int) get_the_ID();
                                $_wi_sc_unlinked_ty_preview = false;
                                if ( $_wi_sc_ty_preview && $_wi_sc_ty_page_id > 0 && function_exists( 'wi_ty_post_is_admin_preview_surface' ) && (int) wi_ty_post_is_admin_preview_surface( $_wi_sc_ty_page_id ) === (int) $webinar_id && (empty( $webinar_data->custom_thankyou_page ) || (int) $webinar_data->custom_thankyou_page !== $_wi_sc_ty_page_id) && function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( $_wi_sc_ty_page_id ) ) {
                                    $_wi_sc_unlinked_ty_preview = true;
                                }
                                if ( $_wi_sc_ty_preview && $_wi_sc_unlinked_ty_preview && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) ) {
                                    set_query_var( 'webinar_data', $webinar_data );
                                    set_query_var( 'webinar_id', $webinar_id );
                                    set_query_var( 'webinarignition_page', 'preview_auto_thankyou' );
                                    WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                                    return $template;
                                }
                                if ( $_wi_sc_ty_preview && (empty( $webinar_data->custom_thankyou_page ) || (int) $webinar_data->custom_thankyou_page === (int) get_the_ID()) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) ) {
                                    set_query_var( 'webinar_data', $webinar_data );
                                    set_query_var( 'webinar_id', $webinar_id );
                                    $_wi_sc_ty_preview_result = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
                                    WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                                    if ( true === $_wi_sc_ty_preview_result ) {
                                        return $template;
                                    }
                                    return $template;
                                }
                                if ( !isset( $_GET['register-now'] ) ) {
                                    if ( !(function_exists( 'wi_should_render_standalone_modern_room' ) && wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, (int) get_the_ID() )) ) {
                                        WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                                        return $template;
                                    }
                                }
                            }
                            // Downgrade to HC Legacy shell only when the campaign is still HC-typed (parallel HC+SC is HC-only).
                            if ( function_exists( 'wi_campaign_uses_hc_bootstrap' ) && wi_campaign_uses_hc_bootstrap( (int) $webinar_id ) ) {
                                $_wi_tmpl_post_mode = 'legacy';
                            }
                        }
                    }
                    // Legacy (HC): linked registration Pages use standalone Bootstrap tpl only for HC-typed campaigns.
                    // Persisted campaign type (wi_get_campaign_type): HC-by-default, GB only with explicit GB signals.
                    // Gutenberg and GB SC modes skip this path (native block template / user shortcode).
                    $_wi_hc_bootstrap = function_exists( 'wi_campaign_uses_hc_bootstrap' ) && wi_campaign_uses_hc_bootstrap( $webinar_id );
                    $_wi_force_legacy_registration_shell = $_wi_hc_bootstrap && !$_lp_is_ty && function_exists( 'webinarignition_display_registration_page' ) && 'legacy' === $_wi_tmpl_post_mode && $webinar_id > 0 && 'yes' !== (string) $is_thank_you_page && (empty( $webinar_data->fe_template ) || 'lp' !== $webinar_data->fe_template);
                    // fe_template=lp historically forced the Bootstrap shell for every theme. GB / SC campaigns must
                    // render the linked WP page (blocks / shortcodes) instead — do not tie standalone LP to fe_template alone.
                    $_wi_use_standalone_lp = $_wi_hc_bootstrap && !$_lp_is_ty && function_exists( 'webinarignition_display_registration_page' ) && (!empty( $webinar_data->fe_template ) && 'lp' === $webinar_data->fe_template && 'legacy' === $_wi_tmpl_post_mode || $_wi_force_legacy_registration_shell);
                    $_wi_hc_lp = wi_router_hc_try_standalone_lp(
                        $template,
                        $webinar_data,
                        $webinar_id,
                        $is_thank_you_page,
                        $_lp_is_ty,
                        $_wi_tmpl_post_mode
                    );
                    if ( !empty( $_wi_hc_lp['handled'] ) ) {
                        return (string) $_wi_hc_lp['template'];
                    }
                    $template = apply_filters( 'webinarignition_template', $template, $webinar_data );
                    // Restore back to previous language after template include
                    WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
                    if ( null === $template || false === $template || '' === $template ) {
                        if ( !empty( $GLOBALS['wi_wi_standalone_full_html_emitted'] ) ) {
                            $template = webinarignition_wi_template_sentinel_path();
                        } elseif ( is_string( $_wi_tpl_original_template ) && '' !== $_wi_tpl_original_template ) {
                            if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'error_log' ) ) {
                                error_log( 'WI sentinel guard: empty funnel template without standalone HTML — restoring theme template.' );
                            }
                            $template = $_wi_tpl_original_template;
                        } else {
                            $template = webinarignition_wi_template_sentinel_path();
                        }
                    }
                }
            }
        }
        return $template;
    }

    add_filter( 'template_include', 'webinarignition_template_include', 999999 );
}
// Add content filter to process webinar ID placeholders
if ( !function_exists( 'webinarignition_process_registration_content' ) ) {
    function webinarignition_process_registration_content(  $content  ) {
        if ( is_admin() && isset( $_GET['action'] ) && in_array( (string) $_GET['action'], array('architect', 'elementor'), true ) ) {
            return $content;
        }
        // Only process on registration pages
        if ( is_singular( 'page' ) && get_post_meta( get_the_ID(), 'webinarignitionx_webinar_id', true ) ) {
            $webinar_id = get_post_meta( get_the_ID(), 'webinarignitionx_meta_box_select', true );
            if ( $webinar_id ) {
                $content = str_replace( '[WEBINAR_ID]', $webinar_id, $content );
            }
        }
        return $content;
    }

    add_filter( 'the_content', 'webinarignition_process_registration_content', 5 );
}
// Ensure registration pages have block content for Site Editor — GB webinars only.
if ( !function_exists( 'webinarignition_ensure_registration_block_content' ) ) {
    function webinarignition_ensure_registration_block_content() {
        if ( !is_singular( 'page' ) ) {
            return;
        }
        $post_id = get_the_ID();
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( empty( $webinar_id ) ) {
            return;
        }
        // gb_sc_custom pages manage their own shortcodes — the admin adds them manually.
        // Auto-injecting the template here would hide the orange "no shortcode" hint and
        // override the admin's intention to use a simple custom shortcode instead.
        if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, (int) $webinar_id ) ) ) {
            return;
        }
        // Guard: only auto-fill for GB webinars (custom_registration_pages is set).
        // Old webinars never have this field → their pages must NOT be overwritten.
        if ( class_exists( 'WebinarignitionManager' ) ) {
            $wr_data = WebinarignitionManager::webinarignition_get_webinar_data( (int) $webinar_id );
            if ( empty( $wr_data ) || empty( $wr_data->custom_registration_pages ) ) {
                return;
                // Old webinar: keep existing content untouched.
            }
        }
        $post = get_post( $post_id );
        $content = (string) $post->post_content;
        if ( '' !== trim( $content ) ) {
            return;
            // Page already has content — never overwrite.
        }
        $template_file = WEBINARIGNITION_PATH . 'templates/registration/template-1.php';
        if ( !file_exists( $template_file ) ) {
            return;
        }
        ob_start();
        include $template_file;
        $template_content = ob_get_clean();
        $template_content = str_replace( '[WEBINAR_ID]', $webinar_id, $template_content );
        wp_update_post( array(
            'ID'           => $post_id,
            'post_content' => $template_content,
        ) );
    }

    add_action( 'wp', 'webinarignition_ensure_registration_block_content' );
}
// Multi-theme functionality for registration pages
if ( !function_exists( 'webinarignition_ensure_twentytwentyfive_theme' ) ) {
    function webinarignition_ensure_twentytwentyfive_theme() {
        try {
            webinarignition_download_twenty_twenty_five_theme();
            return true;
        } catch ( Exception $e ) {
            return false;
        }
    }

}
if ( !function_exists( 'webinarignition_install_theme' ) ) {
    function webinarignition_install_theme(  $theme_slug = 'twentytwentyfive'  ) {
        try {
            // Check if user has permission to install themes
            if ( !current_user_can( 'install_themes' ) ) {
                return false;
            }
            // Check if theme already exists
            $theme_list = wp_get_themes();
            if ( array_key_exists( $theme_slug, $theme_list ) ) {
                return true;
            }
            // Include necessary WordPress files
            require_once ABSPATH . 'wp-admin/includes/file.php';
            include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            include_once ABSPATH . 'wp-admin/includes/theme.php';
            // Initialize filesystem
            WP_Filesystem();
            // Set up upgrader with automatic skin
            $skin = new Automatic_Upgrader_Skin();
            $upgrader = new Theme_Upgrader($skin);
            // Get theme information from WordPress.org
            $api = themes_api( 'theme_information', array(
                'slug'   => $theme_slug,
                'fields' => array(
                    'sections' => false,
                ),
            ) );
            if ( is_wp_error( $api ) ) {
                throw new Exception($api->get_error_message());
            }
            // Install the theme
            $result = $upgrader->install( $api->download_link );
            if ( is_wp_error( $result ) ) {
                throw new Exception($result->get_error_message());
            }
            // Clear theme cache to ensure proper recognition
            wp_clean_themes_cache();
            // Verify installation
            $theme_list = wp_get_themes();
            if ( array_key_exists( $theme_slug, $theme_list ) ) {
                return true;
            } else {
                throw new Exception("Theme {$theme_slug} installation completed but theme not found");
            }
        } catch ( Exception $e ) {
            return false;
        }
    }

}
// Enhanced function specifically for downloading and preparing Twenty Twenty-Five
if ( !function_exists( 'webinarignition_download_twenty_twenty_five_theme' ) ) {
    function webinarignition_download_twenty_twenty_five_theme() {
        $theme_list = wp_get_themes();
        $theme_slug = 'twentytwentyfive';
        if ( !array_key_exists( $theme_slug, $theme_list ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            include_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
            include_once ABSPATH . 'wp-admin/includes/theme.php';
            WP_Filesystem();
            $skin = new Automatic_Upgrader_Skin();
            $upgrader = new Theme_Upgrader($skin);
            $api = themes_api( 'theme_information', array(
                'slug'   => $theme_slug,
                'fields' => array(
                    'sections' => false,
                ),
            ) );
            if ( is_wp_error( $api ) ) {
                throw new Exception(esc_html( $api->get_error_message() ));
            }
            $result = $upgrader->install( $api->download_link );
            if ( is_wp_error( $result ) ) {
                throw new Exception(esc_html( $result->get_error_message() ));
            }
            // Clear theme cache
            wp_clean_themes_cache();
            // Verify the theme was installed
            $theme_list = wp_get_themes();
            if ( !array_key_exists( $theme_slug, $theme_list ) ) {
                throw new Exception('Theme installation failed - theme not found after installation');
            }
        }
        return true;
    }

}
if ( !function_exists( 'webinarignition_switch_theme_for_registration' ) ) {
    function webinarignition_switch_theme_for_registration() {
        // Run on template_redirect (priority 0) so wp_is_block_theme() is not cached to the
        // storefront theme before TT25 filters apply — enables "Edit Site" in the admin bar.
        // Check if we should switch theme
        if ( !webinarignition_should_switch_theme() ) {
            return;
        }
        if ( webinarignition_is_site_editor_request() ) {
            return;
        }
        // Native storefront (block theme, Blocksy, …): keep active theme. Hello / minimal classic — TT25 + WI shell.
        if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
            $post_id = get_the_ID();
            if ( !webinarignition_post_built_with_layout_builder( $post_id ) ) {
                return;
            }
        }
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        // If already using the target theme, no need to switch
        if ( $current_theme === $target_theme ) {
            return;
        }
        // Try to ensure Twenty Twenty-Five is available
        $theme_to_use = $target_theme;
        if ( !webinarignition_ensure_twentytwentyfive_theme() ) {
            // If we can't install Twenty Twenty-Five, use the best available alternative
            $theme_to_use = webinarignition_get_registration_theme();
            // Only log if we're not falling back to the current theme
            if ( $theme_to_use !== $current_theme ) {
                error_log( "WebinarIgnition: Using fallback theme '{$theme_to_use}' for registration pages instead of Twenty Twenty-Five" );
            }
        }
        // Only switch if we have a different theme to switch to
        if ( $theme_to_use !== $current_theme ) {
            // Switch theme for this request only - minimally
            webinarignition_minimal_theme_switch( $theme_to_use );
            // Update theme-related globals
            global $wp_theme_directories;
            $GLOBALS['wp_theme_directories'] = search_theme_directories();
        }
    }

    // Before wp_is_block_theme() is first called (static cache), so admin bar + block assets see TT25.
    add_action( 'template_redirect', 'webinarignition_switch_theme_for_registration', 0 );
}
// Handle theme switching in admin (for editing)
if ( !function_exists( 'webinarignition_admin_theme_switch' ) ) {
    function webinarignition_admin_theme_switch() {
        // Only in admin and when editing a registration page
        if ( !is_admin() || !isset( $_GET['post'] ) ) {
            return;
        }
        $post_id = intval( $_GET['post'] );
        $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !$is_registration_page ) {
            return;
        }
        if ( function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' ) && !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        // Check if we're in the block editor
        $current_screen = get_current_screen();
        if ( $current_screen && $current_screen->is_block_editor() ) {
            $target_theme = 'twentytwentyfive';
            $current_theme = get_stylesheet();
            // Try to ensure Twenty Twenty-Five is available, or get best alternative
            $theme_to_use = $target_theme;
            if ( !webinarignition_ensure_twentytwentyfive_theme() ) {
                $theme_to_use = webinarignition_get_registration_theme();
            }
            // Only switch if we have a different theme to switch to
            if ( $theme_to_use !== $current_theme ) {
                // Switch theme for the editor - minimally
                webinarignition_minimal_theme_switch( $theme_to_use );
            }
        }
    }

    add_action( 'current_screen', 'webinarignition_admin_theme_switch' );
}
// Add admin notice about theme switching
if ( !function_exists( 'webinarignition_theme_switch_notice' ) ) {
    function webinarignition_theme_switch_notice() {
        $screen = get_current_screen();
        // Only show on post edit screen
        if ( !$screen || $screen->base !== 'post' || !isset( $_GET['post'] ) ) {
            return;
        }
        $post_id = intval( $_GET['post'] );
        $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !$is_registration_page ) {
            return;
        }
        if ( function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' ) && !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        $current_site_theme = get_option( 'stylesheet' );
        // Only show notice if site is using a different theme
        if ( $current_site_theme !== $target_theme ) {
            ?>
			<div class="notice notice-info">
				<p>
					<strong><?php 
            esc_html_e( 'WebinarIgnition Multi-Theme:', 'webinar-ignition' );
            ?></strong>
					<?php 
            printf( 
                /* translators: %1$s: theme name, %2$s: current theme name. */
                esc_html__( 'This registration page uses the %1$s theme for optimal design. Your site theme (%2$s) remains unchanged.', 'webinar-ignition' ),
                '<strong>Twenty Twenty-Five</strong>',
                '<strong>' . esc_html( wp_get_theme( $current_site_theme )->get( 'Name' ) ) . '</strong>'
             );
            ?>
				</p>
			</div>
			<?php 
        }
    }

    add_action( 'admin_notices', 'webinarignition_theme_switch_notice' );
}
// Add option to enable/disable multi-theme feature
if ( !function_exists( 'webinarignition_is_multi_theme_enabled' ) ) {
    function webinarignition_is_multi_theme_enabled() {
        // Check if multi-theme is enabled (default: true)
        return get_option( 'webinarignition_multi_theme_enabled', true );
    }

}
// Get the best available theme for registration pages
if ( !function_exists( 'webinarignition_get_registration_theme' ) ) {
    function webinarignition_get_registration_theme() {
        $preferred_themes = array(
            'twentytwentyfive',
            'twentytwentyfour',
            'twentytwentythree',
            'twentytwentytwo'
        );
        foreach ( $preferred_themes as $theme_slug ) {
            $theme = wp_get_theme( $theme_slug );
            if ( $theme->exists() ) {
                return $theme_slug;
            }
        }
        // Fallback to current theme if no preferred themes are available
        return get_stylesheet();
    }

}
// Modify the theme switching to check if feature is enabled
if ( !function_exists( 'webinarignition_should_switch_theme' ) ) {
    function webinarignition_should_switch_theme() {
        if ( !webinarignition_is_multi_theme_enabled() || !is_singular( 'page' ) ) {
            return false;
        }
        $post_id = get_queried_object_id();
        if ( $post_id <= 0 ) {
            return false;
        }
        if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id ) ) {
            return false;
        }
        if ( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) {
            // GB SC modes: user provides own layout (Elementor, OptimizePress, Otter…) — do not switch theme.
            if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
                $_wi_stm_cid = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
                if ( $_wi_stm_cid > 0 && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, $_wi_stm_cid ) ) ) {
                    return false;
                }
            }
            if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
                return false;
            }
            return true;
        }
        // Thank-you funnel pages use the same TT25 + WI block shell as registration on classic themes.
        if ( get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) {
            if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
                return false;
            }
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'webinarignition_admin_bar_wi_site_editor_for_funnel_pages' ) ) {
    /**
     * Show Site Editor entry on frontend when a WI registration/TY page is viewed and TT25 is active for the request.
     *
     * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
     * @return void
     */
    function webinarignition_admin_bar_wi_site_editor_for_funnel_pages(  $wp_admin_bar  ) {
        if ( !is_user_logged_in() || !is_admin_bar_showing() ) {
            return;
        }
        if ( !current_user_can( 'edit_theme_options' ) ) {
            return;
        }
        if ( !is_singular( 'page' ) ) {
            return;
        }
        $post_id = get_queried_object_id();
        if ( $post_id <= 0 ) {
            return;
        }
        $is_wi_funnel = (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) || (bool) get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
        if ( !$is_wi_funnel ) {
            return;
        }
        // Layout-builder takeover + explicit gb_sc_custom opt-out: admin uses the builder / theme editor, not WP Site Editor.
        $mode = ( metadata_exists( 'post', $post_id, '_wi_page_mode' ) ? (string) get_post_meta( $post_id, '_wi_page_mode', true ) : '' );
        $is_gb_sc_custom = ( function_exists( 'wi_is_gb_sc_mode' ) ? (bool) wi_is_gb_sc_mode( $mode ) : 'gb_sc_custom' === $mode );
        $is_builder = function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id );
        if ( $is_gb_sc_custom || $is_builder ) {
            return;
        }
        if ( !function_exists( 'wp_is_block_theme' ) || !wp_is_block_theme() ) {
            return;
        }
        // Core may already add site-editor; add ours if missing (e.g. first-call cache edge cases).
        if ( $wp_admin_bar->get_node( 'site-editor' ) ) {
            return;
        }
        $wp_admin_bar->add_node( array(
            'id'    => 'wi-site-editor',
            'title' => __( 'Edit Site', 'webinar-ignition' ),
            'href'  => admin_url( 'site-editor.php' ),
            'meta'  => array(
                'class' => 'wi-wb-site-editor-link',
            ),
        ) );
    }

    add_action( 'admin_bar_menu', 'webinarignition_admin_bar_wi_site_editor_for_funnel_pages', 95 );
}
/**
 * Remove the "Edit Site" admin bar link on frontend pages where the admin owns the
 * layout via a third-party builder (Thrive, OP, Elementor, …) or explicitly opted out
 * via _wi_page_mode = gb_sc_custom. Those pages should not advertise the WP Site Editor.
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
 * @return void
 */
if ( !function_exists( 'webinarignition_remove_site_editor_on_builder_pages' ) ) {
    function webinarignition_remove_site_editor_on_builder_pages(  $wp_admin_bar  ) {
        if ( is_admin() ) {
            return;
        }
        if ( !is_object( $wp_admin_bar ) || !method_exists( $wp_admin_bar, 'remove_node' ) ) {
            return;
        }
        if ( !is_singular() ) {
            return;
        }
        $post_id = (int) get_queried_object_id();
        if ( $post_id <= 0 ) {
            return;
        }
        $mode = ( metadata_exists( 'post', $post_id, '_wi_page_mode' ) ? (string) get_post_meta( $post_id, '_wi_page_mode', true ) : '' );
        $is_gb_sc_custom = ( function_exists( 'wi_is_gb_sc_mode' ) ? (bool) wi_is_gb_sc_mode( $mode ) : 'gb_sc_custom' === $mode );
        $is_builder = function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $post_id );
        if ( !$is_gb_sc_custom && !$is_builder ) {
            return;
        }
        $wp_admin_bar->remove_node( 'site-editor' );
        $wp_admin_bar->remove_node( 'wi-site-editor' );
    }

    add_action( 'admin_bar_menu', 'webinarignition_remove_site_editor_on_builder_pages', 999 );
}
/**
 * Post types where WI may attach funnel meta and third-party builder suppression should run.
 * Add CPT slugs via filter `wi_funnel_builder_suppress_post_types`.
 *
 * @return string[]
 */
if ( !function_exists( 'wi_funnel_builder_suppress_post_types' ) ) {
    function wi_funnel_builder_suppress_post_types() {
        $types = array('page', 'wi_webinar');
        $types = apply_filters( 'wi_funnel_builder_suppress_post_types', $types );
        return array_values( array_unique( array_filter( array_map( 'sanitize_key', (array) $types ) ) ) );
    }

}
/**
 * True when a page / wi_webinar post is part of a WebinarIgnition funnel (registration, thank-you,
 * or main webinar storage page).
 *
 * @param int $post_id Post ID.
 * @return bool
 */
if ( !function_exists( 'wi_is_wi_campaign_funnel_post' ) ) {
    function wi_is_wi_campaign_funnel_post(  $post_id  ) {
        $post_id = absint( $post_id );
        if ( $post_id <= 0 ) {
            return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', false, $post_id );
        }
        $post = get_post( $post_id );
        $types = wi_funnel_builder_suppress_post_types();
        if ( !$post instanceof WP_Post || !in_array( $post->post_type, $types, true ) ) {
            return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', false, $post_id );
        }
        if ( (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) > 0 ) {
            return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', true, $post_id );
        }
        if ( (int) get_post_meta( $post_id, 'webinarignitionx_meta_box_select', true ) > 0 ) {
            return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', true, $post_id );
        }
        if ( 'yes' === (string) get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) {
            return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', true, $post_id );
        }
        return (bool) apply_filters( 'wi_is_wi_campaign_funnel_post', false, $post_id );
    }

}
/**
 * True on the front end when the current singular is a WI funnel page.
 *
 * @return bool
 */
if ( !function_exists( 'wi_is_wi_campaign_funnel_singular' ) ) {
    function wi_is_wi_campaign_funnel_singular() {
        if ( is_admin() || !is_singular( wi_funnel_builder_suppress_post_types() ) ) {
            return false;
        }
        return wi_is_wi_campaign_funnel_post( (int) get_queried_object_id() );
    }

}
/**
 * Admin notices on post edit screen for WI funnel pages (block editor + external builders).
 *
 * @return void
 */
if ( !function_exists( 'wi_funnel_post_admin_notices' ) ) {
    function wi_funnel_post_admin_notices() {
        if ( !function_exists( 'get_current_screen' ) ) {
            return;
        }
        $screen = get_current_screen();
        $types = wi_funnel_builder_suppress_post_types();
        if ( !$screen || 'post' !== $screen->base || !in_array( $screen->post_type, $types, true ) ) {
            return;
        }
        $post_id = ( isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0 );
        if ( $post_id <= 0 || !wi_is_wi_campaign_funnel_post( $post_id ) || !current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
        $redirected = !empty( $_GET['wi_builder_redirected'] );
        ?>
		<div class="notice notice-info<?php 
        echo ( $redirected ? ' is-dismissible' : '' );
        ?>">
			<p>
				<strong><?php 
        esc_html_e( 'WebinarIgnition', 'webinar-ignition' );
        ?>:</strong>
				<?php 
        esc_html_e( 'Edit this page in the WordPress editor only (block or classic). Visual builders (Divi, Elementor, etc.) are disabled here because they conflict with WI registration templates and [wi_webinar_block] shortcodes. For a full Divi/Elementor layout, create a separate page, set the campaign to SC Custom mode, and paste the registration shortcode there.', 'webinar-ignition' );
        ?>
			</p>
			<?php 
        if ( $redirected ) {
            ?>
				<p><?php 
            esc_html_e( 'You were redirected from a front-end builder URL.', 'webinar-ignition' );
            ?></p>
			<?php 
        }
        ?>
		</div>
		<?php 
    }

    add_action( 'admin_notices', 'wi_funnel_post_admin_notices', 5 );
}
/**
 * Inline notice directly under the title field (block + classic).
 *
 * @param WP_Post $post Post object.
 * @return void
 */
if ( !function_exists( 'wi_funnel_post_edit_form_after_title_notice' ) ) {
    function wi_funnel_post_edit_form_after_title_notice(  $post  ) {
        if ( !$post instanceof WP_Post || !wi_is_wi_campaign_funnel_post( (int) $post->ID ) || !current_user_can( 'edit_post', $post->ID ) ) {
            return;
        }
        // Suppress on gb_sc_custom / layout-builder pages: they ARE edited with a builder (Thrive/Elementor/…).
        $pid = (int) $post->ID;
        if ( function_exists( 'webinarignition_sc_page_allows_builder_chrome' ) && webinarignition_sc_page_allows_builder_chrome( $pid ) ) {
            return;
        }
        echo '<div class="notice notice-info inline wi-wi-funnel-editor-hint"><p>';
        esc_html_e( 'This WebinarIgnition funnel page is not edited with Divi or other visual builders. Use blocks and [wi_webinar_block] shortcodes below.', 'webinar-ignition' );
        echo '</p></div>';
    }

    add_action( 'edit_form_after_title', 'wi_funnel_post_edit_form_after_title_notice', 5 );
}
// Add settings for multi-theme feature
if ( !function_exists( 'webinarignition_register_multi_theme_settings' ) ) {
    function webinarignition_register_multi_theme_settings() {
        register_setting( 'webinarignition_settings', 'webinarignition_multi_theme_enabled', array(
            'sanitize_callback' => 'sanitize_text_field',
        ) );
        add_settings_section(
            'webinarignition_multi_theme_section',
            __( 'Multi-Theme Settings', 'webinar-ignition' ),
            'webinarignition_multi_theme_section_callback',
            'webinarignition_settings'
        );
        add_settings_field(
            'webinarignition_multi_theme_enabled',
            __( 'Enable Multi-Theme for Registration Pages', 'webinar-ignition' ),
            'webinarignition_multi_theme_enabled_callback',
            'webinarignition_settings',
            'webinarignition_multi_theme_section'
        );
    }

    function webinarignition_multi_theme_section_callback() {
        echo '<p>' . esc_html__( 'Configure how registration pages handle theme switching for optimal design.', 'webinar-ignition' ) . '</p>';
    }

    function webinarignition_multi_theme_enabled_callback() {
        $enabled = get_option( 'webinarignition_multi_theme_enabled', true );
        echo '<input type="checkbox" name="webinarignition_multi_theme_enabled" value="1" ' . checked( 1, $enabled, false ) . ' />';
        echo '<p class="description">' . esc_html__( 'When enabled, registration pages will automatically use the Twenty Twenty-Five theme (or best available alternative) for optimal design, while your main site theme remains unchanged.', 'webinar-ignition' ) . '</p>';
    }

    // Hook into admin_init if we're in admin context
    if ( is_admin() ) {
        add_action( 'admin_init', 'webinarignition_register_multi_theme_settings' );
    }
}
// Utility function to get multi-theme status information
if ( !function_exists( 'webinarignition_get_multi_theme_status' ) ) {
    function webinarignition_get_multi_theme_status() {
        $status = array(
            'enabled'                => webinarignition_is_multi_theme_enabled(),
            'current_theme'          => get_stylesheet(),
            'target_theme'           => 'twentytwentyfive',
            'target_theme_available' => wp_get_theme( 'twentytwentyfive' )->exists(),
            'fallback_theme'         => webinarignition_get_registration_theme(),
            'can_install_themes'     => current_user_can( 'install_themes' ),
        );
        return $status;
    }

}
// Debug function for troubleshooting multi-theme issues
if ( !function_exists( 'webinarignition_debug_multi_theme' ) ) {
    function webinarignition_debug_multi_theme() {
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        $status = webinarignition_get_multi_theme_status();
        return $status;
    }

}
//end if
if ( !function_exists( 'webinarignition_template' ) ) {
    function webinarignition_template_cb(  $template, $webinar_data  ) {
        global $post;
        if ( !empty( $GLOBALS['wi_router_template_handled'] ) ) {
            return $template;
        }
        $webinar_id = get_query_var( 'wi_webinar_id' );
        // TODO: Not sure where we are using this $client variable but keeping it now for the sake of old code, should be removed later
        $client = $webinar_id;
        // used as global, do not remove
        /**
         * @var $webinar_id
         * @var $webinarId
         * @var $is_preview
         * @var $leadId
         * @var $lead
         * @var $leadinfo
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         * @var $webinar_status string ( live | countdown | replay | closed )
         */
        extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        // template_redirect may not set wi_webinar_id on dedicated registration/TY permalinks.
        if ( (empty( $webinar_id ) || (int) $webinar_id <= 0) && $post instanceof WP_Post ) {
            $_wi_tid = get_post_meta( (int) $post->ID, 'webinarignitionx_webinar_id', true );
            if ( !empty( $_wi_tid ) && is_numeric( $_wi_tid ) ) {
                $webinar_id = (int) $_wi_tid;
                set_query_var( 'wi_webinar_id', $webinar_id );
            } elseif ( function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                $_wi_tid = wi_ty_resolve_campaign_id_for_post( (int) $post->ID );
                if ( $_wi_tid > 0 ) {
                    $webinar_id = (int) $_wi_tid;
                    set_query_var( 'wi_webinar_id', $webinar_id );
                }
            }
        }
        if ( !empty( $webinar_id ) && $post instanceof WP_Post ) {
            $_wi_gb_router = wi_router_gb_try_template_cb_early(
                $template,
                $webinar_data,
                (int) $webinar_id,
                $post
            );
            if ( !empty( $_wi_gb_router['handled'] ) ) {
                return (string) $_wi_gb_router['template'];
            }
        }
        // Linked WP page (webinarignitionx_webinar_id) + ?confirmed&lid=: native theme TY — skip legacy funnel null template.
        if ( $post instanceof WP_Post && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
            $_wi_meta_ty_cid = absint( get_post_meta( (int) $post->ID, 'webinarignitionx_webinar_id', true ) );
            if ( $_wi_meta_ty_cid <= 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                $_wi_meta_ty_cid = wi_ty_resolve_campaign_id_for_post( (int) $post->ID );
            }
            if ( $_wi_meta_ty_cid > 0 ) {
                if ( empty( $webinar_id ) || (int) $webinar_id <= 0 ) {
                    $webinar_id = $_wi_meta_ty_cid;
                    set_query_var( 'wi_webinar_id', $webinar_id );
                }
                if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
                    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_wi_meta_ty_cid );
                }
                if ( is_object( $webinar_data ) ) {
                    $_wi_router_ty = wi_router_try_handle_confirmed_ty( $webinar_data, (int) $_wi_meta_ty_cid, $template );
                    if ( !empty( $_wi_router_ty['handled'] ) ) {
                        $GLOBALS['wi_router_template_handled'] = true;
                        return (string) $_wi_router_ty['template'];
                    }
                }
            }
        }
        // Calendar action on dedicated TY page: must run before TY rendering
        // intercepts the request due to ?lid= being present in the calendar URL.
        if ( !empty( $webinar_id ) && WebinarignitionManager::webinarignition_url_is_calendar_page() ) {
            if ( isset( $_GET['googlecalendar'] ) ) {
                include __DIR__ . '/lp/google.php';
                exit;
            } elseif ( isset( $_GET['ics'] ) ) {
                include __DIR__ . '/lp/ics.php';
                exit;
            } elseif ( isset( $_GET['googlecalendarA'] ) ) {
                include __DIR__ . '/lp/googleA.php';
                exit;
            } elseif ( isset( $_GET['icsA'] ) ) {
                include __DIR__ . '/lp/icsA.php';
                exit;
            }
        }
        // Thank-you surface + lead (or preview): render WI TY before ?webinar= forces "live" flow heuristics.
        if ( $post instanceof WP_Post && !empty( $webinar_id ) && is_object( $webinar_data ) ) {
            $_wi_ty_surface = function_exists( 'wi_post_is_thankyou_surface' ) && wi_post_is_thankyou_surface( (int) $post->ID, $webinar_data );
            if ( $_wi_ty_surface ) {
                $_wi_ty_lid = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['lid'] ) ) ) : '' );
                if ( '' !== $_wi_ty_lid || WebinarignitionManager::webinarignition_url_is_preview_page() ) {
                    if ( function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
                        // Live join on TY permalink — fall through to webinar room routing (avoid redirect loop).
                    } else {
                        set_query_var( 'webinarignition_page', 'thank_you' );
                        set_query_var( 'webinar_data', $webinar_data );
                        set_query_var( 'webinar_id', $webinar_id );
                        if ( function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && function_exists( 'wi_ty_should_render_native_gb_page' ) && wi_ty_should_render_native_gb_page( (int) $webinar_id, $webinar_data ) ) {
                            if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
                                wi_mark_lead_confirmed_once( $webinar_data );
                            }
                            return $template;
                        }
                        $_wi_ty_native = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
                        if ( true === $_wi_ty_native ) {
                            return $template;
                        }
                        return $template;
                    }
                }
            }
        }
        // Dedicated GB live-over closed page: native theme content (not HC registration shell).
        if ( $post instanceof WP_Post && !empty( $webinar_id ) && is_object( $webinar_data ) && function_exists( 'wi_live_over_is_closed_wp_page' ) && function_exists( 'wi_live_over_applies' ) && wi_live_over_is_closed_wp_page( (int) $post->ID, (int) $webinar_id ) && wi_live_over_applies( $webinar_data ) && !(function_exists( 'wi_request_is_ty_dashboard_preview' ) && wi_request_is_ty_dashboard_preview()) ) {
            set_query_var( 'webinar_data', $webinar_data );
            set_query_var( 'webinar_id', $webinar_id );
            set_query_var( 'webinarignition_page', 'closed' );
            if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( (int) $post->ID ) ) {
                return $template;
            }
            $_wi_lo_lid = ( isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) ) : '' );
            if ( '' !== $_wi_lo_lid && '[lead_id]' !== strtolower( $_wi_lo_lid ) && isset( $webinar_data->webinar_switch ) && 'closed' === (string) $webinar_data->webinar_switch ) {
                return $template;
            }
            $_wi_lo_pm = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) $post->ID, (int) $webinar_id ) : 'legacy' );
            if ( 'gutenberg' === (string) $_wi_lo_pm || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_lo_pm ) ) {
                return $template;
            }
        }
        // Registration page + dashboard TY preview (?preview=true / lid=[lead_id]) on Custom SC / builder pages.
        if ( $post instanceof WP_Post && !empty( $webinar_id ) && !wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID ) && function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data ) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) && !(isset( $_GET['webinar'] ) && !isset( $_GET['thankyou'] ) && !isset( $_GET['confirmed'] )) ) {
            $_wi_reg_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
            if ( !$_wi_reg_ty_preview && class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() ) {
                $_wi_reg_ty_preview = true;
            }
            if ( $_wi_reg_ty_preview ) {
                $_wi_ty_resolved_id = ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ? (int) wi_resolve_campaign_thankyou_page_id( $webinar_data ) : (( !empty( $webinar_data->custom_thankyou_page ) ? (int) $webinar_data->custom_thankyou_page : 0 )) );
                if ( $_wi_ty_resolved_id > 0 && $_wi_ty_resolved_id !== (int) $post->ID ) {
                    $_wi_ty_prev_url = ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' ) : get_permalink( $_wi_ty_resolved_id ) );
                    if ( $_wi_ty_prev_url ) {
                        wp_safe_redirect( add_query_arg( array(
                            'lid'     => '[lead_id]',
                            'preview' => 'true',
                        ), $_wi_ty_prev_url ) );
                        exit;
                    }
                }
                set_query_var( 'webinar_data', $webinar_data );
                set_query_var( 'webinar_id', $webinar_id );
                $_wi_reg_ty_preview_result = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
                if ( true === $_wi_reg_ty_preview_result ) {
                    return $template;
                }
                set_query_var( 'webinarignition_page', 'thank_you' );
                return $template;
            }
        }
        // Registration page + ?confirmed&lid= without a dedicated TY page: render TY inline so the visitor sees the
        // Thank-You view instead of the registration form reloading. Applies to Legacy/HC webinars without custom_thankyou_page.
        if ( $post instanceof WP_Post && !empty( $webinar_id ) && !wi_is_wi_dedicated_thank_you_wp_page( (int) $post->ID ) && empty( $webinar_data->custom_thankyou_page ) && !empty( $_GET['lid'] ) && (isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] )) && function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( (int) $post->ID, $webinar_data ) && (!function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active()) && !(function_exists( 'wi_is_gb' ) && wi_is_gb( (int) $webinar_id ) && function_exists( 'wi_resolve_campaign_thankyou_page_id' ) && (int) wi_resolve_campaign_thankyou_page_id( $webinar_data ) > 0) ) {
            $_wi_inline_ty_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
            if ( '' !== $_wi_inline_ty_lid && '[lead_id]' !== strtolower( $_wi_inline_ty_lid ) ) {
                set_query_var( 'webinar_data', $webinar_data );
                set_query_var( 'webinar_id', $webinar_id );
                $_wi_inline_ty = webinarignition_display_thank_you_page( $webinar_data, $webinar_id );
                if ( true === $_wi_inline_ty ) {
                    return $template;
                }
                return $template;
            }
        }
        $webinar_post_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_id );
        // URL for live/countdown/thank-you flows: custom_webinar_page if set, else main webinar post. Template must match this ID, not only webinar_post_id.
        $wi_webinar_page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'webinar' );
        if ( empty( $wi_webinar_page_id ) ) {
            $wi_webinar_page_id = $webinar_post_id;
        }
        // Linked GB registration pages share the same campaign but are not the canonical webinar post — TY preview (?thankyou&preview) must still run.
        $wi_reg_page_ids = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'registration' );
        $wi_on_flow_page = (int) $post->ID === (int) $wi_webinar_page_id || (int) $post->ID === (int) $webinar_post_id;
        if ( is_array( $wi_reg_page_ids ) ) {
            $wi_on_flow_page = $wi_on_flow_page || in_array( (int) $post->ID, array_map( 'absint', $wi_reg_page_ids ), true );
        } elseif ( !empty( $wi_reg_page_ids ) ) {
            $wi_on_flow_page = $wi_on_flow_page || (int) $post->ID === (int) $wi_reg_page_ids;
        }
        set_query_var( 'webinar_data', $webinar_data );
        set_query_var( 'webinar_id', $webinar_id );
        set_query_var( 'webinarignition_page', 'registration' );
        $timeover = false;
        $site_url = get_site_url();
        $statusCheck = new stdClass();
        $statusCheck->switch = 'free';
        $statusCheck->slug = 'free';
        $statusCheck->licensor = '';
        $statusCheck->is_free = 1;
        $statusCheck->is_dev = '';
        $statusCheck->is_registered = '';
        $statusCheck->title = 'Free';
        $statusCheck->member_area = '';
        $statusCheck->is_pending_activation = 1;
        $statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
        $statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
        $statusCheck->reconnect_url = $site_url . '/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
        $statusCheck->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
        $statusCheck->name = '';
        $_wi_raw_lid = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_norm_lid = trim( rawurldecode( (string) $_wi_raw_lid ) );
        $_wi_bad_lid = '' !== $_wi_norm_lid && ('0' === $_wi_norm_lid || 0 === strcasecmp( $_wi_norm_lid, '[lead_id]' ));
        $lead_id = ( !empty( $leadId ) && !$_wi_bad_lid ? $leadId : '' );
        if ( '' !== $_wi_norm_lid && !$_wi_bad_lid ) {
            $lead_id = $_wi_raw_lid;
            $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
        } elseif ( !empty( $leadId ) ) {
            $lead_id = $leadId;
            if ( empty( $lead ) || !is_object( $lead ) ) {
                $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
            }
        }
        // Dashboard TY preview: get_global_templates_vars() seeds a dummy lead when is_preview — do not let that
        // populate $lead_id when the URL has no real lid (or merge placeholder), or preview_auto_thankyou never runs.
        if ( class_exists( 'WebinarignitionManager' ) && WebinarignitionManager::webinarignition_url_is_preview_page() && isset( $_GET['thankyou'] ) && ($_wi_bad_lid || '' === $_wi_norm_lid) ) {
            $lead_id = '';
        }
        // DOI/ESP merge failures can arrive as ?live&webinar&lid=0. If the lead is recoverable
        // from the just-created WI cookie/email context, send the participant to TY instead.
        if ( $_wi_bad_lid && isset( $_GET['live'], $_GET['webinar'] ) && !isset( $_GET['preview'] ) && !empty( $lead_id ) && !empty( $lead ) ) {
            $target = add_query_arg( array(
                'thankyou' => '',
                'lid'      => $lead_id,
            ), untrailingslashit( $webinar_data->webinar_permalink ) );
            wi_ty_redirect_debug_log( 'doi_live_placeholder_to_ty', array(
                'webinar_id' => ( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ),
                'post_id'    => (int) $post->ID,
                'raw_lid'    => $_wi_norm_lid,
            ) );
            nocache_headers();
            wp_safe_redirect( $target );
            exit;
        }
        if ( function_exists( 'wi_maybe_redirect_dashboard_webinar_room_preview' ) ) {
            wi_maybe_redirect_dashboard_webinar_room_preview( $webinar_data );
        }
        if ( isset( $_GET['register-now'] ) ) {
            // Build the path to your file in the plugin
            $file_path = plugin_dir_path( __FILE__ ) . 'lp/auto-register.php';
            if ( file_exists( $file_path ) ) {
                set_query_var( 'webinarignition_page', 'auto_register' );
                include $file_path;
                return;
                // stop further WordPress execution
            }
        }
        // TODO: Split default & custom page logics further for better code control and understanding
        $input_get = [
            'confirmed'       => ( isset( $_GET['confirmed'] ) ? sanitize_text_field( $_GET['confirmed'] ) : null ),
            'googlecalendar'  => ( isset( $_GET['googlecalendar'] ) ? sanitize_text_field( $_GET['googlecalendar'] ) : null ),
            'ics'             => ( isset( $_GET['ics'] ) ? sanitize_text_field( $_GET['ics'] ) : null ),
            'googlecalendarA' => ( isset( $_GET['googlecalendarA'] ) ? sanitize_text_field( $_GET['googlecalendarA'] ) : null ),
            'icsA'            => ( isset( $_GET['icsA'] ) ? sanitize_text_field( $_GET['icsA'] ) : null ),
            'thankyou'        => ( isset( $_GET['thankyou'] ) ? sanitize_text_field( $_GET['thankyou'] ) : null ),
            'countdown'       => ( isset( $_GET['countdown'] ) ? sanitize_text_field( $_GET['countdown'] ) : null ),
            'webinar'         => ( isset( $_GET['webinar'] ) ? sanitize_text_field( $_GET['webinar'] ) : null ),
            'replay'          => ( isset( $_GET['replay'] ) ? sanitize_text_field( $_GET['replay'] ) : null ),
            'console'         => ( isset( $_GET['console'] ) ? sanitize_text_field( $_GET['console'] ) : null ),
            'csv_key'         => ( isset( $_GET['csv_key'] ) ? sanitize_text_field( $_GET['csv_key'] ) : null ),
            'register-now'    => ( isset( $_GET['register-now'] ) ? sanitize_text_field( $_GET['register-now'] ) : null ),
            'trkorder'        => ( isset( $_GET['trkorder'] ) ? sanitize_text_field( $_GET['trkorder'] ) : null ),
        ];
        // Thank-you preview without lid: global vars may still hold a dummy lead, so the branch below
        // ($lead_id && $webinar_status) is skipped and custom reg URLs used to render full page + grid.
        $wi_ty_preview_context = (bool) $wi_on_flow_page;
        if ( !$wi_ty_preview_context && $post instanceof WP_Post && !empty( $webinar_id ) && (int) $webinar_id > 0 ) {
            $_wi_tid_for_ty = (int) get_post_meta( (int) $post->ID, 'webinarignitionx_webinar_id', true );
            if ( !$_wi_tid_for_ty ) {
                $_wi_tid_for_ty = (int) get_post_meta( (int) $post->ID, 'webinarignitionx_meta_box_select', true );
            }
            if ( $_wi_tid_for_ty === (int) $webinar_id ) {
                $wi_ty_preview_context = true;
            }
        }
        if ( WebinarignitionManager::webinarignition_url_is_preview_page() && isset( $input_get['thankyou'] ) && $wi_ty_preview_context && !$lead_id ) {
            set_query_var( 'webinarignition_page', 'preview_auto_thankyou' );
            webinarignition_display_preview_auto_thankyou_page( $webinar_data, $webinar_id );
            return null;
        }
        if ( isset( $input_get['thankyou'] ) ) {
            $webinar_status = 'countdown';
        } elseif ( isset( $input_get['countdown'] ) ) {
            $input_get['live'] = 1;
            $webinar_status = 'countdown';
        } elseif ( isset( $input_get['webinar'] ) && '' !== (string) $input_get['webinar'] ) {
            $webinar_status = 'live';
        } elseif ( isset( $input_get['replay'] ) ) {
            $webinar_status = 'replay';
        } else {
            $webinar_status = '';
        }
        $wi_auto_status_resolved = false;
        if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) && !WebinarignitionManager::webinarignition_url_is_preview_page() && !empty( $lead_id ) && !empty( $lead ) && function_exists( 'webinarignition_get_lead_status' ) ) {
            $canonical_auto_status = webinarignition_get_lead_status( $webinar_data, $lead );
            if ( in_array( $canonical_auto_status, array(
                'countdown',
                'live',
                'replay',
                'closed'
            ), true ) ) {
                $webinar_status = $canonical_auto_status;
                $wi_auto_status_resolved = true;
            }
        } elseif ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {
            if ( isset( $lead_id ) && $lead_id != '' && !empty( $lead ) ) {
                $datePickedAndLive = $lead->date_picked_and_live;
                $leadTimezone = $lead->lead_timezone;
                // Convert lead's selected time to a DateTime object
                if ( $webinar_data->lp_schedule_type == 'fixed' ) {
                    $leadDateTime = DateTime::createFromFormat( 'm-d-Y h:i A', $webinar_data->auto_date_fixed_submit . ' ' . $webinar_data->auto_time_fixed_submit, new DateTimeZone($leadTimezone) );
                    if ( $leadDateTime === false ) {
                        $leadDateTime = DateTime::createFromFormat( 'm-d-Y H:i', $webinar_data->auto_date_fixed_submit . ' ' . $webinar_data->auto_time_fixed_submit, new DateTimeZone($leadTimezone) );
                    }
                } else {
                    $leadDateTime = new DateTime($datePickedAndLive, new DateTimeZone($leadTimezone));
                }
                // Get the current time in the same timezone as the lead
                $currentDateTime = new DateTime("now", new DateTimeZone($leadTimezone));
                if ( property_exists( $webinar_data, 'webinar_switch' ) && $webinar_data->webinar_switch == 'countdown' ) {
                    $webinar_status = 'countdown';
                } elseif ( $currentDateTime < $leadDateTime ) {
                    $webinar_status = 'countdown';
                }
            }
        }
        if ( !$wi_auto_status_resolved && property_exists( $webinar_data, 'webinar_switch' ) && $webinar_data->webinar_switch == 'countdown' ) {
            $webinar_status = 'countdown';
        }
        if ( property_exists( $webinar_data, 'webinar_switch' ) && $webinar_data->webinar_switch == 'closed' ) {
            $webinar_status = 'closed';
        }
        // Deep link ?live=1&webinar=1&lid=… : once master switch is live, render the webinar room (not countdown/TY shell).
        $wi_explicit_live_room_request = !empty( $lead_id ) && isset( $input_get['live'], $input_get['webinar'] ) && !isset( $input_get['confirmed'] );
        if ( $wi_explicit_live_room_request && property_exists( $webinar_data, 'webinar_switch' ) && 'live' === (string) $webinar_data->webinar_switch ) {
            $webinar_status = 'live';
        }
        // Host preview (logged-in admin/host only): render room shell even when master switch is still countdown.
        if ( isset( $_GET['live'], $_GET['webinar'], $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) ) && wi_request_live_webinar_query_flags_active() && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
            $webinar_status = 'live';
        }
        $wi_live_preview_request = 'live' === $webinar_status && isset( $_GET['live'], $_GET['webinar'], $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        if ( $wi_live_preview_request ) {
            $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null );
            if ( is_object( $wi_host_preview_lead ) ) {
                $lead_id = '11111';
                $leadId = '11111';
                $lead = $wi_host_preview_lead;
            }
        }
        // Get the lead's selected date and timezone
        if ( isset( $input_get['trkorder'] ) ) {
            do_action( 'webinarignition_order_track_from_leads' );
        }
        if ( $lead_id && isset( $webinar_status ) ) {
            // Include page template based on lead status
            // Added following conditional block to temp fix issue for "live" webinars custom webinar page
            // Some JS scripts not loading properly as webinarignition_page sets to "live" instead of "webinar"
            if ( 'live' === $webinar_status ) {
                // Webinar page
                if ( !empty( $lead->lead_status ) && 'attending' === $lead->lead_status || $timeover ) {
                    set_query_var( 'webinarignition_page', 'closed' );
                } elseif ( isset( $input_get['confirmed'] ) ) {
                    // Live Thank You page
                    set_query_var( 'webinarignition_page', 'thank_you' );
                } else {
                    set_query_var( 'webinarignition_page', 'webinar' );
                }
            } elseif ( $webinar_status == 'countdown' ) {
                //show countdown page if the webinar is not live
                set_query_var( 'show_countdown_page', $webinar_status );
            } else {
                set_query_var( 'webinarignition_page', $webinar_status );
            }
            if ( WebinarignitionManager::webinarignition_url_is_calendar_page() ) {
                if ( isset( $input_get['googlecalendar'] ) ) {
                    // Add To Calendar
                    include 'lp/google.php';
                } elseif ( isset( $input_get['ics'] ) ) {
                    // Add To iCal
                    include 'lp/ics.php';
                } elseif ( isset( $input_get['googlecalendarA'] ) ) {
                    // Add To Calendar
                    include 'lp/googleA.php';
                } elseif ( isset( $input_get['icsA'] ) ) {
                    // Add To iCal
                    include 'lp/icsA.php';
                }
                webinarignition_wi_mark_standalone_full_html_emitted();
                if ( $post instanceof WP_Post && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && function_exists( 'wi_post_is_thankyou_surface' ) && is_object( $webinar_data ) && wi_post_is_thankyou_surface( (int) $post->ID, $webinar_data ) ) {
                    return $template;
                }
                $template = null;
                // avoid loading default template
            } elseif ( $wi_on_flow_page ) {
                wi_router_funnel_handle_flow_page(
                    $webinar_data,
                    $webinar_id,
                    $webinar_status,
                    $input_get,
                    $timeover,
                    $lead
                );
                if ( $post instanceof WP_Post && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && function_exists( 'wi_post_is_thankyou_surface' ) && is_object( $webinar_data ) && wi_post_is_thankyou_surface( (int) $post->ID, $webinar_data ) ) {
                    return $template;
                }
                $template = null;
                // avoid loading default template
            }
            //end if
        } else {
            // Include page template based on URL parameters
            // Robust console route: Drop the strict permalink-equality check.
            // As soon as the current page is a WI webinar page (post-meta resolved $webinar_data)
            // AND ?console is present, route to the console template.
            // nocache_headers() prevents Breeze/Varnish from serving cached anonymous responses
            // to logged-in admins/hosts — the most common cause of broken console links.
            if ( isset( $input_get['console'] ) && is_object( $webinar_data ) ) {
                if ( function_exists( 'nocache_headers' ) ) {
                    nocache_headers();
                }
                set_query_var( 'webinarignition_page', 'console' );
                webinarignition_display_console_page( $webinar_data, $webinar_id );
                return;
            }
            if ( (int) $post->ID === (int) $wi_webinar_page_id ) {
                if ( isset( $input_get['csv_key'] ) ) {
                    set_query_var( 'webinarignition_page', 'csv_download' );
                    webinarignition_download_csv( $webinar_data, $webinar_id );
                } elseif ( isset( $input_get['register-now'] ) ) {
                    set_query_var( 'webinarignition_page', 'auto_register' );
                    webinarignition_display_auto_register_page( $webinar_data, $webinar_id );
                } elseif ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
                    $_wi_gb_main = wi_router_gb_try_main_webinar_passthrough(
                        $template,
                        $post,
                        $webinar_data,
                        $webinar_id,
                        $wi_webinar_page_id
                    );
                    if ( !empty( $_wi_gb_main['handled'] ) ) {
                        return (string) $_wi_gb_main['template'];
                    }
                    // Legacy mode on main slug: standalone HC registration.
                    set_query_var( 'webinarignition_page', 'registration' );
                    webinarignition_display_registration_page( $webinar_data, $webinar_id );
                } else {
                    set_query_var( 'webinarignition_page', 'registration' );
                    webinarignition_display_registration_page( $webinar_data, $webinar_id );
                }
            } else {
                // Dedicated registration / flow WP page (not the canonical webinar post slug).
                if ( function_exists( 'wi_live_over_is_closed_wp_page' ) && wi_live_over_is_closed_wp_page( (int) $post->ID, (int) $webinar_id ) && function_exists( 'wi_live_over_applies' ) && wi_live_over_applies( $webinar_data ) ) {
                    set_query_var( 'webinarignition_page', 'closed' );
                    return $template;
                }
                $_wi_side_pm = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( (int) $post->ID, (int) $webinar_id ) : 'legacy' );
                if ( ('gutenberg' === (string) $_wi_side_pm || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_side_pm )) && !(function_exists( 'wi_should_render_standalone_modern_room' ) && wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, (int) $post->ID )) ) {
                    return $template;
                }
                set_query_var( 'webinarignition_page', 'registration' );
                webinarignition_display_registration_page( $webinar_data, $webinar_id );
            }
            //end if
            $template = null;
            // avoid loading default template
        }
        //end if
        // GB native passthrough can leave theme $template set even when live join should use webinar-modern.php.
        if ( is_string( $template ) && '' !== $template && !empty( $lead_id ) && isset( $webinar_status ) && 'live' === $webinar_status && !empty( $wi_on_flow_page ) && function_exists( 'wi_should_render_standalone_modern_room' ) && wi_should_render_standalone_modern_room( $webinar_data, (int) $webinar_id, (int) $post->ID ) && function_exists( 'wi_router_funnel_handle_flow_page' ) ) {
            wi_router_funnel_handle_flow_page(
                $webinar_data,
                $webinar_id,
                $webinar_status,
                $input_get,
                $timeover,
                $lead
            );
            $template = null;
        }
        // Custom pages (post ID ≠ webinar main post): return $template unchanged so that
        // Blocksy renders the page with the [wi_webinar_block] shortcode (real webinar data).
        return $template;
    }

    add_filter(
        'webinarignition_template',
        'webinarignition_template_cb',
        10,
        2
    );
}
//end if
if ( !function_exists( 'webinarignition_display_preview_auto_thankyou_page' ) ) {
    function webinarignition_display_preview_auto_thankyou_page(  $webinar_data, $webinar_id  ) {
        if ( isset( $webinar_data->ty_cta_video_url ) && !empty( $webinar_data->ty_cta_video_url ) ) {
            wp_enqueue_style( 'webinarignition_video_css' );
            wp_enqueue_script( 'webinarignition_video_js' );
        }
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition';
        // Sanitize input values
        $webinar_id = intval( $webinar_id );
        // Sanitize as integer
        // Prepare and execute the query
        $data = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $webinar_id ), OBJECT );
        if ( $data && !empty( $data[0] ) ) {
            $data = $data[0];
            wi_render_thankyou( $webinar_id, true );
            webinarignition_wi_mark_standalone_full_html_emitted();
        } elseif ( is_object( $webinar_data ) && isset( $webinar_data->id ) && (int) $webinar_data->id === (int) $webinar_id ) {
            wi_render_thankyou( $webinar_id, true );
            webinarignition_wi_mark_standalone_full_html_emitted();
        }
    }

}
if ( !function_exists( 'webinarignition_display_console_page' ) ) {
    function webinarignition_display_console_page(  $webinar_data, $webinar_id  ) {
        show_admin_bar( false );
        $is_support = false;
        $is_host = false;
        $is_admin = false;
        $is_support_stuff_token = '';
        $support_stuff_token = '';
        $is_host_presenters_token = '';
        $host_presenters_token = '';
        if ( WebinarignitionManager::webinarignition_is_support_enabled( $webinar_data ) ) {
            $is_support_stuff_token = ( !empty( $_GET['_support_stuff_token'] ) ? sanitize_text_field( wp_unslash( $_GET['_support_stuff_token'] ) ) : '' );
            $support_stuff_token = ( !empty( $webinar_data->support_stuff_url ) ? $webinar_data->support_stuff_url : '' );
        }
        if ( WebinarignitionManager::webinarignition_is_support_enabled( $webinar_data, 'host' ) ) {
            $is_host_presenters_token = ( !empty( $_GET['_host_presenters_token'] ) ? sanitize_text_field( wp_unslash( $_GET['_host_presenters_token'] ) ) : '' );
            $host_presenters_token = ( !empty( $webinar_data->host_presenters_url ) ? $webinar_data->host_presenters_url : '' );
        }
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        if ( !is_user_logged_in() ) {
            if ( !empty( $is_support_stuff_token ) && $is_support_stuff_token === $support_stuff_token ) {
                include 'lp/console/register-support.php';
                webinarignition_wi_mark_standalone_full_html_emitted();
                return;
            }
            if ( !empty( $is_host_presenters_token ) && $is_host_presenters_token === $host_presenters_token ) {
                include 'lp/console/register-support.php';
                webinarignition_wi_mark_standalone_full_html_emitted();
                return;
            }
            if ( function_exists( 'nocache_headers' ) ) {
                nocache_headers();
            }
            $wi_console_login_url = wp_login_url( wi_console_get_requested_return_url() );
            auth_redirect( $wi_console_login_url );
            return;
        }
        $wi_console_flags = wi_console_resolve_access_flags( $webinar_data );
        $is_support = $wi_console_flags['is_support'];
        $is_host = $wi_console_flags['is_host'];
        $is_admin = $wi_console_flags['is_admin'];
        if ( $is_support || $is_host || $is_admin ) {
            $current_user = wp_get_current_user();
            include_once WEBINARIGNITION_PATH . 'UI/ui-core.php';
            include_once WEBINARIGNITION_PATH . 'UI/ui-com2.php';
            global $post;
            // Display Leads For This App
            global $wpdb;
            $ID = $webinar_data->id;
            // Get Leads
            if ( webinarignition_is_auto( $webinar_data ) ) {
                $table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
                $ID = intval( $ID );
                // Sanitize as integer
                // Prepare and execute the query
                $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d ORDER BY `created` ASC", $ID ), ARRAY_A );
                $totalLeads = count( $leads );
            } else {
                $table_db_name = $wpdb->prefix . 'webinarignition_leads';
                // Sanitize input values
                $ID = intval( $ID );
                // Ensure $ID is an integer
                // Prepare and execute the query
                $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d ORDER BY `created` ASC", $ID ), ARRAY_A );
                $totalLeads = count( $leads );
            }
            $attendingCount = count( array_filter( $leads, function ( $item ) {
                return isset( $item['lead_status'] ) && $item['lead_status'] === 'attending';
            } ) );
            $attendedCount = count( array_filter( $leads, function ( $item ) {
                return isset( $item['lead_status'] ) && $item['lead_status'] !== 'No' && !empty( $item['lead_status'] );
            } ) );
            // Evergreen instant: attended webhooks align with playback (`lead_status`), so many fresh leads read as
            // "not attended" until `wi_player_play`. Expose a separate funnel count for hosts (not a replay of `event`).
            $wi_evergreen_pending_first_play_count = 0;
            if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) && !empty( $leads ) && is_array( $leads ) ) {
                $wi_evergreen_pending_first_play_count = count( array_filter( $leads, function ( $item ) {
                    $instant = ( isset( $item['trk8'] ) ? strtolower( trim( (string) $item['trk8'] ) ) : '' );
                    if ( 'yes' !== $instant ) {
                        return false;
                    }
                    if ( !isset( $item['lead_status'] ) || null === $item['lead_status'] ) {
                        return true;
                    }
                    $ls = strtolower( trim( (string) $item['lead_status'] ) );
                    return '' === $ls || 'no' === $ls;
                } ) );
            }
            $purchasedCount = count( array_filter( $leads, function ( $item ) {
                return isset( $item['trk2'] ) && $item['trk2'] !== 'No' && $item['trk2'] == 'Yes';
            } ) );
            // Get Questions — must use same physical table as WebinarignitionQA / webinarignition_get_questions
            // (legacy installs: wp_webinarignition_questions; newer: wp_webinarignition_questions_new).
            if ( !class_exists( 'WebinarignitionQA' ) ) {
                require_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionQA.php';
            }
            $table_db_name = WebinarignitionQA::webinarignition_get_table();
            // Sanitize input values
            $ID = intval( $ID );
            // Ensure $ID is an integer
            // Prepare and execute the queries
            $questionsActive = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d AND `status` = %s", $ID, 'live' ), OBJECT_K );
            $questionsDone = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d AND `status` = %s ORDER BY ID DESC", $ID, 'done' ), OBJECT );
            if ( function_exists( 'wi_console_question_attendee_display_name' ) && !empty( $webinar_data ) ) {
                if ( is_array( $questionsActive ) ) {
                    foreach ( $questionsActive as $wi_q_row ) {
                        $wi_q_row->name = wi_console_question_attendee_display_name( $wi_q_row, $webinar_data );
                    }
                }
                if ( is_array( $questionsDone ) ) {
                    foreach ( $questionsDone as $wi_q_row ) {
                        $wi_q_row->name = wi_console_question_attendee_display_name( $wi_q_row, $webinar_data );
                    }
                }
            }
            $totalQuestionsActive = count( $questionsActive );
            $totalQuestionsDone = count( $questionsDone );
            $totalQuestions = $totalQuestionsActive + $totalQuestionsDone;
            // Get Total Orders
            $table_db_name = $wpdb->prefix . 'webinarignition_leads';
            // Sanitize input values
            $ID = intval( $ID );
            // Ensure $ID is an integer
            // Prepare and execute the query
            $orders = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d AND `trk2` = %s", $ID, 'Yes' ), ARRAY_A );
            $totalOrders = count( $orders );
            // Info ::
            $table_db_name = $wpdb->prefix . 'webinarignition';
            // Sanitize input values
            $ID = intval( $ID );
            // Ensure $ID is an integer
            // Prepare and execute the query
            $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `id` = %d", $ID ), OBJECT );
            // Path For Stuff
            $pluginName = 'webinarignition';
            $sitePath = WEBINARIGNITION_URL;
            include 'lp/console/index.php';
            webinarignition_wi_mark_standalone_full_html_emitted();
        } elseif ( !empty( $is_support_stuff_token ) && $is_support_stuff_token === $support_stuff_token ) {
            include 'lp/console/register-support.php';
            webinarignition_wi_mark_standalone_full_html_emitted();
        } elseif ( !empty( $is_host_presenters_token ) && $is_host_presenters_token === $host_presenters_token ) {
            include 'lp/console/register-support.php';
            webinarignition_wi_mark_standalone_full_html_emitted();
        } else {
            exit( esc_html__( 'You need to have the correct privileges to access this page.', 'webinar-ignition' ) );
        }
        //end if
    }

}
if ( !function_exists( 'webinarignition_display_closed_page' ) ) {
    function webinarignition_display_closed_page(  $webinar_data, $webinar_id  ) {
        $webinar_id = absint( $webinar_id );
        if ( $webinar_id > 0 && function_exists( 'wi_live_over_applies' ) && wi_live_over_applies( $webinar_data ) ) {
            if ( function_exists( 'wi_live_over_ensure_closed_wp_page' ) ) {
                wi_live_over_ensure_closed_wp_page( $webinar_id, $webinar_data );
                if ( class_exists( 'WebinarignitionManager' ) ) {
                    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
                }
            }
            if ( class_exists( 'WebinarignitionManager' ) ) {
                $page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $webinar_data, 'closed' );
                if ( $page_id > 0 ) {
                    $lid = ( function_exists( 'webinarignition_resolve_public_lid_for_urls' ) ? webinarignition_resolve_public_lid_for_urls( '' ) : (( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) : '' )) );
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                    wp_safe_redirect( add_query_arg( array(
                        'lid' => $lid,
                    ), get_permalink( (int) $page_id ) ) );
                    exit;
                }
            }
        }
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        include 'lp/closed.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
if ( !function_exists( 'webinarignition_display_unsubscribed_page' ) ) {
    function webinarignition_display_unsubscribed_page(  $webinar_data, $webinar_id  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        include 'lp/unsubscribed.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
if ( !function_exists( 'webinarignition_display_timeover_page' ) ) {
    function webinarignition_display_timeover_page(  $webinar_data, $webinar_id  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        include 'lp/timeover.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
if ( !function_exists( 'webinarignition_display_webinar_attending_page' ) ) {
    function webinarignition_display_webinar_attending_page(  $webinar_data, $webinar_id  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        include 'lp/single_lead_notice_page.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
// Auto Register From URL & Submit AR URL
if ( !function_exists( 'webinarignition_display_auto_register_page' ) ) {
    function webinarignition_display_auto_register_page(  $webinar_data, $webinar_id  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        $name = sanitize_text_field( filter_input( INPUT_GET, 'n' ) );
        $email = ( isset( $_GET['e'] ) ? sanitize_email( filter_input( INPUT_GET, 'e', FILTER_SANITIZE_EMAIL ) ) : '' );
        include_once 'lp/auto-register.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
if ( !function_exists( 'webinarignition_display_replay_page' ) ) {
    function webinarignition_display_replay_page(  $webinar_data, $webinar_id  ) {
        extract( (array) webinarignition_get_replay_templates_vars( $webinar_data ) );
        //phpcs:ignore
        set_query_var( 'webinarignition_modern_page', 'replay_page' );
        include 'lp/webinar-modern.php';
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
if ( !function_exists( 'wi_get_shortcode_background_color_style' ) ) {
    /**
     * Generate inline background color style for a webinar block.
     *
     * @param array $webinarignition_shortcode_params Shortcode parameters array.
     * @param int   $webinar_id Webinar post ID.
     * @return string Inline background color style or empty string.
     */
    function wi_get_shortcode_background_color_style(  $webinarignition_shortcode_params, $webinar_id  ) {
        if ( !empty( $webinarignition_shortcode_params[$webinar_id] ) && isset( $webinarignition_shortcode_params[$webinar_id]['background_color'] ) && stripos( $webinarignition_shortcode_params[$webinar_id]['background_color'], 'example' ) === false ) {
            $bg_color = esc_attr( trim( $webinarignition_shortcode_params[$webinar_id]['background_color'] ) );
            if ( !empty( $bg_color ) ) {
                return "background-color: {$bg_color};";
            }
        }
        // Return empty string if no valid color found.
        return '';
    }

}
if ( !function_exists( 'wi_get_shortcode_contrast_color_style' ) ) {
    /**
     * Generate inline contrast color (text color) style for a webinar block.
     *
     * @param array $webinarignition_shortcode_params Shortcode parameters array.
     * @param int   $webinar_id Webinar post ID.
     * @param bool  $only_color Optional. If true, return only the color code (e.g., #ff0000). Default false.
     * @return string Inline contrast color style or empty string.
     */
    function wi_get_shortcode_contrast_color_style(  $webinarignition_shortcode_params, $webinar_id, $only_color = false  ) {
        if ( !empty( $webinarignition_shortcode_params[$webinar_id] ) && isset( $webinarignition_shortcode_params[$webinar_id]['contrast_color'] ) && stripos( $webinarignition_shortcode_params[$webinar_id]['contrast_color'], 'example' ) === false ) {
            $contrast_color = esc_attr( trim( $webinarignition_shortcode_params[$webinar_id]['contrast_color'] ) );
            if ( !empty( $contrast_color ) ) {
                // Return based on $only_color flag.
                return ( $only_color ? $contrast_color : "color: {$contrast_color} !important;" );
            }
        }
        // Return empty string if no valid color found.
        return '';
    }

}
if ( !function_exists( 'wi_collect_page_markup_for_wi_color_scan' ) ) {
    /**
     * Flatten post content + block innerHTML for scanning WI shortcodes / block JSON.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    function wi_collect_page_markup_for_wi_color_scan(  $post_id  ) {
        $post_id = (int) $post_id;
        if ( $post_id <= 0 ) {
            return '';
        }
        $post = get_post( $post_id );
        if ( !$post || !is_string( $post->post_content ) ) {
            return '';
        }
        $out = $post->post_content;
        if ( function_exists( 'parse_blocks' ) && function_exists( 'has_blocks' ) && has_blocks( $post->post_content ) ) {
            $stack = parse_blocks( $post->post_content );
            while ( !empty( $stack ) ) {
                $b = array_pop( $stack );
                if ( !empty( $b['innerHTML'] ) && is_string( $b['innerHTML'] ) ) {
                    $out .= "\n" . $b['innerHTML'];
                }
                if ( !empty( $b['innerContent'] ) && is_array( $b['innerContent'] ) ) {
                    foreach ( $b['innerContent'] as $chunk ) {
                        if ( is_string( $chunk ) ) {
                            $out .= "\n" . $chunk;
                        }
                    }
                }
                if ( !empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
                    foreach ( $b['innerBlocks'] as $ib ) {
                        $stack[] = $ib;
                    }
                }
            }
        }
        return $out;
    }

}
if ( !function_exists( 'wi_sanitize_css_color_token' ) ) {
    /**
     * Allow only hex or rgb(a)/hsl(a) for inline CSS color.
     *
     * @param string $color Raw color string.
     * @return string Sanitized token or empty.
     */
    function wi_sanitize_css_color_token(  $color  ) {
        $color = trim( (string) $color );
        if ( '' === $color || 0 === stripos( $color, 'example' ) ) {
            return '';
        }
        if ( '#' === substr( $color, 0, 1 ) && function_exists( 'sanitize_hex_color' ) ) {
            $hex = sanitize_hex_color( $color );
            return ( is_string( $hex ) && '' !== $hex ? $hex : '' );
        }
        if ( preg_match( '/^(?:rgb|rgba|hsl|hsla)\\(\\s*[\\d.%\\s,]+\\s*\\)$/i', $color ) ) {
            return $color;
        }
        return '';
    }

}
if ( !function_exists( 'wi_extract_wi_webinar_block_text_color_from_markup' ) ) {
    /**
     * First text color from [wi_webinar_block] on the page: prefers block="reg*" (registration SC body text).
     * Matches classic shortcodes and JSON attrs saved by the block editor.
     *
     * @param string $markup Post content + innerHTML blob.
     * @return string Sanitized CSS color or empty.
     */
    function wi_extract_wi_webinar_block_text_color_from_markup(  $markup  ) {
        if ( !is_string( $markup ) || '' === $markup ) {
            return '';
        }
        $preferred = '';
        $fallback = '';
        if ( preg_match_all(
            '/\\[\\s*wi_webinar_block\\s+([^\\]]+)\\]/i',
            $markup,
            $matches,
            PREG_SET_ORDER
        ) ) {
            foreach ( $matches as $m ) {
                $inner = $m[1];
                $col = '';
                if ( preg_match( '/\\bcontent_color\\s*=\\s*([\'"])(.+?)\\1/', $inner, $cm ) ) {
                    $col = $cm[2];
                } elseif ( preg_match( '/\\bcontent_color\\s*=\\s*([^\\s\\]]+)/', $inner, $cm ) ) {
                    $col = $cm[1];
                } elseif ( preg_match( '/\\bcontrast_color\\s*=\\s*([\'"])(.+?)\\1/', $inner, $cm ) ) {
                    $col = $cm[2];
                } elseif ( preg_match( '/\\bcontrast_color\\s*=\\s*([^\\s\\]]+)/', $inner, $cm ) ) {
                    $col = $cm[1];
                }
                $col = wi_sanitize_css_color_token( $col );
                if ( '' === $col ) {
                    continue;
                }
                if ( preg_match( '/\\bblock\\s*=\\s*(["\'])?reg/i', $inner ) ) {
                    $preferred = $col;
                    break;
                }
                if ( '' === $fallback ) {
                    $fallback = $col;
                }
            }
        }
        $picked = ( '' !== $preferred ? $preferred : $fallback );
        if ( '' === $picked && preg_match( '/"content_color"\\s*:\\s*"([^"]+)"/', $markup, $jm ) ) {
            $picked = wi_sanitize_css_color_token( $jm[1] );
        }
        if ( '' === $picked && preg_match( '/"contrastColor"\\s*:\\s*"([^"]+)"/', $markup, $jm ) ) {
            $picked = wi_sanitize_css_color_token( $jm[1] );
        }
        if ( '' === $picked && preg_match( '/"contrast_color"\\s*:\\s*"([^"]+)"/', $markup, $jm ) ) {
            $picked = wi_sanitize_css_color_token( $jm[1] );
        }
        return ( is_string( $picked ) ? $picked : '' );
    }

}
if ( !function_exists( 'wi_resolve_footer_text_color_for_current_page' ) ) {
    /**
     * Footer foreground: match registration [wi_webinar_block] text color on the same page when set.
     *
     * @param string $option_fallback Value from webinarignition_footer_text_color option.
     * @return string Sanitized color for inline style.
     */
    function wi_resolve_footer_text_color_for_current_page(  $option_fallback  ) {
        $option_fallback = ( is_string( $option_fallback ) ? trim( $option_fallback ) : '' );
        if ( is_admin() && !wp_doing_ajax() ) {
            $san = wi_sanitize_css_color_token( $option_fallback );
            return ( '' !== $san ? $san : '#3f3f3f' );
        }
        $post_id = 0;
        if ( is_singular() ) {
            $post_id = (int) get_queried_object_id();
        } elseif ( isset( $GLOBALS['post']->ID ) ) {
            $post_id = (int) $GLOBALS['post']->ID;
        }
        if ( $post_id <= 0 || !function_exists( 'wi_collect_page_markup_for_wi_color_scan' ) || !function_exists( 'wi_extract_wi_webinar_block_text_color_from_markup' ) ) {
            $san = wi_sanitize_css_color_token( $option_fallback );
            return ( '' !== $san ? $san : '#3f3f3f' );
        }
        $blob = wi_collect_page_markup_for_wi_color_scan( $post_id );
        $from = wi_extract_wi_webinar_block_text_color_from_markup( $blob );
        if ( '' !== $from ) {
            return $from;
        }
        $san = wi_sanitize_css_color_token( $option_fallback );
        return ( '' !== $san ? $san : '#3f3f3f' );
    }

}
if ( !function_exists( 'wi_resolve_page_id_for_wi_page_mode_meta' ) ) {
    /**
     * Post ID to read _wi_page_mode from (preview revisions often lack copied meta — use parent).
     *
     * @param int $post_id Preferred ID (e.g. global $post->ID); 0 uses queried object on singular.
     * @return int
     */
    function wi_resolve_page_id_for_wi_page_mode_meta(  $post_id = 0  ) {
        $id = (int) $post_id;
        if ( $id <= 0 && is_singular() ) {
            $id = (int) get_queried_object_id();
        }
        if ( $id <= 0 && isset( $GLOBALS['post']->ID ) ) {
            $id = (int) $GLOBALS['post']->ID;
        }
        if ( $id <= 0 ) {
            return 0;
        }
        if ( '' !== (string) get_post_meta( $id, '_wi_page_mode', true ) ) {
            return $id;
        }
        $parent = (int) wp_get_post_parent_id( $id );
        return ( $parent > 0 ? $parent : $id );
    }

}
/**
 * Add inline color style to <a> elements in given HTML if they exist.
 *
 * @param string $html  The HTML content (e.g., $webinar_data->lp_optin_terms_and_conditions).
 * @param string $color The color code to apply (e.g., "#FFF" or "red").
 * @return string Modified HTML with inline color style added to <a> tags (if any).
 */
if ( !function_exists( 'wi_add_color_style_to_a_tag' ) ) {
    function wi_add_color_style_to_a_tag(  $html, $color  ) {
        // Ensure we have valid HTML
        if ( empty( $html ) || empty( $color ) ) {
            return ( is_string( $html ) ? $html : '' );
        }
        // Check if HTML contains <a> tag
        if ( strpos( $html, '<a' ) === false ) {
            return $html;
            // No <a> tag, return as is
        }
        // Add style if <a> tag has no existing style
        $html = preg_replace_callback( '/<a\\b(?![^>]*\\bstyle=)([^>]*)>/i', function ( $matches ) use($color) {
            return '<a style="color: ' . esc_attr( $color ) . ' !important;" ' . $matches[1] . '>';
        }, $html );
        // If <a> already has a style, append color property
        $html = preg_replace( '/<a\\b([^>]*)style=["\']([^"\']*)["\']([^>]*)>/i', '<a\\1style="\\2 color: ' . esc_attr( $color ) . ' !important;"\\3>', $html );
        return $html;
    }

}
if ( !function_exists( 'webinarignition_display_countdown_page' ) ) {
    function webinarignition_display_countdown_page(  $webinar_data, $webinar_id  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return;
        }
        $lead_override = '';
        if ( isset( $_GET['lid'] ) ) {
            $lead_override = sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) );
        }
        $redirect = webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_override );
        if ( '' !== $redirect && isset( $_SERVER['REQUEST_URI'] ) ) {
            $_wi_req_url = home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) );
            if ( untrailingslashit( (string) $_wi_req_url ) !== untrailingslashit( (string) $redirect ) ) {
                wp_safe_redirect( $redirect );
                exit;
            }
        } elseif ( '' !== $redirect ) {
            wp_safe_redirect( $redirect );
            exit;
        }
        $fallback = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
        if ( '' !== (string) $fallback ) {
            wp_safe_redirect( $fallback );
            exit;
        }
    }

}
if ( !function_exists( 'webinarignition_display_webinar_page' ) ) {
    function webinarignition_display_webinar_page(  $webinar_data, $webinar_id  ) {
        $full_path = get_site_url();
        /**
         * @var $input_get
         * @var $webinar_id
         * @var $webinarId
         * @var $is_preview
         * @var $leadId
         * @var $lead
         * @var $leadinfo
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         * @var $webinar_status string ( live | countdown | replay | closed )
         */
        extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        global $wpdb;
        if ( webinarignition_is_auto( $webinar_data ) ) {
            $individual_offset = 0;
        }
        $webinar_page_template = WebinarignitionManager::webinarignition_get_webinar_page_template( $webinar_data );
        include "lp/webinar-{$webinar_page_template}.php";
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
//end if
if ( !function_exists( 'webinarignition_display_registration_page' ) ) {
    function webinarignition_display_registration_page(  $webinar_data, $webinarId  ) {
        // Only resume an EXISTING session — never start a fresh one for anonymous
        // visitors. PHP's session_start() emits no-store / no-cache headers and a
        // PHPSESSID cookie, which would make every registration view uncacheable.
        // The latecomer flow (webinarignition_too_late_lockout) sets the session +
        // cookie before redirecting here, so returning latecomers still resume it;
        // plain first-time visitors get a fully cacheable invariant page.
        if ( PHP_SESSION_NONE === session_status() && !empty( $_COOKIE[session_name()] ) ) {
            session_start();
        }
        if ( isset( $_SESSION['latecomer'] ) && !empty( $_SESSION['latecomer'] ) && $_SESSION['latecomer'] == true ) {
            $webinar_data->latecomer = true;
        }
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        $input_get = array(
            'email' => ( isset( $_POST['email'] ) ? sanitize_email( filter_input( INPUT_GET, 'email', FILTER_SANITIZE_EMAIL ) ) : '' ),
            'lid'   => sanitize_text_field( filter_input( INPUT_GET, 'lid' ) ),
        );
        $template_number = '01';
        $registration_templates = array(
            'lp' => '01',
            'ss' => '02',
            'cp' => '03',
        );
        if ( !empty( $webinar_data->fe_template ) && in_array( $webinar_data->fe_template, array_keys( $registration_templates ), true ) ) {
            $template_number = $registration_templates[$webinar_data->fe_template];
        }
        $isSigningUpWithFB = false;
        $fbUserData = array();
        if ( !empty( $webinar_data->fb_id ) && !empty( $webinar_data->fb_secret ) ) {
            include_once 'lp/fbaccess.php';
            /**
             * @var $user_info
             */
            $isSigningUpWithFB = true;
            $fbUserData['name'] = $user_info['name'];
            $fbUserData['email'] = $user_info['email'];
        } else {
            $user_info = array();
        }
        wi_render_registration( get_defined_vars(), $webinarId, $template_number );
        webinarignition_wi_mark_standalone_full_html_emitted();
    }

}
//end if
if ( !function_exists( 'wi_webinar_live_video_controls_blocked' ) ) {
    /**
     * Whether live video player controls are blocked (Admin: Video Controls = disabled).
     *
     * @param object $webinar_data Webinar settings.
     * @param bool   $is_preview   Preview page bypasses block.
     * @return bool
     */
    function wi_webinar_live_video_controls_blocked(  $webinar_data, $is_preview = false  ) {
        if ( $is_preview ) {
            return false;
        }
        if ( !is_object( $webinar_data ) ) {
            return false;
        }
        return !empty( $webinar_data->webinar_live_overlay ) && wp_validate_boolean( $webinar_data->webinar_live_overlay );
    }

}
if ( !function_exists( 'wi_webinar_uses_embedded_live_vidbox' ) ) {
    /**
     * Live room uses embedded iframe video (incl. multilingual embed streams).
     *
     * @param object $webinar_data Webinar settings.
     * @return bool
     */
    function wi_webinar_uses_embedded_live_vidbox(  $webinar_data  ) {
        if ( !is_object( $webinar_data ) ) {
            return false;
        }
        if ( function_exists( 'wi_get_embed_language_streams' ) ) {
            $streams = wi_get_embed_language_streams( $webinar_data );
            if ( !empty( $streams ) ) {
                return true;
            }
        }
        $src = ( isset( $webinar_data->webinar_live_video ) ? (string) $webinar_data->webinar_live_video : '' );
        if ( '' === $src && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) {
            $src = ( isset( $webinar_data->webinar_iframe_source ) ? (string) $webinar_data->webinar_iframe_source : '' );
        }
        if ( '' !== $src && (false !== stripos( $src, '<iframe' ) || false !== stripos( $src, 'wi-embed-lang' )) ) {
            return true;
        }
        $replay = ( isset( $webinar_data->replay_video ) ? (string) $webinar_data->replay_video : '' );
        if ( '' !== $replay && (false !== stripos( $replay, '<iframe' ) || false !== stripos( $replay, 'wi-embed-lang' )) ) {
            return true;
        }
        return false;
    }

}
if ( !function_exists( 'wi_get_webinar_vidbox_css_classes' ) ) {
    /**
     * CSS classes for #vidBox (100ms vs embedded iframe vs videojs).
     *
     * @param object $webinar_data Webinar settings.
     * @return string Space-separated class names.
     */
    function wi_get_webinar_vidbox_css_classes(  $webinar_data  ) {
        $classes = array();
        if ( function_exists( 'webinarignition_should_use_videojs' ) && webinarignition_should_use_videojs( $webinar_data ) ) {
            $classes[] = 'vidBoxjs';
        }
        $embedded = function_exists( 'wi_webinar_uses_embedded_live_vidbox' ) && wi_webinar_uses_embedded_live_vidbox( $webinar_data );
        if ( $embedded ) {
            $classes[] = 'wi-embedded-vidbox';
        } elseif ( function_exists( 'wi_webinar_uses_100ms_video_integration' ) && wi_webinar_uses_100ms_video_integration( $webinar_data ) ) {
            $classes[] = 'wi-100ms-vidbox';
        }
        return implode( ' ', $classes );
    }

}
if ( !function_exists( 'wi_ty_request_is_on_live_join_url' ) ) {
    /**
     * True when the current request already matches the canonical live-join URL (avoid redirect loop).
     *
     * @param object $webinar_data Campaign row.
     * @param string $lead_id      Lead hash.
     * @param string $candidate_url Optional prebuilt join URL.
     * @return bool
     */
    function wi_ty_request_is_on_live_join_url(  $webinar_data, $lead_id, $candidate_url = ''  ) {
        if ( !function_exists( 'wi_request_live_webinar_query_flags_active' ) || !wi_request_live_webinar_query_flags_active() ) {
            return false;
        }
        $lead_id = trim( sanitize_text_field( (string) $lead_id ) );
        if ( '' === $lead_id || !isset( $_SERVER['REQUEST_URI'] ) ) {
            return false;
        }
        $expected = ( '' !== (string) $candidate_url ? (string) $candidate_url : (( function_exists( 'wi_ty_build_live_join_url' ) ? wi_ty_build_live_join_url( $webinar_data, $lead_id ) : '' )) );
        if ( '' === $expected ) {
            return false;
        }
        $current = untrailingslashit( home_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) );
        $expected = untrailingslashit( $expected );
        if ( $current === $expected ) {
            return true;
        }
        $cur_parts = wp_parse_url( $current );
        $exp_parts = wp_parse_url( $expected );
        if ( empty( $cur_parts['path'] ) || empty( $exp_parts['path'] ) ) {
            return false;
        }
        if ( untrailingslashit( (string) $cur_parts['path'] ) !== untrailingslashit( (string) $exp_parts['path'] ) ) {
            return false;
        }
        parse_str( (string) ($cur_parts['query'] ?? ''), $cur_q );
        parse_str( (string) ($exp_parts['query'] ?? ''), $exp_q );
        foreach ( array('live', 'webinar', 'lid') as $key ) {
            if ( !isset( $cur_q[$key], $exp_q[$key] ) || (string) $cur_q[$key] !== (string) $exp_q[$key] ) {
                return false;
            }
        }
        return true;
    }

}
if ( !function_exists( 'wi_ty_build_live_join_url' ) ) {
    /**
     * Canonical "join live" URL for TY countdown / early-live redirect (matches ty-countdown.php).
     *
     * @param object $webinar_data Row from webinarignition table.
     * @param string $lead_id      Lead id / hash from URL.
     * @param string $watch_type    live|replay.
     * @return string URL or empty string.
     */
    function wi_ty_build_live_join_url(  $webinar_data, $lead_id, $watch_type = 'live'  ) {
        if ( !is_object( $webinar_data ) ) {
            return '';
        }
        $lead_id = trim( sanitize_text_field( (string) $lead_id ) );
        if ( '' === $lead_id || !class_exists( 'WebinarignitionManager' ) ) {
            return '';
        }
        if ( isset( $webinar_data->ty_webinar_url ) && 'custom' === (string) $webinar_data->ty_webinar_url && !empty( $webinar_data->ty_werbinar_custom_url ) ) {
            return esc_url_raw( (string) $webinar_data->ty_werbinar_custom_url );
        }
        $room = ( function_exists( 'wi_resolve_webinar_room_base_url' ) ? wi_resolve_webinar_room_base_url( $webinar_data ) : WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' ) );
        if ( empty( $room ) ) {
            return '';
        }
        $watch_type = ( in_array( (string) $watch_type, array('live', 'replay'), true ) ? (string) $watch_type : 'live' );
        if ( 'replay' === $watch_type ) {
            $room = add_query_arg( array(
                'replay'  => '',
                'webinar' => '',
                'lid'     => $lead_id,
            ), $room );
        } else {
            $room = add_query_arg( array(
                'live'       => '1',
                'webinar'    => '1',
                'lid'        => $lead_id,
                'watch_type' => 'live',
            ), $room );
        }
        if ( WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && !empty( $webinar_data->paid_code ) ) {
            $room = add_query_arg( md5( (string) $webinar_data->paid_code ), '', $room );
        }
        return $room;
    }

}
if ( !function_exists( 'webinarignition_display_thank_you_page' ) ) {
    /**
     * Render thank-you (standalone shell) or hand off to the theme when native GB content exists.
     *
     * @param object $webinar_data Webinar data.
     * @param int    $webinarId    Campaign id.
     * @return bool True when the active theme should render the TY page (native); false after standalone output.
     */
    function webinarignition_display_thank_you_page(  $webinar_data, $webinarId  ) {
        global $wpdb;
        $instantTest = '';
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        $full_path = get_site_url();
        $leadId = ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $_wi_ty_lid_norm = trim( rawurldecode( (string) $leadId ) );
        $_wi_ty_has_real_lid = '' !== $_wi_ty_lid_norm && 0 !== strcasecmp( $_wi_ty_lid_norm, '[lead_id]' );
        // Editors/admins: placeholder preview stays a preview shell; real lid must render participant context.
        $_wi_ty_preview = isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) );
        if ( class_exists( 'WebinarignitionManager' ) && !$_wi_ty_has_real_lid && ($_wi_ty_preview || WebinarignitionManager::webinarignition_url_is_preview_page()) ) {
            set_query_var( 'webinarignition_page', 'preview_auto_thankyou' );
            if ( function_exists( 'wi_ty_native_try_handoff_to_theme' ) && wi_ty_native_try_handoff_to_theme( (int) $webinarId, $webinar_data ) ) {
                return true;
            }
            wi_render_thankyou( $webinarId, true );
            webinarignition_wi_mark_standalone_full_html_emitted();
            return false;
        }
        if ( function_exists( 'wi_ty_redirect_to_admin_custom_thankyou_if_needed' ) ) {
            wi_ty_redirect_to_admin_custom_thankyou_if_needed( $webinar_data, (int) $webinarId );
        }
        if ( function_exists( 'wi_ty_should_render_native_gb_page' ) && wi_ty_should_render_native_gb_page( (int) $webinarId, $webinar_data ) ) {
            if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
                wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $webinarId );
            }
        }
        $is_lead_protected = wi_is_lead_id_protected();
        $db_table_name = $wpdb->prefix . 'webinarignition';
        $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$db_table_name} WHERE id = %d", $webinarId ), OBJECT );
        // Resolve TY lead: prefer ?lid= (when not a merge placeholder); else ?email / ?mail / ?e (DOI / ESP).
        if ( '' !== $_wi_ty_lid_norm && 0 === strcasecmp( $_wi_ty_lid_norm, '[lead_id]' ) ) {
            $leadId = '';
        }
        $email = null;
        if ( !empty( $_GET['email'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['email'] ) );
        } elseif ( !empty( $_GET['mail'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['mail'] ) );
        } elseif ( !empty( $_GET['e'] ) ) {
            $email = sanitize_email( wp_unslash( $_GET['e'] ) );
        }
        if ( '' === trim( (string) $leadId ) && $email && function_exists( 'webinarignition_live_get_lead_by_email' ) ) {
            $getLiveIDByEmail = webinarignition_live_get_lead_by_email( $webinarId, $email, $is_lead_protected );
            $leadId = ( isset( $getLiveIDByEmail->ID ) ? $getLiveIDByEmail->ID : '' );
        }
        // Thank you page requires a resolvable lead id; do not fall back to cookie.
        if ( empty( $leadId ) || trim( (string) $leadId ) === '' ) {
            if ( function_exists( 'wi_ty_redirect_confirmed_or_registration' ) ) {
                wi_ty_redirect_confirmed_or_registration( $webinar_data, '' );
            }
            if ( !(function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request()) ) {
                $_wi_reg_url = ( function_exists( 'wi_url_registration' ) ? wi_url_registration( $webinar_data ) : $webinar_data->webinar_permalink );
                if ( '' !== (string) $_wi_reg_url && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                    wi_ty_safe_redirect_if_different( $_wi_reg_url );
                }
            }
        }
        $isAuto = webinarignition_is_auto( $webinar_data );
        if ( !empty( $leadId ) && !empty( $webinarId ) ) {
            $lead = webinarignition_get_lead_info( $leadId, $webinar_data );
            if ( empty( $lead ) ) {
                if ( function_exists( 'wi_ty_redirect_confirmed_or_registration' ) ) {
                    wi_ty_redirect_confirmed_or_registration( $webinar_data, $leadId );
                }
                if ( !(function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request()) ) {
                    wp_safe_redirect( $webinar_data->webinar_permalink );
                    exit;
                }
            }
            if ( !empty( $email ) ) {
                $_wi_ty_redirect = ( function_exists( 'wi_url_thankyou_confirmed' ) ? wi_url_thankyou_confirmed( $webinar_data, $leadId ) : webinarignition_get_thankyou_confirmed_url( $webinar_data, $leadId ) );
                if ( '' !== (string) $_wi_ty_redirect && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                    wi_ty_safe_redirect_if_different( $_wi_ty_redirect );
                }
            }
        }
        //end if
        if ( $isAuto ) {
            $autoDate_format = webinarignition_display_date( $webinar_data, $lead );
            $autoTime = webinarignition_display_time( $webinar_data, $lead );
            // instant test // todo what is instant test?
            if ( 'yes' === $lead->trk8 ) {
                $instantTest = "style='display:none;'";
            }
            // Instant evergreen: TY is a fallback surface — send attendee to live room (not preview).
            if ( 'yes' === (string) $lead->trk8 && empty( $email ) && !WebinarignitionManager::webinarignition_url_is_preview_page() && !(isset( $_GET['preview'] ) && wp_validate_boolean( wp_unslash( $_GET['preview'] ) )) && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
                $_wi_instant_room = ( function_exists( 'wi_url_live_join' ) ? wi_url_live_join( $webinar_data, $leadId, 'live' ) : wi_ty_build_live_join_url( $webinar_data, $leadId, 'live' ) );
                if ( '' !== $_wi_instant_room ) {
                    $_wi_instant_skip = function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active();
                    if ( !$_wi_instant_skip && function_exists( 'wi_ty_request_is_on_live_join_url' ) ) {
                        $_wi_instant_skip = wi_ty_request_is_on_live_join_url( $webinar_data, (string) $leadId, $_wi_instant_room );
                    }
                    if ( isset( $webinar_data->webinar_switch ) && 'countdown' === (string) $webinar_data->webinar_switch ) {
                        $_wi_instant_skip = true;
                    }
                    if ( !$_wi_instant_skip && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                        wi_ty_safe_redirect_if_different( $_wi_instant_room );
                    }
                }
            }
            // For Month Icon
            $liveEventMonth = webinarignition_event_month( $webinar_data, $lead );
            $liveEventDateDigit = webinarignition_event_day( $webinar_data, $lead );
        }
        // One-time webinars: Master Switch "Live" — send confirmed mail-link hits straight into the room
        // instead of rendering the TY shell first. Saves a page load at scale (many attendees clicking
        // the reminder link once the host already went live). wi_ty_safe_redirect_if_different() below
        // guards against redirect loops, so this is safe for both fresh landings and confirmed/thankyou hits.
        if ( !$isAuto && isset( $webinar_data->webinar_switch ) && 'live' === (string) $webinar_data->webinar_switch && empty( $email ) ) {
            $room = ( function_exists( 'wi_url_live_join' ) ? wi_url_live_join( $webinar_data, $leadId, 'live' ) : wi_ty_build_live_join_url( $webinar_data, $leadId, 'live' ) );
            if ( '' !== $room ) {
                $_wi_ty_skip_room = function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active();
                if ( !$_wi_ty_skip_room && function_exists( 'wi_ty_request_is_on_live_join_url' ) ) {
                    $_wi_ty_skip_room = wi_ty_request_is_on_live_join_url( $webinar_data, (string) $leadId, $room );
                }
                if ( !$_wi_ty_skip_room && function_exists( 'wi_ty_current_request_url' ) ) {
                    $_wi_ty_req = wi_ty_current_request_url();
                    if ( untrailingslashit( (string) $room ) === $_wi_ty_req ) {
                        $_wi_ty_skip_room = true;
                    }
                }
                if ( !$_wi_ty_skip_room && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                    wi_ty_safe_redirect_if_different( $room );
                }
                if ( $_wi_ty_skip_room && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() ) {
                    set_query_var( 'webinarignition_page', 'webinar' );
                    return true;
                }
            }
        }
        if ( function_exists( 'wi_ty_native_try_handoff_to_theme' ) && wi_ty_native_try_handoff_to_theme( (int) $webinarId, $webinar_data ) ) {
            return true;
        }
        if ( function_exists( 'wi_ty_should_render_native_gb_page' ) && wi_ty_should_render_native_gb_page( (int) $webinarId, $webinar_data ) ) {
            if ( function_exists( 'wi_ty_redirect_to_canonical_page_if_needed' ) ) {
                wi_ty_redirect_to_canonical_page_if_needed( $webinar_data, $webinarId );
            }
            if ( function_exists( 'wi_ty_native_try_handoff_to_theme' ) && wi_ty_native_try_handoff_to_theme( (int) $webinarId, $webinar_data ) ) {
                return true;
            }
            if ( function_exists( 'wi_mark_lead_confirmed_once' ) ) {
                wi_mark_lead_confirmed_once( $webinar_data );
            }
            return true;
        }
        if ( wi_render_thankyou( $webinarId ) ) {
            webinarignition_wi_mark_standalone_full_html_emitted();
        }
        return false;
    }

}
// --------------------------------------------------------------------------------
// region Enqueue scripts
// --------------------------------------------------------------------------------
add_action( 'wp_enqueue_scripts', 'webinarignition_register_frontend_scripts', 10 );
if ( !function_exists( 'webinarignition_register_frontend_scripts' ) ) {
    function webinarignition_register_frontend_scripts() {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        // Register styles
        wp_register_style(
            'webinarignition_webinar_new',
            $assets . 'css/webinar-new.css',
            array(),
            wi_asset_version( 'inc/lp/css/webinar-new.css' )
        );
        wp_register_style(
            'webinarignition_webinar_modern',
            $assets . 'css/webinar-modern.css',
            array(),
            wi_asset_version( 'inc/lp/css/webinar-modern.css' )
        );
        wp_register_style(
            'webinarignition_webinar_shared',
            $assets . 'css/webinar-shared.css',
            array(),
            wi_asset_version( 'inc/lp/css/webinar-shared.css' )
        );
        wp_register_style(
            'webinarignition_head_style',
            $assets . 'css/head-style.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_video_css',
            $assets . 'video-js-8.23.9/video-js.min.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_normalize',
            $assets . 'css/normalize.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_bootstrap',
            $assets . 'css/bootstrap.min.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_foundation',
            $assets . 'css/foundation.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_font-awesome',
            $assets . 'css/font-awesome.min.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_main',
            $assets . 'css/main.css',
            array(),
            wi_asset_version( 'inc/lp/css/main.css' )
        );
        wp_register_style(
            'webinarignition_main_template',
            $assets . 'css/main-template.css',
            array(),
            wi_asset_version( 'inc/lp/css/main-template.css' )
        );
        wp_register_style(
            'webinarignition_cp',
            $assets . 'css/cp.css',
            array(),
            wi_asset_version( 'inc/lp/css/cp.css' )
        );
        wp_register_style(
            'webinarignition_ss',
            $assets . 'css/ss.css',
            array(),
            wi_asset_version( 'inc/lp/css/ss.css' )
        );
        wp_register_style(
            'webinarignition_cpres_ty',
            $assets . 'css/cpres_ty.css',
            array(),
            wi_asset_version( 'inc/lp/css/cpres_ty.css' )
        );
        wp_register_style(
            'webinarignition_intlTelInput',
            $assets . 'js-libs/css/intlTelInput.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_css_utils',
            $assets . 'css/utils.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_cdres',
            $assets . 'css/cdres.css',
            array(),
            wi_asset_version( 'inc/lp/css/cdres.css' )
        );
        wp_register_style(
            'webinarignition_countdown',
            $assets . 'css/countdown.css',
            array(),
            wi_asset_version( 'inc/lp/css/countdown.css' )
        );
        wp_register_style(
            'webinarignition_countdown_ty',
            $assets . 'css/countdown-ty.css',
            array('webinarignition_countdown'),
            wi_asset_version( 'inc/lp/css/countdown-ty.css' )
        );
        wp_register_style(
            'webinarignition_ty_gutenberg',
            $assets . 'css/ty-gutenberg.css',
            array('webinarignition_countdown_ty', 'webinarignition_cpres_ty', 'webinarignition_webinar_modern'),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_ty_countdown_grid',
            $assets . 'css/ty-countdown-grid.css',
            array('webinarignition_ty_gutenberg'),
            WEBINARIGNITION_VERSION
        );
        wp_register_style(
            'webinarignition_countdown_ty_inline',
            false,
            array('webinarignition_countdown_ty'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_style(
            'webinarignition_countdown_replay',
            $assets . 'css/countdown-replay.css',
            array(),
            wi_asset_version( 'inc/lp/css/countdown-replay.css' )
        );
        wp_register_style(
            'webinarignition_auto_register_css',
            $assets . 'css/auto_register_css.css',
            array(),
            wi_asset_version( 'inc/lp/css/auto_register_css.css' )
        );
        wp_register_style(
            'webinarignition_webinar',
            $assets . 'css/webinar.css',
            array(),
            wi_asset_version( 'inc/lp/css/webinar.css' )
        );
        wp_register_style(
            'webinarignition_head_style_after',
            $assets . 'css/head-style-after.css',
            array(),
            WEBINARIGNITION_VERSION
        );
        // Get sanitized color values (fall back to defaults if needed)
        $brand_color = sanitize_hex_color( get_option( 'webinarignition_brand_color', '#ffffff' ) );
        $contrast_color = sanitize_hex_color( get_option( 'webinarignition_brand_contrast_color', '#3f3f3f' ) );
        // Output CSS variables inline
        $custom_css = ":root {\n\t\t\t\t\t--wi-brand-color: {$brand_color};\n\t\t\t\t\t--wi-brand-contrast-color: {$contrast_color};\n\t\t}";
        wp_add_inline_style( 'webinarignition_webinar_modern', $custom_css );
        // #A251 — Modal styles for AR test (`?artest=1`) and other wi_mdl_* modals on modern/GB reg pages.
        // utils.css (which carries these rules) is only enqueued on the legacy Bootstrap LP shell. On modern
        // pages the modal HTML is injected but renders position:static (off-screen below content) without these.
        $wi_modal_css = '.wi_mdl_ovl{position:fixed!important;z-index:9999!important;top:0!important;left:0!important;width:100%!important;height:100%!important;background:rgba(0,0,0,0.85)!important;text-align:center}' . '.wi_mdl_box{width:60%;min-width:400px;margin:10% auto 0;position:relative;display:inline-block;background:#FFF;border:1px solid #FFF;border-radius:5px;box-shadow:0 0 10px #000;text-align:left}' . '.wi_mdl_head{padding:20px;background:#EEE;font-size:16px;font-weight:bold}' . '.wi_mdl_body{background:#FFF;border-top:1px solid #DDD;border-bottom:1px solid #DDD}' . '.wi_mdl_foot{padding:20px;text-align:right;background:#EEE}' . '.wi_mdl_btn_auto{display:inline-block;padding:5px 10px;background:#FFF;background-image:linear-gradient(0deg,hsla(0,0%,95%,1),hsla(0,0%,100%,1));font-size:16px;font-weight:bold;text-align:center;border:1px solid #AAA;border-radius:3px;cursor:pointer;box-shadow:0 0 5px rgba(0,0,0,0.1);margin-left:16px;color:#333}' . '.wi_mdl_btn_auto:hover,.wi_mdl_btn_auto:focus{color:#333}' . '.wi_hidden{display:none!important}' . '.wi_frame{display:block!important;margin:0;border:none;width:100%;height:100%;min-height:290px}';
        wp_add_inline_style( 'webinarignition_webinar_modern', $wi_modal_css );
        // Register head scripts
        wp_register_script(
            'webinarignition_linkedin_js',
            '//platform.linkedin.com/in.js',
            array(),
            WEBINARIGNITION_VERSION,
            false
        );
        wp_register_script(
            'webinarignition_video_js',
            $assets . 'video-js-8.23.9/video-js.min.js',
            array(),
            WEBINARIGNITION_VERSION,
            false
        );
        wp_enqueue_script( 'moment' );
        wp_register_script(
            'webinarignition_js_utils',
            $assets . 'js/utils.js',
            array('moment'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_cookie_js',
            $assets . 'js/cookie.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            false
        );
        if ( !wp_script_is( 'webinarignition_webinar_data_after_js', 'registered' ) ) {
            wp_register_script(
                'webinarignition_webinar_data_after_js',
                $assets . 'js/webinar-data-after.js',
                array('jquery'),
                WEBINARIGNITION_VERSION,
                false
            );
        }
        wp_register_script(
            'webinarignition_js_countdown',
            $assets . 'js/countdown.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            false
        );
        wp_register_script(
            'webinarignition_polling_js',
            $assets . 'js/polling.js',
            array('jquery', 'webinarignition_cookie_js'),
            WEBINARIGNITION_VERSION,
            false
        );
        // Register footer scripts
        wp_register_script(
            'webinarignition_after_head_js',
            $assets . 'js/after-head.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            true
        );
        // Register footer scripts
        wp_register_script(
            'webinarignition_before_footer_js',
            $assets . 'js/before-footer.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_stripe_js',
            'https://js.stripe.com/v2/',
            array(),
            WEBINARIGNITION_VERSION,
            true
        );
        $webinar_id = absint( get_query_var( 'webinar_id' ) );
        $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
        $lead_id = ( !empty( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
        $video_live_time = '';
        $lead = null;
        if ( !empty( $lead_id ) && !empty( $webinar_data ) ) {
            if ( function_exists( 'wi_resolve_participant_lead' ) ) {
                $lead = wi_resolve_participant_lead( $lead_id, $webinar_data, true );
            } else {
                $lead = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
                if ( is_object( $lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                    $lead = wi_hydrate_lead_row_for_display( $lead, $webinar_data );
                }
            }
        }
        if ( isset( $webinar_data->webinar_date ) && $webinar_data && webinarignition_is_auto( $webinar_data ) && !empty( $lead->date_picked_and_live ) ) {
            $video_live_time = $lead->date_picked_and_live;
        } elseif ( $webinar_data && class_exists( 'WiEventSchedule' ) ) {
            $wi_dt_vlt = WiEventSchedule::from_campaign_live( $webinar_data );
            if ( $wi_dt_vlt ) {
                $wi_iana_vlt = WiEventSchedule::normalize_tz( ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) );
                $video_live_time = $wi_dt_vlt->setTimezone( new DateTimeZone($wi_iana_vlt) )->format( 'm-d-Y H:i' );
            }
        } elseif ( $webinar_data && !empty( $webinar_data->webinar_date ) && !empty( $webinar_data->webinar_start_time ) ) {
            $video_live_time = $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time;
        }
        wp_localize_script( 'webinarignition_before_footer_js', 'bFwebinarData', array(
            'ajaxurl'         => admin_url( 'admin-ajax.php' ),
            'webinar_id'      => ( !empty( $webinar_id ) ? $webinar_id : get_query_var( 'webinar_id' ) ),
            'ajax_nonce'      => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            'lead_name'       => ( is_object( $lead ) && function_exists( 'wi_lead_regform_display_name' ) && !empty( $webinar_data ) ? wi_lead_regform_display_name( $lead, $webinar_data ) : (( is_object( $lead ) && !empty( $lead->name ) ? $lead->name : '' )) ),
            'lead_email'      => ( is_object( $lead ) && function_exists( 'wi_lead_resolve_email' ) && !empty( $webinar_data ) ? wi_lead_resolve_email( $lead, $webinar_data ) : (( is_object( $lead ) && !empty( $lead->email ) ? $lead->email : '' )) ),
            'video_live_time' => $video_live_time,
            'webinar_type'    => ( $webinar_data && isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' ),
            'is_auto_webinar' => $webinar_data && isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ),
        ) );
        wp_register_script(
            'webinarignition_intlTelInput_js',
            $assets . 'js-libs/js/intlTelInput.js',
            array('jquery', 'webinarignition_cookie_js'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_updater_js',
            $assets . 'js/updater.js',
            array('jquery', 'webinarignition_cookie_js', 'webinarignition_polling_js'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_frontend_js',
            $assets . 'js/frontend.js',
            array('jquery', 'webinarignition_cookie_js', 'webinarignition_intlTelInput_js'),
            wi_asset_version( 'inc/lp/js/frontend.js' ),
            true
        );
        wp_register_script(
            'webinarignition_countdown_js',
            $assets . 'js/countdown.js',
            array(
                'webinarignition_cookie_js',
                'webinarignition_intlTelInput_js',
                'webinarignition_frontend_js',
                'webinarignition_webinar_data_after_js'
            ),
            WEBINARIGNITION_VERSION,
            false
        );
        // WP does not load in-line scripts/styles in shorcodes by default
        // Workaround - Register a script with false path and then enqueue inline script to it
        wp_register_script(
            'webinarignition_countdown_ty_inline',
            false,
            array('webinarignition_countdown_js'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_tz_js',
            $assets . 'js/tz.js',
            array(
                'jquery',
                'webinarignition_cookie_js',
                'webinarignition_intlTelInput_js',
                'webinarignition_frontend_js'
            ),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_luxon_js',
            $assets . 'js/luxon.min.js',
            array(
                'jquery',
                'webinarignition_cookie_js',
                'webinarignition_intlTelInput_js',
                'webinarignition_frontend_js'
            ),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'wi_registrant_tz_js',
            WEBINARIGNITION_URL . 'assets/wi-registrant-tz.js',
            array('jquery', 'webinarignition_tz_js'),
            wi_asset_version( 'assets/wi-registrant-tz.js' ),
            true
        );
        wp_register_script(
            'webinarignition_registration_js',
            $assets . 'js/registration-page.js',
            array(
                'jquery',
                'webinarignition_cookie_js',
                'webinarignition_intlTelInput_js',
                'webinarignition_frontend_js',
                'webinarignition_tz_js',
                'webinarignition_luxon_js',
                'wi_registrant_tz_js'
            ),
            wi_asset_version( 'inc/lp/js/registration-page.js' ),
            true
        );
        wp_register_script(
            'webinarignition_after_footer_js',
            $assets . 'js/after-footer.js',
            array('jquery', 'webinarignition_countdown_js'),
            WEBINARIGNITION_VERSION,
            true
        );
        // A050: legacy EU auto-checkbox script registration removed.
        wp_register_script(
            'webinarignition_webinar_new_js',
            $assets . 'js/webinar-new.js',
            array('jquery'),
            wi_asset_version( 'inc/lp/js/webinar-new.js' ),
            true
        );
        wp_register_script(
            'webinarignition_webinar_modern_js',
            $assets . 'js/webinar-modern-a312.js',
            array('jquery'),
            wi_asset_version( 'inc/lp/js/webinar-modern-a312.js' ),
            true
        );
        wp_localize_script( 'webinarignition_webinar_modern_js', 'wi_data_mod', array(
            'video_integration' => ( function_exists( 'wi_get_effective_video_integration_for_display' ) ? wi_get_effective_video_integration_for_display( $webinar_data ) : (( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' )) ),
        ) );
        wp_register_script(
            'webinarignition_backup_js',
            $assets . 'js/backup.js',
            array('jquery', 'webinarignition_video_js'),
            wi_asset_version( 'inc/lp/js/backup.js' ),
            true
        );
        wp_register_script(
            'webinarignition_webinar_cta_js',
            $assets . 'js/webinar-cta.js',
            array('jquery'),
            wi_asset_version( 'inc/lp/js/webinar-cta.js' ),
            true
        );
        wp_register_script(
            'socket-io',
            WEBINARIGNITION_URL . 'assets/socket.io.min.js',
            array(),
            null,
            true
        );
        wp_register_script(
            'webinarignition_webinar_cta_live_frontend_js',
            WEBINARIGNITION_URL . 'assets/webinarignition-cta-live-frontend-a312.js',
            array('jquery', 'socket-io'),
            wi_fingerprint_asset_version( 'assets/webinarignition-cta-live-frontend-a312.js' ),
            true
        );
        wp_register_script(
            'webinarignition_webinar_shared_js',
            $assets . 'js/webinar-shared.js',
            array('jquery', 'wi_registrant_tz_js'),
            wi_asset_version( 'inc/lp/js/webinar-shared.js' ),
            true
        );
        wp_register_script(
            'webinarignition_after_footer_js',
            $assets . 'js/after-footer.js',
            array('jquery', 'webinarignition_countdown_js'),
            WEBINARIGNITION_VERSION,
            true
        );
        wp_register_script(
            'webinarignition_auto_video_inline_js',
            $assets . 'js/webinar-auto-video-inline.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            true
        );
    }

}
//end if
add_action( 'wp_enqueue_scripts', 'webinarignition_preview_auto_thankyou_page_scripts', 56 );
if ( !function_exists( 'webinarignition_preview_auto_thankyou_page_scripts' ) ) {
    function webinarignition_preview_auto_thankyou_page_scripts() {
        if ( 'preview_auto_thankyou' === get_query_var( 'webinarignition_page' ) ) {
            wp_enqueue_style( 'webinarignition_bootstrap' );
            wp_enqueue_style( 'webinarignition_foundation' );
            wp_enqueue_style( 'webinarignition_intlTelInput' );
            wp_enqueue_style( 'webinarignition_main' );
            wp_enqueue_style( 'webinarignition_cp' );
            wp_enqueue_style( 'webinarignition_cpres_ty' );
            wp_enqueue_style( 'webinarignition_countdown_ty' );
            wp_enqueue_style( 'webinarignition_webinar_modern' );
            wp_enqueue_style( 'webinarignition_font-awesome' );
            $wi_pr_tid = (int) get_query_var( 'webinar_id' );
            $wi_pr_gb = false;
            if ( $wi_pr_tid && function_exists( 'wi_get_thankyou_shell_page_mode' ) ) {
                $_wi_pr_shell = wi_get_thankyou_shell_page_mode( $wi_pr_tid );
                $wi_pr_gb = 'gutenberg' === $_wi_pr_shell || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_pr_shell );
            } elseif ( $wi_pr_tid && function_exists( 'wi_get_page_mode' ) && 'gutenberg' === wi_get_page_mode( $wi_pr_tid ) ) {
                $wi_pr_gb = true;
            }
            if ( $wi_pr_gb ) {
                wp_enqueue_style( 'webinarignition_ty_gutenberg' );
                wp_enqueue_style( 'webinarignition_ty_countdown_grid' );
            }
            wp_enqueue_script( 'webinarignition_after_footer_js' );
        }
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_auto_register_page_scripts', 55 );
if ( !function_exists( 'webinarignition_auto_register_page_scripts' ) ) {
    function webinarignition_auto_register_page_scripts() {
        if ( is_admin() ) {
            return;
        }
        $_wi_ar = 'auto_register' === get_query_var( 'webinarignition_page' ) || isset( $_GET['register-now'] );
        if ( !$_wi_ar ) {
            return;
        }
        wp_enqueue_style( 'webinarignition_bootstrap' );
        wp_enqueue_style( 'webinarignition_auto_register_css' );
        wp_enqueue_script( 'jquery' );
        wp_enqueue_script(
            'webinarignition-auto-register',
            WEBINARIGNITION_URL . 'assets/webinarignition-auto-register.js',
            array('jquery'),
            WEBINARIGNITION_VERSION,
            array(
                'in_footer' => true,
            )
        );
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_thank_you_page_scripts', 56 );
if ( !function_exists( 'webinarignition_thank_you_page_scripts' ) ) {
    function webinarignition_thank_you_page_scripts() {
        $webinar_data = get_query_var( 'webinar_data' );
        // Fallback: resolve webinar data for GB SC mode TY pages where template_redirect_cb
        // exits early and webinar_data query var is never set via the standard routing path.
        // This covers ?confirmed&lid= on a registration page that has the WI shortcode.
        if ( !is_object( $webinar_data ) && is_singular( 'page' ) ) {
            global $post;
            $_wi_ty_cid = 0;
            if ( $post instanceof WP_Post ) {
                $_wi_ty_cid = absint( get_post_meta( $post->ID, 'webinarignitionx_meta_box_select', true ) );
                if ( $_wi_ty_cid <= 0 ) {
                    $_wi_ty_cid = absint( get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) );
                }
                if ( $_wi_ty_cid <= 0 && function_exists( 'wi_ty_resolve_campaign_id_for_post' ) ) {
                    $_wi_ty_cid = wi_ty_resolve_campaign_id_for_post( (int) $post->ID );
                }
            }
            $_wi_ty_is_confirmed = function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request();
            if ( $_wi_ty_cid > 0 && $_wi_ty_is_confirmed && class_exists( 'WebinarignitionManager' ) ) {
                $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $_wi_ty_cid );
                if ( is_object( $webinar_data ) ) {
                    set_query_var( 'webinar_data', $webinar_data );
                    set_query_var( 'webinarignition_page', 'thank_you' );
                }
            }
        }
        // HC: registration URL + ?confirmed&lid= — webinar_data may already exist with webinarignition_page=registration.
        if ( is_singular( 'page' ) && is_object( $webinar_data ) && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() && function_exists( 'wi_post_is_wi_registration_page' ) && wi_post_is_wi_registration_page( (int) get_queried_object_id(), $webinar_data ) ) {
            set_query_var( 'webinarignition_page', 'thank_you' );
        }
        $custom_thankyou_page = ( is_object( $webinar_data ) && !empty( $webinar_data->custom_thankyou_page ) ? absint( $webinar_data->custom_thankyou_page ) : 0 );
        if ( 'thank_you' === get_query_var( 'webinarignition_page' ) || $custom_thankyou_page && get_the_ID() === $custom_thankyou_page ) {
            set_query_var( 'webinarignition_page', 'thank_you' );
            $webinarignition_page = get_query_var( 'webinarignition_page' );
            if ( !is_object( $webinar_data ) || empty( $webinarignition_page ) ) {
                return;
            }
            extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
            //phpcs:ignore
            $wi_ty_gutenberg = false;
            if ( function_exists( 'wi_get_thankyou_shell_page_mode' ) ) {
                $_wi_ty_shell = wi_get_thankyou_shell_page_mode( (int) $webinar_data->id );
                $wi_ty_gutenberg = 'gutenberg' === $_wi_ty_shell || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $_wi_ty_shell );
            } elseif ( function_exists( 'wi_get_page_mode' ) && 'gutenberg' === wi_get_page_mode( (int) $webinar_data->id ) ) {
                $wi_ty_gutenberg = true;
            }
            $native_ty = function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets();
            if ( $native_ty ) {
                wp_enqueue_style( 'webinarignition_intlTelInput' );
                wp_enqueue_style( 'webinarignition_font-awesome' );
                wp_enqueue_style( 'webinarignition_countdown_ty' );
                // Always load structural layout CSS for the CP thank-you template (2-column, card box)
                wp_enqueue_style( 'webinarignition_cpres_ty' );
                wp_enqueue_style( 'webinarignition_webinar_modern' );
                if ( !empty( $webinar_data->custom_ty_css ) ) {
                    wp_add_inline_style( 'webinarignition_intlTelInput', $webinar_data->custom_ty_css );
                }
            } else {
                // <head> css
                wp_enqueue_style( 'webinarignition_bootstrap' );
                wp_enqueue_style( 'webinarignition_foundation' );
                wp_enqueue_style( 'webinarignition_font-awesome' );
                wp_enqueue_style( 'webinarignition_main' );
                wp_enqueue_style( 'webinarignition_intlTelInput' );
                wp_enqueue_style( 'webinarignition_cp' );
                wp_enqueue_style( 'webinarignition_cpres_ty' );
                wp_enqueue_style( 'webinarignition_countdown_ty' );
                wp_enqueue_style( 'webinarignition_webinar_modern' );
                if ( !empty( $webinar_data->custom_ty_css ) ) {
                    wp_add_inline_style( 'webinarignition_main', $webinar_data->custom_ty_css );
                }
                $lp_banner_bg_style = ( isset( $webinar_data->lp_banner_bg_style ) ? (string) $webinar_data->lp_banner_bg_style : '' );
                $lp_banner_bg_color = ( !empty( $webinar_data->lp_banner_bg_color ) ? (string) $webinar_data->lp_banner_bg_color : '#FFF' );
                $lp_banner_bg_repeater = ( !empty( $webinar_data->lp_banner_bg_repeater ) ? (string) $webinar_data->lp_banner_bg_repeater : '' );
                $ty_css = ' .topArea{' . (( 'hide' === $lp_banner_bg_style ? 'display: none;' : '' ));
                $ty_css .= ' background-color: ' . $lp_banner_bg_color . ';';
                $ty_css .= ( empty( $lp_banner_bg_repeater ) ? 'border-top: 3px solid rgba(0,0,0,0.20); border-bottom: 3px solid rgba(0,0,0,0.20);}' : 'background-image: url(' . esc_url( $lp_banner_bg_repeater ) . ');}' );
                $ty_css .= '.mainWrapper{  background-color: #f1f1f1; }';
                wp_add_inline_style( 'webinarignition_cp', $ty_css );
            }
            // Thank-you layout tokens: ty-gutenberg.css (shell) + ty-countdown-grid.css (row/grid + host/VC/Gutenberg fixes).
            // Scoped to body.wi-ty-gb-page. Always enqueue in this TY bundle — get_the_ID() can be 0 during
            // wp_enqueue_scripts on some themes/builders, which previously skipped the stylesheet entirely.
            if ( !wp_style_is( 'webinarignition_ty_gutenberg', 'registered' ) && defined( 'WEBINARIGNITION_URL' ) ) {
                wp_register_style(
                    'webinarignition_ty_gutenberg',
                    WEBINARIGNITION_URL . 'inc/lp/css/ty-gutenberg.css',
                    array(),
                    ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : null )
                );
            }
            if ( !wp_style_is( 'webinarignition_ty_countdown_grid', 'registered' ) && defined( 'WEBINARIGNITION_URL' ) ) {
                wp_register_style(
                    'webinarignition_ty_countdown_grid',
                    WEBINARIGNITION_URL . 'inc/lp/css/ty-countdown-grid.css',
                    array('webinarignition_ty_gutenberg'),
                    ( defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : null )
                );
            }
            wp_enqueue_style( 'webinarignition_ty_gutenberg' );
            wp_enqueue_style( 'webinarignition_ty_countdown_grid' );
            if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array('WebinarIgnition_Theme_Manager', 'mark_gb_sc_custom_needs_footer_compact') ) ) {
                WebinarIgnition_Theme_Manager::mark_gb_sc_custom_needs_footer_compact();
            }
            // <head> js
            wp_enqueue_script( 'webinarignition_cookie_js' );
            if ( !empty( $webinar_data->custom_ty_js ) ) {
                wp_add_inline_script( 'moment', $webinar_data->custom_ty_js );
            }
            wp_enqueue_script( 'webinarignition_before_footer_js' );
            wp_enqueue_script( 'moment' );
            wp_enqueue_script( 'webinarignition_intlTelInput_js' );
            wp_enqueue_script( 'webinarignition_frontend_js' );
            wp_enqueue_script( 'webinarignition_countdown_js' );
            wp_enqueue_script( 'webinarignition_after_footer_js' );
            wp_add_inline_script( 'webinarignition_after_footer_js', "if (typeof window.WEBINARIGNITION === 'undefined') { window.WEBINARIGNITION = {}; } window.WEBINARIGNITION.current_webinar_page = 'thank_you';", 'before' );
            $after_footer_js = array();
            wp_add_inline_script( 'webinarignition_after_footer_js', webinarignition_inline_js_file( $after_footer_js, $webinar_data ), 'before' );
            extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
            //phpcs:ignore
            // Define variables to pass to the JavaScript file
            $ajax_url = esc_url( admin_url( 'admin-ajax.php' ) );
            $tracking_cookie = 'we-trk-ty-' . esc_attr( $webinar_data->id );
            $nonce = esc_attr( wp_create_nonce( 'webinarignition_ajax_nonce' ) );
            $webinar_id = absint( $webinar_data->id );
            $auto_tz = null;
            $expire = '';
            $time = '00:00';
            $lead_data = ( is_object( $lead ) ? $lead : null );
            if ( webinarignition_is_auto( $webinar_data ) ) {
                if ( $webinar_data->lp_schedule_type == 'fixed' ) {
                    $expire = $webinar_data->auto_date_fixed_submit;
                    $webinar_date = ( strpos( $expire, '-' ) ? explode( '-', $expire ) : explode( '/', $expire ) );
                    if ( count( $webinar_date ) >= 3 ) {
                        $expire = "{$webinar_date[2]}-{$webinar_date[0]}-{$webinar_date[1]}";
                    } else {
                        $expire = '';
                        // Handle the case where the date format is unexpected
                    }
                    $time = $webinar_data->auto_time_fixed_submit;
                    $time = gmdate( 'H:i', strtotime( $time ) );
                    $lead_timezone = ( $lead_data && !empty( $lead_data->lead_timezone ) ? $lead_data->lead_timezone : (( isset( $webinar_data->auto_timezone_fixed ) ? $webinar_data->auto_timezone_fixed : 'UTC' )) );
                    $auto_tz = webinarignition_get_tzOffset( $lead_timezone );
                } else {
                    $lead_picked = ( $lead_data && !empty( $lead_data->date_picked_and_live ) ? (string) $lead_data->date_picked_and_live : '' );
                    $lead_parts = preg_split( '/\\s+/', trim( $lead_picked ), 2 );
                    $expire = ( isset( $lead_parts[0] ) ? $lead_parts[0] : '' );
                    $time = ( isset( $lead_parts[1] ) ? $lead_parts[1] : '00:00' );
                    $auto_tz = webinarignition_get_tzOffset( ( $lead_data && !empty( $lead_data->lead_timezone ) ? $lead_data->lead_timezone : 'UTC' ) );
                }
                // Evergreen TY: pass real countdown parts to JS (was missing → ex_* all 0 → instant "in progress").
                $wi_cd_parts_eg = ( class_exists( 'WiEventSchedule' ) && is_object( $lead_data ) ? WiEventSchedule::to_countdown_parts_evergreen( $webinar_data, $lead_data ) : null );
                if ( $wi_cd_parts_eg ) {
                    $ex_year = esc_attr( $wi_cd_parts_eg['exYear'] );
                    $ex_month = esc_attr( $wi_cd_parts_eg['exMonth'] - 1 );
                    // JS months are 0-indexed
                    $ex_day = esc_attr( $wi_cd_parts_eg['exDay'] );
                    $ex_hr = esc_attr( $wi_cd_parts_eg['exHr'] );
                    $ex_min = esc_attr( str_pad(
                        (string) $wi_cd_parts_eg['exMin'],
                        2,
                        '0',
                        STR_PAD_LEFT
                    ) );
                    $tz_offset = esc_attr( $wi_cd_parts_eg['tzOffset'] );
                }
            } else {
                // A046: Use kernel to compute countdown parts — eliminates gmdate(strtotime) drift.
                $wi_cd_parts = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::to_countdown_parts( $webinar_data ) : null );
                if ( $wi_cd_parts ) {
                    $ex_year = esc_attr( $wi_cd_parts['exYear'] );
                    $ex_month = esc_attr( $wi_cd_parts['exMonth'] - 1 );
                    // JS months are 0-indexed
                    $ex_day = esc_attr( $wi_cd_parts['exDay'] );
                    $ex_hr = esc_attr( $wi_cd_parts['exHr'] );
                    $ex_min = esc_attr( str_pad(
                        $wi_cd_parts['exMin'],
                        2,
                        '0',
                        STR_PAD_LEFT
                    ) );
                    $tz_offset = esc_attr( $wi_cd_parts['tzOffset'] );
                } else {
                    // Hard fallback so the page does not break if kernel fails.
                    $ex_year = $ex_month = $ex_day = $ex_hr = $ex_min = '0';
                    $tz_offset = '0';
                }
            }
            // Live: to_countdown_parts(). Evergreen: to_countdown_parts_evergreen() inside is_auto branch.
            if ( !isset( $ex_year ) ) {
                $ex_year = $ex_month = $ex_day = $ex_hr = $ex_min = '0';
                $tz_offset = '0';
            }
            $webinarignition_page = ( !empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' ) );
            // Enqueue the JavaScript file and pass the variables
            $secutirytoken = wp_create_nonce( 'webinarignition_ajax_nonce' );
            $wi_ty_restore_locale = false;
            if ( !empty( $webinar_data->webinar_lang ) ) {
                $wi_ty_restore_locale = switch_to_locale( (string) $webinar_data->webinar_lang );
            }
            $wi_ty_cd_labels = array(
                __( 'Years', 'webinar-ignition' ),
                __( 'Months', 'webinar-ignition' ),
                __( 'Weeks', 'webinar-ignition' ),
                __( 'Days', 'webinar-ignition' ),
                __( 'Hours', 'webinar-ignition' ),
                __( 'Minutes', 'webinar-ignition' ),
                __( 'Seconds', 'webinar-ignition' )
            );
            $wi_ty_cd_labels1 = array(
                __( 'Year', 'webinar-ignition' ),
                __( 'Month', 'webinar-ignition' ),
                __( 'Week', 'webinar-ignition' ),
                __( 'Day', 'webinar-ignition' ),
                __( 'Hour', 'webinar-ignition' ),
                __( 'Minute', 'webinar-ignition' ),
                __( 'Second', 'webinar-ignition' )
            );
            if ( $wi_ty_restore_locale ) {
                restore_previous_locale();
            }
            $_wi_sw_ty = ( isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '' );
            wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, $leadId, $webinarignition_page ), array(
                'ajaxurl'                => $ajax_url,
                'trackingCookie'         => $tracking_cookie,
                'nonce'                  => $nonce,
                'webinarId'              => $webinar_id,
                'exYear'                 => $ex_year,
                'exMonth'                => $ex_month,
                'exDay'                  => $ex_day,
                'exHr'                   => $ex_hr,
                'exMin'                  => $ex_min,
                'tzOffset'               => $tz_offset,
                'leadId'                 => esc_attr( $leadId ),
                'tycd_years'             => $webinar_data->tycd_years,
                'tycd_months'            => $webinar_data->tycd_months,
                'tycd_weeks'             => $webinar_data->tycd_weeks,
                'tycd_days'              => $webinar_data->tycd_days,
                'tycd_progress'          => $webinar_data->tycd_progress,
                'webinarInProgress'      => __( 'Webinar Is In Progress', 'webinar-ignition' ),
                'isAuto'                 => webinarignition_is_auto( $webinar_data ),
                'webinarDate'            => $webinar_data->webinar_date,
                'security'               => $secutirytoken,
                'currentPage'            => $webinarignition_page,
                'webinar_id'             => $webinar_data->id,
                'labels'                 => $wi_ty_cd_labels,
                'labels1'                => $wi_ty_cd_labels1,
                'webinarSwitch'          => $_wi_sw_ty,
                'enableThirdPartyServer' => absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
                'nodeSocketBaseUrl'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://nodejs-small-wildflower-8030.fly.dev' ) ) ),
                'nodeSocketToken'        => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
                'socketIoScriptUrl'      => WEBINARIGNITION_URL . 'assets/socket.io.min.js',
            ) ) );
            $_wi_ty_instant_lead = 0;
            if ( !empty( $leadId ) && function_exists( 'webinarignition_get_lead_info' ) ) {
                $_wi_ty_il = webinarignition_get_lead_info( $leadId, $webinar_data, false );
                if ( is_object( $_wi_ty_il ) && isset( $_wi_ty_il->trk8 ) && 'yes' === (string) $_wi_ty_il->trk8 ) {
                    $_wi_ty_instant_lead = 1;
                }
            }
            if ( $_wi_ty_instant_lead && function_exists( 'wi_url_live_join' ) ) {
                wp_add_inline_script( 'webinarignition_after_footer_js', 'window.wiTyInstantRedirect=' . wp_json_encode( array(
                    'isInstantLead' => 1,
                    'liveUrl'       => wi_url_live_join( $webinar_data, $leadId, 'live' ),
                ) ) . ';', 'before' );
            }
        }
        //end if
        wp_enqueue_script( 'wi_registrant_tz_js' );
        if ( function_exists( 'wi_enqueue_registrant_tz_i18n' ) && !empty( $webinar_data ) ) {
            wi_enqueue_registrant_tz_i18n( $webinar_data );
        }
    }

}
if ( !function_exists( 'webinarignition_is_webinar_common_page' ) ) {
    function webinarignition_is_webinar_common_page() {
        global $post;
        return is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'wi_webinar_block' );
    }

}
add_action( 'wp_print_footer_scripts', 'webinarignition_dequeue_live_room_scripts_on_hc_ty_wait_footer', 1 );
if ( !function_exists( 'webinarignition_dequeue_live_room_scripts_on_hc_ty_wait_footer' ) ) {
    function webinarignition_dequeue_live_room_scripts_on_hc_ty_wait_footer() {
        webinarignition_dequeue_live_room_scripts_on_hc_ty_wait();
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_dequeue_live_room_scripts_on_hc_ty_wait', 99 );
add_action( 'wp_enqueue_scripts', 'webinarignition_dequeue_live_room_scripts_on_hc_ty_wait', 9999 );
if ( !function_exists( 'webinarignition_dequeue_live_room_scripts_on_hc_ty_wait' ) ) {
    function webinarignition_dequeue_live_room_scripts_on_hc_ty_wait() {
        if ( !function_exists( 'wi_is_ty_wait_on_live_deep_link' ) || !wi_is_ty_wait_on_live_deep_link() ) {
            return;
        }
        foreach ( array(
            'webinarignition_webinar_cta_live_frontend_js',
            'webinarignition_webinar_cta_js',
            'webinarignition_polling_js',
            'webinarignition_updater_js',
            'webinarignition_webinar_shared_js',
            'webinarignition-webinar-cta-frontend',
            'webinarignition-webinar-inline',
            'webinarignition-frontend',
            'socket-io'
        ) as $_wi_handle ) {
            wp_dequeue_script( $_wi_handle );
            wp_deregister_script( $_wi_handle );
        }
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_webinar_page_scripts', 55 );
if ( !function_exists( 'webinarignition_webinar_page_scripts' ) ) {
    function webinarignition_webinar_page_scripts() {
        if ( 'webinar' === get_query_var( 'webinarignition_page' ) || isset( $_GET['preview-webinar'] ) ) {
            $webinar_data = get_query_var( 'webinar_data' );
            $webinarignition_page = get_query_var( 'webinarignition_page' );
            if ( empty( $webinar_data ) || empty( $webinarignition_page ) ) {
                return;
            }
            extract( (array) webinarignition_get_webinar_templates_vars( $webinar_data ) );
            //phpcs:ignore
            $webinar_page_template = WebinarignitionManager::webinarignition_get_webinar_page_template( $webinar_data );
            $native_webinar = function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) && webinarignition_wi_page_use_native_theme_assets();
            if ( $native_webinar ) {
                wp_enqueue_style( 'webinarignition_font-awesome' );
                wp_enqueue_style( 'webinarignition_webinar_shared' );
                if ( 'modern' === $webinar_page_template ) {
                    wp_enqueue_style( 'webinarignition_webinar_modern' );
                }
                if ( webinarignition_should_use_videojs( $webinar_data ) ) {
                    wp_enqueue_style( 'webinarignition_video_css' );
                }
                wp_enqueue_style( 'webinarignition_head_style_after' );
                if ( !empty( $webinar_data->custom_webinar_css ) ) {
                    wp_add_inline_style( 'webinarignition_head_style_after', $webinar_data->custom_webinar_css );
                }
                if ( function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_head_style_after' );
                }
            } elseif ( 'modern' === $webinar_page_template ) {
                wp_enqueue_style( 'webinarignition_webinar_modern' );
                wp_enqueue_style( 'webinarignition_webinar_shared' );
                if ( function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_webinar_modern' );
                }
            } else {
                wp_enqueue_style( 'webinarignition_bootstrap' );
                wp_enqueue_style( 'webinarignition_foundation' );
                wp_enqueue_style( 'webinarignition_font-awesome' );
                wp_enqueue_style( 'webinarignition_main' );
                wp_enqueue_style( 'webinarignition_webinar' );
                wp_enqueue_style( 'webinarignition_webinar_shared' );
                wp_add_inline_style( 'webinarignition_webinar', webinarignition_inline_css_file( WEBINARIGNITION_PATH . 'inc/lp/css/webinar_css.php', $webinar_data ) );
            }
            if ( !$native_webinar && webinarignition_should_use_videojs( $webinar_data ) ) {
                wp_enqueue_style( 'webinarignition_video_css' );
            }
            if ( !$native_webinar && !empty( $webinar_data->custom_webinar_css ) ) {
                wp_add_inline_style( 'webinarignition_webinar', $webinar_data->custom_webinar_css );
            }
            if ( !$native_webinar && function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
                if ( 'modern' === $webinar_page_template ) {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_webinar_modern' );
                } else {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_webinar' );
                }
            }
            // <head> js
            wp_enqueue_script( 'webinarignition_cookie_js' );
            if ( !empty( $webinar_data->custom_webinar_js ) ) {
                wp_add_inline_script( 'webinarignition_cookie_js', '(function ($) {' . $webinar_data->custom_webinar_js . '})(jQuery);' );
            }
            wp_enqueue_script( 'webinarignition_countdown_js' );
            $_wi_skip_live_room_cta = function_exists( 'wi_is_ty_wait_on_live_deep_link' ) && wi_is_ty_wait_on_live_deep_link( $webinar_data );
            if ( !$_wi_skip_live_room_cta ) {
                wp_enqueue_script( 'webinarignition_polling_js' );
                wp_enqueue_script( 'webinarignition_updater_js' );
            }
            if ( webinarignition_should_use_videojs( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_video_js' );
            }
            wp_enqueue_script( 'webinarignition_before_footer_js' );
            if ( 'hide' !== trim( $webinar_data->webinar_qa ) ) {
                wp_add_inline_script( 'webinarignition_before_footer_js', webinarignition_inline_js_file( array(WEBINARIGNITION_PATH . 'inc/lp/partials/fb_share_js.php', WEBINARIGNITION_PATH . 'inc/lp/partials/tw_share_js.php'), $webinar_data ), 'before' );
            }
            if ( 'modern' === $webinar_page_template ) {
                wp_enqueue_script( 'webinarignition_webinar_modern_js' );
                wp_enqueue_script( 'webinarignition_backup_js' );
            }
            if ( !$_wi_skip_live_room_cta ) {
                wp_enqueue_script( 'webinarignition_webinar_cta_js' );
                wp_enqueue_script( 'webinarignition_webinar_cta_live_frontend_js' );
                if ( function_exists( 'wi_enqueue_advanced_iframe_parent_assets' ) ) {
                    wi_enqueue_advanced_iframe_parent_assets();
                }
            }
            wp_enqueue_script( 'webinarignition_after_footer_js' );
            if ( $_wi_skip_live_room_cta ) {
                $webinarignition_page = 'thank_you';
            }
            $webinar_data = ( !empty( $webinar_data ) ? $webinar_data : get_query_var( 'webinar_data' ) );
            $webinarignition_page = ( !empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' ) );
            $webinar_type = ( webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );
            $tracking_tags_settings = ( isset( $webinar_data->tracking_tags ) ? $webinar_data->tracking_tags : array() );
            $lead_id = '';
            if ( is_object( $leadinfo ) && !empty( $leadinfo->ID ) ) {
                $lead_id = $leadinfo->ID;
            } elseif ( is_object( $leadinfo ) && !empty( $leadinfo->hash_ID ) ) {
                $lead_id = (string) $leadinfo->hash_ID;
            }
            if ( '' === trim( (string) $lead_id ) && isset( $_GET['lid'] ) ) {
                $_wi_page_lid = trim( sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) ) );
                if ( '' !== $_wi_page_lid && '0' !== $_wi_page_lid && 0 !== strcasecmp( $_wi_page_lid, '[lead_id]' ) ) {
                    $lead_id = $_wi_page_lid;
                }
            }
            if ( '' === trim( (string) $lead_id ) && is_object( $webinar_data ) && function_exists( 'wi_live_room_host_preview_identity_active' ) && wi_live_room_host_preview_identity_active( $webinar_data ) ) {
                $lead_id = '11111';
                if ( (empty( $leadinfo ) || !is_object( $leadinfo )) && function_exists( 'wi_live_room_host_identity' ) ) {
                    $leadinfo = wi_live_room_host_identity( $webinar_data );
                }
            }
            $wi_live_qa_visible = 1 === (int) get_option( 'webinarignition_live_qa_visible_' . (int) $webinar_data->id, 0 );
            $wi_can_use_multi_cta = false;
            $wi_host_preview_poll_key = '';
            if ( function_exists( 'wi_store_host_preview_lead_for_poll' ) ) {
                $wi_host_preview_poll_key = wi_store_host_preview_lead_for_poll( $webinar_data, $leadinfo );
            }
            $wi_cta_inline_seed = array();
            if ( !$_wi_skip_live_room_cta && function_exists( 'wi_get_live_cta_inline_seed_for_lead' ) ) {
                $wi_cta_inline_seed = wi_get_live_cta_inline_seed_for_lead( $webinar_data, $lead_id, ( !empty( $leadinfo ) ? $leadinfo : null ) );
            }
            $wi_live_admin_fabs = wi_get_live_admin_fab_localize( $webinar_data );
            wp_localize_script( 'webinarignition_webinar_cta_live_frontend_js', 'WEBINARIGNITION', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, $lead_id, $webinarignition_page ), array(
                'webinar'                   => $webinar_data,
                'ajax_url'                  => admin_url( 'admin-ajax.php' ),
                'nonce'                     => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'lead_id'                   => esc_html( $lead_id ),
                'lead_info'                 => ( !empty( $leadinfo ) ? $leadinfo : null ),
                'host_preview_key'          => $wi_host_preview_poll_key,
                'lid'                       => ( isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' ),
                'ip'                        => ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' ),
                'webinar_page'              => 'webinar',
                'is_webinar_page'           => true,
                'is_alt_webinar_page'       => true,
                'can_use_multi_cta'         => (bool) $wi_can_use_multi_cta,
                'enable_third_party_server' => absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
                'node_socket_base_url'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://nodejs-small-wildflower-8030.fly.dev' ) ) ),
                'node_socket_token'         => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
                'wi_global_hash'            => ( function_exists( 'wi_compute_global_hash' ) ? wi_compute_global_hash( ( isset( $webinar_data->id ) ? $webinar_data->id : 0 ) ) : '' ),
                'wi_safe_poll_interval_ms'  => ( function_exists( 'wi_get_safe_polling_interval_ms' ) ? wi_get_safe_polling_interval_ms() : 30000 ),
                'wi_live_qa_visibility_set' => '1',
                'wi_live_qa_visible'        => ( $wi_live_qa_visible ? '1' : '0' ),
                'wi_socket_cta_toast_admin' => '0',
                'wi_live_admin_fabs'        => $wi_live_admin_fabs,
                'translations'              => array(
                    'premium_feature'               => esc_html__( 'Higher Plan Needed!', 'webinar-ignition' ),
                    'multiple_cta_premium_message'  => esc_html__( 'Multiple CTA controls are available in higher plan. Upgrade to unlock all CTA features and enhance your webinar experience.', 'webinar-ignition' ),
                    'upgrade_to_premium'            => esc_html__( 'Upgrade', 'webinar-ignition' ),
                    'maybe_later'                   => esc_html__( 'Maybe Later', 'webinar-ignition' ),
                    'live_room_chat_toggle'         => esc_html__( 'Room chat', 'webinar-ignition' ),
                    'live_room_chat_on'             => esc_html__( 'Chat: on', 'webinar-ignition' ),
                    'live_room_chat_off'            => esc_html__( 'Chat: off', 'webinar-ignition' ),
                    'live_room_chat_status_off'     => esc_html__( 'Chat: Off', 'webinar-ignition' ),
                    'live_room_chat_status_on'      => esc_html__( 'Chat: ON', 'webinar-ignition' ),
                    'live_room_chat_status_on_show' => esc_html__( 'Chat: ON&Show', 'webinar-ignition' ),
                    'live_room_chat_tip_off'        => esc_html__( 'Chat Q&A not selected', 'webinar-ignition' ),
                    'live_room_chat_tip_on'         => esc_html__( 'Chat Q&A selected', 'webinar-ignition' ),
                    'live_room_chat_tip_on_show'    => esc_html__( 'Chat enabled in room', 'webinar-ignition' ),
                    'master_switch_status_saved'    => esc_html__( 'Status updated and saved', 'webinar-ignition' ),
                ),
            ), $wi_cta_inline_seed ) );
            $is_replay_page = 'replay_custom' === $webinarignition_page || 'preview-replay' === $webinarignition_page || 'replay_page' === $webinarignition_page;
            $additional_autoactions_js = array();
            $additional_autoactions = array();
            if ( 'evergreen' === $webinar_type ) {
                if ( 'time' === trim( $webinar_data->auto_action ) && (!empty( $webinar_data->webinar_iframe_source ) || !empty( $webinar_data->auto_video_url ) || !empty( $webinar_data->auto_video_url2 )) ) {
                    $cta_position_default = 'outer';
                    $cta_position_allowed = 'outer';
                    $cta_position_overlay_allowed = 'overlay';
                    if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && property_exists( $webinar_data, 'additional_autoactions' ) && !empty( $webinar_data->additional_autoactions ) ) {
                        $additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
                    }
                    if ( !empty( $webinar_data->auto_action_time ) && (!empty( $webinar_data->auto_action_copy ) || !empty( $webinar_data->auto_action_btn_copy ) && !empty( $webinar_data->auto_action_url )) ) {
                        $webinar_main_auto_action = [
                            'auto_action_time'     => $webinar_data->auto_action_time,
                            'auto_action_time_end' => '',
                            'auto_action_copy'     => '',
                            'auto_action_btn_copy' => '',
                            'auto_action_url'      => '',
                            'replay_order_color'   => '#6BBA40',
                        ];
                        if ( !empty( $webinar_data->auto_action_time_end ) ) {
                            $webinar_main_auto_action['auto_action_time_end'] = $webinar_data->auto_action_time_end;
                        }
                        if ( !empty( $webinar_data->replay_order_color ) ) {
                            $webinar_main_auto_action['replay_order_color'] = $webinar_data->replay_order_color;
                        }
                        if ( !empty( $webinar_data->auto_action_copy ) ) {
                            $webinar_main_auto_action['auto_action_copy'] = $webinar_data->auto_action_copy;
                        }
                        if ( !empty( $webinar_data->auto_action_max_width ) ) {
                            $webinar_main_auto_action['auto_action_max_width'] = $webinar_data->auto_action_max_width;
                        }
                        if ( !empty( $webinar_data->auto_action_transparency ) ) {
                            $webinar_main_auto_action['auto_action_transparency'] = $webinar_data->auto_action_transparency;
                        }
                        if ( !empty( $webinar_data->auto_action_btn_copy ) && !empty( $webinar_data->auto_action_url ) ) {
                            $webinar_main_auto_action['auto_action_btn_copy'] = $webinar_data->auto_action_btn_copy;
                            $webinar_main_auto_action['auto_action_url'] = $webinar_data->auto_action_url;
                        }
                        if ( !empty( $webinar_data->cta_position ) ) {
                            $cta_position_default = $webinar_data->cta_position;
                        }
                        if ( $cta_position_default === $cta_position_allowed ) {
                            $webinar_main_auto_action['cta_position'] = 'outer';
                        } else {
                            $webinar_main_auto_action['cta_position'] = 'overlay';
                        }
                        if ( is_array( $additional_autoactions ) && !empty( $additional_autoactions ) ) {
                            $additional_autoactions = array_merge( [$webinar_main_auto_action], $additional_autoactions );
                        } else {
                            $additional_autoactions[] = $webinar_main_auto_action;
                        }
                    }
                    ksort( $additional_autoactions );
                    foreach ( $additional_autoactions as $index => $additional_autoaction ) {
                        $cta_position = $cta_position_default;
                        if ( !empty( $additional_autoaction['cta_position'] ) ) {
                            $cta_position = $additional_autoaction['cta_position'];
                        }
                        if ( !empty( $additional_autoaction['auto_action_time'] ) ) {
                            $auto_action_time_array = explode( ':', $additional_autoaction['auto_action_time'] );
                            $delay = 10;
                            if ( !empty( $auto_action_time_array[0] ) ) {
                                $delay = $delay + $auto_action_time_array[0] * 60000;
                            }
                            if ( !empty( $auto_action_time_array[1] ) ) {
                                $delay = $delay + absint( $auto_action_time_array[1] ) * 1000;
                            }
                            $start_delay = $delay;
                            if ( $start_delay > 10 ) {
                                $start_delay = $start_delay + 1000;
                            }
                            if ( empty( $additional_autoaction['auto_action_time_end'] ) ) {
                                $delay = 0;
                            } else {
                                $auto_action_time_array = explode( ':', $additional_autoaction['auto_action_time_end'] );
                                $delay = 0;
                                if ( !empty( $auto_action_time_array[0] ) ) {
                                    $delay = $delay + $auto_action_time_array[0] * 60000;
                                }
                                if ( !empty( $auto_action_time_array[1] ) ) {
                                    $delay = $delay + $auto_action_time_array[1] * 1000;
                                }
                            }
                            $end_delay = $delay;
                            if ( $end_delay > 0 ) {
                                $end_delay = $end_delay + 1000;
                            }
                            $cta_index = 'additional-' . $index;
                            $additional_autoactions_js[] = [
                                'index'       => $index,
                                'end_delay'   => $end_delay,
                                'start_delay' => $start_delay,
                                'is_videojs'  => webinarignition_should_use_videojs( $webinar_data ),
                            ];
                        }
                    }
                }
                // else{
                // 	$cta_position_default = 'outer';
                // 	$cta_position_allowed = 'outer';
                // 	$cta_position_overlay_allowed = 'overlay';
                // 	$additional_autoactions = array();
                // }
            }
            $globalOffset = 0;
            if ( 'evergreen' !== $webinar_type ) {
                // live webinar
                $timeStampNow = time();
                $date_picked_timestamp = 0;
                if ( class_exists( 'WiEventSchedule' ) ) {
                    $wi_dt_go = WiEventSchedule::from_campaign_live( $webinar_data );
                    $date_picked_timestamp = ( $wi_dt_go ? $wi_dt_go->getTimestamp() : 0 );
                } else {
                    $webinarDateTime = $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time;
                    $webinar_timezone = ( !empty( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC' );
                    $date_picked = DateTime::createFromFormat( 'm-d-Y H:i', $webinarDateTime, new DateTimeZone($webinar_timezone) );
                    $date_picked_timestamp = ( is_object( $date_picked ) ? $date_picked->getTimestamp() : 0 );
                }
                $too_late_lockout_minutes = ( !empty( $webinar_data->too_late_lockout_minutes ) ? (int) $webinar_data->too_late_lockout_minutes * 60 : 3600 );
                $offset = $timeStampNow - $date_picked_timestamp;
                if ( 0 > $offset ) {
                    $offset = 0;
                }
                if ( !empty( $offset ) ) {
                    $globalOffset = $offset * 1000;
                }
            }
            $tracking_tags_timeouts = array();
            if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && !empty( $lead_id ) && !empty( $tracking_tags_settings ) && !$is_replay_page ) {
                foreach ( $tracking_tags_settings as $tracking_tag ) {
                    if ( empty( $tracking_tag['time'] ) || empty( $tracking_tag['name'] ) ) {
                        continue;
                    }
                    $time = $tracking_tag['time'];
                    $name = $tracking_tag['name'];
                    $slug = ( empty( $tracking_tag['slug'] ) ? '' : $tracking_tag['slug'] );
                    $pixel = ( empty( $tracking_tag['pixel'] ) ? '' : $tracking_tag['pixel'] );
                    $timedActionArray = explode( ':', $time );
                    $minutes = $timedActionArray[0];
                    if ( !is_numeric( $minutes ) ) {
                        $minutes = 0;
                    } else {
                        $minutes = (int) $minutes;
                    }
                    $seconds = 0;
                    if ( !empty( $timedActionArray[1] ) ) {
                        $seconds = $timedActionArray[1];
                        if ( !is_numeric( $seconds ) ) {
                            $seconds = 0;
                        } else {
                            $seconds = (int) $seconds;
                        }
                    }
                    $timedAction = $minutes * 60 + $seconds;
                    if ( empty( $timedAction ) ) {
                        continue;
                    }
                    $timedAction = $timedAction * 1000;
                    $time_array = array(
                        'timeout' => $timedAction,
                        'time'    => $time,
                        'name'    => $name,
                        'slug'    => $slug,
                    );
                    if ( !empty( $pixel ) ) {
                        $time_array['pixel'] = $pixel;
                    }
                    $tracking_tags_timeouts[] = $time_array;
                }
            }
            wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, $lead_id, $webinarignition_page ), array(
                'webinar'               => $webinar_data,
                'autoVideoLength'       => ( isset( $webinar_data->auto_video_length ) ? absint( $webinar_data->auto_video_length ) : 0 ),
                'ajaxurl'               => admin_url( 'admin-ajax.php' ),
                'additionalAutoactions' => $additional_autoactions_js,
                'additionalCTA'         => ( property_exists( $webinar_data, 'additional_autoactions' ) ? unserialize( $webinar_data->additional_autoactions ) : '' ),
                'trackingTags'          => $tracking_tags_timeouts,
                'leadId'                => esc_html( $lead_id ),
                'webinarType'           => esc_html( $webinar_type ),
                'webinarId'             => absint( $webinar_id ),
                'globalOffset'          => $globalOffset,
                'nonce'                 => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            ) ) );
            $after_footer_js = array(WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/webinar_inline_js.php');
            if ( webinarignition_is_auto( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_auto_video_inline_js' );
                $lead_id = ( !empty( $leadinfo->ID ) ? $leadinfo->ID : '' );
                $is_auto_login_enabled = wp_validate_boolean( absint( get_option( 'webinarignition_registration_auto_login', 1 ) ) );
                $is_user_logged_in = is_user_logged_in();
                $is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
                $nonce = wp_create_nonce( 'webinarignition_mark_lead_status' );
                $webinar_id = $webinar_data->id;
                $auto_redirect_url = WebinarignitionManager::webinarignition_get_auto_redirect_url( $webinar_data );
                $auto_redirect_delay = ( isset( $webinar_data->auto_redirect_delay ) ? absint( $webinar_data->auto_redirect_delay ) : 0 );
                $individual_offset = ( !empty( $individual_offset ) ? $individual_offset : 0 );
                $lid = ( !empty( $_GET['lid'] ) ? sanitize_text_field( $_GET['lid'] ) : '' );
                $auto_video_length = ( !empty( $webinar_data->auto_video_length ) ? (int) $webinar_data->auto_video_length * 60 * 1000 : 0 );
                $should_use_videojs = webinarignition_should_use_videojs( $webinar_data );
                $languages = array(
                    'Video Player'                                                                                                       => esc_html__( 'Video Player', 'webinar-ignition' ),
                    'Play'                                                                                                               => esc_html__( 'Play', 'webinar-ignition' ),
                    'Pause'                                                                                                              => esc_html__( 'Pause', 'webinar-ignition' ),
                    'Replay'                                                                                                             => esc_html__( 'Replay', 'webinar-ignition' ),
                    'Current Time'                                                                                                       => esc_html__( 'Current Time', 'webinar-ignition' ),
                    'Duration'                                                                                                           => esc_html__( 'Duration', 'webinar-ignition' ),
                    'Remaining Time'                                                                                                     => esc_html__( 'Remaining Time', 'webinar-ignition' ),
                    'LIVE'                                                                                                               => esc_html__( 'LIVE', 'webinar-ignition' ),
                    'Seek to live, currently behind live'                                                                                => esc_html__( 'Seek to live, currently behind live', 'webinar-ignition' ),
                    'Seek to live, currently playing live'                                                                               => esc_html__( 'Seek to live, currently playing live', 'webinar-ignition' ),
                    'Loaded'                                                                                                             => esc_html__( 'Loaded', 'webinar-ignition' ),
                    'Progress'                                                                                                           => esc_html__( 'Progress', 'webinar-ignition' ),
                    'Fullscreen'                                                                                                         => esc_html__( 'Fullscreen', 'webinar-ignition' ),
                    'Non-Fullscreen'                                                                                                     => esc_html__( 'Exit Fullscreen', 'webinar-ignition' ),
                    'Mute'                                                                                                               => esc_html__( 'Mute', 'webinar-ignition' ),
                    'Unmute'                                                                                                             => esc_html__( 'Audio On', 'webinar-ignition' ),
                    'Audio Player'                                                                                                       => esc_html__( 'Audio Player', 'webinar-ignition' ),
                    'Caption Settings Dialog'                                                                                            => esc_html__( 'Caption Settings Dialog', 'webinar-ignition' ),
                    'Close'                                                                                                              => esc_html__( 'Close', 'webinar-ignition' ),
                    'Descriptions'                                                                                                       => esc_html__( 'Descriptions', 'webinar-ignition' ),
                    'Text'                                                                                                               => esc_html__( 'Text', 'webinar-ignition' ),
                    'White'                                                                                                              => esc_html__( 'White', 'webinar-ignition' ),
                    'Black'                                                                                                              => esc_html__( 'Black', 'webinar-ignition' ),
                    'Red'                                                                                                                => esc_html__( 'Red', 'webinar-ignition' ),
                    'Green'                                                                                                              => esc_html__( 'Green', 'webinar-ignition' ),
                    'Blue'                                                                                                               => esc_html__( 'Blue', 'webinar-ignition' ),
                    'Yellow'                                                                                                             => esc_html__( 'Yellow', 'webinar-ignition' ),
                    'Magenta'                                                                                                            => esc_html__( 'Magenta', 'webinar-ignition' ),
                    'Cyan'                                                                                                               => esc_html__( 'Cyan', 'webinar-ignition' ),
                    'Background'                                                                                                         => esc_html__( 'Background', 'webinar-ignition' ),
                    'Window'                                                                                                             => esc_html__( 'Window', 'webinar-ignition' ),
                    'Opacity'                                                                                                            => esc_html__( 'Opacity', 'webinar-ignition' ),
                    'Slider'                                                                                                             => esc_html__( 'Slider', 'webinar-ignition' ),
                    'Volume Level'                                                                                                       => esc_html__( 'Volume Level', 'webinar-ignition' ),
                    'Subtitles'                                                                                                          => esc_html__( 'Subtitles', 'webinar-ignition' ),
                    'Captions'                                                                                                           => esc_html__( 'Captions', 'webinar-ignition' ),
                    'Chapters'                                                                                                           => esc_html__( 'Chapters', 'webinar-ignition' ),
                    'Close Modal Dialog'                                                                                                 => esc_html__( 'Close Modal Dialog', 'webinar-ignition' ),
                    'Descriptions off'                                                                                                   => esc_html__( 'Descriptions off', 'webinar-ignition' ),
                    'Captions off'                                                                                                       => esc_html__( 'Captions off', 'webinar-ignition' ),
                    'Audio Track'                                                                                                        => esc_html__( 'Audio Track', 'webinar-ignition' ),
                    'You aborted the media playback'                                                                                     => esc_html__( 'You aborted the media playback', 'webinar-ignition' ),
                    'A network error caused the media download to fail part-way.'                                                        => esc_html__( 'A network error caused the media download to fail part-way.', 'webinar-ignition' ),
                    'The media could not be loaded, either because the server or network failed or because the format is not supported.' => esc_html__( 'The media could not be loaded, either because the server or network failed or because the format is not supported.', 'webinar-ignition' ),
                    'No compatible source was found for this media.'                                                                     => esc_html__( 'No compatible source was found for this media.', 'webinar-ignition' ),
                    'The media is encrypted and we do not have the keys to decrypt it.'                                                  => esc_html__( 'The media is encrypted and we do not have the keys to decrypt it.', 'webinar-ignition' ),
                    'Play Video'                                                                                                         => esc_html__( 'Play Video', 'webinar-ignition' ),
                    'Close'                                                                                                              => esc_html__( 'Close', 'webinar-ignition' ),
                );
                wp_localize_script( 'webinarignition_auto_video_inline_js', 'webinarParams', array(
                    'ajaxurl'               => admin_url( 'admin-ajax.php' ),
                    'is_auto_login_enabled' => $is_auto_login_enabled,
                    'is_preview_page'       => $is_preview_page,
                    'lead_id'               => $lead_id,
                    'webinar_id'            => $webinar_id,
                    'nonce'                 => $nonce,
                    'auto_redirect_url'     => $auto_redirect_url,
                    'auto_redirect_delay'   => $auto_redirect_delay,
                    'individual_offset'     => 0,
                    'lid'                   => $lid,
                    'is_user_logged_in'     => $is_user_logged_in,
                    'auto_video_length'     => $auto_video_length,
                    'should_use_videojs'    => $should_use_videojs,
                    'languages'             => $languages,
                ) );
            }
            //end if
            wp_add_inline_script( 'webinarignition_after_footer_js', webinarignition_inline_js_file( $after_footer_js, $webinar_data ), 'before' );
            if ( !$_wi_skip_live_room_cta ) {
                wp_enqueue_script( 'webinarignition_webinar_shared_js' );
            }
            wp_localize_script( 'webinarignition_webinar_shared_js', 'wiJsObj', array(
                'ajaxurl'          => admin_url( 'admin-ajax.php' ),
                'someWrong'        => __( 'Something went wrong', 'webinar-ignition' ),
                'ajax_nonce'       => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'storage_timezone' => ( function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '' ),
                'webinar_lang'     => ( is_object( $webinar_data ) && !empty( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : get_locale() ),
            ) );
        } elseif ( webinarignition_is_webinar_common_page() ) {
            wp_enqueue_script( 'webinarignition_webinar_cta_js' );
        }
        //end if
    }

}
if ( !function_exists( 'webinarignition_resolve_public_lid_for_urls' ) ) {
    /**
     * Prefer public lead hash from the request over numeric DB ids (TY + master switch URLs).
     *
     * @param string $lead_id Lead id/hash passed from caller context.
     * @return string
     */
    function webinarignition_resolve_public_lid_for_urls(  $lead_id = ''  ) {
        $from_get = '';
        if ( isset( $_GET['lid'] ) ) {
            $from_get = sanitize_text_field( wp_unslash( (string) $_GET['lid'] ) );
        }
        $passed = sanitize_text_field( (string) $lead_id );
        if ( '' !== $from_get && !ctype_digit( $from_get ) ) {
            return $from_get;
        }
        if ( '' !== $passed && !ctype_digit( $passed ) ) {
            return $passed;
        }
        if ( '' !== $from_get ) {
            return $from_get;
        }
        return $passed;
    }

}
if ( !function_exists( 'wi_ty_redirect_confirmed_or_registration' ) ) {
    /**
     * Redirect confirmed TY requests to canonical thank-you URL; otherwise registration permalink.
     *
     * @param object $webinar_data Webinar campaign object.
     * @param string $lead_id      Lead hash/id when known.
     * @return void
     */
    function wi_ty_redirect_confirmed_or_registration(  $webinar_data, $lead_id = ''  ) {
        if ( is_object( $webinar_data ) && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
            $target = ( function_exists( 'wi_url_thankyou_confirmed' ) ? wi_url_thankyou_confirmed( $webinar_data, $lead_id ) : webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id ) );
            if ( '' !== (string) $target && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                wi_ty_safe_redirect_if_different( $target );
                return;
            }
        }
        if ( is_object( $webinar_data ) && function_exists( 'wi_url_registration' ) ) {
            $_wi_reg = wi_url_registration( $webinar_data );
            if ( '' !== (string) $_wi_reg && function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                wi_ty_safe_redirect_if_different( $_wi_reg );
            }
        } elseif ( is_object( $webinar_data ) && !empty( $webinar_data->webinar_permalink ) ) {
            if ( function_exists( 'wi_ty_safe_redirect_if_different' ) ) {
                wi_ty_safe_redirect_if_different( $webinar_data->webinar_permalink );
            }
        }
    }

}
if ( !function_exists( 'webinarignition_get_thankyou_confirmed_url' ) ) {
    /**
     * Thank-you permalink with ?confirmed&lid=…&code=&webinar= (legacy WI query shape).
     *
     * @param object $webinar_data Webinar campaign object.
     * @param string $lead_id      Optional lid override (otherwise resolved from request).
     * @return string
     */
    function webinarignition_get_thankyou_confirmed_url(  $webinar_data, $lead_id = ''  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return '';
        }
        if ( isset( $webinar_data->custom_ty_url_state ) && 'show' === $webinar_data->custom_ty_url_state && !empty( $webinar_data->custom_ty_url ) ) {
            $ty_url = WebinarignitionManager::wi_ensure_absolute_email_url( (string) $webinar_data->custom_ty_url );
        } elseif ( function_exists( 'wi_resolve_campaign_thankyou_page_id' ) ) {
            $_wi_ty_page = (int) wi_resolve_campaign_thankyou_page_id( $webinar_data );
            if ( $_wi_ty_page > 0 && 'page' === get_post_type( $_wi_ty_page ) ) {
                if ( function_exists( 'wi_page_id_is_registration_surface' ) && wi_page_id_is_registration_surface( $_wi_ty_page, $webinar_data ) ) {
                    if ( function_exists( 'wi_ty_log_registration_surface_guard' ) ) {
                        wi_ty_log_registration_surface_guard( 'get_thankyou_confirmed_url', $_wi_ty_page, (int) $webinar_data->id );
                    }
                    $ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
                } else {
                    $ty_url = get_permalink( $_wi_ty_page );
                }
            } else {
                $ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
            }
        } else {
            $ty_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
        }
        if ( '' === (string) $ty_url ) {
            return '';
        }
        $lid = webinarignition_resolve_public_lid_for_urls( $lead_id );
        $code = ( isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '' );
        $webinar = ( isset( $_GET['webinar'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['webinar'] ) ) : '' );
        $_wi_ty_flag = 'confirmed';
        if ( function_exists( 'wi_is_hc' ) && wi_is_hc( (int) $webinar_data->id ) ) {
            $_wi_ty_flag = 'thankyou';
        }
        $_wi_ty_args = array(
            $_wi_ty_flag => '',
            'lid'        => $lid,
        );
        if ( '' !== (string) $code ) {
            $_wi_ty_args['code'] = $code;
        }
        if ( '' !== (string) $webinar ) {
            $_wi_ty_args['webinar'] = $webinar;
        }
        return add_query_arg( $_wi_ty_args, (string) $ty_url );
    }

}
if ( !function_exists( 'webinarignition_master_switch_realtime_data' ) ) {
    /**
     * Shared browser config for Node-first master-switch redirects.
     *
     * @param object $webinar_data Webinar campaign object.
     * @param string $lead_id      Lead hash/id from URL or lead object.
     * @param string $current_page Current WI page context.
     * @return array<string,mixed>
     */
    function webinarignition_master_switch_realtime_data(  $webinar_data, $lead_id = '', $current_page = ''  ) {
        if ( !is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
            return array();
        }
        if ( '' === (string) $current_page && function_exists( 'wi_ty_is_confirmed_request' ) && wi_ty_is_confirmed_request() ) {
            $current_page = 'thank_you';
        }
        $webinar_id = absint( $webinar_data->id );
        $lead_id = webinarignition_resolve_public_lid_for_urls( $lead_id );
        $webinar_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
        $live_url = ( function_exists( 'wi_url_live_join' ) ? wi_url_live_join( $webinar_data, $lead_id, 'live' ) : add_query_arg( array(
            'live'       => '1',
            'webinar'    => '1',
            'lid'        => $lead_id,
            'watch_type' => 'live',
        ), $webinar_url ) );
        $replay_url = add_query_arg( array(
            'replay'  => '',
            'webinar' => '',
            'lid'     => $lead_id,
        ), $webinar_url );
        $countdown_url = ( function_exists( 'wi_url_thankyou_confirmed' ) ? wi_url_thankyou_confirmed( $webinar_data, $lead_id ) : webinarignition_get_thankyou_confirmed_url( $webinar_data, $lead_id ) );
        if ( function_exists( 'wi_live_over_applies' ) && wi_live_over_applies( $webinar_data ) ) {
            if ( function_exists( 'wi_live_over_ensure_closed_wp_page' ) ) {
                wi_live_over_ensure_closed_wp_page( $webinar_id, $webinar_data );
                $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
            }
            $closed_base = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'closed' );
            $closed_url = ( '' !== (string) $closed_base ? add_query_arg( array(
                'lid' => $lead_id,
            ), $closed_base ) : add_query_arg( array(
                'webinar' => '',
                'lid'     => $lead_id,
            ), $webinar_url ) );
        } else {
            $closed_url = add_query_arg( array(
                'webinar' => '',
                'lid'     => $lead_id,
            ), $webinar_url );
        }
        return array(
            'ajaxurl'                => admin_url( 'admin-ajax.php' ),
            'nonce'                  => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            'security'               => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            'webinarId'              => $webinar_id,
            'webinar_id'             => $webinar_id,
            'leadId'                 => $lead_id,
            'currentPage'            => $current_page,
            'webinarSwitch'          => ( isset( $webinar_data->webinar_switch ) ? (string) $webinar_data->webinar_switch : '' ),
            'scheduleType'           => ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) && !empty( $webinar_data->lp_schedule_type ) ? (string) $webinar_data->lp_schedule_type : '' ),
            'isAuto'                 => webinarignition_is_auto( $webinar_data ),
            'is_preview'             => WebinarignitionManager::webinarignition_url_is_preview_page(),
            'enableThirdPartyServer' => absint( get_option( 'webinarignition_enable_third_party_server', 1 ) ),
            'nodeSocketBaseUrl'      => ( function_exists( 'wi_node_get_base_url' ) ? esc_url_raw( trailingslashit( wi_node_get_base_url() ) ) : esc_url_raw( trailingslashit( 'https://nodejs-small-wildflower-8030.fly.dev' ) ) ),
            'siteKey'                => ( function_exists( 'wi_node_get_site_key' ) ? wi_node_get_site_key() : '' ),
            'nodeSocketToken'        => ( function_exists( 'wi_node_get_socket_token' ) ? wi_node_get_socket_token() : '' ),
            'socketIoScriptUrl'      => WEBINARIGNITION_URL . 'assets/socket.io.min.js',
            'masterSwitchUrls'       => array(
                'live'      => esc_url_raw( $live_url ),
                'countdown' => esc_url_raw( $countdown_url ),
                'replay'    => esc_url_raw( $replay_url ),
                'closed'    => esc_url_raw( $closed_url ),
            ),
            'autoOpen'               => ( function_exists( 'wi_ty_auto_open_enabled' ) && wi_ty_auto_open_enabled( $webinar_data ) ? 1 : 0 ),
            'gracePhase'             => ( function_exists( 'wi_ty_grace_phase' ) ? wi_ty_grace_phase( $webinar_data, $lead_id ) : 'after' ),
            'graceEndsAtUnix'        => (function () use($webinar_data) {
                if ( !class_exists( 'WiEventSchedule' ) || !is_object( $webinar_data ) ) {
                    return 0;
                }
                $_wi_anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, null );
                if ( !is_array( $_wi_anchor ) || empty( $_wi_anchor['target'] ) ) {
                    return 0;
                }
                return (int) $_wi_anchor['target'] + 15 * MINUTE_IN_SECONDS;
            })(),
            'liveUrl'                => esc_url_raw( $live_url ),
            'isInstantLead'          => (function () use($webinar_data, $lead_id) {
                if ( '' === (string) $lead_id || !function_exists( 'webinarignition_get_lead_info' ) ) {
                    return 0;
                }
                $_wi_il = webinarignition_get_lead_info( $lead_id, $webinar_data, false );
                if ( is_object( $_wi_il ) && isset( $_wi_il->trk8 ) && 'yes' === (string) $_wi_il->trk8 ) {
                    return 1;
                }
                return 0;
            })(),
            'wiTyWaitHostText'       => esc_html__( 'Wait until the host open the webinar.', 'webinar-ignition' ),
        );
    }

}
if ( !function_exists( 'webinarignition_master_switch_build_redirect_url_inline_patch' ) ) {
    /**
     * Ensures master-switch redirects use PHP-provided URLs even when a CDN/nginx
     * serves a stale copy of the bundled CTA JS file.
     */
    function webinarignition_master_switch_build_redirect_url_inline_patch() {
        return <<<'WI_JS'
(function () {
	if (typeof WebinarCTAManager === 'undefined' || !WebinarCTAManager.prototype) {
		return;
	}
	var orig = WebinarCTAManager.prototype.buildMasterSwitchRedirectUrl;
	if (typeof orig !== 'function') {
		return;
	}
	WebinarCTAManager.prototype.buildMasterSwitchRedirectUrl = function (status) {
		var normalized = String(status || '').toLowerCase();
		var masterUrls = window.WEBINARIGNITION && window.WEBINARIGNITION.masterSwitchUrls;
		if (masterUrls && masterUrls[normalized]) {
			return masterUrls[normalized];
		}
		return orig.apply(this, arguments);
	};
})();
WI_JS;
    }

}
if ( !function_exists( 'webinarignition_print_master_switch_cta_redirect_patch' ) ) {
    /**
     * Attach the master-switch URL override as late as possible so it survives
     * edge-case script print ordering (otherwise the external CTA bundle can
     * print before inline content is attached).
     *
     * @return void
     */
    function webinarignition_print_master_switch_cta_redirect_patch() {
        static $wi_master_switch_cta_redirect_patch_done = false;
        if ( $wi_master_switch_cta_redirect_patch_done ) {
            return;
        }
        if ( !wp_script_is( 'webinarignition_webinar_cta_live_frontend_js', 'queue' ) ) {
            return;
        }
        wp_add_inline_script( 'webinarignition_webinar_cta_live_frontend_js', webinarignition_master_switch_build_redirect_url_inline_patch(), 'after' );
        $wi_master_switch_cta_redirect_patch_done = true;
    }

}
add_action( 'wp_print_scripts', 'webinarignition_print_master_switch_cta_redirect_patch', 1 );
add_action( 'wp_print_footer_scripts', 'webinarignition_print_master_switch_cta_redirect_patch', 1 );
add_action( 'wp_enqueue_scripts', 'webinarignition_closed_page_scripts', 55 );
if ( !function_exists( 'webinarignition_closed_page_scripts' ) ) {
    function webinarignition_closed_page_scripts() {
        if ( 'closed' === get_query_var( 'webinarignition_page' ) || isset( $_GET['unsubnextwebinar'] ) || isset( $_GET['unsuballwebinar'] ) ) {
            $webinar_data = get_query_var( 'webinar_data' );
            $webinarignition_page = get_query_var( 'webinarignition_page' );
            if ( $webinar_data && $webinarignition_page ) {
                extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
                //phpcs:ignore
            }
            // <head> css
            wp_enqueue_style( 'webinarignition_normalize' );
            wp_enqueue_style( 'webinarignition_foundation' );
            wp_enqueue_style( 'webinarignition_main' );
            wp_enqueue_style( 'webinarignition_font-awesome' );
            wp_enqueue_style( 'webinarignition_countdown' );
            wp_enqueue_style( 'webinarignition_webinar' );
            wp_enqueue_style( 'webinarignition_cdres' );
            wp_enqueue_style( 'webinarignition_countdown_replay' );
            // <head> js
            wp_enqueue_script( 'webinarignition_cookie_js' );
            wp_enqueue_script( 'webinarignition_js_countdown' );
            $webinar_data = get_query_var( 'webinar_data' );
            if ( $webinar_data ) {
                if ( isset( $webinar_data->webinar_ld_share ) && 'off' !== $webinar_data->webinar_ld_share ) {
                    wp_enqueue_script( 'webinarignition_linkedin_js' );
                }
            }
            wp_enqueue_script( 'webinarignition_after_footer_js' );
            $lead_id = ( !empty( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '' );
            wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', webinarignition_master_switch_realtime_data( $webinar_data, $lead_id, 'closed' ) );
        }
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_replay_page_scripts', 55 );
if ( !function_exists( 'webinarignition_replay_page_scripts' ) ) {
    function webinarignition_replay_page_scripts() {
        $webinar_page = get_query_var( 'webinarignition_page' );
        if ( 'replay' === $webinar_page || 'replay_page' === $webinar_page || 'preview-replay' === $webinar_page ) {
            $webinar_data = get_query_var( 'webinar_data' );
            $webinarignition_page = get_query_var( 'webinarignition_page' );
            if ( empty( $webinar_data ) || empty( $webinarignition_page ) ) {
                return;
            }
            extract( (array) webinarignition_get_global_templates_vars( $webinar_data ) );
            //phpcs:ignore
            $webinar_page_template = WebinarignitionManager::webinarignition_get_webinar_page_template( $webinar_data );
            if ( 'modern' === $webinar_page_template ) {
                wp_enqueue_style( 'webinarignition_webinar_modern' );
                wp_enqueue_style( 'webinarignition_webinar_shared' );
                if ( function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_webinar_modern' );
                }
            } else {
                wp_enqueue_style( 'webinarignition_bootstrap' );
                wp_enqueue_style( 'webinarignition_foundation' );
                wp_enqueue_style( 'webinarignition_font-awesome' );
                wp_enqueue_style( 'webinarignition_main' );
                wp_enqueue_style( 'webinarignition_webinar' );
                wp_enqueue_style( 'webinarignition_webinar_shared' );
                wp_add_inline_style( 'webinarignition_webinar', webinarignition_inline_css_file( WEBINARIGNITION_PATH . 'inc/lp/css/webinar_css.php', $webinar_data ) );
                if ( function_exists( 'wi_maybe_add_tawk_room_widget_nudge_css' ) ) {
                    wi_maybe_add_tawk_room_widget_nudge_css( 'webinarignition_webinar' );
                }
            }
            if ( webinarignition_should_use_videojs( $webinar_data ) ) {
                wp_enqueue_style( 'webinarignition_video_css' );
            }
            if ( isset( $webinar_data->custom_replay_css ) && !empty( $webinar_data->custom_replay_css ) ) {
                wp_add_inline_style( 'webinarignition_webinar', $webinar_data->custom_replay_css );
            }
            /** ====================================
            			 *  HEAD JS
            				==================================== */
            wp_enqueue_script( 'webinarignition_js_countdown' );
            wp_enqueue_script( 'webinarignition_webinar_data_after_js' );
            wp_enqueue_script( 'webinarignition_cookie_js' );
            wp_enqueue_script( 'webinarignition_webinar_data_after_js' );
            $is_auto_login_enabled = absint( get_option( 'webinarignition_registration_auto_login', 1 ) ) === 1;
            // Check if user is logged in
            $is_user_logged_in = is_user_logged_in();
            // Get query var
            $webinarignition_page = get_query_var( 'webinarignition_page' );
            wp_localize_script( 'webinarignition_webinar_data_after_js', 'webinar_data', array(
                'ajax_url'                        => admin_url( 'admin-ajax.php' ),
                'security'                        => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'webinar_id'                      => ( isset( $webinar_id ) ? $webinar_id : '' ),
                'input_get'                       => ( isset( $input_get ) ? $input_get : '' ),
                'webinar_date'                    => ( isset( $webinar_data->webinar_date ) ? $webinar_data->webinar_date : '' ),
                'lead_timezone'                   => ( isset( $leadinfo->lead_timezone ) ? $leadinfo->lead_timezone : '' ),
                'webinar_timezone'                => ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ),
                'auto_replay'                     => ( isset( $webinar_data->auto_replay ) ? $webinar_data->auto_replay : '' ),
                'date_picked_and_live'            => ( isset( $leadinfo->date_picked_and_live ) ? $leadinfo->date_picked_and_live : '' ),
                'replay_cd_date'                  => ( isset( $webinar_data->replay_cd_date ) ? $webinar_data->replay_cd_date : '' ),
                'replay_optional'                 => ( isset( $webinar_data->replay_optional ) ? $webinar_data->replay_optional : '' ),
                'cd_months'                       => ( isset( $webinar_data->cd_months ) ? $webinar_data->cd_months : '' ),
                'cd_weeks'                        => ( isset( $webinar_data->cd_weeks ) ? $webinar_data->cd_weeks : '' ),
                'cd_days'                         => ( isset( $webinar_data->cd_days ) ? $webinar_data->cd_days : '' ),
                'cd_hours'                        => ( isset( $webinar_data->cd_hours ) ? $webinar_data->cd_hours : '' ),
                'cd_minutes'                      => ( isset( $webinar_data->cd_minutes ) ? $webinar_data->cd_minutes : '' ),
                'cd_seconds'                      => ( isset( $webinar_data->cd_seconds ) ? $webinar_data->cd_seconds : '' ),
                'webinar_source_toggle'           => ( isset( $webinar_data->webinar_source_toggle ) ? $webinar_data->webinar_source_toggle : '' ),
                'webinar_iframe_source'           => ( isset( $webinar_data->webinar_iframe_source ) ? $webinar_data->webinar_iframe_source : '' ),
                'auto_action'                     => ( isset( $webinar_data->auto_action ) ? $webinar_data->auto_action : '' ),
                'auto_action_time'                => ( isset( $webinar_data->auto_action_time ) ? $webinar_data->auto_action_time : '' ),
                'auto_action_time_end'            => ( isset( $webinar_data->auto_action_time_end ) ? $webinar_data->auto_action_time_end : '' ),
                'additional_autoactions'          => ( property_exists( $webinar_data, 'additional_autoactions' ) && isset( $webinar_data->additional_autoactions ) ? maybe_unserialize( $webinar_data->additional_autoactions ) : '' ),
                'replay_order_time'               => ( isset( $webinar_data->replay_order_time ) ? $webinar_data->replay_order_time : '' ),
                'is_auto_login_enabled'           => $is_auto_login_enabled,
                'is_user_logged_in'               => $is_user_logged_in,
                'webinarignition_page'            => $webinarignition_page,
                'wp_timezone_string'              => wp_timezone_string(),
                'current_time'                    => current_time( 'mysql' ),
                'webinar_timezone_offset'         => get_option( 'gmt_offset' ),
                'webinar_is_multiple_cta_enabled' => WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ),
            ) );
            if ( isset( $webinar_data->custom_replay_js ) && !empty( $webinar_data->custom_replay_js ) ) {
                wp_add_inline_script( 'webinarignition_cookie_js', '(function ($) {' . $webinar_data->custom_replay_js . '})(jQuery);' );
            }
            if ( isset( $webinar_data->webinar_ld_share ) && 'off' !== $webinar_data->webinar_ld_share ) {
                wp_enqueue_script( 'webinarignition_linkedin_js' );
            }
            if ( webinarignition_should_use_videojs( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_video_js' );
            }
            /** ====================================
            			 *  FOOTER JS
            				==================================== */
            wp_enqueue_script( 'webinarignition_before_footer_js' );
            if ( 'hide' !== trim( $webinar_data->webinar_qa ) ) {
                wp_add_inline_script( 'webinarignition_before_footer_js', webinarignition_inline_js_file( array(WEBINARIGNITION_PATH . 'inc/lp/partials/fb_share_js.php', WEBINARIGNITION_PATH . 'inc/lp/partials/tw_share_js.php'), $webinar_data ), 'before' );
            }
            if ( 'modern' === $webinar_page_template ) {
                wp_enqueue_script( 'webinarignition_webinar_modern_js' );
                wp_enqueue_script( 'webinarignition_backup_js' );
            }
            wp_enqueue_script( 'webinarignition_webinar_cta_js' );
            wp_enqueue_script( 'webinarignition_after_footer_js' );
            wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, ( !empty( $lead_id ) ? $lead_id : '' ), 'replay' ), array(
                'webinar'               => $webinar_data,
                'additionalAutoactions' => array(),
                'trackingTags'          => array(),
                'webinarType'           => ( isset( $webinar_type ) ? esc_html( $webinar_type ) : 'live' ),
            ) ) );
            $after_footer_js = array();
            if ( webinarignition_is_auto( $webinar_data ) ) {
                wp_enqueue_script( 'webinarignition_auto_video_inline_js' );
                $lead_id = ( !empty( $leadinfo->ID ) ? $leadinfo->ID : '' );
                $is_auto_login_enabled = wp_validate_boolean( absint( get_option( 'webinarignition_registration_auto_login', 1 ) ) );
                $is_user_logged_in = is_user_logged_in();
                $is_preview_page = WebinarignitionManager::webinarignition_url_is_preview_page();
                $nonce = wp_create_nonce( 'webinarignition_mark_lead_status' );
                $webinar_id = $webinar_data->id;
                $auto_redirect_url = WebinarignitionManager::webinarignition_get_auto_redirect_url( $webinar_data );
                $auto_redirect_delay = ( isset( $webinar_data->auto_redirect_delay ) ? absint( $webinar_data->auto_redirect_delay ) : 0 );
                $individual_offset = ( !empty( $individual_offset ) ? $individual_offset : 0 );
                $lid = ( !empty( $_GET['lid'] ) ? sanitize_text_field( $_GET['lid'] ) : '' );
                $auto_video_length = ( !empty( $webinar_data->auto_video_length ) ? (int) $webinar_data->auto_video_length * 60 * 1000 : 0 );
                $should_use_videojs = webinarignition_should_use_videojs( $webinar_data );
                $languages = array(
                    'Video Player'                                                                                                       => esc_html__( 'Video Player', 'webinar-ignition' ),
                    'Play'                                                                                                               => esc_html__( 'Play', 'webinar-ignition' ),
                    'Pause'                                                                                                              => esc_html__( 'Pause', 'webinar-ignition' ),
                    'Replay'                                                                                                             => esc_html__( 'Replay', 'webinar-ignition' ),
                    'Current Time'                                                                                                       => esc_html__( 'Current Time', 'webinar-ignition' ),
                    'Duration'                                                                                                           => esc_html__( 'Duration', 'webinar-ignition' ),
                    'Remaining Time'                                                                                                     => esc_html__( 'Remaining Time', 'webinar-ignition' ),
                    'LIVE'                                                                                                               => esc_html__( 'LIVE', 'webinar-ignition' ),
                    'Seek to live, currently behind live'                                                                                => esc_html__( 'Seek to live, currently behind live', 'webinar-ignition' ),
                    'Seek to live, currently playing live'                                                                               => esc_html__( 'Seek to live, currently playing live', 'webinar-ignition' ),
                    'Loaded'                                                                                                             => esc_html__( 'Loaded', 'webinar-ignition' ),
                    'Progress'                                                                                                           => esc_html__( 'Progress', 'webinar-ignition' ),
                    'Fullscreen'                                                                                                         => esc_html__( 'Fullscreen', 'webinar-ignition' ),
                    'Non-Fullscreen'                                                                                                     => esc_html__( 'Exit Fullscreen', 'webinar-ignition' ),
                    'Mute'                                                                                                               => esc_html__( 'Mute', 'webinar-ignition' ),
                    'Unmute'                                                                                                             => esc_html__( 'Audio On', 'webinar-ignition' ),
                    'Audio Player'                                                                                                       => esc_html__( 'Audio Player', 'webinar-ignition' ),
                    'Caption Settings Dialog'                                                                                            => esc_html__( 'Caption Settings Dialog', 'webinar-ignition' ),
                    'Close'                                                                                                              => esc_html__( 'Close', 'webinar-ignition' ),
                    'Descriptions'                                                                                                       => esc_html__( 'Descriptions', 'webinar-ignition' ),
                    'Text'                                                                                                               => esc_html__( 'Text', 'webinar-ignition' ),
                    'White'                                                                                                              => esc_html__( 'White', 'webinar-ignition' ),
                    'Black'                                                                                                              => esc_html__( 'Black', 'webinar-ignition' ),
                    'Red'                                                                                                                => esc_html__( 'Red', 'webinar-ignition' ),
                    'Green'                                                                                                              => esc_html__( 'Green', 'webinar-ignition' ),
                    'Blue'                                                                                                               => esc_html__( 'Blue', 'webinar-ignition' ),
                    'Yellow'                                                                                                             => esc_html__( 'Yellow', 'webinar-ignition' ),
                    'Magenta'                                                                                                            => esc_html__( 'Magenta', 'webinar-ignition' ),
                    'Cyan'                                                                                                               => esc_html__( 'Cyan', 'webinar-ignition' ),
                    'Background'                                                                                                         => esc_html__( 'Background', 'webinar-ignition' ),
                    'Window'                                                                                                             => esc_html__( 'Window', 'webinar-ignition' ),
                    'Opacity'                                                                                                            => esc_html__( 'Opacity', 'webinar-ignition' ),
                    'Slider'                                                                                                             => esc_html__( 'Slider', 'webinar-ignition' ),
                    'Volume Level'                                                                                                       => esc_html__( 'Volume Level', 'webinar-ignition' ),
                    'Subtitles'                                                                                                          => esc_html__( 'Subtitles', 'webinar-ignition' ),
                    'Captions'                                                                                                           => esc_html__( 'Captions', 'webinar-ignition' ),
                    'Chapters'                                                                                                           => esc_html__( 'Chapters', 'webinar-ignition' ),
                    'Close Modal Dialog'                                                                                                 => esc_html__( 'Close Modal Dialog', 'webinar-ignition' ),
                    'Descriptions off'                                                                                                   => esc_html__( 'Descriptions off', 'webinar-ignition' ),
                    'Captions off'                                                                                                       => esc_html__( 'Captions off', 'webinar-ignition' ),
                    'Audio Track'                                                                                                        => esc_html__( 'Audio Track', 'webinar-ignition' ),
                    'You aborted the media playback'                                                                                     => esc_html__( 'You aborted the media playback', 'webinar-ignition' ),
                    'A network error caused the media download to fail part-way.'                                                        => esc_html__( 'A network error caused the media download to fail part-way.', 'webinar-ignition' ),
                    'The media could not be loaded, either because the server or network failed or because the format is not supported.' => esc_html__( 'The media could not be loaded, either because the server or network failed or because the format is not supported.', 'webinar-ignition' ),
                    'No compatible source was found for this media.'                                                                     => esc_html__( 'No compatible source was found for this media.', 'webinar-ignition' ),
                    'The media is encrypted and we do not have the keys to decrypt it.'                                                  => esc_html__( 'The media is encrypted and we do not have the keys to decrypt it.', 'webinar-ignition' ),
                    'Play Video'                                                                                                         => esc_html__( 'Play Video', 'webinar-ignition' ),
                    'Close'                                                                                                              => esc_html__( 'Close', 'webinar-ignition' ),
                );
                wp_localize_script( 'webinarignition_auto_video_inline_js', 'webinarParams', array(
                    'ajaxurl'               => admin_url( 'admin-ajax.php' ),
                    'is_auto_login_enabled' => $is_auto_login_enabled,
                    'is_preview_page'       => $is_preview_page,
                    'lead_id'               => $lead_id,
                    'webinar_id'            => $webinar_id,
                    'nonce'                 => $nonce,
                    'auto_redirect_url'     => $auto_redirect_url,
                    'auto_redirect_delay'   => $auto_redirect_delay,
                    'individual_offset'     => 0,
                    'lid'                   => $lid,
                    'is_user_logged_in'     => $is_user_logged_in,
                    'auto_video_length'     => $auto_video_length,
                    'should_use_videojs'    => $should_use_videojs,
                    'languages'             => $languages,
                ) );
            }
            $webinar_data = ( !empty( $webinar_data ) ? $webinar_data : get_query_var( 'webinar_data' ) );
            $webinarignition_page = ( !empty( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' ) );
            $webinar_type = ( webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );
            $tracking_tags_settings = ( isset( $webinar_data->tracking_tags ) ? $webinar_data->tracking_tags : array() );
            $lead_id = ( !empty( $leadinfo->ID ) ? $leadinfo->ID : '' );
            $is_replay_page = 'replay_custom' === $webinarignition_page || 'preview-replay' === $webinarignition_page || 'replay_page' === $webinarignition_page;
            $additional_autoactions_js = array();
            if ( 'evergreen' === $webinar_type ) {
                if ( 'time' === $webinar_data->auto_action && (!empty( $webinar_data->webinar_iframe_source ) || !empty( $webinar_data->auto_video_url ) || !empty( $webinar_data->auto_video_url2 )) ) {
                    $additional_autoactions = array();
                    if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && property_exists( $webinar_data, 'additional_autoactions' ) && !empty( $webinar_data->additional_autoactions ) ) {
                        $additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
                    }
                    // Additional logic to build $additional_autoactions_js
                    if ( 'evergreen' === $webinar_type ) {
                        if ( 'time' === trim( $webinar_data->auto_action ) && (!empty( $webinar_data->webinar_iframe_source ) || !empty( $webinar_data->auto_video_url ) || !empty( $webinar_data->auto_video_url2 )) ) {
                            $cta_position_default = 'outer';
                            $cta_position_allowed = 'outer';
                            $cta_position_overlay_allowed = 'overlay';
                            $additional_autoactions = array();
                            if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && property_exists( $webinar_data, 'additional_autoactions' ) && !empty( $webinar_data->additional_autoactions ) ) {
                                $additional_autoactions = maybe_unserialize( $webinar_data->additional_autoactions );
                            }
                            if ( !empty( $webinar_data->auto_action_time ) && (!empty( $webinar_data->auto_action_copy ) || !empty( $webinar_data->auto_action_btn_copy ) && !empty( $webinar_data->auto_action_url )) ) {
                                $webinar_main_auto_action = [
                                    'auto_action_time'     => $webinar_data->auto_action_time,
                                    'auto_action_time_end' => '',
                                    'auto_action_copy'     => '',
                                    'auto_action_btn_copy' => '',
                                    'auto_action_url'      => '',
                                    'replay_order_color'   => '#6BBA40',
                                ];
                                if ( !empty( $webinar_data->auto_action_time_end ) ) {
                                    $webinar_main_auto_action['auto_action_time_end'] = $webinar_data->auto_action_time_end;
                                }
                                if ( !empty( $webinar_data->replay_order_color ) ) {
                                    $webinar_main_auto_action['replay_order_color'] = $webinar_data->replay_order_color;
                                }
                                if ( !empty( $webinar_data->auto_action_copy ) ) {
                                    $webinar_main_auto_action['auto_action_copy'] = $webinar_data->auto_action_copy;
                                }
                                if ( !empty( $webinar_data->auto_action_btn_copy ) && !empty( $webinar_data->auto_action_url ) ) {
                                    $webinar_main_auto_action['auto_action_btn_copy'] = $webinar_data->auto_action_btn_copy;
                                    $webinar_main_auto_action['auto_action_url'] = $webinar_data->auto_action_url;
                                }
                                if ( !empty( $webinar_data->cta_position ) ) {
                                    $cta_position_default = $webinar_data->cta_position;
                                }
                                if ( $cta_position_default === $cta_position_allowed ) {
                                    $webinar_main_auto_action['cta_position'] = 'outer';
                                } else {
                                    $webinar_main_auto_action['cta_position'] = 'overlay';
                                }
                                if ( is_array( $additional_autoactions ) && !empty( $additional_autoactions ) ) {
                                    $additional_autoactions = array_merge( [$webinar_main_auto_action], $additional_autoactions );
                                } else {
                                    $additional_autoactions[] = $webinar_main_auto_action;
                                }
                            }
                            ksort( $additional_autoactions );
                            foreach ( $additional_autoactions as $index => $additional_autoaction ) {
                                $cta_position = $cta_position_default;
                                if ( !empty( $additional_autoaction['cta_position'] ) ) {
                                    $cta_position = $additional_autoaction['cta_position'];
                                }
                                if ( !empty( $additional_autoaction['auto_action_time'] ) ) {
                                    $auto_action_time_array = explode( ':', $additional_autoaction['auto_action_time'] );
                                    $delay = 10;
                                    if ( !empty( $auto_action_time_array[0] ) ) {
                                        $delay = $delay + $auto_action_time_array[0] * 60000;
                                    }
                                    if ( !empty( $auto_action_time_array[1] ) ) {
                                        $delay = $delay + absint( $auto_action_time_array[1] ) * 1000;
                                    }
                                    $start_delay = $delay;
                                    if ( $start_delay > 10 ) {
                                        $start_delay = $start_delay + 1000;
                                    }
                                    if ( empty( $additional_autoaction['auto_action_time_end'] ) ) {
                                        $delay = 0;
                                    } else {
                                        $auto_action_time_array = explode( ':', $additional_autoaction['auto_action_time_end'] );
                                        $delay = 0;
                                        if ( !empty( $auto_action_time_array[0] ) ) {
                                            $delay = $delay + $auto_action_time_array[0] * 60000;
                                        }
                                        if ( !empty( $auto_action_time_array[1] ) ) {
                                            $delay = $delay + $auto_action_time_array[1] * 1000;
                                        }
                                    }
                                    $end_delay = $delay;
                                    if ( $end_delay > 0 ) {
                                        $end_delay = $end_delay + 1000;
                                    }
                                    $cta_index = 'additional-' . $index;
                                    $additional_autoactions_js[] = [
                                        'index'       => $index,
                                        'end_delay'   => $end_delay,
                                        'start_delay' => $start_delay,
                                        'is_videojs'  => webinarignition_should_use_videojs( $webinar_data ),
                                    ];
                                }
                            }
                        }
                    }
                    $globalOffset = 0;
                    if ( 'evergreen' !== $webinar_type ) {
                        // live webinar
                        $timeStampNow = time();
                        $date_picked_timestamp = 0;
                        if ( class_exists( 'WiEventSchedule' ) ) {
                            $wi_dt_go2 = WiEventSchedule::from_campaign_live( $webinar_data );
                            $date_picked_timestamp = ( $wi_dt_go2 ? $wi_dt_go2->getTimestamp() : 0 );
                        } else {
                            $webinarDateTime = $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time;
                            $webinar_timezone = ( !empty( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : 'UTC' );
                            $date_picked = DateTime::createFromFormat( 'm-d-Y H:i', $webinarDateTime, new DateTimeZone($webinar_timezone) );
                            $date_picked_timestamp = ( is_object( $date_picked ) ? $date_picked->getTimestamp() : 0 );
                        }
                        $too_late_lockout_minutes = ( !empty( $webinar_data->too_late_lockout_minutes ) ? (int) $webinar_data->too_late_lockout_minutes * 60 : 3600 );
                        $offset = $timeStampNow - $date_picked_timestamp;
                        if ( 0 > $offset ) {
                            $offset = 0;
                        }
                        if ( !empty( $offset ) ) {
                            $globalOffset = $offset * 1000;
                        }
                    }
                }
            }
            $tracking_tags_timeouts = array();
            if ( WebinarignitionPowerups::webinarignition_is_multiple_cta_enabled( $webinar_data ) && !empty( $lead_id ) && !empty( $tracking_tags_settings ) && !$is_replay_page ) {
                foreach ( $tracking_tags_settings as $tracking_tag ) {
                    if ( empty( $tracking_tag['time'] ) || empty( $tracking_tag['name'] ) ) {
                        continue;
                    }
                    $time = $tracking_tag['time'];
                    $name = $tracking_tag['name'];
                    $slug = ( empty( $tracking_tag['slug'] ) ? '' : $tracking_tag['slug'] );
                    $pixel = ( empty( $tracking_tag['pixel'] ) ? '' : $tracking_tag['pixel'] );
                    $timedActionArray = explode( ':', $time );
                    $minutes = $timedActionArray[0];
                    if ( !is_numeric( $minutes ) ) {
                        $minutes = 0;
                    } else {
                        $minutes = (int) $minutes;
                    }
                    $seconds = 0;
                    if ( !empty( $timedActionArray[1] ) ) {
                        $seconds = $timedActionArray[1];
                        if ( !is_numeric( $seconds ) ) {
                            $seconds = 0;
                        } else {
                            $seconds = (int) $seconds;
                        }
                    }
                    $timedAction = $minutes * 60 + $seconds;
                    if ( empty( $timedAction ) ) {
                        continue;
                    }
                    $timedAction = $timedAction * 1000;
                    $time_array = array(
                        'timeout' => $timedAction,
                        'time'    => $time,
                        'name'    => $name,
                        'slug'    => $slug,
                    );
                    if ( !empty( $pixel ) ) {
                        $time_array['pixel'] = $pixel;
                    }
                    $tracking_tags_timeouts[] = $time_array;
                }
                //end foreach
            }
            //end if
            wp_localize_script( 'webinarignition_after_footer_js', 'webinarData', array_merge( webinarignition_master_switch_realtime_data( $webinar_data, $lead_id, ( isset( $webinarignition_page ) ? $webinarignition_page : get_query_var( 'webinarignition_page' ) ) ), array(
                'webinar'               => $webinar_data,
                'autoVideoLength'       => ( isset( $webinar_data->auto_video_length ) ? absint( $webinar_data->auto_video_length ) : 0 ),
                'ajaxurl'               => admin_url( 'admin-ajax.php' ),
                'additionalAutoactions' => $additional_autoactions_js,
                'additionalCTA'         => ( property_exists( $webinar_data, 'additional_autoactions' ) ? unserialize( $webinar_data->additional_autoactions ) : '' ),
                'trackingTags'          => $tracking_tags_timeouts,
                'leadId'                => esc_html( $lead_id ),
                'webinarType'           => esc_html( $webinar_type ),
                'webinarId'             => absint( $webinar_id ),
                'globalOffset'          => ( isset( $globalOffset ) ? $globalOffset : null ),
                'nonce'                 => wp_create_nonce( 'webinarignition_ajax_nonce' ),
            ) ) );
            wp_add_inline_script( 'webinarignition_after_footer_js', webinarignition_inline_js_file( $after_footer_js, $webinar_data ), 'before' );
            wp_enqueue_script( 'webinarignition_webinar_shared_js' );
            wp_localize_script( 'webinarignition_webinar_shared_js', 'wiJsObj', array(
                'ajaxurl'          => admin_url( 'admin-ajax.php' ),
                'someWrong'        => __( 'Something went wrong', 'webinar-ignition' ),
                'ajax_nonce'       => wp_create_nonce( 'webinarignition_ajax_nonce' ),
                'storage_timezone' => ( function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '' ),
                'webinar_lang'     => ( is_object( $webinar_data ) && !empty( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : get_locale() ),
            ) );
        }
        wp_enqueue_style( 'webinarignition_webinar_modern' );
        wp_enqueue_script( 'webinarignition_webinar_modern_js' );
        wp_enqueue_script( 'webinarignition_backup_js' );
    }

}
add_action( 'wp_enqueue_scripts', 'webinarignition_console_page_scripts', PHP_INT_MAX );
if ( !function_exists( 'webinarignition_console_page_scripts' ) ) {
    function webinarignition_console_page_scripts() {
        if ( 'console' === get_query_var( 'webinarignition_page' ) || isset( $_GET['console'] ) ) {
            $assets = WEBINARIGNITION_URL . 'inc/lp/';
            wp_enqueue_style(
                'webinarignition_foundation',
                $assets . 'css/foundation.css',
                array(),
                WEBINARIGNITION_VERSION
            );
            wp_enqueue_style(
                'webinarignition_stream',
                $assets . 'css/stream.css',
                array(),
                WEBINARIGNITION_VERSION
            );
            wp_enqueue_style(
                'webinarignition_font-awesome',
                $assets . 'css/font-awesome.min.css',
                array(),
                WEBINARIGNITION_VERSION
            );
            wp_enqueue_style(
                'webinarignition_colorpicker_css',
                WEBINARIGNITION_URL . 'css/colorpicker.css',
                array(),
                WEBINARIGNITION_VERSION
            );
            wp_enqueue_script( 'jquery' );
            wp_enqueue_script(
                'webinarignition_search',
                $assets . 'js/search.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_enqueue_script(
                'webinarignition_cookie',
                $assets . 'js/cookie.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_enqueue_script(
                'webinarignition_webinardata_after_js',
                $assets . 'js/webinar-data-after.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_enqueue_script(
                'webinarignition_polling',
                $assets . 'js/polling.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_enqueue_script(
                'webinarignition_colorpicker',
                WEBINARIGNITION_URL . 'inc/js/colorpicker.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
            wp_enqueue_script(
                'webinarignition_colorconversion',
                WEBINARIGNITION_URL . 'inc/js/colorconversion.js',
                array(),
                WEBINARIGNITION_VERSION,
                true
            );
        }
    }

}
if ( !function_exists( 'webinarignition_download_csv' ) ) {
    function webinarignition_download_csv(  $webinar_data, $webinar_id  ) {
        if ( empty( $_GET['csv_key'] ) ) {
            exit( 'Access denied' );
        }
        $csv_key = $_GET['csv_key'];
        if ( $csv_key !== $webinar_data->csv_key ) {
            exit( 'Access denied' );
        }
        global $wpdb;
        $table_db_name = $wpdb->prefix . 'webinarignition_questions';
        // Secure the query for selecting questions with status 'live' or 'done'
        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM {$table_db_name} WHERE app_id = %s AND status IN (%s, %s)",
            $webinar_id,
            'live',
            'done'
        ), OBJECT );
        // Secure the query for selecting answers
        $answers = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name} WHERE app_id = %s AND status = %s", $webinar_id, 'answer' ), OBJECT );
        $answers_by_qid = array();
        if ( !empty( $answers ) ) {
            foreach ( $answers as $answer ) {
                if ( !empty( $answer->parent_id ) ) {
                    $answers_by_qid[$answer->parent_id][] = $answer;
                }
            }
        }
        // CSV Header:
        header( 'Content-type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename=export_questions.csv' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        echo "﻿";
        // UTF-8 BOM for Excel
        echo esc_html__( 'Full Name, E-mail, Created, Status, Question, Answer', 'webinar-ignition' );
        echo "\n";
        foreach ( $results as $result ) {
            if ( 'deleted' === $result->status ) {
                continue;
            }
            echo esc_html( $result->name );
            echo ',';
            echo esc_html( $result->email );
            echo ',';
            echo esc_html( str_replace( ',', ' -', $result->created ) );
            echo ',';
            echo esc_html( $result->status );
            echo ',';
            echo '"' . esc_html( $result->question ) . '"';
            echo ',';
            if ( !empty( $answers_by_qid[$result->ID] ) ) {
                $answer_q = $answers_by_qid[$result->ID][0];
                if ( !empty( $answer_q->answer_text ) ) {
                    echo '"' . esc_html( $answer_q->answer_text ) . '"';
                } elseif ( !empty( $answer_q->answer ) ) {
                    echo '"' . esc_html( $answer_q->answer ) . '"';
                } else {
                    echo '';
                }
                unset($answers_by_qid[$result->ID][0]);
            } elseif ( !empty( $result->answer_text ) ) {
                echo '"' . esc_html( $result->answer_text ) . '"';
            } elseif ( !empty( $result->answer ) ) {
                echo '"' . esc_html( $result->answer ) . '"';
            } else {
                echo '';
            }
            echo "\n";
            if ( !empty( $answers_by_qid[$result->ID] ) ) {
                foreach ( $answers_by_qid[$result->ID] as $answer ) {
                    echo '';
                    echo ',';
                    echo '';
                    echo ',';
                    echo '';
                    echo ',';
                    echo '';
                    echo ',';
                    echo '';
                    echo ',';
                    if ( !empty( $answer->answer_text ) ) {
                        echo '"' . esc_html( $answer->answer_text ) . '"';
                    } elseif ( !empty( $answer->answer ) ) {
                        echo '"' . esc_html( $answer->answer ) . '"';
                    } else {
                        echo '';
                    }
                    echo "\n";
                }
                //end foreach
            }
            //end if
        }
        //end foreach
    }

}
// endregion
if ( !function_exists( 'webinarignition_do_late_lockout_redirect' ) ) {
    function webinarignition_do_late_lockout_redirect(  $webinar_data  ) {
        // TODO - Move conditional settings to WebinarignitionManager::webinarignition_get_webinar_data method
        $is_too_late_lockout_enabled = WebinarignitionPowerups::webinarignition_is_too_late_lockout_enabled( $webinar_data );
        if ( $is_too_late_lockout_enabled && (isset( $webinar_data->too_late_lockout ) && $webinar_data->too_late_lockout == 'show') && !empty( $webinar_data->too_late_lockout_minutes ) ) {
            $timeStampNow = time();
            $webinarDateTime = $webinar_data->webinar_date . ' ' . $webinar_data->webinar_start_time;
            if ( webinarignition_is_auto( $webinar_data ) ) {
                if ( !empty( $webinar_data->auto_timezone_custom && 'fixed' === $webinar_data->auto_timezone_type ) ) {
                    $date_picked = new DateTime($leadinfo->date_picked_and_live, new DateTimeZone($webinar_data->auto_timezone_custom));
                } else {
                    $date_picked = new DateTime($leadinfo->date_picked_and_live);
                }
            } else {
                if ( class_exists( 'WiEventSchedule' ) ) {
                    $wi_dt_ll = WiEventSchedule::from_campaign_live( $webinar_data );
                    $date_picked = ( $wi_dt_ll ? DateTime::createFromFormat( 'U', (string) $wi_dt_ll->getTimestamp() ) : null );
                } else {
                    $date_picked = DateTime::createFromFormat( 'm-d-Y H:i', $webinarDateTime, new DateTimeZone($webinar_data->webinar_timezone) );
                }
            }
            $too_late_lockout_minutes = $webinar_data->too_late_lockout_minutes * 60;
            $date_picked_timestamp = ( $date_picked instanceof DateTimeInterface ? $date_picked->getTimestamp() : 0 );
            $cutoffTime = $date_picked_timestamp + $too_late_lockout_minutes;
            if ( $timeStampNow > $cutoffTime ) {
                if ( 'registration_page' == $webinar_data->latecomer_redirection_type ) {
                    session_start();
                    $_SESSION['latecomer'] = true;
                    wp_safe_redirect( $webinar_data->webinar_permalink );
                    exit;
                } elseif ( !empty( $webinar_data->too_late_redirect_url ) ) {
                    wp_safe_redirect( $webinar_data->too_late_redirect_url );
                    exit;
                } else {
                    wp_safe_redirect( $webinar_data->webinar_permalink );
                    exit;
                }
            }
        }
        //end if
    }

}
//end if
/**
 * Overriding Advanced Iframe plugin single content page
 *
 * This function will override the single content page if post type is "ai_content_page"
 * to avoid printing any unnecessary page template contents (i.e. header, footer, sidebars etc.)
 * for WebinarIgnition CTAs
 */
if ( !function_exists( 'wi_aiframe_single_template_cb' ) ) {
    add_filter( 'single_template', 'wi_aiframe_single_template_cb' );
    function wi_aiframe_single_template_cb(  $single  ) {
        global $post;
        if ( !empty( $post ) && isset( $post->post_type ) && 'ai_content_page' === $post->post_type ) {
            $single_template_file_path = WEBINARIGNITION_PATH . 'inc/lp/partials/single-ai-content-page-template.php';
            if ( file_exists( $single_template_file_path ) ) {
                return apply_filters( 'wi_aiframe_single_template_path', $single_template_file_path );
            }
        }
        return $single;
    }

}
if ( !function_exists( 'wi_strip_legacy_aiframe_wpadminbar_css' ) ) {
    add_filter( 'the_content', 'wi_strip_legacy_aiframe_wpadminbar_css', 5 );
    /**
     * Remove legacy Advanced-iFrame wpadminbar hide CSS blocks from stored CTA temp pages.
     *
     * @param string $content Post content.
     * @return string
     */
    function wi_strip_legacy_aiframe_wpadminbar_css(  $content  ) {
        if ( !is_singular( 'ai_content_page' ) ) {
            return $content;
        }
        $content = preg_replace( '/<style>\\s*#wpadminbar\\s*\\{\\s*display\\s*:\\s*none\\s*!important;\\s*\\}\\s*<\\/style>\\s*/i', '', $content );
        $content = preg_replace( '/<style>\\s*<\\/style>\\s*/i', '', $content );
        return $content;
    }

}
if ( !function_exists( 'webinarignition_footer' ) ) {
    function webinarignition_footer(  $webinar_data  ) {
        if ( empty( $webinar_data->footer_code ) ) {
            return;
        }
        global $allowedposttags;
        $tags_footer_code = webinarignition_extract_tags( $webinar_data->footer_code );
        $merged_tags = webinarignition_merge_allowed_tags( $allowedposttags, $tags_footer_code );
        echo wp_kses( $webinar_data->footer_code, $merged_tags );
    }

}
if ( !function_exists( 'webinarignition_extract_tags' ) ) {
    function webinarignition_extract_tags(  $html  ) {
        $dom = new DOMDocument();
        // Suppress warnings due to malformed HTML
        libxml_use_internal_errors( true );
        $dom->loadHTML( $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
        libxml_clear_errors();
        $result = [];
        foreach ( $dom->getElementsByTagName( '*' ) as $element ) {
            $tagName = $element->nodeName;
            $attributes = [];
            foreach ( $element->attributes as $attr ) {
                $attributes[$attr->name] = true;
                // Set attribute name as key with 'true' as value
            }
            // If the tag doesn't exist in the result, initialize it
            if ( !isset( $result[$tagName] ) ) {
                $result[$tagName] = $attributes;
            } else {
                // Merge attributes if the tag already exists
                $result[$tagName] = array_merge( $result[$tagName], $attributes );
            }
        }
        return $result;
    }

}
if ( !function_exists( 'webinarignition_merge_allowed_tags' ) ) {
    function webinarignition_merge_allowed_tags(  $wp_tags, $custom_tags  ) {
        $mergedResult = $wp_tags;
        foreach ( $custom_tags as $tag => $attributes ) {
            if ( !isset( $mergedResult[$tag] ) ) {
                $mergedResult[$tag] = $attributes;
            } else {
                $mergedResult[$tag] = array_merge( $mergedResult[$tag], $attributes );
            }
        }
        ksort( $mergedResult );
        return $mergedResult;
    }

}
// Add a test function that can be called via AJAX
if ( !function_exists( 'webinarignition_test_theme_switching' ) ) {
    function webinarignition_test_theme_switching() {
        if ( !current_user_can( 'manage_options' ) || !check_ajax_referer( 'webinarignition_ajax_nonce', 'security', false ) ) {
            wp_send_json_error( 'Unauthorized' );
        }
        $post_id = ( isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : null );
        $debug_info = webinarignition_debug_multi_theme( $post_id );
        // Try to force theme switching
        $is_registration_page = ( $post_id ? (bool) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) : false );
        if ( $is_registration_page ) {
            $target_theme = 'twentytwentyfive';
            $current_theme = get_stylesheet();
            // Ensure theme exists
            if ( !wp_get_theme( $target_theme )->exists() ) {
                webinarignition_install_theme( $target_theme );
            }
            // Force switch theme minimally
            webinarignition_minimal_theme_switch( $target_theme );
            $debug_info['forced_switch'] = true;
            $debug_info['from_theme'] = $current_theme;
            $debug_info['to_theme'] = $target_theme;
        }
        wp_send_json_success( $debug_info );
    }

    add_action( 'wp_ajax_webinarignition_test_theme_switching', 'webinarignition_test_theme_switching' );
}
// Add admin menu item for testing theme switching
if ( !function_exists( 'webinarignition_add_theme_test_menu' ) ) {
    function webinarignition_add_theme_test_menu() {
        if ( current_user_can( 'manage_options' ) ) {
            add_submenu_page(
                'webinarignition',
                'Theme Test',
                'Theme Test',
                'manage_options',
                'webinarignition-theme-test',
                'webinarignition_theme_test_page'
            );
        }
    }

    add_action( 'admin_menu', 'webinarignition_add_theme_test_menu' );
}
// Theme test page
if ( !function_exists( 'webinarignition_theme_test_page' ) ) {
    function webinarignition_theme_test_page() {
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<div class="wrap">';
        echo '<h1>WebinarIgnition Theme Test</h1>';
        // Get all registration pages
        $registration_pages = get_posts( array(
            'post_type'      => 'page',
            'meta_key'       => 'webinarignitionx_webinar_id',
            'meta_compare'   => 'EXISTS',
            'posts_per_page' => -1,
        ) );
        if ( empty( $registration_pages ) ) {
            echo '<p>No registration pages found. Create a webinar first to test theme switching.</p>';
        } else {
            echo '<h2>Registration Pages Found:</h2>';
            echo '<table class="wp-list-table widefat fixed striped">';
            echo '<thead><tr><th>Page Title</th><th>Webinar ID</th><th>Current Theme</th><th>Actions</th></tr></thead>';
            echo '<tbody>';
            foreach ( $registration_pages as $page ) {
                $webinar_id = get_post_meta( $page->ID, 'webinarignitionx_webinar_id', true );
                $current_theme = get_stylesheet();
                echo '<tr>';
                echo '<td><a href="' . esc_url_raw( get_permalink( $page->ID ) ) . '" target="_blank">' . esc_html( $page->post_title ) . '</a></td>';
                echo '<td>' . esc_html( $webinar_id ) . '</td>';
                echo '<td>' . esc_html( $current_theme ) . '</td>';
                echo '<td>';
                echo '<button class="button test-theme-switch" data-post-id="' . esc_html( $page->ID ) . '">Test Theme Switch</button> ';
                echo '<a href="' . esc_url_raw( get_permalink( $page->ID ) ) . '" target="_blank" class="button">View Page</a>';
                echo '</td>';
                echo '</tr>';
            }
            echo '</tbody></table>';
        }
        // Debug info
        echo '<h2>Debug Information:</h2>';
        echo '<div id="debug-info">';
        $debug_info = webinarignition_debug_multi_theme();
        echo '<pre>' . esc_html( print_r( $debug_info, true ) ) . '</pre>';
        echo '</div>';
        // JavaScript for testing
        echo '<script>
		jQuery(document).ready(function($) {
			$(".test-theme-switch").click(function() {
				var postId = $(this).data("post-id");
				var button = $(this);
				
				button.prop("disabled", true).text("Testing...");
				
				$.post(ajaxurl, {
					action: "webinarignition_test_theme_switching",
					post_id: postId,
					security: "' . esc_html( wp_create_nonce( 'webinarignition_ajax_nonce' ) ) . '"
				}, function(response) {
					if (response.success) {
						$("#debug-info").html("<pre>" + JSON.stringify(response.data, null, 2) + "</pre>");
						alert("Theme switch test completed. Check debug info below.");
					} else {
						alert("Test failed: " + response.data);
					}
					button.prop("disabled", false).text("Test Theme Switch");
				});
			});
		});
		</script>';
        echo '</div>';
    }

}
// DISABLED - Final fallback was causing conflicts
if ( false && !function_exists( 'webinarignition_final_theme_switch' ) ) {
    function webinarignition_final_theme_switch() {
        // Only run on frontend
        if ( is_admin() ) {
            return;
        }
        // Check if this is a registration page
        if ( is_singular( 'page' ) ) {
            global $post;
            if ( $post && get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) ) {
                if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( (int) $post->ID ) ) {
                    return;
                }
                // GB SC modes: user provides own layout — never switch theme.
                if ( function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
                    $_wi_fts_cid = (int) get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
                    if ( $_wi_fts_cid > 0 && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post->ID, $_wi_fts_cid ) ) ) {
                        return;
                    }
                }
                // This is a registration page, ensure theme switching
                if ( webinarignition_is_multi_theme_enabled() ) {
                    $target_theme = 'twentytwentyfive';
                    $current_theme = get_stylesheet();
                    // If not already using the target theme
                    if ( $current_theme !== $target_theme ) {
                        // Ensure theme exists
                        if ( !wp_get_theme( $target_theme )->exists() ) {
                            webinarignition_install_theme( $target_theme );
                        }
                        // Get best available theme
                        $theme_to_use = webinarignition_get_registration_theme();
                        // Apply theme switch safely
                        webinarignition_apply_safe_theme_filters( $theme_to_use );
                    }
                }
            }
        }
    }

    // Hook this as early as possible but after post is available
    add_action( 'wp', 'webinarignition_final_theme_switch', PHP_INT_MAX );
    add_action( 'template_redirect', 'webinarignition_final_theme_switch', PHP_INT_MAX );
}
// Enhanced theme switching for Site Editor compatibility
if ( !function_exists( 'webinarignition_force_theme_for_site_editor' ) ) {
    function webinarignition_force_theme_for_site_editor() {
        if ( !is_admin() ) {
            return;
        }
        // Log every time this function is called
        $current_action = current_action();
        $request_uri = $_SERVER['REQUEST_URI'] ?? 'unknown';
        // Check if this is a Site Editor request
        $is_site_editor = false;
        if ( isset( $_SERVER['REQUEST_URI'] ) ) {
            $request_uri = $_SERVER['REQUEST_URI'];
            if ( strpos( $request_uri, 'site-editor.php' ) !== false ) {
                $is_site_editor = true;
            }
        }
        if ( !$is_site_editor ) {
            return;
        }
        // Check if we're editing a template or a specific page
        $is_template_editing = false;
        $is_registration_page = false;
        if ( isset( $_GET['p'] ) && strpos( $_GET['p'], '/wp_template/' ) !== false ) {
            // This is template editing - check if it's for Twenty Twenty-Five
            $template_path = $_GET['p'];
            if ( strpos( $template_path, 'twentytwentyfive' ) !== false ) {
                $is_template_editing = true;
                $is_registration_page = true;
                // Allow template editing for Twenty Twenty-Five
            }
        } elseif ( isset( $_GET['postId'] ) ) {
            // This is specific page editing
            $post_id = intval( $_GET['postId'] );
            $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
            $is_registration_page = !empty( $webinar_id );
        }
        if ( !$is_registration_page ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !webinarignition_is_multi_theme_enabled() ) {
            return;
        }
        // Get post ID from Site Editor parameters
        $post_id = null;
        if ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
        } elseif ( isset( $_GET['p'] ) ) {
            // Handle encoded post parameter
            $post_path = urldecode( $_GET['p'] );
            if ( strpos( $post_path, '/' ) !== false ) {
                $path_parts = explode( '/', trim( $post_path, '/' ) );
                $slug = end( $path_parts );
                $post = get_page_by_path( $slug );
                if ( $post ) {
                    $post_id = $post->ID;
                }
            }
        }
        if ( !$post_id ) {
            return;
        }
        // Double-check that this is a registration page
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( empty( $webinar_id ) ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        if ( $current_theme !== $target_theme ) {
            try {
                webinarignition_download_twenty_twenty_five_theme();
            } catch ( Exception $e ) {
                return;
            }
            // Apply theme switching for Site Editor
            add_filter( 'stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'pre_option_stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'pre_option_template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            // Set globals
            $GLOBALS['wp_stylesheet'] = $target_theme;
            $GLOBALS['wp_template'] = $target_theme;
            // Clear theme cache
            global $wp_theme_directories;
            $GLOBALS['wp_theme_directories'] = search_theme_directories();
            wp_clean_themes_cache();
        } else {
        }
    }

    /*
    	add_action( 'current_screen', 'webinarignition_force_theme_for_site_editor' );
    	add_action( 'admin_init', 'webinarignition_force_theme_for_site_editor' );
    	add_action( 'load-site-editor.php', 'webinarignition_force_theme_for_site_editor' );
    	add_action( 'admin_head', 'webinarignition_force_theme_for_site_editor' );
    	add_action( 'admin_enqueue_scripts', 'webinarignition_force_theme_for_site_editor' );
    */
}
// DISABLED - Enhanced theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_enhanced_registration_theme_switch' ) ) {
    function webinarignition_enhanced_registration_theme_switch() {
        if ( !webinarignition_is_multi_theme_enabled() ) {
            return;
        }
        $should_switch = false;
        $post_id = null;
        if ( is_admin() ) {
            if ( isset( $_GET['post'] ) ) {
                $post_id = intval( $_GET['post'] );
            } elseif ( isset( $_GET['postId'] ) ) {
                $post_id = intval( $_GET['postId'] );
            }
        } else {
            if ( is_singular( 'page' ) ) {
                global $post;
                $post_id = ( $post ? $post->ID : get_the_ID() );
            }
        }
        if ( $post_id ) {
            $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
            $should_switch = (bool) $is_registration_page;
        }
        if ( !$should_switch ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        if ( $current_theme === $target_theme ) {
            return;
        }
        try {
            webinarignition_download_twenty_twenty_five_theme();
        } catch ( Exception $e ) {
            $target_theme = webinarignition_get_registration_theme();
        }
        if ( $target_theme !== $current_theme ) {
            // Apply theme switch safely
            webinarignition_apply_safe_theme_filters( $target_theme );
            global $wp_theme_directories;
            $GLOBALS['wp_theme_directories'] = search_theme_directories();
            wp_clean_themes_cache();
            $context = ( is_admin() ? 'admin' : 'frontend' );
        }
    }

    add_action( 'init', 'webinarignition_enhanced_registration_theme_switch', 1 );
    add_action( 'setup_theme', 'webinarignition_enhanced_registration_theme_switch', 1 );
    add_action( 'wp', 'webinarignition_enhanced_registration_theme_switch', 1 );
    add_action( 'template_redirect', 'webinarignition_enhanced_registration_theme_switch', 1 );
    add_action( 'current_screen', 'webinarignition_enhanced_registration_theme_switch', 1 );
}
// DISABLED - REST API theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_rest_theme_switch' ) ) {
    function webinarignition_rest_theme_switch(  $request  ) {
        // Check if request is valid
        if ( !$request || !is_object( $request ) || !method_exists( $request, 'get_param' ) ) {
            return;
        }
        $post_id = $request->get_param( 'id' );
        if ( !$post_id ) {
            return;
        }
        $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !$is_registration_page || !webinarignition_is_multi_theme_enabled() ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        if ( $current_theme !== $target_theme ) {
            try {
                webinarignition_download_twenty_twenty_five_theme();
            } catch ( Exception $e ) {
                $target_theme = webinarignition_get_registration_theme();
            }
            // Apply theme switch safely
            webinarignition_apply_safe_theme_filters( $target_theme );
        }
    }

    // Only hook into REST API if we're actually in a REST context
    add_action( 'rest_api_init', function () {
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            add_action(
                'rest_pre_dispatch',
                'webinarignition_rest_theme_switch',
                10,
                1
            );
        }
    } );
}
// DISABLED - Query-level theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_query_theme_switch' ) ) {
    function webinarignition_query_theme_switch(  $query  ) {
        // Check if WordPress functions are available
        if ( !function_exists( 'get_option' ) || !function_exists( 'get_post_meta' ) || !function_exists( 'is_admin' ) ) {
            return;
        }
        // Only run on main query and frontend
        if ( !$query || !is_object( $query ) || !method_exists( $query, 'is_main_query' ) || !$query->is_main_query() || is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Check if this is a page query
        if ( !$query->is_page() && !$query->is_singular( 'page' ) ) {
            return;
        }
        $post_id = null;
        // Try to get post ID from query
        if ( $query->get( 'page_id' ) ) {
            $post_id = intval( $query->get( 'page_id' ) );
        } elseif ( $query->get( 'pagename' ) ) {
            $post = get_page_by_path( $query->get( 'pagename' ) );
            $post_id = ( $post ? $post->ID : null );
        } elseif ( isset( $query->queried_object_id ) ) {
            $post_id = intval( $query->queried_object_id );
        }
        if ( !$post_id ) {
            return;
        }
        // Check if this is a registration page
        $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !$is_registration_page ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        $current_theme = get_option( 'stylesheet' );
        if ( $current_theme === $target_theme ) {
            return;
        }
        // Force theme switch at query level safely
        webinarignition_apply_safe_theme_filters( $target_theme );
        // Update theme-related globals immediately
        global $wp_theme_directories;
        $GLOBALS['wp_theme_directories'] = search_theme_directories();
        // Clear theme cache
        wp_clean_themes_cache();
    }

    // Hook into WordPress query parsing
    add_action( 'parse_query', 'webinarignition_query_theme_switch', 1 );
    add_action( 'pre_get_posts', 'webinarignition_query_theme_switch', 1 );
}
// DISABLED - Request-level theme switching was causing conflicts
if ( false && !function_exists( 'webinarignition_request_theme_switch' ) ) {
    function webinarignition_request_theme_switch(  $query_vars  ) {
        // Check if WordPress functions are available
        if ( !function_exists( 'get_option' ) || !function_exists( 'get_post_meta' ) || !function_exists( 'is_admin' ) ) {
            return $query_vars;
        }
        // Skip if in admin (except Site Editor)
        if ( is_admin() && !(isset( $_GET['postId'] ) || strpos( $_SERVER['REQUEST_URI'], 'site-editor' ) !== false) ) {
            return $query_vars;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return $query_vars;
        }
        $post_id = null;
        // Try to determine post ID from query vars
        if ( isset( $query_vars['page_id'] ) ) {
            $post_id = intval( $query_vars['page_id'] );
        } elseif ( isset( $query_vars['pagename'] ) ) {
            $post = get_page_by_path( $query_vars['pagename'] );
            $post_id = ( $post ? $post->ID : null );
        } elseif ( isset( $query_vars['name'] ) ) {
            $post = get_page_by_path( $query_vars['name'] );
            $post_id = ( $post ? $post->ID : null );
        }
        if ( !$post_id ) {
            return $query_vars;
        }
        // Check if this is a registration page
        $is_registration_page = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !$is_registration_page ) {
            return $query_vars;
        }
        $target_theme = 'twentytwentyfive';
        // Apply theme switch safely
        webinarignition_apply_safe_theme_filters( $target_theme );
        return $query_vars;
    }

    // Hook into WordPress request parsing - very early
    add_filter( 'request', 'webinarignition_request_theme_switch', 1 );
}
// Debug function to check theme switching status
if ( !function_exists( 'webinarignition_debug_theme_status' ) ) {
    function webinarignition_debug_theme_status() {
        // Check if WordPress functions are available
        if ( !function_exists( 'current_user_can' ) || !function_exists( 'get_option' ) ) {
            return;
        }
        if ( !current_user_can( 'manage_options' ) ) {
            return;
        }
        global $post;
        $debug_info = array(
            'current_theme'        => get_stylesheet(),
            'template_theme'       => get_template(),
            'post_id'              => ( $post ? $post->ID : 'No post' ),
            'is_registration_page' => ( $post ? (bool) get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) : false ),
            'multi_theme_enabled'  => get_option( 'webinarignition_multi_theme_enabled', true ),
            'is_admin'             => is_admin(),
            'is_singular_page'     => is_singular( 'page' ),
            'request_uri'          => $_SERVER['REQUEST_URI'],
            'active_filters'       => array(
                'stylesheet'            => has_filter( 'stylesheet' ),
                'template'              => has_filter( 'template' ),
                'pre_option_stylesheet' => has_filter( 'pre_option_stylesheet' ),
                'pre_option_template'   => has_filter( 'pre_option_template' ),
            ),
            'body_class'           => get_body_class(),
        );
        // Also add to HTML for easy viewing
        if ( !is_admin() && current_user_can( 'manage_options' ) ) {
            echo '<!-- WebinarIgnition Theme Debug: ' . esc_html( print_r( $debug_info, true ) ) . ' -->';
        }
    }

    // Hook into multiple points to debug
    add_action( 'wp_head', 'webinarignition_debug_theme_status' );
    add_action( 'wp_footer', 'webinarignition_debug_theme_status' );
}
// STEP 1: Ultra-early theme interception - before WordPress loads any theme
if ( !function_exists( 'webinarignition_intercept_theme_loading' ) ) {
    function webinarignition_intercept_theme_loading() {
        // Only run on frontend to avoid admin interference
        // Also avoid AJAX and cron requests
        if ( is_admin() || wp_doing_ajax() || defined( 'DOING_CRON' ) ) {
            return;
        }
        if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
            return;
        }
        // Additional safety check - don't run if we're in wp-admin directory
        if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], '/wp-admin/' ) !== false ) {
            return;
        }
        // FSE themes (Blocksy, Kadence, TT25, etc.) handle block templates natively — no TT25 override needed.
        // Uses WP_CONTENT_DIR directly since get_theme_root() may not be ready at muplugins_loaded.
        $stylesheet = get_option( 'stylesheet' );
        if ( $stylesheet && file_exists( WP_CONTENT_DIR . '/themes/' . $stylesheet . '/theme.json' ) ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        $post = null;
        $is_registration_page = false;
        // Handle Site Editor requests
        if ( webinarignition_is_site_editor_request() ) {
            if ( isset( $_GET['postId'] ) ) {
                $post_id = intval( $_GET['postId'] );
                $post = get_post( $post_id );
            } elseif ( isset( $_GET['p'] ) ) {
                $post_path = urldecode( $_GET['p'] );
                $post_path = trim( $post_path, '/' );
                $post = get_page_by_path( $post_path );
            }
        } else {
            // Handle frontend requests
            $request_uri = ( isset( $_SERVER['REQUEST_URI'] ) ? trim( wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '' );
            if ( !empty( $request_uri ) && function_exists( 'get_page_by_path' ) ) {
                $post = get_page_by_path( $request_uri );
                if ( !$post ) {
                    $post = get_page_by_path( rtrim( $request_uri, '/' ) );
                }
            }
        }
        // Check if this is a registration page
        if ( $post && function_exists( 'get_post_meta' ) ) {
            if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( (int) $post->ID ) ) {
                return;
            }
            $webinar_id = get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
            $is_registration_page = !empty( $webinar_id );
        }
        if ( !$is_registration_page ) {
            return;
        }
        // FORCE Twenty Twenty-Five theme - override WordPress core theme loading
        $target_theme = 'twentytwentyfive';
        // Override theme options at the database level
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_current_theme', function () use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
        }, PHP_INT_MAX );
        // Override theme functions
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Override theme directory
        add_filter( 'theme_root', function ( $theme_root ) use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get_theme_root() : $theme_root );
        }, PHP_INT_MAX );
        // Force theme switch in globals
        global $wp_theme_directories;
        $GLOBALS['wp_theme_directories'] = search_theme_directories();
    }

    // Hook at the earliest possible point
    add_action( 'muplugins_loaded', 'webinarignition_intercept_theme_loading', 1 );
    add_action( 'plugins_loaded', 'webinarignition_intercept_theme_loading', 1 );
}
// STEP 2: Confirmation and final theme switching
if ( !function_exists( 'webinarignition_confirm_registration_theme' ) ) {
    function webinarignition_confirm_registration_theme() {
        // Only run on frontend to avoid admin interference
        // Also avoid AJAX and cron requests
        if ( is_admin() || wp_doing_ajax() || defined( 'DOING_CRON' ) ) {
            return;
        }
        if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
            return;
        }
        // Additional safety check - don't run if we're in wp-admin directory
        if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], '/wp-admin/' ) !== false ) {
            return;
        }
        // Native storefront (TT5, Blocksy, …) — do not apply TT25 override here.
        if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        $post = null;
        // Handle Site Editor requests
        if ( webinarignition_is_site_editor_request() ) {
            // Get post from Site Editor parameters
            if ( isset( $_GET['postId'] ) ) {
                $post_id = intval( $_GET['postId'] );
                $post = get_post( $post_id );
            } elseif ( isset( $_GET['p'] ) ) {
                $post_path = urldecode( $_GET['p'] );
                $post_path = trim( $post_path, '/' );
                $post = get_page_by_path( $post_path );
            }
        } else {
            // Handle frontend requests
            if ( !is_singular( 'page' ) ) {
                return;
            }
            global $post;
        }
        if ( !$post ) {
            return;
        }
        if ( function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( (int) $post->ID ) ) {
            return;
        }
        // Check if this is a registration page
        $webinar_id = get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
        if ( empty( $webinar_id ) ) {
            return;
        }
        // Force Twenty Twenty-Five theme
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        // Apply theme switching with maximum priority
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Update theme directories
        global $wp_theme_directories;
        $GLOBALS['wp_theme_directories'] = search_theme_directories();
    }

    // Hook when WordPress has loaded and post is available
    add_action( 'wp', 'webinarignition_confirm_registration_theme', 1 );
}
// STEP 3: Template-level enforcement (final safety net)
if ( !function_exists( 'webinarignition_enforce_registration_template' ) ) {
    function webinarignition_enforce_registration_template(  $template  ) {
        // Only run on frontend to avoid admin interference
        if ( is_admin() ) {
            return $template;
        }
        if ( function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request() ) {
            return $template;
        }
        // Native storefront — never force TT25 override on it.
        if ( webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
            return $template;
        }
        $post = null;
        // Handle Site Editor requests
        if ( webinarignition_is_site_editor_request() ) {
            // Get post from Site Editor parameters
            if ( isset( $_GET['postId'] ) ) {
                $post_id = intval( $_GET['postId'] );
                $post = get_post( $post_id );
            } elseif ( isset( $_GET['p'] ) ) {
                $post_path = urldecode( $_GET['p'] );
                $post_path = trim( $post_path, '/' );
                $post = get_page_by_path( $post_path );
            }
        } else {
            // Handle frontend requests
            if ( !is_singular( 'page' ) ) {
                return $template;
            }
            global $post;
        }
        if ( !$post ) {
            return $template;
        }
        // Check if this is a registration page (not a dedicated TY page — Site Editor uses normal theme).
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( (int) $post->ID ) ) {
            return $template;
        }
        // On the frontend, webinarignition_template_include (priority 10) already selected the
        // correct WI template. Overriding here with TT25 causes a double-render on classic
        // themes (Astra, GeneratePress, etc.). Only enforce TT25 in Site Editor context.
        if ( !webinarignition_is_site_editor_request() ) {
            return $template;
        }
        // Force Twenty Twenty-Five theme one more time (Site Editor only)
        $target_theme = 'twentytwentyfive';
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Try to get the correct template from Twenty Twenty-Five
        $theme_obj = wp_get_theme( $target_theme );
        if ( $theme_obj->exists() ) {
            $theme_root = $theme_obj->get_theme_root();
            $theme_template = $theme_root . '/' . $target_theme . '/index.php';
            if ( file_exists( $theme_template ) ) {
                return $theme_template;
            }
        }
        return $template;
    }

    // Hook into template loading as final enforcement
    add_filter( 'template_include', 'webinarignition_enforce_registration_template', PHP_INT_MAX );
}
// Debug: Show theme switching status
if ( !function_exists( 'webinarignition_show_theme_status' ) ) {
    function webinarignition_show_theme_status() {
        // Only show for admins on frontend
        if ( is_admin() || !current_user_can( 'manage_options' ) ) {
            return;
        }
        global $post;
        $current_theme = get_stylesheet();
        $is_registration_page = false;
        if ( $post ) {
            $webinar_id = get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
            $is_registration_page = !empty( $webinar_id );
        }
        // Show debug info in HTML comment
        echo "<!-- WebinarIgnition Debug:\n";
        echo 'Theme: ' . esc_html( $current_theme ) . "\n";
        echo 'Post ID: ' . esc_html( ( $post ? $post->ID : 'None' ) ) . "\n";
        echo "Registration Page: " . (( $is_registration_page ? 'YES' : 'NO' )) . "\n";
        echo "Expected: " . (( $is_registration_page ? 'twentytwentyfive' : 'astra' )) . "\n";
        echo "-->\n";
        // Visual indicator for registration pages
        if ( $is_registration_page ) {
            $status_color = ( $current_theme === 'twentytwentyfive' ? 'green' : 'red' );
            $status_text = ( $current_theme === 'twentytwentyfive' ? 'SUCCESS' : 'FAILED' );
        }
    }

    add_action( 'wp_head', 'webinarignition_show_theme_status' );
}
// Admin theme switching for Block Editor and Site Editor
if ( !function_exists( 'webinarignition_admin_theme_switch' ) ) {
    function webinarignition_admin_theme_switch() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        $post = null;
        $is_registration_page = false;
        // Method 1: Check for post being edited in Block Editor
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
            $post = get_post( $post_id );
        } elseif ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
            $post = get_post( $post_id );
        } elseif ( isset( $_GET['p'] ) ) {
            $post_path = urldecode( $_GET['p'] );
            $post_path = trim( $post_path, '/' );
            $post = get_page_by_path( $post_path );
        }
        // Check if this is a WI funnel page that needs the TT25 editor bridge (exclude dedicated TY).
        if ( $post ) {
            $is_registration_page = wi_should_enforce_tt25_in_block_editor_for_post_id( (int) $post->ID );
        }
        if ( !$is_registration_page ) {
            return;
        }
        // Force Twenty Twenty-Five theme for admin editors
        $target_theme = 'twentytwentyfive';
        // Apply theme switching with maximum priority
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Update theme directories for admin
        global $wp_theme_directories;
        $GLOBALS['wp_theme_directories'] = search_theme_directories();
        // Clear theme cache
        wp_clean_themes_cache();
    }

    // Hook into multiple admin initialization points
    add_action( 'admin_init', 'webinarignition_admin_theme_switch', 1 );
    add_action( 'current_screen', 'webinarignition_admin_theme_switch', 1 );
    add_action( 'load-post.php', 'webinarignition_admin_theme_switch', 1 );
    add_action( 'load-post-new.php', 'webinarignition_admin_theme_switch', 1 );
}
// STEP 0: Immediate theme override - runs as soon as this file loads
// Only run on frontend, never in admin to avoid interfering with admin functionality
// Also check if we're in a WordPress AJAX request to avoid interference
if ( !is_admin() && !wp_doing_ajax() && !defined( 'DOING_CRON' ) && !(function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request()) ) {
    // Check if this might be a registration page request
    $request_uri = ( isset( $_SERVER['REQUEST_URI'] ) ? trim( wp_parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' ) : '' );
    if ( !empty( $request_uri ) ) {
        // Try to detect registration page immediately
        $is_likely_registration = false;
        // Quick database check if functions are available
        if ( function_exists( 'get_page_by_path' ) && function_exists( 'get_post_meta' ) ) {
            $post = get_page_by_path( $request_uri );
            if ( !$post ) {
                $post = get_page_by_path( rtrim( $request_uri, '/' ) );
            }
            if ( $post ) {
                $is_likely_registration = ( function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' ) ? wi_should_enforce_tt25_in_block_editor_for_post_id( (int) $post->ID ) : !empty( get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true ) ) );
            }
        }
        // If this is a registration page, force theme switch immediately
        if ( $is_likely_registration ) {
            $target_theme = 'twentytwentyfive';
            // Override WordPress theme loading at the most fundamental level
            add_filter( 'pre_option_stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'pre_option_template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            // Prevent Astra from loading by overriding theme options immediately
            if ( function_exists( 'add_filter' ) ) {
                add_filter( 'option_stylesheet', function () use($target_theme) {
                    return $target_theme;
                }, PHP_INT_MAX );
                add_filter( 'option_template', function () use($target_theme) {
                    return $target_theme;
                }, PHP_INT_MAX );
            }
        }
    }
}
// Prevent Astra theme from loading on registration pages
if ( !function_exists( 'webinarignition_prevent_astra_loading' ) ) {
    function webinarignition_prevent_astra_loading() {
        // Only run on frontend to avoid admin interference
        if ( is_admin() ) {
            return;
        }
        // Check if this is a registration page
        global $post;
        $is_registration_page = false;
        if ( $post ) {
            $webinar_id = get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
            $is_registration_page = !empty( $webinar_id );
        }
        if ( !$is_registration_page ) {
            return;
        }
        // Get current theme
        $current_theme = get_stylesheet();
        // If Astra is still loading, force stop it
        if ( $current_theme === 'astra' ) {
            // Force Twenty Twenty-Five with maximum priority
            $target_theme = 'twentytwentyfive';
            add_filter( 'stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            // Remove Astra actions and filters
            remove_all_actions( 'wp_enqueue_scripts' );
            remove_all_actions( 'wp_head' );
            remove_all_filters( 'body_class' );
            // Re-add essential WordPress actions
            add_action( 'wp_head', 'wp_enqueue_scripts', 1 );
            add_action( 'wp_head', 'wp_print_styles', 8 );
            add_action( 'wp_head', 'wp_print_head_scripts', 9 );
        }
    }

    // Hook very early to prevent Astra from loading
    add_action( 'after_setup_theme', 'webinarignition_prevent_astra_loading', 1 );
    add_action( 'init', 'webinarignition_prevent_astra_loading', 1 );
}
// Enhanced Block Editor theme switching - ensures Gutenberg loads with Twenty Twenty-Five
if ( !function_exists( 'webinarignition_gutenberg_theme_switch' ) ) {
    function webinarignition_gutenberg_theme_switch() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Get the post being edited - multiple detection methods
        $post_id = null;
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( isset( $_POST['post_ID'] ) ) {
            $post_id = intval( $_POST['post_ID'] );
        } elseif ( isset( $GLOBALS['post'] ) && $GLOBALS['post'] ) {
            $post_id = $GLOBALS['post']->ID;
        }
        if ( !$post_id ) {
            return;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        // Force Twenty Twenty-Five theme for Block Editor
        $target_theme = 'twentytwentyfive';
        // Apply comprehensive theme switching
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_current_theme', function () use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
        }, PHP_INT_MAX );
        // Override theme root and directories
        add_filter( 'theme_root', function ( $theme_root ) use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get_theme_root() : $theme_root );
        }, PHP_INT_MAX );
        // Force Block Editor to use Twenty Twenty-Five templates (no update_option — avoids broken DB state on fatal).
        add_filter( 'block_editor_settings_all', function ( $settings ) use($target_theme, $post_id) {
            $theme = wp_get_theme( $target_theme );
            if ( $theme->exists() ) {
                $settings['theme'] = array(
                    'slug'       => $target_theme,
                    'name'       => $theme->get( 'Name' ),
                    'version'    => $theme->get( 'Version' ),
                    'textdomain' => $theme->get( 'TextDomain' ),
                );
                $templates = ( method_exists( $theme, 'get_block_templates' ) ? $theme->get_block_templates() : array() );
                if ( is_array( $templates ) && !empty( $templates ) ) {
                    $settings['__experimentalBlockPatterns'] = $templates;
                }
            }
            return $settings;
        }, PHP_INT_MAX );
        // Ensure templates are available
        add_filter(
            'get_block_templates',
            function ( $templates, $query ) use($target_theme) {
                $theme = wp_get_theme( $target_theme );
                if ( $theme->exists() ) {
                    // Get templates from Twenty Twenty-Five
                    $theme_templates = $theme->get_block_templates();
                    if ( is_array( $theme_templates ) ) {
                        $templates = array_merge( $templates, $theme_templates );
                    }
                }
                return $templates;
            },
            PHP_INT_MAX,
            2
        );
    }

    // Hook into multiple Block Editor initialization points
    add_action( 'admin_init', 'webinarignition_gutenberg_theme_switch', 1 );
    add_action( 'current_screen', 'webinarignition_gutenberg_theme_switch', 1 );
    add_action( 'enqueue_block_editor_assets', 'webinarignition_gutenberg_theme_switch', 1 );
    add_action( 'load-post.php', 'webinarignition_gutenberg_theme_switch', 1 );
    add_action( 'load-post-new.php', 'webinarignition_gutenberg_theme_switch', 1 );
}
// Ultra-early Block Editor detection and theme switching
if ( !function_exists( 'webinarignition_ultra_early_gutenberg_switch' ) ) {
    function webinarignition_ultra_early_gutenberg_switch() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if this is a Block Editor request
        if ( !isset( $_SERVER['REQUEST_URI'] ) ) {
            return;
        }
        $request_uri = $_SERVER['REQUEST_URI'];
        $is_block_editor = false;
        // Detect Block Editor requests
        if ( strpos( $request_uri, 'post.php' ) !== false && isset( $_GET['action'] ) && $_GET['action'] === 'edit' ) {
            $is_block_editor = true;
        } elseif ( strpos( $request_uri, 'post-new.php' ) !== false ) {
            $is_block_editor = true;
        } elseif ( strpos( $request_uri, 'wp-admin/admin-ajax.php' ) !== false && isset( $_POST['action'] ) ) {
            // Check for Block Editor AJAX requests
            $block_editor_actions = array('edit-post', 'heartbeat', 'wp-block-editor');
            if ( in_array( $_POST['action'], $block_editor_actions ) ) {
                $is_block_editor = true;
            }
        }
        if ( !$is_block_editor ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Get post ID
        $post_id = null;
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( isset( $_POST['post_id'] ) ) {
            $post_id = intval( $_POST['post_id'] );
        }
        if ( !$post_id ) {
            return;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        // Force Twenty Twenty-Five theme immediately
        $target_theme = 'twentytwentyfive';
        // Apply theme override at the deepest level
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Override WordPress theme constants if they exist
        if ( !defined( 'WP_DEFAULT_THEME' ) ) {
            define( 'WP_DEFAULT_THEME', $target_theme );
        }
        // Force theme in global variables
        $GLOBALS['wp_stylesheet'] = $target_theme;
        $GLOBALS['wp_template'] = $target_theme;
    }

    // Hook at the very beginning of WordPress loading
    add_action( 'plugins_loaded', 'webinarignition_ultra_early_gutenberg_switch', 1 );
    add_action( 'setup_theme', 'webinarignition_ultra_early_gutenberg_switch', 1 );
    add_action( 'after_setup_theme', 'webinarignition_ultra_early_gutenberg_switch', 1 );
}
// Very early admin theme switching - catches admin requests before theme loading
if ( !function_exists( 'webinarignition_early_admin_theme_switch' ) ) {
    function webinarignition_early_admin_theme_switch() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Check if we're editing a post
        $post_id = null;
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( isset( $_GET['postId'] ) ) {
            $post_id = intval( $_GET['postId'] );
        }
        if ( !$post_id ) {
            return;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        // Force Twenty Twenty-Five theme immediately
        $target_theme = 'twentytwentyfive';
        // Override theme options at the earliest possible point
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
    }

    // Hook very early in admin loading
    add_action( 'plugins_loaded', 'webinarignition_early_admin_theme_switch', 1 );
    add_action( 'setup_theme', 'webinarignition_early_admin_theme_switch', 1 );
}
// Ensure Twenty Twenty-Five templates are available in Block Editor
if ( !function_exists( 'webinarignition_ensure_templates_available' ) ) {
    function webinarignition_ensure_templates_available(  $templates, $theme = null, $post = null  ) {
        $is_editor_context = is_admin() || defined( 'REST_REQUEST' ) && REST_REQUEST;
        if ( !$is_editor_context ) {
            return $templates;
        }
        $post_id = 0;
        if ( $post instanceof WP_Post ) {
            $post_id = (int) $post->ID;
        }
        if ( !$post_id && isset( $_GET['post'] ) ) {
            $post_id = (int) $_GET['post'];
        } elseif ( !$post_id && isset( $_POST['post_ID'] ) ) {
            $post_id = (int) $_POST['post_ID'];
        }
        if ( !$post_id && !empty( $_SERVER['HTTP_REFERER'] ) ) {
            parse_str( (string) wp_parse_url( (string) $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
            if ( !empty( $referer_query['post'] ) ) {
                $post_id = (int) $referer_query['post'];
            }
        }
        if ( !$post_id ) {
            return $templates;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return $templates;
        }
        // Get Twenty Twenty-Five templates
        $target_theme = 'twentytwentyfive';
        $theme = wp_get_theme( $target_theme );
        if ( $theme->exists() ) {
            // Get templates from Twenty Twenty-Five theme
            $theme_templates = $theme->get_page_templates();
            // Merge with existing templates
            if ( is_array( $theme_templates ) ) {
                $templates = array_merge( $templates, $theme_templates );
            }
        }
        return $templates;
    }

    // Hook into template loading for pages
    add_filter(
        'theme_page_templates',
        'webinarignition_ensure_templates_available',
        10,
        3
    );
}
// Force Block Editor to recognize Twenty Twenty-Five theme
if ( !function_exists( 'webinarignition_force_block_editor_theme' ) ) {
    function webinarignition_force_block_editor_theme() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Get post ID from various sources
        $post_id = null;
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( isset( $_POST['post_ID'] ) ) {
            $post_id = intval( $_POST['post_ID'] );
        }
        if ( !$post_id ) {
            return;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        // Override theme detection for REST API requests (used by Block Editor)
        add_filter(
            'rest_pre_dispatch',
            function ( $result, $server, $request ) use($target_theme) {
                // Check if this is a Block Editor related request
                $route = $request->get_route();
                if ( strpos( $route, '/wp/v2/' ) !== false || strpos( $route, '/wp-block-editor/' ) !== false ) {
                    // Force theme switch for this request
                    add_filter( 'stylesheet', function () use($target_theme) {
                        return $target_theme;
                    }, PHP_INT_MAX );
                    add_filter( 'template', function () use($target_theme) {
                        return $target_theme;
                    }, PHP_INT_MAX );
                }
                return $result;
            },
            10,
            3
        );
        // Override theme for Block Editor specific hooks
        add_action( 'enqueue_block_editor_assets', function () use($target_theme) {
            // Force theme switch right before Block Editor assets are loaded
            add_filter( 'stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
        }, 1 );
    }

    // Admin editor theme is controlled by WordPress/page settings. Do not force TT25 here.
    // add_action( 'admin_init', 'webinarignition_force_block_editor_theme', 1 );
    // add_action( 'rest_api_init', 'webinarignition_force_block_editor_theme', 1 );
}
// Additional Block Editor theme enforcement via JavaScript
if ( !function_exists( 'webinarignition_block_editor_theme_js' ) ) {
    function webinarignition_block_editor_theme_js() {
        // Only run in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if this is the block editor
        $current_screen = get_current_screen();
        if ( !$current_screen || !$current_screen->is_block_editor() ) {
            return;
        }
        // Get the post being edited
        $post_id = null;
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        }
        if ( !$post_id ) {
            return;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
            return;
        }
        // Add JavaScript to force theme recognition
        ?>
		<script type="text/javascript">
		(function() {
			// Force Block Editor to recognize Twenty Twenty-Five theme
			if (typeof wp !== 'undefined' && wp.data && wp.data.select) {
				const coreEditor = wp.data.select('core/editor');
				const coreData = wp.data.dispatch('core');
				
				// Override theme settings
				if (coreData && coreData.receiveThemeSupports) {
					coreData.receiveThemeSupports({
						'post-thumbnails': true,
						'responsive-embeds': true,
						'editor-styles': true,
						'dark-editor-style': true,
						'disable-custom-colors': false,
						'disable-custom-font-sizes': false,
						'editor-color-palette': [],
						'editor-font-sizes': []
					});
				}
				
			}
		})();
		</script>
		<?php 
    }

    // The block editor must reflect the saved page template/theme, not a forced TT25 view.
    // add_action( 'enqueue_block_editor_assets', 'webinarignition_block_editor_theme_js', 999 );
}
// Direct Block Editor theme override - most aggressive approach
if ( !function_exists( 'webinarignition_direct_gutenberg_override' ) ) {
    function webinarignition_direct_gutenberg_override() {
        // Check if we're in admin
        if ( !is_admin() ) {
            return;
        }
        // Check if multi-theme is enabled
        if ( !get_option( 'webinarignition_multi_theme_enabled', true ) ) {
            return;
        }
        // Multiple ways to detect if we're editing a registration page
        $post_id = null;
        $is_registration_page = false;
        // Method 1: Direct GET parameter
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        }
        // Method 2: POST parameter
        if ( !$post_id && isset( $_POST['post_ID'] ) ) {
            $post_id = intval( $_POST['post_ID'] );
        }
        // Method 3: Global post object
        if ( !$post_id && isset( $GLOBALS['post'] ) && $GLOBALS['post'] ) {
            $post_id = $GLOBALS['post']->ID;
        }
        // Method 4: Check current screen
        if ( !$post_id && function_exists( 'get_current_screen' ) ) {
            $screen = get_current_screen();
            if ( $screen && isset( $screen->post_type ) && $screen->post_type === 'page' ) {
                // Try to get post ID from URL
                if ( isset( $_SERVER['REQUEST_URI'] ) ) {
                    $uri = $_SERVER['REQUEST_URI'];
                    if ( preg_match( '/post=(\\d+)/', $uri, $matches ) ) {
                        $post_id = intval( $matches[1] );
                    }
                }
            }
        }
        if ( $post_id ) {
            $is_registration_page = wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id );
        }
        if ( !$is_registration_page ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        // Apply the most aggressive theme override possible
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_current_theme', function () use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
        }, PHP_INT_MAX );
        // Override theme for all WordPress core functions
        add_filter( 'option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Force theme in WordPress globals
        $GLOBALS['wp_stylesheet'] = $target_theme;
        $GLOBALS['wp_template'] = $target_theme;
        // Override theme root
        add_filter( 'theme_root', function ( $theme_root ) use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get_theme_root() : $theme_root );
        }, PHP_INT_MAX );
        // Clear any theme caches
        wp_clean_themes_cache();
    }

    // Do not force TT25 inside wp-admin; the page editor owns the template choice.
    // add_action( 'admin_init', 'webinarignition_direct_gutenberg_override', 1 );
    // add_action( 'current_screen', 'webinarignition_direct_gutenberg_override', 1 );
    // add_action( 'load-post.php', 'webinarignition_direct_gutenberg_override', 1 );
    // add_action( 'load-post-new.php', 'webinarignition_direct_gutenberg_override', 1 );
    // add_action( 'admin_enqueue_scripts', 'webinarignition_direct_gutenberg_override', 1 );
    // add_action( 'enqueue_block_editor_assets', 'webinarignition_direct_gutenberg_override', 1 );
}
// Override Block Editor settings to force Twenty Twenty-Five theme
if ( !function_exists( 'webinarignition_override_block_editor_settings' ) ) {
    function webinarignition_override_block_editor_settings(  $settings, $context  ) {
        // Check if we're editing a registration page
        $post = $context->post ?? null;
        if ( !$post ) {
            return $settings;
        }
        if ( !wi_should_enforce_tt25_in_block_editor_for_post_id( (int) $post->ID ) ) {
            return $settings;
        }
        $target_theme = 'twentytwentyfive';
        $theme = wp_get_theme( $target_theme );
        if ( $theme->exists() ) {
            // Override theme information in Block Editor settings
            $settings['theme'] = array(
                'slug'       => $target_theme,
                'name'       => $theme->get( 'Name' ),
                'version'    => $theme->get( 'Version' ),
                'textdomain' => $theme->get( 'TextDomain' ),
            );
            // Force theme stylesheet and template
            $settings['styles'] = array();
            $settings['__experimentalFeatures'] = array();
            // Get theme supports from Twenty Twenty-Five
            $theme_supports = get_theme_support( 'editor-color-palette' );
            if ( $theme_supports ) {
                $settings['colors'] = $theme_supports[0];
            }
        }
        return $settings;
    }

    // Do not replace block editor theme settings; preserve WordPress-native editor behavior.
    // add_filter( 'block_editor_settings_all', 'webinarignition_override_block_editor_settings', PHP_INT_MAX, 2 );
}
// Immediate TT25 execution disabled: admin editor must keep the saved page template/theme.
if ( false && is_admin() && isset( $_GET['post'] ) ) {
    $post_id = intval( $_GET['post'] );
    if ( $post_id && wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
        $target_theme = 'twentytwentyfive';
        // Apply theme override immediately
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Set global variables immediately
        $GLOBALS['wp_stylesheet'] = $target_theme;
        $GLOBALS['wp_template'] = $target_theme;
    }
}
// Function to detect if we're editing a registration page
function webinarignition_is_editing_registration_page() {
    if ( !is_admin() ) {
        return false;
    }
    // Get post ID from URL
    $post_id = null;
    if ( isset( $_GET['post'] ) ) {
        $post_id = intval( $_GET['post'] );
    }
    if ( !$post_id ) {
        return false;
    }
    return wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id );
}

// Function to apply theme switching
function webinarignition_apply_gutenberg_theme_switch() {
    if ( !webinarignition_is_editing_registration_page() ) {
        return;
    }
    $target_theme = 'twentytwentyfive';
    // Apply all theme filters
    add_filter( 'stylesheet', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    add_filter( 'template', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    add_filter( 'pre_option_stylesheet', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    add_filter( 'pre_option_template', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    add_filter( 'option_stylesheet', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    add_filter( 'option_template', function () use($target_theme) {
        return $target_theme;
    }, PHP_INT_MAX );
    // Set globals
    $GLOBALS['wp_stylesheet'] = $target_theme;
    $GLOBALS['wp_template'] = $target_theme;
}

// Hook the function to multiple points
/*
add_action( 'plugins_loaded', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'setup_theme', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'after_setup_theme', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'init', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'admin_init', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'current_screen', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'load-post.php', 'webinarignition_apply_gutenberg_theme_switch', 1 );
add_action( 'load-post-new.php', 'webinarignition_apply_gutenberg_theme_switch', 1 );
*/
// Immediate admin theme switching disabled; keep the WordPress editor native.
if ( false && is_admin() && isset( $_GET['post'] ) ) {
    webinarignition_apply_gutenberg_theme_switch();
}
// Restrict Site Editor access to registration pages only
/*
if ( ! function_exists( 'webinarignition_restrict_site_editor_access' ) ) {
	function webinarignition_restrict_site_editor_access() {
		// Only run in admin
		if ( ! is_admin() ) {
			return;
		}
		
		// Check if we're trying to access Site Editor
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) === false ) {
			return;
		}
		
		// If no postId is specified, redirect to admin
		if ( ! isset( $_GET['postId'] ) ) {
			wp_redirect( admin_url() );
			exit;
		}
		
		$post_id = intval( $_GET['postId'] );
		
		// Check if this is a registration page
		$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
		
		if ( empty( $webinar_id ) ) {
			
			// Redirect to regular post editor instead
			wp_redirect( admin_url( "post.php?post={$post_id}&action=edit" ) );
			exit;
		}
		
	}
	
	// Hook early to catch Site Editor access attempts
	add_action( 'admin_init', 'webinarignition_restrict_site_editor_access', 1 );
}
*/
// Add Site Editor link only for registration pages
if ( !function_exists( 'webinarignition_add_site_editor_link' ) ) {
    function webinarignition_add_site_editor_link(  $actions, $post  ) {
        // Only add for registration pages
        if ( $post->post_type === 'page' ) {
            $webinar_id = get_post_meta( $post->ID, 'webinarignitionx_webinar_id', true );
            if ( !empty( $webinar_id ) ) {
                // Add Site Editor link for registration pages
                $site_editor_url = admin_url( "site-editor.php?postId={$post->ID}&postType=page&canvas=edit" );
                $actions['site_editor'] = sprintf(
                    '<a href="%s" aria-label="%s">%s</a>',
                    esc_url( $site_editor_url ),
                    /* translators: %s: post title. */
                    esc_attr( sprintf( __( 'Edit "%s" in Site Editor', 'webinar-ignition' ), $post->post_title ) ),
                    __( 'Site Editor', 'webinar-ignition' )
                );
            }
        }
        return $actions;
    }

    // Add Site Editor link to page row actions
    add_filter(
        'page_row_actions',
        'webinarignition_add_site_editor_link',
        10,
        2
    );
}
// IMMEDIATE Site Editor theme switching - runs as soon as file is loaded
if ( false && is_admin() && isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) !== false ) {
    // Check if this is for Twenty Twenty-Five template or a registration page
    $should_switch_theme = false;
    $reason = '';
    // Method 1: Check if it's a Twenty Twenty-Five template
    if ( isset( $_GET['p'] ) && strpos( $_GET['p'], '/wp_template/' ) !== false && strpos( $_GET['p'], 'twentytwentyfive' ) !== false ) {
        $should_switch_theme = true;
        $reason = 'Twenty Twenty-Five template editing';
    } elseif ( isset( $_GET['postId'] ) ) {
        $post_id = intval( $_GET['postId'] );
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        if ( !empty( $webinar_id ) ) {
            $should_switch_theme = true;
            $reason = "Registration page {$post_id} (webinar {$webinar_id})";
        }
    }
    if ( $should_switch_theme ) {
        $target_theme = 'twentytwentyfive';
        $current_theme = get_stylesheet();
        if ( $current_theme !== $target_theme ) {
            // Apply theme override immediately with maximum priority
            add_filter( 'stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'pre_option_stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'pre_option_template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'option_stylesheet', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            add_filter( 'option_template', function () use($target_theme) {
                return $target_theme;
            }, PHP_INT_MAX );
            // Override current theme name
            add_filter( 'pre_option_current_theme', function () use($target_theme) {
                $theme = wp_get_theme( $target_theme );
                return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
            }, PHP_INT_MAX );
            // Set globals immediately
            $GLOBALS['wp_stylesheet'] = $target_theme;
            $GLOBALS['wp_template'] = $target_theme;
            // Clear theme cache
            wp_clean_themes_cache();
        } else {
        }
    } else {
    }
}
//Ultra-aggressive Site Editor theme override
if ( !function_exists( 'webinarignition_ultra_site_editor_override' ) ) {
    function webinarignition_ultra_site_editor_override() {
        // Only run in admin for Site Editor
        if ( !is_admin() || !isset( $_SERVER['REQUEST_URI'] ) || strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) === false ) {
            return;
        }
        $target_theme = 'twentytwentyfive';
        // Override at the deepest WordPress level
        add_filter( 'stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        // Override theme options
        add_filter( 'pre_option_stylesheet', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', function () use($target_theme) {
            return $target_theme;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_current_theme', function () use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get( 'Name' ) : 'Twenty Twenty-Five' );
        }, PHP_INT_MAX );
        // Override theme root
        add_filter( 'theme_root', function ( $theme_root ) use($target_theme) {
            $theme = wp_get_theme( $target_theme );
            return ( $theme->exists() ? $theme->get_theme_root() : $theme_root );
        }, PHP_INT_MAX );
        // Force theme in WordPress constants
        if ( !defined( 'WP_DEFAULT_THEME' ) ) {
            define( 'WP_DEFAULT_THEME', $target_theme );
        }
        // Override globals
        $GLOBALS['wp_stylesheet'] = $target_theme;
        $GLOBALS['wp_template'] = $target_theme;
    }

    // Hook at the earliest possible points
    /*
    	add_action( 'muplugins_loaded', 'webinarignition_ultra_site_editor_override', 1 );
    	add_action( 'plugins_loaded', 'webinarignition_ultra_site_editor_override', 1 );
    	add_action( 'setup_theme', 'webinarignition_ultra_site_editor_override', 1 );
    */
    // Site Editor must not be forced to TT25 globally.
    // add_action( 'after_setup_theme', 'webinarignition_ultra_site_editor_override', 1 );
    // add_action( 'init', 'webinarignition_ultra_site_editor_override', 1 );
}
// JavaScript fallback for Site Editor theme switching
if ( !function_exists( 'webinarignition_site_editor_js_override' ) ) {
    function webinarignition_site_editor_js_override() {
        // Only run in Site Editor
        if ( !is_admin() || !isset( $_SERVER['REQUEST_URI'] ) || strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) === false ) {
            return;
        }
        ?>
		<script type="text/javascript">
		console.log('WebinarIgnition: Site Editor JavaScript override loaded');
		
		// Force theme change via JavaScript
		document.addEventListener('DOMContentLoaded', function() {
			console.log('WebinarIgnition: DOM loaded, checking Site Editor');
			
			// Check if we're in Site Editor
			if (window.location.href.indexOf('site-editor.php') !== -1) {
				console.log('WebinarIgnition: Site Editor detected, attempting theme override');
				
				// Try to override theme via WordPress data
				if (typeof wp !== 'undefined' && wp.data) {
					console.log('WebinarIgnition: wp.data available, overriding theme');
					
					// Try to force theme change
					const coreData = wp.data.dispatch('core');
					if (coreData && coreData.receiveThemeSupports) {
						coreData.receiveThemeSupports({
							'post-thumbnails': true,
							'responsive-embeds': true,
							'editor-styles': true,
							'dark-editor-style': true,
							'disable-custom-colors': false,
							'disable-custom-font-sizes': false
						});
						console.log('WebinarIgnition: Theme supports overridden');
					}
					
					// Try to reload the page with correct theme
					setTimeout(function() {
						const currentUrl = window.location.href;
						if (currentUrl.indexOf('twentytwentyfive') === -1) {
							console.log('WebinarIgnition: Reloading Site Editor with Twenty Twenty-Five theme');
							// Force reload to apply theme changes
							window.location.reload();
						}
					}, 1000);
				}
			}
		});
		</script>
		<?php 
    }

    // Do not reload/force Site Editor theme via JavaScript.
    // add_action( 'admin_head', 'webinarignition_site_editor_js_override' );
}