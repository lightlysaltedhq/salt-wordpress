<?php
/**
 * Module feature-flags (spec §10b).
 *
 * Every module gate in the theme — CPT registration, section render/picker,
 * and route/asset guards — funnels through salt_module_enabled(). The child
 * or site override point is the 'salt_module_enabled' filter (priority 20+).
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Known modules: slug => human label.
 *
 * Final. The set of known modules is a parent-theme contract.
 *
 * @return array<string,string>
 */
function salt_modules(): array {
	return array(
		'service'             => __( 'Services', 'salt' ),
		'testimonial'         => __( 'Testimonials', 'salt' ),
		'team_member'         => __( 'Team members', 'salt' ),
		'work'                => __( 'Work', 'salt' ),
		'faq'                 => __( 'FAQs', 'salt' ),
		'location'            => __( 'Locations', 'salt' ),
		'client'              => __( 'Clients', 'salt' ),
		'sector'              => __( 'Sectors', 'salt' ),
		'dark_mode'           => __( 'Dark mode', 'salt' ),
		'display_preferences' => __( 'Display preferences', 'salt' ),
	);
}

/**
 * Modules that are off until a site switches them on.
 *
 * The name-only client and sector records (SC-035): a site that never
 * saves their switch keeps its case studies' free-text names. Every other
 * module stays on by default.
 *
 * @return string[]
 */
function salt_modules_off_by_default(): array {
	return array( 'client', 'sector' );
}

/**
 * Single three-layer module gate.
 *
 * Reads the ACF option 'module_{slug}': unset/null defaults to enabled,
 * except the salt_modules_off_by_default() modules, which default to off;
 * anything else is cast to bool. The result then passes through the
 * 'salt_module_enabled' filter — the child/site override point (register
 * at priority 20+ per the conventions contract). Final; extend via filter.
 *
 * @param string $slug Module slug.
 * @return bool
 */
function salt_module_enabled( string $slug ): bool {
	static $warned = array();

	if ( ! array_key_exists( $slug, salt_modules() ) && ! isset( $warned[ $slug ] ) ) {
		$warned[ $slug ] = true;
		salt_log( sprintf( 'salt_module_enabled(): unknown module slug "%s".', $slug ) );
	}

	$value   = salt_option( 'module_' . $slug );
	$enabled = null === $value ? ! in_array( $slug, salt_modules_off_by_default(), true ) : (bool) $value;

	return (bool) apply_filters( 'salt_module_enabled', $enabled, $slug );
}

/**
 * Whether the site has sector pages: the second sectors switch, off by
 * default, under the sectors module (the owner's ruling of 15/12/2026 on
 * sectors, which amends SC-035 for sectors only; the contract's
 * sources.sectors.pages).
 *
 * Off, a sector is a name and nothing else (SC-035). On, each sector has a
 * public page with its summary, introduction and featured image, the
 * collection-showcase offers the sectors source, and a case study's sector
 * name links to its page. It needs the sectors module: with that off there
 * are no sectors to have pages. The 'salt_sector_pages_enabled' filter is
 * the child/site override point, as 'salt_module_enabled' is for modules.
 *
 * @return bool
 */
function salt_sector_pages_enabled(): bool {
	$enabled = salt_module_enabled( 'sector' ) && (bool) salt_option( 'module_sector_pages' );

	return (bool) apply_filters( 'salt_sector_pages_enabled', $enabled );
}

/**
 * Module slug => CPT name for the CPT-backed modules.
 *
 * Final.
 *
 * @return array<string,string>
 */
function salt_module_cpts(): array {
	return array(
		'service'     => 'service',
		'testimonial' => 'testimonial',
		'work'        => 'work',
		'faq'         => 'faq',
		'location'    => 'location',
		'client'      => 'client',
		'sector'      => 'sector',
	);
}

/**
 * The stored-rules key of each registered module post type's archive.
 *
 * The same key WP_Post_Type::add_rewrite_rules() gives the archive rule,
 * so a child's register_post_type_args filter that moves or drops an
 * archive is respected. Empty without pretty permalinks: there are no
 * stored rules then.
 *
 * @return string[]
 */
function salt_module_archive_rules(): array {
	global $wp_rewrite;

	if ( ! $wp_rewrite instanceof WP_Rewrite || ! $wp_rewrite->using_permalinks() ) {
		return array();
	}

	$keys = array();
	foreach ( salt_module_cpts() as $post_type ) {
		$object = get_post_type_object( $post_type );
		if ( ! $object instanceof WP_Post_Type || ! $object->has_archive || ! is_array( $object->rewrite ) ) {
			continue;
		}
		$slug   = true === $object->has_archive ? $object->rewrite['slug'] : $object->has_archive;
		$keys[] = ( $object->rewrite['with_front'] ? substr( $wp_rewrite->front, 1 ) : $wp_rewrite->root ) . $slug . '/?$';
	}

	return $keys;
}

