<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Renders the contents of the email templates settings submenu page
 */
?>
<div class="wrap">
	<div class="row">
		<div class="col-xs-12 col-md-8">
			<h2><?php esc_attr_e( 'WebinarIgnition Email Templates Settings', 'webinar-ignition' ); ?></h2>
		</div>
	</div>

	<?php require_once WEBINARIGNITION_PATH . 'admin/views/setting_tabs.php'; ?>

	<div id="webinarignition-settings-tab" class="container wrap" style="float: left;border: 1px solid #ccd0d4;box-shadow: 0 1px 1px rgba(0,0,0,.04); background: #fff">
		<div class="row wi-email-settings-layout">
			<div class="col-lg-5 col-md-12 col-xs-12 wi-email-settings-col-form">
				<form id="emailSettingsForm" action="" class="form-horizontal" method="post">

					<h4 style="margin-top:45px; margin-bottom:25px; font-weight:bold;"><?php esc_attr_e( 'Email Template Settings', 'webinar-ignition' ); ?></h4>

					<p><?php esc_attr_e( 'This section lets you customize the WebinarIgnition emails.', 'webinar-ignition' ); ?></p>
					<p>
					<strong><?php esc_html_e( 'Note:', 'webinar-ignition' ); ?></strong> <?php esc_attr_e( 'Set the sender name, from email, and reply-to below. For delivery and bounces use a mail plugin such as', 'webinar-ignition' ); ?>
					<a href="<?php echo esc_url( admin_url( 'plugin-install.php?tab=plugin-information&plugin=suremails&TB_iframe=true&width=772&height=665' ) ); ?>" target="_blank"><b><?php esc_html_e( 'SureMail', 'webinar-ignition' ); ?></b></a>
					<?php esc_attr_e( '(recommended). WebinarIgnition sends via wp_mail() only.', 'webinar-ignition' ); ?>
					</p>

					<p><strong><?php esc_attr_e( 'NB: Placeholders will not be replaced in the preview.', 'webinar-ignition' ); ?></strong></p>
					<div id="headerImgSettingsCont">

						<div class="form-group" id="webinarignition_show_email_header_img">
							<label class="col-sm-3 control-label"><?php esc_attr_e( 'Show Header Image In Emails?', 'webinar-ignition' ); ?></label>
							<div class="col-sm-9">
								<button type="button" data-enable="1" class="btn webinarignition_yes_no_switch <?php echo $webinarignition_show_email_header_img ? 'btn-primary' : ''; ?>"><?php esc_attr_e( 'Yes', 'webinar-ignition' ); ?></button>
								<button type="button" data-enable="0" class="btn webinarignition_yes_no_switch <?php echo $webinarignition_show_email_header_img ? '' : 'btn-primary'; ?>"><?php esc_attr_e( 'No', 'webinar-ignition' ); ?></button>
								<input type="hidden" class="form-control" id="webinarignition_yes_no_switch" name="webinarignition_show_email_header_img" value="<?php echo $webinarignition_show_email_header_img ? '1' : '0'; ?>">
							</div>
						</div>

						<div id="show_hide_header_settings" style="display:<?php echo empty( $webinarignition_show_email_header_img ) ? 'none' : 'block'; ?>">

							<div class="form-group">
								<label class="col-sm-3 control-label"><?php esc_attr_e( 'Header Image', 'webinar-ignition' ); ?></label>
								<div class="col-sm-9">
									<input type="text" class="imgUrlField form-control" name="webinarignition_email_logo_url" id="webinarignition_email_logo_url" value="<?php echo esc_html( $webinarignition_email_logo_url ); ?>" placeholder="<?php esc_attr_e( 'Header Image URL', 'webinar-ignition' ); ?>">
									<span class="help-block"><?php esc_attr_e( 'This is your header image url', 'webinar-ignition' ); ?></span>
									<button type="button" class="btn wi_upload_image_btn btn-primary"><?php esc_attr_e( 'Choose Image', 'webinar-ignition' ); ?></button> 
									<button type="button" class="btn wi_delete_image_btn btn-danger" style="display:<?php echo empty( $webinarignition_email_logo_url ) ? 'none' : 'inline'; ?>"><?php esc_attr_e( 'Delete Image', 'webinar-ignition' ); ?></button>
								</div>
							</div>


							<div class="form-group">
								<label class="col-sm-3 control-label"><?php esc_attr_e( 'Header Image Alignment', 'webinar-ignition' ); ?></label>
								<div class="col-sm-9">

									<div class="wi-email-radio-group" id="header_img_algnmnt">
										<label class="wi-email-radio-choice">
											<input type="radio" class="header_img_algnmnt" <?php echo ( ! empty( $header_img_algnmnt ) && 'left' === $header_img_algnmnt ) ? 'checked' : ''; ?> name="header_img_algnmnt" value="left">
											<?php esc_html_e( 'Left', 'webinar-ignition' ); ?>
										</label>
										<label class="wi-email-radio-choice">
											<input type="radio" class="header_img_algnmnt" <?php echo ( empty( $header_img_algnmnt ) || 'none' === $header_img_algnmnt ) ? 'checked' : ''; ?> name="header_img_algnmnt" value="none">
											<?php esc_html_e( 'Center', 'webinar-ignition' ); ?>
										</label>
										<label class="wi-email-radio-choice">
											<input type="radio" class="header_img_algnmnt" <?php echo ( ! empty( $header_img_algnmnt ) && 'right' === $header_img_algnmnt ) ? 'checked' : ''; ?> name="header_img_algnmnt" value="right">
											<?php esc_html_e( 'Right', 'webinar-ignition' ); ?>
										</label>
									</div>

								</div>
							</div>

							<div class="form-group">
								<label class="col-sm-3 control-label"><?php esc_attr_e( 'Enable max-width on header image?', 'webinar-ignition' ); ?></label>
								<div class="col-sm-9">
									<input type="checkbox" name="webinarignition_enable_header_img_max_width" id="webinarignition_enable_header_img_max_width" <?php echo ( 'yes' === $webinarignition_enable_header_img_max_width ) ? 'checked' : ''; ?> value="yes">
								</div>
							</div>


							<div id="enable_header_img_max_width_div" class="form-group" style="display:<?php echo empty( $webinarignition_enable_header_img_max_width ) ? 'none' : 'block'; ?>">
								<label class="col-sm-3 control-label"><?php esc_attr_e( 'Max-width', 'webinar-ignition' ); ?></label>
								<div class="col-sm-9">
									<input type="number" class="form-control" name="webinarignition_email_logo_max_width" id="webinarignition_email_logo_max_width" value="<?php echo esc_attr( $webinarignition_email_logo_max_width ); ?>">
								</div>
							</div>


						</div>

					</div>


					<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_site_uses_block_theme ) ) : ?>
					<div class="form-group wi-email-theme-colors-bar-row">
						<div class="col-sm-3"></div>
						<div class="col-sm-9">
							<div class="wi-email-theme-colors-bar">
								<button type="button" id="wi-email-apply-site-editor-colors" class="button button-secondary"><?php esc_html_e( 'Use Site Editor colors', 'webinar-ignition' ); ?></button>
								<label class="wi-email-sync-site-editor-colors-label">
									<input type="checkbox" name="webinarignition_email_sync_site_editor_colors" id="webinarignition_email_sync_site_editor_colors" value="1" <?php checked( ! empty( $wi_email_sync_site_editor_colors ) ); ?> />
									<?php esc_html_e( 'Keep email colors in sync with Site Editor', 'webinar-ignition' ); ?>
								</label>
								<p class="description wi-email-theme-colors-hint">
									<?php esc_html_e( 'Colors come from Site Editor → Styles.', 'webinar-ignition' ); ?>
									<a href="<?php echo esc_url( $wi_email_site_editor_styles_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Styles', 'webinar-ignition' ); ?></a>
								</p>
								<p class="description wi-email-theme-colors-sync-paused" id="wi-email-theme-colors-sync-paused" style="display:none;"><?php esc_html_e( 'Manual edit: sync paused.', 'webinar-ignition' ); ?></p>
							</div>
						</div>
					</div>
					<?php elseif ( empty( $wi_site_uses_block_theme ) ) : ?>
					<div class="form-group wi-email-theme-colors-bar-row">
						<div class="col-sm-3"></div>
						<div class="col-sm-9">
							<p class="description wi-email-theme-colors-hint">
								<?php esc_html_e( 'Your site uses a classic theme (not FSE). WebinarIgnition still applies FSE-style colors to registration pages, emails, and shortcodes. Set email colors here. Pages and shortcodes use the same WebinarIgnition palette.', 'webinar-ignition' ); ?>
							</p>
						</div>
					</div>
					<?php else : ?>
					<div class="form-group wi-email-theme-colors-bar-row">
						<div class="col-sm-3"></div>
						<div class="col-sm-9">
							<p class="description wi-email-theme-colors-hint">
								<?php esc_html_e( 'Site Editor color palette is not available on this theme. Open Styles to configure colors.', 'webinar-ignition' ); ?>
								<a href="<?php echo esc_url( $wi_email_site_editor_styles_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Styles', 'webinar-ignition' ); ?></a>
							</p>
						</div>
					</div>
					<?php endif; ?>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Background color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_email_background_color" id="webinarignition_email_background_color" value="<?php echo ! empty( $webinarignition_email_background_color ) ? esc_html( $webinarignition_email_background_color ) : '#ffffff'; ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_email_background_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>


					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Headings color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_headings_color" id="webinarignition_headings_color" value="<?php echo ! empty( $webinarignition_headings_color ) ? esc_html( $webinarignition_headings_color ) : '#ffffff'; ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_headings_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>



					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Heading background color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_heading_background_color" id="webinarignition_heading_background_color" value="<?php echo ! empty( $webinarignition_heading_background_color ) ? esc_html( $webinarignition_heading_background_color ) : '#000000'; ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_heading_background_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>


					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Heading text color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_heading_text_color" id="webinarignition_heading_text_color" value="<?php echo esc_html( $webinarignition_heading_text_color ); ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_heading_text_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>


					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Heading font size', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="number" class="form-control wi-email-site-editor-sync-field" name="webinarignition_heading_font_size" id="webinarignition_heading_font_size" value="<?php echo ! empty( $webinarignition_heading_font_size ) ? esc_html( $webinarignition_heading_font_size ) : '22'; ?>">
						</div>
					</div>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Body Background color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_email_body_background_color" id="webinarignition_email_body_background_color" value="<?php echo ! empty( $webinarignition_email_body_background_color ) ? esc_html( $webinarignition_email_body_background_color ) : '#ededed'; ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_email_body_background_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>


					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Text color', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control color_picker" name="webinarignition_email_text_color" id="webinarignition_email_text_color" value="<?php echo ! empty( $webinarignition_email_text_color ) ? esc_html( $webinarignition_email_text_color ) : '#3f3f3f'; ?>">
						
							<?php if ( ! empty( $wi_email_theme_colors_available ) && ! empty( $wi_email_theme_palette ) ) {
								wi_email_render_palette_swatches_for_field( 'webinarignition_email_text_color', $wi_email_theme_palette );
							} ?>
