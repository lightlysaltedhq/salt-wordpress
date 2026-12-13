<?php
/**
 * Plugin Name: Salt harness: rewrite rule probe
 *
 * HARNESS ONLY. Never shipped. tests/real-acf/run.sh copies this file into
 * the throwaway site's wp-content/mu-plugins. While the option
 * salt_harness_drop_services_rule is set, every read of the stored rewrite
 * rules loses the services archive's rule, as a filter that keeps removing
 * a rule would, and each rebuild of the rules and UPDATE of them is noted in
 * rewrite-rules.log beside debug.log. php/rewrite-repair.php counts them per
 * request. While salt_harness_no_module_archives is set, no module post
 * type has an archive, as a child's register_post_type_args filter can
 * arrange (ID-4439).
 *
 * @package Salt\Tests\RealAcf
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Note one rebuild or write of the rules while the probe is on.
 *
 * @param string $what 'rebuild' or 'write'.
 * @return void
 */
function salt_harness_rewrite_note( string $what ): void {
	if ( get_option( 'salt_harness_drop_services_rule' ) ) {
		file_put_contents( dirname( (string) getenv( 'SALT_HARNESS_LOG' ) ) . '/rewrite-rules.log', $what . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- The harness's own log.
	}
}

/**
 * Drop the services archive's rule from the stored rules as they are read.
 *
 * @param mixed $rules Stored rules.
 * @return mixed
 */
function salt_harness_drop_services_rule( $rules ) {
	if ( is_array( $rules ) && get_option( 'salt_harness_drop_services_rule' ) ) {
		unset( $rules['services/?$'] );
	}
	return $rules;
}
add_filter( 'option_rewrite_rules', 'salt_harness_drop_services_rule' );
add_action( 'generate_rewrite_rules', static fn() => salt_harness_rewrite_note( 'rebuild' ) );
// Before the UPDATE query: it is sent even when it then changes no row.
add_action( 'update_option', static fn( $option ) => 'rewrite_rules' === $option && salt_harness_rewrite_note( 'write' ) );
add_filter(
	'register_post_type_args',
	static function ( array $args, string $post_type ): array {
		if ( get_option( 'salt_harness_no_module_archives' ) && function_exists( 'salt_module_cpts' ) && in_array( $post_type, salt_module_cpts(), true ) ) {
			$args['has_archive'] = false;
		}
		return $args;
	},
	20,
	2
);
