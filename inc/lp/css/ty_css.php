<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
?>
<style type="text/css">

	/*TOP AREA CSS STUFF*/
	.topArea{
		<?php if($webinar_data->lp_banner_bg_style == "hide" ){ echo "display: none;";} ?>
		background-color: <?php echo esc_attr( empty( $webinar_data->lp_banner_bg_color ) ? '#FFF' : $webinar_data->lp_banner_bg_color ); ?>;
		<?php
			if($webinar_data->lp_banner_bg_repeater != ""){
				echo "background-image: url(" . esc_url($webinar_data->lp_banner_bg_repeater) . ");";
			}
		?>
	}

	.mainWrapper{
		background-color: var(--wi-fse-surface-bg, #eceff1);
	}

	<?php
    $ty_CTA_BG = '#212121';
    if( isset($webinar_data->ty_cta_bg_color) && !empty($webinar_data->ty_cta_bg_color) ) {
        $ty_CTA_BG = $webinar_data->ty_cta_bg_color;
    }
    ?>
    .page-thankyou_cp .ctaArea{
        background-color: <?php echo esc_attr($ty_CTA_BG); ?> !important;
    }
    <?php if($ty_CTA_BG == 'transparent'): ?>
    .page-thankyou_cp .ctaArea {
        border:none;
    }
    .page-thankyou_cp .ctaArea.video {
        padding:0;
    }
    <?php endif; ?>

/* ── CP TY: grey bg + white card + 2-column layout + footer ── */
.bottomArea {
  text-align: center;
  padding: 16px 0;
  background: var(--wi-fse-surface-bg, #eceff1);
}
.bottomArea .wiContainer {
  max-width: 960px;
  width: 100%;
  margin: 0 auto;
  padding: 0 20px;
  box-sizing: border-box;
}

.cpWrapperWrapper {
  padding: 0 0 48px;
  background-color: var(--wi-fse-surface-bg, #eceff1);
}
.wiContainer, .wiContainer.container {
  max-width: 960px;
  width: 100%;
  margin: 0 auto;
  padding: 0 20px;
  box-sizing: border-box;
}
.cpWrapper {
  background: var(--wi-fse-card-bg, #fff);
  box-shadow: 0 4px 6px -1px rgba(15, 23, 42, 0.06), 0 12px 28px -8px rgba(15, 23, 42, 0.1);
  border: 1px solid rgba(15, 23, 42, 0.06);
  border-radius: 16px;
  overflow: hidden;
  /* Column: first row = two columns; share/gift below full width (not a third flex sibling) */
  display: flex;
  flex-direction: column;
  align-items: stretch;
  padding: 0;
}
.cpTyTwoCol {
  display: flex;
  flex-direction: row;
  flex-wrap: nowrap;
  align-items: stretch;
  width: 100%;
  min-width: 0;
}
.cpTyTwoCol .cpLeftSide {
  flex: 0 0 50%;
  max-width: 50%;
  min-width: 0;
  padding: clamp(20px, 3vw, 32px);
  box-sizing: border-box;
  border-right: 1px solid rgba(15, 23, 42, 0.08);
  width: auto !important;
  overflow: hidden;
}
.cpTyTwoCol .cpRightSide {
  flex: 0 0 50%;
  max-width: 50%;
  min-width: 0;
  padding: clamp(20px, 3vw, 32px);
  box-sizing: border-box;
  /* Override cp.css margin-left:4% which forces flex wrap past 100% width */
  margin-left: 0 !important;
  margin-top: 0 !important;
  width: auto !important;
}
@media (max-width: 768px) {
  .cpTyTwoCol {
    flex-wrap: wrap;
  }
  .cpTyTwoCol .cpLeftSide,
  .cpTyTwoCol .cpRightSide {
    flex: 0 0 100%;
    max-width: 100%;
    border-right: none;
  }
  .cpTyTwoCol .cpLeftSide { border-bottom: 1px solid rgba(15, 23, 42, 0.08); }
}

</style>