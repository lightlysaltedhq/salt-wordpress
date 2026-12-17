<?php
/**
 * CPTs: client and sector, the name-only records (salt-contract SC-035).
 *
 * A record is a name and nothing else, which a case study may point at
 * (clientRecord, sectorRecord). Each is its own module, off by default
 * (salt_modules_off_by_default()), and has no public surface: no single,
 * archive, rewrite or REST route.
 *
 * Sectors alone may have pages (the owner's ruling of 15/12/2026 on
 * sectors, salt-contract 3.2.0): with sector pages on
 * (salt_sector_pages_enabled()) the sector post type is public, with an
 * address at /sectors/<slug>/ and an archive at /sectors/, and keeps its summary,
 * introduction and featured image in WordPress's excerpt, body and
 * thumbnail. single-sector.php draws the page. Clients stay name-only.
 *
 * Each switch only changes what the case-study editor offers and which
 * name the public client slot draws. It writes nothing: a case study
 * keeps its free text and its stored record ID through every switch and
 * save, and no name is ever matched to a record.
 *
 * - On: the record picker is offered; the free text stays visible until a
 *   record is chosen, and is kept, hidden, after.
 * - Off: the picker is not registered, so ACF leaves its stored ID alone,
 *   and the free text is the editor. When it has never been filled, it
 *   opens with the stored record's name, which a save then keeps.
 * - A saved record in the bin or deleted is unavailable: kept through
 *   ordinary saves, named below the picker and removed only on request.
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module slug => the case study's free-text and record field names.
 *
 * @return array<string,array{text:string,record:string}>
 */
function salt_record_fields(): array {
	return array(
		'client' => array(
			'text'   => 'client',
			'record' => 'clientRecord',
		),
		'sector' => array(
			'text'   => 'sector',
			'record' => 'sectorRecord',
		),
	);
}

/**
 * Register the client and sector post types (each module-gated).
 *
 * @return void
 */
function salt_register_cpt_records(): void {
	$labels = array(
		'client' => array(
			'name'          => __( 'Clients', 'salt' ),
			'singular_name' => __( 'Client', 'salt' ),
			'add_new_item'  => __( 'Add new client', 'salt' ),
			'edit_item'     => __( 'Edit client', 'salt' ),
			'new_item'      => __( 'New client', 'salt' ),
			'search_items'  => __( 'Search clients', 'salt' ),
			'not_found'     => __( 'No clients found.', 'salt' ),
			'menu_name'     => __( 'Clients', 'salt' ),
		),
		'sector' => array(
			'name'          => __( 'Sectors', 'salt' ),
			'singular_name' => __( 'Sector', 'salt' ),
			'add_new_item'  => __( 'Add new sector', 'salt' ),
			'edit_item'     => __( 'Edit sector', 'salt' ),
			'new_item'      => __( 'New sector', 'salt' ),
			'search_items'  => __( 'Search sectors', 'salt' ),
			'not_found'     => __( 'No sectors found.', 'salt' ),
			'menu_name'     => __( 'Sectors', 'salt' ),
		),
	);

	foreach ( $labels as $type => $type_labels ) {
		if ( ! salt_module_enabled( $type ) ) {
			continue;
		}
		$args = array(
			'labels'              => $type_labels,
			// Admin UI only, no public surface (SC-035).
			'public'              => false,
			'show_ui'             => true,
			'show_in_menu'        => salt_module_enabled( 'work' ) ? 'edit.php?post_type=work' : true,
			'publicly_queryable'  => false,
			'exclude_from_search' => true,
			'show_in_rest'        => false,
			'has_archive'         => false,
			'rewrite'             => false,
			'query_var'           => false,
			'supports'            => array( 'title' ),
		);
		if ( 'sector' === $type && salt_sector_pages_enabled() ) {
			$args = salt_sector_page_args( $args );
		}
		register_post_type( $type, $args );
	}
}

