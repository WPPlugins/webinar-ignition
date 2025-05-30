<!-- ON AIR AREA -->
<?php 
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
?>
<div id="onairTab" style="display:none;" class="consoleTabs">
	<div class="statsDashbord">
		<div class="statsTitle statsTitle-Air">
			<div class="statsTitleIcon">
				<i class="icon-microphone icon-2x"></i>
			</div>

			<div class="statsTitleCopy">
				<h2><?php 
esc_html_e( 'On Air', 'webinar-ignition' );
?></h2>
				<p><?php 
esc_html_e( 'Manage the live broadcasting message to live viewers...', 'webinar-ignition' );
?></p>
			</div>

			<br clear="left" />
		</div>
	</div>

	<div class="innerOuterContainer">
		<div class="innerContainer">
			<div class="airSwitch">
				<div class="airSwitchLeft">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'On Air Broadcast Switch', 'webinar-ignition' );
?></span>
						<?php 
wiShowTooltip( 'If set to ON, the message/html below will appear under the webinar (instantly) for people on the webinar' );
?>
					</div>
				</div>

				<div class="airSwitchRight">
					<p class="field switch">
						<input type="hidden" id="airToggle" value="
						<?php 
if ( !isset( $webinar_data->air_toggle ) || empty( $webinar_data->air_toggle ) || 'on' === $webinar_data->air_toggle ) {
    echo 'on';
} else {
    echo esc_html( $webinar_data->air_toggle );
}
?>
						">
						<label for="radio1" class="cb-enable 
						<?php 
if ( !isset( $webinar_data->air_toggle ) || empty( $webinar_data->air_toggle ) || $webinar_data->air_toggle == 'on' ) {
    echo 'selected';
}
?>
						"><span><?php 
esc_html_e( 'On', 'webinar-ignition' );
?></span></label>
						<label for="radio2" class="cb-disable 
						<?php 
if ( isset( $webinar_data->air_toggle ) && $webinar_data->air_toggle == 'off' ) {
    echo 'selected';
}
?>
						"><span><?php 
esc_html_e( 'Off', 'webinar-ignition' );
?></span></label>
					</p>
				</div>

				<br clear="all" />
			</div>

		  

			<!-- Ameilia Switch -->
			<div class="airSwitch">
				
				<div class="airSwitchLeft">
					<div class="flex justify-left gap-3">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Display CTA in iFrame', 'webinar-ignition' );
?></span>
						<?php 
