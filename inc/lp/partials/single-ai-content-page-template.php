<?php
/*
Template Name: Full-width page layout
Template Post Type: ai_content_page
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
show_admin_bar( false );
wp_head();
the_content();
?>
<script>
(function () {
	function wiCtaIframeContainForms() {
		var forms = document.querySelectorAll('form');
		for (var i = 0; i < forms.length; i++) {
			var target = (forms[i].getAttribute('target') || '').toLowerCase();
			if (!target || target === '_top' || target === '_parent' || target === '_blank') {
				forms[i].setAttribute('target', '_self');
			}
		}
	}
	function wiCtaIframeNotifyResize() {
		var frame = window.frameElement;
		if (!frame || !frame.id || frame.id.indexOf('wi-cta-') !== 0) {
			return;
		}
		try {
			if (window.parent && typeof window.parent.aiResizeIframe === 'function') {
				window.parent.aiResizeIframe(frame, 'false', '200');
			}
		} catch (e) {}
	}
	function wiCtaIframeWatchResize() {
		if (typeof MutationObserver === 'undefined' || !document.body) {
			return;
		}
		var timer = null;
		var observer = new MutationObserver(function () {
			if (timer) {
				clearTimeout(timer);
			}
			timer = setTimeout(wiCtaIframeNotifyResize, 150);
		});
		observer.observe(document.body, { childList: true, subtree: true, attributes: true, characterData: true });
		wiCtaIframeNotifyResize();
	}
	function wiCtaIframeInit() {
		wiCtaIframeContainForms();
		wiCtaIframeWatchResize();
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', wiCtaIframeInit);
	} else {
		wiCtaIframeInit();
	}
})();
</script>
<?php
wp_footer();
