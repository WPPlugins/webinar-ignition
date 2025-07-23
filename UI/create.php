<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
?>
<div id="listapps" class="createWrapper wi-create-wrapper">

	<div id="appHeader" class="dashHeaderListing" style="display: none;">
		<span><i class="icon-edit" style="margin-right: 5px;"></i> <?php 
esc_html_e( 'Create a New LIVE Webinar', 'webinar-ignition' );
?>:</span>
	</div>

	<div id="formArea" class="createWebinar wi-create-webinar">

		<div class="weCreateLeft wi-create-left">









			<div class="weCreateExtraSettings wi-create-extra-settings">


				<div class="weCreateTitle wi-create-title-wrap">

					<div class="weCreateTitleIcon">
						<!-- <i class="icon-arrow-right icon-3x weCreateTitleIconI"></i> -->
						<i class="icon-share-sign icon-3x"></i>
					</div>
					<div class="weCreateTitleCopy">
						<span class="weCreateTitleHeadline"><?php 
esc_html_e( 'Create New Webinar', 'webinar-ignition' );
?></span>
						<span class="weCreateTitleSubHeadline wi-create-title-sub-headline"><?php 
esc_html_e( 'Here you can set up a new webinar...', 'webinar-ignition' );
?></span>
					</div>


					<br clear="both" />


				</div>

				<div class="wi-create-left-form-wrap">



					<!-- <span style="font-weight:normal;"><?php 
esc_html_e( 'Select the webinar type...', 'webinar-ignition' );
?></span> -->
					<div class="wi-input-wrap">
						<div class="createTitleCopy1 flex gap-5 items-center"><svg fill="#000000" height="18px" width="18px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
								viewBox="0 0 512 512" xml:space="preserve">
								<g>
									<g>
										<path d="M486.4,64H25.6C11.46,64,0,75.46,0,89.6v256c0,14.14,11.46,25.6,25.6,25.6h213.333v51.2H153.6V448h204.8v-25.6h-93.867
			v-51.2H486.4c14.14,0,25.6-11.46,25.6-25.6v-256C512,75.46,500.54,64,486.4,64z M486.4,345.6H25.6v-256h460.8V345.6z" />
									</g>
								</g>
							</svg> <span> Select Webinar Type</span> </div>
						<select class="inputField inputFieldDash2" name="cloneapp" id="cloneapp" autocomplete="off">
							<optgroup label="<?php 
echo esc_attr__( 'Create New', 'webinar-ignition' );
?>">
								<option value="auto"><?php 
echo esc_html__( 'Evergreen', 'webinar-ignition' );
?></option>
								<option value="new"><?php 
echo esc_html__( 'Live', 'webinar-ignition' );
?></option>
								<option value="import"><?php 
echo esc_html__( 'Import', 'webinar-ignition' );
?></option>
							</optgroup>
							<optgroup label="<?php 
echo esc_attr__( 'copy', 'webinar-ignition' );
?>">
								<?php 
global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
$templates = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_db_name}" ), ARRAY_A );
foreach ( $templates as $template ) {
    $name = stripslashes( $template['appname'] );
    $id = stripslashes( $template['ID'] );
    $webinar_data_to_clone = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    $webinar_to_clone_type = ( isset( $webinar_data_to_clone->webinar_date ) && $webinar_data_to_clone->webinar_date === 'AUTO' ? 'AUTO' : 'live' );
    echo "<option value='" . esc_attr( $id ) . "'>" . esc_html( $name ) . "</option>";
}
$current_user = wp_get_current_user();
$current_user_first_name = ( $current_user->user_firstname ? $current_user->user_firstname : '' );
$current_user_last_name = ( $current_user->user_lastname ? $current_user->user_lastname : '' );
$current_user_name = ( $current_user->user_firstname && $current_user->user_lastname ? $current_user_first_name . ' ' . $current_user_last_name : $current_user->display_name );
$tzstring = get_option( 'timezone_string' );
$date_formats = array(
    __( 'F j, Y', 'webinar-ignition' ),
    'Y-m-d',
    'm/d/Y',
    'd/m/Y'
);
$default_date_format = $date_formats[0];
$time_formats = array('g:i a', 'g:i A', 'H:i');
$time_format = $time_formats[0];
?>
							</optgroup>
						</select>
						<p class="createTitleCopy2"><?php 
esc_html_e( 'You can create a live webinar, an automated webinar or a copy of a webinar.', 'webinar-ignition' );
?></p>
					</div>


					<!-- <span style="font-weight:normal;"><?php 
// echo esc_html__('Give your new webinar a name / pretty url...','webinar-ignition');
?></span> -->

					<div class="wi-input-wrap mt-20">
						<div class="createTitleCopy1 flex gap-1 items-center">
							<svg width="18px" height="18px" viewBox="-5 0 32 32" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:sketch="http://www.bohemiancoding.com/sketch/ns">

								<title>microphone</title>
								<desc>Created with Sketch Beta.</desc>
								<defs>

								</defs>
								<g id="Page-1" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd" sketch:type="MSPage">
									<g id="Icon-Set" sketch:type="MSLayerGroup" transform="translate(-105.000000, -307.000000)" fill="#000000">
										<path d="M111,314 C111,311.238 113.239,309 116,309 C118.761,309 121,311.238 121,314 L121,324 C121,326.762 118.761,329 116,329 C113.239,329 111,326.762 111,324 L111,314 L111,314 Z M116,331 C119.866,331 123,327.866 123,324 L123,314 C123,310.134 119.866,307 116,307 C112.134,307 109,310.134 109,314 L109,324 C109,327.866 112.134,331 116,331 L116,331 Z M127,326 L125,326 C124.089,330.007 120.282,333 116,333 C111.718,333 107.911,330.007 107,326 L105,326 C105.883,330.799 110.063,334.51 115,334.955 L115,337 L114,337 C113.448,337 113,337.448 113,338 C113,338.553 113.448,339 114,339 L118,339 C118.552,339 119,338.553 119,338 C119,337.448 118.552,337 118,337 L117,337 L117,334.955 C121.937,334.51 126.117,330.799 127,326 L127,326 Z" id="microphone" sketch:type="MSShapeGroup">

										</path>
									</g>
								</g>
							</svg><span>
								<?php 
