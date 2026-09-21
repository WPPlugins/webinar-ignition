/* WebinarIgnition — Live-room auto-close: admin-presence heartbeat.
 *
 * B2 R2 (Pruefer-Blocker fix): the auto-close cron (inc/wi-auto-close-room.php) runs on
 * every install and must never close a live room while an admin/host is still in it. This
 * tiny, prompter-independent beat stamps REST /wi/v1/admin-presence on page open and then
 * every 60 seconds while the surface stays open. It is enqueued only by
 * wi_admin_presence_maybe_enqueue() on the live console and the admin room preview, and
 * localized (window.WI_ADMIN_PRESENCE) only for logged-in users with live-console access.
 * Everyone else gets no data object and this script is a no-op. The staging-only
 * interactive prompter (wi-interactive-console.js) has its own beat and is untouched.
 */
(function () {
	'use strict';

	var cfg = window.WI_ADMIN_PRESENCE;
	if (!cfg || !cfg.url || !cfg.webinar_id) {
		return;
	}

	var body = new URLSearchParams();
	body.append('webinar_id', cfg.webinar_id);
	body.append('_wpnonce', cfg.nonce || '');

	function beat() {
		fetch(cfg.url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).catch(function () {});
	}

	// Stamp on open, then every minute while the console / room preview is open.
	beat();
	setInterval(beat, 60000);
})();
