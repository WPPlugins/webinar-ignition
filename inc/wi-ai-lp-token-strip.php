<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Frontend safety net: strip LP placeholder tokens from rendered content.
 *
 * This filter must run on EVERY anonymous participant page (registration / thank-you),
 * so it lives OUTSIDE the lazy-loaded AI/agent stack. The generator
 * (inc/wi-ai-genrator/wi-ai-generator.php) carries the same function behind a
 * `function_exists` guard; loading this shim first makes that copy a no-op.
 *
 * Protects already-created AI-generated registration pages whose post_content
 * still contains literal tokens like {HERO_HEADLINE}, {ABOUT_DESCRIPTION},
 * {TESTIMONIAL_TEXT}, etc. because the AI response didn't cover those fields.
 *
 * Only LP (landing-page) tokens are stripped. Runtime tokens used by the
 * webinar room / emails (e.g. {FIRSTNAME}, {TITLE}, {DATE}, {HOST}, {LINK},
 * {YEAR}, {FULLNAME}, {EMAIL}, {ATTENDEE}, {ANSWER}, {QUESTION},
 * {SUPPORTNAME}, {AFFILIATE}) are left intact.
 */
if ( ! function_exists( 'wi_ai_strip_lp_tokens_from_content' ) ) {
	function wi_ai_strip_lp_tokens_from_content( $content ) {
		if ( ! is_string( $content ) || $content === '' ) {
			return $content;
		}
		// Quick bailout: avoid array replace on content without any curly-brace token.
		if ( strpos( $content, '{' ) === false ) {
			return $content;
		}
		static $lp_tokens = array(
			'{HERO_HEADLINE}', '{HERO_SUBHEADLINE}',
			'{ABOUT_TITLE}', '{ABOUT_DESCRIPTION}',
			'{KEY_LEARNINGS_LABEL}', '{KEY_LEARNING_1}', '{KEY_LEARNING_2}', '{KEY_LEARNING_3}',
			'{INSTRUCTOR_LABEL}', '{INSTRUCTOR_NAME}', '{INSTRUCTOR_TITLE}', '{INSTRUCTOR_BIO}',
			'{INSTRUCTOR_ACHIEVEMENT_1_LABEL}', '{INSTRUCTOR_ACHIEVEMENT_1_VALUE}', '{INSTRUCTOR_ACHIEVEMENT_2_VALUE}',
			'{WEBINAR_INCLUDES_LABEL}', '{WEBINAR_INCLUDE_1}', '{WEBINAR_INCLUDE_2}', '{WEBINAR_INCLUDE_3}', '{WEBINAR_INCLUDE_4}',
			'{CTA_BUTTON_TEXT}',
			'{FAQ_SECTION_TITLE}', '{FAQ_SECTION_DESCRIPTION}',
			'{FAQ_QUESTION_1}', '{FAQ_QUESTION_2}', '{FAQ_QUESTION_3}', '{FAQ_QUESTION_4}',
			'{FAQ_ANSWER_1}', '{FAQ_ANSWER_2}', '{FAQ_ANSWER_3}', '{FAQ_ANSWER_4}',
			'{TESTIMONIALS_SECTION_TITLE}', '{TESTIMONIALS_SECTION_DESCRIPTION}',
			'{TESTIMONIAL_TEXT}', '{TESTIMONIAL_AUTHOR}',
			'{FEATURES_SECTION_TITLE}', '{FEATURES_SECTION_DESCRIPTION}',
			'{FEATURE_1}', '{FEATURE_2}', '{FEATURE_3}', '{FEATURE_4}', '{FEATURE_5}', '{FEATURE_6}',
			'{FINAL_CTA_HEADLINE}', '{FINAL_CTA_DESCRIPTION}', '{FINAL_CTA_BUTTON_TEXT}',
			'{IMAGE_CONTENT}', '{IMAGE_INSTRUCTOR_SECTION}', '{IMAGE_INSTRUCTOR_PROFILE}', '{IMAGE_INSTRUCTOR_BIO}',
			'{IMAGE_PROFILE_1}', '{IMAGE_PROFILE_2}',
			// Last line of defence for the registration privacy paragraph. Every write path
			// resolves this token; should one ever be forgotten, a participant sees an empty
			// spot under the opt-in button instead of a raw marker.
			'{PRIVACY_NOTE}',
		);
		return str_replace( $lp_tokens, '', $content );
	}

	add_filter( 'the_content', 'wi_ai_strip_lp_tokens_from_content', 9999 );
	add_filter( 'the_excerpt', 'wi_ai_strip_lp_tokens_from_content', 9999 );
}
