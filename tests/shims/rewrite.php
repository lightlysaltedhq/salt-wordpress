<?php
/**
 * Just enough of WP_Rewrite and the post type registry for the rewrite
 * repair's checks (RewriteRepairTest). Not loaded by the bootstrap: each
 * test that needs it runs in its own process and requires it, so no other
 * test sees a post type registry.
 *
 * @package Salt\Tests
 */

// Two WordPress classes stand in here together, as in tests/wp-shims.php.
// phpcs:disable Generic.Files.OneObjectStructurePerFile

if ( ! class_exists( 'WP_Rewrite' ) ) {
	/**
	 * Pretty permalinks with the default front.
	 */
	class WP_Rewrite {
		/**
		 * Permalink front.
		 *
		 * @var string
		 */
		public $front = '/';

		/**
		 * Rewrite root.
		 *
		 * @var string
		 */
		public $root = '';

		/**
		 * Pretty permalinks on.
		 *
		 * @return bool
		 */
		public function using_permalinks(): bool {
			return true;
		}
	}
}

if ( ! class_exists( 'WP_Post_Type' ) ) {
	/**
	 * A registered post type's rewrite settings.
	 */
	class WP_Post_Type {
		/**
		 * Archive: false, true or its slug.
		 *
		 * @var bool|string
		 */
		public $has_archive = false;

		/**
		 * Rewrite settings, or false for none.
		 *
		 * @var array|false
		 */
		public $rewrite = false;

		/**
		 * Query variable, or false.
		 *
		 * @var string|false
		 */
		public $query_var = false;
	}
}

if ( ! function_exists( 'get_post_type_object' ) ) {
	/**
	 * A post type from $GLOBALS['salt_test_post_types'].
	 *
	 * @param string $post_type Post type.
	 * @return WP_Post_Type|null
	 */
	function get_post_type_object( string $post_type ): ?WP_Post_Type {
		return $GLOBALS['salt_test_post_types'][ $post_type ] ?? null;
	}
}

/**
 * Register a post type for the test, as WordPress would hold it.
 *
 * @param string      $post_type   Post type.
 * @param bool|string $has_archive Archive.
 * @param string      $slug        Rewrite slug.
 * @return void
 */
function salt_test_register_post_type( string $post_type, $has_archive, string $slug ): void {
	$object              = new WP_Post_Type();
	$object->has_archive = $has_archive;
	$object->rewrite     = array(
		'slug'       => $slug,
		'with_front' => true,
	);
	$object->query_var   = $post_type;

	$GLOBALS['salt_test_post_types'][ $post_type ] = $object;
}
