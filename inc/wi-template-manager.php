<?php
/**
 * WebinarIgnition Template Manager
 * 
 * Handles creation and management of custom page templates for registration pages
 * 
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

/**
 * Create the custom registration page template file
 * 
 * @return bool True on success, false on failure
 */
function webinarignition_create_registration_template() {
	// Check if template already exists in database
	$template_created = get_option( 'webinarignition_registration_template_file_created' );
	if ( $template_created ) {
		return true; // Template already created, skip
	}
	
	// Get the active theme
	$theme = wp_get_theme();
	$theme_dir = $theme->get_stylesheet_directory();
	
	// For block themes, templates go in the templates directory
	// For classic themes, they go in the root
	$is_block_theme = wp_is_block_theme();
	
	if ( $is_block_theme ) {
		$template_dir = $theme_dir . '/templates';
		$template_file = $template_dir . '/page-webinar-registration.html';
	} else {
		$template_dir = $theme_dir;
		$template_file = $template_dir . '/page-webinar-registration.php';
	}
	
	// Create templates directory if it doesn't exist (for block themes)
	if ( $is_block_theme && ! file_exists( $template_dir ) ) {
		wp_mkdir_p( $template_dir );
	}
	
	// Template content for block themes (HTML file)
	$block_template_content = '<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}},"dimensions":{"minHeight":"100vh"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="min-height:100vh;margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"dimensions":{"minHeight":"97vh"}},"layout":{"type":"constrained"}} /-->
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group --></main>
<!-- /wp:group -->';
	
	// Template content for classic themes (PHP file)
	$classic_template_content = '<?php
/**
 * Template Name: Webinar Registration Page Template
 * 
 * Custom page template for webinar registration pages
 * 
 * @package WebinarIgnition
 */

if ( ! defined( \'ABSPATH\' ) ) {
	exit; // Exit if accessed directly
}

get_header();
?>

<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"0"},"padding":{"right":"var:preset|spacing|30","left":"var:preset|spacing|30"}},"dimensions":{"minHeight":"100vh"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="min-height:100vh;margin-top:0;padding-right:var(--wp--preset--spacing--30);padding-left:var(--wp--preset--spacing--30)"><!-- wp:post-content {"align":"full","style":{"spacing":{"blockGap":"0","padding":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|30"}},"dimensions":{"minHeight":"97vh"}},"layout":{"type":"constrained"}} /-->
<?php
	while ( have_posts() ) :
		the_post();
		the_content();
	endwhile;
	?>
<!-- wp:group {"style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|30"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group" style="padding-top:0;padding-bottom:var(--wp--preset--spacing--30)"><!-- wp:shortcode -->
[webinarignition_footer]
<!-- /wp:shortcode --></div>
<!-- /wp:group -->
</main>
<!-- /wp:group -->

<?php
get_footer();
';
	
	// Write the template file
	$content = $is_block_theme ? $block_template_content : $classic_template_content;
	
	// Check if file already exists and is the same
	if ( file_exists( $template_file ) ) {
		$existing_content = file_get_contents( $template_file );
		if ( $existing_content === $content ) {
			// Mark template as created in database since file already exists
			update_option( 'webinarignition_registration_template_file_created', true );
			return true; // Already exists and is correct
		}
	}
	
	// Write the file
	$result = file_put_contents( $template_file, $content );
	
	if ( $result === false ) {
		return false;
	}
	
	// Mark template as created in database
	update_option( 'webinarignition_registration_template_file_created', true );
	
	return true;
}

/**
 * Get the template file path/name for use in _wp_page_template meta
 * 
 * @return string Template file path
 */
function webinarignition_get_registration_template_name() {
	$theme = wp_get_theme();
	$is_block_theme = wp_is_block_theme();
	
	if ( $is_block_theme ) {
		// For block themes, WordPress uses the template slug without extension
		// But we need to check what WordPress actually expects
		$template_slug = 'page-webinar-registration';
		return $template_slug;
	} else {
		// For classic themes, use just the filename
		return 'page-webinar-registration.php';
	}
}

/**
 * Set the custom template for a registration page
 * 
 * @param int $page_id The page ID
 * @return bool True on success, false on failure
 */
function webinarignition_set_registration_page_template( $page_id ) {
	$template_name = webinarignition_get_registration_template_name();
	$result = update_post_meta( $page_id, '_wp_page_template', $template_name );
	
	if ( $result ) {
		error_log( "WebinarIgnition: Set template '{$template_name}' for page {$page_id}" );
	}
	
	return $result !== false;
}

/**
 * Ensure registration pages have the correct template set
 * 
 * @param int $post_id The post ID
 * @param WP_Post $post The post object
 */
function webinarignition_ensure_registration_template( $post_id, $post = null ) {
	// Skip autosaves and revisions
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	
	if ( wp_is_post_revision( $post_id ) ) {
		return;
	}
	
	// Get the post if not provided
	if ( ! $post ) {
		$post = get_post( $post_id );
	}
	
	if ( ! $post || $post->post_type !== 'page' ) {
		return;
	}
	
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	
	if ( empty( $webinar_id ) ) {
		return;
	}
	
	// Get current template
	$current_template = get_post_meta( $post_id, '_wp_page_template', true );
	$target_template = webinarignition_get_registration_template_name();
	
	// Set template if not already set or if it's set to default
	// This applies to both registration pages and Thank You pages
	if ( empty( $current_template ) || $current_template === 'default' ) {
		webinarignition_set_registration_page_template( $post_id );
	}
}

/**
 * Filter to set default template when loading registration pages in editor
 * 
 * @param string $template The current template
 * @param int $post_id The post ID
 * @return string The template to use
 */
function webinarignition_default_template_for_registration( $template, $post_id ) {
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	
	if ( empty( $webinar_id ) ) {
		return $template;
	}
	
	// Get current template
	$current_template = get_post_meta( $post_id, '_wp_page_template', true );
	$target_template = webinarignition_get_registration_template_name();
	
	// If no template is set or it's default, set our template
	// This applies to both registration pages and Thank You pages
	if ( empty( $current_template ) || $current_template === 'default' ) {
		webinarignition_set_registration_page_template( $post_id );
		return $target_template;
	}
	
	return $template;
}

/**
 * Filter available page templates to include our custom template
 * 
 * @param array $templates Array of page templates
 * @return array Modified array of templates
 */
function webinarignition_add_template_to_list( $templates ) {
	// Only add in admin when editing
	if ( ! is_admin() ) {
		return $templates;
	}
	
	$post_id = null;
	if ( isset( $_GET['post'] ) ) {
		$post_id = intval( $_GET['post'] );
	} elseif ( isset( $_POST['post_ID'] ) ) {
		$post_id = intval( $_POST['post_ID'] );
	}
	
	if ( ! $post_id ) {
		return $templates;
	}
	
	// Check if this is a registration page or Thank You page
	$webinar_id = get_post_meta( $post_id, 'webinarignitionx_webinar_id', true );
	$is_thank_you_page = get_post_meta( $post_id, 'webinarignition_thank_you_page', true );
	if ( empty( $webinar_id ) ) {
		return $templates;
	}
	
	$template_name = webinarignition_get_registration_template_name();
	$template_label = $is_thank_you_page 
		? __( 'Webinar Thank You Page Template', 'webinar-ignition' )
		: __( 'Webinar Registration Page Template', 'webinar-ignition' );
	$templates[ $template_name ] = $template_label;
	
	return $templates;
}

// Hook into page save to ensure template is set
add_action( 'save_post_page', 'webinarignition_ensure_registration_template', 20, 2 );

// Filter template selection for registration pages
add_filter( 'page_template', 'webinarignition_default_template_for_registration', 10, 2 );

// Add our template to the available templates list
add_filter( 'theme_page_templates', 'webinarignition_add_template_to_list', 10, 1 );