/**
 * The sector post type with sector pages on: public and queryable at its
 * own address (/sectors/<slug>/, SC-003), with an archive at /sectors/, and
 * still out of search and REST, as the
 * other collections are. The summary is the excerpt, the introduction the
 * body and the picture the featured image (contract/collections/sectors.json).
 * Pages of their own get a menu item of their own (the owner's direction of
 * 11/12/2026: filed under Work, they could not be found): top level,
 * directly below Work, its list named "All sectors".
 *
 * @param array<string,mixed> $args The name-only record's arguments.
 * @return array<string,mixed>
 */
function salt_sector_page_args( array $args ): array {
	$args['labels'] += array(
		'view_item'  => __( 'View sector', 'salt' ),
		'view_items' => __( 'View sectors', 'salt' ),
		'all_items'  => __( 'All sectors', 'salt' ),
	);

	return array_merge(
		$args,
		array(
			'public'             => true,
			'publicly_queryable' => true,
			'has_archive'        => true,
			'show_in_menu'       => true,
			'menu_position'      => 23, // Directly below Work (22).
			'menu_icon'          => 'dashicons-building',
			'query_var'          => 'sector',
			'rewrite'            => array(
				'slug'       => 'sectors',
				'with_front' => false,
			),
			'supports'           => array( 'title', 'editor', 'excerpt', 'thumbnail', 'page-attributes' ),
		)
	);
}
add_action( 'init', 'salt_register_cpt_records' );

/**
 * Keep hidden sector records out of the archive before WordPress counts and
 * paginates it. Its 404 behaviour then follows the real visible result set.
 *
 * @param WP_Query $query Main query.
 * @return void
 */
function salt_prepare_sector_archive_query( WP_Query $query ): void {
	if ( is_admin() || ! $query->is_main_query() || ! $query->is_post_type_archive( 'sector' ) ) {
		return;
	}
	$query->set( 'has_password', false );
	$query->set(
		'orderby',
		array(
			'menu_order' => 'ASC',
			'ID'         => 'ASC',
		)
	);
	$query->set( 'salt_sector_archive', true );
}
add_action( 'pre_get_posts', 'salt_prepare_sector_archive_query' );

/**
 * Exclude blank sector titles from the public index before paging.
 *
 * @param string   $where SQL WHERE clause.
 * @param WP_Query $query Query being prepared.
 * @return string
 */
function salt_sector_archive_nonblank_title( string $where, WP_Query $query ): string {
	global $wpdb;
	if ( ! $query->get( 'salt_sector_archive' ) ) {
		return $where;
	}
	return $where . " AND TRIM({$wpdb->posts}.post_title) <> ''";
}
add_filter( 'posts_where', 'salt_sector_archive_nonblank_title', 10, 2 );

/**
 * The name of the record a case study points at, when it resolves.
 *
 * Resolves only to a published post of the module's own type: a deleted,
 * trashed, draft or foreign ID resolves to nothing, never to another
 * record.
 *
 * @param int    $work_id Case study ID.
 * @param string $module  'client' or 'sector'.
 * @return string The record's title, or '' when it does not resolve.
 */
function salt_case_study_record_name( int $work_id, string $module ): string {
	$id     = (int) get_post_meta( $work_id, salt_record_fields()[ $module ]['record'], true );
	$record = $id > 0 ? get_post( $id ) : null;

	return $record instanceof WP_Post && $module === $record->post_type && 'publish' === $record->post_status ? trim( $record->post_title ) : '';
}

/**
 * The client or sector name a case study draws, wherever it is drawn.
 *
 * The chosen record's current name when its module is on and the record
 * resolves; otherwise the saved free text.
 *
 * @param int    $work_id Case study ID.
 * @param string $module  'client' or 'sector'.
 * @return string
 */
