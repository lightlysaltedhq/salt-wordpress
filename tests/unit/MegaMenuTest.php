<?php
/**
 * Mega menus (salt-contract 3.2.0, markup/site-header.json; ID-4480): the
 * per-item switch and its save, the layout by count, the walker's mega
 * markup in the bar and the drawer, and the picture rule. The script's
 * keyboard and hover intent are checked in Chromium
 * (tests/real-acf/mega-menu.mjs).
 *
 * @package Salt\Tests
 */

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../shims/acf.php';
require_once __DIR__ . '/../shims/nav.php';
require_once __DIR__ . '/../shims/media.php';
require_once __DIR__ . '/../shims/work.php';
require_once __DIR__ . '/../shims/submissions.php';
require_once dirname( __DIR__, 2 ) . '/inc/query/resolver.php';
require_once dirname( __DIR__, 2 ) . '/inc/services/chrome.php';
require_once dirname( __DIR__, 2 ) . '/inc/class-salt-nav-walker.php';

if ( ! function_exists( 'delete_post_meta' ) ) {
	/**
	 * delete_post_meta shim over the generic meta store.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @return bool
	 */
	function delete_post_meta( int $post_id, string $meta_key ): bool {
		unset( $GLOBALS['salt_test_meta'][ $post_id ][ $meta_key ] );
		return true;
	}
}

if ( ! function_exists( 'checked' ) ) {
	/**
	 * checked shim (core's form helper).
	 *
	 * @param mixed $checked One value.
	 * @param mixed $current The other.
	 * @param bool  $display Echo it.
	 * @return string
	 */
	function checked( $checked, $current = true, bool $display = true ): string {
		$result = (string) $checked === (string) $current ? " checked='checked'" : '';
		if ( $display ) {
			echo $result; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed string.
		}
		return $result;
	}
}

if ( ! function_exists( 'is_post_type_viewable' ) ) {
	/**
	 * is_post_type_viewable shim: $GLOBALS['salt_test_viewable'][ type ].
	 *
	 * @param string $post_type Post type.
	 * @return bool
	 */
	function is_post_type_viewable( string $post_type ): bool {
		return ! empty( $GLOBALS['salt_test_viewable'][ $post_type ] );
	}
}

final class MegaMenuTest extends SaltTestCase {

	protected function setUp(): void {
		parent::setUp();
		salt_test_menus_reset();
		salt_test_attachments_reset();
		salt_mega_case_study_pictures( true );
		$GLOBALS['salt_test_meta']     = array();
		$GLOBALS['salt_test_viewable'] = array();
	}

	protected function tearDown(): void {
		unset( $_POST['update-nav-menu-nonce'], $_POST['menu-item-db-id'], $_POST['menu-item-salt-mega'], $GLOBALS['salt_test_viewable'] );
		salt_mega_case_study_pictures( true );
		parent::tearDown();
	}

	/**
	 * A menu item as wp_nav_menu() hands it to the walker.
	 *
	 * @param int                 $id     Item ID.
	 * @param int                 $parent_id Parent item ID.
	 * @param array<string,mixed> $props     Overrides.
	 * @return object
	 */
	private static function item( int $id, int $parent_id = 0, array $props = array() ): object {
		return (object) array_merge(
			array(
				'ID'               => $id,
				'db_id'            => $id,
				'menu_item_parent' => $parent_id,
				'title'            => 'Item ' . $id,
				'url'              => '/item-' . $id . '/',
				'current'          => false,
				'target'           => '',
				'description'      => '',
				'type'             => 'custom',
				'object_id'        => 0,
			),
			$props
		);
	}

