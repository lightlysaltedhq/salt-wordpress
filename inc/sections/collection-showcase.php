<?php
/**
 * Resolver: Collection showcase (salt-contract collection-showcase, rc.7;
 * EP-72 M3 unit 8). One section in place of the former services, work,
 * team, testimonials (grid) and blog_teaser layouts. The view is
 * template-parts/sections/collection-showcase.php.
 *
 * Fields (contract/fields/collection-showcase.json, generated): eyebrow,
 * heading, intro, source, layout (grid|list|featured|accordion|index),
 * columns, query (the collection query), showIcons, showRatings, showTags,
 * groupByCategory, viewAll, viewAllLabel, and the shared settings.
 *
 * Zero state (markup zeroState): the source is not installed, index on a
 * source whose items have no page, or no card survives => null.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve the current collection-showcase row to its view props.
 *
 * Props (contract view-props/collection-showcase.json): eyebrow, heading,
 * intro (null when blank), source, layout, columns, cards (the card type of
 * view-props/_shared.json, with icons, ratings and tags left out where the
 * section switches them off), groups (an index grouped by category: one
 * untitled group of the entries with no topic first, then one per topic;
 * null otherwise), results (the featured case study's, for the lead card;
 * empty otherwise) and viewAll (a link, or null). Beside them, what the
 * contract's markup reads of the site: labels and arrow.
 *
 * @param array<string,mixed> $context Loop context: index, is_primary.
 * @return array{section: array<string,mixed>, props: array<string,mixed>, plan: array{priorityMedia: bool}}|null
 */
