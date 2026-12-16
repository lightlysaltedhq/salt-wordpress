<?php
/**
 * The collection showcase's filter outside the section (salt-contract 3.2.0
 * markup/collection-showcase.json and markup/page.json, ID-4468): its
 * deferred script, loaded only where a showcase draws a filter, its status
 * labels on the script tag, the head's scriptless style, whether a row
 * draws a filter (here, not in the section's resolver file, which is loaded
 * only when a section is drawn, so the routing below can ask before any
 * is), and the permanent redirect of a filtered case-study index's
 * paginated addresses.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue the filter's script, deferred, in the footer. Called by the
 * showcase's resolver when it draws a filter, so a page without one never
 * loads it, wherever the showcase sits (a page, a pattern, a widget area).
 *
 * @return void
 */
function salt_enqueue_collection_filter(): void {
	$src = salt_asset_optional( 'sections/filter.js' );
	if ( null === $src ) {
		return;
	}
	wp_enqueue_script(
		'salt-section-filter',
		$src,
		array(),
		null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Content hash in the dist filename is the cache-buster (ARCH03).
		array(
			'strategy'  => 'defer',
			'in_footer' => true,
		)
	);
}

/**
 * The filter's status wording (labels.filterShowing, labels.filterShowingOne)
 * on its external script tag, so it needs no inline script
 * ('wp_script_attributes').
 *
 * @param array<string,mixed> $attributes Script tag attributes, escaped by WordPress.
 * @return array<string,mixed>
 */
function salt_collection_filter_script_labels( array $attributes ): array {
	if ( 'salt-section-filter-js' === ( $attributes['id'] ?? '' ) ) {
		$labels                         = salt_contract_labels();
		$attributes['data-showing']     = (string) ( $labels['filterShowing'] ?? '' );
		$attributes['data-showing-one'] = (string) ( $labels['filterShowingOne'] ?? '' );
	}
	return $attributes;
}
add_filter( 'wp_script_attributes', 'salt_collection_filter_script_labels' );

/**
 * The filter's scriptless style (page.json, filter-scriptless): the custom
 * property blocks.css reads to hide the filter group, whose buttons need
 * script.
 *
 * @return string
 */
function salt_filter_noscript_css(): string {
	return '.salt-filter{--salt-filter-scriptless:none}';
}

/**
 * Print the filter's scriptless style in the head, after the header's
 * ('wp_head', 22). The head is printed before any section is resolved, and
 * a showcase may sit in a pattern or a widget area, so it is printed on
 * every page, as page.json allows: where no filter is drawn it hides
 * nothing. Like the header's, it carries no nonce; the CSP allows it by its
 * hash (salt_security_headers()).
 *
 * @return void
 */
function salt_output_filter_noscript(): void {
	echo '<noscript><style>' . salt_filter_noscript_css() . "</style></noscript>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed string.
}
add_action( 'wp_head', 'salt_output_filter_noscript', 22 );

/**
 * The current showcase row's filter: its source, layout and filter read as
 * the resolver reads them, through salt_collection_showcase_filter(). The
 * one answer to whether a row draws a filter, for the resolver and for the
 * case-study index's routing (salt_page_has_filtered_showcase()). Loads
 * nothing.
 *
 * @return array{kind: string, posts: WP_Post[], terms: array<int,array{slug: string, name: string}>, carried: array<int,array<int,array{id: int, slug: string, name: string, order: int}>>}|null
 */
function salt_collection_showcase_row_filter(): ?array {
	$sub    = static fn( string $field ) => function_exists( 'get_sub_field' ) ? get_sub_field( $field ) : null;
	$source = (string) $sub( 'source' );
	if ( ! salt_collection_source_installed( $source ) ) {
		return null;
	}
	$layout = in_array( $sub( 'layout' ), array( 'grid', 'list', 'featured', 'accordion', 'index' ), true ) ? (string) $sub( 'layout' ) : 'grid';
	$kind   = in_array( $sub( 'filter' ), array( 'sectors', 'services' ), true ) ? (string) $sub( 'filter' ) : 'none';
	return salt_collection_showcase_filter( $source, $layout, $kind );
}

