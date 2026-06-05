<?php
if (! defined('ABSPATH')) exit; // Exit if accessed directly
$settings_language         = isset( $webinar_data->settings_language ) ? $webinar_data->settings_language : '';
if ( ! empty( $settings_language ) ) {
	switch_to_locale( $settings_language );
	unload_textdomain( 'webinar-ignition' );
	load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $settings_language . '.mo' );
}
?>
<div class="tabber wi-tab-design-and-shortcodes" id="tab9" style="display: none;">
	<div class="titleBar">
		<h2><?php esc_html_e('Design / Templates', 'webinar-ignition'); ?></h2>
		<p><?php esc_html_e('Here you can select which front-end theme you want and what webinar theme you want...', 'webinar-ignition'); ?></p>
	</div>
	<?php
	$input_get = array(
		'id' => isset($_GET['id']) ? sanitize_text_field(wp_unslash($_GET['id'])) : null
	);
	?>
	<div id="we_design_fe" class="" style="display:block;">


		<?php
		// Get registration page data early to determine what to show
		$webinar_id = $_GET['id'];
		$registration_pages = get_webinar_registration_pages($webinar_id);
		$has_registration_pages = $registration_pages && !empty($registration_pages);
		// HC/Legacy campaigns must always use the static template image picker (else branch),
		// even if slot pages exist from older imports.
		$_wi_cam_mode           = function_exists( 'wi_get_page_mode' ) ? wi_get_page_mode( (int) $webinar_id ) : 'legacy';
		if ( 'legacy' === $_wi_cam_mode ) {
			$has_registration_pages = false;
		}

		webinarignition_display_edit_toggle(
			' icon-picture',
			esc_html__('Themes and Layouts', 'webinar-ignition'),
			'wi_design_theme_layout',
			esc_html__('Select a theme for your webinar and registration pages.', 'webinar-ignition')
		);

		?>
		<div id="wi_design_theme_layout" class="we_edit_area p-12">

			<?php if ($has_registration_pages): ?>
				<!-- Show Registration Page Templates First -->
				<?php
				$param_webinar_id = WebinarignitionManager::webinarignition_is_webinar_public($webinar_data) ? $webinar_data->id : $webinar_data->hash_id;
				$default_registration_page_id = WebinarignitionManager::webinarignition_get_webinar_post_id($webinar_data->id);
				
				// Determine selected pages - prioritize registration pages over default webinar page
				$first_reg_page_id = $registration_pages[0]->ID;
				
				$selected_page_id = isset($webinar_data->custom_registration_page) && !empty($webinar_data->custom_registration_page)
					? (array) $webinar_data->custom_registration_page 
					: array($first_reg_page_id);
				$selected_page_id = is_array($selected_page_id) ? array_unique(array_filter($selected_page_id)) : $selected_page_id;
				
				$saved_registration_page = empty($webinar_data->default_registration_page) || get_post_type($webinar_data->default_registration_page) != 'page' 
					? absint($first_reg_page_id) 
					: absint($webinar_data->default_registration_page);
				
				// Ensure we have at least the first registration page selected
				if (empty($selected_page_id)) {
					$selected_page_id[] = $first_reg_page_id;
				}
				
				// If saved page is not in registration pages, use first registration page
				$reg_page_ids = array_map(function($page) { return $page->ID; }, $registration_pages);
				if (!in_array($saved_registration_page, $reg_page_ids)) {
					$saved_registration_page = $first_reg_page_id;
				}
				?>
				
				<div class="editSection flex flex-col px-20 py-25 bg-white">
					<div class="inputTitle" style="float: none;width: 100%;">
						<div class="inputTitleCopy text-md"><?php echo esc_html__('Registration Page Templates:', 'webinar-ignition'); ?></div>
						<div class="inputTitleHelp"><?php echo esc_html__('Select your preferred registration page template. Click on a template to select it as your default registration page.', 'webinar-ignition'); ?></div>
					</div>
					
					<div class="registration-pages-grid">
					<?php
					// Remove admin bar from preview
					add_filter('show_admin_bar', function($show) {
						if (isset($_GET['preview_frame'])) {
							return false;
						}
						return $show;
					});

					foreach ($registration_pages as $page) {
						$page_number = get_post_meta($page->ID, 'webinarignition_registration_page_number', true);
						$page_url = get_permalink($page->ID);
						// Add preview_frame parameter to hide admin bar in iframe
						$page_url_with_preview = add_query_arg('preview_frame', '1', $page_url);
						$template_name = get_post_meta($page->ID, 'wi_reg_page_template', true);
						
						// Check if this page is selected and if it's the default
						$is_selected = in_array($page->ID, $selected_page_id);
						$is_default = ($saved_registration_page == $page->ID);
						$selection_class = $is_selected ? 'selected' : '';
						$default_class = $is_default ? 'default-selected' : '';
						?>
						<div class="page-preview-container registration-template-selector <?php echo esc_attr($selection_class . ' ' . $default_class); ?>" 
							 data-page-id="<?php echo esc_attr($page->ID); ?>"
							 data-page-url="<?php echo esc_url($page_url); ?>"
							 data-template="<?php echo esc_attr($template_name); ?>">
							
							<div class="page-preview-header">
								<div class="template-selection-controls">
									<!-- Hidden radio button for form submission -->
									<input type="radio" 
										   name="default_registration_page" 
										   class="default_registration_page" 
										   value="<?php echo esc_attr($page->ID); ?>" 
										   data-page_url="<?php echo esc_url($page_url); ?>"
										   <?php checked($is_default, true); ?>
										   style="display: none;">
									<h4 style="display: inline; margin: 0; font-size: 14px; font-weight: 600;">
										<?php echo esc_html__('Template', 'webinar-ignition') . ' ' . esc_html($page_number); ?>
										<?php if ($is_default): ?>
											<span class="default-badge"><?php echo esc_html__('(Default)', 'webinar-ignition'); ?></span>
										<?php endif; ?>
									</h4>
								</div>
								<div class="template-actions">
									<a href="<?php echo esc_url($page_url); ?>" target="_blank" class="preview-link" onclick="event.stopPropagation();">
										<i class="icon-external-link"></i> <?php echo esc_html__('Preview', 'webinar-ignition'); ?>
									</a>
								</div>
							</div>
							
							<div class="page-preview-frame-wrapper">
								<iframe 
									src="<?php echo esc_url($page_url_with_preview); ?>" 
									class="page-preview-frame"
									title="Registration Page <?php echo esc_attr($page_number); ?> Preview"
									loading="lazy"
									style="pointer-events: none;">
								</iframe>
								
								<!-- Selection overlay -->
								<div class="selection-overlay">
									<div class="selection-indicator">
										<i class="icon-ok-circle"></i>
										<span><?php echo esc_html__('Selected', 'webinar-ignition'); ?></span>
									</div>
								</div>
								
								<!-- Click overlay to prevent iframe interactions -->
								<div class="click-overlay"></div>
							</div>
						</div>
						<?php
					}
					
					// Add hidden input for custom_registration_page (multi-select equivalent)
					?>
					<input type="hidden" name="custom_registration_page_selected" id="custom_registration_page_selected" 
						   value="<?php echo esc_attr(implode(',', $selected_page_id)); ?>" class="elem">
					<?php // GB funnel: never use HC Bootstrap takeover for wizard registration pages (A088). ?>
					<input type="hidden" name="fe_template" id="fe_template" value="gb" class="elem" />
					</div>
					<script>
						document.addEventListener("DOMContentLoaded", () => {
							const iframes = document.querySelectorAll(".page-preview-frame");

							// Function to mute video in an iframe
							function muteVideoInIframe(iframe, retryCount = 0) {
								const maxRetries = 20; // Try for up to 10 seconds (20 * 500ms)
								
								try {
									const iframeDoc = iframe.contentDocument || iframe.contentWindow.document;
									if (!iframeDoc) {
										if (retryCount < maxRetries) {
											setTimeout(() => muteVideoInIframe(iframe, retryCount + 1), 500);
										}
										return;
									}

									// Try to find and click the mute button (class selector, not ID)
									const muteButton = iframeDoc.querySelector(".wi_videoPlayerMute");
									
									// Also try to mute via videojs player if available
									const videoPlayer = iframeDoc.getElementById("wi_ctaVideoPlayer");
									
									if (muteButton && muteButton.offsetParent !== null) {
										// Button is visible, click it
										muteButton.click();
										console.log("Muted video via button in:", iframe.src);
									} else if (videoPlayer) {
										// Try to mute the video directly
										try {
											// Check if videojs is available
											if (iframe.contentWindow.videojs && iframe.contentWindow.videojs.getPlayer) {
												const player = iframe.contentWindow.videojs.getPlayer("wi_ctaVideoPlayer");
												if (player) {
													player.muted(true);
													console.log("Muted video via videojs player in:", iframe.src);
												} else if (retryCount < maxRetries) {
													// Player not ready yet, retry
													setTimeout(() => muteVideoInIframe(iframe, retryCount + 1), 500);
												}
											} else {
												// Fallback: mute the video element directly
												videoPlayer.muted = true;
												console.log("Muted video element directly in:", iframe.src);
											}
										} catch (e) {
											// If videojs method fails, try direct mute
											videoPlayer.muted = true;
											console.log("Muted video element directly (fallback) in:", iframe.src);
										}
									} else if (retryCount < maxRetries) {
										// Neither button nor video found yet, retry
										setTimeout(() => muteVideoInIframe(iframe, retryCount + 1), 500);
									} else {
										console.warn("Could not find mute button or video player in:", iframe.src);
									}
								} catch (err) {
									if (retryCount < maxRetries) {
										// Cross-origin or other error, retry
										setTimeout(() => muteVideoInIframe(iframe, retryCount + 1), 500);
									} else {
										console.warn("Cannot access iframe (cross-origin?):", iframe.src, err);
									}
								}
							}

							// Process each iframe when it loads
							iframes.forEach(iframe => {
								iframe.addEventListener("load", () => {
									// Wait a bit for the page to fully initialize, then try to mute
									setTimeout(() => {
										muteVideoInIframe(iframe);
									}, 1000); // Initial delay to let scripts load
								});
								
								// Also try immediately if iframe is already loaded
								if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete') {
									setTimeout(() => {
										muteVideoInIframe(iframe);
									}, 1000);
								}
							});
						});
					</script>
				</div>

			<?php else: ?>
				<?php
				// A088: HC Bootstrap (lp/ss/cp) only for campaigns already on legacy funnel; new default = gb.
				$fe_template = ! empty( $webinar_data->fe_template ) ? (string) $webinar_data->fe_template : '';
				$show_legacy_fe_picker = ( '' === $fe_template || in_array( $fe_template, array( 'lp', 'ss', 'cp' ), true ) );
				?>
				<?php if ( $show_legacy_fe_picker ) : ?>
				<!-- Show Legacy Template Selection for HC / legacy webinars -->
				<?php
				$template_items = "$sitePath" . "images/lp1.png [lp],
												$sitePath" . "images/lp2.png [ss],
												$sitePath" . 'images/lp3.png [cp]';
				$template_items = explode(',', $template_items);
				?>

				<div class="editSection wi-edit-section flex flex-col bg-white px-20 py-25">
					<div class="inputTitle" style="float: none;width: 100%;">
						<div class="inputTitleCopy text-md"><?php echo esc_html__('Registration Funnel Theme: ', 'webinar-ignition'); ?></div>
						<div class="inputTitleHelp"><?php echo esc_html__('You can choose between the styles on the right. This is for the landing page/registration page and for the thank you page styles...', 'webinar-ignition'); ?></div>
					</div>

					<div class="wi-wrap">
						<?php
						$i = 0; // Counter
						$selectedClass = '';

						foreach ($template_items as $item) {

							// parse value

							$item = explode('[', $item);
							$item[0] = trim($item[0]);
							$item[1] = str_replace(']', '', $item[1]);

						?>
							<div class="dub_select_image ds_fe_template <?php echo esc_attr($selectedClass); ?> <?php if ( $fe_template === $item[1] ) {
																													echo 'dub_select_image_selected';
																												} ?>" dsData="<?php echo esc_attr($item[1]); ?>" dsID="fe_template">

								<img src="<?php echo esc_url($item[0]); ?>" />

							</div>
						<?php

							++$i; // add to counter
							$selectedClass = ''; // Reset Class
						} //end foreach

						?>
					</div>
					<br clear="all" />
					<input type='hidden' class="elem" name="fe_template" id="fe_template" value="<?php echo esc_attr( '' !== $fe_template ? $fe_template : 'gb' ); ?>" />
				</div>
				<?php else : ?>
				<input type="hidden" class="elem" name="fe_template" id="fe_template" value="gb" />
				<?php endif; ?>
			<?php endif; ?>

			<?php
			// Show webinar template selection for both cases
			$webinar_template_selected = ! empty($webinar_data->webinar_template) ? $webinar_data->webinar_template : 'modern';
			$wi_hcr_version_selected = '';
			if ( 'gb_high_capacity' === $webinar_template_selected ) {
				$wi_hcr_version_selected = ! empty( $webinar_data->hcr_room_version ) ? $webinar_data->hcr_room_version : 'legacy';
			}
			// Composite slug for UI selection state (matches dsData values).
			$wi_room_ui_selected = $webinar_template_selected;
			if ( 'gb_high_capacity' === $webinar_template_selected && in_array( $wi_hcr_version_selected, array( 'new', 'legacy' ), true ) ) {
				$wi_room_ui_selected = 'gb_high_capacity_' . $wi_hcr_version_selected;
			}

			$webinar_templates = array(
				'classic' => array(
					'preview' => $sitePath . 'images/webip-classic.png',
					'label'   => __( 'Classic / Old room', 'webinar-ignition' ),
					'help'    => __( 'Legacy grey room. Kept for existing webinars.', 'webinar-ignition' ),
				),
				'modern' => array(
					'preview' => $sitePath . 'images/webip-modern.png',
					'label'   => __( 'Modern room', 'webinar-ignition' ),
					'help'    => __( 'Current modern room with overlay/sidebar behavior.', 'webinar-ignition' ),
				),
			);

			if ( defined( 'WI_SHOW_HCR_ROOMS' ) && WI_SHOW_HCR_ROOMS ) {
				$webinar_templates['gb_high_capacity_legacy'] = array(
					'preview' => $sitePath . 'images/webip-classic.png',
					'label'   => __( 'HCR Legacy Room', 'webinar-ignition' ),
					'help'    => __( 'Legacy HCR room (webinar-modern.js based). For testing/migration.', 'webinar-ignition' ),
					'badge'   => __( 'Staging only', 'webinar-ignition' ),
				);
				$webinar_templates['gb_high_capacity_new'] = array(
					'preview' => $sitePath . 'images/webip-modern.png',
					'label'   => __( 'HCR Room (Final)', 'webinar-ignition' ),
					'help'    => __( 'Isolated HCR renderer. Target for 600+ attendee webinars.', 'webinar-ignition' ),
					'badge'   => __( 'Recommended', 'webinar-ignition' ),
				);
			}

				?>
				<div class="editSection flex flex-col px-20 py-25 bg-white mt-7">
					<div class="inputTitle" style="float: none;width: 100%;margin-bottom: 25px;">
						<div class="inputTitleCopy text-md"><?php echo esc_html__('Webinar Page Layout: ', 'webinar-ignition'); ?></div>
						<div class="inputTitleHelp"><?php echo esc_html__('You can choose between the styles below. This is for the webinar page and replay page...', 'webinar-ignition'); ?></div>
					</div>


					<div class="wi-wrap">
						<?php
						foreach ( $webinar_templates as $slug => $item ) {
							$is_hcr_card = ( 0 === strpos( $slug, 'gb_high_capacity' ) );
							$is_selected = ( $slug === $wi_room_ui_selected );
						?>
							<div
								class="dub_select_image ds_webinar_template<?php echo $is_selected ? ' dub_select_image_selected' : ''; ?><?php echo $is_hcr_card ? ' wi-high-capacity-gb-room-option' : ''; ?>"
								dsData="<?php echo esc_attr( $slug ); ?>"
								dsID="webinar_template"
								title="<?php echo esc_attr( $item['help'] ); ?>"
								style="position:relative;vertical-align:top;max-width:230px;">
								<?php if ( ! empty( $item['badge'] ) ) : ?>
									<span style="position:absolute;top:8px;left:8px;z-index:2;background:#1d7f46;color:#fff;font-size:10px;font-weight:700;padding:3px 6px;border-radius:3px;text-transform:uppercase;letter-spacing:.02em;"><?php echo esc_html( $item['badge'] ); ?></span>
								<?php endif; ?>
								<img src="<?php echo esc_url( $item['preview'] ); ?>" />
								<div style="padding:7px 8px 4px;font-weight:700;line-height:1.25;color:#222;background:#fff;"><?php echo esc_html( $item['label'] ); ?></div>
								<div style="padding:0 8px 8px;font-size:11px;line-height:1.25;color:#555;background:#fff;"><?php echo esc_html( $item['help'] ); ?></div>
							</div>
						<?php } ?>
					</div>

					<br clear="all" />

					<input type="hidden" class="elem" name="webinar_template" id="webinar_template" value="<?php echo esc_attr( $webinar_template_selected ); ?>" />
					<input type="hidden" class="elem" name="hcr_room_version" id="hcr_room_version" value="<?php echo esc_attr( $wi_hcr_version_selected ); ?>" />
					<?php
					$wi_hc_gb_page_id = ! empty( $webinar_data->high_capacity_gb_room_page ) ? absint( $webinar_data->high_capacity_gb_room_page ) : ( ! empty( $webinar_data->custom_webinar_page ) ? absint( $webinar_data->custom_webinar_page ) : 0 );
					if ( $wi_hc_gb_page_id > 0 && 'page' === get_post_type( $wi_hc_gb_page_id ) ) :
						$wi_hc_edit_url = get_edit_post_link( $wi_hc_gb_page_id, '' );
						$wi_hc_view_url = get_permalink( $wi_hc_gb_page_id );
						$wi_hcr_video_mode = function_exists( 'wi_get_effective_video_integration_for_display' )
							? wi_get_effective_video_integration_for_display( $webinar_data )
							: ( isset( $webinar_data->video_integration ) ? (string) $webinar_data->video_integration : '' );
						$wi_hcr_video_status = '';
						if ( '100_ms_integration' === $wi_hcr_video_mode || 'video_sdk' === $wi_hcr_video_mode ) {
							$wi_hcr_room_id      = ! empty( $webinar_data->hunderedms_template_room_id ) ? (string) $webinar_data->hunderedms_template_room_id : '';
							$wi_hcr_video_status = $wi_hcr_room_id
								? sprintf( esc_html__( 'Video source: 100ms room linked (%s).', 'webinar-ignition' ), esc_html( $wi_hcr_room_id ) )
								: esc_html__( 'Video source: 100ms selected, but no room id is linked yet.', 'webinar-ignition' );
						} else {
							$wi_hcr_embed_source = ! empty( $webinar_data->webinar_live_video ) ? trim( (string) $webinar_data->webinar_live_video ) : '';
							$wi_hcr_video_status = '' !== $wi_hcr_embed_source
								? esc_html__( 'Video source: embedded/video URL is set.', 'webinar-ignition' )
								: esc_html__( 'Video source: missing - add it in Webinar Settings before using this room live.', 'webinar-ignition' );
						}
						?>
						<div class="wi-high-capacity-gb-room-links" style="margin-top:12px;padding:10px 12px;background:#f0f8f3;border-left:4px solid #1d7f46;">
							<strong><?php esc_html_e( 'HCR GB room page', 'webinar-ignition' ); ?></strong>
							<p style="margin:6px 0 0;"><?php esc_html_e( 'This editable Gutenberg page contains the webinar video + CTA sidebar shortcode.', 'webinar-ignition' ); ?></p>
							<p style="margin:6px 0 0;font-weight:600;"><?php echo esc_html( $wi_hcr_video_status ); ?></p>
							<p style="margin:8px 0 0;">
								<?php if ( $wi_hc_edit_url ) : ?><a class="button button-primary" href="<?php echo esc_url( $wi_hc_edit_url ); ?>" target="_blank"><?php esc_html_e( 'Edit Gutenberg room page', 'webinar-ignition' ); ?></a><?php endif; ?>
								<?php if ( $wi_hc_view_url ) : ?><a class="button" href="<?php echo esc_url( $wi_hc_view_url ); ?>" target="_blank"><?php esc_html_e( 'View room page', 'webinar-ignition' ); ?></a><?php endif; ?>
							</p>
						</div>
					<?php elseif ( defined( 'WI_SHOW_HCR_ROOMS' ) && WI_SHOW_HCR_ROOMS ) : ?>
						<p class="description wi-high-capacity-gb-room-pending" style="margin-top:10px;"><?php esc_html_e( 'Select HCR GB Room and save once to create the editable Gutenberg room page.', 'webinar-ignition' ); ?></p>
					<?php endif; ?>
				</div>
		</div>



	<?php 
