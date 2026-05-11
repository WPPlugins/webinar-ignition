<?php
/**
 * HCR Admin Toggle UI
 * - Global setting in plugin's general settings tab
 * - Per-webinar meta-box + AJAX one-click switch in webinar edit
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// ── Global Setting ─────────────────────────────────────────────────────────────

add_action( 'webinarignition_general_settings_after_fields', 'wi_hcr_render_global_setting_field' );

function wi_hcr_render_global_setting_field() {
	$current = sanitize_key( (string) get_option( 'webinarignition_hcr_room_version', 'new' ) );
	?>
	<tr valign="top">
		<th scope="row"><?php esc_html_e( 'Live Room Engine (HCR)', 'webinar-ignition' ); ?></th>
		<td>
			<label>
				<input type="radio" name="webinarignition_hcr_room_version" value="new" <?php checked( $current, 'new' ); ?>>
				<?php esc_html_e( 'New (Default) — Isolated, lean, no Legacy dependencies', 'webinar-ignition' ); ?>
			</label><br>
			<label>
				<input type="radio" name="webinarignition_hcr_room_version" value="legacy" <?php checked( $current, 'legacy' ); ?>>
				<?php esc_html_e( 'Legacy — Original webinar-modern.js based room', 'webinar-ignition' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Applies to all HCR webinars unless overridden per-webinar below.', 'webinar-ignition' ); ?></p>
		</td>
	</tr>
	<?php
}

add_action( 'admin_init', 'wi_hcr_register_global_setting' );

function wi_hcr_register_global_setting() {
	register_setting( 'webinarignition_general_settings', 'webinarignition_hcr_room_version', array(
		'sanitize_callback' => function( $val ) {
			return in_array( $val, array( 'new', 'legacy' ), true ) ? $val : 'new';
		},
		'default' => 'new',
	) );
}

// ── Per-Webinar Meta (stored on the HCR page post) ────────────────────────────

add_action( 'add_meta_boxes', 'wi_hcr_add_room_version_meta_box' );

function wi_hcr_add_room_version_meta_box() {
	$post_types = get_post_types( array( 'public' => true ), 'names' );
	foreach ( $post_types as $pt ) {
		add_meta_box(
			'wi_hcr_room_version',
			esc_html__( 'HCR Live Room Engine', 'webinar-ignition' ),
			'wi_hcr_render_room_version_meta_box',
			$pt,
			'side',
			'default'
		);
	}
}

function wi_hcr_render_room_version_meta_box( $post ) {
	$cid = (int) get_post_meta( $post->ID, '_wi_high_capacity_gb_campaign_id', true );
	if ( $cid <= 0 ) {
		echo '<p style="color:#888;font-size:12px;">' . esc_html__( 'Not an HCR page.', 'webinar-ignition' ) . '</p>';
		return;
	}
	$current = sanitize_key( (string) get_post_meta( $post->ID, '_wi_hcr_room_version', true ) );
	if ( ! $current ) {
		$current = 'global';
	}
	wp_nonce_field( 'wi_hcr_room_version_meta_box', 'wi_hcr_room_version_nonce' );
	?>
	<p style="margin:0 0 6px;">
		<label><input type="radio" name="wi_hcr_room_version" value="global" <?php checked( $current, 'global' ); ?>> <?php esc_html_e( 'Use Global Setting', 'webinar-ignition' ); ?></label>
	</p>
	<p style="margin:0 0 6px;">
		<label><input type="radio" name="wi_hcr_room_version" value="new" <?php checked( $current, 'new' ); ?>> <?php esc_html_e( 'Force New Room', 'webinar-ignition' ); ?></label>
	</p>
	<p style="margin:0 0 6px;">
		<label><input type="radio" name="wi_hcr_room_version" value="legacy" <?php checked( $current, 'legacy' ); ?>> <?php esc_html_e( 'Force Legacy Room', 'webinar-ignition' ); ?></label>
	</p>
	<p style="font-size:11px;color:#888;"><?php esc_html_e( 'Override the global default for this specific HCR page.', 'webinar-ignition' ); ?></p>
	<?php
}

add_action( 'save_post', 'wi_hcr_save_room_version_meta_box' );

function wi_hcr_save_room_version_meta_box( $post_id ) {
	if ( ! isset( $_POST['wi_hcr_room_version_nonce'] ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wi_hcr_room_version_nonce'] ) ), 'wi_hcr_room_version_meta_box' ) ) {
		return;
	}
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	$value = isset( $_POST['wi_hcr_room_version'] ) ? sanitize_key( wp_unslash( $_POST['wi_hcr_room_version'] ) ) : 'global';
	if ( 'global' === $value ) {
		delete_post_meta( $post_id, '_wi_hcr_room_version' );
	} elseif ( in_array( $value, array( 'new', 'legacy' ), true ) ) {
		update_post_meta( $post_id, '_wi_hcr_room_version', $value );
	}
}

// ── AJAX One-Click Switch ─────────────────────────────────────────────────────

add_action( 'wp_ajax_wi_hcr_set_room_version', 'wi_hcr_ajax_set_room_version' );

function wi_hcr_ajax_set_room_version() {
	check_ajax_referer( 'wi_hcr_room_version_ajax', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
	}
	$scope   = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
	$version = isset( $_POST['version'] ) ? sanitize_key( wp_unslash( $_POST['version'] ) ) : '';
	if ( ! in_array( $version, array( 'new', 'legacy', 'global' ), true ) ) {
		wp_send_json_error( array( 'message' => 'Invalid version.' ), 400 );
	}
	if ( 'global' === $scope ) {
		if ( 'global' === $version ) {
			delete_option( 'webinarignition_hcr_room_version' );
		} else {
			update_option( 'webinarignition_hcr_room_version', $version );
		}
		wp_send_json_success( array( 'scope' => 'global', 'version' => $version ) );
	}
	$post_id = isset( $_POST['post_id'] ) ? (int) wp_unslash( $_POST['post_id'] ) : 0;
	if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_send_json_error( array( 'message' => 'Invalid post.' ), 400 );
	}
	if ( 'global' === $version ) {
		delete_post_meta( $post_id, '_wi_hcr_room_version' );
	} else {
		update_post_meta( $post_id, '_wi_hcr_room_version', $version );
	}
	wp_send_json_success( array( 'scope' => 'post', 'post_id' => $post_id, 'version' => $version ) );
}


// ── One-time cleanup: remove h1/intro-p from existing HCR page content ──────

add_action( 'wp_ajax_wi_hcr_cleanup_page_content', 'wi_hcr_ajax_cleanup_page_content' );

function wi_hcr_ajax_cleanup_page_content() {
	check_ajax_referer( 'wi_hcr_cleanup_content', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
	}

	$cleaned = 0;
	$pages   = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'meta_query'     => array(
			array( 'key' => '_wi_high_capacity_gb_room', 'value' => '1' ),
		),
	) );

	foreach ( $pages as $page ) {
		$content = $page->post_content;
		// Remove leading wp:heading (h1/h2) block injected by WI page creation.
		$content = preg_replace( '/^\s*<!-- wp:heading[^>]*-->\s*<h[1-6][^>]*>.*?<\/h[1-6]>\s*<!-- \/wp:heading -->\s*/si', '', $content );
		// Remove WI intro paragraph (wi-high-capacity-room-intro).
		$content = preg_replace( '/^\s*<!-- wp:paragraph[^>]*wi-high-capacity-room-intro[^>]*-->\s*<p>.*?<\/p>\s*<!-- \/wp:paragraph -->\s*/si', '', $content );
		$content = ltrim( $content );
		if ( $content !== $page->post_content ) {
			wp_update_post( array( 'ID' => $page->ID, 'post_content' => $content ) );
			$cleaned++;
		}
	}

	wp_send_json_success( array( 'cleaned' => $cleaned, 'total' => count( $pages ) ) );
}

