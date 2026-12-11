<?php
/**
 * One step of php/rewrite-repair.php, in its own process. HARNESS ONLY.
 *
 * - `without-theme`: rebuilds the rewrite rules as wp-admin/upgrade.php's
 *   request can after a core update. WP_INSTALLING is defined before
 *   WordPress loads, as upgrade.php defines it, so neither the theme nor a
 *   plugin is loaded and no Salt post type is registered.
 * - `service 0|1`: switches the service module off or on through ACF, as
 *   saving Site Settings does.
 *
 * @package Salt\Tests\RealAcf
 */

$salt_rewrite_step = (string) ( $argv[1] ?? '' );
if ( 'without-theme' === $salt_rewrite_step ) {
	define( 'WP_INSTALLING', true );
}

require __DIR__ . '/wp.php';

if ( 'without-theme' === $salt_rewrite_step ) {
	if ( function_exists( 'salt_module_enabled' ) ) {
		fwrite( STDERR, "the theme loaded\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI.
		exit( 1 );
	}
	flush_rewrite_rules( false );
} elseif ( 'service' === $salt_rewrite_step ) {
	update_field( 'field_salt_options_modules_service', (int) ( $argv[2] ?? 1 ), 'option' );
} else {
	fwrite( STDERR, "usage: rewrite-step.php without-theme | service 0|1\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI.
	exit( 2 );
}