</div>
					</div>


					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Body text font family', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control wi-email-site-editor-sync-field" name="webinarignition_email_font_family" id="webinarignition_email_font_family" value="<?php echo esc_attr( $webinarignition_email_font_family ); ?>">
							<span class="help-block"><?php esc_attr_e( 'Synced from Site Editor → Styles → Typography when sync is on.', 'webinar-ignition' ); ?></span>
						</div>
					</div>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Body text font size', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="number" class="form-control wi-email-site-editor-sync-field" name="webinarignition_email_font_size" id="webinarignition_email_font_size" value="<?php echo ! empty( $webinarignition_email_font_size ) ? esc_html( $webinarignition_email_font_size ) : '14'; ?>">
						</div>
					</div>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Body text line-height', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control wi-email-site-editor-sync-field" name="webinarignition_body_text_line_height" id="webinarignition_body_text_line_height" value="<?php echo esc_html( $webinarignition_body_text_line_height ); ?>">
							<span class="help-block"><?php esc_attr_e( "Example values: 'normal', '1.6', '80%', '200%'", 'webinar-ignition' ); ?></span>
						</div>
					</div>

					<!-- Adding Fields For From Name & From Email below -->
					<!-- @todo confirm about language translation of labels -->
					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'From Name', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="text" class="form-control" name="webinarignition_email_templates_from_name" id="webinarignition_email_templates_from_name" value="<?php echo esc_attr( $webinarignition_email_templates_from_name ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name', 'display' ) ); ?>">
							<span class="help-block"><?php echo esc_html( sprintf( /* translators: %s: default sender name */ __( 'Leave blank to use the WordPress default: %s', 'webinar-ignition' ), get_bloginfo( 'name', 'display' ) ) ); ?></span>
						</div>
					</div>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'From Email', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="email" class="form-control" name="webinarignition_email_templates_from_email" id="webinarignition_email_templates_from_email" value="<?php echo esc_attr( $webinarignition_email_templates_from_email ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
							<span class="help-block"><?php echo esc_html( sprintf( /* translators: %s: default sender email */ __( 'Leave blank to use the WordPress default: %s', 'webinar-ignition' ), get_option( 'admin_email' ) ) ); ?></span>