echo esc_html__( 'Webinar Name', 'webinar-ignition' );
?></span>
						</div>
						<input class="inputField inputFieldDash2" placeholder="<?php 
echo esc_attr__( 'Webinar Name', 'webinar-ignition' );
?>" type="text" name="appname" id="appname" value="">

						<p class="createTitleCopy2"><?php 
echo esc_html__( 'Name will be also used for pretty url. ie:', 'webinar-ignition' );
?> <b><?php 
echo esc_html__( 'http://yoursite.com/webinar-name', 'webinar-ignition' );
?></b></p>
					</div>

					<div class="wi-input-wrap">

						<div id="webinar_language">

							<div class="flex justify-between items-center">
								<p class="createTitleCopy1 flex items-center gap-5">

									<svg width="18px" height="18px" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
										<path d="M8 15H3.5A2.502 2.502 0 0 1 1 12.5v-9A2.502 2.502 0 0 1 3.5 1h9A2.502 2.502 0 0 1 15 3.5V8h-1V3.5A1.502 1.502 0 0 0 12.5 2h-9A1.502 1.502 0 0 0 2 3.5v9A1.502 1.502 0 0 0 3.5 14H8zm-.038-4.811a9.77 9.77 0 0 1-3.766 1.796l-.242-.97a8.816 8.816 0 0 0 3.282-1.532A9.264 9.264 0 0 1 4.888 5H4V4h3.279l-.544-.544.707-.707L8.692 4H12v1h-.914A9.836 9.836 0 0 1 9.78 8.152a3.853 3.853 0 0 0-1.82 2.037zm.032-1.383A8.167 8.167 0 0 0 10.058 5H5.922a8.18 8.18 0 0 0 2.072 3.806zM23 20.447v-8.894A2.525 2.525 0 0 0 20.484 9h-8.931A2.556 2.556 0 0 0 9 11.553v8.894A2.556 2.556 0 0 0 11.553 23h8.894A2.556 2.556 0 0 0 23 20.447zM20.484 10A1.517 1.517 0 0 1 22 11.516v8.968A1.517 1.517 0 0 1 20.484 22h-8.968A1.517 1.517 0 0 1 10 20.484v-8.968A1.517 1.517 0 0 1 11.516 10zm-2.086 8h-4.796l-1.159 2.23-.886-.46L16 11.215l4.443 8.555-.886.46zm-.52-1L16 13.385 14.122 17z" />
										<path fill="none" d="M0 0h24v24H0z" />
									</svg>

									<span> <?php 
echo esc_html__( 'Webinar Language', 'webinar-ignition' );
?></span>
								</p>

								<div class="h-25 wi-help-icon-wrap relative">
									<svg class="cursor-pointer wi-help-icon" width="20px" height="20px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
										<path fill-rule="evenodd" clip-rule="evenodd" d="M12 19.5C16.1421 19.5 19.5 16.1421 19.5 12C19.5 7.85786 16.1421 4.5 12 4.5C7.85786 4.5 4.5 7.85786 4.5 12C4.5 16.1421 7.85786 19.5 12 19.5ZM12 21C16.9706 21 21 16.9706 21 12C21 7.02944 16.9706 3 12 3C7.02944 3 3 7.02944 3 12C3 16.9706 7.02944 21 12 21ZM12.75 15V16.5H11.25V15H12.75ZM10.5 10.4318C10.5 9.66263 11.1497 9 12 9C12.8503 9 13.5 9.66263 13.5 10.4318C13.5 10.739 13.3151 11.1031 12.9076 11.5159C12.5126 11.9161 12.0104 12.2593 11.5928 12.5292L11.25 12.7509V14.25H12.75V13.5623C13.1312 13.303 13.5828 12.9671 13.9752 12.5696C14.4818 12.0564 15 11.3296 15 10.4318C15 8.79103 13.6349 7.5 12 7.5C10.3651 7.5 9 8.79103 9 10.4318H10.5Z" fill="#000000" />
									</svg>
									<div class="wi-help-content absolute">


										<p class="createTitleCopy2"><a title="<?php 
esc_attr_e( 'Want to overwrite language strings?', 'webinar-ignition' );
?>" href="https://webinarignition.tawk.help/article/overwrite-update_webinar-strings-texts" target="_blank"><?php 
esc_html_e( 'Want to overwrite language strings?', 'webinar-ignition' );
?></a></p>



										<p class="createTitleCopy2"><a title="<?php 
esc_attr_e( 'Want to add a language?', 'webinar-ignition' );
?>" href="https://webinarignition.tawk.help/article/add-language-to-webinarignition" target="_blank"><?php 
esc_html_e( 'Want to add a language?', 'webinar-ignition' );
?></a></p>
									</div>
								</div>

							</div>



							<?php 
$site_url = get_site_url();
$statusCheck = new stdClass();
$statusCheck->switch = 'free';
$statusCheck->slug = 'free';
$statusCheck->licensor = '';
$statusCheck->is_free = 1;
$statusCheck->is_premium = '';
$statusCheck->is_dev = '';
$statusCheck->is_registered = '';
$statusCheck->title = 'Free';
$statusCheck->name = '';
$show_all_live_languages = true;
$show_all_eg_languages = true;
?>
							<input type="hidden" id="wi_segl" name="wi_segl" value="<?php 
