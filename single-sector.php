<?php
/**
 * Single sector, as the contract draws it (salt-contract 3.2.0
 * markup/sector.json), drawn only while the site has sector pages on (the
 * owner's ruling of 15/12/2026 on sectors; with them off the sector post
 * type has no public address, so WordPress never reaches this template).
 *
 * The article with its header (the title as the document's h1, the
 * summary), its page sections, the introduction, the featured image as the
 * view's one priority image, then every published linked case study as cards
 * named by sector__case-studies-heading.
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

	$salt_case_studies = salt_sector_case_studies( $salt_sector_id );
	$salt_cards        = array();
	foreach ( $salt_case_studies as $salt_case_study ) {
		$salt_card = salt_contract_view_card( $salt_case_study, 'case-studies', salt_image_slot_sizes( 'related-card' ) );
		if ( null !== $salt_card ) {
			$salt_cards[] = $salt_card;
		}
	}

	$salt_has_sections = ! empty( get_post_meta( $salt_sector_id, 'sections', true ) );
	$salt_header       = '';
	if ( ! $salt_has_sections ) {
		ob_start();
		salt_the_document_h1( salt_view_title( $salt_sector_id ) );
		$salt_header = '<header class="salt-sector__header">' . (string) ob_get_clean() . ( '' !== $salt_summary ? '<p class="salt-sector__summary">' . esc_html( $salt_summary ) . '</p>' : '' ) . '</header>';
	}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
		echo salt_sector_view_part( 'open', '<article class="salt-sector">', array( 'sector' => get_post( $salt_sector_id ) ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
		echo salt_sector_view_part(
			'header',
			$salt_header,
			array(
				'sector'      => get_post( $salt_sector_id ),
				'summary'     => $salt_summary,
				'hasSections' => $salt_has_sections,
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
		echo salt_sector_view_part(
			'intro',
			salt_rich_text_has_words( $salt_intro ) ? '<div class="salt-sector__intro"><div class="salt-rich-text">' . $salt_intro . '</div></div>' : '',
			array(
				'sector' => get_post( $salt_sector_id ),
				'intro'  => $salt_intro,
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
		echo salt_sector_view_part(
			'media',
			null !== $salt_image ? '<div class="salt-sector__media">' . salt_image_contract_html( $salt_image, true ) . '</div>' : '',
			array(
				'sector' => get_post( $salt_sector_id ),
				'image'  => $salt_image,
			)
		); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.

	get_template_part( 'template-parts/flexible-content' );

	$salt_cards = apply_filters( 'salt_sector_cards', $salt_cards, $salt_sector_id );
	ob_start();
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
	$salt_cards_html = (string) ob_get_clean();
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
	echo salt_sector_view_part(
		'cards',
		$salt_cards_html,
		array(
			'sector' => get_post( $salt_sector_id ),
			'cards'  => $salt_cards,
			'posts'  => $salt_case_studies,
			'labels' => $salt_labels,
		)
	);
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Parent or child view fragment escapes its output.
	echo salt_sector_view_part( 'close', '</article>', array( 'sector' => get_post( $salt_sector_id ) ) );
	salt_sector_schema_items( (string) get_permalink( $salt_sector_id ), salt_view_title( $salt_sector_id ), $salt_case_studies );
}

get_footer();