function salt_case_study_name( int $work_id, string $module ): string {
	$name = salt_module_enabled( $module ) ? salt_case_study_record_name( $work_id, $module ) : '';
	$text = get_field( salt_record_fields()[ $module ]['text'], $work_id );

	return '' !== $name ? $name : ( is_string( $text ) ? trim( $text ) : '' );
}

/**
 * The address of the sector page a case study's sector name links to, or
 * '' when it is drawn as text: only with sector pages on, and only when
 * the case study's sectorRecord resolves to a published sector whose page
 * WordPress serves (the case's safe sectorHref, markup/case-study.json).
 *
 * @param int $work_id Case study ID.
 * @return string
 */
function salt_case_study_sector_href( int $work_id ): string {
	$sectors = salt_case_study_sectors( $work_id );
	if ( ! salt_sector_pages_enabled() || array() === $sectors ) {
		return '';
	}
	$sector = $sectors[0];

	return $sector instanceof WP_Post && is_post_publicly_viewable( $sector ) ? (string) get_permalink( $sector->ID ) : '';
}

/**
 * The case studies a sector's page lists, and its project count: every
 * published case study whose sectorRecord is the sector, leaving out any
 * that is password-protected, in the case studies' default order (newest
 * first) with no limit. Derived when drawn, never stored.
 *
 * @param int $sector_id Sector ID.
 * @return WP_Post[]
 */
function salt_sector_case_studies( int $sector_id ): array {
	return array_values(
		array_filter(
			salt_case_studies_in_order(),
			static fn( WP_Post $post ): bool => '' !== trim( (string) $post->post_title ) && in_array( $sector_id, array_map( static fn( WP_Post $sector ): int => (int) $sector->ID, salt_case_study_sectors( (int) $post->ID ) ), true )
		)
	);
}

/**
 * Show a legacy sector record in the new relationship only while the new
 * field has never been stored. A save makes the one-off migration explicit,
 * while a deliberate empty relationship remains empty.
 *
 * @param mixed            $value Stored relationship IDs.
 * @param int|string       $post_id Post being edited.
 * @param array<string,mixed> $field ACF field definition.
 * @return mixed
 */
function salt_load_legacy_case_study_sector( $value, $post_id ) {
	if ( ! is_numeric( $post_id ) || array() !== get_post_meta( (int) $post_id, 'sectors', false ) ) {
		return $value;
	}
	$legacy = (int) get_post_meta( (int) $post_id, 'sectorRecord', true );
	$sector = $legacy > 0 ? get_post( $legacy ) : null;
	return $sector instanceof WP_Post && 'sector' === $sector->post_type && 'publish' === $sector->post_status ? array( $legacy ) : $value;
}
add_filter( 'acf/load_value/key=field_salt_collection_case_studies_sectors', 'salt_load_legacy_case_study_sector', 10, 2 );

/**
 * Give the schema builder an ItemList only when a sector page has projects.
 *
 * @param array<string,mixed> $context Schema context.
 * @return array<string,mixed>
 */
function salt_sector_schema_context( array $context ): array {
	if ( is_singular( 'sector' ) && array() !== salt_sector_case_studies( (int) get_queried_object_id() ) ) {
		$context['is_archive'] = true;
	}
	if ( function_exists( 'is_post_type_archive' ) && is_post_type_archive( 'sector' ) ) {
		global $wp_query;
		if ( ! is_object( $wp_query ) || 0 === (int) ( $wp_query->post_count ?? 0 ) ) {
			$context['is_archive'] = false;
		}
	}
	return $context;
}
add_filter( 'salt_schema_context', 'salt_sector_schema_context', 20 );

/**
 * Queue the ItemList for the cards a sector page or archive actually draws.
 *
 * @param string   $url Page URL.
 * @param string   $name List name.
 * @param WP_Post[] $posts Visible posts.
 * @return void
 */
