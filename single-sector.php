<?php
/**
 * Single sector, as the contract draws it (salt-contract 3.2.0
 * markup/sector.json), drawn only while the site has sector pages on (the
 * owner's ruling of 15/12/2026 on sectors; with them off the sector post
 * type has no public address, so WordPress never reaches this template).
 *
 * The article with its header (the title as the document's h1, the
 * summary), the introduction, the featured image as the view's one
 * priority image, then every published case study whose sectorRecord is
 * this sector as cards named by sector__case-studies-heading
 * (salt_sector_case_studies(); their number is the sector's project count,
 * derived here and never stored).
 *
 * A password-protected sector, until the visitor has given its password,
 * draws its title and WordPress's password form in place of the rest.
 *
 * Reads salt-contract's sector (collections/sectors.json): the title,
 * summary (the excerpt), intro (the body, kept to its contract list as the
 * service's is, salt_service_intro_html()) and featuredImage (the featured
 * image) from WordPress.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$salt_labels = salt_contract_labels( 'sector' );

while ( have_posts() ) {
	the_post();

	$salt_sector_id = (int) get_the_ID();

	// A protected sector draws its title and WordPress's password form, and
	// nothing else of it, until the visitor has given the password.
	if ( post_password_required( $salt_sector_id ) ) {
		echo '<article class="salt-sector"><header class="salt-sector__header">';
		salt_the_document_h1( salt_view_title( $salt_sector_id ) );
		echo '</header>' . get_the_password_form( $salt_sector_id ) . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's form, escaped by core.
		continue;
	}

	$salt_summary = salt_post_summary( $salt_sector_id );
	$salt_intro   = salt_service_intro_html( (string) get_post_field( 'post_content', $salt_sector_id, 'raw' ) );
	$salt_image   = salt_image_contract( (int) get_post_thumbnail_id( $salt_sector_id ), salt_image_slot_sizes( 'story' ) );

	$salt_cards = array();
	foreach ( salt_sector_case_studies( $salt_sector_id ) as $salt_case_study ) {
		$salt_card = salt_contract_view_card( $salt_case_study, 'case-studies', salt_image_slot_sizes( 'related-card' ) );
		if ( null !== $salt_card ) {
			$salt_cards[] = $salt_card;
		}
	}

	echo '<article class="salt-sector">';
	echo '<header class="salt-sector__header">';
	salt_the_document_h1( salt_view_title( $salt_sector_id ) );
	if ( '' !== $salt_summary ) {
		echo '<p class="salt-sector__summary">' . esc_html( $salt_summary ) . '</p>';
	}
	echo '</header>';

	if ( salt_rich_text_has_words( $salt_intro ) ) {
		echo '<div class="salt-sector__intro"><div class="salt-rich-text">' . $salt_intro . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sanitised to the intro's contract list.
	}

	if ( null !== $salt_image ) {
		echo '<div class="salt-sector__media">' . salt_image_contract_html( $salt_image, true ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built and escaped by salt_image_contract_html().
	}

	if ( array() !== $salt_cards ) {
		echo '<section class="salt-related" aria-labelledby="sector__case-studies-heading">';
		echo '<h2 id="sector__case-studies-heading">' . esc_html( (string) $salt_labels['caseStudies'] ) . '</h2>';
		echo '<ul class="salt-grid salt-showcase salt-related__list" role="list" data-layout="grid">';
		foreach ( $salt_cards as $salt_card ) {
			echo '<li>';
			salt_component(
				'contract-card',
				array(
					'card'   => $salt_card,
					'style'  => 'generic',
					'level'  => 3,
					'labels' => $salt_labels,
					'arrow'  => salt_contract_arrow(),
				)
			);
			echo '</li>';
		}
		echo '</ul></section>';
	}
	echo '</article>';
}

get_footer();
