<?php
/**
 * Multilingual embedded live video (iframe) streams — switch without third-party player SDK integration.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Minimum streams with embed code before the live switcher is enabled. */
if ( ! defined( 'WI_EMBED_LANGUAGE_STREAM_MIN' ) ) {
	define( 'WI_EMBED_LANGUAGE_STREAM_MIN', 2 );
}

/**
 * Permissions Policy allow list for third-party live iframe (viewers — avoid OS/app-share prompts).
 *
 * @return string
 */
function wi_embed_iframe_allow_permissions() {
	return (string) apply_filters( 'wi_embed_iframe_allow_permissions', 'autoplay; encrypted-media; fullscreen' );
}

/**
 * Max language streams on save/render. 0 = unlimited (filter wi_embed_language_stream_max).
 *
 * @return int
 */
function wi_embed_language_stream_max() {
	$max = (int) apply_filters( 'wi_embed_language_stream_max', 0 );
	return $max > 0 ? $max : 0;
}

function wi_embed_language_streams_enabled( $webinar_data ) {
	return is_object( $webinar_data )
		&& ! empty( $webinar_data->wi_embed_multilingual_enabled )
		&& 'yes' === (string) $webinar_data->wi_embed_multilingual_enabled;
}

function wi_embed_extract_iframe_src( $html ) {
	$html = (string) $html;
	if ( preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $html, $matches ) ) {
		return esc_url_raw( $matches[1] );
	}
	return '';
}

function wi_embed_prepare_iframe_markup( $embed_code, $iframe_src ) {
	$iframe_src = esc_url( $iframe_src );
	if ( '' === $iframe_src ) {
		return '';
	}

	$embed_code = trim( (string) $embed_code );
	if ( function_exists( 'wi_sanitize_live_video_embed_code' ) ) {
		$embed_code = wi_sanitize_live_video_embed_code( $embed_code );
	} else {
		$embed_code = wp_kses_post( $embed_code );
	}

	$allow = wi_embed_iframe_allow_permissions();

	if ( '' !== $embed_code && false !== stripos( $embed_code, '<iframe' ) ) {
		$embed_code = preg_replace( '/\swidth\s*=\s*["\'][^"\']*["\']/i', '', $embed_code );
		$embed_code = preg_replace( '/\sheight\s*=\s*["\'][^"\']*["\']/i', '', $embed_code );
		$embed_code = preg_replace( '/\sallow\s*=\s*["\'][^"\']*["\']/i', '', $embed_code );
		if ( preg_match( '/<iframe\b/i', $embed_code ) ) {
			return preg_replace(
				'/<iframe\b/i',
				'<iframe id="wi-embed-lang-iframe" width="100%" height="100%" allow="' . esc_attr( $allow ) . '"',
				$embed_code,
				1
			);
		}
	}

	$title = esc_attr__( 'Live video', 'webinar-ignition' );
	return '<iframe id="wi-embed-lang-iframe" src="' . esc_url( $iframe_src ) . '" width="100%" height="100%" allow="' . esc_attr( $allow ) . '" referrerpolicy="strict-origin-when-cross-origin" title="' . $title . '"></iframe>';
}

function wi_get_embed_language_streams( $webinar_data ) {
	if ( ! wi_embed_language_streams_enabled( $webinar_data ) ) {
		return array();
	}

	$raw = isset( $webinar_data->wi_embed_language_streams ) && is_array( $webinar_data->wi_embed_language_streams )
		? $webinar_data->wi_embed_language_streams
		: array();

	$streams = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$embed = isset( $row['embed_code'] ) ? trim( (string) $row['embed_code'] ) : '';
		$src   = isset( $row['iframe_src'] ) ? esc_url_raw( (string) $row['iframe_src'] ) : '';
		if ( '' === $src ) {
			$src = wi_embed_extract_iframe_src( $embed );
		}
		if ( '' === $src ) {
			continue;
		}
		$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
		if ( '' === $label ) {
			$label = esc_html__( 'Stream', 'webinar-ignition' );
		}
		$streams[] = array(
			'label'         => $label,
			'language_code' => isset( $row['language_code'] ) ? sanitize_key( (string) $row['language_code'] ) : '',
			'embed_code'    => $embed,
			'iframe_src'    => $src,
			'is_default'    => ! empty( $row['is_default'] ),
		);
	}

	if ( empty( $streams ) ) {
		return array();
	}

	if ( ! array_filter( wp_list_pluck( $streams, 'is_default' ) ) ) {
		$streams[0]['is_default'] = true;
	}

	return $streams;
}

