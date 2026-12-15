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
 * Whether the current singular page holds a showcase set to draw a filter:
 * case studies in the grid or list layout, filtered by sectors or
 * services. Read from the stored rows, before anything is drawn.
 *
 * @return bool
 */
function salt_page_has_filtered_showcase(): bool {
	if ( ! salt_acf_active() || ! is_singular() ) {
		return false;
	}
	$rows = get_field( 'sections' );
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
