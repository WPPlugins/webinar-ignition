<?php
/**
 * Tracked wp_mail wrapper for lead-level bounce status (Phase 2).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decode HTML entities in wp_mail() subjects before SMTP plugins log the send.
 *
 * @param array<string,mixed> $atts wp_mail arguments.
 * @return array<string,mixed>
 */
function wi_mail_wp_mail_plain_subject( $atts ) {
	if ( ! is_array( $atts ) || empty( $atts['subject'] ) || ! function_exists( 'wi_mail_plain_mail_text' ) ) {
		return $atts;
	}
	$atts['subject'] = wi_mail_plain_mail_text( $atts['subject'] );
	return $atts;
}
add_filter( 'wp_mail', 'wi_mail_wp_mail_plain_subject', 1 );

/**
 * Decode subject on PHPMailer before FluentSMTP logs the send.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 */
function wi_mail_phpmailer_plain_subject( $phpmailer ) {
	if ( ! is_object( $phpmailer ) || empty( $phpmailer->Subject ) || ! function_exists( 'wi_mail_plain_mail_text' ) ) {
		return;
	}
	$phpmailer->Subject = wi_mail_plain_mail_text( $phpmailer->Subject );
}
add_action( 'phpmailer_init', 'wi_mail_phpmailer_plain_subject', PHP_INT_MAX );

/**
 * Plain-text part of a mail must show the addresses its links point to.
 *
 * Why: the text part of a participant mail is built by stripping the HTML. That keeps an
 * anchor's LABEL and throws its href away, so "Save my free seat and see the time" arrives
 * as a line without any address — a reader whose program shows only text cannot act on it.
 * (Groundhogg, our mail engine on webinarignition.com, does exactly that in
 * Email::get_alt_body() -> strip_html_tags(); WI's own mails send no text part at all, so
 * their client-side rendering loses the button URL the same way.)
 *
 * What it does, in one rule: whatever URL the HTML of this mail links to and the text does
 * not yet show, is added to the text — as its own line under its label when that label ends
 * a line its own HTML block produced (a button), otherwise collected at the end. Nothing is
 * removed or reworded, and the HTML part is untouched: a mail program that can render HTML
 * still picks the HTML part and sees exactly the mail it saw before.
 *
 * Scope, decided per mailer and never from a global: Groundhogg mail only while that very
 * Email is sending (its own phpmailer_init callback is armed), and our own mail when it
 * carries the WI origin header wi_mail_default_headers() stamps on every WI mail (or, as a
 * fallback, when its From email AND name equal the effective WI sender — but never when a
 * delivery plugin forces that same sender onto every mail of the site). Other plugins' mail
 * is left alone. Switch it off with the filter wi_mail_plain_text_link_urls_enabled.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 */
function wi_mail_phpmailer_plain_text_link_urls( $phpmailer ) {
	if ( ! is_object( $phpmailer ) || ! wi_mail_plain_text_link_urls_applies( $phpmailer ) ) {
		return;
	}

	$html = wi_mail_plain_text_link_urls_source_html( $phpmailer );
	if ( '' === $html ) {
		return;
	}

	$plain = (string) $phpmailer->AltBody;

	// No text part yet: derive one from the HTML — same shape as a client would strip,
	// only with the addresses kept.
	if ( '' === trim( $plain ) ) {
		$plain = wi_mail_html_to_plain_text( $html );
		if ( '' === trim( $plain ) ) {
			return;
		}
	}

	$plain = wi_mail_plain_text_with_link_urls( $html, $plain );

	if ( '' !== trim( $plain ) ) {
		$phpmailer->AltBody = $plain;
	}
}
add_action( 'phpmailer_init', 'wi_mail_phpmailer_plain_text_link_urls', PHP_INT_MAX );

/**
 * Header that marks a mail as built by WebinarIgnition's own sender pipeline.
 *
 * It rides on every mail whose headers come through wi_mail_default_headers() and is NOT
 * the From identity, so a delivery plugin that rewrites From/FromName for the whole site
 * can neither strip it from our mail nor copy it onto foreign mail. It is the positive
 * proof wi_mail_plain_text_link_urls_applies() uses to claim a mail as ours.
 *
 * @return string One full "Name: value" header line.
 */
function wi_mail_origin_header() {
	return 'X-WI-Mail: webinarignition';
}

/**
 * Whether this mailer carries the WI origin header.
 *
 * WordPress parses wp_mail() headers before phpmailer_init and stores the non-standard ones
 * as custom headers on the mailer, so the marker is readable here exactly when WI's own
 * wi_mail_default_headers() produced the header list for this mail.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 * @return bool
 */
