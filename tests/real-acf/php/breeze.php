<?php
/**
 * The Breeze check's site half (HARNESS ONLY, run by tests/real-acf/breeze.mjs
 * through run.sh). Breeze is the plugin Cloudways installs on every site; run.sh
 * unzips the pinned release into the site's plugins. The modes:
 *
 *   on   activates Breeze as a site owner would (its page cache and its
 *        defaults, Preload Links among them), empties its page cache so the
 *        next request is built by WordPress, and prints the home page's
 *        address. Fails if Preload Links is not on.
 *   headers  runs Breeze's capture of the headers it replays from its page
 *        cache and prints the stored list as JSON (null if none was stored).
 *   off  deactivates Breeze and fails unless its page cache is gone, so no
 *        later phase is served from it.
 *
 * Activation writes Breeze's own "[Breeze Preload]" diagnostic to debug.log
 * (WP_DEBUG_LOG is on); notices.php passes over that prefix alone.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php'; // Breeze's activation calls WP_Filesystem(), as in wp-admin.

$salt_breeze_mode   = (string) ( $argv[1] ?? '' );
$salt_breeze_plugin = 'breeze/breeze.php';
$salt_breeze_cache  = WP_CONTENT_DIR . '/cache/breeze';

if ( 'on' === $salt_breeze_mode ) {
	$salt_breeze_result = activate_plugin( $salt_breeze_plugin );
	if ( is_wp_error( $salt_breeze_result ) ) {
		fwrite( STDERR, 'Breeze did not activate: ' . $salt_breeze_result->get_error_message() . "\n" );
		exit( 1 );
	}
	$salt_breeze_preload = get_option( 'breeze_preload_settings' )['breeze-preload-links'] ?? '';
	if ( '1' !== (string) $salt_breeze_preload ) {
		fwrite( STDERR, "Breeze's Preload Links is not on by default\n" );
		exit( 1 );
	}
	if ( is_dir( $salt_breeze_cache ) ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $salt_breeze_cache, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $salt_breeze_file ) {
			$salt_breeze_file->isDir() ? rmdir( $salt_breeze_file->getPathname() ) : unlink( $salt_breeze_file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A throwaway site's cache directory.
		}
	}
	echo esc_url_raw( home_url( '/' ) );
	exit( 0 );
}

if ( in_array( $salt_breeze_mode, array( 'headers', 'unfiltered' ), true ) ) {
	if ( 'unfiltered' === $salt_breeze_mode ) {
		remove_filter( 'breeze_custom_headers_allow', 'salt_breeze_custom_headers_allow', 20 );
	}
	// Breeze's own capture, as an administrator's login or a settings save runs
	// it: a request to the home page, and the header list written to its config.
	// It always asks over https; this site serves http, so that one request goes
	// to the same address over http.
	add_filter(
		'pre_http_request',
		static fn( $pre, array $args, string $url ) => str_starts_with( $url, 'https://' ) && str_contains( $url, '?no-cache=' ) ? wp_remote_request( set_url_scheme( $url, 'http' ), $args ) : $pre,
		10,
		3
	);
	Breeze_ConfigCache::write_config_cache();
	$salt_breeze_config = include WP_CONTENT_DIR . '/breeze-config/breeze-config.php';
	echo wp_json_encode( is_array( $salt_breeze_config ) ? ( $salt_breeze_config['breeze_custom_headers'] ?? null ) : null );
	exit( 0 );
}

if ( 'off' === $salt_breeze_mode ) {
	deactivate_plugins( $salt_breeze_plugin );
	if ( is_plugin_active( $salt_breeze_plugin ) || is_file( WP_CONTENT_DIR . '/advanced-cache.php' ) || is_dir( $salt_breeze_cache ) ) {
		fwrite( STDERR, "Breeze's page cache is still in place after deactivation\n" );
		exit( 1 );
	}
	exit( 0 );
}

fwrite( STDERR, "usage: breeze.php on|off\n" );
exit( 2 );