function wi_parse_embed_language_streams_from_post( $post_input ) {
	$enabled = isset( $post_input['wi_embed_multilingual_enabled'] )
		&& 'yes' === sanitize_text_field( wp_unslash( $post_input['wi_embed_multilingual_enabled'] ) );

	$default_index = isset( $post_input['wi_embed_language_default'] ) ? absint( $post_input['wi_embed_language_default'] ) : 0;
	$streams       = array();
	$posted        = ( isset( $post_input['wi_embed_language_streams'] ) && is_array( $post_input['wi_embed_language_streams'] ) )
		? $post_input['wi_embed_language_streams']
		: array();

	$wi_embed_max_streams = wi_embed_language_stream_max();
	$wi_embed_posted_rows = $posted;
	if ( $wi_embed_max_streams > 0 ) {
		$wi_embed_posted_rows = array_slice( $posted, 0, $wi_embed_max_streams, true );
	}
	$default_form_index = absint( $default_index );
	$default_seq        = 0;
	$seq                = 0;
	foreach ( $wi_embed_posted_rows as $form_index => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$embed = isset( $row['embed_code'] ) ? trim( (string) wp_unslash( $row['embed_code'] ) ) : '';
		$src   = wi_embed_extract_iframe_src( $embed );
		if ( '' === $embed && '' === $src ) {
			continue;
		}
		if ( (int) $form_index === $default_form_index ) {
			$default_seq = $seq;
		}
		$streams[] = array(
			'label'         => isset( $row['label'] ) ? sanitize_text_field( wp_unslash( $row['label'] ) ) : '',
			'language_code' => isset( $row['language_code'] ) ? sanitize_key( wp_unslash( $row['language_code'] ) ) : '',
			'embed_code'    => function_exists( 'wi_sanitize_live_video_embed_code' ) ? wi_sanitize_live_video_embed_code( $embed ) : wp_kses_post( $embed ),
			'iframe_src'    => $src,
			'is_default'    => false,
		);
		++$seq;
	}

	if ( ! empty( $streams ) ) {
		foreach ( $streams as $i => &$wi_embed_stream_row ) {
			$wi_embed_stream_row['is_default'] = ( (int) $i === (int) $default_seq );
		}
		unset( $wi_embed_stream_row );
		if ( ! array_filter( wp_list_pluck( $streams, 'is_default' ) ) ) {
			$streams[0]['is_default'] = true;
		}
	}
	$streams = array_values( $streams );

	$wi_embed_min = defined( 'WI_EMBED_LANGUAGE_STREAM_MIN' ) ? (int) WI_EMBED_LANGUAGE_STREAM_MIN : 2;

	return array(
		'enabled' => $enabled && count( $streams ) >= $wi_embed_min,
		// Keep filled streams even when the live switcher checkbox is off.
		'streams' => $streams,
	);
}

