(function ($) {
	'use strict';

	function collectWebinarIds($container) {
		var ids = [];
		$container.find('[data-webinar-id]').each(function () {
			var id = parseInt($(this).attr('data-webinar-id'), 10);
			if (id > 0 && ids.indexOf(id) === -1) {
				ids.push(id);
			}
		});
		return ids;
	}

	function applyGridStatus($container, payload) {
		if (!payload || !payload.webinars) {
			return;
		}
		var labels = (window.WI_PARTICIPANT_GRID && WI_PARTICIPANT_GRID.labels) || {};
		var registeredLabel = labels.registered || "You're Registered!";
		var registerLabel = labels.register || 'Register';

		$.each(payload.webinars, function (webinarId, row) {
			var $btn = $container.find('.wi_grid_cta_btn[data-webinar-id="' + webinarId + '"]');
			if (!$btn.length) {
				return;
			}
			if (row.registered && row.join_url) {
				$btn.attr('href', row.join_url);
				$btn.text(registeredLabel);
				$btn.addClass('wi_grid_cta_btn--registered');
				$btn.attr('data-registered', '1');
				$btn.removeAttr('target');
			} else if (row.register_url) {
				$btn.attr('href', row.register_url);
				$btn.text(registerLabel);
				$btn.removeClass('wi_grid_cta_btn--registered');
				$btn.removeAttr('data-registered');
			}
		});
	}

	function refreshContainer($container) {
		if (!window.WI_PARTICIPANT_GRID || !WI_PARTICIPANT_GRID.ajaxUrl) {
			return;
		}
		var ids = collectWebinarIds($container);
		if (!ids.length) {
			return;
		}
		$.post(WI_PARTICIPANT_GRID.ajaxUrl, {
			action: 'webinarignition_participant_grid_status',
			security: WI_PARTICIPANT_GRID.security,
			webinar_ids: ids
		}).done(function (resp) {
			if (resp && resp.success && resp.data) {
				applyGridStatus($container, resp.data);
			}
		});
	}

	function initBridge() {
		$('.wi_grid_container').each(function () {
			var $container = $(this);
			setTimeout(function () {
				refreshContainer($container);
			}, 5000);
		});
	}

	$(document).ready(initBridge);
})(jQuery);
