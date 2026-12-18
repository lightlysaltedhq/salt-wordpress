<?php
/** Forward virtual sitemap XML and robots.txt to WordPress as a normal web server would. */
$salt_path = filter_var( $_SERVER['REQUEST_URI'] ?? '', FILTER_SANITIZE_URL ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- WordPress is not loaded in the CLI router.
// Exercise the pre-WordPress include, including a cache returning before theme load.
if ( PHP_SAPI === 'cli-server' && preg_match( '~^/salt-hsts/(https|http)/(on|off|withdraw)/(hit|miss)$~D', $salt_path, $salt_case ) ) {
	define( 'ABSPATH', getenv( 'SALT_HARNESS_WP' ) . '/' );
	$_SERVER['HTTPS'] = 'https' === $salt_case[1] ? 'on' : 'off';
	if ( 'off' !== $salt_case[2] ) {
		define( 'SALT_HSTS_MAX_AGE', 'on' === $salt_case[2] ? 300 : 0 );
	}
	require dirname( __DIR__, 3 ) . '/inc/hsts.php';
	if ( 'hit' === $salt_case[3] ) {
		echo 'Cached HTML';
		return true;
	}
	$_SERVER['REQUEST_URI'] = '/';
	$_SERVER['HTTPS']       = 'off'; // The harness's WordPress origin is HTTP.
	require ABSPATH . 'index.php';
	return true;
}
if ( PHP_SAPI === 'cli-server' && preg_match( '~^/(wp-sitemap[^/]*\.xml|robots\.txt)$~D', $salt_path ) ) {
	require getenv( 'SALT_HARNESS_WP' ) . '/index.php';
	return true;
}
return false;
