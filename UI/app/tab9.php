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
				<!-- Show Legacy Template Selection for Existing Webinars -->
				<?php
				$fe_template 	= ! empty($webinar_data->fe_template) ? $webinar_data->fe_template : '';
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

							if ($fe_template == '' && $i == '0') {
								// Is First Element && Data is null
								$selectedClass = 'dub_select_image_selected';
							}

						?>
							<div class="dub_select_image ds_fe_template <?php echo esc_attr($selectedClass); ?> <?php if ($fe_template == $item[1]) {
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
					<input type='hidden' class="elem" name="fe_template" id="fe_template" value="<?php echo esc_attr(isset($webinar_data->fe_template) ? $webinar_data->fe_template : 'lp'); ?>" />
				</div>
			<?php endif; ?>

			<?php
			// Show webinar template selection for both cases
			$webinar_template_selected = ! empty($webinar_data->webinar_template) ? $webinar_data->webinar_template : 'modern';

			$webinar_templates = array(
				'modern' => array(
					'preview' => $sitePath . 'images/webip-modern.png',
				),
				'classic' => array(
					'preview' => $sitePath . 'images/webip-classic.png',
				),
			);

			if ($webinar_data && ! WebinarignitionPowerups::webinarignition_is_modern_template_enabled($webinar_data)) {
			?>
				<div style="display: none">
				<?php
			}
				?>
				<div class="editSection flex flex-col px-20 py-25 bg-white mt-7">
					<div class="inputTitle" style="float: none;width: 100%;margin-bottom: 25px;">
						<div class="inputTitleCopy text-md"><?php echo esc_html__('Webinar Page Layout: ', 'webinar-ignition'); ?></div>
						<div class="inputTitleHelp"><?php echo esc_html__('You can choose between the styles below. This is for the webinar page and replay page...', 'webinar-ignition'); ?></div>
					</div>


					<div class="wi-wrap">
						<?php
						$i = 0;
						$selectedClass = '';

						foreach ($webinar_templates as $slug => $item) {
						?>
							<div
								class="dub_select_image ds_webinar_template<?php echo $slug === $webinar_template_selected ? ' dub_select_image_selected' : ''; ?>"
								dsData="<?php echo esc_attr($slug); ?>"
								dsID="webinar_template">
								<img src="<?php echo esc_url($item['preview']); ?>" />
							</div>
						<?php
						} // foreachend
						?>
					</div>

					<br clear="all" />

					<input type='hidden' class="elem" name="webinar_template" id="webinar_template" value="<?php echo esc_attr($webinar_template_selected); ?>" />
				</div>
				<?php
				if ($webinar_data && ! WebinarignitionPowerups::webinarignition_is_modern_template_enabled($webinar_data)) {
				?>
				</div>
				<?php
				}
				?>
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

		if (! empty($pages)) {
			
			foreach ($pages as $page) {
				$url = get_permalink($page->ID);
				$pages_options[$page->ID] = array(
					'label' => $page->post_title,
					'url' 	=> $url,
				);
			}
			

			$custom_templates = WebinarignitionPowerupsShortcodes::webinarignition_get_available_templates();
			


			if ($webinar_data->webinar_date == 'AUTO') {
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
				} elseif ('countdown' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_countdown_page'][$sh_key] = $sh_data;
				} elseif ('replay' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_replay_page'][$sh_key] = $sh_data;
				} elseif ('closed' 	=== $sh_data['page']) {
					$available_shortcodes_by_tpl['custom_closed_page'][$sh_key] = $sh_data;
				}
			}

			

			global $webinarignition_shortcodes_is_list;
			$webinarignition_shortcodes_is_list = true;



			foreach ($custom_templates as $tpl_id => $tpl_data) {
				$tpl_selected_data = ! empty($webinar_data->{$tpl_id}) ? $webinar_data->{$tpl_id} : '';
				$shortcodes = ! empty($available_shortcodes_by_tpl[$tpl_id]) ? $available_shortcodes_by_tpl[$tpl_id] : array();
				$tpl_data_help = isset($tpl_data['help']) ? $tpl_data['help'] : '';
				webinarignition_display_template_dropdown_options(
					$webinar_data,
					$input_get['id'],
					$tpl_selected_data,
					$tpl_data['title'],
					$tpl_id,
					$tpl_data_help,
					$pages_options,
					$tpl_data['params'],
					$shortcodes,
					esc_html__('-- select page --', 'webinar-ignition')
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