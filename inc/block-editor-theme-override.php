<?php
/**
 * Block Editor & Site Editor Theme Override Manager
 * Ensures Webinar Registration Pages are edited in the correct theme context (Twenty Twenty-Five)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WebinarIgnition_Theme_Manager {

    private static $target_theme = 'twentytwentyfive';
    private static $is_overridden = false;

    public static function init() {
        // Run early to catch theme setup
        add_action( 'setup_theme', [ __CLASS__, 'maybe_override_theme' ], 1 );
        
        // Also hook into plugins_loaded for very early detection if needed, 
        // though setup_theme is usually the right place for theme switching.
        add_action( 'plugins_loaded', [ __CLASS__, 'early_detection' ], 1 );

        // Handle Block Template injection (for the custom registration page template)
        add_filter( 'get_block_templates', [ __CLASS__, 'inject_registration_template' ], 10, 3 );
        
        // Fix REST API theme context
        add_action( 'rest_api_init', [ __CLASS__, 'handle_rest_api_context' ] );
        
        // Override Block Editor settings directly as a fallback
        add_filter( 'block_editor_settings_all', [ __CLASS__, 'override_block_editor_settings' ], 100, 2 );
    }

    /**
     * Override Block Editor Settings
     * Ensures the editor client-side thinks it is using the target theme
     */
    public static function override_block_editor_settings( $settings, $context ) {
        // Only if we determined we should override, OR if the context specifically matches
        // (Checking detection again is safe)
        if ( ! self::should_override() ) {
		return $settings;
	}
	
        $target_theme = self::$target_theme;
	$theme = wp_get_theme( $target_theme );
	
	if ( $theme->exists() ) {
		$settings['theme'] = array(
			'slug' => $target_theme,
			'name' => $theme->get( 'Name' ),
			'version' => $theme->get( 'Version' ),
			'textdomain' => $theme->get( 'TextDomain' ),
		);
	}
	
	return $settings;
}

    /**
     * Early detection to set up filters before the theme is fully loaded
     */
    public static function early_detection() {
        if ( self::should_override() ) {
            self::apply_override_filters();
        }
    }

    /**
     * Main logic to determine if we need to switch to 2025
     */
    public static function maybe_override_theme() {
        if ( self::$is_overridden ) return; // Already applied

        if ( self::should_override() ) {
            self::apply_override_filters();
        }
    }

    /**
     * Check all conditions for overriding the theme
     */
	private static function should_override() {
		// Ensure target theme exists before overriding
		if ( ! wp_get_theme( self::$target_theme )->exists() ) {
			return false;
		}

		// 1. Site Editor Detection: Only override if we're in the site editor.
		if ( is_admin() ) {
			global $pagenow;
			if ( $pagenow === 'site-editor.php' ) {
				return true;
			}
			// Fallback for early load
			if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], 'site-editor.php' ) !== false ) {
				return true;
			}
		}

		// 2. Block Editor (Post Edit) Detection: Only override for existing webinar pages.
		if ( is_admin() ) {
			$post_id = null;
			if ( isset( $_GET['post'] ) ) {
				$post_id = intval( $_GET['post'] );
			} elseif ( isset( $_POST['post_ID'] ) ) {
				$post_id = intval( $_POST['post_ID'] );
			}

			// If we have a post_id, check if it's a registration page.
			// If there's no post_id (i.e., creating a new page), we should NOT override.
			if ( $post_id && self::is_registration_page( $post_id ) ) {
				return true;
			}
		}

		// 3. REST API Detection (for Block Editor calls)
		if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( $_SERVER['REQUEST_URI'], '/wp-json/' ) !== false ) {
			// Check if the referer is the site editor
			if ( isset( $_SERVER['HTTP_REFERER'] ) && strpos( $_SERVER['HTTP_REFERER'], 'site-editor.php' ) !== false ) {
				return true;
			}

			// Check if the referer is the block editor for an existing webinar page
			if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
				parse_str( wp_parse_url( $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
				if ( isset( $referer_query['post'] ) ) {
					$post_id = intval( $referer_query['post'] );
					if ( $post_id && self::is_registration_page( $post_id ) ) {
						return true;
					}
				}
			}
		}

        return false;
    }

    /**
     * Apply the actual filters to force the theme
     */
    private static function apply_override_filters() {
        if ( self::$is_overridden ) return;

        $target = self::$target_theme;

        // Override stylesheet and template
        add_filter( 'stylesheet', function() use ( $target ) { return $target; }, 999 );
        add_filter( 'template', function() use ( $target ) { return $target; }, 999 );
        
        // Override options (vital for some internal WP checks)
        add_filter( 'pre_option_stylesheet', function() use ( $target ) { return $target; }, 999 );
        add_filter( 'pre_option_template', function() use ( $target ) { return $target; }, 999 );
        
        // Ensure the theme object is recognized as valid if possible
        // (WordPress caches themes, so we might need to bust cache if this runs late, 
        // but setup_theme is early enough).

        // Force Block Theme support (in case detection logic checks current_theme_supports)
		add_action( 'after_setup_theme', function() {
				add_theme_support( 'block-templates' );
				add_theme_support( 'block-template-parts' );
        }, 999 );

        self::$is_overridden = true;
    }

	/**
	 * Programmatically create the wp_template post if it doesn't exist.
	 * This ensures that users can edit the template without ID mismatches.
	 */
	public static function ensure_template_in_db() {
		// Only run if we are in admin and have permissions
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$theme = self::$target_theme;
		$slug = 'page-webinar-registration';
		
		// Check if theme exists
		if ( ! wp_get_theme( $theme )->exists() ) {
			return;
		}

		// Check option first to avoid expensive DB queries on every request
		$template_created = get_option( 'webinarignition_template_created_v1' );
		if ( $template_created ) {
			return;
		}

		$args = array(
			'post_type' => 'wp_template',
			'post_status' => 'publish',
			'name' => $slug,
			'tax_query' => array(
				array(
					'taxonomy' => 'wp_theme',
					'field' => 'name',
					'terms' => $theme,
				),
			),
			'posts_per_page' => 1,
		);

		$existing = get_posts( $args );

		if ( empty( $existing ) ) {
			// Create it
			$content = '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}},"dimensions":{"minHeight":"100vh"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="min-height:100vh;margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"dimensions":{"minHeight":"97vh"}},"layout":{"type":"constrained"}} /-->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></main>
<!-- /wp:group -->';

			$post_data = array(
				'post_type'    => 'wp_template',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => 'Webinar Registration',
				'post_content' => $content,
				'meta_input'   => array(
					'wp_theme' => $theme, // Meta backup
				)
			);
			
			$post_id = wp_insert_post( $post_data );
			
			if ( $post_id && ! is_wp_error( $post_id ) ) {
				wp_set_object_terms( $post_id, $theme, 'wp_theme' );
				update_option( 'webinarignition_template_created_v1', true );
			} else {
			}
		} else {
			// Mark as created if it already exists
			update_option( 'webinarignition_template_created_v1', true );
		}
	}

    /**
     * Helper: Check if post is a registration page
     */
    private static function is_webinar_context() {
        $post_id = null;

        // Check GET/POST for post ID (standard block editor)
        if ( isset( $_GET['post'] ) ) {
            $post_id = intval( $_GET['post'] );
        } elseif ( isset( $_POST['post_ID'] ) ) {
            $post_id = intval( $_POST['post_ID'] );
        }

        // Check referer for post ID (REST API calls from editor)
        if ( ! $post_id && isset( $_SERVER['HTTP_REFERER'] ) ) {
            parse_str( wp_parse_url( $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
            if ( isset( $referer_query['post'] ) ) {
                $post_id = intval( $referer_query['post'] );
            }
        }

        if ( $post_id ) {
            return self::is_registration_page( $post_id );
        }

        return false;
    }

    /**
     * Helper: Check if post is a registration page
     */
    private static function is_registration_page( $post_id ) {
        if ( ! $post_id ) return false;
        
        // Check meta keys used by plugin
        $webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
        $alt_webinar_id = get_post_meta( $post_id, 'webinarignition_webinar_id', true );
        
        return ! empty( $webinar_id ) || ! empty( $alt_webinar_id );
    }

    /**
     * Handle REST API Context
     * Sometimes the Block Editor makes requests that don't carry the post ID clearly
     * but we need to ensure the theme is correct for template fetching.
     */
    public static function handle_rest_api_context() {
        // Hook into template controllers if necessary
        // But usually setup_theme handling covering REST_REQUEST is sufficient.
        // We double check if we missed the boat.
        if ( ! self::$is_overridden && self::should_override() ) {
            self::apply_override_filters();
        }
    }

    /**
     * Inject the 'page-webinar-registration' template
     */
    public static function inject_registration_template( $templates, $query, $template_type ) {

        // Only inject the template if we are in a webinar context.
        if ( ! self::is_webinar_context() ) {
            return $templates;
        }

        // Only inject if we are in our target context OR explicitly looking for it
        // For robust FSE support, we inject it into the list so it can be found.
        
        $slug = 'page-webinar-registration';
        // Use the active theme's stylesheet so it appears under the current theme in Site Editor
        // If we are overridden, it will use 'twentytwentyfive', which is correct for Post Editor override.
        // If we are NOT overridden (Site Editor/Astra), it uses 'astra', which is correct for Site Editor editing.
        $theme = wp_get_theme()->get_stylesheet(); 

        // Fix for REST API: Ensure we respect the requested theme if provided in the query
        // This resolves "No templates exist with that id" errors during saving if the theme override didn't stick
        if ( is_array( $query ) && isset( $query['theme'] ) && ! empty( $query['theme'] ) ) {
            $theme = $query['theme'];
        }
        
        // Create template object
				$template = new WP_Block_Template();
        $template->theme = $theme;
				$template->slug = $slug;
        $template->id = $theme . '//' . $slug;
				$template->type = 'wp_template';
        $template->title = 'Webinar Registration';
        $template->description = 'Template for Webinar Registration Pages (No Header/Footer)';
        $template->source = 'plugin';
				$template->status = 'publish';
				$template->has_theme_file = false;
				$template->is_custom = false;
				
        // Content: Uses post-content wrapped in a group, NO header/footer parts to avoid errors
        $template->content = '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}},"dimensions":{"minHeight":"100vh"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="min-height:100vh;margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"dimensions":{"minHeight":"97vh"}},"layout":{"type":"constrained"}} /-->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></main>
<!-- /wp:group -->';
				
        // When saving via REST API, WordPress might insert the template without title
        // We need to make sure our injected one takes precedence if the one in the list is "Not found"
        $found = false;
        foreach ( $templates as $index => $t ) {
            if ( $t->slug === $slug ) {
                if ( empty( $t->title ) || strpos( $t->title, 'Not found' ) !== false ) {
                    // Replace the broken template object completely with our correct one,
                    // but keep the content and ID from the database one if available
                    $template->content = $t->content; // Keep user edits
                    $template->id = $t->id;
                    $templates[$index] = $template;
                }
                $found = true;
                break;
            }
        }
        
        if ( ! $found ) {
            // Check if there is a saved template in the database that WP missed
            // (This can happen due to our dynamic theme switching)
            $args = array(
                'post_type' => 'wp_template',
                'post_status' => 'publish',
                'name' => $slug,
                'tax_query' => array(
                    array(
                        'taxonomy' => 'wp_theme',
                        'field' => 'name',
                        'terms' => $theme,
                    ),
                ),
                'posts_per_page' => 1,
            );
            
            // If we are in overridden mode (e.g. forced to twentytwentyfive), check if there is a saved template 
            // under the original theme if one isn't found under the forced theme.
            // This handles the case where users customized the template before we forced the theme context.
            if ( self::$is_overridden && empty( get_posts( $args ) ) ) {
                 // Try to find a template under the target theme (twentytwentyfive) first
                 // but if that fails, we might want to migrate content from another theme?
                 // For now, let's just stick to the current theme context to avoid confusion.
                 // Actually, if we force the theme to 'twentytwentyfive', but the saved template is 'astra', 
                 // we should probably NOT try to load the 'astra' one as 'twentytwentyfive' because IDs won't match.
                 // Instead, we let it be "plugin" source (default), and when they save, it creates a new 'twentytwentyfive' template.
            }

            $saved_template = get_posts( $args );
            
            if ( ! empty( $saved_template ) ) {
                $saved_post = $saved_template[0];
                $template->content = $saved_post->post_content;
                // Ensure source is 'custom' so Editor knows it's editable/resetable
                $template->source = 'custom'; 
                
                // IMPORTANT: The ID must match the CURRENT theme context requested by REST API.
                // If we are overridden, $theme is 'twentytwentyfive'. 
                // The saved post MUST be for 'twentytwentyfive' if we found it with the args above.
                // If we relaxed the args to find other themes, we would have a mismatch.
                // Since we only query for $theme, the ID is safe.
                $template->id = $theme . '//' . $slug;
            }

            $templates[] = $template;
        }
        
		return $templates;
	}
}

// Initialize
WebinarIgnition_Theme_Manager::init();

// -----------------------------------------------------------------------------
// Legacy / Helper functions that might be called by other parts of the plugin
// Kept for backward compatibility but routed to new logic or harmlessly defined
// -----------------------------------------------------------------------------

if ( ! function_exists( 'webinarignition_get_template_content' ) ) {
    function webinarignition_get_template_content( $slug ) {
        // Minimal fallback
        return '<!-- wp:post-content /-->';
    }
}

if ( ! function_exists( 'webinarignition_get_template_part_content' ) ) {
    function webinarignition_get_template_part_content( $slug ) {
        return '';
    }
}

// If there were other global functions called by hooks in other files, 
// we should ensure they don't conflict. 
// The previous file had a lot of global code. This class structure is cleaner.