	/**
	 * A menu of one item set to open a mega menu (ID 2) with $count links.
	 *
	 * @param int $count Links in its submenu.
	 * @return void
	 */
	private static function mega_menu( int $count ): void {
		$items = array( self::item( 1 ), self::item( 2 ) );
		for ( $i = 1; $i <= $count; $i++ ) {
			$items[] = self::item( 10 + $i, 2, array( 'description' => 1 === $i ? "Line\n  one <b>here</b>." : '' ) );
		}
		$GLOBALS['salt_test_menu_items']['primary']     = $items;
		$GLOBALS['salt_test_meta'][2][ SALT_MEGA_META ] = '1';
	}

	/**
	 * Seed an attachment the image helpers resolve.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	private static function attachment( int $id ): void {
		$GLOBALS['salt_test_attachments'][ $id ] = array(
			'src'    => 'https://uploads.example/' . $id . '.jpg',
			'width'  => 64,
			'height' => 48,
			'alt'    => 'An editor\'s alt',
		);
	}

	/**
	 * Count => layout.
	 *
	 * @return array<string,array{int,string}>
	 */
	public static function layouts(): array {
		return array(
			'one link'    => array( 1, 'cards' ),
			'two links'   => array( 2, 'cards' ),
			'three links' => array( 3, 'grid' ),
			'four links'  => array( 4, 'grid' ),
			'five links'  => array( 5, 'rows' ),
			'nine links'  => array( 9, 'rows' ),
		);
	}

	#[DataProvider( 'layouts' )]
	public function test_the_layout_follows_the_number_of_links( int $count, string $layout ): void {
		$this->assertSame( $layout, salt_mega_layout( $count ) );

		self::mega_menu( $count );
		$html = salt_header_nav_html( Salt_Nav_Walker::salt_menu( 'primary' ), salt_chrome_labels( 'header' ) );

		$this->assertStringContainsString( '<li class="salt-nav__item" data-mega="' . $layout . '"><a class="salt-nav__link" href="/item-2/">', $html );
		$this->assertSame( 1, substr_count( $html, 'data-mega' ), 'Only the item set carries data-mega.' );
	}

	public function test_a_mega_link_draws_its_frame_label_and_description_named_by_fixed_ids(): void {
		self::mega_menu( 2 );
		$html = salt_header_nav_html( Salt_Nav_Walker::salt_menu( 'primary' ), salt_chrome_labels( 'header' ) );

		$this->assertStringContainsString(
			'<a class="salt-nav__sublink" href="/item-11/" aria-labelledby="site-header__submenu-2-label-1" aria-describedby="site-header__submenu-2-description-1">'
			. '<span class="salt-nav__media"></span>'
			. '<span class="salt-nav__label" id="site-header__submenu-2-label-1">Item 11</span>'
			. '<span class="salt-nav__description" id="site-header__submenu-2-description-1">Line one here.</span></a>',
			$html,
			'The core Description, as one line of plain text, drawn in full.'
		);
		$this->assertStringContainsString(
			'<a class="salt-nav__sublink" href="/item-12/" aria-labelledby="site-header__submenu-2-label-2"><span class="salt-nav__media"></span><span class="salt-nav__label" id="site-header__submenu-2-label-2">Item 12</span></a>',
			$html,
			'No description: no line and no aria-describedby.'
		);
	}

	public function test_the_drawers_copy_takes_its_own_ids_and_the_row_tile(): void {
		self::mega_menu( 2 );
		self::attachment( 501 );
		$GLOBALS['salt_test_menu_items']['primary'][2] = self::item(
			11,
			2,
			array(
				'type'      => 'post_type',
				'object_id' => 300,
			)
		);
		$this->seed_posts(
			array(
				array(
					'ID'                => 300,
					'post_type'         => 'page',
					'post_password'     => '',
					'salt_thumbnail_id' => 501,
				),
			)
		);
		$menu = Salt_Nav_Walker::salt_menu( 'primary' );

		$bar    = salt_header_nav_html( $menu, salt_chrome_labels( 'header' ) );
		$drawer = salt_header_nav_html( $menu, salt_chrome_labels( 'header' ), true );

		$this->assertStringContainsString( 'sizes="(min-width: 48.01rem) 17rem, 3.5rem"', $bar, 'The bar\'s cards take the menu-cards slot.' );
		$this->assertStringContainsString( 'alt="" loading="lazy" decoding="async"', $bar, 'Decorative and lazy, whatever the attachment\'s own alt.' );
		$this->assertStringContainsString( 'aria-labelledby="site-header__drawer-submenu-2-label-1"', $drawer );
		$this->assertStringContainsString( 'id="site-header__drawer-submenu-2-label-1"', $drawer );
		$this->assertStringContainsString( 'sizes="3.5rem"', $drawer, 'The drawer draws every mega link as a row.' );
		$this->assertStringNotContainsString( 'site-header__submenu-', $drawer );
	}

