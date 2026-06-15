<?php

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

class WI_Emails {


	/**
	 * The single instance of the class
	 *
	 * @var WI_Emails
	 */
	protected static $instance = null;


	/**
	 * Main WI_Emails Instance.
	 *
	 * Ensures only one instance of WI_Emails is loaded or can be loaded.
	 *
	 * @static
	 * @return WI_Emails Main instance
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function init_hooks() {
		add_action( 'admin_init', array( $this, 'webinarignition_preview_email' ) );
		add_action( 'webinarignition_email_header', array( $this, 'webinarignition_email_header' ) );
		add_action( 'webinarignition_email_footer', array( $this, 'webinarignition_email_footer' ), 20, 2 );
		add_filter( 'webinarignition_email_footer_text', array( $this, 'webinarignition_replace_email_template_placeholders' ), 10, 2 );
	}

	/**
	 * Constructor for the email class hooks in all emails that can be sent.
	 */
	public function __construct() {
		$this->init_hooks();
	}

	public function webinarignition_replace_email_template_placeholders( $text ) {
		$privacy_policy_link    = get_privacy_policy_url();
		$privacy_policy         = '<a href="' . $privacy_policy_link . '" target="_blank">' . __( 'Privacy Policy', 'webinar-ignition' ) . '</a>';
		$imprint_page           = wi_get_imprint_page();
		$imprint_page_url       = ! empty( $imprint_page ) ? get_permalink( $imprint_page->ID ) : '';
		$imprint_page_title     = ! empty( $imprint_page ) ? $imprint_page->post_title : __( 'Imprint', 'webinar-ignition' );
		$imprint_page_link      = '<a href="' . $imprint_page_url . '" target="_blank">' .  $imprint_page_title . '</a>';

		$domain = wp_parse_url( home_url(), PHP_URL_HOST );

		return str_replace(
			array(
				'{site_title}',
				'{year}',
				'{site_description}',
				'{privacy_policy}',
				'{imprint}',
			),
			array(
				get_bloginfo( 'name' ),
				gmdate( 'Y' ),
				get_bloginfo( 'description' ),
				$privacy_policy,
				$imprint_page_link,
			),
			$text
		);
	}

	public function webinarignition_email_header( $email_data ) {//phpcs:ignore
		include_once WEBINARIGNITION_PATH . 'templates/emails/email-header.php';
	}

	public function webinarignition_email_footer( $email_data ) {//phpcs:ignore
		$show_webinarignition_footer_logo = get_option( 'show_webinarignition_footer_logo' );

		include_once WEBINARIGNITION_PATH . 'templates/emails/email-footer.php';
	}

	/**
	 * Wraps a message in the mail template
	 *
	 * @param obj $email_data The email data object.
	 *
	 * @return string
	 */
	public function webinarignition_wrap_email_content( $email_data ) {
		$webinarignition_enable_header_img_max_width    = get_option( 'webinarignition_enable_header_img_max_width', 'yes' );
		$webinarignition_email_logo_max_width           = get_option( 'webinarignition_email_logo_max_width', 265 );
		$email_data->max_width_css                      = ! empty( $webinarignition_enable_header_img_max_width ) ? 'max-width:' . $webinarignition_email_logo_max_width . 'px;' : '';
		$show_webinarignition_footer_logo               = get_option( 'show_webinarignition_footer_logo' );

		// Buffer.
		ob_start();

		include_once WEBINARIGNITION_PATH . 'templates/emails/email-header.php';

		echo wp_kses_post( wpautop( wptexturize( $email_data->bodyContent ) ) );

		include_once WEBINARIGNITION_PATH . 'templates/emails/email-footer.php';

		// Get contents.
		$body_content = ob_get_clean();

		return $body_content;
	}


	/**
	 * Apply inline styles to dynamic content.
	 *
	 * @param mixed $content The content.
	 */
	public function webinarignition_style_inline( $content ) {
		ob_start();
		include WEBINARIGNITION_PATH . 'templates/emails/email-styles.php';
		$css = apply_filters( 'webinarignition_email_styles', ob_get_clean() );

		$emogrifier_class = 'Pelago\\Emogrifier';

		if ( class_exists( 'DOMDocument' ) && class_exists( $emogrifier_class ) ) {
			$emogrifier = new $emogrifier_class( $content, $css );

			$content    = $emogrifier->emogrify();

			$html_prune = \Pelago\Emogrifier\HtmlProcessor\HtmlPruner::fromHtml( $content );
			$html_prune->removeElementsWithDisplayNone();
			$content    = $html_prune->render();
		} else {
			$content = '<style type="text/css">' . $css . '</style>' . $content;
		}

		return $content;
	}

	public function webinarignition_build_email( $email_data ) {

		ob_start();
		$webinarignition_enable_header_img_max_width    = get_option( 'webinarignition_enable_header_img_max_width', 'yes' );
		$webinarignition_email_logo_max_width           = get_option( 'webinarignition_email_logo_max_width', 265 );
		$email_data->max_width_css                      = ! empty( $webinarignition_enable_header_img_max_width ) ? 'max-width:' . $webinarignition_email_logo_max_width . 'px;' : '';
		$show_webinarignition_footer_logo               = get_option( 'show_webinarignition_footer_logo' );

		include WEBINARIGNITION_PATH . 'templates/emails/email-header.php';

		echo wp_kses_post( wpautop( wptexturize( $email_data->bodyContent ) ) );

		include WEBINARIGNITION_PATH . 'templates/emails/email-footer.php';

		// Get contents.
		$content = ob_get_clean();

		ob_start();

		include WEBINARIGNITION_PATH . 'templates/emails/email-styles.php';
		$css = apply_filters( 'webinarignition_email_styles', ob_get_clean() );

		$emogrifier_class = 'Pelago\\Emogrifier';

		if ( class_exists( 'DOMDocument' ) && class_exists( $emogrifier_class ) ) {
			$emogrifier = new $emogrifier_class( $content, $css );
			$content    = $emogrifier->emogrify();
			$html_prune = \Pelago\Emogrifier\HtmlProcessor\HtmlPruner::fromHtml( $content );
			$html_prune->removeElementsWithDisplayNone();
			$content    = $html_prune->render();
		} else {
			$content = '<style type="text/css">' . $css . '</style>' . $content;
		}

		return $content;
	}

	
	public function webinarignition_preview_email() {
		if ( isset( $_GET['preview-webinarignition-template'] ) || isset( $_POST['preview-webinarignition-template'] ) ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				die( 'Security check' );
			}

			if ( ! ( isset( $_REQUEST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'preview-mail' ) ) ) {
				die( 'Security check' );
			}

			if ( ! function_exists( 'wi_email_template_preview_render' ) ) {
				include_once WEBINARIGNITION_PATH . 'inc/wi-email-template-preview.php';
			}

			$overrides = array();
			if ( isset( $_POST['preview-webinarignition-template'] ) ) {
				$overrides = wi_email_template_preview_collect_overrides( wp_unslash( $_POST ) );
			}

			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Admin-only HTML email preview.
			echo wi_email_template_preview_render( $overrides );
			exit;
		}
	}

}

return new WI_Emails();