esc_attr( ( $show_all_eg_languages ? 1 : 0 ) );
?>" disabled />
							<input type="hidden" id="wi_sll" name="wi_sll" value="<?php 
esc_attr( ( $show_all_live_languages ? 1 : 0 ) );
?>" disabled />

							<?php 
require_once ABSPATH . 'wp-admin/includes/translation-install.php';
$translations = wp_get_available_translations();
$available_languages = webinarignition_get_available_languages();
// Remove the prefixes from each element
$available_languages = array_map( function ( $value ) {
    return str_replace( array('webinarignition-', 'webinar-ignition-'), '', $value );
}, $available_languages );
$available_languages = array_merge( array('en_US'), $available_languages );
$translations = array_merge( array(
    'en_US' => array(
        'native_name' => __( 'English', 'webinar-ignition' ),
    ),
), $translations );
$selected_language = get_locale();
?>
							<select class="inputField inputFieldDash2" id="applang" name="applang" autocomplete="off">
								<?php 
$all_wp_languages = array_keys( wp_get_available_translations() );
?>


								<!-- Fully Translated Section -->
								<optgroup label="Fully Translated">
									<?php 
foreach ( $available_languages as $language ) {
    ?>
										<option value="<?php 
    echo esc_attr( $language );
    ?>" <?php 
    selected( $selected_language, $language, true );
    ?>>
											<?php 
    echo ( isset( $translations[$language] ) ? esc_html( $translations[$language]['native_name'] ) : esc_html( $language ) );
    ?>
										</option>
									<?php 
}
?>
								</optgroup>

								<!-- Date & Time Only Section -->
								<optgroup label="Date & Time Only">
									<?php 
foreach ( $all_wp_languages as $language ) {
    if ( !in_array( $language, $available_languages ) ) {
        ?>
											<option value="<?php 
        echo esc_attr( $language );
        ?>" <?php 
        selected( $selected_language, $language, true );
        ?>>
												<?php 
        echo ( isset( $translations[esc_html( $language )] ) ? esc_html( $translations[esc_html( $language )]['native_name'] ) : esc_html( $language ) );
        ?>
											</option>
									<?php 
    }
}
?>
								</optgroup>
							</select>
							<span id="wi_new_webinar_lang_select" class="spinner wi-spinner"></span>
							<p class="createTitleCopy2"><?php 
