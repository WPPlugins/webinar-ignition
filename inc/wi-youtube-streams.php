<?php
/**
 * Multilingual YouTube live video streams — swap the YouTube player between rooms/languages.
 *
 * P118 Option B: parallel to (and independent of) the embedded iframe language streams
 * in wi-embed-language-streams.php. Each row is a room (label) + YouTube URL. When two or
 * more rows are present and the switcher is enabled, participants can swap the live YouTube
 * player without a page reload; the choice persists in localStorage (wi_yt_lang_{webinarId}).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Minimum YouTube streams before the live room switcher is enabled. */
if ( ! defined( 'WI_YOUTUBE_STREAM_MIN' ) ) {
	define( 'WI_YOUTUBE_STREAM_MIN', 2 );
}

/**
 * Max YouTube streams on save/render. 0 = unlimited (filter wi_youtube_stream_max).
 *
 * @return int
 */
function wi_youtube_stream_max() {
	$max = (int) apply_filters( 'wi_youtube_stream_max', 0 );
	return $max > 0 ? $max : 0;
}

/**
 * Whether the YouTube room switcher is enabled for this webinar.
 *
 * @param object $webinar_data Webinar settings object.
 * @return bool
 */
function wi_youtube_streams_enabled( $webinar_data ) {
	return is_object( $webinar_data )
		&& ! empty( $webinar_data->wi_youtube_multilingual_enabled )
		&& 'yes' === (string) $webinar_data->wi_youtube_multilingual_enabled;
}

/**
 * Extract a YouTube video id from a watch/short/embed URL (mirrors the live render parser).
 *
 * @param string $url YouTube URL.
 * @return string Video id or empty string.
 */
function wi_youtube_extract_video_id( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	// A playlist embed (embed/videoseries?list=...) is not a single video — no playable id.
	if ( false !== stripos( $url, 'videoseries' ) ) {
		return '';
	}
	if ( false !== strpos( $url, 'youtube.com/watch?v=' ) ) {
		$video_id = substr( $url, strpos( $url, 'v=' ) + 2 );
		$video_id = explode( '&', $video_id )[0];
	} elseif ( false !== strpos( $url, 'youtu.be/' ) ) {
		$video_id = substr( $url, strpos( $url, 'youtu.be/' ) + 9 );
		$video_id = explode( '?', $video_id )[0];
	} elseif ( false !== strpos( $url, 'youtube.com/live/' ) ) {
		$video_id = substr( $url, strpos( $url, 'live/' ) + 5 );
		$video_id = explode( '?', $video_id )[0];
	} elseif ( false !== strpos( $url, 'youtube.com/embed/' ) ) {
		$video_id = substr( $url, strpos( $url, 'embed/' ) + 6 );
		$video_id = explode( '?', $video_id )[0];
	} else {
		$video_id = '';
	}
	$video_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $video_id );
	return (string) $video_id;
}

/**
 * Clean empty state for an evergreen YouTube source that carries no playable video id
 * (playlist / unsupported or invalid URL). Never leave an empty black player.
 *
 * @return string
 */
function wi_youtube_unplayable_source_html() {
	return '<div class="wi-youtube-unplayable-source"><img class="wi-video-poster" src="'
		. esc_url( WEBINARIGNITION_URL . 'inc/lp/images/videoplaceholder.png' ) . '" alt="" /></div>';
}

/**
 * Normalized, enabled-gated YouTube streams for a webinar.
 *
 * @param object $webinar_data Webinar settings object.
 * @return array List of {label, youtube_url, video_id, is_default}.
 */