function salt_resolve_section_collection_showcase( array $context ): ?array {
	$sub    = static function ( string $field ) {
		return function_exists( 'get_sub_field' ) ? get_sub_field( $field ) : null;
	};
	$text   = static fn( $value ): ?string => is_string( $value ) && '' !== trim( $value ) ? trim( $value ) : null;
	$choice = static fn( $value, array $allowed, string $fallback ): string => in_array( $value, $allowed, true ) ? (string) $value : $fallback;

	$source = (string) $sub( 'source' );
	if ( ! salt_collection_source_installed( $source ) ) {
		if ( '' !== $source ) {
			salt_log( sprintf( 'collection-showcase: source "%s" is not installed — section skipped.', $source ) );
		}
		return null;
	}

	$layout  = $choice( $sub( 'layout' ), array( 'grid', 'list', 'featured', 'accordion', 'index' ), 'grid' );
	$columns = $choice( (string) $sub( 'columns' ), array( '2', '3', '4' ), '3' );
	$linked  = salt_collection_sources()[ $source ]['linked'];
	if ( 'index' === $layout && ! $linked ) {
		salt_log( sprintf( 'collection-showcase: the index layout needs items with pages of their own; %s has none — section skipped.', $source ) );
		return null;
	}

	$settings = salt_section_contract_args( 'collection-showcase', $context );
	$band     = $settings['container'];
	$flag     = static fn( string $field, bool $fallback ): bool => null === $sub( $field ) ? $fallback : (bool) $sub( $field );

	$cards_style = in_array( $layout, array( 'grid', 'list', 'featured' ), true ) && 'testimonials' !== $source ? $choice( $sub( 'cardStyle' ), array( 'standard', 'caption', 'outline' ), 'standard' ) : 'standard';
	$fallback    = in_array( $source, array( 'services', 'sectors' ), true ) && in_array( $layout, array( 'grid', 'list', 'featured' ), true ) && $flag( 'imageFallback', false );
	$counted     = 'sectors' === $source && in_array( $layout, array( 'grid', 'list', 'featured' ), true ) && $flag( 'showCount', false );
	$filter      = salt_collection_showcase_filter( $source, $layout, $choice( $sub( 'filter' ), array( 'sectors', 'services' ), 'none' ) );
	$posts       = null !== $filter ? $filter['posts'] : salt_collection_query( $source );
	$studies     = $fallback || $counted ? salt_case_studies_in_order() : array();

	$cards = array();
	foreach ( $posts as $i => $post ) {
		// The image slot (contract/image-sizes.json placements): a list or a
		// featured lead card is the content slot, any other grid card the card
		// slot at the showcase's columns; a quote's photo is a thumb, and an
		// accordion or an index draws none.
		$lead  = 'list' === $layout || ( 'featured' === $layout && array() === $cards );
		$sizes = in_array( $layout, array( 'accordion', 'index' ), true ) ? '' : ( 'testimonials' === $source ? salt_image_slot_sizes( 'thumb' ) : ( $lead ? salt_image_slot_sizes( 'content', $band ) : salt_image_slot_sizes( 'card', $band, $columns ) ) );
		$card  = salt_collection_card(
			$post,
			$source,
			array(
				'icons'   => $flag( 'showIcons', true ),
				'ratings' => $flag( 'showRatings', true ),
				'tags'    => in_array( $layout, array( 'grid', 'list', 'featured' ), true ) && $flag( 'showTags', false ),
				'sizes'   => $sizes,
			)
		);
		if ( null !== $card ) {
			// A borrowed picture is the card's alone (imageFallback): the
			// item's own thumbnail is never changed.
			if ( $fallback && null === $card['image'] && '' !== $sizes && $post instanceof WP_Post ) {
				$borrowed      = salt_collection_borrowed_image( $post, $source, $studies );
				$card['image'] = $borrowed > 0 ? salt_image_contract( $borrowed, $sizes ) : null;
			}
			if ( $counted && $post instanceof WP_Post ) {
				$count        = salt_sector_project_count( $post, $studies );
				$labels       = salt_contract_labels();
				$card['meta'] = $count > 0 ? salt_contract_n_of( (string) ( 1 === $count ? $labels['projectCountOne'] ?? '' : $labels['projectCount'] ?? '' ), $count, $count ) : null;
			}
			$card['post'] = $post;
			$cards[]      = $card;
		}
		unset( $i );
	}
	if ( array() === $cards ) {
		return null; // 0-state: nothing to show (COMPL02).
	}

	// An index grouped by category: the source's topics, each holding the
	// entries filed under it, after one untitled group of the entries with
	// none (markup: the loose index list comes first).
	$groups   = null;
	$taxonomy = salt_collection_sources()[ $source ]['taxonomy'];
	if ( 'index' === $layout && null !== $taxonomy && (bool) $sub( 'groupByCategory' ) ) {
		$groups = salt_collection_index_groups( $cards, $taxonomy );
	}

	// The featured case study's results, for the lead card (view-props).
	$results = array();
	if ( 'featured' === $layout && 'case-studies' === $source ) {
		foreach ( (array) get_field( 'results', $cards[0]['post']->ID ) as $row ) {
			$stat = is_array( $row ) ? $text( $row['stat'] ?? null ) : null;
			if ( null === $stat ) {
				continue;
			}
			$results[] = array(
				'stat'  => $stat,
				'label' => (string) $text( $row['label'] ?? null ),
			);
		}
	}

	$view_all = null;
	if ( $flag( 'viewAll', true ) ) {
		$href = salt_collection_index_url( $source );
		if ( null !== $href ) {
			$view_all = array(
				'href'   => $href,
				'label'  => $text( $sub( 'viewAllLabel' ) ) ?? salt_contract_labels()['viewAll'] ?? '',
				'newTab' => false,
			);
		}
	}

	salt_collection_schema( $source, $cards );

	// A case study's line (after the schema, which names the client): the
	// filter's own terms while it is on, otherwise the card line's choice.
	if ( 'case-studies' === $source ) {
		$line = $choice( $sub( 'cardLine' ), array( 'client', 'sectors', 'services', 'none' ), 'client' );
		foreach ( $cards as $c => $card ) {
			if ( null !== $filter ) {
				$terms                = $filter['carried'][ (int) $card['post']->ID ] ?? array();
				$cards[ $c ]['meta']  = array() !== $terms ? implode( ', ', array_column( $terms, 'name' ) ) : null;
				$cards[ $c ]['terms'] = array_column( $terms, 'slug' );
			} else {
				$cards[ $c ]['meta'] = salt_case_study_card_line( $card['post'], $line, $card['meta'] );
			}
		}
	}

	$cards = array_map(
		static function ( array $card ): array {
			unset( $card['post'] );
			return $card;
		},
		$cards
	);
	if ( null !== $groups ) {
		foreach ( $groups as $g => $group ) {
			foreach ( $group['cards'] as $c => $card ) {
				unset( $groups[ $g ]['cards'][ $c ]['post'] );
			}
		}
	}

	$heading  = $text( $sub( 'heading' ) );
	$priority = salt_section_plan_priority( $context );
	$wrapper  = array_merge(
		$settings,
		array(
			'has_heading'         => null !== $heading,
			'background_priority' => $priority && null !== $settings['background_image'],
		)
	);

	return array(
		'section' => $wrapper,
		'props'   => array(
			'eyebrow'   => $text( $sub( 'eyebrow' ) ),
			'heading'   => $heading,
			'intro'     => $text( $sub( 'intro' ) ),
			'source'    => $source,
			'layout'    => $layout,
			'columns'   => $columns,
			'cardStyle' => 'standard' !== $cards_style ? $cards_style : null,
			'filter'    => null !== $filter ? array(
				'kind'  => $filter['kind'],
				'terms' => $filter['terms'],
			) : null,
			'cards'     => $cards,
			'groups'    => $groups,
			'results'   => $results,
			'viewAll'   => $view_all,
			'labels'    => salt_contract_labels(),
			'arrow'     => salt_contract_arrow(),
		),
		// A renderable background takes the priority image over the block's
		// own, the first card's image (none in an accordion or an index).
		'plan'    => array( 'priorityMedia' => $priority && null === $settings['background_image'] && is_array( $cards[0]['image'] ?? null ) ),
	);
}