/**
 * Auto-run cleanup once per install (on admin_init, manage_options users only).
 * Stores a flag so it runs only once per cleanup version.
 */
add_action( 'admin_init', 'wi_hcr_maybe_auto_cleanup_page_content' );

function wi_hcr_maybe_auto_cleanup_page_content() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$done_version = get_option( 'wi_hcr_page_content_cleaned_v', '' );
	if ( '1' === $done_version ) {
		return;
	}
	wi_hcr_ajax_cleanup_page_content_direct();
	update_option( 'wi_hcr_page_content_cleaned_v', '1' );
}

function wi_hcr_ajax_cleanup_page_content_direct() {
	$pages = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'meta_query'     => array(
			array( 'key' => '_wi_high_capacity_gb_room', 'value' => '1' ),
		),
	) );
	foreach ( $pages as $page ) {
		$content = $page->post_content;
		$content = preg_replace( '/^\s*<!-- wp:heading[^>]*-->\s*<h[1-6][^>]*>.*?<\/h[1-6]>\s*<!-- \/wp:heading -->\s*/si', '', $content );
		$content = preg_replace( '/^\s*<!-- wp:paragraph[^>]*wi-high-capacity-room-intro[^>]*-->\s*<p>.*?<\/p>\s*<!-- \/wp:paragraph -->\s*/si', '', $content );
		$content = ltrim( $content );
		if ( $content !== $page->post_content ) {
			wp_update_post( array( 'ID' => $page->ID, 'post_content' => $content ) );
		}
	}
}

// ── One-time fix: reset live_qa_visible when Q/A type is "chat" but broadcast was off ─

add_action( 'admin_init', 'wi_hcr_maybe_reset_qa_visible_for_chat_webinars' );

function wi_hcr_maybe_reset_qa_visible_for_chat_webinars() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$done = get_option( 'wi_hcr_qa_visible_reset_v', '' );
	if ( '1' === $done ) {
		return;
	}
	// Get all HCR pages and their campaign IDs.
	$pages = get_posts( array(
		'post_type'      => 'page',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'meta_query'     => array(
			array( 'key' => '_wi_high_capacity_gb_room', 'value' => '1' ),
		),
	) );
	foreach ( $pages as $page ) {
		$cid = absint( get_post_meta( $page->ID, '_wi_high_capacity_gb_campaign_id', true ) );
		if ( $cid <= 0 ) {
			continue;
		}
		$current = get_option( 'webinarignition_live_qa_visible_' . $cid, null );
		// Only reset if explicitly set to 0 (broadcast-off state from a previous session).
		// Admins can re-disable via the host toolbar when running the live webinar.
		if ( null !== $current && 0 === (int) $current ) {
			delete_option( 'webinarignition_live_qa_visible_' . $cid );
		}
	}
	update_option( 'wi_hcr_qa_visible_reset_v', '1' );
}
