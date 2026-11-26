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
						<?php 
$wi_has_ai = class_exists( 'WI_AI_Generator' );
?>
						<span class="weCreateTitleHeadline"><?php 
echo ( $wi_has_ai ? esc_html__( 'Create your webinar with AI', 'webinar-ignition' ) : esc_html__( 'Create your webinar', 'webinar-ignition' ) );
?></span>
						<?php 
if ( empty( $wi_has_ai ) ) {
    ?>
						<span class="weCreateTitleSubHeadline wi-create-title-sub-headline"><?php 
    esc_html_e( 'Pick a type, add a title and date, we handle the rest.', 'webinar-ignition' );
    ?></span>
						<?php 
}
?>
					</div>


					<br clear="both" />


				</div>

				<div class="wi-create-left-form-wrap">



					<!-- <span style="font-weight:normal;"><?php 
esc_html_e( 'Select the webinar type...', 'webinar-ignition' );
?></span> -->

					<div class="wi-create-type-cards wi-admin-simple wi-create-type-cards--primary" id="wi-create-type-cards" role="group" aria-label="<?php 
esc_attr_e( 'Webinar type', 'webinar-ignition' );
?>">
						<?php 
if ( !empty( $wi_has_ai ) ) {
    ?>
						<button type="button" class="wi-create-type-card is-selected" data-wi-create-type="ailive">
							<span class="wi-create-type-card__title"><?php 
    esc_html_e( 'Live webinar', 'webinar-ignition' );
    ?></span>
							<span class="wi-create-type-card__desc"><?php 
    esc_html_e( 'You present on a set date.', 'webinar-ignition' );
    ?></span>
						</button>
						<button type="button" class="wi-create-type-card" data-wi-create-type="aievergreen">
							<span class="wi-create-type-card__title"><?php 
    esc_html_e( 'Evergreen webinar', 'webinar-ignition' );
    ?></span>
							<span class="wi-create-type-card__desc"><?php 
    esc_html_e( 'Automated on a schedule.', 'webinar-ignition' );
    ?></span>
						</button>
						<?php 
} else {
    ?>
						<button type="button" class="wi-create-type-card is-selected" data-wi-create-type="new">
							<span class="wi-create-type-card__title"><?php 
    esc_html_e( 'Live webinar', 'webinar-ignition' );
    ?></span>
							<span class="wi-create-type-card__desc"><?php 
    esc_html_e( 'You go live on a set date and time.', 'webinar-ignition' );
    ?></span>
						</button>
						<button type="button" class="wi-create-type-card" data-wi-create-type="auto">
							<span class="wi-create-type-card__title"><?php 
    esc_html_e( 'Evergreen webinar', 'webinar-ignition' );
    ?></span>
							<span class="wi-create-type-card__desc"><?php 
    esc_html_e( 'Runs on a schedule for new sign-ups. No live hosting needed.', 'webinar-ignition' );
    ?></span>
						</button>
						<?php 
}
?>
					</div>
					<?php 
