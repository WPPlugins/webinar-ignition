<?php
/**
 * Block Editor & Site Editor Theme Override Manager
 * Ensures Webinar Registration Pages are edited in the correct theme context (Twenty Twenty-Five)
 * Cleaned and optimized version — all changes integrated
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class WebinarIgnition_Theme_Manager {

    private static $target_theme         = 'twentytwentyfive';
    private static $is_overridden        = false;
    private static $original_stylesheet  = null;
    private static $disabled_plugins     = [];
    private static $theme_dependencies   = [];
    private static $global_scan_done     = [];
    private static $companion_dirs_cache = null;
    /** @var string|null Cached DB stylesheet for FAB gating (avoid repeated queries). */
    private static $wi_storefront_stylesheet_db_cache = null;
    /** True when this request targets a WI frontend URL (path cache or DB). Used because muplugins_loaded hooks never run when this file loads as a normal plugin. */
    private static $wi_frontend_mitigation_active = false;
    private static $wi_bootstrap_ran                = false;
    /** gb_sc_custom page (or shortcode) needs compact FSE vars printed via wp_footer enqueue (not inline in content). */
    private static $gb_sc_compact_footer_needed = false;

    public static function init() {
        self::register_blocksy_editor_namespace_stub();
        self::protect_builder_editor_theme_context();

        // Nuclear guard: if the DB-configured theme has theme.json (FSE-capable), prevent any
        // plugin or filter from overriding stylesheet/template to TT25 on the frontend.
        self::install_fse_theme_protection();

        // If this file were loaded as a must-use plugin, these would run before regular plugins.
        add_action( 'muplugins_loaded', [ self::class, 'detect_theme_dependencies' ], -999 );
        add_action( 'muplugins_loaded', [ self::class, 'disable_companion_plugins' ],  -998 );

        // Normal plugin load: muplugins_loaded has already fired — bootstrap WI mitigation on first opportunity.
        add_action( 'plugins_loaded', [ self::class, 'protect_builder_editor_theme_context' ], -999999 );
        add_action( 'plugins_loaded', [ self::class, 'bootstrap_wi_frontend_mitigation' ], 0 );
        add_action( 'plugins_loaded', [ self::class, 'late_strip_companion_on_wi_path' ], 999999 );

        add_action( 'plugins_loaded', [ self::class, 'early_frontend_detection' ], 1 );
        add_action( 'setup_theme',    [ self::class, 'protect_builder_editor_theme_context' ], -999999 );
        add_action( 'setup_theme',    [ self::class, 'early_frontend_detection' ], 1 );
        add_action( 'setup_theme',    [ __CLASS__,   'maybe_override_theme' ],     1 );
        add_action( 'plugins_loaded', [ __CLASS__,   'early_detection' ],          1 );
        add_action( 'wp',             [ self::class, 'late_frontend_detection' ],  -9999 );
        add_filter( 'get_post_metadata', [ self::class, 'revision_inherit_page_template_meta' ], 9, 4 );
        add_filter( 'get_post_metadata', [ self::class, 'builder_editor_template_meta_stand_down' ], 10, 4 );

        // Template-based detection — catches legacy PHP templates before wp_head fires
        add_filter( 'template_include', [ self::class, 'detect_from_template_include' ], -9999 );
        add_filter( 'template_include', [ self::class, 'ensure_fse_block_template_canvas' ], 1 );

        // Block Template injection
        add_filter( 'get_block_templates',       [ __CLASS__, 'inject_registration_template' ], 10, 3 );
        add_action( 'rest_api_init',             [ __CLASS__, 'handle_rest_api_context' ] );
        add_filter( 'block_editor_settings_all', [ __CLASS__, 'override_block_editor_settings' ], 100, 2 );

        // Cache management
        add_action( 'init',        [ self::class, 'build_frontend_paths_cache' ] );
        add_action( 'init',        [ self::class, 'backfill_sc_page_flags' ] );
        wi_register_save_surface( array( 'surface' => 'any', 'priority' => 5, 'callback' => array( self::class, 'scan_post_for_wi_shortcodes' ) ) );
        wi_register_save_surface( array( 'surface' => 'any', 'priority' => 10, 'callback' => array( self::class, 'update_webinar_paths_cache' ) ) );
        add_action( 'delete_post',   [ self::class, 'purge_webinar_paths_cache' ] );
        add_action( 'wp_trash_post', [ self::class, 'purge_webinar_paths_cache' ] );
        add_action( 'admin_init',  [ self::class, 'ensure_template_in_db' ] );

        // Rebuild cache when WI settings are saved
        add_action( 'update_option_webinarignition_settings', [ self::class, 'force_rebuild_paths_cache' ] );

        // Guaranteed scans before head and scripts — zero cost on non-WI pages
        add_action( 'wp_head',            [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );
        add_action( 'wp_enqueue_scripts', [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );

        // Theme function + class fallbacks
        add_action( 'after_setup_theme', [ self::class, 'provide_theme_function_fallbacks' ], 999 );

        // Admin notices
        add_action( 'admin_notices', [ self::class, 'admin_notices' ] );

        // gb_sc_custom + FSE bridge: priority 8 = early (after wp @1 defines WI_ASSET_*), slim (wi_sc_form + compact only), conditional (page meta).
        add_action( 'wp_enqueue_scripts', [ self::class, 'inject_scoped_styles_for_shortcode_pages' ], 8 );
        // Compact FSE vars: wp_footer + wp_add_inline_style (KSES / builders often strip literal style tags from shortcode HTML).
        add_action( 'wp_footer', [ self::class, 'enqueue_gb_sc_custom_compact_in_footer' ], 5 );
        // After all handlers: strip legacy landing CSS if something enqueued it late (enqueue order varies).
        add_action( 'wp_enqueue_scripts', [ self::class, 'dequeue_legacy_wi_landing_styles_for_fse' ], 5000 );
        add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue_disabled_theme_runtime_responsive_fallback' ], 20 );

        // Classic themes only: hide "Edit Site" (no site editor). FSE / hybrid themes: keep core "Edit Site"
        // so GB registration pages match Site Editor + theme.json (user expectation).
        add_action( 'admin_bar_menu', [ self::class, 'remove_site_editor_admin_bar_node' ], 999 );

        add_action( 'admin_enqueue_scripts', [ self::class, 'maybe_enqueue_site_editor_open_styles' ], 100 );

        add_filter( 'do_shortcode_tag', [ self::class, 'wrap_wi_shortcode_with_design_edit_control' ], 10, 4 );
        add_action( 'save_post_wp_global_styles', [ self::class, 'bust_tt25_color_bridge_cache_on_save' ], 10, 3 );
        add_action( 'after_switch_theme', [ self::class, 'bust_fse_active_color_cache' ] );
        add_action( 'after_switch_theme', [ self::class, 'reclassify_gutenberg_pages_on_theme_switch' ] );

        // P94: admin-only banner when Site Editor Text was repaired for low contrast.
        add_action( 'wp_footer', [ self::class, 'maybe_render_text_override_admin_banner' ], 20 );

        // Universal class autoloader — last resort for missing companion classes
        self::register_class_autoloader();
    }

    /**
     * Blocksy Companion Pro resolves blocksy_get_wp_parent_theme() as Blocksy\Editor\blocksy_get_wp_parent_theme.
     * PHP does not allow a second namespace {} block in this file; load inc/wi-blocksy-editor-namespace-stub.php instead.
     */
    private static function register_blocksy_editor_namespace_stub() {
        static $done = false;
        if ( $done ) {
            return;
        }
        $done = true;
        if ( function_exists( 'Blocksy\Editor\blocksy_get_wp_parent_theme' ) ) {
            return;
        }
        $stub = defined( 'WEBINARIGNITION_PATH' )
            ? WEBINARIGNITION_PATH . 'inc/wi-blocksy-editor-namespace-stub.php'
            : dirname( __DIR__ ) . '/inc/wi-blocksy-editor-namespace-stub.php';
        if ( is_readable( $stub ) ) {
            require_once $stub;
        }
    }

    /**
     * Builder editor/canvas requests must use the real configured theme/runtime,
     * never WI's TT25 bridge. This runs before setup_theme and wins over later
     * same-request overrides via PHP_INT_MAX filters.
     *
     * @return void
     */
    public static function protect_builder_editor_theme_context() {
        static $done = false;
        if ( $done ) {
            return;
        }
        if ( ! self::is_builder_editor_request_context() ) {
            return;
        }
        $done = true;

        $builder_context = function_exists( 'webinarignition_get_builder_editor_context' )
            ? webinarignition_get_builder_editor_context()
            : null;
        if ( is_array( $builder_context ) && 'theme_disabled' === (string) ( $builder_context['theme_runtime'] ?? '' ) ) {
            $builder_stylesheet = function_exists( 'get_stylesheet' ) ? (string) get_stylesheet() : '';
            $builder_template   = function_exists( 'get_template' ) ? (string) get_template() : '';
            if ( '' === $builder_template ) {
                $builder_template = $builder_stylesheet;
            }
            if ( '' !== $builder_stylesheet ) {
                $lock_builder_theme = static function() use ( $builder_stylesheet, $builder_template ) {
                    add_filter( 'pre_option_stylesheet', static function() use ( $builder_stylesheet ) {
                        return $builder_stylesheet;
                    }, PHP_INT_MAX );
                    add_filter( 'pre_option_template', static function() use ( $builder_template ) {
                        return $builder_template;
                    }, PHP_INT_MAX );
                    add_filter( 'stylesheet', static function() use ( $builder_stylesheet ) {
                        return $builder_stylesheet;
                    }, PHP_INT_MAX );
                    add_filter( 'template', static function() use ( $builder_template ) {
                        return $builder_template;
                    }, PHP_INT_MAX );
                };
                $lock_builder_theme();
                add_action( 'wp', $lock_builder_theme, PHP_INT_MAX );
                add_filter( 'template_include', static function( $template_path ) use ( $lock_builder_theme ) {
                    $lock_builder_theme();
                    return $template_path;
                }, PHP_INT_MAX );
            }
            return;
        }

        global $wpdb;
        $stylesheet = (string) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                'stylesheet'
            )
        );
        $template = (string) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                'template'
            )
        );
        if ( '' === $stylesheet ) {
            return;
        }
        if ( '' === $template ) {
            $template = $stylesheet;
        }


        add_filter( 'stylesheet', static function() use ( $stylesheet ) {
            return $stylesheet;
        }, PHP_INT_MAX );
        add_filter( 'template', static function() use ( $template ) {
            return $template;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_stylesheet', static function() use ( $stylesheet ) {
            return $stylesheet;
        }, PHP_INT_MAX );
        add_filter( 'pre_option_template', static function() use ( $template ) {
            return $template;
        }, PHP_INT_MAX );
    }

    /**
     * Raw builder editor/canvas request detection available even before helper files
     * or user capability checks are fully initialized.
     *
     * @return bool
     */
    private static function is_builder_editor_request_context(): bool {
        if ( isset( $_GET['oxygen'] ) && 'builder' === sanitize_text_field( wp_unslash( $_GET['oxygen'] ) ) && ! empty( $_GET['id'] ) ) {
            return true;
        }
        if ( isset( $_GET['breakdance_iframe'] ) && 'true' === sanitize_text_field( wp_unslash( $_GET['breakdance_iframe'] ) ) && ! empty( $_GET['breakdance_open_document'] ) ) {
            return true;
        }
        return function_exists( 'webinarignition_is_builder_editor_request' ) && webinarignition_is_builder_editor_request();
    }

    // =========================================================================
    // FSE DETECTION
    // =========================================================================

    /**
     * Returns true if the active theme has theme.json — the definitive FSE indicator.
     * Safe at muplugins_loaded: uses only get_option() + filesystem.
     * Covers: Blocksy, Kadence, Astra FSE, GeneratePress FSE, TT25, TT24, etc.
     */
    /**
     * Public so wi-frontend-functions.php can skip TT25 when the active theme already renders blocks on the frontend.
     */
    public static function active_theme_is_fse(): bool {
        // Pure FSE / block theme (TT5, TT4, Ollie, …).
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
            return true;
        }
        $stylesheet = get_option( 'stylesheet' );
        if ( ! $stylesheet ) {
            return false;
        }
        // Check active theme (child or standalone).
        $theme_dir = get_theme_root( $stylesheet ) . '/' . $stylesheet;
        if ( file_exists( $theme_dir . '/theme.json' ) ) {
            return true;
        }
        // Child themes rarely ship theme.json — also check the parent (template).
        // e.g. "blocksy-child" has no theme.json but "blocksy" (parent) does.
        $template = get_option( 'template' );
        if ( $template && $template !== $stylesheet ) {
            $parent_dir = get_theme_root( $template ) . '/' . $template;
            if ( file_exists( $parent_dir . '/theme.json' ) ) {
                return true;
            }
        }
        // Hybrid themes (Blocksy, Astra, GeneratePress, …) don't ship theme.json but
        // register a colour palette via WordPress's global-settings system (WP 5.8+).
        // If the theme has palette entries, treat it as FSE-capable so WI inherits
        // the active theme's colours instead of injecting hardcoded TT25 tokens.
        if ( function_exists( 'wp_get_global_settings' ) ) {
            $palette = wp_get_global_settings( [ 'color', 'palette' ] );
            if ( ! empty( $palette['theme'] ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the active theme (parent) is Twenty Twenty-Five — Site Editor page-list deep link is reliable here only.
     */
    public static function is_active_theme_twenty_twenty_five(): bool {
        if ( ! function_exists( 'wp_get_theme' ) ) {
            return false;
        }
        $theme = wp_get_theme();
        return $theme && 'twentytwentyfive' === $theme->get_template();
    }

    /**
     * Installs a last-resort stylesheet/template override that fires BEFORE WordPress loads the theme.
     *
     * WordPress loads the active theme during setup_theme. We hook into plugins_loaded at a very late
     * priority (9999) so that:
     *  - All WI filters at plugins_loaded:1 have already run (and been blocked by FSE guards).
     *  - We register our PHP_INT_MAX filters AFTER any WI PHP_INT_MAX filters (same priority, later
     *    registration wins in WordPress's filter chain).
     *  - setup_theme then loads Blocksy (not TT25) as the theme, avoiding "No matching template found".
     *
     * Uses a direct DB query to bypass the WordPress object cache (Redis), which may serve a stale
     * 'twentytwentyfive' value if WI previously wrote it there.
     */
    /**
     * Let WI's TT25 swap win on registration pages built with Elementor/Divi/etc. (not native blocks).
     */
    private static function wi_registration_page_builder_bypasses_fse_lock(): bool {
        if ( self::is_builder_editor_request_context() ) {
            return false;
        }
        if ( ! function_exists( 'webinarignition_post_built_with_layout_builder' ) || ! is_singular( 'page' ) ) {
            return false;
        }
        $pid = get_the_ID();
        if ( $pid <= 0 || ! webinarignition_post_built_with_layout_builder( $pid ) ) {
            return false;
        }
        $bypass = (bool) get_post_meta( $pid, 'webinarignitionx_webinar_id', true );
        return $bypass;
    }

    private static function install_fse_theme_protection(): void {
        if ( is_admin() && ! wp_doing_ajax() ) {
            return;
        }

        add_action( 'plugins_loaded', static function() {
            global $wpdb;

            // Raw DB read — completely bypasses all filters and the WordPress object cache.
            $raw_stylesheet = (string) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                    'stylesheet'
                )
            );

            if ( ! $raw_stylesheet || $raw_stylesheet === 'twentytwentyfive' ) {
                return; // TT25 is the real configured theme — no protection needed.
            }

            $theme_json_path = WP_CONTENT_DIR . '/themes/' . $raw_stylesheet . '/theme.json';
            if ( ! file_exists( $theme_json_path ) ) {
                return; // Not an FSE-capable theme — standard flow applies.
            }

            // Registered at PHP_INT_MAX but AFTER any WI hooks that run at plugins_loaded:1.
            // In WordPress, same-priority callbacks execute in registration order, so ours wins.
            add_filter( 'stylesheet', function( $stylesheet ) use ( $raw_stylesheet ) {
                if ( self::wi_registration_page_builder_bypasses_fse_lock() ) {
                    return $stylesheet;
                }
                return $raw_stylesheet;
            }, PHP_INT_MAX );

            add_filter( 'template', function( $template ) use ( $raw_stylesheet ) {
                if ( self::wi_registration_page_builder_bypasses_fse_lock() ) {
                    return $template;
                }
                return $raw_stylesheet;
            }, PHP_INT_MAX );

            add_filter( 'pre_option_stylesheet', function( $pre ) use ( $raw_stylesheet ) {
                if ( self::wi_registration_page_builder_bypasses_fse_lock() ) {
                    return $pre;
                }
                return $raw_stylesheet;
            }, PHP_INT_MAX );

            add_filter( 'pre_option_template', function( $pre ) use ( $raw_stylesheet ) {
                if ( self::wi_registration_page_builder_bypasses_fse_lock() ) {
                    return $pre;
                }
                return $raw_stylesheet;
            }, PHP_INT_MAX );

        }, 9999 ); // After WI's plugins_loaded:1, before setup_theme
    }

    /**
     * True if the active stylesheet or its parent (template) matches a companion's theme slug.
     * Child themes (e.g. blocksy-child) use stylesheet !== template; companions key off the parent (blocksy).
     */
    private static function active_stylesheet_or_template_matches( string $required_theme ): bool {
        $req        = strtolower( $required_theme );
        $stylesheet = strtolower( self::get_original_theme() ?: (string) get_option( 'stylesheet' ) );
        $template   = strtolower( (string) get_option( 'template' ) );
        return ( $req === $stylesheet ) || ( $template !== '' && $req === $template );
    }

    /**
     * Stylesheet + parent template slugs for stripping companion hooks (e.g. blocksy-child + blocksy).
     */
    private static function get_theme_slugs_for_hook_matching(): array {
        if ( ! self::$original_stylesheet ) {
            return [];
        }
        $slugs    = [ strtolower( self::$original_stylesheet ) ];
        $template = strtolower( (string) get_option( 'template' ) );
        if ( $template !== '' && ! in_array( $template, $slugs, true ) ) {
            $slugs[] = $template;
        }
        return $slugs;
    }

    /**
     * Remove core "Edit Site" (Site Editor) from the admin bar on all screens.
     * FSE themes like Blocksy always get this node; our theme override does not set $is_overridden in that case,
     * so conditional removal would never run.
     */
    public static function remove_site_editor_admin_bar_node( $wp_admin_bar ) {
        if ( ! is_object( $wp_admin_bar ) || ! method_exists( $wp_admin_bar, 'remove_node' ) ) {
            return;
        }
        if ( self::active_theme_is_fse() ) {
            return;
        }
        $wp_admin_bar->remove_node( 'site-editor' );
    }

    // =========================================================================
    // TEMPLATE-BASED DETECTION
    // =========================================================================

    /**
     * Fires before the template loads and calls wp_head().
     * Catches ALL WI pages including legacy PHP templates that have no post meta.
     * This is the most reliable detection point — runs after WP query is resolved
     * but before any output is sent.
     */
    public static function detect_from_template_include( $template ) {
        if ( ! $template ) return $template;

        if ( self::is_builder_editor_request_context() ) {
            $template_lower = strtolower( wp_normalize_path( $template ) );
            $plugins_lower  = strtolower( wp_normalize_path( WP_PLUGIN_DIR ) );
            if ( strpos( $template_lower, $plugins_lower . '/webinarignition' ) !== false ) {
                $native_template = locate_template( array( 'page.php', 'singular.php', 'index.php' ) );
                if ( $native_template ) {
                    return $native_template;
                }
            }
            return $template;
        }

        if ( self::$is_overridden ) {
            self::remove_all_companion_hooks_globally();
            return $template;
        }

        $template_lower = strtolower( wp_normalize_path( $template ) );
        $plugins_lower  = strtolower( wp_normalize_path( WP_PLUGIN_DIR ) );

        // Matches /webinarignition/ and /webinarignition-premium/
        if ( strpos( $template_lower, $plugins_lower . '/webinarignition' ) === false ) {
            return $template;
        }

        if ( ! self::$original_stylesheet ) {
            self::$original_stylesheet = get_option( 'stylesheet' );
        }
        self::$is_overridden = true;
        self::remove_all_companion_hooks_globally();

        return $template;
    }

    /**
     * Block themes must render .html block templates through template-canvas.php.
     * Some stacks resolve templates/page-*.html as a raw include path, which prints
     * only block markup comments and looks like a blank white page in the browser.
     *
     * @param string $template Resolved template path from core.
     * @return string
     */
    public static function ensure_fse_block_template_canvas( $template ) {
        if ( ! is_string( $template ) || '' === $template ) {
            return $template;
        }
        if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
            return $template;
        }
        $path = wp_normalize_path( $template );
        if ( substr( $path, -5 ) !== '.html' || ! is_file( $path ) ) {
            return $template;
        }
        $canvas = wp_normalize_path( ABSPATH . WPINC . '/template-canvas.php' );
        if ( ! is_file( $canvas ) ) {
            return $template;
        }
        global $_wp_current_template_content, $_wp_current_template_id;
        if ( empty( $_wp_current_template_content ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $content = file_get_contents( $path );
            if ( is_string( $content ) && '' !== $content ) {
                $_wp_current_template_content = $content;
            }
        }
        if ( empty( $_wp_current_template_id ) ) {
            $theme_slug = get_stylesheet();
            $slug       = basename( $path, '.html' );
            if ( is_string( $theme_slug ) && '' !== $theme_slug && is_string( $slug ) && '' !== $slug ) {
                $_wp_current_template_id = $theme_slug . '//' . $slug;
            }
        }
        return $canvas;
    }

    /**
     * Preview/autosave revisions do not copy _wp_page_template — inherit from parent so
     * Gutenberg "View page" and ?preview=true resolve the WI landing template.
     *
     * @param mixed  $value    Metadata value or null.
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @param bool   $single   Whether single meta was requested.
     * @return mixed
     */
    public static function revision_inherit_page_template_meta( $value, $post_id, $meta_key, $single ) {
        if ( '_wp_page_template' !== $meta_key || null !== $value ) {
            return $value;
        }
        $post_id = (int) $post_id;
        if ( $post_id < 1 || ( ! wp_is_post_revision( $post_id ) && ! wp_is_post_autosave( $post_id ) ) ) {
            return $value;
        }
        $parent_id = (int) wp_get_post_parent_id( $post_id );
        if ( $parent_id < 1 || ! self::is_wi_managed_including_revision_parent( $parent_id ) ) {
            return $value;
        }
        $parent_tpl = get_post_meta( $parent_id, '_wp_page_template', true );
        if ( '' === (string) $parent_tpl ) {
            return $value;
        }

        return $single ? $parent_tpl : array( $parent_tpl );
    }

    /**
     * An editor canvas gets the builder's own page template, never WebinarIgnition's shell.
     *
     * One place decides (2026-11-16): `webinarignition_builder_editor_canvas_for_post()`
     * checks the three conditions (this page, front end, capability) and returns the
     * `canvas_template` from the builder registry: `op_builder_blank` for OptimizePress,
     * empty for Elementor. Nothing is written: `_wp_page_template` stays untouched in the
     * database, this filter only answers the read.
     *
     * @param mixed  $value    Metadata value or null.
     * @param int    $post_id  Post ID.
     * @param string $meta_key Meta key.
     * @param bool   $single   Whether single meta was requested.
     * @return mixed
     */
    public static function builder_editor_template_meta_stand_down( $value, $post_id, $meta_key, $single ) {
        if ( '_wp_page_template' !== $meta_key || ! function_exists( 'webinarignition_builder_editor_canvas_for_post' ) ) {
            return $value;
        }
        $canvas = webinarignition_builder_editor_canvas_for_post( $post_id );
        if ( ! is_array( $canvas ) ) {
            return $value;
        }
        $template = (string) ( $canvas['canvas_template'] ?? '' );
        if ( '' === $template ) {
            return $single ? $template : array();
        }
        return $single ? $template : array( $template );
    }

    // =========================================================================
    // LATE FRONTEND DETECTION
    // =========================================================================

    public static function late_frontend_detection() {
        if ( is_admin() ) return;
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) return;
        if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
            return;
        }
        if ( self::active_theme_is_fse() ) return;

        if ( self::$is_overridden ) {
            self::remove_all_companion_hooks_globally();
            return;
        }

        $post_id = get_queried_object_id();
        if ( ! $post_id ) return;

        if ( self::is_wi_managed_including_revision_parent( (int) $post_id ) ) {
            self::$original_stylesheet = get_option( 'stylesheet' );
            self::$is_overridden       = true;
            self::remove_all_companion_hooks_globally();

            add_action( 'wp_head',            [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );
            add_action( 'wp_enqueue_scripts', [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );
        }
    }

    // =========================================================================
    // COMPANION PLUGIN DETECTION & DISABLING
    // =========================================================================

    /**
     * Runs at plugins_loaded:0 when this plugin was not loaded early enough for muplugins_loaded.
     * Registers stylesheet, dependency map, option_active_plugins filter, stubs, and later hook stripping.
     */
    public static function bootstrap_wi_frontend_mitigation() {
        if ( self::$wi_bootstrap_ran ) {
            return;
        }
        self::$wi_bootstrap_ran = true;

        if ( is_admin() && ! wp_doing_ajax() ) {
            return;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return;
        }
        // A088: only classic_no_gb may run the TT25 frontend mitigation. FSE + classic+GB storefronts
        // (Blocksy et al.) render WI content natively, so leave their companion live — no stubs, no swap.
        if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
            return;
        }
        if ( self::active_theme_is_fse() ) {
            return;
        }

        $path = rtrim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
        $wi_q = self::get_wi_page_id_from_public_query_vars();
        if ( $path === '' && $wi_q <= 0 ) {
            return;
        }

        $cached = get_option( 'webinarignition_frontend_paths', [] );
        $hit    = $wi_q > 0
            || ( ! empty( $cached ) && $path !== '' && in_array( $path, $cached, true ) )
            || ( $path !== '' && self::is_wi_path_by_db( $path ) );
        if ( ! $hit ) {
            return;
        }

        self::$wi_frontend_mitigation_active = true;
        if ( ! self::$original_stylesheet ) {
            self::$original_stylesheet = get_option( 'stylesheet' );
        }

        self::detect_theme_dependencies();
        self::disable_companion_plugins();
        self::provide_theme_function_fallbacks();
    }

    /**
     * After all plugins (including Blocksy Companion) have registered hooks, strip theme-companion callbacks on WI URLs.
     */
    public static function late_strip_companion_on_wi_path() {
        if ( ! self::$wi_frontend_mitigation_active ) {
            return;
        }
        self::remove_all_companion_hooks_globally();
    }

    public static function detect_theme_dependencies() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins    = get_plugins();
        $active_plugins = get_option( 'active_plugins', [] );

        foreach ( $active_plugins as $plugin_file ) {
            if ( ! isset( $all_plugins[ $plugin_file ] ) ) continue;

            $plugin_data = $all_plugins[ $plugin_file ];
            $plugin_slug = dirname( $plugin_file );

            if ( self::is_companion_plugin( $plugin_slug, $plugin_data ) ) {
                $theme_slug = self::extract_theme_from_companion( $plugin_slug, $plugin_data );
                if ( $theme_slug ) {
                    self::$theme_dependencies[ $plugin_file ] = $theme_slug;
                }
            }
        }
    }

    public static function disable_companion_plugins() {
        // A088: only the classic_no_gb TT25 swap replaces the theme, so only it may filter the
        // companion out of active_plugins. FSE + classic+GB storefronts keep their companion live —
        // matches early_frontend_detection / should_override gates and never breaks a live Blocksy.
        if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
            return;
        }
        if ( self::active_theme_is_fse() ) {
            return;
        }

        $should = self::should_override();

        if ( ! $should && ! is_admin() ) {
            $current_path = rtrim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
            $cached_paths = get_option( 'webinarignition_frontend_paths', [] );

            if ( ! empty( $cached_paths ) && in_array( $current_path, $cached_paths, true ) ) {
                $should = true;
            } elseif ( ! empty( $current_path ) ) {
                // Cold cache fallback: direct DB check — safe at muplugins_loaded
                $should = self::is_wi_path_by_db( $current_path );
            }
            if ( ! $should && self::get_wi_page_id_from_public_query_vars() > 0 ) {
                $should = true;
            }
        }

        if ( ! $should ) return;

        $original_theme = self::get_original_theme();
        if ( ! $original_theme ) return;

        foreach ( self::$theme_dependencies as $plugin_file => $required_theme ) {
            if ( self::active_stylesheet_or_template_matches( $required_theme ) ) {
                self::disable_plugin( $plugin_file );
                self::$disabled_plugins[] = $plugin_file;
            }
        }

        // Companion is not loaded — Blocksy/Kadence still call its APIs. Stubs must run even when
        // $is_overridden is false (FSE themes skip TT25 override but we still filtered active_plugins).
        if ( ! empty( self::$disabled_plugins ) && ! self::$original_stylesheet ) {
            self::$original_stylesheet = get_option( 'stylesheet' );
        }
    }

    /**
     * Cold-cache DB slug check. Safe at muplugins_loaded (DB is available).
     */
    private static function is_wi_path_by_db( string $path ): bool {
        return self::get_wi_page_id_for_path( $path ) !== 0;
    }

    /**
     * Published WI page ID whose permalink path matches $path (last URL segment = page slug).
     */
    private static function get_wi_page_id_for_path( string $path ): int {
        global $wpdb;
        $path     = rtrim( $path, '/' );
        $segments = array_filter( explode( '/', $path ) );
        if ( empty( $segments ) ) {
            return 0;
        }
        $slug = end( $segments );
        if ( $slug === '' ) {
            return 0;
        }

        $results = $wpdb->get_results( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
             WHERE p.post_type   = 'page'
             AND   p.post_status = 'publish'
             AND   p.post_name   = %s
             AND   pm.meta_key  IN (
                 'webinarignition_page',
                 'webinarignition_has_sc_page',
                 'webinarignitionx_webinar_id',
                 'webinarignition_webinar_id'
             )
             AND   pm.meta_value != ''",
            $slug
        ) );

        if ( empty( $results ) ) {
            return 0;
        }

        foreach ( $results as $row ) {
            $permalink_path = rtrim( wp_parse_url( get_permalink( (int) $row->ID ), PHP_URL_PATH ), '/' );
            if ( $permalink_path === $path ) {
                return (int) $row->ID;
            }
        }

        return 0;
    }

    private static function is_companion_plugin( $plugin_slug, $plugin_data ): bool {
        $theme_slug = self::extract_theme_from_companion( $plugin_slug, $plugin_data );
        if ( ! $theme_slug ) return false;
        return self::active_stylesheet_or_template_matches( $theme_slug );
    }

    private static function extract_theme_from_companion( $plugin_slug, $plugin_data ) {
        // Method 0: generic companion→theme alias table (shared with wi-builder-context). Closes the
        // measured NULL gaps spectra→astra, generateblocks→generatepress, gp-premium→generatepress,
        // ocean-extra→oceanwp without per-plugin special cases.
        if ( function_exists( 'webinarignition_companion_theme_alias' ) ) {
            $aliased = webinarignition_companion_theme_alias( $plugin_slug );
            if ( '' !== $aliased && self::theme_exists( $aliased ) ) {
                return $aliased;
            }
        }

        // Method 1: Direct slug matching (blocksy-companion -> blocksy). A starter-template/demo
        // plugin is never a companion, even when its slug would reduce to an active theme — the
        // suffix guard is shared with wi-builder-context via one helper (Restpunkt 2), so `astra-sites`
        // never resolves to `astra` here either.
        $is_starter = function_exists( 'webinarignition_plugin_is_starter_template' )
            ? webinarignition_plugin_is_starter_template( $plugin_slug )
            : false;
        if ( ! $is_starter && strpos( $plugin_slug, '-' ) !== false ) {
            $parts           = explode( '-', $plugin_slug );
            array_pop( $parts );
            $potential_theme = implode( '-', $parts );
            if ( self::theme_exists( $potential_theme ) ) {
                return $potential_theme;
            }
        }

        // Method 2: Plugin header name detection
        $name = strtolower( $plugin_data['Name'] );
        if ( preg_match( '/^(\w+)(?:\s+(?:companion|pro|premium|extensions?|addons?))/', $name, $matches ) ) {
            $potential_theme = strtolower( $matches[1] );
            if ( self::theme_exists( $potential_theme ) ) {
                return $potential_theme;
            }
        }

        return null;
    }

    private static function theme_exists( $theme_slug ): bool {
        return wp_get_theme( $theme_slug )->exists();
    }

    private static function get_original_theme() {
        if ( self::$original_stylesheet ) {
            return self::$original_stylesheet;
        }
        return get_option( 'stylesheet' );
    }

    private static function disable_plugin( $plugin_file ) {
        add_filter( 'option_active_plugins', function( $plugins ) use ( $plugin_file ) {
            return array_diff( $plugins, [ $plugin_file ] );
        }, 999 );
    }

    // =========================================================================
    // COMPANION HOOK REMOVAL
    // =========================================================================

    public static function remove_all_companion_hooks_globally() {
        if ( ! self::$original_stylesheet ) return;

        $current_action = current_action();
        // wp_head and wp_enqueue_scripts always rescan —
        // hooks can be registered late (during action execution itself)
        $always_rescan = [ 'wp_enqueue_scripts', 'wp_head' ];

        if ( ! in_array( $current_action, $always_rescan, true ) ) {
            if ( isset( self::$global_scan_done[ $current_action ] ) ) return;
            self::$global_scan_done[ $current_action ] = true;
        }

        global $wp_filter;
        $theme_slugs = self::get_theme_slugs_for_hook_matching();
        if ( empty( $theme_slugs ) ) {
            return;
        }
        $plugins_dir = wp_normalize_path( WP_PLUGIN_DIR );

        foreach ( $wp_filter as $hook_name => $wp_hook ) {
            if ( ! is_a( $wp_hook, 'WP_Hook' ) ) continue;
            foreach ( $wp_hook->callbacks as $priority => $callbacks ) {
                foreach ( $callbacks as $key => $callback ) {
                    if ( ! is_array( $callback ) ) {
                        continue;
                    }
                    if ( self::should_remove_callback( $callback, $theme_slugs, $plugins_dir ) ) {
                        unset( $wp_filter[ $hook_name ]->callbacks[ $priority ][ $key ] );
                    }
                }
            }
        }
    }

    /**
     * Reads active plugins directly, bypassing the option_active_plugins filter
     * (which may have already removed companion plugins from the list).
     * Cached after first call.
     */
    private static function get_companion_plugin_dirs(): array {
        if ( self::$companion_dirs_cache !== null ) {
            return self::$companion_dirs_cache;
        }

        if ( ! self::$original_stylesheet ) {
            self::$companion_dirs_cache = [];
            return [];
        }

        $theme_slugs = self::get_theme_slugs_for_hook_matching();
        $plugins_dir = wp_normalize_path( WP_PLUGIN_DIR );

        // Bypass option_active_plugins filter — reads raw unfiltered value
        $active_plugins = wp_cache_get( 'active_plugins', 'options' );
        if ( false === $active_plugins ) {
            global $wpdb;
            $raw            = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'active_plugins' LIMIT 1" );
            $active_plugins = maybe_unserialize( $raw );
        }

        if ( ! is_array( $active_plugins ) ) {
            self::$companion_dirs_cache = [];
            return [];
        }

        $dirs = [];
        foreach ( $active_plugins as $plugin_file ) {
            $dir_slug = strtolower( dirname( $plugin_file ) );
            foreach ( $theme_slugs as $theme_slug ) {
                if ( strpos( $dir_slug, $theme_slug ) !== false ) {
                    $dirs[] = strtolower( $plugins_dir . '/' . dirname( $plugin_file ) );
                    break;
                }
            }
        }

        self::$companion_dirs_cache = $dirs;
        return $dirs;
    }

    private static function should_remove_callback( $callback, array $theme_slugs, $plugins_dir ): bool {
        if ( ! isset( $callback['function'] ) ) {
            return false;
        }

        $companion_dirs = self::get_companion_plugin_dirs();

        // --- Path-based check via Reflection ---
        $file = self::get_callback_filepath( $callback['function'] );
        if ( $file ) {
            $file_lower = strtolower( wp_normalize_path( $file ) );

            // Generic: is file inside a known companion plugin directory?
            foreach ( $companion_dirs as $dir ) {
                if ( strpos( $file_lower, $dir ) === 0 ) {
                    return true;
                }
            }

            // Fallback: theme slug + /plugins/ substring
            // Using /plugins/ instead of WP_PLUGIN_DIR handles symlinks cross-platform
            foreach ( $theme_slugs as $theme_slug ) {
                if ( $theme_slug === '' ) {
                    continue;
                }
                if ( strpos( $file_lower, $theme_slug ) !== false &&
                     strpos( $file_lower, '/plugins/' ) !== false ) {
                    return true;
                }
            }
        }

        // --- Class name check (object + static method callbacks) ---
        if ( is_array( $callback['function'] ) ) {
            $subject    = $callback['function'][0];
            $class_name = is_object( $subject )
                ? strtolower( get_class( $subject ) )
                : ( is_string( $subject ) ? strtolower( $subject ) : '' );

            foreach ( $theme_slugs as $theme_slug ) {
                if ( $theme_slug === '' ) {
                    continue;
                }
                if ( $class_name && strpos( $class_name, $theme_slug ) !== false ) {
                    return true;
                }
            }
        }

        // --- Function name check ---
        if ( is_string( $callback['function'] ) ) {
            $fn = strtolower( $callback['function'] );
            foreach ( $theme_slugs as $theme_slug ) {
                if ( $theme_slug === '' ) {
                    continue;
                }
                if ( strpos( $fn, $theme_slug ) !== false ) {
                    return true;
                }
            }
        }

        // --- Closure: resolve bound $this + file path ---
        if ( $callback['function'] instanceof Closure ) {
            try {
                $ref        = new ReflectionFunction( $callback['function'] );
                $bound_this = $ref->getClosureThis();
                if ( $bound_this ) {
                    $bound_class = strtolower( get_class( $bound_this ) );
                    foreach ( $theme_slugs as $theme_slug ) {
                        if ( $theme_slug === '' ) {
                            continue;
                        }
                        if ( strpos( $bound_class, $theme_slug ) !== false ) {
                            return true;
                        }
                    }
                }
                // Also check file for static closures
                $closure_file_lower = strtolower( wp_normalize_path( $ref->getFileName() ) );
                foreach ( $theme_slugs as $theme_slug ) {
                    if ( $theme_slug === '' ) {
                        continue;
                    }
                    if ( strpos( $closure_file_lower, $theme_slug ) !== false &&
                         strpos( $closure_file_lower, '/plugins/' ) !== false ) {
                        return true;
                    }
                }
            } catch ( ReflectionException $e ) {
                // silently skip
            }
        }

        return false;
    }

    private static function get_callback_filepath( $callback ) {
        try {
            if ( $callback instanceof Closure ) {
                return ( new ReflectionFunction( $callback ) )->getFileName();
            }
            if ( is_array( $callback ) && count( $callback ) === 2 ) {
                [ $class, $method ] = $callback;
                return ( new ReflectionMethod( $class, $method ) )->getFileName();
            }
            if ( is_string( $callback ) && function_exists( $callback ) ) {
                return ( new ReflectionFunction( $callback ) )->getFileName();
            }
        } catch ( ReflectionException $e ) {
            return null;
        }
        return null;
    }

    // =========================================================================
    // THEME FUNCTION + CLASS FALLBACKS
    // =========================================================================

    /**
     * Proven stubs — each was added after a real crash.
     * Do not remove without confirming the function is unreachable on WI pages.
     * Uses class_alias() for classes — safe inside a method (unlike class declarations).
     */
    /**
     * Blocksy/CT companion was filtered out of active_plugins — load stubs even if TT25 override is off.
     */
    private static function need_companion_stubs(): bool {
        // Stubs only when WI actually removed the companion from THIS request: the TT25 frontend
        // override ($is_overridden) or the classic_no_gb active_plugins filter ($disabled_plugins).
        // While Blocksy stays live (FSE / classic+GB) neither is set, so its real functions/classes win —
        // no path/REST/frontend_paths fallback that would shadow a live companion.
        return self::$is_overridden || ! empty( self::$disabled_plugins );
    }

    /**
     * ct_get_current_theme() must match real stylesheet when still on Blocksy; only TT25 when overridden.
     */
    public static function compat_ct_get_current_theme(): string {
        return self::$is_overridden ? self::$target_theme : (string) get_option( 'stylesheet' );
    }

    public static function provide_theme_function_fallbacks() {
        if ( ! self::need_companion_stubs() ) {
            return;
        }

        if ( ! function_exists( 'blocksy_get_post_options' ) ) {
            function blocksy_get_post_options( $a = null, $b = null, $c = null ) { return []; }
        }
        if ( ! function_exists( 'blocksy_default_akg' ) ) {
            function blocksy_default_akg( $a = null, $b = null, $c = null ) { return null; }
        }
        if ( ! function_exists( 'blocksy_akg' ) ) {
            function blocksy_akg( $a = null, $b = null, $c = null ) { return null; }
        }
        if ( ! function_exists( 'blocksy_get_theme_mod' ) ) {
            function blocksy_get_theme_mod( $a = null, $b = null, $c = null ) { return null; }
        }
        if ( ! function_exists( 'blocksy_output_css_vars' ) ) {
            function blocksy_output_css_vars( $a = null, $b = null, $c = null ) { return; }
        }
        if ( ! function_exists( 'blocksy_has_dynamic_css_in_frontend' ) ) {
            function blocksy_has_dynamic_css_in_frontend( $a = null, $b = null, $c = null ) { return false; }
        }
        if ( ! function_exists( 'blocksy_get_content_block_ids_for' ) ) {
            function blocksy_get_content_block_ids_for( $a = null, $b = null, $c = null ) { return []; }
        }
        if ( ! function_exists( 'blocksy_get_options' ) ) {
            function blocksy_get_options( $a = null, $b = null, $c = null ) { return []; }
        }
        if ( ! function_exists( 'blocksy_output_hero_section' ) ) {
            function blocksy_output_hero_section( $a = null, $b = null, $c = null ) { return; }
        }
        if ( ! function_exists( 'blocksy_render_hook' ) ) {
            function blocksy_render_hook( $a = null, $b = null, $c = null ) { return; }
        }
        if ( ! function_exists( 'ct_get_current_theme' ) ) {
            function ct_get_current_theme( $a = null, $b = null, $c = null ) {
                return WebinarIgnition_Theme_Manager::compat_ct_get_current_theme();
            }
        }
        if ( ! function_exists( 'blocksy_get_variables_from_file' ) ) {
            function blocksy_get_variables_from_file( $a = null, $b = null, $c = null ) { return []; }
        }
        if ( ! function_exists( 'blocksy_get_wp_parent_theme' ) ) {
            function blocksy_get_wp_parent_theme( $a = null, $b = null, $c = null ) { return wp_get_theme(); }
        }

        // Class aliases — class_alias() is a regular function call, safe inside methods
        if ( ! class_exists( 'Blocksy_Header_Builder_Render' ) ) {
            class_alias( 'WI_Stub_Class', 'Blocksy_Header_Builder_Render' );
        }
        if ( ! class_exists( 'Blocksy_Manager' ) ) {
            class_alias( 'WI_Stub_Class', 'Blocksy_Manager' );
        }
    }

    /**
     * Universal autoloader — stubs any missing Blocksy/CT class when override is active.
     * Permanently ends the whack-a-mole cycle for new Blocksy class references.
     * prepend=true: runs before Composer. Falls through for non-companion classes.
     */
    private static function register_class_autoloader() {
        spl_autoload_register( function( $class_name ) {
            if ( ! self::need_companion_stubs() ) {
                return;
            }
            if ( ! class_exists( 'WI_Stub_Class', false ) ) return;
            if ( class_exists( $class_name, false ) ) return;

            $normalized = strtolower( str_replace( [ '\\', '_' ], '', $class_name ) );
            if ( strpos( $normalized, 'blocksy' ) !== 0 && strpos( $normalized, 'ct' ) !== 0 ) {
                return;
            }

            class_alias( 'WI_Stub_Class', $class_name );
        }, true, true );
    }

    // =========================================================================
    // ADMIN NOTICES
    // =========================================================================

    public static function admin_notices() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        if ( empty( self::$disabled_plugins ) ) return;
        $screen = get_current_screen();
        if ( $screen && in_array( $screen->base, [ 'dashboard', 'plugins' ] ) ) {
            ?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <strong><?php echo esc_html__( 'WebinarIgnition Theme Override:', 'webinar-ignition' ); ?></strong>
                    <?php echo esc_html__( 'The following companion plugins were temporarily disabled to prevent conflicts on webinar pages:', 'webinar-ignition' ); ?>
                    <code><?php echo esc_html( implode( ', ', self::$disabled_plugins ) ); ?></code>
                </p>
                <p>
                    <?php echo esc_html__( 'These plugins will be active again on non-webinar pages.', 'webinar-ignition' ); ?>
                    <a href="<?php echo esc_url( function_exists( 'wi_get_admin_general_settings_url' ) ? wi_get_admin_general_settings_url() : admin_url( 'admin.php?page=webinarignition_settings&tab=general' ) ); ?>"><?php echo esc_html__( 'Configure settings', 'webinar-ignition' ); ?></a>
                </p>
            </div>
            <?php
        }
    }

    public static function get_disabled_plugins(): array {
        return self::$disabled_plugins;
    }

    public static function is_plugin_disabled( $plugin_file ): bool {
        return in_array( $plugin_file, self::$disabled_plugins );
    }

    // =========================================================================
    // FRONTEND DETECTION
    // =========================================================================

    public static function early_frontend_detection() {
        if ( self::$is_overridden ) return;
        if ( is_admin() ) return;
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) return;
        // A088: only classic_no_gb may apply the TT25 frontend swap; FSE + classic+GB stay theme-native.
        if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'classic_no_gb' !== wi_theme_can_render_gb_content() ) {
            return;
        }
        if ( self::active_theme_is_fse() ) return;

        $uri            = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $current_path   = rtrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
        $cached_paths   = get_option( 'webinarignition_frontend_paths', [] );
        $page_id        = self::resolve_wi_frontend_page_id_from_request();
        $path_in_cache  = ! empty( $cached_paths ) && in_array( $current_path, $cached_paths, true );
        $is_webinar_url = $path_in_cache || self::is_webinar_page_by_url( $current_path ) || $page_id > 0;

        if ( ! $is_webinar_url ) {
            return;
        }

        // gb_sc_custom / layout-builder pages: admin owns the layout + active theme must win.
        // Never install the TT25 stylesheet/template override for those URLs — WI only provides the shortcode.
        if ( $page_id > 0 && self::page_opts_out_of_theme_override( $page_id ) ) {
            if ( ! $path_in_cache ) {
                add_action( 'init', [ self::class, 'force_rebuild_paths_cache' ] );
            }
            return;
        }

        self::apply_override_filters();
        if ( ! $path_in_cache ) {
            add_action( 'init', [ self::class, 'force_rebuild_paths_cache' ] );
        }
    }

    /**
     * True when the admin owns the layout for this page — WI must not override stylesheet/template.
     *
     * Applies to:
     *  - _wi_page_mode = gb_sc_custom (explicitly opted out of WI rendering)
     *  - Pages built with a layout builder (Thrive Architect, OptimizePress, Elementor, Divi, Beaver, Bricks)
     *
     * @param int $page_id Page post ID.
     * @return bool
     */
    private static function page_opts_out_of_theme_override( int $page_id ): bool {
        if ( $page_id <= 0 ) {
            return false;
        }
        $mode = metadata_exists( 'post', $page_id, '_wi_page_mode' )
            ? (string) get_post_meta( $page_id, '_wi_page_mode', true )
            : '';
        $builder_owned = function_exists( 'webinarignition_post_built_with_layout_builder' )
            && webinarignition_post_built_with_layout_builder( $page_id );
        if ( 'gb_sc_custom' === $mode ) {
            return true;
        }
        if ( $builder_owned ) {
            return true;
        }
        return false;
    }

    private static function is_webinar_page_by_url( $path ): bool {
        return self::get_wi_page_id_for_path( $path ) !== 0;
    }

    /**
     * WI funnel page ID from ?page_id= / ?p= / ?preview_id= when the request path is empty or not
     * in the paths cache (plain permalinks, bookmarks, "Open in new tab" from wp-admin).
     *
     * @return int
     */
    private static function get_wi_page_id_from_public_query_vars(): int {
        foreach ( [ 'page_id', 'p', 'preview_id' ] as $key ) {
            if ( isset( $_GET[ $key ] ) ) {
                $id = absint( wp_unslash( $_GET[ $key ] ) );
                if ( $id > 0 && self::is_wi_managed_including_revision_parent( $id ) ) {
                    return $id;
                }
            }
        }
        return 0;
    }

    /**
     * Pretty-URL path or public query vars — same resolution scope as template injection (resolve_wi_post_id_for_template_context).
     *
     * @return int
     */
    private static function resolve_wi_frontend_page_id_from_request(): int {
        $uri          = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        $current_path = rtrim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
        $from_path    = self::get_wi_page_id_for_path( $current_path );
        if ( $from_path > 0 ) {
            return $from_path;
        }
        return self::get_wi_page_id_from_public_query_vars();
    }

    // =========================================================================
    // WI PAGE DETECTION — single source of truth
    // =========================================================================

    /**
     * Returns true for ANY WI-managed page.
     *
     * Primary flag:    'webinarignition_page'        — set by WI on all its created pages
     *                                                  (registration, thank-you, room, etc.)
     * SC flag:         'webinarignition_has_sc_page'  — set by our scanner on user-built
     *                                                  pages containing [wi_webinar_block]
     * Backward compat: old meta keys from before the universal flag was introduced.
     *
     * To support a new WI page type: ensure WI sets 'webinarignition_page' on it.
     * No code change needed here.
     */
    private static function is_wi_managed_page( $post_id ): bool {
        if ( ! $post_id ) return false;
        if ( get_post_meta( $post_id, 'webinarignition_page',        true ) ) return true;
        if ( get_post_meta( $post_id, 'webinarignition_has_sc_page', true ) ) return true;
        // Backward compatibility
        if ( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) return true;
        if ( get_post_meta( $post_id, 'webinarignition_webinar_id',  true ) ) return true;
        if ( get_post_meta( $post_id, 'webinarignition_thank_you_page', true ) ) return true;
        return false;
    }

    /**
     * True when _wp_page_template meta references WI's own "Webinar Registration" template,
     * in any of its historical shapes (theme-prefixed, legacy unprefixed, classic PHP file).
     * Used to decide whether gb_sc_custom pages should receive WI template injection or stay
     * on their theme template (native rendering).
     *
     * @param string $page_template _wp_page_template meta value.
     * @return bool
     */
    private static function is_wi_registration_template_slug( $page_template ): bool {
        if ( ! is_string( $page_template ) || '' === $page_template ) {
            return false;
        }
        // Theme-prefixed form, e.g. "twentytwentyfive//page-webinar-registration".
        if ( false !== strpos( $page_template, '//page-webinar-registration' ) ) {
            return true;
        }
        // Legacy unprefixed forms.
        if ( 'page-webinar-registration' === $page_template ) {
            return true;
        }
        if ( 'templates/page-webinar-registration.html' === $page_template ) {
            return true;
        }
        if ( 'page-webinar-registration.php' === $page_template ) {
            return true;
        }
        return false;
    }

    /**
     * Preview and autosave revisions do not copy WI post meta — treat parent as WI when applicable.
     */
    private static function is_wi_managed_including_revision_parent( int $post_id ): bool {
        if ( $post_id <= 0 ) {
            return false;
        }
        if ( self::is_wi_managed_page( $post_id ) ) {
            return true;
        }
        $post = get_post( $post_id );
        if ( $post && $post->post_type === 'revision' && $post->post_parent ) {
            return self::is_wi_managed_page( (int) $post->post_parent );
        }
        return false;
    }

    /**
     * Resolves a WI page ID for block-template injection (editor, REST, preview).
     */
    private static function resolve_wi_post_id_for_template_context(): int {
        foreach ( [ 'post', 'p', 'page_id', 'preview_id' ] as $key ) {
            if ( isset( $_GET[ $key ] ) ) {
                $id = (int) $_GET[ $key ];
                if ( $id && self::is_wi_managed_including_revision_parent( $id ) ) {
                    return $id;
                }
            }
        }

        if ( isset( $_POST['post_ID'] ) ) {
            $id = (int) $_POST['post_ID'];
            if ( $id && self::is_wi_managed_page( $id ) ) {
                return $id;
            }
        }

        if ( function_exists( 'is_preview' ) && is_preview() ) {
            $qid = (int) get_queried_object_id();
            if ( $qid && self::is_wi_managed_including_revision_parent( $qid ) ) {
                return $qid;
            }
        }

        if ( isset( $_GET['preview'] ) && (string) $_GET['preview'] !== '' ) {
            $path = rtrim( wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
            $pid  = self::get_wi_page_id_for_path( $path );
            if ( $pid ) {
                return $pid;
            }
        }

        $allow_referer = is_admin()
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( isset( $_GET['preview'] ) && (string) $_GET['preview'] !== '' )
            || ( function_exists( 'is_preview' ) && is_preview() );

        if ( $allow_referer && isset( $_SERVER['HTTP_REFERER'] ) ) {
            parse_str( (string) wp_parse_url( $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $rq );
            if ( ! empty( $rq['post'] ) ) {
                $rid = (int) $rq['post'];
                if ( $rid && self::is_wi_managed_page( $rid ) ) {
                    return $rid;
                }
            }
        }

        // Block-theme frontend: no preview params — use main query so get_block_templates can inject page-webinar-registration.
        if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
                global $wp_query;
                if ( $wp_query instanceof \WP_Query && $wp_query->is_singular( 'page' ) ) {
                    $qid = (int) $wp_query->get_queried_object_id();
                    if ( $qid && self::is_wi_managed_including_revision_parent( $qid ) ) {
                        return $qid;
                    }
                }
            }
        }

        return 0;
    }

    // =========================================================================
    // CACHE MANAGEMENT
    // =========================================================================

    public static function force_rebuild_paths_cache() {
        delete_option( 'webinarignition_paths_cache_built_v1' );
        self::build_frontend_paths_cache();
    }

    /**
     * The path this post occupies in the frontend cache.
     *
     * get_permalink() has no pretty path once a page leaves 'publish' — it returns ?page_id=N —
     * so removing an unpublished page by its current permalink silently removes nothing. The slug
     * it was published under survives in post_name, and get_page_uri() still resolves it.
     */
    private static function frontend_path_for_post( $post_id ) {
        $path = rtrim( (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH ), '/' );
        if ( '' !== $path ) {
            return $path;
        }
        $uri = (string) get_page_uri( $post_id );
        return '' === $uri ? '' : '/' . trim( $uri, '/' );
    }

    public static function update_webinar_paths_cache( $post_id ) {
        if ( wp_is_post_revision( $post_id ) ) return;

        $paths = get_option( 'webinarignition_frontend_paths', [] );
        $path  = self::frontend_path_for_post( $post_id );

        if ( '' === $path ) return;

        // 'publish' mirrors build_frontend_paths_cache(). Without it a WI page that goes back to
        // draft stays listed, and visitors hitting that now-404 URL still get the theme override.
        if ( self::is_wi_managed_page( $post_id ) && 'publish' === get_post_status( $post_id ) ) {
            if ( ! in_array( $path, $paths, true ) ) {
                $paths[] = $path;
                update_option( 'webinarignition_frontend_paths', $paths );
            }
        } elseif ( in_array( $path, $paths, true ) ) {
            $paths = array_filter( $paths, fn( $p ) => $p !== $path );
            update_option( 'webinarignition_frontend_paths', array_values( $paths ) );
        }
    }

    public static function purge_webinar_paths_cache( $post_id ) {
        $paths = get_option( 'webinarignition_frontend_paths', [] );
        $path  = self::frontend_path_for_post( $post_id );
        if ( '' === $path || ! in_array( $path, $paths, true ) ) {
            return;
        }
        $paths = array_filter( $paths, fn( $p ) => $p !== $path );
        update_option( 'webinarignition_frontend_paths', array_values( $paths ) );
    }

    public static function build_frontend_paths_cache() {
        // Self-heal: rebuild if option is missing (e.g. after a cache-plugin flush)
        $paths_exist = get_option( 'webinarignition_frontend_paths', null );
        if ( $paths_exist !== null && get_option( 'webinarignition_paths_cache_built_v1' ) ) return;

        global $wpdb;
        /*
         * One posts↔postmeta join with OR on keys — avoids WP_Query OR-EXISTS (4× postmeta JOIN)
         * which trips max_statement_time on large dummy_postmeta tables (#A128).
         */
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT p.ID
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
			WHERE p.post_type = 'page'
			AND p.post_status = 'publish'
			AND (
				pm.meta_key IN ( %s, %s, %s )
				OR ( pm.meta_key = %s AND pm.meta_value = %s )
			)",
                'webinarignition_page',
                'webinarignitionx_webinar_id',
                'webinarignition_webinar_id',
                'webinarignition_has_sc_page',
                '1'
            )
        );

        if ( ! empty( $ids ) ) {
            _prime_post_caches( array_map( 'intval', $ids ), false, true );
        }

        $paths = [];
        foreach ( $ids as $post_id ) {
            $post_id = (int) $post_id;
            if ( $post_id > 0 ) {
                $paths[] = rtrim( wp_parse_url( get_permalink( $post_id ), PHP_URL_PATH ), '/' );
            }
        }

        update_option( 'webinarignition_frontend_paths', $paths );
        update_option( 'webinarignition_paths_cache_built_v1', true );
    }

    /**
     * All stored strings to scan for WI shortcodes (post body, Elementor JSON, Thrive, etc.).
     * Third parties can append via filter `wi_sc_markup_scan_strings`.
     *
     * @param int $post_id Post ID.
     * @return string[]
     */
    public static function collect_markup_source_strings( int $post_id ): array {
        $out   = array();
        $source_keys = array();
        $post  = get_post( $post_id );
        if ( $post && is_string( $post->post_content ) && $post->post_content !== '' ) {
            $out[] = $post->post_content;
            $source_keys[] = 'post_content';
        }
        $elementor = get_post_meta( $post_id, '_elementor_data', true );
        if ( is_string( $elementor ) && $elementor !== '' ) {
            $out[] = $elementor;
            $source_keys[] = '_elementor_data';
        }
        // Thrive Architect / Theme Builder (HTML often lives outside raw post_content).
        foreach ( array( '_tve_content', 'tve_updated_post', 'thrive_shortcode_content' ) as $meta_key ) {
            $chunk = get_post_meta( $post_id, $meta_key, true );
            if ( is_string( $chunk ) && $chunk !== '' ) {
                $out[] = $chunk;
                $source_keys[] = $meta_key;
            }
        }
        // WI's own stored Gutenberg layout snapshot: the layout truth even when a page
        // builder (Kubio/Elementor) rewrites post_content with escaped shortcode quotes.
        $wi_snapshot = get_post_meta( $post_id, '_wi_gb_layout_snapshot', true );
        if ( is_string( $wi_snapshot ) && $wi_snapshot !== '' ) {
            $out[] = $wi_snapshot;
            $source_keys[] = '_wi_gb_layout_snapshot';
        }
        $builder_meta_keys = function_exists( 'webinarignition_layout_builder_markup_meta_keys' )
            ? webinarignition_layout_builder_markup_meta_keys()
            : array( 'ct_builder_shortcodes', 'ct_builder_json', 'ct_other_template' );
        foreach ( $builder_meta_keys as $meta_key ) {
            $chunk = get_post_meta( $post_id, $meta_key, true );
            if ( is_string( $chunk ) && $chunk !== '' ) {
                $out[] = $chunk;
                $source_keys[] = $meta_key;
            } elseif ( is_array( $chunk ) || is_object( $chunk ) ) {
                $encoded = wp_json_encode( $chunk );
                if ( is_string( $encoded ) && '' !== $encoded ) {
                    $out[] = $encoded;
                    $source_keys[] = $meta_key;
                }
            }
        }
        $extra = apply_filters( 'wi_sc_markup_scan_strings', array(), $post_id );
        if ( is_array( $extra ) ) {
            foreach ( $extra as $chunk ) {
                if ( is_string( $chunk ) && $chunk !== '' ) {
                    $out[] = $chunk;
                    $source_keys[] = 'filter:wi_sc_markup_scan_strings';
                }
            }
        }
        // Page builders (Kubio, Gutenberg) keep the shortcode inside a JSON attribute and
        // re-encode its quotes as \" or \u0022 on the way in/out. Unify them so every
        // consumer matches the same way regardless of which source it scanned.
        foreach ( $out as $idx => $chunk ) {
            if ( ! is_string( $chunk ) || '' === $chunk ) {
                continue;
            }
            $normalized = preg_replace( '/\\\\+u0022/i', '"', $chunk );
            $normalized = preg_replace( '/\\\\+u0027/i', "'", $normalized );
            $normalized = preg_replace( '/\\\\+"/', '"', $normalized );
            $normalized = preg_replace( '/\\\\+\'/', "'", $normalized );
            if ( is_string( $normalized ) ) {
                $out[ $idx ] = $normalized;
            }
        }
        return $out;
    }

    /**
     * Scans page content on save for [wi_webinar_block] shortcodes.
     * Runs at priority 5 — before update_webinar_paths_cache at priority 10,
     * so is_wi_managed_page() already returns correctly when cache updates.
     */
    public static function scan_post_for_wi_shortcodes( $post_id ) {
        if ( wp_is_post_revision( $post_id ) ) return;
        if ( wp_is_post_autosave( $post_id ) ) return;

        $post = get_post( $post_id );
        if ( ! $post || ! in_array( $post->post_status, [ 'publish', 'draft', 'future' ], true ) ) return;

        $has = false;
        foreach ( self::collect_markup_source_strings( (int) $post_id ) as $blob ) {
            if ( self::post_string_contains_wi_markup( $blob ) ) {
                $has = true;
                break;
            }
        }
        if ( $has ) {
            update_post_meta( $post_id, 'webinarignition_has_sc_page', '1' );
        } else {
            delete_post_meta( $post_id, 'webinarignition_has_sc_page' );
        }

        // Fallback-without-SC admin notice uses a 24h transient; rebuild after any page save
        // so adding/removing [wi_webinar_block] / [wi_grid] clears the warning immediately.
        if ( $post->post_type === 'page' ) {
            delete_transient( 'wi_fallback_pages_no_sc' );
        }
    }

    /**
     * Detects WI shortcodes or builder markup that references WI tags.
     */
    private static function post_string_contains_wi_markup( string $content ): bool {
        if ( $content === '' ) {
            return false;
        }
        // Allow optional whitespace after "[" (Classic / pasted HTML).
        if ( 1 === preg_match( '/\[\s*wi_webinar_block\b/i', $content ) ) {
            return true;
        }
        if ( 1 === preg_match( '/\[\s*wi_grid\b/i', $content ) ) {
            return true;
        }
        return false !== stripos( $content, 'wi_webinar_block' )
            || false !== stripos( $content, 'wi_grid' );
    }

    /**
     * True when post_content or Elementor JSON embeds WI shortcodes/blocks.
     */
    public static function post_has_wi_shortcode_markup( int $post_id ): bool {
        if ( $post_id <= 0 ) {
            return false;
        }
        if ( ! get_post( $post_id ) ) {
            return false;
        }
        foreach ( self::collect_markup_source_strings( $post_id ) as $blob ) {
            if ( self::post_string_contains_wi_markup( $blob ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when stored markup (post body, Elementor JSON, Thrive meta, etc.) embeds [wi_grid].
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function post_includes_wi_grid_shortcode( int $post_id ): bool {
        if ( $post_id <= 0 || ! get_post( $post_id ) ) {
            return false;
        }
        foreach ( self::collect_markup_source_strings( $post_id ) as $blob ) {
            if ( ! is_string( $blob ) || $blob === '' ) {
                continue;
            }
            if ( 1 === preg_match( '/\[\s*wi_grid\b/i', $blob ) ) {
                return true;
            }
            if ( 1 === preg_match( '/\[[^\]]*\bwi_grid\b/i', $blob ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * One-time backfill: scans all published pages for [wi_webinar_block].
     * Runs on init — guarded by option flag. Safe to re-run after flag reset.
     */
    public static function backfill_sc_page_flags() {
        if ( get_option( 'webinarignition_sc_flags_backfilled_v1' ) ) return;

        $pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ] );

        if ( ! empty( $pages ) ) {
            _prime_post_caches( array_map( 'intval', $pages ), false, true );
        }

        foreach ( $pages as $post_id ) {
            $post = get_post( $post_id );
            if ( ! $post ) {
                continue;
            }
            $has = false;
            foreach ( self::collect_markup_source_strings( (int) $post_id ) as $blob ) {
                if ( self::post_string_contains_wi_markup( $blob ) ) {
                    $has = true;
                    break;
                }
            }
            if ( $has ) {
                update_post_meta( $post_id, 'webinarignition_has_sc_page', '1' );
            }
        }

        delete_option( 'webinarignition_paths_cache_built_v1' );
        self::build_frontend_paths_cache();
        update_option( 'webinarignition_sc_flags_backfilled_v1', true );
    }

    // =========================================================================
    // THEME OVERRIDE CORE
    // =========================================================================

    public static function override_block_editor_settings( $settings, $context ) {
        // Site already uses a block theme — editor should stay in that theme (no second setup in TT5).
        if ( self::active_theme_is_fse() ) {
            return $settings;
        }
        if ( ! self::should_override() ) {
            return $settings;
        }

        $theme = wp_get_theme( self::$target_theme );
        if ( $theme->exists() ) {
            $settings['theme'] = [
                'slug'       => self::$target_theme,
                'name'       => $theme->get( 'Name' ),
                'version'    => $theme->get( 'Version' ),
                'textdomain' => $theme->get( 'TextDomain' ),
            ];
        }

        return $settings;
    }

    public static function early_detection() {
        if ( self::should_override() ) {
            self::apply_override_filters();
        }
    }

    public static function maybe_override_theme() {
        if ( self::$is_overridden ) return;
        if ( self::should_override() ) {
            self::apply_override_filters();
        }
    }

    private static function should_override(): bool {
        if ( self::is_builder_editor_request_context() ) {
            return false;
        }
        if ( function_exists( 'webinarignition_builder_uses_disabled_theme_runtime' ) && webinarignition_builder_uses_disabled_theme_runtime() ) {
            return false;
        }
        if ( ! wp_get_theme( self::$target_theme )->exists() ) {
            return false;
        }

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';

        // Site Editor REST (is_admin() is false here): TT25 must win before theme bootstrap.
        $is_site_editor_rest = ( strpos( $request_uri, '/wp-json/' ) !== false )
            && isset( $_SERVER['HTTP_REFERER'] )
            && strpos( (string) $_SERVER['HTTP_REFERER'], 'site-editor.php' ) !== false;

        // wp-admin Site Editor document + iframe loads.
        $is_site_editor_admin = is_admin() && strpos( $request_uri, 'site-editor.php' ) !== false;

        if ( $is_site_editor_rest || $is_site_editor_admin ) {
            // Block theme / Blocksy / filter: edit in storefront theme — not TT25.
            if ( function_exists( 'webinarignition_storefront_renders_wi_funnel_in_native_theme' )
                && webinarignition_storefront_renders_wi_funnel_in_native_theme() ) {
                return false;
            }

            // Hello (etc.): theme.json/palette can make active_theme_is_fse() true but core Site Editor still blocks — force TT25.
            return true;
        }

        // FSE-capable storefront: native block editor / templates — no TT25 override.
        if ( self::active_theme_is_fse() ) {
            return false;
        }

        // Block Editor (admin post editor for WI pages).
        if ( is_admin() ) {
            $post_id = null;
            if ( isset( $_GET['post'] ) ) {
                $post_id = intval( $_GET['post'] );
            } elseif ( isset( $_POST['post_ID'] ) ) {
                $post_id = intval( $_POST['post_ID'] );
            }
            if ( $post_id && function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' )
                && ! wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
                return false;
            }
            if ( $post_id && self::is_wi_managed_page( $post_id ) ) {
                return true;
            }
        }

        // REST: WI-managed page from block editor referer (not Site Editor — handled above).
        if ( strpos( $request_uri, '/wp-json/' ) !== false && isset( $_SERVER['HTTP_REFERER'] ) ) {
            parse_str( (string) wp_parse_url( $_SERVER['HTTP_REFERER'], PHP_URL_QUERY ), $referer_query );
            if ( isset( $referer_query['post'] ) ) {
                $post_id = intval( $referer_query['post'] );
                if ( $post_id && function_exists( 'wi_should_enforce_tt25_in_block_editor_for_post_id' )
                    && ! wi_should_enforce_tt25_in_block_editor_for_post_id( $post_id ) ) {
                    return false;
                }
                if ( $post_id && self::is_wi_managed_page( $post_id ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function apply_override_filters() {
        if ( self::$is_overridden ) return;

        self::$original_stylesheet = get_option( 'stylesheet' );
        $target = self::$target_theme;

        add_filter( 'stylesheet',            function() use ( $target ) { return $target; }, 999 );
        add_filter( 'template',              function() use ( $target ) { return $target; }, 999 );
        add_filter( 'pre_option_stylesheet', function() use ( $target ) { return $target; }, 999 );
        add_filter( 'pre_option_template',   function() use ( $target ) { return $target; }, 999 );

        add_action( 'after_setup_theme', function() {
            add_theme_support( 'block-templates' );
            add_theme_support( 'block-template-parts' );
        }, 999 );

        add_action( 'after_setup_theme', [ self::class, 'remove_all_companion_hooks_globally' ], -1000 );
        add_action( 'init',              [ self::class, 'remove_all_companion_hooks_globally' ], -1000 );
        add_action( 'wp',                [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );
        add_action( 'wp_head',           [ self::class, 'remove_all_companion_hooks_globally' ], -9999 );
        add_action( 'wp_enqueue_scripts',[ self::class, 'remove_all_companion_hooks_globally' ], -9999 );

        self::$is_overridden = true;
    }

    // =========================================================================
    // TEMPLATE MANAGEMENT
    // =========================================================================

    public static function ensure_template_in_db() {
        if ( ! current_user_can( 'edit_theme_options' ) ) return;
        // Only run on WI admin screens. No reason to touch wp_template DB rows when the admin
        // opens Plugins, Pages, Thrive Architect, Elementor etc.
        if ( function_exists( 'webinarignition_admin_should_stand_down' )
            && webinarignition_admin_should_stand_down() ) {
            return;
        }

        // Use active theme for FSE (Blocksy, Kadence, etc.), TT25 for classic themes
        $theme     = self::active_theme_is_fse() ? get_option( 'stylesheet' ) : self::$target_theme;
        $slug      = 'page-webinar-registration';
        $cache_key = 'webinarignition_template_created_' . $theme; // per-theme flag

        if ( ! wp_get_theme( $theme )->exists() ) return;

        // After first successful template sync, skip DB scans on every wp-admin load (#A127).
        if ( get_option( $cache_key ) ) {
            return;
        }

        self::consolidate_wi_templates_in_db( $theme, $slug );

        $existing = get_posts( [
            'post_type'      => 'wp_template',
            'post_status'    => 'publish',
            'name'           => $slug,
            'tax_query'      => [ [ 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme ] ],
            'posts_per_page' => 1,
        ] );

        if ( empty( $existing ) ) {
            $content = function_exists( 'webinarignition_get_block_page_webinar_registration_markup' )
                ? webinarignition_get_block_page_webinar_registration_markup()
                : '<!-- wp:post-content /-->';

            $post_id = wp_insert_post( [
                'post_type'    => 'wp_template',
                'post_status'  => 'publish',
                'post_name'    => $slug,
                'post_title'   => 'Landing Page & Webinar',
                'post_content' => $content,
                'meta_input'   => [ 'wp_theme' => $theme ],
            ] );

            if ( $post_id && ! is_wp_error( $post_id ) ) {
                wp_set_object_terms( $post_id, $theme, 'wp_theme' );
                update_option( $cache_key, true );
            }
        } else {
            update_option( $cache_key, true );
        }
    }

    /**
     * Rename any "Webinar Registration" / legacy "WebinarIgnition" templates to "Landing Page & Webinar" and remove duplicates (keep newest).
     * Both registration and thank-you pages share the single page-webinar-registration template.
     */
    private static function consolidate_wi_templates_in_db( string $theme, string $slug ): void {
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            return;
        }

        $all = get_posts( [
            'post_type'      => 'wp_template',
            'post_status'    => 'publish',
            'name'           => $slug,
            'tax_query'      => [ [ 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme ] ],
            'posts_per_page' => -1,
            'orderby'        => 'ID',
            'order'          => 'DESC',
        ] );

        if ( empty( $all ) ) {
            return;
        }

        // Keep the newest (highest ID), rename it, delete the rest.
        $keep = $all[0];
        if ( $keep->post_title !== 'Landing Page & Webinar' ) {
            wp_update_post( [
                'ID'         => $keep->ID,
                'post_title' => 'Landing Page & Webinar',
            ] );
        }

        foreach ( array_slice( $all, 1 ) as $dup ) {
            wp_delete_post( $dup->ID, true );
        }
    }

    // =========================================================================
    // WI CONTENT DETECTION (frontend)
    // =========================================================================

    /**
     * Thrive Architect lightbox preview: URL is often /?tcb_lightbox={post_name}&preview=true while the main query is still the blog index.
     *
     * @return int Lightbox post ID or 0.
     */
    private static function resolve_thrive_lightbox_post_id_from_request(): int {
        if ( is_admin() || ! isset( $_GET['tcb_lightbox'] ) ) {
            return 0;
        }
        $raw = wp_unslash( $_GET['tcb_lightbox'] );
        if ( ! is_string( $raw ) || $raw === '' ) {
            return 0;
        }
        $slug = sanitize_title( $raw );
        if ( $slug === '' ) {
            return 0;
        }
        if ( ! post_type_exists( 'tcb_lightbox' ) ) {
            return 0;
        }
        $found = get_posts(
            array(
                'name'             => $slug,
                'post_type'        => 'tcb_lightbox',
                'post_status'      => 'any',
                'numberposts'      => 1,
                'suppress_filters' => true,
                'fields'           => 'ids',
            )
        );
        if ( ! empty( $found[0] ) && (int) $found[0] > 0 ) {
            return (int) $found[0];
        }
        return 0;
    }

    /**
     * gb_sc_custom meta OR Thrive lightbox/symbol that embeds WI shortcodes (same asset stack as SC-custom pages).
     *
     * @param int $post_id Post ID (after wi_resolve_page_id_for_wi_page_mode_meta when applicable).
     */
    public static function post_should_use_minimal_sc_form_assets( int $post_id ): bool {
        if ( $post_id <= 0 ) {
            return false;
        }
        if ( 'gb_sc_custom' === get_post_meta( $post_id, '_wi_page_mode', true ) ) {
            return true;
        }
        $pt = get_post_type( $post_id );
        if ( ! is_string( $pt ) || $pt === '' ) {
            return false;
        }
        if ( in_array( $pt, array( 'tcb_lightbox', 'tcb_symbol' ), true ) && self::post_has_wi_shortcode_markup( $post_id ) ) {
            return true;
        }
        return false;
    }

    /**
     * Resolved post ID for the main front request. wp_enqueue_scripts can run before queried object is set on some stacks.
     */
    public static function resolve_frontend_context_post_id(): int {
        $wi_panel_preview_post_id = (int) apply_filters( 'wi_builder_panel_preview_context_post_id', 0 );
        if ( $wi_panel_preview_post_id > 0 ) {
            return $wi_panel_preview_post_id;
        }
        // Thrive lightbox preview: must win before get_queried_object_id() (often the blog front page).
        $lb_id = self::resolve_thrive_lightbox_post_id_from_request();
        if ( $lb_id > 0 ) {
            return $lb_id;
        }

        $post_id = (int) get_queried_object_id();
        if ( $post_id > 0 ) {
            return $post_id;
        }
        if ( function_exists( 'is_singular' ) && is_singular() ) {
            $p = get_post();
            if ( $p instanceof WP_Post ) {
                return (int) $p->ID;
            }
        }
        // wp_enqueue_scripts can run before the main query sets the queried object; page preview uses page_id/p.
        if ( ! is_admin() && isset( $_GET['preview'] ) ) {
            if ( isset( $_GET['page_id'] ) ) {
                $pid = absint( wp_unslash( $_GET['page_id'] ) );
                if ( $pid > 0 && 'page' === get_post_type( $pid ) ) {
                    return $pid;
                }
            }
            if ( isset( $_GET['p'] ) ) {
                $pid = absint( wp_unslash( $_GET['p'] ) );
                if ( $pid > 0 ) {
                    return $pid;
                }
            }
        }
        // Thrive Architect front canvas when the main query has not resolved yet.
        if ( ! is_admin() && isset( $_GET['tve'] ) ) {
            foreach ( array( 'post_id', 'page_id', 'p' ) as $k ) {
                if ( isset( $_GET[ $k ] ) ) {
                    $pid = absint( wp_unslash( $_GET[ $k ] ) );
                    if ( $pid > 0 ) {
                        return $pid;
                    }
                }
            }
        }
        return 0;
    }

    public static function current_page_has_wi_content(): bool {
        $post_id = self::resolve_frontend_context_post_id();
        if ( ! $post_id ) {
            return false;
        }
        return self::is_wi_managed_including_revision_parent( $post_id );
    }

    /**
     * Returns true when the current page embeds a WI shortcode ([wi_grid] or [wi_webinar_block])
     * in post content. Used to trigger the FSE colour bridge on regular pages that embed
     * WI shortcodes without being WI-managed registration pages.
     */
    private static function current_page_has_wi_shortcode(): bool {
        $post_id = self::resolve_frontend_context_post_id();
        if ( $post_id > 0 && self::post_has_wi_shortcode_markup( $post_id ) ) {
            return true;
        }
        global $post;
        if ( $post instanceof WP_Post ) {
            return self::post_has_wi_shortcode_markup( (int) $post->ID );
        }
        return false;
    }

    /**
     * Block markup may store WI tags without parseable shortcodes; still need the FSE colour bridge.
     */
    private static function current_page_raw_content_has_wi_embed(): bool {
        $post_id = self::resolve_frontend_context_post_id();
        if ( $post_id > 0 && self::post_has_wi_shortcode_markup( $post_id ) ) {
            return true;
        }
        global $post;
        if ( $post instanceof WP_Post && $post->ID > 0 ) {
            return self::post_has_wi_shortcode_markup( (int) $post->ID );
        }

        return false;
    }

    /**
     * Live / replay watch URLs (e.g. ?live&webinar&watch_type=live) often use the webinar permalink
     * without block markup; still need the FSE palette bridge on #webinarignition for .wi-fse-primary-cta.
     */
    private static function current_page_is_wi_webinar_watch_context(): bool {
        // Clean room URLs (?wi_id=..&wi_state=live|replay&lid=..) carry neither ?webinar nor ?live.
        $wi_state    = isset( $_GET['wi_state'] ) ? sanitize_key( wp_unslash( (string) $_GET['wi_state'] ) ) : '';
        $clean_watch = in_array( $wi_state, array( 'live', 'replay' ), true );
        if ( ! $clean_watch ) {
            if ( ! isset( $_GET['webinar'] ) ) {
                return false;
            }
            if ( ! isset( $_GET['live'] ) && ! isset( $_GET['replay'] ) && empty( $_GET['watch_type'] ) ) {
                return false;
            }
        }
        $post_id = self::resolve_frontend_context_post_id();

        return $post_id > 0 || (bool) get_query_var( 'webinar_id' );
    }

    /**
     * Last-chance removal of TT5-era landing styles on FSE + WI pages.
     */
    public static function dequeue_legacy_wi_landing_styles_for_fse() {
        if ( is_admin() ) {
            return;
        }
        if ( ! self::active_theme_is_fse() ) {
            return;
        }
        if ( ! function_exists( 'webinarignition_wi_page_use_native_theme_assets' ) || ! webinarignition_wi_page_use_native_theme_assets() ) {
            return;
        }
        // Keep wi-scoped-styles: on FSE it carries inject_active_fse_theme_color_bridge() (palette →
        // --wp--preset--color--primary / --wi-fse-accent). Dequeuing it made .wi-fse-primary-cta fall back to #6bba40.
        $handles = [
            'webinarignition_bootstrap',
            'webinarignition_foundation',
            'webinarignition_main',
            'webinarignition_main_template',
            'webinarignition_ss',
            'webinarignition_cp',
            'webinarignition_cpres_ty',
        ];
        foreach ( $handles as $handle ) {
            wp_dequeue_style( $handle );
        }
    }

    /**
     * Oxygen/Breakdance-style disabled-theme runtimes can wrap WI pages in a fixed-width
     * themeless canvas. Keep the fallback responsive only on WI frontend requests.
     */
    public static function enqueue_disabled_theme_runtime_responsive_fallback() {
        if ( is_admin() ) {
            return;
        }
        $post_id = self::resolve_frontend_context_post_id();
        if ( $post_id <= 0 || ! self::is_wi_managed_page( $post_id ) ) {
            return;
        }
        $css = '@media (max-width: 781px){
body.wp-theme-oxygen-zero{overflow-x:hidden!important}
body.wp-theme-oxygen-zero .bde-themeless-template-content-area{width:100%!important;max-width:100vw!important;min-width:0!important;overflow-x:hidden!important}
body.wp-theme-oxygen-zero .wp-block-group.alignwide,body.wp-theme-oxygen-zero .wp-block-group.alignfull,body.wp-theme-oxygen-zero .wp-block-columns.alignwide,body.wp-theme-oxygen-zero .wp-block-columns.alignfull{width:100%!important;max-width:100%!important;min-width:0!important;margin-left:0!important;margin-right:0!important;left:auto!important;right:auto!important;box-sizing:border-box!important}
body.wp-theme-oxygen-zero .wp-block-columns{flex-wrap:wrap!important}
body.wp-theme-oxygen-zero .wp-block-column{flex-basis:100%!important;max-width:100%!important;min-width:0!important}
body.wp-theme-oxygen-zero img,body.wp-theme-oxygen-zero iframe,body.wp-theme-oxygen-zero video{max-width:100%!important;height:auto}
}';
        wp_register_style( 'wi-disabled-theme-runtime-fallback', false, array(), WEBINARIGNITION_VERSION );
        wp_enqueue_style( 'wi-disabled-theme-runtime-fallback' );
        wp_add_inline_style( 'wi-disabled-theme-runtime-fallback', $css );
    }

    // =========================================================================
    // CUSTOM SHORTCODE PAGE STYLE INJECTION
    // =========================================================================

    /**
     * Same condition as inject_scoped_styles_for_shortcode_pages() — used by registration
     * opt-in (FSE CTA classes + webinar-modern.css) on Hello + Elementor where the bridge runs.
     */
    public static function wi_request_needs_scoped_color_bridge(): bool {
        if ( self::current_page_has_wi_content()
            || self::current_page_has_wi_shortcode()
            || self::current_page_raw_content_has_wi_embed()
            || self::current_page_is_wi_webinar_watch_context() ) {
            return true;
        }
        // During shortcode render global $post may be set even before query context is finalized.
        global $post;
        if ( $post instanceof WP_Post && $post->ID > 0 ) {
            $c = (string) $post->post_content;
            if ( $c !== '' && ( strpos( $c, 'wi_webinar_block' ) !== false || strpos( $c, 'wi_grid' ) !== false ) ) {
                return true;
            }
        }

        // P94: GB registration landings (template / page mode) need the bridge for --wi-fse-cta-fill
        // headline accents even when post_content has no [wi_*] shortcode.
        $pid = self::resolve_frontend_context_post_id();
        if ( $pid > 0 ) {
            $tpl = (string) get_page_template_slug( $pid );
            if ( $tpl !== '' && (
                false !== strpos( $tpl, 'webinar-registration' )
                || false !== strpos( $tpl, 'page-webinar' )
            ) ) {
                return true;
            }
            $mode = (string) get_post_meta( $pid, '_wi_page_mode', true );
            if ( in_array( $mode, [ 'gutenberg', 'gb_sc_custom' ], true ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Early + slim + conditional: on gb_sc_custom pages enqueue wi_sc_form; compact FSE vars enqueue in wp_footer.
     * Idempotent; safe to rely on from inject_scoped_styles_for_shortcode_pages().
     *
     * @return bool True when this is a gb_sc_custom page (minimal pass applied or attempted).
     */
    private static function enqueue_gb_sc_custom_minimal_once(): bool {
        static $resolved = false;
        static $was_gb    = false;
        if ( $resolved ) {
            return $was_gb;
        }
        $resolved = true;
        if ( is_admin() ) {
            return false;
        }
        $post_id_for_sc = self::resolve_frontend_context_post_id();
        if ( function_exists( 'wi_resolve_page_id_for_wi_page_mode_meta' ) ) {
            $post_id_for_sc = wi_resolve_page_id_for_wi_page_mode_meta( $post_id_for_sc );
        }
        if ( $post_id_for_sc <= 0 || ! self::post_should_use_minimal_sc_form_assets( $post_id_for_sc ) ) {
            return false;
        }
        $was_gb = true;
        if ( function_exists( 'webinarignition_register_minimal_sc_form_style' ) ) {
            webinarignition_register_minimal_sc_form_style();
        }
        if ( wp_style_is( 'wi_sc_form', 'registered' ) && ! wp_style_is( 'wi_sc_form', 'enqueued' ) ) {
            wp_enqueue_style( 'wi_sc_form' );
        }
        self::$gb_sc_compact_footer_needed = true;
        return true;
    }

    /**
     * Mark gb_sc_custom so compact FSE vars are enqueued in wp_footer (avoids KSES stripping style from shortcode output).
     */
    public static function mark_gb_sc_custom_needs_footer_compact(): void {
        self::$gb_sc_compact_footer_needed = true;
    }

    /**
     * Print compact colour variables once via wp_enqueue_style + inline (footer), not inside post content.
     */
    public static function enqueue_gb_sc_custom_compact_in_footer(): void {
        if ( is_admin() || ! self::$gb_sc_compact_footer_needed ) {
            return;
        }
        static $done = false;
        if ( $done ) {
            return;
        }
        // Include registration landing body so --wi-fse-* and headline accents apply outside .wi-sc-form-wrap.
        // P97: include .wi-sc-hosted so Elementor/builder hosts inherit surface/text vars (flat form-wrap stays transparent on purpose).
        $compact_css = self::get_compact_color_vars_css( '.wi-sc-hosted,.wi-sc-form-wrap,.wi_grid_container,.wi-ty-countdown-host,body.wi-wb-registration-landing,body.wi-ty-gb-page,body.page-thankyou_cp' );
        if ( $compact_css === '' ) {
            return;
        }
        $compact_css .= self::get_registration_headline_accent_css();
        $done = true;
        wp_register_style( 'wi-gb-sc-compact-footer', false, [], WEBINARIGNITION_VERSION );
        wp_enqueue_style( 'wi-gb-sc-compact-footer' );
        wp_add_inline_style( 'wi-gb-sc-compact-footer', $compact_css );
    }

    /**
     * P94: section titles on GB registration landings use button fill (not body text).
     */
    private static function get_registration_headline_accent_css(): string {
        return "body.wi-wb-registration-landing p.wi-font-bold.has-xx-large-font-size,"
            . "body.wi-wb-registration-landing p.wi-font-bold.has-x-large-font-size,"
            . "body.wi-wb-registration-landing h1.wi-sm-font-20,"
            . "body.wi-wb-registration-landing .entry-content :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-xx-large-font-size,"
            . "body.wi-wb-registration-landing .entry-content :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-x-large-font-size,"
            . "body.wi-wb-registration-landing .wp-block-post-content :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-xx-large-font-size,"
            . "body.wi-wb-registration-landing .wp-block-post-content :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-x-large-font-size,"
            . "body.wi-wb-registration-landing main :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-xx-large-font-size,"
            . "body.wi-wb-registration-landing main :where(p,h1,h2,h3,h4,.wp-block-heading).wi-font-bold.has-x-large-font-size,"
            . "body.wi-wb-registration-landing .entry-content h1.wi-sm-font-20,"
            . "body.wi-wb-registration-landing main h1.wi-sm-font-20{"
            . "color:var(--wi-fse-headline-accent,var(--wi-fse-cta-fill,var(--wp--preset--color--primary,#e64f1d)))!important;"
            . "-webkit-text-fill-color:var(--wi-fse-headline-accent,var(--wi-fse-cta-fill,var(--wp--preset--color--primary,#e64f1d)))!important;"
            . "}";
    }

    /**
     * Injects scoped TT25 Site Editor styles on custom shortcode pages.
     * Only fires when override is NOT active (i.e. FSE theme is active).
     * Reads TT25 Global Styles directly from DB — does not use active theme data.
     * All WI styles in TT25 Site Editor > Additional CSS must be scoped under
     * .wi-registration-wrapper for this to work correctly.
     */
    public static function inject_scoped_styles_for_shortcode_pages() {
        // Do not bail on self::$is_overridden: that flag is also set on WI funnel URLs to strip companion
        // plugins while the front theme may still be classic (Hello + Elementor). Those pages still need
        // the TT25 / FSE colour bridge for shortcodes and grid.

        // gb_sc_custom: Thrive/OP3 often omit [wi_webinar_block] from post_content — never gate on shortcode heuristics.
        if ( self::enqueue_gb_sc_custom_minimal_once() ) {
            return;
        }

        // Fire for WI-managed pages, shortcode embeds, or live/replay watch URLs (permalink may lack blocks).
        $wi_needs_scoped_styles = self::wi_request_needs_scoped_color_bridge();
        if ( ! $wi_needs_scoped_styles ) {
            return;
        }

        // True block themes: map the active theme palette (Blocksy, TT25-as-default, …).
        // Hybrid themes with theme.json but no block templates (e.g. Hello Elementor): their
        // global palette often does not match where WI registration colours are edited (TT25
        // Site Editor) — use the merged TT25 bridge like other classic themes.
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && self::active_theme_is_fse() ) {
            self::inject_active_fse_theme_color_bridge();
            return;
        }

        if ( self::active_theme_is_fse() && 'twentytwentyfive' === get_option( 'stylesheet' ) ) {
            self::inject_active_fse_theme_color_bridge();
            return;
        }

        if ( self::current_page_is_wi_webinar_watch_context()
            && ! self::current_page_has_wi_content()
            && ! self::current_page_has_wi_shortcode()
            && ! self::current_page_raw_content_has_wi_embed() ) {
            return;
        }

        // Classic theme (Hello, etc.): merged TT25 theme.json + Site Editor user styles → same
        // scoped variable bridge as FSE-active sites, plus optional Additional CSS scoped to .wi-registration-wrapper.
        $bridge_css = self::get_classic_tt25_color_bridge_css_cached();

        $extra_css = '';
        $posts     = get_posts( [
            'post_type'      => 'wp_global_styles',
            'post_status'    => 'publish',
            'name'           => 'wp-global-styles-twentytwentyfive',
            'posts_per_page' => 1,
        ] );
        if ( ! empty( $posts ) && class_exists( 'WP_Theme_JSON' ) ) {
            $raw = json_decode( $posts[0]->post_content, true );
            if ( ! empty( $raw ) ) {
                $theme_json = new WP_Theme_JSON( $raw, 'custom' );
                $sheet      = $theme_json->get_stylesheet();
                if ( is_string( $sheet ) && strpos( $sheet, '.wi-registration-wrapper' ) !== false ) {
                    $extra_css = $sheet;
                }
            }
        }

        if ( $bridge_css === '' && $extra_css === '' ) {
            return;
        }

        wp_register_style( 'wi-scoped-styles', false, [], WEBINARIGNITION_VERSION );
        wp_enqueue_style( 'wi-scoped-styles' );
        if ( $bridge_css !== '' ) {
            wp_add_inline_style( 'wi-scoped-styles', $bridge_css );
        }
        if ( $extra_css !== '' ) {
            wp_add_inline_style( 'wi-scoped-styles', $extra_css );
        }
    }

    /**
     * For FSE themes (Blocksy, TT25-as-active, Kadence, …):
     * Read the active theme's colour palette via wp_get_global_settings() and inject
     * a scoped bridge on .wi_grid_container / .wi-registration-wrapper that:
     *  1. Maps WI-specific brand vars (--wi-brand-*) to the active theme's colours.
     *  2. Overrides standard WP preset vars (--wp--preset--color--primary etc.) within
     *     those wrappers so wi-grid.css rules resolve to the active theme's palette
     *     regardless of the theme's slug conventions (e.g. Blocksy uses palette-color-*
     *     instead of primary/contrast).
     *
     * We never hard-code a theme name. wp_get_global_settings() always reflects the
     * currently active theme, so switching FSE themes updates colours automatically.
     */
    private static function fse_theme_json_color_value_to_css( $value ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = trim( $value );
        if ( $value === '' ) {
            return '';
        }
        if ( preg_match( '/^var:preset\|color\|([a-z0-9_-]+)$/i', $value, $m ) ) {
            return 'var(--wp--preset--color--' . $m[1] . ')';
        }
        if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
            return $value;
        }
        if ( strpos( $value, 'var(--' ) === 0 && substr( $value, -1 ) === ')' ) {
            return $value;
        }
        // Convert rgb(r,g,b) or rgba(r,g,b,a) to hex so resolve_token_to_hex can process it.
        if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})(?:\s*,\s*[\d.]+)?\s*\)$/i', $value, $m ) ) {
            return sprintf( '#%02x%02x%02x', (int) $m[1], (int) $m[2], (int) $m[3] );
        }

        return '';
    }

    /**
     * Resolves palette slugs that reference other presets into a hex (best effort).
     *
     * @param array<string, string> $slug_to_raw
     * @return array<string, string> slug => #hex
     */
    private static function build_resolved_hex_palette( array $slug_to_raw ): array {
        $out = [];
        foreach ( array_keys( $slug_to_raw ) as $slug ) {
            $hex = self::palette_slug_to_hex( (string) $slug, $slug_to_raw );
            if ( $hex !== '' ) {
                $out[ $slug ] = $hex;
            }
        }
        return $out;
    }

    /**
     * @param array<string, string> $slug_to_raw
     */
    private static function palette_slug_to_hex( string $slug, array $slug_to_raw, array &$chain = [] ): string {
        if ( isset( $chain[ $slug ] ) ) {
            return '';
        }
        if ( ! isset( $slug_to_raw[ $slug ] ) ) {
            return '';
        }
        $chain[ $slug ] = true;
        $v              = trim( (string) $slug_to_raw[ $slug ] );
        if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $v ) ) {
            unset( $chain[ $slug ] );
            return $v;
        }
        if ( preg_match( '/^var:preset\|color\|([a-z0-9_-]+)$/i', $v, $m ) ) {
            $inner = self::palette_slug_to_hex( $m[1], $slug_to_raw, $chain );
            unset( $chain[ $slug ] );
            return $inner;
        }
        unset( $chain[ $slug ] );
        return '';
    }

    /**
     * @param array<string, string> $slug_to_hex
     */
    private static function resolve_token_to_hex( string $token, array $slug_to_hex ): string {
        $css = self::fse_theme_json_color_value_to_css( $token );
        if ( $css === '' ) {
            return '';
        }
        if ( preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $css ) ) {
            return $css;
        }
        if ( preg_match( '/^var\(\s*--wp--preset--color--([a-z0-9_-]+)\s*\)$/i', $css, $m ) ) {
            return $slug_to_hex[ $m[1] ] ?? '';
        }
        return '';
    }

    /**
     * Calculate relative luminance of a hex colour (WCAG 2.1).
     *
     * @param string $hex Hex colour (#RGB, #RRGGBB, or #RRGGBBAA).
     * @return float Luminance value between 0 and 1.
     */
    private static function hex_to_luminance( string $hex ): float {
        $hex = ltrim( $hex, '#' );
        if ( strlen( $hex ) === 3 ) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if ( strlen( $hex ) >= 6 ) {
            $r = hexdec( substr( $hex, 0, 2 ) ) / 255;
            $g = hexdec( substr( $hex, 2, 2 ) ) / 255;
            $b = hexdec( substr( $hex, 4, 2 ) ) / 255;
        } else {
            return 0.0;
        }
        $r = ( $r <= 0.04045 ) ? $r / 12.92 : pow( ( $r + 0.055 ) / 1.055, 2.4 );
        $g = ( $g <= 0.04045 ) ? $g / 12.92 : pow( ( $g + 0.055 ) / 1.055, 2.4 );
        $b = ( $b <= 0.04045 ) ? $b / 12.92 : pow( ( $b + 0.055 ) / 1.055, 2.4 );
        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * Calculate WCAG contrast ratio between two hex colours.
     *
     * @param string $hex1 Hex colour.
     * @param string $hex2 Hex colour.
     * @return float Contrast ratio (1.0 – 21.0).
     */
    private static function contrast_ratio( string $hex1, string $hex2 ): float {
        $l1 = self::hex_to_luminance( $hex1 );
        $l2 = self::hex_to_luminance( $hex2 );
        if ( $l1 < $l2 ) {
            list( $l1, $l2 ) = [ $l2, $l1 ];
        }
        return ( $l1 + 0.05 ) / ( $l2 + 0.05 );
    }

    /**
     * Find the best contrasting palette colour for a given background.
     *
     * @param string               $bg_hex        Background hex colour.
     * @param array<string,string> $slug_to_hex   Full palette (slug => hex).
     * @param string[]             $preferred     Preferred slug order to try first.
     * @param float                $min_ratio     Minimum acceptable contrast ratio (WCAG AA = 4.5 for text).
     * @return string Best hex colour from palette (or last resort #000/#fff).
     */
    private static function best_contrasting_palette_color(
        string $bg_hex,
        array $slug_to_hex,
        array $preferred = [],
        float $min_ratio = 4.5
    ): string {
        if ( $bg_hex === '' || $slug_to_hex === [] ) {
            return '';
        }

        $best_hex   = '';
        $best_ratio = 0.0;

        // 1) Try preferred slugs first (e.g. base, contrast, foreground).
        foreach ( $preferred as $slug ) {
            if ( empty( $slug_to_hex[ $slug ] ) ) {
                continue;
            }
            $hex   = $slug_to_hex[ $slug ];
            $ratio = self::contrast_ratio( $bg_hex, $hex );
            if ( $ratio >= $min_ratio ) {
                return $hex;
            }
            if ( $ratio > $best_ratio ) {
                $best_hex   = $hex;
                $best_ratio = $ratio;
            }
        }

        // 2) Try every other palette colour.
        foreach ( $slug_to_hex as $hex ) {
            $ratio = self::contrast_ratio( $bg_hex, $hex );
            if ( $ratio >= $min_ratio ) {
                return $hex;
            }
            if ( $ratio > $best_ratio ) {
                $best_hex   = $hex;
                $best_ratio = $ratio;
            }
        }

        // 3) No palette colour hit $min_ratio; pick pure black or white (whichever contrasts better).
        if ( $best_ratio < $min_ratio ) {
            $black_ratio = self::contrast_ratio( $bg_hex, '#000000' );
            $white_ratio = self::contrast_ratio( $bg_hex, '#ffffff' );
            return ( $white_ratio >= $black_ratio ) ? '#ffffff' : '#000000';
        }

        return $best_hex;
    }

    /**
     * P94: apply the neutral (body-text) contrast floor and report any low-contrast override.
     *
     * Explicit Site Editor "Text" is honoured down to AA-large (3.0); a derived/empty neutral is
     * repaired at full AA (4.5). Shared by the full bridge (compose) and the compact/compute paths
     * so every render picks the SAME repaired colour from one palette.
     *
     * @param array<string, string> $slug_to_hex
     * @return array{0:string,1:?array<string,mixed>}  [ used_hex, diagnostics|null ].
     */
    private static function resolve_neutral_with_floor(
        string $neutral_hex,
        string $surface_hex,
        array $slug_to_hex,
        bool $neutral_explicit
    ): array {
        if ( $surface_hex === '' ) {
            foreach ( [ 'base', 'background', 'white' ] as $try_slug ) {
                if ( ! empty( $slug_to_hex[ $try_slug ] ) ) {
                    $surface_hex = $slug_to_hex[ $try_slug ];
                    break;
                }
            }
        }
        if ( $surface_hex === '' ) {
            $surface_hex = '#ffffff';
        }

        $requested = $neutral_hex;
        if ( $neutral_hex === '' ) {
            $neutral_hex = self::best_contrasting_palette_color(
                $surface_hex,
                $slug_to_hex,
                [ 'foreground', 'contrast', 'secondary', 'primary' ],
                4.5
            );
        }

        $floor = $neutral_explicit ? 3.0 : 4.5;
        $diag  = null;
        if ( $surface_hex !== '' && $neutral_hex !== '' ) {
            $ratio = self::contrast_ratio( $surface_hex, $neutral_hex );
            if ( $ratio < $floor ) {
                $fixed = self::best_contrasting_palette_color(
                    $surface_hex,
                    $slug_to_hex,
                    [ 'foreground', 'contrast', 'secondary', 'primary' ],
                    4.5
                );
                $used = ( $fixed !== '' ) ? $fixed : '#1d2327';
                if ( $requested !== '' && strtolower( $used ) !== strtolower( $requested ) ) {
                    $diag = [
                        'text_requested'       => $requested,
                        'text_used'            => $used,
                        'text_contrast_ratio'  => round( $ratio, 2 ),
                        'text_override_reason' => 'low_contrast',
                    ];
                }
                $neutral_hex = $used;
            }
        }
        if ( $neutral_hex === '' ) {
            $neutral_hex = '#1d2327';
        }

        return [ $neutral_hex, $diag ];
    }

    private static function min_contrast_for_surfaces( string $ink, array $surfaces ): float {
        if ( '' === $ink || ! preg_match( '/^#[0-9a-f]{3,8}$/i', $ink ) ) {
            return 0.0;
        }
        $min = null;
        foreach ( $surfaces as $surface ) {
            $surface = (string) $surface;
            if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $surface ) ) {
                continue;
            }
            $ratio = self::contrast_ratio( $ink, $surface );
            if ( null === $min || $ratio < $min ) {
                $min = $ratio;
            }
        }
        return ( null === $min ) ? 0.0 : (float) $min;
    }

    /**
     * Fehlerfarbe für Meldungen im Anmeldeformular (Tobias 2026-10-17).
     *
     * Warum: `.payment-errors` braucht eine Farbe, die auf der hellen UND der dunklen
     * Palette lesbar bleibt — das Rollensystem hat keinen Fehler-Token. Startwert ist
     * #E5484D (3.9:1 auf Weiß, 4.8:1 auf #131313). Nur wenn eine mittlere Fläche den Wert
     * schluckt (< 3:1), wird er schrittweise Richtung Weiß/Schwarz verschoben.
     *
     * @param string[] $surfaces Flächen, auf denen die Meldung stehen kann (Hex).
     * @return string Hex-Farbe; leer, wenn keine gültige Fläche bekannt ist.
     */
    private static function error_ink_for_surfaces( array $surfaces ): string {
        $valid = array();
        foreach ( $surfaces as $surface ) {
            $surface = (string) $surface;
            if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $surface ) ) {
                $valid[] = $surface;
            }
        }
        if ( empty( $valid ) ) {
            return '';
        }
        $base = '#E5484D';
        if ( self::min_contrast_for_surfaces( $base, $valid ) >= 3.0 ) {
            return $base;
        }
        $towards = ( self::hex_to_luminance( $valid[0] ) < 0.5 ) ? 255 : 0;
        $rgb     = array(
            'r' => hexdec( substr( $base, 1, 2 ) ),
            'g' => hexdec( substr( $base, 3, 2 ) ),
            'b' => hexdec( substr( $base, 5, 2 ) ),
        );
        for ( $step = 0; $step < 6; $step++ ) {
            foreach ( $rgb as $channel => $value ) {
                $rgb[ $channel ] = (int) round( $value + ( $towards - $value ) * 0.2 );
            }
            $candidate = sprintf( '#%02x%02x%02x', $rgb['r'], $rgb['g'], $rgb['b'] );
            if ( self::min_contrast_for_surfaces( $candidate, $valid ) >= 3.0 ) {
                return $candidate;
            }
        }
        return ( 255 === $towards ) ? '#FFFFFF' : '#000000';
    }

    private static function best_ink_for_surfaces( array $surfaces, array $slug_to_hex, array $preferred, float $min_ratio ): string {
        $candidates = [];
        foreach ( $preferred as $slug ) {
            if ( ! empty( $slug_to_hex[ $slug ] ) ) {
                $candidates[] = (string) $slug_to_hex[ $slug ];
            }
        }
        foreach ( $slug_to_hex as $hex ) {
            $candidates[] = (string) $hex;
        }
        $candidates[] = '#000000';
        $candidates[] = '#ffffff';
        $best     = '';
        $best_min = -1.0;
        $seen     = [];
        foreach ( $candidates as $hex ) {
            if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $hex ) ) {
                continue;
            }
            $key = strtolower( $hex );
            if ( isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $min          = self::min_contrast_for_surfaces( $hex, $surfaces );
            if ( $min > $best_min ) {
                $best_min = $min;
                $best     = $hex;
            }
        }
        unset( $min_ratio );
        return $best;
    }

    private static function resolve_semantic_ink( string $candidate, string $page_surface, string $cta_fill, string $cta_text, bool $explicit ): array {
        if ( ! function_exists( 'wi_fse_resolve_semantic_color_roles' ) ) {
            return array( $candidate, array() );
        }
        $roles = array(
            'background'  => $page_surface,
            'text'        => $candidate,
            'button_fill' => $cta_fill,
            'button_text' => $cta_text,
        );
        $semantic = wi_fse_resolve_semantic_color_roles( $roles );
        $floor    = $explicit ? 3.0 : 4.5;
        $ink      = $candidate;
        for ( $i = 0; $i < 3; $i++ ) {
            $surfaces = array();
            foreach ( array( (string) ( $semantic['surface'] ?? '' ), (string) ( $semantic['surface_alt'] ?? '' ) ) as $surface ) {
                if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $surface ) ) {
                    $surfaces[] = $surface;
                }
            }
            if ( empty( $surfaces ) ) {
                break;
            }
            if ( '' !== $ink && self::min_contrast_for_surfaces( $ink, $surfaces ) >= $floor ) {
                break;
            }
            $ink     = self::best_ink_for_surfaces( $surfaces, array(), array(), $floor );
            $roles['text'] = $ink;
            $semantic = wi_fse_resolve_semantic_color_roles( $roles );
        }
        return array( $ink, $semantic );
    }

    private static function attach_semantic_color_roles( array $vars ): array {
        if ( ! function_exists( 'wi_fse_resolve_semantic_color_roles' ) ) {
            return $vars;
        }
        $vars['semantic'] = wi_fse_resolve_semantic_color_roles(
            array(
                'background'  => (string) ( $vars['surface'] ?? '' ),
                'text'        => (string) ( $vars['neutral'] ?? '' ),
                'button_fill' => (string) ( $vars['cta_fill'] ?? '' ),
                'button_text' => (string) ( $vars['cta_text'] ?? '' ),
            )
        );
        return $vars;
    }

    private static function get_color_role_declarations( array $semantic ): string {
        if ( empty( $semantic ) ) {
            return '';
        }
        $map   = array(
            'wi-surface'     => (string) ( $semantic['surface'] ?? '' ),
            'wi-surface-alt' => (string) ( $semantic['surface_alt'] ?? '' ),
            'wi-ink-muted'   => (string) ( $semantic['ink_muted'] ?? '' ),
            'wi-heading'     => (string) ( $semantic['heading'] ?? '' ),
        );
        $decls = '';
        foreach ( $map as $slug => $hex ) {
            if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $hex ) ) {
                $decls .= "\t--wp--preset--color--{$slug}: {$hex};\n";
            }
        }
        if ( '' === $decls ) {
            return '';
        }
        $extra = array(
            '--wi-fse-card-bg'       => (string) ( $semantic['surface'] ?? '' ),
            '--wi-fse-surface-alt-bg' => (string) ( $semantic['surface_alt'] ?? '' ),
            '--wi-fse-ink-muted'     => (string) ( $semantic['ink_muted'] ?? '' ),
            '--wi-fse-heading'       => (string) ( $semantic['heading'] ?? '' ),
            '--wi-fse-card-ink'      => (string) ( $semantic['contrast'] ?? '' ),
            '--wi-fse-page-ink'      => (string) ( $semantic['page_ink'] ?? '' ),
        );
        foreach ( $extra as $var => $hex ) {
            if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $hex ) ) {
                $decls .= "\t{$var}: {$hex};\n";
            }
        }
        $surface_hex = (string) ( $semantic['surface'] ?? '' );
        if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $surface_hex ) ) {
            $decls .= "\tcolor-scheme: " . ( self::hex_to_luminance( $surface_hex ) >= 0.5 ? 'light' : 'dark' ) . ";\n";
        }
        return $decls;
    }

    private static function get_body_scope_color_declarations( array $semantic ): string {
        if ( empty( $semantic ) ) {
            return '';
        }
        $ink     = (string) ( $semantic['contrast'] ?? '' );
        $heading = (string) ( $semantic['heading'] ?? '' );
        if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $ink ) ) {
            return '';
        }
        $decls = "\t--wp--preset--color--accent-4: {$ink};\n";
        if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $heading ) ) {
            $decls .= "\t--wp--preset--color--accent-3: {$heading};\n";
        }
        $page_ink = (string) ( $semantic['page_ink'] ?? '' );
        if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $page_ink ) ) {
            $page_ink = $ink;
        }
        $decls .= "\tcolor: var(--wi-fse-page-ink, {$page_ink});\n";
        $scope = 'body.wi-wb-registration-landing, body.wi-ty-gb-page, body.page-thankyou_cp';
        $css   = $scope . '{' . $decls . "}\n";
        $page_ink_selectors = array(
            ' .wi-webinarignition-footer',
            ' .wi-webinarignition-footer *',
            ' .bottomArea',
            ' .bottomArea *',
            ' .wi-footer-branding',
            ' .wi-footer-branding *',
        );
        $page_ink_parts = array();
        foreach ( explode( ',', $scope ) as $body_selector ) {
            $body_selector = trim( $body_selector );
            foreach ( $page_ink_selectors as $suffix ) {
                $page_ink_parts[] = $body_selector . $suffix;
            }
        }
        $css .= implode( ',', $page_ink_parts ) . '{color:var(--wi-fse-page-ink,' . $page_ink . ')!important;}' . "\n";
        return $css;
    }

    /**
     * 2026-09-19: bind legacy hard-coded surfaces (thank-you ticket/cards) to the resolved semantic
     * roles. These elements paint `background:#fff!important` themselves and carry no WI preset slug,
     * so the role system never reached them. Countdown tiles stay transparent on purpose.
     *
     * @param array<string, string> $semantic Resolved roles from wi_fse_resolve_semantic_color_roles().
     */
    private static function get_legacy_surface_guard_css( array $semantic ): string {
        $surface = (string) ( $semantic['surface'] ?? '' );
        $ink     = (string) ( $semantic['contrast'] ?? '' );
        $heading = (string) ( $semantic['heading'] ?? '' );
        if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $surface ) || ! preg_match( '/^#[0-9a-f]{3,8}$/i', $ink ) ) {
            return '';
        }
        if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $heading ) ) {
            $heading = $ink;
        }
        $css = '';
        // 2026-09-19: thank-you ticket + hosted card stack were `#fff!important` in
        // ty-gutenberg.css / cpres_ty.css. The card face now follows the resolved surface so the
        // ink stays readable. Note: .tyTicketWebinar also carries `ticketSection`, and the WI
        // stylesheets force `.ticketSection{background:transparent!important}` for the countdown
        // tiles. We therefore paint the CARD face on the specific card/headline selectors (higher
        // specificity than the generic tile rule) and keep only the true countdown tiles transparent.
        $card_selectors = array(
            '.wi-ty-native .tyTicketWebinar',
            '.page-thankyou_cp .tyTicketWebinar',
            '.wi-ty-native .tyTicketHost',
            '.page-thankyou_cp .tyTicketHost',
            '.cpTyTwoCol .cpLeftSide',
        );
        $css .= implode( ',', $card_selectors ) . '{'
            . 'background-color:' . $surface . '!important;'
            . 'background-image:none!important;'
            . 'color:' . $ink . '!important;'
            . '}';
        // Body copy inside the cards follows ink, but links/buttons keep their brand tone.
        // Text elements mirror both the real markup (<b>, <span class="tyTicketInfoNewHeadline">)
        // and the common block wrappers, so the guard is not defeated by element-level theme rules.
        $ink_leaf_selectors = array();
        foreach ( $card_selectors as $card_selector ) {
            foreach ( array( 'p', 'span', 'b', 'li', 'strong', 'em', 'small', 'td', 'th', 'dd', 'dt', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $leaf ) {
                $ink_leaf_selectors[] = $card_selector . ' ' . $leaf;
            }
        }
        // The ticket headline/label carry their own class in the real markup.
        $ink_leaf_selectors[] = '.wi-ty-native .tyTicketWebinar .tyTicketInfoNewHeadline';
        $ink_leaf_selectors[] = '.page-thankyou_cp .tyTicketWebinar .tyTicketInfoNewHeadline';
        $css .= implode( ',', $ink_leaf_selectors ) . '{'
            . 'color:' . $ink . '!important;'
            . '}';
        // Headings inside the ticket keep the heading tone.
        $css .= '.wi-ty-native .tyTicketWebinar h1,.wi-ty-native .tyTicketWebinar h2,.wi-ty-native .tyTicketWebinar h3'
            . ',.page-thankyou_cp .tyTicketWebinar h1,.page-thankyou_cp .tyTicketWebinar h2,.page-thankyou_cp .tyTicketWebinar h3'
            . '{color:' . $heading . '!important;}';
        // Countdown TILES stay transparent — never paint them. Scoped to the tile classes only
        // (NOT the generic .ticketSection, which the ticket card also carries).
        $css .= '.wi-ty-native .wi-ty-countdown-host,.page-thankyou_cp .wi-ty-countdown-host'
            . ',.wi-ty-native .wi-ty-countdown-host .ticketSectionNew,.page-thankyou_cp .wi-ty-countdown-host .ticketSectionNew'
            . ',.wi-ty-native .ticketCDArea,.page-thankyou_cp .ticketCDArea'
            . '{background-color:transparent!important;}';
        // HC thank-you (classic CP): the card face is `.cpWrapper{background:#fff!important}` and
        // the left column text is pinned `#1d2327!important` in webinar-modern.css (~11208/11325).
        // On a dark palette that is dark-on-white inside a dark page. Paint the card surface and
        // lift the pinned text with equal-or-higher specificity.
        $hcp = '.page-thankyou_cp .cpWrapper';
        $css .= $hcp . '{background:' . $surface . '!important;background-color:' . $surface . '!important;background-image:none!important;}';
        $css .= $hcp . ' .cpTyTwoCol .cpLeftSide .tyTicketWebinar .tyTicketInfoCopy > b,'
            . $hcp . ' .cpTyTwoCol .cpLeftSide .tyTicketHost .tyTicketInfoCopy > b,'
            . $hcp . ' .cpTyTwoCol .cpLeftSide .tyTicketWebinar .tyTicketInfoNewHeadline,'
            . $hcp . ' .cpTyTwoCol .cpLeftSide .tyTicketHost .tyTicketInfoNewHeadline,'
            . $hcp . ' .cpTyTwoCol .cpLeftSide .dateHeadline,'
            . $hcp . ' .cpTyTwoCol .cpLeftSide .dateSubHeadline'
            . '{color:' . $ink . '!important;-webkit-text-fill-color:' . $ink . '!important;}';
        $css .= $hcp . ' .cpTyTwoCol .cpLeftSide .dateHeadline,' . $hcp . ' .cpTyTwoCol .cpLeftSide .dateSubHeadline'
            . '{color:' . $heading . '!important;-webkit-text-fill-color:' . $heading . '!important;}';
        return $css;
    }

    private static function get_color_role_utility_css( string $scope, array $semantic ): string {
        $scope = trim( $scope );
        if ( empty( $semantic ) || '' === $scope ) {
            return '';
        }
        $map = array(
            array( '.has-wi-surface-background-color:not(.thankyou-page-container)', 'background-color', 'wi-surface', 'surface' ),
            array( '.has-wi-surface-alt-background-color:not(.thankyou-page-container)', 'background-color', 'wi-surface-alt', 'surface_alt' ),
            array( '.has-wi-ink-muted-color', 'color', 'wi-ink-muted', 'ink_muted' ),
            array( '.has-wi-heading-color', 'color', 'wi-heading', 'heading' ),
        );
        $prefix = ':is(' . $scope . ') ';
        $css    = '';
        foreach ( $map as $spec ) {
            $hex = (string) ( $semantic[ $spec[3] ] ?? '' );
            if ( ! preg_match( '/^#[0-9a-f]{3,8}$/i', $hex ) ) {
                continue;
            }
            $var  = 'var(--wp--preset--color--' . $spec[2] . ')';
            $css .= $prefix . $spec[0] . '{' . $spec[1] . ':' . $var . '!important;';
            if ( 'color' === $spec[1] ) {
                $css .= '-webkit-text-fill-color:' . $var . '!important;';
            } else {
                $css .= 'background-image:none!important;';
            }
            $css .= '}';
        }
        $css .= $prefix . 'input[type=checkbox],' . $prefix . 'input[type=radio]{accent-color:var(--wi-fse-cta-fill,#32373c);}';
        $css .= $prefix . '.has-wi-surface-background-color:not(.thankyou-page-container),' . $prefix . '.has-wi-surface-alt-background-color:not(.thankyou-page-container){color:var(--wi-fse-card-ink,inherit);}';

        // 2026-10-17 (FSE-Farbguard, Stripe-Karte im Opt-in): Karte und "Powered by Stripe"
        // standen mit Hell-Fixfarben im Markup (#F9F9F9 / #878787). Auf der dunklen Palette
        // (base #131313 / contrast #FFFFFF) war das ein heller Balken mit unlesbarem Text,
        // auf einer hellen Palette ein Fremdkörper. Fläche, Rahmen und Ink kommen jetzt aus
        // den Rollen — beide Paletten bekommen dasselbe Verhältnis. Das Stripe-iframe selbst
        // liest dieselben Werte in registration-page.js (getStripeTheme) aus.
        $pay_bg  = (string) ( $semantic['surface'] ?? '' );
        $pay_ink = (string) ( $semantic['contrast'] ?? '' );
        if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $pay_bg ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $pay_ink ) ) {
            $css .= $prefix . '.wi-pay-card{'
                . 'background-color:var(--wi-fse-card-bg,' . esc_attr( $pay_bg ) . ')!important;'
                . 'background-image:none!important;'
                . 'color:var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ')!important;'
                . '-webkit-text-fill-color:var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ')!important;'
                . '}';
            // Kinder der Karte (Betrag, Label, Stripe-Zeile) erben denselben Ink — kein
            // Theme-Rest (z. B. #878787) darf dazwischenfunken. `p`/`svg` stehen mit in der
            // Liste, weil eine Theme-Regel `p{color:…}` die Vererbung schlägt und das Schloss
            // mit currentColor malt.
            $css .= $prefix . '.wi-pay-card :is(label,strong,span,p,small,svg,.wi-stripe-card-element){'
                . 'color:var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ')!important;'
                . '-webkit-text-fill-color:var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ')!important;'
                . '}';
            $css .= $prefix . '.wi-pay-card .wi-stripe-card-element{'
                . 'border-color:color-mix(in srgb,var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ') 24%,transparent)!important;'
                . 'background-color:color-mix(in srgb,var(--wi-fse-card-ink,' . esc_attr( $pay_ink ) . ') 4%,transparent)!important;'
                . '}';
        }
        // Datenschutz-Häkchen: --wi-brand-color ist auf SC-Seiten leer, dadurch blieb ein
        // weißes 22px-Kästchen stehen. Der Akzent kommt jetzt aus der CTA-Rolle.
        $css .= $prefix . '#gdpr-pp{accent-color:var(--wi-fse-cta-fill,#4B52FF);}';
        // Fehlermeldung: das Rollensystem hat keinen Fehler-Token, deshalb ein eigener
        // Rotwert, der gegen die Flächen der Palette geprüft (und notfalls verschoben) wird.
        $error_ink = self::error_ink_for_surfaces(
            array(
                (string) ( $semantic['surface'] ?? '' ),
                (string) ( $semantic['surface_alt'] ?? '' ),
            )
        );
        if ( '' !== $error_ink ) {
            $css .= $prefix . '.wi-paid-checkout{--wi-fse-error:' . esc_attr( $error_ink ) . ';}';
            $css .= $prefix . '.wi-paid-checkout .payment-errors{'
                . 'color:' . esc_attr( $error_ink ) . '!important;'
                . '-webkit-text-fill-color:' . esc_attr( $error_ink ) . '!important;'
                . '}';
        }

        // 2026-09-24 (FSE-Farbguard repair): LEGACY theme-preset surfaces. Registration rows/cards
        // that still carry `has-accent-5-background-color` (the old "mint hero"), `has-accent-2-…`
        // or `has-white-…` keep their preset surface because the colour pack never rewrites the
        // theme presets — while the ink does follow the role system. On a dark palette that is
        // white text on #F1EEE9 = 1.16:1 (measured). Bind those surfaces to the resolved card tone
        // and their ink to the resolved card ink, so BOTH sides come from the same role. On a light
        // palette the resolved card tone sits where the preset sat, so the look stays as it was.
        $legacy_card_bg  = (string) ( $semantic['surface'] ?? '' );
        $legacy_card_ink = (string) ( $semantic['contrast'] ?? '' );
        if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $legacy_card_bg ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $legacy_card_ink ) ) {
            $legacy_classes = array(
                '.has-white-background-color',
                '.has-accent-2-background-color',
                '.has-accent-5-background-color',
            );
            $legacy_sel = array();
            foreach ( $legacy_classes as $legacy_class ) {
                $legacy_sel[] = $prefix . $legacy_class . ':not(.thankyou-page-container)';
            }
            $css .= implode( ',', $legacy_sel ) . '{'
                . 'background-color:var(--wi-fse-card-bg,' . esc_attr( $legacy_card_bg ) . ')!important;'
                . 'background-image:none!important;'
                . 'color:var(--wi-fse-card-ink,' . esc_attr( $legacy_card_ink ) . ')!important;'
                . '-webkit-text-fill-color:var(--wi-fse-card-ink,' . esc_attr( $legacy_card_ink ) . ')!important;'
                . '}';
            $leaf_sel = array();
            foreach ( $legacy_classes as $legacy_class ) {
                foreach ( array( 'p', 'span', 'li', 'strong', 'em', 'small', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'td', 'th', 'dd', 'dt', 'label', 'figcaption' ) as $leaf ) {
                    $leaf_sel[] = $prefix . $legacy_class . ':not(.thankyou-page-container) ' . $leaf;
                }
            }
            $css .= implode( ',', $leaf_sel ) . '{'
                . 'color:var(--wi-fse-card-ink,' . esc_attr( $legacy_card_ink ) . ')!important;'
                . '-webkit-text-fill-color:var(--wi-fse-card-ink,' . esc_attr( $legacy_card_ink ) . ')!important;'
                . '}';
        }
        return $css;
    }

    /**
     * @param array<string, string> $slug_to_hex
     */
    private static function compose_wi_scoped_color_bridge_css(
        array $slug_to_hex,
        string $cta_fill_hex,
        string $cta_text_hex,
        string $neutral_hex,
        string $surface_hex,
        string $heading_hex = '',
        bool $cta_text_explicit = false,
        bool $neutral_explicit = false
    ): string {
        if ( $cta_fill_hex === '' ) {
            foreach ( [ 'primary', 'contrast', 'accent' ] as $try_slug ) {
                if ( ! empty( $slug_to_hex[ $try_slug ] ) ) {
                    $cta_fill_hex = $slug_to_hex[ $try_slug ];
                    break;
                }
            }
        }
        if ( $cta_fill_hex === '' && $slug_to_hex !== [] ) {
            $cta_fill_hex = reset( $slug_to_hex );
        }

        // If theme.json button fill matches the surface (common in dark style packs), use an attention colour instead.
        $surf_l       = strtolower( (string) $surface_hex );
        $fill_l       = strtolower( (string) $cta_fill_hex );
        $cta_swapped  = false;
        if ( $cta_fill_hex !== '' && $surface_hex !== '' && $fill_l === $surf_l ) {
            foreach ( [ 'primary', 'accent', 'contrast' ] as $att ) {
                if ( ! empty( $slug_to_hex[ $att ] ) && strtolower( $slug_to_hex[ $att ] ) !== $surf_l ) {
                    $cta_fill_hex = $slug_to_hex[ $att ];
                    $cta_swapped  = true;
                    break;
                }
            }
        }
        // Ensure surface_hex is set before we do contrast calculations.
        if ( $surface_hex === '' ) {
            foreach ( [ 'base', 'background', 'white' ] as $try_slug ) {
                if ( ! empty( $slug_to_hex[ $try_slug ] ) ) {
                    $surface_hex = $slug_to_hex[ $try_slug ];
                    break;
                }
            }
        }
        if ( $surface_hex === '' ) {
            $surface_hex = '#ffffff';
        }

        // CTA text: find the best contrasting colour from the palette for button text on cta_fill.
        if ( $cta_text_hex === '' || $cta_swapped ) {
            $cta_text_hex = self::best_contrasting_palette_color(
                $cta_fill_hex,
                $slug_to_hex,
                [ 'base', 'background', 'white', 'contrast', 'foreground' ],
                4.5
            );
        }
        // Double-check contrast when text was not explicitly set in global styles (theme may have bad pairing).
        // If the user chose Button → Text in the Site Editor, honour it even when WCAG ratio is below 4.5.
        if ( ! $cta_text_explicit && $cta_fill_hex !== '' && $cta_text_hex !== '' && self::contrast_ratio( $cta_fill_hex, $cta_text_hex ) < 4.5 ) {
            $cta_text_hex = self::best_contrasting_palette_color(
                $cta_fill_hex,
                $slug_to_hex,
                [ 'base', 'background', 'white', 'contrast', 'foreground' ],
                4.5
            );
        }
        if ( $cta_text_hex === '' ) {
            $cta_text_hex = '#ffffff';
        }

        // Neutral text: best contrast against surface (body text, labels).
        // P94: an explicit Site Editor "Text" colour is honoured down to AA-large (3.0) so calmer
        // low-contrast picks survive; derived/empty neutral is still repaired at full AA (4.5).
        list( $neutral_hex, $ink_semantic ) = self::resolve_semantic_ink( $neutral_hex, $surface_hex, $cta_fill_hex, $cta_text_hex, $neutral_explicit );

        // Grid card titles (h2): prefer Site Editor "Headings" colour when it contrasts on the card surface.
        $card_surfaces = array();
        foreach ( array( (string) ( $ink_semantic['surface'] ?? '' ), (string) ( $ink_semantic['surface_alt'] ?? '' ) ) as $card_surface ) {
            if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $card_surface ) ) {
                $card_surfaces[] = $card_surface;
            }
        }
        $heading_out = ( $heading_hex !== '' && ! empty( $card_surfaces ) && self::min_contrast_for_surfaces( $heading_hex, $card_surfaces ) >= 3.0 )
            ? $heading_hex
            : $neutral_hex;

        // CTA fill vs surface: keep what the Site Editor palette defines, even when it contrasts weakly
        // with the registration card surface. Earlier revisions swapped lime → dark olive here, which made
        // native GB registration pages look different from gb_sc_custom / builder pages that run through the
        // compact bridge (get_compact_color_vars_css) without this swap. One palette ⇒ one button look.
        // Text contrast on the fill is still enforced below (final AA-safety guard).

        // Empty or invalid hex breaks --wi-fse-cta-fill in CSS (invalid custom property → invisible CTAs in themes).
        if ( $cta_fill_hex === '' || ! preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_fill_hex ) ) {
            $fb = $slug_to_hex['contrast'] ?? '';
            if ( $fb !== '' && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $fb ) ) {
                $cta_fill_hex = $fb;
            } else {
                $cta_fill_hex = '#32373c';
            }
        }
        if ( $cta_fill_hex === '' || ! preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_fill_hex ) ) {
            $cta_fill_hex = '#32373c';
        }
        if ( $cta_text_hex === '' || ! preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_text_hex ) ) {
            $cta_text_hex = '#ffffff';
        }

        $primary_hex = $slug_to_hex['primary'] ?? $cta_fill_hex;
        if ( $primary_hex === '' || ! preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $primary_hex ) ) {
            $primary_hex = $cta_fill_hex;
        }

        // Filter pills use near-white chrome; body --wp--preset--color--contrast may be light (same as card text). Ink for pills comes from palette vs white, not body neutral.
        $light_chrome_bg = ! empty( $slug_to_hex['white'] ) ? $slug_to_hex['white'] : '#ffffff';
        $on_light_chrome = self::best_contrasting_palette_color(
            $light_chrome_bg,
            $slug_to_hex,
            [ 'contrast', 'foreground', 'primary', 'secondary', 'accent' ],
            4.5
        );
        if ( $on_light_chrome === '' ) {
            $on_light_chrome = '#1a1a1a';
        }

        // Final guard: never emit white-on-white / invisible CTAs (classic themes may still break vars).
        // AA-safety tiers mirror get_compact_color_vars_css() so native GB registration landings (full bridge)
        // and gb_sc_custom / builder pages (compact bridge) pick the SAME repaired text colour from one palette:
        //   - Theme did NOT pin button text: repair at AA (< 4.5) via best palette slug, fall back to BW.
        //   - Theme DID pin button text but it fails AA-large (< 3.0): pair is objectively unreadable; override
        //     with black/white (brightest WCAG 2 contrast against the fill). Respect explicit colours above 3.0.
        if ( ! $cta_text_explicit && $cta_fill_hex !== '' && $cta_text_hex !== '' && self::contrast_ratio( $cta_fill_hex, $cta_text_hex ) < 4.5 ) {
            $cta_text_hex = self::best_contrasting_palette_color(
                $cta_fill_hex,
                $slug_to_hex,
                [ 'base', 'background', 'white', 'contrast', 'foreground' ],
                4.5
            );
        }
        if ( $cta_fill_hex !== '' && $cta_text_hex !== '' && self::contrast_ratio( $cta_fill_hex, $cta_text_hex ) < 3.0 ) {
            $cta_text_hex = self::hex_to_luminance( $cta_fill_hex ) > 0.55 ? '#1a1a1a' : '#ffffff';
        }
        // 2026-11-26 (Kontrast Action-Folie, Seite 16844): die Tinte des CTA wird aus der ECHTEN
        // Fuellfarbe abgeleitet, nicht aus einer zweiten Theme-Variable. Liegt das Paar unter AA
        // (4.5), gewinnt Schwarz/Weiss nach der Helligkeit der Fuelle. Der Wert geht als
        // --wi-fse-cta-ink raus; wi-reg-hero.css liest nur noch ihn, damit Anzeige und Sperre
        // denselben Wert nehmen.
        $cta_ink_hex = $cta_text_hex;
        if ( $cta_fill_hex !== '' && $cta_text_hex !== ''
            && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_fill_hex )
            && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_text_hex )
            && self::contrast_ratio( $cta_fill_hex, $cta_text_hex ) < 4.5 ) {
            $cta_ink_hex = self::hex_to_luminance( $cta_fill_hex ) > 0.55 ? '#111111' : '#ffffff';
        }

        // 2026-09-24 (FSE-Farbguard): the hero animation paints its numbered badge + host monogram
        // ON the theme's decorative accent (accent-2/accent), which the colour pack never rewrites.
        // The ink for that accent must therefore be derived from the accent itself — otherwise a dark
        // palette hands the hero a white ink and the badge becomes white-on-peach (2.1:1).
        $accent_theme_hex = '';
        foreach ( array( 'accent-2', 'accent', 'primary' ) as $accent_slug ) {
            $cand = (string) ( $slug_to_hex[ $accent_slug ] ?? '' );
            if ( '' !== $cand && preg_match( '/^#[0-9a-f]{3,8}$/i', $cand ) ) {
                $accent_theme_hex = $cand;
                break;
            }
        }
        $accent_ink_hex = '';
        if ( '' !== $accent_theme_hex ) {
            $accent_ink_hex = self::contrast_ratio( $accent_theme_hex, '#111111' ) >= self::contrast_ratio( $accent_theme_hex, '#ffffff' )
                ? '#111111'
                : '#ffffff';
        }

        $css  = ".wi-registration-wrapper, .wi_grid_container, .wi-sc-hosted, #webinarignition, body.wi-wb-registration-landing, body.wi-ty-gb-page, body.page-thankyou_cp {\n";
        $css .= "\t--wi-fse-neutral-text: {$neutral_hex};\n";
        $css .= "\t--wi-fse-body-text: {$neutral_hex};\n";
        $css .= "\t--wi-fse-heading-text: {$heading_out};\n";
        $css .= "\t--wi-fse-on-light-chrome-text: {$on_light_chrome};\n";
        if ( '' !== $accent_ink_hex ) {
            $css .= "\t--wi-fse-accent-ink: {$accent_ink_hex};\n";
        }
        $css .= "\t--wi-fse-surface-bg: {$surface_hex};\n";
        $css .= "\t--wi-fse-accent: {$cta_fill_hex};\n";
        $css .= "\t--wi-fse-accent-bg: {$surface_hex};\n";
        $css .= "\t--wi-fse-cta-fill: {$cta_fill_hex};\n";
        $css .= "\t--wi-fse-cta-text: {$cta_text_hex};\n";
        $css .= "\t--wi-fse-cta-ink: {$cta_ink_hex};\n";
        $css .= "\t--wi-surface-bg: {$surface_hex};\n";
        $css .= "\t--wi-text-color: {$neutral_hex};\n";
        $css .= "\t--wi-heading-color: {$heading_out};\n";
        $css .= "\t--wi-cta-bg: {$cta_fill_hex};\n";
        $css .= "\t--wi-cta-color: {$cta_text_hex};\n";
        $css .= "\t--wi-font-family: var(--wp--preset--font-family--manrope, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);\n";
        $css .= "\t--wi-brand-color: {$cta_fill_hex};\n";
        $css .= "\t--wi-brand-contrast-color: {$cta_text_hex};\n";
        $css .= "\t--wp--preset--color--primary: {$primary_hex};\n";
        $css .= "\t--wp--preset--color--contrast: {$neutral_hex};\n";
        $css .= "\t--wp--preset--color--base: {$surface_hex};\n";
        $css .= "\t--wp--preset--color--background: {$surface_hex};\n";
        $css .= "\t--wp--preset--color--foreground: {$neutral_hex};\n";
        $semantic = function_exists( 'wi_fse_resolve_semantic_color_roles' ) ? wi_fse_resolve_semantic_color_roles(
            array(
                'background'  => $surface_hex,
                'text'        => $neutral_hex,
                'button_fill' => $cta_fill_hex,
                'button_text' => $cta_text_hex,
            )
        ) : array();
        $css .= self::get_color_role_declarations( $semantic );
        if ( ! empty( $semantic['heading'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $semantic['heading'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $cta_fill_hex ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $surface_hex ) && self::contrast_ratio( $surface_hex, $cta_fill_hex ) < 3.0 ) {
            $css .= "\t--wi-fse-headline-accent: {$semantic['heading']};\n";
        }
        $css .= "}\n";
        $css .= self::get_body_scope_color_declarations( $semantic );

        // P97: builder content wrappers that nest WI hosts (Elementor / OptimizePress / Divi).
        // Re-declare WI consumption vars only (never --wp--preset--*, which the theme owns) so
        // shortcode output inheriting from a builder wrapper still resolves WI colours even when
        // no .wi-sc-hosted / .wi_grid_container element sits directly around it.
        // Elementor shortcode widget uses .elementor-shortcode / .elementor-widget (not always .elementor-widget-container).
        $css .= ".elementor-widget-container, .elementor-widget-text-editor, .elementor-shortcode, .elementor-widget, .elementor-section, .op3-content, .op-content, .et_pb_text_inner {\n";
        $css .= "\t--wi-surface-bg: {$surface_hex};\n";
        $css .= "\t--wi-text-color: {$neutral_hex};\n";
        $css .= "\t--wi-heading-color: {$heading_out};\n";
        $css .= "\t--wi-cta-bg: {$cta_fill_hex};\n";
        $css .= "\t--wi-cta-color: {$cta_text_hex};\n";
        $css .= "\t--wi-fse-cta-fill: {$cta_fill_hex};\n";
        $css .= "\t--wi-fse-cta-text: {$cta_text_hex};\n";
        $css .= "\t--wi-fse-cta-ink: {$cta_ink_hex};\n";
        $css .= "\t--wi-brand-color: {$cta_fill_hex};\n";
        $css .= "\t--wi-brand-contrast-color: {$cta_text_hex};\n";
        $css .= "}\n";

        // P97/#A1108/#A1109: text colour on hosts + grid. Never force a surface paint on the outer
        // host — one bg too many cannot be removed in the editor. Theme shows through; admins who
        // want a panel wrap the shortcode in a builder box. Cards keep their own colours.
        $css .= ":where(.wi-sc-hosted, .wi_grid_container) {\n";
        $css .= "\tcolor: var(--wi-text-color, #1d2327);\n";
        $css .= "\tbackground-color: transparent;\n";
        $css .= "}\n";

        // P94: big registration section titles use button fill; body/grid keep neutral text.
        $css .= self::get_registration_headline_accent_css();
        // 2026-09-19: hard-coded legacy surfaces (TY cards/ticket, admin hint box) that carry
        // their own `background:#fff!important` and NO WI preset slug. They are outside the role
        // system, so bind them to the already-resolved semantic roles here instead of editing each
        // stylesheet. Countdown tiles stay transparent on purpose — only the ticket/card chrome is painted.
        $css .= self::get_legacy_surface_guard_css( $semantic );
        $css .= self::get_color_role_utility_css( '.wi-registration-wrapper, .wi_grid_container, .wi-sc-hosted, #webinarignition, body.wi-wb-registration-landing, body.wi-ty-gb-page, body.page-thankyou_cp', $semantic );

        return $css;
    }

    private static function enqueue_wi_scoped_color_bridge_css( string $css ): void {
        if ( $css === '' ) {
            return;
        }
        wp_register_style( 'wi-scoped-styles', false, [], WEBINARIGNITION_VERSION );
        wp_enqueue_style( 'wi-scoped-styles' );
        wp_add_inline_style( 'wi-scoped-styles', $css );
    }

    /**
     * Resolve body / copy text colour from merged global styles.
     * Site Editor → Typography → "Text" is stored under styles.elements.text (not only styles.color).
     *
     * @param array<string, string> $slug_to_hex
     */
    private static function resolve_fse_body_text_color_hex( array $slug_to_hex ): string {
        if ( ! function_exists( 'wp_get_global_styles' ) ) {
            return '';
        }
        $token_to_hex = static function ( string $token, array $slug_to_hex ): string {
            if ( $token === '' ) {
                return '';
            }
            $hex = self::resolve_token_to_hex( $token, $slug_to_hex );
            if ( $hex !== '' ) {
                return $hex;
            }
            $as_css = self::fse_theme_json_color_value_to_css( $token );
            if ( preg_match( '/^#/', $as_css ) ) {
                return $as_css;
            }
            return '';
        };

        $root_hex = '';
        $root     = wp_get_global_styles( [ 'color' ] );
        if ( ! empty( $root['text'] ) ) {
            $root_hex = $token_to_hex( (string) $root['text'], $slug_to_hex );
        }

        $el_text_hex = '';
        $text_block  = wp_get_global_styles( [ 'elements', 'text' ] );
        if ( ! empty( $text_block['color']['text'] ) ) {
            $el_text_hex = $token_to_hex( (string) $text_block['color']['text'], $slug_to_hex );
        }
        $el_body_hex = '';
        $body_block  = wp_get_global_styles( [ 'elements', 'body' ] );
        if ( ! empty( $body_block['color']['text'] ) ) {
            $el_body_hex = $token_to_hex( (string) $body_block['color']['text'], $slug_to_hex );
        }

        // Typography → Text often lives on elements.text while root color.text stays the default
        // preset; merged elements.text still inherits that token, so "first wins" was wrong.
        if ( $el_text_hex !== '' && $el_text_hex !== $root_hex ) {
            return $el_text_hex;
        }
        if ( $el_body_hex !== '' && $el_body_hex !== $root_hex ) {
            return $el_body_hex;
        }
        if ( $root_hex !== '' ) {
            return $root_hex;
        }
        if ( $el_text_hex !== '' ) {
            return $el_text_hex;
        }
        if ( $el_body_hex !== '' ) {
            return $el_body_hex;
        }

        return '';
    }

    /**
     * Heading text colour from elements.heading (Site Editor → Typography → Headings).
     *
     * @param array<string, string> $slug_to_hex
     */
    private static function resolve_fse_heading_text_color_hex( array $slug_to_hex ): string {
        if ( ! function_exists( 'wp_get_global_styles' ) ) {
            return '';
        }
        $block = wp_get_global_styles( [ 'elements', 'heading' ] );
        if ( empty( $block['color']['text'] ) ) {
            return '';
        }
        $token = (string) $block['color']['text'];
        $hex   = self::resolve_token_to_hex( $token, $slug_to_hex );
        if ( $hex !== '' ) {
            return $hex;
        }
        $as_css = self::fse_theme_json_color_value_to_css( $token );
        if ( preg_match( '/^#/', $as_css ) ) {
            return $as_css;
        }
        return '';
    }

    /**
     * Read the active FSE theme's palette and global styles to extract the key WI color values.
     * Returns an array with keys: cta_fill, cta_text, neutral, surface, primary, foreground, slug_to_hex.
     * Does NOT write or read any cache — pure computation.
     *
     * @return array<string,mixed>|null  null when palette is unavailable (no FSE theme / pre-5.9).
     */
    private static function compute_active_fse_color_values(): ?array {
        if ( ! function_exists( 'wp_get_global_settings' ) ) {
            return null;
        }

        $settings = wp_get_global_settings();

        // Merge all palette sources so user-added custom palette colours (slugs like
        // "custom-cf2e2e") are resolved alongside the theme's preset palette.
        // Priority order: custom (user / Site Editor / wi_update_colors writes) wins over
        // theme wins over default — exactly like WP core resolves palette colours. The old
        // order (theme last) let a theme preset override the very custom value wi_update_colors
        // writes, so the agent's read-back and the colour bridge never showed the new colour.
        $slug_to_raw = [];
        foreach ( [ 'default', 'theme', 'custom' ] as $_origin ) {
            $pal = $settings['color']['palette'][ $_origin ] ?? [];
            foreach ( $pal as $_item ) {
                if ( isset( $_item['slug'], $_item['color'] ) ) {
                    $slug_to_raw[ $_item['slug'] ] = (string) $_item['color'];
                }
            }
        }
        if ( $slug_to_raw === [] ) {
            return null;
        }

        $slug_to_hex = self::build_resolved_hex_palette( $slug_to_raw );

        $cta_fill            = '';
        $cta_text            = '';
        $cta_text_explicit   = false;
        if ( function_exists( 'wp_get_global_styles' ) ) {
            $btn_styles = wp_get_global_styles( [ 'elements', 'button' ] );
            if ( ! empty( $btn_styles['color'] ) && is_array( $btn_styles['color'] ) ) {
                $raw_btn_text = (string) ( $btn_styles['color']['text'] ?? '' );
                $cta_text_explicit = ( $raw_btn_text !== '' );
                $cta_fill          = self::resolve_token_to_hex( (string) ( $btn_styles['color']['background'] ?? '' ), $slug_to_hex );
                $cta_text          = self::resolve_token_to_hex( $raw_btn_text, $slug_to_hex );
            }
        }

        // No button element colour defined in global styles — fall back to palette so
        // the compact colour bridge always emits a non-empty --wi-fse-cta-fill value.
        if ( $cta_fill === '' ) {
            foreach ( [ 'primary', 'contrast', 'accent', 'accent-1' ] as $_try ) {
                if ( ! empty( $slug_to_hex[ $_try ] ) ) {
                    $cta_fill = $slug_to_hex[ $_try ];
                    break;
                }
            }
        }
        if ( $cta_fill === '' && ! empty( $slug_to_hex ) ) {
            $cta_fill = (string) reset( $slug_to_hex );
        }

        $neutral          = self::resolve_fse_body_text_color_hex( $slug_to_hex );
        $neutral_explicit = ( $neutral !== '' );
        $heading_text     = self::resolve_fse_heading_text_color_hex( $slug_to_hex );

        $surface    = $slug_to_hex['base'] ?? $slug_to_hex['background'] ?? '';
        $primary    = $slug_to_hex['primary'] ?? $cta_fill;
        $foreground = $slug_to_hex['foreground'] ?? $neutral;

        // 2026-09-24: the theme's decorative accent (accent-2/accent-1) is NEVER rewritten by the
        // colour pack. The Reg-Hero paints its numbered badge and host monogram ON that accent, so
        // the ink for it must be derived here (contrast-optimal black/white) and carried into the
        // cached vars — the compact bridge has no palette of its own to derive it from.
        $accent = '';
        foreach ( array( 'accent-2', 'accent', 'accent-1' ) as $_accent_slug ) {
            $_accent_cand = (string) ( $slug_to_hex[ $_accent_slug ] ?? '' );
            if ( '' !== $_accent_cand && preg_match( '/^#[0-9a-f]{3,8}$/i', $_accent_cand ) ) {
                $accent = $_accent_cand;
                break;
            }
        }

        // P94: record whether the explicit Site Editor "Text" colour had to be repaired for contrast.
        // Keep $neutral as the requested value; consumers apply the floor at render time.
        list( , $text_override ) = self::resolve_neutral_with_floor( $neutral, $surface, $slug_to_hex, $neutral_explicit );

        return compact( 'cta_fill', 'cta_text', 'cta_text_explicit', 'neutral', 'neutral_explicit', 'text_override', 'surface', 'primary', 'foreground', 'slug_to_hex', 'heading_text', 'accent' );
    }

    /**
     * Return cached key WI color values for the active FSE theme.
     * On cache miss the palette is read once from wp_get_global_settings() and saved to an option.
     * Cache is busted when the Site Editor saves global styles or the active theme changes.
     *
     * @return array<string,string>  Keys: cta_fill, cta_text, neutral, surface, primary, foreground.
     *                               Empty array when no FSE palette is available.
     */
    public static function get_wi_color_vars_cached(): array {
        $stylesheet = (string) get_option( 'stylesheet', '' );
        // Derive a version stamp: stylesheet + wp_global_styles post modified time for this theme.
        $gs_posts = get_posts( [
            'post_type'      => 'wp_global_styles',
            'post_status'    => 'publish',
            'name'           => 'wp-global-styles-' . $stylesheet,
            'posts_per_page' => 1,
            'fields'         => 'ids',
        ] );
        $gs_modified = ! empty( $gs_posts[0] )
            ? (string) get_post_field( 'post_modified_gmt', $gs_posts[0] )
            : 'none';
        // Bump the salt when the compose logic changes to force a rebuild.
        $ver = $stylesheet . '|' . $gs_modified . '|wi-color-vars:13';

        $cached = get_option( 'wi_fse_active_color_vars_v1' );
        if ( is_array( $cached ) && isset( $cached['ver'], $cached['cta_fill'] ) && $cached['ver'] === $ver ) {
            return self::attach_semantic_color_roles( function_exists( 'wi_fse_apply_confirmed_color_overrides' ) ? wi_fse_apply_confirmed_color_overrides( $cached ) : $cached );
        }

        $vals = self::compute_active_fse_color_values();
        if ( $vals === null ) {
            // Thrive / very-early shortcodes can run before wp_get_global_settings() returns a palette;
            // recomputing would wipe usable colours. Reuse the last entry when it still matches this stylesheet.
            $cached_sheet = '';
            if ( is_array( $cached ) && ! empty( $cached['ver'] ) && is_string( $cached['ver'] ) ) {
                $cached_sheet = (string) ( explode( '|', $cached['ver'], 2 )[0] ?? '' );
            }
            if ( is_array( $cached ) && ! empty( $cached['cta_fill'] ) && $cached_sheet !== '' && $cached_sheet === $stylesheet ) {
                return self::attach_semantic_color_roles( function_exists( 'wi_fse_apply_confirmed_color_overrides' ) ? wi_fse_apply_confirmed_color_overrides( $cached ) : $cached );
            }
            return [];
        }

        $entry = [
            'ver'                 => $ver,
            'cta_fill'            => $vals['cta_fill'],
            'cta_text'            => $vals['cta_text'],
            'cta_text_explicit'   => (bool) ( $vals['cta_text_explicit'] ?? false ),
            'neutral'             => $vals['neutral'],
            'neutral_explicit'    => (bool) ( $vals['neutral_explicit'] ?? false ),
            'text_override'       => is_array( $vals['text_override'] ?? null ) ? $vals['text_override'] : null,
            'heading_text'      => (string) ( $vals['heading_text'] ?? '' ),
            'surface'             => $vals['surface'],
            'primary'             => $vals['primary'],
            'foreground'          => $vals['foreground'],
            'accent'              => (string) ( $vals['accent'] ?? '' ),
        ];
        update_option( 'wi_fse_active_color_vars_v1', $entry, false );

        return self::attach_semantic_color_roles( function_exists( 'wi_fse_apply_confirmed_color_overrides' ) ? wi_fse_apply_confirmed_color_overrides( $entry ) : $entry );
    }

    /**
     * Generate a compact scoped CSS block with the key WI FSE color vars.
     * ~200 bytes instead of the full 10–40 KB bridge CSS.
     * Suitable for sc_custom form pages and grid-only pages.
     *
     * @param string $scope  CSS selector to scope the vars under (e.g. '.wi-sc-form-wrap').
     * @return string CSS string, empty when no palette is available.
     */
    public static function get_compact_color_vars_css( string $scope ): string {
        $v = self::get_wi_color_vars_cached();
        if ( empty( $v['cta_fill'] ) ) {
            return '';
        }

        $cta_fill_raw   = (string) $v['cta_fill'];
        $cta_text_raw   = ! empty( $v['cta_text'] ) ? (string) $v['cta_text'] : '#ffffff';
        $cta_text_explicit = (bool) ( $v['cta_text_explicit'] ?? false );

        /* AA-safety for the CTA button:
         * - If the theme did NOT pin a button text colour and contrast < 4.5 → repair (standard AA).
         * - If the theme DID pin one but it fails AA-large (< 3.0), the pair is objectively unreadable
         *   (e.g. bright yellow on lime). The WI plugin's opt-in must stay readable across every FSE
         *   palette, so in that case we override the explicit value with black/white fallback.
         * compose_wi_scoped_color_bridge_css() keeps its own (slug-aware) flow; this stays compact. */
        if ( $cta_fill_raw !== '' && $cta_text_raw !== ''
             && preg_match( '/^#[0-9a-f]{3,8}$/i', $cta_fill_raw )
             && preg_match( '/^#[0-9a-f]{3,8}$/i', $cta_text_raw )
        ) {
            $ratio     = self::contrast_ratio( $cta_fill_raw, $cta_text_raw );
            $needs_fix = $cta_text_explicit ? ( $ratio < 3.0 ) : ( $ratio < 4.5 );
            if ( $needs_fix ) {
                $cta_text_raw = self::hex_to_luminance( $cta_fill_raw ) > 0.55 ? '#1a1a1a' : '#ffffff';
            }
        }

        $cta_fill   = esc_attr( $cta_fill_raw );
        $cta_text   = esc_attr( $cta_text_raw );
        // 2026-11-26 (Kontrast Action-Folie): dieselbe Ableitung wie im vollen Pfad, hier ohne
        // Palette. Die Tinte kommt aus der Fuellfarbe und wird gegen sie gemessen (AA 4.5).
        $cta_ink_raw = $cta_text_raw;
        if ( $cta_fill_raw !== '' && $cta_text_raw !== ''
             && preg_match( '/^#[0-9a-f]{3,8}$/i', $cta_fill_raw )
             && preg_match( '/^#[0-9a-f]{3,8}$/i', $cta_text_raw )
             && self::contrast_ratio( $cta_fill_raw, $cta_text_raw ) < 4.5
        ) {
            $cta_ink_raw = self::hex_to_luminance( $cta_fill_raw ) > 0.55 ? '#111111' : '#ffffff';
        }
        $cta_ink    = esc_attr( $cta_ink_raw );

        /* P94 neutral (body-text) contrast floor — parity with compose_wi_scoped_color_bridge_css():
         * explicit Site Editor "Text" is honoured down to AA-large (3.0), derived/empty repairs at AA (4.5).
         * No palette here, so a repair prefers the compute-stored (palette-matched) text_used, else black/white. */
        $neutral_raw      = ! empty( $v['neutral'] ) ? (string) $v['neutral'] : '#1d2327';
        $surface_raw      = ! empty( $v['surface'] ) ? (string) $v['surface'] : '#ffffff';
        $neutral_explicit = (bool) ( $v['neutral_explicit'] ?? false );
        $semantic         = ( isset( $v['semantic'] ) && is_array( $v['semantic'] ) ) ? $v['semantic'] : array();
        $card_surfaces    = array();
        foreach ( array( (string) ( $semantic['surface'] ?? '' ), (string) ( $semantic['surface_alt'] ?? '' ) ) as $card_surface ) {
            if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $card_surface ) ) {
                $card_surfaces[] = $card_surface;
            }
        }
        if ( ! empty( $card_surfaces ) ) {
            $n_floor = $neutral_explicit ? 3.0 : 4.5;
            if ( self::min_contrast_for_surfaces( $neutral_raw, $card_surfaces ) < $n_floor ) {
                list( $neutral_raw, $semantic ) = self::resolve_semantic_ink( $neutral_raw, $surface_raw, $cta_fill_raw, $cta_text_raw, $neutral_explicit );
            }
        }

        $neutral    = esc_attr( $neutral_raw );
        $heading    = esc_attr( ! empty( $v['heading_text'] ) ? $v['heading_text'] : $neutral );
        $surface    = esc_attr( ! empty( $v['surface'] ) ? $v['surface'] : '#ffffff' );
        $primary    = esc_attr( ! empty( $v['primary'] ) ? $v['primary'] : $cta_fill );
        $foreground = $neutral;
        if ( ! empty( $card_surfaces ) && '' !== (string) ( $v['heading_text'] ?? '' ) && self::min_contrast_for_surfaces( (string) $v['heading_text'], $card_surfaces ) < 3.0 ) {
            $heading = esc_attr( $neutral );
        }
        $semantic['contrast'] = $neutral_raw;
        if ( ! empty( $semantic['heading'] ) && ! empty( $card_surfaces ) && self::min_contrast_for_surfaces( (string) $semantic['heading'], $card_surfaces ) < 3.0 ) {
            $semantic['heading'] = $neutral_raw;
        }
        $role_decls = self::get_color_role_declarations( $semantic );
        // 2026-09-24: ink derived for the theme's decorative accent (Reg-Hero badge/monogram).
        $accent_theme_raw = (string) ( $v['accent'] ?? '' );
        if ( preg_match( '/^#[0-9a-f]{3,8}$/i', $accent_theme_raw ) ) {
            $role_decls .= '--wi-fse-accent-ink:'
                . ( self::contrast_ratio( $accent_theme_raw, '#111111' ) >= self::contrast_ratio( $accent_theme_raw, '#ffffff' ) ? '#111111' : '#ffffff' )
                . ';';
        }
        if ( ! empty( $semantic['heading'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', (string) $semantic['heading'] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $cta_fill_raw ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $surface_raw ) && self::contrast_ratio( $surface_raw, $cta_fill_raw ) < 3.0 ) {
            $role_decls .= '--wi-fse-headline-accent:' . $semantic['heading'] . ';';
        }

        return "{$scope}{"
            . "--wi-fse-cta-fill:{$cta_fill};"
            . "--wi-fse-cta-text:{$cta_text};"
            . "--wi-fse-cta-ink:{$cta_ink};"
            . "--wi-fse-neutral-text:{$neutral};"
            . "--wi-fse-body-text:{$neutral};"
            . "--wi-fse-heading-text:{$heading};"
            . "--wi-fse-surface-bg:{$surface};"
            . "--wi-fse-accent:{$cta_fill};"
            . "--wi-surface-bg:{$surface};"
            . "--wi-text-color:{$neutral};"
            . "--wi-heading-color:{$heading};"
            . "--wi-cta-bg:{$cta_fill};"
            . "--wi-cta-color:{$cta_text};"
            . "--wi-font-family:var(--wp--preset--font-family--manrope, system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif);"
            . "--wi-brand-color:{$cta_fill};"
            . "--wi-brand-contrast-color:{$cta_text};"
            . "--wp--preset--color--primary:{$primary};"
            . "--wp--preset--color--foreground:{$foreground};"
            . "--wp--preset--color--contrast:{$neutral};"
            . "--wp--preset--color--base:{$surface};"
            . "--wp--preset--color--background:{$surface};"
            . $role_decls
            . "}"
            // P97: builder wrappers that nest WI hosts (Elementor / OptimizePress / Divi) carry WI
            // consumption vars only, so nested shortcode output still resolves WI colours.
            . ".elementor-widget-container,.elementor-widget-text-editor,.elementor-shortcode,.elementor-widget,.elementor-section,.op3-content,.op-content,.et_pb_text_inner{"
            . "--wi-surface-bg:{$surface};"
            . "--wi-text-color:{$neutral};"
            . "--wi-heading-color:{$heading};"
            . "--wi-cta-bg:{$cta_fill};"
            . "--wi-cta-color:{$cta_text};"
            . "--wi-fse-cta-fill:{$cta_fill};"
            . "--wi-fse-cta-text:{$cta_text};"
            . "--wi-fse-cta-ink:{$cta_ink};"
            . "--wi-brand-color:{$cta_fill};"
            . "--wi-brand-contrast-color:{$cta_text};"
            . "}"
            // P97/#A1108/#A1109: text on host+grid; outer host never paints a forced surface.
            . ":where(.wi-sc-hosted,.wi_grid_container){"
            . "color:var(--wi-text-color,#1d2327);"
            . "background-color:transparent;"
            . "}"
            . self::get_body_scope_color_declarations( $semantic )
            . self::get_color_role_utility_css( $scope, $semantic )
            . self::get_legacy_surface_guard_css( $semantic );
    }

    /**
     * Bust the active-FSE color vars cache.
     * Called on after_switch_theme so a new theme's palette is picked up immediately.
     *
     * @return void
     */
    public static function bust_fse_active_color_cache(): void {
        delete_option( 'wi_fse_active_color_vars_v1' );
    }

    /**
     * After switching to a non-block theme, reclassify pages that are marked 'gutenberg'
     * but are not truly WI-wizard-created.  On non-block themes the 'gutenberg' mode shows
     * the placeholder; 'gb_sc_custom' lets the shortcode + theme handle rendering correctly.
     *
     * Runs immediately after theme switch so the next page load already uses the correct mode.
     */
    public static function reclassify_gutenberg_pages_on_theme_switch(): void {
        // On a pure block theme gutenberg mode is valid — nothing to do.
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
            return;
        }

        if ( ! function_exists( 'wi_collect_all_wizard_created_page_ids' )
            || ! function_exists( 'wi_page_is_truly_wi_created' )
            || ! function_exists( 'wi_update_unlinked_sc_pages_for_post' ) ) {
            return;
        }

        $wizard_ids = wi_collect_all_wizard_created_page_ids();

        global $wpdb;
        $page_ids = $wpdb->get_col( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT DISTINCT pm.post_id
               FROM {$wpdb->postmeta} pm
               JOIN {$wpdb->posts}    p ON p.ID = pm.post_id
              WHERE pm.meta_key   = %s
                AND pm.meta_value = %s
                AND p.post_type   = %s",
            '_wi_page_mode',
            'gutenberg',
            'page'
        ) );

        foreach ( $page_ids as $raw_pid ) {
            $pid = (int) $raw_pid;
            if ( wi_page_is_truly_wi_created( $pid, $wizard_ids ) ) {
                continue;
            }
            $content = get_post_field( 'post_content', $pid );
            if ( preg_match( '/\[wi_webinar_block\b/', $content ) ) {
                update_post_meta( $pid, '_wi_page_mode', 'gb_sc_custom' );
                wi_update_unlinked_sc_pages_for_post( $pid );
            }
        }
    }

    private static function inject_active_fse_theme_color_bridge(): void {
        $v = self::get_wi_color_vars_cached();
        if ( empty( $v ) || empty( $v['cta_fill'] ) ) {
            return;
        }

        // Compose from the cached (confirmed-override-aware) colour vars so the full bridge matches the
        // compact bridge. slug_to_hex is not persisted, so pull the palette from a fresh compute only.
        $vals        = self::compute_active_fse_color_values();
        $slug_to_hex = ( is_array( $vals ) && isset( $vals['slug_to_hex'] ) ) ? $vals['slug_to_hex'] : [];

        $css = self::compose_wi_scoped_color_bridge_css(
            $slug_to_hex,
            (string) ( $v['cta_fill'] ?? '' ),
            (string) ( $v['cta_text'] ?? '' ),
            (string) ( $v['neutral'] ?? '' ),
            (string) ( $v['surface'] ?? '' ),
            (string) ( $v['heading_text'] ?? '' ),
            (bool) ( $v['cta_text_explicit'] ?? false ),
            (bool) ( $v['neutral_explicit'] ?? false )
        );
        self::enqueue_wi_scoped_color_bridge_css( $css );
    }

    /**
     * P94: dismissible admin-only tip when WI replaced Site Editor Text for low contrast.
     * Participants never see this (manage_options + logged-in only).
     */
    public static function maybe_render_text_override_admin_banner(): void {
        if ( is_admin() || ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ! function_exists( 'wi_fse_get_text_override_diagnostics' ) ) {
            return;
        }
        $diag = wi_fse_get_text_override_diagnostics();
        if ( ! is_array( $diag ) || ( $diag['text_override_reason'] ?? '' ) !== 'low_contrast' ) {
            return;
        }

        $show = false;
        if ( function_exists( 'get_body_class' ) ) {
            $classes = get_body_class();
            foreach ( [ 'wi-wb-registration-landing', 'wi-ty-gb-page', 'page-thankyou_cp' ] as $need ) {
                if ( in_array( $need, $classes, true ) ) {
                    $show = true;
                    break;
                }
            }
        }
        if ( ! $show && is_singular() ) {
            $content = (string) get_post_field( 'post_content', get_queried_object_id() );
            if ( $content !== '' && ( stripos( $content, 'wi_grid' ) !== false || stripos( $content, 'wi_webinar_block' ) !== false ) ) {
                $show = true;
            }
        }
        if ( ! $show ) {
            return;
        }

        // CSS is emitted inline, directly with the markup: wp_add_inline_style() in wp_footer
        // (this banner renders at wp_footer prio 20) prints too late / not at all on some
        // builder + cache combinations, which left the notice unstyled and unreadable.
        // The link reuses the same helper as the "change styles" link next to the video
        // (wi_get_site_editor_global_styles_url / get_wi_site_editor_styles_url).
        $banner_css = '.wi-fse-text-override-banner{box-sizing:border-box;position:fixed!important;z-index:99999!important;left:12px;right:12px;bottom:12px;max-width:560px;margin:0 auto;padding:12px 40px 12px 14px;background:#fcf9e8!important;border:1px solid #dba617!important;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);font-size:13px;line-height:1.45;color:#1d2327!important;text-align:left!important}'
            . '.wi-fse-text-override-banner__title{display:block;margin:0 0 6px;font-size:13px;color:#1d2327!important}'
            . '.wi-fse-text-override-banner__body,.wi-fse-text-override-banner__action,.wi-fse-text-override-banner__swatches{margin:0 0 8px;color:#1d2327!important}'
            . '.wi-fse-text-override-banner__swatches{display:flex;align-items:center;gap:8px}'
            . '.wi-fse-text-override-banner__swatch{display:inline-block;width:18px;height:18px;border-radius:4px;border:1px solid rgba(0,0,0,.15)}'
            . '.wi-fse-text-override-banner__action a{color:#0a58ca!important;font-weight:600;text-decoration:underline}'
            . '.wi-fse-text-override-banner__dismiss{position:absolute;top:6px;right:8px;border:0;background:transparent;font-size:20px;line-height:1;cursor:pointer;color:#646970!important}';

        $ratio     = isset( $diag['text_contrast_ratio'] ) ? (float) $diag['text_contrast_ratio'] : 0.0;
        $requested = isset( $diag['text_requested'] ) ? (string) $diag['text_requested'] : '';
        $used      = isset( $diag['text_used'] ) ? (string) $diag['text_used'] : '#1d2327';
        $styles    = esc_url(
            function_exists( 'wi_get_site_editor_global_styles_url' )
                ? wi_get_site_editor_global_styles_url()
                : self::get_wi_site_editor_styles_url()
        );
        $ratio_txt = $ratio > 0 ? number_format_i18n( $ratio, 1 ) : '—';

        echo '<style id="wi-fse-text-override-banner-css">' . $banner_css . '</style>';
        echo '<div id="wi-fse-text-override-banner" class="wi-fse-text-override-banner" role="status" data-wi-fse-text-override="1">';
        echo '<strong class="wi-fse-text-override-banner__title">' . esc_html__( 'Text color adjusted for readability', 'webinar-ignition' ) . '</strong>';
        echo '<p class="wi-fse-text-override-banner__body">';
        echo esc_html(
            sprintf(
                /* translators: %s: contrast ratio number, e.g. 3.2 */
                __( 'Your Site Editor text color does not contrast enough with the page background (about %s:1). WebinarIgnition uses black for body and grid text so labels stay readable. Buttons and section highlights still use your button color.', 'webinar-ignition' ),
                $ratio_txt
            )
        );
        echo '</p>';
        if ( $requested !== '' && $used !== '' ) {
            echo '<p class="wi-fse-text-override-banner__swatches" aria-hidden="true">';
            echo '<span class="wi-fse-text-override-banner__swatch" style="background:' . esc_attr( $requested ) . '" title="' . esc_attr__( 'Requested', 'webinar-ignition' ) . '"></span>';
            echo '<span class="wi-fse-text-override-banner__arrow">→</span>';
            echo '<span class="wi-fse-text-override-banner__swatch" style="background:' . esc_attr( $used ) . '" title="' . esc_attr__( 'Used', 'webinar-ignition' ) . '"></span>';
            echo '</p>';
        }
        echo '<p class="wi-fse-text-override-banner__action">';
        echo esc_html__( 'To keep your color for body text: choose a darker shade in Styles → Colors → Text. Or keep black for body text and use the button color for headlines (recommended).', 'webinar-ignition' );
        if ( $styles !== '' ) {
            echo ' <a href="' . $styles . '">' . esc_html__( 'Open Site Editor → Styles', 'webinar-ignition' ) . '</a>';
        }
        echo '</p>';
        echo '<button type="button" class="wi-fse-text-override-banner__dismiss" aria-label="' . esc_attr__( 'Dismiss', 'webinar-ignition' ) . '">&times;</button>';
        echo '</div>';
        echo '<script>(function(){try{var k="wi_fse_text_override_dismiss";if(sessionStorage.getItem(k)==="1"){var e=document.getElementById("wi-fse-text-override-banner");if(e)e.style.display="none";return;}var b=document.querySelector("#wi-fse-text-override-banner .wi-fse-text-override-banner__dismiss");if(b){b.addEventListener("click",function(){var e=document.getElementById("wi-fse-text-override-banner");if(e)e.style.display="none";try{sessionStorage.setItem(k,"1");}catch(x){}});}}catch(e){}})();</script>';
    }

    /**
     * Merged TT25 theme.json + user global styles post (same source as Site Editor).
     */
    private static function get_merged_twentytwentyfive_theme_json(): ?WP_Theme_JSON {
        if ( ! class_exists( 'WP_Theme_JSON' ) || ! class_exists( 'WP_Theme_JSON_Resolver' ) ) {
            return null;
        }
        $tt = wp_get_theme( 'twentytwentyfive' );
        if ( ! $tt->exists() ) {
            return null;
        }
        $theme_json = WP_Theme_JSON_Resolver::get_theme_data( $tt );
        $posts      = get_posts( [
            'post_type'      => 'wp_global_styles',
            'post_status'    => 'publish',
            'name'           => 'wp-global-styles-twentytwentyfive',
            'posts_per_page' => 1,
        ] );
        if ( ! empty( $posts[0] ) ) {
            $raw = json_decode( $posts[0]->post_content, true );
            if ( is_array( $raw ) && $raw !== [] ) {
                $user = new WP_Theme_JSON( $raw, 'custom' );
                $theme_json->merge( $user );
            }
        }
        return $theme_json;
    }

    /**
     * Cached colour bridge for classic themes (Hello + Elementor): mirrors TT25 Site Editor tokens.
     */
    private static function get_classic_tt25_color_bridge_css_cached(): string {
        $tt = wp_get_theme( 'twentytwentyfive' );
        if ( ! $tt->exists() ) {
            return '';
        }
        $posts = get_posts( [
            'post_type'      => 'wp_global_styles',
            'post_status'    => 'publish',
            'name'           => 'wp-global-styles-twentytwentyfive',
            'posts_per_page' => 1,
        ] );
        $ver = ! empty( $posts[0] ) ? (string) $posts[0]->post_modified_gmt : 'none';
        $ver .= '|' . (string) $tt->get( 'Version' );
        // Invalidate cached CSS when PHP composition logic changes (not only when TT25 global styles post edits).
        $ver .= '|wi-bridge-compose:20';

        // Option key v3: v2 could hold stale CSS after deploy without TT25 post save.
        $cached = get_option( 'wi_tt25_fse_bridge_cache_v3' );
        if ( is_array( $cached ) && isset( $cached['ver'], $cached['css'] ) && $cached['ver'] === $ver ) {
            return (string) $cached['css'];
        }

        $merged = self::get_merged_twentytwentyfive_theme_json();
        if ( ! $merged instanceof WP_Theme_JSON ) {
            return '';
        }

        $settings = $merged->get_settings();

        // Merge all palette sources so user-added custom palette colours are also resolved.
        // Custom (user / Site Editor / wi_update_colors) wins over theme, matching WP core.
        $slug_to_raw = [];
        foreach ( [ 'default', 'theme', 'custom' ] as $_origin ) {
            $pal = $settings['color']['palette'][ $_origin ] ?? [];
            foreach ( $pal as $_item ) {
                if ( isset( $_item['slug'], $_item['color'] ) ) {
                    $slug_to_raw[ $_item['slug'] ] = (string) $_item['color'];
                }
            }
        }
        if ( $slug_to_raw === [] ) {
            return '';
        }
        $slug_to_hex = self::build_resolved_hex_palette( $slug_to_raw );

        $raw_data   = $merged->get_raw_data();
        $styles     = $raw_data['styles'] ?? [];
        $btn_color  = $styles['elements']['button']['color'] ?? [];
        $cta_fill   = self::resolve_token_to_hex( (string) ( $btn_color['background'] ?? '' ), $slug_to_hex );
        $cta_text   = self::resolve_token_to_hex( (string) ( $btn_color['text'] ?? '' ), $slug_to_hex );

        $root_hex = '';
        if ( ! empty( $styles['color']['text'] ) ) {
            $root_hex = self::resolve_token_to_hex( (string) $styles['color']['text'], $slug_to_hex );
        }
        $el_text_hex = '';
        if ( ! empty( $styles['elements']['text']['color']['text'] ) ) {
            $el_text_hex = self::resolve_token_to_hex( (string) $styles['elements']['text']['color']['text'], $slug_to_hex );
        }
        $el_body_hex = '';
        if ( ! empty( $styles['elements']['body']['color']['text'] ) ) {
            $el_body_hex = self::resolve_token_to_hex( (string) $styles['elements']['body']['color']['text'], $slug_to_hex );
        }
        $neutral = '';
        if ( $el_text_hex !== '' && $el_text_hex !== $root_hex ) {
            $neutral = $el_text_hex;
        } elseif ( $el_body_hex !== '' && $el_body_hex !== $root_hex ) {
            $neutral = $el_body_hex;
        } elseif ( $root_hex !== '' ) {
            $neutral = $root_hex;
        } elseif ( $el_text_hex !== '' ) {
            $neutral = $el_text_hex;
        } elseif ( $el_body_hex !== '' ) {
            $neutral = $el_body_hex;
        }

        $heading_text = '';
        if ( ! empty( $styles['elements']['heading']['color']['text'] ) ) {
            $heading_text = self::resolve_token_to_hex( (string) $styles['elements']['heading']['color']['text'], $slug_to_hex );
        }

        $surface             = $slug_to_hex['base'] ?? $slug_to_hex['background'] ?? '';
        $cta_text_explicit   = ! empty( $btn_color['text'] );
        $neutral_explicit    = ( $neutral !== '' );

        $css = self::compose_wi_scoped_color_bridge_css( $slug_to_hex, $cta_fill, $cta_text, $neutral, $surface, $heading_text, $cta_text_explicit, $neutral_explicit );

        update_option(
            'wi_tt25_fse_bridge_cache_v3',
            [
                'ver' => $ver,
                'css' => $css,
            ],
            false
        );

        return $css;
    }

    /**
     * @param WP_Post $post
     */
    public static function bust_tt25_color_bridge_cache_on_save( $post_id, $post, $update ): void {
        unset( $post_id, $update );
        if ( ! $post instanceof WP_Post || 'wp_global_styles' !== $post->post_type ) {
            return;
        }
        // Always bust the active-FSE color vars cache (any theme's global styles saved).
        self::bust_fse_active_color_cache();
        // TT25-specific bridge caches.
        if ( 'wp-global-styles-twentytwentyfive' === $post->post_name ) {
            delete_option( 'wi_tt25_fse_bridge_cache_v2' );
            delete_option( 'wi_tt25_fse_bridge_cache_v3' );
        }
    }

    /**
     * Storefront stylesheet from DB (not runtime filters). TT25 override makes wp_is_block_theme() unreliable.
     */
    private static function wi_get_storefront_stylesheet_slug(): string {
        if ( is_string( self::$original_stylesheet ) && self::$original_stylesheet !== '' ) {
            return self::$original_stylesheet;
        }
        if ( null !== self::$wi_storefront_stylesheet_db_cache ) {
            return self::$wi_storefront_stylesheet_db_cache;
        }
        global $wpdb;
        if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
            self::$wi_storefront_stylesheet_db_cache = '';

            return '';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- bypass pre_option_stylesheet TT25 swap.
        $slug = $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'stylesheet' LIMIT 1" );
        $slug = is_string( $slug ) ? $slug : '';
        self::$wi_storefront_stylesheet_db_cache = $slug;

        return $slug;
    }

    /**
     * Whether canvas + Styles FABs on shortcode output are safe: site option theme is a real block theme.
     * Ignores TT25 runtime swap and wp_is_block_theme() so classic + bridge still hides broken Site Editor links.
     */
    public static function wi_shortcode_site_editor_fabs_supported(): bool {
        $slug = self::wi_get_storefront_stylesheet_slug();
        if ( $slug === '' ) {
            return false;
        }
        $theme = wp_get_theme( $slug );
        if ( ! $theme->exists() || ! method_exists( $theme, 'is_block_theme' ) ) {
            return false;
        }

        return (bool) $theme->is_block_theme();
    }

    /**
     * Site Editor → Styles (global colours). WI Site Editor flow forces TT25 in admin for classic storefronts.
     */
    public static function get_wi_site_editor_styles_url(): string {
        return admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
    }

    /**
     * Styles panel — no post context (core ignores postId with /styles).
     */
    public static function get_wi_site_editor_styles_url_for_post( int $post_id ): string {
        unset( $post_id );

        return self::get_wi_site_editor_styles_url();
    }

    /**
     * Theme slug used in Site Editor /wp_template/{theme}//… URLs (TT25 when storefront is classic).
     */
    private static function wi_site_editor_preview_theme_stylesheet(): string {
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
            return (string) get_stylesheet();
        }
        $tt = self::$target_theme;
        if ( wp_get_theme( $tt )->exists() ) {
            return $tt;
        }

        return (string) get_stylesheet();
    }

    /**
     * Block template slug (e.g. page-webinar-registration) for Site Editor path.
     */
    private static function wi_normalize_block_template_slug( string $raw ): string {
        $s = str_replace( '\\', '/', $raw );
        $s = preg_replace( '#^templates/#', '', $s );
        $s = preg_replace( '#\.(php|html)$#', '', $s );
        $s = trim( $s, '/' );

        return $s;
    }

    /**
     * Resolve wp_template slug for a page/post (fallback: page).
     */
    private static function wi_resolve_wp_template_slug_for_post( int $post_id ): string {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return 'page';
        }
        $file_slug = get_page_template_slug( $post_id );
        if ( is_string( $file_slug ) && $file_slug !== '' && 'default' !== $file_slug ) {
            $norm = self::wi_normalize_block_template_slug( $file_slug );
            if ( $norm !== '' ) {
                return $norm;
            }
        }
        if ( get_post_meta( $post_id, 'webinarignitionx_webinar_id', true ) ) {
            return 'page-webinar-registration';
        }
        // Gutenberg pages that only embed WI shortcodes often keep the default `page` template; preview matches Site Editor TT25 registration layout.
        $content = (string) $post->post_content;
        if ( $content !== '' && ( has_shortcode( $content, 'wi_webinar_block' ) || has_shortcode( $content, 'wi_grid' ) ) ) {
            return 'page-webinar-registration';
        }

        return 'page';
    }

    /**
     * Site Editor: edit entity as postId/postType (avoids broken p=/page/{id} on some WP versions).
     */
    /**
     * Site Editor page canvas URL with WI flag to auto-open the Styles sidebar.
     */
    public static function get_wi_site_editor_post_entity_url_with_styles_sidebar( int $post_id ): string {
        $url = self::get_wi_site_editor_post_entity_url( $post_id );
        if ( $url === '' ) {
            return '';
        }

        return add_query_arg( 'wi_open_styles', '1', $url );
    }

    /**
     * On Site Editor load, open Global Styles sidebar when wi_open_styles=1 is present.
     */
    public static function maybe_enqueue_site_editor_open_styles( $hook_suffix ) {
        unset( $hook_suffix );
        if ( empty( $_GET['wi_open_styles'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
        if ( strpos( $request_uri, 'site-editor.php' ) === false ) {
            return;
        }
        if ( ! wp_script_is( 'wp-edit-site', 'enqueued' ) ) {
            return;
        }
        $js = <<<'JS'
(function () {
	function wiOpenSiteEditorStyles() {
		if (!window.wp || !wp.data) {
			return false;
		}
		try {
			wp.data.dispatch('core/preferences').set('core', 'distractionFree', false);
		} catch (e) {}
		try {
			wp.data.dispatch('core/edit-site').openGeneralSidebar('edit-site/global-styles');
			return true;
		} catch (e2) {}
		try {
			wp.data.dispatch('core/interface').enableComplementaryArea('core', 'edit-site/global-styles');
			return true;
		} catch (e3) {}
		return false;
	}
	function wiBootOpenStyles() {
		if (wiOpenSiteEditorStyles()) {
			return;
		}
		var tries = 0;
		var timer = setInterval(function () {
			if (wiOpenSiteEditorStyles() || ++tries > 50) {
				clearInterval(timer);
			}
		}, 200);
	}
	if (window.wp && wp.domReady) {
		wp.domReady(function () {
			setTimeout(wiBootOpenStyles, 400);
		});
	} else {
		window.addEventListener('load', function () {
			setTimeout(wiBootOpenStyles, 400);
		});
	}
})();
JS;
        wp_add_inline_script( 'wp-edit-site', $js, 'after' );
    }

    public static function get_wi_site_editor_post_entity_url( int $post_id ): string {
        if ( $post_id <= 0 ) {
            return '';
        }
        $post = get_post( $post_id );
        if ( ! $post || ! in_array( $post->post_type, [ 'page', 'post' ], true ) ) {
            return '';
        }

        return add_query_arg(
            [
                'postType' => $post->post_type,
                'postId'   => (string) $post_id,
                'canvas'   => 'edit',
            ],
            admin_url( 'site-editor.php' )
        );
    }

    /**
     * Site Editor: page-list view filtered by title + postId with canvas=edit so the page
     * opens directly in the editor canvas with the Styles sidebar accessible (matches user screenshot URL).
     */
    public static function get_wi_site_editor_current_page_url( int $post_id ): string {
        if ( $post_id <= 0 ) {
            return '';
        }
        $post = get_post( $post_id );
        if ( ! $post || ! in_array( $post->post_type, [ 'page', 'post' ], true ) ) {
            return '';
        }

        return add_query_arg(
            [
                'p'          => '/page',
                'pageNumber' => '1',
                'search'     => $post->post_title,
                'postId'     => (string) $post_id,
                'canvas'     => 'edit',
            ],
            admin_url( 'site-editor.php' )
        );
    }

    /**
     * Admin link to webinar dashboard for a campaign id, or grid settings / dashboard fallback.
     *
     * @param string $tag Shortcode name.
     * @param array  $attr Parsed shortcode attributes.
     */
    public static function get_wi_shortcode_webinar_settings_url( string $tag, array $attr ): string {
        if ( 'wi_webinar_block' === $tag && ! empty( $attr['id'] ) ) {
            $wid = absint( $attr['id'] );
            if ( $wid > 0 ) {
                return admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $wid );
            }
        }
        if ( 'wi_grid' === $tag ) {
            if ( ! empty( $attr['ids'] ) ) {
                $ids = array_filter( array_map( 'absint', explode( ',', (string) $attr['ids'] ) ) );
                if ( count( $ids ) === 1 ) {
                    return admin_url( 'admin.php?page=webinarignition-dashboard&id=' . reset( $ids ) );
                }
            }

            // When the plus/grid license is active the Grid Settings page is ?page=wig-shortcode.
            // Without a plus license, link to the upsell/info page (?page=webinarignition_grid).
            // Mirrors the same condition used in menu.php when deciding which submenu to register.
            $has_grid = false;
            if ( function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only() ) {
                if ( webinarignition_fs()->is_trial() ) {
                    $has_grid = true;
                } elseif ( webinarignition_fs()->can_use_premium_code() ) {
                    include_once WEBINARIGNITION_PATH . 'inc/class.WebinarignitionLicense.php';
                    $status   = WebinarignitionLicense::webinarignition_get_license_level();
                    $has_grid = $status && 'ultimate_powerup' !== $status->name;
                }
            }

            return admin_url( $has_grid ? 'admin.php?page=wig-shortcode' : 'admin.php?page=webinarignition_grid' );
        }

        return '';
    }

    /**
     * Stable key so admin FABs (styles + gear) render once per webinar campaign on a page.
     * Same id across many [wi_webinar_block] / single-id [wi_grid] shares one stack (first in document order).
     * Multi-id grids use a composite key so distinct id-sets each keep a stack until the same set repeats.
     *
     * @param string $tag  Shortcode name.
     * @param array  $attr Parsed attributes.
     * @return string|null Dedupe key, or null when FABs should not be tied to a campaign (e.g. footer).
     */
    private static function wi_sc_design_fab_dedupe_key( string $tag, array $attr ): ?string {
        if ( 'wi_webinar_block' === $tag && ! empty( $attr['id'] ) ) {
            $wid = absint( $attr['id'] );

            return $wid > 0 ? 'w:' . $wid : null;
        }
        if ( 'wi_grid' === $tag && ! empty( $attr['ids'] ) ) {
            $ids = array_filter( array_map( 'absint', explode( ',', (string) $attr['ids'] ) ) );
            $ids = array_values( array_unique( $ids ) );
            sort( $ids, SORT_NUMERIC );
            if ( count( $ids ) === 1 ) {
                return 'w:' . $ids[0];
            }
            if ( count( $ids ) > 1 ) {
                return 'g:' . implode( '-', $ids );
            }
        }

        return null;
    }

    /**
     * @deprecated Use get_wi_site_editor_styles_url().
     */
    public static function get_wi_tt25_site_editor_design_url(): string {
        return self::get_wi_site_editor_styles_url();
    }

    /**
     * Extra host class for `[wi_webinar_block]` so CSS can scope width rails (26rem/560px) to registration only.
     * Uses the canonical `page` bucket from `WebinarignitionPowerupsShortcodes::webinarignition_get_available_shortcodes()`.
     *
     * @param array $attr Parsed shortcode attributes.
     * @return string Space-prefixed class list or empty string.
     */
    private static function wi_sc_webinar_block_stack_modifier( array $attr ): string {
        if ( ! class_exists( 'WebinarignitionPowerupsShortcodes' ) || ! is_callable( array( 'WebinarignitionPowerupsShortcodes', 'webinarignition_get_available_shortcodes' ) ) ) {
            return '';
        }
        $block = isset( $attr['block'] ) ? sanitize_key( (string) $attr['block'] ) : '';
        if ( '' === $block ) {
            return '';
        }
        $map = WebinarignitionPowerupsShortcodes::webinarignition_get_available_shortcodes();
        if ( empty( $map[ $block ]['page'] ) || ! is_string( $map[ $block ]['page'] ) ) {
            return '';
        }
        $page    = sanitize_key( (string) $map[ $block ]['page'] );
        $allowed = array( 'registration', 'thankyou', 'replay', 'webinar', 'global' );
        if ( ! in_array( $page, $allowed, true ) ) {
            return '';
        }

        return ' wi-sc-hosted--wi-stack-' . $page;
    }

    /**
     * Frontend: small corner controls on WI shortcode output for users who can edit theme styles.
     *
     * @param string $output Shortcode HTML.
     * @param string $tag    Shortcode name.
     */
    public static function wrap_wi_shortcode_with_design_edit_control( $output, $tag, $attr, $m ) {
        unset( $m );
        if ( ! is_array( $attr ) ) {
            $attr = [];
        }
        if ( is_admin() || ! is_string( $output ) || $output === '' ) {
            return $output;
        }
        if ( ! in_array( $tag, [ 'wi_webinar_block', 'wi_grid', 'webinarignition_footer' ], true ) ) {
            return $output;
        }

        // Always wrap so TT25/FSE CSS variables cascade to registration opt-in inside Elementor.
        // Icon stack: first shortcode instance per webinar campaign id (or per multi-id grid signature);
        // duplicates on TY/preview pages only add visual noise. webinarignition_footer: gear only, not deduped by id.

        $stack       = '';
        $fab_style   = 'display:flex;align-items:center;justify-content:center;width:38px;height:38px;border-radius:50%;background:#0f172a;color:#fff;border:2px solid #ffc107;box-shadow:0 0 0 1px rgba(255,193,7,.35),0 4px 14px rgba(15,23,42,.45);text-decoration:none;line-height:0;box-sizing:border-box;';
        $stack_parts = '';

        $page_id_fab = 0;
        if ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array( 'WebinarIgnition_Theme_Manager', 'resolve_frontend_context_post_id' ) ) ) {
            $page_id_fab = (int) WebinarIgnition_Theme_Manager::resolve_frontend_context_post_id();
        }
        if ( $page_id_fab <= 0 && function_exists( 'get_the_ID' ) ) {
            $page_id_fab = (int) get_the_ID();
        }
        if ( function_exists( 'wi_resolve_page_id_for_wi_page_mode_meta' ) ) {
            $page_id_fab = wi_resolve_page_id_for_wi_page_mode_meta( $page_id_fab );
        }

        // Footer shortcode is text-only in the corner: no Site Editor / Styles FABs (keep gear below for admins).
        if ( 'webinarignition_footer' !== $tag && is_user_logged_in() ) {
            $can_site_editor    = current_user_can( 'edit_theme_options' );
            $can_edit_this_page = $page_id_fab > 0 && current_user_can( 'edit_page', $page_id_fab );
            if ( $can_site_editor || $can_edit_this_page ) {
                if ( $can_site_editor ) {
                    $styles_url = $page_id_fab > 0
                        ? esc_url( self::get_wi_site_editor_styles_url_for_post( $page_id_fab ) )
                        : esc_url( self::get_wi_site_editor_styles_url() );
                    $styles_lbl = esc_attr__( 'Edit colours (Site Editor → Styles)', 'webinar-ignition' );
                } else {
                    $raw_edit = get_edit_post_link( $page_id_fab, 'raw' );
                    $styles_url = $raw_edit ? esc_url( $raw_edit ) : esc_url( admin_url( 'edit.php?post_type=page' ) );
                    $styles_lbl = esc_attr__( 'Edit page', 'webinar-ignition' );
                }
                $svg_styles = '<svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="13.5" cy="6.5" r=".5" fill="currentColor" stroke="none"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor" stroke="none"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor" stroke="none"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor" stroke="none"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/></svg>';
                $styles_a   = '<a class="wi-sc-design-styles" href="' . $styles_url . '" target="_blank" rel="noopener noreferrer" title="' . $styles_lbl . '" aria-label="' . $styles_lbl . '" style="' . $fab_style . '">' . $svg_styles . '</a>';

                $stack_parts .= $styles_a;
            }
        }

        // 3) Gear: webinar / grid settings, or plugin Settings for [webinarignition_footer].
        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            $gear_url = '';
            $gear_lbl = '';
            if ( in_array( $tag, [ 'wi_webinar_block', 'wi_grid' ], true ) ) {
                $gear_url = self::get_wi_shortcode_webinar_settings_url( $tag, $attr );
                if ( $gear_url !== '' ) {
                    $id_count = 0;
                    if ( ! empty( $attr['ids'] ) ) {
                        $id_count = count( array_filter( array_map( 'absint', explode( ',', (string) $attr['ids'] ) ) ) );
                    }
                    $gear_lbl = ( 'wi_grid' === $tag && $id_count !== 1 )
                        ? esc_attr__( 'Webinar grid settings', 'webinar-ignition' )
                        : esc_attr__( 'Webinar settings', 'webinar-ignition' );
                }
            } elseif ( 'webinarignition_footer' === $tag ) {
                $gear_url = function_exists( 'wi_get_admin_general_settings_url' ) ? wi_get_admin_general_settings_url() : admin_url( 'admin.php?page=webinarignition_settings&tab=general' );
                $gear_lbl = esc_attr__( 'WebinarIgnition Settings', 'webinar-ignition' );
            }
            if ( $gear_url !== '' && $gear_lbl !== '' ) {
                $svg_gear = '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>';
                $stack_parts .= '<a class="wi-sc-design-settings" href="' . esc_url( $gear_url ) . '" target="_blank" rel="noopener noreferrer" title="' . $gear_lbl . '" aria-label="' . $gear_lbl . '" style="' . $fab_style . '">' . $svg_gear . '</a>';
            }
        }

        static $wi_sc_design_fabs_emitted = [];
        $fab_dedupe_key = self::wi_sc_design_fab_dedupe_key( $tag, $attr );
        if ( null !== $fab_dedupe_key && '' !== $stack_parts ) {
            if ( ! empty( $wi_sc_design_fabs_emitted[ $fab_dedupe_key ] ) ) {
                $stack_parts = '';
            } else {
                $wi_sc_design_fabs_emitted[ $fab_dedupe_key ] = true;
            }
        }

        $show_icons = $stack_parts !== '';

        // Semantic scope for CSS (see .cursor/rules/wi-shortcode-css-scope.mdc): one modifier per wrapped shortcode.
        $wi_sc_host_modifier = '';
        if ( 'wi_grid' === $tag ) {
            $wi_sc_host_modifier = ' wi-sc-hosted--wi-grid';
        } elseif ( 'wi_webinar_block' === $tag ) {
            $wi_sc_host_modifier = ' wi-sc-hosted--wi-webinar-block' . self::wi_sc_webinar_block_stack_modifier( $attr );
        } elseif ( 'webinarignition_footer' === $tag ) {
            $wi_sc_host_modifier = ' wi-sc-hosted--wi-footer';
        }

        $is_inline_host = false;
        if ( 'wi_webinar_block' === $tag && class_exists( 'WebinarignitionPowerupsShortcodes' )
            && is_callable( array( 'WebinarignitionPowerupsShortcodes', 'wi_sc_block_is_inline_host' ) ) ) {
            $block_key = isset( $attr['block'] ) ? sanitize_key( (string) $attr['block'] ) : '';
            $is_inline_host = WebinarignitionPowerupsShortcodes::wi_sc_block_is_inline_host( $block_key );
        }
        if ( $is_inline_host ) {
            $wi_sc_host_modifier .= ' wi-sc-hosted--wi-inline';
        }

        $host_el      = $is_inline_host ? 'span' : 'div';
        $host_display = $is_inline_host ? 'inline' : 'block';
        if ( $show_icons && $is_inline_host ) {
            $host_display = 'inline-block';
        }
        $host_style = 'position:relative;display:' . $host_display . ';overflow:visible;';
        if ( $is_inline_host ) {
            $host_style .= 'vertical-align:baseline;';
        }

        if ( $show_icons ) {
            // Absolute position inline so the FABs work even when webinar-modern.css is stripped
            // (e.g. on gb_sc_custom / SC-Only pages where asset minimisation removes the CSS file).
            // Shared host-overlay scale (inc/wi-host-overlay-z.php): just above the admin hint
            // box, still below the WP admin bar.
            $stack_style = 'position:absolute;top:8px;right:8px;z-index:var(--wi-z-icons,99910);'
                . 'display:flex;flex-direction:column;align-items:flex-end;gap:8px;';
            $stack_el  = $is_inline_host ? 'span' : 'div';
            $icon_col  = '<' . $stack_el . ' class="wi-sc-design-stack" style="' . $stack_style . '">' . $stack_parts . '</' . $stack_el . '>';
            $inner_el    = $is_inline_host ? 'span' : 'div';
            $inner_style = $is_inline_host ? 'display:inline;' : 'width:100%;min-width:0;';
            return '<' . $host_el . ' class="wi-sc-hosted wi-sc-hosted--admin-fabs' . $wi_sc_host_modifier . '" style="' . $host_style . '">'
                . $icon_col
                . '<' . $inner_el . ' style="' . $inner_style . '">' . $output . '</' . $inner_el . '>'
                . '</' . $host_el . '>';
        }

        return '<' . $host_el . ' class="wi-sc-hosted' . $wi_sc_host_modifier . '" style="' . $host_style . '">' . $output . '</' . $host_el . '>';
    }

    // =========================================================================
    // REST API & TEMPLATE INJECTION
    // =========================================================================

    public static function handle_rest_api_context() {
        if ( ! self::$is_overridden && self::should_override() ) {
            self::apply_override_filters();
        }
    }

    public static function inject_registration_template( $templates, $query, $template_type ) {
        if ( self::is_builder_editor_request_context() ) {
            return $templates;
        }
        $is_rest = defined( 'REST_REQUEST' ) && REST_REQUEST;
        $wi_id = self::resolve_wi_post_id_for_template_context();

        // Frontend without preview: inject only for wp_template + WI page (otherwise default theme page.html shows full footer).
        if ( ! is_admin() && ! $is_rest ) {
            $in_preview = isset( $_GET['preview'] ) && is_scalar( $_GET['preview'] ) && (string) $_GET['preview'] !== '';
            if ( ! $in_preview && ! ( function_exists( 'is_preview' ) && is_preview() ) ) {
                if ( 'wp_template' !== $template_type || ! $wi_id ) {
                    return $templates;
                }
            } elseif ( ! $wi_id ) {
                return $templates;
            }
        } elseif ( ! $wi_id ) {
            return $templates;
        }

        // gb_sc_custom pages: native theme rendering by contract. WI only injects its own
        // template when the admin explicitly picked the WI "Webinar Registration" template.
        // Any other _wp_page_template value (including a user-designed FSE template like
        // "LP no header") must win — we must NOT replace it with WI's header-less markup.
        //
        // Prior logic bypassed only on empty/'default'; any non-default template fell through
        // to injection, which silently overrode the admin's template choice and produced a
        // WI landing (no site header) on pages that are merely SC fallbacks.
        if ( ! $is_rest && function_exists( 'wi_get_page_mode_for_post' ) && function_exists( 'wi_is_gb_sc_mode' ) ) {
            $post_id = is_numeric( $wi_id ) ? (int) $wi_id : 0;
            if ( $post_id > 0 ) {
                $campaign_id = (int) get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
                if ( $campaign_id > 0 && wi_is_gb_sc_mode( wi_get_page_mode_for_post( $post_id, $campaign_id ) ) ) {
                    $page_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
                    $user_chose_wi_template = self::is_wi_registration_template_slug( $page_template );
                    if ( ! $user_chose_wi_template ) {
                        return $templates; // native rendering — no WI template injection
                    }
                    // Admin explicitly picked WI's registration template: fall through.
                }
            }
        }

        // Frontend: never inject page-webinar-registration when the page uses another explicit template
        // (e.g. page-high-capacity-wi-room). WP core usort() expects every returned template slug to exist
        // in the page hierarchy — an extra slug triggers "Undefined array key" in block-template.php.
        if ( ! $is_rest ) {
            $post_id = is_numeric( $wi_id ) ? (int) $wi_id : 0;
            if ( $post_id > 0 ) {
                $page_template = (string) get_post_meta( $post_id, '_wp_page_template', true );
                if ( '' !== $page_template && 'default' !== $page_template && ! self::is_wi_registration_template_slug( $page_template ) ) {
                    return $templates;
                }
                if ( '1' === (string) get_post_meta( $post_id, '_wi_high_capacity_gb_room', true ) ) {
                    return $templates;
                }
            }
        }

        // A088: pure FSE block themes resolve WI registration markup via theme/DB (ensure_template_in_db, theme files).
        // Classic+GB (e.g. Blocksy) is NOT block_theme() but still uses the block template API — it needs this virtual
        // wp_template so an explicit "WebinarIgnition" / page-webinar-registration admin choice renders on the frontend.
        // classic_no_gb continues to use the same injection path (TT25 bridge + editor).
        if ( function_exists( 'wi_theme_can_render_gb_content' ) && 'fse' === wi_theme_can_render_gb_content() ) {
            return $templates;
        }

        if ( ! class_exists( 'WP_Block_Template' ) ) {
            return $templates;
        }

        $slug  = 'page-webinar-registration';
        $theme = wp_get_theme()->get_stylesheet();

        if ( is_array( $query ) && isset( $query['theme'] ) && ! empty( $query['theme'] ) ) {
            $theme = $query['theme'];
        }


        $template                  = new WP_Block_Template();
        $template->theme           = $theme;
        $template->slug            = $slug;
        $template->id              = $theme . '//' . $slug;
        $template->type            = 'wp_template';
        $template->title           = 'Landing Page & Webinar';
        $template->description     = 'Landing Page & Webinar — Registration, Thank You and webinar pages (no header/footer).';
        $template->source          = 'plugin';
        $template->status          = 'publish';
        $template->has_theme_file  = false;
        $template->is_custom       = false;
        $template->content         = function_exists( 'webinarignition_get_block_page_webinar_registration_markup' )
            ? webinarignition_get_block_page_webinar_registration_markup()
            : '<!-- wp:post-content /-->';

        $found = false;
        foreach ( $templates as $index => $t ) {
            if ( ! is_object( $t ) || ! isset( $t->slug ) ) {
                continue;
            }
            if ( $t->slug === $slug ) {
                if ( empty( $t->title ) || strpos( $t->title, 'Not found' ) !== false ) {
                    $template->content = $t->content;
                    $template->id      = $t->id;
                    $templates[ $index ] = $template;
                }
                $found = true;
                break;
            }
        }

        if ( ! $found ) {
            $saved = get_posts( [
                'post_type'      => 'wp_template',
                'post_status'    => 'publish',
                'name'           => $slug,
                'tax_query'      => [ [ 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme ] ],
                'posts_per_page' => 1,
            ] );

            if ( ! empty( $saved ) ) {
                $template->content = $saved[0]->post_content;
                $template->source  = 'custom';
                $template->id      = $theme . '//' . $slug;
            }

            $templates[] = $template;
        }

        return $templates;
    }

}

// =============================================================================
// Generic stub class — used only via class_alias() and spl_autoload_register.
// Declared at file level (PHP requires this). WI-specific name: zero collision risk.
// Never instantiated directly by WI code.
// =============================================================================
if ( ! class_exists( 'WI_Stub_Class' ) ) {
    class WI_Stub_Class {
        public function __construct( ...$args ) {}
        public function __call( $name, $args ) { return null; }
        public static function __callStatic( $name, $args ) { return null; }
        public function render( ...$args ) { return ''; }
        public static function get_instance( ...$args ) { return new static(); }
    }
}

// Initialize
WebinarIgnition_Theme_Manager::init();

// Legacy functions for backward compatibility
if ( ! function_exists( 'webinarignition_get_template_content' ) ) {
    function webinarignition_get_template_content( $slug ) {
        return '<!-- wp:post-content /-->';
    }
}

if ( ! function_exists( 'webinarignition_get_template_part_content' ) ) {
    function webinarignition_get_template_part_content( $slug ) {
        return '';
    }
}