/**
 * The showcase's filter, when it is on (markup/collection-showcase.json,
 * the filter group's when): case studies in the grid or list layout,
 * filtered by sectors or services, whose selected items carry two or more
 * of its terms. Only then is every item the query selects drawn, its count
 * not applied, and the filter's script enqueued (by the resolver);
 * otherwise null, and the section draws as it would with no filter.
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
 * Whether a page holds a showcase that draws a filter: the same answer the
 * section gives as it draws (salt_collection_showcase_row_filter()), read
 * from the stored rows before anything is drawn. A showcase set to filter
 * whose case studies carry fewer than two terms draws no filter and does
 * not count. Walks the rows to the end, which ends the ACF loop, so the
 * template's own have_rows() loop starts afresh.
 *
 * @param int $post_id The page, or 0 for the current singular one.
 * @return bool
 */
function salt_page_has_filtered_showcase( int $post_id = 0 ): bool {
	if ( ! salt_acf_active() || ! function_exists( 'have_rows' ) || ( 0 === $post_id && ! is_singular() ) ) {
		return false;
	}
	$found = false;
	while ( have_rows( 'sections', 0 === $post_id ? false : $post_id ) ) {
		the_row();
		if ( ! $found && 'collection-showcase' === salt_section_slug_for_layout( (string) get_row_layout() ) ) {
			$found = null !== salt_collection_showcase_row_filter();
		}
	}
	return $found;
}

/**
 * The case-study index as a page (the 'request' filter): where a published
 * page sits at the case studies' archive address (/work/) and holds a
 * filtered showcase, it is the index, on one page, in place of the
 * paginated archive WordPress would otherwise draw there and which hides
 * the page. Any other page at that address is left hidden, as before.
 * The archive's paginated addresses keep their page number, so
 * salt_redirect_filtered_index_pages() sends them to the index.
 *
 * @param array<string,mixed> $vars The request's query vars.
 * @return array<string,mixed>
 */
function salt_case_study_index_page( array $vars ): array {
	// Only the archive itself, its page number at most: a single, a feed, a
	// scoped search or a sort keeps its own request. Never in the admin,
	// whose case-study list runs this filter too (wp_edit_posts_query()).
	$extra = array_diff( array_keys( $vars ), array( 'post_type', 'paged' ) );
	if ( is_admin() || 'work' !== ( $vars['post_type'] ?? '' ) || array() !== $extra || ! salt_module_enabled( 'work' ) ) {
		return $vars;
	}
	$archive = get_post_type_archive_link( 'work' );
	$path    = is_string( $archive ) ? trim( (string) wp_parse_url( $archive, PHP_URL_PATH ), '/' ) : '';
	$home    = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
	$path    = '' !== $home && str_starts_with( $path, $home . '/' ) ? substr( $path, strlen( $home ) + 1 ) : $path;
	$page    = '' !== $path ? get_page_by_path( $path ) : null;
	if ( ! $page instanceof WP_Post || 'publish' !== $page->post_status || ! salt_page_has_filtered_showcase( (int) $page->ID ) ) {
		return $vars;
	}
	$index = array( 'pagename' => $path );
	if ( isset( $vars['paged'] ) ) {
		$index['paged'] = $vars['paged'];
	}
	return $index;
}
add_filter( 'request', 'salt_case_study_index_page' );

/**
 * Redirect a filtered index's paginated addresses permanently to the index
 * (markup/collection-showcase.json, routing ruling; SC-003), so no second
 * page of a one-page list is served ('template_redirect'). A page's sections
 * never paginate, so its /page/N/ and /N/ addresses only ever repeat it.
 *
 * @return void
 */
function salt_redirect_filtered_index_pages(): void {
	if ( ( ! is_paged() && (int) get_query_var( 'page' ) < 2 ) || ! salt_page_has_filtered_showcase() ) {
		return;
	}
	$url = get_permalink( get_queried_object_id() );
	if ( is_string( $url ) && '' !== $url ) {
		wp_safe_redirect( $url, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'salt_redirect_filtered_index_pages' );
