<?php
/**
 * Security baseline: CSP for the fixed set of inline head/init scripts,
 * plus hardening headers (spec §16b; review SEC06).
 *
 * Front-end only — wp-admin runs its own inline scripts and is excluded.
 * salt controls exactly which inline scripts exist (dark-mode/preferences
 * init + brand token vars), each stamped with salt_csp_nonce() as it is
 * printed. Once the page is complete, the nonce is replaced by the hashes of
 * the stamped elements, and that policy goes into the page itself as a
 * <meta> CSP right after <meta charset> (salt_insert_page_policy_meta()).
 * The HTTP header carries only directives a cache may replay across pages.
 * Of plugins' inline scripts, salt stamps only a few
 * it vouches for (the WP Consent API's settings, core's speculation rules,
 * Breeze's prefetch settings); sites that add plugins with other inline
 * scripts adjust via the 'salt_csp_policy' filter (priority band 20+) or
 * their child theme (docs/HOSTING.md).
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The per-request CSP nonce (stable within a request).
 *
 * @return string
 */
function salt_csp_nonce(): string {
	static $nonce = null;

	if ( null === $nonce ) {
		$nonce = rtrim( strtr( base64_encode( random_bytes( 18 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard CSP nonce encoding, not obfuscation.
	}

	return $nonce;
}

/**
 * The security headers salt ships (SEC06).
 *
 * Pure function → unit-testable; filter 'salt_csp_policy' adjusts the CSP
 * only. data: images are allowed for inline SVG favicons/placeholders;
 * everything else is same-origin. No third party appears here BY DESIGN
 * (PRIV01: the consent stub is fail-closed and nothing external loads).
 *
 * Given the finished page, the request's nonce in the filtered CSP is
 * replaced by the SHA-256 hashes of the page's inline <script> and <style>
 * elements that carry it (salt_csp_page_hashes()), in the directives of
 * their kind and dropped from any other. The policy then depends only on
 * the page's content: two renders of the same page get the same policy, and
 * a nonce read from a cached copy allows nothing.
 *
 * @param string|null $page The finished page's HTML, or null before it exists.
 * @return array<string,string> Header name => value.
 */
function salt_security_headers( ?string $page = null ): array {
	$nonce = salt_csp_nonce();

	// The head's scriptless header style is printed without a nonce, so its
	// markup is the contract's (salt_output_header_noscript()): its hash allows it.
	$styles = "'self' 'nonce-{$nonce}'";
	if ( function_exists( 'salt_header_noscript_css' ) ) {
		$styles .= " 'sha256-" . base64_encode( hash( 'sha256', salt_header_noscript_css(), true ) ) . "'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A CSP hash source is base64 by definition.
	}
	if ( function_exists( 'salt_filter_noscript_css' ) ) {
		$styles .= " 'sha256-" . base64_encode( hash( 'sha256', salt_filter_noscript_css(), true ) ) . "'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A CSP hash source is base64 by definition.
	}

	// WordPress 7.2's admin bar draws core's icons as inline SVGs, and every
	// one that carries a style attribute carries style="fill: none"
	// (wp-includes/images/icon-library). style-src-attr allows that one value
	// by its hash and refuses every other style attribute. It holds no nonce,
	// so the page's policy keeps it as it is. A browser without style-src-attr
	// falls back to style-src, which has no 'unsafe-hashes', and refuses the
	// attribute as before.
	$icon_style = "'sha256-" . base64_encode( hash( 'sha256', 'fill: none', true ) ) . "'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A CSP hash source is base64 by definition.

	$csp = implode(
		'; ',
		array(
			"default-src 'self'",
			"script-src 'self' 'nonce-{$nonce}'",
			"style-src {$styles}",
			"style-src-attr 'unsafe-hashes' {$icon_style}",
			"img-src 'self' data:",
			"font-src 'self'",
			"connect-src 'self'",
			"object-src 'none'",
			"base-uri 'self'",
			"form-action 'self'",
			"frame-ancestors 'self'",
		)
	);

	$csp = (string) apply_filters( 'salt_csp_policy', $csp );
	salt_csp_warn_unsafe_inline( $csp );

	if ( null !== $page ) {
		$hashes     = salt_csp_page_hashes( $page );
		$kinds      = array(
			'script-src'      => 'script',
			'script-src-elem' => 'script',
			'style-src'       => 'style',
			'style-src-elem'  => 'style',
		);
		$directives = array();
		foreach ( explode( ';', $csp ) as $directive ) {
			$sources = preg_split( '/\s+/', trim( $directive ), -1, PREG_SPLIT_NO_EMPTY );
			if ( ! $sources ) {
				continue;
			}
			$kind = $kinds[ strtolower( $sources[0] ) ] ?? null;
			$out  = array();
			foreach ( $sources as $source ) {
				if ( "'nonce-{$nonce}'" !== $source ) {
					$out[] = $source;
				} elseif ( null !== $kind ) {
					array_push( $out, ...$hashes[ $kind ] );
				}
			}
			$directives[] = implode( ' ', array_unique( $out ) );
		}
		$csp = implode( '; ', $directives );
	}

	return array(
		'Content-Security-Policy' => $csp,
		'X-Content-Type-Options'  => 'nosniff',
		'Referrer-Policy'         => 'strict-origin-when-cross-origin',
		'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
	);
}

/**
 * Warn, at most once a request, when a 'salt_csp_policy' filter puts
 * 'unsafe-inline' in a script or style directive. It is kept: a site may
 * choose it. But a finished page's policy carries no nonce
 * (salt_security_headers()), and a browser ignores 'unsafe-inline' only
 * beside a nonce or hash, so on a page with no Salt inline element of that
 * kind it takes effect and allows every inline script or style there.
 *
 * @param string $csp The filtered policy.
 * @return void
 */
function salt_csp_warn_unsafe_inline( string $csp ): void {
	static $warned = false;
	if ( $warned ) {
		return;
	}

	$found = array();
	foreach ( explode( ';', strtolower( $csp ) ) as $directive ) {
		$sources = preg_split( '/\s+/', trim( $directive ), -1, PREG_SPLIT_NO_EMPTY );
		if ( $sources && in_array( $sources[0], array( 'script-src', 'script-src-elem', 'style-src', 'style-src-elem' ), true ) && in_array( "'unsafe-inline'", $sources, true ) ) {
			$found[] = $sources[0];
		}
	}

	if ( $found ) {
		$warned = true;
		salt_log( sprintf( "salt_csp_policy: 'unsafe-inline' in %s. Kept, but on pages with no Salt inline element of that kind it allows every inline script or style, since the page's policy carries no nonce.", implode( ', ', array_unique( $found ) ) ) );
	}
}

/**
 * The CSP hash sources of the page's inline <script> and <style> elements
 * that carry this request's nonce: the ones the theme printed or stamped
 * while the page was built. The nonce is new each request, so markup that
 * arrives with any other (or none), such as an injection that copied one
 * from a cached page, gets no hash. Each hash is of the element's text as a
 * browser reads it (newlines normalised, NUL replaced), as CSP defines.
 *
 * @param string $page The finished page's HTML.
 * @return array{script:string[],style:string[]} Hash sources, each once, in page order.
 */
function salt_csp_page_hashes( string $page ): array {
	$hashes = array(
		'script' => array(),
		'style'  => array(),
	);

	$processor = new WP_HTML_Tag_Processor( $page );
	while ( $processor->next_tag() ) {
		$kind = strtolower( (string) $processor->get_tag() );
		if ( ! isset( $hashes[ $kind ] ) || salt_csp_nonce() !== $processor->get_attribute( 'nonce' ) || null !== $processor->get_attribute( 'src' ) ) {
			continue;
		}
		$hashes[ $kind ][] = "'sha256-" . base64_encode( hash( 'sha256', $processor->get_modifiable_text(), true ) ) . "'"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A CSP hash source is base64 by definition.
	}

	return array_map( static fn( array $sources ): array => array_values( array_unique( $sources ) ), $hashes );
}

/**
 * Keep the inline policy in the document. A header's default-src would
 * independently govern scripts and styles even without script-src and
 * style-src, blocking everything the document authorises by hash. The
 * full meta policy still sets default-src, including its other fallbacks.
 *
 * @param string $policy Site policy after the child and integration filters.
 * @return string
 */
function salt_csp_header_policy( string $policy ): string {
	$kept = array();
	foreach ( explode( ';', $policy ) as $directive ) {
		$directive = trim( $directive );
		if ( '' === $directive || preg_match( '/^(?:default-src|(?:script|style)-src(?:-attr|-elem)?)(?:\s|$)/i', $directive ) || preg_match( "/'(?:nonce|sha256|sha384|sha512)-/i", $directive ) ) {
			continue;
		}
		$kept[] = $directive;
	}
	return implode( '; ', $kept );
}

/**
 * Send the headers on front-end requests, including HEAD and feeds.
 *
 * @return void
 */
function salt_send_security_headers(): void {
	if ( is_admin() || headers_sent() ) {
		return;
	}

	foreach ( salt_security_headers() as $name => $value ) {
		if ( 'Content-Security-Policy' === $name ) {
			$value = salt_csp_header_policy( $value );
		}
		header( $name . ': ' . $value );
	}
	salt_csp_sent( true );
}
add_action( 'send_headers', 'salt_send_security_headers' );

/**
 * Whether salt_send_security_headers() sent Salt's CSP in this request.
 *
 * salt_send_page_csp() only replaces a policy Salt sent. A child that
 * unhooks salt_send_security_headers() to drop the CSP or send its own
 * (a report-only trial, say) must not get an enforcing one at the end.
 *
 * @param bool|null $sent True to record that it was sent; null to read.
 * @return bool
 */
function salt_csp_sent( ?bool $sent = null ): bool {
	static $was_sent = false;

	if ( null !== $sent ) {
		$was_sent = $sent;
	}

	return $was_sent;
}

/**
 * The directives a <meta> CSP cannot carry. Browsers ignore frame-ancestors,
 * report-uri and sandbox in a meta policy (CSP3, "Enforcing multiple
 * policies"; "The <meta> element") and warn about each one, so the page's
 * own copy leaves them out. The header keeps them.
 *
 * @param string $csp A policy.
 * @return string The policy without those directives.
 */
function salt_csp_meta_policy( string $csp ): string {
	$kept = array();
	foreach ( explode( ';', $csp ) as $directive ) {
		$sources = preg_split( '/\s+/', trim( $directive ), -1, PREG_SPLIT_NO_EMPTY );
		if ( $sources && ! in_array( strtolower( $sources[0] ), array( 'frame-ancestors', 'report-uri', 'sandbox' ), true ) ) {
			$kept[] = implode( ' ', $sources );
		}
	}
	return implode( '; ', $kept );
}

/**
 * Without core's buffer there is no later opportunity to insert hashes.
 * Emit the nonce policy before the theme's priority-zero init script. Such
 * responses must never be page-cached. Check the actual buffer, not a
 * second evaluation of the filter that decided whether to start it.
 *
 * @return void
 */
function salt_unbuffered_page_policy(): void {
	if ( ! is_admin() && salt_csp_sent() && ! in_array( 'wp_finalize_template_enhancement_output_buffer', ob_list_handlers(), true ) ) {
		echo '<meta http-equiv="Content-Security-Policy" content="' . esc_attr( salt_csp_meta_policy( salt_security_headers()['Content-Security-Policy'] ) ) . '">' . "\n";
	}
}
add_action( 'wp_head', 'salt_unbuffered_page_policy', 0 );

/**
 * Put the finished page's CSP into the page ('wp_template_enhancement_output_buffer',
 * last, after core moves its late styles into the head at priority 10 and
 * Salt stamps them at 20), as a <meta http-equiv="Content-Security-Policy">
 * right after <meta charset>, with a <meta name="referrer"> beside it (ID-4452).
 * A page cache that serves the page without PHP's headers (Breeze, WP
 * Rocket, W3 Total Cache's disk-enhanced mode, WP Super Cache's static mode)
 * then still serves its policy: the inline elements' hashes, never the
 * nonce. A meta CSP governs only what follows it, and header.php prints
 * <meta charset> before anything else in the head.
 *
 * Nothing is added in wp-admin, where Salt sent no policy (salt_csp_sent()),
 * or on a page with no <meta charset> before <body> (a child's header.php
 * without one); the header alone carries the policy there, as before. A
 * plugin that changes inline code after this filter breaks the meta policy's
 * hashes (docs/HOSTING.md).
 *
 * @param string $buffer The page's HTML.
 * @return string
 */
function salt_insert_page_policy_meta( string $buffer ): string {
	if ( is_admin() || ! salt_csp_sent() || ! class_exists( 'Salt_Page_Policy_Processor' ) ) {
		return $buffer;
	}

	$processor = new Salt_Page_Policy_Processor( $buffer );
	while ( $processor->next_tag() ) {
		if ( 'BODY' === $processor->get_tag() ) {
			return $buffer;
		}
		if ( 'META' === $processor->get_tag() && null !== $processor->get_attribute( 'charset' ) ) {
			break;
		}
	}
	if ( 'META' !== $processor->get_tag() ) {
		return $buffer;
	}

	$policy = salt_security_headers( $buffer )['Content-Security-Policy'];

	$meta = new WP_HTML_Tag_Processor( '<meta http-equiv="Content-Security-Policy" content="">' );
	$meta->next_tag();
	$meta->set_attribute( 'content', salt_csp_meta_policy( $policy ) );

	if ( ! $processor->insert_after_current_tag( "\n\t" . $meta->get_updated_html() . "\n\t" . '<meta name="referrer" content="strict-origin-when-cross-origin">' ) ) {
		return $buffer;
	}
	// A successful insertion needs no page-specific HTTP header.
	remove_action( 'wp_finalized_template_enhancement_output_buffer', 'salt_send_page_csp' );

	return $processor->get_updated_html();
}
add_filter( 'wp_template_enhancement_output_buffer', 'salt_insert_page_policy_meta', PHP_INT_MAX );

/**
 * Fail closed for a child template without a usable charset tag. Never
 * treat a feed or other non-HTML response as a malformed page.
 *
 * @param string $page The finished page's HTML.
 * @return void
 */
function salt_send_page_csp( string $page ): void {
	if ( is_admin() || headers_sent() || ! salt_csp_sent() ) {
		return;
	}

	foreach ( headers_list() as $header ) {
		if ( 0 === stripos( $header, 'Content-Type:' ) && ! preg_match( '~^Content-Type:\s*(?:text/html|application/xhtml\+xml)(?:;|\s|$)~i', $header ) ) {
			return;
		}
	}
	header( 'Content-Security-Policy: ' . salt_security_headers( $page )['Content-Security-Policy'] );
	salt_log( 'No page CSP meta inserted. Check the charset tag in the head; do not replay this fallback header across pages.' );
}
add_action( 'wp_finalized_template_enhancement_output_buffer', 'salt_send_page_csp' );

/**
 * Remove WP core's inline emoji script — it has no nonce (would violate
 * the CSP) and is dead weight (§7 carbon).
 *
 * @return void
 */
function salt_disable_emojis(): void {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
}
add_action( 'init', 'salt_disable_emojis' );

/**
 * Stamp the CSP nonce on the WP Consent API's settings script
 * ('wp_inline_script_attributes'). The plugin hands its settings
 * (window.consent_api, the consent type) to its script through
 * wp_localize_script(), which WordPress prints as an inline script with the
 * id wp-consent-api-js-extra and no nonce, so the CSP would refuse it and
 * wp_has_consent() would throw. Only that id is stamped: any other inline
 * script stays refused unless it carries the nonce itself.
 *
 * @param array<string,string|bool> $attributes The inline script's attributes.
 * @return array<string,string|bool>
 */
function salt_consent_api_script_nonce( array $attributes ): array {
	if ( 'wp-consent-api-js-extra' === ( $attributes['id'] ?? '' ) ) {
		$attributes['nonce'] = salt_csp_nonce();
	}
	return $attributes;
}
add_filter( 'wp_inline_script_attributes', 'salt_consent_api_script_nonce' );

/**
 * Stamp the CSP nonce on WordPress core's speculation rules
 * ('wp_inline_script_attributes'). Core prints them (wp_print_speculation_rules())
 * as an inline <script type="speculationrules"> with no id and no nonce,
 * so the CSP refused them and the prefetch they ask for never happened.
 * Matched by that type alone: any other inline script stays refused
 * unless it carries the nonce itself.
 *
 * @param array<string,string|bool> $attributes The inline script's attributes.
 * @return array<string,string|bool>
 */
function salt_speculation_rules_script_nonce( array $attributes ): array {
	if ( 'speculationrules' === ( $attributes['type'] ?? '' ) ) {
		$attributes['nonce'] = salt_csp_nonce();
	}
	return $attributes;
}
add_filter( 'wp_inline_script_attributes', 'salt_speculation_rules_script_nonce' );

/**
 * Stamp the CSP nonce on Breeze's link-prefetch settings
 * ('wp_inline_script_attributes'). Cloudways installs Breeze on every site
 * with Preload Links on, and Breeze hands its settings (window.breeze_prefetch:
 * the home URL and its own exclude list) to its prefetch script through
 * wp_localize_script(), which WordPress prints as an inline script with the
 * id breeze-prefetch-js-extra and no nonce. The CSP refused it, so every
 * link hover threw. Salt stamps a host plugin's inline script by default
 * only when the host installs the plugin on every site, WordPress prints
 * the script through its script API and its text comes only from site
 * settings (docs/HOSTING.md); anything else is the site's call. Only that
 * id is stamped: any other inline script stays refused unless it carries
 * the nonce itself.
 *
 * @param array<string,string|bool> $attributes The inline script's attributes.
 * @return array<string,string|bool>
 */
function salt_breeze_prefetch_script_nonce( array $attributes ): array {
	if ( 'breeze-prefetch-js-extra' === ( $attributes['id'] ?? '' ) ) {
		$attributes['nonce'] = salt_csp_nonce();
	}
	return $attributes;
}
add_filter( 'wp_inline_script_attributes', 'salt_breeze_prefetch_script_nonce' );

/**
 * Keep Salt's CSP out of the headers Breeze replays from its page cache
 * ('breeze_custom_headers_allow'). Breeze captures one site-wide list of
 * security headers from a request to the home page (on an administrator's
 * login, a settings save or import, a permalink save and activation, among
 * others) and sends that list with every page it serves from its file cache.
 * The normal header is reusable, but a child without a charset needs the
 * full hash header. Never let Breeze replay that fallback on another page.
 * Breeze's own list mixes case and is lower-cased only after
 * this filter, so the match ignores case. Pages Breeze serves still carry
 * the page-independent headers, and no CSP.
 *
 * @param mixed $headers Header names Breeze may store and replay.
 * @return array<int,string>
 */
function salt_breeze_custom_headers_allow( $headers ): array {
	$exclude = array( 'content-security-policy' );
	// The early include owns HSTS per request, never from an HTTPS capture
	// replayed on HTTP or after an operator changes the site's max-age.
	if ( defined( 'SALT_HSTS_MAX_AGE' ) ) {
		$exclude[] = 'strict-transport-security';
	}
	return array_values( array_filter( (array) $headers, static fn( $name ): bool => ! in_array( strtolower( (string) $name ), $exclude, true ) ) );
}
add_filter( 'breeze_custom_headers_allow', 'salt_breeze_custom_headers_allow', 20 );

/**
 * Link core's stylesheets instead of inlining them ('styles_inline_size_limit').
 * wp_maybe_inline_styles() (wp-includes/script-loader.php) prints any
 * enqueued style that has a file path as an inline <style> until the page's
 * inlined total reaches this limit (40,000 bytes by default). That is how
 * wp-block-library, classic-theme-styles and the on-demand block styles
 * arrived as inline styles with no nonce, which the CSP refuses (SEC06).
 * At 0 nothing is inlined, so each one is a <link> that 'self' allows, and
 * the on-demand placeholder core adds to wp-block-library's inline style is
 * all that style holds, so wp_hoist_late_printed_styles() removes it.
 *
 * @return int
 */
function salt_styles_inline_size_limit(): int {
	return 0;
}
add_filter( 'styles_inline_size_limit', 'salt_styles_inline_size_limit' );

/**
 * Dequeue core's sizes="auto" image fix ('wp_enqueue_scripts').
 * wp_enqueue_img_auto_sizes_contain_css_fix() (wp-includes/media.php,
 * wp_head 0) registers wp-img-auto-sizes-contain as an inline-only style,
 * which prints as a <style> with no nonce that the CSP refuses. Its one rule
 * is in the theme's stylesheet instead (assets/src/css/app.css), so the
 * images keep core's intrinsic size.
 *
 * @return void
 */
function salt_dequeue_img_auto_sizes_contain(): void {
	wp_dequeue_style( 'wp-img-auto-sizes-contain' );
}
add_action( 'wp_enqueue_scripts', 'salt_dequeue_img_auto_sizes_contain' );

/**
 * The style handles whose inline CSS core builds per page and can only
 * print inline, so the theme stamps their <style> with the CSP nonce
 * (salt_stamp_core_inline_styles()): the admin bar's offset and print rule
 * (wp-includes/admin-bar.php), and the block-support classes, duotone
 * filters, style variations and custom CSS of the blocks on the page
 * (wp-includes/block-supports/). WP_Styles offers no filter for an inline
 * style's attributes, and the block styles are printed at wp_footer and
 * moved into the head by core's output buffer.
 *
 * @return string[]
 */
function salt_core_inline_style_handles(): array {
	return array(
		'admin-bar',
		'core-block-supports',
		'core-block-supports-duotone',
		'block-style-variation-styles',
		'wp-block-custom-css',
	);
}

/**
 * The CSS WordPress is about to print for those handles in this request
 * ('print_styles_array', as WP_Styles starts each batch). Each one is kept
 * exactly as WP_Styles::do_item() writes it inside its <style>, keyed by
 * that element's id, for salt_stamp_core_inline_styles() to match.
 *
 * @param string[]|mixed $to_do The handles WP_Styles is about to print.
 * @return string[]|mixed
 */
function salt_record_core_inline_styles( $to_do ) {
	if ( ! is_array( $to_do ) || ! function_exists( 'wp_styles' ) ) {
		return $to_do;
	}
	foreach ( array_intersect( salt_core_inline_style_handles(), $to_do ) as $handle ) {
		$css = wp_styles()->print_inline_style( $handle, false );
		if ( is_string( $css ) && '' !== $css ) {
			$GLOBALS['salt_core_inline_styles'][ $handle . '-inline-css' ][] = "\n{$css}\n";
		}
	}
	return $to_do;
}
add_filter( 'print_styles_array', 'salt_record_core_inline_styles', PHP_INT_MAX );

/**
 * Stamp the CSP nonce on core's own inline styles in the <head>
 * ('wp_template_enhancement_output_buffer', after core moves its late
 * styles into the head at priority 10). A <style> is stamped only when its
 * id is one salt_record_core_inline_styles() recorded and its text is,
 * exactly, CSS WordPress produced for that handle in this request; each
 * recorded CSS stamps once. Anything else stays refused: a <style> with
 * another id or other CSS, one in the <body>, or every one of them when the
 * record is missing.
 *
 * @param string $buffer The page's HTML.
 * @return string
 */
function salt_stamp_core_inline_styles( string $buffer ): string {
	$recorded = $GLOBALS['salt_core_inline_styles'] ?? array();
	if ( ! $recorded || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $buffer;
	}

	$processor = new WP_HTML_Tag_Processor( $buffer );
	while ( $recorded && $processor->next_tag() ) {
		if ( 'BODY' === $processor->get_tag() ) {
			break;
		}
		$id = $processor->get_attribute( 'id' );
		if ( 'STYLE' !== $processor->get_tag() || ! is_string( $id ) || ! isset( $recorded[ $id ] ) || null !== $processor->get_attribute( 'nonce' ) ) {
			continue;
		}
		// The text as the tag processor reads it back: newlines normalised, NUL replaced.
		$text = $processor->get_modifiable_text();
		foreach ( $recorded[ $id ] as $key => $css ) {
			if ( str_replace( array( "\r\n", "\r", "\x00" ), array( "\n", "\n", "\u{FFFD}" ), $css ) === $text ) {
				$processor->set_attribute( 'nonce', salt_csp_nonce() );
				unset( $recorded[ $id ][ $key ] );
				break;
			}
		}
		if ( ! $recorded[ $id ] ) {
			unset( $recorded[ $id ] );
		}
	}

	return $processor->get_updated_html();
}
add_filter( 'wp_template_enhancement_output_buffer', 'salt_stamp_core_inline_styles', 20 );

/**
 * Print the Customizer's Additional CSS with the CSP nonce (wp_head 101),
 * in place of core's wp_custom_css_cb(), which prints the same
 * <style id="wp-custom-css"> without one, so the CSP refused it. Same
 * source (wp_get_custom_css()), same place, same check that the CSS cannot
 * close the element early.
 *
 * @return void
 */
function salt_custom_css_cb(): void {
	$styles = wp_get_custom_css();
	if ( ! $styles && ! is_customize_preview() ) {
		return;
	}
	$processor = new WP_HTML_Tag_Processor( '<style></style>' );
	$processor->next_tag();
	$processor->set_attribute( 'id', 'wp-custom-css' );
	$processor->set_attribute( 'nonce', salt_csp_nonce() );
	$processor->set_modifiable_text( "\n{$styles}\n" );
	echo $processor->get_updated_html() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built by WP_HTML_Tag_Processor, which refuses text that would close the element, as core's wp_custom_css_cb() does.
}

/**
 * Swap core's Additional CSS printer for salt_custom_css_cb() at its
 * priority ('wp_head', priority 0), so a site that unhooked core's keeps it
 * off.
 *
 * @return void
 */
function salt_swap_custom_css_cb(): void {
	$priority = has_action( 'wp_head', 'wp_custom_css_cb' );
	if ( false !== $priority ) {
		remove_action( 'wp_head', 'wp_custom_css_cb', $priority );
		add_action( 'wp_head', 'salt_custom_css_cb', $priority );
	}
}
add_action( 'wp_head', 'salt_swap_custom_css_cb', 0 );