// } ?>


	<?php

	webinarignition_display_edit_toggle(
		' icon-globe',
		esc_html__('Global Shortcodes', 'webinar-ignition'),
		'wi_design_global_shortcodes',
		esc_html__('You can find global shortcodes i.e webinar info shortcodes, lead info shortcodes etc.', 'webinar-ignition')
	);

	?>


	<?php if (! WebinarignitionPowerupsShortcodes::webinarignition_is_enabled($webinar_data)) {	?>
		<div style="display: none;">
		<?php
	}
		?>

		<div id="wi_design_global_shortcodes" class="we_edit_area p-12">

			<div class="bg-white py-25 px-20">

				<?php

				webinarignition_display_option(
					$input_get['id'],
					! empty($webinar_data->custom_templates_styles) ? $webinar_data->custom_templates_styles : 'on',
					esc_html__('Shortcodes styles', 'webinar-ignition'),
					'custom_templates_styles',
					esc_html__('You can disable default shortcodes styles if you want to style all elements by your own.', 'webinar-ignition'),
					esc_html__('Enable styles', 'webinar-ignition') . ' [on],' . esc_html__('Disable styles', 'webinar-ignition') . ' [off]'
				);


				?>

				<?php
				webinarignition_display_global_shortcodes(
					$webinar_data,
					$input_get['id'],
					esc_html__('Global shortcodes', 'webinar-ignition'),
					esc_html__('This shortcodes can be used on any template page', 'webinar-ignition')
				);

				?>
			</div>
		</div>
		<?php
		if (! WebinarignitionPowerupsShortcodes::webinarignition_is_enabled($webinar_data)) {
		?>
		</div>
		<?php
		}
		?>

		<?php

		$pages = get_posts(array(
			'numberposts' => -1,
			'orderby'     => 'post_title',
			'order'       => 'ASC',
			'include'     => array(),
			'post_type'   => 'page',
		));

		$pages_options = array();
		$pages_options_ty = array();

		if (! empty($pages)) {
			
			foreach ($pages as $page) {
				if ( function_exists( 'wi_registration_page_is_selectable_in_admin' ) && ! wi_registration_page_is_selectable_in_admin( $page->ID ) ) {
					continue;
				}
				$url = get_permalink($page->ID);
				$pages_options[$page->ID] = array(
					'label' => $page->post_title,
					'url' 	=> $url,
				);
			}
			$_wi_tab9_cid = ! empty( $input_get['id'] ) ? absint( $input_get['id'] ) : 0;
			if ( $_wi_tab9_cid > 0 && function_exists( 'wi_get_admin_thankyou_dropdown_pages' ) ) {
				$_wi_ty_dropdown = wi_get_admin_thankyou_dropdown_pages( $_wi_tab9_cid, $webinar_data, $pages_options );
				foreach ( $_wi_ty_dropdown['pages'] as $_wi_ty_pid => $_wi_ty_item ) {
					$pages_options_ty[ (int) $_wi_ty_pid ] = array(
						'label' => $_wi_ty_item['label'],
						'url'   => $_wi_ty_item['url'],
					);
				}
			}

			$custom_templates = WebinarignitionPowerupsShortcodes::webinarignition_get_available_templates();
			


			if (webinarignition_is_auto( $webinar_data )) {
				unset($custom_templates['custom_closed_page']);
			}
			
			$available_shortcodes = WebinarignitionPowerupsShortcodes::webinarignition_get_available_shortcodes();
			$available_shortcodes_by_tpl = array();

			foreach ($available_shortcodes as $sh_key => $sh_data) {
				if ('registration' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_registration_page'][$sh_key] = $sh_data;
				} elseif ('thankyou' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_thankyou_page'][$sh_key] = $sh_data;
				} elseif ('webinar' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_webinar_page'][$sh_key] = $sh_data;
				} elseif ('replay' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_replay_page'][$sh_key] = $sh_data;
				} elseif ('closed' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_closed_page'][$sh_key] = $sh_data;
				}
			}

			

			global $webinarignition_shortcodes_is_list;
			$webinarignition_shortcodes_is_list = true;



			foreach ($custom_templates as $tpl_id => $tpl_data) {
				if ( 'custom_thankyou_page' === $tpl_id && $_wi_tab9_cid > 0 && function_exists( 'wi_campaign_is_hc' ) && wi_campaign_is_hc( $_wi_tab9_cid ) ) {
					continue;
				}
				$tpl_selected_data = ! empty($webinar_data->{$tpl_id}) ? $webinar_data->{$tpl_id} : '';
				$shortcodes = ! empty($available_shortcodes_by_tpl[$tpl_id]) ? $available_shortcodes_by_tpl[$tpl_id] : array();
				$tpl_data_help = isset($tpl_data['help']) ? $tpl_data['help'] : '';
				$tpl_placeholder = ( 'custom_thankyou_page' === $tpl_id )
					? esc_html__( 'Default thank-you page (auto)', 'webinar-ignition' )
					: esc_html__( '-- select page --', 'webinar-ignition' );
				$_wi_tpl_pages_options = ( 'custom_thankyou_page' === $tpl_id ) ? $pages_options_ty : $pages_options;
				webinarignition_display_template_dropdown_options(
					$webinar_data,
					$input_get['id'],
					$tpl_selected_data,
					$tpl_data['title'],
					$tpl_id,
					$tpl_data_help,
					$_wi_tpl_pages_options,
					$tpl_data['params'],
					$shortcodes,
					$tpl_placeholder
				);
			}


			
			$webinarignition_shortcodes_is_list = false;
		} else {
		} //end if
?>

<div class="bottomSaveArea">
	<a href="#" class="blue-btn-44 btn saveIt" style="color:#FFF;"><i class="icon-save"></i> <?php esc_html_e('Save & Update', 'webinar-ignition'); ?></a>
</div>

</div>



<?php if (! empty($webinar_data->webinar_lang)) {
	restore_previous_locale();
} //end if
?>

</div>