	public function test_an_item_set_without_children_and_the_footer_menu_draw_no_mega_menu(): void {
		$GLOBALS['salt_test_menu_items']['primary']     = array( self::item( 1 ), self::item( 2, 1 ), self::item( 3 ) );
		$GLOBALS['salt_test_menu_items']['footer']      = $GLOBALS['salt_test_menu_items']['primary'];
		$GLOBALS['salt_test_meta'][1][ SALT_MEGA_META ] = '1';
		$GLOBALS['salt_test_meta'][3][ SALT_MEGA_META ] = '1';

		$header = salt_header_nav_html( Salt_Nav_Walker::salt_menu( 'primary' ), salt_chrome_labels( 'header' ) );
		$footer = Salt_Nav_Walker::salt_menu( 'footer' );

		$this->assertSame( 1, substr_count( $header, 'data-mega="cards"' ), 'Item 3 is set but has no children.' );
		$this->assertFalse( $footer[0]['mega'], 'Mega menus are the header\'s alone.' );
		$this->assertArrayNotHasKey( 'description', $footer[0]['children'][0] );
	}

	public function test_a_link_takes_its_pages_featured_image_and_nothing_from_an_unpublished_or_protected_one(): void {
		$this->seed_posts(
			array(
				array(
					'ID'                => 300,
					'post_type'         => 'page',
					'post_password'     => '',
					'salt_thumbnail_id' => 501,
				),
				array(
					'ID'                => 301,
					'post_type'         => 'page',
					'post_password'     => 'secret',
					'salt_thumbnail_id' => 502,
				),
				array(
					'ID'                => 302,
					'post_type'         => 'page',
					'post_status'       => 'draft',
					'post_password'     => '',
					'salt_thumbnail_id' => 503,
				),
			)
		);
		$link = static fn( int $object_id, string $type = 'post_type' ): int => salt_mega_picture_id(
			self::item(
				9,
				0,
				array(
					'type'      => $type,
					'object_id' => $object_id,
				)
			)
		);

		$this->assertSame( 501, $link( 300 ) );
		$this->assertSame( 0, $link( 301 ), 'A password-protected page draws none.' );
		$this->assertSame( 0, $link( 302 ), 'An unpublished page draws none.' );
		$this->assertSame( 0, $link( 300, 'custom' ), 'An address outside the site draws none.' );
	}

	public function test_a_service_without_a_picture_borrows_its_first_public_case_studys(): void {
		$this->seed_posts(
			array(
				array(
					'ID'            => 400,
					'post_type'     => 'service',
					'post_password' => '',
				),
				// Newest first (the case studies' stored order): 501 is protected,
				// 502 a draft, 503 has no picture, 504 is the first that counts.
				array(
					'ID'                => 501,
					'post_type'         => 'work',
					'post_date'         => '2026-06-05 00:00:00',
					'post_password'     => 'secret',
					'salt_thumbnail_id' => 601,
				),
				array(
					'ID'                => 502,
					'post_type'         => 'work',
					'post_status'       => 'draft',
					'post_date'         => '2026-06-04 00:00:00',
					'post_password'     => '',
					'salt_thumbnail_id' => 602,
				),
				array(
					'ID'            => 503,
					'post_type'     => 'work',
					'post_date'     => '2026-06-03 00:00:00',
					'post_password' => '',
				),
				array(
					'ID'                => 504,
					'post_type'         => 'work',
					'post_date'         => '2026-06-02 00:00:00',
					'post_password'     => '',
					'salt_thumbnail_id' => 604,
				),
				array(
					'ID'                => 505,
					'post_type'         => 'work',
					'post_date'         => '2026-06-01 00:00:00',
					'post_password'     => '',
					'salt_thumbnail_id' => 605,
				),
			)
		);
		foreach ( array( 501, 502, 503, 504, 505 ) as $study ) {
			$GLOBALS['salt_test_meta'][ $study ]['services'] = array( '400' );
		}

		$this->assertSame(
			604,
			salt_mega_picture_id(
				self::item(
					9,
					0,
					array(
						'type'      => 'post_type',
						'object_id' => 400,
					)
				)
			)
		);
	}