if ( function_exists( 'wi_create_preflight_capabilities' ) ) {
    $wi_preflight = wi_create_preflight_capabilities();
    ?>
					<input type="hidden" name="wi_create_output_mode" id="wi_create_output_mode" value="<?php 
    echo esc_attr( $wi_preflight['recommended_mode'] );
    ?>" />
					<div class="wi-create-mode-compare wi-admin-simple" id="wi-create-mode-compare" role="group" aria-label="<?php 
    esc_attr_e( 'Registration page mode', 'webinar-ignition' );
    ?>">
						<p class="wi-create-mode-compare__title"><?php 
    esc_html_e( '3 ways to build your registration page', 'webinar-ignition' );
    ?></p>
						<div class="wi-create-mode-compare__grid" id="wi-create-mode-cards">
						<?php 
    $wi_compare_i = 0;
    foreach ( $wi_preflight['modes'] as $wi_mode_key => $wi_mode ) {
        $wi_compare_i++;
        $wi_visual_mod = 'full-gb';
        $wi_visual_cap = __( 'Same as a normal WP page. Theme header and footer stay.', 'webinar-ignition' );
        $wi_visual_sub = __( 'Full WordPress page', 'webinar-ignition' );
        if ( 'wi_mode_gb_landing' === $wi_mode_key ) {
            $wi_visual_mod = 'gb-landing';
            $wi_visual_cap = __( 'Dedicated landing layout. No theme chrome. Still edited in the block editor.', 'webinar-ignition' );
            $wi_visual_sub = __( 'Focused landing page', 'webinar-ignition' );
        } elseif ( 'wi_mode_page_builder' === $wi_mode_key ) {
            $wi_visual_mod = 'page-builder';
            $wi_visual_cap = __( 'Your Elementor, Thrive, or other builder page. WI adds the registration shortcode.', 'webinar-ignition' );
            $wi_visual_sub = __( 'Your page builder', 'webinar-ignition' );
        }
        $wi_is_sel = !empty( $wi_mode['recommended'] );
        ?>
						<button type="button" class="wi-create-mode-compare__row wi-create-mode-card<?php 
        echo ( $wi_is_sel ? ' is-selected is-active' : '' );
        ?>" data-wi-create-mode="<?php 
        echo esc_attr( $wi_mode_key );
        ?>" data-wi-compare-mode="<?php 
        echo esc_attr( $wi_mode_key );
        ?>" aria-pressed="<?php 
        echo ( $wi_is_sel ? 'true' : 'false' );
        ?>">
							<?php 
        if ( $wi_is_sel ) {
            ?>
							<span class="wi-create-mode-card__badge"><?php 
            echo ( in_array( $wi_mode_key, array('wi_mode_full_gb', 'wi_mode_gb_landing'), true ) ? esc_html__( "Like WordPress's 5-minute install", 'webinar-ignition' ) : esc_html__( 'Suggested', 'webinar-ignition' ) );
            ?></span>
							<?php 
        } elseif ( !empty( $wi_mode['minutes'] ) && (int) $wi_mode['minutes'] <= 5 ) {
            ?>
							<span class="wi-create-mode-card__badge wi-create-mode-card__badge--soft"><?php 
            esc_html_e( "Like WordPress's 5-minute install", 'webinar-ignition' );
            ?></span>
							<?php 
        }
        ?>
							<p class="wi-create-mode-compare__heading">
								<span class="wi-create-mode-compare__num" aria-hidden="true"><?php 
        echo (int) $wi_compare_i;
        ?></span>
								<strong class="wi-create-mode-compare__label"><?php 
        echo esc_html( $wi_mode['label'] );
        ?></strong>
								<?php 
        if ( !empty( $wi_mode['minutes'] ) ) {
            ?>
								<span class="wi-create-mode-compare__time"><?php 
            echo esc_html( sprintf( 
                /* translators: 1: setup time in minutes, 2: difficulty label */
                __( '~%1$d min · %2$s', 'webinar-ignition' ),
                (int) $wi_mode['minutes'],
                $wi_mode['difficulty']
             ) );
            ?></span>
								<?php 
        }
        ?>
							</p>
							<p class="wi-create-mode-compare__sub"><?php 
        echo esc_html( $wi_visual_sub );
        ?></p>
							<p class="wi-create-mode-compare__desc"><?php 
        echo esc_html( $wi_mode['description'] );
        ?></p>
							<div class="wi-create-mode-compare__visual wi-create-mode-compare__visual--<?php 
        echo esc_attr( $wi_visual_mod );
        ?>" aria-hidden="true">
								<?php 
        if ( 'full-gb' === $wi_visual_mod ) {
            ?>
								<div class="wi-wire wi-wire--full">
									<div class="wi-wire__chrome">
										<span class="wi-wire__tag"><?php 
            /* translators: label in a drawing of a web page: the bar at the top with logo and navigation, not the title of the page */
            esc_html_e( 'Top bar', 'webinar-ignition' );
            ?></span>
										<span class="wi-wire__nav-text"><?php 
            esc_html_e( 'Home · About · Blog', 'webinar-ignition' );
            ?></span>
									</div>
									<div class="wi-wire__main">
										<div class="wi-wire__form">
											<span class="wi-wire__line"></span><span class="wi-wire__line"></span><span class="wi-wire__line"></span>
											<span class="wi-wire__btn"></span>
										</div>
										<div class="wi-wire__media"></div>
									</div>
									<div class="wi-wire__benefits"><span></span><span></span><span></span></div>
									<div class="wi-wire__chrome wi-wire__chrome--foot">
										<span class="wi-wire__tag"><?php 
            esc_html_e( 'Footer', 'webinar-ignition' );
            ?></span>
										<span class="wi-wire__nav-text"><?php 
            esc_html_e( 'Privacy · Terms', 'webinar-ignition' );
            ?></span>
									</div>
								</div>
								<?php 
        } elseif ( 'gb-landing' === $wi_visual_mod ) {
            ?>
								<div class="wi-wire wi-wire--landing">
									<div class="wi-wire__absent"><span class="wi-wire__tag wi-wire__tag--mute"><?php 
            /* translators: label in a drawing of a web page: this layout has no bar at the top, the theme header is missing */
            esc_html_e( 'No top bar', 'webinar-ignition' );
            ?></span></div>
									<div class="wi-wire__card">
										<span class="wi-wire__avatar"></span>
										<div class="wi-wire__form">
											<span class="wi-wire__line"></span><span class="wi-wire__line"></span><span class="wi-wire__line"></span>
											<span class="wi-wire__btn"></span>
										</div>
										<div class="wi-wire__benefits"><span></span><span></span><span></span></div>
									</div>
									<div class="wi-wire__absent"><span class="wi-wire__tag wi-wire__tag--mute"><?php 
            esc_html_e( 'No Footer', 'webinar-ignition' );
            ?></span></div>
								</div>
								<?php 
        } else {
            ?>
								<div class="wi-wire wi-wire--builder">
									<div class="wi-wire__sidebar">
										<span class="wi-wire__tag"><?php 
            /* translators: label in a drawing of a page builder screen: the builder sidebar, not a person who builds */
            esc_html_e( 'Page Builder', 'webinar-ignition' );
            ?></span>
										<span></span><span></span><span></span><span></span>
									</div>
									<div class="wi-wire__canvas">
										<div class="wi-wire__hero"></div>
										<div class="wi-wire__sc"><span class="wi-wire__sc-label"><?php 
            esc_html_e( 'WI Shortcode', 'webinar-ignition' );
            ?></span></div>
										<div class="wi-wire__benefits"><span></span><span></span><span></span></div>
									</div>
								</div>
								<?php 
        }
        ?>
							</div>
							<p class="wi-create-mode-compare__caption"><?php 
        echo esc_html( $wi_visual_cap );
        ?></p>
							<?php 
        if ( !empty( $wi_mode['pro'] ) ) {
            ?>
							<span class="wi-create-mode-compare__pro"><?php 
            echo esc_html( sprintf( 
                /* translators: %s: advantage */
                __( 'Pro: %s', 'webinar-ignition' ),
                $wi_mode['pro']
             ) );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( !empty( $wi_mode['con'] ) ) {
            ?>
							<span class="wi-create-mode-compare__con"><?php 
            echo esc_html( sprintf( 
                /* translators: %s: trade-off */
                __( 'Con: %s', 'webinar-ignition' ),
                $wi_mode['con']
             ) );
            ?></span>
							<?php 
        }
        ?>
						</button>
						<?php 
    }
    ?>
						</div>
						<p class="wi-create-mode-compare__footer"><?php 
    esc_html_e( 'Left and middle = Gutenberg only. Right = your page builder.', 'webinar-ignition' );
    ?></p>
					</div>
					<?php 
    // #A1073 inventory: logo + leads-first tips. Brand color source prefers the site
    // logo (custom_logo / site_logo) and falls back to the site icon (favicon) when
    // no logo is set — the Customize title_tagline section can only set the icon.
    $wi_logo_id = (int) get_theme_mod( 'custom_logo' );
    if ( !$wi_logo_id ) {
        $wi_logo_id = (int) get_option( 'site_logo' );
    }
    $wi_logo_url = ( $wi_logo_id ? (string) wp_get_attachment_image_url( $wi_logo_id, 'medium' ) : '' );
    $wi_icon_url = ( function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 48 ) : '' );
    $wi_customizer_url = add_query_arg( 'autofocus[section]', 'title_tagline', admin_url( 'customize.php' ) );
    $wi_popup_maker_url = 'https://wordpress.org/plugins/popup-maker/';
    $wi_ays_popup_url = 'https://wordpress.org/plugins/ays-popup-box/';
    ?>
					<div class="wi-create-inventory wi-admin-simple" id="wi-create-inventory"
							data-brand-nonce="<?php 
    echo esc_attr( wp_create_nonce( 'wi_fse_colors' ) );
    ?>"
							data-set-brand-label="<?php 
    echo esc_attr__( 'Change logo or icon', 'webinar-ignition' );
    ?>"
							data-logo-upload-title="<?php 
    echo esc_attr__( 'Choose a site logo', 'webinar-ignition' );
    ?>"
							data-icon-upload-title="<?php 
    echo esc_attr__( 'Choose a site icon (favicon)', 'webinar-ignition' );
    ?>"
							data-saving="<?php 
    echo esc_attr__( 'Saving…', 'webinar-ignition' );
    ?>">
						<p class="wi-create-inventory__title"><?php 
    esc_html_e( 'What you already have', 'webinar-ignition' );
    ?></p>
						<p class="wi-create-inventory__logo" id="wi-create-inventory-logo"><?php 
    esc_html_e( 'Your site logo and favicon are managed below under “2. Choose a source”. We sample brand colors from them.', 'webinar-ignition' );
    ?></p>
						<ul class="wi-create-inventory__tips">
							<li><?php 
    esc_html_e( 'You can collect registrations today, even while your webinar content is still in progress.', 'webinar-ignition' );
    ?></li>
							<li><?php 
    esc_html_e( 'No finished webinar? Start with a Live Q&A. Meet the people who register, then build from there.', 'webinar-ignition' );
    ?></li>
							<li><?php 
    esc_html_e( 'No video yet? Use a recording you already have as your Evergreen, or run one Live and reuse the recording.', 'webinar-ignition' );
    ?></li>
						</ul>
					</div>
					<div class="wi-create-existing-page wi-admin-simple" id="wi-create-existing-page" data-nonce="<?php 
    echo esc_attr( wp_create_nonce( 'wi_create_pages' ) );
    ?>" data-color-nonce="<?php 
    echo esc_attr( wp_create_nonce( 'wi_fse_colors' ) );
    ?>" style="display:<?php 
    echo ( 'wi_mode_page_builder' === $wi_preflight['recommended_mode'] ? 'block' : 'none' );
    ?>;">
						<label class="wi-create-existing-page__toggle" for="wi-create-existing-page-toggle">
							<input type="checkbox" id="wi-create-existing-page-toggle" />
							<span><?php 
    esc_html_e( 'I already have a page people visit (homepage or a topic landing page works)', 'webinar-ignition' );
    ?></span>
						</label>
						<p class="wi-create-existing-page__hint"><?php 
    esc_html_e( 'We add webinar registration there. Example: a page for an in-person event can also register people for your online evergreen. Visitors you already have, no new page to promote. We finish the shortcodes together in the editor.', 'webinar-ignition' );
    ?></p>
						<p class="wi-create-existing-page__popup"><?php 
    echo wp_kses( sprintf( 
        /* translators: 1: Popup Maker URL, 2: AYS Popup Box URL */
        __( 'No page to edit yet? Put the registration shortcode in a site-wide exit popup (any normal popup plugin that accepts shortcodes, not a Gutenberg-only block). A headline plus the form is enough. Leads first; webinar content and streaming can wait. Try <a href="%1$s" target="_blank" rel="noopener noreferrer">Popup Maker</a> or <a href="%2$s" target="_blank" rel="noopener noreferrer">Popup Box</a>.', 'webinar-ignition' ),
        esc_url( $wi_popup_maker_url ),
        esc_url( $wi_ays_popup_url )
     ), array(
        'a' => array(
            'href'   => true,
            'target' => true,
            'rel'    => true,
        ),
    ) );
    ?></p>
						<div class="wi-create-existing-page__search" id="wi-create-existing-page-search" style="display:none;">
							<input type="text" class="inputField inputFieldDash2" id="wi-create-existing-page-query" placeholder="<?php 
    esc_attr_e( 'Search by page ID or title…', 'webinar-ignition' );
    ?>" autocomplete="off" />
							<select class="wi-create-existing-page__select" id="wi-create-existing-page-select" size="8" aria-label="<?php 
    esc_attr_e( 'Select an existing page', 'webinar-ignition' );
    ?>"></select>
						</div>
						<input type="hidden" name="wi_create_existing_page_id" id="wi_create_existing_page_id" value="" />
					</div>
					<?php 
}
?>
					<?php 