function wi_mail_plain_text_link_urls_has_wi_marker( $phpmailer ) {
	if ( ! is_object( $phpmailer ) ) {
		return false;
	}

	$marker_name = strtolower( trim( (string) strstr( wi_mail_origin_header(), ':', true ) ) );
	if ( '' === $marker_name ) {
		return false;
	}

	$headers = array();
	if ( method_exists( $phpmailer, 'getCustomHeaders' ) ) {
		$headers = $phpmailer->getCustomHeaders();
	} elseif ( isset( $phpmailer->CustomHeader ) && is_array( $phpmailer->CustomHeader ) ) {
		$headers = $phpmailer->CustomHeader;
	}

	foreach ( (array) $headers as $header ) {
		if ( is_array( $header ) ) {
			// PHPMailer stores [ name, value ] (value may carry a leading space).
			if ( strtolower( trim( (string) ( $header[0] ?? '' ) ) ) === $marker_name ) {
				return true;
			}
			continue;
		}
		if ( is_string( $header ) && 0 === strpos( strtolower( trim( $header ) ), $marker_name . ':' ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Whether the plain-text link rule may touch this mail.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 * @return bool
 */
function wi_mail_plain_text_link_urls_applies( $phpmailer ) {
	if ( ! apply_filters( 'wi_mail_plain_text_link_urls_enabled', true, $phpmailer ) ) {
		return false;
	}

	if ( 'text/html' !== strtolower( trim( (string) $phpmailer->ContentType ) ) ) {
		return false;
	}

	if ( '' === trim( (string) $phpmailer->Body ) ) {
		return false;
	}

	// Groundhogg mail (WI's marketing mails on webinarignition.com run through it). Only
	// when THIS mailer is the one Groundhogg is sending right now — never via the
	// request-wide \Groundhogg\the_email() static (see the function below).
	if ( null !== wi_mail_plain_text_link_urls_groundhogg_email() ) {
		return true;
	}

	// Our own mail: every WI mail builds its headers through wi_mail_default_headers(),
	// which stamps the WI origin header on it. That header is not the From identity, so a
	// delivery plugin that rewrites From/FromName for the whole site can neither take it
	// from our mail nor copy it onto foreign mail — it is the positive proof of ownership.
	if ( wi_mail_plain_text_link_urls_has_wi_marker( $phpmailer ) ) {
		return true;
	}

	// Fallback for WI mail whose headers did not go through wi_mail_default_headers():
	// compare the effective From, never the raw stored option — an empty stored value or a
	// wp_mail_from filter would otherwise silently drop the text part.
	$delivery     = wi_mail_read_delivery_connection_identity();
	$forced_email = is_array( $delivery ) && ! empty( $delivery['forced_email'] ) && '' !== sanitize_email( (string) ( $delivery['email'] ?? '' ) );
	// Barrier-only forced-name: a plugin that forces the sender address can also force the
	// name together with it (Post SMTP). That counts here, where the name must be treated as
	// out of our hands — but never in the visible From identity, which reads the plain
	// `forced_name` instead. See wi_mail_read_delivery_connection_identity_post_smtp().
	$forced_name  = is_array( $delivery ) && ! empty( $delivery['forced_name_for_gate'] ?? $delivery['forced_name'] ) && '' !== trim( (string) ( $delivery['name'] ?? '' ) );

	$from = wi_mail_resolve_effective_from();
	$eff_email  = strtolower( trim( (string) ( $from['email'] ?? '' ) ) );
	$mail_email = strtolower( trim( (string) $phpmailer->From ) );
	if ( '' === $eff_email || $mail_email !== $eff_email ) {
		return false;
	}

	// A delivery plugin that forces the sender for every mail on the site erases the
	// difference between our mail and any other plugin's: both carry exactly that address
	// and name. Without the WI origin header such a mail may not be claimed — an empty From
	// name is no proof either, because the plugin may have dropped the name it rewrote.
	if ( $forced_email && ( $forced_name || '' === trim( (string) $phpmailer->FromName ) ) ) {
		return false;
	}

	$eff_name  = strtolower( trim( (string) ( $from['name'] ?? '' ) ) );
	$mail_name = strtolower( trim( (string) $phpmailer->FromName ) );

	// Reject only a mail that carries its OWN, different name. An empty name (a delivery
	// plugin may call setFrom() without one) is not held against our own mail.
	return ( '' === $eff_name || '' === $mail_name || $mail_name === $eff_name );
}

/**
 * The Groundhogg Email whose send is arming the plain-text setter right now, or null.
 *
 * Groundhogg registers `[ $this, 'set_plaintext_body' ]` on phpmailer_init for the duration
 * of exactly one send and removes it again afterwards (includes/classes/email.php). A
 * registered instance is therefore exact proof that the mail being prepared is that Email.
 * \Groundhogg\the_email() is NOT: it is a request-wide static that is never reset, so after
 * a Groundhogg send it still points at the old email and would make a later, foreign mail
 * read its body from the wrong message.
 *
 * @return \Groundhogg\Email|null
 */
function wi_mail_plain_text_link_urls_groundhogg_email() {
	if ( ! class_exists( '\\Groundhogg\\Email' ) ) {
		return null;
	}

	global $wp_filter;
	if ( empty( $wp_filter['phpmailer_init'] ) || ! is_object( $wp_filter['phpmailer_init'] ) ) {
		return null;
	}
	$hook = $wp_filter['phpmailer_init'];
	if ( empty( $hook->callbacks ) || ! is_array( $hook->callbacks ) ) {
		return null;
	}

	foreach ( $hook->callbacks as $callbacks ) {
		if ( ! is_array( $callbacks ) ) {
			continue;
		}
		foreach ( $callbacks as $callback ) {
			$fn = isset( $callback['function'] ) ? $callback['function'] : null;
			if ( is_array( $fn ) && isset( $fn[0], $fn[1] ) && is_object( $fn[0] )
				&& 'set_plaintext_body' === $fn[1] && is_a( $fn[0], '\\Groundhogg\\Email' ) ) {
				return $fn[0];
			}
		}
	}

	return null;
}

/**
 * HTML the link addresses are read from.
 *
 * Groundhogg wraps every link into its click tracker (/gh/c/<base64>) while sending; in a
 * text part that is a 300-character address nobody can use. Its merged content carries the
 * same links as readable targets, so Groundhogg mail is read from there.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer Mailer instance.
 * @return string HTML, or '' when there is none to read.
 */
function wi_mail_plain_text_link_urls_source_html( $phpmailer ) {
	$email = wi_mail_plain_text_link_urls_groundhogg_email();
	if ( $email && method_exists( $email, 'get_merged_content' ) ) {
		$merged = (string) $email->get_merged_content();
		if ( '' !== trim( $merged ) ) {
			return $merged;
		}
	}

	return (string) $phpmailer->Body;
}

/**
 * Add the addresses of $html's links to a plain-text body.
 *
 * Matching a line by "ends with the label" is ambiguous: two buttons can share a label, a
 * sentence can end with the same word, and a short label can sit at the end of unrelated
 * prose. So each anchor is bound to the text of its OWN HTML block (innermost first) and the
 * address is written under the line that block produces — the first such line, in document
 * order, once per anchor. Only when no block line can be identified does the address fall
 * back to the collection at the end.
 *
 * @param string $html  HTML the mail links with.
 * @param string $plain Plain-text body so far.
 * @return string Plain-text body with every missing link address added.
 */
function wi_mail_plain_text_with_link_urls( $html, $plain ) {
	$html  = (string) $html;
	$plain = (string) $plain;

	if ( '' === trim( $html ) || ! preg_match_all( '#<a\b[^>]*\bhref=("|\')([^"\']*)\1[^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		return $plain;
	}

	$block_nodes = wi_mail_plain_text_block_nodes( $html );

	$anchors = array();
	foreach ( $matches as $anchor ) {
		$url = html_entity_decode( trim( (string) $anchor[2][0] ), ENT_QUOTES, 'UTF-8' );

		if ( '' === $url || ! preg_match( '#^https?://#i', $url ) ) {
			continue;
		}

		$label = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $anchor[3][0] ), ENT_QUOTES, 'UTF-8' ) ) );

		// Already visible in the text (bare URL, or as an HTML entity). Its line is still
		// consumed below so repeated labels stay aligned; no address is added twice.
		$visible = ( '' !== $plain && ( false !== strpos( $plain, $url ) || false !== strpos( $plain, str_replace( '&', '&amp;', $url ) ) ) );

		$line_groups = wi_mail_plain_text_anchor_line_groups( $html, $block_nodes, (int) $anchor[0][1] );

		$anchors[] = array(
			'url'         => $url,
			'label'       => $label,
			'visible'     => $visible,
			'line_groups' => $line_groups,
		);
	}

	if ( empty( $anchors ) ) {
		return $plain;
	}

	$has_blocks = ! empty( $block_nodes );

	$lines = explode( "\n", $plain );
	$norm  = array();
	foreach ( $lines as $i => $line ) {
		$n = wi_mail_plain_text_normalize( $line );
		if ( '' !== $n ) {
			$norm[ $i ] = $n;
		}
	}

	$used     = array();  // line index => already claimed by an earlier anchor
	$placed   = array();  // url        => its address was already written
	$insert   = array();  // line index => addresses to put right under that line
	$tail     = array();  // url => label, collected at the end

	foreach ( $anchors as $anchor ) {
		$line_index = wi_mail_plain_text_find_anchor_line( $anchor['line_groups'], $anchor['label'], $norm, $used, $has_blocks );

		if ( $anchor['visible'] || isset( $placed[ $anchor['url'] ] ) ) {
			continue;
		}

		if ( $line_index >= 0 ) {
			$insert[ $line_index ][] = $anchor['url'];
			$placed[ $anchor['url'] ] = true;
		} else {
			$tail[ $anchor['url'] ] = $anchor['label'];
		}
	}

	if ( ! empty( $insert ) ) {
		$out = array();
		foreach ( $lines as $i => $line ) {
			$out[] = $line;
			if ( isset( $insert[ $i ] ) ) {
				foreach ( $insert[ $i ] as $url ) {
					$out[] = $url;
				}
			}
		}
		$plain = implode( "\n", $out );
	}

	if ( empty( $tail ) ) {
		return $plain;
	}

	// Everything else (links inside a sentence) is collected at the end.
	$tail_lines = array();
	foreach ( $tail as $url => $label ) {
		$tail_lines[] = ( '' !== $label ) ? $label . ': ' . $url : $url;
	}

	$prefix = ( '' === trim( $plain ) ) ? '' : rtrim( $plain ) . "\n\n";

	return $prefix . implode( "\n", $tail_lines ) . "\n";
}

/**
 * Normalize a text fragment for line comparison: entities off, whitespace to one space.
 *
 * @param string $text Fragment.
 * @return string
 */
function wi_mail_plain_text_normalize( $text ) {
	return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) );
}

/**
 * Block-level element pairs of an HTML body as [start, end] byte ranges, document order.
 *
 * Emails are loosely nested; a closing tag is matched to the nearest still-open tag of the
 * same name. Unpaired tags are simply ignored — a missing line then falls back to the label
 * itself, never to a foreign line.
 *
 * @param string $html HTML body.
 * @return array<int,array{start:int,end:int}>
 */
