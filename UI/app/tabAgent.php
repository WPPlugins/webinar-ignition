<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// tabAgent: the big AI agent embedded as a second editor tab (right after Overview).
// The agent page loads chromeless inside an iframe (wi_embed=1) and is seeded to THIS
// campaign (wi_start). The frame is lazy — data-src, filled by the loader below only
// when the tab actually becomes visible, so the heavy agent page never loads for a host
// who stays on Overview.
$wi_tab_agent_id    = (int) ( ! empty( $webinar_data->id ) ? $webinar_data->id : (int) $ID );
$wi_agent_embed_src = admin_url( 'admin.php?page=webinarignition_agent&wi_start=' . $wi_tab_agent_id . '&wi_embed=1' );
$wi_agent_full_url  = admin_url( 'admin.php?page=webinarignition_agent' );
?>

<div class="tabber wi-tab-agent" id="tabAgent" style="display: none;">

	<style id="wi-tab-agent-css">
		.wi-tab-agent .wi-tab-agent-head{display:flex;flex-wrap:wrap;align-items:center;gap:6px 16px;margin:0;padding:14px 18px;background:#fff;border:1px solid #dcdcde;border-bottom:0;}
		.wi-tab-agent .wi-tab-agent-title{margin:0;font-size:15px;font-weight:600;color:#1d2327;line-height:1.3;}
		.wi-tab-agent .wi-tab-agent-note{margin:0;font-size:12px;color:#50575e;line-height:1.4;}
		.wi-tab-agent .wi-tab-agent-full{margin-left:auto;font-size:12px;white-space:nowrap;}
		.wi-tab-agent .wi-agent-embed-wrap{position:relative;background:#fff;border:1px solid #dcdcde;}
		.wi-tab-agent .wi-agent-embed-frame{display:block;width:100%;height:calc(100dvh - 320px);min-height:640px;border:0;}
		.wi-tab-agent .wi-agent-embed-placeholder{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#787c82;font-size:13px;pointer-events:none;}
		.wi-tab-agent .wi-agent-embed-placeholder[hidden]{display:none;}
	</style>

	<div class="wi-tab-agent-head">
		<p class="wi-tab-agent-title"><?php /* translators: Name of the built-in AI helper (the WebinarIgnition agent). */ esc_html_e( 'AI Assistant', 'webinar-ignition' ); ?></p>
		<p class="wi-tab-agent-note"><?php esc_html_e( 'Ask the assistant to change this webinar — it already knows this campaign.', 'webinar-ignition' ); ?></p>
		<p class="wi-tab-agent-full">
			<a href="<?php echo esc_url( $wi_agent_full_url ); ?>" target="_blank" rel="noopener">
				<?php esc_html_e( 'Open full assistant view in new tab', 'webinar-ignition' ); ?>
			</a>
		</p>
	</div>

	<div class="wi-agent-embed-wrap">
		<iframe
			id="wi-agent-embed-frame"
			class="wi-agent-embed-frame"
			title="<?php esc_attr_e( 'AI Assistant for this webinar', 'webinar-ignition' ); ?>"
			data-src="<?php echo esc_url( $wi_agent_embed_src ); ?>"
			loading="lazy"></iframe>
		<div id="wi-agent-embed-placeholder" class="wi-agent-embed-placeholder"><?php esc_html_e( 'Loading AI Assistant…', 'webinar-ignition' ); ?></div>
	</div>

	<script>
	(function () {
		// Lazy-load the embedded agent page the first time this tab becomes visible.
		// Visibility changes through tab clicks, wi_tab=tabAgent deep links AND the
		// "last opened tab" restore — a short poll covers all three, an attribute
		// observer on the panel covers a click that happens after the poll gave up.
		// Nothing here touches the form or wiActiveTab/wiEarlyShowTab/wi_showTab.
		if (window.wiTabAgentEmbedStarted) {
			return;
		}
		window.wiTabAgentEmbedStarted = true;

		function wiTabAgentPanelVisible() {
			var panel = document.getElementById('tabAgent');
			if (!panel) {
				return false;
			}
			if (window.getComputedStyle(panel).display !== 'none') {
				return true;
			}
			var active = document.querySelector('.editNav .editItem.editSelected');
			if (active && active.getAttribute('tab') === 'tabAgent') {
				return true;
			}
			try {
				var params = new URLSearchParams(window.location.search);
				if (params.get('wi_tab') === 'tabAgent') {
					return true;
				}
			} catch (wiTabAgentUrlErr) { /* ignore */ }
			return false;
		}

		function wiTabAgentStartEmbed() {
			var frame = document.getElementById('wi-agent-embed-frame');
			var placeholder = document.getElementById('wi-agent-embed-placeholder');
			if (frame && frame.dataset && frame.dataset.src) {
				frame.src = frame.dataset.src;
				frame.removeAttribute('data-src');
				if (placeholder) {
					placeholder.setAttribute('hidden', '');
				}
			}
		}

		var wiTabAgentPoll = 0;
		var wiTabAgentTries = 0;
		wiTabAgentPoll = window.setInterval(function () {
			if (wiTabAgentPanelVisible()) {
				wiTabAgentStartEmbed();
				window.clearInterval(wiTabAgentPoll);
				return;
			}
			if (++wiTabAgentTries >= 120) { // 120 * 250 ms = 30 s max.
				window.clearInterval(wiTabAgentPoll);
				wiTabAgentWatchLate();
			}
		}, 250);

		function wiTabAgentWatchLate() {
			var panel = document.getElementById('tabAgent');
			if (!panel || typeof MutationObserver === 'undefined') {
				return;
			}
			var wiTabAgentObs = new MutationObserver(function () {
				if (wiTabAgentPanelVisible()) {
					wiTabAgentStartEmbed();
					wiTabAgentObs.disconnect();
				}
			});
			wiTabAgentObs.observe(panel, { attributes: true, attributeFilter: ['style'], childList: false, subtree: false });
		}
	})();
	</script>

</div>
