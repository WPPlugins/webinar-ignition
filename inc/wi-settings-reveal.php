<?php
/**
 * P121 P1 (#A1280) — the way back before anything is hidden.
 *
 * Text-only settings will be hidden from the Gutenberg dashboard in P2. This
 * file is the counterpart that has to exist FIRST: a per-user, self-expiring
 * switch that brings every hidden field back within seconds.
 *
 * Semantics mirror the QA bar (scripts/wi-qa-ui-hide.sh): a timestamp that
 * expires on its own, so nobody can leave the UI in a changed state forever.
 * The difference: this one is stored per USER, not per site — Tobias can
 * reveal the fields on a customer install without the customer seeing them.
 *
 * The control itself is never hidden. Without it there would be no way back.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_settings_reveal_meta_key' ) ) {
	/**
	 * User-meta key holding the expiry timestamp of an active reveal.
	 *
	 * @return string
	 */
	function wi_settings_reveal_meta_key() {
		return 'wi_settings_reveal_until';
	}
}

if ( ! function_exists( 'wi_settings_reveal_durations' ) ) {
	/**
	 * Selectable reveal durations (D04: 5 min default, 1 h, 24 h).
	 *
	 * @return array<string,int> Key => seconds.
	 */
	function wi_settings_reveal_durations() {
		return array(
			'5m'  => 300,
			'1h'  => 3600,
			'24h' => 86400,
		);
	}
}

if ( ! function_exists( 'wi_settings_reveal_seconds_left' ) ) {
	/**
	 * Seconds left on the current user's reveal, 0 when none is active.
	 *
	 * @param int $user_id Optional user ID, defaults to current user.
	 * @return int
	 */
	function wi_settings_reveal_seconds_left( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return 0;
		}
		$until = (int) get_user_meta( $user_id, wi_settings_reveal_meta_key(), true );
		if ( $until <= 0 ) {
			return 0;
		}
		$left = $until - time();

		return $left > 0 ? $left : 0;
	}
}

if ( ! function_exists( 'wi_settings_reveal_is_active' ) ) {
	/**
	 * Whether hidden settings are currently revealed for this user.
	 *
	 * @param int $user_id Optional user ID, defaults to current user.
	 * @return bool
	 */
	function wi_settings_reveal_is_active( $user_id = 0 ) {
		return wi_settings_reveal_seconds_left( $user_id ) > 0;
	}
}

if ( ! function_exists( 'wi_settings_reveal_activate' ) ) {
	/**
	 * Start a reveal for the given duration key.
	 *
	 * @param string $duration_key One of wi_settings_reveal_durations() keys.
	 * @param int    $user_id      Optional user ID, defaults to current user.
	 * @return int Expiry timestamp, 0 on failure.
	 */
	function wi_settings_reveal_activate( $duration_key, $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id <= 0 ) {
			return 0;
		}
		$durations = wi_settings_reveal_durations();
		$key       = is_string( $duration_key ) ? $duration_key : '';
		if ( ! isset( $durations[ $key ] ) ) {
			$key = '5m';
		}
		$until = time() + (int) $durations[ $key ];
		update_user_meta( $user_id, wi_settings_reveal_meta_key(), $until );

		return $until;
	}
}

if ( ! function_exists( 'wi_settings_reveal_clear' ) ) {
	/**
	 * End a reveal immediately.
	 *
	 * @param int $user_id Optional user ID, defaults to current user.
	 * @return void
	 */
	function wi_settings_reveal_clear( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		if ( $user_id > 0 ) {
			delete_user_meta( $user_id, wi_settings_reveal_meta_key() );
		}
	}
}

if ( ! function_exists( 'wi_settings_is_hidden' ) ) {
	/**
	 * The gate P2 uses around every text-only setting.
	 *
	 * True only when the campaign runs the Gutenberg engine AND the current
	 * user has no active reveal. HardCoded campaigns are never touched — those
	 * hosts have no AI prompt to write the texts with (plan: Scope / Out).
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return bool
	 */
	function wi_settings_is_hidden( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 ) {
			return false;
		}
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return false;
		}

		return ! wi_settings_reveal_is_active();
	}
}

/* --------------------------------------------------------------------- *
 * AJAX — start / end a reveal.
 * --------------------------------------------------------------------- */