function wi_mail_plain_text_block_nodes( $html ) {
	if ( ! preg_match_all( '@<\s*(/?)\s*(p|div|td|th|tr|h[1-6]|pre|li|table|body)\b[^>]*>@i', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return array();
	}

	$open  = array();
	$nodes = array();
	$count = count( $m[0] );

	for ( $i = 0; $i < $count; $i++ ) {
		$tag   = strtolower( $m[2][ $i ][0] );
		$start = (int) $m[0][ $i ][1];
		$len   = strlen( $m[0][ $i ][0] );

		if ( '/' === $m[1][ $i ][0] ) {
			for ( $k = count( $open ) - 1; $k >= 0; $k-- ) {
				if ( $open[ $k ]['tag'] === $tag ) {
					$node    = $open[ $k ];
					array_splice( $open, $k, 1 );
					$nodes[] = array( 'start' => $node['start'], 'end' => $start + $len );
					break;
				}
			}
		} else {
			$open[] = array( 'tag' => $tag, 'start' => $start );
		}
	}

	return $nodes;
}

/**
 * The lines an anchor's enclosing blocks produce, innermost block first.
 *
 * Each block is rendered to plain text with the same block-break rules as the mail body, so
 * a produced line is compared by equality — a sentence that merely shares a trailing word
 * with the label lives in a different block and can never claim the address. Blocks without
 * a line match are stepped outwards one at a time; a large wrapper block is only consulted
 * after every inner block failed, so it cannot swallow unrelated prose.
 *
 * @param string $html  HTML body.
 * @param array<int,array{start:int,end:int}> $nodes Block nodes from wi_mail_plain_text_block_nodes().
 * @param int    $offset Anchor offset inside the HTML.
 * @return array<int,array<int,string>> Groups of normalized lines, innermost block first.
 */
function wi_mail_plain_text_anchor_line_groups( $html, $nodes, $offset ) {
	$hits = array();
	foreach ( $nodes as $node ) {
		if ( $node['start'] <= $offset && $offset < $node['end'] ) {
			$hits[] = $node;
		}
	}
	usort(
		$hits,
		function ( $a, $b ) {
			return ( $a['end'] - $a['start'] ) <=> ( $b['end'] - $b['start'] );
		}
	);

	$groups = array();
	foreach ( $hits as $node ) {
		$fragment = substr( $html, $node['start'], $node['end'] - $node['start'] );
		$text     = wi_mail_html_to_plain_text( $fragment );
		if ( '' === $text ) {
			continue;
		}
		$lines = array();
		foreach ( explode( "\n", $text ) as $line ) {
			$key = wi_mail_plain_text_normalize( $line );
			if ( '' !== $key ) {
				$lines[] = $key;
			}
		}
		if ( ! empty( $lines ) ) {
			$groups[] = $lines;
		}
	}

	return $groups;
}

/**
 * First unused line the anchor owns that ends with the anchor's label.
 *
 * @param array<int,array<int,string>> $line_groups Lines per enclosing block, innermost first.
 * @param string                       $label       Normalized anchor label.
 * @param array<int,string>            $norm        Line index => normalized line text.
 * @param array<int,bool>              $used        Line index => already claimed (updated in place).
 * @param bool                         $has_blocks  Whether the HTML had any block element at all.
 * @return int Line index, or -1 when nothing matches.
 */
function wi_mail_plain_text_find_anchor_line( $line_groups, $label, $norm, &$used, $has_blocks ) {
	$label = (string) $label;
	if ( '' === $label ) {
		return -1;
	}

	foreach ( $line_groups as $group ) {
		foreach ( $group as $key ) {
			if ( ! wi_mail_plain_text_ends_with( $key, $label ) ) {
				continue;
			}
			foreach ( $norm as $index => $line ) {
				if ( isset( $used[ $index ] ) || $line !== $key ) {
					continue;
				}
				$used[ $index ] = true;
				return (int) $index;
			}
		}
	}

	// No block structure to go by: fall back to the plain shape (a line ending with the
	// label). With blocks present a miss is final — guessing would risk the wrong line.
	if ( ! $has_blocks ) {
		$label_len = strlen( $label );
		foreach ( $norm as $index => $line ) {
			if ( isset( $used[ $index ] ) || $label_len > strlen( $line ) || substr( $line, -$label_len ) !== $label ) {
				continue;
			}
			$used[ $index ] = true;
			return (int) $index;
		}
	}

	return -1;
}

/**
 * Whether a normalized text ends with a normalized label.
 *
 * @param string $text  Normalized text.
 * @param string $label Normalized label.
 * @return bool
 */
function wi_mail_plain_text_ends_with( $text, $label ) {
	$label_len = strlen( $label );
	return ( $label_len > 0 && $label_len <= strlen( $text ) && substr( $text, -$label_len ) === $label );
}

/**
 * Plain text for an HTML body, keeping line structure.
 *
 * Modelled on Groundhogg's Email::strip_html_tags() — same block-level handling, so the
 * text part of our own mails reads like the one Groundhogg builds.
 *
 * @param string $html HTML body.
 * @return string
 */
function wi_mail_html_to_plain_text( $html ) {
	$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $html );

	$drop = preg_replace(
		array(
			'@<head[^>]*?>.*?</head>@siu',
			'@<style[^>]*?>.*?</style>@siu',
			'@<script[^>]*?>.*?</script>@siu',
			'@<noscript[^>]*?>.*?</noscript>@siu',
		),
		'',
		$text
	);
	if ( null !== $drop ) {
		$text = $drop;
	}

	$breaks = preg_replace( array( '@</?((div)|(h[1-9])|(/tr)|(p)|(pre))@iu' ), "\n\$0", $text );
	if ( null !== $breaks ) {
		$text = $breaks;
	}

	$spaced = preg_replace( array( '@</((td)|(th))@iu' ), " \$0", $text );
	if ( null !== $spaced ) {
		$text = $spaced;
	}

	$text = wp_strip_all_tags( $text, false );

	// A tabled mail leaves lines of pure indentation behind — in a text part that is only
	// noise between the words. Keep at most one empty line between blocks.
	$text = (string) preg_replace( '/^[ \t]+/mu', '', $text );
	$text = (string) preg_replace( '/[ \t]+\n/', "\n", $text );
	$text = (string) preg_replace( '/\n{3,}/', "\n\n", $text );

	return trim( $text );
}

/**
 * Drop false / empty / non-file attachment paths (e.g. generate_ics_file() === false).
 *
 * @param mixed $attachments Paths from callers.
 * @return string[] Existing readable file paths only.
 */
function wi_mail_sanitize_attachments( $attachments ) {
	if ( empty( $attachments ) ) {
		return array();
	}
	if ( ! is_array( $attachments ) ) {
		$attachments = array( $attachments );
	}
	$out = array();
	foreach ( $attachments as $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			continue;
		}
		if ( ! is_file( $path ) ) {
			continue;
		}
		$out[] = $path;
	}
	return $out;
}

/**
 * Ensure wp_mail never receives [false] / empty ICS paths (PHPMailer would fail the send).
 *
 * @param array<string,mixed> $atts wp_mail arguments.
 * @return array<string,mixed>
 */
function wi_mail_wp_mail_sanitize_attachments( $atts ) {
	if ( ! is_array( $atts ) || ! isset( $atts['attachments'] ) ) {
		return $atts;
	}
	$atts['attachments'] = wi_mail_sanitize_attachments( $atts['attachments'] );
	return $atts;
}
add_filter( 'wp_mail', 'wi_mail_wp_mail_sanitize_attachments', 2 );

/**
 * Send a HTML mail with native emoji glyphs (no s.w.org <img> rewrite).
 *
 * WordPress hangs wp_staticize_emoji_for_email on wp_mail and turns every emoji in a
 * text/html message into an external s.w.org CDN <img> — a foreign request, a CDN
 * dependency, a GDPR/deliverability concern. WebinarIgnition participant mails want the
 * OS-native glyph instead. Because we must not change how other plugins' mail renders,
 * we do NOT remove the filter site-wide — we lift it only around our own send and put
 * it straight back.
 *
 * If the site owner already switched emoji images off anywhere (wi_disable_emoji_images),
 * wi_emoji_guard_sitewide() has removed the filter already; the has_filter() guard then
 * skips both remove and add, so this never re-adds what the opt-in took away.
 *
 * Plain-text mail is untouched in effect: wp_staticize_emoji_for_email only rewrites a
 * text/html body, so for a non-HTML send this is a harmless no-op.
 *
 * @param string|string[] $to          Recipient(s).
 * @param string          $subject     Subject.
 * @param string          $message     HTML body.
 * @param string|string[] $headers     Headers.
 * @param string[]        $attachments Attachment paths.
 * @return bool                        wp_mail result.
 */
function wi_mail_send_keep_native_emoji( $to, $subject, $message, $headers = '', $attachments = array() ) {
	$had_filter = has_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	if ( $had_filter ) {
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email', 10 );
	}

	try {
		return wp_mail( $to, $subject, $message, $headers, $attachments );
	} finally {
		if ( $had_filter ) {
			add_filter( 'wp_mail', 'wp_staticize_emoji_for_email', 10, 1 );
		}
	}
}

/**
 * Send mail and update lead delivery columns when lead_id is set.
 *
 * @param int          $lead_id    Lead row ID (0 = no lead tracking).
 * @param string       $lead_table live|evergreen.
 * @param string       $mail_type  Short type key.
 * @param string       $to         Recipient email.
 * @param string       $subject    Subject.
 * @param string       $message    HTML body.
 * @param string[]     $headers    Headers.
 * @param string[]     $attachments Attachments.
 * @param object|array|null $lead_row Optional lead row for bounce guard.
 * @return bool
 */
function wi_mail_wp_send_tracked( $lead_id, $lead_table, $mail_type, $to, $subject, $message, $headers = array(), $attachments = array(), $lead_row = null ) {
	$lead_id = absint( $lead_id );

	if ( $lead_id > 0 && function_exists( 'wi_mail_is_blocked_recipient_domain' ) && wi_mail_is_blocked_recipient_domain( $to ) && function_exists( 'wi_mail_set_bounced' ) ) {
		wi_mail_set_bounced( $lead_id, $lead_table, 'hard', 'Blocked recipient domain', 1, $mail_type );
		return false;
	}

	if ( $lead_row && function_exists( 'wi_mail_should_send_to_lead' ) && ! wi_mail_should_send_to_lead( $lead_row ) ) {
		return false;
	}

	if ( $lead_id > 0 && function_exists( 'wi_mail_track_send' ) ) {
		wi_mail_track_send( $lead_id, $lead_table, $mail_type );
	}

	$subject = function_exists( 'wi_mail_plain_mail_text' ) ? wi_mail_plain_mail_text( $subject ) : trim( (string) $subject );
	$message = (string) $message;
	if ( '' === $subject ) {
		$subject = ( false !== strpos( (string) $mail_type, 'notif_' ) )
			? __( 'Webinar reminder', 'webinar-ignition' )
			: __( 'Webinar registration confirmed', 'webinar-ignition' );
	}
	$wi_message_text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $message ) ) );
	if ( '' === $wi_message_text || ( strlen( $wi_message_text ) < 80 && false !== stripos( $wi_message_text, 'unsubscribe' ) ) ) {
		$message = '<p>' . esc_html__( 'You are registered for the webinar. Please keep this email for your webinar details and calendar attachment.', 'webinar-ignition' ) . '</p>' . $message;
	}

	$attachments = wi_mail_sanitize_attachments( $attachments );
	$ok          = wi_mail_send_keep_native_emoji( $to, $subject, $message, $headers, $attachments );

	if ( function_exists( 'wi_mail_health_record_send_result' ) ) {
		wi_mail_health_record_send_result( $ok );
	}

	if ( ! get_transient( 'wi_mail_send_proof_write_throttle' ) ) {
		update_option(
			'wi_mail_last_send_proof',
			array(
				'time'      => time(),
				'lead_id'   => $lead_id,
				'table'     => sanitize_key( (string) $lead_table ),
				'mail_type' => sanitize_key( (string) $mail_type ),
				'to_hash'   => hash( 'sha256', strtolower( (string) $to ) ),
				'ok'        => (bool) $ok,
			),
			false
		);
		set_transient( 'wi_mail_send_proof_write_throttle', 1, 30 );
	}
	do_action( 'wi_mail_send_proof_recorded', $ok, $lead_id, $lead_table, $mail_type );

	if ( $lead_id > 0 ) {
		if ( function_exists( 'wi_mail_clear_send_context' ) ) {
			wi_mail_clear_send_context();
		}
		if ( function_exists( 'wi_mail_mark_result' ) ) {
			wi_mail_mark_result( $lead_id, $lead_table, $ok, $mail_type, $ok ? '' : 'wp_mail returned false' );
		}
	}

	return $ok;
}

