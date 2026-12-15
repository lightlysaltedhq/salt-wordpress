<?php
/**
 * SVG services tests (SEC04).
 *
 * Proves the three security properties of the module: hostile markup dies in
 * salt_sanitize_svg(), upload filters sanitise/reject in place and only
 * admins get the mime type, and every bundled icon is loadable,
 * sanitiser-clean and currentColor-driven.
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once dirname( __DIR__, 2 ) . '/inc/services/svg.php';
require_once __DIR__ . '/../shims/media.php';

final class SvgTest extends SaltTestCase {

	private const MALICIOUS_SVG = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" onload="alert(1)">'
		. '<script>alert(1)</script>'
		. '<foreignObject><body xmlns="http://www.w3.org/1999/xhtml"><img src="x" onerror="alert(1)"/></body></foreignObject>'
		. '<use xlink:href="https://evil.example/sprite.svg#x"/>'
		. '<path d="M4 12h16"/>'
		. '</svg>';

	protected function setUp(): void {
		parent::setUp();
		salt_icon_cache_reset();
		salt_test_attachments_reset();
	}

	// -----------------------------------------------------------------------
	// salt_sanitize_svg().
	// -----------------------------------------------------------------------

	public function test_sanitize_strips_attack_vectors_but_keeps_paths(): void {
		$clean = salt_sanitize_svg( self::MALICIOUS_SVG );

		$this->assertNotSame( '', $clean );
		$this->assertStringNotContainsString( '<script', $clean );
		$this->assertStringNotContainsString( 'onload', $clean );
		$this->assertStringNotContainsString( 'onerror', $clean );
		$this->assertStringNotContainsString( 'foreignObject', $clean );
		$this->assertStringNotContainsString( 'evil.example', $clean );
		$this->assertStringContainsString( '<path', $clean );
	}

	public function test_sanitize_empty_input_returns_empty(): void {
		$this->assertSame( '', salt_sanitize_svg( '' ) );
		$this->assertSame( '', salt_sanitize_svg( "  \n\t " ) );
	}

	public function test_sanitize_unparseable_input_returns_empty_and_logs(): void {
		$this->assertSame( '', salt_sanitize_svg( 'this is not markup at all <<<' ) );
		$this->assertNotEmpty( $this->logs() );
		$this->assertStringContainsString( 'salt_sanitize_svg', implode( "\n", $this->logs() ) );
	}

	// -----------------------------------------------------------------------
	// salt_icon_svg().
	// -----------------------------------------------------------------------

	public function test_unknown_icon_name_returns_empty_and_logs(): void {
		$this->assertSame( '', salt_icon_svg( 'no-such-icon' ) );
		$this->assertStringContainsString( 'unknown icon "no-such-icon"', implode( "\n", $this->logs() ) );
	}

	public function test_icon_name_is_sanitized_so_traversal_cannot_escape(): void {
		$this->assertSame( '', salt_icon_svg( '../../wp-config' ) );
		$this->assertSame( '', salt_icon_svg( '' ) );
	}

	public function test_icon_cache_serves_repeat_lookups(): void {
		$first  = salt_icon_svg( 'check' );
		$second = salt_icon_svg( 'check' );

		$this->assertNotSame( '', $first );
		$this->assertSame( $first, $second );
		$this->assertArrayHasKey( 'check', salt_icon_store() );
	}

	/**
	 * Every bundled icon loads, sanitises to non-empty, uses currentColor.
	 *
	 * @param string $name Icon name.
	 */
	#[DataProvider( 'provide_bundled_icons' )]
	public function test_bundled_icon_loads_and_survives_sanitiser( string $name ): void {
		$svg = salt_icon_svg( $name );

		$this->assertNotSame( '', $svg, "icon {$name} failed to load" );
		$this->assertMatchesRegularExpression( '/(stroke|fill)="currentColor"/', $svg );
		$this->assertStringContainsString( 'viewBox="0 0 24 24"', $svg );
		$this->assertNotSame( '', salt_sanitize_svg( $svg ), "icon {$name} was rejected by the sanitiser" );
	}

	/**
	 * Bundled icon names (mirrors assets/src/icons/*.svg).
	 *
	 * @return array<string,array{string}>
	 */
	public static function provide_bundled_icons(): array {
		$files = glob( dirname( __DIR__, 2 ) . '/assets/src/icons/*.svg' );
		$files = false === $files ? array() : $files;
		$cases = array();
		foreach ( $files as $file ) {
			$name           = basename( $file, '.svg' );
			$cases[ $name ] = array( $name );
		}
		return $cases;
	}

	public function test_full_icon_set_is_bundled(): void {
		$expected = array( 'arrow-right', 'bluesky', 'check', 'chevron-down', 'clock', 'close', 'facebook', 'github', 'globe', 'instagram', 'link', 'linkedin', 'mail', 'map-pin', 'menu', 'moon', 'phone', 'pinterest', 'reddit', 'star', 'star-filled', 'sun', 'tiktok', 'whatsapp', 'x', 'youtube' );
		$found    = array_keys( self::provide_bundled_icons() );
		sort( $found );

		$this->assertSame( $expected, $found );
	}

	// -----------------------------------------------------------------------
	// Upload filters.
	// -----------------------------------------------------------------------

	public function test_upload_filters_register_every_hook(): void {
		salt_svg_upload_filters();

		foreach ( array( 'upload_mimes', 'wp_handle_upload_prefilter', 'wp_handle_sideload_prefilter', 'wp_upload_bits', 'wp_generate_attachment_metadata' ) as $hook ) {
			$this->assertArrayHasKey( $hook, $GLOBALS['salt_test_hooks'], $hook );
		}
	}

	/**
	 * The filters reach a booted site, not only this test's direct call
	 * (ID-4469). A fresh PHP process loads the theme through its own
	 * functions.php, as WordPress does, never through tests/bootstrap.php's
	 * module list: only the WordPress shims, plus stubs of the two core
	 * classes the theme extends, are loaded first. It runs what the theme
	 * hooked on after_setup_theme for SVG (the rest of that hook needs
	 * WordPress functions the shims lack) and drives the filters as
	 * WordPress would: an administrator gets the SVG type, an editor does
	 * not, a sideloaded SVG (wp media import declares no type) is sanitised
	 * in place, and wp_upload_bits() refuses one. A subprocess, because the
	 * test process has already loaded every module.
	 */
	public function test_booted_theme_registers_the_upload_filters(): void {
		$tmp = (string) tempnam( sys_get_temp_dir(), 'salt-svg-' );
		file_put_contents( $tmp, self::MALICIOUS_SVG );

		$code = '$tests = $argv[1] . "/tests";'
			. ' require $tests . "/shims/child-theme.php"; require $tests . "/wp-shims.php"; require $tests . "/shims/nav.php";'
			. ' function salt_log( string $message ): void {}'
			. ' if ( ! class_exists( "WP_HTML_Tag_Processor" ) ) { class WP_HTML_Tag_Processor { public function __construct( string $html ) {} } }'
			. ' require $argv[1] . "/functions.php";'
			. ' $out = array( "hooked" => false, "via_functions" => in_array( realpath( $argv[1] . "/inc/services/svg.php" ), get_included_files(), true ), "via_bootstrap" => in_array( realpath( $tests . "/bootstrap.php" ), get_included_files(), true ) );'
			. ' foreach ( $GLOBALS["salt_test_hooks"]["after_setup_theme"] ?? array() as $batch ) {'
			. ' foreach ( $batch as $entry ) { if ( "salt_svg_upload_filters" === $entry[0] ) { $out["hooked"] = true; $entry[0](); } } }'
			. ' $GLOBALS["salt_test_user"]["caps"] = array( "edit_posts" );'
			. ' $out["editor"] = apply_filters( "upload_mimes", array() );'
			. ' $GLOBALS["salt_test_user"]["caps"] = array( "manage_options" );'
			. ' $out["admin"] = apply_filters( "upload_mimes", array() );'
			. ' $out["sideload"] = apply_filters( "wp_handle_sideload_prefilter", array( "name" => "logo.svg", "tmp_name" => $argv[2] ) );'
			. ' $out["bits"] = apply_filters( "wp_upload_bits", array( "name" => "logo.svg", "bits" => file_get_contents( $argv[2] ), "time" => null ) );'
			. ' $out["metadata"] = isset( $GLOBALS["salt_test_hooks"]["wp_generate_attachment_metadata"] );'
			. ' echo json_encode( $out );';

		$command = escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' ' . escapeshellarg( dirname( __DIR__, 2 ) ) . ' ' . escapeshellarg( $tmp );
		$out     = shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- test-only subprocess.
		$stored  = (string) file_get_contents( $tmp );
		unlink( $tmp );

		$this->assertIsString( $out );
		$result = json_decode( $out, true );
		$this->assertIsArray( $result, 'The subprocess must print JSON: ' . $out );
		$this->assertTrue( $result['via_functions'], 'functions.php must load inc/services/svg.php.' );
		$this->assertFalse( $result['via_bootstrap'], 'The theme must boot without the test bootstrap.' );
		$this->assertTrue( $result['hooked'], 'salt_svg_upload_filters() must be hooked on after_setup_theme when the theme loads.' );
		$this->assertArrayNotHasKey( 'svg', $result['editor'], 'A non-admin still cannot upload SVG.' );
		$this->assertSame( 'image/svg+xml', $result['admin']['svg'] ?? null );
		$this->assertArrayNotHasKey( 'error', $result['sideload'] );
		$this->assertIsString( $result['bits'], 'wp_upload_bits() must refuse an SVG.' );
		$this->assertTrue( $result['metadata'] );
		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringNotContainsString( 'onload', $stored );
		$this->assertStringContainsString( '<path', $stored );
	}

	public function test_theme_bootstrap_loads_the_svg_service(): void {
		$boot = (string) file_get_contents( dirname( __DIR__, 2 ) . '/functions.php' );

		$this->assertStringContainsString( "require_once SALT_DIR . '/inc/services/svg.php';", $boot );
	}

	public function test_upload_mimes_adds_svg_for_admins_only(): void {
		$GLOBALS['salt_test_user']['caps'] = array();
		$this->assertArrayNotHasKey( 'svg', salt_svg_upload_mimes( array() ) );

		$GLOBALS['salt_test_user']['caps'] = array( 'manage_options' );
		$this->assertSame( array( 'svg' => 'image/svg+xml' ), salt_svg_upload_mimes( array() ) );
	}

	public function test_prefilter_ignores_non_svg_uploads(): void {
		$file = array(
			'name'     => 'photo.jpg',
			'type'     => 'image/jpeg',
			'tmp_name' => '/nonexistent/never-read',
		);

		$this->assertSame( $file, salt_svg_upload_prefilter( $file ) );
	}

	public function test_prefilter_sanitises_an_svg_named_file_whatever_its_declared_type(): void {
		$tmp = (string) tempnam( sys_get_temp_dir(), 'salt-svg-' );
		file_put_contents( $tmp, self::MALICIOUS_SVG );

		$result = salt_svg_upload_prefilter(
			array(
				'name'     => 'Logo.SVG',
				'type'     => 'application/octet-stream',
				'tmp_name' => $tmp,
			)
		);

		$rewritten = (string) file_get_contents( $tmp );
		unlink( $tmp );

		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertStringNotContainsString( '<script', $rewritten );
		$this->assertStringContainsString( '<path', $rewritten );
	}

	public function test_prefilter_sanitises_svg_file_in_place(): void {
		$tmp = (string) tempnam( sys_get_temp_dir(), 'salt-svg-' );
		file_put_contents( $tmp, self::MALICIOUS_SVG );

		$result = salt_svg_upload_prefilter(
			array(
				'name'     => 'upload.svg',
				'type'     => 'image/svg+xml',
				'tmp_name' => $tmp,
			)
		);

		$rewritten = (string) file_get_contents( $tmp );
		unlink( $tmp );

		$this->assertArrayNotHasKey( 'error', $result );
		$this->assertStringNotContainsString( '<script', $rewritten );
		$this->assertStringNotContainsString( 'onload', $rewritten );
		$this->assertStringContainsString( '<path', $rewritten );
	}

	/**
	 * wp_upload_bits() (XML-RPC metaWeblog.newMediaObject, the WordPress
	 * Importer) runs no prefilter and writes the bytes it was given, so a
	 * hostile SVG would be stored raw: the filter must refuse it, whatever
	 * the case of the extension, and leave every other file alone.
	 */
	public function test_upload_bits_refuses_svg_and_passes_other_files(): void {
		foreach ( array( 'logo.svg', 'LOGO.SVG' ) as $name ) {
			$result = salt_svg_upload_bits(
				array(
					'name' => $name,
					'bits' => self::MALICIOUS_SVG,
					'time' => null,
				)
			);
			$this->assertIsString( $result, $name );
			$this->assertNotSame( '', $result, $name );
		}
		$this->assertStringContainsString( 'refused SVG "logo.svg"', implode( "\n", $this->logs() ) );

		$photo = array(
			'name' => 'photo.jpg',
			'bits' => 'jpeg bytes',
			'time' => null,
		);
		$this->assertSame( $photo, salt_svg_upload_bits( $photo ) );
	}

	public function test_prefilter_rejects_unsanitisable_svg(): void {
		$tmp = (string) tempnam( sys_get_temp_dir(), 'salt-svg-' );
		file_put_contents( $tmp, 'not svg <<<' );

		$result = salt_svg_upload_prefilter(
			array(
				'name'     => 'bad.svg',
				'type'     => 'image/svg+xml',
				'tmp_name' => $tmp,
			)
		);
		unlink( $tmp );

		$this->assertArrayHasKey( 'error', $result );
		$this->assertNotSame( '', $result['error'] );
		$this->assertStringContainsString( 'rejected unsanitisable SVG upload', implode( "\n", $this->logs() ) );
	}

	// -----------------------------------------------------------------------
	// Attachment size.
	// -----------------------------------------------------------------------

	/**
	 * @param string $svg      Root markup.
	 * @param string $expected "{width}x{height}", or '' for no size.
	 */
	#[DataProvider( 'provide_svg_sizes' )]
	public function test_svg_dimensions( string $svg, string $expected ): void {
		$size = salt_svg_dimensions( $svg );

		$this->assertSame( $expected, null === $size ? '' : $size['width'] . 'x' . $size['height'] );
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function provide_svg_sizes(): array {
		return array(
			'viewBox only'              => array( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 150"><path d="M0 0h1"/></svg>', '180x150' ),
			'viewBox with commas'       => array( '<svg viewBox="0,0,90.4,40.6"></svg>', '181x81' ),
			'width and height win'      => array( '<svg width="360px" height="300" viewBox="0 0 180 150"></svg>', '360x300' ),
			'percentages fall to box'   => array( '<svg width="100%" height="100%" viewBox="0 0 180 150"></svg>', '180x150' ),
			'stroke-width is not width' => array( '<svg stroke-width="2" viewBox="0 0 24 24"></svg>', '24x24' ),
			'no usable size'            => array( '<svg width="100%"></svg>', '' ),
			'zero box'                  => array( '<svg viewBox="0 0 0 10"></svg>', '' ),
			'large box is capped'       => array( '<svg viewBox="0 0 1000000 10"></svg>', '10000x1' ),
			'large box keeps ratio'     => array( '<svg viewBox="0 0 40000 20000"></svg>', '10000x5000' ),
			'smallest sides accepted'   => array( '<svg viewBox="0 0 0.01 0.01"></svg>', '1x1' ),
			'width inside another attr' => array( '<svg aria-label="x width=\'5\' height=\'5\'" viewBox="0 0 180 150"></svg>', '180x150' ),
			'angle bracket in a value'  => array( '<svg data-note="a>b" width="40" height="20"></svg>', '40x20' ),
			'commented-out svg first'   => array( '<!-- <svg width="1" height="1"> --><svg viewBox="0 0 180 150"></svg>', '180x150' ),
			'svg not the root'          => array( '<g><svg width="40" height="20"></svg></g>', '' ),
			'tiny box keeps its ratio'  => array( '<svg viewBox="0 0 0.4 0.2"></svg>', '2x1' ),
			'half box keeps its ratio'  => array( '<svg viewBox="0 0 2.5 1"></svg>', '5x2' ),
			'authored size is rounded'  => array( '<svg width="100.5" height="33.3" viewBox="0 0 2.5 1"></svg>', '101x33' ),
			'authored px is rounded'    => array( '<svg width="90.4px" height="40.6px"></svg>', '90x41' ),
			'not svg'                   => array( 'nothing here', '' ),
		);
	}

	/**
	 * A side outside 0.01 to 1e6, or not a finite positive number, gives no
	 * size and raises nothing: no later arithmetic may divide by zero or
	 * overflow.
	 *
	 * @param string $svg Root markup.
	 */
	#[DataProvider( 'provide_hostile_svg_sizes' )]
	public function test_svg_dimensions_refuse_hostile_sizes( string $svg ): void {
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Turns any warning into a failure for this test.
			static function ( int $errno, string $errstr ): bool {
				throw new \ErrorException( $errstr, 0, $errno );
			}
		);
		try {
			$this->assertNull( salt_svg_dimensions( $svg ) );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function provide_hostile_svg_sizes(): array {
		return array(
			'huge and underflowing'  => array( '<svg viewBox="0 0 1e30 5e-300"></svg>' ),
			'huge long side'         => array( '<svg viewBox="0 0 1e30 10"></svg>' ),
			'just above the ceiling' => array( '<svg viewBox="0 0 1000001 10"></svg>' ),
			'huge square'            => array( '<svg viewBox="0 0 1e305 1e305"></svg>' ),
			'tiny short side'        => array( '<svg viewBox="0 0 10 5e-300"></svg>' ),
			'just below the floor'   => array( '<svg viewBox="0 0 10 0.009"></svg>' ),
			'tiny square'            => array( '<svg viewBox="0 0 1e-5 1e-5"></svg>' ),
			'zero side'              => array( '<svg viewBox="0 0 0 10"></svg>' ),
			'negative side'          => array( '<svg viewBox="0 0 -10 10"></svg>' ),
			'overflows to INF'       => array( '<svg viewBox="0 0 1e999 10"></svg>' ),
			'INF text'               => array( '<svg viewBox="0 0 INF 10"></svg>' ),
			'NaN text'               => array( '<svg viewBox="0 0 NAN 10"></svg>' ),
			'authored huge width'    => array( '<svg width="1e30" height="1"></svg>' ),
			'authored huge digits'   => array( '<svg width="' . str_repeat( '9', 400 ) . '" height="1"></svg>' ),
			'authored tiny height'   => array( '<svg width="100" height="0.001"></svg>' ),
			'authored zero height'   => array( '<svg width="100" height="0"></svg>' ),
		);
	}

	public function test_svg_attachment_gets_width_and_height_from_its_file(): void {
		$tmp = (string) tempnam( sys_get_temp_dir(), 'salt-svg-' );
		file_put_contents( $tmp, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 180 150"><path d="M0 0h1"/></svg>' );
		$GLOBALS['salt_test_attachments'][334] = array(
			'mime' => 'image/svg+xml',
			'file' => $tmp,
		);

		$metadata = salt_svg_attachment_metadata( array( 'filesize' => 90 ), 334 );
		unlink( $tmp );

		$this->assertSame(
			array(
				'filesize' => 90,
				'width'    => 180,
				'height'   => 150,
			),
			$metadata
		);
	}

	public function test_attachment_metadata_leaves_other_types_and_sized_svgs_alone(): void {
		$GLOBALS['salt_test_attachments'][5] = array(
			'mime' => 'image/png',
			'file' => '/nonexistent/never-read.png',
		);
		$GLOBALS['salt_test_attachments'][6] = array(
			'mime' => 'image/svg+xml',
			'file' => '/nonexistent/never-read.svg',
		);

		$sized = array(
			'width'  => 40,
			'height' => 20,
		);

		$this->assertSame( array(), salt_svg_attachment_metadata( array(), 5 ) );
		$this->assertSame( $sized, salt_svg_attachment_metadata( $sized, 6 ) );
		$this->assertSame( array(), $this->logs() );
	}

	public function test_svg_attachment_without_a_size_is_logged_and_left_alone(): void {
		$GLOBALS['salt_test_attachments'][7] = array(
			'mime' => 'image/svg+xml',
			'file' => '/nonexistent/missing.svg',
		);

		$this->assertSame( array(), salt_svg_attachment_metadata( array(), 7 ) );
		$this->assertStringContainsString( 'SVG attachment 7 has no usable width', implode( "\n", $this->logs() ) );
	}
}
