<?php
/**
 * Component: a case study's related list (salt-contract 3.2.0
 * markup/case-study.json `related`, ID-4468), after the article and
 * outside it. Drawn only while the site has related case studies on
 * (site.caseStudy.related) and another published case study shares this
 * one's sector or a service (salt_case_study_related()).
 *
 * When every card shares this case study's sector the heading names it
 * once (labels.relatedSector) and no card carries a line; otherwise the
 * heading is labels.related and each card's line is its client.
 *
 * $args = array{ work: int, labels: array<string,string> }
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$salt_related_labels = (array) ( $args['labels'] ?? array() );
$salt_related        = salt_case_study_related( (int) ( $args['work'] ?? 0 ) );
$salt_related_sizes  = salt_image_slot_sizes( 'related-card' );
$salt_related_cards  = array();
foreach ( $salt_related['posts'] as $salt_related_post ) {
	$salt_related_card = salt_contract_view_card( $salt_related_post, 'case-studies', $salt_related_sizes );
	if ( null === $salt_related_card ) {
		continue;
	}
	if ( null !== $salt_related['sector'] ) {
		$salt_related_card['meta'] = null;
	}
	$salt_related_cards[] = $salt_related_card;
}

if ( array() !== $salt_related_cards ) {
	$salt_related_heading = null !== $salt_related['sector']
		? strtr( (string) ( $salt_related_labels['relatedSector'] ?? '' ), array( '{sector}' => $salt_related['sector'] ) )
		: (string) ( $salt_related_labels['related'] ?? '' );
	echo '<section class="salt-related" aria-labelledby="case-study__related-heading">';
	echo '<h2 id="case-study__related-heading">' . esc_html( $salt_related_heading ) . '</h2>';
	echo '<ul class="salt-grid salt-showcase salt-related__list" role="list" data-layout="grid">';
	foreach ( $salt_related_cards as $salt_related_card ) {
		echo '<li>';
		salt_component(
			'contract-card',
			array(
				'card'   => $salt_related_card,
				'style'  => 'generic',
				'level'  => 3,
				'labels' => $salt_related_labels,
				'arrow'  => salt_contract_arrow(),
			)
		);
		echo '</li>';
	}
	echo '</ul></section>';
}
