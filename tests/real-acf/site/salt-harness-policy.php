<?php
/**
 * Plugin Name: Salt harness: template policy edge cases
 *
 * @package Salt\Tests\RealAcf
 */

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only fixture in the disposable site.
if ( isset( $_GET['salt_unbuffered'] ) ) {
	add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_false' );
	add_action(
		'wp_body_open',
		static function () {
			echo '<script>window.saltHarnessInjected = true;</script>';
		}
	);
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Simulate a child header without a charset tag.
if ( isset( $_GET['salt_no_charset'] ) ) {
	add_filter( 'wp_template_enhancement_output_buffer', static fn( $html ) => preg_replace( '/<meta charset="[^"]+">/i', '', $html ) );

	/**
	 * Count the expected diagnostic without hiding unrelated log entries.
	 *
	 * @param string $message Theme diagnostic.
	 */
	function salt_log( string $message ): void {
		static $count = 0;
		if ( str_starts_with( $message, 'No page CSP meta inserted.' ) ) {
			++$count;
			header( 'X-Salt-Fallback-Count: ' . $count );
		} else {
			error_log( 'salt: ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The harness fails on unexpected logs.
		}
	}
}