// #A1095: Before = live Site Editor (not WI-confirmed). Form left, grids right. No art stub.
$wi_before = ( function_exists( 'wi_fse_get_live_editor_color_roles' ) ? wi_fse_get_live_editor_color_roles() : (( function_exists( 'wi_fse_get_suggested_color_roles' ) ? wi_fse_get_suggested_color_roles() : array() )) );
$wi_builder_packs = ( function_exists( 'wi_builder_get_color_packs' ) ? wi_builder_get_color_packs() : array() );
$wi_color_packs = array();
if ( !empty( $wi_before['button_fill'] ) ) {
    $wi_color_packs[] = array(
        'builder'     => 'Site Editor',
        'source'      => 'site',
        'label'       => __( 'Current Site Editor colors', 'webinar-ignition' ),
        'background'  => ( isset( $wi_before['background'] ) ? $wi_before['background'] : '#ffffff' ),
        'text'        => ( isset( $wi_before['text'] ) ? $wi_before['text'] : '#1d2327' ),
        'button_fill' => $wi_before['button_fill'],
        'button_text' => ( isset( $wi_before['button_text'] ) ? $wi_before['button_text'] : '#ffffff' ),
        'heading'     => ( isset( $wi_before['heading'] ) ? $wi_before['heading'] : (( isset( $wi_before['text'] ) ? $wi_before['text'] : '#1d2327' )) ),
    );
}
foreach ( (array) $wi_builder_packs as $wi_pack ) {
    if ( empty( $wi_pack['button_fill'] ) ) {
        continue;
    }
    $dup = false;
    foreach ( $wi_color_packs as $wi_have ) {
        if ( strtolower( (string) $wi_pack['button_fill'] ) === strtolower( (string) $wi_have['button_fill'] ) && strtolower( (string) $wi_pack['text'] ) === strtolower( (string) $wi_have['text'] ) ) {
            $dup = true;
            break;
        }
    }
    if ( !$dup ) {
        if ( empty( $wi_pack['heading'] ) ) {
            $wi_pack['heading'] = ( isset( $wi_pack['text'] ) ? $wi_pack['text'] : '#1d2327' );
        }
        $wi_color_packs[] = $wi_pack;
    }
}
// #A1073: brand color source = site logo (custom_logo / site_logo); fall back to
// the site icon (favicon) when no logo is set. Icon label differs from logo.
$wi_logo_id = (int) get_theme_mod( 'custom_logo' );
if ( !$wi_logo_id ) {
    $wi_logo_id = (int) get_option( 'site_logo' );
}
if ( !isset( $wi_logo_url ) ) {
    $wi_logo_url = ( $wi_logo_id ? (string) wp_get_attachment_image_url( $wi_logo_id, 'medium' ) : '' );
}
if ( !isset( $wi_icon_url ) ) {
    $wi_icon_url = ( function_exists( 'get_site_icon_url' ) ? get_site_icon_url( 48 ) : '' );
}
// #A1073: always render color shell (placeholder when no packs / no page yet).
if ( true ) {
    $wi_bbg = ( isset( $wi_before['background'] ) ? $wi_before['background'] : '#ffffff' );
    $wi_btx = ( isset( $wi_before['text'] ) ? $wi_before['text'] : '#1d2327' );
    $wi_bbf = ( isset( $wi_before['button_fill'] ) ? $wi_before['button_fill'] : '#2271b1' );
    $wi_bbt = ( isset( $wi_before['button_text'] ) ? $wi_before['button_text'] : '#ffffff' );
    $wi_bhd = ( isset( $wi_before['heading'] ) ? $wi_before['heading'] : $wi_btx );
    $wi_default_i = ( !empty( $wi_color_packs ) ? ( count( $wi_color_packs ) > 1 ? 1 : 0 ) : 0 );
    $wi_first = ( !empty( $wi_color_packs[$wi_default_i] ) ? $wi_color_packs[$wi_default_i] : array(
        'background'  => $wi_bbg,
        'text'        => $wi_btx,
        'heading'     => $wi_bhd,
        'button_fill' => $wi_bbf,
        'button_text' => $wi_bbt,
    ) );
    $wi_scene = static function (
        $bg,
        $tx,
        $bf,
        $bt,
        $hd = ''
    ) {
        if ( '' === $hd ) {
            $hd = $tx;
        }
        ?>
							<div class="wi-create-color-box__scene" style="--wi-cc-bg:<?php 
        echo esc_attr( $bg );
        ?>;--wi-cc-tx:<?php 
        echo esc_attr( $tx );
        ?>;--wi-cc-hd:<?php 
        echo esc_attr( $hd );
        ?>;--wi-cc-bf:<?php 
        echo esc_attr( $bf );
        ?>;--wi-cc-bt:<?php 
        echo esc_attr( $bt );
        ?>">
								<div class="wi-create-color-box__reg">
									<p class="wi-create-color-box__reg-title"><?php 
        esc_html_e( 'Your WordPress webinar on your own site', 'webinar-ignition' );
        ?></p>
									<p class="wi-create-color-box__reg-copy"><?php 
        esc_html_e( 'Register once. Get the join link and reminders automatically.', 'webinar-ignition' );
        ?></p>
									<p class="wi-create-color-box__reg-meta"><?php 
        esc_html_e( 'Jul 22, 2026 · 11:30 · 60 min', 'webinar-ignition' );
        ?></p>
									<label class="wi-create-color-box__reg-label"><?php 
        esc_html_e( 'First name', 'webinar-ignition' );
        ?>
										<input type="text" class="wi-create-color-box__reg-input" disabled value="" placeholder="<?php 
        echo esc_attr__( 'Your name', 'webinar-ignition' );
        ?>" />
									</label>
									<label class="wi-create-color-box__reg-label"><?php 
        esc_html_e( 'Email', 'webinar-ignition' );
        ?>
										<input type="email" class="wi-create-color-box__reg-input" disabled value="" placeholder="you@example.com" />
									</label>
									<span class="wi-create-color-box__reg-btn"><?php 
        esc_html_e( 'Reserve my spot', 'webinar-ignition' );
        ?></span>
									<p class="wi-create-color-box__reg-foot"><?php 
        esc_html_e( 'Your data stays private. Used only for your link and reminders.', 'webinar-ignition' );
        ?></p>
								</div>
								<div class="wi-create-color-box__grids" aria-hidden="true">
									<article class="wi-create-color-box__grid-card">
										<div class="wi-create-color-box__grid-media">
											<span class="wi-create-color-box__grid-badge"><?php 
        esc_html_e( 'Free', 'webinar-ignition' );
        ?></span>
											<span class="wi-create-color-box__grid-badge wi-create-color-box__grid-badge--status"><?php 
        esc_html_e( 'Live', 'webinar-ignition' );
        ?></span>
										</div>
										<strong class="wi-create-color-box__grid-title"><?php 
        esc_html_e( 'Webinars with WordPress', 'webinar-ignition' );
        ?></strong>
										<p class="wi-create-color-box__grid-desc"><?php 
        esc_html_e( 'Calm registration to join. On your site.', 'webinar-ignition' );
        ?></p>
										<ul class="wi-create-color-box__grid-meta">
											<li><?php 
        esc_html_e( 'Date: Jul 23, 2026', 'webinar-ignition' );
        ?></li>
											<li><?php 
        esc_html_e( 'Time: 7:30 pm', 'webinar-ignition' );
        ?></li>
											<li><?php 
        esc_html_e( 'Language: English', 'webinar-ignition' );
        ?></li>
										</ul>
										<span class="wi-create-color-box__grid-cta"><?php 
        esc_html_e( 'Register', 'webinar-ignition' );
        ?></span>
									</article>
									<article class="wi-create-color-box__grid-card">
										<div class="wi-create-color-box__grid-media">
											<span class="wi-create-color-box__grid-badge"><?php 
        esc_html_e( 'Free', 'webinar-ignition' );
        ?></span>
											<span class="wi-create-color-box__grid-badge wi-create-color-box__grid-badge--status"><?php 
        esc_html_e( 'Coming soon', 'webinar-ignition' );
        ?></span>
										</div>
										<strong class="wi-create-color-box__grid-title"><?php 
        esc_html_e( 'Evergreen webinar', 'webinar-ignition' );
        ?></strong>
										<p class="wi-create-color-box__grid-desc"><?php 
        esc_html_e( 'Same look. Background, text, and button together.', 'webinar-ignition' );
        ?></p>
										<ul class="wi-create-color-box__grid-meta">
											<li><?php 
        esc_html_e( 'Date: Anytime', 'webinar-ignition' );
        ?></li>
											<li><?php 
        esc_html_e( 'Time: Your timezone', 'webinar-ignition' );
        ?></li>
											<li><?php 
        esc_html_e( 'Language: English', 'webinar-ignition' );
        ?></li>
										</ul>
										<span class="wi-create-color-box__grid-cta"><?php 
        esc_html_e( 'Register', 'webinar-ignition' );
        ?></span>
									</article>
								</div>
							</div>
							<?php 
    };
    ?>
					<div class="wi-create-color-box wi-admin-simple" id="wi-create-color-box"
						data-nonce="<?php 
    echo esc_attr( wp_create_nonce( 'wi_fse_colors' ) );
    ?>"
						data-confirmed-label="<?php 
    echo esc_attr__( 'Applied. Your webinar pages now use these colors.', 'webinar-ignition' );
    ?>"
						data-empty-label="<?php 
    echo esc_attr__( 'We could not read solid colors from this page. Shrink this window, use Pick from screen on your page, or paste a hex color, and we build your set from that.', 'webinar-ignition' );
    ?>"
						data-page-hint="<?php 
    echo esc_attr__( 'Found colors on your page. Check them in the preview above, then apply once. Registration and the webinar grid update together.', 'webinar-ignition' );
    ?>"
						data-default-hint="<?php 
    echo esc_attr__( 'Right now WebinarIgnition uses the colors in the preview below (Site Editor / current). They may not be YOUR brand yet. Pick a source under the preview; the preview updates so you can apply your colors in a few clicks.', 'webinar-ignition' );
    ?>"
						data-logo-url="<?php 
    echo esc_url( $wi_logo_url );
    ?>"
						data-logo-source="logo"
						data-logo-label="<?php 
    echo esc_attr__( 'From your logo', 'webinar-ignition' );
    ?>"
						data-icon-url="<?php 
    echo esc_url( $wi_icon_url );
    ?>"
						data-icon-source="icon"
						data-icon-label="<?php 
    echo esc_attr__( 'From your favicon', 'webinar-ignition' );
    ?>"
						data-logo-missing="<?php 
    echo esc_attr__( 'Your logo has no strong brand color (often a grey or line-art mark). Upload a colourful logo under Appearance → Customize, or pick colors from your homepage.', 'webinar-ignition' );
    ?>"
						data-icon-missing="<?php 
    echo esc_attr__( 'Your favicon has no strong brand color (often a grey or line-art mark). Upload a colourful site icon under Appearance → Customize, or pick colors from your homepage.', 'webinar-ignition' );
    ?>"
						data-logo-flat="<?php 
    echo esc_attr__( 'Your site logo has no strong brand color (often a grey mark). Upload a colorful logo under Appearance → Customize, or pick colors from your homepage.', 'webinar-ignition' );
    ?>"
						data-swap-hint="<?php 
    echo esc_attr__( 'Swapped. Tip: click a swatch to edit it; double-click or press-and-hold another swatch in this set to swap.', 'webinar-ignition' );
    ?>"
						data-before-background="<?php 
    echo esc_attr( $wi_bbg );
    ?>"
						data-before-text="<?php 
    echo esc_attr( $wi_btx );
    ?>"
						data-before-button-fill="<?php 
    echo esc_attr( $wi_bbf );
    ?>"
						data-before-button-text="<?php 
    echo esc_attr( $wi_bbt );
    ?>"
						data-before-heading="<?php 
    echo esc_attr( $wi_bhd );
    ?>"
						data-brand-label="<?php 
    echo esc_attr__( 'My color %d', 'webinar-ignition' );
    ?>"
						data-eyedrop-unsupported="<?php 
    echo esc_attr__( 'Picking a color from the screen is not available in this browser. Paste a hex color instead.', 'webinar-ignition' );
    ?>"
						data-eyedrop-fail="<?php 
    echo esc_attr__( 'Could not pick a color. Try again or paste a hex value.', 'webinar-ignition' );
    ?>"
						data-eyedrop-pick="<?php 
    echo esc_attr__( 'Select which screen to pick colors from', 'webinar-ignition' );
    ?>"
						data-eyedrop-cancel="<?php 
    echo esc_attr__( 'Cancel', 'webinar-ignition' );
    ?>"
						data-eyedrop-guide="<?php 
    echo esc_attr__( 'Move the cursor over your page (or any screen) and click to pick that color. Esc or right-click to cancel.', 'webinar-ignition' );
    ?>"
						data-slot-background="<?php 
    echo esc_attr__( '1. Background', 'webinar-ignition' );
    ?>"
						data-slot-text="<?php 
    echo esc_attr__( '2. Text', 'webinar-ignition' );
    ?>"
						data-slot-button="<?php 
    echo esc_attr__( '3. Button', 'webinar-ignition' );
    ?>"
						data-slot-editing="<?php 
    echo esc_attr__( 'Editing: %s', 'webinar-ignition' );
    ?>"
						data-slot-none="<?php 
    echo esc_attr__( 'No color field selected. Click a swatch to edit it, or pick a color to add a new set.', 'webinar-ignition' );
    ?>"
						data-slot-locked="<?php 
    echo esc_attr__( 'Locked: this set comes from the site and cannot be changed here.', 'webinar-ignition' );
    ?>"
						data-placeholder-label="<?php 
    echo esc_attr__( 'From your page', 'webinar-ignition' );
    ?>"
						data-placeholder-hint="<?php 
    echo esc_attr__( 'Waiting for your page. Pick it above and these slots fill with the colors we find.', 'webinar-ignition' );
    ?>"
						data-looking-label="<?php 
    echo esc_attr__( 'Looking for colors on your page…', 'webinar-ignition' );
    ?>"
					>
						<p class="wi-create-color-box__title"><?php 
    esc_html_e( 'Your brand colors on your webinar pages', 'webinar-ignition' );
    ?></p>
						<p class="wi-create-color-box__hint" id="wi-create-color-box-hint"><?php 
    esc_html_e( 'Right now WebinarIgnition uses the colors in the preview below (Site Editor / current). They may not be YOUR brand yet. Pick a source under the preview; the preview updates so you can apply your colors in a few clicks.', 'webinar-ignition' );
    ?></p>
						<?php 
    $wi_text_override = ( function_exists( 'wi_fse_get_text_override_diagnostics' ) ? wi_fse_get_text_override_diagnostics() : null );
    if ( is_array( $wi_text_override ) && ($wi_text_override['text_override_reason'] ?? '') === 'low_contrast' ) {
        $wi_ov_ratio = ( isset( $wi_text_override['text_contrast_ratio'] ) ? (float) $wi_text_override['text_contrast_ratio'] : 0.0 );
        $wi_ov_req = ( isset( $wi_text_override['text_requested'] ) ? (string) $wi_text_override['text_requested'] : '' );
        $wi_ov_used = ( isset( $wi_text_override['text_used'] ) ? (string) $wi_text_override['text_used'] : '#1d2327' );
        $wi_ov_ratio_txt = ( $wi_ov_ratio > 0 ? number_format_i18n( $wi_ov_ratio, 1 ) : '—' );
        $wi_styles_url = ( class_exists( 'WebinarIgnition_Theme_Manager' ) && is_callable( array('WebinarIgnition_Theme_Manager', 'get_wi_site_editor_styles_url') ) ? WebinarIgnition_Theme_Manager::get_wi_site_editor_styles_url() : admin_url( 'site-editor.php?p=/styles' ) );
        ?>
						<div class="wi-create-color-box__contrast-note" id="wi-create-color-box-contrast-note" role="status">
							<strong><?php 
        esc_html_e( 'Text color adjusted for readability', 'webinar-ignition' );
        ?></strong>
							<p><?php 
        echo esc_html( sprintf( 
            /* translators: %s: contrast ratio number, e.g. 3.2 */
            __( 'Your Site Editor text color does not contrast enough with the page background (about %s:1). WebinarIgnition uses black for body and grid text so labels stay readable. Buttons and section highlights still use your button color.', 'webinar-ignition' ),
            $wi_ov_ratio_txt
         ) );
        ?></p>
							<?php 
        if ( $wi_ov_req !== '' && $wi_ov_used !== '' ) {
            ?>
							<p class="wi-create-color-box__contrast-swatches" aria-hidden="true">
								<span class="wi-fse-color-confirm__swatch" style="background:<?php 
            echo esc_attr( $wi_ov_req );
            ?>"></span>
								<span aria-hidden="true">→</span>
								<span class="wi-fse-color-confirm__swatch" style="background:<?php 
            echo esc_attr( $wi_ov_used );
            ?>"></span>
							</p>
							<?php 
        }
        ?>
							<p><?php 
        esc_html_e( 'To keep your color for body text: choose a darker shade in Styles → Colors → Text. Or keep black for body text and use the button color for headlines (recommended).', 'webinar-ignition' );
        ?>
								<a href="<?php 
        echo esc_url( $wi_styles_url );
        ?>"><?php 
        esc_html_e( 'Open Site Editor → Styles', 'webinar-ignition' );
        ?></a>
							</p>
						</div>
						<?php 
    }
    ?>
						<p class="wi-create-color-box__step"><?php 
    esc_html_e( '1. See it: current colors vs your pick (drag up)', 'webinar-ignition' );
    ?></p>
						<div class="wi-create-color-box__compare" id="wi-create-color-box-compare">
							<p class="wi-create-color-box__compare-label wi-create-color-box__compare-label--before"><?php 
    esc_html_e( 'Right now (Site Editor / current)', 'webinar-ignition' );
    ?></p>
							<div class="wi-create-color-box__compare-stack">
								<div class="wi-create-color-box__layer wi-create-color-box__layer--before" id="wi-create-color-box-before">
									<?php 
    $wi_scene(
        $wi_bbg,
        $wi_btx,
        $wi_bbf,
        $wi_bbt,
        $wi_bhd
    );
    ?>
								</div>
								<div class="wi-create-color-box__layer wi-create-color-box__layer--after" id="wi-create-color-box-after" style="clip-path:inset(72% 0 0 0)">
									<?php 
    $wi_fhd = ( isset( $wi_first['heading'] ) ? $wi_first['heading'] : $wi_first['text'] );
    $wi_scene(
        $wi_first['background'],
        $wi_first['text'],
        $wi_first['button_fill'],
        $wi_first['button_text'],
        $wi_fhd
    );
    ?>
								</div>
								<input type="range" class="wi-create-color-box__compare-range" id="wi-create-color-box-range" min="0" max="100" value="72" aria-valuemin="0" aria-valuemax="100" aria-valuenow="72" aria-label="<?php 
    echo esc_attr__( 'Before and after color preview', 'webinar-ignition' );
    ?>" />
								<div class="wi-create-color-box__compare-line" id="wi-create-color-box-line" style="top:72%"></div>
							</div>
							<p class="wi-create-color-box__compare-label wi-create-color-box__compare-label--after"><?php 
    esc_html_e( 'Your pick for WebinarIgnition', 'webinar-ignition' );
    ?></p>
						</div>
						<p class="wi-create-color-box__step"><?php 
    esc_html_e( '2. Choose a source (few clicks)', 'webinar-ignition' );
    ?></p>
						<div class="wi-create-color-box__brand-thumbs" id="wi-create-color-box-brand-thumbs">
							<button type="button" class="wi-create-color-box__brand-thumb" data-wi-brand-kind="logo" title="<?php 
    esc_attr_e( 'Click to change the site logo', 'webinar-ignition' );
    ?>">
								<?php 
    if ( $wi_logo_url ) {
        ?>
								<img class="wi-create-color-box__brand-thumb-img" src="<?php 
        echo esc_url( $wi_logo_url );
        ?>" alt="<?php 
        esc_attr_e( 'Site logo', 'webinar-ignition' );
        ?>" />
								<?php 
    }
    ?>
								<span class="wi-create-color-box__brand-thumb-label"><?php 
    echo ( $wi_logo_url ? esc_html_e( 'Logo', 'webinar-ignition' ) : esc_html_e( 'Add a site logo', 'webinar-ignition' ) );
    ?></span>
							</button>
							<button type="button" class="wi-create-color-box__brand-thumb" data-wi-brand-kind="icon" title="<?php 
    esc_attr_e( 'Click to change the site icon (favicon)', 'webinar-ignition' );
    ?>">
								<?php 
    if ( $wi_icon_url ) {
        ?>
								<img class="wi-create-color-box__brand-thumb-img" src="<?php 
        echo esc_url( $wi_icon_url );
        ?>" alt="<?php 
        esc_attr_e( 'Site icon (favicon)', 'webinar-ignition' );
        ?>" />
								<?php 
    }
    ?>
								<span class="wi-create-color-box__brand-thumb-label"><?php 
    echo ( $wi_icon_url ? esc_html_e( 'Favicon', 'webinar-ignition' ) : esc_html_e( 'Add a site icon (favicon)', 'webinar-ignition' ) );
    ?></span>
							</button>
						</div>
						<div class="wi-create-color-box__brand-row" id="wi-create-color-box-brand-row">
							<button type="button" class="button wi-create-color-box__eyedrop" id="wi-create-color-box-eyedrop" title="<?php 
    echo esc_attr__( 'Tip: Make this browser window smaller first. Then click colors on your homepage (or any page) around the wizard. A full-size window only shows wizard colors.', 'webinar-ignition' );
    ?>" aria-describedby="wi-create-color-box-brand-hint"><?php 
    esc_html_e( 'Pick from screen', 'webinar-ignition' );
    ?></button>
							<label class="wi-create-color-box__hex-label" for="wi-create-color-box-hex">
								<span class="screen-reader-text"><?php 
    esc_html_e( 'Brand color hex', 'webinar-ignition' );
    ?></span>
								<input type="text" class="wi-create-color-box__hex" id="wi-create-color-box-hex" maxlength="7" placeholder="#2271b1" spellcheck="false" autocomplete="off" />
							</label>
							<button type="button" class="button wi-create-color-box__brand-add" id="wi-create-color-box-brand-add"><?php 
    esc_html_e( 'Add as new color set', 'webinar-ignition' );
    ?></button>
						</div>
						<p class="wi-create-color-box__brand-hint" id="wi-create-color-box-brand-hint"><?php 
    esc_html_e( 'Tip: shrink this window so your homepage shows beside it. Click a swatch to edit it. Double-click or press-and-hold another swatch in the same set to swap. Use Pick from screen or paste hex + “Add as new color set” to sample.', 'webinar-ignition' );
    ?></p>
						<p class="wi-create-color-box__slot-status" id="wi-create-color-box-slot-status" aria-live="polite"></p>
						<div class="wi-create-color-box__packs-row">
						<div class="wi-create-color-box__packs" id="wi-create-color-box-packs">
							<button type="button" class="wi-create-color-box__pack wi-create-color-box__pack--placeholder" id="wi-create-color-box-placeholder" aria-disabled="true" title="<?php 
    echo esc_attr__( 'Waiting for your page. Pick it above and these slots fill with the colors we find.', 'webinar-ignition' );
    ?>">
								<span class="wi-create-color-box__strip">
									<span class="wi-create-color-box__swatch-btn wi-create-color-box__swatch-btn--empty" data-slot="background" aria-hidden="true"></span>
									<span class="wi-create-color-box__swatch-btn wi-create-color-box__swatch-btn--empty" data-slot="text" aria-hidden="true"></span>
									<span class="wi-create-color-box__swatch-btn wi-create-color-box__swatch-btn--empty" data-slot="button_fill" aria-hidden="true"></span>
								</span>
								<span class="wi-create-color-box__pack-label"><?php 
    esc_html_e( 'From your page', 'webinar-ignition' );
    ?></span>
							</button>
							<?php 
    foreach ( $wi_color_packs as $wi_i => $wi_pack ) {
        ?>
							<label class="wi-create-color-box__pack">
								<input type="radio" name="wi_create_color_pack" value="<?php 
        echo (int) $wi_i;
        ?>"<?php 
        checked( $wi_default_i, $wi_i );
        ?>
									data-source="<?php 
        echo esc_attr( ( isset( $wi_pack['source'] ) ? $wi_pack['source'] : '' ) );
        ?>"
									data-background="<?php 
        echo esc_attr( $wi_pack['background'] );
        ?>"
									data-text="<?php 
        echo esc_attr( $wi_pack['text'] );
        ?>"
									data-heading="<?php 
        echo esc_attr( ( isset( $wi_pack['heading'] ) ? $wi_pack['heading'] : $wi_pack['text'] ) );
        ?>"
									data-button-fill="<?php 
        echo esc_attr( $wi_pack['button_fill'] );
        ?>"
									data-button-text="<?php 
        echo esc_attr( $wi_pack['button_text'] );
        ?>" />
								<span class="wi-create-color-box__strip">
									<button type="button" class="wi-create-color-box__swatch-btn" data-slot="background" style="background:<?php 
        echo esc_attr( $wi_pack['background'] );
        ?>" title="<?php 
        echo esc_attr__( '1. Background', 'webinar-ignition' );
        ?>" aria-label="<?php 
        echo esc_attr__( '1. Background', 'webinar-ignition' );
        ?>"></button>
									<button type="button" class="wi-create-color-box__swatch-btn" data-slot="text" style="background:<?php 
        echo esc_attr( $wi_pack['text'] );
        ?>" title="<?php 
        echo esc_attr__( '2. Text', 'webinar-ignition' );
        ?>" aria-label="<?php 
        echo esc_attr__( '2. Text', 'webinar-ignition' );
        ?>"></button>
									<button type="button" class="wi-create-color-box__swatch-btn" data-slot="button_fill" style="background:<?php 
        echo esc_attr( $wi_pack['button_fill'] );
        ?>" title="<?php 
        echo esc_attr__( '3. Button', 'webinar-ignition' );
        ?>" aria-label="<?php 
        echo esc_attr__( '3. Button', 'webinar-ignition' );
        ?>"></button>
								</span>
								<span class="wi-create-color-box__pack-label"><?php 
        echo esc_html( $wi_pack['label'] );
        ?></span>
							</label>
							<?php 
    }
    ?>
						</div>
						<aside class="wi-create-color-box__legend" id="wi-create-color-box-legend" tabindex="0">
							<p class="wi-create-color-box__legend-title"><?php 
    esc_html_e( 'Swatch order', 'webinar-ignition' );
    ?></p>
							<ul class="wi-create-color-box__legend-list">
								<li>
									<span class="wi-create-color-box__legend-num">1</span>
									<span class="wi-create-color-box__legend-short"><?php 
    esc_html_e( 'Background', 'webinar-ignition' );
    ?></span>
									<span class="wi-create-color-box__legend-long"><?php 
    esc_html_e( 'Page and form surface behind the fields.', 'webinar-ignition' );
    ?></span>
								</li>
								<li>
									<span class="wi-create-color-box__legend-num">2</span>
									<span class="wi-create-color-box__legend-short"><?php 
    esc_html_e( 'Text', 'webinar-ignition' );
    ?></span>
									<span class="wi-create-color-box__legend-long"><?php 
    esc_html_e( 'Labels, body copy, and headings.', 'webinar-ignition' );
    ?></span>
								</li>
								<li>
									<span class="wi-create-color-box__legend-num">3</span>
									<span class="wi-create-color-box__legend-short"><?php 
    esc_html_e( 'Button', 'webinar-ignition' );
    ?></span>
									<span class="wi-create-color-box__legend-long"><?php 
    esc_html_e( 'Register CTA and grid buttons.', 'webinar-ignition' );
    ?></span>
								</li>
							</ul>
							<p class="wi-create-color-box__legend-hover"><?php 
    esc_html_e( 'Hover for details', 'webinar-ignition' );
    ?></p>
						</aside>
						</div>
						<p class="wi-create-color-box__step"><?php 
    esc_html_e( '3. Apply once to your webinar pages', 'webinar-ignition' );
    ?></p>
						<button type="button" class="button button-primary" id="wi-create-color-box-apply"><?php 
    esc_html_e( 'Apply to my webinar pages', 'webinar-ignition' );
    ?></button>
						<span class="wi-fse-color-confirm__status" id="wi-create-color-box-status"></span>
					</div>
					<script type="application/json" id="wi-create-color-box-base-packs"><?php 
    echo wp_json_encode( array_values( $wi_color_packs ) );
    ?></script>
					<?php 
}
?>
					<div class="ai-genrated-area" style="display:none;">
						<?php 
