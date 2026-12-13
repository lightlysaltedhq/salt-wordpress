<?php
/**
 * The theme's collection addresses survive rules rebuilt without the theme
 * (ID-4400). HARNESS ONLY: run by tests/real-acf/run.sh after the profiles
 * phase, which turns pretty permalinks on, with the site's server up.
 *
 * After a core update, wp-admin/upgrade.php can rebuild the rewrite rules in
 * a request that loads no theme, so the stored rules lose every Salt post
 * type and their addresses answer 404 until the next flush. This rebuilds
 * them that way (php/rewrite-step.php), then checks:
 * - the very next request for the services archive answers 200 and leaves
 *   the theme's rules stored, and a service and a case study answer 200;
 * - a filter that drops the archive's rule on every request
 *   (site/salt-harness-rewrite.php) costs one rebuild and one write in five
 *   requests, not one each;
 * - switching the service module off removes its rules, and on restores them.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';
require __DIR__ . '/seed.php';

/**
 * The stored rewrite rules, read from the database: other processes change them.
 *
 * @return array<string,string>
 */
function salt_rewrite_stored(): array {
	global $wpdb;
	$rules = maybe_unserialize( (string) $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'rewrite_rules'" ) );
	return is_array( $rules ) ? $rules : array();
}

/**
 * Run one php/rewrite-step.php step in its own process.
 *
 * @param string ...$args Step and its arguments.
 * @return bool Whether it succeeded.
 */
function salt_rewrite_step( string ...$args ): bool {
	$command = escapeshellarg( (string) getenv( 'SALT_HARNESS_PHP_BIN' ) ) . ' ' . escapeshellarg( __DIR__ . '/rewrite-step.php' );
	foreach ( $args as $arg ) {
		$command .= ' ' . escapeshellarg( $arg );
	}
	exec( $command . ' 2>&1', $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The harness's own step.
	foreach ( $output as $line ) {
		salt_harness_info( $line );
	}
	return 0 === $status;
}

/**
 * Whether the repair's rate-limit transient is stored.
 *
 * @return bool
 */
function salt_rewrite_limited(): bool {
	global $wpdb;
	return null !== $wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = '_transient_salt_rewrite_repair'" );
}

$archive  = (string) get_post_type_archive_link( 'service' );
$key      = 'services/?$';
$singles  = array();
$services = get_posts(
	array(
		'post_type'   => 'service',
		'numberposts' => 1,
	)
);
$work     = get_posts(
	array(
		'post_type'   => 'work',
		'numberposts' => 1,
	)
);
foreach ( array_merge( $services, $work ) as $item ) {
	$singles[] = (string) get_permalink( $item );
}
salt_harness_result( str_ends_with( $archive, '/services/' ) && 2 === count( $singles ), 'pretty permalinks and a service and a case study to request', $archive . ' ' . implode( ' ', $singles ) );

// What wp-admin/upgrade.php can leave behind after a core update.
delete_transient( 'salt_rewrite_repair' );
$before = count( salt_rewrite_stored() );
$built  = salt_rewrite_step( 'without-theme' );
$after  = salt_rewrite_stored();
salt_harness_result( $built && ! isset( $after[ $key ] ) && count( $after ) < $before, 'rules rebuilt without the theme lose its post types', $before . ' rules before, ' . count( $after ) . ' after, services archive ' . ( isset( $after[ $key ] ) ? 'kept' : 'gone' ) );

list( $status ) = salt_harness_get( $archive );
$repaired       = salt_rewrite_stored();
salt_harness_result( 200 === $status && isset( $repaired[ $key ] ), 'the next request for the services archive answers 200 and stores the theme\'s rules again', 'HTTP ' . $status . ', ' . count( $repaired ) . ' rules stored' );
foreach ( $singles as $single ) {
	list( $status ) = salt_harness_get( $single );
	salt_harness_result( 200 === $status, 'and the single answers 200', $single . ' HTTP ' . $status );
}

// A filter that keeps dropping the rule: one rebuild an hour, not one a request.
$log = dirname( (string) getenv( 'SALT_HARNESS_LOG' ) ) . '/rewrite-rules.log';
delete_transient( 'salt_rewrite_repair' );
update_option( 'salt_harness_drop_services_rule', 1 );
file_put_contents( $log, '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The harness's own log.
for ( $i = 0; $i < 5; $i++ ) {
	salt_harness_get( $archive );
}
$noted = array_count_values( array_filter( explode( "\n", (string) file_get_contents( $log ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The harness's own log.
$noted = array_merge(
	array(
		'rebuild' => 0,
		'write'   => 0,
	),
	$noted
);
salt_harness_result( 1 === $noted['rebuild'] && 1 === $noted['write'] && salt_rewrite_limited(), 'a rule dropped on every request is rebuilt and written once in five requests', $noted['rebuild'] . ' rebuilds, ' . $noted['write'] . ' writes, rate limit ' . ( salt_rewrite_limited() ? 'set' : 'not set' ) );
delete_option( 'salt_harness_drop_services_rule' );
delete_transient( 'salt_rewrite_repair' );

// No module post type has an archive (ID-4439): the repair still notices
// that the singles' rules are gone, by their query variables.
update_option( 'salt_harness_no_module_archives', 1 );
delete_option( 'rewrite_rules' );
salt_harness_get( home_url( '/' ) );
$plain   = salt_rewrite_stored();
$targets = implode( "\n", $plain );
salt_harness_result( ! isset( $plain[ $key ] ) && str_contains( $targets, '?service=' ) && str_contains( $targets, '?work=' ), 'with no module archives, the stored rules hold the singles\' rules and no services archive', count( $plain ) . ' rules' );
delete_transient( 'salt_rewrite_repair' );
$built   = salt_rewrite_step( 'without-theme' );
$targets = implode( "\n", salt_rewrite_stored() );
salt_harness_result( $built && ! str_contains( $targets, '?service=' ), 'rules rebuilt without the theme lose the singles\' rules too' );
foreach ( $singles as $single ) {
	list( $status ) = salt_harness_get( $single );
	salt_harness_result( 200 === $status, 'with no module archives, the next request for a single answers 200', $single . ' HTTP ' . $status );
}
$targets = implode( "\n", salt_rewrite_stored() );
salt_harness_result( str_contains( $targets, '?service=' ) && str_contains( $targets, '?work=' ), 'and the theme\'s rules are stored again' );
delete_option( 'salt_harness_no_module_archives' );
delete_option( 'rewrite_rules' );
delete_transient( 'salt_rewrite_repair' );
salt_harness_get( home_url( '/' ) );
salt_harness_result( isset( salt_rewrite_stored()[ $key ] ), 'archives restored for the steps that follow' );

// Switching the module off drops its rules; on restores them.
$off = salt_rewrite_step( 'service', '0' );
salt_harness_get( home_url( '/' ) );
$rules          = salt_rewrite_stored();
list( $status ) = salt_harness_get( $singles[0] );
salt_harness_result( $off && ! isset( $rules[ $key ] ) && 404 === $status, 'switching the service module off removes its rules', 'services archive rule ' . ( isset( $rules[ $key ] ) ? 'kept' : 'gone' ) . ', service HTTP ' . $status );
$on = salt_rewrite_step( 'service', '1' );
salt_harness_get( home_url( '/' ) );
$rules          = salt_rewrite_stored();
list( $status ) = salt_harness_get( $singles[0] );
salt_harness_result( $on && isset( $rules[ $key ] ) && 200 === $status, 'switching it on restores them', 'services archive rule ' . ( isset( $rules[ $key ] ) ? 'stored' : 'missing' ) . ', service HTTP ' . $status );
delete_transient( 'salt_rewrite_repair' );

salt_harness_exit();