function salt_sector_schema_items( string $url, string $name, array $posts ): void {
	if ( array() === $posts || ! function_exists( 'salt_schema_add' ) ) {
		return;
	}
	$items = array();
	foreach ( $posts as $post ) {
		$items[] = array(
			'@type'    => 'ListItem',
			'position' => count( $items ) + 1,
			'url'      => (string) get_permalink( $post ),
			'name'     => salt_view_title( $post ),
		);
	}
	salt_schema_add(
		array(
			'@type'            => 'ItemList',
			'@id'              => $url . '#itemlist',
			'name'             => $name,
			'mainEntityOfPage' => array( '@id' => $url . '#webpage' ),
			'itemListElement'  => $items,
		)
	);
}

/**
 * A replaceable sector view fragment. Child themes may replace only a view
 * fragment while keeping the parent's query, schema and section behaviour.
 *
 * The filter receives `$default`, a part name (`open`, `header`, `intro`,
 * `media`, `cards`, `close`, `archive-header` or `archive-cards`), and an
 * argument array.
 *
 * @param string              $part View fragment name.
 * @param string              $fallback Parent fragment HTML.
 * @param array<string,mixed> $args Fragment data.
 * @return string
 */
function salt_sector_view_part( string $part, string $fallback, array $args ): string {
	return (string) apply_filters( 'salt_sector_view_part', $fallback, $part, $args );
}

/**
 * Leave a disabled module's record field out of a collection group.
 *
 * ACF neither draws nor saves a field it was not given, so the stored ID
 * stays as it was (the emitter's salt.leftOut, at run time).
 *
 * @param array $group A generated collection group.
 * @return array
 */
function salt_record_fields_in_group( array $group ): array {
	$off = array();
	foreach ( salt_record_fields() as $module => $names ) {
		if ( ! salt_module_enabled( $module ) ) {
			$off[] = $names['record'];
		}
	}
	$group['fields'] = array_values(
		array_filter(
			$group['fields'],
			static fn( array $field ): bool => ! in_array( $field['name'] ?? '', $off, true )
		)
	);

	return $group;
}

/**
 * Prepare a case study's free-text client or sector for the editor.
 *
 * On, the text shows only while no record is chosen; ACF neither submits
 * nor saves a field its conditions hide, so the text is kept. Off, text
 * that was never filled opens with the stored record's name.
 *
 * @param array|false $field The ACF field.
 * @return array|false
 */
function salt_prepare_record_text_field( $field ) {
	if ( ! is_array( $field ) ) {
		return $field;
	}
	foreach ( array_keys( salt_record_fields() ) as $module ) {
		// By key: ACF has made the name the input's name by now.
		if ( ( $field['key'] ?? '' ) !== 'field_salt_collection_case_studies_' . $module ) {
			continue;
		}
		if ( salt_module_enabled( $module ) ) {
			$field['conditional_logic'] = array(
				array(
					array(
						'field'    => 'field_salt_collection_case_studies_' . $module . '_record',
						'operator' => '==empty',
					),
				),
			);
		} elseif ( '' === trim( (string) $field['value'] ) ) {
			$post_id = (int) ( $GLOBALS['post']->ID ?? 0 );
			$name    = $post_id > 0 ? salt_case_study_record_name( $post_id, $module ) : '';
			if ( '' !== $name ) {
				$field['value'] = $name;
			}
		}
	}

	return $field;
}
add_filter( 'acf/prepare_field/key=field_salt_collection_case_studies_client', 'salt_prepare_record_text_field' );
add_filter( 'acf/prepare_field/key=field_salt_collection_case_studies_sector', 'salt_prepare_record_text_field' );

/**
 * The stored record ID a case study's picker cannot show.
 *
 * ACF's picker draws a stored post only when it exists, is of its type and
 * is not in the bin (or an auto-draft). Anything else is unavailable: kept,
 * but neither drawn nor matched to another record.
 *
 * @param int    $work_id Case study ID.
 * @param string $module  'client' or 'sector'.
 * @return int The unavailable ID, or 0.
 */