/**
 * Default From / Reply-To headers for WI outbound mail.
 *
 * @param array<string,string> $extra Optional extra headers (e.g. List-Unsubscribe).
 * @return string[]
 */

/**
 * One-time copy of legacy webinarignition_smtp_* sender options into email_templates_*.
 *
 * @return void
 */
function wi_mail_migrate_legacy_from_identity_persist_empty() {
	$from_name = trim( (string) get_option( 'webinarignition_email_templates_from_name', '' ) );
	if ( '' === $from_name ) {
		$legacy_name = trim( (string) get_option( 'webinarignition_smtp_name', '' ) );
		if ( '' !== $legacy_name ) {
			update_option( 'webinarignition_email_templates_from_name', sanitize_text_field( $legacy_name ), false );
		}
	}
	$from_email = sanitize_email( (string) get_option( 'webinarignition_email_templates_from_email', '' ) );
	if ( '' === $from_email ) {
		$legacy_email = sanitize_email( (string) get_option( 'webinarignition_smtp_email', '' ) );
		if ( '' !== $legacy_email ) {
			update_option( 'webinarignition_email_templates_from_email', $legacy_email, false );
		}
	}
	$reply_to = sanitize_email( (string) get_option( 'webinarignition_email_templates_reply_to', '' ) );
	if ( '' === $reply_to ) {
		$legacy_reply = sanitize_email( (string) get_option( 'webinarignition_reply_to_email', '' ) );
		if ( '' !== $legacy_reply ) {
			update_option( 'webinarignition_email_templates_reply_to', $legacy_reply, false );
		}
	}
}

function wi_mail_migrate_legacy_from_identity_once() {
	if ( ! get_option( 'wi_mail_legacy_from_migrated_v1' ) ) {
		wi_mail_migrate_legacy_from_identity_persist_empty();
		update_option( 'wi_mail_legacy_from_migrated_v1', 1, false );
	}
	if ( ! get_option( 'wi_mail_legacy_from_migrated_v2' ) ) {
		wi_mail_migrate_legacy_from_identity_persist_empty();
		update_option( 'wi_mail_legacy_from_migrated_v2', 1, false );
	}
}

/**
 * Stored From name (trimmed; may be empty).
 *
 * @return string
 */
function wi_mail_get_stored_from_name() {
	return trim( (string) get_option( 'webinarignition_email_templates_from_name', '' ) );
}

/**
 * Stored From email (trimmed/sanitized; may be empty).
 *
 * @return string
 */
function wi_mail_get_stored_from_email() {
	return sanitize_email( trim( (string) get_option( 'webinarignition_email_templates_from_email', '' ) ) );
}

/**
 * From name for outbound mail (WooCommerce-style empty = site title).
 *
 * @return string
 */
function wi_mail_get_from_name() {
	$from_name = wi_mail_get_stored_from_name();
	if ( '' === $from_name ) {
		$from_name = trim( (string) get_option( 'webinarignition_smtp_name', '' ) );
	}
	if ( '' === $from_name ) {
		$from_name = get_bloginfo( 'name', 'display' );
	}
	return wp_specialchars_decode( (string) $from_name, ENT_QUOTES );
}

/**
 * From email for outbound mail (templates, then legacy smtp_*, then admin email).
 *
 * @return string
 */
function wi_mail_get_from_email() {
	$from_email = wi_mail_get_stored_from_email();
	if ( '' === $from_email ) {
		$from_email = sanitize_email( (string) get_option( 'webinarignition_smtp_email', '' ) );
	}
	if ( '' === $from_email ) {
		$from_email = sanitize_email( get_option( 'admin_email' ) );
	}
	return $from_email;
}

/**
 * Reply-To when set in WI settings (empty = omit header).
 *
 * @return string
 */
function wi_mail_get_reply_to() {
	$reply_to = sanitize_email( trim( (string) get_option( 'webinarignition_email_templates_reply_to', '' ) ) );
	if ( '' === $reply_to ) {
		$reply_to = sanitize_email( (string) get_option( 'webinarignition_reply_to_email', '' ) );
	}
	return $reply_to;
}

function wi_mail_default_headers( $extra = array() ) {
	wi_mail_migrate_legacy_from_identity_once();
	$from = wi_mail_resolve_effective_from();
	$headers = array(
		'Content-Type: text/html; charset=UTF-8',
		'From: ' . $from['name'] . ' <' . $from['email'] . '>',
		wi_mail_origin_header(),
	);
	if ( '' !== $from['reply_to'] ) {
		$headers[] = 'Reply-To: ' . $from['reply_to'];
	}
	if ( is_array( $extra ) ) {
		foreach ( $extra as $key => $value ) {
			if ( is_int( $key ) ) {
				$headers[] = (string) $value;
			} else {
				$headers[] = $key . ': ' . $value;
			}
		}
	}
	return $headers;
}

/**
 * Read SureMail default connection sender identity.
 *
 * @return array{email:string,name:string,reply_to:string,forced_email:bool,forced_name:bool}|null
 */
function wi_mail_read_delivery_connection_identity_suremail() {
	$raw = get_option( 'suremails_connections', array() );
	if ( ! is_array( $raw ) || empty( $raw['connections'] ) || ! is_array( $raw['connections'] ) ) {
		return null;
	}
	$conn_id = '';
	if ( ! empty( $raw['default_connection']['id'] ) ) {
		$conn_id = (string) $raw['default_connection']['id'];
	}
	if ( '' === $conn_id || empty( $raw['connections'][ $conn_id ] ) || ! is_array( $raw['connections'][ $conn_id ] ) ) {
		$first = reset( $raw['connections'] );
		if ( ! is_array( $first ) ) {
			return null;
		}
		$c = $first;
	} else {
		$c = $raw['connections'][ $conn_id ];
	}
	$email = sanitize_email( (string) ( $c['from_email'] ?? '' ) );
	if ( '' === $email ) {
		return null;
	}
	return array(
		'email'        => $email,
		'name'         => sanitize_text_field( (string) ( $c['from_name'] ?? '' ) ),
		'reply_to'     => sanitize_email( (string) ( $c['reply_to'] ?? '' ) ),
		'forced_email' => ! empty( $c['force_from_email'] ) || ! empty( $c['force_from'] ),
		'forced_name'  => ! empty( $c['force_from_name'] ),
	);
}

/**
 * Read WP Mail SMTP mail.from_* identity.
 *
 * @return array{email:string,name:string,reply_to:string,forced_email:bool,forced_name:bool}|null
 */
function wi_mail_read_delivery_connection_identity_wp_mail_smtp() {
	$raw = get_option( 'wp_mail_smtp', array() );
	if ( ! is_array( $raw ) || empty( $raw['mail'] ) || ! is_array( $raw['mail'] ) ) {
		return null;
	}
	$m = $raw['mail'];
	$email = sanitize_email( (string) ( $m['from_email'] ?? '' ) );
	if ( '' === $email ) {
		return null;
	}
	return array(
		'email'        => $email,
		'name'         => sanitize_text_field( (string) ( $m['from_name'] ?? '' ) ),
		'reply_to'     => '',
		'forced_email' => ! empty( $m['from_email_force'] ),
		'forced_name'  => ! empty( $m['from_name_force'] ),
	);
}

/**
 * Read FluentSMTP active connection sender identity.
 *
 * FluentSMTP stores the actual sender fields (sender_email, force_from_email, …)
 * one level deeper under connections[*].provider_settings, not on the connection
 * entry itself. Force flags are the string 'yes' (not a PHP bool).
 *
 * @return array{email:string,name:string,reply_to:string,forced_email:bool,forced_name:bool}|null
 */
