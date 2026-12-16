<?php
/**
 * Redirect shims: the paged state, the queried object, and a
 * wp_safe_redirect() that stops the request by throwing, so a handler that
 * redirects and exits can be driven without ending the test run.
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown by the wp_safe_redirect() shim in place of the redirect.
 */
final class Salt_Test_Redirect extends RuntimeException {

	/**
	 * Where the redirect was sent.
	 *
	 * @var string
	 */
	public string $location;

	/**
	 * The redirect's status.
	 *
	 * @var int
	 */
	public int $status;

	/**
	 * @param string $location Where the redirect was sent.
	 * @param int    $status   The redirect's status.
	 */
	public function __construct( string $location, int $status ) {
		parent::__construct( "Redirected ({$status}) to {$location}" );
		$this->location = $location;
		$this->status   = $status;
	}
}

if ( ! function_exists( 'is_paged' ) ) {
	/**
	 * is_paged shim — the `paged` query var past 1.
	 *
	 * @return bool
	 */
	function is_paged(): bool {
		return (int) ( $GLOBALS['salt_test_query_vars']['paged'] ?? 0 ) > 1;
	}
}

if ( ! function_exists( 'get_queried_object_id' ) ) {
	/**
	 * get_queried_object_id shim — $GLOBALS['salt_test_queried_id'].
	 *
	 * @return int
	 */
	function get_queried_object_id(): int {
		return (int) ( $GLOBALS['salt_test_queried_id'] ?? 0 );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	/**
	 * wp_safe_redirect shim — throws Salt_Test_Redirect.
	 *
	 * @param string $location Where to send the request.
	 * @param int    $status   HTTP status.
	 * @return never
	 * @throws Salt_Test_Redirect Always.
	 */
	function wp_safe_redirect( string $location, int $status = 302 ) {
		throw new Salt_Test_Redirect( $location, $status );
	}
}
