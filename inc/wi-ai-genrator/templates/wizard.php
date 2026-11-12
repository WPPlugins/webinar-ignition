<?php
if (!defined('ABSPATH')) exit;
?>
<div class="wi-wizard-container">
    <div class="wi-wizard-card">
        <div class="wi-card-header">
            <h1><?php echo wi_icon( 'rocket' ); ?> <?php echo esc_html( wi_strip_emoji( _x( '🚀 AI Webinar Generator' , 'admin_ui', 'webinar-ignition') ) ); ?></h1>
            <p class="wi-subtitle"><?php echo esc_html( _x( 'Any language possible. One per form run' , 'admin_ui', 'webinar-ignition') ); ?></p>
        </div>

        <div class="wi-card-body">
            <!-- =================== STEP 1: BASIC INFO =================== -->
            <div id="wi-step-1" class="wi-step wi-step-active">
                <h2><?php echo esc_html( _x( 'Step 1 of 2: Webinar Details' , 'admin_ui', 'webinar-ignition') ); ?></h2>
                <p class="wi-step-description"><?php echo esc_html( _x( 'Tell us about your webinar idea' , 'admin_ui', 'webinar-ignition') ); ?></p>
                <div class="wi-form-group">
                    <label for="webinar_title"><?php echo esc_html( _x( 'Webinar Title' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <input type="text" id="webinar_title" placeholder="<?php echo esc_attr( _x( 'e.g., How to Detox Naturally' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-input" />
                </div>

                <div class="wi-form-group">
                    <label for="target_audience"><?php echo esc_html( _x( 'Target Audience' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <textarea id="target_audience" placeholder="<?php echo esc_attr( _x( 'e.g., Health-conscious people aged 25-55 interested in natural wellness...' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-textarea"></textarea>
                </div>

                <div class="wi-form-group">
                    <label for="primary_goal"><?php echo esc_html( _x( 'Primary Goal' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <textarea id="primary_goal" placeholder="<?php echo esc_attr( _x( 'e.g., Convert attendees to a $50/month wellness subscription program...' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-textarea"></textarea>
                </div>

                <div class="wi-form-group">
                    <label for="host_name"><?php echo esc_html( _x( 'Webinar host / speaker name' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <input type="text" id="host_name" value="<?php echo esc_attr( is_user_logged_in() ? wp_get_current_user()->display_name : '' ); ?>" placeholder="<?php echo esc_attr( _x( 'Your name as shown to attendees' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-input" />
                </div>

                <div class="wi-form-group">
                    <label for="wi_ai_language"><?php echo esc_html( _x( 'Webinar language' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <?php
                    if ( ! function_exists( 'wp_get_available_translations' ) ) {
                        require_once ABSPATH . 'wp-admin/includes/translation-install.php';
                    }
                    $wi_ai_translations        = wp_get_available_translations();
                    $wi_ai_available_languages = function_exists( 'webinarignition_get_available_languages' ) ? webinarignition_get_available_languages() : array();
                    $wi_ai_available_languages = array_map(function ($value) {
                        return str_replace(array('webinarignition-', 'webinar-ignition-'), '', $value);
                    }, $wi_ai_available_languages);
                    $wi_ai_available_languages = array_values( array_unique( array_merge(array('en_US'), $wi_ai_available_languages) ) );
                    $wi_ai_translations        = array_merge(array('en_US' => array('native_name' => __('English', 'webinar-ignition'))), $wi_ai_translations);
                    $wi_ai_all_wp_languages    = array_keys( wp_get_available_translations() );
                    ?>
                    <select id="wi_ai_language" class="wi-form-input">
                        <option value="" selected><?php echo esc_html( _x( 'Auto-detect from webinar text' , 'admin_ui', 'webinar-ignition') ); ?></option>
                        <optgroup label="<?php echo esc_attr( _x( 'Fully Translated' , 'admin_ui', 'webinar-ignition') ); ?>">
                            <?php foreach ( $wi_ai_available_languages as $language ) : ?>
                                <option value="<?php echo esc_attr( $language ); ?>">
                                    <?php echo isset( $wi_ai_translations[ $language ] ) ? esc_html( $wi_ai_translations[ $language ]['native_name'] ) : esc_html( $language ); ?>
                                </option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="<?php echo esc_attr( _x( 'Date & Time Only' , 'admin_ui', 'webinar-ignition') ); ?>">
                            <?php foreach ( $wi_ai_all_wp_languages as $language ) : ?>
                                <?php if ( ! in_array( $language, $wi_ai_available_languages, true ) ) : ?>
                                    <option value="<?php echo esc_attr( $language ); ?>">
                                        <?php echo isset( $wi_ai_translations[ $language ] ) ? esc_html( $wi_ai_translations[ $language ]['native_name'] ) : esc_html( $language ); ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                    <small><?php echo esc_html( _x( 'Auto-detect usually works. Choose a language here if you need a specific variant, e.g. Español de México instead of Español.' , 'admin_ui', 'webinar-ignition') ); ?></small>
                </div>

                <button id="wi-btn-start" class="wi-btn wi-btn-primary wi-btn-lg">
                    <?php echo esc_html( _x( 'Continue to Content Sources →' , 'admin_ui', 'webinar-ignition') ); ?>
                </button>
            </div>

            <!-- =================== STEP 2: CONTENT URLS =================== -->
            <div id="wi-step-2" class="wi-step" style="display: none;">
                <h2><?php echo esc_html( _x( 'Step 2 of 2: Content Sources (Optional)' , 'admin_ui', 'webinar-ignition') ); ?></h2>
                <p class="wi-step-description"><?php echo esc_html( _x( 'Share your website & social media so AI can match your tone & style' , 'admin_ui', 'webinar-ignition') ); ?></p>
                <p class="wi-step-description wi-harvest-hint"><?php echo esc_html( _x( 'We automatically search your WordPress pages, homepage, past webinars, and any URL you add for matching About, testimonials, FAQ, benefits, contact, and video content. nothing extra required.' , 'admin_ui', 'webinar-ignition') ); ?></p>
				<div class="wi-form-group">
                    <label for="webinar_type"><?php echo esc_html( _x( 'Webinar Type' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <select id="webinar_type" class="wi-form-input">
                        <option value="live"><?php echo esc_html( _x( 'Live Webinar' , 'admin_ui', 'webinar-ignition') ); ?></option>
                        <option value="evergreen"><?php echo esc_html( _x( 'Evergreen Webinar' , 'admin_ui', 'webinar-ignition') ); ?></option>
                    </select>
                </div>
                <div class="wi-form-group">
                    <label for="website_url"><?php echo esc_html( _x( 'Existing webinar / landing page URL (optional, text copied verbatim)' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <input type="url" id="website_url" placeholder="<?php echo esc_attr( _x( 'https://yoursite.com' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-input" />
                </div>

                <div class="wi-form-group">
                    <label for="social_urls"><?php echo esc_html( _x( 'Social Media URLs (optional, one per line)' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <textarea id="social_urls" placeholder="<?php echo esc_attr( _x( 'https://instagram.com/yourprofile' , 'admin_ui', 'webinar-ignition') ) . "\n" . esc_attr( _x( 'https://facebook.com/yourpage' , 'admin_ui', 'webinar-ignition') ) . "\n" . esc_attr( _x( 'https://linkedin.com/company/yourcompany' , 'admin_ui', 'webinar-ignition') ); ?>" class="wi-form-textarea"></textarea>
                </div>

                <div class="wi-form-group">
                    <label for="wi-attach-zone"><?php echo esc_html( _x( 'Add reference files (optional)' , 'admin_ui', 'webinar-ignition') ); ?></label>
                    <p class="wi-step-description wi-attach-hint"><?php echo esc_html( _x( 'Attach images, PDF or Office documents so the AI can use them as content and style reference.' , 'admin_ui', 'webinar-ignition') ); ?></p>
                    <div id="wi-attach-zone" class="wi-attach-zone" tabindex="0" role="button" aria-label="<?php echo esc_attr( _x( 'Add reference files (optional)' , 'admin_ui', 'webinar-ignition') ); ?>">
                        <span class="wi-attach-zone__cta"><?php echo esc_html( _x( 'Paste an image, drop files here, or choose…' , 'admin_ui', 'webinar-ignition') ); ?></span>
                    </div>
                    <input type="file" id="wi-attach-file" class="wi-attach-file" accept="image/png,image/jpeg,image/webp,image/gif,.pdf,.docx,.pptx,.xlsx,.odt" multiple hidden />
                    <div id="wi-attachments" class="wi-attachments" style="display:none;"></div>
                    <p id="wi-attach-status" class="wi-attach-status" aria-live="polite"></p>
                    <small class="wi-attach-privacy-note"><?php echo esc_html( _x( 'Images go to the AI service for analysis. Do not attach personal data such as contact lists or card numbers.' , 'admin_ui', 'webinar-ignition') ); ?></small>
                </div>

                <button id="wi-btn-generate" class="wi-btn wi-btn-primary wi-btn-lg">
                    <?php echo wi_icon( 'bot' ); ?> <?php echo esc_html( wi_strip_emoji( _x( '🤖 Generate Webinar Content' , 'admin_ui', 'webinar-ignition') ) ); ?>
                </button>

                <?php // Meldung des Relays (Verbindung, Lizenz, Update), gefuellt vom Skript, Styling aus dem Stylesheet. ?>
                <div id="wi-ai-notice" class="wi-ai-notice" hidden aria-live="polite"></div>

                <div id="wi-loading" style="display: none; margin-top: 20px; text-align: center;">
                    <div class="wi-spinner"></div>
                    <p><?php echo esc_html( _x( 'Analyzing content & generating your webinar... (this may take 30-60 seconds)' , 'admin_ui', 'webinar-ignition') ); ?></p>
                </div>

                <div id="wi-success-message" style="display: none; margin-top: 20px; padding: 15px; background-color: #d4edda; border-radius: 6px; color: #155724;"></div>
            </div>

            <!-- =================== STEP 3: PUBLISH PATH =================== -->
            <?php
            $wi_publish_path_ref = function_exists( 'wi_get_host_latest_ai_gutenberg_webinar_reference' )
                ? wi_get_host_latest_ai_gutenberg_webinar_reference()
                : null;
            $wi_publish_path_recommend_builtin = empty( $wi_publish_path_ref );
            ?>
            <div id="wi-step-3" class="wi-step" style="display: none;" data-wi-recommend-builtin="<?php echo $wi_publish_path_recommend_builtin ? '1' : '0'; ?>">
                <h2><?php echo esc_html( _x( 'How do you want to publish registration and thank-you?' , 'admin_ui', 'webinar-ignition') ); ?></h2>
                <div class="wi-publish-path-cards">
                    <label class="wi-publish-path-card<?php echo $wi_publish_path_recommend_builtin ? ' is-selected' : ''; ?>" data-wi-publish-path="standard">
                        <input type="radio" name="wi_publish_path" value="standard"<?php echo $wi_publish_path_recommend_builtin ? ' checked="checked"' : ''; ?> />
                        <?php if ( $wi_publish_path_recommend_builtin ) : ?>
                        <span class="wi-publish-path-card__badge"><?php echo esc_html( _x( 'Recommended' , 'admin_ui', 'webinar-ignition') ); ?></span>
                        <?php endif; ?>
                        <span class="wi-publish-path-card__title"><?php echo esc_html( _x( 'Use WI built-in pages' , 'admin_ui', 'webinar-ignition') ); ?></span>
                        <span class="wi-publish-path-card__body"><?php
                        if ( $wi_publish_path_recommend_builtin ) {
                            echo esc_html( _x( 'Fastest way to go live, tested on every host. We create your registration pages for you (thank-you included).' , 'admin_ui', 'webinar-ignition') );
                        } else {
                            echo esc_html( _x( 'Fastest way to go live. Same registration blocks as your previous AI webinars.' , 'admin_ui', 'webinar-ignition') );
                        }
                        ?></span>
                    </label>
                    <label class="wi-publish-path-card" data-wi-publish-path="page_builder">
                        <input type="radio" name="wi_publish_path" value="page_builder" />
                        <span class="wi-publish-path-card__title"><?php echo esc_html( _x( 'Build in my page builder' , 'admin_ui', 'webinar-ignition') ); ?></span>
                        <span class="wi-publish-path-card__body"><?php echo esc_html( _x( 'Paste WI shortcodes in Elementor, Divi, or similar for registration. Your thank-you page is still created for you.' , 'admin_ui', 'webinar-ignition') ); ?></span>
                        <span id="wi-publish-path-reference" class="wi-publish-path-card__ref" style="display:none;"></span>
                    </label>
                </div>
                <button id="wi-btn-publish-continue" type="button" class="wi-btn wi-btn-primary wi-btn-lg"<?php echo $wi_publish_path_recommend_builtin ? '' : ' disabled="disabled"'; ?>>
                    <?php echo esc_html( _x( 'Continue and create webinar' , 'admin_ui', 'webinar-ignition') ); ?>
                </button>
            </div>
        </div>

        <div class="wi-card-footer">
            <p class="wi-footer-text"><?php echo esc_html( _x( 'Your data is processed securely with Perplexity AI | No data stored permanently' , 'admin_ui', 'webinar-ignition') ); ?></p>
        </div>
    </div>
</div>

<style>
    .wi-wizard-container {
        display: flex;
        justify-content: center;
        align-items: center;
        min-height: 400px;
        padding: 20px;
        background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
    }

    .wi-wizard-card {
        background: white;
        border-radius: 12px;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
        width: 100%;
        max-width: 600px;
        overflow: hidden;
    }

    .wi-card-header {
        background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
        color: white;
        padding: 30px 20px;
        text-align: center;
    }

    .wi-card-header h1 {
        margin: 0 0 10px 0;
        font-size: 28px;
    }

    .wi-subtitle {
        margin: 0;
        font-size: 14px;
        opacity: 0.9;
    }

    .wi-card-body {
        padding: 30px;
    }

    .wi-card-footer {
        background: #f9f9f9;
        padding: 15px 20px;
        border-top: 1px solid #eee;
        text-align: center;
    }

    .wi-footer-text {
        margin: 0;
        font-size: 12px;
        color: #999;
    }

    .wi-step {
        animation: fadeIn 0.3s ease-in;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    .wi-step h2 {
        margin: 0 0 5px 0;
        font-size: 22px;
        color: #333;
    }

    .wi-step-description {
        margin: 0 0 20px 0;
        color: #666;
        font-size: 14px;
    }

    .wi-form-group {
        margin-bottom: 18px;
    }

    .wi-form-group label {
        display: block;
        margin-bottom: 6px;
        font-weight: 600;
        font-size: 14px;
        color: #333;
    }

    .wi-form-input,
    .wi-form-textarea {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-family: inherit;
        font-size: 14px;
        transition: border-color 0.2s;
    }

    .wi-form-input:focus,
    .wi-form-textarea:focus {
        outline: none;
        border-color: #2196F3;
        box-shadow: 0 0 0 3px rgba(33, 150, 243, 0.1);
    }

    .wi-form-textarea {
        min-height: 100px;
        resize: vertical;
    }

    .wi-btn {
        display: inline-block;
        padding: 12px 24px;
        border: none;
        border-radius: 6px;
        font-size: 15px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.2s;
        text-align: center;
        width: 100%;
        box-sizing: border-box;
    }

    .wi-btn:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .wi-btn-primary {
        background: linear-gradient(135deg, #2196F3 0%, #1976D2 100%);
        color: white;
    }

    .wi-btn-primary:hover:not(:disabled):not(.is-busy) {
        background: linear-gradient(135deg, #1976D2 0%, #1565C0 100%);
        box-shadow: 0 4px 12px rgba(33, 150, 243, 0.4);
    }

    .wi-btn.is-busy {
        position: relative;
        pointer-events: none;
        cursor: progress;
        color: rgba(255, 255, 255, 0.35);
    }

    .wi-btn.is-busy::after {
        content: "";
        position: absolute;
        top: 50%;
        left: 50%;
        width: 18px;
        height: 18px;
        margin: -9px 0 0 -9px;
        border: 2px solid #fff;
        border-top-color: transparent;
        border-radius: 50%;
        animation: spin 0.7s linear infinite;
    }

    .wi-btn-lg {
        padding: 14px 28px;
        font-size: 16px;
        margin-top: 10px;
    }

    .wi-spinner {
        display: inline-block;
        width: 40px;
        height: 40px;
        border: 4px solid #f3f3f3;
        border-top: 4px solid #2196F3;
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% { transform: rotate(0deg); }
        100% { transform: rotate(360deg); }
    }


    .wi-publish-path-cards {
        display: flex;
        flex-direction: column;
        gap: 12px;
        margin-bottom: 16px;
    }

    .wi-publish-path-card {
        display: block;
        border: 2px solid #e0e0e0;
        border-radius: 8px;
        padding: 14px 16px;
        cursor: pointer;
        position: relative;
        transition: border-color 0.15s ease, background 0.15s ease, box-shadow 0.15s ease;
    }

    .wi-publish-path-card:hover {
        border-color: #90caf9;
        background: #fafcff;
        box-shadow: 0 2px 8px rgba(33, 150, 243, 0.12);
    }

    .wi-publish-path-card.is-selected:hover {
        border-color: #2196F3;
        background: #f3f9ff;
    }

    .wi-publish-path-card.is-selected {
        border-color: #2196F3;
        background: #f3f9ff;
    }

    .wi-publish-path-card input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .wi-publish-path-card__badge {
        display: inline-block;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #1565C0;
        margin-bottom: 6px;
    }

    .wi-publish-path-card__title {
        display: block;
        font-weight: 700;
        font-size: 15px;
        color: #222;
        margin-bottom: 6px;
    }

    .wi-publish-path-card__body {
        display: block;
        font-size: 13px;
        color: #555;
        line-height: 1.45;
    }

    .wi-publish-path-card__ref {
        display: block;
        margin-top: 10px;
        font-size: 12px;
    }

    .wi-publish-path-card__ref a {
        color: #1976D2;
    }

    .wi-attach-hint {
        margin: 0 0 8px 0;
        font-size: 13px;
    }

    .wi-attach-zone {
        border: 2px dashed #c3cfe2;
        border-radius: 8px;
        padding: 20px;
        text-align: center;
        color: #666;
        cursor: pointer;
        transition: border-color 0.15s ease, background 0.15s ease;
    }

    .wi-attach-zone:hover,
    .wi-attach-zone:focus {
        border-color: #2196F3;
        background: #f3f9ff;
        outline: none;
    }

    .wi-attach-zone.is-dragover {
        border-color: #1976D2;
        background: #e8f3ff;
    }

    .wi-attach-zone__cta {
        font-size: 14px;
    }

    .wi-attach-file {
        display: none;
    }

    .wi-attachments {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 10px;
    }

    .wi-attach-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f3f9ff;
        border: 1px solid #bbdefb;
        border-radius: 6px;
        padding: 4px 8px;
        font-size: 13px;
        color: #333;
    }

    .wi-attach-chip__thumb {
        width: 28px;
        height: 28px;
        object-fit: cover;
        border-radius: 4px;
    }

    .wi-attach-chip__doc-icon {
        font-size: 18px;
        line-height: 1;
    }

    .wi-attach-chip__name {
        max-width: 180px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .wi-attach-chip__remove {
        border: none;
        background: transparent;
        color: #c62828;
        font-size: 16px;
        line-height: 1;
        cursor: pointer;
        padding: 0 2px;
    }

    .wi-attach-chip__remove:hover {
        color: #8e0000;
    }

    .wi-attach-status {
        margin: 6px 0 0;
        font-size: 13px;
        color: #1976D2;
        min-height: 16px;
    }

    .wi-attach-privacy {
        display: block;
        width: 100%;
        font-size: 12px;
        color: #b26a00;
        margin-bottom: 6px;
    }

    .wi-attach-privacy-note {
        display: block;
        margin-top: 6px;
        color: #999;
    }

    @media (max-width: 600px) {
        .wi-wizard-card {
            border-radius: 8px;
        }

        .wi-card-header {
            padding: 20px;
        }

        .wi-card-header h1 {
            font-size: 24px;
        }

        .wi-card-body {
            padding: 20px;
        }
    }
</style>