function wi_render_embed_language_live_video( $webinar_data ) {
	$streams = wi_get_embed_language_streams( $webinar_data );
	$wi_embed_min = defined( 'WI_EMBED_LANGUAGE_STREAM_MIN' ) ? (int) WI_EMBED_LANGUAGE_STREAM_MIN : 2;
	if ( count( $streams ) < $wi_embed_min ) {
		return false;
	}

	$default = $streams[0];
	foreach ( $streams as $stream ) {
		if ( ! empty( $stream['is_default'] ) ) {
			$default = $stream;
			break;
		}
	}

	$iframe_html = wi_embed_prepare_iframe_markup( $default['embed_code'], $default['iframe_src'] );
	if ( '' === $iframe_html ) {
		return false;
	}

	$config       = array();
	$default_index = 0;
	foreach ( $streams as $index => $stream ) {
		if ( ! empty( $stream['is_default'] ) ) {
			$default_index = (int) $index;
		}
		$config[] = array(
			'index' => $index,
			'label' => $stream['label'],
			'src'   => $stream['iframe_src'],
		);
	}

	$config_json = wp_json_encode(
		array(
			'streams'      => $config,
			'defaultSrc'   => $default['iframe_src'],
			'defaultIndex' => $default_index,
			'iframeAllow'  => wi_embed_iframe_allow_permissions(),
			'webinarId'    => isset( $webinar_data->id ) ? (int) $webinar_data->id : 0,
		)
	);

	// Enqueue outside video HTML buffer — inline scripts inside #vidBox get HTML-escaped on this stack.
	wi_embed_language_streams_enqueue_scripts( $config_json );

	echo '<div class="wi-embed-lang-wrap wi-embed-lang-has-overlay">';
	echo '<div class="wi-embed-lang-player">';
	echo $iframe_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	$wi_embed_switch_class = 'wi-embed-lang-switch';
	if ( count( $streams ) >= 5 ) {
		$wi_embed_switch_class .= ' wi-embed-lang-switch--many';
	}
	echo '<div class="' . esc_attr( $wi_embed_switch_class ) . '" role="group" aria-label="' . esc_attr__( 'Choose stream language', 'webinar-ignition' ) . '">';
	foreach ( $streams as $index => $stream ) {
		$active = ! empty( $stream['is_default'] );
		echo '<button type="button" class="wiButton wi-embed-lang-btn' . ( $active ? ' is-active' : '' ) . '" data-wi-embed-lang-index="' . esc_attr( (string) $index ) . '" data-wi-embed-lang-src="' . esc_attr( $stream['iframe_src'] ) . '" aria-pressed="' . ( $active ? 'true' : 'false' ) . '">';
		echo esc_html( $stream['label'] );
		echo '</button>';
	}
	echo '</div>';
	echo '</div>';
	echo '</div>';

	return true;
}

/**
 * Enqueue WI_EMBED_LANG config + click handler once (footer via WP script API).
 *
 * @param string $config_json JSON for window.WI_EMBED_LANG.
 * @return void
 */