esc_html_e( 'You can choose your preferred language for internationalization.', 'webinar-ignition' );
?></p>

						</div>




						<div class="wi-input-wrap mt-20">
							<div class="createTitleCopy1 flex items-center gap-5">

								<svg height="18px" width="18px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
									viewBox="0 0 490.175 490.175" xml:space="preserve">
									<g>
										<g>
											<path id="XMLID_698_" style="fill:#94A4A4;" d="M221.675,167.838h17.8c2.8,14.2,8.4,27.3,16.1,38.9l-12.6,12.6
			c-4.5,4.5-4.5,11.8,0,16.3l13.7,13.7c4.5,4.5,11.8,4.5,16.3,0l12.6-12.6c11.6,7.8,24.8,13.3,38.9,16.1v17.8
			c0,6.4,5.2,11.5,11.5,11.5h19.4c6.4,0,11.5-5.2,11.5-11.5v-17.8c14.2-2.8,27.3-8.4,38.9-16.1l12.6,12.6c4.5,4.5,11.8,4.5,16.3,0
			l13.7-13.7c4.5-4.5,4.5-11.8,0-16.3l-12.6-12.6c7.8-11.6,13.3-24.8,16.1-38.9h17.8c6.4,0,11.5-5.2,11.5-11.5v-19.3
			c0-6.4-5.2-11.5-11.5-11.5h-17.8c-2.8-14.2-8.4-27.3-16.1-38.9l12.6-12.6c4.5-4.5,4.5-11.8,0-16.3l-13.8-13.7
			c-4.5-4.5-11.8-4.5-16.3,0l-12.6,12.6c-11.6-7.8-24.8-13.3-38.9-16.1v-17.8c0-6.4-5.2-11.5-11.5-11.5h-19.4
			c-6.4,0-11.5,5.2-11.5,11.5v17.8c-14.2,2.8-27.3,8.4-38.9,16.1l-12.5-12.6c-4.5-4.5-11.8-4.5-16.3,0l-13.7,13.7
			c-4.5,4.5-4.5,11.8,0,16.3l12.6,12.6c-7.8,11.6-13.3,24.8-16.1,38.9h-17.8c-6.4,0-11.5,5.2-11.5,11.5v19.4
			C210.175,162.738,215.275,167.838,221.675,167.838z M345.575,97.638c27.1,0,49.1,22,49.1,49.1s-22,49.1-49.1,49.1
			s-49.1-22-49.1-49.1S318.475,97.638,345.575,97.638z" />
											<path style="fill:#2C2F33;" d="M346.275,380.538c-1.4,3.5-5.4,5.1-8.8,3.7l-22.6-9.4c-4-1.7-8.6-0.3-11,3.3
			c-10.2,15.3-23.2,28.3-38.5,38.5c-3.6,2.4-5,7-3.3,11l9.3,22.6c1.4,3.4-0.2,7.4-3.7,8.8l-24.6,10.3c-3.4,1.4-7.4-0.2-8.8-3.7
			l-9.4-22.6c-1.7-4-5.9-6.3-10.1-5.4c-18,3.6-36.3,3.6-54.4,0c-4.2-0.8-8.5,1.4-10.1,5.4l-9.4,22.6c-1.4,3.4-5.4,5.1-8.8,3.7
			l-24.6-10.2c-1.7-0.7-3-2-3.7-3.7s-0.7-3.5,0-5.2l9.4-22.6c1.7-4,0.3-8.6-3.3-11c-15.3-10.2-28.3-23.2-38.5-38.5
			c-2.4-3.6-7-5-11-3.3l-22.6,9.4c-3.5,1.4-7.4-0.2-8.8-3.7l-10.2-24.6c-1.4-3.4,0.2-7.4,3.7-8.8l22.6-9.4c4-1.7,6.3-5.9,5.4-10.1
			c-3.6-18-3.6-36.3,0-54.4c0.8-4.2-1.4-8.5-5.4-10.1l-22.6-9.4c-1.7-0.7-3-2-3.7-3.7s-0.7-3.5,0-5.2l10.2-24.6c0.7-1.7,2-3,3.7-3.7
			s3.5-0.7,5.2,0l22.6,9.4c4,1.7,8.6,0.3,11-3.3c10.2-15.3,23.2-28.3,38.5-38.5c3.6-2.4,5-7,3.3-11l-9.4-22.6
			c-0.7-1.7-0.7-3.5,0-5.2s2-3,3.7-3.7l24.6-10.2c3.4-1.4,7.4,0.2,8.8,3.7l9.4,22.6c1.9,4.6,7.2,6.8,11.8,4.9
			c4.6-1.9,6.8-7.2,4.9-11.8l-9.4-22.6c-5.3-12.7-19.8-18.7-32.5-13.5l-24.6,10.2c-6.1,2.5-10.9,7.3-13.5,13.5
			c-2.5,6.1-2.5,12.9,0,19.1l6.6,15.9c-12.6,9.3-23.7,20.4-33.1,33.1l-15.9-6.6c-6.1-2.5-12.9-2.5-19.1,0
			c-6.1,2.5-10.9,7.3-13.5,13.5l-10.2,24.6c-2.5,6.1-2.5,12.9,0,19.1c2.5,6.1,7.3,10.9,13.5,13.5l15.9,6.6
			c-2.4,15.6-2.4,31.2,0,46.8l-15.9,6.6c-12.7,5.3-18.7,19.8-13.5,32.5l10.2,24.3c5.2,12.7,19.8,18.7,32.5,13.5l15.9-6.6
			c9.3,12.6,20.4,23.7,33.1,33.1l-6.6,15.9c-2.5,6.1-2.5,12.9,0,19.1c2.5,6.1,7.3,10.9,13.5,13.5l24.6,10.2
			c12.7,5.2,27.3-0.8,32.5-13.5l6.6-15.9c15.6,2.4,31.2,2.4,46.8,0l6.6,15.9c4,9.6,13.3,15.4,23,15.4c3.2,0,6.4-0.6,9.5-1.9
			l24.6-10.2c12.7-5.3,18.7-19.8,13.5-32.5l-6.6-15.9c12.6-9.3,23.7-20.4,33.1-33.1l15.9,6.6c12.7,5.3,27.3-0.8,32.5-13.5l10.2-24.6
			c2.5-6.1,2.5-12.9,0-19.1c-2.5-6.1-7.3-10.9-13.5-13.5l-22.6-9.4c-4.6-1.9-9.9,0.3-11.8,4.9s0.3,9.9,4.9,11.8l22.6,9.4
			c1.7,0.7,3,2,3.7,3.7s0.7,3.5,0,5.2L346.275,380.538z" />
											<path style="fill:#2C2F33;" d="M187.075,238.538c5,0,9-4.1,9-9.1s-4.1-9-9.1-9c0,0,0,0-0.1,0c-21.4,0.2-41.4,8.6-56.4,23.8
			c-15,15.2-23.2,35.4-23,56.7c0.2,21.4,8.6,41.4,23.8,56.4c15.1,14.9,35,23,56.1,23c0.2,0,0.4,0,0.6,0c21.4-0.2,41.4-8.6,56.4-23.8
			c15-15.2,23.2-35.4,23-56.7c0-5-4.1-9-9.1-9c0,0,0,0-0.1,0c-5,0-9,4.1-9,9.1c0.1,16.5-6.2,32.1-17.8,43.9s-27.1,18.3-43.6,18.4
			c-0.2,0-0.3,0-0.5,0c-16.3,0-31.8-6.3-43.4-17.8c-11.8-11.6-18.3-27.1-18.4-43.6s6.2-32.1,17.8-43.9
			C155.075,245.238,170.575,238.638,187.075,238.538z" />
											<path style="fill:#2C2F33;" d="M469.575,176.938c11.3,0,20.6-9.2,20.6-20.6v-19.3c0-11.3-9.2-20.6-20.6-20.6h-10.5
			c-2.7-10-6.6-19.6-11.8-28.5l7.5-7.5c8-8,8-21.1,0-29.1l-13.7-13.7c-3.9-3.9-9.1-6-14.5-6c-5.5,0-10.7,2.1-14.5,6l-7.5,7.5
			c-9-5.2-18.5-9.2-28.5-11.8v-10.6c0-11.3-9.2-20.6-20.6-20.6h-19.4c-11.3,0-20.6,9.2-20.6,20.6v10.6c-10,2.7-19.6,6.6-28.5,11.8
			l-7.5-7.5c-3.9-3.9-9.1-6-14.5-6c-5.5,0-10.7,2.1-14.5,6l-13.7,13.7c-8,8-8,21.1,0,29.1l7.5,7.5c-5.2,9-9.2,18.5-11.8,28.5h-10.6
			c-11.3,0-20.6,9.2-20.6,20.6v19.4c0,11.3,9.2,20.6,20.6,20.6h10.6c2.7,10,6.6,19.6,11.8,28.5l-7.5,7.5c-8,8-8,21.1,0,29.1
			l13.7,13.7c3.9,3.9,9.1,6,14.5,6c5.5,0,10.7-2.1,14.5-6l7.5-7.5c9,5.2,18.5,9.2,28.5,11.8v10.6c0,11.3,9.2,20.6,20.6,20.6h19.4
			c11.3,0,20.6-9.2,20.6-20.6v-10.7c10-2.7,19.6-6.6,28.5-11.8l7.5,7.5c3.9,3.9,9.1,6,14.5,6c5.5,0,10.7-2.1,14.5-6l13.7-13.7
			c8-8,8-21.1,0-29.1l-7.5-7.5c5.2-9,9.2-18.5,11.8-28.5L469.575,176.938L469.575,176.938z M442.975,166.138
			c-2.5,12.8-7.5,24.8-14.8,35.7c-2.4,3.6-1.9,8.4,1.1,11.4l12.6,12.6c1,1,1,2.5,0,3.5l-13.7,13.7c-0.6,0.6-1.3,0.7-1.7,0.7
			c-0.5,0-1.1-0.1-1.7-0.7l-12.6-12.6c-3.1-3.1-7.9-3.5-11.4-1.1c-10.9,7.3-22.9,12.2-35.7,14.8c-4.2,0.8-7.3,4.6-7.3,8.9v17.8
			c0,1.3-1.1,2.4-2.4,2.4h-19.4c-1.3,0-2.4-1.1-2.4-2.4v-17.8c0-4.3-3.1-8-7.3-8.9c-12.8-2.5-24.8-7.5-35.7-14.8
			c-1.5-1-3.3-1.5-5-1.5c-2.3,0-4.7,0.9-6.4,2.7l-12.6,12.6c-0.6,0.6-1.3,0.7-1.7,0.7c-0.5,0-1.1-0.1-1.7-0.7l-13.7-13.7
			c-1-1-1-2.5,0-3.5l12.6-12.6c3.1-3.1,3.5-7.9,1.1-11.4c-7.3-10.9-12.2-22.9-14.8-35.7c-0.8-4.2-4.6-7.3-8.9-7.3h-17.8
			c-1.3,0-2.4-1.1-2.4-2.4v-19.5c0-1.3,1.1-2.4,2.4-2.4h17.8c4.3,0,8-3.1,8.9-7.3c2.5-12.8,7.5-24.8,14.8-35.7
			c2.4-3.6,1.9-8.4-1.1-11.4l-12.6-12.6c-0.6-0.6-0.7-1.3-0.7-1.7c0-0.5,0.1-1.1,0.7-1.7l13.6-13.8c0.6-0.6,1.3-0.7,1.7-0.7
			c0.5,0,1.1,0.1,1.7,0.7l12.6,12.6c3.1,3.1,7.9,3.5,11.4,1.1c10.9-7.3,22.9-12.2,35.7-14.8c4.2-0.8,7.3-4.6,7.3-8.9v-17.7
			c0-1.3,1.1-2.4,2.4-2.4h19.4c1.3,0,2.4,1.1,2.4,2.4v17.8c0,4.3,3.1,8,7.3,8.9c12.8,2.5,24.8,7.5,35.7,14.8
			c3.6,2.4,8.4,1.9,11.4-1.1l12.6-12.6c0.6-0.6,1.3-0.7,1.7-0.7c0.5,0,1.1,0.1,1.7,0.7l13.7,13.7c1,1,1,2.5,0,3.5l-12.6,12.6
			c-3.1,3.1-3.5,7.9-1.1,11.4c7.3,10.9,12.2,22.9,14.8,35.7c0.8,4.2,4.6,7.3,8.9,7.3h17.8c1.3,0,2.4,1.1,2.4,2.4v19.4
			c0,1.3-1.1,2.4-2.4,2.4h-17.8C447.475,158.838,443.775,161.838,442.975,166.138z" />
											<path style="fill:#2C2F33;" d="M345.675,88.538c-32.1,0-58.1,26.1-58.1,58.1c0,32.1,26.1,58.1,58.1,58.1
			c32.1,0,58.1-26.1,58.1-58.1S377.675,88.538,345.675,88.538z M345.675,186.638c-22.1,0-40-17.9-40-40s17.9-40,40-40s40,17.9,40,40
			S367.675,186.638,345.675,186.638z" />
										</g>
									</g>
								</svg>
								<span>
									<?php 