// Check if the iframe plugin is activated or not
if ( is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ) ) {
    $tooltip_message = __( 'Display your CTA contents in Iframe using Advanced Iframe plugin.', 'webinar-ignition' );
} else {
    $advanced_iframe_url = sprintf( '<a href="%s" target="_blank">%s</a>', esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' ) ), esc_html__( 'Advanced iFrame', 'webinar-ignition' ) );
    $tooltip_message = sprintf( 
        /* translators: %s: URL to Advanced IFrame plugin */
        __( 'Does your CTA content contain scripts or does it not load and look good? Then you can display your CTA content in an Iframe. To enable this feature, you need to install and activate the free "%s" plugin.', 'webinar-ignition' ),
        wp_kses( $advanced_iframe_url, array(
            'a' => array(
                'href'   => array(),
                'target' => array(),
            ),
        ) )
     );
}
wiShowTooltip( $tooltip_message );
?>
					</div>
				</div>



			<?php 
if ( is_plugin_active( 'advanced-iframe/advanced-iframe.php' ) || is_plugin_active( 'advanced-iframe-pro/advanced-iframe-pro.php' ) ) {
    ?>
				<div class="airSwitchRight">
					<p class="field switch ameliaSwitch">
						<input type="hidden" id="isAdvaceIframeActive" value="1" />
						<input type="hidden" id="airAmeliaToggle" value="<?php 
    if ( !isset( $webinar_data->air_amelia_toggle ) || empty( $webinar_data->air_amelia_toggle ) || 'on' === $webinar_data->air_toggle ) {
        echo 'on';
    } else {
        echo esc_html( $webinar_data->air_amelia_toggle );
    }
    ?>">
						<label for="radio1" class="cb-enable 
						<?php 
    if ( !isset( $webinar_data->air_amelia_toggle ) || empty( $webinar_data->air_amelia_toggle ) || 'on' === $webinar_data->air_amelia_toggle ) {
        echo 'selected';
    }
    ?>
						"><span><?php 
    esc_html_e( 'On', 'webinar-ignition' );
    ?></span></label>
						<label for="radio2" class="cb-disable 
						<?php 
    if ( isset( $webinar_data->air_amelia_toggle ) && $webinar_data->air_amelia_toggle == 'off' ) {
        echo 'selected';
    }
    ?>
						"><span><?php 
    esc_html_e( 'Off', 'webinar-ignition' );
    ?></span></label>
					</p>
				</div>
				<?php 
} else {
    ?>
				<div class="airSwitchRight">
					<a href="<?php 
    echo esc_url( self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=advanced-iframe' ) );
    ?>" 
						target="_blank" class="wi-advanced-iframe-btn">
						<?php 
    esc_html_e( 'Install Advanced Iframe', 'webinar-ignition' );
    ?>
					</a>
				</div>
				<input type="hidden" id="isAdvaceIframeActive" value="0" />
				<?php 
}
?>

				<br clear="all" />
			</div>

			<div id="wi-notification-overlay" class="wi-notification-overlay wi-hidden"></div>
				<div id="wi-notification-box" class="wi-hidden">
					<div class="wi-notification-content">
						<span id="wi-notification-message"></span>
						<button id="wi-close-notification">Close</button>
					</div>
				</div>

			<div class="airExtraOptions mt-20">
				<span class="airSwitchTitle"><?php 
esc_html_e( 'CTA Position', 'webinar-ignition' );
?></span>
				<span class="airSwitchInfo"><?php 
esc_html_e( 'If you select overlay, CTA section will cover your webinar video.', 'webinar-ignition' );
?></span>
				<div class="PositionRadiosForLiveWebinarCTAs">
					<input class="live_webinar_ctas_position_radios" <?php 
echo ( isset( $webinar_data->live_webinar_ctas_position_radios ) ? checked( $webinar_data->live_webinar_ctas_position_radios, 'overlay', false ) : '' );
?> type="radio" id="OverlayPos" name="cta_position" value="overlay">
					<label class="live_webinar_ctas_position_label" for="OverlayPos">Overlay</label>
					<input class="live_webinar_ctas_position_radios" <?php 
echo ( isset( $webinar_data->live_webinar_ctas_position_radios ) ? checked( $webinar_data->live_webinar_ctas_position_radios, 'outer', false ) : '' );
?> type="radio" id="TabPos" name="cta_position" value="outer">
					<label class="live_webinar_ctas_position_label" for="TabPos">Sidebar</label>
				</div>
			</div>
			<div class="airExtraOptions console-if-outer-container">
				<span class="airSwitchTitle"><?php 
esc_html_e( 'Tab name', 'webinar-ignition' );
?></span>
				<span class="airSwitchInfo"><?php 
esc_html_e( 'This is the tab name that is displayed on the sidebar...', 'webinar-ignition' );
?></span>
				<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_html_e( 'Ex: Default Title', 'webinar-ignition' );
?>" id="air_tab_copy" value="<?php 
echo ( isset( $webinar_data->air_tab_copy ) ? esc_attr( $webinar_data->air_tab_copy ) : '' );
?>">
				<input type="hidden" id="isTabNameAvailable" value="1" />
			</div>
			<div class="airExtraOptions console-if-overlay-container">
				<span class="airSwitchTitle"><?php 
esc_html_e( 'No Tab Name is applicable for sidebar CTA', 'webinar-ignition' );
?></span>
				<input type="hidden" id="isTabNameAvailable" value="0" />
			</div>

			<div class="airEditorArea" style="margin-top: 20px;">
				<?php 
$editor_content = ( isset( $webinar_data->air_html ) ? stripcslashes( $webinar_data->air_html ) : '' );
// added default WordPress editor instead of summernote editor
$content = $editor_content;
// Initial content
$editor_id = 'airCopy_editor';
// Unique ID for the editor
$settings = array(
    'textarea_name' => 'airCopy_textarea',
    'textarea_rows' => 10,
    'tinymce'       => array(
        'toolbar1' => 'styleselect | bold italic underline | fontselect | forecolor | backcolor | bullist numlist | table | link | fullscreen | code | help',
        'toolbar2' => 'alignleft aligncenter alignright alignjustify | outdent indent | hr | insertdatetime | preview | wp_page | wp_more',
        'plugins'  => 'lists, link, image, media, paste, textcolor, fullscreen',
    ),
    'quicktags'     => true,
);
// Generate the editor
?>
				<div class="airExtraOptions">
					<span class="airSwitchTitle">
						<?php 
echo esc_html__( 'CTA Content', 'webinar-ignition' );
?>
					</span>
					<span class="airSwitchInfo">
						<?php 
printf( 
    /* translators: %s is a link to the WebinarIgnition buy page. */
    esc_html__( 'WP by default does not allow the use of iframes in the editor. We managed a workaround in the Ultimate Plus license. %s', 'webinar-ignition' ),
    '<a href="' . esc_url( admin_url( "admin.php?page=webinarignition-dashboard-pricing" ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get license here.', 'webinar-ignition' ) . '</a>'
 );
?>
					</span>
					<span class="airSwitchInfo code-display">
						<p>External services examples:</p>
						<code class="copy-code" data-code='[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?coupon=&billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]'>[advanced_iframe src="https://checkout.freemius.com/plugin/7606/plan/23433/?coupon=&billing_cycle=monthly&hide_coupon=true&trial=paid&affiliate_user_id=0" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]</code>
							<br>
							<br>
						<code class="copy-code" data-code='[advanced_iframe src="https://www.digistore24.com/product/581652?quantity=1&plan=1186021&hide_plans=true" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]'>[advanced_iframe src="https://www.digistore24.com/product/581652?quantity=1&plan=1186021&hide_plans=true" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]</code>
							<br><br>
						<code class="copy-code" data-code='[advanced_iframe src="https://demo.webinarignition.com/checkout/?add-to-cart=296&alg_apply_coupon=50off" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]'>[advanced_iframe src="https://demo.webinarignition.com/checkout/?add-to-cart=296&alg_apply_coupon=50off" width=”100%” height="70vh" transparency="true" use_shortcode_attributes_only=”true” scrolling="auto"]</code>
					</span>
					<span class="airSwitchInfo code-display">
						<a href="https://webinarignition.tawk.help/article/sell-anything-inside-webinar" target="_blank" >WooCommerce sales inside Webinar</a>
					</span>
					<?php 
wp_editor( $content, $editor_id, $settings );
?>
				</div>



				<!-- Code to copy start -->
				<div class="flex items-center gap-3 mt-20 wi-grid-item-heading">
					<svg fill="#000000" height="18px" width="18px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
						viewBox="0 0 512.001 512.001" xml:space="preserve">
						<g>
							<g>
								<path d="M401.809,212.523c-12.295-1.17-24.556,2.892-33.639,11.15c-1.122,1.021-2.186,2.096-3.188,3.217
			c-6.805-12.704-19.329-21.819-33.946-23.214c-12.295-1.17-24.556,2.892-33.639,11.15c-1.122,1.021-2.186,2.096-3.188,3.217
			c-5.941-11.089-16.24-19.443-28.485-22.315c21.223-21.098,33.958-50.2,33.958-81.275C299.681,51.344,248.337,0,185.227,0
			S70.774,51.344,70.774,114.454c0,46.302,28.254,88.244,70.773,105.817v49.155l-31.869,22.764
			c-18.882,13.488-26.638,37.341-19.3,59.353l31.431,94.297c13.193,39.573,50.082,66.162,91.796,66.162h130.862
			c53.354,0,96.76-43.406,96.76-96.76V257.522C441.227,234.396,423.913,214.632,401.809,212.523z M87.361,114.454
			c0-53.963,43.903-97.866,97.866-97.866c53.963,0,97.866,43.903,97.866,97.866c0,37.248-21.382,71.191-54.186,87.594v-21.686
			c21.942-14.579,35.387-39.4,35.387-65.908c0-43.597-35.47-79.067-79.067-79.067c-43.597,0-79.067,35.47-79.067,79.067
			c0,26.506,13.446,51.328,35.387,65.908v21.686C108.745,185.645,87.361,151.701,87.361,114.454z M189.489,70.978
			c-12.296-1.172-24.556,2.89-33.638,11.149c-9.09,8.265-14.304,20.048-14.304,32.327v44.644
			c-11.839-11.626-18.799-27.699-18.799-44.644c0-34.451,28.028-62.479,62.479-62.479c34.451,0,62.479,28.028,62.479,62.479
			c0,16.947-6.96,33.019-18.799,44.645v-43.123C228.908,92.85,211.594,73.084,189.489,70.978z M344.467,495.413H213.604
			c-34.564,0-65.129-22.03-76.059-54.819l-31.431-94.296c-5.022-15.061,0.285-31.381,13.205-40.609l22.228-15.878v72.352
			c0,4.58,3.712,8.294,8.294,8.294c4.581,0,8.294-3.713,8.294-8.294V114.454c0-7.617,3.235-14.927,8.874-20.053
			c5.716-5.197,13.146-7.652,20.906-6.91c13.686,1.304,24.406,13.816,24.406,28.484v175.413c0,4.58,3.712,8.294,8.294,8.294
			c4.581,0,8.294-3.713,8.294-8.294v-53.08c0-7.617,3.235-14.927,8.874-20.053c5.715-5.196,13.137-7.657,20.906-6.91
			c13.685,1.305,24.405,13.817,24.405,28.485v7.325v53.08c0,4.58,3.712,8.294,8.294,8.294s8.294-3.713,8.294-8.294v-53.08
			c0-7.617,3.235-14.927,8.874-20.053c5.715-5.196,13.137-7.657,20.906-6.91c13.685,1.305,24.405,13.817,24.405,28.485V256v53.08
			c0,4.58,3.712,8.294,8.294,8.294s8.294-3.713,8.294-8.294V256c0-7.617,3.234-14.927,8.874-20.053
			c5.715-5.196,13.137-7.657,20.906-6.91c13.685,1.305,24.405,13.817,24.405,28.485V415.24h0.003
			C424.64,459.448,388.675,495.413,344.467,495.413z" />
							</g>
						</g>
					</svg>
					<p class="wi-heading">Button Settings</p>
				</div>



				<div class="flex gap-15 wi-cta-btn-wrap">
					<div class="airExtraOptions">
						<div class="flex justify-left gap-3">
							<span class="airSwitchTitle">
								<?php 
echo esc_html__( 'Text', 'webinar-ignition' );
?>
							</span>
							<?php 
wiShowTooltip( 'This is the text that will be displayed on the call to action button.' );
?>
						</div>
						<input type="text" placeholder="<?php 
esc_html_e( 'Ex: Click Here To Download Your Copy', 'webinar-ignition' );
?>" id="air_btn_copy" value="<?php 
echo ( isset( $webinar_data->air_btn_copy ) ? esc_attr( $webinar_data->air_btn_copy ) : '' );
?>">
					</div>

					<div class="airExtraOptions">
						<div class="flex justify-left gap-3">
							<span class="airSwitchTitle"><?php 
esc_html_e( 'URL', 'webinar-ignition' );
?></span>
							<?php 
wiShowTooltip( 'This is the url the button goes to (leave blank if you don\'t want the button to appear).' );
?>
						</div>

						<input type="text" placeholder="<?php 
esc_html_e( 'Ex: http://yoursite.com/order-now', 'webinar-ignition' );
?>" id="air_btn_url" value="<?php 
echo ( isset( $webinar_data->air_btn_url ) ? esc_url( $webinar_data->air_btn_url ) : '' );
?>">
					</div>
					<div class="airExtraOptions">
						<?php 
$air_btn_color = ( !empty( $webinar_data->air_btn_color ) ? $webinar_data->air_btn_color : '#6BBA40' );
webinarignition_display_color(
    $ID,
    $air_btn_color,
    __( 'Color', 'webinar-ignition' ),
    'air_btn_color',
    __( 'This is the color of the call to action button.', 'webinar-ignition' ),
    '#6BBA40',
    false
);
?>
					</div>
				</div>



				<div class="flex items-center gap-3 mt-20 wi-grid-item-heading">
					<svg fill="#000000" width="18px" height="18px" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
						<path d="M20.485 2.515a.75.75 0 00-1.06 1.06A10.465 10.465 0 0122.5 11c0 2.9-1.174 5.523-3.075 7.424a.75.75 0 001.06 1.061A11.965 11.965 0 0024 11c0-3.314-1.344-6.315-3.515-8.485zm-15.91 1.06a.75.75 0 00-1.06-1.06A11.965 11.965 0 000 11c0 3.313 1.344 6.314 3.515 8.485a.75.75 0 001.06-1.06A10.465 10.465 0 011.5 11c0-2.9 1.174-5.524 3.075-7.425zM8.11 7.11a.75.75 0 00-1.06-1.06A6.98 6.98 0 005 11a6.98 6.98 0 002.05 4.95.75.75 0 001.06-1.061 5.48 5.48 0 01-1.61-3.89 5.48 5.48 0 011.61-3.888zm8.84-1.06a.75.75 0 10-1.06 1.06A5.48 5.48 0 0117.5 11a5.48 5.48 0 01-1.61 3.889.75.75 0 101.06 1.06A6.98 6.98 0 0019 11a6.98 6.98 0 00-2.05-4.949zM14 11a2 2 0 01-1.25 1.855v8.395a.75.75 0 01-1.5 0v-8.395A2 2 0 1114 11z" />
					</svg>
					<p class="wi-heading">Broadcast Message Settings</p>
				</div>
				<!-- Broadcast Message Settings -->
				<div class="grid gap-15 wi-cta-btn-wrap wi-broadcast-wrap">
					<div class="airExtraOptions console-if-overlay-container">
						<div class="flex justify-left gap-3">
							<span class="airSwitchTitle"><?php 
esc_html_e( ' Background Transparency', 'webinar-ignition' );
?></span>
							<?php 
wiShowTooltip( 'Set BG transparancy from 0 to 100, where 100 - totally transparent' );
?>
						</div>


						<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set BG transparancy from 0 to 100, where 100 - totally transparent', 'webinar-ignition' );
?></span> -->
						<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_attr_e( 'Ex: 10', 'webinar-ignition' );
?>" id="air_broadcast_message_bg_transparency" value="<?php 
echo ( isset( $webinar_data->air_broadcast_message_bg_transparency ) ? esc_attr( stripcslashes( $webinar_data->air_broadcast_message_bg_transparency ) ) : '0' );
?>">
					</div>
					<div class="airExtraOptions console-if-overlay-container">

						<div class="flex justify-left gap-3">
							<span class="airSwitchTitle"><?php 
esc_html_e( 'Width', 'webinar-ignition' );
?></span>
							<?php 
wiShowTooltip( 'Set maximum width for default CTA section. Left blank or set 0 if you want to set CTA 60% width' );
?>
						</div>


						<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set maximum width for default CTA section. Left blank or set 0 if you want to set CTA 60% width', 'webinar-ignition' );
?></span> -->
						<input type="text" style="margin-top: 10px;" placeholder="<?php 
esc_attr_e( 'Ex: 60%', 'webinar-ignition' );
?>" id="air_broadcast_message_width" value="<?php 
echo ( isset( $webinar_data->air_broadcast_message_width ) ? esc_attr( stripcslashes( $webinar_data->air_broadcast_message_width ) ) : '60%' );
?>">
					</div>
					<div class="airExtraOptions console-if-overlay-container">
						<div class="flex justify-left gap-3">
							<span class="airSwitchTitle"><?php 
esc_html_e( 'Alignment', 'webinar-ignition' );
?></span>

							<?php 
wiShowTooltip( 'Set alignment for default CTA section. If not selected then center will be the default option.' );
?>
						</div>


						<!-- <span class="airSwitchInfo"><?php 
esc_html_e( 'Set alignment for default CTA section. If not selected then center will be the default option.', 'webinar-ignition' );
?></span> -->
						<?php 
include WEBINARIGNITION_PATH . 'templates/notices/go-pro-btn.php';
?>
						<?php 
?>
					</div>
					<div class="airExtraOptions console-if-outer-container grid-col-start grid-col-end-4">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'No width is applicable for sidebar CTA', 'webinar-ignition' );
?></span>
						<input type="hidden" style="margin-top: 10px;" id="air_broadcast_message_width" value="100%">
					</div>
					<div class="airExtraOptions console-if-outer-container grid-col-start grid-col-end-4">
						<span class="airSwitchTitle"><?php 
esc_html_e( 'Broadcast Message Alignment Not Applicable on Sidebar CTA', 'webinar-ignition' );
?></span>
						<input class="live_webinar_ctas_alignment_radios"
							<?php 
checked( ( isset( $webinar_data->live_webinar_ctas_alignment_radios ) ? $webinar_data->live_webinar_ctas_alignment_radios : 'center' ), 'center' );
?>
							type="checkbox" id="centerAlign" name="alignment" value="center">
					</div>
					<!-- Code to copy ends -->


				
			</div>

			
			<!-- Beware to remove html element who have js relation -->
			<div class="airSwitchSaveArea" rel="js-webinar-id" data-webinar-id="<?php 
echo esc_attr( $webinar_data->id );
?>">
				<div class="airSwitchFooterRight" style="margin-bottom: 20px;">
					<button type="button" href="#" id="saveAir" class="small button radius success" style="margin-right:0px;"><i class="icon-save"></i> <span id="saveAirText"><?php 
esc_html_e( 'Save On Air Settings', 'webinar-ignition' );
?></span></button>
				</div>

				<br clear="all" />

			</div>

		</div>
	</div>

</div>
</div>