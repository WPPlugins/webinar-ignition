<?php
/**
 * HCR Sidebar — Q&A tab pre-rendered with legacy-compatible DOM structure.
 * webinarignition-cta-live-frontend.js needs:
 *   #webinarSidebar, #webinarTabs (li.wi-live-qa-sidebar), #webinarTabsContent, .wi-tab-content, .wi-tab-pane
 *
 * @var object $webinar_data
 * @var bool   $qa_prerender_hidden
 * @var int    $webinar_id
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$webinar_id      = isset( $webinar_data->id ) ? (int) $webinar_data->id : 0;
$qa_section_title = ! empty( $webinar_data->webinar_qa_section_title )
	? esc_html( (string) $webinar_data->webinar_qa_section_title )
	: esc_html__( 'Q&A', 'webinar-ignition' );

$qa_id = 'tab-wi-hcr-qa';

$li_class   = 'wi-nav-item nav-item wi-live-qa-sidebar active wi-hcr__tab-item wi-hcr__tab-item--qa'
	. ( $qa_prerender_hidden ? ' wi-qa-tab-hidden wi-hcr__tab-item--hidden' : '' );
$pane_class = 'wi-tab-pane wi-live-qa-pane active wi-hcr__pane wi-hcr__pane--qa'
	. ( $qa_prerender_hidden ? ' wi-qa-tab-hidden wi-hcr__pane--hidden' : '' );

$qa_html = function_exists( 'webinarignition_get_webinar_qa' )
	? webinarignition_get_webinar_qa( $webinar_data, false )
	: '';

$allowed = array_merge(
	wp_kses_allowed_html( 'post' ),
	array(
		'input' => array(
			'type' => true, 'id' => true, 'name' => true, 'class' => true,
			'value' => true, 'placeholder' => true, 'style' => true,
			'data-*' => true, 'aria-*' => true,
		),
	)
);
$qa_safe = wp_kses( do_shortcode( (string) $qa_html ), $allowed );
?>
<?php // #webinarTabs: legacy ID for CTA JS; .wi-hcr__tabs: our BEM class ?>
<ul class="wi-nav wi-nav-tabs wi-bg-light wi-px-1 wi-pt-1 wi-hcr__tabs" id="webinarTabs" role="tablist">
	<li class="<?php echo esc_attr( $li_class ); ?>" role="presentation">
		<a class="wi-nav-link nav-link active wi-hcr__tab-btn<?php echo $qa_prerender_hidden ? '' : ' wi-hcr__tab-btn--active'; ?>"
		   id="<?php echo esc_attr( $qa_id ); ?>-tab"
		   data-toggle="tab"
		   href="#<?php echo esc_attr( $qa_id ); ?>"
		   role="tab"
		   aria-controls="<?php echo esc_attr( $qa_id ); ?>"
		   aria-selected="<?php echo $qa_prerender_hidden ? 'false' : 'true'; ?>">
			<?php echo $qa_section_title; // phpcs:ignore -- already escaped ?>
		</a>
	</li>
	<?php // CTA JS prepends its CTA tabs here ?>
</ul>

<div id="webinarTabsContent" class="wi-hcr__panes">
	<div class="webinarTabsContent-inner">
		<div class="wi-tab-content">
			<div class="<?php echo esc_attr( $pane_class ); ?>" id="<?php echo esc_attr( $qa_id ); ?>" role="tabpanel">
				<?php echo $qa_safe; // phpcs:ignore -- sanitized above ?>
			</div>
			<?php // CTA JS prepends its CTA tab panes here ?>
		</div>
	</div>
</div>
