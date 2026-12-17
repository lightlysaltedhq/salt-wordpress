<?php
/**
 * Sector pages (salt-contract 3.2.0; the owner's ruling of 15/12/2026 on
 * sectors): the switch under the sectors module, the sector post type's
 * public address, the showcase's sectors source, the case study's sector
 * link and the case studies a sector page lists.
 *
 * The markup is proved against the contract's fixtures by the conformance
 * run (sector/full, sector/minimal, collection-showcase/grid-sectors,
 * case-study/sector-linked); these hold the switch around it.
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

foreach ( array( 'acf', 'media', 'blog', 'work' ) as $salt_shim ) {
	require_once __DIR__ . '/../shims/' . $salt_shim . '.php';
}
unset( $salt_shim );

if ( ! function_exists( 'is_post_publicly_viewable' ) ) {
	/**
	 * is_post_publicly_viewable shim: published, of a type registered public.
	 *
	 * @param WP_Post $post The post.
	 * @return bool
	 */
	function is_post_publicly_viewable( WP_Post $post ): bool {
		return 'publish' === $post->post_status && ! empty( $GLOBALS['salt_test_viewable_types'][ $post->post_type ] );
	}
}

if ( ! function_exists( 'is_post_type_archive' ) ) {
	/**
	 * is_post_type_archive shim for the sector archive schema context.
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	function is_post_type_archive( string $post_type = '' ): bool {
		return 'sector' === $post_type && ! empty( $GLOBALS['salt_test_sector_archive'] );
	}
}

final class SectorPagesTest extends SaltTestCase {

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['salt_test_meta']           = array();
		$GLOBALS['salt_test_permalinks']     = array();
		$GLOBALS['salt_test_post_types']     = array();
		$GLOBALS['salt_test_cpts']           = array();
		$GLOBALS['salt_test_viewable_types'] = array( 'sector' => true );
		$GLOBALS['salt_test_sector_archive'] = false;
	}

	/**
	 * Switch the sectors module and sector pages.
	 *
	 * @param bool $module Sectors module.
	 * @param bool $pages  Sector pages.
	 * @return void
	 */
	private function sectors( bool $module, bool $pages ): void {
		$GLOBALS['salt_test_fields']['option']['module_sector']       = $module;
		$GLOBALS['salt_test_fields']['option']['module_sector_pages'] = $pages;
	}

	/**
	 * The sector post type's registered arguments.
	 *
	 * @return array<string,mixed>|null
	 */
	private function sector_type(): ?array {
		$GLOBALS['salt_test_post_types'] = array();
		$GLOBALS['salt_test_cpts']       = array();
		salt_register_cpt_records();
		return $GLOBALS['salt_test_post_types']['sector'] ?? $GLOBALS['salt_test_cpts']['sector'] ?? null;
	}

	public function test_sector_pages_are_off_by_default_and_need_the_sectors_module(): void {
		$this->assertFalse( salt_sector_pages_enabled(), 'Off by default.' );

		$this->sectors( false, true );
		$this->assertFalse( salt_sector_pages_enabled(), 'No sectors, no sector pages.' );

		$this->sectors( true, false );
		$this->assertFalse( salt_sector_pages_enabled(), 'The sectors module alone keeps sectors name-only.' );

		$this->sectors( true, true );
		$this->assertTrue( salt_sector_pages_enabled() );
	}

	public function test_the_sector_post_type_has_a_public_address_only_with_sector_pages(): void {
		$this->sectors( true, false );
		$off = $this->sector_type();
		$this->assertIsArray( $off );
		$this->assertFalse( $off['public'] );
		$this->assertFalse( $off['publicly_queryable'] );
		$this->assertFalse( $off['rewrite'] );
		$this->assertSame( array( 'title' ), $off['supports'], 'Off: a name and nothing else (SC-035).' );

		$this->sectors( true, true );
		$on = $this->sector_type();
		$this->assertTrue( $on['public'] );
		$this->assertTrue( $on['publicly_queryable'] );
		$this->assertSame( 'sectors', $on['rewrite']['slug'] );
		$this->assertTrue( $on['has_archive'], 'Public sectors have their archive at /sectors/.' );
		$this->assertTrue( $on['exclude_from_search'] );
		foreach ( array( 'excerpt', 'editor', 'thumbnail' ) as $support ) {
			$this->assertContains( $support, $on['supports'], "The {$support} holds a sector field." );
		}

		$this->sectors( false, true );
		$this->assertNull( $this->sector_type(), 'No sectors module, no sector post type.' );

		$client = $GLOBALS['salt_test_post_types']['client'] ?? $GLOBALS['salt_test_cpts']['client'] ?? null;
		$this->assertNull( $client );
		$GLOBALS['salt_test_fields']['option']['module_client'] = true;
		$this->sectors( true, true );
		$this->sector_type();
		$client = $GLOBALS['salt_test_post_types']['client'] ?? $GLOBALS['salt_test_cpts']['client'];
		$this->assertFalse( $client['public'], 'Clients stay name-only.' );
	}

	public function test_sector_pages_give_sectors_their_own_menu_item_below_work(): void {
		$GLOBALS['salt_test_fields']['option']['module_work'] = true;

		$this->sectors( true, false );
		$this->assertSame(
			array(
				'labels'              => array(
					'name'          => 'Sectors',
					'singular_name' => 'Sector',
					'add_new_item'  => 'Add new sector',
					'edit_item'     => 'Edit sector',
					'new_item'      => 'New sector',
					'search_items'  => 'Search sectors',
					'not_found'     => 'No sectors found.',
					'menu_name'     => 'Sectors',
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'edit.php?post_type=work',
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
			),
			$this->sector_type(),
			'Sector pages off: registered exactly as before, filed under Work.'
		);

		$this->sectors( true, true );
		$on = $this->sector_type();
		$this->assertTrue( $on['show_in_menu'], 'Its own top-level item, where the owner looks for it.' );
		$this->assertSame( 23, $on['menu_position'], 'Directly below Work (22), above FAQs (24).' );
		$this->assertSame( 'dashicons-building', $on['menu_icon'] );
		$this->assertSame( 'All sectors', $on['labels']['all_items'] );
		$this->assertSame( 'Sectors', $on['labels']['menu_name'] );
	}

	public function test_the_showcase_offers_and_draws_sectors_only_with_sector_pages(): void {
		$field = array(
			'key'     => 'field_salt_collection_showcase_source',
			'choices' => array(
				'services' => 'Services',
				'sectors'  => 'Sectors',
			),
		);

		$this->sectors( true, false );
		$this->assertSame( array( 'services' => 'Services' ), salt_showcase_source_choices( $field )['choices'] );
		$stored = $field + array( 'value' => 'sectors' );
		$this->assertSame( $stored, salt_showcase_source_choices( $stored ), 'A row that stores sectors keeps its choice, so the page still saves.' );
		$this->assertFalse( salt_collection_source_installed( 'sectors' ) );

		$this->sectors( true, true );
		$this->assertSame( $field, salt_showcase_source_choices( $field ) );
		$this->assertTrue( salt_collection_source_installed( 'sectors' ) );
		$this->assertTrue( salt_collection_sources()['sectors']['linked'] );
		$this->assertSame( 'sector', salt_collection_sources()['sectors']['post_type'] );
		$this->assertSame( 'menu_order', salt_query_default_args( 'sector' )['orderby'] );
		$this->assertSame( array(), $this->logs(), 'The sector post type has its own query defaults.' );
	}

	public function test_a_sector_card_links_to_its_page_with_its_summary(): void {
		$this->sectors( true, true );
		$this->seed_posts(
			array(
				array(
					'ID'           => 80,
					'post_type'    => 'sector',
					'post_title'   => 'Education',
					'post_excerpt' => 'Grounds for schools.',
				),
			)
		);
		$GLOBALS['salt_test_permalinks'][80] = '/sectors/education/';

		$card = salt_collection_card( get_post( 80 ), 'sectors', array( 'sizes' => '' ) );
		$this->assertSame( 'Education', $card['title'] );
		$this->assertSame( '/sectors/education/', $card['href'] );
		$this->assertSame( 'Grounds for schools.', $card['text'] );
		$this->assertNull( $card['meta'] );
	}

	public function test_a_case_studys_sector_links_to_its_page_only_with_sector_pages(): void {
		$this->seed_posts(
			array(
				array(
					'ID'         => 80,
					'post_type'  => 'sector',
					'post_title' => 'Education',
				),
				array(
					'ID'          => 81,
					'post_type'   => 'sector',
					'post_status' => 'draft',
					'post_title'  => 'Retail',
				),
			)
		);
		$GLOBALS['salt_test_permalinks'][80]           = '/sectors/education/';
		$GLOBALS['salt_test_schema']['permalink']      = '/sectors/education/';
		$GLOBALS['salt_test_meta'][40]['sectorRecord'] = '80';

		$this->sectors( true, false );
		$this->assertSame( '', salt_case_study_sector_href( 40 ), 'Sector pages off: the name is text.' );

		$this->sectors( true, true );
		$this->assertSame( '/sectors/education/', salt_case_study_sector_href( 40 ) );

		$GLOBALS['salt_test_meta'][40]['sectorRecord'] = '81';
		$this->assertSame( '', salt_case_study_sector_href( 40 ), 'A draft sector has no page.' );

		$GLOBALS['salt_test_meta'][40]['sectorRecord'] = '';
		$this->assertSame( '', salt_case_study_sector_href( 40 ), 'A free-text sector is never a link.' );
	}

	public function test_sector_relationships_keep_the_legacy_record_until_the_new_field_is_set(): void {
		$this->sectors( true, true );
		$this->seed_posts(
			array(
				array(
					'ID'         => 80,
					'post_type'  => 'sector',
					'post_title' => 'Education',
				),
				array(
					'ID'         => 81,
					'post_type'  => 'sector',
					'post_title' => 'Community',
				),
				array(
					'ID'         => 40,
					'post_type'  => 'work',
					'post_title' => 'Project one',
				),
				array(
					'ID'         => 41,
					'post_type'  => 'work',
					'post_title' => 'Project two',
				),
			)
		);
		$GLOBALS['salt_test_meta'][40]['sectorRecord'] = 80;
		$GLOBALS['salt_test_meta'][41]['sectors']      = array( 80, 81 );

		$this->assertSame( array( 80 ), array_map( static fn( WP_Post $post ): int => (int) $post->ID, salt_case_study_sectors( 40 ) ) );
		$this->assertSame( array( 80, 81 ), array_map( static fn( WP_Post $post ): int => (int) $post->ID, salt_case_study_sectors( 41 ) ) );
		$this->assertSame( array( 41, 40 ), array_map( static fn( WP_Post $post ): int => (int) $post->ID, salt_sector_case_studies( 80 ) ) );
		$this->assertSame( array( 41 ), array_map( static fn( WP_Post $post ): int => (int) $post->ID, salt_sector_case_studies( 81 ) ) );
	}

	public function test_a_sector_lists_its_published_unprotected_case_studies_newest_first(): void {
		$this->seed_posts(
			array(
				array(
					'ID'         => 80,
					'post_type'  => 'sector',
					'post_title' => 'Education',
				),
				array(
					'ID'         => 91,
					'post_type'  => 'work',
					'post_title' => 'Older',
					'post_date'  => '2026-01-01 00:00:00',
				),
				array(
					'ID'         => 92,
					'post_type'  => 'work',
					'post_title' => 'Newer',
					'post_date'  => '2026-02-01 00:00:00',
				),
				array(
					'ID'            => 93,
					'post_type'     => 'work',
					'post_title'    => 'Protected',
					'post_password' => 'secret',
				),
				array(
					'ID'          => 94,
					'post_type'   => 'work',
					'post_status' => 'draft',
					'post_title'  => 'Draft',
				),
				array(
					'ID'         => 95,
					'post_type'  => 'work',
					'post_title' => 'Another sector',
				),
			)
		);
		foreach ( array( 91, 92, 93, 94 ) as $id ) {
			$GLOBALS['salt_test_meta'][ $id ]['sectorRecord'] = '80';
		}
		$GLOBALS['salt_test_meta'][95]['sectorRecord'] = '81';

		$this->assertSame( array( 'Newer', 'Older' ), array_column( salt_sector_case_studies( 80 ), 'post_title' ) );
		$this->assertSame( array(), salt_sector_case_studies( 0 ) );
	}

	public function test_an_empty_sector_archive_is_a_web_page_not_a_collection_page(): void {
		global $wp_query;
		$GLOBALS['salt_test_sector_archive'] = true;
		$wp_query                            = (object) array( 'post_count' => 0 );

		$this->assertFalse( salt_sector_schema_context( array( 'is_archive' => true ) )['is_archive'] );

		$GLOBALS['salt_test_sector_archive'] = false;
	}

	public function test_a_sector_body_is_held_to_the_intro_list_on_save(): void {
		$saved = salt_service_intro_on_save(
			array(
				'post_type'    => 'sector',
				'post_content' => '<h2>Head</h2><p>Kept <strong>bold</strong>.</p>',
			)
		);
		$this->assertStringNotContainsString( '<h2>', $saved['post_content'] );
		$this->assertStringContainsString( '<strong>bold</strong>', $saved['post_content'] );
	}
}