echo do_shortcode( '[wi_ai_generator]' );
?>
					</div>
					<div class="wi-input-wrap wi-create-type-wrap">
						<div class="createTitleCopy1 flex items-center">
							
						

							<svg fill="currentColor"  height="16px" width="16px" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M128 128C92.7 128 64 156.7 64 192L64 448C64 483.3 92.7 512 128 512L384 512C419.3 512 448 483.3 448 448L448 192C448 156.7 419.3 128 384 128L128 128zM496 400L569.5 458.8C573.7 462.2 578.9 464 584.3 464C597.4 464 608 453.4 608 440.3L608 199.7C608 186.6 597.4 176 584.3 176C578.9 176 573.7 177.8 569.5 181.2L496 240L496 400z"/></svg>


							
							<span><?php 
echo esc_html__( 'What kind of webinar?', 'webinar-ignition' );
?></span>
							
						 </div>
						<select class="inputField inputFieldDash2 wi-create-type-select-hidden" name="cloneapp" id="cloneapp" autocomplete="off">
							<optgroup label="<?php 
echo esc_attr__( 'Create New', 'webinar-ignition' );
?>">
								<?php 
if ( !empty( $wi_has_ai ) ) {
    ?>
								<option value="ailive" selected="selected"><?php 
    echo esc_html__( 'Live webinar (AI)', 'webinar-ignition' );
    ?></option>
								<option value="aievergreen"><?php 
    echo esc_html__( 'Evergreen webinar (AI)', 'webinar-ignition' );
    ?></option>
								<?php 
}
?>
								<option value="new"<?php 
