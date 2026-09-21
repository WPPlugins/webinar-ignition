<?php
/**
 * Template Name: Landing Page & Webinar
 * 
 * Custom page template for webinar registration pages
 * This template removes the header and footer for a clean registration experience
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Exact signal for the asset guard: this template is the one actually rendering the request.
// Set before wp_head() runs, so WI_Asset_Guard can tell "WI renders the shell" (theme wrapper
// styles are dead weight here) from "the theme renders a Gutenberg WI page" (theme must stay).
$GLOBALS['wi_reg_shell_active'] = true;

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
					$all_html_tags = array(
						'a' => true,
						'abbr' => true,
						'address' => true,
						'area' => true,
						'article' => true,
						'aside' => true,
						'audio' => true,
						'b' => true,
						'base' => true,
						'bdi' => true,
						'bdo' => true,
						'blockquote' => true,
						'body' => true,
						'br' => true,
						'button' => true,
						'canvas' => true,
						'caption' => true,
						'cite' => true,
						'code' => true,
						'col' => true,
						'colgroup' => true,
						'data' => true,
						'datalist' => true,
						'dd' => true,
						'del' => true,
						'details' => true,
						'dfn' => true,
						'dialog' => true,
						'div' => true,
						'dl' => true,
						'dt' => true,
						'em' => true,
						'embed' => true,
						'fieldset' => true,
						'figcaption' => true,
						'figure' => true,
						'footer' => true,
						'form' => true,
						'h1' => true,
						'h2' => true,
						'h3' => true,
						'h4' => true,
						'h5' => true,
						'h6' => true,
						'head' => true,
						'header' => true,
						'hgroup' => true,
						'hr' => true,
						'html' => true,
						'i' => true,
						'iframe' => true,
						'img' => true,
						'input' => true,
						'ins' => true,
						'kbd' => true,
						'keygen' => true,
						'label' => true,
						'legend' => true,
						'li' => true,
						'link' => true,
						'main' => true,
						'map' => true,
						'mark' => true,
						'menu' => true,
						'menuitem' => true,
						'meta' => true,
						'meter' => true,
						'nav' => true,
						'noscript' => true,
						'object' => true,
						'ol' => true,
						'optgroup' => true,
						'option' => true,
						'output' => true,
						'p' => true,
						'param' => true,
						'picture' => true,
						'pre' => true,
						'progress' => true,
						'q' => true,
						'rp' => true,
						'rt' => true,
						'ruby' => true,
						's' => true,
						'samp' => true,
						'script' => true,
						'section' => true,
						'select' => true,
						'small' => true,
						'source' => true,
						'span' => true,
						'strong' => true,
						'style' => true,
						'sub' => true,
						'summary' => true,
						'sup' => true,
						'table' => true,
						'tbody' => true,
						'td' => true,
						'textarea' => true,
						'tfoot' => true,
						'th' => true,
						'thead' => true,
						'time' => true,
						'title' => true,
						'tr' => true,
						'track' => true,
						'u' => true,
						'ul' => true,
						'var' => true,
						'video' => true,
						'wbr' => true,
						// Additional tags
					);
				
					foreach ($all_html_tags as $tag => $attributes) {
						$all_html_tags[$tag] = array_fill_keys(['class', 'id', 'style', 'src', 'href', 'alt', 'title', 'type', 'value', 'name', 'target', 'action', 'method', 'checked', 'selected', 'placeholder', 'width', 'height', 'border', 'align', 'valign', 'lang', 'xml:lang', 'aria-label', 'role', 'data-*', 'aria-hidden', 'aria-labelledby', 'aria-describedby', 'rel', 'media', 'accept', 'accept-charset', 'charset', 'async', 'defer', 'property', 'http-equiv', 'content', 'viewBox', 'd', 'x', 'y', 'viewbox', 'preserveAspectRatio', 'xmlns', 'version', 'baseProfile'], true);
					}
					echo  wp_kses(
						$content,
						array_merge(
							wp_kses_allowed_html( 'post' ), // Allow default WordPress post tags and attributes.
							array(
								'*' => array( // Allow all tags.
									'style' => true, // Allow inline CSS on all tags.
									'class' => true, // Allow CSS classes.
									'id'    => true, // Allow IDs.
									'data-*' => true, // Allow data attributes.
								),
							),
							$all_html_tags
						)
					);                    
                endwhile;
            }
            ?>
        </main>
    </div>

    <?php wp_footer(); ?>
</body>
</html>