esc_html_e( 'Use webinar language in webinar settings?', 'webinar-ignition' );
?>
								</span>
							</div>
							<select class="inputField inputFieldDash2" id="settings_language" name="settings_language" autocomplete="off" ?>>
								<option value="no"><?php 
esc_html_e( 'No', 'webinar-ignition' );
?></option>
								<option value="yes" <?php 
selected( $selected_language === 'en_US', true, true );
?>><?php 
esc_html_e( 'Yes', 'webinar-ignition' );
?></option>
							</select>
						</div>

						<input type="hidden" name="site_default_language" id="site_default_language" value="<?php 
echo esc_attr( determine_locale() );
?>">





					</div>


					<div class="importArea" style="display:none;">
						<div class="createTitleCopy1"><?php 
esc_html_e( 'Import Campaign', 'webinar-ignition' );
?>: 
						</div>
						<p class="createTitleCopy2"><?php 
esc_html_e( 'Paste in the export code below from another WI campaign...', 'webinar-ignition' );
?></p>
						<textarea id="importcode" style="width:100%; height: 150px;"
							placeholder="<?php 
esc_html_e( 'Add import code here...', 'webinar-ignition' );
?>"></textarea>
					</div>



					<div class="wi-date-and-time-preview-tab-wrap">
						<p class="createTitleCopy1 flex items-center gap-5">

							<svg width="18px" height="18px" viewBox="0 0 32 32" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">
								<g id="icomoon-ignore">
								</g>
								<path d="M3.205 3.205v25.59h25.59v-25.59h-25.59zM27.729 4.271v4.798h-23.457v-4.798h23.457zM4.271 27.729v-17.593h23.457v17.593h-23.457z" fill="#000000">

								</path>
								<path d="M11.201 5.871h1.6v1.599h-1.6v-1.599z" fill="#000000">

								</path>
								<path d="M19.199 5.871h1.599v1.599h-1.599v-1.599z" fill="#000000">

								</path>
								<path d="M12.348 13.929c-0.191 1.297-0.808 1.32-2.050 1.365l-0.193 0.007v0.904h2.104v5.914h1.116v-8.361h-0.953l-0.025 0.171z" fill="#000000">

								</path>
								<path d="M18.642 16.442c-0.496 0-1.005 0.162-1.408 0.433l0.38-1.955h3.515v-1.060h-4.347l-0.848 4.528h0.965l0.059-0.092c0.337-0.525 0.952-0.852 1.606-0.852 1.064 0 1.836 0.787 1.836 1.87 0 0.98-0.615 1.972-1.79 1.972-1.004 0-1.726-0.678-1.756-1.649l-0.006-0.194h-1.115l0.005 0.205c0.036 1.58 1.167 2.641 2.816 2.641 1.662 0 2.963-1.272 2.963-2.895-0-1.766-1.154-2.953-2.872-2.953z" fill="#000000">

								</path>
							</svg>

							<span> <?php 
