<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Empty template: WebinarIgnition already printed the full document in webinarignition_template_cb
 * / standalone LP. WordPress must still `include` a file when later `template_include` filters
 * would otherwise resurrect the theme after `null`.
 *
 * @package WebinarIgnition
 */