function wi_mail_read_delivery_connection_identity_fluentsmtp() {
	$raw = get_option( 'fluentmail-settings', array() );
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$connections = array();
	if ( ! empty( $raw['connections'] ) && is_array( $raw['connections'] ) ) {
		$connections = $raw['connections'];
	} elseif ( ! empty( $raw['mappings'] ) && is_array( $raw['mappings'] ) ) {
		$connections = $raw['mappings'];
	}
	if ( empty( $connections ) ) {
		return null;
	}
	$c = reset( $connections );
	if ( ! is_array( $c ) ) {
		return null;
	}
	$ps = ( ! empty( $c['provider_settings'] ) && is_array( $c['provider_settings'] ) ) ? $c['provider_settings'] : $c;

	$email = sanitize_email( (string) ( $ps['sender_email'] ?? $ps['from_email'] ?? '' ) );
	if ( '' === $email ) {
		return null;
	}
	return array(
		'email'        => $email,
		'name'         => sanitize_text_field( (string) ( $ps['sender_name'] ?? $ps['from_name'] ?? '' ) ),
		'reply_to'     => sanitize_email( (string) ( $ps['reply_to'] ?? '' ) ),
		'forced_email' => wi_mail_fluentsmtp_flag_is_yes( $ps['force_from_email'] ?? null ),
		'forced_name'  => wi_mail_fluentsmtp_flag_is_yes( $ps['force_from_name'] ?? null ),
	);
}

/**
 * FluentSMTP stores boolean-like toggles as the string 'yes'/'no', not PHP bools.
 *
 * @param mixed $value Raw stored value.
 * @return bool
 */
function wi_mail_fluentsmtp_flag_is_yes( $value ) {
	if ( is_bool( $value ) ) {
		return $value;
	}
	return 'yes' === $value || '1' === $value || 1 === $value;
}

/**
 * Read Post SMTP (Postman) sender identity.
 *
 * Force flags are Post SMTP's own option keys, verbatim (checked against the plugin
 * source, not guessed): PostmanOptions::PREVENT_MESSAGE_SENDER_EMAIL_OVERRIDE =
 * 'prevent_sender_email_override' and PREVENT_MESSAGE_SENDER_NAME_OVERRIDE =
 * 'prevent_sender_name_override' (post-smtp 4.0.2, Postman/PostmanOptions.php:111-112,
 * read by isPluginSenderEmailEnforced()/isPluginSenderNameEnforced() and applied in
 * Postman/Phpmailer/PostsmtpMailer.php). The sender identity lives under the same
 * 'postman_options' option as 'sender_email'/'sender_name'. The former keys
 * ('forced_sender_email', 'forced_sender', 'forced_sender_name') do not exist in the
 * plugin and were never set, so the forced-sender barrier never fired for Post SMTP.
 *
 * Post SMTP sends through one of two paths, and they do not force the same field:
 *
 *  - The PHPMailer path (Mailer Type "PHPMailer" with the SMTP transport) forces the From
 *    name together with the From address: its phpmailer_init callback runs
 *    `if ( isPluginSenderEmailEnforced() ) setFrom( sender_email, sender_name )`
 *    (post-smtp 4.0.2, Postman/Phpmailer/PostsmtpMailer.php), so the NAME is forced exactly
 *    when the ADDRESS is and prevent_sender_name_override is not consulted.
 *  - The mode that takes over wp_mail (and a non-SMTP transport in the PHPMailer path)
 *    enforces address and name independently, each on its own flag
 *    (Postman/Postman-Mail/PostmanMessage.php, applyFilters()).
 *
 * The visible From identity must show the name the active path really puts on the mail, so
 * `forced_name` reflects the active path. The plain-text barrier keeps its own, conservative
 * value `forced_name_for_gate` (either flag on) and is not affected by this.
 *
 * @return array{email:string,name:string,reply_to:string,forced_email:bool,forced_name:bool,forced_name_for_gate:bool}|null
 */
function wi_mail_read_delivery_connection_identity_post_smtp() {
	$raw = get_option( 'postman_options', array() );
	if ( ! is_array( $raw ) ) {
		return null;
	}
	$email = sanitize_email( (string) ( $raw['sender_email'] ?? $raw['envelope_sender'] ?? '' ) );
	if ( '' === $email ) {
		return null;
	}
	$email_forced = ! empty( $raw['prevent_sender_email_override'] );
	$name_forced  = ! empty( $raw['prevent_sender_name_override'] );
	// Which path is active decides how the name is forced. The PHPMailer path registers its
	// setFrom() callback only for Mailer Type "PHPMailer" (option 'smtp_mailers') with the
	// SMTP transport (option 'transport_type'; Postman/Postman.php:145 and
	// PostsmtpMailer::hooks()); everywhere else the name is forced on its own flag alone.
	$setfrom_path          = ( 'phpmailer' === (string) ( $raw['smtp_mailers'] ?? '' ) )
		&& ( 'smtp' === (string) ( $raw['transport_type'] ?? 'smtp' ) );
	$name_forced_effective = $setfrom_path ? $email_forced : $name_forced;
	// The plain-text barrier treats a mail as unidentifiable as soon as either flag is on
	// (the name may be out of our hands) — its own, conservative value, unchanged here.
	$name_forced_for_gate = $name_forced || $email_forced;
	return array(
		'email'                => $email,
		'name'                 => sanitize_text_field( (string) ( $raw['sender_name'] ?? '' ) ),
		'reply_to'             => sanitize_email( (string) ( $raw['reply_to'] ?? '' ) ),
		'forced_email'         => $email_forced,
		'forced_name'          => $name_forced_effective,
		'forced_name_for_gate' => $name_forced_for_gate,
	);
}

/**
 * Active mail delivery plugin connection identity (read-only registry).
 *
 * @return array{email:string,name:string,reply_to:string,forced_email:bool,forced_name:bool,forced_name_for_gate?:bool}|null
 */
function wi_mail_read_delivery_connection_identity() {
	$slug = '';
	if ( function_exists( 'wi_preflight_detect_mail_delivery_plugin' ) ) {
		$detected = wi_preflight_detect_mail_delivery_plugin();
		if ( is_array( $detected ) && ! empty( $detected['found'] ) ) {
			$slug = strtolower( (string) ( $detected['slug'] ?? '' ) );
		}
	}
	if ( '' === $slug ) {
		$active = get_option( 'active_plugins', array() );
		if ( is_array( $active ) ) {
			foreach ( $active as $plugin_file ) {
				$lower = strtolower( (string) $plugin_file );
				if ( preg_match( '/suremail|wp-mail-smtp|fluent-smtp|post-smtp|postman-smtp/i', $lower ) ) {
					$slug = $lower;
					break;
				}
			}
		}
	}
	if ( '' === $slug ) {
		return null;
	}
	if ( false !== strpos( $slug, 'suremail' ) ) {
		return wi_mail_read_delivery_connection_identity_suremail();
	}
	if ( false !== strpos( $slug, 'wp-mail-smtp' ) ) {
		return wi_mail_read_delivery_connection_identity_wp_mail_smtp();
	}
	if ( false !== strpos( $slug, 'fluent' ) ) {
		return wi_mail_read_delivery_connection_identity_fluentsmtp();
	}
	if ( false !== strpos( $slug, 'post-smtp' ) || false !== strpos( $slug, 'postman' ) ) {
		return wi_mail_read_delivery_connection_identity_post_smtp();
	}
	return null;
}

/**
 * Effective From after filters + delivery connection merge (plugin-agnostic).
 *
 * @return array{email:string,name:string,reply_to:string}
 */
function wi_mail_resolve_effective_from() {
	wi_mail_migrate_legacy_from_identity_once();
	$seed_email      = wi_mail_get_from_email();
	$seed_name       = wi_mail_get_from_name();
	$email           = sanitize_email( apply_filters( 'wp_mail_from', $seed_email ) );
	$name            = sanitize_text_field( apply_filters( 'wp_mail_from_name', $seed_name ) );
	if ( '' === $email ) {
		$email = sanitize_email( get_option( 'admin_email' ) );
	}
	if ( '' === $name ) {
		$name = wp_specialchars_decode( get_bloginfo( 'name', 'display' ), ENT_QUOTES );
	}
	$reply    = wi_mail_get_reply_to();
	$delivery = wi_mail_read_delivery_connection_identity();
	if ( is_array( $delivery ) ) {
		$delivery_email = sanitize_email( (string) ( $delivery['email'] ?? '' ) );
		$delivery_name  = sanitize_text_field( (string) ( $delivery['name'] ?? '' ) );
		if ( ! empty( $delivery['forced_email'] ) && '' !== $delivery_email ) {
			$email = $delivery_email;
		}
		if ( ! empty( $delivery['forced_name'] ) && '' !== $delivery_name ) {
			$name = $delivery_name;
		}
	}
	$from = array(
		'email'    => $email,
		'name'     => $name,
		'reply_to' => $reply,
	);
	$from = apply_filters( 'wi_mail_effective_from', $from );
	if ( ! is_array( $from ) ) {
		$from = array(
			'email'    => $email,
			'name'     => $name,
			'reply_to' => $reply,
		);
	}
	return array(
		'email'    => sanitize_email( (string) ( $from['email'] ?? $email ) ),
		'name'     => sanitize_text_field( (string) ( $from['name'] ?? $name ) ),
		'reply_to' => sanitize_email( (string) ( $from['reply_to'] ?? $reply ) ),
	);
}

/**
 * Notice data when an active mail delivery plugin forces the From identity.
 *
 * @return array{label:string,settings_url:string,force_name:bool,force_email:bool}|null Null when nothing forces the sender.
 */