echo esc_html__( 'Date and Time Format', 'webinar-ignition' );
?></span>
						</p>

						<div class="wi-tabs-wrap">
							<div class="wi_tabs">
								<div class="wi_tab flex justify-between" data-tab="1">

									<div></div>
									<div class="flex flex-col">
										<span class="wi-title">Date Format </span>
										<span class="formatPreview" id="date_format_preview"><?php 
echo esc_html( date_i18n( 'D ' . $default_date_format ) );
?></span>
									</div>

									<svg width="10px" height="10px" viewBox="0 -4.5 20 20" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">


										<g id="Page-1" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
											<g id="Dribbble-Light-Preview" transform="translate(-180.000000, -6684.000000)" fill="#000000">
												<g id="icons" transform="translate(56.000000, 160.000000)">
													<path d="M144,6525.39 L142.594,6524 L133.987,6532.261 L133.069,6531.38 L133.074,6531.385 L125.427,6524.045 L124,6525.414 C126.113,6527.443 132.014,6533.107 133.987,6535 C135.453,6533.594 134.024,6534.965 144,6525.39" id="arrow_down-[#339]">

													</path>
												</g>
											</g>
										</g>
									</svg>

								</div>

								<div class="wi_tab flex justify-between" data-tab="2">

									<div></div>
									<div class="flex flex-col">

										<span class="wi-title">
											Time Format
										</span>
										<span class="formatPreview" id="time_format_preview"><?php 
echo esc_html( date_i18n( get_option( 'time_format' ) ) );
?></span>

									</div>

									<svg width="10px" height="10px" viewBox="0 -4.5 20 20" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">

										<g id="Page-1" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
											<g id="Dribbble-Light-Preview" transform="translate(-180.000000, -6684.000000)" fill="#000000">
												<g id="icons" transform="translate(56.000000, 160.000000)">
													<path d="M144,6525.39 L142.594,6524 L133.987,6532.261 L133.069,6531.38 L133.074,6531.385 L125.427,6524.045 L124,6525.414 C126.113,6527.443 132.014,6533.107 133.987,6535 C135.453,6533.594 134.024,6534.965 144,6525.39" id="arrow_down-[#339]">

													</path>
												</g>
											</g>
										</g>
									</svg>
								</div>
							</div>

							<div id="wi_tab1" class="wi_tab_content">
								<div class="weDashSection locale_formats date_formats">
									<span class="weDashSectionTitle"><?php 
esc_html_e( 'Date Format', 'webinar-ignition' );
?> * <span class="weDashSectionIcon"><i class="icon-calendar"></i></span> </span>


									<div class="date-radio-wrap">

										<?php 
$date_formats = array_unique( $date_formats );
foreach ( $date_formats as $date_format ) {
    ?>
											<label id='default_date_radio_label'>
												<input type='radio' name="date_format_custom_new" value="<?php 
    echo esc_attr( $date_format );
    ?>" <?php 
    echo ( $date_format === $date_formats[0] ? 'checked' : '' );
    ?> /><span class="date-time-text format-i18n"><?php 
    echo esc_html( date_i18n( $date_format ) );
    ?></span><code><?php 
    echo esc_html( $date_format );
    ?></code>
											</label>

										<?php 
}
?>
									</div>


									<label>
										<span style="display: none;"><input type="radio" checked name="date_format" id="date_format_custom_radio" value="D <?php 
echo esc_attr( $date_formats[0] );
?>" /></span>
										<span class="date-time-text date-time-custom-text"><?php 
esc_html_e( 'Custom:', 'webinar-ignition' );
?></span>
										<input type="text" name="date_format_custom" id="date_format_custom" value="D <?php 
echo esc_attr( $date_formats[0] );
?>" class="ml-5 small-text" autocomplete="off" />
									</label>
									<input type="hidden" id="apptz" value="<?php 
echo esc_attr( wp_timezone_string() );
?>" />
									<div id="wi_show_day_wrap" style="margin-top:12px;">
										<label class="flex">
											<input name="wi_show_day" type="checkbox" checked><span style="margin-left: 15px;"><?php 
