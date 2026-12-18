<?php
/**
 * Optional wp-config.php include, before wp-settings.php and advanced-cache.php.
 * See docs/HOSTING.md. No WordPress functions are available this early.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'SALT_HSTS_MAX_AGE' ) || ! is_int( SALT_HSTS_MAX_AGE ) || SALT_HSTS_MAX_AGE < 0 ) {
	return;
}

// Use the server's HTTPS flag only. A request header is not proof of TLS.
if ( in_array( $_SERVER['HTTPS'] ?? '', array( 'on', '1' ), true ) && ! headers_sent() ) {
	header( 'Strict-Transport-Security: max-age=' . SALT_HSTS_MAX_AGE );
}
