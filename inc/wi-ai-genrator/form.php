<?php
/**
 * WI AI Generator - Complete Form & Wizard Template
 * Version: 2.2.0
 * Shows form initially, then wizard after submission
 */

if (!defined('ABSPATH')) exit;
?>

<div class="wi-wizard-wrapper">
    <!-- FORM SECTION -->
    <div id="wi-form-section" class="wi-form-container" style="display: block;">
        <h2>🚀 WebinarIgnition AI Generator</h2>
        <p class="wi-subtitle">Automatically generate your complete webinar setup with AI</p>
        
        <form id="wi-ai-generator-form" method="POST">
            <?php wp_nonce_field('wi_ai_gen_nonce', 'nonce'); ?>
            
            <div class="wi-form-group">
                <label for="webinar_title">📌 Webinar Title</label>
                <input 
                    type="text" 
                    id="webinar_title" 
                    name="webinar_title" 
                    class="wi-form-input" 
                    placeholder="e.g. 'How to Double Your Energy in 30 Days'"
                    required
                >
                <small>The title of your webinar</small>
            </div>
            
            <div class="wi-form-group">
                <label for="target_audience">👥 Target Audience</label>
                <input 
                    type="text" 
                    id="target_audience" 
                    name="target_audience" 
                    class="wi-form-input" 
                    placeholder="e.g. 'Working professionals age 30+ with low energy'"
                    required
                >
                <small>Who are your ideal participants?</small>
            </div>
            
            <div class="wi-form-group">
                <label for="primary_goal">🎯 Primary Goal</label>
                <input 
                    type="text" 
                    id="primary_goal" 
                    name="primary_goal" 
                    class="wi-form-input" 
                    placeholder="e.g. 'Participants learn 7 proven energy-boosting steps'"
                    required
                >
                <small>What should participants learn?</small>
            </div>
            
            <div id="wi-form-message" class="wi-message" style="display: none;"></div>
            
            <button type="submit" class="wi-btn wi-btn-primary wi-btn-lg" id="wi-submit-btn">
                ▶️ Start Wizard
            </button>
        </form>
        
        <div class="wi-info-box">
            <h4>ℹ️ How it works:</h4>
            <ol>
                <li>Answer 3 simple questions about your webinar</li>
                <li>The wizard automatically generates your content</li>
                <li>Download the JSON file to WebinarIgnition</li>
                <li>Launch your webinar!</li>
            </ol>
        </div>
    </div>

    <!-- WIZARD SECTION (shown after form submission) -->
    <div class="wi-wizard-container" style="display: none;">
        <div class="wi-wizard-header">
            <h2>🎯 WebinarIgnition AI Wizard</h2>
            <p class="wi-wizard-progress"><span id="wi-step-counter">Step 1</span> of 5</p>
        </div>

        <div class="wi-wizard-content">
            <!-- Step 1: Duration -->
            <div class="question-container" id="wi-step-1" style="display: block;">
                <div class="wi-question">
                    <h3>⏱️ How long is your webinar?</h3>
                    <p>This determines how we structure your content.</p>
                </div>
                <div class="wi-options">
                    <label class="wi-option-label">
                        <input type="radio" name="duration" value="30" required>
                        <span class="wi-option-box">30 Minutes</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="duration" value="45">
                        <span class="wi-option-box">45 Minutes</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="duration" value="60">
                        <span class="wi-option-box">60 Minutes</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="duration" value="90">
                        <span class="wi-option-box">90 Minutes</span>
                    </label>
                </div>
            </div>

            <!-- Step 2: Webinar Type -->
            <div class="question-container" id="wi-step-2" style="display: none;">
                <div class="wi-question">
                    <h3>🎤 What type of webinar?</h3>
                    <p>Choose the style that fits your needs.</p>
                </div>
                <div class="wi-options">
                    <label class="wi-option-label">
                        <input type="radio" name="webinar_type" value="educational" required>
                        <span class="wi-option-box">📚 Educational/Training</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="webinar_type" value="sales">
                        <span class="wi-option-box">💰 Sales/Product Launch</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="webinar_type" value="masterclass">
                        <span class="wi-option-box">👑 Masterclass</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="webinar_type" value="workshop">
                        <span class="wi-option-box">🛠️ Workshop/Interactive</span>
                    </label>
                </div>
            </div>

            <!-- Step 3: Special Focus -->
            <div class="question-container" id="wi-step-3" style="display: none;">
                <div class="wi-question">
                    <h3>✨ What skills to teach?</h3>
                    <p>Select up to 3 topics.</p>
                </div>
                <div class="wi-options wi-multi-select">
                    <label class="wi-option-label">
                        <input type="checkbox" name="skills" value="problem_solving">
                        <span class="wi-option-box">🔧 Problem Solving</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="checkbox" name="skills" value="mindset">
                        <span class="wi-option-box">🧠 Mindset/Motivation</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="checkbox" name="skills" value="practical">
                        <span class="wi-option-box">📋 Practical Implementation</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="checkbox" name="skills" value="networking">
                        <span class="wi-option-box">🤝 Networking</span>
                    </label>
                </div>
            </div>

            <!-- Step 4: Target Result -->
            <div class="question-container" id="wi-step-4" style="display: none;">
                <div class="wi-question">
                    <h3>🎁 What will participants take away?</h3>
                    <p>The concrete result for your participants.</p>
                </div>
                <textarea 
                    id="target_result" 
                    name="target_result" 
                    class="wi-form-textarea" 
                    placeholder="e.g. 'A clear 7-step action plan for more energy + downloadable checklist'"
                    rows="4"
                    required
                ></textarea>
            </div>

            <!-- Step 5: Call-to-Action -->
            <div class="question-container" id="wi-step-5" style="display: none;">
                <div class="wi-question">
                    <h3>🚀 What's your call-to-action?</h3>
                    <p>How will you monetize after the webinar?</p>
                </div>
                <div class="wi-options">
                    <label class="wi-option-label">
                        <input type="radio" name="cta" value="product_sale" required>
                        <span class="wi-option-box">🛍️ Sell Product</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="cta" value="course_enrollment">
                        <span class="wi-option-box">📚 Course Enrollment</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="cta" value="consultation">
                        <span class="wi-option-box">📞 1:1 Consultation</span>
                    </label>
                    <label class="wi-option-label">
                        <input type="radio" name="cta" value="email_list">
                        <span class="wi-option-box">📧 Build Email List</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="wi-wizard-controls">
            <button type="button" class="wi-btn wi-btn-secondary" id="wi-prev-btn" style="display: none;">
                ← Back
            </button>
            <button type="button" class="wi-btn wi-btn-primary" id="wi-next-btn">
                Next →
            </button>
        </div>

        <div id="wi-wizard-message" class="wi-message" style="display: none;"></div>
    </div>
</div>