echo ( empty( $wi_has_ai ) ? ' selected="selected"' : '' );
?>><?php 
echo esc_html__( 'Live webinar (manual)', 'webinar-ignition' );
?></option>
								<option value="auto"><?php 
echo esc_html__( 'Evergreen webinar (manual)', 'webinar-ignition' );
?></option>
								<option value="import"><?php 
echo esc_html__( 'Import from another site', 'webinar-ignition' );
?></option>
							</optgroup>
							<optgroup label="<?php 
echo esc_attr__( 'Copy an existing webinar', 'webinar-ignition' );
?>">
								<?php 
global $wpdb;
$table_db_name = $wpdb->prefix . 'webinarignition';
// Init user/format vars here so they are always defined regardless of DB content.
$current_user = wp_get_current_user();
$current_user_first_name = ( $current_user->user_firstname ?: '' );
$current_user_last_name = ( $current_user->user_lastname ?: '' );
$current_user_name = ( $current_user->user_firstname && $current_user->user_lastname ? $current_user_first_name . ' ' . $current_user_last_name : $current_user->display_name );
$locale = get_user_locale();
$is_de = strpos( $locale, 'de_' ) === 0;
// WP-Standard-Default (THEMA-wi-wp-standard-sprache, Tobias): a NEW webinar
// defaults to the locale-correct base date format WITH the SHORT weekday (D),
// matching the date-format tab preview ("D, …"). The host can still pick any
// other preset or remove the day afterwards.
//
// Tobias 2026-09-07 ("wirklich international"): the base must come from the
// locale's OWN core date format (WiEventSchedule::wi_locale_default_format,
// the same function every empty-format fallback uses) — NOT from the WI
// translation of the sample key "F j, Y", which fell back to English
// (es/it/ru/pl/pt/nl/tr/ja/zh …) or produced broken samples. The weekday is
// prepended at the front there (the standard position in written dates);
// day/month/year order comes from each language's own format.
$wi_create_df_default = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::wi_locale_default_format( 'date', $locale ) : (( $is_de ? 'D, j. F Y' : 'D, F j, Y' )) );
$date_formats = ( $is_de ? array_values( array_unique( array(
    $wi_create_df_default,
    'd.m.Y',
    'Y-m-d',
    'd/m/Y'
) ) ) : array_values( array_unique( array(
    $wi_create_df_default,
    'Y-m-d',
    'd/m/Y',
    'm/d/Y'
) ) ) );
$default_date_format = $date_formats[0];
$wp_time_format = get_option( 'time_format', 'g:i a' );
$time_formats = array('g:i a', 'g:i A', 'H:i');
$time_format = ( in_array( $wp_time_format, $time_formats, true ) ? $wp_time_format : $time_formats[0] );
$templates = $wpdb->get_results( "SELECT * FROM {$table_db_name}", ARRAY_A );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$templates = array_reverse( $templates );
foreach ( $templates as $template ) {
    $id = stripslashes( $template['ID'] );
    $webinar_data_to_clone = WebinarignitionManager::webinarignition_get_webinar_data( $id );
    $name = ( is_object( $webinar_data_to_clone ) && !empty( $webinar_data_to_clone->webinarURLName2 ) ? stripslashes( $webinar_data_to_clone->webinarURLName2 ) : stripslashes( $template['appname'] ) );
    $webinar_to_clone_type = ( isset( $webinar_data_to_clone->webinar_date ) && webinarignition_is_auto( $webinar_data_to_clone ) ? 'AUTO' : 'live' );
    echo "<option value='" . esc_attr( $id ) . "'>" . esc_html( $name ) . "</option>";
}
?>
							</optgroup>
						</select>
						<p class="createTitleCopy2 wi-create-type-help"><?php 