function wi_mail_effective_from_override_notice() {
	$delivery = wi_mail_read_delivery_connection_identity();
	if ( ! is_array( $delivery ) ) {
		return null;
	}
	$force_email = ! empty( $delivery['forced_email'] ) && '' !== sanitize_email( (string) ( $delivery['email'] ?? '' ) );
	$force_name  = ! empty( $delivery['forced_name'] ) && '' !== trim( (string) ( $delivery['name'] ?? '' ) );
	if ( ! $force_email && ! $force_name ) {
		return null;
	}
	$plugin = function_exists( 'wi_preflight_detect_mail_delivery_plugin' ) ? wi_preflight_detect_mail_delivery_plugin() : array();
	$label  = ( is_array( $plugin ) && ! empty( $plugin['label'] ) ) ? (string) $plugin['label'] : __( 'A mail plugin', 'webinar-ignition' );
	$url    = ( is_array( $plugin ) && ! empty( $plugin['settings_url'] ) ) ? (string) $plugin['settings_url'] : '';
	return array(
		'label'        => $label,
		'settings_url' => $url,
		'force_name'   => $force_name,
		'force_email'  => $force_email,
	);
}

/**
 * Identity fingerprint for drift detection: effective From email only (matches "Currently sending as").
 *
 * @return string
 */
function wi_mail_identity_fingerprint() {
	$from = wi_mail_resolve_effective_from();
	return md5( strtolower( (string) $from['email'] ) );
}


/**
 * Option key for in-flight reminder send claim (live bulk + evergreen per lead).
 *
 * @param string $scope       live|eg.
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Evergreen lead row ID (0 for live bulk).
 * @param int    $slot        Notification slot 1-5.
 * @return string
 */
function wi_mail_send_claim_option_key( $scope, $campaign_id, $lead_id, $slot ) {
	return 'wi_mcl_' . sanitize_key( (string) $scope ) . '_' . absint( $campaign_id ) . '_' . absint( $lead_id ) . '_' . absint( $slot );
}

/**
 * @return int
 */
function wi_mail_send_claim_ttl_sec() {
	return max( 300, (int) apply_filters( 'wi_mail_send_claim_ttl_sec', 2 * HOUR_IN_SECONDS ) );
}

/**
 * Atomically claim a reminder wave (prevents parallel cron/AS duplicate sends).
 *
 * @param string $scope       live|eg.
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID (0 for live bulk).
 * @param int    $slot        Slot 1-5.
 * @return bool True when this process owns the claim.
 */
function wi_mail_try_claim_send( $scope, $campaign_id, $lead_id, $slot ) {
	$key      = wi_mail_send_claim_option_key( $scope, $campaign_id, $lead_id, $slot );
	$existing = get_option( $key, false );
	if ( false !== $existing ) {
		$ts = (int) $existing;
		if ( $ts > 0 && ( time() - $ts ) < wi_mail_send_claim_ttl_sec() ) {
			return false;
		}
		delete_option( $key );
	}
	return (bool) add_option( $key, time(), '', 'no' );
}

/**
 * @param string $scope       live|eg.
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID (0 for live bulk).
 * @param int    $slot        Slot 1-5.
 */
function wi_mail_release_send_claim( $scope, $campaign_id, $lead_id, $slot ) {
	delete_option( wi_mail_send_claim_option_key( $scope, $campaign_id, $lead_id, $slot ) );
}

/**
 * @param int $campaign_id Campaign ID.
 * @param int $num         Slot 1-5.
 * @return bool
 */
function wi_mail_try_claim_live_notif( $campaign_id, $num ) {
	return wi_mail_try_claim_send( 'live', $campaign_id, 0, $num );
}

/**
 * @param int $campaign_id Campaign ID.
 * @param int $num         Slot 1-5.
 */
function wi_mail_release_live_notif_claim( $campaign_id, $num ) {
	wi_mail_release_send_claim( 'live', $campaign_id, 0, $num );
}

/**
 * @param int $campaign_id Campaign ID.
 * @param int $lead_id     Evergreen lead row ID.
 * @param int $num         Slot 1-5.
 * @return bool
 */
function wi_mail_try_claim_evergreen_notif( $campaign_id, $lead_id, $num ) {
	return wi_mail_try_claim_send( 'eg', $campaign_id, $lead_id, $num );
}

/**
 * @param int $campaign_id Campaign ID.
 * @param int $lead_id     Evergreen lead row ID.
 * @param int $num         Slot 1-5.
 */
function wi_mail_release_evergreen_notif_claim( $campaign_id, $lead_id, $num ) {
	wi_mail_release_send_claim( 'eg', $campaign_id, $lead_id, $num );
}

/**
 * @param int    $campaign_id Campaign ID.
 * @param string $scope       live|eg.
 * @param int    $slot        Slot 1-5.
 * @param int    $lead_id     Lead ID for evergreen.
 * @param int    $log_const   WebinarIgnition_Logs constant.
 */
function wi_mail_log_send_claim_skip( $campaign_id, $scope, $slot, $lead_id = 0, $log_const = null ) {
	if ( ! class_exists( 'WebinarIgnition_Logs' ) ) {
		return;
	}
	if ( null === $log_const ) {
		$log_const = ( 'eg' === $scope ) ? WebinarIgnition_Logs::AUTO_EMAIL : WebinarIgnition_Logs::LIVE_EMAIL;
	}
	$wi_title = function_exists( 'webinarignition_prettifyNotificationTitle' )
		? webinarignition_prettifyNotificationTitle( (int) $slot )
		: 'Reminder #' . (int) $slot;
	$wi_msg = sprintf(
		/* translators: 1: reminder title, 2: scope (live|eg), 3: lead id or bulk. */
		__( '%1$s skipped: send already in progress (%2$s, lead %3$d).', 'webinar-ignition' ),
		$wi_title,
		$scope,
		(int) $lead_id
	);
	WebinarIgnition_Logs::add( $wi_msg, (int) $campaign_id, $log_const );
}

/**
 * Transient option key for in-flight notification send tally (batch chunks).
 *
 * @param int $campaign_id Campaign ID.
 * @param int $num         Notification slot 1-5.
 * @return string
 */
function wi_mail_notif_tally_option_key( $campaign_id, $num ) {
	return 'wi_mail_notif_tally_' . absint( $campaign_id ) . '_' . absint( $num );
}

/**
 * Reset per-wave send tally (start of notification send).
 *
 * @param int $campaign_id Campaign ID.
 * @param int $num         Notification slot.
 */
function wi_mail_notif_tally_reset( $campaign_id, $num ) {
	delete_option( wi_mail_notif_tally_option_key( $campaign_id, $num ) );
}

/**
 * Record one recipient send attempt.
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $num         Notification slot.
 * @param bool   $ok          wp_mail succeeded.
 * @param string $error       Optional error message.
 */
function wi_mail_notif_tally_add( $campaign_id, $num, $ok, $error = '' ) {
	$key = wi_mail_notif_tally_option_key( $campaign_id, $num );
	$row = get_option( $key, array() );
	if ( ! is_array( $row ) ) {
		$row = array();
	}
	if ( ! isset( $row['sent_ok'] ) ) {
		$row['sent_ok'] = 0;
	}
	if ( ! isset( $row['sent_fail'] ) ) {
		$row['sent_fail'] = 0;
	}
	if ( $ok ) {
		$row['sent_ok']++;
	} else {
		$row['sent_fail']++;
		if ( '' !== (string) $error && function_exists( 'wi_mail_wave_sanitize_error' ) ) {
			$row['last_error'] = wi_mail_wave_sanitize_error( $error );
		} elseif ( '' !== (string) $error ) {
			$row['last_error'] = wp_strip_all_tags( (string) $error );
		}
	}
	update_option( $key, $row, false );
}

/**
 * Record what one send pass deliberately left out (#A1463).
 *
 * The send loop is the only place that knows why a registrant was passed over: bounced,
 * unreachable, paused by the draft hold, or unsubscribed. Counting it there and carrying the
 * number in the wave tally keeps the guard from mistaking a deliberate omission for a loss —
 * and costs one option write per pass instead of one per recipient.
 *
 * @param int  $campaign_id     Campaign ID.
 * @param int  $num             Slot 1-5.
 * @param int  $skipped         Recipients deliberately left out in this pass.
 * @param bool $stopped_at_live Reminder #3 stopped because the webinar had started.
 */
function wi_mail_notif_tally_note_pass( $campaign_id, $num, $skipped, $stopped_at_live = false ) {
	$key = wi_mail_notif_tally_option_key( $campaign_id, $num );
	$row = get_option( $key, array() );
	if ( ! is_array( $row ) ) {
		$row = array();
	}
	$row['skipped']  = ( isset( $row['skipped'] ) ? (int) $row['skipped'] : 0 ) + max( 0, (int) $skipped );
	$row['measured'] = 1;
	if ( $stopped_at_live ) {
		$row['stopped_at_live'] = 1;
	}
	update_option( $key, $row, false );
}

/**
 * Canonical live schedule fingerprint for per-lead mail dedup.
 *
 * @param object $webinar_data Campaign data.
 * @return string
 */