/**
 * An index's groups (view-props card-group): one untitled group (id and
 * title null) of the entries filed under no topic, first, when there are
 * any; then one group per topic, each holding every entry filed under it.
 *
 * PENDING the founder's ruling on two points the contract leaves open
 * ("one group per term, in term order"): the topics are taken in the order
 * they first appear among the entries (the collection's stored order), and
 * an entry filed under two topics is listed under both.
 *
 * @param array<int,array<string,mixed>> $cards    Cards, each with its `post`.
 * @param string                         $taxonomy The source's taxonomy.
 * @return array<int,array{id: string|null, title: string|null, cards: array<int,array<string,mixed>>}>
 */
function salt_collection_index_groups( array $cards, string $taxonomy ): array {
	$loose  = array();
	$groups = array();
	foreach ( $cards as $card ) {
		$tags = salt_collection_tags( $card['post'], $taxonomy );
		if ( array() === $tags ) {
			$loose[] = $card;
			continue;
		}
		foreach ( $tags as $tag ) {
			$groups[ $tag['id'] ]          ??= array(
				'id'    => $tag['id'],
				'title' => $tag['title'],
				'cards' => array(),
			);
			$groups[ $tag['id'] ]['cards'][] = $card;
		}
	}
	$groups = array_values( $groups );
	if ( array() !== $loose ) {
		array_unshift(
			$groups,
			array(
				'id'    => null,
				'title' => null,
				'cards' => $loose,
			)
		);
	}
	return $groups;
}

/**
 * The showcase's filter, when it is on (markup/collection-showcase.json,
 * the filter group's when): case studies in the grid or list layout,
 * filtered by sectors or services, whose selected items carry two or more
 * of its terms. Only then is every item the query selects drawn, its count
 * not applied, and the filter's script enqueued; otherwise null, and the
 * section draws as it would with no filter.
 *
 * @param string $source Contract source id.
 * @param string $layout The section's layout.
 * @param string $kind   sectors|services|none.
 * @return array{kind: string, posts: WP_Post[], terms: array<int,array{slug: string, name: string}>, carried: array<int,array<int,array{id: int, slug: string, name: string, order: int}>>}|null
 */
function salt_collection_showcase_filter( string $source, string $layout, string $kind ): ?array {
	if ( 'case-studies' !== $source || ! in_array( $layout, array( 'grid', 'list' ), true ) || ! in_array( $kind, array( 'sectors', 'services' ), true ) ) {
		return null;
	}

	$posts   = salt_collection_query( $source, true );
	$carried = array();
	$terms   = array();
	foreach ( $posts as $post ) {
		$carried[ (int) $post->ID ] = salt_case_study_terms( $post, $kind );
		foreach ( $carried[ (int) $post->ID ] as $term ) {
			$terms[ $term['id'] ] = $term;
		}
	}
	if ( count( $terms ) < 2 ) {
		return null;
	}

	salt_enqueue_collection_filter();
	return array(
		'kind'    => $kind,
		'posts'   => $posts,
		'terms'   => array_map(
			static fn( array $term ): array => array(
				'slug' => $term['slug'],
				'name' => $term['name'],
			),
			salt_case_study_terms_sorted( array_values( $terms ) )
		),
		'carried' => $carried,
	);
}

/**
 * A case study's card line, by the showcase's cardLine: its client (the
 * card's line as built), its sector's name, its services' names joined by a
 * comma and a space, or none.
 *
 * @param WP_Post     $work   The case study.
 * @param string      $line   client|sectors|services|none.
 * @param string|null $client The client line the card was built with.
 * @return string|null
 */
function salt_case_study_card_line( WP_Post $work, string $line, ?string $client ): ?string {
	switch ( $line ) {
		case 'sectors':
			$sector = salt_case_study_name( (int) $work->ID, 'sector' );
			return '' !== $sector ? $sector : null;
		case 'services':
			$names = array_column( salt_case_study_terms( $work, 'services' ), 'name' );
			return array() !== $names ? implode( ', ', $names ) : null;
		case 'none':
			return null;
		default:
			return $client;
	}
}
