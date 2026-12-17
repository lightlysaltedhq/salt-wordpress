<?php
/**
 * The public sectors archive.
 *
 * It pages the main query before drawing. Empty results stay a WebPage and
 * therefore do not queue an ItemList.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$salt_labels = salt_contract_labels( 'sector' );
$salt_posts  = array();
while ( have_posts() ) {
	the_post();
	if ( '' !== trim( salt_view_title( get_post() ) ) ) {
		$salt_posts[] = get_post();
	}
}

$salt_title = post_type_archive_title( '', false );
if ( '' === $salt_title ) {
	$salt_title = __( 'Sectors', 'salt' );
}
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
echo salt_sector_view_part( 'archive-header', '<header class="salt-sector-archive__header"><h1>' . esc_html( $salt_title ) . '</h1></header>', array( 'title' => $salt_title ) );

ob_start();
if ( array() !== $salt_posts ) {
	echo '<ul class="salt-grid salt-showcase salt-sector-archive__list" role="list" data-layout="grid">';
	foreach ( $salt_posts as $salt_post ) {
		$salt_card = salt_collection_card( $salt_post, 'sectors', array( 'sizes' => salt_image_slot_sizes( 'card', 'default', '3' ) ) );
		if ( null === $salt_card ) {
			continue;
		}
		echo '<li>';
		salt_component(
			'contract-card',
			array(
				'card'   => $salt_card,
				'style'  => 'generic',
				'level'  => 2,
				'labels' => $salt_labels,
				'arrow'  => salt_contract_arrow(),
			)
		);
		echo '</li>';
	}
	echo '</ul>';
}
$salt_cards_html = (string) ob_get_clean();
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
echo salt_sector_view_part(
	'archive-cards',
	$salt_cards_html,
	array(
		'title' => $salt_title,
		'posts' => $salt_posts,
	)
);
$salt_schema_context = salt_schema_wp_context();
salt_sector_schema_items( (string) $salt_schema_context['page_url'], $salt_title, $salt_posts );

the_posts_pagination( array( 'screen_reader_text' => __( 'Pagination', 'salt' ) ) );

get_footer();
