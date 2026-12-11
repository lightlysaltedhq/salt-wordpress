<?php
/**
 * The focus rings browser check's site half (HARNESS ONLY, run by
 * tests/real-acf/focus-rings.mjs through run.sh). The modes:
 *
 *   seed     a published team member with an email address and two social
 *            profiles, on a page whose one section is a team showcase that
 *            lists that member (the card's contact and icon-only social
 *            links), and the display preferences widget switched on, so
 *            every page's footer draws its summary and buttons. Prints the
 *            page's address as JSON. Permalinks stay plain, the harness's own.
 *   restore  everything it made deleted, and the widget off again.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';
require __DIR__ . '/seed.php';

$salt_rings_mode = (string) ( $argv[1] ?? '' );
$salt_rings_mark = 'Focus rings check';

if ( 'seed' === $salt_rings_mode ) {
	$salt_rings_member = salt_harness_team_member(
		array(
			'name'    => $salt_rings_mark . ' member',
			'href'    => '/team/focus-rings-member/',
			'role'    => 'Head gardener',
			'email'   => 'member@focus-rings.example.test',
			'socials' => array(
				array(
					'name' => 'LinkedIn',
					'url'  => 'https://www.linkedin.com/in/focus-rings-member',
				),
				array(
					'name' => 'Instagram',
					'url'  => 'https://www.instagram.com/focus.rings.member',
				),
			),
		),
		array()
	);
	$salt_rings_page   = (int) wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => $salt_rings_mark . ' team',
		)
	);
	update_field(
		'field_salt_sections_container',
		array(
			array(
				'acf_fc_layout' => 'collection-showcase',
				'heading'       => 'Meet the team',
				'source'        => 'team',
				'layout'        => 'grid',
				'columns'       => '3',
				'query'         => array(
					'mode'  => 'manual',
					'items' => array( (string) $salt_rings_member ),
				),
				'viewAll'       => 0,
			),
		),
		$salt_rings_page
	);
	update_field( 'module_display_preferences', 1, 'option' );
	update_field( 'display_preferences_enabled', 1, 'option' );

	echo wp_json_encode( array( 'team' => get_permalink( $salt_rings_page ) ), JSON_UNESCAPED_SLASHES );
	exit( 0 );
}

if ( 'restore' === $salt_rings_mode ) {
	foreach ( get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'any',
			'numberposts' => -1,
			's'           => $salt_rings_mark,
		)
	) as $salt_rings_doc ) {
		wp_delete_post( $salt_rings_doc->ID, true );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	foreach ( get_users(
		array(
			'search'         => $salt_rings_mark . ' member',
			'search_columns' => array( 'display_name' ),
			'fields'         => 'ID',
		)
	) as $salt_rings_user ) {
		wp_delete_user( (int) $salt_rings_user );
	}
	delete_field( 'module_display_preferences', 'option' );
	delete_field( 'display_preferences_enabled', 'option' );
	exit( 0 );
}

fwrite( STDERR, "usage: focus-rings-pages.php seed|restore\n" );
exit( 2 );