function wi_mail_live_schedule_fingerprint( $webinar_data ) {
	if ( ! is_object( $webinar_data ) ) {
		return '';
	}
	if ( ! empty( $webinar_data->webinar_event_start_gmt ) ) {
		return (string) $webinar_data->webinar_event_start_gmt;
	}
	if ( function_exists( 'wi_mail_notif_live_start_ts' ) ) {
		$ts = wi_mail_notif_live_start_ts( $webinar_data );
		if ( null !== $ts ) {
			return (string) $ts;
		}
	}
	$date = isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '';
	$time = isset( $webinar_data->webinar_start_time ) ? (string) $webinar_data->webinar_start_time : '';
	return $date . '|' . $time;
}

/**
 * Fingerprint for one live notification slot + current schedule.
 *
 * @param object $webinar_data Campaign data.
 * @param int    $num          Slot 1-5.
 * @return string
 */
function wi_mail_live_notif_fingerprint( $webinar_data, $num ) {
	$num = (int) $num;
	$base = wi_mail_live_schedule_fingerprint( $webinar_data );
	$date = isset( $webinar_data->{"email_notiff_date_{$num}"} ) ? (string) $webinar_data->{"email_notiff_date_{$num}"} : '';
	$time = isset( $webinar_data->{"email_notiff_time_{$num}"} ) ? (string) $webinar_data->{"email_notiff_time_{$num}"} : '';
	$notif_ts = function_exists( 'wi_mail_notif_slot_notif_ts' ) ? wi_mail_notif_slot_notif_ts( $webinar_data, $num ) : null;
	return $base . '|' . $date . '|' . $time . '|slot' . $num . '|' . ( null !== $notif_ts ? (string) $notif_ts : '' );
}

/**
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 * @return string
 */
function wi_mail_lead_live_sent_option_key( $campaign_id, $lead_id, $mail_key ) {
	return 'wi_lms_' . absint( $campaign_id ) . '_' . absint( $lead_id ) . '_' . sanitize_key( (string) $mail_key );
}

/**
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 * @param string $fingerprint Schedule fingerprint.
 * @return bool
 */
function wi_mail_lead_live_was_sent( $campaign_id, $lead_id, $mail_key, $fingerprint ) {
	$campaign_id = absint( $campaign_id );
	$lead_id     = absint( $lead_id );
	$fingerprint = (string) $fingerprint;
	if ( $campaign_id < 1 || $lead_id < 1 || '' === $fingerprint ) {
		return false;
	}
	$stored = get_option( wi_mail_lead_live_sent_option_key( $campaign_id, $lead_id, $mail_key ), '' );
	return (string) $stored === $fingerprint;
}

/**
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 * @param string $fingerprint Schedule fingerprint.
 */
function wi_mail_lead_live_mark_sent( $campaign_id, $lead_id, $mail_key, $fingerprint ) {
	$campaign_id = absint( $campaign_id );
	$lead_id     = absint( $lead_id );
	$fingerprint = (string) $fingerprint;
	if ( $campaign_id < 1 || $lead_id < 1 || '' === $fingerprint ) {
		return;
	}
	update_option( wi_mail_lead_live_sent_option_key( $campaign_id, $lead_id, $mail_key ), $fingerprint, false );
}

/**
 * Short (5-min) per-lead mail window, durable across cache flushes.
 *
 * #B1-R2: on a same-email re-registration the lead row is reused (stable ID) instead of being
 * re-inserted, so the option-backed per-lead marks below survive unchanged and would permanently
 * suppress the live signup + admin notice on every later pass. The rearm on the reuse branch
 * clears those PERMANENT marks so the channel flow fires them again like a new lead — and this
 * short window is what keeps a rapid double-submit from sending the mail twice in the gap.
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 * @return string
 */
function wi_mail_lead_live_short_key( $campaign_id, $lead_id, $mail_key ) {
	return 'wi_lmshort_' . absint( $campaign_id ) . '_' . absint( $lead_id ) . '_' . sanitize_key( (string) $mail_key );
}

/**
 * Whether a mail with this key was just sent (within the short window) for this lead.
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 * @return bool
 */
function wi_mail_lead_live_short_is_blocked( $campaign_id, $lead_id, $mail_key ) {
	if ( ! function_exists( 'wi_durable_mark_get' ) ) {
		return false;
	}
	return (bool) wi_durable_mark_get( wi_mail_lead_live_short_key( $campaign_id, $lead_id, $mail_key ) );
}

/**
 * Open the short window (call before/at the send so a concurrent double-submit is blocked).
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 */
function wi_mail_lead_live_short_mark( $campaign_id, $lead_id, $mail_key ) {
	if ( ! function_exists( 'wi_durable_mark_set' ) ) {
		return;
	}
	wi_durable_mark_set( wi_mail_lead_live_short_key( $campaign_id, $lead_id, $mail_key ), 1, 5 * MINUTE_IN_SECONDS );
}

/**
 * Close the short window again (call when the send actually failed, so a retry can send).
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $lead_id     Lead ID.
 * @param string $mail_key    Short mail key.
 */
function wi_mail_lead_live_short_clear( $campaign_id, $lead_id, $mail_key ) {
	if ( ! function_exists( 'wi_durable_mark_delete' ) ) {
		return;
	}
	wi_durable_mark_delete( wi_mail_lead_live_short_key( $campaign_id, $lead_id, $mail_key ) );
}

/**
 * Re-arm the per-lead mail dedup marks for a same-email re-registration (lead reuse).
 *
 * The marks cleared here are exactly the permanent option rows that otherwise keep the live
 * signup ('registration'), the admin notice ('admin_notice_live'/'admin_notice_eg') and the
 * evergreen confirmation ('registration_eg') silent forever once the lead ID becomes stable
 * under B1 reuse. Clearing them — only for THIS campaign + THIS lead — lets the channel flow
 * that runs right after the reuse branch fire those mails again, as if the lead were new. The
 * 15-min 'wi_eg_signup_sent_{lead_id}' transient (the second evergreen guard) is dropped too,
 * so a later re-registration — even on the same slot, where the 'registration_eg' fingerprint
 * is unchanged — gets its confirmation again. The 5-min / fingerprint guards for the running
 * request are never removed here; the short window above and the evergreen 5-min dup lock
 * ('wi_eg_lead_email_cb_*') keep a rapid double-click from sending twice.
 *
 * @param int $campaign_id Campaign ID.
 * @param int $lead_id     Lead ID.
 */
function wi_mail_lead_reuse_rearm( $campaign_id, $lead_id ) {
	$campaign_id = absint( $campaign_id );
	$lead_id     = absint( $lead_id );
	if ( $campaign_id < 1 || $lead_id < 1 ) {
		return;
	}
	foreach ( array( 'registration', 'admin_notice_live', 'admin_notice_eg', 'registration_eg' ) as $wi_key ) {
		delete_option( wi_mail_lead_live_sent_option_key( $campaign_id, $lead_id, $wi_key ) );
	}
	// #B1-R3: the 15-min 'wi_eg_signup_sent_{lead_id}' transient is keyed by lead ID only (not by
	// slot/fingerprint), so it would suppress the evergreen confirmation even on a NEW slot within
	// that window — and on the SAME slot the 'registration_eg' mark above needs this gone too.
	delete_transient( 'wi_eg_signup_sent_' . $lead_id );
}

/**
 * Recipients that carry a per-lead delivery mark for this slot and this schedule.
 *
 * #A1463: the wave tally lives in one option that is reset per run, so it can only ever tell
 * what the last pass did. The per-lead marks written by wi_mail_lead_live_mark_sent() are one
 * row per served recipient and survive every reset, which makes them the only count that is
 * proof rather than bookkeeping. One indexed prefix lookup, memoized per request.
 *
 * @param int    $campaign_id Campaign ID.
 * @param int    $num         Slot 1-5.
 * @param string $fingerprint Schedule fingerprint of that slot.
 * @return int
 */
function wi_mail_lead_live_sent_count( $campaign_id, $num, $fingerprint ) {
	$campaign_id = absint( $campaign_id );
	$num         = (int) $num;
	$fingerprint = (string) $fingerprint;
	if ( $campaign_id < 1 || $num < 1 || $num > 5 || '' === $fingerprint ) {
		return 0;
	}
	static $cache = array();
	$cache_key = $campaign_id . ':' . $num . ':' . md5( $fingerprint );
	if ( ! array_key_exists( $cache_key, $cache ) ) {
		global $wpdb;
		$like = $wpdb->esc_like( 'wi_lms_' . $campaign_id . '_' ) . '%' . $wpdb->esc_like( '_notif_' . $num );
		$cache[ $cache_key ] = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value = %s", $like, $fingerprint )
		);
	}
	return $cache[ $cache_key ];
}

