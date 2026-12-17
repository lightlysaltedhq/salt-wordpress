<?php
/**
 * Mega menus in the header (salt-contract markup/site-header.json, 3.2.0,
 * ID-4466): the per-item switch, the layout by count and the picture rule.
 *
 * An editor opts a top-level item of the header menu in from Appearance →
 * Menus (salt_mega_menu_field()). Each of its submenu links then draws its
 * picture, its label and the menu item's core Description inside the link
 * (salt_header_nav_items_html()); assets/src/js/lib/mega-menu.js adds the
 * hover intent, the rows panel's preview and the cards panel's offset.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The menu item's own meta that holds the switch ('1' when set).
 */
const SALT_MEGA_META = '_salt_mega';

/**
 * Whether a menu item is set to open a mega menu.
 *
 * @param int $item_id Menu item (nav_menu_item post) ID.
 * @return bool
 */
function salt_mega_item( int $item_id ): bool {
	return $item_id > 0 && '1' === (string) get_post_meta( $item_id, SALT_MEGA_META, true );
}

/**
 * The panel's layout by the number of links in its submenu: cards for one
 * or two, grid for three or four, rows for five or more.
 *
 * @param int $count Links in the submenu (at least 1).
 * @return string cards|grid|rows
 */
function salt_mega_layout( int $count ): string {
	if ( $count <= 2 ) {
		return 'cards';
	}
	return $count <= 4 ? 'grid' : 'rows';
}

/**
 * The switch in Appearance → Menus, on top-level items only: the header
 * draws one submenu level, so only a top-level item can open a panel.
 *
 * @param int|string $item_id Menu item ID.
 * @param object     $item    Menu item.
 * @param int        $depth   Depth in the menu.
 * @return void
 */
function salt_mega_menu_field( $item_id, $item, $depth ): void {
	unset( $item );
	if ( 0 !== (int) $depth ) {
		return;
	}
	$item_id = (int) $item_id;
	printf(
		'<p class="field-salt-mega description description-wide"><label for="edit-menu-item-salt-mega-%1$d"><input type="checkbox" id="edit-menu-item-salt-mega-%1$d" name="menu-item-salt-mega[%1$d]" value="1"%2$s> %3$s</label><br><span class="description">%4$s</span></p>',
		(int) $item_id,
		checked( salt_mega_item( $item_id ), true, false ),
		esc_html__( 'Show as a mega menu', 'salt' ),
		esc_html__( 'In the header menu, when this item has a submenu. Each link in it shows its page\'s featured image and this screen\'s Description for that link.', 'salt' )
	);
}
add_action( 'wp_nav_menu_item_custom_fields', 'salt_mega_menu_field', 10, 3 );

/**
 * Save the switch with the menu. Only the Menus screen's own form changes
 * it: the Customizer, the REST API and code also call
 * wp_update_nav_menu_item() without the field, and must never clear it.
 *
 * @param int $menu_id         Menu term ID.
 * @param int $menu_item_db_id Menu item ID.
 * @return void
 */
function salt_mega_save_menu_field( $menu_id, $menu_item_db_id ): void {
	unset( $menu_id );
	$item_id = (int) $menu_item_db_id;
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified here.
	if (
		$item_id <= 0
		|| ! isset( $_POST['update-nav-menu-nonce'], $_POST['menu-item-db-id'][ $item_id ] )
		|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['update-nav-menu-nonce'] ) ), 'update-nav_menu' )
		|| ! current_user_can( 'edit_theme_options' )
	) {
		return;
	}
	$set = isset( $_POST['menu-item-salt-mega'][ $item_id ] );
	// phpcs:enable WordPress.Security.NonceVerification.Missing
	if ( $set ) {
		update_post_meta( $item_id, SALT_MEGA_META, '1' );
	} else {
		delete_post_meta( $item_id, SALT_MEGA_META );
	}
}
add_action( 'wp_update_nav_menu_item', 'salt_mega_save_menu_field', 10, 2 );

/**
 * A mega link's one line: the menu item's core Description as plain text,
 * drawn in full (never cut, and never filled from the linked page).
 *
 * @param object $item Menu item.
 * @return string '' for none.
 */
function salt_mega_description( $item ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $item->description ?? '' ) ) ) );
}

/**
 * A post whose picture the header may draw on every page: published and
 * not password-protected. The stored password is read, not
 * post_password_required(), which answers for the visitor holding the
 * password's cookie.
 *
 * @param int $post_id Post ID.
 * @return WP_Post|null
 */
function salt_mega_public_post( int $post_id ): ?WP_Post {
	$post = $post_id > 0 ? get_post( $post_id ) : null;
	if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status || '' !== (string) ( $post->post_password ?? '' ) ) {
		return null;
	}
	return $post;
}