function wi_embed_language_streams_enqueue_scripts( $config_json ) {
	static $wi_embed_lang_scripts_queued = false;
	if ( $wi_embed_lang_scripts_queued ) {
		return;
	}
	$wi_embed_lang_scripts_queued = true;

	// #A1213: Persist language choice in localStorage (same pattern as 100ms #A1077).
	$js = 'window.WI_EMBED_LANG=' . $config_json . ';'
		. '(function(){var cfg=window.WI_EMBED_LANG||{};var streams=Array.isArray(cfg.streams)?cfg.streams:[];'
		. 'if(!(streams.length>=2)){return;}if(window.__wiEmbedLangInit){return;}window.__wiEmbedLangInit=true;'
		. 'function storageKey(){return "wi_embed_lang_"+(cfg.webinarId||"0");}'
		. 'function persistSelection(index){try{var s=streams[index];if(!s){return;}localStorage.setItem(storageKey(),JSON.stringify({label:s.label||"",src:s.src||"",index:index}));}catch(e){}}'
		. 'function restoreIndex(){try{var raw=localStorage.getItem(storageKey());if(!raw){return -1;}var data=JSON.parse(raw);if(!data){return -1;}var i;for(i=0;i<streams.length;i++){if(data.src&&streams[i]&&streams[i].src===data.src){return i;}}for(i=0;i<streams.length;i++){if(data.label&&streams[i]&&streams[i].label===data.label){return i;}}if(typeof data.index==="number"&&data.index>=0&&data.index<streams.length){return data.index;}}catch(e){}return -1;}'
		. 'var activeIndex=typeof cfg.defaultIndex==="number"?cfg.defaultIndex:0;'
		. 'if(!(activeIndex>=0)||!(activeIndex<streams.length)){activeIndex=0;}'
		. 'var restored=restoreIndex();if(restored>=0){activeIndex=restored;}'
		. 'function setActiveIndex(idx){activeIndex=idx;document.querySelectorAll(".wi-embed-lang-switch [data-wi-embed-lang-index]").forEach(function(btn){var i=parseInt(btn.getAttribute("data-wi-embed-lang-index"),10);var on=i===activeIndex;btn.classList.toggle("is-active",on);btn.setAttribute("aria-pressed",on?"true":"false");});}'
		. 'function resolveSrc(idx,btn){if(btn){var ds=btn.getAttribute("data-wi-embed-lang-src");if(ds){return ds;}}var stream=streams[idx];return stream&&stream.src?stream.src:"";}'
		. 'function applyIframeSrc(src){if(!src){return;}var current=document.getElementById("wi-embed-lang-iframe");if(!current||!current.parentNode){return;}if(current.src===src){return;}var next=document.createElement("iframe");next.id="wi-embed-lang-iframe";next.width="100%";next.height="100%";next.setAttribute("src",src);next.setAttribute("allow",cfg.iframeAllow||"autoplay; encrypted-media; fullscreen");next.setAttribute("referrerpolicy","strict-origin-when-cross-origin");next.setAttribute("title",current.getAttribute("title")||"Live video");current.parentNode.replaceChild(next,current);}'
		. 'function switchToIndex(idx,btn){var src=resolveSrc(idx,btn);if(!src){return;}applyIframeSrc(src);setActiveIndex(idx);persistSelection(idx);if(typeof window.setVideoRatio==="function"){window.setVideoRatio();}}'
		. 'setActiveIndex(activeIndex);'
		. 'var initSrc=resolveSrc(activeIndex,null);if(initSrc){applyIframeSrc(initSrc);}'
		. 'document.addEventListener("click",function(ev){var btn=ev.target&&ev.target.closest?ev.target.closest("[data-wi-embed-lang-index]"):null;if(!btn){return;}var root=document.querySelector(".wi-embed-lang-switch");if(!root||!root.contains(btn)){return;}ev.preventDefault();var index=parseInt(btn.getAttribute("data-wi-embed-lang-index"),10);if(isNaN(index)){return;}switchToIndex(index,btn);});'
		// #A1219: idle-fade CSS pauses on :hover/:focus-within; touch briefly forces full opacity then lets it fade again.
		. 'document.addEventListener("touchstart",function(ev){var sw=ev.target&&ev.target.closest?ev.target.closest(".wi-embed-lang-switch"):null;if(!sw){return;}sw.classList.add("wi-lang-switch-touch-active");clearTimeout(sw.__wiLangFadeTimer);sw.__wiLangFadeTimer=setTimeout(function(){sw.classList.remove("wi-lang-switch-touch-active");},3000);},{passive:true});'
		. '})();';

	$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : null;

	if ( did_action( 'wp_print_footer_scripts' ) || did_action( 'wp_footer' ) ) {
		// Too late for enqueue; print on shutdown so we are outside the video HTML buffer.
		add_action(
			'shutdown',
			static function () use ( $js ) {
				echo '<script id="wi-embed-lang-init">' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			},
			0
		);
		return;
	}

	wp_register_script( 'wi-embed-lang', false, array(), $ver, true );
	wp_enqueue_script( 'wi-embed-lang' );
	wp_add_inline_script( 'wi-embed-lang', $js );
}

/**
 * Return multilingual embed markup or empty string.
 *
 * @param object $webinar_data Webinar settings object.
 * @return string
 */
function wi_get_embed_language_live_video_html( $webinar_data ) {
	ob_start();
	$ok = wi_render_embed_language_live_video( $webinar_data );
	$html = ob_get_clean();
	return $ok ? $html : '';
}