esc_html_e( 'Show Day', 'webinar-ignition' );
?></span> (<code id="wi_day_string"><?php 
echo esc_html( date_i18n( 'D' ) );
?></code>)
											<div id="wi_day_string_input" style="width: 160px; display: flex;">
												<label style="text-align: right;">
													<input type="radio" name="day_string" value="D" data-string="<?php 
echo esc_html( date_i18n( 'D' ) );
?>" checked>
													<?php 
esc_html_e( 'Short', 'webinar-ignition' );
?>
												</label>
												<label style="text-align: right;">
													<input type="radio" name="day_string" value="l" data-string="<?php 
echo esc_attr( date_i18n( 'l' ) );
?>">
													<?php 
esc_html_e( 'Long', 'webinar-ignition' );
?>
												</label>
											</div>
										</label>
										<br />
										<br />
									</div>

									<!-- <p> -->
									<!-- <strong class="preview_text"><?php 
// esc_html_e('Preview:', 'webinar-ignition');
?></strong> -->
									<!-- <span class="formatPreview" id="date_format_preview"><?php 
// echo esc_html(date_i18n('D ' . $default_date_format));
?></span> -->
									<!-- </p> -->

								</div>
								<p class="createTitleCopy2"><?php 
echo esc_html__( 'Documentation on date and time formatting', 'webinar-ignition' ) . ' <a href="' . esc_url( 'https://wordpress.org/support/article/formatting-date-and-time/' ) . '" target="_blank">' . esc_html__( 'Read more', 'webinar-ignition' ) . '</a>';
?></p>
							</div>

							<div id="wi_tab2" class="wi_tab_content">
								<div class="weDashSection locale_formats time_formats">
									<span class="weDashSectionTitle"><?php 
esc_html_e( 'Time Format', 'webinar-ignition' );
?> * <span class="weDashSectionIcon"><i class="icon-time"></i></span> </span>

									<div class="wi-create-time-format">
										<?php 
$custom = true;
$current_time_format = get_option( 'time_format' );
// Get current WP time format
$time_formats = [
    __( 'g:i a', 'webinar-ignition' ),
    // 12-hour format
    __( 'g:i A', 'webinar-ignition' ),
    // 12-hour format with uppercase AM/PM
    __( 'H:i', 'webinar-ignition' ),
];
$counter = 0;
foreach ( $time_formats as $format ) {
    // Check if this is the first iteration
    $checked = ( $counter === 0 ? 'checked' : '' );
    echo "\t<div><label id='default_time_radio_label'>\n\t\t\t\t\t\t\t\t\t<input type='radio' name='time_format' value='" . esc_html( $format ) . "' " . esc_attr( $checked ) . " />\n\t\t\t\t\t\t\t\t\t<span class='date-time-text format-i18n'>" . esc_html( date_i18n( $format ) ) . "</span>\n\t\t\t\t\t\t\t\t\t<code>" . esc_html( $format ) . "</code>\n\t\t\t\t\t\t\t\t</label></div>\n";
    $counter++;
}
// Custom time format input
echo '<label><input type="radio" name="time_format" id="time_format_custom_radio" value="g:i A" />';
echo ' <span class="date-time-text date-time-custom-text">' . esc_html__( 'Custom:', 'webinar-ignition' ) . '</span><input type="text" name="time_format_custom" id="time_format_custom" value="' . esc_attr( $time_format ) . '" class="ml-5 small-text" /></label>';
// echo '<p><strong class="preview_text">' . esc_html__('Preview:', 'webinar-ignition') . '</strong>';
// echo "\t<p class='date-time-doc'>" . esc_html__('Documentation on date and time formatting', 'webinar-ignition') . ' <a href="' . esc_url('https://wordpress.org/support/article/formatting-date-and-time/') . '" target="_blank">' . esc_html__('Read more', 'webinar-ignition') . '</a>' . "</p>\n";
?>
									</div>
								</div>
								<p class="createTitleCopy2"><?php 
echo esc_html__( 'Documentation on date and time formatting', 'webinar-ignition' ) . ' <a href="' . esc_url( 'https://wordpress.org/support/article/formatting-date-and-time/' ) . '" target="_blank">' . esc_html__( 'Read more', 'webinar-ignition' ) . '</a>';
?></p>
							</div>
						</div>

					</div>









				</div>

			</div>



		</div>

		<div class="weCreateRight wi-create-right">

			<div class="weDashRight wi-create-dash-right" style="margin-top: 0px;">

				<div class="weDashDateTitle">
					<!-- <i class="icon-ticket"></i> Webinar Event Info: -->
					<div class="dashWebinarTitleIcon"><i class="icon-ticket icon-3x"></i></div>

					<div class="dashWebinarTitleCopy">
						<h2 style="margin:0px; margin-top: 3px;"><?php 
esc_html_e( 'Webinar Event Info', 'webinar-ignition' );
?></h2>

						<p style="margin:0px; margin-top: 3px;"><?php 
esc_html_e( 'The core settings for your webinar event...', 'webinar-ignition' );
?></p>
					</div>

					<br clear="left">
				</div>

				<div class="weDashDateInner">

					<div class="weDashSection">
						<span class="weDashSectionTitle flex items-center gap-5">


							<svg fill="#000000" height="18px" width="18px" version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"
								viewBox="0 0 512 512" xml:space="preserve">
								<g>
									<g>
										<path d="M486.4,64H25.6C11.46,64,0,75.46,0,89.6v256c0,14.14,11.46,25.6,25.6,25.6h213.333v51.2H153.6V448h204.8v-25.6h-93.867
			v-51.2H486.4c14.14,0,25.6-11.46,25.6-25.6v-256C512,75.46,500.54,64,486.4,64z M486.4,345.6H25.6v-256h460.8V345.6z" />
									</g>
								</g>
							</svg>
							<span><?php 