function salt_case_study_unavailable_record( int $work_id, string $module ): int {
	$id = (int) get_post_meta( $work_id, salt_record_fields()[ $module ]['record'], true );
	if ( $id <= 0 ) {
		return 0;
	}
	$record = get_post( $id );

	return $record instanceof WP_Post && $module === $record->post_type && ! in_array( $record->post_status, array( 'trash', 'auto-draft' ), true ) ? 0 : $id;
}

/**
 * The module a case study's record picker belongs to, from its key.
 *
 * @param array $field The ACF field.
 * @return string '' when it is not a record picker.
 */
function salt_record_picker_module( array $field ): string {
	foreach ( array_keys( salt_record_fields() ) as $module ) {
		if ( ( $field['key'] ?? '' ) === 'field_salt_collection_case_studies_' . $module . '_record' ) {
			return $module;
		}
	}
	return '';
}

/**
 * Below the picker, say that the saved record is unavailable, with an
 * explicit way to remove it. Nothing in the picker can select it.
 *
 * @param array $field The ACF field.
 * @return void
 */
function salt_render_unavailable_record( array $field ): void {
	// ACF draws the picker as a select under the same key; say it once, after the picker.
	$module  = 'post_object' === ( $field['type'] ?? '' ) ? salt_record_picker_module( $field ) : '';
	$post_id = (int) ( $GLOBALS['post']->ID ?? 0 );
	$id      = '' !== $module && $post_id > 0 ? salt_case_study_unavailable_record( $post_id, $module ) : 0;
	if ( 0 === $id ) {
		return;
	}
	$record = get_post( $id );
	$status = $record instanceof WP_Post && 'trash' === $record->post_status
		/* translators: %s: the name of the record in the bin. */
		? sprintf( __( 'The saved choice, “%s”, is in the bin. It stays saved, and the site shows the name as text, until you choose another or remove it.', 'salt' ), $record->post_title )
		/* translators: %d: the ID of the record that no longer exists. */
		: sprintf( __( 'The saved choice (record %d) no longer exists. It stays saved, and the site shows the name as text, until you choose another or remove it.', 'salt' ), $id );

	printf(
		'<p class="description salt-record-unavailable" role="status">%1$s</p><label><input type="checkbox" name="salt_remove_record[%2$s]" value="1"> %3$s</label>',
		esc_html( $status ),
		esc_attr( $module ),
		esc_html__( 'Remove the saved choice', 'salt' )
	);
}
add_action( 'acf/render_field/key=field_salt_collection_case_studies_client_record', 'salt_render_unavailable_record' );
add_action( 'acf/render_field/key=field_salt_collection_case_studies_sector_record', 'salt_render_unavailable_record' );

/**
 * Keep an unavailable record through an ordinary save.
 *
 * The picker submits nothing for a record it cannot draw, so an empty value
 * keeps the stored ID unless the editor ticked its removal. Choosing another
 * record replaces it, and clearing an available one clears it, as ever.
 *
 * @param mixed      $value   The submitted value.
 * @param int|string $post_id The post being saved.
 * @param array      $field   The ACF field.
 * @return mixed
 */
function salt_keep_unavailable_record( $value, $post_id, $field ) {
	$module = is_array( $field ) ? salt_record_picker_module( $field ) : '';
	if ( ! empty( $value ) || '' === $module || ! is_numeric( $post_id ) ) {
		return $value;
	}
	$kept = salt_case_study_unavailable_record( (int) $post_id, $module );
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read during ACF's save, which has verified its own nonce.
	$remove = isset( $_POST['salt_remove_record'][ $module ] );

	return $kept > 0 && ! $remove ? (string) $kept : $value;
}
add_filter( 'acf/update_value/key=field_salt_collection_case_studies_client_record', 'salt_keep_unavailable_record', 10, 3 );
add_filter( 'acf/update_value/key=field_salt_collection_case_studies_sector_record', 'salt_keep_unavailable_record', 10, 3 );