/**
 * The query variable of each registered module post type that has
 * addresses of its own.
 *
 * Every stored rule for such a post type's single posts rewrites to
 * index.php?<query var>=…, whatever its permastruct, so this covers a
 * post type with no archive, which salt_module_archive_rules() cannot
 * (ID-4439). Empty without pretty permalinks.
 *
 * @return string[]
 */
function salt_module_query_vars(): array {
	global $wp_rewrite;

	if ( ! $wp_rewrite instanceof WP_Rewrite || ! $wp_rewrite->using_permalinks() ) {
		return array();
	}

	$vars = array();
	foreach ( salt_module_cpts() as $post_type ) {
		$object = get_post_type_object( $post_type );
		if ( $object instanceof WP_Post_Type && is_array( $object->rewrite ) && is_string( $object->query_var ) && '' !== $object->query_var ) {
			$vars[] = $object->query_var;
		}
	}

	return $vars;
}

/**
 * Whether the stored rules are missing a registered module post type's:
 * its archive rule, or any rule for its single posts.
 *
 * @param array<string,string> $rules Stored rewrite rules.
 * @return bool
 */
function salt_module_rules_missing( array $rules ): bool {
	if ( array() !== array_diff( salt_module_archive_rules(), array_keys( $rules ) ) ) {
		return true;
	}

	$targets = implode( "\n", array_map( 'strval', $rules ) );
	foreach ( salt_module_query_vars() as $var ) {
		if ( ! preg_match( '/[?&]' . preg_quote( $var, '/' ) . '=/', $targets ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Rebuild the stored rewrite rules when a module post type's are missing.
 *
 * The module post types register from the theme on init, so rules rebuilt
 * where no theme loads leave them out: wp-admin/upgrade.php, after a core
 * update, is one such request. Their addresses then answer 404 until the
 * next flush. On the first request after, this rebuilds the rules before
 * WordPress parses the address, so that request already resolves.
 *
 * At most one rebuild an hour (the transient): a filter that always drops
 * a rule must not cost a rebuild and a database write on every request.
 * Empty stored rules are left alone: WordPress rebuilds those itself.
 *
 * @return void
 */
function salt_repair_rewrite_rules(): void {
	$rules = get_option( 'rewrite_rules' );
	if ( ! is_array( $rules ) || array() === $rules ) {
		return;
	}

	if ( ! salt_module_rules_missing( $rules ) || false !== get_transient( 'salt_rewrite_repair' ) ) {
		return;
	}

	set_transient( 'salt_rewrite_repair', 1, HOUR_IN_SECONDS );
	flush_rewrite_rules( false );
}
add_action( 'wp_loaded', 'salt_repair_rewrite_rules' );

/**
 * Rebuild the rewrite rules once a module post type is switched on or off.
 *
 * The request that saves a switch registered the post types under the old
 * value, so its rules would be the old ones. Clearing the stored rules as
 * it ends makes the next request rebuild them under the new value, as core
 * does when the site language changes.
 *
 * @return void
 */
function salt_rewrite_rules_after_module_switch(): void {
	add_action( 'shutdown', 'salt_clear_rewrite_rules' );
}

/**
 * Clear the stored rewrite rules, so WordPress rebuilds them when next read.
 *
 * @return void
 */
function salt_clear_rewrite_rules(): void {
	update_option( 'rewrite_rules', '' );
}

// The switches are ACF options: stored as options_module_{slug}.
foreach ( array_keys( salt_module_cpts() ) as $salt_module_slug ) {
	add_action( 'add_option_options_module_' . $salt_module_slug, 'salt_rewrite_rules_after_module_switch', 10, 0 );
	add_action( 'update_option_options_module_' . $salt_module_slug, 'salt_rewrite_rules_after_module_switch', 10, 0 );
	add_action( 'delete_option_options_module_' . $salt_module_slug, 'salt_rewrite_rules_after_module_switch', 10, 0 );
}
unset( $salt_module_slug );
// Sector pages give the sector post type its addresses, so switching them rebuilds the rules too.
add_action( 'add_option_options_module_sector_pages', 'salt_rewrite_rules_after_module_switch', 10, 0 );
add_action( 'update_option_options_module_sector_pages', 'salt_rewrite_rules_after_module_switch', 10, 0 );
add_action( 'delete_option_options_module_sector_pages', 'salt_rewrite_rules_after_module_switch', 10, 0 );