<?php if ( function_exists( 'wi_mail_resolve_effective_from' ) ) : $wi_effective_from = wi_mail_resolve_effective_from(); ?>
							<p class="description" style="margin-top:8px;"><?php echo esc_html( sprintf( /* translators: %1$s: sender name, %2$s: sender email */ __( 'Currently sending as: %1$s <%2$s>', 'webinar-ignition' ), $wi_effective_from['name'], $wi_effective_from['email'] ) ); ?></p>
<?php endif; ?>
<?php
$wi_from_override = function_exists( 'wi_mail_effective_from_override_notice' ) ? wi_mail_effective_from_override_notice() : null;
if ( is_array( $wi_from_override ) ) :
	$wi_override_fields = array();
	if ( ! empty( $wi_from_override['force_name'] ) ) {
		$wi_override_fields[] = __( 'sender name', 'webinar-ignition' );
	}
	if ( ! empty( $wi_from_override['force_email'] ) ) {
		$wi_override_fields[] = __( 'sender email', 'webinar-ignition' );
	}
	if ( ! empty( $wi_override_fields ) ) :
		$wi_override_template = ( 2 === count( $wi_override_fields ) )
			? __( '%1$s forces the %2$s, so the two fields above have no effect.', 'webinar-ignition' )
			: __( '%1$s forces the %2$s, so the field above has no effect.', 'webinar-ignition' );
		?>