function wi_get_youtube_streams( $webinar_data ) {
	if ( ! wi_youtube_streams_enabled( $webinar_data ) ) {
		return array();
	}

	$raw = isset( $webinar_data->wi_youtube_streams ) && is_array( $webinar_data->wi_youtube_streams )
		? $webinar_data->wi_youtube_streams
		: array();

	$streams = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$url      = isset( $row['youtube_url'] ) ? esc_url_raw( trim( (string) $row['youtube_url'] ) ) : '';
		$video_id = '' !== $url ? wi_youtube_extract_video_id( $url ) : '';
		if ( '' === $video_id ) {
			continue;
		}
		$label = isset( $row['label'] ) ? sanitize_text_field( $row['label'] ) : '';
		if ( '' === $label ) {
			$label = esc_html__( 'Room', 'webinar-ignition' );
		}
		$streams[] = array(
			'label'       => $label,
			'youtube_url' => $url,
			'video_id'    => $video_id,
			'is_default'  => ! empty( $row['is_default'] ),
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

/**
 * Default stream URL (or empty) for a webinar with YouTube streams enabled.
 *
 * @param object $webinar_data Webinar settings object.
 * @return string
 */
function wi_youtube_streams_default_url( $webinar_data ) {
	$streams = wi_get_youtube_streams( $webinar_data );
	if ( empty( $streams ) ) {
		return '';
	}
	foreach ( $streams as $stream ) {
		if ( ! empty( $stream['is_default'] ) ) {
			return (string) $stream['youtube_url'];
		}
	}
	return (string) $streams[0]['youtube_url'];
}

/**
 * Parse posted YouTube stream rows into a normalized list + enabled flag.
 *
 * @param array $post_input Raw $_POST-style input.
 * @return array {enabled:bool, streams:array}
 */
function wi_parse_youtube_streams_from_post( $post_input ) {
	$enabled = isset( $post_input['wi_youtube_multilingual_enabled'] )
		&& 'yes' === sanitize_text_field( wp_unslash( $post_input['wi_youtube_multilingual_enabled'] ) );

	$default_index = isset( $post_input['wi_youtube_default'] ) ? absint( $post_input['wi_youtube_default'] ) : 0;
	$streams       = array();
	$posted        = ( isset( $post_input['wi_youtube_streams'] ) && is_array( $post_input['wi_youtube_streams'] ) )
		? $post_input['wi_youtube_streams']
		: array();

	$wi_yt_max_streams = wi_youtube_stream_max();
	if ( $wi_yt_max_streams > 0 ) {
		$posted = array_slice( $posted, 0, $wi_yt_max_streams, true );
	}
	$default_form_index = absint( $default_index );
	$default_seq        = 0;
	$seq                = 0;
	foreach ( $posted as $form_index => $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$url      = isset( $row['youtube_url'] ) ? esc_url_raw( trim( (string) wp_unslash( $row['youtube_url'] ) ) ) : '';
		$video_id = '' !== $url ? wi_youtube_extract_video_id( $url ) : '';
		if ( '' === $video_id ) {
			continue;
		}
		if ( (int) $form_index === $default_form_index ) {
			$default_seq = $seq;
		}
		$streams[] = array(
			'label'       => isset( $row['label'] ) ? sanitize_text_field( wp_unslash( $row['label'] ) ) : '',
			'youtube_url' => $url,
			'is_default'  => false,
		);
		++$seq;
	}

	if ( ! empty( $streams ) ) {
		foreach ( $streams as $i => &$wi_yt_stream_row ) {
			$wi_yt_stream_row['is_default'] = ( (int) $i === (int) $default_seq );
		}
		unset( $wi_yt_stream_row );
		if ( ! array_filter( wp_list_pluck( $streams, 'is_default' ) ) ) {
			$streams[0]['is_default'] = true;
		}
	}
	$streams = array_values( $streams );

	$wi_yt_min = defined( 'WI_YOUTUBE_STREAM_MIN' ) ? (int) WI_YOUTUBE_STREAM_MIN : 2;

	return array(
		// Switcher only lights up with >= min filled streams; keep filled rows even when the checkbox is off.
		'enabled' => $enabled && count( $streams ) >= $wi_yt_min,
		'streams' => $streams,
	);
}

/**
 * Room switcher button-group markup for the live YouTube player.
 *
 * Reuses the embed switcher CSS classes (wi-embed-lang-switch / wi-embed-lang-btn) for styling
 * while carrying YouTube-specific data attributes so the two switchers never cross-fire.
 *
 * @param array $streams       Normalized streams from wi_get_youtube_streams().
 * @param int   $default_index Index of the active (default) stream.
 * @return string
 */
function wi_youtube_streams_switcher_markup( $streams, $default_index ) {
	$switch_class = 'wi-yt-lang-switch wi-embed-lang-switch';
	if ( count( $streams ) >= 5 ) {
		$switch_class .= ' wi-embed-lang-switch--many';
	}
	$html  = '<div class="' . esc_attr( $switch_class ) . '" role="group" aria-label="' . esc_attr__( 'Choose room', 'webinar-ignition' ) . '">';
	foreach ( $streams as $index => $stream ) {
		$active = (int) $index === (int) $default_index;
		$html  .= '<button type="button" class="wiButton wi-yt-lang-btn wi-embed-lang-btn' . ( $active ? ' is-active' : '' ) . '"'
			. ' data-wi-yt-lang-index="' . esc_attr( (string) $index ) . '"'
			. ' data-wi-yt-lang-video-id="' . esc_attr( (string) $stream['video_id'] ) . '"'
			. ' aria-pressed="' . ( $active ? 'true' : 'false' ) . '">'
			. esc_html( $stream['label'] )
			. '</button>';
	}
	$html .= '</div>';
	return $html;
}

/**
 * Inject the room switcher into a freshly-built .youtube-video-container markup string.
 *
 * No-op (returns the container unchanged) unless the switcher is enabled with >= min streams.
 *
 * @param object $webinar_data   Webinar settings object.
 * @param string $container_html The .youtube-video-container HTML built by the live render.
 * @return string
 */
function wi_youtube_streams_inject_live_switcher( $webinar_data, $container_html ) {
	$container_html = (string) $container_html;
	$streams        = wi_get_youtube_streams( $webinar_data );
	$wi_yt_min      = defined( 'WI_YOUTUBE_STREAM_MIN' ) ? (int) WI_YOUTUBE_STREAM_MIN : 2;
	if ( count( $streams ) < $wi_yt_min ) {
		return $container_html;
	}
	$close = strrpos( $container_html, '</div>' );
	if ( false === $close ) {
		return $container_html;
	}

	$config        = array();
	$default_index = 0;
	foreach ( $streams as $index => $stream ) {
		if ( ! empty( $stream['is_default'] ) ) {
			$default_index = (int) $index;
		}
		$config[] = array(
			'index'   => $index,
			'label'   => $stream['label'],
			'videoId' => $stream['video_id'],
		);
	}

	$config_json = wp_json_encode(
		array(
			'streams'      => $config,
			'defaultIndex' => $default_index,
			'webinarId'    => isset( $webinar_data->id ) ? (int) $webinar_data->id : 0,
		)
	);
	wi_youtube_streams_enqueue_scripts( $config_json );

	$switcher = wi_youtube_streams_switcher_markup( $streams, $default_index );

	return substr( $container_html, 0, $close ) . $switcher . substr( $container_html, $close );
}

/**
 * Enqueue WI_YT_LANG config + click handler once. Swaps the existing YouTube player via
 * WebinarIgnitionYouTubePlayer.players[containerId].player.loadVideoById(); persists in localStorage.
 *
 * @param string $config_json JSON for window.WI_YT_LANG.
 * @return void
 */
function wi_youtube_streams_enqueue_scripts( $config_json ) {
	static $wi_yt_lang_scripts_queued = false;
	if ( $wi_yt_lang_scripts_queued ) {
		return;
	}
	$wi_yt_lang_scripts_queued = true;

	$js = 'window.WI_YT_LANG=' . $config_json . ';'
		. '(function(){var cfg=window.WI_YT_LANG||{};var streams=Array.isArray(cfg.streams)?cfg.streams:[];'
		. 'if(!(streams.length>=2)){return;}if(window.__wiYtLangInit){return;}window.__wiYtLangInit=true;'
		. 'var MAX_AGE=12*60*60*1000;'
		. 'function storageKey(){return "wi_yt_lang_"+(cfg.webinarId||"0");}'
		. 'function readStored(){try{var raw=localStorage.getItem(storageKey());if(!raw){return null;}return JSON.parse(raw)||null;}catch(e){return null;}}'
		. 'function persist(index,t){try{var s=streams[index];if(!s){return;}var payload={label:s.label||"",videoId:s.videoId||"",index:index};if(typeof t==="number"&&t>1){payload.t=t;payload.ts=Date.now();}localStorage.setItem(storageKey(),JSON.stringify(payload));}catch(e){}}'
		. 'function restoreIndex(){var d=readStored();if(!d){return -1;}var i;for(i=0;i<streams.length;i++){if(d.videoId&&streams[i]&&streams[i].videoId===d.videoId){return i;}}for(i=0;i<streams.length;i++){if(d.label&&streams[i]&&streams[i].label===d.label){return i;}}if(typeof d.index==="number"&&d.index>=0&&d.index<streams.length){return d.index;}return -1;}'
		. 'function container(){return document.querySelector(".youtube-video-container");}'
		. 'function containerId(root){if(!root){return "";}var slot=root.querySelector("[id^=\\"youtube-player-\\"]");return slot?slot.id:"";}'
		. 'function ytPlayer(cid){try{var reg=window.WebinarIgnitionYouTubePlayer;if(reg&&reg.players&&reg.players[cid]&&reg.players[cid].player){return reg.players[cid].player;}}catch(e){}return null;}'
		. 'function activePlayer(){return ytPlayer(containerId(container()));}'
		. 'function resumeOn(){var root=container();return !!root&&root.getAttribute("data-wi-resume-on-reload")==="1";}'
		. 'function reloadShouldResume(){if(!resumeOn()){return false;}var root=container();if(window.WiYTResume&&typeof window.WiYTResume.shouldResume==="function"){var hard=root.getAttribute("data-wi-hard-reload")==="1";var force=window.location.search.indexOf("wi_restart")!==-1;return window.WiYTResume.shouldResume(true,hard,force);}return true;}'
		// Current playback second of the live room, or undefined when resume is off (switch then restarts at 0).
		. 'function currentTime(){if(!resumeOn()){return undefined;}var p=activePlayer();if(p&&p.getCurrentTime){try{var t=p.getCurrentTime();if(t>1){return t;}}catch(e){}}return undefined;}'
		. 'var activeIndex=typeof cfg.defaultIndex==="number"?cfg.defaultIndex:0;'
		. 'if(!(activeIndex>=0)||!(activeIndex<streams.length)){activeIndex=0;}'
		. 'function setActive(idx){activeIndex=idx;document.querySelectorAll(".wi-yt-lang-switch [data-wi-yt-lang-index]").forEach(function(btn){var i=parseInt(btn.getAttribute("data-wi-yt-lang-index"),10);var on=i===activeIndex;btn.classList.toggle("is-active",on);btn.setAttribute("aria-pressed",on?"true":"false");});}'
		. 'function loadInto(idx,startSeconds){var s=streams[idx];if(!s||!s.videoId){return;}var root=container();var cid=containerId(root);if(!cid){return;}var tries=0;(function attempt(){var p=ytPlayer(cid);if(p&&p.loadVideoById){try{if(typeof startSeconds==="number"&&startSeconds>1){p.loadVideoById({videoId:s.videoId,startSeconds:startSeconds});}else{p.loadVideoById(s.videoId);}if(root){root.setAttribute("data-video-id",s.videoId);}}catch(e){}return;}if(tries++<40){setTimeout(attempt,250);}})();}'
		. 'function switchTo(idx,startSeconds){loadInto(idx,startSeconds);setActive(idx);persist(idx,startSeconds);if(typeof window.setVideoRatio==="function"){window.setVideoRatio();}}'
		// Keep the stored room position fresh so a tab reload resumes near where the viewer left off.
		. 'function saveActiveTime(){if(!resumeOn()){return;}var p=activePlayer();if(p&&p.getCurrentTime&&p.getPlayerState){try{if(p.getPlayerState()===1){var t=p.getCurrentTime();if(t>1){persist(activeIndex,t);}}}catch(e){}}}'
		. 'var restored=restoreIndex();'
		. 'document.addEventListener("click",function(ev){var btn=ev.target&&ev.target.closest?ev.target.closest("[data-wi-yt-lang-index]"):null;if(!btn){return;}var root=document.querySelector(".wi-yt-lang-switch");if(!root||!root.contains(btn)){return;}ev.preventDefault();var index=parseInt(btn.getAttribute("data-wi-yt-lang-index"),10);if(isNaN(index)){return;}switchTo(index,currentTime());});'
		// #A1219: idle-fade CSS pauses on :hover/:focus-within; touch briefly forces full opacity then lets it fade again.
		. 'document.addEventListener("touchstart",function(ev){var sw=ev.target&&ev.target.closest?ev.target.closest(".wi-yt-lang-switch"):null;if(!sw){return;}sw.classList.add("wi-lang-switch-touch-active");clearTimeout(sw.__wiLangFadeTimer);sw.__wiLangFadeTimer=setTimeout(function(){sw.classList.remove("wi-lang-switch-touch-active");},3000);},{passive:true});'
		// On reload restore the room; the default room resumes via the native player, so only a switched room needs a seek here.
		. 'function boot(){setActive(activeIndex);if(restored>=0&&restored!==activeIndex){var st=readStored();var startSeconds;if(reloadShouldResume()&&st&&typeof st.t==="number"&&streams[restored]&&st.videoId===streams[restored].videoId&&(!st.ts||(Date.now()-st.ts)<MAX_AGE)){startSeconds=st.t;}switchTo(restored,startSeconds);}setInterval(saveActiveTime,2000);}'
		. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",boot);}else{boot();}'
		. 'window.addEventListener("pagehide",saveActiveTime);'
		. '})();';

	$ver = defined( 'WEBINARIGNITION_VERSION' ) ? WEBINARIGNITION_VERSION : null;

	if ( did_action( 'wp_print_footer_scripts' ) || did_action( 'wp_footer' ) ) {
		// Too late for enqueue; print on shutdown so we are outside the video HTML buffer.
		add_action(
			'shutdown',
			static function () use ( $js ) {
				echo '<script id="wi-yt-lang-init">' . $js . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			},
			0
		);
		return;
	}

	wp_register_script( 'wi-yt-lang', false, array(), $ver, true );
	wp_enqueue_script( 'wi-yt-lang' );
	wp_add_inline_script( 'wi-yt-lang', $js );
}
