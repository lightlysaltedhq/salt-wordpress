<?php
/**
 * Salt parent theme bootstrap.
 *
 * Loads the inc/* modules. WordPress loads a child theme's functions.php
 * BEFORE this file — that ordering is the guarantee that lets a child
 * override any pluggable salt_* function (see the override contract,
 * docs/contracts/OVERRIDES.md).
 *
 * @package Salt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SALT_VERSION', '6.2.0' );
define( 'SALT_DIR', get_template_directory() );
define( 'SALT_URI', get_template_directory_uri() );

require_once SALT_DIR . '/inc/helpers.php';
require_once SALT_DIR . '/inc/acf.php';
require_once SALT_DIR . '/inc/colors.php';
require_once SALT_DIR . '/inc/modules.php';
require_once SALT_DIR . '/inc/sanitization.php';
require_once SALT_DIR . '/inc/render.php';
require_once SALT_DIR . '/inc/overrides.php';
require_once SALT_DIR . '/inc/media.php';
require_once SALT_DIR . '/inc/query/resolver.php';
require_once SALT_DIR . '/inc/query/cards.php';
require_once SALT_DIR . '/inc/query/case-study-terms.php';
require_once SALT_DIR . '/inc/schema/graph.php';
require_once SALT_DIR . '/inc/services/vendor.php';
require_once SALT_DIR . '/inc/services/svg.php';
require_once SALT_DIR . '/inc/services/post-meta.php';
require_once SALT_DIR . '/inc/services/post-author.php';
require_once SALT_DIR . '/inc/services/views.php';
require_once SALT_DIR . '/inc/services/consent.php';
require_once SALT_DIR . '/inc/services/location-status.php';
require_once SALT_DIR . '/inc/services/updater.php';
require_once SALT_DIR . '/inc/services/override-flag.php';
require_once SALT_DIR . '/inc/services/rate-limit.php';
require_once SALT_DIR . '/inc/services/captcha.php';
require_once SALT_DIR . '/inc/services/mailer.php';
require_once SALT_DIR . '/inc/services/webhooks.php';
require_once SALT_DIR . '/inc/services/submissions.php';
require_once SALT_DIR . '/inc/services/contact.php';
require_once SALT_DIR . '/inc/services/analytics.php';
require_once SALT_DIR . '/inc/services/maps.php';
require_once SALT_DIR . '/inc/services/booking.php';
require_once SALT_DIR . '/inc/services/fonts.php';
require_once SALT_DIR . '/inc/services/chrome.php';
require_once SALT_DIR . '/inc/services/collection-filter.php';
require_once SALT_DIR . '/inc/services/display-preferences.php';
require_once SALT_DIR . '/inc/services/contrast-checker.php';
require_once SALT_DIR . '/inc/services/character-count.php';
require_once SALT_DIR . '/inc/class-salt-nav-walker.php';
require_once SALT_DIR . '/inc/cpt/submission.php';
require_once SALT_DIR . '/inc/security.php';
require_once SALT_DIR . '/inc/class-salt-page-policy-processor.php';
require_once SALT_DIR . '/inc/setup.php';
require_once SALT_DIR . '/inc/performance.php';
require_once SALT_DIR . '/inc/filters.php';
require_once SALT_DIR . '/inc/cpt/topics.php';
require_once SALT_DIR . '/inc/cpt/post.php';
require_once SALT_DIR . '/inc/cpt/service.php';
require_once SALT_DIR . '/inc/cpt/testimonial.php';
require_once SALT_DIR . '/inc/fields/team-profile.php';
require_once SALT_DIR . '/inc/cpt/work.php';
require_once SALT_DIR . '/inc/cpt/faq.php';
require_once SALT_DIR . '/inc/cpt/location.php';
require_once SALT_DIR . '/inc/cpt/records.php';
require_once SALT_DIR . '/inc/fields/options.php';
require_once SALT_DIR . '/inc/fields/options-company.php';
require_once SALT_DIR . '/inc/fields/options-brand.php';
require_once SALT_DIR . '/inc/fields/options-logo-fonts.php';
require_once SALT_DIR . '/inc/fields/options-header-footer.php';
require_once SALT_DIR . '/inc/fields/options-case-studies.php';
require_once SALT_DIR . '/inc/fields/options-contact.php';
require_once SALT_DIR . '/inc/fields/options-integrations.php';
require_once SALT_DIR . '/inc/fields/options-advanced.php';
require_once SALT_DIR . '/inc/fields/collections.php';
require_once SALT_DIR . '/inc/fields/checks.php';
require_once SALT_DIR . '/inc/fields/sections.php';
require_once SALT_DIR . '/inc/fields/collection-query.php';
require_once SALT_DIR . '/inc/fields/collection-items.php';