/**
 * Each service's and sector's borrowed picture: the featured image of the
 * first case study, in the collection's stored order, that is published,
 * not password-protected, has a featured image and points at it (its
 * services include the service; its sectorRecord is the sector). Read once
 * per request, and only when a link needs it.
 *
 * @param bool $reset Forget the request's map (tests).
 * @return array{service:array<int,int>,sector:array<int,int>} Post ID => attachment ID.
 */
function salt_mega_case_study_pictures( bool $reset = false ): array {
	static $map = null;
	if ( $reset ) {
		$map = null;
		return array(
			'service' => array(),
			'sector'  => array(),
		);
	}
	if ( null !== $map ) {
		return $map;
	}
	$map      = array(
		'service' => array(),
		'sector'  => array(),
	);
	$defaults = salt_query_default_args( 'work' );
	$studies  = get_posts(
		array(
			'post_type'        => 'work',
			'post_status'      => 'publish',
			'numberposts'      => -1,
			'orderby'          => $defaults['orderby'],
			'order'            => $defaults['order'],
			'has_password'     => false,
			'suppress_filters' => false,
		)
	);
	foreach ( $studies as $study ) {
		if ( ! $study instanceof WP_Post || '' !== (string) ( $study->post_password ?? '' ) ) {
			continue;
		}
		$image = (int) get_post_thumbnail_id( $study );
		if ( $image <= 0 ) {
			continue;
		}
		foreach ( array_map( 'intval', (array) get_post_meta( $study->ID, 'services', true ) ) as $service ) {
			if ( $service > 0 && ! isset( $map['service'][ $service ] ) ) {
				$map['service'][ $service ] = $image;
			}
		}
		foreach ( salt_case_study_sectors( (int) $study->ID ) as $sector ) {
			if ( ! isset( $map['sector'][ $sector->ID ] ) ) {
				$map['sector'][ $sector->ID ] = $image;
			}
		}
	}
	return $map;
}

/**
 * A mega link's picture by the contract's picture rule: the featured image
 * of the page it links to; for a service with none, or a sector with none
 * where sector pages are public, the first matching case study's
 * (salt_mega_case_study_pictures()). Nothing from an unpublished or
 * password-protected page, and nothing for an address outside the site.
 *
 * @param object $item Menu item.
 * @return int Attachment ID, 0 for none.
 */
function salt_mega_picture_id( $item ): int {
	if ( 'post_type' !== ( $item->type ?? '' ) ) {
		return 0;
	}
	$post = salt_mega_public_post( (int) ( $item->object_id ?? 0 ) );
	if ( null === $post ) {
		return 0;
	}
	$image = (int) get_post_thumbnail_id( $post );
	if ( $image > 0 ) {
		return $image;
	}
	$type = (string) $post->post_type;
	if ( 'service' !== $type && ! ( 'sector' === $type && is_post_type_viewable( 'sector' ) ) ) {
		return 0;
	}
	return (int) ( salt_mega_case_study_pictures()[ $type ][ $post->ID ] ?? 0 );
}

/**
 * A link's sublink markup inside a mega menu: the picture's frame (empty
 * without a picture), the label and, with one, the description, inside the
 * link, which names its label and description by their fixed ids (SC-012).
 *
 * @param array<string,mixed> $child  Tree node (with image and description).
 * @param string              $id     The submenu's id.
 * @param int                 $number The link's position in it, from 1.
 * @param string              $slot   The picture's image slot (menu-cards, menu-grid, menu-rows).
 * @return string
 */
function salt_mega_link_html( array $child, string $id, int $number, string $slot ): string {
	$label_id    = $id . '-label-' . $number;
	$description = (string) ( $child['description'] ?? '' );
	$image       = salt_image_contract( (int) ( $child['image'] ?? 0 ), salt_image_slot_sizes( $slot ) );
	$inner       = '<span class="salt-nav__media">' . ( null !== $image ? salt_image_contract_html( $image, false, array( 'alt' => '' ) ) : '' ) . '</span>'
		. '<span class="salt-nav__label" id="' . esc_attr( $label_id ) . '">' . (string) ( $child['label_html'] ?? esc_html( (string) $child['label'] ) ) . '</span>';
	$named       = ' aria-labelledby="' . esc_attr( $label_id ) . '"';
	if ( '' !== $description ) {
		$description_id = $id . '-description-' . $number;
		$inner         .= '<span class="salt-nav__description" id="' . esc_attr( $description_id ) . '">' . esc_html( $description ) . '</span>';
		$named         .= ' aria-describedby="' . esc_attr( $description_id ) . '"';
	}
	return salt_nav_link_html( $child, 'salt-nav__sublink', false, $inner, $named );
}
