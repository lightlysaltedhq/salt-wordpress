<?php
/**
 * Whether the stored rewrite rules have lost the module post types'
 * (inc/modules.php, ID-4400 and ID-4439). Each test runs in its own process
 * with tests/shims/rewrite.php, so no other test sees its post types.
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrite repair tests.
 */
final class RewriteRepairTest extends SaltTestCase {

	/**
	 * Stored rules as a full rebuild with the theme leaves them, for services
	 * (archive at services/) and case studies (no archive).
	 *
	 * @return array<string,string>
	 */
	private function theme_rules(): array {
		return array(
			'services/?$'                          => 'index.php?post_type=service',
			'services/([^/]+)(?:/([0-9]+))?/?$'    => 'index.php?service=$matches[1]&page=$matches[2]',
			'work/([^/]+)(?:/([0-9]+))?/?$'        => 'index.php?work=$matches[1]&page=$matches[2]',
			'([^/]+)(?:/([0-9]+))?/?$'             => 'index.php?name=$matches[1]&page=$matches[2]',
			'category/(.+?)/?$'                    => 'index.php?category_name=$matches[1]',
			'services/[^/]+/attachment/([^/]+)/?$' => 'index.php?attachment=$matches[1]',
		);
	}

	/**
	 * Services with an archive and case studies without one.
	 *
	 * @return void
	 */
	private function register(): void {
		require dirname( __DIR__ ) . '/shims/rewrite.php';
		$GLOBALS['wp_rewrite'] = new WP_Rewrite();
		salt_test_register_post_type( 'service', true, 'services' );
		salt_test_register_post_type( 'work', false, 'work' );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_the_theme_s_own_rules_are_complete(): void {
		$this->register();

		$this->assertFalse( salt_module_rules_missing( $this->theme_rules() ) );
	}

	/**
	 * The gap ID-4439 closes: with no module archive at all, the archive
	 * check alone sees nothing missing.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_rules_without_any_module_s_singles_are_missing_when_no_module_has_an_archive(): void {
		require dirname( __DIR__ ) . '/shims/rewrite.php';
		$GLOBALS['wp_rewrite'] = new WP_Rewrite();
		salt_test_register_post_type( 'service', false, 'services' );
		salt_test_register_post_type( 'work', false, 'work' );
		$rebuilt = array(
			'([^/]+)(?:/([0-9]+))?/?$' => 'index.php?name=$matches[1]&page=$matches[2]',
			'category/(.+?)/?$'        => 'index.php?category_name=$matches[1]',
		);

		$this->assertSame( array(), salt_module_archive_rules() );
		$this->assertTrue( salt_module_rules_missing( $rebuilt ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_one_module_s_singles_missing_counts(): void {
		$this->register();
		$rules = $this->theme_rules();
		unset( $rules['work/([^/]+)(?:/([0-9]+))?/?$'] );

		$this->assertTrue( salt_module_rules_missing( $rules ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_missing_archive_still_counts(): void {
		$this->register();
		$rules = $this->theme_rules();
		unset( $rules['services/?$'] );

		$this->assertTrue( salt_module_rules_missing( $rules ) );
	}

	/**
	 * Another rule whose query variable merely starts or ends like a
	 * module's (service_area=, post_type=service) does not stand in for it.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_similar_query_variable_does_not_stand_in(): void {
		$this->register();
		$rules = $this->theme_rules();
		unset( $rules['services/([^/]+)(?:/([0-9]+))?/?$'] );
		$rules['areas/([^/]+)/?$'] = 'index.php?service_area=$matches[1]';

		$this->assertTrue( salt_module_rules_missing( $rules ) );
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState( false )]
	public function test_a_module_switched_off_is_not_expected(): void {
		$this->register();
		unset( $GLOBALS['salt_test_post_types']['work'] );
		$rules = $this->theme_rules();
		unset( $rules['work/([^/]+)(?:/([0-9]+))?/?$'] );

		$this->assertFalse( salt_module_rules_missing( $rules ) );
	}
}
