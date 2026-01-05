<?php
/**
 * Template Name: Webinar Registration (No Header/Footer)
 * 
 * Custom page template for webinar registration pages
 * This template removes the header and footer for a clean registration experience
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Get the webinar ID from page meta
$webinar_id = get_post_meta(get_the_ID(), 'webinarignitionx_meta_box_select', true);

// Get the template content based on the template meta
$template_name = get_post_meta(get_the_ID(), 'wi_reg_page_template', true);
$template_file = '';

switch ($template_name) {
    case 'template-1':
        $template_file = 'template-1.php';
        break;
    case 'template-2':
        $template_file = 'template-2.php';
        break;
    case 'template-3':
        $template_file = 'template-3.php';
        break;
    default:
        $template_file = 'template-1.php'; // Default fallback
}

if ( ! empty( $webinar_id ) && class_exists( 'WebinarignitionManager' ) ) {
    $webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
    if ( ! empty( $webinar_data ) ) {
        $current_locale_before = WebinarignitionManager::webinarignition_get_current_locale();
        WebinarignitionManager::webinarignition_set_locale( $webinar_data );
        $current_locale_after = WebinarignitionManager::webinarignition_get_current_locale();
    } else {
    }
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="profile" href="https://gmpg.org/xfn/11">
    <?php
    // Manually add Open Graph meta tags for social sharing
    if (is_singular() && has_post_thumbnail()) {
        $post_id = get_the_ID();
        $thumbnail_url = get_the_post_thumbnail_url($post_id, 'full');
        $title = get_the_title();
        $excerpt = get_the_excerpt();
        if(empty($excerpt)) {
            $excerpt = wp_strip_all_tags(get_the_content());
            $excerpt = substr($excerpt, 0, 155) . '...';
        }

        echo '<meta property="og:title" content="' . esc_attr($title) . '" />\n';
        echo '<meta property="og:description" content="' . esc_attr($excerpt) . '" />\n';
        echo '<meta property="og:image" content="' . esc_url($thumbnail_url) . '" />\n';
        echo '<meta property="og:url" content="' . esc_url(get_permalink()) . '" />\n';
        echo '<meta name="twitter:card" content="summary_large_image" />\n';
    }

    // Enqueue block styles for proper rendering
    wp_enqueue_style('wp-block-library');
    wp_enqueue_style('wp-block-library-theme');
    
    wp_head(); 
    ?>
    <style>
        /* Ensure WordPress blocks render properly */
        .wp-block-columns {
            display: flex;
            flex-wrap: wrap;
            align-items: normal;
        }
        
        .wp-block-column {
            flex-grow: 1;
            min-width: 0;
            word-break: break-word;
            overflow-wrap: break-word;
        }
        
        .wp-block-group {
            box-sizing: border-box;
        }
        
        /* Ensure spacing variables work */
        :root {
            --wp--preset--spacing--20: 1.25rem;
            --wp--preset--spacing--30: 1.875rem;
            --wp--preset--spacing--40: 2.5rem;
            --wp--preset--spacing--50: 3.125rem;
            --wp--preset--spacing--60: 3.75rem;
            --wp--preset--spacing--70: 4.375rem;
        }
        
        /* Ensure color variables work */
        .has-white-background-color {
            background-color: #ffffff;
        }
        
        .has-accent-2-background-color {
            background-color: #f0f0f0;
        }
        
        .has-accent-5-background-color {
            background-color: #f8f9fa;
        }
        
        /* Fix column alignment issues */
        .wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column {
            flex-basis: 0;
            flex-grow: 1;
        }
        
        .wp-block-columns > .wp-block-column[style*="flex-basis"] {
            flex-grow: 0;
        }
        
        /* Responsive behavior */
        @media (max-width: 781px) {
            .wp-block-columns:not(.is-not-stacked-on-mobile) {
                flex-direction: column;
            }
            
            .wp-block-columns:not(.is-not-stacked-on-mobile) > .wp-block-column {
                flex-basis: auto;
            }
        }
    </style>
</head>

<body <?php body_class('webinar-registration-page wp-embed-responsive'); ?>>
    <?php wp_body_open(); ?>
    
    <div id="page" class="site">
        <main id="primary" class="site-main">
            <?php
            // Check for a saved Block Template (wp_template) in the database
            // This handles cases where the user has edited the template in the Site Editor
            $template_slug = 'page-webinar-registration';
            $use_block_template = false;
            
            // Only check for block templates if the post type exists (WP 5.9+)
            if (post_type_exists('wp_template')) {
                $args = array(
                    'post_type' => 'wp_template',
                    'post_status' => 'publish',
                    'name' => $template_slug,
                    'tax_query' => array(
                        array(
                            'taxonomy' => 'wp_theme',
                            'field' => 'name',
                            'terms' => get_stylesheet(), // Match active theme
                        ),
                    ),
                    'posts_per_page' => 1,
                );

                $template_query = new WP_Query($args);

                if ($template_query->have_posts()) {
                    $template_query->the_post();
                    $template_content = get_the_content();
                    wp_reset_postdata(); // Restore original post data
                    
                    // Replace webinar ID placeholders in the template
                    $template_content = str_replace('[WEBINAR_ID]', $webinar_id, $template_content);
                    
                    // Render the template blocks
                    // We process shortcodes on the output of do_blocks because some blocks (like HTML blocks)
                    // might contain shortcodes that do_blocks doesn't automatically expand.
                    // While do_blocks expands core/shortcode blocks, it might miss others or 
                    // if the user pasted it into a paragraph block.
                    $blocks_output = do_blocks($template_content);
                    echo do_shortcode($blocks_output);
                    $use_block_template = true;
                }
            }
            
            // If no custom block template found, fall back to page content
            if (!$use_block_template) {
                // Process the page content normally but replace webinar ID placeholders
                while (have_posts()) :
                    the_post();
                    
                    // Get the content and replace placeholders
                    $content = get_the_content();
                    
                    // Replace webinar ID placeholders with actual webinar ID
                    $content = str_replace('[WEBINAR_ID]', $webinar_id, $content);
                    
                    // Process shortcodes and apply content filters
                    $content = apply_filters('the_content', $content);
                    
                    // Output the processed content
                    echo $content;
                    
                endwhile;
            }
            ?>
        </main>
    </div>

    <?php wp_footer(); ?>
</body>
</html>