if ( ! function_exists( 'wi_settings_reveal_ajax' ) ) {
	/**
	 * Handle the reveal toggle. Nonce + manage_options, nothing else needed:
	 * this only changes what one admin sees, never any campaign data.
	 *
	 * @return void
	 */
	function wi_settings_reveal_ajax() {
		check_ajax_referer( 'wi_settings_reveal', 'security' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'webinar-ignition' ) ), 403 );
		}

		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';

		if ( 'off' === $mode ) {
			wi_settings_reveal_clear();
			wp_send_json_success(
				array(
					'active'       => false,
					'seconds_left' => 0,
				)
			);
		}

		$until = wi_settings_reveal_activate( $mode );

		wp_send_json_success(
			array(
				'active'       => $until > 0,
				'seconds_left' => wi_settings_reveal_seconds_left(),
				'until'        => $until,
			)
		);
	}
	add_action( 'wp_ajax_wi_settings_reveal', 'wi_settings_reveal_ajax' );
}

/* --------------------------------------------------------------------- *
 * The control. One icon, never hidden.
 * --------------------------------------------------------------------- */

if ( ! function_exists( 'wi_settings_reveal_render_control' ) ) {
	/**
	 * Render the reveal control at the top of the campaign dashboard.
	 *
	 * @param int $campaign_id Campaign ID.
	 * @return void
	 */
	function wi_settings_reveal_render_control( $campaign_id ) {
		$campaign_id = (int) $campaign_id;
		if ( $campaign_id <= 0 || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// HardCoded campaigns hide nothing, so there is nothing to bring back.
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $campaign_id ) ) {
			return;
		}

		$active       = wi_settings_reveal_is_active();
		$seconds_left = wi_settings_reveal_seconds_left();
		$minutes_left = (int) ceil( $seconds_left / 60 );

		?>
		<div class="wi-settings-reveal<?php echo $active ? ' is-active' : ''; ?>"
			id="wi-settings-reveal"
			data-nonce="<?php echo esc_attr( wp_create_nonce( 'wi_settings_reveal' ) ); ?>"
			data-active="<?php echo $active ? '1' : '0'; ?>">

			<button type="button" class="wi-settings-reveal__toggle" aria-expanded="false"
				aria-controls="wi-settings-reveal-menu"
				title="<?php echo esc_attr( __( 'Many texts can be edited directly in the Gutenberg editor, your page builder, or the Loco Translate plugin.', 'webinar-ignition' ) ); ?>">
				<span class="dashicons dashicons-visibility" aria-hidden="true"></span>
				<span class="wi-settings-reveal__label">
					<?php
					if ( $active ) {
						printf(
							/* translators: %d: minutes remaining. */
							esc_html__( 'All settings shown, %d min left', 'webinar-ignition' ),
							(int) $minutes_left
						);
					} else {
						esc_html_e( 'Show all settings', 'webinar-ignition' );
					}
					?>
				</span>
				<span class="dashicons dashicons-info-outline wi-settings-reveal__info" aria-hidden="true"></span>
			</button>

			<div class="wi-settings-reveal__menu" id="wi-settings-reveal-menu" hidden>
				<p class="wi-settings-reveal__hint">
					<?php esc_html_e( 'These are text settings. Most texts can be edited in the Gutenberg editor, your page builder, or Loco Translate. Nothing here was deleted.', 'webinar-ignition' ); ?>
				</p>
				<div class="wi-settings-reveal__durations">
					<button type="button" class="button" data-wi-reveal="5m"><?php esc_html_e( '5 minutes', 'webinar-ignition' ); ?></button>
					<button type="button" class="button" data-wi-reveal="1h"><?php esc_html_e( '1 hour', 'webinar-ignition' ); ?></button>
					<button type="button" class="button" data-wi-reveal="24h"><?php esc_html_e( '24 hours', 'webinar-ignition' ); ?></button>
				</div>
				<button type="button" class="button-link wi-settings-reveal__off" data-wi-reveal="off"<?php echo $active ? '' : ' hidden'; ?>>
					<?php esc_html_e( 'Hide them again now', 'webinar-ignition' ); ?>
				</button>
			</div>
		</div>
		<?php
	}
}

