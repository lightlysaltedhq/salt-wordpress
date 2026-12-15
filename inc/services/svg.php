<?php
/**
 * SVG services: upload sanitisation (SEC04) + bundled icon loader.
 *
 * salt_sanitize_svg() is the SOLE path for any uploaded SVG markup: every
 * byte of SVG that did not ship inside this theme goes through the vendored
 * enshrined/svgSanitize library (loaded via salt_register_vendor_autoloader(),
 * DEP02) before it may touch the media library or the page.
 *
 * Upload posture: SVG upload support is only ADDED for users with
 * 'manage_options' (admins) — a deliberately small attack surface — and
 * every accepted file is rewritten in place with its sanitised contents.
 *
 * Icon set (assets/src/icons/*.svg): ORIGINAL, hand-authored 24x24 stroke
 * icons owned by the theme. They are NOT copied from Heroicons or any other
 * library, which sidesteps the DEP06 licence/pin question for v1.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitise SVG markup (SEC04 — the sole path for uploaded SVG).
 *
 * Runs the vendored enshrined sanitiser with remote-reference removal on
 * (no external hrefs/url() leaking out of an icon). Returns '' — logged,
 * never silent — when the sanitiser rejects the input outright.
 *
 * @param string $svg Raw SVG markup.
 * @return string Sanitised SVG, or '' when the input is unusable.
 */
function salt_sanitize_svg( string $svg ): string {
	if ( '' === trim( $svg ) ) {
		return '';
	}

	salt_register_vendor_autoloader();

	$sanitizer = new enshrined\svgSanitize\Sanitizer();
	$sanitizer->removeRemoteReferences( true );

	$clean = $sanitizer->sanitize( $svg );

	if ( false === $clean || '' === trim( (string) $clean ) ) {
		salt_log( 'salt_sanitize_svg(): markup rejected by the sanitiser (SEC04).' );
		return '';
	}

	return trim( $clean );
}

/**
 * Register the SVG upload filters (SEC04).
 *
 * - 'upload_mimes': ADDS image/svg+xml, gated on current_user_can(
 *   'manage_options' ) — only admins may upload SVGs at all.
 * - 'wp_handle_upload_prefilter' and 'wp_handle_sideload_prefilter':
 *   sanitise every uploaded SVG in place, whether it arrives through the
 *   media library or a sideload (wp media import, media_sideload_image());
 *   an unsanitisable file is rejected (error key set), never stored raw.
 * - 'wp_upload_bits': refuses an SVG outright on the raw-bytes path
 *   (XML-RPC metaWeblog.newMediaObject, the WordPress Importer, any plugin
 *   calling wp_upload_bits()), which runs no prefilter and writes the bytes
 *   it was given, not any the filter returns.
 * - 'wp_generate_attachment_metadata': gives an SVG attachment the width
 *   and height WordPress never records for one, so the logo component can
 *   size it.
 *
 * Hooked on after_setup_theme below, so every booted site has them.
 *
 * @return void
 */
function salt_svg_upload_filters(): void {
	add_filter( 'upload_mimes', 'salt_svg_upload_mimes' );
	add_filter( 'wp_handle_upload_prefilter', 'salt_svg_upload_prefilter' );
	add_filter( 'wp_handle_sideload_prefilter', 'salt_svg_upload_prefilter' );
	add_filter( 'wp_upload_bits', 'salt_svg_upload_bits' );
	add_filter( 'wp_generate_attachment_metadata', 'salt_svg_attachment_metadata', 10, 2 );
}
add_action( 'after_setup_theme', 'salt_svg_upload_filters' );

/**
 * 'upload_mimes' callback: allow SVG uploads for admins only (SEC04).
 *
 * @param array<string,string> $mimes Allowed mime map (ext => type).
 * @return array<string,string>
 */
function salt_svg_upload_mimes( array $mimes ): array {
	if ( current_user_can( 'manage_options' ) ) {
		$mimes['svg'] = 'image/svg+xml';
	}

	return $mimes;
}