esc_html_e( 'Live = you present on a set date. Evergreen = runs on a schedule for new sign-ups.', 'webinar-ignition' );
?></p>
					</div>

					<details class="wi-admin-details wi-create-other-ways">
						<summary><?php 
esc_html_e( 'Other ways to create', 'webinar-ignition' );
?></summary>
						<div class="wi-admin-details__inner wi-create-other-ways__inner">
							<?php 
if ( !empty( $wi_has_ai ) ) {
    ?>
							<p class="createTitleCopy2"><?php 
    esc_html_e( 'Set up without AI:', 'webinar-ignition' );
    ?></p>
							<div class="wi-create-other-ways__manual" role="group" aria-label="<?php 
    esc_attr_e( 'Manual setup', 'webinar-ignition' );
    ?>">
								<button type="button" class="button wi-create-other-btn" data-wi-create-type="new"><?php 
    esc_html_e( 'Live webinar (manual)', 'webinar-ignition' );
    ?></button>
								<button type="button" class="button wi-create-other-btn" data-wi-create-type="auto"><?php 
    esc_html_e( 'Evergreen webinar (manual)', 'webinar-ignition' );
    ?></button>
							</div>
							<?php 
}
?>
							<div class="wi-create-other-ways__duplicate">
								<label class="createTitleCopy1" for="wi-create-clone-duplicate"><?php 
esc_html_e( 'Duplicate an existing webinar', 'webinar-ignition' );
?></label>
								<select class="inputField inputFieldDash2" id="wi-create-clone-duplicate" autocomplete="off">
									<option value=""><?php 
esc_html_e( 'Choose a webinar…', 'webinar-ignition' );
?></option>
									<?php 
if ( !empty( $templates ) ) {
    foreach ( $templates as $template ) {
        $id = stripslashes( $template['ID'] );
        $webinar_data_to_clone = WebinarignitionManager::webinarignition_get_webinar_data( $id );
        $name = ( is_object( $webinar_data_to_clone ) && !empty( $webinar_data_to_clone->webinarURLName2 ) ? stripslashes( $webinar_data_to_clone->webinarURLName2 ) : stripslashes( $template['appname'] ) );
        echo '<option value="' . esc_attr( $id ) . '">' . esc_html( $name ) . '</option>';
    }
}
?>
								</select>
							</div>
							<div class="wi-create-other-ways__import">
								<button type="button" class="button wi-create-other-btn" data-wi-create-type="import"><?php 
esc_html_e( 'Import from another site', 'webinar-ignition' );
?></button>
							</div>
							<div class="wi-create-other-ways__submit">
								<button type="button" class="button button-primary wi-create-other-submit"><?php 
esc_html_e( 'Create webinar', 'webinar-ignition' );
?></button>
							</div>
						</div>
					</details>


					<!-- <span style="font-weight:normal;"><?php 
// echo esc_html__('Give your new webinar a name / pretty url...','webinar-ignition');
?></span> -->

					<?php 
/* Name/slug field removed — slug is auto-generated from Title */
?>
					<input type="hidden" name="appname" id="appname" value="">

					<div class="wi-input-wrap">

					<details class="wi-admin-details wi-create-more-options">
						<summary><?php 
