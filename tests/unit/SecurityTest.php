<?php
/**
 * Security baseline: CSP nonce, headers (SEC06), tokenless updater
 * (SEC03), ACF guard (DEP01).
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

// The theme's own breeze_custom_headers_allow callback, as loading it
// registered it (each test starts with no hooks).
$GLOBALS['salt_breeze_headers_snapshot'] = $GLOBALS['salt_test_hooks']['breeze_custom_headers_allow'] ?? array();

final class SecurityTest extends SaltTestCase {

	public function test_csp_nonce_is_stable_within_request_and_urlsafe(): void {
		$nonce = salt_csp_nonce();

		$this->assertSame( $nonce, salt_csp_nonce(), 'Nonce must be stable per request.' );
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9_-]{20,}$/', $nonce );
	}

	public function test_only_the_consent_api_settings_script_gets_the_csp_nonce(): void {
		$stamped = salt_consent_api_script_nonce( array( 'id' => 'wp-consent-api-js-extra' ) );
		$other   = salt_consent_api_script_nonce( array( 'id' => 'some-plugin-js-extra' ) );

		$this->assertSame( salt_csp_nonce(), $stamped['nonce'] ?? null );
		$this->assertArrayNotHasKey( 'nonce', $other );
	}

	public function test_only_breezes_prefetch_settings_script_gets_the_csp_nonce(): void {
		$stamped = salt_breeze_prefetch_script_nonce( array( 'id' => 'breeze-prefetch-js-extra' ) );
		$file    = salt_breeze_prefetch_script_nonce( array( 'id' => 'breeze-prefetch-js-after' ) );
		$other   = salt_breeze_prefetch_script_nonce( array( 'id' => 'some-plugin-js-extra' ) );
		$no_id   = salt_breeze_prefetch_script_nonce( array( 'type' => 'text/javascript' ) );

		$this->assertSame( salt_csp_nonce(), $stamped['nonce'] ?? null );
		$this->assertArrayNotHasKey( 'nonce', $file );
		$this->assertArrayNotHasKey( 'nonce', $other );
		$this->assertArrayNotHasKey( 'nonce', $no_id );
	}

	public function test_breeze_may_replay_every_default_header_but_the_csp(): void {
		// Breeze 2.6.7's defaults (inc/cache/config-cache.php), the CSP written in mixed case.
		$others = array( 'x-frame-options', 'referrer-policy', 'strict-transport-security', 'X-Content-Type-Options', 'Access-Control-Allow-Origin', 'Cross-Origin-Opener-Policy', 'Cross-Origin-Embedder-Policy', 'Cross-Origin-Resource-Policy', 'Permissions-Policy', 'X-XSS-Protection' );

		$this->assertSame( $others, salt_breeze_custom_headers_allow( array_merge( array( 'Content-Security-Policy' ), $others ) ) );
		$this->assertSame( array( 'x-frame-options', 'Permissions-Policy' ), salt_breeze_custom_headers_allow( array( 'x-frame-options', 'content-security-policy', 'CONTENT-SECURITY-POLICY', 'Permissions-Policy' ) ) );
	}

	public function test_breeze_headers_filter_takes_a_non_array_without_error(): void {
		$this->assertSame( array(), salt_breeze_custom_headers_allow( null ) );
		$this->assertSame( array(), salt_breeze_custom_headers_allow( 'Content-Security-Policy' ) );
		$this->assertSame( array( 'x-frame-options' ), salt_breeze_custom_headers_allow( 'x-frame-options' ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_breeze_cannot_replay_an_old_hsts_policy_during_withdrawal(): void {
		define( 'SALT_HSTS_MAX_AGE', 0 );
		$this->assertSame( array( 'Permissions-Policy' ), salt_breeze_custom_headers_allow( array( 'Strict-Transport-Security', 'Permissions-Policy', 'Content-Security-Policy' ) ) );
	}

	public function test_loading_the_theme_takes_the_csp_off_breezes_header_list(): void {
		$GLOBALS['salt_test_hooks']['breeze_custom_headers_allow'] = $GLOBALS['salt_breeze_headers_snapshot'];

		$allowed = apply_filters( 'breeze_custom_headers_allow', array( 'Content-Security-Policy', 'x-frame-options', 'X-Content-Type-Options' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- As Breeze applies it.

		$this->assertSame( array( 'x-frame-options', 'X-Content-Type-Options' ), $allowed );
	}

	public function test_only_core_speculation_rules_get_the_csp_nonce(): void {
		$stamped = salt_speculation_rules_script_nonce( array( 'type' => 'speculationrules' ) );
		$other   = salt_speculation_rules_script_nonce( array( 'type' => 'text/javascript' ) );
		$untyped = salt_speculation_rules_script_nonce( array( 'id' => 'some-plugin-js-after' ) );

		$this->assertSame( salt_csp_nonce(), $stamped['nonce'] ?? null );
		$this->assertArrayNotHasKey( 'nonce', $other );
		$this->assertArrayNotHasKey( 'nonce', $untyped );
	}

	public function test_security_headers_ship_the_baseline_set(): void {
		$headers = salt_security_headers();

		$this->assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		$this->assertSame( 'strict-origin-when-cross-origin', $headers['Referrer-Policy'] );
		$this->assertArrayHasKey( 'Permissions-Policy', $headers );

		$csp = $headers['Content-Security-Policy'];
		$this->assertStringContainsString( "default-src 'self'", $csp );
		$this->assertStringContainsString( "'nonce-" . salt_csp_nonce() . "'", $csp );
		$this->assertStringContainsString( "object-src 'none'", $csp );
		$this->assertStringContainsString( "frame-ancestors 'self'", $csp );
	}

	/**
	 * WordPress 7.2's admin-bar icons carry style="fill: none". The policy
	 * allows exactly that attribute value by hash and widens nothing else:
	 * style-src gets no 'unsafe-hashes' (which would let its element hashes
	 * match attributes too) and nothing gets 'unsafe-inline'.
	 */
	public function test_csp_allows_only_the_admin_bar_icon_style_attribute(): void {
		$csp = salt_security_headers()['Content-Security-Policy'];

		// printf 'fill: none' | openssl dgst -sha256 -binary | base64.
		$this->assertStringContainsString( "; style-src-attr 'unsafe-hashes' 'sha256-Jh3Gf8JK9SqzKaHxjKaQQj8lf0Ry8jxPmUAX4ce5Xn8=';", $csp );
		$this->assertDoesNotMatchRegularExpression( "/style-src [^;]*'unsafe-hashes'/", $csp );
		$this->assertStringNotContainsString( "'unsafe-inline'", $csp );
	}

	public function test_csp_contains_no_third_party_origin(): void {
		$csp = salt_security_headers()['Content-Security-Policy'];

		$this->assertDoesNotMatchRegularExpression(
			'#https?://#',
			$csp,
			'PRIV01: no external origin may be allow-listed while salt_consent() is a fail-closed stub.'
		);
	}

	public function test_csp_policy_is_filterable_for_sites(): void {
		add_filter( 'salt_csp_policy', static fn( string $csp ): string => $csp . '; report-uri /csp', 20 );

		$this->assertStringContainsString( 'report-uri /csp', salt_security_headers()['Content-Security-Policy'] );
	}

	/**
	 * The policies a site's filter may send, each with 'unsafe-inline' in one
	 * script or style directive: added to a stock one, or in one it adds.
	 *
	 * @return array<string,array{string,string}> Directive => [policy addition, directive].
	 */
	public static function unsafe_inline_directives(): array {
		return array(
			'script-src'      => array( "script-src 'self' 'unsafe-inline'", 'script-src' ),
			'script-src-elem' => array( "script-src-elem 'self' 'unsafe-inline'", 'script-src-elem' ),
			'style-src'       => array( "style-src 'self' 'UNSAFE-INLINE'", 'style-src' ),
			'style-src-elem'  => array( "style-src-elem 'self' 'unsafe-inline'", 'style-src-elem' ),
		);
	}

	/**
	 * 'unsafe-inline' in a script or style directive is kept, and logged once
	 * a request, naming the directive: the policy is built twice a request
	 * (for its headers, then for the finished page). Separate process: the warning
	 * is once per process.
	 *
	 * @param string $addition  The directive the site's filter adds.
	 * @param string $directive Its name.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	#[DataProvider( 'unsafe_inline_directives' )]
	public function test_unsafe_inline_in_a_script_or_style_directive_is_kept_and_logged_once( string $addition, string $directive ): void {
		add_filter( 'salt_csp_policy', static fn( string $csp ): string => $addition . '; ' . $csp, 20 );

		$csp = salt_security_headers()['Content-Security-Policy'];
		salt_security_headers();

		$this->assertStringContainsString( $addition, $csp, 'The policy is kept.' );
		$this->assertCount( 1, $this->logs(), implode( ' | ', $this->logs() ) );
		$this->assertStringContainsString( "'unsafe-inline' in {$directive}.", $this->logs()[0] );
	}

	/**
	 * The stock policy logs nothing: its style-src-attr carries
	 * 'unsafe-hashes', which is not 'unsafe-inline'. Separate process, so an
	 * earlier warning cannot hide one here.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_stock_policy_logs_no_unsafe_inline_warning(): void {
		$csp = salt_security_headers()['Content-Security-Policy'];
		salt_security_headers();

		$this->assertStringContainsString( "'unsafe-hashes'", $csp );
		$this->assertSame( array(), $this->logs() );
	}

	/**
	 * The page's own <meta> copy of the policy (ID-4452) leaves out the
	 * directives a browser ignores there, whatever their case, and keeps
	 * every other directive and its sources in order.
	 */
	public function test_meta_policy_leaves_out_what_a_meta_policy_ignores(): void {
		$csp = "default-src 'self'; FRAME-ANCESTORS 'self';  script-src 'self' 'sha256-abc=' ; report-uri /csp; sandbox allow-forms; object-src 'none';";

		$this->assertSame( "default-src 'self'; script-src 'self' 'sha256-abc='; object-src 'none'", salt_csp_meta_policy( $csp ) );
	}

	/**
	 * Of the stock policy, only frame-ancestors goes: the meta copy is the
	 * header's policy otherwise, so neither refuses what the other allows.
	 */
	public function test_meta_policy_of_the_stock_policy_drops_only_frame_ancestors(): void {
		$csp = salt_security_headers()['Content-Security-Policy'];

		$this->assertStringEndsWith( "; frame-ancestors 'self'", $csp );
		$this->assertSame( substr( $csp, 0, -strlen( "; frame-ancestors 'self'" ) ), salt_csp_meta_policy( $csp ) );
	}

	/**
	 * Where Salt sent no policy (another plugin owns the CSP, or wp-admin),
	 * the page gets no <meta> policy, with or without the buffer.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_no_meta_policy_where_salt_sent_no_policy(): void {
		$page = '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>x</title></head><body></body></html>';

		$this->assertSame( $page, salt_insert_page_policy_meta( $page ) );
		$this->expectOutputString( '' );
		salt_unbuffered_page_policy();
	}

	public function test_replayable_header_never_applies_an_independent_inline_policy(): void {
		$policy = "default-src 'self'; SCRIPT-SRC 'self'; style-src-elem 'none'; style-src-attr 'unsafe-hashes' 'sha256-x'; child-src 'nonce-abc'; img-src 'sha384-def'; font-src 'SHA512-ghi'; frame-ancestors 'none'; report-uri /reports";
		$this->assertSame( "frame-ancestors 'none'; report-uri /reports", salt_csp_header_policy( $policy ) );
		$stock = salt_csp_header_policy( salt_security_headers()['Content-Security-Policy'] );
		$this->assertStringContainsString( "object-src 'none'", $stock );
		$this->assertStringContainsString( "frame-ancestors 'self'", $stock );
		$this->assertDoesNotMatchRegularExpression( '/nonce-|sha256-|default-src|script-src|style-src/', $stock );
	}

	// -----------------------------------------------------------------------
	// SEC03 — tokenless updater.
	// -----------------------------------------------------------------------

	/**
	 * Updates carry no credential (SC-005). A fresh PHP process loads the
	 * theme exactly as a site does, with a leftover SALT_UPDATER_TOKEN from
	 * wp-config.php defined, and runs GitHub requests for this repo through
	 * the http_request_args filter: none may gain an Authorization header.
	 * A subprocess, because setUp() clears the hooks the bootstrap registered.
	 */
	public function test_no_authorization_header_is_added_to_github_requests(): void {
		$urls = array(
			'https://api.github.com/repos/lightlysaltedhq/salt-wordpress/tags',
			'https://api.github.com/repos/lightlysaltedhq/salt-wordpress/zipball/v6.0.0',
			'https://codeload.github.com/lightlysaltedhq/salt-wordpress/legacy.zip/refs/tags/v6.0.0',
			'https://github.com/lightlysaltedhq/salt-wordpress/archive/refs/tags/v6.0.0.zip',
			'https://raw.githubusercontent.com/lightlysaltedhq/salt-wordpress/main/style.css',
		);
		$code = 'define( "SALT_UPDATER_TOKEN", "leftover-token" ); require $argv[1];'
			. ' $out = array(); foreach ( array_slice( $argv, 2 ) as $url ) {'
			. ' $out[ $url ] = apply_filters( "http_request_args", array( "headers" => array( "Accept" => "application/vnd.github+json" ) ), $url ); }'
			. ' echo json_encode( $out );';

		$command = escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' ' . escapeshellarg( __DIR__ . '/../bootstrap.php' )
			. ' ' . implode( ' ', array_map( 'escapeshellarg', $urls ) );
		$out     = shell_exec( $command ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- test-only subprocess.
		$this->assertIsString( $out );

		$requests = json_decode( $out, true );
		$this->assertIsArray( $requests, 'The subprocess must print JSON: ' . $out );
		$this->assertCount( count( $urls ), $requests );
		foreach ( $urls as $url ) {
			$this->assertSame( array( 'Accept' => 'application/vnd.github+json' ), $requests[ $url ]['headers'], $url );
		}
	}

	public function test_updater_header_constants_match_the_theme_header(): void {
		$root  = dirname( __DIR__, 2 );
		$style = (string) file_get_contents( $root . '/style.css' );
		$boot  = (string) file_get_contents( $root . '/functions.php' );

		$this->assertMatchesRegularExpression( '/^GitHub Theme URI:\s*' . preg_quote( SALT_UPDATE_REPO, '/' ) . '\s*$/m', $style );
		$this->assertMatchesRegularExpression( '#^Update URI:\s*https://github\.com/' . preg_quote( SALT_UPDATE_REPO, '#' ) . '\s*$#m', $style );

		$this->assertSame( 1, preg_match( '/^Version:\s*(\S+)\s*$/m', $style, $header ) );
		$this->assertSame( 1, preg_match( "/define\(\s*'SALT_VERSION',\s*'([^']+)'\s*\)/", $boot, $constant ) );
		$this->assertSame( $header[1], $constant[1], 'SALT_VERSION must equal the style.css Version header.' );
	}

	public function test_folder_notice_shows_only_for_a_wrong_folder_and_a_capable_user(): void {
		$this->assertSame( '', salt_updater_folder_notice( 'salt-wordpress', true ), 'Right folder: no notice.' );
		$this->assertSame( '', salt_updater_folder_notice( 'salt', false ), 'No switch_themes: no notice.' );

		$html = salt_updater_folder_notice( 'salt', true );
		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringContainsString( 'from &quot;salt&quot; to &quot;salt-wordpress&quot;', $html );

		$hostile = salt_updater_folder_notice( '<script>x</script>', true );
		$this->assertStringNotContainsString( '<script>', $hostile, 'The folder name is escaped.' );
	}

	// -----------------------------------------------------------------------
	// DEP01 — ACF guard.
	// -----------------------------------------------------------------------

	public function test_acf_active_mirrors_function_existence(): void {
		$this->assertSame( function_exists( 'acf_add_local_field_group' ), salt_acf_active() );
	}

	/**
	 * Without ACF the logo keeps the field's 48px default, in its args and
	 * in the nonce'd head rule. Separate process: ACF's shim, once another
	 * test loads it, outlives the test.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_without_acf_the_logo_keeps_its_48px_default(): void {
		require_once dirname( __DIR__, 2 ) . '/inc/services/chrome.php';
		$this->assertFalse( salt_acf_active() );

		$this->assertSame( 48, salt_logo_args()['height'] );
		ob_start();
		salt_output_theme_vars_css();
		$this->assertStringContainsString( '.salt-logo{--logo-height:48px}</style>', (string) ob_get_clean() );
	}

	/**
	 * Core's global styles print inside the theme's nonce'd style, ahead of
	 * the theme's own rules. A
	 * stylesheet that would close the element early is left out, as core's
	 * own printer leaves it out. Separate process: the stand-in
	 * wp_get_global_stylesheet() outlives the test.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_core_global_styles_print_in_the_nonced_theme_style(): void {
		require_once dirname( __DIR__, 2 ) . '/inc/services/chrome.php';
		$GLOBALS['salt_test_global_stylesheet'] = ':root{--wp--preset--color--black:#000000}';
		if ( ! function_exists( 'wp_get_global_stylesheet' ) ) {
			/**
			 * Stand-in for core's global stylesheet.
			 *
			 * @return string
			 */
			function wp_get_global_stylesheet(): string {
				return $GLOBALS['salt_test_global_stylesheet'];
			}
		}

		ob_start();
		salt_output_theme_vars_css();
		$this->assertMatchesRegularExpression( '#<style id="salt-theme-vars" nonce="[^"]+">:root\{--wp--preset--color--black:\#000000\}\.salt-logo\{--logo-height:48px\}</style>#', (string) ob_get_clean() );

		$GLOBALS['salt_test_global_stylesheet'] = 'a{}</style><script>x()</script>';
		ob_start();
		salt_output_theme_vars_css();
		$this->assertStringContainsString( 'nonce="', $out = (string) ob_get_clean() );
		$this->assertStringNotContainsString( '<script>', $out );
	}

	public function test_acf_notice_message_covers_absent_outdated_and_ok(): void {
		$this->assertNull( salt_acf_notice_message( true, true, '6.4.1' ), 'Healthy ACF: no notice.' );

		$absent = salt_acf_notice_message( false, false, '' );
		$this->assertIsString( $absent );
		$this->assertStringContainsString( 'not active', $absent );
		$this->assertStringContainsString( 'nothing will fatal', $absent );

		$outdated = salt_acf_notice_message( true, false, '5.9.0' );
		$this->assertIsString( $outdated );
		$this->assertStringContainsString( SALT_MIN_ACF_VERSION, $outdated );
		$this->assertStringContainsString( '5.9.0', $outdated );
	}

	public function test_field_key_convention_violations_are_logged_in_debug(): void {
		salt_assert_field_keys(
			array(
				array(
					'key'  => 'field_wrong_prefix_name',
					'name' => 'x',
				),
			)
		);

		$this->assertNotEmpty( $this->logs() );
		$this->assertStringContainsString( 'DATA02', $this->logs()[0] );
	}
}
