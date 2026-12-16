<?php
/**
 * The showcase's filter, card styles, card line and photo fallback, and the
 * case-study view's related list (salt-contract 3.2.0, ID-4468).
 *
 * The markup is proved against the contract's fixtures by the conformance
 * runner; these hold the logic around it: when the filter is on, the count
 * it lifts, the script it loads, the head's scriptless style, the redirect
 * check, the borrowed picture never reaching the item, and the related
 * list's order and shared sector.
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

foreach ( array( 'acf', 'media', 'blog', 'gallery', 'work', 'service', 'terms', 'views', 'redirect' ) as $salt_shim ) {
	require_once __DIR__ . '/../shims/' . $salt_shim . '.php';
}
unset( $salt_shim );

final class ShowcaseFilterCardsTest extends SaltTestCase {

	protected function setUp(): void {
		parent::setUp();
		salt_test_seed_fc( array() );
		salt_test_attachments_reset();
		$GLOBALS['salt_test_meta']             = array();
		$GLOBALS['salt_test_permalinks']       = array();
		$GLOBALS['salt_test_attachments'][801] = array(
			'src'    => 'https://example.test/meadow.jpg',
			'width'  => 800,
			'height' => 600,
			'srcset' => '',
			'sizes'  => array(),
			'alt'    => 'A meadow',
		);
		$GLOBALS['salt_test_attachments'][802] = array(
			'src'    => 'https://example.test/gate.jpg',
			'width'  => 800,
			'height' => 600,
			'srcset' => '',
			'sizes'  => array(),
			'alt'    => 'A gate',
		);
	}

	/**
	 * Render one collection-showcase row.
	 *
	 * @param array<string,mixed> $fields Row fields.
	 * @return string
	 */
	private function render( array $fields ): string {
		salt_test_seed_fc(
			array(
				array(
					'layout' => 'collection-showcase',
					'fields' => $fields,
				),
			)
		);
		the_row();
		ob_start();
		salt_render_section( 'collection-showcase', array( 'index' => 1 ) );
		return (string) ob_get_clean();
	}

	/**
	 * Two services (Meadow sowing stored first) and four case studies,
	 * newest first: each with its client and the services given.
	 *
	 * @param array<int,int[]> $services Case study index => service IDs.
	 * @return void
	 */
	private function seed( array $services ): void {
		$posts = array(
			new WP_Post(
				array(
					'ID'         => 51,
					'post_type'  => 'service',
					'post_title' => 'Planting design',
					'post_name'  => 'planting-design',
					'menu_order' => 2,
				)
			),
			new WP_Post(
				array(
					'ID'         => 52,
					'post_type'  => 'service',
					'post_title' => 'Meadow sowing',
					'post_name'  => 'meadow-sowing',
					'menu_order' => 1,
				)
			),
		);
		foreach ( array( 'Hill School', 'Harbour Hotels', 'Orchard Primary', 'Private client' ) as $i => $client ) {
			$id      = 61 + $i;
			$posts[] = new WP_Post(
				array(
					'ID'         => $id,
					'post_type'  => 'work',
					'post_title' => 'Project ' . $id,
					'post_name'  => 'project-' . $id,
					'post_date'  => sprintf( '2026-01-01 00:%02d:00', 59 - $i ),
				)
			);
			$GLOBALS['salt_test_fields'][ (string) $id ] = array(
				'client'   => $client,
				'services' => $services[ $i ] ?? array(),
			);
		}
		$GLOBALS['salt_test_posts'] = $posts;
	}

	// -----------------------------------------------------------------
	// The filter.
	// -----------------------------------------------------------------

	public function test_a_filter_whose_items_carry_two_terms_draws_every_item_with_its_group(): void {
		$this->seed( array( array( 51 ), array( 52 ), array( 51, 52 ), array() ) );
		$html = $this->render(
			array(
				'source' => 'case-studies',
				'layout' => 'grid',
				'filter' => 'services',
				'query'  => array(
					'mode'  => 'automatic',
					'count' => 2,
				),
			)
		);

		$this->assertStringContainsString( 'data-source="case-studies" data-filter="services">', $html );
		$this->assertSame( 4, substr_count( $html, '<li data-terms=' ), 'With the filter on the count is not applied.' );
		$this->assertMatchesRegularExpression( '#aria-label="Filter projects by service"><button[^>]*aria-pressed="true" data-term="">All projects</button><button[^>]*data-term="meadow-sowing">Meadow sowing</button><button[^>]*data-term="planting-design">Planting design</button></div><p class="salt-sr-only" role="status"></p>#', $html, 'All, then each term in the services\' stored order, then the empty status.' );
		$this->assertStringContainsString( '<li data-terms="meadow-sowing planting-design">', $html );
		$this->assertStringContainsString( '<li data-terms="">', $html, 'An item with no term shows only on All.' );
		$this->assertStringContainsString( '<p class="salt-showcase__meta">Meadow sowing, Planting design</p>', $html, 'The line is the filter\'s own.' );
		$this->assertStringNotContainsString( 'Hill School', $html );
		$this->assertTrue( wp_script_is( 'salt-section-filter' ), 'The script loads where a filter is drawn.' );
		$this->assertSame( 'defer', $GLOBALS['salt_test_enqueued']['scripts']['salt-section-filter']['args']['strategy'] );
	}

	public function test_a_filter_over_one_term_or_under_another_layout_is_off(): void {
		$this->seed( array( array( 51 ), array( 51 ), array(), array() ) );
		$one = $this->render(
			array(
				'source' => 'case-studies',
				'layout' => 'list',
				'filter' => 'services',
				'query'  => array(
					'mode'  => 'automatic',
					'count' => 2,
				),
			)
		);
		$this->assertStringNotContainsString( 'salt-filter', $one );
		$this->assertStringNotContainsString( 'data-filter', $one );
		$this->assertSame( 2, substr_count( $one, '<li>' ), 'The count applies.' );
		$this->assertStringContainsString( '<p class="salt-showcase__meta">Hill School</p>', $one, 'The line is the card line\'s, the client by default.' );
		$this->assertFalse( wp_script_is( 'salt-section-filter' ) );

		$this->seed( array( array( 51 ), array( 52 ) ) );
		$featured = $this->render(
			array(
				'source' => 'case-studies',
				'layout' => 'featured',
				'filter' => 'services',
			)
		);
		$this->assertStringNotContainsString( 'data-filter', $featured );
		$this->assertStringNotContainsString( 'data-terms', $featured );
	}

	public function test_a_sector_filter_needs_the_sector_records_on(): void {
		$this->seed( array() );
		$GLOBALS['salt_test_posts'][]                  = new WP_Post(
			array(
				'ID'         => 71,
				'post_type'  => 'sector',
				'post_title' => 'Education',
				'post_name'  => 'education',
			)
		);
		$GLOBALS['salt_test_posts'][]                  = new WP_Post(
			array(
				'ID'         => 72,
				'post_type'  => 'sector',
				'post_title' => 'Hospitality',
				'post_name'  => 'hospitality',
			)
		);
		$GLOBALS['salt_test_meta'][61]['sectorRecord'] = 71;
		$GLOBALS['salt_test_meta'][62]['sectorRecord'] = 72;
		$fields                                        = array(
			'source' => 'case-studies',
			'layout' => 'grid',
			'filter' => 'sectors',
		);

		$this->assertStringNotContainsString( 'data-filter', $this->render( $fields ), 'Records off: no sector is carried.' );

		$GLOBALS['salt_test_fields']['option']['module_sector'] = 1;
		$html = $this->render( $fields );
		$this->assertStringContainsString( 'data-filter="sectors"', $html );
		$this->assertStringContainsString( 'aria-label="Filter projects by sector"', $html );
		$this->assertStringContainsString( '<li data-terms="education">', $html );
		$this->assertStringContainsString( '<p class="salt-showcase__meta">Hospitality</p>', $html );
	}

	// -----------------------------------------------------------------
	// Card style and card line.
	// -----------------------------------------------------------------

	public function test_the_card_style_is_written_only_for_caption_and_outline(): void {
		$this->seed( array() );
		$fields = array(
			'source' => 'case-studies',
			'layout' => 'grid',
		);
		$this->assertStringNotContainsString( 'data-card-style', $this->render( $fields + array( 'cardStyle' => 'standard' ) ) );
		$this->assertStringContainsString( 'data-columns="3" data-card-style="caption">', $this->render( $fields + array( 'cardStyle' => 'caption' ) ) );
		$this->assertStringContainsString( 'data-card-style="outline"', $this->render( array( 'layout' => 'list' ) + $fields + array( 'cardStyle' => 'outline' ) ) );
		$this->assertStringNotContainsString( 'data-card-style', $this->render( array( 'layout' => 'accordion' ) + $fields + array( 'cardStyle' => 'outline' ) ), 'Only grid, list and featured draw cards with a style.' );
	}

	public function test_the_card_line_is_the_client_its_services_its_sector_or_none(): void {
		$this->seed( array( array( 51, 52 ) ) );
		$GLOBALS['salt_test_fields']['61']['sector'] = 'Education';
		$fields                                      = array(
			'source' => 'case-studies',
			'layout' => 'list',
			'query'  => array(
				'mode'  => 'automatic',
				'count' => 1,
			),
		);

		$this->assertStringContainsString( '>Hill School</p>', $this->render( $fields ) );
		$this->assertStringContainsString( '>Meadow sowing, Planting design</p>', $this->render( $fields + array( 'cardLine' => 'services' ) ), 'Services in their stored order.' );
		$this->assertStringContainsString( '>Education</p>', $this->render( $fields + array( 'cardLine' => 'sectors' ) ) );
		$this->assertStringNotContainsString( 'salt-showcase__meta', $this->render( $fields + array( 'cardLine' => 'none' ) ) );
	}

	public function test_the_schema_still_names_the_client_whatever_the_line(): void {
		$this->seed( array( array( 51 ) ) );
		$this->render(
			array(
				'source'   => 'case-studies',
				'layout'   => 'list',
				'cardLine' => 'services',
				'query'    => array(
					'mode'  => 'automatic',
					'count' => 1,
				),
			)
		);
		$this->assertSame( 'Hill School', salt_schema_queue()[0]['about']['name'] ?? null );
	}

	// -----------------------------------------------------------------
	// The photo fallback.
	// -----------------------------------------------------------------

	public function test_a_service_without_a_photo_borrows_its_first_open_case_studys_on_the_card_only(): void {
		$this->seed( array( array( 52 ), array( 52 ), array( 52 ) ) );
		$GLOBALS['salt_test_posts'][2]->salt_thumbnail_id = 802;
		$GLOBALS['salt_test_posts'][2]->post_password     = 'secret'; // Protected: passed over.
		$GLOBALS['salt_test_posts'][4]->salt_thumbnail_id = 801;      // The second has none; the third lends its photo.
		$fields = array(
			'source' => 'services',
			'layout' => 'grid',
		);

		$this->assertStringNotContainsString( '<img', $this->render( $fields ), 'Off by default.' );

		$html = $this->render( $fields + array( 'imageFallback' => true ) );
		$this->assertSame( 1, substr_count( $html, '<img' ), 'Planting design has no case study to borrow from.' );
		$this->assertStringContainsString( 'alt="A meadow"', $html );
		$this->assertStringNotContainsString( 'A gate', $html );
		$this->assertSame( 0, get_post_thumbnail_id( get_post( 52 ) ), 'The service\'s own thumbnail is unchanged.' );
	}

	// -----------------------------------------------------------------
	// Outside the section.
	// -----------------------------------------------------------------

	public function test_the_head_carries_the_filters_scriptless_style_and_the_policy_allows_it(): void {
		ob_start();
		salt_output_filter_noscript();
		$this->assertSame( "<noscript><style>.salt-filter{--salt-filter-scriptless:none}</style></noscript>\n", ob_get_clean() );
		$hash = base64_encode( hash( 'sha256', '.salt-filter{--salt-filter-scriptless:none}', true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- A CSP hash.
		$this->assertStringContainsString( "'sha256-{$hash}'", salt_security_headers()['Content-Security-Policy'] );
	}

	public function test_the_scripts_tag_carries_the_status_wording(): void {
		$attributes = salt_collection_filter_script_labels( array( 'id' => 'salt-section-filter-js' ) );
		$this->assertSame( 'Showing {n} projects', $attributes['data-showing'] );
		$this->assertSame( 'Showing {n} project', $attributes['data-showing-one'] );
		$this->assertSame( array( 'id' => 'other-js' ), salt_collection_filter_script_labels( array( 'id' => 'other-js' ) ) );
	}

	/**
	 * Seed the page's stored rows: one showcase over the case studies.
	 *
	 * @param array<string,mixed> $fields The showcase's fields.
	 * @return void
	 */
	private function seed_page( array $fields ): void {
		$fields = $fields + array(
			'source' => 'case-studies',
			'layout' => 'grid',
			'query'  => array(
				'mode'  => 'automatic',
				'count' => 2,
			),
		);
		salt_test_seed_fc(
			array(
				array(
					'layout' => 'collection-showcase',
					'fields' => $fields,
				),
			)
		);
		// The same row as get_field() returns it (the page in place and the
		// page at the archive's address, 9001 in the get_page_by_path() shim).
		$stored = array( array( 'acf_fc_layout' => 'collection-showcase' ) + $fields );
		$GLOBALS['salt_test_fields']['current']['sections'] = $stored;
		$GLOBALS['salt_test_fields']['9001']['sections']    = $stored;
	}

	public function test_the_routing_reaches_the_filter_decision_before_any_section_is_drawn(): void {
		// The section's resolver file is loaded only when a section is drawn;
		// the 'request' filter and 'template_redirect' run before that.
		foreach ( array( 'salt_collection_showcase_row_filter', 'salt_collection_showcase_filter' ) as $function ) {
			$this->assertStringEndsWith( '/inc/services/collection-filter.php', (string) ( new ReflectionFunction( $function ) )->getFileName(), "{$function}() is defined beside the routing that asks it." );
		}
		$this->assertStringContainsString( "require_once SALT_DIR . '/inc/services/collection-filter.php';", (string) file_get_contents( dirname( __DIR__, 2 ) . '/functions.php' ), 'functions.php loads it on every request.' );
	}

	public function test_a_page_has_a_filtered_showcase_only_where_the_filter_is_drawn(): void {
		$this->seed( array( array( 51 ), array( 52 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertTrue( salt_page_has_filtered_showcase(), 'Two terms among the selected case studies: the filter is drawn.' );
		$this->seed_page(
			array(
				'filter' => 'services',
				'layout' => 'featured',
			)
		);
		$this->assertFalse( salt_page_has_filtered_showcase() );
		$this->seed_page( array( 'filter' => 'none' ) );
		$this->assertFalse( salt_page_has_filtered_showcase() );

		$this->seed( array( array( 51 ), array( 51 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertFalse( salt_page_has_filtered_showcase(), 'One term: no filter is drawn.' );

		$this->seed( array() );
		$this->seed_page( array( 'filter' => 'sectors' ) );
		$this->assertFalse( salt_page_has_filtered_showcase(), 'No terms (the sector records are off): no filter is drawn.' );
		$this->assertFalse( wp_script_is( 'salt-section-filter' ), 'Asking does not load the script.' );
	}

	public function test_a_page_at_the_case_study_index_with_a_filter_stands_in_for_the_archive(): void {
		$GLOBALS['salt_test_archive_links'] = array( 'work' => 'https://example.test/work/' );
		$GLOBALS['salt_test_paths']         = array( 'work' => 'page' );
		$archive                            = array( 'post_type' => 'work' );

		$this->assertSame( $archive, salt_case_study_index_page( $archive ), 'A page with no filtered showcase stays hidden, as before.' );

		$this->seed( array( array( 51 ), array( 52 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertSame( array( 'pagename' => 'work' ), salt_case_study_index_page( $archive ) );
		$this->assertSame(
			array(
				'pagename' => 'work',
				'paged'    => '2',
			),
			salt_case_study_index_page( $archive + array( 'paged' => '2' ) ),
			'The page number is kept, so the paged address is redirected to the index.'
		);
		$single = array(
			'post_type' => 'work',
			'work'      => 'hill-school',
			'name'      => 'hill-school',
		);
		$this->assertSame( $single, salt_case_study_index_page( $single ) );
		$this->assertSame( $archive + array( 'feed' => 'feed' ), salt_case_study_index_page( $archive + array( 'feed' => 'feed' ) ) );
	}

	/**
	 * Run the redirect handler; where it sent the request, or null.
	 *
	 * @return array{location: string, status: int}|null
	 */
	private function redirect(): ?array {
		try {
			salt_redirect_filtered_index_pages();
		} catch ( Salt_Test_Redirect $redirect ) {
			return array(
				'location' => $redirect->location,
				'status'   => $redirect->status,
			);
		}
		return null;
	}

	public function test_a_filtered_index_redirects_its_paged_addresses_to_itself(): void {
		$GLOBALS['salt_test_queried_id']       = 9001;
		$GLOBALS['salt_test_permalinks'][9001] = 'https://example.test/work/';
		$this->seed( array( array( 51 ), array( 52 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );

		$GLOBALS['salt_test_query_vars'] = array();
		$this->assertNull( $this->redirect(), 'The index itself is served.' );

		$GLOBALS['salt_test_query_vars'] = array( 'paged' => 2 );
		$this->assertSame(
			array(
				'location' => 'https://example.test/work/',
				'status'   => 301,
			),
			$this->redirect(),
			'/page/2/ is sent permanently to the index.'
		);

		$GLOBALS['salt_test_query_vars'] = array( 'page' => 3 );
		$this->assertSame( 'https://example.test/work/', $this->redirect()['location'] ?? null, '/3/ is sent to the index too.' );
	}

	public function test_a_page_whose_filter_is_not_drawn_keeps_its_paged_addresses(): void {
		$GLOBALS['salt_test_queried_id']       = 9001;
		$GLOBALS['salt_test_permalinks'][9001] = 'https://example.test/work/';
		$GLOBALS['salt_test_query_vars']       = array( 'paged' => 2 );

		$this->seed( array( array( 51 ), array( 51 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertNull( $this->redirect(), 'One term: no filter is drawn, so /page/2/ is not redirected.' );

		$this->seed( array() );
		$this->seed_page( array( 'filter' => 'sectors' ) );
		$this->assertNull( $this->redirect(), 'No terms: no redirect.' );

		$this->seed_page( array( 'filter' => 'none' ) );
		$this->assertNull( $this->redirect(), 'No filter set: no redirect.' );
	}

	public function test_only_the_archive_itself_is_replaced_never_the_admin_list_or_a_search(): void {
		$GLOBALS['salt_test_archive_links'] = array( 'work' => 'https://example.test/work/' );
		$GLOBALS['salt_test_paths']         = array( 'work' => 'page' );
		$this->seed( array( array( 51 ), array( 52 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertSame( array( 'pagename' => 'work' ), salt_case_study_index_page( array( 'post_type' => 'work' ) ), 'The archive itself is replaced.' );

		$search = array(
			'post_type' => 'work',
			's'         => 'hotel',
		);
		$this->assertSame( $search, salt_case_study_index_page( $search ), 'A search scoped to case studies keeps its search.' );
		$ordered = array(
			'post_type' => 'work',
			'orderby'   => 'title',
		);
		$this->assertSame( $ordered, salt_case_study_index_page( $ordered ), 'Any var beyond the page number leaves the request alone.' );

		// wp-admin/edit.php?post_type=work runs the 'request' filter too (wp_edit_posts_query() -> wp()).
		$GLOBALS['salt_test_is_admin'] = true;
		$admin                         = array( 'post_type' => 'work' );
		$this->assertSame( $admin, salt_case_study_index_page( $admin ), 'The admin\'s case-study list is never replaced by the page.' );
		$this->assertSame( $admin + array( 'paged' => '2' ), salt_case_study_index_page( $admin + array( 'paged' => '2' ) ) );
	}

	public function test_a_page_whose_filter_is_not_drawn_leaves_the_archive_and_its_pages_alone(): void {
		$GLOBALS['salt_test_archive_links'] = array( 'work' => 'https://example.test/work/' );
		$GLOBALS['salt_test_paths']         = array( 'work' => 'page' );
		$archive                            = array( 'post_type' => 'work' );

		$this->seed( array( array( 51 ), array( 51 ), array(), array() ) );
		$this->seed_page( array( 'filter' => 'services' ) );
		$this->assertSame( $archive, salt_case_study_index_page( $archive ), 'One term: the paginated archive is kept.' );
		$this->assertSame( $archive + array( 'paged' => '2' ), salt_case_study_index_page( $archive + array( 'paged' => '2' ) ) );

		$this->seed( array() );
		$this->seed_page( array( 'filter' => 'sectors' ) );
		$this->assertSame( $archive, salt_case_study_index_page( $archive ), 'No terms: the paginated archive is kept.' );
	}

	// -----------------------------------------------------------------
	// Related case studies.
	// -----------------------------------------------------------------

	public function test_related_case_studies_share_a_sector_or_a_service_in_stored_order(): void {
		$this->seed(
			array(
				0 => array( 52 ),
				2 => array( 51, 52 ),
				3 => array( 51 ),
			)
		);
		$GLOBALS['salt_test_fields']['61']['sector'] = 'Education';
		$GLOBALS['salt_test_fields']['62']['sector'] = 'Education';
		$GLOBALS['salt_test_fields']['63']['sector'] = 'Community';
		$GLOBALS['salt_test_fields']['64']['sector'] = 'Community';

		$related = salt_case_study_related( 61 );
		$this->assertSame( array( 62, 63 ), array_map( static fn( WP_Post $p ): int => (int) $p->ID, $related['posts'] ), 'Project 62 shares the sector, 63 a service; 64 shares neither.' );
		$this->assertNull( $related['sector'], 'A related project in another sector gives the general heading.' );

		$GLOBALS['salt_test_fields']['63']['sector'] = 'Education';
		$this->assertSame( 'Education', salt_case_study_related( 61 )['sector'], 'Every related project in its sector names the sector once.' );

		$GLOBALS['salt_test_fields']['64'] = array( 'client' => 'Private client' );
		$this->assertSame(
			array(
				'posts'  => array(),
				'sector' => null,
			),
			salt_case_study_related( 64 ),
			'No sector and no shared service: nothing related.'
		);
	}

	public function test_related_case_studies_leave_out_a_password_protected_one(): void {
		$this->seed(
			array(
				0 => array( 52 ),
				1 => array( 52 ),
				2 => array( 52 ),
				3 => array( 52 ),
			)
		);
		foreach ( $GLOBALS['salt_test_posts'] as $post ) {
			if ( 62 === (int) $post->ID ) {
				$post->post_password = 'secret';
			}
		}

		$this->assertSame(
			array( 63, 64 ),
			array_map( static fn( WP_Post $p ): int => (int) $p->ID, salt_case_study_related( 61 )['posts'] ),
			'Project 62 shares the service but is password-protected, so it is left out, as the image fallback and the project count leave it out.'
		);
	}

	public function test_related_case_studies_are_off_until_the_site_turns_them_on(): void {
		$this->assertFalse( salt_case_study_settings()['related'] );
		$GLOBALS['salt_test_fields']['option']['case_study_related'] = 1;
		$this->assertTrue( salt_case_study_settings()['related'] );
	}
}