	public function test_a_sector_borrows_a_case_studys_picture_only_where_sector_pages_are_public(): void {
		$this->seed_posts(
			array(
				array(
					'ID'            => 410,
					'post_type'     => 'sector',
					'post_password' => '',
					'post_title'    => 'Housing',
				),
				array(
					'ID'                => 510,
					'post_type'         => 'work',
					'post_password'     => '',
					'post_title'        => 'Housing project',
					'salt_thumbnail_id' => 610,
				),
			)
		);
		$GLOBALS['salt_test_meta'][510]['sectorRecord'] = '410';
		$item = self::item(
			9,
			0,
			array(
				'type'      => 'post_type',
				'object_id' => 410,
			)
		);

		$this->assertSame( 0, salt_mega_picture_id( $item ), 'No sector pages: no sector fallback.' );
		$GLOBALS['salt_test_viewable']['sector'] = true;
		$this->assertSame( 610, salt_mega_picture_id( $item ) );
	}

	public function test_the_switch_is_offered_on_top_level_items_only(): void {
		$GLOBALS['salt_test_meta'][7][ SALT_MEGA_META ] = '1';

		ob_start();
		salt_mega_menu_field( 7, self::item( 7 ), 0 );
		$top = (string) ob_get_clean();
		ob_start();
		salt_mega_menu_field( 8, self::item( 8, 7 ), 1 );
		$nested = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="menu-item-salt-mega[7]" value="1" checked=\'checked\'>', $top );
		$this->assertSame( '', $nested );
	}

	public function test_only_the_menus_screens_own_form_changes_the_switch(): void {
		$GLOBALS['salt_test_meta'][7][ SALT_MEGA_META ] = '1';

		// The Customizer, REST and code save the item without the field.
		salt_mega_save_menu_field( 3, 7 );
		$this->assertTrue( salt_mega_item( 7 ), 'A save without the Menus form keeps the switch.' );

		$_POST['update-nav-menu-nonce']    = wp_create_nonce( 'update-nav_menu' );
		$_POST['menu-item-db-id']          = array( 7 => '7' );
		$GLOBALS['salt_test_user']['caps'] = array();
		salt_mega_save_menu_field( 3, 7 );
		$this->assertTrue( salt_mega_item( 7 ), 'A user who may not edit menus changes nothing.' );

		$GLOBALS['salt_test_user']['caps'] = array( 'edit_theme_options' );
		salt_mega_save_menu_field( 3, 7 );
		$this->assertFalse( salt_mega_item( 7 ), 'The Menus form without the box ticked clears it.' );

		$_POST['menu-item-salt-mega'] = array( 7 => '1' );
		salt_mega_save_menu_field( 3, 7 );
		$this->assertTrue( salt_mega_item( 7 ) );

		$_POST['update-nav-menu-nonce'] = 'forged';
		unset( $_POST['menu-item-salt-mega'] );
		salt_mega_save_menu_field( 3, 7 );
		$this->assertTrue( salt_mega_item( 7 ), 'A bad nonce changes nothing.' );
	}
}