esc_html_e( 'Webinar Title', 'webinar-ignition' );
?>*</span>

						</span>

						<input type="text" class="inputField inputFieldDash elem" name="webinar_desc" id="webinar_desc" value=""
							placeholder="<?php 
esc_attr_e( 'Your Webinar Title', 'webinar-ignition' );
?>...">
					</div>

					<div class="weDashSection">
						<span class="weDashSectionTitle">

							<svg width="18px" height="18px" viewBox="0 0 24 24" role="img" xmlns="http://www.w3.org/2000/svg" aria-labelledby="personIconTitle" stroke="#000000" stroke-width="1" stroke-linecap="square" stroke-linejoin="miter" fill="none" color="#000000">
								<title id="personIconTitle">Person</title>
								<path d="M4,20 C4,17 8,17 10,15 C11,14 8,14 8,9 C8,5.667 9.333,4 12,4 C14.667,4 16,5.667 16,9 C16,14 13,14 14,15 C16,17 20,17 20,20" />
							</svg>
							<span> <?php 
esc_html_e( 'Webinar Host', 'webinar-ignition' );
?>* </span>

						</span>

						<input type="text" class="inputField inputFieldDash elem" name="webinar_host" id="webinar_host" value="<?php 
echo esc_attr( $current_user_name );
?>"
							placeholder="<?php 
esc_attr_e( 'The Name Of The Host(s)', 'webinar-ignition' );
?>...">
					</div>




					<div class="weDashSection" id="createToggle1">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Event Date', 'webinar-ignition' );
?> * <span class="weDashSectionIcon"><i class="icon-calendar"></i></span>
						</span>
						<br clear="right">
						<input type="text" class="inputField inputFieldDash elem dp-date" name="webinar_date" id="webinar_date" value="<?php 
echo esc_attr( date_i18n( $default_date_format ) );
?>">
					</div>

					<div class="weDashSection" id="createToggle2">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Event Time', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-time"></i></span>
						</span>
						<br clear="right">
						<input type="text" class="timepicker inputField inputFieldDash elem" name="webinar_start_time" id="webinar_start_time" value="<?php 
echo esc_attr( date_i18n( $time_format ) );
?>" />
					</div>

					<div class="weDashSection" id="createToggle4">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Event Duration', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-time"></i></span>
						</span>
						<br clear="right">
						<input type="number" class="inputField inputFieldDash elem" name="webinar_start_duration" id="webinar_start_duration" value="60" />
					</div>

					<div class="weDashSection" id="createToggle3">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Event Timezone', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-globe"></i></span>
						</span>
						<br clear="right">
						<select name="webinar_timezone" id="webinar_timezone" class="wi_webinar_timezone  inputField inputFieldDash elem" required>
							<?php 
// Get the timezone from WordPress general settings
$timezone_string = get_option( 'timezone_string' );
$gmt_offset = get_option( 'gmt_offset' );
// Check if the timezone is a named timezone or a UTC offset
if ( !empty( $timezone_string ) ) {
    // If it's a named timezone, select it in the dropdown
    echo wp_kses( webinarignition_create_tz_select_list( $timezone_string, get_user_locale() ), array(
        'option'   => array(
            'value'    => array(),
            'selected' => array(),
        ),
        'optgroup' => array(
            'label' => array(),
        ),
    ) );
} else {
    // If it's a UTC offset, display the dropdown without selection
    echo wp_kses( webinarignition_create_tz_select_list( '', get_user_locale() ), array(
        'option'   => array(
            'value'    => array(),
            'selected' => array(),
        ),
        'optgroup' => array(
            'label' => array(),
        ),
    ) );
}
?>
						</select>
						<?php 
// If the timezone is a UTC offset, display a message under the field
if ( empty( $timezone_string ) ) {
    // echo '<p class="description">' . esc_html__('Select timezone. Your current timezone is set to a UTC offset.', 'webinar-ignition') . '</p>';
}
?>
					</div>
					<!-- <a class="wi-btn-create-webinar" id="createnewapp" href="<?php 
//  echo esc_url(admin_url('?page=webinarignition-dashboard&create'));
?>">
						<div class="blue-btn-2create btn wi-btn-create-wb" id="createnewappBTN">

							<i class="icon-plus-sign" style="margin-right: 5px;"></i>
							<?php 
// esc_html_e('Create New Webinar', 'webinar-ignition');
?>

						</div>
					</a> -->

				</div>

			</div>


			<div class="wi-create-new-webinar-btn-wrap" id="wi-create-new-webinar-btn-wrap">
				<a class="wi-btn-create-webinar" id="createnewapp" href="<?php 
echo esc_url( admin_url( '?page=webinarignition-dashboard&create' ) );
?>">
					<div class="blue-btn-2create btn wi-btn-create-wb" id="createnewappBTN">

						<i class="icon-plus-sign" style="margin-right: 5px;"></i>
						<?php 
esc_html_e( 'Create New Webinar', 'webinar-ignition' );
?>

					</div>
				</a>
			</div>
		</div>


	</div>





	<br clear="all" />


	<div class="timezoneRef wi-time-zone-ref">
		<div class="timezoneRefTitle">
			<span class="wi-title"> <?php 
esc_html_e( 'Reference', 'webinar-ignition' );
?></span>
			<span class="wi-time">
				<?php 
esc_html_e( 'Current time:', 'webinar-ignition' );
?> <span class="timezoneRefZ"></span>
			</span>
		</div>
	</div>
</div>


</div>

<br clear="left" />