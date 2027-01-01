<?php
/**
 * Exercise the operator script on successive boots of the disposable site.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';
require __DIR__ . '/seed.php';

$step = $argv[1];
if ( 'seed' === $step ) {
	update_option( 'options_brand_primary', '#123456' );
	delete_option( 'options_header_sticky' );
	update_option( 'permalink_structure', '/news/%postname%/' );
	update_option(
		'page_on_front',
		wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Original home',
				'post_status' => 'publish',
			)
		)
	);
	update_option( 'show_on_front', 'page' );
	$original = wp_create_nav_menu( 'Original menu' );
	set_theme_mod( 'nav_menu_locations', array( 'primary' => $original ) );
	update_option( 'harness_demo_menu', $original );
	update_option( 'harness_demo_reading', array_map( 'get_option', array( 'show_on_front', 'page_on_front', 'page_for_posts' ) ) );
}

// Keep real WordPress media handling without depending on two image hosts.
$fixture = get_attached_file( salt_harness_attachment( 'demo-placeholder' ) );
add_filter(
	'pre_http_request',
	static function ( $response, $args, $url ) use ( $fixture ) {
		if ( in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'picsum.photos', 'placehold.co' ), true ) ) {
			copy( $fixture, $args['filename'] );
			return array(
				'response' => array( 'code' => 200 ),
				'headers'  => array(),
				'body'     => '',
			);
		}
		return $response;
	},
	10,
	3
);
putenv( 'SALT_DEMO_PURGE=' . ( 'purge' === $step ? '1' : '0' ) );
require dirname( __DIR__, 3 ) . '/bin/seed-demo.php';

$locations = get_nav_menu_locations();
$people    = get_users(
	array(
		'meta_key' => '_salt_demo_person',
		'fields'   => 'ID',
	)
);
$objects   = get_posts(
	array(
		'post_type'   => $salt_demo_post_types,
		'post_status' => 'any',
		'numberposts' => -1,
		'meta_key'    => '_salt_demo',
		'fields'      => 'ids',
	)
);
if ( 'purge' === $step ) {
	salt_harness_result( ! $objects && ! wp_get_nav_menu_object( 'Demo Primary' ) && ! wp_get_nav_menu_object( 'Demo Footer' ), 'purge removes tagged content, media and demo menus' );
	salt_harness_result( array( 'primary' => (int) get_option( 'harness_demo_menu' ) ) === $locations && wp_get_nav_menu_object( $locations['primary'] ), 'purge restores the original menu' );
	$reading = array_map( 'get_option', array( 'show_on_front', 'page_on_front', 'page_for_posts' ) );
	salt_harness_result( array_map( 'strval', get_option( 'harness_demo_reading' ) ) === array_map( 'strval', $reading ) && '/news/%postname%/' === get_option( 'permalink_structure' ), 'purge restores reading and permalink settings' );
	salt_harness_result( '#123456' === get_option( 'options_brand_primary' ) && false === get_option( 'options_header_sticky' ) && ! get_option( 'salt_demo_before' ), 'purge restores brand and an unsaved sticky choice' );
	salt_harness_result( $people && ! array_filter( $people, static fn( $person ) => get_field( 'field_salt_collection_team_show_on_website', 'user_' . $person ) ), 'purge hides rather than deletes demo accounts' );
} else {
	$expected = count( $salt_demo['images'] ) + count( $salt_demo['pages'] ) + array_sum( array_map( 'count', $salt_demo['cpts'] ) );
	salt_harness_result( count( $objects ) === $expected && count( $people ) === count( $salt_demo['team'] ), 'one set of demo posts, images and people', count( $objects ) . '/' . $expected );
	list( $status, $html ) = salt_harness_get( home_url( '/' ) );
	salt_harness_result( 200 === $status && str_contains( $html, 'data-mega="grid"' ) && str_contains( $html, 'Brand Identity' ) && str_contains( $html, 'salt-nav__sublink' ) && str_contains( $html, 'Approach' ), 'the front page renders a Services grid and an ordinary About dropdown' );
}
salt_harness_exit();
