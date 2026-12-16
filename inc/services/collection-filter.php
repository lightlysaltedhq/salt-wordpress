<?php
/**
 * The collection showcase's filter outside the section (salt-contract 3.2.0
 * markup/collection-showcase.json and markup/page.json, ID-4468): its
 * deferred script, loaded only where a showcase draws a filter, its status
 * labels on the script tag, the head's scriptless style, and the permanent
 * redirect of a filtered case-study index's paginated addresses.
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
 * Whether a page holds a showcase set to draw a filter: case studies in the
 * grid or list layout, filtered by sectors or services. Read from the
 * stored rows, before anything is drawn.
 *
 * @param int $post_id The page, or 0 for the current singular one.
 * @return bool
 */
function salt_page_has_filtered_showcase( int $post_id = 0 ): bool {
	if ( ! salt_acf_active() || ( 0 === $post_id && ! is_singular() ) ) {
		return false;
	}
	$rows = 0 === $post_id ? get_field( 'sections' ) : get_field( 'sections', $post_id );
	foreach ( is_array( $rows ) ? $rows : array() as $row ) {
		if ( is_array( $row )
			&& 'collection-showcase' === ( $row['acf_fc_layout'] ?? '' )
			&& 'case-studies' === ( $row['source'] ?? '' )
			&& in_array( $row['layout'] ?? 'grid', array( 'grid', 'list' ), true )
			&& in_array( $row['filter'] ?? 'none', array( 'sectors', 'services' ), true ) ) {
			return true;
		}
	}
	return false;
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
	if ( 'work' !== ( $vars['post_type'] ?? '' ) || isset( $vars['work'] ) || isset( $vars['name'] ) || isset( $vars['p'] ) || isset( $vars['feed'] ) || ! salt_module_enabled( 'work' ) ) {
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
