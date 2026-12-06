<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
if ( !function_exists( 'wi_lp_partial_is_available' ) ) {
    /**
     * Guard for template partial loads on public pages.
     *
     * A partial can be absent after an incomplete upload or a stripped build.
     * An unguarded require/include then fatals the public page (white screen)
     * or prints the server path into the participant UI. Skipping the block
     * keeps the rest of the page alive. Logged once per path per request.
     *
     * @param string $relative_path Path below WEBINARIGNITION_PATH.
     * @return bool
     */
    function wi_lp_partial_is_available(  $relative_path  ) {
        if ( file_exists( WEBINARIGNITION_PATH . $relative_path ) ) {
            return true;
        }
        // Premium partials moved to premium/ — resolve there when the plain path is gone.
        if ( function_exists( 'wi_premium_path' ) && file_exists( wi_premium_path( $relative_path ) ) ) {
            return true;
        }
        static $reported = array();
        if ( !isset( $reported[$relative_path] ) ) {
            $reported[$relative_path] = true;
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'WebinarIgnition: missing template partial, block skipped: ' . $relative_path );
        }
        return false;
    }

}
if ( !function_exists( 'webinarignition_get_lp_header' ) ) {
    function webinarignition_get_lp_header(  $webinarId, $template_number, $webinar_data  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        $custom_lp_css_path = WEBINARIGNITION_PATH . 'inc/lp/css/lp_css.php';
        if ( '02' === $template_number ) {
            $custom_lp_css_path = WEBINARIGNITION_PATH . 'inc/lp/css/ss_css.php';
        }
        if ( wi_lp_partial_is_available( 'inc/lp/partials/registration_page/header.php' ) ) {
            include WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/header.php';
        }
        WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
    }

}
if ( !function_exists( 'webinarignition_get_lp_footer' ) ) {
    function webinarignition_get_lp_footer(
        $webinarId,
        $template_number,
        $webinar_data,
        $user_info
    ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        if ( wi_lp_partial_is_available( 'inc/lp/partials/registration_page/footer.php' ) ) {
            include WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/footer.php';
        }
        WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
    }

}
// --------------------------------------------------------------------------------
// region Global Shortcodes
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_webinar_title' ) ) {
    function webinarignition_get_webinar_title(  $webinar_data, $display = false  ) {
        extract( webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        echo ( !empty( $webinar_data->webinarURLName2 ) ? wp_kses_post( $webinar_data->webinarURLName2 ) : wp_kses_post( $webinar_data->webinar_desc ) );
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_host_name' ) ) {
    function webinarignition_get_host_name(  $webinar_data, $display = false  ) {
        extract( webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        echo ( !empty( $webinar_data->webinar_host ) ? wp_kses_post( $webinar_data->webinar_host ) : '' );
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_host_avatar_email' ) ) {
    /**
     * The mail address the host Gravatar is derived from, in this order:
     * 1. the WP user assigned as host (webinar_host_wp_user_id) — so the person who
     *    actually holds the webinar gets their own Gravatar, never the site admin's
     * 2. the webinar's own host notification address (host_questions_notifications_email)
     * 3. nothing — never a fallback to the site admin / from-address, which would show
     *    an unrelated avatar (e.g. the logged-in site admin instead of the real host)
     *
     * @return string Empty when no usable address exists.
     */
    function webinarignition_get_host_avatar_email(  $webinar_data  ) {
        $assigned_user_id = ( !empty( $webinar_data->webinar_host_wp_user_id ) ? absint( $webinar_data->webinar_host_wp_user_id ) : 0 );
        if ( $assigned_user_id > 0 ) {
            $user = get_userdata( $assigned_user_id );
            if ( $user && !empty( $user->user_email ) ) {
                return $user->user_email;
            }
        }
        $host_email = ( !empty( $webinar_data->host_questions_notifications_email ) ? $webinar_data->host_questions_notifications_email : '' );
        return ( !empty( $host_email ) && is_email( $host_email ) ? $host_email : '' );
    }

}
if ( !function_exists( 'webinarignition_normalize_host_name_tokens' ) ) {
    /**
     * Normalize a host name into comparable word tokens, so a WP user can be
     * matched against the webinar's host name without tripping over case, umlauts,
     * whitespace or separator characters.
     *
     * Strict on purpose: "Wagenblast" normalizes to ["wagenblast"] and
     * "Wagenblass" to ["wagenblass"] — they differ, so no user is preselected when
     * the spelling does not match exactly. Only a clear token-equality counts.
     *
     * @param string $name Host or user display/full name.
     * @return array<int,string>
     */
    function webinarignition_normalize_host_name_tokens(  $name  ) {
        $name = (string) $name;
        $name = html_entity_decode( $name, ENT_QUOTES, 'UTF-8' );
        $name = mb_strtolower( trim( $name ), 'UTF-8' );
        $name = preg_replace( '/\\s+/u', ' ', $name );
        $name = strtr( $name, array(
            'ä' => 'a',
            'ö' => 'o',
            'ü' => 'u',
            'ß' => 'ss',
            'à' => 'a',
            'á' => 'a',
            'â' => 'a',
            'ã' => 'a',
            'å' => 'a',
            'è' => 'e',
            'é' => 'e',
            'ê' => 'e',
            'ë' => 'e',
            'ì' => 'i',
            'í' => 'i',
            'î' => 'i',
            'ï' => 'i',
            'ò' => 'o',
            'ó' => 'o',
            'ô' => 'o',
            'õ' => 'o',
            'ù' => 'u',
            'ú' => 'u',
            'û' => 'u',
            'ç' => 'c',
            'ñ' => 'n',
            'ÿ' => 'y',
        ) );
        $tokens = preg_split( '/[\\s\\.\\-\'_]+/u', $name );
        $tokens = array_values( array_filter( (array) $tokens, static function ( $token ) {
            return '' !== $token;
        } ) );
        return $tokens;
    }

}
if ( !function_exists( 'webinarignition_get_host_image_url' ) ) {
    /**
     * Resolve the host photo for the header, in this order:
     * 1. the photo stored on the webinar ("Webinar Host Photo URL", tab3)
     * 2. the Gravatar of the host mail address
     * 3. nothing — the header then shows the name only, never a placeholder icon
     *
     * The Gravatar URL is requested with default=404 on purpose: when no Gravatar
     * exists the image simply fails to load and the markup removes itself, so no
     * extra HTTP request happens while the room is rendering.
     *
     * $size only changes the pixels Gravatar delivers. The availability verdict is
     * always keyed on the 96px URL, so every caller shares one cached answer and one
     * cron check no matter which size it renders.
     */
    function webinarignition_get_host_image_url(  $webinar_data, $verified_only = false, $size = 96  ) {
        if ( !empty( $webinar_data->lp_host_image ) ) {
            return esc_url( $webinar_data->lp_host_image );
        }
        $host_email = webinarignition_get_host_avatar_email( $webinar_data );
        if ( '' === $host_email ) {
            return '';
        }
        $avatar = get_avatar_url( $host_email, array(
            'size'    => 96,
            'default' => '404',
        ) );
        if ( !$avatar ) {
            return '';
        }
        if ( $verified_only && !webinarignition_host_gravatar_is_available( $avatar ) ) {
            return '';
        }
        $size = absint( $size );
        if ( $size > 0 && 96 !== $size ) {
            $sized = get_avatar_url( $host_email, array(
                'size'    => $size,
                'default' => '404',
            ) );
            if ( $sized ) {
                return esc_url( $sized );
            }
        }
        return esc_url( $avatar );
    }

}
if ( !function_exists( 'webinarignition_host_gravatar_is_available' ) ) {
    /**
     * Callers that cannot keep an onerror attribute (anything routed through
     * wp_kses_post, e.g. the registration host block) must know beforehand whether
     * the Gravatar really exists — the URL is requested with default=404, so a
     * missing avatar would render a broken image instead of nothing.
     *
     * The answer is stored as a non-autoloaded option, not a transient: on sites with
     * a persistent object cache a transient would be dropped by every cache purge, and
     * the first visitor after each purge would see no photo again.
     *
     * On a miss the verdict is resolved by a one-off cron event, so a participant page
     * render never waits for gravatar.com; it shows no photo until the check has run.
     */
    function webinarignition_host_gravatar_is_available(  $avatar_url  ) {
        $stored = get_option( 'wi_host_gravatar_' . md5( $avatar_url ), array() );
        $ttl = ( is_array( $stored ) && !empty( $stored['ok'] ) ? WEEK_IN_SECONDS : 12 * HOUR_IN_SECONDS );
        if ( is_array( $stored ) && isset( $stored['ok'], $stored['checked'] ) && time() - (int) $stored['checked'] < $ttl ) {
            return (bool) $stored['ok'];
        }
        if ( !wp_next_scheduled( 'webinarignition_verify_host_gravatar_event', array($avatar_url) ) ) {
            wp_schedule_single_event( time() + 30, 'webinarignition_verify_host_gravatar_event', array($avatar_url) );
        }
        return is_array( $stored ) && !empty( $stored['ok'] );
    }

}
if ( !function_exists( 'webinarignition_verify_host_gravatar' ) ) {
    function webinarignition_verify_host_gravatar(  $avatar_url  ) {
        $response = wp_remote_head( $avatar_url, array(
            'timeout'     => 5,
            'redirection' => 2,
        ) );
        $exists = !is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
        update_option( 'wi_host_gravatar_' . md5( $avatar_url ), array(
            'ok'      => ( $exists ? 1 : 0 ),
            'checked' => time(),
        ), false );
    }

}
add_action( 'webinarignition_verify_host_gravatar_event', 'webinarignition_verify_host_gravatar' );
if ( !function_exists( 'webinarignition_prime_host_gravatar_verdict' ) ) {
    /**
     * Registration pages bake the host photo into their saved markup, so the verdict
     * has to exist *before* the page is built — a later render cannot take a broken
     * image back out again. Callers are page builders (admin action, once per build),
     * never a participant request, so one HEAD request is affordable here.
     *
     * Does nothing when an answer is already stored or no Gravatar is involved.
     */
    function webinarignition_prime_host_gravatar_verdict(  $webinar_data  ) {
        if ( !empty( $webinar_data->lp_host_image ) ) {
            return;
        }
        $host_email = webinarignition_get_host_avatar_email( $webinar_data );
        if ( '' === $host_email ) {
            return;
        }
        $avatar = get_avatar_url( $host_email, array(
            'size'    => 96,
            'default' => '404',
        ) );
        if ( !$avatar ) {
            return;
        }
        $stored = get_option( 'wi_host_gravatar_' . md5( $avatar ), array() );
        if ( is_array( $stored ) && isset( $stored['ok'], $stored['checked'] ) ) {
            return;
        }
        webinarignition_verify_host_gravatar( $avatar );
    }

}
if ( !function_exists( 'webinarignition_get_host_avatar' ) ) {
    function webinarignition_get_host_avatar(  $webinar_data, $display = false  ) {
        $src = webinarignition_get_host_image_url( $webinar_data );
        if ( '' === $src ) {
            return '';
        }
        $html = '<span class="wi-host-avatar"><img src="' . esc_attr( $src ) . '" alt="" loading="lazy" decoding="async" onerror="this.parentNode.remove()" /></span>';
        if ( !$display ) {
            return $html;
        }
        echo $html;
        //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- URL escaped above, onerror attribute must survive wp_kses.
    }

}
if ( !function_exists( 'webinarignition_get_webinar_giveaway_compact' ) ) {
    function webinarignition_get_webinar_giveaway_compact(  $webinar_data, $display = false  ) {
        extract( webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        if ( wi_webinar_giveaway_is_visible( $webinar_data ) ) {
            webinarignition_display( $webinar_data->webinar_giveaway, '<h4>' . __( 'Your Awesome Free Gift', 'webinar-ignition' ) . '</h4><p>' . __( 'You can download this awesome report made you...', 'webinar-ignition' ) . '</p><p>[ ' . __( 'DOWNLOAD HERE', 'webinar-ignition' ) . ']</p>' );
        } else {
            echo '';
        }
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lead_name' ) ) {
    function webinarignition_get_lead_name(  $webinar_data, $display = false  ) {
        extract( webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        $_wi_preview = !empty( $is_preview );
        $html = ( function_exists( 'wi_global_lead_shortcode_field_value' ) ? wi_global_lead_shortcode_field_value(
            $webinar_data,
            ( isset( $leadinfo ) ? $leadinfo : null ),
            'name',
            $_wi_preview
        ) : '' );
        if ( !$display ) {
            return $html;
        }
        echo $html;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
    }

}
if ( !function_exists( 'webinarignition_get_lead_email' ) ) {
    function webinarignition_get_lead_email(  $webinar_data, $display = false  ) {
        extract( webinarignition_get_global_templates_vars( $webinar_data ) );
        //phpcs:ignore
        $_wi_preview = !empty( $is_preview );
        $html = ( function_exists( 'wi_global_lead_shortcode_field_value' ) ? wi_global_lead_shortcode_field_value(
            $webinar_data,
            ( isset( $leadinfo ) ? $leadinfo : null ),
            'email',
            $_wi_preview
        ) : '' );
        if ( !$display ) {
            return $html;
        }
        echo $html;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
    }

}
// --------------------------------------------------------------------------------
// region Registration Page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_lp_banner_short' ) ) {
    function webinarignition_get_lp_banner_short(  $webinar_data, $display = false  ) {
        $html = '';
        if ( isset( $webinar_data->lp_banner_bg_style ) && 'show' === $webinar_data->lp_banner_bg_style ) {
            $has_banner_asset = !empty( $webinar_data->lp_banner_image ) || !empty( $webinar_data->lp_banner_bg_repeater );
            if ( !$has_banner_asset ) {
                $html = '';
            } else {
                $uid = wp_unique_id( 'topArea-' );
                $background_color = ( empty( $webinar_data->lp_banner_bg_color ) ? '#FFF' : $webinar_data->lp_banner_bg_color );
                $background_image = ( empty( $webinar_data->lp_banner_bg_repeater ) ? '' : "background-image: url({$webinar_data->lp_banner_bg_repeater});" );
                $inline_style = 'background-color: ' . esc_attr( $background_color ) . ';';
                if ( $background_image ) {
                    $inline_style .= ' ' . esc_attr( $background_image );
                }
                if ( 'hide' === $webinar_data->lp_banner_bg_style ) {
                    $inline_style .= ' display: none;';
                }
                ob_start();
                ?>
		<div class="topArea <?php 
                echo esc_attr( $uid );
                ?>" style="<?php 
                echo esc_attr( $inline_style );
                ?>">
			<div class="bannerTop">
				<?php 
                if ( !empty( $webinar_data->lp_banner_image ) ) {
                    echo '<img src="' . esc_url( $webinar_data->lp_banner_image ) . '" alt="Webinar Banner Image" />';
                }
                ?>
			</div>
		</div>
				<?php 
                $html = ob_get_clean();
            }
        }
        //end if
        if ( !$display ) {
            return $html;
        }
        echo $html;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_banner' ) ) {
    function webinarignition_get_lp_banner(  $webinar_data, $display = false  ) {
        $html = '';
        if ( isset( $webinar_data->lp_banner_bg_style ) && 'show' === $webinar_data->lp_banner_bg_style ) {
            $has_banner_asset = !empty( $webinar_data->lp_banner_image ) || !empty( $webinar_data->lp_banner_bg_repeater );
            if ( !$has_banner_asset ) {
                $html = '';
            } else {
                $uid = wp_unique_id( 'topArea-' );
                $background_color = ( empty( $webinar_data->lp_banner_bg_color ) ? '#FFF' : $webinar_data->lp_banner_bg_color );
                $background_image = ( empty( $webinar_data->lp_banner_bg_repeater ) ? '' : "background-image: url({$webinar_data->lp_banner_bg_repeater}); background-repeat: repeat;" );
                // Build inline style attribute so no raw <style> block ends up in the body
                // (body <style> tags get stripped by wp_kses_post in shortcode/block contexts).
                $inline_style = 'background-color: ' . esc_attr( $background_color ) . ';';
                if ( $background_image ) {
                    $inline_style .= ' ' . esc_attr( $background_image );
                }
                if ( 'hide' === $webinar_data->lp_banner_bg_style ) {
                    $inline_style .= ' display: none;';
                }
                ob_start();
                ?>
		<div class="topArea <?php 
                echo esc_attr( $uid );
                ?>" style="<?php 
                echo esc_attr( $inline_style );
                ?>">
			<div class="bannerTop container">
				<div class="row">
					<?php 
                if ( !empty( $webinar_data->lp_banner_image ) ) {
                    echo '<img src="' . esc_url( $webinar_data->lp_banner_image ) . '" alt="Webinar Banner Image" />';
                }
                ?>
				</div>
			</div>
		</div>
				<?php 
                $html = ob_get_clean();
            }
        }
        //end if
        if ( !$display ) {
            return $html;
        }
        echo $html;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_main_headline' ) ) {
    function webinarignition_get_lp_main_headline(  $webinar_data, $display = false  ) {
        if ( empty( $webinar_data->lp_main_headline ) ) {
            $html = '';
        } else {
            ob_start();
            webinarignition_display( $webinar_data->lp_main_headline, '' );
            $html = ob_get_clean();
        }
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'wi_cta_embed_is_youtube_src' ) ) {
    /**
     * #A_youtube_autoplay: detect a YouTube (or privacy-enhanced youtube-nocookie / youtu.be) iframe src.
     *
     * @param string $url Iframe src.
     * @return bool
     */
    function wi_cta_embed_is_youtube_src(  $url  ) {
        if ( !is_string( $url ) || '' === $url ) {
            return false;
        }
        $host = wp_parse_url( $url, PHP_URL_HOST );
        if ( !$host ) {
            return false;
        }
        $host = strtolower( $host );
        return false !== strpos( $host, 'youtube.com' ) || false !== strpos( $host, 'youtube-nocookie.com' ) || false !== strpos( $host, 'youtu.be' );
    }

}
if ( !function_exists( 'wi_cta_embed_youtube_autoplay_url' ) ) {
    /**
     * #A_youtube_autoplay: rewrite a pasted YouTube embed URL to the privacy-enhanced
     * youtube-nocookie.com host with muted autoplay params (mirrors the live-room YouTube
     * player in assets/webinarignition-cta-live-frontend-a312.js). Muted autoplay is the
     * only autoplay browsers allow; the visible "Audio On" button (wi_videoPlayerUnmute)
     * unmutes via postMessage once enablejsapi=1 is set here.
     *
     * @param string $url Original YouTube embed src.
     * @return string Rewritten URL, or the original URL if it could not be parsed.
     */
    function wi_cta_embed_youtube_autoplay_url(  $url  ) {
        $parts = wp_parse_url( $url );
        if ( empty( $parts['path'] ) ) {
            return $url;
        }
        $query = array();
        if ( !empty( $parts['query'] ) ) {
            parse_str( $parts['query'], $query );
        }
        $query['autoplay'] = '1';
        $query['mute'] = '1';
        $query['playsinline'] = '1';
        $query['enablejsapi'] = '1';
        $origin = home_url();
        if ( $origin ) {
            $query['origin'] = $origin;
        }
        $new_url = 'https://www.youtube-nocookie.com' . $parts['path'] . '?' . http_build_query( $query, '', '&' );
        if ( !empty( $parts['fragment'] ) ) {
            $new_url .= '#' . $parts['fragment'];
        }
        return $new_url;
    }

}
if ( !function_exists( 'wi_cta_extract_youtube_video_id_from_any' ) ) {
    /**
     * #A_youtube_autoplay P2 (Tobias 2026-07-31): pull the video id out of whatever the host pasted —
     * a full <iframe> embed block, a bare watch/share/embed URL, or (via the "Webinar Video URL .MP4"
     * field / custom_video_url shortcode attr) a plain YouTube link typed where an .mp4 is normally
     * expected. Mirrors wi_youtube_extract_video_id() (live room), extended for the src-inside-iframe
     * and youtube-nocookie.com cases that field does not need to handle.
     *
     * @param string $raw Pasted embed code or URL.
     * @return string Video id, or '' if none found.
     */
    function wi_cta_extract_youtube_video_id_from_any(  $raw  ) {
        if ( !is_string( $raw ) || '' === trim( $raw ) ) {
            return '';
        }
        $candidate = '';
        if ( preg_match( '/<iframe\\b[^>]*\\bsrc\\s*=\\s*(["\'])([^"\']+)\\1/i', $raw, $m ) ) {
            $candidate = html_entity_decode( $m[2], ENT_QUOTES );
        } elseif ( preg_match( '#https?://[^\\s"\'<>]+#i', $raw, $m2 ) ) {
            $candidate = $m2[0];
        } else {
            $candidate = trim( $raw );
        }
        if ( '' === $candidate ) {
            return '';
        }
        if ( function_exists( 'wi_youtube_extract_video_id' ) ) {
            $id = wi_youtube_extract_video_id( $candidate );
            if ( '' !== $id ) {
                return $id;
            }
        }
        // wi_youtube_extract_video_id() does not know the privacy-enhanced host — same parse pattern.
        if ( preg_match( '#youtube-nocookie\\.com/embed/([A-Za-z0-9_-]{6,})#i', $candidate, $m3 ) ) {
            return $m3[1];
        }
        return '';
    }

}
if ( !function_exists( 'wi_cta_embed_youtube_autoplay_explicitly_off' ) ) {
    /**
     * #A_youtube_autoplay P2: the host's own pasted code/URL wins over our default. If it already
     * carries autoplay=0 (or autoplay=false), we leave autoplay off — otherwise our default is on.
     *
     * @param string $raw Pasted embed code or URL (before we rebuild it).
     * @return bool
     */
    function wi_cta_embed_youtube_autoplay_explicitly_off(  $raw  ) {
        if ( !is_string( $raw ) || '' === $raw ) {
            return false;
        }
        return (bool) preg_match( '/\\bautoplay\\s*=\\s*(["\']?)(0|false)\\1/i', $raw );
    }

}
if ( !function_exists( 'wi_cta_embed_youtube_player_html' ) ) {
    /**
     * #A_youtube_autoplay P2 (Tobias 2026-07-31): direct <iframe>, muted-autoplay via URL params —
     * the browser honors this regardless of any JS handshake, which is why it is reliable. A follow-up
     * attempt built this from a placeholder <div> via `new YT.Player(id, {videoId, playerVars})` (the
     * live room's approach, for reliable getCurrentTime()/seekTo() to support resume-after-reload) —
     * measured on staging: onReady never fired and autoplay stayed dark for a full 25s (video frozen
     * at 0:00), a real regression against the working muted-autoplay this function replaced. Reverted
     * back to the direct iframe; resume-after-reload is dropped, not shipped half-working.
     *
     * @param string $video_id    YouTube video id.
     * @param bool   $autoplay_on Whether to autoplay (muted) or leave native YouTube behavior/volume.
     * @return string Iframe HTML, or '' if no valid video id.
     */
    function wi_cta_embed_youtube_player_html(  $video_id, $autoplay_on  ) {
        $video_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $video_id );
        if ( '' === $video_id ) {
            return '';
        }
        $query = array(
            'playsinline' => '1',
            'enablejsapi' => '1',
            'rel'         => '0',
        );
        if ( $autoplay_on ) {
            $query['autoplay'] = '1';
            $query['mute'] = '1';
        }
        $origin = home_url();
        if ( $origin ) {
            $query['origin'] = $origin;
        }
        $src = 'https://www.youtube-nocookie.com/embed/' . rawurlencode( $video_id ) . '?' . http_build_query( $query, '', '&' );
        $dom_id = wp_unique_id( 'wi-cta-yt-' );
        return sprintf(
            '<iframe id="%1$s" width="500" height="281" src="%2$s" data-wi-cta-url="%2$s" data-wi-cta-youtube="1" data-wi-cta-video-id="%3$s" data-no-lazy="1" loading="eager" class="skip-lazy no-lazy" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe>',
            esc_attr( $dom_id ),
            esc_url( $src ),
            esc_attr( $video_id )
        );
    }

}
if ( !function_exists( 'webinarignition_harden_cta_embed_html' ) ) {
    /**
     * Mark CTA iframes as eager / no-lazy and keep a WI-owned URL for restore after lazy rewriters.
     *
     * @param string $html Embed HTML (iframe/oEmbed).
     * @return string
     */
    function webinarignition_harden_cta_embed_html(  $html  ) {
        if ( !is_string( $html ) || '' === trim( $html ) ) {
            return $html;
        }
        return preg_replace_callback( '/<iframe\\b([^>]*)>/i', static function ( $m ) {
            $attrs = $m[1];
            $src = '';
            if ( preg_match( '/\\bsrc\\s*=\\s*(["\'])([^"\']+)\\1/i', $attrs, $sm ) ) {
                $src = $sm[2];
            } elseif ( preg_match( '/\\bdata-breeze\\s*=\\s*(["\'])([^"\']+)\\1/i', $attrs, $sm ) ) {
                $src = $sm[2];
            } elseif ( preg_match( '/\\bdata-src\\s*=\\s*(["\'])([^"\']+)\\1/i', $attrs, $sm ) ) {
                $src = $sm[2];
            }
            // #A_youtube_autoplay: privacy-enhanced host + muted autoplay params for pasted
            // YouTube CTA embeds. Non-YouTube iframes (Vimeo, etc.) are untouched.
            if ( $src && wi_cta_embed_is_youtube_src( $src ) ) {
                $yt_src = wi_cta_embed_youtube_autoplay_url( $src );
                if ( $yt_src && $yt_src !== $src ) {
                    $src = $yt_src;
                    if ( preg_match( '/\\bsrc\\s*=\\s*(["\'])[^"\']*\\1/i', $attrs ) ) {
                        $attrs = preg_replace(
                            '/\\bsrc\\s*=\\s*(["\'])[^"\']*\\1/i',
                            'src="' . esc_url( $src ) . '"',
                            $attrs,
                            1
                        );
                    }
                    if ( preg_match( '/\\bdata-breeze\\s*=\\s*(["\'])[^"\']*\\1/i', $attrs ) ) {
                        $attrs = preg_replace(
                            '/\\bdata-breeze\\s*=\\s*(["\'])[^"\']*\\1/i',
                            'data-breeze="' . esc_attr( esc_url( $src ) ) . '"',
                            $attrs,
                            1
                        );
                    }
                    if ( preg_match( '/\\bdata-src\\s*=\\s*(["\'])[^"\']*\\1/i', $attrs ) ) {
                        $attrs = preg_replace(
                            '/\\bdata-src\\s*=\\s*(["\'])[^"\']*\\1/i',
                            'data-src="' . esc_attr( esc_url( $src ) ) . '"',
                            $attrs,
                            1
                        );
                    }
                    if ( preg_match( '/\\ballow\\s*=\\s*(["\'])([^"\']*)\\1/i', $attrs, $am ) ) {
                        $allow_val = trim( $am[2] );
                        if ( false === stripos( $allow_val, 'autoplay' ) ) {
                            $allow_val = ( '' === $allow_val ? 'autoplay' : $allow_val . '; autoplay' );
                        }
                        $attrs = preg_replace(
                            '/\\ballow\\s*=\\s*(["\'])([^"\']*)\\1/i',
                            'allow="' . esc_attr( $allow_val ) . '"',
                            $attrs,
                            1
                        );
                    } else {
                        $attrs .= ' allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"';
                    }
                    $attrs .= ' data-wi-cta-youtube="1"';
                }
            }
            if ( $src ) {
                if ( !preg_match( '/\\bdata-wi-cta-url\\s*=/i', $attrs ) ) {
                    $attrs .= ' data-wi-cta-url="' . esc_attr( esc_url( $src ) ) . '"';
                }
                if ( !preg_match( '/\\bsrc\\s*=/i', $attrs ) ) {
                    $attrs .= ' src="' . esc_url( $src ) . '"';
                }
            }
            if ( !preg_match( '/\\bdata-no-lazy\\s*=/i', $attrs ) ) {
                $attrs .= ' data-no-lazy="1"';
            }
            if ( !preg_match( '/\\bloading\\s*=/i', $attrs ) ) {
                $attrs .= ' loading="eager"';
            }
            if ( preg_match( '/\\bclass\\s*=\\s*(["\'])([^"\']*)\\1/i', $attrs, $cm ) ) {
                $cls = $cm[2];
                if ( false === strpos( $cls, 'skip-lazy' ) ) {
                    $attrs = preg_replace(
                        '/\\bclass\\s*=\\s*(["\'])([^"\']*)\\1/i',
                        'class="' . esc_attr( trim( $cls . ' skip-lazy no-lazy' ) ) . '"',
                        $attrs,
                        1
                    );
                }
            } else {
                $attrs .= ' class="skip-lazy no-lazy"';
            }
            return '<iframe' . $attrs . '>';
        }, $html );
    }

}
if ( !function_exists( 'webinarignition_print_cta_embed_html' ) ) {
    /**
     * Print CTA embed with iframe attrs that survive kses + inline src restore for lazy plugins.
     *
     * @param string $html Embed HTML.
     * @param string $fallback_img Absolute URL for novideo placeholder.
     * @return void
     */
    function webinarignition_print_cta_embed_html(  $html, $fallback_img  ) {
        $html = webinarignition_harden_cta_embed_html( ( is_string( $html ) ? $html : '' ) );
        $allowed = array_merge( wp_kses_allowed_html( 'post' ), array(
            'iframe' => array(
                'src'                 => true,
                'width'               => true,
                'height'              => true,
                'class'               => true,
                'style'               => true,
                'frameborder'         => true,
                'allow'               => true,
                'allowfullscreen'     => true,
                'loading'             => true,
                'title'               => true,
                'data-wi-cta-url'     => true,
                'data-no-lazy'        => true,
                'data-breeze'         => true,
                'data-src'            => true,
                'data-video-id'       => true,
                'data-wi-cta-youtube' => true,
            ),
            'img'    => array(
                'src'          => true,
                'alt'          => true,
                'class'        => true,
                'width'        => true,
                'height'       => true,
                'loading'      => true,
                'data-no-lazy' => true,
            ),
            'video'  => array(
                'src'             => true,
                'controls'        => true,
                'autoplay'        => true,
                'muted'           => true,
                'playsinline'     => true,
                'preload'         => true,
                'poster'          => true,
                'width'           => true,
                'height'          => true,
                'class'           => true,
                'loop'            => true,
                'data-wi-cta-url' => true,
                'data-no-lazy'    => true,
            ),
            'source' => array(
                'src'             => true,
                'type'            => true,
                'data-wi-cta-url' => true,
                'data-no-lazy'    => true,
            ),
        ) );
        $safe = wp_kses( $html, $allowed );
        if ( '' === trim( wp_strip_all_tags( $safe ) ) && false === strpos( $safe, '<iframe' ) && false === strpos( $safe, '<video' ) ) {
            echo '<img src="' . esc_url( $fallback_img ) . '" alt="" />';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            return;
        }
        echo $safe;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if ( function_exists( 'wp_add_inline_script' ) && wp_script_is( 'webinarignition_registration_js', 'registered' ) ) {
            wp_add_inline_script( 'webinarignition_registration_js', '(function(){function wiFixCtaEmbed(){var r=document.getElementById("wi_ctaVideo");if(!r){return;}var f=r.querySelectorAll("iframe");for(var i=0;i<f.length;i++){var el=f[i],u=el.getAttribute("data-wi-cta-url")||el.getAttribute("data-breeze")||el.getAttribute("data-src")||"";if(u){if(!el.getAttribute("src")){el.setAttribute("src",u);}}if(el.classList){el.classList.remove("br-lazy");}}}if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",wiFixCtaEmbed);}else{wiFixCtaEmbed();}})();', 'before' );
        }
    }

}
if ( !function_exists( 'webinarignition_cta_render_branch' ) ) {
    /**
     * Which of the three CTA branches does this campaign's `lp_cta_type` render?
     *
     * The decision table of the registration CTA area, extracted so it can be tested as a pure
     * function (tests/wi-cta-video-and-animation-check.php runs THIS code, not a copy) and so the
     * conditions live in exactly one place.
     *
     *   'wi-animation-only'   -> the invisible `.ctaArea.video.wi-cta-empty` marker: the animation
     *                            block on the page is the CTA and the slot must take no space
     *                            (no novideo.png, no empty frame);
     *   'wi-video'            -> the video branch (MP4 player or YouTube/embed);
     *   'wi-image-placeholder'-> the legacy `lp_cta_image` / noctaimage.png fallback.
     *
     * `video_and_animation` (Tobias 2026-09-30) is the third state: video on top, animation below.
     * It takes the video branch when the campaign really has a video, and the invisible marker when
     * it does not (an empty video half must not leave a placeholder above the animation). The name
     * itself lives in wi_cta_type_is_video_and_animation() (inc/wi-reg-hero.php).
     *
     * Every legacy input keeps its exact former branch — see the frozen table in the harness.
     *
     * @param string $type               Stored lp_cta_type.
     * @param bool   $has_shortcode_video The calling shortcode passed a non-empty custom_video_url.
     * @param bool   $has_video_source    The campaign really has a CTA video (shortcode override,
     *                                    lp_cta_video_url or lp_cta_video_code).
     * @return string Branch token.
     */
    function webinarignition_cta_render_branch(  $type, $has_shortcode_video = false, $has_video_source = false  ) {
        $type = (string) $type;
        // Animation-only: the host's explicit choice, and no shortcode override steals the slot.
        if ( 'hero_animation' === $type && !$has_shortcode_video ) {
            return 'wi-animation-only';
        }
        if ( 'hero_animation' === $type ) {
            return 'wi-video';
        }
        // Video + animation: both, so the video branch whenever a video exists — otherwise the
        // invisible marker (the animation below is the only half that can stand there).
        if ( function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $type ) ) {
            return ( $has_video_source ? 'wi-video' : 'wi-animation-only' );
        }
        // Unchanged historic rule: empty type = video, `video` = video, and any shortcode
        // override wins the slot even over an `image` type.
        if ( '' === $type || 'video' === $type || $has_shortcode_video ) {
            return 'wi-video';
        }
        return 'wi-image-placeholder';
    }

}
if ( !function_exists( 'webinarignition_get_video_area' ) ) {
    function webinarignition_get_video_area(  $webinar_data, $display = false, $content_width = null  ) {
        global $webinarignition_shortcode_params;
        $webinar_lang = ( isset( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : '' );
        if ( !empty( $webinar_lang ) ) {
            switch_to_locale( $webinar_lang );
            WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_lang );
        }
        $uid = wp_unique_id( 'ctaAreaVideo-' );
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        $shortcode_params = ( !is_null( $webinarignition_shortcode_params ) && isset( $webinarignition_shortcode_params[$webinar_data->id] ) ? (array) $webinarignition_shortcode_params[$webinar_data->id] : array() );
        $video_source = ( !empty( $shortcode_params['custom_video_url'] ) ? esc_url( $shortcode_params['custom_video_url'] ) : (( property_exists( $webinar_data, 'lp_cta_video_url' ) ? esc_url( $webinar_data->lp_cta_video_url ) : '' )) );
        $no_border = ( !empty( $shortcode_params['border'] ) ? wp_validate_boolean( $shortcode_params['border'] ) : false );
        ob_start();
        ?>
		<div class="ctaArea video <?php 
        echo esc_attr( $uid );
        echo ( !$no_border ? ' no-player-border' : '' );
        ?>">
			<?php 
        $wi_lp_cta_video_code = ( isset( $webinar_data->lp_cta_video_code ) ? (string) $webinar_data->lp_cta_video_code : '' );
        if ( !empty( $content_width ) && '' !== $wi_lp_cta_video_code && has_shortcode( $wi_lp_cta_video_code, 'video' ) ) {
            $GLOBALS['content_width'] = $content_width;
            // see /wp-includes/media.php::wp_video_shortcode();
        }
        ?>

			<?php 
        $wi_cta_type_legacy = ( isset( $webinar_data->lp_cta_type ) ? (string) $webinar_data->lp_cta_type : '' );
        // The branch table lives in webinarignition_cta_render_branch() (right above this
        // function) and is exercised by tests/wi-cta-video-and-animation-check.php. The three
        // states it separates: `video`, `hero_animation` and — new, Tobias 2026-09-30 —
        // `video_and_animation` (video on top, animation below), whose value name lives in
        // wi_cta_type_is_video_and_animation() (inc/wi-reg-hero.php).
        $wi_cta_has_video_source = ( function_exists( 'wi_reg_cta_has_video_source' ) ? wi_reg_cta_has_video_source( $webinar_data, $shortcode_params ) : false );
        $wi_cta_branch = webinarignition_cta_render_branch( $wi_cta_type_legacy, !empty( $shortcode_params['custom_video_url'] ), $wi_cta_has_video_source );
        if ( 'wi-animation-only' === $wi_cta_branch ) {
            // #Animation-only (Tobias 2026-09-18): the animation is the CTA. Legacy templates
            // carry no animation block, so the CTA takes no space instead of falling through to
            // the noctaimage.png placeholder. The invisible marker keeps the `.ctaArea.video`
            // layout selectors working — the same marker the Gutenberg block emits.
            // Same marker for `video_and_animation` without a video yet (Tobias 2026-09-30): the
            // animation below is then the only half that can stand here, so no placeholder.
            echo '<div class="ctaArea video wi-cta-empty no-player-border" style="display:none" aria-hidden="true"></div>';
        } elseif ( 'wi-video' === $wi_cta_branch ) {
            // #A_youtube_autoplay: unmute button/class shared by the MP4 <video> branch and the
            // YouTube/iframe embed branch below, so both use one "Audio On" control.
            $btn_color = $webinar_data->lp_optin_btn_color;
            $color_array = webinarignition_btn_color( $btn_color );
            $hover_color = $color_array['hover_color'];
            $text_color = $color_array['text_color'];
            $wi_fse_native_cta = function_exists( 'webinarignition_use_fse_theme_for_registration_shortcode_output' ) && webinarignition_use_fse_theme_for_registration_shortcode_output();
            // Add dynamic inline styles only when btn_color is configured (not on FSE native — theme primary CTA).
            if ( !$wi_fse_native_cta && !empty( $btn_color ) ) {
                $dynamic_css = "\n\t\t\t\t\t\t#wi_ctaVideo .wi_arrow_button {\n\t\t\t\t\t\t\tbackground-color: {$btn_color} !important;\n\t\t\t\t\t\t\tcolor: {$text_color} !important;\n\t\t\t\t\t\t}\n\t\t\t\t\t\t#wi_ctaVideo .wi_arrow_button:hover {\n\t\t\t\t\t\t\tbackground-color: {$hover_color} !important;\n\t\t\t\t\t\t\tcolor: {$text_color} !important;\n\t\t\t\t\t\t}\n\t\t\t\t\t";
                $wi_inline_handle = 'webinarignition_main';
                wp_add_inline_style( $wi_inline_handle, $dynamic_css );
            }
            if ( !$wi_fse_native_cta && !empty( $btn_color ) ) {
                $button_style = 'style="background-color: ' . esc_attr( $btn_color ) . ' !important; color: ' . esc_attr( $text_color ) . ';"';
            } else {
                $button_style = '';
            }
            $wi_cta_unmute_class = 'wi_arrow_button button wiButton wiButton-block wiButton-lg addedArrow wi_videoPlayerUnmute wp-block-button__link';
            if ( $wi_fse_native_cta ) {
                $wi_cta_unmute_class .= ' wi-fse-primary-cta';
            }
            // #A_youtube_autoplay P2 (Tobias 2026-07-31): MP4 always wins if the "Webinar Video URL
            // .MP4" field / custom_video_url shortcode attr genuinely holds an .mp4 — but a host can
            // also drop a plain YouTube link into that same field, so check before assuming .mp4.
            $wi_video_source_yt_id = ( '' !== $video_source ? wi_cta_extract_youtube_video_id_from_any( $video_source ) : '' );
            $wi_cta_mp4_wins = '' !== $video_source && '' === $wi_video_source_yt_id;
            if ( $wi_cta_mp4_wins ) {
                $is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
                // Native <video autoplay muted> player — no video.js. Playback starts
                // browser-native, so it survives defer/delay/concatenate by cache plugins
                // (the previous video.js stack depended on load order and broke under
                // Jetpack Boost, #A216x measured 2026-08-14 on Campfire).
                wp_enqueue_script(
                    'wi-cta-video-native',
                    WEBINARIGNITION_URL . 'assets/wi-cta-video-native.js',
                    array(),
                    wi_asset_version( 'assets/wi-cta-video-native.js' ),
                    true
                );
                ?>

					<div id="wi_ctaVideo">
						<button type="button" class="<?php 
                echo esc_attr( $wi_cta_unmute_class );
                ?>" <?php 
                echo wp_kses_post( $button_style );
                ?> >
							<?php 
                echo esc_html( apply_filters( 'wi_cta_video_unmute_text', __( 'Audio On', 'webinar-ignition' ) ) );
                ?>
						</button>
						<button class="wi_videoPlayerMute">
							<img src="<?php 
                echo esc_url( $assets . 'images/mute.svg' );
                ?>" data-no-lazy="1" class="skip-lazy no-lazy" loading="eager" alt="" />
						</button>
						<video id="wi_ctaVideoPlayer" class="wi_videoPlayer skip-lazy no-lazy" autoplay muted playsinline preload="auto" disablePictureInPicture oncontextmenu="return false;" data-wi-cta-url="<?php 
                echo esc_url( $video_source );
                ?>" data-no-lazy="1" loading="eager" src="<?php 
                echo esc_url( $video_source );
                ?>" type="video/mp4"></video>
					</div>
					<?php 
            } else {
                // #A_youtube_autoplay P2: pull the video id from wherever the host put a YouTube
                // link/embed — the .mp4 field (misused for YouTube) takes priority over the embed
                // code textarea, matching "MP4 field wins the slot" even when it is not an .mp4.
                $wi_yt_source_raw = ( '' !== $wi_video_source_yt_id ? $video_source : do_shortcode( $wi_lp_cta_video_code ) );
                $wi_yt_video_id = ( '' !== $wi_video_source_yt_id ? $wi_video_source_yt_id : wi_cta_extract_youtube_video_id_from_any( $wi_yt_source_raw ) );
                ?>
					<div id="wi_ctaVideo" class="wi-cta-video-embed">
					<?php 
                if ( '' !== $wi_yt_video_id ) {
                    ?>
						<?php 
                    $wi_yt_autoplay_on = !wi_cta_embed_youtube_autoplay_explicitly_off( $wi_yt_source_raw );
                    if ( $wi_yt_autoplay_on ) {
                        // #A_youtube_autoplay: same mute/unmute pair as the MP4 branch — wire it
                        // here as well so the buttons still work when registration-page.js is
                        // present but failed to bind (e.g. an earlier error in that file) or
                        // when the CTA video area renders outside pages that load it. native.js
                        // skips when registration-page.js already bound the pair
                        // (data-wi-mute-wired on #wi_ctaVideo).
                        wp_enqueue_script(
                            'wi-cta-video-native',
                            WEBINARIGNITION_URL . 'assets/wi-cta-video-native.js',
                            array(),
                            wi_asset_version( 'assets/wi-cta-video-native.js' ),
                            true
                        );
                        ?>
							<button type="button" class="<?php 
                        echo esc_attr( $wi_cta_unmute_class );
                        ?>" <?php 
                        echo wp_kses_post( $button_style );
                        ?> >
								<?php 
                        echo esc_html( apply_filters( 'wi_cta_video_unmute_text', __( 'Audio On', 'webinar-ignition' ) ) );
                        ?>
							</button>
							<button class="wi_videoPlayerMute">
								<img src="<?php 
                        echo esc_url( $assets . 'images/mute.svg' );
                        ?>" data-no-lazy="1" class="skip-lazy no-lazy" loading="eager" alt="" />
							</button>
							<?php 
                    }
                    echo wi_cta_embed_youtube_player_html( $wi_yt_video_id, $wi_yt_autoplay_on );
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped inside.
                } else {
                    $wi_cta_embed_html = do_shortcode( $wi_lp_cta_video_code );
                    if ( function_exists( 'webinarignition_print_cta_embed_html' ) ) {
                        webinarignition_print_cta_embed_html( $wi_cta_embed_html, $assets . 'images/novideo.png' );
                    } else {
                        webinarignition_display( $wi_cta_embed_html, '<img src="' . esc_url( $assets . 'images/novideo.png' ) . '" />' );
                    }
                }
                ?>
					</div>
					<?php 
            }
            //end if
        } else {
            echo "<img src='";
            webinarignition_display( $webinar_data->lp_cta_image, esc_url( $assets . 'images/noctaimage.png' ) );
            echo "' height='281' width='500' />";
        }
        //end if
        ?>
		</div>
		<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile',
                'required',
                'readonly',
                'novalidate'
            ], true );
        }
        echo do_shortcode( wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'      => true,
                    'class'      => true,
                    'id'         => true,
                    'data-*'     => true,
                    'required'   => true,
                    'readonly'   => true,
                    'novalidate' => true,
                ),
            ),
            $all_html_tags
         ) ) );
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_optin_headline' ) ) {
    function webinarignition_get_lp_optin_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'optin-headline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_sales_headline' ) ) {
    function webinarignition_get_lp_sales_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'sales-headline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_sales_copy' ) ) {
    function webinarignition_get_lp_sales_copy(  $webinar_data, $display = false  ) {
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        ob_start();
        switch_to_locale( $webinar_data->webinar_lang );
        WebinarignitionManager::webinarignition_load_participant_textdomain( $webinar_data->webinar_lang );
        ?>
		<div class="wiSalesCopy">
			<?php 
        webinarignition_display( do_shortcode( ( isset( $webinar_data->lp_sales_copy ) ? $webinar_data->lp_sales_copy : '' ) ), '<p>' . __( 'Your Amazing sales copy for your webinar would show up here...', 'webinar-ignition' ) . '</p>' );
        ?>
		</div>
		<?php 
        $html = ob_get_clean();
        restore_previous_locale();
        WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
//end if
if ( !function_exists( 'wi_draft_is_visitor_view' ) ) {
    /**
     * #A1502: is the person looking at this draft campaign a plain visitor?
     *
     * A host with preview rights is not a visitor. We reuse the plugin's own detection
     * (`wi_user_can_bypass_wi_funnel_guest_redirects`) instead of inventing a second one, and we
     * keep the historic `edit_posts` gate as well, so this can only ever narrow the visitor group,
     * never widen it.
     */
    function wi_draft_is_visitor_view(  $webinar_data  ) {
        if ( !isset( $webinar_data->webinar_status ) || 'draft' !== $webinar_data->webinar_status ) {
            return false;
        }
        if ( current_user_can( 'edit_posts' ) ) {
            return false;
        }
        if ( function_exists( 'wi_user_can_bypass_wi_funnel_guest_redirects' ) && wi_user_can_bypass_wi_funnel_guest_redirects( (int) get_the_ID() ) ) {
            return false;
        }
        return true;
    }

}
if ( !function_exists( 'wi_draft_visitor_overview_url' ) ) {
    /**
     * #A1502: where a visitor is sent when the campaign is still a draft.
     *
     * Prefers the webinar overview page the plugin creates itself (`wi_grid_page_id`, title
     * "Webinars"). Falls back to the site home when that page is missing, unpublished or is the
     * page we are already on. Never invents a destination.
     */
    function wi_draft_visitor_overview_url() {
        $url = '';
        $page_id = (int) get_option( 'wi_grid_page_id', 0 );
        if ( $page_id > 0 && $page_id !== (int) get_the_ID() && 'page' === get_post_type( $page_id ) && 'publish' === get_post_status( $page_id ) ) {
            $candidate = get_permalink( $page_id );
            if ( is_string( $candidate ) && '' !== $candidate ) {
                $url = $candidate;
            }
        }
        $is_overview = '' !== $url;
        if ( '' === $url ) {
            $url = home_url( '/' );
        }
        return array(
            'url'         => (string) apply_filters( 'wi_draft_visitor_overview_url', $url, $is_overview ),
            'is_overview' => $is_overview,
        );
    }

}
if ( !function_exists( 'wi_render_draft_visitor_notice' ) ) {
    /**
     * #A1502: what a logged-out visitor sees on a draft campaign.
     *
     * Before this, every visitor read "This Webinar Is Unpublished. Publish It To Show" plus a link
     * into a host help article: an instruction written for the host, shown to the wrong person on
     * 85 of 195 registration pages (measured 2026-08-01). The host still reads that sentence in his
     * own orange notice; only the visitor view changed.
     */
    function wi_render_draft_visitor_notice(  $webinar_data  ) {
        $target = wi_draft_visitor_overview_url();
        ?>
		<div class="wi-webinar-not-open" style="margin:0 auto;padding:18px 16px;max-width:34rem;text-align:center;line-height:1.5;">
			<p class="wi-webinar-not-open__title" style="margin:0 0 6px;font-weight:700;font-size:1.05em;"><?php 
        echo esc_html_x( 'This webinar is not open yet.', 'user_journey', 'webinar-ignition' );
        ?></p>
			<p class="wi-webinar-not-open__text" style="margin:0 0 12px;opacity:0.85;"><?php 
        echo esc_html_x( 'The host is still putting this one together. Come back a little later.', 'user_journey', 'webinar-ignition' );
        ?></p>
			<p class="wi-webinar-not-open__link" style="margin:0;"><a href="<?php 
        echo esc_url( $target['url'] );
        ?>"><?php 
        echo ( $target['is_overview'] ? esc_html_x( 'See all webinars', 'user_journey', 'webinar-ignition' ) : esc_html_x( 'Go to the homepage', 'user_journey', 'webinar-ignition' ) );
        ?></a></p>
		</div>
		<?php 
        wi_draft_visitor_redirect_script( $target['url'] );
    }

}
if ( !function_exists( 'wi_draft_visitor_redirect_script' ) ) {
    /**
     * #A1502: send the visitor onwards after 20 seconds.
     *
     * Printed in the footer, not inside the notice, because both opt-in renderers run their markup
     * through `wp_kses_post`, which drops a `<script>` tag. The script bails out when the page still
     * has something to fill in, and a keystroke or a click into a field cancels it, so nobody is
     * pulled out of an action they started.
     */
    function wi_draft_visitor_redirect_script(  $target  ) {
        static $done = false;
        if ( $done || !is_string( $target ) || '' === $target ) {
            return;
        }
        $done = true;
        $safe = esc_url_raw( $target );
        if ( '' === $safe ) {
            return;
        }
        add_action( 'wp_footer', function () use($safe) {
            ?>
<script id="wi-draft-visitor-redirect">
(function () {
	if (!document.querySelector('.wi-webinar-not-open')) { return; }
	// Something to fill in = an opt-in form or a real entry field. Deliberately not <select>:
	// measured on staging, the video player alone puts nine vjs_select_* menus on the page and the
	// timezone picker adds a tenth, none of which is anything a visitor is in the middle of.
	// Touching any control still cancels the move, see focusin below.
	var fields = '#optinBTN, .wi-optin-form, .optinFormArea, input:not([type="hidden"]), textarea';
	if (document.querySelector('#optinBTN, .wi-optin-form, .optinFormArea')) { return; }
	var roots = document.querySelectorAll('#webinarignition, .wi-registration-wrapper, .wi-sc-hosted, .wi-sc-form-wrap');
	for (var i = 0; i < roots.length; i++) {
		if (roots[i].querySelector(fields)) { return; }
	}
	var target = <?php 
            echo wp_json_encode( $safe );
            ?>;
	var timer = window.setTimeout(function () { window.location.href = target; }, 20000);
	var cancel = function () { window.clearTimeout(timer); };
	document.addEventListener('keydown', cancel, { once: true });
	document.addEventListener('focusin', function (e) {
		var t = e.target;
		if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.nodeName)) { cancel(); }
	});
}());
</script>
				<?php 
        }, 99 );
    }

}
if ( !function_exists( 'webinarignition_get_lp_optin_section' ) ) {
    function webinarignition_get_lp_optin_section(  $webinar_data, $display = false  ) {
        // #PREFILL (2026-10-05, Tobias): only the *one-click* form (register-now + login=true) may
        // replace the opt-in section with the auto-register surface. A prefill link
        // (register-now WITHOUT login=true) must render the ordinary form with the fields filled:
        // this surface's own JS otherwise bounces the visitor to the campaign's default page, and
        // the bounce drops register-now, which closes the prefill gate again — the visitor ended up
        // with the wrong page AND an empty form (measured 2026-10-05 on LIVE: both #optName and
        // #optEmail value=""). Without the helper the old behaviour is kept.
        $wi_lp_optin_is_one_click = ( function_exists( 'wi_reg_routing_is_one_click_request' ) ? wi_reg_routing_is_one_click_request() : isset( $_GET['register-now'] ) );
        if ( $wi_lp_optin_is_one_click && !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) ) {
            // Directly call these lines
            set_query_var( 'webinarignition_page', 'auto_register' );
            $html = webinarignition_display_auto_register_page( $webinar_data, $webinar_data->id );
            if ( !$display ) {
                return $html;
            }
        } else {
            $html = webinarignition_get_lp_block_template( $webinar_data, 'optin-section.php' );
            if ( !$display ) {
                return $html;
            }
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile',
                'required',
                'readonly',
                'novalidate'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'      => true,
                    'class'      => true,
                    'id'         => true,
                    'data-*'     => true,
                    'required'   => true,
                    'readonly'   => true,
                    'novalidate' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_lp_optin_form' ) ) {
    function webinarignition_get_lp_optin_form(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'optin-form.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_optin_form_compact' ) ) {
    function webinarignition_get_lp_optin_form_compact(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'optin-form.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_generate_optin_form' ) ) {
    function webinarignition_generate_optin_form(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'optin-form-generate.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'g'          => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'path'       => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'svg'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile',
                'required',
                'readonly',
                'novalidate',
                'transform',
                'fill',
                'focusable',
                'stroke',
                'stroke-width',
                'stroke-linecap',
                'stroke-linejoin'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'      => true,
                    'class'      => true,
                    'id'         => true,
                    'data-*'     => true,
                    'required'   => true,
                    'readonly'   => true,
                    'novalidate' => true,
                ),
            ),
            $all_html_tags
         ) );
        //echo  wp_kses_post($html);//phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_event_dates' ) ) {
    function webinarignition_get_lp_event_dates(  $webinar_data, $display = false  ) {
        ob_start();
        if ( isset( $webinar_data->webinar_date ) && !webinarignition_is_auto( $webinar_data ) && isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status ) {
            $paid_check = 'no';
        } else {
            $paid_check = 'yes';
        }
        // check if campaign ID is in the URL, if so, its the thank you url...
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
            $paid_check = 'yes';
        }
        if ( is_object( $webinar_data ) && isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {
            // Evergreen
            if ( 'yes' === $paid_check ) {
                webinarignition_get_lp_auto_event_dates( $webinar_data, false, true );
            } else {
                ?>
				<div class="autoSep autoSep-a"></div>
				<?php 
            }
        } else {
            webinarignition_get_lp_live_event_dates( $webinar_data, false, true );
        }
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
        //echo  wp_kses_post($html);//phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_event_dates' ) ) {
    function webinarignition_get_lp_event_dates(  $webinar_data, $display = false  ) {
        ob_start();
        if ( property_exists( $webinar_data, 'webinar_date' ) && !webinarignition_is_auto( $webinar_data ) && 'paid' === $webinar_data->paid_status ) {
            $paid_check = 'no';
        } else {
            $paid_check = 'yes';
        }
        // check if campaign ID is in the URL, if so, its the thank you url...
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
            $paid_check = 'yes';
        }
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_event_dates_compact' ) ) {
    function webinarignition_get_lp_event_dates_compact(  $webinar_data, $display = false  ) {
        ob_start();
        if ( !webinarignition_is_auto( $webinar_data ) && 'paid' === $webinar_data->paid_status ) {
            $paid_check = 'no';
        } else {
            $paid_check = 'yes';
        }
        // check if campaign ID is in the URL, if so, its the thank you url...
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
            $paid_check = 'yes';
        }
        if ( is_object( $webinar_data ) && webinarignition_is_auto( $webinar_data ) ) {
            // Evergreen
            if ( 'yes' === $paid_check ) {
                webinarignition_get_lp_auto_event_dates( $webinar_data, true, true );
            } else {
                ?>
				<div class="autoSep autoSep-b"></div>
				<?php 
            }
        } else {
            webinarignition_get_lp_live_event_dates( $webinar_data, true, true );
        }
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
        //echo  wp_kses_post($html);//phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_event_dates' ) ) {
    function webinarignition_get_lp_event_dates(  $webinar_data, $display = false  ) {
        ob_start();
        if ( !webinarignition_is_auto( $webinar_data ) && 'paid' === $webinar_data->paid_status ) {
            $paid_check = 'no';
        } else {
            $paid_check = 'yes';
        }
        // check if campaign ID is in the URL, if so, its the thank you url...
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
            $paid_check = 'yes';
        }
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_auto_event_dates' ) ) {
    function webinarignition_get_lp_auto_event_dates(  $webinar_data, $is_compact = false, $display = false  ) {
        $prefix = 'eventDate-';
        $uid = wp_unique_id( $prefix );
        ob_start();
        if ( 'fixed' === $webinar_data->lp_schedule_type ) {
            require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/fixed-dates.php';
        } elseif ( 'delayed' === $webinar_data->lp_schedule_type ) {
            require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/delayed-dates.php';
        } else {
            require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/custom-dates.php';
        }
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
        //echo  wp_kses_post($html);//phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_event_dates' ) ) {
    function webinarignition_get_lp_event_dates(  $webinar_data, $display = false  ) {
        ob_start();
        if ( !webinarignition_is_auto( $webinar_data ) && 'paid' === $webinar_data->paid_status ) {
            $paid_check = 'no';
        } else {
            $paid_check = 'yes';
        }
        // check if campaign ID is in the URL, if so, its the thank you url...
        if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
            $paid_check = 'yes';
        }
    }

}
if ( !function_exists( 'webinarignition_get_lp_live_event_dates' ) ) {
    function webinarignition_get_lp_live_event_dates(  $webinar_data, $is_compact = false, $display = false  ) {
        global $wp_locale;
        if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
            // old formats
            $webinar_data->time_format = get_option( 'time_format', 'H:i' );
        }
        $prefix = 'eventDate-';
        $uid = wp_unique_id( $prefix );
        $date_format = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::wi_resolve_display_format( $webinar_data, 'date' ) : (( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format' ) )) );
        $time_format = ( isset( $webinar_data->time_format ) ? $webinar_data->time_format : '' );
        $_wi_locale_switched = false;
        $_wi_display_locale = ( !empty( $webinar_data->webinar_lang ) ? ( class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang ) : '' );
        if ( '' !== $_wi_display_locale && class_exists( 'WebinarignitionManager' ) ) {
            WebinarignitionManager::webinarignition_set_locale( $webinar_data );
            $_wi_locale_switched = true;
        } elseif ( '' !== $_wi_display_locale && function_exists( 'switch_to_locale' ) ) {
            $_wi_locale_switched = switch_to_locale( $_wi_display_locale );
        }
        // Month and weekday names come from the GLOBAL WP_Locale object, and a plain
        // switch_to_locale() (which set_locale() uses) reloads translations but never rebuilds it.
        // The object therefore kept the page arm's language, and a French block printed
        // "Di., 15. September 2026" while an English one printed "4. septembre 2026" (measured on
        // page 6519, 2026-11-08). Load the catalog for this block's language and rebuild the object
        // for the duration of the render, then put the page's own catalog back.
        $_wi_core_before = ( function_exists( 'get_locale' ) ? (string) get_locale() : '' );
        $_wi_core_pushed = false;
        if ( '' !== $_wi_display_locale && function_exists( 'load_default_textdomain' ) && class_exists( 'WP_Locale' ) ) {
            if ( !load_default_textdomain( $_wi_display_locale ) ) {
                // No core package for this language (en_US has none by design, and a host's
                // language may ship without one). Then ENGLISH month names, never the previous
                // block's: Grundsatz 6, "100 % oder Englisch, nie ein fremder Rest". Measured on
                // page 6519: the English block printed Spanish month names from the block before it.
                load_default_textdomain( 'en_US' );
            }
            $GLOBALS['wp_locale'] = new WP_Locale();
            $_wi_core_pushed = true;
        }
        // Kernel-first: use WiEventSchedule for DST-correct, self-healing date parsing.
        $webinarDateObject = null;
        $wi_kernel_iana = '';
        if ( class_exists( 'WiEventSchedule' ) ) {
            $wi_dt_immutable = WiEventSchedule::from_campaign_live( $webinar_data );
            if ( $wi_dt_immutable instanceof DateTimeImmutable ) {
                $wi_kernel_iana = WiEventSchedule::normalize_tz( ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) );
                $webinarDateObject = DateTime::createFromFormat( 'U', (string) $wi_dt_immutable->getTimestamp() );
                $webinarDateObject->setTimezone( new DateTimeZone($wi_kernel_iana) );
            }
        }
        // Legacy fallback if kernel unavailable.
        if ( !$webinarDateObject instanceof DateTime ) {
            $webinarDateObject = ( isset( $webinar_data->webinar_date ) ? DateTime::createFromFormat( 'm-d-Y', $webinar_data->webinar_date ) : null );
        }
        if ( $webinarDateObject instanceof DateTime ) {
            $webinarTimestamp = $webinarDateObject->getTimestamp();
            // Format date in the webinar timezone (not the WP site timezone).
            if ( $wi_kernel_iana && function_exists( 'wp_date' ) ) {
                $localized_date = wp_date( $date_format, $webinarTimestamp, new DateTimeZone($wi_kernel_iana) );
            } else {
                $localized_date = date_i18n( $date_format, $webinarTimestamp );
            }
            $localized_month = $wp_locale->get_month( $webinarDateObject->format( 'm' ) );
            $localized_week_day = $wp_locale->get_weekday( $webinarDateObject->format( 'w' ) );
        }
        ob_start();
        if ( $webinarDateObject instanceof DateTime ) {
            if ( $is_compact ) {
                require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/live-dates-compact.php';
            } else {
                require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/live-dates.php';
            }
        }
        $html = ob_get_clean();
        if ( $_wi_core_pushed ) {
            // Back to the page's own month and weekday names.
            load_default_textdomain( ( '' !== $_wi_core_before ? $_wi_core_before : 'en_US' ) );
            $GLOBALS['wp_locale'] = new WP_Locale();
        }
        if ( $_wi_locale_switched && class_exists( 'WebinarignitionManager' ) ) {
            WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
        } elseif ( $_wi_locale_switched ) {
            restore_previous_locale();
        }
        if ( !$display ) {
            return $html;
        }
        $allowed = wp_kses_allowed_html( 'post' );
        $allowed['select'] = array(
            'class'      => true,
            'id'         => true,
            'name'       => true,
            'aria-label' => true,
            'hidden'     => true,
            'style'      => true,
        );
        $allowed['option'] = array(
            'value'    => true,
            'selected' => true,
            'dir'      => true,
        );
        $allowed['optgroup'] = array(
            'label' => true,
            'dir'   => true,
        );
        if ( !isset( $allowed['div'] ) || !is_array( $allowed['div'] ) ) {
            $allowed['div'] = array();
        }
        $allowed['div']['hidden'] = true;
        $allowed['div']['style'] = true;
        $allowed['div']['class'] = true;
        $allowed['div']['aria-live'] = true;
        $allowed['div']['data-wi-webinar-id'] = true;
        $allowed['div']['data-wi-webinar-lang'] = true;
        /*
         * Participant-timezone hidden fields (inc/lp/partials/registration_page/wi-registrant-tz-line.php).
         * `input` is NOT part of wp_kses_allowed_html( 'post' ); without this allowlist the two hidden
         * fields come out as bare `<input value="">` and a visitor sees two empty text boxes under the
         * date (real case 2026-10-21, OptimizePress page on lebedeinenlebenstraum.com). The other date
         * blocks (fixed / delayed / custom) already allow `input`; live was the only one missing it.
         */
        if ( !isset( $allowed['input'] ) || !is_array( $allowed['input'] ) ) {
            $allowed['input'] = array();
        }
        foreach ( array(
            'type',
            'name',
            'class',
            'value',
            'id',
            'autocomplete',
            'aria-label',
            'aria-hidden',
            'data-wi-tz'
        ) as $wi_tz_input_attr ) {
            $allowed['input'][$wi_tz_input_attr] = true;
        }
        echo wp_kses( $html, $allowed );
        //phpcs:ignore
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_host_info' ) ) {
    function webinarignition_get_lp_host_info(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'host-info.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_lp_block_template' ) ) {
    function webinarignition_get_lp_block_template(  $webinar_data, $path  ) {
        extract( (array) webinarignition_get_lp_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        if ( wi_lp_partial_is_available( "inc/lp/partials/registration_page/{$path}" ) ) {
            require wi_premium_path( "inc/lp/partials/registration_page/{$path}" );
        }
        // #J12 (Tobias B, 2026-08-30): restore is active again — only the WI block renders in the
        // campaign language, the rest of the page keeps the site language. The scope-keyed stack in
        // WebinarignitionManager (set_locale/restore_locale) makes this safe: restore only pops its
        // own frame, so a second campaign block on the same page still speaks its own language.
        WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
        $html = ob_get_clean();
        return $html;
    }

}
if ( !function_exists( 'webinarignition_get_lp_templates_vars' ) ) {
    function webinarignition_get_lp_templates_vars(  $webinar_data  ) {
        global $webinarignition_lp_templates_vars;
        if ( empty( $webinarignition_lp_templates_vars ) ) {
            $webinarignition_lp_templates_vars = array();
        }
        $webinarignition_lp_templates_vars = array_merge( webinarignition_get_global_templates_vars( $webinar_data ), $webinarignition_lp_templates_vars );
        /**
         * @var $input_get
         * @var $is_preview
         * @var $webinar_id
         * @var $webinarId
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         */
        extract( $webinarignition_lp_templates_vars );
        //phpcs:ignore
        if ( !isset( $webinarignition_lp_templates_vars['paid_check'] ) || !isset( $webinarignition_lp_templates_vars['paid_check_js'] ) ) {
            if ( isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status ) {
                $paid_check = 'no';
            } else {
                $paid_check = 'yes';
            }
            // check if campaign ID is in the URL, if so, its the thank you url...
            if ( is_object( $webinar_data ) && property_exists( $webinar_data, 'paid_code' ) && isset( $input_get[$webinar_data->paid_code] ) ) {
                $paid_check = 'yes';
            }
            $webinarignition_lp_templates_vars['paid_check'] = $paid_check;
        }
        //end if
        if ( !isset( $webinarignition_lp_templates_vars['loginUrl'] ) || !isset( $webinarignition_lp_templates_vars['user_info'] ) ) {
            $user_info = array();
            $loginUrl = '';
            if ( !empty( $webinar_data->fb_id ) && !empty( $webinar_data->fb_secret ) ) {
                if ( wi_lp_partial_is_available( 'inc/lp/fbaccess.php' ) ) {
                    include WEBINARIGNITION_PATH . 'inc/lp/fbaccess.php';
                }
                /**
                 * @var $user_info
                 */
                $isSigningUpWithFB = true;
                $fbUserData['name'] = $user_info['name'];
                $fbUserData['email'] = $user_info['email'];
            }
            $webinarignition_lp_templates_vars['loginUrl'] = $loginUrl;
            $webinarignition_lp_templates_vars['user_info'] = $user_info;
        }
        return $webinarignition_lp_templates_vars;
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lp_arintegration' ) ) {
    function webinarignition_get_lp_arintegration(  $webinar_data, $display = false  ) {
        $html = '';
        // if( !empty($webinar_data->ar_url) && !empty($webinar_data->ar_method)) {
        // ob_start();
        //
        ?>
	<!--        <div class="arintegration" style="display:none;">-->
	<!--            --><?php 
        // include(WEBINARIGNITION_PATH . "inc/lp/ar_form.php");
        ?>
	<!--        </div>-->
	<!--        -->
		<?php 
        // $html = ob_get_clean();
        // }
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
//end if
// --------------------------------------------------------------------------------
// region ThankYou Page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_ty_banner' ) ) {
    function webinarignition_get_ty_banner(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_banner( $webinar_data, false );
        if ( !$display ) {
            return $html;
        }
        // Same markup/escaping as webinarignition_get_lp_banner(); empty string when no asset.
        echo $html;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

}
if ( !function_exists( 'webinarignition_get_ty_headline' ) ) {
    function webinarignition_get_ty_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-headline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_wi_ty_gb_right_col_modifier_class' ) ) {
    /**
     * Modifier class for Gutenberg thank-you right column when #wi_ctaVideo is not output (see ty_message_area.php).
     *
     * @param object $webinar_data Webinar data object.
     * @return string Empty string or 'wi-ty-gb__col--no-cta-video'.
     */
    function webinarignition_wi_ty_gb_right_col_modifier_class(  $webinar_data  ) {
        if ( empty( $webinar_data->id ) ) {
            return 'wi-ty-gb__col--no-cta-video';
        }
        global $webinarignition_shortcode_params;
        $webinarignition_shortcode_params = (array) $webinarignition_shortcode_params;
        $wi_sp = ( isset( $webinarignition_shortcode_params[absint( $webinar_data->id )] ) ? $webinarignition_shortcode_params[absint( $webinar_data->id )] : null );
        $wi_video_src = ( is_array( $wi_sp ) && !empty( $wi_sp['custom_video_url'] ) ? $wi_sp['custom_video_url'] : (( !empty( $webinar_data->ty_cta_video_url ) ? (string) $webinar_data->ty_cta_video_url : '' )) );
        if ( '' === trim( (string) $wi_video_src ) && 'image' !== (string) ($webinar_data->ty_cta_type ?? '') && isset( $webinar_data->lp_cta_type, $webinar_data->lp_cta_video_url ) && ('video' === (string) $webinar_data->lp_cta_type || function_exists( 'wi_cta_type_is_video_and_animation' ) && wi_cta_type_is_video_and_animation( $webinar_data->lp_cta_type )) && '' !== trim( (string) $webinar_data->lp_cta_video_url ) ) {
            $wi_video_src = (string) $webinar_data->lp_cta_video_url;
        }
        // Must match ty_message_area.php: any non-empty TY (or LP fallback) video URL or explicit video type outputs #wi_ctaVideo.
        $wi_has_cta_video_block = 'video' === (string) $webinar_data->ty_cta_type || '' !== trim( (string) $wi_video_src );
        return ( $wi_has_cta_video_block ? '' : 'wi-ty-gb__col--no-cta-video' );
    }

}
if ( !function_exists( 'webinarignition_get_ty_message_area' ) ) {
    function webinarignition_get_ty_message_area(  $webinar_data, $display = false  ) {
        ob_start();
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty_message_area.php' );
        $extra_output = ob_get_clean();
        $html .= $extra_output;
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_ty_reminders_block' ) ) {
    function webinarignition_get_ty_reminders_block(  $webinar_data, $display = false  ) {
        /**
         * @var $instantTest
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        ?>
		<div class="remindersBlock" <?php 
        echo esc_attr( $instantTest );
        ?> >
			<?php 
        webinarignition_get_ty_calendar_reminder( $webinar_data, true );
        ?>

			<!-- PHONE REMINDER -->
			<?php 
        webinarignition_get_ty_sms_reminder( $webinar_data, true );
        ?>
		</div>
		<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
//end if
if ( !function_exists( 'webinarignition_get_ty_calendar_reminder' ) ) {
    function webinarignition_get_ty_calendar_reminder(  $webinar_data, $display = false  ) {
        if ( webinarignition_is_instant_lead( $webinar_data ) ) {
            return;
        }
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-calendar-reminder.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_calendar_reminder_google' ) ) {
    function webinarignition_get_ty_calendar_reminder_google(  $webinar_data, $display = false  ) {
        if ( class_exists( 'WiCalendarExport' ) && WiCalendarExport::is_ty_calendar_disabled() ) {
            return ( $display ? '' : '' );
        }
        /**
         * @var $leadId
         * @var $lead
         * @var $is_preview
         * @var $input_get
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        $googleCalendarURL = '#';
        if ( !WebinarignitionManager::webinarignition_url_is_preview_page() ) {
            if ( class_exists( 'WiCalendarExport' ) ) {
                $calendar_link = WiCalendarExport::build_ty_calendar_button_link( $webinar_data, 'google', ( isset( $lead ) ? $lead : null ) );
                if ( $calendar_link['missing'] ) {
                    $hint = esc_html__( 'Add to calendar is available after registration when your personal link is ready.', 'webinar-ignition' );
                    if ( $display ) {
                        echo '<p class="warning-text-ty">' . $hint . '</p>';
                        //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                    return '';
                }
                $googleCalendarURL = $calendar_link['url'];
            } else {
                $calendarType = 'googlecalendar';
                if ( webinarignition_is_auto( $webinar_data ) ) {
                    $calendarType .= 'A';
                }
                $base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
                $googleCalendarURL = add_query_arg( array(
                    $calendarType => '1',
                    'lid'         => $leadId,
                ), $base_url );
            }
        }
        ob_start();
        ?>
	<div class="wp-block-button wi-calendar-btn">
		<a href="<?php 
        echo esc_url( $googleCalendarURL );
        ?>"
		   class="wp-block-button__link wp-element-button"
		   target="_blank" rel="noopener noreferrer">
			<?php 
        echo wi_fa3_icon( 'google-plus', array(
            'attrs' => array(
                'aria-hidden' => 'true',
            ),
        ) );
        ?>
			<?php 
        webinarignition_display( $webinar_data->ty_calendar_google, __( 'Google Calendar', 'webinar-ignition' ) );
        ?>
		</a>
	</div>
	<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses( $html, array(
            'div' => array(
                'class' => true,
            ),
            'a'   => array(
                'href'   => true,
                'class'  => true,
                'target' => true,
                'rel'    => true,
            ),
            'i'   => array(
                'class'       => true,
                'aria-hidden' => true,
            ),
        ) );
    }

}
//end if
if ( !function_exists( 'webinarignition_get_ty_calendar_reminder_outlook' ) ) {
    function webinarignition_get_ty_calendar_reminder_outlook(  $webinar_data, $display = false  ) {
        if ( class_exists( 'WiCalendarExport' ) && WiCalendarExport::is_ty_calendar_disabled() ) {
            return ( $display ? '' : '' );
        }
        /**
         * @var $leadId
         * @var $is_preview
         * @var $input_get["webinar"]
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        $iCalendarURL = '#';
        if ( !WebinarignitionManager::webinarignition_url_is_preview_page() ) {
            if ( webinarignition_is_auto( $webinar_data ) && $lead && 'yes' === $lead->trk8 ) {
                return;
            }
            if ( class_exists( 'WiCalendarExport' ) ) {
                $calendar_link = WiCalendarExport::build_ty_calendar_button_link( $webinar_data, 'ics', ( isset( $lead ) ? $lead : null ) );
                if ( $calendar_link['missing'] ) {
                    $hint = esc_html__( 'Add to calendar is available after registration when your personal link is ready.', 'webinar-ignition' );
                    if ( $display ) {
                        echo '<p class="warning-text-ty">' . $hint . '</p>';
                        //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    }
                    return '';
                }
                $iCalendarURL = $calendar_link['url'];
            } else {
                $calendarType = 'ics';
                if ( webinarignition_is_auto( $webinar_data ) ) {
                    $calendarType .= 'A';
                }
                $thankyou_URL = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'webinar' );
                $iCalendarURL = add_query_arg( array(
                    $calendarType => '1',
                    'lid'         => $leadId,
                ), $thankyou_URL );
            }
        }
        ob_start();
        ?>
	<div class="wp-block-button wi-calendar-btn">
		<a href="<?php 
        echo esc_url( $iCalendarURL );
        ?>"
		   class="wp-block-button__link wp-element-button"
		   target="_blank" rel="noopener noreferrer">
			<?php 
        echo wi_fa3_icon( 'calendar', array(
            'attrs' => array(
                'aria-hidden' => 'true',
            ),
        ) );
        ?>
			<?php 
        webinarignition_display( $webinar_data->ty_calendar_ical, __( 'iCal / Outlook', 'webinar-ignition' ) );
        ?>
		</a>
	</div>
	<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses( $html, array(
            'div' => array(
                'class' => true,
            ),
            'a'   => array(
                'href'   => true,
                'class'  => true,
                'target' => true,
                'rel'    => true,
            ),
            'i'   => array(
                'class'       => true,
                'aria-hidden' => true,
            ),
        ) );
    }

}
//end if
if ( !function_exists( 'webinarignition_is_instant_lead' ) ) {
    function webinarignition_is_instant_lead(  $webinar_data  ) {
        if ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {
            extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
            //phpcs:ignore
            return isset( $lead ) && isset( $lead->trk8 ) && 'yes' === $lead->trk8;
        }
        return false;
    }

}
if ( !function_exists( 'webinarignition_get_ty_sms_reminder' ) ) {
    function webinarignition_get_ty_sms_reminder(  $webinar_data, $display = false  ) {
        if ( webinarignition_is_instant_lead( $webinar_data ) ) {
            return;
        }
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-sms-reminder.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_sms_reminder_compact' ) ) {
    function webinarignition_get_ty_sms_reminder_compact(  $webinar_data, $display = false  ) {
        if ( webinarignition_is_instant_lead( $webinar_data ) ) {
            return;
        }
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-sms-reminder-compact.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_webinar_url' ) ) {
    function webinarignition_get_ty_webinar_url(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-webinar-url.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_ty_webinar_url_inline' ) ) {
    function webinarignition_get_ty_webinar_url_inline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-webinar-url-inline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_ticket_date' ) ) {
    function webinarignition_get_ty_ticket_date(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-ticket-date.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_date_time_inline' ) ) {
    function webinarignition_get_date_time_inline(  $webinar_data, $display = false  ) {
        /**
         * @var $is_preview
         * @var $autoDate_format
         * @var $autoTime
         * @var $isAuto
         * @var $autoTimeNoTZ
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        echo esc_attr( $autoDate_format );
        echo ' ' . esc_attr( $autoTimeNoTZ );
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
//end if
if ( !function_exists( 'webinarignition_get_date_inline' ) ) {
    function webinarignition_get_date_inline(  $webinar_data, $display = false  ) {
        /**
         * @var $autoDate_format
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        ?>
		<span class="wi-date-inline">
			<?php 
        echo esc_html( $autoDate_format );
        ?>
		</span>
		<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_time_inline' ) ) {
    function webinarignition_get_time_inline(  $webinar_data, $display = false  ) {
        /**
         * @var $autoTimeNoTZ
         * @var $autoTime
         * @var $isAuto
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        ?>
		<span class="wi-time-inline">
			<?php 
        echo esc_html( $autoTimeNoTZ );
        ?>
		</span>
		<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_timezone_inline' ) ) {
    function webinarignition_get_timezone_inline(  $webinar_data, $display = false  ) {
        /**
         * @var $autoTimeTZ
         * @var $autoTimeNoTZ
         * @var $autoTime
         * @var $isAuto
         */
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        // phpcs:ignore
        ob_start();
        ?>
		<span class="wi-timezone-inline">
			<?php 
        echo esc_html( $autoTimeTZ );
        ?>
		</span>
		<?php 
        $html = ob_get_clean();
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        // phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_ticket_webinar' ) ) {
    function webinarignition_get_ty_ticket_webinar(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-ticket-webinar.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_ticket_webinar_inline' ) ) {
    function webinarignition_get_ty_ticket_webinar_inline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-ticket-webinar-inline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_ticket_host' ) ) {
    function webinarignition_get_ty_ticket_host(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-ticket-host.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_ticket_host_inline' ) ) {
    function webinarignition_get_ty_ticket_host_inline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-ticket-host-inline.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_countdown' ) ) {
    function webinarignition_get_ty_countdown(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-countdown.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_countdown_compact' ) ) {
    function webinarignition_get_ty_countdown_compact(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-countdown-compact.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_register_wi_event_countdown_assets' ) ) {
    /**
     * Register the shared countdown assets. Safe to call more than once.
     */
    function webinarignition_register_wi_event_countdown_assets() {
        if ( !wp_script_is( 'wi_event_countdown_js', 'registered' ) ) {
            wp_register_script(
                'wi_event_countdown_js',
                WEBINARIGNITION_URL . 'inc/lp/js/wi-event-countdown.js',
                array(),
                ( function_exists( 'wi_asset_version' ) ? wi_asset_version( 'inc/lp/js/wi-event-countdown.js' ) : WEBINARIGNITION_VERSION ),
                true
            );
            wp_localize_script( 'wi_event_countdown_js', 'wiEventCountdownL10n', array(
                'dh' => _x( '%1$dd %2$dh', 'countdown duration days and hours', 'webinar-ignition' ),
                'hm' => _x( '%1$dh %2$dm', 'countdown duration hours and minutes', 'webinar-ignition' ),
                'm'  => _x( '%1$dm', 'countdown duration minutes', 'webinar-ignition' ),
            ) );
        }
        if ( !wp_style_is( 'wi_event_countdown_css', 'registered' ) ) {
            wp_register_style(
                'wi_event_countdown_css',
                WEBINARIGNITION_URL . 'inc/lp/css/wi-event-countdown.css',
                array(),
                ( function_exists( 'wi_asset_version' ) ? wi_asset_version( 'inc/lp/css/wi-event-countdown.css' ) : WEBINARIGNITION_VERSION )
            );
        }
    }

}
if ( !function_exists( 'webinarignition_enqueue_wi_event_countdown_assets' ) ) {
    function webinarignition_enqueue_wi_event_countdown_assets() {
        webinarignition_register_wi_event_countdown_assets();
        wp_enqueue_script( 'wi_event_countdown_js' );
        wp_enqueue_style( 'wi_event_countdown_css' );
    }

}
if ( !function_exists( 'webinarignition_render_wi_event_countdown' ) ) {
    /**
     * Shared, page-agnostic event countdown.
     *
     * Deliberately uses include (not include_once): several surfaces may render
     * more than one instance on the same page.
     *
     * @param array $args See inc/lp/partials/shared/wi-event-countdown.php.
     * @return string
     */
    function webinarignition_render_wi_event_countdown(  $args  ) {
        $args = ( is_array( $args ) ? $args : array() );
        if ( empty( $args['target_unix'] ) ) {
            return '';
        }
        $wi_cd_target_unix = (int) $args['target_unix'];
        $wi_cd_server_unix = ( isset( $args['server_unix'] ) ? (int) $args['server_unix'] : time() );
        $wi_cd_surface = ( isset( $args['surface'] ) ? (string) $args['surface'] : 'reg' );
        $wi_cd_variant = ( isset( $args['variant'] ) ? (string) $args['variant'] : 'inline' );
        $wi_cd_precision = ( isset( $args['precision'] ) ? (string) $args['precision'] : 'second' );
        $wi_cd_label = ( isset( $args['label'] ) ? (string) $args['label'] : '' );
        $wi_cd_elapsed_label = ( isset( $args['elapsed_label'] ) ? (string) $args['elapsed_label'] : '' );
        $wi_cd_started_label = ( isset( $args['started_label'] ) ? (string) $args['started_label'] : '' );
        $wi_cd_show_elapsed = !empty( $args['show_elapsed'] );
        $wi_cd_extra_class = ( isset( $args['extra_class'] ) ? (string) $args['extra_class'] : '' );
        $wi_cd_style = ( isset( $args['style'] ) ? (string) $args['style'] : '' );
        // Assets load only where a countdown is actually rendered.
        webinarignition_enqueue_wi_event_countdown_assets();
        ob_start();
        include WEBINARIGNITION_PATH . 'inc/lp/partials/shared/wi-event-countdown.php';
        return ob_get_clean();
    }

}
if ( !function_exists( 'webinarignition_render_event_countdown_bar' ) ) {
    /**
     * The shared countdown in its light orange bar.
     *
     * One look for the grid card (between date and time) and the registration
     * page (under the date line), decided by Tobias on 2026-11-12: background
     * rgba(249,105,53,.13), text #c2410c, radius 9px, clock on the left.
     * Returns an empty string when there is nothing to count down, so a caller
     * never prints an empty bar.
     *
     * @param array $args Same arguments as webinarignition_render_wi_event_countdown().
     * @return string
     */
    function webinarignition_render_event_countdown_bar(  $args  ) {
        $args = ( is_array( $args ) ? $args : array() );
        $countdown = webinarignition_render_wi_event_countdown( $args );
        if ( '' === trim( (string) $countdown ) ) {
            return '';
        }
        $surface = ( isset( $args['surface'] ) ? (string) $args['surface'] : 'grid' );
        $modifier = ( in_array( $surface, array('grid', 'reg'), true ) ? $surface : 'grid' );
        // The countdown can be pending (event already started when the page was cached). The
        // wrapper has to be hidden with it, or an empty orange bar is left standing.
        $pending = false !== strpos( $countdown, 'wi-cd-pending' );
        $html = '<div class="wi-cd-bar wi-cd-bar--' . esc_attr( $modifier ) . (( $pending ? ' wi-cd-bar--pending' : '' )) . '">';
        $html .= '<svg class="wi-cd-bar__clock" width="13" height="13" viewBox="0 0 512 512" fill="currentColor" aria-hidden="true" focusable="false"><path d="M256 0a256 256 0 1 1 0 512A256 256 0 1 1 256 0zM232 120l0 136c0 8 4 15.5 10.7 20l96 64c11 7.4 25.9 4.4 33.3-6.7s4.4-25.9-6.7-33.3L280 243.2 280 120c0-13.3-10.7-24-24-24s-24 10.7-24 24z"/></svg>';
        $html .= $countdown;
        $html .= '</div>';
        return $html;
    }

}
if ( !function_exists( 'webinarignition_ty_countdown_unit_labels' ) ) {
    /**
     * Singular/plural unit labels for the thank-you countdown boxes.
     *
     * Replaces the label arrays the old jquery-countdown received via
     * webinarData (labels/labels1). Rendered into the block markup, so the
     * engine only swaps singular/plural at runtime.
     *
     * @return array[] { d/h/m/s: array{ one: string, many: string } }
     */
    function webinarignition_ty_countdown_unit_labels() {
        return array(
            'd' => array(
                'one'  => __( 'Day', 'webinar-ignition' ),
                'many' => __( 'Days', 'webinar-ignition' ),
            ),
            'h' => array(
                'one'  => __( 'Hour', 'webinar-ignition' ),
                'many' => __( 'Hours', 'webinar-ignition' ),
            ),
            'm' => array(
                'one'  => __( 'Minute', 'webinar-ignition' ),
                'many' => __( 'Minutes', 'webinar-ignition' ),
            ),
            's' => array(
                'one'  => __( 'Second', 'webinar-ignition' ),
                'many' => __( 'Seconds', 'webinar-ignition' ),
            ),
        );
    }

}
if ( !function_exists( 'webinarignition_render_ty_countdown_blocks' ) ) {
    /**
     * Thank-you page countdown in the classic "Kästen" look (days / hours /
     * minutes / seconds boxes) — server-rendered, driven by the shared
     * wi-event-countdown engine instead of the old jquery-countdown plugin.
     *
     * The emitted DOM mirrors what jquery-countdown used to build into
     * #defaultCountdown (.countdown_row / .countdown_section /
     * .countdown_amount), so every existing TY countdown stylesheet
     * (ty-countdown-grid.css, countdown-ty.css, …) keeps applying unchanged.
     *
     * @param object      $webinar_data Campaign row.
     * @param object|null $lead         Lead row, when one exists.
     * @param array|null  $anchor       Pre-resolved WiEventSchedule anchor (optional).
     * @return string HTML for the #defaultCountdown container (empty boxes only when no anchor).
     */
    function webinarignition_render_ty_countdown_blocks(  $webinar_data, $lead = null, $anchor = null  ) {
        if ( !is_array( $anchor ) || empty( $anchor['target'] ) ) {
            if ( !is_object( $webinar_data ) || !class_exists( 'WiEventSchedule' ) ) {
                return '<div id="defaultCountdown" class="hasCountdown"></div>';
            }
            $anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, ( is_object( $lead ) ? $lead : null ) );
        }
        if ( !is_array( $anchor ) || empty( $anchor['target'] ) ) {
            return '<div id="defaultCountdown" class="hasCountdown"></div>';
        }
        $target = (int) $anchor['target'];
        $server = ( !empty( $anchor['server'] ) ? (int) $anchor['server'] : time() );
        // Assets load only where a countdown is actually rendered.
        if ( function_exists( 'webinarignition_enqueue_wi_event_countdown_assets' ) ) {
            webinarignition_enqueue_wi_event_countdown_assets();
        }
        $diff = max( 0, $target - $server );
        $days = (int) floor( $diff / 86400 );
        $secs = $diff % 86400;
        $hours = (int) floor( $secs / 3600 );
        $mins = (int) floor( $secs % 3600 / 60 );
        $secs2 = $secs % 60;
        $labels = ( function_exists( 'webinarignition_ty_countdown_unit_labels' ) ? webinarignition_ty_countdown_unit_labels() : array() );
        // Units to render. The old plugin hid the day box once fewer than 24h
        // were left ('d' in the format only shows while non-zero).
        $units = array();
        if ( $days > 0 ) {
            $units[] = array('d', $days);
        }
        $units[] = array('h', $hours);
        $units[] = array('m', $mins);
        $units[] = array('s', $secs2);
        $show_class = ( count( $units ) > 3 ? 'countdown_show4' : 'countdown_show3' );
        $html = '<div id="defaultCountdown" class="hasCountdown"';
        $html .= ' data-wi-cd-target-unix="' . esc_attr( (string) $target ) . '"';
        $html .= ' data-wi-cd-server-unix="' . esc_attr( (string) $server ) . '"';
        $html .= ' data-wi-cd-precision="second" data-wi-cd-elapsed="0">';
        $html .= '<span class="countdown_row ' . $show_class . '">';
        foreach ( $units as $unit_def ) {
            list( $unit, $amount ) = $unit_def;
            $amount = (int) $amount;
            $label = ( isset( $labels[$unit] ) ? $labels[$unit] : array(
                'one'  => '',
                'many' => '',
            ) );
            $html .= '<span class="countdown_section" data-wi-cd-unit="' . esc_attr( $unit ) . '"';
            $html .= ' data-wi-cd-label-one="' . esc_attr( $label['one'] ) . '"';
            $html .= ' data-wi-cd-label-many="' . esc_attr( $label['many'] ) . '">';
            $html .= '<span class="countdown_amount">' . esc_html( (string) $amount ) . '</span><br/>';
            $html .= esc_html( ( 1 === $amount && '' !== $label['one'] ? $label['one'] : $label['many'] ) );
            $html .= '</span>';
        }
        $html .= '</span></div>';
        return $html;
    }

}
if ( !function_exists( 'webinarignition_wi_event_countdown_anchor' ) ) {
    /**
     * Start anchor for the countdown. Returns null whenever there is no single
     * definite start time (evergreen without a lead, incomplete campaign data).
     *
     * @param object      $webinar_data Campaign row.
     * @param object|null $lead         Lead row, when one exists.
     * @return array|null
     */
    function webinarignition_wi_event_countdown_anchor(  $webinar_data, $lead = null  ) {
        if ( !is_object( $webinar_data ) || !class_exists( 'WiEventSchedule' ) ) {
            return null;
        }
        $anchor = WiEventSchedule::ty_countdown_anchor_unix( $webinar_data, ( is_object( $lead ) ? $lead : null ) );
        if ( !is_array( $anchor ) || empty( $anchor['target'] ) ) {
            return null;
        }
        return $anchor;
    }

}
if ( !function_exists( 'webinarignition_get_reg_countdown' ) ) {
    function webinarignition_get_reg_countdown(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_lp_block_template( $webinar_data, 'reg-countdown.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_share_gift' ) ) {
    function webinarignition_get_ty_share_gift(  $webinar_data, $display = false  ) {
        if ( isset( $webinar_data->ty_share_toggle ) && 'none' === $webinar_data->ty_share_toggle ) {
            $html = '';
        } else {
            $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-share-gift.php' );
        }
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_share_gift_compact' ) ) {
    function webinarignition_get_ty_share_gift_compact(  $webinar_data, $display = false  ) {
        if ( 'none' === $webinar_data->ty_share_toggle ) {
            $html = '';
        } else {
            $html = webinarignition_get_ty_block_template( $webinar_data, 'ty-share-gift-compact.php' );
        }
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_ty_block_template' ) ) {
    function webinarignition_get_ty_block_template(  $webinar_data, $path  ) {
        extract( (array) webinarignition_get_ty_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        if ( wi_lp_partial_is_available( "inc/lp/partials/thank_you_page/{$path}" ) ) {
            require_once wi_premium_path( "inc/lp/partials/thank_you_page/{$path}" );
        }
        return ob_get_clean();
    }

}
if ( !function_exists( 'wi_sanitize_php_timezone_identifier' ) ) {
    /**
     * Valid PHP timezone for DateTimeZone / webinarignition_get_time_tz when campaign data is incomplete or invalid.
     *
     * @param string $tz Raw timezone string from DB or derived value.
     * @return string
     */
    function wi_sanitize_php_timezone_identifier(  $tz  ) {
        $tz = ( is_string( $tz ) ? trim( $tz ) : '' );
        if ( '' === $tz ) {
            if ( function_exists( 'wp_timezone_string' ) ) {
                $fb = wp_timezone_string();
                if ( is_string( $fb ) && $fb !== '' ) {
                    return $fb;
                }
            }
            return 'UTC';
        }
        try {
            new DateTimeZone($tz);
            return $tz;
        } catch ( Exception $e ) {
            if ( function_exists( 'wp_timezone_string' ) ) {
                $fb = wp_timezone_string();
                if ( is_string( $fb ) && $fb !== '' ) {
                    return $fb;
                }
            }
            return 'UTC';
        }
    }

}
if ( !function_exists( 'webinarignition_get_ty_templates_vars' ) ) {
    function webinarignition_get_ty_templates_vars(  $webinar_data  ) {
        global $webinarignition_ty_templates_vars;
        $date_format = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format' ) );
        if ( !empty( $webinar_data->time_format ) && ('12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format) ) {
            // old formats
            $webinar_data->time_format = get_option( 'time_format', 'H:i' );
        }
        if ( empty( $webinarignition_ty_templates_vars ) ) {
            $webinarignition_ty_templates_vars = array();
        }
        $webinarignition_ty_templates_vars = array_merge( webinarignition_get_global_templates_vars( $webinar_data ), $webinarignition_ty_templates_vars );
        /**
         * @var $input_get
         * @var $is_preview
         * @var $webinar_id
         * @var $webinarId
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         */
        extract( $webinarignition_ty_templates_vars );
        //phpcs:ignore
        $wi_ty_is_preview = ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'is_preview_display_context' ) ? WiEventSchedule::is_preview_display_context() : !empty( $is_preview ) );
        if ( !$wi_ty_is_preview && (empty( $lead ) || !is_object( $lead ) || isset( $lead->ID ) && '11111' === (string) $lead->ID) && !empty( $leadinfo ) && is_object( $leadinfo ) ) {
            $lead = $leadinfo;
        }
        if ( !$wi_ty_is_preview && (empty( $lead ) || !is_object( $lead ) || isset( $lead->ID ) && '11111' === (string) $lead->ID) && function_exists( 'webinarignition_get_lead_info' ) && !empty( $input_get['lid'] ) ) {
            $wi_ty_req_lid = trim( rawurldecode( sanitize_text_field( wp_unslash( $input_get['lid'] ) ) ) );
            if ( '' !== $wi_ty_req_lid && 0 !== strcasecmp( $wi_ty_req_lid, '[lead_id]' ) ) {
                // Hash-gate: the TY lead comes from ?lid=; resolve through the ONE guarded resolver
                // so a numeric id never renders a stranger's identity (host preview exempt).
                $wi_ty_req_lead = ( function_exists( 'wi_resolve_participant_lead' ) ? wi_resolve_participant_lead( $wi_ty_req_lid, $webinar_data, false ) : webinarignition_get_lead_info( $wi_ty_req_lid, $webinar_data ) );
                if ( is_object( $wi_ty_req_lead ) ) {
                    $lead = $wi_ty_req_lead;
                    $webinarignition_ty_templates_vars['lead'] = $lead;
                }
            }
        }
        if ( !isset( $webinarignition_ty_templates_vars['instantTest'] ) ) {
            $instantTest = '';
            if ( $isAuto && !empty( $lead ) && !empty( $lead->trk8 ) && 'yes' === $lead->trk8 ) {
                $instantTest = "style='display:none;'";
            }
            $webinarignition_ty_templates_vars['instantTest'] = $instantTest;
        }
        if ( !isset( $webinarignition_ty_templates_vars['autoTZ'] ) || !isset( $webinarignition_ty_templates_vars['autoDate_format'] ) || !isset( $webinarignition_ty_templates_vars['autoTime'] ) || !isset( $webinarignition_ty_templates_vars['liveEventMonth'] ) || !isset( $webinarignition_ty_templates_vars['liveEventDateDigit'] ) ) {
            if ( $isAuto ) {
                $autoDate_format = webinarignition_display_date( $webinar_data, $lead );
                $autoTime = webinarignition_display_time( $webinar_data, $lead );
                $autoTimeNoTZ = webinarignition_display_time( $webinar_data, $lead, false );
                $liveEventMonth = webinarignition_event_month( $webinar_data, $lead );
                $liveEventDateDigit = webinarignition_event_day( $webinar_data, $lead );
                $autoTZ = false;
                $autoTimeTZ = '';
                if ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'event_display_context' ) ) {
                    $wi_participant_time = WiEventSchedule::event_display_context(
                        $webinar_data,
                        $lead,
                        $wi_ty_is_preview,
                        $date_format,
                        $webinar_data->time_format
                    );
                    if ( !empty( $wi_participant_time['date'] ) ) {
                        $autoDate_format = (string) $wi_participant_time['date'];
                    }
                    if ( !empty( $wi_participant_time['time'] ) ) {
                        $autoTime = (string) $wi_participant_time['time'];
                        $autoTimeNoTZ = $autoTime;
                    }
                    $autoTimeTZ = ( isset( $wi_participant_time['iana'] ) ? (string) $wi_participant_time['iana'] : '' );
                }
                $webinarignition_ty_templates_vars['autoTimeNoTZ'] = $autoTimeNoTZ;
                $webinarignition_ty_templates_vars['autoTimeTZ'] = $autoTimeTZ;
            } else {
                // Live webinar: preview uses webinar time, participants use their lead timezone.
                if ( class_exists( 'WiEventSchedule' ) && method_exists( 'WiEventSchedule', 'event_display_context' ) ) {
                    $wi_participant_time = WiEventSchedule::event_display_context(
                        $webinar_data,
                        $lead,
                        $wi_ty_is_preview,
                        $date_format,
                        $webinar_data->time_format
                    );
                    $autoDate_format = ( isset( $wi_participant_time['date'] ) ? (string) $wi_participant_time['date'] : '' );
                    $autoTime = ( isset( $wi_participant_time['time'] ) ? (string) $wi_participant_time['time'] : '' );
                    $autoTimeNoTZ = $autoTime;
                    $autoTimeTZ = ( isset( $wi_participant_time['iana'] ) ? (string) $wi_participant_time['iana'] : '' );
                    $wi_tz_safe = ( !empty( $wi_participant_time['iana'] ) ? (string) $wi_participant_time['iana'] : wi_sanitize_php_timezone_identifier( ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' ) ) );
                } elseif ( class_exists( 'WiEventSchedule' ) ) {
                    $autoDate_format = WiEventSchedule::get_live_date_formatted( $webinar_data, $date_format );
                    $append_tz = !empty( $webinar_data->display_tz ) && 'yes' === $webinar_data->display_tz;
                    $autoTime = WiEventSchedule::get_live_time_formatted( $webinar_data, null, $append_tz );
                    $autoTimeNoTZ = WiEventSchedule::get_live_time_formatted( $webinar_data, null, false );
                    $time_format = $webinar_data->time_format;
                    $autoTime_format = ( !empty( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '00:00' );
                    $timeonly = ( empty( $webinar_data->display_tz ) || !empty( $webinar_data->display_tz ) && 'yes' === $webinar_data->display_tz ? false : true );
                    $wi_tz_safe = wi_sanitize_php_timezone_identifier( ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' ) );
                    $autoTimeTZ = webinarignition_get_time_tz(
                        $autoTime_format,
                        $time_format,
                        $wi_tz_safe,
                        true,
                        $timeonly
                    );
                } else {
                    $autoDate_format = webinarignition_get_translated_date( $webinar_data->webinar_date, 'm-d-Y', $date_format );
                    $time_format = $webinar_data->time_format;
                    $autoTime_format = ( !empty( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '00:00' );
                    $timeonly = ( empty( $webinar_data->display_tz ) || !empty( $webinar_data->display_tz ) && 'yes' === $webinar_data->display_tz ? false : true );
                    $wi_tz_safe = wi_sanitize_php_timezone_identifier( ( isset( $webinar_data->webinar_timezone ) ? (string) $webinar_data->webinar_timezone : '' ) );
                    $autoTime = webinarignition_get_time_tz(
                        $autoTime_format,
                        $time_format,
                        $wi_tz_safe,
                        false,
                        $timeonly
                    );
                    $autoTimeNoTZ = webinarignition_get_time_tz(
                        $autoTime_format,
                        $time_format,
                        $wi_tz_safe,
                        false,
                        $timeonly
                    );
                    $autoTimeTZ = webinarignition_get_time_tz(
                        $autoTime_format,
                        $time_format,
                        $wi_tz_safe,
                        true,
                        $timeonly
                    );
                }
                $webinarignition_ty_templates_vars['autoTimeNoTZ'] = $autoTimeNoTZ;
                $webinarignition_ty_templates_vars['autoTimeTZ'] = $autoTimeTZ;
                $dtz = new DateTimeZone($wi_tz_safe);
                $time_in_sofia = new DateTime('now', $dtz);
                $autoTZ = $dtz->getOffset( $time_in_sofia ) / 3600;
                $autoTZ = ( $autoTZ < 0 ? $autoTZ : '+' . $autoTZ );
            }
            //end if
            $webinarignition_ty_templates_vars['autoTZ'] = $autoTZ;
            $webinarignition_ty_templates_vars['autoDate_format'] = $autoDate_format;
            $webinarignition_ty_templates_vars['autoTime'] = $autoTime;
        }
        //end if
        return $webinarignition_ty_templates_vars;
    }

}
//end if
// --------------------------------------------------------------------------------
// region Countdown page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_countdown_main_headline' ) ) {
    function webinarignition_get_countdown_main_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_countdown_block_template( $webinar_data, 'main-headline-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_countdown_headline' ) ) {
    function webinarignition_get_countdown_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_countdown_block_template( $webinar_data, 'headline-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_countdown_counter' ) ) {
    function webinarignition_get_countdown_counter(  $webinar_data, $display = false  ) {
        if ( !property_exists( $webinar_data, 'webinar_date' ) ) {
            return '';
        }
        $html = webinarignition_get_countdown_block_template( $webinar_data, 'counter.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_countdown_signup' ) ) {
    function webinarignition_get_countdown_signup(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_countdown_block_template( $webinar_data, 'signup-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_countdown_block_template' ) ) {
    function webinarignition_get_countdown_block_template(  $webinar_data, $path  ) {
        // Legacy standalone countdown page removed; countdown lives on the thank-you page.
        unset($webinar_data, $path);
        return '';
    }

}
if ( !function_exists( 'webinarignition_get_countdown_templates_vars' ) ) {
    function webinarignition_get_countdown_templates_vars(  $webinar_data  ) {
        global $webinarignition_countdown_templates_vars;
        if ( empty( $webinarignition_countdown_templates_vars ) ) {
            $webinarignition_countdown_templates_vars = array();
        }
        $webinarignition_countdown_templates_vars = array_merge( webinarignition_get_global_templates_vars( $webinar_data ), $webinarignition_countdown_templates_vars );
        return $webinarignition_countdown_templates_vars;
    }

}
// end region
// --------------------------------------------------------------------------------
// region Replay page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_replay_main_headline' ) ) {
    function webinarignition_get_replay_main_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'main-headline-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_video_under_cta' ) ) {
    function webinarignition_get_replay_video_under_cta(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'webinar-cta.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_video' ) ) {
    function webinarignition_get_replay_video(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'webinar-video.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_info' ) ) {
    function webinarignition_get_replay_info(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'webinar-info.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_giveaway' ) ) {
    function webinarignition_get_replay_giveaway(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'webinar-giveaway.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_headline' ) ) {
    function webinarignition_get_replay_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_replay_block_template( $webinar_data, 'headline-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_replay_block_template' ) ) {
    function webinarignition_get_replay_block_template(  $webinar_data, $path  ) {
        extract( webinarignition_get_replay_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        if ( wi_lp_partial_is_available( "inc/lp/partials/replay_page/{$path}" ) ) {
            require_once wi_premium_path( "inc/lp/partials/replay_page/{$path}" );
        }
        return ob_get_clean();
    }

}
if ( !function_exists( 'webinarignition_get_replay_templates_vars' ) ) {
    function webinarignition_get_replay_templates_vars(  $webinar_data  ) {
        global $webinarignition_replay_templates_vars;
        if ( empty( $webinarignition_replay_templates_vars ) ) {
            $webinarignition_replay_templates_vars = array();
        }
        $webinarignition_replay_templates_vars = array_merge( webinarignition_get_global_templates_vars( $webinar_data ), $webinarignition_replay_templates_vars );
        return $webinarignition_replay_templates_vars;
    }

}
// end region
// --------------------------------------------------------------------------------
// region Closed page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_closed_headline' ) ) {
    function webinarignition_get_closed_headline(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_closed_block_template( $webinar_data, 'headline-area.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_closed_block_template' ) ) {
    function webinarignition_get_closed_block_template(  $webinar_data, $path  ) {
        extract( webinarignition_get_closed_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        if ( wi_lp_partial_is_available( "inc/lp/partials/closed_page/{$path}" ) ) {
            require_once wi_premium_path( "inc/lp/partials/closed_page/{$path}" );
        }
        return ob_get_clean();
    }

}
if ( !function_exists( 'webinarignition_get_closed_templates_vars' ) ) {
    function webinarignition_get_closed_templates_vars(  $webinar_data  ) {
        global $webinarignition_closed_templates_vars;
        // Only get the required input values
        $input_get = [
            'payment' => sanitize_text_field( filter_input( INPUT_GET, 'payment', FILTER_UNSAFE_RAW ) ),
        ];
        if ( empty( $webinarignition_closed_templates_vars ) ) {
            $webinarignition_closed_templates_vars = array();
        }
        return $webinarignition_closed_templates_vars;
    }

}
// end region
// --------------------------------------------------------------------------------
// region Webinar page
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_webinar_video_cta_comb' ) ) {
    function webinarignition_get_webinar_video_cta_comb(  $webinar_data, $display = false  ) {
        set_query_var( 'webinarignition_page', 'webinar' );
        set_query_var( 'webinar_data', $webinar_data );
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-video-cta.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => array(),
            'abbr'       => array(),
            'address'    => array(),
            'area'       => array(),
            'article'    => array(),
            'aside'      => array(),
            'audio'      => array(),
            'b'          => array(),
            'base'       => array(),
            'bdi'        => array(),
            'bdo'        => array(),
            'blockquote' => array(),
            'body'       => array(),
            'br'         => array(),
            'button'     => array(),
            'canvas'     => array(),
            'caption'    => array(),
            'cite'       => array(),
            'code'       => array(),
            'col'        => array(),
            'colgroup'   => array(),
            'data'       => array(),
            'datalist'   => array(),
            'dd'         => array(),
            'del'        => array(),
            'details'    => array(),
            'dfn'        => array(),
            'dialog'     => array(),
            'div'        => array(),
            'dl'         => array(),
            'dt'         => array(),
            'em'         => array(),
            'embed'      => array(),
            'fieldset'   => array(),
            'figcaption' => array(),
            'figure'     => array(),
            'footer'     => array(),
            'form'       => array(),
            'h1'         => array(),
            'h2'         => array(),
            'h3'         => array(),
            'h4'         => array(),
            'h5'         => array(),
            'h6'         => array(),
            'head'       => array(),
            'header'     => array(),
            'hgroup'     => array(),
            'hr'         => array(),
            'html'       => array(),
            'i'          => array(),
            'iframe'     => array(
                'allowfullscreen' => true,
                'allow'           => true,
            ),
            'img'        => array(),
            'input'      => array(),
            'ins'        => array(),
            'kbd'        => array(),
            'keygen'     => array(),
            'label'      => array(),
            'legend'     => array(),
            'li'         => array(),
            'link'       => array(),
            'main'       => array(),
            'map'        => array(),
            'mark'       => array(),
            'menu'       => array(),
            'menuitem'   => array(),
            'meta'       => array(),
            'meter'      => array(),
            'nav'        => array(),
            'noscript'   => array(),
            'object'     => array(),
            'ol'         => array(),
            'optgroup'   => array(),
            'option'     => array(),
            'output'     => array(),
            'p'          => array(),
            'param'      => array(),
            'picture'    => array(),
            'pre'        => array(),
            'progress'   => array(),
            'q'          => array(),
            'rp'         => array(),
            'rt'         => array(),
            'ruby'       => array(),
            's'          => array(),
            'samp'       => array(),
            'script'     => array(
                'type'  => true,
                'src'   => true,
                'async' => true,
                'defer' => true,
            ),
            'section'    => array(),
            'select'     => array(),
            'small'      => array(),
            'source'     => array(),
            'span'       => array(),
            'strong'     => array(),
            'style'      => array(),
            'sub'        => array(),
            'summary'    => array(),
            'sup'        => array(),
            'table'      => array(),
            'tbody'      => array(),
            'td'         => array(),
            'textarea'   => array(),
            'tfoot'      => array(),
            'th'         => array(),
            'thead'      => array(),
            'time'       => array(),
            'title'      => array(),
            'tr'         => array(),
            'track'      => array(),
            'u'          => array(),
            'ul'         => array(),
            'var'        => array(),
            'video'      => array(),
            'wbr'        => array(),
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_merge( $attributes, array_fill_keys( array(
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ), true ) );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_webinar_video_cta_sidebar' ) ) {
    function webinarignition_get_webinar_video_cta_sidebar(  $webinar_aside, $display = false  ) {
        set_query_var( 'webinarignition_page', 'webinar' );
        // set_query_var( 'webinar_data' ,$webinar_data );
        $html = webinarignition_get_webinar_block_template( $webinar_aside, 'webinar-video-cta-sidebar.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_webinar_video_cta' ) ) {
    function webinarignition_get_webinar_video_cta(  $webinar_data, $display = false  ) {
        set_query_var( 'webinarignition_page', 'webinar' );
        set_query_var( 'webinar_data', $webinar_data );
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-video.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_webinar_sidebar' ) ) {
    function webinarignition_get_webinar_sidebar(  $webinar_data, $display = false  ) {
        set_query_var( 'webinarignition_page', 'webinar' );
        set_query_var( 'webinar_data', $webinar_data );
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-sidebar.php' );
        if ( !$display ) {
            return do_shortcode( $html );
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'wi_extract_shortcode_safe_document_body' ) ) {
    /**
     * Convert a standalone WI HTML document into content safe for a Shortcode block.
     *
     * Some legacy webinar helpers render a full document. In Gutenberg/custom-page contexts
     * we must not nest <html>, <head> or <body>; keep inline styles and body content only.
     *
     * @param string $html Standalone HTML document or fragment.
     * @return string Shortcode-safe fragment.
     */
    function wi_extract_shortcode_safe_document_body(  $html  ) {
        $html = (string) $html;
        if ( '' === $html ) {
            return '';
        }
        $styles = '';
        if ( preg_match_all( '/<style\\b[^>]*>.*?<\\/style>/is', $html, $matches ) && !empty( $matches[0] ) ) {
            $styles = implode( "\n", $matches[0] );
        }
        if ( preg_match( '/<body\\b[^>]*>(.*)<\\/body>/is', $html, $body_match ) ) {
            return $styles . "\n" . trim( $body_match[1] );
        }
        return $html;
    }

}
if ( !function_exists( 'webinarignition_get_webinar_video_cta_sidebar_combine' ) ) {
    function webinarignition_get_webinar_video_cta_sidebar_combine(  $webinar_data, $display = false  ) {
        if ( !is_admin() && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() && !isset( $_GET['confirmed'] ) && !isset( $_GET['thankyou'] ) ) {
            if ( function_exists( 'wi_try_standalone_modern_room_funnel_for_post' ) && function_exists( 'wi_resolve_live_join_flow_post_id' ) ) {
                $_wi_room_post_id = wi_resolve_live_join_flow_post_id();
                if ( $_wi_room_post_id > 0 ) {
                    wi_try_standalone_modern_room_funnel_for_post( $_wi_room_post_id );
                }
            }
            if ( !$display ) {
                return '';
            }
            return;
        }
        $html = '';
        if ( is_admin() && current_user_can( 'edit_posts' ) && is_object( $webinar_data ) && function_exists( 'wi_webinar_admin_dashboard_preview_url' ) ) {
            $preview_url = wi_webinar_admin_dashboard_preview_url( $webinar_data );
            if ( '' !== $preview_url ) {
                $html = '<p class="wi-notice">' . esc_html__( 'The webinar room uses the Modern Room on the registration URL with live join parameters.', 'webinar-ignition' ) . ' <a href="' . esc_url( $preview_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open room preview', 'webinar-ignition' ) . '</a></p>';
            }
        }
        if ( !$display ) {
            return $html;
        }
        if ( '' !== $html ) {
            echo wp_kses_post( $html );
        }
    }

}
if ( !function_exists( 'webinarignition_get_webinar_video_under_cta' ) ) {
    function webinarignition_get_webinar_video_under_cta(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-cta.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_webinar_video_under_overlay_cta' ) ) {
    function webinarignition_get_webinar_video_under_overlay_cta(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-overlay-cta.php' );
        if ( !$display ) {
            return $html;
        }
        $all_html_tags = array(
            'a'          => true,
            'abbr'       => true,
            'address'    => true,
            'area'       => true,
            'article'    => true,
            'aside'      => true,
            'audio'      => true,
            'b'          => true,
            'base'       => true,
            'bdi'        => true,
            'bdo'        => true,
            'blockquote' => true,
            'body'       => true,
            'br'         => true,
            'button'     => true,
            'canvas'     => true,
            'caption'    => true,
            'cite'       => true,
            'code'       => true,
            'col'        => true,
            'colgroup'   => true,
            'data'       => true,
            'datalist'   => true,
            'dd'         => true,
            'del'        => true,
            'details'    => true,
            'dfn'        => true,
            'dialog'     => true,
            'div'        => true,
            'dl'         => true,
            'dt'         => true,
            'em'         => true,
            'embed'      => true,
            'fieldset'   => true,
            'figcaption' => true,
            'figure'     => true,
            'footer'     => true,
            'form'       => true,
            'h1'         => true,
            'h2'         => true,
            'h3'         => true,
            'h4'         => true,
            'h5'         => true,
            'h6'         => true,
            'head'       => true,
            'header'     => true,
            'hgroup'     => true,
            'hr'         => true,
            'html'       => true,
            'i'          => true,
            'iframe'     => true,
            'img'        => true,
            'input'      => true,
            'ins'        => true,
            'kbd'        => true,
            'keygen'     => true,
            'label'      => true,
            'legend'     => true,
            'li'         => true,
            'link'       => true,
            'main'       => true,
            'map'        => true,
            'mark'       => true,
            'menu'       => true,
            'menuitem'   => true,
            'meta'       => true,
            'meter'      => true,
            'nav'        => true,
            'noscript'   => true,
            'object'     => true,
            'ol'         => true,
            'optgroup'   => true,
            'option'     => true,
            'output'     => true,
            'p'          => true,
            'param'      => true,
            'picture'    => true,
            'pre'        => true,
            'progress'   => true,
            'q'          => true,
            'rp'         => true,
            'rt'         => true,
            'ruby'       => true,
            's'          => true,
            'samp'       => true,
            'script'     => true,
            'section'    => true,
            'select'     => true,
            'small'      => true,
            'source'     => true,
            'span'       => true,
            'strong'     => true,
            'style'      => true,
            'sub'        => true,
            'summary'    => true,
            'sup'        => true,
            'table'      => true,
            'tbody'      => true,
            'td'         => true,
            'textarea'   => true,
            'tfoot'      => true,
            'th'         => true,
            'thead'      => true,
            'time'       => true,
            'title'      => true,
            'tr'         => true,
            'track'      => true,
            'u'          => true,
            'ul'         => true,
            'var'        => true,
            'video'      => true,
            'wbr'        => true,
        );
        foreach ( $all_html_tags as $tag => $attributes ) {
            $all_html_tags[$tag] = array_fill_keys( [
                'class',
                'id',
                'style',
                'src',
                'href',
                'alt',
                'title',
                'type',
                'value',
                'name',
                'for',
                'target',
                'action',
                'method',
                'checked',
                'selected',
                'placeholder',
                'width',
                'height',
                'border',
                'align',
                'valign',
                'lang',
                'xml:lang',
                'aria-label',
                'aria-required',
                'role',
                'data-*',
                'aria-hidden',
                'aria-labelledby',
                'aria-describedby',
                'rel',
                'media',
                'accept',
                'accept-charset',
                'charset',
                'async',
                'defer',
                'property',
                'http-equiv',
                'content',
                'viewBox',
                'd',
                'x',
                'y',
                'viewbox',
                'preserveAspectRatio',
                'xmlns',
                'version',
                'baseProfile'
            ], true );
        }
        echo wp_kses( $html, array_merge( 
            wp_kses_allowed_html( 'post' ),
            // Allow default WordPress post tags and attributes.
            array(
                '*' => array(
                    'style'  => true,
                    'class'  => true,
                    'id'     => true,
                    'data-*' => true,
                ),
            ),
            $all_html_tags
         ) );
    }

}
if ( !function_exists( 'webinarignition_get_webinar_info' ) ) {
    function webinarignition_get_webinar_info(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-info.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_webinar_giveaway' ) ) {
    function webinarignition_get_webinar_giveaway(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-giveaway.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_webinar_qa' ) ) {
    function webinarignition_get_webinar_qa(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-qa.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_webinar_qa_compact' ) ) {
    function webinarignition_get_webinar_qa_compact(  $webinar_data, $display = false  ) {
        $html = webinarignition_get_webinar_block_template( $webinar_data, 'webinar-qa-compact.php' );
        if ( !$display ) {
            return $html;
        }
        echo wp_kses_post( $html );
        //phpcs:ignore
    }

}
if ( !function_exists( 'webinarignition_get_webinar_block_template' ) ) {
    function webinarignition_get_webinar_block_template(  $webinar_data, $path  ) {
        extract( (array) webinarignition_get_webinar_templates_vars( $webinar_data ) );
        //phpcs:ignore
        ob_start();
        if ( wi_lp_partial_is_available( "inc/lp/partials/webinar_page/{$path}" ) ) {
            require wi_premium_path( "inc/lp/partials/webinar_page/{$path}" );
        }
        return ob_get_clean();
    }

}
if ( !function_exists( 'webinarignition_get_webinar_templates_vars' ) ) {
    function webinarignition_get_webinar_templates_vars(  $webinar_data  ) {
        global $webinarignition_webinar_templates_vars;
        if ( empty( $webinarignition_webinar_templates_vars ) ) {
            $webinarignition_webinar_templates_vars = array();
        }
        $webinarignition_webinar_templates_vars = array_merge( webinarignition_get_global_templates_vars( $webinar_data ), $webinarignition_webinar_templates_vars );
        /**
         * @var $input_get
         * @var $webinar_id
         * @var $webinarId
         * @var $data
         * @var $isAuto
         * @var $pluginName
         * @var $leadinfo
         * @var $assets
         */
        extract( $webinarignition_webinar_templates_vars );
        //phpcs:ignore
        if ( !isset( $webinarignition_webinar_templates_vars['individual_offset'] ) ) {
            global $wpdb;
            $individual_offset = 0;
            if ( webinarignition_is_auto( $webinar_data ) ) {
                $evergreen_leads_table = $wpdb->prefix . 'webinarignition_leads_evergreen';
                $individual_offset = 0;
                if ( !empty( $input_get['lid'] ) && wp_validate_boolean( $input_get['lid'] ) ) {
                    if ( !empty( $leadinfo->ID ) ) {
                        $lead_row = $wpdb->get_row( $wpdb->prepare( "SELECT date_picked_and_live FROM {$evergreen_leads_table} WHERE id = %d ", $leadinfo->ID ) );
                        if ( !empty( $lead_row ) ) {
                            $st_timestamp = strtotime( $lead_row->date_picked_and_live );
                            $individual_offset = time() - $st_timestamp;
                        }
                    }
                }
            }
            $webinarignition_webinar_templates_vars['individual_offset'] = $individual_offset;
        }
        if ( !isset( $webinarignition_webinar_templates_vars['webinarignition_page'] ) ) {
            $webinarignition_webinar_templates_vars['webinarignition_page'] = 'webinar';
        }
        return $webinarignition_webinar_templates_vars;
    }

}
//end if
// end region
// --------------------------------------------------------------------------------
// region Template vars
// --------------------------------------------------------------------------------
if ( !function_exists( 'webinarignition_get_global_templates_vars' ) ) {
    function webinarignition_get_global_templates_vars(  $webinar_data  ) {
        global $webinarignition_global_templates_vars;
        if ( empty( $webinarignition_global_templates_vars ) ) {
            $webinarignition_global_templates_vars = array();
        }
        $input_get = filter_input_array( INPUT_GET );
        extract( $webinarignition_global_templates_vars );
        //phpcs:ignore
        $webinarignition_global_templates_vars['input_get'] = $input_get;
        if ( !isset( $is_preview ) ) {
            $is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
            $webinarignition_global_templates_vars['is_preview'] = $is_preview;
        }
        if ( empty( $webinarId ) || empty( $webinar_id ) ) {
            $webinarId = $webinar_data->id;
            $webinarignition_global_templates_vars['webinarId'] = $webinarId;
            $webinarignition_global_templates_vars['webinar_id'] = $webinarId;
        }
        if ( !isset( $is_webinar_available ) ) {
        }
        if ( !isset( $data ) ) {
            global $wpdb;
            $db_table_name = $wpdb->prefix . 'webinarignition';
            $data = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$db_table_name} WHERE id = %d", $webinarId ), OBJECT );
            $webinarignition_global_templates_vars['data'] = $data;
        }
        if ( !isset( $isAuto ) ) {
            $isAuto = webinarignition_is_auto( $webinar_data );
            $webinarignition_global_templates_vars['isAuto'] = $isAuto;
        }
        if ( empty( $pluginName ) ) {
            $webinarignition_global_templates_vars['pluginName'] = 'webinarignition';
        }
        $_wi_has_request_lid = false;
        if ( !empty( $input_get['lid'] ) ) {
            $_wi_req_norm_lid = trim( rawurldecode( sanitize_text_field( wp_unslash( $input_get['lid'] ) ) ) );
            $_wi_has_request_lid = '' !== $_wi_req_norm_lid && 0 !== strcasecmp( $_wi_req_norm_lid, '[lead_id]' );
        }
        if ( !isset( $leadId ) || !isset( $lead ) || $_wi_has_request_lid && (!is_object( $lead ) || isset( $lead->ID ) && '11111' === (string) $lead->ID) ) {
            $lead = false;
            $leadId = '';
            if ( !empty( $input_get['lid'] ) ) {
                $_wi_raw_lid = sanitize_text_field( wp_unslash( $input_get['lid'] ) );
                $_wi_norm_lid = trim( rawurldecode( $_wi_raw_lid ) );
                if ( '' !== $_wi_norm_lid && 0 !== strcasecmp( $_wi_norm_lid, '[lead_id]' ) ) {
                    $leadId = $_wi_raw_lid;
                }
            }
            $wi_ty_lookup_email = '';
            if ( !empty( $input_get['email'] ) ) {
                $wi_ty_lookup_email = sanitize_email( wp_unslash( $input_get['email'] ) );
            } elseif ( !empty( $input_get['mail'] ) ) {
                $wi_ty_lookup_email = sanitize_email( wp_unslash( $input_get['mail'] ) );
            } elseif ( !empty( $input_get['e'] ) ) {
                $wi_ty_lookup_email = sanitize_email( wp_unslash( $input_get['e'] ) );
            }
            if ( '' === (string) $leadId && $wi_ty_lookup_email ) {
                $is_lead_protected = wi_is_lead_id_protected();
                $getLiveIDByEmail = webinarignition_live_get_lead_by_email( $webinarId, $wi_ty_lookup_email, $is_lead_protected );
                $leadId = ( isset( $getLiveIDByEmail->ID ) ? $getLiveIDByEmail->ID : '' );
            }
            if ( '' === (string) $leadId && empty( $is_preview ) && !empty( $_COOKIE['we-trk-' . $webinarId] ) ) {
                $leadId = sanitize_text_field( wp_unslash( $_COOKIE['we-trk-' . $webinarId] ) );
            }
            // wi_wcx_{id} cookie is set by wi_webinar_cookie_set() during registration (wi-webinar-access-cookie.php).
            // HCR room pages may be visited without ?lid= in the URL, so fall back to this cookie.
            if ( '' === (string) $leadId && empty( $is_preview ) && function_exists( 'wi_webinar_cookie_get_participant' ) ) {
                $_wi_cookie_part = wi_webinar_cookie_get_participant( (int) $webinarId );
                if ( !empty( $_wi_cookie_part ) && !empty( $_wi_cookie_part->ID ) && function_exists( 'webinarignition_get_lead_info' ) ) {
                    $_wi_cookie_lead = webinarignition_get_lead_info( (string) $_wi_cookie_part->ID, $webinar_data, false );
                    if ( is_object( $_wi_cookie_lead ) && !empty( $_wi_cookie_lead->hash_ID ) ) {
                        $leadId = (string) $_wi_cookie_lead->hash_ID;
                    } else {
                        $leadId = (string) $_wi_cookie_part->ID;
                    }
                } elseif ( !empty( $_wi_cookie_part ) && !empty( $_wi_cookie_part->ID ) ) {
                    $leadId = (string) $_wi_cookie_part->ID;
                }
            }
            if ( !empty( $leadId ) ) {
                // Stufe B FUND 2 (2026-10-02): the ONE guarded resolver covers hash AND numeric
                // lids — a host without preview must not read a foreign lead via a numeric id.
                if ( function_exists( 'wi_resolve_participant_lead' ) ) {
                    $lead = wi_resolve_participant_lead( $leadId, $webinar_data, true );
                } else {
                    $lead = webinarignition_get_lead_info( $leadId, $webinar_data, false );
                    if ( is_object( $lead ) && function_exists( 'wi_hydrate_lead_row_for_display' ) ) {
                        $lead = wi_hydrate_lead_row_for_display( $lead, $webinar_data );
                    }
                }
                if ( is_object( $lead ) && !empty( $lead->hash_ID ) ) {
                    $leadId = (string) $lead->hash_ID;
                }
            }
            if ( !is_object( $lead ) ) {
                if ( !empty( $is_preview ) && class_exists( 'WebinarignitionPowerupsShortcodes' ) ) {
                    $lead = WebinarignitionPowerupsShortcodes::webinarignition_get_dummy_lead( $webinar_data );
                    $leadId = $lead->ID;
                } else {
                    $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null );
                    if ( is_object( $wi_host_preview_lead ) ) {
                        $lead = $wi_host_preview_lead;
                        $leadId = ( !empty( $wi_host_preview_lead->hash_ID ) ? (string) $wi_host_preview_lead->hash_ID : '11111' );
                    }
                }
            } elseif ( !empty( $is_preview ) && is_object( $webinar_data ) && function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) && class_exists( 'WebinarignitionPowerupsShortcodes' ) && '' === wi_lead_date_picked_and_live_string( $lead ) ) {
                $dummy = WebinarignitionPowerupsShortcodes::webinarignition_get_dummy_lead( $webinar_data );
                if ( !empty( $lead->name ) ) {
                    $dummy->name = (string) $lead->name;
                }
                if ( !empty( $lead->email ) ) {
                    $dummy->email = (string) $lead->email;
                }
                if ( !empty( $lead->wi_host_preview ) ) {
                    $dummy->wi_host_preview = true;
                }
                $lead = $dummy;
                $leadId = (string) $dummy->ID;
            }
            $webinarignition_global_templates_vars['leadId'] = $leadId;
            $webinarignition_global_templates_vars['lead'] = $lead;
        }
        //end if
        if ( !isset( $leadinfo ) ) {
            $leadinfo = $lead;
            $webinarignition_global_templates_vars['leadinfo'] = $lead;
        }
        if ( !isset( $webinar_status ) && !empty( $lead ) ) {
            $webinarignition_global_templates_vars['webinar_status'] = webinarignition_get_lead_status( $webinar_data, $lead );
        }
        if ( empty( $assets ) ) {
            $webinarignition_global_templates_vars['assets'] = WEBINARIGNITION_URL . 'inc/lp/';
        }
        return $webinarignition_global_templates_vars;
    }

}
//end if
if ( !function_exists( 'webinarignition_get_lead_status' ) ) {
    function webinarignition_get_lead_status(  $webinar_data, $lead = null  ) {
        if ( empty( $webinar_data ) || webinarignition_is_auto( $webinar_data ) && empty( $lead ) ) {
            // lead is required only for auto webinar
            return;
            // bail here
        }
        $lead_status = 'countdown';
        $watch_type = 'live';
        if ( !empty( filter_input( INPUT_GET, 'watch_type', FILTER_SANITIZE_SPECIAL_CHARS ) ) ) {
            $watch_type = sanitize_text_field( trim( filter_input( INPUT_GET, 'watch_type', FILTER_SANITIZE_SPECIAL_CHARS ) ) );
        } elseif ( function_exists( 'wi_request_surface_state_from_query' ) && 'replay' === wi_request_surface_state_from_query() ) {
            // Clean room URLs carry ?wi_state=replay and no ?watch_type — without this the
            // replay link opened the live view (measured 2026-08-13 on HC and GB staging).
            $watch_type = 'replay';
        }
        if ( webinarignition_is_auto( $webinar_data ) ) {
            // Get lead status from the URL when pre-viewing
            if ( WebinarignitionManager::webinarignition_url_is_preview_page() || is_object( $lead ) && empty( $lead->date_picked_and_live ) && function_exists( 'wi_request_live_webinar_query_flags_active' ) && wi_request_live_webinar_query_flags_active() && current_user_can( 'edit_posts' ) ) {
                $lead_status = 'countdown';
                if ( !empty( filter_input( INPUT_GET, 'countdown', FILTER_UNSAFE_RAW ) ) ) {
                    $lead_status = 'countdown';
                } elseif ( !empty( filter_input( INPUT_GET, 'webinar', FILTER_UNSAFE_RAW ) ) ) {
                    $lead_status = 'live';
                } elseif ( !empty( filter_input( INPUT_GET, 'replay', FILTER_UNSAFE_RAW ) ) ) {
                    $lead_status = 'replay';
                } else {
                    $lead_status = '';
                }
            } else {
                $webinar_timezone = webinarignition_get_webinar_timezone( $webinar_data, null, $lead );
                if ( preg_match( '/UTC([+-]\\d+(\\.\\d+)?)/', $webinar_timezone, $matches ) ) {
                    // Convert offset to valid "+HH:MM" format
                    $offset = floatval( $matches[1] );
                    $hours = floor( $offset );
                    $minutes = ($offset - $hours) * 60;
                    $webinar_timezone = sprintf( '%+03d:%02d', $hours, abs( $minutes ) );
                } else {
                    // Assume the input is already a valid timezone identifier
                    $webinar_timezone = $webinar_timezone;
                }
                $webinar_timezone = wi_sanitize_php_timezone_identifier( $webinar_timezone );
                if ( empty( $lead->date_picked_and_live ) ) {
                    return $lead_status;
                }
                $datetime_lead = date_create( $lead->date_picked_and_live, new DateTimeZone($webinar_timezone) );
                $video_length_in_minutes = absint( $webinar_data->auto_video_length );
                if ( empty( $video_length_in_minutes ) ) {
                    $video_length_in_minutes = 60;
                }
                $replay_length_in_days = ( empty( sanitize_text_field( $webinar_data->auto_replay ) ) ? 3 : absint( $webinar_data->auto_replay ) );
                if ( $datetime_lead ) {
                    // If valid datetime provided
                    $datetime_now = date_create( 'now', new DateTimeZone($webinar_timezone) );
                    // Live start timestamp
                    $lead_live_start_ts = $datetime_lead->getTimestamp();
                    // Live end timestamp
                    $datetime_lead->modify( "+{$video_length_in_minutes} minutes" );
                    $lead_live_end_ts = $datetime_lead->getTimestamp();
                    // Replay end timestamp
                    $datetime_lead->modify( "+{$replay_length_in_days} days" );
                    $datetime_lead->modify( "-{$video_length_in_minutes} minutes" );
                    $lead_replay_end_ts = $datetime_lead->getTimestamp();
                    $lead_live_started = $datetime_now->getTimestamp() > $lead_live_start_ts;
                    $lead_live_ended = $datetime_now->getTimestamp() > $lead_live_end_ts;
                    $lead_replay_ended = $datetime_now->getTimestamp() > $lead_replay_end_ts;
                    if ( $lead_replay_ended || isset( $lead->lead_status ) && 'watched' === $lead->lead_status ) {
                        $lead_status = 'closed';
                    } elseif ( $lead_live_ended ) {
                        $lead_status = 'replay';
                    } elseif ( $lead_live_started ) {
                        $lead_status = 'live';
                    }
                }
                //end if
            }
            //end if
        } else {
            $lead_status = ( empty( $webinar_data->webinar_switch ) ? 'countdown' : trim( $webinar_data->webinar_switch ) );
        }
        //end if
        return $lead_status;
    }

}
//end if
if ( !function_exists( 'webinarignition_showGDPRHeading' ) ) {
    function webinarignition_showGDPRHeading(  $webinar, $inline_style = ''  ) {
        global $wi_showingGDPRHeading;
        if ( !$wi_showingGDPRHeading ) {
            ?>
			<div class="gdprSectionWrapper">
				<div class="gdprHeading" <?php 
            echo ( !empty( $inline_style ) ? 'style="' . esc_attr( $inline_style ) . '"' : '' );
            ?>>
					<?php 
            echo ( !empty( $webinar->gdpr_heading ) ? esc_attr( $webinar->gdpr_heading ) : esc_html__( 'Please confirm the following', 'webinar-ignition' ) );
            ?>
				</div>
			<?php 
            $wi_showingGDPRHeading = true;
        }
    }

}
if ( !function_exists( 'webinarignition_closeGDPRSection' ) ) {
    function webinarignition_closeGDPRSection() {
        global $wi_showingGDPRHeading;
        if ( $wi_showingGDPRHeading ) {
            echo '</div>';
        }
    }

}