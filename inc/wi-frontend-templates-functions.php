<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
if ( !function_exists( 'webinarignition_get_lp_header' ) ) {
    function webinarignition_get_lp_header(  $webinarId, $template_number, $webinar_data  ) {
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        $custom_lp_css_path = WEBINARIGNITION_PATH . 'inc/lp/css/lp_css.php';
        if ( '02' === $template_number ) {
            $custom_lp_css_path = WEBINARIGNITION_PATH . 'inc/lp/css/ss_css.php';
        }
        include WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/header.php';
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
        include WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/footer.php';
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
if ( !function_exists( 'webinarignition_get_video_area' ) ) {
    function webinarignition_get_video_area(  $webinar_data, $display = false, $content_width = null  ) {
        global $webinarignition_shortcode_params;
        $webinar_lang = ( isset( $webinar_data->webinar_lang ) ? $webinar_data->webinar_lang : '' );
        if ( !empty( $webinar_lang ) ) {
            switch_to_locale( $webinar_lang );
            unload_textdomain( 'webinar-ignition' );
            load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_lang . '.mo' );
        }
        $uid = wp_unique_id( 'ctaAreaVideo-' );
        $assets = WEBINARIGNITION_URL . 'inc/lp/';
        $shortcode_params = ( !is_null( $webinarignition_shortcode_params ) ? (array) $webinarignition_shortcode_params[$webinar_data->id] : array() );
        $video_source = ( !empty( $shortcode_params['custom_video_url'] ) ? esc_url( $shortcode_params['custom_video_url'] ) : (( property_exists( $webinar_data, 'lp_cta_video_url' ) ? esc_url( $webinar_data->lp_cta_video_url ) : '' )) );
        $no_border = ( !empty( $shortcode_params['border'] ) ? wp_validate_boolean( $shortcode_params['border'] ) : false );
        ob_start();
        ?>
		<div class="ctaArea video <?php 
        echo esc_attr( $uid );
        echo ( !$no_border ? ' no-player-border' : '' );
        ?>">
			<?php 
        if ( !empty( $content_width ) && property_exists( $webinar_data, 'lp_cta_video_code' ) && has_shortcode( $webinar_data->lp_cta_video_code, 'video' ) ) {
            $GLOBALS['content_width'] = $content_width;
            // see /wp-includes/media.php::wp_video_shortcode();
        }
        ?>

			<?php 
        if ( empty( $webinar_data->lp_cta_type ) || 'video' === $webinar_data->lp_cta_type || !empty( $shortcode_params['custom_video_url'] ) ) {
            if ( !empty( $video_source ) ) {
                $is_preview = WebinarignitionManager::webinarignition_url_is_preview_page();
                wp_enqueue_style( 'webinarignition_video_css' );
                wp_enqueue_script( 'webinarignition_video_js' );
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
                ?>" />
						</button>
						<video id="wi_ctaVideoPlayer" class="video-js vjs-default-skin wi_videoPlayer" disablePictureInPicture oncontextmenu="return false;" src="<?php 
                echo esc_url( $video_source );
                ?>" playsinline preload="auto" type="video/mp4"></video>
					</div>
					<?php 
            } else {
                ?>
					<div id="wi_ctaVideo" class="wi-cta-video-embed">
					<?php 
                webinarignition_display( do_shortcode( ( isset( $webinar_data->lp_cta_video_code ) ? $webinar_data->lp_cta_video_code : '' ) ), '<img src="' . esc_url( $assets . 'images/novideo.png' ) . '" />' );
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
        unload_textdomain( 'webinar-ignition' );
        load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );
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
if ( !function_exists( 'webinarignition_get_lp_optin_section' ) ) {
    function webinarignition_get_lp_optin_section(  $webinar_data, $display = false  ) {
        if ( isset( $_GET['register-now'] ) && !WebinarignitionManager::webinarignition_is_auto_webinar( $webinar_data ) ) {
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
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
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
        require WEBINARIGNITION_PATH . "inc/lp/partials/registration_page/{$path}";
        // WebinarignitionManager::webinarignition_restore_locale( $webinar_data );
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
                include WEBINARIGNITION_PATH . 'inc/lp/fbaccess.php';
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
        if ( '' === trim( (string) $wi_video_src ) && 'image' !== (string) ($webinar_data->ty_cta_type ?? '') && isset( $webinar_data->lp_cta_type, $webinar_data->lp_cta_video_url ) && 'video' === (string) $webinar_data->lp_cta_type && '' !== trim( (string) $webinar_data->lp_cta_video_url ) ) {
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
			<i class="icon-google-plus" aria-hidden="true"></i>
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
			<i class="icon-calendar" aria-hidden="true"></i>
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
        require_once WEBINARIGNITION_PATH . "inc/lp/partials/thank_you_page/{$path}";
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
                $wi_ty_req_lead = webinarignition_get_lead_info( $wi_ty_req_lid, $webinar_data );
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
        require_once WEBINARIGNITION_PATH . "inc/lp/partials/replay_page/{$path}";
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
        require_once WEBINARIGNITION_PATH . "inc/lp/partials/closed_page/{$path}";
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
        require WEBINARIGNITION_PATH . "inc/lp/partials/webinar_page/{$path}";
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
                if ( function_exists( 'wi_resolve_participant_lead' ) && function_exists( 'wi_qa_lid_hash_is_valid' ) && wi_qa_lid_hash_is_valid( trim( (string) $leadId ) ) ) {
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
                $wi_host_preview_lead = ( function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null );
                if ( is_object( $wi_host_preview_lead ) ) {
                    $lead = $wi_host_preview_lead;
                    $leadId = ( !empty( $wi_host_preview_lead->hash_ID ) ? (string) $wi_host_preview_lead->hash_ID : '11111' );
                } elseif ( !empty( $is_preview ) ) {
                    $lead = WebinarignitionPowerupsShortcodes::webinarignition_get_dummy_lead( $webinar_data );
                    $leadId = $lead->ID;
                }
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
            echo ( !empty( $webinar->gdpr_heading ) ? esc_attr( $webinar->gdpr_heading ) : esc_html__( 'Please confirm that you', 'webinar-ignition' ) );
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