/**
 * Upload/sideload prefilter callback: sanitise an uploaded SVG in place.
 *
 * A file counts as SVG by its declared type OR its .svg name: WordPress
 * settles the stored type from the extension after this filter runs, and a
 * sideload carries no declared type at all, so trusting the type alone
 * would let an SVG through unsanitised.
 *
 * Reads the temp file, runs salt_sanitize_svg(), and rewrites the file with
 * the clean markup. When sanitisation yields nothing the upload is rejected
 * via the 'error' key — a hostile file never reaches the media library.
 *
 * @param array<string,mixed> $file Upload array (name, type, tmp_name, ...).
 * @return array<string,mixed>
 */
function salt_svg_upload_prefilter( array $file ): array {
	$is_svg = 'image/svg+xml' === ( $file['type'] ?? '' )
		|| 'svg' === strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
	if ( ! $is_svg ) {
		return $file;
	}

	$path     = (string) ( $file['tmp_name'] ?? '' );
	$contents = ( '' !== $path && is_readable( $path ) )
		? (string) file_get_contents( $path ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local upload temp file; WP_Filesystem is not available in the prefilter context.
		: '';

	$clean = salt_sanitize_svg( $contents );

	if ( '' === $clean ) {
		salt_log( sprintf( 'salt_svg_upload_prefilter(): rejected unsanitisable SVG upload "%s" (SEC04).', (string) ( $file['name'] ?? '' ) ) );
		$file['error'] = __( 'This SVG could not be sanitised and was rejected.', 'salt' );
		return $file;
	}

	file_put_contents( $path, $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Rewriting the upload temp file in place is the documented prefilter pattern.

	return $file;
}

/**
 * 'wp_upload_bits' callback: refuse an SVG written through wp_upload_bits().
 *
 * WordPress writes the bytes it was handed whatever this filter returns, so
 * the file cannot be sanitised here; a string return is the only way to stop
 * it, and WordPress reports that string as the upload error. SVGs therefore
 * come in only through the media library or a sideload, both sanitised by
 * salt_svg_upload_prefilter().
 *
 * @param array<string,mixed> $upload Upload bits (name, bits, time).
 * @return array<string,mixed>|string The upload untouched, or the refusal.
 */
function salt_svg_upload_bits( array $upload ) {
	if ( 'svg' !== strtolower( pathinfo( (string) ( $upload['name'] ?? '' ), PATHINFO_EXTENSION ) ) ) {
		return $upload;
	}

	salt_log( sprintf( 'salt_svg_upload_bits(): refused SVG "%s" written without sanitisation (SEC04).', (string) $upload['name'] ) );

	return __( 'SVG files can only be uploaded through the media library, where they are sanitised.', 'salt' );
}

/**
 * An SVG's intrinsic size: its root element's width and height when both are
 * plain lengths (unitless or px), rounded, otherwise its viewBox with its
 * ratio kept, the longer side capped at 10000 either way. null when neither
 * gives a size whose sides are both between 0.01 and 1e6 (a percentage-only SVG
 * with no viewBox, or an absurd value such as 1e30 or 5e-300) or the markup
 * does not parse as an svg document.
 *
 * The root is parsed as XML, so a width inside another attribute's value
 * (aria-label="width='5'") or a commented-out svg tag is never read.
 *
 * @param string $svg SVG markup.
 * @return array{width:int,height:int}|null
 */
function salt_svg_dimensions( string $svg ): ?array {
	if ( '' === trim( $svg ) ) {
		return null;
	}

	$document = new DOMDocument();
	$previous = libxml_use_internal_errors( true );
	$loaded   = $document->loadXML( $svg, LIBXML_NONET );
	libxml_clear_errors();
	libxml_use_internal_errors( $previous );

	$roots = $loaded ? ( new DOMXPath( $document ) )->query( '/*[local-name()="svg"]' ) : false;
	$root  = false !== $roots ? $roots->item( 0 ) : null;
	if ( ! $root instanceof DOMElement ) {
		return null;
	}

	$length = '/^(\d*\.?\d+)(px)?$/i';
	if ( 1 === preg_match( $length, trim( $root->getAttribute( 'width' ) ), $width ) && 1 === preg_match( $length, trim( $root->getAttribute( 'height' ) ), $height ) ) {
		$size     = array( (float) $width[1], (float) $height[1] );
		$authored = true;
	} else {
		$authored = false;
		$box      = preg_split( '/[\s,]+/', trim( $root->getAttribute( 'viewBox' ) ), -1, PREG_SPLIT_NO_EMPTY );
		$size     = is_array( $box ) && 4 === count( $box ) && is_numeric( $box[2] ) && is_numeric( $box[3] )
			? array( (float) $box[2], (float) $box[3] )
			: array( 0.0, 0.0 );
	}

	// One range check, before any arithmetic: a side outside 0.01 to 1e6
	// (1e30, 5e-300, INF, NaN, zero, negative) is no usable size. Inside it,
	// scaling to the 10000 cap leaves the short side at 1e-4 or more and the
	// ratio below 1e8, so nothing below can divide by zero or overflow.
	foreach ( $size as $side ) {
		if ( ! is_finite( $side ) || $side < 0.01 || $side > 1e6 ) {
			return null;
		}
	}

	// A large viewBox would record an unusably large size: scale the longer
	// side down to 10000.
	$longest = max( $size );
	if ( $longest > 10000 ) {
		$size    = array( $size[0] / $longest * 10000, $size[1] / $longest * 10000 );
		$longest = 10000;
	}

	// Rounding a fractional viewBox can skew its ratio (0 0 2.5 1 would record
	// 3x1), so scale it by the smallest whole factor, up to 99 and within the
	// cap, that rounds to within 0.5% of the true ratio (5x2). An authored
	// width and height is the size the SVG should render at, so it is only
	// rounded: scaling it would insert the image two or three times too big.
	$scaled = static function ( int $factor ) use ( $size ): array {
		return array( max( 1, (int) round( $size[0] * $factor ) ), max( 1, (int) round( $size[1] * $factor ) ) );
	};
	$ratio  = $size[0] / $size[1];
	$factor = 1;
	while ( ! $authored && $factor < 99 && $longest * ( $factor + 1 ) <= 10000 ) {
		$pair = $scaled( $factor );
		if ( abs( $pair[0] / $pair[1] - $ratio ) <= $ratio * 0.005 ) {
			break;
		}
		++$factor;
	}
	$pair = $scaled( $factor );

	return array(
		'width'  => $pair[0],
		'height' => $pair[1],
	);
}

/**
 * 'wp_generate_attachment_metadata' callback: record an SVG attachment's
 * width and height (WordPress records none for SVG), read from the stored,
 * already sanitised file. Other attachments, and SVG metadata that already
 * carries a size, pass through untouched. An SVG with no usable size is
 * logged and keeps its metadata as it was.
 *
 * @param array<string,mixed> $metadata      Generated attachment metadata.
 * @param int                 $attachment_id Attachment ID.
 * @return array<string,mixed>
 */
function salt_svg_attachment_metadata( array $metadata, int $attachment_id ): array {
	if ( 'image/svg+xml' !== get_post_mime_type( $attachment_id ) ) {
		return $metadata;
	}
	if ( ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
		return $metadata;
	}

	$path = (string) get_attached_file( $attachment_id );
	$svg  = ( '' !== $path && is_readable( $path ) )
		? (string) file_get_contents( $path ) // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded attachment read during metadata generation.
		: '';
	$size = salt_svg_dimensions( $svg );

	if ( null === $size ) {
		salt_log( sprintf( 'salt_svg_attachment_metadata(): SVG attachment %d has no usable width, height or viewBox, so it has no size.', $attachment_id ) );
		return $metadata;
	}

	$metadata['width']  = $size['width'];
	$metadata['height'] = $size['height'];

	return $metadata;
}

/**
 * Per-request bundled-icon cache (single authoritative store).
 *
 * @param string $op    'get'|'set'|'reset'.
 * @param string $key   Icon key when setting.
 * @param string $value Icon markup when setting.
 * @return array<string,string>
 */
function salt_icon_store( string $op = 'get', string $key = '', string $value = '' ): array {
	static $icons = array();

	if ( 'reset' === $op ) {
		$icons = array();
	}

	if ( 'set' === $op && '' !== $key ) {
		$icons[ $key ] = $value;
	}

	return $icons;
}

/**
 * Reset the bundled-icon cache (per request / per test).
 *
 * @return void
 */
function salt_icon_cache_reset(): void {
	salt_icon_store( 'reset' );
}

/**
 * Load a bundled icon's SVG markup (assets/src/icons/{name}.svg).
 *
 * Theme-owned files only — $name is forced through sanitize_key() so a
 * caller can never traverse outside the icon directory. Unknown icons
 * return '' and are logged (fail loud, never blank markup mid-sentence).
 *
 * @param string $name Icon name (e.g. 'arrow-right').
 * @return string SVG markup, or '' when unknown.
 */
function salt_icon_svg( string $name ): string {
	$key = sanitize_key( $name );

	if ( '' === $key ) {
		salt_log( sprintf( 'salt_icon_svg(): invalid icon name "%s".', $name ) );
		return '';
	}

	$cache = salt_icon_store();
	if ( array_key_exists( $key, $cache ) ) {
		return $cache[ $key ];
	}

	$path = get_template_directory() . '/assets/src/icons/' . $key . '.svg';

	if ( ! is_readable( $path ) ) {
		salt_log( sprintf( 'salt_icon_svg(): unknown icon "%s".', $key ) );
		salt_icon_store( 'set', $key, '' );
		return '';
	}

	$svg = trim( (string) file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Theme-bundled asset read; no WP_Filesystem needed for local theme files.
	salt_icon_store( 'set', $key, $svg );

	return $svg;
}

/**
 * A bundled icon as the contract's icon (salt-contract markup/icon.json):
 * the svg itself carries class salt-icon, data-icon, data-size, the 24 x 24
 * box, focusable false and its naming (aria-hidden, or role img with an
 * aria-label), with the artwork's fill and stroke. The artwork's other
 * root attributes (stroke-width, stroke-linecap …) move onto a g around it,
 * as the contract keeps them inside the artwork. '' for an unknown name
 * (logged by salt_icon_svg()).
 *
 * @param string      $name  Icon name.
 * @param string      $size  sm|md|lg, or '' for none (the header's phone glyph, which the stylesheet sizes).
 * @param string|null $label The accessible name; null for a decorative icon.
 * @return string
 */
function salt_contract_icon( string $name, string $size, ?string $label = null ): string {
	$svg = salt_icon_svg( $name );
	if ( 1 !== preg_match( '#^<svg\b([^>]*)>(.*)</svg>$#s', $svg, $match ) ) {
		return '';
	}
	preg_match_all( '/([a-zA-Z:-]+)="([^"]*)"/', $match[1], $pairs, PREG_SET_ORDER );
	$paint = array();
	$inner = array();
	foreach ( $pairs as $pair ) {
		if ( in_array( $pair[1], array( 'fill', 'stroke' ), true ) ) {
			$paint[ $pair[1] ] = $pair[2];
		} elseif ( ! in_array( $pair[1], array( 'xmlns', 'viewBox', 'width', 'height', 'class' ), true ) ) {
			$inner[] = $pair[1] . '="' . esc_attr( $pair[2] ) . '"';
		}
	}

	$attributes  = 'class="salt-icon" data-icon="' . esc_attr( $name ) . '"' . ( '' === $size ? '' : ' data-size="' . esc_attr( $size ) . '"' ) . ' viewBox="0 0 24 24" width="24" height="24" focusable="false"';
	$attributes .= null === $label ? ' aria-hidden="true"' : ' role="img" aria-label="' . esc_attr( $label ) . '"';
	$attributes .= ' fill="' . esc_attr( $paint['fill'] ?? 'none' ) . '" stroke="' . esc_attr( $paint['stroke'] ?? 'none' ) . '"';
	$art         = array() === $inner ? $match[2] : '<g ' . implode( ' ', $inner ) . '>' . $match[2] . '</g>';

	return '<svg ' . $attributes . '>' . $art . '</svg>';
}
