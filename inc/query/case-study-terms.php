<?php
/**
 * What a case study points at, for the collection showcase's filter, card
 * line, project count and image fallback, and the case-study view's related
 * list (salt-contract 3.2.0 markup/collection-showcase.json and
 * markup/case-study.json, ID-4468). Logic only: nothing here draws markup.
 *
 * A case study's terms are its sector records (sectors, falling back to the
 * existing sectorRecord) or the services it delivered (services), each only
 * when published, in that collection's stored order.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The published case studies that are not password-protected, in the case
 * studies' stored order (the work post type's default order,
 * salt_query_default_args()).
 *
 * @return WP_Post[]
 */
function salt_case_studies_in_order(): array {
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
		$ids  = array_map( static fn( WP_Post $sector ): int => (int) $sector->ID, salt_case_study_sectors( (int) $work->ID ) );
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
 * Published relationship posts in their stored order.
 *
 * @param mixed  $ids Stored relationship value.
 * @param string $post_type Expected post type.
 * @return WP_Post[]
 */
function salt_related_posts( $ids, string $post_type ): array {
	$posts = array();
	$seen  = array();
	foreach ( is_array( $ids ) ? $ids : array() as $id ) {
		$post = get_post( $id instanceof WP_Post ? $id->ID : (int) $id );
		if ( $post instanceof WP_Post && $post_type === $post->post_type && 'publish' === $post->post_status && '' === (string) ( $post->post_password ?? '' ) && '' !== trim( (string) $post->post_title ) && ! isset( $seen[ $post->ID ] ) ) {
			$posts[]           = $post;
			$seen[ $post->ID ] = true;
		}
	}
	return $posts;
}

/**
 * A case study's sectors in editorial order. Existing sites keep their one
 * sectorRecord until the relationship has been saved for the first time.
 *
 * @param int $work_id Case study ID.
 * @return WP_Post[]
 */
function salt_case_study_sectors( int $work_id ): array {
	$values = get_post_meta( $work_id, 'sectors', false );
	$ids    = get_post_meta( $work_id, 'sectors', true );
	if ( array() === $values ) {
		$ids = array_filter( array( (int) get_post_meta( $work_id, 'sectorRecord', true ) ) );
	}
	return salt_related_posts( $ids, 'sector' );
}

/**
 * A service's case studies, newest first.
 *
 * @param int $service_id Service ID.
 * @return WP_Post[]
 */
function salt_service_case_studies( int $service_id ): array {
	$posts = salt_related_posts( get_post_meta( $service_id, 'caseStudies', true ), 'work' );
	usort(
		$posts,
		static fn( WP_Post $a, WP_Post $b ): int => array( $b->post_date, (int) $b->ID ) <=> array( $a->post_date, (int) $a->ID )
	);
	return $posts;
}

/**
 * A case study's services in editor order.
 *
 * @param int $work_id Case study ID.
 * @return WP_Post[]
 */
function salt_case_study_services( int $work_id ): array {
	return salt_related_posts( get_post_meta( $work_id, 'services', true ), 'service' );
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
		if ( in_array( (int) $sector->ID, array_map( static fn( WP_Post $item ): int => (int) $item->ID, salt_case_study_sectors( (int) $work->ID ) ), true ) ) {
			++$count;
		}
	}
	return $count;
}

/**
 * The case-study view's related list (site.caseStudy.related): up to three
 * other published case studies, none password-protected, that share this one's sector or one of its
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
	foreach ( salt_case_studies_in_order() as $other ) {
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
