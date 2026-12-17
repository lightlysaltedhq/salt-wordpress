<?php
/**
 * Phase: the sector relationship on real ACF Pro. HARNESS ONLY.
 *
 * Saves the generated bidirectional relationship from each side, then checks
 * the fresh sector archive and a single route over HTTP.
 *
 * @package Salt\Tests\RealAcf
 */

require __DIR__ . '/wp.php';

if ( '--verify' !== ( $argv[1] ?? '' ) ) {
	require __DIR__ . '/seed.php';
	salt_harness_sector_pages_on();
	// The next PHP process registers the sector field groups after the switch.
	do_action( 'shutdown' );
	$command = escapeshellarg( (string) getenv( 'SALT_HARNESS_PHP_BIN' ) ) . ' ' . escapeshellarg( __FILE__ ) . ' --verify';
	passthru( $command, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- The harness's isolated second boot.
	exit( $status );
}

require __DIR__ . '/seed.php';

$sector_a = salt_harness_sector(
	array(
		'title' => 'Harness sector A',
		'href'  => '/sectors/harness-sector-a/',
	),
	array()
);
$sector_b = salt_harness_sector(
	array(
		'title' => 'Harness sector B',
		'href'  => '/sectors/harness-sector-b/',
	),
	array()
);
$work_a   = (int) wp_insert_post(
	array(
		'post_type'   => 'work',
		'post_status' => 'publish',
		'post_title'  => 'Harness project A',
	)
);
$work_b   = (int) wp_insert_post(
	array(
		'post_type'   => 'work',
		'post_status' => 'publish',
		'post_title'  => 'Harness project B',
	)
);

update_field( 'field_salt_collection_case_studies_sectors', array( $sector_a, $sector_b ), $work_a );
$work_a_sectors = array_map( 'intval', (array) get_field( 'field_salt_collection_case_studies_sectors', $work_a, false ) );
$sector_a_works = array_map( 'intval', (array) get_field( 'field_salt_collection_sectors_case_studies', $sector_a, false ) );
$sector_b_works = array_map( 'intval', (array) get_field( 'field_salt_collection_sectors_case_studies', $sector_b, false ) );
salt_harness_result(
	array( $sector_a, $sector_b ) === $work_a_sectors && in_array( $work_a, $sector_a_works, true ) && in_array( $work_a, $sector_b_works, true ),
	'ACF saves sectors from a case study and updates both inverse case-study lists'
);

update_field( 'field_salt_collection_sectors_case_studies', array( $work_b ), $sector_b );
$work_a_sectors = array_map( 'intval', (array) get_field( 'field_salt_collection_case_studies_sectors', $work_a, false ) );
$work_b_sectors = array_map( 'intval', (array) get_field( 'field_salt_collection_case_studies_sectors', $work_b, false ) );
salt_harness_result(
	array( $sector_a ) === $work_a_sectors && array( $sector_b ) === $work_b_sectors,
	'ACF saves case studies from a sector and removes the prior inverse link'
);

wp_insert_post(
	array(
		'post_type'     => 'sector',
		'post_status'   => 'publish',
		'post_title'    => 'Hidden harness sector',
		'post_password' => 'harness-secret',
	)
);
wp_insert_post(
	array(
		'post_type'   => 'sector',
		'post_status' => 'publish',
		'post_title'  => '   ',
	)
);
update_option( 'permalink_structure', '/%postname%/' );
// The switch clears rules at shutdown. The next HTTP request must rebuild them.
do_action( 'shutdown' );

$archive                               = (string) get_post_type_archive_link( 'sector' );
list( $archive_status, $archive_body ) = salt_harness_get( $archive );
list( $single_status )                 = salt_harness_get( (string) get_permalink( $sector_a ) );
salt_harness_result(
	200 === $archive_status && 200 === $single_status && str_contains( $archive_body, 'Harness sector A' ) && str_contains( $archive_body, 'Harness sector B' ) && ! str_contains( $archive_body, 'Hidden harness sector' ),
	'a fresh rewrite flush serves sector archive and page, excluding protected and blank sectors',
	$archive . ' archive ' . $archive_status . '; single ' . $single_status
);