function wi_mail_finalize_notification_slot( $campaign_id, $num, $webinar_data = null ) {
	$campaign_id = absint( $campaign_id );
	$num         = absint( $num );
	if ( $campaign_id < 1 || $num < 1 || $num > 5 ) {
		return $webinar_data;
	}

	$key = wi_mail_notif_tally_option_key( $campaign_id, $num );
	$row = get_option( $key, array() );
	if ( ! is_array( $row ) ) {
		$row = array();
	}
	$sent_ok         = isset( $row['sent_ok'] ) ? (int) $row['sent_ok'] : 0;
	$sent_fail       = isset( $row['sent_fail'] ) ? (int) $row['sent_fail'] : 0;
	$last_error      = isset( $row['last_error'] ) ? (string) $row['last_error'] : '';
	$skipped         = isset( $row['skipped'] ) ? (int) $row['skipped'] : 0;
	$stopped_at_live = ! empty( $row['stopped_at_live'] );
	$measured        = ! empty( $row['measured'] );
	if ( $sent_ok > 0 || $sent_fail > 0 ) {
		delete_option( $key );
	}

	if ( ! is_object( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
		$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
	}
	if ( ! is_object( $webinar_data ) ) {
		return $webinar_data;
	}

	if ( $sent_ok > 0 ) {
		$webinar_data->{"email_notiff_sent_at_{$num}"}    = time();
		$webinar_data->{"email_notiff_sent_count_{$num}"} = $sent_ok;
		$webinar_data->{"email_notiff_status_{$num}"}     = 'sent';
		if ( function_exists( 'wi_mail_notif_fail_reason_key' ) ) {
			$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = '';
		}
		if ( function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
			$webinar_data->{"email_notiff_sent_fingerprint_{$num}"} = wi_mail_live_notif_fingerprint( $webinar_data, $num );
		}
	} elseif ( $sent_fail > 0 ) {
		$webinar_data->{"email_notiff_last_error_{$num}"} = $last_error;
		$webinar_data->{"email_notiff_status_{$num}"}     = 'failed';
		if ( function_exists( 'wi_mail_notif_fail_reason_key' ) ) {
			$webinar_data->{ wi_mail_notif_fail_reason_key( $num ) } = 'error';
		}
	}

	if ( $sent_fail > 0 && '' !== $last_error ) {
		$webinar_data->{"email_notiff_last_error_{$num}"} = $last_error;
	}

	// #A1463 silent-loss guard, and it only speaks when it was actually watching.
	//
	// The standard road for live reminders is one Action Scheduler job per recipient
	// (wi_mail_send_live_notif_single() -> webinarignition_send_email( …, $lead_id )), and that road
	// never walks the recipient loop that counts deliberate omissions. So on a real installation
	// $skipped would always arrive as 0 — indistinguishable from "nobody was left out". Judging a
	// gap on that would paint healthy campaigns red: every bounced address would look like a loss.
	//
	// Hence the explicit mark. No mark, no snapshot, no warning, no log line. The wave is described
	// truthfully and simply not judged. The same gate keeps single-recipient sends (the hot-but-blind
	// follow-up, which finalises once per recipient) from overwriting a wave snapshot 200 times.
	$is_evergreen = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
	if ( $sent_ok > 0 && ! $is_evergreen ) {
		global $wpdb;
		$leads_table = $wpdb->prefix . 'webinarignition_leads';
		// Written on every road, including the per-recipient one, because it only ever DESCRIBES:
		// the highest lead that existed when this slot closed is what lets a later read say "two of
		// them signed up after the reminder went out". Without it the host is left with the bare
		// "1 of 3" that started this whole affair. It opens nothing — the verdict still hangs on
		// the measured mark alone.
		$webinar_data->{"email_notiff_eligible_max_id_{$num}"} = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ID) FROM {$leads_table} WHERE app_id = %d", $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $measured ) {
			$registrants = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$leads_table} WHERE app_id = %d AND email_bounced = 0", $campaign_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$webinar_data->{"email_notiff_skipped_count_{$num}"}    = $skipped;
			$webinar_data->{"email_notiff_stopped_at_live_{$num}"}  = $stopped_at_live ? 1 : 0;
			$webinar_data->{"email_notiff_skipped_measured_{$num}"} = 1;
			$served = $sent_ok;
			if ( function_exists( 'wi_mail_live_notif_fingerprint' ) ) {
				$proof_cnt = wi_mail_lead_live_sent_count( $campaign_id, $num, wi_mail_live_notif_fingerprint( $webinar_data, $num ) );
				if ( $proof_cnt > $served ) {
					$served = $proof_cnt;
					$webinar_data->{"email_notiff_sent_count_{$num}"} = $proof_cnt;
				}
			}
			$unaccounted = $registrants - $served - $skipped;
			if ( $unaccounted > 0 && ! $stopped_at_live && class_exists( 'WebinarIgnition_Logs' ) ) {
				WebinarIgnition_Logs::add(
					sprintf(
						/* translators: 1: reminder number, 2: recipients served, 3: registrants at that moment, 4: recipients without a delivery record. */
						__( 'Reminder #%1$d finished: %2$d of %3$d registrants served, %4$d without a delivery record.', 'webinar-ignition' ),
						$num,
						$served,
						$registrants,
						$unaccounted
					),
					$campaign_id,
					WebinarIgnition_Logs::LIVE_EMAIL
				);
			}
		}
	}

	update_option( 'webinarignition_campaign_' . $campaign_id, $webinar_data );
	return $webinar_data;
}


/**
 * Default admin email for registration notices (current user, else site admin).
 *
 * @return string
 */
function wi_registration_notice_default_admin_email() {
	$user = wp_get_current_user();
	if ( $user && $user->ID && is_email( $user->user_email ) ) {
		return sanitize_email( $user->user_email );
	}
	$admin = get_option( 'admin_email' );
	return is_email( $admin ) ? sanitize_email( $admin ) : '';
}

/**
 * Parse comma-separated registration notice recipients.
 *
 * @param string $raw                 Stored value.
 * @param bool   $fallback_to_admin   Use current/site admin when empty.
 * @return string[]
 */
function wi_registration_notice_parse_emails( $raw, $fallback_to_admin = false ) {
	$emails = array();
	if ( is_string( $raw ) && '' !== trim( $raw ) ) {
		$parts = preg_split( '/\s*,\s*/', trim( $raw ) );
		if ( is_array( $parts ) ) {
			foreach ( $parts as $part ) {
				$part = sanitize_email( trim( (string) $part ) );
				if ( '' !== $part && is_email( $part ) ) {
					$emails[] = $part;
				}
			}
		}
	}
	$emails = array_values( array_unique( $emails ) );
	if ( empty( $emails ) && $fallback_to_admin ) {
		$default = wi_registration_notice_default_admin_email();
		if ( '' !== $default ) {
			$emails[] = $default;
		}
	}
	return $emails;
}

/**
 * Whether registration admin notices are enabled for a campaign.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_registration_notice_is_enabled( $webinar_data ) {
	return is_object( $webinar_data )
		&& ! empty( $webinar_data->get_registration_notices_state )
		&& 'show' === (string) $webinar_data->get_registration_notices_state;
}

/**
 * Resolved recipient list for a campaign.
 *
 * @param object|null $webinar_data        Campaign object.
 * @param bool        $fallback_to_admin   Use current/site admin when empty.
 * @return string[]
 */
function wi_registration_notice_recipients_for_campaign( $webinar_data, $fallback_to_admin = true ) {
	$raw = '';
	if ( is_object( $webinar_data ) && isset( $webinar_data->registration_notice_email ) ) {
		$raw = (string) $webinar_data->registration_notice_email;
	}
	return wi_registration_notice_parse_emails( $raw, $fallback_to_admin );
}

/**
 * Comma-separated recipients for wp_mail $to.
 *
 * @param object|null $webinar_data        Campaign object.
 * @param bool        $fallback_to_admin   Use current/site admin when empty.
 * @return string
 */
function wi_registration_notice_recipients_string( $webinar_data, $fallback_to_admin = true ) {
	$emails = wi_registration_notice_recipients_for_campaign( $webinar_data, $fallback_to_admin );
	return empty( $emails ) ? '' : implode( ', ', $emails );
}

/**
 * Whether an admin registration notice can be sent.
 *
 * @param object|null $webinar_data Campaign object.
 * @return bool
 */
function wi_registration_notice_can_send( $webinar_data ) {
	if ( ! wi_registration_notice_is_enabled( $webinar_data ) ) {
		return false;
	}
	return '' !== wi_registration_notice_recipients_string( $webinar_data, true );
}

/**
 * Value for the Notification Email admin field.
 *
 * @param object|null $webinar_data Campaign object.
 * @return string
 */
function wi_registration_notice_display_value( $webinar_data ) {
	$raw = '';
	if ( is_object( $webinar_data ) && isset( $webinar_data->registration_notice_email ) ) {
		$raw = trim( (string) $webinar_data->registration_notice_email );
	}
	if ( '' !== $raw ) {
		return implode( ', ', wi_registration_notice_parse_emails( $raw, false ) );
	}
	if ( wi_registration_notice_is_enabled( $webinar_data ) ) {
		return wi_registration_notice_default_admin_email();
	}
	return '';
}

/**
 * Normalize stored registration notice email on campaign save.
 *
 * @param object $webinar_data Campaign object.
 * @return object
 */
function wi_registration_notice_normalize_campaign_setting( $webinar_data ) {
	if ( ! is_object( $webinar_data ) || ! wi_registration_notice_is_enabled( $webinar_data ) ) {
		return $webinar_data;
	}
	$raw = isset( $webinar_data->registration_notice_email ) ? trim( (string) $webinar_data->registration_notice_email ) : '';
	$emails = wi_registration_notice_parse_emails( $raw, true );
	$webinar_data->registration_notice_email = empty( $emails ) ? '' : implode( ', ', $emails );
	return $webinar_data;
}