esc_html_e( 'More options (language & format)', 'webinar-ignition' );
?></summary>
						<div class="wi-admin-details__inner">
						<div id="webinar_language" style="margin-bottom: 16px;">

							<div class="flex justify-between items-center">
								<p class="createTitleCopy1 flex items-center">

									<svg  width="16px" height="16px" fill="currentColor"  xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M192 64C209.7 64 224 78.3 224 96L224 128L352 128C369.7 128 384 142.3 384 160C384 177.7 369.7 192 352 192L342.4 192L334 215.1C317.6 260.3 292.9 301.6 261.8 337.1C276 345.9 290.8 353.7 306.2 360.6L356.6 383L418.8 243C423.9 231.4 435.4 224 448 224C460.6 224 472.1 231.4 477.2 243L605.2 531C612.4 547.2 605.1 566.1 589 573.2C572.9 580.3 553.9 573.1 546.8 557L526.8 512L369.3 512L349.3 557C342.1 573.2 323.2 580.4 307.1 573.2C291 566 283.7 547.1 290.9 531L330.7 441.5L280.3 419.1C257.3 408.9 235.3 396.7 214.5 382.7C193.2 399.9 169.9 414.9 145 427.4L110.3 444.6C94.5 452.5 75.3 446.1 67.4 430.3C59.5 414.5 65.9 395.3 81.7 387.4L116.2 370.1C132.5 361.9 148 352.4 162.6 341.8C148.8 329.1 135.8 315.4 123.7 300.9L113.6 288.7C102.3 275.1 104.1 254.9 117.7 243.6C131.3 232.3 151.5 234.1 162.8 247.7L173 259.9C184.5 273.8 197.1 286.7 210.4 298.6C237.9 268.2 259.6 232.5 273.9 193.2L274.4 192L64.1 192C46.3 192 32 177.7 32 160C32 142.3 46.3 128 64 128L160 128L160 96C160 78.3 174.3 64 192 64zM448 334.8L397.7 448L498.3 448L448 334.8z"/></svg>


									<span> <?php 
echo esc_html__( 'Language', 'webinar-ignition' );
?></span>
								</p>

								<div class=" wi-help-icon-wrap relative">


								<svg fill="currentColor" width="16px" height="16px" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M320 576C461.4 576 576 461.4 576 320C576 178.6 461.4 64 320 64C178.6 64 64 178.6 64 320C64 461.4 178.6 576 320 576zM288 224C288 206.3 302.3 192 320 192C337.7 192 352 206.3 352 224C352 241.7 337.7 256 320 256C302.3 256 288 241.7 288 224zM280 288L328 288C341.3 288 352 298.7 352 312L352 400L360 400C373.3 400 384 410.7 384 424C384 437.3 373.3 448 360 448L280 448C266.7 448 256 437.3 256 424C256 410.7 266.7 400 280 400L304 400L304 336L280 336C266.7 336 256 325.3 256 312C256 298.7 266.7 288 280 288z"/></svg>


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
// KAMPAGNEN-SPRACHE ZUERST (Tobias 2026-09-29): Die Sprache des Webinars ist die
// Sprache seiner Teilnehmer (Registrierung, Danke-Seite, Live-Raum, Replay, Mails) —
// sie kommt aus der Kampagne, nie aus get_locale() der Seite. Ein englisches Webinar
// auf einer deutschen Seite startete hier bislang still als Deutsch, weil blind die
// Seitensprache vorbelegt war. Vorbelegt wird jetzt die Sprache, die der Host schon
// festgelegt hat: im Free-Modus lässt genau EINE Sprache veröffentlichen, und sie
// steht als Entscheidung in webinarignition_free_active_lang (has_decision trennt
// eine echte Wahl von einem alten Lese-Zeit-Wert).
// Nur wenn niemand eine Sprache genannt hat, bleibt get_locale() der Vorschlag.
// Wichtig: Die Teilnehmer-Seite liest NICHT dieses Formular, sondern ausschließlich
// webinar_lang der Kampagne — applang wird beim Anlegen übernommen
// (inc/callback2.php schreibt es in webinar_lang/settings_language).
$selected_language = get_locale();
if ( function_exists( 'wi_free_language_has_decision' ) && wi_free_language_has_decision() && function_exists( 'wi_free_language_get_active' ) ) {
    $wi_decided_language = trim( (string) wi_free_language_get_active() );
    if ( '' !== $wi_decided_language ) {
        $selected_language = $wi_decided_language;
    }
}
$all_wp_languages = array_keys( wp_get_available_translations() );
// Die Vorbelegung muss eine der angebotenen Optionen sein: ein Wert ohne eigene Option
// wählt nichts vor, und der nächste Absenden-Klick postet dann still die erste Option
// (en_US) — genau die stille Sprachumstellung, die hier behoben wird. Ein Wert, den
// diese Liste nicht kennt, fällt auf get_locale() zurück.
if ( !in_array( $selected_language, $available_languages, true ) && !in_array( $selected_language, $all_wp_languages, true ) ) {
    $selected_language = get_locale();
}
?>
							<select class="inputField inputFieldDash2" id="applang" name="applang" autocomplete="off">
								<?php 
// $all_wp_languages wird oben gesetzt (Sprach-Vorbelegung).
?>


								<!-- Fully Translated Section -->
								<optgroup label="<?php 
esc_attr_e( 'Fully Translated', 'webinar-ignition' );
?>">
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
								<optgroup label="<?php 
esc_attr_e( 'Dates and times in this language, interface in the closest translated one', 'webinar-ignition' );
?>">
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

							<?php 
if ( function_exists( 'wi_free_language_is_free' ) && wi_free_language_is_free() ) {
    ?>
							<p class="createTitleCopy2" style="color:#856404;background:#fff3cd;border:1px solid #f0c040;border-radius:4px;padding:6px 10px;margin-top:6px;">
								<?php 
    $wi_active = wi_free_language_get_active();
    $wi_name = wi_free_language_get_name( $wi_active );
    echo sprintf( 
        /* translators: %1$s: active language name */
        esc_html__( 'Free: Deine aktive Sprache ist "%1$s". Alle veröffentlichten Webinare verwenden diese Sprache. Upgrade auf Plus für mehrere Sprachen.', 'webinar-ignition' ),
        esc_html( $wi_name )
     );
    ?>
							</p>
							<?php 
}
?>

						</div>


					</div>
					</details>

					<div class="importArea" style="display:none;">
						<input type="hidden" id="wi_page_output_path" value="standard" />
						<div class="createTitleCopy1 flex items-center">
							<svg width="16px" height="16px" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M192 64C156.7 64 128 92.7 128 128L128 368L310.1 368L279.1 337C269.7 327.6 269.7 312.4 279.1 303.1C288.5 293.8 303.7 293.7 313 303.1L385 375.1C394.4 384.5 394.4 399.7 385 409L313 481C303.6 490.4 288.4 490.4 279.1 481C269.8 471.6 269.7 456.4 279.1 447.1L310.1 416.1L128 416.1L128 512.1C128 547.4 156.7 576.1 192 576.1L448 576.1C483.3 576.1 512 547.4 512 512.1L512 234.6C512 217.6 505.3 201.3 493.3 189.3L386.7 82.7C374.7 70.7 358.5 64 341.5 64L192 64zM453.5 240L360 240C346.7 240 336 229.3 336 216L336 122.5L453.5 240z"/></svg>
						<span> <?php 
esc_html_e( 'Import Campaign', 'webinar-ignition' );
?> </span>
						</div>
						<p class="createTitleCopy2"><?php 
esc_html_e( 'Paste in the export code below from another WI campaign...', 'webinar-ignition' );
?></p>
						<div style="margin-bottom:10px;">
							<input type="file" id="import-file" accept=".txt,.json" />
							<button type="button" id="load-import-file" class="button button-primary">
								<?php 
esc_html_e( 'Load File', 'webinar-ignition' );
?>
							</button>
						</div>
						<textarea id="importcode" style="width:100%; height: 150px;"
							placeholder="<?php 
esc_html_e( 'Add import code here...', 'webinar-ignition' );
?>"></textarea>
					</div>
					
					<details class="wi-admin-details wi-create-datetime-options wi-admin-advanced">
						<summary><?php 
esc_html_e( 'Date and time display format', 'webinar-ignition' );
?></summary>
						<div class="wi-admin-details__inner wi-date-and-time-preview-tab-wrap">
						<p class="createTitleCopy1 flex items-center">

						<svg  width="16px" height="16px" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M224 64C206.3 64 192 78.3 192 96L192 128L160 128C124.7 128 96 156.7 96 192L96 240L544 240L544 192C544 156.7 515.3 128 480 128L448 128L448 96C448 78.3 433.7 64 416 64C398.3 64 384 78.3 384 96L384 128L256 128L256 96C256 78.3 241.7 64 224 64zM96 288L96 480C96 515.3 124.7 544 160 544L480 544C515.3 544 544 515.3 544 480L544 288L96 288z"/></svg>


							<span> <?php 
echo esc_html__( 'Date and Time Format', 'webinar-ignition' );
?></span>
						</p>

						<div class="wi-tabs-wrap">
							<div class="wi_tabs">
								<div class="wi_tab flex justify-between" data-tab="1">

									<div></div>
									<div class="flex flex-col">
										<span class="wi-title"><?php 
esc_html_e( 'Date Format', 'webinar-ignition' );
?> </span>
										<span class="formatPreview" id="date_format_preview_tab"><?php 
echo esc_html( date_i18n( $default_date_format ) );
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
											<?php 
esc_html_e( 'Time Format', 'webinar-ignition' );
?>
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


									<?php 
$wi_custom_sentinel = '__WI_CUSTOM__';
$date_formats_unique = array_unique( $date_formats );
// For create, always start with first preset selected.
$create_date_format = $date_formats_unique[0];
?>
									<div class="date-radio-wrap">
										<?php 