<p class="description" style="margin-top:4px;">
	<?php
	echo esc_html( sprintf(
		/* translators: %1$s: mail plugin name, %2$s: comma-separated forced fields (sender name, sender email) */
		$wi_override_template,
		$wi_from_override['label'],
		implode( ', ', $wi_override_fields )
	) );
	if ( '' !== $wi_from_override['settings_url'] ) {
		printf(
			' <a href="%s">%s</a>',
			esc_url( $wi_from_override['settings_url'] ),
			esc_html( sprintf(
				/* translators: %s: mail plugin name */
				__( 'Open %s settings', 'webinar-ignition' ),
				$wi_from_override['label']
			) )
		);
	}
	?>
</p>
	<?php endif; ?>
<?php endif; ?>
						</div>
					</div>

					<div class="form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Reply-To Email', 'webinar-ignition' ); ?> <span class="description"><?php esc_html_e( '(optional)', 'webinar-ignition' ); ?></span></label>
						<div class="col-sm-9">
							<input type="email" class="form-control" name="webinarignition_email_templates_reply_to" id="webinarignition_email_templates_reply_to" value="<?php echo esc_attr( isset( $webinarignition_email_templates_reply_to ) ? $webinarignition_email_templates_reply_to : '' ); ?>">
							<span class="help-block"><?php esc_html_e( 'Replies go here when set. Leave empty to omit Reply-To.', 'webinar-ignition' ); ?></span>
						</div>
					</div>

					<div class="form-group wi-email-signature-form-group">
						<label class="col-sm-3 control-label"><?php esc_attr_e( 'Email Signature', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9 wi-email-signature-editor-wrap">
							<?php wp_editor( $webinarignition_email_signature, 'webinarignition_email_signature', $wp_editor_settings ); ?>
						</div>
					</div>
					<div class="form-group">
						<label
							class="col-sm-3 control-label"><?php esc_attr_e( 'Add unsubscribe links in mail?', 'webinar-ignition' ); ?></label>
						<div class="col-sm-9">
							<input type="checkbox" id="webinarignition_unsubscribe_links"
								name="webinarignition_unsubscribe_links"
								value="1" <?php checked( 1 === absint($webinarignition_unsubscribe_links), true ); ?>>
						</div>
					</div>

					<input type="hidden" name="submit-webinarignition-email-templ-settings" value="1">
					<p>
						<?php submit_button( __( 'Save', 'webinar-ignition' ), 'primary', 'submit-webinarignition-template-settings', false ); ?>
					</p>

					<?php wp_nonce_field( 'webinarignition-template-settings-save', 'webinarignition-template-settings-save-nonce' ); ?>
				</form>
			</div>
			<div class="col-lg-7 col-md-12 col-xs-12 wi-email-settings-col-preview wi-email-preview-dock" id="wi-email-preview-dock">
				<div id="wi-email-live-preview-panel">
					<div class="wi-email-preview-panel-head">
						<div>
							<h4 style="margin-top:45px; margin-bottom:15px; font-weight:bold;"><?php esc_attr_e( 'Live preview', 'webinar-ignition' ); ?></h4>
							<p class="description" style="margin-bottom:0;"><?php esc_attr_e( 'Updates as you change settings. Placeholders are not replaced.', 'webinar-ignition' ); ?></p>
						<p class="description" style="margin-bottom:12px;"><?php esc_html_e( 'Use {LINK} or {LINK:Your text} for the join button. Colors follow Site Editor sync.', 'webinar-ignition' ); ?></p>
						</div>
						<div class="wi-email-preview-device-switch" role="group" aria-label="<?php esc_attr_e( 'Preview device', 'webinar-ignition' ); ?>">
							<button type="button" class="wi-email-preview-device-btn is-active" data-wi-preview-device="desktop" aria-pressed="true" title="<?php esc_attr_e( 'Desktop', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-desktop" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Desktop', 'webinar-ignition' ); ?></span>
							</button>
							<button type="button" class="wi-email-preview-device-btn" data-wi-preview-device="mobile" aria-pressed="false" title="<?php esc_attr_e( 'Mobile', 'webinar-ignition' ); ?>">
								<span class="dashicons dashicons-smartphone" aria-hidden="true"></span>
								<span class="screen-reader-text"><?php esc_html_e( 'Mobile', 'webinar-ignition' ); ?></span>
							</button>
						</div>
					</div>
					<div id="wi-email-live-preview-viewport" class="wi-email-preview-view-desktop">
						<iframe id="wi-email-live-preview-frame" title="<?php esc_attr_e( 'Email template live preview', 'webinar-ignition' ); ?>" sandbox="allow-same-origin" srcdoc="<?php echo isset( $wi_email_live_preview_html ) ? esc_attr( $wi_email_live_preview_html ) : ''; ?>"></iframe>
					</div>
					<p style="margin-top:12px;"><a href="#" id="wi-email-open-full-preview" data-preview-url="<?php echo esc_attr( wp_nonce_url( admin_url( '?preview-webinarignition-template=true' ), 'preview-mail' ) ); ?>"><?php esc_attr_e( 'Open full preview in new tab', 'webinar-ignition' ); ?></a></p>
					<div class="wi-email-test-mail-block">
						<label class="wi-email-test-mail-label" for="wi-email-test-mail-recipient"><?php esc_html_e( 'Send test email', 'webinar-ignition' ); ?></label>
						<div class="wi-email-test-mail-row">
							<input type="email" class="form-control wi-email-test-mail-recipient" id="wi-email-test-mail-recipient" name="wi_email_test_recipient" value="<?php echo esc_attr( $wi_email_test_recipient ); ?>">
							<button type="button" class="button button-secondary" id="wi-email-send-test-mail"><?php esc_html_e( 'Send test mail', 'webinar-ignition' ); ?></button>
						</div>
						<p class="description"><?php esc_html_e( 'Sends the current template (including unsaved changes). Defaults to your account email. You can change it.', 'webinar-ignition' ); ?></p>
						<p class="wi-email-test-mail-status description" id="wi-email-test-mail-status" aria-live="polite"></p>
					</div>
				</div>
			</div>
		</div>
		<button type="button" id="wi-email-preview-fab" class="wi-email-preview-fab" aria-expanded="false" aria-controls="wi-email-preview-overlay">
			<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
			<span class="wi-email-preview-fab-label"><?php esc_html_e( 'Preview', 'webinar-ignition' ); ?></span>
		</button>
		<div id="wi-email-preview-overlay" class="wi-email-preview-overlay" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="wi-email-preview-overlay-title">
			<button type="button" class="wi-email-preview-overlay-backdrop" aria-label="<?php esc_attr_e( 'Close preview', 'webinar-ignition' ); ?>"></button>
			<div class="wi-email-preview-overlay-sheet">
				<div class="wi-email-preview-overlay-header">
					<h2 id="wi-email-preview-overlay-title"><?php esc_html_e( 'Live preview', 'webinar-ignition' ); ?></h2>
					<button type="button" class="wi-email-preview-overlay-close" aria-label="<?php esc_attr_e( 'Close preview', 'webinar-ignition' ); ?>">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
					</button>
				</div>
				<div class="wi-email-preview-overlay-body" id="wi-email-preview-overlay-body"></div>
			</div>
		</div>
	</div>
</div>
