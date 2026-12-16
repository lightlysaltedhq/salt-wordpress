<?php
/**
 * ACF Flexible Content loop shims (fixture-backed).
 *
 * Fixtures: $GLOBALS['salt_test_fc'] = array(
 *   'rows' => array( array( 'layout' => 'rich-text', 'fields' => array( 'heading' => '…' ) ), … ),
 *   'i'    => -1,
 * );
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

if ( ! function_exists( 'acf_add_local_field_group' ) ) {
	/**
	 * acf_add_local_field_group capture shim — its presence makes
	 * salt_acf_active() true suite-wide (the "ACF active" environment).
	 *
	 * @param array<string,mixed> $field_group Group definition.
	 * @return void
	 */
	function acf_add_local_field_group( array $field_group ): void {
		$GLOBALS['salt_test_acf_groups'][] = $field_group;
	}
}

if ( ! function_exists( 'acf_add_options_page' ) ) {
	/**
	 * acf_add_options_page capture shim.
	 *
	 * @param array<string,mixed> $page Options page definition.
	 * @return void
	 */
	function acf_add_options_page( array $page ): void {
		$GLOBALS['salt_test_acf_pages'][] = $page;
	}
}

if ( ! function_exists( 'acf_add_options_sub_page' ) ) {
	/**
	 * acf_add_options_sub_page capture shim.
	 *
	 * @param array<string,mixed> $page Options sub-page definition.
	 * @return void
	 */
	function acf_add_options_sub_page( array $page ): void {
		$GLOBALS['salt_test_acf_subpages'][] = $page;
	}
}

if ( ! function_exists( 'have_rows' ) ) {
	/**
	 * have_rows shim. Past the last row it ends the loop, as ACF does, so
	 * the next have_rows() loop starts again from the first row.
	 *
	 * Rows seeded with a scope (salt_test_seed_fc()) belong to one field of
	 * one post, as in ACF: a call naming another selector or another post
	 * finds none. Without a scope every call finds the seeded rows.
	 *
	 * @param string          $selector Field selector.
	 * @param int|string|bool $post_id  The post, or false (0) for the current one.
	 * @return bool
	 */
	function have_rows( string $selector, $post_id = false ): bool {
		$scope = $GLOBALS['salt_test_fc']['scope'] ?? null;
		if ( null !== $scope ) {
			$post = in_array( $post_id, array( false, null, 0, '0', '' ), true ) ? 'current' : (string) $post_id;
			if ( array( $scope[0], $scope[1] ) !== array( $selector, $post ) ) {
				return false;
			}
		}
		$fc = $GLOBALS['salt_test_fc'] ?? array(
			'rows' => array(),
			'i'    => -1,
		);
		if ( ( $fc['i'] + 1 ) < count( $fc['rows'] ) ) {
			return true;
		}
		if ( isset( $GLOBALS['salt_test_fc'] ) ) {
			$GLOBALS['salt_test_fc']['i'] = -1;
		}
		return false;
	}
}

if ( ! function_exists( 'the_row' ) ) {
	/**
	 * the_row shim — advances the row pointer.
	 *
	 * @return void
	 */
	function the_row(): void {
		++$GLOBALS['salt_test_fc']['i'];
	}
}

if ( ! function_exists( 'get_row_layout' ) ) {
	/**
	 * get_row_layout shim.
	 *
	 * @return string
	 */
	function get_row_layout(): string {
		$fc = $GLOBALS['salt_test_fc'];
		return (string) ( $fc['rows'][ $fc['i'] ]['layout'] ?? '' );
	}
}

if ( ! function_exists( 'get_sub_field' ) ) {
	/**
	 * get_sub_field shim — reads the current row's fixture fields.
	 *
	 * @param string $selector Field name.
	 * @return mixed
	 */
	function get_sub_field( string $selector ) {
		$fc = $GLOBALS['salt_test_fc'] ?? null;
		if ( null === $fc || $fc['i'] < 0 ) {
			return null;
		}
		return $fc['rows'][ $fc['i'] ]['fields'][ $selector ] ?? null;
	}
}

if ( ! function_exists( 'get_the_title' ) ) {
	/**
	 * get_the_title shim.
	 *
	 * @return string
	 */
	function get_the_title(): string {
		return (string) ( $GLOBALS['salt_test_title'] ?? 'Fixture page title' );
	}
}

/**
 * Seed the Flexible Content fixture rows.
 *
 * @param array<int,array<string,mixed>> $rows  Rows: layout + fields.
 * @param array{0: string, 1: string}|null $scope The field and post they belong to
 *                                               ('current' for the current post),
 *                                               or null for every have_rows() call.
 * @return void
 */
function salt_test_seed_fc( array $rows, ?array $scope = null ): void {
	$GLOBALS['salt_test_fc'] = array(
		'rows'  => $rows,
		'i'     => -1,
		'scope' => $scope,
	);
}

/**
 * One row of a contract `buttons` list (contract field type link + style),
 * stored as the generated fields store it.
 *
 * @param string $label   Link label.
 * @param string $url     External address ('' for none).
 * @param string $style   primary|secondary|ghost.
 * @param bool   $new_tab Open in a new tab.
 * @return array<string,mixed>
 */
function salt_test_button( string $label, string $url, string $style = 'primary', bool $new_tab = false ): array {
	return array(
		'link'  => array(
			'label'  => $label,
			'type'   => 'external',
			'url'    => $url,
			'newTab' => $new_tab,
		),
		'style' => $style,
	);
}

/**
 * A registered page-sections layout by name (generated or hand-written).
 *
 * @param string $name Layout name.
 * @return array<string,mixed>
 */
function salt_test_layout( string $name ): array {
	foreach ( salt_section_layouts() as $layout ) {
		if ( $name === $layout['name'] ) {
			return $layout;
		}
	}
	throw new RuntimeException( esc_html( "layout {$name} is not registered" ) );
}

/**
 * The generated collection group the theme registers on acf/init for one
 * contract collection (services, case-studies, …), or null when none is
 * registered (its module is off).
 *
 * @param string $collection Contract collection id.
 * @return array<string,mixed>|null
 */
function salt_test_collection_group( string $collection ): ?array {
	$GLOBALS['salt_test_acf_groups'] = array();
	salt_register_collection_fields();
	foreach ( $GLOBALS['salt_test_acf_groups'] as $group ) {
		if ( ( $group['salt']['collection'] ?? null ) === $collection ) {
			return $group;
		}
	}
	return null;
}