if ( ! function_exists( 'wi_settings_reveal_admin_assets' ) ) {
	/**
	 * Inline styles + behaviour for the control.
	 *
	 * Kept inline on purpose: a handful of rules on one admin screen does not
	 * justify a new asset file on the dashboard start path
	 * (see wi-admin-editor-performance).
	 *
	 * @return void
	 */
	function wi_settings_reveal_admin_assets() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id   = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'webinarignition-dashboard' !== $page || $id <= 0 ) {
			return;
		}
		// Only where the control actually renders — HardCoded dashboards must
		// not carry dead CSS/JS on the start path (wi-admin-editor-performance).
		if ( ! function_exists( 'wi_is_gb' ) || ! wi_is_gb( $id ) ) {
			return;
		}

		$css = '.wi-settings-reveal{position:relative;display:inline-block;margin:0 0 12px}'
			. '.wi-settings-reveal__toggle{display:inline-flex;align-items:center;gap:6px;background:none;border:1px solid #c3c4c7;border-radius:4px;padding:4px 10px;cursor:pointer;color:#50575e;font-size:13px;line-height:1.8}'
			. '.wi-settings-reveal__toggle:hover{border-color:#2271b1;color:#2271b1}'
			. '.wi-settings-reveal.is-active .wi-settings-reveal__toggle{border-color:#2271b1;color:#2271b1;background:#f0f6fc}'
			. '.wi-settings-reveal__menu{position:absolute;z-index:100;top:calc(100% + 4px);left:0;width:max-content;min-width:280px;max-width:360px;background:#fff;border:1px solid #c3c4c7;border-radius:4px;box-shadow:0 2px 8px rgba(0,0,0,.12);padding:12px}'
			. '.wi-settings-reveal__durations{display:flex;flex-wrap:nowrap;gap:6px}'
			. '.wi-settings-reveal__durations .button{margin:0;white-space:nowrap}'
			. '.wi-settings-reveal__hint{margin:0 0 10px;color:#50575e;font-size:12px;line-height:1.5}'
			. '.wi-settings-reveal__off{display:block;margin-top:10px;color:#b32d2e}';

		wp_register_style( 'wi-settings-reveal', false, array(), WEBINARIGNITION_VERSION );
		wp_enqueue_style( 'wi-settings-reveal' );
		wp_add_inline_style( 'wi-settings-reveal', $css );

		$js = <<<'JS'
(function(){
	var root = document.getElementById('wi-settings-reveal');
	if (!root) { return; }
	var toggle = root.querySelector('.wi-settings-reveal__toggle');
	var menu = root.querySelector('.wi-settings-reveal__menu');
	if (!toggle || !menu) { return; }

	toggle.addEventListener('click', function(){
		var open = !menu.hasAttribute('hidden');
		if (open) { menu.setAttribute('hidden', ''); } else { menu.removeAttribute('hidden'); }
		toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
	});

	document.addEventListener('click', function(e){
		if (!root.contains(e.target)) {
			menu.setAttribute('hidden', '');
			toggle.setAttribute('aria-expanded', 'false');
		}
	});

	root.addEventListener('click', function(e){
		var btn = e.target.closest('[data-wi-reveal]');
		if (!btn) { return; }
		var mode = btn.getAttribute('data-wi-reveal');
		btn.disabled = true;
		var body = new URLSearchParams();
		body.append('action', 'wi_settings_reveal');
		body.append('security', root.getAttribute('data-nonce') || '');
		body.append('mode', mode);
		fetch(window.ajaxurl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
			body: body.toString()
		}).then(function(r){ return r.json(); }).then(function(){
			window.location.reload();
		}).catch(function(){
			btn.disabled = false;
		});
	});
})();
JS;

		wp_register_script( 'wi-settings-reveal', false, array(), WEBINARIGNITION_VERSION, true );
		wp_enqueue_script( 'wi-settings-reveal' );
		wp_add_inline_script( 'wi-settings-reveal', 'window.ajaxurl = window.ajaxurl || ' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ';', 'before' );
		wp_add_inline_script( 'wi-settings-reveal', $js );
	}
	add_action( 'admin_enqueue_scripts', 'wi_settings_reveal_admin_assets' );
}