foreach ( $date_formats_unique as $date_format ) {
    ?>
											<label id='default_date_radio_label'>
												<input type='radio' name="date_format_custom_new" value="<?php 
    echo esc_attr( $date_format );
    ?>" <?php 
    echo ( $date_format === $create_date_format ? 'checked' : '' );
    ?> />
												<span class="date-time-text format-i18n"><?php 
    echo esc_html( date_i18n( $date_format ) );
    ?></span>
												<code><?php 
    echo esc_html( $date_format );
    ?></code>
											</label>
										<?php 
}
?>
									</div>

									<?php 
// A066: Custom radio with sentinel — same as Tab6.
?>
									<label>
										<input type='radio' name="date_format_custom_new" id="wi_date_format_custom_radio_new" value="<?php 
echo esc_attr( $wi_custom_sentinel );
?>" />
										<span class="date-time-text date-time-custom-text"><?php 
esc_html_e( 'Custom:', 'webinar-ignition' );
?></span>
										<input type="text" name="date_format_custom" id="date_format_custom" value="<?php 
echo esc_attr( $create_date_format );
?>" class="ml-5 small-text" autocomplete="off" />
									</label>
									<span style="display: none;"><input type="radio" checked name="date_format" id="date_format_custom_radio" value="<?php 
echo esc_attr( $create_date_format );
?>" /></span>
									<input type="hidden" id="apptz" value="<?php 
echo esc_attr( wp_timezone_string() );
?>" />

									<?php 
// A066: Tag-Button replaces checkbox — same as Tab6.
?>
									<div id="wi_show_day_wrap" style="margin-top:8px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
										<button type="button" id="wi_add_day_btn" class="button button-secondary" style="font-size:12px; padding:2px 10px; height:auto;">
											<?php 
printf( 
    /* translators: %s = localized day abbreviation */
    esc_html__( '+ Add day (%s)', 'webinar-ignition' ),
    '<span id="wi_day_string">' . esc_html( date_i18n( 'D' ) ) . '</span>'
 );
?>
										</button>
										<div id="wi_day_string_input" style="display:inline-flex; gap:8px;">
											<label style="font-size:12px;">
												<input type="radio" name="day_string" value="D" data-string="<?php 
echo esc_html( date_i18n( 'D' ) );
?>" checked>
												<?php 
esc_html_e( 'Short', 'webinar-ignition' );
?>
											</label>
											<label style="font-size:12px;">
												<input type="radio" name="day_string" value="l" data-string="<?php 
echo esc_attr( date_i18n( 'l' ) );
?>">
												<?php 
esc_html_e( 'Long', 'webinar-ignition' );
?>
											</label>
										</div>
									</div>
									<br />
									<p class="inputTitleHelp" style="margin:0 0 12px;"><?php 
echo esc_html__( 'This format is used on your registration page, thank-you page, and emails.', 'webinar-ignition' );
?></p>
					<p><strong><?php 
esc_html_e( 'Preview:', 'webinar-ignition' );
?></strong> <span class="formatPreview" id="date_format_preview"><?php 
echo esc_html( date_i18n( $create_date_format ) );
?></span></p>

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
$counter = 0;
foreach ( $time_formats as $format ) {
    $checked = ( $format === $wp_time_format ? 'checked' : '' );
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
					</details>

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
esc_html_e( 'When is your webinar?', 'webinar-ignition' );
?></h2>

						<p style="margin:0px; margin-top: 3px;"><?php 
esc_html_e( 'Title, host name, and schedule. You can change these anytime.', 'webinar-ignition' );
?></p>
					</div>

					<br clear="left">
				</div>

				<div class="weDashDateInner">

					<div class="weDashSection">
						<span class="weDashSectionTitle flex items-center">


						<svg height="16px" width="16px" fill="currentColor" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M96.5 160L96.5 309.5C96.5 326.5 103.2 342.8 115.2 354.8L307.2 546.8C332.2 571.8 372.7 571.8 397.7 546.8L547.2 397.3C572.2 372.3 572.2 331.8 547.2 306.8L355.2 114.8C343.2 102.7 327 96 310 96L160.5 96C125.2 96 96.5 124.7 96.5 160zM208.5 176C226.2 176 240.5 190.3 240.5 208C240.5 225.7 226.2 240 208.5 240C190.8 240 176.5 225.7 176.5 208C176.5 190.3 190.8 176 208.5 176z"/></svg>


							<span><?php 
esc_html_e( 'Title', 'webinar-ignition' );
?> *</span>

						</span>

						<input type="text" class="inputField inputFieldDash elem" name="webinarURLName2" id="webinarURLName2" value=""
							placeholder="<?php 
esc_attr_e( 'Enter webinar title', 'webinar-ignition' );
?>">
					</div>

					<div class="weDashSection">
						<span class="weDashSectionTitle">


						<svg width="16px" height="16px" fill="currentColor"  xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><!--!Font Awesome Free v7.0.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license/free Copyright 2025 Fonticons, Inc.--><path d="M256.1 72C322.4 72 376.1 125.7 376.1 192C376.1 258.3 322.4 312 256.1 312C189.8 312 136.1 258.3 136.1 192C136.1 125.7 189.8 72 256.1 72zM226.4 368L285.8 368C292.5 368 299 368.4 305.5 369.1C304.6 374 304.1 379 304.1 384.1L304.1 476.2C304.1 501.7 314.2 526.1 332.2 544.1L364.1 576L77.8 576C61.4 576 48.1 562.7 48.1 546.3C48.1 447.8 127.9 368 226.4 368zM352.1 476.2L352.1 384.1C352.1 366.4 366.4 352.1 384.1 352.1L476.2 352.1C488.9 352.1 501.1 357.2 510.1 366.2L606.1 462.2C624.8 480.9 624.8 511.3 606.1 530.1L530 606.2C511.3 624.9 480.9 624.9 462.1 606.2L366.1 510.2C357.1 501.2 352 489 352 476.3zM456.1 432C456.1 418.7 445.4 408 432.1 408C418.8 408 408.1 418.7 408.1 432C408.1 445.3 418.8 456 432.1 456C445.4 456 456.1 445.3 456.1 432z"/></svg>


							<span> <?php 
esc_html_e( 'Webinar Host', 'webinar-ignition' );
?> * </span>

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
esc_html_e( 'Date', 'webinar-ignition' );
?> * <span class="weDashSectionIcon"><i class="icon-calendar"></i></span>
						</span>
						<!-- <br clear="right"> -->
						<input type="date" class="inputField inputFieldDash elem" name="webinar_date" id="webinar_date"
							value="<?php 
echo esc_attr( wp_date( 'Y-m-d', strtotime( '+3 days' ) ) );
?>">
					</div>

					<div class="weDashSection" id="createToggle2">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Start time', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-time"></i></span>
						</span>
						<!-- <br clear="right"> -->
						<input type="time" class="inputField inputFieldDash elem" name="webinar_start_time" id="webinar_start_time"
							data-wi-nopickatime="1"
							value="<?php 
echo esc_attr( wp_date( 'H:i' ) );
?>">
					</div>

					<div class="weDashSection" id="createToggle4">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Length (minutes)', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-time"></i></span>
						</span>
						<!-- <br clear="right"> -->
						<input type="number" class="inputField inputFieldDash elem" name="webinar_start_duration" id="webinar_start_duration" value="60" />
					</div>

					<div class="weDashSection" id="createToggle3">
						<span class="weDashSectionTitle"><?php 
esc_html_e( 'Timezone', 'webinar-ignition' );
?> *
							<span class="weDashSectionIcon"><i class="icon-globe"></i></span>
						</span>
						<!-- <br clear="right"> -->
						<select name="webinar_timezone" id="webinar_timezone" class="wi_webinar_timezone wi_webinar_timezone_create inputField inputFieldDash elem" required>
							<?php 
// Always resolve to a real IANA identifier (handles gmt_offset-only sites too).
$wi_create_tz = WiEventSchedule::normalize_tz( wp_timezone_string() );
echo wp_kses( webinarignition_create_tz_select_list( $wi_create_tz, get_user_locale() ), array(
    'option'   => array(
        'value'    => array(),
        'selected' => array(),
    ),
    'optgroup' => array(
        'label' => array(),
    ),
) );
?>
						</select>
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

						<i class="icon-plus-sign" style="margin-right: 2px;"></i>
						<?php 
esc_html_e( 'Create webinar', 'webinar-ignition' );
?>

					</div>
				</a>
			</div>
		</div>


	</div>





	<br clear="all" />


	<div class="timezoneRef wi-time-zone-ref">
		<div class="timezoneRefTitle">
			<span class="wi-title"><?php 
esc_html_e( 'Reference', 'webinar-ignition' );
?></span>
			<span class="wi-time">
				<?php 
esc_html_e( 'Local time:', 'webinar-ignition' );
?>
				<span class="timezoneRefZ"
					data-date-format="<?php 
echo esc_attr( $default_date_format );
?>"
					data-time-format="<?php 
echo esc_attr( $time_format );
?>"
				><?php 
echo esc_html( WiEventSchedule::format_current_time_in_tz( $wi_create_tz, $default_date_format, $time_format ) );
?></span>
			</span>
		</div>
	</div>
</div>


</div>

<br clear="left" />
