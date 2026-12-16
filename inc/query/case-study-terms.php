<?php
/**
 * What a case study points at, for the collection showcase's filter, card
 * line, project count and image fallback, and the case-study view's related
 * list (salt-contract 3.2.0 markup/collection-showcase.json and
 * markup/case-study.json, ID-4468). Logic only: nothing here draws markup.
 *
 * A case study's terms are its sector record (sectorRecord, while the
 * sector module is on) or the services it delivered (services), each only
 * when published, in that collection's stored order.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The published case studies, in the case studies' stored order (the work
 * post type's default order, salt_query_default_args()).
 *
 * @param bool $with_protected Whether a password-protected case study is kept.
 * @return WP_Post[]
 */
function salt_case_studies_in_order( bool $with_protected = false ): array {
	$defaults = salt_query_default_args( 'work' );
	$posts    = get_posts(
		array(
			'post_type'   => 'work',
			'post_status' => 'publish',
			'orderby'     => $defaults['orderby'],
			'order'       => $defaults['order'],
			'numberposts' => -1,
		)
	);
	if ( $with_protected ) {
		return $posts;
	}
	return array_values( array_filter( $posts, static fn( WP_Post $post ): bool => '' === (string) ( $post->post_password ?? '' ) ) );
}

/**
 * A case study's terms of one kind, in the term collection's stored order:
 * for sectors its sector record (while the sector module is on), for
 * services each service it delivered. Only published records count.
 *
 * @param WP_Post $work The case study.
 * @param string  $kind sectors|services.
 * @return array<int,array{id: int, slug: string, name: string, order: int}>
 */
function salt_case_study_terms( WP_Post $work, string $kind ): array {
	if ( 'sectors' === $kind ) {
		if ( ! salt_module_enabled( 'sector' ) ) {
			return array();
		}
		$ids  = array( (int) get_post_meta( $work->ID, 'sectorRecord', true ) );
		$type = 'sector';
	} elseif ( 'services' === $kind ) {
		$ids  = get_field( 'services', $work->ID );
		$ids  = array_map(
			static fn( $item ): int => $item instanceof WP_Post ? (int) $item->ID : (int) $item,
			is_array( $ids ) ? $ids : array()
		);
		$type = 'service';
	} else {
		return array();
	}

	$terms = array();
	foreach ( array_unique( array_filter( $ids ) ) as $id ) {
		$post = get_post( $id );
		$name = $post instanceof WP_Post ? trim( (string) $post->post_title ) : '';
		if ( '' === $name || $type !== $post->post_type || 'publish' !== $post->post_status ) {
			continue;
		}
		$terms[] = array(
			'id'    => (int) $post->ID,
			'slug'  => (string) $post->post_name,
			'name'  => $name,
			'order' => (int) $post->menu_order,
		);
	}
	return salt_case_study_terms_sorted( $terms );
}

/**
 * Terms in their collection's stored order: menu order, then name.
 *
 * @param array<int,array{id: int, slug: string, name: string, order: int}> $terms Terms.
 * @return array<int,array{id: int, slug: string, name: string, order: int}>
 */
function salt_case_study_terms_sorted( array $terms ): array {
	usort( $terms, static fn( array $a, array $b ): int => array( $a['order'], $a['name'] ) <=> array( $b['order'], $b['name'] ) );
	return array_values( $terms );
}

/**
 * The image a service or sector's card borrows when it has none of its
 * own (collection-showcase imageFallback): the featured image of the first
 * case study, in the case studies' stored order, that is published, is not
 * password-protected, has a featured image and points at the item. Only
 * the card takes it: nothing is stored and the item's thumbnail is left
 * alone, so its own view, schema and share image are unchanged.
 *
 * @param WP_Post   $item         The service or sector.
 * @param string    $source       services|sectors.
 * @param WP_Post[] $case_studies salt_case_studies_in_order(), read once per section.
 * @return int Attachment ID, or 0 when there is none to borrow.
 */
function salt_collection_borrowed_image( WP_Post $item, string $source, array $case_studies ): int {
	foreach ( $case_studies as $work ) {
		$thumbnail = (int) get_post_thumbnail_id( $work );
		if ( $thumbnail <= 0 ) {
			continue;
		}
		foreach ( salt_case_study_terms( $work, $source ) as $term ) {
			if ( $term['id'] === (int) $item->ID ) {
				return $thumbnail;
			}
		}
	}
	return 0;
}

/**
 * A sector's project count (collection-showcase showCount): the published,
 * unprotected case studies whose sector record is the sector, counted when
 * drawn and never stored.
 *
 * @param WP_Post   $sector       The sector.
 * @param WP_Post[] $case_studies salt_case_studies_in_order(), read once per section.
 * @return int
 */
function salt_sector_project_count( WP_Post $sector, array $case_studies ): int {
	$count = 0;
	foreach ( $case_studies as $work ) {
		if ( (int) get_post_meta( $work->ID, 'sectorRecord', true ) === (int) $sector->ID ) {
			++$count;
		}
	}
	return $count;
}

/**
 * The case-study view's related list (site.caseStudy.related): up to three
 * other published case studies that share this one's sector or one of its
 * services, in the case studies' stored order, and the sector they all
 * share with it, when they do.
 *
 * The sector is compared by the name the view draws (the record's, or the
 * free text: salt_case_study_name()), so it holds with the sector module
 * on or off.
 *
 * @param int $work_id The case study.
 * @return array{posts: WP_Post[], sector: string|null}
 */
function salt_case_study_related( int $work_id ): array {
	$sector   = salt_case_study_name( $work_id, 'sector' );
	$work     = get_post( $work_id );
	$services = $work instanceof WP_Post ? array_column( salt_case_study_terms( $work, 'services' ), 'id' ) : array();

	$related = array();
	$shared  = '' !== $sector;
	foreach ( salt_case_studies_in_order( true ) as $other ) {
		if ( (int) $other->ID === $work_id ) {
			continue;
		}
		$same_sector = '' !== $sector && salt_case_study_name( (int) $other->ID, 'sector' ) === $sector;
		$same_work   = array() !== array_intersect( $services, array_column( salt_case_study_terms( $other, 'services' ), 'id' ) );
		if ( ! $same_sector && ! $same_work ) {
			continue;
		}
		$shared    = $shared && $same_sector;
		$related[] = $other;
		if ( 3 === count( $related ) ) {
			break;
		}
	}

	return array(
		'posts'  => $related,
		'sector' => array() !== $related && $shared ? $sector : null,
	);
}

/**
 * The labels the showcase's filter and a sector card's count name
 * (markup/collection-showcase.json), merged into salt_contract_labels().
 *
 * @return array<string,string>
 */
function salt_showcase_label_defaults(): array {
	return array(
		'filterAll'        => __( 'All projects', 'salt' ),
		'filterSectors'    => __( 'Filter projects by sector', 'salt' ),
		'filterServices'   => __( 'Filter projects by service', 'salt' ),
		/* translators: The filter's status after a choice; {n} is replaced by how many projects are shown. */
		'filterShowing'    => __( 'Showing {n} projects', 'salt' ),
		/* translators: The filter's status when one project is shown; {n} is replaced by 1. */
		'filterShowingOne' => __( 'Showing {n} project', 'salt' ),
		/* translators: A sector card's count of its projects; {n} is replaced by the number. */
		'projectCount'     => __( '{n} projects', 'salt' ),
		/* translators: A sector card's count when it has one project; {n} is replaced by 1. */
		'projectCountOne'  => __( '{n} project', 'salt' ),
	);
}
